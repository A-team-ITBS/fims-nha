<?php

namespace PHPMaker2024\FIMS;

// Page object
$FundAdjustmentAndRealignmentPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/fund_adjustment_and_realignment_page.php"); ?>
<?= GetDebugMessage() ?>
