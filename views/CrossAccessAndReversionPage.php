<?php

namespace PHPMaker2024\FIMS;

// Page object
$CrossAccessAndReversionPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/cross-access-and-reversion-page.php"); ?>
<?= GetDebugMessage() ?>
