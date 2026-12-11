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
}
