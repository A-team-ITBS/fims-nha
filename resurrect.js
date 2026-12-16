#!/usr/bin/env node
/**
 * resurrect.js            (run it with:  npm run resurrect)
 *
 * Rebuilds the FIMS database from the consolidated SQL while keeping the user
 * accounts (the `uac` schema) of the database that is live right now.
 *
 *   1. Writes a backup FILE of the live database to _backups/backup-fims-001_<date>.sql (pg_dump, plain SQL;
 *      restore it into an empty database with psql -f). Done first: if it fails, nothing has been touched yet.
 *   2. Renames the live database  fims  ->  backup-fims-001   (-002, -003 ... if that name is taken).
 *      Nothing in it is changed or deleted — it is the same database under a new name.
 *   3. Generates the consolidated SQL (what `npm run sql-consolidated` does) so _assets/sql-consolidated/by-phase
 *      is filled and current.
 *   4. Creates a NEW, empty database  fims  and runs the consolidated SQL in it (what `npm run install-consolidated`
 *      does) — new tables, new seed data.
 *   5. Copies the DATA of the `uac` schema from backup-fims-001 into the new fims, replacing the uac seed rows
 *      (users, user levels, permissions, departments, positions ...).
 *
 * Only `uac` data comes across. Everything else the old database held (fims.* transactions ...) stays in
 * backup-fims-001 and in the _backups file — it is not copied.
 *
 * Host / port / user / password are asked once, up front, and used for every step. If a step after the rename fails
 * you are asked whether to roll back (drop the half-built new database, rename the backup back to its old name).
 */

const fs = require('fs-extra');
const os = require('os');
const path = require('path');
const inquirer = require('inquirer');
const chalk = require('chalk');

const {
    CONSOLIDATED_BY_PHASE_DIR,
    isMaintenanceFile,
    spawnAsync,
    resolvePsqlCommand,
    resolvePgDumpCommand,
    promptPostgresConfig,
    getSqlFiles,
    refreshConsolidatedSql,
    escapeSqlLiteral,
    quotePgIdent,
    runPsqlCommand,
    resolveMaintenanceDatabase,
    databaseExists,
    runSqlFiles,
    stripUnsupportedDumpPreamble
} = require('./install_system');

const COPY_SCHEMA = 'uac';
const BACKUP_DIR = path.join(process.cwd(), '_backups'); // git-ignored
const CONSOLIDATED_ROOT_DIR = path.join(process.cwd(), '_assets', 'sql-consolidated');

function pgEnv(pg) {
    return { ...process.env, PGPASSWORD: pg.password, PGCLIENTENCODING: 'UTF8' };
}

function connArgs(pg, database) {
    return ['--host', pg.host, '--port', String(pg.port), '--username', pg.user, '--dbname', database];
}

// Runs a query and returns its rows (one string per line, columns joined with '|').
async function queryRows(psqlCommand, pg, database, sql) {
    const { code, stdout, stderr } = await spawnAsync(
        psqlCommand,
        ['--no-psqlrc', '--tuples-only', '--no-align', '--set', 'ON_ERROR_STOP=1', ...connArgs(pg, database), '--command', sql],
        { env: pgEnv(pg), stdio: ['ignore', 'pipe', 'pipe'] }
    );
    if (code !== 0) throw new Error((stderr || '').trim() || `psql exited with code ${code}`);
    return (stdout || '').split('\n').map((s) => s.trim()).filter(Boolean);
}

async function mustRun(psqlCommand, pg, database, sql, what) {
    const { code, stderr } = await runPsqlCommand(psqlCommand, pg, database, sql);
    if (code !== 0) throw new Error(`${what}: ${(stderr || '').trim() || `psql exited with code ${code}`}`);
}

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// backup-<db>-001, or the next number up if that one (or any later one) already exists.
async function nextBackupName(psqlCommand, pg, maintenanceDb, liveName) {
    const taken = await queryRows(psqlCommand, pg, maintenanceDb, 'SELECT datname FROM pg_database;');
    const re = new RegExp(`^backup-${liveName.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}-(\\d+)$`);
    let highest = 0;
    for (const name of taken) {
        const m = re.exec(name);
        if (m) highest = Math.max(highest, Number(m[1]));
    }
    return `backup-${liveName}-${String(highest + 1).padStart(3, '0')}`;
}

// ALTER DATABASE ... RENAME fails while anybody is connected, and a running app reconnects the moment it is kicked out.
// So: refuse new connections, terminate the existing ones, rename, then allow connections again (on the new name).
async function renameDatabase(psqlCommand, pg, maintenanceDb, from, to) {
    await mustRun(psqlCommand, pg, maintenanceDb,
        `ALTER DATABASE ${quotePgIdent(from)} WITH ALLOW_CONNECTIONS false;`, `Could not lock "${from}"`);
    try {
        const terminate = `SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='${escapeSqlLiteral(from)}' AND pid <> pg_backend_pid();`;
        let lastError = null;
        for (let attempt = 0; attempt < 10; attempt++) {
            await runPsqlCommand(psqlCommand, pg, maintenanceDb, terminate);
            const { code, stderr } = await runPsqlCommand(
                psqlCommand, pg, maintenanceDb,
                `ALTER DATABASE ${quotePgIdent(from)} RENAME TO ${quotePgIdent(to)};`
            );
            if (code === 0) { lastError = null; break; }
            lastError = (stderr || '').trim();
            await sleep(500); // backends need a moment to go away
        }
        if (lastError) throw new Error(`Could not rename "${from}" to "${to}": ${lastError}`);
    } catch (error) {
        await runPsqlCommand(psqlCommand, pg, maintenanceDb,
            `ALTER DATABASE ${quotePgIdent(from)} WITH ALLOW_CONNECTIONS true;`).catch(() => {});
        throw error;
    }
    await mustRun(psqlCommand, pg, maintenanceDb,
        `ALTER DATABASE ${quotePgIdent(to)} WITH ALLOW_CONNECTIONS true;`, `Could not re-open "${to}"`);
}

// Sequences owned by a column of a copied table: never lower than the largest id now in the table (pg_dump's own
// setval lines are kept when they are higher, so ids that were used and deleted in the backup are not handed out again).
const SYNC_SEQUENCES_SQL = (schema) => `
DO $resync$
DECLARE r record;
BEGIN
  FOR r IN
    SELECT s.oid::regclass AS seq, t.oid::regclass AS tbl, a.attname AS col
    FROM pg_class s
    JOIN pg_depend d ON d.objid = s.oid AND d.classid = 'pg_class'::regclass
                    AND d.refclassid = 'pg_class'::regclass AND d.deptype IN ('a', 'i')
    JOIN pg_class t ON t.oid = d.refobjid
    JOIN pg_namespace n ON n.oid = t.relnamespace
    JOIN pg_attribute a ON a.attrelid = t.oid AND a.attnum = d.refobjsubid
    WHERE s.relkind = 'S' AND n.nspname = '${escapeSqlLiteral(schema)}'
  LOOP
    EXECUTE format(
      'SELECT setval(%L, GREATEST(COALESCE((SELECT MAX(%I) FROM %s), 0) + 1, (SELECT CASE WHEN is_called THEN last_value + 1 ELSE last_value END FROM %s)), false)',
      r.seq, r.col, r.tbl, r.seq);
  END LOOP;
END
$resync$;`;

// Copies the DATA of one schema from sourceDb into pg.database, all or nothing (one transaction).
//
// Why not TRUNCATE: other schemas hold foreign keys into uac (fims.* -> uac.users, uac.departments, uac.offices ...);
// TRUNCATE is refused for those and TRUNCATE ... CASCADE would empty the seeded fims tables as well. Instead the
// transaction switches foreign-key triggers off (session_replication_role = replica, superuser — same as the
// `--disable-triggers` the other restore commands use), DELETEs the uac seed rows, loads the backup's rows.
async function copySchemaData(psqlCommand, pgDumpCommand, pg, sourceDb, schema) {
    const listTables = (db) => queryRows(psqlCommand, pg, db,
        `SELECT tablename FROM pg_tables WHERE schemaname = '${escapeSqlLiteral(schema)}' ORDER BY tablename;`);

    const sourceTables = await listTables(sourceDb);
    const targetTables = new Set(await listTables(pg.database));
    const tables = sourceTables.filter((t) => targetTables.has(t));
    const onlyInBackup = sourceTables.filter((t) => !targetTables.has(t));

    if (tables.length === 0) {
        throw new Error(`No table of schema "${schema}" exists in both "${sourceDb}" and "${pg.database}" — nothing to copy.`);
    }
    if (onlyInBackup.length > 0) {
        console.log(chalk.yellow(`Not copied — table(s) the new structure no longer has (still in ${sourceDb}): ${onlyInBackup.join(', ')}`));
    }

    const qualified = tables.map((t) => `${quotePgIdent(schema)}.${quotePgIdent(t)}`);
    const tmpFile = path.join(os.tmpdir(), `resurrect-${schema}-${Date.now()}.sql`);

    try {
        console.log(chalk.cyan(`Dumping ${tables.length} "${schema}" table(s) from ${sourceDb}...`));
        const dumpArgs = [
            '--no-owner', '--no-privileges', '--data-only',
            ...qualified.flatMap((q) => ['--table', q]),
            ...connArgs(pg, sourceDb),
            '--file', tmpFile
        ];
        const dump = await spawnAsync(pgDumpCommand, dumpArgs, { env: pgEnv(pg), stdio: ['ignore', 'ignore', 'pipe'] });
        if (dump.code !== 0) throw new Error((dump.stderr || '').trim() || `pg_dump exited with code ${dump.code}`);
        await stripUnsupportedDumpPreamble(tmpFile);

        console.log(chalk.cyan(`Replacing "${schema}" data in ${pg.database} (one transaction)...`));
        const load = await spawnAsync(psqlCommand, [
            '--no-psqlrc', '--set', 'ON_ERROR_STOP=1', '--single-transaction', '--quiet',
            ...connArgs(pg, pg.database),
            '--command', 'SET session_replication_role = replica;',
            '--command', qualified.map((q) => `DELETE FROM ${q};`).join('\n'),
            '--file', tmpFile,
            '--command', SYNC_SEQUENCES_SQL(schema)
        ], { env: pgEnv(pg), stdio: ['ignore', 'ignore', 'pipe'] });
        if (load.code !== 0) {
            throw new Error(`Loading "${schema}" data failed (nothing was changed — the transaction was rolled back):\n${(load.stderr || '').trim()}`);
        }
    } catch (error) {
        if (error && error.code === 'ENOENT') {
            throw new Error('pg_dump or psql not found. Install PostgreSQL client tools, or set `PG_DUMP_PATH`/`PSQL_PATH`.');
        }
        throw error;
    } finally {
        await fs.remove(tmpFile).catch(() => {});
    }

    // Check: every copied table must now have as many rows as it has in the backup.
    const countSql = (list) => list
        .map((q) => `SELECT '${escapeSqlLiteral(q)}' AS t, count(*) AS n FROM ${q}`)
        .join(' UNION ALL ') + ' ORDER BY 1;';
    const [fromRows, toRows] = await Promise.all([
        queryRows(psqlCommand, pg, sourceDb, countSql(qualified)),
        queryRows(psqlCommand, pg, pg.database, countSql(qualified))
    ]);
    const mismatched = [];
    fromRows.forEach((row, i) => {
        if (row === toRows[i]) return;
        const [table, was] = row.split('|');
        mismatched.push(`${table} (backup ${was}, new ${(toRows[i] || '|?').split('|')[1]})`);
    });
    if (mismatched.length > 0) {
        throw new Error(`Row counts differ after the copy: ${mismatched.join('; ')}`);
    }
    const totalRows = fromRows.reduce((sum, row) => sum + Number(row.split('|')[1]), 0);
    console.log(chalk.green(`Copied ${totalRows} row(s) in ${tables.length} "${schema}" table(s) from ${sourceDb} into ${pg.database}; row counts match.`));
}

// A restorable copy of the whole database as a file: plain SQL, restore it into an empty database with
// `psql -d <db> -f <file>` (the same tool the installer uses). Taken just before the rename, so it holds everything
// up to that moment; the renamed database stays the exact copy.
async function dumpDatabaseToFile(psqlCommand, pgDumpCommand, pg, database, filePath) {
    await fs.ensureDir(path.dirname(filePath));
    try {
        const { code, stderr } = await spawnAsync(
            pgDumpCommand,
            ['--format', 'plain', ...connArgs(pg, database), '--file', filePath],
            { env: pgEnv(pg), stdio: ['ignore', 'ignore', 'pipe'] }
        );
        if (code !== 0) throw new Error((stderr || '').trim() || `pg_dump exited with code ${code}`);
        const { size } = await fs.stat(filePath);
        if (size === 0) throw new Error('pg_dump wrote an empty file.');

        // A pg_dump 17 file starts with "SET transaction_timeout = 0;", which a server older than 17 rejects ("unrecognized
        // configuration parameter") — so the file would not restore on the very server it came from. Blank that one line
        // with a same-length comment, in place, in the first bytes of the file (no copy of a possibly huge file).
        const [serverNum] = await queryRows(psqlCommand, pg, database, 'SHOW server_version_num;');
        if (Number(serverNum) < 170000) {
            const HEAD = 64 * 1024;
            const fd = await fs.open(filePath, 'r+');
            try {
                const buf = Buffer.alloc(Math.min(HEAD, size));
                await fs.read(fd, buf, 0, buf.length, 0);
                const head = buf.toString('latin1'); // 1 byte per char, so offsets and lengths stay exact
                const line = /^SET transaction_timeout = 0;/m.exec(head);
                if (line) {
                    const blank = '-- removed (server < 17)'.padEnd(line[0].length).slice(0, line[0].length);
                    await fs.write(fd, Buffer.from(blank, 'latin1'), 0, blank.length, line.index);
                }
            } finally {
                await fs.close(fd);
            }
        }
        return size;
    } catch (error) {
        await fs.remove(filePath).catch(() => {});
        if (error && error.code === 'ENOENT') {
            throw new Error('pg_dump not found. Install PostgreSQL client tools, or set `PG_DUMP_PATH` to its full path.');
        }
        throw new Error(`Backup file failed — nothing was changed. ${error.message}`);
    }
}

async function rollback(psqlCommand, pg, maintenanceDb, liveName, backupName) {
    console.log(chalk.cyan(`Rolling back: dropping the new "${liveName}" and renaming "${backupName}" back...`));
    if (await databaseExists(psqlCommand, pg, maintenanceDb, liveName)) {
        const terminate = `SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='${escapeSqlLiteral(liveName)}' AND pid <> pg_backend_pid();`;
        await runPsqlCommand(psqlCommand, pg, maintenanceDb, terminate);
        await mustRun(psqlCommand, pg, maintenanceDb, `DROP DATABASE ${quotePgIdent(liveName)};`, `Could not drop "${liveName}"`);
    }
    await renameDatabase(psqlCommand, pg, maintenanceDb, backupName, liveName);
    console.log(chalk.green(`Rolled back: "${liveName}" is the original database again.`));
}

async function main() {
    console.log(chalk.bold('Resurrect'));
    console.log(chalk.gray(`Workspace: ${process.cwd()}`));

    const psqlCommand = await resolvePsqlCommand();
    const pgDumpCommand = await resolvePgDumpCommand(psqlCommand);
    const pg = await promptPostgresConfig({ defaultDatabase: 'fims' });
    const liveName = pg.database;

    const maintenanceDb = await resolveMaintenanceDatabase(psqlCommand, pg);
    if (!await databaseExists(psqlCommand, pg, maintenanceDb, liveName)) {
        throw new Error(
            `Database "${liveName}" does not exist on ${pg.host}:${pg.port} — there is nothing to back up or copy from. ` +
            'For a first install use `npm run install-consolidated`.'
        );
    }

    const backupName = await nextBackupName(psqlCommand, pg, maintenanceDb, liveName);
    // Every .sql under _assets/sql-consolidated (by-phase + by-schema) is deleted before the new ones are written.
    const oldConsolidatedCount = (await getSqlFiles(CONSOLIDATED_ROOT_DIR)).length;
    const folderWasEmpty = oldConsolidatedCount === 0;
    const d = new Date();
    const p2 = (n) => String(n).padStart(2, '0');
    const stamp = `${d.getFullYear()}-${p2(d.getMonth() + 1)}-${p2(d.getDate())}_${p2(d.getHours())}${p2(d.getMinutes())}${p2(d.getSeconds())}`;
    const backupFile = path.join(BACKUP_DIR, `${backupName}_${stamp}.sql`);

    console.log();
    console.log(chalk.white(`Server: ${pg.user}@${pg.host}:${pg.port}`));
    console.log(chalk.white('This will:'));
    console.log(`  1. save a backup file of ${chalk.yellow(liveName)} to ${chalk.yellow(path.relative(process.cwd(), backupFile))}  ${chalk.gray('(nothing is changed if this fails)')}`);
    console.log(`  2. rename database ${chalk.yellow(liveName)} to ${chalk.yellow(backupName)}  ${chalk.gray('(everyone connected to it is disconnected; data is untouched)')}`);
    console.log(`  3. ${folderWasEmpty ? 'generate the consolidated SQL' : `delete the ${oldConsolidatedCount} file(s) now in _assets/sql-consolidated, then generate the consolidated SQL anew`}  ${chalk.gray('(npm run sql-consolidated)')}`);
    console.log(`  4. create a new empty database ${chalk.yellow(liveName)} and run the consolidated SQL in it  ${chalk.gray('(npm run install-consolidated)')}`);
    console.log(`  5. copy the data of schema ${chalk.yellow(COPY_SCHEMA)} from ${chalk.yellow(backupName)} into the new ${chalk.yellow(liveName)}`);
    console.log(chalk.gray(`     Only "${COPY_SCHEMA}" data is carried over; everything else stays in ${backupName} and the backup file.`));

    const { go } = await inquirer.prompt([
        { type: 'confirm', name: 'go', message: 'Proceed?', default: false }
    ]);
    if (!go) {
        console.log(chalk.yellow('Cancelled. Nothing was changed.'));
        return;
    }

    console.log();
    console.log(chalk.bold(`[1/5] Backup file of ${liveName}`));
    const bytes = await dumpDatabaseToFile(psqlCommand, pgDumpCommand, pg, liveName, backupFile);
    console.log(chalk.green(`Saved ${path.relative(process.cwd(), backupFile)} (${(bytes / 1024 / 1024).toFixed(1)} MB).`));

    console.log();
    console.log(chalk.bold(`[2/5] Renaming ${liveName} -> ${backupName}`));
    await renameDatabase(psqlCommand, pg, maintenanceDb, liveName, backupName);
    console.log(chalk.green(`Renamed. "${backupName}" holds the old database.`));

    let stage = 'build';
    try {
        console.log();
        console.log(chalk.bold(`[3/5] Consolidated SQL ${folderWasEmpty ? '(folder was empty — generating)' : '(replacing the old files)'}`));
        await refreshConsolidatedSql({ clean: true });

        console.log();
        console.log(chalk.bold(`[4/5] Creating ${liveName} and installing the consolidated SQL`));
        let sqlFiles = await getSqlFiles(CONSOLIDATED_BY_PHASE_DIR);
        if (sqlFiles.length === 0) throw new Error('No consolidated SQL files were generated.');
        sqlFiles = [...sqlFiles.filter((f) => !isMaintenanceFile(f)), ...sqlFiles.filter(isMaintenanceFile)];
        await runSqlFiles(sqlFiles, pg, psqlCommand, { consolidated: true, assumeYes: true });

        console.log();
        console.log(chalk.bold(`[5/5] Copying ${COPY_SCHEMA} data from ${backupName}`));
        stage = 'copy';
        await copySchemaData(psqlCommand, pgDumpCommand, pg, backupName, COPY_SCHEMA);
    } catch (error) {
        console.error(chalk.red(`\nError: ${error.message}`));
        console.log(chalk.yellow(`\nThe old database is safe in "${backupName}".`));
        const { undo } = await inquirer.prompt([
            {
                type: 'confirm',
                name: 'undo',
                message: `Roll back now (drop the new "${liveName}", rename "${backupName}" back to "${liveName}")?`,
                default: stage === 'build'
            }
        ]);
        if (undo) {
            await rollback(psqlCommand, pg, maintenanceDb, liveName, backupName);
        } else if (stage === 'copy') {
            console.log(chalk.gray(
                `Left as is. The new "${liveName}" is installed with its seed data; the ${COPY_SCHEMA} copy was rolled back, ` +
                `so ${COPY_SCHEMA} holds seed rows only. Your old data is in "${backupName}".`
            ));
        } else {
            console.log(chalk.gray(`Left as is. "${liveName}" may be incomplete. To undo by hand: drop it, then rename "${backupName}" to "${liveName}".`));
        }
        process.exitCode = 1;
        return;
    }

    console.log();
    console.log(chalk.green('Done.'));
    console.log(chalk.gray(`New database: ${liveName}   Old database (kept): ${backupName}   Backup file: ${path.relative(process.cwd(), backupFile)}`));
}

main().catch((error) => {
    console.error(chalk.red(`Error: ${error.message}`));
    process.exit(1);
});
