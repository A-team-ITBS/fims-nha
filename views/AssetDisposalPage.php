<?php

namespace PHPMaker2024\FIMS;

// Page object
$AssetDisposalPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/asset-disposal-page.php"); ?>
<?= GetDebugMessage() ?>
