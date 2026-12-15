<?php

namespace PHPMaker2024\FIMS;

// Page object
$IncomeStatementPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/income_statement_print_history_page.php"); ?>
<?= GetDebugMessage() ?>
