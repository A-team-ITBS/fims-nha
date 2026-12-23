-- The row statuses of fims.cash_advances (status_for = 'cash_advance') — same convention as
-- "04 - seed_data/44" (petty cash funds): a stable status_code the code keys off, an editable display name and a color.
--   DRAFT -> FOR_APPROVAL -> APPROVED (authority is live; releases may be requested against it) | RETURNED (back to the
--   preparer, edit and submit again). CLOSED is for an authority that has been ended.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'cash_advance', v.code, v.name, v.color
FROM (VALUES ('DRAFT', 'Draft', '#6B7280'),
             ('FOR_APPROVAL', 'For Approval', '#D97706'),
             ('RETURNED', 'Returned', '#DC2626'),
             ('APPROVED', 'Approved', '#16A34A'),
             ('CLOSED', 'Closed', '#64748B')) AS v (code, name, color)
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'cash_advance' AND s.status_code = v.code);
