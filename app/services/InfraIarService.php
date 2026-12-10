<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * IAR Module — INFRASTRUCTURE tab. ONE table (see _assets/sql/01 - fims/01 - table/50 - fims_statement_work_accomplishments.sql):
 *   fims.statement_work_accomplishments   one row per approved Infrastructure RFA that has no purchase order.
 *
 * The RFA is picked from the Budget Allocation: allocation_type = 'RFA', status Approved, a line on one of INFRA_RFA_ACCOUNTS (RFAs have no category), empty po_number,
 * no active Disbursement Voucher, and not yet recorded here. Picking it loads the project's details (project, location, program,
 * contractor = the RFA's vendor, contract cost = the amount approved on the RFA, project cost = the original cost of the project).
 * The SWA number is generated on save; the user adds the dates (started / completion (revised) / contract duration), the account entries (pre-filled from
 * the RFA) and the Statement of Work Accomplishments (description, cost, % accomplishment).
 *
 * Save payload:
 *   { allocation_id, location?, contract?, date_started?, completion_date_revised?, contract_duration?,
 *     entries: [ { account_code, amount } ],                 // the total may not exceed the contract cost
 *     items:   [ { description, cost, accomplishment_pct } ] }   // at least one
 * Edit: only location, project cost, the dates, the contract duration and the Statement of Work items can change.
 *
 * Overall accomplishment = sum(cost x %) / sum(cost) (a plain average of the % when every cost is 0).
 */
class InfraIarService
{
    private string $t = 'fims.statement_work_accomplishments';

    private PoDrService $po;

    public function __construct()
    {
        $this->po = new PoDrService();   // reused: the allocation lines SQL (both budget_allocation layouts) and the active-DV test
    }

    private function q($value): string
    {
        return App\QuotedValue($value, DataType::STRING, 'DB');
    }

    private function nullable($value): ?string
    {
        $v = trim((string) ($value ?? ''));

        return $v === '' ? null : $v;
    }

    private function sqlOrNull(?string $value): string
    {
        return $value === null ? 'NULL' : $this->q($value);
    }

    private function validDate(string $d): bool
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $d);

        return $dt && $dt->format('Y-m-d') === $d;
    }

    /** Number text ("1,500.5") → "1500.50", or null when invalid / outside [0, $max]. Blank = "0.00". */
    private function num($v, float $max = 1e14): ?string
    {
        $s = str_replace(',', '', trim((string) ($v ?? '')));
        if ($s === '') {
            return '0.00';
        }
        if (!is_numeric($s) || (float) $s < 0 || (float) $s >= $max) {
            return null;
        }

        return number_format((float) $s, 2, '.', '');
    }

    private function jsonSql(array $value): string
    {
        return $this->q(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '::jsonb';
    }

    private function arrayFrom($json): array
    {
        $a = is_string($json) ? json_decode($json, true) : $json;

        return is_array($a) ? array_values(array_filter($a, 'is_array')) : [];
    }

    /** Overall % accomplishment of the Statement of Work items: each item's % is its SHARE of the whole project, so the overall % is their sum (shown as is, even above 100, which a save refuses). */
    public static function overallPct(array $items): float
    {
        $sum = 0.0;
        foreach ($items as $it) {
            $sum += (float) ($it['accomplishment_pct'] ?? 0);
        }

        return round($sum, 2);
    }

    /* ─────────────────────────── the RFA picker ─────────────────────────── */

    private function hasColumn(string $table, string $column): bool
    {
        static $cache = [];
        $k = "{$table}.{$column}";

        return $cache[$k] ??= (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'fims' AND table_name = " . $this->q($table) . ' AND column_name = ' . $this->q($column),
            'DB'
        ) > 0;
    }

    /** The first project block of the RFA (newer databases: fims.budget_allocation_project) or the allocation's own columns (older ones). */
    private function projectBlockSql(): string
    {
        static $blocks = null;
        $blocks ??= (int) App\ExecuteScalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'fims' AND table_name = 'budget_allocation_project'", 'DB') > 0;
        if ($blocks) {
            return "LEFT JOIN LATERAL (SELECT bap.program_code, bap.project_code FROM fims.budget_allocation_project bap
                                        WHERE bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
                                        ORDER BY bap.sort_order, bap.budget_allocation_project_id LIMIT 1) blk ON TRUE";
        }

        return 'LEFT JOIN LATERAL (SELECT a.program_code, a.project_code) blk ON TRUE';
    }

    /**
     * The RFAs an infrastructure IAR can be recorded for: { allocation_id, rfa_number, fiscal_year, requesting_rc_id,
     * requesting_office, vendor_id, contractor, project_code, project_name, program_code, program_name, location, contract_cost,
     * project_cost, lines[ {account_code, account_title, amount} ] }.
     *   contract_cost = sum of the RFA's requested amounts (the amount approved)
     *   location / project_cost = from the budget line items the RFA draws on (budget_req_project.location, the sum of their
     *                       proposed amounts = the original cost); project_cost falls back to the contract cost
     * $exactId: one allocation (ignores the "can still be recorded" rules — used to read a recorded RFA); $search: ILIKE on the RFA
     * number / project / contractor.
     */
    private function rfaSource(?int $exactId = null, string $search = '', int $limit = 0, array $ids = []): array
    {
        $lines = $this->po->allocationLinesSql();
        $where = "UPPER(COALESCE(a.allocation_type, '')) = 'RFA' AND a.deleted_at IS NULL";
        if ($exactId !== null) {
            $where .= ' AND a.allocation_id = ' . (int) $exactId;
        } elseif ($ids) {   // several recorded RFAs (the list): no "can still be recorded" rules
            $where .= ' AND a.allocation_id IN (' . implode(',', array_map('intval', $ids)) . ')';
        } else {
            // no PO — or a number in the PO field that is not a PO (a CONTRACT / other reference number): that is an Infrastructure RFA
            $where .= " AND (COALESCE(TRIM(a.po_number), '') = '' OR NOT {$this->po->isPoSql()})
                        AND a.status_id = (SELECT st.id FROM fims.settings_status st WHERE st.name = 'Approved' AND st.status_for = 'budget_allocation' ORDER BY st.id LIMIT 1)
                        AND EXISTS (SELECT 1 FROM jsonb_array_elements({$lines}) ln(value)
                                     WHERE jsonb_typeof(ln.value) = 'object'
                                       AND (ln.value ->> 'account_code' IN ({$this->infraCodesSql()})
                                            OR ln.value ->> 'account_code' ~ ('^(' || {$this->infraCodesRegexSql()} || ')-')))
                        AND NOT {$this->po->activeDvSql()}
                        AND NOT EXISTS (SELECT 1 FROM {$this->t} s WHERE s.allocation_id = a.allocation_id)" . $this->scopeSql();   // a Regional / District user: the RFAs of their own office only
        }
        if ($search !== '') {
            $s      = $this->q('%' . $search . '%');
            $where .= " AND (a.allocation_number ILIKE {$s} OR a.po_number ILIKE {$s} OR pr.project_name ILIKE {$s} OR v.vendor_name ILIKE {$s})";   // the reference number is searchable too
        }
        $hasProposed = $this->hasColumn('budget_line_items', 'proposed_amount');
        $costSql     = $hasProposed ? 'SUM(bli.proposed_amount)' : 'NULL::numeric';
        $sugSql      = $this->hasColumn('budget_line_items', 'suggested_amount') ? 'SUM(bli.suggested_amount)' : 'NULL::numeric';
        // the line's Revision Amount: the signed net of its APPROVED Budget Revisions / Realignments (budget_line_items.adjustment, kept by the revision ledger's triggers)
        $adjSql      = $this->hasColumn('budget_line_items', 'adjustment') ? 'SUM(COALESCE(bli.adjustment, 0))' : 'NULL::numeric';
        $sql = "SELECT a.allocation_id, a.allocation_number AS rfa_number, a.fiscal_year, a.requesting_rc_id, rc.rc_name AS requesting_office,
                       CASE WHEN COALESCE(TRIM(a.po_number), '') <> '' AND NOT {$this->po->isPoSql()} THEN TRIM(a.po_number) END AS reference_number,
                       a.vendor_id, v.vendor_name AS contractor,
                       blk.project_code, pr.project_name, COALESCE(NULLIF(blk.program_code, ''), pr.program_code) AS program_code, pg.program_name,
                       COALESCE(li.location, pl.location) AS location,
                       {$this->po->requestedTotalSql()} AS contract_cost,
                       li.project_cost, li.suggested_total, li.adjustment_total,
                       {$lines} AS allocation_lines
                FROM fims.budget_allocation a
                LEFT JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
                LEFT JOIN fims.vendors v ON v.vendor_id = a.vendor_id
                {$this->projectBlockSql()}
                LEFT JOIN fims.project pr ON pr.project_code = blk.project_code
                LEFT JOIN fims.program pg ON pg.program_code = COALESCE(NULLIF(blk.program_code, ''), pr.program_code)
                LEFT JOIN LATERAL (
                    SELECT (array_agg(NULLIF(TRIM(brp.location), '')) FILTER (WHERE NULLIF(TRIM(brp.location), '') IS NOT NULL))[1] AS location,
                           {$costSql} AS project_cost, {$sugSql} AS suggested_total, {$adjSql} AS adjustment_total
                      FROM jsonb_array_elements({$lines}) ln(value)
                      JOIN fims.budget_line_items bli
                        ON bli.budget_line_item_id = (CASE WHEN ln.value ->> 'budget_line_item_id' ~ '^[0-9]+\$' THEN (ln.value ->> 'budget_line_item_id')::int END)
                      LEFT JOIN fims.budget_req_project brp ON brp.budget_req_project_id = bli.budget_req_project_id
                     WHERE jsonb_typeof(ln.value) = 'object'
                ) li ON TRUE
                LEFT JOIN LATERAL (
                    -- the project's location as entered on its budget request (budget_req_project.location), when the RFA's lines
                    -- carry no budget line item id: the same project code, preferring the RFA's fiscal year, then the latest
                    SELECT NULLIF(TRIM(brp.location), '') AS location
                      FROM fims.budget_req_project brp
                      JOIN fims.budget_req br ON br.budget_reference_number = brp.budget_reference_number
                     WHERE brp.project_code = blk.project_code AND NULLIF(TRIM(brp.location), '') IS NOT NULL
                     ORDER BY (br.fiscal_yr = a.fiscal_year) DESC, brp.budget_req_project_id DESC
                     LIMIT 1
                ) pl ON TRUE
                WHERE {$where}
                ORDER BY a.created_at DESC, a.allocation_id DESC" . ($limit > 0 ? ' LIMIT ' . (int) $limit : '');
        $rows = App\ExecuteRows($sql, 'DB') ?: [];
        foreach ($rows as &$r) {
            $r['lines']         = $this->po->allocationLines($r['allocation_lines']);
            $r['category']      = $this->categoryOf($r['lines']);   // 'CIP' | 'WIP': the group the Account Entries picker highlights for this RFA
            foreach ($r['lines'] as &$ln) {                          // lines whose account cannot be posted as is: the form blanks them and opens the picker
                $ln['pick'] = $this->pickGroupOf((string) ($ln['account_code'] ?? ''));
            }
            unset($ln);
            $rfaAmount = round((float) $r['contract_cost'], 2);   // what the RFA requests (the account entries are loaded from it and may not exceed it)
            $sug = $r['suggested_total'] !== null ? round((float) $r['suggested_total'], 2) : 0.0;
            $pro = $r['project_cost'] !== null ? round((float) $r['project_cost'], 2) : 0.0;
            $orig = $sug > 0 ? $sug : ($pro > 0 ? $pro : null);   // the regional's original amount of the lines the RFA draws on
            if ($orig !== null) {
                $vo = $r['adjustment_total'] !== null ? round((float) $r['adjustment_total'], 2) : 0.0;   // only approved Budget Revisions / Realignments move it
                $r['original_contract_cost'] = $orig;
                $r['variation_order']        = $vo;
                $r['contract_cost']          = round($orig + $vo, 2);   // revised contract cost
            } else {                                                         // no budget line on file: nothing to compare with
                $r['original_contract_cost'] = $rfaAmount;
                $r['variation_order']        = 0.0;
                $r['contract_cost']          = $rfaAmount;
            }
            $r['rfa_amount'] = $rfaAmount;
            unset($r['project_cost'], $r['suggested_total'], $r['adjustment_total']);
            unset($r['allocation_lines']);
        }
        unset($r);

        return $rows;
    }

    /** Search for the RFA picker (only the RFAs that can still be recorded). */
    public function searchRfas(string $search = ''): array
    {
        try {
            return ['success' => true, 'data' => $this->rfaSource(null, trim($search), 30)];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ─────────────────────────── who is asking (Region offices / Accounting) ─────────────────────────── */

    /** The logged-in user as the Infrastructure tab sees them (forUser()): { role, rc_ids }. null = not set (an internal call): no restriction. */
    private ?array $actor = null;

    /** The Accounting Department (RC 35-074-0000000-031): sees every project, prepares the pro-forma JEVs, adds nothing. */
    public const ACCOUNTING_RC = '012';

    /**
     * Sets who is asking, from the JWT user id (routes/infra_iar.php, before each Infrastructure tab route). Roles:
     *   admin      — the system administrator (user level -1), or no user row: everything;
     *   region     — a user of a Regional / District office (responsibility_code.office_type): sees and records ONLY the projects / RFAs of their own RC and the offices under it;
     *                inputs the project details, the accomplishments and the MOA; does NOT see the pro-forma JEV;
     *   accounting — a user of the Accounting Department: sees every project, only the pro-forma JEV (and the status of the JEVs), cannot add or edit a record;
     *   other      — any other office: as before (no restriction).
     */
    public function forUser(int $userId): static
    {
        $this->actor = ['role' => 'other', 'rc_ids' => []];
        try {
            $u = $userId > 0 ? App\ExecuteRow('SELECT u.user_level_id, u.rc_id, rc.office_type FROM uac.users u LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = ' . (int) $userId, 'DB') : null;
            if (!$u || (string) $u['user_level_id'] === '-1') {
                $this->actor['role'] = 'admin';
            } elseif (in_array((string) ($u['office_type'] ?? ''), ['Regional', 'District'], true)) {
                $this->actor = ['role' => 'region', 'rc_ids' => GlobalService::getRcIdsInScope((string) $u['rc_id']) ?: [(string) $u['rc_id']]];
            } elseif ((string) ($u['rc_id'] ?? '') === self::ACCOUNTING_RC) {
                $this->actor['role'] = 'accounting';
            }
        } catch (\Throwable $e) {
            App\LogError('InfraIarService::forUser ' . $e->getMessage());
            $this->actor = ['role' => 'region', 'rc_ids' => ['-']];   // fail closed: nothing is visible
        }

        return $this;
    }

    /** What the page offers the user: { role, add, edit, proforma, status } (the page hides the rest; every API route re-checks it). */
    public function capabilities(int $userId): array
    {
        $role = $this->forUser($userId)->actor['role'];

        return [
            'role'     => $role,
            'add'      => $role !== 'accounting',                          // Add Infrastructure Record
            'donated'  => $role !== 'region',                              // the Donated Assets list and Add Donated Asset: the Accounting Department's (a Regional / District office does not see them)
            'edit'     => $role !== 'accounting',                          // Edit, Add Accomplishment, Upload MOA/Transfer
            'proforma' => $role !== 'region',                              // Pro-forma JEV
            'status'   => in_array($role, ['accounting', 'admin'], true),  // the Status column + the Pending JEV Posting card
        ];
    }

    private function can(string $what): bool
    {
        $role = $this->actor['role'] ?? 'admin';

        return match ($what) {
            'edit', 'add' => $role !== 'accounting',
            'proforma'    => $role !== 'region',
            'donated'     => $role !== 'region',
            default       => true,
        };
    }

    /**
     * The Accounting Department and the administrator work the JEVs: for them a project with an unposted JEV is under the Pending JEV Posting card only, and reaches
     * On Going / For Transfer / Completed once its JEV is posted.
     */
    private function seesPendingSeparately(): bool
    {
        return in_array($this->actor['role'] ?? '', ['accounting', 'admin'], true);
    }

    /** " AND <col> IN (…the user's offices…)" for a region user, '' for everyone else. */
    private function scopeSql(string $col = 'a.requesting_rc_id'): string
    {
        if (($this->actor['role'] ?? '') !== 'region') {
            return '';
        }

        return " AND {$col} IN (" . implode(', ', array_map(fn ($id) => $this->q((string) $id), $this->actor['rc_ids'] ?: ['-'])) . ')';
    }

    /** A 403 answer when the user may not do $what on the record $swaId (0 = no record involved), else null. */
    public function deny(string $what, int $swaId = 0): ?array
    {
        if (!$this->can($what)) {
            return ['success' => false, 'httpCode' => 403, 'message' => match ($what) {
                'proforma' => 'The pro-forma JEV is prepared by the Accounting Department.',
                'donated'  => 'Donated assets are recorded by the Accounting Department.',
                default    => 'The Accounting Department can only prepare the pro-forma JEV; the project details are recorded by the Regional / District office.',
            }];
        }
        if ($swaId > 0 && $this->scopeSql() !== '' && !App\ExecuteRow("SELECT 1 FROM {$this->t} s JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id WHERE s.swa_id = " . $swaId . $this->scopeSql(), 'DB')) {
            return ['success' => false, 'httpCode' => 403, 'message' => 'This record belongs to another office.'];
        }

        return null;
    }

    /* ─────────────────────────── validation ─────────────────────────── */

    /**
     * Validate + normalise the editable parts of a save payload. Returns [cleaned, errorMessage].
     * cleaned = { location, contract, date_started, completion_date_revised, contract_duration, items[] } — plus, when
     * $withEntries, allocation_id and entries[{account_code, account_title, amount}] (a new record).
     */
    private function clean(array $body, bool $withEntries, bool $withItems = true): array
    {
        $out = [];
        if ($withEntries) {
            $aid = (int) ($body['allocation_id'] ?? 0);
            if ($aid <= 0) {
                return [null, 'Please select an RFA number.'];
            }
            $out['allocation_id'] = $aid;

            $raw = $body['entries'] ?? [];
            if (!is_array($raw) || count($raw) < 1) {
                return [null, 'Add at least one account row.'];
            }
            // ONE account row only, and only from the CIP / WIP lists (PoDrService::INFRA_CATEGORIES): the project is recorded either under
            // ONE CIP account or under ONE WIP account — never several accounts, never CIP and WIP together, never any other account code.
            // Other accounts (e.g. 1-99-02-010 Advances to Contractors) may be added beside it.
            $allowed = array_merge(\PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['CIP'], \PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['WIP']);
            $cipWip  = 0;
            foreach (array_values($raw) as $en) {
                if (in_array(trim((string) ($en['account_code'] ?? '')), $allowed, true)) {
                    $cipWip++;
                }
            }
            if ($cipWip > 1) {
                return [null, 'Only one CIP or WIP account is allowed — you cannot enter several CIP / WIP accounts, or CIP and WIP together. Other accounts can still be added.'];
            }
            $entries = [];
            foreach (array_values($raw) as $i => $en) {
                $n    = $i + 1;
                $code = trim((string) ($en['account_code'] ?? ''));
                $amt  = $this->num($en['amount'] ?? null);
                if ($code === '') {
                    return [null, "Account row {$n}: please choose an account code."];
                }
                if ($amt === null) {
                    return [null, "Account row {$n}: amount must be a valid amount."];
                }
                if ((float) $amt <= 0) {
                    return [null, "Account row {$n}: enter an amount greater than 0."];
                }
                $entries[] = ['account_code' => $code, 'account_title' => '', 'amount' => $amt];
            }
            $in     = implode(',', array_map(fn($c) => $this->q($c), array_values(array_unique(array_column($entries, 'account_code')))));
            $titles = [];
            foreach (App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in})", 'DB') ?: [] as $r) {
                $titles[$r['account_code']] = (string) $r['account_title'];
            }
            foreach ($entries as &$en) {
                if (!isset($titles[$en['account_code']])) {
                    return [null, "Account code '{$en['account_code']}' was not found in the chart of accounts."];
                }
                $en['account_title'] = $titles[$en['account_code']];
            }
            unset($en);
            // An account that has sub-ledgers is never posted to directly: the amount goes under one of its sub-ledgers
            // (e.g. 1-04-03-020 Work-in-Process Inventory -> 1-04-03-020-01 Sites and Services). Same rule as the account pickers.
            foreach (App\ExecuteRows(
                "SELECT c.account_code,
                        (SELECT MIN(ch.account_code) FROM fims.chart_of_accounts ch
                          WHERE ch.parent_account_id = c.account_id AND ch.posting_allowed AND COALESCE(ch.status, 'Active') ILIKE 'active') AS first_sl
                   FROM fims.chart_of_accounts c
                  WHERE c.account_code IN ({$in})
                    AND EXISTS (SELECT 1 FROM fims.chart_of_accounts ch
                                 WHERE ch.parent_account_id = c.account_id AND ch.posting_allowed AND COALESCE(ch.status, 'Active') ILIKE 'active')",
                'DB'
            ) ?: [] as $r) {
                if ($this->pickGroupOf($r['account_code']) === 'CIP') {
                    continue;   // a capital-asset account is refused below with the CIP message instead
                }
                foreach ($entries as $i => $en) {
                    if ($en['account_code'] === $r['account_code']) {
                        return [null, 'Account row ' . ($i + 1) . ": {$r['account_code']} {$en['account_title']} has sub-ledgers — enter the amount under one of them (e.g. {$r['first_sl']}), not under the account itself."];
                    }
                }
            }
            // A capital-asset account (building, land, leased assets improvements, investment property, …) is not recorded directly while the
            // project is being built: the amount goes to a CIP account first (the form opens the CIP choice for such an RFA line).
            foreach ($entries as $i => $en) {
                if ($this->pickGroupOf($en['account_code']) === 'CIP') {
                    return [null, 'Account row ' . ($i + 1) . ": {$en['account_code']} {$en['account_title']} is not valid here yet — record the amount under a CIP account (e.g. 1-06-99-010 CIP - Land Improvements, 1-06-99-020-01 CIP - Sites & Services)."];
                }
            }
            $out['entries'] = $entries;
        }

        $loc = $this->nullable($body['location'] ?? null);
        if ($loc !== null && mb_strlen($loc) > 255) {
            return [null, 'Location must be 255 characters or fewer.'];
        }
        $con = $this->nullable($body['contract'] ?? null);   // the Contract: typed by the user
        if ($con !== null && mb_strlen($con) > 255) {
            return [null, 'Contract must be 255 characters or fewer.'];
        }
        // Area in SQM / Units (total_land_area) is REQUIRED (the Merchandise Inventory's cost per sqm / unit is worked out from it); the TCT number is optional
        $areaRaw = str_replace(',', '', trim((string) ($body['total_land_area'] ?? '')));
        if ($areaRaw === '') {
            return [null, 'Area in SQM / Units is required.'];
        }
        if (!is_numeric($areaRaw) || (float) $areaRaw <= 0 || (float) $areaRaw >= 1e14) {
            return [null, 'Area in SQM / Units must be a valid amount greater than 0.'];
        }
        $area = number_format((float) $areaRaw, 2, '.', '');
        $tct = $this->nullable($body['tct_number'] ?? null);
        if ($tct !== null && mb_strlen($tct) > 100) {
            return [null, 'TCT number must be 100 characters or fewer.'];
        }
        $dur = $this->nullable($body['contract_duration'] ?? null);
        if ($dur !== null && mb_strlen($dur) > 100) {
            return [null, 'Contract duration must be 100 characters or fewer.'];
        }
        $start = $this->nullable($body['date_started'] ?? null);
        $end   = $this->nullable($body['completion_date_revised'] ?? null);
        // both dates are REQUIRED (the contract duration is worked out from them)
        if ($start === null) {
            return [null, 'Date started is required.'];
        }
        if ($end === null) {
            return [null, 'Completion date (revised) is required.'];
        }
        if (!$this->validDate($start)) {
            return [null, 'Date started must be a valid date.'];
        }
        if (!$this->validDate($end)) {
            return [null, 'Completion date (revised) must be a valid date.'];
        }
        if ($end < $start) {
            return [null, 'The completion date (revised) cannot be before the date started.'];
        }
        $out += [
            'location' => $loc, 'contract' => $con, 'contract_duration' => $dur, 'total_land_area' => $area, 'tct_number' => $tct,
            'date_started' => $start, 'completion_date_revised' => $end,
        ];

        if (!$withItems) {
            return [$out, null];   // an edit never touches the Statement of Work items (Actions → Add Accomplishment adds them)
        }

        // Statement of Work Accomplishments: description, cost, % accomplishment — a line with nothing entered is skipped
        $items = [];
        foreach (array_values(is_array($body['items'] ?? null) ? $body['items'] : []) as $i => $it) {
            if (!is_array($it)) {
                continue;
            }
            $n    = $i + 1;
            $desc = $this->nullable($it['description'] ?? null);
            $blank = $desc === null && trim((string) ($it['cost'] ?? '')) === '' && trim((string) ($it['accomplishment_pct'] ?? '')) === '';
            if ($blank) {
                continue;
            }
            if ($desc === null) {
                return [null, "Work item {$n}: the description is required."];
            }
            $cost = $this->num($it['cost'] ?? null);
            if ($cost === null) {
                return [null, "Work item {$n}: cost must be a valid amount."];
            }
            $pct = $this->num($it['accomplishment_pct'] ?? null, 100.0000001);
            if ($pct === null) {
                return [null, "Work item {$n}: the % accomplishment must be between 0 and 100."];
            }
            $items[] = ['description' => $desc, 'cost' => $cost, 'accomplishment_pct' => $pct];
        }
        // the Statement of Work is optional: a record can be saved without an accomplishment (items are then added with Actions → Add Accomplishment);
        // an item that has a cost or a percentage must have its description (checked above)
        $pctHundredths = 0;
        foreach ($items as $it) {
            $pctHundredths += (int) round((float) $it['accomplishment_pct'] * 100);
        }
        if ($pctHundredths > 10000) {
            return [null, 'The % Accomplishment of the items adds up to ' . number_format($pctHundredths / 100, 2) . '%, which may not exceed 100%.'];
        }
        $out['items'] = $items;

        return [$out, null];
    }

    /* ─────────────────────────── read ─────────────────────────── */

    private const COLS = "s.swa_id, s.swa_number, s.allocation_id, a.allocation_number AS rfa_number, a.vendor_id, s.contract,
                          TO_CHAR(s.date_started, 'YYYY-MM-DD') AS date_started, TO_CHAR(s.completion_date_revised, 'YYYY-MM-DD') AS completion_date_revised,
                          s.contract_duration, s.total_land_area, s.tct_number, s.category, s.line_transaction, s.transfer_line, rc.rc_name AS requesting_office,
                          s.reference_number, s.status AS asset_status, (s.donation_details IS NOT NULL) AS donated, COALESCE(s.donation_details ->> 'contractor', s.donation_details ->> 'description') AS contractor, s.donation_details ->> 'description' AS project_name,
                          s.donation_details ->> 'location' AS location, s.donation_details ->> 'rc_id' AS donated_rc_id, s.donation_details ->> 'multiple_node_id' AS multiple_node_id,
                          (SELECT xs.name FROM fims.journal_entry_vouchers xj JOIN fims.settings_status xs ON xs.id = xj.status_id
                            WHERE xj.jev_id = NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int) AS transfer_jev_status,
                          (SELECT xs.name FROM fims.journal_entry_vouchers xj JOIN fims.settings_status xs ON xs.id = xj.status_id
                            WHERE xj.jev_id = NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int) AS jev_status";

    /** A transfer only counts (shows in MI / PED / Fixed Assets, and leaves CIP / WIP) once its JEV is approved (APPROVED, or POSTED after it). */
    private const APPROVED_JEV = "('APPROVED', 'POSTED')";

    private function approvedJevSql(string $alias): string
    {
        return "{$alias}.status_id IN (SELECT id FROM fims.settings_status WHERE status_for = 'journal_entry_voucher' AND name IN " . self::APPROVED_JEV . ')';
    }

    /**
     * The RFA number, project, program, contractor and location are NOT kept on the record (the columns were dropped): they are read live from the RFA / project / program /
     * vendor / budget request (like the IAR reads its PO and supplier), so they are always accurate.
     */
    private function live(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn($r) => (int) $r['allocation_id'], $rows))));
        if (!$ids) {
            return $rows;
        }
        $by = [];
        foreach ($this->rfaSource(null, '', 0, $ids) as $x) {
            $by[(int) $x['allocation_id']] = $x;
        }
        foreach ($rows as &$r) {
            $x = $by[(int) $r['allocation_id']] ?? null;
            foreach (['rfa_number', 'project_code', 'project_name', 'program_code', 'program_name', 'location', 'vendor_id', 'contractor'] as $k) {
                $r[$k] = $x[$k] ?? ($r[$k] ?? null);   // nothing is kept on the record: an RFA that no longer exists simply leaves them empty
            }
            // the cost figures are not kept either: original / variation / revised come from the RFA's budget line items, rfa_amount from its lines
            foreach (['original_contract_cost', 'variation_order', 'contract_cost', 'rfa_amount'] as $k) {
                $r[$k] = $x ? $x[$k] : 0.0;
            }
        }
        unset($r);

        return $rows;
    }

    private function shape(array $r): array
    {
        $tx    = $this->txOf($r['line_transaction']);
        $items = array_values(array_filter($tx['items'] ?? [], 'is_array'));
        $cost  = 0.0;
        foreach ($items as $it) {
            $cost += (float) ($it['cost'] ?? 0);
        }
        $r['donated']        = in_array($r['donated'] ?? false, [true, 't', 'true', 1, '1'], true);   // a donated asset (no RFA, no progress)
        $r['entries']        = array_values(array_filter($tx['lines'] ?? [], 'is_array'));
        $r['items']          = $items;
        $r['items_cost']     = round($cost, 2);
        $r['accomplishment'] = self::overallPct($items);
        $r['jev_id']         = !empty($tx['jev_id']) ? (int) $tx['jev_id'] : null;
        $r['jev_no']         = !empty($tx['jev_no']) ? (string) $tx['jev_no'] : null;
        // the transfer to MI/PED (Work-In-Process page): transfer_line = [ { jev_id, jev_no, jev_date, amount, from_account_code, lines[{account_code, debit, credit}] } ], set once its reclassification JEV was submitted
        $tl = $this->txOf($r['transfer_line'] ?? null);
        $r['transfer_jev_id']  = !empty($tl['jev_id']) ? (int) $tl['jev_id'] : null;
        $r['transfer_jev_no']  = !empty($tl['jev_no']) ? (string) $tl['jev_no'] : null;
        $r['transfer_date']    = $tl['jev_date'] ?? null;
        $r['transfer_amount']  = $tl['amount'] ?? null;
        $r['transfer_from']    = $tl['from_account_code'] ?? null;   // the old WIP account the project was transferred from
        $r['transfer_account'] = null;
        foreach ($tl['lines'] ?? [] as $ln) {
            if ((float) ($ln['debit'] ?? 0) > 0) {
                $r['transfer_account'] = (string) $ln['account_code'];   // the account the project was transferred to (the Debit)
            }
        }
        // moved (visible in MI / PED / Fixed Assets) only when the transfer JEV is approved; until then the project stays in CIP / WIP, marked "for approval"
        $r['transfer_approved'] = !empty($tl['jev_id']) && in_array(strtoupper((string) ($r['transfer_jev_status'] ?? '')), ['APPROVED', 'POSTED'], true);
        // an unposted accounting event: the recording JEV (not yet prepared, or not POSTED) or the transfer JEV (prepared, not POSTED) — the "Pending JEV Posting" card
        $r['pending_jev'] = strtoupper((string) ($r['jev_status'] ?? '')) !== 'POSTED'
            || (!empty($tl['jev_id']) && strtoupper((string) ($r['transfer_jev_status'] ?? '')) !== 'POSTED');
        unset($r['transfer_line']);
        // r['category'] is the stored column: the title of the record's one CIP / WIP account entry, set when the pro-forma JEV is submitted (linkJev)
        unset($r['line_transaction']);

        return $r;
    }

    /** The one element of a record's line_transaction: { items[], lines[] (the account entries), jev_id, jev_no } — the same shape as a DR in the IAR module. */
    private function txOf($json): array
    {
        $a = is_string($json) ? json_decode($json, true) : $json;

        return is_array($a) && isset($a[0]) && is_array($a[0]) ? $a[0] : [];
    }

    private function from(): string
    {
        return "FROM {$this->t} s
                LEFT JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id
                LEFT JOIN fims.responsibility_code rc ON rc.rc_id = COALESCE(a.requesting_rc_id, s.donation_details ->> 'rc_id')
                {$this->projectBlockSql()}";
    }

    /** The list search ($s = the quoted '%text%'): SWA no., RFA no., contract, contractor, project code / name, location, work item descriptions — all read live. */
    private function searchWhere(string $s): string
    {
        return "(s.swa_number ILIKE {$s} OR a.allocation_number ILIKE {$s} OR EXISTS (SELECT 1 FROM jsonb_array_elements(COALESCE(s.line_transaction -> 0 -> 'items', '[]'::jsonb)) it WHERE it ->> 'description' ILIKE {$s})
                           OR s.contract ILIKE {$s} OR s.tct_number ILIKE {$s} OR s.reference_number ILIKE {$s} OR s.donation_details::text ILIKE {$s}
                           OR EXISTS (SELECT 1 FROM fims.vendors v WHERE v.vendor_id = a.vendor_id AND v.vendor_name ILIKE {$s})
                           OR EXISTS (SELECT 1 FROM fims.project pr WHERE pr.project_code = blk.project_code AND (pr.project_code ILIKE {$s} OR pr.project_name ILIKE {$s}))
                           OR EXISTS (SELECT 1 FROM fims.budget_req_project brp WHERE brp.project_code = blk.project_code AND brp.location ILIKE {$s}))";
    }

    /** The items' Statement of Work description, project etc. are read live; see live(). */
    private function liveNote(): void
    {
    }
    /** The GL account of the Work in Process page: Work-in-Process (and its sub-ledgers). */
    public const WIP_ACCOUNT = '1-04-03-020';

    /** An RFA is an infrastructure one when any of its lines uses one of these accounts (or a sub-ledger of them). */
    public const INFRA_RFA_ACCOUNTS = ['1-04-03-020', '1-05-01-010', '1-05-01-020', '1-06-04-010', '1-06-09-020', '1-06-01-010', '1-06-04-990', '1-06-02-990'];

    /**
     * The RFA lines on these accounts (or a sub-ledger, e.g. 1-06-04-990-03 Other Structures - Properties Held for Rent Building) are
     * capital assets that go through CIP; an RFA on any other infrastructure account (the Work-in-Process one) goes to WIP.
     */
    public const CIP_RFA_ACCOUNTS = ['1-06-04-010', '1-06-09-020', '1-06-01-010', '1-06-04-990', '1-06-02-990', '1-05-01-010', '1-05-01-020'];

    /**
     * Which group the user must choose from for an RFA line whose account is not valid as an Account Entry yet, or '' when it is fine:
     * a capital-asset account (CIP_RFA_ACCOUNTS, e.g. 1-06-04-010 Buildings) is not posted directly — its amount goes to a CIP account;
     * the Work-in-Process control account 1-04-03-020 has sub-ledgers — the amount goes under one of them (WIP).
     */
    private function pickGroupOf(string $code): string
    {
        if ($code === self::WIP_ACCOUNT) {
            return 'WIP';
        }
        foreach (self::CIP_RFA_ACCOUNTS as $p) {
            if ($code === $p || str_starts_with($code, $p . '-')) {
                return 'CIP';
            }
        }

        return '';
    }

    /** 'CIP' when any line of the RFA is on one of CIP_RFA_ACCOUNTS, else 'WIP' — which group the Account Entries picker highlights. */
    private function categoryOf(array $lines): string
    {
        foreach ($lines as $ln) {
            $code = (string) ($ln['account_code'] ?? '');
            foreach (self::CIP_RFA_ACCOUNTS as $p) {
                if ($code === $p || str_starts_with($code, $p . '-')) {
                    return 'CIP';
                }
            }
        }

        return 'WIP';
    }

    private function infraCodesSql(): string
    {
        return implode(', ', array_map(fn (string $c) => $this->q($c), self::INFRA_RFA_ACCOUNTS));
    }

    private function infraCodesRegexSql(): string
    {
        return $this->q(implode('|', self::INFRA_RFA_ACCOUNTS));
    }

    /**
     * Work in Process page: the infrastructure records whose pro-forma was SUBMITTED as a JEV (the JEV is in the record's line_transaction) and whose JEV carries the
     * Work-in-Process account (1-04-03-020, or one of its sub-ledgers). One row per project (one record per RFA): the JEV's book, the office, project, location, contractor, contract,
     * the three contract costs (read live) and the physical accomplishment (the items' % added up).
     */
    public function workInProcess(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = '', string $status = ''): array
    {
        return $this->jevProjects([self::WIP_ACCOUNT], $page, $limit, $search, $account, $bookId, $rcId, $status);
    }

    /**
     * Construction in Progress page: the records whose submitted pro-forma JEV carries a CIP account (1-06-99-010 / -020 / -030 or a sub-ledger) — the same row shape,
     * billing figures and filters as the Work in Process page, but ONE list (no category tabs).
     */
    public function constructionInProgress(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = '', string $status = ''): array
    {
        // $account = a tab (the stored category's account); $status = the card clicked — on this page the cards go by the PHYSICAL accomplishment, not by payments
        return $this->jevProjects(self::CIP_BASES, $page, $limit, $search, $account, $bookId, $rcId, $status, 'physical');
    }

    /**
     * The cards of the Construction in Progress page for ONE category ($account = a CIP account; empty = all), by PHYSICAL accomplishment (the work items' % added up):
     *   a project is in exactly ONE card (see bucketOf()):
     *   completed    — transferred to Fixed Assets (its JEV approved), or at 100% and not transferable;
     *   for_transfer — SWA percentage 90% or more and the MOA uploaded, until its transfer JEV is approved;
     *   ongoing      — the others.
     */
    public function cipSummary(string $account = ''): array
    {
        try {
            $all = $this->constructionInProgress(1, 100000);
            if (empty($all['success'])) {
                return $all;
            }
            $ongoing = $forTransfer = $completed = 0;
            foreach ($all['data'] as $r) {
                $moved = !empty($r['transfer_approved']);   // transferred to Fixed Assets and approved
                $cat   = !empty($r['transfer_jev_id']) ? (string) ($r['transfer_from'] ?? '') : trim(explode(' - ', (string) ($r['category'] ?? ''), 2)[0]);   // the CIP category it belongs to
                if ($account !== '' && $cat !== $account && !str_starts_with($cat, $account . '-')) {
                    continue;
                }
                $b = $this->bucketOf($r, true, true);   // ONE card per project
                $ongoing     += $b === 'ongoing' ? 1 : 0;
                $forTransfer += $b === 'transfer' ? 1 : 0;
                $completed   += $b === 'completed' ? 1 : 0;
            }

            return ['success' => true, 'data' => ['ongoing' => $ongoing, 'for_transfer' => $forTransfer, 'completed' => $completed]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * The tabs of the Construction in Progress page: all seven CIP accounts — 1-06-99-010, 1-06-99-020 (Infrastructure Assets), its sub-ledgers 1-06-99-020-01…-04 and 1-06-99-030.
     * Nothing is posted to 1-06-99-020 itself (it has sub-ledgers), so its tab is the GROUP: it lists the projects of all four of its sub-ledgers.
     */
    public function cipCategories(): array
    {
        try {
            $codes = \PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['CIP'];
            $in    = implode(',', array_map(fn ($c) => $this->q($c), $codes));
            $rows  = App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in}) ORDER BY account_code", 'DB') ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The CIP GL accounts (and, through the '-%' match, their sub-ledgers). */
    public const CIP_BASES = ['1-06-99-010', '1-06-99-020', '1-06-99-030'];

    /** Shared by the Work in Process and Construction in Progress pages: the projects whose submitted JEV debits one of $bases (or a sub-ledger of it). */
    private function jevProjects(array $bases, int $page, int $limit, string $search, string $account, string $bookId, string $rcId, string $status = '', string $basis = 'payment'): array
    {
        try {
            // $status = the card clicked on the Work in Process page, scoped to the tab ($account):
            //   '' / 'ongoing' — the projects still in the category (not transferred);
            //   'transfer'     — of those, the ones whose SWA percentage (physical accomplishment) is 90% or more and whose MOA is uploaded (they need to be transferred);
            //   'completed'    — the projects that were transferred FROM the category (their category is now the new account) or are already 100% paid.
            // The percentages come from the RFA's cost, so 'transfer' and 'completed' are filtered (and paged) here, not in SQL.
            // $basis 'payment' (Work in Process): the percentage is Amount Paid / revised cost; 'physical' (Construction in Progress): the work items' % added up.
            $physical = $basis === 'physical';
            $status   = in_array($status, ['ongoing', 'transfer', 'completed'], true) ? $status : '';
            $acct = implode(' OR ', array_map(fn ($b) => 'l.account_code = ' . $this->q($b) . ' OR l.account_code LIKE ' . $this->q($b . '-%'), $bases));
            $join = "JOIN fims.journal_entry_vouchers j ON j.jev_id = NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int
                     LEFT JOIN fims.books bk ON bk.book_id = j.book_id
                     LEFT JOIN fims.settings_status js ON js.id = j.status_id";
            // the project's recording JEV must be APPROVED / POSTED: until then it only stays in the IAR module (Infrastructure tab)
            $where = "EXISTS (SELECT 1 FROM fims.journal_entry_voucher_lines l WHERE l.jev_id = j.jev_id AND ({$acct})) AND " . $this->approvedJevSql('j');
            if ($account !== '') {   // a tab of the page: the projects whose stored category (set when the JEV was submitted, "code - title") is this WIP sub-ledger
                // the account itself, or (for a control account such as 1-06-99-020) any of its sub-ledgers
                $cat = 's.category LIKE ' . $this->q($account . ' - %') . ' OR s.category LIKE ' . $this->q($account . '-%');
                // a transferred project's category is the NEW account: it still belongs to the category it was transferred from — while its JEV waits for approval
                // (any card) and, once approved, under Completed
                $from = "s.transfer_line -> 0 ->> 'from_account_code' = " . $this->q($account) . " OR s.transfer_line -> 0 ->> 'from_account_code' LIKE " . $this->q($account . '-%');
                $cat .= $status === 'completed' ? " OR {$from}" : " OR (({$from}) AND NOT " . $this->approvedJevSql('j2') . ')';
                $join .= ' LEFT JOIN fims.journal_entry_vouchers j2 ON j2.jev_id = NULLIF(s.transfer_line -> 0 ->> \'jev_id\', \'\')::int';
                $where .= " AND ({$cat})";
            }
            if (ctype_digit(trim($bookId))) {      // filter: Book of Accounts (the JEV's book)
                $where .= ' AND j.book_id = ' . (int) $bookId;
            }
            if (trim($rcId) !== '') {              // filter: Region (the RFA's Regional Office/District Office)
                $where .= ' AND a.requesting_rc_id = ' . $this->q(trim($rcId));
            }
            if ($search !== '') {
                $s      = $this->q('%' . $search . '%');
                $where .= " AND ({$this->searchWhere($s)} OR bk.name ILIKE {$s} OR j.jev_no ILIKE {$s})";
            }
            $limit  = max(1, $limit);
            $page   = max(1, $page);
            $offset = ($page - 1) * $limit;
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) {$this->from()} {$join} WHERE {$where}", 'DB');
            $rows   = App\ExecuteRows(
                'SELECT ' . self::COLS . ", j.jev_date, bk.name AS book_name, js.name AS jev_status,
                        COALESCE((SELECT SUM(dv.gross_amount) FROM fims.disbursement_vouchers dv
                                   JOIN fims.settings_status ds ON ds.id = dv.status_id
                                  WHERE dv.dv_id = a.dv_id AND ds.name = 'RELEASED'), 0) AS amount_paid
                 {$this->from()} {$join} WHERE {$where} ORDER BY s.swa_id DESC " . ($status === '' ? "LIMIT {$limit} OFFSET {$offset}" : ''),
                'DB'
            ) ?: [];

            // Billing figures from the project's Disbursement Voucher (the RFA's dv_id): Amount Paid = the DV's gross amount once it is RELEASED (paid);
            // Percentage of Completion = amount paid / revised contract cost; Unbilled Amount = what is left of the revised contract cost (never below 0)
            $data = array_map(function ($r) {
                $r      = $this->shape($r);
                $paid   = round((float) ($r['amount_paid'] ?? 0), 2);
                $cost   = round((float) ($r['contract_cost'] ?? 0), 2);
                $r['amount_paid']          = $paid;
                $r['percent_completion']   = $cost > 0 ? round($paid / $cost * 100, 2) : 0.0;
                $r['unbilled_amount']      = max(0.0, round($cost - $paid, 2));

                return $r;
            }, $this->live($rows));

            if ($status !== '') {
                // a card = ONE bucket per project (the same rule as the cards): ongoing | transfer | completed
                $data = array_values(array_filter($data, fn($r) => $this->bucketOf($r, $physical, true) === $status));
                $total = count($data);
                $data  = array_slice($data, $offset, $limit);
            }

            return [
                'success'    => true,
                'data'       => $data,
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    /**
     * The cards of the Work in Process page, for ONE category ($account = a WIP sub-ledger such as 1-04-03-020-01; empty = all of them):
     * a project is in exactly ONE card (see bucketOf()):
     *   completed    — transferred and approved (a transferred project keeps counting under the WIP category it came from), or paid 100% when it is not for transfer;
     *   for_transfer — SWA percentage (physical accomplishment) 90% or more and the MOA uploaded: still to be transferred, or transferred with the JEV waiting for approval;
     *   ongoing      — the others (still in work in process).
     */
    public function wipSummary(string $account = ""): array
    {
        try {
            $all = $this->workInProcess(1, 100000);
            if (empty($all["success"])) {
                return $all;
            }
            $ongoing = $forTransfer = $completed = 0;
            foreach ($all["data"] as $r) {
                $moved = !empty($r["transfer_approved"]);   // transferred AND approved
                // the WIP category the project belongs to: where it was transferred FROM, else its own category (account code before " - ")
                $cat = !empty($r["transfer_jev_id"]) ? (string) ($r["transfer_from"] ?? "") : trim(explode(" - ", (string) ($r["category"] ?? ""), 2)[0]);
                if ($account !== "" && $cat !== $account) {
                    continue;
                }
                $b = $this->bucketOf($r, false, true);   // ONE card per project: For Transfer = SWA 90% or more + MOA uploaded; Completed = transferred, or paid 100%
                $ongoing     += $b === 'ongoing' ? 1 : 0;
                $forTransfer += $b === 'transfer' ? 1 : 0;
                $completed   += $b === 'completed' ? 1 : 0;
            }

            return ['success' => true, 'data' => ['ongoing' => $ongoing, 'for_transfer' => $forTransfer, 'completed' => $completed]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ─────────────────────── Merchandise Inventory page (transferred projects) ─────────────────────── */

    /** The tabs of the Merchandise Inventory page: the Completed Development for Sale accounts a WIP project is transferred to. */
    public const MI_ACCOUNTS = ['1-04-01-010-01', '1-04-01-010-02'];

    /** The tabs of the Property and Equipment for Distribution page: the accounts a WIP project can also be transferred to (Land / Building and Community Facilities). */
    public const PED_ACCOUNTS = ['1-04-02-090-01', '1-04-02-090-02'];

    /** The tabs: [{ account_code, account_title }] (titles read live from the chart of accounts). */
    public function miCategories(): array { return $this->transferTabs(self::MI_ACCOUNTS); }

    private function transferTabs(array $accounts): array
    {
        try {
            $in   = implode(',', array_map(fn ($c) => $this->q($c), $accounts));
            $rows = App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in}) ORDER BY account_code", 'DB') ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The tabs of the Property and Equipment for Distribution page: 1-04-02-090-01 Land, 1-04-02-090-02 Building / Community Facilities (chart titles). */
    public function pedCategories(): array
    {
        return $this->transferTabs(self::PED_ACCOUNTS);
    }

    /**
     * The tabs of the Fixed Assets page: the accounts a CIP project is transferred to (Construction in Progress -> Transfer to Fixed Assets) —
     * 1-06-04-010 Buildings, 1-06-09-020 Leased Asset Improvements, 1-06-01-010 Land, 1-06-04-990-03 Other Structures - Properties Held for Rent Building,
     * 1-06-02-990-02 Other Land Improvements. (The Investment Property accounts 1-05-01-010 / -020 are also offered by the transfer window but have no tab here.)
     */
    public const FA_TAB_ACCOUNTS = ['1-06-04-010', '1-06-09-020', '1-06-01-010', '1-06-04-990-03', '1-06-02-990-02'];

    /** The names shown for the Fixed Assets tabs (and its report) — shorter than the chart of accounts' titles of the same accounts. */
    public const FA_TAB_TITLES = ['1-06-04-010' => 'Building', '1-06-09-020' => 'Leased Assets Improvements', '1-06-01-010' => 'Land',
        '1-06-04-990-03' => 'Other Structure - Properties Held for Rent Building', '1-06-02-990-02' => 'Land Improvements'];

    /** The tabs of the Fixed Assets page (titles read live from the chart of accounts, in the order above). */
    public function faCategories(): array
    {
        $r = $this->transferTabs(self::FA_TAB_ACCOUNTS);
        if (!empty($r['success'])) {
            $order = array_flip(self::FA_TAB_ACCOUNTS);
            usort($r['data'], fn ($a, $b) => ($order[$a['account_code']] ?? 99) <=> ($order[$b['account_code']] ?? 99));
            foreach ($r['data'] as &$t) {
                $t['account_title'] = self::FA_TAB_TITLES[$t['account_code']] ?? $t['account_title'];   // the short names, not the chart of accounts' long titles
            }
            unset($t);
            $r['data'][] = ['account_code' => 'MPLC', 'account_title' => 'MPLC'];   // the MPLC tab: the projects transferred to MPLC_FA_ACCOUNTS (MPLC book)
        }

        return $r;
    }

    /**
     * Useful life in MONTHS of each fixed-asset account (the notes of the Fixed Assets page): buildings 360 months, land improvements 120 months;
     * Land is not depreciated (0). 1-06-09-020 Leased Asset Improvements (Buildings and Other Structures) and 1-06-04-990-03 Other Structures - Properties Held for Rent
     * Building are buildings (360); 1-06-02-990-02 Other Land Improvements is a land improvement (120).
     */
    public const FA_LIFE_MONTHS = ['1-06-04-010' => 360, '1-06-09-020' => 360, '1-06-04-990-03' => 360, '1-06-02-990-02' => 120, '1-06-01-010' => 0,
        '1-06-04-020' => 360, '1-06-04-030' => 360, '1-06-04-040' => 360, '1-06-03-050' => 360,
        '1-05-01-010' => 0, '1-05-01-020' => 360];   // Investment Property: Land is not depreciated, Buildings 360 months

    /**
     * Fixed Assets page: the projects transferred from CIP to those accounts, with the register columns:
     *   acquisition_cost      = the amount transferred;      date_acquired = the project's Completion Date (Revised);
     *   useful_life_years     = FA_LIFE_MONTHS / 12 (null for Land, which is not depreciated);
     *   salvage_value         = 10% of the cost (the .9 in the formula keeps 10%);
     *   monthly_depreciation  = acquisition cost x .9 / life months;
     *   months_used           = whole months from the date acquired to today (0 before it, never more than the life);
     *   accum_depreciation    = monthly depreciation x months used;
     *   book_value            = acquisition cost - accumulated depreciation  (total_book_balance = the acquisition cost, the balance recorded before depreciation).
     */
    public function fixedAssets(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = ''): array
    {
        $mplcTab = $account === 'MPLC';   // the MPLC tab lists the four MPLC accounts together; the others one account each
        $r = $this->transferList($mplcTab ? self::MPLC_FA_ACCOUNTS : array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS), $page, $limit, $search, $mplcTab ? '' : $account, $bookId, $rcId);
        if (empty($r['success'])) {
            return $r;
        }
        return $this->depreciate($r);
    }

    /**
     * Fixed Assets → "Depreciation Entries": ONE depreciation JEV per category and quarter (like the old Asset Depreciation Tracking, where each category's quarterly depreciation was its own JEV).
     * asset account (a Fixed Assets tab / MPLC account) => [ the name used in the particulars, the DEBIT account (Depreciation expense, with its sub-ledger account), the CREDIT account (Accumulated Depreciation) ].
     * Land is not depreciated. e.g. Buildings: Debit 5-05-01-040-01 Buildings (Depreciation-Buildings and Other Structures) / Credit 1-06-04-011 Accumulated Depreciation-Buildings.
     */
    public const FA_DEPR_JEV = [
        '1-06-04-010'    => ['Buildings and Other Structures', '5-05-01-040-01', '1-06-04-011'],
        '1-06-09-020'    => ['Leased Assets Improvements', '5-05-01-090-02', '1-06-09-021'],
        '1-06-04-990-03' => ['Other Structures-Properties Held for Rent- Buildings', '5-05-01-040-02', '1-06-04-991'],
        '1-06-02-990-02' => ['Land Improvements', '5-05-01-020', '1-06-02-991'],
        '1-06-03-050'    => ['Power Supply Systems', '5-05-01-030', '1-06-03-051'],
        '1-06-04-020'    => ['School Buildings', '5-05-01-040-01', '1-06-04-021'],
        '1-06-04-030'    => ['Hospitals and Health Centers', '5-05-01-040-01', '1-06-04-031'],
        '1-06-04-040'    => ['Markets', '5-05-01-040-01', '1-06-04-041'],
    ];

    /** Investment Property → "Depreciation Entries": the same, for Investment Property, Buildings — Debit 5-05-01-010 Depreciation-Investment Property, Credit 1-05-01-021 Accumulated Depreciation-Investment Property, Buildings; its particulars end with a note. */
    public const IP_DEPR_JEV = [
        '1-05-01-020' => ['Investment Property-Buildings', '5-05-01-010', '1-05-01-021', ' (See attached quarterly Schedule of Depreciation)'],
    ];

    private const QTR_ORDINAL = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th'];

    /** [name, debit, credit, particulars suffix] of a depreciable category of Fixed Assets or Investment Property; null for any other account. */
    private function depreciationConfig(string $account): ?array
    {
        $c = self::FA_DEPR_JEV[$account] ?? (self::IP_DEPR_JEV[$account] ?? null);

        return $c ? array_pad($c, 4, '') : null;
    }

    /** The assets of a depreciable category (Fixed Assets or Investment Property), with their depreciation columns. */
    private function depreciationAssets(string $account): array
    {
        $r = isset(self::IP_DEPR_JEV[$account]) ? $this->investmentProperty(1, 100000, '', $account, '', '') : $this->fixedAssets(1, 100000, '', $account, '', '');

        return $r['data'] ?? [];
    }

    /** "To take up depreciation cost of Buildings and Other Structures for the 2nd Quarter of 2026." */
    private function depreciationParticulars(string $account, int $year, int $quarter): string
    {
        $c = $this->depreciationConfig($account);

        return 'To take up depreciation cost of ' . $c[0] . ' for the ' . self::QTR_ORDINAL[$quarter] . ' Quarter of ' . $year . '.' . $c[3];
    }

    /** The depreciation of ONE category in ONE quarter = the "Depreciation for the quarter" total of the Quarterly Report: per asset, its monthly depreciation × the months of the quarter still inside its useful life. */
    private function quarterDepreciation(array $rows, int $year, int $quarter): float
    {
        $qEnd  = (new \DateTime(sprintf('%d-%02d-01', $year, $quarter * 3)))->modify('last day of this month')->setTime(0, 0);
        $prior = $quarter === 1 ? new \DateTime(($year - 1) . '-12-31') : (new \DateTime(sprintf('%d-%02d-01', $year, ($quarter - 1) * 3)))->modify('last day of this month');
        $prior->setTime(0, 0);
        $cut      = $qEnd->format('Y-m-d');
        $monthsTo = fn (\DateTime $acq, \DateTime $to): int => $acq >= $to ? 0 : max(0, ((int) $to->format('Y') - (int) $acq->format('Y')) * 12 + ((int) $to->format('n') - (int) $acq->format('n')) - ((int) $to->format('j') < (int) $acq->format('j') ? 1 : 0));
        $total = 0.0;
        foreach ($rows as $r) {
            if (!empty($r['transfer_date']) && substr((string) $r['transfer_date'], 0, 10) > $cut) {
                continue;   // not yet in the books at the quarter end
            }
            $life = !empty($r['useful_life_years']) ? (float) $r['useful_life_years'] * 12 : 0;
            $acq  = !empty($r['date_acquired']) ? \DateTime::createFromFormat('!Y-m-d', substr((string) $r['date_acquired'], 0, 10)) : false;
            $cost = (float) ($r['acquisition_cost'] ?? 0);
            if ($life <= 0 || !$acq || $cost <= 0) {
                continue;
            }
            $base = max(0.0, $cost - (float) ($r['salvage_value'] ?? 0));
            $n    = $base / $life;
            $j    = $monthsTo($acq, $prior);
            $jEnd = $monthsTo($acq, $qEnd);
            $l    = max(0.0, $life - $j);
            if ($l <= 0) {
                continue;   // fully depreciated before this quarter
            }
            $total += $n * min(max(0, min(3, $jEnd - $j)), $l);
        }

        return round($total, 2);
    }

    /** The marker kept on a depreciation JEV (its doc_ref_no): which category and quarter it is for — the particulars can be edited, so they cannot identify it. */
    private function depreciationMarker(string $account, int $year, int $quarter): string
    {
        return 'FA-DEPR|' . $account . '|' . $year . '|Q' . $quarter;
    }

    /** The depreciation JEVs already created: marker (see depreciationMarker()) => { jev_id, jev_no, jev_date, book_name, jev_approval, total_debit }. */
    private function depreciationJevs(): array
    {
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT j.jev_id, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date, bk.name AS book_name, st.name AS jev_approval, COALESCE(j.total_debit, 0) AS total_debit, j.particulars, j.doc_ref_no
               FROM fims.journal_entry_vouchers j LEFT JOIN fims.books bk ON bk.book_id = j.book_id LEFT JOIN fims.settings_status st ON st.id = j.status_id
              WHERE j.dv_id IS NULL AND j.jev_classification = 'DEPRECIATION' AND j.doc_ref_no LIKE 'FA-DEPR|%' ORDER BY j.jev_id",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['doc_ref_no']] = $r;
        }

        return $out;
    }

    /** A created depreciation JEV as the submitted pro-forma: { jev_id, jev_no, jev_date, book_id, particulars, lines[{ account_code, account_title, debit, credit }] }. */
    private function depreciationJevDetail(array $jev): array
    {
        $h = App\ExecuteRow("SELECT book_id, particulars, TO_CHAR(jev_date, 'YYYY-MM-DD') AS jev_date FROM fims.journal_entry_vouchers WHERE jev_id = " . (int) $jev['jev_id'], 'DB') ?: [];

        return [
            'jev_id' => $jev['jev_id'], 'jev_no' => $jev['jev_no'], 'jev_status' => $jev['jev_approval'] ?? null, 'jev_date' => $h['jev_date'] ?? $jev['jev_date'], 'book_id' => $h['book_id'] ?? null, 'particulars' => $h['particulars'] ?? '',
            'lines' => App\ExecuteRows('SELECT l.account_code, c.account_title, l.debit, l.credit FROM fims.journal_entry_voucher_lines l LEFT JOIN fims.chart_of_accounts c ON c.account_code = l.account_code WHERE l.jev_id = ' . (int) $jev['jev_id'] . ' ORDER BY l.line_number', 'DB') ?: [],
        ];
    }

    /** The category name shown on the list: the Fixed Assets tab's name, or the account's title (the MPLC accounts). */
    private function depreciationCategoryName(string $account, array $titles): string
    {
        return self::FA_TAB_TITLES[$account] ?? ($titles[$account] ?? $account);
    }

    /**
     * Fixed Assets page → "Depreciation Entries" tab: the depreciation JEVs that were SUBMITTED (created from a category's "Create JEV"), one row per JEV, the latest period first:
     * { year, quarter, period, account, category, amount, jev_id, jev_no, jev_date, book_name }. ?category= (a category's asset account) narrows it to that category; categories = the filter's choices.
     */
    public function depreciationEntries(string $account = '', string $scope = 'fa'): array
    {
        try {
            $map    = $scope === 'ip' ? self::IP_DEPR_JEV : self::FA_DEPR_JEV;   // the Fixed Assets page lists its own categories, the Investment Property page its own
            $titles = [];
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn ($c) => $this->q($c), array_keys($map))) . ')', 'DB') ?: [] as $t) {
                $titles[$t['account_code']] = $t['account_title'];
            }
            $rows = [];
            foreach ($this->depreciationJevs() as $marker => $jev) {
                [, $acct, $year, $q] = array_pad(explode('|', (string) $marker), 4, '');
                if (!isset($map[$acct]) || ($account !== '' && $acct !== $account)) {
                    continue;
                }
                $rows[] = [
                    'year' => (int) $year, 'quarter' => (int) ltrim($q, 'Q'), 'period' => $q . ' ' . $year, 'account' => $acct, 'category' => $this->depreciationCategoryName($acct, $titles),
                    'amount' => (float) $jev['total_debit'], 'jev_id' => (int) $jev['jev_id'], 'jev_no' => $jev['jev_no'], 'jev_date' => $jev['jev_date'], 'book_name' => $jev['book_name'], 'particulars' => $jev['particulars'], 'jev_status' => $jev['jev_approval'],
                ];
            }
            usort($rows, fn ($a, $b) => [$b['year'], $b['quarter'], $b['jev_id']] <=> [$a['year'], $a['quarter'], $a['jev_id']]);   // sorted by itself: the latest period first

            return ['success' => true, 'data' => $rows, 'categories' => array_map(fn ($a) => ['value' => $a, 'label' => $this->depreciationCategoryName($a, $titles)], array_keys($map))];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::depreciationEntries ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the depreciation entries.'];
        }
    }
    /**
     * The cards of the Fixed Assets page: Total Fixed Assets (acquisition cost and number of assets), Accumulated Depreciation (as of today; Land is not depreciated), Net Book Value (cost − accumulated
     * depreciation), and the Fixed Asset Breakdown by Category (every category: the five Fixed Assets tabs and the four MPLC accounts — net book value, accumulated depreciation, number of assets).
     * Demolished (disposed) assets are not counted.
     */
    public function faSummary(): array
    {
        try {
            $r = $this->fixedAssets(1, 100000, '', '', '', '');
            if (empty($r['success'])) {
                return $r;
            }
            $titles = [];
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn ($c) => $this->q($c), self::MPLC_FA_ACCOUNTS)) . ')', 'DB') ?: [] as $t) {
                $titles[$t['account_code']] = $t['account_title'];
            }
            $cats = [];
            foreach (array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS) as $a) {
                $cats[$a] = ['account' => $a, 'name' => self::FA_TAB_TITLES[$a] ?? ($titles[$a] ?? $a), 'count' => 0, 'cost' => 0.0, 'depreciation' => 0.0, 'nbv' => 0.0];
            }
            $cost = $accum = 0.0;
            $count = 0;
            foreach ($r['data'] as $x) {
                $a = (string) ($x['transfer_account'] ?? '');
                if (($x['asset_status'] ?? 'Existing') === 'Demolished' || !isset($cats[$a])) {
                    continue;
                }
                $c = (float) ($x['acquisition_cost'] ?? 0);
                $d = (float) ($x['accum_depreciation'] ?? 0);
                $cats[$a]['count']++;
                $cats[$a]['cost']         += $c;
                $cats[$a]['depreciation'] += $d;
                $cats[$a]['nbv']          += $c - $d;
                $cost += $c;
                $accum += $d;
                $count++;
            }

            return ['success' => true, 'data' => [
                'total_cost' => round($cost, 2), 'accum_depreciation' => round($accum, 2), 'net_book_value' => round($cost - $accum, 2), 'asset_count' => $count, 'as_of' => date('Y-m-d'),
                'categories' => array_values(array_map(fn ($c) => ['cost' => round($c['cost'], 2), 'depreciation' => round($c['depreciation'], 2), 'nbv' => round($c['nbv'], 2)] + $c, $cats)),
            ]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::faSummary ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Fixed Assets summary.'];
        }
    }
    /**
     * The pro-forma of one category's depreciation JEV (the "Create JEV" window): the Book is chosen by the user; the particulars, the Debit (Depreciation expense) and the Credit
     * (Accumulated Depreciation) accounts and the quarter's amount come from the category. Returns { category, period, particulars, amount, debit, credit, books, created, can_create }.
     */
    public function depreciationProforma(string $account, int $year, int $quarter): array
    {
        try {
            if (!$this->depreciationConfig($account) || $year < 2000 || $year > 2100 || $quarter < 1 || $quarter > 4) {
                return ['success' => false, 'message' => 'Choose a depreciable category and a quarter.'];
            }
            [, $dr, $cr] = $this->depreciationConfig($account);
            $allCfg = array_merge(self::FA_DEPR_JEV, self::IP_DEPR_JEV);
            $codes  = [$account, $dr, $cr];
            foreach ($allCfg as $cfg) {
                $codes[] = $cfg[1];
                $codes[] = $cfg[2];
            }
            $titles = [];
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn ($c) => $this->q($c), array_values(array_unique($codes)))) . ')', 'DB') ?: [] as $t) {
                $titles[$t['account_code']] = $t['account_title'];
            }
            $deprIn = implode(',', array_map(fn ($c) => $this->q($c), array_values(array_unique($codes))));
            $accounts = App\ExecuteRows("SELECT account_code AS code, account_title AS title FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = 'Active' ORDER BY (account_code IN ({$deprIn})) DESC, account_code", 'DB') ?: [];   // the whole chart of accounts (posting accounts) can be searched
            $amount = $this->quarterDepreciation($this->depreciationAssets($account), $year, $quarter);
            $part   = $this->depreciationParticulars($account, $year, $quarter);
            $jev    = $this->depreciationJevs()[$this->depreciationMarker($account, $year, $quarter)] ?? null;

            return ['success' => true, 'data' => [
                'account' => $account, 'category' => $this->depreciationCategoryName($account, $titles), 'year' => $year, 'quarter' => $quarter, 'period' => 'Q' . $quarter . ' ' . $year,
                'particulars' => $part, 'amount' => $amount, 'accounts' => $accounts,
                'debit'  => ['account_code' => $dr, 'account_title' => $titles[$dr] ?? $dr],
                'credit' => ['account_code' => $cr, 'account_title' => $titles[$cr] ?? $cr],
                'books'  => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
                'created' => $jev ? $this->depreciationJevDetail($jev) : null,
                'can_create' => !$jev && $amount > 0 && new \DateTime('today') >= new \DateTime(sprintf('%d-%02d-01', $year, $quarter * 3)),
            ]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::depreciationProforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the depreciation pro-forma.'];
        }
    }

    /**
     * Submits one category's quarterly depreciation as a Journal Entry Voucher (standalone, classified DEPRECIATION, sent for approval: DRAFT → FOR_SECTION_CHIEF).
     * body: { account, year, quarter, book_id, particulars? }. The amount is worked out here, never taken from the client; the particulars are the standard sentence unless the user edited them;
     * a category can be created once per quarter (the JEV is marked with its category and quarter).
     */
    public function depreciationSubmit(array $body, int $userId): array
    {
        try {
            $account = trim((string) ($body['account'] ?? ''));
            $year    = (int) ($body['year'] ?? 0);
            $quarter = (int) ($body['quarter'] ?? 0);
            $book    = (int) ($body['book_id'] ?? 0);
            $pf      = $this->depreciationProforma($account, $year, $quarter);
            if (empty($pf['success'])) {
                return $pf;
            }
            $d = $pf['data'];
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            if ($d['created']) {
                return ['success' => false, 'message' => 'The depreciation of ' . $d['category'] . ' for ' . $d['period'] . ' was already created as Journal Entry Voucher ' . $d['created']['jev_no'] . '.', 'httpCode' => 409];
            }
            if ($d['amount'] <= 0) {
                return ['success' => false, 'message' => 'There is no ' . $d['category'] . ' depreciation to record for ' . $d['period'] . '.'];
            }
            if (!$d['can_create']) {
                return ['success' => false, 'message' => 'The depreciation of ' . $d['period'] . ' can be created from the last month of the quarter.'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $d['particulars'];
            $lines = [
                ['account_code' => $d['debit']['account_code'],  'debit' => $d['amount'], 'credit' => 0],
                ['account_code' => $d['credit']['account_code'], 'debit' => 0, 'credit' => $d['amount']],
            ];
            if (isset($body['entries']) && is_array($body['entries'])) {   // the entries as the user changed them: the account and the amount
                $allowed = [];
                foreach ($d['accounts'] as $a) {
                    $allowed[$a['code']] = true;
                }
                $lines = [];
                $dr = $cr = 0.0;
                foreach ($body['entries'] as $e) {
                    $code = trim((string) ($e['account_code'] ?? ''));
                    $deb  = round((float) ($e['debit'] ?? 0), 2);
                    $crd  = round((float) ($e['credit'] ?? 0), 2);
                    if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                        continue;
                    }
                    if (!isset($allowed[$code])) {
                        return ['success' => false, 'message' => 'Choose a depreciation account for every row.'];
                    }
                    if ($deb < 0 || $crd < 0 || ($deb > 0) === ($crd > 0)) {
                        return ['success' => false, 'message' => 'Every row needs either a Debit or a Credit amount.'];
                    }
                    $lines[] = ['account_code' => $code, 'debit' => $deb, 'credit' => $crd];
                    $dr += $deb;
                    $cr += $crd;
                }
                if (!$lines || round($dr, 2) <= 0 || abs($dr - $cr) > 0.004) {
                    return ['success' => false, 'message' => 'The entries must have an amount and Debit and Credit must be equal.'];
                }
            }
            $qEnd    = (new \DateTime(sprintf('%d-%02d-01', $year, $quarter * 3)))->modify('last day of this month');
            $today   = new \DateTime('today');
            $voucher = new DisbursementVoucherService();
            $result  = $voucher->createStandaloneJev([
                'jev_date' => ($qEnd < $today ? $qEnd : $today)->format('Y-m-d'), 'book_id' => $book, 'particulars' => $particulars,
                'lines' => $lines,
            ], $userId);
            if (!empty($result['success'])) {
                $jevId = (int) $result['data']['jev_id'];
                App\Execute("UPDATE fims.journal_entry_vouchers SET jev_classification = 'DEPRECIATION', doc_ref_no = " . $this->q($this->depreciationMarker($account, $year, $quarter)) . " WHERE jev_id = {$jevId}", 'DB');   // a standalone JEV is created as REGULAR; the marker says which category / quarter it is for
                $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);
                $result['data']['jev_status'] = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';
                $result['data']['jev_date'] = ($qEnd < $today ? $qEnd : $today)->format('Y-m-d');
                $result['message'] = !empty($sub['success'])
                    ? 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.'
                    : 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }

            return $result;
        } catch (\Exception $e) {
            App\LogError('InfraIarService::depreciationSubmit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the depreciation JEV.'];
        }
    }
    /** Adds the register / depreciation columns (see fixedAssets()) to the rows of a transferList() result; the life comes from FA_LIFE_MONTHS by the account transferred to. */
    private function depreciate(array $r): array
    {
        $today = new \DateTime('today');
        $r['data'] = array_map(function ($x) use ($today) {
            $cost   = round((float) ($x['total_amount'] ?? 0), 2);
            $months = (int) (self::FA_LIFE_MONTHS[(string) ($x['transfer_account'] ?? '')] ?? 0);
            $acq    = !empty($x['completion_date_revised']) ? \DateTime::createFromFormat('Y-m-d', (string) $x['completion_date_revised']) : false;
            $used   = 0;
            if ($acq && $acq <= $today) {
                $diff = $acq->diff($today);
                $used = $diff->y * 12 + $diff->m;
            }
            $monthly = $months > 0 ? round($cost * 0.9 / $months, 2) : 0.0;
            $used    = $months > 0 ? min($used, $months) : 0;
            $accum   = round($monthly * $used, 2);
            $x['acquisition_cost']     = $cost;
            $x['total_book_balance']   = $cost;
            $x['date_acquired']        = $x['completion_date_revised'] ?? null;
            $x['useful_life_years']    = $months > 0 ? $months / 12 : null;
            $x['salvage_value']        = $months > 0 ? round($cost * 0.1, 2) : null;
            $x['monthly_depreciation'] = $monthly;
            $x['months_used']          = $used;
            $x['accum_depreciation']   = $accum;
            $x['book_value']           = round($cost - $accum, 2);

            return $x;
        }, $r['data']);

        return $r;
    }

    /**
     * The cards under the MPLC tab of the Fixed Assets page: one per MPLC account (Power Supply Systems, School Buildings, Hospitals and Health Centers, Markets) with the
     * number of projects transferred to it and their total amount: [{ account_code, account_title, projects, total_amount }]. Clicking a card filters the list to it.
     */
    public function faMplcCards(): array
    {
        try {
            $tabs  = $this->transferTabs(self::MPLC_FA_ACCOUNTS);
            $names = [];
            foreach ($tabs['data'] ?? [] as $t) {
                $names[$t['account_code']] = $t['account_title'];
            }
            $all  = $this->transferList(self::MPLC_FA_ACCOUNTS, 1, 100000, '', '', '', '');
            $rows = [];
            foreach (self::MPLC_FA_ACCOUNTS as $c) {
                $rows[$c] = ['account_code' => $c, 'account_title' => $names[$c] ?? $c, 'projects' => 0, 'total_amount' => 0.0];
            }
            foreach ($all['data'] ?? [] as $x) {
                $c = (string) ($x['transfer_account'] ?? '');
                if (isset($rows[$c])) {
                    $rows[$c]['projects']++;
                    $rows[$c]['total_amount'] += (float) ($x['total_amount'] ?? 0);
                }
            }

            return ['success' => true, 'data' => array_values(array_map(fn ($r) => $r + [], $rows))];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * The billing progress of ONE project (the View window of Work-In-Process / Construction in Progress): its billings in date order — first billing,
     * second billing, … — each recognised through a Disbursement Voucher of the project's RFA (RELEASED, or its JEV approved) or through an APPROVED / POSTED
     * JEV that references the project (doc_ref_no = the SWA or RFA number; the project's own recording and transfer JEVs are not billings).
     * Returns { entries: [{ date, jev_no, jev_status, billed, running_total, particulars, label }], billed } — the cards (Contract Cost / Billing Progress /
     * Unbilled Amount) are worked out by the page from the revised contract cost.
     */
    public function billingProgress(int $id): array
    {
        try {
            $rec = App\ExecuteRows("SELECT s.swa_number, s.allocation_id, a.allocation_number, a.dv_id,
                       NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int AS own_jev, NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int AS transfer_jev
                  FROM {$this->t} s JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id WHERE s.swa_id = " . (int) $id, 'DB');
            if (!$rec) {
                return ['success' => false, 'message' => 'Record not found.'];
            }
            $rec  = $rec[0];
            $aid  = (int) $rec['allocation_id'];
            $appr = "('APPROVED', 'POSTED')";
            $rows = [];
            // 1) Disbursement Vouchers of the RFA — recognised when RELEASED (paid) or when the DV's JEV is approved
            $dvs = App\ExecuteRows("SELECT dv.dv_id, dv.dv_no, dv.dv_date::text AS d, dv.gross_amount, dv.particulars, ds.name AS dv_status,
                       (SELECT j.jev_no FROM fims.journal_entry_vouchers j WHERE j.dv_id = dv.dv_id ORDER BY j.jev_id LIMIT 1) AS jev_no,
                       (SELECT js.name FROM fims.journal_entry_vouchers j JOIN fims.settings_status js ON js.id = j.status_id WHERE j.dv_id = dv.dv_id ORDER BY j.jev_id LIMIT 1) AS jev_status
                  FROM fims.disbursement_vouchers dv LEFT JOIN fims.settings_status ds ON ds.id = dv.status_id
                 WHERE (dv.dv_id = " . (int) ($rec['dv_id'] ?: 0) . " OR dv.rfa_allocation_ids @> ARRAY[{$aid}]) ORDER BY dv.dv_date, dv.dv_id", 'DB') ?: [];
            foreach ($dvs as $d) {
                $ok = strtoupper((string) $d['dv_status']) === 'RELEASED' || in_array(strtoupper((string) $d['jev_status']), ['APPROVED', 'POSTED'], true);
                if ($ok) {
                    $rows[] = ['date' => $d['d'], 'jev_no' => $d['jev_no'] ?: ('DV ' . $d['dv_no']), 'jev_status' => $d['jev_status'] ?: $d['dv_status'], 'billed' => (float) $d['gross_amount'], 'particulars' => (string) $d['particulars']];
                }
            }
            // 2) approved JEVs that reference the project (not its recording / transfer JEV, not a DV's JEV)
            $skip = array_filter([(int) $rec['own_jev'], (int) $rec['transfer_jev']]);
            $jevs = App\ExecuteRows("SELECT j.jev_no, j.jev_date::text AS d, j.total_debit, j.particulars, js.name AS jev_status
                  FROM fims.journal_entry_vouchers j JOIN fims.settings_status js ON js.id = j.status_id
                 WHERE j.dv_id IS NULL AND js.name IN {$appr} AND j.doc_ref_no IN (" . $this->q($rec['swa_number']) . ', ' . $this->q($rec['allocation_number']) . ')'
                . ($skip ? ' AND j.jev_id NOT IN (' . implode(',', array_map('intval', $skip)) . ')' : '') . ' ORDER BY j.jev_date, j.jev_id', 'DB') ?: [];
            foreach ($jevs as $j) {
                $rows[] = ['date' => $j['d'], 'jev_no' => $j['jev_no'], 'jev_status' => $j['jev_status'], 'billed' => (float) $j['total_debit'], 'particulars' => (string) $j['particulars']];
            }
            usort($rows, fn ($x, $y) => strcmp((string) $x['date'], (string) $y['date']));
            $ord = ['First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth'];
            $run = 0.0;
            foreach ($rows as $i => &$r) {
                $run += $r['billed'];
                $r['running_total'] = round($run, 2);
                $r['billed']        = round($r['billed'], 2);
                $r['label']         = ($ord[$i] ?? (($i + 1) . 'th')) . ' Billing';
            }
            unset($r);

            return ['success' => true, 'data' => ['entries' => $rows, 'billed' => round($run, 2)]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ─────────────────────── Investment Property page ─────────────────────── */

    /** The tabs of the Investment Property page: 1-05-01-010 Investment Property - Land, 1-05-01-020 Investment Property - Buildings (also targets of Transfer to Fixed Assets). */
    public const IP_ACCOUNTS = ['1-05-01-010', '1-05-01-020'];

    public function ipCategories(): array
    {
        return $this->transferTabs(self::IP_ACCOUNTS);
    }

    /** The projects transferred to the Investment Property accounts (approved transfers only), with the same register / depreciation columns as Fixed Assets. */
    public function investmentProperty(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = ''): array
    {
        $r = $this->transferList(self::IP_ACCOUNTS, $page, $limit, $search, $account, $bookId, $rcId);

        return empty($r['success']) ? $r : $this->depreciate($r);
    }

    public function ipFilterOptions(): array
    {
        return $this->transferFilters(self::IP_ACCOUNTS);
    }

    public function faFilterOptions(): array
    {
        return $this->transferFilters(array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS));
    }

    /** Property and Equipment for Distribution page: the projects transferred to those accounts — same columns and filters as the Merchandise Inventory page. */
    public function propertyDistribution(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = ''): array
    {
        return $this->transferList(self::PED_ACCOUNTS, $page, $limit, $search, $account, $bookId, $rcId);
    }

    /** Join of the transferred projects: the record's transfer JEV (transfer_line) gives the book. */
    private function miJoin(): string
    {
        return "JOIN fims.journal_entry_vouchers tj ON tj.jev_id = NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int
                LEFT JOIN fims.books bk ON bk.book_id = tj.book_id";
    }

    /**
     * Merchandise Inventory page: the projects that were TRANSFERRED (transfer_line set) to Completed Development for Sale — Land / Building (the record's
     * category is now that account). One row per project: book (of the transfer JEV), office, project code / name (read live), Area / Units, Total Amount (the
     * amount that was transferred) and Cost Per Sqm / Unit (total amount / area; empty when there is no area).
     * $account = a tab (1-04-01-010-01 / -02), $bookId / $rcId = the filters.
     */
    public function merchandiseInventory(int $page = 1, int $limit = 10, string $search = '', string $account = '', string $bookId = '', string $rcId = ''): array
    {
        $r = $this->transferList(self::MI_ACCOUNTS, $page, $limit, $search, $account, $bookId, $rcId);
        if (empty($r['success']) || empty($r['data'])) {
            return $r;
        }
        // Area / Units and Total Amount of the list = what is LEFT of the project: its disposable area / project cost minus what the recorded awards (the Ledger Card's dispositions) took; the Cost Per Sqm / Unit stays the project's
        $disp = $this->miDispositions(array_map('intval', array_column($r['data'], 'swa_id')));
        $reg  = $this->withSalesRegister(array_column($r['data'], 'swa_id'));
        $r['data'] = array_map(function ($x) use ($disp, $reg) {
            $x['has_sales_register'] = isset($reg[(int) $x['swa_id']]);   // its Project Code can no longer be edited
            $area = (float) ($x['total_land_area'] ?? 0);
            $amt  = (float) ($x['total_amount'] ?? 0);
            $x['original_area']   = $x['total_land_area'] ?? null;
            $x['original_amount'] = $x['total_amount'] ?? null;
            foreach ($disp[(int) $x['swa_id']] ?? [] as $d) {   // an award takes from the project, a cancellation gives it back
                $area -= (int) $d['sign'] * (float) $d['area'];
                $amt  -= (int) $d['sign'] * (float) $d['cost'];
            }
            if (isset($disp[(int) $x['swa_id']])) {
                $x['total_land_area'] = round($area, 2);
                $x['total_amount']    = round($amt, 2);
            }

            return $x;
        }, $r['data']);

        return $r;
    }

    /** The ids (of those given) of the Merchandise Inventory records that already have a Sales Register — at least one batch of awards recorded for them (its JEV approved or not). */
    private function withSalesRegister(array $swaIds): array
    {
        $swaIds = array_values(array_filter(array_unique(array_map('intval', $swaIds))));
        if (!$swaIds) {
            return [];
        }
        try {
            $out = [];
            foreach (App\ExecuteRows('SELECT DISTINCT swa_id FROM fims.merchandise_inventory WHERE swa_id IN (' . implode(',', $swaIds) . ')', 'DB') ?: [] as $r) {
                $out[(int) $r['swa_id']] = true;
            }

            return $out;
        } catch (\Throwable $e) {
            App\LogError('InfraIarService::withSalesRegister ' . $e->getMessage());

            return [];
        }
    }

    /** The area of a Merchandise Inventory project left after its approved Sales Register dispositions (the Area / Units of the list). */
    public function miBalanceArea(int $swaId, $original)
    {
        if ($original === null || $original === '') {
            return $original;
        }
        $area = (float) $original;
        foreach ($this->miDispositions([$swaId])[$swaId] ?? [] as $d) {
            $area -= (int) $d['sign'] * (float) $d['area'];
        }

        return round($area, 2);
    }

    /** The dispositions of Merchandise Inventory records: the awards recorded to the Sales Register (fims.merchandise_inventory, SR-AWARDED) — swa_id => [{ jev_no, jev_date, accounts, area, cost }], oldest first. Only batches whose JEV is APPROVED / POSTED count. */
    private function miDispositions(array $swaIds): array
    {
        $swaIds = array_values(array_filter(array_unique($swaIds)));
        if (!$swaIds) {
            return [];
        }
        try {
            $rows = App\ExecuteRows(
                "SELECT m.swa_id, m.total_no_accounts AS accounts, m.total_area AS area, m.total_selling_price AS cost, (CASE WHEN m.type_of_merchandise = 'SR-CANCELLATION' THEN -1 ELSE 1 END) AS sign, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date
                   FROM fims.merchandise_inventory m JOIN fims.journal_entry_vouchers j ON j.jev_id = m.jev_id
                  WHERE m.type_of_merchandise IN ('SR-AWARDED', 'SR-CANCELLATION') AND m.swa_id IN (" . implode(',', $swaIds) . ') AND ' . $this->approvedJevSql('j') . '
                  ORDER BY j.jev_date, m.merchandise_inventory_id',
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            App\LogError('InfraIarService::miDispositions ' . $e->getMessage());

            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['swa_id']][] = $r;
        }

        return $out;
    }

    /**
     * The LEDGER CARD of a Merchandise Inventory record (Completed Development for Sale - Land / Building), like the old Ledger Card: the first line is the project as transferred (reference = its
     * transfer JEV; Disposable Area / Unit, Project Cost), then one line per DISPOSITION — a batch of awards recorded to the Sales Register (reference = its JEV; # = accounts, Area / Unit, Cost =
     * the total selling price credited to the inventory account) — each reducing the Balance (Area / Unit, Cost); Cost per Sq. M. = the project's cost ÷ its area. GET /infra-iar/ledger-card?id=
     */
    public function ledgerCard(int $id): array
    {
        try {
            $f = $this->fetchById($id);
            if (empty($f['success']) || !in_array(trim(explode(' - ', (string) ($f['data']['category'] ?? ''), 2)[0]), self::MI_ACCOUNTS, true) || empty($f['data']['transfer_approved'])) {
                return ['success' => false, 'message' => 'The project is not in the Merchandise Inventory.'];
            }
            $r     = $f['data'];
            foreach ($this->transferList(self::MI_ACCOUNTS, 1, 5, (string) $r['swa_number'], '', '', '')['data'] ?? [] as $x) {   // the project as transferred (area and amount are computed by the list, not by the record)
                if ((int) $x['swa_id'] === $id) {
                    $r = $x;
                    break;
                }
            }
            $area  = (float) ($r['total_land_area'] ?? 0);
            $cost  = (float) ($r['total_amount'] ?? 0);
            $unit  = $area > 0 ? $cost / $area : 0.0;
            $rows  = [['reference' => $r['transfer_jev_no'] ?? null, 'date' => $r['transfer_date'] ?? null, 'units' => 1, 'disposable_area' => $area, 'project_cost' => $cost,
                       'disposition_units' => null, 'disposition_area' => null, 'disposition_cost' => null, 'balance_area' => $area, 'balance_cost' => $cost, 'cost_per_sqm' => round($unit, 2)]];
            $bArea = $area;
            $bCost = $cost;
            $dUnits = 0;
            $dArea  = 0.0;
            $dCost  = 0.0;
            foreach ($this->miDispositions([$id])[$id] ?? [] as $d) {
                $sg = (int) $d['sign'];   // 1 = an award (taken from the balance), -1 = a cancellation (added back to it: shown in parentheses)
                $bArea -= $sg * (float) $d['area'];
                $bCost -= $sg * (float) $d['cost'];
                $dUnits += $sg * (int) $d['accounts'];
                $dArea  += $sg * (float) $d['area'];
                $dCost  += $sg * (float) $d['cost'];
                $rows[] = ['reference' => $d['jev_no'], 'date' => $d['jev_date'], 'units' => null, 'disposable_area' => null, 'project_cost' => null, 'cancellation' => $sg < 0,
                           'disposition_units' => (int) $d['accounts'], 'disposition_area' => (float) $d['area'], 'disposition_cost' => (float) $d['cost'],
                           'balance_area' => round($bArea, 2), 'balance_cost' => round($bCost, 2), 'cost_per_sqm' => round($unit, 2)];
            }

            return ['success' => true, 'data' => $rows, 'totals' => [
                'units' => 1, 'disposable_area' => $area, 'project_cost' => $cost, 'disposition_units' => $dUnits, 'disposition_area' => round($dArea, 2), 'disposition_cost' => round($dCost, 2),
                'balance_area' => round($bArea, 2), 'balance_cost' => round($bCost, 2),
            ], 'meta' => ['swa_id' => $id, 'swa_number' => $r['swa_number'], 'project_name' => $r['project_name'], 'project_code' => $r['reference_number'] ?? null, 'category' => $r['category']]];
        } catch (\Throwable $e) {
            App\LogError('InfraIarService::ledgerCard ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Ledger Card.'];
        }
    }

    private function transferList(array $accounts, int $page, int $limit, string $search, string $account, string $bookId, string $rcId): array
    {
        try {
            $codes = in_array($account, $accounts, true) ? [$account] : $accounts;
            $cat   = implode(' OR ', array_map(fn ($c) => 's.category LIKE ' . $this->q($c . ' - %'), $codes));
            $where = "s.transfer_line IS NOT NULL AND ({$cat}) AND " . $this->approvedJevSql('tj');
            if (ctype_digit(trim($bookId))) {
                $where .= ' AND tj.book_id = ' . (int) $bookId;
            }
            if (trim($rcId) !== '') {
                $where .= " AND COALESCE(a.requesting_rc_id, s.donation_details ->> 'rc_id') = " . $this->q(trim($rcId));
            }
            if ($search !== '') {
                $s      = $this->q('%' . $search . '%');
                $where .= " AND ({$this->searchWhere($s)} OR bk.name ILIKE {$s} OR tj.jev_no ILIKE {$s})";
            }
            $limit  = max(1, $limit);
            $page   = max(1, $page);
            $offset = ($page - 1) * $limit;
            $join   = $this->miJoin();
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) {$this->from()} {$join} WHERE {$where}", 'DB');
            $rows   = App\ExecuteRows('SELECT ' . self::COLS . ", bk.name AS book_name {$this->from()} {$join} WHERE {$where} ORDER BY s.swa_id DESC LIMIT {$limit} OFFSET {$offset}", 'DB') ?: [];
            $data   = array_map(function ($r) {
                $r      = $this->shape($r);
                $amount = round((float) ($r['transfer_amount'] ?? 0), 2);
                $area   = $r['total_land_area'] !== null && $r['total_land_area'] !== '' ? (float) $r['total_land_area'] : 0.0;
                $r['total_amount']  = $amount;
                // a NEW ASSET ACQUISITION: the project was added to the account (its transfer JEV date) in the current year
                $r['acquisition_year'] = !empty($r['transfer_date']) ? (int) substr((string) $r['transfer_date'], 0, 4) : null;
                $r['new_acquisition']  = $r['acquisition_year'] !== null && $r['acquisition_year'] === (int) date('Y');
                $r['cost_per_unit'] = $area > 0 ? round($amount / $area, 2) : null;

                return $r;
            }, $this->live($rows));

            return [
                'success'    => true,
                'data'       => $data,
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The Merchandise Inventory page's two filter dropdowns, from the transferred projects: { books: [{value, label}], regions: [{value, label}] }. */
    public function miFilterOptions(): array { return $this->transferFilters(self::MI_ACCOUNTS); }

    /** Same for the Property and Equipment for Distribution page. */
    public function pedFilterOptions(): array { return $this->transferFilters(self::PED_ACCOUNTS); }

    private function transferFilters(array $accounts): array
    {
        try {
            $cat = '(' . implode(' OR ', array_map(fn ($c) => 's.category LIKE ' . $this->q($c . ' - %'), $accounts)) . ')';
            $from = "FROM {$this->t} s LEFT JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id {$this->miJoin()}";
            $books = App\ExecuteRows(
                "SELECT DISTINCT tj.book_id::text AS value, bk.name AS label {$from} WHERE s.transfer_line IS NOT NULL AND {$cat} AND {$this->approvedJevSql('tj')} AND tj.book_id IS NOT NULL AND COALESCE(bk.name, '') <> '' ORDER BY label",
                'DB'
            ) ?: [];
            $regions = App\ExecuteRows(
                "SELECT DISTINCT COALESCE(a.requesting_rc_id, s.donation_details ->> 'rc_id') AS value, COALESCE(rc.rc_name, a.requesting_rc_id, s.donation_details ->> 'rc_id') AS label {$from} LEFT JOIN fims.responsibility_code rc ON rc.rc_id = COALESCE(a.requesting_rc_id, s.donation_details ->> 'rc_id')
                  WHERE s.transfer_line IS NOT NULL AND {$cat} AND {$this->approvedJevSql('tj')} AND COALESCE(a.requesting_rc_id, s.donation_details ->> 'rc_id', '') <> '' ORDER BY label",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => ['books' => $books, 'regions' => $regions]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The Work in Process page's two filter dropdowns, from the records it lists: { books: [{value: book_id, label}], regions: [{value: rc_id, label}] }. */
    public function wipFilterOptions(): array { return $this->jevFilters([self::WIP_ACCOUNT]); }

    /** The Construction in Progress page's Book / Region dropdowns. */
    public function cipFilterOptions(): array { return $this->jevFilters(self::CIP_BASES); }

    private function jevFilters(array $bases): array
    {
        try {
            $acct = implode(' OR ', array_map(fn ($b) => 'l.account_code = ' . $this->q($b) . ' OR l.account_code LIKE ' . $this->q($b . '-%'), $bases));
            $from = "FROM {$this->t} s JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id
                     JOIN fims.journal_entry_vouchers j ON j.jev_id = NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int
                    WHERE EXISTS (SELECT 1 FROM fims.journal_entry_voucher_lines l WHERE l.jev_id = j.jev_id AND ({$acct}))";
            $books = App\ExecuteRows(
                "SELECT DISTINCT x.value, x.label FROM (SELECT j.book_id::text AS value, (SELECT bk.name FROM fims.books bk WHERE bk.book_id = j.book_id) AS label {$from}) x
                  WHERE x.value IS NOT NULL AND COALESCE(x.label, '') <> '' ORDER BY x.label",
                'DB'
            ) ?: [];
            $regions = App\ExecuteRows(
                "SELECT DISTINCT x.value, x.label FROM (SELECT a.requesting_rc_id AS value, COALESCE((SELECT rc.rc_name FROM fims.responsibility_code rc WHERE rc.rc_id = a.requesting_rc_id), a.requesting_rc_id) AS label {$from}) x
                  WHERE COALESCE(x.value, '') <> '' ORDER BY x.label",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => ['books' => $books, 'regions' => $regions]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The tabs of the Work in Process page: the WIP sub-ledgers (1-04-03-020-01 … -05) — [{ account_code, account_title }], by code. */
    public function wipCategories(): array
    {
        try {
            $codes = array_values(array_filter(\PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['WIP'], fn ($c) => $c !== self::WIP_ACCOUNT));
            $in    = implode(',', array_map(fn ($c) => $this->q($c), $codes));
            $rows  = App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in}) ORDER BY account_code", 'DB') ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The values of the list's two filter dropdowns, from the records that exist: { offices: [{value: rc_id, label}], contractors: [{value: vendor_id, label}] }. */
    public function filterOptions(): array
    {
        try {
            $from = "FROM {$this->t} s JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id";
            $offices = App\ExecuteRows(
                "SELECT DISTINCT a.requesting_rc_id AS value, COALESCE(rc.rc_name, a.requesting_rc_id) AS label
                 {$from} LEFT JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
                 WHERE COALESCE(a.requesting_rc_id, '') <> ''" . $this->scopeSql() . ' ORDER BY label',
                'DB'
            ) ?: [];
            $contractors = App\ExecuteRows(
                "SELECT DISTINCT v.vendor_id::text AS value, v.vendor_name AS label
                 {$from} JOIN fims.vendors v ON v.vendor_id = a.vendor_id
                 WHERE COALESCE(v.vendor_name, '') <> ''" . $this->scopeSql() . ' ORDER BY label',
                'DB'
            ) ?: [];

            // the offices of the donated assets (their own list's filter): the Accounting Department's — a Regional / District office has no donated assets
            $donated = $this->can('donated') ? (App\ExecuteRows(
                "SELECT DISTINCT rc.rc_id AS value, rc.rc_name AS label FROM {$this->t} s JOIN fims.responsibility_code rc ON rc.rc_id = s.donation_details ->> 'rc_id'
                  WHERE s.donation_details IS NOT NULL ORDER BY label",
                'DB'
            ) ?: []) : [];

            return ['success' => true, 'data' => ['offices' => $offices, 'contractors' => $contractors, 'donated_offices' => $donated]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Upload MOA/Transfer (Infrastructure tab → Actions): the record's PROJECT REFERENCE (`reference_number`, shown as "Project Reference" — the reference for the merchandise inventory pages later)
     * and the MOA / transfer documents (a link, or a file already uploaded to the storage — like the documents of a donation). GET /infra-iar/moa?id= → { swa_number, project_name, reference_number, file_attachments }.
     */
    public function moaRead(int $id): array
    {
        if ($d = $this->deny('read', $id)) {
            return $d;
        }
        try {
            $r = App\ExecuteRow("SELECT swa_number, reference_number, moa_node_id::text AS node FROM {$this->t} WHERE donation_details IS NULL AND swa_id = " . (int) $id, 'DB');
            if (!$r) {
                return ['success' => false, 'message' => 'Infrastructure record not found.'];
            }
            $f = $this->fetchById($id);

            return ['success' => true, 'data' => [
                'swa_id' => $id, 'swa_number' => $r['swa_number'], 'project_name' => $f['data']['project_name'] ?? null, 'reference_number' => $r['reference_number'],
                'file_attachments' => (new \PHPMaker2024\FIMS\Service\FileUploadServices())->attachmentsFor($r['node'] ?: null),
            ]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::moaRead ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the MOA / transfer.'];
        }
    }

    /**
     * The MOA / transfer of a project was uploaded: the Accounting Officer(s) (user level "Accounting Officer") are notified; a click goes to the project's Work-In-Process or Construction in Progress page
     * (its category tab, the For Transfer card, the project searched and highlighted, its transfer window opened). Sent once per project and person (event_key); never to the uploader; never throws. Returns how many people were notified.
     */
    private function notifyMoaUploaded(int $id, string $ref): int
    {
        try {
            $f = $this->fetchById($id);
            if (empty($f['success'])) {
                return 0;
            }
            $r    = $f['data'];
            $code = trim(explode(' - ', (string) ($r['category'] ?? ''), 2)[0]);
            if ($code === '') {   // no pro-forma submitted yet: the account of the first account entry
                $code = (string) (($r['entries'][0]['account_code'] ?? '') ?: ($r['line_transaction'][0]['lines'][0]['account_code'] ?? ''));
            }
            $wip = str_starts_with($code, self::WIP_ACCOUNT);
            $cip = str_starts_with($code, '1-06-99');
            if (!$wip && !$cip) {
                return 0;
            }
            $path = ($wip ? 'WorkInProcessPage' : 'ConstructionInProgressPage') . '?tab=' . rawurlencode($code) . '&status=transfer&open=transfer&q=' . rawurlencode((string) $r['swa_number']);
            try {
                $link = (string) App\GetUrl($path);
            } catch (\Throwable $e) {
                $link = $path;
            }
            $link = '/' . ltrim($link, '/');
            $name = trim((string) ($r['project_name'] ?? '')) !== '' ? $r['project_name'] : $r['swa_number'];
            $subject = 'MOA/Transfer uploaded';
            $body    = "{$name} ({$r['swa_number']}) — Project Reference {$ref}: the MOA/Transfer was uploaded. The project can now be transferred in " . ($wip ? 'Work-In-Process' : 'Construction in Progress') . '.';

            $users = App\ExecuteRows(
                "SELECT DISTINCT u.user_id FROM uac.users u
                  WHERE COALESCE(u.is_active, TRUE)
                    AND EXISTS (SELECT 1 FROM regexp_split_to_table(COALESCE(u.user_level_id, ''), ',') AS part(id)
                                JOIN uac.user_levels ul ON part.id ~ '^\\s*-?\\d+\\s*\$' AND ul.user_level_id = TRIM(part.id)::int
                                WHERE LOWER(TRIM(ul.name)) = 'accounting officer')",
                'DB'
            ) ?: [];
            $skip  = (int) App\CurrentUserID();
            $count = 0;
            foreach ($users as $u) {
                $uid = (int) $u['user_id'];
                if ($uid <= 0 || $uid === $skip) {
                    continue;
                }
                if (NotificationService::toUser($uid, $subject, $body, $link, ['sender_id' => $skip > 0 ? $skip : null, 'event_key' => "moa_uploaded:{$id}:{$uid}"]) !== null) {
                    ++$count;
                }
            }

            return $count;
        } catch (\Throwable $e) {
            App\LogError("InfraIarService: could not notify the MOA upload of record #{$id} — " . $e->getMessage());

            return 0;
        }
    }
    /** A Project Reference identifies ONE project. Returns "Already existed" when another record already has $ref (case-insensitive), else null. */
    private function referenceClash(string $ref, int $exceptId): ?string
    {
        $r = App\ExecuteRow("SELECT swa_id FROM {$this->t} WHERE swa_id <> " . (int) $exceptId . ' AND LOWER(TRIM(reference_number)) = LOWER(' . $this->q($ref) . ') LIMIT 1', 'DB');
        if (!$r) {
            return null;
        }

        return 'Already existed';
    }

    /** POST /infra-iar/reference-save?id= { reference_number } — edits the Project Reference (= the Project Code shown on the lifecycle pages) of a record: Merchandise Inventory → Edit, and the transfer window. */
    public function referenceSave(int $id, string $ref): array
    {
        if ($d = $this->deny('edit', $id)) {
            return $d;
        }
        try {
            $ref = trim($ref);
            if ($ref === '' || mb_strlen($ref) > 100) {
                return ['success' => false, 'message' => 'Enter the Project Code (up to 100 characters).'];
            }
            if (!App\ExecuteRow("SELECT swa_id FROM {$this->t} WHERE donation_details IS NULL AND swa_id = " . (int) $id, 'DB')) {
                return ['success' => false, 'message' => 'Infrastructure record not found.'];
            }
            if ($this->withSalesRegister([$id])) {
                return ['success' => false, 'message' => 'The project already has a Sales Register: its Project Code can no longer be changed.', 'httpCode' => 409];
            }
            if ($clash = $this->referenceClash($ref, $id)) {
                return ['success' => false, 'message' => $clash, 'httpCode' => 409];
            }
            App\Execute("UPDATE {$this->t} SET reference_number = " . $this->q($ref) . ' WHERE swa_id = ' . (int) $id, 'DB');

            return ['success' => true, 'message' => 'Project Code ' . $ref . ' saved.', 'data' => ['reference_number' => $ref]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::referenceSave ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the Project Code.'];
        }
    }

    /** POST /infra-iar/moa-save?id= { reference_number, file_data[{document_name, link}] } — saves the Project Reference and adds the documents to the record's MOA batch. */
    public function moaSave(int $id, array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('edit', $id)) {
            return $d;
        }
        try {
            $cur = App\ExecuteRow("SELECT moa_node_id::text AS node FROM {$this->t} WHERE donation_details IS NULL AND swa_id = " . (int) $id, 'DB');
            if (!$cur) {
                return ['success' => false, 'message' => 'Infrastructure record not found.'];
            }
            $ref = trim((string) ($body['reference_number'] ?? ''));
            if ($ref === '' || mb_strlen($ref) > 100) {
                return ['success' => false, 'message' => 'Enter the Reference Number (up to 100 characters).'];
            }
            if ($clash = $this->referenceClash($ref, $id)) {
                return ['success' => false, 'message' => $clash, 'httpCode' => 409];
            }
            $files = array_values(array_filter(is_array($body['file_data'] ?? null) ? $body['file_data'] : [], 'is_array'));
            if (count($files) > 50) {
                return ['success' => false, 'message' => 'Send up to 50 documents.'];
            }
            foreach ($files as $i => $fl) {
                $name = trim((string) ($fl['document_name'] ?? ''));
                $link = trim((string) ($fl['link'] ?? ''));
                if ($name === '' || mb_strlen($name) > 225 || $link === '') {
                    return ['success' => false, 'message' => 'Document ' . ($i + 1) . ': a name (up to 225 characters) and a link are required.'];
                }
            }
            $node = strtolower(trim((string) ($cur['node'] ?? '')));
            $new  = !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $node);
            $first = $new;   // the first upload of this project's MOA
            if ($new && !$files) {
                return ['success' => false, 'message' => 'Upload the MOA / transfer document (a picture or a link).'];
            }
            $by = $userId ? (int) $userId : 'NULL';
            App\Execute('BEGIN', 'DB');
            try {
                if ($new) {
                    $node = (string) App\ExecuteScalar('SELECT gen_random_uuid()::TEXT', 'DB');
                }
                foreach ($files as $fl) {
                    $row = App\ExecuteRow(
                        'INSERT INTO fims.ip_filemeta (document_name, link, created_by) VALUES (' . $this->q(trim((string) $fl['document_name'])) . ', ' . $this->q(trim((string) $fl['link'])) . ", {$by}) RETURNING id, node_id",
                        'DB'
                    );
                    if (empty($row['node_id'])) {
                        throw new \RuntimeException('Failed to save a document.');
                    }
                    App\Execute('INSERT INTO fims.file_attachments (multiple_node_id, file_node_id, created_by) VALUES (' . $this->q($node) . '::uuid, ' . $this->q(trim((string) $row['node_id'])) . "::uuid, {$by})", 'DB');
                }
                App\Execute("UPDATE {$this->t} SET reference_number = " . $this->q($ref) . ($new ? ', moa_node_id = ' . $this->q($node) . '::uuid' : '') . ' WHERE swa_id = ' . (int) $id, 'DB');
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            if ($first) {
                $this->notifyMoaUploaded((int) $id, $ref);   // the Accounting Officer(s) are told
            }

            return ['success' => true, 'message' => 'Project Reference ' . $ref . ' saved.', 'data' => ['reference_number' => $ref]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::moaSave ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the MOA / transfer.'];
        }
    }
    /**
     * The cards of the Infrastructure tab (IAR module), by PHYSICAL accomplishment (the work items' % added up), like Construction in Progress:
     *   a project is in exactly ONE card (see bucketOf()): completed = transferred (approved) or at 100% · for_transfer = at 90% or more with no transfer yet · ongoing = the others.
     */
    private function infraBucket(array $r): array
    {
        $b = $this->bucketOf($r, true, false);   // the Infrastructure tab: the MOA is what the For Transfer card asks for, so it is not required here

        return ['ongoing' => $b === 'ongoing', 'transfer' => $b === 'transfer', 'completed' => $b === 'completed'];
    }

    /**
     * The ONE card a project belongs to — a project is in exactly one of ongoing / transfer / completed, never two (Infrastructure tab, Work in Process, Construction in Progress):
     *   completed — its transfer is approved (it has moved);
     *   transfer  — its SWA percentage (the physical accomplishment, the work items' % added up) is 90% or more [and, when $needMoa, its MOA is uploaded]: it STAYS here
     *               while its transfer JEV waits for approval (submitted, not approved yet) and moves to Completed only once that JEV is approved;
     *   completed — otherwise, at 100% (the physical accomplishment; on Work in Process the payments);
     *   ongoing   — all the others.
     * $physical = the percentage that counts for 100%: the physical accomplishment (true) or the payments (false, Work in Process).
     */
    private function bucketOf(array $r, bool $physical, bool $needMoa): string
    {
        if (!empty($r['transfer_approved'])) {
            return 'completed';
        }
        $swa = (float) ($r['accomplishment'] ?? 0);
        if ($swa >= self::TRANSFER_MIN_PCT && (!$needMoa || $this->hasMoa($r))) {   // a submitted transfer (JEV not approved yet) stays under For Transfer
            return 'transfer';
        }
        $pct = $physical ? $swa : (float) ($r['percent_completion'] ?? 0);

        return $pct >= 100.0 ? 'completed' : 'ongoing';
    }

    /** GET /infra-iar/summary — the counts of the three cards: { ongoing, for_transfer, completed }. */
    public function infraSummary(): array
    {
        try {
            $rows = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE s.donation_details IS NULL" . $this->scopeSql(), 'DB') ?: [];
            $n    = ['ongoing' => 0, 'for_transfer' => 0, 'completed' => 0, 'pending_jev' => 0];
            foreach ($this->live($rows) as $r) {
                $r = $this->shape($r);
                $n['pending_jev'] += $r['pending_jev'] ? 1 : 0;
                if ($this->seesPendingSeparately() && $r['pending_jev']) {
                    continue;   // the Accounting Department sees a project under On Going / For Transfer / Completed only once its JEV is posted; until then it is under Pending JEV Posting
                }
                $b = $this->infraBucket($r);
                $n['ongoing']      += $b['ongoing'] ? 1 : 0;
                $n['for_transfer'] += $b['transfer'] ? 1 : 0;
                $n['completed']    += $b['completed'] ? 1 : 0;
            }

            return ['success' => true, 'data' => $n];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** Paginated list: one row per infrastructure IAR. $status = a card: ongoing | transfer | completed (filtered, and paged, here — the % comes from the work items). */
    public function fetchAlls(int $page = 1, int $limit = 10, string $search = '', string $rcId = '', string $vendorId = '', string $status = ''): array
    {
        try {
            $where = 's.donation_details IS NULL' . $this->scopeSql();   // donated assets have their own list (donatedList); a Regional / District user sees their own offices' projects only
            if ($search !== '') {
                $s      = $this->q('%' . $search . '%');
                $where .= ' AND ' . $this->searchWhere($s);
            }
            if (trim($rcId) !== '') {            // filter: Regional Office/District Office (the RFA's requesting office)
                $where .= ' AND a.requesting_rc_id = ' . $this->q(trim($rcId));
            }
            if (ctype_digit(trim($vendorId))) {  // filter: Contractor (the RFA's vendor)
                $where .= ' AND a.vendor_id = ' . (int) $vendorId;
            }
            $limit  = max(1, $limit);
            $page   = max(1, $page);
            $offset = ($page - 1) * $limit;
            $cardOk = in_array($status, ['ongoing', 'transfer', 'completed', 'pending_jev'], true);
            if ($cardOk) {   // a card: filter by the physical accomplishment (or the unposted JEVs), then page
                $all  = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE {$where} ORDER BY s.swa_id DESC", 'DB') ?: [];
                $all  = array_values(array_filter(array_map(fn($r) => $this->shape($r), $this->live($all)), function ($r) use ($status) {
                    if ($status === 'pending_jev') {
                        return $r['pending_jev'];
                    }

                    // the Accounting Department: a project with an unposted JEV is under Pending JEV Posting only
                    return !($this->seesPendingSeparately() && $r['pending_jev']) && $this->infraBucket($r)[$status];
                }));
                $cnt  = count($all);

                return [
                    'success'    => true,
                    'data'       => array_slice($all, $offset, $limit),
                    'pagination' => ['total' => $cnt, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($cnt / $limit))],
                ];
            }
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->t} s LEFT JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id {$this->projectBlockSql()} WHERE {$where}", 'DB');
            $rows   = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE {$where} ORDER BY s.swa_id DESC LIMIT {$limit} OFFSET {$offset}", 'DB') ?: [];

            return [
                'success'    => true,
                'data'       => array_map(fn($r) => $this->shape($r), $this->live($rows)),
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function fetchById(int $id): array
    {
        try {
            $rows = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE s.swa_id = " . (int) $id . $this->scopeSql(), 'DB');

            return $rows ? ['success' => true, 'data' => $this->shape($this->live($rows)[0])] : ['success' => false, 'message' => 'Infrastructure IAR not found.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ─────────────────────────── write ─────────────────────────── */

    public function create(array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('add')) {
            return $d;
        }
        try {
            [$d, $err] = $this->clean($body, true);
            if ($err) {
                return ['success' => false, 'message' => $err];
            }
            $aid = $d['allocation_id'];

            // the RFA must still be recordable: approved Infrastructure, no PO, no active DV, not recorded yet
            $rfa = null;
            foreach ($this->rfaSource(null, '', 0) as $r) {
                if ((int) $r['allocation_id'] === $aid) {
                    $rfa = $r;
                    break;
                }
            }
            if (!$rfa) {
                if ($ex = App\ExecuteRows("SELECT swa_number FROM {$this->t} WHERE allocation_id = {$aid}", 'DB')) {
                    return ['success' => false, 'message' => "This RFA already has an infrastructure record ({$ex[0]['swa_number']})."];
                }
                $dv = App\ExecuteRows("SELECT dv.dv_no FROM fims.budget_allocation a JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id WHERE a.allocation_id = {$aid} AND {$this->po->activeDvSql()} LIMIT 1", 'DB');
                if ($dv) {
                    return ['success' => false, 'message' => 'A Disbursement Voucher (' . ($dv[0]['dv_no'] ?: 'DV') . ') was already processed for this RFA, so an infrastructure record can no longer be added to it.'];
                }

                return ['success' => false, 'message' => 'The RFA was not found among the approved Infrastructure RFAs without a PO. Please select an RFA from the list.'];
            }

            $totalCents = 0;
            foreach ($d['entries'] as $en) {
                $totalCents += (int) round((float) $en['amount'] * 100);
            }
            $itemCents = $this->itemsCents($d['items']);
            if ($itemCents > $totalCents) {
                return ['success' => false, 'message' => 'The total cost of the Statement of Work Accomplishments (' . number_format($itemCents / 100, 2) . ') may not exceed the total of the Account Entries (' . number_format($totalCents / 100, 2) . ').'];
            }
            if ($totalCents > (int) round($rfa['rfa_amount'] * 100)) {
                return ['success' => false, 'message' => 'The account entries total ' . number_format($totalCents / 100, 2) . ', which exceeds the RFA amount (' . number_format($rfa['rfa_amount'], 2) . ').'];
            }
            $d['swa_number'] = $this->nextSwaNumber();   // generated: SWA-YYYY-MM-0001 (the swa_number column holds the SWA number)

            $by = $userId ? (int) $userId : 'NULL';
            App\Execute(
                "INSERT INTO {$this->t} (swa_number, allocation_id,
                                         contract, date_started, completion_date_revised, contract_duration, total_land_area, tct_number, line_transaction, created_by)
                 VALUES (" . implode(', ', [
                    $this->q($d['swa_number']), $aid,
                    $this->sqlOrNull($d['contract']), $this->sqlOrNull($d['date_started']), $this->sqlOrNull($d['completion_date_revised']),
                    $this->sqlOrNull($d['contract_duration']), $d['total_land_area'] === null ? 'NULL' : $d['total_land_area'], $this->sqlOrNull($d['tct_number']),$this->jsonSql([['items' => $d['items'], 'lines' => $d['entries'], 'jev_id' => null, 'jev_no' => null]]), $by,
                ]) . ')',
                'DB'
            );

            $this->notifyAccounting((string) $d['swa_number'], (string) ($rfa['project_name'] ?? ''), (string) ($rfa['requesting_office'] ?? ''), (string) ($rfa['rfa_number'] ?? ''), $userId);

            return ['success' => true, 'message' => "Infrastructure record {$d['swa_number']} added for RFA {$rfa['rfa_number']}."];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Tell the Accounting Department (every active user of RC ACCOUNTING_RC) that an infrastructure record was added: the pro-forma JEV is theirs to prepare.
     * The notification opens the Certificate of Accomplishment page on that record's Pro-forma JEV (?proforma=<swa_id>). Never throws and never blocks the save;
     * the sender is left out, and the event_key makes a repeat harmless.
     */
    private function notifyAccounting(string $swaNumber, string $project, string $office, string $rfa, ?int $userId): void
    {
        try {
            $id = (int) App\ExecuteScalar("SELECT swa_id FROM {$this->t} WHERE swa_number = " . $this->q($swaNumber), 'DB');
            if ($id <= 0) {
                return;
            }
            $path = 'CertificateOfAccomplishmentPage?proforma=' . $id;
            try {
                $link = (string) App\GetUrl($path);
            } catch (\Throwable $e) {
                $link = $path;
            }
            $link = '/' . ltrim($link, '/');
            $name = trim($project) !== '' ? $project : $swaNumber;
            $body = "{$name} ({$swaNumber}, RFA {$rfa})" . (trim($office) !== '' ? " of {$office}" : '') . ' was added to the Infrastructure records. Open it to prepare the pro-forma JEV.';
            $subject = "Infrastructure added: {$swaNumber}";
            $sender  = $userId && $userId > 0 ? $userId : 0;
            NotificationService::toRc(self::ACCOUNTING_RC, $subject, $body, $link, [
                'sender_id' => $sender > 0 ? $sender : null,
                'event_key' => "infra_added:{$id}",
            ]);
            // every active user of the Accounting department, however the account is set up: its RC is the Accounting Department (ACCOUNTING_RC), or its department (uac.departments) is an
            // Accounting one. The same event_key per person as toRc() uses, so nobody is notified twice.
            $people = App\ExecuteRows(
                "SELECT DISTINCT u.user_id FROM uac.users u LEFT JOIN uac.departments d ON d.department_id = u.department_id
                  WHERE COALESCE(u.is_active, TRUE) AND (u.rc_id = " . $this->q(self::ACCOUNTING_RC) . " OR d.department_name ILIKE 'Accounting%')",
                'DB'
            ) ?: [];
            foreach ($people as $o) {
                $uid = (int) $o['user_id'];
                if ($uid > 0 && $uid !== $sender) {
                    NotificationService::toUser($uid, $subject, $body, $link, ['sender_id' => $sender > 0 ? $sender : null, 'event_key' => "infra_added:{$id}:{$uid}"]);
                }
            }
        } catch (\Throwable $e) {
            App\LogError("InfraIarService: could not notify Accounting of {$swaNumber} — " . $e->getMessage());
        }
    }

    /** The total cost of the Statement of Work items, in cents. */
    private function itemsCents(array $items): int
    {
        $c = 0;
        foreach ($items as $it) {
            $c += (int) round((float) ($it['cost'] ?? 0) * 100);
        }

        return $c;
    }

    /** Next SWA number of the current month: SWA-YYYY-MM-0001, 0002, … (same pattern as the PO number). */
    public function nextSwaNumber(): string
    {
        $prefix = 'SWA-' . date('Y-m') . '-';
        $max    = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(swa_number FROM '[0-9]+\$') AS INTEGER)), 0)
             FROM {$this->t}
             WHERE swa_number LIKE " . $this->q($prefix . '%') . " AND swa_number ~ '-[0-9]+\$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** The audit trail of the User Access Control module (uac.audit_logs, one row per changed field) — the history shown in the View of an infrastructure record. */
    private const AUDIT_TABLE = 'fims.statement_work_accomplishments';

    /** Writes one uac.audit_logs row per change ([field label => [old, new]]); never throws (a failed log must not fail the save). */
    private function auditLog(string $swaNumber, string $action, array $changes, ?int $userId): void
    {
        try {
            if (!$changes) {
                return;
            }
            $user = $userId ? App\ExecuteScalar("SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), ''), username) FROM uac.users WHERE user_id = " . (int) $userId, 'DB') : null;
            foreach ($changes as $field => [$old, $new]) {
                App\Execute(
                    'INSERT INTO uac.audit_logs (date_time, script, "user", action, "table", field, key_value, old_value, new_value) VALUES (CURRENT_TIMESTAMP, '
                    . $this->q('infra-iar') . ', ' . $this->q((string) ($user ?: 'System')) . ', ' . $this->q($action) . ', ' . $this->q(self::AUDIT_TABLE) . ', ' . $this->q($field) . ', '
                    . $this->q($swaNumber) . ', ' . $this->q((string) $old) . ', ' . $this->q((string) $new) . ')',
                    'DB'
                );
            }
        } catch (\Throwable $e) {
            App\LogError('InfraIarService::auditLog ' . $e->getMessage());
        }
    }

    /** GET /infra-iar/history?id= — the changes made to a record's details, newest first: [{ date_time, user_name, action, field, old_value, new_value }]. */
    public function history(int $id): array
    {
        if ($d = $this->deny('read', $id)) {
            return $d;
        }
        try {
            $swa = App\ExecuteScalar("SELECT swa_number FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
            if (!$swa) {
                return ['success' => false, 'message' => 'Infrastructure IAR not found.'];
            }
            $rows = App\ExecuteRows('SELECT id, to_char(date_time, \'YYYY-MM-DD HH24:MI\') AS date_time, "user" AS user_name, action, field, old_value, new_value FROM uac.audit_logs WHERE "table" = '
                . $this->q(self::AUDIT_TABLE) . ' AND key_value = ' . $this->q((string) $swa) . ' ORDER BY id DESC', 'DB') ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** EDIT — only the project details change (contract, area, TCT, dates, contract duration); the SWA number, the RFA, the account entries and the Statement of Work items are kept. */
    public function update(int $id, array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('edit', $id)) {
            return $d;
        }
        try {
            $cur = App\ExecuteRows("SELECT swa_id, swa_number, allocation_id, line_transaction, contract, date_started::text AS date_started, completion_date_revised::text AS completion_date_revised,
                       contract_duration, total_land_area, tct_number FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
            if (!$cur) {
                return ['success' => false, 'message' => 'Infrastructure IAR not found.'];
            }
            [$d, $err] = $this->clean($body, false, false);   // neither the account entries nor the Statement of Work items are changed here
            if ($err) {
                return ['success' => false, 'message' => $err];
            }
            $tx = $this->txOf($cur[0]['line_transaction']);
            $d['items'] = array_values(array_filter($tx['items'] ?? [], 'is_array'));   // kept as they are
            $by = $userId ? (int) $userId : 'NULL';
            App\Execute(
                "UPDATE {$this->t} SET contract = " . $this->sqlOrNull($d['contract'])
                . ', date_started = ' . $this->sqlOrNull($d['date_started']) . ', completion_date_revised = ' . $this->sqlOrNull($d['completion_date_revised'])
                . ', contract_duration = ' . $this->sqlOrNull($d['contract_duration'])
                . ', total_land_area = ' . ($d['total_land_area'] === null ? 'NULL' : $d['total_land_area']) . ', tct_number = ' . $this->sqlOrNull($d['tct_number'])
                . ', line_transaction = ' . $this->jsonSql([array_merge($tx, ['items' => $d['items'], 'lines' => $tx['lines'] ?? [], 'jev_id' => $tx['jev_id'] ?? null, 'jev_no' => $tx['jev_no'] ?? null])])
                . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE swa_id = " . (int) $id,
                'DB'
            );

            // the history (uac.audit_logs): one row per detail that changed
            $changes = [];
            foreach (['contract' => 'Contract', 'date_started' => 'Date Started', 'completion_date_revised' => 'Completion Date (Revised)', 'contract_duration' => 'Contract Duration',
                      'total_land_area' => 'Area in SQM / Units', 'tct_number' => 'TCT Number'] as $k => $label) {
                $old = $cur[0][$k] ?? null;
                $new = $d[$k] ?? null;
                if ($k === 'total_land_area') {
                    $old = $old === null || $old === '' ? '' : number_format((float) $old, 2, '.', '');
                    $new = $new === null || $new === '' ? '' : number_format((float) $new, 2, '.', '');
                }
                $old = trim((string) $old);
                $new = trim((string) $new);
                if ($old !== $new) {
                    $changes[$label] = [$old, $new];
                }
            }
            $this->auditLog((string) $cur[0]['swa_number'], 'Update', $changes, $userId);

            return ['success' => true, 'message' => "Infrastructure record {$cur[0]['swa_number']} updated."];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Actions → Add Accomplishment: appends ONE Statement of Work item (description, cost, % accomplishment) to a record without opening the
     * whole edit. Same limits as a save: the items' total cost may not exceed the Account Entries total, and their % adds up to 100 at most.
     * Returns the totals so the dialog can show them: { entries_total, items_cost, accomplishment }.
     */
    public function addAccomplishment(int $id, array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('edit', $id)) {
            return $d;
        }
        try {
            $cur = App\ExecuteRows("SELECT swa_id, swa_number, line_transaction FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
            if (!$cur) {
                return ['success' => false, 'message' => 'Infrastructure IAR not found.'];
            }
            $desc = $this->nullable($body['description'] ?? null);
            if ($desc === null) {
                return ['success' => false, 'message' => 'The description is required.'];
            }
            $cost = $this->num($body['cost'] ?? null);
            if ($cost === null) {
                return ['success' => false, 'message' => 'Cost must be a valid amount.'];
            }
            $pct = $this->num($body['accomplishment_pct'] ?? null, 100.0000001);
            if ($pct === null) {
                return ['success' => false, 'message' => 'The % accomplishment must be between 0 and 100.'];
            }
            $tx         = $this->txOf($cur[0]['line_transaction']);
            $items      = array_values(array_filter($tx['items'] ?? [], 'is_array'));
            $entryCents = 0;
            foreach ($tx['lines'] ?? [] as $en) {
                $entryCents += (int) round((float) ($en['amount'] ?? 0) * 100);
            }
            $itemCents = $this->itemsCents($items) + (int) round((float) $cost * 100);
            if ($itemCents > $entryCents) {
                return ['success' => false, 'message' => 'The total cost of the Statement of Work Accomplishments would be ' . number_format($itemCents / 100, 2) . ', which exceeds the total of the Account Entries (' . number_format($entryCents / 100, 2) . ').'];
            }
            $pctHundredths = (int) round((float) $pct * 100);
            foreach ($items as $it) {
                $pctHundredths += (int) round((float) ($it['accomplishment_pct'] ?? 0) * 100);
            }
            if ($pctHundredths > 10000) {
                return ['success' => false, 'message' => 'The % Accomplishment would add up to ' . number_format($pctHundredths / 100, 2) . '%, which may not exceed 100%.'];
            }
            $items[] = ['description' => $desc, 'cost' => $cost, 'accomplishment_pct' => $pct];
            $by      = $userId ? (int) $userId : 'NULL';
            App\Execute(
                "UPDATE {$this->t} SET line_transaction = " . $this->jsonSql([array_merge($tx, ['items' => $items, 'lines' => $tx['lines'] ?? [], 'jev_id' => $tx['jev_id'] ?? null, 'jev_no' => $tx['jev_no'] ?? null])])
                . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE swa_id = " . (int) $id,
                'DB'
            );

            $this->auditLog((string) $cur[0]['swa_number'], 'Add Accomplishment', ['Work item' => ['', $desc . ' — cost ' . number_format((float) $cost, 2) . ', ' . number_format((float) $pct, 2) . '%']], $userId);

            return ['success' => true, 'message' => "Accomplishment added to {$cur[0]['swa_number']}.",
                    'data' => ['entries_total' => round($entryCents / 100, 2), 'items_cost' => round($itemCents / 100, 2), 'accomplishment' => round($pctHundredths / 100, 2)]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ─────────────────────────── pro-forma JEV ─────────────────────────── */

    /**
     * The pro-forma JEV of an infrastructure IAR: each account entry is a debit, and the total is credited to the contractor's
     * Accounts Payable sub-ledger — or, when the contractor has none, to the default "Account Payable 1" (2-01-01-010-01).
     * { id, swa_number, rfa_number, requesting_rc_id, project_name, contractor, rows[], total, jev_id, jev_no }.
     */
    public function proforma(int $id): array
    {
        if ($d = $this->deny('proforma', $id)) {
            return $d;
        }
        try {
            $rows = App\ExecuteRows('SELECT ' . self::COLS . ", a.requesting_rc_id {$this->from()} WHERE s.swa_id = " . (int) $id, 'DB');
            if (!$rows) {
                return ['success' => false, 'message' => 'Infrastructure IAR not found.'];
            }
            $r = $this->shape($this->live($rows)[0]);
            [$code, $title] = $this->po->payableAccount((string) ($r['vendor_id'] ?? ''));
            $out   = [];
            $total = 0.0;
            foreach ($r['entries'] as $en) {
                $amt     = round((float) $en['amount'], 2);
                $total  += $amt;
                $out[]   = ['account_title' => $en['account_title'] ?? '', 'account_code' => $en['account_code'], 'debit' => $amt, 'credit' => 0];
            }
            $total = round($total, 2);
            $out[] = ['account_title' => $title, 'account_code' => $code, 'debit' => 0, 'credit' => $total];

            return ['success' => true, 'data' => [
                'id' => (int) $r['swa_id'], 'swa_number' => $r['swa_number'], 'rfa_number' => $r['rfa_number'], 'requesting_rc_id' => $rows[0]['requesting_rc_id'] ?? null,
                'requesting_office' => $r['requesting_office'] ?? null, 'program_name' => $r['program_name'] ?? null, 'project_code' => $r['project_code'], 'project_name' => $r['project_name'], 'location' => $r['location'], 'contractor' => $r['contractor'], 'rows' => $out, 'total' => $total,
                'jev_id' => $r['jev_id'], 'jev_no' => $r['jev_no'],
            ]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The JEV the record's pro-forma was submitted as ({jev_id, jev_no}), or null when it has not been submitted. */
    public function jevOf(int $id): ?array
    {
        $r = App\ExecuteRows("SELECT line_transaction FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
        $tx = $r ? $this->txOf($r[0]['line_transaction']) : [];

        return !empty($tx['jev_id']) ? ['jev_id' => (int) $tx['jev_id'], 'jev_no' => (string) ($tx['jev_no'] ?? '')] : null;
    }

    /* ─────────────────────── transfer to MI/PED (Work-In-Process page) ─────────────────────── */

    /** The accounts a completed project can be transferred to (the Debit of the reclassification entry). */
    public const TRANSFER_ACCOUNTS = ['1-04-01-010-01', '1-04-01-010-02', '1-04-02-090-01', '1-04-02-090-02'];

    /**
     * The accounts a completed CIP project can be transferred to — Transfer to Fixed Assets (the Debit; the old CIP account is Credited):
     * 1-06-04-010 Buildings, 1-06-09-020 Leased Asset Improvements, 1-06-01-010 Land, 1-06-04-990-03 Other Structures - Properties Held for Rent Building,
     * 1-06-02-990-02 Other Land Improvements - Housing & Community Dev't Administrative Site, 1-05-01-010 / -020 Investment Property, Land / Buildings.
     */
    public const FA_ACCOUNTS = ['1-06-04-010', '1-06-09-020', '1-06-01-010', '1-06-04-990-03', '1-06-02-990-02', '1-05-01-010', '1-05-01-020'];

    /**
     * When the project's Book of Accounts is MPLC, the Transfer to Fixed Assets can ONLY go to these accounts (and the other books never see them):
     * 1-06-03-050 Power Supply Systems, 1-06-04-020 School Buildings, 1-06-04-030 Hospitals and Health Centers, 1-06-04-040 Markets.
     * The Fixed Assets page lists them under its MPLC tab.
     */
    public const MPLC_FA_ACCOUNTS = ['1-06-03-050', '1-06-04-020', '1-06-04-030', '1-06-04-040'];

    /** The SWA's percentage (physical accomplishment: the work items' % added up) from which a project can be transferred — Work in Process and Construction in Progress alike (with its MOA uploaded). */
    public const TRANSFER_MIN_PCT = 90.0;

    /** A project can be transferred (and is listed under For Transfer) only once its MOA / transfer was uploaded in the Infrastructure tab — i.e. it has its Project Reference. */
    private function hasMoa(array $r): bool
    {
        return trim((string) ($r['reference_number'] ?? '')) !== '';
    }

    /** What the project's Disbursement Voucher paid: the RFA's DV gross amount once it is RELEASED (same figure as the Work-In-Process page). */
    private function paidFor(int $allocationId): float
    {
        return round((float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(dv.gross_amount), 0) FROM fims.budget_allocation a
               JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
               JOIN fims.settings_status ds ON ds.id = dv.status_id
              WHERE a.allocation_id = " . (int) $allocationId . " AND ds.name = 'RELEASED'",
            'DB'
        ), 2);
    }

    /**
     * Everything the transfer pro-forma needs, read-only except what the user chooses: the ORIGINAL entry (the record's submitted JEV: its book, lines),
     * the old WIP account (the record's category), the amount (the WIP debit of the original JEV), the four possible Debit accounts, the percentage of
     * completion and whether the project is eligible (>= 90%); or the submitted transfer JEV.
     */
    public function transferProforma(int $id, string $kind = 'wip'): array
    {
        try {
            $fa = $kind === 'fa';   // 'fa' = Construction in Progress -> Transfer to Fixed Assets (physical accomplishment; Credit the CIP account); 'wip' = Work in Process -> MI/PED (payments)
            $f = $this->fetchById($id);
            if (empty($f['success'])) {
                return ['success' => false, 'message' => 'Infrastructure IAR not found.'];
            }
            $r = $f['data'];
            if (empty($r['jev_id'])) {
                return ['success' => false, 'message' => 'The pro-forma JEV of this record was not submitted yet.'];
            }
            $oldCode = (string) ($r['transfer_from'] ?? '') !== '' ? (string) $r['transfer_from'] : trim(explode(' - ', (string) ($r['category'] ?? ''), 2)[0]);   // a transferred project's category is already the NEW account
            if ($oldCode === '') {
                return ['success' => false, 'message' => 'This record has no ' . ($fa ? 'CIP' : 'WIP') . ' category yet.'];
            }
            $jev = App\ExecuteRows(
                "SELECT j.jev_id, j.jev_no, j.jev_date, j.book_id, (SELECT bk.name FROM fims.books bk WHERE bk.book_id = j.book_id) AS book_name, (SELECT bk.code FROM fims.books bk WHERE bk.book_id = j.book_id) AS book_code FROM fims.journal_entry_vouchers j WHERE j.jev_id = " . (int) $r['jev_id'],
                'DB'
            );
            if (!$jev) {
                return ['success' => false, 'message' => 'The original Journal Entry Voucher was not found.'];
            }
            $lines = App\ExecuteRows(
                "SELECT l.account_code, (SELECT c.account_title FROM fims.chart_of_accounts c WHERE c.account_code = l.account_code) AS account_title, l.debit, l.credit, l.rc_id
                   FROM fims.journal_entry_voucher_lines l WHERE l.jev_id = " . (int) $r['jev_id'] . ' ORDER BY l.line_number',
                'DB'
            ) ?: [];
            $amount = 0.0;
            foreach ($lines as $l) {
                foreach ($fa ? self::CIP_BASES : [self::WIP_ACCOUNT] as $b) {
                    if ((string) $l['account_code'] === $b || str_starts_with((string) $l['account_code'], $b . '-')) {
                        $amount += (float) $l['debit'];
                        break;
                    }
                }
            }
            $paid = $this->paidFor((int) $r['allocation_id']);
            $cost = round((float) $r['contract_cost'], 2);
            $pct  = round((float) $r['accomplishment'], 2);   // both transfers go by the SWA percentage (the physical accomplishment), NOT by the payments; the amount paid is only shown
            $mplc    = $fa && strtoupper((string) ($jev[0]['book_code'] ?? '')) === 'MPLC';   // an MPLC book transfers to the MPLC accounts only
            $targets = $fa ? ($mplc ? self::MPLC_FA_ACCOUNTS : self::FA_ACCOUNTS) : self::TRANSFER_ACCOUNTS;
            $in   = implode(',', array_map(fn($c) => $this->q($c), array_merge([$oldCode], $targets)));
            $titles = [];
            foreach (App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in})", 'DB') ?: [] as $t) {
                $titles[$t['account_code']] = $t['account_title'];
            }
            // 1-04-02-090-01 / -02 are shown with their group's name: "Property and Equipment for Distribution - Land" / "… - Building / Community Facilities"
            $grp = (string) App\ExecuteScalar("SELECT account_title FROM fims.chart_of_accounts WHERE account_code = '1-04-02-090'", 'DB');
            if ($grp !== '') {
                foreach (['1-04-02-090-01', '1-04-02-090-02'] as $c) {
                    if (isset($titles[$c]) && !str_starts_with($titles[$c], $grp)) {
                        $titles[$c] = $grp . ' - ' . $titles[$c];
                    }
                }
            }

            return ['success' => true, 'data' => [
                'id' => (int) $id, 'swa_number' => $r['swa_number'], 'rfa_number' => $r['rfa_number'], 'project_name' => $r['project_name'], 'location' => $r['location'],
                'requesting_office' => $r['requesting_office'] ?? null,
                'book_id' => (int) $jev[0]['book_id'], 'book_name' => $jev[0]['book_name'], 'book_code' => $jev[0]['book_code'] ?? null, 'mplc' => $mplc,
                'original' => ['jev_id' => (int) $jev[0]['jev_id'], 'jev_no' => $jev[0]['jev_no'], 'jev_date' => $jev[0]['jev_date'], 'lines' => $lines],
                'old_account' => ['account_code' => $oldCode, 'account_title' => $titles[$oldCode] ?? ''],
                'amount' => round($amount, 2),
                'debit_accounts' => array_map(fn($c) => ['account_code' => $c, 'account_title' => $titles[$c] ?? ''], $targets), 'kind' => $fa ? 'fa' : 'wip', 'basis' => 'physical',
                'amount_paid' => $paid, 'percent_completion' => $pct, 'min_percent' => self::TRANSFER_MIN_PCT,
                'has_moa' => $this->hasMoa($r), 'eligible' => $pct >= self::TRANSFER_MIN_PCT && $this->hasMoa($r),
                'transfer' => $r['transfer_jev_id'] ? ['jev_id' => $r['transfer_jev_id'], 'jev_no' => $r['transfer_jev_no'], 'account_code' => $r['transfer_account'], 'amount' => $r['transfer_amount'], 'jev_date' => $r['transfer_date']] : null,
                'rc_id' => $lines[0]['rc_id'] ?? null,
                // the MOA / transfer uploaded in the Infrastructure tab: shown at the left of the transfer window
                'reference_number' => $r['reference_number'] ?? null,
                'moa_documents'    => (new \PHPMaker2024\FIMS\Service\FileUploadServices())->attachmentsFor(App\ExecuteScalar("SELECT moa_node_id::text FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB') ?: null),
            ]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Validates a transfer and builds the JEV payload: Debit the chosen new account, Credit the old WIP account, for the amount; the book is the ORIGINAL
     * JEV's (never taken from the client). Returns [payload, null] or [null, [message, httpCode]].
     */
    public function prepareTransfer(int $id, array $body, string $kind = 'wip'): array
    {
        $fa = $kind === 'fa';
        $p  = $this->transferProforma($id, $kind);
        if (empty($p['success'])) {
            return [null, [$p['message'], 404]];
        }
        $d = $p['data'];
        if ($d['transfer']) {
            return [null, ["This project was already transferred as Journal Entry Voucher {$d['transfer']['jev_no']}.", 409]];
        }
        if (!$d['has_moa']) {
            return [null, ['Upload the MOA/Transfer of this project first (IAR module → Infrastructure tab → Actions → Upload MOA/Transfer): the transfer needs its Project Reference.', 400]];
        }
        if (!$d['eligible']) {
            return [null, ['The SWA percentage (physical accomplishment) is ' . number_format($d['percent_completion'], 2) . '%; the transfer needs ' . number_format(self::TRANSFER_MIN_PCT, 0) . '% or more.', 400]];
        }
        $debit = trim((string) ($body['debit_account'] ?? ''));
        if (!in_array($debit, array_column($d['debit_accounts'], 'account_code'), true)) {   // the list offered for this project's book
            return [null, ['Choose the account to transfer to (the Debit).', 400]];
        }
        $amount = $this->num($body['amount'] ?? null);
        if ($amount === null || (float) $amount <= 0) {
            return [null, ['Enter an amount greater than 0.', 400]];
        }
        if ($d['amount'] > 0 && round((float) $amount, 2) > $d['amount']) {
            return [null, ['The amount (' . number_format((float) $amount, 2) . ') may not exceed the project\'s ' . ($fa ? 'construction in progress' : 'work in process') . ' (' . number_format($d['amount'], 2) . ').', 400]];
        }
        $rc = $d['rc_id'] ?: '';

        return [[
            'jev_date' => trim((string) ($body['jev_date'] ?? '')) ?: date('Y-m-d'),   // no date box: today, like the IAR pro-formas
            'book_id' => $d['book_id'],
            'particulars' => trim((string) ($body['particulars'] ?? '')),
            'lines' => [
                ['account_code' => $debit, 'rc_id' => $rc, 'debit' => (float) $amount, 'credit' => 0],
                ['account_code' => $d['old_account']['account_code'], 'rc_id' => $rc, 'debit' => 0, 'credit' => (float) $amount],
            ],
            '_account' => $debit, '_amount' => $amount, '_old' => $d['old_account']['account_code'],
        ], null];
    }

    /**
     * Records the transfer in the transfer_line column (same shape idea as line_transaction: one element; the account titles are read live, not stored):
     * [ { jev_id, jev_no, jev_date, amount, from_account_code, lines: [ {account_code, debit, credit} … ] } ] — the transfer cannot be submitted twice —
     * and moves the CATEGORY from the old account to the new one ("account code - title" of the account the project was transferred to).
     */
    public function linkTransfer(int $id, int $jevId, string $jevNo, string $account, string $amount, string $oldAccount = '', array $lines = []): void
    {
        $t = [[
            'jev_id' => $jevId, 'jev_no' => $jevNo, 'jev_date' => date('Y-m-d'), 'amount' => $amount, 'from_account_code' => $oldAccount,
            'lines' => $lines ? array_map(fn($l) => ['account_code' => $l['account_code'], 'debit' => number_format((float) $l['debit'], 2, '.', ''), 'credit' => number_format((float) $l['credit'], 2, '.', '')], $lines) : [
                ['account_code' => $account, 'debit' => $amount, 'credit' => '0.00'],
                ['account_code' => $oldAccount, 'debit' => '0.00', 'credit' => $amount],
            ],
        ]];
        $title = (string) App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($account), 'DB');
        $grp   = (string) App\ExecuteScalar("SELECT account_title FROM fims.chart_of_accounts WHERE account_code = '1-04-02-090'", 'DB');
        if ($grp !== '' && str_starts_with($account, '1-04-02-090-') && !str_starts_with($title, $grp)) {
            $title = $grp . ' - ' . $title;   // the same name the transfer window shows
        }
        App\Execute("UPDATE {$this->t} SET transfer_line = " . $this->jsonSql($t) . ', category = ' . $this->q($account . ' - ' . $title) . ' WHERE swa_id = ' . (int) $id, 'DB');
        $this->stampProjectCodeForJev($jevId);
    }

    /** Accounts whose JEV lines (and so General Ledger rows) carry the project code: WIP, CIP and the permanent accounts a CIP project is transferred to. */
    private function projectCodeAccountsSql(): string
    {
        $fa = array_merge(self::FA_ACCOUNTS, self::MPLC_FA_ACCOUNTS);

        return "(l.account_code LIKE '1-04-03-020-%' OR l.account_code LIKE '1-06-99-%' OR l.account_code IN (" . implode(', ', array_map(fn ($c) => $this->q($c), $fa)) . '))';
    }

    /**
     * Sets project_code (the RFA's first project block) on the WIP / CIP / permanent-account lines of an Infrastructure JEV — the record's recording JEV or its
     * transfer JEV — so the General Ledger rows posted from it carry it (GeneralLedgerService::postJev copies it from the line). Public and idempotent: it is called
     * when the JEV is linked to the record AND again when the JEV is posted (a JEV edited in between re-creates its lines without the code).
     */
    public function stampProjectCodeForJev(int $jevId): void
    {
        if ($jevId <= 0) {
            return;
        }
        // The reference number of the JEV (journal_entry_vouchers.doc_ref_no): the SWA number of the record it is for — the same convention the Treasury / FTLA, Collections and
        // Bank Reconciliation JEVs follow (doc_ref_no = the number of their source document), which the JEV list shows under the module, the General Ledger rows carry, and the
        // Billing Progress of a project matches on. Only an empty one is filled, so a depreciation marker or a number typed by hand stays.
        App\Execute(
            "UPDATE fims.journal_entry_vouchers j SET doc_ref_no = s.swa_number
               FROM {$this->t} s
              WHERE j.jev_id = {$jevId} AND COALESCE(TRIM(j.doc_ref_no), '') = ''
                AND (NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int = {$jevId} OR NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int = {$jevId})",
            'DB'
        );
        App\Execute(
            "UPDATE fims.journal_entry_voucher_lines l SET project_code = x.project_code
               FROM (SELECT blk.project_code FROM {$this->t} s JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id {$this->projectBlockSql()}
                      WHERE NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int = {$jevId} OR NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int = {$jevId} LIMIT 1) x
              WHERE l.jev_id = {$jevId} AND x.project_code IS NOT NULL AND TRIM(x.project_code) <> '' AND l.project_code IS DISTINCT FROM x.project_code AND " . $this->projectCodeAccountsSql(),
            'DB'
        );
    }
    /** Records the JEV its pro-forma was submitted as: the pro-forma cannot be submitted twice. */
    public function linkJev(int $id, int $jevId, string $jevNo): bool
    {
        // jev_id / jev_no are recorded inside the record's line_transaction (like the IAR records them on its DR);
        // the category column is set at the same time: the record's one CIP / WIP account entry as "account code - title" (e.g. "1-04-03-020-01 - Sites and Services")
        $category = null;
        $cur      = App\ExecuteRows("SELECT line_transaction FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
        if ($cur) {
            $cw = array_merge(\PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['CIP'], \PHPMaker2024\FIMS\Service\PoDrService::INFRA_CATEGORIES['WIP']);
            foreach ($this->txOf($cur[0]['line_transaction'])['lines'] ?? [] as $en) {
                if (in_array((string) ($en['account_code'] ?? ''), $cw, true)) {
                    $category = (string) $en['account_code'] . ' - ' . (string) ($en['account_title'] ?? '');
                    break;
                }
            }
        }
        App\Execute(
            "UPDATE {$this->t} SET category = " . $this->sqlOrNull($category) . ", line_transaction = jsonb_set(jsonb_set(line_transaction, '{0,jev_id}', to_jsonb(" . (int) $jevId . "::int)), '{0,jev_no}', to_jsonb(" . $this->q($jevNo) . '::text)) WHERE swa_id = ' . (int) $id,
            'DB'
        );
        $this->stampProjectCodeForJev($jevId);

        return true;
    }

    /* ═══════════════ DONATED ASSETS — IAR → Infrastructure → "Add Donated Asset" ═══════════════
     * A donated asset is a row of statement_work_accomplishments with donation_details (JSONB) set: NOT based on an RFA (allocation_id empty), no started date / progress.
     *   donation_details = { description (the Donation Name), contractor (the donor), location, rc_id (responsibility center), multiple_node_id (its documents) }
     *   completion_date_revised = the DONATED DATE, total_land_area, tct_number — the existing columns,
     *   line_transaction = [ { items: [], lines: [ { account_code, account_title, amount } ] (ONE permanent fixed-asset account), jev_id: null, jev_no: null } ].
     * There is NO pro-forma: saving the asset creates its JEV (Debit the fixed-asset account, Credit 4-04-02-020 Donations in Kind unless the user chose another account; the book is chosen in the form) and sends it
     * for approval at once (route POST /infra-iar/donated/add); the JEV is recorded in transfer_line + category like a transfer, so the Fixed Assets page lists the asset
     * (date acquired / donated = the donated date) once that JEV is approved.
     */

    /** The credit of a donated asset's JEV (default; the user may choose another account in the form). */
    public const DONATION_CREDIT = '4-04-02-020';

    /** The credit account of a donated asset's JEV: the one chosen (default 4-04-02-020 Donations in Kind) — an account that accepts postings. [code, null] or [null, message]. */
    public function donatedCreditAccount(?string $code): array
    {
        $code = trim((string) $code) ?: self::DONATION_CREDIT;
        $row  = App\ExecuteRows("SELECT account_code, COALESCE(posting_allowed, TRUE) AS pa, COALESCE(status, 'Active') AS st,
                                          EXISTS (SELECT 1 FROM fims.chart_of_accounts ch WHERE ch.parent_account_id = c.account_id AND ch.posting_allowed) AS has_sl
                                     FROM fims.chart_of_accounts c WHERE account_code = " . $this->q($code), 'DB');
        if (!$row) {
            return [null, "The account '{$code}' was not found in the chart of accounts."];
        }
        if (!in_array($row[0]['pa'], [true, 't', 'true', 1, '1'], true)) {   // like the JEV itself: a posting account (4-04-02-020 Donations in Kind is marked Inactive in the chart but accepts postings)
            return [null, "The account '{$code}' does not accept postings."];
        }
        if (in_array($row[0]['has_sl'], [true, 't', 'true', 1, '1'], true)) {
            return [null, "The account '{$code}' has sub-ledgers — choose one of them."];
        }

        return [$code, null];
    }

    /** Next donation number of the month: DON-YYYY-MM-0001 (kept in swa_number). */
    public function nextDonationNumber(): string
    {
        $prefix = 'DON-' . date('Y-m') . '-';
        $max    = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(swa_number FROM '[0-9]+\$') AS INTEGER)), 0) FROM {$this->t} WHERE swa_number LIKE " . $this->q($prefix . '%') . " AND swa_number ~ '-[0-9]+\$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** The name shown for a fixed-asset account (the Fixed Assets tab names, else the chart title). */
    private function faName(string $code, string $title): string
    {
        return self::FA_TAB_TITLES[$code] ?? $title;
    }

    /** What the Add Donated Asset form offers: the permanent fixed-asset accounts (the MPLC ones flagged), the books (with code) and the active responsibility centers. */
    public function donatedOptions(): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            $codes = array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS);
            $in    = implode(',', array_map(fn ($c) => $this->q($c), $codes));
            $t     = [];
            foreach (App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in})", 'DB') ?: [] as $x) {
                $t[$x['account_code']] = (string) $x['account_title'];
            }
            $accounts = [];
            foreach ($codes as $c) {
                if (isset($t[$c])) {
                    $accounts[] = ['account_code' => $c, 'account_title' => $this->faName($c, $t[$c]), 'mplc' => in_array($c, self::MPLC_FA_ACCOUNTS, true)];
                }
            }
            $books   = App\ExecuteRows('SELECT book_id::text AS value, name AS label, code FROM fims.books ORDER BY name', 'DB') ?: [];
            $offices = App\ExecuteRows("SELECT rc_id AS value, rc_name AS label FROM fims.responsibility_code WHERE COALESCE(status, 'Active') ILIKE 'active' ORDER BY rc_name", 'DB') ?: [];

            return ['success' => true, 'data' => ['accounts' => $accounts, 'books' => $books, 'offices' => $offices, 'credit_account' => self::DONATION_CREDIT]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Validates a donated asset. $full = also the responsibility center and the account entry (they cannot change once the JEV was submitted).
     * Returns [clean, null] or [null, message].
     */
    private function donatedClean(array $b, bool $full): array
    {
        $out  = [];
        $desc = $this->nullable($b['description'] ?? null);
        if ($desc === null) {
            return [null, 'Donation Name is required.'];
        }
        if (mb_strlen($desc) > 1000) {
            return [null, 'Donation Name must be 1000 characters or fewer.'];
        }
        $con = $this->nullable($b['contractor'] ?? null);
        if ($con === null) {
            return [null, 'Contractor (the donor) is required.'];
        }
        if (mb_strlen($con) > 255) {
            return [null, 'Contractor must be 255 characters or fewer.'];
        }
        $loc = $this->nullable($b['location'] ?? null);
        if ($loc === null) {
            return [null, 'Location is required.'];
        }
        if (mb_strlen($loc) > 255) {
            return [null, 'Location must be 255 characters or fewer.'];
        }
        $areaRaw = str_replace(',', '', trim((string) ($b['total_land_area'] ?? '')));
        if ($areaRaw === '') {
            return [null, 'Area in SQM / Units is required.'];
        }
        if (!is_numeric($areaRaw) || (float) $areaRaw <= 0 || (float) $areaRaw >= 1e14) {
            return [null, 'Area in SQM / Units must be a valid amount greater than 0.'];
        }
        $tct = $this->nullable($b['tct_number'] ?? null);
        if ($tct !== null && mb_strlen($tct) > 100) {
            return [null, 'TCT number must be 100 characters or fewer.'];
        }
        $date = $this->nullable($b['donated_date'] ?? null);
        if ($date === null) {
            return [null, 'Donated date is required.'];
        }
        if (!$this->validDate($date)) {
            return [null, 'Donated date must be a valid date.'];
        }
        if ($date > date('Y-m-d')) {
            return [null, 'The donated date cannot be in the future.'];
        }
        $out += ['description' => $desc, 'contractor' => $con, 'location' => $loc, 'total_land_area' => number_format((float) $areaRaw, 2, '.', ''), 'tct_number' => $tct, 'donated_date' => $date];

        if ($full) {
            $rc = trim((string) ($b['rc_id'] ?? ''));
            if ($rc === '' || !App\ExecuteScalar('SELECT 1 FROM fims.responsibility_code WHERE rc_id = ' . $this->q($rc), 'DB')) {
                return [null, 'Choose the Responsibility Center (Regional Office / District Office).'];
            }
            // the accounting entries: ONE permanent fixed-asset account (the donated asset, a debit) plus any other accounts the user adds (e.g. the credit, Donations in Kind);
            // the total debit equals the total credit. The book is chosen in the form (the JEV checks the MPLC accounts against it).
            $fa   = array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS);
            $rows = array_values(array_filter(is_array($b['entries'] ?? null) ? $b['entries'] : [], 'is_array'));
            if (count($rows) < 2) {
                return [null, 'Enter the accounting entries: the fixed-asset account (debit) and at least one credit.'];
            }
            $entries = [];
            $assets  = 0;
            $faCodes = [];
            $dCents  = 0;
            $cCents  = 0;
            foreach ($rows as $i => $row) {
                $n    = $i + 1;
                $code = trim((string) ($row['account_code'] ?? ''));
                if ($code === '') {
                    return [null, "Accounting entry {$n}: choose an account."];
                }
                $dr = $this->num($row['debit'] ?? null);
                $cr = $this->num($row['credit'] ?? null);
                if ($dr === null || $cr === null) {
                    return [null, "Accounting entry {$n}: the amounts must be valid."];
                }
                if (((float) $dr > 0) === ((float) $cr > 0)) {
                    return [null, "Accounting entry {$n}: enter a debit OR a credit amount."];
                }
                if (in_array($code, $fa, true)) {
                    if ((float) $dr <= 0) {
                        return [null, "Accounting entry {$n}: a fixed-asset account is a debit."];
                    }
                    $assets++;
                    $faCodes[$code] = true;
                } else {
                    [, $accErr] = $this->donatedCreditAccount($code);
                    if ($accErr) {
                        return [null, "Accounting entry {$n}: " . $accErr];
                    }
                }
                $title = (string) App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($code), 'DB');
                $dCents += (int) round((float) $dr * 100);
                $cCents += (int) round((float) $cr * 100);
                $entry   = ['account_code' => $code, 'account_title' => $this->faName($code, $title), 'debit' => $dr, 'credit' => $cr];
                if (in_array($code, $fa, true)) {
                    array_unshift($entries, $entry);   // the asset first
                } else {
                    $entries[] = $entry;
                }
            }
            if ($assets === 0) {
                return [null, 'The donation must be recorded in a permanent fixed-asset account (Building, Leased Assets Improvements, Land, Other Structure, Land Improvements, or an MPLC account) as a debit — none of the accounting entries uses one.'];
            }
            if ($assets > 1) {
                return [null, 'The donation can be recorded in ONE permanent fixed-asset account only — not in several (' . implode(', ', array_keys($faCodes)) . '). Use one fixed-asset row; record the other amounts in other accounts, or add another donated asset.'];
            }
            if ($dCents !== $cCents) {
                return [null, 'The accounting entries are not balanced: total debit ' . number_format($dCents / 100, 2) . ' and total credit ' . number_format($cCents / 100, 2) . ' must be equal.'];
            }
            $out += ['rc_id' => $rc, 'entries' => $entries];
        }

        return [$out, null];
    }

    /** Add Donated Asset: { description, contractor, location, total_land_area, tct_number, donated_date, rc_id, entries: [{account_code, debit, credit}] (one fixed-asset debit + other rows, balanced), multiple_node_id? (its documents) } → { id, swa_number }. The route then creates its JEV. */
    public function donatedCreate(array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            [$d, $err] = $this->donatedClean($body, true);
            if ($err) {
                return ['success' => false, 'message' => $err];
            }
            $node = strtolower(trim((string) ($body['multiple_node_id'] ?? '')));
            if ($node !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $node)) {
                return ['success' => false, 'message' => 'multiple_node_id must be a UUID.'];
            }
            $no  = $this->nextDonationNumber();
            $by  = $userId ? (int) $userId : 'NULL';
            $row = App\ExecuteRow(
                "INSERT INTO {$this->t} (swa_number, allocation_id, status, donation_details, completion_date_revised, total_land_area, tct_number, line_transaction, created_by)
                 VALUES (" . implode(', ', [
                    $this->q($no), 'NULL', $this->q('Existing'),   // a donated asset is an existing asset
                    $this->jsonSql(array_filter(['description' => $d['description'], 'contractor' => $d['contractor'], 'location' => $d['location'], 'rc_id' => $d['rc_id'], 'multiple_node_id' => $node ?: null], fn ($v) => $v !== null)),
                    $this->q($d['donated_date']), $d['total_land_area'], $this->sqlOrNull($d['tct_number']),
                    $this->jsonSql([['items' => [], 'lines' => $d['entries'], 'jev_id' => null, 'jev_no' => null]]), $by,
                ]) . ') RETURNING swa_id',
                'DB'
            );

            return ['success' => true, 'message' => "Donated asset {$no} added.", 'data' => ['id' => (int) $row['swa_id'], 'swa_number' => $no]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** Edit a donated asset. Once its JEV was submitted only the details change (description, location, area, TCT, donated date); { multiple_node_id } alone attaches the documents. */
    public function donatedUpdate(int $id, array $body, ?int $userId = null): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            $cur = App\ExecuteRows("SELECT swa_id, swa_number, line_transaction, transfer_line FROM {$this->t} WHERE donation_details IS NOT NULL AND swa_id = " . (int) $id, 'DB');
            if (!$cur) {
                return ['success' => false, 'message' => 'Donated asset not found.'];
            }
            $by   = $userId ? (int) $userId : 'NULL';
            $node = strtolower(trim((string) ($body['multiple_node_id'] ?? '')));
            $json = [];   // what is merged into donation_details
            if ($node !== '') {
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $node)) {
                    return ['success' => false, 'message' => 'multiple_node_id must be a UUID.'];
                }
                $json['multiple_node_id'] = $node;
            }
            if (!isset($body['description']) && $json) {   // only the documents are attached
                App\Execute("UPDATE {$this->t} SET donation_details = donation_details || " . $this->jsonSql($json) . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE swa_id = " . (int) $id, 'DB');

                return ['success' => true, 'message' => 'Documents attached.'];
            }
            $submitted = !empty($this->txOf($cur[0]['transfer_line'])['jev_id']);
            [$d, $err] = $this->donatedClean($body, !$submitted);
            if ($err) {
                return ['success' => false, 'message' => $err];
            }
            $json += ['description' => $d['description'], 'contractor' => $d['contractor'], 'location' => $d['location']];
            $set   = 'completion_date_revised = ' . $this->q($d['donated_date']) . ', total_land_area = ' . $d['total_land_area'] . ', tct_number = ' . $this->sqlOrNull($d['tct_number']);
            if (!$submitted) {
                $json['rc_id'] = $d['rc_id'];
                $tx   = $this->txOf($cur[0]['line_transaction']);
                $set .= ', line_transaction = ' . $this->jsonSql([array_merge($tx, ['items' => [], 'lines' => $d['entries']])]);
            }
            App\Execute("UPDATE {$this->t} SET {$set}, donation_details = donation_details || " . $this->jsonSql($json) . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE swa_id = " . (int) $id, 'DB');

            return ['success' => true, 'message' => "Donated asset {$cur[0]['swa_number']} updated."];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ═══════════ DISPOSED ASSET (Fixed Assets / Investment Property → Actions → Disposed Asset) ═══════════
     * The status of an asset is Existing (automatic: an infrastructure record, or a donated asset) or Demolished. An asset becomes Demolished ONLY through its disposal JEV:
     * the pro-forma pops up pre-filled with the OLD accounting entries reversed (what was a debit is now a credit and the other way round — for a donated asset the old credit,
     * 4-04-02-020 Donations in Kind, becomes the debit and the fixed-asset account the credit), the user chooses the Book, may edit the rows and the particulars, and submitting it
     * creates the JEV, sends it for approval and sets the status to Demolished. The disposal JEV is kept as the SECOND element of transfer_line (the first is the transfer JEV).
     */

    /** transfer_line as an array of its elements: [ transfer, disposal? ]. */
    private function transferElements(int $id): array
    {
        $r = App\ExecuteRows("SELECT transfer_line FROM {$this->t} WHERE swa_id = " . (int) $id, 'DB');
        $a = $r ? (is_string($r[0]['transfer_line']) ? json_decode($r[0]['transfer_line'], true) : $r[0]['transfer_line']) : [];

        return is_array($a) ? array_values($a) : [];
    }

    /** The lines of a JEV: [{account_code, account_title, debit, credit, rc_id}]. */
    private function jevLines(int $jevId): array
    {
        return App\ExecuteRows(
            "SELECT l.account_code, (SELECT c.account_title FROM fims.chart_of_accounts c WHERE c.account_code = l.account_code) AS account_title, l.debit, l.credit, l.rc_id
               FROM fims.journal_entry_voucher_lines l WHERE l.jev_id = " . (int) $jevId . ' ORDER BY l.line_number',
            'DB'
        ) ?: [];
    }

    /**
     * The disposal pro-forma of an asset: { id, swa_number, project_name, contractor, requesting_office, category, amount, disposed, books[], book_id, particulars, rows[] }.
     * Not yet disposed: rows = the transfer JEV's lines REVERSED, book_id = that JEV's book. Already disposed: rows = the disposal JEV's own lines and jev = its details (read only).
     */
    public function disposalProforma(int $id): array
    {
        try {
            $f = $this->fetchById($id);
            if (empty($f['success'])) {
                return ['success' => false, 'message' => 'Record not found.'];
            }
            $r = $f['data'];
            if (empty($r['transfer_approved'])) {
                return ['success' => false, 'message' => 'An asset can be disposed once it is listed in Fixed Assets / Investment Property (its transfer JEV approved).'];
            }
            $el   = $this->transferElements($id);
            $disp = $el[1] ?? [];
            $out  = [
                'id' => (int) $r['swa_id'], 'swa_number' => $r['swa_number'], 'project_name' => $r['project_name'], 'contractor' => $r['contractor'] ?? null,
                'requesting_office' => $r['requesting_office'] ?? null, 'category' => $r['category'], 'amount' => round((float) ($r['transfer_amount'] ?? 0), 2),
                'asset_account' => $r['transfer_account'], 'donated' => !empty($r['donated']),
                'disposed' => ($r['asset_status'] ?? '') === 'Demolished',
                'books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label, code FROM fims.books ORDER BY name', 'DB') ?: [],
            ];
            if ($out['disposed'] && !empty($disp['jev_id'])) {
                $j = App\ExecuteRows("SELECT j.jev_no, j.jev_date::text AS jev_date, j.particulars, b.name AS book_name, st.name AS jev_status
                                        FROM fims.journal_entry_vouchers j LEFT JOIN fims.books b ON b.book_id = j.book_id LEFT JOIN fims.settings_status st ON st.id = j.status_id
                                       WHERE j.jev_id = " . (int) $disp['jev_id'], 'DB');
                $out['jev']  = $j[0] ?? ['jev_no' => $disp['jev_no'] ?? null];
                $out['rows'] = $this->jevLines((int) $disp['jev_id']);

                return ['success' => true, 'data' => $out];
            }
            $tj = (int) ($r['transfer_jev_id'] ?? 0);
            $jv = $tj ? App\ExecuteRows('SELECT j.book_id, b.name AS book_name FROM fims.journal_entry_vouchers j LEFT JOIN fims.books b ON b.book_id = j.book_id WHERE j.jev_id = ' . $tj, 'DB') : [];
            $out['book_id']     = $jv ? (string) $jv[0]['book_id'] : '';   // the book of the original submission: read only
            $out['book_name']   = $jv ? (string) ($jv[0]['book_name'] ?? '') : '';
            $out['particulars'] = 'To record the disposal (demolition) of ' . $r['project_name'] . ' (' . $r['swa_number'] . ').';
            $out['rows']        = array_map(fn ($l) => ['account_code' => $l['account_code'], 'account_title' => $l['account_title'], 'debit' => (float) $l['credit'], 'credit' => (float) $l['debit']], $tj ? $this->jevLines($tj) : []);   // the OLD entries reversed

            return ['success' => true, 'data' => $out];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Validates a submitted disposal and builds its JEV payload: [payload, null] or [null, [message, httpCode]]. body = { particulars?, lines[{account_code, debit, credit}] } — the book is the original submission's.
     * The entries must balance and CREDIT the asset's own account (that is what takes the asset out of the books).
     */
    public function prepareDisposal(int $id, array $body): array
    {
        $f = $this->fetchById($id);
        if (empty($f['success'])) {
            return [null, ['Record not found.', 404]];
        }
        $r = $f['data'];
        if (empty($r['transfer_approved'])) {
            return [null, ['An asset can be disposed once it is listed in Fixed Assets / Investment Property (its transfer JEV approved).', 409]];
        }
        if (($r['asset_status'] ?? '') === 'Demolished') {
            return [null, ['This asset was already disposed (Demolished).', 409]];
        }
        // the book is the one of the original submission (the transfer JEV's) — never taken from the client
        $tj     = (int) ($r['transfer_jev_id'] ?? 0);
        $bk     = $tj ? App\ExecuteRows('SELECT book_id FROM fims.journal_entry_vouchers WHERE jev_id = ' . $tj, 'DB') : [];
        $bookId = $bk ? (string) $bk[0]['book_id'] : '';
        if (!ctype_digit($bookId)) {
            return [null, ['The book of the original Journal Entry Voucher was not found.', 400]];
        }
        $rows = array_values(array_filter(is_array($body['lines'] ?? null) ? $body['lines'] : [], 'is_array'));
        if (count($rows) < 2) {
            return [null, ['A Journal Entry needs at least two lines (one debit, one credit).', 400]];
        }
        $rc = '';
        foreach ($tj ? $this->jevLines($tj) : [] as $l) {
            if (!empty($l['rc_id'])) {
                $rc = (string) $l['rc_id'];
                break;
            }
        }
        $lines = [];
        $d     = 0;
        $c     = 0;
        $credAsset = false;
        foreach ($rows as $i => $row) {
            $n    = $i + 1;
            $code = trim((string) ($row['account_code'] ?? ''));
            $dr   = $this->num($row['debit'] ?? null);
            $cr   = $this->num($row['credit'] ?? null);
            if ($code === '') {
                return [null, ["Entry {$n}: choose an account.", 400]];
            }
            if ($dr === null || $cr === null || ((float) $dr > 0) === ((float) $cr > 0)) {
                return [null, ["Entry {$n}: enter a debit OR a credit amount.", 400]];
            }
            $d += (int) round((float) $dr * 100);
            $c += (int) round((float) $cr * 100);
            if ($code === (string) $r['transfer_account'] && (float) $cr > 0) {
                $credAsset = true;
            }
            $lines[] = ['account_code' => $code, 'rc_id' => $rc, 'debit' => (float) $dr, 'credit' => (float) $cr];
        }
        if ($d !== $c) {
            return [null, ['The entries are not balanced: total debit ' . number_format($d / 100, 2) . ' and total credit ' . number_format($c / 100, 2) . ' must be equal.', 400]];
        }
        if (!$credAsset) {
            return [null, ["The disposal must CREDIT the asset's account ({$r['transfer_account']}) to take it out of the books.", 400]];
        }

        return [[
            'jev_date'    => date('Y-m-d'),
            'book_id'     => (int) $bookId,
            'particulars' => trim((string) ($body['particulars'] ?? '')) ?: ('To record the disposal (demolition) of ' . $r['project_name'] . ' (' . $r['swa_number'] . ').'),
            'lines'       => $lines,
            '_amount'     => number_format($d / 100, 2, '.', ''),
        ], null];
    }

    /** Records the submitted disposal JEV (second element of transfer_line) and sets the status to Demolished. */
    public function linkDisposal(int $id, int $jevId, string $jevNo, array $lines, string $amount, ?int $userId = null): void
    {
        $el = $this->transferElements($id);
        $el = [$el[0] ?? new \stdClass(), [
            'disposal' => true, 'jev_id' => $jevId, 'jev_no' => $jevNo, 'jev_date' => date('Y-m-d'), 'amount' => $amount,
            'lines' => array_map(fn ($l) => ['account_code' => (string) $l['account_code'], 'debit' => number_format((float) $l['debit'], 2, '.', ''), 'credit' => number_format((float) $l['credit'], 2, '.', '')], $lines),
        ]];
        $by = $userId ? (int) $userId : 'NULL';
        App\Execute("UPDATE {$this->t} SET transfer_line = " . $this->jsonSql($el) . ", status = 'Demolished', updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE swa_id = " . (int) $id, 'DB');
    }
    /**
     * Edit → more documents: adds { document_name, link } files to the asset's document batch (its multiple_node_id), or starts one. The files are stored the way
     * POST /upload/multi-upload stores them (fims.ip_filemeta + fims.file_attachments); this only joins them to the asset's EXISTING batch, which the shared upload service
     * does not do. Returns { multiple_node_id, saved }.
     */
    public function donatedAddDocuments(int $id, array $files, ?int $userId = null): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            $cur = App\ExecuteRows("SELECT donation_details ->> 'multiple_node_id' AS node FROM {$this->t} WHERE donation_details IS NOT NULL AND swa_id = " . (int) $id, 'DB');
            if (!$cur) {
                return ['success' => false, 'message' => 'Donated asset not found.'];
            }
            $files = array_values(array_filter($files, 'is_array'));
            if (!$files || count($files) > 50) {
                return ['success' => false, 'message' => 'Send 1 to 50 documents.'];
            }
            foreach ($files as $i => $fl) {
                $name = trim((string) ($fl['document_name'] ?? ''));
                $link = trim((string) ($fl['link'] ?? ''));
                if ($name === '' || mb_strlen($name) > 225 || $link === '') {
                    return ['success' => false, 'message' => 'Document ' . ($i + 1) . ': a name (up to 225 characters) and a link are required.'];
                }
            }
            $by   = $userId ? (int) $userId : 'NULL';
            $node = strtolower(trim((string) ($cur[0]['node'] ?? '')));
            $new  = !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $node);
            App\Execute('BEGIN', 'DB');
            try {
                if ($new) {
                    $node = (string) App\ExecuteScalar('SELECT gen_random_uuid()::TEXT', 'DB');
                }
                foreach ($files as $fl) {
                    $row = App\ExecuteRow(
                        'INSERT INTO fims.ip_filemeta (document_name, link, created_by) VALUES (' . $this->q(trim((string) $fl['document_name'])) . ', ' . $this->q(trim((string) $fl['link'])) . ", {$by}) RETURNING id, node_id",
                        'DB'
                    );
                    if (empty($row['id'])) {
                        throw new \RuntimeException('Failed to save a document.');
                    }
                    App\Execute("INSERT INTO fims.file_attachments (multiple_node_id, file_node_id, created_by) VALUES (" . $this->q($node) . '::uuid, ' . $this->q((string) $row['node_id']) . "::uuid, {$by})", 'DB');
                }
                if ($new) {
                    App\Execute("UPDATE {$this->t} SET donation_details = donation_details || " . $this->jsonSql(['multiple_node_id' => $node]) . " WHERE swa_id = " . (int) $id, 'DB');
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
                throw $e;
            }

            return ['success' => true, 'message' => count($files) . ' document(s) added.', 'data' => ['multiple_node_id' => $node, 'saved' => count($files)]];
        } catch (\Exception $e) {
            App\LogError('InfraIarService::donatedAddDocuments ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the documents.'];
        }
    }

    /** Removes a donated asset that has no JEV (the add is undone when its JEV could not be created). */
    public function donatedDelete(int $id): void
    {
        App\Execute("DELETE FROM {$this->t} WHERE donation_details IS NOT NULL AND transfer_line IS NULL AND swa_id = " . (int) $id, 'DB');
    }

    /** One row of the donated assets list / read, with the fields the pages use. */
    private function donatedShape(array $r): array
    {
        $r      = $this->shape($r);
        $fa     = array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS);
        $en     = [];
        foreach ($r['entries'] as $x) {   // the donated asset = the fixed-asset debit row
            if (in_array((string) ($x['account_code'] ?? ''), $fa, true) && (float) ($x['debit'] ?? 0) > 0) {
                $en = $x;
                break;
            }
        }
        $amount = round((float) ($en['debit'] ?? 0), 2);
        $r['id']            = (int) $r['swa_id'];
        $r['amount']        = $amount;
        $r['account_code']  = $en['account_code'] ?? null;
        $r['account_title'] = $en['account_title'] ?? null;
        $r['submitted']     = !empty($r['transfer_jev_id']);
        $r['jev_status']    = $r['transfer_jev_status'] ?? null;
        $r['donated_date']  = $r['completion_date_revised'] ?? null;
        $r['rc_id']         = $r['donated_rc_id'] ?? null;

        return $r;
    }

    /** The donated assets list (IAR → Infrastructure → Donated Assets): search + paging. */
    public function donatedList(int $page = 1, int $limit = 10, string $search = '', string $rcId = ''): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            $where = 's.donation_details IS NOT NULL';
            if ($search !== '') {
                $where .= ' AND ' . $this->searchWhere($this->q('%' . $search . '%'));
            }
            if (trim($rcId) !== '') {   // filter: Regional Office/District Office (the office the donation was recorded for)
                $where .= " AND s.donation_details ->> 'rc_id' = " . $this->q(trim($rcId));
            }
            $limit  = max(1, $limit);
            $page   = max(1, $page);
            $offset = ($page - 1) * $limit;
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) {$this->from()} WHERE {$where}", 'DB');
            $rows   = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE {$where} ORDER BY s.swa_id DESC LIMIT {$limit} OFFSET {$offset}", 'DB') ?: [];

            return [
                'success'    => true,
                'data'       => array_map(fn ($r) => $this->donatedShape($r), $rows),
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** One donated asset with its documents (file_attachments). */
    public function donatedRead(int $id): array
    {
        if ($d = $this->deny('donated')) {
            return $d;
        }
        try {
            $rows = App\ExecuteRows('SELECT ' . self::COLS . " {$this->from()} WHERE s.donation_details IS NOT NULL AND s.swa_id = " . (int) $id, 'DB');
            if (!$rows) {
                return ['success' => false, 'message' => 'Donated asset not found.'];
            }
            $r = $this->donatedShape($rows[0]);
            $r['file_attachments'] = (new \PHPMaker2024\FIMS\Service\FileUploadServices())->attachmentsFor($r['multiple_node_id'] ?? null);

            return ['success' => true, 'data' => $r];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The default particulars of a donated asset's JEV. */
    private function donatedParticulars(array $r): string
    {
        return 'To record the donated asset ' . $r['swa_number'] . ' — ' . $r['project_name'] . ' from ' . $r['contractor'] . ' per Certification of Donation.';
    }

    /**
     * Validates the entry of a donated asset and builds its JEV payload (the book chosen in the form, the rows Debit the fixed-asset account / Credit Donations in Kind, the record's documents):
     * [payload, null] or [null, [message, httpCode]]. The debit side must be ONE permanent fixed-asset account (an MPLC account only for the MPLC book, and the other books never
     * use one); that account and its debit become the asset's account and cost.
     */
    public function prepareDonatedJev(int $id, array $body): array
    {
        $f = $this->donatedRead($id);
        if (empty($f['success'])) {
            return [null, [$f['message'], 404]];
        }
        $r = $f['data'];
        if ($r['submitted']) {
            return [null, ["This donated asset was already submitted as Journal Entry Voucher {$r['transfer_jev_no']}.", 409]];
        }
        if (empty($r['file_attachments'])) {
            return [null, ['Upload the Certification of Donation before submitting the Journal Entry Voucher (Actions → Edit).', 400]];
        }
        $bookId = trim((string) ($body['book_id'] ?? ''));
        $book   = ctype_digit($bookId) ? App\ExecuteRows('SELECT book_id, code FROM fims.books WHERE book_id = ' . (int) $bookId, 'DB') : [];
        if (!$book) {
            return [null, ['Choose the Book of Accounts.', 400]];
        }
        $mplc    = strtoupper((string) $book[0]['code']) === 'MPLC';
        $allowed = $mplc ? self::MPLC_FA_ACCOUNTS : self::FA_TAB_ACCOUNTS;
        $fa      = array_merge(self::FA_TAB_ACCOUNTS, self::MPLC_FA_ACCOUNTS);
        $assets  = [];
        foreach (is_array($body['lines'] ?? null) ? $body['lines'] : [] as $ln) {
            if ((float) ($ln['debit'] ?? 0) > 0 && in_array((string) ($ln['account_code'] ?? ''), $fa, true)) {
                $assets[] = $ln;
            }
        }
        if (count($assets) !== 1 || !in_array((string) $assets[0]['account_code'], $allowed, true)) {
            return [null, [$mplc ? 'For the MPLC book the donated asset must be ONE MPLC fixed-asset account (debit).' : 'The donated asset must be ONE permanent fixed-asset account (Building, Leased Assets Improvements, Land, Other Structure, Land Improvements) as a debit — an MPLC account is for the MPLC book only.', 400]];
        }
        $accts  = [(string) $assets[0]['account_code']];
        $amount = (float) $assets[0]['debit'];        $payload = [
            'jev_date'    => trim((string) ($body['jev_date'] ?? '')) ?: date('Y-m-d'),
            'book_id'     => (int) $bookId,
            'particulars' => trim((string) ($body['particulars'] ?? '')) ?: $this->donatedParticulars($r),
            'lines'       => $body['lines'],
            '_account'    => $accts[0], '_amount' => number_format($amount, 2, '.', ''),
        ];
        if (!empty($r['multiple_node_id'])) {
            $payload['multiple_node_id'] = (string) $r['multiple_node_id'];   // the Certification of Donation travels with the JEV
        }

        return [$payload, null];
    }

    /** Records the submitted JEV on the donated asset (transfer_line) and sets its category = the fixed-asset account, so the Fixed Assets page lists it once the JEV is approved. */
    public function linkDonatedJev(int $id, int $jevId, string $jevNo, string $account, string $amount, array $lines = []): void
    {
        $out = [];
        foreach ($lines as $l) {   // the other rows first, the fixed-asset debit last: shape() takes the LAST debit line as the account the asset was moved to
            if ((string) ($l['account_code'] ?? '') !== $account) {
                $out[] = ['account_code' => (string) $l['account_code'], 'debit' => number_format((float) ($l['debit'] ?? 0), 2, '.', ''), 'credit' => number_format((float) ($l['credit'] ?? 0), 2, '.', '')];
            }
        }
        $out[] = ['account_code' => $account, 'debit' => $amount, 'credit' => '0.00'];
        // the donation's own number is the reference number of its JEV (doc_ref_no), like the SWA number of an infrastructure record's
        App\Execute("UPDATE fims.journal_entry_vouchers j SET doc_ref_no = s.swa_number FROM {$this->t} s WHERE j.jev_id = " . (int) $jevId . " AND s.swa_id = " . (int) $id . " AND COALESCE(TRIM(j.doc_ref_no), '') = ''", 'DB');
        $t = [[
            'jev_id' => $jevId, 'jev_no' => $jevNo, 'jev_date' => date('Y-m-d'), 'amount' => $amount, 'from_account_code' => null,
            'lines' => $out,
        ]];        $title = (string) App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($account), 'DB');
        App\Execute("UPDATE {$this->t} SET transfer_line = " . $this->jsonSql($t) . ', category = ' . $this->q($account . ' - ' . $title) . ' WHERE donation_details IS NOT NULL AND swa_id = ' . (int) $id, 'DB');
    }
}
