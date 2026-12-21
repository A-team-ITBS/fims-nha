<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Cross Access & Reversion of Cash — backs app/pages/cross-access-reversion-page.php.
 *
 * Ported from TREASURY's CrossAccessOfCashService, trimmed to what this project's schema
 * actually has (same spirit as FtlaService's own docblock): the "Cash Movements" tab is NOT
 * a separate table or workflow — it's the SAME fims.fund_transfers CRUD/status-workflow
 * FtlaService already provides (create()/update()/getList()/getRecord()), simply scoped by
 * transfer_type IN ('CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT', 'REVERSION'). This
 * service only adds what that generic module doesn't already have:
 *   - getStats()            type-scoped summary cards (TREASURY's getStats(), GROUP BY)
 *   - getAccountBalance()   same fims.cash_position latest-day lookup as
 *                           CheckProcessingService::getCashAvailability(), scoped to one account
 *   - Cash Pooling CRUD     fims.cash_pools (new table — "01 - table/59") + pool-scoped
 *                           balances; a Pool Movement is still just a fund_transfers row
 *                           (transfer_type = POOL_MOVEMENT, pool_id set) created via
 *                           FtlaService::create(), not duplicated here.
 *
 * NOT ported from TREASURY (deliberately): a separate "Cash Reversions" tracking table/service
 * (reversion_type, fiscal year, its own workflow) — TREASURY's own Cash Reversions tab is
 * powered by a different, separate service this port doesn't touch. REVERSION here is just
 * one more transfer_type value on the same generic fund_transfers record, same as CROSS_ACCESS/
 * INTER_ACCOUNT/POOL_MOVEMENT — no reversion-specific fields exist (or are needed) beyond that.
 * Also NOT ported: fims.bank_accounts.fund_source_id (this project has no fund_sources lookup
 * table — fund_source is plain text everywhere, including on the new fims.cash_pools table).
 */
class CrossAccessService
{
    private string $tableFt       = 'fims.fund_transfers';
    private string $tablePools    = 'fims.cash_pools';
    private string $tableBank     = 'fims.bank_accounts';
    private string $tableCashPos  = 'fims.cash_position';
    private string $tableDv       = 'fims.disbursement_vouchers';

    /** The transfer_type values this module's Cash Movements tab lists/stats. */
    private const MOVEMENT_TYPES = ['CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT', 'REVERSION'];

    /** Of those, the three TREASURY's own summary cards cover (Reversion has no card — it's a plain filter option). */
    private const STAT_TYPES = ['CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT'];

    // Movement/Pool Requests scoping: Treasury (rc_id '014') is the approver — it reviews
    // everyone's queue, so it's never restricted. Everyone else (FMD and any other requester)
    // only sees requests THEY submitted (requested_by = them), same split as "Treasury approves;
    // FMD requests and uploads" — OR, for a true Regional account (rc_id tagged directly on
    // fims.bank_accounts, e.g. R01-R11), requests that touch THEIR OWN account even if someone
    // else in that region submitted it. (FMD/Accounting/GSD/Treasury share untagged Main Office
    // bank accounts — bank_accounts.rc_id is NULL for all of them — so requested_by is the only
    // signal that works for a Department-level requester like FMD; the OR covers both cases.)
    private const RC_TREASURY = '014'; // Treasury Department
    private const RC_FMD      = '013'; // Financial Management Department

    private function isTreasuryUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            return GlobalService::getUserRcId($userId) === self::RC_TREASURY;
        } catch (\Exception $e) {
            return false;
        }
    }

    // uac.users.user_level_id = '-1' is the built-in "System Administrator" level (see
    // uac.user_levels — "bypasses all permission checks") — a Super Admin should see
    // everything on this page regardless of their own rc_id, same as Treasury for the data
    // scope, but ALSO still get both sides of the request workflow's buttons (Request/Upload
    // AND Approve/Reject/Generate), unlike Treasury which never requests.
    private function isSuperAdmin(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        return (string) App\ExecuteScalar('SELECT user_level_id FROM uac.users WHERE user_id = ' . $userId, 'DB') === '-1';
    }

    /** Bypasses the requested_by/account restriction entirely — Treasury (approves everyone's
     *  queue) or a Super Admin (sees everything, period). */
    private function seesAllRequests(int $userId): bool
    {
        return $this->isTreasuryUser($userId) || $this->isSuperAdmin($userId);
    }

    private function currentUserRcId(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }
        try {
            return GlobalService::getUserRcId($userId);
        } catch (\Exception $e) {
            return null;
        }
    }

    /** "requested_by = me" alone means every other FMD officer sees nothing but their OWN
     *  individual submissions — on a shared department queue that's the actual bug behind
     *  "nothing shows on all FMD accounts": the 5 test requests in this DB were submitted by
     *  treasury_officer/superadmin, not by the specific FMD user_id being tested, so a strict
     *  per-user match hides even same-department requests. Broadened to "requested by anyone in
     *  MY OWN rc_id" (department) — any FMD officer sees every other FMD officer's requests, not
     *  just their own — via requested_by joined back to uac.users.rc_id, since the request row
     *  itself has no rc_id column of its own. */
    private function requesterDeptFilter(string $alias, string $rcId): string
    {
        return "EXISTS (SELECT 1 FROM uac.users ru WHERE ru.user_id = {$alias}.requested_by AND ru.rc_id = {$this->str($rcId)})";
    }

    /** Feeds the page's own UI gating (ca.canRequest/ca.canApprove) — same rule
     *  getMovementRequests()/getPoolRequests() already enforce server-side on the data; this just
     *  lets the frontend hide Treasury-only buttons (Approve/Reject/Generate FTLA) from FMD and
     *  FMD-only buttons (Request Movement/Request New Pool/Upload Document) from Treasury,
     *  instead of showing controls that would just fail server-side anyway. A Super Admin gets
     *  both — "show all" — rather than being treated as Treasury-only. */
    public function getCurrentUserScope(int $userId): array
    {
        $isTreasury = $this->isTreasuryUser($userId);
        $isSuperAdmin = $this->isSuperAdmin($userId);

        return ['success' => true, 'data' => [
            'can_request' => !$isTreasury || $isSuperAdmin,
            'can_approve' => $isTreasury || $isSuperAdmin,
        ]];
    }

    /** A request Treasury itself raised is FMD's to carry on (it uploads the supporting document once Treasury
     *  approves), so FMD users must see it even though no FMD user or FMD-tagged account is on it. */
    private function treasuryRequestForFmd(string $alias, string $rcId): string
    {
        if ($rcId !== self::RC_FMD) {
            return '';
        }

        return ' OR EXISTS (SELECT 1 FROM uac.users tu WHERE tu.user_id = ' . $alias . '.requested_by AND tu.rc_id = ' . $this->str(self::RC_TREASURY) . ')';
    }

    /** member_accounts (jsonb array of {bank_account_id,...}) EXISTS-match against $rcId. */
    private function poolMemberRcFilter(string $alias, string $rcId): string
    {
        return "EXISTS (
            SELECT 1 FROM jsonb_array_elements({$alias}.member_accounts) m
            JOIN {$this->tableBank} mba ON mba.bank_account_id = (m->>'bank_account_id')::int
            WHERE mba.rc_id = {$this->str($rcId)}
        )";
    }

    // ── small SQL helpers (same shape as FtlaService's) ──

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

    private function dateOrNull(mixed $v): string
    {
        $v = is_string($v) ? substr(trim($v), 0, 10) : '';
        $d = \DateTime::createFromFormat('Y-m-d', $v);

        return ($d !== false && $d->format('Y-m-d') === $v) ? $this->str($v) : 'NULL';
    }

    private function jsonb(mixed $v, string $default): string
    {
        if (is_array($v)) {
            return $this->str(json_encode($v)) . '::jsonb';
        }
        $v = trim((string) ($v ?? ''));
        if ($v === '' || (json_decode($v) === null && $v !== 'null')) {
            $v = $default;
        }

        return $this->str($v) . '::jsonb';
    }

    /** [{bank_account_id, role}], role MEMBER|MASTER — drops rows missing a bank_account_id. */
    private function normalizeMembers(mixed $raw): array
    {
        $rows = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out  = [];
        foreach ($rows as $r) {
            $bankId = (int) (is_array($r) ? ($r['bank_account_id'] ?? 0) : $r);
            if ($bankId > 0) {
                $role = strtoupper(trim((string) (is_array($r) ? ($r['role'] ?? 'MEMBER') : 'MEMBER')));
                $out[] = ['bank_account_id' => $bankId, 'role' => in_array($role, ['MEMBER', 'MASTER'], true) ? $role : 'MEMBER'];
            }
        }

        return $out;
    }

    // ══════════════════════════════════════════════════════
    // STATS / ACCOUNT BALANCE
    // ══════════════════════════════════════════════════════

    /** Summary cards — one row per movement type: transaction_count, total_amount, pending_amount (not COMPLETED/CANCELLED). */
    public function getStats(): array
    {
        try {
            $typesSql = implode(',', array_map(fn ($t) => $this->str($t), self::STAT_TYPES));
            $rows = App\ExecuteRowsAssociative(
                "SELECT transfer_type,
                        COUNT(*) AS transaction_count,
                        COALESCE(SUM(transfer_amount), 0) AS total_amount,
                        COALESCE(SUM(CASE WHEN status NOT IN ('COMPLETED', 'CANCELLED') THEN transfer_amount ELSE 0 END), 0) AS pending_amount
                 FROM {$this->tableFt}
                 WHERE transfer_type IN ({$typesSql})
                 GROUP BY transfer_type",
                'DB'
            ) ?: [];

            $byType = [];
            foreach ($rows as $r) {
                $byType[$r['transfer_type']] = $r;
            }
            $data = [];
            foreach (self::STAT_TYPES as $type) {
                $data[$type] = $byType[$type] ?? ['transfer_type' => $type, 'transaction_count' => 0, 'total_amount' => 0, 'pending_amount' => 0];
            }

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getStats ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Cross Access stats.'];
        }
    }

    // ══════════════════════════════════════════════════════
    // REVERSION MONITORING — is_temporary CROSS_ACCESS/INTER_ACCOUNT transfers that still need
    // a REVERSION movement sent back. A reversion can be paid back in installments — several
    // REVERSION-type fund_transfers rows can each reverses_transfer_id the SAME original one
    // ("02 - alter_table/90") — so how much has come back is the SUM of all of them, not just
    // whether any exist. reversion_status (OUTSTANDING/PARTIALLY_REVERTED/REVERTED) is that sum
    // compared against the original transfer_amount; Urgency (OVERDUE/DUE_SOON/ON_TRACK) is a
    // separate dimension — the remaining balance is still due by the same date regardless of how
    // much has already come back, so it keeps applying through PARTIALLY_REVERTED too, only
    // dropping away once REVERTED. Both FMD and Treasury see the exact same numbers here — this
    // query has no requested_by-style filter, same as the rest of Reversion Monitoring.
    // ══════════════════════════════════════════════════════

    private const REVERSION_DUE_SOON_DAYS = 7;

    /** 'OUTSTANDING' | 'PARTIALLY_REVERTED' | 'REVERTED' from how much of transfer_amount the
     *  summed reverted_amount (reversionMonitoringSql()'s own subquery) actually covers. */
    private function reversionStatus(array $row): string
    {
        $reverted = round((float) ($row['reverted_amount'] ?? 0), 2);
        $total    = round((float) $row['transfer_amount'], 2);
        if ($reverted <= 0) {
            return 'OUTSTANDING';
        }

        return $reverted >= $total ? 'REVERTED' : 'PARTIALLY_REVERTED';
    }

    /** 'OVERDUE' | 'DUE_SOON' | 'ON_TRACK' | 'NO_DUE_DATE' | 'REVERSED' (fully REVERTED — same
     *  label FMD/Treasury already saw before installments existed, kept so existing filters/
     *  badges don't need their own migration) for one row from the query both methods share. */
    private function reversionUrgency(array $row): string
    {
        if ($this->reversionStatus($row) === 'REVERTED') {
            return 'REVERSED';
        }
        if (empty($row['repayment_due_date'])) {
            return 'NO_DUE_DATE';
        }
        $due = substr((string) $row['repayment_due_date'], 0, 10);
        $today = date('Y-m-d');
        if ($due < $today) {
            return 'OVERDUE';
        }

        return $due <= date('Y-m-d', strtotime("+" . self::REVERSION_DUE_SOON_DAYS . ' days')) ? 'DUE_SOON' : 'ON_TRACK';
    }

    private function reversionMonitoringSql(): string
    {
        return "SELECT ft.fund_transfer_id, ft.ftla_number, ft.transfer_type, ft.transfer_date, ft.transfer_amount,
                        ft.repayment_due_date, ft.purpose, ft.from_bank_account_id, ft.to_bank_account_id,
                        fb.account_name AS from_account_name, fb.bank_name AS from_bank_name,
                        tb.account_name AS to_account_name, tb.bank_name AS to_bank_name,
                        COALESCE(rev.reverted_amount, 0) AS reverted_amount,
                        rev.reversed_by_ftla_numbers
                 FROM {$this->tableFt} ft
                 LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = ft.from_bank_account_id
                 LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = ft.to_bank_account_id
                 LEFT JOIN LATERAL (
                     SELECT SUM(r.transfer_amount) AS reverted_amount,
                            STRING_AGG(r.ftla_number, ', ' ORDER BY r.transfer_date) AS reversed_by_ftla_numbers
                       FROM {$this->tableFt} r
                      WHERE r.reverses_transfer_id = ft.fund_transfer_id AND r.status <> 'CANCELLED'
                 ) rev ON TRUE
                 WHERE ft.is_temporary = TRUE
                   AND ft.transfer_type IN ('CROSS_ACCESS', 'INTER_ACCOUNT')
                   AND ft.status <> 'CANCELLED'";
    }

    /** Adds reversion_status and remaining_amount (transfer_amount - reverted_amount, floored at
     *  0) to a row already carrying reverted_amount from reversionMonitoringSql(). */
    private function withReversionStatus(array $row): array
    {
        $row['reversion_status'] = $this->reversionStatus($row);
        $row['remaining_amount'] = max(0.0, round((float) $row['transfer_amount'] - (float) ($row['reverted_amount'] ?? 0), 2));

        return $row;
    }

    /** "Needs Reversion" stat card: counts/REMAINING amounts of OVERDUE + DUE_SOON (REVERTED/
     *  ON_TRACK/NO_DUE_DATE excluded) — a partially-reverted transfer only counts what's still
     *  actually outstanding, not its original full amount. */
    public function getReversionStats(): array
    {
        try {
            $rows = array_map([$this, 'withReversionStatus'], App\ExecuteRowsAssociative($this->reversionMonitoringSql(), 'DB') ?: []);
            $overdue = ['count' => 0, 'amount' => 0.0];
            $dueSoon = ['count' => 0, 'amount' => 0.0];
            foreach ($rows as $r) {
                $urgency = $this->reversionUrgency($r);
                if ($urgency === 'OVERDUE') {
                    $overdue['count']++;
                    $overdue['amount'] += (float) $r['remaining_amount'];
                } elseif ($urgency === 'DUE_SOON') {
                    $dueSoon['count']++;
                    $dueSoon['amount'] += (float) $r['remaining_amount'];
                }
            }

            return ['success' => true, 'data' => [
                'overdue' => $overdue, 'due_soon' => $dueSoon,
                'needs_reversion_count' => $overdue['count'] + $dueSoon['count'],
                'needs_reversion_amount' => $overdue['amount'] + $dueSoon['amount'],
            ]];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getReversionStats ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Reversion Monitoring stats.'];
        }
    }

    /** $params['urgency']: OVERDUE | DUE_SOON | ON_TRACK | NO_DUE_DATE | REVERSED | '' (all).
     *  $params['reversion_status']: OUTSTANDING | PARTIALLY_REVERTED | REVERTED | '' (all) — a
     *  second, independent filter dimension (see this section's own docblock on why the two
     *  don't collapse into one enum). */
    public function getReversionMonitoring(array $params): array
    {
        try {
            $rows = array_map([$this, 'withReversionStatus'], App\ExecuteRowsAssociative(
                $this->reversionMonitoringSql() . ' ORDER BY ft.repayment_due_date ASC NULLS LAST, ft.transfer_date ASC',
                'DB'
            ) ?: []);
            foreach ($rows as &$r) {
                $r['urgency'] = $this->reversionUrgency($r);
            }
            unset($r);

            $urgencyFilter = strtoupper(trim((string) ($params['urgency'] ?? '')));
            if ($urgencyFilter !== '') {
                $rows = array_values(array_filter($rows, fn ($r) => $r['urgency'] === $urgencyFilter));
            }
            $statusFilter = strtoupper(trim((string) ($params['reversion_status'] ?? '')));
            if ($statusFilter !== '') {
                $rows = array_values(array_filter($rows, fn ($r) => $r['reversion_status'] === $statusFilter));
            }

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, (int) ($params['page_size'] ?? 15));
            $total = count($rows);
            $rows  = array_slice($rows, ($page - 1) * $limit, $limit);

            return ['success' => true, 'data' => $rows, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getReversionMonitoring ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Reversion Monitoring.'];
        }
    }

    /**
     * Temporary transfers not yet FULLY reverted (OUTSTANDING or PARTIALLY_REVERTED) — feeds the
     * "Reverses Transfer" picker shown when Transfer Type = REVERSION in the Cash Movements
     * modal. remaining_amount (not the original transfer_amount) is what a new installment
     * against one of these should default to — see this page's own loadOutstandingTemporary
     * Transfers()/JS, which reads remaining_amount for its amount auto-fill.
     */
    public function getOutstandingTemporaryTransfers(): array
    {
        try {
            $rows = array_map([$this, 'withReversionStatus'], App\ExecuteRowsAssociative($this->reversionMonitoringSql(), 'DB') ?: []);
            $rows = array_values(array_filter($rows, fn ($r) => $r['reversion_status'] !== 'REVERTED'));

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getOutstandingTemporaryTransfers ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load outstanding temporary transfers.'];
        }
    }

    /**
     * Same fims.cash_position latest-day lookup as CheckProcessingService::getCashAvailability(),
     * scoped to one account — backs the New Movement/Pool Movement modal's balance hint.
     */
    public function getAccountBalance(int $bankAccountId): array
    {
        if ($bankAccountId <= 0) {
            return ['success' => false, 'message' => 'bank_account_id is required.'];
        }
        $row = App\ExecuteRow(
            "SELECT ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                    COALESCE(cp.available_balance, 0) AS available_balance,
                    COALESCE(cp.position_date::text, '') AS position_date
             FROM {$this->tableBank} ba
             LEFT JOIN LATERAL (
                 SELECT available_balance, position_date
                 FROM {$this->tableCashPos} cp2
                 WHERE cp2.bank_account_id = ba.bank_account_id
                 ORDER BY cp2.position_date DESC
                 LIMIT 1
             ) cp ON TRUE
             WHERE ba.bank_account_id = {$bankAccountId}",
            'DB'
        );

        return $row ? ['success' => true, 'data' => $row] : ['success' => false, 'message' => 'Bank account not found.', 'httpCode' => 404];
    }

    // ══════════════════════════════════════════════════════
    // CASH POOLING ARRANGEMENTS (fims.cash_pools)
    // ══════════════════════════════════════════════════════

    public function getPools(array $params): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['status'])) {
                $where[] = 'cp.status = ' . $this->str(strtoupper((string) $params['status']));
            }
            if (!empty($params['fund_source'])) {
                $where[] = 'cp.fund_source ILIKE ' . $this->str('%' . $params['fund_source'] . '%');
            }
            if (!empty($params['search'])) {
                $kw      = $this->str('%' . $params['search'] . '%');
                $where[] = "(cp.pool_name ILIKE {$kw} OR cp.description ILIKE {$kw} OR cp.fund_source ILIKE {$kw})";
            }
            $whereSql = implode(' AND ', $where);

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, (int) ($params['page_size'] ?? 15));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tablePools} cp WHERE {$whereSql}", 'DB');
            $rows  = App\ExecuteRowsAssociative(
                "SELECT cp.*, jsonb_array_length(cp.member_accounts) AS member_count
                 FROM {$this->tablePools} cp
                 WHERE {$whereSql}
                 ORDER BY cp.status, cp.pool_name
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getPools ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Cash Pools.'];
        }
    }

    public function getPool(int $id): array
    {
        $row = App\ExecuteRow("SELECT * FROM {$this->tablePools} WHERE pool_id = {$id}", 'DB');

        return $row ? ['success' => true, 'data' => $row] : ['success' => false, 'message' => "Cash Pool #{$id} not found.", 'httpCode' => 404];
    }

    /** Pool + each member's live balance (same cash_position lookup as getAccountBalance()) + its last 10 movements. */
    public function getPoolWithBalances(int $id): array
    {
        $pool = App\ExecuteRow("SELECT * FROM {$this->tablePools} WHERE pool_id = {$id}", 'DB');
        if (!$pool) {
            return ['success' => false, 'message' => "Cash Pool #{$id} not found.", 'httpCode' => 404];
        }

        $members = is_array($pool['member_accounts']) ? $pool['member_accounts'] : (json_decode((string) $pool['member_accounts'], true) ?: []);
        $ids     = array_values(array_unique(array_filter(array_map(static fn ($m) => (int) ($m['bank_account_id'] ?? 0), $members))));

        $balances = [];
        if ($ids) {
            $rows = App\ExecuteRowsAssociative(
                "SELECT ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                        COALESCE(cp.available_balance, 0) AS available_balance
                 FROM {$this->tableBank} ba
                 LEFT JOIN LATERAL (
                     SELECT available_balance FROM {$this->tableCashPos} cp2
                     WHERE cp2.bank_account_id = ba.bank_account_id
                     ORDER BY cp2.position_date DESC LIMIT 1
                 ) cp ON TRUE
                 WHERE ba.bank_account_id IN (" . implode(',', $ids) . ')',
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $balances[(int) $r['bank_account_id']] = $r;
            }
        }
        $pool['members'] = array_map(static function (array $m) use ($balances) {
            $b = $balances[(int) ($m['bank_account_id'] ?? 0)] ?? [];

            return $m + [
                'account_name'      => $b['account_name'] ?? null,
                'account_number'    => $b['account_number'] ?? null,
                'bank_name'         => $b['bank_name'] ?? null,
                'available_balance' => $b['available_balance'] ?? 0,
            ];
        }, $members);

        $pool['recent_movements'] = App\ExecuteRowsAssociative(
            "SELECT ft.fund_transfer_id, ft.ftla_number, ft.transfer_date, ft.transfer_amount, ft.status,
                    fb.account_name AS from_account_name, tb.account_name AS to_account_name
             FROM {$this->tableFt} ft
             LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = ft.from_bank_account_id
             LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = ft.to_bank_account_id
             WHERE ft.pool_id = {$id}
             ORDER BY ft.created_at DESC
             LIMIT 10",
            'DB'
        ) ?: [];

        return ['success' => true, 'data' => $pool];
    }

    public function createPool(array $body, int $userId): array
    {
        $poolName = trim((string) ($body['pool_name'] ?? ''));
        if ($poolName === '') {
            return ['success' => false, 'message' => 'Pool Name is required.'];
        }
        $members = $this->normalizeMembers($body['member_accounts'] ?? []);
        if (!array_filter($members, static fn ($m) => $m['role'] === 'MASTER')) {
            return ['success' => false, 'message' => 'At least one member account must be assigned the Master role.'];
        }

        try {
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tablePools}
                    (pool_name, fund_source, description, member_accounts, authorized_approvers,
                     effective_date, status, total_pooled, available_balance, created_by, created_at, updated_at)
                 VALUES (
                    {$this->str($poolName)}, {$this->strOrNull($body['fund_source'] ?? null)},
                    {$this->strOrNull($body['description'] ?? null)}, {$this->jsonb($members, '[]')},
                    {$this->strOrNull($body['authorized_approvers'] ?? null)}, {$this->dateOrNull($body['effective_date'] ?? null)},
                    {$this->str(strtoupper((string) ($body['status'] ?? 'ACTIVE')) ?: 'ACTIVE')},
                    {$this->decimal($body['total_pooled'] ?? 0)}, {$this->decimal($body['available_balance'] ?? 0)},
                    " . ($userId > 0 ? $userId : 'NULL') . ", CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                 ) RETURNING pool_id",
                'DB'
            );
            if (empty($row['pool_id'])) {
                return ['success' => false, 'message' => 'Failed to create the Cash Pool.'];
            }

            return ['success' => true, 'message' => "Cash Pool \"{$poolName}\" created.", 'data' => ['pool_id' => (int) $row['pool_id']]];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::createPool ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the Cash Pool.'];
        }
    }

    public function updatePool(int $id, array $body, int $userId): array
    {
        $existing = App\ExecuteRow("SELECT pool_id FROM {$this->tablePools} WHERE pool_id = {$id}", 'DB');
        if (!$existing) {
            return ['success' => false, 'message' => "Cash Pool #{$id} not found.", 'httpCode' => 404];
        }
        $poolName = trim((string) ($body['pool_name'] ?? ''));
        if ($poolName === '') {
            return ['success' => false, 'message' => 'Pool Name is required.'];
        }
        $members = $this->normalizeMembers($body['member_accounts'] ?? []);
        if (!array_filter($members, static fn ($m) => $m['role'] === 'MASTER')) {
            return ['success' => false, 'message' => 'At least one member account must be assigned the Master role.'];
        }

        try {
            App\Execute(
                "UPDATE {$this->tablePools} SET
                    pool_name = {$this->str($poolName)}, fund_source = {$this->strOrNull($body['fund_source'] ?? null)},
                    description = {$this->strOrNull($body['description'] ?? null)}, member_accounts = {$this->jsonb($members, '[]')},
                    authorized_approvers = {$this->strOrNull($body['authorized_approvers'] ?? null)},
                    effective_date = {$this->dateOrNull($body['effective_date'] ?? null)},
                    status = {$this->str(strtoupper((string) ($body['status'] ?? 'ACTIVE')) ?: 'ACTIVE')},
                    total_pooled = {$this->decimal($body['total_pooled'] ?? 0)},
                    available_balance = {$this->decimal($body['available_balance'] ?? 0)},
                    updated_at = CURRENT_TIMESTAMP
                 WHERE pool_id = {$id}",
                'DB'
            );

            return ['success' => true, 'message' => "Cash Pool \"{$poolName}\" updated."];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::updatePool ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to update the Cash Pool.'];
        }
    }

    /** Blocked while any non-CANCELLED fund_transfers row still references this pool (same spirit as TREASURY's guard). */
    public function deletePool(int $id): array
    {
        $existing = App\ExecuteRow("SELECT pool_id, pool_name FROM {$this->tablePools} WHERE pool_id = {$id}", 'DB');
        if (!$existing) {
            return ['success' => false, 'message' => "Cash Pool #{$id} not found.", 'httpCode' => 404];
        }
        $inUse = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableFt} WHERE pool_id = {$id} AND status <> 'CANCELLED'",
            'DB'
        );
        if ($inUse > 0) {
            return ['success' => false, 'message' => 'This pool has one or more active Pool Movements and cannot be deleted.'];
        }

        try {
            App\Execute("DELETE FROM {$this->tablePools} WHERE pool_id = {$id}", 'DB');

            return ['success' => true, 'message' => "Cash Pool \"{$existing['pool_name']}\" deleted."];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::deletePool ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to delete the Cash Pool.'];
        }
    }

    /**
     * Initiates a Pool Movement — validates the pool/members/balance, then hands the actual
     * fund_transfers INSERT to FtlaService::create() (transfer_type=POOL_MOVEMENT, pool_id set)
     * so it goes through the exact same validation/ftla_number-generation/status logic as any
     * other FTLA, rather than a second, divergent INSERT living here.
     */
    public function createPoolMovement(array $body, int $userId): array
    {
        $poolId = (int) ($body['pool_id'] ?? 0);
        $fromId = (int) ($body['from_bank_account_id'] ?? 0);
        $toId   = (int) ($body['to_bank_account_id'] ?? 0);
        $amount = $body['transfer_amount'] ?? null;

        if ($poolId <= 0) {
            return ['success' => false, 'message' => 'A Cash Pool must be selected.'];
        }
        if ($fromId <= 0 || $toId <= 0) {
            return ['success' => false, 'message' => 'From Account and To Account are both required.'];
        }
        if ($fromId === $toId) {
            return ['success' => false, 'message' => "From Account and To Account can't be the same."];
        }
        if (!is_numeric($amount) || (float) $amount <= 0) {
            return ['success' => false, 'message' => 'Transfer Amount must be greater than zero.'];
        }
        if (trim((string) ($body['purpose'] ?? '')) === '') {
            return ['success' => false, 'message' => 'Purpose is required.'];
        }

        $pool = App\ExecuteRow("SELECT pool_id, pool_name, status, member_accounts FROM {$this->tablePools} WHERE pool_id = {$poolId}", 'DB');
        if (!$pool) {
            return ['success' => false, 'message' => "Cash Pool #{$poolId} not found.", 'httpCode' => 404];
        }
        if ($pool['status'] !== 'ACTIVE') {
            return ['success' => false, 'message' => "Cash Pool \"{$pool['pool_name']}\" is not Active."];
        }
        $members  = $this->normalizeMembers($pool['member_accounts']);
        $memberIds = array_column($members, 'bank_account_id');
        if (!in_array($fromId, $memberIds, true) || !in_array($toId, $memberIds, true)) {
            return ['success' => false, 'message' => 'Both accounts must be members of the selected Cash Pool.'];
        }

        $balance = App\ExecuteScalar(
            "SELECT COALESCE(cp.available_balance, 0)
             FROM {$this->tableBank} ba
             LEFT JOIN LATERAL (
                 SELECT available_balance FROM {$this->tableCashPos} cp2
                 WHERE cp2.bank_account_id = ba.bank_account_id
                 ORDER BY cp2.position_date DESC LIMIT 1
             ) cp ON TRUE
             WHERE ba.bank_account_id = {$fromId}",
            'DB'
        );
        if ((float) $balance < (float) $amount) {
            return ['success' => false, 'message' => 'The From Account does not have sufficient available balance for this movement.'];
        }

        $ftla = new FtlaService();
        $result = $ftla->create([
            'transfer_type'        => 'POOL_MOVEMENT',
            'transfer_date'        => $body['transfer_date'] ?? date('Y-m-d'),
            'from_bank_account_id' => $fromId,
            'to_bank_account_id'   => $toId,
            'transfer_amount'      => $amount,
            'purpose'              => $body['purpose'],
            'pool_id'              => $poolId,
            // Pool Movements always start as DRAFT so they land in FTLA Preparation for
            // review before anyone submits them for approval — same as Cash Movements.
            'status'               => 'DRAFT',
        ], $userId);

        if ($result['success'] && !empty($result['data']['fund_transfer_id']) && trim((string) ($body['remarks'] ?? '')) !== '') {
            $ftla->update($result['data']['fund_transfer_id'], ['remarks' => $body['remarks']], $userId);
        }

        return $result;
    }

    // ══════════════════════════════════════════════════════
    // MOVEMENT REQUESTS — Cash Movements (CROSS_ACCESS/INTER_ACCOUNT/
    // REVERSION) no longer get created directly; "Request Movement" sits
    // here as PENDING until an Approve action actually creates the
    // fims.fund_transfers row (via FtlaService::create(), same delegation
    // createPoolMovement() above already uses). Only the initial creation is
    // gated — editing an existing movement is untouched.
    // ══════════════════════════════════════════════════════

    private string $tableMovementRequests = 'fims.cross_access_requests';
    private string $tablePoolRequests     = 'fims.cash_pool_requests';

    public function getMovementRequests(array $params, int $userId = 0): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['status'])) {
                $where[] = 'r.status = ' . $this->str(strtoupper((string) $params['status']));
            }
            if (!empty($params['transfer_type'])) {
                $where[] = 'r.transfer_type = ' . $this->str(strtoupper((string) $params['transfer_type']));
            }
            if (!$this->seesAllRequests($userId)) {
                $rcId = $this->currentUserRcId($userId);
                $cond = "r.requested_by = {$userId}";
                if ($rcId !== null) {
                    $cond = "({$cond} OR " . $this->requesterDeptFilter('r', $rcId) . " OR fb.rc_id = {$this->str($rcId)} OR tb.rc_id = {$this->str($rcId)}" . $this->treasuryRequestForFmd('r', $rcId) . ")";
                }
                $where[] = $cond;
            }
            $whereSql = implode(' AND ', $where);

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, (int) ($params['page_size'] ?? 15));
            $joinSql = "FROM {$this->tableMovementRequests} r
                 LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = r.from_bank_account_id
                 LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = r.to_bank_account_id
                 LEFT JOIN uac.users ru ON ru.user_id = r.requested_by
                 LEFT JOIN uac.users rv ON rv.user_id = r.reviewed_by
                 LEFT JOIN {$this->tableFt} ft ON ft.fund_transfer_id = r.fund_transfer_id
                 LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = r.dv_id
                 WHERE {$whereSql}";
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) {$joinSql}", 'DB');
            $rows  = App\ExecuteRowsAssociative(
                "SELECT r.*, fb.account_name AS from_account_name, fb.bank_name AS from_bank_name,
                        tb.account_name AS to_account_name, tb.bank_name AS to_bank_name,
                        NULLIF(TRIM(CONCAT(ru.first_name, ' ', ru.last_name)), '') AS requested_by_name,
                        dv.dv_no AS dv_no,
                        NULLIF(TRIM(CONCAT(rv.first_name, ' ', rv.last_name)), '') AS reviewed_by_name,
                        ft.ftla_number AS ftla_number, ft.status AS ftla_status
                 {$joinSql}
                 ORDER BY r.status = 'PENDING' DESC, r.requested_at DESC
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->withSupportingDocumentViewUrls($rows), 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getMovementRequests ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Movement Requests.'];
        }
    }

    /**
     * One combined, paginated list of everything on the "Movements" tab: every Movement Request
     * (with its FTLA's number/status joined in once one exists) PLUS any cross-access-type FTLA
     * that has no request behind it (created straight from FTLA Preparation). Replaces the old
     * separate Cash Movements / Movement Requests tabs so one transaction is one row.
     *
     * Rows carry `kind` = 'REQUEST' | 'FTLA'. Request rows have the same columns as
     * getMovementRequests() (+ ftla_number/ftla_status/account numbers); standalone-FTLA rows have
     * request_id = null and ftla_status = the transfer's own status.
     * Filters: transfer_type (comma list), status ('req:PENDING' = request stage, 'ftla:DRAFT' =
     * FTLA status), from_bank_id, bank_id (To), search (FTLA no. / purpose).
     * Visibility mirrors the old tabs: Treasury/Super Admin see everything; anyone else only
     * their own requests (never standalone FTLAs — those were Treasury's tab).
     */
    public function getCombinedMovements(array $params, int $userId = 0): array
    {
        try {
            $seesAll = $this->seesAllRequests($userId);

            $types = array_values(array_intersect(
                array_filter(array_map(fn ($t) => strtoupper(trim($t)), explode(',', (string) ($params['transfer_type'] ?? '')))),
                self::MOVEMENT_TYPES
            )) ?: self::MOVEMENT_TYPES;
            $typesSql = implode(',', array_map(fn ($t) => $this->str($t), $types));

            $status = trim((string) ($params['status'] ?? ''));
            $reqStatus = $ftlaStatus = null;
            if (stripos($status, 'req:') === 0) {
                $reqStatus = strtoupper(substr($status, 4));
            } elseif (stripos($status, 'ftla:') === 0) {
                $ftlaStatus = strtoupper(substr($status, 5));
            }
            $fromId = (int) ($params['from_bank_id'] ?? 0);
            $toId   = (int) ($params['bank_id'] ?? 0);
            $search = trim((string) ($params['search'] ?? ''));
            $kw     = $search !== '' ? $this->str('%' . $search . '%') : null;

            // ── request side ──
            $rw = ["r.transfer_type IN ({$typesSql})"];
            if (!$seesAll) {
                $rcId = $this->currentUserRcId($userId);
                $cond = "r.requested_by = {$userId}";
                if ($rcId !== null) {
                    $cond = "({$cond} OR " . $this->requesterDeptFilter('r', $rcId) . " OR fb.rc_id = {$this->str($rcId)} OR tb.rc_id = {$this->str($rcId)}" . $this->treasuryRequestForFmd('r', $rcId) . ")";
                }
                $rw[] = $cond;
            }
            if ($reqStatus !== null)  { $rw[] = 'r.status = ' . $this->str($reqStatus); }
            if ($ftlaStatus !== null) { $rw[] = 'ft.status = ' . $this->str($ftlaStatus); }
            if ($fromId > 0) { $rw[] = "r.from_bank_account_id = {$fromId}"; }
            if ($toId > 0)   { $rw[] = "r.to_bank_account_id = {$toId}"; }
            if ($kw !== null) { $rw[] = "(ft.ftla_number ILIKE {$kw} OR r.purpose ILIKE {$kw})"; }
            $reqSql = "SELECT 'R' AS kind, r.request_id AS id, r.requested_at::timestamp AS sort_at
                       FROM {$this->tableMovementRequests} r
                       LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = r.from_bank_account_id
                       LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = r.to_bank_account_id
                       LEFT JOIN {$this->tableFt} ft ON ft.fund_transfer_id = r.fund_transfer_id
                       WHERE " . implode(' AND ', $rw);

            // ── standalone-FTLA side (no request references it, as main or extra leg) ──
            $union = $reqSql;
            if ($seesAll && $reqStatus === null) {
                $dw = [
                    "d.transfer_type IN ({$typesSql})",
                    "NOT EXISTS (SELECT 1 FROM {$this->tableMovementRequests} x
                                  WHERE x.fund_transfer_id = d.fund_transfer_id
                                     OR d.fund_transfer_id = ANY(x.additional_fund_transfer_ids))",
                ];
                if ($ftlaStatus !== null) { $dw[] = 'd.status = ' . $this->str($ftlaStatus); }
                if ($fromId > 0) { $dw[] = "d.from_bank_account_id = {$fromId}"; }
                if ($toId > 0)   { $dw[] = "d.to_bank_account_id = {$toId}"; }
                if ($kw !== null) { $dw[] = "(d.ftla_number ILIKE {$kw} OR d.purpose ILIKE {$kw})"; }
                $union .= " UNION ALL SELECT 'F', d.fund_transfer_id, d.created_at::timestamp
                            FROM {$this->tableFt} d WHERE " . implode(' AND ', $dw);
            }

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, min(100, (int) ($params['page_size'] ?? 15)));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM ({$union}) u", 'DB');
            $keys  = App\ExecuteRowsAssociative(
                "SELECT kind, id FROM ({$union}) u ORDER BY sort_at DESC NULLS LAST, id DESC
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            $reqIds = $ftIds = [];
            foreach ($keys as $k) {
                if ($k['kind'] === 'R') { $reqIds[] = (int) $k['id']; } else { $ftIds[] = (int) $k['id']; }
            }

            $byKey = [];
            if ($reqIds) {
                $rows = App\ExecuteRowsAssociative(
                    "SELECT r.*, fb.account_name AS from_account_name, fb.bank_name AS from_bank_name, fb.account_number AS from_account_number,
                            tb.account_name AS to_account_name, tb.bank_name AS to_bank_name, tb.account_number AS to_account_number,
                            NULLIF(TRIM(CONCAT(ru.first_name, ' ', ru.last_name)), '') AS requested_by_name,
                            NULLIF(TRIM(CONCAT(rv.first_name, ' ', rv.last_name)), '') AS reviewed_by_name,
                            dv.dv_no AS dv_no, ft.ftla_number AS ftla_number, ft.status AS ftla_status,
                            ft.transfer_amount AS ftla_amount
                     FROM {$this->tableMovementRequests} r
                     LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = r.from_bank_account_id
                     LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = r.to_bank_account_id
                     LEFT JOIN uac.users ru ON ru.user_id = r.requested_by
                     LEFT JOIN uac.users rv ON rv.user_id = r.reviewed_by
                     LEFT JOIN {$this->tableFt} ft ON ft.fund_transfer_id = r.fund_transfer_id
                     LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = r.dv_id
                     WHERE r.request_id IN (" . implode(',', $reqIds) . ')',
                    'DB'
                ) ?: [];
                foreach ($this->withSupportingDocumentViewUrls($rows) as $row) {
                    $row['kind'] = 'REQUEST';
                    $byKey['R' . $row['request_id']] = $row;
                }
            }
            if ($ftIds) {
                $rows = App\ExecuteRowsAssociative(
                    "SELECT d.*, d.status AS ftla_status,
                            fb.account_name AS from_account_name, fb.bank_name AS from_bank_name, fb.account_number AS from_account_number,
                            tb.account_name AS to_account_name, tb.bank_name AS to_bank_name, tb.account_number AS to_account_number
                     FROM {$this->tableFt} d
                     LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = d.from_bank_account_id
                     LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = d.to_bank_account_id
                     WHERE d.fund_transfer_id IN (" . implode(',', $ftIds) . ')',
                    'DB'
                ) ?: [];
                foreach ($rows as $row) {
                    $row['kind'] = 'FTLA';
                    $row['request_id'] = null;
                    $row['status'] = null; // no request stage — ftla_status carries it
                    $byKey['F' . $row['fund_transfer_id']] = $row;
                }
            }

            $data = [];
            foreach ($keys as $k) {
                $row = $byKey[($k['kind'] === 'R' ? 'R' : 'F') . $k['id']] ?? null;
                if ($row) { $data[] = $row; }
            }

            return ['success' => true, 'data' => $data, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getCombinedMovements ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Movements.'];
        }
    }

    /** DVs for the Movement Request form's "Linked DV" picker — a plain bounded list (most recent
     *  first), same "scoped select, no live search" convention as check-processing.php's own
     *  #prepDvSelect (CheckProcessingService::getDvsForPrep()); unlike that one this isn't limited
     *  to FOR_TREASURY DVs — a movement can reference a DV at any stage. */
    public function getDvsForLinking(): array
    {
        try {
            $rows = App\ExecuteRowsAssociative(
                "SELECT dv_id, dv_no, claimant_name, net_amount FROM {$this->tableDv}
                 ORDER BY dv_date DESC NULLS LAST, dv_id DESC LIMIT 200",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getDvsForLinking ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Disbursement Vouchers.'];
        }
    }

    // supporting_document_url stores a stable reference — the object-storage key POST
    // /upload/file returns (see uploadMovementDocument()) — never a browsable URL by itself (an
    // object key isn't public, and a presigned view URL expires after an hour, so one can't just
    // be stored once and reused). Each read resolves a fresh supporting_document_view_url via
    // FileUploadServices::viewUrlFor(), same "resolve on read" precedent as Collections' own
    // withDepositSlipViewUrls()/FTLA's _resolveAttachmentUrls() — the page's own "Document ↗"
    // link must use THIS field, not the raw stored key (that 404s as a bare storage path).
    private function withSupportingDocumentViewUrls(array $rows): array
    {
        if (!$rows) {
            return $rows;
        }
        $fileUploads = new FileUploadServices();

        return array_map(static function (array $row) use ($fileUploads) {
            $row['supporting_document_view_url'] = $fileUploads->viewUrlFor($row['supporting_document_url'] ?? null);

            return $row;
        }, $rows);
    }

    /** Treasury asking FMD to submit a Movement Request — e.g. Treasury notices an account running
     *  low and wants FMD to request the Cross Access to cover it, rather than waiting for FMD to
     *  notice on its own. Just a notification (NotificationService::toRc() fans it out to every
     *  active FMD user); it doesn't create or pre-fill anything — FMD still opens Request Movement
     *  itself from the link. */
    public function notifyFmd(array $body, int $userId): array
    {
        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '') {
            return ['success' => false, 'message' => 'A message for FMD is required.'];
        }
        $dvId       = (int) ($body['dv_id'] ?? 0);
        $transferId = (int) ($body['transfer_id'] ?? 0);

        try {
            $senderName = trim((string) (App\ExecuteScalar(
                "SELECT TRIM(CONCAT(first_name, ' ', last_name)) FROM uac.users WHERE user_id = {$userId}",
                'DB'
            ) ?: ''));
            $path = 'CrossAccessAndReversionPage';
            try {
                $link = (string) App\GetUrl($path);
            } catch (\Throwable $e) {
                $link = $path;
            }
            $link = '/' . ltrim($link, '/');

            // Picking a DV (header button) or a transfer (a Needs Reversion row's own "Notify for
            // Reversion") is optional — it just tells FMD WHAT needs the request (and pre-links it
            // on FMD's Request Movement form via the link's dv_id/reverses, see this page's own
            // DOMContentLoaded handler), rather than leaving FMD to figure that out from the
            // free-text message alone. At most one of these is ever set, driven by which modal
            // state (ca_notifyContext) the frontend was in when it sent.
            $extraLine = '';
            $subject   = 'Treasury requests a Cross Access movement';
            if ($dvId > 0) {
                $dv = App\ExecuteRow(
                    "SELECT dv_no, claimant_name, net_amount FROM {$this->tableDv} WHERE dv_id = {$dvId}",
                    'DB'
                );
                if ($dv) {
                    $extraLine = " DV {$dv['dv_no']} ({$dv['claimant_name']}, ₱" . number_format((float) $dv['net_amount'], 2) . ') needs it.';
                    $link .= (str_contains($link, '?') ? '&' : '?') . 'dv_id=' . $dvId;
                }
            } elseif ($transferId > 0) {
                $transfer = App\ExecuteRow(
                    "SELECT ftla_number, transfer_amount, repayment_due_date FROM {$this->tableFt} WHERE fund_transfer_id = {$transferId}",
                    'DB'
                );
                if ($transfer) {
                    $due = $transfer['repayment_due_date'] ? substr((string) $transfer['repayment_due_date'], 0, 10) : '—';
                    $extraLine = " {$transfer['ftla_number']} (₱" . number_format((float) $transfer['transfer_amount'], 2) . ", due {$due}) needs a Reversion.";
                    $link      .= (str_contains($link, '?') ? '&' : '?') . 'reverses=' . $transferId;
                    $subject   = 'Treasury requests a Reversion';
                }
            }

            $body = $message . $extraLine . ($senderName !== '' ? " — {$senderName}, Treasury" : '');
            $count   = NotificationService::toRc(self::RC_FMD, $subject, $body, $link, [
                'sender_id' => $userId ?: null,
            ]);

            if ($count === 0) {
                return ['success' => false, 'message' => 'No active FMD users were found to notify.'];
            }

            return ['success' => true, 'message' => "Notified {$count} FMD user(s)."];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::notifyFmd ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to notify FMD.'];
        }
    }

    public function requestMovement(array $body, int $userId): array
    {
        $transferType = strtoupper(trim((string) ($body['transfer_type'] ?? '')));
        if (!in_array($transferType, ['CROSS_ACCESS', 'INTER_ACCOUNT', 'REVERSION'], true)) {
            return ['success' => false, 'message' => 'Transfer Type must be Cross Access, Inter-Account Transfer, or Reversion.'];
        }
        $toId = (int) ($body['to_bank_account_id'] ?? 0);
        if ($toId <= 0) {
            return ['success' => false, 'message' => 'To Account is required.'];
        }
        $fromId = (int) ($body['from_bank_account_id'] ?? 0);
        $amount = $body['transfer_amount'] ?? null;
        if (!is_numeric($amount) || (float) $amount <= 0) {
            return ['success' => false, 'message' => 'Transfer Amount must be greater than zero.'];
        }
        $purpose = trim((string) ($body['purpose'] ?? ''));
        if ($purpose === '') {
            return ['success' => false, 'message' => 'Purpose is required.'];
        }
        $reversesId = (int) ($body['reverses_transfer_id'] ?? 0);
        if ($transferType === 'REVERSION' && $reversesId <= 0) {
            return ['success' => false, 'message' => 'Select which outstanding transfer this Reversion reverses.'];
        }
        $dvId = (int) ($body['dv_id'] ?? 0);
        // Due Date is required for CROSS_ACCESS/INTER_ACCOUNT — those are therefore always
        // temporary/repayable transfers (tracked by Reversion Monitoring). A REVERSION has no due
        // date of its own: it IS the repayment of an earlier temporary transfer, so it's never
        // itself temporary.
        $dueDate = trim((string) ($body['repayment_due_date'] ?? ''));
        if ($transferType !== 'REVERSION' && $dueDate === '') {
            return ['success' => false, 'message' => 'Due Date is required.'];
        }
        $isTemporary = $transferType !== 'REVERSION';
        $reversionSource = $transferType === 'REVERSION' ? trim((string) ($body['expected_reversion_source'] ?? '')) : '';

        // Additional From Accounts (CROSS_ACCESS only — the merged-in Cash Pooling capability):
        // each an extra From account/amount pair swept into the same To account as the primary
        // leg, replacing what used to require defining a whole separate Cash Pool first.
        $extraLegs = [];
        if ($transferType === 'CROSS_ACCESS' && is_array($body['additional_from_legs'] ?? null)) {
            foreach ($body['additional_from_legs'] as $leg) {
                $legAccountId = (int) ($leg['bank_account_id'] ?? 0);
                $legAmount    = $leg['amount'] ?? null;
                if ($legAccountId <= 0 || !is_numeric($legAmount) || (float) $legAmount <= 0) {
                    continue;
                }
                if ($legAccountId === $fromId || $legAccountId === $toId) {
                    return ['success' => false, 'message' => 'An Additional From Account can\'t be the same as the primary From Account or the To Account.'];
                }
                $extraLegs[] = ['bank_account_id' => $legAccountId, 'amount' => round((float) $legAmount, 2)];
            }
        }

        try {
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tableMovementRequests}
                    (transfer_type, from_bank_account_id, to_bank_account_id, transfer_date,
                     transfer_amount, purpose, reverses_transfer_id, is_temporary,
                     repayment_due_date, dv_id, expected_reversion_source, additional_from_legs,
                     status, requested_by, requested_at)
                 VALUES (
                    {$this->str($transferType)}, {$this->intOrNull($fromId ?: null)}, {$toId},
                    {$this->dateOrNull($body['transfer_date'] ?? null)}, {$this->decimal($amount)},
                    {$this->str($purpose)}, {$this->intOrNull($reversesId ?: null)},
                    " . ($isTemporary ? 'TRUE' : 'FALSE') . ', ' . $this->dateOrNull($isTemporary ? $dueDate : null) . ",
                    {$this->intOrNull($dvId ?: null)}, {$this->str($reversionSource)}, {$this->str(json_encode($extraLegs))}::jsonb,
                    'PENDING', {$userId}, CURRENT_TIMESTAMP
                 ) RETURNING request_id",
                'DB'
            );

            $year = date('Y');
            $requestNumber = 'MR-' . $year . '-' . str_pad((string) $row['request_id'], 5, '0', STR_PAD_LEFT);

            return ['success' => true, 'message' => "Movement Request {$requestNumber} submitted for approval.",
                'data' => ['request_id' => (int) $row['request_id'], 'request_number' => $requestNumber], 'httpCode' => 201];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::requestMovement ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to submit the Movement Request.'];
        }
    }

    // Approve -> Upload Document -> Generate (see migration "97 - cross_access_requests_add_
    // document_upload_stage.sql"): FMD requests -> Treasury approves (this method — just a
    // review decision, no FTLA yet) -> FMD uploads the approved supporting document
    // (uploadMovementDocument()), which now auto-chains straight into generateMovementFtla() —
    // Treasury no longer has to come back and click a separate "Generate FTLA" button once the
    // document is attached. generateMovementFtla() itself is kept as a standalone method/endpoint
    // purely as a manual retry path for the rare case the auto-chain's FtlaService::create() call
    // fails right after upload (document attached, DOCUMENT_UPLOADED, but no FTLA yet).
    public function approveMovementRequest(int $id, int $userId): array
    {
        $req = App\ExecuteRow("SELECT request_id, status FROM {$this->tableMovementRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Movement Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'PENDING') {
            return ['success' => false, 'message' => "Movement Request #{$id} is already {$req['status']}."];
        }

        App\Execute(
            "UPDATE {$this->tableMovementRequests} SET
                status = 'APPROVED', reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        return ['success' => true, 'message' => "Movement Request #{$id} approved — awaiting the approved supporting document before the FTLA can be generated."];
    }

    /** FMD's step after Treasury's approval — attaches the approved supporting document (already
     *  uploaded via the shared /api/upload/file endpoint, same as Collections' deposit slip),
     *  then immediately generates the FTLA — no separate Treasury click needed. */
    public function uploadMovementDocument(int $id, string $documentUrl, int $userId): array
    {
        $req = App\ExecuteRow("SELECT request_id, status FROM {$this->tableMovementRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Movement Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'APPROVED') {
            return ['success' => false, 'message' => "Movement Request #{$id} must be Approved before a supporting document can be uploaded (currently {$req['status']})."];
        }
        if ($documentUrl === '') {
            return ['success' => false, 'message' => 'A supporting document is required.'];
        }

        App\Execute(
            "UPDATE {$this->tableMovementRequests} SET
                status = 'DOCUMENT_UPLOADED', supporting_document_url = {$this->str($documentUrl)},
                document_uploaded_by = {$userId}, document_uploaded_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        // Auto-chain straight into FTLA generation — see this method's own docblock. If this
        // leg fails (e.g. FtlaService::create() rejects it), the document is still attached and
        // status stays DOCUMENT_UPLOADED for a manual retry via generateMovementFtla()/"Generate
        // FTLA", so nothing is lost — just report the upload succeeded but generation didn't.
        $generated = $this->generateMovementFtla($id, $userId);
        if (!($generated['success'] ?? false)) {
            return ['success' => true, 'message' => "Supporting document uploaded for Movement Request #{$id}, but FTLA generation failed: " . ($generated['message'] ?? 'unknown error') . ' You can retry generation once the issue is resolved.'];
        }

        return $generated;
    }

    /** Treasury's final step — the actual FtlaService::create() call this used to make
     *  immediately on approval, now gated on the approved supporting document being on file. */
    public function generateMovementFtla(int $id, int $userId): array
    {
        $req = App\ExecuteRow("SELECT * FROM {$this->tableMovementRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Movement Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'DOCUMENT_UPLOADED') {
            return ['success' => false, 'message' => "Movement Request #{$id} needs its approved supporting document uploaded before the FTLA can be generated (currently {$req['status']})."];
        }

        // ONE FTLA per request, however many From Accounts it has: the primary leg
        // (from_bank_account_id/transfer_amount) plus every additional_from_legs entry become the
        // FTLA's own multi-debit from_accounts rows, and transfer_amount is their total — rather
        // than the old one-fund_transfers-row-per-leg. A single-account request is unchanged.
        $legs = [['bank_account_id' => (int) $req['from_bank_account_id'], 'amount' => round((float) $req['transfer_amount'], 2)]];
        foreach (json_decode((string) ($req['additional_from_legs'] ?? '[]'), true) ?: [] as $leg) {
            $legBank   = (int) ($leg['bank_account_id'] ?? 0);
            $legAmount = is_numeric($leg['amount'] ?? null) ? round((float) $leg['amount'], 2) : 0.0;
            if ($legBank > 0 && $legAmount > 0) {
                $legs[] = ['bank_account_id' => $legBank, 'amount' => $legAmount];
            }
        }

        $payload = [
            'transfer_type'        => $req['transfer_type'],
            'transfer_date'        => $req['transfer_date'] ?: date('Y-m-d'),
            'from_bank_account_id' => $req['from_bank_account_id'],
            'to_bank_account_id'   => $req['to_bank_account_id'],
            'transfer_amount'      => $req['transfer_amount'],
            'purpose'              => $req['purpose'],
            'reverses_transfer_id' => $req['reverses_transfer_id'],
            'is_temporary'         => $req['is_temporary'],
            'repayment_due_date'   => $req['repayment_due_date'],
            // Same convention as Cash Movements/Pool Movement's own direct-create path — always
            // DRAFT so it lands in FTLA Preparation for review before anyone submits it onward.
            'status'               => 'DRAFT',
        ];
        if (count($legs) > 1) {
            $payload['from_accounts']   = $legs;
            $payload['transfer_amount'] = round(array_sum(array_column($legs, 'amount')), 2);
        }

        $ftla = new FtlaService();
        $result = $ftla->create($payload, $userId);
        if (!$result['success']) {
            return $result;
        }

        App\Execute(
            "UPDATE {$this->tableMovementRequests} SET
                status = 'GENERATED', fund_transfer_id = " . (int) ($result['data']['fund_transfer_id'] ?? 0) . ",
                additional_fund_transfer_ids = '{}',
                generated_by = {$userId}, generated_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        $message = 'FTLA ' . ($result['data']['ftla_number'] ?? '') . ' generated for Movement Request #' . $id . '.';
        if (count($legs) > 1) {
            $message .= ' It debits ' . count($legs) . ' accounts in one FTLA.';
        }

        return ['success' => true, 'message' => $message, 'data' => $result['data']];
    }

    public function rejectMovementRequest(int $id, array $body, int $userId): array
    {
        $req = App\ExecuteRow("SELECT request_id, status FROM {$this->tableMovementRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Movement Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'PENDING') {
            return ['success' => false, 'message' => "Movement Request #{$id} is already {$req['status']}."];
        }
        $reason = trim((string) ($body['rejection_reason'] ?? ''));
        if ($reason === '') {
            return ['success' => false, 'message' => 'A reason is required to reject this request.'];
        }

        App\Execute(
            "UPDATE {$this->tableMovementRequests} SET
                status = 'REJECTED', rejection_reason = {$this->str($reason)},
                reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        return ['success' => true, 'message' => "Movement Request #{$id} rejected."];
    }

    // ══════════════════════════════════════════════════════
    // POOL REQUESTS — "New Pool" no longer creates fims.cash_pools directly;
    // it sits here as PENDING until Approve calls createPool() with the
    // stored data. Editing an existing pool is untouched.
    // ══════════════════════════════════════════════════════

    public function getPoolRequests(array $params, int $userId = 0): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['status'])) {
                $where[] = 'status = ' . $this->str(strtoupper((string) $params['status']));
            }
            if (!$this->seesAllRequests($userId)) {
                $rcId = $this->currentUserRcId($userId);
                $cond = "requested_by = {$userId}";
                if ($rcId !== null) {
                    $cond = "({$cond} OR " . $this->requesterDeptFilter((string) $this->tablePoolRequests, $rcId)
                        . ' OR ' . $this->poolMemberRcFilter((string) $this->tablePoolRequests, $rcId) . ')';
                }
                $where[] = $cond;
            }
            $whereSql = implode(' AND ', $where);

            $page  = max(1, (int) ($params['page'] ?? 1));
            $limit = max(1, (int) ($params['page_size'] ?? 15));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tablePoolRequests} WHERE {$whereSql}", 'DB');
            $rows  = App\ExecuteRowsAssociative(
                "SELECT *, jsonb_array_length(member_accounts) AS member_count
                 FROM {$this->tablePoolRequests}
                 WHERE {$whereSql}
                 ORDER BY status = 'PENDING' DESC, requested_at DESC
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows, 'total' => $total];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::getPoolRequests ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load Pool Requests.'];
        }
    }

    public function requestPool(array $body, int $userId): array
    {
        $poolName = trim((string) ($body['pool_name'] ?? ''));
        if ($poolName === '') {
            return ['success' => false, 'message' => 'Pool Name is required.'];
        }
        $members = $this->normalizeMembers($body['member_accounts'] ?? []);
        if (!array_filter($members, static fn ($m) => $m['role'] === 'MASTER')) {
            return ['success' => false, 'message' => 'At least one member account must be assigned the Master role.'];
        }
        $justification = trim((string) ($body['justification'] ?? ''));
        if ($justification === '') {
            return ['success' => false, 'message' => 'A justification for this request is required.'];
        }

        try {
            $row = App\ExecuteRow(
                "INSERT INTO {$this->tablePoolRequests}
                    (pool_name, fund_source, description, member_accounts, authorized_approvers,
                     effective_date, justification, status, requested_by, requested_at)
                 VALUES (
                    {$this->str($poolName)}, {$this->strOrNull($body['fund_source'] ?? null)},
                    {$this->strOrNull($body['description'] ?? null)}, {$this->jsonb($members, '[]')},
                    {$this->strOrNull($body['authorized_approvers'] ?? null)}, {$this->dateOrNull($body['effective_date'] ?? null)},
                    {$this->str($justification)}, 'PENDING', {$userId}, CURRENT_TIMESTAMP
                 ) RETURNING request_id",
                'DB'
            );

            return ['success' => true, 'message' => "Pool Request \"{$poolName}\" submitted for approval.", 'data' => ['request_id' => (int) $row['request_id']], 'httpCode' => 201];
        } catch (\Exception $e) {
            App\LogError('CrossAccessService::requestPool ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to submit the Pool Request.'];
        }
    }

    public function approvePoolRequest(int $id, int $userId): array
    {
        $req = App\ExecuteRow("SELECT * FROM {$this->tablePoolRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Pool Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'PENDING') {
            return ['success' => false, 'message' => "Pool Request #{$id} is already {$req['status']}."];
        }

        $members = is_array($req['member_accounts']) ? $req['member_accounts'] : (json_decode((string) $req['member_accounts'], true) ?: []);
        $result = $this->createPool([
            'pool_name'             => $req['pool_name'],
            'fund_source'           => $req['fund_source'],
            'description'           => $req['description'],
            'member_accounts'       => $members,
            'authorized_approvers'  => $req['authorized_approvers'],
            'effective_date'        => $req['effective_date'],
        ], $userId);
        if (!$result['success']) {
            return $result;
        }

        App\Execute(
            "UPDATE {$this->tablePoolRequests} SET
                status = 'APPROVED', pool_id = " . (int) ($result['data']['pool_id'] ?? 0) . ",
                reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        return ['success' => true, 'message' => "Pool Request approved — Cash Pool \"{$req['pool_name']}\" created.", 'data' => $result['data']];
    }

    public function rejectPoolRequest(int $id, array $body, int $userId): array
    {
        $req = App\ExecuteRow("SELECT request_id, status FROM {$this->tablePoolRequests} WHERE request_id = {$id}", 'DB');
        if (!$req) {
            return ['success' => false, 'message' => "Pool Request #{$id} not found.", 'httpCode' => 404];
        }
        if ($req['status'] !== 'PENDING') {
            return ['success' => false, 'message' => "Pool Request #{$id} is already {$req['status']}."];
        }
        $reason = trim((string) ($body['rejection_reason'] ?? ''));
        if ($reason === '') {
            return ['success' => false, 'message' => 'A reason is required to reject this request.'];
        }

        App\Execute(
            "UPDATE {$this->tablePoolRequests} SET
                status = 'REJECTED', rejection_reason = {$this->str($reason)},
                reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE request_id = {$id}",
            'DB'
        );

        return ['success' => true, 'message' => "Pool Request #{$id} rejected."];
    }
}
