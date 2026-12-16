# FIMS NHA — Financial Information Management System

A financial system for the **National Housing Authority (NHA)**, also referred to internally as
**AFIMS** (Accounting and Financial Information Management System).

> **This checkout is a from-scratch rebuild**, started 2026-11-06, branch `documents`. It is a
> single, unified PHPMaker 2024 + Slim 4 project named `FIMS` — **one flat project**, not a
> per-module folder split (`UAC/`, `FMD/`, `ACCOUNTING-*/`, `TREASURY/`, `REGIONAL/`, …) like older
> NHA FIMS codebases. If you've worked on a predecessor project, drop that mental model here.
>
> **The authoritative, up-to-date reference is
> [`system_docs/developerguide/DEVELOPER-GUIDE.md`](system_docs/developerguide/DEVELOPER-GUIDE.md).**
> This README is a short orientation; the Developer Guide has the full architecture, conventions,
> known issues, and feature-by-feature inventory — read it before building anything non-trivial.

---

## What's built so far

> Updated 2026-12-02 from a grep-level re-verification against the live `app/` tree — see
> [`system_docs/MODULES-VERIFIED-README.md`](system_docs/MODULES-VERIFIED-README.md) for the full
> module-by-module list (pages + services, by department) and
> [`system_docs/cross-match-developermodules-srs.md`](system_docs/cross-match-developermodules-srs.md)
> for how each module lines up against the SRS. **Don't trust older docs/notes over those two** —
> several previously-claimed features (a Payable Registry, FAR 1–5 reports, Petty Cash, a Cash
> Advance & Liquidation workflow) turned out not to exist anywhere in this codebase when
> re-checked. (The LIBIS integration was absent at that check; the LIBIS API was added afterwards —
> see "Integrations and API documentation" below.)

This repo currently implements substantially more than a planning slice — all three core departments
have real, wired modules:

- **User Access & Administration** (`uac` schema) — login/session, users, roles, permissions,
  departments, positions, document/header config, file manager, workflow engine, audit logs.
- **Financial Management Department** (`fims` schema) — Budget Request → Revision → Allocation
  cycle, Corporate Operating Budget, Memo Request (CBA/RFA/LAA), Fund Tracking (SARO/NCA/Trust/
  Supplemental), FMR, BUR, Status of Funds, Chart of Accounts, Responsibility Centers, Programs/
  Sub-Programs/Projects, Vendors, Purchase Orders.
- **Accounting Department** — Disbursement Vouchers, Journal Entry Vouchers, General/Subsidiary
  Ledger (incl. a per-project/per-program ledger view), Trial Balance, Opening/Closing Balance, Bank
  Reconciliation (with a Draft→Prepared→Reviewed→Certified approval workflow), Financial Statements,
  Deduction Remittance / Withholding Tax (incl. annualization), Collections, Accountable Officers /
  Fidelity Bond, Property Records, a PPE/Inventory financial-view cluster (Work-In-Process,
  Construction-in-Progress, Fixed Assets, Merchandise Inventory, Investment Property,
  Property-for-Distribution), and a full Payroll system.
- **Treasury Department** — Check Processing, Bank Account Management, Cash Position, FTLA, Fund
  Sweeping, Fidelity Bond.
- **Integrations** — the **LIBIS API** (`/LIBIS/api/v1/*`, LIBIS calls FIMS: chart of accounts, bank
  accounts, OR/SI series register) and a **LIBIS sales pull** (FIMS calls LIBIS: Merchandise
  Inventory → Sales Register). Both are described below.
- **API documentation** — Swagger / OpenAPI for the whole `/api` and for the LIBIS API.

Known gaps, confirmed absent as of 2026-12-02: a Payable Registry / AP subsidiary ledger, FAR 1–5
reports, a dedicated Cash Advance & Liquidation workflow, Petty Cash, and Regional/District office
scoping. See Developer Guide §12 and the cross-match doc's §11/§12 for the full gap list.

---

## Architecture at a glance

| Layer | Technology |
|---|---|
| Language | PHP 8.1+ |
| Code generator | PHPMaker 2024 (`controllers/`, `models/`, `views/`) |
| Web framework | Slim 4 (routing, middleware, DI container) |
| Database | PostgreSQL — schemas `uac` and `fims` |
| Auth | JWT (`firebase/php-jwt`), cookie + bearer token |
| Frontend | Bootstrap 5, AdminLTE 3, jQuery, DataTables, SweetAlert2 |
| Containerization | Docker Compose |
| Reverse proxy | Nginx, app served on `http://localhost:8090` |

Two front controllers share the same framework code and DI container: `index.php` (pages, base path
`/`) and `api/index.php` (a separate Slim app, base path `/api` — every route in `app/routes/*.php`
is reached externally with an `/api` prefix). Full detail in Developer Guide §2.

---

## Integrations and API documentation

### LIBIS

There are two separate LIBIS links, in opposite directions:

| Direction | What | Where |
|---|---|---|
| **LIBIS → FIMS** | The LIBIS API: `health`, `login`, `logout`, `chart-of-accounts`, `bank-accounts`, `invoice-inventory/register`, `/deliver`, `/list`, `/tag-status` (9 endpoints under `/LIBIS/api/v1/`) | `LIBIS/api/v1/<name>/index.php` + `LIBIS/app/services/Libis*Service.php` |
| **FIMS → LIBIS** | Lot sales pulled for the Merchandise Inventory → Sales Register tab | `app/services/LibisSalesService.php`, `app/routes/libis_sales.php`; `LIBIS_API_BASE` / `LIBIS_API_KEY` in `.env` |

Things worth knowing about the LIBIS API (full detail in
[`system_docs/libis/README.md`](system_docs/libis/README.md)):

- The endpoints are plain PHP entry points that **bypass Slim/PHPMaker** on purpose, so LIBIS keeps
  its own small, stable contract. They read the current `fims` schema (`chart_of_accounts`,
  `bank_accounts`, `or_si_series`, plus the new `or_si_deliveries` and `libis_account_types`).
- **Only a LIBIS account may use it** — a `uac.users` row whose `profile` JSON has
  `"system":"LIBIS"` (the seeded `libis_service` account). Any other FIMS account gets the same
  `401 Invalid credentials.` as a wrong password. The reverse also holds: a LIBIS account cannot log
  in to FIMS, and its token is refused by the FIMS `/api` routes.
- Tokens are JWTs (HS512, shared `JWT_SECRET`), one live token per account, kept in
  `uac.jwt_sessions`; default lifetime is about 10 years (`LIBIS_JWT_EXPIRE_TIME` shortens it).
- **One-time setup per database:** run table `69` + `70` and seed `53` under `01 - fims`, and uac
  seed `10 - libis_service_account.sql` (the account is created **inactive with no usable
  password** — set one, the command is in that file's header and in the LIBIS README). A normal
  installer run already includes these files. **Reload nginx** after pulling: `nginx.conf` has a
  `LIBIS` block, and the bind-mounted config only takes effect after
  `docker compose exec nginx nginx -s reload`.

### Swagger / OpenAPI

Two documents, generated from the code (no spec file to keep in step):

| Document | URL (dev) | Covers |
|---|---|---|
| FIMS API | http://localhost:8090/swagger-docs/fims/swagger-ui.php | every `/api` route in `app/routes/` (~760 operations) |
| LIBIS API | http://localhost:8090/swagger-docs/libis/swagger-ui.php | the 9 `/LIBIS/api/v1/*` endpoints (written by hand) |

- Each folder also serves the raw spec at `api-docs.php` (add `?pretty=1` to read it, `?refresh=1`
  to rebuild the cache; the first FIMS build takes ~10 s).
- Click **Authorize** or just use **Try it out** on a login endpoint — the page fills in the JWT for
  you. The two documents use different tokens (an app token is not a LIBIS token), so authorize
  each separately.
- It uses the local `swagger/` UI files (no CDN). The generator is `_shared/Swaggerize.php`; it
  reads the route files, so a new route appears on the next rebuild.
- **Production gate:** both documents answer `404` when the app runs as `production`
  (`ENVIRONMENT` in `src/config.php` or `APP_ENV` in `.env`). Set `SWAGGER_ENABLED=true` in `.env`
  to publish them on purpose, or `SWAGGER_ENABLED=false` to switch them off anywhere.
- An operation shows a lock only when its route carries `$jwtMiddleware`. When the Swagger page was
  added, a number of route files (for example Check Processing, Cash Position, Bank Management)
  had no `$jwtMiddleware` at all, so those operations show no lock — and answer without a token.
  The Swagger page reports the code as it is; it does not change it. Re-check before relying on
  a route being protected.

---

## Directory map

```
fims-nha/
├── app/                  # Almost all hand-written code: pages, API services, API routes
│   ├── README.md          #   folder-local conventions (auto-discovery, namespace prefixes)
│   ├── pages/              # Custom page bodies (form/, readone/, po/ subfolders)
│   ├── routes/              # Slim route files (auto-discovered) + README.md (endpoint reference)
│   ├── services/             # Business-logic service classes (auto-discovered)
│   └── lib/                   # Hand-written helpers wired by hand (not auto-discovered)
├── controllers/          # PHPMaker-generated controllers
├── models/                # PHPMaker-generated page/table models
├── views/                 # PHPMaker-generated view wrappers
├── src/                    # Framework: DI definitions, attributes, middleware, permissions
├── _shared/                 # Cross-cutting: auth, page permissions, workflow engine, notifications,
│                             # file manager, document/editor, chat widget, job queue
├── _guidelines/              # House style guides — read before writing new pages/routes
├── _assets/sql/                # SQL source tree (schema + seed data), see its own README.md
├── _assets/sql-consolidated/    # GENERATED by `npm run sql-consolidated` — never edit by hand
├── LIBIS/                        # LIBIS API: api/v1/<endpoint>/index.php + app/services/Libis*Service.php
├── swagger-docs/                  # Swagger pages: fims/ (whole /api) and libis/ (the LIBIS API)
├── swagger/                        # Swagger UI static files (local, no CDN)
├── system_docs/                 # Developer Guide, ERD notes, module SRS docs; general/ = payroll and other project guides; libis/ = LIBIS API guide
├── install_system.js              # SQL + composer installer
├── consolidate_sql.js              # writes the consolidated SQL copy (files only, runs nothing)
├── docker-compose.yml               # php / nginx / postgres / redis / minio / adminer
└── composer.json                      # `composer routes` regenerates the attribute route cache
```

Don't hand-edit `controllers/`, `models/`, or `views/` unless you know PHPMaker's generation model —
they wrap around what's in `app/`.

---

## Setup

### Prerequisites
- Docker + Docker Compose (recommended path)
- Alternatively, locally: PHP 8.1+, PostgreSQL 14+, Composer 2+, Node.js 18+

### Run with Docker

```bash
docker-compose up -d
```

First boot runs `composer install` automatically. This brings up:

| Service | URL | Notes |
|---|---|---|
| App (nginx) | http://localhost:8090 | Main entry point |
| PostgreSQL | localhost:5433 | db `fims`, user `postgres` / `123456` |
| Redis | localhost:6380 | |
| MinIO (S3 console) | http://localhost:9021 | API on 9020 |
| Adminer | http://localhost:8091 | DB browser |

Load the schema (empty until this runs):

```bash
node install_system.js             # interactive: SQL, composer install, or both
node install_system.js --sql-only  # SQL only
```

(`npm run install-system` and `npm run sql` are the same two commands.) This executes the ~390
`.sql` files under `_assets/sql/` in folder-number order (`00 - public` → `00 - uac` → `01 - fims`).
On a database that already has data, answer **only new** at the prompt — "new" is tracked in
`.sql_run_history.json`. See `_assets/sql/README.md` for the folder layout.

#### Consolidated SQL (optional)

The same SQL can be written out as a handful of big files, for reading, diffing or running by hand.
There are two commands, kept apart on purpose:

```bash
npm run sql-consolidated       # only WRITES _assets/sql-consolidated/ — never connects, never runs SQL
npm run install-consolidated   # regenerates it, then RUNS it into a database you name
npm run resurrect              # rebuilds the live database fresh but keeps its uac data (old one -> backup-fims-001)
```

- `sql-consolidated` writes `by-phase/` (9 files, installer order) and `by-schema/` (`public`, `uac`,
  `fims`). The generated files are never edited by hand — change the sources and run it again.
- `install-consolidated` asks for host, port, user, password and the **database name**. A new name
  is created; an existing one is only dropped and recreated if you answer yes (the default is no).
  It then shows `Run 9 SQL file(s) against user@host:port/db?` before anything runs.
- It is a **fresh-database install only**: it always runs every file and never reads or writes
  `.sql_run_history.json`. Don't follow it with `npm run sql` on the same database (that would run
  every file again) — add later SQL files there by hand with `psql`.
- Both need `psql`; if it isn't on your `PATH`, set `PSQL_PATH` or the installer asks for it. Seen
  from the host, the Docker Postgres is port `5433`.

Details and a way to check the files on a throwaway database: `_assets/sql/README.md`,
"Consolidated copy".

After adding or changing a `#[Map(...)]` route attribute on a controller, regenerate the route
cache:

```bash
docker exec fims-nha-php sh -lc "composer routes"
```

### Default login

`superadmin` / `superadmin123` — seeded by
`_assets/sql/00 - uac/04 - seed_data/01 - superadmin_user.sql`. Passwords are stored case-folded
(hash is of the lowercased password).

---

## Documentation

| Document | Covers |
|---|---|
| **[`system_docs/developerguide/DEVELOPER-GUIDE.md`](system_docs/developerguide/DEVELOPER-GUIDE.md)** | **Start here.** Full architecture, conventions, known issues, feature-by-feature inventory |
| [`system_docs/MODULES-VERIFIED-README.md`](system_docs/MODULES-VERIFIED-README.md) | Grep-verified module list by department (pages + services), stub pages, and features confirmed not to exist |
| [`system_docs/cross-match-developermodules-srs.md`](system_docs/cross-match-developermodules-srs.md) | Module-by-module alignment against the SRS docs and the simplified-FIMS proposal |
| `app/README.md` | Conventions inside `app/` (auto-discovery, namespace prefixes, adding a feature) |
| `app/routes/README.md` | Authoritative per-endpoint reference for the routes it covers |
| `_guidelines/page-creation-guidelines.md` | Page body patterns: data loading, modals, DataTables wiring |
| `_guidelines/api-route-service-guidelines.md` | Service/route implementation, query patterns, middleware, transactions |
| `_assets/sql/README.md` | SQL folder conventions, `install_system.js` usage, and the consolidated copy (`sql-consolidated` / `install-consolidated`) |
| [`system_docs/libis/README.md`](system_docs/libis/README.md) | The LIBIS API — endpoints, one-time setup, authentication, how the data maps to FIMS, differences from the earlier module, known gaps |
| Swagger UI — `/swagger-docs/fims/swagger-ui.php`, `/swagger-docs/libis/swagger-ui.php` | Live, try-it-out API reference for the whole `/api` and for the LIBIS API (dev only unless `SWAGGER_ENABLED=true`) |
| `system_docs/ERD/` | Entity-relationship diagrams for `uac` + `fims` |
| `system_docs/modules/*.docx` | Full target-scope SRS (roadmap, not current state) |
| `README-Docker.md` | Local dev Docker stack — ports, container names, the `DB_HOST` gotcha (app talks to a native host Postgres by default, not the dockerized one) |
| `README-DEPLOY.md` | On-prem deployment — honestly flags what's real (the dev stack) vs. not yet built (TLS, backups, CI/CD) |
| `README-installation.md` | Install and run on your own machine — `npm install`, `composer update`, `npm run install-consolidated`, `docker compose up -d` |

---

## Where to start (new contributor)

1. `docker-compose up -d`, load the schema, log in as `superadmin` / `pass`.
2. Read `_guidelines/page-creation-guidelines.md` and `_guidelines/api-route-service-guidelines.md`.
3. Read **Developer Guide §4** to understand the two ways a feature gets built here (PHPMaker-
   generated CRUD vs. hand-built custom page), then trace one working feature end-to-end —
   `ResponsibilityCenterPage` is a good choice: page → route → service → table.
4. Check Developer Guide §7 and §13 before touching anything that looks odd — several known,
   already-diagnosed issues and stale-doc traps are documented there.
