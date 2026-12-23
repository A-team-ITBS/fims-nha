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
    private string $tableSettingsStatus = 'fims.settings_status';

    // ══ Approval workflow: DRAFT -> PREPARED -> REVIEWED -> CERTIFIED ═════════════════════════════
    // Same shape as Bank Reconciliation's (see BankReconciliationService). Statuses live in
    // fims.settings_status (status_for = 'report_print_log'); a status's next_actors says who may act
    // on a row that has REACHED it. CERTIFIED is terminal and is what counts as "approved" — Print
    // History grids default to showing only CERTIFIED rows.
    private const APPROVAL_FOR = 'report_print_log';
    private const APPROVAL_FLOW = ['DRAFT', 'PREPARED', 'REVIEWED', 'CERTIFIED'];
    private ?array $approvalStatusCache = null;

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

    /** @return array<string, array{id:int,name:string,color:?string,next_actors:?array}> keyed by status name */
    private function approvalStatuses(): array
    {
        if ($this->approvalStatusCache === null) {
            $this->approvalStatusCache = [];
            $rows = App\ExecuteRows(
                "SELECT id, name, color, next_actors FROM {$this->tableSettingsStatus} WHERE status_for = " . $this->q(self::APPROVAL_FOR),
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $actors = $r['next_actors'];
                if (is_string($actors)) {
                    $actors = json_decode($actors, true);
                }
                $this->approvalStatusCache[$r['name']] = [
                    'id' => (int) $r['id'], 'name' => $r['name'], 'color' => $r['color'],
                    'next_actors' => is_array($actors) ? $actors : null,
                ];
            }
        }

        return $this->approvalStatusCache;
    }

    private function approvalStatusName(?int $statusId): string
    {
        foreach ($this->approvalStatuses() as $name => $s) {
            if ($s['id'] === (int) $statusId) {
                return $name;
            }
        }

        return 'DRAFT'; // NULL / unknown = never submitted
    }

    /** Superadmin = user level -1 (the built-in administrator, or a uac.users row listing -1). Fails closed. */
    private function isSuperAdmin(int $userId): bool
    {
        try {
            if ($userId === -1) {
                return true;
            }
            $raw = $userId > 0
                ? (string) App\ExecuteScalar("SELECT user_level_id FROM uac.users WHERE user_id = {$userId}", 'DB')
                : (string) App\CurrentUserLevel();
            foreach (explode(',', $raw) as $part) {
                if (trim($part) === '-1') {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            App\LogError('BalanceSheetPrintLogService::isSuperAdmin ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Does this user match a settings_status.next_actors value — {"users": [ids], "userLevel": "<name>",
     * "department": "<name, optional>"}? A listed user id matches outright; otherwise the user must hold the
     * named user level (uac.users.user_level_id is a comma list) and, when a department is given, be in it.
     * Superadmins always match. Empty/NULL actors match nobody else.
     */
    private function userMatchesActors(?array $actors, int $userId): bool
    {
        if ($this->isSuperAdmin($userId)) {
            return true;
        }
        if (!$actors || $userId <= 0) {
            return false;
        }
        if (in_array($userId, array_map('intval', (array) ($actors['users'] ?? [])), true)) {
            return true;
        }
        $level = trim((string) ($actors['userLevel'] ?? ''));
        if ($level === '') {
            return false;
        }
        $dept = trim((string) ($actors['department'] ?? ''));
        $deptSql = $dept === '' ? '' : ' AND LOWER(TRIM(d.department_name)) = LOWER(' . $this->q($dept) . ')';
        $hit = App\ExecuteScalar(
            'SELECT 1 FROM uac.users u
             LEFT JOIN uac.departments d ON d.department_id = u.department_id
             WHERE u.user_id = ' . $userId . $deptSql . '
               AND EXISTS (
                 SELECT 1 FROM regexp_split_to_table(COALESCE(u.user_level_id, \'\'), \',\') AS part(id)
                 JOIN uac.user_levels ul ON part.id ~ \'^\s*-?\d+\s*$\' AND ul.user_level_id = TRIM(part.id)::int
                 WHERE LOWER(TRIM(ul.name)) = LOWER(' . $this->q($level) . ')
               )
             LIMIT 1',
            'DB'
        );

        return (bool) $hit;
    }

    /** Name / position of a signer for the sign-off lines. */
    private function signerCard($userId, $at): ?array
    {
        $userId = (int) $userId;
        if ($userId === 0 || $at === null) {
            return null;
        }
        if ($userId === -1) {
            return ['user_id' => -1, 'name' => 'Administrator', 'position' => null, 'at' => $at];
        }
        $u = App\ExecuteRow(
            "SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name,
                    p.position_title
             FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id
             WHERE u.user_id = {$userId}",
            'DB'
        );

        return ['user_id' => $userId, 'name' => $u['name'] ?? ('User #' . $userId), 'position' => $u['position_title'] ?? null, 'at' => $at];
    }

    /** Workflow state of one print log row + what the CURRENT user may do next. */
    private function approvalInfo(array $row): array
    {
        $statuses = $this->approvalStatuses();
        $name = $this->approvalStatusName(isset($row['approval_status_id']) ? (int) $row['approval_status_id'] : null);
        $userId = (int) App\CurrentUserID();
        $can = fn (string $status) => $this->userMatchesActors($statuses[$status]['next_actors'] ?? null, $userId);
        $previous = ['PREPARED' => 'DRAFT', 'REVIEWED' => 'PREPARED', 'CERTIFIED' => 'REVIEWED'];
        $reached = fn (string $s) => array_search($name, self::APPROVAL_FLOW, true) >= array_search($s, self::APPROVAL_FLOW, true);
        // Superadmin bypasses the workflow: may skip steps and is not held back by the lock.
        $super = $this->isSuperAdmin($userId);

        return [
            'status'    => $name,
            'color'     => $statuses[$name]['color'] ?? '#6B7280',
            'bypass'    => $super,
            'prepared'  => $reached('PREPARED') ? $this->signerCard($row['prepared_by'] ?? null, $row['prepared_at'] ?? null) : null,
            'reviewed'  => $reached('REVIEWED') ? $this->signerCard($row['reviewed_by'] ?? null, $row['reviewed_at'] ?? null) : null,
            'certified' => $reached('CERTIFIED') ? $this->signerCard($row['certified_by'] ?? null, $row['certified_at'] ?? null) : null,
            'can_prepare' => $name === 'DRAFT' && $can('DRAFT'),
            'can_review'  => ($name === 'PREPARED' && $can('PREPARED')) || ($super && $name === 'DRAFT'),
            'can_certify' => ($name === 'REVIEWED' && $can('REVIEWED')) || ($super && in_array($name, ['DRAFT', 'PREPARED'], true)),
            'can_return'  => isset($previous[$name]) && ($can($name) || $can($previous[$name])),
        ];
    }

    /** Move one print log row through the workflow. $action: prepare | review | certify | return. */
    public function workflow(int $id, string $action, int $userId): array
    {
        $row = App\ExecuteRow("SELECT * FROM {$this->table} WHERE print_log_id = " . (int) $id, 'DB');
        if (!$row) {
            return ['success' => false, 'message' => 'Print log not found.', 'httpCode' => 404];
        }
        $statuses = $this->approvalStatuses();
        foreach (self::APPROVAL_FLOW as $n) {
            if (!isset($statuses[$n])) {
                return ['success' => false, 'message' => "The approval statuses are not set up (Settings Status, status_for = '" . self::APPROVAL_FOR . "')."];
            }
        }
        $info = $this->approvalInfo($row);

        switch ($action) {
            case 'prepare':
                if ($info['status'] !== 'DRAFT') {
                    return ['success' => false, 'message' => 'This print is already ' . $info['status'] . '.', 'httpCode' => 400];
                }
                if (!$info['can_prepare']) {
                    return ['success' => false, 'message' => 'You are not allowed to prepare this print.', 'httpCode' => 403];
                }
                $set = "approval_status_id = {$statuses['PREPARED']['id']}, prepared_by = {$userId}, prepared_at = CURRENT_TIMESTAMP, reviewed_by = NULL, reviewed_at = NULL, certified_by = NULL, certified_at = NULL";
                break;
            case 'review':
                if (!$info['can_review']) {
                    return ['success' => false, 'message' => $info['status'] === 'PREPARED' ? 'You are not allowed to review this print.' : 'Only a Prepared print can be reviewed.', 'httpCode' => 403];
                }
                $set = "approval_status_id = {$statuses['REVIEWED']['id']}, reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP, certified_by = NULL, certified_at = NULL";
                if ($info['status'] === 'DRAFT') { // superadmin skipped "Prepared": sign that step too
                    $set .= ", prepared_by = {$userId}, prepared_at = CURRENT_TIMESTAMP";
                }
                break;
            case 'certify':
                if (!$info['can_certify']) {
                    return ['success' => false, 'message' => $info['status'] === 'REVIEWED' ? 'You are not allowed to certify (approve) this print.' : 'Only a Reviewed print can be certified.', 'httpCode' => 403];
                }
                $set = "approval_status_id = {$statuses['CERTIFIED']['id']}, certified_by = {$userId}, certified_at = CURRENT_TIMESTAMP";
                if (in_array($info['status'], ['DRAFT', 'PREPARED'], true)) { // superadmin skipped steps: sign them too
                    $set .= ", reviewed_by = {$userId}, reviewed_at = CURRENT_TIMESTAMP";
                }
                if ($info['status'] === 'DRAFT') {
                    $set .= ", prepared_by = {$userId}, prepared_at = CURRENT_TIMESTAMP";
                }
                break;
            case 'return':
                if (!$info['can_return']) {
                    return ['success' => false, 'message' => $info['status'] === 'DRAFT' ? 'This print is already a Draft.' : 'You are not allowed to return this print to Draft.', 'httpCode' => 403];
                }
                $set = "approval_status_id = {$statuses['DRAFT']['id']}, prepared_by = NULL, prepared_at = NULL, reviewed_by = NULL, reviewed_at = NULL, certified_by = NULL, certified_at = NULL";
                break;
            default:
                return ['success' => false, 'message' => 'Unknown action.', 'httpCode' => 400];
        }

        App\Execute("UPDATE {$this->table} SET {$set} WHERE print_log_id = " . (int) $id, 'DB');
        $fresh = App\ExecuteRow("SELECT * FROM {$this->table} WHERE print_log_id = " . (int) $id, 'DB');

        return ['success' => true, 'data' => ['approval' => $this->approvalInfo($fresh)]];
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

            $statuses = $this->approvalStatuses();
            $draftId = $statuses['DRAFT']['id'] ?? null;

            $sql = "INSERT INTO {$this->table}
                (report_type, report_title, fiscal_year, book_id, view_mode, period_from, period_to,
                 format, action, checksum, snapshot, printed_by, printed_by_name, ip_address, approval_status_id)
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
                $this->lit($ip) . ", " .
                $this->lit($draftId, true) . ")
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
     * (matches the user's name), approval ('approved' = CERTIFIED only; 'pending' = DRAFT/PREPARED/
     * REVIEWED; omitted/'all' = no filter), limit, page. The heavy snapshot is NOT returned here; each
     * row's workflow state + what the current user may do next is attached as `approval`.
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
            $statuses = $this->approvalStatuses();
            $approval = (string) ($filters['approval'] ?? '');
            if ($approval === 'approved' && isset($statuses['CERTIFIED'])) {
                $where[] = "approval_status_id = " . (int) $statuses['CERTIFIED']['id'];
            } elseif ($approval === 'pending') {
                $pendingIds = array_filter(array_map(
                    static fn ($n) => $statuses[$n]['id'] ?? null,
                    ['DRAFT', 'PREPARED', 'REVIEWED']
                ));
                if ($pendingIds) {
                    $where[] = '(approval_status_id IS NULL OR approval_status_id IN (' . implode(',', array_map('intval', $pendingIds)) . '))';
                }
            }
            $whereSql = 'WHERE ' . implode(' AND ', $where);

            $limit = max(1, min(200, (int) ($filters['limit'] ?? 50)));
            $page  = max(1, (int) ($filters['page'] ?? 1));
            $offset = ($page - 1) * $limit;

            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} {$whereSql}", 'DB');

            $rows = App\ExecuteRows(
                "SELECT print_log_id, report_type, report_title, fiscal_year, book_id, view_mode,
                        period_from, period_to, format, action, checksum,
                        printed_by, printed_by_name, ip_address, printed_at,
                        approval_status_id, prepared_by, prepared_at, reviewed_by, reviewed_at, certified_by, certified_at
                 FROM {$this->table} {$whereSql}
                 ORDER BY printed_at DESC
                 LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];

            foreach ($rows as &$r) {
                $r['approval'] = $this->approvalInfo($r);
            }
            unset($r);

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
            $row['approval'] = $this->approvalInfo($row);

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
