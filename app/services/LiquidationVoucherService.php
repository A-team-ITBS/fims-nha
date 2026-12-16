<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Liquidation Voucher (LV) — fims.liquidations_voucher + fims.liquidation_line_items. GLOBAL: not tied to Petty Cash. A row says
 * "this source document was liquidated" (source_type + source_id); its line items record, per expense line, the ACTUAL amount paid
 * and the document presented (OR / SI, number, date).
 *
 *   Amount Granted - Actual Amount Paid = Excess Cash for Return   (when positive)
 *                                       = Additional Reimbursement Requested   (when negative)
 *
 * Sources: 'PCV' (a Petty Cash Voucher — Issued -> Liquidated) is wired up. 'DV' is allowed by the table but has no source adapter yet:
 * add a branch to sourceFor() / sources() and to the post-save step in create().
 */
class LiquidationVoucherService
{
    private string $table = 'fims.liquidations_voucher';
    private string $tableItem = 'fims.liquidation_line_items';

    private const FULL_NAME_SQL = "trim(both ', ' from
        concat_ws(', ', nullif(trim(ao.last_name), ''),
            trim(concat_ws(' ', nullif(trim(ao.first_name), ''), nullif(trim(ao.middle_name), ''), nullif(trim(ao.suffix), ''))))
    )";

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    private function strOrNull(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? 'NULL' : $this->str($s);
    }

    private function dateOrNull(mixed $v): string
    {
        $s = trim((string) ($v ?? ''));

        return $s === '' ? 'NULL' : $this->str($s) . '::date';
    }

    private function num(mixed $v): ?float
    {
        $s = str_replace(',', '', (string) ($v ?? ''));

        return is_numeric($s) ? round((float) $s, 2) : null;
    }

    /** SELECT list + joins that resolve a liquidation's source into display columns (source_no, payee_name, fund_no). */
    private function listSql(): string
    {
        return "SELECT lv.*,
                    CASE lv.source_type WHEN 'PCV' THEN pcv.pcv_number END AS source_no,
                    CASE lv.source_type WHEN 'PCV' THEN " . self::FULL_NAME_SQL . " END AS payee_name,
                    CASE lv.source_type WHEN 'PCV' THEN pcf.pcf_number END AS fund_no
                FROM {$this->table} lv
                LEFT JOIN fims.petty_cash_vouchers pcv ON lv.source_type = 'PCV' AND pcv.petty_cash_voucher_id = lv.source_id
                LEFT JOIN fims.petty_cash_funds pcf ON pcf.petty_cash_fund_id = pcv.petty_cash_fund_id
                LEFT JOIN fims.accountable_officers ao ON ao.accountable_officer_id = pcf.accountable_officer_id";
    }

    public function fetchAll(int $page = 1, int $limit = 15, array $filters = []): array
    {
        try {
            $where = ['1=1'];
            $type = strtoupper(trim((string) ($filters['source_type'] ?? '')));
            if (in_array($type, ['PCV', 'DV'], true)) {
                $where[] = 'lv.source_type = ' . $this->str($type);
            }
            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $q = $this->str('%' . $search . '%');
                $where[] = "(lv.lv_number ILIKE {$q} OR pcv.pcv_number ILIKE {$q} OR " . self::FULL_NAME_SQL . " ILIKE {$q})";
            }
            $whereSql = implode(' AND ', $where);
            $total = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM {$this->table} lv
                 LEFT JOIN fims.petty_cash_vouchers pcv ON lv.source_type = 'PCV' AND pcv.petty_cash_voucher_id = lv.source_id
                 LEFT JOIN fims.petty_cash_funds pcf ON pcf.petty_cash_fund_id = pcv.petty_cash_fund_id
                 LEFT JOIN fims.accountable_officers ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 WHERE {$whereSql}",
                'DB'
            );
            $limit = $limit > 0 ? min($limit, 200) : 15;
            $page = max(1, $page);
            $rows = App\ExecuteRows($this->listSql() . " WHERE {$whereSql} ORDER BY lv.liquidation_voucher_id DESC LIMIT {$limit} OFFSET " . (($page - 1) * $limit), 'DB') ?: [];

            return [
                'success' => true,
                'data' => $rows,
                'pagination' => ['current_page' => $page, 'per_page' => $limit, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $limit))],
            ];
        } catch (\Throwable $e) {
            App\LogError('LiquidationVoucherService::fetchAll ' . $e->getMessage());

            return $this->fail('Failed to load the liquidation vouchers.');
        }
    }

    public function fetchById(int|string $id): array
    {
        return $this->readWhere('lv.liquidation_voucher_id = ' . (int) $id, "Liquidation voucher #" . (int) $id . ' not found.');
    }

    public function fetchBySource(string $type, int|string $sourceId): array
    {
        return $this->readWhere('lv.source_type = ' . $this->str(strtoupper($type)) . ' AND lv.source_id = ' . (int) $sourceId, 'This document has not been liquidated.');
    }

    private function readWhere(string $where, string $notFound): array
    {
        try {
            $row = App\ExecuteRow($this->listSql() . " WHERE {$where}", 'DB');
            if (!$row) {
                return $this->fail($notFound);
            }
            $row['file_attachments'] = (new FileUploadServices())->attachmentsFor($row['multiple_node_id'] ?? null);
            $row['lines'] = App\ExecuteRows(
                "SELECT line_no, expense_name, account_code, account_title, amount_granted AS granted, actual_amount AS actual, doc_type, doc_no, doc_date
                 FROM {$this->tableItem} WHERE liquidation_voucher_id = " . (int) $row['liquidation_voucher_id'] . ' ORDER BY line_no',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            App\LogError('LiquidationVoucherService::readWhere ' . $e->getMessage());

            return $this->fail('Failed to load the liquidation voucher.');
        }
    }

    /** Documents of this type that can still be liquidated, with the lines the form needs. */
    public function sources(string $type): array
    {
        try {
            if (strtoupper($type) !== 'PCV') {
                return $this->fail('Only Petty Cash Vouchers can be liquidated here for now.');
            }
            $rows = App\ExecuteRows(
                "SELECT pcv.petty_cash_voucher_id AS source_id, pcv.pcv_number AS source_no, pcv.particulars, pcv.entries, pcv.net_amount AS amount_granted,
                        pcf.pcf_number AS fund_no, " . self::FULL_NAME_SQL . " AS payee_name
                 FROM fims.petty_cash_vouchers pcv
                 JOIN fims.petty_cash_funds pcf ON pcf.petty_cash_fund_id = pcv.petty_cash_fund_id
                 JOIN fims.accountable_officers ao ON ao.accountable_officer_id = pcf.accountable_officer_id
                 JOIN fims.settings_status st ON st.id = pcv.status_id
                 WHERE pcv.deleted_at IS NULL AND st.status_code = 'ISSUED'
                   AND NOT EXISTS (SELECT 1 FROM {$this->table} lv WHERE lv.source_type = 'PCV' AND lv.source_id = pcv.petty_cash_voucher_id)
                 ORDER BY pcv.petty_cash_voucher_id DESC",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $p = $r['particulars'] ?? [];
                $r['particulars'] = is_string($p) ? (json_decode($p, true) ?: []) : (is_array($p) ? $p : []);
                $e = $r['entries'] ?? [];
                $entries = is_string($e) ? (json_decode($e, true) ?: []) : (is_array($e) ? $e : []);
                unset($r['entries']);
                $r['particulars'] = $this->withAccounts($r['particulars'], $entries);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('LiquidationVoucherService::sources ' . $e->getMessage());

            return $this->fail('Failed to load the documents to liquidate.');
        }
    }

    /**
     * Put each expense line's account (code + title) on it, taken from the PCV's accounting entries: a line's debit entry carries the
     * expense name as its description. Matched by name first (each debit used once), then by order among the remaining debit entries.
     */
    private function withAccounts(array $particulars, array $entries): array
    {
        $debits = array_values(array_filter($entries, static fn ($e) => (float) ($e['debit'] ?? 0) > 0 && !empty($e['account_id'])));
        $used = [];
        $pick = static function (array $p, int $i) use ($debits, &$used) {
            $name = strtolower(trim((string) ($p['expense_name'] ?? '')));
            foreach ($debits as $k => $d) {
                if (!isset($used[$k]) && $name !== '' && strtolower(trim((string) ($d['description'] ?? ''))) === $name) {
                    $used[$k] = true;

                    return $d;
                }
            }
            foreach ($debits as $k => $d) {
                if (!isset($used[$k])) {
                    $used[$k] = true;

                    return $d;
                }
            }

            return null;
        };
        foreach ($particulars as $i => &$p) {
            $d = $pick($p, $i);
            $p['account_code'] = null;
            $p['account_title'] = null;
            if ($d) {
                $acct = App\ExecuteRow('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE TRIM(account_id) = ' . $this->str(trim((string) $d['account_id'])), 'DB');
                $p['account_code'] = $acct['account_code'] ?? null;
                $p['account_title'] = $acct['account_title'] ?? null;
            }
        }
        unset($p);

        return $particulars;
    }

    private function nextLvNumber(): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.liquidations_voucher.lv_number'))", 'DB');
        $prefix = 'LV-' . date('Y') . '-';
        $len = strlen($prefix);
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(lv_number FROM " . ($len + 1) . ") ~ '^[0-9]{1,6}$'
                                      THEN CAST(SUBSTRING(lv_number FROM " . ($len + 1) . ") AS INTEGER) END), 0)
             FROM {$this->table} WHERE LEFT(lv_number, {$len}) = " . $this->str($prefix),
            'DB'
        );

        return $prefix . str_pad((string) ($last + 1), 4, '0', STR_PAD_LEFT);
    }

    public function create(array $body, ?int $userId = null): array
    {
        try {
            $type = strtoupper(trim((string) ($body['source_type'] ?? '')));
            $sourceId = (int) ($body['source_id'] ?? 0);
            if ($type !== 'PCV') {
                return $this->fail('Only Petty Cash Vouchers can be liquidated here for now.');
            }
            if ($sourceId <= 0) {
                return $this->fail('Pick the document to liquidate.');
            }

            // PCV: must be Issued and not already liquidated; Amount Granted is its own net, never the client's number.
            $pcv = App\ExecuteRow(
                "SELECT pcv.net_amount, st.status_code FROM fims.petty_cash_vouchers pcv
                 LEFT JOIN fims.settings_status st ON st.id = pcv.status_id
                 WHERE pcv.petty_cash_voucher_id = {$sourceId} AND pcv.deleted_at IS NULL",
                'DB'
            );
            if (!$pcv) {
                return $this->fail("Petty cash voucher #{$sourceId} not found.");
            }
            if (strtoupper((string) $pcv['status_code']) !== 'ISSUED') {
                return $this->fail('Only an Issued petty cash voucher can be liquidated.');
            }
            if (App\ExecuteScalar("SELECT 1 FROM {$this->table} WHERE source_type = 'PCV' AND source_id = {$sourceId}", 'DB')) {
                return $this->fail('This petty cash voucher has already been liquidated.');
            }
            $granted = round((float) $pcv['net_amount'], 2);

            $lines = [];
            $paid = 0.0;
            foreach ((array) ($body['lines'] ?? []) as $l) {
                $actual = $this->num($l['actual'] ?? null) ?? 0.0;
                $docType = strtoupper(trim((string) ($l['doc_type'] ?? 'OR'))) === 'SI' ? 'SI' : 'OR';
                $docNo = trim((string) ($l['doc_no'] ?? ''));
                $docDate = trim((string) ($l['doc_date'] ?? ''));
                if ($actual < 0) {
                    return $this->fail('Actual amounts cannot be negative.');
                }
                if ($actual > 0 && ($docNo === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $docDate))) {
                    return $this->fail("Every expense line with an actual amount needs its {$docType} number and document date.");
                }
                $paid += $actual;
                $lines[] = ['expense_name' => trim((string) ($l['expense_name'] ?? '')), 'account_code' => trim((string) ($l['account_code'] ?? '')), 'account_title' => trim((string) ($l['account_title'] ?? '')), 'granted' => $this->num($l['granted'] ?? null) ?? 0.0,
                    'actual' => $actual, 'doc_type' => $docType, 'doc_no' => $docNo, 'doc_date' => $docDate];
            }
            $paid = round($paid, 2);
            if ($paid <= 0) {
                return $this->fail('Enter the actual amount paid for at least one expense line.');
            }
            $excess = round(max(0, $granted - $paid), 2);
            $additional = round(max(0, $paid - $granted), 2);

            $returned = $excess > 0 ? $this->num($body['amount_returned'] ?? null) : null;
            if ($returned !== null && $returned > $excess + 0.001) {
                return $this->fail('The amount returned cannot be more than the excess cash.');
            }
            $returnDate = $returned ? trim((string) ($body['returned_date'] ?? '')) : '';
            if ($returned && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate)) {
                return $this->fail('Enter the date the excess cash was returned.');
            }
            $received = $returned && !empty($body['return_received']);

            // Supporting documents: the upload batch the form registered (POST /upload/multi-upload), if any.
            $node = trim((string) ($body['multiple_node_id'] ?? ''));
            if ($node !== '' && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $node)) {
                return $this->fail('The supporting documents batch is not valid.');
            }

            $lvNo = $this->nextLvNumber();
            App\Execute(
                "INSERT INTO {$this->table}
                    (lv_number, source_type, source_id, amount_granted, total_amount_paid, excess_cash, additional_reimbursement,
                     amount_returned, returned_date, return_received, multiple_node_id, liquidated_by_name, liquidated_by_position, created_by)
                 VALUES (" . $this->str($lvNo) . ", 'PCV', {$sourceId}, {$granted}, {$paid}, {$excess}, {$additional}, "
                . ($returned !== null ? $returned : 'NULL') . ', ' . $this->dateOrNull($returnDate) . ', ' . ($received ? 'TRUE' : 'FALSE') . ', '
                . ($node !== '' ? $this->str($node) . '::uuid' : 'NULL') . ', '
                . $this->strOrNull($body['liquidated_by_name'] ?? null) . ', ' . $this->strOrNull($body['liquidated_by_position'] ?? null) . ', '
                . ($userId !== null ? $userId : 'NULL') . ')',
                'DB'
            );
            $lvId = (int) App\ExecuteScalar("SELECT liquidation_voucher_id FROM {$this->table} WHERE lv_number = " . $this->str($lvNo), 'DB');
            foreach ($lines as $i => $l) {
                App\Execute(
                    "INSERT INTO {$this->tableItem} (liquidation_voucher_id, line_no, expense_name, account_code, account_title, amount_granted, actual_amount, doc_type, doc_no, doc_date)
                     VALUES ({$lvId}, " . ($i + 1) . ', ' . $this->strOrNull($l['expense_name']) . ', ' . $this->strOrNull($l['account_code']) . ', ' . $this->strOrNull($l['account_title']) . ', ' . $l['granted'] . ', ' . $l['actual'] . ', '
                    . $this->str($l['doc_type']) . ', ' . $this->strOrNull($l['doc_no']) . ', ' . $this->dateOrNull($l['doc_date']) . ')',
                    'DB'
                );
            }

            $marked = (new PettyCashVoucherService())->markLiquidated($sourceId, $userId);
            if (!($marked['success'] ?? false)) {
                return $marked;
            }

            return ['success' => true, 'message' => "Liquidation voucher {$lvNo} recorded.", 'data' => ['liquidation_voucher_id' => $lvId, 'lv_number' => $lvNo],
                'excess_cash' => $excess, 'additional_reimbursement' => $additional];
        } catch (\Throwable $e) {
            App\LogError('LiquidationVoucherService::create ' . $e->getMessage());

            return $this->fail('Failed to save the liquidation voucher.');
        }
    }
}
