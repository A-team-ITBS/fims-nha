-- Administration Fee DV — the CPA-approved entry (2026-12-02), its settings, and a cleanup of the Admin Fee DVs made before it.
--
-- The Admin Fee DV's entry is built once by AdminFeeService::entryFor() and saved as the DV's SETUP JEV in the billing DV's fund book:
--   Dr the billing DV's project cost account (e.g. 1-04-03-020 Work-in-Process)              the fee
--      Cr 2-01-01-010 Accounts Payable — the payee's SL (2-01-01-010-05 NHA Corporate Fund)  the fee
-- The DV's vendor is the NHA Corporate Fund (V-SB-005). The Management Fees income (4-02-02-340) is NOT on this DV; it belongs in the
-- Corporate Fund's books on receipt (not built yet).
-- Needs: 01 - table/57 (admin fee tables, disbursement_vouchers.admin_fee_id) and the app_settings table (01 - table/55).

-- 1. The accounts and the payee are settings, not hard-coded (AdminFeeService::setting(); these are also its fallbacks).
INSERT INTO fims.app_settings (setting_key, setting_value, updated_at) VALUES
    ('admin_fee_debit_account',     'BILLING',     NOW()),   -- 'BILLING' = the billing DV's own account, or a chart-of-accounts code
    ('admin_fee_credit_account',    '2-01-01-010', NOW()),   -- a GL code; the payee vendor's SL under it is used when it has one
    ('admin_fee_payee_vendor_code', 'V-SB-005',    NOW())    -- fims.vendors.vendor_code of the NHA Corporate Fund
ON CONFLICT (setting_key) DO NOTHING;

-- 2. Admin Fee DVs: drop the empty "Other" deductions (amount 0, no rate) the old prefill saved (5-02-14-990 / 4-02-02-340 at 0.00).
DELETE FROM fims.disbursement_voucher_deductions dd
 USING fims.disbursement_vouchers dv, fims.deduction_types dt
 WHERE dd.dv_id = dv.dv_id AND dv.admin_fee_id IS NOT NULL
   AND dt.deduction_type_id = dd.deduction_type_id AND dt.code = 'OTHER'
   AND COALESCE(dd.deduction_amount, 0) = 0 AND dd.rate IS NULL;

-- 3. Admin Fee DVs not yet posted (not RELEASED / CANCELLED, SETUP JEV not in the General Ledger): move them to the approved entry.
--    Posted ones are left alone (a posted entry is only changed by a reversal).
WITH payee AS (
    SELECT v.vendor_id, v.vendor_name, v.address, v.tin, sl.account_code AS sl_code
      FROM fims.vendors v
      LEFT JOIN fims.chart_of_accounts sl ON sl.account_id::text = v.sl_code::text
     WHERE v.vendor_code = COALESCE((SELECT setting_value FROM fims.app_settings WHERE setting_key = 'admin_fee_payee_vendor_code'), 'V-SB-005')
     LIMIT 1
), afdv AS (
    SELECT dv.dv_id, bdv.account_code AS billing_account,
           (SELECT j.book_id FROM fims.journal_entry_vouchers j WHERE j.dv_id = b.dv_id AND j.jev_type = 'SETUP' ORDER BY j.jev_id DESC LIMIT 1) AS billing_book
      FROM fims.disbursement_vouchers dv
      JOIN fims.settings_status st ON st.id = dv.status_id
      JOIN fims.admin_fee_billings b ON b.admin_fee_id = dv.admin_fee_id
      JOIN fims.disbursement_vouchers bdv ON bdv.dv_id = b.dv_id
     WHERE dv.admin_fee_id IS NOT NULL AND st.name NOT IN ('RELEASED', 'CANCELLED')
       AND NOT EXISTS (SELECT 1 FROM fims.general_ledger g JOIN fims.journal_entry_vouchers j ON j.jev_id = g.jev_id WHERE j.dv_id = dv.dv_id)
), dv_upd AS (
    UPDATE fims.disbursement_vouchers dv
       SET vendor_id = p.vendor_id, claimant_name = p.vendor_name, claimant_address = COALESCE(p.address, dv.claimant_address),
           employee_no_tin = COALESCE(p.tin, dv.employee_no_tin), account_code = a.billing_account,
           net_amount = dv.gross_amount - COALESCE((SELECT SUM(dd.deduction_amount) FROM fims.disbursement_voucher_deductions dd WHERE dd.dv_id = dv.dv_id), 0)
      FROM afdv a, payee p
     WHERE dv.dv_id = a.dv_id
    RETURNING dv.dv_id
), jev_upd AS (
    UPDATE fims.journal_entry_vouchers j SET book_id = COALESCE(j.book_id, a.billing_book)
      FROM afdv a WHERE j.dv_id = a.dv_id AND j.jev_type = 'SETUP'
    RETURNING j.jev_id
)
UPDATE fims.journal_entry_voucher_lines l
   SET account_code = CASE WHEN COALESCE(l.debit, 0) > 0 THEN a.billing_account ELSE COALESCE(p.sl_code, '2-01-01-010') END,
       description  = CASE WHEN COALESCE(l.debit, 0) > 0 THEN l.description ELSE COALESCE(p.vendor_name, 'NHA Corporate Fund') || ' — administration fee payable' END
  FROM fims.journal_entry_vouchers j, afdv a, payee p
 WHERE l.jev_id = j.jev_id AND j.dv_id = a.dv_id AND j.jev_type = 'SETUP'
   AND (COALESCE(l.debit, 0) > 0 OR COALESCE(l.credit, 0) > 0);
