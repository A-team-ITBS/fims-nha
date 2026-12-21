<?php

namespace PHPMaker2024\FIMS;

// Page object
$IndexOfPaymentPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/index-of-payment-page.php"); ?>
<?= GetDebugMessage() ?>
