<?php

namespace PHPMaker2024\FIMS;

// Page object
$PcfPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/pcf-page.php"); ?>
<?= GetDebugMessage() ?>
