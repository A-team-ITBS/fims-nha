<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Backs the Bank Reconciliation module (app/pages/bank-reconciliation-page.php),
 * Reports > Bank Reconciliation — see "01 - table/51 - fims_bank_reconciliations.sql"
 * for the table's docblock (book_balance snapshot caveat, one-per-account-per-month)
 * and "03 - alter_table/59 - bank_reconciliation_match_coa_template.sql" for the
 * official COA-style line-up this worksheet follows.
 *
 * Per Books: Book Balance (ending balance of the GL ledger register, see getLedger())
 *            Add:  Unrecorded Deposits, Credit Memo, Interest Income, Book Error (under)
 *            Less: Debit Memo, Withholding Tax, Bank Charges/Cost of Checkbooks, Book Error (over)
 *            = Adjusted Book Balance
 * Per Bank:  Bank Balance (manual, or the latest uploaded SOA balance)
 *            Add:  Deposit in Transit (auto-derived from the ledger's un-cleared debit
 *                  lines — see getLedger()/setCleared()), Bank Error (under)
 *            Less: Outstanding Checks (auto-derived, un-cleared credit lines), Bank Error (over)
 *            = Adjusted Bank Balance
 * Reconciled when both adjusted balances match (within a centavo, floating point).
 */
class BankReconciliationService
{
    private string $tableRecon       = 'fims.bank_reconciliations';
    private string $tableBankAccounts = 'fims.bank_accounts';
    private string $tableGl          = 'fims.general_ledger';
    private string $tableCleared     = 'fims.bank_reconciliation_cleared_items';
    private string $tableManualLines = 'fims.bank_reconciliation_manual_lines';
    private string $tableCoa         = 'fims.chart_of_accounts';
    private string $tableSoa         = 'fims.soa_transactions';
    private string $tableJev             = 'fims.journal_entry_vouchers';
    private string $tableSettingsStatus  = 'fims.settings_status';

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function num(mixed $v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** Postgres boolean as PDO may hand it back: true / 't' / 'true' / 1 / '1'. NULL and false → false. */
    private function isTrue(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1';
    }

    private function ok($data = [])
    {
        return json_encode(['success' => true, 'data' => $data]);
    }

    private function fail(string $message)
    {
        return json_encode(['success' => false, 'message' => $message]);
    }

    // ── Listing: one row per saved reconciliation only (every month, newest first). Bank accounts with no
    //    reconciliation yet are NOT listed — you create one from the "+ Bank Recon" button (pick bank + period). ──
    public function getList(array $params)
    {
        $search = trim((string) ($params['search'] ?? ''));
        $status = strtoupper(trim((string) ($params['status'] ?? '')));

        $where = ['1=1'];
        if ($search !== '') {
            $needle = $this->str('%' . $search . '%');
            $where[] = "(ba.account_name ILIKE {$needle} OR ba.account_number ILIKE {$needle} OR ba.bank_name ILIKE {$needle})";
        }
        $whereSql = implode(' AND ', $where);

        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                    r.reconciliation_id, r.period_year, r.period_month, r.period_start, r.as_of_date,
                    r.adjusted_book_balance, r.adjusted_bank_balance, r.bank_balance, r.status,
                    r.approval_status_id, ast.name AS approval_status, ast.color AS approval_color,
                    r.jev_id, r.jev_no, jst.name AS jev_status,
                    -- Whether there's anything for an adjusting JEV to post (see JEV_ITEMS/jevPrefill()) —
                    -- \"Create JEV\" has no reason to show on a row where every Per Books Add/Less item is zero.
                    (r.add_unrecorded_deposit > 0 OR r.add_credit_memo > 0 OR r.add_interest_income > 0 OR r.add_book_error_under > 0
                     OR r.less_debit_memo > 0 OR r.less_withholding_tax > 0 OR r.less_bank_charges > 0 OR r.less_book_error_over > 0) AS has_jev_items
             FROM {$this->tableBankAccounts} ba
             JOIN {$this->tableRecon} r ON r.bank_account_id = ba.bank_account_id
             LEFT JOIN {$this->tableSettingsStatus} ast ON ast.id = r.approval_status_id
             LEFT JOIN {$this->tableJev} jv ON jv.jev_id = r.jev_id
             LEFT JOIN {$this->tableSettingsStatus} jst ON jst.id = jv.status_id
             WHERE {$whereSql}
             ORDER BY ba.account_name, r.period_year DESC NULLS LAST, r.period_month DESC NULLS LAST",
            'DB'
        ) ?: [];

        if ($status !== '' && in_array($status, ['RECONCILED', 'UNRECONCILED', 'PENDING'], true)) {
            $rows = array_values(array_filter($rows, function ($r) use ($status) {
                $rowStatus = $r['status'] ?? 'PENDING';
                return $rowStatus === $status || ($status === 'PENDING' && $r['reconciliation_id'] === null);
            }));
        }

        // Postgres hands booleans back as true/'t'/'f'/etc depending on the driver — normalize before JSON
        // so the client's `r.has_jev_items` check is a real boolean, not a truthy non-empty 'f' string.
        foreach ($rows as &$r) {
            $r['has_jev_items'] = $this->isTrue($r['has_jev_items'] ?? null);
        }
        unset($r);

        return $this->ok($rows);
    }

    // ── Bank accounts for the "Bank" dropdown ──
    public function getBankAccounts()
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT bank_account_id, account_name, account_number, bank_name, account_code
             FROM {$this->tableBankAccounts}
             WHERE status = 'ACTIVE'
             ORDER BY account_name",
            'DB'
        ) ?: [];

        return $this->ok($rows);
    }

    // ── History for one bank account ──
    public function getHistory($bankAccountId)
    {
        $id = (int) $bankAccountId;
        $rows = App\ExecuteRowsAssociative(
            "SELECT * FROM {$this->tableRecon}
             WHERE bank_account_id = {$id}
             ORDER BY period_year DESC, period_month DESC",
            'DB'
        ) ?: [];

        return $this->ok($rows);
    }

    // ── One reconciliation ──
    public function getOne($id)
    {
        $row = $this->fetch((int) $id);
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }

        return $this->ok($row);
    }

    private function fetch(int $id): ?array
    {
        $row = App\ExecuteRow(
            "SELECT r.*, ba.account_name, ba.account_number, ba.bank_name
             FROM {$this->tableRecon} r
             JOIN {$this->tableBankAccounts} ba ON ba.bank_account_id = r.bank_account_id
             WHERE r.reconciliation_id = {$id}",
            'DB'
        ) ?: null;
        if ($row) {
            $row['approval'] = $this->approvalInfo($row);
            $row['manual_lines'] = $this->manualLines($id);
        }

        return $row;
    }

    // ══ Approval workflow: Draft -> Prepared -> Reviewed -> Certified Correct ══════════════════════
    // Statuses live in fims.settings_status (status_for = 'bank_reconciliation'); a status's next_actors says
    // who may act on a record that has REACHED it (see "03 - alter_table/71"). REVIEWED and CERTIFIED lock
    // the reconciliation until it is returned to DRAFT.
    private const APPROVAL_FOR = 'bank_reconciliation';
    private const APPROVAL_FLOW = ['DRAFT', 'PREPARED', 'REVIEWED', 'CERTIFIED'];
    private ?array $approvalStatusCache = null;

    /** @return array<string, array{id:int,name:string,color:?string,next_actors:?array}> keyed by status name */
    private function approvalStatuses(): array
    {
        if ($this->approvalStatusCache === null) {
            $this->approvalStatusCache = [];
            $rows = App\ExecuteRowsAssociative(
                "SELECT id, name, color, next_actors FROM {$this->tableSettingsStatus} WHERE status_for = " . $this->str(self::APPROVAL_FOR),
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $actors = $r['next_actors'];
                if (is_string($actors)) {
                    $actors = json_decode($actors, true);
                }
                $this->approvalStatusCache[$r['name']] = [
                    'id' => (int) $r['id'], 'name' => $r['name'], 'color' => $r['color'],
                    'next_actors' => is_array($actors) ? $actors : null,
                ];
            }
        }

        return $this->approvalStatusCache;
    }

    private function approvalStatusName(?int $statusId): string
    {
        foreach ($this->approvalStatuses() as $name => $s) {
            if ($s['id'] === (int) $statusId) {
                return $name;
            }
        }

        return 'DRAFT'; // NULL / unknown = never submitted
    }

    /** Superadmin = user level -1 (the built-in administrator, or a uac.users row listing -1). Fails closed. */
    private function isSuperAdmin(int $userId): bool
    {
        try {
            if ($userId === -1) {
                return true;
            }
            $raw = $userId > 0
                ? (string) App\ExecuteScalar("SELECT user_level_id FROM uac.users WHERE user_id = {$userId}", 'DB')
                : (string) App\CurrentUserLevel();
            foreach (explode(',', $raw) as $part) {
                if (trim($part) === '-1') {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            App\LogError('BankReconciliationService::isSuperAdmin ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Does this user match a settings_status.next_actors value — {"users": [ids], "userLevel": "<name>",
     * "department": "<name, optional>"}? A listed user id matches outright; otherwise the user must hold the
     * named user level (uac.users.user_level_id is a comma list) and, when a department is given, be in it.
     * Superadmins always match. Empty/NULL actors match nobody else.
     */
    private function userMatchesActors(?array $actors, int $userId): bool
    {
        if ($this->isSuperAdmin($userId)) {
            return true;
        }
        if (!$actors || $userId <= 0) {
            return false;
        }
        if (in_array($userId, array_map('intval', (array) ($actors['users'] ?? [])), true)) {
            return true;
        }
        $level = trim((string) ($actors['userLevel'] ?? ''));
        if ($level === '') {
            return false;
        }
        $dept = trim((string) ($actors['department'] ?? ''));
        $deptSql = $dept === '' ? '' : ' AND LOWER(TRIM(d.department_name)) = LOWER(' . $this->str($dept) . ')';
        $hit = App\ExecuteScalar(
            'SELECT 1 FROM uac.users u
             LEFT JOIN uac.departments d ON d.department_id = u.department_id
             WHERE u.user_id = ' . $userId . $deptSql . '
               AND EXISTS (
                 SELECT 1 FROM regexp_split_to_table(COALESCE(u.user_level_id, \'\'), \',\') AS part(id)
                 JOIN uac.user_levels ul ON part.id ~ \'^\s*-?\d+\s*$\' AND ul.user_level_id = TRIM(part.id)::int
                 WHERE LOWER(TRIM(ul.name)) = LOWER(' . $this->str($level) . ')
               )
             LIMIT 1',
            'DB'
        );

        return (bool) $hit;
    }

    /** Name / position of a signer for the sign-off lines and the printout. */
    private function signerCard($userId, $at): ?array
    {
        $userId = (int) $userId;
        if ($userId === 0 || $at === null) {
            return null;
        }
        if ($userId === -1) {
            return ['user_id' => -1, 'name' => 'Administrator', 'position' => null, 'at' => $at];
        }
        $u = App\ExecuteRow(
            "SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name,
                    p.position_title
             FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id
             WHERE u.user_id = {$userId}",
            'DB'
        );

        return ['user_id' => $userId, 'name' => $u['name'] ?? ('User #' . $userId), 'position' => $u['position_title'] ?? null, 'at' => $at];
    }

    /** Workflow state of one reconciliation row + what the CURRENT user may do next. */
    private function approvalInfo(array $row): array
    {
        $statuses = $this->approvalStatuses();
        $name = $this->approvalStatusName(isset($row['approval_status_id']) ? (int) $row['approval_status_id'] : null);
        $userId = (int) App\CurrentUserID();
        $can = fn (string $status) => $this->userMatchesActors($statuses[$status]['next_actors'] ?? null, $userId);
        $previous = ['PREPARED' => 'DRAFT', 'REVIEWED' => 'PREPARED', 'CERTIFIED' => 'REVIEWED'];
        $reached = fn (string $s) => array_search($name, self::APPROVAL_FLOW, true) >= array_search($s, self::APPROVAL_FLOW, true);
        // Superadmin bypasses the workflow: may skip steps and is not held back by the lock. The one thing that
        // still applies to everyone is that the two reconciled balances must match before anything is signed.
        $super = $this->isSuperAdmin($userId);
        $reconciled = ($row['status'] ?? '') === 'RECONCILED';

        return [
            'status'    => $name,
            'color'     => $statuses[$name]['color'] ?? '#6B7280',
            'bypass'    => $super,
            'locked'    => !$super && in_array($name, ['REVIEWED', 'CERTIFIED'], true),
            'prepared'  => $reached('PREPARED') ? $this->signerCard($row['prepared_by'] ?? null, $row['prepared_at'] ?? null) : null,
            'reviewed'  => $reached('REVIEWED') ? $this->signerCard($row['reviewed_by'] ?? null, $row['reviewed_at'] ?? null) : null,
            'certified' => $reached('CERTIFIED') ? $this->signerCard($row['certified_by'] ?? null, $row['certified_at'] ?? null) : null,
            // a reconciliation can only be signed as correct once both reconciled balances match
            'can_prepare' => $name === 'DRAFT' && ($row['status'] ?? '') === 'RECONCILED' && $can('DRAFT'),
            'can_review'  => ($name === 'PREPARED' && $can('PREPARED')) || ($super && $name === 'DRAFT' && $reconciled),
            'can_certify' => ($name === 'REVIEWED' && $can('REVIEWED')) || ($super && in_array($name, ['DRAFT', 'PREPARED'], true) && $reconciled),
            'can_return'  => isset($previous[$name]) && ($can($name) || $can($previous[$name])),
        ];
    }

    /** Move one reconciliation through the workflow. $action: prepare | review | certify | return. */
    public function workflow($id, string $action)
    {
        $id = (int) $id;
        $row = App\ExecuteRow("SELECT * FROM {$this->tableRecon} WHERE reconciliation_id = {$id}", 'DB');
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }
        $statuses = $this->approvalStatuses();
        foreach (self::APPROVAL_FLOW as $n) {
            if (!isset($statuses[$n])) {
                return $this->fail("The approval statuses are not set up (Settings Status, status_for = '" . self::APPROVAL_FOR . "').");
            }
        }
        $info = $this->approvalInfo($row);
        $uid = (int) App\CurrentUserID();

        switch ($action) {
            case 'prepare':
                if ($info['status'] !== 'DRAFT') {
                    return $this->fail('This reconciliation is already ' . $info['status'] . '.');
                }
                if (($row['status'] ?? '') !== 'RECONCILED') {
                    return $this->fail('Only a RECONCILED reconciliation can be marked Prepared — both reconciled balances must match first.');
                }
                if (!$info['can_prepare']) {
                    return $this->fail('You are not allowed to prepare this reconciliation.');
                }
                $set = "approval_status_id = {$statuses['PREPARED']['id']}, prepared_by = {$uid}, prepared_at = CURRENT_TIMESTAMP, reviewed_by = NULL, reviewed_at = NULL, certified_by = NULL, certified_at = NULL";
                break;
            case 'review':
                if (!$info['can_review']) {
                    if ($info['status'] === 'DRAFT' && ($row['status'] ?? '') !== 'RECONCILED') {
                        return $this->fail('Only a RECONCILED reconciliation can be signed — both reconciled balances must match first.');
                    }

                    return $this->fail($info['status'] === 'PREPARED' ? 'You are not allowed to review this reconciliation.' : 'Only a Prepared reconciliation can be reviewed.');
                }
                $set = "approval_status_id = {$statuses['REVIEWED']['id']}, reviewed_by = {$uid}, reviewed_at = CURRENT_TIMESTAMP, certified_by = NULL, certified_at = NULL";
                if ($info['status'] === 'DRAFT') { // superadmin skipped "Prepared": sign that step too, so no sign-off line is left blank
                    $set .= ", prepared_by = {$uid}, prepared_at = CURRENT_TIMESTAMP";
                }
                break;
            case 'certify':
                if (!$info['can_certify']) {
                    if ($info['status'] === 'DRAFT' && ($row['status'] ?? '') !== 'RECONCILED') {
                        return $this->fail('Only a RECONCILED reconciliation can be signed — both reconciled balances must match first.');
                    }

                    return $this->fail($info['status'] === 'REVIEWED' ? 'You are not allowed to certify this reconciliation.' : 'Only a Reviewed reconciliation can be certified.');
                }
                $set = "approval_status_id = {$statuses['CERTIFIED']['id']}, certified_by = {$uid}, certified_at = CURRENT_TIMESTAMP";
                if (in_array($info['status'], ['DRAFT', 'PREPARED'], true)) { // superadmin skipped steps: sign them too
                    $set .= ", reviewed_by = {$uid}, reviewed_at = CURRENT_TIMESTAMP";
                }
                if ($info['status'] === 'DRAFT') {
                    $set .= ", prepared_by = {$uid}, prepared_at = CURRENT_TIMESTAMP";
                }
                break;
            case 'return':
                if (!$info['can_return']) {
                    return $this->fail($info['status'] === 'DRAFT' ? 'This reconciliation is already a Draft.' : 'You are not allowed to return this reconciliation to Draft.');
                }
                $set = "approval_status_id = {$statuses['DRAFT']['id']}, prepared_at = NULL, reviewed_by = NULL, reviewed_at = NULL, certified_by = NULL, certified_at = NULL";
                break;
            default:
                return $this->fail('Unknown action.');
        }

        App\Execute("UPDATE {$this->tableRecon} SET {$set}, updated_at = CURRENT_TIMESTAMP WHERE reconciliation_id = {$id}", 'DB');
        $fresh = $this->fetch($id);

        return $this->ok(['approval' => $fresh['approval']]);
    }

    /** Is any REVIEWED/CERTIFIED reconciliation of this bank account covering this GL line's date? */
    private function isGlLineLocked(int $bankAccountId, int $glId): bool
    {
        return (bool) App\ExecuteScalar(
            "SELECT 1 FROM {$this->tableRecon} r
             JOIN {$this->tableSettingsStatus} st ON st.id = r.approval_status_id AND st.status_for = " . $this->str(self::APPROVAL_FOR) . "
             JOIN {$this->tableGl} g ON g.gl_id = {$glId}
             WHERE r.bank_account_id = {$bankAccountId} AND st.name IN ('REVIEWED', 'CERTIFIED')
               AND g.posting_date >= COALESCE(r.period_start, date_trunc('month', r.as_of_date)::date)
               AND g.posting_date <= r.as_of_date
             LIMIT 1",
            'DB'
        );
    }

    private function isReconLocked(int $reconciliationId): bool
    {
        return (bool) App\ExecuteScalar(
            "SELECT 1 FROM {$this->tableRecon} r
             JOIN {$this->tableSettingsStatus} st ON st.id = r.approval_status_id AND st.status_for = " . $this->str(self::APPROVAL_FOR) . "
             WHERE r.reconciliation_id = {$reconciliationId} AND st.name IN ('REVIEWED', 'CERTIFIED')
             LIMIT 1",
            'DB'
        );
    }

    // ── Free-form reconciling item (Particulars/Doc Type/Ref/Amount) alongside the fixed Add/Less
    //    categories, on either side of the worksheet (side = BOOKS or BANK) — see
    //    "01 - table/71 - fims_bank_reconciliation_manual_lines.sql" and its "side" alter (108). Net
    //    total per side feeds into that side's Adjusted Balance (see save()). ──
    private function manualLines(int $reconciliationId): array
    {
        return App\ExecuteRowsAssociative(
            "SELECT manual_line_id, side, particulars, doc_type, ref_no, amount
             FROM {$this->tableManualLines} WHERE reconciliation_id = {$reconciliationId} ORDER BY manual_line_id",
            'DB'
        ) ?: [];
    }

    public function addManualLine($reconciliationId, array $data)
    {
        $rid = (int) $reconciliationId;
        $recon = App\ExecuteRow("SELECT reconciliation_id FROM {$this->tableRecon} WHERE reconciliation_id = {$rid}", 'DB');
        if (!$recon) {
            return $this->fail('Reconciliation not found — save the worksheet first.');
        }
        $userId = (int) App\CurrentUserID();
        if (!$this->isSuperAdmin($userId) && $this->isReconLocked($rid)) {
            return $this->fail('This period\'s reconciliation is Reviewed/Certified and locked. Return it to Draft to add a line.');
        }

        $side = strtoupper(trim((string) ($data['side'] ?? 'BOOKS')));
        if (!in_array($side, ['BOOKS', 'BANK'], true)) {
            $side = 'BOOKS';
        }
        $particulars = trim((string) ($data['particulars'] ?? ''));
        if ($particulars === '') {
            return $this->fail('Particulars is required.');
        }
        $docType = trim((string) ($data['doc_type'] ?? ''));
        $refNo = trim((string) ($data['ref_no'] ?? ''));
        $amount = round($this->num($data['amount'] ?? 0), 2);
        if (abs($amount) < 0.01) {
            return $this->fail('Enter a non-zero amount.');
        }

        App\Execute(
            "INSERT INTO {$this->tableManualLines} (reconciliation_id, side, particulars, doc_type, ref_no, amount, created_by)
             VALUES ({$rid}, " . $this->str($side) . ', ' . $this->str($particulars) . ', '
                . ($docType !== '' ? $this->str($docType) : 'NULL') . ', '
                . ($refNo !== '' ? $this->str($refNo) : 'NULL') . ", {$amount}, " . ($userId > 0 ? $userId : 'NULL') . ')',
            'DB'
        );

        return $this->ok(['lines' => $this->manualLines($rid)]);
    }

    public function deleteManualLine($manualLineId)
    {
        $id = (int) $manualLineId;
        $line = App\ExecuteRow(
            "SELECT reconciliation_id FROM {$this->tableManualLines} WHERE manual_line_id = {$id}",
            'DB'
        );
        if (!$line) {
            return $this->fail('Line not found.');
        }
        $rid = (int) $line['reconciliation_id'];
        $userId = (int) App\CurrentUserID();
        if (!$this->isSuperAdmin($userId) && $this->isReconLocked($rid)) {
            return $this->fail('This period\'s reconciliation is Reviewed/Certified and locked. Return it to Draft to remove a line.');
        }

        App\Execute("DELETE FROM {$this->tableManualLines} WHERE manual_line_id = {$id}", 'DB');

        return $this->ok(['lines' => $this->manualLines($rid)]);
    }

    /**
     * A bank account is tagged with its GL control account's code (e.g. "1-01-02-010"), but
     * postings land in fims.general_ledger under that account's SL child codes (e.g.
     * "1-01-02-010-01" — see fims.chart_of_accounts.parent_account_id, same convention as
     * GeneralLedgerService::fetchGlSubLedgers()). An exact account_code match therefore misses
     * every posting; this resolves the control code plus all of its SL children so the ledger
     * SQL can match on the whole set via IN (...).
     */
    private function resolveAccountCodes(string $accountCode): array
    {
        $children = App\ExecuteRowsAssociative(
            "SELECT c.account_code
             FROM {$this->tableCoa} c
             JOIN {$this->tableCoa} parent ON parent.account_id = c.parent_account_id
             WHERE parent.account_code = " . $this->str($accountCode),
            'DB'
        ) ?: [];

        return array_merge([$accountCode], array_column($children, 'account_code'));
    }

    /**
     * Net (debit - credit) Opening Balance for a bank account's GL codes, from the Opening Balance
     * module (fims.opening_balances). Those rows are NOT posted to fims.general_ledger, so a balance
     * read from the GL alone misses them — same reason GeneralLedgerService adds them on top.
     * Only the EARLIEST fiscal year's row per book/account counts (later years' openings are
     * carry-forwards of the prior close and would double count — the same rule the Trial Balance
     * and General Ledger use for a multi-year range), and only if that fiscal year has started by
     * $upToDate, so a period before the opening year is unaffected.
     */
    private function getOpeningBalance(string $codeList, string $upToDate): float
    {
        $year = (int) substr($upToDate, 0, 4);
        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(ob.debit - ob.credit), 0) AS bal
             FROM fims.opening_balances ob
             WHERE ob.account_code IN ({$codeList})
               AND ob.fiscal_yr <= {$year}
               AND ob.fiscal_yr = (SELECT MIN(o2.fiscal_yr) FROM fims.opening_balances o2
                                   WHERE o2.book_id = ob.book_id AND o2.account_code = ob.account_code)",
            'DB'
        );

        return round((float) ($row['bal'] ?? 0), 2);
    }

    /**
     * Cumulative balance (debit - credit) of a bank account's tagged GL
     * account_code in the General Ledger, as of (and including) $asOfDate.
     * Same "Autofilled SL Balance" idea the sketch calls for. Returns null
     * when the bank account has no GL account tagged yet (nothing to
     * auto-fill — the page falls back to manual entry).
     */
    public function getBookBalance($bankAccountId, $asOfDate)
    {
        $id = (int) $bankAccountId;
        $bank = App\ExecuteRow(
            "SELECT account_code, account_name FROM {$this->tableBankAccounts} WHERE bank_account_id = {$id}",
            'DB'
        );
        if (!$bank) {
            return $this->fail('Bank account not found.');
        }
        if (empty($bank['account_code'])) {
            return $this->ok(['book_balance' => null, 'message' => 'This bank account has no GL account tagged yet — enter the Book Balance manually.']);
        }

        $date = $this->str($asOfDate);
        $codeList = implode(',', array_map(fn ($c) => $this->str($c), $this->resolveAccountCodes($bank['account_code'])));
        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(debit - credit), 0) AS bal
             FROM {$this->tableGl}
             WHERE account_code IN ({$codeList})
               AND posting_date <= {$date}",
            'DB'
        );

        $opening = $this->getOpeningBalance($codeList, (string) $asOfDate);

        return $this->ok(['book_balance' => round((float) ($row['bal'] ?? 0) + $opening, 2)]);
    }

    // Balance of the most recent uploaded SOA line on/before $asOfDate — the
    // actual bank-statement balance, same "latest" convention as
    // CashPositionSoaService::getLatestSoaBalance(). Null when nothing has
    // been uploaded yet for this account.
    private function getLatestSoaBalance(int $bankAccountId, string $asOfDate): array
    {
        $row = App\ExecuteRow(
            "SELECT balance, transaction_date FROM {$this->tableSoa}
             WHERE bank_account_id = {$bankAccountId} AND balance IS NOT NULL
               AND transaction_date <= " . $this->str($asOfDate) . '
             ORDER BY transaction_date DESC, soa_transaction_id DESC LIMIT 1',
            'DB'
        );

        return [
            'balance' => $row ? round((float) $row['balance'], 2) : null,
            'as_of_date' => $row['transaction_date'] ?? null,
        ];
    }

    /** Check-number key: upper-case alphanumerics with leading zeros dropped, so "CHECK NO. 001" and "001" compare equal. */
    private function checkKey(?string $s): string
    {
        return ltrim(strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $s)), '0');
    }

    /** The check number a book line refers to (e.g. "Payment via CHECK NO. 001" -> "1"), or '' when it has none. */
    private function bookCheckNo(array $gl): string
    {
        foreach ([$gl['doc_ref_no'] ?? '', $gl['description'] ?? ''] as $text) {
            if (preg_match('/CHECK\s*(?:NO\.?|NUMBER|#)\s*:?\s*([A-Za-z0-9\-]+)/i', (string) $text, $m)) {
                return $this->checkKey($m[1]);
            }
        }

        return '';
    }

    /**
     * Ledger register for one bank account, period $periodStart through
     * $asOfDate inclusive: a Beginning Balance (everything strictly BEFORE
     * $periodStart — never re-listed as a row, so nothing is double-counted
     * between the aggregate and the line items), every posted GL line for
     * the account's tagged GL account_code within the period, a running
     * balance, and whether each line has cleared the bank yet. "Cleared" is
     * only ever set by the user (fims.bank_reconciliation_cleared_items.forced_cleared —
     * see setCleared()), optionally with an explicit pair to a bank statement (SOA) line
     * (soa_transaction_id). Same-check-number lines are offered as suggestions only. Mirrors the Date/Reference/Particulars/Debit/Credit/
     * Balance register the worksheet is built from.
     */
    public function getLedger($bankAccountId, $periodStart, $asOfDate)
    {
        $id = (int) $bankAccountId;
        $bank = App\ExecuteRow(
            "SELECT bank_account_id, account_code, account_name FROM {$this->tableBankAccounts} WHERE bank_account_id = {$id}",
            'DB'
        );
        if (!$bank) {
            return $this->fail('Bank account not found.');
        }
        if (empty($bank['account_code'])) {
            return $this->ok(['has_gl_account' => false, 'beginning_balance' => 0, 'rows' => [], 'ending_balance' => 0, 'outstanding_deposits' => [], 'outstanding_checks' => [], 'soa_rows' => []]);
        }

        $codeList = implode(',', array_map(fn ($c) => $this->str($c), $this->resolveAccountCodes($bank['account_code'])));
        $start = $this->str($periodStart);
        $date = $this->str($asOfDate);

        $beginRow = App\ExecuteRow(
            "SELECT COALESCE(SUM(debit - credit), 0) AS bal
             FROM {$this->tableGl}
             WHERE account_code IN ({$codeList}) AND posting_date < {$start}",
            'DB'
        );
        // GL activity before the period + the Opening Balance module's figure (not posted to the GL).
        $beginningBalance = round((float) ($beginRow['bal'] ?? 0) + $this->getOpeningBalance($codeList, (string) $periodStart), 2);

        $rows = App\ExecuteRowsAssociative(
            "SELECT g.gl_id, g.posting_date, g.reference_no, g.doc_ref_no, g.description, g.debit, g.credit,
                    c.forced_cleared, c.soa_transaction_id AS paired_soa_id
             FROM {$this->tableGl} g
             LEFT JOIN {$this->tableCleared} c ON c.gl_id = g.gl_id AND c.bank_account_id = {$id}
             WHERE g.account_code IN ({$codeList}) AND g.posting_date >= {$start} AND g.posting_date <= {$date}
             ORDER BY g.posting_date, g.gl_id",
            'DB'
        ) ?: [];

        foreach ($rows as &$row) {
            $row['debit'] = $this->num($row['debit']);
            $row['credit'] = $this->num($row['credit']);        }
        unset($row);

        $soaBalance = $this->getLatestSoaBalance($id, $asOfDate);
        $glById = [];
        foreach ($rows as $r) {
            $glById[$r['gl_id']] = $r;
        }

        // Bank side of the same period.
        $soaRows = App\ExecuteRowsAssociative(
            "SELECT soa_transaction_id, transaction_date, description, debit_amount, credit_amount, check_no
             FROM {$this->tableSoa}
             WHERE bank_account_id = {$id} AND transaction_date >= {$start} AND transaction_date <= {$date}
             ORDER BY transaction_date, soa_transaction_id",
            'DB'
        ) ?: [];
        foreach ($soaRows as &$soaRow) {
            $soaRow['soa_transaction_id'] = (int) $soaRow['soa_transaction_id'];
            $soaRow['debit_amount'] = $this->num($soaRow['debit_amount']);
            $soaRow['credit_amount'] = $this->num($soaRow['credit_amount']);
        }
        unset($soaRow);

        // The basis for "Matched" is a RECORDED pair (the user's explicit choice), never a guess from
        // amount/date. soa_id => gl_id for every book line ever cleared against a bank line — queried
        // globally (not just this period's $rows) so a bank statement line carried forward from a
        // prior month (below) is correctly recognized as already matched, even if the book line that
        // cleared it posted in yet another period.
        $pairedSoa = [];
        foreach (App\ExecuteRowsAssociative(
            "SELECT soa_transaction_id, gl_id FROM {$this->tableCleared}
             WHERE bank_account_id = {$id} AND forced_cleared = TRUE AND soa_transaction_id IS NOT NULL",
            'DB'
        ) ?: [] as $pc) {
            $pairedSoa[(int) $pc['soa_transaction_id']] = (int) $pc['gl_id'];
        }

        // Carried forward from any prior period: a bank statement line the bank already recorded (e.g.
        // a bank charge or interest) but still has no matching book entry, not just for the one month
        // it was uploaded — it stays a live Unmatched item on every worksheet until the book records it
        // (then it is matched here the same way a current-month line is, via the tick/picker below).
        foreach (App\ExecuteRowsAssociative(
            "SELECT soa_transaction_id, transaction_date, description, debit_amount, credit_amount, check_no
             FROM {$this->tableSoa}
             WHERE bank_account_id = {$id} AND transaction_date < {$start}
             ORDER BY transaction_date, soa_transaction_id",
            'DB'
        ) ?: [] as $cf) {
            $sid = (int) $cf['soa_transaction_id'];
            if (isset($pairedSoa[$sid])) {
                continue; // already matched (possibly to a GL line from some other period) — no longer a live item
            }
            $soaRows[] = [
                'soa_transaction_id' => $sid,
                'transaction_date' => $cf['transaction_date'],
                'description' => $cf['transaction_date'] . ' — ' . ($cf['description'] ?? ''),
                'debit_amount' => $this->num($cf['debit_amount']),
                'credit_amount' => $this->num($cf['credit_amount']),
                'check_no' => $cf['check_no'],
                'is_carried_forward' => true,
            ];
        }

        // A paired bank line may sit outside this window (or the amount may differ) — load them for the warning.
        $pairSoaById = [];
        if ($pairedSoa) {
            $ids = implode(',', array_keys($pairedSoa));
            foreach (App\ExecuteRowsAssociative("SELECT soa_transaction_id, debit_amount, credit_amount FROM {$this->tableSoa} WHERE soa_transaction_id IN ({$ids})", 'DB') ?: [] as $s) {
                $pairSoaById[(int) $s['soa_transaction_id']] = $s;
            }
        }

        // SUGGESTIONS only (never ticked for the user): a book check line and a bank line carrying the SAME
        // check number. Amount is not required — a check-number match with a different amount is exactly the
        // case worth surfacing (flagged as an amount difference).
        $suggestGl = [];   // gl_id  => soa_id
        $suggestSoa = [];  // soa_id => gl_id
        foreach ($rows as $r) {
            if ($r['credit'] <= 0 || ($this->isTrue($r['forced_cleared']) && $r['paired_soa_id'] !== null)) {
                continue;
            }
            $key = $this->bookCheckNo($r);
            if ($key === '') {
                continue;
            }
            foreach ($soaRows as $s) {
                $sid = $s['soa_transaction_id'];
                if (isset($pairedSoa[$sid]) || isset($suggestSoa[$sid]) || $s['debit_amount'] <= 0 || $this->checkKey($s['check_no']) !== $key) {
                    continue;
                }
                $suggestGl[(int) $r['gl_id']] = $sid;
                $suggestSoa[$sid] = (int) $r['gl_id'];
                break;
            }
        }
        $soaById = [];
        foreach ($soaRows as $s) {
            $soaById[$s['soa_transaction_id']] = $s;
        }
        // Amount of one book line vs one bank line (book debit pairs with bank credit, book credit with bank debit).
        $amountsDiffer = function (array $gl, array $soa): bool {
            $isDeposit = $gl['debit'] > 0;
            $bookAmt = $isDeposit ? $gl['debit'] : $gl['credit'];
            $bankAmt = (float) ($isDeposit ? $soa['credit_amount'] : $soa['debit_amount']);

            return abs($bookAmt - $bankAmt) >= 0.01;
        };

        $running = $beginningBalance;
        $outstandingDeposits = [];
        $outstandingChecks = [];
        foreach ($rows as &$row) {
            $running = round($running + $row['debit'] - $row['credit'], 2);
            $row['balance'] = $running;
            // Cleared only when the user ticked it. Paired = also tied to a specific bank line.
            $row['cleared'] = $this->isTrue($row['forced_cleared']);
            $pairedId = ($row['cleared'] && $row['paired_soa_id'] !== null) ? (int) $row['paired_soa_id'] : null;
            $row['soa_id'] = $pairedId;
            $row['soa_matched'] = $pairedId !== null;
            $row['suggested_soa_id'] = $pairedId === null ? ($suggestGl[(int) $row['gl_id']] ?? null) : null;
            $otherSoa = $pairedId !== null ? ($pairSoaById[$pairedId] ?? null) : (isset($row['suggested_soa_id']) ? ($soaById[$row['suggested_soa_id']] ?? null) : null);
            $row['amount_mismatch'] = $otherSoa !== null && $amountsDiffer($row, $otherSoa);
            $row['overridden'] = $row['forced_cleared'] !== null;
            unset($row['forced_cleared'], $row['paired_soa_id']);

            if (!$row['cleared']) {
                if ($row['debit'] > 0) {
                    $outstandingDeposits[] = $row;
                } elseif ($row['credit'] > 0) {
                    $outstandingChecks[] = $row;
                }
            }
        }
        unset($row);

        // Carried forward from any prior period: a GL line dated before this period that has never
        // been marked cleared (regardless of how long ago it posted) is still a live reconciling item
        // — standard practice is to keep a deposit in transit / outstanding check on the worksheet
        // until it actually clears, not just for the one month it was issued. These are NOT added to
        // $rows (that would double count — $beginningBalance above already includes their effect on
        // the running balance); they only widen the Deposit in Transit / Outstanding Checks lists the
        // Per Bank side reads. Flagged is_carried_forward so the UI can offer a plain "mark cleared"
        // action for them (see setCleared() — same gl_id-keyed toggle as any other line).
        $carriedForwardRows = App\ExecuteRowsAssociative(
            "SELECT g.gl_id, g.posting_date, g.reference_no, g.description, g.debit, g.credit
             FROM {$this->tableGl} g
             LEFT JOIN {$this->tableCleared} c ON c.gl_id = g.gl_id AND c.bank_account_id = {$id}
             WHERE g.account_code IN ({$codeList}) AND g.posting_date < {$start}
               AND COALESCE(c.forced_cleared, FALSE) = FALSE
             ORDER BY g.posting_date, g.gl_id",
            'DB'
        ) ?: [];
        foreach ($carriedForwardRows as $cf) {
            $debit = $this->num($cf['debit']);
            $credit = $this->num($cf['credit']);
            $item = [
                'gl_id' => (int) $cf['gl_id'],
                'posting_date' => $cf['posting_date'],
                'reference_no' => $cf['reference_no'],
                'description' => $cf['posting_date'] . ' — ' . ($cf['description'] ?? ''),
                'debit' => $debit,
                'credit' => $credit,
                'is_carried_forward' => true,
            ];
            if ($debit > 0) {
                $outstandingDeposits[] = $item;
            } elseif ($credit > 0) {
                $outstandingChecks[] = $item;
            }
        }

        // Bank side of the same period, for the user to visually match against the
        // book-side rows above — each line flagged with the GL line it was explicitly
        // paired with (or a check-number suggestion), or left unmatched (a bank-only item, e.g. a
        // charge/interest the book hasn't recorded yet — see Per Book's Credit
        // Memo/Interest Income/Debit Memo fields).
        foreach ($soaRows as &$soaRow) {
            $sid = $soaRow['soa_transaction_id'];
            $matchedGlId = $pairedSoa[$sid] ?? null;
            $suggestedGlId = $matchedGlId === null ? ($suggestSoa[$sid] ?? null) : null;
            $soaRow['matched'] = $matchedGlId !== null;
            $soaRow['matched_gl_id'] = $matchedGlId;
            $soaRow['matched_reference_no'] = $matchedGlId !== null ? ($glById[$matchedGlId]['reference_no'] ?? null) : null;
            $soaRow['suggested_gl_id'] = $suggestedGlId;
            $soaRow['suggested_reference_no'] = $suggestedGlId !== null ? ($glById[$suggestedGlId]['reference_no'] ?? null) : null;
            $linkedGl = $matchedGlId ?? $suggestedGlId;
            $soaRow['amount_mismatch'] = $linkedGl !== null && isset($glById[$linkedGl]) && $amountsDiffer($glById[$linkedGl], $soaRow);
        }
        unset($soaRow);

        return $this->ok([
            'has_gl_account' => true,
            'beginning_balance' => $beginningBalance,
            'rows' => $rows,
            'ending_balance' => $running,
            'outstanding_deposits' => $outstandingDeposits,
            'outstanding_checks' => $outstandingChecks,
            'soa_bank_balance' => $soaBalance['balance'],
            'soa_as_of_date' => $soaBalance['as_of_date'],
            'soa_rows' => $soaRows,
        ]);
    }

    // ── Toggle whether one GL line has cleared the bank — always an explicit
    // override (TRUE forces cleared, FALSE forces NOT cleared even if the SOA
    // auto-match says otherwise). See getLedger()'s forced_cleared handling. ──
    //
    // $soaId (optional, only with $cleared = true) records the EXPLICIT pair: this book line was cleared
    // against that exact bank statement line. Un-ticking always clears the pair. A bank line can belong
    // to one book line only — pairing it again releases it from the previous one.
    public function setCleared($bankAccountId, $glId, bool $cleared, $soaId = null)
    {
        $id = (int) $bankAccountId;
        $gl = (int) $glId;
        $userId = (int) App\CurrentUserID();
        $soa = ($cleared && $soaId) ? (int) $soaId : null;
        $warning = null;

        if (!$this->isSuperAdmin($userId) && $this->isGlLineLocked($id, $gl)) {
            return $this->fail('This period\'s reconciliation is Reviewed/Certified and locked. Return it to Draft to change what has cleared.');
        }

        if ($soa !== null) {
            $s = App\ExecuteRow("SELECT debit_amount, credit_amount FROM {$this->tableSoa} WHERE soa_transaction_id = {$soa} AND bank_account_id = {$id}", 'DB');
            if (!$s) {
                return $this->fail('That bank statement line does not belong to this bank account.');
            }
            $g = App\ExecuteRow("SELECT debit, credit FROM {$this->tableGl} WHERE gl_id = {$gl}", 'DB');
            if (!$g) {
                return $this->fail('Book ledger line not found.');
            }
            $isDeposit = $this->num($g['debit']) > 0;
            $bankAmt = $this->num($isDeposit ? $s['credit_amount'] : $s['debit_amount']);
            if ($bankAmt <= 0) {
                return $this->fail($isDeposit
                    ? 'A book deposit (debit) can only be paired with a bank credit.'
                    : 'A book payment (credit) can only be paired with a bank debit.');
            }
            $bookAmt = $isDeposit ? $this->num($g['debit']) : $this->num($g['credit']);
            if (abs($bookAmt - $bankAmt) >= 0.01) {
                $warning = 'Amounts differ: book ' . number_format($bookAmt, 2) . ' vs bank ' . number_format($bankAmt, 2) . '. Treat the difference as a bank error or an Add/Less item.';
            }
            // release this bank line from any other book line
            App\Execute("UPDATE {$this->tableCleared} SET soa_transaction_id = NULL WHERE bank_account_id = {$id} AND soa_transaction_id = {$soa} AND gl_id <> {$gl}", 'DB');
        }

        App\Execute(
            "INSERT INTO {$this->tableCleared} (bank_account_id, gl_id, forced_cleared, cleared_by, soa_transaction_id)
             VALUES ({$id}, {$gl}, " . ($cleared ? 'TRUE' : 'FALSE') . ", {$userId}, " . ($soa !== null ? $soa : 'NULL') . ")
             ON CONFLICT (bank_account_id, gl_id) DO UPDATE SET
                 forced_cleared = EXCLUDED.forced_cleared, cleared_by = EXCLUDED.cleared_by, cleared_at = CURRENT_TIMESTAMP,
                 soa_transaction_id = EXCLUDED.soa_transaction_id",
            'DB'
        );

        return $this->ok(['gl_id' => $gl, 'cleared' => $cleared, 'soa_transaction_id' => $soa, 'warning' => $warning]);
    }

    // ── Create / update (upsert by bank_account_id + period) ──
    //
    // Line-up matches NHA's official COA-style Bank Reconciliation Statement
    // (see "03 - alter_table/59 - bank_reconciliation_match_coa_template.sql"):
    //   Per Books Add:  Unrecorded Deposits, Unrecorded Credit Memo, Unrecorded Interest Income,
    //                   Book Error (under recording of deposits / misposting)
    //   Per Books Less: Unrecorded Debit Memo, Unrecorded Withholding Tax,
    //                   Unrecorded Bank Charges/Cost of Checkbooks,
    //                   Book Error (over recording of deposits / misposting)
    //   Per Bank  Add:  Deposit in Transit (auto-derived, see below), Bank Error (under validation)
    //   Per Bank  Less: Outstanding Checks (auto-derived, see below), Bank Error (over validation)
    public function save(array $data)
    {
        $bankAccountId = (int) ($data['bank_account_id'] ?? 0);
        $periodYear    = (int) ($data['period_year'] ?? 0);
        $periodMonth   = (int) ($data['period_month'] ?? 0);

        if ($bankAccountId <= 0) {
            return $this->fail('Select a Bank.');
        }
        if ($periodMonth < 1 || $periodMonth > 12 || $periodYear < 2000) {
            return $this->fail('Select a valid reconciliation month.');
        }
        $bank = App\ExecuteRow(
            "SELECT bank_account_id FROM {$this->tableBankAccounts} WHERE bank_account_id = {$bankAccountId}",
            'DB'
        );
        if (!$bank) {
            return $this->fail('Bank account not found.');
        }

        // period_year/period_month is the END ("To") month. The optional From month (default: the same
        // month, i.e. a single-month reconciliation) sets where the ledger window starts.
        $fromYear  = (int) ($data['period_from_year'] ?? $periodYear);
        $fromMonth = (int) ($data['period_from_month'] ?? $periodMonth);
        if ($fromMonth < 1 || $fromMonth > 12 || $fromYear < 2000) {
            return $this->fail('Select a valid From month.');
        }
        $periodStart = date('Y-m-d', mktime(0, 0, 0, $fromMonth, 1, $fromYear));
        $toMonthStart = date('Y-m-d', mktime(0, 0, 0, $periodMonth, 1, $periodYear));
        if ($periodStart > $toMonthStart) {
            return $this->fail('The From month cannot be after the To month.');
        }
        $asOfDate = date('Y-m-t', mktime(0, 0, 0, $periodMonth, 1, $periodYear));

        // ── Per Books ──
        $bookBalance          = $this->num($data['book_balance'] ?? 0);
        $addUnrecordedDeposit = $this->num($data['add_unrecorded_deposit'] ?? 0);
        $addCreditMemo        = $this->num($data['add_credit_memo'] ?? 0);
        $addInterestIncome    = $this->num($data['add_interest_income'] ?? 0);
        $addBookErrorUnder    = $this->num($data['add_book_error_under'] ?? 0);
        $lessDebitMemo        = $this->num($data['less_debit_memo'] ?? 0);
        $lessWithholdingTax   = $this->num($data['less_withholding_tax'] ?? 0);
        $lessBankCharges      = $this->num($data['less_bank_charges'] ?? 0);
        $lessBookErrorOver    = $this->num($data['less_book_error_over'] ?? 0);
        // Free-form reconciling items (Particulars/Doc Type/Ref/Amount — see addManualLine()), one net
        // total per side, only possible once the reconciliation already exists (same "save first" rule
        // as the adjusting JEV panel). Recomputed from the table, never trusted from the client.
        $existing = App\ExecuteRow(
            "SELECT reconciliation_id, approval_status_id FROM {$this->tableRecon}
             WHERE bank_account_id = {$bankAccountId} AND period_year = {$periodYear} AND period_month = {$periodMonth}",
            'DB'
        );
        $otherBooksItemsNet = 0.0;
        $otherBankItemsNet = 0.0;
        if ($existing) {
            $sumRows = App\ExecuteRowsAssociative(
                "SELECT side, COALESCE(SUM(amount), 0) AS net FROM {$this->tableManualLines}
                 WHERE reconciliation_id = " . (int) $existing['reconciliation_id'] . ' GROUP BY side',
                'DB'
            ) ?: [];
            foreach ($sumRows as $sr) {
                if (($sr['side'] ?? '') === 'BANK') {
                    $otherBankItemsNet = round((float) ($sr['net'] ?? 0), 2);
                } else {
                    $otherBooksItemsNet = round((float) ($sr['net'] ?? 0), 2);
                }
            }
        }

        $adjustedBookBalance  = round(
            $bookBalance + $addUnrecordedDeposit + $addCreditMemo + $addInterestIncome + $addBookErrorUnder
            - $lessDebitMemo - $lessWithholdingTax - $lessBankCharges - $lessBookErrorOver + $otherBooksItemsNet,
            2
        );

        // Once the adjusting JEV is POSTED, these Add/Less amounts are already in the General Ledger (so
        // already inside $bookBalance, the ledger's ending balance). They're locked: keep the figures that
        // were posted instead of whatever the client sent, and don't add them on top of the ledger again —
        // that double-counted them and inflated the Reconciled Balance.
        $postedRow = App\ExecuteRow(
            "SELECT r.* FROM {$this->tableRecon} r
             JOIN {$this->tableJev} jev ON jev.jev_id = r.jev_id
             JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE r.bank_account_id = {$bankAccountId} AND r.period_year = {$periodYear} AND r.period_month = {$periodMonth}
               AND st.name = 'POSTED'",
            'DB'
        );
        if ($postedRow) {
            $addUnrecordedDeposit = $this->num($postedRow['add_unrecorded_deposit']);
            $addCreditMemo        = $this->num($postedRow['add_credit_memo']);
            $addInterestIncome    = $this->num($postedRow['add_interest_income']);
            $addBookErrorUnder    = $this->num($postedRow['add_book_error_under']);
            $lessDebitMemo        = $this->num($postedRow['less_debit_memo']);
            $lessWithholdingTax   = $this->num($postedRow['less_withholding_tax']);
            $lessBankCharges      = $this->num($postedRow['less_bank_charges']);
            $lessBookErrorOver    = $this->num($postedRow['less_book_error_over']);
            // Other Reconciling Items are free-form and never part of the adjusting JEV, so they still
            // count on top of the (now locked) ledger balance.
            $adjustedBookBalance  = round($bookBalance + $otherBooksItemsNet, 2);
        }

        // Deposits in transit / outstanding checks come from the ledger's cleared
        // markers, not the client — same "never trust the client for computed
        // totals" rule as adjusted_book_balance/adjusted_bank_balance/status below.
        $ledger = json_decode($this->getLedger($bankAccountId, $periodStart, $asOfDate), true);
        $ledgerData = ($ledger['success'] ?? false) ? $ledger['data'] : ['outstanding_deposits' => [], 'outstanding_checks' => []];
        $addDepositInTransit  = round(array_sum(array_column($ledgerData['outstanding_deposits'], 'debit')), 2);
        $lessOutstandingCheck = round(array_sum(array_column($ledgerData['outstanding_checks'], 'credit')), 2);

        // ── Per Bank ──
        $bankBalance         = $this->num($data['bank_balance'] ?? 0);
        $addBankErrorUnder   = $this->num($data['add_bank_error_under'] ?? 0);
        $lessBankErrorOver   = $this->num($data['less_bank_error_over'] ?? 0);
        $adjustedBankBalance = round(
            $bankBalance + $addDepositInTransit + $addBankErrorUnder - $lessOutstandingCheck - $lessBankErrorOver + $otherBankItemsNet,
            2
        );

        $status = abs($adjustedBookBalance - $adjustedBankBalance) < 0.01 ? 'RECONCILED' : 'UNRECONCILED';
        $remarks = trim((string) ($data['remarks'] ?? ''));
        $userId = (int) App\CurrentUserID();

        // ── Month validations (new reconciliations only — re-saving an existing month stays free) ──
        if (!$existing) {
            // 1) Not a month that hasn't started yet. The current month is allowed (its as-of date is month-end).
            if ($toMonthStart > date('Y-m-01')) {
                return $this->fail('You cannot reconcile a future month — ' . date('F Y', strtotime($toMonthStart)) . ' has not started yet.');
            }

            // 2) No overlap with another saved reconciliation of the same bank (a range like Jan–Dec would
            //    otherwise silently double-cover the months saved separately).
            $overlap = App\ExecuteRow(
                "SELECT period_year, period_month FROM {$this->tableRecon}
                 WHERE bank_account_id = {$bankAccountId}
                   AND COALESCE(period_start, date_trunc('month', as_of_date)::date) <= '{$asOfDate}'
                   AND as_of_date >= '{$periodStart}'
                 ORDER BY period_year, period_month LIMIT 1",
                'DB'
            );
            if ($overlap) {
                return $this->fail('This period overlaps the reconciliation already saved for ' . date('F Y', mktime(0, 0, 0, (int) $overlap['period_month'], 1, (int) $overlap['period_year'])) . ' on this bank account.');
            }

            // 3) Months in order: when the bank already has an earlier reconciliation, the one just before this
            //    period must end the month right before it (no skipped month) and must have been Submitted.
            //    A bank's first reconciliation (nothing earlier) is free. Superadmin may skip this, like other workflow steps.
            if (!$this->isSuperAdmin($userId)) {
                $prev = App\ExecuteRow(
                    "SELECT period_year, period_month, as_of_date, approval_status_id FROM {$this->tableRecon}
                     WHERE bank_account_id = {$bankAccountId} AND as_of_date < '{$periodStart}'
                     ORDER BY as_of_date DESC LIMIT 1",
                    'DB'
                );
                if ($prev) {
                    $expectedPrevEnd = date('Y-m-t', strtotime($periodStart . ' -1 month'));
                    $prevLabel = date('F Y', strtotime($expectedPrevEnd));
                    if ($prev['as_of_date'] !== $expectedPrevEnd) {
                        return $this->fail("Reconcile {$prevLabel} first — months must be reconciled in order, none skipped.");
                    }
                    $prevState = $this->approvalStatusName(isset($prev['approval_status_id']) ? (int) $prev['approval_status_id'] : null);
                    if ($prevState === null || $prevState === 'DRAFT') {
                        return $this->fail("The {$prevLabel} reconciliation is still a Draft — submit it before starting the next month.");
                    }
                }
            }
        }

        // Approval workflow: Reviewed/Certified are locked; editing a Prepared one voids the sign-off (back to Draft).
        $draftId = $this->approvalStatuses()['DRAFT']['id'] ?? null;
        $resetApprovalSql = '';
        $approvalReset = false;
        if ($existing) {
            $state = $this->approvalStatusName(isset($existing['approval_status_id']) ? (int) $existing['approval_status_id'] : null);
            $super = $this->isSuperAdmin($userId); // superadmin bypasses the lock and is never bounced back to Draft by an edit
            if (!$super && in_array($state, ['REVIEWED', 'CERTIFIED'], true)) {
                return $this->fail('This reconciliation is ' . $state . ' and locked. Return it to Draft to change it.');
            }
            if (!$super && $state === 'PREPARED' && $draftId !== null) {
                $resetApprovalSql = ", approval_status_id = {$draftId}, prepared_at = NULL";
                $approvalReset = true;
            }
        }

        $values = "{$bankAccountId}, {$periodYear}, {$periodMonth}, " . $this->str($asOfDate) . ", "
            . "{$bookBalance}, {$addUnrecordedDeposit}, {$lessBankCharges}, {$addCreditMemo}, {$addInterestIncome}, {$lessDebitMemo}, {$adjustedBookBalance}, "
            . "{$bankBalance}, {$addDepositInTransit}, {$lessOutstandingCheck}, {$adjustedBankBalance}, "
            . $this->str($status) . ', ' . ($remarks === '' ? 'NULL' : $this->str($remarks)) . ", {$userId}, "
            . "{$lessWithholdingTax}, {$addBookErrorUnder}, {$lessBookErrorOver}, {$addBankErrorUnder}, {$lessBankErrorOver}, "
            . $this->str($periodStart);

        if ($existing) {
            $id = (int) $existing['reconciliation_id'];
            App\Execute(
                "UPDATE {$this->tableRecon} SET
                    as_of_date = " . $this->str($asOfDate) . ", period_start = " . $this->str($periodStart) . ",
                    book_balance = {$bookBalance}, add_unrecorded_deposit = {$addUnrecordedDeposit},
                    less_bank_charges = {$lessBankCharges}, add_credit_memo = {$addCreditMemo},
                    add_interest_income = {$addInterestIncome}, less_debit_memo = {$lessDebitMemo},
                    less_withholding_tax = {$lessWithholdingTax}, add_book_error_under = {$addBookErrorUnder},
                    less_book_error_over = {$lessBookErrorOver},
                    adjusted_book_balance = {$adjustedBookBalance},
                    bank_balance = {$bankBalance}, add_deposit_in_transit = {$addDepositInTransit},
                    less_outstanding_check = {$lessOutstandingCheck},
                    add_bank_error_under = {$addBankErrorUnder}, less_bank_error_over = {$lessBankErrorOver},
                    adjusted_bank_balance = {$adjustedBankBalance},
                    status = " . $this->str($status) . ",
                    remarks = " . ($remarks === '' ? 'NULL' : $this->str($remarks)) . ",
                    updated_at = CURRENT_TIMESTAMP{$resetApprovalSql}
                 WHERE reconciliation_id = {$id}",
                'DB'
            );
        } else {
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tableRecon}
                    (bank_account_id, period_year, period_month, as_of_date,
                     book_balance, add_unrecorded_deposit, less_bank_charges, add_credit_memo, add_interest_income, less_debit_memo, adjusted_book_balance,
                     bank_balance, add_deposit_in_transit, less_outstanding_check, adjusted_bank_balance,
                     status, remarks, prepared_by,
                     less_withholding_tax, add_book_error_under, less_book_error_over, add_bank_error_under, less_bank_error_over,
                     period_start, approval_status_id)
                 VALUES ({$values}, " . ($draftId !== null ? $draftId : 'NULL') . ")
                 RETURNING reconciliation_id",
                'DB'
            );
            $id = (int) $row['reconciliation_id'];
        }

        return $this->ok(['reconciliation_id' => $id, 'status' => $status, 'adjusted_book_balance' => $adjustedBookBalance, 'adjusted_bank_balance' => $adjustedBankBalance, 'approval_reset' => $approvalReset]);
    }

    // fims.journal_entry_vouchers.source_module is VARCHAR(20) — keep this within it.
    private const JEV_SOURCE_MODULE = 'BANK_RECONCILIATION';

    // Per Books item key => [label, side ('add'|'less'), default contra account_code or null].
    // 'add' items increase Cash (Dr Cash / Cr contra); 'less' items decrease Cash (Dr contra / Cr Cash).
    // Bank Error (under/over) is NOT here — it's the bank's own error to correct on ITS books, not
    // NHA's, so it never generates a JEV.
    private const JEV_ITEMS = [
        'add_unrecorded_deposit' => ['label' => 'Unrecorded Deposits',                       'side' => 'add',  'default_account' => null],
        'add_credit_memo'        => ['label' => 'Unrecorded Credit Memo',                    'side' => 'add',  'default_account' => null],
        'add_interest_income'    => ['label' => 'Unrecorded Interest Income',                'side' => 'add',  'default_account' => '4-02-02-210'], // Interest Income
        'add_book_error_under'   => ['label' => 'Book Error (under recording / misposting)', 'side' => 'add',  'default_account' => null],
        'less_debit_memo'        => ['label' => 'Unrecorded Debit Memo',                     'side' => 'less', 'default_account' => null],
        'less_withholding_tax'   => ['label' => 'Unrecorded Withholding Tax',                'side' => 'less', 'default_account' => '1-99-02-080'], // Withholding Tax at Source
        'less_bank_charges'      => ['label' => 'Unrecorded Bank Charges/Cost of Checkbooks', 'side' => 'less', 'default_account' => '5-03-01-040'], // Bank Charges
        'less_book_error_over'   => ['label' => 'Book Error (over recording / misposting)',  'side' => 'less', 'default_account' => null],
    ];

    /**
     * Per Books items with a non-zero amount on a saved reconciliation — what the "Adjusting Journal
     * Entry" panel offers to book, each with its suggested contra account (null when there is no
     * confident default — the preparer must pick one). auto_postable is true when every item already
     * resolves to an account (all defaults present) AND the reconciliation is RECONCILED — the two
     * conditions postAdjustingJev() itself requires — so the page can fire the posting automatically
     * without waiting for a click when nothing is missing (see loadJevPanel() in the page script).
     */
    public function getJevPreview($id)
    {
        $row = $this->fetch((int) $id);
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }
        if (!empty($row['jev_id'])) {
            $jevStatus = App\ExecuteScalar(
                "SELECT st.name FROM {$this->tableJev} jev
                 LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.jev_id = " . (int) $row['jev_id'],
                'DB'
            );

            return $this->ok(['already_posted' => true, 'jev_id' => (int) $row['jev_id'], 'jev_no' => $row['jev_no'], 'jev_status' => $jevStatus]);
        }

        $items = [];
        $autoPostable = $row['status'] === 'RECONCILED';
        foreach (self::JEV_ITEMS as $key => $meta) {
            $amount = $this->num($row[$key] ?? 0);
            if ($amount > 0) {
                $defaultTitle = $meta['default_account'] === null ? null : App\ExecuteScalar(
                    "SELECT account_title FROM {$this->tableCoa} WHERE account_code = " . $this->str($meta['default_account']),
                    'DB'
                );
                $items[] = ['key' => $key, 'label' => $meta['label'], 'side' => $meta['side'], 'amount' => round($amount, 2),
                            'default_account' => $meta['default_account'], 'default_account_title' => $defaultTitle ?: null];
                if ($meta['default_account'] === null) {
                    $autoPostable = false;
                }
            }
        }

        // The bank's own GL account is the Cash line of the entry (postAdjustingJev() posts one net Cash line).
        $cashCode = App\ExecuteScalar("SELECT account_code FROM {$this->tableBankAccounts} WHERE bank_account_id = " . (int) $row['bank_account_id'], 'DB');
        $cashTitle = $cashCode ? App\ExecuteScalar("SELECT account_title FROM {$this->tableCoa} WHERE account_code = " . $this->str($cashCode), 'DB') : null;
        $toLabel = str_pad((string) $row['period_month'], 2, '0', STR_PAD_LEFT) . '/' . $row['period_year'];

        return $this->ok([
            'already_posted' => false,
            'status' => $row['status'],
            'items' => $items,
            'auto_postable' => $autoPostable && !empty($items),
            'cash_account' => ['code' => $cashCode ?: null, 'title' => $cashTitle ?: null],
            'cash_particulars' => 'Cash in Bank — Bank Reconciliation adjusting entry',
            'period_label' => $toLabel,
        ]);
    }

    /**
     * Prefill for creating this reconciliation's adjusting JEV through the STANDARD Journal Entry
     * Voucher "Add" form (app/pages/journal-entry-voucher.php::jaf_openAddFromBankReconciliation(),
     * reached via JournalEntryVoucher?new_jev_from=bank_reconciliation&bank_reconciliation_id=<id>).
     * The JEV itself is now created, reviewed and posted entirely within that module, like any other
     * JEV — this only builds the line items it starts from (one per non-zero Per Books item, plus one
     * net Cash line against the bank account's own GL account_code), the same shape getJevPreview()
     * built for the old inline "Create Adjusting JEV" modal this replaces. A contra account with no
     * confident default is left blank for the preparer to fill in on that form, exactly as any other
     * line there. Only allowed once the reconciliation is RECONCILED and Submitted — see postAdjustingJev()'s
     * old guard comments, unchanged here.
     */
    public function jevPrefill($id)
    {
        $row = $this->fetch((int) $id);
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }
        if (!empty($row['jev_id'])) {
            $jevStatus = App\ExecuteScalar(
                "SELECT st.name FROM {$this->tableJev} jev
                 LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
                 WHERE jev.jev_id = " . (int) $row['jev_id'],
                'DB'
            );

            return $this->ok(['already' => ['jev_id' => (int) $row['jev_id'], 'jev_no' => $row['jev_no'], 'jev_status' => $jevStatus]]);
        }
        if ($row['status'] !== 'RECONCILED') {
            return $this->fail('This reconciliation is Unreconciled — the Adjusted Book Balance and Adjusted Bank Balance must match before an adjusting entry can post.');
        }
        $approvalName = !empty($row['approval_status_id']) ? App\ExecuteScalar(
            "SELECT name FROM {$this->tableSettingsStatus} WHERE id = " . (int) $row['approval_status_id'],
            'DB'
        ) : null;
        if (!$approvalName || $approvalName === 'DRAFT') {
            return $this->fail('Submit this reconciliation first — an adjusting JEV can only be created once it has been submitted.');
        }

        $bank = App\ExecuteRow(
            "SELECT account_code FROM {$this->tableBankAccounts} WHERE bank_account_id = " . (int) $row['bank_account_id'],
            'DB'
        );
        if (!$bank || empty($bank['account_code'])) {
            return $this->fail('This bank account has no GL account tagged — tag one in Bank Account Management before posting an adjusting entry.');
        }
        $cashAccountCode = $bank['account_code'];

        $lines = [];
        $netCash = 0.0;
        foreach (self::JEV_ITEMS as $key => $meta) {
            $amount = round($this->num($row[$key] ?? 0), 2);
            if ($amount <= 0) {
                continue;
            }
            $accountCode = (string) ($meta['default_account'] ?? '');
            if ($meta['side'] === 'add') {
                $lines[] = ['account_code' => $accountCode, 'description' => $meta['label'], 'debit' => 0, 'credit' => $amount];
                $netCash += $amount;
            } else {
                $lines[] = ['account_code' => $accountCode, 'description' => $meta['label'], 'debit' => $amount, 'credit' => 0];
                $netCash -= $amount;
            }
        }

        if (!$lines) {
            return $this->fail('Nothing to post — every Per Books Add/Less item on this reconciliation is zero.');
        }

        // When the Add and Less items cancel out (net 0) there's no Cash movement at all — the contra
        // lines already balance among themselves, and a zero-amount Cash line would be rejected by
        // the JEV line validator ("enter either a debit or a credit").
        $netCash = round($netCash, 2);
        if ($netCash != 0.0) {
            $cashLine = $netCash > 0
                ? ['account_code' => $cashAccountCode, 'description' => 'Cash in Bank — Bank Reconciliation adjusting entry', 'debit' => $netCash, 'credit' => 0]
                : ['account_code' => $cashAccountCode, 'description' => 'Cash in Bank — Bank Reconciliation adjusting entry', 'debit' => 0, 'credit' => -$netCash];
            array_unshift($lines, $cashLine);
        }

        $toLabel = str_pad((string) $row['period_month'], 2, '0', STR_PAD_LEFT) . '/' . $row['period_year'];
        $fromLabel = !empty($row['period_start']) ? date('m/Y', strtotime($row['period_start'])) : $toLabel;
        $periodLabel = $fromLabel === $toLabel ? $toLabel : ($fromLabel . ' - ' . $toLabel);
        $particulars = 'Bank Reconciliation adjusting entry — ' . $row['bank_name'] . ' ' . $row['account_name']
            . ' (' . $periodLabel . ')';

        return $this->ok([
            'jev_date'    => $row['as_of_date'],
            'particulars' => $particulars,
            'lines'       => $lines,
            'already'     => null,
        ]);
    }

    /**
     * Links a JEV just created from jevPrefill()'s data (via the standard Add form — see
     * app/pages/journal-entry-voucher.php::jaf_save()'s post-save callback) back onto this
     * reconciliation, the same two-step "create via the normal path, then link back" pattern
     * jaf_openAddFromFundTracking() uses. Sets source_module/doc_ref_no on the JEV itself too —
     * the Add form has no field for either, but postJev() copies both onto every GL row, so the
     * General Ledger and JEV registers still show this came from a bank reconciliation.
     */
    public function linkJev($id, $jevId)
    {
        $rid = (int) $id;
        $jid = (int) $jevId;
        $row = App\ExecuteRow("SELECT reconciliation_id, jev_id FROM {$this->tableRecon} WHERE reconciliation_id = {$rid}", 'DB');
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }
        if (!empty($row['jev_id'])) {
            return $this->fail('This reconciliation already has an adjusting JEV linked.');
        }
        $jev = App\ExecuteRow("SELECT jev_id, jev_no FROM {$this->tableJev} WHERE jev_id = {$jid}", 'DB');
        if (!$jev) {
            return $this->fail('Journal Entry Voucher not found.');
        }

        App\Execute(
            "UPDATE {$this->tableJev} SET source_module = " . $this->str(self::JEV_SOURCE_MODULE) . ', doc_ref_no = ' . $this->str('BANKREC #' . $rid) . "
             WHERE jev_id = {$jid}",
            'DB'
        );
        App\Execute(
            "UPDATE {$this->tableRecon} SET jev_id = {$jid}, jev_no = " . $this->str($jev['jev_no']) . ', updated_at = CURRENT_TIMESTAMP
             WHERE reconciliation_id = ' . $rid,
            'DB'
        );

        return $this->ok(['jev_id' => $jid, 'jev_no' => $jev['jev_no']]);
    }

    /**
     * Advances this reconciliation's adjusting JEV ONE step along the Journal Entry review chain — the same
     * chain, rules and permissions as the Journal Entry Voucher screen (DisbursementVoucherService::
     * changeJevStatus(): Accounting Department or superadmin, a different person at each step, and the last
     * step posts to the General Ledger):
     *   DRAFT -> FOR_SECTION_CHIEF -> FOR_DIVISION_MANAGER -> FOR_DEPARTMENT_MANAGER -> POSTED
     * The next step is always derived from the JEV's CURRENT status here, never taken from the client.
     */
    public function advanceJev($id, int $userId, ?string $remarks = null)
    {
        $row = $this->fetch((int) $id);
        if (!$row) {
            return $this->fail('Reconciliation not found.');
        }
        if (empty($row['jev_id'])) {
            return $this->fail('This reconciliation has no adjusting JEV yet.');
        }
        $status = (string) App\ExecuteScalar(
            "SELECT st.name FROM {$this->tableJev} jev LEFT JOIN {$this->tableSettingsStatus} st ON st.id = jev.status_id
             WHERE jev.jev_id = " . (int) $row['jev_id'],
            'DB'
        );
        $next = [
            'DRAFT'                  => 'FOR_SECTION_CHIEF',
            'FOR_SECTION_CHIEF'      => 'FOR_DIVISION_MANAGER',
            'FOR_DIVISION_MANAGER'   => 'FOR_DEPARTMENT_MANAGER',
            'FOR_DEPARTMENT_MANAGER' => 'POSTED',
        ][$status] ?? null;
        if ($next === null) {
            return $this->fail("Adjusting JEV {$row['jev_no']} is {$status} — there is no next step.");
        }

        $result = (new DisbursementVoucherService())->changeJevStatus((int) $row['jev_id'], $next, $userId, $remarks);
        if (!($result['success'] ?? false)) {
            return $this->fail($result['message'] ?? 'Could not move the adjusting JEV to the next step.');
        }

        return $this->ok(['jev_id' => (int) $row['jev_id'], 'jev_no' => $row['jev_no'], 'jev_status' => $next, 'message' => "Adjusting JEV {$row['jev_no']}: " . ($result['message'] ?? "now {$next}.")]);
    }

    /**
     * Called by GeneralLedgerService::postJev() after ANY JEV is posted. When that JEV is a bank
     * reconciliation's adjusting entry, its Cash in Bank line records items the bank already processed
     * (interest, charges, ...), so it is cleared by definition — mark it, or it would show up as an uncleared
     * Deposit in Transit / Outstanding Check and throw the Per Bank side off by that amount.
     */
    public function onJevPosted(int $jevId, int $userId): void
    {
        $row = App\ExecuteRow(
            "SELECT r.bank_account_id, ba.account_code
             FROM {$this->tableRecon} r JOIN {$this->tableBankAccounts} ba ON ba.bank_account_id = r.bank_account_id
             WHERE r.jev_id = {$jevId}",
            'DB'
        );
        if (!$row || empty($row['account_code'])) {
            return;
        }
        $cashCodes = implode(',', array_map(fn ($c) => $this->str($c), $this->resolveAccountCodes($row['account_code'])));
        App\Execute(
            "INSERT INTO {$this->tableCleared} (bank_account_id, gl_id, forced_cleared, cleared_by)
             SELECT " . (int) $row['bank_account_id'] . ", gl_id, TRUE, " . ($userId > 0 ? $userId : 'NULL') . "
             FROM {$this->tableGl}
             WHERE jev_id = {$jevId} AND reversed_gl_id IS NULL AND account_code IN ({$cashCodes})
             ON CONFLICT (bank_account_id, gl_id) DO UPDATE SET forced_cleared = TRUE, cleared_at = CURRENT_TIMESTAMP",
            'DB'
        );
    }
}
