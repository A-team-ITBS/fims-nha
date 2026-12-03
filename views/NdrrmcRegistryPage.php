<?php

namespace PHPMaker2024\FIMS;

// Page object
$NdrrmcRegistryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/ndrrmc-registry-page.php"); ?>
<?= GetDebugMessage() ?>
