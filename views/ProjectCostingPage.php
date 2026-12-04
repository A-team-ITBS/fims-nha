<?php

namespace PHPMaker2024\FIMS;

// Page object
$ProjectCostingPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/project-costing-page.php"); ?>
<?= GetDebugMessage() ?>
