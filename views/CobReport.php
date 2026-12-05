<?php

namespace PHPMaker2024\FIMS;

// Page object
$CobReport = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/cob-report.php"); ?>
<?= GetDebugMessage() ?>
