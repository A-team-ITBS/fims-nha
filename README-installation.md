# FIMS NHA — Install and Run (local)

How to get the system installed and running on your own machine.

- Putting it on a server: [`README-DEPLOY.md`](README-DEPLOY.md)
- The Docker stack in detail (containers, ports, volumes): [`README-Docker.md`](README-Docker.md)
- Orientation and architecture: [`README.md`](README.md) and the
  [Developer Guide](system_docs/developerguide/DEVELOPER-GUIDE.md)

---

## 1. What you need

| Tool | Why |
|---|---|
| **Node.js 24+** and npm | The SQL installer (`install_system.js`) and the Word-document generator run on it (`package.json` → `engines`) |
| **Composer 2** and **PHP 8.1+** with the `intl` extension | Installs the PHP packages on your machine (`composer.json` requires `ext-intl`) |
| **PostgreSQL** with **`psql`** | The database. The Docker stack does **not** include one (see step 3 of "Install") |
| **Docker Desktop** | Runs the app — PHP-FPM, Nginx, Redis, MinIO, EMQX |

---

## 2. Two files that are not in git

Put these in place **before** you start the app. Neither is created for you.

| File | What to do |
|---|---|
| `.env` | `cp .env.example .env`, then edit. At minimum: `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASSWORD`, `DB_NAME=fims` (the `.env.example` default `govflow360_nha` is an old project's name), and `API.FIMS_URL=/api` — without that one every API call fails with *"Undefined index"*. Use `DB_HOST=host.docker.internal` when the database is Postgres on your own machine (the app runs inside a container). |
| `src/config.development.php` | **Required** — every page fails with *"Failed opening required … config.development.php"* without it. It is git-ignored and there is no template in the repo: copy it from a working environment (a teammate's checkout). |

---

## 3. Install

From the repo root:

```bash
npm install
composer update
npm run install-consolidated
```

**`npm install`** — installs the Node packages the installer needs (`chalk`, `inquirer`, `fs-extra`) and
`docx`, which the app calls (through `node`) to generate Word documents. Without it, DOCX downloads fail
with "generation failed".

**`composer update`** — installs the PHP packages into `vendor/`. (`composer install` does the same from
the exact versions in `composer.lock` and leaves that file untouched; `update` re-resolves them and may
change `composer.lock`.)

**`npm run install-consolidated`** — builds the database. It regenerates the consolidated SQL
(`_assets/sql-consolidated/by-phase/`, 9 files in installer order) from the sources under `_assets/sql/`,
then runs them into a database you name. It asks, in order:

| Prompt | Answer |
|---|---|
| PostgreSQL host / port | `localhost` / `5432` for Postgres on your machine |
| PostgreSQL username / password | your Postgres login |
| **Database name** | **`fims`** — the prompt's own default (`health_sync_db`) is not this system's database. Whatever you type must match `DB_NAME` in `.env`. |

Then it shows `Run 9 SQL file(s) against user@host:port/db?` — nothing runs until you confirm.

- A **new** database name is created for you.
- An **existing** one is dropped and recreated only if you answer yes. **The default is No**; yes erases
  everything in it.
- It needs `psql`. If it is not on your `PATH` the installer looks in `Program Files\PostgreSQL\*\bin`, and
  otherwise asks for the path (or set `PSQL_PATH`).
- It is a **fresh-database install**: it always runs every file and does not use `.sql_run_history.json`.
  Do not follow it with `npm run sql` on the same database — that would run every file again.

When it finishes the database has the `public`, `uac` and `fims` schemas with their seed data, including
the `superadmin` account.

---

## 4. Run

```bash
docker compose up -d
```

The first start builds the PHP image and runs `composer install` inside the container. Then open
**http://localhost:8090** and log in:

| Username | Password |
|---|---|
| `superadmin` | `superadmin123` (seeded by `_assets/sql/00 - uac/04 - seed_data/01 - superadmin_user.sql`) |

Change it on anything that is not a throwaway machine.

What the stack starts:

| Service | Address | Notes |
|---|---|---|
| App (Nginx) | http://localhost:8090 | The entry point |
| Redis | localhost:6380 | Cache / queues |
| MinIO | http://localhost:9021 (API 9020) | S3-compatible storage; uploads go to the `DO_SPACES_*` / `UPLOAD_DEST_PATH` target in `.env`, not here, unless you repoint it |
| EMQX | http://localhost:18083 | MQTT broker for live notifications; optional — the bell polls without it |

Quick checks:

```bash
curl http://localhost:8090/LIBIS/api/v1/health     # liveness + a database ping
```

API docs (development only): http://localhost:8090/swagger-docs/fims/swagger-ui.php

Stop with `docker compose down`.

> The container keeps its own `vendor/` in a Docker volume (`fims-vendor`), separate from the `vendor/`
> that `composer update` fills on your machine. After a change to `composer.json` / `composer.lock`, update
> the container's copy too: `docker compose exec php composer install`.

---

## 5. After you pull new code

| What changed | Do |
|---|---|
| `composer.json` / `composer.lock` | `docker compose exec php composer install` (and `composer install` on your machine if you run PHP there) |
| `package.json` | `npm install` |
| New `.sql` files, on a database that already has data | `npm run sql` and answer **only new** at the prompt — new files are tracked in `.sql_run_history.json` |
| A route returns 404 after adding a `#[Map(...)]` attribute | `docker compose exec php sh -lc "composer routes"` |
| `nginx.conf` | `docker compose exec nginx nginx -s reload` |

To start over with an empty database, run `npm run install-consolidated` again with the same database name
and answer **yes** to recreating it.

---

## 6. The npm scripts

| Command | What it does |
|---|---|
| `npm run install-consolidated` | Regenerates the consolidated SQL and **runs it into a database you name** — a fresh install |
| `npm run sql-consolidated` | Only **writes** `_assets/sql-consolidated/`. Never connects to a database |
| `npm run resurrect` | Rebuilds the live database from the consolidated SQL **and keeps its `uac` data**: saves a backup file to `_backups/`, renames `fims` to `backup-fims-001` (left untouched), installs a new `fims`, copies the `uac` schema's data across. See [`_assets/sql/README.md`](_assets/sql/README.md) |
| `npm run sql` | Runs the SQL sources one by one (`00 - public` → `00 - uac` → `01 - fims`); "only new" skips what `.sql_run_history.json` says already ran |
| `npm run install-system` | The interactive installer: SQL, `composer install`, or both |
| `npm run sql-reset` | Maintenance-folder SQL only — currently a no-op (there are no such files) |

The SQL folder layout and the consolidated copy are explained in [`_assets/sql/README.md`](_assets/sql/README.md).

---

## 7. If something goes wrong

| Symptom | Cause / fix |
|---|---|
| Every page: *Failed opening required … config.development.php* | `src/config.development.php` is missing (section 2) |
| Pages load but fail with *Undefined index* | `API.FIMS_URL` is not set in `.env` (section 2) |
| *relation "fims.…" does not exist* | The SQL did not run, or `DB_NAME` / `DB_HOST` in `.env` points at a different database than the one you installed into |
| The container cannot reach your Postgres | Use `DB_HOST=host.docker.internal` in `.env`, and make sure Postgres accepts the connection (`listen_addresses`, `pg_hba.conf`) |
| *psql was not found in PATH* | Put PostgreSQL's `bin` folder on your `PATH`, or set `PSQL_PATH` to `psql.exe` |
| *DOCX generation failed* | Run `npm install` at the repo root (it installs `docx`) |
| `composer` stops on a missing `ext-intl` | Enable `intl` in your PHP's `php.ini` (or run composer inside the container) |
| Login fails for `superadmin` | Seeded password is `superadmin123`; the SQL seed (`01 - superadmin_user.sql`) must have run |

The LIBIS integration account (`libis_service`) is created **inactive with no usable password**; it is only
needed if LIBIS calls this system. Setup is in [`system_docs/libis/README.md`](system_docs/libis/README.md).
