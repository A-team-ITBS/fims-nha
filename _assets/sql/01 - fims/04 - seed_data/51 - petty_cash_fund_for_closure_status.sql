-- Adds the FOR_CLOSURE status to fims.petty_cash_funds (status_for = 'petty_cash_fund'): a fund moves there when a closure request
-- is filed (PettyCashFundService::requestClosure()) and goes to CLOSED once the request is approved, or back to where it was if
-- rejected. While FOR_CLOSURE no new Petty Cash Voucher can be recorded. Safe to re-run.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'petty_cash_fund', 'FOR_CLOSURE', 'For Closure', '#EA580C'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'petty_cash_fund' AND s.status_code = 'FOR_CLOSURE');
