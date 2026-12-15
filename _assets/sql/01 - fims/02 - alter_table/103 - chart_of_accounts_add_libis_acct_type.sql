-- ALTER: fims.chart_of_accounts — LIBIS crosswalk pointer.
--
-- libis_acct_type = the LIBIS ACCT_TYPE(s) (ACCOUNT TYPE_1.pdf, 187 rows) matched to this account, returned as
-- `account_type` by GET /LIBIS/api/v1/chart-of-accounts. LIBIS's ACCT_TYPE is finer than a GL account: one
-- GL account can be the target of several ACCT_TYPEs, so the column holds a comma-separated list, ascending
-- (e.g. '166,203,533,537'). NULL for every account LIBIS never references.
--
-- Filled for the GL accounts by "04 - seed_data/52 - chart_of_accounts_libis_acct_type_backfill.sql".
-- (Not to be confused with account_type, the FIMS class: Asset / Liability / Equity / Revenue / Expense.)
ALTER TABLE fims.chart_of_accounts
    ADD COLUMN IF NOT EXISTS libis_acct_type VARCHAR(500);

COMMENT ON COLUMN fims.chart_of_accounts.libis_acct_type IS 'Comma-separated list of the LIBIS ACCT_TYPEs matched to this account (ACCOUNT TYPE_1.pdf), if any — not the FIMS class in account_type';
