-- Petty Cash Custodian — the role that will gate the Petty Cash Voucher tab on the Petty Cash
-- Fund Registry (app/pages/pcf-page.php): step 4 of the PCF flow ("once the custodian acknowledges
-- the fund, they can create Petty Cash Vouchers") is that custodian's own screen, not every user who
-- can open the registry.
--
-- Role (uac.user_levels): 18 is the next free positive id (17 = GSD Officer).
INSERT INTO uac.user_levels (user_level_id, name, description, system_id) VALUES
    (18, 'Petty Cash Custodian', 'Holds a petty cash fund (fims.petty_cash_funds) and records Petty Cash Vouchers against it', NULL)
ON CONFLICT (user_level_id) DO UPDATE SET
    name        = EXCLUDED.name,
    description = EXCLUDED.description;
