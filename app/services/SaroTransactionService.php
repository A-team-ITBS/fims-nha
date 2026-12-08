<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * The SARO ledger — fims.saro_transaction ("01 - table/59").
 *
 * A SARO (fims.fund_tracking, type SARO) keeps its original amount for ever; what the RFAs charged to it have taken out is recorded here, one signed row per movement, and a
 * SARO's balance is WORKED OUT from them:
 *
 *     balance = fund_tracking.amount + SUM(saro_transaction.amount)        (a charge is negative)
 *
 * Nothing in the application ever writes fund_tracking.amount for this — a SARO is never touched by an RFA, only a row here is added.
 *
 * A fourth kind of row, AUTHORITY, is not an RFA's: an approved Fund Adjustment (FundAdjustmentService) that INCREASES or REDUCES a funding authority appends one (allocation_id NULL, signed,
 * + increase / − reduction), so the same formula still holds — balance = amount + SUM(all rows) — and an increase raises the balance the RFA over-balance check uses. "Charged" is only
 * what the RFAs took, so chargedBySaro() leaves the AUTHORITY rows out and authorityBySaro() gives their total; chargedByOthers() is the net (it is used for "what is left").
 *
 * WHEN an RFA charges its SARO: not when the SARO is picked on the RFA form, but when the RFA gets its LAST approval (status Approved). BudgetAllocationService decides that
 * (syncSaroLedger(): a Draft / under-review RFA is passed to apply() as "charges no SARO") and calls apply() from the final approval, and from create / update / delete.
 *
 *   apply()         called by BudgetAllocationService (final approval, create / update / delete of an RFA, inside its transaction): "this RFA now charges $amount to SARO $saroId
 *                   (null = it charges no SARO — none picked, not approved yet, or deleted)". It appends the DIFFERENCE between that and what the ledger already holds for the RFA —
 *                   a CHARGE, an ADJUSTMENT or a REVERSAL — so calling it again with the same facts adds nothing, and an approval, a changed amount, a SARO taken off or swapped, or
 *                   an RFA deleted, all come out right.
 *   chargedBySaro() what is charged to each of some SAROs (positive = taken off the SARO), for the SARO registry and the RFA form's picker.
 *   forSaro()       one SARO's ledger, oldest first, each row with the RFA it belongs to and the SARO's balance after it, for the registry's View Details.
 *
 * Append-only: rows are never updated or deleted, so an RFA's own rows always add up to what it charges its SARO now (0 once reversed), and the history stays.
 * If the table does not exist yet (the code was deployed before the SQL installer ran) every method does nothing / answers "nothing charged" instead of failing: an RFA still saves,
 * and "02 - alter_table/83" / "86" post the charge of the already-approved RFAs that name a SARO when the installer runs.
 */
class SaroTransactionService
{
    public const TYPE_CHARGE = 'CHARGE';
    public const TYPE_ADJUSTMENT = 'ADJUSTMENT';
    public const TYPE_REVERSAL = 'REVERSAL';
    /** an approved Fund Adjustment raised (+) / lowered (-) the funding authority: no RFA, allocation_id NULL ("02 - alter_table/90") */
    public const TYPE_AUTHORITY = 'AUTHORITY';

    private string $table = 'fims.saro_transaction';

    /** Whether the table exists, asked once per request (null = not asked yet). */
    private static ?bool $available = null;

    public function available(): bool
    {
        if (self::$available === null) {
            try {
                self::$available = (int) App\ExecuteScalar("SELECT CASE WHEN to_regclass('{$this->table}') IS NULL THEN 0 ELSE 1 END", 'DB') === 1;
            } catch (\Throwable $e) {
                App\LogError('SaroTransactionService::available '.$e->getMessage());
                self::$available = false;
            }
        }

        return self::$available;
    }

    /**
     * Makes the ledger say that RFA $allocationId now charges $amount to SARO $saroId (null = it charges no SARO: none picked, deleted, or not an RFA). Appends one row per SARO whose
     * net charge for this RFA differs from that: REVERSALs first (a SARO taken off or replaced), then the CHARGE / ADJUSTMENT. $deleted only words the reason of a reversal.
     * Run it inside the transaction that saved the RFA, so the two stand or fall together; it does not start one itself.
     */
    public function apply(int $allocationId, ?int $saroId, float $amount, ?int $userId = null, bool $deleted = false): void
    {
        if ($allocationId <= 0 || !$this->available()) {
            return;
        }

        $amount = round(max(0.0, $amount), 2);
        // what the ledger should hold for this RFA, per SARO: the charge as a negative number
        $want = ($saroId !== null && $saroId > 0 && $amount > 0) ? [$saroId => -$amount] : [];

        $have = [];
        foreach (App\ExecuteRows(
            "SELECT fund_tracking_id, COALESCE(SUM(amount), 0) AS net FROM {$this->table} WHERE allocation_id = {$allocationId} GROUP BY fund_tracking_id",
            'DB'
        ) ?: [] as $r) {
            $have[(int) $r['fund_tracking_id']] = round((float) $r['net'], 2);
        }

        $moves = [];
        foreach (array_unique(array_merge(array_keys($have), array_keys($want))) as $sid) {
            $delta = round(($want[$sid] ?? 0.0) - ($have[$sid] ?? 0.0), 2);
            if (abs($delta) < 0.005) {
                continue;   // already says it
            }
            if (!isset($want[$sid])) {
                $type = self::TYPE_REVERSAL;
                $why = $deleted ? 'RFA deleted' : ($want ? 'Another SARO was picked on the RFA' : ($amount > 0 ? 'SARO taken off the RFA, or the RFA is no longer approved' : 'RFA amount is now zero'));
            } elseif (abs($have[$sid] ?? 0.0) < 0.005) {
                $type = self::TYPE_CHARGE;
                $why = 'RFA approved (final approval)';
            } else {
                $type = self::TYPE_ADJUSTMENT;
                $why = 'Approved RFA amount changed';
            }
            $moves[] = [$type === self::TYPE_REVERSAL ? 0 : 1, (int) $sid, $type, $delta, $why];
        }
        usort($moves, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        foreach ($moves as [, $sid, $type, $delta, $why]) {
            App\Execute(
                "INSERT INTO {$this->table} (fund_tracking_id, allocation_id, transaction_type, amount, remarks, created_by)
                 VALUES ({$sid}, {$allocationId}, '{$type}', ".number_format($delta, 2, '.', '').', '.App\QuotedValue($why, App\DataType::STRING, 'DB').', '.($userId !== null && $userId > 0 ? $userId : 'NULL').')',
                'DB'
            );
        }
    }

    /**
     * What is charged to each of these SAROs — fund_tracking.id => amount taken off it (positive; a SARO with no ledger row is 0).
     *
     * @param list<int|string> $saroIds
     *
     * @return array<int,float>
     */
    public function chargedBySaro(array $saroIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $saroIds), static fn (int $i): bool => $i > 0)));
        if (!$ids || !$this->available()) {
            return [];
        }

        $out = array_fill_keys($ids, 0.0);
        foreach (App\ExecuteRows(
            "SELECT fund_tracking_id, COALESCE(SUM(amount), 0) AS net FROM {$this->table} WHERE fund_tracking_id IN (".implode(',', $ids).") AND transaction_type <> '".self::TYPE_AUTHORITY."' GROUP BY fund_tracking_id",
            'DB'
        ) ?: [] as $r) {
            $out[(int) $r['fund_tracking_id']] = round(-(float) $r['net'], 2);
        }

        return $out;
    }

    /**
     * What approved Fund Adjustments have added to (positive) or taken off (negative) each of these fundings' authority — fund_tracking.id => signed total of its AUTHORITY rows
     * (0 when it has none, or when the ledger table is not there yet). A funding's authority is its own amount + this; its balance is that less what is charged.
     *
     * @param list<int|string> $fundIds
     *
     * @return array<int,float>
     */
    public function authorityBySaro(array $fundIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $fundIds), static fn (int $i): bool => $i > 0)));
        if (!$ids || !$this->available()) {
            return [];
        }

        $out = array_fill_keys($ids, 0.0);
        foreach (App\ExecuteRows(
            "SELECT fund_tracking_id, COALESCE(SUM(amount), 0) AS net FROM {$this->table} WHERE fund_tracking_id IN (".implode(',', $ids).") AND transaction_type = '".self::TYPE_AUTHORITY."' GROUP BY fund_tracking_id",
            'DB'
        ) ?: [] as $r) {
            $out[(int) $r['fund_tracking_id']] = round((float) $r['net'], 2);
        }

        return $out;
    }

    /**
     * Records that an approved Fund Adjustment changed a funding's authority by $signed (+ increase, − reduction): one AUTHORITY row, no RFA. Run it inside the transaction that approves
     * the adjustment. Unlike the RFA charge it is NOT skipped when the table is missing — an approval that could not take effect must not look as if it had — it throws instead.
     */
    public function addAuthority(int $fundId, float $signed, string $why, ?int $userId = null): void
    {
        if ($fundId <= 0 || abs($signed) < 0.005) {
            return;
        }
        if (!$this->available()) {
            throw new \RuntimeException('The SARO ledger (fims.saro_transaction) is not in this database yet — run "_assets/sql/01 - fims/01 - table/59 - fims_saro_transaction.sql" and "02 - alter_table/90".');
        }
        App\Execute(
            "INSERT INTO {$this->table} (fund_tracking_id, allocation_id, transaction_type, amount, remarks, created_by)
             VALUES ({$fundId}, NULL, '".self::TYPE_AUTHORITY."', ".number_format(round($signed, 2), 2, '.', '').', '.App\QuotedValue($why, App\DataType::STRING, 'DB').', '.($userId !== null && $userId > 0 ? $userId : 'NULL').')',
            'DB'
        );
    }

    /**
     * What every RFA EXCEPT $exceptAllocationId has charged to this SARO (positive = taken off the SARO; 0 when the ledger table is not there yet). An approved RFA's own charge is
     * in the ledger already, so "what is left for this RFA" is the SARO's amount less THIS — never less its own: BudgetAllocationService::saroShortfall().
     */
    public function chargedByOthers(int $saroId, int $exceptAllocationId): float
    {
        if ($saroId <= 0 || !$this->available()) {
            return 0.0;
        }

        return round(-(float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(amount), 0) FROM {$this->table} WHERE fund_tracking_id = {$saroId} AND allocation_id IS DISTINCT FROM {$exceptAllocationId}",
            'DB'
        ), 2);
    }

    /**
     * One SARO's ledger, oldest first. Each row: { id, type, amount (signed), remarks, created_at, allocation_id, rfa_no (the RFA's number, else its request reference), rfa_status, rfa_deleted,
     * balance_after (the SARO's balance once this row is in: $saroAmount + the rows so far) }.
     *
     * @return list<array<string,mixed>>
     */
    public function forSaro(int $saroId, float $saroAmount): array
    {
        if ($saroId <= 0 || !$this->available()) {
            return [];
        }

        $rows = App\ExecuteRows(
            "SELECT t.saro_transaction_id, t.allocation_id, t.transaction_type, t.amount, t.remarks, t.created_at,
                    SUM(t.amount) OVER (ORDER BY t.created_at, t.saro_transaction_id) AS running,
                    a.allocation_number, a.request_referrence_no, a.deleted_at AS allocation_deleted_at, st.name AS status_name
             FROM {$this->table} t
             LEFT JOIN fims.budget_allocation a ON a.allocation_id = t.allocation_id
             LEFT JOIN fims.settings_status st ON st.id = a.status_id
             WHERE t.fund_tracking_id = {$saroId}
             ORDER BY t.created_at, t.saro_transaction_id",
            'DB'
        ) ?: [];

        return array_map(static function (array $r) use ($saroAmount): array {
            return [
                'id' => (int) $r['saro_transaction_id'],
                'type' => (string) $r['transaction_type'],
                'amount' => round((float) $r['amount'], 2),
                'remarks' => (string) ($r['remarks'] ?? ''),
                'created_at' => $r['created_at'],
                'allocation_id' => $r['allocation_id'] !== null ? (int) $r['allocation_id'] : null,
                'rfa_no' => trim((string) ($r['allocation_number'] ?? '')) !== '' ? trim((string) $r['allocation_number']) : trim((string) ($r['request_referrence_no'] ?? '')),
                'rfa_status' => (string) ($r['status_name'] ?? ''),
                'rfa_deleted' => $r['allocation_deleted_at'] !== null,
                'balance_after' => round($saroAmount + (float) $r['running'], 2),
            ];
        }, $rows);
    }
}
