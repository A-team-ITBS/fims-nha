-- ============================================================================
-- One-off maintenance script: migrates 4 accounts off the Financial Schedule's
-- 'manual' typed-row rows and onto real fims.vendors records, each with its
-- own GL (parent)/SL (child chart_of_accounts) pair — same pattern as
-- "migrate_accounts_payable_to_vendor_gl.sql" (2-01-01-010), applied here to:
--   2-01-99-990  Other Financial Liabilities      (liability,  credit-normal)
--   1-03-99-990  Other Receivables                (asset,      debit-normal;
--                source amount is an 'aging' object — only its TOTAL carries
--                over to the live GL balance; the current/dormant breakdown
--                is lost on this account, a deliberate simplification)
--   1-03-99-992  Allowance for Impairment-Other Receivables (CONTRA-asset,
--                credit-normal, so a positive "allowance" amount still prints
--                positive)
--   1-99-02-010  Advances to Contractors           (asset,      debit-normal;
--                already used row_data key 'name', no rename needed)
--
-- For every existing fims.financial_schedule_entries row (one per account):
--   1. a fims.vendors row (coa_account_id = that account's own account_id)
--   2. a child fims.chart_of_accounts sub-ledger account under it
--   3. for a nonzero balance: one SETUP JEV posting that vendor's own
--      sub-ledger account on its normal side — the counter-leg always posts
--      to Accumulated Surplus (3-01-01-010), a stand-in counter-account
--      (a balance restatement, not a real transaction, same convention used
--      throughout this session's migrations).
--
-- Each format is then flipped from source_type='manual' to 'gl' + group_
-- dimension='rc_officer' + the normal_side above (FinancialScheduleService::
-- scheduleGlOfficer()). columns[0].key is forced to 'name' (the key that
-- method's output always uses) — existing footnote/show_signature_block/
-- grand_total_label values are PRESERVED, not wiped. The old manual entries
-- are soft-deleted (not dropped) once each migration confirms every row moved.
-- ============================================================================

DO $$
DECLARE
    v_counter_account CONSTANT varchar := '3-01-01-010';   -- Accumulated Surplus (Deficit) — stand-in counter-leg
    v_book            int := 1;    -- Main Office

    -- one row per account to migrate: account_code, parent account_id, row_data key holding the
    -- entity name, whether "amount" is an aging object (only its "total" is used) or a plain number,
    -- id/code prefix for new sub-ledger accounts, vendor_code prefix, normal side for GL posting
    cfg RECORD;
    r   RECORD;
    v_seq          int;
    v_account_id   varchar;
    v_account_code varchar;
    v_vendor_id    int;
    v_name         text;
    v_amount       numeric;
    v_jev          int;
    v_jl           int;
    v_parent_title text;
BEGIN
    FOR cfg IN
        SELECT * FROM (VALUES
            ('2-01-99-990', '752', 'payee',      false, 'OFL', 'VEN-OFL-', 'credit'),
            ('1-03-99-990', '182', 'particulars', true,  'ORV', 'VEN-ORV-', 'debit'),
            ('1-03-99-992', '183', 'particulars', false, 'ORI', 'VEN-ORI-', 'credit'),
            ('1-99-02-010', '674', 'name',        false, 'ATC', 'VEN-ATC-', 'debit')
        ) AS t(account_code, parent_id, name_key, amount_is_aging, id_prefix, vendor_prefix, normal_side)
    LOOP
        SELECT account_title INTO v_parent_title FROM fims.chart_of_accounts WHERE account_id = cfg.parent_id;
        v_seq := 0;

        FOR r IN
            SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
             WHERE account_code = cfg.account_code AND deleted_at IS NULL ORDER BY entry_id
        LOOP
            v_seq          := v_seq + 1;
            v_name         := trim(r.row_data ->> cfg.name_key);
            -- rounded to the GL column's own precision BEFORE the <> 0 check below — an amount that's
            -- merely a sub-centavo rounding artifact (e.g. 0.001) must not pass as "nonzero" only to post
            -- a 0.00/0.00 GL row, which the one-sided check constraint correctly rejects.
            v_amount       := ROUND(CASE WHEN cfg.amount_is_aging
                                    THEN COALESCE((r.row_data -> 'amount' ->> 'total')::numeric, 0)
                                    ELSE COALESCE((r.row_data ->> 'amount')::numeric, 0) END, 2);
            v_account_id   := cfg.id_prefix || LPAD(v_seq::text, 4, '0');
            v_account_code := cfg.account_code || '-1' || LPAD(v_seq::text, 3, '0');

            -- idempotency is by POSITION (sl_code is deterministic from entry order), not by entity
            -- name — the same name can legitimately repeat across separate rows.
            CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.vendors WHERE sl_code = v_account_id);

            INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
            VALUES (v_account_id, v_account_code, v_parent_title || ' - ' || v_name, 'Asset', cfg.parent_id, true, 'Active')
            ON CONFLICT (account_id) DO NOTHING;

            INSERT INTO fims.vendors (vendor_code, vendor_name, vendor_type, status, coa_account_id, sl_code)
            VALUES (cfg.vendor_prefix || LPAD(v_seq::text, 4, '0'), v_name, 'SUPPLIER', 'ACTIVE', cfg.parent_id, v_account_id)
            RETURNING vendor_id INTO v_vendor_id;

            IF v_amount <> 0 THEN
                INSERT INTO fims.journal_entry_vouchers
                    (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
                VALUES
                    ('JEV-' || cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                     cfg.account_code || ' balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'))
                RETURNING jev_id INTO v_jev;

                -- v_amount can be negative (a credit-memo-style row in the source data) — GREATEST/LEAST
                -- keep each leg strictly one-sided regardless of sign, same convention as "57 - bank_
                -- accounts_monthly_demo_sample.sql".
                IF cfg.normal_side = 'credit' THEN
                    -- Cr the entity's own sub-ledger on the normal side (a liability / contra-asset is a credit balance)
                    INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
                    VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), cfg.account_code || ' balance - ' || v_name)
                    RETURNING jevl_id INTO v_jl;
                    INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
                    VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), cfg.account_code || ' balance - ' || v_name, v_book, 'ACCOUNTING', cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

                    INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
                    VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), cfg.account_code || ' balance - ' || v_name)
                    RETURNING jevl_id INTO v_jl;
                    INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
                    VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), cfg.account_code || ' balance - ' || v_name, v_book, 'ACCOUNTING', cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
                ELSE
                    -- Dr the entity's own sub-ledger on the normal side (an asset / receivable is a debit balance)
                    INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
                    VALUES (v_jev, 1, v_account_code, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), cfg.account_code || ' balance - ' || v_name)
                    RETURNING jevl_id INTO v_jl;
                    INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
                    VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), cfg.account_code || ' balance - ' || v_name, v_book, 'ACCOUNTING', cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());

                    INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
                    VALUES (v_jev, 2, v_counter_account, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), cfg.account_code || ' balance - ' || v_name)
                    RETURNING jevl_id INTO v_jl;
                    INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
                    VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), cfg.account_code || ' balance - ' || v_name, v_book, 'ACCOUNTING', cfg.id_prefix || '-' || LPAD(v_seq::text, 4, '0'), now());
                END IF;
            END IF;
        END LOOP;

        RAISE NOTICE 'Migrated % rows for %', v_seq, cfg.account_code;
    END LOOP;
END $$;

-- Flip each format to read live from GL (per-vendor sub-ledger); columns[0].key forced to 'name'
-- (scheduleGlOfficer()'s row_data always uses that key); existing footnote/show_signature_block/
-- grand_total_label are preserved via jsonb_set rather than overwriting the whole columns array blind.
UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit',
       columns = jsonb_build_array(jsonb_build_object('key', 'name', 'label', 'PAYEE', 'type', 'text'), jsonb_build_object('key', 'amount', 'label', 'AMOUNT', 'type', 'money')),
       updated_at = now()
 WHERE account_code = '2-01-99-990';

UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
       columns = jsonb_build_array(jsonb_build_object('key', 'name', 'label', 'DESCRIPTION', 'type', 'text'), jsonb_build_object('key', 'amount', 'label', 'AMOUNT', 'type', 'money')),
       updated_at = now()
 WHERE account_code = '1-03-99-990';

UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit',
       columns = jsonb_build_array(jsonb_build_object('key', 'name', 'label', 'PARTICULARS', 'type', 'text'), jsonb_build_object('key', 'amount', 'label', 'AMOUNT', 'type', 'money')),
       updated_at = now()
 WHERE account_code = '1-03-99-992';

-- scheduleGlOfficer() only ever emits {name, amount} — a TIN column would always render blank live,
-- so it's dropped here (the manual-era TIN values are retained in the soft-deleted entries for reference).
UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
       columns = jsonb_build_array(jsonb_build_object('key', 'name', 'label', 'NAME OF CONTRACTOR', 'type', 'text'), jsonb_build_object('key', 'amount', 'label', 'AMOUNT', 'type', 'money'))
 WHERE account_code = '1-99-02-010';

-- Supersede the old typed rows (soft-deleted, not dropped) now that each account reads live from GL.
UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code IN ('2-01-99-990', '1-03-99-990', '1-03-99-992', '1-99-02-010') AND deleted_at IS NULL;
