-- ============================================================================
-- fims.saro_transaction — an RFA charges its SARO at its LAST APPROVAL, not when the SARO is picked
--
-- The first version of the SARO ledger ("01 - table/59", "83 - saro_transaction_backfill") took an RFA's amount off its SARO as soon as the SARO was picked on the RFA form,
-- whatever the RFA's status. The rule is now: only an RFA that has had its final approval (budget_allocation status Approved) charges its SARO — see
-- BudgetAllocationService::syncSaroLedger(), which the final approval calls. This brings a ledger that was filled under the old rule into line with the new one, by APPENDING
-- the difference (the ledger is append-only — nothing is updated or deleted, so the history stays):
--
--   an RFA that is NOT approved (Draft, For Review …, Returned) but has a net charge  ->  a REVERSAL giving it back
--   an Approved RFA whose SARO has no (or a different) charge                         ->  a CHARGE / ADJUSTMENT to −(the RFA's amount)
--
-- "What the ledger should hold" is worked out exactly as the API does: per RFA, −(the total of the requested_amount of every line of every project block) against the SARO on the
-- RFA, when the RFA is live (not deleted), allocation_type = 'RFA', names a SARO and is Approved; nothing otherwise. An RFA already in line adds nothing, so this is safe to run
-- any number of times, and on a database that never had the old rule (nothing to reverse; the Approved RFAs are already posted by "83").
--
-- Run after "01 - table/59" and "02 - alter_table/68". Reversals are dated now (they happen now); a charge for an RFA that was approved before it had any ledger row is dated the
-- RFA's last update — the nearest the data has to its approval.
-- ============================================================================

WITH want AS (
    -- what each approved, live RFA should charge its SARO: fund_tracking_id -> −total
    SELECT a.allocation_id,
           a.fund_tracking_id,
           -ROUND(t.total, 2) AS amount,
           a.user_id,
           COALESCE(a.updated_at, a.created_at, CURRENT_TIMESTAMP) AS approved_at
      FROM fims.budget_allocation a
      JOIN fims.settings_status st ON st.id = a.status_id AND LOWER(TRIM(st.name)) = 'approved'
      CROSS JOIN LATERAL (
            SELECT COALESCE(SUM(CASE
                                  WHEN jsonb_typeof(ln.value->'requested_amount') = 'number' THEN (ln.value->>'requested_amount')::numeric
                                  WHEN jsonb_typeof(ln.value->'requested_amount') = 'string'
                                       AND REPLACE(ln.value->>'requested_amount', ',', '') ~ '^-?[0-9]+([.][0-9]+)?$'
                                    THEN REPLACE(ln.value->>'requested_amount', ',', '')::numeric
                                  ELSE 0
                                END), 0) AS total
              FROM fims.budget_allocation_project bap
              CROSS JOIN LATERAL jsonb_array_elements(CASE jsonb_typeof(bap.line_transaction)
                                                        WHEN 'array'  THEN bap.line_transaction
                                                        WHEN 'object' THEN jsonb_build_array(bap.line_transaction)
                                                        ELSE '[]'::jsonb
                                                      END) AS ln(value)
             WHERE bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
               AND jsonb_typeof(ln.value) = 'object'
      ) t
     WHERE a.deleted_at IS NULL
       AND a.fund_tracking_id IS NOT NULL
       AND UPPER(TRIM(COALESCE(a.allocation_type, ''))) = 'RFA'
       AND ROUND(t.total, 2) <> 0
), have AS (
    -- what the ledger holds now, per RFA and SARO
    SELECT allocation_id, fund_tracking_id, ROUND(SUM(amount), 2) AS net
      FROM fims.saro_transaction
     WHERE allocation_id IS NOT NULL
     GROUP BY allocation_id, fund_tracking_id
), delta AS (
    SELECT COALESCE(w.allocation_id, h.allocation_id)     AS allocation_id,
           COALESCE(w.fund_tracking_id, h.fund_tracking_id) AS fund_tracking_id,
           w.amount                                       AS want_amount,
           h.net                                          AS have_net,
           ROUND(COALESCE(w.amount, 0) - COALESCE(h.net, 0), 2) AS diff,
           w.user_id,
           w.approved_at
      FROM want w
      FULL OUTER JOIN have h ON h.allocation_id = w.allocation_id AND h.fund_tracking_id = w.fund_tracking_id
)
INSERT INTO fims.saro_transaction (fund_tracking_id, allocation_id, transaction_type, amount, remarks, created_by, created_at)
SELECT d.fund_tracking_id,
       d.allocation_id,
       CASE
         WHEN d.want_amount IS NULL                          THEN 'REVERSAL'
         WHEN d.have_net IS NULL OR ABS(d.have_net) < 0.005  THEN 'CHARGE'
         ELSE 'ADJUSTMENT'
       END,
       d.diff,
       CASE
         WHEN d.want_amount IS NULL                          THEN 'RFA is not approved — it charges its SARO only at its last approval'
         WHEN d.have_net IS NULL OR ABS(d.have_net) < 0.005  THEN 'RFA approved (final approval)'
         ELSE 'Approved RFA amount changed'
       END,
       d.user_id,
       CASE WHEN d.want_amount IS NULL THEN CURRENT_TIMESTAMP ELSE COALESCE(d.approved_at, CURRENT_TIMESTAMP) END
  FROM delta d
 WHERE ABS(d.diff) >= 0.005;
