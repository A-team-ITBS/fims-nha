-- Fund tracking records (SARO / NCA / TRUST / OR ...), one row per document.
-- parent_id links a record to the record it was released/derived from
-- (self-reference); multiple_node_id groups rows that were saved together.
--   tracking_type_id   -> fims.fund_tracking_type.fund_tracking_type_id
--   status_id          -> fims.settings_status.id
-- No FOREIGN KEY constraints are declared here (none were specified); add them
-- in a later "alter_table" file if wanted.
-- unreleased (dropped by "03 - alter_table/41") is back, from "03 - alter_table/47" in an existing database.
-- reference_id (was saro_id, before that reference_number — "03 - alter_table/45" then "89"), description (was name) and sub_program (dropped by 41, brought back,
-- "45") come from those files in an existing database; a new database gets them here.
-- project_code (the SARO's Project; soft reference to fims.project) comes from "03 - alter_table/85" in an existing database.
-- fund_source, funding_authority_type, document_reference_no, agreement_date, subject_to_liquidation and liquidation_deadline (Part 1 of a Trust Fund / NDRRMC
-- record: the funding agreement) come from "03 - alter_table/91" in an existing database; a new database gets them here.
-- external_fund_name (the name of an "Other External Funds" source) comes from "03 - alter_table/92" in an existing database; a new database gets it here.
-- nature_of_fund_id (-> fims.nature_of_fund, optional) was dropped by "03 - alter_table/94" and is back from "03 - alter_table/109" in an existing database; a new database gets it here
-- (a fresh install runs 94 and then 109, which brings it back). is_supplemental ("03 - alter_table/93") is what marks a Supplemental fund; the nature is only a label.
-- reference_no (the "Reference No." typed on the Funding Registry SARO form) comes from "03 - alter_table/107" in an existing database; a new database gets it here
-- ("97" added a column of that name and "99" dropped it again — a fresh install runs 97, 99, then 107, which brings it back).
-- Soft-deleted via deleted_at.
CREATE TABLE IF NOT EXISTS fims.fund_tracking (
    id SERIAL PRIMARY KEY,
    fiscal_year INT4,
    tracking_type_id INT4,
    reference_id VARCHAR(225),        -- the SARO ID / NCA No. / Trust Fund No. / OR No. / NDRRMC ID of the record (was saro_id, was reference_number)
    reference_no VARCHAR(225),        -- a SARO's "Reference No." TYPED on the Funding Registry form: free text, optional, not unique, never generated ("03 - alter_table/107")
    nature_of_fund_id INT4,           -- fims.nature_of_fund (soft reference): Insertions / Equity / GAAAO / Unprogrammed / SUPPLEMENTAL — optional, set on a SARO
    is_supplemental BOOLEAN NOT NULL DEFAULT FALSE,   -- TRUE = a Supplemental fund (listed on the Supplemental Fund Tracking page, left out of the other registries)
    description TEXT,                  -- was name (VARCHAR 225); long text since "03 - alter_table/46"
    sub_program VARCHAR(225),
    project_code VARCHAR(64),         -- the SARO's Project (fims.project.project_code, soft reference); sub_program holds its sub-program code
    date DATE DEFAULT CURRENT_DATE,   -- entered on the SARO / NCA / Supplemental form; a record saved without one (Trust Fund / OR) gets the day it is created
    amount NUMERIC(18,2),
    unreleased NUMERIC(18,2),
    bank_account_no VARCHAR(225),
    agency_name VARCHAR(225),
    fund_source VARCHAR(30),            -- Trust Fund / NDRRMC: TF_NGA | TF_LGU | NDRRMC | OTHER_EXTERNAL
    external_fund_name VARCHAR(200),    -- the external fund's name; only while fund_source = OTHER_EXTERNAL
    funding_authority_type VARCHAR(30), -- MOA | FUND_TRANSFER_AGREEMENT | GRANT_AGREEMENT | OTHERS
    document_reference_no VARCHAR(225), -- the agreement's document reference no. (typed)
    agreement_date DATE,                -- Date of Agreement
    subject_to_liquidation BOOLEAN NOT NULL DEFAULT FALSE,
    liquidation_deadline DATE,          -- only while subject_to_liquidation
    remarks TEXT,
    purpose TEXT,
    multiple_node_id UUID,
    status_id INT4,
    parent_id INT4,
    user_id INT4,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    deleted_at TIMESTAMP
);

-- fund_tracking indexes
CREATE INDEX IF NOT EXISTS idx_fund_tracking_fiscal_year ON fims.fund_tracking (fiscal_year);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_tracking_type_id ON fims.fund_tracking (tracking_type_id);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_nature_of_fund_id ON fims.fund_tracking (nature_of_fund_id);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_is_supplemental ON fims.fund_tracking (is_supplemental) WHERE is_supplemental;
CREATE INDEX IF NOT EXISTS idx_fund_tracking_parent_id ON fims.fund_tracking (parent_id);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_multiple_node_id ON fims.fund_tracking (multiple_node_id);
CREATE INDEX IF NOT EXISTS idx_fund_tracking_deleted_at ON fims.fund_tracking (deleted_at);
