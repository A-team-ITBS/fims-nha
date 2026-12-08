<?php

namespace PHPMaker2024\FIMS;

// Page object
$FundingAgencyPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/funding_agency_page.php"); ?>
<?= GetDebugMessage() ?>
