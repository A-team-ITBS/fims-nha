<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far3ReportsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far3-reports-page.php"); ?>
<?= GetDebugMessage() ?>
