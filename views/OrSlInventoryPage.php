<?php

namespace PHPMaker2024\FIMS;

// Page object
$OrSlInventoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/or-sl-inventory-page.php"); ?>
<?= GetDebugMessage() ?>
