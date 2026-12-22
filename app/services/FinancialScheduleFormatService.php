<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Financial Schedule Formats (fims.financial_schedule_formats) — the "Financial Schedule Format Setup"
 * page (app/pages/financial-schedule-format-setup-page.php). Lets any account code define its own
 * Financial Schedules report layout (app/pages/financial-schedules-page.php) — grouping dimension,
 * columns, optional sections (e.g. "01 - ADVANCES" / "02 - RECEIVABLES"), signature block — instead of
 * a hardcoded JS/PHP branch per account.
 *
 * FinancialScheduleService::schedule() calls formatFor($accountCode) first; an account with no row here
 * still falls back to its existing wip/mi/ip/default logic, so nothing already working changes.
 */
class FinancialScheduleFormatService
{
    private string $table = 'fims.financial_schedule_formats';

    private const GROUP_DIMENSIONS = ['rc_project', 'rc_officer', 'category', 'flat', 'bank_monthly'];
    private const SOURCE_TYPES     = ['gl', 'registry', 'manual'];
    private const REGISTRY_KINDS   = ['petty_cash', 'collecting_officer'];
    private const COLUMN_TYPES     = ['text', 'date', 'money', 'aging', 'monthly'];

    private function db()
    {
        return App\Conn('DB');
    }

    /* ── Read ─────────────────────────────────────────────────────────── */

    /** Every format, for the setup grid. */
    public function list(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT f.*, c.account_title FROM {$this->table} f
                   JOIN fims.chart_of_accounts c ON c.account_code = f.account_code
                  ORDER BY f.account_code",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => array_map([$this, 'decodeRow'], $rows)];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The active format for one account code, decoded, or null if the account has none (callers fall back to their own default logic). */
    public function formatFor(string $accountCode): ?array
    {
        $rows = App\ExecuteRows(
            "SELECT * FROM {$this->table} WHERE account_code = " . App\QuotedValue($accountCode, \PHPMaker2024\FIMS\DataType::STRING, 'DB') . ' AND active = TRUE',
            'DB'
        ) ?: [];

        return $rows ? $this->decodeRow($rows[0]) : null;
    }

    private function decodeRow(array $r): array
    {
        return [
            'format_id'            => (int) $r['format_id'],
            'account_code'         => $r['account_code'],
            'account_title'        => $r['account_title'] ?? null,
            'format_name'          => $r['format_name'],
            'group_dimension'      => $r['group_dimension'],
            'columns'              => $this->decodeJson($r['columns']),
            'has_sections'         => !empty($r['has_sections']) && $r['has_sections'] !== 'f',
            'section_labels'       => $this->decodeJson($r['section_labels']),
            'title_template'       => $r['title_template'],
            'grand_total_label'    => $r['grand_total_label'],
            'normal_side'          => in_array($r['normal_side'] ?? '', ['debit', 'credit'], true) ? $r['normal_side'] : 'debit',
            'show_signature_block' => !empty($r['show_signature_block']) && $r['show_signature_block'] !== 'f',
            'source_type'          => $r['source_type'],
            'registry_kind'        => $r['registry_kind'] ?? null,
            'footnote'             => $r['footnote'],
            'active'               => !empty($r['active']) && $r['active'] !== 'f',
        ];
    }

    private function decodeJson($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        $d = json_decode((string) $v, true);

        return is_array($d) ? array_values($d) : [];
    }

    /* ── Write ────────────────────────────────────────────────────────── */

    public function create(array $in): array
    {
        $d = $this->sanitize($in);
        if ($d === null) {
            return ['success' => false, 'message' => 'Choose an account and give the format a name.'];
        }
        if (App\ExecuteScalar('SELECT 1 FROM ' . $this->table . ' WHERE account_code = ' . App\QuotedValue($d['account_code'], \PHPMaker2024\FIMS\DataType::STRING, 'DB'), 'DB')) {
            return ['success' => false, 'message' => 'This account already has a format. Edit it instead.'];
        }

        $id = $this->db()->executeQuery(
            'INSERT INTO ' . $this->table . '
                (account_code, format_name, group_dimension, columns, has_sections, section_labels,
                 title_template, grand_total_label, normal_side, show_signature_block, source_type, registry_kind, footnote, active)
             VALUES (:account_code, :format_name, :group_dimension, CAST(:columns AS jsonb), :has_sections,
                 CAST(:section_labels AS jsonb), :title_template, :grand_total_label, :normal_side, :show_signature_block, :source_type, :registry_kind, :footnote, :active)
             RETURNING format_id',
            $this->bind($d)
        )->fetchOne();

        return ['success' => true, 'format_id' => (int) $id];
    }

    public function update(int $id, array $in): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Format not found.'];
        }
        $d = $this->sanitize($in);
        if ($d === null) {
            return ['success' => false, 'message' => 'Choose an account and give the format a name.'];
        }
        $dup = App\ExecuteScalar(
            'SELECT 1 FROM ' . $this->table . ' WHERE account_code = ' . App\QuotedValue($d['account_code'], \PHPMaker2024\FIMS\DataType::STRING, 'DB') . ' AND format_id <> ' . $id,
            'DB'
        );
        if ($dup) {
            return ['success' => false, 'message' => 'Another format already uses this account.'];
        }

        $params = $this->bind($d);
        $params['id'] = $id;
        $this->db()->executeStatement(
            'UPDATE ' . $this->table . ' SET
                account_code = :account_code, format_name = :format_name, group_dimension = :group_dimension,
                columns = CAST(:columns AS jsonb), has_sections = :has_sections,
                section_labels = CAST(:section_labels AS jsonb), title_template = :title_template,
                grand_total_label = :grand_total_label, normal_side = :normal_side, show_signature_block = :show_signature_block,
                source_type = :source_type, registry_kind = :registry_kind,
                footnote = :footnote, active = :active, updated_at = now()
             WHERE format_id = :id',
            $params
        );

        return ['success' => true, 'format_id' => $id];
    }

    public function delete(int $id): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Format not found.'];
        }
        $this->db()->executeStatement('DELETE FROM ' . $this->table . ' WHERE format_id = :id', ['id' => $id]);

        return ['success' => true];
    }

    private function exists(int $id): bool
    {
        return (bool) App\ExecuteScalar('SELECT 1 FROM ' . $this->table . ' WHERE format_id = ' . $id, 'DB');
    }

    /** Normalise + whitelist an incoming payload to the stored columns; null = invalid. */
    private function sanitize(array $in): ?array
    {
        $accountCode = trim((string) ($in['account_code'] ?? ''));
        $formatName  = trim((string) ($in['format_name'] ?? ''));
        if ($accountCode === '' || $formatName === '') {
            return null;
        }
        $columns = [];
        foreach ((array) ($in['columns'] ?? []) as $c) {
            $key   = trim((string) ($c['key'] ?? ''));
            $label = trim((string) ($c['label'] ?? ''));
            $type  = in_array($c['type'] ?? '', self::COLUMN_TYPES, true) ? $c['type'] : 'text';
            if ($key !== '' && $label !== '') {
                $columns[] = ['key' => $key, 'label' => $label, 'type' => $type];
            }
        }
        $sections = [];
        foreach ((array) ($in['section_labels'] ?? []) as $s) {
            $key   = trim((string) ($s['key'] ?? ''));
            $label = trim((string) ($s['label'] ?? ''));
            if ($key !== '' && $label !== '') {
                $sections[] = ['key' => $key, 'label' => $label];
            }
        }
        $hasSections = (bool) ($in['has_sections'] ?? false) && count($sections) > 0;

        return [
            'account_code'         => $accountCode,
            'format_name'          => $formatName,
            'group_dimension'      => in_array($in['group_dimension'] ?? '', self::GROUP_DIMENSIONS, true) ? $in['group_dimension'] : 'category',
            'columns'              => $columns,
            'has_sections'         => $hasSections,
            'section_labels'       => $hasSections ? $sections : [],
            'title_template'       => trim((string) ($in['title_template'] ?? '')) ?: null,
            'grand_total_label'    => trim((string) ($in['grand_total_label'] ?? '')) ?: null,
            'normal_side'          => ($in['normal_side'] ?? '') === 'credit' ? 'credit' : 'debit',
            'show_signature_block' => (bool) ($in['show_signature_block'] ?? false),
            'source_type'          => in_array($in['source_type'] ?? '', self::SOURCE_TYPES, true) ? $in['source_type'] : 'manual',
            'registry_kind'        => in_array($in['registry_kind'] ?? '', self::REGISTRY_KINDS, true) ? $in['registry_kind'] : null,
            'footnote'             => trim((string) ($in['footnote'] ?? '')) ?: null,
            'active'               => array_key_exists('active', $in) ? (bool) $in['active'] : true,
        ];
    }

    private function bind(array $d): array
    {
        return [
            'account_code'         => $d['account_code'],
            'format_name'          => $d['format_name'],
            'group_dimension'      => $d['group_dimension'],
            'columns'              => json_encode($d['columns']),
            'has_sections'         => $d['has_sections'] ? 'true' : 'false',
            'section_labels'       => json_encode($d['section_labels']),
            'title_template'       => $d['title_template'],
            'grand_total_label'    => $d['grand_total_label'],
            'normal_side'          => $d['normal_side'],
            'show_signature_block' => $d['show_signature_block'] ? 'true' : 'false',
            'source_type'          => $d['source_type'],
            'registry_kind'        => $d['registry_kind'],
            'footnote'             => $d['footnote'],
            'active'               => $d['active'] ? 'true' : 'false',
        ];
    }
}
