<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far4Reportspage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far4-reports-page.php"); ?>
<?= GetDebugMessage() ?>
