<?php

namespace PHPMaker2024\FIMS;

// Page object
$DofCashFlowPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/dof-cash-flow-page.php"); ?>
<?= GetDebugMessage() ?>
