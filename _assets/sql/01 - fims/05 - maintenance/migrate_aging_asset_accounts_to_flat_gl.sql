-- ============================================================================
-- One-off maintenance: migrates 9 asset-side 'manual' Financial Schedules to
-- live GL computation, same pattern as "migrate_accounts_payable_to_vendor_gl.sql"
-- but WITHOUT a real registry table (no vendor/officer/bank match exists for
-- these line items) -- just a plain fims.chart_of_accounts child per row and a
-- GL posting. The user explicitly approved FLATTENING away each account's
-- aging buckets (CURRENT/LONG TERM/DORMANT/0-90.../OVER 3 YEARS) and section/
-- group/subgroup structure on the LIVE view: only one name + one total amount
-- survives per row going forward. The original typed rows are preserved,
-- soft-deleted, in fims.financial_schedule_entries for audit/rollback.
--
-- All 9 are Asset-type (debit-normal): each row's amount is DEBITED to its own
-- new sub-ledger account, with the counter-leg credited to 3-01-01-010
-- (Accumulated Surplus) -- a balance restatement, not a real transaction, same
-- stand-in convention used by every migration this session.
-- ============================================================================

DO $$
DECLARE
    v_counter CONSTANT varchar := '3-01-01-010';
    v_book    int := 1;
    r         RECORD;
    v_seq     int;
    v_acct_id varchar;
    v_code    varchar;
    v_name    text;
    v_amount  numeric;
    v_jev     int;
    v_jl      int;

    -- per-account config, applied in turn below
    v_parent_id    varchar;
    v_parent_title varchar;
    v_id_prefix    varchar;
BEGIN
    -- ====================================================================
    -- 1) 1-03-01-040 Loans Receivable-Local Government Units
    --    name = project, amount = total
    -- ====================================================================
    v_parent_id := '91'; v_parent_title := 'Loans Receivable-Local Government Units'; v_id_prefix := 'LRV';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-01-040' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := NULLIF(trim(r.row_data->>'project'), '');
        v_amount := ROUND(COALESCE((r.row_data->>'total')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-01-040-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-01-040: % rows', v_seq;

    -- ====================================================================
    -- 2) 1-03-01-042 Allowance for Impairment-Loans Receivable-LGUs
    --    name = project, amount = amount
    -- ====================================================================
    v_parent_id := '92'; v_parent_title := 'Allowance for Impairment-Loans Receivable-Local Government Units'; v_id_prefix := 'LRI';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-01-042' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := NULLIF(trim(r.row_data->>'project'), '');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-01-042-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-01-042: % rows', v_seq;

    -- ====================================================================
    -- 3) 1-03-01-050 Interests Receivable
    --    name = group_label - subgroup_label - particulars (blanks omitted), amount = amount
    -- ====================================================================
    v_parent_id := '93'; v_parent_title := 'Interests Receivable'; v_id_prefix := 'INR';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, group_label, subgroup_label, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-01-050' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(both ' - ' from
            NULLIF(trim(r.group_label), '') || COALESCE(' - ' || NULLIF(trim(r.subgroup_label), ''), '') ||
            COALESCE(' - ' || NULLIF(trim(r.row_data->>'particulars'), ''), ''));
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL OR v_name = '';
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-01-050-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-01-050: % rows', v_seq;

    -- ====================================================================
    -- 4) 1-03-01-052 Allowance for Impairment-Interests Receivable
    --    name = group_label - particulars (subgroup always blank for this account), amount = amount
    -- ====================================================================
    v_parent_id := '94'; v_parent_title := 'Allowance for Impairment-Interests Receivable'; v_id_prefix := 'INI';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, group_label, subgroup_label, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-01-052' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(both ' - ' from
            NULLIF(trim(r.group_label), '') || COALESCE(' - ' || NULLIF(trim(r.subgroup_label), ''), '') ||
            COALESCE(' - ' || NULLIF(trim(r.row_data->>'particulars'), ''), ''));
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL OR v_name = '';
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-01-052-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-01-052: % rows', v_seq;

    -- ====================================================================
    -- 5) 1-03-03-010 Due from National Government Agencies
    --    name = particulars (fallback project), amount = amount (sections/group dropped)
    -- ====================================================================
    v_parent_id := '146'; v_parent_title := 'Due from National Government Agencies'; v_id_prefix := 'NGA';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-03-010' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := COALESCE(NULLIF(trim(r.row_data->>'particulars'), ''), NULLIF(trim(r.row_data->>'project'), ''));
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-03-010-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-03-010: % rows', v_seq;

    -- ====================================================================
    -- 6) 1-03-03-012 Allowance for Impairment-Due from National Government Agencies
    --    name = particulars, amount = amount
    -- ====================================================================
    v_parent_id := '147'; v_parent_title := 'Allowance for Impairment-Due from National Government Agencies'; v_id_prefix := 'NGI';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-03-012' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := NULLIF(trim(r.row_data->>'particulars'), '');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-03-012-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-03-012: % rows', v_seq;

    -- ====================================================================
    -- 7) 1-03-03-030 Due from Local Government Units (Advances sub-schedule)
    --    name = lgu, amount = amount (aging buckets dropped; sections dropped --
    --    rows kept separate per original row even if the same lgu name repeats)
    -- ====================================================================
    v_parent_id := '148'; v_parent_title := 'Due from Local Government Units'; v_id_prefix := 'LGA';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-03-030' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := COALESCE(NULLIF(trim(r.row_data->>'lgu'), ''), NULLIF(trim(r.row_data->>'project'), ''));
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-03-030-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-03-030: % rows', v_seq;

    -- ====================================================================
    -- 8) 1-03-03-032 Allowance for Impairment-Due from Local Government Units
    --    name = particulars, amount = amount
    -- ====================================================================
    v_parent_id := '149'; v_parent_title := 'Allowance for Impairment-Due from Local Government Units'; v_id_prefix := 'LGI';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-03-032' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := NULLIF(trim(r.row_data->>'particulars'), '');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-03-032-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-03-032: % rows', v_seq;

    -- ====================================================================
    -- 9) 1-03-03-052 Allowance for Impairment-Due from Other Government Corporations
    --    name = particulars, amount = amount
    -- ====================================================================
    v_parent_id := '151'; v_parent_title := 'Allowance for Impairment-Due from Other Government Corporations'; v_id_prefix := 'OGI';
    v_seq := 0;
    FOR r IN SELECT entry_id, as_of_date, row_data FROM fims.financial_schedule_entries
              WHERE account_code = '1-03-03-052' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name   := NULLIF(trim(r.row_data->>'particulars'), '');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        CONTINUE WHEN v_name IS NULL;
        v_acct_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_code    := '1-03-03-052-2' || LPAD(v_seq::text, 3, '0');
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_acct_id);
        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_acct_id, v_code, v_parent_title || ' - ' || v_name, 'Asset', v_parent_id, true, 'Active');
        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-' || v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_code, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount,0), GREATEST(-v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount,0), GREATEST(v_amount,0), v_parent_title || ' - ' || v_name, v_book, 'ACCOUNTING', v_id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE '1-03-03-052: % rows', v_seq;
END $$;

-- Flip all 9 formats to live GL, flattened to name+amount.
UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
WHERE account_code IN ('1-03-01-040','1-03-01-042','1-03-01-050','1-03-01-052','1-03-03-010','1-03-03-012','1-03-03-030','1-03-03-032','1-03-03-052');

-- Old typed rows are superseded by the live GL computation above; soft-delete for audit/rollback.
UPDATE fims.financial_schedule_entries SET deleted_at = now()
WHERE account_code IN ('1-03-01-040','1-03-01-042','1-03-01-050','1-03-01-052','1-03-03-010','1-03-03-012','1-03-03-030','1-03-03-032','1-03-03-052')
  AND deleted_at IS NULL;
