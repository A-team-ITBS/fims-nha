-- OR/SI Issuance — tags a number range of a registered series (fims.or_si_series) to an Invoice
-- Custodian (an Accountable Officer) and a Region. Splitting a big authorized range into smaller
-- issued ranges happens here, not in the registry. LIBIS reads these rows to tag Accountable Officers.
CREATE TABLE IF NOT EXISTS fims.or_si_issuances (
    issuance_id          SERIAL PRIMARY KEY,
    series_id            INTEGER NOT NULL REFERENCES fims.or_si_series(series_id),
    issue_from           BIGINT NOT NULL,
    issue_to             BIGINT NOT NULL,
    custodian_officer_id INTEGER NOT NULL REFERENCES fims.accountable_officers(accountable_officer_id),
    rc_id                VARCHAR(10) NOT NULL REFERENCES fims.responsibility_code(rc_id),
    issued_date          DATE NOT NULL DEFAULT CURRENT_DATE,
    remarks              TEXT,
    status               VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_by           INTEGER,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cancelled_by         INTEGER,
    cancelled_at         TIMESTAMP,
    CONSTRAINT chk_or_si_issuance_range  CHECK (issue_to >= issue_from),
    CONSTRAINT chk_or_si_issuance_status CHECK (status IN ('ACTIVE', 'CANCELLED'))
);
CREATE INDEX IF NOT EXISTS idx_or_si_issuances_series    ON fims.or_si_issuances (series_id);
CREATE INDEX IF NOT EXISTS idx_or_si_issuances_custodian ON fims.or_si_issuances (custodian_officer_id);
CREATE INDEX IF NOT EXISTS idx_or_si_issuances_rc        ON fims.or_si_issuances (rc_id);
