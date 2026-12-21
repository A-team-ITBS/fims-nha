<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

// =============================================================================
// AgencyServices
// Table   : fims.agency
// Columns : agency_id (PK), name (varchar, NOT NULL, UNIQUE), is_active (bool,
//           default true), created_at (timestamptz, default now — not
//           client-settable), acronym (varchar(50), "02 - alter_table/95", optional);
//           coa_account_id / sl_code / fund_cluster ("02 - alter_table/96", all
//           optional). (uacs_code was removed — "02 - alter_table/98".)
//           bank_account_id ("02 - alter_table/110", optional): a fims.bank_accounts.bank_account_id — the agency's bank account. Checked in
//           checkBank(); the register joins it (bank_account_number / _name / bank_name / _type). It is NOT joined into /agency/all, which is public.
//           updated_at / deleted_at (timestamp, "02 - alter_table/106"): update() stamps
//           updated_at on every edit; delete() is a SOFT delete — it only sets deleted_at,
//           and every read here (and the fund_tracking join / the Trust Fund import lookup)
//           skips a row whose deleted_at is set. `name` is unique among the live rows only.
//
// The Funding Agency page (app/pages/funding_agency_page.php) reads the register
// with fetchRegister(). An agency's General Ledger / Subsidiary Ledger accounts
// are columns of the agency itself, taken from the chart of accounts by the
// account code (no link tables — same convention as fims.vendors / bank_accounts):
//   coa_account_id = the GL, a chart_of_accounts.account_id whose code has 4 segments (1-06-03-010)
//   sl_code        = the SL, the account_id of a child of that GL with the 5th segment (1-06-03-010-01)
// checkLedgers() enforces that on create / update; glOptions() / slOptions() feed the
// page's two pickers. fims.fund_tracking.agency_name is this table's `name` as plain
// text, so update() carries a rename over to the fund records that name the agency,
// and delete() refuses an agency they still name.
// =============================================================================

class AgencyServices
{
    private string $table = 'fims.agency';

    // -----------------------------------------------------------------------
    // Fetch all — no pagination (for /agency/all)
    // Fetch with pagination (for /agency/list) when $page is provided
    // -----------------------------------------------------------------------
    public function fetchAlls(?int $page = null, int $limit = 10): array
    {
        try {
            if ($page === null) {
                $sql = "SELECT * FROM {$this->table} WHERE deleted_at IS NULL ORDER BY name ASC";
                $data = App\ExecuteRows($sql, 'DB');

                return [
                    'success' => true,
                    'data' => $data ?: [],
                ];
            }

            $offset = ($page - 1) * $limit;

            $countSql = "SELECT COUNT(*) FROM {$this->table} WHERE deleted_at IS NULL";
            $total = (int) App\ExecuteScalar($countSql, 'DB');

            $sql = "SELECT * FROM {$this->table}
                     WHERE deleted_at IS NULL
                     ORDER BY name ASC
                     LIMIT {$limit} OFFSET {$offset}";
            $data = App\ExecuteRows($sql, 'DB');

            return [
                'success' => true,
                'data' => $data ?: [],
                'pagination' => [
                    'total' => $total,
                    'per_page' => $limit,
                    'current_page' => $page,
                    'last_page' => (int) ceil($total / $limit),
                ],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // The Funding Agency register — /agency/register
    // Query: search (name / acronym / GL or SL code / bank account number or bank name), status (active |
    //        inactive | all), page, limit. Every row also carries its GL / SL account
    //        (gl_account_code / _title / _status, sl_account_code / _title / _status —
    //        read from the chart of accounts) and fund_count (the fund records —
    //        fims.fund_tracking.agency_name — that name it). `summary` covers every
    //        row matching the filters, not just the page.
    // -----------------------------------------------------------------------
    public function fetchRegister(array $q = []): array
    {
        try {
            $page = max(1, (int) ($q['page'] ?? 1));
            $limit = max(1, min(200, (int) ($q['limit'] ?? 15)));
            $offset = ($page - 1) * $limit;

            $where = ['a.deleted_at IS NULL'];   // a deleted agency is gone from the register (its row is kept, with deleted_at set)
            $search = trim((string) ($q['search'] ?? ''));
            if ($search !== '') {
                $kw = App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB');
                $where[] = "(a.name ILIKE {$kw} OR a.acronym ILIKE {$kw} OR gl.account_code ILIKE {$kw} OR sl.account_code ILIKE {$kw} OR ba.account_number ILIKE {$kw} OR ba.bank_name ILIKE {$kw})";
            }
            $status = strtolower(trim((string) ($q['status'] ?? '')));
            if ($status === 'active') {
                $where[] = 'a.is_active IS NOT FALSE';
            } elseif ($status === 'inactive') {
                $where[] = 'a.is_active = FALSE';
            }
            $w = $where ? 'WHERE '.implode(' AND ', $where) : '';

            $fund = 'SELECT COUNT(*) FROM fims.fund_tracking f WHERE f.agency_name = a.name AND f.deleted_at IS NULL';
            $from = "{$this->table} a
                     LEFT JOIN fims.chart_of_accounts gl ON gl.account_id = a.coa_account_id
                     LEFT JOIN fims.chart_of_accounts sl ON sl.account_id = a.sl_code
                     LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = a.bank_account_id";

            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$from} {$w}", 'DB');
            $rows = App\ExecuteRows(
                "SELECT a.*,
                        gl.account_code AS gl_account_code, gl.account_title AS gl_account_title, gl.status AS gl_account_status,
                        sl.account_code AS sl_account_code, sl.account_title AS sl_account_title, sl.status AS sl_account_status,
                        ba.account_number AS bank_account_number, ba.account_name AS bank_account_name, ba.bank_name AS bank_name, ba.account_type AS bank_account_type,
                        ({$fund}) AS fund_count
                   FROM {$from} {$w}
                  ORDER BY a.name
                  LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];

            $s = App\ExecuteRow(
                "SELECT COUNT(*) AS total,
                        COUNT(*) FILTER (WHERE a.is_active IS NOT FALSE) AS active,
                        COUNT(*) FILTER (WHERE a.is_active = FALSE) AS inactive,
                        COUNT(*) FILTER (WHERE a.coa_account_id IS NOT NULL) AS with_gl,
                        COUNT(*) FILTER (WHERE a.sl_code IS NOT NULL) AS with_sl
                   FROM {$from} {$w}",
                'DB'
            ) ?: [];

            return [
                'success' => true,
                'data' => $rows,
                'summary' => [
                    'total' => (int) ($s['total'] ?? 0),
                    'active' => (int) ($s['active'] ?? 0),
                    'inactive' => (int) ($s['inactive'] ?? 0),
                    'with_gl' => (int) ($s['with_gl'] ?? 0),
                    'with_sl' => (int) ($s['with_sl'] ?? 0),
                ],
                'pagination' => [
                    'total' => $total,
                    'per_page' => $limit,
                    'current_page' => $page,
                    'last_page' => max(1, (int) ceil($total / $limit)),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('AgencyServices::fetchRegister '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the agencies.'];
        }
    }

    // The checks create() and update() share on a name / acronym / fund cluster. Returns an error message, or null when they are fine.
    // $fields is normalised IN PLACE: a blank acronym / fund_cluster becomes null (stored as NULL).
    private function checkIdentity(array &$fields, ?int $selfId): ?string
    {
        foreach (['acronym', 'fund_cluster'] as $k) {
            if (array_key_exists($k, $fields)) {
                $v = trim((string) ($fields[$k] ?? ''));
                $fields[$k] = $v === '' ? null : $v;
            }
        }
        $selfSql = $selfId !== null ? ' AND agency_id <> '.(int) $selfId : '';

        if (array_key_exists('name', $fields)) {
            $name = trim((string) $fields['name']);
            if (mb_strlen($name) > 200) {
                return 'Agency Name is too long (200 characters at most).';
            }
            $dup = App\ExecuteScalar(
                "SELECT name FROM {$this->table} WHERE deleted_at IS NULL AND UPPER(name) = UPPER(".App\QuotedValue($name, DataType::STRING, 'DB').") {$selfSql} LIMIT 1",
                'DB'
            );
            if ($dup) {
                return "An agency named \"{$dup}\" already exists.";
            }
        }
        if (isset($fields['acronym']) && mb_strlen($fields['acronym']) > 50) {
            return 'The Acronym is too long (50 characters at most).';
        }
        if (isset($fields['fund_cluster']) && mb_strlen($fields['fund_cluster']) > 100) {
            return 'The Fund Cluster is too long (100 characters at most).';
        }

        return null;
    }

    // The agency's bank account (bank_account_id): blank → NULL, otherwise a positive whole number that is a fims.bank_accounts row. An account is only looked up when it is being set
    // or changed — an agency whose account was closed (or is no longer offered) can still be saved with it. $current = the stored row on update. Returns an error message, or null.
    private function checkBank(array &$fields, ?array $current): ?string
    {
        if (!array_key_exists('bank_account_id', $fields)) {
            return null;
        }
        $v = trim((string) ($fields['bank_account_id'] ?? ''));
        if ($v === '') {
            $fields['bank_account_id'] = null;

            return null;
        }
        if (!ctype_digit($v) || (int) $v <= 0) {
            return 'The bank account is not valid.';
        }
        $fields['bank_account_id'] = (int) $v;
        $cur = isset($current['bank_account_id']) && $current['bank_account_id'] !== '' ? (int) $current['bank_account_id'] : null;
        if ($fields['bank_account_id'] === $cur) {
            return null;
        }
        if ((int) App\ExecuteScalar('SELECT COUNT(*) FROM fims.bank_accounts WHERE bank_account_id = '.(int) $v, 'DB') === 0) {
            return 'The bank account was not found.';
        }

        return null;
    }

    // ── General Ledger / Subsidiary Ledger — straight from the chart of accounts, by account code ──────────────────────
    //   GL = an Active account whose code has 4 segments (1-06-03-010); SL = an Active child of it with the 5th segment (1-06-03-010-01).
    private const GL_CODE = '/^[0-9]-[0-9]{2}-[0-9]{2}-[0-9]{3}$/';
    private const GL_CODE_SQL = '^[0-9]-[0-9]{2}-[0-9]{2}-[0-9]{3}$';
    private function coaRow(string $accountId): ?array
    {
        return App\ExecuteRow(
            'SELECT account_id, account_code, account_title, account_type, status, TRIM(parent_account_id) AS parent_account_id FROM fims.chart_of_accounts WHERE account_id = '.App\QuotedValue($accountId, DataType::STRING, 'DB'),
            'DB'
        ) ?: null;
    }

    // The sub-ledger a new agency gets under its GL account (create() with auto_ledger): an existing Active sub-ledger of that GL with the SAME title (any case) that no
    // agency and no vendor already holds is reused — so an agency that is deleted and added again does not leave a second "DPWH" behind (deleting an agency never touches the
    // chart of accounts) — otherwise the next GL-NN is created, as "+ Create Sub-Ledger Account" does (AccountingService::createChildAccount). Returns the account row
    // + `created`, or an error message. Call it INSIDE the transaction that inserts the agency.
    private function ledgerFor(string $glAccountId, string $title): array|string
    {
        $gl = $this->coaRow($glAccountId);
        if (!$gl) {
            return 'The GL account was not found in the chart of accounts.';
        }
        $q = static fn (string $v): string => App\QuotedValue($v, DataType::STRING, 'DB');
        $hit = App\ExecuteRow(
            'SELECT c.account_id, c.account_code, c.account_title FROM fims.chart_of_accounts c'
            .' WHERE TRIM(c.parent_account_id) = '.$q((string) $gl['account_id'])
            ." AND c.status = 'Active'"
            .' AND c.account_code ~ '.$q('^'.$gl['account_code'].'-[^-]+$')
            .' AND UPPER(TRIM(c.account_title)) = UPPER('.$q($title).')'
            ." AND NOT EXISTS (SELECT 1 FROM {$this->table} a WHERE a.sl_code = c.account_id AND a.deleted_at IS NULL)"
            .' AND NOT EXISTS (SELECT 1 FROM fims.vendors v WHERE v.sl_code = c.account_id)'
            .' ORDER BY c.account_code LIMIT 1',
            'DB'
        );
        if ($hit) {
            return $hit + ['created' => false];
        }
        $made = (new AccountingService())->createChildAccount((string) $gl['account_id'], $title);
        if (!($made['success'] ?? false) || empty($made['data'])) {
            return (string) ($made['message'] ?? 'The sub-ledger could not be created.');
        }

        return $made['data'] + ['created' => true];
    }

    // The checks create() and update() share on coa_account_id / sl_code. $fields is normalised IN PLACE (blank → null; a changed GL without
    // an sl_code drops the old SL, which belonged to the old GL). $current = the stored row on update. An account is only checked when it is
    // being set or changed — an agency whose account was deactivated later can still be saved. Returns an error message, or null.
    private function checkLedgers(array &$fields, ?array $current): ?string
    {
        $hasGl = array_key_exists('coa_account_id', $fields);
        $hasSl = array_key_exists('sl_code', $fields);
        if (!$hasGl && !$hasSl) {
            return null;
        }
        foreach (['coa_account_id', 'sl_code'] as $k) {
            if (array_key_exists($k, $fields)) {
                $v = trim((string) ($fields[$k] ?? ''));
                $fields[$k] = $v === '' ? null : $v;
            }
        }
        $curGl = isset($current['coa_account_id']) ? trim((string) $current['coa_account_id']) : null;
        $curSl = isset($current['sl_code']) ? trim((string) $current['sl_code']) : null;
        $gl = $hasGl ? $fields['coa_account_id'] : $curGl;
        if ($hasGl && !$hasSl && $gl !== $curGl) {
            $fields['sl_code'] = null;
            $hasSl = true;
        }
        $sl = $hasSl ? $fields['sl_code'] : $curSl;

        if ($sl !== null && $gl === null) {
            return 'Pick the GL account first — a sub-ledger belongs to a GL account.';
        }
        $glRow = null;
        if ($gl !== null && ($gl !== $curGl)) {
            $glRow = $this->coaRow($gl);
            if (!$glRow) {
                return 'The GL account was not found in the chart of accounts.';
            }
            if (!preg_match(self::GL_CODE, (string) $glRow['account_code'])) {
                return "{$glRow['account_code']} is not a General Ledger account — a GL is the 4-segment account code, for example 1-06-03-010.";
            }
            if (($glRow['status'] ?? '') !== 'Active') {
                return "{$glRow['account_code']} is Inactive in the chart of accounts.";
            }
        }
        if ($sl !== null && ($sl !== $curSl || $gl !== $curGl)) {
            $glRow ??= $this->coaRow($gl);
            $slRow = $this->coaRow($sl);
            if (!$slRow) {
                return 'The sub-ledger was not found in the chart of accounts.';
            }
            if (!$glRow || (string) $slRow['parent_account_id'] !== (string) $glRow['account_id']
                || !preg_match('/^'.preg_quote((string) $glRow['account_code'], '/').'-[^-]+$/', (string) $slRow['account_code'])) {
                return "{$slRow['account_code']} is not a sub-ledger of {$glRow['account_code']} — an SL is the 5th segment under its GL account, for example {$glRow['account_code']}-01.";
            }
            if (($slRow['status'] ?? '') !== 'Active') {
                return "{$slRow['account_code']} is Inactive in the chart of accounts.";
            }
        }

        return null;
    }

    // -----------------------------------------------------------------------
    // The GL account picker — /agency/gl-options?search=
    // Active accounts whose code has 4 segments (x-xx-xx-xxx), by code or title, in code order. Nothing is recommended or listed first (12-16).
    // -----------------------------------------------------------------------
    public function glOptions(string $search = '', int $limit = 30): array
    {
        try {
            $limit = max(1, min(100, $limit));
            $where = ["status = 'Active'", 'account_code ~ '.App\QuotedValue(self::GL_CODE_SQL, DataType::STRING, 'DB')];
            $search = trim($search);
            if ($search !== '') {
                $kw = App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB');
                $where[] = "(account_code ILIKE {$kw} OR account_title ILIKE {$kw})";
            }
            $rows = App\ExecuteRows(
                'SELECT account_id, account_code, account_title, account_type FROM fims.chart_of_accounts WHERE '.implode(' AND ', $where)." ORDER BY account_code LIMIT {$limit}",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('AgencyServices::glOptions '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the GL accounts.'];
        }
    }

    // -----------------------------------------------------------------------
    // The SL account picker — /agency/sl-options/{gl account_id}?search=
    // The Active children of that GL account with the 5th segment (x-xx-xx-xxx-xx), by code or title.
    // -----------------------------------------------------------------------
    public function slOptions(string $glAccountId, string $search = '', int $limit = 50): array
    {
        try {
            $glRow = $this->coaRow(trim($glAccountId));
            if (!$glRow || !preg_match(self::GL_CODE, (string) $glRow['account_code'])) {
                return ['success' => false, 'message' => 'Pick the GL account first.'];
            }
            $limit = max(1, min(200, $limit));
            $where = [
                'TRIM(parent_account_id) = '.App\QuotedValue((string) $glRow['account_id'], DataType::STRING, 'DB'),
                "status = 'Active'",
                'account_code ~ '.App\QuotedValue('^'.$glRow['account_code'].'-[^-]+$', DataType::STRING, 'DB'),
            ];
            $search = trim($search);
            if ($search !== '') {
                $kw = App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB');
                $where[] = "(account_code ILIKE {$kw} OR account_title ILIKE {$kw})";
            }
            $rows = App\ExecuteRows(
                'SELECT account_id, account_code, account_title FROM fims.chart_of_accounts WHERE '.implode(' AND ', $where)." ORDER BY account_code LIMIT {$limit}",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('AgencyServices::slOptions '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the sub-ledgers.'];
        }
    }

    // -----------------------------------------------------------------------
    // Fetch one by ID — /agency/read/{id}
    // -----------------------------------------------------------------------
    public function fetchById(int|string $id): array
    {
        try {
            $id = (int) $id; // safe cast — no QuotedValue needed for integers
            $sql = "SELECT * FROM {$this->table} WHERE agency_id = {$id} AND deleted_at IS NULL";

            $data = App\ExecuteRow($sql, 'DB');

            if (!$data) {
                return ['success' => false, 'message' => "Agency with ID {$id} not found."];
            }

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // Create — /agency/add
    // -----------------------------------------------------------------------
    public function create(array $body): array
    {
        $inTx = false;
        try {
            $allowedFields = [
                'name',
                'is_active',
                'acronym',
                'fund_cluster',
                'coa_account_id',
                'sl_code',
                'bank_account_id',
            ];

            $fields = array_intersect_key($body, array_flip($allowedFields));

            if (empty($fields)) {
                return ['success' => false, 'message' => 'No valid fields provided.'];
            }

            if (!isset($fields['name']) || trim((string) $fields['name']) === '') {
                return ['success' => false, 'message' => 'Agency Name (name) is required.'];
            }
            $fields['name'] = trim((string) $fields['name']);

            // `auto_ledger: true` (the Funding Agency page sends it for a NEW agency that has a GL picked and no SL): the agency gets its own sub-ledger under its GL account,
            // titled with its name (or `sl_title`). With no GL named there is nothing to make it under: the agency is saved without one (no GL is ever chosen for the user, 12-16).
            // Off unless asked for, so the other callers (the Trust Fund form's "new agency", the importers) never create accounts in the chart behind anyone's back.
            $autoSl = false;
            $slTitle = '';
            if (filter_var($body['auto_ledger'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                if (trim((string) ($fields['coa_account_id'] ?? '')) !== '' && trim((string) ($fields['sl_code'] ?? '')) === '') {
                    $slTitle = trim((string) ($body['sl_title'] ?? '')) ?: $fields['name'];
                    if (mb_strlen($slTitle) > 255) {
                        return ['success' => false, 'message' => 'The sub-ledger title must be 255 characters or fewer.'];
                    }
                    $autoSl = true;
                }
            }

            if ($msg = $this->checkIdentity($fields, null) ?? $this->checkLedgers($fields, null) ?? $this->checkBank($fields, null)) {
                return ['success' => false, 'message' => $msg];
            }

            // the sub-ledger and the agency go in together: a refused agency (the name was taken a moment ago…) must not leave an account behind
            $ledger = null;
            if ($autoSl) {
                App\Execute('BEGIN', 'DB');
                $inTx = true;
                $ledger = $this->ledgerFor((string) $fields['coa_account_id'], $slTitle);
                if (is_string($ledger)) {
                    App\Execute('ROLLBACK', 'DB');
                    $inTx = false;

                    return ['success' => false, 'message' => $ledger];
                }
                $fields['sl_code'] = $ledger['account_id'];
            }

            // Separate boolean fields from string fields
            $boolFields = ['is_active'];

            $columns = [];
            $placeholders = [];

            foreach ($fields as $key => $value) {
                $columns[] = App\QuotedName($key, 'DB');

                if ($value === null) {
                    $placeholders[] = 'NULL';
                } elseif ($key === 'bank_account_id') {
                    $placeholders[] = (string) (int) $value;   // checkBank() made it a whole number
                } elseif (in_array($key, $boolFields)) {
                    $placeholders[] = $value ? 'TRUE' : 'FALSE';
                } else {
                    $placeholders[] = App\QuotedValue($value, DataType::STRING, 'DB');
                }
            }

            $colList = implode(', ', $columns);
            $valList = implode(', ', $placeholders);

            $sql = "INSERT INTO {$this->table} ({$colList}) VALUES ({$valList})
                    RETURNING agency_id";

            $row = App\ExecuteRow($sql, 'DB');
            if ($inTx) {
                App\Execute('COMMIT', 'DB');
                $inTx = false;
            }

            $out = [
                'success' => true,
                'message' => 'Agency created successfully.',
                'agency_id' => $row['agency_id'] ?? null,
            ];
            if ($ledger !== null) {
                $out['coa_account_id'] = $fields['coa_account_id'];
                $out['sl_code'] = $ledger['account_id'];
                $out['sl_account_code'] = $ledger['account_code'];
                $out['sl_created'] = $ledger['created'];
                $out['message'] .= $ledger['created']
                    ? " Sub-ledger {$ledger['account_code']} — {$ledger['account_title']} was created for it."
                    : " It uses the existing sub-ledger {$ledger['account_code']} — {$ledger['account_title']}.";
            }

            return $out;
        } catch (\Exception $e) {
            if ($inTx) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $rollbackError) {
                    // the connection is already gone — nothing more to undo
                }
            }

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // Update — /agency/update/{id}
    // -----------------------------------------------------------------------
    public function update(int|string $id, array $body): array
    {
        try {
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            $allowedFields = [
                'name',
                'is_active',
                'acronym',
                'fund_cluster',
                'coa_account_id',
                'sl_code',
                'bank_account_id',
            ];

            $fields = array_intersect_key($body, array_flip($allowedFields));

            if (empty($fields)) {
                return ['success' => false, 'message' => 'No valid fields provided for update.'];
            }

            if (array_key_exists('name', $fields) && trim((string) $fields['name']) === '') {
                return ['success' => false, 'message' => 'Agency Name (name) cannot be empty.'];
            }
            if (array_key_exists('name', $fields)) {
                $fields['name'] = trim((string) $fields['name']);
            }
            if ($msg = $this->checkIdentity($fields, (int) $id) ?? $this->checkLedgers($fields, $check['data']) ?? $this->checkBank($fields, $check['data'])) {
                return ['success' => false, 'message' => $msg];
            }

            $boolFields = ['is_active'];
            $setParts = [];

            foreach ($fields as $key => $value) {
                $col = App\QuotedName($key, 'DB');

                if ($value === null) {
                    $setParts[] = "{$col} = NULL";
                } elseif ($key === 'bank_account_id') {
                    $setParts[] = "{$col} = ".(int) $value;
                } elseif (in_array($key, $boolFields)) {
                    $setParts[] = "{$col} = ".($value ? 'TRUE' : 'FALSE');
                } else {
                    $setParts[] = "{$col} = ".App\QuotedValue($value, DataType::STRING, 'DB');
                }
            }

            $setParts[] = 'updated_at = CURRENT_TIMESTAMP';   // every edit (the Edit form and Link SL) stamps the row
            $setClause = implode(', ', $setParts);

            $sql = "UPDATE {$this->table}
                    SET {$setClause}
                    WHERE agency_id = ".App\QuotedValue($id, DataType::NUMBER, 'DB');

            App\Execute($sql, 'DB');

            // fims.fund_tracking.agency_name is this name as plain text: a rename carries over to the fund records that name the agency, so they keep matching it
            $renamed = 0;
            $old = (string) ($check['data']['name'] ?? '');
            if (isset($fields['name']) && $fields['name'] !== $old) {
                $renamed = (int) App\Execute(
                    'UPDATE fims.fund_tracking SET agency_name = '.App\QuotedValue($fields['name'], DataType::STRING, 'DB').' WHERE agency_name = '.App\QuotedValue($old, DataType::STRING, 'DB'),
                    'DB'
                );
            }

            return [
                'success' => true,
                'message' => 'Agency updated successfully.'.($renamed > 0 ? " The new name was carried over to {$renamed} fund record".($renamed > 1 ? 's' : '').'.' : ''),
                'renamed_fund_records' => $renamed,
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // Delete — /agency/delete/{id}
    // SOFT delete — the row stays and only deleted_at is set (updated_at is not touched);
    // every read skips it from then on, and its name and sub-ledger are free to use again.
    // An agency that a fund record names (fims.fund_tracking.agency_name) is not
    // deleted — set it Inactive instead. The chart of accounts is never touched.
    // -----------------------------------------------------------------------
    public function delete(int|string $id): array
    {
        try {
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            $used = (int) App\ExecuteScalar(
                'SELECT COUNT(*) FROM fims.fund_tracking WHERE deleted_at IS NULL AND agency_name = '.App\QuotedValue((string) $check['data']['name'], DataType::STRING, 'DB'),
                'DB'
            );
            if ($used > 0) {
                return ['success' => false, 'message' => "\"{$check['data']['name']}\" is on {$used} fund record".($used > 1 ? 's' : '').' — it cannot be deleted. Set it Inactive instead.'];
            }

            $sql = "UPDATE {$this->table}
                    SET deleted_at = CURRENT_TIMESTAMP
                    WHERE deleted_at IS NULL AND agency_id = ".App\QuotedValue($id, DataType::NUMBER, 'DB');

            App\Execute($sql, 'DB');

            return [
                'success' => true,
                'message' => "Agency with ID {$id} deleted successfully.",
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
