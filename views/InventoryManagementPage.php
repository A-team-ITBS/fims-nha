<?php

namespace PHPMaker2024\FIMS;

// Page object
$InventoryManagementPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/inventory-management-page.php"); ?>
<?= GetDebugMessage() ?>
