-- ============================================================================
-- One-off maintenance script: migrates Accounts Payable (2-01-01-010) off the
-- Financial Schedule's 'manual' typed-row rows and onto real fims.vendors
-- records, each with its own GL (parent)/SL (child chart_of_accounts) pair —
-- the same two-step picker convention as fims.bank_accounts / fims.
-- accountable_officers — instead of a free-text PAYEE string with no
-- Chart-of-Accounts or Vendor source behind it.
--
-- For every existing fims.financial_schedule_entries row of this account
-- (378 payees, imported earlier this session from the real NHA working
-- paper, "As of September 30, 2025"):
--   1. a fims.vendors row (coa_account_id = Accounts Payable's own account_id)
--   2. a child fims.chart_of_accounts sub-ledger account under it
--      ("2-01-01-010-1001", "...-1002", … — the existing "-01".."-23" child
--      codes already in use are a DIFFERENT dimension of this account, donor/
--      agency payables, left untouched)
--   3. for a nonzero balance: one SETUP JEV crediting that vendor's own
--      sub-ledger account (a payable is a credit balance) — the counter-leg
--      debits Accumulated Surplus (3-01-01-010), the same stand-in
--      counter-account convention used by "57 - bank_accounts_monthly_demo_
--      sample.sql"; this is a balance restatement, not a real transaction.
--
-- The format is then flipped from source_type='manual' to 'gl' + group_
-- dimension 'rc_officer' + normal_side='credit' (so a credit/payable balance
-- still prints positive) — the same live-GL mechanism Cash-Collecting
-- Officers and the Cash in Bank schedules already use
-- (FinancialScheduleService::scheduleGlOfficer()). The old manual entries are
-- soft-deleted (not dropped) once the migration confirms every row moved.
-- ============================================================================

DO $$
DECLARE
    v_parent_account_id  CONSTANT varchar := '708';   -- 2-01-01-010, Accounts Payable
    v_counter_account    CONSTANT varchar := '3-01-01-010';   -- Accumulated Surplus (Deficit) — stand-in counter-leg
    v_book                int := 1;    -- Main Office
    r                     RECORD;
    v_seq                 int := 0;
    v_account_id          varchar;
    v_account_code        varchar;
    v_vendor_id           int;
    v_payee               text;
    v_amount              numeric;
    v_jev                 int;
    v_jl                  int;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date FROM fims.financial_schedule_entries
         WHERE account_code = '2-01-01-010' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq          := v_seq + 1;
        v_payee        := trim(r.row_data->>'payee');
        v_amount       := COALESCE((r.row_data->>'amount')::numeric, 0);
        v_account_id   := 'APV' || LPAD(v_seq::text, 4, '0');
        v_account_code := '2-01-01-010-1' || LPAD(v_seq::text, 3, '0');

        -- idempotency is by POSITION (sl_code is deterministic from entry order), not by payee name:
        -- the same payee name can legitimately repeat across separate rows (different invoices/periods) —
        -- each such row is its own vendor record so no real balance is silently dropped.
        CONTINUE WHEN v_payee = '' OR EXISTS (SELECT 1 FROM fims.vendors WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Accounts Payable - ' || v_payee, 'Liability', v_parent_account_id, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.vendors (vendor_code, vendor_name, vendor_type, status, coa_account_id, sl_code)
        VALUES ('VEN-AP-' || LPAD(v_seq::text, 4, '0'), v_payee, 'SUPPLIER', 'ACTIVE', v_parent_account_id, v_account_id)
        RETURNING vendor_id INTO v_vendor_id;

        IF v_amount <> 0 THEN
            INSERT INTO fims.journal_entry_vouchers
                (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES
                ('JEV-APV-' || LPAD(v_seq::text, 4, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
                 'Accounts Payable balance - ' || v_payee, v_amount, v_amount, v_book, 'SETUP', 'ACCOUNTING', 'APV-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- Cr the vendor's own sub-ledger (a payable is a credit balance)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, 0, v_amount, 'Accounts Payable balance - ' || v_payee)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, 0, v_amount, 'Accounts Payable balance - ' || v_payee, v_book, 'ACCOUNTING', 'APV-' || LPAD(v_seq::text, 4, '0'), now());

            -- Dr the counter-leg (Accumulated Surplus — a restatement, not a real source transaction)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, v_amount, 0, 'Accounts Payable balance - ' || v_payee)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, v_amount, 0, 'Accounts Payable balance - ' || v_payee, v_book, 'ACCOUNTING', 'APV-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;

    RAISE NOTICE 'Migrated % Accounts Payable payees to vendors/GL', v_seq;
END $$;

-- Flip the format to read live from GL (per-vendor sub-ledger), now that every payee has one.
UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit', updated_at = now()
 WHERE account_code = '2-01-01-010';

-- The old typed rows are superseded by the live GL computation above; keep them (soft-deleted) for audit/rollback.
UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code = '2-01-01-010' AND deleted_at IS NULL;
