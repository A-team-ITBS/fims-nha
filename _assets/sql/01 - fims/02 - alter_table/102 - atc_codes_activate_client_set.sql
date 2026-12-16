-- ============================================================================
-- fims.atc_codes: keep ONLY the client-supplied ATC set active
-- ----------------------------------------------------------------------------
-- The client supplied the exact ATC codes they want selectable on the voucher
-- (see "DisbursementVoucherService": the DV form's ATC dropdown and its save
-- validation both gate on is_active = TRUE). This file switches is_active to the
-- client's list and deactivates every other code — nothing is deleted, so the
-- deactivated rows stay available for history (existing disbursement_voucher_atc_lines
-- keep their FK) and can be re-activated later. Safe to re-run.
--
-- The active set, as printed on the client's BIR-form reference sheets:
--   1600-VT  (Withholding VAT)          WV010 WV020 WV040 WV050 WV060 WV070
--                                       WV012 WV014 WV022 WV024
--   1600-PT  (Withholding Percentage)   WB030 WB040 WB050 WB070
--   0619-E / 1601-EQ (Expanded WT)      WI640 WC640  WI157 WC157  WI120 WC120
--                                       WI100 WC100  WI010 WI011  WC010 WC011
--   1601-C   (WT on Compensation)       WW010   (inserted below — see note)
-- ============================================================================

-- 1601-C compensation code WW010 is not part of the voucher-withholding list
-- "25 - atc_codes_full_bir_list.sql" seeded (compensation tax flows through
-- Payroll, not the DV). It is on the client's sheet, so it is inserted here and
-- kept active. Its rate is the BIR graduated table (no single %), so tax_rate is
-- left NULL; tax_type 'WW' keeps it out of the EWT/OPT/WG remittance buckets.
INSERT INTO fims.atc_codes (atc_code, description, tax_rate, tax_type, is_active) VALUES
    ('WW010', 'Withholding Tax on Compensation (graduated tax table)', NULL, 'WW', TRUE)
ON CONFLICT (atc_code) DO UPDATE SET
    description = EXCLUDED.description,
    tax_type    = EXCLUDED.tax_type;

-- Deactivate everything, then re-activate only the client's set.
UPDATE fims.atc_codes SET is_active = FALSE;

UPDATE fims.atc_codes
   SET is_active = TRUE
 WHERE atc_code IN (
        -- 1600-VT
        'WV010','WV020','WV040','WV050','WV060','WV070','WV012','WV014','WV022','WV024',
        -- 1600-PT
        'WB030','WB040','WB050','WB070',
        -- 0619-E / 1601-EQ
        'WI640','WC640','WI157','WC157','WI120','WC120','WI100','WC100','WI010','WI011','WC010','WC011',
        -- 1601-C
        'WW010'
       );
