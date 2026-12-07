-- The row statuses of fims.petty_cash_funds (status_for = 'petty_cash_fund') — same convention as
-- the admin fee billings ("04 - seed_data/40"): a stable status_code the code keys off, an editable
-- display name and a color.
--
-- Only ACTIVE and CLOSED are reachable today: PettyCashFundService::REVIEW_STEPS is empty, so an
-- established fund is created straight as Active (see the service's own docblock). DRAFT, FOR_APPROVAL
-- and RETURNED are seeded now so that turning the approval chain on later is a code change only — no
-- data migration, and no risk of a chain referring to a status that was never seeded.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'petty_cash_fund', v.code, v.name, v.color
FROM (VALUES ('DRAFT', 'Draft', '#6B7280'),
             ('FOR_APPROVAL', 'For Approval', '#D97706'),
             ('RETURNED', 'Returned', '#DC2626'),
             ('ACTIVE', 'Active', '#16A34A'),
             ('CLOSED', 'Closed', '#64748B')) AS v (code, name, color)
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'petty_cash_fund' AND s.status_code = v.code);
