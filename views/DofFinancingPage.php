<?php

namespace PHPMaker2024\FIMS;

// Page object
$DofFinancingPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/dof-financing-page.php"); ?>
<?= GetDebugMessage() ?>
