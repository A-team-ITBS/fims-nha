<?php

namespace PHPMaker2024\FIMS;

// Page object
$ExpenseProceessingPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/expense-proceessing-page.php"); ?>
<?= GetDebugMessage() ?>
