-- ============================================================================
-- One-off maintenance script: migrates 10 Liability-type Financial Schedule
-- accounts off 'manual' typed rows onto live GL computation. No real registry
-- table fits these entities (tax types, fund names, categories, regions,
-- project/payee names) so each row becomes a plain fims.chart_of_accounts
-- sub-ledger child (no fims.vendors/accountable_officers insert) with one SETUP
-- JEV crediting it (a payable is a credit balance), counter-leg debiting
-- 3-01-01-010 Accumulated Surplus (stand-in, a balance restatement not a real
-- transaction -- same convention as migrate_accounts_payable_to_vendor_gl.sql).
--
-- Richer structure on the old manual rows (has_sections, aging sub-columns,
-- monthly movement columns) is FLATTENED to one name + one total amount per
-- row on the live view, per explicit user approval -- original detail remains
-- in the soft-deleted fims.financial_schedule_entries rows for audit/rollback.
-- ============================================================================

DO $$
DECLARE
    v_counter_account CONSTANT varchar := '3-01-01-010';
    v_book            int := 1;
    v_jev             int;
    v_jl              int;
BEGIN
    -- 2-01-01-140 row 1: Hulo Coronado
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0001', '2-01-01-140-9001', 'Payables to Joint Ventures - Hulo Coronado', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0001', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Hulo Coronado', 3088844.74, 3088844.74, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9001', GREATEST(-3088844.74,0), GREATEST(3088844.74,0), 'Payables to Joint Ventures balance - Hulo Coronado')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9001', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-3088844.74,0), GREATEST(3088844.74,0), 'Payables to Joint Ventures balance - Hulo Coronado', v_book, 'ACCOUNTING', 'JEV-FGLA-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3088844.74,0), GREATEST(-3088844.74,0), 'Payables to Joint Ventures balance - Hulo Coronado')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(3088844.74,0), GREATEST(-3088844.74,0), 'Payables to Joint Ventures balance - Hulo Coronado', v_book, 'ACCOUNTING', 'JEV-FGLA-0001', now());
    END IF;

    -- 2-01-01-140 row 2: Kalikasan Hills townhomes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0002', '2-01-01-140-9002', 'Payables to Joint Ventures - Kalikasan Hills townhomes', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0002', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Kalikasan Hills townhomes', 449109.77, 449109.77, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9002', GREATEST(-449109.77,0), GREATEST(449109.77,0), 'Payables to Joint Ventures balance - Kalikasan Hills townhomes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9002', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-449109.77,0), GREATEST(449109.77,0), 'Payables to Joint Ventures balance - Kalikasan Hills townhomes', v_book, 'ACCOUNTING', 'JEV-FGLA-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(449109.77,0), GREATEST(-449109.77,0), 'Payables to Joint Ventures balance - Kalikasan Hills townhomes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(449109.77,0), GREATEST(-449109.77,0), 'Payables to Joint Ventures balance - Kalikasan Hills townhomes', v_book, 'ACCOUNTING', 'JEV-FGLA-0002', now());
    END IF;

    -- 2-01-01-140 row 3: Senate Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0003', '2-01-01-140-9003', 'Payables to Joint Ventures - Senate Housing', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0003', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Senate Housing', 407102.3, 407102.3, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9003', GREATEST(-407102.3,0), GREATEST(407102.3,0), 'Payables to Joint Ventures balance - Senate Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9003', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-407102.3,0), GREATEST(407102.3,0), 'Payables to Joint Ventures balance - Senate Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(407102.3,0), GREATEST(-407102.3,0), 'Payables to Joint Ventures balance - Senate Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(407102.3,0), GREATEST(-407102.3,0), 'Payables to Joint Ventures balance - Senate Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0003', now());
    END IF;

    -- 2-01-01-140 row 4: Sunshine Valley Homes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0004', '2-01-01-140-9004', 'Payables to Joint Ventures - Sunshine Valley Homes', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0004') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0004', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Sunshine Valley Homes', 296175.35, 296175.35, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0004')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9004', GREATEST(-296175.35,0), GREATEST(296175.35,0), 'Payables to Joint Ventures balance - Sunshine Valley Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9004', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-296175.35,0), GREATEST(296175.35,0), 'Payables to Joint Ventures balance - Sunshine Valley Homes', v_book, 'ACCOUNTING', 'JEV-FGLA-0004', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(296175.35,0), GREATEST(-296175.35,0), 'Payables to Joint Ventures balance - Sunshine Valley Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(296175.35,0), GREATEST(-296175.35,0), 'Payables to Joint Ventures balance - Sunshine Valley Homes', v_book, 'ACCOUNTING', 'JEV-FGLA-0004', now());
    END IF;

    -- 2-01-01-140 row 5: Carillo - Pag ibig Teachers Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0005', '2-01-01-140-9005', 'Payables to Joint Ventures - Carillo - Pag ibig Teachers Housing', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0005') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0005', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Carillo - Pag ibig Teachers Housing', 8153420.63, 8153420.63, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0005')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9005', GREATEST(-8153420.63,0), GREATEST(8153420.63,0), 'Payables to Joint Ventures balance - Carillo - Pag ibig Teachers Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9005', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-8153420.63,0), GREATEST(8153420.63,0), 'Payables to Joint Ventures balance - Carillo - Pag ibig Teachers Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0005', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(8153420.63,0), GREATEST(-8153420.63,0), 'Payables to Joint Ventures balance - Carillo - Pag ibig Teachers Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(8153420.63,0), GREATEST(-8153420.63,0), 'Payables to Joint Ventures balance - Carillo - Pag ibig Teachers Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0005', now());
    END IF;

    -- 2-01-01-140 row 6: TATIC BILT - Cavite
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0006', '2-01-01-140-9006', 'Payables to Joint Ventures - TATIC BILT - Cavite', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0006', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - TATIC BILT - Cavite', 2063193.0, 2063193.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9006', GREATEST(-2063193.0,0), GREATEST(2063193.0,0), 'Payables to Joint Ventures balance - TATIC BILT - Cavite')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9006', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-2063193.0,0), GREATEST(2063193.0,0), 'Payables to Joint Ventures balance - TATIC BILT - Cavite', v_book, 'ACCOUNTING', 'JEV-FGLA-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2063193.0,0), GREATEST(-2063193.0,0), 'Payables to Joint Ventures balance - TATIC BILT - Cavite')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(2063193.0,0), GREATEST(-2063193.0,0), 'Payables to Joint Ventures balance - TATIC BILT - Cavite', v_book, 'ACCOUNTING', 'JEV-FGLA-0006', now());
    END IF;

    -- 2-01-01-140 row 7: Kapayapaan Ville Ph. II-A1 - Manfil Construction
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0007', '2-01-01-140-9007', 'Payables to Joint Ventures - Kapayapaan Ville Ph. II-A1 - Manfil Construction', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-01-01-140 row 8: Kapayapaan Ville Ph. II-A2 - Asian Const
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0008', '2-01-01-140-9008', 'Payables to Joint Ventures - Kapayapaan Ville Ph. II-A2 - Asian Const', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0008', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Kapayapaan Ville Ph. II-A2 - Asian Const', 5926779.11, 5926779.11, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9008', GREATEST(-5926779.11,0), GREATEST(5926779.11,0), 'Payables to Joint Ventures balance - Kapayapaan Ville Ph. II-A2 - Asian Const')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9008', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-5926779.11,0), GREATEST(5926779.11,0), 'Payables to Joint Ventures balance - Kapayapaan Ville Ph. II-A2 - Asian Const', v_book, 'ACCOUNTING', 'JEV-FGLA-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5926779.11,0), GREATEST(-5926779.11,0), 'Payables to Joint Ventures balance - Kapayapaan Ville Ph. II-A2 - Asian Const')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(5926779.11,0), GREATEST(-5926779.11,0), 'Payables to Joint Ventures balance - Kapayapaan Ville Ph. II-A2 - Asian Const', v_book, 'ACCOUNTING', 'JEV-FGLA-0008', now());
    END IF;

    -- 2-01-01-140 row 9: Kapayapaan IA-Palao Construction & Dev't. Corp.
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0009', '2-01-01-140-9009', 'Payables to Joint Ventures - Kapayapaan IA-Palao Construction & Dev''t. Corp.', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0009', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Kapayapaan IA-Palao Construction & Dev''t. Corp.', 44792023.04, 44792023.04, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9009', GREATEST(-44792023.04,0), GREATEST(44792023.04,0), 'Payables to Joint Ventures balance - Kapayapaan IA-Palao Construction & Dev''t. Corp.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9009', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-44792023.04,0), GREATEST(44792023.04,0), 'Payables to Joint Ventures balance - Kapayapaan IA-Palao Construction & Dev''t. Corp.', v_book, 'ACCOUNTING', 'JEV-FGLA-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(44792023.04,0), GREATEST(-44792023.04,0), 'Payables to Joint Ventures balance - Kapayapaan IA-Palao Construction & Dev''t. Corp.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(44792023.04,0), GREATEST(-44792023.04,0), 'Payables to Joint Ventures balance - Kapayapaan IA-Palao Construction & Dev''t. Corp.', v_book, 'ACCOUNTING', 'JEV-FGLA-0009', now());
    END IF;

    -- 2-01-01-140 row 10: Lopez Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0010', '2-01-01-140-9010', 'Payables to Joint Ventures - Lopez Housing', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0010', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Lopez Housing', 20791.55, 20791.55, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9010', GREATEST(-20791.55,0), GREATEST(20791.55,0), 'Payables to Joint Ventures balance - Lopez Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9010', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-20791.55,0), GREATEST(20791.55,0), 'Payables to Joint Ventures balance - Lopez Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(20791.55,0), GREATEST(-20791.55,0), 'Payables to Joint Ventures balance - Lopez Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(20791.55,0), GREATEST(-20791.55,0), 'Payables to Joint Ventures balance - Lopez Housing', v_book, 'ACCOUNTING', 'JEV-FGLA-0010', now());
    END IF;

    -- 2-01-01-140 row 11: San Jose Laguna
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0011', '2-01-01-140-9011', 'Payables to Joint Ventures - San Jose Laguna', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-01-01-140 row 12: Talisay Sites & Services
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0012', '2-01-01-140-9012', 'Payables to Joint Ventures - Talisay Sites & Services', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0012') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0012', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Talisay Sites & Services', 942151.76, 942151.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0012')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9012', GREATEST(-942151.76,0), GREATEST(942151.76,0), 'Payables to Joint Ventures balance - Talisay Sites & Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9012', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-942151.76,0), GREATEST(942151.76,0), 'Payables to Joint Ventures balance - Talisay Sites & Services', v_book, 'ACCOUNTING', 'JEV-FGLA-0012', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(942151.76,0), GREATEST(-942151.76,0), 'Payables to Joint Ventures balance - Talisay Sites & Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(942151.76,0), GREATEST(-942151.76,0), 'Payables to Joint Ventures balance - Talisay Sites & Services', v_book, 'ACCOUNTING', 'JEV-FGLA-0012', now());
    END IF;

    -- 2-01-01-140 row 13: Busay Sites & Services
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0013', '2-01-01-140-9013', 'Payables to Joint Ventures - Busay Sites & Services', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0013', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Busay Sites & Services', 73478.53, 73478.53, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9013', GREATEST(-73478.53,0), GREATEST(73478.53,0), 'Payables to Joint Ventures balance - Busay Sites & Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9013', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-73478.53,0), GREATEST(73478.53,0), 'Payables to Joint Ventures balance - Busay Sites & Services', v_book, 'ACCOUNTING', 'JEV-FGLA-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(73478.53,0), GREATEST(-73478.53,0), 'Payables to Joint Ventures balance - Busay Sites & Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(73478.53,0), GREATEST(-73478.53,0), 'Payables to Joint Ventures balance - Busay Sites & Services', v_book, 'ACCOUNTING', 'JEV-FGLA-0013', now());
    END IF;

    -- 2-01-01-140 row 14: Canduman Sites
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0014', '2-01-01-140-9014', 'Payables to Joint Ventures - Canduman Sites', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0014', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Canduman Sites', 2492344.26, 2492344.26, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9014', GREATEST(-2492344.26,0), GREATEST(2492344.26,0), 'Payables to Joint Ventures balance - Canduman Sites')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9014', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-2492344.26,0), GREATEST(2492344.26,0), 'Payables to Joint Ventures balance - Canduman Sites', v_book, 'ACCOUNTING', 'JEV-FGLA-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2492344.26,0), GREATEST(-2492344.26,0), 'Payables to Joint Ventures balance - Canduman Sites')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(2492344.26,0), GREATEST(-2492344.26,0), 'Payables to Joint Ventures balance - Canduman Sites', v_book, 'ACCOUNTING', 'JEV-FGLA-0014', now());
    END IF;

    -- 2-01-01-140 row 15: Palo Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0015', '2-01-01-140-9015', 'Payables to Joint Ventures - Palo Housing Project', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0015', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Palo Housing Project', 2992352.5, 2992352.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9015', GREATEST(-2992352.5,0), GREATEST(2992352.5,0), 'Payables to Joint Ventures balance - Palo Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9015', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-2992352.5,0), GREATEST(2992352.5,0), 'Payables to Joint Ventures balance - Palo Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2992352.5,0), GREATEST(-2992352.5,0), 'Payables to Joint Ventures balance - Palo Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(2992352.5,0), GREATEST(-2992352.5,0), 'Payables to Joint Ventures balance - Palo Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0015', now());
    END IF;

    -- 2-01-01-140 row 16: Sunrise Village Hsg. Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0016', '2-01-01-140-9016', 'Payables to Joint Ventures - Sunrise Village Hsg. Project', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0016', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Sunrise Village Hsg. Project', 13346153.98, 13346153.98, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9016', GREATEST(-13346153.98,0), GREATEST(13346153.98,0), 'Payables to Joint Ventures balance - Sunrise Village Hsg. Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9016', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-13346153.98,0), GREATEST(13346153.98,0), 'Payables to Joint Ventures balance - Sunrise Village Hsg. Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(13346153.98,0), GREATEST(-13346153.98,0), 'Payables to Joint Ventures balance - Sunrise Village Hsg. Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(13346153.98,0), GREATEST(-13346153.98,0), 'Payables to Joint Ventures balance - Sunrise Village Hsg. Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0016', now());
    END IF;

    -- 2-01-01-140 row 17: Tawi-Tawi Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0017', '2-01-01-140-9017', 'Payables to Joint Ventures - Tawi-Tawi Housing Project', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0017', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Tawi-Tawi Housing Project', 683420.09, 683420.09, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9017', GREATEST(-683420.09,0), GREATEST(683420.09,0), 'Payables to Joint Ventures balance - Tawi-Tawi Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9017', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-683420.09,0), GREATEST(683420.09,0), 'Payables to Joint Ventures balance - Tawi-Tawi Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(683420.09,0), GREATEST(-683420.09,0), 'Payables to Joint Ventures balance - Tawi-Tawi Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(683420.09,0), GREATEST(-683420.09,0), 'Payables to Joint Ventures balance - Tawi-Tawi Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0017', now());
    END IF;

    -- 2-01-01-140 row 18: Villa Hermosa Housing Project - Zamboanga
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0018', '2-01-01-140-9018', 'Payables to Joint Ventures - Villa Hermosa Housing Project - Zamboanga', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0018', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Villa Hermosa Housing Project - Zamboanga', 424234.29, 424234.29, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9018', GREATEST(-424234.29,0), GREATEST(424234.29,0), 'Payables to Joint Ventures balance - Villa Hermosa Housing Project - Zamboanga')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9018', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-424234.29,0), GREATEST(424234.29,0), 'Payables to Joint Ventures balance - Villa Hermosa Housing Project - Zamboanga', v_book, 'ACCOUNTING', 'JEV-FGLA-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(424234.29,0), GREATEST(-424234.29,0), 'Payables to Joint Ventures balance - Villa Hermosa Housing Project - Zamboanga')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(424234.29,0), GREATEST(-424234.29,0), 'Payables to Joint Ventures balance - Villa Hermosa Housing Project - Zamboanga', v_book, 'ACCOUNTING', 'JEV-FGLA-0018', now());
    END IF;

    -- 2-01-01-140 row 19: Lourdes Ville - CDO
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0019', '2-01-01-140-9019', 'Payables to Joint Ventures - Lourdes Ville - CDO', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0019') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0019', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Lourdes Ville - CDO', 279205.5, 279205.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0019')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9019', GREATEST(-279205.5,0), GREATEST(279205.5,0), 'Payables to Joint Ventures balance - Lourdes Ville - CDO')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9019', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-279205.5,0), GREATEST(279205.5,0), 'Payables to Joint Ventures balance - Lourdes Ville - CDO', v_book, 'ACCOUNTING', 'JEV-FGLA-0019', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(279205.5,0), GREATEST(-279205.5,0), 'Payables to Joint Ventures balance - Lourdes Ville - CDO')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(279205.5,0), GREATEST(-279205.5,0), 'Payables to Joint Ventures balance - Lourdes Ville - CDO', v_book, 'ACCOUNTING', 'JEV-FGLA-0019', now());
    END IF;

    -- 2-01-01-140 row 20: Agdao R. Castillo - Kisan Lu Realty
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0020', '2-01-01-140-9020', 'Payables to Joint Ventures - Agdao R. Castillo - Kisan Lu Realty', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0020') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0020', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Agdao R. Castillo - Kisan Lu Realty', 66441.31, 66441.31, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0020')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9020', GREATEST(-66441.31,0), GREATEST(66441.31,0), 'Payables to Joint Ventures balance - Agdao R. Castillo - Kisan Lu Realty')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9020', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-66441.31,0), GREATEST(66441.31,0), 'Payables to Joint Ventures balance - Agdao R. Castillo - Kisan Lu Realty', v_book, 'ACCOUNTING', 'JEV-FGLA-0020', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(66441.31,0), GREATEST(-66441.31,0), 'Payables to Joint Ventures balance - Agdao R. Castillo - Kisan Lu Realty')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(66441.31,0), GREATEST(-66441.31,0), 'Payables to Joint Ventures balance - Agdao R. Castillo - Kisan Lu Realty', v_book, 'ACCOUNTING', 'JEV-FGLA-0020', now());
    END IF;

    -- 2-01-01-140 row 21: Buhangin Estate
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0021', '2-01-01-140-9021', 'Payables to Joint Ventures - Buhangin Estate', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0021') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0021', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Buhangin Estate', 160326.02, 160326.02, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0021')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9021', GREATEST(-160326.02,0), GREATEST(160326.02,0), 'Payables to Joint Ventures balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9021', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-160326.02,0), GREATEST(160326.02,0), 'Payables to Joint Ventures balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLA-0021', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(160326.02,0), GREATEST(-160326.02,0), 'Payables to Joint Ventures balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(160326.02,0), GREATEST(-160326.02,0), 'Payables to Joint Ventures balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLA-0021', now());
    END IF;

    -- 2-01-01-140 row 22: Capitol Homes - Davao City
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0022', '2-01-01-140-9022', 'Payables to Joint Ventures - Capitol Homes - Davao City', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0022') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0022', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Capitol Homes - Davao City', 628578.93, 628578.93, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0022')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9022', GREATEST(628578.93,0), GREATEST(-628578.93,0), 'Payables to Joint Ventures balance - Capitol Homes - Davao City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9022', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(628578.93,0), GREATEST(-628578.93,0), 'Payables to Joint Ventures balance - Capitol Homes - Davao City', v_book, 'ACCOUNTING', 'JEV-FGLA-0022', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-628578.93,0), GREATEST(628578.93,0), 'Payables to Joint Ventures balance - Capitol Homes - Davao City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-628578.93,0), GREATEST(628578.93,0), 'Payables to Joint Ventures balance - Capitol Homes - Davao City', v_book, 'ACCOUNTING', 'JEV-FGLA-0022', now());
    END IF;

    -- 2-01-01-140 row 23: Emily Homes I & II - Davao
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0023', '2-01-01-140-9023', 'Payables to Joint Ventures - Emily Homes I & II - Davao', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0023') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0023', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Emily Homes I & II - Davao', 35468.42, 35468.42, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0023')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9023', GREATEST(-35468.42,0), GREATEST(35468.42,0), 'Payables to Joint Ventures balance - Emily Homes I & II - Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9023', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-35468.42,0), GREATEST(35468.42,0), 'Payables to Joint Ventures balance - Emily Homes I & II - Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0023', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(35468.42,0), GREATEST(-35468.42,0), 'Payables to Joint Ventures balance - Emily Homes I & II - Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(35468.42,0), GREATEST(-35468.42,0), 'Payables to Joint Ventures balance - Emily Homes I & II - Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0023', now());
    END IF;

    -- 2-01-01-140 row 24: Kadayawan Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0024', '2-01-01-140-9024', 'Payables to Joint Ventures - Kadayawan Housing Project', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0024') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0024', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Kadayawan Housing Project', 11609590.56, 11609590.56, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0024')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9024', GREATEST(-11609590.56,0), GREATEST(11609590.56,0), 'Payables to Joint Ventures balance - Kadayawan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9024', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-11609590.56,0), GREATEST(11609590.56,0), 'Payables to Joint Ventures balance - Kadayawan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0024', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(11609590.56,0), GREATEST(-11609590.56,0), 'Payables to Joint Ventures balance - Kadayawan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(11609590.56,0), GREATEST(-11609590.56,0), 'Payables to Joint Ventures balance - Kadayawan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLA-0024', now());
    END IF;

    -- 2-01-01-140 row 25: Ma-a Sites & Services -  Kisan Lu Realty
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0025', '2-01-01-140-9025', 'Payables to Joint Ventures - Ma-a Sites & Services -  Kisan Lu Realty', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0025') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0025', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Ma-a Sites & Services -  Kisan Lu Realty', 315429.0, 315429.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0025')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9025', GREATEST(-315429.0,0), GREATEST(315429.0,0), 'Payables to Joint Ventures balance - Ma-a Sites & Services -  Kisan Lu Realty')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9025', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-315429.0,0), GREATEST(315429.0,0), 'Payables to Joint Ventures balance - Ma-a Sites & Services -  Kisan Lu Realty', v_book, 'ACCOUNTING', 'JEV-FGLA-0025', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(315429.0,0), GREATEST(-315429.0,0), 'Payables to Joint Ventures balance - Ma-a Sites & Services -  Kisan Lu Realty')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(315429.0,0), GREATEST(-315429.0,0), 'Payables to Joint Ventures balance - Ma-a Sites & Services -  Kisan Lu Realty', v_book, 'ACCOUNTING', 'JEV-FGLA-0025', now());
    END IF;

    -- 2-01-01-140 row 26: Mamay Buhangin
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0026', '2-01-01-140-9026', 'Payables to Joint Ventures - Mamay Buhangin', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0026') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0026', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Mamay Buhangin', 261057.66, 261057.66, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0026')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9026', GREATEST(-261057.66,0), GREATEST(261057.66,0), 'Payables to Joint Ventures balance - Mamay Buhangin')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9026', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-261057.66,0), GREATEST(261057.66,0), 'Payables to Joint Ventures balance - Mamay Buhangin', v_book, 'ACCOUNTING', 'JEV-FGLA-0026', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(261057.66,0), GREATEST(-261057.66,0), 'Payables to Joint Ventures balance - Mamay Buhangin')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(261057.66,0), GREATEST(-261057.66,0), 'Payables to Joint Ventures balance - Mamay Buhangin', v_book, 'ACCOUNTING', 'JEV-FGLA-0026', now());
    END IF;

    -- 2-01-01-140 row 27: Mati Housing Project - Davao
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0027', '2-01-01-140-9027', 'Payables to Joint Ventures - Mati Housing Project - Davao', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-01-01-140 row 28: Rosalina Village - Davao
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0028', '2-01-01-140-9028', 'Payables to Joint Ventures - Rosalina Village - Davao', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0028') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0028', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Rosalina Village - Davao', 1287144.91, 1287144.91, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0028')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9028', GREATEST(-1287144.91,0), GREATEST(1287144.91,0), 'Payables to Joint Ventures balance - Rosalina Village - Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9028', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-1287144.91,0), GREATEST(1287144.91,0), 'Payables to Joint Ventures balance - Rosalina Village - Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0028', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1287144.91,0), GREATEST(-1287144.91,0), 'Payables to Joint Ventures balance - Rosalina Village - Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(1287144.91,0), GREATEST(-1287144.91,0), 'Payables to Joint Ventures balance - Rosalina Village - Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0028', now());
    END IF;

    -- 2-01-01-140 row 29: San Lorenzo Village Davao
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0029', '2-01-01-140-9029', 'Payables to Joint Ventures - San Lorenzo Village Davao', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0029') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0029', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - San Lorenzo Village Davao', 176642.32, 176642.32, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0029')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9029', GREATEST(176642.32,0), GREATEST(-176642.32,0), 'Payables to Joint Ventures balance - San Lorenzo Village Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9029', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(176642.32,0), GREATEST(-176642.32,0), 'Payables to Joint Ventures balance - San Lorenzo Village Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0029', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-176642.32,0), GREATEST(176642.32,0), 'Payables to Joint Ventures balance - San Lorenzo Village Davao')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-176642.32,0), GREATEST(176642.32,0), 'Payables to Joint Ventures balance - San Lorenzo Village Davao', v_book, 'ACCOUNTING', 'JEV-FGLA-0029', now());
    END IF;

    -- 2-01-01-140 row 30: Sueno Village Koronadal, South Cotabato
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0030', '2-01-01-140-9030', 'Payables to Joint Ventures - Sueno Village Koronadal, South Cotabato', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0030') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0030', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Sueno Village Koronadal, South Cotabato', 19984.26, 19984.26, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0030')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9030', GREATEST(-19984.26,0), GREATEST(19984.26,0), 'Payables to Joint Ventures balance - Sueno Village Koronadal, South Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9030', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-19984.26,0), GREATEST(19984.26,0), 'Payables to Joint Ventures balance - Sueno Village Koronadal, South Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLA-0030', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(19984.26,0), GREATEST(-19984.26,0), 'Payables to Joint Ventures balance - Sueno Village Koronadal, South Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(19984.26,0), GREATEST(-19984.26,0), 'Payables to Joint Ventures balance - Sueno Village Koronadal, South Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLA-0030', now());
    END IF;

    -- 2-01-01-140 row 31: Tanghal Country Homes -Cotabato City
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLA0031', '2-01-01-140-9031', 'Payables to Joint Ventures - Tanghal Country Homes -Cotabato City', 'Liability', '722', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLA-0031') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLA-0031', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Payables to Joint Ventures balance - Tanghal Country Homes -Cotabato City', 291488.41, 291488.41, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLA-0031')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-01-01-140-9031', GREATEST(-291488.41,0), GREATEST(291488.41,0), 'Payables to Joint Ventures balance - Tanghal Country Homes -Cotabato City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-01-01-140-9031', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-291488.41,0), GREATEST(291488.41,0), 'Payables to Joint Ventures balance - Tanghal Country Homes -Cotabato City', v_book, 'ACCOUNTING', 'JEV-FGLA-0031', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(291488.41,0), GREATEST(-291488.41,0), 'Payables to Joint Ventures balance - Tanghal Country Homes -Cotabato City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(291488.41,0), GREATEST(-291488.41,0), 'Payables to Joint Ventures balance - Tanghal Country Homes -Cotabato City', v_book, 'ACCOUNTING', 'JEV-FGLA-0031', now());
    END IF;

    -- 2-02-01-010 row 1: Regular
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0001', '2-02-01-010-9001', 'Due to BIR - Regular', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0001', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - Regular', 88307.25, 88307.25, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9001', GREATEST(-88307.25,0), GREATEST(88307.25,0), 'Due to BIR balance - Regular')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9001', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-88307.25,0), GREATEST(88307.25,0), 'Due to BIR balance - Regular', v_book, 'ACCOUNTING', 'JEV-FGLB-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(88307.25,0), GREATEST(-88307.25,0), 'Due to BIR balance - Regular')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(88307.25,0), GREATEST(-88307.25,0), 'Due to BIR balance - Regular', v_book, 'ACCOUNTING', 'JEV-FGLB-0001', now());
    END IF;

    -- 2-02-01-010 row 2: 10% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0002', '2-02-01-010-9002', 'Due to BIR - 10% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0002', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 10% Withholding Tax', 72656.66, 72656.66, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9002', GREATEST(-72656.66,0), GREATEST(72656.66,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9002', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-72656.66,0), GREATEST(72656.66,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(72656.66,0), GREATEST(-72656.66,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(72656.66,0), GREATEST(-72656.66,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0002', now());
    END IF;

    -- 2-02-01-010 row 3: 5% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0003', '2-02-01-010-9003', 'Due to BIR - 5% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0003', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 5% Withholding Tax', 792752.69, 792752.69, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9003', GREATEST(-792752.69,0), GREATEST(792752.69,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9003', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-792752.69,0), GREATEST(792752.69,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(792752.69,0), GREATEST(-792752.69,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(792752.69,0), GREATEST(-792752.69,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0003', now());
    END IF;

    -- 2-02-01-010 row 4: 3% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0004', '2-02-01-010-9004', 'Due to BIR - 3% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0004') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0004', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 3% Percentage Tax', 2022380.29, 2022380.29, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0004')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9004', GREATEST(-2022380.29,0), GREATEST(2022380.29,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9004', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-2022380.29,0), GREATEST(2022380.29,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0004', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2022380.29,0), GREATEST(-2022380.29,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(2022380.29,0), GREATEST(-2022380.29,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0004', now());
    END IF;

    -- 2-02-01-010 row 5: 2% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0005', '2-02-01-010-9005', 'Due to BIR - 2% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0005') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0005', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 2% Withholding Tax', 3230664.05, 3230664.05, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0005')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9005', GREATEST(-3230664.05,0), GREATEST(3230664.05,0), 'Due to BIR balance - 2% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9005', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-3230664.05,0), GREATEST(3230664.05,0), 'Due to BIR balance - 2% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0005', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3230664.05,0), GREATEST(-3230664.05,0), 'Due to BIR balance - 2% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(3230664.05,0), GREATEST(-3230664.05,0), 'Due to BIR balance - 2% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0005', now());
    END IF;

    -- 2-02-01-010 row 6: 1% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0006', '2-02-01-010-9006', 'Due to BIR - 1% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0006', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 1% Percentage Tax', 753766.22, 753766.22, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9006', GREATEST(-753766.22,0), GREATEST(753766.22,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9006', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-753766.22,0), GREATEST(753766.22,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(753766.22,0), GREATEST(-753766.22,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(753766.22,0), GREATEST(-753766.22,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0006', now());
    END IF;

    -- 2-02-01-010 row 7: 5% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0007', '2-02-01-010-9007', 'Due to BIR - 5% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0007') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0007', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 5% Withholding Tax', 1628.59, 1628.59, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0007')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9007', GREATEST(-1628.59,0), GREATEST(1628.59,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9007', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-1628.59,0), GREATEST(1628.59,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0007', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1628.59,0), GREATEST(-1628.59,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(1628.59,0), GREATEST(-1628.59,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0007', now());
    END IF;

    -- 2-02-01-010 row 8: 10% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0008', '2-02-01-010-9008', 'Due to BIR - 10% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0008', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 10% Withholding Tax', 5077.88, 5077.88, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9008', GREATEST(-5077.88,0), GREATEST(5077.88,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9008', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-5077.88,0), GREATEST(5077.88,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5077.88,0), GREATEST(-5077.88,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(5077.88,0), GREATEST(-5077.88,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0008', now());
    END IF;

    -- 2-02-01-010 row 9: 1% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0009', '2-02-01-010-9009', 'Due to BIR - 1% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0009', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 1% Percentage Tax', 12126.75, 12126.75, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9009', GREATEST(-12126.75,0), GREATEST(12126.75,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9009', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-12126.75,0), GREATEST(12126.75,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12126.75,0), GREATEST(-12126.75,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(12126.75,0), GREATEST(-12126.75,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0009', now());
    END IF;

    -- 2-02-01-010 row 10: 3% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0010', '2-02-01-010-9010', 'Due to BIR - 3% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0010', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 3% Percentage Tax', 531.18, 531.18, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9010', GREATEST(-531.18,0), GREATEST(531.18,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9010', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-531.18,0), GREATEST(531.18,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(531.18,0), GREATEST(-531.18,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(531.18,0), GREATEST(-531.18,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0010', now());
    END IF;

    -- 2-02-01-010 row 11: 1% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0011', '2-02-01-010-9011', 'Due to BIR - 1% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0011') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0011', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 1% Withholding Tax', 832626.62, 832626.62, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0011')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9011', GREATEST(-832626.62,0), GREATEST(832626.62,0), 'Due to BIR balance - 1% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9011', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-832626.62,0), GREATEST(832626.62,0), 'Due to BIR balance - 1% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0011', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(832626.62,0), GREATEST(-832626.62,0), 'Due to BIR balance - 1% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(832626.62,0), GREATEST(-832626.62,0), 'Due to BIR balance - 1% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0011', now());
    END IF;

    -- 2-02-01-010 row 12: 2% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0012', '2-02-01-010-9012', 'Due to BIR - 2% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0012') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0012', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 2% Withholding Tax', 22540738.0, 22540738.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0012')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9012', GREATEST(-22540738.0,0), GREATEST(22540738.0,0), 'Due to BIR balance - 2% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9012', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-22540738.0,0), GREATEST(22540738.0,0), 'Due to BIR balance - 2% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0012', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(22540738.0,0), GREATEST(-22540738.0,0), 'Due to BIR balance - 2% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(22540738.0,0), GREATEST(-22540738.0,0), 'Due to BIR balance - 2% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0012', now());
    END IF;

    -- 2-02-01-010 row 13: 5% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0013', '2-02-01-010-9013', 'Due to BIR - 5% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0013', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 5% Withholding Tax', 2689203.17, 2689203.17, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9013', GREATEST(-2689203.17,0), GREATEST(2689203.17,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9013', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-2689203.17,0), GREATEST(2689203.17,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2689203.17,0), GREATEST(-2689203.17,0), 'Due to BIR balance - 5% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(2689203.17,0), GREATEST(-2689203.17,0), 'Due to BIR balance - 5% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0013', now());
    END IF;

    -- 2-02-01-010 row 14: 10% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0014', '2-02-01-010-9014', 'Due to BIR - 10% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0014', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 10% Withholding Tax', 588499.91, 588499.91, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9014', GREATEST(-588499.91,0), GREATEST(588499.91,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9014', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-588499.91,0), GREATEST(588499.91,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(588499.91,0), GREATEST(-588499.91,0), 'Due to BIR balance - 10% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(588499.91,0), GREATEST(-588499.91,0), 'Due to BIR balance - 10% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0014', now());
    END IF;

    -- 2-02-01-010 row 15: 15% Withholding Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0015', '2-02-01-010-9015', 'Due to BIR - 15% Withholding Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0015', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 15% Withholding Tax', 38228.26, 38228.26, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9015', GREATEST(-38228.26,0), GREATEST(38228.26,0), 'Due to BIR balance - 15% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9015', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-38228.26,0), GREATEST(38228.26,0), 'Due to BIR balance - 15% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(38228.26,0), GREATEST(-38228.26,0), 'Due to BIR balance - 15% Withholding Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(38228.26,0), GREATEST(-38228.26,0), 'Due to BIR balance - 15% Withholding Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0015', now());
    END IF;

    -- 2-02-01-010 row 16: 1% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0016', '2-02-01-010-9016', 'Due to BIR - 1% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0016', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 1% Percentage Tax', 251688.26, 251688.26, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9016', GREATEST(-251688.26,0), GREATEST(251688.26,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9016', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-251688.26,0), GREATEST(251688.26,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(251688.26,0), GREATEST(-251688.26,0), 'Due to BIR balance - 1% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(251688.26,0), GREATEST(-251688.26,0), 'Due to BIR balance - 1% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0016', now());
    END IF;

    -- 2-02-01-010 row 17: 2% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0017', '2-02-01-010-9017', 'Due to BIR - 2% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0017', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 2% Percentage Tax', 355848.09, 355848.09, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9017', GREATEST(-355848.09,0), GREATEST(355848.09,0), 'Due to BIR balance - 2% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9017', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-355848.09,0), GREATEST(355848.09,0), 'Due to BIR balance - 2% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(355848.09,0), GREATEST(-355848.09,0), 'Due to BIR balance - 2% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(355848.09,0), GREATEST(-355848.09,0), 'Due to BIR balance - 2% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0017', now());
    END IF;

    -- 2-02-01-010 row 18: 3% Percentage Tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0018', '2-02-01-010-9018', 'Due to BIR - 3% Percentage Tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0018', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 3% Percentage Tax', 455239.74, 455239.74, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9018', GREATEST(-455239.74,0), GREATEST(455239.74,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9018', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-455239.74,0), GREATEST(455239.74,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(455239.74,0), GREATEST(-455239.74,0), 'Due to BIR balance - 3% Percentage Tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(455239.74,0), GREATEST(-455239.74,0), 'Due to BIR balance - 3% Percentage Tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0018', now());
    END IF;

    -- 2-02-01-010 row 19: 5% Value Added tax
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLB0019', '2-02-01-010-9019', 'Due to BIR - 5% Value Added tax', 'Liability', '755', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLB-0019') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLB-0019', '2025-07-31', NULL, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, 'Due to BIR balance - 5% Value Added tax', 79331968.33, 79331968.33, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLB-0019')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-010-9019', GREATEST(-79331968.33,0), GREATEST(79331968.33,0), 'Due to BIR balance - 5% Value Added tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-010-9019', EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(-79331968.33,0), GREATEST(79331968.33,0), 'Due to BIR balance - 5% Value Added tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0019', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(79331968.33,0), GREATEST(-79331968.33,0), 'Due to BIR balance - 5% Value Added tax')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-07-31')::smallint, '2025-07-31', GREATEST(79331968.33,0), GREATEST(-79331968.33,0), 'Due to BIR balance - 5% Value Added tax', v_book, 'ACCOUNTING', 'JEV-FGLB-0019', now());
    END IF;

    -- 2-02-01-040 row 1: Medicare
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLC0001', '2-02-01-040-9001', 'Due to PhilHealth - Medicare', 'Liability', '758', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLC-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLC-0001', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to PhilHealth balance - Medicare', 952915.89, 952915.89, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLC-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-040-9001', GREATEST(-952915.89,0), GREATEST(952915.89,0), 'Due to PhilHealth balance - Medicare')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-040-9001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-952915.89,0), GREATEST(952915.89,0), 'Due to PhilHealth balance - Medicare', v_book, 'ACCOUNTING', 'JEV-FGLC-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(952915.89,0), GREATEST(-952915.89,0), 'Due to PhilHealth balance - Medicare')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(952915.89,0), GREATEST(-952915.89,0), 'Due to PhilHealth balance - Medicare', v_book, 'ACCOUNTING', 'JEV-FGLC-0001', now());
    END IF;

    -- 2-02-01-050 row 1: Land Cost of 602nd Brigade Housing Project, 70,002sqm. under
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLD0001', '2-02-01-050-9001', 'Due to NGAs - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato', 'Liability', '759', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLD-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLD-0001', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to NGAs balance - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato', 13090374.0, 13090374.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLD-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-050-9001', GREATEST(-13090374.0,0), GREATEST(13090374.0,0), 'Due to NGAs balance - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-050-9001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-13090374.0,0), GREATEST(13090374.0,0), 'Due to NGAs balance - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLD-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(13090374.0,0), GREATEST(-13090374.0,0), 'Due to NGAs balance - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(13090374.0,0), GREATEST(-13090374.0,0), 'Due to NGAs balance - Land Cost of 602nd Brigade Housing Project, 70,002sqm. under Presidential Proclamation No. 2012, S. 2010 intended for Active and Retired Military Personnel of Brgy. Poblacion and Nasapian, Carmen, Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLD-0001', now());
    END IF;

    -- 2-02-01-060 row 1: Bagong Silang
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0001', '2-02-01-060-9001', 'Due to Other Government Corporations - Bagong Silang', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0001', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bagong Silang', 432049.72, 432049.72, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9001', GREATEST(-432049.72,0), GREATEST(432049.72,0), 'Due to Other Government Corporations balance - Bagong Silang')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-432049.72,0), GREATEST(432049.72,0), 'Due to Other Government Corporations balance - Bagong Silang', v_book, 'ACCOUNTING', 'JEV-FGLE-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(432049.72,0), GREATEST(-432049.72,0), 'Due to Other Government Corporations balance - Bagong Silang')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(432049.72,0), GREATEST(-432049.72,0), 'Due to Other Government Corporations balance - Bagong Silang', v_book, 'ACCOUNTING', 'JEV-FGLE-0001', now());
    END IF;

    -- 2-02-01-060 row 2: Dagat Dagatan Devt. Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0002', '2-02-01-060-9002', 'Due to Other Government Corporations - Dagat Dagatan Devt. Project', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0002', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Dagat Dagatan Devt. Project', 11316095.15, 11316095.15, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9002', GREATEST(-11316095.15,0), GREATEST(11316095.15,0), 'Due to Other Government Corporations balance - Dagat Dagatan Devt. Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9002', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-11316095.15,0), GREATEST(11316095.15,0), 'Due to Other Government Corporations balance - Dagat Dagatan Devt. Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(11316095.15,0), GREATEST(-11316095.15,0), 'Due to Other Government Corporations balance - Dagat Dagatan Devt. Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(11316095.15,0), GREATEST(-11316095.15,0), 'Due to Other Government Corporations balance - Dagat Dagatan Devt. Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0002', now());
    END IF;

    -- 2-02-01-060 row 3: Kalikasan Hills
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0003', '2-02-01-060-9003', 'Due to Other Government Corporations - Kalikasan Hills', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0003', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kalikasan Hills', 71402.24, 71402.24, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9003', GREATEST(-71402.24,0), GREATEST(71402.24,0), 'Due to Other Government Corporations balance - Kalikasan Hills')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9003', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-71402.24,0), GREATEST(71402.24,0), 'Due to Other Government Corporations balance - Kalikasan Hills', v_book, 'ACCOUNTING', 'JEV-FGLE-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(71402.24,0), GREATEST(-71402.24,0), 'Due to Other Government Corporations balance - Kalikasan Hills')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(71402.24,0), GREATEST(-71402.24,0), 'Due to Other Government Corporations balance - Kalikasan Hills', v_book, 'ACCOUNTING', 'JEV-FGLE-0003', now());
    END IF;

    -- 2-02-01-060 row 4: Karangalan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0004', '2-02-01-060-9004', 'Due to Other Government Corporations - Karangalan', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0004') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0004', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Karangalan', 52235.76, 52235.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0004')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9004', GREATEST(-52235.76,0), GREATEST(52235.76,0), 'Due to Other Government Corporations balance - Karangalan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9004', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-52235.76,0), GREATEST(52235.76,0), 'Due to Other Government Corporations balance - Karangalan', v_book, 'ACCOUNTING', 'JEV-FGLE-0004', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(52235.76,0), GREATEST(-52235.76,0), 'Due to Other Government Corporations balance - Karangalan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(52235.76,0), GREATEST(-52235.76,0), 'Due to Other Government Corporations balance - Karangalan', v_book, 'ACCOUNTING', 'JEV-FGLE-0004', now());
    END IF;

    -- 2-02-01-060 row 5: Albina Altura
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0005', '2-02-01-060-9005', 'Due to Other Government Corporations - Albina Altura', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0005') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0005', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Albina Altura', 52002.49, 52002.49, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0005')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9005', GREATEST(-52002.49,0), GREATEST(52002.49,0), 'Due to Other Government Corporations balance - Albina Altura')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9005', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-52002.49,0), GREATEST(52002.49,0), 'Due to Other Government Corporations balance - Albina Altura', v_book, 'ACCOUNTING', 'JEV-FGLE-0005', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(52002.49,0), GREATEST(-52002.49,0), 'Due to Other Government Corporations balance - Albina Altura')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(52002.49,0), GREATEST(-52002.49,0), 'Due to Other Government Corporations balance - Albina Altura', v_book, 'ACCOUNTING', 'JEV-FGLE-0005', now());
    END IF;

    -- 2-02-01-060 row 6: Laperal Estate
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0006', '2-02-01-060-9006', 'Due to Other Government Corporations - Laperal Estate', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0006', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Laperal Estate', 21888.11, 21888.11, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9006', GREATEST(-21888.11,0), GREATEST(21888.11,0), 'Due to Other Government Corporations balance - Laperal Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9006', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-21888.11,0), GREATEST(21888.11,0), 'Due to Other Government Corporations balance - Laperal Estate', v_book, 'ACCOUNTING', 'JEV-FGLE-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(21888.11,0), GREATEST(-21888.11,0), 'Due to Other Government Corporations balance - Laperal Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(21888.11,0), GREATEST(-21888.11,0), 'Due to Other Government Corporations balance - Laperal Estate', v_book, 'ACCOUNTING', 'JEV-FGLE-0006', now());
    END IF;

    -- 2-02-01-060 row 7: San Andres Pasig Line
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0007', '2-02-01-060-9007', 'Due to Other Government Corporations - San Andres Pasig Line', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0007') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0007', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - San Andres Pasig Line', 45979.67, 45979.67, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0007')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9007', GREATEST(-45979.67,0), GREATEST(45979.67,0), 'Due to Other Government Corporations balance - San Andres Pasig Line')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9007', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-45979.67,0), GREATEST(45979.67,0), 'Due to Other Government Corporations balance - San Andres Pasig Line', v_book, 'ACCOUNTING', 'JEV-FGLE-0007', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(45979.67,0), GREATEST(-45979.67,0), 'Due to Other Government Corporations balance - San Andres Pasig Line')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(45979.67,0), GREATEST(-45979.67,0), 'Due to Other Government Corporations balance - San Andres Pasig Line', v_book, 'ACCOUNTING', 'JEV-FGLE-0007', now());
    END IF;

    -- 2-02-01-060 row 8: Sunog Apog
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0008', '2-02-01-060-9008', 'Due to Other Government Corporations - Sunog Apog', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0008', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Sunog Apog', 96878.07, 96878.07, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9008', GREATEST(-96878.07,0), GREATEST(96878.07,0), 'Due to Other Government Corporations balance - Sunog Apog')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9008', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-96878.07,0), GREATEST(96878.07,0), 'Due to Other Government Corporations balance - Sunog Apog', v_book, 'ACCOUNTING', 'JEV-FGLE-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(96878.07,0), GREATEST(-96878.07,0), 'Due to Other Government Corporations balance - Sunog Apog')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(96878.07,0), GREATEST(-96878.07,0), 'Due to Other Government Corporations balance - Sunog Apog', v_book, 'ACCOUNTING', 'JEV-FGLE-0008', now());
    END IF;

    -- 2-02-01-060 row 9: Vitas Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0009', '2-02-01-060-9009', 'Due to Other Government Corporations - Vitas Housing', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0009', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Vitas Housing', 5413023.19, 5413023.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9009', GREATEST(-5413023.19,0), GREATEST(5413023.19,0), 'Due to Other Government Corporations balance - Vitas Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9009', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-5413023.19,0), GREATEST(5413023.19,0), 'Due to Other Government Corporations balance - Vitas Housing', v_book, 'ACCOUNTING', 'JEV-FGLE-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5413023.19,0), GREATEST(-5413023.19,0), 'Due to Other Government Corporations balance - Vitas Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(5413023.19,0), GREATEST(-5413023.19,0), 'Due to Other Government Corporations balance - Vitas Housing', v_book, 'ACCOUNTING', 'JEV-FGLE-0009', now());
    END IF;

    -- 2-02-01-060 row 10: Vitas - Katuparan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0010', '2-02-01-060-9010', 'Due to Other Government Corporations - Vitas - Katuparan', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0010', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Vitas - Katuparan', 42946.5, 42946.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9010', GREATEST(-42946.5,0), GREATEST(42946.5,0), 'Due to Other Government Corporations balance - Vitas - Katuparan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9010', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-42946.5,0), GREATEST(42946.5,0), 'Due to Other Government Corporations balance - Vitas - Katuparan', v_book, 'ACCOUNTING', 'JEV-FGLE-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(42946.5,0), GREATEST(-42946.5,0), 'Due to Other Government Corporations balance - Vitas - Katuparan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(42946.5,0), GREATEST(-42946.5,0), 'Due to Other Government Corporations balance - Vitas - Katuparan', v_book, 'ACCOUNTING', 'JEV-FGLE-0010', now());
    END IF;

    -- 2-02-01-060 row 11: Las Piñas
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0011', '2-02-01-060-9011', 'Due to Other Government Corporations - Las Piñas', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0011') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0011', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Las Piñas', 79801.34, 79801.34, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0011')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9011', GREATEST(-79801.34,0), GREATEST(79801.34,0), 'Due to Other Government Corporations balance - Las Piñas')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9011', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-79801.34,0), GREATEST(79801.34,0), 'Due to Other Government Corporations balance - Las Piñas', v_book, 'ACCOUNTING', 'JEV-FGLE-0011', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(79801.34,0), GREATEST(-79801.34,0), 'Due to Other Government Corporations balance - Las Piñas')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(79801.34,0), GREATEST(-79801.34,0), 'Due to Other Government Corporations balance - Las Piñas', v_book, 'ACCOUNTING', 'JEV-FGLE-0011', now());
    END IF;

    -- 2-02-01-060 row 12: North Daang Hari
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0012', '2-02-01-060-9012', 'Due to Other Government Corporations - North Daang Hari', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0012') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0012', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - North Daang Hari', 134393.05, 134393.05, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0012')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9012', GREATEST(-134393.05,0), GREATEST(134393.05,0), 'Due to Other Government Corporations balance - North Daang Hari')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9012', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-134393.05,0), GREATEST(134393.05,0), 'Due to Other Government Corporations balance - North Daang Hari', v_book, 'ACCOUNTING', 'JEV-FGLE-0012', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(134393.05,0), GREATEST(-134393.05,0), 'Due to Other Government Corporations balance - North Daang Hari')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(134393.05,0), GREATEST(-134393.05,0), 'Due to Other Government Corporations balance - North Daang Hari', v_book, 'ACCOUNTING', 'JEV-FGLE-0012', now());
    END IF;

    -- 2-02-01-060 row 13: PEA - Bernabe
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0013', '2-02-01-060-9013', 'Due to Other Government Corporations - PEA - Bernabe', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0013', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - PEA - Bernabe', 307364.4, 307364.4, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9013', GREATEST(307364.4,0), GREATEST(-307364.4,0), 'Due to Other Government Corporations balance - PEA - Bernabe')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9013', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(307364.4,0), GREATEST(-307364.4,0), 'Due to Other Government Corporations balance - PEA - Bernabe', v_book, 'ACCOUNTING', 'JEV-FGLE-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-307364.4,0), GREATEST(307364.4,0), 'Due to Other Government Corporations balance - PEA - Bernabe')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-307364.4,0), GREATEST(307364.4,0), 'Due to Other Government Corporations balance - PEA - Bernabe', v_book, 'ACCOUNTING', 'JEV-FGLE-0013', now());
    END IF;

    -- 2-02-01-060 row 14: PEA - Lopez
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0014', '2-02-01-060-9014', 'Due to Other Government Corporations - PEA - Lopez', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0014', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - PEA - Lopez', 381498.7, 381498.7, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9014', GREATEST(381498.7,0), GREATEST(-381498.7,0), 'Due to Other Government Corporations balance - PEA - Lopez')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9014', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(381498.7,0), GREATEST(-381498.7,0), 'Due to Other Government Corporations balance - PEA - Lopez', v_book, 'ACCOUNTING', 'JEV-FGLE-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(-381498.7,0), GREATEST(381498.7,0), 'Due to Other Government Corporations balance - PEA - Lopez')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-381498.7,0), GREATEST(381498.7,0), 'Due to Other Government Corporations balance - PEA - Lopez', v_book, 'ACCOUNTING', 'JEV-FGLE-0014', now());
    END IF;

    -- 2-02-01-060 row 15: PEA - Madrigal Property
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0015', '2-02-01-060-9015', 'Due to Other Government Corporations - PEA - Madrigal Property', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0015', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - PEA - Madrigal Property', 257813.97, 257813.97, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9015', GREATEST(-257813.97,0), GREATEST(257813.97,0), 'Due to Other Government Corporations balance - PEA - Madrigal Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9015', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-257813.97,0), GREATEST(257813.97,0), 'Due to Other Government Corporations balance - PEA - Madrigal Property', v_book, 'ACCOUNTING', 'JEV-FGLE-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(257813.97,0), GREATEST(-257813.97,0), 'Due to Other Government Corporations balance - PEA - Madrigal Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(257813.97,0), GREATEST(-257813.97,0), 'Due to Other Government Corporations balance - PEA - Madrigal Property', v_book, 'ACCOUNTING', 'JEV-FGLE-0015', now());
    END IF;

    -- 2-02-01-060 row 16: Senate Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0016', '2-02-01-060-9016', 'Due to Other Government Corporations - Senate Housing Project', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0016', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Senate Housing Project', 193273.48, 193273.48, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9016', GREATEST(-193273.48,0), GREATEST(193273.48,0), 'Due to Other Government Corporations balance - Senate Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9016', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-193273.48,0), GREATEST(193273.48,0), 'Due to Other Government Corporations balance - Senate Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(193273.48,0), GREATEST(-193273.48,0), 'Due to Other Government Corporations balance - Senate Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(193273.48,0), GREATEST(-193273.48,0), 'Due to Other Government Corporations balance - Senate Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0016', now());
    END IF;

    -- 2-02-01-060 row 17: Tramo Lines
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0017', '2-02-01-060-9017', 'Due to Other Government Corporations - Tramo Lines', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0017', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Tramo Lines', 9741.91, 9741.91, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9017', GREATEST(-9741.91,0), GREATEST(9741.91,0), 'Due to Other Government Corporations balance - Tramo Lines')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9017', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-9741.91,0), GREATEST(9741.91,0), 'Due to Other Government Corporations balance - Tramo Lines', v_book, 'ACCOUNTING', 'JEV-FGLE-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9741.91,0), GREATEST(-9741.91,0), 'Due to Other Government Corporations balance - Tramo Lines')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(9741.91,0), GREATEST(-9741.91,0), 'Due to Other Government Corporations balance - Tramo Lines', v_book, 'ACCOUNTING', 'JEV-FGLE-0017', now());
    END IF;

    -- 2-02-01-060 row 18: Barangay Puksuan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0018', '2-02-01-060-9018', 'Due to Other Government Corporations - Barangay Puksuan', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0018', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Barangay Puksuan', 58357.04, 58357.04, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9018', GREATEST(-58357.04,0), GREATEST(58357.04,0), 'Due to Other Government Corporations balance - Barangay Puksuan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9018', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-58357.04,0), GREATEST(58357.04,0), 'Due to Other Government Corporations balance - Barangay Puksuan', v_book, 'ACCOUNTING', 'JEV-FGLE-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(58357.04,0), GREATEST(-58357.04,0), 'Due to Other Government Corporations balance - Barangay Puksuan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(58357.04,0), GREATEST(-58357.04,0), 'Due to Other Government Corporations balance - Barangay Puksuan', v_book, 'ACCOUNTING', 'JEV-FGLE-0018', now());
    END IF;

    -- 2-02-01-060 row 19: San Nicolas Upgrading
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0019', '2-02-01-060-9019', 'Due to Other Government Corporations - San Nicolas Upgrading', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0019') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0019', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - San Nicolas Upgrading', 9625.66, 9625.66, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0019')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9019', GREATEST(-9625.66,0), GREATEST(9625.66,0), 'Due to Other Government Corporations balance - San Nicolas Upgrading')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9019', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-9625.66,0), GREATEST(9625.66,0), 'Due to Other Government Corporations balance - San Nicolas Upgrading', v_book, 'ACCOUNTING', 'JEV-FGLE-0019', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9625.66,0), GREATEST(-9625.66,0), 'Due to Other Government Corporations balance - San Nicolas Upgrading')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(9625.66,0), GREATEST(-9625.66,0), 'Due to Other Government Corporations balance - San Nicolas Upgrading', v_book, 'ACCOUNTING', 'JEV-FGLE-0019', now());
    END IF;

    -- 2-02-01-060 row 20: Bagong Nayon II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0020', '2-02-01-060-9020', 'Due to Other Government Corporations - Bagong Nayon II', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0020') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0020', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bagong Nayon II', 83357.33, 83357.33, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0020')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9020', GREATEST(-83357.33,0), GREATEST(83357.33,0), 'Due to Other Government Corporations balance - Bagong Nayon II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9020', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-83357.33,0), GREATEST(83357.33,0), 'Due to Other Government Corporations balance - Bagong Nayon II', v_book, 'ACCOUNTING', 'JEV-FGLE-0020', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(83357.33,0), GREATEST(-83357.33,0), 'Due to Other Government Corporations balance - Bagong Nayon II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(83357.33,0), GREATEST(-83357.33,0), 'Due to Other Government Corporations balance - Bagong Nayon II', v_book, 'ACCOUNTING', 'JEV-FGLE-0020', now());
    END IF;

    -- 2-02-01-060 row 21: Bahay Masagana
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0021', '2-02-01-060-9021', 'Due to Other Government Corporations - Bahay Masagana', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0021') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0021', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bahay Masagana', 225202.41, 225202.41, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0021')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9021', GREATEST(-225202.41,0), GREATEST(225202.41,0), 'Due to Other Government Corporations balance - Bahay Masagana')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9021', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-225202.41,0), GREATEST(225202.41,0), 'Due to Other Government Corporations balance - Bahay Masagana', v_book, 'ACCOUNTING', 'JEV-FGLE-0021', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(225202.41,0), GREATEST(-225202.41,0), 'Due to Other Government Corporations balance - Bahay Masagana')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(225202.41,0), GREATEST(-225202.41,0), 'Due to Other Government Corporations balance - Bahay Masagana', v_book, 'ACCOUNTING', 'JEV-FGLE-0021', now());
    END IF;

    -- 2-02-01-060 row 22: Bulihan Sites and Services
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0022', '2-02-01-060-9022', 'Due to Other Government Corporations - Bulihan Sites and Services', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0022') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0022', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bulihan Sites and Services', 435715.24, 435715.24, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0022')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9022', GREATEST(-435715.24,0), GREATEST(435715.24,0), 'Due to Other Government Corporations balance - Bulihan Sites and Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9022', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-435715.24,0), GREATEST(435715.24,0), 'Due to Other Government Corporations balance - Bulihan Sites and Services', v_book, 'ACCOUNTING', 'JEV-FGLE-0022', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(435715.24,0), GREATEST(-435715.24,0), 'Due to Other Government Corporations balance - Bulihan Sites and Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(435715.24,0), GREATEST(-435715.24,0), 'Due to Other Government Corporations balance - Bulihan Sites and Services', v_book, 'ACCOUNTING', 'JEV-FGLE-0022', now());
    END IF;

    -- 2-02-01-060 row 23: Bulihan Housing (Daniel and PNG)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0023', '2-02-01-060-9023', 'Due to Other Government Corporations - Bulihan Housing (Daniel and PNG)', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0023') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0023', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bulihan Housing (Daniel and PNG)', 5120.22, 5120.22, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0023')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9023', GREATEST(-5120.22,0), GREATEST(5120.22,0), 'Due to Other Government Corporations balance - Bulihan Housing (Daniel and PNG)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9023', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-5120.22,0), GREATEST(5120.22,0), 'Due to Other Government Corporations balance - Bulihan Housing (Daniel and PNG)', v_book, 'ACCOUNTING', 'JEV-FGLE-0023', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5120.22,0), GREATEST(-5120.22,0), 'Due to Other Government Corporations balance - Bulihan Housing (Daniel and PNG)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(5120.22,0), GREATEST(-5120.22,0), 'Due to Other Government Corporations balance - Bulihan Housing (Daniel and PNG)', v_book, 'ACCOUNTING', 'JEV-FGLE-0023', now());
    END IF;

    -- 2-02-01-060 row 24: Canlubang Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0024', '2-02-01-060-9024', 'Due to Other Government Corporations - Canlubang Housing Project', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0024') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0024', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Canlubang Housing Project', 350599.0, 350599.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0024')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9024', GREATEST(-350599.0,0), GREATEST(350599.0,0), 'Due to Other Government Corporations balance - Canlubang Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9024', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-350599.0,0), GREATEST(350599.0,0), 'Due to Other Government Corporations balance - Canlubang Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0024', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(350599.0,0), GREATEST(-350599.0,0), 'Due to Other Government Corporations balance - Canlubang Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(350599.0,0), GREATEST(-350599.0,0), 'Due to Other Government Corporations balance - Canlubang Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0024', now());
    END IF;

    -- 2-02-01-060 row 25: Dasmariñas Bagong Bayan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0025', '2-02-01-060-9025', 'Due to Other Government Corporations - Dasmariñas Bagong Bayan', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0025') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0025', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Dasmariñas Bagong Bayan', 20599.0, 20599.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0025')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9025', GREATEST(-20599.0,0), GREATEST(20599.0,0), 'Due to Other Government Corporations balance - Dasmariñas Bagong Bayan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9025', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-20599.0,0), GREATEST(20599.0,0), 'Due to Other Government Corporations balance - Dasmariñas Bagong Bayan', v_book, 'ACCOUNTING', 'JEV-FGLE-0025', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(20599.0,0), GREATEST(-20599.0,0), 'Due to Other Government Corporations balance - Dasmariñas Bagong Bayan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(20599.0,0), GREATEST(-20599.0,0), 'Due to Other Government Corporations balance - Dasmariñas Bagong Bayan', v_book, 'ACCOUNTING', 'JEV-FGLE-0025', now());
    END IF;

    -- 2-02-01-060 row 26: GMA
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0026', '2-02-01-060-9026', 'Due to Other Government Corporations - GMA', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0026') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0026', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - GMA', 1895512.72, 1895512.72, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0026')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9026', GREATEST(-1895512.72,0), GREATEST(1895512.72,0), 'Due to Other Government Corporations balance - GMA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9026', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-1895512.72,0), GREATEST(1895512.72,0), 'Due to Other Government Corporations balance - GMA', v_book, 'ACCOUNTING', 'JEV-FGLE-0026', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1895512.72,0), GREATEST(-1895512.72,0), 'Due to Other Government Corporations balance - GMA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(1895512.72,0), GREATEST(-1895512.72,0), 'Due to Other Government Corporations balance - GMA', v_book, 'ACCOUNTING', 'JEV-FGLE-0026', now());
    END IF;

    -- 2-02-01-060 row 27: GMA Carillo
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0027', '2-02-01-060-9027', 'Due to Other Government Corporations - GMA Carillo', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0027') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0027', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - GMA Carillo', 693557.84, 693557.84, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0027')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9027', GREATEST(-693557.84,0), GREATEST(693557.84,0), 'Due to Other Government Corporations balance - GMA Carillo')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9027', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-693557.84,0), GREATEST(693557.84,0), 'Due to Other Government Corporations balance - GMA Carillo', v_book, 'ACCOUNTING', 'JEV-FGLE-0027', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(693557.84,0), GREATEST(-693557.84,0), 'Due to Other Government Corporations balance - GMA Carillo')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(693557.84,0), GREATEST(-693557.84,0), 'Due to Other Government Corporations balance - GMA Carillo', v_book, 'ACCOUNTING', 'JEV-FGLE-0027', now());
    END IF;

    -- 2-02-01-060 row 28: Kapayapaan Ville
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0028', '2-02-01-060-9028', 'Due to Other Government Corporations - Kapayapaan Ville', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0028') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0028', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kapayapaan Ville', 355430.51, 355430.51, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0028')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9028', GREATEST(-355430.51,0), GREATEST(355430.51,0), 'Due to Other Government Corporations balance - Kapayapaan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9028', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-355430.51,0), GREATEST(355430.51,0), 'Due to Other Government Corporations balance - Kapayapaan Ville', v_book, 'ACCOUNTING', 'JEV-FGLE-0028', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(355430.51,0), GREATEST(-355430.51,0), 'Due to Other Government Corporations balance - Kapayapaan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(355430.51,0), GREATEST(-355430.51,0), 'Due to Other Government Corporations balance - Kapayapaan Ville', v_book, 'ACCOUNTING', 'JEV-FGLE-0028', now());
    END IF;

    -- 2-02-01-060 row 29: Kapayapaan Phase II - A1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0029', '2-02-01-060-9029', 'Due to Other Government Corporations - Kapayapaan Phase II - A1', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0029') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0029', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kapayapaan Phase II - A1', 1733115.16, 1733115.16, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0029')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9029', GREATEST(-1733115.16,0), GREATEST(1733115.16,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9029', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-1733115.16,0), GREATEST(1733115.16,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A1', v_book, 'ACCOUNTING', 'JEV-FGLE-0029', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1733115.16,0), GREATEST(-1733115.16,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(1733115.16,0), GREATEST(-1733115.16,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A1', v_book, 'ACCOUNTING', 'JEV-FGLE-0029', now());
    END IF;

    -- 2-02-01-060 row 30: Kapayapaan Phase II - A2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0030', '2-02-01-060-9030', 'Due to Other Government Corporations - Kapayapaan Phase II - A2', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0030') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0030', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kapayapaan Phase II - A2', 1776848.79, 1776848.79, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0030')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9030', GREATEST(-1776848.79,0), GREATEST(1776848.79,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9030', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-1776848.79,0), GREATEST(1776848.79,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A2', v_book, 'ACCOUNTING', 'JEV-FGLE-0030', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1776848.79,0), GREATEST(-1776848.79,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(1776848.79,0), GREATEST(-1776848.79,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II - A2', v_book, 'ACCOUNTING', 'JEV-FGLE-0030', now());
    END IF;

    -- 2-02-01-060 row 31: Kapayapaan Phase II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0031', '2-02-01-060-9031', 'Due to Other Government Corporations - Kapayapaan Phase II', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0031') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0031', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kapayapaan Phase II', 3758870.89, 3758870.89, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0031')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9031', GREATEST(-3758870.89,0), GREATEST(3758870.89,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9031', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-3758870.89,0), GREATEST(3758870.89,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II', v_book, 'ACCOUNTING', 'JEV-FGLE-0031', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3758870.89,0), GREATEST(-3758870.89,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(3758870.89,0), GREATEST(-3758870.89,0), 'Due to Other Government Corporations balance - Kapayapaan Phase II', v_book, 'ACCOUNTING', 'JEV-FGLE-0031', now());
    END IF;

    -- 2-02-01-060 row 32: Bacolod
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0032', '2-02-01-060-9032', 'Due to Other Government Corporations - Bacolod', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0032') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0032', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Bacolod', 18598.61, 18598.61, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0032')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9032', GREATEST(-18598.61,0), GREATEST(18598.61,0), 'Due to Other Government Corporations balance - Bacolod')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9032', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-18598.61,0), GREATEST(18598.61,0), 'Due to Other Government Corporations balance - Bacolod', v_book, 'ACCOUNTING', 'JEV-FGLE-0032', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(18598.61,0), GREATEST(-18598.61,0), 'Due to Other Government Corporations balance - Bacolod')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(18598.61,0), GREATEST(-18598.61,0), 'Due to Other Government Corporations balance - Bacolod', v_book, 'ACCOUNTING', 'JEV-FGLE-0032', now());
    END IF;

    -- 2-02-01-060 row 33: Patag
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0033', '2-02-01-060-9033', 'Due to Other Government Corporations - Patag', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0033') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0033', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Patag', 15477.37, 15477.37, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0033')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9033', GREATEST(-15477.37,0), GREATEST(15477.37,0), 'Due to Other Government Corporations balance - Patag')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9033', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-15477.37,0), GREATEST(15477.37,0), 'Due to Other Government Corporations balance - Patag', v_book, 'ACCOUNTING', 'JEV-FGLE-0033', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(15477.37,0), GREATEST(-15477.37,0), 'Due to Other Government Corporations balance - Patag')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(15477.37,0), GREATEST(-15477.37,0), 'Due to Other Government Corporations balance - Patag', v_book, 'ACCOUNTING', 'JEV-FGLE-0033', now());
    END IF;

    -- 2-02-01-060 row 34: Talisay Sites
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0034', '2-02-01-060-9034', 'Due to Other Government Corporations - Talisay Sites', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0034') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0034', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Talisay Sites', 6452.5, 6452.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0034')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9034', GREATEST(-6452.5,0), GREATEST(6452.5,0), 'Due to Other Government Corporations balance - Talisay Sites')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9034', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-6452.5,0), GREATEST(6452.5,0), 'Due to Other Government Corporations balance - Talisay Sites', v_book, 'ACCOUNTING', 'JEV-FGLE-0034', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6452.5,0), GREATEST(-6452.5,0), 'Due to Other Government Corporations balance - Talisay Sites')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(6452.5,0), GREATEST(-6452.5,0), 'Due to Other Government Corporations balance - Talisay Sites', v_book, 'ACCOUNTING', 'JEV-FGLE-0034', now());
    END IF;

    -- 2-02-01-060 row 35: Alpha Executive Homes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0035', '2-02-01-060-9035', 'Due to Other Government Corporations - Alpha Executive Homes', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0035') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0035', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Alpha Executive Homes', 178633.49, 178633.49, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0035')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9035', GREATEST(-178633.49,0), GREATEST(178633.49,0), 'Due to Other Government Corporations balance - Alpha Executive Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9035', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-178633.49,0), GREATEST(178633.49,0), 'Due to Other Government Corporations balance - Alpha Executive Homes', v_book, 'ACCOUNTING', 'JEV-FGLE-0035', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(178633.49,0), GREATEST(-178633.49,0), 'Due to Other Government Corporations balance - Alpha Executive Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(178633.49,0), GREATEST(-178633.49,0), 'Due to Other Government Corporations balance - Alpha Executive Homes', v_book, 'ACCOUNTING', 'JEV-FGLE-0035', now());
    END IF;

    -- 2-02-01-060 row 36: Buhangin/Piapi/R. Castillo
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0036', '2-02-01-060-9036', 'Due to Other Government Corporations - Buhangin/Piapi/R. Castillo', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0036') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0036', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Buhangin/Piapi/R. Castillo', 105879.86, 105879.86, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0036')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9036', GREATEST(-105879.86,0), GREATEST(105879.86,0), 'Due to Other Government Corporations balance - Buhangin/Piapi/R. Castillo')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9036', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-105879.86,0), GREATEST(105879.86,0), 'Due to Other Government Corporations balance - Buhangin/Piapi/R. Castillo', v_book, 'ACCOUNTING', 'JEV-FGLE-0036', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(105879.86,0), GREATEST(-105879.86,0), 'Due to Other Government Corporations balance - Buhangin/Piapi/R. Castillo')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(105879.86,0), GREATEST(-105879.86,0), 'Due to Other Government Corporations balance - Buhangin/Piapi/R. Castillo', v_book, 'ACCOUNTING', 'JEV-FGLE-0036', now());
    END IF;

    -- 2-02-01-060 row 37: Buhangin Estate
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0037', '2-02-01-060-9037', 'Due to Other Government Corporations - Buhangin Estate', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0037') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0037', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Buhangin Estate', 8587.73, 8587.73, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0037')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9037', GREATEST(-8587.73,0), GREATEST(8587.73,0), 'Due to Other Government Corporations balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9037', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-8587.73,0), GREATEST(8587.73,0), 'Due to Other Government Corporations balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLE-0037', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(8587.73,0), GREATEST(-8587.73,0), 'Due to Other Government Corporations balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(8587.73,0), GREATEST(-8587.73,0), 'Due to Other Government Corporations balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLE-0037', now());
    END IF;

    -- 2-02-01-060 row 38: Emily Subdivision
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0038', '2-02-01-060-9038', 'Due to Other Government Corporations - Emily Subdivision', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0038') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0038', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Emily Subdivision', 190041.23, 190041.23, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0038')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9038', GREATEST(-190041.23,0), GREATEST(190041.23,0), 'Due to Other Government Corporations balance - Emily Subdivision')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9038', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-190041.23,0), GREATEST(190041.23,0), 'Due to Other Government Corporations balance - Emily Subdivision', v_book, 'ACCOUNTING', 'JEV-FGLE-0038', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(190041.23,0), GREATEST(-190041.23,0), 'Due to Other Government Corporations balance - Emily Subdivision')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(190041.23,0), GREATEST(-190041.23,0), 'Due to Other Government Corporations balance - Emily Subdivision', v_book, 'ACCOUNTING', 'JEV-FGLE-0038', now());
    END IF;

    -- 2-02-01-060 row 39: Garcia Ville
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0039', '2-02-01-060-9039', 'Due to Other Government Corporations - Garcia Ville', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0039') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0039', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Garcia Ville', 61177.19, 61177.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0039')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9039', GREATEST(-61177.19,0), GREATEST(61177.19,0), 'Due to Other Government Corporations balance - Garcia Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9039', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-61177.19,0), GREATEST(61177.19,0), 'Due to Other Government Corporations balance - Garcia Ville', v_book, 'ACCOUNTING', 'JEV-FGLE-0039', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(61177.19,0), GREATEST(-61177.19,0), 'Due to Other Government Corporations balance - Garcia Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(61177.19,0), GREATEST(-61177.19,0), 'Due to Other Government Corporations balance - Garcia Ville', v_book, 'ACCOUNTING', 'JEV-FGLE-0039', now());
    END IF;

    -- 2-02-01-060 row 40: Kadayawan Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0040', '2-02-01-060-9040', 'Due to Other Government Corporations - Kadayawan Housing Project', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0040') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0040', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Kadayawan Housing Project', 792191.57, 792191.57, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0040')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9040', GREATEST(-792191.57,0), GREATEST(792191.57,0), 'Due to Other Government Corporations balance - Kadayawan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9040', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-792191.57,0), GREATEST(792191.57,0), 'Due to Other Government Corporations balance - Kadayawan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0040', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(792191.57,0), GREATEST(-792191.57,0), 'Due to Other Government Corporations balance - Kadayawan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(792191.57,0), GREATEST(-792191.57,0), 'Due to Other Government Corporations balance - Kadayawan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0040', now());
    END IF;

    -- 2-02-01-060 row 41: Ma-a Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0041', '2-02-01-060-9041', 'Due to Other Government Corporations - Ma-a Housing', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0041') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0041', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Ma-a Housing', 629539.35, 629539.35, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0041')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9041', GREATEST(-629539.35,0), GREATEST(629539.35,0), 'Due to Other Government Corporations balance - Ma-a Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9041', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-629539.35,0), GREATEST(629539.35,0), 'Due to Other Government Corporations balance - Ma-a Housing', v_book, 'ACCOUNTING', 'JEV-FGLE-0041', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(629539.35,0), GREATEST(-629539.35,0), 'Due to Other Government Corporations balance - Ma-a Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(629539.35,0), GREATEST(-629539.35,0), 'Due to Other Government Corporations balance - Ma-a Housing', v_book, 'ACCOUNTING', 'JEV-FGLE-0041', now());
    END IF;

    -- 2-02-01-060 row 42: Marville Homes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0042', '2-02-01-060-9042', 'Due to Other Government Corporations - Marville Homes', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0042') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0042', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Marville Homes', 115211.3, 115211.3, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0042')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9042', GREATEST(-115211.3,0), GREATEST(115211.3,0), 'Due to Other Government Corporations balance - Marville Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9042', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-115211.3,0), GREATEST(115211.3,0), 'Due to Other Government Corporations balance - Marville Homes', v_book, 'ACCOUNTING', 'JEV-FGLE-0042', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(115211.3,0), GREATEST(-115211.3,0), 'Due to Other Government Corporations balance - Marville Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(115211.3,0), GREATEST(-115211.3,0), 'Due to Other Government Corporations balance - Marville Homes', v_book, 'ACCOUNTING', 'JEV-FGLE-0042', now());
    END IF;

    -- 2-02-01-060 row 43: Niceville Subdivision
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0043', '2-02-01-060-9043', 'Due to Other Government Corporations - Niceville Subdivision', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0043') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0043', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Niceville Subdivision', 99394.03, 99394.03, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0043')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9043', GREATEST(-99394.03,0), GREATEST(99394.03,0), 'Due to Other Government Corporations balance - Niceville Subdivision')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9043', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-99394.03,0), GREATEST(99394.03,0), 'Due to Other Government Corporations balance - Niceville Subdivision', v_book, 'ACCOUNTING', 'JEV-FGLE-0043', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(99394.03,0), GREATEST(-99394.03,0), 'Due to Other Government Corporations balance - Niceville Subdivision')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(99394.03,0), GREATEST(-99394.03,0), 'Due to Other Government Corporations balance - Niceville Subdivision', v_book, 'ACCOUNTING', 'JEV-FGLE-0043', now());
    END IF;

    -- 2-02-01-060 row 44: Rosalina Village III Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0044', '2-02-01-060-9044', 'Due to Other Government Corporations - Rosalina Village III Housing Project', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0044') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0044', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Rosalina Village III Housing Project', 275762.2, 275762.2, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0044')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9044', GREATEST(-275762.2,0), GREATEST(275762.2,0), 'Due to Other Government Corporations balance - Rosalina Village III Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9044', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-275762.2,0), GREATEST(275762.2,0), 'Due to Other Government Corporations balance - Rosalina Village III Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0044', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(275762.2,0), GREATEST(-275762.2,0), 'Due to Other Government Corporations balance - Rosalina Village III Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(275762.2,0), GREATEST(-275762.2,0), 'Due to Other Government Corporations balance - Rosalina Village III Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLE-0044', now());
    END IF;

    -- 2-02-01-060 row 45: Sunrise Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0045', '2-02-01-060-9045', 'Due to Other Government Corporations - Sunrise Village', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0045') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0045', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Sunrise Village', 336625.0, 336625.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0045')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9045', GREATEST(-336625.0,0), GREATEST(336625.0,0), 'Due to Other Government Corporations balance - Sunrise Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9045', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-336625.0,0), GREATEST(336625.0,0), 'Due to Other Government Corporations balance - Sunrise Village', v_book, 'ACCOUNTING', 'JEV-FGLE-0045', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(336625.0,0), GREATEST(-336625.0,0), 'Due to Other Government Corporations balance - Sunrise Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(336625.0,0), GREATEST(-336625.0,0), 'Due to Other Government Corporations balance - Sunrise Village', v_book, 'ACCOUNTING', 'JEV-FGLE-0045', now());
    END IF;

    -- 2-02-01-060 row 46: NHMFC - HOUSING LOAN (01)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0046', '2-02-01-060-9046', 'Due to Other Government Corporations - NHMFC - HOUSING LOAN (01)', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0046') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0046', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - NHMFC - HOUSING LOAN (01)', 65723.09, 65723.09, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0046')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9046', GREATEST(-65723.09,0), GREATEST(65723.09,0), 'Due to Other Government Corporations balance - NHMFC - HOUSING LOAN (01)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9046', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-65723.09,0), GREATEST(65723.09,0), 'Due to Other Government Corporations balance - NHMFC - HOUSING LOAN (01)', v_book, 'ACCOUNTING', 'JEV-FGLE-0046', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(65723.09,0), GREATEST(-65723.09,0), 'Due to Other Government Corporations balance - NHMFC - HOUSING LOAN (01)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(65723.09,0), GREATEST(-65723.09,0), 'Due to Other Government Corporations balance - NHMFC - HOUSING LOAN (01)', v_book, 'ACCOUNTING', 'JEV-FGLE-0046', now());
    END IF;

    -- 2-02-01-060 row 47: Public Estate Authority
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0047', '2-02-01-060-9047', 'Due to Other Government Corporations - Public Estate Authority', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0047') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0047', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Public Estate Authority', 17149570.1, 17149570.1, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0047')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9047', GREATEST(-17149570.1,0), GREATEST(17149570.1,0), 'Due to Other Government Corporations balance - Public Estate Authority')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9047', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-17149570.1,0), GREATEST(17149570.1,0), 'Due to Other Government Corporations balance - Public Estate Authority', v_book, 'ACCOUNTING', 'JEV-FGLE-0047', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(17149570.1,0), GREATEST(-17149570.1,0), 'Due to Other Government Corporations balance - Public Estate Authority')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(17149570.1,0), GREATEST(-17149570.1,0), 'Due to Other Government Corporations balance - Public Estate Authority', v_book, 'ACCOUNTING', 'JEV-FGLE-0047', now());
    END IF;

    -- 2-02-01-060 row 48: Social Security System
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLE0048', '2-02-01-060-9048', 'Due to Other Government Corporations - Social Security System', 'Liability', '760', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLE-0048') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLE-0048', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Due to Other Government Corporations balance - Social Security System', 253184529.19, 253184529.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLE-0048')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-060-9048', GREATEST(-253184529.19,0), GREATEST(253184529.19,0), 'Due to Other Government Corporations balance - Social Security System')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-060-9048', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-253184529.19,0), GREATEST(253184529.19,0), 'Due to Other Government Corporations balance - Social Security System', v_book, 'ACCOUNTING', 'JEV-FGLE-0048', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(253184529.19,0), GREATEST(-253184529.19,0), 'Due to Other Government Corporations balance - Social Security System')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(253184529.19,0), GREATEST(-253184529.19,0), 'Due to Other Government Corporations balance - Social Security System', v_book, 'ACCOUNTING', 'JEV-FGLE-0048', now());
    END IF;

    -- 2-02-01-090 row 1: Urban III - LA# 1821
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLF0001', '2-02-01-090-9001', 'Due to Treasurer of the Philippines - Urban III - LA# 1821', 'Liability', '763', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLF-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLF-0001', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due to Treasurer of the Philippines balance - Urban III - LA# 1821', 95278405.89, 95278405.89, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLF-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-090-9001', GREATEST(-95278405.89,0), GREATEST(95278405.89,0), 'Due to Treasurer of the Philippines balance - Urban III - LA# 1821')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-090-9001', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-95278405.89,0), GREATEST(95278405.89,0), 'Due to Treasurer of the Philippines balance - Urban III - LA# 1821', v_book, 'ACCOUNTING', 'JEV-FGLF-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(95278405.89,0), GREATEST(-95278405.89,0), 'Due to Treasurer of the Philippines balance - Urban III - LA# 1821')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(95278405.89,0), GREATEST(-95278405.89,0), 'Due to Treasurer of the Philippines balance - Urban III - LA# 1821', v_book, 'ACCOUNTING', 'JEV-FGLF-0001', now());
    END IF;

    -- 2-02-01-090 row 2: Dumagok Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLF0002', '2-02-01-090-9002', 'Due to Treasurer of the Philippines - Dumagok Resettlement Project', 'Liability', '763', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLF-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLF-0002', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Due to Treasurer of the Philippines balance - Dumagok Resettlement Project', 9096000.0, 9096000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLF-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-02-01-090-9002', GREATEST(-9096000.0,0), GREATEST(9096000.0,0), 'Due to Treasurer of the Philippines balance - Dumagok Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-02-01-090-9002', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9096000.0,0), GREATEST(9096000.0,0), 'Due to Treasurer of the Philippines balance - Dumagok Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLF-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9096000.0,0), GREATEST(-9096000.0,0), 'Due to Treasurer of the Philippines balance - Dumagok Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9096000.0,0), GREATEST(-9096000.0,0), 'Due to Treasurer of the Philippines balance - Dumagok Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLF-0002', now());
    END IF;

    -- 2-03-01-050 row 1: Collections of CISFA Projects deposited in Main Office bank 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0001', '2-03-01-050-9001', 'Due to Other Funds - Collections of CISFA Projects deposited in Main Office bank account', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0001', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Collections of CISFA Projects deposited in Main Office bank account', 27406616.32, 27406616.32, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9001', GREATEST(-27406616.32,0), GREATEST(27406616.32,0), 'Due to Other Funds balance - Collections of CISFA Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9001', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-27406616.32,0), GREATEST(27406616.32,0), 'Due to Other Funds balance - Collections of CISFA Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(27406616.32,0), GREATEST(-27406616.32,0), 'Due to Other Funds balance - Collections of CISFA Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(27406616.32,0), GREATEST(-27406616.32,0), 'Due to Other Funds balance - Collections of CISFA Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0001', now());
    END IF;

    -- 2-03-01-050 row 2: Construction, survey works and MOOEs
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0002', '2-03-01-050-9002', 'Due to Other Funds - Construction, survey works and MOOEs', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0002', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Construction, survey works and MOOEs', 12335225.71, 12335225.71, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9002', GREATEST(-12335225.71,0), GREATEST(12335225.71,0), 'Due to Other Funds balance - Construction, survey works and MOOEs')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9002', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-12335225.71,0), GREATEST(12335225.71,0), 'Due to Other Funds balance - Construction, survey works and MOOEs', v_book, 'ACCOUNTING', 'JEV-FGLG-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12335225.71,0), GREATEST(-12335225.71,0), 'Due to Other Funds balance - Construction, survey works and MOOEs')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(12335225.71,0), GREATEST(-12335225.71,0), 'Due to Other Funds balance - Construction, survey works and MOOEs', v_book, 'ACCOUNTING', 'JEV-FGLG-0002', now());
    END IF;

    -- 2-03-01-050 row 3: Security Services
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0003', '2-03-01-050-9003', 'Due to Other Funds - Security Services', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0003', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Security Services', 1552309.78, 1552309.78, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9003', GREATEST(-1552309.78,0), GREATEST(1552309.78,0), 'Due to Other Funds balance - Security Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9003', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-1552309.78,0), GREATEST(1552309.78,0), 'Due to Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-FGLG-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1552309.78,0), GREATEST(-1552309.78,0), 'Due to Other Funds balance - Security Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(1552309.78,0), GREATEST(-1552309.78,0), 'Due to Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-FGLG-0003', now());
    END IF;

    -- 2-03-01-050 row 4: Temporary Utilization of CISFA Fund to cover Subsidy Program
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0004', '2-03-01-050-9004', 'Due to Other Funds - Temporary Utilization of CISFA Fund to cover Subsidy Program', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-03-01-050 row 5: ISFs affected by the Supreme Court's Mandamus to clear the M
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0005', '2-03-01-050-9005', 'Due to Other Funds - ISFs affected by the Supreme Court''s Mandamus to clear the Manila Bay Area', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-03-01-050 row 6: Marawi City - MAA Debris Management and Land Acquisition
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0006', '2-03-01-050-9006', 'Due to Other Funds - Marawi City - MAA Debris Management and Land Acquisition', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0006', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Marawi City - MAA Debris Management and Land Acquisition', 150000000.0, 150000000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9006', GREATEST(-150000000.0,0), GREATEST(150000000.0,0), 'Due to Other Funds balance - Marawi City - MAA Debris Management and Land Acquisition')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9006', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-150000000.0,0), GREATEST(150000000.0,0), 'Due to Other Funds balance - Marawi City - MAA Debris Management and Land Acquisition', v_book, 'ACCOUNTING', 'JEV-FGLG-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(150000000.0,0), GREATEST(-150000000.0,0), 'Due to Other Funds balance - Marawi City - MAA Debris Management and Land Acquisition')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(150000000.0,0), GREATEST(-150000000.0,0), 'Due to Other Funds balance - Marawi City - MAA Debris Management and Land Acquisition', v_book, 'ACCOUNTING', 'JEV-FGLG-0006', now());
    END IF;

    -- 2-03-01-050 row 7: Assistance to National Government re: Bayanihan Heal As One 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0007', '2-03-01-050-9007', 'Due to Other Funds - Assistance to National Government re: Bayanihan Heal As One Act', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-03-01-050 row 8: Opening of non-drawing savings accout of NHA Bahay Masagana 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0008', '2-03-01-050-9008', 'Due to Other Funds - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0008', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund', 20000.0, 20000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9008', GREATEST(-20000.0,0), GREATEST(20000.0,0), 'Due to Other Funds balance - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9008', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-20000.0,0), GREATEST(20000.0,0), 'Due to Other Funds balance - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(20000.0,0), GREATEST(-20000.0,0), 'Due to Other Funds balance - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(20000.0,0), GREATEST(-20000.0,0), 'Due to Other Funds balance - Opening of non-drawing savings accout of NHA Bahay Masagana Housing Project was charged from CISFA Funds should be from PEA Trust Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0008', now());
    END IF;

    -- 2-03-01-050 row 9: Refund of cash advances deposited to Main Office bank accoun
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0009', '2-03-01-050-9009', 'Due to Other Funds - Refund of cash advances deposited to Main Office bank account', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0009', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Refund of cash advances deposited to Main Office bank account', 1827286.82, 1827286.82, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9009', GREATEST(-1827286.82,0), GREATEST(1827286.82,0), 'Due to Other Funds balance - Refund of cash advances deposited to Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9009', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-1827286.82,0), GREATEST(1827286.82,0), 'Due to Other Funds balance - Refund of cash advances deposited to Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1827286.82,0), GREATEST(-1827286.82,0), 'Due to Other Funds balance - Refund of cash advances deposited to Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(1827286.82,0), GREATEST(-1827286.82,0), 'Due to Other Funds balance - Refund of cash advances deposited to Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0009', now());
    END IF;

    -- 2-03-01-050 row 10: Proceeds of terminated time deposits of MRH-Welfare Housing 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0010', '2-03-01-050-9010', 'Due to Other Funds - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0010', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund', 25000000.0, 25000000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9010', GREATEST(-25000000.0,0), GREATEST(25000000.0,0), 'Due to Other Funds balance - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9010', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-25000000.0,0), GREATEST(25000000.0,0), 'Due to Other Funds balance - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(25000000.0,0), GREATEST(-25000000.0,0), 'Due to Other Funds balance - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(25000000.0,0), GREATEST(-25000000.0,0), 'Due to Other Funds balance - Proceeds of terminated time deposits of MRH-Welfare Housing Program Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0010', now());
    END IF;

    -- 2-03-01-050 row 11: Settlement to First United Constructors Corporation re: CIAC
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0011', '2-03-01-050-9011', 'Due to Other Funds - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0011') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0011', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003', 176246377.54, 176246377.54, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0011')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9011', GREATEST(-176246377.54,0), GREATEST(176246377.54,0), 'Due to Other Funds balance - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9011', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-176246377.54,0), GREATEST(176246377.54,0), 'Due to Other Funds balance - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003', v_book, 'ACCOUNTING', 'JEV-FGLG-0011', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(176246377.54,0), GREATEST(-176246377.54,0), 'Due to Other Funds balance - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(176246377.54,0), GREATEST(-176246377.54,0), 'Due to Other Funds balance - Settlement to First United Constructors Corporation re: CIAC Case No. 14-2003', v_book, 'ACCOUNTING', 'JEV-FGLG-0011', now());
    END IF;

    -- 2-03-01-050 row 12: Salary Deduction - NHA Employees Loan Awardees
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0012', '2-03-01-050-9012', 'Due to Other Funds - Salary Deduction - NHA Employees Loan Awardees', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-03-01-050 row 13: Collections of PPMO Projects deposited in Main Office bank a
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0013', '2-03-01-050-9013', 'Due to Other Funds - Collections of PPMO Projects deposited in Main Office bank account', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0013', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Collections of PPMO Projects deposited in Main Office bank account', 206903.65, 206903.65, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9013', GREATEST(-206903.65,0), GREATEST(206903.65,0), 'Due to Other Funds balance - Collections of PPMO Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9013', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-206903.65,0), GREATEST(206903.65,0), 'Due to Other Funds balance - Collections of PPMO Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(206903.65,0), GREATEST(-206903.65,0), 'Due to Other Funds balance - Collections of PPMO Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(206903.65,0), GREATEST(-206903.65,0), 'Due to Other Funds balance - Collections of PPMO Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0013', now());
    END IF;

    -- 2-03-01-050 row 14: Construction, survey works and MOOEs
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0014', '2-03-01-050-9014', 'Due to Other Funds - Construction, survey works and MOOEs', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0014', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Construction, survey works and MOOEs', 403915.0, 403915.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9014', GREATEST(-403915.0,0), GREATEST(403915.0,0), 'Due to Other Funds balance - Construction, survey works and MOOEs')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9014', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-403915.0,0), GREATEST(403915.0,0), 'Due to Other Funds balance - Construction, survey works and MOOEs', v_book, 'ACCOUNTING', 'JEV-FGLG-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(403915.0,0), GREATEST(-403915.0,0), 'Due to Other Funds balance - Construction, survey works and MOOEs')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(403915.0,0), GREATEST(-403915.0,0), 'Due to Other Funds balance - Construction, survey works and MOOEs', v_book, 'ACCOUNTING', 'JEV-FGLG-0014', now());
    END IF;

    -- 2-03-01-050 row 15: Security Services
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0015', '2-03-01-050-9015', 'Due to Other Funds - Security Services', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0015', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Security Services', 120596.1, 120596.1, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9015', GREATEST(-120596.1,0), GREATEST(120596.1,0), 'Due to Other Funds balance - Security Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9015', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-120596.1,0), GREATEST(120596.1,0), 'Due to Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-FGLG-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(120596.1,0), GREATEST(-120596.1,0), 'Due to Other Funds balance - Security Services')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(120596.1,0), GREATEST(-120596.1,0), 'Due to Other Funds balance - Security Services', v_book, 'ACCOUNTING', 'JEV-FGLG-0015', now());
    END IF;

    -- 2-03-01-050 row 16: Refund of Unused PPMO Revolving Fund deposited to NHA Genera
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0016', '2-03-01-050-9016', 'Due to Other Funds - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0016', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund', 165914.58, 165914.58, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9016', GREATEST(-165914.58,0), GREATEST(165914.58,0), 'Due to Other Funds balance - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9016', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-165914.58,0), GREATEST(165914.58,0), 'Due to Other Funds balance - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(165914.58,0), GREATEST(-165914.58,0), 'Due to Other Funds balance - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(165914.58,0), GREATEST(-165914.58,0), 'Due to Other Funds balance - Refund of Unused PPMO Revolving Fund deposited to NHA General Fund', v_book, 'ACCOUNTING', 'JEV-FGLG-0016', now());
    END IF;

    -- 2-03-01-050 row 17: Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0017', '2-03-01-050-9017', 'Due to Other Funds - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0017', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3', 1865.96, 1865.96, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9017', GREATEST(-1865.96,0), GREATEST(1865.96,0), 'Due to Other Funds balance - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9017', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-1865.96,0), GREATEST(1865.96,0), 'Due to Other Funds balance - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3', v_book, 'ACCOUNTING', 'JEV-FGLG-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1865.96,0), GREATEST(-1865.96,0), 'Due to Other Funds balance - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(1865.96,0), GREATEST(-1865.96,0), 'Due to Other Funds balance - Interest Earned from PNB-Dolores SA # 2122-2166-0002-7 (COE PPMO)                                   transferred to PNB SA # 262-537224-3', v_book, 'ACCOUNTING', 'JEV-FGLG-0017', now());
    END IF;

    -- 2-03-01-050 row 18: Salaries and Wages
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0018', '2-03-01-050-9018', 'Due to Other Funds - Salaries and Wages', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0018', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Salaries and Wages', 95095.98, 95095.98, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9018', GREATEST(-95095.98,0), GREATEST(95095.98,0), 'Due to Other Funds balance - Salaries and Wages')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9018', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-95095.98,0), GREATEST(95095.98,0), 'Due to Other Funds balance - Salaries and Wages', v_book, 'ACCOUNTING', 'JEV-FGLG-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(95095.98,0), GREATEST(-95095.98,0), 'Due to Other Funds balance - Salaries and Wages')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(95095.98,0), GREATEST(-95095.98,0), 'Due to Other Funds balance - Salaries and Wages', v_book, 'ACCOUNTING', 'JEV-FGLG-0018', now());
    END IF;

    -- 2-03-01-050 row 19: Philippine Health Insurance Corporation (PHIC) Contribution
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0019', '2-03-01-050-9019', 'Due to Other Funds - Philippine Health Insurance Corporation (PHIC) Contribution', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0019') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0019', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Philippine Health Insurance Corporation (PHIC) Contribution', 22253.24, 22253.24, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0019')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9019', GREATEST(-22253.24,0), GREATEST(22253.24,0), 'Due to Other Funds balance - Philippine Health Insurance Corporation (PHIC) Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9019', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-22253.24,0), GREATEST(22253.24,0), 'Due to Other Funds balance - Philippine Health Insurance Corporation (PHIC) Contribution', v_book, 'ACCOUNTING', 'JEV-FGLG-0019', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(22253.24,0), GREATEST(-22253.24,0), 'Due to Other Funds balance - Philippine Health Insurance Corporation (PHIC) Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(22253.24,0), GREATEST(-22253.24,0), 'Due to Other Funds balance - Philippine Health Insurance Corporation (PHIC) Contribution', v_book, 'ACCOUNTING', 'JEV-FGLG-0019', now());
    END IF;

    -- 2-03-01-050 row 20: Government Insurance System Corporation (GSIS) Contribution
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0020', '2-03-01-050-9020', 'Due to Other Funds - Government Insurance System Corporation (GSIS) Contribution', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0020') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0020', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Government Insurance System Corporation (GSIS) Contribution', 71078.97, 71078.97, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0020')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9020', GREATEST(-71078.97,0), GREATEST(71078.97,0), 'Due to Other Funds balance - Government Insurance System Corporation (GSIS) Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9020', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-71078.97,0), GREATEST(71078.97,0), 'Due to Other Funds balance - Government Insurance System Corporation (GSIS) Contribution', v_book, 'ACCOUNTING', 'JEV-FGLG-0020', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(71078.97,0), GREATEST(-71078.97,0), 'Due to Other Funds balance - Government Insurance System Corporation (GSIS) Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(71078.97,0), GREATEST(-71078.97,0), 'Due to Other Funds balance - Government Insurance System Corporation (GSIS) Contribution', v_book, 'ACCOUNTING', 'JEV-FGLG-0020', now());
    END IF;

    -- 2-03-01-050 row 21: Provident Fund Association, Inc. (PFAI) Remittance-Cebu Proj
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0021', '2-03-01-050-9021', 'Due to Other Funds - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0021') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0021', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office', 153850.78, 153850.78, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0021')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9021', GREATEST(-153850.78,0), GREATEST(153850.78,0), 'Due to Other Funds balance - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9021', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-153850.78,0), GREATEST(153850.78,0), 'Due to Other Funds balance - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office', v_book, 'ACCOUNTING', 'JEV-FGLG-0021', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(153850.78,0), GREATEST(-153850.78,0), 'Due to Other Funds balance - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(153850.78,0), GREATEST(-153850.78,0), 'Due to Other Funds balance - Provident Fund Association, Inc. (PFAI) Remittance-Cebu Project Office', v_book, 'ACCOUNTING', 'JEV-FGLG-0021', now());
    END IF;

    -- 2-03-01-050 row 22: Salary Deduction - NHA Employees Awardees
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0022', '2-03-01-050-9022', 'Due to Other Funds - Salary Deduction - NHA Employees Awardees', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-03-01-050 row 23: Collections of NGC Projects deposited in Main Office bank ac
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLG0023', '2-03-01-050-9023', 'Due to Other Funds - Collections of NGC Projects deposited in Main Office bank account', 'Liability', '783', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLG-0023') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLG-0023', '2025-03-31', NULL, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, 'Due to Other Funds balance - Collections of NGC Projects deposited in Main Office bank account', 28787.36, 28787.36, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLG-0023')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-03-01-050-9023', GREATEST(-28787.36,0), GREATEST(28787.36,0), 'Due to Other Funds balance - Collections of NGC Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-03-01-050-9023', EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(-28787.36,0), GREATEST(28787.36,0), 'Due to Other Funds balance - Collections of NGC Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0023', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(28787.36,0), GREATEST(-28787.36,0), 'Due to Other Funds balance - Collections of NGC Projects deposited in Main Office bank account')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-03-31')::smallint, '2025-03-31', GREATEST(28787.36,0), GREATEST(-28787.36,0), 'Due to Other Funds balance - Collections of NGC Projects deposited in Main Office bank account', v_book, 'ACCOUNTING', 'JEV-FGLG-0023', now());
    END IF;

    -- 2-04-01-010 row 1: I. National Government Agencies (NGA)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLH0001', '2-04-01-010-9001', 'Trust Liabilities - I. National Government Agencies (NGA)', 'Liability', '788', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLH-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLH-0001', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Trust Liabilities balance - I. National Government Agencies (NGA)', 3844628303.14, 3844628303.14, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLH-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-04-01-010-9001', GREATEST(-3844628303.14,0), GREATEST(3844628303.14,0), 'Trust Liabilities balance - I. National Government Agencies (NGA)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-04-01-010-9001', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-3844628303.14,0), GREATEST(3844628303.14,0), 'Trust Liabilities balance - I. National Government Agencies (NGA)', v_book, 'ACCOUNTING', 'JEV-FGLH-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3844628303.14,0), GREATEST(-3844628303.14,0), 'Trust Liabilities balance - I. National Government Agencies (NGA)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(3844628303.14,0), GREATEST(-3844628303.14,0), 'Trust Liabilities balance - I. National Government Agencies (NGA)', v_book, 'ACCOUNTING', 'JEV-FGLH-0001', now());
    END IF;

    -- 2-04-01-010 row 2: II. Government-Owned and Controlled Corporations (GOCC)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLH0002', '2-04-01-010-9002', 'Trust Liabilities - II. Government-Owned and Controlled Corporations (GOCC)', 'Liability', '788', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLH-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLH-0002', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Trust Liabilities balance - II. Government-Owned and Controlled Corporations (GOCC)', 824787682.62, 824787682.62, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLH-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-04-01-010-9002', GREATEST(-824787682.62,0), GREATEST(824787682.62,0), 'Trust Liabilities balance - II. Government-Owned and Controlled Corporations (GOCC)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-04-01-010-9002', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-824787682.62,0), GREATEST(824787682.62,0), 'Trust Liabilities balance - II. Government-Owned and Controlled Corporations (GOCC)', v_book, 'ACCOUNTING', 'JEV-FGLH-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(824787682.62,0), GREATEST(-824787682.62,0), 'Trust Liabilities balance - II. Government-Owned and Controlled Corporations (GOCC)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(824787682.62,0), GREATEST(-824787682.62,0), 'Trust Liabilities balance - II. Government-Owned and Controlled Corporations (GOCC)', v_book, 'ACCOUNTING', 'JEV-FGLH-0002', now());
    END IF;

    -- 2-04-01-010 row 3: III. Others
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLH0003', '2-04-01-010-9003', 'Trust Liabilities - III. Others', 'Liability', '788', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLH-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLH-0003', '2025-06-30', NULL, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, 'Trust Liabilities balance - III. Others', 369699311.57, 369699311.57, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLH-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-04-01-010-9003', GREATEST(-369699311.57,0), GREATEST(369699311.57,0), 'Trust Liabilities balance - III. Others')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-04-01-010-9003', EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(-369699311.57,0), GREATEST(369699311.57,0), 'Trust Liabilities balance - III. Others', v_book, 'ACCOUNTING', 'JEV-FGLH-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(369699311.57,0), GREATEST(-369699311.57,0), 'Trust Liabilities balance - III. Others')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-06-30')::smallint, '2025-06-30', GREATEST(369699311.57,0), GREATEST(-369699311.57,0), 'Trust Liabilities balance - III. Others', v_book, 'ACCOUNTING', 'JEV-FGLH-0003', now());
    END IF;

    -- 2-06-01-020 row 1: Main Office
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0001', '2-06-01-020-9001', 'Leave Benefits Payable - Main Office', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0001', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Main Office', 112552380.69, 112552380.69, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9001', GREATEST(-112552380.69,0), GREATEST(112552380.69,0), 'Leave Benefits Payable balance - Main Office')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9001', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-112552380.69,0), GREATEST(112552380.69,0), 'Leave Benefits Payable balance - Main Office', v_book, 'ACCOUNTING', 'JEV-FGLI-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(112552380.69,0), GREATEST(-112552380.69,0), 'Leave Benefits Payable balance - Main Office')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(112552380.69,0), GREATEST(-112552380.69,0), 'Leave Benefits Payable balance - Main Office', v_book, 'ACCOUNTING', 'JEV-FGLI-0001', now());
    END IF;

    -- 2-06-01-020 row 2: NCR-East Sector
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0002', '2-06-01-020-9002', 'Leave Benefits Payable - NCR-East Sector', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0002', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - NCR-East Sector', 26750535.1, 26750535.1, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9002', GREATEST(-26750535.1,0), GREATEST(26750535.1,0), 'Leave Benefits Payable balance - NCR-East Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9002', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-26750535.1,0), GREATEST(26750535.1,0), 'Leave Benefits Payable balance - NCR-East Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(26750535.1,0), GREATEST(-26750535.1,0), 'Leave Benefits Payable balance - NCR-East Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(26750535.1,0), GREATEST(-26750535.1,0), 'Leave Benefits Payable balance - NCR-East Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0002', now());
    END IF;

    -- 2-06-01-020 row 3: NCR-North Sector
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0003', '2-06-01-020-9003', 'Leave Benefits Payable - NCR-North Sector', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0003', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - NCR-North Sector', 22997281.0, 22997281.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9003', GREATEST(-22997281.0,0), GREATEST(22997281.0,0), 'Leave Benefits Payable balance - NCR-North Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9003', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-22997281.0,0), GREATEST(22997281.0,0), 'Leave Benefits Payable balance - NCR-North Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(22997281.0,0), GREATEST(-22997281.0,0), 'Leave Benefits Payable balance - NCR-North Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(22997281.0,0), GREATEST(-22997281.0,0), 'Leave Benefits Payable balance - NCR-North Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0003', now());
    END IF;

    -- 2-06-01-020 row 4: NCR-South Sector
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0004', '2-06-01-020-9004', 'Leave Benefits Payable - NCR-South Sector', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0004') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0004', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - NCR-South Sector', 32858158.82, 32858158.82, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0004')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9004', GREATEST(-32858158.82,0), GREATEST(32858158.82,0), 'Leave Benefits Payable balance - NCR-South Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9004', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-32858158.82,0), GREATEST(32858158.82,0), 'Leave Benefits Payable balance - NCR-South Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0004', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(32858158.82,0), GREATEST(-32858158.82,0), 'Leave Benefits Payable balance - NCR-South Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(32858158.82,0), GREATEST(-32858158.82,0), 'Leave Benefits Payable balance - NCR-South Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0004', now());
    END IF;

    -- 2-06-01-020 row 5: NCR-West Sector
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0005', '2-06-01-020-9005', 'Leave Benefits Payable - NCR-West Sector', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0005') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0005', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - NCR-West Sector', 22885203.14, 22885203.14, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0005')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9005', GREATEST(-22885203.14,0), GREATEST(22885203.14,0), 'Leave Benefits Payable balance - NCR-West Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9005', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-22885203.14,0), GREATEST(22885203.14,0), 'Leave Benefits Payable balance - NCR-West Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0005', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(22885203.14,0), GREATEST(-22885203.14,0), 'Leave Benefits Payable balance - NCR-West Sector')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(22885203.14,0), GREATEST(-22885203.14,0), 'Leave Benefits Payable balance - NCR-West Sector', v_book, 'ACCOUNTING', 'JEV-FGLI-0005', now());
    END IF;

    -- 2-06-01-020 row 6: Region 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0006', '2-06-01-020-9006', 'Leave Benefits Payable - Region 1', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0006', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 1', 5110639.78, 5110639.78, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9006', GREATEST(-5110639.78,0), GREATEST(5110639.78,0), 'Leave Benefits Payable balance - Region 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9006', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-5110639.78,0), GREATEST(5110639.78,0), 'Leave Benefits Payable balance - Region 1', v_book, 'ACCOUNTING', 'JEV-FGLI-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5110639.78,0), GREATEST(-5110639.78,0), 'Leave Benefits Payable balance - Region 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(5110639.78,0), GREATEST(-5110639.78,0), 'Leave Benefits Payable balance - Region 1', v_book, 'ACCOUNTING', 'JEV-FGLI-0006', now());
    END IF;

    -- 2-06-01-020 row 7: Region 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0007', '2-06-01-020-9007', 'Leave Benefits Payable - Region 2', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0007') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0007', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 2', 9568123.21, 9568123.21, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0007')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9007', GREATEST(-9568123.21,0), GREATEST(9568123.21,0), 'Leave Benefits Payable balance - Region 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9007', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9568123.21,0), GREATEST(9568123.21,0), 'Leave Benefits Payable balance - Region 2', v_book, 'ACCOUNTING', 'JEV-FGLI-0007', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9568123.21,0), GREATEST(-9568123.21,0), 'Leave Benefits Payable balance - Region 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9568123.21,0), GREATEST(-9568123.21,0), 'Leave Benefits Payable balance - Region 2', v_book, 'ACCOUNTING', 'JEV-FGLI-0007', now());
    END IF;

    -- 2-06-01-020 row 8: Region 3
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0008', '2-06-01-020-9008', 'Leave Benefits Payable - Region 3', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0008', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 3', 26252130.25, 26252130.25, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9008', GREATEST(-26252130.25,0), GREATEST(26252130.25,0), 'Leave Benefits Payable balance - Region 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9008', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-26252130.25,0), GREATEST(26252130.25,0), 'Leave Benefits Payable balance - Region 3', v_book, 'ACCOUNTING', 'JEV-FGLI-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(26252130.25,0), GREATEST(-26252130.25,0), 'Leave Benefits Payable balance - Region 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(26252130.25,0), GREATEST(-26252130.25,0), 'Leave Benefits Payable balance - Region 3', v_book, 'ACCOUNTING', 'JEV-FGLI-0008', now());
    END IF;

    -- 2-06-01-020 row 9: Region 4
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0009', '2-06-01-020-9009', 'Leave Benefits Payable - Region 4', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0009', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 4', 43359634.39, 43359634.39, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9009', GREATEST(-43359634.39,0), GREATEST(43359634.39,0), 'Leave Benefits Payable balance - Region 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9009', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-43359634.39,0), GREATEST(43359634.39,0), 'Leave Benefits Payable balance - Region 4', v_book, 'ACCOUNTING', 'JEV-FGLI-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(43359634.39,0), GREATEST(-43359634.39,0), 'Leave Benefits Payable balance - Region 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(43359634.39,0), GREATEST(-43359634.39,0), 'Leave Benefits Payable balance - Region 4', v_book, 'ACCOUNTING', 'JEV-FGLI-0009', now());
    END IF;

    -- 2-06-01-020 row 10: Region 5
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0010', '2-06-01-020-9010', 'Leave Benefits Payable - Region 5', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0010', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 5', 21683298.54, 21683298.54, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9010', GREATEST(-21683298.54,0), GREATEST(21683298.54,0), 'Leave Benefits Payable balance - Region 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9010', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-21683298.54,0), GREATEST(21683298.54,0), 'Leave Benefits Payable balance - Region 5', v_book, 'ACCOUNTING', 'JEV-FGLI-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(21683298.54,0), GREATEST(-21683298.54,0), 'Leave Benefits Payable balance - Region 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(21683298.54,0), GREATEST(-21683298.54,0), 'Leave Benefits Payable balance - Region 5', v_book, 'ACCOUNTING', 'JEV-FGLI-0010', now());
    END IF;

    -- 2-06-01-020 row 11: Region 6
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0011', '2-06-01-020-9011', 'Leave Benefits Payable - Region 6', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0011') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0011', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 6', 20215342.25, 20215342.25, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0011')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9011', GREATEST(-20215342.25,0), GREATEST(20215342.25,0), 'Leave Benefits Payable balance - Region 6')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9011', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-20215342.25,0), GREATEST(20215342.25,0), 'Leave Benefits Payable balance - Region 6', v_book, 'ACCOUNTING', 'JEV-FGLI-0011', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(20215342.25,0), GREATEST(-20215342.25,0), 'Leave Benefits Payable balance - Region 6')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(20215342.25,0), GREATEST(-20215342.25,0), 'Leave Benefits Payable balance - Region 6', v_book, 'ACCOUNTING', 'JEV-FGLI-0011', now());
    END IF;

    -- 2-06-01-020 row 12: Region 7
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0012', '2-06-01-020-9012', 'Leave Benefits Payable - Region 7', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0012') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0012', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 7', 19343428.71, 19343428.71, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0012')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9012', GREATEST(-19343428.71,0), GREATEST(19343428.71,0), 'Leave Benefits Payable balance - Region 7')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9012', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-19343428.71,0), GREATEST(19343428.71,0), 'Leave Benefits Payable balance - Region 7', v_book, 'ACCOUNTING', 'JEV-FGLI-0012', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(19343428.71,0), GREATEST(-19343428.71,0), 'Leave Benefits Payable balance - Region 7')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(19343428.71,0), GREATEST(-19343428.71,0), 'Leave Benefits Payable balance - Region 7', v_book, 'ACCOUNTING', 'JEV-FGLI-0012', now());
    END IF;

    -- 2-06-01-020 row 13: Region 8
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0013', '2-06-01-020-9013', 'Leave Benefits Payable - Region 8', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0013', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 8', 17920197.08, 17920197.08, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9013', GREATEST(-17920197.08,0), GREATEST(17920197.08,0), 'Leave Benefits Payable balance - Region 8')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9013', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-17920197.08,0), GREATEST(17920197.08,0), 'Leave Benefits Payable balance - Region 8', v_book, 'ACCOUNTING', 'JEV-FGLI-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(17920197.08,0), GREATEST(-17920197.08,0), 'Leave Benefits Payable balance - Region 8')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(17920197.08,0), GREATEST(-17920197.08,0), 'Leave Benefits Payable balance - Region 8', v_book, 'ACCOUNTING', 'JEV-FGLI-0013', now());
    END IF;

    -- 2-06-01-020 row 14: Region 9
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0014', '2-06-01-020-9014', 'Leave Benefits Payable - Region 9', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0014', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 9', 21078115.63, 21078115.63, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9014', GREATEST(-21078115.63,0), GREATEST(21078115.63,0), 'Leave Benefits Payable balance - Region 9')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9014', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-21078115.63,0), GREATEST(21078115.63,0), 'Leave Benefits Payable balance - Region 9', v_book, 'ACCOUNTING', 'JEV-FGLI-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(21078115.63,0), GREATEST(-21078115.63,0), 'Leave Benefits Payable balance - Region 9')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(21078115.63,0), GREATEST(-21078115.63,0), 'Leave Benefits Payable balance - Region 9', v_book, 'ACCOUNTING', 'JEV-FGLI-0014', now());
    END IF;

    -- 2-06-01-020 row 15: Region 10
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0015', '2-06-01-020-9015', 'Leave Benefits Payable - Region 10', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0015', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 10', 13154242.73, 13154242.73, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9015', GREATEST(-13154242.73,0), GREATEST(13154242.73,0), 'Leave Benefits Payable balance - Region 10')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9015', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-13154242.73,0), GREATEST(13154242.73,0), 'Leave Benefits Payable balance - Region 10', v_book, 'ACCOUNTING', 'JEV-FGLI-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(13154242.73,0), GREATEST(-13154242.73,0), 'Leave Benefits Payable balance - Region 10')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(13154242.73,0), GREATEST(-13154242.73,0), 'Leave Benefits Payable balance - Region 10', v_book, 'ACCOUNTING', 'JEV-FGLI-0015', now());
    END IF;

    -- 2-06-01-020 row 16: Region 11
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0016', '2-06-01-020-9016', 'Leave Benefits Payable - Region 11', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0016', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 11', 21696469.87, 21696469.87, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9016', GREATEST(-21696469.87,0), GREATEST(21696469.87,0), 'Leave Benefits Payable balance - Region 11')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9016', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-21696469.87,0), GREATEST(21696469.87,0), 'Leave Benefits Payable balance - Region 11', v_book, 'ACCOUNTING', 'JEV-FGLI-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(21696469.87,0), GREATEST(-21696469.87,0), 'Leave Benefits Payable balance - Region 11')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(21696469.87,0), GREATEST(-21696469.87,0), 'Leave Benefits Payable balance - Region 11', v_book, 'ACCOUNTING', 'JEV-FGLI-0016', now());
    END IF;

    -- 2-06-01-020 row 17: Region 12
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0017', '2-06-01-020-9017', 'Leave Benefits Payable - Region 12', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0017', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 12', 18440046.42, 18440046.42, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9017', GREATEST(-18440046.42,0), GREATEST(18440046.42,0), 'Leave Benefits Payable balance - Region 12')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9017', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-18440046.42,0), GREATEST(18440046.42,0), 'Leave Benefits Payable balance - Region 12', v_book, 'ACCOUNTING', 'JEV-FGLI-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(18440046.42,0), GREATEST(-18440046.42,0), 'Leave Benefits Payable balance - Region 12')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(18440046.42,0), GREATEST(-18440046.42,0), 'Leave Benefits Payable balance - Region 12', v_book, 'ACCOUNTING', 'JEV-FGLI-0017', now());
    END IF;

    -- 2-06-01-020 row 18: Region 13
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLI0018', '2-06-01-020-9018', 'Leave Benefits Payable - Region 13', 'Liability', '812', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLI-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLI-0018', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Leave Benefits Payable balance - Region 13', 11075328.63, 11075328.63, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLI-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-06-01-020-9018', GREATEST(-11075328.63,0), GREATEST(11075328.63,0), 'Leave Benefits Payable balance - Region 13')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-06-01-020-9018', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-11075328.63,0), GREATEST(11075328.63,0), 'Leave Benefits Payable balance - Region 13', v_book, 'ACCOUNTING', 'JEV-FGLI-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(11075328.63,0), GREATEST(-11075328.63,0), 'Leave Benefits Payable balance - Region 13')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(11075328.63,0), GREATEST(-11075328.63,0), 'Leave Benefits Payable balance - Region 13', v_book, 'ACCOUNTING', 'JEV-FGLI-0018', now());
    END IF;

    -- 2-99-99-990 row 1: Bormaheco
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0001', '2-99-99-990-9001', 'Other Payables - Bormaheco', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0001') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0001', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bormaheco', 18470.86, 18470.86, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0001')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9001', GREATEST(-18470.86,0), GREATEST(18470.86,0), 'Other Payables balance - Bormaheco')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9001', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-18470.86,0), GREATEST(18470.86,0), 'Other Payables balance - Bormaheco', v_book, 'ACCOUNTING', 'JEV-FGLJ-0001', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(18470.86,0), GREATEST(-18470.86,0), 'Other Payables balance - Bormaheco')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(18470.86,0), GREATEST(-18470.86,0), 'Other Payables balance - Bormaheco', v_book, 'ACCOUNTING', 'JEV-FGLJ-0001', now());
    END IF;

    -- 2-99-99-990 row 2: Obesis Zamora
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0002', '2-99-99-990-9002', 'Other Payables - Obesis Zamora', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0002') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0002', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Obesis Zamora', 643740.0, 643740.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0002')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9002', GREATEST(-643740.0,0), GREATEST(643740.0,0), 'Other Payables balance - Obesis Zamora')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9002', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-643740.0,0), GREATEST(643740.0,0), 'Other Payables balance - Obesis Zamora', v_book, 'ACCOUNTING', 'JEV-FGLJ-0002', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(643740.0,0), GREATEST(-643740.0,0), 'Other Payables balance - Obesis Zamora')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(643740.0,0), GREATEST(-643740.0,0), 'Other Payables balance - Obesis Zamora', v_book, 'ACCOUNTING', 'JEV-FGLJ-0002', now());
    END IF;

    -- 2-99-99-990 row 3: Parola Estate Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0003', '2-99-99-990-9003', 'Other Payables - Parola Estate Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0003') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0003', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Parola Estate Project', 1351614.6, 1351614.6, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0003')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9003', GREATEST(-1351614.6,0), GREATEST(1351614.6,0), 'Other Payables balance - Parola Estate Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9003', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1351614.6,0), GREATEST(1351614.6,0), 'Other Payables balance - Parola Estate Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0003', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1351614.6,0), GREATEST(-1351614.6,0), 'Other Payables balance - Parola Estate Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1351614.6,0), GREATEST(-1351614.6,0), 'Other Payables balance - Parola Estate Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0003', now());
    END IF;

    -- 2-99-99-990 row 4: Penafrancia
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0004', '2-99-99-990-9004', 'Other Payables - Penafrancia', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0004') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0004', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Penafrancia', 9524275.03, 9524275.03, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0004')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9004', GREATEST(-9524275.03,0), GREATEST(9524275.03,0), 'Other Payables balance - Penafrancia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9004', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9524275.03,0), GREATEST(9524275.03,0), 'Other Payables balance - Penafrancia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0004', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9524275.03,0), GREATEST(-9524275.03,0), 'Other Payables balance - Penafrancia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9524275.03,0), GREATEST(-9524275.03,0), 'Other Payables balance - Penafrancia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0004', now());
    END IF;

    -- 2-99-99-990 row 5: San Andres/Pasigline Phase I-B
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0005', '2-99-99-990-9005', 'Other Payables - San Andres/Pasigline Phase I-B', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0005') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0005', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - San Andres/Pasigline Phase I-B', 205755.63, 205755.63, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0005')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9005', GREATEST(-205755.63,0), GREATEST(205755.63,0), 'Other Payables balance - San Andres/Pasigline Phase I-B')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9005', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-205755.63,0), GREATEST(205755.63,0), 'Other Payables balance - San Andres/Pasigline Phase I-B', v_book, 'ACCOUNTING', 'JEV-FGLJ-0005', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(205755.63,0), GREATEST(-205755.63,0), 'Other Payables balance - San Andres/Pasigline Phase I-B')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(205755.63,0), GREATEST(-205755.63,0), 'Other Payables balance - San Andres/Pasigline Phase I-B', v_book, 'ACCOUNTING', 'JEV-FGLJ-0005', now());
    END IF;

    -- 2-99-99-990 row 6: SMDRP-(9 five storey MRB)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0006', '2-99-99-990-9006', 'Other Payables - SMDRP-(9 five storey MRB)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0006') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0006', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - SMDRP-(9 five storey MRB)', 12780295.41, 12780295.41, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0006')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9006', GREATEST(-12780295.41,0), GREATEST(12780295.41,0), 'Other Payables balance - SMDRP-(9 five storey MRB)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9006', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-12780295.41,0), GREATEST(12780295.41,0), 'Other Payables balance - SMDRP-(9 five storey MRB)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0006', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12780295.41,0), GREATEST(-12780295.41,0), 'Other Payables balance - SMDRP-(9 five storey MRB)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(12780295.41,0), GREATEST(-12780295.41,0), 'Other Payables balance - SMDRP-(9 five storey MRB)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0006', now());
    END IF;

    -- 2-99-99-990 row 7: Sunog Apog - Manotok Property
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0007', '2-99-99-990-9007', 'Other Payables - Sunog Apog - Manotok Property', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0007') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0007', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Sunog Apog - Manotok Property', 5779013.32, 5779013.32, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0007')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9007', GREATEST(-5779013.32,0), GREATEST(5779013.32,0), 'Other Payables balance - Sunog Apog - Manotok Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9007', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-5779013.32,0), GREATEST(5779013.32,0), 'Other Payables balance - Sunog Apog - Manotok Property', v_book, 'ACCOUNTING', 'JEV-FGLJ-0007', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5779013.32,0), GREATEST(-5779013.32,0), 'Other Payables balance - Sunog Apog - Manotok Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(5779013.32,0), GREATEST(-5779013.32,0), 'Other Payables balance - Sunog Apog - Manotok Property', v_book, 'ACCOUNTING', 'JEV-FGLJ-0007', now());
    END IF;

    -- 2-99-99-990 row 8: Tambunting
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0008', '2-99-99-990-9008', 'Other Payables - Tambunting', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0008') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0008', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tambunting', 22657856.48, 22657856.48, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0008')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9008', GREATEST(-22657856.48,0), GREATEST(22657856.48,0), 'Other Payables balance - Tambunting')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9008', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-22657856.48,0), GREATEST(22657856.48,0), 'Other Payables balance - Tambunting', v_book, 'ACCOUNTING', 'JEV-FGLJ-0008', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(22657856.48,0), GREATEST(-22657856.48,0), 'Other Payables balance - Tambunting')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(22657856.48,0), GREATEST(-22657856.48,0), 'Other Payables balance - Tambunting', v_book, 'ACCOUNTING', 'JEV-FGLJ-0008', now());
    END IF;

    -- 2-99-99-990 row 9: Brgy. Sta Lucia
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0009', '2-99-99-990-9009', 'Other Payables - Brgy. Sta Lucia', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0009') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0009', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Sta Lucia', 9081.8, 9081.8, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0009')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9009', GREATEST(-9081.8,0), GREATEST(9081.8,0), 'Other Payables balance - Brgy. Sta Lucia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9009', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9081.8,0), GREATEST(9081.8,0), 'Other Payables balance - Brgy. Sta Lucia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0009', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9081.8,0), GREATEST(-9081.8,0), 'Other Payables balance - Brgy. Sta Lucia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9081.8,0), GREATEST(-9081.8,0), 'Other Payables balance - Brgy. Sta Lucia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0009', now());
    END IF;

    -- 2-99-99-990 row 10: Brgy. Katipunan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0010', '2-99-99-990-9010', 'Other Payables - Brgy. Katipunan', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0010') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0010', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Katipunan', 10000.0, 10000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0010')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9010', GREATEST(-10000.0,0), GREATEST(10000.0,0), 'Other Payables balance - Brgy. Katipunan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9010', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-10000.0,0), GREATEST(10000.0,0), 'Other Payables balance - Brgy. Katipunan', v_book, 'ACCOUNTING', 'JEV-FGLJ-0010', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(10000.0,0), GREATEST(-10000.0,0), 'Other Payables balance - Brgy. Katipunan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(10000.0,0), GREATEST(-10000.0,0), 'Other Payables balance - Brgy. Katipunan', v_book, 'ACCOUNTING', 'JEV-FGLJ-0010', now());
    END IF;

    -- 2-99-99-990 row 11: Bagong Silang Phase IV
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0011', '2-99-99-990-9011', 'Other Payables - Bagong Silang Phase IV', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0011') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0011', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bagong Silang Phase IV', 5019297.42, 5019297.42, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0011')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9011', GREATEST(-5019297.42,0), GREATEST(5019297.42,0), 'Other Payables balance - Bagong Silang Phase IV')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9011', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-5019297.42,0), GREATEST(5019297.42,0), 'Other Payables balance - Bagong Silang Phase IV', v_book, 'ACCOUNTING', 'JEV-FGLJ-0011', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5019297.42,0), GREATEST(-5019297.42,0), 'Other Payables balance - Bagong Silang Phase IV')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(5019297.42,0), GREATEST(-5019297.42,0), 'Other Payables balance - Bagong Silang Phase IV', v_book, 'ACCOUNTING', 'JEV-FGLJ-0011', now());
    END IF;

    -- 2-99-99-990 row 12: Pkg. 1,2&3
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0012', '2-99-99-990-9012', 'Other Payables - Pkg. 1,2&3', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0012') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0012', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pkg. 1,2&3', 350091.0, 350091.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0012')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9012', GREATEST(-350091.0,0), GREATEST(350091.0,0), 'Other Payables balance - Pkg. 1,2&3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9012', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-350091.0,0), GREATEST(350091.0,0), 'Other Payables balance - Pkg. 1,2&3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0012', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(350091.0,0), GREATEST(-350091.0,0), 'Other Payables balance - Pkg. 1,2&3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(350091.0,0), GREATEST(-350091.0,0), 'Other Payables balance - Pkg. 1,2&3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0012', now());
    END IF;

    -- 2-99-99-990 row 13: Pkg. 4,5&6
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0013', '2-99-99-990-9013', 'Other Payables - Pkg. 4,5&6', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0013') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0013', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pkg. 4,5&6', 137413.41, 137413.41, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0013')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9013', GREATEST(-137413.41,0), GREATEST(137413.41,0), 'Other Payables balance - Pkg. 4,5&6')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9013', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-137413.41,0), GREATEST(137413.41,0), 'Other Payables balance - Pkg. 4,5&6', v_book, 'ACCOUNTING', 'JEV-FGLJ-0013', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(137413.41,0), GREATEST(-137413.41,0), 'Other Payables balance - Pkg. 4,5&6')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(137413.41,0), GREATEST(-137413.41,0), 'Other Payables balance - Pkg. 4,5&6', v_book, 'ACCOUNTING', 'JEV-FGLJ-0013', now());
    END IF;

    -- 2-99-99-990 row 14: Bagong Silang Phase IX
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0014', '2-99-99-990-9014', 'Other Payables - Bagong Silang Phase IX', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0014') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0014', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bagong Silang Phase IX', 423363.59, 423363.59, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0014')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9014', GREATEST(-423363.59,0), GREATEST(423363.59,0), 'Other Payables balance - Bagong Silang Phase IX')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9014', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-423363.59,0), GREATEST(423363.59,0), 'Other Payables balance - Bagong Silang Phase IX', v_book, 'ACCOUNTING', 'JEV-FGLJ-0014', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(423363.59,0), GREATEST(-423363.59,0), 'Other Payables balance - Bagong Silang Phase IX')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(423363.59,0), GREATEST(-423363.59,0), 'Other Payables balance - Bagong Silang Phase IX', v_book, 'ACCOUNTING', 'JEV-FGLJ-0014', now());
    END IF;

    -- 2-99-99-990 row 15: Northville 1  Kasarival
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0015', '2-99-99-990-9015', 'Other Payables - Northville 1  Kasarival', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0015') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0015', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Northville 1  Kasarival', 1085206.07, 1085206.07, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0015')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9015', GREATEST(-1085206.07,0), GREATEST(1085206.07,0), 'Other Payables balance - Northville 1  Kasarival')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9015', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1085206.07,0), GREATEST(1085206.07,0), 'Other Payables balance - Northville 1  Kasarival', v_book, 'ACCOUNTING', 'JEV-FGLJ-0015', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1085206.07,0), GREATEST(-1085206.07,0), 'Other Payables balance - Northville 1  Kasarival')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1085206.07,0), GREATEST(-1085206.07,0), 'Other Payables balance - Northville 1  Kasarival', v_book, 'ACCOUNTING', 'JEV-FGLJ-0015', now());
    END IF;

    -- 2-99-99-990 row 16: Tala Dev't Project Ph II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0016', '2-99-99-990-9016', 'Other Payables - Tala Dev''t Project Ph II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0016') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0016', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tala Dev''t Project Ph II', 247169.27, 247169.27, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0016')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9016', GREATEST(-247169.27,0), GREATEST(247169.27,0), 'Other Payables balance - Tala Dev''t Project Ph II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9016', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-247169.27,0), GREATEST(247169.27,0), 'Other Payables balance - Tala Dev''t Project Ph II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0016', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(247169.27,0), GREATEST(-247169.27,0), 'Other Payables balance - Tala Dev''t Project Ph II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(247169.27,0), GREATEST(-247169.27,0), 'Other Payables balance - Tala Dev''t Project Ph II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0016', now());
    END IF;

    -- 2-99-99-990 row 17: Tala PH2 MRB
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0017', '2-99-99-990-9017', 'Other Payables - Tala PH2 MRB', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0017') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0017', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tala PH2 MRB', 4145226.53, 4145226.53, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0017')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9017', GREATEST(-4145226.53,0), GREATEST(4145226.53,0), 'Other Payables balance - Tala PH2 MRB')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9017', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-4145226.53,0), GREATEST(4145226.53,0), 'Other Payables balance - Tala PH2 MRB', v_book, 'ACCOUNTING', 'JEV-FGLJ-0017', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(4145226.53,0), GREATEST(-4145226.53,0), 'Other Payables balance - Tala PH2 MRB')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(4145226.53,0), GREATEST(-4145226.53,0), 'Other Payables balance - Tala PH2 MRB', v_book, 'ACCOUNTING', 'JEV-FGLJ-0017', now());
    END IF;

    -- 2-99-99-990 row 18: Tala Dev't Project Ph IV
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0018', '2-99-99-990-9018', 'Other Payables - Tala Dev''t Project Ph IV', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0018') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0018', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tala Dev''t Project Ph IV', 3602980.0, 3602980.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0018')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9018', GREATEST(-3602980.0,0), GREATEST(3602980.0,0), 'Other Payables balance - Tala Dev''t Project Ph IV')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9018', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3602980.0,0), GREATEST(3602980.0,0), 'Other Payables balance - Tala Dev''t Project Ph IV', v_book, 'ACCOUNTING', 'JEV-FGLJ-0018', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3602980.0,0), GREATEST(-3602980.0,0), 'Other Payables balance - Tala Dev''t Project Ph IV')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3602980.0,0), GREATEST(-3602980.0,0), 'Other Payables balance - Tala Dev''t Project Ph IV', v_book, 'ACCOUNTING', 'JEV-FGLJ-0018', now());
    END IF;

    -- 2-99-99-990 row 19: Tala Dev't Project Ph V
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0019', '2-99-99-990-9019', 'Other Payables - Tala Dev''t Project Ph V', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0019') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0019', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tala Dev''t Project Ph V', 1010598.11, 1010598.11, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0019')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9019', GREATEST(-1010598.11,0), GREATEST(1010598.11,0), 'Other Payables balance - Tala Dev''t Project Ph V')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9019', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1010598.11,0), GREATEST(1010598.11,0), 'Other Payables balance - Tala Dev''t Project Ph V', v_book, 'ACCOUNTING', 'JEV-FGLJ-0019', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1010598.11,0), GREATEST(-1010598.11,0), 'Other Payables balance - Tala Dev''t Project Ph V')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1010598.11,0), GREATEST(-1010598.11,0), 'Other Payables balance - Tala Dev''t Project Ph V', v_book, 'ACCOUNTING', 'JEV-FGLJ-0019', now());
    END IF;

    -- 2-99-99-990 row 20: Camarin Residences Phase 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0020', '2-99-99-990-9020', 'Other Payables - Camarin Residences Phase 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 21: Camarin Residences Phase 3
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0021', '2-99-99-990-9021', 'Other Payables - Camarin Residences Phase 3', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0021') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0021', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Camarin Residences Phase 3', 23249288.84, 23249288.84, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0021')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9021', GREATEST(-23249288.84,0), GREATEST(23249288.84,0), 'Other Payables balance - Camarin Residences Phase 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9021', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-23249288.84,0), GREATEST(23249288.84,0), 'Other Payables balance - Camarin Residences Phase 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0021', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(23249288.84,0), GREATEST(-23249288.84,0), 'Other Payables balance - Camarin Residences Phase 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(23249288.84,0), GREATEST(-23249288.84,0), 'Other Payables balance - Camarin Residences Phase 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0021', now());
    END IF;

    -- 2-99-99-990 row 22: Camarin Residences Phase 4
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0022', '2-99-99-990-9022', 'Other Payables - Camarin Residences Phase 4', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 23: Panghulo Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0023', '2-99-99-990-9023', 'Other Payables - Panghulo Resettlement Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0023') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0023', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Panghulo Resettlement Project', 4005812.44, 4005812.44, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0023')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9023', GREATEST(-4005812.44,0), GREATEST(4005812.44,0), 'Other Payables balance - Panghulo Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9023', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-4005812.44,0), GREATEST(4005812.44,0), 'Other Payables balance - Panghulo Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0023', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(4005812.44,0), GREATEST(-4005812.44,0), 'Other Payables balance - Panghulo Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(4005812.44,0), GREATEST(-4005812.44,0), 'Other Payables balance - Panghulo Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0023', now());
    END IF;

    -- 2-99-99-990 row 24: Telof Property
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0024', '2-99-99-990-9024', 'Other Payables - Telof Property', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0024') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0024', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Telof Property', 317500.0, 317500.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0024')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9024', GREATEST(-317500.0,0), GREATEST(317500.0,0), 'Other Payables balance - Telof Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9024', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-317500.0,0), GREATEST(317500.0,0), 'Other Payables balance - Telof Property', v_book, 'ACCOUNTING', 'JEV-FGLJ-0024', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(317500.0,0), GREATEST(-317500.0,0), 'Other Payables balance - Telof Property')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(317500.0,0), GREATEST(-317500.0,0), 'Other Payables balance - Telof Property', v_book, 'ACCOUNTING', 'JEV-FGLJ-0024', now());
    END IF;

    -- 2-99-99-990 row 25: Disiplina Village site 5
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0025', '2-99-99-990-9025', 'Other Payables - Disiplina Village site 5', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0025') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0025', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Disiplina Village site 5', 37.75, 37.75, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0025')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9025', GREATEST(-37.75,0), GREATEST(37.75,0), 'Other Payables balance - Disiplina Village site 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9025', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-37.75,0), GREATEST(37.75,0), 'Other Payables balance - Disiplina Village site 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0025', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(37.75,0), GREATEST(-37.75,0), 'Other Payables balance - Disiplina Village site 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(37.75,0), GREATEST(-37.75,0), 'Other Payables balance - Disiplina Village site 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0025', now());
    END IF;

    -- 2-99-99-990 row 26: Brgy. Valencia
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0026', '2-99-99-990-9026', 'Other Payables - Brgy. Valencia', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0026') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0026', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Valencia', 189189.0, 189189.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0026')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9026', GREATEST(-189189.0,0), GREATEST(189189.0,0), 'Other Payables balance - Brgy. Valencia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9026', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-189189.0,0), GREATEST(189189.0,0), 'Other Payables balance - Brgy. Valencia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0026', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(189189.0,0), GREATEST(-189189.0,0), 'Other Payables balance - Brgy. Valencia')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(189189.0,0), GREATEST(-189189.0,0), 'Other Payables balance - Brgy. Valencia', v_book, 'ACCOUNTING', 'JEV-FGLJ-0026', now());
    END IF;

    -- 2-99-99-990 row 27: Sitio Maligaya
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0027', '2-99-99-990-9027', 'Other Payables - Sitio Maligaya', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0027') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0027', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Sitio Maligaya', 3859828.0, 3859828.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0027')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9027', GREATEST(-3859828.0,0), GREATEST(3859828.0,0), 'Other Payables balance - Sitio Maligaya')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9027', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3859828.0,0), GREATEST(3859828.0,0), 'Other Payables balance - Sitio Maligaya', v_book, 'ACCOUNTING', 'JEV-FGLJ-0027', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3859828.0,0), GREATEST(-3859828.0,0), 'Other Payables balance - Sitio Maligaya')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3859828.0,0), GREATEST(-3859828.0,0), 'Other Payables balance - Sitio Maligaya', v_book, 'ACCOUNTING', 'JEV-FGLJ-0027', now());
    END IF;

    -- 2-99-99-990 row 28: NGCHDP Ph 4 Pkg 1 (LRB)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0028', '2-99-99-990-9028', 'Other Payables - NGCHDP Ph 4 Pkg 1 (LRB)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0028') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0028', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - NGCHDP Ph 4 Pkg 1 (LRB)', 12412511.16, 12412511.16, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0028')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9028', GREATEST(-12412511.16,0), GREATEST(12412511.16,0), 'Other Payables balance - NGCHDP Ph 4 Pkg 1 (LRB)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9028', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-12412511.16,0), GREATEST(12412511.16,0), 'Other Payables balance - NGCHDP Ph 4 Pkg 1 (LRB)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0028', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12412511.16,0), GREATEST(-12412511.16,0), 'Other Payables balance - NGCHDP Ph 4 Pkg 1 (LRB)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(12412511.16,0), GREATEST(-12412511.16,0), 'Other Payables balance - NGCHDP Ph 4 Pkg 1 (LRB)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0028', now());
    END IF;

    -- 2-99-99-990 row 29: Camp Gregg- PNP Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0029', '2-99-99-990-9029', 'Other Payables - Camp Gregg- PNP Housing', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0029') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0029', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Camp Gregg- PNP Housing', 7083179.76, 7083179.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0029')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9029', GREATEST(-7083179.76,0), GREATEST(7083179.76,0), 'Other Payables balance - Camp Gregg- PNP Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9029', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-7083179.76,0), GREATEST(7083179.76,0), 'Other Payables balance - Camp Gregg- PNP Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0029', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(7083179.76,0), GREATEST(-7083179.76,0), 'Other Payables balance - Camp Gregg- PNP Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(7083179.76,0), GREATEST(-7083179.76,0), 'Other Payables balance - Camp Gregg- PNP Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0029', now());
    END IF;

    -- 2-99-99-990 row 30: Kalidkid Sur
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0030', '2-99-99-990-9030', 'Other Payables - Kalidkid Sur', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0030') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0030', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Kalidkid Sur', 2864319.91, 2864319.91, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0030')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9030', GREATEST(-2864319.91,0), GREATEST(2864319.91,0), 'Other Payables balance - Kalidkid Sur')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9030', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2864319.91,0), GREATEST(2864319.91,0), 'Other Payables balance - Kalidkid Sur', v_book, 'ACCOUNTING', 'JEV-FGLJ-0030', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2864319.91,0), GREATEST(-2864319.91,0), 'Other Payables balance - Kalidkid Sur')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2864319.91,0), GREATEST(-2864319.91,0), 'Other Payables balance - Kalidkid Sur', v_book, 'ACCOUNTING', 'JEV-FGLJ-0030', now());
    END IF;

    -- 2-99-99-990 row 31: Maniboc
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0031', '2-99-99-990-9031', 'Other Payables - Maniboc', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0031') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0031', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Maniboc', 4912141.55, 4912141.55, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0031')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9031', GREATEST(-4912141.55,0), GREATEST(4912141.55,0), 'Other Payables balance - Maniboc')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9031', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-4912141.55,0), GREATEST(4912141.55,0), 'Other Payables balance - Maniboc', v_book, 'ACCOUNTING', 'JEV-FGLJ-0031', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(4912141.55,0), GREATEST(-4912141.55,0), 'Other Payables balance - Maniboc')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(4912141.55,0), GREATEST(-4912141.55,0), 'Other Payables balance - Maniboc', v_book, 'ACCOUNTING', 'JEV-FGLJ-0031', now());
    END IF;

    -- 2-99-99-990 row 32: Tuba Housing Ph IIIA
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0032', '2-99-99-990-9032', 'Other Payables - Tuba Housing Ph IIIA', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0032') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0032', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tuba Housing Ph IIIA', 1138354.98, 1138354.98, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0032')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9032', GREATEST(-1138354.98,0), GREATEST(1138354.98,0), 'Other Payables balance - Tuba Housing Ph IIIA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9032', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1138354.98,0), GREATEST(1138354.98,0), 'Other Payables balance - Tuba Housing Ph IIIA', v_book, 'ACCOUNTING', 'JEV-FGLJ-0032', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1138354.98,0), GREATEST(-1138354.98,0), 'Other Payables balance - Tuba Housing Ph IIIA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1138354.98,0), GREATEST(-1138354.98,0), 'Other Payables balance - Tuba Housing Ph IIIA', v_book, 'ACCOUNTING', 'JEV-FGLJ-0032', now());
    END IF;

    -- 2-99-99-990 row 33: Tuba Housing Ph IIIB
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0033', '2-99-99-990-9033', 'Other Payables - Tuba Housing Ph IIIB', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0033') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0033', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tuba Housing Ph IIIB', 1029475.97, 1029475.97, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0033')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9033', GREATEST(-1029475.97,0), GREATEST(1029475.97,0), 'Other Payables balance - Tuba Housing Ph IIIB')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9033', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1029475.97,0), GREATEST(1029475.97,0), 'Other Payables balance - Tuba Housing Ph IIIB', v_book, 'ACCOUNTING', 'JEV-FGLJ-0033', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1029475.97,0), GREATEST(-1029475.97,0), 'Other Payables balance - Tuba Housing Ph IIIB')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1029475.97,0), GREATEST(-1029475.97,0), 'Other Payables balance - Tuba Housing Ph IIIB', v_book, 'ACCOUNTING', 'JEV-FGLJ-0033', now());
    END IF;

    -- 2-99-99-990 row 34: Ilagan Res. Project Ph II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0034', '2-99-99-990-9034', 'Other Payables - Ilagan Res. Project Ph II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0034') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0034', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ilagan Res. Project Ph II', 185952.6, 185952.6, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0034')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9034', GREATEST(-185952.6,0), GREATEST(185952.6,0), 'Other Payables balance - Ilagan Res. Project Ph II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9034', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-185952.6,0), GREATEST(185952.6,0), 'Other Payables balance - Ilagan Res. Project Ph II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0034', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(185952.6,0), GREATEST(-185952.6,0), 'Other Payables balance - Ilagan Res. Project Ph II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(185952.6,0), GREATEST(-185952.6,0), 'Other Payables balance - Ilagan Res. Project Ph II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0034', now());
    END IF;

    -- 2-99-99-990 row 35: Nueva Vizcaya State University
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0035', '2-99-99-990-9035', 'Other Payables - Nueva Vizcaya State University', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 36: Scout Ranger 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0036', '2-99-99-990-9036', 'Other Payables - Scout Ranger 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0036') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0036', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Scout Ranger 1', 14889264.85, 14889264.85, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0036')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9036', GREATEST(-14889264.85,0), GREATEST(14889264.85,0), 'Other Payables balance - Scout Ranger 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9036', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-14889264.85,0), GREATEST(14889264.85,0), 'Other Payables balance - Scout Ranger 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0036', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(14889264.85,0), GREATEST(-14889264.85,0), 'Other Payables balance - Scout Ranger 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(14889264.85,0), GREATEST(-14889264.85,0), 'Other Payables balance - Scout Ranger 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0036', now());
    END IF;

    -- 2-99-99-990 row 37: Scout Ranger 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0037', '2-99-99-990-9037', 'Other Payables - Scout Ranger 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0037') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0037', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Scout Ranger 2', 15436589.85, 15436589.85, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0037')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9037', GREATEST(-15436589.85,0), GREATEST(15436589.85,0), 'Other Payables balance - Scout Ranger 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9037', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-15436589.85,0), GREATEST(15436589.85,0), 'Other Payables balance - Scout Ranger 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0037', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(15436589.85,0), GREATEST(-15436589.85,0), 'Other Payables balance - Scout Ranger 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(15436589.85,0), GREATEST(-15436589.85,0), 'Other Payables balance - Scout Ranger 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0037', now());
    END IF;

    -- 2-99-99-990 row 38: Scout Ranger 3
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0038', '2-99-99-990-9038', 'Other Payables - Scout Ranger 3', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0038') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0038', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Scout Ranger 3', 13277026.03, 13277026.03, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0038')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9038', GREATEST(-13277026.03,0), GREATEST(13277026.03,0), 'Other Payables balance - Scout Ranger 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9038', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-13277026.03,0), GREATEST(13277026.03,0), 'Other Payables balance - Scout Ranger 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0038', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(13277026.03,0), GREATEST(-13277026.03,0), 'Other Payables balance - Scout Ranger 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(13277026.03,0), GREATEST(-13277026.03,0), 'Other Payables balance - Scout Ranger 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0038', now());
    END IF;

    -- 2-99-99-990 row 39: Scout Ranger 4
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0039', '2-99-99-990-9039', 'Other Payables - Scout Ranger 4', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0039') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0039', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Scout Ranger 4', 12200084.05, 12200084.05, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0039')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9039', GREATEST(-12200084.05,0), GREATEST(12200084.05,0), 'Other Payables balance - Scout Ranger 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9039', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-12200084.05,0), GREATEST(12200084.05,0), 'Other Payables balance - Scout Ranger 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0039', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12200084.05,0), GREATEST(-12200084.05,0), 'Other Payables balance - Scout Ranger 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(12200084.05,0), GREATEST(-12200084.05,0), 'Other Payables balance - Scout Ranger 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0039', now());
    END IF;

    -- 2-99-99-990 row 40: Rising City Village (Towerville Phase 4 Expansion)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0040', '2-99-99-990-9040', 'Other Payables - Rising City Village (Towerville Phase 4 Expansion)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0040') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0040', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Rising City Village (Towerville Phase 4 Expansion)', 15200220.0, 15200220.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0040')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9040', GREATEST(-15200220.0,0), GREATEST(15200220.0,0), 'Other Payables balance - Rising City Village (Towerville Phase 4 Expansion)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9040', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-15200220.0,0), GREATEST(15200220.0,0), 'Other Payables balance - Rising City Village (Towerville Phase 4 Expansion)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0040', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(15200220.0,0), GREATEST(-15200220.0,0), 'Other Payables balance - Rising City Village (Towerville Phase 4 Expansion)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(15200220.0,0), GREATEST(-15200220.0,0), 'Other Payables balance - Rising City Village (Towerville Phase 4 Expansion)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0040', now());
    END IF;

    -- 2-99-99-990 row 41: Pleasant Hills Package 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0041', '2-99-99-990-9041', 'Other Payables - Pleasant Hills Package 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0041') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0041', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pleasant Hills Package 2', 16315407.05, 16315407.05, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0041')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9041', GREATEST(-16315407.05,0), GREATEST(16315407.05,0), 'Other Payables balance - Pleasant Hills Package 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9041', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-16315407.05,0), GREATEST(16315407.05,0), 'Other Payables balance - Pleasant Hills Package 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0041', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(16315407.05,0), GREATEST(-16315407.05,0), 'Other Payables balance - Pleasant Hills Package 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(16315407.05,0), GREATEST(-16315407.05,0), 'Other Payables balance - Pleasant Hills Package 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0041', now());
    END IF;

    -- 2-99-99-990 row 42: Calauan Sites & Services I
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0042', '2-99-99-990-9042', 'Other Payables - Calauan Sites & Services I', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0042') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0042', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Calauan Sites & Services I', 4461688.79, 4461688.79, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0042')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9042', GREATEST(-4461688.79,0), GREATEST(4461688.79,0), 'Other Payables balance - Calauan Sites & Services I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9042', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-4461688.79,0), GREATEST(4461688.79,0), 'Other Payables balance - Calauan Sites & Services I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0042', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(4461688.79,0), GREATEST(-4461688.79,0), 'Other Payables balance - Calauan Sites & Services I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(4461688.79,0), GREATEST(-4461688.79,0), 'Other Payables balance - Calauan Sites & Services I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0042', now());
    END IF;

    -- 2-99-99-990 row 43: Calauan Sites & Services III
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0043', '2-99-99-990-9043', 'Other Payables - Calauan Sites & Services III', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0043') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0043', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Calauan Sites & Services III', 8691853.16, 8691853.16, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0043')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9043', GREATEST(-8691853.16,0), GREATEST(8691853.16,0), 'Other Payables balance - Calauan Sites & Services III')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9043', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-8691853.16,0), GREATEST(8691853.16,0), 'Other Payables balance - Calauan Sites & Services III', v_book, 'ACCOUNTING', 'JEV-FGLJ-0043', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(8691853.16,0), GREATEST(-8691853.16,0), 'Other Payables balance - Calauan Sites & Services III')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(8691853.16,0), GREATEST(-8691853.16,0), 'Other Payables balance - Calauan Sites & Services III', v_book, 'ACCOUNTING', 'JEV-FGLJ-0043', now());
    END IF;

    -- 2-99-99-990 row 44: DBB Area B - Phase I & II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0044', '2-99-99-990-9044', 'Other Payables - DBB Area B - Phase I & II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0044') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0044', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - DBB Area B - Phase I & II', 45595.5, 45595.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0044')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9044', GREATEST(-45595.5,0), GREATEST(45595.5,0), 'Other Payables balance - DBB Area B - Phase I & II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9044', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-45595.5,0), GREATEST(45595.5,0), 'Other Payables balance - DBB Area B - Phase I & II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0044', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(45595.5,0), GREATEST(-45595.5,0), 'Other Payables balance - DBB Area B - Phase I & II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(45595.5,0), GREATEST(-45595.5,0), 'Other Payables balance - DBB Area B - Phase I & II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0044', now());
    END IF;

    -- 2-99-99-990 row 45: Two Ynares Residences
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0045', '2-99-99-990-9045', 'Other Payables - Two Ynares Residences', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0045') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0045', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Two Ynares Residences', 2352000.0, 2352000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0045')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9045', GREATEST(-2352000.0,0), GREATEST(2352000.0,0), 'Other Payables balance - Two Ynares Residences')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9045', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2352000.0,0), GREATEST(2352000.0,0), 'Other Payables balance - Two Ynares Residences', v_book, 'ACCOUNTING', 'JEV-FGLJ-0045', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2352000.0,0), GREATEST(-2352000.0,0), 'Other Payables balance - Two Ynares Residences')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2352000.0,0), GREATEST(-2352000.0,0), 'Other Payables balance - Two Ynares Residences', v_book, 'ACCOUNTING', 'JEV-FGLJ-0045', now());
    END IF;

    -- 2-99-99-990 row 46: Mayon  Vista   Housing  Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0046', '2-99-99-990-9046', 'Other Payables - Mayon  Vista   Housing  Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0046') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0046', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Mayon  Vista   Housing  Project', 1549528.07, 1549528.07, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0046')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9046', GREATEST(-1549528.07,0), GREATEST(1549528.07,0), 'Other Payables balance - Mayon  Vista   Housing  Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9046', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1549528.07,0), GREATEST(1549528.07,0), 'Other Payables balance - Mayon  Vista   Housing  Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0046', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1549528.07,0), GREATEST(-1549528.07,0), 'Other Payables balance - Mayon  Vista   Housing  Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1549528.07,0), GREATEST(-1549528.07,0), 'Other Payables balance - Mayon  Vista   Housing  Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0046', now());
    END IF;

    -- 2-99-99-990 row 47: Virac Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0047', '2-99-99-990-9047', 'Other Payables - Virac Resettlement Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0047') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0047', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Virac Resettlement Project', 144848.3, 144848.3, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0047')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9047', GREATEST(-144848.3,0), GREATEST(144848.3,0), 'Other Payables balance - Virac Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9047', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-144848.3,0), GREATEST(144848.3,0), 'Other Payables balance - Virac Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0047', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(144848.3,0), GREATEST(-144848.3,0), 'Other Payables balance - Virac Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(144848.3,0), GREATEST(-144848.3,0), 'Other Payables balance - Virac Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0047', now());
    END IF;

    -- 2-99-99-990 row 48: Sea  Breeze Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0048', '2-99-99-990-9048', 'Other Payables - Sea  Breeze Housing', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0048') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0048', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Sea  Breeze Housing', 709430.19, 709430.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0048')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9048', GREATEST(-709430.19,0), GREATEST(709430.19,0), 'Other Payables balance - Sea  Breeze Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9048', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-709430.19,0), GREATEST(709430.19,0), 'Other Payables balance - Sea  Breeze Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0048', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(709430.19,0), GREATEST(-709430.19,0), 'Other Payables balance - Sea  Breeze Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(709430.19,0), GREATEST(-709430.19,0), 'Other Payables balance - Sea  Breeze Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0048', now());
    END IF;

    -- 2-99-99-990 row 49: Pag-asa Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0049', '2-99-99-990-9049', 'Other Payables - Pag-asa Village', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 50: Brgy. Tiza Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0050', '2-99-99-990-9050', 'Other Payables - Brgy. Tiza Housing Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0050') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0050', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Tiza Housing Project', 2258416.2, 2258416.2, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0050')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9050', GREATEST(-2258416.2,0), GREATEST(2258416.2,0), 'Other Payables balance - Brgy. Tiza Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9050', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2258416.2,0), GREATEST(2258416.2,0), 'Other Payables balance - Brgy. Tiza Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0050', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2258416.2,0), GREATEST(-2258416.2,0), 'Other Payables balance - Brgy. Tiza Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2258416.2,0), GREATEST(-2258416.2,0), 'Other Payables balance - Brgy. Tiza Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0050', now());
    END IF;

    -- 2-99-99-990 row 51: Caingin Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0051', '2-99-99-990-9051', 'Other Payables - Caingin Housing', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0051') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0051', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Caingin Housing', 898815.0, 898815.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0051')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9051', GREATEST(-898815.0,0), GREATEST(898815.0,0), 'Other Payables balance - Caingin Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9051', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-898815.0,0), GREATEST(898815.0,0), 'Other Payables balance - Caingin Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0051', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(898815.0,0), GREATEST(-898815.0,0), 'Other Payables balance - Caingin Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(898815.0,0), GREATEST(-898815.0,0), 'Other Payables balance - Caingin Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0051', now());
    END IF;

    -- 2-99-99-990 row 52: Pangayawan HOA, Inc.
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0052', '2-99-99-990-9052', 'Other Payables - Pangayawan HOA, Inc.', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0052') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0052', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pangayawan HOA, Inc.', 63860.0, 63860.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0052')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9052', GREATEST(-63860.0,0), GREATEST(63860.0,0), 'Other Payables balance - Pangayawan HOA, Inc.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9052', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-63860.0,0), GREATEST(63860.0,0), 'Other Payables balance - Pangayawan HOA, Inc.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0052', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(63860.0,0), GREATEST(-63860.0,0), 'Other Payables balance - Pangayawan HOA, Inc.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(63860.0,0), GREATEST(-63860.0,0), 'Other Payables balance - Pangayawan HOA, Inc.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0052', now());
    END IF;

    -- 2-99-99-990 row 53: Batan permanent Housing Site 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0053', '2-99-99-990-9053', 'Other Payables - Batan permanent Housing Site 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0053') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0053', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Batan permanent Housing Site 2', 15339.1, 15339.1, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0053')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9053', GREATEST(-15339.1,0), GREATEST(15339.1,0), 'Other Payables balance - Batan permanent Housing Site 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9053', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-15339.1,0), GREATEST(15339.1,0), 'Other Payables balance - Batan permanent Housing Site 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0053', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(15339.1,0), GREATEST(-15339.1,0), 'Other Payables balance - Batan permanent Housing Site 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(15339.1,0), GREATEST(-15339.1,0), 'Other Payables balance - Batan permanent Housing Site 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0053', now());
    END IF;

    -- 2-99-99-990 row 54: New Washington Homes Site 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0054', '2-99-99-990-9054', 'Other Payables - New Washington Homes Site 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0054') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0054', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - New Washington Homes Site 1', 2977126.04, 2977126.04, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0054')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9054', GREATEST(-2977126.04,0), GREATEST(2977126.04,0), 'Other Payables balance - New Washington Homes Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9054', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2977126.04,0), GREATEST(2977126.04,0), 'Other Payables balance - New Washington Homes Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0054', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2977126.04,0), GREATEST(-2977126.04,0), 'Other Payables balance - New Washington Homes Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2977126.04,0), GREATEST(-2977126.04,0), 'Other Payables balance - New Washington Homes Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0054', now());
    END IF;

    -- 2-99-99-990 row 55: New Washington Homes Site 6a
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0055', '2-99-99-990-9055', 'Other Payables - New Washington Homes Site 6a', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0055') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0055', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - New Washington Homes Site 6a', 1906209.64, 1906209.64, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0055')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9055', GREATEST(-1906209.64,0), GREATEST(1906209.64,0), 'Other Payables balance - New Washington Homes Site 6a')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9055', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1906209.64,0), GREATEST(1906209.64,0), 'Other Payables balance - New Washington Homes Site 6a', v_book, 'ACCOUNTING', 'JEV-FGLJ-0055', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1906209.64,0), GREATEST(-1906209.64,0), 'Other Payables balance - New Washington Homes Site 6a')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1906209.64,0), GREATEST(-1906209.64,0), 'Other Payables balance - New Washington Homes Site 6a', v_book, 'ACCOUNTING', 'JEV-FGLJ-0055', now());
    END IF;

    -- 2-99-99-990 row 56: New Washingtong Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0056', '2-99-99-990-9056', 'Other Payables - New Washingtong Housing Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0056') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0056', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - New Washingtong Housing Project', 6794951.04, 6794951.04, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0056')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9056', GREATEST(-6794951.04,0), GREATEST(6794951.04,0), 'Other Payables balance - New Washingtong Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9056', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-6794951.04,0), GREATEST(6794951.04,0), 'Other Payables balance - New Washingtong Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0056', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6794951.04,0), GREATEST(-6794951.04,0), 'Other Payables balance - New Washingtong Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(6794951.04,0), GREATEST(-6794951.04,0), 'Other Payables balance - New Washingtong Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0056', now());
    END IF;

    -- 2-99-99-990 row 57: Barbaza Residences 2 - NHA's YPHP
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0057', '2-99-99-990-9057', 'Other Payables - Barbaza Residences 2 - NHA''s YPHP', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0057') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0057', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Barbaza Residences 2 - NHA''s YPHP', 1131708.1, 1131708.1, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0057')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9057', GREATEST(-1131708.1,0), GREATEST(1131708.1,0), 'Other Payables balance - Barbaza Residences 2 - NHA''s YPHP')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9057', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1131708.1,0), GREATEST(1131708.1,0), 'Other Payables balance - Barbaza Residences 2 - NHA''s YPHP', v_book, 'ACCOUNTING', 'JEV-FGLJ-0057', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1131708.1,0), GREATEST(-1131708.1,0), 'Other Payables balance - Barbaza Residences 2 - NHA''s YPHP')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1131708.1,0), GREATEST(-1131708.1,0), 'Other Payables balance - Barbaza Residences 2 - NHA''s YPHP', v_book, 'ACCOUNTING', 'JEV-FGLJ-0057', now());
    END IF;

    -- 2-99-99-990 row 58: Bugasong Paradise Ville 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0058', '2-99-99-990-9058', 'Other Payables - Bugasong Paradise Ville 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0058') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0058', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bugasong Paradise Ville 1', 911748.07, 911748.07, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0058')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9058', GREATEST(-911748.07,0), GREATEST(911748.07,0), 'Other Payables balance - Bugasong Paradise Ville 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9058', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-911748.07,0), GREATEST(911748.07,0), 'Other Payables balance - Bugasong Paradise Ville 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0058', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(911748.07,0), GREATEST(-911748.07,0), 'Other Payables balance - Bugasong Paradise Ville 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(911748.07,0), GREATEST(-911748.07,0), 'Other Payables balance - Bugasong Paradise Ville 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0058', now());
    END IF;

    -- 2-99-99-990 row 59: Bugasong Paradise Ville 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0059', '2-99-99-990-9059', 'Other Payables - Bugasong Paradise Ville 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0059') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0059', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bugasong Paradise Ville 2', 1728291.95, 1728291.95, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0059')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9059', GREATEST(-1728291.95,0), GREATEST(1728291.95,0), 'Other Payables balance - Bugasong Paradise Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9059', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1728291.95,0), GREATEST(1728291.95,0), 'Other Payables balance - Bugasong Paradise Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0059', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1728291.95,0), GREATEST(-1728291.95,0), 'Other Payables balance - Bugasong Paradise Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1728291.95,0), GREATEST(-1728291.95,0), 'Other Payables balance - Bugasong Paradise Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0059', now());
    END IF;

    -- 2-99-99-990 row 60: Villa Igtadiao Nuevo Site 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0060', '2-99-99-990-9060', 'Other Payables - Villa Igtadiao Nuevo Site 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 61: Villa Lupa-an Nuevo 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0061', '2-99-99-990-9061', 'Other Payables - Villa Lupa-an Nuevo 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0061') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0061', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Villa Lupa-an Nuevo 1', 2113840.53, 2113840.53, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0061')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9061', GREATEST(-2113840.53,0), GREATEST(2113840.53,0), 'Other Payables balance - Villa Lupa-an Nuevo 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9061', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2113840.53,0), GREATEST(2113840.53,0), 'Other Payables balance - Villa Lupa-an Nuevo 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0061', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2113840.53,0), GREATEST(-2113840.53,0), 'Other Payables balance - Villa Lupa-an Nuevo 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2113840.53,0), GREATEST(-2113840.53,0), 'Other Payables balance - Villa Lupa-an Nuevo 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0061', now());
    END IF;

    -- 2-99-99-990 row 62: Villa Lupa-an Nuevo 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0062', '2-99-99-990-9062', 'Other Payables - Villa Lupa-an Nuevo 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0062') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0062', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Villa Lupa-an Nuevo 2', 1868709.36, 1868709.36, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0062')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9062', GREATEST(-1868709.36,0), GREATEST(1868709.36,0), 'Other Payables balance - Villa Lupa-an Nuevo 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9062', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1868709.36,0), GREATEST(1868709.36,0), 'Other Payables balance - Villa Lupa-an Nuevo 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0062', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1868709.36,0), GREATEST(-1868709.36,0), 'Other Payables balance - Villa Lupa-an Nuevo 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1868709.36,0), GREATEST(-1868709.36,0), 'Other Payables balance - Villa Lupa-an Nuevo 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0062', now());
    END IF;

    -- 2-99-99-990 row 63: Ivisan Ville
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0063', '2-99-99-990-9063', 'Other Payables - Ivisan Ville', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0063') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0063', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ivisan Ville', 2912192.49, 2912192.49, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0063')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9063', GREATEST(-2912192.49,0), GREATEST(2912192.49,0), 'Other Payables balance - Ivisan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9063', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2912192.49,0), GREATEST(2912192.49,0), 'Other Payables balance - Ivisan Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0063', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2912192.49,0), GREATEST(-2912192.49,0), 'Other Payables balance - Ivisan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2912192.49,0), GREATEST(-2912192.49,0), 'Other Payables balance - Ivisan Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0063', now());
    END IF;

    -- 2-99-99-990 row 64: Jamindan Ville
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0064', '2-99-99-990-9064', 'Other Payables - Jamindan Ville', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0064') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0064', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Jamindan Ville', 7146892.3, 7146892.3, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0064')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9064', GREATEST(-7146892.3,0), GREATEST(7146892.3,0), 'Other Payables balance - Jamindan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9064', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-7146892.3,0), GREATEST(7146892.3,0), 'Other Payables balance - Jamindan Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0064', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(7146892.3,0), GREATEST(-7146892.3,0), 'Other Payables balance - Jamindan Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(7146892.3,0), GREATEST(-7146892.3,0), 'Other Payables balance - Jamindan Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0064', now());
    END IF;

    -- 2-99-99-990 row 65: Pontevedra Ville
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0065', '2-99-99-990-9065', 'Other Payables - Pontevedra Ville', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0065') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0065', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pontevedra Ville', 9166687.32, 9166687.32, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0065')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9065', GREATEST(-9166687.32,0), GREATEST(9166687.32,0), 'Other Payables balance - Pontevedra Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9065', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9166687.32,0), GREATEST(9166687.32,0), 'Other Payables balance - Pontevedra Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0065', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9166687.32,0), GREATEST(-9166687.32,0), 'Other Payables balance - Pontevedra Ville')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9166687.32,0), GREATEST(-9166687.32,0), 'Other Payables balance - Pontevedra Ville', v_book, 'ACCOUNTING', 'JEV-FGLJ-0065', now());
    END IF;

    -- 2-99-99-990 row 66: San Jose Ville Site 4
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0066', '2-99-99-990-9066', 'Other Payables - San Jose Ville Site 4', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0066') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0066', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - San Jose Ville Site 4', 4572462.95, 4572462.95, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0066')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9066', GREATEST(-4572462.95,0), GREATEST(4572462.95,0), 'Other Payables balance - San Jose Ville Site 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9066', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-4572462.95,0), GREATEST(4572462.95,0), 'Other Payables balance - San Jose Ville Site 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0066', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(4572462.95,0), GREATEST(-4572462.95,0), 'Other Payables balance - San Jose Ville Site 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(4572462.95,0), GREATEST(-4572462.95,0), 'Other Payables balance - San Jose Ville Site 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0066', now());
    END IF;

    -- 2-99-99-990 row 67: San Jose Ville Site 5
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0067', '2-99-99-990-9067', 'Other Payables - San Jose Ville Site 5', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0067') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0067', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - San Jose Ville Site 5', 12167353.41, 12167353.41, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0067')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9067', GREATEST(-12167353.41,0), GREATEST(12167353.41,0), 'Other Payables balance - San Jose Ville Site 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9067', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-12167353.41,0), GREATEST(12167353.41,0), 'Other Payables balance - San Jose Ville Site 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0067', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(12167353.41,0), GREATEST(-12167353.41,0), 'Other Payables balance - San Jose Ville Site 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(12167353.41,0), GREATEST(-12167353.41,0), 'Other Payables balance - San Jose Ville Site 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0067', now());
    END IF;

    -- 2-99-99-990 row 68: Sapian Ville 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0068', '2-99-99-990-9068', 'Other Payables - Sapian Ville 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0068') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0068', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Sapian Ville 2', 6099523.79, 6099523.79, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0068')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9068', GREATEST(-6099523.79,0), GREATEST(6099523.79,0), 'Other Payables balance - Sapian Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9068', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-6099523.79,0), GREATEST(6099523.79,0), 'Other Payables balance - Sapian Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0068', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6099523.79,0), GREATEST(-6099523.79,0), 'Other Payables balance - Sapian Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(6099523.79,0), GREATEST(-6099523.79,0), 'Other Payables balance - Sapian Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0068', now());
    END IF;

    -- 2-99-99-990 row 69: Paloc-Sool People's Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0069', '2-99-99-990-9069', 'Other Payables - Paloc-Sool People''s Village', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0069') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0069', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Paloc-Sool People''s Village', 6776242.98, 6776242.98, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0069')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9069', GREATEST(-6776242.98,0), GREATEST(6776242.98,0), 'Other Payables balance - Paloc-Sool People''s Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9069', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-6776242.98,0), GREATEST(6776242.98,0), 'Other Payables balance - Paloc-Sool People''s Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0069', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6776242.98,0), GREATEST(-6776242.98,0), 'Other Payables balance - Paloc-Sool People''s Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(6776242.98,0), GREATEST(-6776242.98,0), 'Other Payables balance - Paloc-Sool People''s Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0069', now());
    END IF;

    -- 2-99-99-990 row 70: Villa Regenaracion Site 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0070', '2-99-99-990-9070', 'Other Payables - Villa Regenaracion Site 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0070') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0070', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Villa Regenaracion Site 1', 1973312.84, 1973312.84, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0070')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9070', GREATEST(-1973312.84,0), GREATEST(1973312.84,0), 'Other Payables balance - Villa Regenaracion Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9070', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1973312.84,0), GREATEST(1973312.84,0), 'Other Payables balance - Villa Regenaracion Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0070', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1973312.84,0), GREATEST(-1973312.84,0), 'Other Payables balance - Villa Regenaracion Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1973312.84,0), GREATEST(-1973312.84,0), 'Other Payables balance - Villa Regenaracion Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0070', now());
    END IF;

    -- 2-99-99-990 row 71: Villa Regenaracion Site 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0071', '2-99-99-990-9071', 'Other Payables - Villa Regenaracion Site 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0071') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0071', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Villa Regenaracion Site 2', 1891299.5, 1891299.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0071')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9071', GREATEST(-1891299.5,0), GREATEST(1891299.5,0), 'Other Payables balance - Villa Regenaracion Site 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9071', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1891299.5,0), GREATEST(1891299.5,0), 'Other Payables balance - Villa Regenaracion Site 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0071', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1891299.5,0), GREATEST(-1891299.5,0), 'Other Payables balance - Villa Regenaracion Site 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1891299.5,0), GREATEST(-1891299.5,0), 'Other Payables balance - Villa Regenaracion Site 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0071', now());
    END IF;

    -- 2-99-99-990 row 72: Sagrado Villas
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0072', '2-99-99-990-9072', 'Other Payables - Sagrado Villas', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0072') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0072', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Sagrado Villas', 1231735.0, 1231735.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0072')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9072', GREATEST(-1231735.0,0), GREATEST(1231735.0,0), 'Other Payables balance - Sagrado Villas')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9072', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1231735.0,0), GREATEST(1231735.0,0), 'Other Payables balance - Sagrado Villas', v_book, 'ACCOUNTING', 'JEV-FGLJ-0072', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1231735.0,0), GREATEST(-1231735.0,0), 'Other Payables balance - Sagrado Villas')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1231735.0,0), GREATEST(-1231735.0,0), 'Other Payables balance - Sagrado Villas', v_book, 'ACCOUNTING', 'JEV-FGLJ-0072', now());
    END IF;

    -- 2-99-99-990 row 73: St. Patrick Homes 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0073', '2-99-99-990-9073', 'Other Payables - St. Patrick Homes 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0073') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0073', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - St. Patrick Homes 1', 296515.19, 296515.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0073')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9073', GREATEST(-296515.19,0), GREATEST(296515.19,0), 'Other Payables balance - St. Patrick Homes 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9073', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-296515.19,0), GREATEST(296515.19,0), 'Other Payables balance - St. Patrick Homes 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0073', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(296515.19,0), GREATEST(-296515.19,0), 'Other Payables balance - St. Patrick Homes 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(296515.19,0), GREATEST(-296515.19,0), 'Other Payables balance - St. Patrick Homes 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0073', now());
    END IF;

    -- 2-99-99-990 row 74: Ridge View Park 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0074', '2-99-99-990-9074', 'Other Payables - Ridge View Park 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0074') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0074', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ridge View Park 1', 875732.4, 875732.4, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0074')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9074', GREATEST(-875732.4,0), GREATEST(875732.4,0), 'Other Payables balance - Ridge View Park 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9074', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-875732.4,0), GREATEST(875732.4,0), 'Other Payables balance - Ridge View Park 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0074', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(875732.4,0), GREATEST(-875732.4,0), 'Other Payables balance - Ridge View Park 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(875732.4,0), GREATEST(-875732.4,0), 'Other Payables balance - Ridge View Park 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0074', now());
    END IF;

    -- 2-99-99-990 row 75: Capoyuan Homes Site 2 ( Barbaza Heights 2)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0075', '2-99-99-990-9075', 'Other Payables - Capoyuan Homes Site 2 ( Barbaza Heights 2)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0075') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0075', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Capoyuan Homes Site 2 ( Barbaza Heights 2)', 9270619.2, 9270619.2, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0075')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9075', GREATEST(-9270619.2,0), GREATEST(9270619.2,0), 'Other Payables balance - Capoyuan Homes Site 2 ( Barbaza Heights 2)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9075', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-9270619.2,0), GREATEST(9270619.2,0), 'Other Payables balance - Capoyuan Homes Site 2 ( Barbaza Heights 2)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0075', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(9270619.2,0), GREATEST(-9270619.2,0), 'Other Payables balance - Capoyuan Homes Site 2 ( Barbaza Heights 2)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(9270619.2,0), GREATEST(-9270619.2,0), 'Other Payables balance - Capoyuan Homes Site 2 ( Barbaza Heights 2)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0075', now());
    END IF;

    -- 2-99-99-990 row 76: Tingib Homes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0076', '2-99-99-990-9076', 'Other Payables - Tingib Homes', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0076') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0076', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Tingib Homes', 1598252.75, 1598252.75, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0076')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9076', GREATEST(-1598252.75,0), GREATEST(1598252.75,0), 'Other Payables balance - Tingib Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9076', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1598252.75,0), GREATEST(1598252.75,0), 'Other Payables balance - Tingib Homes', v_book, 'ACCOUNTING', 'JEV-FGLJ-0076', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1598252.75,0), GREATEST(-1598252.75,0), 'Other Payables balance - Tingib Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1598252.75,0), GREATEST(-1598252.75,0), 'Other Payables balance - Tingib Homes', v_book, 'ACCOUNTING', 'JEV-FGLJ-0076', now());
    END IF;

    -- 2-99-99-990 row 77: Ivisan Ville Site 1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0077', '2-99-99-990-9077', 'Other Payables - Ivisan Ville Site 1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0077') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0077', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ivisan Ville Site 1', 1423014.72, 1423014.72, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0077')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9077', GREATEST(-1423014.72,0), GREATEST(1423014.72,0), 'Other Payables balance - Ivisan Ville Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9077', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1423014.72,0), GREATEST(1423014.72,0), 'Other Payables balance - Ivisan Ville Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0077', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1423014.72,0), GREATEST(-1423014.72,0), 'Other Payables balance - Ivisan Ville Site 1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1423014.72,0), GREATEST(-1423014.72,0), 'Other Payables balance - Ivisan Ville Site 1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0077', now());
    END IF;

    -- 2-99-99-990 row 78: Pontevedra Ville 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0078', '2-99-99-990-9078', 'Other Payables - Pontevedra Ville 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0078') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0078', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Pontevedra Ville 2', 5277764.76, 5277764.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0078')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9078', GREATEST(-5277764.76,0), GREATEST(5277764.76,0), 'Other Payables balance - Pontevedra Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9078', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-5277764.76,0), GREATEST(5277764.76,0), 'Other Payables balance - Pontevedra Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0078', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(5277764.76,0), GREATEST(-5277764.76,0), 'Other Payables balance - Pontevedra Ville 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(5277764.76,0), GREATEST(-5277764.76,0), 'Other Payables balance - Pontevedra Ville 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0078', now());
    END IF;

    -- 2-99-99-990 row 79: Tanza Ville Subdivision
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0079', '2-99-99-990-9079', 'Other Payables - Tanza Ville Subdivision', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 80: St Patrick Village Ph 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0080', '2-99-99-990-9080', 'Other Payables - St Patrick Village Ph 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0080') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0080', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - St Patrick Village Ph 2', 1014848.8, 1014848.8, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0080')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9080', GREATEST(-1014848.8,0), GREATEST(1014848.8,0), 'Other Payables balance - St Patrick Village Ph 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9080', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1014848.8,0), GREATEST(1014848.8,0), 'Other Payables balance - St Patrick Village Ph 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0080', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1014848.8,0), GREATEST(-1014848.8,0), 'Other Payables balance - St Patrick Village Ph 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1014848.8,0), GREATEST(-1014848.8,0), 'Other Payables balance - St Patrick Village Ph 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0080', now());
    END IF;

    -- 2-99-99-990 row 81: Ochado Residences 3 & 4
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0081', '2-99-99-990-9081', 'Other Payables - Ochado Residences 3 & 4', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0081') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0081', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ochado Residences 3 & 4', 351270.25, 351270.25, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0081')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9081', GREATEST(-351270.25,0), GREATEST(351270.25,0), 'Other Payables balance - Ochado Residences 3 & 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9081', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-351270.25,0), GREATEST(351270.25,0), 'Other Payables balance - Ochado Residences 3 & 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0081', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(351270.25,0), GREATEST(-351270.25,0), 'Other Payables balance - Ochado Residences 3 & 4')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(351270.25,0), GREATEST(-351270.25,0), 'Other Payables balance - Ochado Residences 3 & 4', v_book, 'ACCOUNTING', 'JEV-FGLJ-0081', now());
    END IF;

    -- 2-99-99-990 row 82: Homelot Relocation Subdivision Ph
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0082', '2-99-99-990-9082', 'Other Payables - Homelot Relocation Subdivision Ph', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0082') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0082', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Homelot Relocation Subdivision Ph', 1638299.5, 1638299.5, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0082')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9082', GREATEST(-1638299.5,0), GREATEST(1638299.5,0), 'Other Payables balance - Homelot Relocation Subdivision Ph')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9082', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1638299.5,0), GREATEST(1638299.5,0), 'Other Payables balance - Homelot Relocation Subdivision Ph', v_book, 'ACCOUNTING', 'JEV-FGLJ-0082', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1638299.5,0), GREATEST(-1638299.5,0), 'Other Payables balance - Homelot Relocation Subdivision Ph')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1638299.5,0), GREATEST(-1638299.5,0), 'Other Payables balance - Homelot Relocation Subdivision Ph', v_book, 'ACCOUNTING', 'JEV-FGLJ-0082', now());
    END IF;

    -- 2-99-99-990 row 83: Progreso Village (Bacolod Relocation Site 1)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0083', '2-99-99-990-9083', 'Other Payables - Progreso Village (Bacolod Relocation Site 1)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0083') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0083', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Progreso Village (Bacolod Relocation Site 1)', 1916787.3, 1916787.3, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0083')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9083', GREATEST(-1916787.3,0), GREATEST(1916787.3,0), 'Other Payables balance - Progreso Village (Bacolod Relocation Site 1)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9083', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1916787.3,0), GREATEST(1916787.3,0), 'Other Payables balance - Progreso Village (Bacolod Relocation Site 1)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0083', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1916787.3,0), GREATEST(-1916787.3,0), 'Other Payables balance - Progreso Village (Bacolod Relocation Site 1)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1916787.3,0), GREATEST(-1916787.3,0), 'Other Payables balance - Progreso Village (Bacolod Relocation Site 1)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0083', now());
    END IF;

    -- 2-99-99-990 row 84: San Roque Res. Project Ph I
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0084', '2-99-99-990-9084', 'Other Payables - San Roque Res. Project Ph I', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0084') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0084', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - San Roque Res. Project Ph I', 580306.22, 580306.22, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0084')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9084', GREATEST(-580306.22,0), GREATEST(580306.22,0), 'Other Payables balance - San Roque Res. Project Ph I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9084', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-580306.22,0), GREATEST(580306.22,0), 'Other Payables balance - San Roque Res. Project Ph I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0084', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(580306.22,0), GREATEST(-580306.22,0), 'Other Payables balance - San Roque Res. Project Ph I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(580306.22,0), GREATEST(-580306.22,0), 'Other Payables balance - San Roque Res. Project Ph I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0084', now());
    END IF;

    -- 2-99-99-990 row 85: Uptown Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0085', '2-99-99-990-9085', 'Other Payables - Uptown Resettlement Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0085') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0085', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Uptown Resettlement Project', 1999831.2, 1999831.2, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0085')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9085', GREATEST(-1999831.2,0), GREATEST(1999831.2,0), 'Other Payables balance - Uptown Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9085', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1999831.2,0), GREATEST(1999831.2,0), 'Other Payables balance - Uptown Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0085', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1999831.2,0), GREATEST(-1999831.2,0), 'Other Payables balance - Uptown Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1999831.2,0), GREATEST(-1999831.2,0), 'Other Payables balance - Uptown Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0085', now());
    END IF;

    -- 2-99-99-990 row 86: Rehabilitation of Leyte I District Office Building
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0086', '2-99-99-990-9086', 'Other Payables - Rehabilitation of Leyte I District Office Building', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0086') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0086', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Rehabilitation of Leyte I District Office Building', 744452.95, 744452.95, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0086')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9086', GREATEST(-744452.95,0), GREATEST(744452.95,0), 'Other Payables balance - Rehabilitation of Leyte I District Office Building')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9086', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-744452.95,0), GREATEST(744452.95,0), 'Other Payables balance - Rehabilitation of Leyte I District Office Building', v_book, 'ACCOUNTING', 'JEV-FGLJ-0086', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(744452.95,0), GREATEST(-744452.95,0), 'Other Payables balance - Rehabilitation of Leyte I District Office Building')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(744452.95,0), GREATEST(-744452.95,0), 'Other Payables balance - Rehabilitation of Leyte I District Office Building', v_book, 'ACCOUNTING', 'JEV-FGLJ-0086', now());
    END IF;

    -- 2-99-99-990 row 87: Al-Hidaya Subdivision Phase I
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0087', '2-99-99-990-9087', 'Other Payables - Al-Hidaya Subdivision Phase I', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0087') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0087', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Al-Hidaya Subdivision Phase I', 1006990.06, 1006990.06, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0087')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9087', GREATEST(-1006990.06,0), GREATEST(1006990.06,0), 'Other Payables balance - Al-Hidaya Subdivision Phase I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9087', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1006990.06,0), GREATEST(1006990.06,0), 'Other Payables balance - Al-Hidaya Subdivision Phase I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0087', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1006990.06,0), GREATEST(-1006990.06,0), 'Other Payables balance - Al-Hidaya Subdivision Phase I')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1006990.06,0), GREATEST(-1006990.06,0), 'Other Payables balance - Al-Hidaya Subdivision Phase I', v_book, 'ACCOUNTING', 'JEV-FGLJ-0087', now());
    END IF;

    -- 2-99-99-990 row 88: Al-Hidaya Subdivision Phase II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0088', '2-99-99-990-9088', 'Other Payables - Al-Hidaya Subdivision Phase II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0088') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0088', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Al-Hidaya Subdivision Phase II', 2333939.71, 2333939.71, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0088')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9088', GREATEST(-2333939.71,0), GREATEST(2333939.71,0), 'Other Payables balance - Al-Hidaya Subdivision Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9088', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2333939.71,0), GREATEST(2333939.71,0), 'Other Payables balance - Al-Hidaya Subdivision Phase II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0088', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2333939.71,0), GREATEST(-2333939.71,0), 'Other Payables balance - Al-Hidaya Subdivision Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2333939.71,0), GREATEST(-2333939.71,0), 'Other Payables balance - Al-Hidaya Subdivision Phase II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0088', now());
    END IF;

    -- 2-99-99-990 row 89: Bangsa Moro Pabahay Proj.
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0089', '2-99-99-990-9089', 'Other Payables - Bangsa Moro Pabahay Proj.', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0089') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0089', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Bangsa Moro Pabahay Proj.', 15676.84, 15676.84, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0089')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9089', GREATEST(-15676.84,0), GREATEST(15676.84,0), 'Other Payables balance - Bangsa Moro Pabahay Proj.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9089', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-15676.84,0), GREATEST(15676.84,0), 'Other Payables balance - Bangsa Moro Pabahay Proj.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0089', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(15676.84,0), GREATEST(-15676.84,0), 'Other Payables balance - Bangsa Moro Pabahay Proj.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(15676.84,0), GREATEST(-15676.84,0), 'Other Payables balance - Bangsa Moro Pabahay Proj.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0089', now());
    END IF;

    -- 2-99-99-990 row 90: Kamahardikaan Village IC
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0090', '2-99-99-990-9090', 'Other Payables - Kamahardikaan Village IC', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0090') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0090', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Kamahardikaan Village IC', 280000.0, 280000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0090')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9090', GREATEST(-280000.0,0), GREATEST(280000.0,0), 'Other Payables balance - Kamahardikaan Village IC')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9090', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-280000.0,0), GREATEST(280000.0,0), 'Other Payables balance - Kamahardikaan Village IC', v_book, 'ACCOUNTING', 'JEV-FGLJ-0090', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(280000.0,0), GREATEST(-280000.0,0), 'Other Payables balance - Kamahardikaan Village IC')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(280000.0,0), GREATEST(-280000.0,0), 'Other Payables balance - Kamahardikaan Village IC', v_book, 'ACCOUNTING', 'JEV-FGLJ-0090', now());
    END IF;

    -- 2-99-99-990 row 91: Kamahardikaan Village II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0091', '2-99-99-990-9091', 'Other Payables - Kamahardikaan Village II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0091') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0091', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Kamahardikaan Village II', 6185255.56, 6185255.56, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0091')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9091', GREATEST(-6185255.56,0), GREATEST(6185255.56,0), 'Other Payables balance - Kamahardikaan Village II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9091', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-6185255.56,0), GREATEST(6185255.56,0), 'Other Payables balance - Kamahardikaan Village II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0091', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6185255.56,0), GREATEST(-6185255.56,0), 'Other Payables balance - Kamahardikaan Village II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(6185255.56,0), GREATEST(-6185255.56,0), 'Other Payables balance - Kamahardikaan Village II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0091', now());
    END IF;

    -- 2-99-99-990 row 92: Karayawan Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0092', '2-99-99-990-9092', 'Other Payables - Karayawan Village', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0092') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0092', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Karayawan Village', 8548.97, 8548.97, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0092')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9092', GREATEST(-8548.97,0), GREATEST(8548.97,0), 'Other Payables balance - Karayawan Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9092', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-8548.97,0), GREATEST(8548.97,0), 'Other Payables balance - Karayawan Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0092', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(8548.97,0), GREATEST(-8548.97,0), 'Other Payables balance - Karayawan Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(8548.97,0), GREATEST(-8548.97,0), 'Other Payables balance - Karayawan Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0092', now());
    END IF;

    -- 2-99-99-990 row 93: Ziehada Housing
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0093', '2-99-99-990-9093', 'Other Payables - Ziehada Housing', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0093') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0093', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Ziehada Housing', 6055.45, 6055.45, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0093')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9093', GREATEST(-6055.45,0), GREATEST(6055.45,0), 'Other Payables balance - Ziehada Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9093', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-6055.45,0), GREATEST(6055.45,0), 'Other Payables balance - Ziehada Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0093', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(6055.45,0), GREATEST(-6055.45,0), 'Other Payables balance - Ziehada Housing')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(6055.45,0), GREATEST(-6055.45,0), 'Other Payables balance - Ziehada Housing', v_book, 'ACCOUNTING', 'JEV-FGLJ-0093', now());
    END IF;

    -- 2-99-99-990 row 94: Islamic Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0094', '2-99-99-990-9094', 'Other Payables - Islamic Village', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0094') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0094', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Islamic Village', 443002.65, 443002.65, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0094')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9094', GREATEST(-443002.65,0), GREATEST(443002.65,0), 'Other Payables balance - Islamic Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9094', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-443002.65,0), GREATEST(443002.65,0), 'Other Payables balance - Islamic Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0094', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(443002.65,0), GREATEST(-443002.65,0), 'Other Payables balance - Islamic Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(443002.65,0), GREATEST(-443002.65,0), 'Other Payables balance - Islamic Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0094', now());
    END IF;

    -- 2-99-99-990 row 95: Rehabilitation Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0095', '2-99-99-990-9095', 'Other Payables - Rehabilitation Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0095') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0095', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Rehabilitation Project', 642898.27, 642898.27, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0095')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9095', GREATEST(-642898.27,0), GREATEST(642898.27,0), 'Other Payables balance - Rehabilitation Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9095', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-642898.27,0), GREATEST(642898.27,0), 'Other Payables balance - Rehabilitation Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0095', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(642898.27,0), GREATEST(-642898.27,0), 'Other Payables balance - Rehabilitation Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(642898.27,0), GREATEST(-642898.27,0), 'Other Payables balance - Rehabilitation Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0095', now());
    END IF;

    -- 2-99-99-990 row 96: Rio Hondo Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0096', '2-99-99-990-9096', 'Other Payables - Rio Hondo Resettlement Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0096') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0096', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Rio Hondo Resettlement Project', 3025640.75, 3025640.75, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0096')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9096', GREATEST(-3025640.75,0), GREATEST(3025640.75,0), 'Other Payables balance - Rio Hondo Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9096', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3025640.75,0), GREATEST(3025640.75,0), 'Other Payables balance - Rio Hondo Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0096', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3025640.75,0), GREATEST(-3025640.75,0), 'Other Payables balance - Rio Hondo Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3025640.75,0), GREATEST(-3025640.75,0), 'Other Payables balance - Rio Hondo Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0096', now());
    END IF;

    -- 2-99-99-990 row 97: Brgy. Mipantao Gadongan, Marawi City
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0097', '2-99-99-990-9097', 'Other Payables - Brgy. Mipantao Gadongan, Marawi City', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0097') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0097', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Mipantao Gadongan, Marawi City', 205171.62, 205171.62, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0097')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9097', GREATEST(-205171.62,0), GREATEST(205171.62,0), 'Other Payables balance - Brgy. Mipantao Gadongan, Marawi City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9097', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-205171.62,0), GREATEST(205171.62,0), 'Other Payables balance - Brgy. Mipantao Gadongan, Marawi City', v_book, 'ACCOUNTING', 'JEV-FGLJ-0097', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(205171.62,0), GREATEST(-205171.62,0), 'Other Payables balance - Brgy. Mipantao Gadongan, Marawi City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(205171.62,0), GREATEST(-205171.62,0), 'Other Payables balance - Brgy. Mipantao Gadongan, Marawi City', v_book, 'ACCOUNTING', 'JEV-FGLJ-0097', now());
    END IF;

    -- 2-99-99-990 row 98: Don Jose Village Resettlement Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0098', '2-99-99-990-9098', 'Other Payables - Don Jose Village Resettlement Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0098') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0098', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Don Jose Village Resettlement Project', 670067.75, 670067.75, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0098')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9098', GREATEST(-670067.75,0), GREATEST(670067.75,0), 'Other Payables balance - Don Jose Village Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9098', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-670067.75,0), GREATEST(670067.75,0), 'Other Payables balance - Don Jose Village Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0098', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(670067.75,0), GREATEST(-670067.75,0), 'Other Payables balance - Don Jose Village Resettlement Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(670067.75,0), GREATEST(-670067.75,0), 'Other Payables balance - Don Jose Village Resettlement Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0098', now());
    END IF;

    -- 2-99-99-990 row 99: Timberland Village Resettlement
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0099', '2-99-99-990-9099', 'Other Payables - Timberland Village Resettlement', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0099') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0099', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Timberland Village Resettlement', 1188278.89, 1188278.89, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0099')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9099', GREATEST(-1188278.89,0), GREATEST(1188278.89,0), 'Other Payables balance - Timberland Village Resettlement')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9099', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1188278.89,0), GREATEST(1188278.89,0), 'Other Payables balance - Timberland Village Resettlement', v_book, 'ACCOUNTING', 'JEV-FGLJ-0099', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1188278.89,0), GREATEST(-1188278.89,0), 'Other Payables balance - Timberland Village Resettlement')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1188278.89,0), GREATEST(-1188278.89,0), 'Other Payables balance - Timberland Village Resettlement', v_book, 'ACCOUNTING', 'JEV-FGLJ-0099', now());
    END IF;

    -- 2-99-99-990 row 100: Brgy. Kilala, Marawi City
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0100', '2-99-99-990-9100', 'Other Payables - Brgy. Kilala, Marawi City', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0100') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0100', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Kilala, Marawi City', 105579.68, 105579.68, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0100')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9100', GREATEST(-105579.68,0), GREATEST(105579.68,0), 'Other Payables balance - Brgy. Kilala, Marawi City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9100', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-105579.68,0), GREATEST(105579.68,0), 'Other Payables balance - Brgy. Kilala, Marawi City', v_book, 'ACCOUNTING', 'JEV-FGLJ-0100', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(105579.68,0), GREATEST(-105579.68,0), 'Other Payables balance - Brgy. Kilala, Marawi City')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(105579.68,0), GREATEST(-105579.68,0), 'Other Payables balance - Brgy. Kilala, Marawi City', v_book, 'ACCOUNTING', 'JEV-FGLJ-0100', now());
    END IF;

    -- 2-99-99-990 row 101: Brgy. Kilala, Marawi City II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0101', '2-99-99-990-9101', 'Other Payables - Brgy. Kilala, Marawi City II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0101') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0101', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Brgy. Kilala, Marawi City II', 238905.25, 238905.25, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0101')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9101', GREATEST(-238905.25,0), GREATEST(238905.25,0), 'Other Payables balance - Brgy. Kilala, Marawi City II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9101', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-238905.25,0), GREATEST(238905.25,0), 'Other Payables balance - Brgy. Kilala, Marawi City II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0101', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(238905.25,0), GREATEST(-238905.25,0), 'Other Payables balance - Brgy. Kilala, Marawi City II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(238905.25,0), GREATEST(-238905.25,0), 'Other Payables balance - Brgy. Kilala, Marawi City II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0101', now());
    END IF;

    -- 2-99-99-990 row 102: Lubuan Seabreeze Subd. Ph1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0102', '2-99-99-990-9102', 'Other Payables - Lubuan Seabreeze Subd. Ph1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0102') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0102', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Lubuan Seabreeze Subd. Ph1', 3675162.65, 3675162.65, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0102')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9102', GREATEST(-3675162.65,0), GREATEST(3675162.65,0), 'Other Payables balance - Lubuan Seabreeze Subd. Ph1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9102', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3675162.65,0), GREATEST(3675162.65,0), 'Other Payables balance - Lubuan Seabreeze Subd. Ph1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0102', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3675162.65,0), GREATEST(-3675162.65,0), 'Other Payables balance - Lubuan Seabreeze Subd. Ph1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3675162.65,0), GREATEST(-3675162.65,0), 'Other Payables balance - Lubuan Seabreeze Subd. Ph1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0102', now());
    END IF;

    -- 2-99-99-990 row 103: Barangay Patag Phase II
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0103', '2-99-99-990-9103', 'Other Payables - Barangay Patag Phase II', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0103') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0103', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Barangay Patag Phase II', 58625.85, 58625.85, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0103')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9103', GREATEST(-58625.85,0), GREATEST(58625.85,0), 'Other Payables balance - Barangay Patag Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9103', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-58625.85,0), GREATEST(58625.85,0), 'Other Payables balance - Barangay Patag Phase II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0103', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(58625.85,0), GREATEST(-58625.85,0), 'Other Payables balance - Barangay Patag Phase II')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(58625.85,0), GREATEST(-58625.85,0), 'Other Payables balance - Barangay Patag Phase II', v_book, 'ACCOUNTING', 'JEV-FGLJ-0103', now());
    END IF;

    -- 2-99-99-990 row 104: Macabalan Puntod
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0104', '2-99-99-990-9104', 'Other Payables - Macabalan Puntod', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0104') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0104', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Macabalan Puntod', 1497327.2, 1497327.2, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0104')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9104', GREATEST(-1497327.2,0), GREATEST(1497327.2,0), 'Other Payables balance - Macabalan Puntod')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9104', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1497327.2,0), GREATEST(1497327.2,0), 'Other Payables balance - Macabalan Puntod', v_book, 'ACCOUNTING', 'JEV-FGLJ-0104', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1497327.2,0), GREATEST(-1497327.2,0), 'Other Payables balance - Macabalan Puntod')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1497327.2,0), GREATEST(-1497327.2,0), 'Other Payables balance - Macabalan Puntod', v_book, 'ACCOUNTING', 'JEV-FGLJ-0104', now());
    END IF;

    -- 2-99-99-990 row 105: Buhangin Estate
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0105', '2-99-99-990-9105', 'Other Payables - Buhangin Estate', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0105') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0105', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Buhangin Estate', 585743.28, 585743.28, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0105')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9105', GREATEST(-585743.28,0), GREATEST(585743.28,0), 'Other Payables balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9105', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-585743.28,0), GREATEST(585743.28,0), 'Other Payables balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLJ-0105', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(585743.28,0), GREATEST(-585743.28,0), 'Other Payables balance - Buhangin Estate')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(585743.28,0), GREATEST(-585743.28,0), 'Other Payables balance - Buhangin Estate', v_book, 'ACCOUNTING', 'JEV-FGLJ-0105', now());
    END IF;

    -- 2-99-99-990 row 106: Kinablangan Housing Project, Davao Oriental
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0106', '2-99-99-990-9106', 'Other Payables - Kinablangan Housing Project, Davao Oriental', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0106') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0106', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Kinablangan Housing Project, Davao Oriental', 993469.27, 993469.27, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0106')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9106', GREATEST(-993469.27,0), GREATEST(993469.27,0), 'Other Payables balance - Kinablangan Housing Project, Davao Oriental')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9106', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-993469.27,0), GREATEST(993469.27,0), 'Other Payables balance - Kinablangan Housing Project, Davao Oriental', v_book, 'ACCOUNTING', 'JEV-FGLJ-0106', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(993469.27,0), GREATEST(-993469.27,0), 'Other Payables balance - Kinablangan Housing Project, Davao Oriental')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(993469.27,0), GREATEST(-993469.27,0), 'Other Payables balance - Kinablangan Housing Project, Davao Oriental', v_book, 'ACCOUNTING', 'JEV-FGLJ-0106', now());
    END IF;

    -- 2-99-99-990 row 107: Vida Vista 3
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0107', '2-99-99-990-9107', 'Other Payables - Vida Vista 3', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0107') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0107', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Vida Vista 3', 170973.61, 170973.61, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0107')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9107', GREATEST(-170973.61,0), GREATEST(170973.61,0), 'Other Payables balance - Vida Vista 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9107', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-170973.61,0), GREATEST(170973.61,0), 'Other Payables balance - Vida Vista 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0107', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(170973.61,0), GREATEST(-170973.61,0), 'Other Payables balance - Vida Vista 3')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(170973.61,0), GREATEST(-170973.61,0), 'Other Payables balance - Vida Vista 3', v_book, 'ACCOUNTING', 'JEV-FGLJ-0107', now());
    END IF;

    -- 2-99-99-990 row 108: Madayaw Residences
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0108', '2-99-99-990-9108', 'Other Payables - Madayaw Residences', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0108') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0108', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Madayaw Residences', 10718501.19, 10718501.19, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0108')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9108', GREATEST(-10718501.19,0), GREATEST(10718501.19,0), 'Other Payables balance - Madayaw Residences')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9108', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-10718501.19,0), GREATEST(10718501.19,0), 'Other Payables balance - Madayaw Residences', v_book, 'ACCOUNTING', 'JEV-FGLJ-0108', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(10718501.19,0), GREATEST(-10718501.19,0), 'Other Payables balance - Madayaw Residences')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(10718501.19,0), GREATEST(-10718501.19,0), 'Other Payables balance - Madayaw Residences', v_book, 'ACCOUNTING', 'JEV-FGLJ-0108', now());
    END IF;

    -- 2-99-99-990 row 109: Arakan, Cotabato
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0109', '2-99-99-990-9109', 'Other Payables - Arakan, Cotabato', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0109') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0109', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Arakan, Cotabato', 3785264.26, 3785264.26, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0109')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9109', GREATEST(-3785264.26,0), GREATEST(3785264.26,0), 'Other Payables balance - Arakan, Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9109', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3785264.26,0), GREATEST(3785264.26,0), 'Other Payables balance - Arakan, Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLJ-0109', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3785264.26,0), GREATEST(-3785264.26,0), 'Other Payables balance - Arakan, Cotabato')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3785264.26,0), GREATEST(-3785264.26,0), 'Other Payables balance - Arakan, Cotabato', v_book, 'ACCOUNTING', 'JEV-FGLJ-0109', now());
    END IF;

    -- 2-99-99-990 row 110: NHA Barangay Baan Housing Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0110', '2-99-99-990-9110', 'Other Payables - NHA Barangay Baan Housing Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0110') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0110', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - NHA Barangay Baan Housing Project', 221020.49, 221020.49, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0110')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9110', GREATEST(-221020.49,0), GREATEST(221020.49,0), 'Other Payables balance - NHA Barangay Baan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9110', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-221020.49,0), GREATEST(221020.49,0), 'Other Payables balance - NHA Barangay Baan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0110', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(221020.49,0), GREATEST(-221020.49,0), 'Other Payables balance - NHA Barangay Baan Housing Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(221020.49,0), GREATEST(-221020.49,0), 'Other Payables balance - NHA Barangay Baan Housing Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0110', now());
    END IF;

    -- 2-99-99-990 row 111: A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0111', '2-99-99-990-9111', 'Other Payables - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0111') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0111', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5', 111142.83, 111142.83, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0111')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9111', GREATEST(-111142.83,0), GREATEST(111142.83,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9111', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-111142.83,0), GREATEST(111142.83,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0111', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(111142.83,0), GREATEST(-111142.83,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(111142.83,0), GREATEST(-111142.83,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang X   Pkg 5', v_book, 'ACCOUNTING', 'JEV-FGLJ-0111', now());
    END IF;

    -- 2-99-99-990 row 112: A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0112', '2-99-99-990-9112', 'Other Payables - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0112') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0112', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2', 2108101.91, 2108101.91, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0112')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9112', GREATEST(-2108101.91,0), GREATEST(2108101.91,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9112', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2108101.91,0), GREATEST(2108101.91,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0112', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2108101.91,0), GREATEST(-2108101.91,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2108101.91,0), GREATEST(-2108101.91,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bagong Silang XI  Pkg 2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0112', now());
    END IF;

    -- 2-99-99-990 row 113: A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev't Project
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0113', '2-99-99-990-9113', 'Other Payables - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0113') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0113', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project', 375096.0, 375096.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0113')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9113', GREATEST(-375096.0,0), GREATEST(375096.0,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9113', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-375096.0,0), GREATEST(375096.0,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0113', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(375096.0,0), GREATEST(-375096.0,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(375096.0,0), GREATEST(-375096.0,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Dagat-Dagatan Dev''t Project', v_book, 'ACCOUNTING', 'JEV-FGLJ-0113', now());
    END IF;

    -- 2-99-99-990 row 114: A.C. CRUZ CONSTRUCTION - Hillman Realty Dev't. Corp.
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0114', '2-99-99-990-9114', 'Other Payables - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0114') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0114', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.', 353080.52, 353080.52, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0114')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9114', GREATEST(-353080.52,0), GREATEST(353080.52,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9114', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-353080.52,0), GREATEST(353080.52,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0114', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(353080.52,0), GREATEST(-353080.52,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(353080.52,0), GREATEST(-353080.52,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Hillman Realty Dev''t. Corp.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0114', now());
    END IF;

    -- 2-99-99-990 row 115: A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0115', '2-99-99-990-9115', 'Other Payables - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0115') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0115', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.', 3876915.13, 3876915.13, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0115')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9115', GREATEST(-3876915.13,0), GREATEST(3876915.13,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9115', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3876915.13,0), GREATEST(3876915.13,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0115', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3876915.13,0), GREATEST(-3876915.13,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3876915.13,0), GREATEST(-3876915.13,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - E.M.CUERPO INC.', v_book, 'ACCOUNTING', 'JEV-FGLJ-0115', now());
    END IF;

    -- 2-99-99-990 row 116: NORZON CONSTRUCTION & DEV'T CORP. - Angat Bulacan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0116', '2-99-99-990-9116', 'Other Payables - NORZON CONSTRUCTION & DEV''T CORP. - Angat Bulacan', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;

    -- 2-99-99-990 row 117: PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0117', '2-99-99-990-9117', 'Other Payables - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0117') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0117', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights', 500.0, 500.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0117')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9117', GREATEST(-500.0,0), GREATEST(500.0,0), 'Other Payables balance - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9117', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-500.0,0), GREATEST(500.0,0), 'Other Payables balance - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights', v_book, 'ACCOUNTING', 'JEV-FGLJ-0117', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(500.0,0), GREATEST(-500.0,0), 'Other Payables balance - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(500.0,0), GREATEST(-500.0,0), 'Other Payables balance - PREMIER BUILDERS & DEVELOPMENT - Bulacan-Angat Heights', v_book, 'ACCOUNTING', 'JEV-FGLJ-0117', now());
    END IF;

    -- 2-99-99-990 row 118: A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Unit
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0118', '2-99-99-990-9118', 'Other Payables - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0118') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0118', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units', 2506713.16, 2506713.16, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0118')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9118', GREATEST(-2506713.16,0), GREATEST(2506713.16,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9118', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2506713.16,0), GREATEST(2506713.16,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units', v_book, 'ACCOUNTING', 'JEV-FGLJ-0118', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2506713.16,0), GREATEST(-2506713.16,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2506713.16,0), GREATEST(-2506713.16,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - Bulihan    Acco Homes 160 Hsg. Units', v_book, 'ACCOUNTING', 'JEV-FGLJ-0118', now());
    END IF;

    -- 2-99-99-990 row 119: A.C. CRUZ CONSTRUCTION - DBB K1
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0119', '2-99-99-990-9119', 'Other Payables - A.C. CRUZ CONSTRUCTION - DBB K1', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0119') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0119', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB K1', 478793.96, 478793.96, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0119')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9119', GREATEST(-478793.96,0), GREATEST(478793.96,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB K1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9119', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-478793.96,0), GREATEST(478793.96,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB K1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0119', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(478793.96,0), GREATEST(-478793.96,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB K1')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(478793.96,0), GREATEST(-478793.96,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB K1', v_book, 'ACCOUNTING', 'JEV-FGLJ-0119', now());
    END IF;

    -- 2-99-99-990 row 120: A.C. CRUZ CONSTRUCTION - DBB H2
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0120', '2-99-99-990-9120', 'Other Payables - A.C. CRUZ CONSTRUCTION - DBB H2', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0120') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0120', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB H2', 98324.45, 98324.45, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0120')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9120', GREATEST(-98324.45,0), GREATEST(98324.45,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB H2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9120', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-98324.45,0), GREATEST(98324.45,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB H2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0120', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(98324.45,0), GREATEST(-98324.45,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB H2')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(98324.45,0), GREATEST(-98324.45,0), 'Other Payables balance - A.C. CRUZ CONSTRUCTION - DBB H2', v_book, 'ACCOUNTING', 'JEV-FGLJ-0120', now());
    END IF;

    -- 2-99-99-990 row 121: PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, N
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0121', '2-99-99-990-9121', 'Other Payables - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0121') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0121', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental', 1562996.68, 1562996.68, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0121')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9121', GREATEST(-1562996.68,0), GREATEST(1562996.68,0), 'Other Payables balance - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9121', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1562996.68,0), GREATEST(1562996.68,0), 'Other Payables balance - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental', v_book, 'ACCOUNTING', 'JEV-FGLJ-0121', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1562996.68,0), GREATEST(-1562996.68,0), 'Other Payables balance - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1562996.68,0), GREATEST(-1562996.68,0), 'Other Payables balance - PRISMODIAL CONSTRUCTION CORPORATION - Villa Jose, Manapla, Negros Occidental', v_book, 'ACCOUNTING', 'JEV-FGLJ-0121', now());
    END IF;

    -- 2-99-99-990 row 122: J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0122', '2-99-99-990-9122', 'Other Payables - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0122') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0122', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican', 2096105.32, 2096105.32, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0122')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9122', GREATEST(-2096105.32,0), GREATEST(2096105.32,0), 'Other Payables balance - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9122', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2096105.32,0), GREATEST(2096105.32,0), 'Other Payables balance - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican', v_book, 'ACCOUNTING', 'JEV-FGLJ-0122', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2096105.32,0), GREATEST(-2096105.32,0), 'Other Payables balance - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2096105.32,0), GREATEST(-2096105.32,0), 'Other Payables balance - J.D LEGASPI  CONSTRUCTION - Villa Jaguiguican', v_book, 'ACCOUNTING', 'JEV-FGLJ-0122', now());
    END IF;

    -- 2-99-99-990 row 123: 5DJ CONSTRUCTION - Zamboanga Teachers Village
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0123', '2-99-99-990-9123', 'Other Payables - 5DJ CONSTRUCTION - Zamboanga Teachers Village', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0123') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0123', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - 5DJ CONSTRUCTION - Zamboanga Teachers Village', 3794122.01, 3794122.01, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0123')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9123', GREATEST(-3794122.01,0), GREATEST(3794122.01,0), 'Other Payables balance - 5DJ CONSTRUCTION - Zamboanga Teachers Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9123', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3794122.01,0), GREATEST(3794122.01,0), 'Other Payables balance - 5DJ CONSTRUCTION - Zamboanga Teachers Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0123', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3794122.01,0), GREATEST(-3794122.01,0), 'Other Payables balance - 5DJ CONSTRUCTION - Zamboanga Teachers Village')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3794122.01,0), GREATEST(-3794122.01,0), 'Other Payables balance - 5DJ CONSTRUCTION - Zamboanga Teachers Village', v_book, 'ACCOUNTING', 'JEV-FGLJ-0123', now());
    END IF;

    -- 2-99-99-990 row 124: PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0124', '2-99-99-990-9124', 'Other Payables - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0124') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0124', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes', 30000.0, 30000.0, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0124')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9124', GREATEST(-30000.0,0), GREATEST(30000.0,0), 'Other Payables balance - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9124', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-30000.0,0), GREATEST(30000.0,0), 'Other Payables balance - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes', v_book, 'ACCOUNTING', 'JEV-FGLJ-0124', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(30000.0,0), GREATEST(-30000.0,0), 'Other Payables balance - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(30000.0,0), GREATEST(-30000.0,0), 'Other Payables balance - PACIFIC CONCRETE PRODUCTS - Corazon Aquino Homes', v_book, 'ACCOUNTING', 'JEV-FGLJ-0124', now());
    END IF;

    -- 2-99-99-990 row 125: PFAI (Provident Fund Association, Inc.)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0125', '2-99-99-990-9125', 'Other Payables - PFAI (Provident Fund Association, Inc.)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0125') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0125', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - PFAI (Provident Fund Association, Inc.)', 2946428.76, 2946428.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0125')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9125', GREATEST(-2946428.76,0), GREATEST(2946428.76,0), 'Other Payables balance - PFAI (Provident Fund Association, Inc.)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9125', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2946428.76,0), GREATEST(2946428.76,0), 'Other Payables balance - PFAI (Provident Fund Association, Inc.)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0125', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2946428.76,0), GREATEST(-2946428.76,0), 'Other Payables balance - PFAI (Provident Fund Association, Inc.)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2946428.76,0), GREATEST(-2946428.76,0), 'Other Payables balance - PFAI (Provident Fund Association, Inc.)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0125', now());
    END IF;

    -- 2-99-99-990 row 126: EMPC (Employees Multi-Purpose Cooperative)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0126', '2-99-99-990-9126', 'Other Payables - EMPC (Employees Multi-Purpose Cooperative)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0126') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0126', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - EMPC (Employees Multi-Purpose Cooperative)', 1440809.06, 1440809.06, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0126')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9126', GREATEST(-1440809.06,0), GREATEST(1440809.06,0), 'Other Payables balance - EMPC (Employees Multi-Purpose Cooperative)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9126', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-1440809.06,0), GREATEST(1440809.06,0), 'Other Payables balance - EMPC (Employees Multi-Purpose Cooperative)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0126', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(1440809.06,0), GREATEST(-1440809.06,0), 'Other Payables balance - EMPC (Employees Multi-Purpose Cooperative)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(1440809.06,0), GREATEST(-1440809.06,0), 'Other Payables balance - EMPC (Employees Multi-Purpose Cooperative)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0126', now());
    END IF;

    -- 2-99-99-990 row 127: CUE (Consolidated Union of Employees)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0127', '2-99-99-990-9127', 'Other Payables - CUE (Consolidated Union of Employees)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0127') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0127', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - CUE (Consolidated Union of Employees)', 227008.46, 227008.46, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0127')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9127', GREATEST(-227008.46,0), GREATEST(227008.46,0), 'Other Payables balance - CUE (Consolidated Union of Employees)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9127', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-227008.46,0), GREATEST(227008.46,0), 'Other Payables balance - CUE (Consolidated Union of Employees)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0127', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(227008.46,0), GREATEST(-227008.46,0), 'Other Payables balance - CUE (Consolidated Union of Employees)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(227008.46,0), GREATEST(-227008.46,0), 'Other Payables balance - CUE (Consolidated Union of Employees)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0127', now());
    END IF;

    -- 2-99-99-990 row 128: HMO (Health Maintenance Organizations)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0128', '2-99-99-990-9128', 'Other Payables - HMO (Health Maintenance Organizations)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0128') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0128', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - HMO (Health Maintenance Organizations)', 3525993.85, 3525993.85, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0128')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9128', GREATEST(-3525993.85,0), GREATEST(3525993.85,0), 'Other Payables balance - HMO (Health Maintenance Organizations)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9128', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-3525993.85,0), GREATEST(3525993.85,0), 'Other Payables balance - HMO (Health Maintenance Organizations)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0128', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(3525993.85,0), GREATEST(-3525993.85,0), 'Other Payables balance - HMO (Health Maintenance Organizations)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(3525993.85,0), GREATEST(-3525993.85,0), 'Other Payables balance - HMO (Health Maintenance Organizations)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0128', now());
    END IF;

    -- 2-99-99-990 row 129: LANDBANK - LBP Electronic Salary Loan
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0129', '2-99-99-990-9129', 'Other Payables - LANDBANK - LBP Electronic Salary Loan', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0129') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0129', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - LANDBANK - LBP Electronic Salary Loan', 447661.79, 447661.79, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0129')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9129', GREATEST(-447661.79,0), GREATEST(447661.79,0), 'Other Payables balance - LANDBANK - LBP Electronic Salary Loan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9129', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-447661.79,0), GREATEST(447661.79,0), 'Other Payables balance - LANDBANK - LBP Electronic Salary Loan', v_book, 'ACCOUNTING', 'JEV-FGLJ-0129', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(447661.79,0), GREATEST(-447661.79,0), 'Other Payables balance - LANDBANK - LBP Electronic Salary Loan')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(447661.79,0), GREATEST(-447661.79,0), 'Other Payables balance - LANDBANK - LBP Electronic Salary Loan', v_book, 'ACCOUNTING', 'JEV-FGLJ-0129', now());
    END IF;

    -- 2-99-99-990 row 130: Employee's Contribution
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0130', '2-99-99-990-9130', 'Other Payables - Employee''s Contribution', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0130') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0130', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Employee''s Contribution', 160032.07, 160032.07, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0130')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9130', GREATEST(-160032.07,0), GREATEST(160032.07,0), 'Other Payables balance - Employee''s Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9130', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-160032.07,0), GREATEST(160032.07,0), 'Other Payables balance - Employee''s Contribution', v_book, 'ACCOUNTING', 'JEV-FGLJ-0130', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(160032.07,0), GREATEST(-160032.07,0), 'Other Payables balance - Employee''s Contribution')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(160032.07,0), GREATEST(-160032.07,0), 'Other Payables balance - Employee''s Contribution', v_book, 'ACCOUNTING', 'JEV-FGLJ-0130', now());
    END IF;

    -- 2-99-99-990 row 131: Monthly Support
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0131', '2-99-99-990-9131', 'Other Payables - Monthly Support', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0131') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0131', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Monthly Support', 76760.97, 76760.97, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0131')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9131', GREATEST(-76760.97,0), GREATEST(76760.97,0), 'Other Payables balance - Monthly Support')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9131', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-76760.97,0), GREATEST(76760.97,0), 'Other Payables balance - Monthly Support', v_book, 'ACCOUNTING', 'JEV-FGLJ-0131', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(76760.97,0), GREATEST(-76760.97,0), 'Other Payables balance - Monthly Support')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(76760.97,0), GREATEST(-76760.97,0), 'Other Payables balance - Monthly Support', v_book, 'ACCOUNTING', 'JEV-FGLJ-0131', now());
    END IF;

    -- 2-99-99-990 row 132: Others
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0132', '2-99-99-990-9132', 'Other Payables - Others', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0132') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0132', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Others', 103569391.24, 103569391.24, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0132')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9132', GREATEST(-103569391.24,0), GREATEST(103569391.24,0), 'Other Payables balance - Others')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9132', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-103569391.24,0), GREATEST(103569391.24,0), 'Other Payables balance - Others', v_book, 'ACCOUNTING', 'JEV-FGLJ-0132', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(103569391.24,0), GREATEST(-103569391.24,0), 'Other Payables balance - Others')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(103569391.24,0), GREATEST(-103569391.24,0), 'Other Payables balance - Others', v_book, 'ACCOUNTING', 'JEV-FGLJ-0132', now());
    END IF;

    -- 2-99-99-990 row 133: COLA
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0133', '2-99-99-990-9133', 'Other Payables - COLA', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0133') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0133', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - COLA', 177353.66, 177353.66, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0133')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9133', GREATEST(-177353.66,0), GREATEST(177353.66,0), 'Other Payables balance - COLA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9133', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-177353.66,0), GREATEST(177353.66,0), 'Other Payables balance - COLA', v_book, 'ACCOUNTING', 'JEV-FGLJ-0133', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(177353.66,0), GREATEST(-177353.66,0), 'Other Payables balance - COLA')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(177353.66,0), GREATEST(-177353.66,0), 'Other Payables balance - COLA', v_book, 'ACCOUNTING', 'JEV-FGLJ-0133', now());
    END IF;

    -- 2-99-99-990 row 134: 2023 Accruals
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0134', '2-99-99-990-9134', 'Other Payables - 2023 Accruals', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0134') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0134', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - 2023 Accruals', 11441.66, 11441.66, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0134')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9134', GREATEST(-11441.66,0), GREATEST(11441.66,0), 'Other Payables balance - 2023 Accruals')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9134', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-11441.66,0), GREATEST(11441.66,0), 'Other Payables balance - 2023 Accruals', v_book, 'ACCOUNTING', 'JEV-FGLJ-0134', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(11441.66,0), GREATEST(-11441.66,0), 'Other Payables balance - 2023 Accruals')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(11441.66,0), GREATEST(-11441.66,0), 'Other Payables balance - 2023 Accruals', v_book, 'ACCOUNTING', 'JEV-FGLJ-0134', now());
    END IF;

    -- 2-99-99-990 row 135: CoSP Wages - 2024 Accruals
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0135', '2-99-99-990-9135', 'Other Payables - CoSP Wages - 2024 Accruals', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0135') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0135', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - CoSP Wages - 2024 Accruals', 980591.85, 980591.85, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0135')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9135', GREATEST(-980591.85,0), GREATEST(980591.85,0), 'Other Payables balance - CoSP Wages - 2024 Accruals')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9135', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-980591.85,0), GREATEST(980591.85,0), 'Other Payables balance - CoSP Wages - 2024 Accruals', v_book, 'ACCOUNTING', 'JEV-FGLJ-0135', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(980591.85,0), GREATEST(-980591.85,0), 'Other Payables balance - CoSP Wages - 2024 Accruals')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(980591.85,0), GREATEST(-980591.85,0), 'Other Payables balance - CoSP Wages - 2024 Accruals', v_book, 'ACCOUNTING', 'JEV-FGLJ-0135', now());
    END IF;

    -- 2-99-99-990 row 136: Insurance (Region)
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0136', '2-99-99-990-9136', 'Other Payables - Insurance (Region)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0136') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0136', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Insurance (Region)', 2314002.76, 2314002.76, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0136')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9136', GREATEST(-2314002.76,0), GREATEST(2314002.76,0), 'Other Payables balance - Insurance (Region)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9136', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-2314002.76,0), GREATEST(2314002.76,0), 'Other Payables balance - Insurance (Region)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0136', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(2314002.76,0), GREATEST(-2314002.76,0), 'Other Payables balance - Insurance (Region)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(2314002.76,0), GREATEST(-2314002.76,0), 'Other Payables balance - Insurance (Region)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0136', now());
    END IF;

    -- 2-99-99-990 row 137: Cancelled/Unclaimed Checks
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0137', '2-99-99-990-9137', 'Other Payables - Cancelled/Unclaimed Checks', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0137') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0137', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Cancelled/Unclaimed Checks', 129200.94, 129200.94, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0137')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9137', GREATEST(-129200.94,0), GREATEST(129200.94,0), 'Other Payables balance - Cancelled/Unclaimed Checks')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9137', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-129200.94,0), GREATEST(129200.94,0), 'Other Payables balance - Cancelled/Unclaimed Checks', v_book, 'ACCOUNTING', 'JEV-FGLJ-0137', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(129200.94,0), GREATEST(-129200.94,0), 'Other Payables balance - Cancelled/Unclaimed Checks')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(129200.94,0), GREATEST(-129200.94,0), 'Other Payables balance - Cancelled/Unclaimed Checks', v_book, 'ACCOUNTING', 'JEV-FGLJ-0137', now());
    END IF;

    -- 2-99-99-990 row 138: Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case 
    INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
    VALUES ('FGLJ0138', '2-99-99-990-9138', 'Other Payables - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)', 'Liability', '855', true, 'Active')
    ON CONFLICT (account_id) DO NOTHING;
    IF NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers WHERE jev_no = 'JEV-FGLJ-0138') THEN
        INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES ('JEV-FGLJ-0138', '2025-09-30', NULL, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, 'Other Payables balance - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)', 273878528.03, 273878528.03, v_book, 'SETUP', 'ACCOUNTING', 'JEV-FGLJ-0138')
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, '2-99-99-990-9138', GREATEST(-273878528.03,0), GREATEST(273878528.03,0), 'Other Payables balance - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, '2-99-99-990-9138', EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(-273878528.03,0), GREATEST(273878528.03,0), 'Other Payables balance - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0138', now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(273878528.03,0), GREATEST(-273878528.03,0), 'Other Payables balance - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)')
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM DATE '2025-09-30')::smallint, '2025-09-30', GREATEST(273878528.03,0), GREATEST(-273878528.03,0), 'Other Payables balance - Legal Claims (Lapasan Region 10 - Bernabe Noble et al. Case No. 7847)', v_book, 'ACCOUNTING', 'JEV-FGLJ-0138', now());
    END IF;

    RAISE NOTICE 'Migration complete';
END $$;

-- Flip all 10 formats to live GL (credit-normal liabilities).
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-01-01-140';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-02-01-010';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-02-01-040';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-02-01-050';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-02-01-060';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-02-01-090';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-03-01-050';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-04-01-010';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-06-01-020';
UPDATE fims.financial_schedule_formats SET source_type='gl', group_dimension='rc_officer', normal_side='credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now() WHERE account_code = '2-99-99-990';

-- Soft-delete the old manual entries (superseded by the live GL computation above).
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-01-01-140' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-02-01-010' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-02-01-040' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-02-01-050' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-02-01-060' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-02-01-090' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-03-01-050' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-04-01-010' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-06-01-020' AND deleted_at IS NULL;
UPDATE fims.financial_schedule_entries SET deleted_at = now() WHERE account_code = '2-99-99-990' AND deleted_at IS NULL;