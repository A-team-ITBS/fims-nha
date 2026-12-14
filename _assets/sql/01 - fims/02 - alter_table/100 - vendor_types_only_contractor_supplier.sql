-- Only SUPPLIER and CONTRACTOR stay active; the other vendor types are
-- deactivated (not deleted), so they disappear from the dropdown and can't be
-- assigned, while existing vendors keep a valid FK.
UPDATE fims.vendor_types
   SET is_active = FALSE, updated_at = CURRENT_TIMESTAMP
 WHERE vendor_type NOT IN ('SUPPLIER', 'CONTRACTOR') AND is_active;
