-- ============================================================================
-- One-off maintenance script: migrates 4 officer/employee-related accounts off
-- the Financial Schedule's 'manual' typed-row rows and onto real
-- fims.accountable_officers records, each with its own GL (parent)/SL (child
-- chart_of_accounts) pair — same convention as "migrate_accounts_payable_to_
-- vendor_gl.sql" (vendors) — instead of a free-text officer/name string with
-- no Chart-of-Accounts or registry source behind it.
--
-- Accounts (parent account_id, normal side, the row_data keys used for the
-- officer's name and the amount to post):
--   2-01-01-020  Due to Officers and Employees            (709) credit  name/ending
--   1-03-99-020  Due from Officers and Employees          (165) debit   officer/amount
--   1-99-01-030  Advances to Special Disbursing Officer   (671) debit   officer/amount
--   1-99-01-040  Advances to Officers and Employees-Travel(672) debit   officer/amount
--
-- 1-99-01-030 already has ONE real officer wired up from an earlier seed
-- ("43 - fims_accountable_officers_ncr_north_sample.sql": SDO01, Jaira May
-- Ortiz, sl_code '1-99-01-030-0001') — left untouched; new sub-ledger codes
-- here start at "...-1001" to avoid any collision with it.
--
-- For a nonzero balance: one SETUP JEV posting to the officer's own
-- sub-ledger account (credit for the liability, debit for the 3 receivable/
-- advance accounts) — the counter-leg is the opposite side of Accumulated
-- Surplus (3-01-01-010), the same stand-in counter-account convention used
-- throughout this session's migrations; this is a balance restatement, not a
-- real transaction.
--
-- Formats are then flipped from source_type='manual' to 'gl' + group_
-- dimension 'rc_officer' + normal_side set per account, columns[0].key set to
-- 'name' (FinancialScheduleService::scheduleGlOfficer() always emits the
-- entity label under the key 'name' — a mismatched column key leaves that
-- column blank in the UI, the exact bug hit once already during the Accounts
-- Payable migration). Old manual entries are soft-deleted, not dropped.
-- ============================================================================

-- ── 1) 2-01-01-020 Due to Officers and Employees (liability, credit) ────────
DO $$
DECLARE
    v_parent CONSTANT varchar := '709';
    v_counter CONSTANT varchar := '3-01-01-010';
    v_book int := 1;
    r RECORD;
    v_seq int := 0;
    v_account_id varchar;
    v_account_code varchar;
    v_officer_id int;
    v_name text;
    v_amount numeric;
    v_jev int;
    v_jl int;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
         WHERE account_code = '2-01-01-020' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'name');
        v_amount := COALESCE((r.row_data->>'ending')::numeric, 0);
        v_account_id := 'DOE' || LPAD(v_seq::text, 4, '0');
        v_account_code := '2-01-01-020-1' || LPAD(v_seq::text, 3, '0');

        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.accountable_officers WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Due to Officers and Employees - ' || v_name, 'Liability', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.accountable_officers (first_name, last_name, coa_account_id, sl_code, status, officer_type)
        VALUES (v_name, '', v_parent, v_account_id, 'ACTIVE', 'EMPLOYEE_PAYABLE')
        RETURNING accountable_officer_id INTO v_officer_id;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-DOE-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    'Due to Officers and Employees balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'DOE-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- credit-normal: a positive balance is a credit on the sub-ledger (a negative source amount flips to a debit instead)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to Officers and Employees - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to Officers and Employees - ' || v_name, v_book, 'ACCOUNTING', 'DOE-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to Officers and Employees - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to Officers and Employees - ' || v_name, v_book, 'ACCOUNTING', 'DOE-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Migrated % rows for 2-01-01-020', v_seq;
END $$;

-- ── 2) 1-03-99-020 Due from Officers and Employees (asset, debit) ───────────
DO $$
DECLARE
    v_parent CONSTANT varchar := '165';
    v_counter CONSTANT varchar := '3-01-01-010';
    v_book int := 1;
    r RECORD;
    v_seq int := 0;
    v_account_id varchar;
    v_account_code varchar;
    v_officer_id int;
    v_name text;
    v_amount numeric;
    v_jev int;
    v_jl int;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
         WHERE account_code = '1-03-99-020' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'officer');
        v_amount := COALESCE((r.row_data->>'amount')::numeric, 0);
        v_account_id := 'DFE' || LPAD(v_seq::text, 4, '0');
        v_account_code := '1-03-99-020-1' || LPAD(v_seq::text, 3, '0');

        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.accountable_officers WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Due from Officers and Employees - ' || v_name, 'Asset', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.accountable_officers (first_name, last_name, coa_account_id, sl_code, status, officer_type)
        VALUES (v_name, '', v_parent, v_account_id, 'ACTIVE', 'EMPLOYEE_RECEIVABLE')
        RETURNING accountable_officer_id INTO v_officer_id;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-DFE-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    'Due from Officers and Employees balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'DFE-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- debit-normal: a positive balance is a debit on the sub-ledger (a negative source amount flips to a credit instead)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due from Officers and Employees - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due from Officers and Employees - ' || v_name, v_book, 'ACCOUNTING', 'DFE-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due from Officers and Employees - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due from Officers and Employees - ' || v_name, v_book, 'ACCOUNTING', 'DFE-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Migrated % rows for 1-03-99-020', v_seq;
END $$;

-- ── 3) 1-99-01-030 Advances to Special Disbursing Officer (asset, debit) ────
DO $$
DECLARE
    v_parent CONSTANT varchar := '671';
    v_counter CONSTANT varchar := '3-01-01-010';
    v_book int := 1;
    r RECORD;
    v_seq int := 0;
    v_account_id varchar;
    v_account_code varchar;
    v_officer_id int;
    v_name text;
    v_amount numeric;
    v_jev int;
    v_jl int;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
         WHERE account_code = '1-99-01-030' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'officer');
        v_amount := COALESCE((r.row_data->>'amount')::numeric, 0);
        v_account_id := 'SDOV' || LPAD(v_seq::text, 4, '0');
        -- offset at -1001 to stay clear of the pre-existing real sub-ledger "1-99-01-030-0001" (SDO01, Jaira May Ortiz)
        v_account_code := '1-99-01-030-1' || LPAD(v_seq::text, 3, '0');

        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.accountable_officers WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Advances to Special Disbursing Officer - ' || v_name, 'Asset', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.accountable_officers (first_name, last_name, coa_account_id, sl_code, status, officer_type)
        VALUES (v_name, '', v_parent, v_account_id, 'ACTIVE', 'SDO_ADVANCE')
        RETURNING accountable_officer_id INTO v_officer_id;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-SDO-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    'Advances to SDO balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'SDO-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Advances to SDO - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Advances to SDO - ' || v_name, v_book, 'ACCOUNTING', 'SDO-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Advances to SDO - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Advances to SDO - ' || v_name, v_book, 'ACCOUNTING', 'SDO-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Migrated % rows for 1-99-01-030', v_seq;
END $$;

-- ── 4) 1-99-01-040 Advances to Officers and Employees-Travel (asset, debit) ─
DO $$
DECLARE
    v_parent CONSTANT varchar := '672';
    v_counter CONSTANT varchar := '3-01-01-010';
    v_book int := 1;
    r RECORD;
    v_seq int := 0;
    v_account_id varchar;
    v_account_code varchar;
    v_officer_id int;
    v_name text;
    v_amount numeric;
    v_jev int;
    v_jl int;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
         WHERE account_code = '1-99-01-040' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq := v_seq + 1;
        v_name := trim(r.row_data->>'officer');
        v_amount := COALESCE((r.row_data->>'amount')::numeric, 0);
        v_account_id := 'TRV' || LPAD(v_seq::text, 4, '0');
        v_account_code := '1-99-01-040-1' || LPAD(v_seq::text, 3, '0');

        CONTINUE WHEN v_name = '' OR EXISTS (SELECT 1 FROM fims.accountable_officers WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Advances to Officers and Employees - ' || v_name, 'Asset', v_parent, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.accountable_officers (first_name, last_name, coa_account_id, sl_code, status, officer_type)
        VALUES (v_name, '', v_parent, v_account_id, 'ACTIVE', 'TRAVEL_ADVANCE')
        RETURNING accountable_officer_id INTO v_officer_id;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES ('JEV-TRV-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                    'Travel advance balance - ' || v_name, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'TRV-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Travel advance - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Travel advance - ' || v_name, v_book, 'ACCOUNTING', 'TRV-' || LPAD(v_seq::text, 4, '0'), now());

            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Travel advance - ' || v_name) RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Travel advance - ' || v_name, v_book, 'ACCOUNTING', 'TRV-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;
    RAISE NOTICE 'Migrated % rows for 1-99-01-040', v_seq;
END $$;

-- ── Flip all 4 formats to read live from GL ──────────────────────────────────
UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit',
    columns = '[{"key":"name","label":"NAME","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
 WHERE account_code = '2-01-01-020';

UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
    columns = '[{"key":"name","label":"OFFICE/EMPLOYEE","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
 WHERE account_code = '1-03-99-020';

UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
    columns = '[{"key":"name","label":"ACCOUNTABLE OFFICER","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
 WHERE account_code = '1-99-01-030';

UPDATE fims.financial_schedule_formats SET
    source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit',
    columns = '[{"key":"name","label":"ACCOUNTABLE OFFICER","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
    updated_at = now()
 WHERE account_code = '1-99-01-040';

-- ── Soft-delete the superseded manual entries (kept for audit/rollback) ──────
UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code IN ('2-01-01-020', '1-03-99-020', '1-99-01-030', '1-99-01-040') AND deleted_at IS NULL;
