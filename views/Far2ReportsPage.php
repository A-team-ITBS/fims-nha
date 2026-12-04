<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far2ReportsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far2-reports-page.php"); ?>
<?= GetDebugMessage() ?>
