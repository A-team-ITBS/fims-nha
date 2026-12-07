-- status_for = 'fund_tracking' (fims.fund_tracking.status_id — the SARO Registry's draft / approval flow, FundTrackingAllocationService):
--   DRAFT         saved from the SARO form's "Save as Draft" — still being filled in; editable.
--   FOR_APPROVAL  "Submit for Approval" — locked (not editable) until the approver acts on it.
--   APPROVED      the approver approved it.
--   RETURNED      the approver sent it back (remarks required); editable again, then submitted again.
-- A SARO saved before this flow existed (status_id NULL) is not in the flow: it is shown as Approved and never goes back to Draft.
-- Nothing else is held back by the status: a Draft / For Approval SARO is still offered when an NCA, a JEV or an RFA picks a SARO.
-- WHO approves: fims.settings_status.next_actors of the FOR_APPROVAL row — {"users": [ids], "userLevel": "<user level name>", "department": "<optional>"}
-- (the same convention as bank_reconciliation, see BankReconciliationService::userMatchesActors). It is left empty here, so until it is set in
-- Settings only a superadmin can approve or return a SARO. A superadmin always can.
-- Idempotent: WHERE NOT EXISTS (settings_status has no unique key on (name, status_for)).
INSERT INTO fims.settings_status (name, status_for, color)
SELECT 'DRAFT', 'fund_tracking', '#6B7280'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'DRAFT' AND status_for = 'fund_tracking');

INSERT INTO fims.settings_status (name, status_for, color)
SELECT 'FOR_APPROVAL', 'fund_tracking', '#D97706'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'FOR_APPROVAL' AND status_for = 'fund_tracking');

INSERT INTO fims.settings_status (name, status_for, color)
SELECT 'APPROVED', 'fund_tracking', '#16A34A'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'APPROVED' AND status_for = 'fund_tracking');

INSERT INTO fims.settings_status (name, status_for, color)
SELECT 'RETURNED', 'fund_tracking', '#DC2626'
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status WHERE name = 'RETURNED' AND status_for = 'fund_tracking');
