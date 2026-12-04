<?php

namespace PHPMaker2024\FIMS;

// Page object
$TreasuryReportsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/treasury-reports-page.php"); ?>
<?= GetDebugMessage() ?>
