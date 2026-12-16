<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Petty Cash Vouchers (fims.petty_cash_vouchers) — step 4 of the Petty Cash flow, behind the Petty
 * Cash Voucher tab of app/pages/pcf-page.php (form/pcv-form.php).
 *
 * A PCV is recorded against an established, ACTIVE Petty Cash Fund (fims.petty_cash_funds) — never
 * for more than that fund currently has left: create() checks the fund's `authorized_amount` against
 * the sum of every other non-cancelled PCV's `net_amount` already drawn on it (fundBalance()), the
 * same "never more than the ceiling" shape PettyCashFundService::ceilingError() uses against an
 * officer's accountability.
 *
 * Expense lines, the ATC withholding rows, Other Deductions and the manual Accounting Entries grid
 * are stored as JSONB (see "01 - table/64" for why) — this service computes every total from them
 * itself (gross/VAT/EWT/other/net) rather than trusting whatever the client sent, the same way a DV's
 * net_amount is always server-recomputed.
 *
 * APPROVAL — PREPARED, NOT WIRED UP, same convention as PettyCashFundService: REVIEW_STEPS is
 * deliberately empty, so create() issues a PCV straight into 'Issued'. Liquidation is a SEPARATE
 * action (liquidate()), not a further step of that chain — a PCV goes straight from 'Issued' to
 * 'Liquidated' once its custodian accounts for the cash.
 */
class PettyCashVoucherService
{
    private const VAT_FACTOR = 1.12;   // standard 12% VAT — same as DisbursementVoucherService

    private string $table = 'fims.petty_cash_vouchers';
    private string $tableFund = 'fims.petty_cash_funds';
    private string $tableOfficer = 'fims.accountable_officers';
    private string $tableStatus = 'fims.settings_status';
    private string $tableRep = 'fims.petty_cash_replenishments';
    private string $tableRepItem = 'fims.petty_cash_replenishment_items';

    /** This module's rows in fims.settings_status and fims.status_change_log. */
    public const STATUS_FOR = 'petty_cash_voucher';

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_ISSUED = 'ISSUED';
    public const STATUS_LIQUIDATED = 'LIQUIDATED';
    public const STATUS_CANCELLED = 'CANCELLED';

    /** Empty on purpose — see the class docblock. Same shape PettyCashFundService::REVIEW_STEPS uses. */
    private const REVIEW_STEPS = [];

    private const FULL_NAME_SQL = "trim(both ', ' from
        concat_ws(', ', nullif(trim(ao.last_name), ''),
            trim(concat_ws(' ', nullif(trim(ao.first_name), ''), nullif(trim(ao.middle_name), ''), nullif(trim(ao.suffix), ''))))
    )";

    private const LIST_COLUMNS = 'pcv.petty_cash_voucher_id, pcv.pcv_number, pcv.petty_cash_fund_id,
        pcv.particulars, pcv.vat_inclusive, pcv.vat_type, pcv.vat_rate, pcv.atc_lines, pcv.other_deductions, pcv.entries,
        pcv.gross_amount, pcv.total_vat_amount, pcv.total_ewt_amount, pcv.total_other_amount, pcv.net_amount,
        pcv.requested_by_name, pcv.requested_by_position, pcv.approved_by_name, pcv.approved_by_position,
        pcv.status_id, pcv.remarks,
        pcv.total_amount_granted, pcv.or_number, pcv.total_amount_paid, pcv.amount_refunded,
        pcv.payee_signature_date, pcv.received_refund, pcv.reimbursement_paid, pcv.liquidation_submitted,
        pcv.reimbursement_received, pcv.custodian_name, pcv.custodian_position, pcv.payee_name, pcv.payee_position,
        pcv.liquidated_at, pcv.created_by, pcv.created_at, pcv.updated_at';

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    private function intOrNull(mixed $v): ?int
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' || !is_numeric($v) ? null : (int) $v;
    }

    private function sqlStrOrNull(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? 'NULL' : $this->str($s);
    }

    private function sqlDateOrNull(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? 'NULL' : $this->str($s) . '::date';
    }

    private function sqlBool(mixed $v): string
    {
        return $v ? 'TRUE' : 'FALSE';
    }

    private function sqlJsonb(mixed $v): string
    {
        return $this->str(json_encode(is_array($v) ? array_values($v) : [])) . '::jsonb';
    }

    private function decodeJson(mixed $v): array
    {
        if (is_array($v)) {
            return $v;
        }

        return is_string($v) ? (json_decode($v, true) ?: []) : [];
    }

    private function fromJoinSql(): string
    {
        return "FROM {$this->table} pcv
                JOIN {$this->tableFund} pcf ON pcf.petty_cash_fund_id = pcv.petty_cash_fund_id
                JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                LEFT JOIN {$this->tableStatus} st ON st.id = pcv.status_id";
    }

    private function selectColumnsSql(): string
    {
        return self::LIST_COLUMNS . ', pcf.pcf_number, pcf.authorized_amount AS fund_authorized_amount, '
            . self::FULL_NAME_SQL . " AS custodian_registry_name,
                st.name AS status_name, st.status_code, st.color AS status_color";
    }

    private function statusIdByCode(string $code): ?int
    {
        $row = App\ExecuteRow(
            "SELECT id FROM {$this->tableStatus}
              WHERE status_for = " . $this->str(self::STATUS_FOR) . '
                AND status_code = ' . $this->str($code),
            'DB'
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    private function statusOnCreate(): string
    {
        return self::REVIEW_STEPS === [] ? self::STATUS_ISSUED : (string) array_key_first(self::REVIEW_STEPS);
    }

    /** Every status defined for this module — the tab's Status filter. */
    public function fetchStatuses(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT id, status_code, name, color FROM {$this->tableStatus}
                  WHERE status_for = " . $this->str(self::STATUS_FOR) . ' ORDER BY id',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::fetchStatuses ' . $e->getMessage());

            return $this->fail('Failed to load petty cash voucher statuses.');
        }
    }

    /**
     * The fund's running balance: its authorized_amount less the net_amount of every PCV already
     * drawn on it that isn't Cancelled. $exceptId skips one voucher (editing it must not count it
     * against itself). Returns null when the fund doesn't exist.
     */
    private function fundBalance(int $fundId, ?int $exceptId = null): ?float
    {
        $fund = App\ExecuteRow(
            "SELECT authorized_amount FROM {$this->tableFund} WHERE petty_cash_fund_id = {$fundId} AND deleted_at IS NULL",
            'DB'
        );
        if (!$fund) {
            return null;
        }
        $except = $exceptId !== null ? " AND petty_cash_voucher_id <> {$exceptId}" : '';
        $drawn = (float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(net_amount), 0) FROM {$this->table}
              WHERE petty_cash_fund_id = {$fundId} AND deleted_at IS NULL
                AND status_id <> " . ($this->statusIdByCode(self::STATUS_CANCELLED) ?? 0) . $except
                // A PCV whose replenishment the custodian has CONFIRMED RECEIVED (step 13b — the DV was Released and the money reached them) is paid back
                // to the fund, so it no longer draws on it. Until then the money is only on its way and the balance stays down.
                . " AND NOT EXISTS (SELECT 1 FROM {$this->tableRepItem} ri
                                     JOIN {$this->tableRep} rp ON rp.replenishment_id = ri.replenishment_id AND rp.status <> 'CANCELLED' AND ri.status <> 'RETURNED' AND EXISTS (SELECT 1 FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_replenishment' AND l.record_id = rp.replenishment_id::text AND l.status = 'RECEIVED')
                                    WHERE ri.petty_cash_voucher_id = {$this->table}.petty_cash_voucher_id)",
            'DB'
        );

        return (float) $fund['authorized_amount'] - $drawn;
    }

    /**
     * Server-computed totals from the lines the client sent — never trusted as given. Returns
     * [gross, totalVat, totalEwt, totalOther, net, cleanParticulars, cleanAtc, cleanOther, cleanEntries].
     */
    private function computeTotals(array $particulars, string $vatType, float $vatRate, array $atcLines, array $otherDeductions): array
    {
        $cleanParticulars = [];
        $gross = 0.0;
        foreach ($particulars as $p) {
            $amount = (float) str_replace(',', '', (string) ($p['expense_amount'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            $cleanParticulars[] = [
                'expense_name' => trim((string) ($p['expense_name'] ?? '')) ?: null,
                'expense_amount' => round($amount, 2),
                'account_id' => $this->intOrNull($p['account_id'] ?? null) !== null ? (string) $p['account_id'] : null,
                'account_code' => trim((string) ($p['account_code'] ?? '')) ?: null,
                'account_title' => trim((string) ($p['account_title'] ?? '')) ?: null,
            ];
            $gross += $amount;
        }
        $gross = round($gross, 2);

        // Same VAT treatment as the Disbursement Voucher form (statutory 12%): Inclusive backs the VAT out of the gross, Exclusive
        // adds it on top (the base stays the gross), Non-VAT has none (base = gross). The optional Withholding VAT rate applies to that
        // VAT-exclusive base — and that base is also what every ATC row withholds on (server-authoritative, whatever was typed).
        $vatType = in_array($vatType, ['inclusive', 'exclusive', 'none'], true) ? $vatType : 'inclusive';
        $statutoryVat = $vatType === 'inclusive' ? round($gross - $gross / self::VAT_FACTOR, 2)
            : ($vatType === 'exclusive' ? round($gross * (self::VAT_FACTOR - 1), 2) : 0.0);
        $vatBase = $vatType === 'inclusive' ? round($gross - $statutoryVat, 2) : $gross;
        $totalVat = $vatType !== 'none' && $vatRate > 0 ? round($vatBase * $vatRate / 100, 2) : 0.0;   // Withholding VAT

        $cleanAtc = [];
        $totalEwt = 0.0;
        foreach ($atcLines as $a) {
            $code = trim((string) ($a['atc_code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $rate = (float) ($a['ewt_rate'] ?? 0);
            $wht = round($vatBase * $rate / 100, 2);
            $cleanAtc[] = ['atc_code' => $code, 'ewt_rate' => $rate, 'tax_base' => round($vatBase, 2), 'withholding_tax' => $wht];
            $totalEwt += $wht;
        }
        $totalEwt = round($totalEwt, 2);

        $cleanOther = [];
        $totalOther = 0.0;
        foreach ($otherDeductions as $o) {
            $amount = (float) str_replace(',', '', (string) ($o['amount'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            $typeId = $this->intOrNull($o['deduction_type_id'] ?? null);
            $type = $typeId !== null ? App\ExecuteRow("SELECT name, account_code FROM fims.deduction_types WHERE deduction_type_id = {$typeId}", 'DB') : null;
            $cleanOther[] = [
                'deduction_type_id' => $typeId,
                'description' => trim((string) ($o['description'] ?? '')) ?: ($type['name'] ?? null),
                'account_code' => $type['account_code'] ?? null,
                'amount' => round($amount, 2),
            ];
            $totalOther += $amount;
        }
        $totalOther = round($totalOther, 2);

        // Exclusive: the Withholding VAT amount is VAT added ON TOP of the gross (it raises the net), the opposite of every other deduction.
        $net = round($gross + ($vatType === 'exclusive' ? $totalVat : -$totalVat) - $totalEwt - $totalOther, 2);

        return [$gross, $totalVat, $totalEwt, $totalOther, $net, $cleanParticulars, $cleanAtc, $cleanOther];
    }

    /** Entries lines, cleaned: an account_id is required, and at least one of debit/credit > 0. */
    private function cleanEntries(array $entries): array
    {
        $clean = [];
        foreach ($entries as $e) {
            $accountId = $this->intOrNull($e['account_id'] ?? null);
            $code = trim((string) ($e['account_code'] ?? ''));
            if ($accountId === null && $code !== '') {
                // An auto-built line (ATC / deduction account) is known by its code only — resolve it here.
                $accountId = $this->intOrNull(App\ExecuteScalar('SELECT account_id FROM fims.chart_of_accounts WHERE account_code = ' . $this->str($code) . ' LIMIT 1', 'DB'));
            }
            $debit = (float) str_replace(',', '', (string) ($e['debit'] ?? 0));
            $credit = (float) str_replace(',', '', (string) ($e['credit'] ?? 0));
            if ($accountId === null || ($debit <= 0 && $credit <= 0)) {
                continue;
            }
            $clean[] = [
                'account_id' => $accountId,
                'sl_code' => trim((string) ($e['sl_code'] ?? '')) ?: null,
                'description' => trim((string) ($e['description'] ?? '')) ?: null,
                'debit' => round($debit, 2),
                'credit' => round($credit, 2),
            ];
        }

        return $clean;
    }

    /** PCV-<year>-<0001>, counting within the year only. Same advisory-lock pattern PCF numbers use. */
    private function nextPcvNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.petty_cash_vouchers.pcv_number'))", 'DB');

        $year = date('Y');
        $prefix = "PCV-{$year}-";
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(pcv_number FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(pcv_number FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->table} WHERE LEFT(pcv_number, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** The registry list. Filters: search (PCV number, fund number), status_code, petty_cash_fund_id. */
    public function fetchAll(?int $page = 1, int $limit = 15, array $filters = []): array
    {
        try {
            $where = ['pcv.deleted_at IS NULL'];

            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $s = $this->str('%' . $search . '%');
                $where[] = '(pcv.pcv_number ILIKE ' . $s . ' OR pcf.pcf_number ILIKE ' . $s . ' OR ' . self::FULL_NAME_SQL . ' ILIKE ' . $s . ')';
            }
            $statusCode = trim((string) ($filters['status_code'] ?? ''));
            if ($statusCode !== '') {
                $where[] = 'st.status_code = ' . $this->str(strtoupper($statusCode));
            }
            if (($fundId = $this->intOrNull($filters['petty_cash_fund_id'] ?? null)) !== null) {
                $where[] = "pcv.petty_cash_fund_id = {$fundId}";
            }
            $whereSql = implode(' AND ', $where);

            $total = (int) App\ExecuteScalar('SELECT COUNT(*) ' . $this->fromJoinSql() . " WHERE {$whereSql}", 'DB');

            $summary = App\ExecuteRow(
                "SELECT COUNT(*) FILTER (WHERE st.status_code IN ('ISSUED', 'LIQUIDATED')) AS released,
                        COUNT(*) FILTER (WHERE st.status_code = 'ISSUED')                  AS for_liquidation,
                        COALESCE(SUM(pcv.net_amount) FILTER (WHERE st.status_code <> 'CANCELLED'), 0) AS total_amount
                 " . $this->fromJoinSql() . " WHERE {$whereSql}",
                'DB'
            ) ?: [];
            // With a fund picked: its authorized amount and what is left of it (authorized less every non-cancelled PCV drawn — fundBalance()).
            if ($fundId !== null) {
                $authorized = App\ExecuteScalar("SELECT authorized_amount FROM {$this->tableFund} WHERE petty_cash_fund_id = {$fundId} AND deleted_at IS NULL", 'DB');
                $summary['authorized_amount'] = $authorized !== null && $authorized !== false ? (float) $authorized : null;
                $summary['balance'] = $this->fundBalance($fundId);
            }

            $sql = 'SELECT ' . $this->selectColumnsSql() . ' ' . $this->fromJoinSql()
                . " WHERE {$whereSql} ORDER BY pcv.petty_cash_voucher_id DESC";

            if ($page !== null) {
                $limit = $limit > 0 ? $limit : 15;
                $page = $page > 0 ? $page : 1;
                $offset = ($page - 1) * $limit;
                $sql .= " LIMIT {$limit} OFFSET {$offset}";
            }

            $rows = App\ExecuteRows($sql, 'DB') ?: [];
            foreach ($rows as &$r) {
                $r['particulars'] = $this->decodeJson($r['particulars'] ?? null);
                $r['atc_lines'] = $this->decodeJson($r['atc_lines'] ?? null);
                $r['other_deductions'] = $this->decodeJson($r['other_deductions'] ?? null);
                $r['entries'] = $this->decodeJson($r['entries'] ?? null);
            }
            unset($r);

            return [
                'success' => true,
                'data' => $rows,
                'summary' => $summary,
                'pagination' => $page === null ? null : [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => $total,
                    'last_page' => $limit > 0 ? (int) ceil($total / $limit) : 1,
                ],
            ];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::fetchAll ' . $e->getMessage());

            return $this->fail('Failed to load petty cash vouchers.');
        }
    }

    public function fetchById(int|string $id): array
    {
        try {
            $id = (int) $id;
            $row = App\ExecuteRow(
                'SELECT ' . $this->selectColumnsSql() . ' ' . $this->fromJoinSql()
                . " WHERE pcv.petty_cash_voucher_id = {$id} AND pcv.deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash voucher #{$id} not found.");
            }
            $row['particulars'] = $this->decodeJson($row['particulars'] ?? null);
            $row['atc_lines'] = $this->decodeJson($row['atc_lines'] ?? null);
            $row['other_deductions'] = $this->decodeJson($row['other_deductions'] ?? null);
            $row['entries'] = $this->decodeJson($row['entries'] ?? null);
            // Saved entries keep only account_id — add the code/title for display.
            foreach ($row['entries'] as &$en) {
                $aid = (string) ($en['account_id'] ?? '');
                $acc = $aid !== '' ? App\ExecuteRow('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE TRIM(account_id::text) = ' . $this->str($aid), 'DB') : null;
                $en['account_code'] = $acc['account_code'] ?? null;
                $en['account_title'] = $acc['account_title'] ?? null;
            }
            unset($en);

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::fetchById ' . $e->getMessage());

            return $this->fail('Failed to load the petty cash voucher.');
        }
    }

    /**
     * Record a new PCV against a fund. The fund must exist, be ACTIVE, and have enough balance left
     * to cover this voucher's net amount (fundBalance()) — the same "never more than the ceiling"
     * rule PettyCashFundService::create() applies against the officer's own accountability.
     */
    public function create(array $body, ?int $userId = null): array
    {
        try {
            $fundId = $this->intOrNull($body['petty_cash_fund_id'] ?? null);
            if ($fundId === null) {
                return $this->fail('A petty cash fund is required.');
            }
            $fund = App\ExecuteRow(
                "SELECT pcf.petty_cash_fund_id, st.status_code
                 FROM {$this->tableFund} pcf
                 LEFT JOIN {$this->tableStatus} st ON st.id = pcf.status_id
                 WHERE pcf.petty_cash_fund_id = {$fundId} AND pcf.deleted_at IS NULL",
                'DB'
            );
            if (!$fund) {
                return $this->fail("Petty cash fund #{$fundId} was not found.");
            }
            if (strtoupper((string) $fund['status_code']) !== 'ACKNOWLEDGED') {
                $code = strtoupper((string) $fund['status_code']);
                return $this->fail($code === 'ACTIVE'
                    ? 'The custodian has not acknowledged receiving this fund yet — use "Acknowledge Fund" first.'
                    : ($code === 'FOR_CLOSURE'
                        ? 'This fund is For Closure — no new petty cash vouchers can be recorded against it.'
                        : 'That petty cash fund is not Acknowledged — vouchers can only be recorded against an acknowledged fund.'));
            }

            $particulars = is_array($body['particulars'] ?? null) ? $body['particulars'] : [];
            $vatType = (string) ($body['vat_type'] ?? (!empty($body['vat_inclusive']) ? 'inclusive' : 'none'));
            // The VAT section only gives the tax base; what is withheld (e.g. WV020 Final Withholding VAT) is entered as ATC rows, so no separate Withholding VAT here.
            $vatRate = 0.0;
            $atcLines = is_array($body['atc_lines'] ?? null) ? $body['atc_lines'] : [];
            $otherDeductions = is_array($body['other_deductions'] ?? null) ? $body['other_deductions'] : [];
            $entries = $this->cleanEntries(is_array($body['entries'] ?? null) ? $body['entries'] : []);

            [$gross, $totalVat, $totalEwt, $totalOther, $net, $cleanParticulars, $cleanAtc, $cleanOther]
                = $this->computeTotals($particulars, $vatType, $vatRate, $atcLines, $otherDeductions);
            $vatType = in_array($vatType, ['inclusive', 'exclusive', 'none'], true) ? $vatType : 'inclusive';
            $vatInclusive = $vatType === 'inclusive';

            if (!$cleanParticulars) {
                return $this->fail('Enter at least one valid expense amount.');
            }

            $balance = $this->fundBalance($fundId);
            if ($balance !== null && $net > $balance + 0.004) {
                return $this->fail('Net amount (' . number_format($net, 2) . ") exceeds this fund's remaining balance of "
                    . number_format($balance, 2) . '.');
            }

            $statusId = $this->statusIdByCode($this->statusOnCreate());
            if ($statusId === null) {
                return $this->fail('The petty cash voucher statuses are not set up in the database yet. '
                    . 'Ask an administrator to run the SQL installer (node install_system.js --sql-only).');
            }

            $pcvNumber = $this->nextPcvNumber();

            $row = App\ExecuteRow(
                "INSERT INTO {$this->table}
                    (pcv_number, petty_cash_fund_id, particulars, vat_inclusive, vat_type, vat_rate, atc_lines, other_deductions, entries,
                     gross_amount, total_vat_amount, total_ewt_amount, total_other_amount, net_amount,
                     requested_by_name, requested_by_position, approved_by_name, approved_by_position, status_id, created_by)
                 VALUES (" . $this->str($pcvNumber) . ", {$fundId}, "
                     . $this->sqlJsonb($cleanParticulars) . ', ' . $this->sqlBool($vatInclusive) . ', ' . $this->str($vatType) . ', ' . (float) $vatRate . ', '
                     . $this->sqlJsonb($cleanAtc) . ', ' . $this->sqlJsonb($cleanOther) . ', ' . $this->sqlJsonb($entries) . ', '
                     . "{$gross}, {$totalVat}, {$totalEwt}, {$totalOther}, {$net}, "
                     . $this->sqlStrOrNull($body['requested_by_name'] ?? null) . ', '
                     . $this->sqlStrOrNull($body['requested_by_position'] ?? null) . ', '
                     . $this->sqlStrOrNull($body['approved_by_name'] ?? null) . ', '
                     . $this->sqlStrOrNull($body['approved_by_position'] ?? null) . ", {$statusId}, "
                     . ($userId !== null ? (int) $userId : 'NULL') . ')
                 RETURNING petty_cash_voucher_id, pcv_number',
                'DB'
            );
            if (!$row) {
                return $this->fail('Failed to save the petty cash voucher.');
            }

            $newId = (int) $row['petty_cash_voucher_id'];
            GlobalService::logStatusChange(self::STATUS_FOR, $newId, $this->statusOnCreate(), $userId);

            return [
                'success' => true,
                'message' => "Petty cash voucher {$row['pcv_number']} saved.",
                'petty_cash_voucher_id' => $newId,
                'pcv_number' => $row['pcv_number'],
                'data' => ['net_amount' => $net, 'gross_amount' => $gross, 'total_vat_amount' => $totalVat,
                    'total_ewt_amount' => $totalEwt, 'total_other_amount' => $totalOther],
            ];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::create ' . $e->getMessage());

            return $this->fail('Failed to save the petty cash voucher.');
        }
    }

    /** Soft delete — only while still Issued (not yet liquidated); the row stays so pcv_number is never reissued. */
    public function delete(int|string $id, ?int $userId = null): array
    {
        try {
            $id = (int) $id;
            $row = App\ExecuteRow(
                "SELECT pcv.petty_cash_voucher_id, st.status_code
                 FROM {$this->table} pcv LEFT JOIN {$this->tableStatus} st ON st.id = pcv.status_id
                 WHERE pcv.petty_cash_voucher_id = {$id} AND pcv.deleted_at IS NULL",
                'DB'
            );
            if (!$row) {
                return $this->fail("Petty cash voucher #{$id} not found.");
            }
            if (strtoupper((string) $row['status_code']) === self::STATUS_LIQUIDATED) {
                return $this->fail('A liquidated petty cash voucher cannot be deleted.');
            }

            App\Execute(
                "UPDATE {$this->table} SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                  WHERE petty_cash_voucher_id = {$id}",
                'DB'
            );

            return ['success' => true, 'message' => 'Petty cash voucher deleted.'];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::delete ' . $e->getMessage());

            return $this->fail('Failed to delete the petty cash voucher.');
        }
    }

    /**
     * The Petty Cash Fund Record (Annex A) for the period: one row per LIQUIDATED PCV of the fund — payments (what was actually paid,
     * from its liquidation), the running balance, the taxes withheld (EWT by rate, withholding VAT, other deductions) and the expense
     * accounts debited (one column per account that appears). Opens with the fund's own funding (the Receipts), less whatever was paid
     * out before the period started. Built from the PCV's request-time lines and entries; only the payment figure is the actual one.
     */
    private function fundRecord(int $fundId, string $from, string $to, ?array $pcvIds = null): array
    {
        $info = (new PettyCashFundService())->fetchById($fundId)['data'] ?? [];
        $f = $this->str($from) . '::date';
        $t = $this->str($to) . '::date';
        $prior = (float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(lv.total_amount_paid), 0) FROM {$this->table} pcv
             JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
             WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL AND pcv.created_at::date < {$f}",
            'DB'
        );
        $pcvs = App\ExecuteRows(
            "SELECT pcv.petty_cash_voucher_id, pcv.pcv_number, pcv.created_at, pcv.particulars, pcv.atc_lines, pcv.entries,
                    pcv.total_vat_amount, pcv.total_other_amount, lv.total_amount_paid
             FROM {$this->table} pcv
             JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
             WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL AND pcv.created_at::date BETWEEN {$f} AND {$t}"
            . ($pcvIds === null ? '' : ($pcvIds ? ' AND pcv.petty_cash_voucher_id IN (' . implode(',', $pcvIds) . ')' : ' AND FALSE')) . "
             ORDER BY pcv.created_at, pcv.petty_cash_voucher_id",
            'DB'
        ) ?: [];

        // account_id -> code/title for every debited account across these PCVs
        $accountIds = [];
        foreach ($pcvs as $r) {
            foreach ($this->decodeJson($r['entries'] ?? null) as $e) {
                if ((float) ($e['debit'] ?? 0) > 0 && !empty($e['account_id'])) {
                    $accountIds[trim((string) $e['account_id'])] = true;
                }
            }
        }
        $accounts = [];
        if ($accountIds) {
            foreach (App\ExecuteRows('SELECT account_id, account_code, account_title FROM fims.chart_of_accounts WHERE TRIM(account_id) IN (' . implode(',', array_map(fn ($i) => $this->str($i), array_map('strval', array_keys($accountIds)))) . ')', 'DB') ?: [] as $a) {
                $accounts[trim((string) $a['account_id'])] = $a;
            }
        }

        $fundingAmount = (float) ($info['funding_amount'] ?? 0);
        $balance = round($fundingAmount - $prior, 2);
        $cols = [];                       // expense account columns that appear: code => title
        $rows = [];
        $tot = ['payments' => 0.0, 'ewt1' => 0.0, 'ewt2' => 0.0, 'ewt5' => 0.0, 'ewt_other' => 0.0, 'vat' => 0.0, 'other' => 0.0, 'expenses' => []];
        foreach ($pcvs as $r) {
            $paid = round((float) $r['total_amount_paid'], 2);
            $balance = round($balance - $paid, 2);
            $ewt = ['1' => 0.0, '2' => 0.0, '5' => 0.0, 'other' => 0.0];
            foreach ($this->decodeJson($r['atc_lines'] ?? null) as $a) {
                $rate = (float) ($a['ewt_rate'] ?? 0);
                $k = abs($rate - 1) < 0.001 ? '1' : (abs($rate - 2) < 0.001 ? '2' : (abs($rate - 5) < 0.001 ? '5' : 'other'));
                $ewt[$k] += (float) ($a['withholding_tax'] ?? 0);
            }
            $exp = [];
            foreach ($this->decodeJson($r['entries'] ?? null) as $e) {
                $dr = (float) ($e['debit'] ?? 0);
                if ($dr <= 0 || empty($e['account_id']) || strcasecmp(trim((string) ($e['description'] ?? '')), 'Withholding VAT') === 0) {
                    continue;
                }
                $a = $accounts[trim((string) $e['account_id'])] ?? null;
                if (!$a) {
                    continue;
                }
                $cols[$a['account_code']] = $a['account_title'];
                $exp[$a['account_code']] = round(($exp[$a['account_code']] ?? 0) + $dr, 2);
                $tot['expenses'][$a['account_code']] = round(($tot['expenses'][$a['account_code']] ?? 0) + $dr, 2);
            }
            $names = array_filter(array_map(static fn ($p) => trim((string) ($p['expense_name'] ?? '')), $this->decodeJson($r['particulars'] ?? null)));
            $vat = round((float) $r['total_vat_amount'], 2);
            $other = round((float) $r['total_other_amount'], 2);
            $rows[] = [
                'date' => substr((string) $r['created_at'], 0, 10), 'pcv_number' => $r['pcv_number'], 'particulars' => implode('; ', $names),
                'payments' => $paid, 'balance' => $balance,
                'ewt1' => round($ewt['1'], 2), 'ewt2' => round($ewt['2'], 2), 'ewt5' => round($ewt['5'], 2), 'ewt_other' => round($ewt['other'], 2),
                'vat' => $vat, 'other' => $other, 'expenses' => $exp,
            ];
            $tot['payments'] += $paid;
            foreach (['ewt1', 'ewt2', 'ewt5', 'ewt_other'] as $k) {
                $tot[$k] += end($rows)[$k];
            }
            $tot['vat'] += $vat;
            $tot['other'] += $other;
        }
        ksort($cols);
        foreach (['payments', 'ewt1', 'ewt2', 'ewt5', 'ewt_other', 'vat', 'other'] as $k) {
            $tot[$k] = round($tot[$k], 2);
        }

        return [
            'fund_source' => $info['fund_source_name'] ?? null,
            'custodian' => $info['officer_name'] ?? null,
            'gl_account' => trim(($info['coa_account_code'] ?? '') . ' ' . ($info['coa_account_title'] ?? '')),
            'funding_dv_no' => $info['dv_no'] ?? null,
            'receipts' => $fundingAmount,
            'opening_balance' => round($fundingAmount - $prior, 2),
            'expense_columns' => array_map(static fn ($c, $tt) => ['code' => (string) $c, 'title' => $tt], array_keys($cols), array_values($cols)),
            'rows' => $rows,
            'totals' => $tot,
        ];
    }

    /**
     * Called by LiquidationVoucherService once a liquidation voucher is recorded for this PCV: Issued -> Liquidated.
     * The liquidation itself (lines, actual amounts, OR/SI, excess cash) lives in fims.liquidations_voucher.
     */
    public function markLiquidated(int $id, ?int $userId = null): array
    {
        $statusId = $this->statusIdByCode(self::STATUS_LIQUIDATED);
        if ($statusId === null) {
            return $this->fail('The petty cash voucher statuses are not set up in the database yet. '
                . 'Ask an administrator to run the SQL installer (node install_system.js --sql-only).');
        }
        App\Execute(
            "UPDATE {$this->table} SET status_id = {$statusId}, liquidated_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
              WHERE petty_cash_voucher_id = {$id}",
            'DB'
        );
        GlobalService::logStatusChange(self::STATUS_FOR, $id, self::STATUS_LIQUIDATED, $userId);

        return ['success' => true];
    }

    /**
     * Step 7 of the fund liquidation & replenishment flow: for one fund and a period (by the PCV's creation date), the totals the
     * custodian sees before choosing what to replenish — the fund's authorized amount, the PCVs still Issued (not yet liquidated),
     * and the liquidated ones, whose ACTUAL amounts paid are the expenses to be replenished. A PCV already claimed by a saved
     * replenishment (not cancelled) is left out — it cannot be replenished twice.
     */
    public function replenishmentSummary(int $fundId, string $from, string $to, ?array $pcvIds = null, int $exceptRepId = 0): array
    {
        try {
            $re = '/^\d{4}-\d{2}-\d{2}$/';
            if ($fundId <= 0 || !preg_match($re, $from) || !preg_match($re, $to)) {
                return $this->fail('Pick a fund and a valid period.');
            }
            if ($from > $to) {
                return $this->fail('The period start cannot be after its end.');
            }
            $fund = App\ExecuteRow("SELECT petty_cash_fund_id, pcf_number, authorized_amount FROM {$this->tableFund} WHERE petty_cash_fund_id = {$fundId} AND deleted_at IS NULL", 'DB');
            if (!$fund) {
                return $this->fail("Petty cash fund #{$fundId} not found.");
            }
            $f = $this->str($from) . '::date';
            $t = $this->str($to) . '::date';
            if ($pcvIds !== null) {
                $pcvIds = array_values(array_unique(array_filter(array_map('intval', $pcvIds), static fn ($i) => $i > 0)));
            }
            $issued = App\ExecuteRow(
                "SELECT COUNT(*) AS cnt, COALESCE(SUM(pcv.net_amount), 0) AS amount
                 FROM {$this->table} pcv JOIN {$this->tableStatus} st ON st.id = pcv.status_id
                 WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL AND st.status_code = 'ISSUED'
                   AND pcv.created_at::date BETWEEN {$f} AND {$t}",
                'DB'
            );
            // Step 8: every liquidated PCV of the period — the custodian picks which of them go into this replenishment.
            $pcvs = App\ExecuteRows(
                "SELECT pcv.petty_cash_voucher_id, pcv.pcv_number, pcv.created_at, pcv.particulars, pcv.net_amount,
                        lv.lv_number, lv.total_amount_paid, lv.excess_cash, lv.additional_reimbursement,
                        (SELECT rp.replenishment_no FROM {$this->tableRepItem} ri JOIN {$this->tableRep} rp ON rp.replenishment_id = ri.replenishment_id
                          WHERE ri.petty_cash_voucher_id = pcv.petty_cash_voucher_id AND rp.status <> 'CANCELLED' AND ri.status <> 'RETURNED' AND rp.replenishment_id <> {$exceptRepId} LIMIT 1) AS replenishment_no,
                        (SELECT ri.remarks FROM {$this->tableRepItem} ri JOIN {$this->tableRep} rp ON rp.replenishment_id = ri.replenishment_id
                          WHERE ri.petty_cash_voucher_id = pcv.petty_cash_voucher_id AND ri.status = 'RETURNED' ORDER BY ri.item_id DESC LIMIT 1) AS returned_remarks
                 FROM {$this->table} pcv
                 JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
                 WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL
                   AND pcv.created_at::date BETWEEN {$f} AND {$t}
                 ORDER BY pcv.created_at, pcv.petty_cash_voucher_id",
                'DB'
            ) ?: [];
            // A PCV already in a replenishment stays in the list, marked with that replenishment, but cannot be ticked again.
            if ($pcvIds === null) {
                $pcvIds = [];
                foreach ($pcvs as $r) {
                    if (empty($r['replenishment_no'])) {
                        $pcvIds[] = (int) $r['petty_cash_voucher_id'];
                    }
                }
            }
            $pcvList = [];
            $selCnt = 0;
            $selAmt = 0.0;
            foreach ($pcvs as $r) {
                $id = (int) $r['petty_cash_voucher_id'];
                $claimedBy = trim((string) ($r['replenishment_no'] ?? ''));
                $sel = $claimedBy === '' && in_array($id, $pcvIds, true);
                $paid = round((float) $r['total_amount_paid'], 2);
                if ($sel) {
                    $selCnt++;
                    $selAmt += $paid;
                }
                $names = array_filter(array_map(static fn ($p) => trim((string) ($p['expense_name'] ?? '')), $this->decodeJson($r['particulars'] ?? null)));
                $pcvList[] = ['petty_cash_voucher_id' => $id, 'pcv_number' => $r['pcv_number'], 'date' => substr((string) $r['created_at'], 0, 10),
                    'particulars' => implode('; ', $names), 'lv_number' => $r['lv_number'], 'amount_granted' => round((float) $r['net_amount'], 2),
                    'amount_paid' => $paid, 'excess_cash' => round((float) $r['excess_cash'], 2),
                    'additional_reimbursement' => round((float) $r['additional_reimbursement'], 2), 'selected' => $sel,
                    'replenishment_no' => $claimedBy !== '' ? $claimedBy : null,
                    'returned_remarks' => $claimedBy === '' && !empty($r['returned_remarks']) ? $r['returned_remarks'] : null];
            }
            $liquidated = ['cnt' => $selCnt, 'amount' => round($selAmt, 2)];

            return ['success' => true, 'data' => [
                'record' => $this->fundRecord($fundId, $from, $to, $pcvIds),
                'pcvs' => $pcvList,
                'pcf_number' => $fund['pcf_number'],
                'authorized_amount' => (float) $fund['authorized_amount'],
                'unliquidated_count' => (int) ($issued['cnt'] ?? 0),
                'unliquidated_amount' => (float) ($issued['amount'] ?? 0),
                'unreplenished_count' => (int) ($liquidated['cnt'] ?? 0),
                'unreplenished_amount' => (float) ($liquidated['amount'] ?? 0),
            ]];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::replenishmentSummary ' . $e->getMessage());

            return $this->fail('Failed to load the replenishment summary.');
        }
    }

    // ───────────────────────── Replenishment records (step 9) ─────────────────────────
    // Save / submit what the Replenish modal selected; the record claims its PCVs, carries the RFA raised for it, and is what the
    // replenishment DV is raised from. Tables: "01 - table/68". History: fims.status_change_log, status_for 'petty_cash_replenishment'.

    public const REP_STATUS_FOR = 'petty_cash_replenishment';

    private function nextReplenishmentNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.petty_cash_replenishments.replenishment_no'))", 'DB');

        $prefix = 'REP-' . date('Y') . '-';
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(replenishment_no FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(replenishment_no FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->tableRep} WHERE LEFT(replenishment_no, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    /** Replenishment records, newest first — one fund's (?petty_cash_fund_id) or all. Each with its PCV count and its RFA reference. */
    public function fetchReplenishments(?int $fundId = null, ?int $allocationId = null): array
    {
        try {
            $where = ($fundId ? 'r.petty_cash_fund_id = ' . (int) $fundId : 'TRUE') . ($allocationId ? ' AND r.allocation_id = ' . (int) $allocationId : '');
            $rows = App\ExecuteRows(
                "SELECT r.replenishment_id, r.replenishment_no, r.petty_cash_fund_id, r.period_from, r.period_to, r.total_amount, r.status,
                        r.allocation_id, r.created_at, pcf.pcf_number,
                        (SELECT MAX(l.changed_at) FROM fims.status_change_log l WHERE l.status_for = 'petty_cash_replenishment' AND l.record_id = r.replenishment_id::text AND l.status = 'RECEIVED') AS received_at,
                        (SELECT COUNT(*) FROM {$this->tableRepItem} i WHERE i.replenishment_id = r.replenishment_id AND i.status <> 'RETURNED') AS pcv_count,
                        (SELECT COUNT(*) FROM {$this->tableRepItem} i WHERE i.replenishment_id = r.replenishment_id AND i.status = 'RETURNED') AS returned_count,
                        " . self::FULL_NAME_SQL . " AS officer_name,
                        rfa.request_referrence_no AS rfa_reference_no, rst.name AS rfa_status_name,
                        (SELECT dv.dv_id FROM fims.disbursement_vouchers dv LEFT JOIN {$this->tableStatus} dvst ON dvst.id = dv.status_id
                          WHERE r.allocation_id IS NOT NULL AND r.allocation_id = ANY(dv.rfa_allocation_ids) AND COALESCE(dvst.name, '') <> 'CANCELLED'
                          ORDER BY dv.dv_id DESC LIMIT 1) AS dv_id,
                        (SELECT dv.dv_no FROM fims.disbursement_vouchers dv LEFT JOIN {$this->tableStatus} dvst ON dvst.id = dv.status_id
                          WHERE r.allocation_id IS NOT NULL AND r.allocation_id = ANY(dv.rfa_allocation_ids) AND COALESCE(dvst.name, '') <> 'CANCELLED'
                          ORDER BY dv.dv_id DESC LIMIT 1) AS dv_no,
                        (SELECT dvst.name FROM fims.disbursement_vouchers dv LEFT JOIN {$this->tableStatus} dvst ON dvst.id = dv.status_id
                          WHERE r.allocation_id IS NOT NULL AND r.allocation_id = ANY(dv.rfa_allocation_ids) AND COALESCE(dvst.name, '') <> 'CANCELLED'
                          ORDER BY dv.dv_id DESC LIMIT 1) AS dv_status_name
                 FROM {$this->tableRep} r
                 JOIN {$this->tableFund} pcf ON pcf.petty_cash_fund_id = r.petty_cash_fund_id
                 JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 LEFT JOIN fims.budget_allocation rfa ON rfa.allocation_id = r.allocation_id
                 LEFT JOIN {$this->tableStatus} rst ON rst.id = rfa.status_id
                 WHERE {$where}
                 ORDER BY r.replenishment_id DESC",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::fetchReplenishments ' . $e->getMessage());

            return $this->fail('Failed to load the replenishments.');
        }
    }

    /** One replenishment with its PCVs (pcv_ids, items[]) and the custodian / fund it belongs to — what the DV is prefilled from. */
    public function fetchReplenishment(int $id): array
    {
        try {
            $row = App\ExecuteRow(
                "SELECT r.*, pcf.pcf_number, pcf.authorized_amount, " . self::FULL_NAME_SQL . " AS officer_name
                 FROM {$this->tableRep} r
                 JOIN {$this->tableFund} pcf ON pcf.petty_cash_fund_id = r.petty_cash_fund_id
                 JOIN {$this->tableOfficer} ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 WHERE r.replenishment_id = {$id}",
                'DB'
            );
            if (!$row) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            // Every PCV of the record with what Accounting needs to review it: the PCV, its liquidation (granted vs actually paid, the documents) and the review so far.
            $items = App\ExecuteRows(
                "SELECT i.petty_cash_voucher_id, i.amount, i.status, i.chk_docs, i.chk_purpose, i.chk_no_claim, i.chk_no_dup, i.remarks,
                        pcv.pcv_number, pcv.particulars, pcv.entries, pcv.net_amount AS amount_granted, pcv.created_at AS pcv_date,
                        lv.lv_number, lv.total_amount_paid, lv.multiple_node_id AS lv_node_id
                 FROM {$this->tableRepItem} i
                 JOIN {$this->table} pcv ON pcv.petty_cash_voucher_id = i.petty_cash_voucher_id
                 LEFT JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
                 WHERE i.replenishment_id = {$id} ORDER BY i.item_id",
                'DB'
            ) ?: [];
            $files = new FileUploadServices();
            foreach ($items as &$it) {
                $names = array_filter(array_map(static fn ($p) => trim((string) ($p['expense_name'] ?? '')), $this->decodeJson($it['particulars'] ?? null)));
                $it['particulars'] = implode('; ', $names);
                // The PCV's accounting entries (Dr expenses / Cr …), with each account's code and title for display.
                $entries = $this->decodeJson($it['entries'] ?? null);
                foreach ($entries as &$en) {
                    $aid = (string) ($en['account_id'] ?? '');
                    $acc = $aid !== '' ? App\ExecuteRow('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE TRIM(account_id::text) = ' . $this->str($aid), 'DB') : null;
                    $en['account_code'] = $acc['account_code'] ?? null;
                    $en['account_title'] = $acc['account_title'] ?? null;
                    // The subsidiary-ledger code the entry was posted to (e.g. 5-02-15-010) with its title — the FULL code the budget / RFA use.
                    $sl = trim((string) ($en['sl_code'] ?? ''));
                    $en['sl_title'] = $sl !== '' ? (App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->str($sl) . ' LIMIT 1', 'DB') ?: null) : null;
                }
                unset($en);
                $it['entries'] = $entries;
                $it['file_attachments'] = $files->attachmentsFor($it['lv_node_id'] ?? null);
            }
            unset($it);
            $row['items'] = $items;
            // History — who did what and when (fims.status_change_log), oldest first.
            $row['history'] = App\ExecuteRows(
                "SELECT l.status, l.remarks, to_char(l.changed_at, 'YYYY-MM-DD HH24:MI') AS changed_at, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS actor_name
                 FROM fims.status_change_log l LEFT JOIN uac.users u ON u.user_id = l.changed_by
                 WHERE l.status_for = " . $this->str(self::REP_STATUS_FOR) . " AND l.record_id = '{$id}' ORDER BY l.changed_at ASC, l.status_change_log_id ASC",
                'DB'
            ) ?: [];
            $dv = $this->repDv($row['allocation_id'] ?? null);
            $row['dv_id'] = $dv['dv_id'] ?? null;
            $row['dv_no'] = $dv['dv_no'] ?? null;
            $row['dv_status'] = $dv['status'] ?? null;
            // What Accounting may do now: tick the checks / return a PCV / return or approve the record while FOR_ACCOUNTING, by Accounting staff.
            $row['review_block'] = $this->reviewBlock($row);
            $row['can_review'] = $row['review_block'] === null;
            $row['pcv_ids'] = array_values(array_map(static fn ($i) => (int) $i['petty_cash_voucher_id'], array_filter($items, static fn ($i) => $i['status'] !== 'RETURNED')));

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::fetchReplenishment ' . $e->getMessage());

            return $this->fail('Failed to load the replenishment.');
        }
    }

    /**
     * Save the replenishment the modal built (its "Create RFA" button): the fund, the period and the picked liquidated PCVs, as a FOR_RFA record
     * that claims them. Every PCV must belong to the fund, be liquidated, and not already be claimed by another
     * (non-cancelled) replenishment; the total is the sum of their actual amounts paid, worked out here — never taken from the client.
     */
    public function saveReplenishment(int $fundId, string $from, string $to, array $pcvIds, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $re = '/^\d{4}-\d{2}-\d{2}$/';
            if ($fundId <= 0 || !preg_match($re, $from) || !preg_match($re, $to) || $from > $to) {
                return $this->fail('Pick a fund and a valid period.');
            }
            $pcvIds = array_values(array_unique(array_filter(array_map('intval', $pcvIds), static fn ($i) => $i > 0)));
            if (!$pcvIds) {
                return $this->fail('Pick at least one liquidated PCV to replenish.');
            }
            $fund = App\ExecuteRow("SELECT petty_cash_fund_id, pcf_number FROM {$this->tableFund} WHERE petty_cash_fund_id = {$fundId} AND deleted_at IS NULL", 'DB');
            if (!$fund) {
                return $this->fail("Petty cash fund #{$fundId} not found.");
            }
            $list = implode(',', $pcvIds);
            $rows = App\ExecuteRows(
                "SELECT pcv.petty_cash_voucher_id, pcv.pcv_number, lv.total_amount_paid
                 FROM {$this->table} pcv
                 JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
                 WHERE pcv.petty_cash_voucher_id IN ({$list}) AND pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL",
                'DB'
            ) ?: [];
            if (count($rows) !== count($pcvIds)) {
                return $this->fail('Only liquidated PCVs of this fund can be replenished.');
            }
            $claimed = App\ExecuteRow(
                "SELECT pcv.pcv_number, rp.replenishment_no FROM {$this->tableRepItem} ri
                 JOIN {$this->tableRep} rp ON rp.replenishment_id = ri.replenishment_id AND rp.status <> 'CANCELLED' AND ri.status <> 'RETURNED'
                 JOIN {$this->table} pcv ON pcv.petty_cash_voucher_id = ri.petty_cash_voucher_id
                 WHERE ri.petty_cash_voucher_id IN ({$list}) LIMIT 1",
                'DB'
            );
            if ($claimed) {
                return $this->fail("{$claimed['pcv_number']} is already in replenishment {$claimed['replenishment_no']}.");
            }
            $total = 0.0;
            foreach ($rows as $r) {
                $total += round((float) $r['total_amount_paid'], 2);
            }
            $total = round($total, 2);
            if ($total <= 0) {
                return $this->fail('The selected PCVs have no amount to replenish.');
            }
            $status = 'DRAFT';

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            $no = $this->nextReplenishmentNumber();
            $head = App\ExecuteRow(
                "INSERT INTO {$this->tableRep} (replenishment_no, petty_cash_fund_id, period_from, period_to, total_amount, status)
                 VALUES (" . $this->str($no) . ", {$fundId}, " . $this->str($from) . '::date, ' . $this->str($to) . "::date, {$total}, " . $this->str($status) . ')
                 RETURNING replenishment_id',
                'DB'
            );
            if (!$head) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail('Failed to save the replenishment.');
            }
            $repId = (int) $head['replenishment_id'];
            foreach ($rows as $r) {
                App\Execute(
                    "INSERT INTO {$this->tableRepItem} (replenishment_id, petty_cash_voucher_id, amount)
                     VALUES ({$repId}, " . (int) $r['petty_cash_voucher_id'] . ', ' . round((float) $r['total_amount_paid'], 2) . ')',
                    'DB'
                );
            }
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            GlobalService::logStatusChange(self::REP_STATUS_FOR, $repId, $status, $userId);

            return ['success' => true, 'message' => "Replenishment {$no} created — submit it to Accounting next.",
                'replenishment_id' => $repId, 'replenishment_no' => $no, 'status' => $status];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashVoucherService::saveReplenishment ' . $e->getMessage());

            return $this->fail('Failed to save the replenishment.');
        }
    }

    /** Edit a DRAFT replenishment: its period and which PCVs it claims (its own PCVs stay available to it). Not after it was submitted to Accounting. */
    public function updateReplenishment(int $id, string $from, string $to, array $pcvIds, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $rep = App\ExecuteRow("SELECT replenishment_no, petty_cash_fund_id, status FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if ($rep['status'] !== 'DRAFT') {
                return $this->fail('Only a Draft replenishment can be edited (this one is ' . $rep['status'] . ').');
            }
            $fundId = (int) $rep['petty_cash_fund_id'];
            $re = '/^\d{4}-\d{2}-\d{2}$/';
            if (!preg_match($re, $from) || !preg_match($re, $to) || $from > $to) {
                return $this->fail('Pick a valid period.');
            }
            $pcvIds = array_values(array_unique(array_filter(array_map('intval', $pcvIds), static fn ($i) => $i > 0)));
            if (!$pcvIds) {
                return $this->fail('Pick at least one liquidated PCV to replenish.');
            }
            $list = implode(',', $pcvIds);
            $rows = App\ExecuteRows(
                "SELECT pcv.petty_cash_voucher_id, lv.total_amount_paid
                 FROM {$this->table} pcv
                 JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
                 WHERE pcv.petty_cash_voucher_id IN ({$list}) AND pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL",
                'DB'
            ) ?: [];
            if (count($rows) !== count($pcvIds)) {
                return $this->fail('Only liquidated PCVs of this fund can be replenished.');
            }
            $claimed = App\ExecuteRow(
                "SELECT pcv.pcv_number, rp.replenishment_no FROM {$this->tableRepItem} ri
                 JOIN {$this->tableRep} rp ON rp.replenishment_id = ri.replenishment_id AND rp.status <> 'CANCELLED' AND ri.status <> 'RETURNED' AND rp.replenishment_id <> {$id}
                 JOIN {$this->table} pcv ON pcv.petty_cash_voucher_id = ri.petty_cash_voucher_id
                 WHERE ri.petty_cash_voucher_id IN ({$list}) LIMIT 1",
                'DB'
            );
            if ($claimed) {
                return $this->fail("{$claimed['pcv_number']} is already in replenishment {$claimed['replenishment_no']}.");
            }
            $total = round(array_sum(array_map(static fn ($r) => round((float) $r['total_amount_paid'], 2), $rows)), 2);
            if ($total <= 0) {
                return $this->fail('The selected PCVs have no amount to replenish.');
            }
            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            App\Execute("DELETE FROM {$this->tableRepItem} WHERE replenishment_id = {$id}", 'DB');
            foreach ($rows as $r) {
                App\Execute(
                    "INSERT INTO {$this->tableRepItem} (replenishment_id, petty_cash_voucher_id, amount) VALUES ({$id}, " . (int) $r['petty_cash_voucher_id'] . ', ' . round((float) $r['total_amount_paid'], 2) . ')',
                    'DB'
                );
            }
            App\Execute("UPDATE {$this->tableRep} SET period_from = " . $this->str($from) . '::date, period_to = ' . $this->str($to) . "::date, total_amount = {$total} WHERE replenishment_id = {$id}", 'DB');
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'EDITED', $userId, count($rows) . ' PCV(s), ' . number_format($total, 2));

            return ['success' => true, 'message' => "Replenishment {$rep['replenishment_no']} updated.", 'replenishment_id' => $id];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashVoucherService::updateReplenishment ' . $e->getMessage());

            return $this->fail('Failed to update the replenishment.');
        }
    }

    /** DRAFT -> CANCELLED, while no RFA has been raised for it: its PCVs are free to be claimed again. */
    public function cancelReplenishment(int $id, ?int $userId = null): array
    {
        try {
            $row = App\ExecuteRow("SELECT replenishment_no, status, allocation_id FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$row) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if ($row['status'] !== 'DRAFT') {
                return $this->fail('This replenishment can no longer be cancelled (it is ' . $row['status'] . ').');
            }
            if (!empty($row['allocation_id'])) {
                return $this->fail('An RFA was already raised for this replenishment — it cannot be cancelled here.');
            }
            App\Execute("UPDATE {$this->tableRep} SET status = 'CANCELLED' WHERE replenishment_id = {$id}", 'DB');
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'CANCELLED', $userId);

            return ['success' => true, 'message' => "Replenishment {$row['replenishment_no']} cancelled."];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::cancelReplenishment ' . $e->getMessage());

            return $this->fail('Failed to cancel the replenishment.');
        }
    }

    /** The RFA / LAA Memo Request page calls this once the RFA raised for a replenishment saves: records its allocation_id here. */
    public function linkReplenishmentRfa(int $id, int $allocationId): array
    {
        try {
            $row = App\ExecuteRow("SELECT replenishment_no, status, allocation_id FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$row) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if ($row['status'] !== 'APPROVED') {
                return $this->fail('An RFA can only be raised for a replenishment Accounting approved (this one is ' . $row['status'] . ').');
            }
            if ($allocationId <= 0 || !App\ExecuteScalar("SELECT 1 FROM fims.budget_allocation WHERE allocation_id = {$allocationId}", 'DB')) {
                return $this->fail('That RFA was not found.');
            }
            App\Execute("UPDATE {$this->tableRep} SET allocation_id = {$allocationId} WHERE replenishment_id = {$id}", 'DB');

            return ['success' => true, 'message' => "RFA linked to replenishment {$row['replenishment_no']}."];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::linkReplenishmentRfa ' . $e->getMessage());

            return $this->fail('Failed to link the RFA.');
        }
    }

    // ───────────────────────── Accounting review of the replenishment (before the RFA) ─────────────────────────
    // The custodian SUBMITS the Draft to Accounting (DRAFT -> FOR_ACCOUNTING; it can no longer be cancelled). Accounting (RC 012 / super admin) reviews it in the
    // PCF record view: per PCV it ticks the four checks (saved as it ticks) or RETURNS the PCV for compliance, or RETURNS the whole record; then APPROVES
    // (all four checks ticked on every remaining PCV). Only an APPROVED replenishment can have its RFA raised.
    // status: DRAFT -> FOR_ACCOUNTING -> APPROVED | RETURNED (whole record; its PCVs are free again) ; item.status: PENDING -> APPROVED, or RETURNED.

    private function boolSql(mixed $v): string
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN) ? 'TRUE' : 'FALSE';
    }

    /** The replenishment's total, re-worked from the PCVs that are still in it (not returned). */
    private function refreshReplenishmentTotal(int $id): float
    {
        $total = round((float) App\ExecuteScalar("SELECT COALESCE(SUM(amount), 0) FROM {$this->tableRepItem} WHERE replenishment_id = {$id} AND status <> 'RETURNED'", 'DB'), 2);
        App\Execute("UPDATE {$this->tableRep} SET total_amount = {$total} WHERE replenishment_id = {$id}", 'DB');

        return $total;
    }

    /** The (not cancelled) Disbursement Voucher raised against a replenishment's RFA: [dv_id, dv_no, status] or null. */
    private function repDv(mixed $allocationId): ?array
    {
        $allocationId = (int) $allocationId;
        if ($allocationId <= 0) {
            return null;
        }
        $dv = App\ExecuteRow(
            "SELECT dv.dv_id, dv.dv_no, dvst.name AS status FROM fims.disbursement_vouchers dv LEFT JOIN {$this->tableStatus} dvst ON dvst.id = dv.status_id
              WHERE {$allocationId} = ANY(dv.rfa_allocation_ids) AND COALESCE(dvst.name, '') <> 'CANCELLED' ORDER BY dv.dv_id DESC LIMIT 1",
            'DB'
        );

        return $dv ?: null;
    }

    /** Why Accounting cannot review this replenishment right now (its status, who is asking) — null when it can. */
    private function reviewBlock(array $rep): ?string
    {
        if ($rep['status'] !== 'FOR_ACCOUNTING') {
            return 'This replenishment is ' . $rep['status'] . ' — it is not waiting for Accounting.';
        }
        if (!(new DisbursementVoucherService())->isAccountingUser()) {
            return 'Only Accounting Department staff can review a replenishment.';
        }

        return null;
    }

    /** Custodian: DRAFT -> FOR_ACCOUNTING. From here it can't be cancelled; Accounting reviews it. */
    public function submitReplenishmentToAccounting(int $id, ?int $userId = null): array
    {
        try {
            $rep = App\ExecuteRow("SELECT replenishment_no, status FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if ($rep['status'] !== 'DRAFT') {
                return $this->fail('Only a Draft replenishment can be submitted (this one is ' . $rep['status'] . ').');
            }
            App\Execute("UPDATE {$this->tableRep} SET status = 'FOR_ACCOUNTING' WHERE replenishment_id = {$id}", 'DB');
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'FOR_ACCOUNTING', $userId, 'Submitted to Accounting.');

            return ['success' => true, 'message' => "Replenishment {$rep['replenishment_no']} submitted to Accounting."];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::submitReplenishmentToAccounting ' . $e->getMessage());

            return $this->fail('Failed to submit the replenishment.');
        }
    }

    /** Accounting approves the review: every remaining PCV must have all four checks ticked. FOR_ACCOUNTING -> APPROVED; the RFA can be raised now. */
    public function approveReplenishment(int $id, ?int $userId = null): array
    {
        try {
            $rep = App\ExecuteRow("SELECT replenishment_no, status, total_amount FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if (($block = $this->reviewBlock($rep)) !== null) {
                return $this->fail($block);
            }
            $open = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM {$this->tableRepItem} WHERE replenishment_id = {$id} AND status <> 'RETURNED' AND NOT (chk_docs AND chk_purpose AND chk_no_claim AND chk_no_dup)",
                'DB'
            );
            if ($open > 0) {
                return $this->fail("Tick all four checks on every PCV first ({$open} PCV(s) not fully checked) — or return the PCV for compliance.");
            }
            App\Execute("UPDATE {$this->tableRepItem} SET status = 'APPROVED' WHERE replenishment_id = {$id} AND status = 'PENDING'", 'DB');
            App\Execute("UPDATE {$this->tableRep} SET status = 'APPROVED' WHERE replenishment_id = {$id}", 'DB');
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'APPROVED', $userId, 'Approved by Accounting.');

            return ['success' => true, 'message' => "Replenishment {$rep['replenishment_no']} approved — its RFA can be raised now.", 'total_amount' => (float) $rep['total_amount']];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::approveReplenishment ' . $e->getMessage());

            return $this->fail('Failed to approve the replenishment.');
        }
    }

    /** Accounting returns the WHOLE record (every PCV needs compliance): status RETURNED, its PCVs are free to be replenished again. Remarks required. */
    public function returnReplenishment(int $id, string $remarks, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $remarks = trim($remarks);
            if ($remarks === '') {
                return $this->fail('Say what the custodian must comply with.');
            }
            $rep = App\ExecuteRow("SELECT replenishment_no, status FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if (($block = $this->reviewBlock($rep)) !== null) {
                return $this->fail($block);
            }
            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            App\Execute("UPDATE {$this->tableRepItem} SET status = 'RETURNED', remarks = COALESCE(remarks, " . $this->str($remarks) . ") WHERE replenishment_id = {$id} AND status <> 'RETURNED'", 'DB');
            App\Execute("UPDATE {$this->tableRep} SET status = 'RETURNED' WHERE replenishment_id = {$id}", 'DB');
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'RETURNED', $userId, $remarks);

            return ['success' => true, 'message' => "Replenishment {$rep['replenishment_no']} returned to the custodian — its PCVs can be replenished again."];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashVoucherService::returnReplenishment ' . $e->getMessage());

            return $this->fail('Failed to return the replenishment.');
        }
    }

    /** One of the four checks ticked / unticked for a PCV — saved at once. $check = docs | purpose | no_claim | no_dup. */
    public function setReplenishmentCheck(int $id, int $pcvId, string $check, bool $value): array
    {
        try {
            $cols = ['docs' => 'chk_docs', 'purpose' => 'chk_purpose', 'no_claim' => 'chk_no_claim', 'no_dup' => 'chk_no_dup'];
            if (!isset($cols[$check])) {
                return $this->fail('Unknown check.');
            }
            $rep = App\ExecuteRow("SELECT status FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if (($block = $this->reviewBlock($rep)) !== null) {
                return $this->fail($block);
            }
            App\Execute(
                "UPDATE {$this->tableRepItem} SET {$cols[$check]} = " . ($value ? 'TRUE' : 'FALSE') . " WHERE replenishment_id = {$id} AND petty_cash_voucher_id = {$pcvId} AND status <> 'RETURNED'",
                'DB'
            );

            return ['success' => true];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::setReplenishmentCheck ' . $e->getMessage());

            return $this->fail('Failed to save the check.');
        }
    }

    /**
     * Step 13b — the custodian confirms the replenished money was received: the DV must be RELEASED (check / FTLA issued) and the record not
     * yet received (no 'RECEIVED' row in the log). This is what puts the replenished PCVs back into the fund (fundBalance()) and closes the cycle; who / when / remarks are in
     * fims.status_change_log ('RECEIVED').
     */
    public function confirmReplenishmentReceipt(int $id, string $remarks = '', ?int $userId = null): array
    {
        try {
            $rep = App\ExecuteRow("SELECT replenishment_no, status, allocation_id, total_amount FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if (App\ExecuteScalar("SELECT 1 FROM fims.status_change_log WHERE status_for = '" . self::REP_STATUS_FOR . "' AND record_id = '{$id}' AND status = 'RECEIVED' LIMIT 1", 'DB')) {
                return $this->fail('Receipt of this replenishment was already confirmed.');
            }
            if ($rep['status'] !== 'APPROVED') {
                return $this->fail('This replenishment is ' . $rep['status'] . ' — there is nothing to receive.');
            }
            $dv = $this->repDv($rep['allocation_id']);
            if (!$dv || $dv['status'] !== 'RELEASED') {
                return $this->fail('You can confirm receipt once the replenishment DV is Released (its check / FTLA issued).');
            }
            // The log row IS the confirmation (no column): written straight to fims.status_change_log — not logStatusChange(), which swallows a failed insert.
            App\Execute(
                'INSERT INTO fims.status_change_log (status_for, record_id, status, remarks, changed_by, changed_at) VALUES ('
                . $this->str(self::REP_STATUS_FOR) . ", '{$id}', 'RECEIVED', " . $this->sqlStrOrNull(trim($remarks)) . ', '
                . ($userId !== null && $userId > 0 ? $userId : 'NULL') . ', CURRENT_TIMESTAMP)',
                'DB'
            );

            return ['success' => true, 'message' => "Receipt of " . number_format((float) $rep['total_amount'], 2) . " confirmed — the fund balance is updated."];
        } catch (\Throwable $e) {
            App\LogError('PettyCashVoucherService::confirmReplenishmentReceipt ' . $e->getMessage());

            return $this->fail('Failed to confirm receipt.');
        }
    }

    /** Return one PCV for compliance. Body: remarks (required) + the four checks as ticked so far. The replenishment's amount drops by the PCV's. */
    public function returnReplenishmentItem(int $id, int $pcvId, string $remarks, array $checks, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $remarks = trim($remarks);
            if ($remarks === '') {
                return $this->fail('Say what the custodian must comply with.');
            }
            $rep = App\ExecuteRow("SELECT replenishment_no, status, total_amount FROM {$this->tableRep} WHERE replenishment_id = {$id}", 'DB');
            if (!$rep) {
                return $this->fail("Replenishment #{$id} not found.");
            }
            if (($block = $this->reviewBlock($rep)) !== null) {
                return $this->fail($block);
            }
            $item = App\ExecuteRow("SELECT i.item_id, i.status, i.amount, pcv.pcv_number FROM {$this->tableRepItem} i JOIN {$this->table} pcv ON pcv.petty_cash_voucher_id = i.petty_cash_voucher_id
                                    WHERE i.replenishment_id = {$id} AND i.petty_cash_voucher_id = {$pcvId}", 'DB');
            if (!$item) {
                return $this->fail('That PCV is not part of this replenishment.');
            }
            if ($item['status'] === 'RETURNED') {
                return $this->fail("{$item['pcv_number']} was already returned.");
            }
            $left = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tableRepItem} WHERE replenishment_id = {$id} AND status <> 'RETURNED' AND item_id <> " . (int) $item['item_id'], 'DB');
            if ($left === 0) {
                return $this->fail('That is the only PCV left — use "Return record" to send the whole replenishment back.');
            }

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;
            App\Execute(
                "UPDATE {$this->tableRepItem} SET status = 'RETURNED', remarks = " . $this->str($remarks) . ',
                        chk_docs = ' . $this->boolSql($checks['docs'] ?? false) . ', chk_purpose = ' . $this->boolSql($checks['purpose'] ?? false) . ',
                        chk_no_claim = ' . $this->boolSql($checks['no_claim'] ?? false) . ', chk_no_dup = ' . $this->boolSql($checks['no_dup'] ?? false)
                . " WHERE item_id = " . (int) $item['item_id'],
                'DB'
            );
            $total = $this->refreshReplenishmentTotal($id);
            App\Execute('COMMIT', 'DB');
            $inTransaction = false;
            GlobalService::logStatusChange(self::REP_STATUS_FOR, $id, 'ITEM_RETURNED', $userId, "{$item['pcv_number']}: {$remarks}");

            return ['success' => true, 'message' => "{$item['pcv_number']} returned for compliance — the replenishment is now " . number_format($total, 2) . '.', 'total_amount' => $total];
        } catch (\Throwable $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PettyCashVoucherService::returnReplenishmentItem ' . $e->getMessage());

            return $this->fail('Failed to return the PCV.');
        }
    }
}
