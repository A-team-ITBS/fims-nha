-- ============================================================================
-- fims.v_far1_figures — the figures behind DBM FAR No. 1 and FAR No. 1-A
--
-- One row per (fiscal_yr, rc_id, program, project, account). The report groups it
-- by Program / Project (FAR 1) or by account (FAR 1-A) and adds the balance columns.
-- Filter on fiscal_yr (always) and rc_id (the RC scope) — a view takes no parameters.
--
--   appropriation    revised_amount of the Approved budget requests' lines (COB "Revised Amount"); rc_id = the request's RC
--   allotment        earmarks 'active' (reserved by a CBA / CFA) + 'converted' by an RFA / LAA (COB "CBA Requested"); rc_id = the allocation's requesting RC
--   obligation_q1-4  what approved RFAs / LAAs drew ('converted' earmarks), by the quarter they were Approved
--                    (status_change_log, else earmark released_at, else allocation updated/created; before the year -> Q1, after -> Q4)
--   disbursement_q1-4 the DV's gross, RELEASED by Treasury, shared over the RFAs / LAAs it pays in proportion to what each drew,
--                    by the quarter Treasury released it (only releases inside the fiscal year count)
--
-- Appropriation and earmark rows carry zeros in each other's columns (UNION ALL), so lines with no program / project
-- (COE) stay under NULL program_code / project_code.
-- ============================================================================
CREATE OR REPLACE VIEW fims.v_far1_figures AS
SELECT u.fiscal_yr, u.rc_id,
       u.program_code, pg.program_name, u.project_code, pj.project_name,
       coa.account_code, coa.account_title,
       SUM(u.appropriation) AS appropriation,
       SUM(u.allotment) AS allotment,
       SUM(u.obligation_q1) AS obligation_q1, SUM(u.obligation_q2) AS obligation_q2,
       SUM(u.obligation_q3) AS obligation_q3, SUM(u.obligation_q4) AS obligation_q4,
       SUM(u.disbursement_q1) AS disbursement_q1, SUM(u.disbursement_q2) AS disbursement_q2,
       SUM(u.disbursement_q3) AS disbursement_q3, SUM(u.disbursement_q4) AS disbursement_q4
FROM (
    -- Appropriation: every line of the year's Approved budget requests
    SELECT br.fiscal_yr, br.rc_id, brp.program_code, brj.project_code, li.account_id,
           COALESCE(li.revised_amount, 0) AS appropriation, 0::numeric AS allotment,
           0::numeric AS obligation_q1, 0::numeric AS obligation_q2, 0::numeric AS obligation_q3, 0::numeric AS obligation_q4,
           0::numeric AS disbursement_q1, 0::numeric AS disbursement_q2, 0::numeric AS disbursement_q3, 0::numeric AS disbursement_q4
    FROM fims.budget_line_items li
    JOIN fims.budget_req br               ON br.budget_reference_number = li.budget_reference_number
    JOIN fims.settings_status st          ON st.id = br.status_id AND st.name = 'Approved'
    LEFT JOIN fims.budget_req_project brj ON brj.budget_req_project_id = li.budget_req_project_id
    LEFT JOIN fims.budget_req_program brp ON brp.budget_req_program_id = brj.budget_req_program_id

    UNION ALL

    -- Allotment / obligation / disbursement: one row per earmark of a not-deleted CBA / CFA / RFA / LAA
    SELECT br.fiscal_yr, a.requesting_rc_id, brp.program_code, brj.project_code, li.account_id,
           0, e.amount,
           CASE WHEN x.drawn AND x.oq = 1 THEN e.amount ELSE 0 END, CASE WHEN x.drawn AND x.oq = 2 THEN e.amount ELSE 0 END,
           CASE WHEN x.drawn AND x.oq = 3 THEN e.amount ELSE 0 END, CASE WHEN x.drawn AND x.oq = 4 THEN e.amount ELSE 0 END,
           CASE WHEN x.paid AND x.dq = 1 THEN x.share ELSE 0 END, CASE WHEN x.paid AND x.dq = 2 THEN x.share ELSE 0 END,
           CASE WHEN x.paid AND x.dq = 3 THEN x.share ELSE 0 END, CASE WHEN x.paid AND x.dq = 4 THEN x.share ELSE 0 END
    FROM fims.budget_line_item_earmark e
    JOIN fims.budget_allocation a         ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL
    JOIN fims.budget_line_items li        ON li.budget_line_item_id = e.budget_line_item_id
    JOIN fims.budget_req br               ON br.budget_reference_number = li.budget_reference_number
    JOIN fims.settings_status bst         ON bst.id = br.status_id AND bst.name = 'Approved'
    LEFT JOIN fims.budget_req_project brj ON brj.budget_req_project_id = li.budget_req_project_id
    LEFT JOIN fims.budget_req_program brp ON brp.budget_req_program_id = brj.budget_req_program_id
    LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
    LEFT JOIN fims.settings_status ds     ON ds.id = dv.status_id
    LEFT JOIN LATERAL (
        SELECT MAX(l.changed_at) AS changed_at FROM fims.status_change_log l
        WHERE l.status_for = 'budget_allocation' AND l.record_id = a.allocation_id::text AND l.status = 'Approved'
    ) ok ON TRUE
    LEFT JOIN LATERAL (   -- everything the RFAs / LAAs of that voucher drew, to share its gross out
        SELECT SUM(e2.amount) AS total
        FROM fims.budget_line_item_earmark e2
        JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL
                                      AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
        WHERE e2.status = 'converted' AND a2.dv_id = a.dv_id
    ) dvt ON TRUE
    CROSS JOIN LATERAL (
        SELECT (e.status = 'converted' AND UPPER(a.allocation_type) IN ('RFA', 'LAA')) AS drawn,
               CASE WHEN EXTRACT(YEAR FROM COALESCE(ok.changed_at, e.released_at, a.updated_at, a.created_at)) < br.fiscal_yr THEN 1
                    WHEN EXTRACT(YEAR FROM COALESCE(ok.changed_at, e.released_at, a.updated_at, a.created_at)) > br.fiscal_yr THEN 4
                    ELSE CEIL(EXTRACT(MONTH FROM COALESCE(ok.changed_at, e.released_at, a.updated_at, a.created_at)) / 3.0)::int
               END AS oq,
               (UPPER(ds.name) = 'RELEASED' AND COALESCE(dvt.total, 0) > 0
                AND EXTRACT(YEAR FROM COALESCE(dv.treasury_released_at, dv.updated_at)) = br.fiscal_yr) AS paid,
               CEIL(EXTRACT(MONTH FROM COALESCE(dv.treasury_released_at, dv.updated_at)) / 3.0)::int AS dq,
               dv.gross_amount * e.amount / NULLIF(dvt.total, 0) AS share
    ) x
    WHERE e.status IN ('active', 'converted')
      AND (e.status = 'active' OR x.drawn)   -- a CBA row already drawn down holds nothing any more
) u
LEFT JOIN fims.program pg            ON pg.program_code = u.program_code
LEFT JOIN fims.project pj            ON pj.project_code = u.project_code
LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = u.account_id
GROUP BY u.fiscal_yr, u.rc_id, u.program_code, pg.program_name, u.project_code, pj.project_name, coa.account_code, coa.account_title;
