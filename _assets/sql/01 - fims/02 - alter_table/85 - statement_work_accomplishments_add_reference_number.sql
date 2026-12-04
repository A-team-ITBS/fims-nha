-- Infrastructure records (IAR module -> Infrastructure tab -> Actions -> Upload MOA/Transfer): the PROJECT REFERENCE.
--   reference_number - the Reference Number typed with the MOA / transfer document; shown as "Project Reference" (and the reference for the merchandise inventory pages later)
--   moa_node_id     - the batch (fims.file_attachments.multiple_node_id) of the uploaded MOA / transfer documents (picture or link), like the donation's documents
-- Re-runnable. The reference number is UNIQUE (see the index at the end).
ALTER TABLE fims.statement_work_accomplishments ADD COLUMN IF NOT EXISTS reference_number VARCHAR(100);
ALTER TABLE fims.statement_work_accomplishments ADD COLUMN IF NOT EXISTS moa_node_id UUID;

COMMENT ON COLUMN fims.statement_work_accomplishments.reference_number IS 'Project Reference: the reference number of the MOA / transfer document (Upload MOA/Transfer)';
COMMENT ON COLUMN fims.statement_work_accomplishments.moa_node_id IS 'file_attachments batch of the MOA / transfer documents';

-- A Project Reference identifies ONE project: no two records may share it (compared without regard to upper / lower case). Records without one are not affected.
-- (if this fails, two records already share a reference: change one of them first)
CREATE UNIQUE INDEX IF NOT EXISTS uq_swa_reference_number ON fims.statement_work_accomplishments (LOWER(TRIM(reference_number))) WHERE COALESCE(TRIM(reference_number), '') <> '';
