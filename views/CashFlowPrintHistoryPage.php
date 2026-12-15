<?php

namespace PHPMaker2024\FIMS;

// Page object
$CashFlowPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/cash-flow-print-history-page.php"); ?>
<?= GetDebugMessage() ?>
