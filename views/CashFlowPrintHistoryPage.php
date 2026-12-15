<?php

namespace PHPMaker2024\FIMS;

// Page object
$CashFlowPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/cash_flow_print_history_page.php"); ?>
<?= GetDebugMessage() ?>
