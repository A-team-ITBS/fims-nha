-- ============================================================================
-- One-off maintenance script: migrates 10 asset accounts (no real vendor/officer
-- registry applicable) from 'manual' typed rows to live GL computation. Each row
-- becomes its own plain chart_of_accounts sub-ledger (no fims.vendors/
-- accountable_officers insert needed) with a SETUP JEV debiting its balance
-- (assets), crediting 3-01-01-010 (Accumulated Surplus) as a stand-in counter-leg
-- (a restatement, not a real transaction) -- same convention as every other
-- migration this session. Sections/aging/monthly detail on the source rows is
-- FLATTENED to one name + one amount per row (per explicit user approval);
-- original detail stays in the soft-deleted fims.financial_schedule_entries rows.
-- ============================================================================

DO $$
DECLARE
    v_counter_account CONSTANT varchar := '3-01-01-010';
    v_book            int := 1;
    v_jev             int;
    v_jl              int;
BEGIN
    -- ---- 1-03-04-050 Due from Other Funds ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010001', '1-03-04-050-2001', 'Due from Other Funds - Collections of NHA Projects deposited in CISFA bank account', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0001', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Collections of NHA Projects deposited in CISFA bank account', ABS(31314658.75), ABS(31314658.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2001', GREATEST(31314658.75,0), GREATEST(-(31314658.75),0), 'Due from Other Funds balance - Collections of NHA Projects deposited in CISFA bank account') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2001', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(31314658.75,0), GREATEST(-(31314658.75),0), 'Due from Other Funds balance - Collections of NHA Projects deposited in CISFA bank account', v_book, 'ACCOUNTING', 'JEV-10304050-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(31314658.75),0), GREATEST(31314658.75,0), 'Due from Other Funds balance - Collections of NHA Projects deposited in CISFA bank account') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(31314658.75),0), GREATEST(31314658.75,0), 'Due from Other Funds balance - Collections of NHA Projects deposited in CISFA bank account', v_book, 'ACCOUNTING', 'JEV-10304050-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010002', '1-03-04-050-2002', 'Due from Other Funds - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0002', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)', ABS(95518111.09), ABS(95518111.09), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2002', GREATEST(95518111.09,0), GREATEST(-(95518111.09),0), 'Due from Other Funds balance - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2002', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(95518111.09,0), GREATEST(-(95518111.09),0), 'Due from Other Funds balance - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)', v_book, 'ACCOUNTING', 'JEV-10304050-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(95518111.09),0), GREATEST(95518111.09,0), 'Due from Other Funds balance - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(95518111.09),0), GREATEST(95518111.09,0), 'Due from Other Funds balance - Implementation of Local Housing Program (Construction cost, survey works and other MOOEs)', v_book, 'ACCOUNTING', 'JEV-10304050-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010003', '1-03-04-050-2003', 'Due from Other Funds - Contract of Service Personnel', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0003', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Contract of Service Personnel', ABS(147030.44), ABS(147030.44), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0003')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2003', GREATEST(147030.44,0), GREATEST(-(147030.44),0), 'Due from Other Funds balance - Contract of Service Personnel') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2003', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(147030.44,0), GREATEST(-(147030.44),0), 'Due from Other Funds balance - Contract of Service Personnel', v_book, 'ACCOUNTING', 'JEV-10304050-0003', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(147030.44),0), GREATEST(147030.44,0), 'Due from Other Funds balance - Contract of Service Personnel') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(147030.44),0), GREATEST(147030.44,0), 'Due from Other Funds balance - Contract of Service Personnel', v_book, 'ACCOUNTING', 'JEV-10304050-0003', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010004', '1-03-04-050-2004', 'Due from Other Funds - Security Services', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0004', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Security Services', ABS(219719.84), ABS(219719.84), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2004', GREATEST(219719.84,0), GREATEST(-(219719.84),0), 'Due from Other Funds balance - Security Services') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2004', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(219719.84,0), GREATEST(-(219719.84),0), 'Due from Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-10304050-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(219719.84),0), GREATEST(219719.84,0), 'Due from Other Funds balance - Security Services') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(219719.84),0), GREATEST(219719.84,0), 'Due from Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-10304050-0004', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010005', '1-03-04-050-2005', 'Due from Other Funds - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0005', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', ABS(3189.89), ABS(3189.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0005')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2005', GREATEST(3189.89,0), GREATEST(-(3189.89),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2005', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3189.89,0), GREATEST(-(3189.89),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0005', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3189.89),0), GREATEST(3189.89,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3189.89),0), GREATEST(3189.89,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0005', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010006', '1-03-04-050-2006', 'Due from Other Funds - Administration Fee', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0006', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Administration Fee', ABS(936198.98), ABS(936198.98), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0006')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2006', GREATEST(936198.98,0), GREATEST(-(936198.98),0), 'Due from Other Funds balance - Administration Fee') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2006', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(936198.98,0), GREATEST(-(936198.98),0), 'Due from Other Funds balance - Administration Fee', v_book, 'ACCOUNTING', 'JEV-10304050-0006', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(936198.98),0), GREATEST(936198.98,0), 'Due from Other Funds balance - Administration Fee') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(936198.98),0), GREATEST(936198.98,0), 'Due from Other Funds balance - Administration Fee', v_book, 'ACCOUNTING', 'JEV-10304050-0006', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010007') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010007', '1-03-04-050-2007', 'Due from Other Funds - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0007', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office', ABS(40000.0), ABS(40000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0007')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2007', GREATEST(40000.0,0), GREATEST(-(40000.0),0), 'Due from Other Funds balance - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2007', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(40000.0,0), GREATEST(-(40000.0),0), 'Due from Other Funds balance - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office', v_book, 'ACCOUNTING', 'JEV-10304050-0007', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(40000.0),0), GREATEST(40000.0,0), 'Due from Other Funds balance - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(40000.0),0), GREATEST(40000.0,0), 'Due from Other Funds balance - Opening a Non-Drawing Accounts expenses of NHA Region IV Cavite, Rizal and Laguna District Office', v_book, 'ACCOUNTING', 'JEV-10304050-0007', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010008') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010008', '1-03-04-050-2008', 'Due from Other Funds - Payment of cash dividend equivalent to 75% of net income for the year 2024', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0008', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', ABS(25755202.48), ABS(25755202.48), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0008')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2008', GREATEST(25755202.48,0), GREATEST(-(25755202.48),0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2008', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(25755202.48,0), GREATEST(-(25755202.48),0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', v_book, 'ACCOUNTING', 'JEV-10304050-0008', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(25755202.48),0), GREATEST(25755202.48,0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(25755202.48),0), GREATEST(25755202.48,0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', v_book, 'ACCOUNTING', 'JEV-10304050-0008', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010009') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010009', '1-03-04-050-2009', 'Due from Other Funds - Ines Gonzales (MOOE PPMO)', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0009', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Ines Gonzales (MOOE PPMO)', ABS(512000.0), ABS(512000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0009')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2009', GREATEST(512000.0,0), GREATEST(-(512000.0),0), 'Due from Other Funds balance - Ines Gonzales (MOOE PPMO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2009', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(512000.0,0), GREATEST(-(512000.0),0), 'Due from Other Funds balance - Ines Gonzales (MOOE PPMO)', v_book, 'ACCOUNTING', 'JEV-10304050-0009', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(512000.0),0), GREATEST(512000.0,0), 'Due from Other Funds balance - Ines Gonzales (MOOE PPMO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(512000.0),0), GREATEST(512000.0,0), 'Due from Other Funds balance - Ines Gonzales (MOOE PPMO)', v_book, 'ACCOUNTING', 'JEV-10304050-0009', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010010') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010010', '1-03-04-050-2010', 'Due from Other Funds - Ines Gonzales', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0010', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Ines Gonzales', ABS(19753.75), ABS(19753.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0010')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2010', GREATEST(19753.75,0), GREATEST(-(19753.75),0), 'Due from Other Funds balance - Ines Gonzales') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2010', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(19753.75,0), GREATEST(-(19753.75),0), 'Due from Other Funds balance - Ines Gonzales', v_book, 'ACCOUNTING', 'JEV-10304050-0010', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(19753.75),0), GREATEST(19753.75,0), 'Due from Other Funds balance - Ines Gonzales') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(19753.75),0), GREATEST(19753.75,0), 'Due from Other Funds balance - Ines Gonzales', v_book, 'ACCOUNTING', 'JEV-10304050-0010', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010011') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010011', '1-03-04-050-2011', 'Due from Other Funds - Dimaculangan Land Surveying Services', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0011', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Dimaculangan Land Surveying Services', ABS(515384.0), ABS(515384.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0011')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2011', GREATEST(515384.0,0), GREATEST(-(515384.0),0), 'Due from Other Funds balance - Dimaculangan Land Surveying Services') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2011', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(515384.0,0), GREATEST(-(515384.0),0), 'Due from Other Funds balance - Dimaculangan Land Surveying Services', v_book, 'ACCOUNTING', 'JEV-10304050-0011', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(515384.0),0), GREATEST(515384.0,0), 'Due from Other Funds balance - Dimaculangan Land Surveying Services') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(515384.0),0), GREATEST(515384.0,0), 'Due from Other Funds balance - Dimaculangan Land Surveying Services', v_book, 'ACCOUNTING', 'JEV-10304050-0011', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010012') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010012', '1-03-04-050-2012', 'Due from Other Funds - Romuel Alimboyao (Pampanga)', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0012', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Romuel Alimboyao (Pampanga)', ABS(421296.21), ABS(421296.21), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0012')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2012', GREATEST(421296.21,0), GREATEST(-(421296.21),0), 'Due from Other Funds balance - Romuel Alimboyao (Pampanga)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2012', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(421296.21,0), GREATEST(-(421296.21),0), 'Due from Other Funds balance - Romuel Alimboyao (Pampanga)', v_book, 'ACCOUNTING', 'JEV-10304050-0012', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(421296.21),0), GREATEST(421296.21,0), 'Due from Other Funds balance - Romuel Alimboyao (Pampanga)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(421296.21),0), GREATEST(421296.21,0), 'Due from Other Funds balance - Romuel Alimboyao (Pampanga)', v_book, 'ACCOUNTING', 'JEV-10304050-0012', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010013') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010013', '1-03-04-050-2013', 'Due from Other Funds - Trusteeship Fee', 'Asset', '160', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010014') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010014', '1-03-04-050-2014', 'Due from Other Funds - Office Equipment - Depreciation', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0014', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Office Equipment - Depreciation', ABS(204400.0), ABS(204400.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0014')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2014', GREATEST(204400.0,0), GREATEST(-(204400.0),0), 'Due from Other Funds balance - Office Equipment - Depreciation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2014', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(204400.0,0), GREATEST(-(204400.0),0), 'Due from Other Funds balance - Office Equipment - Depreciation', v_book, 'ACCOUNTING', 'JEV-10304050-0014', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(204400.0),0), GREATEST(204400.0,0), 'Due from Other Funds balance - Office Equipment - Depreciation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(204400.0),0), GREATEST(204400.0,0), 'Due from Other Funds balance - Office Equipment - Depreciation', v_book, 'ACCOUNTING', 'JEV-10304050-0014', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010015') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010015', '1-03-04-050-2015', 'Due from Other Funds - EH Wages', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0015', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - EH Wages', ABS(389792.16), ABS(389792.16), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0015')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2015', GREATEST(389792.16,0), GREATEST(-(389792.16),0), 'Due from Other Funds balance - EH Wages') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2015', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(389792.16,0), GREATEST(-(389792.16),0), 'Due from Other Funds balance - EH Wages', v_book, 'ACCOUNTING', 'JEV-10304050-0015', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(389792.16),0), GREATEST(389792.16,0), 'Due from Other Funds balance - EH Wages') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(389792.16),0), GREATEST(389792.16,0), 'Due from Other Funds balance - EH Wages', v_book, 'ACCOUNTING', 'JEV-10304050-0015', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010016') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010016', '1-03-04-050-2016', 'Due from Other Funds - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0016', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', ABS(22901.79), ABS(22901.79), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0016')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2016', GREATEST(22901.79,0), GREATEST(-(22901.79),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2016', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(22901.79,0), GREATEST(-(22901.79),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0016', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(22901.79),0), GREATEST(22901.79,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(22901.79),0), GREATEST(22901.79,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0016', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010017') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010017', '1-03-04-050-2017', 'Due from Other Funds - R. Alimboyao', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0017', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - R. Alimboyao', ABS(113383.06), ABS(113383.06), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0017')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2017', GREATEST(113383.06,0), GREATEST(-(113383.06),0), 'Due from Other Funds balance - R. Alimboyao') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2017', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(113383.06,0), GREATEST(-(113383.06),0), 'Due from Other Funds balance - R. Alimboyao', v_book, 'ACCOUNTING', 'JEV-10304050-0017', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(113383.06),0), GREATEST(113383.06,0), 'Due from Other Funds balance - R. Alimboyao') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(113383.06),0), GREATEST(113383.06,0), 'Due from Other Funds balance - R. Alimboyao', v_book, 'ACCOUNTING', 'JEV-10304050-0017', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010018') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010018', '1-03-04-050-2018', 'Due from Other Funds - Collections that was erroneously deposited to PPMO Account', 'Asset', '160', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010019') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010019', '1-03-04-050-2019', 'Due from Other Funds - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0019', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', ABS(514091.44), ABS(514091.44), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0019')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2019', GREATEST(514091.44,0), GREATEST(-(514091.44),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2019', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(514091.44,0), GREATEST(-(514091.44),0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0019', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(514091.44),0), GREATEST(514091.44,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(514091.44),0), GREATEST(514091.44,0), 'Due from Other Funds balance - Taxes withheld temporarily charged from NHA General Fund account, subject for cash replacement', v_book, 'ACCOUNTING', 'JEV-10304050-0019', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010020') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010020', '1-03-04-050-2020', 'Due from Other Funds - Trusteeship Fee', 'Asset', '160', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010021') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010021', '1-03-04-050-2021', 'Due from Other Funds - Annual Registration Fee (GSD-SGJ 611)', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0021', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Annual Registration Fee (GSD-SGJ 611)', ABS(6606.56), ABS(6606.56), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0021')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2021', GREATEST(6606.56,0), GREATEST(-(6606.56),0), 'Due from Other Funds balance - Annual Registration Fee (GSD-SGJ 611)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2021', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6606.56,0), GREATEST(-(6606.56),0), 'Due from Other Funds balance - Annual Registration Fee (GSD-SGJ 611)', v_book, 'ACCOUNTING', 'JEV-10304050-0021', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6606.56),0), GREATEST(6606.56,0), 'Due from Other Funds balance - Annual Registration Fee (GSD-SGJ 611)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6606.56),0), GREATEST(6606.56,0), 'Due from Other Funds balance - Annual Registration Fee (GSD-SGJ 611)', v_book, 'ACCOUNTING', 'JEV-10304050-0021', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010022') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010022', '1-03-04-050-2022', 'Due from Other Funds - Telephone Expense', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0022', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Telephone Expense', ABS(1811.32), ABS(1811.32), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0022')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2022', GREATEST(1811.32,0), GREATEST(-(1811.32),0), 'Due from Other Funds balance - Telephone Expense') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2022', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1811.32,0), GREATEST(-(1811.32),0), 'Due from Other Funds balance - Telephone Expense', v_book, 'ACCOUNTING', 'JEV-10304050-0022', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1811.32),0), GREATEST(1811.32,0), 'Due from Other Funds balance - Telephone Expense') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1811.32),0), GREATEST(1811.32,0), 'Due from Other Funds balance - Telephone Expense', v_book, 'ACCOUNTING', 'JEV-10304050-0022', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010023') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010023', '1-03-04-050-2023', 'Due from Other Funds - Electricity Expense', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0023', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Electricity Expense', ABS(6391.21), ABS(6391.21), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0023')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2023', GREATEST(6391.21,0), GREATEST(-(6391.21),0), 'Due from Other Funds balance - Electricity Expense') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2023', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6391.21,0), GREATEST(-(6391.21),0), 'Due from Other Funds balance - Electricity Expense', v_book, 'ACCOUNTING', 'JEV-10304050-0023', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6391.21),0), GREATEST(6391.21,0), 'Due from Other Funds balance - Electricity Expense') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6391.21),0), GREATEST(6391.21,0), 'Due from Other Funds balance - Electricity Expense', v_book, 'ACCOUNTING', 'JEV-10304050-0023', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010024') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010024', '1-03-04-050-2024', 'Due from Other Funds - Petroleum, Oil and Lubricant Products Expense', 'Asset', '160', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010025') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010025', '1-03-04-050-2025', 'Due from Other Funds - COA Disallowance', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0025', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - COA Disallowance', ABS(67781.26), ABS(67781.26), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0025')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2025', GREATEST(67781.26,0), GREATEST(-(67781.26),0), 'Due from Other Funds balance - COA Disallowance') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2025', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(67781.26,0), GREATEST(-(67781.26),0), 'Due from Other Funds balance - COA Disallowance', v_book, 'ACCOUNTING', 'JEV-10304050-0025', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(67781.26),0), GREATEST(67781.26,0), 'Due from Other Funds balance - COA Disallowance') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(67781.26),0), GREATEST(67781.26,0), 'Due from Other Funds balance - COA Disallowance', v_book, 'ACCOUNTING', 'JEV-10304050-0025', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST010026') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST010026', '1-03-04-050-2026', 'Due from Other Funds - Payment of cash dividend equivalent to 75% of net income for the year 2024', 'Asset', '160', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10304050-0026', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', ABS(10680563.3), ABS(10680563.3), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10304050-0026')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-04-050-2026', GREATEST(10680563.3,0), GREATEST(-(10680563.3),0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-04-050-2026', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(10680563.3,0), GREATEST(-(10680563.3),0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', v_book, 'ACCOUNTING', 'JEV-10304050-0026', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(10680563.3),0), GREATEST(10680563.3,0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(10680563.3),0), GREATEST(10680563.3,0), 'Due from Other Funds balance - Payment of cash dividend equivalent to 75% of net income for the year 2024', v_book, 'ACCOUNTING', 'JEV-10304050-0026', now());
    END IF;

    -- ---- 1-03-99-030 Due from Non-Government Organizations/Civil Society Organizations ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020001', '1-03-99-030-2001', 'Due from Non-Government Organizations/Civil Society Organizations - Bali Irisan Resources, Inc. - Release of subsidy funds covering NHA''s share in the Interconnection and Installation of Water Pipe Line from BIRI Mainline along Naguilian Road to T', 'Asset', '167', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020002', '1-03-99-030-2002', 'Due from Non-Government Organizations/Civil Society Organizations - Central Pangasinan Electric Cooperative, Inc. (CENPELCO) - Payment of initial cash advance for the installation of Power Facilities Extension of Lines & installation of DX Transfo', 'Asset', '167', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020003', '1-03-99-030-2003', 'Due from Non-Government Organizations/Civil Society Organizations - Central Pangasinan Electric Cooperative, Inc. (CENPELCO) - Installation of power facilities, extension of lines, and installation of DX Transformers, and electrical service in Man', 'Asset', '167', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020004', '1-03-99-030-2004', 'Due from Non-Government Organizations/Civil Society Organizations - Palawan Electric Cooperative, Inc. - Release of funds to cover the installation of power supply facilities at NHA-Ville subdivision, Brgy. Sta. Monica, Puerto Princesa City, Palaw', 'Asset', '167', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020005', '1-03-99-030-2005', 'Due from Non-Government Organizations/Civil Society Organizations - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters', 'Asset', '167', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10399030-0005', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters', ABS(32293214.64), ABS(32293214.64), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10399030-0005')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-99-030-2005', GREATEST(32293214.64,0), GREATEST(-(32293214.64),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-99-030-2005', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(32293214.64,0), GREATEST(-(32293214.64),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters', v_book, 'ACCOUNTING', 'JEV-10399030-0005', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(32293214.64),0), GREATEST(32293214.64,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(32293214.64),0), GREATEST(32293214.64,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Pamayandeng Ranao Residences construction of distribution line and installation of Kwh for the temporary shelters', v_book, 'ACCOUNTING', 'JEV-10399030-0005', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020006', '1-03-99-030-2006', 'Due from Non-Government Organizations/Civil Society Organizations - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City', 'Asset', '167', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10399030-0006', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City', ABS(90567101.0), ABS(90567101.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10399030-0006')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-99-030-2006', GREATEST(90567101.0,0), GREATEST(-(90567101.0),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-99-030-2006', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(90567101.0,0), GREATEST(-(90567101.0),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City', v_book, 'ACCOUNTING', 'JEV-10399030-0006', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(90567101.0),0), GREATEST(90567101.0,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(90567101.0),0), GREATEST(90567101.0,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Lanao Del Sur Electric Cooperative, Inc. - Rehabilitation of Overhead 3-Phase 13.2 KV Distribution Line in the Most Affected Areas of Marawi City', v_book, 'ACCOUNTING', 'JEV-10399030-0006', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST020007') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST020007', '1-03-99-030-2007', 'Due from Non-Government Organizations/Civil Society Organizations - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.', 'Asset', '167', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-10399030-0007', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due from Non-Government Organizations/Civil Society Organizations balance - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.', ABS(1654262.77), ABS(1654262.77), v_book, 'SETUP', 'ACCOUNTING', 'JEV-10399030-0007')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-03-99-030-2007', GREATEST(1654262.77,0), GREATEST(-(1654262.77),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-03-99-030-2007', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1654262.77,0), GREATEST(-(1654262.77),0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.', v_book, 'ACCOUNTING', 'JEV-10399030-0007', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1654262.77),0), GREATEST(1654262.77,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1654262.77),0), GREATEST(1654262.77,0), 'Due from Non-Government Organizations/Civil Society Organizations balance - Benguet Electric Cooperative, Inc. - Tuba Resettlement Project construction and installation of distribution line.', v_book, 'ACCOUNTING', 'JEV-10399030-0007', now());
    END IF;

    -- ---- 1-99-01-020 Advances for Payroll ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST030001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST030001', '1-99-01-020-2001', 'Advances for Payroll - Basa, Kyle Alexies - Treasury', 'Asset', '670', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST030002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST030002', '1-99-01-020-2002', 'Advances for Payroll - Basa, Kyle Alexies - Treasury', 'Asset', '670', true, 'Active');
    END IF;

    -- ---- 1-99-02-020 Prepaid Rent ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040001', '1-99-02-020-2001', 'Prepaid Rent - RGC Mgmt & Property Corp', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0001', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - RGC Mgmt & Property Corp', ABS(300260.82), ABS(300260.82), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2001', GREATEST(300260.82,0), GREATEST(-(300260.82),0), 'Prepaid Rent balance - RGC Mgmt & Property Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2001', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(300260.82,0), GREATEST(-(300260.82),0), 'Prepaid Rent balance - RGC Mgmt & Property Corp', v_book, 'ACCOUNTING', 'JEV-19902020-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(300260.82),0), GREATEST(300260.82,0), 'Prepaid Rent balance - RGC Mgmt & Property Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(300260.82),0), GREATEST(300260.82,0), 'Prepaid Rent balance - RGC Mgmt & Property Corp', v_book, 'ACCOUNTING', 'JEV-19902020-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040002', '1-99-02-020-2002', 'Prepaid Rent - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0002', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)', ABS(50000.0), ABS(50000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2002', GREATEST(50000.0,0), GREATEST(-(50000.0),0), 'Prepaid Rent balance - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2002', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(50000.0,0), GREATEST(-(50000.0),0), 'Prepaid Rent balance - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)', v_book, 'ACCOUNTING', 'JEV-19902020-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(50000.0),0), GREATEST(50000.0,0), 'Prepaid Rent balance - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(50000.0),0), GREATEST(50000.0,0), 'Prepaid Rent balance - Laida de Ocampo Space Rental (DOTR-PNR-South Long Haul)', v_book, 'ACCOUNTING', 'JEV-19902020-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040003', '1-99-02-020-2003', 'Prepaid Rent - Baguio City - Jesnor Resources & Development Corp.', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0003', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Baguio City - Jesnor Resources & Development Corp.', ABS(40000.0), ABS(40000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0003')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2003', GREATEST(40000.0,0), GREATEST(-(40000.0),0), 'Prepaid Rent balance - Baguio City - Jesnor Resources & Development Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2003', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(40000.0,0), GREATEST(-(40000.0),0), 'Prepaid Rent balance - Baguio City - Jesnor Resources & Development Corp.', v_book, 'ACCOUNTING', 'JEV-19902020-0003', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(40000.0),0), GREATEST(40000.0,0), 'Prepaid Rent balance - Baguio City - Jesnor Resources & Development Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(40000.0),0), GREATEST(40000.0,0), 'Prepaid Rent balance - Baguio City - Jesnor Resources & Development Corp.', v_book, 'ACCOUNTING', 'JEV-19902020-0003', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040004', '1-99-02-020-2004', 'Prepaid Rent - Baguio City - Development Bank of the Philippines', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0004', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Baguio City - Development Bank of the Philippines', ABS(15968.0), ABS(15968.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2004', GREATEST(15968.0,0), GREATEST(-(15968.0),0), 'Prepaid Rent balance - Baguio City - Development Bank of the Philippines') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2004', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(15968.0,0), GREATEST(-(15968.0),0), 'Prepaid Rent balance - Baguio City - Development Bank of the Philippines', v_book, 'ACCOUNTING', 'JEV-19902020-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(15968.0),0), GREATEST(15968.0,0), 'Prepaid Rent balance - Baguio City - Development Bank of the Philippines') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(15968.0),0), GREATEST(15968.0,0), 'Prepaid Rent balance - Baguio City - Development Bank of the Philippines', v_book, 'ACCOUNTING', 'JEV-19902020-0004', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040005', '1-99-02-020-2005', 'Prepaid Rent - Iloilo City - Serafin C. Opinion Jr.', 'Asset', '675', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040006', '1-99-02-020-2006', 'Prepaid Rent - Iloilo City - Ma. Evelyn Cadua Caday', 'Asset', '675', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040007') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040007', '1-99-02-020-2007', 'Prepaid Rent - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0007', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', ABS(12000.0), ABS(12000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0007')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2007', GREATEST(12000.0,0), GREATEST(-(12000.0),0), 'Prepaid Rent balance - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2007', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(12000.0,0), GREATEST(-(12000.0),0), 'Prepaid Rent balance - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', v_book, 'ACCOUNTING', 'JEV-19902020-0007', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(12000.0),0), GREATEST(12000.0,0), 'Prepaid Rent balance - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(12000.0),0), GREATEST(12000.0,0), 'Prepaid Rent balance - Pagadian City - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', v_book, 'ACCOUNTING', 'JEV-19902020-0007', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040008') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040008', '1-99-02-020-2008', 'Prepaid Rent - Zamboanga City - Joaquin H. Wee / Weelekin Realty, Inc.', 'Asset', '675', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040009') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040009', '1-99-02-020-2009', 'Prepaid Rent - Davao City - Felcris Hotels and Resorts Corporation', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0009', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Davao City - Felcris Hotels and Resorts Corporation', ABS(1082207.28), ABS(1082207.28), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0009')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2009', GREATEST(1082207.28,0), GREATEST(-(1082207.28),0), 'Prepaid Rent balance - Davao City - Felcris Hotels and Resorts Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2009', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(1082207.28,0), GREATEST(-(1082207.28),0), 'Prepaid Rent balance - Davao City - Felcris Hotels and Resorts Corporation', v_book, 'ACCOUNTING', 'JEV-19902020-0009', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1082207.28),0), GREATEST(1082207.28,0), 'Prepaid Rent balance - Davao City - Felcris Hotels and Resorts Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(1082207.28),0), GREATEST(1082207.28,0), 'Prepaid Rent balance - Davao City - Felcris Hotels and Resorts Corporation', v_book, 'ACCOUNTING', 'JEV-19902020-0009', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040010') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040010', '1-99-02-020-2010', 'Prepaid Rent - Tagum City - Aldangeli Corporation', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0010', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Tagum City - Aldangeli Corporation', ABS(201600.0), ABS(201600.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0010')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2010', GREATEST(201600.0,0), GREATEST(-(201600.0),0), 'Prepaid Rent balance - Tagum City - Aldangeli Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2010', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(201600.0,0), GREATEST(-(201600.0),0), 'Prepaid Rent balance - Tagum City - Aldangeli Corporation', v_book, 'ACCOUNTING', 'JEV-19902020-0010', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(201600.0),0), GREATEST(201600.0,0), 'Prepaid Rent balance - Tagum City - Aldangeli Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(201600.0),0), GREATEST(201600.0,0), 'Prepaid Rent balance - Tagum City - Aldangeli Corporation', v_book, 'ACCOUNTING', 'JEV-19902020-0010', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST040011') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST040011', '1-99-02-020-2011', 'Prepaid Rent - Butuan City - Helen O. Tiu', 'Asset', '675', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902020-0011', DATE '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Prepaid Rent balance - Butuan City - Helen O. Tiu', ABS(30000.0), ABS(30000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902020-0011')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-020-2011', GREATEST(30000.0,0), GREATEST(-(30000.0),0), 'Prepaid Rent balance - Butuan City - Helen O. Tiu') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-020-2011', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(30000.0,0), GREATEST(-(30000.0),0), 'Prepaid Rent balance - Butuan City - Helen O. Tiu', v_book, 'ACCOUNTING', 'JEV-19902020-0011', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30000.0),0), GREATEST(30000.0,0), 'Prepaid Rent balance - Butuan City - Helen O. Tiu') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, DATE '2025-03-31', GREATEST(-(30000.0),0), GREATEST(30000.0,0), 'Prepaid Rent balance - Butuan City - Helen O. Tiu', v_book, 'ACCOUNTING', 'JEV-19902020-0011', now());
    END IF;

    -- ---- 1-99-02-050 Prepaid Insurance ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST050001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST050001', '1-99-02-050-2001', 'Prepaid Insurance - Buildings - Insurance premium of NHA owned/administered properties', 'Asset', '678', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902050-0001', DATE '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Prepaid Insurance balance - Buildings - Insurance premium of NHA owned/administered properties', ABS(1907462.54), ABS(1907462.54), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902050-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-050-2001', GREATEST(1907462.54,0), GREATEST(-(1907462.54),0), 'Prepaid Insurance balance - Buildings - Insurance premium of NHA owned/administered properties') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-050-2001', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(1907462.54,0), GREATEST(-(1907462.54),0), 'Prepaid Insurance balance - Buildings - Insurance premium of NHA owned/administered properties', v_book, 'ACCOUNTING', 'JEV-19902050-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1907462.54),0), GREATEST(1907462.54,0), 'Prepaid Insurance balance - Buildings - Insurance premium of NHA owned/administered properties') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(-(1907462.54),0), GREATEST(1907462.54,0), 'Prepaid Insurance balance - Buildings - Insurance premium of NHA owned/administered properties', v_book, 'ACCOUNTING', 'JEV-19902050-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST050002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST050002', '1-99-02-050-2002', 'Prepaid Insurance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles', 'Asset', '678', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902050-0002', DATE '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Prepaid Insurance balance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles', ABS(299129.97), ABS(299129.97), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902050-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-050-2002', GREATEST(299129.97,0), GREATEST(-(299129.97),0), 'Prepaid Insurance balance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-050-2002', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(299129.97,0), GREATEST(-(299129.97),0), 'Prepaid Insurance balance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles', v_book, 'ACCOUNTING', 'JEV-19902050-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(299129.97),0), GREATEST(299129.97,0), 'Prepaid Insurance balance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(-(299129.97),0), GREATEST(299129.97,0), 'Prepaid Insurance balance - Motor Vehicles - Comprehensive Insurance with CTPL Insurance Premium of NHA Vehicles', v_book, 'ACCOUNTING', 'JEV-19902050-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST050003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST050003', '1-99-02-050-2003', 'Prepaid Insurance - Group Personal Accident Insurance - GSIS Personal Accident Insurance to cover NHA Officials & Employees', 'Asset', '678', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST050004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST050004', '1-99-02-050-2004', 'Prepaid Insurance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures', 'Asset', '678', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902050-0004', DATE '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Prepaid Insurance balance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures', ABS(130645.8), ABS(130645.8), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902050-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-050-2004', GREATEST(130645.8,0), GREATEST(-(130645.8),0), 'Prepaid Insurance balance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-050-2004', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(130645.8,0), GREATEST(-(130645.8),0), 'Prepaid Insurance balance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures', v_book, 'ACCOUNTING', 'JEV-19902050-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(130645.8),0), GREATEST(130645.8,0), 'Prepaid Insurance balance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, DATE '2025-07-31', GREATEST(-(130645.8),0), GREATEST(130645.8,0), 'Prepaid Insurance balance - Office Equipment - Insurance premium of NHA owned office equipments including Furnitures & Fixtures', v_book, 'ACCOUNTING', 'JEV-19902050-0004', now());
    END IF;

    -- ---- 1-99-02-080 Withholding Tax at Source ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST060001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST060001', '1-99-02-080-2001', 'Withholding Tax at Source - 5% Withholding Tax', 'Asset', '681', true, 'Active');
    END IF;

    -- ---- 1-99-02-100 Prepaid Subscription ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST070001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST070001', '1-99-02-100-2001', 'Prepaid Subscription - Filsite Mapping Solutions', 'Asset', '683', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19902100-0001', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Prepaid Subscription balance - Filsite Mapping Solutions', ABS(20833.33), ABS(20833.33), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19902100-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-02-100-2001', GREATEST(20833.33,0), GREATEST(-(20833.33),0), 'Prepaid Subscription balance - Filsite Mapping Solutions') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-02-100-2001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(20833.33,0), GREATEST(-(20833.33),0), 'Prepaid Subscription balance - Filsite Mapping Solutions', v_book, 'ACCOUNTING', 'JEV-19902100-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(20833.33),0), GREATEST(20833.33,0), 'Prepaid Subscription balance - Filsite Mapping Solutions') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(20833.33),0), GREATEST(20833.33,0), 'Prepaid Subscription balance - Filsite Mapping Solutions', v_book, 'ACCOUNTING', 'JEV-19902100-0001', now());
    END IF;

    -- ---- 1-99-03-020 Guaranty Deposits ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080001', '1-99-03-020-2001', 'Guaranty Deposits - NHMFC', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0001', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - NHMFC', ABS(2362074.93), ABS(2362074.93), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2001', GREATEST(2362074.93,0), GREATEST(-(2362074.93),0), 'Guaranty Deposits balance - NHMFC') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(2362074.93,0), GREATEST(-(2362074.93),0), 'Guaranty Deposits balance - NHMFC', v_book, 'ACCOUNTING', 'JEV-19903020-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2362074.93),0), GREATEST(2362074.93,0), 'Guaranty Deposits balance - NHMFC') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(2362074.93),0), GREATEST(2362074.93,0), 'Guaranty Deposits balance - NHMFC', v_book, 'ACCOUNTING', 'JEV-19903020-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080002', '1-99-03-020-2002', 'Guaranty Deposits - Nationwide Sales Corp.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0002', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Nationwide Sales Corp.', ABS(14000.0), ABS(14000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2002', GREATEST(14000.0,0), GREATEST(-(14000.0),0), 'Guaranty Deposits balance - Nationwide Sales Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2002', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(14000.0,0), GREATEST(-(14000.0),0), 'Guaranty Deposits balance - Nationwide Sales Corp.', v_book, 'ACCOUNTING', 'JEV-19903020-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(14000.0),0), GREATEST(14000.0,0), 'Guaranty Deposits balance - Nationwide Sales Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(14000.0),0), GREATEST(14000.0,0), 'Guaranty Deposits balance - Nationwide Sales Corp.', v_book, 'ACCOUNTING', 'JEV-19903020-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080003', '1-99-03-020-2003', 'Guaranty Deposits - MERALCO', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0003', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - MERALCO', ABS(5593596.08), ABS(5593596.08), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0003')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2003', GREATEST(5593596.08,0), GREATEST(-(5593596.08),0), 'Guaranty Deposits balance - MERALCO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2003', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(5593596.08,0), GREATEST(-(5593596.08),0), 'Guaranty Deposits balance - MERALCO', v_book, 'ACCOUNTING', 'JEV-19903020-0003', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(5593596.08),0), GREATEST(5593596.08,0), 'Guaranty Deposits balance - MERALCO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(5593596.08),0), GREATEST(5593596.08,0), 'Guaranty Deposits balance - MERALCO', v_book, 'ACCOUNTING', 'JEV-19903020-0003', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080004', '1-99-03-020-2004', 'Guaranty Deposits - Tarlac Electric, Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0004', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Tarlac Electric, Inc.', ABS(50084.0), ABS(50084.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2004', GREATEST(50084.0,0), GREATEST(-(50084.0),0), 'Guaranty Deposits balance - Tarlac Electric, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2004', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(50084.0,0), GREATEST(-(50084.0),0), 'Guaranty Deposits balance - Tarlac Electric, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(50084.0),0), GREATEST(50084.0,0), 'Guaranty Deposits balance - Tarlac Electric, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(50084.0),0), GREATEST(50084.0,0), 'Guaranty Deposits balance - Tarlac Electric, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0004', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080005', '1-99-03-020-2005', 'Guaranty Deposits - Zenilda San Jose Ignacio', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0005', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Zenilda San Jose Ignacio', ABS(21160.0), ABS(21160.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0005')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2005', GREATEST(21160.0,0), GREATEST(-(21160.0),0), 'Guaranty Deposits balance - Zenilda San Jose Ignacio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2005', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(21160.0,0), GREATEST(-(21160.0),0), 'Guaranty Deposits balance - Zenilda San Jose Ignacio', v_book, 'ACCOUNTING', 'JEV-19903020-0005', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21160.0),0), GREATEST(21160.0,0), 'Guaranty Deposits balance - Zenilda San Jose Ignacio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(21160.0),0), GREATEST(21160.0,0), 'Guaranty Deposits balance - Zenilda San Jose Ignacio', v_book, 'ACCOUNTING', 'JEV-19903020-0005', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080006', '1-99-03-020-2006', 'Guaranty Deposits - Sorsogon II Electric Cooperative', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0006', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Sorsogon II Electric Cooperative', ABS(10000.0), ABS(10000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0006')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2006', GREATEST(10000.0,0), GREATEST(-(10000.0),0), 'Guaranty Deposits balance - Sorsogon II Electric Cooperative') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2006', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(10000.0,0), GREATEST(-(10000.0),0), 'Guaranty Deposits balance - Sorsogon II Electric Cooperative', v_book, 'ACCOUNTING', 'JEV-19903020-0006', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(10000.0),0), GREATEST(10000.0,0), 'Guaranty Deposits balance - Sorsogon II Electric Cooperative') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(10000.0),0), GREATEST(10000.0,0), 'Guaranty Deposits balance - Sorsogon II Electric Cooperative', v_book, 'ACCOUNTING', 'JEV-19903020-0006', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080007') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080007', '1-99-03-020-2007', 'Guaranty Deposits - Central Negros Electric Corp. (CENECO)', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0007', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Central Negros Electric Corp. (CENECO)', ABS(1125600.28), ABS(1125600.28), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0007')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2007', GREATEST(1125600.28,0), GREATEST(-(1125600.28),0), 'Guaranty Deposits balance - Central Negros Electric Corp. (CENECO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2007', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(1125600.28,0), GREATEST(-(1125600.28),0), 'Guaranty Deposits balance - Central Negros Electric Corp. (CENECO)', v_book, 'ACCOUNTING', 'JEV-19903020-0007', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1125600.28),0), GREATEST(1125600.28,0), 'Guaranty Deposits balance - Central Negros Electric Corp. (CENECO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(1125600.28),0), GREATEST(1125600.28,0), 'Guaranty Deposits balance - Central Negros Electric Corp. (CENECO)', v_book, 'ACCOUNTING', 'JEV-19903020-0007', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080008') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080008', '1-99-03-020-2008', 'Guaranty Deposits - Panay Electric Co, Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0008', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Panay Electric Co, Inc.', ABS(68779.75), ABS(68779.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0008')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2008', GREATEST(68779.75,0), GREATEST(-(68779.75),0), 'Guaranty Deposits balance - Panay Electric Co, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2008', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(68779.75,0), GREATEST(-(68779.75),0), 'Guaranty Deposits balance - Panay Electric Co, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0008', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(68779.75),0), GREATEST(68779.75,0), 'Guaranty Deposits balance - Panay Electric Co, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(68779.75),0), GREATEST(68779.75,0), 'Guaranty Deposits balance - Panay Electric Co, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0008', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080009') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080009', '1-99-03-020-2009', 'Guaranty Deposits - LEYECO II', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0009', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - LEYECO II', ABS(157381.05), ABS(157381.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0009')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2009', GREATEST(157381.05,0), GREATEST(-(157381.05),0), 'Guaranty Deposits balance - LEYECO II') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2009', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(157381.05,0), GREATEST(-(157381.05),0), 'Guaranty Deposits balance - LEYECO II', v_book, 'ACCOUNTING', 'JEV-19903020-0009', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(157381.05),0), GREATEST(157381.05,0), 'Guaranty Deposits balance - LEYECO II') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(157381.05),0), GREATEST(157381.05,0), 'Guaranty Deposits balance - LEYECO II', v_book, 'ACCOUNTING', 'JEV-19903020-0009', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080010') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080010', '1-99-03-020-2010', 'Guaranty Deposits - ZAMSURECO-I', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0010', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - ZAMSURECO-I', ABS(82385.42), ABS(82385.42), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0010')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2010', GREATEST(82385.42,0), GREATEST(-(82385.42),0), 'Guaranty Deposits balance - ZAMSURECO-I') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2010', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(82385.42,0), GREATEST(-(82385.42),0), 'Guaranty Deposits balance - ZAMSURECO-I', v_book, 'ACCOUNTING', 'JEV-19903020-0010', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(82385.42),0), GREATEST(82385.42,0), 'Guaranty Deposits balance - ZAMSURECO-I') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(82385.42),0), GREATEST(82385.42,0), 'Guaranty Deposits balance - ZAMSURECO-I', v_book, 'ACCOUNTING', 'JEV-19903020-0010', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080011') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080011', '1-99-03-020-2011', 'Guaranty Deposits - ZAMCELCO', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0011', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - ZAMCELCO', ABS(25051.37), ABS(25051.37), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0011')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2011', GREATEST(25051.37,0), GREATEST(-(25051.37),0), 'Guaranty Deposits balance - ZAMCELCO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2011', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(25051.37,0), GREATEST(-(25051.37),0), 'Guaranty Deposits balance - ZAMCELCO', v_book, 'ACCOUNTING', 'JEV-19903020-0011', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(25051.37),0), GREATEST(25051.37,0), 'Guaranty Deposits balance - ZAMCELCO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(25051.37),0), GREATEST(25051.37,0), 'Guaranty Deposits balance - ZAMCELCO', v_book, 'ACCOUNTING', 'JEV-19903020-0011', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080012') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080012', '1-99-03-020-2012', 'Guaranty Deposits - Cagayan Electric Power & Light Company, Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0012', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Cagayan Electric Power & Light Company, Inc.', ABS(47140.2), ABS(47140.2), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0012')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2012', GREATEST(47140.2,0), GREATEST(-(47140.2),0), 'Guaranty Deposits balance - Cagayan Electric Power & Light Company, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2012', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(47140.2,0), GREATEST(-(47140.2),0), 'Guaranty Deposits balance - Cagayan Electric Power & Light Company, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0012', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(47140.2),0), GREATEST(47140.2,0), 'Guaranty Deposits balance - Cagayan Electric Power & Light Company, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(47140.2),0), GREATEST(47140.2,0), 'Guaranty Deposits balance - Cagayan Electric Power & Light Company, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0012', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080013') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080013', '1-99-03-020-2013', 'Guaranty Deposits - MWCI', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0013', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - MWCI', ABS(38608.0), ABS(38608.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0013')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2013', GREATEST(38608.0,0), GREATEST(-(38608.0),0), 'Guaranty Deposits balance - MWCI') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2013', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(38608.0,0), GREATEST(-(38608.0),0), 'Guaranty Deposits balance - MWCI', v_book, 'ACCOUNTING', 'JEV-19903020-0013', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(38608.0),0), GREATEST(38608.0,0), 'Guaranty Deposits balance - MWCI') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(38608.0),0), GREATEST(38608.0,0), 'Guaranty Deposits balance - MWCI', v_book, 'ACCOUNTING', 'JEV-19903020-0013', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080014') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080014', '1-99-03-020-2014', 'Guaranty Deposits - MWSI', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0014', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - MWSI', ABS(3499820.0), ABS(3499820.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0014')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2014', GREATEST(3499820.0,0), GREATEST(-(3499820.0),0), 'Guaranty Deposits balance - MWSI') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2014', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(3499820.0,0), GREATEST(-(3499820.0),0), 'Guaranty Deposits balance - MWSI', v_book, 'ACCOUNTING', 'JEV-19903020-0014', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3499820.0),0), GREATEST(3499820.0,0), 'Guaranty Deposits balance - MWSI') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(3499820.0),0), GREATEST(3499820.0,0), 'Guaranty Deposits balance - MWSI', v_book, 'ACCOUNTING', 'JEV-19903020-0014', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080015') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080015', '1-99-03-020-2015', 'Guaranty Deposits - MWSS', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0015', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - MWSS', ABS(900.0), ABS(900.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0015')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2015', GREATEST(900.0,0), GREATEST(-(900.0),0), 'Guaranty Deposits balance - MWSS') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2015', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(900.0,0), GREATEST(-(900.0),0), 'Guaranty Deposits balance - MWSS', v_book, 'ACCOUNTING', 'JEV-19903020-0015', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(900.0),0), GREATEST(900.0,0), 'Guaranty Deposits balance - MWSS') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(900.0),0), GREATEST(900.0,0), 'Guaranty Deposits balance - MWSS', v_book, 'ACCOUNTING', 'JEV-19903020-0015', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080016') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080016', '1-99-03-020-2016', 'Guaranty Deposits - Cagayan de Oro Water District', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0016', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Cagayan de Oro Water District', ABS(470.0), ABS(470.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0016')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2016', GREATEST(470.0,0), GREATEST(-(470.0),0), 'Guaranty Deposits balance - Cagayan de Oro Water District') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2016', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(470.0,0), GREATEST(-(470.0),0), 'Guaranty Deposits balance - Cagayan de Oro Water District', v_book, 'ACCOUNTING', 'JEV-19903020-0016', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(470.0),0), GREATEST(470.0,0), 'Guaranty Deposits balance - Cagayan de Oro Water District') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(470.0),0), GREATEST(470.0,0), 'Guaranty Deposits balance - Cagayan de Oro Water District', v_book, 'ACCOUNTING', 'JEV-19903020-0016', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080017') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080017', '1-99-03-020-2017', 'Guaranty Deposits - DPWH -CDOG - DEO', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0017', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - DPWH -CDOG - DEO', ABS(27850.0), ABS(27850.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0017')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2017', GREATEST(27850.0,0), GREATEST(-(27850.0),0), 'Guaranty Deposits balance - DPWH -CDOG - DEO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2017', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(27850.0,0), GREATEST(-(27850.0),0), 'Guaranty Deposits balance - DPWH -CDOG - DEO', v_book, 'ACCOUNTING', 'JEV-19903020-0017', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(27850.0),0), GREATEST(27850.0,0), 'Guaranty Deposits balance - DPWH -CDOG - DEO') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(27850.0),0), GREATEST(27850.0,0), 'Guaranty Deposits balance - DPWH -CDOG - DEO', v_book, 'ACCOUNTING', 'JEV-19903020-0017', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080018') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080018', '1-99-03-020-2018', 'Guaranty Deposits - PLDT', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0018', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - PLDT', ABS(71107.0), ABS(71107.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0018')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2018', GREATEST(71107.0,0), GREATEST(-(71107.0),0), 'Guaranty Deposits balance - PLDT') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2018', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(71107.0,0), GREATEST(-(71107.0),0), 'Guaranty Deposits balance - PLDT', v_book, 'ACCOUNTING', 'JEV-19903020-0018', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(71107.0),0), GREATEST(71107.0,0), 'Guaranty Deposits balance - PLDT') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(71107.0),0), GREATEST(71107.0,0), 'Guaranty Deposits balance - PLDT', v_book, 'ACCOUNTING', 'JEV-19903020-0018', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080019') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080019', '1-99-03-020-2019', 'Guaranty Deposits - Misamis Oriental Provincial Tel System', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0019', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Misamis Oriental Provincial Tel System', ABS(5000.0), ABS(5000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0019')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2019', GREATEST(5000.0,0), GREATEST(-(5000.0),0), 'Guaranty Deposits balance - Misamis Oriental Provincial Tel System') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2019', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(5000.0,0), GREATEST(-(5000.0),0), 'Guaranty Deposits balance - Misamis Oriental Provincial Tel System', v_book, 'ACCOUNTING', 'JEV-19903020-0019', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(5000.0),0), GREATEST(5000.0,0), 'Guaranty Deposits balance - Misamis Oriental Provincial Tel System') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(5000.0),0), GREATEST(5000.0,0), 'Guaranty Deposits balance - Misamis Oriental Provincial Tel System', v_book, 'ACCOUNTING', 'JEV-19903020-0019', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080020') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080020', '1-99-03-020-2020', 'Guaranty Deposits - RSB Ventures Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0020', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - RSB Ventures Inc.', ABS(62000.0), ABS(62000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0020')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2020', GREATEST(62000.0,0), GREATEST(-(62000.0),0), 'Guaranty Deposits balance - RSB Ventures Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2020', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(62000.0,0), GREATEST(-(62000.0),0), 'Guaranty Deposits balance - RSB Ventures Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0020', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(62000.0),0), GREATEST(62000.0,0), 'Guaranty Deposits balance - RSB Ventures Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(62000.0),0), GREATEST(62000.0,0), 'Guaranty Deposits balance - RSB Ventures Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0020', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080021') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080021', '1-99-03-020-2021', 'Guaranty Deposits - Agubellina Fuel Distributions Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0021', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Agubellina Fuel Distributions Inc.', ABS(15000.0), ABS(15000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0021')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2021', GREATEST(15000.0,0), GREATEST(-(15000.0),0), 'Guaranty Deposits balance - Agubellina Fuel Distributions Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2021', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(15000.0,0), GREATEST(-(15000.0),0), 'Guaranty Deposits balance - Agubellina Fuel Distributions Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0021', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(15000.0),0), GREATEST(15000.0,0), 'Guaranty Deposits balance - Agubellina Fuel Distributions Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(15000.0),0), GREATEST(15000.0,0), 'Guaranty Deposits balance - Agubellina Fuel Distributions Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0021', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080022') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080022', '1-99-03-020-2022', 'Guaranty Deposits - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0022', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)', ABS(100000.0), ABS(100000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0022')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2022', GREATEST(100000.0,0), GREATEST(-(100000.0),0), 'Guaranty Deposits balance - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2022', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(100000.0,0), GREATEST(-(100000.0),0), 'Guaranty Deposits balance - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)', v_book, 'ACCOUNTING', 'JEV-19903020-0022', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(100000.0),0), GREATEST(100000.0,0), 'Guaranty Deposits balance - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(100000.0),0), GREATEST(100000.0,0), 'Guaranty Deposits balance - Registration requirement of the Procurement - Service Government Fare Act (PS-GFA)', v_book, 'ACCOUNTING', 'JEV-19903020-0022', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080023') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080023', '1-99-03-020-2023', 'Guaranty Deposits - First Optima Realty Corp.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0023', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - First Optima Realty Corp.', ABS(140481.6), ABS(140481.6), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0023')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2023', GREATEST(140481.6,0), GREATEST(-(140481.6),0), 'Guaranty Deposits balance - First Optima Realty Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2023', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(140481.6,0), GREATEST(-(140481.6),0), 'Guaranty Deposits balance - First Optima Realty Corp.', v_book, 'ACCOUNTING', 'JEV-19903020-0023', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(140481.6),0), GREATEST(140481.6,0), 'Guaranty Deposits balance - First Optima Realty Corp.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(140481.6),0), GREATEST(140481.6,0), 'Guaranty Deposits balance - First Optima Realty Corp.', v_book, 'ACCOUNTING', 'JEV-19903020-0023', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080024') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080024', '1-99-03-020-2024', 'Guaranty Deposits - District 4 - RGC Management & Property Corp', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0024', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - District 4 - RGC Management & Property Corp', ABS(360638.4), ABS(360638.4), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0024')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2024', GREATEST(360638.4,0), GREATEST(-(360638.4),0), 'Guaranty Deposits balance - District 4 - RGC Management & Property Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2024', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(360638.4,0), GREATEST(-(360638.4),0), 'Guaranty Deposits balance - District 4 - RGC Management & Property Corp', v_book, 'ACCOUNTING', 'JEV-19903020-0024', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(360638.4),0), GREATEST(360638.4,0), 'Guaranty Deposits balance - District 4 - RGC Management & Property Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(360638.4),0), GREATEST(360638.4,0), 'Guaranty Deposits balance - District 4 - RGC Management & Property Corp', v_book, 'ACCOUNTING', 'JEV-19903020-0024', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080025') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080025', '1-99-03-020-2025', 'Guaranty Deposits - Baguio City - Ernesto de los Santos', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0025', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Baguio City - Ernesto de los Santos', ABS(168114.0), ABS(168114.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0025')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2025', GREATEST(168114.0,0), GREATEST(-(168114.0),0), 'Guaranty Deposits balance - Baguio City - Ernesto de los Santos') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2025', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(168114.0,0), GREATEST(-(168114.0),0), 'Guaranty Deposits balance - Baguio City - Ernesto de los Santos', v_book, 'ACCOUNTING', 'JEV-19903020-0025', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(168114.0),0), GREATEST(168114.0,0), 'Guaranty Deposits balance - Baguio City - Ernesto de los Santos') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(168114.0),0), GREATEST(168114.0,0), 'Guaranty Deposits balance - Baguio City - Ernesto de los Santos', v_book, 'ACCOUNTING', 'JEV-19903020-0025', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080026') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080026', '1-99-03-020-2026', 'Guaranty Deposits - Baguio City - Jesnor Resources & Devt. Corporation', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0026', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Baguio City - Jesnor Resources & Devt. Corporation', ABS(80000.0), ABS(80000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0026')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2026', GREATEST(80000.0,0), GREATEST(-(80000.0),0), 'Guaranty Deposits balance - Baguio City - Jesnor Resources & Devt. Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2026', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(80000.0,0), GREATEST(-(80000.0),0), 'Guaranty Deposits balance - Baguio City - Jesnor Resources & Devt. Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0026', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(80000.0),0), GREATEST(80000.0,0), 'Guaranty Deposits balance - Baguio City - Jesnor Resources & Devt. Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(80000.0),0), GREATEST(80000.0,0), 'Guaranty Deposits balance - Baguio City - Jesnor Resources & Devt. Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0026', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080027') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080027', '1-99-03-020-2027', 'Guaranty Deposits - Baguio City - Development Bank of the Philippines', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0027', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Baguio City - Development Bank of the Philippines', ABS(530305.68), ABS(530305.68), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0027')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2027', GREATEST(530305.68,0), GREATEST(-(530305.68),0), 'Guaranty Deposits balance - Baguio City - Development Bank of the Philippines') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2027', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(530305.68,0), GREATEST(-(530305.68),0), 'Guaranty Deposits balance - Baguio City - Development Bank of the Philippines', v_book, 'ACCOUNTING', 'JEV-19903020-0027', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(530305.68),0), GREATEST(530305.68,0), 'Guaranty Deposits balance - Baguio City - Development Bank of the Philippines') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(530305.68),0), GREATEST(530305.68,0), 'Guaranty Deposits balance - Baguio City - Development Bank of the Philippines', v_book, 'ACCOUNTING', 'JEV-19903020-0027', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080028') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080028', '1-99-03-020-2028', 'Guaranty Deposits - City of San Fernando, Pampanga - Elizabeth P. Stolz', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0028', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - City of San Fernando, Pampanga - Elizabeth P. Stolz', ABS(80000.0), ABS(80000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0028')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2028', GREATEST(80000.0,0), GREATEST(-(80000.0),0), 'Guaranty Deposits balance - City of San Fernando, Pampanga - Elizabeth P. Stolz') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2028', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(80000.0,0), GREATEST(-(80000.0),0), 'Guaranty Deposits balance - City of San Fernando, Pampanga - Elizabeth P. Stolz', v_book, 'ACCOUNTING', 'JEV-19903020-0028', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(80000.0),0), GREATEST(80000.0,0), 'Guaranty Deposits balance - City of San Fernando, Pampanga - Elizabeth P. Stolz') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(80000.0),0), GREATEST(80000.0,0), 'Guaranty Deposits balance - City of San Fernando, Pampanga - Elizabeth P. Stolz', v_book, 'ACCOUNTING', 'JEV-19903020-0028', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080029') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080029', '1-99-03-020-2029', 'Guaranty Deposits - Laguna - Tierra De Oro Resort Inc.', 'Asset', '687', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080030') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080030', '1-99-03-020-2030', 'Guaranty Deposits - Rizal - Metro Retail Stores Group, Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0030', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Rizal - Metro Retail Stores Group, Inc.', ABS(180000.0), ABS(180000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0030')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2030', GREATEST(180000.0,0), GREATEST(-(180000.0),0), 'Guaranty Deposits balance - Rizal - Metro Retail Stores Group, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2030', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(180000.0,0), GREATEST(-(180000.0),0), 'Guaranty Deposits balance - Rizal - Metro Retail Stores Group, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0030', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(180000.0),0), GREATEST(180000.0,0), 'Guaranty Deposits balance - Rizal - Metro Retail Stores Group, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(180000.0),0), GREATEST(180000.0,0), 'Guaranty Deposits balance - Rizal - Metro Retail Stores Group, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0030', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080031') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080031', '1-99-03-020-2031', 'Guaranty Deposits - Quezon - Laida De Ocampo Space Rental', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0031', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Quezon - Laida De Ocampo Space Rental', ABS(150000.0), ABS(150000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0031')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2031', GREATEST(150000.0,0), GREATEST(-(150000.0),0), 'Guaranty Deposits balance - Quezon - Laida De Ocampo Space Rental') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2031', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(150000.0,0), GREATEST(-(150000.0),0), 'Guaranty Deposits balance - Quezon - Laida De Ocampo Space Rental', v_book, 'ACCOUNTING', 'JEV-19903020-0031', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(150000.0),0), GREATEST(150000.0,0), 'Guaranty Deposits balance - Quezon - Laida De Ocampo Space Rental') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(150000.0),0), GREATEST(150000.0,0), 'Guaranty Deposits balance - Quezon - Laida De Ocampo Space Rental', v_book, 'ACCOUNTING', 'JEV-19903020-0031', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080032') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080032', '1-99-03-020-2032', 'Guaranty Deposits - Masbate City - Irene Valencia Hince', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0032', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Masbate City - Irene Valencia Hince', ABS(12000.0), ABS(12000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0032')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2032', GREATEST(12000.0,0), GREATEST(-(12000.0),0), 'Guaranty Deposits balance - Masbate City - Irene Valencia Hince') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2032', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(12000.0,0), GREATEST(-(12000.0),0), 'Guaranty Deposits balance - Masbate City - Irene Valencia Hince', v_book, 'ACCOUNTING', 'JEV-19903020-0032', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(12000.0),0), GREATEST(12000.0,0), 'Guaranty Deposits balance - Masbate City - Irene Valencia Hince') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(12000.0),0), GREATEST(12000.0,0), 'Guaranty Deposits balance - Masbate City - Irene Valencia Hince', v_book, 'ACCOUNTING', 'JEV-19903020-0032', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080033') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080033', '1-99-03-020-2033', 'Guaranty Deposits - Bacolod City - First Provincial Finance Corp', 'Asset', '687', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080034') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080034', '1-99-03-020-2034', 'Guaranty Deposits - Serafin C. Opinion, Jr. - Ma. Evelyn Cadua Caday', 'Asset', '687', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080035') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080035', '1-99-03-020-2035', 'Guaranty Deposits - Cebu City - Machay Agricultural & Trading Corp', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0035', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Cebu City - Machay Agricultural & Trading Corp', ABS(227210.0), ABS(227210.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0035')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2035', GREATEST(227210.0,0), GREATEST(-(227210.0),0), 'Guaranty Deposits balance - Cebu City - Machay Agricultural & Trading Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2035', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(227210.0,0), GREATEST(-(227210.0),0), 'Guaranty Deposits balance - Cebu City - Machay Agricultural & Trading Corp', v_book, 'ACCOUNTING', 'JEV-19903020-0035', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(227210.0),0), GREATEST(227210.0,0), 'Guaranty Deposits balance - Cebu City - Machay Agricultural & Trading Corp') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(227210.0),0), GREATEST(227210.0,0), 'Guaranty Deposits balance - Cebu City - Machay Agricultural & Trading Corp', v_book, 'ACCOUNTING', 'JEV-19903020-0035', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080036') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080036', '1-99-03-020-2036', 'Guaranty Deposits - Negros Oriental / Siquijor - Florjacint Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0036', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Negros Oriental / Siquijor - Florjacint Inc.', ABS(49107.14), ABS(49107.14), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0036')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2036', GREATEST(49107.14,0), GREATEST(-(49107.14),0), 'Guaranty Deposits balance - Negros Oriental / Siquijor - Florjacint Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2036', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(49107.14,0), GREATEST(-(49107.14),0), 'Guaranty Deposits balance - Negros Oriental / Siquijor - Florjacint Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0036', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(49107.14),0), GREATEST(49107.14,0), 'Guaranty Deposits balance - Negros Oriental / Siquijor - Florjacint Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(49107.14),0), GREATEST(49107.14,0), 'Guaranty Deposits balance - Negros Oriental / Siquijor - Florjacint Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0036', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080037') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080037', '1-99-03-020-2037', 'Guaranty Deposits - Bohol - Oliver Chan Pe', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0037', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Bohol - Oliver Chan Pe', ABS(140652.45), ABS(140652.45), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0037')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2037', GREATEST(140652.45,0), GREATEST(-(140652.45),0), 'Guaranty Deposits balance - Bohol - Oliver Chan Pe') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2037', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(140652.45,0), GREATEST(-(140652.45),0), 'Guaranty Deposits balance - Bohol - Oliver Chan Pe', v_book, 'ACCOUNTING', 'JEV-19903020-0037', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(140652.45),0), GREATEST(140652.45,0), 'Guaranty Deposits balance - Bohol - Oliver Chan Pe') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(140652.45),0), GREATEST(140652.45,0), 'Guaranty Deposits balance - Bohol - Oliver Chan Pe', v_book, 'ACCOUNTING', 'JEV-19903020-0037', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080038') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080038', '1-99-03-020-2038', 'Guaranty Deposits - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0038', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', ABS(120000.0), ABS(120000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0038')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2038', GREATEST(120000.0,0), GREATEST(-(120000.0),0), 'Guaranty Deposits balance - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2038', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(120000.0,0), GREATEST(-(120000.0),0), 'Guaranty Deposits balance - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', v_book, 'ACCOUNTING', 'JEV-19903020-0038', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(120000.0),0), GREATEST(120000.0,0), 'Guaranty Deposits balance - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(120000.0),0), GREATEST(120000.0,0), 'Guaranty Deposits balance - Pagadian City, Zamboanga del Sur - Jesus B. Bajamunde, Jr. / KNJ Real Estate Lessor', v_book, 'ACCOUNTING', 'JEV-19903020-0038', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080039') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080039', '1-99-03-020-2039', 'Guaranty Deposits - Iligan City - Corazon R. Naval / J & C Property Leasing', 'Asset', '687', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080040') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080040', '1-99-03-020-2040', 'Guaranty Deposits - CDO - Interface Corporation', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0040', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - CDO - Interface Corporation', ABS(63375.0), ABS(63375.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0040')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2040', GREATEST(63375.0,0), GREATEST(-(63375.0),0), 'Guaranty Deposits balance - CDO - Interface Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2040', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(63375.0,0), GREATEST(-(63375.0),0), 'Guaranty Deposits balance - CDO - Interface Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0040', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(63375.0),0), GREATEST(63375.0,0), 'Guaranty Deposits balance - CDO - Interface Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(63375.0),0), GREATEST(63375.0,0), 'Guaranty Deposits balance - CDO - Interface Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0040', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080041') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080041', '1-99-03-020-2041', 'Guaranty Deposits - Davao - RGM Coronel & Sons Realty, Inc.', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0041', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Davao - RGM Coronel & Sons Realty, Inc.', ABS(1740000.0), ABS(1740000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0041')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2041', GREATEST(1740000.0,0), GREATEST(-(1740000.0),0), 'Guaranty Deposits balance - Davao - RGM Coronel & Sons Realty, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2041', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(1740000.0,0), GREATEST(-(1740000.0),0), 'Guaranty Deposits balance - Davao - RGM Coronel & Sons Realty, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0041', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1740000.0),0), GREATEST(1740000.0,0), 'Guaranty Deposits balance - Davao - RGM Coronel & Sons Realty, Inc.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(1740000.0),0), GREATEST(1740000.0,0), 'Guaranty Deposits balance - Davao - RGM Coronel & Sons Realty, Inc.', v_book, 'ACCOUNTING', 'JEV-19903020-0041', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080042') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080042', '1-99-03-020-2042', 'Guaranty Deposits - Davao - Felcris Hotels & Resorts', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0042', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Davao - Felcris Hotels & Resorts', ABS(1016993.73), ABS(1016993.73), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0042')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2042', GREATEST(1016993.73,0), GREATEST(-(1016993.73),0), 'Guaranty Deposits balance - Davao - Felcris Hotels & Resorts') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2042', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(1016993.73,0), GREATEST(-(1016993.73),0), 'Guaranty Deposits balance - Davao - Felcris Hotels & Resorts', v_book, 'ACCOUNTING', 'JEV-19903020-0042', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1016993.73),0), GREATEST(1016993.73,0), 'Guaranty Deposits balance - Davao - Felcris Hotels & Resorts') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(1016993.73),0), GREATEST(1016993.73,0), 'Guaranty Deposits balance - Davao - Felcris Hotels & Resorts', v_book, 'ACCOUNTING', 'JEV-19903020-0042', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080043') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080043', '1-99-03-020-2043', 'Guaranty Deposits - Tagum City - Aldangeli Corporation', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0043', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Tagum City - Aldangeli Corporation', ABS(235500.0), ABS(235500.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0043')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2043', GREATEST(235500.0,0), GREATEST(-(235500.0),0), 'Guaranty Deposits balance - Tagum City - Aldangeli Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2043', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(235500.0,0), GREATEST(-(235500.0),0), 'Guaranty Deposits balance - Tagum City - Aldangeli Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0043', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(235500.0),0), GREATEST(235500.0,0), 'Guaranty Deposits balance - Tagum City - Aldangeli Corporation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(235500.0),0), GREATEST(235500.0,0), 'Guaranty Deposits balance - Tagum City - Aldangeli Corporation', v_book, 'ACCOUNTING', 'JEV-19903020-0043', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080044') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080044', '1-99-03-020-2044', 'Guaranty Deposits - Koronadal - JYSL Realty Developer', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0044', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - Koronadal - JYSL Realty Developer', ABS(22400.0), ABS(22400.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0044')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2044', GREATEST(22400.0,0), GREATEST(-(22400.0),0), 'Guaranty Deposits balance - Koronadal - JYSL Realty Developer') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2044', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(22400.0,0), GREATEST(-(22400.0),0), 'Guaranty Deposits balance - Koronadal - JYSL Realty Developer', v_book, 'ACCOUNTING', 'JEV-19903020-0044', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(22400.0),0), GREATEST(22400.0,0), 'Guaranty Deposits balance - Koronadal - JYSL Realty Developer') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(22400.0),0), GREATEST(22400.0,0), 'Guaranty Deposits balance - Koronadal - JYSL Realty Developer', v_book, 'ACCOUNTING', 'JEV-19903020-0044', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080045') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080045', '1-99-03-020-2045', 'Guaranty Deposits - General Santos - JMP Building', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0045', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - General Santos - JMP Building', ABS(64000.0), ABS(64000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0045')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2045', GREATEST(64000.0,0), GREATEST(-(64000.0),0), 'Guaranty Deposits balance - General Santos - JMP Building') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2045', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(64000.0,0), GREATEST(-(64000.0),0), 'Guaranty Deposits balance - General Santos - JMP Building', v_book, 'ACCOUNTING', 'JEV-19903020-0045', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(64000.0),0), GREATEST(64000.0,0), 'Guaranty Deposits balance - General Santos - JMP Building') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(64000.0),0), GREATEST(64000.0,0), 'Guaranty Deposits balance - General Santos - JMP Building', v_book, 'ACCOUNTING', 'JEV-19903020-0045', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST080046') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST080046', '1-99-03-020-2046', 'Guaranty Deposits - General Santos - The Insular Life Assurance Co. Ltd', 'Asset', '687', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19903020-0046', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Guaranty Deposits balance - General Santos - The Insular Life Assurance Co. Ltd', ABS(19500.0), ABS(19500.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19903020-0046')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-03-020-2046', GREATEST(19500.0,0), GREATEST(-(19500.0),0), 'Guaranty Deposits balance - General Santos - The Insular Life Assurance Co. Ltd') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-03-020-2046', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(19500.0,0), GREATEST(-(19500.0),0), 'Guaranty Deposits balance - General Santos - The Insular Life Assurance Co. Ltd', v_book, 'ACCOUNTING', 'JEV-19903020-0046', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(19500.0),0), GREATEST(19500.0,0), 'Guaranty Deposits balance - General Santos - The Insular Life Assurance Co. Ltd') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(19500.0),0), GREATEST(19500.0,0), 'Guaranty Deposits balance - General Santos - The Insular Life Assurance Co. Ltd', v_book, 'ACCOUNTING', 'JEV-19903020-0046', now());
    END IF;

    -- ---- 1-99-04-010 Restricted Fund ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090001', '1-99-04-010-2001', 'Restricted Fund - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0001', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund', ABS(129111493.7), ABS(129111493.7), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2001', GREATEST(129111493.7,0), GREATEST(-(129111493.7),0), 'Restricted Fund balance - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2001', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(129111493.7,0), GREATEST(-(129111493.7),0), 'Restricted Fund balance - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(129111493.7),0), GREATEST(129111493.7,0), 'Restricted Fund balance - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(129111493.7),0), GREATEST(129111493.7,0), 'Restricted Fund balance - LBP Manila TA# 00097179/5704.5189.31.01 - NHA - Directors'' and Officers'' Liability Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090002', '1-99-04-010-2002', 'Restricted Fund - LBP Manila TA# 00028312/4764.4267.26.01 - NHA', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0002', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Manila TA# 00028312/4764.4267.26.01 - NHA', ABS(1234323.14), ABS(1234323.14), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2002', GREATEST(1234323.14,0), GREATEST(-(1234323.14),0), 'Restricted Fund balance - LBP Manila TA# 00028312/4764.4267.26.01 - NHA') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2002', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1234323.14,0), GREATEST(-(1234323.14),0), 'Restricted Fund balance - LBP Manila TA# 00028312/4764.4267.26.01 - NHA', v_book, 'ACCOUNTING', 'JEV-19904010-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1234323.14),0), GREATEST(1234323.14,0), 'Restricted Fund balance - LBP Manila TA# 00028312/4764.4267.26.01 - NHA') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1234323.14),0), GREATEST(1234323.14,0), 'Restricted Fund balance - LBP Manila TA# 00028312/4764.4267.26.01 - NHA', v_book, 'ACCOUNTING', 'JEV-19904010-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090003', '1-99-04-010-2003', 'Restricted Fund - LBP Cebu TA# 00027707 - Prov''l Treas. of Cebu-Busay Sites & Services', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090004', '1-99-04-010-2004', 'Restricted Fund - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0004', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio', ABS(513896.98), ABS(513896.98), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2004', GREATEST(513896.98,0), GREATEST(-(513896.98),0), 'Restricted Fund balance - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2004', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(513896.98,0), GREATEST(-(513896.98),0), 'Restricted Fund balance - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio', v_book, 'ACCOUNTING', 'JEV-19904010-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(513896.98),0), GREATEST(513896.98,0), 'Restricted Fund balance - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(513896.98),0), GREATEST(513896.98,0), 'Restricted Fund balance - PNB Tondo, Mla. 360199100018/ 160710023312 - Aurelio, Eliseo and Leoncio', v_book, 'ACCOUNTING', 'JEV-19904010-0004', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090005', '1-99-04-010-2005', 'Restricted Fund - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0005', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo', ABS(4187242.57), ABS(4187242.57), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0005')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2005', GREATEST(4187242.57,0), GREATEST(-(4187242.57),0), 'Restricted Fund balance - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2005', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(4187242.57,0), GREATEST(-(4187242.57),0), 'Restricted Fund balance - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo', v_book, 'ACCOUNTING', 'JEV-19904010-0005', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(4187242.57),0), GREATEST(4187242.57,0), 'Restricted Fund balance - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(4187242.57),0), GREATEST(4187242.57,0), 'Restricted Fund balance - PNB Tondo, Mla. 360100900015/ 160710018293 - Sanchez, Guillermo', v_book, 'ACCOUNTING', 'JEV-19904010-0005', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090006', '1-99-04-010-2006', 'Restricted Fund - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0006', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.', ABS(1045825.27), ABS(1045825.27), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0006')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2006', GREATEST(1045825.27,0), GREATEST(-(1045825.27),0), 'Restricted Fund balance - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2006', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1045825.27,0), GREATEST(-(1045825.27),0), 'Restricted Fund balance - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.', v_book, 'ACCOUNTING', 'JEV-19904010-0006', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1045825.27),0), GREATEST(1045825.27,0), 'Restricted Fund balance - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1045825.27),0), GREATEST(1045825.27,0), 'Restricted Fund balance - PNB Tondo, Mla. 360198900017/ 160710023301 - Tecson, Jose B. et. al.', v_book, 'ACCOUNTING', 'JEV-19904010-0006', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090007') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090007', '1-99-04-010-2007', 'Restricted Fund - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0007', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De', ABS(179035.16), ABS(179035.16), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0007')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2007', GREATEST(179035.16,0), GREATEST(-(179035.16),0), 'Restricted Fund balance - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2007', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(179035.16,0), GREATEST(-(179035.16),0), 'Restricted Fund balance - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De', v_book, 'ACCOUNTING', 'JEV-19904010-0007', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(179035.16),0), GREATEST(179035.16,0), 'Restricted Fund balance - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(179035.16),0), GREATEST(179035.16,0), 'Restricted Fund balance - PNB Tondo, Mla. 360101400018/ 160710018338 - Tiongco, Marciana Feliz Vda. De', v_book, 'ACCOUNTING', 'JEV-19904010-0007', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090008') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090008', '1-99-04-010-2008', 'Restricted Fund - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0008', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura', ABS(10731.21), ABS(10731.21), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0008')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2008', GREATEST(10731.21,0), GREATEST(-(10731.21),0), 'Restricted Fund balance - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2008', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(10731.21,0), GREATEST(-(10731.21),0), 'Restricted Fund balance - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura', v_book, 'ACCOUNTING', 'JEV-19904010-0008', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(10731.21),0), GREATEST(10731.21,0), 'Restricted Fund balance - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(10731.21),0), GREATEST(10731.21,0), 'Restricted Fund balance - PNB Quezon City 389801900019/ 108310014244 - Alano, Maura', v_book, 'ACCOUNTING', 'JEV-19904010-0008', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090009') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090009', '1-99-04-010-2009', 'Restricted Fund - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0009', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.', ABS(3515.53), ABS(3515.53), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0009')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2009', GREATEST(3515.53,0), GREATEST(-(3515.53),0), 'Restricted Fund balance - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2009', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3515.53,0), GREATEST(-(3515.53),0), 'Restricted Fund balance - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.', v_book, 'ACCOUNTING', 'JEV-19904010-0009', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3515.53),0), GREATEST(3515.53,0), 'Restricted Fund balance - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3515.53),0), GREATEST(3515.53,0), 'Restricted Fund balance - PNB Quezon City 389764600017/ 108310012668 - Alcantara, Gonzalo M.', v_book, 'ACCOUNTING', 'JEV-19904010-0009', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090010') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090010', '1-99-04-010-2010', 'Restricted Fund - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0010', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.', ABS(66815.06), ABS(66815.06), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0010')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2010', GREATEST(66815.06,0), GREATEST(-(66815.06),0), 'Restricted Fund balance - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2010', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(66815.06,0), GREATEST(-(66815.06),0), 'Restricted Fund balance - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.', v_book, 'ACCOUNTING', 'JEV-19904010-0010', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(66815.06),0), GREATEST(66815.06,0), 'Restricted Fund balance - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(66815.06),0), GREATEST(66815.06,0), 'Restricted Fund balance - PNB Quezon City 389776900017/ 108310013186 - Almorin, Jose D.', v_book, 'ACCOUNTING', 'JEV-19904010-0010', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090011') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090011', '1-99-04-010-2011', 'Restricted Fund - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0011', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio', ABS(8443.31), ABS(8443.31), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0011')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2011', GREATEST(8443.31,0), GREATEST(-(8443.31),0), 'Restricted Fund balance - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2011', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(8443.31,0), GREATEST(-(8443.31),0), 'Restricted Fund balance - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio', v_book, 'ACCOUNTING', 'JEV-19904010-0011', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(8443.31),0), GREATEST(8443.31,0), 'Restricted Fund balance - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(8443.31),0), GREATEST(8443.31,0), 'Restricted Fund balance - PNB Quezon City 389678900012/ 108310009192 - Ambayec, Antonio', v_book, 'ACCOUNTING', 'JEV-19904010-0011', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090012') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090012', '1-99-04-010-2012', 'Restricted Fund - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0012', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando', ABS(65897.99), ABS(65897.99), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0012')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2012', GREATEST(65897.99,0), GREATEST(-(65897.99),0), 'Restricted Fund balance - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2012', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(65897.99,0), GREATEST(-(65897.99),0), 'Restricted Fund balance - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando', v_book, 'ACCOUNTING', 'JEV-19904010-0012', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(65897.99),0), GREATEST(65897.99,0), 'Restricted Fund balance - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(65897.99),0), GREATEST(65897.99,0), 'Restricted Fund balance - PNB Quezon City 389814500014/ 108310014840 - Angeles, Fernando', v_book, 'ACCOUNTING', 'JEV-19904010-0012', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090013') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090013', '1-99-04-010-2013', 'Restricted Fund - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0013', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna', ABS(382936.28), ABS(382936.28), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0013')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2013', GREATEST(382936.28,0), GREATEST(-(382936.28),0), 'Restricted Fund balance - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2013', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(382936.28,0), GREATEST(-(382936.28),0), 'Restricted Fund balance - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna', v_book, 'ACCOUNTING', 'JEV-19904010-0013', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(382936.28),0), GREATEST(382936.28,0), 'Restricted Fund balance - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(382936.28),0), GREATEST(382936.28,0), 'Restricted Fund balance - PNB Quezon City 389687200013/ 108310009507 - Bagong Barrio - Cabrera Luna', v_book, 'ACCOUNTING', 'JEV-19904010-0013', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090014') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090014', '1-99-04-010-2014', 'Restricted Fund - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0014', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto', ABS(67090.72), ABS(67090.72), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0014')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2014', GREATEST(67090.72,0), GREATEST(-(67090.72),0), 'Restricted Fund balance - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2014', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(67090.72,0), GREATEST(-(67090.72),0), 'Restricted Fund balance - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto', v_book, 'ACCOUNTING', 'JEV-19904010-0014', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(67090.72),0), GREATEST(67090.72,0), 'Restricted Fund balance - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(67090.72),0), GREATEST(67090.72,0), 'Restricted Fund balance - PNB Quezon City 389817000013/ 108310014929 - Barcelona, Norberto', v_book, 'ACCOUNTING', 'JEV-19904010-0014', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090015') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090015', '1-99-04-010-2015', 'Restricted Fund - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0015', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.', ABS(11326.01), ABS(11326.01), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0015')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2015', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2015', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.', v_book, 'ACCOUNTING', 'JEV-19904010-0015', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389693100019/ 108310009686 - Barranda, Nelson A.', v_book, 'ACCOUNTING', 'JEV-19904010-0015', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090016') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090016', '1-99-04-010-2016', 'Restricted Fund - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0016', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al', ABS(3277.03), ABS(3277.03), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0016')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2016', GREATEST(3277.03,0), GREATEST(-(3277.03),0), 'Restricted Fund balance - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2016', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3277.03,0), GREATEST(-(3277.03),0), 'Restricted Fund balance - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al', v_book, 'ACCOUNTING', 'JEV-19904010-0016', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3277.03),0), GREATEST(3277.03,0), 'Restricted Fund balance - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3277.03),0), GREATEST(3277.03,0), 'Restricted Fund balance - PNB Quezon City 389826300014/ 108310015212 - Barrio Suba, Paoay- Marina Adaza, et al', v_book, 'ACCOUNTING', 'JEV-19904010-0016', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090017') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090017', '1-99-04-010-2017', 'Restricted Fund - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0017', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.', ABS(66387.5), ABS(66387.5), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0017')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2017', GREATEST(66387.5,0), GREATEST(-(66387.5),0), 'Restricted Fund balance - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2017', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(66387.5,0), GREATEST(-(66387.5),0), 'Restricted Fund balance - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.', v_book, 'ACCOUNTING', 'JEV-19904010-0017', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(66387.5),0), GREATEST(66387.5,0), 'Restricted Fund balance - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(66387.5),0), GREATEST(66387.5,0), 'Restricted Fund balance - PNB Quezon City 389802000016/ 108310014255 - Dauan, Maxima E.', v_book, 'ACCOUNTING', 'JEV-19904010-0017', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090018') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090018', '1-99-04-010-2018', 'Restricted Fund - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0018', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano', ABS(8744.97), ABS(8744.97), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0018')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2018', GREATEST(8744.97,0), GREATEST(-(8744.97),0), 'Restricted Fund balance - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2018', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(8744.97,0), GREATEST(-(8744.97),0), 'Restricted Fund balance - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano', v_book, 'ACCOUNTING', 'JEV-19904010-0018', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(8744.97),0), GREATEST(8744.97,0), 'Restricted Fund balance - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(8744.97),0), GREATEST(8744.97,0), 'Restricted Fund balance - PNB Quezon City 389662700014/ 108310008348 - Deboma, Cresenciano', v_book, 'ACCOUNTING', 'JEV-19904010-0018', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090019') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090019', '1-99-04-010-2019', 'Restricted Fund - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0019', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente', ABS(96407.45), ABS(96407.45), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0019')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2019', GREATEST(96407.45,0), GREATEST(-(96407.45),0), 'Restricted Fund balance - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2019', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(96407.45,0), GREATEST(-(96407.45),0), 'Restricted Fund balance - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente', v_book, 'ACCOUNTING', 'JEV-19904010-0019', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(96407.45),0), GREATEST(96407.45,0), 'Restricted Fund balance - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(96407.45),0), GREATEST(96407.45,0), 'Restricted Fund balance - PNB Quezon City 389813800013/ 108310014783 - Dy, Vicente', v_book, 'ACCOUNTING', 'JEV-19904010-0019', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090020') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090020', '1-99-04-010-2020', 'Restricted Fund - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0020', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.', ABS(11413.86), ABS(11413.86), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0020')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2020', GREATEST(11413.86,0), GREATEST(-(11413.86),0), 'Restricted Fund balance - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2020', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11413.86,0), GREATEST(-(11413.86),0), 'Restricted Fund balance - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.', v_book, 'ACCOUNTING', 'JEV-19904010-0020', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11413.86),0), GREATEST(11413.86,0), 'Restricted Fund balance - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11413.86),0), GREATEST(11413.86,0), 'Restricted Fund balance - PNB Quezon City 389663000019/ 108310008371 - Eban, Lorenzo V.', v_book, 'ACCOUNTING', 'JEV-19904010-0020', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090021') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090021', '1-99-04-010-2021', 'Restricted Fund - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0021', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.', ABS(66990.97), ABS(66990.97), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0021')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2021', GREATEST(66990.97,0), GREATEST(-(66990.97),0), 'Restricted Fund balance - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2021', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(66990.97,0), GREATEST(-(66990.97),0), 'Restricted Fund balance - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.', v_book, 'ACCOUNTING', 'JEV-19904010-0021', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(66990.97),0), GREATEST(66990.97,0), 'Restricted Fund balance - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(66990.97),0), GREATEST(66990.97,0), 'Restricted Fund balance - PNB Quezon City 389663200017/ 108310008393 - Gonzales, Leodoveco C.', v_book, 'ACCOUNTING', 'JEV-19904010-0021', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090022') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090022', '1-99-04-010-2022', 'Restricted Fund - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0022', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.', ABS(11326.01), ABS(11326.01), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0022')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2022', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2022', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.', v_book, 'ACCOUNTING', 'JEV-19904010-0022', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389776300013/ 108310013164 - Jimenez, Solomon O.', v_book, 'ACCOUNTING', 'JEV-19904010-0022', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090023') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090023', '1-99-04-010-2023', 'Restricted Fund - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0023', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila', ABS(217758.06), ABS(217758.06), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0023')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2023', GREATEST(217758.06,0), GREATEST(-(217758.06),0), 'Restricted Fund balance - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2023', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(217758.06,0), GREATEST(-(217758.06),0), 'Restricted Fund balance - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila', v_book, 'ACCOUNTING', 'JEV-19904010-0023', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(217758.06),0), GREATEST(217758.06,0), 'Restricted Fund balance - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(217758.06),0), GREATEST(217758.06,0), 'Restricted Fund balance - PNB Quezon City 389662500016/ 108310008337 - Juan Luna & Pavia Streets, Tondo, Manila', v_book, 'ACCOUNTING', 'JEV-19904010-0023', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090024') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090024', '1-99-04-010-2024', 'Restricted Fund - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0024', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles', ABS(1903426.89), ABS(1903426.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0024')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2024', GREATEST(1903426.89,0), GREATEST(-(1903426.89),0), 'Restricted Fund balance - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2024', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1903426.89,0), GREATEST(-(1903426.89),0), 'Restricted Fund balance - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles', v_book, 'ACCOUNTING', 'JEV-19904010-0024', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1903426.89),0), GREATEST(1903426.89,0), 'Restricted Fund balance - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1903426.89),0), GREATEST(1903426.89,0), 'Restricted Fund balance - PNB Quezon City 389713900017/ 108310014794 - Karangalan Village- Celso delos Angeles', v_book, 'ACCOUNTING', 'JEV-19904010-0024', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090025') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090025', '1-99-04-010-2025', 'Restricted Fund - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0025', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss', ABS(194469.15), ABS(194469.15), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0025')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2025', GREATEST(194469.15,0), GREATEST(-(194469.15),0), 'Restricted Fund balance - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2025', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(194469.15,0), GREATEST(-(194469.15),0), 'Restricted Fund balance - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss', v_book, 'ACCOUNTING', 'JEV-19904010-0025', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(194469.15),0), GREATEST(194469.15,0), 'Restricted Fund balance - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(194469.15),0), GREATEST(194469.15,0), 'Restricted Fund balance - PNB Quezon City 389814700012/ 108310014851 - Leveriza Urban Bliss', v_book, 'ACCOUNTING', 'JEV-19904010-0025', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090026') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090026', '1-99-04-010-2026', 'Restricted Fund - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0026', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.', ABS(65326.06), ABS(65326.06), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0026')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2026', GREATEST(65326.06,0), GREATEST(-(65326.06),0), 'Restricted Fund balance - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2026', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(65326.06,0), GREATEST(-(65326.06),0), 'Restricted Fund balance - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.', v_book, 'ACCOUNTING', 'JEV-19904010-0026', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(65326.06),0), GREATEST(65326.06,0), 'Restricted Fund balance - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(65326.06),0), GREATEST(65326.06,0), 'Restricted Fund balance - PNB Quezon City 389796400011/ 108310014064 - Manaois, Salvador C.', v_book, 'ACCOUNTING', 'JEV-19904010-0026', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090027') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090027', '1-99-04-010-2027', 'Restricted Fund - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0027', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.', ABS(69380.62), ABS(69380.62), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0027')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2027', GREATEST(69380.62,0), GREATEST(-(69380.62),0), 'Restricted Fund balance - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2027', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(69380.62,0), GREATEST(-(69380.62),0), 'Restricted Fund balance - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.', v_book, 'ACCOUNTING', 'JEV-19904010-0027', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(69380.62),0), GREATEST(69380.62,0), 'Restricted Fund balance - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(69380.62),0), GREATEST(69380.62,0), 'Restricted Fund balance - PNB Quezon City 389801700011/ 108310014222 - Matta, Margarita P.', v_book, 'ACCOUNTING', 'JEV-19904010-0027', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090028') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090028', '1-99-04-010-2028', 'Restricted Fund - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0028', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.', ABS(69799.99), ABS(69799.99), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0028')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2028', GREATEST(69799.99,0), GREATEST(-(69799.99),0), 'Restricted Fund balance - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2028', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(69799.99,0), GREATEST(-(69799.99),0), 'Restricted Fund balance - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.', v_book, 'ACCOUNTING', 'JEV-19904010-0028', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(69799.99),0), GREATEST(69799.99,0), 'Restricted Fund balance - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(69799.99),0), GREATEST(69799.99,0), 'Restricted Fund balance - PNB Quezon City 389663100013/ 108310008382 - Ojeda, Melanio A.', v_book, 'ACCOUNTING', 'JEV-19904010-0028', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090029') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090029', '1-99-04-010-2029', 'Restricted Fund - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0029', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.', ABS(6745.07), ABS(6745.07), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0029')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2029', GREATEST(6745.07,0), GREATEST(-(6745.07),0), 'Restricted Fund balance - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2029', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6745.07,0), GREATEST(-(6745.07),0), 'Restricted Fund balance - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.', v_book, 'ACCOUNTING', 'JEV-19904010-0029', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6745.07),0), GREATEST(6745.07,0), 'Restricted Fund balance - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6745.07),0), GREATEST(6745.07,0), 'Restricted Fund balance - PNB Quezon City 389662800018/ 108310008359 - Ortiz, Felipe T.', v_book, 'ACCOUNTING', 'JEV-19904010-0029', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090030') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090030', '1-99-04-010-2030', 'Restricted Fund - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0030', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.', ABS(65969.63), ABS(65969.63), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0030')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2030', GREATEST(65969.63,0), GREATEST(-(65969.63),0), 'Restricted Fund balance - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2030', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(65969.63,0), GREATEST(-(65969.63),0), 'Restricted Fund balance - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.', v_book, 'ACCOUNTING', 'JEV-19904010-0030', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(65969.63),0), GREATEST(65969.63,0), 'Restricted Fund balance - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(65969.63),0), GREATEST(65969.63,0), 'Restricted Fund balance - PNB Quezon City 389663400015/ 108310008416 - Perez, Ambrosio R.', v_book, 'ACCOUNTING', 'JEV-19904010-0030', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090031') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090031', '1-99-04-010-2031', 'Restricted Fund - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0031', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.', ABS(65760.05), ABS(65760.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0031')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2031', GREATEST(65760.05,0), GREATEST(-(65760.05),0), 'Restricted Fund balance - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2031', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(65760.05,0), GREATEST(-(65760.05),0), 'Restricted Fund balance - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.', v_book, 'ACCOUNTING', 'JEV-19904010-0031', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(65760.05),0), GREATEST(65760.05,0), 'Restricted Fund balance - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(65760.05),0), GREATEST(65760.05,0), 'Restricted Fund balance - PNB Quezon City 389814100018/ 108310014817 - Perez, Daniel G.', v_book, 'ACCOUNTING', 'JEV-19904010-0031', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090032') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090032', '1-99-04-010-2032', 'Restricted Fund - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0032', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De', ABS(68448.96), ABS(68448.96), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0032')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2032', GREATEST(68448.96,0), GREATEST(-(68448.96),0), 'Restricted Fund balance - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2032', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(68448.96,0), GREATEST(-(68448.96),0), 'Restricted Fund balance - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De', v_book, 'ACCOUNTING', 'JEV-19904010-0032', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(68448.96),0), GREATEST(68448.96,0), 'Restricted Fund balance - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(68448.96),0), GREATEST(68448.96,0), 'Restricted Fund balance - PNB Quezon City 389733700012/ 108310011320 - Quiambao, Amparo Vda. De', v_book, 'ACCOUNTING', 'JEV-19904010-0032', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090033') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090033', '1-99-04-010-2033', 'Restricted Fund - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0033', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.', ABS(9622.59), ABS(9622.59), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0033')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2033', GREATEST(9622.59,0), GREATEST(-(9622.59),0), 'Restricted Fund balance - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2033', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(9622.59,0), GREATEST(-(9622.59),0), 'Restricted Fund balance - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.', v_book, 'ACCOUNTING', 'JEV-19904010-0033', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(9622.59),0), GREATEST(9622.59,0), 'Restricted Fund balance - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(9622.59),0), GREATEST(9622.59,0), 'Restricted Fund balance - PNB Quezon City 389762100011/ 108310012589 - Rabe, German R.', v_book, 'ACCOUNTING', 'JEV-19904010-0033', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090034') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090034', '1-99-04-010-2034', 'Restricted Fund - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0034', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.', ABS(11326.01), ABS(11326.01), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0034')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2034', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2034', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11326.01,0), GREATEST(-(11326.01),0), 'Restricted Fund balance - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.', v_book, 'ACCOUNTING', 'JEV-19904010-0034', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11326.01),0), GREATEST(11326.01,0), 'Restricted Fund balance - PNB Quezon City 389843100011/ 108310015863 - Reyes, Dominador E.', v_book, 'ACCOUNTING', 'JEV-19904010-0034', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090035') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090035', '1-99-04-010-2035', 'Restricted Fund - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0035', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix', ABS(64821.41), ABS(64821.41), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0035')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2035', GREATEST(64821.41,0), GREATEST(-(64821.41),0), 'Restricted Fund balance - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2035', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(64821.41,0), GREATEST(-(64821.41),0), 'Restricted Fund balance - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix', v_book, 'ACCOUNTING', 'JEV-19904010-0035', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(64821.41),0), GREATEST(64821.41,0), 'Restricted Fund balance - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(64821.41),0), GREATEST(64821.41,0), 'Restricted Fund balance - PNB Quezon City 389814400010/ 108310014839 - Roga, Felix', v_book, 'ACCOUNTING', 'JEV-19904010-0035', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090036') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090036', '1-99-04-010-2036', 'Restricted Fund - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0036', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.', ABS(62470.23), ABS(62470.23), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0036')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2036', GREATEST(62470.23,0), GREATEST(-(62470.23),0), 'Restricted Fund balance - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2036', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(62470.23,0), GREATEST(-(62470.23),0), 'Restricted Fund balance - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.', v_book, 'ACCOUNTING', 'JEV-19904010-0036', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(62470.23),0), GREATEST(62470.23,0), 'Restricted Fund balance - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(62470.23),0), GREATEST(62470.23,0), 'Restricted Fund balance - PNB Quezon City 389662900012/ 108310008360 - Rosales, Cornelio P.', v_book, 'ACCOUNTING', 'JEV-19904010-0036', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090037') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090037', '1-99-04-010-2037', 'Restricted Fund - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0037', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.', ABS(13601018.73), ABS(13601018.73), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0037')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2037', GREATEST(13601018.73,0), GREATEST(-(13601018.73),0), 'Restricted Fund balance - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2037', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(13601018.73,0), GREATEST(-(13601018.73),0), 'Restricted Fund balance - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.', v_book, 'ACCOUNTING', 'JEV-19904010-0037', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(13601018.73),0), GREATEST(13601018.73,0), 'Restricted Fund balance - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(13601018.73),0), GREATEST(13601018.73,0), 'Restricted Fund balance - PNB Quezon City 389814000014/ 108310014806 - Tiongson, Patricia L.', v_book, 'ACCOUNTING', 'JEV-19904010-0037', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090038') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090038', '1-99-04-010-2038', 'Restricted Fund - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0038', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.', ABS(11363.81), ABS(11363.81), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0038')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2038', GREATEST(11363.81,0), GREATEST(-(11363.81),0), 'Restricted Fund balance - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2038', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11363.81,0), GREATEST(-(11363.81),0), 'Restricted Fund balance - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.', v_book, 'ACCOUNTING', 'JEV-19904010-0038', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11363.81),0), GREATEST(11363.81,0), 'Restricted Fund balance - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11363.81),0), GREATEST(11363.81,0), 'Restricted Fund balance - PNB Quezon City 389678200014/ 108310009136 - Torregrosa, Angustia B.', v_book, 'ACCOUNTING', 'JEV-19904010-0038', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090039') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090039', '1-99-04-010-2039', 'Restricted Fund - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0039', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.', ABS(11385.7), ABS(11385.7), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0039')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2039', GREATEST(11385.7,0), GREATEST(-(11385.7),0), 'Restricted Fund balance - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2039', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11385.7,0), GREATEST(-(11385.7),0), 'Restricted Fund balance - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.', v_book, 'ACCOUNTING', 'JEV-19904010-0039', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11385.7),0), GREATEST(11385.7,0), 'Restricted Fund balance - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11385.7),0), GREATEST(11385.7,0), 'Restricted Fund balance - PNB Quezon City 389663300011/ 108310008405 - Vinluan, Silvestre T.', v_book, 'ACCOUNTING', 'JEV-19904010-0039', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090040') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090040', '1-99-04-010-2040', 'Restricted Fund - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0040', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin', ABS(123519.7), ABS(123519.7), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0040')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2040', GREATEST(123519.7,0), GREATEST(-(123519.7),0), 'Restricted Fund balance - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2040', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(123519.7,0), GREATEST(-(123519.7),0), 'Restricted Fund balance - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin', v_book, 'ACCOUNTING', 'JEV-19904010-0040', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(123519.7),0), GREATEST(123519.7,0), 'Restricted Fund balance - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(123519.7),0), GREATEST(123519.7,0), 'Restricted Fund balance - PNB Quezon City 389664400018/ 108310008450 - Yuseco, Joaquin', v_book, 'ACCOUNTING', 'JEV-19904010-0040', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090041') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090041', '1-99-04-010-2041', 'Restricted Fund - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0041', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.', ABS(114088.3), ABS(114088.3), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0041')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2041', GREATEST(114088.3,0), GREATEST(-(114088.3),0), 'Restricted Fund balance - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2041', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(114088.3,0), GREATEST(-(114088.3),0), 'Restricted Fund balance - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.', v_book, 'ACCOUNTING', 'JEV-19904010-0041', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(114088.3),0), GREATEST(114088.3,0), 'Restricted Fund balance - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(114088.3),0), GREATEST(114088.3,0), 'Restricted Fund balance - PNB Quezon City 389811900011/ 108310014716 - Zaballera, Socorro N./ Reyes, Marina Z.', v_book, 'ACCOUNTING', 'JEV-19904010-0041', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090042') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090042', '1-99-04-010-2042', 'Restricted Fund - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0042', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al', ABS(9793227.56), ABS(9793227.56), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0042')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2042', GREATEST(9793227.56,0), GREATEST(-(9793227.56),0), 'Restricted Fund balance - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2042', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(9793227.56,0), GREATEST(-(9793227.56),0), 'Restricted Fund balance - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al', v_book, 'ACCOUNTING', 'JEV-19904010-0042', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(9793227.56),0), GREATEST(9793227.56,0), 'Restricted Fund balance - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(9793227.56),0), GREATEST(9793227.56,0), 'Restricted Fund balance - PNB Quezon City 3902497406000015/0110836000011603 - Defendant/ heirs of Patricia Tiongson et al', v_book, 'ACCOUNTING', 'JEV-19904010-0042', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090043') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090043', '1-99-04-010-2043', 'Restricted Fund - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0043', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano', ABS(1735.45), ABS(1735.45), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0043')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2043', GREATEST(1735.45,0), GREATEST(-(1735.45),0), 'Restricted Fund balance - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2043', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1735.45,0), GREATEST(-(1735.45),0), 'Restricted Fund balance - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano', v_book, 'ACCOUNTING', 'JEV-19904010-0043', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1735.45),0), GREATEST(1735.45,0), 'Restricted Fund balance - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1735.45),0), GREATEST(1735.45,0), 'Restricted Fund balance - PNB Cavite 205251900017/ 242810008360 - Alegre, Graciano', v_book, 'ACCOUNTING', 'JEV-19904010-0043', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090044') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090044', '1-99-04-010-2044', 'Restricted Fund - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0044', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De', ABS(86840.28), ABS(86840.28), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0044')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2044', GREATEST(86840.28,0), GREATEST(-(86840.28),0), 'Restricted Fund balance - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2044', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(86840.28,0), GREATEST(-(86840.28),0), 'Restricted Fund balance - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De', v_book, 'ACCOUNTING', 'JEV-19904010-0044', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(86840.28),0), GREATEST(86840.28,0), 'Restricted Fund balance - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(86840.28),0), GREATEST(86840.28,0), 'Restricted Fund balance - PNB Cavite 205142100015/ 242810001767 - Alindog, Genoveva Vda De', v_book, 'ACCOUNTING', 'JEV-19904010-0044', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090045') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090045', '1-99-04-010-2045', 'Restricted Fund - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0045', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al', ABS(200582.27), ABS(200582.27), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0045')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2045', GREATEST(200582.27,0), GREATEST(-(200582.27),0), 'Restricted Fund balance - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2045', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(200582.27,0), GREATEST(-(200582.27),0), 'Restricted Fund balance - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al', v_book, 'ACCOUNTING', 'JEV-19904010-0045', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(200582.27),0), GREATEST(200582.27,0), 'Restricted Fund balance - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(200582.27),0), GREATEST(200582.27,0), 'Restricted Fund balance - PNB Cavite 205252100018/ 242810008382 - Alvaran, Sotelo et al', v_book, 'ACCOUNTING', 'JEV-19904010-0045', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090046') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090046', '1-99-04-010-2046', 'Restricted Fund - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0046', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano', ABS(1847.74), ABS(1847.74), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0046')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2046', GREATEST(1847.74,0), GREATEST(-(1847.74),0), 'Restricted Fund balance - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2046', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1847.74,0), GREATEST(-(1847.74),0), 'Restricted Fund balance - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano', v_book, 'ACCOUNTING', 'JEV-19904010-0046', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1847.74),0), GREATEST(1847.74,0), 'Restricted Fund balance - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1847.74),0), GREATEST(1847.74,0), 'Restricted Fund balance - PNB Cavite 205251600015/ 242810008337 - Austria, Luciano', v_book, 'ACCOUNTING', 'JEV-19904010-0046', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090047') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090047', '1-99-04-010-2047', 'Restricted Fund - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0047', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion', ABS(1105.44), ABS(1105.44), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0047')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2047', GREATEST(1105.44,0), GREATEST(-(1105.44),0), 'Restricted Fund balance - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2047', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1105.44,0), GREATEST(-(1105.44),0), 'Restricted Fund balance - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion', v_book, 'ACCOUNTING', 'JEV-19904010-0047', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1105.44),0), GREATEST(1105.44,0), 'Restricted Fund balance - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1105.44),0), GREATEST(1105.44,0), 'Restricted Fund balance - PNB Cavite 205251800013/ 242810008359 - Campos, Adoracion', v_book, 'ACCOUNTING', 'JEV-19904010-0047', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090048') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090048', '1-99-04-010-2048', 'Restricted Fund - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0048', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia', ABS(2305.67), ABS(2305.67), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0048')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2048', GREATEST(2305.67,0), GREATEST(-(2305.67),0), 'Restricted Fund balance - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2048', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2305.67,0), GREATEST(-(2305.67),0), 'Restricted Fund balance - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia', v_book, 'ACCOUNTING', 'JEV-19904010-0048', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2305.67),0), GREATEST(2305.67,0), 'Restricted Fund balance - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2305.67),0), GREATEST(2305.67,0), 'Restricted Fund balance - PNB Cavite 205141900014/ 242810001745 - Gadat, Leticia', v_book, 'ACCOUNTING', 'JEV-19904010-0048', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090049') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090049', '1-99-04-010-2049', 'Restricted Fund - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0049', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia', ABS(234.56), ABS(234.56), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0049')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2049', GREATEST(234.56,0), GREATEST(-(234.56),0), 'Restricted Fund balance - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2049', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(234.56,0), GREATEST(-(234.56),0), 'Restricted Fund balance - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia', v_book, 'ACCOUNTING', 'JEV-19904010-0049', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(234.56),0), GREATEST(234.56,0), 'Restricted Fund balance - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(234.56),0), GREATEST(234.56,0), 'Restricted Fund balance - PNB Cavite 205142400025/ 242810001790 - Gadat, Leticia', v_book, 'ACCOUNTING', 'JEV-19904010-0049', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090050') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090050', '1-99-04-010-2050', 'Restricted Fund - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0050', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe', ABS(30002.41), ABS(30002.41), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0050')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2050', GREATEST(30002.41,0), GREATEST(-(30002.41),0), 'Restricted Fund balance - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2050', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30002.41,0), GREATEST(-(30002.41),0), 'Restricted Fund balance - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe', v_book, 'ACCOUNTING', 'JEV-19904010-0050', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30002.41),0), GREATEST(30002.41,0), 'Restricted Fund balance - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30002.41),0), GREATEST(30002.41,0), 'Restricted Fund balance - PNB Cavite 205142300013/ 242810001789 - Ilano, Felipe', v_book, 'ACCOUNTING', 'JEV-19904010-0050', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090051') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090051', '1-99-04-010-2051', 'Restricted Fund - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0051', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia', ABS(694.6), ABS(694.6), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0051')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2051', GREATEST(694.6,0), GREATEST(-(694.6),0), 'Restricted Fund balance - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2051', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(694.6,0), GREATEST(-(694.6),0), 'Restricted Fund balance - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia', v_book, 'ACCOUNTING', 'JEV-19904010-0051', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(694.6),0), GREATEST(694.6,0), 'Restricted Fund balance - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(694.6),0), GREATEST(694.6,0), 'Restricted Fund balance - PNB Cavite 205142000011/ 242810001756 - Poblete, Julia', v_book, 'ACCOUNTING', 'JEV-19904010-0051', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090052') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090052', '1-99-04-010-2052', 'Restricted Fund - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0052', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De', ABS(9487.8), ABS(9487.8), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0052')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2052', GREATEST(9487.8,0), GREATEST(-(9487.8),0), 'Restricted Fund balance - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2052', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(9487.8,0), GREATEST(-(9487.8),0), 'Restricted Fund balance - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De', v_book, 'ACCOUNTING', 'JEV-19904010-0052', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(9487.8),0), GREATEST(9487.8,0), 'Restricted Fund balance - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(9487.8),0), GREATEST(9487.8,0), 'Restricted Fund balance - PNB Cavite 205142200019/ 242810001778 - Quiroz, Esperanza Vda De', v_book, 'ACCOUNTING', 'JEV-19904010-0052', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090053') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090053', '1-99-04-010-2053', 'Restricted Fund - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0053', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina', ABS(1736.35), ABS(1736.35), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0053')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2053', GREATEST(1736.35,0), GREATEST(-(1736.35),0), 'Restricted Fund balance - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2053', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1736.35,0), GREATEST(-(1736.35),0), 'Restricted Fund balance - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina', v_book, 'ACCOUNTING', 'JEV-19904010-0053', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1736.35),0), GREATEST(1736.35,0), 'Restricted Fund balance - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1736.35),0), GREATEST(1736.35,0), 'Restricted Fund balance - PNB Cavite 205252000014/ 242810008371 - Ramirez, Marcelina', v_book, 'ACCOUNTING', 'JEV-19904010-0053', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090054') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090054', '1-99-04-010-2054', 'Restricted Fund - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0054', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia', ABS(1847.73), ABS(1847.73), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0054')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2054', GREATEST(1847.73,0), GREATEST(-(1847.73),0), 'Restricted Fund balance - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2054', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1847.73,0), GREATEST(-(1847.73),0), 'Restricted Fund balance - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia', v_book, 'ACCOUNTING', 'JEV-19904010-0054', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1847.73),0), GREATEST(1847.73,0), 'Restricted Fund balance - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1847.73),0), GREATEST(1847.73,0), 'Restricted Fund balance - PNB Cavite 205251700019/ 242810008348 - Sarno, Julia', v_book, 'ACCOUNTING', 'JEV-19904010-0054', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090055') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090055', '1-99-04-010-2055', 'Restricted Fund - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0055', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.', ABS(2702757.79), ABS(2702757.79), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0055')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2055', GREATEST(2702757.79,0), GREATEST(-(2702757.79),0), 'Restricted Fund balance - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2055', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2702757.79,0), GREATEST(-(2702757.79),0), 'Restricted Fund balance - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.', v_book, 'ACCOUNTING', 'JEV-19904010-0055', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2702757.79),0), GREATEST(2702757.79,0), 'Restricted Fund balance - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2702757.79),0), GREATEST(2702757.79,0), 'Restricted Fund balance - PNB Bacolod City 280564500019/ 307710021348 - A C Yulo/ Espinosa, Josephine T.', v_book, 'ACCOUNTING', 'JEV-19904010-0055', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090056') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090056', '1-99-04-010-2056', 'Restricted Fund - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0056', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab', ABS(36708.66), ABS(36708.66), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0056')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2056', GREATEST(36708.66,0), GREATEST(-(36708.66),0), 'Restricted Fund balance - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2056', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(36708.66,0), GREATEST(-(36708.66),0), 'Restricted Fund balance - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab', v_book, 'ACCOUNTING', 'JEV-19904010-0056', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(36708.66),0), GREATEST(36708.66,0), 'Restricted Fund balance - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(36708.66),0), GREATEST(36708.66,0), 'Restricted Fund balance - PNB Jolo Sulu 360346300019/ 160710031579 - Bo Tan Estates/ RP Inter Agency Task Force for Rehab', v_book, 'ACCOUNTING', 'JEV-19904010-0056', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090057') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090057', '1-99-04-010-2057', 'Restricted Fund - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0057', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy', ABS(191.07), ABS(191.07), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0057')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2057', GREATEST(191.07,0), GREATEST(-(191.07),0), 'Restricted Fund balance - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2057', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(191.07,0), GREATEST(-(191.07),0), 'Restricted Fund balance - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy', v_book, 'ACCOUNTING', 'JEV-19904010-0057', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(191.07),0), GREATEST(191.07,0), 'Restricted Fund balance - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(191.07),0), GREATEST(191.07,0), 'Restricted Fund balance - PNB Palo, Leyte 389834500018 - Palo Housing Project- Vicente Dy', v_book, 'ACCOUNTING', 'JEV-19904010-0057', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090058') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090058', '1-99-04-010-2058', 'Restricted Fund - PNB Tacloban City 480.511004.5/ 314010012185 - San Jose Tacloban', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090059') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090059', '1-99-04-010-2059', 'Restricted Fund - PNB Quezon City 0110836000010466 - Grace Park Subdivision', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0059', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 0110836000010466 - Grace Park Subdivision', ABS(592505.92), ABS(592505.92), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0059')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2059', GREATEST(592505.92,0), GREATEST(-(592505.92),0), 'Restricted Fund balance - PNB Quezon City 0110836000010466 - Grace Park Subdivision') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2059', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(592505.92,0), GREATEST(-(592505.92),0), 'Restricted Fund balance - PNB Quezon City 0110836000010466 - Grace Park Subdivision', v_book, 'ACCOUNTING', 'JEV-19904010-0059', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(592505.92),0), GREATEST(592505.92,0), 'Restricted Fund balance - PNB Quezon City 0110836000010466 - Grace Park Subdivision') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(592505.92),0), GREATEST(592505.92,0), 'Restricted Fund balance - PNB Quezon City 0110836000010466 - Grace Park Subdivision', v_book, 'ACCOUNTING', 'JEV-19904010-0059', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090060') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090060', '1-99-04-010-2060', 'Restricted Fund - PNB Quezon City 0110836000011467 - Tambunting et al', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0060', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PNB Quezon City 0110836000011467 - Tambunting et al', ABS(6553052.5), ABS(6553052.5), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0060')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2060', GREATEST(6553052.5,0), GREATEST(-(6553052.5),0), 'Restricted Fund balance - PNB Quezon City 0110836000011467 - Tambunting et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2060', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6553052.5,0), GREATEST(-(6553052.5),0), 'Restricted Fund balance - PNB Quezon City 0110836000011467 - Tambunting et al', v_book, 'ACCOUNTING', 'JEV-19904010-0060', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6553052.5),0), GREATEST(6553052.5,0), 'Restricted Fund balance - PNB Quezon City 0110836000011467 - Tambunting et al') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6553052.5),0), GREATEST(6553052.5,0), 'Restricted Fund balance - PNB Quezon City 0110836000011467 - Tambunting et al', v_book, 'ACCOUNTING', 'JEV-19904010-0060', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090061') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090061', '1-99-04-010-2061', 'Restricted Fund - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0061', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000', ABS(302328003.98), ABS(302328003.98), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0061')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2061', GREATEST(302328003.98,0), GREATEST(-(302328003.98),0), 'Restricted Fund balance - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2061', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(302328003.98,0), GREATEST(-(302328003.98),0), 'Restricted Fund balance - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0061', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(302328003.98),0), GREATEST(302328003.98,0), 'Restricted Fund balance - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(302328003.98),0), GREATEST(302328003.98,0), 'Restricted Fund balance - LBP Diliman CA# 0701.1650.20 - NHA Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0061', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090062') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090062', '1-99-04-010-2062', 'Restricted Fund - LBP Diliman CA# 0701.8036.63 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090063') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090063', '1-99-04-010-2063', 'Restricted Fund - LBP Diliman CA# 0701.8036.71 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090064') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090064', '1-99-04-010-2064', 'Restricted Fund - LBP Diliman CA# 0701.8036.80 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090065') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090065', '1-99-04-010-2065', 'Restricted Fund - LBP Diliman CA# 0701.8036.98 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090066') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090066', '1-99-04-010-2066', 'Restricted Fund - LBP Diliman CA# 0701.8037.01 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090067') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090067', '1-99-04-010-2067', 'Restricted Fund - LBP Diliman CA# 0701.8038.17 - Presidential Social Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090068') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090068', '1-99-04-010-2068', 'Restricted Fund - LBP Diliman CA# 0701.8039.49 - Presidential Social Fund', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090069') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090069', '1-99-04-010-2069', 'Restricted Fund - LBP Diliman SA# 0701.8038.84 - Laguindingan', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090070') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090070', '1-99-04-010-2070', 'Restricted Fund - LBP Diliman SA# 0701.8055.69 - Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090071') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090071', '1-99-04-010-2071', 'Restricted Fund - LBP Diliman SA# 0701.8058.44 - Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090072') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090072', '1-99-04-010-2072', 'Restricted Fund - LBP Diliman SA# 0701.8058.52 - Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090073') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090073', '1-99-04-010-2073', 'Restricted Fund - LBP Diliman SA# 0701.8058.60 - Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090074') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090074', '1-99-04-010-2074', 'Restricted Fund - LBP Diliman SA# 0701.8059.09 - Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090075') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090075', '1-99-04-010-2075', 'Restricted Fund - LBP QC Circle SA# 0701.1537.58 - NHA FAO Marawi City- RRRP', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090076') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090076', '1-99-04-010-2076', 'Restricted Fund - LBP QC Circle SA# 0701.1537.66 - NHA FAO Marawi City- RRRP', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090077') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090077', '1-99-04-010-2077', 'Restricted Fund - LBP QC Circle SA# 0701.1537.74 - NHA FAO Marawi City- RRRP', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090078') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090078', '1-99-04-010-2078', 'Restricted Fund - LBP QC Circle SA# 0701.1537.82 - NHA FAO Marawi City- RRRP', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090079') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090079', '1-99-04-010-2079', 'Restricted Fund - DBP Main Office CA# 405.038568.160 - NHA FAO Socialized Housing Program', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090080') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090080', '1-99-04-010-2080', 'Restricted Fund - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0080', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV', ABS(2478.11), ABS(2478.11), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0080')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2080', GREATEST(2478.11,0), GREATEST(-(2478.11),0), 'Restricted Fund balance - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2080', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2478.11,0), GREATEST(-(2478.11),0), 'Restricted Fund balance - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV', v_book, 'ACCOUNTING', 'JEV-19904010-0080', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2478.11),0), GREATEST(2478.11,0), 'Restricted Fund balance - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2478.11),0), GREATEST(2478.11,0), 'Restricted Fund balance - LBP CA# 0702.1087.05 - NHA FAO PNR- SLH Project COE - Region IV', v_book, 'ACCOUNTING', 'JEV-19904010-0080', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090081') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090081', '1-99-04-010-2081', 'Restricted Fund - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0081', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV', ABS(31171.83), ABS(31171.83), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0081')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2081', GREATEST(31171.83,0), GREATEST(-(31171.83),0), 'Restricted Fund balance - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2081', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(31171.83,0), GREATEST(-(31171.83),0), 'Restricted Fund balance - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV', v_book, 'ACCOUNTING', 'JEV-19904010-0081', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(31171.83),0), GREATEST(31171.83,0), 'Restricted Fund balance - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(31171.83),0), GREATEST(31171.83,0), 'Restricted Fund balance - LBP CA# 0702.1088.88 - NHA FAO PNR- SLH Project Capital Outlay Fund Region IV', v_book, 'ACCOUNTING', 'JEV-19904010-0081', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090082') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090082', '1-99-04-010-2082', 'Restricted Fund - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0082', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V', ABS(30090.89), ABS(30090.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0082')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2082', GREATEST(30090.89,0), GREATEST(-(30090.89),0), 'Restricted Fund balance - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2082', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30090.89,0), GREATEST(-(30090.89),0), 'Restricted Fund balance - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V', v_book, 'ACCOUNTING', 'JEV-19904010-0082', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30090.89),0), GREATEST(30090.89,0), 'Restricted Fund balance - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30090.89),0), GREATEST(30090.89,0), 'Restricted Fund balance - LBP CA# 3762.1027.99 - NHA FAO PNR- SLH Project COE - Region V', v_book, 'ACCOUNTING', 'JEV-19904010-0082', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090083') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090083', '1-99-04-010-2083', 'Restricted Fund - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0083', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex', ABS(30086.23), ABS(30086.23), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0083')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2083', GREATEST(30086.23,0), GREATEST(-(30086.23),0), 'Restricted Fund balance - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2083', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30086.23,0), GREATEST(-(30086.23),0), 'Restricted Fund balance - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex', v_book, 'ACCOUNTING', 'JEV-19904010-0083', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30086.23),0), GREATEST(30086.23,0), 'Restricted Fund balance - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30086.23),0), GREATEST(30086.23,0), 'Restricted Fund balance - LBP CA# 0702.1085.27 - NHA FAO North-South Commuter Railway-Advances for Opex', v_book, 'ACCOUNTING', 'JEV-19904010-0083', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090084') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090084', '1-99-04-010-2084', 'Restricted Fund - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0084', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE', ABS(30009.9), ABS(30009.9), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0084')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2084', GREATEST(30009.9,0), GREATEST(-(30009.9),0), 'Restricted Fund balance - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2084', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30009.9,0), GREATEST(-(30009.9),0), 'Restricted Fund balance - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0084', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30009.9),0), GREATEST(30009.9,0), 'Restricted Fund balance - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30009.9),0), GREATEST(30009.9,0), 'Restricted Fund balance - LBP CA# 0702.1088.70 - DPWH- Katipunan COE MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0084', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090085') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090085', '1-99-04-010-2085', 'Restricted Fund - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0085', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE', ABS(30013.89), ABS(30013.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0085')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2085', GREATEST(30013.89,0), GREATEST(-(30013.89),0), 'Restricted Fund balance - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2085', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30013.89,0), GREATEST(-(30013.89),0), 'Restricted Fund balance - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0085', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30013.89),0), GREATEST(30013.89,0), 'Restricted Fund balance - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30013.89),0), GREATEST(30013.89,0), 'Restricted Fund balance - LBP CA# 0702.1146.08 - NHA FAO NTR Project COE/ MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0085', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090086') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090086', '1-99-04-010-2086', 'Restricted Fund - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0086', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE', ABS(30000.0), ABS(30000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0086')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2086', GREATEST(30000.0,0), GREATEST(-(30000.0),0), 'Restricted Fund balance - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2086', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30000.0,0), GREATEST(-(30000.0),0), 'Restricted Fund balance - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0086', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30000.0),0), GREATEST(30000.0,0), 'Restricted Fund balance - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30000.0),0), GREATEST(30000.0,0), 'Restricted Fund balance - LBP CA# 0272.1090.44 - NHA FAO Bonifacio East JV- COE/ MOOE', v_book, 'ACCOUNTING', 'JEV-19904010-0086', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090087') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090087', '1-99-04-010-2087', 'Restricted Fund - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0087', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project', ABS(10481554.58), ABS(10481554.58), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0087')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2087', GREATEST(10481554.58,0), GREATEST(-(10481554.58),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2087', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(10481554.58,0), GREATEST(-(10481554.58),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0087', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(10481554.58),0), GREATEST(10481554.58,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(10481554.58),0), GREATEST(10481554.58,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000363.001 - NHA FAO Northrail Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0087', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090088') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090088', '1-99-04-010-2088', 'Restricted Fund - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0088', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission', ABS(2438937.38), ABS(2438937.38), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0088')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2088', GREATEST(2438937.38,0), GREATEST(-(2438937.38),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2088', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2438937.38,0), GREATEST(-(2438937.38),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0088', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2438937.38),0), GREATEST(2438937.38,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2438937.38),0), GREATEST(2438937.38,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000372.001 - NHA FAO Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0088', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090089') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090089', '1-99-04-010-2089', 'Restricted Fund - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0089', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program', ABS(6100477.0), ABS(6100477.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0089')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2089', GREATEST(6100477.0,0), GREATEST(-(6100477.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2089', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6100477.0,0), GREATEST(-(6100477.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0089', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6100477.0),0), GREATEST(6100477.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6100477.0),0), GREATEST(6100477.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000377.001 - NHA FAO Employees CHM Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0089', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090090') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090090', '1-99-04-010-2090', 'Restricted Fund - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0090', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund', ABS(1689104.25), ABS(1689104.25), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0090')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2090', GREATEST(1689104.25,0), GREATEST(-(1689104.25),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2090', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1689104.25,0), GREATEST(-(1689104.25),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0090', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1689104.25),0), GREATEST(1689104.25,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1689104.25),0), GREATEST(1689104.25,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000382.001 - NHA FAO Baclaran Tambo Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0090', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090091') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090091', '1-99-04-010-2091', 'Restricted Fund - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0091', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund', ABS(7406848.05), ABS(7406848.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0091')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2091', GREATEST(7406848.05,0), GREATEST(-(7406848.05),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2091', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(7406848.05,0), GREATEST(-(7406848.05),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0091', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(7406848.05),0), GREATEST(7406848.05,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(7406848.05),0), GREATEST(7406848.05,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000383.001 - NHA FAO CAA Ph3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0091', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090092') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090092', '1-99-04-010-2092', 'Restricted Fund - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0092', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan', ABS(853910.01), ABS(853910.01), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0092')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2092', GREATEST(853910.01,0), GREATEST(-(853910.01),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2092', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(853910.01,0), GREATEST(-(853910.01),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan', v_book, 'ACCOUNTING', 'JEV-19904010-0092', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(853910.01),0), GREATEST(853910.01,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(853910.01),0), GREATEST(853910.01,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000384.001 - NHA FAO Dormitory Apartment Loan', v_book, 'ACCOUNTING', 'JEV-19904010-0092', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090093') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090093', '1-99-04-010-2093', 'Restricted Fund - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0093', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program', ABS(8831156.81), ABS(8831156.81), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0093')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2093', GREATEST(8831156.81,0), GREATEST(-(8831156.81),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2093', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(8831156.81,0), GREATEST(-(8831156.81),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program', v_book, 'ACCOUNTING', 'JEV-19904010-0093', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(8831156.81),0), GREATEST(8831156.81,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(8831156.81),0), GREATEST(8831156.81,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000386.001 - NHA FAO Pabahay 2000 Program', v_book, 'ACCOUNTING', 'JEV-19904010-0093', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090094') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090094', '1-99-04-010-2094', 'Restricted Fund - PVB Diliman CA# 0037.000416.001 - NHA FAO Various RHP', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090095') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090095', '1-99-04-010-2095', 'Restricted Fund - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0095', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project', ABS(785096.63), ABS(785096.63), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0095')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2095', GREATEST(785096.63,0), GREATEST(-(785096.63),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2095', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(785096.63,0), GREATEST(-(785096.63),0), 'Restricted Fund balance - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project', v_book, 'ACCOUNTING', 'JEV-19904010-0095', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(785096.63),0), GREATEST(785096.63,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(785096.63),0), GREATEST(785096.63,0), 'Restricted Fund balance - PVB Diliman CA# 0037.000428.001 - NHA FAO NLEX Project', v_book, 'ACCOUNTING', 'JEV-19904010-0095', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090096') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090096', '1-99-04-010-2096', 'Restricted Fund - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0096', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program', ABS(1057894.75), ABS(1057894.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0096')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2096', GREATEST(1057894.75,0), GREATEST(-(1057894.75),0), 'Restricted Fund balance - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2096', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1057894.75,0), GREATEST(-(1057894.75),0), 'Restricted Fund balance - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program', v_book, 'ACCOUNTING', 'JEV-19904010-0096', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1057894.75),0), GREATEST(1057894.75,0), 'Restricted Fund balance - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1057894.75),0), GREATEST(1057894.75,0), 'Restricted Fund balance - PVB Diliman CA# 0037.002644.001 - NHA FAO House of Rep. Housing Program', v_book, 'ACCOUNTING', 'JEV-19904010-0096', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090097') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090097', '1-99-04-010-2097', 'Restricted Fund - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0097', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program', ABS(14997063.21), ABS(14997063.21), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0097')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2097', GREATEST(14997063.21,0), GREATEST(-(14997063.21),0), 'Restricted Fund balance - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2097', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(14997063.21,0), GREATEST(-(14997063.21),0), 'Restricted Fund balance - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program', v_book, 'ACCOUNTING', 'JEV-19904010-0097', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(14997063.21),0), GREATEST(14997063.21,0), 'Restricted Fund balance - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(14997063.21),0), GREATEST(14997063.21,0), 'Restricted Fund balance - PVB Diliman CA# 0037.005524.001 - NHA Southrail Development Program', v_book, 'ACCOUNTING', 'JEV-19904010-0097', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090098') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090098', '1-99-04-010-2098', 'Restricted Fund - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0098', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation', ABS(2885762.12), ABS(2885762.12), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0098')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2098', GREATEST(2885762.12,0), GREATEST(-(2885762.12),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2098', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2885762.12,0), GREATEST(-(2885762.12),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation', v_book, 'ACCOUNTING', 'JEV-19904010-0098', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2885762.12),0), GREATEST(2885762.12,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2885762.12),0), GREATEST(2885762.12,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006255.001 - NHA FAO North Triangle Relocation', v_book, 'ACCOUNTING', 'JEV-19904010-0098', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090099') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090099', '1-99-04-010-2099', 'Restricted Fund - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0099', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF', ABS(395892.0), ABS(395892.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0099')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2099', GREATEST(395892.0,0), GREATEST(-(395892.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2099', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(395892.0,0), GREATEST(-(395892.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF', v_book, 'ACCOUNTING', 'JEV-19904010-0099', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(395892.0),0), GREATEST(395892.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(395892.0),0), GREATEST(395892.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006872.001 - NHA FAO Villa Barbara Socialized HPF', v_book, 'ACCOUNTING', 'JEV-19904010-0099', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090100') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090100', '1-99-04-010-2100', 'Restricted Fund - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0100', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF', ABS(3573794.86), ABS(3573794.86), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0100')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2100', GREATEST(3573794.86,0), GREATEST(-(3573794.86),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2100', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3573794.86,0), GREATEST(-(3573794.86),0), 'Restricted Fund balance - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF', v_book, 'ACCOUNTING', 'JEV-19904010-0100', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3573794.86),0), GREATEST(3573794.86,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3573794.86),0), GREATEST(3573794.86,0), 'Restricted Fund balance - PVB Diliman CA# 0037.006960.001 - NHA FAO Centennial Village Condo PF', v_book, 'ACCOUNTING', 'JEV-19904010-0100', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090101') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090101', '1-99-04-010-2101', 'Restricted Fund - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0101', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project', ABS(6976824.37), ABS(6976824.37), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0101')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2101', GREATEST(6976824.37,0), GREATEST(-(6976824.37),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2101', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6976824.37,0), GREATEST(-(6976824.37),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0101', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6976824.37),0), GREATEST(6976824.37,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6976824.37),0), GREATEST(6976824.37,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007461.001 - NHA FAO AFP/PNP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0101', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090102') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090102', '1-99-04-010-2102', 'Restricted Fund - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0102', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project', ABS(1679479.07), ABS(1679479.07), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0102')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2102', GREATEST(1679479.07,0), GREATEST(-(1679479.07),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2102', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1679479.07,0), GREATEST(-(1679479.07),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0102', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1679479.07),0), GREATEST(1679479.07,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1679479.07),0), GREATEST(1679479.07,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007815.001 - NHA PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0102', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090103') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090103', '1-99-04-010-2103', 'Restricted Fund - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0103', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project', ABS(1118162.82), ABS(1118162.82), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0103')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2103', GREATEST(1118162.82,0), GREATEST(-(1118162.82),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2103', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1118162.82,0), GREATEST(-(1118162.82),0), 'Restricted Fund balance - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0103', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1118162.82),0), GREATEST(1118162.82,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1118162.82),0), GREATEST(1118162.82,0), 'Restricted Fund balance - PVB Diliman CA# 0037.007816.001 - NHA PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0103', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090104') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090104', '1-99-04-010-2104', 'Restricted Fund - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0104', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund', ABS(16768.93), ABS(16768.93), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0104')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2104', GREATEST(16768.93,0), GREATEST(-(16768.93),0), 'Restricted Fund balance - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2104', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(16768.93,0), GREATEST(-(16768.93),0), 'Restricted Fund balance - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0104', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(16768.93),0), GREATEST(16768.93,0), 'Restricted Fund balance - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(16768.93),0), GREATEST(16768.93,0), 'Restricted Fund balance - PVB Diliman CA# 0037.008027.001 - NHA FAO BCDA Relocation/Resetttlement Proj Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0104', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090105') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090105', '1-99-04-010-2105', 'Restricted Fund - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0105', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project', ABS(3837111.68), ABS(3837111.68), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0105')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2105', GREATEST(3837111.68,0), GREATEST(-(3837111.68),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2105', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3837111.68,0), GREATEST(-(3837111.68),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project', v_book, 'ACCOUNTING', 'JEV-19904010-0105', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3837111.68),0), GREATEST(3837111.68,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3837111.68),0), GREATEST(3837111.68,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000897.100 - NHA FAO EPF Bagong Silang Resettlement Project', v_book, 'ACCOUNTING', 'JEV-19904010-0105', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090106') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090106', '1-99-04-010-2106', 'Restricted Fund - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0106', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project', ABS(783357.94), ABS(783357.94), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0106')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2106', GREATEST(783357.94,0), GREATEST(-(783357.94),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2106', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(783357.94,0), GREATEST(-(783357.94),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project', v_book, 'ACCOUNTING', 'JEV-19904010-0106', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(783357.94),0), GREATEST(783357.94,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(783357.94),0), GREATEST(783357.94,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000898.100 - NHA FAO EPF Bagong Barrio Project', v_book, 'ACCOUNTING', 'JEV-19904010-0106', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090107') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090107', '1-99-04-010-2107', 'Restricted Fund - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0107', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project', ABS(608152.5), ABS(608152.5), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0107')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2107', GREATEST(608152.5,0), GREATEST(-(608152.5),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2107', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(608152.5,0), GREATEST(-(608152.5),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project', v_book, 'ACCOUNTING', 'JEV-19904010-0107', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(608152.5),0), GREATEST(608152.5,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(608152.5),0), GREATEST(608152.5,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000899.100 - NHA FAO EPF Maharlika Village Project', v_book, 'ACCOUNTING', 'JEV-19904010-0107', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090108') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090108', '1-99-04-010-2108', 'Restricted Fund - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0108', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project', ABS(1587695.01), ABS(1587695.01), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0108')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2108', GREATEST(1587695.01,0), GREATEST(-(1587695.01),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2108', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1587695.01,0), GREATEST(-(1587695.01),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project', v_book, 'ACCOUNTING', 'JEV-19904010-0108', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1587695.01),0), GREATEST(1587695.01,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1587695.01),0), GREATEST(1587695.01,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000900.100 - NHA FAO EPF Tondo/Vitas Project', v_book, 'ACCOUNTING', 'JEV-19904010-0108', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090109') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090109', '1-99-04-010-2109', 'Restricted Fund - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0109', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project', ABS(1657309.2), ABS(1657309.2), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0109')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2109', GREATEST(1657309.2,0), GREATEST(-(1657309.2),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2109', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1657309.2,0), GREATEST(-(1657309.2),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project', v_book, 'ACCOUNTING', 'JEV-19904010-0109', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1657309.2),0), GREATEST(1657309.2,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1657309.2),0), GREATEST(1657309.2,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000901.100 - NHA FAO EPF Dagat- Dagatan Project', v_book, 'ACCOUNTING', 'JEV-19904010-0109', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090110') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090110', '1-99-04-010-2110', 'Restricted Fund - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0110', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector', ABS(1892106.69), ABS(1892106.69), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0110')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2110', GREATEST(1892106.69,0), GREATEST(-(1892106.69),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2110', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1892106.69,0), GREATEST(-(1892106.69),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector', v_book, 'ACCOUNTING', 'JEV-19904010-0110', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1892106.69),0), GREATEST(1892106.69,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1892106.69),0), GREATEST(1892106.69,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000902.100 - NHA FAO EPF District IV South Sector', v_book, 'ACCOUNTING', 'JEV-19904010-0110', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090111') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090111', '1-99-04-010-2111', 'Restricted Fund - PVB Diliman SA# 0037.000904.100 - NHA FAO District I', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0111', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000904.100 - NHA FAO District I', ABS(2251763.16), ABS(2251763.16), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0111')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2111', GREATEST(2251763.16,0), GREATEST(-(2251763.16),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000904.100 - NHA FAO District I') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2111', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2251763.16,0), GREATEST(-(2251763.16),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000904.100 - NHA FAO District I', v_book, 'ACCOUNTING', 'JEV-19904010-0111', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2251763.16),0), GREATEST(2251763.16,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000904.100 - NHA FAO District I') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2251763.16),0), GREATEST(2251763.16,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000904.100 - NHA FAO District I', v_book, 'ACCOUNTING', 'JEV-19904010-0111', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090112') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090112', '1-99-04-010-2112', 'Restricted Fund - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0112', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector', ABS(985464.72), ABS(985464.72), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0112')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2112', GREATEST(985464.72,0), GREATEST(-(985464.72),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2112', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(985464.72,0), GREATEST(-(985464.72),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector', v_book, 'ACCOUNTING', 'JEV-19904010-0112', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(985464.72),0), GREATEST(985464.72,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(985464.72),0), GREATEST(985464.72,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000905.100 - NHA FAO District III East Sector', v_book, 'ACCOUNTING', 'JEV-19904010-0112', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090113') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090113', '1-99-04-010-2113', 'Restricted Fund - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0113', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.', ABS(3886687.18), ABS(3886687.18), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0113')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2113', GREATEST(3886687.18,0), GREATEST(-(3886687.18),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2113', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3886687.18,0), GREATEST(-(3886687.18),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0113', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3886687.18),0), GREATEST(3886687.18,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3886687.18),0), GREATEST(3886687.18,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000906.100 - NHA FAO EPF North Triangle Devt. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0113', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090114') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090114', '1-99-04-010-2114', 'Restricted Fund - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0114', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.', ABS(557811.58), ABS(557811.58), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0114')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2114', GREATEST(557811.58,0), GREATEST(-(557811.58),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2114', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(557811.58,0), GREATEST(-(557811.58),0), 'Restricted Fund balance - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0114', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(557811.58),0), GREATEST(557811.58,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(557811.58),0), GREATEST(557811.58,0), 'Restricted Fund balance - PVB Diliman SA# 0037.000907.100 - NHA FAO EPF Bagong Nayon Res. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0114', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090115') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090115', '1-99-04-010-2115', 'Restricted Fund - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0115', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project', ABS(567127.0), ABS(567127.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0115')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2115', GREATEST(567127.0,0), GREATEST(-(567127.0),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2115', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(567127.0,0), GREATEST(-(567127.0),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0115', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(567127.0),0), GREATEST(567127.0,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(567127.0),0), GREATEST(567127.0,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001242.100 - NHA EPF Towerville Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0115', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090116') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090116', '1-99-04-010-2116', 'Restricted Fund - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0116', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.', ABS(70875830.46), ABS(70875830.46), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0116')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2116', GREATEST(70875830.46,0), GREATEST(-(70875830.46),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2116', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(70875830.46,0), GREATEST(-(70875830.46),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0116', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(70875830.46),0), GREATEST(70875830.46,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(70875830.46),0), GREATEST(70875830.46,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001243.100 - NHA EPF Smokey Mountain Rehab. Proj.', v_book, 'ACCOUNTING', 'JEV-19904010-0116', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090117') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090117', '1-99-04-010-2117', 'Restricted Fund - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0117', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project', ABS(617272.11), ABS(617272.11), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0117')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2117', GREATEST(617272.11,0), GREATEST(-(617272.11),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2117', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(617272.11,0), GREATEST(-(617272.11),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project', v_book, 'ACCOUNTING', 'JEV-19904010-0117', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(617272.11),0), GREATEST(617272.11,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(617272.11),0), GREATEST(617272.11,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001253.100 - NHA EPF Kasiglahan Village Project', v_book, 'ACCOUNTING', 'JEV-19904010-0117', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090118') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090118', '1-99-04-010-2118', 'Restricted Fund - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0118', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project', ABS(444119.27), ABS(444119.27), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0118')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2118', GREATEST(444119.27,0), GREATEST(-(444119.27),0), 'Restricted Fund balance - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2118', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(444119.27,0), GREATEST(-(444119.27),0), 'Restricted Fund balance - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0118', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(444119.27),0), GREATEST(444119.27,0), 'Restricted Fund balance - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(444119.27),0), GREATEST(444119.27,0), 'Restricted Fund balance - PVB Diliman SA# 0037.01254.100 - NHA EPF BSP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0118', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090119') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090119', '1-99-04-010-2119', 'Restricted Fund - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0119', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA', ABS(77946871.48), ABS(77946871.48), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0119')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2119', GREATEST(77946871.48,0), GREATEST(-(77946871.48),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2119', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(77946871.48,0), GREATEST(-(77946871.48),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA', v_book, 'ACCOUNTING', 'JEV-19904010-0119', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(77946871.48),0), GREATEST(77946871.48,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(77946871.48),0), GREATEST(77946871.48,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005694.100 - NHA EPF Northville - KAMANAVA', v_book, 'ACCOUNTING', 'JEV-19904010-0119', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090120') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090120', '1-99-04-010-2120', 'Restricted Fund - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0120', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project', ABS(3989062.65), ABS(3989062.65), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0120')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2120', GREATEST(3989062.65,0), GREATEST(-(3989062.65),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2120', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3989062.65,0), GREATEST(-(3989062.65),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project', v_book, 'ACCOUNTING', 'JEV-19904010-0120', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3989062.65),0), GREATEST(3989062.65,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3989062.65),0), GREATEST(3989062.65,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005723.100 - NHA EPF Bagong Silang Resettlement Project', v_book, 'ACCOUNTING', 'JEV-19904010-0120', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090121') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090121', '1-99-04-010-2121', 'Restricted Fund - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0121', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project', ABS(1149115.07), ABS(1149115.07), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0121')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2121', GREATEST(1149115.07,0), GREATEST(-(1149115.07),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2121', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1149115.07,0), GREATEST(-(1149115.07),0), 'Restricted Fund balance - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0121', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1149115.07),0), GREATEST(1149115.07,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1149115.07),0), GREATEST(1149115.07,0), 'Restricted Fund balance - PVB Diliman SA# 0037.005724.100 - NHA EPF Dagat- Dagatan Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0121', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090122') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090122', '1-99-04-010-2122', 'Restricted Fund - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0122', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission', ABS(1727194.17), ABS(1727194.17), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0122')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2122', GREATEST(1727194.17,0), GREATEST(-(1727194.17),0), 'Restricted Fund balance - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2122', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1727194.17,0), GREATEST(-(1727194.17),0), 'Restricted Fund balance - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0122', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1727194.17),0), GREATEST(1727194.17,0), 'Restricted Fund balance - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1727194.17),0), GREATEST(1727194.17,0), 'Restricted Fund balance - PVB Diliman SA# 0037.06545.100 - NHA FAO Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0122', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090123') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090123', '1-99-04-010-2123', 'Restricted Fund - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0123', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project', ABS(7518612.08), ABS(7518612.08), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0123')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2123', GREATEST(7518612.08,0), GREATEST(-(7518612.08),0), 'Restricted Fund balance - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2123', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(7518612.08,0), GREATEST(-(7518612.08),0), 'Restricted Fund balance - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0123', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(7518612.08),0), GREATEST(7518612.08,0), 'Restricted Fund balance - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(7518612.08),0), GREATEST(7518612.08,0), 'Restricted Fund balance - PVB Diliman SA# 0037.006730.100 - NHA FAO TRP Northrail Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0123', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090124') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090124', '1-99-04-010-2124', 'Restricted Fund - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0124', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project', ABS(6968912.75), ABS(6968912.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0124')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2124', GREATEST(6968912.75,0), GREATEST(-(6968912.75),0), 'Restricted Fund balance - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2124', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6968912.75,0), GREATEST(-(6968912.75),0), 'Restricted Fund balance - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project', v_book, 'ACCOUNTING', 'JEV-19904010-0124', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6968912.75),0), GREATEST(6968912.75,0), 'Restricted Fund balance - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6968912.75),0), GREATEST(6968912.75,0), 'Restricted Fund balance - PVB Diliman SA# 0037.007239.100 - NHA FAO Northville 2B Project', v_book, 'ACCOUNTING', 'JEV-19904010-0124', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090125') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090125', '1-99-04-010-2125', 'Restricted Fund - LBP CA# 0702.1053.82 - Northrail Development', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090126') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090126', '1-99-04-010-2126', 'Restricted Fund - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0126', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village', ABS(43265836.18), ABS(43265836.18), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0126')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2126', GREATEST(43265836.18,0), GREATEST(-(43265836.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2126', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(43265836.18,0), GREATEST(-(43265836.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village', v_book, 'ACCOUNTING', 'JEV-19904010-0126', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(43265836.18),0), GREATEST(43265836.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(43265836.18),0), GREATEST(43265836.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.70 - PEA Tropical Village', v_book, 'ACCOUNTING', 'JEV-19904010-0126', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090127') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090127', '1-99-04-010-2127', 'Restricted Fund - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0127', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan', ABS(90022374.15), ABS(90022374.15), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0127')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2127', GREATEST(90022374.15,0), GREATEST(-(90022374.15),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2127', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(90022374.15,0), GREATEST(-(90022374.15),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan', v_book, 'ACCOUNTING', 'JEV-19904010-0127', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(90022374.15),0), GREATEST(90022374.15,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(90022374.15),0), GREATEST(90022374.15,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1063.89 - PEA Bahay Katuparan', v_book, 'ACCOUNTING', 'JEV-19904010-0127', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090128') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090128', '1-99-04-010-2128', 'Restricted Fund - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0128', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor', ABS(40082707.86), ABS(40082707.86), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0128')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2128', GREATEST(40082707.86,0), GREATEST(-(40082707.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2128', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(40082707.86,0), GREATEST(-(40082707.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor', v_book, 'ACCOUNTING', 'JEV-19904010-0128', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(40082707.86),0), GREATEST(40082707.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(40082707.86),0), GREATEST(40082707.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1066.80 - PPA North Harbor', v_book, 'ACCOUNTING', 'JEV-19904010-0128', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090129') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090129', '1-99-04-010-2129', 'Restricted Fund - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0129', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund', ABS(199737358.63), ABS(199737358.63), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0129')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2129', GREATEST(199737358.63,0), GREATEST(-(199737358.63),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2129', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(199737358.63,0), GREATEST(-(199737358.63),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0129', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(199737358.63),0), GREATEST(199737358.63,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(199737358.63),0), GREATEST(199737358.63,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.69 - CAA P3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0129', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090130') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090130', '1-99-04-010-2130', 'Restricted Fund - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0130', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project', ABS(22980027.91), ABS(22980027.91), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0130')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2130', GREATEST(22980027.91,0), GREATEST(-(22980027.91),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2130', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(22980027.91,0), GREATEST(-(22980027.91),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project', v_book, 'ACCOUNTING', 'JEV-19904010-0130', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(22980027.91),0), GREATEST(22980027.91,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(22980027.91),0), GREATEST(22980027.91,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1068.77 - R-10 Widening Project', v_book, 'ACCOUNTING', 'JEV-19904010-0130', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090131') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090131', '1-99-04-010-2131', 'Restricted Fund - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0131', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana', ABS(21471806.89), ABS(21471806.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0131')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2131', GREATEST(21471806.89,0), GREATEST(-(21471806.89),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2131', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(21471806.89,0), GREATEST(-(21471806.89),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana', v_book, 'ACCOUNTING', 'JEV-19904010-0131', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21471806.89),0), GREATEST(21471806.89,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(21471806.89),0), GREATEST(21471806.89,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1069.90 - Bahay Masagana', v_book, 'ACCOUNTING', 'JEV-19904010-0131', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090132') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090132', '1-99-04-010-2132', 'Restricted Fund - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0132', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo', ABS(6580854.12), ABS(6580854.12), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0132')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2132', GREATEST(6580854.12,0), GREATEST(-(6580854.12),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2132', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6580854.12,0), GREATEST(-(6580854.12),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo', v_book, 'ACCOUNTING', 'JEV-19904010-0132', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6580854.12),0), GREATEST(6580854.12,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6580854.12),0), GREATEST(6580854.12,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.37 - Baclaran- Tambo', v_book, 'ACCOUNTING', 'JEV-19904010-0132', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090133') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090133', '1-99-04-010-2133', 'Restricted Fund - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0133', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000', ABS(51926294.2), ABS(51926294.2), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0133')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2133', GREATEST(51926294.2,0), GREATEST(-(51926294.2),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2133', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(51926294.2,0), GREATEST(-(51926294.2),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0133', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(51926294.2),0), GREATEST(51926294.2,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(51926294.2),0), GREATEST(51926294.2,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.45 - Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0133', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090134') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090134', '1-99-04-010-2134', 'Restricted Fund - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0134', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)', ABS(7095621.74), ABS(7095621.74), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0134')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2134', GREATEST(7095621.74,0), GREATEST(-(7095621.74),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2134', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(7095621.74,0), GREATEST(-(7095621.74),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)', v_book, 'ACCOUNTING', 'JEV-19904010-0134', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(7095621.74),0), GREATEST(7095621.74,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(7095621.74),0), GREATEST(7095621.74,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.61 - Villamor- Airmen''s (BCDA)', v_book, 'ACCOUNTING', 'JEV-19904010-0134', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090135') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090135', '1-99-04-010-2135', 'Restricted Fund - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0135', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund', ABS(19951041.05), ABS(19951041.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0135')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2135', GREATEST(19951041.05,0), GREATEST(-(19951041.05),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2135', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(19951041.05,0), GREATEST(-(19951041.05),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0135', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(19951041.05),0), GREATEST(19951041.05,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(19951041.05),0), GREATEST(19951041.05,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.88 - BCDA Relocation & Resettlement Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0135', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090136') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090136', '1-99-04-010-2136', 'Restricted Fund - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0136', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1', ABS(11559748.47), ABS(11559748.47), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0136')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2136', GREATEST(11559748.47,0), GREATEST(-(11559748.47),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2136', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(11559748.47,0), GREATEST(-(11559748.47),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1', v_book, 'ACCOUNTING', 'JEV-19904010-0136', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(11559748.47),0), GREATEST(11559748.47,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(11559748.47),0), GREATEST(11559748.47,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1072.96 - Pasig River Rehabilitation Commission 1', v_book, 'ACCOUNTING', 'JEV-19904010-0136', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090137') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090137', '1-99-04-010-2137', 'Restricted Fund - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0137', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission', ABS(103046238.38), ABS(103046238.38), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0137')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2137', GREATEST(103046238.38,0), GREATEST(-(103046238.38),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2137', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(103046238.38,0), GREATEST(-(103046238.38),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0137', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(103046238.38),0), GREATEST(103046238.38,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(103046238.38),0), GREATEST(103046238.38,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1073.00 - Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0137', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090138') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090138', '1-99-04-010-2138', 'Restricted Fund - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0138', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)', ABS(20668561.92), ABS(20668561.92), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0138')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2138', GREATEST(20668561.92,0), GREATEST(-(20668561.92),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2138', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(20668561.92,0), GREATEST(-(20668561.92),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)', v_book, 'ACCOUNTING', 'JEV-19904010-0138', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(20668561.92),0), GREATEST(20668561.92,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(20668561.92),0), GREATEST(20668561.92,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.07 - Clearing/ Relocation/ Resettlement of Informal Settler Families (ISF''s), Under-privileged and Homeless Citizenz (UHC''s) (CRRIUPHC)', v_book, 'ACCOUNTING', 'JEV-19904010-0138', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090139') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090139', '1-99-04-010-2139', 'Restricted Fund - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0139', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project', ABS(206297131.41), ABS(206297131.41), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0139')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2139', GREATEST(206297131.41,0), GREATEST(-(206297131.41),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2139', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(206297131.41,0), GREATEST(-(206297131.41),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project', v_book, 'ACCOUNTING', 'JEV-19904010-0139', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(206297131.41),0), GREATEST(206297131.41,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(206297131.41),0), GREATEST(206297131.41,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1074.15 - North Triangle Relocation & Joint Venture Project', v_book, 'ACCOUNTING', 'JEV-19904010-0139', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090140') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090140', '1-99-04-010-2140', 'Restricted Fund - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0140', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10', ABS(252910488.11), ABS(252910488.11), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0140')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2140', GREATEST(252910488.11,0), GREATEST(-(252910488.11),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2140', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(252910488.11,0), GREATEST(-(252910488.11),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10', v_book, 'ACCOUNTING', 'JEV-19904010-0140', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(252910488.11),0), GREATEST(252910488.11,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(252910488.11),0), GREATEST(252910488.11,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1075.55 - Harbor Link Project - Segment 10', v_book, 'ACCOUNTING', 'JEV-19904010-0140', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090141') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090141', '1-99-04-010-2141', 'Restricted Fund - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0141', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund', ABS(43856587.95), ABS(43856587.95), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0141')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2141', GREATEST(43856587.95,0), GREATEST(-(43856587.95),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2141', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(43856587.95,0), GREATEST(-(43856587.95),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0141', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(43856587.95),0), GREATEST(43856587.95,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(43856587.95),0), GREATEST(43856587.95,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.04 - Public Attorney''s Office (PAO) Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0141', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090142') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090142', '1-99-04-010-2142', 'Restricted Fund - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0142', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction', ABS(484551.33), ABS(484551.33), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0142')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2142', GREATEST(484551.33,0), GREATEST(-(484551.33),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2142', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(484551.33,0), GREATEST(-(484551.33),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction', v_book, 'ACCOUNTING', 'JEV-19904010-0142', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(484551.33),0), GREATEST(484551.33,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(484551.33),0), GREATEST(484551.33,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.63 - Marawi City Recovery Reconstruction', v_book, 'ACCOUNTING', 'JEV-19904010-0142', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090143') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090143', '1-99-04-010-2143', 'Restricted Fund - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0143', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C', ABS(1124753.58), ABS(1124753.58), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0143')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2143', GREATEST(1124753.58,0), GREATEST(-(1124753.58),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2143', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1124753.58,0), GREATEST(-(1124753.58),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C', v_book, 'ACCOUNTING', 'JEV-19904010-0143', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1124753.58),0), GREATEST(1124753.58,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1124753.58),0), GREATEST(1124753.58,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.71 - NHA FAO DPWH- Mindanao Avenue Extension Project Stage II-C', v_book, 'ACCOUNTING', 'JEV-19904010-0143', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090144') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090144', '1-99-04-010-2144', 'Restricted Fund - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0144', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road', ABS(38322515.67), ABS(38322515.67), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0144')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2144', GREATEST(38322515.67,0), GREATEST(-(38322515.67),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2144', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(38322515.67,0), GREATEST(-(38322515.67),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road', v_book, 'ACCOUNTING', 'JEV-19904010-0144', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(38322515.67),0), GREATEST(38322515.67,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(38322515.67),0), GREATEST(38322515.67,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1080.80 - NHA FAO DPWH-Widening of C3 Road', v_book, 'ACCOUNTING', 'JEV-19904010-0144', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090145') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090145', '1-99-04-010-2145', 'Restricted Fund - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0145', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program', ABS(16549790.86), ABS(16549790.86), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0145')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2145', GREATEST(16549790.86,0), GREATEST(-(16549790.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2145', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(16549790.86,0), GREATEST(-(16549790.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program', v_book, 'ACCOUNTING', 'JEV-19904010-0145', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(16549790.86),0), GREATEST(16549790.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(16549790.86),0), GREATEST(16549790.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.52 - NHA FAO APECO Resettlement Program', v_book, 'ACCOUNTING', 'JEV-19904010-0145', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090146') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090146', '1-99-04-010-2146', 'Restricted Fund - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0146', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project', ABS(100436869.1), ABS(100436869.1), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0146')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2146', GREATEST(100436869.1,0), GREATEST(-(100436869.1),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2146', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(100436869.1,0), GREATEST(-(100436869.1),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project', v_book, 'ACCOUNTING', 'JEV-19904010-0146', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(100436869.1),0), GREATEST(100436869.1,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(100436869.1),0), GREATEST(100436869.1,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.60 - NHA FAO NLEX-SLEX Connector Road Project', v_book, 'ACCOUNTING', 'JEV-19904010-0146', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090147') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090147', '1-99-04-010-2147', 'Restricted Fund - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0147', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', ABS(15629542.61), ABS(15629542.61), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0147')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2147', GREATEST(15629542.61,0), GREATEST(-(15629542.61),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2147', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(15629542.61,0), GREATEST(-(15629542.61),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', v_book, 'ACCOUNTING', 'JEV-19904010-0147', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(15629542.61),0), GREATEST(15629542.61,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(15629542.61),0), GREATEST(15629542.61,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1081.79 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', v_book, 'ACCOUNTING', 'JEV-19904010-0147', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090148') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090148', '1-99-04-010-2148', 'Restricted Fund - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0148', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project', ABS(1015946080.05), ABS(1015946080.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0148')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2148', GREATEST(1015946080.05,0), GREATEST(-(1015946080.05),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2148', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1015946080.05,0), GREATEST(-(1015946080.05),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0148', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1015946080.05),0), GREATEST(1015946080.05,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1015946080.05),0), GREATEST(1015946080.05,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.33 - NHA FAO North-South Commuter Railway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0148', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090149') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090149', '1-99-04-010-2149', 'Restricted Fund - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0149', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project', ABS(140874316.86), ABS(140874316.86), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0149')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2149', GREATEST(140874316.86,0), GREATEST(-(140874316.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2149', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(140874316.86,0), GREATEST(-(140874316.86),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project', v_book, 'ACCOUNTING', 'JEV-19904010-0149', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(140874316.86),0), GREATEST(140874316.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(140874316.86),0), GREATEST(140874316.86,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.76 - Tagging & Census Validation (TCV )- MRT 7 Project', v_book, 'ACCOUNTING', 'JEV-19904010-0149', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090150') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090150', '1-99-04-010-2150', 'Restricted Fund - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0150', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project', ABS(3300500.35), ABS(3300500.35), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0150')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2150', GREATEST(3300500.35,0), GREATEST(-(3300500.35),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2150', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3300500.35,0), GREATEST(-(3300500.35),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0150', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3300500.35),0), GREATEST(3300500.35,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3300500.35),0), GREATEST(3300500.35,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1082.84 - Bonifacio East Development Project', v_book, 'ACCOUNTING', 'JEV-19904010-0150', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090151') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090151', '1-99-04-010-2151', 'Restricted Fund - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0151', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project', ABS(6894954.78), ABS(6894954.78), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0151')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2151', GREATEST(6894954.78,0), GREATEST(-(6894954.78),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2151', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6894954.78,0), GREATEST(-(6894954.78),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0151', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6894954.78),0), GREATEST(6894954.78,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6894954.78),0), GREATEST(6894954.78,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1083.06 - NHA FAO Metro Manila Subway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0151', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090152') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090152', '1-99-04-010-2152', 'Restricted Fund - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0152', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran', ABS(106337761.16), ABS(106337761.16), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0152')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2152', GREATEST(106337761.16,0), GREATEST(-(106337761.16),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2152', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(106337761.16,0), GREATEST(-(106337761.16),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran', v_book, 'ACCOUNTING', 'JEV-19904010-0152', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(106337761.16),0), GREATEST(106337761.16,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(106337761.16),0), GREATEST(106337761.16,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.03 - NHA FAO Socio-Economic for Kapatiran', v_book, 'ACCOUNTING', 'JEV-19904010-0152', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090153') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090153', '1-99-04-010-2153', 'Restricted Fund - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0153', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project', ABS(55264962.18), ABS(55264962.18), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0153')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2153', GREATEST(55264962.18,0), GREATEST(-(55264962.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2153', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(55264962.18,0), GREATEST(-(55264962.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0153', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(55264962.18),0), GREATEST(55264962.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(55264962.18),0), GREATEST(55264962.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.46 - NHA FAO C-5 SouthLink Expressway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0153', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090154') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090154', '1-99-04-010-2154', 'Restricted Fund - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0154', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project', ABS(65541262.42), ABS(65541262.42), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0154')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2154', GREATEST(65541262.42,0), GREATEST(-(65541262.42),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2154', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(65541262.42,0), GREATEST(-(65541262.42),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project', v_book, 'ACCOUNTING', 'JEV-19904010-0154', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(65541262.42),0), GREATEST(65541262.42,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(65541262.42),0), GREATEST(65541262.42,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1084.62 - NHA FAO Relocation/ Resettlement of Families Affected by the Construction of Katipunan Extension Project', v_book, 'ACCOUNTING', 'JEV-19904010-0154', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090155') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090155', '1-99-04-010-2155', 'Restricted Fund - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0155', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project', ABS(1164033138.72), ABS(1164033138.72), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0155')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2155', GREATEST(1164033138.72,0), GREATEST(-(1164033138.72),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2155', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1164033138.72,0), GREATEST(-(1164033138.72),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project', v_book, 'ACCOUNTING', 'JEV-19904010-0155', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1164033138.72),0), GREATEST(1164033138.72,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1164033138.72),0), GREATEST(1164033138.72,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.78 - NHA FAO PNR South Long Haul Project', v_book, 'ACCOUNTING', 'JEV-19904010-0155', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090156') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090156', '1-99-04-010-2156', 'Restricted Fund - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0156', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX', ABS(1799588796.21), ABS(1799588796.21), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0156')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2156', GREATEST(1799588796.21,0), GREATEST(-(1799588796.21),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2156', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1799588796.21,0), GREATEST(-(1799588796.21),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX', v_book, 'ACCOUNTING', 'JEV-19904010-0156', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1799588796.21),0), GREATEST(1799588796.21,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1799588796.21),0), GREATEST(1799588796.21,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.86 - NHA FAO NSCR - EX', v_book, 'ACCOUNTING', 'JEV-19904010-0156', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090157') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090157', '1-99-04-010-2157', 'Restricted Fund - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0157', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV', ABS(3343584.67), ABS(3343584.67), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0157')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2157', GREATEST(3343584.67,0), GREATEST(-(3343584.67),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2157', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3343584.67,0), GREATEST(-(3343584.67),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV', v_book, 'ACCOUNTING', 'JEV-19904010-0157', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3343584.67),0), GREATEST(3343584.67,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3343584.67),0), GREATEST(3343584.67,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1085.94 - NHA FAO DENR Fund for TCV', v_book, 'ACCOUNTING', 'JEV-19904010-0157', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090158') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090158', '1-99-04-010-2158', 'Restricted Fund - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0158', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River', ABS(30509696.68), ABS(30509696.68), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0158')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2158', GREATEST(30509696.68,0), GREATEST(-(30509696.68),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2158', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(30509696.68,0), GREATEST(-(30509696.68),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River', v_book, 'ACCOUNTING', 'JEV-19904010-0158', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(30509696.68),0), GREATEST(30509696.68,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(30509696.68),0), GREATEST(30509696.68,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1086.32 - NHA FAO DPWH Pasig - Marikina River', v_book, 'ACCOUNTING', 'JEV-19904010-0158', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090159') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090159', '1-99-04-010-2159', 'Restricted Fund - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0159', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project', ABS(29236746.61), ABS(29236746.61), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0159')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2159', GREATEST(29236746.61,0), GREATEST(-(29236746.61),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2159', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(29236746.61,0), GREATEST(-(29236746.61),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project', v_book, 'ACCOUNTING', 'JEV-19904010-0159', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(29236746.61),0), GREATEST(29236746.61,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(29236746.61),0), GREATEST(29236746.61,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1089.42 - Relocation/ Resettlement of Families Affected by the Implementation of Cebu Bus Rapid Transit Project', v_book, 'ACCOUNTING', 'JEV-19904010-0159', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090160') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090160', '1-99-04-010-2160', 'Restricted Fund - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0160', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)', ABS(619.32), ABS(619.32), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0160')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2160', GREATEST(619.32,0), GREATEST(-(619.32),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2160', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(619.32,0), GREATEST(-(619.32),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)', v_book, 'ACCOUNTING', 'JEV-19904010-0160', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(619.32),0), GREATEST(619.32,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(619.32),0), GREATEST(619.32,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.60 - Premier Homes Project - MRH (PRTC II)', v_book, 'ACCOUNTING', 'JEV-19904010-0160', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090161') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090161', '1-99-04-010-2161', 'Restricted Fund - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0161', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program', ABS(272581.31), ABS(272581.31), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0161')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2161', GREATEST(272581.31,0), GREATEST(-(272581.31),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2161', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(272581.31,0), GREATEST(-(272581.31),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0161', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(272581.31),0), GREATEST(272581.31,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(272581.31),0), GREATEST(272581.31,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1090.78 - NHA FAO Dormitory and Apartment Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0161', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090162') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090162', '1-99-04-010-2162', 'Restricted Fund - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0162', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette', ABS(41872913.63), ABS(41872913.63), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0162')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2162', GREATEST(41872913.63,0), GREATEST(-(41872913.63),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2162', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(41872913.63,0), GREATEST(-(41872913.63),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette', v_book, 'ACCOUNTING', 'JEV-19904010-0162', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(41872913.63),0), GREATEST(41872913.63,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(41872913.63),0), GREATEST(41872913.63,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.76 - NHA FAO Emergency Housing Assistance Program (EHAP) for Families Affected by Typhoon Odette', v_book, 'ACCOUNTING', 'JEV-19904010-0162', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090163') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090163', '1-99-04-010-2163', 'Restricted Fund - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0163', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations', ABS(225264217.18), ABS(225264217.18), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0163')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2163', GREATEST(225264217.18,0), GREATEST(-(225264217.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2163', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(225264217.18,0), GREATEST(-(225264217.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations', v_book, 'ACCOUNTING', 'JEV-19904010-0163', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(225264217.18),0), GREATEST(225264217.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(225264217.18),0), GREATEST(225264217.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.84 - NHA FAO Relocation of ISFs Affected by the Rehabilitation & Upgrading and Construction of New Pumping Stations', v_book, 'ACCOUNTING', 'JEV-19904010-0163', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090164') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090164', '1-99-04-010-2164', 'Restricted Fund - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0164', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing', ABS(80063.74), ABS(80063.74), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0164')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2164', GREATEST(80063.74,0), GREATEST(-(80063.74),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2164', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(80063.74,0), GREATEST(-(80063.74),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing', v_book, 'ACCOUNTING', 'JEV-19904010-0164', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(80063.74),0), GREATEST(80063.74,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(80063.74),0), GREATEST(80063.74,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1142.92 - NHA FAO Villa Barbara Socialized Housing', v_book, 'ACCOUNTING', 'JEV-19904010-0164', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090165') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090165', '1-99-04-010-2165', 'Restricted Fund - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0165', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing', ABS(952520.84), ABS(952520.84), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0165')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2165', GREATEST(952520.84,0), GREATEST(-(952520.84),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2165', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(952520.84,0), GREATEST(-(952520.84),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing', v_book, 'ACCOUNTING', 'JEV-19904010-0165', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(952520.84),0), GREATEST(952520.84,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(952520.84),0), GREATEST(952520.84,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.06 - NHA FAO NAIS Socialized Housing', v_book, 'ACCOUNTING', 'JEV-19904010-0165', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090166') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090166', '1-99-04-010-2166', 'Restricted Fund - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0166', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato', ABS(639159.55), ABS(639159.55), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0166')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2166', GREATEST(639159.55,0), GREATEST(-(639159.55),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2166', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(639159.55,0), GREATEST(-(639159.55),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato', v_book, 'ACCOUNTING', 'JEV-19904010-0166', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(639159.55),0), GREATEST(639159.55,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(639159.55),0), GREATEST(639159.55,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.49 - Disiplina Village Arkong Bato', v_book, 'ACCOUNTING', 'JEV-19904010-0166', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090167') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090167', '1-99-04-010-2167', 'Restricted Fund - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0167', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)', ABS(127804265.89), ABS(127804265.89), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0167')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2167', GREATEST(127804265.89,0), GREATEST(-(127804265.89),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2167', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(127804265.89,0), GREATEST(-(127804265.89),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)', v_book, 'ACCOUNTING', 'JEV-19904010-0167', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(127804265.89),0), GREATEST(127804265.89,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(127804265.89),0), GREATEST(127804265.89,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1143.73 - NHA FAO Inter Agency Council for Pasig River Urban Development (IAC PRUD)', v_book, 'ACCOUNTING', 'JEV-19904010-0167', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090168') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090168', '1-99-04-010-2168', 'Restricted Fund - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0168', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)', ABS(2258359.17), ABS(2258359.17), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0168')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2168', GREATEST(2258359.17,0), GREATEST(-(2258359.17),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2168', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2258359.17,0), GREATEST(-(2258359.17),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)', v_book, 'ACCOUNTING', 'JEV-19904010-0168', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2258359.17),0), GREATEST(2258359.17,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2258359.17),0), GREATEST(2258359.17,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.19 - NHA FAO Construction of By Pass Roads (Marikina)', v_book, 'ACCOUNTING', 'JEV-19904010-0168', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090169') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090169', '1-99-04-010-2169', 'Restricted Fund - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0169', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.', ABS(46603393.07), ABS(46603393.07), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0169')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2169', GREATEST(46603393.07,0), GREATEST(-(46603393.07),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2169', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(46603393.07,0), GREATEST(-(46603393.07),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.', v_book, 'ACCOUNTING', 'JEV-19904010-0169', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(46603393.07),0), GREATEST(46603393.07,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(46603393.07),0), GREATEST(46603393.07,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1145.60 - NHA FAO Repair & Rehabilitation of Yolanda Hsg.', v_book, 'ACCOUNTING', 'JEV-19904010-0169', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090170') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090170', '1-99-04-010-2170', 'Restricted Fund - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0170', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects', ABS(180066809.18), ABS(180066809.18), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0170')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2170', GREATEST(180066809.18,0), GREATEST(-(180066809.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2170', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(180066809.18,0), GREATEST(-(180066809.18),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects', v_book, 'ACCOUNTING', 'JEV-19904010-0170', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(180066809.18),0), GREATEST(180066809.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(180066809.18),0), GREATEST(180066809.18,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1146.32 - NHA FAO Construction of PAMANA Housing Projects', v_book, 'ACCOUNTING', 'JEV-19904010-0170', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090171') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090171', '1-99-04-010-2171', 'Restricted Fund - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0171', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)', ABS(52532057.41), ABS(52532057.41), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0171')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2171', GREATEST(52532057.41,0), GREATEST(-(52532057.41),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2171', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(52532057.41,0), GREATEST(-(52532057.41),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)', v_book, 'ACCOUNTING', 'JEV-19904010-0171', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(52532057.41),0), GREATEST(52532057.41,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(52532057.41),0), GREATEST(52532057.41,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.21 - NHA FAO DPWH Metro Manila Priority Bridges Seismic Improvement Project (MMPBSIP)', v_book, 'ACCOUNTING', 'JEV-19904010-0171', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090172') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090172', '1-99-04-010-2172', 'Restricted Fund - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0172', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal', ABS(100016511.71), ABS(100016511.71), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0172')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2172', GREATEST(100016511.71,0), GREATEST(-(100016511.71),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2172', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(100016511.71,0), GREATEST(-(100016511.71),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal', v_book, 'ACCOUNTING', 'JEV-19904010-0172', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(100016511.71),0), GREATEST(100016511.71,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(100016511.71),0), GREATEST(100016511.71,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.30 - NHA FAO DPWH Relocation and Resettlement of Informal Settler Families (ISFs) affected by the Rehabilitation & Upgrading of Existing Pumping Stations and Construction of New Pumping Stations in Mal', v_book, 'ACCOUNTING', 'JEV-19904010-0172', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090173') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090173', '1-99-04-010-2173', 'Restricted Fund - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0173', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road', ABS(283937209.16), ABS(283937209.16), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0173')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2173', GREATEST(283937209.16,0), GREATEST(-(283937209.16),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2173', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(283937209.16,0), GREATEST(-(283937209.16),0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road', v_book, 'ACCOUNTING', 'JEV-19904010-0173', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(283937209.16),0), GREATEST(283937209.16,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(283937209.16),0), GREATEST(283937209.16,0), 'Restricted Fund balance - LBP QC Circle CA# 0702.1147.48 - NHA FAO DPWH Relocation and Resettlement of ISF Affected by Laguna Lakeshore Road', v_book, 'ACCOUNTING', 'JEV-19904010-0173', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090174') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090174', '1-99-04-010-2174', 'Restricted Fund - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0174', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund', ABS(21750972.77), ABS(21750972.77), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0174')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2174', GREATEST(21750972.77,0), GREATEST(-(21750972.77),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2174', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(21750972.77,0), GREATEST(-(21750972.77),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0174', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21750972.77),0), GREATEST(21750972.77,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(21750972.77),0), GREATEST(21750972.77,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.34 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0174', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090175') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090175', '1-99-04-010-2175', 'Restricted Fund - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0175', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund', ABS(21750972.78), ABS(21750972.78), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0175')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2175', GREATEST(21750972.78,0), GREATEST(-(21750972.78),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2175', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(21750972.78,0), GREATEST(-(21750972.78),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0175', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21750972.78),0), GREATEST(21750972.78,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(21750972.78),0), GREATEST(21750972.78,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.42 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0175', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090176') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090176', '1-99-04-010-2176', 'Restricted Fund - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0176', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund', ABS(21750972.78), ABS(21750972.78), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0176')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2176', GREATEST(21750972.78,0), GREATEST(-(21750972.78),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2176', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(21750972.78,0), GREATEST(-(21750972.78),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0176', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21750972.78),0), GREATEST(21750972.78,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(21750972.78),0), GREATEST(21750972.78,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.50 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0176', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090177') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090177', '1-99-04-010-2177', 'Restricted Fund - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0177', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund', ABS(21750972.77), ABS(21750972.77), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0177')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2177', GREATEST(21750972.77,0), GREATEST(-(21750972.77),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2177', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(21750972.77,0), GREATEST(-(21750972.77),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0177', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(21750972.77),0), GREATEST(21750972.77,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(21750972.77),0), GREATEST(21750972.77,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.69 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0177', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090178') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090178', '1-99-04-010-2178', 'Restricted Fund - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0178', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund', ABS(16313229.56), ABS(16313229.56), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0178')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2178', GREATEST(16313229.56,0), GREATEST(-(16313229.56),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2178', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(16313229.56,0), GREATEST(-(16313229.56),0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0178', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(16313229.56),0), GREATEST(16313229.56,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(16313229.56),0), GREATEST(16313229.56,0), 'Restricted Fund balance - LBP QC Circle SA# 0701.1643.77 - CAA #3 Housing Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0178', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090179') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090179', '1-99-04-010-2179', 'Restricted Fund - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0179', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle', ABS(34313794.66), ABS(34313794.66), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0179')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2179', GREATEST(34313794.66,0), GREATEST(-(34313794.66),0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2179', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(34313794.66,0), GREATEST(-(34313794.66),0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle', v_book, 'ACCOUNTING', 'JEV-19904010-0179', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(34313794.66),0), GREATEST(34313794.66,0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(34313794.66),0), GREATEST(34313794.66,0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.22 - NHA FAO Southville 8B and 8C - North Triangle', v_book, 'ACCOUNTING', 'JEV-19904010-0179', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090180') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090180', '1-99-04-010-2180', 'Restricted Fund - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0180', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)', ABS(22884873.77), ABS(22884873.77), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0180')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2180', GREATEST(22884873.77,0), GREATEST(-(22884873.77),0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2180', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(22884873.77,0), GREATEST(-(22884873.77),0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)', v_book, 'ACCOUNTING', 'JEV-19904010-0180', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(22884873.77),0), GREATEST(22884873.77,0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(22884873.77),0), GREATEST(22884873.77,0), 'Restricted Fund balance - LBP Commonwealth SA# 0621.1409.57 - NHA FAO Pasig River Rehabilitation Com. - Rizal (KV 1)', v_book, 'ACCOUNTING', 'JEV-19904010-0180', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090181') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090181', '1-99-04-010-2181', 'Restricted Fund - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0181', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos', ABS(1018478.83), ABS(1018478.83), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0181')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2181', GREATEST(1018478.83,0), GREATEST(-(1018478.83),0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2181', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1018478.83,0), GREATEST(-(1018478.83),0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos', v_book, 'ACCOUNTING', 'JEV-19904010-0181', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1018478.83),0), GREATEST(1018478.83,0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1018478.83),0), GREATEST(1018478.83,0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1645.04 - Pres. Social Fund - Tangos', v_book, 'ACCOUNTING', 'JEV-19904010-0181', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090182') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090182', '1-99-04-010-2182', 'Restricted Fund - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0182', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project', ABS(4619475.75), ABS(4619475.75), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0182')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2182', GREATEST(4619475.75,0), GREATEST(-(4619475.75),0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2182', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(4619475.75,0), GREATEST(-(4619475.75),0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0182', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(4619475.75),0), GREATEST(4619475.75,0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(4619475.75),0), GREATEST(4619475.75,0), 'Restricted Fund balance - LBP Commonwealth SA# 0701.1574.60 - NHA FAO EPF BSP Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0182', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090183') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090183', '1-99-04-010-2183', 'Restricted Fund - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0183', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)', ABS(8727873.33), ABS(8727873.33), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0183')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2183', GREATEST(8727873.33,0), GREATEST(-(8727873.33),0), 'Restricted Fund balance - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2183', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(8727873.33,0), GREATEST(-(8727873.33),0), 'Restricted Fund balance - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)', v_book, 'ACCOUNTING', 'JEV-19904010-0183', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(8727873.33),0), GREATEST(8727873.33,0), 'Restricted Fund balance - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(8727873.33),0), GREATEST(8727873.33,0), 'Restricted Fund balance - LBP San Pablo SA# 1311.1755.60 - NHA FAO Pasig River Rehabilitation Commission (Calauan)', v_book, 'ACCOUNTING', 'JEV-19904010-0183', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090184') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090184', '1-99-04-010-2184', 'Restricted Fund - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0184', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project', ABS(34384563.66), ABS(34384563.66), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0184')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2184', GREATEST(34384563.66,0), GREATEST(-(34384563.66),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2184', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(34384563.66,0), GREATEST(-(34384563.66),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0184', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(34384563.66),0), GREATEST(34384563.66,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(34384563.66),0), GREATEST(34384563.66,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.78 - NHA FAO PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0184', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090185') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090185', '1-99-04-010-2185', 'Restricted Fund - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0185', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project', ABS(13927336.74), ABS(13927336.74), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0185')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2185', GREATEST(13927336.74,0), GREATEST(-(13927336.74),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2185', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(13927336.74,0), GREATEST(-(13927336.74),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0185', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(13927336.74),0), GREATEST(13927336.74,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(13927336.74),0), GREATEST(13927336.74,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1353.86 - NHA FAO PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0185', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090186') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090186', '1-99-04-010-2186', 'Restricted Fund - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0186', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)', ABS(48571835.23), ABS(48571835.23), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0186')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2186', GREATEST(48571835.23,0), GREATEST(-(48571835.23),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2186', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(48571835.23,0), GREATEST(-(48571835.23),0), 'Restricted Fund balance - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)', v_book, 'ACCOUNTING', 'JEV-19904010-0186', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(48571835.23),0), GREATEST(48571835.23,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(48571835.23),0), GREATEST(48571835.23,0), 'Restricted Fund balance - LBP Cavite SA# 2371.1354.32 - NHA FAO Pasig River Rehabilitation Com.-Cavite (KV 3&4)', v_book, 'ACCOUNTING', 'JEV-19904010-0186', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090187') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090187', '1-99-04-010-2187', 'Restricted Fund - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0187', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension', ABS(25706.08), ABS(25706.08), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0187')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2187', GREATEST(25706.08,0), GREATEST(-(25706.08),0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2187', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(25706.08,0), GREATEST(-(25706.08),0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension', v_book, 'ACCOUNTING', 'JEV-19904010-0187', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(25706.08),0), GREATEST(25706.08,0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(25706.08),0), GREATEST(25706.08,0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.65 - NHA FAO Southville 3A Extension', v_book, 'ACCOUNTING', 'JEV-19904010-0187', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090188') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090188', '1-99-04-010-2188', 'Restricted Fund - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0188', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project', ABS(22202.72), ABS(22202.72), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0188')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2188', GREATEST(22202.72,0), GREATEST(-(22202.72),0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2188', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(22202.72,0), GREATEST(-(22202.72),0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0188', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(22202.72),0), GREATEST(22202.72,0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(22202.72),0), GREATEST(22202.72,0), 'Restricted Fund balance - LBP Laguna SA# 2381.0667.81 - Bahay Masagana Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0188', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090189') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090189', '1-99-04-010-2189', 'Restricted Fund - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0189', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village', ABS(3688489.88), ABS(3688489.88), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0189')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2189', GREATEST(3688489.88,0), GREATEST(-(3688489.88),0), 'Restricted Fund balance - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2189', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(3688489.88,0), GREATEST(-(3688489.88),0), 'Restricted Fund balance - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village', v_book, 'ACCOUNTING', 'JEV-19904010-0189', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(3688489.88),0), GREATEST(3688489.88,0), 'Restricted Fund balance - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(3688489.88),0), GREATEST(3688489.88,0), 'Restricted Fund balance - LBP San Jose Del Monte SA# 3461.0322.21 - NHA FAO Graceville Garden Village', v_book, 'ACCOUNTING', 'JEV-19904010-0189', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090190') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090190', '1-99-04-010-2190', 'Restricted Fund - PVB Quezon SA# 0010.007676.100 - Southville 8, 8A, B, & BC', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090191') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090191', '1-99-04-010-2191', 'Restricted Fund - PVB Cavite SA# 0018.007815.100 - PEA Katuparan Housing Project', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090192') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090192', '1-99-04-010-2192', 'Restricted Fund - PVB Cavite SA# 0018.007816.100 - PEA Tropical Housing Project', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090193') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090193', '1-99-04-010-2193', 'Restricted Fund - PVB Cavite SA# 0018.007817.100 - Pasig River Rehabilitation Commission', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090194') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090194', '1-99-04-010-2194', 'Restricted Fund - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0194', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas', ABS(412.57), ABS(412.57), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0194')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2194', GREATEST(412.57,0), GREATEST(-(412.57),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2194', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(412.57,0), GREATEST(-(412.57),0), 'Restricted Fund balance - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas', v_book, 'ACCOUNTING', 'JEV-19904010-0194', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(412.57),0), GREATEST(412.57,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(412.57),0), GREATEST(412.57,0), 'Restricted Fund balance - PVB Diliman SA# 0037.001254.100/ 372000-044 - Bangko Sentral ng Pilipinas', v_book, 'ACCOUNTING', 'JEV-19904010-0194', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090195') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090195', '1-99-04-010-2195', 'Restricted Fund - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0195', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1', ABS(1665.8), ABS(1665.8), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0195')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2195', GREATEST(1665.8,0), GREATEST(-(1665.8),0), 'Restricted Fund balance - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2195', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1665.8,0), GREATEST(-(1665.8),0), 'Restricted Fund balance - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1', v_book, 'ACCOUNTING', 'JEV-19904010-0195', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1665.8),0), GREATEST(1665.8,0), 'Restricted Fund balance - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1665.8),0), GREATEST(1665.8,0), 'Restricted Fund balance - PVB Diliman SA# 0037.006545.100/ 372000-052 - Pasig River Rehabilitation Commission 1', v_book, 'ACCOUNTING', 'JEV-19904010-0195', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090196') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090196', '1-99-04-010-2196', 'Restricted Fund - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0196', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission', ABS(1622.13), ABS(1622.13), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0196')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2196', GREATEST(1622.13,0), GREATEST(-(1622.13),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2196', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1622.13,0), GREATEST(-(1622.13),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0196', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1622.13),0), GREATEST(1622.13,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1622.13),0), GREATEST(1622.13,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010004.910/ 370000-026 - Pasig River Rehabilitation Commission', v_book, 'ACCOUNTING', 'JEV-19904010-0196', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090197') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090197', '1-99-04-010-2197', 'Restricted Fund - PVB Diliman CA# 0037.010004.993 - Villamor- Airmen''s (BCDA)', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090198') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090198', '1-99-04-010-2198', 'Restricted Fund - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0198', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo', ABS(1165.7), ABS(1165.7), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0198')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2198', GREATEST(1165.7,0), GREATEST(-(1165.7),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2198', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1165.7,0), GREATEST(-(1165.7),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo', v_book, 'ACCOUNTING', 'JEV-19904010-0198', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1165.7),0), GREATEST(1165.7,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1165.7),0), GREATEST(1165.7,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.007/ 370000-031 - Baclaran- Tambo', v_book, 'ACCOUNTING', 'JEV-19904010-0198', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090199') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090199', '1-99-04-010-2199', 'Restricted Fund - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0199', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3', ABS(5020.23), ABS(5020.23), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0199')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2199', GREATEST(5020.23,0), GREATEST(-(5020.23),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2199', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(5020.23,0), GREATEST(-(5020.23),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3', v_book, 'ACCOUNTING', 'JEV-19904010-0199', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(5020.23),0), GREATEST(5020.23,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(5020.23),0), GREATEST(5020.23,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.016/ 370000-032 - Baclaran- CAA 3', v_book, 'ACCOUNTING', 'JEV-19904010-0199', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090200') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090200', '1-99-04-010-2200', 'Restricted Fund - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0200', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program', ABS(586.11), ABS(586.11), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0200')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2200', GREATEST(586.11,0), GREATEST(-(586.11),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2200', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(586.11,0), GREATEST(-(586.11),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0200', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(586.11),0), GREATEST(586.11,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(586.11),0), GREATEST(586.11,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.025/ 370000-033 - Apartment and Dormitory Loan Program', v_book, 'ACCOUNTING', 'JEV-19904010-0200', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090201') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090201', '1-99-04-010-2201', 'Restricted Fund - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0201', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000', ABS(6097.96), ABS(6097.96), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0201')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2201', GREATEST(6097.96,0), GREATEST(-(6097.96),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2201', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(6097.96,0), GREATEST(-(6097.96),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0201', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(6097.96),0), GREATEST(6097.96,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(6097.96),0), GREATEST(6097.96,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010005.043/ 370000-035 - PEA Pabahay 2000', v_book, 'ACCOUNTING', 'JEV-19904010-0201', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090202') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090202', '1-99-04-010-2202', 'Restricted Fund - PVB Diliman CA# 0037.010005.332 - NAIS Socialized Housing', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090203') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090203', '1-99-04-010-2203', 'Restricted Fund - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0203', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project', ABS(2061.36), ABS(2061.36), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0203')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2203', GREATEST(2061.36,0), GREATEST(-(2061.36),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2203', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(2061.36,0), GREATEST(-(2061.36),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project', v_book, 'ACCOUNTING', 'JEV-19904010-0203', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(2061.36),0), GREATEST(2061.36,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(2061.36),0), GREATEST(2061.36,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.249/ 370000-084 - North Triangle Relocation & JV Project', v_book, 'ACCOUNTING', 'JEV-19904010-0203', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090204') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090204', '1-99-04-010-2204', 'Restricted Fund - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0204', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project', ABS(245.0), ABS(245.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0204')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2204', GREATEST(245.0,0), GREATEST(-(245.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2204', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(245.0,0), GREATEST(-(245.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0204', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(245.0),0), GREATEST(245.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(245.0),0), GREATEST(245.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010007.361/ 370000-088 - Villa Barbara Socialized Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0204', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090205') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090205', '1-99-04-010-2205', 'Restricted Fund - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0205', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project', ABS(1131.78), ABS(1131.78), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0205')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2205', GREATEST(1131.78,0), GREATEST(-(1131.78),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2205', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(1131.78,0), GREATEST(-(1131.78),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0205', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(1131.78),0), GREATEST(1131.78,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(1131.78),0), GREATEST(1131.78,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.314/ 370000-094 - PEA Katuparan Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0205', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090206') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090206', '1-99-04-010-2206', 'Restricted Fund - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0206', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project', ABS(696.41), ABS(696.41), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0206')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2206', GREATEST(696.41,0), GREATEST(-(696.41),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2206', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(696.41,0), GREATEST(-(696.41),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0206', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(696.41),0), GREATEST(696.41,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(696.41),0), GREATEST(696.41,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.323/ 370000-095 - PEA Tropical Housing Project', v_book, 'ACCOUNTING', 'JEV-19904010-0206', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090207') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090207', '1-99-04-010-2207', 'Restricted Fund - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0207', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund', ABS(15000.0), ABS(15000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0207')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2207', GREATEST(15000.0,0), GREATEST(-(15000.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2207', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(15000.0,0), GREATEST(-(15000.0),0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0207', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(15000.0),0), GREATEST(15000.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(15000.0),0), GREATEST(15000.0,0), 'Restricted Fund balance - PVB Diliman CA# 0037.010008.341/ 370000-096 - BCDA Relocation & Resettlement Project Fund', v_book, 'ACCOUNTING', 'JEV-19904010-0207', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090208') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090208', '1-99-04-010-2208', 'Restricted Fund - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0208', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)', ABS(5739668.11), ABS(5739668.11), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0208')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2208', GREATEST(5739668.11,0), GREATEST(-(5739668.11),0), 'Restricted Fund balance - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2208', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(5739668.11,0), GREATEST(-(5739668.11),0), 'Restricted Fund balance - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)', v_book, 'ACCOUNTING', 'JEV-19904010-0208', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(5739668.11),0), GREATEST(5739668.11,0), 'Restricted Fund balance - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(5739668.11),0), GREATEST(5739668.11,0), 'Restricted Fund balance - DBP Commonwealth CA# 5492.455.4 - NHA FAO Mariki and Rio Hondo- Reconstruction of Water Lines and Facilities (DPWH)', v_book, 'ACCOUNTING', 'JEV-19904010-0208', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090209') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090209', '1-99-04-010-2209', 'Restricted Fund - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0209', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)', ABS(180552.88), ABS(180552.88), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0209')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2209', GREATEST(180552.88,0), GREATEST(-(180552.88),0), 'Restricted Fund balance - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2209', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(180552.88,0), GREATEST(-(180552.88),0), 'Restricted Fund balance - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)', v_book, 'ACCOUNTING', 'JEV-19904010-0209', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(180552.88),0), GREATEST(180552.88,0), 'Restricted Fund balance - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(180552.88),0), GREATEST(180552.88,0), 'Restricted Fund balance - DBP Commonwealth CA# 5491.455.8 - NHA FAO Bato Resettlement Project (PCSO)', v_book, 'ACCOUNTING', 'JEV-19904010-0209', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090210') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090210', '1-99-04-010-2210', 'Restricted Fund - DBP Commonwealth CA# 5493.455.1 - NHA FAO Tacloban A.I.R Project (DZR DOTC)', 'Asset', '690', true, 'Active');
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090211') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090211', '1-99-04-010-2211', 'Restricted Fund - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0211', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', ABS(289116.23), ABS(289116.23), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0211')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2211', GREATEST(289116.23,0), GREATEST(-(289116.23),0), 'Restricted Fund balance - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2211', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(289116.23,0), GREATEST(-(289116.23),0), 'Restricted Fund balance - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', v_book, 'ACCOUNTING', 'JEV-19904010-0211', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(289116.23),0), GREATEST(289116.23,0), 'Restricted Fund balance - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(289116.23),0), GREATEST(289116.23,0), 'Restricted Fund balance - DBP Main Office CA# 05444.4555.0 - NHA FAO C-5 Northern Link Road Project, Segment 8.2', v_book, 'ACCOUNTING', 'JEV-19904010-0211', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST090212') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST090212', '1-99-04-010-2212', 'Restricted Fund - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project', 'Asset', '690', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19904010-0212', DATE '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Restricted Fund balance - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project', ABS(14529855.08), ABS(14529855.08), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19904010-0212')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-04-010-2212', GREATEST(14529855.08,0), GREATEST(-(14529855.08),0), 'Restricted Fund balance - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-04-010-2212', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(14529855.08,0), GREATEST(-(14529855.08),0), 'Restricted Fund balance - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0212', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(14529855.08),0), GREATEST(14529855.08,0), 'Restricted Fund balance - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, DATE '2025-09-30', GREATEST(-(14529855.08),0), GREATEST(14529855.08,0), 'Restricted Fund balance - DBP Main Office CA# 05445.4555.6 - NHA FAO C-5 SouthLink Expressway Project', v_book, 'ACCOUNTING', 'JEV-19904010-0212', now());
    END IF;

    -- ---- 1-99-99-990 Other Assets ----
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100001') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100001', '1-99-99-990-2001', 'Other Assets - Arch. Jonathan O. Gan & Associates', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0001', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Arch. Jonathan O. Gan & Associates', ABS(59500000.0), ABS(59500000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0001')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2001', GREATEST(59500000.0,0), GREATEST(-(59500000.0),0), 'Other Assets balance - Arch. Jonathan O. Gan & Associates') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(59500000.0,0), GREATEST(-(59500000.0),0), 'Other Assets balance - Arch. Jonathan O. Gan & Associates', v_book, 'ACCOUNTING', 'JEV-19999990-0001', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(59500000.0),0), GREATEST(59500000.0,0), 'Other Assets balance - Arch. Jonathan O. Gan & Associates') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(59500000.0),0), GREATEST(59500000.0,0), 'Other Assets balance - Arch. Jonathan O. Gan & Associates', v_book, 'ACCOUNTING', 'JEV-19999990-0001', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100002') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100002', '1-99-99-990-2002', 'Other Assets - Design of Office Tower - BP2 Land Improvements and Building Cost', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0002', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Design of Office Tower - BP2 Land Improvements and Building Cost', ABS(70757119.84), ABS(70757119.84), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0002')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2002', GREATEST(70757119.84,0), GREATEST(-(70757119.84),0), 'Other Assets balance - Design of Office Tower - BP2 Land Improvements and Building Cost') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2002', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(70757119.84,0), GREATEST(-(70757119.84),0), 'Other Assets balance - Design of Office Tower - BP2 Land Improvements and Building Cost', v_book, 'ACCOUNTING', 'JEV-19999990-0002', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(70757119.84),0), GREATEST(70757119.84,0), 'Other Assets balance - Design of Office Tower - BP2 Land Improvements and Building Cost') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(70757119.84),0), GREATEST(70757119.84,0), 'Other Assets balance - Design of Office Tower - BP2 Land Improvements and Building Cost', v_book, 'ACCOUNTING', 'JEV-19999990-0002', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100003') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100003', '1-99-99-990-2003', 'Other Assets - Trustek Conclad', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0003', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Trustek Conclad', ABS(35000000.0), ABS(35000000.0), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0003')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2003', GREATEST(35000000.0,0), GREATEST(-(35000000.0),0), 'Other Assets balance - Trustek Conclad') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2003', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(35000000.0,0), GREATEST(-(35000000.0),0), 'Other Assets balance - Trustek Conclad', v_book, 'ACCOUNTING', 'JEV-19999990-0003', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(35000000.0),0), GREATEST(35000000.0,0), 'Other Assets balance - Trustek Conclad') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(35000000.0),0), GREATEST(35000000.0,0), 'Other Assets balance - Trustek Conclad', v_book, 'ACCOUNTING', 'JEV-19999990-0003', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100004') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100004', '1-99-99-990-2004', 'Other Assets - Terminated Project - Freedom Valley', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0004', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Terminated Project - Freedom Valley', ABS(618708317.92), ABS(618708317.92), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0004')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2004', GREATEST(618708317.92,0), GREATEST(-(618708317.92),0), 'Other Assets balance - Terminated Project - Freedom Valley') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2004', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(618708317.92,0), GREATEST(-(618708317.92),0), 'Other Assets balance - Terminated Project - Freedom Valley', v_book, 'ACCOUNTING', 'JEV-19999990-0004', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(618708317.92),0), GREATEST(618708317.92,0), 'Other Assets balance - Terminated Project - Freedom Valley') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(618708317.92),0), GREATEST(618708317.92,0), 'Other Assets balance - Terminated Project - Freedom Valley', v_book, 'ACCOUNTING', 'JEV-19999990-0004', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100005') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100005', '1-99-99-990-2005', 'Other Assets - Project under court litigation - Bo. Cupang', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0005', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Project under court litigation - Bo. Cupang', ABS(10356535.88), ABS(10356535.88), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0005')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2005', GREATEST(10356535.88,0), GREATEST(-(10356535.88),0), 'Other Assets balance - Project under court litigation - Bo. Cupang') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2005', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(10356535.88,0), GREATEST(-(10356535.88),0), 'Other Assets balance - Project under court litigation - Bo. Cupang', v_book, 'ACCOUNTING', 'JEV-19999990-0005', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(10356535.88),0), GREATEST(10356535.88,0), 'Other Assets balance - Project under court litigation - Bo. Cupang') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(10356535.88),0), GREATEST(10356535.88,0), 'Other Assets balance - Project under court litigation - Bo. Cupang', v_book, 'ACCOUNTING', 'JEV-19999990-0005', now());
    END IF;
    IF NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = 'AST100006') THEN
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES ('AST100006', '1-99-99-990-2006', 'Other Assets - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets', 'Asset', '703', true, 'Active');
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-19999990-0006', DATE '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Other Assets balance - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets', ABS(388522.05), ABS(388522.05), v_book, 'SETUP', 'ACCOUNTING', 'JEV-19999990-0006')
        RETURNING jev_id INTO v_jev;
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '1-99-99-990-2006', GREATEST(388522.05,0), GREATEST(-(388522.05),0), 'Other Assets balance - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '1-99-99-990-2006', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(388522.05,0), GREATEST(-(388522.05),0), 'Other Assets balance - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets', v_book, 'ACCOUNTING', 'JEV-19999990-0006', now());
        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-(388522.05),0), GREATEST(388522.05,0), 'Other Assets balance - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets') RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, DATE '2025-06-30', GREATEST(-(388522.05),0), GREATEST(388522.05,0), 'Other Assets balance - Unserviceable Office Equipment, Furnitures - and Fixtures, IT Equipment, Other Machineries - and Equipment & Other Assets', v_book, 'ACCOUNTING', 'JEV-19999990-0006', now());
    END IF;

    RAISE NOTICE 'Migration of 10 asset accounts complete';
END $$;

UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='debit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
 WHERE account_code IN ('1-03-04-050','1-03-99-030','1-99-01-020','1-99-02-020','1-99-02-050','1-99-02-080','1-99-02-100','1-99-03-020','1-99-04-010','1-99-99-990');

UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code IN ('1-03-04-050','1-03-99-030','1-99-01-020','1-99-02-020','1-99-02-050','1-99-02-080','1-99-02-100','1-99-03-020','1-99-04-010','1-99-99-990') AND deleted_at IS NULL;