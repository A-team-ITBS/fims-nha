-- Supplies & Materials (app/pages/supplies-and-materials-page.php, app/services/SuppliesService.php, app/routes/supplies.php).
--
--   supplies_template   the MASTER DATA: every supply item that can be stocked. item_code and item_description are typed when the item is added; the
--                       category is the GL / SL account (fims.chart_of_accounts.account_code) the item is kept under — one of the supplies categories
--                       (1-04-04 Inventory Held for Consumption: Office Supplies, Electrical Supplies, Janitorial Supplies, Medical, Dental and
--                       Laboratory Supplies, Construction Materials). An item cannot be added twice: its code and its description (the name) are unique,
--                       ignoring case and surrounding spaces.
--   supplies_inventory  the stock-in ENTRIES, one row per input (inventory_id is the auto-increment): item_code points at the template (so the details come from
--                       it) and total_amount is the amount of that entry. An item can have many entries; the page shows ONE row per item (from the template) with
--                       the entries added up (SUM(total_amount)). An item with no entry has nothing in stock (read as 0).
CREATE TABLE IF NOT EXISTS fims.supplies_template (
    item_code        VARCHAR(50)  PRIMARY KEY,
    item_description VARCHAR(255) NOT NULL,
    category         VARCHAR(30)  NOT NULL,                  -- the GL / SL account code, e.g. 1-04-04-010-01 Office Supplies
    unit_cost        NUMERIC(18,10),                          -- the cost per unit (unrounded, up to 10 decimals; the page shows 4); editable in the Add Supplies window; changing it re-values the item's entries (the quantity is never saved)
    created_by       INTEGER,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by       INTEGER,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_supplies_template_category   FOREIGN KEY (category)   REFERENCES fims.chart_of_accounts(account_code),
    CONSTRAINT fk_supplies_template_created_by FOREIGN KEY (created_by) REFERENCES uac.users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_supplies_template_updated_by FOREIGN KEY (updated_by) REFERENCES uac.users(user_id) ON DELETE SET NULL
);

ALTER TABLE fims.supplies_template ADD COLUMN IF NOT EXISTS unit_cost NUMERIC(18,10);   -- for a database created before the cost existed
ALTER TABLE fims.supplies_template ALTER COLUMN unit_cost TYPE NUMERIC(18,10);          -- ... or when it was created with 2 decimals

CREATE UNIQUE INDEX IF NOT EXISTS uq_supplies_template_code ON fims.supplies_template (LOWER(BTRIM(item_code)));
CREATE UNIQUE INDEX IF NOT EXISTS uq_supplies_template_description ON fims.supplies_template (LOWER(BTRIM(item_description)));
CREATE INDEX IF NOT EXISTS idx_supplies_template_category ON fims.supplies_template (category);

CREATE TABLE IF NOT EXISTS fims.supplies_inventory (
    inventory_id SERIAL PRIMARY KEY,                     -- the increment: one per stock-in entry
    item_code    VARCHAR(50) NOT NULL,
    total_amount NUMERIC(18,2) NOT NULL DEFAULT 0,
    created_by   INTEGER,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_by   INTEGER,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_supplies_inventory_item       FOREIGN KEY (item_code)  REFERENCES fims.supplies_template(item_code) ON UPDATE CASCADE,
    CONSTRAINT fk_supplies_inventory_created_by FOREIGN KEY (created_by) REFERENCES uac.users(user_id) ON DELETE SET NULL,
    CONSTRAINT fk_supplies_inventory_updated_by FOREIGN KEY (updated_by) REFERENCES uac.users(user_id) ON DELETE SET NULL,
    CONSTRAINT chk_supplies_inventory_amount CHECK (total_amount >= 0)
);

-- the quantity of the entry: saved so that total_amount = quantity x the item's unrounded unit_cost, and re-computed when the cost is updated. The page never
-- shows it (it is typed in Add Supplies only to work out the amount). NULL on an entry saved before it existed: it is filled (amount / old cost) on the first cost update.
ALTER TABLE fims.supplies_inventory ADD COLUMN IF NOT EXISTS quantity BIGINT;                          -- a whole number
ALTER TABLE fims.supplies_inventory ALTER COLUMN quantity TYPE BIGINT USING ROUND(quantity);   -- ... or when it was created with decimals

CREATE INDEX IF NOT EXISTS idx_supplies_inventory_item ON fims.supplies_inventory (item_code);

-- ISSUANCES: an entry stays in the Issuances tab until the month's JEV (Accounting Entries) is created; the JEV stamps its jev_id on the month's entries and only then
-- do they show in the category lists (Office / Medical / Construction). jev_id NULL = still an issuance (not yet taken to the books).
ALTER TABLE fims.supplies_inventory ADD COLUMN IF NOT EXISTS jev_id INTEGER REFERENCES fims.journal_entry_vouchers(jev_id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS idx_supplies_inventory_jev ON fims.supplies_inventory (jev_id);

-- Entries saved before this existed: the ones that were already there when a month's supplies JEV (doc_ref_no 'SUP-JEV|YYYY-MM') was created belong to it.
-- (Safe to re-run: only an entry with no JEV yet that is older than its month's JEV is linked; a later entry stays an issuance.)
UPDATE fims.supplies_inventory i SET jev_id = j.jev_id
  FROM fims.journal_entry_vouchers j
 WHERE i.jev_id IS NULL AND j.doc_ref_no = 'SUP-JEV|' || to_char(i.created_at, 'YYYY-MM') AND i.created_at <= j.created_at;

-- RESPONSIBILITY CENTER the supplies are issued to (chosen in Add Supplies, after the item). NULL on an entry saved before it existed.
ALTER TABLE fims.supplies_inventory ADD COLUMN IF NOT EXISTS rc_id VARCHAR(10) REFERENCES fims.responsibility_code(rc_id) ON DELETE SET NULL;
CREATE INDEX IF NOT EXISTS idx_supplies_inventory_rc ON fims.supplies_inventory (rc_id);

-- RIS NO. (Requisition and Issue Slip number) of the entry, typed in Add Supplies; shown on the Issuances list. Optional.
ALTER TABLE fims.supplies_inventory ADD COLUMN IF NOT EXISTS ris_no VARCHAR(50);
