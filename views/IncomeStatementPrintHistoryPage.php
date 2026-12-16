<?php

namespace PHPMaker2024\FIMS;

// Page object
$IncomeStatementPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/income-statement-print-history-page.php"); ?>
<?= GetDebugMessage() ?>
