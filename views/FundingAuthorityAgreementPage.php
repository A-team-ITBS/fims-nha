<?php

namespace PHPMaker2024\FIMS;

// Page object
$FundingAuthorityAgreementPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/funding-authority-agreement-page.php"); ?>
<?= GetDebugMessage() ?>
