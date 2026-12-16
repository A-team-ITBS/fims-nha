-- ============================================================================
-- fims.closing_schedule — the "announce before you close" grace window.
-- ----------------------------------------------------------------------------
-- Before actually closing a fiscal year, Accounting announces an intent to close
-- with a target cut-off date (ClosingBalanceService::announceClosing). That
-- schedules the close and notifies the Accounting team to post or approve any
-- still-pending Journal Entry Vouchers before the date. The close itself stays a
-- manual step (Close Fiscal Year) — this table only records the announced
-- deadline so the page can show it and the notification can reference it.
--
--   status: SCHEDULED  announced, deadline not yet acted on
--           CLOSED     the fiscal year/book was actually closed (set by closeFiscalYear)
--           CANCELLED  superseded by a new announcement, or called off
--
-- At most one SCHEDULED row per (fiscal_yr, book_id) — a fresh announcement
-- supersedes the previous one (the old row is flipped to CANCELLED first).
-- ============================================================================
CREATE TABLE IF NOT EXISTS fims.closing_schedule (
    id            SERIAL PRIMARY KEY,
    fiscal_yr     SMALLINT    NOT NULL,
    book_id       INTEGER     NOT NULL REFERENCES fims.books(book_id),
    target_date   TIMESTAMPTZ NOT NULL,
    status        VARCHAR(12) NOT NULL DEFAULT 'SCHEDULED',
    announced_by  INTEGER,
    announced_at  TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at     TIMESTAMPTZ,
    CONSTRAINT chk_closing_schedule_status CHECK (status IN ('SCHEDULED', 'CLOSED', 'CANCELLED'))
);

COMMENT ON TABLE fims.closing_schedule IS 'Announced intent to close a fiscal year/book, with a target cut-off date giving Accounting a grace window to post/approve pending JEVs. The close stays a manual step; this only records the deadline.';

-- One active (SCHEDULED) announcement per fiscal year + book.
CREATE UNIQUE INDEX IF NOT EXISTS uq_closing_schedule_active
    ON fims.closing_schedule (fiscal_yr, book_id) WHERE status = 'SCHEDULED';

CREATE INDEX IF NOT EXISTS idx_closing_schedule_fy_book ON fims.closing_schedule (fiscal_yr, book_id);
