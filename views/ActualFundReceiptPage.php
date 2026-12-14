<?php

namespace PHPMaker2024\FIMS;

// Page object
$ActualFundReceiptPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/actual-fund-receipt-page.php"); ?>
<?= GetDebugMessage() ?>
