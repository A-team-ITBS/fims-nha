<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Administration Fee — pages app/pages/admin-fee-page.php (the billings) and app/pages/admin-fee-rates-page.php (the rates),
 * routes app/routes/admin_fee.php, tables "57 - fims_admin_fee.sql". Accounting SRS v4 §2.1.2.7 / §2.1.2.8.
 *
 *   Rates      fims.admin_fee_rates: a percent and a status. Only ONE rate is Active at a time — it is applied to each billing.
 *              Saving a rate as Active makes the others Inactive.
 *   Billings   fims.admin_fee_billings: one row per released project-billing DV — DRAFT → FOR_FMD → APPROVED / DISAPPROVED. The status is
 *              status_id → fims.settings_status (status_for 'admin_fee_billings', looked up by status_code — see sid()); the API returns the code as
 *              `status` and the display name as `status_name`. user_id = the Accounting user who added the row.
 *   FMD's RFA  an APPROVED billing gets the RFA FMD raises for its fee (admin_fee_billings.rfa_allocation_id, linkRfa()); the Admin Fee DV cites
 *              it once it is Approved and draws from its balance (validateDvLink(), spendsFromSql()).
 *   Payee      the Admin Fee DV pays the vendor named "NHA Corporate Fund".
 */
class AdminFeeService
{
    private string $tRates   = 'fims.admin_fee_rates';
    private string $tBill    = 'fims.admin_fee_billings';
    private string $tVendors = 'fims.vendors';
    private string $tDv      = 'fims.disbursement_vouchers';
    private string $tSt      = 'fims.settings_status';
    private string $tAlloc   = 'fims.budget_allocation';
    private string $tAllocPj = 'fims.budget_allocation_project';
    private string $tProgram = 'fims.program';
    private string $tProject = 'fims.project';
    private string $tRc      = 'fims.responsibility_code';
    private string $tFt      = 'fims.fund_transfers';

    // The Admin Fee DV's entry (CPA-approved 2026-12-02), built ONCE here (entryFor()) and saved as the DV's SETUP JEV in the billing's
    // fund book — the create preview, the DV view, Accounting's step, the print and the GL posting all read that saved entry:
    //   Dr the billing DV's project cost account (e.g. 1-04-03-020 Work-in-Process)        the fee
    //      Cr 2-01-01-010 Accounts Payable — the payee's SL (2-01-01-010-05 NHA Corporate Fund)  the fee
    // Releasing the DV (check / FTLA) then makes the normal payment JEV (Dr AP / Cr Cash). The Management Fees income (4-02-02-340)
    // is not on this DV — it belongs in the Corporate Fund's books on receipt (not built yet). The accounts and the payee are settings
    // (fims.app_settings, migration "03 - alter_table/71"), not hard-coded: SETTING_DEFAULTS are only the fallbacks.
    private const SETTING_DEFAULTS = [
        'admin_fee_debit_account'     => 'BILLING',        // 'BILLING' = the billing DV's own account, else a chart-of-accounts code
        'admin_fee_credit_account'    => '2-01-01-010',    // a GL code; the payee's SL under it is used when it has one
        'admin_fee_payee_vendor_code' => 'V-SB-005',       // fims.vendors.vendor_code of the NHA Corporate Fund
    ];
    public const PAYEE_NAME = 'NHA Corporate Fund';         // used only when the payee vendor is not on file
    // The schedule's "Less: Admin Expenses for the period" (the export dialog's field, its preview row and the .xlsx row). Hidden for now
    // (2026-12-14, user request; the source of the amount is still open — plan AFEE-SCHED-1210 Q5): the dialog hides the field, the
    // preview and the file leave the row out, and ADMIN FEE TO BE COLLECTED = the with-fund total. Set to true to bring all three back.
    public const SHOW_ADMIN_EXPENSES = false;

    private const STATUS_FOR    = 'admin_fee_billings';   // fims.settings_status.status_for of the row statuses (looked up by status_code)

    private const RC_ACCOUNTING = '012';
    private const RC_FMD        = '013';

    // ═══ Rates ════════════════════════════════════════════════════════════════════════════

    public function rates(): array
    {
        try {
            $rows = App\ExecuteRows("SELECT rate_id, rate, is_active FROM {$this->tRates} ORDER BY is_active DESC, rate_id DESC", 'DB') ?: [];

            return ['success' => true, 'data' => $rows, 'permissions' => $this->permissions()];
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::rates ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the rates.'];
        }
    }

    /** Add ($id = 0) or edit a rate. body: rate (percent), is_active. An Active rate makes every other rate Inactive. */
    public function saveRate(array $body, int $userId, int $id = 0): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can maintain the rates.')) {
            return $err;
        }
        $rate = $body['rate'] ?? null;
        if (!is_numeric($rate) || (float) $rate <= 0 || (float) $rate > 100) {
            return ['success' => false, 'message' => 'Validation failed.', 'errors' => ['Rate must be a percent greater than 0 and at most 100.']];
        }
        if ($id > 0 && !App\ExecuteScalar("SELECT 1 FROM {$this->tRates} WHERE rate_id = {$id}", 'DB')) {
            return ['success' => false, 'httpCode' => 404, 'message' => 'Rate not found.'];
        }
        $rate   = round((float) $rate, 4);
        $active = filter_var($body['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;
        $uid    = $this->userOrNull($userId);

        App\Execute('BEGIN', 'DB');
        try {
            if ($active) {   // one Active rate at a time (uq_admin_fee_rates_one_active): switch the others off first
                App\Execute("UPDATE {$this->tRates} SET is_active = FALSE, updated_by = {$uid}, updated_at = CURRENT_TIMESTAMP WHERE rate_id <> {$id} AND is_active", 'DB');
            }
            if ($id > 0) {
                App\Execute("UPDATE {$this->tRates} SET rate = {$rate}, is_active = " . ($active ? 'TRUE' : 'FALSE') . ", updated_by = {$uid}, updated_at = CURRENT_TIMESTAMP WHERE rate_id = {$id}", 'DB');
            } else {
                $id = (int) App\ExecuteScalar("INSERT INTO {$this->tRates} (rate, is_active, created_by, updated_by) VALUES ({$rate}, " . ($active ? 'TRUE' : 'FALSE') . ", {$uid}, {$uid}) RETURNING rate_id", 'DB');
            }
            App\Execute('COMMIT', 'DB');
        } catch (\Throwable $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('AdminFeeService::saveRate ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the rate.'];
        }

        return ['success' => true, 'message' => 'Rate saved.', 'data' => ['rate_id' => $id]];
    }

    /**
     * Delete a rate (Accounting). A rate already used by a billing can't be deleted (each billing keeps the rate it was computed with,
     * admin_fee_billings.rate_id) — set it Inactive instead.
     */
    public function deleteRate(int $id): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can delete rates.')) {
            return $err;
        }
        if (!App\ExecuteScalar("SELECT 1 FROM {$this->tRates} WHERE rate_id = {$id}", 'DB')) {
            return ['success' => false, 'httpCode' => 404, 'message' => 'Rate not found.'];
        }
        $used = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tBill} WHERE rate_id = {$id}", 'DB');
        if ($used > 0) {
            return ['success' => false, 'message' => "This rate is used by {$used} billing" . ($used === 1 ? '' : 's') . ' and cannot be deleted — set it Inactive instead.'];
        }
        App\Execute("DELETE FROM {$this->tRates} WHERE rate_id = {$id}", 'DB');

        return ['success' => true, 'message' => 'Rate deleted.'];
    }

    /** The Active rate (applied to each billing), or null when none is Active. */
    public function activeRate(): ?array
    {
        return App\ExecuteRow("SELECT rate_id, rate FROM {$this->tRates} WHERE is_active ORDER BY rate_id DESC LIMIT 1", 'DB') ?: null;
    }

    /** One admin fee setting (fims.app_settings), or its default. */
    public function setting(string $key): string
    {
        $v = App\ExecuteScalar("SELECT setting_value FROM fims.app_settings WHERE setting_key = {$this->str($key)}", 'DB');

        return trim((string) ($v ?: (self::SETTING_DEFAULTS[$key] ?? '')));
    }

    /**
     * The Admin Fee DV's payee: the vendor with code admin_fee_payee_vendor_code (V-SB-005 NHA Corporate Fund), else the one named
     * "NHA Corporate Fund", else just that name. sl_account_code = its AP sub-ledger (vendors.sl_code → chart of accounts).
     */
    public function payee(): array
    {
        $sel = "SELECT v.vendor_id, v.vendor_code, v.vendor_name, v.address, v.tin, gl.account_code AS gl_account_code, sl.account_code AS sl_account_code
                  FROM {$this->tVendors} v
                  LEFT JOIN fims.chart_of_accounts gl ON gl.account_id::text = v.coa_account_id::text
                  LEFT JOIN fims.chart_of_accounts sl ON sl.account_id::text = v.sl_code::text";
        $row = App\ExecuteRow("{$sel} WHERE v.vendor_code = {$this->str($this->setting('admin_fee_payee_vendor_code'))} LIMIT 1", 'DB')
            ?: App\ExecuteRow("{$sel} WHERE v.vendor_name ILIKE {$this->str(self::PAYEE_NAME)} ORDER BY v.vendor_id LIMIT 1", 'DB');

        return $row ?: ['vendor_id' => null, 'vendor_code' => null, 'vendor_name' => self::PAYEE_NAME, 'address' => null, 'tin' => null,
            'gl_account_code' => null, 'sl_account_code' => null];
    }

    /**
     * THE Admin Fee DV entry for billing $id (one source of truth): [account_code (the debit, also the DV's account), lines, book_id].
     * Dr admin_fee_debit_account ('BILLING' = the billing DV's account) / Cr admin_fee_credit_account, as the payee's SL under it when
     * the payee has one there. Book = the billing DV's own SETUP JEV book (its fund's book).
     * $amount = the DV's gross (null → the billing's fee); $deductions = the DV's deduction lines (prepareDeductions() shape): each is a
     * credit to its account (the row's, else its type's), and the payee's AP takes the rest (gross − deductions = net).
     */
    public function entryFor(int $id, ?float $amount = null, array $deductions = []): array
    {
        $r = App\ExecuteRow("SELECT b.fee_amount, dv.dv_no, dv.account_code AS billing_account,
                                    (SELECT j.book_id FROM fims.journal_entry_vouchers j WHERE j.dv_id = b.dv_id AND j.jev_type = 'SETUP'
                                      ORDER BY j.jev_id DESC LIMIT 1) AS book_id,
                                    (SELECT l.account_code FROM fims.journal_entry_vouchers j
                                       JOIN fims.journal_entry_voucher_lines l ON l.jev_id = j.jev_id
                                      WHERE j.dv_id = b.dv_id AND j.jev_type = 'SETUP' AND l.debit > 0
                                      ORDER BY j.jev_id DESC, l.debit DESC, l.line_number LIMIT 1) AS setup_debit_account
                               FROM {$this->tBill} b JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id WHERE b.admin_fee_id = {$id}", 'DB');
        if (!$r) {
            return ['account_code' => null, 'lines' => [], 'book_id' => null];
        }
        $fee    = round($amount !== null && $amount > 0 ? $amount : (float) $r['fee_amount'], 2);
        $credit = $this->setting('admin_fee_credit_account');
        $debit  = $this->setting('admin_fee_debit_account');
        if (strtoupper($debit) === 'BILLING') {
            // The billing DV's account. A DV saved before its RFA lines carried their account (PoDrService::allocationLinesSql(), fixed
            // 2026-12-04) may have the payable (e.g. 2-01-01-010) stored instead: then take the main debit of its posted SETUP JEV.
            $debit = trim((string) $r['billing_account']);
            if (($debit === '' || ($credit !== '' && str_starts_with($debit, $credit))) && !empty($r['setup_debit_account'])) {
                $debit = (string) $r['setup_debit_account'];
            }
        }
        $payee  = $this->payee();
        if (!empty($payee['sl_account_code']) && $credit !== '' && str_starts_with((string) $payee['sl_account_code'], $credit)) {
            $credit = (string) $payee['sl_account_code'];   // e.g. 2-01-01-010-05 Accounts Payable - NHA Corporate Fund
        }

        $lines = [['account_code' => $debit, 'debit' => $fee, 'credit' => 0.0, 'description' => "Administration fee on billing DV {$r['dv_no']}"]];
        $deducted = 0.0;
        foreach ($deductions as $d) {
            $amt = round((float) ($d['deduction_amount'] ?? 0), 2);
            if ($amt <= 0) {
                continue;
            }
            $code = trim((string) ($d['account_code'] ?? ''));
            $type = App\ExecuteRow('SELECT name, account_code FROM fims.deduction_types WHERE deduction_type_id = ' . (int) ($d['deduction_type_id'] ?? 0), 'DB');
            $code = $code !== '' ? $code : (string) ($type['account_code'] ?? '');
            $lines[]   = ['account_code' => $code, 'debit' => 0.0, 'credit' => $amt, 'description' => (string) ($type['name'] ?? 'Deduction')];
            $deducted += $amt;
        }
        $lines[] = ['account_code' => $credit, 'debit' => 0.0, 'credit' => round($fee - $deducted, 2),
                    'description' => ($payee['vendor_name'] ?: self::PAYEE_NAME) . ' — administration fee payable'];

        return [
            'account_code' => $debit,
            'book_id'      => $r['book_id'] ? (int) $r['book_id'] : null,
            'lines'        => $lines,
        ];
    }

    // ═══ Billings ═════════════════════════════════════════════════════════════════════════

    /** The main table: every billing row, newest first, with its DV, program / project and office; plus totals, the Active rate and permissions. */
    public function billings(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT b.*, bs.status_code AS status, bs.name AS status_name, dv.dv_no, dv.fiscal_yr, dv.claimant_name, dv.particulars, p.program_name, pj.project_name, rc.rc_name,
                        fdv.dv_no AS fee_dv_no, fst.name AS fee_dv_status, {$this->rfaSql()} AS rfa_number,
                        ft.fund_transfer_id AS memo_fund_transfer_id, ft.ftla_number AS memo_ftla_no, ft.status AS memo_ftla_status,
                        fa.allocation_id AS fee_rfa_id, {$this->rfaNoSql('fa')} AS fee_rfa_number, fas.name AS fee_rfa_status
                   FROM {$this->tBill} b
                   JOIN {$this->tSt} bs ON bs.id = b.status_id
                   JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                   LEFT JOIN {$this->tDv} fdv ON fdv.dv_id = b.disbursement_voucher_id
                   LEFT JOIN {$this->tSt} fst ON fst.id = fdv.status_id
                   LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'   -- its live FTLA Request Memo
                   LEFT JOIN {$this->tAlloc} fa ON fa.allocation_id = b.rfa_allocation_id AND fa.deleted_at IS NULL     -- the RFA FMD raised for the fee (linkRfa())
                   LEFT JOIN {$this->tSt} fas ON fas.id = fa.status_id
                   LEFT JOIN {$this->tProgram} p ON p.program_code = b.program_code
                   LEFT JOIN {$this->tProject} pj ON pj.project_code = b.project_code
                   LEFT JOIN {$this->tRc} rc ON rc.rc_id = b.rc_id
                  ORDER BY b.admin_fee_id DESC", 'DB') ?: [];

            return ['success' => true, 'data' => $rows, 'totals' => [
                'gross_amount' => round(array_sum(array_column($rows, 'gross_amount')), 2),
                'fee_amount'   => round(array_sum(array_column($rows, 'fee_amount')), 2),
            ], 'rate' => $this->activeRate(), 'permissions' => $this->permissions(),
                'payee' => $this->payee()['vendor_name']];   // FMD's "Create RFA" fills it in as the RFA's Payee
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::billings ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the billings.'];
        }
    }

    /**
     * The "Select Billing DVs" modal: released DVs that pay an RFA project block, ticked as a "Project billing voucher" (is_billing), and are not in the table yet.
     * Filters: search (DV no. / payee), program_code, released_from, released_to.
     */
    public function availableDvs(array $f): array
    {
        try {
            $rows = $this->billingDvs($f);
            $rate = $this->activeRate();
            foreach ($rows as &$r) {
                $r['fee_preview'] = $rate ? round((float) $r['gross_amount'] * (float) $rate['rate'] / 100, 2) : null;
            }
            unset($r);

            return ['success' => true, 'data' => $rows, 'rate' => $rate,
                'programs' => App\ExecuteRows("SELECT program_code, program_name FROM {$this->tProgram} ORDER BY program_code", 'DB') ?: []];
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::availableDvs ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the billing DVs.'];
        }
    }

    /** Add the picked DVs as DRAFT rows; the fee is computed at once: gross x the Active rate, split trust / subsidy by the RFA lines' type of fund. */
    public function addBillings(array $body, int $userId): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can add billings.')) {
            return $err;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($body['dv_ids'] ?? [])), fn ($v) => $v > 0)));
        if (!$ids) {
            return ['success' => false, 'message' => 'Pick at least one billing DV.'];
        }
        $rate = $this->activeRate();
        if (!$rate) {
            return ['success' => false, 'message' => 'There is no Active admin fee rate — set one on the Admin Fee Rates page.'];
        }
        $found = [];
        foreach ($this->billingDvs(['dv_ids' => $ids]) as $r) {
            $found[(int) $r['dv_id']] = $r;
        }
        $missing = array_diff($ids, array_keys($found));
        if ($missing) {
            return ['success' => false, 'message' => count($missing) . ' of the picked DVs are no longer available (not released, not a project billing, or already added). Reload the list.'];
        }
        $uid = $this->userOrNull($userId);
        App\Execute('BEGIN', 'DB');
        try {
            foreach ($found as $r) {
                $fee   = round((float) $r['gross_amount'] * (float) $rate['rate'] / 100, 2);
                $trust = round($fee * (float) $r['trust_share'], 2);
                App\Execute(
                    "INSERT INTO {$this->tBill} (dv_id, program_code, sub_program_code, project_code, rc_id, released_at, gross_amount,
                            rate_id, rate, fee_amount, trust_fee, subsidy_fee, status_id, user_id)
                     VALUES ({$r['dv_id']}, {$this->strOrNull($r['program_code'])}, {$this->strOrNull($r['sub_program_code'])}, {$this->strOrNull($r['project_code'])},
                            {$this->strOrNull($r['rc_id'])}, {$this->strOrNull($r['released_at'])}, " . (float) $r['gross_amount'] . ",
                            " . (int) $rate['rate_id'] . ', ' . (float) $rate['rate'] . ", {$fee}, {$trust}, " . round($fee - $trust, 2) . ", {$this->sid('DRAFT')}, {$uid})",
                    'DB'
                );
            }
            App\Execute('COMMIT', 'DB');
        } catch (\Throwable $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('AdminFeeService::addBillings ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to add the billings — one may have just been added by someone else. Reload the list.'];
        }
        $n = count($found);

        return ['success' => true, 'message' => "{$n} billing" . ($n === 1 ? '' : 's') . ' added as draft.'];
    }

    /** Accounting: every DRAFT row goes to FMD for approval (FOR_FMD). */
    public function submitToFmd(int $userId): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can submit billings to FMD.')) {
            return $err;
        }
        $uid = $this->userOrNull($userId);
        $n = (int) App\Execute(
            "UPDATE {$this->tBill} SET status_id = {$this->sid('FOR_FMD')}, fmd_decision = NULL, fmd_remarks = NULL, fmd_decided_by = NULL, fmd_decided_at = NULL,
                    submitted_by = {$uid}, submitted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
              WHERE status_id = {$this->sid('DRAFT')}", 'DB');
        if ($n === 0) {
            return ['success' => false, 'message' => 'There are no draft billings to submit.'];
        }

        return ['success' => true, 'message' => "{$n} billing" . ($n === 1 ? '' : 's') . ' submitted to FMD for approval.', 'data' => ['count' => $n]];
    }

    /**
     * FMD: decide one FOR_FMD row — decision APPROVED, DISAPPROVED (remarks required) or '' to undo. The decision is pending until
     * FMD's "Submit all" (submitToAccounting) turns it into the row's status.
     */
    public function fmdDecide(int $id, array $body, int $userId): array
    {
        if ($err = $this->authorize([self::RC_FMD], 'Only FMD staff can approve or disapprove billings.')) {
            return $err;
        }
        $decision = strtoupper(trim((string) ($body['decision'] ?? '')));
        $remarks  = trim((string) ($body['remarks'] ?? ''));
        if (!in_array($decision, ['APPROVED', 'DISAPPROVED', ''], true)) {
            return ['success' => false, 'message' => 'Decision must be APPROVED or DISAPPROVED.'];
        }
        if ($decision === 'DISAPPROVED' && $remarks === '') {
            return ['success' => false, 'message' => 'Say why the billing is disapproved.'];
        }
        $st = App\ExecuteScalar("SELECT {$this->codeOf()} FROM {$this->tBill} b WHERE b.admin_fee_id = {$id}", 'DB');
        if (!$st) {
            return ['success' => false, 'httpCode' => 404, 'message' => 'Billing not found.'];
        }
        if ($st !== 'FOR_FMD') {
            return ['success' => false, 'message' => 'Only a billing waiting for FMD approval can be decided.'];
        }
        $set = $decision === ''
            ? 'fmd_decision = NULL, fmd_remarks = NULL, fmd_decided_by = NULL, fmd_decided_at = NULL'
            : "fmd_decision = {$this->str($decision)}, fmd_remarks = {$this->strOrNull($remarks)}, fmd_decided_by = {$this->userOrNull($userId)}, fmd_decided_at = CURRENT_TIMESTAMP";
        App\Execute("UPDATE {$this->tBill} SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE admin_fee_id = {$id} AND status_id = {$this->sid('FOR_FMD')}", 'DB');

        return ['success' => true, 'message' => match ($decision) { 'APPROVED' => 'Marked approved.', 'DISAPPROVED' => 'Marked disapproved.', default => 'Decision cleared.' }];
    }

    /** FMD: once every FOR_FMD row is decided, send them all back to Accounting — each becomes APPROVED or DISAPPROVED. */
    public function submitToAccounting(int $userId): array
    {
        if ($err = $this->authorize([self::RC_FMD], 'Only FMD staff can submit the decisions to Accounting.')) {
            return $err;
        }
        $c = App\ExecuteRow("SELECT COUNT(*) AS total, COUNT(fmd_decision) AS decided, COUNT(*) FILTER (WHERE fmd_decision = 'APPROVED') AS approved
                               FROM {$this->tBill} WHERE status_id = {$this->sid('FOR_FMD')}", 'DB');
        if ((int) $c['total'] === 0) {
            return ['success' => false, 'message' => 'There are no billings waiting for FMD approval.'];
        }
        $left = (int) $c['total'] - (int) $c['decided'];
        if ($left > 0) {
            return ['success' => false, 'message' => "{$left} billing" . ($left === 1 ? ' is' : 's are') . ' not approved or disapproved yet — decide every row first.'];
        }
        $uid = $this->userOrNull($userId);
        $n = (int) App\Execute("UPDATE {$this->tBill} SET status_id = (SELECT id FROM {$this->tSt} WHERE status_for = '" . self::STATUS_FOR . "' AND status_code = fmd_decision), returned_by = {$uid}, returned_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                                 WHERE status_id = {$this->sid('FOR_FMD')} AND fmd_decision IS NOT NULL", 'DB');
        $ok = (int) $c['approved'];

        return ['success' => true, 'message' => "{$n} billing" . ($n === 1 ? '' : 's') . " sent back to Accounting ({$ok} approved, " . ($n - $ok) . ' disapproved).'];
    }

    // ═══ The Admin Fee DV ═════════════════════════════════════════════════════════════════
    // One Admin Fee DV per APPROVED billing, on the RFA FMD raised for the fee (admin_fee_billings.rfa_allocation_id — "Create RFA" on the Admin Fee
    // page → RFA/LAA Memo Request page → linkRfa()), once that RFA is Approved. Links:
    //   admin_fee_billings.rfa_allocation_id       FMD's RFA for the fee (migration 02 - alter_table/109); a deleted RFA counts as none
    //   disbursement_vouchers.admin_fee_id         the billing this DV collects the fee of — kept on a cancelled DV (history)
    //   admin_fee_billings.disbursement_voucher_id the billing's live Admin Fee DV — cleared when that DV is cancelled / deleted
    // The Admin Fee DV draws from FMD's RFA like any DV (balance check, counted in its paid amount, it becomes the RFA's dv_id) — see spendsFromSql().
    // LEGACY: an Admin Fee DV made before FMD's RFA existed cites the billing DV's RFA and does not use its balance; such a billing (no
    // rfa_allocation_id, already in a DV) keeps that rule when its DV is edited.

    /**
     * SQL condition for DisbursementVoucherService / BudgetAllocationService's RFA balance sums: DV alias $dv counts against the RFA whose id is
     * the SQL expression $rfaExpr. Every DV does, except an Admin Fee DV citing an RFA that is not its billing's FMD RFA (a legacy Admin Fee DV on
     * the billing DV's RFA, which never used that RFA's balance).
     */
    public static function spendsFromSql(string $dv, string $rfaExpr): string
    {
        return "({$dv}.admin_fee_id IS NULL OR {$rfaExpr} = (SELECT afb.rfa_allocation_id FROM fims.admin_fee_billings afb WHERE afb.admin_fee_id = {$dv}.admin_fee_id))";
    }

    /** DisbursementVoucherService::checkAmountAgainstRfas(): true when billing $id has an FMD RFA, so its Admin Fee DV is checked against that RFA's balance. */
    public function usesFeeRfa(int $id): bool
    {
        return $id > 0 && (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tBill} b JOIN {$this->tAlloc} a ON a.allocation_id = b.rfa_allocation_id AND a.deleted_at IS NULL
                                                   WHERE b.admin_fee_id = {$id}", 'DB') > 0;
    }

    /** SQL: the printed number of the RFA alias $a (its allocation number, else its request reference, else "#id"). */
    private function rfaNoSql(string $a): string
    {
        return "COALESCE(NULLIF(TRIM({$a}.allocation_number), ''), NULLIF(TRIM({$a}.request_referrence_no), ''), '#' || {$a}.allocation_id)";
    }

    /** Billing $id's live FMD RFA: [allocation_id, rfa_number, status_name], or null when it has none (or it was deleted). */
    private function feeRfa(int $id): ?array
    {
        $r = App\ExecuteRow("SELECT a.allocation_id, {$this->rfaNoSql('a')} AS rfa_number, st.name AS status_name
                               FROM {$this->tBill} b
                               JOIN {$this->tAlloc} a ON a.allocation_id = b.rfa_allocation_id AND a.deleted_at IS NULL
                               LEFT JOIN {$this->tSt} st ON st.id = a.status_id
                              WHERE b.admin_fee_id = {$id}", 'DB');

        return $r ? ['allocation_id' => (int) $r['allocation_id'], 'rfa_number' => (string) $r['rfa_number'], 'status_name' => (string) ($r['status_name'] ?? '')] : null;
    }

    /**
     * FMD: billing $id's fee is requested by the RFA body.allocation_id, just created on the RFA/LAA Memo Request page (memo-req-page.php
     * mrq_onMemoSaved(), arriving with ?afee=<id> from the Admin Fee page's "Create RFA"). The billing must be APPROVED, with no live Admin Fee DV,
     * no live FTLA Request Memo and no live FMD RFA yet; the allocation must be a live RFA not linked to another billing.
     */
    public function linkRfa(int $id, array $body): array
    {
        if ($err = $this->authorize([self::RC_FMD], 'Only FMD staff can raise the RFA of an admin fee.')) {
            return $err;
        }
        $allocId = (int) ($body['allocation_id'] ?? 0);
        if ($id <= 0 || $allocId <= 0) {
            return ['success' => false, 'message' => 'Say which billing and which RFA to link.'];
        }
        try {
            $r = App\ExecuteRow("SELECT b.admin_fee_id, {$this->codeOf()} AS status, b.disbursement_voucher_id, dv.dv_no, ft.ftla_number AS memo_ftla_no
                                   FROM {$this->tBill} b JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                                   LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'
                                  WHERE b.admin_fee_id = {$id}", 'DB');
            if (!$r) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'The billing no longer exists — reload the Administration Fee page.'];
            }
            if ($r['status'] !== 'APPROVED') {
                return ['success' => false, 'message' => "Billing DV {$r['dv_no']} is not approved by FMD, so it cannot have an RFA yet."];
            }
            if ($r['disbursement_voucher_id']) {
                return ['success' => false, 'message' => "Billing DV {$r['dv_no']} already has its Admin Fee DV."];
            }
            if ($r['memo_ftla_no']) {
                return ['success' => false, 'message' => "Billing DV {$r['dv_no']}'s fee is already requested by FTLA Request Memo {$r['memo_ftla_no']}."];
            }
            if ($have = $this->feeRfa($id)) {
                return ['success' => false, 'message' => "Billing DV {$r['dv_no']} already has RFA {$have['rfa_number']}."];
            }
            $a = App\ExecuteRow("SELECT a.allocation_id, UPPER(COALESCE(a.allocation_type, '')) AS type, {$this->rfaNoSql('a')} AS rfa_number,
                                        (SELECT x.dv_no FROM {$this->tBill} o JOIN {$this->tDv} x ON x.dv_id = o.dv_id WHERE o.rfa_allocation_id = a.allocation_id AND o.admin_fee_id <> {$id} LIMIT 1) AS other_dv_no
                                   FROM {$this->tAlloc} a WHERE a.allocation_id = {$allocId} AND a.deleted_at IS NULL", 'DB');
            if (!$a || $a['type'] !== 'RFA') {
                return ['success' => false, 'message' => 'That request is not an RFA (or it was deleted).'];
            }
            if ($a['other_dv_no']) {
                return ['success' => false, 'message' => "RFA {$a['rfa_number']} already pays the admin fee of billing DV {$a['other_dv_no']}."];
            }
            App\Execute("UPDATE {$this->tBill} SET rfa_allocation_id = {$allocId}, updated_at = CURRENT_TIMESTAMP WHERE admin_fee_id = {$id}", 'DB');

            return ['success' => true, 'message' => "RFA {$a['rfa_number']} is linked to billing DV {$r['dv_no']}.", 'data' => ['admin_fee_id' => $id, 'allocation_id' => $allocId]];
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::linkRfa ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to link the RFA to the billing.'];
        }
    }

    /**
     * FMD's "Create RFA" (admin-fee-page.php af_createRfa): what the new RFA should draw from. The fee is paid from the project's fund, so the RFA
     * opens with ONE block on the billing's own parent CBA — the CBA the billing DV's RFA(s) drew from (budget_allocation_project.parent_allocation_id)
     * — and the fee spread over that CBA's budget lines in the same proportion as the billing's RFA requested them (e.g. 60 / 40 → ₱1,800 / ₱1,200
     * of ₱3,000), the remainder of the rounding on the largest line — but ONLY when the logged-in user's office can see that CBA (the same office
     * scope as the form's CBA list, GET /budget_allocation/all: GlobalService::resolveBudgetReqRcFilter() → requesting_rc_id in the user's office
     * and the offices under it; a superadmin / a user without an office sees every CBA). The user's decision (2026-12-21): the form follows the
     * login, it is never widened. When the CBA belongs to another office, or the billing's RFA(s) drew from no CBA or from several, parent_cba_id
     * is null and `note` says why and how much to request: the form then opens without a block and the user picks one of their office's CBAs.
     * @return array{success: bool, data?: array{parent_cba_id: ?int, parent_cba_number: ?string, lines: list<array{budget_line_item_id: int, amount: float}>, note: string}}
     */
    public function rfaSeed(int $id): array
    {
        if ($err = $this->authorize([self::RC_FMD], 'Only FMD staff can raise the RFA of an admin fee.')) {
            return $err;
        }
        try {
            $b = App\ExecuteRow("SELECT b.admin_fee_id, b.fee_amount, dv.dv_no FROM {$this->tBill} b JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id WHERE b.admin_fee_id = {$id}", 'DB');
            if (!$b) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'The billing no longer exists — reload the Administration Fee page.'];
            }
            $blocks = App\ExecuteRows("SELECT p.parent_allocation_id, p.line_transaction
                                         FROM {$this->tBill} b
                                         JOIN {$this->tDv} d ON d.dv_id = b.dv_id
                                         JOIN {$this->tAllocPj} p ON p.allocation_id = ANY(d.rfa_allocation_ids) AND p.deleted_at IS NULL
                                        WHERE b.admin_fee_id = {$id}", 'DB') ?: [];
            $parents = array_values(array_unique(array_filter(array_map(fn ($r) => (int) ($r['parent_allocation_id'] ?? 0), $blocks))));
            $feeText = '₱' . number_format((float) $b['fee_amount'], 2);
            $pick = " Pick one of your office's approved CBAs (+ Add New CBA) and request {$feeText}.";
            $none = fn (string $note) => ['success' => true, 'data' => ['parent_cba_id' => null, 'parent_cba_number' => null, 'lines' => [],
                'fee_amount' => round((float) $b['fee_amount'], 2), 'note' => $note]];
            if (count($parents) !== 1) {
                return $none(($parents
                    ? "Billing DV {$b['dv_no']}'s RFA draws from " . count($parents) . ' CBAs.'
                    : "Billing DV {$b['dv_no']}'s RFA draws from no CBA.") . $pick);
            }
            $cba = App\ExecuteRow("SELECT a.allocation_id, {$this->rfaNoSql('a')} AS number, a.requesting_rc_id FROM {$this->tAlloc} a
                                    WHERE a.allocation_id = {$parents[0]} AND a.deleted_at IS NULL AND UPPER(COALESCE(a.allocation_type, '')) = 'CBA'", 'DB');
            if (!$cba) {
                return $none("Billing DV {$b['dv_no']}'s CBA no longer exists." . $pick);
            }
            // the form's CBA list is office-scoped (GET /budget_allocation/all) — preset the CBA only when this user can see it there
            $rcFilter = GlobalService::resolveBudgetReqRcFilter(GlobalService::getUserRcScope(), []);
            if ($rcFilter !== '' && !in_array(trim((string) ($cba['requesting_rc_id'] ?? '')), GlobalService::getRcIdsInScope($rcFilter) ?: [$rcFilter], true)) {
                return $none("Billing DV {$b['dv_no']}'s CBA ({$cba['number']}) belongs to another office, so you can't charge the fee to it." . $pick);
            }
            // weights: what the billing's RFA requested on each of that CBA's budget lines
            $weights = [];
            foreach ($blocks as $blk) {
                if ((int) ($blk['parent_allocation_id'] ?? 0) !== $parents[0]) {
                    continue;
                }
                $lines = json_decode((string) $blk['line_transaction'], true) ?: [];
                foreach (array_is_list($lines) ? $lines : [$lines] as $l) {
                    $li = (int) ($l['budget_line_item_id'] ?? 0);
                    $amt = (float) ($l['requested_amount'] ?? $l['allocated_amount'] ?? 0);
                    if ($li > 0 && $amt > 0) {
                        $weights[$li] = ($weights[$li] ?? 0) + $amt;
                    }
                }
            }
            $fee = round((float) $b['fee_amount'], 2);
            $total = array_sum($weights);
            $out = [];
            if ($total > 0 && $fee > 0) {
                foreach ($weights as $li => $w) {
                    $out[$li] = floor($fee * $w / $total * 100) / 100;
                }
                arsort($weights);
                $big = array_key_first($weights);
                $out[$big] = round($out[$big] + $fee - array_sum($out), 2);   // the rounding remainder on the largest line
            }

            return ['success' => true, 'data' => [
                'parent_cba_id'     => (int) $cba['allocation_id'],
                'parent_cba_number' => (string) $cba['number'],
                'lines'             => array_map(fn ($li) => ['budget_line_item_id' => $li, 'amount' => round($out[$li], 2)], array_keys($out)),
                'fee_amount'        => $fee,
                'note'              => '',
            ]];
        } catch (\Throwable $e) {
            App\LogError("AdminFeeService::rfaSeed({$id}) " . $e->getMessage());

            return ['success' => false, 'message' => "Could not read the billing's CBA."];
        }
    }

    /**
     * BudgetAllocationService::process(), after the final approval is committed: when RFA $allocationId is FMD's RFA for an admin fee
     * (admin_fee_billings.rfa_allocation_id) and that billing is still waiting for its Admin Fee DV (APPROVED, no live DV, no live FTLA memo),
     * tell Accounting (every active user of RC_ACCOUNTING — the office that creates the DV, see authorize()) that the DV can be made now.
     * The approver is left out; event_key makes a repeat harmless. Never throws and never blocks the approval. Returns how many were notified.
     */
    public function notifyRfaApproved(int $allocationId, ?int $senderId = null): int
    {
        try {
            if ($allocationId <= 0) {
                return 0;
            }
            $r = App\ExecuteRow("SELECT b.admin_fee_id, b.fee_amount, dv.dv_no, {$this->rfaNoSql('a')} AS rfa_number
                                   FROM {$this->tBill} b
                                   JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                                   JOIN {$this->tAlloc} a ON a.allocation_id = b.rfa_allocation_id AND a.deleted_at IS NULL
                                   LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'
                                  WHERE b.rfa_allocation_id = {$allocationId} AND b.status_id = {$this->sid('APPROVED')}
                                    AND b.disbursement_voucher_id IS NULL AND ft.fund_transfer_id IS NULL", 'DB');
            if (!$r) {
                return 0;   // not an admin fee RFA, or its billing is already being collected
            }
            try {
                $link = (string) App\GetUrl('AdminFeePage');
            } catch (\Throwable $e) {
                $link = 'AdminFeePage';
            }
            $link = '/' . ltrim($link, '/');
            $fee  = number_format((float) $r['fee_amount'], 2);

            return NotificationService::toRc(self::RC_ACCOUNTING, "Admin fee RFA approved: {$r['rfa_number']}",
                "FMD's RFA {$r['rfa_number']} for the admin fee of billing DV {$r['dv_no']} (₱{$fee}) is Approved. "
                . 'Open Administration Fees → Collect Admin Fee to create the Admin Fee DV.',
                $link, [
                    'sender_id' => $senderId && $senderId > 0 ? $senderId : null,
                    'event_key' => "afee_rfa_approved:{$allocationId}",
                ]);
        } catch (\Throwable $e) {
            App\LogError("AdminFeeService::notifyRfaApproved({$allocationId}) " . $e->getMessage());

            return 0;
        }
    }

    /** SQL: the RFA ids of the billing row (alias b) — the RFAs its billing DV draws from (rfa_allocation_ids). */
    private function rfaIdsSql(string $alias = 'b'): string
    {
        return "(SELECT x.rfa_allocation_ids FROM {$this->tDv} x WHERE x.dv_id = {$alias}.dv_id)";
    }

    /** SQL: the RFA number(s) of the billing row (alias b), e.g. "2642-87-29". */
    private function rfaSql(string $alias = 'b'): string
    {
        return "(SELECT string_agg(a.allocation_number, ', ' ORDER BY a.allocation_id) FROM {$this->tDv} x
                   JOIN {$this->tAlloc} a ON a.allocation_id = ANY(x.rfa_allocation_ids) WHERE x.dv_id = {$alias}.dv_id)";
    }

    /** The billing's RFA ids (sorted). */
    private function billingRfaIds(int $id): array
    {
        $ids = array_map('intval', array_column(App\ExecuteRows("SELECT unnest({$this->rfaIdsSql()}) AS id FROM {$this->tBill} b WHERE b.admin_fee_id = {$id}", 'DB') ?: [], 'id'));
        sort($ids);

        return $ids;
    }

    /** The Voucher form's fill for the Admin Fee DV of one APPROVED billing: payee, particulars, amount, the entry and FMD's RFA for the fee. */
    public function dvData(int $id): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can create the Admin Fee DV.')) {
            return $err;
        }
        if ($err = $this->validateDvLink($id)) {
            return ['success' => false, 'message' => $err];
        }
        $r = App\ExecuteRow("SELECT b.*, dv.dv_no, {$this->rfaSql()} AS rfa_number FROM {$this->tBill} b JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                              WHERE b.admin_fee_id = {$id}", 'DB');
        $feeRfa = $this->feeRfa($id);   // validateDvLink() made sure it exists and is Approved
        $r['fee_rfa_number'] = $feeRfa['rfa_number'] ?? null;
        $fee   = round((float) $r['fee_amount'], 2);
        $trust = round((float) $r['trust_fee'], 2);
        $sub   = round($fee - $trust, 2);
        $rate  = rtrim(rtrim(number_format((float) $r['rate'], 4), '0'), '.') . '%';
        $entry = $this->entryFor($id);   // THE entry (Dr the billing's account / Cr AP – the payee's SL) + the billing's book
        $payee = $this->payee();

        return ['success' => true, 'data' => [
            'admin_fee_id'       => (int) $r['admin_fee_id'],
            'rfa_allocation_ids' => $feeRfa ? [$feeRfa['allocation_id']] : $this->billingRfaIds($id),
            'vendor_id'          => $payee['vendor_id'] ? (int) $payee['vendor_id'] : null,   // NHA Corporate Fund (V-SB-005), with its address / TIN
            'claimant_name'      => $payee['vendor_name'],
            'claimant_address'   => $payee['address'],
            'employee_no_tin'    => $payee['tin'],
            'particulars'        => "Administration fee ({$rate}) on project billing DV {$r['dv_no']}"
                . ($r['rfa_number'] ? ", RFA No. {$r['rfa_number']}" : '') . ', billing amount ₱' . number_format((float) $r['gross_amount'], 2) . '.',
            'account_code'       => $entry['account_code'],   // section B's one account line (the fee, on FMD's RFA — locked)
            'gross_amount'       => $fee,
            'lines'              => $entry['lines'],
            'book_id'            => $entry['book_id'],
            'deductions'         => [],                       // none: the fee is paid in full
        ] + $this->dvCard($r, $fee, $trust, $sub)];
    }

    /**
     * What the Voucher form shows for an Admin Fee DV (the billing row $r: dv_no, rfa_number = the billing DV's RFA, fee_rfa_number = FMD's RFA
     * for the fee). With FMD's RFA the DV is locked to it (rfa_locked) and draws from its balance; without it (a legacy DV) the billing DV's RFA.
     */
    private function dvCard(array $r, float $fee, float $trust, float $sub): array
    {
        if (!empty($r['fee_rfa_number'])) {
            $rfa = "RFA No. {$r['fee_rfa_number']}";

            return [
                'option_label'   => 'Administration Fee — NHA Corporate Fund',
                'card_type'      => "Administration Fee — billing DV {$r['dv_no']} (FMD's {$rfa})",
                'card_detail'    => 'Trust part ₱' . number_format($trust, 2) . ' · Subsidy part ₱' . number_format($sub, 2) . ' · Total ₱' . number_format($fee, 2),
                'card_ref'       => "From the Administration Fee page — on the {$rfa} FMD raised for this fee; the fee uses its balance",
                'rfa_note'       => "(FMD's RFA for this admin fee — locked; the DV draws from its balance)",
                'rfa_number'     => $r['fee_rfa_number'],
                'billing_dv_no'  => $r['dv_no'],
                'rfa_locked'     => true,
            ];
        }
        $rfa = $r['rfa_number'] ? "RFA No. {$r['rfa_number']}" : 'no RFA found';

        return [
            'option_label'  => 'Administration Fee — NHA Corporate Fund',
            'card_type'     => "Administration Fee — billing DV {$r['dv_no']} ({$rfa})",
            'card_detail'   => 'Trust part ₱' . number_format($trust, 2) . ' · Subsidy part ₱' . number_format($sub, 2) . ' · Total ₱' . number_format($fee, 2),
            'card_ref'      => "From the Administration Fee page — on the billing's {$rfa}; the fee does not use the RFA's balance",
            'rfa_note'      => "(billing DV {$r['dv_no']}'s RFA is selected — change it if needed; the fee does not use its balance)",
            'rfa_number'    => $r['rfa_number'] ?: null,
            'billing_dv_no' => $r['dv_no'],
        ];
    }

    /**
     * DisbursementVoucherService::create()/update(): error text, or null when DV $dvId may collect the fee of billing $id (APPROVED, not in
     * another live DV, not in a live FTLA memo) — on the RFA FMD raised for the fee, once that RFA is Approved: $rfaIds (the DV's RFAs, null =
     * not checked, as dvData() does) must be exactly that RFA. LEGACY: the billing's own Admin Fee DV made before FMD's RFA existed ($dvId is
     * already its DV, no FMD RFA) keeps the old rule — any RFA, picked for the user from the billing DV.
     * $gross may differ from the fee: saving updates the fee (syncDvLink()); the RFA's balance is checked by DisbursementVoucherService.
     */
    public function validateDvLink(int $id, int $dvId = 0, ?float $gross = null, ?array $rfaIds = null): ?string
    {
        if ($id <= 0) {
            return 'Pick one approved billing for the Admin Fee DV.';
        }
        $r = App\ExecuteRow("SELECT b.admin_fee_id, {$this->codeOf()} AS status, b.fee_amount, b.disbursement_voucher_id, d.dv_no, {$this->rfaSql()} AS rfa_number,
                                    ft.ftla_number AS memo_ftla_no
                               FROM {$this->tBill} b LEFT JOIN {$this->tDv} d ON d.dv_id = b.disbursement_voucher_id
                               LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'
                              WHERE b.admin_fee_id = {$id}", 'DB');
        if (!$r) {
            return 'The billing no longer exists — reload the Administration Fee page.';
        }
        if ($r['status'] !== 'APPROVED') {
            return 'Only a billing approved by FMD can have an Admin Fee DV.';
        }
        if ($r['disbursement_voucher_id'] && (int) $r['disbursement_voucher_id'] !== $dvId) {
            return "This billing is already in Admin Fee DV {$r['dv_no']}.";
        }
        if ($r['memo_ftla_no']) {
            return "This billing's fee is already requested from Treasury by FTLA Request Memo {$r['memo_ftla_no']} — cancel that FTLA first.";
        }
        $feeRfa = $this->feeRfa($id);
        if (!$feeRfa) {
            if ($dvId > 0 && (int) $r['disbursement_voucher_id'] === $dvId) {
                return null;   // legacy Admin Fee DV (made before FMD's RFA): any RFA, the fee does not use its balance
            }

            return 'FMD has not raised the RFA for this admin fee yet — FMD creates it on the Administration Fee page ("Create RFA"), and the Admin Fee DV is made once it is Approved.';
        }
        if ($feeRfa['status_name'] !== 'Approved') {
            return "FMD's RFA {$feeRfa['rfa_number']} for this admin fee is not Approved yet (now: " . ($feeRfa['status_name'] ?: 'no status')
                . ') — the Admin Fee DV can be made once it is.';
        }
        if ($rfaIds !== null) {
            $ids = array_values(array_unique(array_map('intval', $rfaIds)));
            if ($ids !== [$feeRfa['allocation_id']]) {
                return "The Admin Fee DV must cite FMD's RFA {$feeRfa['rfa_number']} for this admin fee, and only that RFA.";
            }
        }

        return null;
    }

    /**
     * Inside the DV's create()/update() transaction: DV $dvId collects the fee of billing $id (or of none).
     * $amount = the DV's gross: when it differs from the billing's fee, the fee becomes it (trust / subsidy split kept in proportion).
     */
    public function syncDvLink(int $dvId, ?int $id, ?float $amount = null): void
    {
        $keep = $id ? " AND admin_fee_id <> {$id}" : '';
        App\Execute("UPDATE {$this->tBill} SET disbursement_voucher_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE disbursement_voucher_id = {$dvId}{$keep}", 'DB');
        App\Execute("UPDATE {$this->tDv} SET admin_fee_id = " . ($id ?: 'NULL') . " WHERE dv_id = {$dvId}", 'DB');
        if ($id) {
            App\Execute("UPDATE {$this->tBill} SET disbursement_voucher_id = {$dvId}, updated_at = CURRENT_TIMESTAMP
                          WHERE admin_fee_id = {$id} AND status_id = {$this->sid('APPROVED')}", 'DB');
            if ($amount !== null && $amount > 0) {
                $amt = round($amount, 2);
                App\Execute("UPDATE {$this->tBill}
                                SET trust_fee   = CASE WHEN fee_amount > 0 THEN ROUND(COALESCE(trust_fee, 0) * {$amt} / fee_amount, 2) ELSE 0 END,
                                    subsidy_fee = {$amt} - CASE WHEN fee_amount > 0 THEN ROUND(COALESCE(trust_fee, 0) * {$amt} / fee_amount, 2) ELSE 0 END,
                                    fee_amount  = {$amt}, updated_at = CURRENT_TIMESTAMP
                              WHERE admin_fee_id = {$id} AND ROUND(fee_amount, 2) <> {$amt}", 'DB');
            }
        }
    }

    /** DV cancelled / deleted: its billing has no Admin Fee DV again (a new one can be made). The DV keeps admin_fee_id as history. */
    public function releaseDv(int $dvId): void
    {
        App\Execute("UPDATE {$this->tBill} SET disbursement_voucher_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE disbursement_voucher_id = {$dvId}", 'DB');
    }

    /** DisbursementVoucherService::fetchById(): the billing this Admin Fee DV collects the fee of, or null. */
    public function forDv(int $dvId): ?array
    {
        try {
            // fee_rfa_number: FMD's RFA for the fee, when this DV cites it (a legacy Admin Fee DV on the billing DV's RFA has none)
            $r = App\ExecuteRow("SELECT b.admin_fee_id, b.fee_amount, b.trust_fee, bdv.dv_no, {$this->rfaSql()} AS rfa_number,
                                        (SELECT {$this->rfaNoSql('fa')} FROM {$this->tAlloc} fa
                                          WHERE fa.allocation_id = b.rfa_allocation_id AND fa.allocation_id = ANY(d.rfa_allocation_ids)) AS fee_rfa_number
                                   FROM {$this->tDv} d
                                   JOIN {$this->tBill} b ON b.admin_fee_id = d.admin_fee_id
                                   JOIN {$this->tDv} bdv ON bdv.dv_id = b.dv_id
                                  WHERE d.dv_id = {$dvId}", 'DB');
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::forDv ' . $e->getMessage());

            return null;
        }
        if (!$r) {
            return null;
        }
        $fee   = round((float) $r['fee_amount'], 2);
        $trust = round((float) $r['trust_fee'], 2);

        return ['admin_fee_id' => (int) $r['admin_fee_id']] + $this->dvCard($r, $fee, $trust, round($fee - $trust, 2));
    }

    // ═══ The FTLA Request Memo ════════════════════════════════════════════════════════════
    // admin_fee_billings.fund_transfer_id = the memo's FTLA (FtlaService::saveMemo(), "Submit to Treasury"). While that FTLA is not CANCELLED the
    // billing is "In FTLA" (out of the Collect Admin Fee list, no Admin Fee DV — validateDvLink()); "Collected" once the FTLA is COMPLETED.

    /**
     * Inside FtlaService::saveMemo()'s transaction: the billings $ids are requested by the memo FTLA $ftId. Error text, or null.
     * Each must be APPROVED, with no live Admin Fee DV and no other live memo. Only Accounting (or a superadmin) may link them.
     */
    public function linkMemo(array $ids, int $ftId): ?string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids || $ftId <= 0) {
            return null;
        }
        if ($this->authorize([self::RC_ACCOUNTING], '')) {
            return 'Only Accounting Department staff can request the administration fee of billings.';
        }
        $rows = App\ExecuteRows(
            "SELECT b.admin_fee_id, {$this->codeOf()} AS status, b.disbursement_voucher_id, dv.dv_no, fdv.dv_no AS fee_dv_no,
                    ft.fund_transfer_id AS memo_id, ft.ftla_number AS memo_ftla_no
               FROM {$this->tBill} b
               JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
               LEFT JOIN {$this->tDv} fdv ON fdv.dv_id = b.disbursement_voucher_id
               LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'
              WHERE b.admin_fee_id IN (" . implode(',', $ids) . ') FOR UPDATE OF b', 'DB') ?: [];
        if (count($rows) !== count($ids)) {
            return 'A billing of this memo no longer exists — reopen it from the Administration Fee page.';
        }
        foreach ($rows as $r) {
            if ($r['status'] !== 'APPROVED') {
                return "Billing DV {$r['dv_no']} is not approved by FMD.";
            }
            if ($r['disbursement_voucher_id']) {
                return "Billing DV {$r['dv_no']} is already in Admin Fee DV {$r['fee_dv_no']}.";
            }
            if ($r['memo_id'] && (int) $r['memo_id'] !== $ftId) {
                return "Billing DV {$r['dv_no']} is already requested by FTLA Request Memo {$r['memo_ftla_no']}.";
            }
        }
        App\Execute("UPDATE {$this->tBill} SET fund_transfer_id = {$ftId}, updated_at = CURRENT_TIMESTAMP WHERE admin_fee_id IN (" . implode(',', $ids) . ')', 'DB');

        return null;
    }

    /** Remove a DRAFT or DISAPPROVED row (the DV becomes available again). */
    public function removeBilling(int $id): array
    {
        if ($err = $this->authorize([self::RC_ACCOUNTING], 'Only Accounting Department staff can remove billings.')) {
            return $err;
        }
        $st = App\ExecuteScalar("SELECT {$this->codeOf()} FROM {$this->tBill} b WHERE b.admin_fee_id = {$id}", 'DB');
        if (!$st) {
            return ['success' => false, 'httpCode' => 404, 'message' => 'Billing not found.'];
        }
        if (!in_array($st, ['DRAFT', 'DISAPPROVED'], true)) {
            return ['success' => false, 'message' => 'Only a draft or disapproved billing can be removed.'];
        }
        App\Execute("DELETE FROM {$this->tBill} WHERE admin_fee_id = {$id} AND status_id IN ({$this->sid('DRAFT')}, {$this->sid('DISAPPROVED')})", 'DB');

        return ['success' => true, 'message' => 'Billing removed.'];
    }

    /**
     * Released project-billing DVs not in the table yet: a DV that pays one or more RFAs, each with project blocks. One entry per DV with
     * its first project block (program / sub-program / project / office), how many blocks it has, and trust_share = the share of its RFA
     * lines' requested amount on Trust Fund (the rest is subsidy).
     */
    private function billingDvs(array $f): array
    {
        // a billing: the DV's "Project billing voucher" checkbox is ticked (disbursement_vouchers.is_billing, "02 - alter_table/97" — it replaced the
        // old rule "its particulars contain the word billing", which that migration backfilled into the flag)
        $where = ["s.name = 'RELEASED'", "a.allocation_type = 'RFA'", 'a.deleted_at IS NULL', 'bap.deleted_at IS NULL',
            'dv.is_billing',
            'dv.admin_fee_id IS NULL',   // never an Admin Fee DV itself (its particulars say "project billing" and it cites the billing's RFA)
            "NOT EXISTS (SELECT 1 FROM {$this->tBill} x WHERE x.dv_id = dv.dv_id)"];
        if (!empty($f['dv_ids'])) {
            $where[] = 'dv.dv_id IN (' . implode(', ', array_map('intval', $f['dv_ids'])) . ')';
        }
        if (trim((string) ($f['search'] ?? '')) !== '') {
            $s = $this->str('%' . trim($f['search']) . '%');
            $where[] = "(dv.dv_no ILIKE {$s} OR dv.claimant_name ILIKE {$s} OR dv.particulars ILIKE {$s})";
        }
        if (trim((string) ($f['program_code'] ?? '')) !== '') {
            $where[] = "EXISTS (SELECT 1 FROM {$this->tAlloc} a2 JOIN {$this->tAllocPj} p2 ON p2.allocation_id = a2.allocation_id
                                 WHERE a2.allocation_id = ANY(dv.rfa_allocation_ids) AND p2.deleted_at IS NULL AND p2.program_code = {$this->str(trim($f['program_code']))})";
        }
        foreach (['released_from' => '>=', 'released_to' => '<='] as $k => $op) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($f[$k] ?? ''))) {
                $where[] = "dv.treasury_released_at::date {$op} {$this->str($f[$k])}";
            }
        }
        $rows = App\ExecuteRows(
            "SELECT dv.dv_id, dv.dv_no, dv.claimant_name, dv.particulars, dv.gross_amount, dv.treasury_released_at AS released_at,
                    json_agg(json_build_object('rc_id', a.requesting_rc_id, 'allocation_number', a.allocation_number,
                             'program_code', bap.program_code, 'sub_program_code', bap.sub_program_code, 'project_code', bap.project_code,
                             'lines', bap.line_transaction) ORDER BY a.allocation_id, bap.sort_order, bap.budget_allocation_project_id) AS blocks
               FROM {$this->tDv} dv
               JOIN {$this->tSt} s ON s.id = dv.status_id
               JOIN {$this->tAlloc} a ON a.allocation_id = ANY(dv.rfa_allocation_ids)   -- the RFAs the DV draws from (budget_allocation.dv_id is only the RFA's latest DV)
               JOIN {$this->tAllocPj} bap ON bap.allocation_id = a.allocation_id
              WHERE " . implode(' AND ', $where) . '
              GROUP BY dv.dv_id
              ORDER BY dv.treasury_released_at DESC, dv.dv_no DESC', 'DB') ?: [];

        $out = [];
        foreach ($rows as $r) {
            $blocks = json_decode((string) $r['blocks'], true) ?: [];
            $trust = $all = 0.0;
            $lineCount = 0;
            foreach ($blocks as $b) {
                foreach ((is_array($b['lines']) ? $b['lines'] : (json_decode((string) $b['lines'], true) ?: [])) as $l) {
                    $w = (float) ($l['requested_amount'] ?? 0) ?: 1.0;
                    $all += $w;
                    $lineCount++;
                    if (str_contains(strtoupper((string) ($l['type_of_fund'] ?? '')), 'TRUST')) {
                        $trust += $w;
                    }
                }
            }
            $first = $blocks[0] ?? [];
            $out[] = [
                'dv_id' => (int) $r['dv_id'], 'dv_no' => $r['dv_no'], 'claimant_name' => $r['claimant_name'], 'particulars' => $r['particulars'],
                'gross_amount' => (float) $r['gross_amount'], 'released_at' => $r['released_at'],
                'rc_id' => $first['rc_id'] ?? null, 'allocation_number' => $first['allocation_number'] ?? null,
                'program_code' => $first['program_code'] ?? null, 'sub_program_code' => $first['sub_program_code'] ?? null,
                'project_code' => $first['project_code'] ?? null, 'more_projects' => max(0, count($blocks) - 1),
                'trust_share' => $all > 0 ? round($trust / $all, 6) : 0.0,
                'fund' => $trust <= 0 ? 'NG Subsidy' : ($trust >= $all ? 'Trust Fund' : 'Trust / Subsidy'),
            ];
        }

        return $this->withNames($out);
    }

    /** Adds program_name, project_name and rc_name to rows that carry program_code / project_code / rc_id. */
    private function withNames(array $rows): array
    {
        $map = function (string $table, string $key, string $name, string $col) use ($rows) {
            $codes = array_values(array_unique(array_filter(array_column($rows, $col))));
            if (!$codes) {
                return [];
            }
            $m = [];
            $in = implode(', ', array_map(fn ($c) => $this->str($c), $codes));
            foreach (App\ExecuteRows("SELECT {$key} AS k, {$name} AS v FROM {$table} WHERE {$key} IN ({$in})", 'DB') ?: [] as $r) {
                $m[(string) $r['k']] = (string) $r['v'];
            }

            return $m;
        };
        $prog = $map($this->tProgram, 'program_code', 'program_name', 'program_code');
        $proj = $map($this->tProject, 'project_code', 'project_name', 'project_code');
        $rc   = $map($this->tRc, 'rc_id', 'rc_name', 'rc_id');
        foreach ($rows as &$r) {
            $r['program_name'] = $prog[$r['program_code'] ?? ''] ?? null;
            $r['project_name'] = $proj[$r['project_code'] ?? ''] ?? null;
            $r['rc_name']      = $rc[$r['rc_id'] ?? ''] ?? null;
        }
        unset($r);

        return $rows;
    }

    // ═══ Schedule (plan AFEE-SCHED-1210) ═════════════════════════════════════════════════════

    private const MONTHS = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /**
     * The Administration Fee Schedule of one fund for a period — BAPD's Excel "Administration Fee of «fund» / For the period …" (read-only;
     * the xlsx export lays this out). Filters: program_code, sub_program_code — the "fund" until Accounting settles what a fund is (plan Q1) —
     * and from / to = 'YYYY-MM' (default: the current quarter; at most 24 months).
     *
     *   Months   one group per month of the period, each with its lines (billing DVs RELEASED that month, any row status) and a subtotal;
     *            a month without lines is still listed ("No transactions").
     *   Prior    billing DVs released BEFORE the period that FMD approved within it (the fee recognized late, once funds were available)
     *            or that FMD disapproved (no available fund — carried until collected) — the Excel's "Additional (from prior periods)".
     *   Line     amount = the billing's gross; fee = fee_amount (below_rate when under gross × rate — the "less than 3% to match the available
     *            funds" footnote); with_fund = the fee when APPROVED, no_fund = the fee when DISAPPROVED, neither while DRAFT / FOR_FMD (plan Q3).
     *            JEV no. = the billing DV's own (SETUP) JEV, the entry that recorded the billing; check no. from fims.checks; SARO from
     *            fund_tracking.dv_id; region = the billing's office, else the project's, else its first RFA's requesting office
     *            (district → its region; as Project Costing).
     *   Totals   period + prior; to_collect = the with-fund total (the admin expenses are deducted at export time — plan Q5).
     */
    public function schedule(array $f): array
    {
        try {
            $period = $this->schedulePeriod((string) ($f['from'] ?? ''), (string) ($f['to'] ?? ''));
            if (isset($period['error'])) {
                return ['success' => false, 'message' => $period['error']];
            }
            [$from, $to] = [$period['from'], $period['to']];   // first day of the first month, last day of the last month (Y-m-d)

            $prog = trim((string) ($f['program_code'] ?? ''));
            $sub  = trim((string) ($f['sub_program_code'] ?? ''));
            $where = [];
            if ($prog !== '') {
                $where[] = 'b.program_code = ' . $this->str($prog);
            }
            if ($sub !== '') {
                $where[] = 'b.sub_program_code = ' . $this->str($sub);
            }
            $rel = 'COALESCE(b.released_at, dv.treasury_released_at)::date';
            $f0 = $this->str($from);
            $f1 = $this->str($to);
            $where[] = "(({$rel} BETWEEN {$f0} AND {$f1})
                         OR ({$rel} < {$f0} AND ((bs.status_code = 'APPROVED' AND b.fmd_decided_at::date BETWEEN {$f0} AND {$f1})
                                                OR bs.status_code = 'DISAPPROVED')))";

            $rows = App\ExecuteRows(
                "SELECT b.admin_fee_id, b.program_code, b.sub_program_code, b.project_code, b.gross_amount, b.rate, b.fee_amount, b.fmd_remarks,
                        bs.status_code AS status, bs.name AS status_name, {$rel} AS released_date,
                        dv.dv_no, dv.claimant_name, dv.particulars, pj.project_name, {$this->rfaSql()} AS rfa_number,
                        (SELECT j.jev_no FROM fims.journal_entry_vouchers j LEFT JOIN {$this->tSt} js ON js.id = j.status_id
                          WHERE j.dv_id = dv.dv_id AND j.jev_type = 'SETUP' AND COALESCE(js.name, '') <> 'REVERSED'
                          ORDER BY j.jev_id DESC LIMIT 1) AS jev_no,
                        (SELECT string_agg(c.check_number, ', ' ORDER BY c.check_id) FROM fims.checks c
                          WHERE c.dv_id = dv.dv_id AND UPPER(COALESCE(c.status, '')) NOT IN ('CANCELLED', 'VOID', 'VOIDED')) AS check_no,
                        (SELECT string_agg(t.reference_id, ', ' ORDER BY t.id) FROM fims.fund_tracking t
                          WHERE t.dv_id = dv.dv_id AND t.deleted_at IS NULL) AS saro,
                        CASE WHEN rc.rc_id IS NULL THEN NULL
                             WHEN LOWER(TRIM(COALESCE(rc.office_type, ''))) = 'district' AND rc.parent_rc_id IS NOT NULL THEN COALESCE(prc.rc_name, rc.parent_rc_id::text)
                             WHEN LOWER(TRIM(COALESCE(rc.office_type, ''))) = 'regional' THEN rc.rc_name
                             ELSE 'Central Office' END AS region,
                        fdv.dv_no AS fee_dv_no, fst.name AS fee_dv_status, ft.ftla_number AS memo_ftla_no
                   FROM {$this->tBill} b
                   JOIN {$this->tSt} bs ON bs.id = b.status_id
                   JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                   LEFT JOIN {$this->tProject} pj ON pj.project_code = b.project_code
                   LEFT JOIN LATERAL (SELECT COALESCE(b.rc_id, pj.rc_id, (SELECT a.requesting_rc_id FROM {$this->tAlloc} a
                                                                  WHERE a.allocation_id = ANY(dv.rfa_allocation_ids) ORDER BY a.allocation_id LIMIT 1)) AS rc_id) o ON TRUE
                   LEFT JOIN {$this->tRc} rc ON rc.rc_id = o.rc_id
                   LEFT JOIN {$this->tRc} prc ON prc.rc_id = rc.parent_rc_id
                   LEFT JOIN {$this->tDv} fdv ON fdv.dv_id = b.disbursement_voucher_id
                   LEFT JOIN {$this->tSt} fst ON fst.id = fdv.status_id
                   LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'
                  WHERE " . implode(' AND ', $where) . "
                  ORDER BY {$rel}, dv.dv_no, b.admin_fee_id", 'DB') ?: [];

            // every month of the period, in order, even the empty ones
            $months = [];
            for ($d = new \DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('first day of next month')) {
                $months[$d->format('Y-m')] = ['month' => $d->format('Y-m'), 'label' => strtoupper(self::MONTHS[(int) $d->format('n')] . ' ' . $d->format('Y')),
                    'lines' => [], 'subtotal' => null];
            }
            $prior = [];
            foreach ($rows as $r) {
                $line = $this->scheduleLine($r);
                $key = substr((string) $r['released_date'], 0, 7);
                if ((string) $r['released_date'] < $from) {
                    $prior[] = $line;
                } elseif (isset($months[$key])) {
                    $months[$key]['lines'][] = $line;
                }
            }
            $periodLines = [];
            foreach ($months as &$m) {
                $m['subtotal'] = $this->scheduleSum($m['lines']);
                array_push($periodLines, ...$m['lines']);
            }
            unset($m);
            $allLines = array_merge($periodLines, $prior);

            $periodTotal = $this->scheduleSum($periodLines);
            $priorTotal  = $this->scheduleSum($prior);
            $total       = $this->scheduleSum($allLines);

            return ['success' => true, 'data' => [
                'fund'    => $this->scheduleFund($prog, $sub),
                'period'  => ['from' => substr($from, 0, 7), 'to' => substr($to, 0, 7), 'label' => $period['label']],
                'months'  => array_values($months),
                'prior'   => ['lines' => $prior, 'subtotal' => $priorTotal],
                'totals'  => ['period' => $periodTotal, 'prior' => $priorTotal, 'total' => $total, 'to_collect' => $total['with_fund']],
                'below_rate' => (bool) array_filter($allLines, fn ($l) => $l['below_rate']),
                'funds'   => $this->scheduleFunds(),
                'show_expenses' => self::SHOW_ADMIN_EXPENSES,   // the page shows the Admin Expenses field / row only when true
            ]];
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::schedule ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build the Administration Fee schedule.'];
        }
    }

    /**
     * The schedule as BAPD's Excel sheet (plan AFEE-SCHED-1210 step 2), one worksheet via XlsxWriter:
     *   Administration Fee of «fund» / For the period «…»; the column headers; per month a label row, its lines (or "No transactions")
     *   and a "Total «Month»" row; "ADDITIONAL (FROM PRIOR PERIODS)" when there are prior lines; TOTAL DISBURSEMENTS FOR THE PERIOD;
     *   Less: Admin Expenses for the period (?expenses=, typed in the export dialog — plan Q5; only while SHOW_ADMIN_EXPENSES is true, else
     *   the row is left out and ?expenses= ignored); ADMIN FEE TO BE COLLECTED (= with-fund total − expenses); the MC 2016-050 footnote(s); Prepared by / Reviewed by / Certified correct (?prepared_name=&prepared_position=
     *   &reviewed_name=&reviewed_position=&certified_name=&certified_position=). Amounts are numbers (#,##0.00), not formulas.
     * Filters as schedule(). Returns { success, filename, mime, data (base64) }.
     */
    public function scheduleXlsx(array $f): array
    {
        $exp = self::SHOW_ADMIN_EXPENSES ? trim(str_replace(',', '', (string) ($f['expenses'] ?? ''))) : '';
        if ($exp !== '' && (!is_numeric($exp) || (float) $exp < 0)) {
            return ['success' => false, 'message' => 'The admin expenses must be a number, zero or more.'];
        }
        $expenses = round((float) $exp, 2);

        $res = $this->schedule($f);
        if (!$res['success']) {
            return $res;
        }
        $d = $res['data'];

        try {
            $all = [];
            foreach ($d['months'] as $m) {
                array_push($all, ...$m['lines']);
            }
            array_push($all, ...$d['prior']['lines']);
            // the fee column's heading carries the rate: the lines' one rate, else the Active rate, else none
            $rates = array_values(array_unique(array_map(fn ($l) => rtrim(rtrim(number_format((float) $l['rate'], 4, '.', ''), '0'), '.'), $all)));
            $rate  = count($rates) === 1 ? $rates[0] : (count($rates) === 0 ? rtrim(rtrim(number_format((float) ($this->activeRate()['rate'] ?? 3), 4, '.', ''), '0'), '.') : '');
            $feeHead = ($rate !== '' ? "{$rate}% " : '') . 'Admin Fee*';

            $x = new XlsxWriter('Admin Fee Schedule');
            $font = fn (array $o = []) => array_merge(['name' => 'Arial', 'sz' => 10], $o);
            $line = 'BFBFBF';
            $num = '#,##0.00';
            $s = [
                'title'   => $x->style(['font' => $font(['sz' => 13, 'bold' => true])]),
                'sub'     => $x->style(['font' => $font(['sz' => 11])]),
                'head'    => $x->style(['font' => $font(['bold' => true]), 'fill' => 'D9E1F2', 'border' => '8EA9DB', 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]),
                'month'   => $x->style(['font' => $font(['bold' => true])]),
                'cell'    => $x->style(['font' => $font(), 'border' => $line, 'align' => ['v' => 'top', 'wrap' => true]]),
                'center'  => $x->style(['font' => $font(), 'border' => $line, 'align' => ['h' => 'center', 'v' => 'top']]),
                'num'     => $x->style(['font' => $font(), 'border' => $line, 'align' => ['h' => 'right', 'v' => 'top'], 'numFmt' => $num]),
                'none'    => $x->style(['font' => $font(['italic' => true, 'color' => '595959']), 'border' => $line]),
                'subLbl'  => $x->style(['font' => $font(['bold' => true]), 'align' => ['h' => 'right']]),
                'subNum'  => $x->style(['font' => $font(['bold' => true]), 'border' => '808080', 'align' => ['h' => 'right'], 'numFmt' => $num]),
                'totLbl'  => $x->style(['font' => $font(['bold' => true]), 'align' => ['h' => 'right', 'wrap' => true]]),
                'totNum'  => $x->style(['font' => $font(['bold' => true]), 'fill' => 'F2F2F2', 'border' => '808080', 'align' => ['h' => 'right'], 'numFmt' => $num]),
                'grand'   => $x->style(['font' => $font(['bold' => true, 'sz' => 11]), 'fill' => 'FFF2CC', 'border' => '808080', 'align' => ['h' => 'right'], 'numFmt' => $num]),
                'grandLbl' => $x->style(['font' => $font(['bold' => true, 'sz' => 11]), 'align' => ['h' => 'right']]),
                'note'    => $x->style(['font' => $font(['italic' => true, 'sz' => 9])]),
                'sigLbl'  => $x->style(['font' => $font(['bold' => true])]),
                'sigName' => $x->style(['font' => $font(['bold' => true])]),
                'sigPos'  => $x->style(['font' => $font()]),
            ];
            $cols = [['Date', 11], ['JEV No.', 15], ['DV No.', 12], ['Check #', 11], ['Fund (RFA)', 14], ['SARO', 18], ['Region', 18],
                ['Payee', 26], ['Project', 28], ['Particulars', 46], ['Amount', 17], [$feeHead, 15],
                ['Admin Fee for Collection (With Available Fund)', 17], ['Balance (No Available Fund)', 16], ['Remarks', 28]];
            $last = count($cols) - 1;
            foreach ($cols as $i => [, $w]) {
                $x->colWidth($i, $w);
            }
            $sum = fn (int $r, array $t, int $st) => array_map(fn ($k, $c) => $x->set($r, $c, (float) $t[$k], $st), ['amount', 'fee', 'with_fund', 'no_fund'], [10, 11, 12, 13]);

            $r = 0;
            $x->set($r, 0, 'Administration Fee of ' . $d['fund']['title'], $s['title']);
            $x->merge($r, 0, $r, $last);
            $x->rowHeight($r++, 20);
            $x->set($r, 0, 'For the period ' . $d['period']['label'], $s['sub']);
            $x->merge($r, 0, $r, $last);
            $r += 2;
            foreach ($cols as $i => [$h]) {
                $x->set($r, $i, $h, $s['head']);
            }
            $x->rowHeight($r, 42);
            $x->freeze($r + 1);
            $r++;

            $lines = function (array $ls) use ($x, &$r, $s) {
                foreach ($ls as $l) {
                    $vals = [$l['date'] ? date('m/d/Y', strtotime($l['date'])) : '', $l['jev_no'], $l['dv_no'], $l['check_no'], $l['rfa'], $l['saro'],
                        $l['region'], $l['payee'], $l['project'], $l['particulars']];
                    foreach ($vals as $c => $v) {
                        $x->set($r, $c, (string) ($v ?? ''), $c <= 4 ? $s['center'] : $s['cell']);
                    }
                    $x->set($r, 10, $l['amount'], $s['num']);
                    $x->set($r, 11, $l['fee'], $s['num']);
                    $x->set($r, 12, $l['with_fund'] ?: '', $s['num']);
                    $x->set($r, 13, $l['no_fund'] ?: '', $s['num']);
                    $x->set($r, 14, trim($l['remarks'] . ($l['below_rate'] ? ($l['remarks'] !== '' ? '; ' : '') . 'Fee below the rate**' : '')), $s['cell']);
                    $r++;
                }
            };
            foreach ($d['months'] as $m) {
                $x->set($r, 0, $m['label'], $s['month']);
                $x->merge($r, 0, $r, 3);
                $r++;
                if (!$m['lines']) {
                    $x->set($r, 0, '', $s['none']);
                    $x->set($r, 1, 'No transactions', $s['none']);
                    $x->merge($r, 1, $r, $last);
                    $r++;
                } else {
                    $lines($m['lines']);
                }
                $x->set($r, 9, 'Total ' . ucwords(strtolower($m['label'])), $s['subLbl']);
                $sum($r, $m['subtotal'], $s['subNum']);
                $r += 2;
            }
            if ($d['prior']['lines']) {
                $x->set($r, 0, 'ADDITIONAL (FROM PRIOR PERIODS)', $s['month']);
                $x->merge($r, 0, $r, 5);
                $r++;
                $lines($d['prior']['lines']);
                $x->set($r, 9, 'Total prior periods', $s['subLbl']);
                $sum($r, $d['prior']['subtotal'], $s['subNum']);
                $r += 2;
            }

            $t = $d['totals']['total'];
            $x->set($r, 9, 'TOTAL DISBURSEMENTS FOR THE PERIOD OF ' . strtoupper($d['period']['label']), $s['totLbl']);
            $sum($r, $t, $s['totNum']);
            $x->rowHeight($r++, 28);
            if (self::SHOW_ADMIN_EXPENSES) {
                $x->set($r, 9, 'Less: Admin Expenses for the period', $s['totLbl']);
                $x->set($r, 12, $expenses, $s['totNum']);
                $r++;
            }
            $x->set($r, 9, 'ADMIN FEE TO BE COLLECTED', $s['grandLbl']);
            $x->set($r, 12, round($d['totals']['to_collect'] - $expenses, 2), $s['grand']);
            $x->rowHeight($r, 18);
            $r += 2;

            $rateTxt = $rate !== '' ? $rate : '3';
            $x->set($r++, 0, "*Administration Fee of {$rateTxt}% is based on the attached MC 2016-050, as amended.", $s['note']);
            if ($d['below_rate']) {
                $x->set($r++, 0, "**Administration Fee is less than {$rateTxt}% to make it equivalent to the remaining / available funds.", $s['note']);
            }
            if (array_filter($all, fn ($l) => !in_array($l['status'], ['APPROVED', 'DISAPPROVED'], true))) {
                $x->set($r++, 0, 'Lines not yet decided by FMD (Draft / For FMD Approval) are in the fee column only, not in With / No Available Fund.', $s['note']);
            }
            $r += 2;

            // signatories: Prepared by (col 0) · Reviewed by (col 7) · Certified correct (col 11)
            $sig = [[0, 'PREPARED BY:', 'prepared'], [7, 'REVIEWED BY:', 'reviewed'], [11, 'CERTIFIED CORRECT:', 'certified']];
            foreach ($sig as [$c, $label, $k]) {
                $x->set($r, $c, $label, $s['sigLbl']);
                $x->set($r + 3, $c, strtoupper(trim((string) ($f["{$k}_name"] ?? ''))), $s['sigName']);
                $x->set($r + 4, $c, trim((string) ($f["{$k}_position"] ?? '')), $s['sigPos']);
            }

            $name = preg_replace('/[^A-Za-z0-9 ._()&-]+/', ' ', "Admin Fee - {$d['fund']['title']} - {$d['period']['label']}");

            return ['success' => true, 'filename' => trim(preg_replace('/\s+/', ' ', $name)) . '.xlsx',
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($x->render())];
        } catch (\Throwable $e) {
            App\LogError('AdminFeeService::scheduleXlsx ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build the Administration Fee schedule file.'];
        }
    }

    /** One schedule line from a schedule() row. */
    private function scheduleLine(array $r): array
    {
        $gross = round((float) $r['gross_amount'], 2);
        $fee   = round((float) $r['fee_amount'], 2);
        $atRate = round($gross * (float) $r['rate'] / 100, 2);
        $status = (string) $r['status'];
        $remarks = [];
        if (!in_array($status, ['APPROVED', 'DISAPPROVED'], true)) {
            $remarks[] = (string) $r['status_name'];
        }
        if (trim((string) $r['fmd_remarks']) !== '') {
            $remarks[] = 'FMD: ' . trim((string) $r['fmd_remarks']);
        }
        if (!empty($r['fee_dv_no'])) {
            $remarks[] = 'Admin Fee DV ' . $r['fee_dv_no'] . (!empty($r['fee_dv_status'])
                ? ' (' . ucwords(strtolower(str_replace('_', ' ', (string) $r['fee_dv_status']))) . ')' : '');   // FOR_TREASURY → For Treasury
        }
        if (!empty($r['memo_ftla_no'])) {
            $remarks[] = 'FTLA ' . $r['memo_ftla_no'];
        }

        return [
            'admin_fee_id' => (int) $r['admin_fee_id'],
            'date'        => (string) $r['released_date'],
            'jev_no'      => $r['jev_no'],
            'dv_no'       => $r['dv_no'],
            'check_no'    => $r['check_no'],
            'rfa'         => $r['rfa_number'],
            'saro'        => $r['saro'],
            'region'      => $r['region'],
            'payee'       => $r['claimant_name'],
            'project'     => $r['project_name'] ?: $r['project_code'],
            'particulars' => $r['particulars'],
            'amount'      => $gross,
            'rate'        => (float) $r['rate'],
            'fee'         => $fee,
            'fee_at_rate' => $atRate,
            'below_rate'  => $fee < $atRate - 0.005,
            'with_fund'   => $status === 'APPROVED' ? $fee : 0.0,
            'no_fund'     => $status === 'DISAPPROVED' ? $fee : 0.0,
            'status'      => $status,
            'status_name' => $r['status_name'],
            'remarks'     => implode('; ', $remarks),
        ];
    }

    /** Count and sums (amount, fee, with fund, no fund) of schedule lines. */
    private function scheduleSum(array $lines): array
    {
        $s = ['count' => count($lines), 'amount' => 0.0, 'fee' => 0.0, 'with_fund' => 0.0, 'no_fund' => 0.0];
        foreach ($lines as $l) {
            foreach (['amount', 'fee', 'with_fund', 'no_fund'] as $k) {
                $s[$k] += (float) $l[$k];
            }
        }
        foreach (['amount', 'fee', 'with_fund', 'no_fund'] as $k) {
            $s[$k] = round($s[$k], 2);
        }

        return $s;
    }

    /**
     * The period: from / to as 'YYYY-MM' → ['from' => first day, 'to' => last day, 'label' => "October to December 2025"]; both empty = the
     * current quarter (Asia/Manila). Returns ['error' => …] for a bad value, to before from, or more than 24 months.
     */
    private function schedulePeriod(string $from, string $to): array
    {
        $from = trim($from);
        $to   = trim($to);
        if ($from === '' && $to === '') {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Manila'));
            $q0  = intdiv((int) $now->format('n') - 1, 3) * 3 + 1;
            $from = $now->format('Y') . '-' . str_pad((string) $q0, 2, '0', STR_PAD_LEFT);
            $to   = $now->format('Y') . '-' . str_pad((string) ($q0 + 2), 2, '0', STR_PAD_LEFT);
        }
        $to = $to === '' ? $from : $to;
        $from = $from === '' ? $to : $from;
        foreach ([$from, $to] as $v) {
            if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $v)) {
                return ['error' => 'The period must be given as YYYY-MM (from / to).'];
            }
        }
        if ($to < $from) {
            return ['error' => 'The period\'s end month is before its start month.'];
        }
        $a = new \DateTimeImmutable($from . '-01');
        $b = new \DateTimeImmutable($to . '-01');
        $span = ((int) $b->format('Y') - (int) $a->format('Y')) * 12 + (int) $b->format('n') - (int) $a->format('n') + 1;
        if ($span > 24) {
            return ['error' => 'The period can cover at most 24 months.'];
        }
        $ma = self::MONTHS[(int) $a->format('n')];
        $mb = self::MONTHS[(int) $b->format('n')];
        $label = $from === $to ? "{$ma} {$a->format('Y')}"
            : ($a->format('Y') === $b->format('Y') ? "{$ma} to {$mb} {$b->format('Y')}" : "{$ma} {$a->format('Y')} to {$mb} {$b->format('Y')}");

        return ['from' => $a->format('Y-m-d'), 'to' => $b->modify('last day of this month')->format('Y-m-d'), 'label' => $label];
    }

    /** The schedule's fund heading: the sub-program, else the program, else every program. */
    private function scheduleFund(string $prog, string $sub): array
    {
        $pn = $prog !== '' ? App\ExecuteScalar("SELECT program_name FROM {$this->tProgram} WHERE program_code = {$this->str($prog)}", 'DB') : null;
        $sn = $sub !== '' ? App\ExecuteScalar("SELECT sub_program_name FROM fims.sub_program WHERE sub_program_code = {$this->str($sub)}", 'DB') : null;
        $title = $sub !== '' ? ($sn ?: $sub) : ($prog !== '' ? ($pn ?: $prog) : 'All Programs');

        return ['program_code' => $prog ?: null, 'program_name' => $pn ?: null, 'sub_program_code' => $sub ?: null,
            'sub_program_name' => $sn ?: null, 'title' => (string) $title];
    }

    /** The funds that have billings (program › sub-program, with names) — the export dialog's choices. */
    private function scheduleFunds(): array
    {
        return array_map(fn ($r) => ['program_code' => $r['program_code'], 'program_name' => $r['program_name'],
            'sub_program_code' => $r['sub_program_code'], 'sub_program_name' => $r['sub_program_name'], 'billings' => (int) $r['n']],
            App\ExecuteRows(
                "SELECT b.program_code, p.program_name, b.sub_program_code, sp.sub_program_name, COUNT(*) AS n
                   FROM {$this->tBill} b
                   LEFT JOIN {$this->tProgram} p ON p.program_code = b.program_code
                   LEFT JOIN fims.sub_program sp ON sp.sub_program_code = b.sub_program_code
                  GROUP BY 1, 2, 3, 4 ORDER BY 1, 3", 'DB') ?: []);
    }

    // ═══ Helpers ══════════════════════════════════════════════════════════════════════════

    /** What the current user may do (superadmin: everything). */
    public function permissions(): array
    {
        $s  = GlobalService::getUserRcScope();
        $in = fn (array $rcs) => $s['is_admin'] || in_array($s['rc_id'] ?? null, $rcs, true);

        return ['accounting' => $in([self::RC_ACCOUNTING]), 'fmd' => $in([self::RC_FMD])];
    }

    private function authorize(array $rcs, string $denied): ?array
    {
        $s = GlobalService::getUserRcScope();
        if ($s['is_admin'] || in_array($s['rc_id'] ?? null, $rcs, true)) {
            return null;
        }

        return ['success' => false, 'httpCode' => 403, 'message' => $denied];
    }

    private function str(mixed $v): string
    {
        return App\QuotedValue((string) $v, App\DataType::STRING, 'DB');
    }

    /** SQL for the settings_status id of a row status code (DRAFT, FOR_FMD, APPROVED, DISAPPROVED). */
    private function sid(string $code): string
    {
        return "(SELECT id FROM {$this->tSt} WHERE status_for = '" . self::STATUS_FOR . "' AND status_code = {$this->str($code)})";
    }

    /** SQL for the status code of a row (alias b): b.status_id → status_code. */
    private function codeOf(string $alias = 'b'): string
    {
        return "(SELECT status_code FROM {$this->tSt} WHERE id = {$alias}.status_id)";
    }

    private function strOrNull(mixed $v): string
    {
        return $v === null || $v === '' ? 'NULL' : $this->str($v);
    }

    private function userOrNull(int $userId): string
    {
        if ($userId <= 0) {
            return 'NULL';
        }

        return (int) App\ExecuteScalar("SELECT COUNT(*) FROM uac.users WHERE user_id = {$userId}", 'DB') > 0 ? (string) $userId : 'NULL';
    }
}
