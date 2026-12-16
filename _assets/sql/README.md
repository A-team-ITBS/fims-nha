# SQL Schema Directory — FIMS NHA

> **Status:** rewritten 2026-11-09 to match what's actually in this folder and a verified dry-run
> install. The previous version of this file described a much larger, older architecture (371
> files, 9 schemas, an `ACCOUNTING-BAPD/sql/` tree, `npm run …` wrappers) that predates this repo's
> 2026-11-06 rebuild — none of that applies anymore. See
> `system_docs/developerguide/DEVELOPER-GUIDE.md` §11 for why these docs drift from the code.

This folder contains the SQL that builds the FIMS NHA database — **49 `.sql` files** across 3
module folders. Scripts are discovered and executed in natural (numeric-aware) path order by
`install_system.js` at the repo root.

```bash
node install_system.js             # interactive: SQL, composer install, or both
node install_system.js --sql-only  # SQL only, skip composer
```

`package.json` also has short `npm run` wrappers: `install-system` (= `node install_system.js`),
`sql` (= `--sql-only`), `sql-reset` (= `--reset-only`), `sql-consolidated` and `install-consolidated`.
**`npm run sql-consolidated` does not run any SQL** — it only writes the consolidated copy of the
scripts into `_assets/sql-consolidated/`. **`npm run install-consolidated`** is the one that runs that
copy, against a database you name (see "Consolidated copy" below).

---

## Folder Structure (as it exists today)

```
_assets/sql/
├── 00 - public/              2 files  — extension + schema setup, runs first
├── 00 - uac/                11 files  — User Access Control (uac schema)
│   ├── 01 - table/           3 files  — CREATE TABLE
│   ├── 02 - alter_table/     4 files  — ALTER TABLE
│   ├── 03 - views/           1 file   — CREATE VIEW
│   └── 04 - seed_data/       3 files  — INSERT seed/sample data
└── 01 - fims/                 budgeting/procurement/reference data (fims schema)
    ├── 01 - table/            CREATE TABLE
    ├── 02 - alter_table/      ALTER TABLE (every alter on a fims table, in one flat numbered folder)
    ├── 03 - views/            CREATE VIEW
    ├── 04 - seed_data/        INSERT seed/sample data
    └── 05 - maintenance/      manual, parameterized utility scripts — excluded from install, run by hand
```

Unlike the old multi-schema FIMS project, folders here are organized **module-first, then
phase-type**, not phase-first-then-module. `00 - public` and `00 - uac` sort before `01 - fims`
because of the leading number; within each module folder, the phase-type subfolder decides order.

### `01 - fims` is 5 folders — consolidated from what used to be 9

`01 - fims` used to have two separate `alter_table` folders (an early pre-seed batch and a later
post-seed batch), a `sample_data`/`seed_data` split, and its own `maintenance` folder — nine folders
in total. These were consolidated down to the 5 shown above:

- **All alters now live in one `02 - alter_table`.** The old "two batches" distinction (alters that
  must run before seed data vs. after) is gone because **all of `02 - alter_table` now runs before
  `04 - seed_data`**, full stop — see the loader order below. When you add a new alter, it always
  goes in `02 - alter_table`, numbered after the current highest file there.
- **`sample_data` and `seed_data` merged into one `04 - seed_data`.** This repo never meaningfully
  distinguished the two; splitting them just added a second place to look.
- **`maintenance` was renamed from `06 -` to `05 -`** to close the gap left by the folder merges
  above — it's still excluded from the installer the same way (see `EXCLUDED_SQL_DIR_NAMES` in
  `install_system.js`).

Trivially-duplicate migration pairs (two files touching the exact same table/columns with no
dependency between them, found during the consolidation) were merged into one file each; nothing
else about individual file contents changed.

### Number reuse within a phase folder

Files inside a phase folder are numbered `01 - name.sql`, `02 - name.sql`, etc., but **this repo
does reuse the same number across sibling files** when they have no dependency on each other —
e.g. `_assets/sql/01 - fims/01 - table/05 - budget_rev.sql` and
`05 - fims_expense_class.sql` share `05`; ties break alphabetically on the rest of the filename.
This works as long as the two files genuinely don't depend on each other. If your new file *does*
depend on an earlier one in the same folder, give it the next free number — don't rely on the tie-
break order.

---

## How `install_system.js` Discovers and Orders Files

```js
sqlRoots = [
    path.join(process.cwd(), '_assets', 'sql'),
    path.join(process.cwd(), 'ACCOUNTING-BAPD', 'sql')   // does not exist in this repo
];
```

The second root is a leftover from the predecessor project. The script checks
`fs.pathExists()` before walking any root, so a missing folder just contributes zero files —
**verified harmless** by a full dry-run install (see "Verified" below).

- All `.sql` files are found recursively under each root, **excluding** any directory literally
  named `node_modules`, `.git`, `07 - cross-module-demo`, or `03 - afims` (case-insensitive). None
  of the last two currently exist in this repo — this exclusion list is forward-looking /
  carried over, not describing anything present today.
- Files are sorted with `localeCompare(..., { numeric: true })` — natural sort by full path, so
  `02 - alter_table` always sorts before `03 - alter_table`, and `9 - x.sql` sorts before
  `10 - x.sql`.
- Any file under a folder named `07 - schema_maintenance_structure` (or matching
  `NN - maintenance.sql`) is hoisted to run *after everything else*. **No file in this repo
  currently matches that pattern** — the hoist step is a no-op today, kept for when/if a
  maintenance folder is added.

---

## Running the Installer

```bash
node install_system.js                 # interactive: prompts for run mode, then Postgres connection
node install_system.js --sql-only      # SQL only, skip composer install
node install_system.js --composer-only # composer install only, skip SQL
node install_system.js --reset-only    # maintenance files only — currently a no-op (none exist)
node install_system.js --truncate-only # wipe transaction tables — currently throws, see caveat below
node install_system.js --consolidated  # regenerates the consolidated copy, then RUNS it — see caveat below
```

Without flags, it prompts for:
1. **Run mode**: all steps / SQL only / composer only / truncate only / cancel.
2. **Postgres connection**: host, port, username, password, database name. Defaults are leftover
   from an unrelated template (`port` defaults to `5432`, `database` defaults to
   `health_sync_db`) — if you're connecting to the Docker Compose Postgres from the host machine,
   type **port `5433`** (the mapped port in `docker-compose.yml`), and your real database name.
3. If the database doesn't already exist, it's created; if it does, you're offered a DROP + recreate
   (say no to keep your data).
4. **Run ALL files or only NEW ones** — "new" is determined by `.sql_run_history.json` at the repo
   root, which records every file path that ran successfully. Use *ALL* on a fresh database, *NEW*
   after pulling changes.

`ON_ERROR_STOP=1` is set for every `psql` invocation, so **one SQL error stops the whole run
immediately**, and the failed file is not recorded in history.

### Caveats on the less-common flags

- **`--consolidated`** regenerates the consolidated copy (`consolidate_sql.js`), then **runs** its
  `by-phase/` files against the database you pick — normally started with `npm run
  install-consolidated`. It is always a fresh-database install ("run ALL" only, no "only new"
  question) and it never reads or writes `.sql_run_history.json`. It is **not** what `npm run
  sql-consolidated` does (that only writes files).
- **`--truncate-only`** reads
  `_assets/sql/07 - CROSS-MODULE-DEMO/01 - RESET_truncate_transactions.sql`, which **does not exist
  in this repo** (there is no cross-module demo dataset here yet). It fails with a clear
  `Truncate script not found: …` error rather than doing anything destructive — safe, just
  currently unusable.
- **`--reset-only`** runs only maintenance-folder files; since none exist yet, it prints "No
  maintenance SQL files found" and exits cleanly.

---

## Consolidated copy (`npm run sql-consolidated`)

```bash
npm run sql-consolidated      # = node consolidate_sql.js
```

Puts all the SQL of `_assets/sql/` into a few big files, for reading, diffing or running by hand.
**It only writes files** — it never connects to a database and never runs a script. Output goes to
`_assets/sql-consolidated/`:

| Folder | What is in it |
|---|---|
| `by-phase/` | One file per phase folder, numbered in installer order: `00 - public`, `01 - uac_table`, `02 - uac_alter_table`, `03 - uac_views`, `04 - uac_seed_data`, `05 - fims_table`, `06 - fims_alter_table`, `07 - fims_views`, `08 - fims_seed_data` (a folder with no `.sql` file gets no output file). Run them with `psql`, in numeric order. |
| `by-schema/` | One file per module folder: `00 - public`, `01 - uac`, `02 - fims` — the same SQL in the same order, one file per schema. |

- Same file set and order as the installer: everything under `_assets/sql/` except `node_modules`,
  `.git`, `07 - cross-module-demo`, `03 - afims` and `05 - maintenance` (manual utility scripts).
- Every source file is copied unchanged under a `-- FROM: <path>` banner, with a transaction and
  session reset between files (and `client_encoding` set back to UTF8 — `RESET ALL` undoes it).
- **Never edit the generated files** — each run deletes and rewrites the `.sql` files it generated
  (a file you put in those folders yourself is left alone). Edit the sources in `_assets/sql/` and
  run the command again.
- The output is not git-ignored; whether to commit it is the team's choice.

### Install it into a database you choose (`npm run install-consolidated`)

```bash
npm run install-consolidated      # = node install_system.js --sql-only --consolidated
```

Like `npm run install-system`, but the SQL it runs is the consolidated copy (regenerated first, so it
is never stale). It asks:

1. **PostgreSQL host, port, username, password and database name** — type the database you want it
   installed into (the Docker Compose Postgres, seen from the host, is port `5433`). If `psql` is not
   on your PATH it first asks which `psql.exe` to use (or set `PSQL_PATH`).
2. A database name that **does not exist yet is created**. If it **already exists** it asks
   "Overwrite it (DROP and recreate)?" — the default is **No**, which stops with the database left
   exactly as it was.
3. `Run 9 SQL file(s) against user@host:port/database?` — answer `n` and nothing is run.

It is a fresh-database install: there is no "all or only new" question (always all), and
`.sql_run_history.json` — one list for the whole machine, not one per database — is neither read nor
changed, so installing into a test database never makes your normal `npm run sql` believe files
already ran on the real one. For the same reason do not follow it with `npm run sql` on that same
database (the normal installer would run every file again); add later SQL files there by hand with
`psql`.

### Rebuild the live database but keep the user accounts (`npm run resurrect`)

```bash
npm run resurrect      # = node resurrect.js
```

For when the database in use has to be rebuilt from the current SQL (new tables, new seed data) **without
losing the `uac` data** (users, user levels, permissions, departments, positions ...). It asks host, port,
username, password and the database name (default `fims`) **once**, shows the plan, and only goes on if you
answer yes (default: No):

1. **Backup file:** `pg_dump` of the whole live database to `_backups/backup-fims-001_<date>_<time>.sql`
   (plain SQL; the folder is git-ignored). If this fails nothing has been touched yet.
2. **Renames** `fims` to `backup-fims-001` (`-002`, `-003` ... if that name is taken). Everyone connected to
   it is disconnected — a running app gets errors until step 4 is done.
3. **Deletes every `.sql` file in `_assets/sql-consolidated/`** (`by-phase/` and `by-schema/`, also a file you put
   there by hand — the installer runs everything in `by-phase/`) and generates the consolidated SQL anew
   (= `node consolidate_sql.js --clean`; with npm: `npm run sql-consolidated -- --clean`). The plan shows how many files will be deleted. Plain
   `npm run sql-consolidated` is unchanged: it only replaces the files it generated itself.
4. Creates a new empty `fims` and runs the 9 `by-phase/` files in it (= `npm run install-consolidated`).
5. Copies the **data** of the `uac` schema from `backup-fims-001` into the new `fims`, replacing the `uac` seed
   rows, then checks that every copied table has the same row count. Sequences are not lowered below what
   the backup had, so ids that were used before are not handed out again.

- **The old database is never changed.** `backup-fims-001` is the old `fims` renamed, `uac` included: the
  copy only *reads* from it, and every write (delete of the seed rows, load, sequence fix) goes to the new
  `fims`. The backup file is a second copy taken just before the rename.
- **Only `uac` data comes across.** Everything else the old database held (`fims.*` transactions ...) stays
  in `backup-fims-001` and in the backup file — it is not copied.
- **Restore the backup file** into an empty database with `psql`:
  `createdb backup_restored` then `psql -d backup_restored -f _backups/<file>.sql`. (The file is made by the
  `pg_dump` on your machine; if the server is older than 17 the one line `SET transaction_timeout = 0;` that a
  pg_dump 17 writes is blanked out, otherwise the server would refuse the file.)
- Step 5 is one transaction: if it fails (typically a `uac` column the backup has and the new structure does
  not) nothing is changed in the new `uac`, and the error is printed. It does not use `TRUNCATE`: other
  schemas hold foreign keys into `uac` (`fims.* -> uac.users / departments / offices`), so `TRUNCATE ... CASCADE`
  would empty seeded `fims` tables. It switches foreign-key triggers off for that transaction instead —
  **the database user must be a superuser** (same as `--disable-triggers` in the other restore commands).
- If anything fails after the rename, it tells you the old data is safe in `backup-fims-NNN` and asks whether to
  **roll back** (drop the half-built new `fims`, rename the backup back). Default Yes when the failure was
  before the copy, No when only the copy failed.
- If `fims` does not exist there is nothing to back up: it stops and points you to `npm run install-consolidated`.
- Needs `psql` and `pg_dump` (same lookup as the installer: `PATH`, or `PSQL_PATH` / `PG_DUMP_PATH`, or it asks).
  A `pg_dump` older than the server is refused by pg_dump itself — then step 1 stops before anything is changed.
- `.sql_run_history.json` is not read or written.

**Verified 2026-12-16** on a throwaway Postgres 16 (not the Docker `fims-nha-postgres`), with pg_dump/psql 17:
a snapshot of every table's rows (md5) and every sequence taken before the run was **identical** to the
renamed `backup-fims-001` afterwards (290 lines, `uac` included), and identical to a fresh database restored
from the backup file with `psql`. In the new `fims` the 30 `uac` tables equal the old ones, the other 125
tables have the same row counts as a fresh install, and every `uac` sequence hands out the same next id.
Also: rename while a client was connected, copy failure with and without rollback, failure before the new
database exists, a failing pg_dump (aborts before the rename), answering No, a database that does not exist.

### Check the consolidated files without any database of yours

Run in Git Bash; needs Docker. This uses a throwaway Postgres container that is deleted afterwards:

```bash
npm run sql-consolidated
docker run -d --name sqlcheck -e POSTGRES_PASSWORD=x postgres:16-alpine
sleep 5
docker cp _assets/sql-consolidated sqlcheck:/work
docker exec sqlcheck sh -c 'for f in /work/by-phase/[0-9]*.sql; do echo "== $f"; PGCLIENTENCODING=UTF8 psql -U postgres -q -v ON_ERROR_STOP=1 -f "$f" >/dev/null || { echo "STOPPED in $f"; break; }; done'
docker rm -f sqlcheck
```

It prints `== <file>` for each file it runs and, if a script fails, `STOPPED in <file>` together with
the SQL error.

**Verified 2026-12-15** on a throwaway Postgres (no real database of anyone's): the real
`npm run install-consolidated` flow created a new database and ran the 9 `by-phase/` files with no
error; typing the name of an existing database and answering No left it untouched, answering Yes
recreated it; `.sql_run_history.json` was not changed. The resulting database had the same schema and
the same row count in all 150 tables as the 387 files run one by one, and the output matches the
installer's file list and every source file byte for byte.

---

## Verified (2026-11-09)

A full dry run was done against a throwaway database: all 49 files, in the exact order
`install_system.js` computes, executed via `psql --set ON_ERROR_STOP=1` with **zero errors**,
producing 30 `uac` tables and 20 `fims` tables, with the `superadmin` seed user present and
correctly hashed. The missing `ACCOUNTING-BAPD/sql` fallback root was confirmed to be silently
skipped, not an error. Not covered by this pass: the interactive prompt flow itself, the
composer-install step, and `--reset-only`/`--consolidated`/`--truncate-only` (see caveats above).

---

## Database Schemas

Created by `00 - public/schema.sql`:

| Schema | Used by this repo? | Purpose |
|---|---|---|
| `uac` | Yes | User accounts, levels, permissions, audit logs, document/ID config |
| `fims` | Yes | Budget requests/revisions/allocations, chart of accounts, responsibility centers, programs/projects, vendors |
| `fmd` | **No tables land here** | Created by `schema.sql` but unused — leftover from the predecessor project's schema plan. Candidate for removal from `schema.sql`; confirm nothing depends on it existing before dropping. |
| `workflow` | **No tables land here** | Same as `fmd` — created but empty today. |
| `public` | Yes | `uuid-ossp` extension only |

---

## Where to Put New SQL

| What you're doing | Correct location |
|---|---|
| New table in `uac` | `00 - uac/01 - table/` |
| New table in `fims` | `01 - fims/01 - table/` |
| Column/constraint change that doesn't depend on existing data | `00 - uac/02 - alter_table/` or `01 - fims/02 - alter_table/` |
| Column/constraint change that depends on data already being seeded (FK add, rename after data exists) | `01 - fims/03 - alter_table/` (or the next unused top-level alter batch if you're past `03`) |
| New view | `00 - uac/03 - views/` (no `fims` views folder exists yet — create `01 - fims/0X - views/` if you need one, using the next free number) |
| Seed/sample data | `00 - uac/04 - seed_data/` or `01 - fims/02 - sample_data/` / `01 - fims/02 - seed_data/` (this repo doesn't distinguish "sample" vs "seed" strictly — both exist for `fims`; pick whichever existing folder your data resembles, or ask before inventing a third) |

Always use `CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`, and a preceding
`DROP VIEW IF EXISTS … CASCADE` before `CREATE VIEW`, so re-running the installer (or `--sql-only`
with "NEW" mode) is idempotent.

---

## Example: Adding a Column to an Existing Table

**Scenario:** add a `remarks` column to `fims.vendors`, where `vendors` already has
seed data referencing it.

1. Go to `01 - fims/03 - alter_table/` (the current highest batch is `08`, so use `09`).
2. Create `09 - vendors_add_remarks.sql`:
   ```sql
   ALTER TABLE fims.vendors
       ADD COLUMN IF NOT EXISTS remarks TEXT;
   ```
3. `node install_system.js --sql-only` → choose **Run only NEW SQL files**.

## Example: Creating a New Table

**Scenario:** create `fims.budget_allocation_history`.

1. Go to `01 - fims/01 - table/` (current highest is `15`, so use `16`).
2. Create `16 - fims_budget_allocation_history.sql` with `CREATE TABLE IF NOT EXISTS`.
3. `node install_system.js --sql-only`.

---

## Related docs

- `system_docs/developerguide/DEVELOPER-GUIDE.md` — overall architecture, conventions, and why
  several root-level docs (including the old version of this file) describe a different system
  than what's actually here.
- `.sql_run_history.json` (repo root) — per-file "already ran" ledger used by the installer's
  ALL vs NEW prompt. Don't hand-edit it; if you need to force a re-run, delete the relevant key(s).
