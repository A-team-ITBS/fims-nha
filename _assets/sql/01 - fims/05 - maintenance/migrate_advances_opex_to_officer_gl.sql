-- ============================================================================
-- One-off maintenance script: migrates Advances for Operating Expenses
-- (1-99-01-010) off the Financial Schedule's 'manual' typed-row rows and onto
-- real fims.accountable_officers records, each with its own GL (parent)/SL
-- (child chart_of_accounts) pair — same convention as "migrate_accounts_
-- payable_to_vendor_gl.sql".
--
-- Each row carries BOTH an officer AND a bank_account field; the officer is
-- the accountable party (who owes the advance back), so each row's
-- sub-ledger is keyed to the officer. The bank_account/particulars/funding/
-- date detail is folded into the JEV description for GL-level audit trail,
-- but is NOT preserved on the live schedule view itself — scheduleGlOfficer()
-- only carries a name + amount per row, so that extra per-row detail only
-- survives in the (soft-deleted) original manual entries and in the JEV/GL
-- description text. The 3 fiscal-year sections (2025/2024/2023 COE/MOOE)
-- are similarly not preserved as a grouping dimension — GL is a point-in-time
-- balance, not a per-FY report; all rows are migrated into ONE flat set of
-- officer sub-ledgers, dated at their own historical "date" field.
--
-- The schedule's existing group_label (a sector/region name, e.g. "NCR NORTH
-- SECTOR", "REGION 3") IS preserved — mapped to a real fims.responsibility_
-- code rc_id so the live schedule still groups by sector, same as every
-- other rc_officer schedule.
--
-- Sign: an advance is an ASSET (a receivable from the officer) — debit the
-- officer's own sub-ledger for a positive amount; a negative source amount
-- (a few rows are stored negative — a reduction/refund) debits the counter
-- leg instead, crediting the officer's sub-ledger, so the net GL effect
-- matches the original signed figure exactly. Counter-leg is Accumulated
-- Surplus (3-01-01-010), the same stand-in counter-account used throughout
-- this session's migrations — a balance restatement, not a real transaction.
-- ============================================================================

DO $$
DECLARE
    v_parent_account_id CONSTANT varchar := '669';   -- 1-99-01-010, Advances for Operating Expenses
    v_counter_account   CONSTANT varchar := '3-01-01-010';   -- Accumulated Surplus (Deficit) — stand-in counter-leg
    v_book              int := 1;    -- Main Office
    r                    RECORD;
    v_seq                int := 0;
    v_account_id         varchar;
    v_account_code        varchar;
    v_officer_id          int;
    v_name                text;
    v_amount              numeric;
    v_rc_id               varchar;
    v_post_date           date;
    v_desc                text;
    v_jev                 int;
    v_jl                  int;
    v_debit               numeric;
    v_credit              numeric;
BEGIN
    FOR r IN
        SELECT entry_id, row_data, as_of_date, group_label FROM fims.financial_schedule_entries
         WHERE account_code = '1-99-01-010' AND deleted_at IS NULL ORDER BY entry_id
    LOOP
        v_seq          := v_seq + 1;
        v_name         := NULLIF(trim(r.row_data->>'officer'), '');
        v_name         := COALESCE(v_name, NULLIF(trim(r.row_data->>'bank_account'), ''), NULLIF(trim(r.row_data->>'particulars'), ''), 'Unspecified');
        v_amount       := COALESCE((r.row_data->>'amount')::numeric, 0);
        v_post_date    := COALESCE(NULLIF(r.row_data->>'date', '')::date, r.as_of_date);
        v_desc         := 'Advances for OPEX - ' || v_name
                           || COALESCE(' / ' || NULLIF(trim(r.row_data->>'bank_account'), ''), '')
                           || COALESCE(' / ' || NULLIF(trim(r.row_data->>'funding'), ''), '')
                           || COALESCE(' / ' || NULLIF(trim(r.row_data->>'particulars'), ''), '');
        v_account_id   := 'OPX' || LPAD(v_seq::text, 4, '0');
        v_account_code := '1-99-01-010-2' || LPAD(v_seq::text, 3, '0');

        v_rc_id := CASE upper(trim(r.group_label))
            WHEN 'NCR EAST SECTOR'  THEN 'NES'
            WHEN 'NCR NORTH SECTOR' THEN 'NNS'
            WHEN 'NCR SOUTH SECTOR' THEN 'NSS'
            WHEN 'NCR WEST SECTOR'  THEN 'NWS'
            WHEN 'REGION 1/CAR 1'   THEN 'R01'
            WHEN 'REGION 2/CAR 2'   THEN 'R02'
            WHEN 'REGION 3'  THEN 'R03' WHEN 'REGION 4'  THEN 'R04' WHEN 'REGION 5'  THEN 'R05'
            WHEN 'REGION 6'  THEN 'R06' WHEN 'REGION 7'  THEN 'R07' WHEN 'REGION 8'  THEN 'R08'
            WHEN 'REGION 9'  THEN 'R09' WHEN 'REGION 10' THEN 'R10' WHEN 'REGION 11' THEN 'R11'
            WHEN 'REGION 12' THEN 'R12' WHEN 'REGION 13' THEN 'R13'
            ELSE NULL
        END;

        -- idempotency is by POSITION (sl_code is deterministic from entry order), not by officer name:
        -- the same officer legitimately repeats across periods/sectors — each row is its own sub-ledger.
        CONTINUE WHEN EXISTS (SELECT 1 FROM fims.accountable_officers WHERE sl_code = v_account_id);

        INSERT INTO fims.chart_of_accounts (account_id, account_code, account_title, account_type, parent_account_id, posting_allowed, status)
        VALUES (v_account_id, v_account_code, 'Advances for Operating Expenses - ' || v_name, 'Asset', v_parent_account_id, true, 'Active')
        ON CONFLICT (account_id) DO NOTHING;

        INSERT INTO fims.accountable_officers (first_name, last_name, rc_id, coa_account_id, sl_code, officer_type, status)
        VALUES (v_name, ' ', v_rc_id, v_parent_account_id, v_account_id, 'OPEX_ADVANCE', 'ACTIVE')
        RETURNING accountable_officer_id INTO v_officer_id;

        IF v_amount <> 0 THEN
            v_debit  := GREATEST(v_amount, 0);
            v_credit := GREATEST(-v_amount, 0);

            INSERT INTO fims.journal_entry_vouchers
                (jev_no, jev_date, dv_id, fiscal_yr, particulars, total_debit, total_credit, book_id, jev_type, source_module, doc_ref_no)
            VALUES
                ('JEV-OPX-' || LPAD(v_seq::text, 4, '0'), v_post_date, NULL, EXTRACT(YEAR FROM v_post_date)::smallint,
                 v_desc, GREATEST(v_debit, v_credit), GREATEST(v_debit, v_credit), v_book, 'SETUP', 'ACCOUNTING', 'OPX-' || LPAD(v_seq::text, 4, '0'))
            RETURNING jev_id INTO v_jev;

            -- Dr (or Cr, if the source amount was negative) the officer's own sub-ledger
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 1, v_account_code, v_debit, v_credit, v_desc)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, rc_id, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_account_code, v_rc_id, EXTRACT(YEAR FROM v_post_date)::smallint, v_post_date, v_debit, v_credit, v_desc, v_book, 'ACCOUNTING', 'OPX-' || LPAD(v_seq::text, 4, '0'), now());

            -- the offsetting leg (Accumulated Surplus — a restatement, not a real source transaction)
            INSERT INTO fims.journal_entry_voucher_lines (jev_id, line_number, account_code, debit, credit, description)
            VALUES (v_jev, 2, v_counter_account, v_credit, v_debit, v_desc)
            RETURNING jevl_id INTO v_jl;
            INSERT INTO fims.general_ledger (jev_id, jev_line_id, account_code, fiscal_yr, posting_date, debit, credit, description, book_id, source_module, doc_ref_no, posted_at)
            VALUES (v_jev, v_jl, v_counter_account, EXTRACT(YEAR FROM v_post_date)::smallint, v_post_date, v_credit, v_debit, v_desc, v_book, 'ACCOUNTING', 'OPX-' || LPAD(v_seq::text, 4, '0'), now());
        END IF;
    END LOOP;

    RAISE NOTICE 'Migrated % Advances for OPEX rows to accountable_officers/GL', v_seq;
END $$;

-- Flip the format to read live from GL (per-officer sub-ledger). Columns simplify to name+amount
-- (bank_account/date/particulars/funding/section detail is not representable by scheduleGlOfficer()).
UPDATE fims.financial_schedule_formats
   SET source_type = 'gl', group_dimension = 'rc_officer', normal_side = 'debit', has_sections = false,
       section_labels = '[]'::jsonb,
       columns = '[{"key":"name","label":"ACCOUNTABLE OFFICER","type":"text"},{"key":"amount","label":"AMOUNT","type":"money"}]'::jsonb,
       updated_at = now()
 WHERE account_code = '1-99-01-010';

-- The old typed rows are superseded by the live GL computation above; keep them (soft-deleted) for audit/rollback.
UPDATE fims.financial_schedule_entries SET deleted_at = now()
 WHERE account_code = '1-99-01-010' AND deleted_at IS NULL;
