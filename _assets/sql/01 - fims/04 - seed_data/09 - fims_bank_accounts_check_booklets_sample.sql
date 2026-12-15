/* Disabled — this sample data was colliding with real bank accounts created
   on live/dev environments (e.g. "NHA Admin Fee Collection - Main" here vs a
   real "DBNHA Admin Fee Collection - Main" added later), causing Check
   Preparation's Bank Account dropdown to resolve to the wrong row and show no
   unused checks even though checks were registered against the real account.
-- ============================================================================
-- Bank Accounts + Check Booklets — sample data so the Check Disbursement
-- Voucher module's "Prepare Check" modal has real Bank Account and (once
-- selected) Check Number options (CheckProcessingService::getBankAccounts()
-- / getUnusedChecks()). Each booklet's start/end check numbers are
-- zero-padded digit strings (e.g. '0000001') — getUnusedChecks() generates
-- the full range and excludes any already used in fims.checks.
-- ============================================================================

INSERT INTO fims.bank_accounts (account_name, account_number, bank_name, office_type, department_type, is_active)
SELECT v.account_name, v.account_number, v.bank_name, v.office_type, v.department_type, true
FROM (VALUES
    ('NHA General Fund - Main',       '1461-1234-56', 'Land Bank of the Philippines', 'main',   'main'),
    ('NHA Regional Disbursing - R3',  '1461-7788-90', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Regional Disbursing - R4',  '1461-5566-10', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Regional Disbursing - R6',  '1461-9900-21', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Payroll Account - Main',    '1461-3344-55', 'Land Bank of the Philippines', 'main',   'main'),
    ('NHA Regional Disbursing - R1',  '1461-2211-33', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Regional Disbursing - R2',  '1461-4455-67', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Admin Fee Collection - Main', '0282-1100-22', 'Development Bank of the Philippines', 'main',   'main'),
    ('NHA Project Fund - Resettlement', '2040-3300-44', 'Philippine National Bank',            'branch', 'project'),
    ('NHA Regional Disbursing - R5',    '1461-6677-88', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Regional Disbursing - R7',    '1461-8899-00', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Regional Disbursing - R11',   '1461-1122-99', 'Land Bank of the Philippines', 'region', 'region'),
    ('NHA Revolving Fund - Housing Loans', '0011-4433-22', 'Metrobank',                       'main',  'main'),
    ('NHA Petty Cash Fund - Main',      '0099-5544-11', 'Bank of the Philippine Islands',  'main',  'other')
) AS v(account_name, account_number, bank_name, office_type, department_type)
WHERE NOT EXISTS (SELECT 1 FROM fims.bank_accounts ba WHERE ba.account_number = v.account_number);

INSERT INTO fims.check_booklets (bank_account_id, series, fiscal_year, department_type, start_check_no, end_check_no, date_received)
SELECT ba.bank_account_id, v.series, v.fiscal_year, v.department_type, v.start_check_no, v.end_check_no, v.date_received::date
FROM (VALUES
    ('1461-1234-56', 'A', 2026, 'main',   '0000001', '0000050', '2026-09-01'),
    ('1461-7788-90', 'B', 2026, 'region', '0001001', '0001030', '2026-09-15'),
    ('1461-5566-10', 'C', 2026, 'region', '0002001', '0002030', '2026-09-15'),
    ('1461-9900-21', 'D', 2026, 'region', '0003001', '0003030', '2026-09-15'),
    ('1461-3344-55', 'E', 2026, 'main',   '0004001', '0004050', '2026-09-01'),
    ('1461-2211-33', 'F', 2026, 'region', '0005001', '0005030', '2026-09-15'),
    ('1461-4455-67', 'G', 2026, 'region', '0006001', '0006030', '2026-09-15'),
    ('0282-1100-22', 'H', 2026, 'main',   '0007001', '0007040', '2026-09-01'),
    ('2040-3300-44', 'I', 2026, 'project','0008001', '0008020', '2026-09-20'),
    ('1461-6677-88', 'J', 2026, 'region', '0009001', '0009030', '2026-09-15'),
    ('1461-8899-00', 'K', 2026, 'region', '0010001', '0010030', '2026-09-15'),
    ('1461-1122-99', 'L', 2026, 'region', '0011001', '0011030', '2026-09-15'),
    ('0011-4433-22', 'M', 2026, 'main',   '0012001', '0012040', '2026-09-01'),
    ('0099-5544-11', 'N', 2026, 'other',  '0013001', '0013015', '2026-09-01')
) AS v(account_number, series, fiscal_year, department_type, start_check_no, end_check_no, date_received)
JOIN fims.bank_accounts ba ON ba.account_number = v.account_number
WHERE NOT EXISTS (
    SELECT 1 FROM fims.check_booklets cb
    WHERE cb.bank_account_id = ba.bank_account_id AND cb.series = v.series
);

-- ---------------------------------------------------------------------------
-- Opening balances — one fims.cash_position row per account so the Prepare
-- Check modal's cash availability check (CheckProcessingService::
-- getCashAvailability()) and Cross Access & Reversion's pool/account balance
-- lookups (CrossAccessService) have a real available_balance to read.
-- available_balance is a GENERATED column (closing_balance - restricted_
-- amount); bank_accounts.current_balance is synced to match right after, for
-- pages that read that column instead (e.g. Bank Reconciliation's starting
-- balance) — same pairing used by the commented-out sample in
-- "10 - fims_checks_dv_saro_programs_sample.sql".
-- ---------------------------------------------------------------------------
INSERT INTO fims.cash_position
    (bank_account_id, position_date, opening_balance, total_receipts, total_disbursements, closing_balance, restricted_amount, reconciled)
SELECT ba.bank_account_id, v.position_date::date, v.opening_balance, v.total_receipts, v.total_disbursements, v.closing_balance, v.restricted_amount, true
FROM (VALUES
    -- account_number,   position_date, opening_balance, total_receipts, total_disbursements, closing_balance, restricted_amount
    ('1461-1234-56',     '2026-11-30',  48500000.00,     3000000.00,     1500000.00,          50000000.00,     5000000.00),
    ('1461-7788-90',     '2026-11-30',  19300000.00,     1500000.00,     800000.00,           20000000.00,     2000000.00),
    ('1461-5566-10',     '2026-11-30',  14300000.00,     1200000.00,     500000.00,           15000000.00,     1000000.00),
    ('1461-9900-21',     '2026-11-30',  11800000.00,     900000.00,      400000.00,           12300000.00,     800000.00),
    ('1461-3344-55',     '2026-11-30',  7500000.00,      600000.00,      300000.00,           7800000.00,      500000.00),
    ('1461-2211-33',     '2026-11-30',  9800000.00,      700000.00,      300000.00,           10200000.00,     700000.00),
    ('1461-4455-67',     '2026-11-30',  16500000.00,     1100000.00,     600000.00,           17000000.00,     1200000.00),
    ('0282-1100-22',     '2026-11-30',  4200000.00,      350000.00,      150000.00,           4400000.00,      300000.00),
    ('2040-3300-44',     '2026-11-30',  22000000.00,     2000000.00,     1200000.00,          22800000.00,     1800000.00),
    ('1461-6677-88',     '2026-11-30',  13200000.00,     950000.00,      400000.00,           13750000.00,     900000.00),
    ('1461-8899-00',     '2026-11-30',  8900000.00,      600000.00,      250000.00,           9250000.00,      600000.00),
    ('1461-1122-99',     '2026-11-30',  15700000.00,     1300000.00,     700000.00,           16300000.00,     1100000.00),
    ('0011-4433-22',     '2026-11-30',  60000000.00,     5000000.00,     3200000.00,          61800000.00,     8000000.00),
    ('0099-5544-11',     '2026-11-30',  150000.00,       50000.00,       30000.00,            170000.00,       0.00)
) AS v(account_number, position_date, opening_balance, total_receipts, total_disbursements, closing_balance, restricted_amount)
JOIN fims.bank_accounts ba ON ba.account_number = v.account_number
WHERE NOT EXISTS (
    SELECT 1 FROM fims.cash_position cp WHERE cp.bank_account_id = ba.bank_account_id AND cp.position_date = v.position_date::date
);

UPDATE fims.bank_accounts ba
SET current_balance = cp.closing_balance
FROM fims.cash_position cp
WHERE cp.bank_account_id = ba.bank_account_id
  AND cp.position_date = '2026-11-30'
  AND ba.current_balance IS DISTINCT FROM cp.closing_balance;

-- ---------------------------------------------------------------------------
-- Main Depository / Region assignment + GL-SL mapping — Bank Account
-- Management fields (see "02 - alter_table/23, 74, 76"). Every "Main" office
-- account (office_type = 'main') is itself flagged as a Main Depository
-- (is_main_depository); every Regional/Branch account is tagged to its real
-- NHA Responsibility Center (fims.responsibility_code.rc_id) and points back
-- to "NHA General Fund - Main" as the Main Depository it sweeps excess cash
-- into (main_depository_account_id) — same self-referencing FK Cross Access
-- & Reversion's Cash Pooling feature reads. GL/SL: every bank account posts
-- to the same GL, chart_of_accounts account_id '11' ("1-01-02-010 Cash in
-- Bank-Local Currency, Bangko Sentral ng Pilipinas"); sl_code is this
-- schema's own per-account subsidiary ledger number, not a chart_of_accounts
-- id, so it's just a plain incrementing sequence (1, 2, 3, ...) across every
-- bank account in the table, in bank_account_id order.
-- ---------------------------------------------------------------------------
UPDATE fims.bank_accounts SET is_main_depository = TRUE WHERE office_type = 'main';

UPDATE fims.bank_accounts ba
SET rc_id = v.rc_id, main_depository_account_id = main.bank_account_id
FROM (VALUES
    -- account_number,   rc_id (Responsibility Center — NULL for the project fund, not region-tied)
    ('1461-7788-90',     'R03'),
    ('1461-5566-10',     'R04'),
    ('1461-9900-21',     'R06'),
    ('1461-2211-33',     'R01'),
    ('1461-4455-67',     'R02'),
    ('2040-3300-44',     NULL::VARCHAR(50)),
    ('1461-6677-88',     'R05'),
    ('1461-8899-00',     'R07'),
    ('1461-1122-99',     'R11')
) AS v(account_number, rc_id),
LATERAL (SELECT bank_account_id FROM fims.bank_accounts WHERE account_number = '1461-1234-56') main
WHERE ba.account_number = v.account_number;

UPDATE fims.bank_accounts
SET coa_account_id = '11', account_code = '1-01-02-010'
WHERE coa_account_id IS DISTINCT FROM '11' OR account_code IS DISTINCT FROM '1-01-02-010';

-- The Bank Account Management module's SL picker ("GET /accounting/sl/by-
-- account") lists chart_of_accounts children of the chosen GL — account_id
-- '11' had none, so the UI showed "No child accounts exist under this GL
-- account yet. Create one below." This adds one real, posting-allowed child
-- per bank account (its actual subsidiary ledger line, 1-01-02-010-0001
-- upward) so the picker has something to list, and points sl_code at that
-- child's account_id instead of a bare, COA-less sequence number.
INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
SELECT v.sl_account_id, v.sl_account_code, 'Cash in Bank-Local Currency, BSP - ' || ba.account_name, 'Asset', '11', true, 'Active'
FROM (VALUES
    -- account_number,   sl_account_id, sl_account_code
    ('1461-1234-56',     'BSP01', '1-01-02-010-0001'),
    ('1461-7788-90',     'BSP02', '1-01-02-010-0002'),
    ('1461-5566-10',     'BSP03', '1-01-02-010-0003'),
    ('1461-9900-21',     'BSP04', '1-01-02-010-0004'),
    ('1461-3344-55',     'BSP05', '1-01-02-010-0005'),
    ('1461-2211-33',     'BSP06', '1-01-02-010-0006'),
    ('1461-4455-67',     'BSP07', '1-01-02-010-0007'),
    ('0282-1100-22',     'BSP08', '1-01-02-010-0008'),
    ('2040-3300-44',     'BSP09', '1-01-02-010-0009'),
    ('1461-6677-88',     'BSP10', '1-01-02-010-0010'),
    ('1461-8899-00',     'BSP11', '1-01-02-010-0011'),
    ('1461-1122-99',     'BSP12', '1-01-02-010-0012'),
    ('0011-4433-22',     'BSP13', '1-01-02-010-0013'),
    ('0099-5544-11',     'BSP14', '1-01-02-010-0014')
) AS v(account_number, sl_account_id, sl_account_code)
JOIN fims.bank_accounts ba ON ba.account_number = v.account_number
WHERE NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts c WHERE c.account_id = v.sl_account_id);

UPDATE fims.bank_accounts ba
SET sl_code = v.sl_account_id
FROM (VALUES
    ('1461-1234-56', 'BSP01'), ('1461-7788-90', 'BSP02'), ('1461-5566-10', 'BSP03'),
    ('1461-9900-21', 'BSP04'), ('1461-3344-55', 'BSP05'), ('1461-2211-33', 'BSP06'),
    ('1461-4455-67', 'BSP07'), ('0282-1100-22', 'BSP08'), ('2040-3300-44', 'BSP09'),
    ('1461-6677-88', 'BSP10'), ('1461-8899-00', 'BSP11'), ('1461-1122-99', 'BSP12'),
    ('0011-4433-22', 'BSP13'), ('0099-5544-11', 'BSP14')
) AS v(account_number, sl_account_id)
WHERE ba.account_number = v.account_number
  AND ba.sl_code IS DISTINCT FROM v.sl_account_id;
*/
