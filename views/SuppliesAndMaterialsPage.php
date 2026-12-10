<?php

namespace PHPMaker2024\FIMS;

// Page object
$SuppliesAndMaterialsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/supplies-and-materials-page.php"); ?>
<?= GetDebugMessage() ?>
