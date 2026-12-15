-- ============================================================================
-- Chart of Accounts — LIBIS ACCT_TYPE crosswalk for the GL accounts.
--
-- Fills fims.chart_of_accounts.libis_acct_type ("02 - alter_table/103 - chart_of_accounts_add_libis_acct_type.sql")
-- from ACCOUNT TYPE_1.pdf (the LIBIS ACCT_TYPE reference, 187 rows). One GL account can be matched by several
-- LIBIS ACCT_TYPEs (e.g. 1-03-01-011 by 28 of them), so each row lists ALL of them, comma-separated, ascending.
-- Keyed by the 4-part GL account_code (the UACS code), which is the stable key; account_id is never used.
--
-- Carried over from the earlier system (its shared.chart_of_accounts backfill). Only the GL level is carried:
-- that system also matched ACCT_TYPEs to its sub-ledger masters, and the sub-ledger tables no longer exist
-- here (a sub-ledger is now a child row of fims.chart_of_accounts), so a sub-ledger row has no ACCT_TYPE of its
-- own and GET /LIBIS/api/v1/chart-of-accounts returns null for it.
--
-- A code that is not in the chart (or is not there any more) simply matches nothing. Idempotent: the
-- IS DISTINCT FROM guard makes a re-run a no-op.
-- ============================================================================

UPDATE fims.chart_of_accounts coa
SET libis_acct_type = v.libis_acct_type
FROM (VALUES
    ('1-01-01-020', '657'),
    ('1-02-05-010', '661'),
    ('1-03-01-010', '336,341,346,351,356,361,366,593,597,601,605,606,607,609,613,617'),
    ('1-03-01-011', '166,203,533,537,541,545,549,550,553,557,561,565,566,569,573,574,575,577,581,585,589,590,621,625,629,633,634,635'),
    ('1-03-01-040', '510,511'),
    ('1-03-01-050', '179'),
    ('1-03-01-280', '410,411,416,420,500,501,503,504,505,506,507,508,509,512,513,516,517,518,519,520,521,522,523,525,527,529,531'),
    ('1-03-01-990', '514'),
    ('1-03-03-010', '801'),
    ('1-03-03-030', '515,524'),
    ('1-03-05-020', '301'),
    ('1-03-05-280', '406'),
    ('1-03-05-990', '312,313,324,325'),
    ('1-04-03-020', '808'),
    ('1-99-01-010', '655'),
    ('1-99-01-020', '656'),
    ('1-99-01-030', '651'),
    ('1-99-01-040', '650'),
    ('1-99-03-020', '799'),
    ('1-99-04-010', '811'),
    ('2-01-01-060', '171'),
    ('2-02-01-010', '794'),
    ('2-02-01-020', '175'),
    ('2-02-01-030', '173,810'),
    ('2-02-01-060', '165,167'),
    ('2-02-01-070', '646'),
    ('2-04-01-010', '641,642,644,645,647,786,787,788'),
    ('2-04-01-040', '796'),
    ('2-05-01-990', '161,162,163,164,750'),
    ('2-99-99-990', '169,177,680'),
    ('3-01-01-010', '795,798'),
    ('4-02-01-010', '109,113'),
    ('4-02-01-020', '101'),
    ('4-02-01-040', '115,125,141,149'),
    ('4-02-01-130', '103,105,107,108,111,117,121,123,127,129,131,133,135,143,147,328'),
    ('4-02-01-140', '791'),
    ('4-02-01-990', '145,792'),
    ('4-02-02-050', '331,333,338,367,740,780'),
    ('4-02-02-200', '665'),
    ('4-02-02-220', '660'),
    ('4-02-02-230', '119,790'),
    ('4-02-02-990', '803'),
    ('4-03-01-010', '675'),
    ('4-04-02-010', '804'),
    ('4-05-01-040', '670'),
    ('4-06-01-020', '797'),
    ('4-06-03-010', '201'),
    ('4-06-03-990', '106,137,139,151,306,311,316,318,321,326,710,720,730,753,760,770'),
    ('5-01-01-010', '789'),
    ('5-01-02-040', '806'),
    ('5-01-02-990', '805'),
    ('5-02-01-020', '802'),
    ('5-02-03-010', '793'),
    ('5-02-10-030', '800'),
    ('5-02-14-990', '809'),
    ('5-02-15-010', '785'),
    ('5-02-99-030', '807')
) AS v(account_code, libis_acct_type)
WHERE coa.account_code = v.account_code
  AND coa.libis_acct_type IS DISTINCT FROM v.libis_acct_type;
