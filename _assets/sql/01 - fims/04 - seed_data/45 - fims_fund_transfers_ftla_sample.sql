-- ============================================================================
-- Fund Transfers (FTLA) — sample data so Treasury Reports' RADAI (Report of
-- Advice to Debit Account) and DRFTLA (Disbursement Record thru FTLA)
-- templates have something to show (TreasuryReportsService::
-- reportFtlaAdvice() reads fims.fund_transfers directly; there were zero rows
-- at all before this, so both reports came back empty regardless of date
-- filter). CkDR reads fims.check_register instead (see "44 - fims_
-- disbursement_vouchers_checks_sample.sql") and needs no FTLA data, but its
-- entries are all dated Jul-Nov 2026 — the Reports page defaults to "Daily"
-- (today), so CkDR looks empty too until the Period filter is changed to
-- Monthly/Custom to cover those dates, or a bank/series matching them is
-- picked. A few of the rows below are dated today so the default Daily view
-- isn't empty either.
--
-- Statuses used (VALIDATED/TRANSMITTED/APPROVED/COMPLETED) are exactly
-- FtlaService::FTLA_RELEASED_STATUSES(_DRFTLA) — RADAI excludes COMPLETED,
-- DRFTLA includes it (see TreasuryReportsService's own consts of the same
-- shape).
-- ============================================================================

INSERT INTO fims.fund_transfers
    (ftla_number, transfer_type, transfer_date, from_bank_account_id, to_bank_account_id,
     transfer_amount, purpose, status, prepared_by, reviewed_by, approved_by, created_by,
     approved_date, transmitted_at, validated_date, completed_at)
SELECT
    v.ftla_number, v.transfer_type, v.transfer_date::date, fb.bank_account_id, tb.bank_account_id,
    v.amount, v.purpose, v.status, 2, 3, 4, 2,
    CASE WHEN v.status IN ('APPROVED','TRANSMITTED','VALIDATED','COMPLETED') THEN v.transfer_date::timestamptz END,
    CASE WHEN v.status IN ('TRANSMITTED','VALIDATED','COMPLETED') THEN v.transfer_date::timestamptz + interval '1 day' END,
    CASE WHEN v.status IN ('VALIDATED','COMPLETED') THEN v.transfer_date::timestamptz + interval '2 days' END,
    CASE WHEN v.status = 'COMPLETED' THEN v.transfer_date::timestamptz + interval '3 days' END
FROM (VALUES
    -- ftla_number,        transfer_type,              transfer_date, to_account_number, amount,     purpose,                                                      status
    ('FTLA-2026-12-0001', 'REGIONAL_FUND_TRANSFER',    '2026-12-04',  '1461-7788-90',    1250000.00, 'Regional fund transfer — November 2026 operating requirements, Region 3', 'VALIDATED'),
    ('FTLA-2026-12-0002', 'REGIONAL_FUND_TRANSFER',    '2026-12-04',  '1461-5566-10',     980000.00, 'Regional fund transfer — November 2026 operating requirements, Region 4', 'TRANSMITTED'),
    ('FTLA-2026-12-0003', 'REGIONAL_FUND_TRANSFER',    '2026-12-04',  '1461-2211-33',     650000.00, 'Regional fund transfer — November 2026 operating requirements, Region 1', 'APPROVED'),
    ('FTLA-2026-11-0001', 'REGIONAL_FUND_TRANSFER',    '2026-11-20',  '1461-9900-21',    1100000.00, 'Regional fund transfer — November 2026 operating requirements, Region 6', 'COMPLETED'),
    ('FTLA-2026-11-0002', 'REGIONAL_FUND_TRANSFER',    '2026-11-15',  '1461-4455-67',     875000.00, 'Regional fund transfer — November 2026 operating requirements, Region 2', 'VALIDATED'),
    ('FTLA-2026-11-0003', 'CROSS_ACCESS',              '2026-11-10',  '1461-6677-88',     500000.00, 'Cross access — temporary cash support, Region 5',                       'TRANSMITTED'),
    ('FTLA-2026-10-0001', 'REGIONAL_FUND_TRANSFER',    '2026-10-25',  '1461-8899-00',     720000.00, 'Regional fund transfer — October 2026 operating requirements, Region 7',  'COMPLETED'),
    ('FTLA-2026-10-0002', 'REGIONAL_FUND_TRANSFER',    '2026-10-10',  '1461-1122-99',     430000.00, 'Regional fund transfer — October 2026 operating requirements, Region 11', 'VALIDATED')
) AS v(ftla_number, transfer_type, transfer_date, to_account_number, amount, purpose, status)
JOIN fims.bank_accounts fb ON fb.account_number = '1461-1234-56'
JOIN fims.bank_accounts tb ON tb.account_number = v.to_account_number
WHERE NOT EXISTS (SELECT 1 FROM fims.fund_transfers ft WHERE ft.ftla_number = v.ftla_number);
