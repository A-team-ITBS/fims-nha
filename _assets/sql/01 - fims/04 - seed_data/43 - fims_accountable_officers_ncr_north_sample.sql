-- ============================================================================
-- Accountable Officers — sample data for the GL Accountable Officer page
-- (AccountableOfficerService), all under NCR North Sector (fims.
-- responsibility_code rc_id = 'NNS' — "NCR North Sector- Regional Office").
-- Names/positions sourced from a BTr Confirmation Letter excerpt: 5 Revenue
-- Collecting Officers + 1 Special Disbursing Officer (SDO).
--
-- GL/SL: same two-step picker as fims.bank_accounts (coa_account_id = GL
-- parent-level account, sl_code = a posting-allowed chart_of_accounts child
-- under it) — see "02 - alter_table/72 - add_sl_to_accountable_officers.sql".
-- Collecting Officers are tagged to account_id '4' (1-01-01-010 "Cash-
-- Collecting Officers"); the SDO is tagged to account_id '671' (1-99-01-030
-- "Advances to Special Disbursing Officer"). Neither GL had any children yet
-- (same gap fixed for bank_accounts' BSP01-14 in "09 - fims_bank_accounts_
-- check_booklets_sample.sql"), so this adds one real child per officer
-- (CO01-CO05, SDO01) rather than leaving the SL picker empty.
-- ============================================================================

INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
SELECT v.sl_account_id, v.sl_account_code, v.sl_account_title, 'Asset', v.parent_id, true, 'Active'
FROM (VALUES
    -- sl_account_id, sl_account_code,       sl_account_title,                                                    parent_id
    ('CO01', '1-01-01-010-0001', 'Cash-Collecting Officers - Evangelista, Ricardo K',   '4'),
    ('CO02', '1-01-01-010-0002', 'Cash-Collecting Officers - Abad, Regina F',           '4'),
    ('CO03', '1-01-01-010-0003', 'Cash-Collecting Officers - Aquino, Riza T',           '4'),
    ('CO04', '1-01-01-010-0004', 'Cash-Collecting Officers - Fernandez, Edna S',        '4'),
    ('CO05', '1-01-01-010-0005', 'Cash-Collecting Officers - Roxas, Ernesto D',         '4'),
    ('SDO01', '1-99-01-030-0001', 'Advances to Special Disbursing Officer - Ortiz, Jaira May D', '671')
) AS v(sl_account_id, sl_account_code, sl_account_title, parent_id)
WHERE NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts c WHERE c.account_id = v.sl_account_id);

INSERT INTO fims.accountable_officers
    (first_name, middle_name, last_name, rc_id, position_title, officer_type, coa_account_id, sl_code, status)
SELECT v.first_name, v.middle_name, v.last_name, 'NNS', v.position_title, v.officer_type, v.coa_account_id, v.sl_code, 'ACTIVE'
FROM (VALUES
    -- first_name,  middle_name, last_name,    position_title,                      officer_type,          coa_account_id, sl_code
    ('Ricardo',      'K',        'Evangelista', 'Revenue Collecting Officer',        'COLLECTING_OFFICER', '4',   'CO01'),
    ('Regina',       'F',        'Abad',        'Revenue Collecting Officer',        'COLLECTING_OFFICER', '4',   'CO02'),
    ('Riza',         'T',        'Aquino',      'Revenue Collecting Officer',        'COLLECTING_OFFICER', '4',   'CO03'),
    ('Edna',         'S',        'Fernandez',   'Revenue Collecting Officer',        'COLLECTING_OFFICER', '4',   'CO04'),
    ('Ernesto',      'D',        'Roxas',       'Revenue Collecting Officer',        'COLLECTING_OFFICER', '4',   'CO05'),
    ('Jaira May',    'D',        'Ortiz',       'Special Disbursing Officer (SDO)',  'SDO',                 '671', 'SDO01')
) AS v(first_name, middle_name, last_name, position_title, officer_type, coa_account_id, sl_code)
WHERE NOT EXISTS (
    SELECT 1 FROM fims.accountable_officers ao
    WHERE ao.first_name = v.first_name AND ao.last_name = v.last_name AND ao.rc_id = 'NNS'
);

-- ---------------------------------------------------------------------------
-- Bond Listing — one APPLIED fims.bond_listings row per officer above
-- (Fidelity Bond Management; FidelityBondService), same shape
-- addOfficer() itself writes for a newly-added officer: just status =
-- 'APPLIED', no bond_no/risk_no/approved_bond_amount/dates yet — those are
-- only filled in once BTr's Confirmation Letter actually posts and moves the
-- listing to ACTIVE.
-- ---------------------------------------------------------------------------
INSERT INTO fims.bond_listings (officer_id, rc_id, status)
SELECT ao.accountable_officer_id, 'NNS', 'APPLIED'
FROM fims.accountable_officers ao
WHERE ao.rc_id = 'NNS'
  AND (ao.first_name, ao.last_name) IN (
      ('Ricardo', 'Evangelista'), ('Regina', 'Abad'), ('Riza', 'Aquino'),
      ('Edna', 'Fernandez'), ('Ernesto', 'Roxas'), ('Jaira May', 'Ortiz')
  )
  AND NOT EXISTS (
      SELECT 1 FROM fims.bond_listings bl WHERE bl.officer_id = ao.accountable_officer_id AND bl.status != 'CLOSED'
  );
