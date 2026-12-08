-- ============================================================================
-- fims.v_far3_obligations — the RFAs / LAAs behind DBM FAR No. 3 (Aging of Due and Demandable Obligations)
--
-- One row per approved, not-deleted RFA / LAA that has drawn from a CBA (its 'converted' earmarks, on lines of an
-- Approved budget request, any year). Raw facts only: the report applies its "as of" date in PHP (what was paid by then,
-- the due date, the age band), because a view cannot take that date. Filter on rc_id for the RC scope.
--
--   obligated_amount  what the RFA / LAA drew from its CBA
--   obligated_at      when it was Approved (status_change_log), else its earmarks' released_at, else allocation updated / created
--   dv_*              the DV it is paid through; dv_total = everything that DV's RFAs / LAAs drew, to share the DV's gross out
--   accepted_at       PO delivery accepted (inspection_acceptance_report.delivery_accepted_at); iar_opened_at = when its IAR was opened
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_far3_obligations AS
SELECT a.allocation_id, UPPER(a.allocation_type) AS allocation_type, a.allocation_number, a.request_referrence_no, a.po_number,
       a.requesting_rc_id AS rc_id, rc.rc_name, v.vendor_name,
       MIN(brp.program_code) AS program_code, STRING_AGG(DISTINCT brj.project_code, ', ') AS project_code,
       SUM(e.amount) AS obligated_amount,
       COALESCE(ok.changed_at, MAX(e.released_at), a.updated_at, a.created_at) AS obligated_at,
       dv.dv_no, UPPER(ds.name) AS dv_status, dv.gross_amount AS dv_gross,
       COALESCE(dv.treasury_released_at, dv.updated_at) AS dv_released_at, dvt.total AS dv_total,
       iar.accepted_at, iar.iar_opened_at
FROM fims.budget_line_item_earmark e
JOIN fims.budget_allocation a          ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL
                                      AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
JOIN fims.budget_line_items li         ON li.budget_line_item_id = e.budget_line_item_id
JOIN fims.budget_req br                ON br.budget_reference_number = li.budget_reference_number
JOIN fims.settings_status bst          ON bst.id = br.status_id AND bst.name = 'Approved'
LEFT JOIN fims.budget_req_project brj  ON brj.budget_req_project_id = li.budget_req_project_id
LEFT JOIN fims.budget_req_program brp  ON brp.budget_req_program_id = brj.budget_req_program_id
LEFT JOIN fims.vendors v               ON v.vendor_id = a.vendor_id
LEFT JOIN fims.responsibility_code rc  ON rc.rc_id = a.requesting_rc_id
LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
LEFT JOIN fims.settings_status ds      ON ds.id = dv.status_id
LEFT JOIN LATERAL (
    SELECT MAX(l.changed_at) AS changed_at FROM fims.status_change_log l
    WHERE l.status_for = 'budget_allocation' AND l.record_id = a.allocation_id::text AND l.status = 'Approved'
) ok ON TRUE
LEFT JOIN LATERAL (
    SELECT SUM(e2.amount) AS total
    FROM fims.budget_line_item_earmark e2
    JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL
                                  AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
    WHERE e2.status = 'converted' AND a2.dv_id = a.dv_id
) dvt ON TRUE
LEFT JOIN LATERAL (
    SELECT MIN(i.delivery_accepted_at) FILTER (WHERE i.delivery_accepted) AS accepted_at, MIN(i.created_at) AS iar_opened_at
    FROM fims.inspection_acceptance_report i
    WHERE a.po_number IS NOT NULL AND i.po_number = a.po_number
) iar ON TRUE
WHERE e.status = 'converted'
GROUP BY a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.po_number, a.requesting_rc_id, a.updated_at, a.created_at,
         v.vendor_name, rc.rc_name, ok.changed_at, dv.dv_no, ds.name, dv.gross_amount, dv.treasury_released_at, dv.updated_at,
         dvt.total, iar.accepted_at, iar.iar_opened_at;
