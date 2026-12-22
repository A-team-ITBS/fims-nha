-- ============================================================================
-- One-off maintenance script: migrates Due to GSIS (2-02-01-020) and Due to
-- Pag-IBIG (2-02-01-030) off the Financial Schedule's 'manual' typed-row rows
-- onto live fims.general_ledger computation, same mechanism as "migrate_
-- accounts_payable_to_vendor_gl.sql" (FinancialScheduleService::
-- scheduleGlOfficer(), source_type='gl' + group_dimension='rc_officer').
--
-- Unlike Accounts Payable, no new vendor registry is needed: both parents
-- already have real per-loan-type sub-ledger chart_of_accounts children
-- (PYR001-PYR018, seeded earlier). BUT those existing children only cover
-- SOME of the loan/contribution types each schedule's typed rows list —
-- matched here by name, not by the typed "sl" sequence number (which turned
-- out to be an arbitrary position number in the source spreadsheet, not a
-- real account reference). Loan types with no existing child get one created
-- now (GSIS: 14 new, continuing the existing "-10".."-20" numbering from
-- "-21"; Pag-IBIG: all 5 typed rows already have an existing match, none
-- created). Two existing GSIS children (PYR010 Loan Backpremium, PYR011
-- Social Insurance Contribution) and one Pag-IBIG child (PYR017 Contribution
-- Backpremium) have no corresponding typed row and are left at zero.
--
-- Sign convention: both are liabilities (normal_side='credit'); a positive
-- "amount owed" in the typed data becomes a CREDIT to the sub-ledger (raw
-- debit-credit goes negative, then scheduleGlOfficer's credit flip negates
-- it back to positive for display) — debit = GREATEST(-amount,0), credit =
-- GREATEST(amount,0), so the one typed NEGATIVE row (GSIS "Emergency Loan/
-- ELA/Calamity Loan", an overpayment position) correctly posts as a debit
-- and still displays negative, matching what the old manual schedule showed.
-- Counter-leg: Accumulated Surplus (3-01-01-010), same restatement
-- convention as the other GL migrations this session.
-- ============================================================================

DO $$
DECLARE
    v_counter_account CONSTANT varchar := '3-01-01-010';
    v_book            int := 1;
    r                 RECORD;
    v_account_code    varchar;
    v_new_id          varchar;
    v_new_seq         int := 0;
    v_amount          numeric;
    v_jev             int;
    v_jl              int;
    v_jev_seq         int := 0;
BEGIN
    -- ========================================================================
    -- GSIS (2-02-01-020) — sl -> existing child account_code, or NULL = needs a new one
    -- ========================================================================
    FOR r IN
        SELECT e.entry_id, e.as_of_date, e.row_data,
               (e.row_data->>'sl') AS sl, (e.row_data->>'particulars') AS particulars,
               COALESCE((e.row_data->>'amount')::numeric, 0) AS amount,
               m.existing_code
          FROM fims.financial_schedule_entries e
          JOIN (VALUES
              ('01', NULL), ('02', NULL), ('03', NULL), ('04', '2-02-01-020-16'),
              ('05', NULL), ('06', '2-02-01-020-13'), ('07', '2-02-01-020-15'), ('08', '2-02-01-020-11'),
              ('09', '2-02-01-020-14'), ('10', '2-02-01-020-10'), ('11', '2-02-01-020-17'), ('12', NULL),
              ('13', '2-02-01-020-18'), ('14', '2-02-01-020-12'), ('15', NULL), ('16', NULL),
              ('18', NULL), ('19', NULL), ('20', NULL), ('21', NULL), ('22', NULL), ('23', NULL), ('24.0', NULL)
          ) AS m(sl, existing_code) ON m.sl = (e.row_data->>'sl')
         WHERE e.account_code = '2-02-01-020' AND e.deleted_at IS NULL
         ORDER BY e.sort_order
    LOOP
        v_amount := r.amount;
        v_account_code := r.existing_code;

        IF v_account_code IS NULL THEN
            CONTINUE WHEN EXISTS (SELECT 1 FROM fims.chart_of_accounts WHERE account_title = 'GSIS - ' || r.particulars AND parent_account_id = '756');
            v_new_seq := v_new_seq + 1;
            v_new_id := 'GSL' || LPAD(v_new_seq::text, 2, '0');
            v_account_code := '2-02-01-020-' || (20 + v_new_seq);
            INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
            VALUES (v_new_id, v_account_code, 'GSIS - ' || r.particulars, 'Liability', '756', true, 'Active')
            ON CONFLICT (account_id) DO NOTHING;
        END IF;

        CONTINUE WHEN v_amount = 0;
        v_jev_seq := v_jev_seq + 1;
        INSERT INTO fims.journal_entry_vouchers
            (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES
            ('JEV-GSIS-' || LPAD(v_jev_seq::text, 3, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
             'Due to GSIS balance - ' || r.particulars, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'GSIS-' || LPAD(v_jev_seq::text, 3, '0'))
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to GSIS balance - ' || r.particulars)
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to GSIS balance - ' || r.particulars, v_book, 'ACCOUNTING', 'GSIS-' || LPAD(v_jev_seq::text, 3, '0'), now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to GSIS balance - ' || r.particulars)
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to GSIS balance - ' || r.particulars, v_book, 'ACCOUNTING', 'GSIS-' || LPAD(v_jev_seq::text, 3, '0'), now());
    END LOOP;
    RAISE NOTICE 'GSIS: % new sub-ledger accounts, % JEVs posted', v_new_seq, v_jev_seq;

    -- ========================================================================
    -- Pag-IBIG (2-02-01-030) — all 5 typed rows map to an existing child
    -- ========================================================================
    v_jev_seq := 0;
    FOR r IN
        SELECT e.entry_id, e.as_of_date, e.row_data,
               (e.row_data->>'particulars') AS particulars,
               COALESCE((e.row_data->>'amount')::numeric, 0) AS amount,
               m.existing_code
          FROM fims.financial_schedule_entries e
          JOIN (VALUES
              ('01', '2-02-01-030-10'), ('02', '2-02-01-030-13'), ('03', '2-02-01-030-14'),
              ('04', '2-02-01-030-11'), ('05', '2-02-01-030-12')
          ) AS m(sl, existing_code) ON m.sl = (e.row_data->>'sl')
         WHERE e.account_code = '2-02-01-030' AND e.deleted_at IS NULL
         ORDER BY e.sort_order
    LOOP
        v_amount := r.amount;
        v_account_code := r.existing_code;
        CONTINUE WHEN v_amount = 0;
        v_jev_seq := v_jev_seq + 1;
        INSERT INTO fims.journal_entry_vouchers
            (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
        VALUES
            ('JEV-PAGIBIG-' || LPAD(v_jev_seq::text, 3, '0'), r.as_of_date, NULL, EXTRACT(YEAR FROM r.as_of_date)::smallint,
             'Due to Pag-IBIG balance - ' || r.particulars, ABS(v_amount), ABS(v_amount), v_book, 'SETUP', 'ACCOUNTING', 'PAGIBIG-' || LPAD(v_jev_seq::text, 3, '0'))
        RETURNING jev_id INTO v_jev;

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 1, v_account_code, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to Pag-IBIG balance - ' || r.particulars)
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_account_code, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(-v_amount, 0), GREATEST(v_amount, 0), 'Due to Pag-IBIG balance - ' || r.particulars, v_book, 'ACCOUNTING', 'PAGIBIG-' || LPAD(v_jev_seq::text, 3, '0'), now());

        INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
        VALUES (v_jev, 2, v_counter_account, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to Pag-IBIG balance - ' || r.particulars)
        RETURNING jevl_id INTO v_jl;
        INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
        VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM r.as_of_date)::smallint, r.as_of_date, GREATEST(v_amount, 0), GREATEST(-v_amount, 0), 'Due to Pag-IBIG balance - ' || r.particulars, v_book, 'ACCOUNTING', 'PAGIBIG-' || LPAD(v_jev_seq::text, 3, '0'), now());
    END LOOP;
    RAISE NOTICE 'Pag-IBIG: % JEVs posted', v_jev_seq;
END $$;

-- Flip both formats to live GL; columns drop the now-meaningless typed "sl" field (the sub-ledger's own
-- account_title carries that distinction instead) and rename to the single key scheduleGlOfficer() emits.
UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'credit', updated_at = now(),
       columns = '[{"key":"name","label":"PARTICULARS","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb
 WHERE account_code IN ('2-02-01-020', '2-02-01-030');

UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code IN ('2-02-01-020', '2-02-01-030') AND deleted_at IS NULL;
