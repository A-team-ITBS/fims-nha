<?php

namespace PHPMaker2024\FIMS;

// Page object
$CoeBaDashboardPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/coe-ba-dashboard-page.php"); ?>
<?= GetDebugMessage() ?>
