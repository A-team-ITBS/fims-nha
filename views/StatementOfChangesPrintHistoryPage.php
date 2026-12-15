<?php

namespace PHPMaker2024\FIMS;

// Page object
$StatementOfChangesPrintHistoryPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/statement_of_changes_print_history_page.php"); ?>
<?= GetDebugMessage() ?>
