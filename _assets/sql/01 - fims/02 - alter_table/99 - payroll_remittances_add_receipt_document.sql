-- Treasury/Accounting's "Confirm Receipt" step (DeductionRemittanceService::confirm()) only ever
-- asked for a typed receipt/confirmation number and date — no proof document, even though
-- receipt_attachment_id already existed on this table (added for this, but never wired up by any
-- caller — dead column, left as-is rather than removed since it's out of this change's scope).
-- Stores the raw object-storage key (POST /api/upload/file) directly, same convention as
-- fims.collection_report_deposits.deposit_slip_url / fims.cross_access_requests.
-- supporting_document_url — never a browsable URL by itself; resolved to a fresh presigned view
-- URL on every read via FileUploadServices::viewUrlFor().
ALTER TABLE fims.payroll_remittances
    ADD COLUMN IF NOT EXISTS receipt_document_url text;
