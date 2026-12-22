<?php

namespace PHPMaker2024\FIMS;

// Page object
$Far2PrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/far2-print-history-page.php"); ?>
<?= GetDebugMessage() ?>
