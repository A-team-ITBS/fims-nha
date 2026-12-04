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

    /** The transfer_type values this module's Cash Movements tab lists/stats. */
    private const MOVEMENT_TYPES = ['CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT', 'REVERSION'];

    /** Of those, the three TREASURY's own summary cards cover (Reversion has no card — it's a plain filter option). */
    private const STAT_TYPES = ['CROSS_ACCESS', 'INTER_ACCOUNT', 'POOL_MOVEMENT'];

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
}
