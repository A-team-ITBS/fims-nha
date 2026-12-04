<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far5Reportspage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far5-reports-page.php"); ?>
<?= GetDebugMessage() ?>
