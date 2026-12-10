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
                        ft.fund_transfer_id AS memo_fund_transfer_id, ft.ftla_number AS memo_ftla_no, ft.status AS memo_ftla_status
                   FROM {$this->tBill} b
                   JOIN {$this->tSt} bs ON bs.id = b.status_id
                   JOIN {$this->tDv} dv ON dv.dv_id = b.dv_id
                   LEFT JOIN {$this->tDv} fdv ON fdv.dv_id = b.disbursement_voucher_id
                   LEFT JOIN {$this->tSt} fst ON fst.id = fdv.status_id
                   LEFT JOIN {$this->tFt} ft ON ft.fund_transfer_id = b.fund_transfer_id AND ft.status <> 'CANCELLED'   -- its live FTLA Request Memo
                   LEFT JOIN {$this->tProgram} p ON p.program_code = b.program_code
                   LEFT JOIN {$this->tProject} pj ON pj.project_code = b.project_code
                   LEFT JOIN {$this->tRc} rc ON rc.rc_id = b.rc_id
                  ORDER BY b.admin_fee_id DESC", 'DB') ?: [];

            return ['success' => true, 'data' => $rows, 'totals' => [
                'gross_amount' => round(array_sum(array_column($rows, 'gross_amount')), 2),
                'fee_amount'   => round(array_sum(array_column($rows, 'fee_amount')), 2),
            ], 'rate' => $this->activeRate(), 'permissions' => $this->permissions()];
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
    // One Admin Fee DV per APPROVED billing, on the SAME RFA as the billing DV (disbursement_vouchers.rfa_allocation_ids of the billing DV). Links:
    //   disbursement_vouchers.admin_fee_id         the billing this DV collects the fee of — kept on a cancelled DV (history)
    //   admin_fee_billings.disbursement_voucher_id the billing's live Admin Fee DV — cleared when that DV is cancelled / deleted
    // DisbursementVoucherService treats an Admin Fee DV's RFA specially: no balance check, not counted in the RFA's paid amount (the fee is not
    // spent from the RFA: Dr 5-02-14-990, Cr 4-02-02-340 Management Fees), and the RFA's budget_allocation.dv_id ("latest DV") stays
    // on the billing DV.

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

    /** The Voucher form's fill for the Admin Fee DV of one APPROVED billing: payee, particulars, amount, the entry and the billing's RFA. */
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
        $fee   = round((float) $r['fee_amount'], 2);
        $trust = round((float) $r['trust_fee'], 2);
        $sub   = round($fee - $trust, 2);
        $rate  = rtrim(rtrim(number_format((float) $r['rate'], 4), '0'), '.') . '%';
        $entry = $this->entryFor($id);   // THE entry (Dr the billing's account / Cr AP – the payee's SL) + the billing's book
        $payee = $this->payee();

        return ['success' => true, 'data' => [
            'admin_fee_id'       => (int) $r['admin_fee_id'],
            'rfa_allocation_ids' => $this->billingRfaIds($id),
            'vendor_id'          => $payee['vendor_id'] ? (int) $payee['vendor_id'] : null,   // NHA Corporate Fund (V-SB-005), with its address / TIN
            'claimant_name'      => $payee['vendor_name'],
            'claimant_address'   => $payee['address'],
            'employee_no_tin'    => $payee['tin'],
            'particulars'        => "Administration fee ({$rate}) on project billing DV {$r['dv_no']}"
                . ($r['rfa_number'] ? ", RFA No. {$r['rfa_number']}" : '') . ', billing amount ₱' . number_format((float) $r['gross_amount'], 2) . '.',
            'account_code'       => $entry['account_code'],   // section B's one account line (the fee, on the billing's RFA — pre-selected, not locked)
            'gross_amount'       => $fee,
            'lines'              => $entry['lines'],
            'book_id'            => $entry['book_id'],
            'deductions'         => [],                       // none: the fee is paid in full
        ] + $this->dvCard($r, $fee, $trust, $sub)];
    }

    /** What the Voucher form shows for an Admin Fee DV (the billing row $r: dv_no, rfa_number). */
    private function dvCard(array $r, float $fee, float $trust, float $sub): array
    {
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
     * another live DV). $rfaIds (the DV's RFAs) are not checked against the billing DV's — the RFA is only pre-selected, not locked.
     * $gross may differ from the fee: saving updates the fee (syncDvLink()).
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
        // The RFA is not locked: the form picks the billing DV's RFA for the user (dvData()), who may change it. Any approved RFA is accepted
        // (DisbursementVoucherService checks that one is picked and Approved); the fee still does not use its balance.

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
            $r = App\ExecuteRow("SELECT b.admin_fee_id, b.fee_amount, b.trust_fee, bdv.dv_no, {$this->rfaSql()} AS rfa_number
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
