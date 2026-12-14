<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Editable line layout for the Detailed Statement of Cash Flows (fims.cash_flow_detailed_lines).
 *
 * The Detailed report used to be hardcoded in CashFlowService::detailedSpec(); this makes it
 * data-driven so the "Cash Flow Line Setup" page can add, edit, reorder and delete lines. On first
 * use the table seeds itself from CashFlowService::detailedSpec(), so the report is unchanged until
 * someone edits it.
 *
 *   buildSpec()  → the nested section → group → (sub-group →) line structure CashFlowService expects.
 *   listLines()  → the flat rows the setup grid shows.
 *   create/update/delete → the setup page's CRUD.
 */
class CashFlowDetailedLineService
{
    private string $table = 'fims.cash_flow_detailed_lines';

    private const SECTIONS = ['operating', 'investing', 'financing'];
    private const GROUPS   = ['inflow', 'outflow'];

    private const SECTION_LABEL = [
        'operating' => 'CASH FLOWS FROM OPERATING ACTIVITIES',
        'investing' => 'CASH FLOWS FROM INVESTING ACTIVITIES',
        'financing' => 'CASH FLOWS FROM FINANCING ACTIVITIES',
    ];
    private const NET_LABEL = [
        'operating' => 'Net Cash Provided by (Used in) Operating Activities',
        'investing' => 'Net Cash Provided by (Used in) Investing Activities',
        'financing' => 'Net Cash Provided by (Used in) Financing Activities',
    ];
    private const GROUP_LABEL = ['inflow' => 'Cash Inflows:', 'outflow' => 'Cash Outflows:'];
    private const TOTAL_LABEL = ['inflow' => 'Total Cash Inflows', 'outflow' => 'Total Cash Outflows'];

    private function db()
    {
        return App\Conn('DB');
    }

    /* ── Read ─────────────────────────────────────────────────────────── */

    /** The active layout as the nested structure CashFlowService::fetchCashFlowDetailed() consumes. */
    public function buildSpec(): array
    {
        $this->seedIfEmpty();

        $rows = $this->orderedRows(true);   // active only

        $spec = [];
        foreach (self::SECTIONS as $section) {
            $secRows = array_values(array_filter($rows, static fn ($r) => $r['section'] === $section));
            $groups = [];
            foreach (self::GROUPS as $kind) {
                $gRows = array_values(array_filter($secRows, static fn ($r) => $r['group_kind'] === $kind));
                if (!$gRows) {
                    continue;
                }
                $groups[] = [
                    'label'       => self::GROUP_LABEL[$kind],
                    'kind'        => $kind,
                    'total_label' => self::TOTAL_LABEL[$kind],
                    'items'       => $this->groupItems($gRows),
                ];
            }
            if (!$groups) {
                continue;
            }
            $spec[] = [
                'label'     => self::SECTION_LABEL[$section],
                'net_label' => self::NET_LABEL[$section],
                'groups'    => $groups,
            ];
        }

        return $spec;
    }

    /** The flat rows (decoded) the setup grid shows, in display order. */
    public function listLines(): array
    {
        $this->seedIfEmpty();

        return array_map([$this, 'decodeRow'], $this->orderedRows(false));
    }

    /** Build a group's items: flat lines, with consecutive same-subgroup lines nested in a sub-group. */
    private function groupItems(array $gRows): array
    {
        $items = [];
        $openSub = null;
        $openIdx = -1;
        foreach ($gRows as $r) {
            $meta = $this->rowToMeta($r);
            $sub  = trim((string) ($r['subgroup'] ?? ''));
            if ($sub !== '') {
                if ($openSub !== $sub) {
                    $openSub = $sub;
                    $items[] = ['subgroup' => $sub, 'items' => []];
                    $openIdx = count($items) - 1;
                }
                $items[$openIdx]['items'][] = $meta;
            } else {
                $openSub = null;
                $items[] = $meta;
            }
        }

        return $items;
    }

    /** One DB row → the meta lineValue() reads. */
    private function rowToMeta(array $r): array
    {
        return [
            'label'            => $r['label'],
            'section'          => $r['section'],
            'mode'             => $r['mode'],
            'normal'           => $r['normal'] !== null && $r['normal'] !== '' ? $r['normal'] : 'credit',
            'codes'            => $this->decodeJson($r['account_codes']),
            'prefixes'         => $this->decodeJson($r['prefixes']),
            'excludePrefixes'  => $this->decodeJson($r['exclude_prefixes']),
            'excludeTitleLike' => $r['exclude_title_like'] !== null && $r['exclude_title_like'] !== '' ? $r['exclude_title_like'] : null,
        ];
    }

    private function orderedRows(bool $activeOnly): array
    {
        $where = $activeOnly ? 'WHERE is_active = TRUE' : '';

        return App\ExecuteRows(
            "SELECT * FROM {$this->table}
             {$where}
             ORDER BY CASE section WHEN 'operating' THEN 1 WHEN 'investing' THEN 2 ELSE 3 END,
                      CASE group_kind WHEN 'inflow' THEN 1 ELSE 2 END,
                      sort_order, id",
            'DB'
        ) ?: [];
    }

    /** The grid row shape the setup page renders/edits. */
    private function decodeRow(array $r): array
    {
        return [
            'id'                 => (int) $r['id'],
            'section'            => $r['section'],
            'group_kind'         => $r['group_kind'],
            'subgroup'           => $r['subgroup'],
            'label'              => $r['label'],
            'sort_order'         => (int) $r['sort_order'],
            'mode'               => $r['mode'],
            'normal'             => $r['normal'],
            'account_codes'      => $this->decodeJson($r['account_codes']),
            'prefixes'           => $this->decodeJson($r['prefixes']),
            'exclude_prefixes'   => $this->decodeJson($r['exclude_prefixes']),
            'exclude_title_like' => $r['exclude_title_like'],
            'is_active'          => (bool) $r['is_active'],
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

    public function createLine(array $in): array
    {
        $d = $this->sanitize($in);
        if ($d['label'] === '') {
            return ['success' => false, 'message' => 'Label is required.'];
        }
        $d['sort_order'] = $in['sort_order'] ?? null;
        if ($d['sort_order'] === null || $d['sort_order'] === '') {
            $max = App\ExecuteScalar("SELECT COALESCE(MAX(sort_order), 0) FROM {$this->table}", 'DB');
            $d['sort_order'] = (int) $max + 1;
        }

        $id = $this->db()->executeQuery(
            "INSERT INTO {$this->table}
                (section, group_kind, subgroup, label, sort_order, mode, normal,
                 account_codes, prefixes, exclude_prefixes, exclude_title_like, is_active)
             VALUES (:section, :group_kind, :subgroup, :label, :sort_order, :mode, :normal,
                 CAST(:account_codes AS jsonb), CAST(:prefixes AS jsonb), CAST(:exclude_prefixes AS jsonb), :exclude_title_like, :is_active)
             RETURNING id",
            $this->bind($d)
        )->fetchOne();

        return ['success' => true, 'id' => (int) $id];
    }

    public function updateLine(int $id, array $in): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Line not found.'];
        }
        $d = $this->sanitize($in);
        if ($d['label'] === '') {
            return ['success' => false, 'message' => 'Label is required.'];
        }
        $d['sort_order'] = (int) ($in['sort_order'] ?? 0);

        $params = $this->bind($d);
        $params['id'] = $id;
        $this->db()->executeStatement(
            "UPDATE {$this->table} SET
                section = :section, group_kind = :group_kind, subgroup = :subgroup, label = :label,
                sort_order = :sort_order, mode = :mode, normal = :normal,
                account_codes = CAST(:account_codes AS jsonb), prefixes = CAST(:prefixes AS jsonb),
                exclude_prefixes = CAST(:exclude_prefixes AS jsonb), exclude_title_like = :exclude_title_like,
                is_active = :is_active, updated_at = now()
             WHERE id = :id",
            $params
        );

        return ['success' => true, 'id' => $id];
    }

    public function deleteLine(int $id): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Line not found.'];
        }
        $this->db()->executeStatement("DELETE FROM {$this->table} WHERE id = :id", ['id' => $id]);

        return ['success' => true];
    }

    private function exists(int $id): bool
    {
        return (bool) App\ExecuteScalar("SELECT 1 FROM {$this->table} WHERE id = " . (int) $id, 'DB');
    }

    /** Normalise + whitelist an incoming payload to the stored columns. */
    private function sanitize(array $in): array
    {
        $section = in_array($in['section'] ?? '', self::SECTIONS, true) ? $in['section'] : 'operating';
        $group   = in_array($in['group_kind'] ?? '', self::GROUPS, true) ? $in['group_kind'] : 'inflow';
        $mode    = ($in['mode'] ?? 'none') === 'net' ? 'net' : 'none';
        $normal  = in_array($in['normal'] ?? '', ['debit', 'credit'], true) ? $in['normal'] : ($group === 'outflow' ? 'debit' : 'credit');
        $codes   = $this->cleanList($in['account_codes'] ?? []);
        $prefix  = $this->cleanList($in['prefixes'] ?? []);
        $exPref  = $this->cleanList($in['exclude_prefixes'] ?? []);
        $exTitle = trim((string) ($in['exclude_title_like'] ?? ''));

        return [
            'section'            => $section,
            'group_kind'         => $group,
            'subgroup'           => trim((string) ($in['subgroup'] ?? '')) ?: null,
            'label'              => trim((string) ($in['label'] ?? '')),
            'mode'               => $mode,
            'normal'             => $mode === 'net' ? $normal : null,
            'account_codes'      => $codes,
            'prefixes'           => $prefix,
            'exclude_prefixes'   => $exPref,
            'exclude_title_like' => $exTitle ?: null,
            'is_active'          => array_key_exists('is_active', $in) ? (bool) $in['is_active'] : true,
        ];
    }

    private function cleanList($v): array
    {
        if (is_string($v)) {
            $v = preg_split('/[,\s]+/', $v) ?: [];
        }
        if (!is_array($v)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(static fn ($x) => trim((string) $x), $v), static fn ($x) => $x !== '')));
    }

    private function bind(array $d): array
    {
        return [
            'section'            => $d['section'],
            'group_kind'         => $d['group_kind'],
            'subgroup'           => $d['subgroup'],
            'label'              => $d['label'],
            'sort_order'         => (int) $d['sort_order'],
            'mode'               => $d['mode'],
            'normal'             => $d['normal'],
            'account_codes'      => json_encode($d['account_codes']),
            'prefixes'           => json_encode($d['prefixes']),
            'exclude_prefixes'   => json_encode($d['exclude_prefixes']),
            'exclude_title_like' => $d['exclude_title_like'],
            'is_active'          => $d['is_active'] ? 'true' : 'false',
        ];
    }

    /* ── Seed ─────────────────────────────────────────────────────────── */

    /** First-run seed: flatten CashFlowService::detailedSpec() into rows so the report is unchanged. */
    private function seedIfEmpty(): void
    {
        if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table}", 'DB') > 0) {
            return;
        }

        $order = 0;
        foreach ((new \PHPMaker2024\FIMS\Service\CashFlowService())->detailedSpec() as $sec) {
            foreach ($sec['groups'] as $g) {
                foreach ($g['items'] as $it) {
                    if (isset($it['subgroup'])) {
                        foreach ($it['items'] as $sub) {
                            $this->seedRow($sub, $g['kind'], $it['subgroup'], $order++);
                        }
                    } else {
                        $this->seedRow($it, $g['kind'], null, $order++);
                    }
                }
            }
        }
    }

    private function seedRow(array $meta, string $groupKind, ?string $subgroup, int $order): void
    {
        $this->createLine([
            'section'            => $meta['section'],
            'group_kind'         => $groupKind,
            'subgroup'           => $subgroup,
            'label'              => $meta['label'],
            'sort_order'         => $order,
            'mode'               => $meta['mode'] ?? 'none',
            'normal'             => $meta['normal'] ?? null,
            'account_codes'      => $meta['codes'] ?? [],
            'prefixes'           => $meta['prefixes'] ?? [],
            'exclude_prefixes'   => $meta['excludePrefixes'] ?? [],
            'exclude_title_like' => $meta['excludeTitleLike'] ?? null,
            'is_active'          => true,
        ]);
    }
}
