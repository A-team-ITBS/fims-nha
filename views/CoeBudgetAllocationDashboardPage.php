<?php

namespace PHPMaker2024\FIMS;

// Page object
$CoeBudgetAllocationDashboardPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/coe-budget-allocation-dashboard-page.php"); ?>
<?= GetDebugMessage() ?>
