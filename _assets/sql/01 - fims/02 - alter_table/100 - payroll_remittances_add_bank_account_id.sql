-- DeductionRemittanceService::remit() now records which bank account the remittance was paid
-- from (bank transfer, not a check — see that method's own comment on auto-creating the payment
-- JEV the same way CheckProcessingService::saveCheck() does for a check-based DV release). The
-- JEV itself is the authoritative accounting record either way; this column is just for display
-- on the Remittances page without having to look the JEV up.
-- ADD CONSTRAINT has no IF NOT EXISTS of its own (unlike ADD COLUMN) — guarded with a DO block
-- instead so this is safe to run any number of times.
ALTER TABLE fims.payroll_remittances
    ADD COLUMN IF NOT EXISTS bank_account_id integer;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint WHERE conname = 'fk_payroll_remittances_bank_account_id'
    ) THEN
        ALTER TABLE fims.payroll_remittances
            ADD CONSTRAINT fk_payroll_remittances_bank_account_id FOREIGN KEY (bank_account_id)
                REFERENCES fims.bank_accounts(bank_account_id) ON DELETE SET NULL;
    END IF;
END $$;
