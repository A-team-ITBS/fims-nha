-- Test fixture for the Movement Request form's DV-coverage check (CA.checkDvCoverage() in
-- cross-access-and-reversion-page.php): every other sample DV is in the thousands while every
-- bank account's available balance is in the millions, so the "insufficient" branch can never be
-- exercised against them. This one DV (P500,000) is larger than NHA Petty Cash Fund - Main's
-- balance (bank_account_id 5, ~P170,000) specifically, so picking that account as To Account and
-- this DV as Linked DV should show the amber "not enough to cover" banner.
-- Idempotent: guarded by its own NOT EXISTS, safe to run any number of times.
DO $$
DECLARE
    v_next_no integer;
    v_dv_no   text;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (insufficient balance)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'ABC Construction Corp.',
                'TEST FIXTURE — DV coverage check (insufficient balance)', 500000.00, 500000.00, 30, 2);
    END IF;

    -- A second fixture, deliberately larger than EVERY bank account's balance (the biggest is
    -- NHA Revolving Fund - Housing Loans at ~P53.8M) — picking ANY To Account against this one
    -- should show the amber "not enough to cover" banner, not just Petty Cash specifically.
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (exceeds every account)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Mega Infra Builders Consortium',
                'TEST FIXTURE — DV coverage check (exceeds every account)', 150000000.00, 150000000.00, 30, 2);
    END IF;

    -- More above-P100M fixtures, varied amounts/claimants — same "exceeds every account" purpose,
    -- just more of them so a tester isn't stuck re-picking the same one DV every time.
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (large, 120M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Golden Horizon Development Corp.',
                'TEST FIXTURE — DV coverage check (large, 120M)', 120000000.00, 120000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (large, 250M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Metro Bridgeworks Consortium',
                'TEST FIXTURE — DV coverage check (large, 250M)', 250000000.00, 250000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (large, 500M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'National Rail Expansion Authority',
                'TEST FIXTURE — DV coverage check (large, 500M)', 500000000.00, 500000000.00, 30, 2);
    END IF;

    -- A few more at exactly P500,000 (half a million) — small enough that splitting across a
    -- couple of From Accounts (none of which individually covers it alone) is realistic to test,
    -- unlike the above-P100M fixtures where almost every account would need to chip in.
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (500K, b)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Sunrise Equipment Rentals Inc.',
                'TEST FIXTURE — DV coverage check (500K, b)', 500000.00, 500000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (500K, c)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Pacific Steelworks Trading',
                'TEST FIXTURE — DV coverage check (500K, c)', 500000.00, 500000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (500K, d)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Coastal Logistics Partners',
                'TEST FIXTURE — DV coverage check (500K, d)', 500000.00, 500000.00, 30, 2);
    END IF;

    -- A few at P1M-P2M — between the P500K and P100M+ fixtures, for a split that realistically
    -- needs two or three From Accounts rather than just one top-up or nearly every account.
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (1M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Northgate Industrial Supply Co.',
                'TEST FIXTURE — DV coverage check (1M)', 1000000.00, 1000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (1.5M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Summit Fleet Maintenance Services',
                'TEST FIXTURE — DV coverage check (1.5M)', 1500000.00, 1500000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (2M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Harborview Warehousing Corp.',
                'TEST FIXTURE — DV coverage check (2M)', 2000000.00, 2000000.00, 30, 2);
    END IF;

    -- Five at P15M-P20M — large enough that most single accounts (Petty Cash, Admin Fee
    -- Collection, Payroll) can't cover them alone, but still well under the P53.8M ceiling, so a
    -- split across two or three of the mid-sized accounts is realistic to test.
    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (15M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Redwood Heavy Equipment Leasing',
                'TEST FIXTURE — DV coverage check (15M)', 15000000.00, 15000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (16M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Cascade Rail Infrastructure Ltd.',
                'TEST FIXTURE — DV coverage check (16M)', 16000000.00, 16000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (17M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Ironclad Bridge Works Inc.',
                'TEST FIXTURE — DV coverage check (17M)', 17000000.00, 17000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (18M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Vanguard Port Facilities Corp.',
                'TEST FIXTURE — DV coverage check (18M)', 18000000.00, 18000000.00, 30, 2);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM fims.disbursement_vouchers WHERE particulars = 'TEST FIXTURE — DV coverage check (20M)') THEN
        SELECT COALESCE(MAX(substring(dv_no FROM 'DV-2025-(\d+)')::integer), 0) + 1 INTO v_next_no
          FROM fims.disbursement_vouchers WHERE dv_no LIKE 'DV-2025-%';
        v_dv_no := 'DV-2025-' || lpad(v_next_no::text, 5, '0');

        INSERT INTO fims.disbursement_vouchers (dv_no, dv_date, fiscal_yr, expense_class, fund_source, claimant_name,
                                                 particulars, gross_amount, net_amount, status_id, created_by)
        VALUES (v_dv_no, CURRENT_DATE, 2025, 'CO', 'General Fund', 'Evergreen Transit Systems Authority',
                'TEST FIXTURE — DV coverage check (20M)', 20000000.00, 20000000.00, 30, 2);
    END IF;
END $$;
