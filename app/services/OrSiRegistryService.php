<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * OR/SI Series Management — app/pages/or-si-registry-page.php, routes app/routes/or_si_registry.php.
 *
 * Ported from TREASURY's Invoice Inventory module (_assets/TREASURY/app/pages/invoiceinventory.php)
 * — "Series Management" tab only. That reference page's other tabs (Authority Wide, Per Officer,
 * Low Stock Alerts, Delivery Log) are a separate per-officer RAF/delivery-accountability feature,
 * not ported here — this is just the BIR-authorized numbering range (Authority to Print) itself:
 * a series_code's series_from–series_to range, its invoice_type (Official Receipt / Sales
 * Invoice — free text, not an enum, same as TREASURY), and its status.
 *
 * "Authority count" (how many numbers a range covers) is computed, not stored — series_to -
 * series_from + 1. "Auto-split" (saveSeriesBatch()) lets one big authorized range be registered
 * as several smaller series rows in one go (e.g. a 5,000-number authority split into 50-number
 * series), each with -01/-02/... appended to the base series_code — purely a Series Management
 * convenience (chunking how the range is recorded), unrelated to the delivery/officer feature
 * this chunking fed in TREASURY.
 */
class OrSiRegistryService
{
    private string $table = 'fims.or_si_series';

    private const STATUSES = ['ACTIVE', 'DEPLETED', 'CANCELLED'];

    // ── small SQL helpers (same shape as CheckProcessingService's) ──

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function ok($data = [])
    {
        return json_encode(['success' => true, 'data' => $data]);
    }

    private function err(string $message, int $httpCode = 400)
    {
        return json_encode(['success' => false, 'message' => $message, 'httpCode' => $httpCode]);
    }

    public function getSeriesList(array $params): string
    {
        $where = ['1=1'];
        $invoiceType = trim((string) ($params['invoice_type'] ?? ''));
        if ($invoiceType !== '') {
            $where[] = 'invoice_type = ' . $this->str($invoiceType);
        }
        $year = trim((string) ($params['year'] ?? ''));
        if (ctype_digit($year)) {
            $where[] = 'year_issued = ' . (int) $year;
        }
        $status = strtoupper(trim((string) ($params['status'] ?? '')));
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'status = ' . $this->str($status);
        }
        $whereSql = implode(' AND ', $where);

        $rows = App\ExecuteRowsAssociative(
            "SELECT * FROM {$this->table} WHERE {$whereSql} ORDER BY year_issued DESC, series_code",
            'DB'
        ) ?: [];
        foreach ($rows as &$row) {
            $row['series_from'] = (int) $row['series_from'];
            $row['series_to'] = (int) $row['series_to'];
            $row['low_stock_threshold'] = (int) $row['low_stock_threshold'];
            $row['authority_count'] = $row['series_to'] - $row['series_from'] + 1;
        }
        unset($row);

        return $this->ok($rows);
    }

    private function validate(array $data): ?string
    {
        if (trim((string) ($data['series_code'] ?? '')) === '') {
            return 'Series Code is required.';
        }
        if (trim((string) ($data['invoice_type'] ?? '')) === '') {
            return 'Invoice Type is required.';
        }
        if (!ctype_digit((string) ($data['year_issued'] ?? ''))) {
            return 'Year Issued is required.';
        }
        if (!ctype_digit((string) ($data['series_from'] ?? '')) || !ctype_digit((string) ($data['series_to'] ?? ''))) {
            return 'Series From and Series To must be whole numbers.';
        }
        if ((int) $data['series_to'] < (int) $data['series_from']) {
            return 'Series To must be greater than or equal to Series From.';
        }

        return null;
    }

    public function saveSeries(array $data, int $userId): string
    {
        if ($error = $this->validate($data)) {
            return $this->err($error);
        }
        $seriesId = (int) ($data['series_id'] ?? 0);
        $code = trim((string) $data['series_code']);
        $type = trim((string) $data['invoice_type']);
        $year = (int) $data['year_issued'];
        $from = (int) $data['series_from'];
        $to = (int) $data['series_to'];
        $threshold = ctype_digit((string) ($data['low_stock_threshold'] ?? '')) ? (int) $data['low_stock_threshold'] : 1200;
        $status = strtoupper(trim((string) ($data['status'] ?? 'ACTIVE')));
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'ACTIVE';
        }

        $dupe = App\ExecuteScalar(
            'SELECT series_id FROM ' . $this->table . ' WHERE series_code = ' . $this->str($code)
                . ($seriesId > 0 ? " AND series_id <> {$seriesId}" : ''),
            'DB'
        );
        if ($dupe) {
            return $this->err("Series Code \"{$code}\" is already in use.");
        }

        try {
            if ($seriesId > 0) {
                App\Execute(
                    "UPDATE {$this->table} SET
                        series_code = {$this->str($code)}, invoice_type = {$this->str($type)}, year_issued = {$year},
                        series_from = {$from}, series_to = {$to}, low_stock_threshold = {$threshold},
                        status = {$this->str($status)}, updated_by = {$userId}, updated_at = CURRENT_TIMESTAMP
                     WHERE series_id = {$seriesId}",
                    'DB'
                );

                return $this->ok(['series_id' => $seriesId]);
            }

            $row = App\ExecuteRow(
                "INSERT INTO {$this->table}
                    (series_code, invoice_type, year_issued, series_from, series_to, low_stock_threshold, status, created_by)
                 VALUES ({$this->str($code)}, {$this->str($type)}, {$year}, {$from}, {$to}, {$threshold}, {$this->str($status)}, {$userId})
                 RETURNING series_id",
                'DB'
            );

            return $this->ok(['series_id' => (int) $row['series_id']]);
        } catch (\Exception $e) {
            App\LogError('OrSiRegistryService::saveSeries ' . $e->getMessage());

            return $this->err('Failed to save the series.');
        }
    }

    /** Auto-split: registers several series rows (one base range chunked into N) in one request. */
    public function saveSeriesBatch(array $items, int $userId): string
    {
        if (!$items) {
            return $this->err('No series to save.');
        }
        foreach ($items as $item) {
            if ($error = $this->validate($item)) {
                return $this->err($error);
            }
        }

        try {
            $ids = [];
            foreach ($items as $item) {
                $result = json_decode($this->saveSeries($item, $userId), true);
                if (!($result['success'] ?? false)) {
                    return json_encode($result);
                }
                $ids[] = $result['data']['series_id'];
            }

            return $this->ok(['series_ids' => $ids, 'count' => count($ids)]);
        } catch (\Exception $e) {
            App\LogError('OrSiRegistryService::saveSeriesBatch ' . $e->getMessage());

            return $this->err('Failed to save the series batch.');
        }
    }

    // ── Issuance ───────────────────────────────────────────────────────────
    // Tags a number range of a registered series to an Invoice Custodian (an Accountable Officer) and
    // a Region. Splitting a big authorized range into smaller issued ranges happens HERE (split_size),
    // not in the registry. LIBIS reads these rows to tag Accountable Officers.

    private string $tableIssuance = 'fims.or_si_issuances';

    public function getIssuances(array $params): string
    {
        $where = ['1=1'];
        $seriesId = (int) ($params['series_id'] ?? 0);
        if ($seriesId > 0) {
            $where[] = "i.series_id = {$seriesId}";
        }
        $rcId = trim((string) ($params['rc_id'] ?? ''));
        if ($rcId !== '') {
            $where[] = 'i.rc_id = ' . $this->str($rcId);
        }
        $officerId = (int) ($params['custodian_officer_id'] ?? 0);
        if ($officerId > 0) {
            $where[] = "i.custodian_officer_id = {$officerId}";
        }
        $status = strtoupper(trim((string) ($params['status'] ?? '')));
        if (in_array($status, ['ACTIVE', 'CANCELLED'], true)) {
            $where[] = 'i.status = ' . $this->str($status);
        }
        $search = trim((string) ($params['search'] ?? ''));
        if ($search !== '') {
            $like = $this->str('%' . $search . '%');
            $where[] = "(s.series_code ILIKE {$like} OR TRIM(CONCAT(ao.first_name, ' ', ao.last_name)) ILIKE {$like} OR rc.rc_name ILIKE {$like})";
        }
        $rows = App\ExecuteRowsAssociative(
            "SELECT i.issuance_id, i.series_id, s.series_code, s.invoice_type, s.year_issued, i.issue_from, i.issue_to,
                    (i.issue_to - i.issue_from + 1) AS quantity,
                    i.custodian_officer_id,
                    NULLIF(TRIM(CONCAT(ao.first_name, ' ', ao.middle_name, ' ', ao.last_name, ' ', ao.suffix)), '') AS custodian_name,
                    i.rc_id, rc.rc_code, rc.rc_name, i.issued_date, i.remarks, i.status
             FROM {$this->tableIssuance} i
             JOIN {$this->table} s ON s.series_id = i.series_id
             LEFT JOIN fims.accountable_officers ao ON ao.accountable_officer_id = i.custodian_officer_id
             LEFT JOIN fims.responsibility_code rc ON rc.rc_id = i.rc_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY s.series_code, i.issue_from",
            'DB'
        ) ?: [];
        foreach ($rows as &$r) {
            $r['issue_from'] = (int) $r['issue_from'];
            $r['issue_to'] = (int) $r['issue_to'];
            $r['quantity'] = (int) $r['quantity'];
        }
        unset($r);

        return $this->ok($rows);
    }

    /** Per series: how many numbers are issued (ACTIVE issuances), how many remain, and the first free number. */
    public function getSeriesAvailability(array $params): string
    {
        $series = App\ExecuteRowsAssociative("SELECT series_id, series_code, invoice_type, year_issued, series_from, series_to FROM {$this->table} WHERE status = 'ACTIVE' ORDER BY year_issued DESC, series_code", 'DB') ?: [];
        $issued = App\ExecuteRowsAssociative("SELECT series_id, issue_from, issue_to FROM {$this->tableIssuance} WHERE status = 'ACTIVE' ORDER BY series_id, issue_from", 'DB') ?: [];
        $by = [];
        foreach ($issued as $i) {
            $by[(int) $i['series_id']][] = [(int) $i['issue_from'], (int) $i['issue_to']];
        }
        foreach ($series as &$s) {
            $from = (int) $s['series_from'];
            $to = (int) $s['series_to'];
            $used = 0;
            $next = $from;
            foreach ($by[(int) $s['series_id']] ?? [] as [$a, $b]) {
                $used += $b - $a + 1;
                if ($a <= $next && $b >= $next) {
                    $next = $b + 1;
                }
            }
            $s['series_from'] = $from;
            $s['series_to'] = $to;
            $s['issued_count'] = $used;
            $s['available_count'] = ($to - $from + 1) - $used;
            $s['next_free'] = $next <= $to ? $next : null;
        }
        unset($s);

        return $this->ok($series);
    }

    /** Tags issue_from–issue_to of a series to a custodian + region; split_size > 0 cuts the range into
     *  consecutive issued ranges of that many numbers (each its own row), all to the same custodian/region. */
    public function saveIssuance(array $data, int $userId): string
    {
        $seriesId = (int) ($data['series_id'] ?? 0);
        $from = (string) ($data['issue_from'] ?? '');
        $to = (string) ($data['issue_to'] ?? '');
        $officerId = (int) ($data['custodian_officer_id'] ?? 0);
        $rcId = trim((string) ($data['rc_id'] ?? ''));
        $split = (int) ($data['split_size'] ?? 0);
        $date = trim((string) ($data['issued_date'] ?? ''));
        if ($seriesId <= 0 || !ctype_digit($from) || !ctype_digit($to)) {
            return $this->err('Select a series and enter the range (From / To) to issue.');
        }
        $from = (int) $from;
        $to = (int) $to;
        if ($to < $from) {
            return $this->err('Issue To must be greater than or equal to Issue From.');
        }
        if ($officerId <= 0 || !App\ExecuteRow("SELECT accountable_officer_id FROM fims.accountable_officers WHERE accountable_officer_id = {$officerId}", 'DB')) {
            return $this->err('Select the Invoice Custodian.');
        }
        if ($rcId === '' || !App\ExecuteRow('SELECT rc_id FROM fims.responsibility_code WHERE rc_id = ' . $this->str($rcId), 'DB')) {
            return $this->err('Select the Region.');
        }
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return $this->err('Issued Date is not a valid date.');
        }
        $series = App\ExecuteRow("SELECT series_from, series_to, status, series_code FROM {$this->table} WHERE series_id = {$seriesId}", 'DB');
        if (!$series) {
            return $this->err('Series not found.', 404);
        }
        if ($series['status'] !== 'ACTIVE') {
            return $this->err('Series ' . $series['series_code'] . ' is ' . $series['status'] . ' — only an Active series can be issued from.');
        }
        if ($from < (int) $series['series_from'] || $to > (int) $series['series_to']) {
            return $this->err('The range must fall within the series (' . $series['series_from'] . '–' . $series['series_to'] . ').');
        }
        $clash = App\ExecuteRow(
            "SELECT issue_from, issue_to FROM {$this->tableIssuance}
             WHERE series_id = {$seriesId} AND status = 'ACTIVE' AND issue_from <= {$to} AND issue_to >= {$from} LIMIT 1",
            'DB'
        );
        if ($clash) {
            return $this->err('Part of that range is already issued (' . $clash['issue_from'] . '–' . $clash['issue_to'] . ').');
        }

        $chunks = [];
        if ($split > 0 && $split < ($to - $from + 1)) {
            for ($a = $from; $a <= $to; $a += $split) {
                $chunks[] = [$a, min($a + $split - 1, $to)];
            }
        } else {
            $chunks[] = [$from, $to];
        }

        App\Execute('BEGIN', 'DB');
        try {
            foreach ($chunks as [$a, $b]) {
                App\Execute(
                    "INSERT INTO {$this->tableIssuance} (series_id, issue_from, issue_to, custodian_officer_id, rc_id, issued_date, remarks, created_by)
                     VALUES ({$seriesId}, {$a}, {$b}, {$officerId}, " . $this->str($rcId) . ', '
                        . ($date !== '' ? $this->str($date) : 'CURRENT_DATE') . ', '
                        . (trim((string) ($data['remarks'] ?? '')) !== '' ? $this->str($data['remarks']) : 'NULL') . ", {$userId})",
                    'DB'
                );
            }
            App\Execute('COMMIT', 'DB');
        } catch (\Exception $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('OrSiRegistryService::saveIssuance ' . $e->getMessage());

            return $this->err('Failed to save the issuance.');
        }

        return json_encode(['success' => true, 'message' => count($chunks) === 1 ? 'Issuance saved.' : count($chunks) . ' issuances saved.', 'data' => ['count' => count($chunks)]]);
    }

    public function cancelIssuance(int $id, int $userId): string
    {
        $row = App\ExecuteRow("SELECT status FROM {$this->tableIssuance} WHERE issuance_id = {$id}", 'DB');
        if (!$row) {
            return $this->err('Issuance not found.', 404);
        }
        if ($row['status'] === 'CANCELLED') {
            return $this->err('This issuance is already cancelled.');
        }
        App\Execute("UPDATE {$this->tableIssuance} SET status = 'CANCELLED', cancelled_by = {$userId}, cancelled_at = CURRENT_TIMESTAMP WHERE issuance_id = {$id}", 'DB');

        return json_encode(['success' => true, 'message' => 'Issuance cancelled — its numbers are available again.']);
    }
}
