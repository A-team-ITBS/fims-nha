<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Statement of Cash Flows, read-only, built from fims.general_ledger — same one-query-over-the-
 * ledger approach as IncomeStatementService.php / BalanceSheetService.php. Laid out to match NHA's
 * printed "Statements of Cash Flow" exactly (Operating / Investing / Financing Activities, Note
 * column, Current Year / Previous Year).
 *
 * Supports both Direct and Indirect methods:
 *   - Indirect Method (default): reconciles from Net Income → Operating Cash Flow via adjustments for
 *     non-cash items (depreciation, amortization) and the year's changes in working capital
 *     (current receivables/inventories and current liabilities — NOT cash itself, which is the result).
 *   - Direct Method: every line is a named cash inflow or outflow, not a reconciliation from surplus.
 *
 * Year-end Closing Entry: its lines (a CLOSING JEV dated Dec 31 — ClosingBalanceService) are left out
 * of every movement here (NOT_CLOSING_SQL). It only moves the year's revenue/expense result into
 * Equity — no cash moves — but it reverses every Revenue/Expense account, so counted in it would zero
 * the revenue/expense-based lines (and Net Income, which IncomeStatementService already excludes it from).
 *
 * How each line is derived
 *   Unlike the Income Statement/Balance Sheet (which roll up by chart-of-accounts hierarchy),
 *   this statement's lines are specific NHA program/agency labels that don't correspond to chart
 *   groups, so LINE_ITEMS below hand-maps each printed line to the chart_of_accounts code(s) that
 *   actually carry it. Each line is one of:
 *     - 'net'   : credit-normal or debit-normal net movement for the year (one column value)
 *     - 'debit' / 'credit' : gross movement on ONE side only, for lines that split a single
 *       account's debits and credits across two different statement rows (e.g. Trust Liabilities:
 *       credits received show under Operating inflows, debits paid out show under outflows — net
 *       would hide both).
 *   A handful of printed lines (Bayanihan Act BTr refund, Expropriated Account closure, and 5 of
 *   the 6 "Disbursements made for:" project lines) have no dedicated chart-of-accounts code in the
 *   current chart — same kind of data gap already documented for CRDJ/CKDJ/ADADJ. They print as
 *   their own row at 0 rather than being silently dropped, so the layout matches the printed form;
 *   see NO_ACCOUNT_LINES.
 *   "Various Resettlement Projects" and "Other housing programs/projects" DO have a source: NHA
 *   keeps program-dedicated current/savings accounts for them (1-01-02-030-02, -03, -04), so those
 *   two lines use the net movement of those specific cash accounts instead of 0.
 *
 * Cash and Cash Equivalents, Beginning/Ending
 *   Beginning = the 1-01 accounts' balance at January 1, per book, by the same rule as the Balance
 *   Sheet (BalanceSheetService::anchorCte()): the book's Opening Balance for that year (its record-only
 *   OPENING JEV, alter 93) if it has one; else its latest earlier Opening Balance + the GL postings
 *   since; else every posting before the year. See cashBalanceBefore().
 *   Ending is NOT re-queried — it is Beginning + Net Increase/(Decrease), the statement's own
 *   arithmetic, so the three activity sections and the cash roll-forward always tie out.
 */
class CashFlowService
{
    private string $tableGl  = 'fims.general_ledger';
    private string $tableCoa = 'fims.chart_of_accounts';

    // Excludes the year-end Closing Entry's lines (see the class doc comment). Condition on fims.general_ledger aliased `g`.
    private const NOT_CLOSING_SQL = "NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers cj WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')";

    private const SECTIONS = [
        'operating' => 'CASH FLOWS FROM OPERATING ACTIVITIES',
        'investing' => 'CASH FLOWS FROM INVESTING ACTIVITIES',
        'financing' => 'CASH FLOWS FROM FINANCING ACTIVITIES',
    ];

    // key => [label, section, mode, normal ('debit'|'credit'), codes (exact) | prefixes, excludeTitleLike?]
    // mode 'net': signed so a positive value is always a cash INFLOW and a negative value an OUTFLOW,
    // regardless of the account's own debit/credit-normal side.
    //
    // This is the DEFAULT "standard" layout (Consolidated + Condensed). At runtime the editable layout
    // comes from CashFlowDetailedLineService::buildStandardLineItems() (fims.cash_flow_detailed_lines,
    // layout='standard'), which seeds itself from this constant, so a fresh install matches it exactly.
    public const LINE_ITEMS = [
        // ── Operating: inflows ──────────────────────────────────────────────
        'subsidy_ng'              => ['label' => 'Subsidy from National Government',                         'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-03-01-010']],
        'trust_fund_borrowed'     => ['label' => 'Cash borrowed from (reverted to) trust funds',              'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['2-04-01-010']],
        'collections_awardees'    => ['label' => 'Collections from awardees/beneficiaries',                   'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['1-03-01-160', '1-03-01-270']],
        'other_collections'       => ['label' => 'Other collections',                                         'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'prefixes' => ['4-02-01']],
        'interest_earned'         => ['label' => 'Interest earned on savings/time deposit',                   'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-02-02-210']],
        'trust_fund_received'     => ['label' => 'Trust Fund received from other agencies',                   'section' => 'operating', 'mode' => 'credit', 'normal' => 'credit', 'codes' => ['2-04-01-020']],
        'cash_donations'          => ['label' => 'Cash Donations Received',                                   'section' => 'operating', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-04-02-010']],
        'btr_refund_ra11469'      => ['label' => 'Refund from BTr re: Remittance in compliance to RA No. 11469 (Bayanihan to Heal as One Act)', 'section' => 'operating', 'mode' => 'none'],
        'expropriated_closure'    => ['label' => 'Proceeds from Closure of Expropriated Account',             'section' => 'operating', 'mode' => 'none'],

        // ── Operating: outflows ─────────────────────────────────────────────
        'cash_paid_suppliers'     => ['label' => 'Cash paid to suppliers and employees',                      'section' => 'operating', 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['5-01', '5-02'], 'excludePrefixes' => ['5-02-14']],
        'disb_calamity'           => ['label' => 'Various calamity projects',                                 'section' => 'operating', 'mode' => 'none', 'indent' => true],
        'disb_resettlement'       => ['label' => 'Various resettlement projects',                             'section' => 'operating', 'mode' => 'net', 'normal' => 'debit', 'codes' => ['1-01-02-030-02'], 'indent' => true],
        'disb_marawi'             => ['label' => 'Rehabilitation of most affected areas in Marawi City',      'section' => 'operating', 'mode' => 'none', 'indent' => true],
        'disb_afp_pnp'            => ['label' => 'AFP/PNP Housing',                                           'section' => 'operating', 'mode' => 'none', 'indent' => true],
        'disb_relocation'         => ['label' => 'Northrail/Southrail/North Triangle Relocation Projects',    'section' => 'operating', 'mode' => 'none', 'indent' => true],
        'disb_other_housing'      => ['label' => 'Other housing programs/projects',                           'section' => 'operating', 'mode' => 'net', 'normal' => 'debit', 'codes' => ['1-01-02-030-03', '1-01-02-030-04'], 'indent' => true],
        'remittances_trust'       => ['label' => 'Remittances to other agencies under Trust Agreement',       'section' => 'operating', 'mode' => 'debit', 'normal' => 'debit', 'codes' => ['2-04-01-020']],
        'financial_expenses'      => ['label' => 'Financial expenses',                                        'section' => 'operating', 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['5-03']],

        // ── Investing ────────────────────────────────────────────────────────
        'purchase_ppe'            => ['label' => 'Purchase of property and equipment',                        'section' => 'investing', 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['1-06'], 'excludeTitleLike' => '%Accumulated%'],
        'sale_unserviceable'      => ['label' => 'Collections on sale of unserviceable property',              'section' => 'investing', 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-05-01-170']],

        // ── Financing ────────────────────────────────────────────────────────
        'dividends_paid'          => ['label' => 'Dividends paid to the National Government',                 'section' => 'financing', 'mode' => 'net', 'normal' => 'debit', 'codes' => ['2-99-99-090']],
    ];

    /**
     * A GL posting falls in the statement's "current" window: a posting_date between $from and $to
     * (either bound optional) when a Period Covered is given, otherwise the whole fiscal year $fy
     * (fiscal_yr, or posting_date's year when fiscal_yr is null). $from/$to must already be validated
     * as YYYY-MM-DD by the caller (the route does); they are inlined as SQL date literals.
     */
    private function windowSql(string $alias, int $fy, ?string $from, ?string $to): string
    {
        $conds = [];
        if ($from !== null) {
            $conds[] = "{$alias}.posting_date >= DATE '{$from}'";
        }
        if ($to !== null) {
            $conds[] = "{$alias}.posting_date <= DATE '{$to}'";
        }
        if ($conds) {
            return '(' . implode(' AND ', $conds) . ')';
        }

        return 'COALESCE(' . $alias . '.fiscal_yr, EXTRACT(YEAR FROM ' . $alias . '.posting_date)::int) = ' . $fy;
    }

    /** True when a Period Covered date range is in effect (so the "previous year" column is not applicable). */
    private function periodActive(?string $from, ?string $to): bool
    {
        return $from !== null || $to !== null;
    }

    /**
     * @param int|null    $fiscalYr   The fiscal year this statement covers (default: current year)
     * @param int|null    $bookId     Optional fims.books filter; null = all books
     * @param string      $method     'indirect' (default) or 'direct' cash flow method
     * @param string|null $periodFrom Optional Period Covered start date (YYYY-MM-DD); narrows the current column
     * @param string|null $periodTo   Optional Period Covered end date (YYYY-MM-DD)
     *
     * When a Period Covered is given, the current column covers exactly that date range (and the
     * Previous-Year column is not applicable — it is zero), the beginning cash is anchored at the
     * range's start instead of January 1.
     */
    public function fetchCashFlow(?int $fiscalYr = null, ?int $bookId = null, string $method = 'indirect', ?string $periodFrom = null, ?string $periodTo = null): array
    {
        if ($method !== 'direct') {
            return $this->fetchCashFlowIndirect($fiscalYr, $bookId, $periodFrom, $periodTo);
        }

        try {
            $fy      = $fiscalYr ?: (int) date('Y');
            $prev    = $fy - 1;
            $active  = $this->periodActive($periodFrom, $periodTo);
            $book    = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
            $winCur  = $this->windowSql('g', $fy, $periodFrom, $periodTo);
            $winPrev = $active ? '1 = 0' : $this->windowSql('g', $prev, null, null);

            $rows = App\ExecuteRows(
                "SELECT g.account_code,
                        c.account_title,
                        SUM(CASE WHEN {$winCur}  THEN g.debit  ELSE 0 END) AS debit_cur,
                        SUM(CASE WHEN {$winCur}  THEN g.credit ELSE 0 END) AS credit_cur,
                        SUM(CASE WHEN {$winPrev} THEN g.debit  ELSE 0 END) AS debit_prev,
                        SUM(CASE WHEN {$winPrev} THEN g.credit ELSE 0 END) AS credit_prev
                 FROM {$this->tableGl} g
                 JOIN {$this->tableCoa} c ON c.account_code = g.account_code
                 WHERE ({$winCur} OR {$winPrev}){$book}
                   AND " . self::NOT_CLOSING_SQL . "
                 GROUP BY g.account_code, c.account_title",
                'DB'
            ) ?: [];

            $beginCur  = $this->cashBalanceBefore($fy, $bookId, $active ? $periodFrom : null);
            $beginPrev = $active ? 0.0 : $this->cashBalanceBefore($prev, $bookId);

            return ['success' => true, 'method' => 'direct', 'data' => $this->build($rows, $fy, $prev, $bookId, $beginCur, $beginPrev) + $this->jevNotes($fy, $bookId)];
        } catch (\Exception $e) {
            App\LogError('CashFlowService::fetchCashFlow ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Cash Flows.'];
        }
    }

    /**
     * The columns shown on the Consolidated statement, as book-id groups: Main Office folds CISFA into
     * it (books 1 + 2 → one "Main Office" column); NGC (3) and MPLC/PPMO (4) stand alone. Each column's
     * value is the sum of its member books. Only columns with at least one existing book are kept.
     *
     * @return array{columns: array<int, array<int>>, books: array<int, array{book_id:int,name:string}>, members: array<int>}
     */
    private function consolidatedColumns(): array
    {
        $nameOf = [];
        foreach (App\ExecuteRows("SELECT book_id, name FROM fims.books WHERE book_id IN (1, 2, 3, 4)", 'DB') ?: [] as $b) {
            $nameOf[(int) $b['book_id']] = $b['name'];
        }

        // Column groupings by book-id. Main Office folds CISFA into it (books 1 + 2); the column label
        // is its member books' names joined, so a combined column reads "Main Office / CISFA".
        $defs = [
            ['book_id' => 1, 'members' => [1, 2]],   // Main Office + CISFA
            ['book_id' => 3, 'members' => [3]],      // NGC
            ['book_id' => 4, 'members' => [4]],      // MPLC / PPMO
        ];

        $columns = [];
        $books   = [];
        foreach ($defs as $d) {
            $members = array_values(array_intersect($d['members'], array_keys($nameOf)));
            if (!$members) {
                continue;
            }
            $columns[$d['book_id']] = $members;
            $books[] = ['book_id' => $d['book_id'], 'name' => implode(' / ', array_map(static fn ($m) => $nameOf[$m], $members))];
        }

        return ['columns' => $columns, 'books' => $books, 'members' => array_values(array_unique(array_merge([], ...array_values($columns))))];
    }

    /**
     * Consolidated Statement of Cash Flows — one column per NHA office grouping (Main Office [+ CISFA],
     * NGC, MPLC/PPMO) side by side plus a TOTAL column, for a single fiscal year. Mirrors the printed
     * NHA "Consolidated Statements of Cash Flow" form.
     *
     * Reuses fetchCashFlow() once per member book and pivots those single-book results into the column
     * groups, so every column is the sum of its member books and the TOTAL is their sum — the three
     * activity sections and the cash roll-forward tie out exactly, as in the single-book view. Honours
     * the chosen method: 'direct' gives the named cash-flow lines per column, 'indirect' the Net-Income
     * reconciliation per column.
     *
     * @param int|null    $fiscalYr   The fiscal year this statement covers (default: current year)
     * @param string      $method     'indirect' (default) or 'direct' cash flow method
     * @param string|null $periodFrom Optional Period Covered start date (YYYY-MM-DD)
     * @param string|null $periodTo   Optional Period Covered end date (YYYY-MM-DD)
     */
    public function fetchCashFlowConsolidated(?int $fiscalYr = null, string $method = 'indirect', ?string $periodFrom = null, ?string $periodTo = null): array
    {
        try {
            $fy     = $fiscalYr ?: (int) date('Y');
            $method = $method === 'direct' ? 'direct' : 'indirect';

            ['columns' => $columns, 'books' => $books, 'members' => $memberIds] = $this->consolidatedColumns();

            // Each member book's single-book statement, reusing all existing derivation logic.
            $perBook = [];
            foreach ($memberIds as $bid) {
                $res = $this->fetchCashFlow($fy, $bid, $method, $periodFrom, $periodTo);
                if (empty($res['success'])) {
                    return ['success' => false, 'message' => 'Failed to fetch book ' . $bid . ' for consolidation.'];
                }
                $perBook[$bid] = $res['data'];
            }

            $data = $method === 'direct'
                ? $this->pivotDirect($perBook, $columns)
                : $this->pivotIndirect($perBook, $columns);

            return [
                'success' => true,
                'method'  => $method,
                'data'    => ['fiscal_yr' => $fy, 'books' => $books] + $data,
            ];
        } catch (\Exception $e) {
            App\LogError('CashFlowService::fetchCashFlowConsolidated ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Consolidated Statement of Cash Flows.'];
        }
    }

    /**
     * Pivot the per-book direct-method results (sections + lines) into column groups + TOTAL.
     * $columns maps each column's id to its member book-ids (a column's value is the members' sum).
     */
    private function pivotDirect(array $perBook, array $columns): array
    {
        $template = (array) ($perBook[array_key_first($perBook)]['sections'] ?? []);   // all books share LINE_ITEMS order
        $colSum = function (array $members, callable $get) use ($perBook) {
            $t = 0.0;
            foreach ($members as $m) {
                $t += (float) $get($perBook[$m]);
            }

            return round($t, 2);
        };

        $sections = [];
        foreach ($template as $si => $sec) {
            $lines = [];
            foreach ($sec['lines'] as $li => $ln) {
                $byBook = [];
                foreach ($columns as $colId => $members) {
                    $byBook[$colId] = $colSum($members, static fn ($d) => $d['sections'][$si]['lines'][$li]['cur'] ?? 0);
                }
                $lines[] = [
                    'key'     => $ln['key'],
                    'label'   => $ln['label'],
                    'indent'  => !empty($ln['indent']),
                    'by_book' => $byBook,
                    'total'   => round(array_sum($byBook), 2),
                ];
            }
            $subByBook = [];
            foreach ($columns as $colId => $members) {
                $subByBook[$colId] = $colSum($members, static fn ($d) => $d['sections'][$si]['subtotal_cur'] ?? 0);
            }
            $sections[] = [
                'key'              => $sec['key'],
                'label'            => $sec['label'],
                'lines'            => $lines,
                'subtotal_by_book' => $subByBook,
                'subtotal_total'   => round(array_sum($subByBook), 2),
            ];
        }

        return ['sections' => $sections, 'totals' => $this->pivotTotals($perBook, $columns)];
    }

    /** Pivot the per-book indirect-method results (reconciliation + section flows) into column groups + TOTAL. */
    private function pivotIndirect(array $perBook, array $columns): array
    {
        // Sum a per-book path (e.g. the cur value at [investing_cf_cur]) into by-book columns + TOTAL.
        $pick = function (array $path) use ($perBook, $columns) {
            $byBook = [];
            foreach ($columns as $colId => $members) {
                $t = 0.0;
                foreach ($members as $m) {
                    $v = $perBook[$m];
                    foreach ($path as $k) {
                        $v = $v[$k] ?? 0;
                    }
                    $t += (float) $v;
                }
                $byBook[$colId] = round($t, 2);
            }

            return ['by_book' => $byBook, 'total' => round(array_sum($byBook), 2)];
        };
        // Sum one reconciliation cell (net_income or adjustments[$i]) across the member books.
        $pickCell = function (callable $get) use ($perBook, $columns) {
            $byBook = [];
            foreach ($columns as $colId => $members) {
                $t = 0.0;
                foreach ($members as $m) {
                    $t += (float) $get($perBook[$m]);
                }
                $byBook[$colId] = round($t, 2);
            }

            return ['by_book' => $byBook, 'total' => round(array_sum($byBook), 2)];
        };

        // All books share the same reconciliation config, so adjustments align by index.
        $template = (array) ($perBook[array_key_first($perBook)]['operating_reconciliation']['adjustments'] ?? []);
        $adjustments = [];
        foreach ($template as $i => $adj) {
            $adjustments[] = ['key' => $adj['key'] ?? ('adj_' . $i), 'label' => $adj['label'] ?? '']
                + $pickCell(static fn ($d) => $d['operating_reconciliation']['adjustments'][$i]['cur'] ?? 0);
        }

        return [
            'operating_reconciliation' => [
                'net_income'  => ['label' => $perBook[array_key_first($perBook)]['operating_reconciliation']['net_income']['label'] ?? 'Net Income (Surplus/(Deficit))']
                    + $pickCell(static fn ($d) => $d['operating_reconciliation']['net_income']['cur'] ?? 0),
                'adjustments' => $adjustments,
                'operating_cf' => $pick(['operating_reconciliation', 'operating_cf_cur']),
            ],
            'investing_cf' => $pick(['investing_cf_cur']),
            'financing_cf' => $pick(['financing_cf_cur']),
            'totals'       => $this->pivotTotals($perBook, $columns),
        ];
    }

    /**
     * Detailed Statement of Cash Flows — the printed NHA "Detailed Statements of Cash Flow": the Direct
     * method broken out into Cash Inflows / Cash Outflows groups (with Total Cash Inflows / Total Cash
     * Outflows subtotals) and the full set of named program lines, Current Year and Previous Year.
     *
     * Each printed line maps to chart-of-accounts code(s) where one exists; the many program-specific
     * lines that have no dedicated account (Marawi, Yolanda, NLEX, named trust funds, …) print at 0 so
     * the layout matches the form line-for-line — the same convention the rest of this statement uses.
     * The server is handed a flat, ordered list of render rows (kind + label + the two amounts), so the
     * page and the exports draw the hierarchy without re-deriving it.
     *
     * @param string|null $periodFrom Optional Period Covered start (YYYY-MM-DD); narrows the current column
     * @param string|null $periodTo   Optional Period Covered end (YYYY-MM-DD)
     */
    public function fetchCashFlowDetailed(?int $fiscalYr = null, ?int $bookId = null, ?string $periodFrom = null, ?string $periodTo = null): array
    {
        try {
            $fy      = $fiscalYr ?: (int) date('Y');
            $prev    = $fy - 1;
            $active  = $this->periodActive($periodFrom, $periodTo);
            $book    = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
            $winCur  = $this->windowSql('g', $fy, $periodFrom, $periodTo);
            $winPrev = $active ? '1 = 0' : $this->windowSql('g', $prev, null, null);

            $rows = App\ExecuteRows(
                "SELECT g.account_code, c.account_title,
                        SUM(CASE WHEN {$winCur}  THEN g.debit  ELSE 0 END) AS cur_debit,
                        SUM(CASE WHEN {$winCur}  THEN g.credit ELSE 0 END) AS cur_credit,
                        SUM(CASE WHEN {$winPrev} THEN g.debit  ELSE 0 END) AS prev_debit,
                        SUM(CASE WHEN {$winPrev} THEN g.credit ELSE 0 END) AS prev_credit
                 FROM {$this->tableGl} g
                 JOIN {$this->tableCoa} c ON c.account_code = g.account_code
                 WHERE ({$winCur} OR {$winPrev}){$book}
                   AND " . self::NOT_CLOSING_SQL . "
                 GROUP BY g.account_code, c.account_title",
                'DB'
            ) ?: [];

            $byAccount = [];
            foreach ($rows as $r) {
                $byAccount[$r['account_code']] = [
                    'title'       => $r['account_title'],
                    'cur_debit'   => (float) $r['cur_debit'],
                    'cur_credit'  => (float) $r['cur_credit'],
                    'prev_debit'  => (float) $r['prev_debit'],
                    'prev_credit' => (float) $r['prev_credit'],
                ];
            }

            $out    = [];
            $netCur = 0.0;
            $netPrev = 0.0;

            // The layout is editable (Cash Flow Line Setup) — read it from the DB (seeded from detailedSpec()).
            $spec = (new \PHPMaker2024\FIMS\Service\CashFlowDetailedLineService())->buildSpec();

            foreach ($spec as $sec) {
                $out[]  = ['kind' => 'major', 'label' => $sec['label']];
                $secCur = 0.0;
                $secPrev = 0.0;
                foreach ($sec['groups'] as $g) {
                    $out[] = ['kind' => 'group', 'label' => $g['label']];
                    $sign  = $g['kind'] === 'outflow' ? -1 : 1;   // outflow group shows magnitudes; inflow shows as-is
                    $gCur  = 0.0;
                    $gPrev = 0.0;
                    // Walk the group's items (a flat line, or a nested sub-group of lines).
                    $walk = function (array $items, int $indent) use (&$walk, &$out, &$gCur, &$gPrev, $byAccount, $sign) {
                        foreach ($items as $it) {
                            if (isset($it['subgroup'])) {
                                $out[] = ['kind' => 'subgroup', 'label' => $it['subgroup']];
                                $walk($it['items'], $indent + 1);

                                continue;
                            }
                            $cur = round($this->lineValue($it, $byAccount, 'cur'), 2);
                            $prv = round($this->lineValue($it, $byAccount, 'prev'), 2);
                            $gCur  += $cur;   // signed (inflow +, outflow −) — section net uses these
                            $gPrev += $prv;
                            $out[] = ['kind' => 'line', 'label' => $it['label'], 'indent' => $indent, 'cur' => $sign * $cur, 'prev' => $sign * $prv];
                        }
                    };
                    $walk($g['items'], 1);
                    $out[]   = ['kind' => 'subtotal', 'label' => $g['total_label'], 'cur' => round($sign * $gCur, 2), 'prev' => round($sign * $gPrev, 2)];
                    $secCur  += $gCur;
                    $secPrev += $gPrev;
                }
                $out[]   = ['kind' => 'section_total', 'label' => $sec['net_label'], 'cur' => round($secCur, 2), 'prev' => round($secPrev, 2)];
                $netCur  += $secCur;
                $netPrev += $secPrev;
            }

            $beginCur  = $this->cashBalanceBefore($fy, $bookId, $active ? $periodFrom : null);
            $beginPrev = $active ? 0.0 : $this->cashBalanceBefore($prev, $bookId);
            $netCur    = round($netCur, 2);
            $netPrev   = round($netPrev, 2);

            $out[] = ['kind' => 'grand', 'label' => 'Net Increase/(Decrease) in Cash and Cash Equivalents', 'cur' => $netCur, 'prev' => $netPrev];
            $out[] = ['kind' => 'line', 'label' => 'Add: Cash and Cash Equivalents - Beginning', 'indent' => 0, 'cur' => round($beginCur, 2), 'prev' => round($beginPrev, 2)];
            $out[] = ['kind' => 'grand', 'label' => 'Cash and Cash Equivalents, Ending', 'cur' => round($beginCur + $netCur, 2), 'prev' => round($beginPrev + $netPrev, 2)];

            return ['success' => true, 'method' => 'direct', 'data' => [
                'fiscal_yr' => $fy,
                'prev_year' => $prev,
                'book_id'   => $bookId,
                'rows'      => $out,
            ] + $this->jevNotes($fy, $bookId)];
        } catch (\Exception $e) {
            App\LogError('CashFlowService::fetchCashFlowDetailed ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Detailed Statement of Cash Flows.'];
        }
    }

    /**
     * The printed "Detailed Statements of Cash Flow" hierarchy: each section → Cash Inflows / Cash
     * Outflows group(s) → named lines (some nested in a sub-group). Each line carries the same meta
     * lineValue() reads (mode / normal / codes / prefixes); 'none' is a printed line with no chart
     * account yet, so it prints 0. Mappings reuse LINE_ITEMS' codes where the concept already exists.
     *
     * This is the DEFAULT layout. At runtime the editable layout comes from
     * CashFlowDetailedLineService::buildSpec() (fims.cash_flow_detailed_lines), which seeds itself from
     * this method the first time, so a fresh install matches this exactly until someone edits it.
     */
    public function detailedSpec(): array
    {
        $op = 'operating';
        $inv = 'investing';
        $fin = 'financing';

        return [
            [
                'label'     => 'CASH FLOWS FROM OPERATING ACTIVITIES',
                'net_label' => 'Net Cash Provided by (Used in) Operating Activities',
                'groups'    => [
                    [
                        'label' => 'Cash Inflows:', 'kind' => 'inflow', 'total_label' => 'Total Cash Inflows',
                        'items' => [
                            ['label' => 'Collection of Receivables from Awardees/Beneficiaries/Entities', 'section' => $op, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['1-03-01-160', '1-03-01-270']],
                            ['label' => 'Collection of Administration Fee', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Miscellaneous Income', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Rental Income from DOTC', 'section' => $op, 'mode' => 'none'],
                            ['subgroup' => 'Borrowed (Revert) from Trust Funds:', 'items' => [
                                ['label' => 'Emergency Housing Assistance Program for Calamity victims', 'section' => $op, 'mode' => 'none'],
                                ['label' => 'NHA General Fund', 'section' => $op, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['2-04-01-010']],
                                ['label' => 'Housing Program for Marawi Transitional Project', 'section' => $op, 'mode' => 'none'],
                                ['label' => 'Inter-Agency Council for Pasig River Urban Development', 'section' => $op, 'mode' => 'none'],
                            ]],
                            ['label' => 'Cash Donations Received', 'section' => $op, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-04-02-010']],
                            ['label' => 'Refund from BTr re: Remittance in compliance to RA No. 11469 (Bayanihan to Heal as One Act)', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Proceeds from Closure of Expropriated Account', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Subsidies from NG', 'section' => $op, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-03-01-010']],
                            ['label' => 'Interest Earned on Savings/Time Deposit', 'section' => $op, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-02-02-210']],
                        ],
                    ],
                    [
                        'label' => 'Cash Outflows:', 'kind' => 'outflow', 'total_label' => 'Total Cash Outflows',
                        'items' => [
                            ['label' => 'Personnel Services', 'section' => $op, 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['5-01']],
                            ['label' => 'Maintenance & Other Operating Expense', 'section' => $op, 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['5-02'], 'excludePrefixes' => ['5-02-14']],
                            ['label' => 'Purchase of office supplies & materials', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Payment of Prepaid Expenses', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Payment of guaranty deposit', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Payment to contractors (other housing programs)', 'section' => $op, 'mode' => 'net', 'normal' => 'debit', 'codes' => ['1-01-02-030-03', '1-01-02-030-04']],
                            ['label' => 'Resettlement projects for AFP/PNP', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Temporary shelters for Internally Displaced Persons of Marawi', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Relocation Expenses-Housing Material Loan- Northrail/Southrail', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Housing for Families living along Danger Areas', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Emergency Housing Assistance for Calamity Victims', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Various Resettlement Program', 'section' => $op, 'mode' => 'net', 'normal' => 'debit', 'codes' => ['1-01-02-030-02']],
                            ['label' => 'Housing Program for Typhoon Yolanda Victims', 'section' => $op, 'mode' => 'none'],
                            ['label' => "Resettlement Program for ISFs- Supreme Court's Mandamus to clear Manila bay", 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Implementation of NLEX', 'section' => $op, 'mode' => 'none'],
                            ['label' => 'Financial Expenses', 'section' => $op, 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['5-03']],
                        ],
                    ],
                ],
            ],
            [
                'label'     => 'CASH FLOWS FROM INVESTING ACTIVITIES',
                'net_label' => 'Net Cash Provided by (Used in) Investing Activities',
                'groups'    => [
                    [
                        'label' => 'Cash Outflows:', 'kind' => 'outflow', 'total_label' => 'Total Cash Outflows',
                        'items' => [
                            ['label' => 'Purchase of property and equipment', 'section' => $inv, 'mode' => 'net', 'normal' => 'debit', 'prefixes' => ['1-06'], 'excludeTitleLike' => '%Accumulated%'],
                            ['label' => 'Collections on sale of PPE & unserviceable property', 'section' => $inv, 'mode' => 'net', 'normal' => 'credit', 'codes' => ['4-05-01-170']],
                        ],
                    ],
                ],
            ],
            [
                'label'     => 'CASH FLOWS FROM FINANCING ACTIVITIES',
                'net_label' => 'Net Cash Provided by (Used in) Financing Activities',
                'groups'    => [
                    [
                        'label' => 'Cash Outflows:', 'kind' => 'outflow', 'total_label' => 'Total Cash Outflows',
                        'items' => [
                            ['label' => 'Payment of Cash Dividend', 'section' => $fin, 'mode' => 'net', 'normal' => 'debit', 'codes' => ['2-99-99-090']],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** The cash roll-forward (Net Increase, Beginning, Ending), each as column groups + TOTAL. */
    private function pivotTotals(array $perBook, array $columns): array
    {
        $out = [];
        foreach (['net_increase' => 'net_increase_cur', 'beginning' => 'beginning_cur', 'ending' => 'ending_cur'] as $key => $src) {
            $byBook = [];
            foreach ($columns as $colId => $members) {
                $t = 0.0;
                foreach ($members as $m) {
                    $t += (float) ($perBook[$m]['totals'][$src] ?? 0);
                }
                $byBook[$colId] = round($t, 2);
            }
            $out[$key . '_by_book'] = $byBook;
            $out[$key . '_total']   = round(array_sum($byBook), 2);
        }

        return $out;
    }

    /**
     * INDIRECT METHOD: Reconciles from Net Income to Operating Cash Flow
     * Net Income + non-cash adjustments + working capital changes = Operating Cash Flow
     */
    private function fetchCashFlowIndirect(?int $fiscalYr, ?int $bookId, ?string $periodFrom = null, ?string $periodTo = null): array
    {
        try {
            $fy     = $fiscalYr ?: (int) date('Y');
            $prev   = $fy - 1;
            $active = $this->periodActive($periodFrom, $periodTo);

            // Operating reconciliation — editable (Cash Flow Line Setup → Indirect layout). Each row is
            // the base Net Income or an adjustment computed by its source (non-cash add-back, working
            // capital change, or a mapped-account movement), combined by its add/subtract operation.
            $netIncomeRow    = ['label' => 'Net Income (Surplus/(Deficit))', 'cur' => 0.0, 'prev' => 0.0];
            $adjustments     = [];
            $operatingCFCur  = 0.0;
            $operatingCFPrev = 0.0;
            foreach ((new CashFlowDetailedLineService())->indirectRows() as $row) {
                [$cur, $prv] = $this->recoValue($row, $fy, $prev, $bookId, $periodFrom, $periodTo, $active);
                $sign = ($row['reco_op'] ?? 'add') === 'subtract' ? -1 : 1;
                $cur  = round($sign * $cur, 2);
                $prv  = round($sign * $prv, 2);
                $operatingCFCur  += $cur;
                $operatingCFPrev += $prv;
                if (($row['reco_source'] ?? '') === 'net_income') {
                    $netIncomeRow = ['label' => $row['label'], 'cur' => $cur, 'prev' => $prv];
                } else {
                    $adjustments[] = ['key' => 'adj_' . $row['id'], 'label' => $row['label'], 'cur' => $cur, 'prev' => $prv];
                }
            }
            $operatingCFCur  = round($operatingCFCur, 2);
            $operatingCFPrev = round($operatingCFPrev, 2);

            // Investing & Financing activities (same as direct method)
            $investingCur  = $this->sumSectionFlow('investing', $fy, $bookId, $periodFrom, $periodTo);
            $investingPrev = $active ? 0.0 : $this->sumSectionFlow('investing', $prev, $bookId);
            $financingCur  = $this->sumSectionFlow('financing', $fy, $bookId, $periodFrom, $periodTo);
            $financingPrev = $active ? 0.0 : $this->sumSectionFlow('financing', $prev, $bookId);

            $netCur  = round($operatingCFCur + $investingCur + $financingCur, 2);
            $netPrev = round($operatingCFPrev + $investingPrev + $financingPrev, 2);

            $beginCur  = $this->cashBalanceBefore($fy, $bookId, $active ? $periodFrom : null);
            $beginPrev = $active ? 0.0 : $this->cashBalanceBefore($prev, $bookId);

            return [
                'success' => true,
                'method' => 'indirect',
                'data' => [
                    'fiscal_yr' => $fy,
                    'prev_year' => $prev,
                    'book_id'   => $bookId,
                    'operating_reconciliation' => [
                        'net_income'        => $netIncomeRow,     // {label, cur, prev}
                        'adjustments'       => $adjustments,      // [{key, label, cur, prev}]
                        'operating_cf_cur'  => $operatingCFCur,
                        'operating_cf_prev' => $operatingCFPrev,
                    ],
                    'investing_cf_cur'  => round($investingCur, 2),
                    'investing_cf_prev' => round($investingPrev, 2),
                    'financing_cf_cur'  => round($financingCur, 2),
                    'financing_cf_prev' => round($financingPrev, 2),
                    'totals' => [
                        'net_increase_cur'  => $netCur,
                        'net_increase_prev' => $netPrev,
                        'beginning_cur'     => round($beginCur, 2),
                        'beginning_prev'    => round($beginPrev, 2),
                        'ending_cur'        => round($beginCur + $netCur, 2),
                        'ending_prev'       => round($beginPrev + $netPrev, 2),
                    ],
                ] + $this->jevNotes($fy, $bookId),
            ];
        } catch (\Exception $e) {
            App\LogError('CashFlowService::fetchCashFlowIndirect ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Statement of Cash Flows (Indirect Method).'];
        }
    }

    /**
     * The [current, previous] value of one Indirect reconciliation config row, by its source.
     * Previous is 0 when a Period Covered is active (the previous-year column is not applicable).
     */
    private function recoValue(array $row, int $fy, int $prev, ?int $bookId, ?string $from, ?string $to, bool $active): array
    {
        switch ($row['reco_source'] ?? 'none') {
            case 'net_income':
                return [
                    $active ? $this->periodSurplus($bookId, $from, $to) : $this->yearSurplus($fy, $bookId),
                    $active ? 0.0 : $this->yearSurplus($prev, $bookId),
                ];
            case 'non_cash':
                return [
                    $this->sumNonCashExpenses($fy, $bookId, $from, $to),
                    $active ? 0.0 : $this->sumNonCashExpenses($prev, $bookId),
                ];
            case 'working_capital':
                return [
                    $this->calculateWorkingCapitalChange($fy, $bookId, $from, $to),
                    $active ? 0.0 : $this->calculateWorkingCapitalChange($prev, $bookId),
                ];
            case 'accounts':
                return [
                    $this->accountMovement($row, $fy, $bookId, $from, $to),
                    $active ? 0.0 : $this->accountMovement($row, $prev, $bookId),
                ];
            default: // 'none'
                return [0.0, 0.0];
        }
    }

    /** Surplus after subsidy for a whole fiscal year, from the Income Statement (so the two statements agree). */
    private function yearSurplus(int $fy, ?int $bookId): float
    {
        $r = (new IncomeStatementService())->fetchIncomeStatement($fy, $bookId);

        return $r['success'] ? (float) ($r['data']['totals']['surplus_after_subsidy'] ?? 0) : 0.0;
    }

    /** Net movement over a reconciliation row's mapped accounts (credit-normal = credits−debits, debit-normal = debits−credits). */
    private function accountMovement(array $row, int $fy, ?int $bookId, ?string $from = null, ?string $to = null): float
    {
        $byAccount = $this->getAccountData($fy, $bookId, $from, $to);
        $codes = $this->resolveCodes([
            'codes'            => $row['account_codes'] ?? [],
            'prefixes'         => $row['prefixes'] ?? [],
            'excludePrefixes'  => $row['exclude_prefixes'] ?? [],
            'excludeTitleLike' => $row['exclude_title_like'] ?? null,
        ], $byAccount);

        $debit = $credit = 0.0;
        foreach ($codes as $code) {
            $debit  += $byAccount[$code]['cur_debit']  ?? 0.0;
            $credit += $byAccount[$code]['cur_credit'] ?? 0.0;
        }

        return ($row['normal'] ?? 'credit') === 'debit' ? ($debit - $credit) : ($credit - $debit);
    }

    /** Resolve a line's exact codes plus any prefix matches (minus exclusions), as lineValue() does. */
    private function resolveCodes(array $meta, array $byAccount): array
    {
        $codes = $meta['codes'] ?? [];
        if (!empty($meta['prefixes'])) {
            foreach (array_keys($byAccount) as $code) {
                foreach ($meta['prefixes'] as $prefix) {
                    if (strpos($code, $prefix) === 0) {
                        if (!empty($meta['excludePrefixes']) && $this->matchesAny($code, $meta['excludePrefixes'])) {
                            continue 2;
                        }
                        if (!empty($meta['excludeTitleLike']) && isset($byAccount[$code]['title'])
                            && stripos($byAccount[$code]['title'], trim($meta['excludeTitleLike'], '%')) !== false) {
                            continue 2;
                        }
                        $codes[] = $code;
                        break;
                    }
                }
            }
        }

        return array_unique($codes);
    }

    /** Sum of non-cash expense accounts (depreciation, amortization) for the window (fiscal year or Period Covered) */
    private function sumNonCashExpenses(?int $fy, ?int $bookId, ?string $from = null, ?string $to = null): float
    {
        $win  = $this->windowSql('g', (int) $fy, $from, $to);
        $book = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';

        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(g.debit - g.credit), 0) AS total
             FROM {$this->tableGl} g
             JOIN {$this->tableCoa} c ON c.account_code = g.account_code
             WHERE {$win}
               AND c.is_non_cash_expense = TRUE{$book}
               AND " . self::NOT_CLOSING_SQL,
            'DB'
        );

        // Non-cash expenses are added back (they're deductions from income but don't affect cash)
        return (float) ($row['total'] ?? 0);
    }

    /**
     * The year's change in working capital, signed as its cash effect: -(increase in current receivables 1-03 and
     * inventories 1-04) + (increase in current liabilities 2-01..2-05). Taken straight from the year's GL movements on
     * those accounts — a balance's December 31 minus its January 1 IS the year's postings on it, whatever Opening
     * Balance January 1 came from, so no Opening Balance (and no earlier year) can leak into the year's change.
     * Cash and Cash Equivalents (1-01) are left out: the change in cash is what the statement explains, not part of the
     * reconciliation (counting it would cancel the operating cash flow against itself).
     */
    private function calculateWorkingCapitalChange(?int $fy, ?int $bookId, ?string $from = null, ?string $to = null): float
    {
        $win  = $this->windowSql('g', (int) $fy, $from, $to);
        $book = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';

        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(
                        CASE
                            WHEN c.account_code LIKE '1-03%' OR c.account_code LIKE '1-04%'
                            THEN -(g.debit - g.credit)
                            WHEN c.account_code LIKE '2-01%' OR c.account_code LIKE '2-02%' OR c.account_code LIKE '2-03%' OR c.account_code LIKE '2-04%' OR c.account_code LIKE '2-05%'
                            THEN g.credit - g.debit
                            ELSE 0
                        END
                    ), 0) AS total
             FROM {$this->tableGl} g
             JOIN {$this->tableCoa} c ON c.account_code = g.account_code
             WHERE {$win}{$book}
               AND " . self::NOT_CLOSING_SQL,
            'DB'
        );

        return (float) ($row['total'] ?? 0);
    }

    /**
     * Period-scoped surplus (surplus after subsidy) straight from the GL: credits less debits over all
     * revenue and expense accounts (chart class 4 and 5), excluding the year-end Closing Entry — the same
     * quantity IncomeStatementService reports as surplus_after_subsidy, but for an arbitrary date range.
     * Used by the Indirect method when a Period Covered is set (the Income Statement is fiscal-year only).
     */
    private function periodSurplus(?int $bookId, ?string $from, ?string $to): float
    {
        $win  = $this->windowSql('g', 0, $from, $to);
        $book = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';

        $row = App\ExecuteRow(
            "SELECT COALESCE(SUM(g.credit - g.debit), 0) AS total
               FROM {$this->tableGl} g
               JOIN {$this->tableCoa} c ON c.account_code = g.account_code
              WHERE {$win}
                AND (c.account_code LIKE '4%' OR c.account_code LIKE '5%'){$book}
                AND " . self::NOT_CLOSING_SQL,
            'DB'
        );

        return (float) ($row['total'] ?? 0);
    }

    /** Sum investing or financing section flows for the window (fiscal year or Period Covered) */
    /**
     * The editable "standard" line set (Consolidated + Condensed), from the DB (seeded from
     * self::LINE_ITEMS). Falls back to the constant if the config can't be read, so these two reports
     * never break. Cached per request.
     */
    private ?array $lineItemsCache = null;
    private function lineItems(): array
    {
        if ($this->lineItemsCache !== null) {
            return $this->lineItemsCache;
        }
        try {
            $db = (new CashFlowDetailedLineService())->buildStandardLineItems();
            $this->lineItemsCache = $db ?: self::LINE_ITEMS;
        } catch (\Throwable $e) {
            App\LogError('CashFlowService::lineItems ' . $e->getMessage());
            $this->lineItemsCache = self::LINE_ITEMS;
        }

        return $this->lineItemsCache;
    }

    private function sumSectionFlow(string $section, ?int $fy, ?int $bookId, ?string $from = null, ?string $to = null): float
    {
        $byAccount = $this->getAccountData($fy, $bookId, $from, $to);
        $total = 0.0;

        foreach ($this->lineItems() as $meta) {
            if ($meta['section'] === $section) {
                $total += $this->lineValue($meta, $byAccount, 'cur');
            }
        }

        return $total;
    }

    /** Fetch GL data for account-based calculations (current window: fiscal year or Period Covered) */
    private function getAccountData(?int $fy, ?int $bookId, ?string $from = null, ?string $to = null): array
    {
        $win  = $this->windowSql('g', (int) $fy, $from, $to);
        $book = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';

        $rows = App\ExecuteRows(
            "SELECT g.account_code,
                    c.account_title,
                    SUM(CASE WHEN {$win} THEN g.debit ELSE 0 END) AS cur_debit,
                    SUM(CASE WHEN {$win} THEN g.credit ELSE 0 END) AS cur_credit
             FROM {$this->tableGl} g
             JOIN {$this->tableCoa} c ON c.account_code = g.account_code
             WHERE {$win}{$book}
               AND " . self::NOT_CLOSING_SQL . "
             GROUP BY g.account_code, c.account_title",
            'DB'
        ) ?: [];

        $byAccount = [];
        foreach ($rows as $r) {
            $byAccount[$r['account_code']] = [
                'title'      => $r['account_title'],
                'cur_debit'  => (float) $r['cur_debit'],
                'cur_credit' => (float) $r['cur_credit'],
            ];
        }

        return $byAccount;
    }

    /**
     * Cash and Cash Equivalents (1-01 accounts) at January 1 of $fy, per book (see the class doc comment): the book's
     * anchor = its latest Opening Balance year at or before $fy. Beginning = the anchor's 1-01 Opening Balance + the
     * 1-01 GL postings from the anchor year up to (not including) $fy — so with an Opening Balance FOR $fy it is exactly
     * that Opening Balance, and earlier postings already inside an Opening Balance are never added again. No anchor →
     * every 1-01 posting before $fy (GL rows with no book_id too, when no book is picked, as before).
     */
    private function cashBalanceBefore(int $fy, ?int $bookId, ?string $beforeDate = null): float
    {
        // Period Covered: beginning cash is the balance the day before the range starts — the January-1
        // balance of that start date's year plus the 1-01 GL movements from that January 1 up to the day
        // before the start date. (A valid YYYY-MM-DD; validated by the route.)
        if ($beforeDate !== null) {
            $startYear = (int) substr($beforeDate, 0, 4);
            $book      = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
            $row = App\ExecuteRow(
                "SELECT COALESCE(SUM(g.debit - g.credit), 0) AS d
                   FROM {$this->tableGl} g
                  WHERE g.account_code LIKE '1-01%'
                    AND g.posting_date >= DATE '{$startYear}-01-01'
                    AND g.posting_date <  DATE '{$beforeDate}'{$book}
                    AND " . self::NOT_CLOSING_SQL,
                'DB'
            );

            return $this->cashBalanceBefore($startYear, $bookId) + (float) ($row['d'] ?? 0);
        }

        $yr     = 'COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int)';
        $book   = $bookId !== null ? ' AND g.book_id = ' . (int) $bookId : '';
        $bookOb = $bookId !== null ? ' AND ob.book_id = ' . (int) $bookId : '';

        $row = App\ExecuteRow(
            "WITH anchor AS (
                 SELECT b.book_id, (SELECT MAX(o.fiscal_yr) FROM fims.opening_balances o WHERE o.book_id = b.book_id AND o.fiscal_yr <= {$fy}) AS a
                 FROM fims.books b
             )
             SELECT (SELECT COALESCE(SUM(ob.debit - ob.credit), 0)
                       FROM fims.opening_balances ob JOIN anchor an ON an.book_id = ob.book_id AND ob.fiscal_yr = an.a
                      WHERE ob.account_code LIKE '1-01%'{$bookOb})
                  + (SELECT COALESCE(SUM(g.debit - g.credit), 0)
                       FROM {$this->tableGl} g LEFT JOIN anchor an ON an.book_id = g.book_id
                      WHERE g.account_code LIKE '1-01%' AND {$yr} < {$fy} AND {$yr} >= COALESCE(an.a, 0){$book}) AS bal",
            'DB'
        );

        return (float) ($row['bal'] ?? 0);
    }

    /**
     * For the page's note: the Opening Balance JEVs that Cash — Beginning of $fy / $fy-1 comes from (only those that
     * carry a 1-01 line), and the Closing Entries of those years that the statement leaves out.
     */
    private function jevNotes(int $fy, ?int $bookId): array
    {
        $prev   = $fy - 1;
        $bookOb = $bookId !== null ? ' AND ob.book_id = ' . (int) $bookId : '';
        $bookJ  = $bookId !== null ? ' AND j.book_id = ' . (int) $bookId : '';

        return [
            'opening_jevs' => App\ExecuteRows(
                "SELECT DISTINCT j.jev_id, j.jev_no, ob.fiscal_yr, ob.book_id, b.name AS book_name
                 FROM fims.opening_balances ob
                 JOIN fims.journal_entry_vouchers j ON j.jev_id = ob.jev_id
                 LEFT JOIN fims.books b ON b.book_id = ob.book_id
                 WHERE ob.fiscal_yr IN ({$fy}, {$prev}) AND ob.account_code LIKE '1-01%'{$bookOb}
                 ORDER BY ob.fiscal_yr DESC, j.jev_no",
                'DB'
            ) ?: [],
            'closing_jevs' => App\ExecuteRows(
                "SELECT j.jev_id, j.jev_no, j.fiscal_yr, j.book_id, b.name AS book_name
                 FROM fims.journal_entry_vouchers j
                 JOIN fims.settings_status st ON st.id = j.status_id AND st.name = 'POSTED'
                 LEFT JOIN fims.books b ON b.book_id = j.book_id
                 WHERE j.jev_classification = 'CLOSING' AND j.fiscal_yr IN ({$fy}, {$prev}){$bookJ}
                 ORDER BY j.fiscal_yr DESC, j.jev_no",
                'DB'
            ) ?: [],
        ];
    }

    /** @return float Signed so positive is always an inflow and negative an outflow. */
    private function lineValue(array $meta, array $byAccount, string $side): float
    {
        if ($meta['mode'] === 'none') {
            return 0.0;
        }

        $codes = $meta['codes'] ?? [];
        if (!empty($meta['prefixes'])) {
            foreach (array_keys($byAccount) as $code) {
                foreach ($meta['prefixes'] as $prefix) {
                    if (strpos($code, $prefix) === 0) {
                        if (!empty($meta['excludePrefixes']) && $this->matchesAny($code, $meta['excludePrefixes'])) {
                            continue 2;
                        }
                        if (!empty($meta['excludeTitleLike']) && isset($byAccount[$code]['title'])
                            && stripos($byAccount[$code]['title'], trim($meta['excludeTitleLike'], '%')) !== false) {
                            continue 2;
                        }
                        $codes[] = $code;
                        break;
                    }
                }
            }
        }

        $debit = $credit = 0.0;
        foreach (array_unique($codes) as $code) {
            $debit  += $byAccount[$code][$side . '_debit'] ?? 0.0;
            $credit += $byAccount[$code][$side . '_credit'] ?? 0.0;
        }

        switch ($meta['mode']) {
            case 'debit':
                return -$debit; // gross debits only, always an outflow
            case 'credit':
                return $credit; // gross credits only, always an inflow
            default: // 'net'
                $movement = $meta['normal'] === 'debit' ? ($debit - $credit) : ($credit - $debit);

                return $meta['normal'] === 'debit' && in_array($meta['section'], ['operating', 'investing', 'financing'], true) && $this->isOutflowLine($meta)
                    ? -$movement
                    : $movement;
        }
    }

    private function matchesAny(string $code, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (strpos($code, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Debit-normal lines under Operating/Investing/Financing are cash OUTFLOWS (an increase in an
     * expense or asset account consumes cash) except the two program cash accounts, which print a
     * raw balance movement, not an outflow.
     */
    private function isOutflowLine(array $meta): bool
    {
        return !in_array($meta['label'], ['Various resettlement projects', 'Other housing programs/projects'], true);
    }

    private function build(array $rows, int $fy, int $prev, ?int $bookId, float $beginCur, float $beginPrev): array
    {
        $byAccount = [];
        foreach ($rows as $r) {
            $byAccount[$r['account_code']] = [
                'title'        => $r['account_title'],
                'cur_debit'    => (float) $r['debit_cur'],
                'cur_credit'   => (float) $r['credit_cur'],
                'prev_debit'   => (float) $r['debit_prev'],
                'prev_credit'  => (float) $r['credit_prev'],
            ];
        }

        $sections = [];
        foreach (self::SECTIONS as $key => $label) {
            $sections[$key] = ['key' => $key, 'label' => $label, 'lines' => [], 'subtotal_cur' => 0.0, 'subtotal_prev' => 0.0];
        }

        foreach ($this->lineItems() as $key => $meta) {
            $cur  = round($this->lineValue($meta, $byAccount, 'cur'), 2);
            $prv  = round($this->lineValue($meta, $byAccount, 'prev'), 2);
            $sec  = $meta['section'];
            $sections[$sec]['lines'][] = [
                'key' => $key, 'label' => $meta['label'], 'indent' => !empty($meta['indent']),
                'cur' => $cur, 'prev' => $prv,
            ];
            $sections[$sec]['subtotal_cur']  += $cur;
            $sections[$sec]['subtotal_prev'] += $prv;
        }

        foreach ($sections as &$s) {
            $s['subtotal_cur']  = round($s['subtotal_cur'], 2);
            $s['subtotal_prev'] = round($s['subtotal_prev'], 2);
        }
        unset($s);

        $netCur  = round($sections['operating']['subtotal_cur'] + $sections['investing']['subtotal_cur'] + $sections['financing']['subtotal_cur'], 2);
        $netPrev = round($sections['operating']['subtotal_prev'] + $sections['investing']['subtotal_prev'] + $sections['financing']['subtotal_prev'], 2);

        return [
            'fiscal_yr' => $fy,
            'prev_year' => $prev,
            'book_id'   => $bookId,
            'sections'  => array_values($sections),
            'totals'    => [
                'net_increase_cur'  => $netCur,
                'net_increase_prev' => $netPrev,
                'beginning_cur'     => round($beginCur, 2),
                'beginning_prev'    => round($beginPrev, 2),
                'ending_cur'        => round($beginCur + $netCur, 2),
                'ending_prev'       => round($beginPrev + $netPrev, 2),
            ],
        ];
    }
}
