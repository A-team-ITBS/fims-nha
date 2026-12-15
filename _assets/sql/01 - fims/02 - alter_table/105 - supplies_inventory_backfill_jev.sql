-- Supplies Issuances: link the entries that were saved before supplies_inventory.jev_id existed to the month's supplies JEV.
-- Kept here (not in 65 - fims_supplies.sql) because it needs journal_entry_vouchers.doc_ref_no, which 31 - jev_payment_entries_and_bank_account_code.sql adds AFTER the tables are created.
-- Entries saved before this existed: the ones that were already there when a month's supplies JEV (doc_ref_no 'SUP-JEV|YYYY-MM') was created belong to it.
-- (Safe to re-run: only an entry with no JEV yet that is older than its month's JEV is linked; a later entry stays an issuance.)
UPDATE fims.supplies_inventory i SET jev_id = j.jev_id
  FROM fims.journal_entry_vouchers j
 WHERE i.jev_id IS NULL AND j.doc_ref_no = 'SUP-JEV|' || to_char(i.created_at, 'YYYY-MM') AND i.created_at <= j.created_at;

