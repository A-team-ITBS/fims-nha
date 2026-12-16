-- ============================================================================
-- DV Remittance Receipts - BIR's receipt / confirmation and proof for a monthly Remittance DV.
--
-- Remittance List (Deductions) page: the monthly Remittance DV (claimant BIR, every tax of the month) is paid by Treasury's "Remit" -
-- a bank transfer, not an NHA check and not an FTLA. RemittanceListService::remit() posts the payment entry (Dr Accounts Payable / Cr Cash in Bank),
-- releases the DV (FOR_TREASURY -> RELEASED) and files the receipt here, in one transaction. recordReceipt() files the receipt only, for a Remittance DV
-- that was released some other way (recorded_via = 'RECORD').
--
-- ONE row per Remittance DV (fims.dv_deduction_remittances has many rows per DV - one per source voucher and tax - so the receipt cannot live there).
-- form_refs holds the optional reference BIR gave each return it confirmed, e.g. {"EWT": "0619-E ref", "VAT": "...", "PT": "..."}.
-- The row goes when the Remittance DV is deleted (ON DELETE CASCADE); a released DV can no longer be cancelled.
-- ============================================================================

CREATE TABLE IF NOT EXISTS fims.dv_remittance_receipts (
    receipt_id            SERIAL PRIMARY KEY,
    remit_dv_id           INTEGER      NOT NULL UNIQUE REFERENCES fims.disbursement_vouchers (dv_id) ON DELETE CASCADE,
    receipt_no            VARCHAR(100) NOT NULL,
    receipt_date          DATE         NOT NULL,
    receipt_document_url  TEXT         NOT NULL,
    bank_account_id       INTEGER      REFERENCES fims.bank_accounts (bank_account_id),
    form_refs             JSONB        NOT NULL DEFAULT '{}'::jsonb,
    method                VARCHAR(20)  NOT NULL DEFAULT 'BANK_TRANSFER',
    recorded_via          VARCHAR(10)  NOT NULL DEFAULT 'REMIT' CHECK (recorded_via IN ('REMIT', 'RECORD')),
    created_by            INTEGER,
    created_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

COMMENT ON TABLE  fims.dv_remittance_receipts IS 'BIR''s receipt / confirmation and proof of payment for a monthly Remittance DV (Remittance List page); one row per Remittance DV';
COMMENT ON COLUMN fims.dv_remittance_receipts.remit_dv_id          IS 'The Remittance DV (a remit_dv_id of fims.dv_deduction_remittances) that paid BIR';
COMMENT ON COLUMN fims.dv_remittance_receipts.receipt_no           IS 'BIR''s receipt / confirmation number (eFPS / bank)';
COMMENT ON COLUMN fims.dv_remittance_receipts.receipt_document_url IS 'Object-storage key of the uploaded proof of remittance';
COMMENT ON COLUMN fims.dv_remittance_receipts.bank_account_id      IS 'The bank account the remittance was paid from (the Cr Cash in Bank of the payment entry); null when the receipt was filed for a DV released another way';
COMMENT ON COLUMN fims.dv_remittance_receipts.form_refs            IS 'Optional reference per BIR return: {"EWT": ..., "VAT": ..., "PT": ...} (0619-E / 1601-EQ, 1600-VT, 1600-PT)';
COMMENT ON COLUMN fims.dv_remittance_receipts.recorded_via         IS 'REMIT = filed by Treasury''s Remit (which also paid and released the DV) | RECORD = receipt filed afterwards for a DV released some other way';
