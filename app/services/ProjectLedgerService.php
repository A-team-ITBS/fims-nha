<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Project Subsidiary Ledger — a system-generated subsidiary ledger per project: every POSTED General Ledger line that belongs to a
 * project, grouped by account, with a beginning balance, the postings of the fiscal year and the ending balance; rolled up
 * Program › Sub-Program › Region › Project (page app/pages/project-ledger-page.php, routes app/routes/project_ledger.php). Read-only.
 *
 * A posted GL line belongs to a project by exact links only:
 *   1. tagged    general_ledger.project_code = the project (the Infrastructure JEVs: WIP / CIP / transfer, migration 02/69); whole amount.
 *   2. by its DV the line's JEV (setup or payment) is of a DV whose rfa_allocation_ids cite Approved RFA / LAA blocks of the project;
 *                the line is split by the block's share of the DV (the ratio of ProjectCostingService::dvShareSql(), summed per project).
 *                Admin Fee DVs are left out (not project cost). Cancelled DVs are kept: their entry and its reversal net to zero.
 *   1b. same JEV the untagged lines of a standalone JEV (no DV) whose tagged lines are all of one project — e.g. the Accounts
 *                Payable credit of an Infrastructure recording JEV (only its WIP / CIP lines are tagged) — so the entry balances.
 *   A line that is tagged is never also taken through its DV (rule 1 wins), so nothing is counted twice.
 *   Standalone JEVs with no project_code (manual / adjusting entries) cannot be traced to a project and are not included.
 *
 * Beginning balance = the project's postings of the earlier fiscal years (fims.opening_balances is per account, not per project, so it is
 * not used). Amounts are signed debit − credit ("net"); an account's balance side follows its type (Asset / Expense = debit-normal).
 * Program, sub-program, region and the project's name come from ProjectCostingService::projectRows() (the Project Costing rules).
 */
class ProjectLedgerService
{
    private string $tGl  = 'fims.general_ledger';
    private string $tJev = 'fims.journal_entry_vouchers';
    private string $tCoa = 'fims.chart_of_accounts';

    private const DEBIT_NORMAL_TYPES = ['Asset', 'Expense'];

    private ProjectCostingService $pc;

    public function __construct()
    {
        $this->pc = new ProjectCostingService();
    }

    // ═══ Public API ═══════════════════════════════════════════════════════════════════════

    /** The filter drop-downs: fiscal years and books with project postings, programs and regions. */
    public function filters(): array
    {
        try {
            $years = App\ExecuteRows(
                "SELECT DISTINCT g.fiscal_yr AS y FROM {$this->tGl} g JOIN ({$this->linkSql()}) k ON k.gl_id = g.gl_id
                  WHERE g.fiscal_yr IS NOT NULL ORDER BY 1 DESC",
                'DB'
            ) ?: [];
            $books = App\ExecuteRows('SELECT book_id, name FROM fims.books ORDER BY book_id', 'DB') ?: [];
            $programs = $regions = [];
            foreach ($this->pc->projectRows([]) as $r) {
                if ($r['program_code'] !== '') {
                    $programs[$r['program_code']] = ['code' => $r['program_code'], 'name' => $r['program_name']];
                }
                $regions[$r['region_id']] = ['id' => $r['region_id'], 'name' => $r['region_name'], 'code' => $r['region_code']];
            }
            ksort($programs);
            uasort($regions, fn ($a, $b) => [$a['id'] === 'central' ? 0 : 1, $a['code'], $a['name']] <=> [$b['id'] === 'central' ? 0 : 1, $b['code'], $b['name']]);

            return ['success' => true, 'data' => [
                'fiscal_years' => array_map(fn ($r) => (int) $r['y'], $years),
                'books'        => array_map(fn ($b) => ['id' => (int) $b['book_id'], 'name' => (string) $b['name']], $books),
                'programs'     => array_values($programs),
                'regions'      => array_values($regions),
            ]];
        } catch (\Throwable $e) {
            return $this->failure('filters', $e);
        }
    }

    /**
     * The tree Program › Sub-Program › Region › Project; each project lists its accounts (beginning, debit, credit, ending — no lines).
     * Filters: fiscal_year (required — defaults to the latest year with postings), book_id, program_code, region_id, q, accounts (all | cost).
     */
    public function summary(array $filters): array
    {
        try {
            $f = $this->normalize($filters);
            if ($f['fiscal_year'] === null) {
                $f['fiscal_year'] = $this->latestYear();
            }
            $meta = $this->projectMeta($f);
            $rows = $f['fiscal_year'] === null || !$meta ? [] : $this->accountRows($f, array_keys($meta));

            $byProject = [];
            foreach ($rows as $r) {
                $byProject[(string) $r['project_code']][] = $this->accountNode($r);
            }
            $root = $this->node('total', '', '', 'TOTAL');
            foreach ($byProject as $code => $accounts) {
                $m = $meta[$code];
                $leaf = $this->node('project', $code, $code, $m['project_name']);
                $leaf['region_name'] = $m['region_name'];
                $leaf['office_name'] = $m['office_name'];
                $leaf['accounts'] = $accounts;
                foreach ($accounts as $a) {
                    $this->addInto($leaf, $a);
                }
                $pk = $m['program_code'] ?: '-';
                $sk = $m['sub_program_code'] ?: '-';
                $rk = $m['region_id'];
                $this->addInto($root, $leaf);
                $root['children'][$pk] ??= $this->node('program', $pk, $m['program_code'], $m['program_name'] ?: ($m['program_code'] ?: 'No program'));
                $this->addInto($root['children'][$pk], $leaf);
                $prog = &$root['children'][$pk];
                $prog['children'][$sk] ??= $this->node('sub_program', $sk, $m['sub_program_code'], $m['sub_program_name'] ?: ($m['sub_program_code'] ?: 'No sub-program'));
                $this->addInto($prog['children'][$sk], $leaf);
                $sub = &$prog['children'][$sk];
                $sub['children'][$rk] ??= $this->node('region', $rk, $m['region_code'], $m['region_name']);
                $this->addInto($sub['children'][$rk], $leaf);
                $sub['children'][$rk]['children'][$code] = $this->round($leaf);
                unset($prog, $sub);
            }
            $tree = $this->finish($root);
            $totals = $tree;
            unset($totals['children']);

            return ['success' => true, 'fiscal_year' => $f['fiscal_year'], 'data' => $tree['children'], 'totals' => $totals,
                    'project_count' => $totals['project_count']];
        } catch (\Throwable $e) {
            return $this->failure('summary', $e);
        }
    }

    /**
     * One project's ledger: its header (program, sub-program, region, office) and every account with its beginning balance, the
     * postings of the fiscal year (running balance) and the ending balance. Same filters as summary() except q / program / region.
     */
    public function project(string $code, array $filters): array
    {
        try {
            $code = trim($code);
            if ($code === '') {
                return ['success' => false, 'message' => 'Project code is required.', 'httpCode' => 400];
            }
            $f = $this->normalize($filters);
            $f['fiscal_year'] ??= $this->latestYear();
            $f['program_code'] = $f['region_id'] = $f['q'] = '';
            $f['only'] = $code;
            $meta = $this->projectMeta($f)[$code] ?? null;
            if ($meta === null) {
                return ['success' => false, 'message' => "Project {$code} was not found.", 'httpCode' => 404];
            }
            $accounts = [];
            if ($f['fiscal_year'] !== null) {
                foreach ($this->accountRows($f, [$code]) as $r) {
                    $accounts[(string) $r['account_code']] = $this->accountNode($r) + ['lines' => []];
                }
                foreach ($this->lineRows($f, $code) as $l) {
                    $ac = (string) $l['account_code'];
                    if (!isset($accounts[$ac])) {
                        continue;
                    }
                    $acc = &$accounts[$ac];
                    $d = round((float) $l['debit'], 2);
                    $c = round((float) $l['credit'], 2);
                    $prev = $acc['lines'] ? end($acc['lines'])['balance_net'] : $acc['beginning_net'];
                    $acc['lines'][] = [
                        'gl_id'        => (int) $l['gl_id'],
                        'posting_date' => $l['posting_date'],
                        'jev_id'       => $l['jev_id'] !== null ? (int) $l['jev_id'] : null,
                        'jev_no'       => (string) ($l['jev_no'] ?? ''),
                        'jev_type'     => (string) ($l['jev_type'] ?? ''),
                        'dv_id'        => $l['dv_id'] !== null ? (int) $l['dv_id'] : null,
                        'dv_no'        => (string) ($l['dv_no'] ?? ''),
                        'book'         => (string) ($l['book_name'] ?? ''),
                        'particulars'  => (string) ($l['particulars'] ?? ''),
                        'debit'        => $d,
                        'credit'       => $c,
                        'ratio'        => round((float) $l['ratio'], 6),
                        'link'         => (string) $l['link'],
                        'balance_net'  => round($prev + $d - $c, 2),
                    ];
                    unset($acc);
                }
            }
            $project = $this->node('project', $code, $code, $meta['project_name']);
            foreach ($accounts as $a) {
                $this->addInto($project, $a);
            }
            $project = $this->round($project);
            unset($project['children']);
            foreach (['program_code', 'program_name', 'sub_program_code', 'sub_program_name', 'region_name', 'office_name'] as $k) {
                $project[$k] = $meta[$k];
            }

            return ['success' => true, 'fiscal_year' => $f['fiscal_year'], 'data' => ['project' => $project, 'accounts' => array_values($accounts)]];
        } catch (\Throwable $e) {
            return $this->failure('project', $e);
        }
    }

    // ═══ SQL ══════════════════════════════════════════════════════════════════════════════

    /** (gl_id, project_code, ratio, link) for every posted GL line that belongs to a project — rule 1 (tagged) + rule 2 (by its DV). */
    private function linkSql(): string
    {
        return "SELECT g.gl_id, g.project_code, 1.0::numeric AS ratio, 'tagged' AS link
                  FROM {$this->tGl} g WHERE COALESCE(g.project_code, '') <> ''
                UNION ALL
                -- 1b. the other lines of a tagged standalone JEV (e.g. the Accounts Payable credit of an Infrastructure recording JEV:
                --     only its WIP / CIP lines are tagged), so the project's entry balances; only when all its tagged lines are of ONE project
                SELECT g.gl_id, t.project_code, 1.0::numeric AS ratio, 'jev' AS link
                  FROM {$this->tGl} g
                  JOIN {$this->tJev} j ON j.jev_id = g.jev_id AND j.dv_id IS NULL
                  JOIN (SELECT jev_id, MIN(project_code) AS project_code FROM {$this->tGl}
                         WHERE COALESCE(project_code, '') <> '' GROUP BY jev_id HAVING COUNT(DISTINCT project_code) = 1) t ON t.jev_id = g.jev_id
                 WHERE COALESCE(g.project_code, '') = ''
                UNION ALL
                SELECT g.gl_id, p.project_code, p.ratio, 'dv' AS link
                  FROM {$this->tGl} g
                  JOIN {$this->tJev} j ON j.jev_id = g.jev_id
                  JOIN (SELECT dv_id, project_code, SUM(ratio) AS ratio FROM ({$this->pc->dvShareSql(false)}) d
                         WHERE COALESCE(project_code, '') <> '' GROUP BY dv_id, project_code) p ON p.dv_id = j.dv_id
                 WHERE COALESCE(g.project_code, '') = ''";
    }

    /** The common WHERE on g (general_ledger) / k (link): the projects, the book and the accounts filter. */
    private function whereSql(array $f, array $codes): string
    {
        $w = ['k.project_code IN (' . implode(',', array_map(fn ($c) => $this->q((string) $c), $codes)) . ')'];
        if ($f['book_id'] !== null) {
            $w[] = 'g.book_id = ' . $f['book_id'];
        }
        if ($f['accounts'] === 'cost') {
            $w[] = $this->pc->costAccountSql('g.account_code');
        }

        return implode(' AND ', $w);
    }

    /** One row per (project, account): beginning (earlier years), debit / credit of the year. Rows that are all zero are dropped. */
    private function accountRows(array $f, array $codes): array
    {
        $fy = (int) $f['fiscal_year'];

        return App\ExecuteRows(
            "SELECT k.project_code, g.account_code, COALESCE(c.account_title, '') AS account_title, COALESCE(c.account_type, '') AS account_type,
                    ROUND(SUM(CASE WHEN g.fiscal_yr < {$fy} THEN (g.debit - g.credit) * k.ratio ELSE 0 END), 2) AS beginning_net,
                    ROUND(SUM(CASE WHEN g.fiscal_yr = {$fy} THEN g.debit * k.ratio ELSE 0 END), 2) AS debit,
                    ROUND(SUM(CASE WHEN g.fiscal_yr = {$fy} THEN g.credit * k.ratio ELSE 0 END), 2) AS credit,
                    COUNT(CASE WHEN g.fiscal_yr = {$fy} THEN 1 END) AS line_count
               FROM ({$this->linkSql()}) k
               JOIN {$this->tGl} g ON g.gl_id = k.gl_id
               LEFT JOIN {$this->tCoa} c ON c.account_code = g.account_code
              WHERE g.fiscal_yr <= {$fy} AND {$this->whereSql($f, $codes)}
              GROUP BY k.project_code, g.account_code, c.account_title, c.account_type
             HAVING COUNT(CASE WHEN g.fiscal_yr = {$fy} THEN 1 END) > 0
                 OR ABS(SUM(CASE WHEN g.fiscal_yr < {$fy} THEN (g.debit - g.credit) * k.ratio ELSE 0 END)) >= 0.005
              ORDER BY k.project_code, g.account_code",
            'DB'
        ) ?: [];
    }

    /** The year's postings of one project, oldest first, each split by its ratio. */
    private function lineRows(array $f, string $code): array
    {
        $fy = (int) $f['fiscal_year'];

        return App\ExecuteRows(
            "SELECT g.gl_id, g.account_code, TO_CHAR(g.posting_date, 'YYYY-MM-DD') AS posting_date, j.jev_id, j.jev_no, j.jev_type,
                    j.dv_id, dv.dv_no, bk.name AS book_name, k.ratio, k.link,
                    COALESCE(NULLIF(TRIM(g.description), ''), NULLIF(TRIM(j.particulars), ''), NULLIF(TRIM(dv.particulars), ''), '') AS particulars,
                    g.debit * k.ratio AS debit, g.credit * k.ratio AS credit
               FROM ({$this->linkSql()}) k
               JOIN {$this->tGl} g ON g.gl_id = k.gl_id
               JOIN {$this->tJev} j ON j.jev_id = g.jev_id
               LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = j.dv_id
               LEFT JOIN fims.books bk ON bk.book_id = g.book_id
              WHERE g.fiscal_yr = {$fy} AND {$this->whereSql($f, [$code])}
              ORDER BY g.account_code, g.posting_date, g.gl_id",
            'DB'
        ) ?: [];
    }

    private function latestYear(): ?int
    {
        $y = App\ExecuteRow(
            "SELECT MAX(g.fiscal_yr) AS y FROM {$this->tGl} g JOIN ({$this->linkSql()}) k ON k.gl_id = g.gl_id",
            'DB'
        );

        return !empty($y['y']) ? (int) $y['y'] : null;
    }

    /**
     * project_code → name, program, sub-program, region, office: the Project Costing rows (its program / region / q filters applied),
     * plus — when no program / region filter is set — projects that have postings but no costing row (named from fims.project).
     */
    private function projectMeta(array $f): array
    {
        $pcF = ['program_code' => $f['program_code'], 'region_id' => $f['region_id'], 'q' => $f['q']];
        if (isset($f['only'])) {
            $pcF['only'] = $f['only'];
        }
        $meta = [];
        foreach ($this->pc->projectRows($pcF) as $r) {
            $meta[(string) $r['project_code']] = $r;
        }
        if ($f['program_code'] === '' && $f['region_id'] === '') {
            $extra = App\ExecuteRows(
                "SELECT DISTINCT k.project_code, COALESCE(p.project_name, k.project_code) AS project_name, COALESCE(p.program_code, '') AS program_code,
                        COALESCE(pr.program_name, '') AS program_name, COALESCE(p.sub_program_code, '') AS sub_program_code,
                        COALESCE(sp.sub_program_name, '') AS sub_program_name
                   FROM ({$this->linkSql()}) k
                   LEFT JOIN fims.project p ON p.project_code = k.project_code
                   LEFT JOIN fims.program pr ON pr.program_code = p.program_code
                   LEFT JOIN fims.sub_program sp ON sp.sub_program_code = p.sub_program_code"
                    . (isset($f['only']) ? ' WHERE k.project_code = ' . $this->q($f['only']) : ''),
                'DB'
            ) ?: [];
            $q = mb_strtolower($f['q']);
            foreach ($extra as $r) {
                $c = (string) $r['project_code'];
                if (isset($meta[$c]) || ($q !== '' && !str_contains(mb_strtolower($c . ' ' . $r['project_name']), $q))) {
                    continue;
                }
                $meta[$c] = $r + ['region_id' => 'central', 'region_name' => 'Central Office', 'region_code' => '', 'office_name' => ''];
            }
        }

        return $meta;
    }

    // ═══ Tree ═════════════════════════════════════════════════════════════════════════════

    private function accountNode(array $r): array
    {
        $beg = (float) $r['beginning_net'];
        $d = (float) $r['debit'];
        $c = (float) $r['credit'];

        return [
            'type'          => 'account',
            'code'          => (string) $r['account_code'],
            'label'         => (string) $r['account_title'],
            'account_type'  => (string) $r['account_type'],
            'debit_normal'  => in_array($r['account_type'], self::DEBIT_NORMAL_TYPES, true),
            'beginning_net' => round($beg, 2),
            'debit'         => round($d, 2),
            'credit'        => round($c, 2),
            'ending_net'    => round($beg + $d - $c, 2),
            'line_count'    => (int) $r['line_count'],
        ];
    }

    private function node(string $type, string $key, string $code, string $label): array
    {
        return ['type' => $type, 'key' => $key, 'code' => $code, 'label' => $label, 'children' => [],
                'beginning_net' => 0.0, 'debit' => 0.0, 'credit' => 0.0, 'ending_net' => 0.0, 'project_count' => 0];
    }

    private function addInto(array &$n, array $r): void
    {
        foreach (['beginning_net', 'debit', 'credit', 'ending_net'] as $k) {
            $n[$k] += (float) $r[$k];
        }
        $n['project_count'] += $r['type'] === 'project' ? 1 : ($r['type'] === 'account' ? 0 : (int) $r['project_count']);
    }

    /** Sorts the children by code (then label), turns the maps into lists and rounds, depth first. */
    private function finish(array $n): array
    {
        if ($n['type'] !== 'project') {
            $kids = array_values($n['children']);
            usort($kids, fn ($a, $b) => [$a['code'] === '' ? 1 : 0, $a['code'], $a['label']] <=> [$b['code'] === '' ? 1 : 0, $b['code'], $b['label']]);
            $n['children'] = array_map(fn ($k) => $k['type'] === 'project' ? $k : $this->finish($k), $kids);
        }

        return $this->round($n);
    }

    private function round(array $n): array
    {
        foreach (['beginning_net', 'debit', 'credit', 'ending_net'] as $k) {
            $n[$k] = round((float) $n[$k], 2);
        }
        if ($n['type'] === 'project') {
            $n['project_count'] = 1;
            unset($n['children']);
        }

        return $n;
    }

    // ═══ Helpers ══════════════════════════════════════════════════════════════════════════

    private function normalize(array $f): array
    {
        $fy = (int) ($f['fiscal_year'] ?? 0);
        $book = (int) ($f['book_id'] ?? 0);

        return [
            'fiscal_year'  => $fy > 1900 ? $fy : null,
            'book_id'      => $book > 0 ? $book : null,
            'program_code' => trim((string) ($f['program_code'] ?? '')),
            'region_id'    => trim((string) ($f['region_id'] ?? '')),
            'q'            => trim((string) ($f['q'] ?? '')),
            'accounts'     => ($f['accounts'] ?? '') === 'cost' ? 'cost' : 'all',
        ];
    }

    private function q(string $s): string
    {
        return "'" . str_replace("'", "''", $s) . "'";
    }

    private function failure(string $what, \Throwable $e): array
    {
        App\LogError("ProjectLedgerService::{$what} " . $e->getMessage());

        return ['success' => false, 'message' => 'Could not load the project ledger.', 'httpCode' => 500];
    }
}
