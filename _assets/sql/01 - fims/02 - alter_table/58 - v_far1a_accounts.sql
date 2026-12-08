-- ============================================================================
-- fims.v_far1a_accounts — DBM FAR No. 1-A (by Object of Expenditure), one row per account
--
-- Built on fims.v_far1_figures (57), so FAR 1 and FAR 1-A always add up to the same totals.
-- One row per (fiscal_yr, rc_id, account). Filter on fiscal_yr (always) and rc_id (the RC scope).
--
--   object_class  5-01 PS · 5-02 MOOE · any 1-… account CO · anything else Others (the COB's rule, CobService::expenseClassSql)
--   obligation    the four quarters added together (FAR 1-A shows the year only)
--   disbursement  the four quarters added together
--   unreleased_appropriation = appropriation - allotment      (Not yet released)
--   unobligated_allotment    = allotment - obligation         (Not yet obligated)
--   unpaid_obligation        = obligation - disbursement      (Not yet paid)
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_far1a_accounts AS
SELECT t.fiscal_yr, t.rc_id,
       CASE WHEN t.account_code LIKE '5-01%' THEN 'PS'
            WHEN t.account_code LIKE '5-02%' THEN 'MOOE'
            WHEN t.account_code LIKE '1-%'   THEN 'CO'
            ELSE 'Others' END AS object_class,
       COALESCE(t.account_code, '') AS account_code,
       CASE WHEN t.account_code IS NULL THEN '(No account)' ELSE t.account_title END AS account_title,
       t.appropriation, t.allotment, t.obligation, t.disbursement,
       t.appropriation - t.allotment AS unreleased_appropriation,
       t.allotment - t.obligation AS unobligated_allotment,
       t.obligation - t.disbursement AS unpaid_obligation
FROM (
    SELECT fiscal_yr, rc_id, account_code, account_title,
           SUM(appropriation) AS appropriation,
           SUM(allotment) AS allotment,
           SUM(obligation_q1 + obligation_q2 + obligation_q3 + obligation_q4) AS obligation,
           SUM(disbursement_q1 + disbursement_q2 + disbursement_q3 + disbursement_q4) AS disbursement
    FROM fims.v_far1_figures
    GROUP BY fiscal_yr, rc_id, account_code, account_title
) t;
