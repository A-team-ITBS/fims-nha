<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * DOF Statement of Cash Flow (treasury, cash-basis monthly) — read-only, Bureau of the Treasury GOCC
 * format (NOT the GAM/PPSAS Statement of Cash Flows that CashFlowService.php produces). The treasury
 * "Statement of Cash Flow / For the Month of <Month> <Year>" form: Beginning Balance, Add: Cash Inflow
 * (Operating + Other Receipts), Less: Cash Outflow (Current / Other Current Expenditures, Reversions,
 * Dividends, Capital Expenditures), then Ending Balance.
 *
 * SINGLE SOURCE OF TRUTH FOR THE MAPPING — the per-line account mapping lives in the DB view
 * `fims.v_dof_cash_flow` (see _assets/sql/01 - fims/03 - views/03 - fims_v_dof_reports.sql), NOT here.
 * This service only holds the printed LAYOUT (section/group order, labels, which lines have no source)
 * and reads each mapped line's amount from the view by `line_key`. That keeps the account mapping in one
 * place (editable in SQL, queryable by BI tools) while the subtotals, Beginning/Ending Balance roll
 * forward, and the "—" presentation stay in PHP.
 *
 * The view already: filters by posting_date year/month, excludes the year-end CLOSING JEV, maps each
 * account to exactly one line (most-specific-wins), and signs each amount as a positive magnitude on the
 * line's normal side. Lines flagged 'none' below have no account mapped — they print "—" and count as 0.
 *
 * Beginning Balance (cash 1-01 at the day before the month, anchored on opening_balances) is still
 * computed here — it is a running balance, not a per-line flow, so it is not in the view. Ending Balance
 * is the statement's own arithmetic (Beginning + Total Cash Inflow − Total Cash Outflow).
 */
class DofCashFlowService
{
    private string $tableGl = 'fims.general_ledger';
    private string $tableView = 'fims.v_dof_cash_flow';

    // Excludes the year-end Closing Entry's lines — only used by cashBalanceBefore() (the view already
    // excludes CLOSING for the line amounts). Condition on fims.general_ledger aliased `g`.
    private const NOT_CLOSING_SQL = "NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers cj WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')";

    // The printed statement, in order. 'key' = the view's line_key (its amount comes from the view);
    // 'mode' => 'none' = a printed line with no mapped account (prints "—", counts as 0).
    private const SPEC = [
        [
            'section' => 'inflow', 'heading' => 'Add: Cash Inflow',
            'groups'  => [
                [
                    'label' => 'Operating Receipts', 'total_label' => 'Total Operating Receipts',
                    'lines' => [
                        ['label' => 'Collection of Receivables from awardees/ beneficiaries', 'key' => 'collection_receivables'],
                        ['label' => 'Collection of Income',                                  'key' => 'collection_income'],
                    ],
                ],
                [
                    'label' => 'Others Receipts', 'total_label' => 'Total Other Receipts',
                    'lines' => [
                        ['label' => 'Collection of Administration Fee',          'mode' => 'none'],
                        ['label' => 'Collection from DPWH/DOTr',                 'mode' => 'none'],
                        ['label' => 'Interest Income on Bank Deposit',          'key' => 'interest_income'],
                        ['label' => 'Miscellaneous Income/ Other collections',  'key' => 'misc_income'],
                        ['label' => 'Rental Income from DOTC',                  'mode' => 'none'],
                    ],
                ],
            ],
        ],
        [
            'section' => 'outflow', 'heading' => 'Less: Cash Outflow',
            'groups'  => [
                [
                    'label' => 'Current Operating Expenditures', 'total_label' => 'Total Current Operating Expenditures',
                    'lines' => [
                        ['label' => 'Personnel Services',                     'key' => 'personnel_services'],
                        ['label' => 'Maintenance & Other Operating Expense',  'key' => 'mooe'],
                    ],
                ],
                [
                    'label' => 'Other Current Expenditures', 'total_label' => 'Total Other Current Expenditures',
                    'lines' => [
                        ['label' => 'Financial Expenses',                   'key' => 'financial_expenses'],
                        ['label' => 'Purchase of office supplies & materials', 'mode' => 'none'],
                        ['label' => 'Payment of prepaid expenses',          'mode' => 'none'],
                        ['label' => 'Payment of guaranty deposits',         'mode' => 'none'],
                    ],
                ],
                [
                    'label' => 'Reverted to Trust Funds', 'total_label' => 'Total Reverted to Trust Funds',
                    'lines' => [
                        ['label' => 'NHA General Fund', 'key' => 'reverted_nha_gf'],
                    ],
                ],
                [
                    'label' => 'Other Cash Outflows', 'total_label' => 'Total Other Cash Outflows',
                    'lines' => [
                        ['label' => 'Dividends paid to GCMCC', 'key' => 'dividends'],
                    ],
                ],
                [
                    'label' => 'Capital Expenditures', 'total_label' => 'Total Capital Expenditures',
                    'lines' => [
                        ['label' => 'Construction in progress',                            'mode' => 'none'],
                        ['label' => 'Purchase of equipment and motor vehicles',            'key' => 'purchase_equipment'],
                        ['label' => 'Payment to contractors (other housing programs)',     'key' => 'payment_contractors'],
                        ['label' => 'Resettlement projects for AFP/PNP',                   'mode' => 'none'],
                        ['label' => 'Housing for Families living along Danger Areas',       'mode' => 'none'],
                        ['label' => 'Emergency Housing Assistance for Calamity Victims',    'mode' => 'none'],
                        ['label' => 'Various Resettlement Program',                        'key' => 'various_resettlement'],
                        ['label' => 'Housing Program for Typhoon Yolanda Victims',          'mode' => 'none'],
                        ['label' => "Resettlement Program for ISFs- Supreme Court's",       'mode' => 'none'],
                    ],
                ],
            ],
        ],
    ];

    /**
     * @param int|null $fiscalYr Calendar year of the statement (default: current year)
     * @param int|null $month    Month 1-12 the statement covers (default: current month)
     * @param int|null $bookId   Optional fims.books filter; null = all books (consolidated)
     */
    public function fetchCashFlow(?int $fiscalYr = null, ?int $month = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $mo = $month && $month >= 1 && $month <= 12 ? $month : (int) date('n');
            $book = $bookId !== null ? ' AND book_id = ' . (int) $bookId : '';

            // Each mapped line's amount for the month, straight from the view (consolidated across books
            // unless a book is picked). The view owns the account mapping, signing and CLOSING exclusion.
            $rows = App\ExecuteRows(
                "SELECT line_key, SUM(amount) AS amount
                   FROM {$this->tableView}
                  WHERE fiscal_yr = {$fy} AND month = {$mo}{$book}
                  GROUP BY line_key",
                'DB'
            ) ?: [];

            $amounts = [];
            foreach ($rows as $r) {
                $amounts[$r['line_key']] = (float) $r['amount'];
            }

            $from = sprintf('%04d-%02d-01', $fy, $mo);
            $beginning = $this->cashBalanceBefore($from, $bookId);

            return [
                'success' => true,
                'data'    => $this->build($fy, $mo, $bookId, $amounts, $beginning),
            ];
        } catch (\Exception $e) {
            App\LogError('DofCashFlowService::fetchCashFlow ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the DOF Statement of Cash Flow.'];
        }
    }

    /** Assemble the flat, ordered render rows the page and exports draw directly. */
    private function build(int $fy, int $mo, ?int $bookId, array $amounts, float $beginning): array
    {
        $rows = [];
        $hasNoSource = false;
        $totalInflow = 0.0;
        $totalOutflow = 0.0;

        $rows[] = ['kind' => 'begin', 'label' => 'Beginning Balance', 'amount' => round($beginning, 2)];

        foreach (self::SPEC as $section) {
            $rows[] = ['kind' => 'heading', 'label' => $section['heading']];
            $sectionTotal = 0.0;

            foreach ($section['groups'] as $group) {
                $rows[] = ['kind' => 'group', 'label' => $group['label']];
                $groupTotal = 0.0;

                foreach ($group['lines'] as $line) {
                    $noSource = ($line['mode'] ?? '') === 'none';
                    $amount   = $noSource ? 0.0 : round($amounts[$line['key']] ?? 0.0, 2);
                    if ($noSource) {
                        $hasNoSource = true;
                    }
                    $rows[] = [
                        'kind'      => 'line',
                        'label'     => $line['label'],
                        'amount'    => $amount,
                        'no_source' => $noSource,
                    ];
                    $groupTotal += $amount;
                }

                $groupTotal = round($groupTotal, 2);
                $rows[] = ['kind' => 'subtotal', 'label' => $group['total_label'], 'amount' => $groupTotal];
                $sectionTotal += $groupTotal;
            }

            $sectionTotal = round($sectionTotal, 2);
            if ($section['section'] === 'inflow') {
                $rows[] = ['kind' => 'total', 'label' => 'Total Cash Inflow', 'amount' => $sectionTotal];
                $rows[] = ['kind' => 'available', 'label' => 'Total Cash Available', 'amount' => round($beginning + $sectionTotal, 2)];
                $totalInflow = $sectionTotal;
            } else {
                $rows[] = ['kind' => 'total', 'label' => 'Total Cash Outflow', 'amount' => $sectionTotal];
                $totalOutflow = $sectionTotal;
            }
        }

        $rows[] = ['kind' => 'ending', 'label' => 'Ending Balance', 'amount' => round($beginning + $totalInflow - $totalOutflow, 2)];

        return [
            'fiscal_yr'     => $fy,
            'month'         => $mo,
            'book_id'       => $bookId,
            'rows'          => $rows,
            'has_no_source' => $hasNoSource,
        ];
    }

    /**
     * Cash and Cash Equivalents (1-01 accounts) balance the day before $beforeDate (YYYY-MM-DD), per book.
     * Anchored at the start-year's Opening Balance (its record-only OPENING JEV) + the 1-01 GL postings from
     * that January 1 up to the day before $beforeDate — the same anchoring rule CashFlowService uses, so the
     * Beginning Balance agrees with the GAM Cash Flow and Balance Sheet. (A running balance, so computed from
     * the ledger directly rather than the per-line flow view.)
     */
    private function cashBalanceBefore(string $beforeDate, ?int $bookId): float
    {
        $startYear = (int) substr($beforeDate, 0, 4);
        $book      = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
        $bookOb    = $bookId !== null ? ' AND ob.book_id = ' . (int) $bookId : '';

        // January-1 anchor balance of the start year (latest Opening Balance at or before that year).
        $anchorRow = App\ExecuteRow(
            "WITH anchor AS (
                 SELECT b.book_id, (SELECT MAX(o.fiscal_yr) FROM fims.opening_balances o WHERE o.book_id = b.book_id AND o.fiscal_yr <= {$startYear}) AS a
                 FROM fims.books b
             )
             SELECT (SELECT COALESCE(SUM(ob.debit - ob.credit), 0)
                       FROM fims.opening_balances ob JOIN anchor an ON an.book_id = ob.book_id AND ob.fiscal_yr = an.a
                      WHERE ob.account_code LIKE '1-01%'{$bookOb})
                  + (SELECT COALESCE(SUM(g.debit - g.credit), 0)
                       FROM {$this->tableGl} g LEFT JOIN anchor an ON an.book_id = g.book_id
                      WHERE g.account_code LIKE '1-01%'
                        AND COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int) < {$startYear}
                        AND COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int) >= COALESCE(an.a, 0)" . $book . ") AS bal",
            'DB'
        );
        $janOne = (float) ($anchorRow['bal'] ?? 0);

        // Plus 1-01 movements from Jan 1 of the start year up to (not including) the month start.
        $moveRow = App\ExecuteRow(
            "SELECT COALESCE(SUM(g.debit - g.credit), 0) AS d
               FROM {$this->tableGl} g
              WHERE g.account_code LIKE '1-01%'
                AND g.posting_date >= DATE '{$startYear}-01-01'
                AND g.posting_date <  DATE '{$beforeDate}'{$book}
                AND " . self::NOT_CLOSING_SQL,
            'DB'
        );

        return $janOne + (float) ($moveRow['d'] ?? 0);
    }
}
