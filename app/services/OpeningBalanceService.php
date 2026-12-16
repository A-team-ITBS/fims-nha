<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Opening Balance Entry — seed account balances at the start of a fiscal year.
 *
 * The figures are raw per-account starting amounts stored in fims.opening_balances (one row per
 * fiscal_yr/book/account_code). fims.v_trial_balance folds these in on top of GL activity (see
 * alter 56), so for a fresh account with no other postings yet, its Beginning Balance and Ending
 * Balance on the Trial Balance report are the same number.
 *
 * Every save ALSO creates an OPENING-classified Journal Entry Voucher (alter 93,
 * opening_balances.jev_id) as the voucher record of the entry — a JEV number and lines that show
 * on the Journal Entry Voucher page. That JEV is RECORD-ONLY: never written to fims.general_ledger,
 * since the reports already read fims.opening_balances and posting it would double every opening
 * amount. GeneralLedgerService::reverseJev() refuses it.
 *
 * A MANUAL submission (from this page) does NOT write fims.opening_balances right away — it
 * creates the OPENING JEV at FOR_SECTION_CHIEF so it rides the SAME standalone JEV review chain
 * every other standalone/payment JEV uses (DisbursementVoucherService::changeJevStatus(), surfaced
 * on the Journal Entry Voucher page) instead of a bespoke approval table of its own. Only once
 * that chain reaches POSTED does GeneralLedgerService::postJev() call this service's
 * recordOpeningBalancesFromJev() — which writes fims.opening_balances from the JEV's own lines
 * instead of inserting fims.general_ledger rows, preserving the record-only invariant above.
 * A CARRY_FORWARD submission (ClosingBalanceService, system-generated) skips this entirely — it
 * calls saveOpeningBalance() directly, creating the JEV already POSTED, same as before.
 *
 * Older fiscal years created before alter 56 may still have a legacy OPENING-classified JEV that
 * WAS posted to the GL — those still work (their effect is already baked into GL activity for
 * that year). The two are told apart by whether the JEV has fims.general_ledger rows
 * (self::LEGACY_JEV_SQL).
 *
 *   - Filtering chart_of_accounts to permanent accounts only (Asset/Liability/Equity;
 *     Revenue/Expense are excluded — they reset every year).
 *   - Grouping lines by parent account (chart_of_accounts.parent_account_id) for display —
 *     fims.sl_masters/sl_details were dropped (alter 37); SL-level detail is now just a
 *     child row of chart_of_accounts, not a separate table.
 *   - Saving again for an already-saved fiscal_yr/book_id pair is a free upsert (replace the
 *     line set) — no reversal needed, since there's no ledger transaction to protect. Only a
 *     legacy JEV-based year (saved before this change) still requires reversal first.
 */
class OpeningBalanceService
{
    // fims.opening_balances.source — see alter 67. Only CARRY_FORWARD rows are removed when the
    // Closing Entry that created them is reversed; MANUAL rows are never auto-deleted.
    public const SOURCE_MANUAL = 'MANUAL';
    public const SOURCE_CARRY_FORWARD = 'CARRY_FORWARD';

    // A legacy OPENING JEV (pre alter 56) was posted to the GL; the record-only one this service
    // creates never is. Append to a WHERE on fims.journal_entry_vouchers aliased `jev`.
    public const LEGACY_JEV_SQL = 'EXISTS (SELECT 1 FROM fims.general_ledger lg WHERE lg.jev_id = jev.jev_id)';

    private string $tableOpeningBalances = 'fims.opening_balances';
    private string $tableJev       = 'fims.journal_entry_vouchers';
    private string $tableJevLines  = 'fims.journal_entry_voucher_lines';
    private string $tableGl        = 'fims.general_ledger';
    private string $tableCoa       = 'fims.chart_of_accounts';
    private string $tableFiscal    = 'fims.fiscal_year';
    private string $tableBooks     = 'fims.books';
    private string $tableSettingsStatus = 'fims.settings_status';

    /**
     * GET /opening_balance?fiscal_yr=2027&book_id=1
     * Fetch the form data: list of permanent accounts (Asset/Liability/Equity), pre-filled
     * from fims.opening_balances if a row already exists for this fiscal_yr/book_id.
     */
    public function fetchOpeningBalanceForm(?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $bid = $bookId > 0 ? (int) $bookId : null;

            if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$fy}", 'DB') === 0) {
                return ['success' => false, 'message' => "Fiscal year {$fy} does not exist."];
            }
            if ($bid !== null && (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableBooks} WHERE book_id = {$bid}", 'DB') === 0) {
                return ['success' => false, 'message' => "Book #{$bid} does not exist."];
            }

            $accounts = App\ExecuteRows(
                "SELECT
                    ac.account_id,
                    ac.account_code,
                    ac.account_title,
                    ac.account_type,
                    ac.posting_allowed,
                    COALESCE(parent.account_code, ac.account_code) AS group_code,
                    COALESCE(parent.account_title, ac.account_title) AS group_title,
                    COALESCE(ob.debit, 0) AS debit,
                    COALESCE(ob.credit, 0) AS credit
                 FROM {$this->tableCoa} ac
                 LEFT JOIN {$this->tableCoa} parent ON parent.account_id = ac.parent_account_id
                 LEFT JOIN {$this->tableOpeningBalances} ob
                    ON ob.account_code = ac.account_code
                    AND ob.fiscal_yr = {$fy}
                    " . ($bid ? "AND ob.book_id = {$bid}" : '') . "
                 WHERE ac.posting_allowed = TRUE
                   AND ac.status = 'Active'
                   AND ac.account_type IN ('Asset', 'Liability', 'Equity')
                 ORDER BY ac.account_code",
                'DB'
            ) ?: [];

            // An OPENING JEV still in the standalone review chain (not yet POSTED) isn't in
            // fims.opening_balances yet — overlay its lines onto the account list so the preparer
            // (or whoever's turn it is to act on it) sees what was actually submitted, not a blank form.
            $pendingJev = $bid ? $this->fetchPendingOpeningJev($fy, $bid) : null;
            if ($pendingJev) {
                $byCode = [];
                foreach ($pendingJev['lines'] ?? [] as $line) {
                    $byCode[$line['account_code']] = $line;
                }
                foreach ($accounts as &$acc) {
                    if (isset($byCode[$acc['account_code']])) {
                        $acc['debit'] = (float) $byCode[$acc['account_code']]['debit'];
                        $acc['credit'] = (float) $byCode[$acc['account_code']]['credit'];
                    }
                }
                unset($acc);
            }

            // Fully locked once submitted — no edit, no reverse, no clear, through this page.
            // Either a saved fims.opening_balances row (the normal path) or a legacy OPENING JEV
            // (years saved before this change) locks it; there is no distinction anymore between
            // the two once posted.
            $legacyJev = App\ExecuteRow(
                "SELECT jev.jev_id, jev.jev_no FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$fy}
                   AND jev.jev_classification = 'OPENING'
                   " . ($bid ? "AND jev.book_id = {$bid}" : '') . "
                   AND st.name = 'POSTED'
                   AND " . self::LEGACY_JEV_SQL . "
                 LIMIT 1",
                'DB'
            );

            $existingRow = $bid ? App\ExecuteRow(
                "SELECT COUNT(*) AS cnt FROM {$this->tableOpeningBalances} WHERE fiscal_yr = {$fy} AND book_id = {$bid}",
                'DB'
            ) : null;
            $hasOpeningBalanceRows = $existingRow && (int) $existingRow['cnt'] > 0;

            // The record-only OPENING JEV(s) for this year (one per book; several when "All Books").
            $openingJevs = App\ExecuteRows(
                "SELECT DISTINCT jev.jev_id, jev.jev_no, jev.book_id, st.name AS status
                 FROM {$this->tableOpeningBalances} ob
                 JOIN {$this->tableJev} jev ON jev.jev_id = ob.jev_id
                 LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE ob.fiscal_yr = {$fy}
                   " . ($bid ? "AND ob.book_id = {$bid}" : '') . "
                 ORDER BY jev.jev_no",
                'DB'
            ) ?: [];

            return [
                'success' => true,
                'data' => [
                    'fiscal_yr' => $fy,
                    'book_id' => $bid,
                    'accounts' => $accounts,
                    'is_locked' => $legacyJev !== false || $hasOpeningBalanceRows,
                    'legacy_jev' => $legacyJev ?: null,
                    'opening_jevs' => $openingJevs,
                    'pending_jev' => $pendingJev,
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('OpeningBalanceService::fetchOpeningBalanceForm ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the opening balance form.'];
        }
    }

    /**
     * GET /opening_balance/carry_forward?fiscal_yr=2027&book_id=1
     * Computes each permanent account's ending balance for the PRIOR fiscal year (fiscal_yr - 1)
     * for this book: that prior year's own beginning balance (fims.opening_balances, defaults to
     * 0) plus its own net GL movement (which already includes that year's Closing sweep into
     * Equity, if posted). Since every year's beginning balance already encapsulates everything
     * before it, this is NOT a cumulative scan across all history — just one year's worth.
     *
     * If the prior year's Closing Entry hasn't been posted yet, that year's Revenue/Expense net
     * income is still sitting in temporary accounts rather than swept into Government Equity —
     * so Equity's carried-forward figure would be understated. Flagged via prior_year_closed
     * rather than blocked, since Asset/Liability accounts are unaffected either way.
     */
    public function fetchCarryForward(int $fiscalYr, int $bookId): array
    {
        try {
            $priorYear = $fiscalYr - 1;

            if ($fiscalYr <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$fiscalYr}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid fiscal_yr is required.'];
            }
            if ($bookId <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableBooks} WHERE book_id = {$bookId}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid book_id is required.'];
            }
            if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$priorYear}", 'DB') === 0) {
                return ['success' => false, 'message' => "There is no prior fiscal year ({$priorYear}) configured to carry forward from."];
            }

            $rows = App\ExecuteRows(
                "SELECT ac.account_code, ac.account_title,
                        COALESCE(ob.debit, 0) + COALESCE(gl.debit, 0) AS total_debit,
                        COALESCE(ob.credit, 0) + COALESCE(gl.credit, 0) AS total_credit
                 FROM {$this->tableCoa} ac
                 LEFT JOIN {$this->tableOpeningBalances} ob
                    ON ob.account_code = ac.account_code AND ob.fiscal_yr = {$priorYear} AND ob.book_id = {$bookId}
                 LEFT JOIN (
                    SELECT account_code, SUM(debit) AS debit, SUM(credit) AS credit
                    FROM {$this->tableGl}
                    WHERE fiscal_yr = {$priorYear} AND book_id = {$bookId}
                    GROUP BY account_code
                 ) gl ON gl.account_code = ac.account_code
                 WHERE ac.posting_allowed = TRUE
                   AND ac.status = 'Active'
                   AND ac.account_type IN ('Asset', 'Liability', 'Equity')
                   AND (ob.debit IS NOT NULL OR ob.credit IS NOT NULL OR gl.debit IS NOT NULL OR gl.credit IS NOT NULL)
                 ORDER BY ac.account_code",
                'DB'
            ) ?: [];

            $lines = [];
            $totalDebit = 0.0;
            $totalCredit = 0.0;
            foreach ($rows as $row) {
                $net = round((float) $row['total_debit'] - (float) $row['total_credit'], 2);
                if ($net === 0.0) {
                    continue;
                }
                $debit = $net > 0 ? $net : 0;
                $credit = $net < 0 ? -$net : 0;
                $lines[] = [
                    'account_code' => $row['account_code'],
                    'account_title' => $row['account_title'],
                    'debit' => $debit,
                    'credit' => $credit,
                ];
                $totalDebit += $debit;
                $totalCredit += $credit;
            }

            $priorClosed = App\ExecuteRow(
                "SELECT jev.jev_id FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$priorYear}
                   AND jev.book_id = {$bookId}
                   AND jev.jev_classification = 'CLOSING'
                   AND st.name = 'POSTED'",
                'DB'
            );

            return [
                'success' => true,
                'data' => [
                    'prior_fiscal_yr' => $priorYear,
                    'prior_year_closed' => $priorClosed !== false,
                    'lines' => $lines,
                    'total_debit' => round($totalDebit, 2),
                    'total_credit' => round($totalCredit, 2),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('OpeningBalanceService::fetchCarryForward ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to compute the carry-forward balances.'];
        }
    }

    /**
     * POST /opening_balance
     * Save the beginning balances directly into fims.opening_balances — no JEV, nothing posted
     * to fims.general_ledger. Still requires total debits to equal total credits across the
     * full set (keeps the Trial Balance globally balanced), but there's no ledger transaction
     * to post, so there's no DRAFT/POSTED status — saving IS the final state.
     *
     * $body: {fiscal_yr, book_id, lines: [{account_code, debit, credit}]}
     * Returns: {success, message, data: {fiscal_yr, book_id, lines_saved}}
     *
     * $source records where the rows came from: SOURCE_MANUAL (the Opening Balance page) or
     * SOURCE_CARRY_FORWARD (ClosingBalanceService auto-carrying a closed year forward). Only
     * carry-forward rows may later be removed by reversing that Closing Entry.
     */
    public function saveOpeningBalance(array $body, int $userId, string $source = self::SOURCE_MANUAL): array
    {
        try {
            $validated = $this->validateAndCleanLines($body);
            if (isset($validated['error'])) {
                return $validated['error'];
            }
            ['fy' => $fy, 'bid' => $bid, 'lines' => $cleanLines, 'total_debit' => $totalDebit, 'total_credit' => $totalCredit] = $validated;

            $lockError = $this->checkNotLocked($fy, $bid);
            if ($lockError) {
                return $lockError;
            }

            App\Execute('BEGIN', 'DB');
            try {
                $jev = $this->createOpeningJev($fy, $bid, $cleanLines, round($totalDebit, 2), round($totalCredit, 2), $userId, $source);

                foreach ($cleanLines as $line) {
                    App\Execute(
                        "INSERT INTO {$this->tableOpeningBalances} (fiscal_yr, book_id, account_code, debit, credit, created_by, source, jev_id)
                         VALUES ({$fy}, {$bid}, " . App\QuotedValue($line['account_code'], App\DataType::STRING, 'DB') . ', '
                            . (float) $line['debit'] . ', ' . (float) $line['credit'] . ', ' . (int) $userId . ', '
                            . App\QuotedValue($source, App\DataType::STRING, 'DB') . ', ' . (int) $jev['jev_id'] . ')',
                        'DB'
                    );
                }
                App\Execute('COMMIT', 'DB');

                // Best-effort, non-fatal: refreshes each tagged bank account's
                // EARLIEST fims.cash_position row for this fiscal year (the only
                // row that actually originates from an opening balance — see
                // CashPositionService::refreshEarliestOpeningBalanceForAccountCode()'s
                // own docblock) so Cash Position doesn't keep showing a stale
                // GENERAL_LEDGER-derived figure after this save. Summed per
                // account_code in case the same code appears on more than one line.
                try {
                    $debitByAccountCode = [];
                    foreach ($cleanLines as $line) {
                        $debitByAccountCode[$line['account_code']] = ($debitByAccountCode[$line['account_code']] ?? 0) + $line['debit'];
                    }
                    $cashPositionService = new CashPositionService();
                    foreach ($debitByAccountCode as $accountCode => $debitTotal) {
                        $cashPositionService->refreshEarliestOpeningBalanceForAccountCode($accountCode, $fy, $debitTotal, $userId > 0 ? $userId : null);
                    }
                } catch (\Exception $e) {
                    App\LogError('OpeningBalanceService::saveOpeningBalance cash position refresh ' . $e->getMessage());
                }

                return [
                    'success' => true,
                    'message' => "Opening balance saved successfully — JEV {$jev['jev_no']}.",
                    'data' => [
                        'fiscal_yr' => $fy,
                        'book_id' => $bid,
                        'lines_saved' => count($cleanLines),
                        'jev_id' => (int) $jev['jev_id'],
                        'jev_no' => $jev['jev_no'],
                    ],
                ];
            } catch (\Exception $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }
        } catch (\Exception $e) {
            App\LogError('OpeningBalanceService::saveOpeningBalance ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save opening balance.'];
        }
    }

    /**
     * Shared by saveOpeningBalance() and submitOpeningBalanceForReview(): fiscal_yr/book_id exist,
     * lines are well-formed (exactly one of debit/credit > 0, account is a postable
     * Asset/Liability/Equity account), and the full set balances to the penny.
     *
     * @return array{error: array}|array{fy: int, bid: int, lines: array, total_debit: float, total_credit: float}
     */
    private function validateAndCleanLines(array $body): array
    {
        $fy = (int) ($body['fiscal_yr'] ?? 0);
        $bid = (int) ($body['book_id'] ?? 0);
        $lines = is_array($body['lines'] ?? null) ? $body['lines'] : [];

        $errors = [];

        if ($fy <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$fy}", 'DB') === 0) {
            $errors[] = 'Valid fiscal_yr is required.';
        }
        if ($bid <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableBooks} WHERE book_id = {$bid}", 'DB') === 0) {
            $errors[] = 'Valid book_id is required.';
        }
        if (count($lines) === 0) {
            $errors[] = 'At least one line is required.';
        }
        if ($errors) {
            return ['error' => ['success' => false, 'message' => 'Validation failed.', 'errors' => $errors]];
        }

        $totalDebit = 0;
        $totalCredit = 0;
        $cleanLines = [];

        foreach ($lines as $line) {
            $accountCode = trim((string) ($line['account_code'] ?? ''));
            $debit = (float) ($line['debit'] ?? 0);
            $credit = (float) ($line['credit'] ?? 0);

            if ($debit === 0.0 && $credit === 0.0) {
                continue;
            }
            if (($debit > 0 && $credit > 0) || ($debit <= 0 && $credit <= 0)) {
                $errors[] = "Line for account {$accountCode}: exactly one of debit or credit must be > 0.";
                continue;
            }

            $account = App\ExecuteRow(
                "SELECT account_code FROM {$this->tableCoa} WHERE account_code = " . App\QuotedValue($accountCode, App\DataType::STRING, 'DB')
                    . " AND posting_allowed = TRUE AND status = 'Active' AND account_type IN ('Asset', 'Liability', 'Equity')",
                'DB'
            );
            if (!$account) {
                $errors[] = "Account {$accountCode} not found or is not postable.";
                continue;
            }

            $cleanLines[] = ['account_code' => $accountCode, 'debit' => $debit, 'credit' => $credit];
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        if ($errors) {
            return ['error' => ['success' => false, 'message' => 'Line validation failed.', 'errors' => $errors]];
        }
        if (count($cleanLines) < 2) {
            return ['error' => ['success' => false, 'message' => 'At least two balanced lines are required.']];
        }
        if ($totalDebit <= 0 || abs($totalDebit - $totalCredit) > 0.01) {
            return ['error' => ['success' => false, 'message' => 'Total debits (' . number_format($totalDebit, 2) . ') must equal total credits (' . number_format($totalCredit, 2) . ').']];
        }

        return ['fy' => $fy, 'bid' => $bid, 'lines' => $cleanLines, 'total_debit' => $totalDebit, 'total_credit' => $totalCredit];
    }

    /** Fully locked once submitted — no edit, no reverse, no clear. Null when free to save/submit. */
    private function checkNotLocked(int $fy, int $bid): ?array
    {
        $existing = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableOpeningBalances} WHERE fiscal_yr = {$fy} AND book_id = {$bid}",
            'DB'
        );
        if ($existing > 0) {
            return ['success' => false, 'message' => 'Opening balance for this fiscal year and book has already been submitted and is locked. It cannot be edited or cleared.'];
        }

        $legacyJev = App\ExecuteRow(
            "SELECT jev.jev_id FROM {$this->tableJev} jev
             JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE jev.fiscal_yr = {$fy} AND jev.book_id = {$bid}
               AND jev.jev_classification = 'OPENING' AND st.name = 'POSTED'
               AND " . self::LEGACY_JEV_SQL,
            'DB'
        );
        if ($legacyJev) {
            return ['success' => false, 'message' => 'This fiscal year/book already has a legacy Opening Balance JEV posted and is locked.'];
        }

        $pendingJev = $this->fetchPendingOpeningJev($fy, $bid);
        if ($pendingJev) {
            return ['success' => false, 'message' => "An Opening Balance submission for this fiscal year/book is already in review — Journal Entry Voucher {$pendingJev['jev_no']} (status {$pendingJev['status']}). It must be posted (or its Journal Entry Voucher removed) before another one can be submitted."];
        }

        return null;
    }

    /**
     * The OPENING JEV for this fiscal_yr/book still riding the standalone JEV review chain
     * (DisbursementVoucherService::changeJevStatus()), if any — i.e. created but not yet POSTED
     * (and not REVERSED). Its lines are the submitted-but-not-yet-recorded figures.
     */
    private function fetchPendingOpeningJev(int $fy, int $bid): ?array
    {
        $jev = App\ExecuteRow(
            "SELECT jev.jev_id, jev.jev_no, jev.total_debit, jev.total_credit, jev.created_by, jev.created_at, st.name AS status
             FROM {$this->tableJev} jev
             LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE jev.fiscal_yr = {$fy} AND jev.book_id = {$bid}
               AND jev.jev_classification = 'OPENING'
               AND st.name NOT IN ('POSTED', 'REVERSED')
             ORDER BY jev.jev_id DESC LIMIT 1",
            'DB'
        );
        if (!$jev) {
            return null;
        }

        $lines = App\ExecuteRows(
            "SELECT account_code, debit, credit FROM {$this->tableJevLines} WHERE jev_id = " . (int) $jev['jev_id'] . ' ORDER BY line_number',
            'DB'
        ) ?: [];

        return [
            'jev_id' => (int) $jev['jev_id'],
            'jev_no' => $jev['jev_no'],
            'status' => $jev['status'],
            'total_debit' => (float) $jev['total_debit'],
            'total_credit' => (float) $jev['total_credit'],
            'lines' => $lines,
            'prepared_by' => (int) $jev['created_by'],
            'prepared_by_name' => $this->userName((int) $jev['created_by']),
            'prepared_at' => $jev['created_at'],
        ];
    }

    /** Name of a user, for the "prepared by" display. */
    private function userName($userId): ?string
    {
        $userId = (int) $userId;
        if ($userId === 0) {
            return null;
        }
        if ($userId === -1) {
            return 'Administrator';
        }
        $name = App\ExecuteScalar(
            "SELECT TRIM(CONCAT_WS(' ', first_name, NULLIF(middle_name, ''), last_name, NULLIF(suffix, ''))) FROM uac.users WHERE user_id = {$userId}",
            'DB'
        );

        return $name ?: ('User #' . $userId);
    }

    /**
     * POST /opening_balance (replaces saving directly into fims.opening_balances for a manual
     * submission): validates the lines and creates the OPENING JEV at FOR_SECTION_CHIEF — entering
     * the SAME standalone JEV review chain every other standalone/payment JEV rides
     * (DisbursementVoucherService::changeJevStatus(), surfaced on the Journal Entry Voucher page).
     * Nothing is written to fims.opening_balances yet — that happens once the chain reaches POSTED
     * (GeneralLedgerService::postJev() -> recordOpeningBalancesFromJev()).
     *
     * $body: {fiscal_yr, book_id, lines: [{account_code, debit, credit}]}
     */
    public function submitOpeningBalanceForReview(array $body, int $userId): array
    {
        try {
            $validated = $this->validateAndCleanLines($body);
            if (isset($validated['error'])) {
                return $validated['error'];
            }
            ['fy' => $fy, 'bid' => $bid, 'lines' => $cleanLines, 'total_debit' => $totalDebit, 'total_credit' => $totalCredit] = $validated;

            $lockError = $this->checkNotLocked($fy, $bid);
            if ($lockError) {
                return $lockError;
            }

            $jev = $this->createOpeningJev($fy, $bid, $cleanLines, round($totalDebit, 2), round($totalCredit, 2), $userId, self::SOURCE_MANUAL, 'FOR_SECTION_CHIEF');

            return [
                'success' => true,
                'message' => "Submitted for approval — Journal Entry Voucher {$jev['jev_no']}. It will be recorded once that JEV is approved and posted.",
                'data' => ['fiscal_yr' => $fy, 'book_id' => $bid, 'lines_submitted' => count($cleanLines), 'jev_id' => $jev['jev_id'], 'jev_no' => $jev['jev_no']],
            ];
        } catch (\Exception $e) {
            App\LogError('OpeningBalanceService::submitOpeningBalanceForReview ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to submit opening balance.'];
        }
    }

    /**
     * Called by GeneralLedgerService::postJev() instead of inserting fims.general_ledger rows, when
     * the JEV being posted is OPENING-classified — the moment a MANUAL submission's standalone JEV
     * review chain reaches POSTED. Writes fims.opening_balances from the JEV's own lines (one row
     * per line) and refreshes Cash Position, same as saveOpeningBalance() does for a CARRY_FORWARD
     * save. Expects to run inside the caller's open transaction (same convention as postJev()).
     */
    public function recordOpeningBalancesFromJev(int $jevId, int $fy, int $bid, array $jevLines, int $userId): array
    {
        try {
            if (count($jevLines) < 2) {
                return ['success' => false, 'message' => "Journal Entry Voucher has no lines to record as an opening balance."];
            }

            foreach ($jevLines as $line) {
                App\Execute(
                    "INSERT INTO {$this->tableOpeningBalances} (fiscal_yr, book_id, account_code, debit, credit, created_by, source, jev_id)
                     VALUES ({$fy}, {$bid}, " . App\QuotedValue($line['account_code'], App\DataType::STRING, 'DB') . ', '
                        . (float) $line['debit'] . ', ' . (float) $line['credit'] . ', ' . (int) $userId . ', '
                        . App\QuotedValue(self::SOURCE_MANUAL, App\DataType::STRING, 'DB') . ', ' . $jevId . ')',
                    'DB'
                );
            }

            // Best-effort, non-fatal — see saveOpeningBalance()'s own comment on why this runs.
            try {
                $debitByAccountCode = [];
                foreach ($jevLines as $line) {
                    $debitByAccountCode[$line['account_code']] = ($debitByAccountCode[$line['account_code']] ?? 0) + (float) $line['debit'];
                }
                $cashPositionService = new CashPositionService();
                foreach ($debitByAccountCode as $accountCode => $debitTotal) {
                    $cashPositionService->refreshEarliestOpeningBalanceForAccountCode($accountCode, $fy, $debitTotal, $userId > 0 ? $userId : null);
                }
            } catch (\Exception $e) {
                App\LogError('OpeningBalanceService::recordOpeningBalancesFromJev cash position refresh ' . $e->getMessage());
            }

            return ['success' => true];
        } catch (\Exception $e) {
            App\LogError('OpeningBalanceService::recordOpeningBalancesFromJev ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to record the opening balance.'];
        }
    }

    /**
     * Internal only — not exposed via any route or button. A submitted Opening Balance is fully
     * locked: no edit, no reverse, no clear, through the Opening Balance page itself. The one
     * exception is ClosingBalanceService::reverseClosingBalance(): since a carried-forward
     * Opening Balance only exists because a Closing auto-created it, undoing that Closing must
     * also undo its own side effect, or the carried-forward row would be permanently stranded
     * with no way to remove it.
     *
     * Deletes ONLY rows with source = CARRY_FORWARD. An Opening Balance a user typed in by hand
     * (source = MANUAL, including every row saved before that column existed) is never touched,
     * so reversing a Closing Entry can't wipe out hand-entered figures for the next year.
     */
    public function deleteCarryForwardRows(int $fiscalYr, int $bookId): int
    {
        $carryForward = "fiscal_yr = {$fiscalYr} AND book_id = {$bookId}
               AND source = " . App\QuotedValue(self::SOURCE_CARRY_FORWARD, App\DataType::STRING, 'DB');

        $jevIds = array_map('intval', array_column(App\ExecuteRows(
            "SELECT DISTINCT jev_id FROM {$this->tableOpeningBalances} WHERE {$carryForward} AND jev_id IS NOT NULL",
            'DB'
        ) ?: [], 'jev_id'));

        $deleted = (int) App\Execute("DELETE FROM {$this->tableOpeningBalances} WHERE {$carryForward}", 'DB');

        // Their record-only OPENING JEV goes with them — kept (never deleted) but marked REVERSED,
        // so the JEV list still shows it existed. Nothing to undo in the GL: it was never posted there.
        if ($jevIds) {
            $reversedId = App\ExecuteScalar(
                "SELECT id FROM {$this->tableSettingsStatus} WHERE status_for = 'journal_entry_voucher' AND name = 'REVERSED'",
                'DB'
            );
            if ($reversedId) {
                App\Execute(
                    "UPDATE {$this->tableJev} SET status_id = " . (int) $reversedId . ', updated_at = CURRENT_TIMESTAMP
                     WHERE jev_id IN (' . implode(', ', $jevIds) . ')',
                    'DB'
                );
            }
        }

        return $deleted;
    }

    /**
     * Creates the OPENING Journal Entry Voucher for a fiscal_yr/book's opening balance: header +
     * one line per account, dated Jan 1 of the fiscal year, at $statusName.
     *
     * - 'POSTED' (CARRY_FORWARD, and legacy direct-save callers): record-only — deliberately NOT
     *   sent through GeneralLedgerService::postJev(); the figures reach the reports through
     *   fims.opening_balances (written by the caller in the same transaction), and a GL posting on
     *   top would count them twice.
     * - Any review-chain status (MANUAL submissions, e.g. 'FOR_SECTION_CHIEF'): nothing is written
     *   to fims.opening_balances here — that happens once the chain reaches POSTED, via
     *   GeneralLedgerService::postJev() -> recordOpeningBalancesFromJev().
     *
     * Must run inside the caller's transaction.
     *
     * @return array{jev_id: int, jev_no: string}
     */
    private function createOpeningJev(int $fy, int $bookId, array $lines, float $totalDebit, float $totalCredit, int $userId, string $source, string $statusName = 'POSTED'): array
    {
        $statusId = App\ExecuteScalar(
            "SELECT id FROM {$this->tableSettingsStatus} WHERE status_for = 'journal_entry_voucher' AND name = " . App\QuotedValue($statusName, App\DataType::STRING, 'DB'),
            'DB'
        );
        if (!$statusId) {
            throw new \RuntimeException("Status '{$statusName}' is not configured in fims.settings_status for journal entry vouchers.");
        }
        $isPosted = $statusName === 'POSTED';

        $jevDate = sprintf('%04d-01-01', $fy);
        $jevNo = $this->nextJevNumber($jevDate);
        $uid = $userId > 0 ? (string) $userId : 'NULL';
        $particulars = $source === self::SOURCE_CARRY_FORWARD
            ? 'Opening Balance — carried forward from fiscal year ' . ($fy - 1) . ' ending balances'
            : 'Opening Balance — beginning balances for fiscal year ' . $fy;
        $q = fn ($v) => App\QuotedValue($v, App\DataType::STRING, 'DB');
        $postedByUid = $isPosted ? $uid : 'NULL';
        $postedAt = $isPosted ? 'CURRENT_TIMESTAMP' : 'NULL';

        $row = App\ExecuteRow(
            "INSERT INTO {$this->tableJev}
                (jev_no, jev_date, fiscal_yr, book_id, jev_classification, jev_type, source_module, doc_ref_no,
                 particulars, total_debit, total_credit, status_id, created_by, posted_by, posted_at)
             VALUES (" . $q($jevNo) . ', ' . $q($jevDate) . ", {$fy}, {$bookId}, 'OPENING', 'SETUP', 'ACCOUNTING', "
                . $q('OPENING BALANCE ' . $fy) . ', ' . $q($particulars) . ', '
                . $totalDebit . ', ' . $totalCredit . ', ' . (int) $statusId . ", {$uid}, {$postedByUid}, {$postedAt})
             RETURNING jev_id",
            'DB'
        );
        $jevId = (int) $row['jev_id'];

        $lineNo = 1;
        foreach ($lines as $line) {
            App\Execute(
                "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit, description)
                 VALUES ({$jevId}, {$lineNo}, " . $q($line['account_code']) . ', '
                    . (float) $line['debit'] . ', ' . (float) $line['credit'] . ", 'Opening balance')",
                'DB'
            );
            $lineNo++;
        }

        return ['jev_id' => $jevId, 'jev_no' => $jevNo];
    }

    /** Next JEV number for a date — same JEV-YY-MM-NNNN sequence GeneralLedgerService / DisbursementVoucherService use. */
    private function nextJevNumber(string $jevDate): string
    {
        $prefix = 'JEV-' . substr($jevDate, 2, 2) . '-' . substr($jevDate, 5, 2) . '-';
        $max = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(jev_no FROM '[0-9]+$') AS INTEGER)), 0)
             FROM {$this->tableJev}
             WHERE jev_no LIKE " . App\QuotedValue($prefix . '%', App\DataType::STRING, 'DB') . " AND jev_no ~ '-[0-9]+$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * How many opening_balances rows for this fiscal_yr/book were auto-created by a Closing
     * (source = CARRY_FORWARD) — i.e. the rows reversing that Closing is allowed to remove.
     */
    public function countCarryForwardRows(int $fiscalYr, int $bookId): int
    {
        return (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableOpeningBalances}
             WHERE fiscal_yr = {$fiscalYr} AND book_id = {$bookId}
               AND source = " . App\QuotedValue(self::SOURCE_CARRY_FORWARD, App\DataType::STRING, 'DB'),
            'DB'
        );
    }
}
