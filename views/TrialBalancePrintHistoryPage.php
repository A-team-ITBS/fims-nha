<?php

namespace PHPMaker2024\FIMS;

// Page object
$TrialBalancePrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/trial_balance_print_history_page.php"); ?>
<?= GetDebugMessage() ?>
