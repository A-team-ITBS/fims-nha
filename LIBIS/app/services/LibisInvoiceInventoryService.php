<?php
// LIBIS/app/services/LibisInvoiceInventoryService.php
namespace PHPMaker2024\FIMS\Libis;

use DateTimeImmutable;
use PDO;
use PDOException;
use Throwable;

/**
 * ===========================================================================
 * LIBIS Invoice Inventory service
 * ===========================================================================
 *
 * Backs the four invoice-inventory endpoints LIBIS's Treasury module uses:
 *
 *   POST /LIBIS/api/v1/invoice-inventory/register     registerSeries()    (FR-TR-001 — API 2)
 *   POST /LIBIS/api/v1/invoice-inventory/deliver      recordDelivery()    (FR-TR-001 — API 3)
 *   GET  /LIBIS/api/v1/invoice-inventory/list         listSeries()        (FR-TR-002 — API 4)
 *   POST /LIBIS/api/v1/invoice-inventory/tag-status   tagSeriesStatus()   (FR-TR-002 — API 5)
 *
 * Data: the series are the SAME records the Treasury "OR/SI Series Management" page keeps (fims.or_si_series,
 * OrSiRegistryService) — a series LIBIS registers shows on that page and one the page created can be listed,
 * delivered and tagged here. Deliveries are fims.or_si_deliveries (alongside it); the officer is a
 * fims.accountable_officers row.
 *
 * Rules (where this differs from the earlier module — see system_docs/libis/README.md):
 *   - overlap (409) is checked within the same invoice_type: an OR range and a Sales Invoice range are different books
 *   - series_code is unique (409) — the series table has a unique constraint on it
 *   - a CANCELLED series (a status the FIMS page can set) takes no delivery and cannot be re-tagged (409)
 *   - an officer must be ACTIVE (409), a delivery's serials must lie inside the series, dates / types are validated (400)
 *   - delivery_type RETURN takes booklets back from the officer: it counts negatively in the officer's stock
 *   - `officer_id` of /list filters the series (those delivered to that officer) as well as the per-officer breakdown
 *   - booklets_used is always 0: FIMS has no issuance ledger for the booklets yet
 *
 * SRS: FR-TR-001, FR-TR-002, SRS 3.1.2.4.
 * ===========================================================================
 */
final class LibisInvoiceInventoryService
{
    private const DELIVERY_TYPES = ['INITIAL', 'REPLENISHMENT', 'TRANSFER', 'RETURN'];
    private const LIST_STATUSES  = ['ACTIVE', 'DEPLETED', 'CANCELLED'];
    private const TAG_STATUSES   = ['ACTIVE', 'DEPLETED'];
    private const UNAVAILABLE    = 'FIMS service is currently unavailable. Please try again later.';

    public function __construct(private PDO $pdo)
    {
    }

    // =======================================================================
    // API 2 — register a series
    // =======================================================================

    /**
     * @param array $input  { series_code, invoice_type, year_issued, series_from, series_to, low_stock_threshold? }
     * @param int|null $registeredBy  user_id of the signed-in account (from the token)
     */
    public function registerSeries(array $input, ?int $registeredBy = null): array
    {
        $code = $this->text($input['series_code'] ?? null);
        $type = $this->text($input['invoice_type'] ?? null);
        if ($code === '') {
            return $this->fail(400, "Field 'series_code' is required.");
        }
        if ($type === '') {
            return $this->fail(400, "Field 'invoice_type' is required.");
        }
        if (mb_strlen($code) > 50) {
            return $this->fail(400, 'series_code must be 50 characters or fewer.');
        }
        if (mb_strlen($type) > 50) {
            return $this->fail(400, 'invoice_type must be 50 characters or fewer.');
        }

        $year = $this->posInt($input['year_issued'] ?? null);
        if (!isset($input['year_issued']) || $input['year_issued'] === '') {
            return $this->fail(400, "Field 'year_issued' is required.");
        }
        if ($year === null || $year < 1900 || $year > 2100) {
            return $this->fail(400, 'year_issued must be a four-digit year.');
        }

        foreach (['series_from', 'series_to'] as $f) {
            if (!isset($input[$f]) || $input[$f] === '') {
                return $this->fail(400, "Field '{$f}' is required.");
            }
        }
        $from = $this->posInt($input['series_from']);
        $to   = $this->posInt($input['series_to']);
        if ($from === null || $to === null) {
            return $this->fail(400, 'series_from and series_to must be positive whole numbers.');
        }
        if ($to < $from) {
            return $this->fail(400, 'series_to must be greater than or equal to series_from.');
        }

        $threshold = 1200;
        if (isset($input['low_stock_threshold']) && $input['low_stock_threshold'] !== '') {
            $threshold = $this->posInt($input['low_stock_threshold'], true);
            if ($threshold === null || $threshold > 2000000000) {
                return $this->fail(400, 'low_stock_threshold must be a whole number, 0 or more.');
            }
        }

        try {
            $this->pdo->beginTransaction();
            // Registrations are serialised, so two requests cannot both pass the overlap check with overlapping ranges.
            $this->pdo->query("SELECT pg_advisory_xact_lock(hashtext('libis_or_si_series_register'))");

            $overlap = $this->pdo->prepare(
                'SELECT series_id, series_from, series_to
                   FROM fims.or_si_series
                  WHERE LOWER(TRIM(invoice_type)) = LOWER(:type) AND series_from <= :hi AND series_to >= :lo
                  ORDER BY series_id LIMIT 1'
            );
            $overlap->execute([':type' => $type, ':lo' => $from, ':hi' => $to]);
            if ($conflict = $overlap->fetch()) {
                $this->pdo->rollBack();

                return $this->fail(409, sprintf(
                    'Receipt range %d-%d overlaps an existing registered series (Series #%d, range %d-%d).',
                    $from, $to, (int) $conflict['series_id'], (int) $conflict['series_from'], (int) $conflict['series_to']
                ));
            }

            $stmt = $this->pdo->prepare(
                "INSERT INTO fims.or_si_series
                     (series_code, invoice_type, year_issued, series_from, series_to, low_stock_threshold, status, created_by, updated_by)
                 VALUES (:code, :type, :year, :from, :to, :threshold, 'ACTIVE', :user, :user)
                 RETURNING series_id, series_code, invoice_type, year_issued, series_from, series_to, low_stock_threshold, status"
            );
            $stmt->execute([
                ':code' => $code, ':type' => $type, ':year' => $year, ':from' => $from, ':to' => $to,
                ':threshold' => $threshold, ':user' => $registeredBy,
            ]);
            $row = $stmt->fetch();
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->rollBack();
            if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'uq_or_si_series_code')) {
                return $this->fail(409, "Series code '{$code}' is already registered.");
            }
            error_log('[libis-series-register] ' . $e->getMessage());

            return $this->fail(503, self::UNAVAILABLE);
        } catch (Throwable $e) {
            $this->rollBack();
            error_log('[libis-series-register] ' . $e->getMessage());

            return $this->fail(503, self::UNAVAILABLE);
        }

        return $this->ok([
            'series_id'           => (int) $row['series_id'],
            'series_code'         => $row['series_code'],
            'invoice_type'        => $row['invoice_type'],
            'year_issued'         => (int) $row['year_issued'],
            'series_from'         => (int) $row['series_from'],
            'series_to'           => (int) $row['series_to'],
            'low_stock_threshold' => (int) $row['low_stock_threshold'],
            'status'              => $row['status'],
        ], 'Invoice series registered successfully.');
    }

    // =======================================================================
    // API 3 — record a booklet delivery
    // =======================================================================

    /**
     * @param array $input  { series_id, officer_id, delivery_date, booklets_delivered, series_from?, series_to?,
     *                        delivery_type?, raf_reference?, remarks? }
     * @param int|null $recordedBy  user_id of the signed-in account
     */
    public function recordDelivery(array $input, ?int $recordedBy = null): array
    {
        foreach (['series_id', 'officer_id', 'delivery_date', 'booklets_delivered'] as $f) {
            if (!isset($input[$f]) || $input[$f] === '' || $input[$f] === []) {
                return $this->fail(400, "Field '{$f}' is required.");
            }
        }
        $seriesId = $this->posInt($input['series_id']);
        $officer  = $this->posInt($input['officer_id']);
        if ($seriesId === null || $officer === null) {
            return $this->fail(400, 'series_id and officer_id must be positive whole numbers.');
        }
        $booklets = $this->posInt($input['booklets_delivered']);
        if ($booklets === null || $booklets > 2000000000) {
            return $this->fail(400, 'booklets_delivered must be a positive whole number.');
        }
        $date = $this->date($input['delivery_date']);
        if ($date === null) {
            return $this->fail(400, 'delivery_date must be a valid date (YYYY-MM-DD).');
        }

        $type = strtoupper($this->text($input['delivery_type'] ?? null));
        if ($type === '') {
            $type = 'INITIAL';
        }
        if (!in_array($type, self::DELIVERY_TYPES, true)) {
            return $this->fail(400, 'Invalid delivery_type. Allowed values: ' . implode(', ', self::DELIVERY_TYPES) . '.');
        }

        $from = $to = null;
        if (isset($input['series_from']) && $input['series_from'] !== '') {
            $from = $this->posInt($input['series_from']);
            if ($from === null) {
                return $this->fail(400, 'series_from must be a positive whole number.');
            }
        }
        if (isset($input['series_to']) && $input['series_to'] !== '') {
            $to = $this->posInt($input['series_to']);
            if ($to === null) {
                return $this->fail(400, 'series_to must be a positive whole number.');
            }
        }
        if ($from !== null && $to !== null && $to < $from) {
            return $this->fail(400, 'series_to must be greater than or equal to series_from.');
        }

        $raf     = $this->text($input['raf_reference'] ?? null);
        $remarks = $this->text($input['remarks'] ?? null);
        if (mb_strlen($raf) > 100) {
            return $this->fail(400, 'raf_reference must be 100 characters or fewer.');
        }
        if (mb_strlen($remarks) > 2000) {
            return $this->fail(400, 'remarks must be 2000 characters or fewer.');
        }

        try {
            $s = $this->pdo->prepare('SELECT series_id, series_from, series_to, status FROM fims.or_si_series WHERE series_id = :id');
            $s->execute([':id' => $seriesId]);
            $series = $s->fetch();
            if (!$series) {
                return $this->fail(404, 'Invoice series not found.');
            }
            if ($series['status'] === 'CANCELLED') {
                return $this->fail(409, 'The invoice series is cancelled; no delivery can be recorded against it.');
            }

            $o = $this->pdo->prepare('SELECT accountable_officer_id, status FROM fims.accountable_officers WHERE accountable_officer_id = :id');
            $o->execute([':id' => $officer]);
            $officerRow = $o->fetch();
            if (!$officerRow) {
                return $this->fail(404, 'Accountable officer not found.');
            }
            if (strtoupper((string) $officerRow['status']) !== 'ACTIVE') {
                return $this->fail(409, 'The accountable officer is not active.');
            }

            foreach (['series_from' => $from, 'series_to' => $to] as $f => $v) {
                if ($v !== null && ($v < (int) $series['series_from'] || $v > (int) $series['series_to'])) {
                    return $this->fail(400, sprintf('%s must be inside the series range (%d-%d).', $f, (int) $series['series_from'], (int) $series['series_to']));
                }
            }

            // delivery_no = DEL-YYYYMMDD-<delivery_id, 4+ digits>: taken from the sequence in the same statement, so it never repeats.
            $stmt = $this->pdo->prepare(
                "WITH n AS (SELECT nextval(pg_get_serial_sequence('fims.or_si_deliveries', 'delivery_id')) AS id)
                 INSERT INTO fims.or_si_deliveries
                     (delivery_id, delivery_no, delivery_date, series_id, officer_id, booklets_delivered,
                      series_from, series_to, delivery_type, raf_reference, remarks, status, created_by)
                 SELECT n.id, 'DEL-' || to_char(CURRENT_DATE, 'YYYYMMDD') || '-' || lpad(n.id::text, 4, '0'),
                        CAST(:date AS date), CAST(:series AS integer), CAST(:officer AS integer), CAST(:booklets AS integer),
                        CAST(:from AS bigint), CAST(:to AS bigint), CAST(:type AS varchar), CAST(:raf AS varchar),
                        CAST(:remarks AS text), 'DELIVERED', CAST(:user AS integer)
                   FROM n
                 RETURNING delivery_id, delivery_no, series_id, officer_id, to_char(delivery_date, 'YYYY-MM-DD') AS delivery_date,
                           booklets_delivered, series_from, series_to, delivery_type, raf_reference, status"
            );
            $stmt->bindValue(':date', $date);
            $stmt->bindValue(':series', $seriesId, PDO::PARAM_INT);
            $stmt->bindValue(':officer', $officer, PDO::PARAM_INT);
            $stmt->bindValue(':booklets', $booklets, PDO::PARAM_INT);
            $stmt->bindValue(':from', $from, $from === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':to', $to, $to === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':type', $type);
            $stmt->bindValue(':raf', $raf === '' ? null : $raf, $raf === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':remarks', $remarks === '' ? null : $remarks, $remarks === '' ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $stmt->bindValue(':user', $recordedBy, $recordedBy === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch();
        } catch (Throwable $e) {
            error_log('[libis-delivery-record] ' . $e->getMessage());

            return $this->fail(503, self::UNAVAILABLE);
        }

        return $this->ok([
            'delivery_id'        => (int) $row['delivery_id'],
            'delivery_no'        => $row['delivery_no'],
            'series_id'          => (int) $row['series_id'],
            'officer_id'         => (int) $row['officer_id'],
            'delivery_date'      => $row['delivery_date'],
            'booklets_delivered' => (int) $row['booklets_delivered'],
            'series_from'        => (int) $row['series_from'],   // 0 when not given
            'series_to'          => (int) $row['series_to'],     // 0 when not given
            'delivery_type'      => $row['delivery_type'],
            'raf_reference'      => $row['raf_reference'],
            'status'             => $row['status'],
        ], 'Delivery recorded.');
    }

    // =======================================================================
    // API 4 — list the series with their stock
    // =======================================================================

    /**
     * @param array $input  { invoice_type, year_issued, status, officer_id, search, page, per_page }
     * @return array envelope { status, success, data: { total, page, per_page, series[] }, message? }
     */
    public function listSeries(array $input): array
    {
        $invoiceType = $this->text($input['invoice_type'] ?? null);
        $status      = strtoupper($this->text($input['status'] ?? null));
        $search      = $this->text($input['search'] ?? null);
        $page        = max(1, (int) ($input['page'] ?? 1));
        $perPage     = max(1, min((int) ($input['per_page'] ?? 10), 100));
        $offset      = ($page - 1) * $perPage;

        $year = null;
        if (isset($input['year_issued']) && $input['year_issued'] !== '') {
            $year = $this->posInt($input['year_issued']);
            if ($year === null) {
                return $this->fail(400, 'Invalid year_issued value.');
            }
        }
        $officerId = null;
        if (isset($input['officer_id']) && $input['officer_id'] !== '') {
            $officerId = $this->posInt($input['officer_id']);
            if ($officerId === null) {
                return $this->fail(400, 'Invalid officer_id value.');
            }
        }
        if ($status !== '' && !in_array($status, self::LIST_STATUSES, true)) {
            return $this->fail(400, 'Invalid status value. Allowed values: ' . implode(', ', self::LIST_STATUSES) . '.');
        }

        $where  = ['1 = 1'];
        $params = [];
        if ($invoiceType !== '') {
            $where[] = 'LOWER(TRIM(s.invoice_type)) = LOWER(:invoice_type)';
            $params[':invoice_type'] = $invoiceType;
        }
        if ($year !== null) {
            $where[] = 's.year_issued = :year';
            $params[':year'] = $year;
        }
        if ($status !== '') {
            $where[] = 's.status = :status';
            $params[':status'] = $status;
        }
        if ($search !== '') {
            $where[] = 's.series_code ILIKE :search';
            $params[':search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        if ($officerId !== null) {
            $where[] = "EXISTS (SELECT 1 FROM fims.or_si_deliveries x
                                 WHERE x.series_id = s.series_id AND x.officer_id = :officer AND x.status = 'DELIVERED')";
            $params[':officer'] = $officerId;
        }
        $whereSql = implode(' AND ', $where);

        try {
            $count = $this->pdo->prepare("SELECT COUNT(*) FROM fims.or_si_series s WHERE {$whereSql}");
            $count->execute($params);
            $total = (int) $count->fetchColumn();
            if ($total === 0) {
                return $this->fail(404, 'No invoice series records found.');
            }

            $stmt = $this->pdo->prepare(
                "SELECT s.series_id, s.series_code, s.invoice_type, s.year_issued, s.series_from, s.series_to,
                        s.low_stock_threshold, s.status,
                        COALESCE(d.total_delivered, 0) AS total_delivered, COALESCE(d.officer_count, 0) AS officer_count
                   FROM fims.or_si_series s
                   LEFT JOIN (
                        SELECT series_id,
                               SUM(CASE WHEN delivery_type = 'RETURN' THEN -booklets_delivered ELSE booklets_delivered END) AS total_delivered,
                               COUNT(DISTINCT officer_id) AS officer_count
                          FROM fims.or_si_deliveries WHERE status = 'DELIVERED' GROUP BY series_id
                   ) d ON d.series_id = s.series_id
                  WHERE {$whereSql}
                  ORDER BY s.year_issued DESC, s.invoice_type, s.series_code
                  LIMIT :limit OFFSET :offset"
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $seriesRows = $stmt->fetchAll();

            $dist = [];
            if ($seriesRows) {
                $ids          = array_map(static fn ($r) => (int) $r['series_id'], $seriesRows);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $sql          = "SELECT d.series_id, d.officer_id,
                                        TRIM(CONCAT_WS(' ', ao.first_name, ao.middle_name, ao.last_name, ao.suffix)) AS officer_name,
                                        rc.rc_name AS region,
                                        SUM(CASE WHEN d.delivery_type = 'RETURN' THEN -d.booklets_delivered ELSE d.booklets_delivered END) AS booklets_received,
                                        s.low_stock_threshold
                                   FROM fims.or_si_deliveries d
                                   JOIN fims.or_si_series s ON s.series_id = d.series_id
                                   JOIN fims.accountable_officers ao ON ao.accountable_officer_id = d.officer_id
                                   LEFT JOIN fims.responsibility_code rc ON rc.rc_id = ao.rc_id
                                  WHERE d.status = 'DELIVERED' AND d.series_id IN ({$placeholders})"
                              . ($officerId !== null ? ' AND d.officer_id = ?' : '')
                              . ' GROUP BY d.series_id, d.officer_id, ao.first_name, ao.middle_name, ao.last_name, ao.suffix, rc.rc_name, s.low_stock_threshold
                                  ORDER BY d.series_id, officer_name';
                $distStmt = $this->pdo->prepare($sql);
                $distStmt->execute($officerId !== null ? array_merge($ids, [$officerId]) : $ids);
                foreach ($distStmt->fetchAll() as $dr) {
                    $received = (int) $dr['booklets_received'];
                    $used     = 0;   // FIMS has no issuance ledger for the booklets yet
                    $balance  = $received - $used;
                    $dist[(int) $dr['series_id']][] = [
                        'officer_id'        => (int) $dr['officer_id'],
                        'officer_name'      => $dr['officer_name'],
                        'officer_code'      => null,                  // accountable officers carry no code in FIMS
                        'region'            => $dr['region'],
                        'booklets_received' => $received,
                        'booklets_used'     => $used,
                        'booklets_balance'  => $balance,
                        'is_low_stock'      => $balance <= (int) $dr['low_stock_threshold'],
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[libis-series-list] ' . $e->getMessage());

            return $this->fail(503, self::UNAVAILABLE);
        }

        $series = [];
        foreach ($seriesRows as $r) {
            $sid      = (int) $r['series_id'];
            $series[] = [
                'series_id'           => $sid,
                'series_code'         => $r['series_code'],
                'invoice_type'        => $r['invoice_type'],
                'year_issued'         => (int) $r['year_issued'],
                'series_from'         => (int) $r['series_from'],
                'series_to'           => (int) $r['series_to'],
                'status'              => $r['status'],
                'low_stock_threshold' => (int) $r['low_stock_threshold'],
                'total_delivered'     => (int) $r['total_delivered'],
                'officer_count'       => (int) $r['officer_count'],
                'distribution'        => $dist[$sid] ?? [],
            ];
        }

        return $this->ok(['total' => $total, 'page' => $page, 'per_page' => $perPage, 'series' => $series]);
    }

    // =======================================================================
    // API 5 — tag a series ACTIVE / DEPLETED
    // =======================================================================

    /**
     * @param array $input  { series_id, status }  status = ACTIVE | DEPLETED
     * @param int|null $changedBy  user_id of the signed-in account
     */
    public function tagSeriesStatus(array $input, ?int $changedBy = null): array
    {
        if (!isset($input['series_id']) || $input['series_id'] === '') {
            return $this->fail(400, 'series_id is required.');
        }
        $seriesId = $this->posInt($input['series_id']);
        if ($seriesId === null) {
            return $this->fail(400, 'series_id must be a positive whole number.');
        }
        $newStatus = strtoupper($this->text($input['status'] ?? null));
        if ($newStatus === '') {
            return $this->fail(400, 'status is required.');
        }
        if (!in_array($newStatus, self::TAG_STATUSES, true)) {
            return $this->fail(400, 'Invalid status. Allowed values: ACTIVE, DEPLETED.');
        }
        if ($changedBy === null) {
            return $this->fail(401, 'Invalid authorization.');
        }

        try {
            $this->pdo->beginTransaction();
            $lock = $this->pdo->prepare(
                'SELECT series_id, series_code, series_from, series_to, status FROM fims.or_si_series WHERE series_id = :id FOR UPDATE'
            );
            $lock->execute([':id' => $seriesId]);
            $series = $lock->fetch();
            if (!$series) {
                $this->pdo->rollBack();

                return $this->fail(404, 'Invoice series not found.');
            }
            if ($series['status'] === 'CANCELLED') {
                $this->pdo->rollBack();

                return $this->fail(409, 'A cancelled invoice series cannot be re-tagged.');
            }
            $previous = $series['status'];
            $this->pdo->prepare(
                'UPDATE fims.or_si_series SET status = :status, updated_by = :user, updated_at = CURRENT_TIMESTAMP WHERE series_id = :id'
            )->execute([':status' => $newStatus, ':user' => $changedBy, ':id' => $seriesId]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            error_log('[libis-series-tag] ' . $e->getMessage());

            return $this->fail(503, self::UNAVAILABLE);
        }

        return $this->ok([
            'series_id'       => $seriesId,
            'series_code'     => $series['series_code'],
            'series_from'     => (int) $series['series_from'],
            'series_to'       => (int) $series['series_to'],
            'previous_status' => $previous,
            'new_status'      => $newStatus,
            'changed_at'      => (new DateTimeImmutable())->format('Y-m-d\TH:i:s'),
        ], 'Invoice series status updated successfully.');
    }

    // =======================================================================
    // Helpers
    // =======================================================================

    /** A trimmed string from a scalar (JSON numbers allowed); '' for null / arrays / booleans. */
    private function text(mixed $v): string
    {
        return (is_string($v) || is_int($v) || is_float($v)) ? trim((string) $v) : '';
    }

    /** A positive whole number (or 0 when $allowZero) from an int or a digits-only string; null for anything else. */
    private function posInt(mixed $v, bool $allowZero = false): ?int
    {
        if (is_string($v)) {
            $v = trim($v);
            if ($v === '' || !ctype_digit($v) || strlen($v) > 18) {
                return null;
            }
            $v = (int) $v;
        }
        if (!is_int($v)) {
            return null;
        }

        return ($v > 0 || ($allowZero && $v === 0)) ? $v : null;
    }

    /** 'Y-m-d' when the value is exactly a real calendar date, else null. */
    private function date(mixed $v): ?string
    {
        $s = $this->text($v);
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $s);

        return ($d && $d->format('Y-m-d') === $s) ? $s : null;
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function ok(mixed $data, ?string $message = null): array
    {
        $payload = ['status' => 200, 'success' => true, 'data' => $data];
        if ($message !== null) {
            $payload['message'] = $message;
        }

        return $payload;
    }

    private function fail(int $status, string $message): array
    {
        return ['status' => $status, 'success' => false, 'data' => null, 'message' => $message];
    }
}
