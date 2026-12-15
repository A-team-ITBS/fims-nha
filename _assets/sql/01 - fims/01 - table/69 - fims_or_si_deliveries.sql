-- OR/SI booklet deliveries — a delivery of booklets from an OR/SI series (fims.or_si_series, Treasury
-- Series Management) to an accountable officer (fims.accountable_officers).
--
-- Written by the LIBIS integration API (LIBIS/api/v1/invoice-inventory/deliver, LIBIS/app/services/
-- LibisInvoiceInventoryService.php) — LIBIS's Treasury module records the delivery, FIMS keeps it. The
-- earlier system kept this in treasury.nha_invoice_deliveries; this is the same record on the current
-- series table. There is no FIMS screen for it yet; it is read back through
-- GET /LIBIS/api/v1/invoice-inventory/list (stock per accountable officer).
--
-- delivery_type RETURN = booklets handed BACK by the officer (they reduce the officer's stock); the other
-- types add to it. A cancelled delivery (status CANCELLED) counts for nothing.
CREATE TABLE IF NOT EXISTS fims.or_si_deliveries (
    delivery_id         SERIAL PRIMARY KEY,
    delivery_no         VARCHAR(40) NOT NULL,          -- DEL-YYYYMMDD-NNNN, from delivery_id
    delivery_date       DATE NOT NULL,
    series_id           INTEGER NOT NULL,
    officer_id          INTEGER NOT NULL,              -- fims.accountable_officers.accountable_officer_id
    booklets_delivered  INTEGER NOT NULL,
    series_from         BIGINT,                        -- first serial of this batch (optional)
    series_to           BIGINT,                        -- last serial of this batch (optional)
    delivery_type       VARCHAR(20) NOT NULL DEFAULT 'INITIAL',
    raf_reference       VARCHAR(100),                  -- Report of Accountable Forms reference
    remarks             TEXT,
    status              VARCHAR(20) NOT NULL DEFAULT 'DELIVERED',
    created_by          INTEGER,                       -- uac.users.user_id of the account that recorded it (the LIBIS account)
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_or_si_deliveries_no UNIQUE (delivery_no),
    CONSTRAINT chk_or_si_deliveries_booklets CHECK (booklets_delivered > 0),
    CONSTRAINT chk_or_si_deliveries_type CHECK (delivery_type IN ('INITIAL', 'REPLENISHMENT', 'TRANSFER', 'RETURN')),
    CONSTRAINT chk_or_si_deliveries_status CHECK (status IN ('DELIVERED', 'CANCELLED')),
    CONSTRAINT chk_or_si_deliveries_range CHECK (series_from IS NULL OR series_to IS NULL OR series_to >= series_from),
    CONSTRAINT fk_or_si_deliveries_series FOREIGN KEY (series_id) REFERENCES fims.or_si_series(series_id),
    CONSTRAINT fk_or_si_deliveries_officer FOREIGN KEY (officer_id) REFERENCES fims.accountable_officers(accountable_officer_id),
    CONSTRAINT fk_or_si_deliveries_created_by FOREIGN KEY (created_by) REFERENCES uac.users(user_id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_or_si_deliveries_series ON fims.or_si_deliveries (series_id);
CREATE INDEX IF NOT EXISTS idx_or_si_deliveries_officer ON fims.or_si_deliveries (officer_id);
