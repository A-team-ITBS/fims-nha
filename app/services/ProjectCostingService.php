<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Project Costing — the financial cost accumulated per project, rolled up Program › Sub-Program › Region › Project
 * (page app/pages/project-costing-page.php, routes app/routes/project_costing.php). Read-only: nothing here writes.
 *
 * Per project:
 *   budget       the Revised Amount of the project's APPROVED budget lines (budget_line_items.revised_amount — the COB figure;
 *                "approved" is COB Monitoring's rule, APPROVED_LINE_SQL: a CO line once its request's CO side is submitted)
 *   rfa / laa    what the APPROVED, not-deleted RFAs / LAAs give the project: the requested amounts of their project blocks
 *                (fims.budget_allocation_project.line_transaction)
 *   released     the gross of the DVs paid on those RFAs that are RELEASED; in_process = every other live DV (not DRAFT /
 *                CANCELLED / REJECTED). A DV citing several RFAs / blocks is SPLIT by each block's share of the DV's blocks,
 *                so a multi-project RFA is never counted twice. Admin Fee DVs (admin_fee_id) are not project cost.
 *   gl_cost      the POSTED General Ledger cost: debit − credit on cost accounts (expenses 5-…, and assets 1-… except Cash 1-01 and
 *                Receivables 1-03, e.g. Work-in-Process 1-04-03-020) of (a) the JEVs of the project's DVs, split like the DV, and
 *                (b) the standalone JEVs whose GL rows carry the project (general_ledger.project_code — the infrastructure JEVs)
 *   physical_pct the accomplishment of the project's LATEST Statement of Work Accomplishment (IAR Infrastructure, the sum of its work
 *                items' % — each billing's statement is cumulative); null when there is none. A group weighs its projects by RFA / LAA.
 * Region = the project's RC (fims.project.rc_id), else the office of its first RFA / LAA, else the office that filed its budget
 * request; a district rolls up to its region, anything else is Central Office (the rule of CobService::regionOf()).
 */
class ProjectCostingService
{
    private string $tBap   = 'fims.budget_allocation_project';
    private string $tAlloc = 'fims.budget_allocation';
    private string $tDv    = 'fims.disbursement_vouchers';
    private string $tJev   = 'fims.journal_entry_vouchers';
    private string $tJevl  = 'fims.journal_entry_voucher_lines';
    private string $tGl    = 'fims.general_ledger';
    private string $tSwa   = 'fims.statement_work_accomplishments';
    private string $tStat  = 'fims.settings_status';

    private const AMOUNTS = ['budget', 'rfa', 'laa', 'rfa_laa', 'released', 'in_process', 'gl_cost'];

    /**
     * "An approved budget line" (aliases li = budget_line_items, br = budget_req, st = its settings_status) — the same
     * rule as CobService::conditions() / BudgetLineItemService::approvedConditions(), so Approved Budget here agrees
     * with COB Monitoring. A CO line (tied to a project) is approved once br.program_submitted_at is stamped: it has no
     * review chain, and br.status_id belongs to the COE side alone (it stays Draft on a CO-only request). A COE line
     * still needs br.status_id = Approved.
     */
    private const APPROVED_LINE_SQL = "(
                (li.budget_req_project_id IS NOT NULL AND br.program_submitted_at IS NOT NULL)
                OR (li.budget_req_project_id IS NULL AND st.status_for = 'budget_req' AND LOWER(st.name) = 'approved')
            )";

    // ═══ Public API ═══════════════════════════════════════════════════════════════════════

    /** The filter drop-downs: fiscal years, programs, regions that have project data. */
    public function filters(): array
    {
        try {
            $years = App\ExecuteRows(
                "SELECT DISTINCT y FROM (
                    SELECT a.fiscal_year AS y FROM {$this->blocksSql()} WHERE TRUE
                    UNION SELECT br.fiscal_yr FROM fims.budget_line_items li
                      JOIN fims.budget_req br ON br.budget_reference_number = li.budget_reference_number
                      JOIN {$this->tStat} st ON st.id = br.status_id
                     WHERE " . self::APPROVED_LINE_SQL . "
                 ) t WHERE y IS NOT NULL ORDER BY y DESC",
                'DB'
            ) ?: [];
            $rows = $this->projectRows([]);

            $programs = $regions = [];
            foreach ($rows as $r) {
                if ($r['program_code'] !== '') {
                    $programs[$r['program_code']] = ['code' => $r['program_code'], 'name' => $r['program_name']];
                }
                $regions[$r['region_id']] = ['id' => $r['region_id'], 'name' => $r['region_name'], 'code' => $r['region_code']];
            }
            ksort($programs);
            uasort($regions, fn ($a, $b) => [$a['id'] === 'central' ? 0 : 1, $a['code'], $a['name']] <=> [$b['id'] === 'central' ? 0 : 1, $b['code'], $b['name']]);

            return ['success' => true, 'data' => [
                'fiscal_years' => array_map(fn ($r) => (int) $r['y'], $years),
                'programs'     => array_values($programs),
                'regions'      => array_values($regions),
            ]];
        } catch (\Throwable $e) {
            return $this->failure('filters', $e);
        }
    }

    /** The tree Program › Sub-Program › Region › Project with every amount column, plus the grand totals. */
    public function summary(array $filters): array
    {
        try {
            $rows = $this->projectRows($this->normalize($filters));
            $tree = $this->buildTree($rows);
            $totals = $tree;
            unset($totals['children']);

            return ['success' => true, 'data' => $tree['children'], 'totals' => $totals, 'project_count' => count($rows)];
        } catch (\Throwable $e) {
            return $this->failure('summary', $e);
        }
    }

    /** One project in detail (the modal): its figures, RFA / LAA blocks, DVs, JEVs (with lines) and Statements of Work Accomplishment. */
    public function project(string $code, array $filters): array
    {
        try {
            $code = trim($code);
            if ($code === '') {
                return ['success' => false, 'message' => 'Project code is required.', 'httpCode' => 400];
            }
            $f = $this->normalize($filters);
            $f['only'] = $code;
            $rows = $this->projectRows($f);
            if (!$rows) {
                return ['success' => false, 'message' => "No costing data for project {$code}.", 'httpCode' => 404];
            }
            $row = $rows[0];
            $pc = $this->q($code);
            $fy = $f['fiscal_year'];

            // ── RFA / LAA blocks of the project, with what the DVs drew on each ──
            $allocs = App\ExecuteRows(
                "SELECT b.allocation_id, b.alloc_type, b.allocation_number, b.fiscal_year, b.created_at::date AS allocation_date,
                        COALESCE(rc.rc_name, b.requesting_rc_id, '') AS office, ROUND(SUM(b.amount), 2) AS amount,
                        ROUND(COALESCE((SELECT SUM(d.share) FROM ({$this->dvShareSql()}) d WHERE d.allocation_id = b.allocation_id AND d.project_code = {$pc}
                                          AND d.status NOT IN ('DRAFT')), 0), 2) AS used,
                        ROUND(COALESCE((SELECT SUM(d.share) FROM ({$this->dvShareSql()}) d WHERE d.allocation_id = b.allocation_id AND d.project_code = {$pc}
                                          AND d.status = 'RELEASED'), 0), 2) AS released
                   FROM ({$this->blockRowsSql()}) b
                   LEFT JOIN fims.responsibility_code rc ON rc.rc_id = b.requesting_rc_id
                  WHERE b.project_code = {$pc}" . ($fy ? " AND b.fiscal_year = {$fy}" : '') . "
                  GROUP BY b.allocation_id, b.alloc_type, b.allocation_number, b.fiscal_year, b.created_at, rc.rc_name, b.requesting_rc_id
                  ORDER BY b.fiscal_year DESC, b.allocation_number",
                'DB'
            ) ?: [];
            foreach ($allocs as &$a) {
                $a['balance'] = round((float) $a['amount'] - (float) $a['used'], 2);
            }
            unset($a);

            // ── DVs on those blocks (the project's share of each) ──
            $dvs = App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.dv_date, d.status, COALESCE(dv.claimant_name, '') AS payee, COALESCE(dv.particulars, '') AS particulars,
                        dv.gross_amount, dv.net_amount, ROUND(SUM(d.share), 2) AS project_share, dv.treasury_released_at AS released_at,
                        string_agg(DISTINCT d.allocation_number, ', ') AS rfa_numbers,
                        dv.is_billing   -- the DV form's Project billing voucher checkbox (alter_table 97), as on the Administration Fee page
                   FROM ({$this->dvShareSql()}) d JOIN {$this->tDv} dv ON dv.dv_id = d.dv_id
                  WHERE d.project_code = {$pc}" . ($fy ? " AND d.fiscal_year = {$fy}" : '') . "
                  GROUP BY dv.dv_id, d.status
                  ORDER BY dv.dv_date DESC NULLS LAST, dv.dv_no DESC",
                'DB'
            ) ?: [];

            // ── JEVs: those of the DVs, plus the standalone JEVs whose GL / lines carry the project ──
            $dvIds = array_map(fn ($d) => (int) $d['dv_id'], $dvs);
            $dvCond = $dvIds ? 'j.dv_id IN (' . implode(',', $dvIds) . ')' : 'FALSE';
            $jevs = App\ExecuteRows(
                "SELECT j.jev_id, j.jev_no, j.jev_date, COALESCE(j.jev_type, '') AS jev_type, COALESCE(st.name, '') AS status,
                        COALESCE(bk.name, '') AS book, j.total_debit, j.total_credit, j.posted_at, dv.dv_no, COALESCE(j.particulars, '') AS particulars
                   FROM {$this->tJev} j
                   LEFT JOIN {$this->tStat} st ON st.id = j.status_id
                   LEFT JOIN fims.books bk ON bk.book_id = j.book_id
                   LEFT JOIN {$this->tDv} dv ON dv.dv_id = j.dv_id
                  WHERE {$dvCond}
                     OR (j.dv_id IS NULL AND (EXISTS (SELECT 1 FROM {$this->tGl} g WHERE g.jev_id = j.jev_id AND g.project_code = {$pc})
                                           OR EXISTS (SELECT 1 FROM {$this->tJevl} l WHERE l.jev_id = j.jev_id AND l.project_code = {$pc})))
                  ORDER BY j.jev_date DESC NULLS LAST, j.jev_id DESC",
                'DB'
            ) ?: [];
            if ($jevs) {
                $ids = implode(',', array_map(fn ($j) => (int) $j['jev_id'], $jevs));
                $lines = App\ExecuteRows(
                    "SELECT l.jev_id, l.line_number, l.account_code, COALESCE(coa.account_title, '') AS account_title, l.debit, l.credit,
                            COALESCE(l.description, '') AS description
                       FROM {$this->tJevl} l LEFT JOIN fims.chart_of_accounts coa ON coa.account_code = l.account_code
                      WHERE l.jev_id IN ({$ids}) ORDER BY l.jev_id, l.line_number",
                    'DB'
                ) ?: [];
                $byJev = [];
                foreach ($lines as $l) {
                    $byJev[(int) $l['jev_id']][] = $l;
                }
                foreach ($jevs as &$j) {
                    $j['lines'] = $byJev[(int) $j['jev_id']] ?? [];
                }
                unset($j);
            }

            // ── Statements of Work Accomplishment on the project's RFAs ──
            $swas = [];
            $allocIds = array_values(array_unique(array_map(fn ($a) => (int) $a['allocation_id'], $allocs)));
            if ($allocIds) {
                $rowsSwa = App\ExecuteRows(
                    "SELECT s.swa_id, s.swa_number, s.allocation_id, a.allocation_number, COALESCE(s.contract, '') AS contract,
                            s.date_started, s.completion_date_revised, s.line_transaction
                       FROM {$this->tSwa} s LEFT JOIN {$this->tAlloc} a ON a.allocation_id = s.allocation_id
                      WHERE s.allocation_id IN (" . implode(',', $allocIds) . ') ORDER BY s.swa_id',
                    'DB'
                ) ?: [];
                foreach ($rowsSwa as $s) {
                    $items = $this->swaItems($s['line_transaction']);
                    unset($s['line_transaction']);
                    $s['items'] = $items;
                    $s['pct'] = InfraIarService::overallPct($items);
                    $swas[] = $s;
                }
            }

            return ['success' => true, 'data' => [
                'project'      => $this->publicRow($row),
                'allocations'  => $allocs,
                'dvs'          => $dvs,
                'jevs'         => $jevs,
                'swas'         => $swas,
            ]];
        } catch (\Throwable $e) {
            return $this->failure('project', $e);
        }
    }

    // ═══ The per-project figures ══════════════════════════════════════════════════════════

    /**
     * One row per project matching $f (fiscal_year, program_code, region_id, q; 'only' = one project code), with every figure.
     * Built from a handful of grouped queries keyed by project_code, merged here.
     */
    public function projectRows(array $f): array
    {
        $fy   = $f['fiscal_year'] ?? null;
        $only = isset($f['only']) ? ' = ' . $this->q($f['only']) : null;

        // the approved budget per project
        $budget = App\ExecuteRows(
            "SELECT brpj.project_code, MIN(br.rc_id) AS rc_id, MIN(brpg.program_code) AS program_code, MIN(brpg.sub_program_code) AS sub_program_code,
                    SUM(" . BudgetLineBalanceSql::revisedExpr('li') . ") AS budget
               FROM fims.budget_line_items li
               JOIN fims.budget_req br ON br.budget_reference_number = li.budget_reference_number
               JOIN {$this->tStat} st ON st.id = br.status_id
               JOIN fims.budget_req_project brpj ON brpj.budget_req_project_id = li.budget_req_project_id
               LEFT JOIN fims.budget_req_program brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
              WHERE " . self::APPROVED_LINE_SQL . " AND COALESCE(brpj.project_code, '') <> ''"
                . ($fy ? " AND br.fiscal_yr = {$fy}" : '') . ($only ? " AND brpj.project_code{$only}" : '') . '
              GROUP BY brpj.project_code',
            'DB'
        ) ?: [];

        // RFA / LAA per project (and the office of its first allocation, for the region)
        $alloc = App\ExecuteRows(
            "SELECT b.project_code, MIN(b.program_code) AS program_code, MIN(b.sub_program_code) AS sub_program_code,
                    (array_agg(b.requesting_rc_id ORDER BY b.allocation_id))[1] AS rc_id,
                    SUM(CASE WHEN b.alloc_type = 'RFA' THEN b.amount ELSE 0 END) AS rfa,
                    SUM(CASE WHEN b.alloc_type = 'LAA' THEN b.amount ELSE 0 END) AS laa,
                    COUNT(DISTINCT b.allocation_id) AS alloc_count
               FROM ({$this->blockRowsSql()}) b
              WHERE COALESCE(b.project_code, '') <> ''" . ($fy ? " AND b.fiscal_year = {$fy}" : '') . ($only ? " AND b.project_code{$only}" : '') . '
              GROUP BY b.project_code',
            'DB'
        ) ?: [];

        // DVs per project (the project's share of each)
        $dv = App\ExecuteRows(
            "SELECT d.project_code,
                    SUM(CASE WHEN d.status = 'RELEASED' THEN d.share ELSE 0 END) AS released,
                    SUM(CASE WHEN d.status NOT IN ('RELEASED', 'DRAFT') THEN d.share ELSE 0 END) AS in_process,
                    COUNT(DISTINCT CASE WHEN d.status <> 'DRAFT' THEN d.dv_id END) AS dv_count
               FROM ({$this->dvShareSql()}) d
              WHERE COALESCE(d.project_code, '') <> ''" . ($fy ? " AND d.fiscal_year = {$fy}" : '') . ($only ? " AND d.project_code{$only}" : '') . '
              GROUP BY d.project_code',
            'DB'
        ) ?: [];

        // posted GL cost per project: the DVs' JEVs (split like the DV) + the standalone JEVs that carry the project
        $cost = $this->costAccountSql('g.account_code');
        $gl = App\ExecuteRows(
            "SELECT project_code, SUM(amt) AS gl_cost FROM (
                SELECT d.project_code, (g.debit - g.credit) * d.ratio AS amt
                  FROM ({$this->dvShareSql()}) d
                  JOIN {$this->tJev} j ON j.dv_id = d.dv_id
                  JOIN {$this->tGl} g ON g.jev_id = j.jev_id
                 WHERE {$cost}" . ($fy ? " AND d.fiscal_year = {$fy}" : '') . "
                UNION ALL
                SELECT g.project_code, g.debit - g.credit
                  FROM {$this->tGl} g JOIN {$this->tJev} j ON j.jev_id = g.jev_id
                 WHERE j.dv_id IS NULL AND COALESCE(g.project_code, '') <> '' AND {$cost}" . ($fy ? " AND g.fiscal_yr = {$fy}" : '') . "
             ) t WHERE COALESCE(project_code, '') <> ''" . ($only ? " AND project_code{$only}" : '') . '
             GROUP BY project_code',
            'DB'
        ) ?: [];

        // physical accomplishment: the project's LATEST SWA (each billing's Statement of Work Accomplishment is cumulative)
        $swa = App\ExecuteRows(
            "SELECT DISTINCT ON (b.project_code) b.project_code, s.line_transaction
               FROM ({$this->blockRowsSql()}) b JOIN {$this->tSwa} s ON s.allocation_id = b.allocation_id
              WHERE COALESCE(b.project_code, '') <> ''" . ($fy ? " AND b.fiscal_year = {$fy}" : '') . ($only ? " AND b.project_code{$only}" : '') . "
              ORDER BY b.project_code, s.date_started DESC NULLS LAST, s.swa_id DESC",
            'DB'
        ) ?: [];

        // ── merge ──
        $p = [];
        $at = function (string $code) use (&$p) {
            if (!isset($p[$code])) {
                $p[$code] = ['project_code' => $code, 'budget' => 0.0, 'rfa' => 0.0, 'laa' => 0.0, 'released' => 0.0, 'in_process' => 0.0,
                             'gl_cost' => 0.0, 'dv_count' => 0, 'alloc_count' => 0, 'phys_w' => 0.0, 'phys_base' => 0.0,
                             '_prog' => '', '_sub' => '', '_rc_alloc' => '', '_rc_budget' => ''];
            }

            return $code;
        };
        foreach ($budget as $r) {
            $c = $at((string) $r['project_code']);
            $p[$c]['budget'] = (float) $r['budget'];
            $p[$c]['_rc_budget'] = (string) ($r['rc_id'] ?? '');
            $p[$c]['_prog'] = $p[$c]['_prog'] ?: (string) ($r['program_code'] ?? '');
            $p[$c]['_sub'] = $p[$c]['_sub'] ?: (string) ($r['sub_program_code'] ?? '');
        }
        foreach ($alloc as $r) {
            $c = $at((string) $r['project_code']);
            $p[$c]['rfa'] = (float) $r['rfa'];
            $p[$c]['laa'] = (float) $r['laa'];
            $p[$c]['alloc_count'] = (int) $r['alloc_count'];
            $p[$c]['_rc_alloc'] = (string) ($r['rc_id'] ?? '');
            $p[$c]['_prog'] = $p[$c]['_prog'] ?: (string) ($r['program_code'] ?? '');
            $p[$c]['_sub'] = $p[$c]['_sub'] ?: (string) ($r['sub_program_code'] ?? '');
        }
        foreach ($dv as $r) {
            $c = $at((string) $r['project_code']);
            $p[$c]['released'] = (float) $r['released'];
            $p[$c]['in_process'] = (float) $r['in_process'];
            $p[$c]['dv_count'] = (int) $r['dv_count'];
        }
        foreach ($gl as $r) {
            $c = $at((string) $r['project_code']);
            $p[$c]['gl_cost'] = (float) $r['gl_cost'];
        }
        foreach ($swa as $r) {
            $c = $at((string) $r['project_code']);
            $p[$c]['phys_pct'] = InfraIarService::overallPct($this->swaItems($r['line_transaction']));
        }
        // a group's physical % weighs each project by its RFA / LAA (else its budget, else 1)
        foreach ($p as &$r) {
            if (isset($r['phys_pct'])) {
                $w = ($r['rfa'] + $r['laa']) ?: ($r['budget'] ?: 1.0);
                $r['phys_w'] = $r['phys_pct'] * $w;
                $r['phys_base'] = $w;
            }
            unset($r['phys_pct']);
        }
        unset($r);
        if (!$p) {
            return [];
        }

        // names, program / sub-program, region
        $codes = implode(',', array_map(fn ($c) => $this->q((string) $c), array_keys($p)));
        $projects = [];
        foreach (App\ExecuteRows("SELECT project_code, project_name, program_code, sub_program_code, rc_id FROM fims.project WHERE project_code IN ({$codes})", 'DB') ?: [] as $r) {
            $projects[(string) $r['project_code']] = $r;
        }
        $programs = $this->nameMap('SELECT program_code AS k, program_name AS v FROM fims.program');
        $subs     = $this->nameMap('SELECT sub_program_code AS k, sub_program_name AS v FROM fims.sub_program');
        $rcs = [];
        foreach (App\ExecuteRows('SELECT rc_id, rc_code, rc_name, parent_rc_id, office_type FROM fims.responsibility_code', 'DB') ?: [] as $r) {
            $rcs[(string) $r['rc_id']] = $r;
        }

        $out = [];
        $q = mb_strtolower($f['q'] ?? '');
        foreach ($p as $code => $r) {
            $pj = $projects[$code] ?? [];
            $prog = (string) ($pj['program_code'] ?? '') ?: $r['_prog'];
            $sub = (string) ($pj['sub_program_code'] ?? '') ?: $r['_sub'];
            $rcId = (string) ($pj['rc_id'] ?? '') ?: ($r['_rc_alloc'] ?: $r['_rc_budget']);
            [$regionId, $regionName, $regionCode] = $this->regionOf($rcs, $rcId);
            $row = $r + [
                'project_name'     => (string) ($pj['project_name'] ?? $code),
                'program_code'     => $prog,
                'program_name'     => $programs[$prog] ?? '',
                'sub_program_code' => $sub,
                'sub_program_name' => $subs[$sub] ?? '',
                'rc_id'            => $rcId,
                'office_name'      => (string) ($rcs[$rcId]['rc_name'] ?? ''),
                'region_id'        => $regionId,
                'region_name'      => $regionName,
                'region_code'      => $regionCode,
            ];
            $row['rfa_laa'] = $row['rfa'] + $row['laa'];
            if (!empty($f['program_code']) && $prog !== $f['program_code']) {
                continue;
            }
            if (!empty($f['region_id']) && $regionId !== $f['region_id']) {
                continue;
            }
            if ($q !== '' && !str_contains(mb_strtolower($code . ' ' . $row['project_name']), $q)) {
                continue;
            }
            $out[] = $row;
        }
        usort($out, fn ($a, $b) => [$a['program_code'], $a['sub_program_code'], $a['region_code'], $a['project_code']]
                                <=> [$b['program_code'], $b['sub_program_code'], $b['region_code'], $b['project_code']]);

        return $out;
    }

    // ═══ SQL building blocks ══════════════════════════════════════════════════════════════

    /** FROM clause of the approved, not-deleted RFA / LAA blocks (aliases bap, a). */
    private function blocksSql(): string
    {
        return "{$this->tBap} bap JOIN {$this->tAlloc} a ON a.allocation_id = bap.allocation_id AND a.deleted_at IS NULL
                AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
                AND a.status_id = (SELECT id FROM {$this->tStat} WHERE status_for = 'budget_allocation' AND name = 'Approved' LIMIT 1)
                AND bap.deleted_at IS NULL";
    }

    /** One row per approved RFA / LAA project block: its allocation, project and amount (the requested amounts of its lines). */
    public function blockRowsSql(): string
    {
        return "SELECT bap.budget_allocation_project_id AS bap_id, bap.allocation_id, UPPER(a.allocation_type) AS alloc_type, a.allocation_number,
                       a.fiscal_year, a.requesting_rc_id, a.created_at, bap.project_code, bap.program_code, bap.sub_program_code,
                       COALESCE((SELECT SUM(CASE
                                    WHEN jsonb_typeof(ln.value->'requested_amount') = 'number' THEN (ln.value->>'requested_amount')::numeric
                                    WHEN jsonb_typeof(ln.value->'requested_amount') = 'string'
                                         AND REPLACE(ln.value->>'requested_amount', ',', '') ~ '^-?[0-9]+([.][0-9]+)?$'
                                      THEN REPLACE(ln.value->>'requested_amount', ',', '')::numeric
                                    ELSE 0 END)
                                   FROM jsonb_array_elements(CASE jsonb_typeof(bap.line_transaction)
                                            WHEN 'array' THEN bap.line_transaction
                                            WHEN 'object' THEN jsonb_build_array(bap.line_transaction)
                                            ELSE '[]'::jsonb END) AS ln(value)
                                  WHERE jsonb_typeof(ln.value) = 'object'), 0) AS amount
                  FROM {$this->blocksSql()}";
    }

    /**
     * One row per (live DV, block of an RFA / LAA it cites): ratio = the block's share of all the DV's blocks (by amount; equal shares
     * when they are all 0), share = gross × ratio. Admin Fee DVs are left out; so are CANCELLED and REJECTED DVs unless $liveOnly
     * is false (the Project Subsidiary Ledger keeps them: a cancelled DV's posted entry and its reversal net to zero). Status is upper-cased.
     */
    public function dvShareSql(bool $liveOnly = true): string
    {
        return "SELECT x.*, x.gross_amount * x.ratio AS share FROM (
                    SELECT dv.dv_id, dv.gross_amount, UPPER(COALESCE(st.name, '')) AS status, b.bap_id, b.allocation_id, b.allocation_number,
                           b.fiscal_year, b.project_code,
                           COALESCE(b.amount / NULLIF(SUM(b.amount) OVER (PARTITION BY dv.dv_id), 0), 1.0 / COUNT(*) OVER (PARTITION BY dv.dv_id)) AS ratio
                      FROM {$this->tDv} dv
                      JOIN {$this->tStat} st ON st.id = dv.status_id
                      JOIN ({$this->blockRowsSql()}) b ON b.allocation_id = ANY(dv.rfa_allocation_ids)
                     WHERE dv.admin_fee_id IS NULL" . ($liveOnly ? " AND UPPER(COALESCE(st.name, '')) NOT IN ('CANCELLED', 'REJECTED')" : '') . "
                ) x";
    }

    /** Cost accounts: expenses (5-…) and assets other than Cash (1-01) and Receivables (1-03). */
    public function costAccountSql(string $col): string
    {
        return "({$col} LIKE '5-%' OR ({$col} LIKE '1-%' AND {$col} NOT LIKE '1-01-%' AND {$col} NOT LIKE '1-03-%'))";
    }

    // ═══ Tree ═════════════════════════════════════════════════════════════════════════════

    /** Program › Sub-Program › Region › Project, every level summing its children. */
    private function buildTree(array $rows): array
    {
        $root = $this->node('total', '', '', 'TOTAL');
        foreach ($rows as $r) {
            $pk = $r['program_code'] ?: '-';
            $sk = $r['sub_program_code'] ?: '-';
            $rk = $r['region_id'];
            $this->addInto($root, $r);
            $root['children'][$pk] ??= $this->node('program', $pk, $r['program_code'], $r['program_name'] ?: ($r['program_code'] ?: 'No program'));
            $this->addInto($root['children'][$pk], $r);
            $prog = &$root['children'][$pk];
            $prog['children'][$sk] ??= $this->node('sub_program', $sk, $r['sub_program_code'], $r['sub_program_name'] ?: ($r['sub_program_code'] ?: 'No sub-program'));
            $this->addInto($prog['children'][$sk], $r);
            $sub = &$prog['children'][$sk];
            $sub['children'][$rk] ??= $this->node('region', $rk, $r['region_code'], $r['region_name']);
            $this->addInto($sub['children'][$rk], $r);

            $leaf = $this->node('project', $r['project_code'], $r['project_code'], $r['project_name']);
            $this->addInto($leaf, $r);
            $leaf['region_name'] = $r['region_name'];
            $leaf['office_name'] = $r['office_name'];
            $leaf['dv_count'] = $r['dv_count'];
            $leaf['alloc_count'] = $r['alloc_count'];
            $sub['children'][$rk]['children'][$r['project_code']] = $this->publicNode($leaf, false);
            unset($prog, $sub);
        }

        return $this->finish($root);
    }

    private function node(string $type, string $key, string $code, string $label): array
    {
        return ['type' => $type, 'key' => $key, 'code' => $code, 'label' => $label, 'children' => [],
                'budget' => 0.0, 'rfa' => 0.0, 'laa' => 0.0, 'rfa_laa' => 0.0, 'released' => 0.0, 'in_process' => 0.0, 'gl_cost' => 0.0,
                'phys_w' => 0.0, 'phys_base' => 0.0, 'project_count' => 0];
    }

    private function addInto(array &$n, array $r): void
    {
        foreach (self::AMOUNTS as $k) {
            $n[$k] += (float) $r[$k];
        }
        $n['phys_w'] += $r['phys_w'];
        $n['phys_base'] += $r['phys_base'];
        $n['project_count']++;
    }

    /** Sorts children (by code, then label), turns the child maps into lists and adds the two percentages, depth first. */
    private function finish(array $n): array
    {
        if ($n['type'] !== 'project') {
            $kids = array_values($n['children']);
            usort($kids, fn ($a, $b) => [$a['code'] === '' ? 1 : 0, $a['code'], $a['label']] <=> [$b['code'] === '' ? 1 : 0, $b['code'], $b['label']]);
            $n['children'] = array_map(fn ($k) => $k['type'] === 'project' ? $k : $this->finish($k), $kids);
        }

        return $this->publicNode($n, false);
    }

    /** Rounds the amounts, adds physical_pct (% Accomplishment), drops the weighting helpers. */
    private function publicNode(array $n, bool $leafOrTotal): array
    {
        foreach (self::AMOUNTS as $k) {
            $n[$k] = round((float) $n[$k], 2);
        }
        $n['physical_pct'] = ($n['phys_base'] ?? 0) > 0 ? round($n['phys_w'] / $n['phys_base'], 2) : null;
        unset($n['phys_w'], $n['phys_base']);
        if ($leafOrTotal && $n['type'] === 'total') {
            unset($n['children']);
        }

        return $n;
    }

    /** A project row for the modal header. */
    private function publicRow(array $r): array
    {
        $n = $this->node('project', $r['project_code'], $r['project_code'], $r['project_name']);
        $this->addInto($n, $r);
        $n = $this->publicNode($n, true);
        unset($n['children']);
        foreach (['program_code', 'program_name', 'sub_program_code', 'sub_program_name', 'region_name', 'office_name', 'dv_count', 'alloc_count'] as $k) {
            $n[$k] = $r[$k];
        }

        return $n;
    }

    // ═══ Helpers ══════════════════════════════════════════════════════════════════════════

    /** [region key (its rc_id, or 'central'), name, rc_code] — district → its parent region, regional → itself, else Central Office. */
    private function regionOf(array $rcs, string $rcId): array
    {
        $rc = $rcs[$rcId] ?? null;
        $type = strtolower(trim((string) ($rc['office_type'] ?? '')));
        if ($rc && $type === 'district' && !empty($rc['parent_rc_id'])) {
            $prc = $rcs[(string) $rc['parent_rc_id']] ?? [];

            return [(string) $rc['parent_rc_id'], (string) ($prc['rc_name'] ?? $rc['parent_rc_id']), (string) ($prc['rc_code'] ?? '')];
        }
        if ($rc && $type === 'regional') {
            return [$rcId, (string) ($rc['rc_name'] ?? $rcId), (string) ($rc['rc_code'] ?? '')];
        }

        return ['central', 'Central Office', ''];
    }

    /** The work items of an SWA's line_transaction ([{items:[…]}] or {items:[…]}). */
    private function swaItems($json): array
    {
        $lt = is_string($json) ? json_decode($json, true) : $json;
        if (!is_array($lt)) {
            return [];
        }
        $first = array_is_list($lt) ? ($lt[0] ?? []) : $lt;
        $items = is_array($first['items'] ?? null) ? $first['items'] : [];

        return array_values(array_filter($items, 'is_array'));
    }

    private function nameMap(string $sql): array
    {
        $m = [];
        foreach (App\ExecuteRows($sql, 'DB') ?: [] as $r) {
            $m[(string) $r['k']] = (string) $r['v'];
        }

        return $m;
    }

    private function normalize(array $f): array
    {
        $fy = (int) ($f['fiscal_year'] ?? 0);

        return [
            'fiscal_year'  => $fy > 1900 ? $fy : null,
            'program_code' => trim((string) ($f['program_code'] ?? '')),
            'region_id'    => trim((string) ($f['region_id'] ?? '')),
            'q'            => trim((string) ($f['q'] ?? '')),
        ];
    }

    private function q(string $s): string
    {
        return "'" . str_replace("'", "''", $s) . "'";
    }

    private function failure(string $what, \Throwable $e): array
    {
        App\LogError("ProjectCostingService::{$what} " . $e->getMessage());

        return ['success' => false, 'message' => 'Could not load the project costing data.', 'httpCode' => 500];
    }
}
