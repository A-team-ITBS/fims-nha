<?php

namespace PHPMaker2024\FIMS;

// Page object
$FinancialSchedulesPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/financial-schedules-page.php"); ?>
<?= GetDebugMessage() ?>
