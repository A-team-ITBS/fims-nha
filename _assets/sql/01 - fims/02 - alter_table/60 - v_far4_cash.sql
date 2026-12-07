-- ============================================================================
-- fims.v_far4_cash — the cash movements behind DBM FAR No. 4 (Monthly Report of Disbursements)
--
-- One row per check, per ADA release and per NCA. The report filters on fiscal_yr and doc_date and adds them up per bank account.
--
--   kind          'CHECK' · 'ADA' (money paid out) · 'NCA' (cash allocation received)
--   fiscal_yr     CHECK / ADA: the year of the check / ADA date. NCA: fund_tracking.fiscal_year
--   doc_date      check_date · ada_date · the NCA date
--   bank_account_id  the bank account paid from; for an NCA, matched by fund_tracking.bank_account_no = bank_accounts.account_number
--                 (NULL when no bank account matches)
--   dv_no, account_code, object_class
--                 the DV paid and its account. A check is linked by checks.dv_id, else by checks.dv_number = dv_no (the app saves only the
--                 number); an ADA by ada_releases.dv_number = dv_no. dv_no is unique, so a payment never matches two DVs.
--                 object_class: 5-01 PS · 5-02 / 5-03 MOOE · 1-06 / 1-07 CO · anything else (or no DV found) Others
--
-- Cancelled / void checks, cancelled ADA and deleted NCAs are left out. NCA = fund_tracking.tracking_type_id 2.
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_far4_cash AS
SELECT 'CHECK'::text AS kind, EXTRACT(YEAR FROM c.check_date)::int AS fiscal_yr, c.check_date AS doc_date,
       c.check_number AS doc_no, c.payee, c.amount, c.bank_account_id, dv.dv_no, dv.account_code,
       CASE WHEN dv.account_code LIKE '5-01%' THEN 'PS'
            WHEN dv.account_code LIKE '5-02%' OR dv.account_code LIKE '5-03%' THEN 'MOOE'
            WHEN dv.account_code LIKE '1-06%' OR dv.account_code LIKE '1-07%' THEN 'CO'
            ELSE 'Others' END AS object_class
FROM fims.checks c
LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = COALESCE(c.dv_id, (SELECT d.dv_id FROM fims.disbursement_vouchers d WHERE d.dv_no = c.dv_number))
WHERE COALESCE(c.status, '') NOT ILIKE 'cancel%' AND COALESCE(c.status, '') NOT ILIKE 'void%'
UNION ALL
SELECT 'ADA', EXTRACT(YEAR FROM a.ada_date)::int, a.ada_date,
       a.ada_no, a.payee, a.amount, a.bank_account_id, dv.dv_no, dv.account_code,
       CASE WHEN dv.account_code LIKE '5-01%' THEN 'PS'
            WHEN dv.account_code LIKE '5-02%' OR dv.account_code LIKE '5-03%' THEN 'MOOE'
            WHEN dv.account_code LIKE '1-06%' OR dv.account_code LIKE '1-07%' THEN 'CO'
            ELSE 'Others' END
FROM fims.ada_releases a
LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_no = a.dv_number
WHERE COALESCE(a.status, '') NOT ILIKE 'cancel%'
UNION ALL
SELECT 'NCA', ft.fiscal_year, ft.date, NULL, NULL, ft.amount, ba.bank_account_id, NULL, NULL, NULL
FROM fims.fund_tracking ft
LEFT JOIN fims.bank_accounts ba ON ba.account_number = ft.bank_account_no
WHERE ft.deleted_at IS NULL AND ft.tracking_type_id = 2;
