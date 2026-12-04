<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far1ReportsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far1-reports-page.php"); ?>
<?= GetDebugMessage() ?>
