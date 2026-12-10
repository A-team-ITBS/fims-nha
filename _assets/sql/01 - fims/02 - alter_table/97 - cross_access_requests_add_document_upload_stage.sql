-- Inserts a "supporting document" stage between Treasury's Approve and the actual FTLA
-- creation for a Movement Request: FMD requests -> Treasury approves -> FMD uploads the
-- approved supporting document -> Treasury generates the FTLA. Previously approveMovementRequest()
-- created the FTLA immediately on approval (see CrossAccessService.php's own comment history) —
-- this splits that single step into APPROVED (reviewed, no FTLA yet) -> DOCUMENT_UPLOADED (FMD's
-- document attached) -> GENERATED (Treasury triggered FtlaService::create(), fund_transfer_id set).
ALTER TABLE fims.cross_access_requests
    DROP CONSTRAINT chk_cross_access_requests_status,
    ADD CONSTRAINT chk_cross_access_requests_status
        CHECK (status IN ('PENDING', 'APPROVED', 'DOCUMENT_UPLOADED', 'GENERATED', 'REJECTED')),
    ADD COLUMN supporting_document_url text,
    ADD COLUMN document_uploaded_by integer,
    ADD COLUMN document_uploaded_at timestamp without time zone,
    ADD COLUMN generated_by integer,
    ADD COLUMN generated_at timestamp without time zone;

-- Any request already sitting as APPROVED under the old flow had its FTLA created immediately
-- (fund_transfer_id is already set) — reclassify those as GENERATED so they don't get stuck
-- waiting for a document upload step they never needed.
UPDATE fims.cross_access_requests
SET status = 'GENERATED', generated_by = reviewed_by, generated_at = reviewed_at
WHERE status = 'APPROVED' AND fund_transfer_id IS NOT NULL;
