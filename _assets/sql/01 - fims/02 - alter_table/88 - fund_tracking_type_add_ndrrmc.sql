-- ============================================================================
-- ALTER: fims.fund_tracking_type — add the NDRRMC tracking type
--
-- The NDRRMC Registry (ndrrmc-registry-page.php) is the SARO Registry's form and register held to one more tracking type, NDRRMC: an NDRRMC fund record has
-- the same input fields as a SARO (nature of fund, program / sub-program / project, fiscal year, date, ID, amount, description, bank account, documents) and is
-- saved in the same table, fims.fund_tracking, with tracking_type_id pointing at this row. It has no parent and no NCAs of its own.
--
-- What reads it:
--   * the NDRRMC Registry — GET /fund_tracking/list?type=NDRRMC (the API resolves a code through fims.fund_tracking_type), and its entry form (it offers the
--     NDRRMC type only, found through GET /fund-tracking-type/all);
--   * GET /fund_tracking/fund_sourcing_determination — `ndrrmc_funds` (the registry's summary cards).
-- Nothing else changes: the SARO / NCA / Trust Fund / Supplemental pages and totals ask for their own types and never see an NDRRMC record.
--
-- Idempotent: guarded the same way as the seed in "01 - table/26 - fims_fund_tracking_type.sql" (fund_tracking_code has no unique constraint), so it is safe to
-- run any number of times, on any environment. An NDRRMC row that was soft-deleted is brought back instead of a second one being added.
-- Run this BEFORE using the NDRRMC Registry: without the row its entry form has no tracking type to save under (the page says so).
-- ============================================================================

-- a soft-deleted NDRRMC type (if one was ever added and removed) is simply restored …
UPDATE fims.fund_tracking_type
   SET deleted_at = NULL, updated_at = CURRENT_TIMESTAMP
 WHERE UPPER(BTRIM(fund_tracking_code)) = 'NDRRMC'
   AND deleted_at IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM fims.fund_tracking_type t
                    WHERE UPPER(BTRIM(t.fund_tracking_code)) = 'NDRRMC' AND t.deleted_at IS NULL);

-- … otherwise it is added once
INSERT INTO fims.fund_tracking_type (fund_tracking_code, fund_tracking_name)
SELECT 'NDRRMC', 'National Disaster Risk Reduction and Management Council'
WHERE NOT EXISTS (SELECT 1 FROM fims.fund_tracking_type t WHERE UPPER(BTRIM(t.fund_tracking_code)) = 'NDRRMC');
