<?php

namespace PHPMaker2024\FIMS;

// Page object
$ProjectLedgerPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/project-ledger-page.php"); ?>
<?= GetDebugMessage() ?>
