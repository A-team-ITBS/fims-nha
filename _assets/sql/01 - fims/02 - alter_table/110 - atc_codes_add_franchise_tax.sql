-- ============================================================================
-- Adds the Franchise Tax withholding code the Index of Payment report's "2% FT"
-- column needs — BIR's withholding on income payments to electric, water, and
-- other franchise grantees (gas/light/power/water utilities), distinct from
-- the general services EWT (WB020) and government VAT withholding (WV020)
-- already seeded in "01 - table/17 - fims_atc_codes.sql". Applied on a utility
-- bill's DV the same way WI150/WV020 are applied on a contractor billing — see
-- fims.disbursement_voucher_atc_lines.
-- ============================================================================
INSERT INTO fims.atc_codes (atc_code, description, tax_rate) VALUES
    ('WC160', 'Income payments to franchise grantees of electric, water, and other utilities', 2.00)
ON CONFLICT (atc_code) DO UPDATE SET
    description = EXCLUDED.description,
    tax_rate = EXCLUDED.tax_rate;
