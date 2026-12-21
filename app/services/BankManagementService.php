<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Backs the Bank Account Management module (app/pages/bank-management-page.php),
 * ported from the TREASURY reference project's
 * _assets/TREASURY/app/pages/bankaccmanagement.php +
 * _assets/TREASURY/app/services/BankAccManServices.php.
 *
 * TREASURY's version joins against its own shared.fund_sources lookup table
 * and derives last_transaction_date live from treasury.soa_transactions —
 * neither exists in this project, so fund_source is a plain text field
 * (same convention as fims.disbursement_vouchers.fund_source) and
 * last_transaction_date is a manually-entered field rather than
 * auto-derived. Region/Office is always keyed by Responsibility Center
 * (fims.responsibility_code.rc_id), not uac.departments — same convention
 * already used by fims.budget_allocation.requesting_rc_id (see
 * "03 - alter_table/14 - budget_allocation_requesting_department_id_to_
 * requesting_rc_id.sql"). rc_id has no FK, like that column; this service
 * validates it exists before saving instead.
 *
 * `status` (ACTIVE/DORMANT/CLOSED) is new and is kept in sync with the
 * pre-existing `is_active` boolean so CheckProcessingService::
 * getBankAccounts()'s "WHERE is_active = TRUE" filter (used across the
 * Check Disbursement Voucher module's Bank Account dropdowns) keeps
 * working unmodified. "Near dormant" is a computed warning window (an
 * ACTIVE account whose last_transaction_date is 300–365 days old), not a
 * stored status — same distinction TREASURY's own KPI cards make.
 */
class BankManagementService
{
    private string $tableBankAccounts     = 'fims.bank_accounts';
    private string $tableAuditLog         = 'fims.bank_account_audit_log';
    private string $tableResponsibilityCode = 'fims.responsibility_code';
    private string $tableChartOfAccounts    = 'fims.chart_of_accounts';

    // ── small SQL helpers (same shape as CheckProcessingService) ──

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function strOrNull(mixed $v): string
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' ? 'NULL' : $this->str($v);
    }

    private function dateOrNull(mixed $v): string
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' ? 'NULL' : $this->str($v);
    }

    private function bool(mixed $v): string
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 'TRUE' : 'FALSE';
    }

    private function ok($data = [])
    {
        return json_encode(["success" => true, "data" => $data]);
    }

    private function dataTable($draw, array $rows)
    {
        return json_encode([
            "draw" => (int) $draw,
            "recordsTotal" => count($rows),
            "recordsFiltered" => count($rows),
            "data" => $rows,
        ]);
    }

    private const ACCOUNT_TYPES = ['CURRENT', 'SAVINGS', 'NON_DRAWING_SAVINGS', 'TIME_DEPOSIT', 'TRUST'];

    /** A listed type (upper-cased), or an Others / Custom one kept as typed (max 30 chars, the column's width); null when blank. */
    private function normalizeAccountType($raw): ?string
    {
        $raw = trim(preg_replace('/\s+/', ' ', (string) $raw));
        if ($raw === '') {
            return null;
        }
        $upper = strtoupper($raw);

        return in_array($upper, self::ACCOUNT_TYPES, true) ? $upper : mb_substr($raw, 0, 30);
    }
    private const STATUSES = ['ACTIVE', 'DORMANT', 'CLOSED'];

    // ── Stats (KPI cards) ──
    public function getStats()
    {
        $row = App\ExecuteRow(
            "SELECT
                COUNT(*) AS total,
                COUNT(*) FILTER (WHERE status = 'ACTIVE') AS active,
                COUNT(*) FILTER (WHERE status = 'DORMANT') AS dormant,
                COUNT(*) FILTER (WHERE status = 'CLOSED') AS closed,
                COUNT(*) FILTER (
                    WHERE status = 'ACTIVE'
                      AND last_transaction_date IS NOT NULL
                      AND last_transaction_date <= CURRENT_DATE - INTERVAL '300 days'
                      AND last_transaction_date >  CURRENT_DATE - INTERVAL '365 days'
                ) AS near_dormant
             FROM {$this->tableBankAccounts}",
            'DB'
        );

        return $this->ok([
            'total' => (int) ($row['total'] ?? 0),
            'active' => (int) ($row['active'] ?? 0),
            'dormant' => (int) ($row['dormant'] ?? 0),
            'closed' => (int) ($row['closed'] ?? 0),
            'near_dormant' => (int) ($row['near_dormant'] ?? 0),
        ]);
    }

    // ── List (DataTables-shaped, filterable) ──
    public function getList($params)
    {
        $where = ['1=1'];
        $status = strtoupper(trim((string) ($params['status'] ?? '')));
        if (in_array($status, self::STATUSES, true)) {
            $where[] = "ba.status = " . $this->str($status);
        }
        $search = trim((string) ($params['search'] ?? ''));
        if ($search !== '') {
            $needle = $this->str('%' . $search . '%');
            $where[] = "(ba.account_name ILIKE {$needle} OR ba.account_number ILIKE {$needle} OR ba.bank_name ILIKE {$needle})";
        }
        $whereSql = implode(' AND ', $where);

        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.*, rc.rc_code, rc.rc_name,
                    gl.account_code AS gl_account_code, gl.account_title AS gl_account_title,
                    sl.account_code AS sl_account_code, sl.account_title AS sl_account_title,
                    md.account_name AS main_depository_account_name
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableResponsibilityCode} rc ON rc.rc_id = ba.rc_id
             LEFT JOIN {$this->tableChartOfAccounts} gl ON gl.account_id = ba.coa_account_id
             LEFT JOIN {$this->tableChartOfAccounts} sl ON sl.account_id = ba.sl_code
             LEFT JOIN {$this->tableBankAccounts} md ON md.bank_account_id = ba.main_depository_account_id
             WHERE {$whereSql}
             ORDER BY ba.account_name",
            'DB'
        );

        return $this->dataTable($params['draw'] ?? 1, $rows);
    }

    // ── Single account ──
    public function getAccount($id)
    {
        $account = $this->fetchAccount((int) $id);
        if (!$account) {
            return json_encode(["success" => false, "message" => "Bank account not found."]);
        }

        return $this->ok($account);
    }

    private function fetchAccount(int $id): ?array
    {
        return App\ExecuteRow(
            "SELECT ba.*, rc.rc_code, rc.rc_name,
                    gl.account_code AS gl_account_code, gl.account_title AS gl_account_title,
                    sl.account_code AS sl_account_code, sl.account_title AS sl_account_title,
                    md.account_name AS main_depository_account_name
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableResponsibilityCode} rc ON rc.rc_id = ba.rc_id
             LEFT JOIN {$this->tableChartOfAccounts} gl ON gl.account_id = ba.coa_account_id
             LEFT JOIN {$this->tableChartOfAccounts} sl ON sl.account_id = ba.sl_code
             LEFT JOIN {$this->tableBankAccounts} md ON md.bank_account_id = ba.main_depository_account_id
             WHERE ba.bank_account_id = {$id}",
            'DB'
        ) ?: null;
    }

    // Validates a submitted main_depository_account_id against
    // fims.bank_accounts itself (self-referencing FK — see
    // "55 - bank_accounts_add_main_depository_account_id.sql"). Empty is
    // valid (no Main Depository account assigned). An account can't be
    // assigned to itself.
    private function mainDepositoryAccountIdExists(string $mainDepositoryAccountId, int $ownAccountId): bool
    {
        if ($mainDepositoryAccountId === '') {
            return true;
        }
        if ((int) $mainDepositoryAccountId === $ownAccountId) {
            return false;
        }

        return (bool) App\ExecuteRow(
            "SELECT bank_account_id FROM {$this->tableBankAccounts} WHERE bank_account_id = " . $this->str($mainDepositoryAccountId),
            'DB'
        );
    }

    // Validates a submitted Region/Office value against fims.responsibility_code
    // (rc_id has no FK — see this class's docblock). Empty is valid (Main Office).
    private function rcIdExists(string $rcId): bool
    {
        return $rcId === '' || (bool) App\ExecuteRow(
            "SELECT rc_id FROM {$this->tableResponsibilityCode} WHERE rc_id = " . $this->str($rcId),
            'DB'
        );
    }

    // Every bank account already on file, so the Register/Edit Account
    // modal can offer them as candidates for the Assigned Main Depository
    // Account field (refreshAssignedMainDepositorySelect() in
    // bank-management-page.php) — "any" account, not just the account
    // currently being registered/edited (which, if brand new, can't
    // appear here yet since it has no bank_account_id until saved). Main
    // Depository (is_main_depository) is just a plain per-account flag,
    // set/unset via store()/update() — no exclusivity, no grouping: any
    // number of accounts can be tagged at once, independently of each
    // other and of their Bank Name or Region/Office. rc_code/rc_name are
    // joined in purely for display context.
    public function getAccountsForRegion($rcId)
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.bank_name, ba.is_main_depository, ba.rc_id,
                    ba.current_balance, ba.main_depository_account_id, md.account_name AS main_depository_account_name,
                    rc.rc_code, rc.rc_name
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableResponsibilityCode} rc ON rc.rc_id = ba.rc_id
             LEFT JOIN {$this->tableBankAccounts} md ON md.bank_account_id = ba.main_depository_account_id
             ORDER BY ba.account_name",
            'DB'
        );

        return $this->ok($rows ?: []);
    }

    // Every bank account on file, whatever its status — the option list for a
    // "Bank Account No." dropdown outside this page (the SARO / NCA form,
    // form/saro-processing-form.php, stores account_number as text in
    // fims.fund_tracking.bank_account_no). Deliberately NOT filtered on
    // status/is_active the way CheckProcessingService::getBankAccounts() is:
    // a SARO may sit on an account that has since gone dormant or closed.
    public function getAll()
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT bank_account_id, account_name, account_number, bank_name, account_type, status, is_active
             FROM {$this->tableBankAccounts}
             ORDER BY account_name",
            'DB'
        );

        return $this->ok($rows ?: []);
    }

    // ── Fund Sweeping ──
    // Bulk-records APPROVED settlement FTLAs (fims.fund_transfers, via FtlaService —
    // same create() the manual FTLA form posts to) that move each of a
    // Region/Office's bank accounts' un-swept deposits into its
    // already-assigned main_depository_account_id (see migration
    // "55 - bank_accounts_add_main_depository_account_id.sql"). "Balance"
    // here is the SUM of that account's fims.collection_report_deposits
    // rows where is_swept = FALSE, NOT fims.bank_accounts.current_balance
    // — nothing in this app ever keeps current_balance in sync, whereas
    // Collection Reports' own Deposit section is the actual record of
    // money going into these accounts. The FTLA here is a record only — created
    // already APPROVED, no approval round; the settlement JEV it links to
    // (a draft, reviewed and posted by Accounting) is what moves the books. transfer_type = SETTLEMENT_TO_MAIN, the
    // type FtlaService already defines for exactly this case.
    //
    // Accounts with no main_depository_account_id assigned, or no
    // un-swept deposits, are skipped (not an error) — callers should check
    // the "skipped" list. Once processFundSweep() creates a draft FTLA for
    // an account, every un-swept deposit it just summed gets marked
    // is_swept = TRUE (see migration "56 - collection_report_deposits_
    // add_swept_tracking.sql") so the same money is never swept twice.
    // $asOf, when given, restricts the sum to deposits whose own date (own
    // period_from, falling back to the parent Collection Report's
    // report_date when blank — see below) is on or before $asOf AND isn't a
    // Saturday/Sunday (EXTRACT(DOW) 0/6, the office doesn't collect on
    // weekends so a weekend date is almost certainly a data-entry slip).
    // Deliberately NO lower bound: an earlier version also required the
    // date to be within a trailing N-day window, which meant any un-swept
    // deposit older than that window silently vanished from every sweep
    // forever — real, still-un-deposited money just disappearing is worse
    // than showing a stale-looking balance. previewFundSweep()/
    // processFundSweep() both pass $asOf = yesterday (see
    // sweepCutoffDate()) so today's own deposit isn't swept same-day; the
    // params stay optional in case something else needs the plain
    // per-account balance later.
    private function unsweptDepositBalanceSql(?string $asOf = null): string
    {
        $periodFilter = '';
        if ($asOf !== null) {
            // Period From/To is left blank by default on a Deposit row (see
            // collections-page.php's renderColDepositRow()) — a deposit with
            // no period set would otherwise vanish from every sweep (NULL
            // comparisons are never true in SQL), so fall back to the
            // deposit's own parent Collection Report's report_date here.
            // Dated by the END of the Period Covered (Period To, then Period From, then report
            // date): a Sat–Mon range like Dec 12–14 ends on a weekday and is sweepable, whereas
            // judging it by Period From (a Saturday) wrongly dropped it.
            $periodFilter = ' AND COALESCE(crd.period_to, crd.period_from, cr.report_date) <= ' . $this->str($asOf) . '
                              AND EXTRACT(DOW FROM COALESCE(crd.period_to, crd.period_from, cr.report_date)) NOT IN (0, 6)';
        }

        return "(SELECT COALESCE(SUM(crd.amount), 0) FROM fims.collection_report_deposits crd
                 JOIN fims.collection_reports cr ON cr.collection_report_id = crd.collection_report_id
                 WHERE crd.bank_account_id = ba.bank_account_id AND crd.is_swept = FALSE{$periodFilter})";
    }

    // Just "yesterday" — today's own deposit isn't included yet (same-day
    // money shouldn't be swept out from under whoever just entered it), but
    // everything un-swept before that is fair game, no matter how old.
    // An earlier version bounded this to a fixed trailing window (6 days
    // back), meant to approximate "Friday through Wednesday, excluding
    // weekends" — but a FIXED-length window that only resets when swept
    // means any un-swept deposit older than the window silently stops being
    // counted, forever, the moment a sweep gets missed for a stretch — real
    // money disappearing from view is worse than an occasional backlog.
    // Weekends are still excluded, just at the SQL level instead
    // (unsweptDepositBalanceSql()'s own DOW filter on each deposit's own
    // date), so there's no need for this to bound the start of the range.
    private function sweepCutoffDate(): string
    {
        return date('Y-m-d', strtotime('-1 day'));
    }

    public function previewFundSweep($rcId)
    {
        $rcId = trim((string) $rcId);
        $asOf = $this->sweepCutoffDate();
        $balanceSql = $this->unsweptDepositBalanceSql($asOf);
        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.bank_name,
                    {$balanceSql} AS current_balance,
                    ba.main_depository_account_id, md.account_name AS main_depository_account_name,
                    gl.account_code AS gl_account_code, gl.account_title AS gl_account_title,
                    sl.account_code AS sl_account_code, sl.account_title AS sl_account_title,
                    ba.account_code AS bank_account_code,
                    md.account_code AS main_depository_account_code, mdsl.account_code AS main_depository_sl_code
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableBankAccounts} md ON md.bank_account_id = ba.main_depository_account_id
             LEFT JOIN {$this->tableChartOfAccounts} mdsl ON mdsl.account_id = md.sl_code
             LEFT JOIN {$this->tableChartOfAccounts} gl ON gl.account_id = ba.coa_account_id
             LEFT JOIN {$this->tableChartOfAccounts} sl ON sl.account_id = ba.sl_code
             WHERE " . ($rcId === '' ? 'ba.rc_id IS NULL' : 'ba.rc_id = ' . $this->str($rcId)) . "
             ORDER BY ba.account_name",
            'DB'
        );

        return $this->ok($rows ?: []);
    }

    // The individual Deposit rows that make up one account's "Balance" in
    // previewFundSweep() above — same WHERE clause as
    // unsweptDepositBalanceSql()'s own filtered form, just returning rows
    // instead of a SUM, so the Fund Sweeping tab can show what it's about to
    // sweep instead of just the one total.
    public function getFundSweepDepositBreakdown($bankAccountId)
    {
        $bankAccountId = (int) $bankAccountId;
        $asOf = $this->sweepCutoffDate();
        $rows = App\ExecuteRowsAssociative(
            "SELECT crd.deposit_id, crd.amount, COALESCE(crd.period_to, crd.period_from, cr.report_date) AS deposit_date,
                    cr.collection_report_id, cr.collecting_office, rc.rc_code, rc.rc_name
             FROM fims.collection_report_deposits crd
             JOIN fims.collection_reports cr ON cr.collection_report_id = crd.collection_report_id
             LEFT JOIN {$this->tableResponsibilityCode} rc ON rc.rc_id = cr.rc_id
             WHERE crd.bank_account_id = {$bankAccountId} AND crd.is_swept = FALSE
               AND COALESCE(crd.period_to, crd.period_from, cr.report_date) <= " . $this->str($asOf) . "
               AND EXTRACT(DOW FROM COALESCE(crd.period_to, crd.period_from, cr.report_date)) NOT IN (0, 6)
             ORDER BY deposit_date, crd.deposit_id",
            'DB'
        );

        return $this->ok($rows ?: []);
    }

    // $accountIds, when non-empty, restricts the sweep to just those
    // bank_account_id values (still scoped to $rcId too, so a request
    // can't sweep an account outside the region it claims) — lets the
    // Fund Sweeping tab's per-row checkboxes pick which eligible accounts
    // actually get swept, instead of always sweeping every eligible
    // account in the region. No automatic/scheduled trigger exists and no
    // day gate either — this is only ever called by a logged-in user
    // clicking "Process Fund Sweep" (app/pages/fund-sweeping-page.php),
    // runs on demand, any day, as soon as they notice pending money via
    // that page's "pending (un-swept) deposits" alert. Deposits dated up
    // through yesterday are swept (see sweepCutoffDate()), weekends
    // excluded, with NO lower bound — same cutoff previewFundSweep() above
    // sums, so what's shown is what actually gets processed.
    // $bookId, when given, also creates the settlement JEV (DRAFT, via
    // DisbursementVoucherService::createStandaloneJev() — same as the
    // Collections page) per swept account — Dr Main Depository's SL/GL code,
    // Cr the swept account's — and links it onto the FTLA's jev_id.
    // FtlaService::update() skips its own settlement JEV when jev_id is
    // already set, so this never double-posts. A JEV failure keeps the FTLA
    // and is reported in 'jev_error' for that row.
    public function processFundSweep($rcId, array $accountIds = [], $bookId = null)
    {
        $userId = (int) App\CurrentUserID();
        $rcId = trim((string) $rcId);
        $asOf = $this->sweepCutoffDate();
        $balanceSql = $this->unsweptDepositBalanceSql($asOf);
        $accountIds = array_values(array_filter(array_map('intval', $accountIds)));
        $accountFilter = $accountIds ? ' AND ba.bank_account_id IN (' . implode(',', $accountIds) . ')' : '';
        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, {$balanceSql} AS current_balance, ba.main_depository_account_id,
                    COALESCE(sl.account_code, ba.account_code) AS jev_code,
                    COALESCE(mdsl.account_code, md.account_code) AS main_jev_code
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableChartOfAccounts} sl ON sl.account_id = ba.sl_code
             LEFT JOIN {$this->tableBankAccounts} md ON md.bank_account_id = ba.main_depository_account_id
             LEFT JOIN {$this->tableChartOfAccounts} mdsl ON mdsl.account_id = md.sl_code
             WHERE " . ($rcId === '' ? 'ba.rc_id IS NULL' : 'ba.rc_id = ' . $this->str($rcId)) . $accountFilter,
            'DB'
        ) ?: [];

        $ftla = new FtlaService();
        $created = [];
        $skipped = [];
        foreach ($rows as $row) {
            $amount = (float) $row['current_balance'];
            $toId = $row['main_depository_account_id'];
            if ($amount <= 0 || !$toId || (int) $toId === (int) $row['bank_account_id']) {
                $skipped[] = ['bank_account_id' => $row['bank_account_id'], 'account_name' => $row['account_name']];
                continue;
            }
            $result = $ftla->create([
                'transfer_type' => 'SETTLEMENT_TO_MAIN',
                'transfer_date' => date('Y-m-d'),
                'from_bank_account_id' => $row['bank_account_id'],
                // Also pass from_accounts (not just the scalar
                // from_bank_account_id) — the edit form's "Debit (Source)
                // Bank Account" select is only ever populated from
                // d.from_accounts (ftlm_setDebitAccounts() in
                // ftla-form.php), never from the scalar column directly.
                // Without this, from_accounts stays '[]' and the source
                // account shows untagged/empty when editing the draft.
                'from_accounts' => [['bank_account_id' => $row['bank_account_id'], 'amount' => $amount]],
                'to_bank_account_id' => $toId,
                'transfer_amount' => $amount,
                'purpose' => 'Fund Sweep — ' . $row['account_name'] . ' to Main Depository (as of ' . $asOf . ')',
                // Recording only: a sweep needs no FTLA approval round — the FTLA is created already
                // APPROVED and the settlement JEV (reviewed and posted by Accounting) carries the books.
                'status' => 'APPROVED',
                'record_only' => true,
            ], $userId);
            if ($result['success'] ?? false) {
                $fundTransferId = (int) ($result['data']['fund_transfer_id'] ?? 0);
                App\Execute(
                    "UPDATE fims.collection_report_deposits crd
                     SET is_swept = TRUE, swept_fund_transfer_id = {$fundTransferId}
                     FROM fims.collection_reports cr
                     WHERE crd.collection_report_id = cr.collection_report_id
                       AND crd.bank_account_id = {$row['bank_account_id']} AND crd.is_swept = FALSE
                       AND COALESCE(crd.period_to, crd.period_from, cr.report_date) <= " . $this->str($asOf) . "
                       AND EXTRACT(DOW FROM COALESCE(crd.period_to, crd.period_from, cr.report_date)) NOT IN (0, 6)",
                    'DB'
                );
                $entry = ['bank_account_id' => $row['bank_account_id'], 'account_name' => $row['account_name'], 'ftla_number' => $result['data']['ftla_number'] ?? null];
                if ($bookId !== null && $bookId !== '') {
                    if (!$row['jev_code'] || !$row['main_jev_code']) {
                        $entry['jev_error'] = 'A bank account has no Chart-of-Accounts code mapped.';
                    } else {
                        $jev = (new DisbursementVoucherService())->createStandaloneJev([
                            'jev_date'    => date('Y-m-d'),
                            'book_id'     => $bookId,
                            'particulars' => 'Fund Sweep — ' . $row['account_name'] . ' to Main Depository via ' . ($entry['ftla_number'] ?? ''),
                            'lines'       => [
                                ['account_code' => $row['main_jev_code'], 'debit' => $amount, 'credit' => 0, 'description' => 'Settlement — to Main Depository'],
                                ['account_code' => $row['jev_code'], 'debit' => 0, 'credit' => $amount, 'description' => 'Settlement — from swept account'],
                            ],
                        ], $userId);
                        if ($jev['success'] ?? false) {
                            $jevId = (int) $jev['data']['jev_id'];
                            App\Execute("UPDATE fims.journal_entry_vouchers SET source_module = 'TREASURY', doc_ref_no = " . $this->str((string) ($entry['ftla_number'] ?? '')) . " WHERE jev_id = {$jevId}", 'DB');
                            App\Execute("UPDATE fims.fund_transfers SET jev_id = {$jevId} WHERE fund_transfer_id = {$fundTransferId}", 'DB');
                            $entry['jev_no'] = $jev['data']['jev_no'];
                        } else {
                            $entry['jev_error'] = $jev['message'] ?? 'Could not create the JEV.';
                            if (!empty($jev['errors'])) {
                                $entry['jev_error'] .= ' ' . implode(' ', (array) $jev['errors']);
                            }
                        }
                    }
                }
                $created[] = $entry;
            } else {
                $skipped[] = ['bank_account_id' => $row['bank_account_id'], 'account_name' => $row['account_name'], 'reason' => $result['message'] ?? 'Could not create FTLA.'];
            }
        }

        return $this->ok(['created' => $created, 'skipped' => $skipped]);
    }

    // Validates a submitted GL account code against fims.chart_of_accounts — this
    // column IS a real FK (see migration "31 - jev_payment_entries_and_bank_account_code.sql"),
    // so an invalid code would otherwise fail as an opaque DB constraint error. Empty is
    // valid (no GL account tagged yet).
    private function accountCodeExists(string $accountCode): bool
    {
        return $accountCode === '' || (bool) App\ExecuteRow(
            "SELECT account_code FROM {$this->tableChartOfAccounts} WHERE account_code = " . $this->str($accountCode),
            'DB'
        );
    }

    // coa_account_id/sl_code (GL/SL two-step picker) both reference
    // chart_of_accounts.account_id — same convention as
    // fims.vendors.coa_account_id/sl_code and
    // fims.accountable_officers.coa_account_id/sl_code. Empty is valid (not
    // yet tagged).
    private function accountIdExists(string $accountId): bool
    {
        return $accountId === '' || (bool) App\ExecuteRow(
            "SELECT account_id FROM {$this->tableChartOfAccounts} WHERE account_id = " . $this->str($accountId),
            'DB'
        );
    }

    // Resolves a chart_of_accounts account_code from its account_id — used
    // for either the GL (coa_account_id) or SL (sl_code) side of the
    // two-step picker, so the legacy account_code column (still read by
    // GeneralLedgerService::postPaymentJev(), Cash Position's opening-
    // balance match, Collections' account picker, etc.) stays in sync with
    // whichever one is actually the more specific code (see store()'s own
    // comment).
    private function accountCodeForId(string $accountId): ?string
    {
        if ($accountId === '') {
            return null;
        }
        $row = App\ExecuteRow(
            "SELECT account_code FROM {$this->tableChartOfAccounts} WHERE account_id = " . $this->str($accountId),
            'DB'
        );

        return $row['account_code'] ?? null;
    }

    // ── Create ──
    public function store($data)
    {
        $accountName = trim((string) ($data['account_name'] ?? ''));
        $accountNumber = trim((string) ($data['account_number'] ?? ''));
        $bankName = trim((string) ($data['bank_name'] ?? ''));
        $status = strtoupper(trim((string) ($data['status'] ?? 'ACTIVE')));

        if ($accountName === '' || $accountNumber === '' || $bankName === '') {
            return json_encode(["success" => false, "message" => "Account Name, Account Number, and Bank Name are required."]);
        }
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'ACTIVE';
        }
        $rcId = trim((string) ($data['rc_id'] ?? ''));
        if (!$this->rcIdExists($rcId)) {
            return json_encode(["success" => false, "message" => "Select a valid Region/Office."]);
        }
        $coaAccountId = trim((string) ($data['coa_account_id'] ?? ''));
        if (!$this->accountIdExists($coaAccountId)) {
            return json_encode(["success" => false, "message" => "Select a valid GL Account."]);
        }
        $slCode = trim((string) ($data['sl_code'] ?? ''));
        if (!$this->accountIdExists($slCode)) {
            return json_encode(["success" => false, "message" => "Select a valid Sub-Ledger Account."]);
        }
        // SL, when chosen, is the more specific/leaf code this bank account
        // actually represents — account_code must reflect THAT, not the GL
        // parent it rolls up to, or every lookup keyed on account_code
        // (Cash Position's opening-balance match, Collections' picker, etc.)
        // matches the wrong, broader account.
        $accountCode = $slCode !== ''
            ? ($this->accountCodeForId($slCode) ?? '')
            : ($coaAccountId !== '' ? ($this->accountCodeForId($coaAccountId) ?? '') : trim((string) ($data['account_code'] ?? '')));
        if (!$this->accountCodeExists($accountCode)) {
            return json_encode(["success" => false, "message" => "Select a valid GL Account Code."]);
        }
        if (App\ExecuteRow("SELECT bank_account_id FROM {$this->tableBankAccounts} WHERE account_number = " . $this->str($accountNumber), 'DB')) {
            return json_encode(["success" => false, "message" => "An account with this Account Number already exists."]);
        }
        $mainDepositoryAccountId = trim((string) ($data['main_depository_account_id'] ?? ''));
        if (!$this->mainDepositoryAccountIdExists($mainDepositoryAccountId, 0)) {
            return json_encode(["success" => false, "message" => "Select a valid Main Depository account."]);
        }

        $accountType = $this->normalizeAccountType($data['account_type'] ?? '');
        $userId = (int) App\CurrentUserID();

        $isMainDepository = filter_var($data['is_main_depository'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $row = App\ExecuteRow(
            "INSERT INTO {$this->tableBankAccounts}
                (account_name, account_number, bank_name, bank_branch, account_type,
                 rc_id, account_code, coa_account_id, sl_code, is_main_depository,
                 main_depository_account_id, status, is_active, date_opened,
                 last_transaction_date, created_by)
             VALUES (
                " . $this->str($accountName) . ', ' . $this->str($accountNumber) . ', ' . $this->str($bankName) . ', '
                . $this->strOrNull($data['bank_branch'] ?? null) . ', ' . $this->strOrNull($accountType) . ', '
                . $this->strOrNull($rcId) . ', ' . $this->strOrNull($accountCode) . ', ' . $this->strOrNull($coaAccountId) . ', '
                . $this->strOrNull($slCode) . ', ' . ($isMainDepository ? 'TRUE' : 'FALSE') . ', '
                . $this->strOrNull($mainDepositoryAccountId) . ', '
                . $this->str($status) . ', ' . ($status === 'ACTIVE' ? 'TRUE' : 'FALSE') . ', '
                . $this->dateOrNull($data['date_opened'] ?? null) . ', ' . $this->dateOrNull($data['last_transaction_date'] ?? null)
                . ", {$userId})
             RETURNING bank_account_id",
            'DB'
        );
        $accountId = (int) $row['bank_account_id'];

        $this->writeAuditLog($accountId, 'CREATE', null, $this->fetchAccount($accountId), $userId);

        return $this->ok(['bank_account_id' => $accountId]);
    }

    // ── Update ──
    public function update($id, $data)
    {
        $accountId = (int) $id;
        $before = $this->fetchAccount($accountId);
        if (!$before) {
            return json_encode(["success" => false, "message" => "Bank account not found."]);
        }

        $accountName = trim((string) ($data['account_name'] ?? ''));
        $accountNumber = trim((string) ($data['account_number'] ?? ''));
        $bankName = trim((string) ($data['bank_name'] ?? ''));
        $status = strtoupper(trim((string) ($data['status'] ?? 'ACTIVE')));

        if ($accountName === '' || $accountNumber === '' || $bankName === '') {
            return json_encode(["success" => false, "message" => "Account Name, Account Number, and Bank Name are required."]);
        }
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'ACTIVE';
        }
        $rcId = trim((string) ($data['rc_id'] ?? ''));
        if (!$this->rcIdExists($rcId)) {
            return json_encode(["success" => false, "message" => "Select a valid Region/Office."]);
        }
        $coaAccountId = trim((string) ($data['coa_account_id'] ?? ''));
        if (!$this->accountIdExists($coaAccountId)) {
            return json_encode(["success" => false, "message" => "Select a valid GL Account."]);
        }
        $slCode = trim((string) ($data['sl_code'] ?? ''));
        if (!$this->accountIdExists($slCode)) {
            return json_encode(["success" => false, "message" => "Select a valid Sub-Ledger Account."]);
        }
        // See store()'s own comment — SL (when chosen) is the specific code,
        // not the GL parent it rolls up to.
        $accountCode = $slCode !== ''
            ? ($this->accountCodeForId($slCode) ?? '')
            : ($coaAccountId !== '' ? ($this->accountCodeForId($coaAccountId) ?? '') : trim((string) ($data['account_code'] ?? '')));
        if (!$this->accountCodeExists($accountCode)) {
            return json_encode(["success" => false, "message" => "Select a valid GL Account Code."]);
        }
        $dupe = App\ExecuteRow(
            "SELECT bank_account_id FROM {$this->tableBankAccounts}
             WHERE account_number = " . $this->str($accountNumber) . " AND bank_account_id <> {$accountId}",
            'DB'
        );
        if ($dupe) {
            return json_encode(["success" => false, "message" => "Another account already uses this Account Number."]);
        }
        $mainDepositoryAccountId = trim((string) ($data['main_depository_account_id'] ?? ''));
        if (!$this->mainDepositoryAccountIdExists($mainDepositoryAccountId, $accountId)) {
            return json_encode(["success" => false, "message" => "Select a valid Main Depository account."]);
        }

        $accountType = $this->normalizeAccountType($data['account_type'] ?? '');
        $userId = (int) App\CurrentUserID();
        $isMainDepository = filter_var($data['is_main_depository'] ?? false, FILTER_VALIDATE_BOOLEAN);

        App\Execute(
            "UPDATE {$this->tableBankAccounts} SET
                account_name = " . $this->str($accountName) . ",
                account_number = " . $this->str($accountNumber) . ",
                bank_name = " . $this->str($bankName) . ",
                bank_branch = " . $this->strOrNull($data['bank_branch'] ?? null) . ",
                account_type = " . $this->strOrNull($accountType) . ",
                rc_id = " . $this->strOrNull($rcId) . ",
                account_code = " . $this->strOrNull($accountCode) . ",
                coa_account_id = " . $this->strOrNull($coaAccountId) . ",
                sl_code = " . $this->strOrNull($slCode) . ",
                is_main_depository = " . ($isMainDepository ? 'TRUE' : 'FALSE') . ",
                main_depository_account_id = " . $this->strOrNull($mainDepositoryAccountId) . ",
                status = " . $this->str($status) . ",
                is_active = " . ($status === 'ACTIVE' ? 'TRUE' : 'FALSE') . ",
                date_opened = " . $this->dateOrNull($data['date_opened'] ?? null) . ",
                last_transaction_date = " . $this->dateOrNull($data['last_transaction_date'] ?? null) . ",
                updated_at = CURRENT_TIMESTAMP
             WHERE bank_account_id = {$accountId}",
            'DB'
        );

        $this->writeAuditLog($accountId, 'UPDATE', $before, $this->fetchAccount($accountId), $userId);

        return $this->ok(['bank_account_id' => $accountId]);
    }

    // ── Quick GL/SL account tag ──
    public function tagAccountCode($id, $data)
    {
        $accountId = (int) $id;
        $coaAccountId = trim((string) ($data['coa_account_id'] ?? ''));
        if (!$this->accountIdExists($coaAccountId)) {
            return json_encode(["success" => false, "message" => "Select a valid GL Account."]);
        }
        $slCode = trim((string) ($data['sl_code'] ?? ''));
        if (!$this->accountIdExists($slCode)) {
            return json_encode(["success" => false, "message" => "Select a valid Sub-Ledger Account."]);
        }
        // See store()'s own comment — SL (when chosen) is the specific code,
        // not the GL parent it rolls up to.
        $accountCode = $slCode !== '' ? ($this->accountCodeForId($slCode) ?? '') : ($coaAccountId !== '' ? ($this->accountCodeForId($coaAccountId) ?? '') : '');
        $before = $this->fetchAccount($accountId);
        if (!$before) {
            return json_encode(["success" => false, "message" => "Bank account not found."]);
        }

        $userId = (int) App\CurrentUserID();
        App\Execute(
            "UPDATE {$this->tableBankAccounts}
             SET account_code = " . $this->strOrNull($accountCode) . ",
                 coa_account_id = " . $this->strOrNull($coaAccountId) . ",
                 sl_code = " . $this->strOrNull($slCode) . ",
                 updated_at = CURRENT_TIMESTAMP
             WHERE bank_account_id = {$accountId}",
            'DB'
        );

        $this->writeAuditLog($accountId, 'UPDATE', $before, $this->fetchAccount($accountId), $userId);

        return $this->ok(['bank_account_id' => $accountId]);
    }

    // ── Status change ──
    public function changeStatus($id, $data)
    {
        $accountId = (int) $id;
        $status = strtoupper(trim((string) ($data['status'] ?? '')));
        if (!in_array($status, self::STATUSES, true)) {
            return json_encode(["success" => false, "message" => "Invalid status."]);
        }
        $before = $this->fetchAccount($accountId);
        if (!$before) {
            return json_encode(["success" => false, "message" => "Bank account not found."]);
        }

        $userId = (int) App\CurrentUserID();
        App\Execute(
            "UPDATE {$this->tableBankAccounts}
             SET status = " . $this->str($status) . ", is_active = " . ($status === 'ACTIVE' ? 'TRUE' : 'FALSE') . ",
                 updated_at = CURRENT_TIMESTAMP
             WHERE bank_account_id = {$accountId}",
            'DB'
        );

        $this->writeAuditLog($accountId, 'STATUS_CHANGE', $before, $this->fetchAccount($accountId), $userId);

        return $this->ok(['bank_account_id' => $accountId, 'status' => $status]);
    }

    private function writeAuditLog(int $accountId, string $action, ?array $before, ?array $after, int $userId): void
    {
        App\Execute(
            "INSERT INTO {$this->tableAuditLog} (bank_account_id, action, before_data, after_data, performed_by)
             VALUES ({$accountId}, " . $this->str($action) . ', '
                . ($before !== null ? $this->str(json_encode($before)) . '::jsonb' : 'NULL') . ', '
                . ($after !== null ? $this->str(json_encode($after)) . '::jsonb' : 'NULL')
                . ", {$userId})",
            'DB'
        );
    }

    // ── Dormancy alerts ──
    public function getDormancyAlerts()
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT bank_account_id, account_name, account_number, bank_name, last_transaction_date,
                    (CURRENT_DATE - last_transaction_date)::int AS days_inactive
             FROM {$this->tableBankAccounts}
             WHERE status = 'ACTIVE'
               AND last_transaction_date IS NOT NULL
               AND last_transaction_date <= CURRENT_DATE - INTERVAL '300 days'
               AND last_transaction_date >  CURRENT_DATE - INTERVAL '365 days'
             ORDER BY last_transaction_date",
            'DB'
        );

        return $this->ok($rows);
    }

    // ── Lookups ──
    public function getResponsibilityCenters()
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT rc_id, rc_code, rc_name
             FROM {$this->tableResponsibilityCode}
             WHERE status = 'Active'
             ORDER BY rc_code",
            'DB'
        );

        return $this->ok($rows);
    }

}
