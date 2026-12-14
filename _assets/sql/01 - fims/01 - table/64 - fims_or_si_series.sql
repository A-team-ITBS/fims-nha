-- OR/SI (Official Receipt / Sales Invoice) Series Management — the BIR-authorized numbering
-- range (Authority to Print) for a book of receipts/invoices. Ported from TREASURY's Invoice
-- Inventory module ("Series Management" tab, _assets/TREASURY/app/pages/invoiceinventory.php)
-- onto app/pages/or-si-registry-page.php — Series Management only (that reference page's other
-- tabs — Authority Wide, Per Officer, Low Stock Alerts, Delivery Log — are a separate, broader
-- RAF/officer-accountability feature not ported here).
--
-- Not linked by FK to fims.official_receipts.or_no (plain varchar there, no series concept yet)
-- — this table only tracks the authorized ranges themselves, same scope as what was ported.
CREATE TABLE IF NOT EXISTS fims.or_si_series (
    series_id           SERIAL PRIMARY KEY,
    series_code         VARCHAR(50) NOT NULL,
    invoice_type        VARCHAR(50) NOT NULL,  -- free text, e.g. "Official Receipt", "Sales Invoice" (datalist-suggested, not an enum — mirrors TREASURY)
    year_issued         SMALLINT NOT NULL,
    series_from         BIGINT NOT NULL,
    series_to           BIGINT NOT NULL,
    low_stock_threshold INTEGER NOT NULL DEFAULT 1200,
    status              VARCHAR(20) NOT NULL DEFAULT 'ACTIVE',
    created_by          INTEGER,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by          INTEGER,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_or_si_series_code UNIQUE (series_code),
    CONSTRAINT chk_or_si_series_status CHECK (status IN ('ACTIVE', 'DEPLETED', 'CANCELLED')),
    CONSTRAINT chk_or_si_series_range CHECK (series_to >= series_from),
    CONSTRAINT fk_or_si_series_created_by FOREIGN KEY (created_by) REFERENCES uac.users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_or_si_series_updated_by FOREIGN KEY (updated_by) REFERENCES uac.users(user_id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_or_si_series_status ON fims.or_si_series (status);
CREATE INDEX IF NOT EXISTS idx_or_si_series_invoice_type ON fims.or_si_series (invoice_type);
CREATE INDEX IF NOT EXISTS idx_or_si_series_year ON fims.or_si_series (year_issued);
