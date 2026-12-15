<?php

namespace PHPMaker2024\FIMS;

// Page object
$BalanceSheetPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/balance_sheet_print_history_page.php"); ?>
<?= GetDebugMessage() ?>
