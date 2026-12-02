-- The row statuses of fims.admin_fee_billings (status_for = 'admin_fee_billings') — same convention
-- as the FTLA ("02 - sample_data/12"): a stable status_code, an editable display name and color.
-- Moved here from "01 - table/57 - fims_admin_fee.sql": status_code is a column added by
-- "03 - alter_table"'s settings_status alter, which always runs AFTER "01 - table" — seeding these
-- rows there failed on a fresh install (status_code didn't exist yet).
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'admin_fee_billings', v.code, v.name, v.color
FROM (VALUES ('DRAFT', 'Draft', '#6B7280'),
             ('FOR_FMD', 'For FMD Approval', '#D97706'),
             ('APPROVED', 'Approved', '#16A34A'),
             ('DISAPPROVED', 'Disapproved', '#DC2626')) AS v (code, name, color)
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'admin_fee_billings' AND s.status_code = v.code);
