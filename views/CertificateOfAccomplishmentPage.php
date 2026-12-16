<?php

namespace PHPMaker2024\FIMS;

// Page object
$CertificateOfAccomplishmentPage = &$Page;
?>
<?php
$Page->showMessage();
?>
<?php include(dirname(__DIR__, 1) . "/app/pages/certificate-of-accomplishment-page.php"); ?>
<?= GetDebugMessage() ?>
