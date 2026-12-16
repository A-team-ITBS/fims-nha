<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Closing Balance Entry — zero out Revenue/Expense accounts at fiscal year end.
 *
 * Closing is the mirror image of Opening Balance: where Opening seeds permanent accounts
 * (Asset/Liability/Equity) at the start of a year, Closing zeroes out the temporary accounts
 * (Revenue/Expense) at the end of it, sweeping their net (Net Income or Net Loss) into
 * Government Equity. It posts a dedicated Journal Entry Voucher (jev_classification = 'CLOSING')
 * through the same GeneralLedgerService::postJev() pipeline Opening Balance uses.
 *
 * Unlike Opening Balance, amounts are never typed in by a user — they're read live off
 * fims.general_ledger for the fiscal year/book, so the preview always matches whatever has
 * actually been posted. There is no DRAFT-edit step; fetch builds a preview, close posts it.
 */
class ClosingBalanceService
{
    private string $tableJev       = 'fims.journal_entry_vouchers';
    private string $tableJevLines  = 'fims.journal_entry_voucher_lines';
    private string $tableGl        = 'fims.general_ledger';
    private string $tableCoa       = 'fims.chart_of_accounts';
    private string $tableFiscal    = 'fims.fiscal_year';
    private string $tableBooks     = 'fims.books';
    private string $tableSettingsStatus = 'fims.settings_status';
    private string $tableOpeningBalances = 'fims.opening_balances';
    private string $tableClosingSchedule = 'fims.closing_schedule';

    // Government Equity — the Closing counterpart to Opening Balance's own offsetting account.
    private const EQUITY_ACCOUNT_CODE = '3-01-01-020';

    /**
     * GET /closing_balance?fiscal_yr=2026&book_id=1
     * Preview the closing entry: every Revenue/Expense account with activity this fiscal
     * year/book, the amount that would zero it out, the net income/loss, and whether a
     * CLOSING JEV already exists (locked) for this fiscal_yr/book.
     */
    public function fetchClosingBalanceForm(?int $fiscalYr = null, ?int $bookId = null): array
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

            [$accounts, $totalRevenue, $totalExpense] = $this->computeClosingLines($fy, $bid);

            $existingJev = App\ExecuteRow(
                "SELECT jev.jev_id, jev.jev_no, st.name AS status
                 FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$fy}
                   AND jev.jev_classification = 'CLOSING'
                   " . ($bid ? "AND jev.book_id = {$bid}" : '') . "
                 ORDER BY jev.jev_id DESC
                 LIMIT 1",
                'DB'
            );
            $isLocked = $existingJev !== false && $existingJev['status'] === 'POSTED';
            // A CLOSING JEV that's neither POSTED nor REVERSED is working through the approval chain right now.
            $pendingJev = ($existingJev && !in_array($existingJev['status'], ['POSTED', 'REVERSED'], true)) ? $existingJev : null;
            [$unpostedJevs, $unpostedCount] = $this->findUnpostedJevs($fy, $bid);

            // The exact lines the closing entry would create (for the "review before submit" preview) — identical to
            // what closeFiscalYear() builds. [] when there's nothing to close.
            [$closingLines, , , , $linesError] = $bid ? $this->buildClosingLines($fy, $bid) : [[], 0, 0, 0, 'Select a book.'];

            return [
                'success' => true,
                'data' => [
                    'fiscal_yr' => $fy,
                    'book_id' => $bid,
                    'accounts' => $accounts,
                    'total_revenue' => $totalRevenue,
                    'total_expense' => $totalExpense,
                    'net_income' => round($totalRevenue - $totalExpense, 2),
                    'existing_closing_jev' => $existingJev ?: null,
                    'is_locked' => $isLocked,
                    'pending_closing_jev' => $pendingJev,
                    'unposted_jevs' => $unpostedJevs,
                    'unposted_count' => $unpostedCount,
                    'schedule' => $this->activeSchedule($fy, $bid),
                    'closing_lines' => $linesError === null ? $closingLines : [],
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('ClosingBalanceService::fetchClosingBalanceForm ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the closing balance preview.'];
        }
    }

    /**
     * POST /closing_balance
     * Recompute the closing entry server-side (never trusts client-supplied amounts) and create it as a DRAFT
     * CLOSING Journal Entry Voucher — it is NOT posted here. The draft then goes through the standard JEV approval
     * chain (DRAFT → Section Chief → Division Manager → Department Manager → POSTED) on the Journal Entry Voucher
     * page; the fiscal year is only actually closed when that chain reaches POSTED, at which point
     * DisbursementVoucherService::changeJevStatus() calls finalizeClosingJev() (carry-forward + notify Accounting).
     * Refuses if a CLOSING JEV is already POSTED, or already pending approval, for this fiscal_yr/book.
     */
    public function closeFiscalYear(int $fiscalYr, int $bookId, int $userId): array
    {
        try {
            if ($fiscalYr <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$fiscalYr}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid fiscal_yr is required.'];
            }
            if ($bookId <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableBooks} WHERE book_id = {$bookId}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid book_id is required.'];
            }

            // Latest CLOSING JEV for this FY/book: POSTED means already closed; any live (not POSTED, not REVERSED)
            // one means a closing entry is already working through the approval chain.
            $existing = App\ExecuteRow(
                "SELECT jev.jev_no, st.name AS status FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$fiscalYr} AND jev.book_id = {$bookId} AND jev.jev_classification = 'CLOSING'
                 ORDER BY jev.jev_id DESC LIMIT 1",
                'DB'
            );
            if ($existing && $existing['status'] === 'POSTED') {
                return ['success' => false, 'message' => 'Fiscal year ' . $fiscalYr . ' has already been closed for this book.'];
            }
            if ($existing && !in_array($existing['status'], ['POSTED', 'REVERSED'], true)) {
                return ['success' => false, 'message' => "A closing entry ({$existing['jev_no']}) is already pending approval for this book — approve or cancel it first."];
            }

            // Anything not yet POSTED is missing from the GL totals the closing is built on —
            // closing now would silently leave those transactions out of the year's result.
            [$unpostedJevs, $unpostedCount] = $this->findUnpostedJevs($fiscalYr, $bookId);
            if ($unpostedCount > 0) {
                $list = implode(', ', array_column($unpostedJevs, 'jev_no'));
                $more = $unpostedCount > count($unpostedJevs) ? ' and ' . ($unpostedCount - count($unpostedJevs)) . ' more' : '';

                return ['success' => false, 'message' => "Cannot close fiscal year {$fiscalYr}: {$unpostedCount} Journal Entry Voucher(s) are not yet posted ({$list}{$more}). Post or reverse them first."];
            }

            [$lines, $totalDebit, $totalCredit, $netIncome, $lineError] = $this->buildClosingLines($fiscalYr, $bookId);
            if ($lineError !== null) {
                return ['success' => false, 'message' => $lineError];
            }

            App\Execute('BEGIN', 'DB');
            try {
                $draftStatusId = App\ExecuteScalar(
                    "SELECT id FROM {$this->tableSettingsStatus} WHERE status_for = 'journal_entry_voucher' AND name = 'DRAFT'",
                    'DB'
                );
                $jevNo = $this->nextJevNumber($fiscalYr);
                $jevDate = $fiscalYr . '-12-31';

                $row = App\ExecuteRow(
                    "INSERT INTO {$this->tableJev}
                        (jev_no, jev_date, fiscal_yr, book_id, jev_classification, particulars, total_debit, total_credit, status_id, created_by)
                     VALUES (" . App\QuotedValue($jevNo, App\DataType::STRING, 'DB') . ', '
                        . App\QuotedValue($jevDate, App\DataType::STRING, 'DB') . ', '
                        . (int) $fiscalYr . ', ' . (int) $bookId . ", 'CLOSING', 'Closing Entry — Revenue & Expense sweep to Equity', "
                        . $totalDebit . ', ' . $totalCredit . ', '
                        . (int) $draftStatusId . ', ' . (int) $userId . ')
                     RETURNING jev_id',
                    'DB'
                );
                $jevId = (int) $row['jev_id'];

                $lineNo = 1;
                foreach ($lines as $line) {
                    App\Execute(
                        "INSERT INTO {$this->tableJevLines} (jev_id, line_number, account_code, debit, credit)
                         VALUES ({$jevId}, {$lineNo}, " . App\QuotedValue($line['account_code'], App\DataType::STRING, 'DB') . ', '
                            . (float) $line['debit'] . ', ' . (float) $line['credit'] . ')',
                        'DB'
                    );
                    $lineNo++;
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Exception $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            return [
                'success' => true,
                'message' => "Closing entry {$jevNo} created as a draft. Submit it for approval on the Journal Entry Voucher page — the year is closed once it's approved and posted.",
                'data' => [
                    'jev_id' => $jevId,
                    'jev_no' => $jevNo,
                    'status' => 'DRAFT',
                    'net_income' => $netIncome,
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('ClosingBalanceService::closeFiscalYear ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to prepare the closing entry.'];
        }
    }

    /**
     * Build the closing-entry lines for a fiscal_yr/book: each Revenue/Expense account zeroed by its opposite side,
     * plus the net income/(loss) to Government Equity. Returns [lines, totalDebit, totalCredit, netIncome, error|null]
     * — error non-null (and lines empty) means it can't be built (nothing to close, equity not postable, imbalance).
     * Shared by the preview endpoint and closeFiscalYear() so both show the identical entry.
     */
    private function buildClosingLines(int $fiscalYr, ?int $bookId): array
    {
        [$accounts, $totalRevenue, $totalExpense] = $this->computeClosingLines($fiscalYr, $bookId);
        $netIncome = round($totalRevenue - $totalExpense, 2);
        if (count($accounts) === 0) {
            return [[], 0.0, 0.0, 0.0, 'No Revenue or Expense activity found for this fiscal year/book — nothing to close.'];
        }
        $equityAccount = App\ExecuteRow(
            "SELECT account_code FROM {$this->tableCoa} WHERE account_code = " . App\QuotedValue(self::EQUITY_ACCOUNT_CODE, App\DataType::STRING, 'DB')
                . " AND posting_allowed = TRUE AND status = 'Active'",
            'DB'
        );
        if (!$equityAccount) {
            return [[], 0.0, 0.0, 0.0, 'Equity account ' . self::EQUITY_ACCOUNT_CODE . ' is not postable — cannot close.'];
        }

        $lines = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($accounts as $acc) {
            if ($acc['closing_debit'] > 0) {
                $lines[] = ['account_code' => $acc['account_code'], 'account_title' => $acc['account_title'] ?? '', 'debit' => $acc['closing_debit'], 'credit' => 0];
                $totalDebit += $acc['closing_debit'];
            } elseif ($acc['closing_credit'] > 0) {
                $lines[] = ['account_code' => $acc['account_code'], 'account_title' => $acc['account_title'] ?? '', 'debit' => 0, 'credit' => $acc['closing_credit']];
                $totalCredit += $acc['closing_credit'];
            }
        }
        if ($netIncome > 0) {
            $lines[] = ['account_code' => self::EQUITY_ACCOUNT_CODE, 'account_title' => 'Government Equity', 'debit' => 0, 'credit' => $netIncome];
            $totalCredit += $netIncome;
        } elseif ($netIncome < 0) {
            $lines[] = ['account_code' => self::EQUITY_ACCOUNT_CODE, 'account_title' => 'Government Equity', 'debit' => -$netIncome, 'credit' => 0];
            $totalDebit += -$netIncome;
        }
        $totalDebit = round($totalDebit, 2);
        $totalCredit = round($totalCredit, 2);
        if (abs($totalDebit - $totalCredit) > 0.01) {
            return [[], $totalDebit, $totalCredit, $netIncome, 'Closing entry failed to balance (debit ' . $totalDebit . ' vs credit ' . $totalCredit . ') — this should not happen.'];
        }

        return [$lines, $totalDebit, $totalCredit, $netIncome, null];
    }

    /**
     * Finalize the close once its CLOSING JEV has been approved & posted through the JEV chain — called by
     * DisbursementVoucherService::changeJevStatus() on the POSTED step. Carries balances forward into next year's
     * Opening Balance and notifies Accounting that the books are closed; retires any "closing scheduled" announcement.
     * Best-effort and idempotent-safe: never throws (a hiccup here must not undo the already-posted JEV).
     */
    public function finalizeClosingJev(int $jevId, int $userId): void
    {
        try {
            $jev = App\ExecuteRow(
                "SELECT jev.jev_no, jev.fiscal_yr, jev.book_id,
                        COALESCE((SELECT SUM(l.credit - l.debit) FROM {$this->tableJevLines} l
                                  WHERE l.jev_id = jev.jev_id AND l.account_code = " . App\QuotedValue(self::EQUITY_ACCOUNT_CODE, App\DataType::STRING, 'DB') . "), 0) AS net_income
                 FROM {$this->tableJev} jev
                 WHERE jev.jev_id = {$jevId} AND jev.jev_classification = 'CLOSING' AND jev.book_id IS NOT NULL",
                'DB'
            );
            if (!$jev) {
                return; // not a book-level closing JEV — nothing to finalize
            }
            $fiscalYr = (int) $jev['fiscal_yr'];
            $bookId   = (int) $jev['book_id'];
            $netIncome = round((float) $jev['net_income'], 2);

            $this->carryForwardToNextYear($fiscalYr, $bookId, $userId);
            $this->notifyAccountingClosed($fiscalYr, $bookId, (string) $jev['jev_no'], $netIncome, $userId);
            App\Execute(
                "UPDATE {$this->tableClosingSchedule} SET status = 'CLOSED', closed_at = CURRENT_TIMESTAMP
                 WHERE fiscal_yr = {$fiscalYr} AND book_id = {$bookId} AND status = 'SCHEDULED'",
                'DB'
            );
        } catch (\Throwable $e) {
            App\LogError('ClosingBalanceService::finalizeClosingJev ' . $e->getMessage());
        }
    }

    /** The Accounting user levels notified when a fiscal year is closed: Officer, Section Chief, Division Manager,
     *  Department Manager — the same roles that prepare/review/post the closing JEV (uac.user_levels). */
    private const ACCOUNTING_LEVELS = [10, 13, 14, 15];

    /**
     * Notify Accounting that the book has been closed and its CLOSING JEV posted. User levels in this system are
     * stored as a CSV on uac.users.user_level_id (uac.user_level_assignments is unused), so — like
     * NotificationService::toNextActors() — we resolve the ACTIVE users holding an Accounting level and fan out one
     * per-user notification each, deduped per (year, book, user) via event_key so re-closing a reversed year can't
     * double-notify. Best-effort and wrapped: a notification problem can never affect the already-committed close.
     */
    /** The ACTIVE users holding an Accounting level — the notification audience for both the "closing scheduled"
     *  heads-up and the "books closed" announcement. Levels live as a CSV on uac.users.user_level_id (the
     *  uac.user_level_assignments table is unused here), same resolution as NotificationService::toNextActors(). */
    private function accountingUserIds(): array
    {
        $levels = implode(',', self::ACCOUNTING_LEVELS);
        $rows = App\ExecuteRows(
            "SELECT DISTINCT u.user_id
             FROM uac.users u
             WHERE COALESCE(u.is_active, TRUE)
               AND EXISTS (
                 SELECT 1 FROM regexp_split_to_table(COALESCE(u.user_level_id, ''), ',') AS part(id)
                 WHERE part.id ~ '^\\s*-?\\d+\\s*\$' AND TRIM(part.id)::int IN ({$levels})
               )",
            'DB'
        ) ?: [];

        return array_values(array_filter(array_map(static fn ($r) => (int) ($r['user_id'] ?? 0), $rows), static fn ($v) => $v > 0));
    }

    private function notifyAccountingClosed(int $fiscalYr, int $bookId, string $jevNo, float $netIncome, int $userId): void
    {
        try {
            $ids = $this->accountingUserIds();
            if (!$ids) {
                return;
            }

            $bookName = (string) App\ExecuteScalar("SELECT name FROM {$this->tableBooks} WHERE book_id = {$bookId}", 'DB');
            $result   = $netIncome >= 0
                ? 'Net Income of ' . number_format($netIncome, 2)
                : 'Net Loss of ' . number_format(abs($netIncome), 2);
            $subject  = "Books closed — FY {$fiscalYr}" . ($bookName !== '' ? " ({$bookName})" : '');
            $body     = "The books for fiscal year {$fiscalYr}" . ($bookName !== '' ? " — {$bookName}" : '')
                . " have been closed. Closing Journal Entry Voucher {$jevNo} is posted, sweeping the year's {$result} to Government Equity. "
                . "Open the Post-Closing Trial Balance to review.";
            // Must start with "/" — NotificationService::safeLink() drops anything that isn't a relative same-origin path.
            $link     = "/TrialBalancePage?stage=postclosing&fiscal_yr={$fiscalYr}&book_id={$bookId}";

            foreach ($ids as $uid) {
                NotificationService::toUser($uid, $subject, $body, $link, [
                    'sender_id' => $userId > 0 ? $userId : null,
                    'event_key' => "closing:{$fiscalYr}:{$bookId}:{$uid}",
                ]);
            }
        } catch (\Throwable $e) {
            App\LogError('ClosingBalanceService::notifyAccountingClosed ' . $e->getMessage());
        }
    }

    /**
     * POST /closing_balance/announce
     * Announce an intent to close FY/book on a target cut-off date, giving Accounting a grace window to post or
     * approve still-pending JEVs before then. Supersedes any earlier SCHEDULED announcement for the same FY/book,
     * records the deadline (fims.closing_schedule), and notifies the Accounting team (with the pending-JEV list).
     * The actual close stays a separate, manual step (closeFiscalYear).
     */
    public function announceClosing(int $fiscalYr, int $bookId, string $targetDate, int $userId): array
    {
        try {
            if ($fiscalYr <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$fiscalYr}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid fiscal_yr is required.'];
            }
            if ($bookId <= 0 || (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableBooks} WHERE book_id = {$bookId}", 'DB') === 0) {
                return ['success' => false, 'message' => 'Valid book_id is required.'];
            }
            // Accept "YYYY-MM-DD", "YYYY-MM-DDTHH:MM" or "… HH:MM(:SS)"; must be a real, future moment.
            $ts = strtotime(str_replace('T', ' ', trim($targetDate)));
            if ($ts === false) {
                return ['success' => false, 'message' => 'A valid target close date is required.'];
            }
            if ($ts <= time()) {
                return ['success' => false, 'message' => 'The target close date must be in the future.'];
            }
            $targetSql = date('Y-m-d H:i:s', $ts);

            $alreadyClosed = App\ExecuteRow(
                "SELECT jev.jev_no FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$fiscalYr} AND jev.book_id = {$bookId}
                   AND jev.jev_classification = 'CLOSING' AND st.name = 'POSTED'",
                'DB'
            );
            if ($alreadyClosed) {
                return ['success' => false, 'message' => "Fiscal year {$fiscalYr} is already closed for this book ({$alreadyClosed['jev_no']})."];
            }

            App\Execute('BEGIN', 'DB');
            try {
                App\Execute(
                    "UPDATE {$this->tableClosingSchedule} SET status = 'CANCELLED'
                     WHERE fiscal_yr = {$fiscalYr} AND book_id = {$bookId} AND status = 'SCHEDULED'",
                    'DB'
                );
                $row = App\ExecuteRow(
                    "INSERT INTO {$this->tableClosingSchedule} (fiscal_yr, book_id, target_date, status, announced_by)
                     VALUES ({$fiscalYr}, {$bookId}, " . App\QuotedValue($targetSql, App\DataType::STRING, 'DB') . ", 'SCHEDULED', "
                        . ($userId > 0 ? (int) $userId : 'NULL') . ')
                     RETURNING id',
                    'DB'
                );
                App\Execute('COMMIT', 'DB');
            } catch (\Exception $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }
            $scheduleId = (int) ($row['id'] ?? 0);

            [$unpostedJevs, $unpostedCount] = $this->findUnpostedJevs($fiscalYr, $bookId);
            $this->notifyAccountingClosingScheduled($fiscalYr, $bookId, $ts, $scheduleId, $unpostedJevs, $unpostedCount, $userId);

            return [
                'success' => true,
                'message' => 'Closing announced for ' . date('M j, Y g:i A', $ts) . '. Accounting has been notified.',
                'data' => [
                    'schedule_id' => $scheduleId,
                    'target_date' => $targetSql,
                    'unposted_jevs' => $unpostedJevs,
                    'unposted_count' => $unpostedCount,
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('ClosingBalanceService::announceClosing ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to announce the closing.'];
        }
    }

    /** The active SCHEDULED announcement for this FY/book (for the preview banner), or null. */
    private function activeSchedule(int $fiscalYr, ?int $bookId): ?array
    {
        if (!$bookId) {
            return null;
        }
        // target_date_fmt is formatted here (e.g. "Dec 20, 2026 5:00 PM") so the page never has to parse Postgres'
        // "+08" timezone text, which browsers reject (Invalid Date).
        $row = App\ExecuteRow(
            "SELECT cs.id, cs.target_date,
                    to_char(cs.target_date, 'FMMon FMDD, YYYY FMHH12:MI AM') AS target_date_fmt,
                    cs.announced_at,
                    TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS announced_by_name
             FROM {$this->tableClosingSchedule} cs
             LEFT JOIN uac.users u ON u.user_id = cs.announced_by
             WHERE cs.fiscal_yr = {$fiscalYr} AND cs.book_id = {$bookId} AND cs.status = 'SCHEDULED'
             ORDER BY cs.id DESC LIMIT 1",
            'DB'
        );

        return $row ?: null;
    }

    /**
     * Heads-up to Accounting that a close is coming: the deadline plus the pending JEVs they need to post/approve
     * first. One per-user notification, linked to the Journal Entry Voucher page so recipients can act. event_key is
     * per announcement (schedule id) + user, so each new announcement notifies afresh but one announcement can't
     * double-send. Best-effort — never affects the announcement itself.
     */
    private function notifyAccountingClosingScheduled(int $fiscalYr, int $bookId, int $targetTs, int $scheduleId, array $pendingJevs, int $pendingCount, int $userId): void
    {
        try {
            $ids = $this->accountingUserIds();
            if (!$ids) {
                return;
            }
            $bookName = (string) App\ExecuteScalar("SELECT name FROM {$this->tableBooks} WHERE book_id = {$bookId}", 'DB');
            $when     = date('M j, Y g:i A', $targetTs);
            $subject  = "Closing scheduled — FY {$fiscalYr}" . ($bookName !== '' ? " ({$bookName})" : '') . " on {$when}";

            if ($pendingCount > 0) {
                $names = array_slice(array_map(static fn ($j) => (string) ($j['jev_no'] ?? ''), $pendingJevs), 0, 8);
                $more  = $pendingCount > count($names) ? ' and ' . ($pendingCount - count($names)) . ' more' : '';
                $action = "Please post or approve the {$pendingCount} pending Journal Entry Voucher(s) before then: "
                    . implode(', ', array_filter($names)) . $more . '.';
            } else {
                $action = 'No Journal Entry Vouchers are pending — the books are ready to close.';
            }
            $body = "The books for fiscal year {$fiscalYr}" . ($bookName !== '' ? " — {$bookName}" : '')
                . " are scheduled to be closed on {$when}. {$action}";
            $link = '/JournalEntryVoucher';

            foreach ($ids as $uid) {
                NotificationService::toUser($uid, $subject, $body, $link, [
                    'sender_id' => $userId > 0 ? $userId : null,
                    'event_key' => "closing-sched:{$scheduleId}:{$uid}",
                ]);
            }
        } catch (\Throwable $e) {
            App\LogError('ClosingBalanceService::notifyAccountingClosingScheduled ' . $e->getMessage());
        }
    }

    /**
     * JEVs for this fiscal_yr/book that are neither POSTED nor REVERSED (DRAFT, APPROVED, FOR_*
     * approval steps) — i.e. work in progress that the GL-based closing would not see. The
     * CLOSING JEV itself is excluded. Returns the first 20 for display plus the full count.
     *
     * @return array{0: array, 1: int} [rows (jev_no, jev_date, jev_classification, status, particulars), totalCount]
     */
    private function findUnpostedJevs(int $fiscalYr, ?int $bookId): array
    {
        $where = "jev.fiscal_yr = {$fiscalYr}
                  " . ($bookId ? "AND jev.book_id = {$bookId}" : '') . "
                  AND jev.jev_classification <> 'CLOSING'
                  AND st.name NOT IN ('POSTED', 'REVERSED')";

        $count = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableJev} jev
             JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE {$where}",
            'DB'
        );
        if ($count === 0) {
            return [[], 0];
        }

        $rows = App\ExecuteRows(
            "SELECT jev.jev_no, jev.jev_date, jev.jev_classification, st.name AS status, jev.particulars
             FROM {$this->tableJev} jev
             JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE {$where}
             ORDER BY jev.jev_date, jev.jev_no
             LIMIT 20",
            'DB'
        ) ?: [];

        return [$rows, $count];
    }

    /**
     * Reads live fims.general_ledger totals for every postable Revenue/Expense account in this
     * fiscal_yr/book and works out the line that would zero each one out. Revenue is credit-normal
     * (closing_debit = credit - debit); Expense is debit-normal (closing_credit = debit - credit).
     * Accounts with no net activity are left out — nothing to close on them.
     *
     * @return array{0: array, 1: float, 2: float} [accounts, totalRevenue, totalExpense]
     */
    private function computeClosingLines(int $fiscalYr, ?int $bookId): array
    {
        $rows = App\ExecuteRows(
            "SELECT
                ac.account_code,
                ac.account_title,
                ac.account_type,
                COALESCE(SUM(gl.debit), 0) AS total_debit,
                COALESCE(SUM(gl.credit), 0) AS total_credit
             FROM {$this->tableCoa} ac
             LEFT JOIN {$this->tableGl} gl
                ON gl.account_code = ac.account_code
                AND gl.fiscal_yr = {$fiscalYr}
                " . ($bookId ? "AND gl.book_id = {$bookId}" : '') . "
             WHERE ac.posting_allowed = TRUE
               AND ac.status = 'Active'
               AND ac.account_type IN ('Revenue', 'Expense')
             GROUP BY ac.account_code, ac.account_title, ac.account_type
             HAVING COALESCE(SUM(gl.debit), 0) <> 0 OR COALESCE(SUM(gl.credit), 0) <> 0
             ORDER BY ac.account_type, ac.account_code",
            'DB'
        ) ?: [];

        $accounts = [];
        $totalRevenue = 0.0;
        $totalExpense = 0.0;

        foreach ($rows as $row) {
            $debit = (float) $row['total_debit'];
            $credit = (float) $row['total_credit'];

            if ($row['account_type'] === 'Revenue') {
                $amount = round($credit - $debit, 2);
                $closingDebit = $amount > 0 ? $amount : 0;
                $closingCredit = $amount < 0 ? -$amount : 0;
                $totalRevenue += $amount;
            } else {
                $amount = round($debit - $credit, 2);
                $closingCredit = $amount > 0 ? $amount : 0;
                $closingDebit = $amount < 0 ? -$amount : 0;
                $totalExpense += $amount;
            }

            $accounts[] = [
                'account_code' => $row['account_code'],
                'account_title' => $row['account_title'],
                'account_type' => $row['account_type'],
                'current_debit' => $debit,
                'current_credit' => $credit,
                'closing_debit' => $closingDebit,
                'closing_credit' => $closingCredit,
            ];
        }

        return [$accounts, round($totalRevenue, 2), round($totalExpense, 2)];
    }

    /**
     * Generate the next JEV number for a given fiscal year. Pattern: JEV-YYYY-NNN, same
     * counter/format OpeningBalanceService uses — both are "SETUP" jev_type, same sequence space.
     */
    private function nextJevNumber(int $fiscalYear): string
    {
        $count = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableJev} WHERE fiscal_yr = {$fiscalYear}",
            'DB'
        );

        return 'JEV-' . $fiscalYear . '-' . str_pad($count + 1, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Automatically seeds (and posts) the NEXT fiscal year's Opening Balance from this year's
     * now-closed ending balances, reusing OpeningBalanceService's own carry-forward computation
     * and save path — so it's exactly the same figures/validation a manual carry-forward would
     * produce, just triggered automatically instead of requiring a separate click.
     *
     * Never fails the Closing itself — Closing has already committed by the time this runs.
     * Any reason it can't proceed (next year not configured, already locked, nothing to carry)
     * comes back as a 'skipped' status for the caller to show, not an exception.
     *
     * @return array{status: string, lines_saved?: int, reason?: string}
     */
    private function carryForwardToNextYear(int $fiscalYr, int $bookId, int $userId): array
    {
        try {
            $nextYear = $fiscalYr + 1;

            if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableFiscal} WHERE fiscal_yr = {$nextYear}", 'DB') === 0) {
                return ['status' => 'skipped', 'reason' => "Fiscal year {$nextYear} is not configured yet."];
            }

            $alreadyLocked = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM {$this->tableOpeningBalances} WHERE fiscal_yr = {$nextYear} AND book_id = {$bookId}",
                'DB'
            ) > 0;
            if (!$alreadyLocked) {
                $legacyJev = App\ExecuteRow(
                    "SELECT jev.jev_id FROM {$this->tableJev} jev
                     JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                     WHERE jev.fiscal_yr = {$nextYear}
                       AND jev.book_id = {$bookId}
                       AND jev.jev_classification = 'OPENING'
                       AND st.name = 'POSTED'
                       AND " . OpeningBalanceService::LEGACY_JEV_SQL,
                    'DB'
                );
                $alreadyLocked = $legacyJev !== false;
            }
            if ($alreadyLocked) {
                return ['status' => 'skipped', 'reason' => "Fiscal year {$nextYear} already has a saved Opening Balance for this book."];
            }

            $openingService = new OpeningBalanceService();
            $carry = $openingService->fetchCarryForward($nextYear, $bookId);
            if (!$carry['success']) {
                return ['status' => 'skipped', 'reason' => $carry['message']];
            }
            if (count($carry['data']['lines']) === 0) {
                return ['status' => 'skipped', 'reason' => 'No ending balances to carry forward.'];
            }

            $saveResult = $openingService->saveOpeningBalance([
                'fiscal_yr' => $nextYear,
                'book_id' => $bookId,
                'lines' => array_map(
                    fn ($line) => ['account_code' => $line['account_code'], 'debit' => $line['debit'], 'credit' => $line['credit']],
                    $carry['data']['lines']
                ),
            ], $userId, OpeningBalanceService::SOURCE_CARRY_FORWARD);

            if (!$saveResult['success']) {
                return ['status' => 'skipped', 'reason' => $saveResult['message'] ?? 'Failed to post the carried-forward Opening Balance.'];
            }

            return ['status' => 'posted', 'lines_saved' => $saveResult['data']['lines_saved'], 'fiscal_yr' => $nextYear];
        } catch (\Exception $e) {
            App\LogError('ClosingBalanceService::carryForwardToNextYear ' . $e->getMessage());

            return ['status' => 'skipped', 'reason' => 'An error occurred while carrying forward to next year.'];
        }
    }

    /**
     * POST /closing_balance/reverse
     * Reverses the POSTED CLOSING JEV for this fiscal_yr/book_id, unlocking the preview again.
     *
     * An Opening Balance is otherwise fully locked once submitted (no edit/reverse/clear via
     * its own page) — but a carried-forward one only exists because THIS Closing auto-created
     * it, so undoing the Closing also undoes that side effect automatically (via
     * OpeningBalanceService::deleteCarryForwardRows() — internal-only, no route of its own).
     * That only removes rows tagged source = CARRY_FORWARD; an Opening Balance a user entered by
     * hand for the next year (source = MANUAL) is never deleted by a reversal.
     * A legacy JEV-based next-year Opening (saved before this design existed) is a real posted
     * ledger transaction and is NOT auto-removed — that one still blocks, same as before.
     */
    public function reverseClosingBalance(int $fiscalYr, int $bookId, int $userId): array
    {
        try {
            if (!GlobalService::getUserRcScope()['is_admin']) {
                return ['success' => false, 'message' => 'Only an administrator can reverse a posted Closing Entry.', 'httpCode' => 403];
            }

            $jev = App\ExecuteRow(
                "SELECT jev.jev_id, jev.jev_no FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$fiscalYr}
                   AND jev.book_id = {$bookId}
                   AND jev.jev_classification = 'CLOSING'
                   AND st.name = 'POSTED'",
                'DB'
            );
            if (!$jev) {
                return ['success' => false, 'message' => "No posted Closing Entry found for fiscal year {$fiscalYr}, this book."];
            }

            $nextYear = $fiscalYr + 1;
            // Only rows the Closing itself auto-created (source = CARRY_FORWARD) may be removed.
            // A next-year Opening Balance typed in by hand (MANUAL) is left exactly as it is.
            $openingService = new OpeningBalanceService();
            $nextYearHasCarriedRows = $openingService->countCarryForwardRows($nextYear, $bookId) > 0;
            $nextYearHasManualRows = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM {$this->tableOpeningBalances}
                 WHERE fiscal_yr = {$nextYear} AND book_id = {$bookId}
                   AND source <> " . App\QuotedValue(OpeningBalanceService::SOURCE_CARRY_FORWARD, App\DataType::STRING, 'DB'),
                'DB'
            ) > 0;

            $legacyJev = App\ExecuteRow(
                "SELECT jev.jev_no FROM {$this->tableJev} jev
                 JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.fiscal_yr = {$nextYear}
                   AND jev.book_id = {$bookId}
                   AND jev.jev_classification = 'OPENING'
                   AND st.name = 'POSTED'
                   AND " . OpeningBalanceService::LEGACY_JEV_SQL,
                'DB'
            );
            if ($legacyJev) {
                return ['success' => false, 'message' => "Fiscal year {$nextYear} has a legacy Opening Balance JEV ({$legacyJev['jev_no']}) posted. Reverse that first — it's a real ledger transaction, not something this can clean up automatically."];
            }

            App\Execute('BEGIN', 'DB');
            try {
                if ($nextYearHasCarriedRows) {
                    $openingService->deleteCarryForwardRows($nextYear, $bookId);
                }

                $glService = new GeneralLedgerService();
                $result = $glService->reverseJev((int) $jev['jev_id'], $userId);
                if (!$result['success']) {
                    App\Execute('ROLLBACK', 'DB');

                    return $result;
                }
                App\Execute('COMMIT', 'DB');

                $msg = "Closing Entry {$jev['jev_no']} reversed — this fiscal year/book is unlocked again.";
                if ($nextYearHasCarriedRows) {
                    $msg .= " Fiscal year {$nextYear}'s carried-forward Opening Balance was removed along with it.";
                }
                if ($nextYearHasManualRows) {
                    $msg .= " Fiscal year {$nextYear}'s Opening Balance was entered manually, so it was left unchanged.";
                }

                return ['success' => true, 'message' => $msg, 'data' => $result['data']];
            } catch (\Exception $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }
        } catch (\Exception $e) {
            App\LogError('ClosingBalanceService::reverseClosingBalance ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to reverse the Closing Entry.'];
        }
    }
}
