<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * General Ledger posting (fims.general_ledger) — the step after
 * DisbursementVoucherService::saveJournalEntry() prepares a balanced Journal
 * Entry Voucher: once the DV it belongs to is approved on the Accounting side
 * (FOR_ACCOUNTING -> FOR_TREASURY), the JEV itself is approved/posted and its
 * lines are written to the General Ledger. Subsidiary Ledger breakdown
 * (sl_code/sl_detail_id) and Responsibility Center (rc_id) are carried
 * straight over from the JEV line — no separate SL posting step.
 *
 * Call sites (both inside DisbursementVoucherService::changeStatus(), in the
 * same DB transaction as the status_id update — see that method):
 *   - postJev()   on FOR_ACCOUNTING -> FOR_TREASURY. Idempotent: a JEV already
 *                 POSTED is a no-op, not a duplicate (post-once, enforced by a
 *                 partial unique index on general_ledger.jev_line_id WHERE
 *                 reversed_gl_id IS NULL — see "01 - fims/01 - table/38").
 *   - reverseJev() on FOR_TREASURY -> CANCELLED (the only transition in
 *                 DisbursementVoucherService::TRANSITIONS where a DV can be
 *                 cancelled after its JEV was already posted — RELEASED is
 *                 terminal, nothing moves out of it). Never deletes a posted
 *                 row; inserts an offsetting entry instead (debit/credit
 *                 swapped), same "never delete, link instead" convention
 *                 fims.check_cancellations.replacement_check_id already uses.
 *
 * Four separate reporting modules, all read-only, all built on top of fims.general_ledger /
 * fims.v_journals / fims.v_trial_balance (see "01 - fims/05 - views/01") — each its own page
 * (app/pages/{journals,general-ledger,subsidiary-ledger,trial-balance}-page.php):
 *   - fetchJournals()         Journals (GJ — General Journal) — the book of original entry, every
 *                             posted line in chronological order, grouped by JEV. Filterable, paged.
 *   - fetchGeneralLedger()    General Ledger — pick ONE account, see every posting to it in
 *                             order with a running balance (debit-normal or credit-normal per
 *                             DEBIT_NORMAL_TYPES, not just a raw debit-minus-credit number).
 *   - fetchSubsidiaryLedger() Subsidiary Ledger — the same ledger-card idea as General Ledger,
 *                             but keyed by an SL account — a child fims.chart_of_accounts row
 *                             (parent_account_id IS NOT NULL) under a control account — instead
 *                             of a top-level GL account. e.g. one vendor's Accounts Payable
 *                             sub-ledger, added via the Chart of Accounts page's "Add Sub-Ledger"
 *                             action. fims.sl_masters/sl_details are a retired, unrelated table —
 *                             not used here.
 *   - fetchTrialBalance()     Trial Balance — total debit/credit per account, as of now.
 *
 * Three more special-journal tabs sit alongside GJ on the Journals page, each sourced from its own
 * standalone table rather than fims.general_ledger (a payment-method/collection record shouldn't
 * need the GL posting pipeline to know about it — see "01 - table/39"/"40" for why):
 *   - fetchCkdj()  Check Disbursements Journal — every fims.checks row, joined back to the DV/JEV
 *                  it pays (dv_number is a soft reference, same as fims.checks itself uses).
 *   - fetchAdadj() Advice to Debit Account Disbursement Journal — same idea as CKDJ, sourced from
 *                  fims.ada_releases instead of fims.checks (a payment released via bank advice,
 *                  not a physical check).
 *   - fetchCrdj()  Cash Receipts Journal — every fims.official_receipts row (collecting officer's
 *                  collections, one row per credited account via official_receipt_lines) — not
 *                  itself posted to the GL; a later JEV journalizes the eventual bank deposit.
 */
class GeneralLedgerService
{
    private string $table         = 'fims.general_ledger';
    private string $tableJev      = 'fims.journal_entry_vouchers';
    private string $tableJevLines = 'fims.journal_entry_voucher_lines';
    private string $tableSettingsStatus = 'fims.settings_status';
    private string $tableViewJournals     = 'fims.v_journals';
    private string $tableViewTrialBalance = 'fims.v_trial_balance';
    private string $tableCoa        = 'fims.chart_of_accounts';
    private string $tableDv               = 'fims.disbursement_vouchers';
    private string $tableChecks           = 'fims.checks';
    private string $tableRc               = 'fims.responsibility_code';
    private string $tableUsers            = 'uac.users';
    private string $tableBankAccounts     = 'fims.bank_accounts';
    private string $tableAdaReleases      = 'fims.ada_releases';
    private string $tableOfficialReceipts      = 'fims.official_receipts';
    private string $tableOfficialReceiptLines  = 'fims.official_receipt_lines';

    // Accounts with these account_type values increase with a DEBIT (so running balance =
    // cumulative debit - cumulative credit); everything else (Liability/Equity/Revenue) increases
    // with a CREDIT (running balance = cumulative credit - cumulative debit). Used by
    // fetchGeneralLedger()/fetchSubsidiaryLedger() to sign the running balance the normal
    // accounting way instead of just showing a raw debit-minus-credit number.
    private const DEBIT_NORMAL_TYPES = ['Asset', 'Expense'];

    private const STATUS_FOR = 'journal_entry_voucher';

    /**
     * Looked up by name each time rather than hardcoding an id — same reasoning as
     * DisbursementVoucherService::getStatusIdByName(): a seed row's id depends on insert order,
     * which isn't guaranteed stable across environments/re-seeds.
     */
    private function getStatusIdByName(string $name): ?int
    {
        $row = App\ExecuteRow(
            "SELECT id FROM {$this->tableSettingsStatus} WHERE status_for = " . $this->str(self::STATUS_FOR) . ' AND name = ' . $this->str($name),
            'DB'
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    /**
     * Closed-period guard: once a CLOSING JEV is POSTED for a fiscal year/book, nothing else may
     * be posted to (or reversed out of) that year/book — otherwise Revenue/Expense balances
     * reappear after the year was zeroed, and the carried-forward Opening Balance goes stale.
     * The CLOSING JEV itself is exempt (its own post and its own reversal), so Closing and its
     * Reverse button keep working. To post into a closed year, reverse the Closing Entry first.
     *
     * @param array $jev needs fiscal_yr, book_id, jev_classification
     * @return array|null a failure result to return as-is, or null when posting is allowed
     */
    private function closedPeriodError(array $jev): ?array
    {
        if (($jev['jev_classification'] ?? '') === 'CLOSING' || empty($jev['fiscal_yr']) || empty($jev['book_id'])) {
            return null;
        }

        $closing = App\ExecuteRow(
            "SELECT cj.jev_no FROM {$this->tableJev} cj
             JOIN {$this->tableSettingsStatus} cst ON cst.id = cj.status_id
             WHERE cj.fiscal_yr = " . (int) $jev['fiscal_yr'] . '
               AND cj.book_id = ' . (int) $jev['book_id'] . "
               AND cj.jev_classification = 'CLOSING'
               AND cst.name = 'POSTED'
             LIMIT 1",
            'DB'
        );
        if (!$closing) {
            return null;
        }

        return [
            'success' => false,
            'message' => "Fiscal year {$jev['fiscal_yr']} is closed for this book (Closing Entry {$closing['jev_no']}). "
                . 'No entries can be posted or reversed in it. An administrator must reverse the Closing Entry first.',
        ];
    }

    /**
     * Posts a balanced, prepared JEV to the General Ledger and flips it DRAFT -> APPROVED -> POSTED.
     * No status/balance check here — the caller (DisbursementVoucherService::changeStatus(), the
     * FOR_ACCOUNTING -> FOR_TREASURY transition) already requires a balanced JEV before calling
     * this; this method only owns the posting itself. Expects to run inside the caller's own open
     * transaction (same "no transaction management here, the caller owns it" convention as
     * DisbursementVoucherService::persistJournalEntry()).
     *
     * Idempotent: if the JEV is already POSTED, this is a no-op success (not an error) — a retried
     * call, or changeStatus() being called twice for any reason, can't double-post.
     * Refused (see closedPeriodError()) when the JEV's fiscal year/book already has a POSTED Closing Entry.
     */
    public function postJev(int $jevId, int $userId): array
    {
        $jev = App\ExecuteRow(
            "SELECT jev.jev_id, jev.jev_no, jev.jev_date, jev.fiscal_yr, jev.book_id, jev.jev_classification, jev.source_module, jev.doc_ref_no, jev.status_id, st.name AS status
             FROM {$this->tableJev} jev
             LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE jev.jev_id = {$jevId}",
            'DB'
        );
        if (!$jev) {
            return ['success' => false, 'message' => "Journal Entry Voucher #{$jevId} not found."];
        }
        if ($jev['status'] === 'POSTED') {
            return ['success' => true, 'message' => 'Journal Entry Voucher already posted.', 'data' => ['jev_id' => $jevId, 'status' => 'POSTED']];
        }
        if ($closed = $this->closedPeriodError($jev)) {
            return $closed;
        }

        try {   // an Infrastructure JEV's WIP / CIP / permanent-account lines carry the project code into the ledger
            (new InfraIarService())->stampProjectCodeForJev($jevId);
        } catch (\Throwable $e) {
            App\LogError('postJev project_code ' . $e->getMessage());
        }
        $lines = App\ExecuteRows(
            "SELECT jevl_id, account_code, sl_code, sl_detail_id, rc_id, project_code, debit, credit, description
             FROM {$this->tableJevLines} WHERE jev_id = {$jevId} ORDER BY line_number",
            'DB'
        ) ?: [];
        if (count($lines) < 2) {
            return ['success' => false, 'message' => "Journal Entry Voucher {$jev['jev_no']} has no lines to post."];
        }

        $uid = $userId > 0 ? (string) $userId : 'NULL';

        // A MANUAL Opening Balance submission's JEV, now reaching POSTED at the end of the
        // standalone JEV review chain. Record-only (see OpeningBalanceService's own docblock): its
        // figures reach the reports through fims.opening_balances, never fims.general_ledger — a GL
        // posting on top would count them twice. recordOpeningBalancesFromJev() writes those rows
        // instead of the insert loop below.
        if ($jev['jev_classification'] === 'OPENING') {
            $recorded = (new OpeningBalanceService())->recordOpeningBalancesFromJev(
                $jevId, (int) $jev['fiscal_yr'], (int) $jev['book_id'], $lines, $userId
            );
            if (!$recorded['success']) {
                return $recorded;
            }
        } else {
            foreach ($lines as $line) {
                // Post-once guard: a line already in general_ledger (e.g. a retried call) is skipped,
                // not re-inserted — jev_line_id is UNIQUE, so this WHERE NOT EXISTS is belt-and-braces
                // against the same race the UNIQUE constraint itself already blocks.
                App\Execute(
                    "INSERT INTO {$this->table}
                        (jev_id, jev_line_id, account_code, sl_code, sl_detail_id, rc_id, project_code, fiscal_yr, book_id, source_module, doc_ref_no,
                         debit, credit, reference_no, description, posted_by, posting_date)
                     SELECT {$jevId}, " . (int) $line['jevl_id'] . ', '
                        . $this->str($line['account_code']) . ', '
                        . $this->strOrNull($line['sl_code']) . ', '
                        . $this->intOrNull($line['sl_detail_id']) . ', '
                        . $this->strOrNull($line['rc_id']) . ', '
                        . $this->strOrNull($line['project_code'] ?? null) . ', '   // the project of an Infrastructure WIP / CIP / permanent-account line
                        . $this->intOrNull($jev['fiscal_yr']) . ', '
                        . $this->intOrNull($jev['book_id']) . ', '
                        . $this->strOrNull($jev['source_module']) . ', '
                        . $this->strOrNull($jev['doc_ref_no']) . ', '
                        . (float) $line['debit'] . ', ' . (float) $line['credit'] . ', '
                        . $this->str($jev['jev_no']) . ', '
                        . $this->strOrNull($line['description']) . ', ' . $uid . ', '
                        // The ledger entry belongs on the JEV's own date (e.g. a collection dated 11/18 posted on
                        // 11/28 still reads 11/18), not the day it happened to be posted — the column's
                        // CURRENT_DATE default was dating every posting "today". Falls back to it only if the
                        // JEV has no date.
                        . ($jev['jev_date'] ? $this->str($jev['jev_date']) . '::date' : 'CURRENT_DATE') . "
                     WHERE NOT EXISTS (SELECT 1 FROM {$this->table} WHERE jev_line_id = " . (int) $line['jevl_id'] . ' AND reversed_gl_id IS NULL)',
                    'DB'
                );
            }
        }

        $postedId = $this->getStatusIdByName('POSTED');
        if ($postedId === null) {
            return ['success' => false, 'message' => "Status 'POSTED' is not configured in fims.settings_status for journal entry vouchers."];
        }
        App\Execute(
            "UPDATE {$this->tableJev} SET status_id = {$postedId}, posted_by = {$uid}, posted_at = CURRENT_TIMESTAMP
             WHERE jev_id = {$jevId}",
            'DB'
        );

        // A bank reconciliation's adjusting JEV: mark its Cash in Bank line cleared. Never lets this fail the post.
        try {
            (new BankReconciliationService())->onJevPosted($jevId, (int) $userId);
        } catch (\Throwable $e) {
            App\LogError('GeneralLedgerService::postJev -> BankReconciliationService::onJevPosted ' . $e->getMessage());
        }

        return ['success' => true, 'message' => "Journal Entry Voucher {$jev['jev_no']} posted to the General Ledger.", 'data' => ['jev_id' => $jevId, 'status' => 'POSTED']];
    }

    /**
     * Reverses a POSTED JEV: one offsetting fims.general_ledger row per original line (debit and
     * credit swapped, reversed_gl_id pointing at the row it reverses), and flips the JEV to
     * REVERSED. Original rows are never touched/deleted — same "never delete, link instead"
     * convention as fims.check_cancellations.replacement_check_id. A no-op (not an error) if the
     * JEV isn't currently POSTED — nothing to reverse. Expects to run inside the caller's own open
     * transaction, same convention as postJev().
     */
    public function reverseJev(int $jevId, int $userId): array
    {
        $jev = App\ExecuteRow(
            "SELECT jev.jev_id, jev.jev_no, jev.fiscal_yr, jev.book_id, jev.jev_classification, st.name AS status
             FROM {$this->tableJev} jev
             LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE jev.jev_id = {$jevId}",
            'DB'
        );
        if (!$jev) {
            return ['success' => false, 'message' => "Journal Entry Voucher #{$jevId} not found."];
        }
        if ($jev['status'] !== 'POSTED') {
            return ['success' => true, 'message' => 'Journal Entry Voucher is not posted — nothing to reverse.', 'data' => ['jev_id' => $jevId, 'status' => $jev['status']]];
        }
        // A record-only Opening Balance JEV (alter 93) was never written to the GL — its figures live in
        // fims.opening_balances, which is locked once submitted. Reversing it here would change nothing on the books.
        if ($jev['jev_classification'] === 'OPENING'
            && (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} WHERE jev_id = {$jevId}", 'DB') === 0) {
            return ['success' => false, 'message' => "Journal Entry Voucher {$jev['jev_no']} is an Opening Balance record and cannot be reversed — the opening balance it records is locked."];
        }
        if ($closed = $this->closedPeriodError($jev)) {
            return $closed;
        }

        $postedRows = App\ExecuteRows(
            "SELECT gl_id, jev_line_id, account_code, sl_code, sl_detail_id, rc_id, project_code, fiscal_yr, book_id, source_module, doc_ref_no, debit, credit
             FROM {$this->table} WHERE jev_id = {$jevId} AND reversed_gl_id IS NULL",
            'DB'
        ) ?: [];

        $uid = $userId > 0 ? (string) $userId : 'NULL';

        foreach ($postedRows as $row) {
            App\Execute(
                "INSERT INTO {$this->table}
                    (jev_id, jev_line_id, account_code, sl_code, sl_detail_id, rc_id, project_code, fiscal_yr, book_id, source_module, doc_ref_no,
                     debit, credit, reference_no, description, reversed_gl_id, posted_by)
                 VALUES ({$jevId}, " . (int) $row['jev_line_id'] . ', ' . $this->str($row['account_code']) . ', '
                    . $this->strOrNull($row['sl_code']) . ', '
                    . $this->intOrNull($row['sl_detail_id']) . ', '
                    . $this->strOrNull($row['rc_id']) . ', '
                    . $this->strOrNull($row['project_code'] ?? null) . ', '
                    . $this->intOrNull($row['fiscal_yr']) . ', '
                    . $this->intOrNull($row['book_id']) . ', '
                    . $this->strOrNull($row['source_module']) . ', '
                    . $this->strOrNull($row['doc_ref_no']) . ', '
                    . (float) $row['credit'] . ', ' . (float) $row['debit'] . ', ' // swapped
                    . $this->str($jev['jev_no'] . '-REV') . ', '
                    . $this->str("Reversal of GL #{$row['gl_id']}") . ', ' . (int) $row['gl_id'] . ', ' . $uid . ')',
                'DB'
            );
        }

        $reversedId = $this->getStatusIdByName('REVERSED');
        if ($reversedId === null) {
            return ['success' => false, 'message' => "Status 'REVERSED' is not configured in fims.settings_status for journal entry vouchers."];
        }
        App\Execute("UPDATE {$this->tableJev} SET status_id = {$reversedId} WHERE jev_id = {$jevId}", 'DB');

        return ['success' => true, 'message' => "Journal Entry Voucher {$jev['jev_no']} reversed.", 'data' => ['jev_id' => $jevId, 'status' => 'REVERSED']];
    }

    /**
     * PREPARES (does not post) the PAYMENT entry a released DV's check/ADA represents — the entry that
     * settles the Accounts Payable balance Accounting's SETUP JEV created, and credits Cash. This is
     * ACCOUNTING's job, never Treasury's: it is called from DisbursementVoucherService::preparePaymentJev()
     * (the "Prepare Payment JEV" action an Accounting preparer takes on a released DV), NOT from the
     * Treasury check-release flow.
     *
     * The PAYMENT JEV is created at FOR_SECTION_CHIEF (prepared by Accounting, awaiting Section Chief
     * review) — it is NOT written to the General Ledger here. It then runs the JEV review chain
     * (Section Chief -> Division Manager -> Department Manager) and only the Department Manager's
     * approval posts it (DisbursementVoucherService::changeJevStatus() -> postJev()). Until then,
     * Accounts Payable stays open on the books.
     *
     * A no-op (not an error) if the DV's SETUP JEV never routed through Accounts Payable
     * (self::AP_ACCOUNT_CODE) at all — e.g. a DV whose JEV credited Cash directly instead of AP (see
     * "09 - gl_sl_demo_postings.sql"'s GLDEMO-0002) has nothing left to settle; the obligation was
     * already fully recorded against Cash at setup time.
     *
     * Creates a second, distinct journal_entry_vouchers row (jev_type = 'PAYMENT', same dv_id —
     * see "03 - alter_table/31" for why dv_id is no longer unique) rather than editing the SETUP
     * JEV, so Journals/CKDJ keep a clean, separate JEV number per source document, same as the
     * illustrated JEV-0002 (ACCOUNTING, setup) / JEV-0003 (TREASURY, payment) pair.
     */
    private const AP_ACCOUNT_CODE = '2-01-01-010'; // Accounts Payable — same hardcoded control account app/pages/voucher/{form,readone}.php's auto "Net Amount Payable" line already uses
    private const DUE_TO_EMPLOYEES_CODE = '2-01-01-020'; // Due to Officers and Employees — the payroll DV's net pay payable (PayrollManagementService), settled the same way

    public function createPaymentJev(int $dvId, int $bankAccountId, float $amount, string $docRefNo, int $userId): array
    {
        // The monthly BIR Remittance DV (Remittance List page) is paid by bank transfer through its own "Remit" step, which files BIR's receipt and proof with the payment
        // (RemittanceListService::remit(), the only caller that sets $remitting) — never by a check prepared in Check Preparation.
        if (!RemittanceListService::$remitting && (new RemittanceListService())->isRemittanceDv($dvId)) {
            return ['success' => false, 'message' => 'This is a BIR remittance DV — Treasury remits it from the Remittance List page (Remit), not through Check Preparation.'];
        }

        $setupJev = App\ExecuteRow(
            "SELECT jev_id, jev_no, fiscal_yr, book_id
             FROM {$this->tableJev}
             WHERE dv_id = {$dvId} AND jev_type = 'SETUP'",
            'DB'
        );
        if (!$setupJev) {
            return ['success' => false, 'message' => "Disbursement Voucher #{$dvId} has no posted Journal Entry Voucher to settle."];
        }

        // Matches the control account itself (self::AP_ACCOUNT_CODE) OR one of its SL sub-ledger
        // children (e.g. a vendor's own fims.vendors.coa_account_id under it, see
        // voucher/{form,readone}.php's "Net Amount Payable" line) — same single-level
        // parent_account_id convention GeneralLedgerService::fetchSubsidiaryLedger() already uses.
        $apLine = App\ExecuteRow(
            "SELECT jl.account_code, jl.sl_code, jl.sl_detail_id, jl.rc_id
             FROM {$this->tableJevLines} jl
             JOIN {$this->tableCoa} c ON c.account_code = jl.account_code
             LEFT JOIN {$this->tableCoa} p ON p.account_id = c.parent_account_id
             WHERE jl.jev_id = " . (int) $setupJev['jev_id'] . '
               AND jl.credit > 0
               AND (jl.account_code IN (' . $this->str(self::AP_ACCOUNT_CODE) . ', ' . $this->str(self::DUE_TO_EMPLOYEES_CODE) . ')
                    OR p.account_code IN (' . $this->str(self::AP_ACCOUNT_CODE) . ', ' . $this->str(self::DUE_TO_EMPLOYEES_CODE) . '))
             ORDER BY jl.line_number LIMIT 1',
            'DB'
        );
        if (!$apLine) {
            // Nothing routed through Accounts Payable — e.g. already paid straight out of Cash at
            // setup time. Not an error; there's simply no payment entry to post.
            return ['success' => true, 'message' => 'Nothing to settle — the Journal Entry did not route through Accounts Payable.', 'data' => ['posted' => false]];
        }

        // sl_coa.account_code: the bank account's OWN Cash sub-ledger (fims.bank_accounts.sl_code ->
        // a chart_of_accounts child row, e.g. "1-01-02-010-01" — set up via Bank Management's own
        // GL/SL two-step picker, same convention as fims.vendors.sl_code) when one is configured,
        // instead of the bare account_code — same "credit the account that actually has a
        // subsidiary ledger" reasoning the Accounts Payable debit line above already follows.
        $bank = App\ExecuteRow(
            "SELECT ba.account_code, ba.account_name, sl_coa.account_code AS sl_account_code
             FROM {$this->tableBankAccounts} ba
             LEFT JOIN {$this->tableCoa} sl_coa ON sl_coa.account_id = ba.sl_code
             WHERE ba.bank_account_id = {$bankAccountId}",
            'DB'
        );
        if (!$bank || !$bank['account_code']) {
            return ['success' => false, 'message' => $bank
                ? "Bank account '{$bank['account_name']}' has no Chart-of-Accounts Cash account mapped — configure it before releasing checks against it."
                : "Bank account #{$bankAccountId} not found."];
        }
        $bankCreditAccountCode = $bank['sl_account_code'] ?: $bank['account_code'];

        // Created at FOR_SECTION_CHIEF: Accounting has prepared it, it now awaits Section Chief review.
        $startId = $this->getStatusIdByName('FOR_SECTION_CHIEF');
        if ($startId === null) {
            return ['success' => false, 'message' => "Status 'FOR_SECTION_CHIEF' is not configured in fims.settings_status for journal entry vouchers."];
        }

        $jevNo = $this->nextJevNumber(date('Y-m-d'));
        $uid   = $userId > 0 ? (string) $userId : 'NULL';
        $row   = App\ExecuteRow(
            "INSERT INTO {$this->tableJev}
                (jev_no, dv_id, fiscal_yr, book_id, jev_type, source_module, doc_ref_no, particulars, total_debit, total_credit, status_id, created_by)
             VALUES (" . $this->str($jevNo) . ", {$dvId}, " . $this->intOrNull($setupJev['fiscal_yr']) . ', '
                . $this->intOrNull($setupJev['book_id']) . ", 'PAYMENT', 'TREASURY', " . $this->str($docRefNo) . ', '
                . $this->str("Payment via {$docRefNo}") . ', '
                . (float) $amount . ', ' . (float) $amount . ", {$startId}, {$uid})
             RETURNING jev_id",
            'DB'
        );
        $jevId = (int) $row['jev_id'];

        // Debits the SAME account the SETUP JEV actually credited — the control account itself, or
        // a vendor's own SL sub-ledger account under it — never the hardcoded control code, or a
        // vendor with its own SL account would settle against the wrong ledger (control account
        // debited, vendor's SL balance left outstanding forever).
        App\Execute(
            "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description, sl_code, sl_detail_id, rc_id)
             VALUES ({$jevId}, 1, " . $this->str($apLine['account_code']) . ', ' . (float) $amount . ', 0, '
                . $this->str("Payment via {$docRefNo}") . ', '
                . $this->strOrNull($apLine['sl_code']) . ', ' . $this->intOrNull($apLine['sl_detail_id']) . ', '
                . $this->strOrNull($apLine['rc_id']) . ')',
            'DB'
        );
        App\Execute(
            "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description)
             VALUES ({$jevId}, 2, " . $this->str($bankCreditAccountCode) . ', 0, ' . (float) $amount . ', '
                . $this->str("Payment via {$docRefNo}") . ')',
            'DB'
        );

        return ['success' => true, 'message' => "Payment Journal Entry Voucher {$jevNo} prepared — now in review (Section Chief → Division Manager → Department Manager posts).", 'data' => ['jev_id' => $jevId, 'jev_no' => $jevNo, 'posted' => false]];
    }

    /**
     * Same numbering scheme as DisbursementVoucherService::nextJevNumber() (kept as a separate
     * private copy, same "small SQL helpers duplicated per service" convention as str()/strOrNull()
     * below) — PAYMENT JEVs share the same JEV-YY-MM-#### sequence as SETUP ones, just a later
     * number for the same month.
     */
    private function nextJevNumber(string $jevDate): string
    {
        $prefix = 'JEV-' . substr($jevDate, 2, 2) . '-' . substr($jevDate, 5, 2) . '-';
        $max    = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(jev_no FROM '[0-9]+$') AS INTEGER)), 0)
             FROM {$this->tableJev}
             WHERE jev_no LIKE " . $this->str($prefix . '%') . " AND jev_no ~ '-[0-9]+$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** fims.v_journals, paged and optionally filtered by fiscal year / book / account code / DV / JEV number. */
    public function fetchJournals(?int $page = null, int $limit = 10, array $filters = []): array
    {
        try {
            $where = ['1=1'];
            if (!empty($filters['fiscal_yr']) && ctype_digit((string) $filters['fiscal_yr'])) {
                $where[] = 'fiscal_yr = ' . (int) $filters['fiscal_yr'];
            }
            if (!empty($filters['book_id']) && ctype_digit((string) $filters['book_id'])) {
                $where[] = 'book_id = ' . (int) $filters['book_id'];
            }
            if (!empty($filters['account_code'])) {
                $where[] = 'account_code = ' . $this->str($filters['account_code']);
            }
            if (!empty($filters['jev_no'])) {
                $where[] = 'jev_no = ' . $this->str($filters['jev_no']);
            }
            if (!empty($filters['dv_no'])) {
                $where[] = 'dv_no = ' . $this->str($filters['dv_no']);
            }
            if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'])) {
                $where[] = 'posting_date >= ' . $this->str($filters['date_from']);
            }
            if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'])) {
                $where[] = 'posting_date <= ' . $this->str($filters['date_to']);
            }
            $whereSql = implode(' AND ', $where);

            if ($page === null) {
                $data = App\ExecuteRows("SELECT * FROM {$this->tableViewJournals} WHERE {$whereSql}", 'DB');

                return ['success' => true, 'data' => $data ?: []];
            }

            $limit  = max(1, $limit);
            $offset = (max(1, $page) - 1) * $limit;
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableViewJournals} WHERE {$whereSql}", 'DB');
            $data   = App\ExecuteRows(
                "SELECT * FROM {$this->tableViewJournals} WHERE {$whereSql} ORDER BY posting_date, gl_id LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];

            return [
                'success'    => true,
                'data'       => $data,
                'pagination' => [
                    'total'        => $total,
                    'per_page'     => $limit,
                    'current_page' => (int) $page,
                    'last_page'    => (int) ceil($total / $limit),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchJournals ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Journals register.'];
        }
    }

    /**
     * Check Disbursements Journal — every fims.checks row, joined back to the DV/JEV it pays
     * (dv_number is a soft reference — see "01 - table/39"). Not paged — small, report-style
     * listing, same as the other two special journals below. Optionally filtered by fiscal year /
     * check or DV number / payee.
     */
    /**
     * The ONE JEV a CKDJ / ADADJ row shows, as `jev`: a DV has a SETUP JEV (Dr expense / Cr Accounts Payable) and, once it
     * is paid, a PAYMENT JEV (Dr Accounts Payable / Cr Cash in Bank). A plain `LEFT JOIN … ON jev.dv_id = d.dv_id` returned
     * both, so every paid check / ADA was listed twice. A disbursements journal records the payment, so the PAYMENT JEV
     * wins, falling back to the SETUP JEV (latest first) while the payment has not been journalized yet.
     */
    private function disbursementJevJoin(): string
    {
        return "LEFT JOIN LATERAL (
                    SELECT j.jev_no, j.book_id
                    FROM {$this->tableJev} j
                    WHERE j.dv_id = d.dv_id
                    ORDER BY (j.jev_type = 'PAYMENT') DESC, j.jev_id DESC
                    LIMIT 1
                 ) jev ON TRUE";
    }

    public function fetchCkdj(?int $fiscalYr = null, ?string $search = null, ?int $bookId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        try {
            $where = ['1=1'];
            if ($fiscalYr !== null) {
                $where[] = 'd.fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'jev.book_id = ' . (int) $bookId;
            }
            if ($search !== null && $search !== '') {
                $like    = $this->str('%' . $search . '%');
                $where[] = "(c.check_number ILIKE {$like} OR c.dv_number ILIKE {$like} OR c.payee ILIKE {$like})";
            }
            if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'c.check_date >= ' . $this->str($dateFrom);
            }
            if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'c.check_date <= ' . $this->str($dateTo);
            }

            $data = App\ExecuteRows(
                "SELECT c.check_id, c.check_number, c.check_date, c.dv_number, jev.jev_no, c.payee, c.amount, c.status,
                        ba.bank_name, ba.account_name AS bank_account_name, ba.account_number AS bank_account_number
                 FROM {$this->tableChecks} c
                 LEFT JOIN {$this->tableDv} d ON d.dv_no = c.dv_number
                 " . $this->disbursementJevJoin() . "
                 LEFT JOIN {$this->tableBankAccounts} ba ON ba.bank_account_id = c.bank_account_id
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY c.check_date, c.check_id',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchCkdj ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Check Disbursements Journal.'];
        }
    }

    /**
     * Advice to Debit Account Disbursement Journal — every fims.ada_releases row, joined back to
     * the DV/JEV it pays, same shape as fetchCkdj() but sourced from the ADA table instead of
     * fims.checks (see "01 - table/39"). Optionally filtered by fiscal year / ADA or DV number / payee.
     */
    public function fetchAdadj(?int $fiscalYr = null, ?string $search = null, ?int $bookId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        try {
            $where = ['1=1'];
            if ($fiscalYr !== null) {
                $where[] = 'd.fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'jev.book_id = ' . (int) $bookId;
            }
            if ($search !== null && $search !== '') {
                $like    = $this->str('%' . $search . '%');
                $where[] = "(a.ada_no ILIKE {$like} OR a.dv_number ILIKE {$like} OR a.payee ILIKE {$like})";
            }
            if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'a.ada_date >= ' . $this->str($dateFrom);
            }
            if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'a.ada_date <= ' . $this->str($dateTo);
            }

            $data = App\ExecuteRows(
                "SELECT a.ada_id, a.ada_no, a.ada_date, a.dv_number, jev.jev_no, a.region, a.payee, a.amount, a.status,
                        ba.bank_name, ba.account_name AS bank_account_name, ba.account_number AS bank_account_number
                 FROM {$this->tableAdaReleases} a
                 LEFT JOIN {$this->tableDv} d ON d.dv_no = a.dv_number
                 " . $this->disbursementJevJoin() . "
                 LEFT JOIN {$this->tableBankAccounts} ba ON ba.bank_account_id = a.bank_account_id
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY a.ada_date, a.ada_id',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchAdadj ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Advice to Debit Account Disbursement Journal.'];
        }
    }

    /**
     * Cash Receipts Journal — every fims.official_receipts row, one result row per credited
     * account (official_receipt_lines — see "01 - table/40"). Not sourced from fims.general_ledger
     * — these collections aren't posted to the GL until a later JEV journalizes the deposit.
     * Optionally filtered by fiscal year / OR number / payor / collecting officer.
     */
    public function fetchCrdj(?int $fiscalYr = null, ?string $search = null, ?int $bookId = null, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        try {
            $where = ['1=1'];
            if ($fiscalYr !== null) {
                $where[] = 'r.fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'r.book_id = ' . (int) $bookId;
            }
            if ($search !== null && $search !== '') {
                $like    = $this->str('%' . $search . '%');
                $where[] = "(r.or_no ILIKE {$like} OR r.payor_name ILIKE {$like} OR r.collecting_officer ILIKE {$like})";
            }
            if ($dateFrom !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
                $where[] = 'r.or_date >= ' . $this->str($dateFrom);
            }
            if ($dateTo !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
                $where[] = 'r.or_date <= ' . $this->str($dateTo);
            }

            $data = App\ExecuteRows(
                "SELECT r.receipt_id, r.or_no, r.or_date, r.collecting_officer, r.payor_name, r.particulars,
                        r.debit_account_code, dc.account_title AS debit_account_title, r.total_amount,
                        l.line_number, l.account_code AS credit_account_code, c.account_title AS credit_account_title,
                        l.amount, l.description
                 FROM {$this->tableOfficialReceiptLines} l
                 JOIN {$this->tableOfficialReceipts} r ON r.receipt_id = l.receipt_id
                 JOIN {$this->tableCoa} c  ON c.account_code = l.account_code
                 JOIN {$this->tableCoa} dc ON dc.account_code = r.debit_account_code
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY r.or_date, r.receipt_id, l.line_number',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchCrdj ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Cash Receipts Journal.'];
        }
    }

    /**
     * fims.v_trial_balance, optionally scoped to one fiscal year and/or one book (fims.books —
     * see "01 - table/41"/"03/30"), with each row tagged with its major_group (the root ancestor —
     * Assets/Liabilities/Equity/Revenue/Expenses) and account_group (the ancestor directly below
     * the root — e.g. "Cash and Cash Equivalents") per chart_of_accounts.parent_account_id, for the
     * official NGAS Trial Balance layout: a bold major_group header, then a bold account_group
     * sub-header, then indented account rows — matching the standard COA report, not just a flat
     * account_code list.
     *
     * The view is grouped by (fiscal_yr, book_id, account_code) — finer than this method's
     * own output — so a single book is a plain WHERE, but "all books" (no $bookId) has to
     * re-aggregate the view's rows back across book_id here, or the same account posted
     * under two different books would show as two separate rows instead of one combined total.
     */
    public function fetchTrialBalance(?int $fiscalYr = null, ?int $bookId = null, ?string $stage = null, ?string $fromDate = null, ?string $toDate = null): array
    {
        try {
            // Accounting-cycle stage (optional). The Trial Balance is prepared at three points in the cycle,
            // distinguished by the classification of the JEVs whose postings are folded in
            // (fims.journal_entry_vouchers.jev_classification, "02 - alter_table/32 & 55"):
            //   preclosing  (Unadjusted) — OPENING + REGULAR only, before any adjusting or closing entries
            //   adjusted                 — the above + ACCRUAL / DEPRECIATION / PREPAYMENTS, still before closing
            //   postclosing (default)    — every posting, including CLOSING (nominal income/expense accounts zeroed)
            // Beginning balances (fims.opening_balances) ARE the real-account opening figures, so they are folded
            // in at every stage; only the general_ledger side is narrowed. 'postclosing'/null == the full view.
            $stage = in_array($stage, ['preclosing', 'adjusted', 'postclosing'], true) ? $stage : null;
            $stageClasses = [
                'preclosing' => "('OPENING','REGULAR')",
                'adjusted'   => "('OPENING','REGULAR','ACCRUAL','DEPRECIATION','PREPAYMENTS')",
            ];
            // An inner JOIN that keeps only GL rows whose JEV is in the stage's classification set. Empty for
            // postclosing/default, so the GL scan stays exactly as it was (every row, no join).
            $classFilter = isset($stageClasses[$stage])
                ? "JOIN {$this->tableJev} j ON j.jev_id = g.jev_id AND j.jev_classification IN {$stageClasses[$stage]}"
                : '';

            // Period Covered (optional): narrow the GL activity to postings dated within [fromDate, toDate]. A JEV's
            // lines all share one posting_date, so a date filter keeps or drops each JEV whole — both its debit and
            // credit legs — which means the Trial Balance stays balanced. Opening balances (the beginning-of-year
            // position) are always folded in, as above. Dates are validated to YYYY-MM-DD, so inlining them is safe.
            $dateOk = static fn ($d): bool => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1;
            $dateConds = [];
            if ($dateOk($fromDate)) {
                $dateConds[] = "g.posting_date >= '{$fromDate}'";
            }
            if ($dateOk($toDate)) {
                $dateConds[] = "g.posting_date <= '{$toDate}'";
            }
            $glDateWhere = $dateConds ? 'WHERE ' . implode(' AND ', $dateConds) : '';

            $where = ['1=1'];
            if ($fiscalYr !== null) {
                $where[] = 'v.fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'v.book_id = ' . (int) $bookId;
            }
            $whereSql = implode(' AND ', $where);

            // Source of the per-account totals. One fiscal year → that year's GL activity (stage-filtered) + that
            // year's opening balance; the outer v.fiscal_yr filter keeps only the chosen year. "All Years" → the
            // view would add EVERY year's opening balance on top of the whole GL, double-counting a carried-forward
            // balance (FY2027's opening = FY2026's closing). So build the cumulative figure directly: all GL
            // activity + only the EARLIEST opening balance per book/account. Both branches fold opening_balances in.
            $source = $fiscalYr !== null
                ? "(SELECT c.account_id, x.fiscal_yr, x.book_id,
                           SUM(x.debit) AS total_debit, SUM(x.credit) AS total_credit
                    FROM (SELECT g.account_code, g.fiscal_yr, g.book_id, g.debit, g.credit
                          FROM fims.general_ledger g
                          {$classFilter}
                          {$glDateWhere}
                          UNION ALL
                          SELECT ob.account_code, ob.fiscal_yr, ob.book_id, ob.debit, ob.credit
                          FROM fims.opening_balances ob) x
                    JOIN {$this->tableCoa} c ON c.account_code = x.account_code
                    GROUP BY c.account_id, x.fiscal_yr, x.book_id)"
                : "(SELECT c.account_id, x.book_id, SUM(x.debit) AS total_debit, SUM(x.credit) AS total_credit
                    FROM (SELECT g.account_code, g.book_id, g.debit, g.credit
                          FROM fims.general_ledger g
                          {$classFilter}
                          {$glDateWhere}
                          UNION ALL
                          SELECT ob.account_code, ob.book_id, ob.debit, ob.credit
                          FROM fims.opening_balances ob
                          WHERE ob.fiscal_yr = (SELECT MIN(o2.fiscal_yr) FROM fims.opening_balances o2
                                                WHERE o2.book_id = ob.book_id AND o2.account_code = ob.account_code)) x
                    JOIN {$this->tableCoa} c ON c.account_code = x.account_code
                    GROUP BY c.account_id, x.book_id)";

            // Roll SL/child postings up into their GL account. An SL account (e.g. the Chart of
            // Accounts page's "Add Sub-Ledger" action) is only ever created under a parent that is
            // ITSELF already posting_allowed — chart-of-accounts-page.php's coa_addSL() only offers
            // that action on a postable row. A plain classification ancestor (e.g. "1-02-02", not
            // postable) is not an SL parent, so climbing stops there: the GL code for any leaf is
            // the highest ancestor still reached through an unbroken chain of postable parents.
            $data = App\ExecuteRows(
                "WITH RECURSIVE climb AS (
                     SELECT account_id AS leaf_id, account_id, parent_account_id, 0 AS depth
                     FROM {$this->tableCoa}
                     UNION ALL
                     SELECT climb.leaf_id, p.account_id, p.parent_account_id, climb.depth + 1
                     FROM climb
                     JOIN {$this->tableCoa} p ON p.account_id = climb.parent_account_id
                     WHERE p.posting_allowed = TRUE
                 ),
                 gl_of AS (
                     SELECT DISTINCT ON (leaf_id) leaf_id, account_id AS gl_account_id
                     FROM climb
                     ORDER BY leaf_id, depth DESC
                 ),
                 -- The Trial Balance lists NGAS-level (x-xx-xx-xxx) accounts only. A GL account deeper than that — a
                 -- sub-account whose NGAS parent is not postable, e.g. bank account 1-01-02-010-01 under the header
                 -- 1-01-02-010 — reports under that NGAS ancestor; otherwise its balance (an Opening Balance included)
                 -- was dropped from the report entirely and the Trial Balance didn't balance.
                 up AS (
                     SELECT account_id AS from_id, account_id, parent_account_id, account_code
                     FROM {$this->tableCoa}
                     UNION ALL
                     SELECT up.from_id, p.account_id, p.parent_account_id, p.account_code
                     FROM up JOIN {$this->tableCoa} p ON p.account_id = up.parent_account_id
                 ),
                 ngas_of AS (
                     SELECT gl.gl_account_id,
                            COALESCE((SELECT up.account_id FROM up
                                      WHERE up.from_id = gl.gl_account_id
                                        AND (LENGTH(up.account_code) - LENGTH(REPLACE(up.account_code, '-', ''))) = 3
                                      LIMIT 1), gl.gl_account_id) AS report_account_id
                     FROM (SELECT DISTINCT gl_account_id FROM gl_of) gl
                 ),
                 posted AS (
                     SELECT ngas_of.report_account_id AS gl_account_id,
                            SUM(v.total_debit)  AS total_debit,
                            SUM(v.total_credit) AS total_credit
                     FROM {$source} v
                     JOIN gl_of ON gl_of.leaf_id = v.account_id
                     JOIN ngas_of ON ngas_of.gl_account_id = gl_of.gl_account_id
                     WHERE {$whereSql}
                     GROUP BY ngas_of.report_account_id
                 )
                 SELECT gl.account_code, gl.account_id, gl.account_title, gl.account_type,
                        COALESCE(p.total_debit, 0)  AS total_debit,
                        COALESCE(p.total_credit, 0) AS total_credit,
                        COALESCE(p.total_debit, 0) - COALESCE(p.total_credit, 0) AS balance
                 FROM {$this->tableCoa} gl
                 LEFT JOIN posted p ON p.gl_account_id = gl.account_id
                 WHERE (p.gl_account_id IS NOT NULL
                        OR (gl.status = 'Active'
                            AND gl.account_id IN (SELECT leaf_id FROM gl_of WHERE leaf_id = gl_account_id)))
                   AND (LENGTH(gl.account_code) - LENGTH(REPLACE(gl.account_code, '-', ''))) = 3
                   AND (p.gl_account_id IS NOT NULL OR gl.account_id IN (SELECT DISTINCT gl_account_id FROM gl_of))
                   AND gl.account_code NOT IN ('1-00-00-000', '2-00-00-000', '3-00-00-000', '4-00-00-000', '5-00-00-000')
                 ORDER BY gl.account_code",
                'DB'
            ) ?: [];
            // Balance method: one net figure per account — on the debit side if debits exceed credits,
            // otherwise on the credit side (the other side stays 0). Gross activity is not shown.
            foreach ($data as &$row) {
                $net                = round((float) $row['total_debit'] - (float) $row['total_credit'], 2);
                $row['total_debit']  = $net > 0 ? $net : 0.0;
                $row['total_credit'] = $net < 0 ? -$net : 0.0;
            }
            unset($row);
            // Every account is listed, including those that net to zero (fully paid) or have no postings yet.
            $totalDebit  = round(array_sum(array_column($data, 'total_debit')), 2);
            $totalCredit = round(array_sum(array_column($data, 'total_credit')), 2);

            $this->attachAccountGroups($data);

            return ['success' => true, 'data' => $data, 'total_debit' => $totalDebit, 'total_credit' => $totalCredit, 'balanced' => abs($totalDebit - $totalCredit) < 0.005,
                    'stage' => $stage ?? 'postclosing',
                    'opening_jevs' => $this->trialBalanceOpeningJevs($fiscalYr, $bookId)];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchTrialBalance ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Trial Balance.'];
        }
    }

    /**
     * The Opening Balance JEVs whose figures fetchTrialBalance() folded in (same scope it uses: one fiscal year → that
     * year's openings; "All Years" → only the earliest opening per book/account), for the page's note above the table.
     * Record-only OPENING JEVs (alter 93) — their amounts reach the Trial Balance through fims.opening_balances.
     *
     * @return array<int, array{jev_id: int, jev_no: string, fiscal_yr: int, book_id: int, book_name: ?string}>
     */
    private function trialBalanceOpeningJevs(?int $fiscalYr, ?int $bookId): array
    {
        $where = [$fiscalYr !== null
            ? 'ob.fiscal_yr = ' . (int) $fiscalYr
            : 'ob.fiscal_yr = (SELECT MIN(o2.fiscal_yr) FROM fims.opening_balances o2 WHERE o2.book_id = ob.book_id AND o2.account_code = ob.account_code)'];
        if ($bookId !== null) {
            $where[] = 'ob.book_id = ' . (int) $bookId;
        }

        return App\ExecuteRows(
            "SELECT DISTINCT j.jev_id, j.jev_no, ob.fiscal_yr, ob.book_id, b.name AS book_name
             FROM fims.opening_balances ob
             JOIN {$this->tableJev} j ON j.jev_id = ob.jev_id
             LEFT JOIN fims.books b ON b.book_id = ob.book_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY j.jev_no',
            'DB'
        ) ?: [];
    }

    /**
     * Walks each row's chart_of_accounts ancestor chain (one recursive query, scoped to just the
     * account_ids present in $data — not the whole chart) and tags it with major_group/
     * account_group, mutating $data in place. Hierarchy depth isn't uniform across the chart (a
     * few accounts sit directly under the root with no intermediate group — e.g. "2-08 Deposit
     * Liabilities"), so account_group is left null rather than guessed whenever there's no real
     * middle ancestor, so the frontend can skip printing an empty sub-header for those rows.
     */
    private function attachAccountGroups(array &$data): void
    {
        if (!$data) {
            return;
        }
        $accountIds = array_unique(array_column($data, 'account_id'));
        $idList     = implode(',', array_map(fn ($id) => $this->str($id), $accountIds));

        $rows = App\ExecuteRows(
            "WITH RECURSIVE chain AS (
                 SELECT account_id AS leaf_id, account_id, account_code, account_title, parent_account_id, 0 AS depth
                 FROM {$this->tableCoa} WHERE account_id IN ({$idList})
                 UNION ALL
                 SELECT chain.leaf_id, c.account_id, c.account_code, c.account_title, c.parent_account_id, chain.depth + 1
                 FROM {$this->tableCoa} c
                 JOIN chain ON c.account_id = chain.parent_account_id
             )
             SELECT leaf_id, account_code, account_title, depth FROM chain ORDER BY leaf_id, depth",
            'DB'
        ) ?: [];

        $chains = [];
        foreach ($rows as $r) {
            // depth 0 (leaf) first, depth max (root) last
            $chains[$r['leaf_id']][] = ['code' => $r['account_code'], 'title' => $r['account_title']];
        }

        foreach ($data as &$row) {
            $chain                     = $chains[$row['account_id']] ?? [];
            $count                     = count($chain);
            $row['major_group']        = $count >= 1 ? $chain[$count - 1]['title'] : null;
            $row['account_group']      = $count >= 3 ? $chain[$count - 2]['title'] : null;
            $row['account_group_code'] = $count >= 3 ? $chain[$count - 2]['code'] : null;
            unset($row['account_id']);
        }
        unset($row);
    }

    /**
     * General Ledger — one account's ledger card: every posted line for $accountCode, oldest
     * first, with a running balance signed the normal accounting way (see DEBIT_NORMAL_TYPES).
     * $fiscalYr is optional; when given, the running balance only covers that fiscal year's rows. The
     * year's Opening Balance (fims.opening_balances, recorded in its OPENING JEV) is the first line
     * (is_opening = true) and the running balance starts from it — see openingLedgerRows().
     * $accountCode omitted/blank: every posted account's ledger card at once (see
     * fetchAllGeneralLedgers()) — the page's default view before one account is picked.
     */
    public function fetchGeneralLedger(?string $accountCode, ?int $fiscalYr = null, ?int $bookId = null, ?int $month = null, ?string $fund = null, ?string $asOf = null): array
    {
        try {
            if ($accountCode === null || trim($accountCode) === '') {
                return $this->fetchAllGeneralLedgers($fiscalYr, $bookId);
            }

            $account = App\ExecuteRow(
                "SELECT account_code, account_title, account_type, posting_allowed FROM {$this->tableCoa} WHERE account_code = " . $this->str($accountCode),
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Account code '{$accountCode}' does not exist in the chart of accounts."];
            }
            // A header (not postable, e.g. NGAS 1-01-02-010 over bank account 1-01-02-010-01): its ledger is every account
            // under it — what the Trial Balance shows on that header's row and links to.
            $isHeader = !in_array($account['posting_allowed'], [true, 't', 1, '1'], true);
            unset($account['posting_allowed']);
            $debitNormal = in_array($account['account_type'], self::DEBIT_NORMAL_TYPES, true);
            $sign        = $debitNormal ? '(debit - credit)' : '(credit - debit)';

            // The GL account's ledger includes its SL accounts' postings (rolled up, see glRollupCte()) —
            // a picked SL account itself still shows just its own lines.
            $code  = $this->str($accountCode);
            $where = ["(g.account_code = {$code} OR v.account_code = {$code}"
                . ($isHeader ? ' OR lc.account_code LIKE ' . $this->str($accountCode . '-%') : '') . ')'];
            if ($fiscalYr !== null) {
                $where[] = 'v.fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'v.book_id = ' . (int) $bookId;
            }
            $signV = $debitNormal ? '(v.debit - v.credit)' : '(v.credit - v.debit)';
            $where[] = '1 = 1' . $this->periodFundSql($month, $fund, 'v.') . $this->asOfSql($asOf, 'v.');
            $data = App\ExecuteRows(
                $this->glRollupCte() . "
                 SELECT v.gl_id, v.posting_date, v.jev_no, v.dv_no, v.doc_ref_no, v.sl_code, v.debit, v.credit, v.reference_no, v.description, v.reversed_gl_id,
                        CASE WHEN v.account_code <> g.account_code THEN v.account_code END AS sl_account_code,
                        CASE WHEN v.account_code <> g.account_code THEN lc.account_title END AS sl_name,
                        SUM({$signV}) OVER (ORDER BY v.posting_date, v.gl_id) AS running_balance
                 FROM {$this->tableViewJournals} v
                 JOIN {$this->tableCoa} lc ON lc.account_code = v.account_code
                 JOIN gl_of ON gl_of.leaf_id = lc.account_id
                 JOIN {$this->tableCoa} g ON g.account_id = gl_of.gl_account_id
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY v.posting_date, v.gl_id',
                'DB'
            ) ?: [];

            // The account's Opening Balance (its record-only OPENING JEV) is the ledger's first line, and the
            // running balance starts from it.
            $opening = $this->openingLedgerRows($accountCode, true, $fiscalYr, $bookId, $month, $fund, $asOf, $isHeader);
            $this->attachJournalInfo($opening);
            $this->attachJournalInfo($data);
            $data = $this->withOpeningRows($opening, $data, $debitNormal);
            $totalDebit  = round(array_sum(array_column($data, 'debit')), 2);
            $totalCredit = round(array_sum(array_column($data, 'credit')), 2);

            return [
                'success' => true,
                'grouped' => false,
                'account' => $account,
                'debit_normal' => $debitNormal,
                'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                'data' => $data,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'ending_balance' => $data ? (float) end($data)['running_balance'] : 0.0,
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchGeneralLedger ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the General Ledger.'];
        }
    }

    /**
     * `WITH gl_of(leaf_id, gl_account_id)` — maps every chart_of_accounts row to its GL account, using the
     * same definition the Subsidiary Ledger page uses for an SL: a LEAF account with a parent is an SL, and
     * its parent is the GL account (e.g. SL 1-01-01-010 → GL 1-01-01). An account that has children of its
     * own (a control account such as 2-01-01-010 with vendor SLs under it), or has no parent, is its own GL
     * account. Callers append their own SELECT.
     */
    private function glRollupCte(): string
    {
        // Same GL definition as fetchTrialBalance() / fetchLedgerTree(): climb from every account through postable
        // parents; the highest one reached is its GL account — so an SL's sub-SL postings roll up to the GL as well.
        return "WITH RECURSIVE climb AS (
                    SELECT account_id AS leaf_id, account_id, parent_account_id, 0 AS depth
                    FROM {$this->tableCoa}
                    UNION ALL
                    SELECT climb.leaf_id, p.account_id, p.parent_account_id, climb.depth + 1
                    FROM climb
                    JOIN {$this->tableCoa} p ON p.account_id = climb.parent_account_id
                    WHERE p.posting_allowed = TRUE
                ),
                gl_of AS (
                    SELECT DISTINCT ON (leaf_id) leaf_id, account_id AS gl_account_id
                    FROM climb
                    ORDER BY leaf_id, depth DESC
                )";
    }

    /**
     * General Ledger drill-down — the SL (subsidiary ledger) accounts under ONE GL account, each with
     * its own posted JEV lines and running balance. An SL account is a leaf child of the GL account in
     * fims.chart_of_accounts (same definition fetchSubsidiaryLedger() uses), and its normal-balance side
     * follows the GL account's account_type. Every SL under the account is returned, including ones with
     * no postings yet (empty `data`), so the popup shows the full SL list. $accountCode that has no SL
     * children (e.g. an account with no sub-ledgers) simply returns an empty `sub_ledgers`.
     * Used by the General Ledger page's "click a GL code" popup.
     */
    public function fetchGlSubLedgers(string $accountCode, ?int $fiscalYr = null, ?int $bookId = null, ?string $asOf = null): array
    {
        try {
            $account = App\ExecuteRow(
                "SELECT account_id, account_code, account_title, account_type FROM {$this->tableCoa} WHERE account_code = " . $this->str($accountCode),
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Account code '{$accountCode}' does not exist in the chart of accounts."];
            }
            $debitNormal = in_array($account['account_type'], self::DEBIT_NORMAL_TYPES, true);

            $sls = App\ExecuteRows(
                "SELECT c.account_code, c.account_title
                 FROM {$this->tableCoa} c
                 WHERE c.parent_account_id = " . $this->str($account['account_id']) . "
                   AND NOT EXISTS (SELECT 1 FROM {$this->tableCoa} k WHERE k.parent_account_id = c.account_id)
                 ORDER BY c.account_code",
                'DB'
            ) ?: [];

            $subLedgers = [];
            foreach ($sls as $sl) {
                $subLedgers[$sl['account_code']] = [
                    'sl'           => ['account_code' => $sl['account_code'], 'account_title' => $sl['account_title']],
                    'data'         => [],
                    'total_debit'  => 0.0,
                    'total_credit' => 0.0,
                ];
            }

            if ($subLedgers) {
                $where = '';
                if ($fiscalYr !== null) {
                    $where .= ' AND v.fiscal_yr = ' . (int) $fiscalYr;
                }
                if ($bookId !== null) {
                    $where .= ' AND v.book_id = ' . (int) $bookId;
                }
                $where .= $this->asOfSql($asOf, 'v.');
                $codeList = implode(',', array_map(fn ($code) => $this->str($code), array_keys($subLedgers)));
                $sign     = $debitNormal ? '(v.debit - v.credit)' : '(v.credit - v.debit)';
                $rows     = App\ExecuteRows(
                    "SELECT v.gl_id, v.posting_date, v.jev_no, v.dv_no, v.doc_ref_no, v.account_code, v.debit, v.credit,
                            v.reference_no, v.description, v.reversed_gl_id,
                            SUM({$sign}) OVER (PARTITION BY v.account_code ORDER BY v.posting_date, v.gl_id) AS running_balance
                     FROM {$this->tableViewJournals} v
                     WHERE v.account_code IN ({$codeList}) {$where}
                     ORDER BY v.account_code, v.posting_date, v.gl_id",
                    'DB'
                ) ?: [];

                foreach ($rows as $row) {
                    $code = $row['account_code'];
                    unset($row['account_code']);
                    $subLedgers[$code]['data'][]        = $row;
                    $subLedgers[$code]['total_debit']  += (float) $row['debit'];
                    $subLedgers[$code]['total_credit'] += (float) $row['credit'];
                }
            }

            foreach ($subLedgers as &$s) {
                $s['total_debit']    = round($s['total_debit'], 2);
                $s['total_credit']   = round($s['total_credit'], 2);
                $s['ending_balance'] = $s['data'] ? (float) end($s['data'])['running_balance'] : 0.0;
            }
            unset($s);

            // Postings made straight to the GL account itself (not through one of its SL accounts) — shown
            // ahead of the SLs so the popup is never empty for an account that has postings but no SL children.
            $directWhere = '';
            if ($fiscalYr !== null) {
                $directWhere .= ' AND fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $directWhere .= ' AND book_id = ' . (int) $bookId;
            }
            $directWhere .= $this->asOfSql($asOf);
            $directSign = $debitNormal ? '(debit - credit)' : '(credit - debit)';
            $directRows = App\ExecuteRows(
                "SELECT gl_id, posting_date, jev_no, dv_no, doc_ref_no, debit, credit, reference_no, description, reversed_gl_id,
                        SUM({$directSign}) OVER (ORDER BY posting_date, gl_id) AS running_balance
                 FROM {$this->tableViewJournals}
                 WHERE account_code = " . $this->str($accountCode) . " {$directWhere}
                 ORDER BY posting_date, gl_id",
                'DB'
            ) ?: [];
            $direct = [
                'data'           => $directRows,
                'total_debit'    => round(array_sum(array_column($directRows, 'debit')), 2),
                'total_credit'   => round(array_sum(array_column($directRows, 'credit')), 2),
                'ending_balance' => $directRows ? (float) end($directRows)['running_balance'] : 0.0,
            ];

            return [
                'success'        => true,
                'account'        => ['account_code' => $account['account_code'], 'account_title' => $account['account_title'], 'account_type' => $account['account_type']],
                'debit_normal'   => $debitNormal,
                'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                'direct'         => $direct,
                'sub_ledgers'    => array_values($subLedgers),
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchGlSubLedgers ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the sub-ledgers of this account.'];
        }
    }

    /**
     * Schedule of one GL account (e.g. SCHEDULE OF CONSTRUCTION IN PROGRESS) as of a date — its balance broken down by
     * Sector / Region → office → project / location → contract, the layout of the NHA accounting schedules.
     *   group    : the posting's responsibility center (general_ledger.rc_id, else the office of the user who created its DV);
     *              a District Office rolls up to its parent (the Regional / Sector office), any other office is its own
     *              group. No responsibility center at all → UNASSIGNED.
     *   location : the SL account posted to (else the DV's dept/project), under the office.
     *   contract : the DV's claimant (contractor) + the particulars of its earliest DV on that line.
     * Every posting up to $asOf (all fiscal years — a balance, not a period) of the GL and its SLs, optionally one book.
     * Lines that net to zero are kept (`amount` 0), so a fully paid contract still shows.
     */
    public function fetchSchedule(string $accountCode, string $asOf, ?int $bookId = null): array
    {
        try {
            $account = App\ExecuteRow(
                "SELECT account_code, account_title, account_type FROM {$this->tableCoa} WHERE account_code = " . $this->str($accountCode),
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Account code '{$accountCode}' does not exist in the chart of accounts."];
            }
            $debitNormal = in_array($account['account_type'], self::DEBIT_NORMAL_TYPES, true);
            $signV       = $debitNormal ? '(v.debit - v.credit)' : '(v.credit - v.debit)';
            $code        = $this->str($accountCode);
            $where       = ["(g.account_code = {$code} OR v.account_code = {$code})", 'v.posting_date <= ' . $this->str($asOf) . '::date'];
            if ($bookId !== null) {
                $where[] = 'v.book_id = ' . (int) $bookId;
            }
            $rows = App\ExecuteRows(
                $this->glRollupCte() . ",
                 lines AS (
                    SELECT CASE WHEN r.rc_id IS NULL THEN NULL WHEN r.office_type = 'District' AND rp.rc_id IS NOT NULL THEN rp.rc_id ELSE r.rc_id END AS group_rc_id,
                           CASE WHEN r.rc_id IS NULL THEN NULL WHEN r.office_type = 'District' AND rp.rc_id IS NOT NULL THEN rp.rc_name ELSE r.rc_name END AS group_name,
                           r.rc_id, r.rc_name,
                           CASE WHEN v.account_code <> g.account_code THEN v.account_code END AS sl_account_code,
                           CASE WHEN v.account_code <> g.account_code THEN lc.account_title ELSE NULLIF(TRIM(d.dept_project), '') END AS location,
                           COALESCE(NULLIF(TRIM(d.claimant_name), ''), '') AS contractor,
                           NULLIF(TRIM(d.particulars), '') AS particulars,
                           {$signV} AS amt, v.posting_date, v.gl_id
                    FROM {$this->tableViewJournals} v
                    JOIN {$this->tableCoa} lc ON lc.account_code = v.account_code
                    JOIN gl_of ON gl_of.leaf_id = lc.account_id
                    JOIN {$this->tableCoa} g ON g.account_id = gl_of.gl_account_id
                    LEFT JOIN {$this->tableDv} d ON d.dv_no = v.dv_no
                    LEFT JOIN {$this->tableUsers} u ON u.user_id = d.created_by
                    LEFT JOIN {$this->tableRc} r ON r.rc_id = COALESCE(v.rc_id, u.rc_id)
                    LEFT JOIN {$this->tableRc} rp ON rp.rc_id = r.parent_rc_id
                    WHERE " . implode(' AND ', $where) . "
                 )
                 SELECT group_rc_id, group_name, rc_id, rc_name, sl_account_code, location, contractor,
                        (ARRAY_AGG(particulars ORDER BY posting_date, gl_id) FILTER (WHERE particulars IS NOT NULL))[1] AS particulars,
                        ROUND(SUM(amt), 2) AS amount
                 FROM lines
                 GROUP BY group_rc_id, group_name, rc_id, rc_name, sl_account_code, location, contractor
                 ORDER BY group_rc_id NULLS LAST, rc_id NULLS LAST, sl_account_code NULLS FIRST, location, contractor",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['amount'] = (float) $r['amount'];
            }
            unset($r);

            return [
                'success'        => true,
                'account'        => $account,
                'debit_normal'   => $debitNormal,
                'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                'as_of'          => $asOf,
                'data'           => $rows,
                'total'          => round(array_sum(array_column($rows, 'amount')), 2),
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchSchedule ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the schedule of this account.'];
        }
    }

    /**
     * Postings of one GL account (and its SLs) tagged with the PROJECT and PROGRAM they belong to — feeds the
     * "Per Project" / "Per Program" prints (the NHA "Subsidiary Ledger" sheet per project: yearly blocks of
     * Beginning Balance → postings → Ending Balance). Postings carry no project key, so:
     *   project : the DV's free-text dept_project, else the SL account posted to, else "Unassigned project".
     *   program : fims.project.project_name matched (case/space-insensitive) to that project → fims.program;
     *             no match → NULL (the print shows it under "Unassigned program").
     *   region  : the posting's responsibility center (else the DV creator's office), for the sheet's sub-heading.
     * All fiscal years up to $asOf (a ledger card spans years), optionally one book. Oldest first.
     */
    public function fetchProjectLedger(string $accountCode, ?string $asOf = null, ?int $bookId = null): array
    {
        try {
            $account = App\ExecuteRow(
                "SELECT account_code, account_title, account_type FROM {$this->tableCoa} WHERE account_code = " . $this->str($accountCode),
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Account code '{$accountCode}' does not exist in the chart of accounts."];
            }
            $debitNormal = in_array($account['account_type'], self::DEBIT_NORMAL_TYPES, true);
            $code        = $this->str($accountCode);
            $where       = ["(g.account_code = {$code} OR v.account_code = {$code})"];
            if ($asOf !== null) {
                $where[] = 'v.posting_date <= ' . $this->str($asOf) . '::date';
            }
            if ($bookId !== null) {
                $where[] = 'v.book_id = ' . (int) $bookId;
            }
            $rows = App\ExecuteRows(
                $this->glRollupCte() . ",
                 pm AS (
                    SELECT DISTINCT ON (LOWER(TRIM(p.project_name))) LOWER(TRIM(p.project_name)) AS k, p.project_code, pr.program_code, pr.program_name
                    FROM fims.project p JOIN fims.program pr ON pr.program_code = p.program_code
                    ORDER BY LOWER(TRIM(p.project_name)), p.project_code
                 ),
                 lines AS (
                    SELECT COALESCE(NULLIF(TRIM(d.dept_project), ''), CASE WHEN v.account_code <> g.account_code THEN lc.account_title END, 'Unassigned project') AS project,
                           CASE WHEN v.account_code <> g.account_code THEN v.account_code END AS sl_account_code,
                           r.rc_name, v.posting_date, v.gl_id, v.jev_no, v.dv_no, v.debit, v.credit,
                           COALESCE(NULLIF(TRIM(v.description), ''), NULLIF(TRIM(d.particulars), ''), '') AS particulars
                    FROM {$this->tableViewJournals} v
                    JOIN {$this->tableCoa} lc ON lc.account_code = v.account_code
                    JOIN gl_of ON gl_of.leaf_id = lc.account_id
                    JOIN {$this->tableCoa} g ON g.account_id = gl_of.gl_account_id
                    LEFT JOIN {$this->tableDv} d ON d.dv_no = v.dv_no
                    LEFT JOIN {$this->tableUsers} u ON u.user_id = d.created_by
                    LEFT JOIN {$this->tableRc} r ON r.rc_id = COALESCE(v.rc_id, u.rc_id)
                    WHERE " . implode(' AND ', $where) . "
                 )
                 SELECT l.project, pm.project_code, pm.program_code, pm.program_name, l.sl_account_code, l.rc_name,
                        TO_CHAR(l.posting_date, 'YYYY-MM-DD') AS posting_date, l.jev_no, l.dv_no, l.debit, l.credit, l.particulars
                 FROM lines l
                 LEFT JOIN pm ON pm.k = LOWER(TRIM(l.project))
                 ORDER BY pm.program_name NULLS LAST, l.project, l.posting_date, l.gl_id",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['debit']  = (float) $r['debit'];
                $r['credit'] = (float) $r['credit'];
            }
            unset($r);

            return [
                'success'      => true,
                'account'      => $account,
                'debit_normal' => $debitNormal,
                'as_of'        => $asOf,
                'data'         => $rows,
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchProjectLedger ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the project ledger of this account.'];
        }
    }

    /**
     * Tags each posting line (rows with jev_no / dv_no) with `journal` — the journal it belongs to: GJ, CKDJ, ADADJ or CRDJ
     * (same rule as the General Ledger print, GeneralLedgerPrintService::journals()) — and, for a check disbursement, the
     * DV's `check_no` / `check_date`. Used by the ledger preview's REF and Check No. / Check Date columns.
     */
    private function attachJournalInfo(array &$rows): void
    {
        if (!$rows) {
            return;
        }
        $jevNos  = array_values(array_unique(array_filter(array_column($rows, 'jev_no'))));
        $journal = GeneralLedgerPrintService::journals($jevNos);
        $dvNos   = array_values(array_unique(array_filter(array_column($rows, 'dv_no'))));
        $checks  = [];
        if ($dvNos) {
            $list = implode(',', array_map(fn ($n) => $this->str($n), $dvNos));
            foreach (App\ExecuteRows("SELECT dv_number, check_number, check_date FROM {$this->tableChecks} WHERE dv_number IN ({$list}) ORDER BY check_id", 'DB') ?: [] as $c) {
                $checks[$c['dv_number']] = $c;   // latest check of the DV wins
            }
        }
        foreach ($rows as &$r) {
            $j = $journal[$r['jev_no'] ?? '']['journal'] ?? 'GJ';
            $r['journal'] = in_array($j, ['GJ', 'CKDJ', 'ADADJ', 'CRDJ'], true) ? $j : 'GJ';
            $r['jev_particulars'] = $journal[$r['jev_no'] ?? '']['particulars'] ?? '';   // the JEV's particulars, else its DV's
            $c = ($r['journal'] === 'CKDJ') ? ($checks[$r['dv_no'] ?? ''] ?? null) : null;
            $r['check_no']   = $c['check_number'] ?? null;
            $r['check_date'] = $c['check_date'] ?? null;
        }
        unset($r);
    }

    /**
     * The Opening Balance of each account as a ledger line — dated Jan 1 of its fiscal year, citing its record-only OPENING
     * JEV (alter 93: never written to fims.general_ledger, so fims.v_journals doesn't have it). Same line shape as the
     * ledger's own rows, plus is_opening = true and jev_id. $rollup: $accountCode is a GL account and its SL accounts'
     * openings roll up into it (as fetchGeneralLedger() does with postings); otherwise just that one account's opening.
     *
     * Which openings: one fiscal year → that year's; "All Years" → only the earliest per book/account (later years'
     * openings are carry-forwards of balances already in the GL — same rule as fetchLedgerTree()). None under a Fund
     * filter (openings carry no fund), a Month filter other than January, or an As-of date before Jan 1 of that year.
     */
    private function openingLedgerRows(string $accountCode, bool $rollup, ?int $fiscalYr, ?int $bookId, ?int $month = null, ?string $fund = null, ?string $asOf = null, bool $header = false): array
    {
        if (($fund !== null && trim($fund) !== '') || ($month !== null && $month !== 1)) {
            return [];
        }
        $code  = $this->str($accountCode);
        // $header: a non-postable account — every account under it (same rule as fetchGeneralLedger())
        $where = [$rollup
            ? "(g.account_code = {$code} OR ob.account_code = {$code}" . ($header ? ' OR ob.account_code LIKE ' . $this->str($accountCode . '-%') : '') . ')'
            : "ob.account_code = {$code}"];
        $where[] = $fiscalYr !== null
            ? 'ob.fiscal_yr = ' . (int) $fiscalYr
            : 'ob.fiscal_yr = (SELECT MIN(o2.fiscal_yr) FROM fims.opening_balances o2 WHERE o2.book_id = ob.book_id AND o2.account_code = ob.account_code)';
        if ($bookId !== null) {
            $where[] = 'ob.book_id = ' . (int) $bookId;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $asOf))) {
            $where[] = 'make_date(ob.fiscal_yr, 1, 1) <= ' . $this->str(trim((string) $asOf)) . '::date';
        }

        $rows = App\ExecuteRows(
            $this->glRollupCte() . "
             SELECT NULL::int AS gl_id, make_date(ob.fiscal_yr, 1, 1) AS posting_date, j.jev_no, NULL::varchar AS dv_no, j.doc_ref_no,
                    NULL::varchar AS sl_code, ob.debit, ob.credit, j.jev_no AS reference_no, 'Beginning Balance' AS description,
                    NULL::int AS reversed_gl_id,
                    CASE WHEN ob.account_code <> g.account_code THEN ob.account_code END AS sl_account_code,
                    CASE WHEN ob.account_code <> g.account_code THEN lc.account_title END AS sl_name,
                    ob.jev_id
             FROM fims.opening_balances ob
             JOIN {$this->tableCoa} lc ON lc.account_code = ob.account_code
             JOIN gl_of ON gl_of.leaf_id = lc.account_id
             JOIN {$this->tableCoa} g ON g.account_id = gl_of.gl_account_id
             LEFT JOIN {$this->tableJev} j ON j.jev_id = ob.jev_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY ob.fiscal_yr, ob.book_id, ob.account_code',
            'DB'
        ) ?: [];
        foreach ($rows as &$r) {
            $r['is_opening'] = true;
        }
        unset($r);

        return $rows;
    }

    /**
     * Puts the opening lines (openingLedgerRows()) in front of the postings of the same date and re-runs the running
     * balance over the whole set, so it starts from the beginning balance instead of zero. $rows must already be in
     * posting order. Call after attachJournalInfo() has tagged both sets.
     */
    private function withOpeningRows(array $opening, array $rows, bool $debitNormal): array
    {
        if (!$opening) {
            return $rows;
        }
        $all = array_merge($opening, $rows);
        // usort is stable (PHP 8): same-date lines keep openings first, then the postings in their own order
        usort($all, fn ($a, $b) => [(string) $a['posting_date'], empty($a['is_opening'])] <=> [(string) $b['posting_date'], empty($b['is_opening'])]);
        $run = 0.0;
        foreach ($all as &$r) {
            $run += $debitNormal ? (float) $r['debit'] - (float) $r['credit'] : (float) $r['credit'] - (float) $r['debit'];
            $r['running_balance'] = round($run, 2);
        }
        unset($r);

        return $all;
    }

    /**
     * Period (month 1-12) and Fund (the DV's fund_source) filters of the General Ledger page, as an ` AND …` fragment on
     * fims.v_journals ($a = column prefix, e.g. 'v.'). Fund applies to JEVs raised from a DV with that fund_source.
     */
    private function periodFundSql(?int $month, ?string $fund, string $a = ''): string
    {
        $sql = '';
        if ($month !== null) {
            $sql .= " AND EXTRACT(MONTH FROM {$a}posting_date) = " . (int) $month;
        }
        if ($fund !== null && trim($fund) !== '') {
            $sql .= " AND {$a}jev_no IN (SELECT j.jev_no FROM {$this->tableJev} j JOIN {$this->tableDv} d ON d.dv_id = j.dv_id WHERE d.fund_source = " . $this->str($fund) . ')';
        }
        return $sql;
    }

    /** "As of" cutoff of the General Ledger page: ` AND posting_date <= date` ($a = column prefix); '' when not a valid YYYY-MM-DD. */
    private function asOfSql(?string $asOf, string $a = ''): string
    {
        $asOf = trim((string) $asOf);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
            return '';
        }

        return " AND {$a}posting_date <= " . $this->str($asOf) . '::date';
    }

    /** Distinct DV fund sources — the General Ledger page's Fund filter. */
    public function fetchFunds(): array
    {
        try {
            $rows = App\ExecuteRows("SELECT DISTINCT fund_source FROM {$this->tableDv} WHERE fund_source IS NOT NULL AND fund_source <> '' ORDER BY fund_source", 'DB') ?: [];

            return ['success' => true, 'data' => array_column($rows, 'fund_source')];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchFunds ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the funds.'];
        }
    }

    /**
     * General Ledger page tree — the chart-of-accounts hierarchy in display order (depth-first, siblings by code):
     *   kind 'group' : a classification header above a GL account (1-01 Cash and Cash Equivalents …), totals = its GL accounts'.
     *   kind 'gl'    : a GL account with postings anywhere under it (same GL definition as fetchTrialBalance(): the highest
     *                  ancestor still reached through an unbroken chain of postable parents).
     *   kind 'sl'    : every account under a GL account, to any depth (SL, sub-SL …) — listed even with no postings.
     * Every node carries rolled-up debit/credit of its whole subtree and `own_count` (postings made straight to it).
     * Transactions are fetched lazily per account — see fetchAccountPostings().
     */
    public function fetchLedgerTree(?int $fiscalYr = null, ?int $bookId = null, ?int $month = null, ?string $fund = null, ?string $asOf = null): array
    {
        try {
            $where = '';
            if ($fiscalYr !== null) {
                $where .= ' AND fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where .= ' AND book_id = ' . (int) $bookId;
            }
            $where .= $this->periodFundSql($month, $fund) . $this->asOfSql($asOf);
            $coa = App\ExecuteRows(
                "SELECT account_id, account_code, account_title, account_type, parent_account_id, posting_allowed
                 FROM {$this->tableCoa} ORDER BY account_code",
                'DB'
            ) ?: [];
            $posted = App\ExecuteRows(
                "SELECT account_code, COUNT(*) AS n, SUM(debit) AS d, SUM(credit) AS c
                 FROM {$this->tableViewJournals} WHERE 1 = 1 {$where} GROUP BY account_code",
                'DB'
            ) ?: [];

            // Ending-balance summary: fold in the beginning balance (fims.opening_balances) so Debit/Credit are the
            // true ending balance. One fiscal year → that year's opening; "All Years" → only the earliest per account
            // (later years' openings are carry-forwards and would double count). Skipped under a fund filter, since
            // opening balances carry no fund.
            if ($fund === null || $fund === '') {
                $obWhere = ($fiscalYr !== null)
                    ? 'ob.fiscal_yr = ' . (int) $fiscalYr
                    : 'ob.fiscal_yr = (SELECT MIN(o2.fiscal_yr) FROM fims.opening_balances o2 WHERE o2.book_id = ob.book_id AND o2.account_code = ob.account_code)';
                if ($bookId !== null) {
                    $obWhere .= ' AND ob.book_id = ' . (int) $bookId;
                }
                $openings = App\ExecuteRows(
                    "SELECT ob.account_code, COUNT(*) AS n, SUM(ob.debit) AS d, SUM(ob.credit) AS c
                     FROM fims.opening_balances ob WHERE {$obWhere} GROUP BY ob.account_code",
                    'DB'
                ) ?: [];
                $postedByCode = [];
                foreach ($posted as $i => $p) {
                    $postedByCode[$p['account_code']] = $i;
                }
                // n counts the opening line too (one per book): the account's ledger now lists it as its first line, so an
                // account with only an opening balance still opens to show it.
                foreach ($openings as $o) {
                    if (isset($postedByCode[$o['account_code']])) {
                        $i = $postedByCode[$o['account_code']];
                        $posted[$i]['n'] = (int) $posted[$i]['n'] + (int) $o['n'];
                        $posted[$i]['d'] = (float) $posted[$i]['d'] + (float) $o['d'];
                        $posted[$i]['c'] = (float) $posted[$i]['c'] + (float) $o['c'];
                    } else {
                        $posted[] = ['account_code' => $o['account_code'], 'n' => (int) $o['n'], 'd' => $o['d'], 'c' => $o['c']];
                    }
                }
            }

            $byId = [];
            $children = [];
            foreach ($coa as $a) {
                $byId[$a['account_id']] = $a;
                $children[(string) ($a['parent_account_id'] ?? '')][] = $a['account_id'];
            }
            $isTrue = fn ($v) => $v === true || $v === 't' || $v === 1 || $v === '1';
            $dashes = fn ($code) => substr_count((string) $code, '-');
            $glOf = function ($id) use ($byId, $isTrue, $dashes) {
                // Climb through postable parents (an SL hangs under a postable GL account).
                while (($p = $byId[$id]['parent_account_id'] ?? null) !== null && isset($byId[$p]) && $isTrue($byId[$p]['posting_allowed'])) {
                    $id = $p;
                }
                // Then settle at the NGAS GL level (x-xx-xx-xxx, 3 dashes): a postable sub-account whose NGAS
                // parent is NOT postable — e.g. bank account 1-01-02-010-01 under header 1-01-02-010 — rolls up
                // to that header, which is the real GL account even though it isn't postable (the same rule the
                // Trial Balance's ngas_of CTE applies). The loop stops at 3 dashes, so it never climbs into the
                // x-00-00-000 class roots (Assets, Liabilities, …) — those are never treated as a GL account.
                while ($dashes($byId[$id]['account_code'] ?? '') > 3 && ($p = $byId[$id]['parent_account_id'] ?? null) !== null && isset($byId[$p])) {
                    $id = $p;
                }
                return $id;
            };
            $idByCode = [];
            foreach ($coa as $a) {
                $idByCode[$a['account_code']] = $a['account_id'];
            }

            // own postings per account, then rolled up to every ancestor (ancestors above the GL become 'group' rows)
            $own = [];
            $sum = [];
            $glIds = [];
            foreach ($posted as $p) {
                $id = $idByCode[$p['account_code']] ?? null;
                if ($id === null) {
                    continue;
                }
                $own[$id] = (int) $p['n'];
                $glIds[$glOf($id)] = true;
                for ($cur = $id; $cur !== null && isset($byId[$cur]); $cur = $byId[$cur]['parent_account_id'] ?? null) {
                    $sum[$cur]['d'] = ($sum[$cur]['d'] ?? 0) + (float) $p['d'];
                    $sum[$cur]['c'] = ($sum[$cur]['c'] ?? 0) + (float) $p['c'];
                }
            }

            // GL membership: which accounts are SL/sub-SL of a GL with activity
            $slOf = [];
            foreach ($coa as $a) {
                $g = $glOf($a['account_id']);
                if ($g !== $a['account_id'] && isset($glIds[$g])) {
                    $slOf[$a['account_id']] = $g;
                }
            }
            // group headers = ancestors of a shown GL
            $groupIds = [];
            foreach (array_keys($glIds) as $g) {
                for ($cur = $byId[$g]['parent_account_id'] ?? null; $cur !== null && isset($byId[$cur]); $cur = $byId[$cur]['parent_account_id'] ?? null) {
                    $groupIds[$cur] = true;
                }
            }

            $out = [];
            $walk = function ($id, int $depth) use (&$walk, &$out, $byId, $children, $glIds, $groupIds, $slOf, $own, $sum) {
                $kind = isset($glIds[$id]) ? 'gl' : (isset($groupIds[$id]) ? 'group' : (isset($slOf[$id]) ? 'sl' : null));
                if ($kind === null) {
                    return;
                }
                $a = $byId[$id];
                $d = round($sum[$id]['d'] ?? 0, 2);
                $c = round($sum[$id]['c'] ?? 0, 2);
                // Ending balance: net the two sides so only one carries a figure (the other is 0)
                $net = round($d - $c, 2);
                $d = $net > 0 ? $net : 0.0;
                $c = $net < 0 ? -$net : 0.0;
                $kids = array_values(array_filter($children[(string) $id] ?? [], fn ($k) => isset($glIds[$k]) || isset($groupIds[$k]) || isset($slOf[$k])));
                $out[] = [
                    'account_id'   => $id,
                    'parent_id'    => $a['parent_account_id'],
                    'account_code' => $a['account_code'],
                    'account_title' => $a['account_title'],
                    'account_type' => $a['account_type'],
                    'kind'         => $kind,
                    'depth'        => $depth,
                    'has_children' => (bool) $kids,
                    'own_count'    => $own[$id] ?? 0,
                    'debit_normal' => in_array($a['account_type'], self::DEBIT_NORMAL_TYPES, true),
                    'total_debit'  => $d,
                    'total_credit' => $c,
                    'balance'      => $net,
                ];
                foreach ($kids as $k) {
                    $walk($k, $depth + 1);
                }
            };
            foreach ($children[''] ?? [] as $rootId) {
                $walk($rootId, 0);
            }

            return ['success' => true, 'data' => $out];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchLedgerTree ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the ledger tree.'];
        }
    }

    /**
     * Postings made straight to ONE account (not its sub-accounts), oldest first, with a running balance signed by the
     * account's normal side. Same line shape as fetchGeneralLedger()'s `data`. Used by the tree's lazy transaction rows.
     */
    public function fetchAccountPostings(string $accountCode, ?int $fiscalYr = null, ?int $bookId = null, ?int $month = null, ?string $fund = null, ?string $asOf = null): array
    {
        try {
            $account = App\ExecuteRow(
                "SELECT account_code, account_title, account_type FROM {$this->tableCoa} WHERE account_code = " . $this->str($accountCode),
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Account code '{$accountCode}' does not exist in the chart of accounts."];
            }
            $debitNormal = in_array($account['account_type'], self::DEBIT_NORMAL_TYPES, true);
            $sign  = $debitNormal ? '(debit - credit)' : '(credit - debit)';
            $where = '';
            if ($fiscalYr !== null) {
                $where .= ' AND fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where .= ' AND book_id = ' . (int) $bookId;
            }
            $where .= $this->periodFundSql($month, $fund) . $this->asOfSql($asOf);
            $rows = App\ExecuteRows(
                "SELECT gl_id, posting_date, jev_no, dv_no, doc_ref_no, debit, credit, reference_no, description, reversed_gl_id,
                        SUM({$sign}) OVER (ORDER BY posting_date, gl_id) AS running_balance
                 FROM {$this->tableViewJournals}
                 WHERE account_code = " . $this->str($accountCode) . " {$where}
                 ORDER BY posting_date, gl_id",
                'DB'
            ) ?: [];

            $opening = $this->openingLedgerRows($accountCode, false, $fiscalYr, $bookId, $month, $fund, $asOf);
            $this->attachJournalInfo($opening);
            $this->attachJournalInfo($rows);
            $rows = $this->withOpeningRows($opening, $rows, $debitNormal);

            return ['success' => true, 'debit_normal' => $debitNormal, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchAccountPostings ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the postings.'];
        }
    }

    /**
     * Every posted account's ledger card at once — same running-balance shape as
     * fetchGeneralLedger(), just partitioned by account_code (window function, one pass) instead
     * of filtered to a single account. Used for the General Ledger page's default view, before one
     * account is picked.
     */
    private function fetchAllGeneralLedgers(?int $fiscalYr, ?int $bookId = null): array
    {
        $where = $fiscalYr !== null ? 'AND v.fiscal_yr = ' . (int) $fiscalYr : '';
        $where .= $bookId !== null ? ' AND v.book_id = ' . (int) $bookId : '';
        // Grouped by GL account: an SL account's postings roll up into its GL account (glRollupCte()) rather
        // than listing as a separate "account" — the SLs are drilled into from the GL row.
        $rows  = App\ExecuteRows(
            $this->glRollupCte() . "
             SELECT v.gl_id, v.posting_date, v.jev_no, v.dv_no, v.doc_ref_no, g.account_code, g.account_title, g.account_type,
                    v.sl_code, v.debit, v.credit, v.reference_no, v.description, v.reversed_gl_id,
                    CASE WHEN v.account_code <> g.account_code THEN v.account_code END AS sl_account_code,
                    CASE WHEN v.account_code <> g.account_code THEN lc.account_title END AS sl_name,
                    SUM(CASE WHEN g.account_type IN ('Asset', 'Expense') THEN (v.debit - v.credit) ELSE (v.credit - v.debit) END)
                        OVER (PARTITION BY g.account_code ORDER BY v.posting_date, v.gl_id) AS running_balance
             FROM {$this->tableViewJournals} v
             JOIN {$this->tableCoa} lc ON lc.account_code = v.account_code
             JOIN gl_of ON gl_of.leaf_id = lc.account_id
             JOIN {$this->tableCoa} g ON g.account_id = gl_of.gl_account_id
             WHERE 1 = 1 {$where}
             ORDER BY g.account_code, v.posting_date, v.gl_id",
            'DB'
        ) ?: [];

        $accounts = [];
        foreach ($rows as $row) {
            $code = $row['account_code'];
            if (!isset($accounts[$code])) {
                $debitNormal = in_array($row['account_type'], self::DEBIT_NORMAL_TYPES, true);
                $accounts[$code] = [
                    'account' => ['account_code' => $code, 'account_title' => $row['account_title'], 'account_type' => $row['account_type']],
                    'debit_normal' => $debitNormal,
                    'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                    'data' => [],
                    'total_debit' => 0.0,
                    'total_credit' => 0.0,
                ];
            }
            unset($row['account_code'], $row['account_title'], $row['account_type']);
            $accounts[$code]['data'][]        = $row;
            $accounts[$code]['total_debit']  += (float) $row['debit'];
            $accounts[$code]['total_credit'] += (float) $row['credit'];
        }
        foreach ($accounts as &$a) {
            $a['total_debit']    = round($a['total_debit'], 2);
            $a['total_credit']   = round($a['total_credit'], 2);
            $a['ending_balance'] = $a['data'] ? (float) end($a['data'])['running_balance'] : 0.0;
        }
        unset($a);

        return ['success' => true, 'grouped' => true, 'accounts' => array_values($accounts)];
    }

    /**
     * Subsidiary Ledger — same ledger-card idea as fetchGeneralLedger(), but keyed by an SL
     * account (a child fims.chart_of_accounts row, parent_account_id IS NOT NULL) instead of a
     * top-level GL account. The normal-balance side follows the SL account's own parent/control
     * account (chart_of_accounts.parent_account_id -> account_type).
     * $slCode omitted/blank: every SL account with at least one posting, all at once (see
     * fetchAllSubsidiaryLedgers()) — the page's default view before one SL code is picked.
     */
    public function fetchSubsidiaryLedger(?string $slCode, ?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            if ($slCode === null || trim($slCode) === '') {
                return $this->fetchAllSubsidiaryLedgers($fiscalYr, $bookId);
            }

            $slAccount = App\ExecuteRow(
                "SELECT c.account_id, c.account_code, c.account_title, c.parent_account_id, p.account_type
                 FROM {$this->tableCoa} c
                 LEFT JOIN {$this->tableCoa} p ON p.account_id = c.parent_account_id
                 WHERE c.account_code = " . $this->str($slCode) . " AND c.parent_account_id IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM {$this->tableCoa} k WHERE k.parent_account_id = c.account_id)",
                'DB'
            );
            if (!$slAccount) {
                return ['success' => false, 'message' => "SL account code '{$slCode}' does not exist or is not a subsidiary ledger."];
            }
            $debitNormal = in_array($slAccount['account_type'], self::DEBIT_NORMAL_TYPES, true);
            $sign        = $debitNormal ? '(debit - credit)' : '(credit - debit)';

            $where = ['account_code = ' . $this->str($slCode)];
            if ($fiscalYr !== null) {
                $where[] = 'fiscal_yr = ' . (int) $fiscalYr;
            }
            if ($bookId !== null) {
                $where[] = 'book_id = ' . (int) $bookId;
            }
            $data = App\ExecuteRows(
                "SELECT gl_id, posting_date, jev_no, dv_no, doc_ref_no, account_code, account_title, debit, credit, reference_no, description, reversed_gl_id,
                        SUM({$sign}) OVER (ORDER BY posting_date, gl_id) AS running_balance
                 FROM {$this->tableViewJournals}
                 WHERE " . implode(' AND ', $where) . '
                 ORDER BY posting_date, gl_id',
                'DB'
            ) ?: [];

            $totalDebit  = round(array_sum(array_column($data, 'debit')), 2);
            $totalCredit = round(array_sum(array_column($data, 'credit')), 2);

            return [
                'success' => true,
                'grouped' => false,
                'master' => ['account_code' => $slAccount['account_code'], 'account_title' => $slAccount['account_title'], 'account_type' => $slAccount['account_type']],
                'debit_normal' => $debitNormal,
                'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                'data' => $data,
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'ending_balance' => $data ? (float) end($data)['running_balance'] : 0.0,
            ];
        } catch (\Exception $e) {
            App\LogError('GeneralLedgerService::fetchSubsidiaryLedger ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Subsidiary Ledger.'];
        }
    }

    /**
     * Every SL master with at least one posting, all at once — same running-balance shape as
     * fetchSubsidiaryLedger(), partitioned by sl_code (window function, one pass) instead of
     * filtered to a single SL code. Does not split by sl_detail_id — same master-level grouping
     * fetchSubsidiaryLedger() uses when $slDetailId is omitted. Used for the Subsidiary Ledger
     * page's default view, before one SL code is picked.
     */
    private function fetchAllSubsidiaryLedgers(?int $fiscalYr, ?int $bookId = null): array
    {
        $where = $fiscalYr !== null ? 'AND v.fiscal_yr = ' . (int) $fiscalYr : '';
        $where .= $bookId !== null ? ' AND v.book_id = ' . (int) $bookId : '';
        $rows  = App\ExecuteRows(
            "SELECT v.gl_id, v.posting_date, v.jev_no, v.dv_no, v.doc_ref_no, v.account_code, v.account_title,
                    v.debit, v.credit, v.reference_no, v.description, v.reversed_gl_id,
                    p.account_type,
                    SUM(CASE WHEN p.account_type IN ('Asset', 'Expense') THEN (v.debit - v.credit) ELSE (v.credit - v.debit) END)
                        OVER (PARTITION BY v.account_code ORDER BY v.posting_date, v.gl_id) AS running_balance
             FROM {$this->tableViewJournals} v
             JOIN {$this->tableCoa} c ON c.account_code = v.account_code AND c.parent_account_id IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM {$this->tableCoa} k WHERE k.parent_account_id = c.account_id)
             LEFT JOIN {$this->tableCoa} p ON p.account_id = c.parent_account_id
             WHERE 1=1 {$where}
             ORDER BY v.account_code, v.posting_date, v.gl_id",
            'DB'
        ) ?: [];

        $accounts = [];
        foreach ($rows as $row) {
            $code = $row['account_code'];
            if (!isset($accounts[$code])) {
                $debitNormal = in_array($row['account_type'], self::DEBIT_NORMAL_TYPES, true);
                $accounts[$code] = [
                    'master' => ['account_code' => $code, 'account_title' => $row['account_title'], 'account_type' => $row['account_type']],
                    'debit_normal' => $debitNormal,
                    'normal_balance' => $debitNormal ? 'DEBIT' : 'CREDIT',
                    'data' => [],
                    'total_debit' => 0.0,
                    'total_credit' => 0.0,
                ];
            }
            unset($row['account_title'], $row['account_type']);
            $accounts[$code]['data'][]        = $row;
            $accounts[$code]['total_debit']  += (float) $row['debit'];
            $accounts[$code]['total_credit'] += (float) $row['credit'];
        }
        foreach ($accounts as &$a) {
            $a['total_debit']    = round($a['total_debit'], 2);
            $a['total_credit']   = round($a['total_credit'], 2);
            $a['ending_balance'] = $a['data'] ? (float) end($a['data'])['running_balance'] : 0.0;
        }
        unset($a);

        return ['success' => true, 'grouped' => true, 'accounts' => array_values($accounts)];
    }

    // ── small SQL helpers (same shape as DisbursementVoucherService) ──

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function strOrNull(mixed $v): string
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' ? 'NULL' : $this->str($v);
    }

    private function intOrNull(mixed $v): string
    {
        return ($v !== null && $v !== '' && ctype_digit((string) $v)) ? (string) (int) $v : 'NULL';
    }
}
