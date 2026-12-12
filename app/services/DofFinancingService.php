<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * DOF Net Domestic Financing — Annex A-5, read-only. The Bureau of the Treasury GOCC "Net Domestic
 * Financing" schedule: a DEBT / BORROWINGS statement, not a cash or income statement. Unlike the other
 * DOF reports (which report flows of cash), each line here is an outstanding loan/bond-payable BALANCE
 * at three dates plus the flows between them:
 *
 *   AMOUNTS OUTSTANDING                         |  FLOWS
 *   Beg. of the Year | Previous Month | Current Month | For the Month | Year to Date
 *
 *   • Beg. of the Year  = the liability's balance at January 1 of the chosen year
 *   • Previous Month    = its balance at the end of the month before the chosen month
 *   • Current Month     = its balance at the end of the chosen month
 *   • For the Month     = Current Month − Previous Month   (net borrowing/(repayment) in the month)
 *   • Year to Date      = Current Month − Beg. of the Year (net borrowing/(repayment) YTD)
 *
 * Each line is config-mapped to loans/bonds-payable chart-of-accounts code(s) (2-01-02 Bills/Bonds/Loans
 * Payable, 2-02 non-bank institutional loans). Balances are credit-normal (credit − debit cumulative),
 * anchored on the book's Opening Balance the same way the Balance Sheet / Cash Flow are. Lines in the
 * printed Annex that have no chart-of-accounts source (the detailed per-institution breakdown, Loans
 * Outlay, savings/time deposits) print a dash and count as zero — the config-mapping layer the user
 * chose: the mapping lives here, nothing is hand-entered, and a gap is closed by mapping a code.
 *
 * The year-end Closing Entry only touches revenue/expense, never liabilities, so it is irrelevant here
 * and not excluded (a liability balance is unaffected by it).
 */
class DofFinancingService
{
    private string $tableGl = 'fims.general_ledger';

    // The printed schedule, in order. Each entry is a heading, or a line with its mapping.
    //   heading : a bold section row (no amounts)
    //   line    : label + codes/prefixes (credit-normal liability), or 'none' (no source → "—")
    //   indent  : visual nesting level (0..2)
    private const SPEC = [
        ['kind' => 'heading', 'label' => '1. Loans Outlay'],
        ['kind' => 'line', 'label' => 'Principal', 'indent' => 1, 'mode' => 'none'],
        ['kind' => 'line', 'label' => 'Interest',  'indent' => 1, 'mode' => 'none'],

        ['kind' => 'heading', 'label' => '2. Net Domestic Bank Borrowings'],
        ['kind' => 'subheading', 'label' => 'Loans Payable to the Monetary System', 'indent' => 1],
        ['kind' => 'line', 'label' => 'Central Bank (Bangko Sentral ng Pilipinas)', 'indent' => 2, 'codes' => ['2-01-02-060']],
        ['kind' => 'line', 'label' => 'Commercial Bank (Loans Payable-Domestic)',  'indent' => 2, 'codes' => ['2-01-02-040']],
        ['kind' => 'subheading', 'label' => 'Bonds Payable', 'indent' => 1],
        ['kind' => 'line', 'label' => 'Bonds Payable-Domestic', 'indent' => 2, 'codes' => ['2-01-02-020']],
        ['kind' => 'line', 'label' => 'Savings Deposit', 'indent' => 1, 'mode' => 'none'],
        ['kind' => 'line', 'label' => 'Time Deposit',    'indent' => 1, 'mode' => 'none'],

        ['kind' => 'heading', 'label' => '3. Other Domestic Bank Borrowings (Non-MS)'],
        ['kind' => 'line', 'label' => 'Interbank Loans Payable',            'indent' => 1, 'codes' => ['2-02-02-050']],
        ['kind' => 'line', 'label' => 'Term Loan Facility',                 'indent' => 1, 'codes' => ['2-01-02-080']],
        ['kind' => 'line', 'label' => 'Other Bills/Bonds/Loans Payable',    'indent' => 1, 'codes' => ['2-01-02-990']],

        ['kind' => 'heading', 'label' => '4. Loans Payable to Non-Bank Institutions'],
        ['kind' => 'line', 'label' => 'GSIS Loans Payable',      'indent' => 1, 'prefixes' => ['2-02-01-020']],
        ['kind' => 'line', 'label' => 'Pag-IBIG Loans Payable',  'indent' => 1, 'prefixes' => ['2-02-01-030']],
        ['kind' => 'line', 'label' => 'Other Institutional Loans Payable', 'indent' => 1, 'prefixes' => ['2-02-01-150']],
    ];

    /**
     * @param int|null $fiscalYr Calendar year of the statement (default: current year)
     * @param int|null $month    Month 1-12 the "Current Month" column covers (default: current month)
     * @param int|null $bookId   Optional fims.books filter; null = all books (consolidated)
     */
    public function fetchFinancing(?int $fiscalYr = null, ?int $month = null, ?int $bookId = null): array
    {
        try {
            $fy = $fiscalYr ?: (int) date('Y');
            $mo = $month && $month >= 1 && $month <= 12 ? $month : (int) date('n');

            // The three "as of" dates (inclusive end-of-day).
            $begOfYear = sprintf('%04d-01-01', $fy);                               // balance at Jan 1 (start of year)
            $currStart = sprintf('%04d-%02d-01', $fy, $mo);
            $prevEnd   = date('Y-m-d', strtotime($currStart . ' -1 day'));         // last day of previous month
            $currEnd   = date('Y-m-t', strtotime($currStart));                     // last day of current month

            return [
                'success' => true,
                'data'    => $this->build($fy, $mo, $bookId, $begOfYear, $prevEnd, $currEnd),
            ];
        } catch (\Exception $e) {
            App\LogError('DofFinancingService::fetchFinancing ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the DOF Net Domestic Financing schedule.'];
        }
    }

    /** Assemble the flat, ordered render rows. */
    private function build(int $fy, int $mo, ?int $bookId, string $begOfYear, string $prevEnd, string $currEnd): array
    {
        // Beginning-of-year balance is the balance the day BEFORE Jan 1 (i.e. everything through Dec 31 prior).
        $begAsOf = date('Y-m-d', strtotime($begOfYear . ' -1 day'));

        $rows = [];
        $hasNoSource = false;

        foreach (self::SPEC as $item) {
            if ($item['kind'] === 'heading') {
                $rows[] = ['kind' => 'heading', 'label' => $item['label']];
                continue;
            }
            if ($item['kind'] === 'subheading') {
                $rows[] = ['kind' => 'subheading', 'label' => $item['label'], 'indent' => $item['indent'] ?? 1];
                continue;
            }

            $noSource = ($item['mode'] ?? '') === 'none';
            if ($noSource) {
                $hasNoSource = true;
                $rows[] = [
                    'kind' => 'line', 'label' => $item['label'], 'indent' => $item['indent'] ?? 1, 'no_source' => true,
                    'beg_year' => 0.0, 'prev_month' => 0.0, 'curr_month' => 0.0, 'flow_month' => 0.0, 'flow_ytd' => 0.0,
                ];
                continue;
            }

            $beg  = round($this->balanceAsOf($item, $begAsOf, $bookId), 2);
            $prev = round($this->balanceAsOf($item, $prevEnd, $bookId), 2);
            $curr = round($this->balanceAsOf($item, $currEnd, $bookId), 2);

            $rows[] = [
                'kind'       => 'line',
                'label'      => $item['label'],
                'indent'     => $item['indent'] ?? 1,
                'no_source'  => false,
                'beg_year'   => $beg,
                'prev_month' => $prev,
                'curr_month' => $curr,
                'flow_month' => round($curr - $prev, 2),
                'flow_ytd'   => round($curr - $beg, 2),
            ];
        }

        return [
            'fiscal_yr'     => $fy,
            'month'         => $mo,
            'book_id'       => $bookId,
            'rows'          => $rows,
            'has_no_source' => $hasNoSource,
        ];
    }

    /**
     * Credit-normal liability balance for a line's mapped accounts as of $asOf (inclusive): the book's
     * Opening Balance anchor for $asOf's year + the GL (credit − debit) postings from that anchor's
     * January 1 through $asOf. Mirrors the anchoring the Balance Sheet / Cash Flow use, so a balance
     * here agrees with those statements.
     */
    private function balanceAsOf(array $line, string $asOf, ?int $bookId): float
    {
        $year   = (int) substr($asOf, 0, 4);
        $match  = $this->matchSql('g.account_code', $line);
        $matchO = $this->matchSql('ob.account_code', $line);
        $book   = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
        $bookOb = $bookId !== null ? ' AND ob.book_id = ' . (int) $bookId : '';

        $row = App\ExecuteRow(
            "WITH anchor AS (
                 SELECT b.book_id, (SELECT MAX(o.fiscal_yr) FROM fims.opening_balances o WHERE o.book_id = b.book_id AND o.fiscal_yr <= {$year}) AS a
                 FROM fims.books b
             )
             SELECT (SELECT COALESCE(SUM(ob.credit - ob.debit), 0)
                       FROM fims.opening_balances ob JOIN anchor an ON an.book_id = ob.book_id AND ob.fiscal_yr = an.a
                      WHERE {$matchO}{$bookOb})
                  + (SELECT COALESCE(SUM(g.credit - g.debit), 0)
                       FROM {$this->tableGl} g LEFT JOIN anchor an ON an.book_id = g.book_id
                      WHERE {$match}
                        AND g.posting_date >= make_date(COALESCE(an.a, {$year}), 1, 1)
                        AND g.posting_date <= DATE '{$asOf}'{$book}) AS bal",
            'DB'
        );

        return (float) ($row['bal'] ?? 0);
    }

    /** Build an account_code match condition (exact codes and/or prefixes) for the given column expression. */
    private function matchSql(string $col, array $line): string
    {
        $conds = [];
        foreach ($line['codes'] ?? [] as $code) {
            $conds[] = "{$col} = '" . str_replace("'", "''", $code) . "'";
        }
        foreach ($line['prefixes'] ?? [] as $prefix) {
            $conds[] = "{$col} LIKE '" . str_replace("'", "''", $prefix) . "%'";
        }

        return $conds ? '(' . implode(' OR ', $conds) . ')' : '1 = 0';
    }
}
