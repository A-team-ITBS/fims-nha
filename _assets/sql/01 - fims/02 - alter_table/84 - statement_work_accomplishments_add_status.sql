-- Fixed Assets / Investment Property: the STATUS of a transferred infrastructure record or donated asset — two values:
--   Existing   - set automatically when the record is added (Infrastructure IAR, or Add Donated Asset: a donated asset is an existing asset too); the default of this column
--   Demolished - set afterwards on the Fixed Assets / Investment Property pages (Actions); only those two pages show the status
-- Re-runnable.
ALTER TABLE fims.statement_work_accomplishments ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'Existing';

-- (a first version of this script also allowed 'Donated': a donated asset is simply Existing)
ALTER TABLE fims.statement_work_accomplishments DROP CONSTRAINT IF EXISTS chk_swa_status;
UPDATE fims.statement_work_accomplishments SET status = 'Existing' WHERE status NOT IN ('Existing', 'Demolished');
ALTER TABLE fims.statement_work_accomplishments ADD CONSTRAINT chk_swa_status CHECK (status IN ('Existing', 'Demolished'));

COMMENT ON COLUMN fims.statement_work_accomplishments.status IS 'Existing (default, set automatically; a donated asset too) | Demolished (set on the Fixed Assets / Investment Property pages)';
