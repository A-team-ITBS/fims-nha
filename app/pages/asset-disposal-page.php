<?php
namespace PHPMaker2024\FIMS;
@session_start();
/*
 * asset-disposal-page.php — Asset Disposal (PHPMaker page AssetDisposalPage, view views/AssetDisposalPage.php).
 *
 * PLACEHOLDER. The view / controller / model / menu entry of this page were committed (aa73b62 "Add Asset Disposal page") without this file, so the page
 * failed with "include(.../app/pages/asset-disposal-page.php): Failed to open stream". This stub only removes that error; it has no function yet.
 * Replace it with the real page when it is pushed (on a merge conflict on this file, keep the real one).
 * The Disposed Asset pro-forma JEV itself lives in form/asset-disposal-form.php (Fixed Assets and Investment Property → Actions → Disposed Asset).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="adp-root" class="nha-root">
    <div class="app-page-header">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Asset Disposal</h1>
            <p class="app-page-subtitle">This page is not available yet.</p>
        </div>
    </div>
    <div class="nha-table-wrap" style="padding:36px 16px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:14px;">
        Asset Disposal is still being built. To dispose of an asset now, open Fixed Assets or Investment Property and use Actions → Disposed Asset.
    </div>
</div>
