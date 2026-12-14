-- ============================================================================
-- Actual Fund Receipt Recording — app/pages/actual-fund-receipt-page.php (Treasury),
-- routes app/routes/actual_fund_receipt.php, app/services/ActualFundReceiptService.php.
--
-- What Treasury actually received against a fund FMD registered in the Funding Registry
-- (fims.fund_tracking): an NCA, or a funding agreement (a Trust Fund / NDRRMC record).
-- One row per receipt — a fund can be received in instalments, so it can have several.
--
--   fund_tracking_id          -> fims.fund_tracking.id  (soft reference, like fims.fund_tracking_allocation:
--                                fims.fund_tracking declares no FKs of its own and is soft-deleted)
--   receipt_date              date the money was received / credited
--   amount_received           the ACTUAL amount received (typed by Treasury)
--   bank_credit_reference_no  the bank's reference for the credit (credit advice / transaction no.)
--   supporting_document_url   the proof document: an object-storage key (POST /api/upload/file), never a
--                             browsable URL — resolved to a fresh presigned link on every read through
--                             FileUploadServices::viewUrlFor(), same convention as
--                             fims.collection_report_deposits.deposit_slip_url
--
-- The STATUS is not stored: it is worked out from the receipts against the fund's amount each time
-- (ActualFundReceiptService) — PARTIAL (Partially Received) while what was received to date is less than the
-- fund's amount, FULL (Full Amount Received) once it reaches it. So correcting or deleting a receipt
-- re-states the status of the fund with no second place to keep in step.
--
-- Soft-deleted via deleted_at (a deleted receipt no longer counts toward the fund).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.actual_fund_receipts (
    receipt_id               SERIAL PRIMARY KEY,
    fund_tracking_id         INTEGER        NOT NULL,
    receipt_date             DATE           NOT NULL,
    amount_received          NUMERIC(18,2)  NOT NULL,
    bank_credit_reference_no VARCHAR(100)   NOT NULL,
    supporting_document_url  TEXT,
    created_by               INTEGER,
    created_at               TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by               INTEGER,
    updated_at               TIMESTAMP      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at               TIMESTAMP,
    CONSTRAINT chk_actual_fund_receipts_amount CHECK (amount_received > 0),
    CONSTRAINT fk_actual_fund_receipts_created_by FOREIGN KEY (created_by) REFERENCES uac.users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_actual_fund_receipts_updated_by FOREIGN KEY (updated_by) REFERENCES uac.users(user_id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_actual_fund_receipts_fund    ON fims.actual_fund_receipts (fund_tracking_id);
CREATE INDEX IF NOT EXISTS idx_actual_fund_receipts_date    ON fims.actual_fund_receipts (receipt_date);
CREATE INDEX IF NOT EXISTS idx_actual_fund_receipts_deleted ON fims.actual_fund_receipts (deleted_at);

COMMENT ON TABLE fims.actual_fund_receipts IS 'What Treasury actually received against an NCA or a funding agreement (Trust Fund / NDRRMC) registered by FMD — one row per receipt; the Partially / Full status is computed from these rows, not stored';
COMMENT ON COLUMN fims.actual_fund_receipts.fund_tracking_id IS 'fims.fund_tracking.id of the NCA / funding agreement the money was received for (soft reference, no FK)';
COMMENT ON COLUMN fims.actual_fund_receipts.supporting_document_url IS 'Object-storage key of the proof document (POST /api/upload/file); resolved to a presigned view URL on read, never stored as one';
