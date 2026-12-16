<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Income and Expense Monitoring — GL-based revenue, expenses and surplus / (deficit) per office (the departmental books: the 17
 * regional offices and the head-office staff departments) and per book, plus the consolidated total
 * (page app/pages/income-expense-monitoring-page.php, routes app/routes/income_expense_monitoring.php). Read-only: nothing here writes.
 *
 * Source: the POSTED General Ledger (fims.general_ledger) only — the same rules as IncomeStatementService, so the two agree:
 *   revenue   accounts 4-… except Subsidy Income (group 4-03): credit − debit
 *   subsidy   group 4-03 (Assistance and Subsidy): credit − debit
 *   expenses  accounts 5-…: debit − credit
 *   surplus   revenue + subsidy − expenses (= the Income Statement's Surplus / (Deficit) After Subsidy); before subsidy = revenue − expenses
 *   The year's Closing Entry (a CLOSING JEV) is left out, otherwise a closed year would read zero. A reversal's offsetting GL rows stay
 *   in, so a reversed JEV nets to zero.
 * Office = general_ledger.rc_id (posting copies it from the JEV line). fims.responsibility_code gives the tree: a district rolls up to
 * its regional office, a department to its group; regional offices go under "Regional Offices", everything else under the head
 * office. A GL line with no rc_id is counted in the totals and books, and shown as "No office on the entry".
 * Book = general_ledger.book_id (fims.books: Main Office, CISFA, NGC, MPLC / PPMO).
 * Not posted yet (pending): the revenue / expense lines of JEVs that are not POSTED or REVERSED — shown as a note, never in the figures.
 */
class IncomeExpenseMonitoringService
{
    private string $tGl   = 'fims.general_ledger';
    private string $tCoa  = 'fims.chart_of_accounts';
    private string $tRc   = 'fims.responsibility_code';
    private string $tJev  = 'fims.journal_entry_vouchers';
    private string $tJevl = 'fims.journal_entry_voucher_lines';
    private string $tStat = 'fims.settings_status';

    private const SUBSIDY_GROUP = '4-03';
    private const AMOUNTS = ['revenue', 'subsidy', 'expenses'];
    private const NONE = '__none';   // the scope / key of GL lines with no rc_id
    private const NOT_CLOSING_SQL = "NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers cj WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')";

    // ═══ Public API ═══════════════════════════════════════════════════════════════════════

    /** The filter drop-downs: the fiscal years with posted revenue / expense (and the current year), the books. */
    public function filters(): array
    {
        try {
            $years = App\ExecuteRows(
                "SELECT DISTINCT {$this->yearSql()} AS y FROM {$this->tGl} g WHERE {$this->classSql()} IN ('4', '5') ORDER BY 1 DESC",
                'DB'
            ) ?: [];
            $years = array_map(fn ($r) => (int) $r['y'], $years);
            if (!in_array((int) date('Y'), $years, true)) {
                $years[] = (int) date('Y');
                rsort($years);
            }

            return ['success' => true, 'data' => ['fiscal_years' => $years, 'books' => $this->books()]];
        } catch (\Throwable $e) {
            return $this->failure('filters', $e);
        }
    }

    /**
     * The figures of the period: the office tree (sections Head Office / Regional Offices, then No office on the entry), the books, the
     * consolidated totals and what is not posted yet.
     */
    public function summary(array $filters): array
    {
        try {
            $f = $this->normalize($filters);
            $where = $this->glWhere($f);

            $byRc = [];
            foreach (App\ExecuteRows(
                "SELECT NULLIF(TRIM(g.rc_id), '') AS rc_id, {$this->amountsSql()}
                 FROM {$this->tGl} g WHERE {$where} GROUP BY 1",
                'DB'
            ) ?: [] as $r) {
                $byRc[$r['rc_id'] ?? self::NONE] = $this->amounts($r);
            }

            $byBook = [];
            foreach (App\ExecuteRows(
                "SELECT g.book_id, {$this->amountsSql()} FROM {$this->tGl} g WHERE {$where} GROUP BY 1",
                'DB'
            ) ?: [] as $r) {
                $byBook[$r['book_id'] === null ? self::NONE : (int) $r['book_id']] = $this->amounts($r);
            }

            $offices = $this->officeTree($byRc);
            $books = [];
            foreach ($this->books() as $b) {
                if ($f['book_id'] !== null && $b['id'] !== $f['book_id']) {
                    continue;
                }
                $books[] = ['type' => 'book', 'key' => (string) $b['id'], 'code' => $b['code'], 'label' => $b['name']] + $this->finish($byBook[$b['id']] ?? $this->zero());
            }
            if (isset($byBook[self::NONE])) {
                $books[] = ['type' => 'book', 'key' => self::NONE, 'code' => '', 'label' => 'No book on the entry'] + $this->finish($byBook[self::NONE]);
            }

            $totals = $this->zero();
            foreach ($byBook as $a) {
                $totals = $this->add($totals, $a);
            }

            return ['success' => true, 'data' => [
                'period'     => $f,
                'offices'    => $offices,
                'books'      => $books,
                'totals'     => $this->finish($totals),
                'unassigned' => $this->finish($byRc[self::NONE] ?? $this->zero()),
                'pending'    => $this->pending($f),
                'closing'    => $this->closingJevs($f),
            ]];
        } catch (\Throwable $e) {
            return $this->failure('summary', $e);
        }
    }

    /**
     * One office / book / everything, for the detail window: its revenue and expense accounts (with their chart group) and its JEVs.
     * $scope: 'all' · 'rc:<rc_id>' (the office and every office under it) · 'own:<rc_id>' (that office alone) · '__none' (no office)
     * · 'book:<book_id>' · 'book:__none'.
     */
    public function detail(array $filters, string $scope): array
    {
        try {
            $f = $this->normalize($filters);
            [$cond, $label] = $this->scopeSql($scope);
            if ($cond === null) {
                return ['success' => false, 'message' => 'Unknown office or book.', 'httpCode' => 404];
            }
            $where = $this->glWhere($f) . ' AND ' . $cond;

            $accounts = App\ExecuteRows(
                "SELECT g.account_code, MAX(c.account_title) AS account_title, LEFT(g.account_code, 4) AS group_code,
                        MAX(grp.account_title) AS group_title, {$this->amountsSql()}
                 FROM {$this->tGl} g
                 LEFT JOIN {$this->tCoa} c   ON c.account_code = g.account_code
                 LEFT JOIN {$this->tCoa} grp ON grp.account_code = LEFT(g.account_code, 4)
                 WHERE {$where}
                 GROUP BY g.account_code
                 ORDER BY g.account_code",
                'DB'
            ) ?: [];
            $accounts = array_map(function ($r) {
                $a = $this->amounts($r);
                $kind = $this->kindOf($r['account_code']);

                return [
                    'account_code'  => $r['account_code'],
                    'account_title' => $r['account_title'] ?? '',
                    'group_code'    => $r['group_code'],
                    'group_title'   => $r['group_title'] ?? '',
                    'kind'          => $kind,
                    'amount'        => $a[$kind],
                    'lines'         => $a['lines'],
                ];
            }, $accounts);

            $jevs = App\ExecuteRows(
                "SELECT g.jev_id, j.jev_no, MIN(g.posting_date) AS posting_date, j.jev_type, j.particulars, j.dv_id, STRING_AGG(DISTINCT b.name, ', ') AS book_name,
                        STRING_AGG(DISTINCT NULLIF(TRIM(g.rc_id), ''), ', ') AS rc_ids, st.name AS status, {$this->amountsSql()}
                 FROM {$this->tGl} g
                 LEFT JOIN {$this->tJev} j        ON j.jev_id = g.jev_id
                 LEFT JOIN {$this->tStat} st      ON st.id = j.status_id
                 LEFT JOIN fims.books b           ON b.book_id = g.book_id
                 WHERE {$where}
                 GROUP BY g.jev_id, j.jev_no, j.jev_type, j.particulars, j.dv_id, st.name
                 ORDER BY MIN(g.posting_date) DESC, j.jev_no DESC
                 LIMIT 501",
                'DB'
            ) ?: [];
            $more = count($jevs) > 500;
            $jevs = array_map(fn ($r) => [
                'jev_id'       => (int) $r['jev_id'],
                'jev_no'       => $r['jev_no'],
                'posting_date' => $r['posting_date'],
                'jev_type'     => $r['jev_type'],
                'particulars'  => $r['particulars'],
                'dv_id'        => $r['dv_id'] !== null ? (int) $r['dv_id'] : null,
                'book_name'    => $r['book_name'],
                'rc_ids'       => $r['rc_ids'],
                'status'       => $r['status'],
            ] + $this->finish($this->amounts($r)), array_slice($jevs, 0, 500));

            $totals = $this->zero();
            foreach ($accounts as $a) {
                $totals[$a['kind']] += $a['amount'];
                $totals['lines'] += $a['lines'];
            }

            return ['success' => true, 'data' => [
                'scope'    => $scope,
                'label'    => $label,
                'period'   => $f,
                'totals'   => $this->finish($totals),
                'accounts' => $accounts,
                'jevs'     => $jevs,
                'jevs_more' => $more,
            ]];
        } catch (\Throwable $e) {
            return $this->failure('detail', $e);
        }
    }

    // ═══ SQL pieces ═══════════════════════════════════════════════════════════════════════

    private function yearSql(): string
    {
        return 'COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int)';
    }

    private function classSql(): string
    {
        return "LEFT(LTRIM(g.account_code, '0'), 1)";
    }

    /** The GL rows of the period: revenue / expense accounts, the fiscal year, the months, the book; no Closing Entry. */
    private function glWhere(array $f): string
    {
        return "{$this->classSql()} IN ('4', '5')
                AND {$this->yearSql()} = {$f['fiscal_year']}
                AND EXTRACT(MONTH FROM g.posting_date) BETWEEN {$f['month_from']} AND {$f['month_to']}"
            . ($f['book_id'] !== null ? ' AND g.book_id = ' . $f['book_id'] : '')
            . ' AND ' . self::NOT_CLOSING_SQL;
    }

    /** revenue / subsidy / expenses / lines / jevs of the grouped GL rows (alias g). */
    private function amountsSql(string $a = 'g'): string
    {
        $cls = "LEFT(LTRIM({$a}.account_code, '0'), 1)";
        $sub = "LEFT({$a}.account_code, 4) = '" . self::SUBSIDY_GROUP . "'";

        return "COALESCE(SUM(CASE WHEN {$cls} = '4' AND NOT {$sub} THEN {$a}.credit - {$a}.debit END), 0) AS revenue,
                COALESCE(SUM(CASE WHEN {$sub} THEN {$a}.credit - {$a}.debit END), 0) AS subsidy,
                COALESCE(SUM(CASE WHEN {$cls} = '5' THEN {$a}.debit - {$a}.credit END), 0) AS expenses,
                COUNT(*) AS lines, COUNT(DISTINCT {$a}.jev_id) AS jevs";
    }

    /** @return array{0: ?string, 1: string} the GL condition of a detail scope and its label; [null, ''] when unknown. */
    private function scopeSql(string $scope): array
    {
        if ($scope === 'all') {
            return ['TRUE', 'All offices (consolidated)'];
        }
        if ($scope === self::NONE) {
            return ["NULLIF(TRIM(g.rc_id), '') IS NULL", 'No office on the entry'];
        }
        if (preg_match('~^book:(\d+|' . self::NONE . ')$~', $scope, $m)) {
            if ($m[1] === self::NONE) {
                return ['g.book_id IS NULL', 'No book on the entry'];
            }
            foreach ($this->books() as $b) {
                if ($b['id'] === (int) $m[1]) {
                    return ['g.book_id = ' . $b['id'], $b['name']];
                }
            }

            return [null, ''];
        }
        if (preg_match('~^(rc|own):([A-Za-z0-9_-]{1,20})$~', $scope, $m)) {
            $rcs = $this->rcRows();
            if (!isset($rcs[$m[2]])) {   // an rc_id on the GL that is not in fims.responsibility_code
                return ['TRIM(g.rc_id) = ' . $this->str($m[2]), 'Unknown office ' . $m[2]];
            }
            $ids = $m[1] === 'own' ? [$m[2]] : $this->descendants($m[2], $rcs);
            $label = $rcs[$m[2]]['rc_name'] . ($m[1] === 'own' ? ' (office proper)' : '');

            return ['TRIM(g.rc_id) IN (' . implode(', ', array_map([$this, 'str'], $ids)) . ')', $label];
        }

        return [null, ''];
    }

    // ═══ The office tree ══════════════════════════════════════════════════════════════════

    /** @return array<string, array> fims.responsibility_code by rc_id */
    private function rcRows(): array
    {
        static $rows = null;
        if ($rows === null) {
            $rows = [];
            foreach (App\ExecuteRows("SELECT rc_id, rc_code, rc_name, parent_rc_id, office_type FROM {$this->tRc} ORDER BY rc_code", 'DB') ?: [] as $r) {
                $rows[$r['rc_id']] = $r;
            }
        }

        return $rows;
    }

    /** @return string[] the rc and every rc under it */
    private function descendants(string $rcId, array $rcs): array
    {
        $out = [$rcId];
        foreach ($rcs as $r) {
            if ($r['parent_rc_id'] === $rcId && $r['rc_id'] !== $rcId) {
                $out = array_merge($out, $this->descendants($r['rc_id'], $rcs));
            }
        }

        return $out;
    }

    /**
     * Head Office (the agency's own entries, the departments directly under it and the groups with their departments) and Regional
     * Offices (each with its districts), every office listed even with no postings; then the GL's rc_ids that are not in the table, and
     * the lines with no office.
     */
    private function officeTree(array $byRc): array
    {
        $rcs = $this->rcRows();
        $kids = [];
        foreach ($rcs as $r) {
            if ($r['parent_rc_id'] !== null && $r['parent_rc_id'] !== '' && $r['parent_rc_id'] !== $r['rc_id'] && isset($rcs[$r['parent_rc_id']])) {
                $kids[$r['parent_rc_id']][] = $r['rc_id'];
            }
        }
        $seen = [];
        $build = function (string $id, int $depth = 0) use (&$build, $rcs, $kids, $byRc, &$seen): array {
            $seen[$id] = true;
            $r = $rcs[$id];
            $own = $byRc[$id] ?? $this->zero();
            $node = ['type' => 'office', 'key' => $id, 'code' => $r['rc_code'], 'label' => $r['rc_name'], 'office_type' => $r['office_type'], 'children' => []];
            $children = $depth < 10 ? array_map(fn ($k) => $build($k, $depth + 1), $kids[$id] ?? []) : [];
            if ($children && ($own['lines'] > 0)) {
                array_unshift($children, ['type' => 'own', 'key' => $id, 'code' => $r['rc_code'], 'label' => $r['rc_name'] . ' (office proper)',
                    'office_type' => $r['office_type'], 'children' => []] + $this->finish($own));
            }
            $sum = $own;
            foreach ($children as $c) {
                if ($c['type'] !== 'own') {
                    $sum = $this->add($sum, $c);
                }
            }
            $node['children'] = $children;

            return $node + $this->finish($sum);
        };

        $roots = array_values(array_filter($rcs, fn ($r) => $r['parent_rc_id'] === null || $r['parent_rc_id'] === '' || !isset($rcs[$r['parent_rc_id']])));
        $head = $regional = $other = [];
        foreach ($roots as $root) {
            if ($root['office_type'] === 'Agency') {   // the agency itself: its own entries, then its offices split Head Office / Regional
                $own = $byRc[$root['rc_id']] ?? $this->zero();
                $seen[$root['rc_id']] = true;
                if ($own['lines'] > 0) {
                    $head[] = ['type' => 'own', 'key' => $root['rc_id'], 'code' => $root['rc_code'], 'label' => $root['rc_name'] . ' (agency-wide)',
                        'office_type' => 'Agency', 'children' => []] + $this->finish($own);
                }
                foreach ($kids[$root['rc_id']] ?? [] as $k) {
                    if ($rcs[$k]['office_type'] === 'Regional') {
                        $regional[] = $build($k);
                    } else {
                        $head[] = $build($k);
                    }
                }
            } elseif ($root['office_type'] === 'Regional') {
                $regional[] = $build($root['rc_id']);
            } else {
                $head[] = $build($root['rc_id']);
            }
        }
        foreach ($rcs as $id => $r) {   // anything not reached (a parent loop): list it on its own
            if (!isset($seen[$id])) {
                $other[] = $build($id);
            }
        }
        foreach ($byRc as $id => $a) {  // rc_ids on the GL that fims.responsibility_code doesn't have
            if ($id !== self::NONE && !isset($rcs[$id])) {
                $other[] = ['type' => 'office', 'key' => (string) $id, 'code' => (string) $id, 'label' => 'Unknown office ' . $id, 'office_type' => '', 'children' => []] + $this->finish($a);
            }
        }

        $section = function (string $key, string $label, array $children): array {
            $sum = $this->zero();
            foreach ($children as $c) {
                $sum = $this->add($sum, $c);
            }

            return ['type' => 'section', 'key' => $key, 'code' => '', 'label' => $label, 'office_count' => $this->countOffices($children), 'children' => $children] + $this->finish($sum);
        };
        $out = [
            $section('ho', 'Head Office — Staff Departments', $head),
            $section('ro', 'Regional Offices', $regional),
        ];
        if ($other) {
            $out[] = $section('other', 'Other Offices', $other);
        }
        if (isset($byRc[self::NONE])) {
            $out[] = ['type' => 'none', 'key' => self::NONE, 'code' => '', 'label' => 'No office on the entry', 'children' => []] + $this->finish($byRc[self::NONE]);
        }

        return $out;
    }

    private function countOffices(array $nodes): int
    {
        $n = 0;
        foreach ($nodes as $c) {
            if ($c['type'] === 'office') {
                $n += 1 + $this->countOffices($c['children']);
            }
        }

        return $n;
    }

    // ═══ Notes: not posted yet, Closing Entry ════════════════════════════════════════════

    /** The revenue / expense lines of the period's JEVs that are not posted yet (not POSTED / REVERSED): counted apart, never in the figures. */
    private function pending(array $f): array
    {
        $r = App\ExecuteRow(
            "SELECT {$this->amountsSql('l')}
             FROM {$this->tJevl} l
             JOIN {$this->tJev} j    ON j.jev_id = l.jev_id
             JOIN {$this->tStat} st  ON st.id = j.status_id
             WHERE st.name NOT IN ('POSTED', 'REVERSED')
               AND LEFT(LTRIM(l.account_code, '0'), 1) IN ('4', '5')
               AND COALESCE(j.fiscal_yr, EXTRACT(YEAR FROM j.jev_date)::int) = {$f['fiscal_year']}
               AND EXTRACT(MONTH FROM j.jev_date) BETWEEN {$f['month_from']} AND {$f['month_to']}
               AND COALESCE(j.jev_classification, '') <> 'CLOSING'"
            . ($f['book_id'] !== null ? ' AND j.book_id = ' . $f['book_id'] : ''),
            'DB'
        );

        return $this->finish($this->amounts($r ?: []));
    }

    /** The POSTED Closing Entry JEVs of the year (left out of the figures), for the page's note. */
    private function closingJevs(array $f): array
    {
        return App\ExecuteRows(
            "SELECT j.jev_id, j.jev_no, b.name AS book_name
             FROM {$this->tJev} j
             JOIN {$this->tStat} st ON st.id = j.status_id AND st.name = 'POSTED'
             LEFT JOIN fims.books b ON b.book_id = j.book_id
             WHERE j.jev_classification = 'CLOSING' AND j.fiscal_yr = {$f['fiscal_year']}"
            . ($f['book_id'] !== null ? ' AND j.book_id = ' . $f['book_id'] : '') . '
             ORDER BY j.jev_no',
            'DB'
        ) ?: [];
    }

    // ═══ Helpers ═════════════════════════════════════════════════════════════════════════

    private function books(): array
    {
        return array_map(fn ($b) => ['id' => (int) $b['book_id'], 'code' => $b['code'], 'name' => $b['name']],
            App\ExecuteRows('SELECT book_id, code, name FROM fims.books ORDER BY book_id', 'DB') ?: []);
    }

    /** fiscal_year (default: the latest year with posted revenue / expense, else this year), month_from / month_to 1–12, book_id. */
    private function normalize(array $p): array
    {
        $fy = (int) ($p['fiscal_year'] ?? 0);
        if ($fy < 1900 || $fy > 2999) {
            $fy = (int) (App\ExecuteScalar(
                "SELECT MAX({$this->yearSql()}) FROM {$this->tGl} g WHERE {$this->classSql()} IN ('4', '5')",
                'DB'
            ) ?: date('Y'));
        }
        $from = max(1, min(12, (int) ($p['month_from'] ?? 1) ?: 1));
        $to = max(1, min(12, (int) ($p['month_to'] ?? 12) ?: 12));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $book = isset($p['book_id']) && $p['book_id'] !== '' && ctype_digit((string) $p['book_id']) ? (int) $p['book_id'] : null;

        return ['fiscal_year' => $fy, 'month_from' => $from, 'month_to' => $to, 'book_id' => $book];
    }

    private function kindOf(string $code): string
    {
        if (strpos($code, self::SUBSIDY_GROUP) === 0) {
            return 'subsidy';
        }

        return ltrim($code, '0')[0] === '4' ? 'revenue' : 'expenses';
    }

    private function zero(): array
    {
        return ['revenue' => 0.0, 'subsidy' => 0.0, 'expenses' => 0.0, 'lines' => 0, 'jevs' => 0];
    }

    private function amounts(array $r): array
    {
        return ['revenue' => (float) ($r['revenue'] ?? 0), 'subsidy' => (float) ($r['subsidy'] ?? 0), 'expenses' => (float) ($r['expenses'] ?? 0),
            'lines' => (int) ($r['lines'] ?? 0), 'jevs' => (int) ($r['jevs'] ?? 0)];
    }

    /** Adds two amount sets. jevs is a count per group, so a sum over groups can count a JEV that spans offices more than once. */
    private function add(array $a, array $b): array
    {
        foreach (self::AMOUNTS as $k) {
            $a[$k] += (float) ($b[$k] ?? 0);
        }
        $a['lines'] += (int) ($b['lines'] ?? 0);
        $a['jevs'] += (int) ($b['jevs'] ?? 0);

        return $a;
    }

    /** Rounds the amounts and adds the two surplus figures. */
    private function finish(array $a): array
    {
        $out = [];
        foreach (self::AMOUNTS as $k) {
            $out[$k] = round((float) ($a[$k] ?? 0), 2);
        }
        $out['surplus_before_subsidy'] = round($out['revenue'] - $out['expenses'], 2);
        $out['surplus'] = round($out['revenue'] + $out['subsidy'] - $out['expenses'], 2);
        $out['lines'] = (int) ($a['lines'] ?? 0);
        $out['jevs'] = (int) ($a['jevs'] ?? 0);

        return $out;
    }

    private function str(string $s): string
    {
        return "'" . str_replace("'", "''", $s) . "'";
    }

    private function failure(string $what, \Throwable $e): array
    {
        App\LogError("IncomeExpenseMonitoringService::{$what} " . $e->getMessage());

        return ['success' => false, 'message' => 'Failed to load the income and expense figures.'];
    }
}
