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
                AND status_id <> " . ($this->statusIdByCode(self::STATUS_CANCELLED) ?? 0) . $except,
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
                return $this->fail(strtoupper((string) $fund['status_code']) === 'ACTIVE'
                    ? 'The custodian has not acknowledged receiving this fund yet — use "Acknowledge Fund" first.'
                    : 'That petty cash fund is not Acknowledged — vouchers can only be recorded against an acknowledged fund.');
            }

            $particulars = is_array($body['particulars'] ?? null) ? $body['particulars'] : [];
            $vatType = (string) ($body['vat_type'] ?? (!empty($body['vat_inclusive']) ? 'inclusive' : 'none'));
            $vatRate = (float) ($body['vat_rate'] ?? 0);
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
     * and the liquidated ones, whose ACTUAL amounts paid are the expenses to be replenished. Nothing records a replenishment yet, so
     * every liquidated PCV counts as unreplenished.
     */
    public function replenishmentSummary(int $fundId, string $from, string $to, ?array $pcvIds = null): array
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
                        lv.lv_number, lv.total_amount_paid, lv.excess_cash, lv.additional_reimbursement
                 FROM {$this->table} pcv
                 JOIN fims.liquidations_voucher lv ON lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id
                 WHERE pcv.petty_cash_fund_id = {$fundId} AND pcv.deleted_at IS NULL
                   AND pcv.created_at::date BETWEEN {$f} AND {$t}
                 ORDER BY pcv.created_at, pcv.petty_cash_voucher_id",
                'DB'
            ) ?: [];
            $pcvList = [];
            $selCnt = 0;
            $selAmt = 0.0;
            foreach ($pcvs as $r) {
                $id = (int) $r['petty_cash_voucher_id'];
                $sel = $pcvIds === null || in_array($id, $pcvIds, true);
                $paid = round((float) $r['total_amount_paid'], 2);
                if ($sel) {
                    $selCnt++;
                    $selAmt += $paid;
                }
                $names = array_filter(array_map(static fn ($p) => trim((string) ($p['expense_name'] ?? '')), $this->decodeJson($r['particulars'] ?? null)));
                $pcvList[] = ['petty_cash_voucher_id' => $id, 'pcv_number' => $r['pcv_number'], 'date' => substr((string) $r['created_at'], 0, 10),
                    'particulars' => implode('; ', $names), 'lv_number' => $r['lv_number'], 'amount_granted' => round((float) $r['net_amount'], 2),
                    'amount_paid' => $paid, 'excess_cash' => round((float) $r['excess_cash'], 2),
                    'additional_reimbursement' => round((float) $r['additional_reimbursement'], 2), 'selected' => $sel];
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
}
