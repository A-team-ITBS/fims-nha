-- ============================================================
-- ALTER: fims.budget_req — add program_status_id, program_approved_at
-- The CO/Program side now has its OWN status and its OWN approval, independent of the COE side:
--   status_id          — COE's status (unchanged): Draft -> For Review -> For Endorsement -> Approved
--   program_status_id  — CO's status:              Draft -> For Endorsement -> Approved
--                        (no "For Review": the Budget Officer files/submits the CO himself, so it goes
--                        straight to the Budget Head; a Return from the Budget Head gives "Returned" and
--                        clears program_submitted_at so FMD can edit and resubmit)
--   program_approved_at — stamped when the Budget Head approves the CO side; cleared on a Return.
--                        Downstream readers (COB, Project Costing, budget line balances) treat a CO line as
--                        approved only when this is set (they used to read program_submitted_at).
--
-- NULL program_status_id = CO side has no status yet (no Program added); read as Draft once Programs exist.
-- Statuses are the existing fims.settings_status rows (status_for = 'budget_req') — nothing new to seed.
--
-- Idempotent: safe to run any number of times.
-- ============================================================
ALTER TABLE fims.budget_req
    ADD COLUMN IF NOT EXISTS program_status_id INTEGER,
    ADD COLUMN IF NOT EXISTS program_approved_at TIMESTAMPTZ;

COMMENT ON COLUMN fims.budget_req.program_status_id IS
    'Status (fims.settings_status, status_for = budget_req) of the CO/Program side only. status_id belongs to the COE side.';
COMMENT ON COLUMN fims.budget_req.program_approved_at IS
    'When the Budget Head approved the CO/Program side. NULL = not approved. Cleared when the CO side is Returned.';
