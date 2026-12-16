-- ============================================================================
-- LIBIS account types — the LIBIS ACCT_TYPE reference file ("ACCOUNT TYPE.pdf"), one row per ACCT_TYPE.
--
-- LIBIS's BCS Operator picks an ACCT_TYPE (a kind of collection: "Registration Fee", "LR-LGU(NHA)" ...) and each one is
-- posted to a general ledger account. Several ACCT_TYPEs can post to the SAME account (510 "LR-LGU(NHA)" and 511 "LR-LGU(CISFA)"
-- both post to 1-03-01-040), so the ACCT_TYPE is the key here, not the account.
--
-- Read by GET /LIBIS/api/v1/chart-of-accounts (LIBIS/app/services/LibisChartOfAccountsService.php), which joins account_code to
-- fims.chart_of_accounts. Filled by "04 - seed_data/53 - libis_account_types.sql". Read-only reference data: no screen edits it.
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.libis_account_types (
    acct_type     VARCHAR(10)  PRIMARY KEY,            -- the LIBIS ACCT_TYPE, e.g. '510'
    ngas_code     VARCHAR(30)  NOT NULL,               -- NGAS_CODE as the file has it (5-part, e.g. '1-03-01-040-00')
    account_code  VARCHAR(30)  NOT NULL,               -- the 4-part general ledger code = fims.chart_of_accounts.account_code
    edesc         VARCHAR(100) NOT NULL,               -- EDESC of the file (short description)
    ldesc         VARCHAR(200) NOT NULL,               -- LDESC of the file (long description)
    tag           SMALLINT                             -- TAG of the file (LIBIS's own grouping)
);

CREATE INDEX IF NOT EXISTS idx_libis_account_types_account_code ON fims.libis_account_types (account_code);
