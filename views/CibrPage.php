<?php

namespace PHPMaker2024\FIMS;

// Page object
$CibrPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/cibr-page.php"); ?>
<?= GetDebugMessage() ?>
