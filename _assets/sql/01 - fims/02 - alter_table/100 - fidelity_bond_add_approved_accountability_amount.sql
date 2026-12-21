-- The BTr Confirmation Letter lists two approved amounts per officer: the Approved Amount of
-- Accountability and the Approved Amount of BOND (approved_bond_amount, already stored).
ALTER TABLE fims.confirmation_letter_officers ADD COLUMN IF NOT EXISTS approved_accountability_amount NUMERIC(18,2);
ALTER TABLE fims.bond_listings                ADD COLUMN IF NOT EXISTS approved_accountability_amount NUMERIC(18,2);
