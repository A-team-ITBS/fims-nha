<?php

namespace PHPMaker2024\FIMS;

// Page object
$DofOperationsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/dof-operations-page.php"); ?>
<?= GetDebugMessage() ?>
