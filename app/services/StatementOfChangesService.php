<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Statement of Changes in Net Assets/Equity — read-only, built from fims.general_ledger +
 * fims.opening_balances + fims.chart_of_accounts (no new tables). Uses the same position rule as
 * BalanceSheetService (see its anchorCte()), so the two reports agree.
 *
 * How the numbers are derived — per book, then summed across the books shown
 *   - Components (by account code, never by title): 3-01-01-010 and 3-07 -> surplus (Accumulated
 *     Surplus) | 3-01-01-020 -> gov_equity | 3-01-01-030 -> contributed_capital | 3-02 ->
 *     revaluation_surplus | any other 3-xx -> other | 4-xx / 5-xx -> unclosed (revenue - expense not
 *     yet closed into a 3-xx account; it belongs to Accumulated Surplus). Amounts are credit - debit.
 *   - BALANCE AT JANUARY 1 of year Y:
 *       the book has an Opening Balance for Y (fims.opening_balances — its record-only OPENING JEV,
 *       alter 93) -> that Opening Balance, as entered or carried forward by Closing Balance;
 *       otherwise -> the position at the end of Y-1 = the book's latest Opening Balance before Y (its
 *       anchor) + its GL postings from the anchor year through Y-1 (every posting, with no anchor).
 *     An Opening Balance is the book's whole position at the start of its year, so postings before it
 *     are already inside it — adding them again would count them twice.
 *   - Movements during Y = Y's GL postings, split by whether they belong to the year's Closing Entry
 *     (a CLOSING JEV, ClosingBalanceService, dated Dec 31 of Y). The Closing Entry only moves the
 *     year's revenue/expense result into Equity (3-01-01-020): it is shown on its own line, which nets
 *     to zero, so "Surplus/(Deficit) for the period" still shows the year's actual result.
 *   - BALANCE AT DECEMBER 31 of Y = January 1 + every movement, by construction.
 * Opening Balances carry only Asset/Liability/Equity accounts; only their 3-xx lines matter here.
 */
class StatementOfChangesService
{
    private string $tableGl  = 'fims.general_ledger';
    private string $tableCoa = 'fims.chart_of_accounts';

    private const COMPONENTS = ['surplus', 'gov_equity', 'contributed_capital', 'revaluation_surplus', 'other', 'unclosed'];

    /** Equity columns of the SCNAE view, in display order. 'other' is only returned when something is posted to it. */
    private const EQUITY_COLUMNS = [
        'surplus'             => 'Accumulated Surplus',
        'gov_equity'          => 'Government Equity',
        'contributed_capital' => 'Contributed Capital',
        'revaluation_surplus' => 'Revaluation Surplus',
        'other'               => 'Other Equity',
    ];

    /** SQL: the component of chart row `c` (see the class doc comment). */
    private function componentSql(): string
    {
        $acc = "LTRIM(c.account_code, '0')";

        return "CASE WHEN LEFT({$acc}, 1) IN ('4', '5') THEN 'unclosed'
                     WHEN {$acc} LIKE '3-01-01-010%' OR {$acc} LIKE '3-07%' THEN 'surplus'
                     WHEN {$acc} LIKE '3-01-01-020%' THEN 'gov_equity'
                     WHEN {$acc} LIKE '3-01-01-030%' THEN 'contributed_capital'
                     WHEN {$acc} LIKE '3-02%' THEN 'revaluation_surplus'
                     ELSE 'other' END";
    }

    /**
     * Everything the figures are built from, for fiscal years up to $fy, one book or every book:
     *   gl[book][comp][year]['reg'|'close'] — GL postings ('close' = the year's Closing Entry lines)
     *   ob[book][comp][year]                — 3-xx Opening Balances
     *   anchors[book]                       — the years that book has an Opening Balance for (any account)
     *   opening_jevs / closing_jevs         — the JEVs of years $fy and $fy-1, for the page's notes
     */
    private function loadData(int $fy, ?int $bookId): array
    {
        $yr   = 'COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int)';
        $comp = $this->componentSql();
        $glBook = $bookId ? ' AND g.book_id = ' . (int) $bookId : '';
        $obBook = $bookId ? ' AND ob.book_id = ' . (int) $bookId : '';
        $prev = $fy - 1;

        $d = ['gl' => [], 'ob' => [], 'anchors' => []];
        foreach (App\ExecuteRows(
            "SELECT g.book_id, {$comp} AS comp, {$yr} AS yr, (cj.jev_id IS NOT NULL) AS is_close, SUM(g.credit - g.debit) AS net
             FROM {$this->tableGl} g
             JOIN {$this->tableCoa} c ON c.account_code = g.account_code
             LEFT JOIN fims.journal_entry_vouchers cj ON cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING'
             WHERE LEFT(LTRIM(c.account_code, '0'), 1) IN ('3', '4', '5') AND {$yr} <= {$fy} AND g.book_id IS NOT NULL{$glBook}
             GROUP BY 1, 2, 3, 4",
            'DB'
        ) ?: [] as $r) {
            $kind = in_array($r['is_close'], [true, 't', 1, '1'], true) ? 'close' : 'reg';
            $d['gl'][(int) $r['book_id']][$r['comp']][(int) $r['yr']][$kind] = (float) $r['net'];
        }
        foreach (App\ExecuteRows(
            "SELECT ob.book_id, {$comp} AS comp, ob.fiscal_yr, SUM(ob.credit - ob.debit) AS net
             FROM fims.opening_balances ob
             JOIN {$this->tableCoa} c ON c.account_code = ob.account_code
             WHERE LEFT(LTRIM(c.account_code, '0'), 1) = '3' AND ob.fiscal_yr <= {$fy}{$obBook}
             GROUP BY 1, 2, 3",
            'DB'
        ) ?: [] as $r) {
            $d['ob'][(int) $r['book_id']][$r['comp']][(int) $r['fiscal_yr']] = (float) $r['net'];
        }
        foreach (App\ExecuteRows(
            "SELECT DISTINCT ob.book_id, ob.fiscal_yr FROM fims.opening_balances ob WHERE ob.fiscal_yr <= {$fy}{$obBook}",
            'DB'
        ) ?: [] as $r) {
            $d['anchors'][(int) $r['book_id']][] = (int) $r['fiscal_yr'];
        }
        $d['opening_jevs'] = App\ExecuteRows(
            "SELECT DISTINCT j.jev_id, j.jev_no, ob.fiscal_yr, ob.book_id, b.name AS book_name
             FROM fims.opening_balances ob
             JOIN fims.journal_entry_vouchers j ON j.jev_id = ob.jev_id
             LEFT JOIN fims.books b ON b.book_id = ob.book_id
             WHERE ob.fiscal_yr IN ({$fy}, {$prev}){$obBook}
             ORDER BY ob.fiscal_yr DESC, j.jev_no",
            'DB'
        ) ?: [];
        $d['closing_jevs'] = App\ExecuteRows(
            "SELECT j.jev_id, j.jev_no, j.fiscal_yr, j.book_id, b.name AS book_name
             FROM fims.journal_entry_vouchers j
             JOIN fims.settings_status st ON st.id = j.status_id AND st.name = 'POSTED'
             LEFT JOIN fims.books b ON b.book_id = j.book_id
             WHERE j.jev_classification = 'CLOSING' AND j.fiscal_yr IN ({$fy}, {$prev})"
                . ($bookId ? ' AND j.book_id = ' . (int) $bookId : '') . '
             ORDER BY j.fiscal_yr DESC, j.jev_no',
            'DB'
        ) ?: [];

        return $d;
    }

    /**
     * One fiscal year's raw figures per component, summed over $bookIds (see the class doc comment):
     * ['opening' => [comp => v], 'reg' => [comp => v], 'close' => [comp => v]]. Closing = opening + reg + close.
     */
    private function yearFigures(array $d, array $bookIds, int $year): array
    {
        $out = ['opening' => array_fill_keys(self::COMPONENTS, 0.0), 'reg' => array_fill_keys(self::COMPONENTS, 0.0), 'close' => array_fill_keys(self::COMPONENTS, 0.0)];
        foreach ($bookIds as $b) {
            $anchors = $d['anchors'][$b] ?? [];
            $hasOwn  = in_array($year, $anchors, true);
            $prior   = array_filter($anchors, fn ($y) => $y < $year);
            $anchor  = $prior ? max($prior) : null;
            foreach (self::COMPONENTS as $comp) {
                if ($hasOwn) {
                    $open = $d['ob'][$b][$comp][$year] ?? 0.0;
                } else {
                    $open = $anchor !== null ? ($d['ob'][$b][$comp][$anchor] ?? 0.0) : 0.0;
                    foreach ($d['gl'][$b][$comp] ?? [] as $y => $parts) {
                        if ($y < $year && ($anchor === null || $y >= $anchor)) {
                            $open += ($parts['reg'] ?? 0.0) + ($parts['close'] ?? 0.0);
                        }
                    }
                }
                $out['opening'][$comp] += $open;
                $out['reg'][$comp]     += $d['gl'][$b][$comp][$year]['reg'] ?? 0.0;
                $out['close'][$comp]   += $d['gl'][$b][$comp][$year]['close'] ?? 0.0;
            }
        }

        return $out;
    }

    /** One year's figures -> the Summary tab's four numbers. Opening + Surplus/(Deficit) + Adjustments = Closing. */
    private function summaryFigures(array $f): array
    {
        $opening = array_sum($f['opening']);
        $closing = $opening + array_sum($f['reg']) + array_sum($f['close']);
        $surplus = $f['reg']['unclosed'];

        return [
            'opening'         => round($opening, 2),
            'closing'         => round($closing, 2),
            'surplus_deficit' => round($surplus, 2),
            // everything posted straight to 3-xx during the year (capital, dividends, impairment, prior-year adjustments);
            // a Closing Entry nets to zero across Equity, so it adds nothing here
            'adjustments'     => round($closing - $opening - $surplus, 2),
        ];
    }

    /** The JEVs of $year among $list (opening_jevs / closing_jevs), for the books shown. */
    private function jevsOf(array $list, int $year, ?array $bookIds = null): array
    {
        return array_values(array_filter($list, fn ($j) => (int) $j['fiscal_yr'] === $year && ($bookIds === null || in_array((int) $j['book_id'], $bookIds, true))));
    }

    /**
     * GET /statement_of_changes?fiscal_yr=2026&book_id=1
     * Single-entity view: opening + changes + closing for one fiscal year, one book (or every book).
     */
    public function fetchStatementOfChanges(?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            $fy  = $fiscalYr ?: (int) date('Y');
            $d   = $this->loadData($fy, $bookId ?: null);
            $ids = $bookId ? [(int) $bookId] : array_map('intval', array_column(App\ExecuteRows('SELECT book_id FROM fims.books', 'DB') ?: [], 'book_id'));
            $figures = $this->summaryFigures($this->yearFigures($d, $ids, $fy));

            return [
                'success' => true,
                'data' => [
                    'fiscal_yr'       => $fy,
                    'book_id'         => $bookId,
                    'opening_balance' => ['total' => $figures['opening']],
                    'closing_balance' => ['total' => $figures['closing']],
                    'surplus_deficit' => $figures['surplus_deficit'],
                    'adjustments'     => $figures['adjustments'],
                    'opening_jevs'    => $this->jevsOf($d['opening_jevs'], $fy),
                    'closing_jevs'    => $this->jevsOf($d['closing_jevs'], $fy),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('StatementOfChangesService::fetchStatementOfChanges ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Changes in Net Assets/Equity.'];
        }
    }

    /**
     * GET /statement_of_changes/consolidated?fiscal_yr=2026
     * Multi-entity view: opening + changes + closing for one fiscal year, broken out per
     * fims.books entity so the page can show a Consolidated total and a Main Office (NHA) column.
     */
    public function fetchConsolidatedStatementOfChanges(?int $fiscalYr = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $d  = $this->loadData($fy, null);

            $byBook = [];
            foreach (App\ExecuteRows('SELECT book_id, name FROM fims.books ORDER BY book_id', 'DB') ?: [] as $b) {
                $id = (int) $b['book_id'];
                $byBook[$id] = $this->summaryFigures($this->yearFigures($d, [$id], $fy)) + ['book_name' => $b['name']];
            }

            return [
                'success' => true,
                'data' => [
                    'fiscal_yr'    => $fy,
                    'by_book'      => $byBook,
                    'opening_jevs' => $this->jevsOf($d['opening_jevs'], $fy),
                    'closing_jevs' => $this->jevsOf($d['closing_jevs'], $fy),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('StatementOfChangesService::fetchConsolidatedStatementOfChanges ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Consolidated Statement of Changes.'];
        }
    }

    /**
     * GET /statement_of_changes/equity?fiscal_yr=2026&book_id=1
     * SCNAE layout (the audited NHA format): one column per equity component, the prior year's roll-forward
     * (opening -> changes -> closing) above the current year's, one block per entity (Consolidated, then each
     * book; or just the picked book). Figures per the class doc comment.
     * Not available from the GL today (no tag distinguishes them): Subsidy from National Government as an equity
     * movement (it is revenue, so it sits inside Surplus/(Deficit)) and Prior Period Adjustments.
     */
    public function fetchEquityStatement(?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $d  = $this->loadData($fy, $bookId ?: null);

            $books = App\ExecuteRows(
                'SELECT book_id, name FROM fims.books ' . ($bookId ? 'WHERE book_id = ' . (int) $bookId . ' ' : '') . 'ORDER BY book_id',
                'DB'
            ) ?: [];
            $bookIds = array_map(fn ($b) => (int) $b['book_id'], $books);

            // The three core columns (Accumulated Surplus, Government Equity, Contributed Capital) always show —
            // they are the audited SCNAE's fixed columns. Revaluation Surplus and Other Equity appear only when
            // some book has a balance or movement in them, so a statement with no such activity reads as the
            // three-column NHA format; a component that is hidden folds into Accumulated Surplus (see equityPeriod()).
            $core      = ['surplus', 'gov_equity', 'contributed_capital'];
            $hasAmount = [];
            foreach ([$fy - 1, $fy] as $y) {
                $f = $this->yearFigures($d, $bookIds, $y);
                foreach (self::COMPONENTS as $comp) {
                    if (abs($f['opening'][$comp]) > 0.004 || abs($f['reg'][$comp]) > 0.004 || abs($f['close'][$comp]) > 0.004) {
                        $hasAmount[$comp] = true;
                    }
                }
            }
            $columns = [];
            foreach (self::EQUITY_COLUMNS as $key => $label) {
                if (in_array($key, $core, true) || !empty($hasAmount[$key])) {
                    $columns[] = ['key' => $key, 'label' => $label];
                }
            }
            $keys = array_column($columns, 'key');

            // Current year above the prior year, as the audited NHA SCNAE is laid out (the
            // 2025 roll-forward sits above the 2024 one on the printed statement).
            $entity = function (string $name, ?int $id, array $ids) use ($d, $fy, $keys): array {
                $periods = [$this->equityPeriod($d, $ids, $fy, $keys), $this->equityPeriod($d, $ids, $fy - 1, $keys)];
                $active = false;
                foreach ($periods as $p) {
                    $active = $active || abs($p['opening']['total']) > 0.004 || abs($p['closing']['total']) > 0.004;
                }

                return ['book_id' => $id, 'name' => $name, 'has_activity' => $active, 'periods' => $periods];
            };

            $entities = [];
            if (!$bookId) {
                $entities[] = $entity('Consolidated', null, $bookIds);
            }
            foreach ($books as $b) {
                $entities[] = $entity($b['name'], (int) $b['book_id'], [(int) $b['book_id']]);
            }

            return ['success' => true, 'data' => [
                'fiscal_yr'    => $fy,
                'columns'      => $columns,
                'entities'     => $entities,
                'opening_jevs' => $d['opening_jevs'],
                'closing_jevs' => $d['closing_jevs'],
            ]];
        } catch (\Exception $e) {
            App\LogError('StatementOfChangesService::fetchEquityStatement ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Changes by equity component.'];
        }
    }

    /** One fiscal year's roll-forward (opening -> changes -> closing) across the given books, per equity column. */
    private function equityPeriod(array $d, array $bookIds, int $year, array $keys): array
    {
        $f = $this->yearFigures($d, $bookIds, $year);
        $blank = array_fill_keys($keys, 0.0);
        $withTotal = function (array $v) use ($keys): array {
            $v = array_map(fn ($x) => round($x, 2), $v);
            $v['total'] = round(array_sum(array_intersect_key($v, array_flip($keys))), 2);

            return $v;
        };
        // a component's amount in this layout's columns: the unclosed revenue - expense belongs to Accumulated Surplus,
        // and "Other Equity" folds into Accumulated Surplus when that column isn't shown
        $cols = function (array $byComp) use ($blank, $keys): array {
            $v = $blank;
            foreach ($byComp as $comp => $amt) {
                $k = $comp === 'unclosed' || !in_array($comp, $keys, true) ? 'surplus' : $comp;
                $v[$k] += $amt;
            }

            return $v;
        };

        $opening = $cols($f['opening']);
        $closing = $cols(array_map(fn ($c) => $f['opening'][$c] + $f['reg'][$c] + $f['close'][$c], array_combine(self::COMPONENTS, self::COMPONENTS)));

        $surplusRow = $blank;
        $surplusRow['surplus'] = $f['reg']['unclosed'];
        $capitalRow = $blank;
        $capitalRow['contributed_capital'] = $f['reg']['contributed_capital'];
        $revalRow = $blank;
        $revalRow['revaluation_surplus'] = $f['reg']['revaluation_surplus'];
        $otherRow = $cols(['surplus' => $f['reg']['surplus'], 'gov_equity' => $f['reg']['gov_equity'], 'other' => $f['reg']['other']]);
        $closeRow = $cols($f['close']);   // the Closing Entry: revenue/expense result moved into Equity — nets to zero

        $rows = [
            ['type' => 'label', 'label' => 'Add/(Deduct):'],
            ['type' => 'item', 'label' => 'Surplus/(Deficit) for the period'] + $withTotal($surplusRow),
            ['type' => 'label', 'label' => 'Adjustments:'],
            ['type' => 'item', 'label' => 'Contributed Capital'] + $withTotal($capitalRow),
            ['type' => 'item', 'label' => 'Revaluation Increment/(Decrement)'] + $withTotal($revalRow),
            ['type' => 'item', 'label' => 'Other equity adjustments'] + $withTotal($otherRow),
        ];
        $closingJevs = $this->jevsOf($d['closing_jevs'], $year, $bookIds);
        if (array_filter($f['close'], fn ($v) => abs($v) > 0.004) || $closingJevs) {
            $rows[] = ['type' => 'item', 'label' => 'Closing of revenue and expenses to Government Equity'
                . ($closingJevs ? ' (' . implode(', ', array_column($closingJevs, 'jev_no')) . ')' : '')] + $withTotal($closeRow);
        }
        $openingJevs = $this->jevsOf($d['opening_jevs'], $year, $bookIds);

        return [
            'year'          => $year,
            'opening_label' => 'BALANCE AT JANUARY 1, ' . $year
                . ($openingJevs ? ' (Opening Balance ' . implode(', ', array_column($openingJevs, 'jev_no')) . ')' : ''),
            'changes_label' => 'CHANGES IN NET ASSETS/EQUITY FOR CY ' . $year,
            'closing_label' => 'BALANCE AT DECEMBER 31, ' . $year,
            'opening'       => $withTotal($opening),
            'closing'       => $withTotal($closing),
            'opening_jevs'  => $openingJevs,
            'closing_jevs'  => $closingJevs,
            'rows'          => $rows,
        ];
    }
}
