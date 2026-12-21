<?php

namespace PHPMaker2024\FIMS;

// Page object
$CaPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/ca-page.php"); ?>
<?= GetDebugMessage() ?>
