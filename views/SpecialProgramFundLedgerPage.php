<?php

namespace PHPMaker2024\FIMS;

// Page object
$SpecialProgramFundLedgerPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/special_program-fund-ledger-page.php"); ?>
<?= GetDebugMessage() ?>
