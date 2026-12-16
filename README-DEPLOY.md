# FIMS NHA — Deployment Guide

Target audience: whoever administers the NHA server. No prior Docker knowledge assumed.

> **Status check (2026-12-16): this repo still has no production-specific deployment stack.**
> There is no `docker-compose.prod.yml`, `Dockerfile.prod`, `.env.prod.example`, `deploy.sh`, reverse-proxy
> container, or backup sidecar, and no `.github/` folder (so no CI/CD pipeline either).
>
> What *does* exist is one dev-oriented stack — `docker-compose.yml` + `Dockerfile` + `nginx.conf` — plain
> HTTP on port 8090, no TLS, no backup automation, no process supervision beyond Docker's restart policy.
> It is usable as the starting point for an on-prem server. This guide documents how to deploy and update
> the system with **that** stack, and flags what is still a TODO.
>
> Three things changed since the last version of this guide and are easy to trip over:
> 1. **The compose file no longer contains a database.** There is no `postgres` (or `adminer`) service —
>    PostgreSQL must already exist somewhere the `php` container can reach (section 1).
> 2. **`src/config.development.php` is required but is not in git** (section 2). A fresh clone fails
>    without it.
> 3. **The PHP image has no `psql`**, so the SQL installer cannot simply be run inside it (section 4).

---

## 1. What you are deploying, and what the server needs

| Piece | Where it comes from | Needed? |
|---|---|---|
| `nginx` (host port **8090** → 80) | `docker-compose.yml` | Yes — entry point |
| `php` (PHP-FPM 8.4 + Node.js + `pdftk` + Composer) | built from `Dockerfile` | Yes |
| **PostgreSQL** (database `fims`) | **not in the stack — provide it** | Yes |
| `redis` (host port 6380) | `docker-compose.yml` | Started with the stack; its settings live in `.env` |
| `emqx` (MQTT push for notifications) | `docker-compose.yml` | Optional — the in-app bell also works by polling |
| `minio` (host ports 9020 / 9021) | `docker-compose.yml` | Not the active upload target (see "File storage" below) |
| **DigitalOcean Spaces** bucket | external | Yes, for document uploads (`DO_SPACES_*`, `UPLOAD_DEST_PATH` in `.env`) |

| Resource       | Minimum | Recommended       |
|----------------|---------|-------------------|
| CPU            | 4 cores | 8 cores           |
| RAM            | 8 GB    | 16 GB             |
| System disk    | 100 GB SSD | 200 GB SSD     |
| Data disk (DB) | 200 GB SSD | 500 GB SSD     |
| OS             | Ubuntu 22.04 LTS | Ubuntu 22.04 LTS |

The project is developed and tested against **PostgreSQL 16**. The server also needs outbound HTTPS to
DigitalOcean Spaces and to the integration APIs (PIS, LIBIS) it calls.

### Install Docker + Compose

```bash
# On the server as root or with sudo:
curl -fsSL https://get.docker.com | sh
apt-get install -y docker-compose-plugin git

# Verify:
docker --version
docker compose version
```

### PostgreSQL

Either install PostgreSQL on the server (or use an existing NHA database server), then create nothing by
hand — the installer in section 4 creates the `fims` database if it does not exist.

If Postgres runs on the **same host** as Docker, it must accept connections coming from the containers:
`listen_addresses` must include the Docker bridge address (or `*`), and `pg_hba.conf` needs a line for the
Docker subnet (e.g. `host fims postgres 172.16.0.0/12 scram-sha-256`). Restart Postgres after changing them.
The `php` container reaches the host as `host.docker.internal` (the compose file maps it).

### Reverse proxy / TLS — not yet included in this repo

`nginx.conf` serves plain HTTP on container port 80 (mapped to host `8090`) with no TLS directives. Put
something in front of it yourself — e.g. a host-level Nginx/Caddy with a Let's Encrypt certificate proxying
to `localhost:8090`. Until that exists, treat this stack as **internal-network only**.

```bash
# If/when you do put a reverse proxy in front with public TLS:
ufw allow 80/tcp
ufw allow 443/tcp
ufw reload
```

Also note that `docker-compose.yml` publishes Redis (6380), MinIO (9020/9021) and EMQX (1883, 8083, 8084,
8883, 18083) on **all interfaces**, and hard-codes the MinIO root credentials. Firewall those ports (or
remove the `ports:` lines for services you do not use) before the server is reachable from outside.

---

## 2. Files that are NOT in git

A fresh `git clone` is missing these. The first two are mandatory.

| File / folder | What to do |
|---|---|
| `.env` | `cp .env.example .env`, then edit (section 3). Never commit it. |
| `src/config.development.php` | **Required.** `src/config.php` loads it on every request, so without it every page fails with *"Failed opening required … config.development.php"*. It is git-ignored and **the repo has no template for it** (the installer's config step looks for a `config.sample.php` that does not exist). Copy it from a working environment (a developer machine or the existing dev server). Treat the copy as a secret: several third-party keys are written **directly in this file**, not read from `.env` — DigitalOcean Spaces key/secret, OpenAI, ONLYOFFICE, and SMTP (`localhost:25`). Replace the ones that must differ on this server. Database, JWT, Redis, EMQX, API and upload settings *are* read from `.env` through it. |
| `vendor/` | Created by the `php` container on first start (`composer install`) into the `fims-vendor` named volume. |
| `node_modules/` | `docker compose exec php npm install` (section 4) — needed for DOCX downloads and the installer. |
| `temp_uploads/`, `log/*.log` | Created/used at run time. The container re-applies write permission on `temp_uploads/` at every start; make sure `log/` is writable by the PHP user too (`docker compose exec php chown -R www-data:www-data log`). |
| `.sql_run_history.json` | Written by the SQL installer (section 4). |

---

## 3. Configure `.env`

```bash
cd /opt
git clone <repo-url> fims-nha
cd fims-nha
cp .env.example .env
nano .env
```

`.env` is read by `_shared/load-env.php`: one `KEY=value` per line, quotes optional, **no trailing comment on
a value line**. These are the keys the code actually reads — set them for the server (do not keep the
checked-in dev defaults):

| Key(s) | Notes |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME` | `DB_NAME` is **`fims`** — the `.env.example` default `govflow360_nha` is an old project's name. Use `DB_HOST=host.docker.internal` for a Postgres on the Docker host, or the real hostname/IP of a DB server. |
| `JWT_SECRET` | A long random value. Login tokens **and** LIBIS tokens are signed with it; changing it signs everyone out. `JWT_EXPIRE_TIME` (seconds) sets the web/API token lifetime; `LIBIS_JWT_EXPIRE_TIME` is an optional override for the LIBIS API only. |
| `API.FIMS_URL` | **Required** — the app throws *"Undefined index: API.FIMS_URL in configuration"* without it. `/api` normally; `/fims-nha/api` when served from a sub-folder (see "Sub-folder deployments"). |
| `API_BASE_URL`, `API_DOCKER_URL` | The site's public URL, and the URL the `php` container uses to call its own API. |
| `UPLOAD_TEMP_PATH`, `UPLOAD_TEMP_HREF_PATH`, `UPLOAD_DEST_PATH` | Temp folder inside the container, the public URL of `/temp_uploads/`, and the permanent destination (`s3://<bucket>/NHA-FIMS/`). |
| `DO_SPACES_ENDPOINT`, `_BUCKET`, `_REGION`, `_KEY`, `_SECRET` | File storage (read by `_shared/storage.php`). `DO_SPACES_PUBLIC_ENDPOINT` is optional. |
| `REDIS_*`, `EMQX_API_URL` / `_KEY` / `_SECRET` | `REDIS_HOST=redis` inside the compose network. EMQX is optional; see `README-Docker.md` for the API-key steps. |
| `LDAP_ENABLED` (+ `LDAP_SERVER`, `_PORT`, `_DOMAIN`, `_TIMEOUT`, `_TLS_INSECURE`, `LDAP_LOCAL_ACCOUNTS`) | `false` disables Active Directory login entirely. Accounts in `LDAP_LOCAL_ACCOUNTS` always log in locally. |
| `PIS_API_BASE_URL`, `PIS_API_TOKEN`, `PIS_DONATION_TOKEN` | Property Records (Property Inventory System). |
| `LIBIS_API_BASE`, `LIBIS_API_KEY` | Lot-sales read in the Merchandise Inventory page. |
| `APP_ENV` | Set **`production`** on a server. The app's own environment switch is not controlled by this (see "Production settings"), but it is what turns the Swagger docs off. `SWAGGER_ENABLED=false` also does. |
| `PDFTK_PATH` | Only if `pdftk` is not on the container's `PATH` (it is, in the shipped image). |

Keys in `.env.example` that **nothing reads today**: `APP_DEBUG`, `SMTP_*`, `ONLYOFFICE_*`, `OPENAI_*`,
`MICROSOFT_SPEECH_*`, `PIMS_*`, `LIBIS_API_URL`, `LIBIS_API_TOKEN`, `API_FMD_URL`, `API_UAC_URL` and a few
other leftovers. Setting them changes nothing — SMTP, OpenAI and ONLYOFFICE are configured in
`src/config.development.php` (section 2).

**File storage.** `UPLOAD_DEST_PATH` points at DigitalOcean Spaces, not the MinIO container. A server
without valid `DO_SPACES_*` credentials will run, but attaching/uploading documents will fail.

---

## 4. First-time deployment

```bash
cd /opt/fims-nha

# 1. Put src/config.development.php in place (section 2) and finish .env (section 3).

# 2. Bring the stack up (builds the PHP image; first start also runs composer install)
docker compose up -d --build
docker compose ps

# 3. Node packages — needed for the DOCX downloads AND for the installer in step 4
docker compose exec php npm install
```

### 4a. Load the database schema

The installer (`install_system.js`) is **interactive**: it asks for host, port, user, password and database
name itself — it does not read `.env`. It needs Node.js and `psql` on the machine where it runs. The `php`
image has Node but **not** `psql`, so pick one:

**Option 1 — from any machine that has Node.js + `psql` and can reach the database** (the server itself, or
an admin laptop with a checkout of this repo):

```bash
npm install
npm run sql            # = node install_system.js --sql-only
```

**Option 2 — inside the `php` container** (install the client first; it is lost when the container is
recreated):

```bash
docker compose exec php bash -c "apt-get update && apt-get install -y postgresql-client"
docker compose exec php node install_system.js --sql-only
```

Answer the prompts:

| Prompt | Answer |
|---|---|
| Host / port | Where Postgres is **as seen from the machine running the installer** — `host.docker.internal` + `5432` inside the container for a host Postgres; the real host elsewhere. (The prompt defaults are leftovers — type your own.) |
| Database name | `fims` (it is created if missing). If it already exists you are offered a DROP + recreate — **say no**. |
| Run ALL or only NEW files | **ALL** on a fresh database. |

It runs roughly 390 `.sql` files from `_assets/sql/` in folder order (`00 - public` → `00 - uac` →
`01 - fims`; within each: tables, alters, views, seed data). **One SQL error stops the whole run** and the
failed file is not recorded, so fix it and run again with *only NEW*. `_assets/sql/README.md` describes the
folders. (`npm run sql-consolidated` only *writes* a merged copy of the SQL; it does not touch a database.)

### 4b. Accounts after the install

* The seed data creates a dev/test **`superadmin`** account (`00 - uac/04 - seed_data/01 - superadmin_user.sql`;
  its password is in that file's header) plus a long list of role/sample users — `00 - uac/…/03`, and in
  `01 - fims/04 - seed_data/` files such as `16 - dv_workflow_users`, `25 - accounting_review_chain_users`,
  `45` / `46` (regional finance users). **Change the `superadmin` password and check which seeded accounts
  are active, and with what passwords, before anyone else can reach the site.**
* `libis_service` (the account the LIBIS integration logs in with) is created **inactive with no usable
  password**. To enable it, set its password hash and activate it — steps in `system_docs/libis/README.md`.

### 4c. Open it

Open `http://<server-ip>:8090/` (or your reverse proxy's URL) and log in. Quick checks:

```bash
curl -s http://localhost:8090/LIBIS/api/v1/health      # liveness + database ping, no token
docker compose logs --tail=50 php                      # PHP-FPM output
ls log/                                                # application log: log-<date>.log
```

---

## Sub-folder deployments (e.g. `https://host/fims-nha/`)

The dev site is served under a sub-folder, while the app hard-codes root-based paths (`/login`,
`/api/...`). `_shared/subfolder-prefix.php` rewrites them on the way out. It is **not wired into the
checked-in `nginx.conf`**; for a sub-folder site, add to the `location ~ \.php$` block of the nginx that
serves PHP:

```nginx
fastcgi_param FIMS_SUBPATH /fims-nha;
fastcgi_param PHP_VALUE    "auto_prepend_file=/var/www/html/_shared/subfolder-prefix.php";
```

set `API.FIMS_URL=/fims-nha/api` in `.env`, and have the outer proxy strip the `/fims-nha/` prefix when it
forwards to the container. With `FIMS_SUBPATH` unset (a normal root deployment) the shim does nothing.

Developer note: this shim also rewrites a bare `'/path'` string in page JavaScript, which turns an API call
into a 401. Pages must build API URLs as `BASE + '/segment'`. It only shows up on a sub-folder deployment,
never locally.

---

## 5. Regular deployments (updates)

There is no `deploy.sh` or CI/CD pipeline yet. A manual update, in this order:

```bash
cd /opt/fims-nha

# 1. Back up the database first (section 6)
pg_dump -h <db-host> -U postgres -d fims | gzip > "fims_$(date +%F).sql.gz"

# 2. Get the code
git pull

# 3. Apply any NEW SQL (schema first) — same installer as 4a, answer "only NEW"
npm run sql

# 4. Apply what changed
docker compose up -d --build                      # Dockerfile or docker-compose.yml changed
docker compose exec php npm install               # package.json changed
docker compose exec php composer install          # composer.json / composer.lock changed
docker compose exec nginx nginx -s reload         # nginx.conf changed (e.g. the LIBIS block)
docker compose ps
```

Things to know:

* **New SQL goes in before the new code, unless its header says otherwise.** Features ship with numbered
  files under `_assets/sql/` (for example a new column the API now reads). Read the header comment of each
  new file: most must run *before* the new code is live (otherwise the page or API fails), and a few that
  drop a column say *run after*.
* **`.sql_run_history.json` belongs to one checkout.** "Only NEW" compares against that file, which records
  paths in the OS's own format (backslashes on Windows, slashes on Linux) and says nothing about *which
  database* ran them. Run the installer from the same checkout each time, and never copy the file between a
  Windows machine and the server — on the other OS every file looks new.
* **PHP changes take effect on their own**: the shipped `php.ini` re-checks file timestamps every ~2 s, so a
  `git pull` needs no PHP restart.
* **Routes:** the attribute-route cache (`log/cache/RouteAttributes.php`, `ApiRouteAttributes.php`) is
  committed to git together with new pages, so a normal pull brings it. Run
  `docker compose exec php sh -lc "composer routes"` only if a new route 404s. It rewrites those tracked
  files — afterwards `git status` shows them modified; `git checkout -- log/cache` before the next pull.
* **Fresh Dockerfile → rebuild.** The `fims-nha-php` image on an older machine may be stale (PHP 8.2 vs the
  Dockerfile's 8.4); `docker compose up -d --build` fixes that.

---

## 6. Backups

**Not automated in this repo.** There is no backup container, and the database is not in the compose stack,
so dump it from wherever Postgres runs:

```bash
pg_dump -h <db-host> -U postgres -d fims | gzip > "fims_$(date +%F).sql.gz"
```

Restore into an empty/recreated database:

```bash
gunzip -c fims_<date>.sql.gz | psql -h <db-host> -U postgres -d fims
```

Also keep a copy of `.env` and `src/config.development.php` (neither is in git). Permanent documents live
in the Spaces bucket, which has its own backup/retention. `temp_uploads/` is scratch space.

A reasonable next step is a nightly `cron` entry running the `pg_dump` above — not built yet.

---

## 7. Monitoring

```bash
docker compose ps
docker compose logs -f php
docker compose logs -f nginx
docker system df
curl -s http://localhost:8090/LIBIS/api/v1/health
```

The application log is `log/log-<date>.log` in the project folder (not served by the web server).

---

## 8. Troubleshooting

**Every page fails / "Failed opening required … config.development.php"**
- `src/config.development.php` is missing (section 2).

**"Undefined index: API.FIMS_URL in configuration"**
- `API.FIMS_URL` is not set in `.env` (section 3).

**502 Bad Gateway**
- PHP container crashed or is still starting: `docker compose logs --tail=100 php`, `docker compose ps`.

**"Database connection failed"**
- `DB_HOST`/`DB_PORT`/`DB_USER`/`DB_PASSWORD`/`DB_NAME` must point at a reachable, schema-loaded Postgres. Test
  from inside the container: `docker compose exec php php -r "new PDO('pgsql:host=host.docker.internal;dbname=fims','postgres','<pw>');"`.
- Postgres on the same host refusing the container: check `listen_addresses` and `pg_hba.conf` (section 1).

**The installer says "psql was not found in PATH"**
- Run it from a machine that has `psql`, or install `postgresql-client` in the container (section 4a).

**A page or API fails right after an update ("column … does not exist", etc.)**
- A new SQL file was not applied. Run `npm run sql` → *only NEW* (section 5).

**DOCX download says "generation failed"**
- `docker compose exec php npm install` (the `docx` package is not in git or in the image).

**API calls return 401 only on the sub-folder site**
- A bare `'/path'` string in page JavaScript was rewritten by the sub-folder shim — see "Sub-folder
  deployments".

**Uploads fail**
- `DO_SPACES_*` / `UPLOAD_DEST_PATH` in `.env`, and write access to `temp_uploads/` and `log/`.

**Out of memory / slow**
- `docker stats` to see per-container usage; tune `_docker/php/www.conf` (`pm.max_children`, currently 40).

---

## 9. Rollback

```bash
git log --oneline -10
git checkout <previous-commit-sha>
docker compose up -d --build

# If the DB was migrated, restore the pre-deploy dump (code rollback alone does not undo SQL):
gunzip -c fims_<date>.sql.gz | psql -h <db-host> -U postgres -d fims
```

SQL migrations have no automatic undo. After restoring a dump, remove the entries for the rolled-back files
from `.sql_run_history.json` (or delete the file) — otherwise *only NEW* thinks they already ran.

---

## 10. Stopping / uninstalling

```bash
# Stop but keep data
docker compose down

# WIPE the stack's volumes: Redis, MinIO, EMQX data and the vendor/ volume
docker compose down -v
```

Neither command touches the PostgreSQL database — it is outside the compose stack.

---

## Production settings the repo does not provide

`ENVIRONMENT` is fixed to `development` in `src/config.php` (a PHPMaker-generated file), and the only
environment file is `src/config.development.php` — there is no `config.production.php`. In "development" the
HTTP error handler returns exception details to the browser (`src/HttpErrorHandler.php`), the ORM metadata
cache is off, and the Swagger docs are served. The mounted `_docker/php/php.ini` also has
`display_errors = On`. (The global `DEBUG` switch is already `false`.) For a real server, plan to:

* use a production `php.ini` (errors logged, not displayed) instead of the mounted dev one;
* set `APP_ENV=production` in `.env` (or `SWAGGER_ENABLED=false`) so the Swagger docs under `swagger-docs/`
  are not published;
* decide, with the developers, whether to add a real production profile (`ENVIRONMENT` → `production` plus a
  `src/config.production.php`, a file name `.gitignore` already reserves). That switch also turns off the
  `POST /api/notifications/test` route and changes the ORM cache, so test it before relying on it.

---

## What's actually in this repo vs. what still needs building

| Piece | Status |
|---|---|
| Dev/server Docker stack (`docker-compose.yml`, `Dockerfile`, `nginx.conf`) | **Exists** — see `README-Docker.md` (its postgres/adminer sections describe an older compose file; `docker-compose.yml` is the source of truth) |
| PostgreSQL | **Not in the stack** — provide it (section 1) |
| SQL installer (`install_system.js`, `npm run sql`) | **Exists** — interactive, needs `psql` (section 4a) |
| `src/config.development.php` template | **Does not exist** — copy from a working environment (section 2) |
| Production-specific compose file, multi-stage prod `Dockerfile`, `.env.prod` template, production config profile | **Does not exist** |
| Reverse proxy + TLS (Caddy/Nginx+certbot) | **Does not exist** — plain HTTP only today |
| Sub-folder deployment wiring in `nginx.conf` | **Does not exist** — the shim is in the repo, the nginx lines are not (section "Sub-folder deployments") |
| Scheduled DB backups / sidecar | **Does not exist** — manual `pg_dump` only |
| `deploy.sh` / one-command redeploy | **Does not exist** — manual steps in section 5 |
| CI/CD (`.github/workflows/`) | **Does not exist** — no `.github/` folder in this repo |
| Hardening of published ports / MinIO credentials | **Not done** (section 1) |
| ONLYOFFICE Document Server | **External dependency, not deployed by this repo.** Its URL and secret are set in `src/config.development.php`, not `.env`. |
| File storage | **DigitalOcean Spaces** (`DO_SPACES_*` / `UPLOAD_DEST_PATH`), not the local MinIO container that ships in `docker-compose.yml` for dev. |

For questions or issues, check `system_docs/developerguide/DEVELOPER-GUIDE.md` (and `system_docs/libis/README.md`
for the LIBIS integration) or contact the ITBS engineering team.
