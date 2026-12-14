<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Statement of Comparison of Budget and Actual Amounts (SCBAA) — read-only.
 *
 * All of the account-code → statement-line mapping and the budget/actual sourcing now live in the
 * database view fims.v_scbaa_figures (see _assets/sql/01 - fims/02 - alter_table/101 - v_scbaa_figures.sql).
 * This service is a thin reader: it sums the view for the requested year/book scope and assembles the
 * printed hierarchy (RECEIPTS / PAYMENTS sections, Total lines, NET RECEIPTS/PAYMENTS).
 *
 * The view emits ACTUAL per book and BUDGET on book_id IS NULL (budget is agency-wide — the budget
 * tables have no book_id), so:
 *   • Consolidated (all books): WHERE fiscal_yr = ?            → actual summed over books, budget once.
 *   • One book:                 … AND (book_id = ? OR book_id IS NULL)
 *
 * budget_src distinguishes a real zero budget from "no DB source": lines flagged 'none' (own-income
 * receipts, reverted-to-trust, dividends) print a dash for Original/Final and count as 0 in the math.
 * DIFFERENCE = Final Budget − Actual.
 */
class ScbaaService
{
    private string $view     = 'fims.v_scbaa_figures';
    private string $catalog  = 'fims.v_scbaa_lines';

    /** The printed section order and headings. */
    private const SECTIONS = [
        'receipts' => 'RECEIPTS',
        'payments' => 'PAYMENTS',
    ];

    /**
     * @param int|null $fiscalYr The fiscal year the statement covers (default: current year)
     * @param int|null $bookId   Optional fims.books filter; null = all books (consolidated)
     */
    public function fetchScbaa(?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            // Book scope lives in the JOIN condition (not WHERE) so the LEFT JOIN still returns every
            // catalog line for a book/year that has no data. Budget sits on book_id IS NULL, so it is
            // always included; actual is restricted to the chosen book (all books when none is given).
            $bookJoin = $bookId !== null ? ' AND (f.book_id = ' . (int) $bookId . ' OR f.book_id IS NULL)' : '';

            $rows = App\ExecuteRows(
                "SELECT l.line_key, l.section, l.label, l.sort_order, l.budget_src,
                        COALESCE(SUM(f.budget_original), 0) AS budget_original,
                        COALESCE(SUM(f.budget_final), 0)    AS budget_final,
                        COALESCE(SUM(f.actual_amount), 0)   AS actual_amount
                 FROM {$this->catalog} l
                 LEFT JOIN {$this->view} f
                        ON f.line_key = l.line_key AND f.fiscal_yr = {$fy}{$bookJoin}
                 GROUP BY l.line_key, l.section, l.label, l.sort_order, l.budget_src
                 ORDER BY l.sort_order",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->build($fy, $bookId, $rows)];
        } catch (\Exception $e) {
            App\LogError('ScbaaService::fetchScbaa ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Comparison of Budget and Actual Amounts.'];
        }
    }

    /** Assemble the flat, ordered render rows the page and exports draw directly. */
    private function build(int $fy, ?int $bookId, array $viewRows): array
    {
        // Index the view rows by section for easy section-by-section assembly.
        $bySection = ['receipts' => [], 'payments' => []];
        foreach ($viewRows as $r) {
            $sec = $r['section'];
            if (!isset($bySection[$sec])) {
                continue;
            }
            $bySection[$sec][] = $r;
        }

        $rows = [];
        $sectionTotals = [];
        $hasNoBudgetRow = false;

        foreach (self::SECTIONS as $secKey => $secLabel) {
            $rows[] = ['kind' => 'section', 'label' => $secLabel];
            $tOrig = $tFinal = $tActual = 0.0;

            foreach ($bySection[$secKey] as $r) {
                $noBudget = ($r['budget_src'] === 'none');
                $actual   = round((float) $r['actual_amount'], 2);
                $orig     = $noBudget ? null : round((float) $r['budget_original'], 2);
                $final    = $noBudget ? null : round((float) $r['budget_final'], 2);
                if ($noBudget) {
                    $hasNoBudgetRow = true;
                }

                $rows[] = [
                    'kind'       => 'line',
                    'label'      => $r['label'],
                    'original'   => $orig,
                    'final'      => $final,
                    'actual'     => $actual,
                    'difference' => round(($final ?? 0) - $actual, 2),
                    'no_budget'  => $noBudget,
                ];

                $tOrig   += $orig ?? 0;
                $tFinal  += $final ?? 0;
                $tActual += $actual;
            }

            $tOrig = round($tOrig, 2);
            $tFinal = round($tFinal, 2);
            $tActual = round($tActual, 2);
            $sectionTotals[$secKey] = ['original' => $tOrig, 'final' => $tFinal, 'actual' => $tActual];

            $rows[] = [
                'kind'       => 'total',
                'label'      => $secKey === 'receipts' ? 'Total Receipts' : 'Total Payments',
                'original'   => $tOrig,
                'final'      => $tFinal,
                'actual'     => $tActual,
                'difference' => round($tFinal - $tActual, 2),
            ];
        }

        $r = $sectionTotals['receipts'] ?? ['original' => 0, 'final' => 0, 'actual' => 0];
        $p = $sectionTotals['payments'] ?? ['original' => 0, 'final' => 0, 'actual' => 0];
        $netFinal  = round($r['final'] - $p['final'], 2);
        $netActual = round($r['actual'] - $p['actual'], 2);

        $rows[] = [
            'kind'       => 'net',
            'label'      => 'NET RECEIPTS/PAYMENTS',
            'original'   => round($r['original'] - $p['original'], 2),
            'final'      => $netFinal,
            'actual'     => $netActual,
            'difference' => round($netFinal - $netActual, 2),
        ];

        return [
            'fiscal_yr'     => $fy,
            'book_id'       => $bookId,
            'rows'          => $rows,
            'has_no_budget' => $hasNoBudgetRow,
        ];
    }
}
