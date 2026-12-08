-- ============================================================================
-- fims.atc_codes: align with the official BIR forms
-- ----------------------------------------------------------------------------
-- Checked against, and corrected to, the official forms:
--   BIR Form 1600-PT (Jan 2018 ENCS)  Table 1 — Alphanumeric Tax Code (percentage tax withheld)
--   BIR Form 1600-VT (Jan 2018 ENCS)  Table 1 — Alphanumeric Tax Code (VAT withheld)
--   BIR Form 2307    (Jan 2018 ENCS)  list of ATC codes (codes only — it prints no rates)
-- It builds on "25 - atc_codes_full_bir_list.sql" and, like it, is an upsert: nothing is deleted
-- (WB010 / WB020 / WC840 stay), and it is safe to re-run.
--
-- 1. Government purchases — WI640 / WC640 (1 % goods) were missing. They are the codes a government
--    agency / GOCC withholds under for goods (WI157 / WC157, 2 % services, already there); the
--    2307 words both as "made by the government and government-owned and controlled corporations
--    (GOCCs)", so WI157 / WC157 get that wording. WC840 is not on the 2307 any more — use WC640.
-- 2. Other codes on the official 2307 that this table lacked, whose rate is the same as the twin
--    code already seeded: WI158, WI160 (top withholding agents), WI535, WI610, WI630, WI680.
-- 3. 1600-PT rates / codes: WB070 is 2 % (was 5), WB120 4 % (was 5), WB130 3 % (was 2.5);
--    WB303 is the "more than five years" 1 % and WB102 the dividends 0 % row (the two were swapped,
--    and WB102 was missing); WB084 (persons exempt from VAT, final, Sec. 116) was missing.
-- 4. 1600-VT: the final withholding VAT on non-residents (WV040 – WV070, 12 %) and the
--    waiver-of-input-tax-credit codes (WV012 / WV014 / WV022 / WV024, 12 %) were missing.
--
-- NOT touched, because the official 2307 prints no rates and this has not been confirmed against the
-- rate table (RR 2-98 as amended by RR 11-2018): the codes below are not added and the rates of the
-- existing ones are left as they are —
--   WC156 / WI156, WC632 / WI632, WC650 / WC651 / WI650 / WI651, WC660 – WC663 / WI660 – WI663,
--   WC710 / WI710, WC720 / WI720, WI152 / WI153, WI159.
--
-- tax_type follows "25": EWT, OPT (percentage tax — every WB… code is on the 1600-PT whatever its
-- tax_type, see RemittanceListService::formKey()), WG (withholding VAT — the 1600-VT).
-- ============================================================================

INSERT INTO fims.atc_codes (atc_code, description, tax_rate, tax_type) VALUES
    -- 1. government purchases (wording as printed on the 2307)
    ('WI640', 'Income payments made by the government and government-owned and controlled corporations (GOCCs) to local/resident suppliers of goods other than those covered by other rates of withholding tax - individual', 1.00, 'EWT'),
    ('WC640', 'Income payments made by the government and government-owned and controlled corporations (GOCCs) to local/resident suppliers of goods other than those covered by other rates of withholding tax - corporation', 1.00, 'EWT'),
    ('WI157', 'Income payments made by the government and government-owned and controlled corporations (GOCCs) to local/resident suppliers of services other than those covered by other rates of withholding tax - individual', 2.00, 'EWT'),
    ('WC157', 'Income payments made by the government and government-owned and controlled corporations (GOCCs) to local/resident suppliers of services other than those covered by other rates of withholding tax - corporation', 2.00, 'EWT'),

    -- 2. other official 2307 codes the table lacked (rate = the twin code's)
    ('WI158', 'Income payment by top withholding agents to local/resident supplier of goods other than those covered by other rates of withholding tax - individual', 1.00, 'EWT'),
    ('WI160', 'Income payment by top withholding agents to local/resident supplier of services other than those covered by other rates of withholding tax - individual', 2.00, 'EWT'),
    ('WI535', 'Payments made by pre-need companies to funeral parlors - individual', 1.00, 'EWT'),
    ('WI610', 'Income payments to suppliers of agricultural products in excess of cumulative amount of P300,000 within the same taxable year - individual', 1.00, 'EWT'),
    ('WI630', 'Income payments on purchases of minerals, mineral products and quarry resources (except purchases by Bangko Sentral ng Pilipinas) - individual', 5.00, 'EWT'),
    ('WI680', 'Income payments by political parties and candidates of local and national elections on purchases of goods and services related to campaign expenditures, and purchases intended as campaign contributions - individual', 5.00, 'EWT'),

    -- 3. BIR 1600-PT, Table 1
    ('WB070', 'Tax on Life Insurance Premiums', 2.00, 'OPT'),
    ('WB120', 'Business Tax on Agents of Foreign Insurance Companies - Insurance Age', 4.00, 'OPT'),
    ('WB130', 'Tax on International Carriers', 3.00, 'OPT'),
    ('WB303', 'Tax on Banks and Non-Bank Financial Intermediaries Performing Quasi-Banking Functions - interest/commissions/discounts - maturity period is more than five years - 1%', 1.00, 'OPT'),
    ('WB102', 'Tax on Banks and Non-Bank Financial Intermediaries Performing Quasi-Banking Functions - dividends and equity shares and net income of subsidiaries - 0%', 0.00, 'OPT'),
    ('WB084', 'Persons Exempt from VAT under Section 109BB (final) (Section 116 applies)', 3.00, 'OPT'),

    -- 4. BIR 1600-VT, Table 1
    ('WV040', 'Final Withholding VAT on Payments for lease or use of properties or property rights owned by non-residents (Government Withholding Agent)', 12.00, 'WG'),
    ('WV050', 'Final Withholding VAT on Payments for lease or use of properties or property rights owned by non-residents (Private Withholding Agent)', 12.00, 'WG'),
    ('WV060', 'Final Withholding VAT on Other Services rendered in the Philippines by non-residents (Government Withholding Agent)', 12.00, 'WG'),
    ('WV070', 'Final Withholding VAT on Other Services rendered in the Philippines by non-residents (Private Withholding Agent)', 12.00, 'WG'),
    ('WV012', 'VAT Withholding on Purchases of Goods (with waiver of privilege to claim input tax credit) (creditable)', 12.00, 'WG'),
    ('WV014', 'VAT Withholding on Purchases of Goods (with waiver of privilege to claim input tax credit) (final)', 12.00, 'WG'),
    ('WV022', 'VAT Withholding on Purchases of Services (with waiver of privilege to claim input tax credit) (creditable)', 12.00, 'WG'),
    ('WV024', 'VAT Withholding on Purchases of Services (with waiver of privilege to claim input tax credit) (final)', 12.00, 'WG')
ON CONFLICT (atc_code) DO UPDATE SET
    description = EXCLUDED.description,
    tax_rate    = EXCLUDED.tax_rate,
    tax_type    = EXCLUDED.tax_type;

-- New rows post to the same Due to BIR liability as every other ATC code ("04 - seed_data/41 - …_backfill_account_code.sql"
-- does this on a fresh install; on a database that has already run it the new rows would stay empty). The account is
-- checked first: chart_of_accounts is not seeded yet when the alter phase runs on a fresh install, and the FK would fail.
UPDATE fims.atc_codes
   SET account_code = '2-02-01-010'
 WHERE account_code IS NULL
   AND EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_code = '2-02-01-010');
