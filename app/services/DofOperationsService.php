<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * DOF Statement of Financial Operations — Table 31, read-only. The Bureau of the Treasury GOCC summary
 * (printed "In Million Pesos"): the top-level roll-up the detailed DOF Cash Flow and Net Domestic
 * Financing feed into. Two ACTUAL columns — For the Month and Year to Date — over the standard BTr lines:
 *
 *   I.   TOTAL RECEIPTS            (Operating Receipts: Sales of Goods/Services, Current Subsidy; Other Receipts)
 *   II.  CURRENT EXPENDITURES      (Operating Expenses: Personnel Cost, Others; Other Current Expenditures)
 *   III. CAPITAL EXPENDITURES
 *   IV.  INTERNAL CASH GENERATION  = I − II        (computed)
 *   V.   FINANCING DEFICIT/SURPLUS = IV − III      (computed)
 *   VI.  EXTERNAL FINANCING (NET)
 *   VII. NET DOMESTIC FINANCING
 *
 * SINGLE SOURCE OF TRUTH FOR THE MAPPING — the per-line account mapping lives in the DB view
 * `fims.v_dof_financial_operations` (see _assets/sql/01 - fims/03 - views/03 - fims_v_dof_reports.sql),
 * NOT here. This service holds the printed STRUCTURE (the I..VII tree, labels, which lines have no
 * source) and reads each mapped leaf's amount from the view by `line_key`: the For-the-Month column is
 * the view's amount for that month, Year to Date is the sum of the view's monthly amounts for month ≤ M.
 * Section totals and the computed IV = I−II / V = IV−III are this service's arithmetic over those leaves.
 *
 * The view already filters by posting_date year/month, excludes the year-end CLOSING JEV, maps each
 * account to one line (most-specific-wins) and signs each amount on its normal side. Leaves flagged
 * 'none' have no account mapped — they print "—" and count as 0.
 *
 * Amounts are RAW PESOS; the page divides by 1,000,000 to show million-peso figures, as printed Table 31.
 */
class DofOperationsService
{
    private string $tableView = 'fims.v_dof_financial_operations';

    /**
     * The statement tree. A node is either a branch (has 'children'; value = sum of children) or a leaf
     * (has 'key' = the view's line_key, or 'mode' => 'none' = no source → "—"). 'num' is the printed
     * marker; 'roman' flags the top (bold) level.
     */
    private function tree(): array
    {
        return [
            ['num' => 'I.', 'label' => 'TOTAL RECEIPTS', 'roman' => true, 'children' => [
                ['num' => '1.', 'label' => 'Operating Receipts', 'children' => [
                    ['num' => 'a.', 'label' => 'Sales of Goods/Services', 'key' => 'sales_goods'],
                    ['num' => 'b.', 'label' => 'Current Subsidy',         'key' => 'current_subsidy'],
                ]],
                ['num' => '2.', 'label' => 'Other Receipts', 'key' => 'other_receipts'],
            ]],
            ['num' => 'II.', 'label' => 'CURRENT EXPENDITURES', 'roman' => true, 'children' => [
                ['num' => '1.', 'label' => 'Operating Expenses', 'children' => [
                    ['num' => 'a.', 'label' => 'Personnel Cost', 'key' => 'personnel_cost'],
                    ['num' => 'b.', 'label' => 'Others',         'key' => 'operating_others'],
                ]],
                ['num' => '2.', 'label' => 'Other Current Expenditures', 'children' => [
                    ['num' => 'a.', 'label' => 'Interest Payments',            'key' => 'interest_payments'],
                    ['num' => 'b.', 'label' => 'Tax Payments',                 'mode' => 'none'],
                    ['num' => 'c.', 'label' => 'Interest on Net Lending (BTr)', 'mode' => 'none'],
                    ['num' => 'd.', 'label' => 'Dividends (to GCMCC)',          'key' => 'dividends'],
                    ['num' => 'e.', 'label' => 'Other Expenditures',           'mode' => 'none'],
                ]],
            ]],
            ['num' => 'III.', 'label' => 'CAPITAL EXPENDITURES', 'roman' => true, 'children' => [
                ['num' => '1.', 'label' => 'Capital Outlay',             'mode' => 'none'],
                ['num' => '2.', 'label' => 'Acquisition of Fixed Assets', 'key' => 'acquisition_fixed_assets'],
                ['num' => '3.', 'label' => 'Other Capital Expenditure',  'mode' => 'none'],
                ['num' => '4.', 'label' => 'Land Assembly',              'mode' => 'none'],
            ]],
        ];
    }

    // Section VI / VII leaves (shown after the computed IV/V rows). All currently have no chart source.
    private function financingTree(): array
    {
        return [
            ['num' => 'VI.', 'label' => 'EXTERNAL FINANCING (NET)', 'roman' => true, 'children' => [
                ['num' => '1.', 'label' => 'Gross External Financing',  'mode' => 'none'],
                ['num' => '2.', 'label' => 'Repayment & Amortization',  'mode' => 'none'],
            ]],
            ['num' => 'VII.', 'label' => 'NET DOMESTIC FINANCING', 'roman' => true, 'children' => [
                ['num' => '1.', 'label' => 'National Government Equity',      'mode' => 'none'],
                ['num' => '2.', 'label' => 'National Government Net Lending', 'mode' => 'none'],
                ['num' => '3.', 'label' => 'Net Domestic Bank Credits',      'mode' => 'none'],
                ['num' => '4.', 'label' => 'Other Net Domestic Financing',   'mode' => 'none'],
            ]],
        ];
    }

    /**
     * @param int|null $fiscalYr Calendar year (default: current year)
     * @param int|null $month    Month 1-12 the "For the Month" column covers (default: current month)
     * @param int|null $bookId   Optional fims.books filter; null = all books (consolidated)
     */
    public function fetchOperations(?int $fiscalYr = null, ?int $month = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $mo = $month && $month >= 1 && $month <= 12 ? $month : (int) date('n');
            $book = $bookId !== null ? ' AND book_id = ' . (int) $bookId : '';

            // For the Month = the view's amount for that month; Year to Date = sum of monthly amounts for
            // month ≤ M. Both straight from the view (consolidated unless a book is picked).
            $monthByKey = $this->amountsByKey("fiscal_yr = {$fy} AND month = {$mo}{$book}");
            $ytdByKey   = $this->amountsByKey("fiscal_yr = {$fy} AND month <= {$mo}{$book}");

            return [
                'success' => true,
                'data'    => $this->build($fy, $mo, $bookId, $monthByKey, $ytdByKey),
            ];
        } catch (\Exception $e) {
            App\LogError('DofOperationsService::fetchOperations ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the DOF Statement of Financial Operations.'];
        }
    }

    /** line_key => summed amount from the view for the given WHERE clause. */
    private function amountsByKey(string $where): array
    {
        $rows = App\ExecuteRows(
            "SELECT line_key, SUM(amount) AS amount FROM {$this->tableView} WHERE {$where} GROUP BY line_key",
            'DB'
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[$r['line_key']] = (float) $r['amount'];
        }

        return $out;
    }

    /** Assemble flat render rows; raw pesos (page divides by 1e6). */
    private function build(int $fy, int $mo, ?int $bookId, array $monthByKey, array $ytdByKey): array
    {
        $rows = [];
        $hasNoSource = false;
        $sectionTotals = [];

        // Walk a node: append its render rows, return its [month, ytd] totals.
        $walk = function (array $node, int $level) use (&$walk, &$rows, &$hasNoSource, $monthByKey, $ytdByKey) {
            if (!empty($node['children'])) {
                $rows[] = ['kind' => 'branch', 'num' => $node['num'], 'label' => $node['label'], 'level' => $level, 'roman' => !empty($node['roman']), 'month' => null, 'ytd' => null];
                $idx = count($rows) - 1;
                $m = $y = 0.0;
                foreach ($node['children'] as $child) {
                    [$cm, $cy] = $walk($child, $level + 1);
                    $m += $cm;
                    $y += $cy;
                }
                $rows[$idx]['month'] = round($m, 2);
                $rows[$idx]['ytd']   = round($y, 2);

                return [$m, $y];
            }

            $noSource = ($node['mode'] ?? '') === 'none';
            if ($noSource) {
                $hasNoSource = true;
                $rows[] = ['kind' => 'leaf', 'num' => $node['num'], 'label' => $node['label'], 'level' => $level, 'no_source' => true, 'month' => 0.0, 'ytd' => 0.0];

                return [0.0, 0.0];
            }
            $m = round($monthByKey[$node['key']] ?? 0.0, 2);
            $y = round($ytdByKey[$node['key']] ?? 0.0, 2);
            $rows[] = ['kind' => 'leaf', 'num' => $node['num'], 'label' => $node['label'], 'level' => $level, 'no_source' => false, 'month' => $m, 'ytd' => $y];

            return [$m, $y];
        };

        foreach ($this->tree() as $section) {
            [$m, $y] = $walk($section, 0);
            $sectionTotals[$section['num']] = ['month' => round($m, 2), 'ytd' => round($y, 2)];
        }

        $recv = $sectionTotals['I.'];
        $cur  = $sectionTotals['II.'];
        $cap  = $sectionTotals['III.'];

        // IV. INTERNAL CASH GENERATION = I − II
        $icgM = round($recv['month'] - $cur['month'], 2);
        $icgY = round($recv['ytd'] - $cur['ytd'], 2);
        $rows[] = ['kind' => 'computed', 'num' => 'IV.', 'label' => 'INTERNAL CASH GENERATION (I-II)', 'month' => $icgM, 'ytd' => $icgY];

        // V. FINANCING DEFICIT(-)/SURPLUS(+) = IV − III
        $finM = round($icgM - $cap['month'], 2);
        $finY = round($icgY - $cap['ytd'], 2);
        $rows[] = ['kind' => 'computed', 'num' => 'V.', 'label' => 'FINANCING DEFICIT (-)/SURPLUS (+)', 'month' => $finM, 'ytd' => $finY];

        foreach ($this->financingTree() as $section) {
            $walk($section, 0);
        }

        return [
            'fiscal_yr'     => $fy,
            'month'         => $mo,
            'book_id'       => $bookId,
            'rows'          => $rows,
            'has_no_source' => $hasNoSource,
        ];
    }
}
