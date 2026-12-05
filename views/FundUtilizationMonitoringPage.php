<?php

namespace PHPMaker2024\FIMS;

// Page object
$FundUtilizationMonitoringPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/fund-utilization-monitoring-page.php"); ?>
<?= GetDebugMessage() ?>
