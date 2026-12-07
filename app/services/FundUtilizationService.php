<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Fund Utilization Monitoring — read-only, backs app/pages/fund-utilization-monitoring-page.php (menu Monitoring → Fund Utilization Monitoring).
 *
 * The register of every fund that has been registered, in three groups (the page's tabs), each with how much of it has been used:
 *
 *   SARO      the APPROVED SAROs of the SARO Registry (a SARO saved before the Draft → For Approval → Approved flow, status NULL, counts as approved; a Draft / For Approval / Returned one
 *             cannot be charged yet, so it is not here)
 *   TRUST     the APPROVED Trust Funds (the same flow: status NULL = saved before it = approved)
 *   NDRRMC    the APPROVED NDRRMC records
 *
 * Per fund (the figures are the ones of its Status of Funds statement — StatusOfFundService::fundFigures() runs the very same lookups the statement does, so a row here and the
 * statement it opens can never disagree):
 *   authority   the fund's amount + what approved Fund Adjustments have added to or taken off it (the SARO Registry's balance counts them too)
 *   released    the cash that has reached it: the NCAs released under a SARO, the ORs under a Trust Fund (an NDRRMC record has neither)
 *   obligated   what the RFAs / LAAs under it have drawn (a SARO: connected on the RFA form, or matched by Sub-Program / supplemental budget; a Trust Fund: connected on the RFA form;
 *               an NDRRMC record: none — an RFA cannot be charged to one)
 *   disbursed   what the RELEASED vouchers of those RFAs / LAAs have paid
 *   balance     authority − obligated (what of the fund is not yet obligated — the statement's BALANCE under OBLIGATED)
 *   utilization obligated ÷ authority, in percent (null when the authority is 0)
 *
 * The filters (year, region, program, project, search) — a fund has no region, program or project of its own column, so they are worked out from what it is tied to:
 *   project   the fund's own project (fund_tracking.project_code) and the projects of its Part 2 Fund Allocation (fund_tracking_allocation)
 *   program   the program of its Sub-Program, and of each of those projects
 *   region    the region of each of those projects (fims.project.rc_id) and of the RFAs / LAAs that drew on the fund (the RC that requested them) — a District Office counts for its Regional
 *             Office, any other RC is 'central' (Central Office); a fund tied to no office at all has no region ("if applicable") and is only found with Region = All
 * Several matches are fine: a fund of three projects is found under each of them.
 *
 * Without the optional pieces of the schema (fund_tracking.project_code "02 - alter_table/85", fims.fund_tracking_allocation "01 - table/61", fims.project.rc_id "54",
 * budget_allocation.fund_tracking_id "68") the matching part is simply empty — nothing errors.
 */
class FundUtilizationService
{
    public const KINDS = ['SARO' => 'SARO', 'TRUST' => 'Trust Fund', 'NDRRMC' => 'NDRRMC'];

    private string $tableFt = 'fims.fund_tracking';
    private string $tableType = 'fims.fund_tracking_type';
    private string $tableStatus = 'fims.settings_status';
    private string $tableAlloc = 'fims.fund_tracking_allocation';
    private string $tableProject = 'fims.project';
    private string $tableProgram = 'fims.program';
    private string $tableSubProgram = 'fims.sub_program';
    private string $tableRc = 'fims.responsibility_code';
    private string $tableBudgetAllocation = 'fims.budget_allocation';

    /** @var array<string, bool> */
    private static array $schema = [];

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    /** Whether a table (or one of its columns) exists — cached. */
    private function has(string $table, ?string $column = null): bool
    {
        $key = $table.'.'.($column ?? '*');
        if (!isset(self::$schema[$key])) {
            [$schema, $name] = explode('.', $table, 2);
            self::$schema[$key] = (int) App\ExecuteScalar(
                'SELECT COUNT(*) FROM information_schema.'.($column === null ? 'tables' : 'columns').' WHERE table_schema = '.$this->str($schema).' AND table_name = '.$this->str($name)
                .($column === null ? '' : ' AND column_name = '.$this->str($column)),
                'DB'
            ) > 0;
        }

        return self::$schema[$key];
    }

    /** @param list<string|int> $ids */
    private function in(array $ids, bool $text = false): string
    {
        return implode(', ', array_map(fn ($v) => $text ? $this->str((string) $v) : (string) (int) $v, $ids));
    }

    /** SQL for the kind of a fund_tracking row (alias `tt` = its tracking type): SARO / TRUST / NDRRMC, '' for anything else. */
    private function kindSql(): string
    {
        return "CASE UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) WHEN 'SARO' THEN 'SARO' WHEN 'TRUST FUND' THEN 'TRUST' WHEN 'TRUST' THEN 'TRUST' WHEN 'NDRRMC' THEN 'NDRRMC' ELSE '' END";
    }

    /**
     * Every fund of the three kinds, newest first. A fund is only in when it is approved (or legacy, no status) — a SARO, a Trust Fund and an NDRRMC record all have the Draft → For Approval → Approved flow.
     *
     * @return list<array{id: int, kind: string, reference: string, description: string, fiscal_year: ?int, date: ?string, amount: float, sub_program: string, project_code: string}>
     */
    private function loadFunds(): array
    {
        $kind = $this->kindSql();
        $rows = App\ExecuteRows(
            "SELECT ft.id, {$kind} AS kind, ft.reference_id AS reference, ft.description, ft.fiscal_year, ft.date, COALESCE(ft.amount, 0) AS amount,
                    COALESCE(ft.sub_program, '') AS sub_program, ".($this->has($this->tableFt, 'project_code') ? "COALESCE(ft.project_code, '')" : "''")." AS project_code
             FROM {$this->tableFt} ft
             JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
             LEFT JOIN {$this->tableStatus} st ON st.id = ft.status_id
             WHERE ft.deleted_at IS NULL AND {$kind} <> ''
               AND (ft.status_id IS NULL OR UPPER(COALESCE(st.name, '')) = 'APPROVED')
             ORDER BY ft.fiscal_year DESC NULLS LAST, ft.id DESC",
            'DB'
        ) ?: [];

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'kind' => (string) $r['kind'],
            'reference' => trim((string) ($r['reference'] ?? '')),
            'description' => trim((string) ($r['description'] ?? '')),
            'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
            'date' => $r['date'] ?? null,
            'amount' => round((float) $r['amount'], 2),
            'sub_program' => (string) $r['sub_program'],
            'project_code' => (string) $r['project_code'],
        ], $rows);
    }

    /**
     * The projects, programs and project offices every fund is tied to. Returns
     *   projects    fund id => list of project codes (its own, then its Part 2 allocation's)
     *   project     project code => { code, name, program_code, program_name, rc_id }
     *   programs    fund id => program code => program name (the Sub-Program's program first)
     *
     * @param list<array> $funds
     *
     * @return array{projects: array<int, list<string>>, project: array<string, array>, programs: array<int, array<string, string>>}
     */
    private function ties(array $funds): array
    {
        $projects = [];
        foreach ($funds as $f) {
            $projects[$f['id']] = $f['project_code'] !== '' ? [$f['project_code']] : [];
        }
        if ($funds && $this->has($this->tableAlloc)) {
            foreach (App\ExecuteRows(
                "SELECT fund_tracking_id, project_code FROM {$this->tableAlloc} WHERE fund_tracking_id IN (".$this->in(array_column($funds, 'id')).') ORDER BY fund_tracking_id, sort_order, id',
                'DB'
            ) ?: [] as $r) {
                $code = trim((string) $r['project_code']);
                if ($code !== '' && !in_array($code, $projects[(int) $r['fund_tracking_id']] ?? [], true)) {
                    $projects[(int) $r['fund_tracking_id']][] = $code;
                }
            }
        }

        $codes = array_values(array_unique(array_merge([], ...array_values($projects))));
        $project = [];
        if ($codes) {
            foreach (App\ExecuteRows(
                'SELECT p.project_code, p.project_name, p.program_code, pg.program_name, '.($this->has($this->tableProject, 'rc_id') ? 'p.rc_id' : 'NULL')." AS rc_id
                 FROM {$this->tableProject} p LEFT JOIN {$this->tableProgram} pg ON pg.program_code = p.program_code
                 WHERE p.project_code IN (".$this->in($codes, true).')',
                'DB'
            ) ?: [] as $r) {
                $project[(string) $r['project_code']] = [
                    'code' => (string) $r['project_code'], 'name' => trim((string) $r['project_name']),
                    'program_code' => trim((string) ($r['program_code'] ?? '')), 'program_name' => trim((string) ($r['program_name'] ?? '')),
                    'rc_id' => trim((string) ($r['rc_id'] ?? '')),
                ];
            }
        }

        $subCodes = array_values(array_unique(array_filter(array_column($funds, 'sub_program'), static fn (string $c): bool => $c !== '')));
        $sub = [];
        if ($subCodes) {
            foreach (App\ExecuteRows(
                "SELECT sp.sub_program_code, sp.program_code, pg.program_name FROM {$this->tableSubProgram} sp LEFT JOIN {$this->tableProgram} pg ON pg.program_code = sp.program_code
                 WHERE sp.sub_program_code IN (".$this->in($subCodes, true).')',
                'DB'
            ) ?: [] as $r) {
                $sub[(string) $r['sub_program_code']] = [trim((string) $r['program_code']), trim((string) ($r['program_name'] ?? ''))];
            }
        }

        $programs = [];
        foreach ($funds as $f) {
            $programs[$f['id']] = [];
            if (isset($sub[$f['sub_program']]) && $sub[$f['sub_program']][0] !== '') {
                $programs[$f['id']][$sub[$f['sub_program']][0]] = $sub[$f['sub_program']][1];
            }
            foreach ($projects[$f['id']] as $code) {
                $pc = $project[$code]['program_code'] ?? '';
                if ($pc !== '' && !isset($programs[$f['id']][$pc])) {
                    $programs[$f['id']][$pc] = $project[$code]['program_name'];
                }
            }
        }

        return ['projects' => $projects, 'project' => $project, 'programs' => $programs];
    }

    /** @return array<string, array{rc_id: string, rc_code: string, rc_name: string, parent: string, type: string}> every RC, by rc_id */
    private function rcMap(): array
    {
        $map = [];
        foreach (App\ExecuteRows("SELECT rc_id, rc_code, rc_name, COALESCE(parent_rc_id, '') AS parent, LOWER(TRIM(COALESCE(office_type, ''))) AS type FROM {$this->tableRc}", 'DB') ?: [] as $r) {
            $map[(string) $r['rc_id']] = ['rc_id' => (string) $r['rc_id'], 'rc_code' => (string) $r['rc_code'], 'rc_name' => (string) $r['rc_name'], 'parent' => (string) $r['parent'], 'type' => (string) $r['type']];
        }

        return $map;
    }

    /**
     * The region an office belongs to, the way the COB tells them apart: a District Office → its Regional Office, a Regional Office → itself, any other RC → 'central' (Central Office).
     *
     * @param array<string, array> $rcs
     *
     * @return array{id: string, name: string, code: string}|null null for an RC that does not exist
     */
    private function regionOf(string $rcId, array $rcs): ?array
    {
        $rc = $rcs[$rcId] ?? null;
        if ($rc === null) {
            return null;
        }
        if ($rc['type'] === 'district' && $rc['parent'] !== '' && isset($rcs[$rc['parent']])) {
            $rc = $rcs[$rc['parent']];

            return ['id' => $rc['rc_id'], 'name' => $rc['rc_name'], 'code' => $rc['rc_code']];
        }
        if ($rc['type'] === 'regional') {
            return ['id' => $rc['rc_id'], 'name' => $rc['rc_name'], 'code' => $rc['rc_code']];
        }

        return ['id' => 'central', 'name' => 'Central Office', 'code' => ''];
    }

    /**
     * The register: one row per fund of all three kinds (the page's tabs switch between them without asking again), cut by the filters.
     *
     * $p: fiscal_year (int, empty = every year), region_id (an RC id, or 'central'), program_code, project_code, search (reference / description / project / program), with_options (1 = also
     * return what the filters offer — the page asks for it once, when it opens).
     *
     * `rows` (newest first): { id, kind, kind_label, reference, description, fiscal_year, date, authority, base_amount, adjustments, released, obligated, disbursed, balance, utilization,
     * rfa_count, programs [{code, name}], projects [{code, name}], regions [{id, name}] }. `summary` and `counts` are per kind.
     * `options` (only with with_options, and of EVERY fund, not of the ones the filters leave): { fiscal_years, regions [{region_id, region_name}], programs [{program_code, program_name}],
     * projects [{project_code, project_name, program_code}] } — each project says its program, so the page can narrow the Project list to the Program picked. A region is on offer when a
     * fund is tied to it the way the rows are (so it is never an option that finds nothing), Central Office first, then by the region's code.
     *
     * @param array<string, mixed> $p
     *
     * @return array{success: bool, data?: array, message?: string, status?: int}
     */
    public function fetchList(array $p): array
    {
        try {
            $fy = isset($p['fiscal_year']) && $p['fiscal_year'] !== '' && is_numeric($p['fiscal_year']) ? (int) $p['fiscal_year'] : null;
            $regionId = trim((string) ($p['region_id'] ?? ''));
            $programCode = trim((string) ($p['program_code'] ?? ''));
            $projectCode = trim((string) ($p['project_code'] ?? ''));
            $search = mb_strtolower(trim((string) ($p['search'] ?? '')));
            $withOptions = filter_var($p['with_options'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $funds = $this->loadFunds();
            $ties = $this->ties($funds);

            // the filters that need nothing but what the fund is tied to: the (dearer) figures are only worked out for the funds that are left — unless the options are asked for, which
            // are those of every fund
            $passes = function (array $f) use ($fy, $projectCode, $programCode, $search, $ties): bool {
                $id = $f['id'];
                $codes = $ties['projects'][$id];
                if ($fy !== null && $f['fiscal_year'] !== $fy) {
                    return false;
                }
                if ($projectCode !== '' && !in_array($projectCode, $codes, true)) {
                    return false;
                }
                if ($programCode !== '' && !isset($ties['programs'][$id][$programCode])) {
                    return false;
                }
                if ($search !== '') {
                    $hay = [$f['reference'], $f['description'], self::KINDS[$f['kind']]];
                    foreach ($codes as $c) {
                        $hay[] = $c;
                        $hay[] = $ties['project'][$c]['name'] ?? '';
                    }
                    foreach ($ties['programs'][$id] as $c => $n) {
                        $hay[] = $c;
                        $hay[] = $n;
                    }

                    return mb_strpos(mb_strtolower(implode("\n", $hay)), $search) !== false;
                }

                return true;
            };
            $work = $withOptions ? $funds : array_values(array_filter($funds, $passes));

            $figures = (new StatusOfFundService())->fundFigures($work);
            $adjustments = (new SaroTransactionService())->authorityBySaro(array_column($work, 'id'));
            $rcs = $this->rcMap();

            $rows = [];
            $regionOptions = [];
            $counts = array_fill_keys(array_keys(self::KINDS), 0);
            $sum = array_fill_keys(array_keys(self::KINDS), ['count' => 0, 'authority' => 0.0, 'released' => 0.0, 'obligated' => 0.0, 'disbursed' => 0.0]);
            foreach ($work as $f) {
                $id = $f['id'];
                $fig = $figures[$id];

                // regions: the offices of its projects and of the RFAs / LAAs that drew on it
                $regions = [];
                $rcIds = $fig['rc_ids'];
                foreach ($ties['projects'][$id] as $c) {
                    if (($ties['project'][$c]['rc_id'] ?? '') !== '') {
                        $rcIds[] = $ties['project'][$c]['rc_id'];
                    }
                }
                foreach ($rcIds as $rcId) {
                    if ($r = $this->regionOf($rcId, $rcs)) {
                        $regions[$r['id']] = ['id' => $r['id'], 'name' => $r['name']];
                        $regionOptions[$r['id']] = ['region_id' => $r['id'], 'region_name' => $r['name'], 'rc_code' => $r['code']];
                    }
                }
                if (!$passes($f) || ($regionId !== '' && !isset($regions[$regionId]))) {
                    continue;
                }

                $adj = round((float) ($adjustments[$id] ?? 0), 2);
                $authority = round($f['amount'] + $adj, 2);
                $rows[] = [
                    'id' => $id,
                    'kind' => $f['kind'],
                    'kind_label' => self::KINDS[$f['kind']],
                    'reference' => $f['reference'],
                    'description' => $f['description'],
                    'fiscal_year' => $f['fiscal_year'],
                    'date' => $f['date'],
                    'authority' => $authority,
                    'base_amount' => $f['amount'],
                    'adjustments' => $adj,
                    'released' => $fig['released'],
                    'obligated' => $fig['obligated'],
                    'disbursed' => $fig['disbursed'],
                    'balance' => round($authority - $fig['obligated'], 2),
                    'utilization' => $authority > 0 ? round($fig['obligated'] / $authority * 100, 1) : null,
                    'rfa_count' => $fig['rfa_count'],
                    'programs' => array_map(static fn ($c, $n): array => ['code' => (string) $c, 'name' => $n !== '' ? $n : (string) $c], array_keys($ties['programs'][$id]), array_values($ties['programs'][$id])),
                    'projects' => array_map(fn (string $c): array => ['code' => $c, 'name' => ($ties['project'][$c]['name'] ?? '') !== '' ? $ties['project'][$c]['name'] : $c], $ties['projects'][$id]),
                    'regions' => array_values($regions),
                ];
                $counts[$f['kind']]++;
                $s = &$sum[$f['kind']];
                ++$s['count'];
                $s['authority'] += $authority;
                $s['released'] += $fig['released'];
                $s['obligated'] += $fig['obligated'];
                $s['disbursed'] += $fig['disbursed'];
                unset($s);
            }

            $summary = [];
            foreach ($sum as $k => $s) {
                $authority = round($s['authority'], 2);
                $obligated = round($s['obligated'], 2);
                $summary[$k] = [
                    'count' => $s['count'], 'authority' => $authority, 'released' => round($s['released'], 2), 'obligated' => $obligated, 'disbursed' => round($s['disbursed'], 2),
                    'balance' => round($authority - $obligated, 2), 'utilization' => $authority > 0 ? round($obligated / $authority * 100, 1) : null,
                ];
            }

            $data = ['rows' => $rows, 'counts' => $counts, 'summary' => $summary];
            if ($withOptions) {
                $data['options'] = $this->options($funds, $ties, $regionOptions);
            }

            return ['success' => true, 'data' => $data];
        } catch (\Throwable $e) {
            App\LogError('FundUtilizationService::fetchList '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the funds.', 'status' => 500];
        }
    }

    /**
     * What the filters offer, of every fund (see fetchList()).
     *
     * @param list<array>                                                                                                                  $funds
     * @param array{projects: array<int, list<string>>, project: array<string, array>, programs: array<int, array<string, string>>}       $ties
     * @param array<string, array{region_id: string, region_name: string, rc_code: string}>                                                $regions
     */
    private function options(array $funds, array $ties, array $regions): array
    {
        $years = array_values(array_unique(array_filter(array_column($funds, 'fiscal_year'), static fn ($y): bool => $y !== null)));
        rsort($years);

        $programs = [];
        $projects = [];
        foreach ($funds as $f) {
            foreach ($ties['programs'][$f['id']] as $code => $name) {
                $programs[$code] = ['program_code' => (string) $code, 'program_name' => $name !== '' ? $name : (string) $code];
            }
            foreach ($ties['projects'][$f['id']] as $code) {
                $p = $ties['project'][$code] ?? null;
                $projects[$code] = ['project_code' => $code, 'project_name' => $p && $p['name'] !== '' ? $p['name'] : $code, 'program_code' => $p['program_code'] ?? ''];
            }
        }
        uasort($regions, static fn (array $a, array $b): int => $a['region_id'] === 'central' ? -1 : ($b['region_id'] === 'central' ? 1 : strcmp($a['rc_code'], $b['rc_code'])));
        uasort($programs, static fn (array $a, array $b): int => strcasecmp($a['program_name'], $b['program_name']));
        uasort($projects, static fn (array $a, array $b): int => strcasecmp($a['project_name'], $b['project_name']));

        return [
            'fiscal_years' => $years,
            'regions' => array_values(array_map(static fn (array $r): array => ['region_id' => $r['region_id'], 'region_name' => $r['region_name']], $regions)),
            'programs' => array_values($programs),
            'projects' => array_values($projects),
        ];
    }
}
