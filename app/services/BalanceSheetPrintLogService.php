<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Balance Sheet Print Log — the audit trail behind the Balance Sheet Print History page.
 *
 * WHY: the Balance Sheet is derived from posted JEVs, so its figures can change after a copy has
 * been printed (a later voucher is edited / posted). To let an auditor tell whether a printed copy
 * still matches the books, every explicit Print / Download of the Balance Sheet is recorded here
 * together with a full snapshot of the exact figures that were on screen, plus a sha256 checksum of
 * those figures. Checking later = re-pull the live figures for the same filters, build the same
 * snapshot, and compare its checksum (and row values) against the stored one.
 *
 * Table: fims.report_print_log (_assets/sql/01 - fims/01 - table/67 - fims_report_print_log.sql).
 * Routes: app/routes/balance_sheet_print_log.php.
 *
 * The checksum covers ONLY the figures (columns + rows), not the title block or who/when printed, so
 * two prints of the same numbers match and a changed number is what trips it.
 */
class BalanceSheetPrintLogService
{
    private string $table = 'fims.report_print_log';

    private function q($v): string
    {
        return App\QuotedValue((string) $v, App\DataType::STRING, 'DB');
    }

    /** A literal for a nullable value: NULL when empty, otherwise a quoted string / plain int. */
    private function lit($v, bool $int = false): string
    {
        if ($v === null || $v === '') {
            return 'NULL';
        }
        return $int ? (string) (int) $v : $this->q($v);
    }

    /* ── Checksum ──────────────────────────────────────────────── */

    /**
     * The figures of a snapshot as one canonical string, so the SAME numbers always hash the same
     * whether they are being stored now or re-checked later. Amounts are rounded to 2 dp; a text
     * value (the Condensed "Notes" column) is kept verbatim; a blank is "".
     */
    private function canonical(array $snapshot): string
    {
        $columns = array_map(static fn ($c) => (string) $c, is_array($snapshot['columns'] ?? null) ? $snapshot['columns'] : []);
        $rows = [];
        foreach (is_array($snapshot['rows'] ?? null) ? $snapshot['rows'] : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $values = [];
            foreach (is_array($r['values'] ?? null) ? array_values($r['values']) : [] as $v) {
                if ($v === null || $v === '') {
                    $values[] = '';
                } elseif (is_string($v)) {
                    $values[] = trim($v);
                } else {
                    $values[] = number_format((float) $v, 2, '.', '');
                }
            }
            $rows[] = ['kind' => (string) ($r['kind'] ?? ''), 'title' => trim((string) ($r['title'] ?? '')), 'values' => $values];
        }

        return json_encode(['columns' => $columns, 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function checksum(array $snapshot): string
    {
        return hash('sha256', $this->canonical($snapshot));
    }

    /** The logged-in user's display name, for the printed_by_name column. */
    private function userName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        $row = App\ExecuteRow(
            "SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), ''), username) AS name
             FROM uac.users WHERE user_id = " . (int) $userId,
            'DB'
        );

        return (string) ($row['name'] ?? '');
    }

    /* ── Record (one print / download) ─────────────────────────── */

    /**
     * Save one print. $p is the browser payload:
     *   { report_type, report_title, fiscal_year, book_id, view_mode, period_from, period_to,
     *     format ('pdf'|'xlsx'), action ('print'|'download'),
     *     snapshot: { title_lines, columns, rows:[{kind,title,values}] } }
     * Returns { success, data: { print_log_id, checksum, printed_at } }.
     */
    public function record(array $p, int $userId, ?string $ip): array
    {
        try {
            $snapshot = is_array($p['snapshot'] ?? null) ? $p['snapshot'] : [];
            if (empty($snapshot['rows']) || !is_array($snapshot['rows'])) {
                return ['success' => false, 'message' => 'Nothing to record — the report has no rows.', 'httpCode' => 400];
            }

            // The snapshot is the single source of truth for the stored filters AND the figures.
            $snapshot['report_type'] = $p['report_type'] ?? 'BS';
            $snapshot['fiscal_year'] = isset($p['fiscal_year']) && $p['fiscal_year'] !== '' ? (int) $p['fiscal_year'] : null;
            $snapshot['book_id']     = isset($p['book_id']) && $p['book_id'] !== '' ? (int) $p['book_id'] : null;
            $snapshot['view_mode']   = $p['view_mode'] ?? null;
            $snapshot['period_from'] = $p['period_from'] ?? null;
            $snapshot['period_to']   = $p['period_to'] ?? null;

            $checksum = $this->checksum($snapshot);
            $format = in_array($p['format'] ?? '', ['pdf', 'xlsx'], true) ? $p['format'] : 'pdf';
            $action = in_array($p['action'] ?? '', ['print', 'download'], true) ? $p['action'] : 'print';
            $json   = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $sql = "INSERT INTO {$this->table}
                (report_type, report_title, fiscal_year, book_id, view_mode, period_from, period_to,
                 format, action, checksum, snapshot, printed_by, printed_by_name, ip_address)
                VALUES (" .
                $this->q($snapshot['report_type']) . ", " .
                $this->lit($p['report_title'] ?? null) . ", " .
                $this->lit($snapshot['fiscal_year'], true) . ", " .
                $this->lit($snapshot['book_id'], true) . ", " .
                $this->lit($snapshot['view_mode']) . ", " .
                $this->lit($snapshot['period_from']) . ", " .
                $this->lit($snapshot['period_to']) . ", " .
                $this->q($format) . ", " .
                $this->q($action) . ", " .
                $this->q($checksum) . ", " .
                $this->q($json) . "::jsonb, " .
                $this->lit($userId, true) . ", " .
                $this->lit($this->userName($userId)) . ", " .
                $this->lit($ip) . ")
                RETURNING print_log_id, printed_at";

            $row = App\ExecuteRow($sql, 'DB');

            return ['success' => true, 'data' => [
                'print_log_id' => (int) ($row['print_log_id'] ?? 0),
                'checksum'     => $checksum,
                'printed_at'   => $row['printed_at'] ?? null,
            ]];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ── List (the history grid) ───────────────────────────────── */

    /**
     * Rows for the Print History grid, newest first. $filters: report_type, fiscal_year, search
     * (matches the user's name), limit, page. The heavy snapshot is NOT returned here.
     */
    public function fetchAll(array $filters = []): array
    {
        try {
            $where = ["report_type = " . $this->q($filters['report_type'] ?? 'BS')];
            if (!empty($filters['fiscal_year']) && ctype_digit((string) $filters['fiscal_year'])) {
                $where[] = "fiscal_year = " . (int) $filters['fiscal_year'];
            }
            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $where[] = "printed_by_name ILIKE " . $this->q('%' . $search . '%');
            }
            $whereSql = 'WHERE ' . implode(' AND ', $where);

            $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
            $page  = max(1, (int) ($filters['page'] ?? 1));
            $offset = ($page - 1) * $limit;

            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} {$whereSql}", 'DB');

            $rows = App\ExecuteRows(
                "SELECT print_log_id, report_type, report_title, fiscal_year, book_id, view_mode,
                        period_from, period_to, format, action, checksum,
                        printed_by, printed_by_name, ip_address, printed_at
                 FROM {$this->table} {$whereSql}
                 ORDER BY printed_at DESC
                 LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ── One log (with the full stored snapshot) ───────────────── */

    public function get(int $id): array
    {
        try {
            $row = App\ExecuteRow("SELECT * FROM {$this->table} WHERE print_log_id = " . (int) $id, 'DB');
            if (!$row) {
                return ['success' => false, 'message' => 'Print log not found.', 'httpCode' => 404];
            }
            $row['snapshot'] = is_string($row['snapshot'] ?? null) ? json_decode($row['snapshot'], true) : $row['snapshot'];

            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /* ── Verify (compare a fresh snapshot against the stored one) ─ */

    /**
     * Given a freshly rebuilt snapshot (same filters, current live figures), compare it against the
     * one stored at print time. Returns:
     *   { success, data: { status: 'unchanged'|'changed', stored_checksum, current_checksum,
     *                       differences: [{ title, column, printed, current }], printed_at, printed_by_name } }
     * The caller (the Balance Sheet page in verify mode) supplies the current snapshot so the exact
     * same rendering/rounding is used for both sides — no figure logic is duplicated here.
     */
    public function verify(int $id, array $currentSnapshot): array
    {
        try {
            $row = App\ExecuteRow(
                "SELECT checksum, snapshot, printed_at, printed_by_name FROM {$this->table} WHERE print_log_id = " . (int) $id,
                'DB'
            );
            if (!$row) {
                return ['success' => false, 'message' => 'Print log not found.', 'httpCode' => 404];
            }

            $stored = is_string($row['snapshot']) ? (json_decode($row['snapshot'], true) ?: []) : (array) $row['snapshot'];
            $storedChecksum  = (string) $row['checksum'];
            $currentChecksum = $this->checksum($currentSnapshot);

            $differences = $storedChecksum === $currentChecksum ? [] : $this->diff($stored, $currentSnapshot);

            return ['success' => true, 'data' => [
                'status'           => $storedChecksum === $currentChecksum ? 'unchanged' : 'changed',
                'stored_checksum'  => $storedChecksum,
                'current_checksum' => $currentChecksum,
                'differences'      => $differences,
                'printed_at'       => $row['printed_at'] ?? null,
                'printed_by_name'  => $row['printed_by_name'] ?? null,
            ]];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * The line-by-line differences between the stored and current figures — matched by row position
     * and title so a renamed/added/removed row is also surfaced. Amounts compared at 2 dp.
     */
    private function diff(array $stored, array $current): array
    {
        $cols = is_array($current['columns'] ?? null) ? array_values($current['columns']) : [];
        $norm = static function ($v) {
            if ($v === null || $v === '') {
                return null;
            }
            return is_string($v) ? trim($v) : number_format((float) $v, 2, '.', '');
        };

        $sRows = is_array($stored['rows'] ?? null) ? array_values($stored['rows']) : [];
        $cRows = is_array($current['rows'] ?? null) ? array_values($current['rows']) : [];
        $n = max(count($sRows), count($cRows));
        $out = [];

        for ($i = 0; $i < $n; $i++) {
            $s = $sRows[$i] ?? null;
            $c = $cRows[$i] ?? null;
            $title = (string) ($c['title'] ?? $s['title'] ?? '');

            if ($s === null) {
                $out[] = ['title' => $title, 'column' => '', 'printed' => '(row not in printed copy)', 'current' => '(present now)'];
                continue;
            }
            if ($c === null) {
                $out[] = ['title' => $title, 'column' => '', 'printed' => '(present when printed)', 'current' => '(row removed)'];
                continue;
            }
            if (trim((string) ($s['title'] ?? '')) !== trim((string) ($c['title'] ?? ''))) {
                $out[] = ['title' => $title, 'column' => 'Account Title', 'printed' => (string) ($s['title'] ?? ''), 'current' => (string) ($c['title'] ?? '')];
            }

            $sv = is_array($s['values'] ?? null) ? array_values($s['values']) : [];
            $cv = is_array($c['values'] ?? null) ? array_values($c['values']) : [];
            $vn = max(count($sv), count($cv));
            for ($j = 0; $j < $vn; $j++) {
                $a = $norm($sv[$j] ?? null);
                $b = $norm($cv[$j] ?? null);
                if ($a !== $b) {
                    $out[] = [
                        'title'   => $title,
                        'column'  => (string) ($cols[$j + 1] ?? ('Column ' . ($j + 2))),
                        'printed' => $a ?? '—',
                        'current' => $b ?? '—',
                    ];
                }
            }
            if (count($out) >= 200) {   // keep the response bounded
                $out[] = ['title' => '…', 'column' => '', 'printed' => '', 'current' => '(more differences not shown)'];
                break;
            }
        }

        return $out;
    }
}
