-- Adds the ACKNOWLEDGED status to fims.petty_cash_funds (status_for = 'petty_cash_fund'): a fund moves ACTIVE -> ACKNOWLEDGED
-- when its custodian confirms receiving the money (PettyCashFundService::acknowledge()); only an ACKNOWLEDGED fund can have
-- Petty Cash Vouchers recorded against it. Safe to re-run.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'petty_cash_fund', 'ACKNOWLEDGED', 'Acknowledged', '#2563EB'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'petty_cash_fund' AND s.status_code = 'ACKNOWLEDGED');

-- A fund acknowledged before this status existed (an 'ACKNOWLEDGED' row in fims.status_change_log, still ACTIVE): move it over.
UPDATE fims.petty_cash_funds pcf
SET status_id = (SELECT id FROM fims.settings_status WHERE status_for = 'petty_cash_fund' AND status_code = 'ACKNOWLEDGED')
WHERE pcf.status_id = (SELECT id FROM fims.settings_status WHERE status_for = 'petty_cash_fund' AND status_code = 'ACTIVE')
  AND EXISTS (SELECT 1 FROM fims.status_change_log l
              WHERE l.status_for = 'petty_cash_fund' AND l.record_id = pcf.petty_cash_fund_id::text AND l.status = 'ACKNOWLEDGED');
