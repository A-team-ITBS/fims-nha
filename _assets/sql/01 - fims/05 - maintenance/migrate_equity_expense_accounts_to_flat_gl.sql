-- ============================================================================
-- One-off maintenance script: migrates 4 accounts off the Financial Schedule's
-- 'manual' typed-row rows onto plain chart_of_accounts sub-ledgers + live GL
-- computation (FinancialScheduleService::scheduleGlOfficer()) — same pattern
-- as "migrate_accounts_payable_to_vendor_gl.sql", but with NO registry table
-- (no real vendor/officer/bank entity exists for these rows — each row is a
-- named line item: an Advice of Allotment reference, a donated/JV project, a
-- revalued land parcel, or a program/region combination). The user explicitly
-- approved flattening any section/sub-group structure down to one name +
-- one amount per sub-ledger; the original rows stay intact (soft-deleted)
-- in fims.financial_schedule_entries for audit/rollback.
--
-- 3-01-01-010 (Accumulated Surplus) is explicitly OUT OF SCOPE — it is the
-- account used as the inert counter-leg below, so it cannot be its own
-- counter-account; left as 'manual' per the user's decision.
--
--   3-01-01-020 Government Equity          (Equity, credit-normal)  — 46 rows
--   3-01-01-030 Contributed Capital        (Equity, credit-normal)  — 33 rows
--   3-02-01-010 Revaluation Surplus        (Equity, credit-normal)  —  4 rows
--   5-02-14-990 Assistance/Subsidies/Contribution-Others (Expense, debit-normal) — 61 rows
-- ============================================================================

DO $$
DECLARE
    v_counter_account CONSTANT varchar := '3-01-01-010';   -- Accumulated Surplus — stand-in counter-leg (safe: none of these 4 accounts IS 3-01-01-010)
    v_book            int := 1;   -- Main Office
    r                 RECORD;
    v_seq             int;
    v_account_id      varchar;
    v_account_code    varchar;
    v_name             text;
    v_amount           numeric;
    v_jev              int;
    v_jl               int;
    v_parent           varchar;
    v_parent_title      text;
    v_jev_prefix        varchar;
    v_id_prefix         varchar;
BEGIN
    -- ====================================================================
    -- 1) 3-01-01-020 Government Equity — particulars (AA reference) + amount
    -- ====================================================================
    v_parent := '860'; v_parent_title := 'Government Equity'; v_jev_prefix := 'GEQ'; v_id_prefix := 'GEQ';
    v_seq := 0;
    FOR r IN SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
              WHERE account_code = '3-01-01-020' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'particulars');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        v_account_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_account_code := '3-01-01-020-' || (2000 + v_seq)::text;
        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, v_parent_title || ' - ' || v_name, 'Equity', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES (v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- Cr the sub-ledger (equity is credit-normal): a positive typed amount -> credit; a negative typed amount -> debit (so the net raw balance is negative, flipping correctly live)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Government Equity: % rows', v_seq;

    -- ====================================================================
    -- 2) 3-01-01-030 Contributed Capital — particulars + amount
    -- ====================================================================
    v_parent := '861'; v_parent_title := 'Contributed Capital'; v_jev_prefix := 'CCP'; v_id_prefix := 'CCP';
    v_seq := 0;
    FOR r IN SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
              WHERE account_code = '3-01-01-030' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'particulars');
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        v_account_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_account_code := '3-01-01-030-' || (2000 + v_seq)::text;
        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, v_parent_title || ' - ' || v_name, 'Equity', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES (v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Contributed Capital: % rows', v_seq;

    -- ====================================================================
    -- 3) 3-02-01-010 Revaluation Surplus — project + description + amount
    -- ====================================================================
    v_parent := '864'; v_parent_title := 'Revaluation Surplus'; v_jev_prefix := 'RVS'; v_id_prefix := 'RVS';
    v_seq := 0;
    FOR r IN SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
              WHERE account_code = '3-02-01-010' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'project') || CASE WHEN COALESCE(trim(r.row_data->>'description'), '') <> '' THEN ' - ' || trim(r.row_data->>'description') ELSE '' END;
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        v_account_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_account_code := '3-02-01-010-' || (2000 + v_seq)::text;
        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, v_parent_title || ' - ' || v_name, 'Equity', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES (v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Revaluation Surplus: % rows', v_seq;

    -- ====================================================================
    -- 4) 5-02-14-990 Assistance/Subsidies/Contribution-Others — group_label (program) + region + amount, EXPENSE (debit-normal)
    -- ====================================================================
    v_parent := '1151'; v_parent_title := 'Assistance/Subsidies/Contribution-Others'; v_jev_prefix := 'ASC'; v_id_prefix := 'ASC';
    v_seq := 0;
    FOR r IN SELECT entry_id, group_label, row_data, as_of_date FROM fims.financial_schedule_entries
              WHERE account_code = '5-02-14-990' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.group_label) || CASE WHEN COALESCE(trim(r.row_data->>'region'), '') <> '' THEN ' - ' || trim(r.row_data->>'region') ELSE '' END;
        v_amount := ROUND(COALESCE((r.row_data->>'amount')::numeric, 0), 2);
        v_account_id := v_id_prefix || LPAD(v_seq::text, 4, '0');
        v_account_code := '5-02-14-990-' || (2000 + v_seq)::text;
        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_id = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, v_parent_title || ' - ' || v_name, 'Expense', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES (v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    v_parent_title || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- Dr the sub-ledger (expense is debit-normal): a positive typed amount -> debit; a negative typed amount -> credit
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), v_name, v_book, 'ACCOUNTING', v_jev_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Assistance/Subsidies/Contribution-Others: % rows', v_seq;
END $$;

-- Flip all 4 formats to read live from GL; preserve existing metadata (footnote/signature/grand_total_label/title_template).
UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
WHERE account_code IN ('3-01-01-020', '3-01-01-030', '3-02-01-010');

UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
    columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
WHERE account_code = '5-02-14-990';

-- Old typed rows are superseded by the live GL computation above; keep them (soft-deleted) for audit/rollback.
UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code IN ('3-01-01-020', '3-01-01-030', '3-02-01-010', '5-02-14-990') AND deleted_at IS NULL;
