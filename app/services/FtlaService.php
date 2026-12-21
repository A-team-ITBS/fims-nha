<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Fund Transfer Letter of Advice (FTLA) — fims.fund_transfers (+ the shared fims.status_change_log).
 *
 * Standalone port of REGIONAL's treasury FTLAService, trimmed to what exists in the
 * `fims` schema — same spirit as PurchaseOrderService. Deliberately NOT ported: the
 * generic workflow engine (workflow.workflow_steps / workflow_statuses / workflow_instances),
 * department/role-based actor gating (DepartmentFilterHelper), and cash-ledger
 * debit/credit side effects (Treasury's treasury.cash_position adjustments on
 * VALIDATED/APPROVED) — fims has no equivalent cash ledger yet.
 *
 * Account shape merges Treasury's three FTLA pages (ftla-preparation.php's single-to
 * + optional multi-from, ftlafundtransfer.php's paired multi-from/multi-to, and
 * ftlasettlement.php's multi-from + single-to) into one: always a single
 * to_bank_account_id destination, plus from_accounts — [] (legacy/no declared
 * source), one row, or several rows whose amounts sum to transfer_amount. See
 * normalizeFromAccounts() and form/ftla-form.php's "Multiple debit accounts" checkbox.
 *
 * Status is a plain column moved by update() along self::NEXT — no role system yet,
 * so (unlike PurchaseOrderService's SUBMITTED/APPROVED/REJECTED actor split) any
 * authenticated user can advance any transition; fetchWorkflowSteps() reflects that
 * with is_preparer always true. Replace with real actor gating once FTLA has one.
 */
class FtlaService
{
    private string $table          = 'fims.fund_transfers';
    private string $tableBank      = 'fims.bank_accounts';
    private string $tableUsers     = 'uac.users';
    private string $tableDv        = 'fims.disbursement_vouchers';
    private string $tableDvStatus  = 'fims.settings_status';
    private string $tableChecks    = 'fims.checks';
    private string $tableJev       = 'fims.journal_entry_vouchers';
    private string $tableJevLines  = 'fims.journal_entry_voucher_lines';
    private string $tableCoa       = 'fims.chart_of_accounts';

    /** Same control account GeneralLedgerService::createPaymentJev() settles against. */
    private const AP_ACCOUNT_CODE = '2-01-01-010';

    /** This module's row in fims.status_change_log.status_for — see GlobalService::logStatusChange(). */
    private const STATUS_LOG_FOR = 'fund_transfers';

    private ?array $statusDefsCache = null;

    /**
     * value => label — the full Treasury vocabulary (ftla-preparation.php,
     * ftlafundtransfer.php, ftlasettlement.php combined), since this module merges
     * all three of their account shapes into one form. See getTransferTypes().
     */
    private const TRANSFER_TYPES = [
        'REGIONAL_FUND_TRANSFER'  => 'Regional Fund Transfer',
        'INTER_ACCOUNT'           => 'Inter-Account Transfer',
        'ERRONEOUS_CHARGEABILITY' => 'Erroneous Chargeability',
        'ERRONEOUS_DEPOSIT'       => 'Erroneous Deposit',
        'REMITTANCE_ECHMLP'       => 'Remittance - ECHMLP',
        'REMITTANCE_HLA'          => 'Remittance - HLA',
        'SUBSIDY_TRANSFER'        => 'Subsidy Transfer',
        'REVERSAL'                => 'Reversal',
        'GENERAL_FUND'            => 'General Fund',
        'TEMPORARY'               => 'Temporary',
        'CROSS_ACCESS'            => 'Cross Access',
        'POOL_MOVEMENT'           => 'Pool Movement',
        'REVERSION'               => 'Reversion',
        'SETTLEMENT_TO_MAIN'      => 'Settlement to Main Depository',
        'ADMIN_FEE_FUND_TRANSFER' => 'Admin Fee Fund Transfer',   // the FTLA Request Memo (Accounting's Administration Fee) — see saveMemo()
    ];

    /** value => [name, color] — color matches the client's _statusBadge() COLOR_MAP. */
    private const STATUSES = [
        'DRAFT'                   => ['Draft', 'secondary'],
        'FOR_RM_APPROVAL'         => ['For RM Approval', 'warning'],
        'FOR_REVIEW'              => ['For Review', 'warning'],
        'FOR_APPROVAL'            => ['For Approval', 'warning'],
        'APPROVED'                => ['Approved', 'primary'],
        'TRANSMITTED'             => ['Transmitted to Bank', 'info'],
        'VALIDATED'               => ['Validated (Bank Confirmed)', 'success'],
        'SUBMITTED_TO_ACCOUNTING' => ['Submitted to Accounting', 'success'],
        'COMPLETED'               => ['Completed (With Validated FTLA)', 'success'],
        'CANCELLED'               => ['Cancelled', 'danger'],
    ];

    /** Linear progression; DRAFT may also go straight to FOR_REVIEW (RM approval is optional). */
    private const NEXT = [
        'DRAFT'                   => ['FOR_REVIEW', 'FOR_RM_APPROVAL', 'CANCELLED'],
        'FOR_RM_APPROVAL'         => ['FOR_REVIEW'],
        'FOR_REVIEW'              => ['FOR_APPROVAL', 'DRAFT'],
        'FOR_APPROVAL'            => ['APPROVED', 'FOR_REVIEW'],
        'APPROVED'                => ['TRANSMITTED'],
        'TRANSMITTED'             => ['VALIDATED'],
        'VALIDATED'               => ['SUBMITTED_TO_ACCOUNTING'],
        'SUBMITTED_TO_ACCOUNTING' => ['COMPLETED'],
        'COMPLETED'               => [],
        'CANCELLED'               => [],
    ];

    /** A transition back a step, or to CANCELLED, needs a reason. */
    private const REMARKS_REQUIRED = [
        'FOR_REVIEW->DRAFT', 'FOR_APPROVAL->FOR_REVIEW',
        'DRAFT->CANCELLED', 'FOR_RM_APPROVAL->CANCELLED', 'FOR_REVIEW->CANCELLED', 'FOR_APPROVAL->CANCELLED',
    ];

    /** The status's own timestamp column, set to NOW() the moment a record moves into it. */
    private const STATUS_TIMESTAMP_COLUMN = [
        'FOR_RM_APPROVAL'         => 'rm_submitted_at',
        'FOR_REVIEW'              => 'submitted_at',
        'FOR_APPROVAL'            => 'reviewed_at',
        'APPROVED'                => 'approved_date',
        'TRANSMITTED'             => 'transmitted_at',
        'VALIDATED'               => 'validated_date',
        'SUBMITTED_TO_ACCOUNTING' => 'accounting_submission_date',
        'COMPLETED'               => 'completed_at',
    ];

    /** Only a DRAFT record can still be freely edited (matches the client's ftla_editableStatuses). */
    private const EDITABLE = ['DRAFT'];

    /** body key => fims.fund_transfers column, for update()'s "touch only what's present" SET builder. */
    private const PLAIN_STRING_FIELDS = [
        'transfer_type', 'request_reference', 'for_name', 'for_title', 'thru_name', 'thru_title',
        'subject', 'signatory_name_memo', 'signatory_position_memo', 'remarks',
    ];
    private const INT_FIELDS     = ['laa_id', 'rfa_id', 'fund_source_id', 'reviewed_by', 'approved_by', 'prepared_by', 'pool_id', 'reverses_transfer_id'];
    private const BOOL_FIELDS    = ['is_temporary'];
    private const DATE_FIELDS    = ['transfer_date', 'repayment_due_date'];
    private const JSON_FIELDS    = ['supporting_documents', 'signatories', 'bank_officers'];

    // ── small SQL helpers (same shape as PurchaseOrderService's) ──

    /**
     * Quotes a string for a plain Postgres '...' literal directly — NOT via the
     * shared App\QuotedValue(STRING), whose AdjustSql() escapes "\n"/"\r"/"\t" the
     * MySQL way (backslash + letter). Postgres' standard_conforming_strings (on by
     * default) does not interpret backslash escapes in a plain literal, so that
     * turns a real newline into the two literal characters "\n" on save — visible
     * here as literal "\n" in a multi-line dv_numbers/purpose/remarks value once
     * printed. Only a single quote needs doubling; every other character, newlines
     * included, is stored byte-for-byte as given.
     */
    private function str(mixed $v): string
    {
        return "'" . str_replace("'", "''", trim((string) $v)) . "'";
    }

    private function strOrNull(mixed $v): string
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' ? 'NULL' : $this->str($v);
    }

    private function intOrNull(mixed $v): string
    {
        return ($v === null || $v === '' || !is_numeric($v)) ? 'NULL' : (string) (int) $v;
    }

    private function decimal(mixed $v): string
    {
        return is_numeric($v) ? (string) round((float) $v, 2) : '0';
    }

    private function bool(mixed $v): string
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 'TRUE' : 'FALSE';
    }

    private function validDate(mixed $v): bool
    {
        if (!is_string($v) || $v === '') {
            return false;
        }
        $d = \DateTime::createFromFormat('Y-m-d', $v);

        return $d !== false && $d->format('Y-m-d') === $v;
    }

    private function dateOrNull(mixed $v): string
    {
        $v = is_string($v) ? substr(trim($v), 0, 10) : '';

        return $this->validDate($v) ? $this->str($v) : 'NULL';
    }

    /** $v may already be a JSON string (from JSON.stringify on the client) or a PHP array. */
    private function jsonb(mixed $v, string $default): string
    {
        if (is_array($v)) {
            return $this->str(json_encode($v)) . '::jsonb';
        }
        $v = trim((string) ($v ?? ''));
        if ($v === '' || json_decode($v) === null && $v !== 'null') {
            $v = $default;
        }

        return $this->str($v) . '::jsonb';
    }

    private function fileService(): FileUploadServices
    {
        return new FileUploadServices();
    }

    /**
     * Normalizes the "multiple debit accounts" payload (Treasury's from_accounts
     * shape, trimmed to {bank_account_id, amount, dv_no}): drops rows missing
     * either bank_account_id or amount, rounds amount to 2dp. dv_no is "1 DV
     * per account" — each row carries its own, optional. Returns [] for a
     * legacy single-account transfer that never declared a source account.
     */
    private function normalizeFromAccounts(mixed $raw): array
    {
        $rows = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out  = [];
        foreach ($rows as $r) {
            $bankId = (int) ($r['bank_account_id'] ?? 0);
            $amount = is_numeric($r['amount'] ?? null) ? round((float) $r['amount'], 2) : 0.0;
            if ($bankId > 0 && $amount > 0) {
                $out[] = ['bank_account_id' => $bankId, 'amount' => $amount, 'dv_no' => trim((string) ($r['dv_no'] ?? ''))];
            }
        }

        return $out;
    }

    /**
     * dv_numbers (the plain newline-delimited column read by the print
     * footer's "* DV No.s:" — see FtlaPrintService::model()) is derived from
     * each debit row's own dv_no once there's more than one account ("1 DV
     * per account" — the single shared DV picker only applies to a
     * single-debit transfer, which has nothing to derive from and so keeps
     * submitting dv_numbers directly).
     */
    private function dvNumbersFor(array $fromAccounts, array $body): string
    {
        if (!$fromAccounts) {
            return trim((string) ($body['dv_numbers'] ?? ''));
        }

        return implode("\n", array_map(static fn (array $r) => $r['dv_no'] ?? '', $fromAccounts));
    }

    /**
     * "1 DV per account" is pointless if the same DV can land on two rows of
     * the SAME FTLA, or on a DV already tagged to a DIFFERENT FTLA — the
     * client only hides those options from the dropdown (ftlm_dvOptsHtml() /
     * ftlm_loadUsedDvNumbers() in ftla-form.php), which a direct API call
     * bypasses entirely. Re-checks both here so the constraint actually
     * holds server-side. $excludeId lets an update() see its own existing
     * usage (same as getUsedDvNumbers()).
     *
     * Also enforces the same "only a DV Treasury is currently holding" rule
     * CheckProcessingService::getDvsForPrep() uses for check preparation: an
     * FTLA is Treasury's own release of the DV (see update()'s VALIDATED ->
     * SUBMITTED_TO_ACCOUNTING transition, which posts the payment JEV and
     * releases every DV listed here), so a DV that doesn't exist, or isn't
     * status FOR_TREASURY, can't be tagged to one — same as the client's own
     * DV picker (ftlm_loadDvOptions()) now only offers FOR_TREASURY DVs.
     */
    private function validateDvNumbers(array $fromAccounts, array $body, int $excludeId = 0): array
    {
        $dvNumbers = $fromAccounts
            ? array_map(static fn (array $r) => trim((string) ($r['dv_no'] ?? '')), $fromAccounts)
            : [trim((string) ($body['dv_numbers'] ?? ''))];
        $dvNumbers = array_filter($dvNumbers, static fn ($n) => $n !== '');
        if (!$dvNumbers) {
            return [];
        }

        $errors = [];
        $dupes  = array_unique(array_diff_assoc($dvNumbers, array_unique($dvNumbers)));
        if ($dupes) {
            $errors[] = 'DV No. "' . implode('", "', $dupes) . '" is selected on more than one row — each account needs its own DV.';
        }

        $usedElsewhere = array_intersect($dvNumbers, $this->getUsedDvNumbers($excludeId));
        if ($usedElsewhere) {
            $errors[] = 'DV No. "' . implode('", "', $usedElsewhere) . '" is already tagged to another FTLA.';
        }

        $found = App\ExecuteRowsAssociative(
            "SELECT dv.dv_no, st.name AS status
             FROM {$this->tableDv} dv
             LEFT JOIN {$this->tableDvStatus} st ON st.id = dv.status_id
             WHERE dv.dv_no IN (" . implode(',', array_map(fn ($n) => $this->str($n), $dvNumbers)) . ')',
            'DB'
        ) ?: [];
        $byNo = [];
        foreach ($found as $row) {
            $byNo[$row['dv_no']] = $row['status'];
        }
        foreach ($dvNumbers as $num) {
            if (!array_key_exists($num, $byNo)) {
                $errors[] = "DV No. \"{$num}\" was not found.";
            } elseif ($byNo[$num] !== 'FOR_TREASURY') {
                $errors[] = "DV No. \"{$num}\" is {$byNo[$num]}, not FOR_TREASURY — Treasury isn't holding it yet.";
            }
        }

        return $errors;
    }

    /**
     * Normalizes a plain list of bank account ids (Treasury's to_accounts shape
     * when paired with from_accounts — ftlafundtransfer.php's "pairs" layout, no
     * per-row amount of its own; the pair's amount lives on the from_accounts row
     * at the same index). Drops non-positive/missing ids.
     */
    private function normalizeAccountIds(mixed $raw): array
    {
        $rows = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out  = [];
        foreach ($rows as $r) {
            $bankId = (int) (is_array($r) ? ($r['bank_account_id'] ?? 0) : $r);
            if ($bankId > 0) {
                $out[] = ['bank_account_id' => $bankId];
            }
        }

        return $out;
    }

    // ── lookups ──

    public function getTransferTypes(): array
    {
        $data = [];
        foreach (self::TRANSFER_TYPES as $value => $label) {
            $data[] = ['value' => $value, 'label' => $label];
        }

        return ['success' => true, 'data' => $data];
    }

    public function getBankAccounts(bool $all = false): array
    {
        try {
            $where = $all ? '1=1' : 'is_active = TRUE';
            $rows  = App\ExecuteRows(
                "SELECT bank_account_id, account_name, account_number, bank_name, office_type, department_type, fund_source
                 FROM {$this->tableBank} WHERE {$where} ORDER BY bank_name, account_name",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('FtlaService::getBankAccounts ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load bank accounts.'];
        }
    }

    public function getKpis(): array
    {
        try {
            $row = App\ExecuteRow(
                "SELECT
                    COUNT(*) FILTER (WHERE status = 'DRAFT')       AS draft,
                    COUNT(*) FILTER (WHERE status = 'FOR_REVIEW')  AS for_review,
                    COUNT(*) FILTER (WHERE status = 'FOR_APPROVAL') AS for_approval,
                    COALESCE(SUM(transfer_amount) FILTER (WHERE status != 'CANCELLED'), 0) AS total_amount
                 FROM {$this->table}",
                'DB'
            ) ?: ['draft' => 0, 'for_review' => 0, 'for_approval' => 0, 'total_amount' => 0];

            return ['success' => true, 'data' => $row];
        } catch (\Exception $e) {
            App\LogError('FtlaService::getKpis ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load KPIs.'];
        }
    }

    /** data + a top-level total (the client reads res.total directly, not res.pagination.total). */
    public function getList(array $params): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['status'])) {
                $where[] = 'ft.status = ' . $this->str(strtoupper((string) $params['status']));
            }
            if (!empty($params['bank_id'])) {
                $where[] = 'ft.to_bank_account_id = ' . (int) $params['bank_id'];
            }
            if (!empty($params['from_bank_id'])) {
                $where[] = 'ft.from_bank_account_id = ' . (int) $params['from_bank_id'];
            }
            // Comma-separated list — e.g. the Cross Access & Reversion page scoping this same
            // list to transfer_type IN ('CROSS_ACCESS','INTER_ACCOUNT','POOL_MOVEMENT','REVERSION').
            if (!empty($params['transfer_type'])) {
                $types = array_filter(array_map('trim', explode(',', (string) $params['transfer_type'])));
                if ($types) {
                    $where[] = 'ft.transfer_type IN (' . implode(',', array_map(fn ($t) => $this->str(strtoupper($t)), $types)) . ')';
                }
            }
            if (!empty($params['month']) && preg_match('/^\d{4}-\d{2}$/', (string) $params['month'])) {
                $where[] = "to_char(ft.transfer_date, 'YYYY-MM') = " . $this->str($params['month']);
            }
            if (!empty($params['date_from']) && $this->validDate((string) $params['date_from'])) {
                $where[] = 'ft.transfer_date >= ' . $this->str($params['date_from']);
            }
            if (!empty($params['date_to']) && $this->validDate((string) $params['date_to'])) {
                $where[] = 'ft.transfer_date <= ' . $this->str($params['date_to']);
            }
            if (!empty($params['search'])) {
                $kw      = App\QuotedValue('%' . $params['search'] . '%', App\DataType::STRING, 'DB');
                $where[] = "(ft.ftla_number ILIKE {$kw} OR ft.purpose ILIKE {$kw})";
            }
            $whereSql = implode(' AND ', $where);

            $select = "SELECT ft.*, b.bank_name AS to_bank_name, b.account_number AS to_account_number, b.account_name AS to_account_name,
                              fb.bank_name AS from_bank_name, fb.account_number AS from_account_number, fb.account_name AS from_account_name
                       FROM {$this->table} ft
                       LEFT JOIN {$this->tableBank} b ON b.bank_account_id = ft.to_bank_account_id
                       LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = ft.from_bank_account_id
                       WHERE {$whereSql}
                       ORDER BY ft.created_at DESC, ft.fund_transfer_id DESC";

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, (int) ($params['page_size'] ?? 15));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} ft WHERE {$whereSql}", 'DB');
            $rows  = App\ExecuteRows($select . ' LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit), 'DB') ?: [];

            return ['success' => true, 'data' => $rows, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('FtlaService::getList ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load FTLA records.'];
        }
    }

    // Every DV number that's already spoken for — either tagged to some
    // OTHER existing FTLA (any status — once a DV is referenced anywhere,
    // it shouldn't be offered again), or already pulled into a Check
    // (fims.checks.dv_number — same "DV already committed" idea
    // CheckProcessingService uses to decide which DVs are still available
    // for check prep, excluding only CANCELLED checks). The Register/Edit
    // form's DV picker (ftlm_loadUsedDvNumbers() in ftla-form.php) hides
    // all of these so the same DV never gets tagged to two different FTLAs,
    // or to an FTLA after a check has already been cut for it. dv_numbers
    // is newline-delimited and, for a multi-debit transfer, positionally
    // derived from each debit row's own dv_no (see dvNumbersFor()) — this
    // flattens every row's value from every record into one set.
    // $excludeId lets editing a record still see its OWN already-tagged
    // DV(s) (not "used by someone else").
    // Resolves the RFA (fims.budget_allocation, allocation_type = 'RFA')
    // currently linked to a given DV number via budget_allocation.dv_id —
    // the same linkage DisbursementVoucherService::linkRfas() maintains (one
    // RFA points at one DV at a time, see migration "23 - budget_allocation_
    // add_dv_id.sql"). Used by form/ftla-form.php to auto-fill the FTLA's
    // own RFA Number field once a DV is picked. LAA has no equivalent: RFA
    // and LAA are sibling allocation_types that each draw from their own
    // parent CBA independently (BudgetAllocationService::validateReferences()
    // — a parent must be a CBA, never an LAA), so nothing connects a
    // specific RFA to a specific LAA — LAA stays a manual pick, not guessed.
    public function getRfaForDv(string $dvNo): ?array
    {
        $dvNo = trim($dvNo);
        if ($dvNo === '') {
            return null;
        }

        return App\ExecuteRow(
            "SELECT a.allocation_id, a.allocation_number, a.fiscal_year, a.created_at
             FROM fims.budget_allocation a
             JOIN {$this->tableDv} dv ON dv.dv_id = a.dv_id
             WHERE dv.dv_no = " . $this->str($dvNo) . "
               AND a.allocation_type = 'RFA'
               AND a.deleted_at IS NULL
             LIMIT 1",
            'DB'
        ) ?: null;
    }

    // LAA / RFA Number dropdowns of the FTLA Request Memo (ftla-page.php) and
    // the FTLA form (form/ftla-form.php): every Approved allocation of that
    // type (fims.budget_allocation). Read-only and NOT scoped to the user's
    // office (/budget_allocation/list is — Accounting / Treasury, who write the
    // FTLA, request no RFAs themselves, so they would see none). An RFA also
    // carries its budget / paid / remaining (the voucher form's figures — the
    // memo lists only the RFAs with a balance). budget_allocation has no date of
    // its own, so allocation_date (the memo's "RFA Date") is its created_at.
    public function getAllocationOptions(string $type): array
    {
        $type = strtoupper(trim($type));
        if (!in_array($type, ['RFA', 'LAA'], true)) {
            return ['success' => false, 'message' => "type must be 'RFA' or 'LAA'."];
        }

        $rows = App\ExecuteRows(
            "SELECT a.allocation_id, a.allocation_number, a.request_referrence_no, a.fiscal_year,
                    a.fiscal_year::text AS fiscal_year_label, rc.rc_name AS department_name,
                    a.created_at, to_char(a.created_at, 'YYYY-MM-DD') AS allocation_date
             FROM fims.budget_allocation a
             JOIN fims.settings_status st ON st.id = a.status_id
             LEFT JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
             WHERE a.allocation_type = '{$type}'
               AND st.status_for = 'budget_allocation' AND st.name = 'Approved'
               AND a.deleted_at IS NULL
               AND COALESCE(a.allocation_number, '') <> ''
             ORDER BY a.allocation_number",
            'DB'
        ) ?: [];

        if ($type === 'RFA' && $rows) {
            $bal = (new DisbursementVoucherService())->rfaBalances(array_column($rows, 'allocation_id'));
            foreach ($rows as &$r) {
                $r += $bal[(int) $r['allocation_id']] ?? ['budget_amount' => 0, 'paid_amount' => 0, 'remaining_balance' => 0];
            }
            unset($r);
        }

        return ['success' => true, 'data' => $rows];
    }

    public function getUsedDvNumbers(int $excludeId = 0): array
    {
        $where = "dv_numbers IS NOT NULL AND dv_numbers <> ''";
        if ($excludeId > 0) {
            $where .= " AND fund_transfer_id <> {$excludeId}";
        }
        $rows = App\ExecuteRowsAssociative("SELECT dv_numbers FROM {$this->table} WHERE {$where}", 'DB') ?: [];

        $used = [];
        foreach ($rows as $row) {
            foreach (preg_split('/\R/', (string) $row['dv_numbers']) as $num) {
                $num = trim($num);
                if ($num !== '') {
                    $used[$num] = true;
                }
            }
        }

        $checked = App\ExecuteRowsAssociative(
            "SELECT DISTINCT dv_number FROM {$this->tableChecks} WHERE dv_number IS NOT NULL AND dv_number <> '' AND status <> 'CANCELLED'",
            'DB'
        ) ?: [];
        foreach ($checked as $row) {
            $num = trim((string) $row['dv_number']);
            if ($num !== '') {
                $used[$num] = true;
            }
        }

        return array_keys($used);
    }

    public function getRecord(int $id): array
    {
        $row = App\ExecuteRow(
            "SELECT ft.*,
                    b.bank_name AS to_bank_name, b.account_number AS to_account_number, b.account_name AS to_account_name,
                    fb.bank_name AS from_bank_name, fb.account_number AS from_account_number, fb.account_name AS from_account_name,
                    TRIM(CONCAT_WS(' ', pu.first_name, pu.last_name)) AS prepared_by_name,
                    TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)) AS reviewed_by_name,
                    TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS approved_by_name,
                    jev.jev_no
             FROM {$this->table} ft
             LEFT JOIN {$this->tableBank}  b  ON b.bank_account_id = ft.to_bank_account_id
             LEFT JOIN {$this->tableBank}  fb ON fb.bank_account_id = ft.from_bank_account_id
             LEFT JOIN {$this->tableUsers} pu ON pu.user_id = ft.prepared_by
             LEFT JOIN {$this->tableUsers} ru ON ru.user_id = ft.reviewed_by
             LEFT JOIN {$this->tableUsers} au ON au.user_id = ft.approved_by
             LEFT JOIN {$this->tableJev}   jev ON jev.jev_id = ft.jev_id
             WHERE ft.fund_transfer_id = {$id}",
            'DB'
        );
        if (!$row) {
            return ['success' => false, 'message' => "FTLA #{$id} not found.", 'httpCode' => 404];
        }

        $row['attachments']          = $this->_resolveAttachmentUrls($row['attachments'] ?? '[]');
        $row['supporting_documents'] = json_decode($row['supporting_documents'] ?? '[]', true) ?: [];
        $row['signatories']          = json_decode($row['signatories'] ?? '{}', true) ?: [];
        $row['bank_officers']        = json_decode($row['bank_officers'] ?? '{}', true) ?: [];
        $row['from_accounts']        = $this->_resolveFromAccountNames($row['from_accounts'] ?? '[]');
        $row['to_accounts']          = $this->_resolveFromAccountNames($row['to_accounts'] ?? '[]');
        $row['is_paired']            = count($row['from_accounts']) > 1 && count($row['to_accounts']) === count($row['from_accounts']);
        $row['is_editable']          = in_array($row['status'], self::EDITABLE, true);

        return ['success' => true, 'data' => $row];
    }

    /** Each {bank_account_id, amount} row + its bank_name/account_name/account_number, for the readone/print views. */
    private function _resolveFromAccountNames(mixed $raw): array
    {
        $rows = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        if (!$rows) {
            return [];
        }
        $ids    = array_unique(array_map(static fn ($r) => (int) ($r['bank_account_id'] ?? 0), $rows));
        $banks  = App\ExecuteRows(
            "SELECT bank_account_id, bank_name, account_name, account_number FROM {$this->tableBank}
             WHERE bank_account_id IN (" . implode(',', array_map('intval', $ids)) . ')',
            'DB'
        ) ?: [];
        $byId = [];
        foreach ($banks as $b) {
            $byId[(int) $b['bank_account_id']] = $b;
        }

        return array_map(static function (array $r) use ($byId) {
            $b = $byId[(int) ($r['bank_account_id'] ?? 0)] ?? [];

            return $r + [
                'bank_name'      => $b['bank_name'] ?? null,
                'account_name'   => $b['account_name'] ?? null,
                'account_number' => $b['account_number'] ?? null,
            ];
        }, $rows);
    }

    /** Refreshes each attachment's signed url (durable object key lives in "link"). */
    private function _resolveAttachmentUrls(mixed $raw): array
    {
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $svc  = $this->fileService();

        return array_map(static function (array $a) use ($svc) {
            if (!empty($a['link'])) {
                $a['url'] = $svc->viewUrlFor($a['link']) ?? ($a['url'] ?? null);
            }

            return $a;
        }, $list);
    }

    // ── number generator (same PREFIX-YYYY-MM-#### convention as PurchaseOrderService) ──

    private function nextFtlaNumber(string $transferDate): string
    {
        $prefix = 'FTLA-' . substr($transferDate, 0, 4) . '-' . substr($transferDate, 5, 2) . '-';
        $max    = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(ftla_number FROM '[0-9]+$') AS INTEGER)), 0)
             FROM {$this->table}
             WHERE ftla_number LIKE " . App\QuotedValue($prefix . '%', App\DataType::STRING, 'DB') . " AND ftla_number ~ '-[0-9]+$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    // ── FTLA Request Memo (ftla-page.php "FTLA Request Memo" → Save Draft / Submit to Treasury) ──
    //
    // A memo is saved as a DRAFT FTLA (fims.fund_transfers) marked memo_status = DRAFT | SUBMITTED (migration
    // "03 - alter_table/69 - fund_transfers_add_memo_request.sql"). Its fields map onto the FTLA's own columns:
    // date → transfer_date, amount → transfer_amount, particulars → purpose, credit account → to_bank_account_id,
    // FOR / THRU / subject / signatory → for_name … signatory_position_memo, RFA / LAA → rfa_id / laa_id plus
    // signatories.rfa_number / rfa_date / laa_number / fiscal_year (the same keys the FTLA form uses). The transfer
    // type is the memo form's "Type" (Regional / Admin Fee Fund Transfer; default by the user's RC, memoDefaults()). Submitting only locks the memo (memo_status SUBMITTED):
    // the FTLA stays DRAFT so Treasury can complete it (debit account, transfer type, DVs) in the FTLA form and then
    // submit it into the FTLA chain — update() edits a DRAFT FTLA only.

    /** The types a memo can be saved as (the memo form's "Type"); the default follows the user's RC — memoDefaults(). */
    private const MEMO_TRANSFER_TYPES = ['REGIONAL_FUND_TRANSFER', 'ADMIN_FEE_FUND_TRANSFER'];
    /**
     * Pure bank-to-bank cash transfers with no DV behind them (Fund Sweeping's Settlement, and
     * every Cross Access & Reversion type — CrossAccessService's Cash Movements tab + Pool
     * Movement) — submitPaymentJev()'s "no DV linked" check would otherwise block all of these
     * from ever reaching Accounting, so they're routed through submitSettlementJev() instead.
     */
    private const NO_DV_TRANSFER_TYPES = ['SETTLEMENT_TO_MAIN', 'CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT', 'REVERSION'];
    private const RC_ACCOUNTING = '012';   // Accounting Department (same as AdminFeeService::RC_ACCOUNTING)

    /**
     * The memo form's Type options + the default for $userId: Accounting (RC 012) → Admin Fee
     * Fund Transfer, else Regional. Also resolves is_region (fims.responsibility_code.office_type
     * = 'Regional' for the user's own RC) — the "FTLA Request" button/tab is a regional office's
     * own self-service tool (request funds FROM Treasury), so it's shown to regional users, and
     * also to Accounting (is_accounting, RC 012) for its Admin Fee Fund Transfer memos;
     * see ftla-page.php's own use of this same call.
     */
    public function memoDefaults(int $userId): array
    {
        $rcId = null;
        try {
            $rcId = $userId > 0 ? GlobalService::getUserRcId($userId) : null;
        } catch (\Exception $e) {
            $rcId = null;
        }
        $isRegion = false;
        if ($rcId !== null) {
            $officeType = App\ExecuteScalar(
                'SELECT office_type FROM fims.responsibility_code WHERE rc_id = ' . $this->str($rcId),
                'DB'
            );
            $isRegion = trim((string) $officeType) === 'Regional';
        }
        $types = array_map(fn ($v) => ['value' => $v, 'label' => self::TRANSFER_TYPES[$v]], self::MEMO_TRANSFER_TYPES);

        return ['success' => true, 'data' => [
            'transfer_type' => $rcId === self::RC_ACCOUNTING ? 'ADMIN_FEE_FUND_TRANSFER' : 'REGIONAL_FUND_TRANSFER',
            'rc_id'         => $rcId,
            'is_region'     => $isRegion,
            'is_accounting' => $rcId === self::RC_ACCOUNTING,
            'types'         => $types,
        ]];
    }

    /** The memo's type: the one sent when it is a memo type, else the user's default. */
    private function memoTransferType(array $b, int $userId): string
    {
        $t = strtoupper(trim((string) ($b['transfer_type'] ?? '')));

        return in_array($t, self::MEMO_TRANSFER_TYPES, true) ? $t : $this->memoDefaults($userId)['data']['transfer_type'];
    }

    /** Save (create when $id is null, else update) a memo; $submit = also send it to Treasury (locks it). */
    public function saveMemo(?int $id, array $b, int $userId, bool $submit): array
    {
        try {
            $date   = substr(trim((string) ($b['date'] ?? '')), 0, 10);
            $amount = $b['amount'] ?? null;
            $errors = [];
            if (!$this->validDate($date)) {
                $errors[] = 'Date is required (YYYY-MM-DD).';
            }
            if (!is_numeric($amount) || (float) $amount <= 0) {
                $errors[] = 'Amount must be greater than zero.';
            }
            foreach (['for_name' => 'FOR — Name', 'for_title' => 'FOR — Title', 'particulars' => 'Particulars'] as $k => $label) {
                if (trim((string) ($b[$k] ?? '')) === '') {
                    $errors[] = "{$label} is required.";
                }
            }
            if ($errors) {
                return ['success' => false, 'message' => implode(' ', $errors), 'errors' => $errors];
            }

            // the RFA / LAA picked by number → their allocation_id (blank / unknown number = none)
            $allocId = function (string $type, string $number): ?int {
                $number = trim($number);
                if ($number === '') {
                    return null;
                }
                $v = App\ExecuteScalar(
                    "SELECT allocation_id FROM fims.budget_allocation WHERE allocation_type = '{$type}' AND deleted_at IS NULL
                       AND allocation_number = " . $this->str($number) . ' ORDER BY allocation_id DESC LIMIT 1',
                    'DB'
                );

                return $v ? (int) $v : null;
            };
            $rfaNumber = trim((string) ($b['rfa_number'] ?? ''));
            $laaNumber = trim((string) ($b['laa_number'] ?? ''));
            $memoSigs  = [
                'rfa_number'  => $rfaNumber,
                'rfa_date'    => trim((string) ($b['rfa_date'] ?? '')),
                'laa_number'  => $laaNumber,
                'fiscal_year' => trim((string) ($b['laa_fiscal_year'] ?? '')),
            ];
            $toBank = $this->intOrNull($b['to_bank_account_id'] ?? null);

            App\Execute('BEGIN', 'DB');
            if ($id === null) {
                $res = $this->create([
                    'status'                  => 'DRAFT',
                    'transfer_type'           => $this->memoTransferType($b, $userId),
                    'transfer_date'           => $date,
                    'transfer_amount'         => $amount,
                    'purpose'                 => $b['particulars'],
                    'to_bank_account_id'      => $toBank === 'NULL' ? null : $toBank,
                    'for_name'                => $b['for_name'] ?? null,
                    'for_title'               => $b['for_title'] ?? null,
                    'thru_name'               => $b['thru_name'] ?? null,
                    'thru_title'              => $b['thru_title'] ?? null,
                    'subject'                 => $b['subject'] ?? null,
                    'signatory_name_memo'     => $b['sig_name'] ?? null,
                    'signatory_position_memo' => $b['sig_title'] ?? null,
                    'rfa_id'                  => $allocId('RFA', $rfaNumber),
                    'laa_id'                  => $allocId('LAA', $laaNumber),
                    'signatories'             => $memoSigs,
                ], $userId);
                if (empty($res['success'])) {
                    App\Execute('ROLLBACK', 'DB');

                    return $res;
                }
                $id = (int) $res['data']['fund_transfer_id'];
                App\Execute("UPDATE {$this->table} SET memo_status = 'DRAFT' WHERE fund_transfer_id = {$id}", 'DB');
            } else {
                $cur = App\ExecuteRow("SELECT status, memo_status, ftla_number FROM {$this->table} WHERE fund_transfer_id = {$id} FOR UPDATE", 'DB');
                if (!$cur || ($cur['memo_status'] ?? null) === null) {
                    App\Execute('ROLLBACK', 'DB');

                    return ['success' => false, 'message' => "FTLA Request Memo #{$id} not found.", 'httpCode' => 404];
                }
                if ($cur['memo_status'] !== 'DRAFT' || $cur['status'] !== 'DRAFT') {
                    App\Execute('ROLLBACK', 'DB');

                    return ['success' => false, 'message' => "The memo of {$cur['ftla_number']} was already submitted to Treasury — it can no longer be changed."];
                }
                $uid = $userId > 0 ? (string) $userId : 'NULL';
                App\Execute(
                    "UPDATE {$this->table} SET
                        transfer_type = {$this->str($this->memoTransferType($b, $userId))},
                        transfer_date = {$this->str($date)}, transfer_amount = {$this->decimal($amount)},
                        purpose = {$this->str($b['particulars'])}, to_bank_account_id = {$toBank},
                        for_name = {$this->strOrNull($b['for_name'] ?? null)}, for_title = {$this->strOrNull($b['for_title'] ?? null)},
                        thru_name = {$this->strOrNull($b['thru_name'] ?? null)}, thru_title = {$this->strOrNull($b['thru_title'] ?? null)},
                        subject = {$this->strOrNull($b['subject'] ?? null)},
                        signatory_name_memo = {$this->strOrNull($b['sig_name'] ?? null)},
                        signatory_position_memo = {$this->strOrNull($b['sig_title'] ?? null)},
                        rfa_id = {$this->intOrNull($allocId('RFA', $rfaNumber))}, laa_id = {$this->intOrNull($allocId('LAA', $laaNumber))},
                        signatories = COALESCE(signatories, '{}'::jsonb) || {$this->jsonb($memoSigs, '{}')},
                        updated_by = {$uid}, updated_at = CURRENT_TIMESTAMP
                     WHERE fund_transfer_id = {$id}",
                    'DB'
                );
            }
            if ($submit) {
                $uid = $userId > 0 ? (string) $userId : 'NULL';
                App\Execute(
                    "UPDATE {$this->table} SET memo_status = 'SUBMITTED', memo_submitted_at = CURRENT_TIMESTAMP, memo_submitted_by = {$uid}
                     WHERE fund_transfer_id = {$id}",
                    'DB'
                );
            }
            // the Administration Fee billings this memo requests (admin_fee_ids from the Admin Fee page): linked in the same transaction,
            // so they leave its Collect Admin Fee list; refused (nothing saved) when one is no longer free — AdminFeeService::linkMemo()
            $feeIds = $b['admin_fee_ids'] ?? [];
            $feeIds = is_array($feeIds) ? $feeIds : explode(',', (string) $feeIds);
            if ($err = (new AdminFeeService())->linkMemo($feeIds, $id)) {
                App\Execute('ROLLBACK', 'DB');

                return ['success' => false, 'message' => $err];
            }
            App\Execute('COMMIT', 'DB');

            $memo = $this->getMemo($id)['data'] ?? ['fund_transfer_id' => $id];

            return [
                'success' => true,
                'message' => $submit
                    ? "FTLA Request Memo {$memo['ftla_number']} submitted to Treasury."
                    : "FTLA Request Memo {$memo['ftla_number']} saved as draft.",
                'data'    => $memo,
            ];
        } catch (\Exception $e) {
            try { App\Execute('ROLLBACK', 'DB'); } catch (\Exception $ignored) {}
            App\LogError('FtlaService::saveMemo ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the FTLA Request Memo.'];
        }
    }

    /** One memo, in the memo form's own field names (FtlaPage "FTLA Request Memo"). */
    public function getMemo(int $id): array
    {
        $row = App\ExecuteRow(
            "SELECT ft.fund_transfer_id, ft.ftla_number, ft.status, ft.memo_status, ft.memo_submitted_at, ft.transfer_type,
                    to_char(ft.transfer_date, 'YYYY-MM-DD') AS date, ft.transfer_amount AS amount,
                    ft.for_name, ft.for_title, ft.thru_name, ft.thru_title, ft.subject, ft.purpose AS particulars,
                    ft.to_bank_account_id, ft.signatory_name_memo AS sig_name, ft.signatory_position_memo AS sig_title,
                    ft.signatories->>'rfa_number' AS rfa_number, ft.signatories->>'rfa_date' AS rfa_date,
                    ft.signatories->>'laa_number' AS laa_number, ft.signatories->>'fiscal_year' AS laa_fiscal_year,
                    TRIM(CONCAT_WS(' ', su.first_name, su.last_name)) AS memo_submitted_by_name
             FROM {$this->table} ft
             LEFT JOIN {$this->tableUsers} su ON su.user_id = ft.memo_submitted_by
             WHERE ft.fund_transfer_id = {$id} AND ft.memo_status IS NOT NULL",
            'DB'
        );
        if (!$row) {
            return ['success' => false, 'message' => "FTLA Request Memo #{$id} not found.", 'httpCode' => 404];
        }
        $row['is_editable'] = $row['memo_status'] === 'DRAFT' && $row['status'] === 'DRAFT';

        return ['success' => true, 'data' => $row];
    }

    /** The saved memos (newest first), with their FTLA's status. Optional: memo_status, search, page, page_size. */
    public function getMemoList(array $params): array
    {
        try {
            $where = ['ft.memo_status IS NOT NULL'];
            $ms    = strtoupper(trim((string) ($params['memo_status'] ?? '')));
            if (in_array($ms, ['DRAFT', 'SUBMITTED'], true)) {
                $where[] = "ft.memo_status = '{$ms}'";
            }
            if (!empty($params['search'])) {
                $kw      = App\QuotedValue('%' . $params['search'] . '%', App\DataType::STRING, 'DB');
                $where[] = "(ft.ftla_number ILIKE {$kw} OR ft.subject ILIKE {$kw} OR ft.purpose ILIKE {$kw} OR ft.signatories->>'rfa_number' ILIKE {$kw})";
            }
            $whereSql = implode(' AND ', $where);
            $page     = max(1, (int) ($params['page'] ?? 1));
            $limit    = min(100, max(1, (int) ($params['page_size'] ?? 10)));
            $total    = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} ft WHERE {$whereSql}", 'DB');
            $rows     = App\ExecuteRows(
                "SELECT ft.fund_transfer_id, ft.ftla_number, ft.status, ft.memo_status, ft.memo_submitted_at,
                        ft.transfer_date, ft.transfer_amount, ft.subject, ft.purpose, ft.for_name,
                        ft.signatories->>'rfa_number' AS rfa_number, ft.created_at
                 FROM {$this->table} ft
                 WHERE {$whereSql}
                 ORDER BY ft.created_at DESC, ft.fund_transfer_id DESC
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('FtlaService::getMemoList ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the FTLA Request Memos.'];
        }
    }

    // ── create / update ──

    public function create(array $body, int $userId): array
    {
        try {
            $transferDate = trim((string) ($body['transfer_date'] ?? ''));
            $transferType = trim((string) ($body['transfer_type'] ?? ''));
            $amount       = $body['transfer_amount'] ?? null;
            $purpose      = trim((string) ($body['purpose'] ?? ''));

            // "Multiple debit accounts" (Treasury's ftla-preparation.php checkbox) and/or
            // "multiple credit accounts" (Treasury's ftlafundtransfer.php paired FROM/TO
            // rows). transfer_amount is always the from_accounts sum when rows are given —
            // never the client-entered total — same principle as Treasury's FtlaFundTransferService.
            $fromAccounts = $this->normalizeFromAccounts($body['from_accounts'] ?? []);
            $toAccountIds = $this->normalizeAccountIds($body['to_accounts'] ?? []);
            $paired       = count($toAccountIds) > 1;

            $errors = [];
            if ($paired && count($toAccountIds) !== count($fromAccounts)) {
                $errors[] = 'Paired debit/credit accounts must have the same number of rows.';
            }

            if ($paired && !$errors) {
                foreach ($fromAccounts as $i => $r) {
                    if ($r['bank_account_id'] === $toAccountIds[$i]['bank_account_id']) {
                        $errors[] = 'Row ' . ($i + 1) . ": the debit and credit account can't be the same.";
                        break;
                    }
                }
                $amount     = array_sum(array_column($fromAccounts, 'amount'));
                $toBankId   = (string) $toAccountIds[0]['bank_account_id'];
                $fromBankId = $fromAccounts[0]['bank_account_id'];
            } else {
                $toBankId = $this->intOrNull(
                    $toAccountIds ? $toAccountIds[0]['bank_account_id'] : ($body['to_bank_account_id'] ?? null)
                );
                if ($fromAccounts) {
                    $amount = array_sum(array_column($fromAccounts, 'amount'));
                }
                $fromBankId = $fromAccounts
                    ? $fromAccounts[0]['bank_account_id']
                    : (!empty($body['from_bank_account_id']) ? (int) $body['from_bank_account_id'] : null);

                foreach ($fromAccounts as $r) {
                    if ($toBankId !== 'NULL' && $r['bank_account_id'] === (int) $toBankId) {
                        $errors[] = 'A debit (source) account cannot be the same as the destination account.';
                        break;
                    }
                }
            }

            if (!$this->validDate($transferDate)) {
                $errors[] = 'Transfer Date is required and must be a valid date (YYYY-MM-DD).';
            }
            if ($transferType === '') {
                $errors[] = 'Transfer Type is required.';
            }
            if (!is_numeric($amount) || (float) $amount <= 0) {
                $errors[] = 'Transfer Amount must be greater than zero.';
            }
            if ($purpose === '') {
                $errors[] = 'Purpose / Particulars is required.';
            }
            $errors = array_merge($errors, $this->validateDvNumbers($fromAccounts, $body));
            if ($errors) {
                return ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors];
            }

            $statusIn = strtoupper(trim((string) ($body['status'] ?? '')));
            // "Save Draft" sends status=DRAFT explicitly; "Submit" sends no status at all,
            // which defaults to the first real step after DRAFT (no FOR_RM_APPROVAL gating
            // without real org data to route it through — see the class doc comment).
            $status = ($statusIn === 'DRAFT' || $statusIn === 'CANCELLED') ? $statusIn : 'FOR_REVIEW';
            // Internal callers only (Fund Sweeping): the FTLA is just the record of a transfer that is
            // already approved — the JEV, reviewed by Accounting, is what actually moves the books.
            // Never reachable from the form's own payload, which sends only DRAFT / nothing.
            if (!empty($body['record_only']) && $statusIn === 'APPROVED' && $transferType === 'SETTLEMENT_TO_MAIN') {
                $status = 'APPROVED';
            }

            $uid        = $userId > 0 ? (string) $userId : 'NULL';
            $preparedBy = !empty($body['prepared_by']) ? $this->intOrNull($body['prepared_by']) : $uid;

            // ftla_number is normally auto-generated (PREFIX-YYYY-MM-####,
            // same convention as PurchaseOrderService) — but a manually
            // typed one is honored instead when given (e.g. to match a
            // paper FTLA number already issued before this system existed).
            // ftla_number has a UNIQUE constraint on the table, so a
            // duplicate manual entry is checked here first for a clean
            // error instead of an opaque DB constraint failure.
            $ftlaNumber = trim((string) ($body['ftla_number'] ?? ''));
            if ($ftlaNumber !== '') {
                $dupe = App\ExecuteRow(
                    "SELECT fund_transfer_id FROM {$this->table} WHERE ftla_number = " . $this->str($ftlaNumber),
                    'DB'
                );
                if ($dupe) {
                    return ['success' => false, 'message' => "FTLA number \"{$ftlaNumber}\" is already in use."];
                }
            } else {
                $ftlaNumber = $this->nextFtlaNumber($transferDate);
            }

            $timestampCol = self::STATUS_TIMESTAMP_COLUMN[$status] ?? null;
            $extraCol     = $timestampCol ? ", {$timestampCol}" : '';
            $extraVal     = $timestampCol ? ', CURRENT_TIMESTAMP' : '';

            $row = App\ExecuteRow(
                "INSERT INTO {$this->table} (
                    ftla_number, transfer_type, transfer_date, to_bank_account_id, from_bank_account_id,
                    from_accounts, to_accounts, transfer_amount,
                    is_temporary, repayment_due_date, purpose, request_reference, dv_numbers,
                    supporting_documents, signatories, bank_officers,
                    laa_id, rfa_id, fund_source_id, pool_id, reverses_transfer_id,
                    for_name, for_title, thru_name, thru_title, subject,
                    signatory_name_memo, signatory_position_memo,
                    prepared_by, status, created_by, created_at{$extraCol}
                ) VALUES (
                    {$this->str($ftlaNumber)}, {$this->str($transferType)}, {$this->str($transferDate)},
                    {$toBankId}, {$this->intOrNull($fromBankId)},
                    {$this->jsonb($fromAccounts, '[]')}, {$this->jsonb($toAccountIds, '[]')}, {$this->decimal($amount)},
                    {$this->bool($body['is_temporary'] ?? false)}, {$this->dateOrNull($body['repayment_due_date'] ?? null)},
                    {$this->str($purpose)}, {$this->strOrNull($body['request_reference'] ?? null)},
                    {$this->strOrNull($this->dvNumbersFor($fromAccounts, $body))},
                    {$this->jsonb($body['supporting_documents'] ?? null, '[]')},
                    {$this->jsonb($body['signatories'] ?? null, '{}')},
                    {$this->jsonb($body['bank_officers'] ?? null, '{}')},
                    {$this->intOrNull($body['laa_id'] ?? null)}, {$this->intOrNull($body['rfa_id'] ?? null)},
                    {$this->intOrNull($body['fund_source_id'] ?? null)}, {$this->intOrNull($body['pool_id'] ?? null)},
                    {$this->intOrNull($body['reverses_transfer_id'] ?? null)},
                    {$this->strOrNull($body['for_name'] ?? null)}, {$this->strOrNull($body['for_title'] ?? null)},
                    {$this->strOrNull($body['thru_name'] ?? null)}, {$this->strOrNull($body['thru_title'] ?? null)},
                    {$this->strOrNull($body['subject'] ?? null)},
                    {$this->strOrNull($body['signatory_name_memo'] ?? null)}, {$this->strOrNull($body['signatory_position_memo'] ?? null)},
                    {$preparedBy}, {$this->str($status)}, {$uid}, CURRENT_TIMESTAMP{$extraVal}
                ) RETURNING fund_transfer_id, ftla_number",
                'DB'
            );
            if (empty($row['fund_transfer_id'])) {
                return ['success' => false, 'message' => 'Failed to create FTLA record.'];
            }

            GlobalService::logStatusChange(self::STATUS_LOG_FOR, (int) $row['fund_transfer_id'], $status, $userId);

            return [
                'success'  => true,
                'message'  => "FTLA {$row['ftla_number']} created successfully.",
                'data'     => ['fund_transfer_id' => (int) $row['fund_transfer_id'], 'ftla_number' => $row['ftla_number'], 'status' => $status],
                'httpCode' => 201,
            ];
        } catch (\Exception $e) {
            App\LogError('FtlaService::create ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create FTLA record.'];
        }
    }

    /**
     * Builds and immediately posts ONE combined payment Journal Entry Voucher for every DV this
     * FTLA lists — the "same journal entries as the check" piece: Dr Accounts Payable / Cr Cash,
     * posted straight to the General Ledger with no Section Chief -> Division Manager ->
     * Department Manager review chain, same as CheckProcessingService::saveCheck() does when it
     * prepares a check. The one difference from a check (1 check = 1 DV = 1 JEV) is this JEV
     * covers every DV the FTLA lists at once — one Dr Accounts Payable line per DV that actually
     * has something to settle (createPaymentJev()'s own "no-op if the DV's SETUP JEV never routed
     * through AP" rule applies per DV here too), one Cr Cash line for the FTLA's destination bank
     * account, for the combined total.
     *
     * Re-validates every DV is still FOR_TREASURY at this exact moment, not just when it was
     * tagged (validateDvNumbers() already checked that, but a DV can move on — or get cancelled —
     * in the meantime). Every listed DV is released (FOR_TREASURY -> RELEASED) once the JEV is
     * posted, even one with nothing to settle — same as a check never skips the release just
     * because there was nothing left on Accounts Payable.
     *
     * NOTE: unlike a check, this JEV's dv_id is NULL once it covers more than one DV — fims.
     * journal_entry_vouchers has room for only one. The ADADJ journal's DV -> JEV join
     * (GeneralLedgerService::disbursementJevJoin(), keyed by dv_id) won't resolve a jev_no for a
     * DV released this way; this deliberately does NOT write to fims.ada_releases to avoid
     * implying otherwise. fund_transfers.jev_id (returned here, and set by update()) is this
     * FTLA's own record of which JEV it posted.
     *
     * Returns ['success' => true, 'jev_id' => int|null] on success (null only when nothing on any
     * linked DV needed settling), or ['success' => false, 'message' => ...] — update() returns
     * that message straight through and leaves the FTLA's status untouched.
     */
    private function submitPaymentJev(array $cur, int $userId): array
    {
        $dvNumbers = array_values(array_unique(array_filter(
            array_map('trim', preg_split('/\R/', (string) ($cur['dv_numbers'] ?? '')))
        )));
        if (!$dvNumbers) {
            return ['success' => false, 'message' => 'This FTLA has no DV linked to it — add one before submitting to Accounting.'];
        }

        $bankAccountId = (int) ($cur['to_bank_account_id'] ?? 0);
        if ($bankAccountId <= 0) {
            return ['success' => false, 'message' => 'This FTLA has no destination bank account — set one before submitting to Accounting.'];
        }
        // sl_account_code: the bank account's OWN Cash sub-ledger (fims.bank_accounts.sl_code -> a
        // chart_of_accounts child row, e.g. "1-01-02-010-01" — set up via Bank Management's own
        // GL/SL two-step picker, same convention as fims.vendors.sl_code) when one is configured,
        // instead of the bare account_code — same reasoning GeneralLedgerService::createPaymentJev()
        // uses for a check's own Cash credit line.
        $bank = App\ExecuteRow(
            "SELECT ba.account_code, ba.account_name, sl_coa.account_code AS sl_account_code
             FROM {$this->tableBank} ba
             LEFT JOIN {$this->tableCoa} sl_coa ON sl_coa.account_id = ba.sl_code
             WHERE ba.bank_account_id = {$bankAccountId}",
            'DB'
        );
        if (!$bank || !$bank['account_code']) {
            return ['success' => false, 'message' => $bank
                ? "Bank account '{$bank['account_name']}' has no Chart-of-Accounts Cash account mapped — configure it before submitting."
                : "Bank account #{$bankAccountId} not found."];
        }
        $bankCreditAccountCode = $bank['sl_account_code'] ?: $bank['account_code'];

        $dvs = App\ExecuteRowsAssociative(
            "SELECT dv.dv_id, dv.dv_no, dv.net_amount, st.name AS status
             FROM {$this->tableDv} dv
             LEFT JOIN {$this->tableDvStatus} st ON st.id = dv.status_id
             WHERE dv.dv_no IN (" . implode(',', array_map(fn ($n) => $this->str($n), $dvNumbers)) . ')',
            'DB'
        ) ?: [];
        $byNo = [];
        foreach ($dvs as $row) {
            $byNo[$row['dv_no']] = $row;
        }
        foreach ($dvNumbers as $num) {
            if (!isset($byNo[$num])) {
                return ['success' => false, 'message' => "DV No. \"{$num}\" was not found."];
            }
        }
        // Already posted for this FTLA by an earlier trigger (e.g. APPROVED, then COMPLETED):
        // hand back that JEV instead of posting a second one.
        $existing = App\ExecuteScalar(
            "SELECT jev_id FROM {$this->tableJev} WHERE jev_type = 'PAYMENT' AND doc_ref_no = " . $this->str($cur['ftla_number']) . ' ORDER BY jev_id LIMIT 1',
            'DB'
        );
        if ($existing) {
            return ['success' => true, 'jev_id' => (int) $existing];
        }
        foreach ($dvNumbers as $num) {
            // RELEASED is fine: a DV paid straight from Cash may already be released, and this
            // FTLA still needs its own Dr Cash / Cr Bank JEV.
            if (!in_array($byNo[$num]['status'], ['FOR_TREASURY', 'RELEASED'], true)) {
                return ['success' => false, 'message' => "DV No. \"{$num}\" is {$byNo[$num]['status']}, not FOR_TREASURY — it isn't ready for release."];
            }
        }

        // Each DV's own SETUP JEV AP line — same lookup GeneralLedgerService::createPaymentJev()
        // uses, duplicated here (not reused) since that method is hardwired to a single dv_id/JEV.
        $debitLines = [];
        $fiscalYr   = null;
        $bookId     = null;
        foreach ($dvNumbers as $num) {
            $dvId   = (int) $byNo[$num]['dv_id'];
            $amount = (float) $byNo[$num]['net_amount'];

            $setupJev = App\ExecuteRow(
                "SELECT jev_id, fiscal_yr, book_id FROM {$this->tableJev} WHERE dv_id = {$dvId} AND jev_type = 'SETUP'",
                'DB'
            );
            if (!$setupJev) {
                return ['success' => false, 'message' => "DV {$num} has no posted Journal Entry Voucher to settle."];
            }
            $fiscalYr ??= $setupJev['fiscal_yr'];
            $bookId   ??= $setupJev['book_id'];

            $apLine = App\ExecuteRow(
                "SELECT jl.account_code, jl.sl_code, jl.sl_detail_id, jl.rc_id
                 FROM {$this->tableJevLines} jl
                 JOIN {$this->tableCoa} c ON c.account_code = jl.account_code
                 LEFT JOIN {$this->tableCoa} p ON p.account_id = c.parent_account_id
                 WHERE jl.jev_id = " . (int) $setupJev['jev_id'] . '
                   AND jl.credit > 0
                   AND (jl.account_code = ' . $this->str(self::AP_ACCOUNT_CODE) . '
                        OR p.account_code = ' . $this->str(self::AP_ACCOUNT_CODE) . ')
                 ORDER BY jl.line_number LIMIT 1',
                'DB'
            );
            if (!$apLine) {
                // DV was already paid straight out of Cash at setup (no Accounts Payable to
                // settle): this FTLA moves that cash into the bank, so Dr the Cash account the
                // setup JEV credited, Cr the bank (below).
                $apLine = App\ExecuteRow(
                    "SELECT jl.account_code, jl.sl_code, jl.sl_detail_id, jl.rc_id
                     FROM {$this->tableJevLines} jl
                     WHERE jl.jev_id = " . (int) $setupJev['jev_id'] . "
                       AND jl.credit > 0 AND jl.account_code LIKE '1-01-%'
                     ORDER BY jl.line_number LIMIT 1",
                    'DB'
                );
            }
            if ($apLine) {
                $debitLines[] = ['dv_no' => $num, 'amount' => $amount] + $apLine;
            }
        }

        if (!$debitLines) {
            // Nothing on any linked DV routed through Accounts Payable — e.g. all were already
            // paid straight out of Cash at setup time. Not an error; still release every DV.
            $released = $this->releaseLinkedDvs($dvNumbers, $byNo, $userId);
            if (!$released['success']) {
                return $released;
            }

            return ['success' => true, 'jev_id' => null];
        }

        $total     = array_sum(array_column($debitLines, 'amount'));
        $startId   = $this->getJevStatusIdByName('FOR_SECTION_CHIEF');
        if ($startId === null) {
            return ['success' => false, 'message' => "Status 'FOR_SECTION_CHIEF' is not configured in fims.settings_status for journal entry vouchers."];
        }
        $jevNo = $this->nextPaymentJevNumber();
        $uid   = $userId > 0 ? (string) $userId : 'NULL';

        // dv_id is only meaningful for a single-DV FTLA — a JEV row has exactly one dv_id, so a
        // combined multi-DV payment still has to leave it NULL (the register's "standalone" fallback
        // is really "not tied to exactly one DV", not "has no DV at all" — see v_journal_entry_
        // vouchers' own header comment). particulars always lists every DV it settles, so the
        // register still reads right even when dv_id can't carry that information.
        $singleDvId  = count($dvNumbers) === 1 ? (int) $byNo[$dvNumbers[0]]['dv_id'] : null;
        $particulars = 'Payment via ' . $cur['ftla_number'] . ' — DV ' . implode(', ', $dvNumbers);

        App\Execute('BEGIN', 'DB');
        try {
            $jevRow = App\ExecuteRow(
                "INSERT INTO {$this->tableJev}
                    (jev_no, dv_id, fiscal_yr, book_id, jev_type, source_module, doc_ref_no, particulars, total_debit, total_credit, status_id, created_by)
                 VALUES (" . $this->str($jevNo) . ', ' . $this->intOrNull($singleDvId) . ', ' . $this->intOrNull($fiscalYr) . ', ' . $this->intOrNull($bookId)
                    . ", 'PAYMENT', 'TREASURY', " . $this->str($cur['ftla_number']) . ', ' . $this->str($particulars) . ', '
                    . (float) $total . ', ' . (float) $total . ", {$startId}, {$uid})
                 RETURNING jev_id",
                'DB'
            );
            $jevId = (int) $jevRow['jev_id'];

            $lineNo = 1;
            foreach ($debitLines as $d) {
                App\Execute(
                    "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description, sl_code, sl_detail_id, rc_id)
                     VALUES ({$jevId}, " . $lineNo++ . ', ' . $this->str($d['account_code']) . ', ' . (float) $d['amount'] . ', 0, '
                        . $this->str("Payment via {$cur['ftla_number']} — DV {$d['dv_no']}") . ', '
                        . $this->strOrNull($d['sl_code']) . ', ' . $this->intOrNull($d['sl_detail_id']) . ', '
                        . $this->strOrNull($d['rc_id']) . ')',
                    'DB'
                );
            }
            App\Execute(
                "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description)
                 VALUES ({$jevId}, {$lineNo}, " . $this->str($bankCreditAccountCode) . ', 0, ' . (float) $total . ', '
                    . $this->str("Payment via {$cur['ftla_number']}") . ')',
                'DB'
            );

            // NOT posted here: the JEV is left at FOR_SECTION_CHIEF so Accounting reviews it (Section
            // Chief -> Division Manager -> Department Manager) and only that final approval posts it to
            // the General Ledger (DisbursementVoucherService::changeJevStatus()), like every other transaction.
            App\Execute('COMMIT', 'DB');
        } catch (\Exception $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('FtlaService::submitPaymentJev ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the payment Journal Entry Voucher.'];
        }

        // Released AFTER the JEV above is committed, same ordering CheckProcessingService::
        // saveCheck() uses and for the same reason: DisbursementVoucherService::changeStatus()
        // opens and commits its own transaction, so anything that still needs to be atomic with
        // the JEV must happen first.
        $released = $this->releaseLinkedDvs($dvNumbers, $byNo, $userId);
        if (!$released['success']) {
            return $released;
        }

        return ['success' => true, 'jev_id' => $jevId];
    }

    /**
     * JEV for a Settlement to Main Depository (Fund Sweeping): Dr the Main Depository bank's
     * GL/SL, Cr each swept source bank's GL/SL. Uses the bank's own SL account code when one is
     * configured (same rule as submitPaymentJev()), else its GL account_code.
     * Returns ['success' => true, 'jev_id' => int] or ['success' => false, 'message' => ...].
     */
    private function submitSettlementJev(array $cur, int $userId): array
    {
        $toId = (int) ($cur['to_bank_account_id'] ?? 0);
        $from = $this->normalizeFromAccounts($cur['from_accounts'] ?? []);
        if (!$from && (int) ($cur['from_bank_account_id'] ?? 0) > 0) {
            $from = [['bank_account_id' => (int) $cur['from_bank_account_id'], 'amount' => round((float) $cur['transfer_amount'], 2), 'dv_no' => '']];
        }
        if ($toId <= 0 || !$from) {
            return ['success' => false, 'message' => 'This settlement FTLA needs a source and a destination bank account before it can be submitted to Accounting.'];
        }

        $ids  = array_unique(array_merge([$toId], array_column($from, 'bank_account_id')));
        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.account_code, sl_coa.account_code AS sl_account_code
             FROM {$this->tableBank} ba
             LEFT JOIN {$this->tableCoa} sl_coa ON sl_coa.account_id = ba.sl_code
             WHERE ba.bank_account_id IN (" . implode(',', array_map('intval', $ids)) . ')',
            'DB'
        ) ?: [];
        $codes = [];
        foreach ($rows as $r) {
            $code = $r['sl_account_code'] ?: $r['account_code'];
            if (!$code) {
                return ['success' => false, 'message' => "Bank account '{$r['account_name']}' has no Chart-of-Accounts account mapped — configure it in Bank Account Management before submitting."];
            }
            $codes[(int) $r['bank_account_id']] = $code;
        }
        foreach ($ids as $id) {
            if (!isset($codes[(int) $id])) {
                return ['success' => false, 'message' => "Bank account #{$id} not found."];
            }
        }

        $total = round(array_sum(array_column($from, 'amount')), 2);
        $startId = $this->getJevStatusIdByName('FOR_SECTION_CHIEF');
        if ($startId === null) {
            return ['success' => false, 'message' => "Status 'FOR_SECTION_CHIEF' is not configured in fims.settings_status for journal entry vouchers."];
        }
        $jevNo       = $this->nextPaymentJevNumber();
        $uid         = $userId > 0 ? (string) $userId : 'NULL';
        $fiscalYr    = (int) substr((string) ($cur['transfer_date'] ?: date('Y-m-d')), 0, 4);
        // Every transfer_type this method handles (SETTLEMENT_TO_MAIN plus every Cross Access &
        // Reversion type below) moves cash between two of THIS office's own bank accounts with no
        // DV behind it; only a real Settlement's destination is guaranteed to BE the Main
        // Depository, so the label/booking stays settlement-specific and everything else just
        // uses its own TRANSFER_TYPES label.
        $transferType   = $cur['transfer_type'] ?? '';
        $isSettlement   = $transferType === 'SETTLEMENT_TO_MAIN';
        $label          = $isSettlement ? 'Settlement' : (self::TRANSFER_TYPES[$transferType] ?? 'Transfer');
        $particulars    = ($isSettlement ? 'Settlement to Main Depository' : $label) . ' via ' . $cur['ftla_number'];
        // Bank accounts carry no book; a Settlement always lands at the Main Depository, so it
        // books to the Main Office book (fims.books code MAIN-OFFICE) — none of the other types
        // here guarantee that same destination, so they're left unbooked (NULL), same as every
        // other book-less FTLA already going through submitPaymentJev().
        $bookId = $isSettlement ? App\ExecuteScalar("SELECT book_id FROM fims.books WHERE code = 'MAIN-OFFICE'", 'DB') : null;

        App\Execute('BEGIN', 'DB');
        try {
            $jevRow = App\ExecuteRow(
                "INSERT INTO {$this->tableJev}
                    (jev_no, dv_id, fiscal_yr, book_id, jev_type, source_module, doc_ref_no, particulars, total_debit, total_credit, status_id, created_by)
                 VALUES (" . $this->str($jevNo) . ', NULL, ' . $fiscalYr . ', ' . $this->intOrNull($bookId) . ', '
                    . "'PAYMENT', 'TREASURY', " . $this->str($cur['ftla_number']) . ', ' . $this->str($particulars) . ', '
                    . $total . ', ' . $total . ", {$startId}, {$uid})
                 RETURNING jev_id",
                'DB'
            );
            $jevId  = (int) $jevRow['jev_id'];
            $lineNo = 1;
            $ins = function (string $code, float $debit, float $credit, string $desc) use ($jevId, &$lineNo) {
                App\Execute(
                    "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description)
                     VALUES ({$jevId}, " . $lineNo++ . ', ' . $this->str($code) . ", {$debit}, {$credit}, " . $this->str($desc) . ')',
                    'DB'
                );
            };
            $toDesc   = $isSettlement ? 'Main Depository' : 'destination account';
            $fromDesc = $isSettlement ? 'swept account' : 'source account';
            $ins($codes[$toId], $total, 0, "{$label} via {$cur['ftla_number']} — to {$toDesc}");
            foreach ($from as $f) {
                $ins($codes[(int) $f['bank_account_id']], 0, (float) $f['amount'], "{$label} via {$cur['ftla_number']} — from {$fromDesc}");
            }

            // NOT posted here — left at FOR_SECTION_CHIEF for Accounting's review chain, which posts it.
            App\Execute('COMMIT', 'DB');
        } catch (\Exception $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('FtlaService::submitSettlementJev ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the settlement Journal Entry Voucher.'];
        }

        return ['success' => true, 'jev_id' => $jevId];
    }

    /** FOR_TREASURY -> RELEASED for every DV listed, via DisbursementVoucherService's own authorized transition. */
    private function releaseLinkedDvs(array $dvNumbers, array $byNo, int $userId): array
    {
        $dvService = new DisbursementVoucherService();
        foreach ($dvNumbers as $num) {
            if (($byNo[$num]['status'] ?? '') === 'RELEASED') {
                continue;
            }
            $released = $dvService->changeStatus((int) $byNo[$num]['dv_id'], 'RELEASED', $userId);
            if (!$released['success']) {
                return ['success' => false, 'message' => "DV {$num}: {$released['message']}"];
            }
        }

        return ['success' => true];
    }

    /**
     * One-time backfill: posts the FTLA JEV for every FTLA already sitting in a JEV-trigger
     * status (see statusTriggersJev()) that has no jev_id — e.g. rows set to COMPLETED directly in
     * the DB, or moved before the trigger existed. Same builders as update(), so the same rules
     * apply; a failure on one FTLA is reported and doesn't stop the rest. $dryRun lists what
     * would be posted without writing anything.
     */
    public function backfillJevs(int $userId, bool $dryRun = false): array
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT fund_transfer_id, status, ftla_number, transfer_type, to_bank_account_id, dv_numbers,
                    from_bank_account_id, from_accounts, transfer_amount, transfer_date, jev_id
             FROM {$this->table}
             WHERE jev_id IS NULL AND status <> 'CANCELLED' ORDER BY fund_transfer_id",
            'DB'
        ) ?: [];

        $results = [];
        foreach ($rows as $cur) {
            if (!$this->statusTriggersJev((string) $cur['status'])) {
                continue;
            }
            $item = ['ftla_number' => $cur['ftla_number'], 'status' => $cur['status']];
            if ($dryRun) {
                $results[] = $item + ['result' => 'would post'];
                continue;
            }
            $r = in_array($cur['transfer_type'] ?? '', self::NO_DV_TRANSFER_TYPES, true)
                ? $this->submitSettlementJev($cur, $userId)
                : $this->submitPaymentJev($cur, $userId);
            if (!$r['success']) {
                $results[] = $item + ['result' => 'failed', 'message' => $r['message']];
                continue;
            }
            if (!empty($r['jev_id'])) {
                App\Execute("UPDATE {$this->table} SET jev_id = " . (int) $r['jev_id'] . ' WHERE fund_transfer_id = ' . (int) $cur['fund_transfer_id'], 'DB');
                $results[] = $item + ['result' => 'posted', 'jev_id' => (int) $r['jev_id']];
            } else {
                $results[] = $item + ['result' => 'nothing to post'];
            }
        }

        return ['success' => true, 'dry_run' => $dryRun, 'data' => $results];
    }

    /**
     * Statuses that post the FTLA JEV on entry, flagged by fims.settings_status.triggers_jev
     * (status_for = 'fund_transfers'; see "03 - alter/63 - settings_status_add_triggers_jev.sql").
     * fund_transfers.status stays the plain key (e.g. COMPLETED); it is resolved to its
     * settings_status.id here and that id is what's checked against the flagged rows.
     * Falls back to APPROVED + COMPLETED when the column isn't migrated yet or nothing is flagged.
     */
    private function statusTriggersJev(string $statusKey): bool
    {
        $statusKey = strtoupper($statusKey);
        $for       = $this->str(self::STATUS_LOG_FOR);
        try {
            $id = App\ExecuteScalar(
                "SELECT id FROM {$this->tableDvStatus} WHERE status_for = {$for} AND status_code = " . $this->str($statusKey),
                'DB'
            );
            $flagged = App\ExecuteRowsAssociative(
                "SELECT id FROM {$this->tableDvStatus} WHERE status_for = {$for} AND triggers_jev = TRUE",
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            return in_array($statusKey, ['APPROVED', 'COMPLETED'], true);
        }
        if (!$flagged) {
            return in_array($statusKey, ['APPROVED', 'COMPLETED'], true);
        }

        return $id && in_array((int) $id, array_map(fn ($r) => (int) $r['id'], $flagged), true);
    }

    /** Duplicated per-service copy — same convention as GeneralLedgerService's own private getStatusIdByName(). */
    private function getJevStatusIdByName(string $name): ?int
    {
        $row = App\ExecuteRow(
            "SELECT id FROM {$this->tableDvStatus} WHERE status_for = 'journal_entry_voucher' AND name = " . $this->str($name),
            'DB'
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    /** Same JEV-YY-MM-#### sequence as GeneralLedgerService::nextJevNumber() / DisbursementVoucherService::nextJevNumber(). */
    private function nextPaymentJevNumber(): string
    {
        $jevDate = date('Y-m-d');
        $prefix  = 'JEV-' . substr($jevDate, 2, 2) . '-' . substr($jevDate, 5, 2) . '-';
        $max     = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(jev_no FROM '[0-9]+$') AS INTEGER)), 0)
             FROM {$this->tableJev}
             WHERE jev_no LIKE " . $this->str($prefix . '%') . " AND jev_no ~ '-[0-9]+$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Builds its SET clause only from whatever keys are present in the body — a bare
     * {status: 'X'} call (from the list page's row actions / the status-tracking modal)
     * touches only status-related columns; a full edit from the form modal touches
     * every field it sends. $remarks is stored in fims.status_change_log, not on the row.
     */
    public function update(int|string $id, array $body, int $userId, ?string $remarks = null): array
    {
        try {
            $ftId = (int) $id;
            $cur  = App\ExecuteRow(
                "SELECT fund_transfer_id, status, ftla_number, transfer_type, to_bank_account_id, dv_numbers,
                        from_bank_account_id, from_accounts, transfer_amount, transfer_date, jev_id, attachments
                 FROM {$this->table} WHERE fund_transfer_id = {$ftId}",
                'DB'
            );
            if (!$cur) {
                return ['success' => false, 'message' => "FTLA #{$ftId} not found.", 'httpCode' => 404];
            }

            $set = [];
            $hasFieldEdit = false;
            foreach (self::PLAIN_STRING_FIELDS as $f) {
                if (array_key_exists($f, $body)) {
                    $set[] = "{$f} = " . $this->strOrNull($body[$f]);
                    $hasFieldEdit = true;
                }
            }
            foreach (self::INT_FIELDS as $f) {
                if (array_key_exists($f, $body)) {
                    $set[] = "{$f} = " . $this->intOrNull($body[$f]);
                    $hasFieldEdit = true;
                }
            }
            foreach (self::BOOL_FIELDS as $f) {
                if (array_key_exists($f, $body)) {
                    $set[] = "{$f} = " . $this->bool($body[$f]);
                    $hasFieldEdit = true;
                }
            }
            foreach (self::DATE_FIELDS as $f) {
                if (array_key_exists($f, $body)) {
                    $set[] = "{$f} = " . $this->dateOrNull($body[$f]);
                    $hasFieldEdit = true;
                }
            }
            foreach (self::JSON_FIELDS as $f) {
                if (array_key_exists($f, $body)) {
                    $set[] = "{$f} = " . $this->jsonb($body[$f], $f === 'signatories' || $f === 'bank_officers' ? '{}' : '[]');
                    $hasFieldEdit = true;
                }
            }
            // "Multiple debit accounts" and/or "multiple credit accounts" (paired FROM/TO
            // rows) — same shapes/precedence as create(). to_bank_account_id is handled
            // here too (not in the generic INT_FIELDS loop) since paired mode derives it
            // from to_accounts[0] instead of trusting the body's own value.
            $fromAccountsProvided = array_key_exists('from_accounts', $body);
            $toAccountsProvided   = array_key_exists('to_accounts', $body);
            $fromAccounts         = $fromAccountsProvided ? $this->normalizeFromAccounts($body['from_accounts']) : null;
            $toAccountIds         = $toAccountsProvided ? $this->normalizeAccountIds($body['to_accounts']) : null;
            $paired               = $toAccountsProvided && count($toAccountIds) > 1;
            $pairedAmount         = null;

            if ($paired) {
                $pairFrom = $fromAccounts ?? [];
                if (count($toAccountIds) !== count($pairFrom)) {
                    return ['success' => false, 'message' => 'Paired debit/credit accounts must have the same number of rows.'];
                }
                foreach ($pairFrom as $i => $r) {
                    if ($r['bank_account_id'] === $toAccountIds[$i]['bank_account_id']) {
                        return ['success' => false, 'message' => "Row " . ($i + 1) . ": the debit and credit account can't be the same."];
                    }
                }
                $set[]        = 'from_accounts = ' . $this->jsonb($pairFrom, '[]');
                $set[]        = 'to_accounts = ' . $this->jsonb($toAccountIds, '[]');
                $set[]        = 'from_bank_account_id = ' . $this->intOrNull($pairFrom[0]['bank_account_id'] ?? null);
                $set[]        = 'to_bank_account_id = ' . $this->intOrNull($toAccountIds[0]['bank_account_id']);
                $pairedAmount = array_sum(array_column($pairFrom, 'amount'));
                $hasFieldEdit = true;
            } else {
                if ($toAccountsProvided) {
                    $set[]        = 'to_accounts = ' . $this->jsonb($toAccountIds, '[]');
                    $set[]        = 'to_bank_account_id = ' . $this->intOrNull(
                        $toAccountIds ? $toAccountIds[0]['bank_account_id'] : ($body['to_bank_account_id'] ?? null)
                    );
                    $hasFieldEdit = true;
                } elseif (array_key_exists('to_bank_account_id', $body)) {
                    $set[]        = 'to_bank_account_id = ' . $this->intOrNull($body['to_bank_account_id']);
                    $hasFieldEdit = true;
                }

                if ($fromAccountsProvided) {
                    $toBankIdForCheck = $toAccountIds[0]['bank_account_id'] ?? (array_key_exists('to_bank_account_id', $body)
                        ? (int) $body['to_bank_account_id']
                        : (int) ($cur['to_bank_account_id'] ?? 0));
                    foreach ($fromAccounts as $r) {
                        if ($toBankIdForCheck > 0 && $r['bank_account_id'] === $toBankIdForCheck) {
                            return ['success' => false, 'message' => 'A debit (source) account cannot be the same as the destination account.'];
                        }
                    }
                    $fromBankId = $fromAccounts
                        ? $fromAccounts[0]['bank_account_id']
                        : (!empty($body['from_bank_account_id']) ? (int) $body['from_bank_account_id'] : null);
                    $set[]        = 'from_accounts = ' . $this->jsonb($fromAccounts, '[]');
                    $set[]        = 'from_bank_account_id = ' . $this->intOrNull($fromBankId);
                    $hasFieldEdit = true;
                } elseif (array_key_exists('from_bank_account_id', $body)) {
                    $set[]        = 'from_bank_account_id = ' . $this->intOrNull($body['from_bank_account_id']);
                    $hasFieldEdit = true;
                }
            }

            // dv_numbers is derived from the debit rows' own dv_no ("1 DV per
            // account") whenever there's more than one account to derive it
            // from — see dvNumbersFor()'s docblock. Must run after the
            // $paired/$fromAccounts block above, not alongside the other
            // PLAIN_STRING_FIELDS, since it needs $pairFrom/$fromAccounts
            // settled first.
            if ($paired || $fromAccountsProvided || array_key_exists('dv_numbers', $body)) {
                $dvSource = $paired ? $pairFrom : ($fromAccountsProvided ? $fromAccounts : []);
                $dvErrors = $this->validateDvNumbers($dvSource, $body, $ftId);
                if ($dvErrors) {
                    return ['success' => false, 'message' => 'Validation failed.', 'errors' => $dvErrors];
                }
                $set[]        = 'dv_numbers = ' . $this->strOrNull($this->dvNumbersFor($dvSource, $body));
                $hasFieldEdit = true;
            }

            if (array_key_exists('transfer_amount', $body)) {
                $amt = $pairedAmount ?? ($fromAccounts ? array_sum(array_column($fromAccounts, 'amount')) : $body['transfer_amount']);
                if (!is_numeric($amt) || (float) $amt <= 0) {
                    return ['success' => false, 'message' => 'Transfer Amount must be greater than zero.'];
                }
                $set[]        = 'transfer_amount = ' . $this->decimal($amt);
                $hasFieldEdit = true;
            } elseif ($pairedAmount !== null) {
                $set[]        = 'transfer_amount = ' . $this->decimal($pairedAmount);
                $hasFieldEdit = true;
            } elseif ($fromAccountsProvided && $fromAccounts) {
                $set[]        = 'transfer_amount = ' . $this->decimal(array_sum(array_column($fromAccounts, 'amount')));
                $hasFieldEdit = true;
            }

            if ($hasFieldEdit && !in_array($cur['status'], self::EDITABLE, true)) {
                return ['success' => false, 'message' => "Only a DRAFT FTLA can be edited (current status: {$cur['status']})."];
            }

            // A full-edit save (the form modal's "Submit" button) sends no status at all —
            // same convention as create(): default a DRAFT record forward to FOR_REVIEW so
            // editing-then-submitting actually advances it, instead of silently staying DRAFT.
            // A bare {status: 'X'} call (list page row actions / status modal) always states
            // its target explicitly, so this default never fires for those.
            $statusKey = array_key_exists('status', $body) && trim((string) $body['status']) !== ''
                ? strtoupper(trim((string) $body['status']))
                : ($hasFieldEdit && $cur['status'] === 'DRAFT' ? 'FOR_REVIEW' : null);

            $newStatus = null;
            if ($statusKey !== null) {
                $newStatus = $statusKey;
                $allowed   = self::NEXT[$cur['status']] ?? [];
                if (!in_array($newStatus, $allowed, true)) {
                    return ['success' => false, 'message' => "Cannot move a {$cur['status']} FTLA to {$newStatus}."];
                }
                $transitionKey = "{$cur['status']}->{$newStatus}";
                $remarks       = trim((string) $remarks);
                if (in_array($transitionKey, self::REMARKS_REQUIRED, true) && $remarks === '') {
                    return ['success' => false, 'message' => 'A reason is required for this action.'];
                }

                // The bank-validated copy of the FTLA must be uploaded (document_type VALIDATED_FTLA)
                // before it can be submitted to Accounting, and is re-checked before completing.
                if (in_array($newStatus, ['SUBMITTED_TO_ACCOUNTING', 'COMPLETED'], true)) {
                    $atts = $cur['attachments'] ?? [];
                    if (is_string($atts)) {
                        $atts = json_decode($atts, true) ?: [];
                    }
                    $hasValidated = false;
                    foreach ((array) $atts as $a) {
                        if (is_array($a) && ($a['document_type'] ?? '') === 'VALIDATED_FTLA') {
                            $hasValidated = true;
                            break;
                        }
                    }
                    if (!$hasValidated) {
                        return ['success' => false, 'message' => 'Upload the validated FTLA before ' . ($newStatus === 'COMPLETED' ? 'completing' : 'submitting to Accounting') . '.'];
                    }
                }

                // Submitting to Accounting IS the release — same moment a check prepared against
                // a FOR_TREASURY DV posts its own payment JEV and releases it (see
                // CheckProcessingService::saveCheck()). Must succeed before status flips below: a
                // failure here leaves the FTLA exactly where it was, nothing half-done.
                // Triggered by whichever statuses settings_status flags triggers_jev (default
                // APPROVED/COMPLETED); skipped when the FTLA already has its JEV so a second
                // trigger never posts a duplicate.
                $jevResult   = ['success' => true, 'jev_id' => null];
                $postsJev    = $this->statusTriggersJev($newStatus) && empty($cur['jev_id']);
                if ($postsJev) {
                    // A Settlement FTLA (Fund Sweeping — see BankManagementService::processFundSweep()),
                    // a Pool Movement, or any other Cross Access & Reversion type (CROSS_ACCESS/
                    // INTER_ACCOUNT/REVERSION — CrossAccessService / app/pages/cross-access-and-
                    // reversion-page.php's Cash Movements tab) moves money between two of THIS
                    // office's own bank accounts, not against any DV's Accounts Payable — none of
                    // them have dv_numbers at all by design, so submitPaymentJev()'s "no DV linked"
                    // check would otherwise block all of them from ever reaching Accounting.
                    // Skipped entirely rather than relaxed: there's nothing to settle or release here.
                    if (in_array($cur['transfer_type'] ?? '', self::NO_DV_TRANSFER_TYPES, true)) {
                        // No DV to settle, but the transfer still moves cash between two bank
                        // accounts' GL/SL, so it books its own JEV (Dr To account / Cr From account).
                        $jevResult = $this->submitSettlementJev($cur, $userId);
                        if (!$jevResult['success']) {
                            return $jevResult;
                        }
                    } else {
                        $jevResult = $this->submitPaymentJev($cur, $userId);
                        if (!$jevResult['success']) {
                            return $jevResult;
                        }
                    }
                    if ($jevResult['jev_id'] !== null) {
                        $set[] = 'jev_id = ' . (int) $jevResult['jev_id'];
                    }
                }

                $set[] = 'status = ' . $this->str($newStatus);
                if ($col = self::STATUS_TIMESTAMP_COLUMN[$newStatus] ?? null) {
                    $set[] = "{$col} = CURRENT_TIMESTAMP";
                }
            }

            if (!$set) {
                return ['success' => false, 'message' => 'Nothing to update.'];
            }

            $uid   = $userId > 0 ? (string) $userId : 'NULL';
            $set[] = "updated_by = {$uid}";
            $set[] = 'updated_at = CURRENT_TIMESTAMP';

            // Guards on the status read above so two concurrent actions can't both win.
            App\Execute(
                "UPDATE {$this->table} SET " . implode(', ', $set) . "
                 WHERE fund_transfer_id = {$ftId} AND status = " . $this->str($cur['status']),
                'DB'
            );
            $nowStatus = App\ExecuteScalar("SELECT status FROM {$this->table} WHERE fund_transfer_id = {$ftId}", 'DB');
            if ($newStatus !== null && $nowStatus !== $newStatus) {
                return ['success' => false, 'message' => 'This FTLA was changed by someone else. Please reload and try again.'];
            }

            if ($newStatus !== null) {
                GlobalService::logStatusChange(self::STATUS_LOG_FOR, $ftId, $newStatus, $userId, $remarks ?: null);
            }

            // Tell the user whether the Payment JEV actually got posted here,
            // rather than the generic status message alone — this transition
            // IS what triggers submitPaymentJev() above, with no separate
            // "Create JEV" step anywhere else in this module anymore. Also
            // cover its documented no-op case (jev_id null, success true —
            // every linked DV's own SETUP JEV never routed through Accounts
            // Payable, so there's genuinely nothing to post): silently
            // saying nothing there reads as "JEV creation stopped working"
            // when the FTLA still advances to SUBMITTED_TO_ACCOUNTING.
            $message = $newStatus ? "FTLA is now {$newStatus}." : "FTLA {$cur['ftla_number']} updated successfully.";
            if (!empty($postsJev)) {
                if (!empty($jevResult['jev_id'])) {
                    $jevNo = App\ExecuteScalar("SELECT jev_no FROM {$this->tableJev} WHERE jev_id = " . (int) $jevResult['jev_id'], 'DB');
                    $message .= $jevNo ? " JEV {$jevNo} sent to Accounting for review — it posts to the ledger once approved." : ' JEV sent to Accounting for review.';
                } elseif (($cur['transfer_type'] ?? '') === 'SETTLEMENT_TO_MAIN') {
                    $message .= ' Settlement to Main Depository — no JEV was needed.';
                } else {
                    $message .= ' No Payment JEV was created — none of the linked DV(s) had an amount routed through Accounts Payable to settle.';
                }
            }

            return [
                'success' => true,
                'message' => $message,
                'data'    => ['fund_transfer_id' => $ftId, 'ftla_number' => $cur['ftla_number'], 'status' => $nowStatus],
            ];
        } catch (\Exception $e) {
            App\LogError('FtlaService::update ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to update FTLA record.'];
        }
    }

    // ── attachments ──

    public function uploadAttachment(array $body, array $files, int $userId): array
    {
        $docType = trim((string) ($body['document_type'] ?? 'OTHER'));
        $ftId    = (int) ($body['fund_transfer_id'] ?? 0);
        $file    = $files['file'] ?? null;

        $result = $this->fileService()->uploadFileToStorage($file);
        if (!$result['success']) {
            return $result;
        }

        $entry = [
            'document_type' => $docType,
            'name'          => $result['document_name'],
            'link'          => $result['link'],
            'url'           => $result['preview_url'],
            'size'          => $result['size'],
            'uploaded_at'   => date('Y-m-d H:i:s'),
            'uploaded_by'   => $userId > 0 ? $userId : null,
        ];

        if ($ftId > 0) {
            try {
                App\Execute(
                    "UPDATE {$this->table}
                     SET attachments = COALESCE(attachments, '[]'::jsonb) || " . $this->str(json_encode([$entry])) . "::jsonb,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE fund_transfer_id = {$ftId}",
                    'DB'
                );
            } catch (\Exception $e) {
                App\LogError('FtlaService::uploadAttachment ' . $e->getMessage());

                return ['success' => false, 'message' => 'File was uploaded but could not be attached to the FTLA record.'];
            }
        }

        return ['success' => true, 'message' => 'Uploaded.', 'data' => $entry];
    }

    /**
     * STATUSES with each status's label and color overridden by its fims.settings_status row
     * (status_for = 'fund_transfers'; status_code = the status value, name = display label —
     * see "03 - alter/62 - settings_status_add_status_code_ftla_labels.sql"). Order and
     * transition rules stay in code. A status with no row (or an unreachable table / missing
     * column) keeps its built-in label and color, so the page works before the SQL is run.
     *
     * @return array<string, array{0:string,1:string}>
     */
    private function statusDefs(): array
    {
        if ($this->statusDefsCache !== null) {
            return $this->statusDefsCache;
        }
        $defs = self::STATUSES;
        try {
            $rows = App\ExecuteRows(
                "SELECT status_code, name, color FROM {$this->tableDvStatus}
                 WHERE status_for = " . $this->str(self::STATUS_LOG_FOR) . " AND status_code IS NOT NULL",
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $key = strtoupper((string) ($r['status_code'] ?? ''));
                if (!isset($defs[$key])) {
                    continue;
                }
                if (trim((string) ($r['name'] ?? '')) !== '') {
                    $defs[$key][0] = trim((string) $r['name']);
                }
                if (preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($r['color'] ?? ''))) {
                    $defs[$key][1] = $r['color'];
                }
            }
        } catch (\Throwable $e) {
            // fall back to the built-in labels/colors
        }

        return $this->statusDefsCache = $defs;
    }

    // ── workflow (no engine — see class doc comment) ──

    public function fetchWorkflowMeta(): array
    {
        $statuses = [];
        foreach ($this->statusDefs() as $value => [$name, $color]) {
            $statuses[] = [
                'value'            => $value,
                'name'             => $name,
                'color'            => $color,
                'is_editable'      => in_array($value, self::EDITABLE, true),
                'requires_remarks' => false,
                'confirm_message'  => "Move this FTLA to \"{$name}\"?",
            ];
        }

        return ['success' => true, 'data' => ['statuses' => $statuses]];
    }

    public function fetchWorkflowSteps(): array
    {
        $order = array_values(array_filter(array_keys($this->statusDefs()), fn ($s) => $s !== 'CANCELLED'));
        $steps = [];
        $statusActorOrderMap = [];

        foreach ($order as $i => $status) {
            $nextList = self::NEXT[$status] ?? [];
            if (!$nextList) {
                continue; // terminal status — nothing to offer
            }
            $stepOrder = $i + 1;
            $statusActorOrderMap[$status] = $stepOrder;

            $statuses = [];
            foreach ($nextList as $next) {
                [$name, $color]  = $this->statusDefs()[$next];
                $isReturn        = in_array("{$status}->{$next}", self::REMARKS_REQUIRED, true);
                $statuses[] = [
                    'value'            => $next,
                    'name'             => $isReturn ? "Return to {$name}" : "Move to {$name}",
                    'color'            => $color,
                    'confirm_message'  => ($isReturn ? "Return this FTLA to \"{$name}\"?" : "Move this FTLA to \"{$name}\"?"),
                    'requires_remarks' => $isReturn,
                ];
            }
            $steps[] = ['step_order' => $stepOrder, 'statuses' => $statuses];
        }

        return [
            'success' => true,
            'data'    => [
                'is_preparer'            => true, // no actor/role gating yet — see class doc comment
                'preparer_step_order'    => 1,
                'steps'                  => $steps,
                'status_actor_order_map' => $statusActorOrderMap,
            ],
        ];
    }

    /** No role-based signatory assignment exists yet for FTLA — the form's signatory fields stay blank by default. */
    public function getDefaultSignatories(): array
    {
        return ['success' => true, 'data' => []];
    }

    public function getTimeline(int $id): array
    {
        $row = App\ExecuteRow("SELECT * FROM {$this->table} WHERE fund_transfer_id = {$id}", 'DB');
        if (!$row) {
            return ['success' => false, 'message' => "FTLA #{$id} not found."];
        }

        $order      = array_keys($this->statusDefs());
        $currentIdx = array_search($row['status'], $order, true);
        $timestamps = ['DRAFT' => $row['created_at']];
        foreach (self::STATUS_TIMESTAMP_COLUMN as $status => $col) {
            $timestamps[$status] = $row[$col] ?? null;
        }

        $steps = [];
        foreach ($order as $i => $status) {
            if ($status === 'CANCELLED' && $row['status'] !== 'CANCELLED') {
                continue; // only show the cancelled row when it actually happened
            }
            [$name, $color] = $this->statusDefs()[$status];
            $steps[] = [
                'step_order'  => $i + 1,
                'step_label'  => $name,
                'step_status' => $i < $currentIdx ? 'done' : ($i === $currentIdx ? 'active' : 'pending'),
                'status_name' => $name,
                'status_color' => $color,
                'action_at'   => $timestamps[$status] ?? null,
            ];
        }

        return ['success' => true, 'data' => $steps];
    }

    public function getHistory(int $id): array
    {
        $rows = App\ExecuteRows(
            "SELECT l.status, l.remarks, l.changed_at,
                    TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS actor_name
             FROM fims.status_change_log l
             LEFT JOIN {$this->tableUsers} u ON u.user_id = l.changed_by
             WHERE l.status_for = " . $this->str(self::STATUS_LOG_FOR) . " AND l.record_id = " . $this->str((string) $id) . "
             ORDER BY l.changed_at ASC, l.status_change_log_id ASC",
            'DB'
        ) ?: [];

        $rows = array_map(function ($r) {
            [$name, $color] = $this->statusDefs()[$r['status']] ?? [$r['status'], 'secondary'];

            return $r + ['status_name' => $name, 'status_color' => $color, 'action_at' => $r['changed_at']];
        }, $rows);

        return ['success' => true, 'data' => $rows];
    }

    /** Compares the FTLA's attached DV numbers against fims.disbursement_vouchers. */
    public function getDvUtilization(int $id): array
    {
        $rec = App\ExecuteRow("SELECT fund_transfer_id, ftla_number, transfer_amount, dv_numbers FROM {$this->table} WHERE fund_transfer_id = {$id}", 'DB');
        if (!$rec) {
            return ['success' => false, 'message' => 'Record not found.'];
        }

        $numbers = array_values(array_filter(array_map('trim', explode("\n", (string) ($rec['dv_numbers'] ?? '')))));
        $documents  = [];
        $totalFound = 0.0;

        if ($numbers) {
            $inList = implode(',', array_map(fn ($n) => $this->str($n), $numbers));
            $rows   = App\ExecuteRows(
                "SELECT dv.dv_no, dv.claimant_name, dv.net_amount, st.name AS status_name, st.color AS status_color
                 FROM {$this->tableDv} dv
                 LEFT JOIN {$this->tableDvStatus} st ON st.id = dv.status_id
                 WHERE dv.dv_no IN ({$inList})",
                'DB'
            ) ?: [];

            $byNumber = [];
            foreach ($rows as $r) {
                $byNumber[$r['dv_no']] = $r;
            }
            foreach ($numbers as $num) {
                if (isset($byNumber[$num])) {
                    $r          = $byNumber[$num];
                    $amount     = (float) ($r['net_amount'] ?? 0);
                    $totalFound += $amount;
                    $documents[] = [
                        'dv_number'    => $num,
                        'payee_name'   => $r['claimant_name'],
                        'amount'       => $amount,
                        'status_name'  => $r['status_name'] ?? '—',
                        'status_color' => $r['status_color'] ?? 'secondary',
                        'found'        => true,
                    ];
                } else {
                    $documents[] = [
                        'dv_number' => $num, 'payee_name' => null, 'amount' => null,
                        'status_name' => 'Not Found', 'status_color' => 'secondary', 'found' => false,
                    ];
                }
            }
        }

        $transferAmount = (float) ($rec['transfer_amount'] ?? 0);

        return ['success' => true, 'data' => [
            'fund_transfer_id'  => $id,
            'ftla_number'       => $rec['ftla_number'],
            'transfer_amount'   => $transferAmount,
            'total_dv_amount'   => $totalFound,
            'variance'          => round($transferAmount - $totalFound, 2),
            'documents'         => $documents,
        ]];
    }

    // ── printing — delegates to FtlaPrintService via the shared PrintService (PrintService::DOCS['FTLA']) ──

    /**
     * The saved record as a FtlaPrintService payload: transfers[] from from_accounts
     * (empty → model() falls back to the single to-account fields), signatories from
     * the stored signatories/bank_officers jsonb, overridable by $overrides (the form's
     * "sig_overrides" — same field names as ftla-form.php's _getSigOverrides()).
     */
    private function _buildPrintPayload(int $id, array $overrides = []): array
    {
        $rec = $this->getRecord($id);
        if (!$rec['success']) {
            return $rec;
        }
        $row  = $rec['data'];
        $sigs = is_array($row['signatories']) ? $row['signatories'] : [];
        $bank = is_array($row['bank_officers']) ? $row['bank_officers'] : [];
        $ov   = is_array($overrides['sig_overrides'] ?? null) ? $overrides['sig_overrides'] : [];
        $pick = static fn (string $ovKey, string $sigKey, string $default = '') => trim((string) ($ov[$ovKey] ?? $sigs[$sigKey] ?? $default));

        // Paired mode (Treasury's ftlafundtransfer.php "pairs" shape): each from_accounts[i]
        // funds the to_accounts[i] at the same index, not the single to_bank_account_id —
        // FtlaPrintService::model() auto-picks its "pairs" layout from this shape.
        if (!empty($row['is_paired'])) {
            $transfers = [];
            foreach ($row['from_accounts'] as $i => $fa) {
                $ta          = $row['to_accounts'][$i] ?? [];
                $transfers[] = [
                    'from_account_number' => $fa['account_number'] ?? '',
                    'from_account_name'   => $fa['account_name'] ?? ($fa['bank_name'] ?? ''),
                    'to_account_number'   => $ta['account_number'] ?? '',
                    'to_account_name'     => $ta['account_name'] ?? ($ta['bank_name'] ?? ''),
                    'amount'              => $fa['amount'] ?? 0,
                ];
            }
        } else {
            $transfers = array_map(static fn (array $fa) => [
                'from_account_number' => $fa['account_number'] ?? '',
                'from_account_name'   => $fa['account_name'] ?? ($fa['bank_name'] ?? ''),
                'to_account_number'   => $row['to_account_number'] ?? '',
                'to_account_name'     => $row['to_account_name'] ?? '',
                'amount'              => $fa['amount'] ?? 0,
            ], $row['from_accounts'] ?? []);
        }

        $dvNumbers = array_values(array_filter(array_map('trim', explode("\n", (string) ($row['dv_numbers'] ?? '')))));

        return ['success' => true, 'data' => [
            'ftla_number'         => $row['ftla_number'],
            'transfer_type'       => $row['transfer_type'] ?? '',
            'date'                => $row['transfer_date'],
            'to_bank_name'        => $row['to_bank_name'] ?? '',
            'transfers'           => $transfers,
            // Legacy/scalar-only records (from_bank_account_id set, no from_accounts rows)
            // never reach $transfers above — fall back to the joined from_bank_account_id's
            // own name/number so the single-account layout isn't left blank.
            'from_account_name'   => $row['from_accounts'][0]['account_name'] ?? ($row['from_account_name'] ?? $row['from_bank_name'] ?? ''),
            'from_account_number' => $row['from_accounts'][0]['account_number'] ?? ($row['from_account_number'] ?? ''),
            'to_account_name'     => $row['to_account_name'] ?? '',
            'to_account_number'   => $row['to_account_number'] ?? '',
            'amount'              => $row['transfer_amount'] ?? 0,
            'purpose'             => $row['purpose'] ?? '',
            'sig_left_name'       => $pick('sig1_name', 'sig1_name', $row['reviewed_by_name'] ?? ''),
            'sig_left_title'      => $pick('sig1_title', 'sig1_title'),
            'sig_right_name'      => $pick('sig2_name', 'sig2_name', $row['approved_by_name'] ?? ''),
            'sig_right_title'     => $pick('sig2_title', 'sig2_title'),
            'dv_numbers'          => $dvNumbers,
            'fund_classification' => $sigs['fund_classification'] ?? '',
            'bank_sig_verified'   => $pick('bk_sig', 'sig_verified', $bank['sig_verified'] ?? ''),
            'bank_checked'        => $pick('bk_chk', 'checked', $bank['checked'] ?? ''),
            'bank_approved'       => $pick('bk_app', 'approved', $bank['approved'] ?? ''),
            'bank_posted'         => $pick('bk_pst', 'posted', $bank['posted'] ?? ''),
        ]];
    }

    public function printDocx(int $id, array $body = []): array
    {
        $payload = $this->_buildPrintPayload($id, $body);
        if (!$payload['success']) {
            return $payload;
        }

        return (new PrintService())->print('FTLA', $payload['data'], 'docx');
    }

    public function printPdf(int $id, array $body = []): array
    {
        $payload = $this->_buildPrintPayload($id, $body);
        if (!$payload['success']) {
            return $payload;
        }

        return (new PrintService())->print('FTLA', $payload['data'], 'pdf');
    }
}
