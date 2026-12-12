<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Statement of Comparison of Budget and Actual Amounts (SCBAA) — read-only, built the same
 * one-query-over-the-ledger way as CashFlowService.php / IncomeStatementService.php, laid out to
 * match NHA's printed SCBAA form:
 *
 *   RECEIPTS                         ORIGINAL | FINAL | ACTUAL (comparable basis) | DIFFERENCE
 *     Services and Business Income
 *     Assistance and Subsidy
 *     Others
 *       Total Receipts
 *   PAYMENTS
 *     Personnel Services
 *     Maintenance and Other Operating Expenses
 *     Capital Expenditures
 *     Reverted to trust funds
 *     Dividends
 *     Financial Expenses
 *       Total Payments
 *   NET RECEIPTS/PAYMENTS
 *
 * DATA SOURCES (everything below is read straight from the live DB — nothing is hand-entered):
 *
 *   ACTUAL AMOUNTS (comparable basis)  — fims.general_ledger, mapped per line to chart-of-accounts
 *     code(s) (see LINE_ITEMS). Receipts are credit-normal revenue (credit − debit); Payments are
 *     debit-normal expense/asset movements (debit − credit). The year-end Closing Entry (a CLOSING
 *     JEV) is excluded so the revenue/expense lines are not zeroed out — same rule as CashFlowService.
 *
 *   BUDGET (Original / Final) — only the PAYMENTS side and the subsidy row have a source in the DB:
 *     • Payments lines (PS / MOOE / Capital / Financial Expenses) ← fims.budget_line_items, summed by
 *       the budgeted account's chart class: proposed_amount = Original, revised_amount (when non-zero,
 *       else proposed) = Final. account_id on budget_line_items is the chart_of_accounts.account_id.
 *     • Assistance and Subsidy ← fims.fund_tracking (SARO / NCA releases) for the fiscal year — the
 *       appropriated National-Government subsidy is the budget figure.
 *     • Services and Business Income, Others, Reverted to trust funds, Dividends have NO budget source
 *       in the schema (NHA does not model projected own-income or those outflows as a budget line), so
 *       their Original/Final print blank. They are still counted as 0 in the Total/Net arithmetic and
 *       in the Difference, exactly as on the printed form.
 *
 *   DIFFERENCE = Final Budget − Actual  (a blank budget is treated as 0, so the column still ties out).
 */
class ScbaaService
{
    private string $tableGl  = 'fims.general_ledger';
    private string $tableCoa = 'fims.chart_of_accounts';

    // Excludes the year-end Closing Entry's lines. Condition on fims.general_ledger aliased `g`.
    private const NOT_CLOSING_SQL = "NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers cj WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')";

    private const SECTIONS = [
        'receipts' => 'RECEIPTS',
        'payments' => 'PAYMENTS',
    ];

    /**
     * Each statement line, in print order.
     *   section  : 'receipts' | 'payments'
     *   label    : printed Particulars text
     *   normal   : 'credit' (receipts/revenue) | 'debit' (payments/expense/asset) — actual sign rule
     *   prefixes : chart_of_accounts.account_code prefixes that feed the ACTUAL amount
     *   codes    : exact account_code(s) (used instead of/with prefixes for narrow lines)
     *   budget   : where the Original/Final BUDGET comes from —
     *                'bli'    : fims.budget_line_items rolled up by the same prefixes/codes
     *                'subsidy': fims.fund_tracking (SARO/NCA) for the year
     *                'none'   : no DB source → budget prints blank (still 0 in the math)
     */
    private const LINE_ITEMS = [
        // ── RECEIPTS (credit-normal) ────────────────────────────────────────
        'services_income'      => ['section' => 'receipts', 'label' => 'Services and Business Income', 'normal' => 'credit', 'prefixes' => ['4-02'],                 'budget' => 'none'],
        'assistance_subsidy'   => ['section' => 'receipts', 'label' => 'Assistance and Subsidy',       'normal' => 'credit', 'prefixes' => ['4-03'],                 'budget' => 'subsidy'],
        'others_receipts'      => ['section' => 'receipts', 'label' => 'Others',                       'normal' => 'credit', 'prefixes' => ['4-01', '4-04', '4-05', '4-06'], 'budget' => 'none'],

        // ── PAYMENTS (debit-normal) ─────────────────────────────────────────
        'personnel_services'   => ['section' => 'payments', 'label' => 'Personnel Services',                              'normal' => 'debit', 'prefixes' => ['5-01'],          'budget' => 'bli'],
        // MOOE is on a budgetary/cash-comparable basis — only 5-02 (operating expenses paid in cash).
        // Non-cash expenses (depreciation 5-05, cost of goods 5-04) are deliberately left out so the
        // Actual column stays comparable to the cash budget, as the printed SCBAA does.
        'mooe'                 => ['section' => 'payments', 'label' => 'Maintenance and Other Operating Expenses',        'normal' => 'debit', 'prefixes' => ['5-02'], 'budget' => 'bli'],
        'capital_expenditures' => ['section' => 'payments', 'label' => 'Capital Expenditures',                            'normal' => 'debit', 'prefixes' => ['1-06', '1-07', '1-08', '1-10'], 'excludeTitleLike' => 'Accumulated', 'budget' => 'bli'],
        'reverted_trust'       => ['section' => 'payments', 'label' => 'Reverted to trust funds',                         'normal' => 'debit', 'codes' => ['2-04-01-010'], 'budget' => 'none'],
        'dividends'            => ['section' => 'payments', 'label' => 'Dividends',                                        'normal' => 'debit', 'codes' => ['2-99-99-090'], 'budget' => 'none'],
        'financial_expenses'   => ['section' => 'payments', 'label' => 'Financial Expenses',                              'normal' => 'debit', 'prefixes' => ['5-03'],          'budget' => 'bli'],
    ];

    /**
     * @param int|null $fiscalYr The fiscal year the statement covers (default: current year)
     * @param int|null $bookId   Optional fims.books filter; null = all books (consolidated)
     */
    public function fetchScbaa(?int $fiscalYr = null, ?int $bookId = null): array
    {
        try {
            $fy   = $fiscalYr ?: (int) date('Y');
            $book = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';

            // ── ACTUAL: one grouped pass over the ledger for the year ──
            $glRows = App\ExecuteRows(
                "SELECT g.account_code,
                        c.account_title,
                        SUM(g.debit)  AS debit,
                        SUM(g.credit) AS credit
                 FROM {$this->tableGl} g
                 JOIN {$this->tableCoa} c ON c.account_code = g.account_code
                 WHERE COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int) = {$fy}{$book}
                   AND " . self::NOT_CLOSING_SQL . "
                 GROUP BY g.account_code, c.account_title",
                'DB'
            ) ?: [];

            $byAccount = [];
            foreach ($glRows as $r) {
                $byAccount[$r['account_code']] = [
                    'title'  => $r['account_title'],
                    'debit'  => (float) $r['debit'],
                    'credit' => (float) $r['credit'],
                ];
            }

            // ── BUDGET: budget_line_items by account, and the year's SARO/NCA subsidy ──
            $budgetByCode = $this->budgetByAccountCode($fy);
            $subsidyBudget = $this->subsidyBudget($fy);

            return [
                'success' => true,
                'data'    => $this->build($fy, $bookId, $byAccount, $budgetByCode, $subsidyBudget),
            ];
        } catch (\Exception $e) {
            App\LogError('ScbaaService::fetchScbaa ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Comparison of Budget and Actual Amounts.'];
        }
    }

    /**
     * Approved budget per chart account_code: Original = SUM(proposed_amount),
     * Final = SUM(revised_amount when non-zero, else proposed_amount), for the fiscal year.
     * budget_line_items.account_id → chart_of_accounts.account_id (the integer key, stored as text).
     *
     * @return array<string,array{original:float,final:float}>
     */
    private function budgetByAccountCode(int $fy): array
    {
        $rows = App\ExecuteRows(
            "SELECT c.account_code,
                    COALESCE(SUM(bli.proposed_amount), 0) AS original,
                    COALESCE(SUM(CASE WHEN COALESCE(bli.revised_amount, 0) <> 0 THEN bli.revised_amount ELSE bli.proposed_amount END), 0) AS final
             FROM fims.budget_line_items bli
             JOIN fims.budget_req br ON br.budget_reference_number = bli.budget_reference_number
             JOIN fims.chart_of_accounts c ON c.account_id::text = bli.account_id::text
             WHERE br.fiscal_yr = {$fy}
             GROUP BY c.account_code",
            'DB'
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $out[$r['account_code']] = ['original' => (float) $r['original'], 'final' => (float) $r['final']];
        }

        return $out;
    }

    /**
     * The National-Government subsidy appropriated for the year = SARO/NCA releases in fims.fund_tracking.
     * Both Original and Final use this figure (fund_tracking has no original/revised split).
     *
     * @return array{original:float,final:float}
     */
    private function subsidyBudget(int $fy): array
    {
        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(ft.amount), 0) AS amt
             FROM fims.fund_tracking ft
             JOIN fims.fund_tracking_type t ON t.fund_tracking_type_id = ft.tracking_type_id
             WHERE ft.fiscal_year = {$fy}
               AND ft.deleted_at IS NULL
               AND t.fund_tracking_code IN ('SARO', 'NCA')",
            'DB'
        );

        $amt = (float) ($row['amt'] ?? 0);

        return ['original' => $amt, 'final' => $amt];
    }

    /** Sum the ACTUAL movement for a line over its mapped accounts, signed to the line's normal side. */
    private function lineActual(array $meta, array $byAccount): float
    {
        $debit = $credit = 0.0;
        foreach ($byAccount as $code => $acct) {
            if (!$this->codeMatches($code, $acct['title'] ?? '', $meta)) {
                continue;
            }
            $debit  += $acct['debit'];
            $credit += $acct['credit'];
        }

        return $meta['normal'] === 'credit' ? ($credit - $debit) : ($debit - $credit);
    }

    /** Budget (original/final) for a line, by its budget source. Returns null when no DB source applies. */
    private function lineBudget(array $meta, array $budgetByCode, array $subsidyBudget): ?array
    {
        if ($meta['budget'] === 'none') {
            return null;
        }
        if ($meta['budget'] === 'subsidy') {
            return $subsidyBudget;
        }
        // 'bli' — roll up budget_line_items whose chart code matches this line's prefixes/codes
        $original = $final = 0.0;
        foreach ($budgetByCode as $code => $amt) {
            if ($this->codeMatches($code, '', $meta)) {
                $original += $amt['original'];
                $final    += $amt['final'];
            }
        }

        return ['original' => $original, 'final' => $final];
    }

    /** Does an account_code (with optional title) belong to this line (prefix/code match, title exclusion)? */
    private function codeMatches(string $code, string $title, array $meta): bool
    {
        $hit = false;
        foreach ($meta['codes'] ?? [] as $exact) {
            if ($code === $exact || strpos($code, $exact) === 0) {
                $hit = true;
                break;
            }
        }
        if (!$hit) {
            foreach ($meta['prefixes'] ?? [] as $prefix) {
                if (strpos($code, $prefix) === 0) {
                    $hit = true;
                    break;
                }
            }
        }
        if (!$hit) {
            return false;
        }
        if (!empty($meta['excludeTitleLike']) && $title !== '' && stripos($title, $meta['excludeTitleLike']) !== false) {
            return false;
        }

        return true;
    }

    /** Assemble the flat, ordered render rows the page and exports draw directly. */
    private function build(int $fy, ?int $bookId, array $byAccount, array $budgetByCode, array $subsidyBudget): array
    {
        $rows = [];
        $sectionTotals = [];      // section => [original, final, actual]
        $hasNoBudgetRow = false;  // drives the "—" footnote

        foreach (self::SECTIONS as $secKey => $secLabel) {
            $rows[] = ['kind' => 'section', 'label' => $secLabel];
            $tOrig = $tFinal = $tActual = 0.0;

            foreach (self::LINE_ITEMS as $meta) {
                if ($meta['section'] !== $secKey) {
                    continue;
                }
                $actual = round($this->lineActual($meta, $byAccount), 2);
                $budget = $this->lineBudget($meta, $budgetByCode, $subsidyBudget);
                $orig   = $budget === null ? null : round($budget['original'], 2);
                $final  = $budget === null ? null : round($budget['final'], 2);
                if ($budget === null) {
                    $hasNoBudgetRow = true;
                }

                $rows[] = [
                    'kind'       => 'line',
                    'label'      => $meta['label'],
                    'original'   => $orig,
                    'final'      => $final,
                    'actual'     => $actual,
                    'difference' => round(($final ?? 0) - $actual, 2),
                    'no_budget'  => $budget === null,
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

        $r = $sectionTotals['receipts'];
        $p = $sectionTotals['payments'];
        $netOrig   = round($r['original'] - $p['original'], 2);
        $netFinal  = round($r['final'] - $p['final'], 2);
        $netActual = round($r['actual'] - $p['actual'], 2);

        $rows[] = [
            'kind'       => 'net',
            'label'      => 'NET RECEIPTS/PAYMENTS',
            'original'   => $netOrig,
            'final'      => $netFinal,
            'actual'     => $netActual,
            'difference' => round($netFinal - $netActual, 2),
        ];

        return [
            'fiscal_yr'       => $fy,
            'book_id'         => $bookId,
            'rows'            => $rows,
            'has_no_budget'   => $hasNoBudgetRow,
        ];
    }
}
