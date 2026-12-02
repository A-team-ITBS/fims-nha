-- ALTER: fims.deduction_types, fims.atc_codes
-- Each deduction type / ATC code can carry a default GL account (fims.chart_of_accounts) it posts
-- to — the Accounting Entries grid (app/pages/voucher/readone.php, prefix vje_) auto-fills a
-- credit line for any Deduction or ATC row whose type/code has this set, alongside the manual
-- Dr line Accounting still enters. Nullable: a deduction type / ATC code with no account_code
-- simply isn't auto-filled (its amount still reduces net_amount, Accounting just has to post it
-- manually, same as before this column existed).
ALTER TABLE fims.deduction_types
ADD COLUMN IF NOT EXISTS account_code VARCHAR(30);

COMMENT ON COLUMN fims.deduction_types.account_code IS 'Default GL account this deduction type posts to (credit) when the Accounting Entries grid auto-fills from it; nullable';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_deduction_types_account_code'
    ) THEN
        ALTER TABLE fims.deduction_types
        ADD CONSTRAINT fk_deduction_types_account_code
        FOREIGN KEY (account_code) REFERENCES fims.chart_of_accounts(account_code);
    END IF;
END $$;

-- The RETENTION/ATC default account_code backfills (this file originally set them directly) now run
-- in "04 - seed_data/41 - deduction_types_atc_codes_backfill_account_code.sql" instead — account_code
-- FKs to fims.chart_of_accounts, which isn't seeded yet when this alter-phase file runs.

ALTER TABLE fims.atc_codes
ADD COLUMN IF NOT EXISTS account_code VARCHAR(30);

COMMENT ON COLUMN fims.atc_codes.account_code IS 'Default GL liability account this ATC''s withholding posts to (credit) when the Accounting Entries grid auto-fills from it; nullable';

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_atc_codes_account_code'
    ) THEN
        ALTER TABLE fims.atc_codes
        ADD CONSTRAINT fk_atc_codes_account_code
        FOREIGN KEY (account_code) REFERENCES fims.chart_of_accounts(account_code);
    END IF;
END $$;
