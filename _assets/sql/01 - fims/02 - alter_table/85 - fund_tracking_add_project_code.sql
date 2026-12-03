-- ============================================================================
-- fims.fund_tracking.project_code — the Project a SARO is for.
--
-- The SARO form (saro-processing-form.php) used to pick a Sub-Program. It now picks a PROJECT, and the Program and Sub-Program
-- fields fill in from it (fims.project carries both: program_code and sub_program_code). The project is saved here;
-- `sub_program` keeps being saved too — as the sub-program CODE of the picked project — because Status of Funds, the Budget Revision
-- form and the other readers of fund_tracking.sub_program work from it. The program is never stored on its own: it follows from the
-- project (or, for a SARO saved before this column, from its sub_program).
--
-- project_code: soft reference to fims.project.project_code (VARCHAR(64) since "02 - alter_table/15"), no FK — fims.fund_tracking
-- declares none of its references as FKs (see "01 - table/29"); FundTrackingServices::validateReferences() checks it exists.
-- Nullable: every existing SARO stays valid with no project. Safe to re-run. Run this BEFORE deploying the API that reads it
-- (baseSelect() selects ft_rec.project_code).
-- ============================================================================
ALTER TABLE fims.fund_tracking
    ADD COLUMN IF NOT EXISTS project_code VARCHAR(64);

COMMENT ON COLUMN fims.fund_tracking.project_code IS
    'fims.project.project_code this SARO is for, picked on the SARO form (soft reference, no FK). sub_program holds that project''s sub-program code alongside it. NULL = no project (SAROs saved before this column).';

CREATE INDEX IF NOT EXISTS idx_fund_tracking_project_code ON fims.fund_tracking (project_code);
