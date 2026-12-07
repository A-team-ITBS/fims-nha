<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far1aReportsPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far1a-reports-page.php"); ?>
<?= GetDebugMessage() ?>
