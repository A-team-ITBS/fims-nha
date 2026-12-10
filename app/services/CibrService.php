<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Cash In Bank Register (CIBR) — fims.cibr (header only; no line table). Lets a preparer group
 * several RELEASED Disbursement Vouchers (fims.disbursement_vouchers) that were paid out of the
 * SAME bank account into one register entry. A DV links to its CIBR entry directly via
 * disbursement_vouchers.cibr_id (nullable — see "86 - disbursement_vouchers_add_cibr_id.sql"),
 * the same "soft owner column on the child row" shape fims.checks.dv_id already uses for its own
 * link back to the voucher it was issued against.
 *
 * Ported from a sibling project's own Cash In Bank Register (REGIONAL module,
 * CashInBankRegisterService — regional.cash_in_bank_register / accounting.vouchers /
 * treasury.checks / uac.departments), adapted to THIS project's real schema and conventions:
 *   - fims.disbursement_vouchers (dv_id, dv_no, net_amount, status) stands in for accounting.vouchers;
 *   - fims.checks (dv_id, bank_account_id, status) stands in for treasury.checks — a DV qualifies
 *     once its own status is RELEASED (DisbursementVoucherService::changeStatus() sets this the
 *     moment CheckProcessingService::saveCheck() prepares its check — see that method's own doc
 *     comment), not by re-checking the check row's own status a second time;
 *   - scoped by rc_id (fims.responsibility_code), not department_id — this project's org-unit
 *     column everywhere else (fims.budget_req.rc_id, GlobalService::getUserRcScope(), etc.);
 *   - no LV (Liquidation Voucher) lookup, no MOOE object-code ledger/PDF export — the source
 *     project's own cash-advance-liquidation and government-ledger-print features have no
 *     equivalent in this project yet; CIBR here only covers grouping released DVs into a register
 *     entry (fetchList/fetchEntry/create/update/postEntry/delete/fetchBankAccounts/
 *     fetchEligibleDvs). Add them later the same way if/when those features exist here too.
 */
class CibrService
{
    private string $db = 'DB';
    private string $table           = 'fims.cibr';
    private string $tableDv         = 'fims.disbursement_vouchers';
    private string $tableChecks     = 'fims.checks';
    private string $tableBank       = 'fims.bank_accounts';
    private string $tableUsers      = 'uac.users';

    private function esc(string $val): string
    {
        return App\QuotedValue($val, DataType::STRING, 'DB');
    }

    private function strOrNull(?string $val): string
    {
        $val = trim((string) ($val ?? ''));

        return $val === '' ? 'NULL' : $this->esc($val);
    }

    // The current user's own rc_id (fims.responsibility_code, via uac.users) — the office a new
    // CIBR entry is filed under. Mirrors budget-req-page.php's own "who is looking" lookup.
    private function currentUserRcId(?int $userId = null): ?string
    {
        $userId = $userId ?? (int) App\CurrentUserID();
        $row = App\ExecuteRow(
            "SELECT rc_id FROM {$this->tableUsers} WHERE user_id = ".(int) $userId,
            $this->db
        );
        $rcId = trim((string) ($row['rc_id'] ?? ''));

        return $rcId === '' ? null : $rcId;
    }

    // =========================================================
    // WHERE conditions for the list — rc_id scope (own office + descendants, GlobalService::
    // getRcIdsInScope() — a superadmin, rc_id === null from getUserRcScope(), is left unscoped) plus
    // the page's own filters (Bank Account / Status / Date / Search).
    // =========================================================
    private function buildWhere(array $p, ?string $scopeRcId): array
    {
        $where = ['1=1'];

        if ($scopeRcId !== null) {
            $rcIds = GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId];
            $quoted = implode(', ', array_map(fn ($id) => $this->esc($id), $rcIds));
            $where[] = "cibr.rc_id IN ({$quoted})";
        }

        $bankId = (int) ($p['bank_account_id'] ?? 0);
        if ($bankId > 0) {
            $where[] = "cibr.bank_account_id = {$bankId}";
        }

        $status = strtoupper(trim((string) ($p['status'] ?? '')));
        if (in_array($status, ['DRAFT', 'POSTED', 'CANCELLED'], true)) {
            $where[] = "cibr.status = ".$this->esc($status);
        }

        $dateFrom = trim((string) ($p['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = "cibr.transaction_date >= ".$this->esc($dateFrom);
        }

        $dateTo = trim((string) ($p['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = "cibr.transaction_date <= ".$this->esc($dateTo);
        }

        $search = trim((string) ($p['search'] ?? ''));
        if ($search !== '') {
            $term = App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB');
            $where[] = "(cibr.cibr_number ILIKE {$term}
                      OR cibr.reference_number ILIKE {$term}
                      OR EXISTS (SELECT 1 FROM {$this->tableDv} dv WHERE dv.cibr_id = cibr.cibr_id AND dv.dv_no ILIKE {$term}))";
        }

        return $where;
    }

    // =========================================================
    // Paginated list — the page's own table + summary cards.
    // =========================================================
    public function fetchList(array $params, ?int $userId = null): array
    {
        try {
            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = min(200, max(1, (int) ($params['limit'] ?? 10)));
            $offset = ($page - 1) * $limit;

            $scope = GlobalService::getUserRcScope($userId ?? (int) App\CurrentUserID());
            $where = $this->buildWhere($params, $scope['is_admin'] ? null : ($scope['rc_id'] ?? null));
            $whereSql = implode(' AND ', $where);

            $sortMap = [
                'cibr_number'      => 'cibr.cibr_number',
                'transaction_date' => 'cibr.transaction_date',
                'total_amount'     => 'cibr.total_amount',
            ];
            $sortCol = $sortMap[$params['sort_by'] ?? ''] ?? 'cibr.transaction_date';
            $sortDir = strtoupper((string) ($params['sort_dir'] ?? '')) === 'ASC' ? 'ASC' : 'DESC';

            $total = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM {$this->table} cibr WHERE {$whereSql}",
                $this->db
            );

            $rows = App\ExecuteRows(
                "SELECT cibr.cibr_id AS id, cibr.cibr_number, cibr.rc_id, cibr.bank_account_id,
                        cibr.transaction_date::TEXT, cibr.reference_number, cibr.particulars,
                        cibr.total_amount, cibr.status, cibr.fiscal_yr, cibr.fiscal_month,
                        cibr.prepared_by, cibr.posted_by, cibr.posted_at::TEXT,
                        ba.bank_name, ba.account_name, ba.account_number,
                        (SELECT COUNT(*) FROM {$this->tableDv} dv WHERE dv.cibr_id = cibr.cibr_id)::INT AS dv_count
                 FROM {$this->table} cibr
                 LEFT JOIN {$this->tableBank} ba ON ba.bank_account_id = cibr.bank_account_id
                 WHERE {$whereSql}
                 ORDER BY {$sortCol} {$sortDir}, cibr.cibr_id {$sortDir}
                 LIMIT {$limit} OFFSET {$offset}",
                $this->db
            ) ?: [];

            return [
                'success' => true,
                'data' => $rows,
                'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total, 'last_page' => (int) ceil($total / $limit) ?: 1],
            ];
        } catch (\Exception $e) {
            App\LogError('CibrService::fetchList '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load CIBR entries.'];
        }
    }

    // =========================================================
    // One entry + its linked DVs.
    // =========================================================
    public function fetchEntry(string $id): array
    {
        try {
            $safe = (int) $id;
            $header = App\ExecuteRow(
                "SELECT cibr.cibr_id AS id, cibr.*, cibr.transaction_date::TEXT AS transaction_date,
                        cibr.posted_at::TEXT AS posted_at,
                        ba.bank_name, ba.account_name, ba.account_number,
                        TRIM(CONCAT_WS(' ', pu.first_name, pu.last_name)) AS prepared_by_name,
                        TRIM(CONCAT_WS(' ', xu.first_name, xu.last_name)) AS posted_by_name
                 FROM {$this->table} cibr
                 LEFT JOIN {$this->tableBank} ba ON ba.bank_account_id = cibr.bank_account_id
                 LEFT JOIN {$this->tableUsers} pu ON pu.user_id = cibr.prepared_by
                 LEFT JOIN {$this->tableUsers} xu ON xu.user_id = cibr.posted_by
                 WHERE cibr.cibr_id = {$safe}",
                $this->db
            );
            if (!$header) {
                return ['success' => false, 'message' => 'CIBR entry not found.', 'httpCode' => 404];
            }

            $header['disbursement_vouchers'] = App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.dv_date::TEXT, dv.claimant_name, dv.net_amount, dv.status,
                        chk.check_number
                 FROM {$this->tableDv} dv
                 LEFT JOIN LATERAL (
                     SELECT check_number FROM {$this->tableChecks}
                     WHERE dv_id = dv.dv_id ORDER BY check_id DESC LIMIT 1
                 ) chk ON TRUE
                 WHERE dv.cibr_id = {$safe}
                 ORDER BY dv.dv_no ASC",
                $this->db
            ) ?: [];

            return ['success' => true, 'data' => $header];
        } catch (\Exception $e) {
            App\LogError('CibrService::fetchEntry '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the CIBR entry.'];
        }
    }

    // =========================================================
    // Bank account options — the page's own filter + the eventual form's picker.
    // =========================================================
    public function fetchBankAccounts(bool $all = false): array
    {
        try {
            $where = $all ? '1=1' : 'is_active = TRUE';
            $rows = App\ExecuteRows(
                "SELECT bank_account_id, bank_name, account_name, account_number
                 FROM {$this->tableBank} WHERE {$where} ORDER BY bank_name, account_name",
                $this->db
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('CibrService::fetchBankAccounts '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load bank accounts.'];
        }
    }

    // =========================================================
    // DVs a new/edited CIBR entry may register: RELEASED and not already linked to ANOTHER entry —
    // see this method's own validation twin, resolveEligibleDvs(). $excludeCibrId keeps an entry's
    // OWN already-linked DVs in the list while it's being edited.
    // =========================================================
    public function fetchEligibleDvs(?int $bankAccountId = null, ?string $excludeCibrId = null, string $search = ''): array
    {
        try {
            $excludeSql = $excludeCibrId !== null && (int) $excludeCibrId > 0
                ? "OR dv.cibr_id = ".(int) $excludeCibrId
                : '';
            $bankSql = $bankAccountId !== null && $bankAccountId > 0
                ? "AND chk.bank_account_id = ".(int) $bankAccountId
                : '';
            $search = trim($search);
            $searchSql = $search !== ''
                ? "AND (dv.dv_no ILIKE ".App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB')
                    ." OR dv.claimant_name ILIKE ".App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB').")"
                : '';

            $rows = App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.dv_date::TEXT, dv.claimant_name, dv.net_amount,
                        chk.bank_account_id, chk.check_number
                 FROM {$this->tableDv} dv
                 LEFT JOIN LATERAL (
                     SELECT bank_account_id, check_number FROM {$this->tableChecks}
                     WHERE dv_id = dv.dv_id ORDER BY check_id DESC LIMIT 1
                 ) chk ON TRUE
                 WHERE dv.status = 'RELEASED'
                   AND (dv.cibr_id IS NULL {$excludeSql})
                   {$bankSql}
                   {$searchSql}
                 ORDER BY dv.dv_no ASC
                 LIMIT 50",
                $this->db
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('CibrService::fetchEligibleDvs '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load eligible disbursement vouchers.'];
        }
    }

    // =========================================================
    // Validate a set of dv_ids, resolving the ONE bank account they must all share (from each DV's
    // own released check — never supplied by the caller). Returns ['rows' => [...DV rows...],
    // 'bank_account_id' => int] or ['error' => string].
    // =========================================================
    private function resolveEligibleDvs(array $dvIds, ?string $excludeCibrId = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $dvIds), fn ($v) => $v > 0)));
        if (!$ids) {
            return ['error' => 'At least one valid DV must be selected.'];
        }
        $idList = implode(', ', $ids);
        $excludeCibrId = $excludeCibrId !== null ? (int) $excludeCibrId : null;

        $rows = App\ExecuteRows(
            "SELECT dv.dv_id, dv.dv_no, dv.net_amount, dv.status, dv.cibr_id AS current_cibr_id,
                    chk.bank_account_id AS check_bank_account_id, chk.check_number
             FROM {$this->tableDv} dv
             LEFT JOIN LATERAL (
                 SELECT bank_account_id, check_number FROM {$this->tableChecks}
                 WHERE dv_id = dv.dv_id ORDER BY check_id DESC LIMIT 1
             ) chk ON TRUE
             WHERE dv.dv_id IN ({$idList})",
            $this->db
        ) ?: [];

        $found = [];
        foreach ($rows as $r) {
            $found[(int) $r['dv_id']] = $r;
        }
        $missing = array_diff($ids, array_keys($found));
        if ($missing) {
            return ['error' => 'DV(s) not found: '.implode(', ', $missing)];
        }

        $invalid = [];
        foreach ($found as $r) {
            $currentCibrId = $r['current_cibr_id'] !== null ? (int) $r['current_cibr_id'] : null;
            if ($currentCibrId !== null && $currentCibrId !== $excludeCibrId) {
                $invalid[] = "{$r['dv_no']} (already registered in another CIBR entry)";
            } elseif (strtoupper((string) $r['status']) !== 'RELEASED') {
                $invalid[] = "{$r['dv_no']} (not yet Released)";
            } elseif (empty($r['check_bank_account_id'])) {
                $invalid[] = "{$r['dv_no']} (its check has no bank account on file)";
            }
        }
        if ($invalid) {
            return ['error' => 'The following DV(s) are not eligible: '.implode('; ', $invalid)];
        }

        $bankIds = array_unique(array_map(fn ($r) => (int) $r['check_bank_account_id'], $found));
        if (count($bankIds) > 1) {
            return ['error' => 'Selected DVs must all be paid from the same bank account.'];
        }

        return ['rows' => array_values($found), 'bank_account_id' => (int) reset($bankIds)];
    }

    // =========================================================
    // CIBR-{rc_id}-{YYYYMM}-{seq:04d}, sequenced per office per fiscal month — same shape the
    // source project's own CashInBankRegisterService used, rc_id standing in for its department_id.
    // =========================================================
    private function generateCibrNumber(string $rcId, int $year, int $month): string
    {
        $count = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE rc_id = ".$this->esc($rcId)." AND fiscal_yr = {$year} AND fiscal_month = {$month}",
            $this->db
        );

        return sprintf('CIBR-%s-%d%02d-%04d', $rcId, $year, $month, $count + 1);
    }

    // =========================================================
    // Create (DRAFT or POSTED directly).
    // =========================================================
    public function create(array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $date   = trim((string) ($body['transaction_date'] ?? ''));
            $dvIds  = $body['dv_ids'] ?? [];
            $status = strtoupper(trim((string) ($body['status'] ?? 'DRAFT')));

            if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                return ['success' => false, 'message' => 'A valid transaction_date (YYYY-MM-DD) is required.'];
            }
            if (!is_array($dvIds) || !count($dvIds)) {
                return ['success' => false, 'message' => 'At least one dv_id is required.'];
            }
            if (!in_array($status, ['DRAFT', 'POSTED'], true)) {
                return ['success' => false, 'message' => 'status must be DRAFT or POSTED.'];
            }

            $eligible = $this->resolveEligibleDvs($dvIds);
            if (isset($eligible['error'])) {
                return ['success' => false, 'message' => $eligible['error']];
            }
            $dvRows = $eligible['rows'];
            $bankAccountId = $eligible['bank_account_id'];

            $userId = $userId ?? (int) App\CurrentUserID();
            $rcId = $this->currentUserRcId($userId);
            if ($rcId === null) {
                return ['success' => false, 'message' => 'Could not resolve your own office (rc_id).'];
            }

            $year  = (int) substr($date, 0, 4);
            $month = (int) substr($date, 5, 2);
            $totalAmount = array_reduce($dvRows, fn ($sum, $r) => $sum + (float) $r['net_amount'], 0.0);
            $beginningBalance = (float) ($body['beginning_balance'] ?? 0);

            App\Execute('BEGIN', $this->db);
            $inTransaction = true;

            // Generated inside this same open transaction, immediately before the INSERT that uses
            // it — same "suggestion, nothing reserved" caveat as GlobalService::
            // generateBudgetReferenceNumber(): the UNIQUE index on cibr_number is what actually stops
            // two concurrent callers from both succeeding with the same one.
            $cibrNumber = $this->generateCibrNumber($rcId, $year, $month);

            $postedCols = $status === 'POSTED' ? ', posted_by, posted_at' : '';
            $postedVals = $status === 'POSTED' ? ", {$userId}, CURRENT_TIMESTAMP" : '';

            $newId = App\ExecuteScalar(
                "INSERT INTO {$this->table}
                     (cibr_number, rc_id, bank_account_id, transaction_date, reference_number, particulars,
                      total_amount, beginning_balance, status, fiscal_yr, fiscal_month, prepared_by,
                      created_at, updated_at{$postedCols})
                 VALUES (
                     ".$this->esc($cibrNumber).", ".$this->esc($rcId).", {$bankAccountId},
                     ".$this->esc($date).",
                     ".$this->strOrNull($body['reference_number'] ?? null).",
                     ".$this->strOrNull($body['particulars'] ?? null).",
                     ".number_format($totalAmount, 2, '.', '').",
                     ".number_format($beginningBalance, 2, '.', '').",
                     ".$this->esc($status).",
                     {$year}, {$month}, {$userId}, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP{$postedVals}
                 )
                 RETURNING cibr_id",
                $this->db
            );
            if (!$newId) {
                App\Execute('ROLLBACK', $this->db);

                return ['success' => false, 'message' => 'Failed to create the CIBR entry.'];
            }

            $dvIdList = implode(', ', array_map(fn ($r) => (int) $r['dv_id'], $dvRows));
            App\Execute("UPDATE {$this->tableDv} SET cibr_id = ".(int) $newId." WHERE dv_id IN ({$dvIdList})", $this->db);

            App\Execute('COMMIT', $this->db);
            $inTransaction = false;

            return [
                'success' => true,
                'message' => $status === 'POSTED' ? 'CIBR entry posted to register.' : 'CIBR entry saved as draft.',
                'id' => (int) $newId,
                'cibr_number' => $cibrNumber,
            ];
        } catch (\Exception $e) {
            if ($inTransaction) {
                App\Execute('ROLLBACK', $this->db);
            }
            App\LogError('CibrService::create '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // =========================================================
    // Update a DRAFT entry (header fields + replace its linked DVs).
    // =========================================================
    public function update(string $id, array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $safe = (int) $id;
            $existing = App\ExecuteRow("SELECT cibr_id, status FROM {$this->table} WHERE cibr_id = {$safe}", $this->db);
            if (!$existing) {
                return ['success' => false, 'message' => 'CIBR entry not found.'];
            }
            if ($existing['status'] !== 'DRAFT') {
                return ['success' => false, 'message' => 'Only DRAFT entries can be edited.'];
            }

            $date   = trim((string) ($body['transaction_date'] ?? ''));
            $dvIds  = $body['dv_ids'] ?? [];
            $status = strtoupper(trim((string) ($body['status'] ?? 'DRAFT')));

            if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                return ['success' => false, 'message' => 'A valid transaction_date (YYYY-MM-DD) is required.'];
            }
            if (!is_array($dvIds) || !count($dvIds)) {
                return ['success' => false, 'message' => 'At least one dv_id is required.'];
            }
            if (!in_array($status, ['DRAFT', 'POSTED'], true)) {
                return ['success' => false, 'message' => 'status must be DRAFT or POSTED.'];
            }

            $eligible = $this->resolveEligibleDvs($dvIds, $id);
            if (isset($eligible['error'])) {
                return ['success' => false, 'message' => $eligible['error']];
            }
            $dvRows = $eligible['rows'];
            $bankAccountId = $eligible['bank_account_id'];

            $year  = (int) substr($date, 0, 4);
            $month = (int) substr($date, 5, 2);
            $totalAmount = array_reduce($dvRows, fn ($sum, $r) => $sum + (float) $r['net_amount'], 0.0);
            $beginningBalance = (float) ($body['beginning_balance'] ?? 0);

            $userId = $userId ?? (int) App\CurrentUserID();
            $postedFields = $status === 'POSTED' ? ", posted_by = {$userId}, posted_at = CURRENT_TIMESTAMP" : '';

            App\Execute('BEGIN', $this->db);
            $inTransaction = true;

            App\Execute(
                "UPDATE {$this->table}
                 SET bank_account_id = {$bankAccountId},
                     transaction_date = ".$this->esc($date).",
                     reference_number = ".$this->strOrNull($body['reference_number'] ?? null).",
                     particulars = ".$this->strOrNull($body['particulars'] ?? null).",
                     total_amount = ".number_format($totalAmount, 2, '.', '').",
                     beginning_balance = ".number_format($beginningBalance, 2, '.', '').",
                     status = ".$this->esc($status).",
                     fiscal_yr = {$year}, fiscal_month = {$month}, updated_at = CURRENT_TIMESTAMP
                     {$postedFields}
                 WHERE cibr_id = {$safe}",
                $this->db
            );

            // Release every DV currently linked to this entry, then re-link exactly the (possibly
            // changed) set just validated above.
            App\Execute("UPDATE {$this->tableDv} SET cibr_id = NULL WHERE cibr_id = {$safe}", $this->db);
            $dvIdList = implode(', ', array_map(fn ($r) => (int) $r['dv_id'], $dvRows));
            App\Execute("UPDATE {$this->tableDv} SET cibr_id = {$safe} WHERE dv_id IN ({$dvIdList})", $this->db);

            App\Execute('COMMIT', $this->db);
            $inTransaction = false;

            return [
                'success' => true,
                'message' => $status === 'POSTED' ? 'CIBR entry posted to register.' : 'CIBR entry updated.',
            ];
        } catch (\Exception $e) {
            if ($inTransaction) {
                App\Execute('ROLLBACK', $this->db);
            }
            App\LogError('CibrService::update '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // =========================================================
    // Post a DRAFT entry — finalizes it, locking out further edits.
    // =========================================================
    public function postEntry(string $id, ?int $userId = null): array
    {
        try {
            $safe = (int) $id;
            $row = App\ExecuteRow("SELECT status FROM {$this->table} WHERE cibr_id = {$safe}", $this->db);
            if (!$row) {
                return ['success' => false, 'message' => 'CIBR entry not found.'];
            }
            if ($row['status'] !== 'DRAFT') {
                return ['success' => false, 'message' => 'Only DRAFT entries can be posted.'];
            }

            $userId = $userId ?? (int) App\CurrentUserID();
            App\Execute(
                "UPDATE {$this->table}
                 SET status = 'POSTED', posted_by = {$userId}, posted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE cibr_id = {$safe}",
                $this->db
            );

            return ['success' => true, 'message' => 'CIBR entry posted to register.'];
        } catch (\Exception $e) {
            App\LogError('CibrService::postEntry '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // =========================================================
    // Delete a DRAFT entry — releases its linked DVs (no line table to cascade).
    // =========================================================
    public function delete(string $id): array
    {
        try {
            $safe = (int) $id;
            $row = App\ExecuteRow("SELECT status FROM {$this->table} WHERE cibr_id = {$safe}", $this->db);
            if (!$row) {
                return ['success' => false, 'message' => 'CIBR entry not found.'];
            }
            if ($row['status'] !== 'DRAFT') {
                return ['success' => false, 'message' => 'Only DRAFT entries can be deleted.'];
            }

            App\Execute("UPDATE {$this->tableDv} SET cibr_id = NULL WHERE cibr_id = {$safe}", $this->db);
            App\Execute("DELETE FROM {$this->table} WHERE cibr_id = {$safe}", $this->db);

            return ['success' => true, 'message' => 'CIBR entry deleted.'];
        } catch (\Exception $e) {
            App\LogError('CibrService::delete '.$e->getMessage());

            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
