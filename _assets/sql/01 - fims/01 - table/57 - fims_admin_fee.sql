-- ============================================================================
-- Administration Fee — app/pages/admin-fee-page.php (the billings) and app/pages/admin-fee-rates-page.php (the rates),
-- API app/routes/admin_fee.php → AdminFeeService. Accounting SRS v4 §2.1.2.7 / §2.1.2.8.
--
-- One table of rates and one row per billing:
--   fims.admin_fee_rates     the fee rate: a percent and a status. Only ONE rate is Active at a time (saving one as Active makes the
--                            others Inactive). Default 3% (MC 2016-050).
--   fims.admin_fee_billings  one row per released project-billing DV picked by Accounting. The fee is computed when the row is added
--                            (gross x the Active rate) and kept on the row.
--
-- Row status (status_id → fims.settings_status, status_for = 'admin_fee_billings', looked up by status_code):
--   DRAFT ──(Accounting: Submit all)──► FOR_FMD ──(FMD: approve / disapprove each row, then Submit all)──► APPROVED | DISAPPROVED
--   APPROVED rows get the Admin Fee DV (disbursement_voucher_id); a DISAPPROVED row can be removed.
-- While a row is FOR_FMD, FMD's pending choice is fmd_decision (APPROVED / DISAPPROVED); "Submit all" turns it into the status.
-- user_id: the Accounting user who added the row (Select Billing DVs).
-- ============================================================================

-- The row statuses — same convention as the FTLA (02 - sample_data/12): a stable status_code, an editable display name and color.
INSERT INTO fims.settings_status (status_for, status_code, name, color)
SELECT 'admin_fee_billings', v.code, v.name, v.color
FROM (VALUES ('DRAFT', 'Draft', '#6B7280'),
             ('FOR_FMD', 'For FMD Approval', '#D97706'),
             ('APPROVED', 'Approved', '#16A34A'),
             ('DISAPPROVED', 'Disapproved', '#DC2626')) AS v (code, name, color)
WHERE NOT EXISTS (SELECT 1 FROM fims.settings_status s WHERE s.status_for = 'admin_fee_billings' AND s.status_code = v.code);

CREATE TABLE IF NOT EXISTS fims.admin_fee_rates (
    rate_id     SERIAL PRIMARY KEY,
    rate        NUMERIC(7,4) NOT NULL CHECK (rate > 0 AND rate <= 100),   -- percent: 3.0000 = 3%
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,                       -- one Active rate at a time
    created_by  INTEGER,
    created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
    updated_by  INTEGER,
    updated_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
);
-- at most one Active rate
CREATE UNIQUE INDEX IF NOT EXISTS uq_admin_fee_rates_one_active ON fims.admin_fee_rates (is_active) WHERE is_active;

CREATE TABLE IF NOT EXISTS fims.admin_fee_billings (
    admin_fee_id             SERIAL PRIMARY KEY,
    dv_id                    INTEGER       NOT NULL UNIQUE REFERENCES fims.disbursement_vouchers (dv_id),  -- the billing DV (released)
    program_code             VARCHAR(50),
    sub_program_code         VARCHAR(50),
    project_code             VARCHAR(100),
    rc_id                    VARCHAR(50),                           -- the RFA's requesting office
    released_at              TIMESTAMP,
    gross_amount             NUMERIC(18,2) NOT NULL,
    rate_id                  INTEGER REFERENCES fims.admin_fee_rates (rate_id),
    rate                     NUMERIC(7,4)  NOT NULL,
    fee_amount               NUMERIC(18,2) NOT NULL,
    trust_fee                NUMERIC(18,2) NOT NULL DEFAULT 0,      -- the part of the fee on Trust Fund lines
    subsidy_fee              NUMERIC(18,2) NOT NULL DEFAULT 0,      -- the part on NG Support (subsidy) lines
    status_id                INTEGER       NOT NULL REFERENCES fims.settings_status (id),   -- status_for = 'admin_fee_billings'
    fmd_decision             VARCHAR(20)   CHECK (fmd_decision IN ('APPROVED', 'DISAPPROVED')),
    fmd_remarks              TEXT,
    fmd_decided_by           INTEGER,
    fmd_decided_at           TIMESTAMP,
    submitted_by             INTEGER,
    submitted_at             TIMESTAMP,
    returned_by              INTEGER,
    returned_at              TIMESTAMP,
    disbursement_voucher_id  INTEGER REFERENCES fims.disbursement_vouchers (dv_id) ON DELETE SET NULL,   -- the Admin Fee DV
    user_id                  INTEGER,                               -- the Accounting user who added the row
    created_at               TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    updated_at               TIMESTAMP     DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_admin_fee_billings_status ON fims.admin_fee_billings (status_id);
CREATE INDEX IF NOT EXISTS idx_admin_fee_billings_user ON fims.admin_fee_billings (user_id);
CREATE INDEX IF NOT EXISTS idx_admin_fee_billings_fee_dv ON fims.admin_fee_billings (disbursement_voucher_id);

-- The Admin Fee DV: one DV per APPROVED billing, on the billing DV's RFA (the fee does not use the RFA's balance, and the RFA's
-- budget_allocation.dv_id stays on the billing DV — see DisbursementVoucherService / AdminFeeService).
--   disbursement_vouchers.admin_fee_id         the billing the DV collects the fee of; kept on a cancelled DV (history), so no unique index
--   admin_fee_billings.disbursement_voucher_id the billing's live Admin Fee DV; cleared when that DV is cancelled / deleted
ALTER TABLE fims.disbursement_vouchers ADD COLUMN IF NOT EXISTS admin_fee_id INTEGER
    REFERENCES fims.admin_fee_billings (admin_fee_id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS idx_disbursement_vouchers_admin_fee ON fims.disbursement_vouchers (admin_fee_id);
COMMENT ON COLUMN fims.disbursement_vouchers.admin_fee_id IS 'Admin Fee DV: the approved billing (fims.admin_fee_billings) this DV collects the fee of, on the billing DV''s RFA';

COMMENT ON TABLE fims.admin_fee_rates IS 'Administration fee rates (percent); the one Active rate is applied to each billing';
COMMENT ON TABLE fims.admin_fee_billings IS 'One row per released project-billing DV picked for the administration fee: DRAFT → FOR_FMD → APPROVED / DISAPPROVED';

-- Default rate: 3% (MC 2016-050)
INSERT INTO fims.admin_fee_rates (rate)
SELECT 3.0000
WHERE NOT EXISTS (SELECT 1 FROM fims.admin_fee_rates);
