-- Funding Agency: updated_at + deleted_at (12-16, user request: "add a column updated_at and deleted_at both data type is timestamp —
-- if delete it just update the deleted_at, if the data has been edited it should update the updated_at on that data").
--
--   updated_at  stamped by AgencyServices::update() on every edit of the row (the Edit form and Link SL). NULL = never edited since it was added.
--   deleted_at  a SOFT delete: AgencyServices::delete() only sets it (updated_at is not touched) and the row stays. NULL = a live agency. Every read of
--               fims.agency (the register, the pick lists, the name checks, the Trust Fund import lookup, the fund_tracking join) skips a row whose deleted_at is set.
--
-- fims.agency.name was UNIQUE for ALL rows (constraint agency_name_key); a soft-deleted agency would then block adding the same name again. The constraint is
-- replaced by a UNIQUE INDEX of the same name over the live rows only (WHERE deleted_at IS NULL) — the rule for live agencies is exactly what it was.
--
-- Run it BEFORE deploying the API (the new AgencyServices / FundTrackingServices select deleted_at: until the column exists the Funding Agency page and the
-- fund_tracking reads fail). Safe to re-run, and safe on a database that already holds soft-deleted rows.

ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP;
ALTER TABLE fims.agency ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP;

COMMENT ON COLUMN fims.agency.updated_at IS 'When the agency was last edited (set by every update); NULL = never edited since it was added';
COMMENT ON COLUMN fims.agency.deleted_at IS 'Soft delete: when the agency was deleted; NULL = live. Deleted rows are skipped by every read and keep their data';

-- name is unique among the live agencies only
ALTER TABLE fims.agency DROP CONSTRAINT IF EXISTS agency_name_key;
CREATE UNIQUE INDEX IF NOT EXISTS agency_name_key ON fims.agency (name) WHERE deleted_at IS NULL;

CREATE INDEX IF NOT EXISTS idx_agency_deleted_at ON fims.agency (deleted_at);
