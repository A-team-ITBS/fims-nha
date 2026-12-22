<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far1aPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far1a-print-history-page.php"); ?>
<?= GetDebugMessage() ?>
