-- DeductionRemittanceService::remit() now records which bank account the remittance was paid
-- from (bank transfer, not a check — see that method's own comment on auto-creating the payment
-- JEV the same way CheckProcessingService::saveCheck() does for a check-based DV release). The
-- JEV itself is the authoritative accounting record either way; this column is just for display
-- on the Remittances page without having to look the JEV up.
ALTER TABLE fims.payroll_remittances
    ADD COLUMN bank_account_id integer,
    ADD CONSTRAINT fk_payroll_remittances_bank_account_id FOREIGN KEY (bank_account_id)
        REFERENCES fims.bank_accounts(bank_account_id) ON DELETE SET NULL;
