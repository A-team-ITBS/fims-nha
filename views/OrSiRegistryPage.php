<?php

namespace PHPMaker2024\FIMS;

// Page object
$OrSiRegistryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/or-si-registry-page.php"); ?>
<?= GetDebugMessage() ?>
