-- The row statuses of fims.petty_cash_vouchers (status_for = 'petty_cash_voucher') — same convention
-- as "04 - seed_data/44 - petty_cash_fund_statuses.sql".
--
-- PettyCashVoucherService::REVIEW_STEPS is empty: a new PCV is issued straight as 'Issued' and moves
-- to 'Liquidated' only through the separate liquidate() action, never through changeStatus(). DRAFT
-- and CANCELLED are seeded now so a draft/void path is a code change only, later, with no migration.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'petty_cash_voucher', v.code, v.name, v.color
FROM (VALUES ('DRAFT', 'Draft', '#6B7280'),
             ('ISSUED', 'Issued', '#D97706'),
             ('LIQUIDATED', 'Liquidated', '#16A34A'),
             ('CANCELLED', 'Cancelled', '#DC2626')) AS v (code, name, color)
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'petty_cash_voucher' AND s.status_code = v.code);
