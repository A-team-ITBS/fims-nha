<?php

namespace PHPMaker2024\FIMS;

// Page object
$FundingRegistryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/fund-registry-page.php"); ?>
<?= GetDebugMessage() ?>
