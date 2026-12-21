-- ============================================================================
-- fims.v_scbaa_figures — the figures behind the Statement of Comparison of
-- Budget and Actual Amounts (SCBAA).
--
-- One row per (fiscal_yr, book_id, line_key). The report groups by section
-- (RECEIPTS / PAYMENTS), orders by sort_order, and adds the Total/Net lines.
-- Filter on fiscal_yr (always) and book scope — a view takes no parameters:
--   • Consolidated (all books): WHERE fiscal_yr = ?
--   • One book:                 WHERE fiscal_yr = ? AND (book_id = ? OR book_id IS NULL)
--
-- GRAIN / why budget sits on book_id IS NULL:
--   ACTUAL amounts are per-book (general_ledger carries book_id). BUDGET is
--   agency-wide — budget_line_items and fund_tracking have no book_id — so budget
--   is emitted on book_id = NULL rows. Summing over all book rows + the NULL row
--   therefore counts each book's actual once and the budget exactly once, whether
--   the caller asks for one book or the consolidated statement.
--
-- COLUMNS
--   budget_src        'bli' | 'subsidy' | 'none' — tells the reader whether a blank
--                     budget means "no DB source" ('none' → print em dash) or a real 0.
--   budget_original   proposed_amount of the year's budget line items (COB "Original")
--   budget_final      revised_amount (when non-zero, else proposed) of same (COB "Final")
--   actual_amount     RECEIPTS: POSTED general-ledger movement on revenue accounts (credit-normal;
--                     year-end CLOSING JEV excluded). PAYMENTS: the actual CHECKS issued (fims.checks.amount)
--                     — NOT the JEV/ledger — classified by the object of the voucher each check paid
--                     (checks → disbursement_vouchers → account_code pattern, else expense_class 'PS'/'MOOE'/'CO').
--                     The statement keeps the official 9-line format, so a check whose voucher carries no object
--                     (e.g. a payable-settlement DV coded only to Accounts Payable 2-01) cannot be placed on a
--                     line and is left out — a source-data coding gap NHA should fix (carry the object forward).
--
-- LINE → ACCOUNT mapping lives in the line_map CTE (account_code LIKE pattern).
-- Capital Expenditures excludes "Accumulated ..." (contra-asset depreciation) accounts.
-- Lines with budget_src='none' (own-income receipts, reverted-to-trust, dividends) have
-- no budget source in the schema.
--
-- fims.v_scbaa_lines (below) is the catalog of the 9 statement lines. The reader LEFT JOINs
-- it to v_scbaa_figures so every line always prints — even for a year with no data at all.
--
-- NOTE: budget here counts every budget_line_item of the year's requests. To restrict to
-- the Approved COB only, add `JOIN fims.settings_status st ON st.id = br.status_id
-- AND st.name = 'Approved'` to budget_bli (mirrors v_far1_figures).
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_scbaa_figures AS
WITH line_map(line_key, section, label, sort_order, normal, budget_src, pattern, exclude_accum) AS (
    VALUES
        ('services_income',      'receipts', 'Services and Business Income',                 1, 'credit', 'none',    '4-02%',         false),
        ('assistance_subsidy',   'receipts', 'Assistance and Subsidy',                       2, 'credit', 'subsidy', '4-03%',         false),
        ('others_receipts',      'receipts', 'Others',                                       3, 'credit', 'none',    '4-01%',         false),
        ('others_receipts',      'receipts', 'Others',                                       3, 'credit', 'none',    '4-04%',         false),
        ('others_receipts',      'receipts', 'Others',                                       3, 'credit', 'none',    '4-05%',         false),
        ('others_receipts',      'receipts', 'Others',                                       3, 'credit', 'none',    '4-06%',         false),
        ('personnel_services',   'payments', 'Personnel Services',                           4, 'debit',  'bli',     '5-01%',         false),
        ('mooe',                 'payments', 'Maintenance and Other Operating Expenses',     5, 'debit',  'bli',     '5-02%',         false),
        ('capital_expenditures', 'payments', 'Capital Expenditures',                         6, 'debit',  'bli',     '1-06%',         true),
        ('capital_expenditures', 'payments', 'Capital Expenditures',                         6, 'debit',  'bli',     '1-07%',         true),
        ('capital_expenditures', 'payments', 'Capital Expenditures',                         6, 'debit',  'bli',     '1-08%',         true),
        ('capital_expenditures', 'payments', 'Capital Expenditures',                         6, 'debit',  'bli',     '1-10%',         true),
        ('reverted_trust',       'payments', 'Reverted to trust funds',                      7, 'debit',  'none',    '2-04-01-010%',  false),
        ('dividends',            'payments', 'Dividends',                                     8, 'debit',  'none',    '2-99-99-090%',  false),
        ('financial_expenses',   'payments', 'Financial Expenses',                           9, 'debit',  'bli',     '5-03%',         false)
),
lines AS (   -- one row per distinct line (collapse the multi-pattern rows)
    SELECT DISTINCT line_key, section, label, sort_order, budget_src FROM line_map
),
-- ACTUAL (Receipts): POSTED GL movement on revenue accounts, per book, per year (CLOSING JEV excluded).
-- Receipts are inflows, so they come from the ledger — there are no "checks" for money coming in.
actual_receipts AS (
    SELECT lm.line_key,
           COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int) AS fiscal_yr,
           g.book_id,
           SUM(g.credit - g.debit) AS actual_amount   -- receipts are credit-normal
    FROM fims.general_ledger g
    JOIN fims.chart_of_accounts c ON c.account_code = g.account_code
    JOIN line_map lm ON lm.section = 'receipts' AND c.account_code LIKE lm.pattern
    WHERE NOT EXISTS (
        SELECT 1 FROM fims.journal_entry_vouchers cj
        WHERE cj.jev_id = g.jev_id AND cj.jev_classification = 'CLOSING'
    )
    GROUP BY lm.line_key, COALESCE(g.fiscal_yr, EXTRACT(YEAR FROM g.posting_date)::int), g.book_id
),
-- Resolve each Disbursement Voucher to its SCBAA payment line: first by the DV's accounting-entry
-- account_code (same patterns as the budget side), else by its expense_class tag.
dv_payment_line AS (
    SELECT dv.dv_id,
           COALESCE(
               (SELECT lm.line_key FROM line_map lm
                 WHERE lm.section = 'payments' AND dv.account_code IS NOT NULL AND dv.account_code LIKE lm.pattern
                 ORDER BY lm.sort_order LIMIT 1),
               -- expense_class tags in the data are 'PS' | 'MOOE' | 'CO' (the DV form's
               -- short codes; 'CAPITAL_OUTLAY' kept as an alias for CO in case older rows use it)
               CASE dv.expense_class
                   WHEN 'PS'             THEN 'personnel_services'
                   WHEN 'MOOE'           THEN 'mooe'
                   WHEN 'CO'             THEN 'capital_expenditures'
                   WHEN 'CAPITAL_OUTLAY' THEN 'capital_expenditures'
               END
           ) AS line_key
    FROM fims.disbursement_vouchers dv
),
-- ACTUAL (Payments): the CHECKS actually issued (fims.checks) — NOT the JEV/ledger — summed by the
-- payment line of the voucher each check paid. Checks carry no book_id, so payments actual is
-- agency-wide (book_id NULL), the same grain as the budget. Only checks already RELEASED (or later: ENCASHED/OUTSTANDING/STALE) count; PREPARED, CANCELLED and VOIDED are left out.
-- Each issued check (not cancelled/voided/spoiled) is classified by its voucher's object of expenditure
-- (dv_payment_line). The statement keeps the official 9-line format, so a check whose voucher carries no
-- object (e.g. a payable-settlement DV coded only to Accounts Payable) cannot be placed on a line and is
-- left out — see the NHA data-coding note in the class/file header.
actual_payments AS (
    SELECT dl.line_key,
           COALESCE(EXTRACT(YEAR FROM ck.check_date)::int, dv.fiscal_yr) AS fiscal_yr,
           NULL::int AS book_id,
           SUM(ck.amount) AS actual_amount
    FROM fims.checks ck
    JOIN fims.disbursement_vouchers dv ON dv.dv_id = ck.dv_id
    JOIN dv_payment_line dl ON dl.dv_id = dv.dv_id
    WHERE ck.entry_type = 'Issued'
      AND UPPER(ck.status) IN ('RELEASED', 'ENCASHED', 'OUTSTANDING', 'STALE')  -- released checks only (not PREPARED/CANCELLED/VOIDED)
      AND dl.line_key IS NOT NULL
    GROUP BY dl.line_key, COALESCE(EXTRACT(YEAR FROM ck.check_date)::int, dv.fiscal_yr)
),
actual AS (
    SELECT line_key, fiscal_yr, book_id, actual_amount FROM actual_receipts
    UNION ALL
    SELECT line_key, fiscal_yr, book_id, actual_amount FROM actual_payments
),
-- BUDGET (Payments): budget_line_items rolled to the line's chart class, agency-wide
budget_bli AS (
    SELECT lm.line_key, br.fiscal_yr,
           SUM(COALESCE(bli.proposed_amount, 0)) AS original,
           SUM(CASE WHEN COALESCE(bli.revised_amount, 0) <> 0 THEN bli.revised_amount ELSE COALESCE(bli.proposed_amount, 0) END) AS final
    FROM fims.budget_line_items bli
    JOIN fims.budget_req br           ON br.budget_reference_number = bli.budget_reference_number
    JOIN fims.chart_of_accounts c     ON c.account_id::text = bli.account_id::text
    JOIN line_map lm ON lm.budget_src = 'bli' AND c.account_code LIKE lm.pattern
        AND (NOT lm.exclude_accum OR c.account_title NOT ILIKE '%Accumulated%')
    GROUP BY lm.line_key, br.fiscal_yr
),
-- BUDGET (Assistance and Subsidy): SARO/NCA fund releases for the year, agency-wide
budget_subsidy AS (
    SELECT 'assistance_subsidy'::text AS line_key, ft.fiscal_year AS fiscal_yr,
           SUM(ft.amount) AS original, SUM(ft.amount) AS final
    FROM fims.fund_tracking ft
    JOIN fims.fund_tracking_type t ON t.fund_tracking_type_id = ft.tracking_type_id
    WHERE ft.deleted_at IS NULL AND t.fund_tracking_code IN ('SARO', 'NCA')
    GROUP BY ft.fiscal_year
),
budget AS (
    SELECT line_key, fiscal_yr, original, final FROM budget_bli
    UNION ALL
    SELECT line_key, fiscal_yr, original, final FROM budget_subsidy
)
-- ACTUAL rows (per book; zero budget)
SELECT a.fiscal_yr, a.book_id, l.line_key, l.section, l.label, l.sort_order, l.budget_src,
       0::numeric AS budget_original, 0::numeric AS budget_final, a.actual_amount
FROM actual a JOIN lines l ON l.line_key = a.line_key
UNION ALL
-- BUDGET rows (agency-wide, book_id NULL; zero actual)
SELECT b.fiscal_yr, NULL::int, l.line_key, l.section, l.label, l.sort_order, l.budget_src,
       b.original, b.final, 0::numeric
FROM budget b JOIN lines l ON l.line_key = b.line_key;

-- ============================================================================
-- fims.v_scbaa_lines — the catalog of the 9 SCBAA statement lines, in print order.
-- The reader LEFT JOINs this to v_scbaa_figures so every line always appears, even
-- when a fiscal year has no ledger or budget data. Keep in sync with line_map above.
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_scbaa_lines AS
SELECT * FROM (VALUES
    ('services_income',      'receipts', 'Services and Business Income',             1, 'none'),
    ('assistance_subsidy',   'receipts', 'Assistance and Subsidy',                   2, 'subsidy'),
    ('others_receipts',      'receipts', 'Others',                                   3, 'none'),
    ('personnel_services',   'payments', 'Personnel Services',                       4, 'bli'),
    ('mooe',                 'payments', 'Maintenance and Other Operating Expenses', 5, 'bli'),
    ('capital_expenditures', 'payments', 'Capital Expenditures',                     6, 'bli'),
    ('reverted_trust',       'payments', 'Reverted to trust funds',                  7, 'none'),
    ('dividends',            'payments', 'Dividends',                                8, 'none'),
    ('financial_expenses',   'payments', 'Financial Expenses',                       9, 'bli')
) AS t(line_key, section, label, sort_order, budget_src);
