<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Petty Cash Funds (fims.petty_cash_funds) — the PCF Registry behind
 * app/pages/pcf-page.php.
 *
 * A fund is ESTABLISHED for a Petty Cash Custodian, who must already be in the
 * Accountable Officer Registry (fims.accountable_officers): that registry is
 * the source of the custodian's basic information, so establishing a fund only
 * asks for what the registry does not already know —
 *
 *   Accountable Officer   picked from the registry (accountable_officer_id)
 *   Responsibility Center defaulted FROM the officer, overridable
 *   Fund Source           fims.type_of_fund (type_of_fund_id)
 *   Authorized Amount     authorized_amount
 *   Supporting Documents  multiple_node_id (an upload batch, same as a memo request)
 *
 * — and COPIES the rest (rc_id, coa_account_id, sl_code) onto the fund at
 * establishment. They are copies, not lookups: a fund keeps the office and the
 * GL/SL tagging it was established under even if the officer's registry row is
 * edited later. officerDefaults() is what the form reads to fill them in, and
 * create() applies the same defaults again server-side so a hand-made API call
 * lands the same values the form would have.
 *
 * APPROVAL — PREPARED, NOT WIRED UP. Every reviewed record in fims carries a
 * status_id into fims.settings_status (status_for here = 'petty_cash_fund',
 * seeded by "04 - seed_data/44") and writes a fims.status_change_log row on
 * each change; this service does all of that already. What it does NOT have is
 * a review chain: REVIEW_STEPS below is deliberately empty, so create() puts a
 * new fund straight into ACTIVE and there is nothing to approve. Switching the
 * approval on is a change to this file alone — see REVIEW_STEPS' own note. The
 * table, the statuses and the log are in place so that change needs no
 * migration.
 */
class PettyCashFundService
{
    private string $table = 'fims.petty_cash_funds';
    private string $tableOfficer = 'fims.accountable_officers';
    private string $tableRc = 'fims.responsibility_code';
    private string $tableTypeOfFund = 'fims.type_of_fund';
    private string $tableStatus = 'fims.settings_status';
    private string $tableCoa = 'fims.chart_of_accounts';
    private string $tableAllocation = 'fims.budget_allocation';

    /** This module's rows in fims.settings_status and fims.status_change_log. */
    public const STATUS_FOR = 'petty_cash_fund';

    /** Status codes seeded for STATUS_FOR — the only values status_id ever resolves to. */
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_FOR_APPROVAL = 'FOR_APPROVAL';
    public const STATUS_RETURNED = 'RETURNED';
    public const STATUS_ACTIVE = 'ACTIVE';
    /** The custodian has confirmed receiving the fund's money — the only status Petty Cash Vouchers can be recorded against. */
    public const STATUS_ACKNOWLEDGED = 'ACKNOWLEDGED';
    public const STATUS_CLOSED = 'CLOSED';

    /**
     * The review chain, EMPTY ON PURPOSE — there is no approval process for a PCF yet, so an
     * established fund is ACTIVE immediately (statusOnCreate()). The shape is the one
     * BudgetAllocationService::REVIEW_STEPS uses, keyed by the status a record is IN:
     *
     *   self::STATUS_FOR_APPROVAL => ['actor' => 'Chief Accountant', 'next' => self::STATUS_ACTIVE,
     *                                 'return' => self::STATUS_RETURNED],
     *
     * Fill this in and statusOnCreate() starts a fund at DRAFT / FOR_APPROVAL instead, process()
     * below starts enforcing it, and the page's Actions menu grows Approve / Return — no schema
     * change, because every status it could name is already seeded.
     */
    private const REVIEW_STEPS = [];

    /** Name shown in the UI; also what the list's Fund Source column reads. */
    private const FULL_NAME_SQL = "trim(both ', ' from
        concat_ws(', ', nullif(trim(ao.last_name), ''),
            trim(concat_ws(' ', nullif(trim(ao.first_name), ''), nullif(trim(ao.middle_name), ''), nullif(trim(ao.suffix), ''))))
    )";

    private const LIST_COLUMNS = 'pcf.petty_cash_fund_id, pcf.pcf_number, pcf.accountable_officer_id,
        pcf.rc_id, pcf.type_of_fund_id, pcf.authorized_amount, pcf.purpose, pcf.coa_account_id,
        pcf.sl_code, pcf.status_id, pcf.remarks, pcf.multiple_node_id, pcf.allocation_id, pcf.created_by,
        pcf.created_at, pcf.updated_at';

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    /** NULL for a blank/non-numeric value, so an optional FK is left unset rather than cast to 0. */
    private function intOrNull(mixed $v): ?int
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' || !is_numeric($v) ? null : (int) $v;
    }

    private function sqlIntOrNull(mixed $v): string
    {
        $n = $this->intOrNull($v);

        return $n === null ? 'NULL' : (string) $n;
    }

    private function sqlStrOrNull(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? 'NULL' : $this->str($s);
    }

    /** The joins every read shares — the officer, their office, the fund source and the status. */
    private function fromJoinSql(): string
    {
        return "FROM {$this->table} pcf
                JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                LEFT JOIN {$this->tableRc} rc ON rc.rc_id = pcf.rc_id
                LEFT JOIN {$this->tableTypeOfFund} tf ON tf.type_of_fund_id = pcf.type_of_fund_id
                LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                LEFT JOIN {$this->tableCoa} coa ON coa.account_id = pcf.coa_account_id
                LEFT JOIN {$this->tableCoa} slc ON slc.account_id = pcf.sl_code
                LEFT JOIN {$this->tableAllocation} rfa ON rfa.allocation_id = pcf.allocation_id AND rfa.deleted_at IS NULL";
    }

    /**
     * coa_account_code/_title resolve the FUND's own coa_account_id (the copy taken at
     * establishment), not the officer's current one — so the modal shows the account the fund is
     * actually tagged with even after the officer's registry row has moved on.
     */
    private function selectColumnsSql(): string
    {
        return self::LIST_COLUMNS . ', ' . self::FULL_NAME_SQL . " AS officer_name,
                ao.rc_id AS officer_rc_id, ao.status AS officer_status,
                rc.rc_code, rc.rc_name,
                tf.name AS fund_source_name,
                st.name AS status_name, st.status_code, st.color AS status_color,
                coa.account_code AS coa_account_code, coa.account_title AS coa_account_title,
                slc.account_code AS sl_account_code, slc.account_title AS sl_account_title,
                rfa.request_referrence_no AS rfa_reference_no, rfa.allocation_number AS rfa_number,
                (SELECT dv.dv_id FROM fims.disbursement_vouchers dv
                   LEFT JOIN fims.settings_status dvst ON dvst.id = dv.status_id
                  WHERE pcf.allocation_id IS NOT NULL AND pcf.allocation_id = ANY(dv.rfa_allocation_ids)
                    AND dv.admin_fee_id IS NULL AND COALESCE(dvst.name, '') <> 'CANCELLED'
                  ORDER BY dv.dv_id DESC LIMIT 1) AS dv_id,
                (SELECT dv.dv_no FROM fims.disbursement_vouchers dv
                   LEFT JOIN fims.settings_status dvst ON dvst.id = dv.status_id
                  WHERE pcf.allocation_id IS NOT NULL AND pcf.allocation_id = ANY(dv.rfa_allocation_ids)
                    AND dv.admin_fee_id IS NULL AND COALESCE(dvst.name, '') <> 'CANCELLED'
                  ORDER BY dv.dv_id DESC LIMIT 1) AS dv_no,
                -- Acknowledgement lives in fims.status_change_log (status 'ACKNOWLEDGED'): when / who / remarks come from there.
                (SELECT l.changed_at FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED' ORDER BY l.status_change_log_id DESC LIMIT 1) AS acknowledged_at,
                (SELECT l.changed_by FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED' ORDER BY l.status_change_log_id DESC LIMIT 1) AS acknowledged_by,
                (SELECT l.remarks FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED' ORDER BY l.status_change_log_id DESC LIMIT 1) AS acknowledgement_remarks,
                pcf.acknowledged_amount,
                (SELECT dv.dv_id FROM fims.disbursement_vouchers dv
                   JOIN fims.settings_status dvst ON dvst.id = dv.status_id AND dvst.name = 'RELEASED'
                  WHERE pcf.allocation_id IS NOT NULL AND pcf.allocation_id = ANY(dv.rfa_allocation_ids) AND dv.admin_fee_id IS NULL
                  ORDER BY dv.dv_id DESC LIMIT 1) AS funding_dv_id,
                (SELECT dv.net_amount FROM fims.disbursement_vouchers dv
                   JOIN fims.settings_status dvst ON dvst.id = dv.status_id AND dvst.name = 'RELEASED'
                  WHERE pcf.allocation_id IS NOT NULL AND pcf.allocation_id = ANY(dv.rfa_allocation_ids) AND dv.admin_fee_id IS NULL
                  ORDER BY dv.dv_id DESC LIMIT 1) AS funding_amount,
                CASE WHEN EXISTS (SELECT 1 FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED') THEN 'ACKNOWLEDGED'
                     WHEN EXISTS (SELECT 1 FROM fims.disbursement_vouchers dv
                                    JOIN fims.settings_status dvst ON dvst.id = dv.status_id AND dvst.name = 'RELEASED'
                  WHERE pcf.allocation_id IS NOT NULL AND pcf.allocation_id = ANY(dv.rfa_allocation_ids) AND dv.admin_fee_id IS NULL)
                          THEN 'FOR_ACKNOWLEDGEMENT'
                     ELSE 'AWAITING_FUNDING' END AS ack_state";
    }

    /**
     * Looked up by CODE each time rather than hardcoding an id — the id a seed row lands on depends
     * on insert order (same approach as BudgetAllocationService::getStatusIdByName()).
     */
    private function statusIdByCode(string $code): ?int
    {
        $row = App\ExecuteRow(
            "SELECT id FROM {$this->tableStatus}
              WHERE status_for = " . $this->str(self::STATUS_FOR) . '
                AND status_code = ' . $this->str($code),
            'DB'
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    /**
     * The status a newly established fund starts in. With no review chain (REVIEW_STEPS empty) a
     * fund is ACTIVE at once; the moment a chain exists, the first step's own status is where a new
     * fund belongs instead.
     */
    private function statusOnCreate(): string
    {
        return self::REVIEW_STEPS === [] ? self::STATUS_ACTIVE : (string) array_key_first(self::REVIEW_STEPS);
    }

    /** Every status defined for this module — the page's Status filter and the Close action read it. */
    public function fetchStatuses(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT id, status_code, name, color FROM {$this->tableStatus}
                  WHERE status_for = " . $this->str(self::STATUS_FOR) . ' ORDER BY id',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::fetchStatuses ' . $e->getMessage());

            return $this->fail('Failed to load petty cash fund statuses.');
        }
    }

    /**
     * What the establishment form fills in from the Accountable Officer Registry the moment an
     * officer is picked — the "some information may be automatically retrieved" part of the flow.
     * Read-only: nothing here is written by this call.
     */
    public function officerDefaults(int|string $officerId): array
    {
        try {
            $id = (int) $officerId;
            $row = App\ExecuteRow(
                'SELECT ao.accountable_officer_id, ' . self::FULL_NAME_SQL . " AS officer_name,
                        ao.rc_id, ao.coa_account_id, ao.sl_code, ao.status,
                        -- The officer's bonded accountability, which the form uses as the Authorized
                        -- Amount. The column lives on accountable_officers itself — the Fidelity Bond
                        -- module adds it there ('01 - table/42 - fims_fidelity_bond.sql'), so there is
                        -- no bond table to join. NOT NULL DEFAULT 0: an officer with no bond on record
                        -- reads 0.00, which the form reports rather than silently filling in as a limit.
                        ao.accountability_amount,
                        rc.rc_code, rc.rc_name,
                        coa.account_code AS coa_account_code, coa.account_title AS coa_account_title
                 FROM {$this->tableOfficer} ao
                 LEFT JOIN {$this->tableRc} rc ON rc.rc_id = ao.rc_id
                 LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = ao.coa_account_id
                 WHERE ao.accountable_officer_id = {$id}",
                'DB'
            );
            if (!$row) {
                return $this->fail("Accountable officer #{$id} was not found in the registry.");
            }

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::officerDefaults ' . $e->getMessage());

            return $this->fail('Failed to read the accountable officer.');
        }
    }

    /**
     * The registry list. Filters: search (PCF number, officer, office), status_id, status_code,
     * rc_id, type_of_fund_id. $page null = every matching row (no pagination).
     *
     * `summary` counts across EVERY matching row, not just this page, so the KPI cards agree with
     * the filters rather than with whatever happens to be on screen.
     */
    public function fetchAll(?int $page = 1, int $limit = 15, array $filters = []): array
    {
        try {
            $where = ['pcf.deleted_at IS NULL'];

            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $s = $this->str('%' . $search . '%');
                $where[] = '(pcf.pcf_number ILIKE ' . $s . ' OR ' . self::FULL_NAME_SQL . ' ILIKE ' . $s
                    . ' OR rc.rc_code ILIKE ' . $s . ' OR rc.rc_name ILIKE ' . $s . ' OR pcf.purpose ILIKE ' . $s . ')';
            }
            if (($statusId = $this->intOrNull($filters['status_id'] ?? null)) !== null) {
                $where[] = "pcf.status_id = {$statusId}";
            }
            $statusCode = trim((string) ($filters['status_code'] ?? ''));
            if ($statusCode !== '') {
                // one code, or several comma-separated (e.g. ACTIVE,ACKNOWLEDGED)
                $codes = array_filter(array_map('trim', explode(',', strtoupper($statusCode))));
                $where[] = 'st.status_code IN (' . implode(', ', array_map(fn ($c) => $this->str($c), $codes)) . ')';
            }
            $rcId = trim((string) ($filters['rc_id'] ?? ''));
            if ($rcId !== '') {
                $where[] = 'pcf.rc_id = ' . $this->str($rcId);
            }
            if (($fundId = $this->intOrNull($filters['type_of_fund_id'] ?? null)) !== null) {
                $where[] = "pcf.type_of_fund_id = {$fundId}";
            }
            if (!empty($filters['acknowledged'])) {
                $where[] = "EXISTS (SELECT 1 FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED')";
            }
            if (($officerId = $this->intOrNull($filters['accountable_officer_id'] ?? null)) !== null) {
                $where[] = "pcf.accountable_officer_id = {$officerId}";
            }
            $whereSql = implode(' AND ', $where);

            $total = (int) App\ExecuteScalar(
                'SELECT COUNT(*) ' . $this->fromJoinSql() . " WHERE {$whereSql}",
                'DB'
            );

            // Across every matching row — see the method docblock.
            $summary = App\ExecuteRow(
                "SELECT COUNT(*) FILTER (WHERE st.status_code IN ('ACTIVE', 'ACKNOWLEDGED')) AS active,
                        COUNT(*) FILTER (WHERE st.status_code = 'FOR_APPROVAL') AS for_approval,
                        COUNT(*) FILTER (WHERE st.status_code = 'CLOSED')       AS closed,
                        COALESCE(SUM(pcf.authorized_amount) FILTER (WHERE st.status_code IN ('ACTIVE', 'ACKNOWLEDGED')), 0) AS authorized_total
                 " . $this->fromJoinSql() . " WHERE {$whereSql}",
                'DB'
            ) ?: [];

            $sql = 'SELECT ' . $this->selectColumnsSql() . ' ' . $this->fromJoinSql()
                . " WHERE {$whereSql} ORDER BY pcf.petty_cash_fund_id DESC";

            if ($page !== null) {
                $limit = $limit > 0 ? $limit : 15;
                $page = $page > 0 ? $page : 1;
                $offset = ($page - 1) * $limit;
                $sql .= " LIMIT {$limit} OFFSET {$offset}";
            }

            $rows = App\ExecuteRows($sql, 'DB') ?: [];

            return [
                'success' => true,
                'data' => $rows,
                'summary' => $summary,
                'pagination' => $page === null ? null : [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => $total,
                    'last_page' => $limit > 0 ? (int) ceil($total / $limit) : 1,
                ],
            ];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::fetchAll ' . $e->getMessage());

            return $this->fail('Failed to load petty cash funds.');
        }
    }

    /** One fund, plus its supporting documents (file_attachments[], same shape a memo request returns). */
    public function fetchById(int|string $id): array
    {
        try {
            $id = (int) $id;
            $row = App\ExecuteRow(
                'SELECT ' . $this->selectColumnsSql() . ', ao.coa_account_id AS officer_coa_account_id '
                . $this->fromJoinSql() . " WHERE pcf.petty_cash_fund_id = {$id} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash fund #{$id} not found.");
            }

            $row['file_attachments'] = (new FileUploadServices())->attachmentsFor($row['multiple_node_id'] ?? null);

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::fetchById ' . $e->getMessage());

            return $this->fail('Failed to load the petty cash fund.');
        }
    }

    /**
     * PCF-<year>-<0001>, counting within the year only, so each year starts at 0001 again. Called
     * inside create()'s transaction and takes the same advisory lock pattern the allocation numbers
     * use, so two establishments at once cannot read the same "last series".
     */
    private function nextPcfNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.petty_cash_funds.pcf_number'))", 'DB');

        $year = date('Y');
        $prefix = "PCF-{$year}-";
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(pcf_number FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(pcf_number FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->table} WHERE LEFT(pcf_number, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Shared by create() and update(): everything that must be true of a fund's own fields. */
    private function validate(array $b, bool $isCreate): ?string
    {
        if ($isCreate && $this->intOrNull($b['accountable_officer_id'] ?? null) === null) {
            return 'An accountable officer is required — pick the Petty Cash Custodian from the registry.';
        }
        if (array_key_exists('authorized_amount', $b)) {
            $amount = trim((string) ($b['authorized_amount'] ?? ''));
            if ($amount === '' || !is_numeric(str_replace(',', '', $amount))) {
                return 'Authorized amount is required and must be a number.';
            }
            if ((float) str_replace(',', '', $amount) <= 0) {
                return 'Authorized amount must be greater than zero.';
            }
        } elseif ($isCreate) {
            return 'Authorized amount is required.';
        }

        return null;
    }

    /**
     * ONE CUSTODIAN, ONE FUND. Does this officer already hold a petty cash fund?
     *
     * "Holds" means a row that is neither deleted NOR Closed — closing a fund hands the officer back,
     * so they can be given a new one. $exceptFundId skips one fund, which is what makes editing a
     * fund work: its own custodian must not count as a clash with itself.
     *
     * The picker is filtered by the same rule server-side (GET /accountable-officers/all
     * ?without_petty_cash_fund=1); this is the gate behind it.
     */
    private function officerHasFund(int $officerId, ?int $exceptFundId = null): bool
    {
        $except = $exceptFundId !== null ? " AND pcf.petty_cash_fund_id <> {$exceptFundId}" : '';

        return (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->table} pcf
             LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
             WHERE pcf.accountable_officer_id = {$officerId}
               AND pcf.deleted_at IS NULL
               AND COALESCE(st.status_code, '') <> '" . self::STATUS_CLOSED . "'{$except}",
            'DB'
        ) > 0;
    }

    /**
     * THE CEILING RULE, in one place: a fund may never authorise more than its custodian is
     * accountable for (fims.accountable_officers.accountability_amount, the column the Fidelity Bond
     * module adds to the registry). Returns the refusal, or null when the amount is within it.
     *
     * A 0 ceiling is refused outright rather than treated as "no limit" — nothing can be authorised
     * against nothing. Normally unreachable, since an officer with no accountability is not offered
     * in the picker and is refused by create(); it bites on an EXISTING fund whose officer was
     * zeroed in the registry afterwards, where refusing is still the right answer.
     */
    private function ceilingError(array $officer, float $amount): ?string
    {
        $ceiling = (float) ($officer['accountability_amount'] ?? 0);
        if ($ceiling <= 0) {
            return 'That accountable officer has no accountability amount on record. '
                . 'Set it in the Accountable Officer Registry before establishing a fund for them.';
        }
        if ($amount > $ceiling) {
            return 'Authorized amount (' . number_format($amount, 2) . ") cannot exceed the custodian's accountability of "
                . number_format($ceiling, 2) . '.';
        }

        return null;
    }

    /**
     * The officer exists, is still ACTIVE in the registry, and has an accountability amount — the
     * same two rules the custodian picker is filtered by (GET /accountable-officers/all
     * ?status=ACTIVE&with_accountability=1), enforced again here because that picker is only a
     * convenience and this is the gate.
     */
    private function validateOfficer(int $officerId): ?array
    {
        $row = App\ExecuteRow(
            "SELECT accountable_officer_id, rc_id, coa_account_id, sl_code, accountability_amount,
                    COALESCE(status, 'ACTIVE') AS status
             FROM {$this->tableOfficer} WHERE accountable_officer_id = {$officerId}",
            'DB'
        );
        if (!$row) {
            return null;
        }

        return $row;
    }

    /**
     * Establish a fund. The officer's registry row supplies rc_id / coa_account_id / sl_code unless
     * the caller sent its own — the same defaulting the form does, applied again here so the API is
     * consistent on its own.
     */
    public function create(array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            if ($err = $this->validate($body, true)) {
                return $this->fail($err);
            }

            $officerId = (int) $this->intOrNull($body['accountable_officer_id']);
            $officer = $this->validateOfficer($officerId);
            if ($officer === null) {
                return $this->fail("Accountable officer #{$officerId} was not found in the registry.");
            }
            if (strtoupper((string) $officer['status']) !== 'ACTIVE') {
                return $this->fail('That accountable officer is inactive in the registry — reactivate them before establishing a fund.');
            }
            if ($this->officerHasFund($officerId)) {
                return $this->fail('That accountable officer already holds a petty cash fund. '
                    . 'Close the existing fund before establishing another one for them.');
            }

            $statusId = $this->statusIdByCode($this->statusOnCreate());
            if ($statusId === null) {
                return $this->fail('The petty cash fund statuses are not set up in the database yet. '
                    . 'Ask an administrator to run the SQL installer (node install_system.js --sql-only).');
            }

            // Copied from the officer when the caller did not say otherwise — see the class docblock.
            $rcId = trim((string) ($body['rc_id'] ?? '')) !== '' ? $body['rc_id'] : ($officer['rc_id'] ?? null);
            $coaId = trim((string) ($body['coa_account_id'] ?? '')) !== '' ? $body['coa_account_id'] : ($officer['coa_account_id'] ?? null);
            $slCode = trim((string) ($body['sl_code'] ?? '')) !== '' ? $body['sl_code'] : ($officer['sl_code'] ?? null);
            $amount = (float) str_replace(',', '', (string) $body['authorized_amount']);
            // The gate the picker only hints at: no accountability, no fund — and never more than it.
            if ($err = $this->ceilingError($officer, $amount)) {
                return $this->fail($err);
            }
            // Normally absent on create — the page saves the fund first, then PATCHes the upload
            // batch on, so a failed save can't leave orphaned file rows behind.
            $nodeSql = $this->sqlStrOrNull($body['multiple_node_id'] ?? null);
            $nodeSql = $nodeSql === 'NULL' ? 'NULL' : $nodeSql . '::uuid';

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            $pcfNumber = $this->nextPcfNumber();

            $row = App\ExecuteRow(
                "INSERT INTO {$this->table}
                    (pcf_number, accountable_officer_id, rc_id, type_of_fund_id, authorized_amount, purpose,
                     coa_account_id, sl_code, status_id, multiple_node_id, created_by)
                 VALUES (" . $this->str($pcfNumber) . ", {$officerId}, " . $this->sqlStrOrNull($rcId) . ', '
                     . $this->sqlIntOrNull($body['type_of_fund_id'] ?? null) . ", {$amount}, "
                     . $this->sqlStrOrNull($body['purpose'] ?? null) . ', '
                     . $this->sqlStrOrNull($coaId) . ', ' . $this->sqlStrOrNull($slCode) . ", {$statusId}, "
                     . $nodeSql . ', ' . ($userId !== null ? (int) $userId : 'NULL') . ')
                 RETURNING petty_cash_fund_id, pcf_number',
                'DB'
            );
            if (!$row) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail('Failed to establish the petty cash fund.');
            }

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            $newId = (int) $row['petty_cash_fund_id'];
            GlobalService::logStatusChange(self::STATUS_FOR, $newId, $this->statusOnCreate(), $userId);

            return [
                'success' => true,
                'message' => "Petty cash fund {$row['pcf_number']} established.",
                'petty_cash_fund_id' => $newId,
                'pcf_number' => $row['pcf_number'],
            ];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashFundService::create ' . $e->getMessage());

            return $this->fail('Failed to establish the petty cash fund.');
        }
    }

    /**
     * PATCH semantics — only the keys sent are changed. pcf_number and created_by are never
     * writable; status_id moves through changeStatus() instead, so a plain edit can't skip a
     * review chain once one exists.
     */
    public function update(int|string $id, array $body, ?int $userId = null): array
    {
        try {
            $id = (int) $id;
            $current = App\ExecuteRow(
                "SELECT petty_cash_fund_id, accountable_officer_id, authorized_amount
                 FROM {$this->table} WHERE petty_cash_fund_id = {$id} AND deleted_at IS NULL",
                'DB'
            );
            if (!$current) {
                return $this->fail("Petty cash fund #{$id} not found.");
            }
            if ($err = $this->validate($body, false)) {
                return $this->fail($err);
            }

            $set = [];
            if (array_key_exists('accountable_officer_id', $body)) {
                $officerId = $this->intOrNull($body['accountable_officer_id']);
                if ($officerId === null || $this->validateOfficer($officerId) === null) {
                    return $this->fail('That accountable officer was not found in the registry.');
                }
                // One custodian, one fund — except this fund itself, so re-saving without changing
                // the officer is not treated as a clash with the row being edited.
                if ($this->officerHasFund($officerId, $id)) {
                    return $this->fail('That accountable officer already holds a petty cash fund. '
                        . 'Close the existing fund before moving this one to them.');
                }
                $set[] = "accountable_officer_id = {$officerId}";
            }

            // The ceiling again, against whichever officer and amount the fund will END UP with.
            // Both sides matter: raising the amount can break it, and so can moving the fund to a
            // custodian accountable for less than it already authorises — checking only the amount
            // would let that second case straight through. Skipped only when this PATCH touches
            // neither (a purpose or document-only edit cannot break a rule it does not involve).
            if (array_key_exists('authorized_amount', $body) || array_key_exists('accountable_officer_id', $body)) {
                $effectiveOfficerId = array_key_exists('accountable_officer_id', $body)
                    ? (int) $this->intOrNull($body['accountable_officer_id'])
                    : (int) $current['accountable_officer_id'];
                $effectiveAmount = array_key_exists('authorized_amount', $body)
                    ? (float) str_replace(',', '', (string) $body['authorized_amount'])
                    : (float) $current['authorized_amount'];

                $officer = $this->validateOfficer($effectiveOfficerId);
                if ($officer === null) {
                    return $this->fail('That accountable officer was not found in the registry.');
                }
                if ($err = $this->ceilingError($officer, $effectiveAmount)) {
                    return $this->fail($err);
                }
            }
            if (array_key_exists('rc_id', $body)) {
                $set[] = 'rc_id = ' . $this->sqlStrOrNull($body['rc_id']);
            }
            if (array_key_exists('type_of_fund_id', $body)) {
                $set[] = 'type_of_fund_id = ' . $this->sqlIntOrNull($body['type_of_fund_id']);
            }
            if (array_key_exists('authorized_amount', $body)) {
                $set[] = 'authorized_amount = ' . (float) str_replace(',', '', (string) $body['authorized_amount']);
            }
            if (array_key_exists('purpose', $body)) {
                $set[] = 'purpose = ' . $this->sqlStrOrNull($body['purpose']);
            }
            if (array_key_exists('coa_account_id', $body)) {
                $set[] = 'coa_account_id = ' . $this->sqlStrOrNull($body['coa_account_id']);
            }
            if (array_key_exists('sl_code', $body)) {
                $set[] = 'sl_code = ' . $this->sqlStrOrNull($body['sl_code']);
            }
            if (array_key_exists('remarks', $body)) {
                $set[] = 'remarks = ' . $this->sqlStrOrNull($body['remarks']);
            }
            // The RFA this fund was established by — written by the memo request page once the RFA raised
            // from "Create RFA" actually saves (mrq_onMemoSaved()), never typed by anyone. Checked to be a
            // real, live allocation so a bad id cannot be parked on the fund; null clears the link.
            if (array_key_exists('allocation_id', $body)) {
                $allocationId = $this->intOrNull($body['allocation_id']);
                if ($allocationId !== null) {
                    $exists = (int) App\ExecuteScalar(
                        "SELECT COUNT(*) FROM {$this->tableAllocation}
                          WHERE allocation_id = {$allocationId} AND deleted_at IS NULL",
                        'DB'
                    );
                    if (!$exists) {
                        return $this->fail("Memo request #{$allocationId} was not found.");
                    }
                }
                $set[] = 'allocation_id = ' . ($allocationId === null ? 'NULL' : (string) $allocationId);
            }
            if (array_key_exists('multiple_node_id', $body)) {
                $node = $this->sqlStrOrNull($body['multiple_node_id']);
                $set[] = 'multiple_node_id = ' . ($node === 'NULL' ? 'NULL' : $node . '::uuid');
            }

            if (!$set) {
                return $this->fail('Nothing to update.');
            }
            $set[] = 'updated_at = CURRENT_TIMESTAMP';

            App\Execute(
                "UPDATE {$this->table} SET " . implode(', ', $set) . " WHERE petty_cash_fund_id = {$id}",
                'DB'
            );

            return ['success' => true, 'message' => 'Petty cash fund updated.', 'petty_cash_fund_id' => $id];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::update ' . $e->getMessage());

            return $this->fail('Failed to update the petty cash fund.');
        }
    }

    /**
     * Move a fund to another status, by status CODE. The ONLY way status_id changes.
     *
     * With REVIEW_STEPS empty this is just the Close / re-Activate switch the registry offers. Once
     * a chain is defined, this is where it gets enforced — the $step lookup below is already shaped
     * for it: refuse a move the current status does not allow, require remarks on a Return, and so
     * on, exactly as BudgetAllocationService::process() does.
     */
    public function changeStatus(int|string $id, string $statusCode, ?int $userId = null, ?string $remarks = null): array
    {
        try {
            $id = (int) $id;
            $statusCode = strtoupper(trim($statusCode));

            $row = App\ExecuteRow(
                "SELECT pcf.petty_cash_fund_id, st.status_code
                 FROM {$this->table} pcf
                 LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE pcf.petty_cash_fund_id = {$id} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash fund #{$id} not found.");
            }

            // Re-activating a fund that was already acknowledged puts it back to Acknowledged, not to Active (it was received already).
            if ($statusCode === self::STATUS_ACTIVE && (int) App\ExecuteScalar("SELECT COUNT(*) FROM fims.status_change_log WHERE status_for = " . $this->str(self::STATUS_FOR) . " AND record_id = '{$id}' AND status = 'ACKNOWLEDGED'", 'DB') > 0) {
                $statusCode = self::STATUS_ACKNOWLEDGED;
            }
            if ($statusCode === self::STATUS_CLOSED || $statusCode === self::STATUS_FOR_CLOSURE) {
                return $this->fail('A fund is closed through a closure request (Fund Closure) — it needs a reason, an authority document and approval.');
            }
            $targetId = $this->statusIdByCode($statusCode);
            if ($targetId === null) {
                return $this->fail("\"{$statusCode}\" is not a status defined for petty cash funds.");
            }

            // No chain yet -> every move is allowed. The moment REVIEW_STEPS has entries, only the
            // move the CURRENT status permits is (its 'next' or its 'return').
            $step = self::REVIEW_STEPS[(string) ($row['status_code'] ?? '')] ?? null;
            if (self::REVIEW_STEPS !== [] && $step !== null
                && !in_array($statusCode, [$step['next'] ?? '', $step['return'] ?? ''], true)) {
                return $this->fail("A fund that is {$row['status_code']} cannot be moved to {$statusCode}.");
            }

            $set = ["status_id = {$targetId}", 'updated_at = CURRENT_TIMESTAMP'];
            $remarks = is_string($remarks) ? trim($remarks) : '';
            if ($remarks !== '') {
                $set[] = 'remarks = ' . $this->str($remarks);
            }

            App\Execute(
                "UPDATE {$this->table} SET " . implode(', ', $set) . " WHERE petty_cash_fund_id = {$id}",
                'DB'
            );
            GlobalService::logStatusChange(self::STATUS_FOR, $id, $statusCode, $userId, $remarks ?: null);

            return ['success' => true, 'message' => 'Petty cash fund status updated.', 'status_code' => $statusCode];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::changeStatus ' . $e->getMessage());

            return $this->fail('Failed to change the petty cash fund status.');
        }
    }

    /**
     * The custodian confirms they received the fund's money. Allowed once the Disbursement Voucher raised against the fund's
     * RFA is RELEASED (the fund is "for acknowledgement"), and only once. Records who/when/how much; PCVs can be recorded
     * against the fund only after this (PettyCashVoucherService::create()).
     */
    public function acknowledge(int|string $id, array $body, ?int $userId = null): array
    {
        try {
            $id  = (int) $id;
            $row = App\ExecuteRow(
                'SELECT ' . $this->selectColumnsSql() . ' ' . $this->fromJoinSql() . " WHERE pcf.petty_cash_fund_id = {$id} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash fund #{$id} not found.");
            }
            if (strtoupper((string) $row['status_code']) !== 'ACTIVE') {
                return $this->fail('Only an Active fund can be acknowledged.');
            }
            if ($row['ack_state'] === 'ACKNOWLEDGED') {
                return $this->fail('This fund has already been acknowledged.');
            }
            if ($row['ack_state'] !== 'FOR_ACKNOWLEDGEMENT') {
                return $this->fail("This fund hasn't been funded yet — its Disbursement Voucher must be Released first.");
            }
            $remarks = trim((string) ($body['remarks'] ?? ''));
            // What was acknowledged (amount / funding DV), then the acknowledgement itself — written straight to fims.status_change_log
            // (not GlobalService::logStatusChange(), which swallows a failed insert) because that row IS the acknowledgement: no row, no PCVs.
            $ackStatusId = $this->statusIdByCode(self::STATUS_ACKNOWLEDGED);
            if ($ackStatusId === null) {
                return $this->fail('The Acknowledged status is not set up yet — run seed 50 - petty_cash_fund_acknowledged_status.sql.');
            }
            App\Execute(
                "UPDATE {$this->table} SET status_id = {$ackStatusId}, acknowledged_amount = " . (float) $row['funding_amount']
                . ', acknowledged_dv_id = ' . (int) $row['funding_dv_id']
                . ", updated_at = CURRENT_TIMESTAMP WHERE petty_cash_fund_id = {$id}",
                'DB'
            );
            App\Execute(
                'INSERT INTO fims.status_change_log (status_for, record_id, status, remarks, changed_by, changed_at) VALUES ('
                . $this->str(self::STATUS_FOR) . ', ' . $this->str((string) $id) . ", 'ACKNOWLEDGED', " . $this->sqlStrOrNull($remarks) . ', '
                . ($userId !== null && $userId > 0 ? $userId : 'NULL') . ', CURRENT_TIMESTAMP)',
                'DB'
            );

            return ['success' => true, 'message' => 'Receipt of the fund acknowledged — you can now record Petty Cash Vouchers.'];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::acknowledge ' . $e->getMessage());

            return $this->fail('Failed to acknowledge the petty cash fund.');
        }
    }

    // ───────────────────────── Fund closure (PCF Management) ─────────────────────────
    // select a fund -> closure request (reason + authority document; the fund becomes FOR_CLOSURE, which stops new PCVs and ordinary
    // cash releases) -> review: approve (fund CLOSED) or reject (fund back to the status it had). Table: "01 - table/66".

    public const STATUS_FOR_CLOSURE = 'FOR_CLOSURE';

    private string $tableClosure = 'fims.petty_cash_fund_closures';

    /** CLS-<year>-<0001>, counted within the year; call inside the request's transaction. */
    private function nextClosureNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.petty_cash_fund_closures.closure_no'))", 'DB');

        $prefix = 'CLS-' . date('Y') . '-';
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(closure_no FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(closure_no FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->tableClosure} WHERE LEFT(closure_no, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Closure requests, newest first — every fund's, or one fund's (petty_cash_fund_id). Each carries its authority documents. */
    public function fetchClosures(?int $fundId = null): array
    {
        try {
            $where = $fundId ? 'c.petty_cash_fund_id = ' . (int) $fundId : 'TRUE';
            $rows = App\ExecuteRows(
                "SELECT c.closure_id, c.closure_no, c.petty_cash_fund_id, c.reason, c.multiple_node_id, c.status, c.previous_status_code,
                        (SELECT l.changed_at FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_closure' AND l.record_id = c.closure_id::text AND l.status = 'PENDING' ORDER BY l.status_change_log_id LIMIT 1) AS requested_at,
                        (SELECT l.changed_by FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_closure' AND l.record_id = c.closure_id::text AND l.status = 'PENDING' ORDER BY l.status_change_log_id LIMIT 1) AS requested_by,
                        (SELECT l.changed_at FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_closure' AND l.record_id = c.closure_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS reviewed_at,
                        (SELECT l.changed_by FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_closure' AND l.record_id = c.closure_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS reviewed_by,
                        (SELECT l.remarks FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_closure' AND l.record_id = c.closure_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS review_remarks,
                        pcf.pcf_number, pcf.authorized_amount, " . self::FULL_NAME_SQL . " AS officer_name,
                        st.status_code AS fund_status_code, st.name AS fund_status_name
                 FROM {$this->tableClosure} c
                 JOIN {$this->table} pcf ON pcf.petty_cash_fund_id = c.petty_cash_fund_id
                 JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE {$where}
                 ORDER BY c.closure_id DESC",
                'DB'
            ) ?: [];

            $files = new FileUploadServices();
            foreach ($rows as &$r) {
                $r['file_attachments'] = $files->attachmentsFor($r['multiple_node_id'] ?? null);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::fetchClosures ' . $e->getMessage());

            return $this->fail('Failed to load the closure requests.');
        }
    }

    /**
     * Step 2 of the closure flow. Body: { reason, multiple_node_id (the authority document batch) }. The fund must be Active /
     * Acknowledged and have no pending request; it is moved to FOR_CLOSURE and its previous status is kept for a rejection.
     */
    public function requestClosure(int|string $fundId, array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $fundId = (int) $fundId;
            $reason = trim((string) ($body['reason'] ?? ''));
            $node = trim((string) ($body['multiple_node_id'] ?? ''));
            if ($reason === '') {
                return $this->fail('Indicate the reason for closing the fund.');
            }
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $node)) {
                return $this->fail('Attach the authority for the closure.');
            }

            $fund = App\ExecuteRow(
                "SELECT pcf.petty_cash_fund_id, pcf.pcf_number, st.status_code
                 FROM {$this->table} pcf LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE pcf.petty_cash_fund_id = {$fundId} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$fund) {
                return $this->fail("Petty cash fund #{$fundId} not found.");
            }
            $current = strtoupper((string) $fund['status_code']);
            if (!in_array($current, [self::STATUS_ACTIVE, self::STATUS_ACKNOWLEDGED], true)) {
                return $this->fail($current === self::STATUS_FOR_CLOSURE
                    ? 'This fund already has a closure request.'
                    : 'Only an Active or Acknowledged fund can be closed (this one is ' . ($current ?: 'without a status') . ').');
            }
            if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableClosure} WHERE petty_cash_fund_id = {$fundId} AND status = 'PENDING'", 'DB') > 0) {
                return $this->fail('This fund already has a pending closure request.');
            }
            $forClosureId = $this->statusIdByCode(self::STATUS_FOR_CLOSURE);
            if ($forClosureId === null) {
                return $this->fail('The "For Closure" status is not set up — run "04 - seed_data/51 - petty_cash_fund_for_closure_status.sql".');
            }

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            $closureNo = $this->nextClosureNumber();
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tableClosure} (closure_no, petty_cash_fund_id, reason, multiple_node_id, status, previous_status_code)
                 VALUES (" . $this->str($closureNo) . ", {$fundId}, " . $this->str($reason) . ', ' . $this->str($node) . "::uuid, 'PENDING', "
                    . $this->str($current) . ')
                 RETURNING closure_id',
                'DB'
            );
            if (!$row) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail('Failed to file the closure request.');
            }
            App\Execute("UPDATE {$this->table} SET status_id = {$forClosureId}, updated_at = CURRENT_TIMESTAMP WHERE petty_cash_fund_id = {$fundId}", 'DB');
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            GlobalService::logStatusChange('petty_cash_fund_closure', (int) $row['closure_id'], 'PENDING', $userId, $reason);
            GlobalService::logStatusChange(self::STATUS_FOR, $fundId, self::STATUS_FOR_CLOSURE, $userId, $reason);

            return ['success' => true, 'message' => "Closure request {$closureNo} filed — {$fund['pcf_number']} is now For Closure.",
                'closure_id' => (int) $row['closure_id'], 'closure_no' => $closureNo];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashFundService::requestClosure ' . $e->getMessage());

            return $this->fail('Failed to file the closure request.');
        }
    }

    /**
     * Step 3 of the closure flow. $action is 'approve' (the fund becomes CLOSED — refused while it still has PCVs not yet liquidated)
     * or 'reject' (remarks required; the fund returns to the status it had before the request).
     */
    public function reviewClosure(int|string $closureId, string $action, ?string $remarks = null, ?int $userId = null): array
    {
        try {
            $closureId = (int) $closureId;
            $action = strtolower(trim($action));
            $remarks = trim((string) $remarks);
            if (!in_array($action, ['approve', 'reject'], true)) {
                return $this->fail('Choose approve or reject.');
            }
            $req = App\ExecuteRow(
                "SELECT c.closure_id, c.closure_no, c.petty_cash_fund_id, c.status, c.previous_status_code, pcf.pcf_number
                 FROM {$this->tableClosure} c JOIN {$this->table} pcf ON pcf.petty_cash_fund_id = c.petty_cash_fund_id
                 WHERE c.closure_id = {$closureId}",
                'DB'
            );
            if (!$req) {
                return $this->fail("Closure request #{$closureId} not found.");
            }
            if (strtoupper((string) $req['status']) !== 'PENDING') {
                return $this->fail('This closure request has already been ' . strtolower((string) $req['status']) . '.');
            }
            $fundId = (int) $req['petty_cash_fund_id'];

            if ($action === 'reject') {
                if ($remarks === '') {
                    return $this->fail('Remarks are required to reject a closure request.');
                }
                $restore = in_array($req['previous_status_code'], [self::STATUS_ACTIVE, self::STATUS_ACKNOWLEDGED], true) ? $req['previous_status_code'] : self::STATUS_ACTIVE;
                $statusId = $this->statusIdByCode($restore);
                $newCode = $restore;
                $newStatus = 'REJECTED';
            } else {
                $open = (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM fims.petty_cash_vouchers pcv JOIN {$this->tableStatus} pst ON pst.id = pcv.status_id
                     WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL AND pst.status_code = 'ISSUED'",
                    'DB'
                );
                if ($open > 0) {
                    return $this->fail("The fund still has {$open} petty cash voucher(s) not yet liquidated — liquidate them before approving the closure.");
                }
                $statusId = $this->statusIdByCode(self::STATUS_CLOSED);
                $newCode = self::STATUS_CLOSED;
                $newStatus = 'APPROVED';
            }
            if ($statusId === null) {
                return $this->fail("The \"{$newCode}\" status is not defined for petty cash funds.");
            }

            App\Execute("UPDATE {$this->tableClosure} SET status = " . $this->str($newStatus) . " WHERE closure_id = {$closureId}", 'DB');
            GlobalService::logStatusChange('petty_cash_fund_closure', $closureId, $newStatus, $userId, $remarks ?: null);
            App\Execute("UPDATE {$this->table} SET status_id = {$statusId}, updated_at = CURRENT_TIMESTAMP WHERE petty_cash_fund_id = {$fundId}", 'DB');
            GlobalService::logStatusChange(self::STATUS_FOR, $fundId, $newCode, $userId, $remarks ?: null);

            return ['success' => true, 'message' => $action === 'approve'
                ? "Closure approved — {$req['pcf_number']} is now Closed."
                : "Closure rejected — {$req['pcf_number']} is back to " . $newCode . '.'];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::reviewClosure ' . $e->getMessage());

            return $this->fail('Failed to review the closure request.');
        }
    }

    // ───────────────────────── Fund adjustment (PCF Management) ─────────────────────────
    // select a fund -> request (increase / decrease the authorized amount, reason, supporting documents) -> review: approve applies the
    // new authorized amount (settlement_status then says what is due: FOR_DV for an increase, FOR_RETURN of the excess cash for a
    // decrease), reject changes nothing. Table: "01 - table/67".

    private string $tableAdjustment = 'fims.petty_cash_fund_adjustments';

    private function nextAdjustmentNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.petty_cash_fund_adjustments.adjustment_no'))", 'DB');

        $prefix = 'PCA-' . date('Y') . '-';
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(adjustment_no FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(adjustment_no FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->tableAdjustment} WHERE LEFT(adjustment_no, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Adjustment requests, newest first — every fund's, or one fund's. Each carries its supporting documents. */
    public function fetchAdjustments(?int $fundId = null): array
    {
        try {
            $where = $fundId ? 'a.petty_cash_fund_id = ' . (int) $fundId : 'TRUE';
            $rows = App\ExecuteRows(
                "SELECT a.adjustment_id, a.adjustment_no, a.petty_cash_fund_id, a.adjustment_type, a.current_amount, a.new_amount, a.amount,
                        a.reason, a.multiple_node_id, a.status, a.settlement_status,
                        (SELECT l.changed_at FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_adjustment' AND l.record_id = a.adjustment_id::text AND l.status = 'PENDING' ORDER BY l.status_change_log_id LIMIT 1) AS requested_at,
                        (SELECT l.changed_by FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_adjustment' AND l.record_id = a.adjustment_id::text AND l.status = 'PENDING' ORDER BY l.status_change_log_id LIMIT 1) AS requested_by,
                        (SELECT l.changed_at FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_adjustment' AND l.record_id = a.adjustment_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS reviewed_at,
                        (SELECT l.changed_by FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_adjustment' AND l.record_id = a.adjustment_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS reviewed_by,
                        (SELECT l.remarks FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_fund_adjustment' AND l.record_id = a.adjustment_id::text AND l.status IN ('APPROVED', 'REJECTED') ORDER BY l.status_change_log_id DESC LIMIT 1) AS review_remarks,
                        pcf.pcf_number, " . self::FULL_NAME_SQL . " AS officer_name
                 FROM {$this->tableAdjustment} a
                 JOIN {$this->table} pcf ON pcf.petty_cash_fund_id = a.petty_cash_fund_id
                 JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 WHERE {$where}
                 ORDER BY a.adjustment_id DESC",
                'DB'
            ) ?: [];

            $files = new FileUploadServices();
            foreach ($rows as &$r) {
                $r['file_attachments'] = $files->attachmentsFor($r['multiple_node_id'] ?? null);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::fetchAdjustments ' . $e->getMessage());

            return $this->fail('Failed to load the adjustment requests.');
        }
    }

    /** The refusal for a requested new amount against the fund, or null: it must change the amount, and an increase stays within the custodian's accountability. */
    private function adjustmentAmountError(array $fund, string $type, float $newAmount): ?string
    {
        $current = (float) $fund['authorized_amount'];
        if ($newAmount < 0) {
            return 'The new authorized amount cannot be negative.';
        }
        if ($type === 'INCREASE') {
            if ($newAmount <= $current + 0.004) {
                return 'An increase must raise the authorized amount above ' . number_format($current, 2) . '.';
            }
            $officer = $this->validateOfficer((int) $fund['accountable_officer_id']);

            return $officer ? $this->ceilingError($officer, $newAmount) : 'The custodian is not in the Accountable Officer Registry.';
        }
        if ($newAmount >= $current - 0.004) {
            return 'A decrease must lower the authorized amount below ' . number_format($current, 2) . '.';
        }

        return null;
    }

    /** Step 2 of the adjustment flow. Body: { adjustment_type: INCREASE|DECREASE, new_amount, reason, multiple_node_id (supporting documents) }. */
    public function requestAdjustment(int|string $fundId, array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $fundId = (int) $fundId;
            $type = strtoupper(trim((string) ($body['adjustment_type'] ?? '')));
            $reason = trim((string) ($body['reason'] ?? ''));
            $node = trim((string) ($body['multiple_node_id'] ?? ''));
            $newAmount = is_numeric($body['new_amount'] ?? null) ? round((float) $body['new_amount'], 2) : null;
            if (!in_array($type, ['INCREASE', 'DECREASE'], true)) {
                return $this->fail('Choose whether the fund is increased or decreased.');
            }
            if ($newAmount === null) {
                return $this->fail('The new authorized amount is required.');
            }
            if ($reason === '') {
                return $this->fail('Indicate the reason for the adjustment.');
            }
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $node)) {
                return $this->fail('Attach the supporting documents for the adjustment.');
            }

            $fund = App\ExecuteRow(
                "SELECT pcf.petty_cash_fund_id, pcf.pcf_number, pcf.authorized_amount, pcf.accountable_officer_id, st.status_code
                 FROM {$this->table} pcf LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE pcf.petty_cash_fund_id = {$fundId} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$fund) {
                return $this->fail("Petty cash fund #{$fundId} not found.");
            }
            if (!in_array(strtoupper((string) $fund['status_code']), [self::STATUS_ACTIVE, self::STATUS_ACKNOWLEDGED], true)) {
                return $this->fail('Only an Active or Acknowledged fund can be adjusted (this one is ' . ($fund['status_code'] ?: 'without a status') . ').');
            }
            if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableAdjustment} WHERE petty_cash_fund_id = {$fundId} AND status = 'PENDING'", 'DB') > 0) {
                return $this->fail('This fund already has a pending adjustment request.');
            }
            if ($err = $this->adjustmentAmountError($fund, $type, $newAmount)) {
                return $this->fail($err);
            }
            $current = round((float) $fund['authorized_amount'], 2);
            $diff = round(abs($newAmount - $current), 2);

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            $no = $this->nextAdjustmentNumber();
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tableAdjustment}
                    (adjustment_no, petty_cash_fund_id, adjustment_type, current_amount, new_amount, amount, reason, multiple_node_id, status)
                 VALUES (" . $this->str($no) . ", {$fundId}, " . $this->str($type) . ", {$current}, {$newAmount}, {$diff}, " . $this->str($reason) . ', '
                    . $this->str($node) . "::uuid, 'PENDING')
                 RETURNING adjustment_id",
                'DB'
            );
            if (!$row) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail('Failed to file the adjustment request.');
            }
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            GlobalService::logStatusChange('petty_cash_fund_adjustment', (int) $row['adjustment_id'], 'PENDING', $userId, $reason);

            return ['success' => true, 'message' => "Adjustment request {$no} filed for {$fund['pcf_number']}.", 'adjustment_id' => (int) $row['adjustment_id'], 'adjustment_no' => $no];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashFundService::requestAdjustment ' . $e->getMessage());

            return $this->fail('Failed to file the adjustment request.');
        }
    }

    /** Step 3 of the adjustment flow: $action 'approve' (re-validates, applies the new authorized amount) or 'reject' (remarks required). */
    public function reviewAdjustment(int|string $adjustmentId, string $action, ?string $remarks = null, ?int $userId = null): array
    {
        try {
            $adjustmentId = (int) $adjustmentId;
            $action = strtolower(trim($action));
            $remarks = trim((string) $remarks);
            if (!in_array($action, ['approve', 'reject'], true)) {
                return $this->fail('Choose approve or reject.');
            }
            $req = App\ExecuteRow(
                "SELECT a.adjustment_id, a.adjustment_no, a.petty_cash_fund_id, a.adjustment_type, a.new_amount, a.status,
                        pcf.pcf_number, pcf.authorized_amount, pcf.accountable_officer_id, st.status_code
                 FROM {$this->tableAdjustment} a
                 JOIN {$this->table} pcf ON pcf.petty_cash_fund_id = a.petty_cash_fund_id
                 LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE a.adjustment_id = {$adjustmentId}",
                'DB'
            );
            if (!$req) {
                return $this->fail("Adjustment request #{$adjustmentId} not found.");
            }
            if (strtoupper((string) $req['status']) !== 'PENDING') {
                return $this->fail('This adjustment request has already been ' . strtolower((string) $req['status']) . '.');
            }

            if ($action === 'reject') {
                if ($remarks === '') {
                    return $this->fail('Remarks are required to reject an adjustment request.');
                }
                App\Execute("UPDATE {$this->tableAdjustment} SET status = 'REJECTED' WHERE adjustment_id = {$adjustmentId}", 'DB');
                GlobalService::logStatusChange('petty_cash_fund_adjustment', $adjustmentId, 'REJECTED', $userId, $remarks);

                return ['success' => true, 'message' => "Adjustment {$req['adjustment_no']} rejected."];
            }

            // Approve: validated again against the fund as it is NOW (it may have changed, or been put For Closure, since the request).
            if (!in_array(strtoupper((string) $req['status_code']), [self::STATUS_ACTIVE, self::STATUS_ACKNOWLEDGED], true)) {
                return $this->fail('The fund is ' . ($req['status_code'] ?: 'without a status') . ' now — it can no longer be adjusted.');
            }
            $type = (string) $req['adjustment_type'];
            $newAmount = round((float) $req['new_amount'], 2);
            if ($err = $this->adjustmentAmountError($req, $type, $newAmount)) {
                return $this->fail($err);
            }
            $settlement = $type === 'INCREASE' ? 'FOR_DV' : 'FOR_RETURN';
            $fundId = (int) $req['petty_cash_fund_id'];
            App\Execute("UPDATE {$this->table} SET authorized_amount = {$newAmount}, updated_at = CURRENT_TIMESTAMP WHERE petty_cash_fund_id = {$fundId}", 'DB');
            App\Execute("UPDATE {$this->tableAdjustment} SET status = 'APPROVED', settlement_status = " . $this->str($settlement) . " WHERE adjustment_id = {$adjustmentId}", 'DB');
            GlobalService::logStatusChange('petty_cash_fund_adjustment', $adjustmentId, 'APPROVED', $userId, $remarks ?: null);

            return ['success' => true, 'message' => "Adjustment {$req['adjustment_no']} approved — {$req['pcf_number']} is now authorized for " . number_format($newAmount, 2)
                . ($type === 'INCREASE' ? '. A Disbursement Voucher is due for the additional amount.' : '. The custodian is to return the excess cash.')];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::reviewAdjustment ' . $e->getMessage());

            return $this->fail('Failed to review the adjustment request.');
        }
    }

    /** Soft delete — the row stays, so its pcf_number is never handed out again (nextPcfNumber() counts it). */
    public function delete(int|string $id, ?int $userId = null): array
    {
        try {
            $id = (int) $id;
            $row = App\ExecuteRow(
                "SELECT petty_cash_fund_id FROM {$this->table} WHERE petty_cash_fund_id = {$id} AND deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash fund #{$id} not found.");
            }

            App\Execute(
                "UPDATE {$this->table} SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                  WHERE petty_cash_fund_id = {$id}",
                'DB'
            );

            return ['success' => true, 'message' => 'Petty cash fund deleted.'];
        } catch (\Throwable $e) {
            App\LogError('PettyCashFundService::delete ' . $e->getMessage());

            return $this->fail('Failed to delete the petty cash fund.');
        }
    }
}
