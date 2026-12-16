-- ============================================================================
-- "Accounts Payable 1" sub-ledger (2-01-01-010-01) under Accounts Payable (2-01-01-010).
--
-- The default AP sub-ledger the PO / Infra IAR pro-forma entries credit (PoDrService::DEFAULT_PAYABLE_SL,
-- InfraIarService), and what a Disbursement Voucher with a PO / Contract now DEBITS instead of the RFA's
-- expense account (app/pages/voucher/readone.php VJE_AP1_SL, form.php vf_renderAcctPreview()) — the
-- liability was already booked when the delivery / accomplishment was accepted.
--
-- Parent looked up by account_code (the stable key), never account_id. Idempotent: skipped when the code
-- already exists (e.g. added by hand through Chart of Accounts).
-- ============================================================================

INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status, source_document, books)
SELECT 'APSL01', '2-01-01-010-01', 'Accounts Payable 1', 'Liability', p.account_id, TRUE, 'Active', 'AP sub-ledger (PO / Contract)', p.books
FROM fims.chart_of_accounts p
WHERE p.account_code = '2-01-01-010'
  AND NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts c WHERE c.account_code = '2-01-01-010-01')
LIMIT 1;
