-- ============================================================================
-- DOF / Bureau of the Treasury (BTr) GOCC-monitoring report views over
-- fims.general_ledger. These mirror the three read-only report services
-- (app/services/DofCashFlowService.php, DofFinancingService.php,
-- DofOperationsService.php) so the same figures are queryable directly in SQL
-- for BI tools, exports, and cross-checking — without going through the app.
--
-- Deliberately plain views (not materialized): a DOF figure that drifted out of
-- sync with the GL would be worse than one that recomputes on read. They depend
-- only on the tables existing, so folder-order placement is incidental.
--
-- SHARED RULES (match the services):
--   * The year-end Closing Entry (a CLOSING-classified JEV) is excluded, so the
--     revenue/expense lines are not zeroed by it.
--   * Each posted account is mapped to AT MOST ONE report line, most-specific
--     first (an exact code beats a prefix; a longer prefix beats a shorter one).
--     This is why interest income (4-02-02-210) is matched before the 4-02
--     "Collection of Income / Sales of Goods" prefix — so it is never counted
--     twice. Accounts that match nothing (e.g. 5-02-14, Accumulated Depreciation)
--     are simply left out of every line.
--   * Period = the posting_date's calendar year and month (the services filter by
--     posting_date, not fiscal_yr). Keep book_id so a single book can be filtered
--     or all books summed (consolidated).
--   * Amounts are RAW PESOS. For Table 31 (reported "In Million Pesos") divide by
--     1,000,000 when displaying.
--
-- Lines in the printed forms that have no chart-of-accounts source (program-
-- specific housing lines, external financing, savings/time deposits, etc.) are
-- NOT in these views — they are the "—" rows the app draws for layout. A view
-- shows only what the ledger can actually answer.
-- ============================================================================


-- Dropped first (not just CREATE OR REPLACE) so the column list can change on a
-- re-run without "cannot drop columns from view".
DROP VIEW IF EXISTS fims.v_dof_cash_flow;
DROP VIEW IF EXISTS fims.v_dof_financial_operations;
DROP VIEW IF EXISTS fims.v_dof_net_domestic_financing;


-- ── Report #1: Statement of Cash Flow (DOF) ─────────────────────────────────
-- One row per mapped cash-flow line per book/year/month. amount is a positive
-- magnitude on the line's normal side (receipts credit-normal, outflows debit-
-- normal). Beginning/Ending Balance and the group subtotals are the app's
-- arithmetic over these lines, not stored here.
CREATE OR REPLACE VIEW fims.v_dof_cash_flow AS
WITH mv AS (
    SELECT g.book_id,
           EXTRACT(YEAR  FROM g.posting_date)::int AS fiscal_yr,
           EXTRACT(MONTH FROM g.posting_date)::int AS month,
           g.account_code,
           c.account_title,
           SUM(g.debit)  AS debit,
           SUM(g.credit) AS credit
    FROM fims.general_ledger g
    JOIN fims.chart_of_accounts c ON c.account_code = g.account_code
    WHERE NOT EXISTS (
            SELECT 1 FROM fims.journal_entry_vouchers cj
            WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')
    GROUP BY 1, 2, 3, 4, 5
),
mapped AS (
    SELECT mv.*,
        CASE
            WHEN account_code IN ('1-03-01-160', '1-03-01-270')          THEN 'collection_receivables'
            WHEN account_code = '4-02-02-210'                             THEN 'interest_income'
            WHEN account_code = '2-04-01-010'                             THEN 'reverted_nha_gf'
            WHEN account_code = '2-99-99-090'                             THEN 'dividends'
            WHEN account_code IN ('1-01-02-030-03', '1-01-02-030-04')     THEN 'payment_contractors'
            WHEN account_code = '1-01-02-030-02'                          THEN 'various_resettlement'
            WHEN account_code LIKE '4-02%'                                THEN 'collection_income'
            WHEN account_code LIKE '4-05%' OR account_code LIKE '4-06%'   THEN 'misc_income'
            WHEN account_code LIKE '5-01%'                                THEN 'personnel_services'
            WHEN account_code LIKE '5-02-14%'                             THEN NULL      -- excluded from MOOE
            WHEN account_code LIKE '5-02%'                                THEN 'mooe'
            WHEN account_code LIKE '5-03%'                                THEN 'financial_expenses'
            WHEN account_code LIKE '1-06%'
                 AND account_title NOT ILIKE '%Accumulated%'             THEN 'purchase_equipment'
            ELSE NULL
        END AS line_key
    FROM mv
),
agg AS (
    SELECT book_id, fiscal_yr, month, line_key,
           SUM(debit) AS dr, SUM(credit) AS cr
    FROM mapped
    WHERE line_key IS NOT NULL
    GROUP BY 1, 2, 3, 4
),
meta(line_key, section, line_label, sort_order, normal) AS (VALUES
    ('collection_receivables', 'Operating Receipts',            'Collection of Receivables from awardees/ beneficiaries', 10, 'credit'),
    ('collection_income',      'Operating Receipts',            'Collection of Income',                                  20, 'credit'),
    ('interest_income',        'Others Receipts',               'Interest Income on Bank Deposit',                       40, 'credit'),
    ('misc_income',            'Others Receipts',               'Miscellaneous Income/ Other collections',               50, 'credit'),
    ('personnel_services',     'Current Operating Expenditures','Personnel Services',                                   110, 'debit'),
    ('mooe',                   'Current Operating Expenditures','Maintenance & Other Operating Expense',                120, 'debit'),
    ('financial_expenses',     'Other Current Expenditures',    'Financial Expenses',                                   130, 'debit'),
    ('reverted_nha_gf',        'Reverted to Trust Funds',       'NHA General Fund',                                     140, 'debit'),
    ('dividends',              'Other Cash Outflows',           'Dividends paid to GCMCC',                              150, 'debit'),
    ('purchase_equipment',     'Capital Expenditures',          'Purchase of equipment and motor vehicles',            220, 'debit'),
    ('payment_contractors',    'Capital Expenditures',          'Payment to contractors (other housing programs)',     230, 'debit'),
    ('various_resettlement',   'Capital Expenditures',          'Various Resettlement Program',                        270, 'debit')
)
SELECT a.book_id, a.fiscal_yr, a.month,
       m.section, a.line_key, m.line_label, m.sort_order,
       CASE WHEN m.normal = 'credit' THEN a.cr - a.dr ELSE a.dr - a.cr END AS amount
FROM agg a
JOIN meta m ON m.line_key = a.line_key;

COMMENT ON VIEW fims.v_dof_cash_flow IS 'DOF Statement of Cash Flow figures — one row per mapped cash-flow line per book/year/month, signed as a positive magnitude on the line normal side. Mirrors app/services/DofCashFlowService.php (CLOSING excluded, most-specific-wins mapping). Beginning/Ending Balance and subtotals are the app''s arithmetic, not in this view. "—" lines (no COA source) are omitted.';


-- ── Report #3: Statement of Financial Operations (Table 31) ─────────────────
-- One row per mapped line per book/year/month, as a MONTHLY primitive: amount is
-- that single month''s movement. The printed report''s two columns are derived:
--   For the Month = this view''s amount for that month.
--   Year to Date  = SUM(amount) over month <= M (across books if consolidating).
-- Raw pesos — divide by 1e6 for the printed million-peso figures. Section totals
-- (I..III) and the computed IV = I-II / V = IV-III are the app''s arithmetic.
-- (A built-in YTD column is deliberately NOT exposed: it would be per-book and
-- only present on months that had activity, which reads wrong for an as-of-month
-- query. Summing the monthly primitive is correct and tool-friendly.)
CREATE OR REPLACE VIEW fims.v_dof_financial_operations AS
WITH mv AS (
    SELECT g.book_id,
           EXTRACT(YEAR  FROM g.posting_date)::int AS fiscal_yr,
           EXTRACT(MONTH FROM g.posting_date)::int AS month,
           g.account_code,
           c.account_title,
           SUM(g.debit)  AS debit,
           SUM(g.credit) AS credit
    FROM fims.general_ledger g
    JOIN fims.chart_of_accounts c ON c.account_code = g.account_code
    WHERE NOT EXISTS (
            SELECT 1 FROM fims.journal_entry_vouchers cj
            WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')
    GROUP BY 1, 2, 3, 4, 5
),
mapped AS (
    SELECT mv.*,
        CASE
            WHEN account_code = '2-99-99-090'                           THEN 'dividends'
            WHEN account_code LIKE '4-03%'                              THEN 'current_subsidy'
            WHEN account_code LIKE '4-02%'                              THEN 'sales_goods'
            WHEN account_code LIKE '4-01%' OR account_code LIKE '4-04%'
              OR account_code LIKE '4-05%' OR account_code LIKE '4-06%' THEN 'other_receipts'
            WHEN account_code LIKE '5-01%'                              THEN 'personnel_cost'
            WHEN account_code LIKE '5-02%'                              THEN 'operating_others'
            WHEN account_code LIKE '5-03%'                              THEN 'interest_payments'
            WHEN account_code LIKE '1-06%'
                 AND account_title NOT ILIKE '%Accumulated%'           THEN 'acquisition_fixed_assets'
            ELSE NULL
        END AS line_key
    FROM mv
),
agg AS (
    SELECT book_id, fiscal_yr, month, line_key,
           SUM(debit) AS dr, SUM(credit) AS cr
    FROM mapped
    WHERE line_key IS NOT NULL
    GROUP BY 1, 2, 3, 4
),
meta(line_key, line_no, line_label, sort_order, normal) AS (VALUES
    ('sales_goods',             'I.1.a',  'Sales of Goods/Services',      10, 'credit'),
    ('current_subsidy',         'I.1.b',  'Current Subsidy',              20, 'credit'),
    ('other_receipts',          'I.2',    'Other Receipts',               30, 'credit'),
    ('personnel_cost',          'II.1.a', 'Personnel Cost',              110, 'debit'),
    ('operating_others',        'II.1.b', 'Others',                      120, 'debit'),
    ('interest_payments',       'II.2.a', 'Interest Payments',           130, 'debit'),
    ('dividends',               'II.2.d', 'Dividends (to GCMCC)',        140, 'debit'),
    ('acquisition_fixed_assets','III.2',  'Acquisition of Fixed Assets', 220, 'debit')
)
SELECT a.book_id, a.fiscal_yr, a.month, m.line_no, a.line_key, m.line_label, m.sort_order,
       CASE WHEN m.normal = 'credit' THEN a.cr - a.dr ELSE a.dr - a.cr END AS amount
FROM agg a
JOIN meta m ON m.line_key = a.line_key;

COMMENT ON VIEW fims.v_dof_financial_operations IS 'DOF Statement of Financial Operations (Table 31) figures — one row per mapped line per book/year/month; amount is that month''s movement (raw pesos; /1e6 for million-peso display). For the Month = amount; Year to Date = SUM(amount) WHERE month <= M (across books if consolidating). Mirrors app/services/DofOperationsService.php. Section totals and the computed IV=I-II / V=IV-III are the app''s arithmetic, not in this view. "—" lines are omitted.';


-- ── Report #2: Net Domestic Financing (Annex A-5) ───────────────────────────
-- A DEBT schedule: credit-normal loans/bonds-payable OUTSTANDING BALANCE per
-- mapped line per book/year/month-end. balance = that year''s Opening Balance for
-- the line + the cumulative GL (credit-debit) from January 1 through month-end.
-- NOTE (simplification vs the service): the service walks back to the latest
-- earlier Opening Balance when a year has none; this view uses only the current
-- year''s Opening Balance + current-year GL, which is correct whenever each year
-- carries its own opening balance. The "For the Month" / "Year to Date" flows the
-- printed Annex shows are differences of these balances (current - previous /
-- current - beginning), derived by the app or by self-joining this view across
-- months.
CREATE OR REPLACE VIEW fims.v_dof_net_domestic_financing AS
WITH lines(line_key, line_label, sort_order) AS (VALUES
    ('central_bank',  'Central Bank (Bangko Sentral ng Pilipinas)', 10),
    ('commercial',    'Commercial Bank (Loans Payable-Domestic)',   20),
    ('bonds',         'Bonds Payable-Domestic',                     30),
    ('interbank',     'Interbank Loans Payable',                    40),
    ('term_loan',     'Term Loan Facility',                         50),
    ('other_loans',   'Other Bills/Bonds/Loans Payable',            60),
    ('gsis',          'GSIS Loans Payable',                         70),
    ('pagibig',       'Pag-IBIG Loans Payable',                     80),
    ('other_inst',    'Other Institutional Loans Payable',          90)
),
-- Assign each posted liability account to one financing line (most-specific first).
gl_line AS (
    SELECT g.book_id,
           EXTRACT(YEAR  FROM g.posting_date)::int AS fiscal_yr,
           EXTRACT(MONTH FROM g.posting_date)::int AS month,
           CASE
               WHEN g.account_code = '2-01-02-060'      THEN 'central_bank'
               WHEN g.account_code = '2-01-02-040'      THEN 'commercial'
               WHEN g.account_code = '2-01-02-020'      THEN 'bonds'
               WHEN g.account_code = '2-02-02-050'      THEN 'interbank'
               WHEN g.account_code = '2-01-02-080'      THEN 'term_loan'
               WHEN g.account_code = '2-01-02-990'      THEN 'other_loans'
               WHEN g.account_code LIKE '2-02-01-020%'  THEN 'gsis'
               WHEN g.account_code LIKE '2-02-01-030%'  THEN 'pagibig'
               WHEN g.account_code LIKE '2-02-01-150%'  THEN 'other_inst'
               ELSE NULL
           END AS line_key,
           g.credit - g.debit AS net
    FROM fims.general_ledger g
    WHERE NOT EXISTS (
            SELECT 1 FROM fims.journal_entry_vouchers cj
            WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING')
),
gl_month AS (
    SELECT book_id, fiscal_yr, month, line_key, SUM(net) AS net
    FROM gl_line
    WHERE line_key IS NOT NULL
    GROUP BY 1, 2, 3, 4
),
-- Same line assignment for the per-year Opening Balance (credit-normal).
ob_year AS (
    SELECT ob.book_id, ob.fiscal_yr,
           CASE
               WHEN ob.account_code = '2-01-02-060'      THEN 'central_bank'
               WHEN ob.account_code = '2-01-02-040'      THEN 'commercial'
               WHEN ob.account_code = '2-01-02-020'      THEN 'bonds'
               WHEN ob.account_code = '2-02-02-050'      THEN 'interbank'
               WHEN ob.account_code = '2-01-02-080'      THEN 'term_loan'
               WHEN ob.account_code = '2-01-02-990'      THEN 'other_loans'
               WHEN ob.account_code LIKE '2-02-01-020%'  THEN 'gsis'
               WHEN ob.account_code LIKE '2-02-01-030%'  THEN 'pagibig'
               WHEN ob.account_code LIKE '2-02-01-150%'  THEN 'other_inst'
               ELSE NULL
           END AS line_key,
           ob.credit - ob.debit AS opening
    FROM fims.opening_balances ob
),
ob_agg AS (
    SELECT book_id, fiscal_yr, line_key, SUM(opening) AS opening
    FROM ob_year
    WHERE line_key IS NOT NULL
    GROUP BY 1, 2, 3
)
SELECT gm.book_id, gm.fiscal_yr, gm.month,
       gm.line_key, l.line_label, l.sort_order,
       COALESCE(ob.opening, 0)
         + SUM(gm.net) OVER (
               PARTITION BY gm.book_id, gm.fiscal_yr, gm.line_key
               ORDER BY gm.month ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
           ) AS balance
FROM gl_month gm
JOIN lines l ON l.line_key = gm.line_key
LEFT JOIN ob_agg ob ON ob.book_id = gm.book_id AND ob.fiscal_yr = gm.fiscal_yr AND ob.line_key = gm.line_key;

COMMENT ON VIEW fims.v_dof_net_domestic_financing IS 'DOF Net Domestic Financing (Annex A-5) figures — credit-normal outstanding loans/bonds-payable BALANCE per mapped line per book/year/month-end (that year''s Opening Balance + cumulative current-year GL). Mirrors app/services/DofFinancingService.php (simplified: current-year opening only, not the walk-back anchor). The Annex''s For-the-Month / Year-to-Date flows are differences of these balances. "—" lines (no COA source) are omitted.';
