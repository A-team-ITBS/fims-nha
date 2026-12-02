-- Backfill: fims.deduction_types.account_code / fims.atc_codes.account_code
--
-- Both columns FK to fims.chart_of_accounts(account_code) (added in
-- "02 - alter_table/18 - deduction_types_atc_codes_add_account_code.sql"), so these literal-value
-- UPDATEs can only run once chart_of_accounts is seeded ("04 - seed_data/04 - fims_chart_of_accounts.sql")
-- — that's why they live here in the seed phase instead of alongside the column additions.
--
-- Retention withheld from a contractor is a liability until released — Guaranty/Security Deposits
-- Payable, the same account fims.sl_masters.'SL-RETENTION-01' already breaks down by SL.
UPDATE fims.deduction_types SET account_code = '2-04-01-040' WHERE code = 'RETENTION';

-- All of this project's seeded ATC codes are BIR withholding — they all post to the same Due to
-- BIR liability, same account fims.sl_masters.'SL-DUEBIR-WTAX' already breaks down by SL.
UPDATE fims.atc_codes SET account_code = '2-02-01-010' WHERE account_code IS NULL;
