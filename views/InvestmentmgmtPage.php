<?php

namespace PHPMaker2024\FIMS;

// Page object
$InvestmentmgmtPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/investmentmgmt-page.php"); ?>
<?= GetDebugMessage() ?>
