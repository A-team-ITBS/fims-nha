-- ============================================================================
-- BACKFILL: fims.saro_transaction — the charge of the APPROVED RFAs that already name a SARO
--
-- Run after "01 - table/59 - fims_saro_transaction.sql". An RFA made before that table existed, with a SARO picked on its form (budget_allocation.fund_tracking_id,
-- "68"), has no ledger row, so its SARO would show nothing charged. This posts ONE CHARGE row for each such RFA: amount = −(the RFA's amount), the total of the
-- requested_amount of every line of every project block (the same sum BudgetAllocationService::requestedTotalSql() reads).
--
-- An RFA charges its SARO only when it has had its LAST approval (status Approved) — picking a SARO on a Draft / under-review RFA deducts nothing — so only Approved RFAs are
-- posted here. ("86 - saro_transaction_charge_on_approval.sql" brings a ledger that was filled before that rule into line with it.)
--
-- Only live RFAs (allocation_type = 'RFA', not deleted) that name a live SARO are posted, only when the amount is not zero, and only an RFA that has NO ledger row yet —
-- so running it again, or after the API has started writing the ledger itself, adds nothing (an RFA whose SARO was taken off has its CHARGE + REVERSAL rows and is skipped).
--
-- Dated the RFA's own creation day, so the history reads in the order things happened. created_by is the RFA's creator.
-- ============================================================================

INSERT INTO fims.saro_transaction (fund_tracking_id, allocation_id, transaction_type, amount, remarks, created_by, created_at)
SELECT a.fund_tracking_id,
       a.allocation_id,
       'CHARGE',
       -t.total,
       'RFA approved (recorded when the SARO ledger was introduced)',
       a.user_id,
       COALESCE(a.created_at, CURRENT_TIMESTAMP)
  FROM fims.budget_allocation a
  JOIN fims.settings_status st ON st.id = a.status_id AND LOWER(TRIM(st.name)) = 'approved'
  JOIN fims.fund_tracking ft ON ft.id = a.fund_tracking_id AND ft.deleted_at IS NULL
  JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                                 AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) = 'SARO'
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
   AND NOT EXISTS (SELECT 1 FROM fims.saro_transaction x WHERE x.allocation_id = a.allocation_id);
