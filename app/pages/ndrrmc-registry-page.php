<?php

namespace PHPMaker2024\FIMS;

/**
 * ndrrmc-registry-page.php — "NDRRMC Registry": the register of every NDRRMC fund record of fims.fund_tracking
 * (menu item 986, in the same sidebar group as the SARO Registry).
 *
 * It is the SARO Registry (saro-registry-page.php) held to one more tracking type, NDRRMC: the same look (the shared nha-fims.css banner, filters, summary
 * cards, Amount Unit, Export, one "Actions" dropdown per row, modals) and the same entry form — the "SARO processing form" modal in
 * form/saro-processing-form.php, with the same input fields — only the type of what it saves is NDRRMC. What it does NOT have, because an NDRRMC
 * record has none of it: a Tracking Type filter (there is one type), the SARO → NCA tree (an NDRRMC record has no parent and no NCAs, so the table is flat),
 * and the SARO-only figures (Unreleased, RFA Charged, Balance — nothing is charged to an NDRRMC record yet).
 *
 * There is no "New Entry" button: the "+" in the NDRRMC ID header opens the entry form for a new NDRRMC record (window.sarModal.open(null, { type })).
 *
 * Data comes from the FIMS API only:
 *   /fund_tracking/list?type=NDRRMC  /fund_tracking/read/{id}  /fund_tracking/delete/{id}  /fund_tracking/fund_sourcing_determination (`ndrrmc_funds`)
 *   /fiscal_year/all  /fund-tracking-type/all
 *
 * The NDRRMC tracking type is a row of fims.fund_tracking_type ("01 - fims/02 - alter_table/88 - fund_tracking_type_add_ndrrmc.sql"). Without it the list
 * is empty and the form cannot save, so the page says so in a notice under the header.
 *
 * Like the SARO Registry, a record whose Nature of Fund is SUPPLEMENTAL never belongs here (those are listed on supplemental-funds-page.php): the list and
 * the cards ask the API to leave it out (exclude_nature_of_fund), and the form does not offer it. A record with no nature of fund still shows.
 * The Date and Fiscal Year are typed in on the entry form (both are manual). The register does not list a record's Program / Sub-Program / Project — View
 * Details shows the project and sub-program codes that were saved.
 *
 * The entry / edit form calls window.sr_reload() after a save (a name fixed by the form), which this page defines.
 * View Details opens a modal of this page, built from /fund_tracking/read/{id}.
 * Delete (last item of the row's Actions menu) asks first, then calls DELETE /fund_tracking/delete/{id}.
 */
@session_start();
$_ndr_api = Config('API.FIMS_URL');
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    #ndr-root { --ndr-amt-scale: .85; }

    /* ── Summary cards: grow with the amount instead of clipping it ── */
    #ndr-root .nha-summary { display: flex; flex-wrap: wrap; gap: 14px; }
    #ndr-root .nha-summary > .nha-sc { flex: 1 1 210px; min-width: 210px; }
    #ndr-root .nha-sc-val { white-space: nowrap; }
    #ndr-root .ndr-amt-val { zoom: var(--ndr-amt-scale, 1); }

    #ndr-root .ndr-range { display: flex; align-items: center; gap: 6px; }
    #ndr-root .ndr-range .nha-filter-select { width: 100px; }
    #ndr-root .ndr-fy-group { flex: 0 0 auto; max-width: none; }   /* two selects need more than nha-filter-group-lg's 200px */
    /* Widths come from these page classes alone (not the shared -md / -lg caps of 180 / 200px): Amount Unit's longest option,
       "Centavos (Full Amount)", is wider than 180px in IBM Plex Sans.
       PHPMaker's generated FIMS.css gives EVERY input[type=text]:not([size]) `min-width: 250px`, which a plain class selector cannot
       beat — hence the id-scoped rule below that lets the search box shrink to its group. */
    #ndr-root .nha-filter-search-wrap { min-width: 0; }
    #ndr-root .nha-filter-input { min-width: 0; max-width: 100%; }
    #ndr-root .ndr-unit-group { flex: 0 1 240px; min-width: 200px; }
    #ndr-root .ndr-unit-group .nha-filter-select { min-width: 0; text-overflow: ellipsis; }

    /* ── Table ── */
    #ndr-root .ndr-tbl { min-width: 1060px; }
    #ndr-root .ndr-tbl .ndr-num { font-family: 'IBM Plex Mono', monospace; text-align: right; white-space: nowrap; }
    #ndr-root .ndr-amt { font-size: calc(1em * var(--ndr-amt-scale, 1)); white-space: nowrap; }
    #ndr-root .ndr-ref { font-size: 13px; font-weight: 700; white-space: nowrap; }
    /* Description is long text: the table shows its first lines (the whole text is the tooltip and is in View Details) */
    #ndr-root .ndr-desc { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; max-width: 340px;
        font-size: 12px; white-space: normal; overflow-wrap: anywhere; }
    #ndr-root .ndr-empty { text-align: center; color: var(--afims-text-disabled, #A9AAB8); padding: 32px; font-size: 13px; }

    /* Each row sets --ndr-row-bg; its cells paint it. The Actions cell is sticky (below), so it needs the same opaque colour as its row. */
    #ndr-root .ndr-row { --ndr-row-bg: var(--afims-surface, #FFFFFF); }
    #ndr-root .ndr-row > td { background: var(--ndr-row-bg); }
    #ndr-root .ndr-row:hover { --ndr-row-bg: var(--afims-surface-subtle, #F4F7FA); }

    /* Actions stay reachable at the right edge while the wide table scrolls sideways */
    #ndr-root .ndr-tbl thead th:last-child { position: sticky; right: 0; z-index: 3; background: var(--afims-heading-fill, #000E3E); }
    #ndr-root .ndr-row > td:last-child { position: sticky; right: 0; z-index: 2; box-shadow: -10px 0 10px -10px rgba(15, 32, 69, .28); }

    /* ── Actions dropdown (the same menu as saro-registry-page.php) ──────────────────────
       The menu is `position: fixed`, so the table's own overflow never clips it — but it sits inside the sticky Actions
       cell, which is a stacking context of its own. Every row's cell has the same z-index, so the cells of the rows BELOW
       would paint over the open menu: the cell that owns it is lifted above them while it is open. */
    #ndr-root .nha-tools-menu { position: relative; display: inline-block; }
    #ndr-root .nha-menu-trigger { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 6px;
        font-size: 11px; font-weight: 600; cursor: pointer; border: 1px solid var(--afims-border, #E4ECF2);
        background: var(--afims-surface, #FFFFFF); color: var(--afims-text, #1A1B21); white-space: nowrap;
        font-family: 'IBM Plex Sans', sans-serif; transition: all .15s; }
    #ndr-root .nha-menu-trigger:hover, #ndr-root .nha-menu-trigger[aria-expanded="true"] { background: var(--afims-surface-subtle, #F4F7FA); border-color: var(--afims-text-disabled, #A9AAB8); }
    #ndr-root .nha-menu-trigger svg { width: 12px; height: 12px; flex-shrink: 0; }
    #ndr-root .nha-tools-dropdown { display: none; position: fixed; min-width: 170px; background: var(--afims-surface, #FFFFFF);
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
        z-index: 9999; padding: 4px 0; text-align: left; }
    #ndr-root .nha-tools-dropdown.open { display: block; }
    #ndr-root .nha-menu-item { display: flex; align-items: center; gap: 8px; padding: 8px 12px; font-size: 12px; font-weight: 500;
        color: var(--afims-text, #1A1B21); text-decoration: none; white-space: nowrap; cursor: pointer;
        border: none; background: none; width: 100%; text-align: left; transition: background .1s; font-family: 'IBM Plex Sans', sans-serif; }
    #ndr-root .nha-menu-item:hover, #ndr-root .nha-menu-item:focus-visible { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-heading-fill, #000E3E); outline: none; }
    #ndr-root .nha-menu-item svg { width: 13px; height: 13px; flex-shrink: 0; opacity: .7; }
    #ndr-root .nha-menu-divider { border-top: 1px solid var(--afims-border, #E4ECF2); margin: 3px 0; }
    #ndr-root .nha-menu-item.danger { color: var(--afims-danger, #DC3545); }
    #ndr-root .nha-menu-item.danger:hover, #ndr-root .nha-menu-item.danger:focus-visible { background: var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }
    /* Dark mode: hover/focus text was the navy fill colour (navy on dark), the trigger was dim, and Delete's hover was a light-pink block */
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-trigger { color: #FFFFFF; background: #3861BC; border-color: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-trigger:hover,
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-trigger[aria-expanded="true"] { background: #2E59B8; border-color: #2E59B8; }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-tools-dropdown { background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270); box-shadow: 0 8px 24px rgba(0,0,0,.45); }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item { color: var(--afims-text, #E4ECF2); }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item svg { opacity: .85; }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item:hover,
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item:focus-visible { color: #FFFFFF; background: var(--afims-primary-soft, #0F2456); }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item.danger { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item.danger:hover,
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-item.danger:focus-visible { color: #FCA5A5; background: rgba(220,53,69,.18); }
    html.afims-dark[data-bs-theme="dark"] #ndr-root .nha-menu-divider { border-top-color: var(--afims-border-strong, #4A5270); }
    #ndr-root .ndr-tbl .ndr-row > td.ndr-menu-open { z-index: 30; }

    /* the "+" in the NDRRMC ID header: a new NDRRMC record. The header is navy, so it is an outlined light circle that fills on hover. */
    #ndr-root .ndr-th-add { display: inline-flex; align-items: center; gap: 8px; }
    #ndr-root .ndr-th-plus { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 20px; height: 20px; padding: 0;
        border-radius: 50%; cursor: pointer; border: 1px solid rgba(255, 255, 255, .75); background: transparent; color: var(--afims-pure-white, #FFFFFF);
        transition: background .15s, color .15s, box-shadow .15s; }
    #ndr-root .ndr-th-plus svg { width: 11px; height: 11px; }
    #ndr-root .ndr-th-plus:hover, #ndr-root .ndr-th-plus:focus-visible { background: var(--afims-pure-white, #FFFFFF); color: var(--afims-heading-fill, #000E3E); outline: none;
        box-shadow: 0 0 0 3px rgba(255, 255, 255, .28); }

    /* ── Modals (shared .nha-overlay / .nha-modal) ── */
    #ndr-root .ndr-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }

    /* ── View Details modal — the look of the SARO Registry's: the NDRRMC ID in the title, bordered info cards of label / value rows ── */
    #ndr-root .ndrv-ref { margin-left: 8px; font-family: var(--mono); font-weight: 600; letter-spacing: .02em;
        color: color-mix(in srgb, var(--afims-primary, #0035A9) 40%, #FFFFFF); }
    #ndr-root .ndrv-badge { margin-left: 12px; vertical-align: 1px; }
    #ndr-root .ndrv-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 20px; }
    #ndr-root .ndrv-stat { padding: 12px 16px; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-left: 3px solid var(--afims-primary, #0035A9); border-radius: 12px; }
    #ndr-root .ndrv-stat-l { font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #ndr-root .ndrv-stat-v { margin-top: 5px; font: 700 17px/1.2 var(--mono); color: var(--afims-heading, #000E3E); white-space: nowrap; }
    #ndr-root .ndrv-sec { margin-bottom: 20px; }
    #ndr-root .ndrv-sec:last-child { margin-bottom: 0; }
    #ndr-root .ndrv-sec-hd { margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #ndr-root .ndrv-info { display: grid; gap: 9px; padding: 15px 18px; background: var(--surf); border: 1px solid var(--bdr); border-radius: 12px; }
    #ndr-root .ndrv-row { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 12px; align-items: baseline; font-size: 13px; }
    #ndr-root .ndrv-k { font-weight: 600; color: var(--sec); }
    #ndr-root .ndrv-v { color: var(--txt); overflow-wrap: anywhere; }
    #ndr-root .ndrv-muted { color: var(--subtle); }
    #ndr-root .ndrv-doc { display: flex; align-items: center; gap: 10px; padding: 9px 12px; margin-bottom: 6px; font-size: 13px;
        background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-radius: 10px; }
    #ndr-root .ndrv-doc svg { width: 16px; height: 16px; flex-shrink: 0; color: var(--afims-primary, #0035A9); }
    #ndr-root .ndrv-doc a, #ndr-root .ndrv-doc span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    @media (max-width: 640px) { #ndr-root .ndrv-row { grid-template-columns: 1fr; gap: 2px; } }
</style>

<div id="ndr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">NDRRMC Registry</h1>
            <p class="app-page-subtitle">National Disaster Risk Reduction and Management Council — Fund Tracking &amp; Monitoring</p>
        </div>
        <div class="app-page-header-actions">
            <button id="ndr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="ndr-export-open" type="button" class="nha-btn-hdr" title="Export">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Export
            </button>
            <span class="nha-hdr-upd" id="ndr-updated">—</span>
        </div>
    </div>

    <!-- Error banner -->
    <div id="ndr-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="ndr-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- The NDRRMC tracking type is not in fims.fund_tracking_type yet (see nd_checkType) -->
    <div id="ndr-notice" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span>The NDRRMC tracking type is not set up in the database yet, so no NDRRMC record can be saved. Run the migration <b>88 - fund_tracking_type_add_ndrrmc.sql</b>, then refresh this page.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group ndr-fy-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <div class="ndr-range">
                    <select id="ndr-fy-from" class="nha-filter-select"><option value="">From</option></select>
                    <span class="nha-text-muted">–</span>
                    <select id="ndr-fy-to" class="nha-filter-select"><option value="">To</option></select>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">NDRRMC ID</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="ndr-search" class="nha-filter-input" placeholder="Filter by NDRRMC ID…">
                    <button class="nha-filter-clear-btn" id="ndr-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-sm">
                <label class="nha-filter-label">Per Page</label>
                <select id="ndr-limit" class="nha-filter-select">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                </select>
            </div>
            <div class="nha-filter-group ndr-unit-group">
                <label class="nha-filter-label">Amount Unit</label>
                <select id="ndr-unit" class="nha-filter-select">
                    <option value="full">Centavos (Full Amount)</option>
                    <option value="thousand">Thousands (K)</option>
                    <option value="million">Millions (M)</option>
                    <option value="billion">Billions (B)</option>
                    <option value="trillion">Trillions (T)</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="ndr-apply" type="button" class="nha-btn nha-btn-primary nha-btn-sm">Apply</button>
                <button id="ndr-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary" id="ndr-cards">
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Records</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">NDRRMC entries</p></div>
        <div class="nha-sc nha-sc-blue"><div class="nha-sc-top"><div><div class="nha-sc-label">Total NDRRMC</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl ndr-tbl">
                <thead>
                    <tr>
                        <th style="min-width:200px;">
                            <span class="ndr-th-add">NDRRMC ID
                                <!-- icon only: a new NDRRMC record (nd_add) -->
                                <button type="button" id="ndr-add" class="ndr-th-plus no-print" title="New NDRRMC record" aria-label="New NDRRMC record"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg></button>
                            </span>
                        </th>
                        <th style="min-width:240px;">Description</th>
                        <th>Nature of Fund</th>
                        <th>Fiscal Year</th>
                        <th>Date</th>
                        <th style="text-align:right;">Amount (₱)</th>
                        <th class="no-print" style="text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody id="ndr-tbody">
                    <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info">Showing <strong><span id="ndr-from">0</span>–<span id="ndr-to">0</span></strong> of <strong><span id="ndr-total">0</span></strong> records</span>
            <div id="ndr-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══════════════ VIEW MODAL ══════════════ -->
    <div id="ndr-view-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="ndr-view-title">NDRRMC Record</h3>
                <button type="button" class="nha-modal-close" id="ndr-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="ndr-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="ndr-view-done">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ndr-view-edit">Edit</button>
            </div>
        </div>
    </div>

    <?php
    // The entry / edit form is the "SARO processing form", a modal in its own file, with the same input fields. It opens with
    // window.sarModal.open(id?, { type }) and calls window.sr_reload() (defined below) after a save.
    // $sarAllowedTypes: this register holds NDRRMC records only, so that is the one tracking type the form offers — with one type there is
    // nothing to choose, the Tracking Type field is not shown and NDRRMC is selected for the user (and an NDRRMC record has no Parent Fund).
    // $sarExcludeNatures: SUPPLEMENTAL is not offered as a Nature of Fund here — a record saved with it would vanish from this register
    // at once (the list leaves it out, as the SARO Registry's does). $sarSupplementalFields = false: the plain fields, no Purpose / Supplemental Details.
    $sarAllowedTypes = ['NDRRMC'];
    $sarExcludeNatures = ['SUPPLEMENTAL'];
    $sarSupplementalFields = false;
    include __DIR__ . '/form/saro-processing-form.php';
    ?>

    <!-- ══════════════ EXPORT MODAL ══════════════ -->
    <div id="ndr-xm-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Export NDRRMC Registry</h3>
                <button type="button" class="nha-modal-close" id="ndr-xm-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p class="ndr-hint" style="margin:0 0 14px;">All matching records are exported, not just the current page.</p>
                <div class="nha-fg">
                    <label>Fiscal Year</label>
                    <div class="ndr-range">
                        <select id="ndr-xm-fy-from"><option value="">From</option></select>
                        <span class="nha-text-muted">–</span>
                        <select id="ndr-xm-fy-to"><option value="">To</option></select>
                    </div>
                </div>
                <div class="nha-fg">
                    <label for="ndr-xm-unit">Amount Unit</label>
                    <select id="ndr-xm-unit">
                        <option value="full">Centavos (Full Amount)</option>
                        <option value="thousand">Thousands (K)</option>
                        <option value="million">Millions (M)</option>
                        <option value="billion">Billions (B)</option>
                        <option value="trillion">Trillions (T)</option>
                    </select>
                </div>
                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="ndr-xm-format">Export As</label>
                    <select id="ndr-xm-format">
                        <option value="csv">Excel-compatible (.csv)</option>
                        <option value="pdf">PDF (opens the print dialog — Save as PDF)</option>
                    </select>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="ndr-xm-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ndr-xm-submit">Export</button>
            </div>
        </div>
    </div>

</div><!-- /#ndr-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   NDRRMC REGISTRY   prefix: nd_
   The SARO Registry's form and register, held to the NDRRMC tracking type | API-driven
═══════════════════════════════════════════════════════════════ */

const NDR_API = <?= json_encode($_ndr_api) ?>;
const NDR_U = {
    list:     NDR_API + '/fund_tracking/list',
    read:     id => NDR_API + '/fund_tracking/read/' + encodeURIComponent(id),
    del:      id => NDR_API + '/fund_tracking/delete/' + encodeURIComponent(id),
    summary:  NDR_API + '/fund_tracking/fund_sourcing_determination',
    years:    NDR_API + '/fiscal_year/all',
    types:    NDR_API + '/fund-tracking-type/all',
};

// This register holds NDRRMC records only — every request is locked to that tracking type …
const NDR_TYPE = 'NDRRMC';
// … and never a record of this nature of fund: Supplemental Funds have their own page. Sent as exclude_nature_of_fund.
const NDR_EXCLUDE_NATURE = 'SUPPLEMENTAL';

const $nd = id => document.getElementById(id);
const nd_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── State ──────────────────────────────────────────────────── */
const nd = {
    fyFrom: '', fyTo: '', search: '',
    page: 1, limit: 10,
    total: 0,                 // records matching the filters
    rows: [],                 // this page's rows
    loaded: false, error: null,
    req: 0,                   // bumped per request so a stale response never overwrites a newer one
    cardsReq: 0,
    cards: null,              // last summary (`ndrrmc_funds`), kept so an Amount Unit change needn't refetch
    unit: 'full',
    searchTimer: null,
};

/* ── API helpers ────────────────────────────────────────────── */
async function nd_api(url, opts = {}) {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...opts,
        headers: { 'Content-Type': 'application/json', ...(opts.headers || {}) },
    });
    let json = null;
    try { json = await res.json(); } catch (_) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) {
        throw new Error((json && (json.message || json.error)) || ('HTTP ' + res.status));
    }
    return json;
}

function nd_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const color = colors[type] || colors.info;
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${color};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
    t.innerHTML = `<div style="flex:1"><span>${nd_esc(msg)}</span></div><button type="button" style="border:none;background:none;cursor:pointer;color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;padding:0 2px;flex-shrink:0">&times;</button>`;
    t.querySelector('button').addEventListener('click', () => t.remove());
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4500);
}

function nd_showError(msg) { $nd('ndr-error').style.display = 'flex'; $nd('ndr-error-msg').textContent = msg; }
function nd_hideError() { $nd('ndr-error').style.display = 'none'; }
function nd_setUpdated() {
    $nd('ndr-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' });
}

/* ── Amount Unit — display-scale for every peso amount on the page (cards + table).
      A pure display preference: it never changes what is fetched, so switching it
      re-renders from the data already loaded. ───────────────── */
const NDR_UNITS = {
    full:     { divisor: 1,             suffix: '',  label: 'Centavos (Full Amount)', scale: 0.85 },
    thousand: { divisor: 1000,          suffix: 'K', label: 'Thousands (K)',          scale: 0.9 },
    million:  { divisor: 1000000,       suffix: 'M', label: 'Millions (M)' },
    billion:  { divisor: 1000000000,    suffix: 'B', label: 'Billions (B)' },
    trillion: { divisor: 1000000000000, suffix: 'T', label: 'Trillions (T)' },
};

// A scaled value under 1 (e.g. ₱2,000,000 shown in Billions = 0.002) would round to "0.00" and look
// like an actually-zero amount — widen the fraction digits just enough to show two significant digits.
function nd_decimals(scaled) {
    const abs = Math.abs(scaled);
    if (abs === 0 || abs >= 1) return 2;
    return Math.min(8, Math.max(2, Math.ceil(-Math.log10(abs)) + 1));
}

function nd_peso(v, unitKey = nd.unit) {
    const unit = NDR_UNITS[unitKey] || NDR_UNITS.full;
    const scaled = (parseFloat(v) || 0) / unit.divisor;
    return '₱ ' + scaled.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: nd_decimals(scaled) }) + unit.suffix;
}

function nd_pesoFull(v) {
    return '₱ ' + (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function nd_setUnit(key) {
    if (!NDR_UNITS[key]) return;
    nd.unit = key;
    $nd('ndr-root').style.setProperty('--ndr-amt-scale', NDR_UNITS[key].scale || 1);
    nd_renderCards(nd.cards);
    nd_renderTable();
}

function nd_fmtDate(s) {
    if (!s) return '—';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s));
    const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(s);
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}

/* ── Record accessors (fims.fund_tracking row shape) ─────────── */
const nd_typeCode = r => String(r.tracking_type?.fund_tracking_code || '').trim().toUpperCase();

/* ── The NDRRMC tracking type ────────────────────────────────────
   GET /fund-tracking-type/all — the type is a row of fims.fund_tracking_type ("88 - fund_tracking_type_add_ndrrmc.sql"). Without it the list asks for a
   type the API cannot resolve (an empty list) and the form has nothing to save under, so say so instead of showing an unexplained empty page. */
async function nd_checkType() {
    try {
        const json = await nd_api(NDR_U.types);
        const has = (json.data || []).some(t => !t.deleted_at && String(t.fund_tracking_code || '').trim().toUpperCase() === NDR_TYPE);
        $nd('ndr-notice').style.display = has ? 'none' : 'flex';
    } catch (e) { console.warn('[nd_checkType]', e); }
}

/* ── Summary cards ───────────────────────────────────────────────
   From /fund_tracking/fund_sourcing_determination → `ndrrmc_funds` — an aggregate by tracking type, not the paginated table data, so the totals
   cover EVERY NDRRMC record, not just the page on screen — except Supplemental ones (exclude_nature_of_fund). It follows the Fiscal Year range;
   the NDRRMC ID search narrows the table only. An API that does not send `ndrrmc_funds` (not deployed yet) leaves the cards as dashes. */
function nd_renderCards(nf) {
    const card = (cls, label, valueHtml, sub) =>
        `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${label}</div>${valueHtml}</div></div>${sub}</div>`;
    const sub = text => `<p class="nha-kpi-sub">${text}</p>`;
    if (!nf) {
        $nd('ndr-cards').innerHTML =
            card('nha-sc-navy', 'Total Records', '<div class="nha-sc-val">—</div>', sub('NDRRMC entries')) +
            card('nha-sc-blue', 'Total NDRRMC', '<div class="nha-sc-val">—</div>', sub('&nbsp;'));
        return;
    }
    const n = nf.ndrrmc_record_count || 0;
    const amt = v => `<div class="nha-sc-val ndr-amt-val" title="${nd_esc(nd_pesoFull(v))}">${nd_esc(nd_peso(v))}</div>`;
    $nd('ndr-cards').innerHTML =
        card('nha-sc-navy', 'Total Records', `<div class="nha-sc-val">${Number(n).toLocaleString()}</div>`, sub('NDRRMC entries')) +
        card('nha-sc-blue', 'Total NDRRMC', amt(nf.ndrrmc_amount), sub(Number(n).toLocaleString() + ' NDRRMC entries'));
}

async function nd_loadCards() {
    const token = ++nd.cardsReq;
    try {
        const p = new URLSearchParams();
        if (nd.fyFrom) p.set('fiscal_year_from', nd.fyFrom);
        if (nd.fyTo) p.set('fiscal_year_to', nd.fyTo);
        p.set('exclude_nature_of_fund', NDR_EXCLUDE_NATURE);
        const json = await nd_api(NDR_U.summary + '?' + p);
        if (token !== nd.cardsReq) return;                // superseded by a newer request
        nd.cards = json.data?.ndrrmc_funds || null;
        nd_renderCards(nd.cards);
        nd_setUpdated();
    } catch (e) {
        if (token !== nd.cardsReq) return;
        console.warn('[nd_loadCards]', e);
    }
}

/* ── Filter dropdowns ───────────────────────────────────────── */
async function nd_loadYears() {
    try {
        const json = await nd_api(NDR_U.years);
        const years = [...new Set((json.data || []).map(r => Number(r.fiscal_yr)).filter(Boolean))].sort((a, b) => a - b);
        const opts = years.map(y => `<option value="${y}">${y}</option>`).join('');
        $nd('ndr-fy-from').insertAdjacentHTML('beforeend', opts);
        $nd('ndr-fy-to').insertAdjacentHTML('beforeend', opts);
    } catch (e) { console.warn('[nd_loadYears]', e); }
}

/* ── Cells ───────────────────────────────────────────────────── */
const nd_dash = '<span class="nha-text-muted">—</span>';

const nd_natureCell = r => (r.nature_of_fund ? `<span class="nha-bdg nha-bdg-navy">${nd_esc(r.nature_of_fund.name)}</span>` : nd_dash);
const nd_yearCell = r => (r.fiscal_year ? `<span style="font-size:11px;">FY ${nd_esc(r.fiscal_year)}</span>` : nd_dash);
const nd_nameCell = r => (r.description && String(r.description).trim() ? `<span class="ndr-desc" title="${nd_esc(r.description)}">${nd_esc(r.description)}</span>` : nd_dash);

function nd_amountCell(v) {
    const val = parseFloat(v) || 0;
    return val ? `<span class="ndr-amt" title="${nd_esc(nd_pesoFull(val))}">${nd_esc(nd_peso(val))}</span>` : '—';
}

const nd_refLink = r =>
    `<a href="#" class="nha-tbl-link nha-mono ndr-ref" onclick="event.preventDefault();nd_view(${Number(r.id)})">${nd_esc(r.reference_id || '—')}</a>`;

/* ── Table ───────────────────────────────────────────────────────
   GET /fund_tracking/list?type=NDRRMC — a flat list (an NDRRMC record has no parent and no children), paged by the API. */
const ND_VIEW_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const ND_EDIT_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>';
const ND_DELETE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
const ND_MENU_ICON = '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';

// One "Actions" button per row that opens a menu — the same control as the SARO Registry (View Details / Edit, then Delete under a divider).
const nd_toolsCell = r => {
    const id = Number(r.id);
    return `
    <td class="no-print" style="text-align:center;">
        <div class="nha-tools-menu">
            <button type="button" class="nha-menu-trigger" aria-haspopup="menu" aria-expanded="false" onclick="nd_toggleMenu(this)">${ND_MENU_ICON}Actions</button>
            <div class="nha-tools-dropdown" role="menu">
                <button type="button" role="menuitem" class="nha-menu-item" onclick="nd_closeMenus();nd_view(${id})">${ND_VIEW_ICON}View Details</button>
                <button type="button" role="menuitem" class="nha-menu-item" onclick="nd_closeMenus();nd_edit(${id})">${ND_EDIT_ICON}Edit</button>
                <div class="nha-menu-divider" role="separator"></div>
                <button type="button" role="menuitem" class="nha-menu-item danger" onclick="nd_closeMenus();nd_delete(${id})">${ND_DELETE_ICON}Delete</button>
            </div>
        </div>
    </td>`;
};

/* ── Actions dropdown — open / close ───────────────────────────────
   Positioned with fixed coordinates from the button (so the table's own scrolling never clips it); it opens upwards
   instead when there is no room below (the last rows of a page). Only one is open at a time. It closes on a click
   elsewhere, Escape, scrolling and resizing. */
function nd_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const wasOpen = drop.classList.contains('open');
    nd_closeMenus();
    if (wasOpen) return;

    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    btn.closest('td').classList.add('ndr-menu-open');   // lifts the sticky cell above the rows below (see the CSS)
    const rect = btn.getBoundingClientRect(), h = drop.offsetHeight;
    const fitsBelow = rect.bottom + 4 + h <= window.innerHeight - 8;
    drop.style.top = (fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - 4 - h)) + 'px';
    drop.style.right = (document.documentElement.clientWidth - rect.right) + 'px';
}

function nd_closeMenus() {
    document.querySelectorAll('#ndr-root .nha-tools-dropdown.open').forEach(drop => {
        drop.classList.remove('open');
        const menu = drop.closest('.nha-tools-menu');
        menu.querySelector('.nha-menu-trigger').setAttribute('aria-expanded', 'false');
        menu.closest('td').classList.remove('ndr-menu-open');
    });
}

// mousedown, not click, so a click outside closes the menu before whatever it lands on runs
document.addEventListener('mousedown', e => { if (!e.target.closest('.nha-tools-menu')) nd_closeMenus(); });
document.addEventListener('scroll', nd_closeMenus, true);
window.addEventListener('resize', nd_closeMenus);

// Columns: NDRRMC ID · Description · Nature of Fund · Fiscal Year · Date · Amount · Actions.
function nd_row(r) {
    return `
    <tr class="ndr-row">
        <td>${nd_refLink(r)}</td>
        <td>${nd_nameCell(r)}</td>
        <td>${nd_natureCell(r)}</td>
        <td>${nd_yearCell(r)}</td>
        <td class="nha-td-date" style="white-space:nowrap;">${nd_esc(nd_fmtDate(r.date))}</td>
        <td class="ndr-num">${nd_amountCell(r.amount)}</td>
        ${nd_toolsCell(r)}
    </tr>`;
}

function nd_renderTable() {
    const body = $nd('ndr-tbody');

    if (nd.error) {
        body.innerHTML = `<tr><td colspan="7" class="ndr-empty">Could not load records: ${nd_esc(nd.error)}</td></tr>`;
    } else if (!nd.loaded) {
        body.innerHTML = `<tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    } else if (!nd.rows.length) {
        const filtered = nd.fyFrom || nd.fyTo || nd.search;
        body.innerHTML = `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No NDRRMC records found.</span>`
            + (filtered ? '' : `<span class="ndr-hint" style="text-align:center;">Use the + beside NDRRMC ID to add the first one.</span>`) + `</div></td></tr>`;
    } else {
        body.innerHTML = nd.rows.map(nd_row).join('');
    }
    nd_renderPager();
}

/* ── Pagination ─────────────────────────────────────────────── */
function nd_renderPager() {
    const total = nd.loaded && !nd.error ? nd.total : 0;
    const from = total ? (nd.page - 1) * nd.limit + 1 : 0;
    const to = total ? Math.min(from + nd.rows.length - 1, total) : 0;
    $nd('ndr-from').textContent = from;
    $nd('ndr-to').textContent = to;
    $nd('ndr-total').textContent = total.toLocaleString();

    const box = $nd('ndr-pagination');
    const last = Math.max(1, Math.ceil(total / nd.limit));
    if (last <= 1) { box.innerHTML = ''; return; }

    const cur = nd.page;
    const nums = [...new Set([1, last, cur - 1, cur, cur + 1])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${cur <= 1 ? ' disabled' : ''}" onclick="nd_goTo(${cur - 1})">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === cur ? ' active' : ''}" onclick="nd_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${cur >= last ? ' disabled' : ''}" onclick="nd_goTo(${cur + 1})">›</button>`;
    box.innerHTML = html;
}

function nd_goTo(page) {
    const last = Math.max(1, Math.ceil(nd.total / nd.limit));
    if (page < 1 || page > last || page === nd.page) return;
    nd.page = page;
    nd_loadTable();
}

/* ── Load ───────────────────────────────────────────────────── */
// The filters every list request shares — from the Filters bar, or (for the Export modal) from the filters picked there (f)
function nd_listParams(f = nd) {
    const p = new URLSearchParams();
    p.append('type', NDR_TYPE);                              // NDRRMC records only
    p.set('exclude_nature_of_fund', NDR_EXCLUDE_NATURE);     // never a Supplemental record
    if (f.fyFrom) p.set('fiscal_year_from', f.fyFrom);
    if (f.fyTo) p.set('fiscal_year_to', f.fyTo);
    if (f.search) p.set('search', f.search);
    return p;
}

async function nd_loadTable() {
    const token = ++nd.req;
    try {
        const p = nd_listParams();
        p.set('page', nd.page);
        p.set('limit', nd.limit);
        const json = await nd_api(NDR_U.list + '?' + p);
        if (token !== nd.req) return;                    // superseded by a newer request
        nd.rows = json.data || [];
        nd.total = json.pagination?.total ?? nd.rows.length;
        nd.loaded = true;
        nd.error = null;
        nd_hideError();
        nd_setUpdated();
    } catch (e) {
        if (token !== nd.req) return;
        nd.error = e.message;
        nd_showError(e.message);
    }
    nd_renderTable();
}

function nd_reloadTable() { nd.page = 1; return nd_loadTable(); }

function nd_reload() { return Promise.all([nd_loadCards(), nd_loadTable()]); }

/* ── Apply / reset filters ──────────────────────────────────── */
function nd_apply() {
    // Auto-swap From/To if entered backwards
    let from = $nd('ndr-fy-from').value, to = $nd('ndr-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) {
        [from, to] = [to, from];
        $nd('ndr-fy-from').value = from;
        $nd('ndr-fy-to').value = to;
    }
    nd.fyFrom = from;
    nd.fyTo = to;
    nd.search = $nd('ndr-search').value.trim();
    nd.limit = parseInt($nd('ndr-limit').value) || 10;
    nd_reloadTable();
    nd_loadCards();
}

function nd_resetFilters() {
    ['ndr-fy-from', 'ndr-fy-to', 'ndr-search'].forEach(id => { $nd(id).value = ''; });
    $nd('ndr-search-clear').hidden = true;
    $nd('ndr-limit').value = '10';
    nd_apply();
}

/* ── View modal ─────────────────────────────────────────────── */
let nd_viewId = null;   // the record open in the View Details modal — what its Edit button edits

function nd_openOverlay(id) { $nd(id).classList.add('open'); }
function nd_closeOverlay(id) { $nd(id).classList.remove('open'); }

const ND_DOC_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>';

const nd_vrow = (label, valueHtml) => `<div class="ndrv-row"><div class="ndrv-k">${label}</div><div class="ndrv-v">${valueHtml}</div></div>`;
const nd_vsec = (title, innerHtml) => `<div class="ndrv-sec"><h4 class="ndrv-sec-hd">${title}</h4>${innerHtml}</div>`;
const nd_vstat = (label, v) => `<div class="ndrv-stat"><div class="ndrv-stat-l">${label}</div><div class="ndrv-stat-v">${nd_esc(nd_pesoFull(v))}</div></div>`;

async function nd_view(id) {
    window.PagePreloader?.show();
    try {
        const d = (await nd_api(NDR_U.read(id))).data;
        nd_viewId = Number(d.id);
        const type = nd_typeCode(d);
        const has = v => v !== null && v !== undefined && String(v).trim() !== '';
        const text = v => (has(v) ? nd_esc(v) : nd_dash);

        // title: "NDRRMC ID <ref>" and the tracking type as a badge
        $nd('ndr-view-title').innerHTML = `NDRRMC ID <span class="ndrv-ref">${nd_esc(d.reference_id || '#' + d.id)}</span>`
            + (type ? `<span class="ndrv-badge nha-bdg nha-bdg-navy">${nd_esc(type)}</span>` : '');

        let html = `<div class="ndrv-stats">${nd_vstat('Amount', d.amount)}</div>`;

        // the project the record was linked to (the register itself does not list it); the form saves its code and its sub-program's code
        const classification = [
            nd_vrow('Tracking Type', d.tracking_type ? `${nd_esc(d.tracking_type.fund_tracking_code)} <span class="ndrv-muted">— ${nd_esc(d.tracking_type.fund_tracking_name || '')}</span>` : nd_dash),
            nd_vrow('Nature of Fund', d.nature_of_fund ? nd_esc(d.nature_of_fund.name) : nd_dash),
            nd_vrow('Fiscal Year', d.fiscal_year ? 'FY ' + nd_esc(d.fiscal_year) : nd_dash),
            ...(has(d.project_code) ? [nd_vrow('Project Code', `<span class="nha-mono">${nd_esc(d.project_code)}</span>`)] : []),
            ...(has(d.sub_program) ? [nd_vrow('Sub-Program Code', `<span class="nha-mono">${nd_esc(d.sub_program)}</span>`)] : []),
        ];
        html += nd_vsec('Classification', `<div class="ndrv-info">${classification.join('')}</div>`);

        const info = [nd_vrow('Date', has(d.date) ? nd_esc(nd_fmtDate(d.date)) : nd_dash)];
        if (has(d.description)) info.unshift(nd_vrow('Description', `<span style="white-space:pre-line;">${nd_esc(d.description)}</span>`));
        if (has(d.purpose)) info.push(nd_vrow('Purpose', nd_esc(d.purpose)));
        if (has(d.bank_account_no)) info.push(nd_vrow('Bank Account No.', nd_esc(d.bank_account_no)));
        if (d.agency && has(d.agency.name)) info.push(nd_vrow('Agency', nd_esc(d.agency.name)));
        if (has(d.remarks)) info.push(nd_vrow('Remarks', nd_esc(d.remarks)));
        html += nd_vsec('Fund Information', `<div class="ndrv-info">${info.join('')}</div>`);

        const files = (d.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
        if (files.length) {
            html += nd_vsec('Supporting Documents', files.map(f => {
                const meta = f.file_meta || {};
                const url = meta.view_url || (/^https?:\/\//i.test(meta.link || '') ? meta.link : '');
                const name = nd_esc(meta.document_name || 'Document');
                return `<div class="ndrv-doc">${ND_DOC_ICON}${url ? `<a class="nha-tbl-link" href="${nd_esc(url)}" target="_blank" rel="noopener">${name}</a>` : `<span>${name}</span>`}</div>`;
            }).join(''));
        }

        $nd('ndr-view-body').innerHTML = html;
        $nd('ndr-view-body').scrollTop = 0;
        nd_openOverlay('ndr-view-ov');
    } catch (e) {
        nd_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── New / Edit ─────────────────────────────────────────────────
   The form is the modal in form/saro-processing-form.php (included above): window.sarModal.open(null, { type }) for a new entry and
   window.sarModal.open(id) to edit. After a save the form calls window.sr_reload() — that name is fixed by the form — so the cards
   and the table refresh, staying on the current page. */
window.sr_reload = nd_reload;

// Opens the entry form. With an id it EDITS that record; without one it is a NEW NDRRMC record.
async function nd_openForm(id = null) {
    if (!window.sarModal) { nd_toast('The entry form could not be loaded. Please refresh the page.', 'error'); return; }
    try {
        await window.sarModal.open(id, id ? {} : { type: NDR_TYPE });
    } catch (e) {
        console.error('[nd_openForm]', e);
        nd_toast('Could not open the entry form: ' + e.message, 'error');
    }
}

// Edit: from a row's Actions menu, or from the View Details modal (which closes first)
const nd_edit = id => {
    id = Number(id);
    if (!id) return Promise.resolve();   // nothing to edit (no id would open the form for a NEW record)
    nd_closeOverlay('ndr-view-ov');
    return nd_openForm(id);
};

// The "+" in the NDRRMC ID header: a new NDRRMC record
const nd_add = () => nd_openForm();

/* ── Delete ─────────────────────────────────────────────────────
   DELETE /fund_tracking/delete/{id} — a soft delete (the API stamps deleted_at). On success the cards and table refresh, staying on the
   current page — or stepping back one page when the deleted row was the only one on a page that is not the first. */
function nd_findRecord(id) { return nd.rows.find(r => Number(r.id) === id) || null; }

async function nd_delete(id) {
    id = Number(id);
    const rec = nd_findRecord(id);
    const ref = (rec && rec.reference_id) || '#' + id;
    if (!confirm(`Delete NDRRMC record ${ref}? This cannot be undone.`)) return;

    window.PagePreloader?.show();
    try {
        await nd_api(NDR_U.del(id), { method: 'DELETE' });
        nd_toast(`Record ${ref} deleted.`, 'success');
        if (nd.rows.length === 1 && Number(nd.rows[0].id) === id && nd.page > 1) nd.page--;
        await nd_reload();
    } catch (e) {
        nd_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Export ──────────────────────────────────────────────────────
   Has its own Fiscal Year / Amount Unit, independent of the Filters bar and of the table's paging — it walks /fund_tracking/list page by
   page and includes EVERY matching record, once each, as a flat list. Excel-compatible CSV, or a print-ready table for "Save as PDF"
   (no spreadsheet / PDF library is installed in this app). */
function nd_exportOpen() {
    [['ndr-xm-fy-from', 'ndr-fy-from'], ['ndr-xm-fy-to', 'ndr-fy-to']].forEach(([to, from]) => {
        $nd(to).innerHTML = $nd(from).innerHTML;
        $nd(to).value = '';
    });
    $nd('ndr-xm-unit').value = nd.unit;                  // default to the page's current unit
    $nd('ndr-xm-format').value = 'csv';
    nd_openOverlay('ndr-xm-ov');
}

// Walks /fund_tracking/list page by page (no row cap) and returns every record
async function nd_fetchAll(f) {
    const PAGE = 500;
    const rows = [];
    let page = 1, last = 1;
    do {
        const p = nd_listParams(f);
        p.set('page', page);
        p.set('limit', PAGE);
        const json = await nd_api(NDR_U.list + '?' + p);
        rows.push(...(json.data || []));
        last = json.pagination?.last_page ?? 1;
        page++;
    } while (page <= last);
    return rows;
}

const ND_EXPORT_HEAD = ['NDRRMC ID', 'Description', 'Nature of Fund', 'Fiscal Year', 'Amount', 'Date'];
const ND_EXPORT_AMOUNT_COLS = [4];

// One flat line per record — the table's columns. Amount is divided by the chosen unit.
function nd_exportRows(records, unitKey) {
    const unit = NDR_UNITS[unitKey] || NDR_UNITS.full;
    const scale = v => { const s = (parseFloat(v) || 0) / unit.divisor; return Number(s.toFixed(nd_decimals(s))); };
    return records.map(r => [
        r.reference_id || '',
        (r.description || '').trim(),
        r.nature_of_fund?.name || '',
        r.fiscal_year ? 'FY ' + r.fiscal_year : '',
        scale(r.amount),
        r.date ? nd_fmtDate(r.date) : '',
    ]);
}

function nd_download(filename, mime, content) {
    const url = URL.createObjectURL(new Blob([content], { type: mime }));
    const a = Object.assign(document.createElement('a'), { href: url, download: filename });
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function nd_exportHead(unitKey) {
    const unit = NDR_UNITS[unitKey] || NDR_UNITS.full;
    const suffix = unit.suffix ? ', in ' + unit.label.replace(/\s*\(.*\)/, '') : '';
    return ND_EXPORT_HEAD.map((h, i) => (ND_EXPORT_AMOUNT_COLS.includes(i) ? `${h} (PHP${suffix})` : h));
}

function nd_exportCsv(data, unitKey) {
    // a text cell that starts with = + - @ would be run as a formula by Excel — a leading ' makes it plain text
    const cell = v => `"${(typeof v === 'string' && /^[=+\-@\t\r]/.test(v) ? "'" + v : String(v ?? '')).replace(/"/g, '""')}"`;
    const lines = [nd_exportHead(unitKey).map(cell).join(',')].concat(data.map(r => r.map(cell).join(',')));
    // BOM so Excel opens it as UTF-8
    nd_download('NDRRMC_Registry_' + new Date().toISOString().slice(0, 10) + '.csv', 'text/csv;charset=utf-8', String.fromCharCode(0xFEFF) + lines.join('\r\n'));
}

function nd_exportPdf(data, unitKey, subtitle) {
    const head = nd_exportHead(unitKey).map((h, i) => `<th${ND_EXPORT_AMOUNT_COLS.includes(i) ? ' class="r"' : ''}>${nd_esc(h)}</th>`).join('');
    const body = data.map(r => '<tr>' + r.map((v, i) => ND_EXPORT_AMOUNT_COLS.includes(i)
        ? `<td class="r">${nd_esc(Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: nd_decimals(Number(v)) }))}</td>`
        : `<td>${nd_esc(v)}</td>`).join('') + '</tr>').join('');

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>NDRRMC Registry</title><style>
        body{font:9px 'IBM Plex Sans',Arial,sans-serif;color:#1A1B21;margin:0}
        h1{font-size:15px;margin:0 0 2px;color:#000E3E} p{margin:0 0 10px;color:#62657E;font-size:10px}
        table{border-collapse:collapse;width:100%} th{background:#000E3E;color:#fff;text-align:left;padding:5px 6px;font-size:8.5px}
        td{padding:4px 6px;border-bottom:1px solid #E4ECF2;vertical-align:top} th.r,td.r{text-align:right;white-space:nowrap}
        tr{page-break-inside:avoid} thead{display:table-header-group} @page{size:A4 landscape;margin:10mm}
    </style></head><body><h1>NDRRMC Registry — National Housing Authority</h1><p>${nd_esc(subtitle)}</p>
    <table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></body></html>`;

    // A hidden iframe, not a popup, so a popup blocker can't swallow it
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    frame.onload = () => {
        frame.contentWindow.focus();
        frame.contentWindow.onafterprint = () => frame.remove();
        frame.contentWindow.print();
        setTimeout(() => frame.remove(), 60000);
    };
    frame.srcdoc = html;
    document.body.appendChild(frame);
}

async function nd_exportSubmit() {
    const format = $nd('ndr-xm-format').value === 'pdf' ? 'pdf' : 'csv';
    const unitKey = $nd('ndr-xm-unit').value;
    let from = $nd('ndr-xm-fy-from').value, to = $nd('ndr-xm-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) [from, to] = [to, from];
    const f = { fyFrom: from, fyTo: to, search: '' };

    const parts = [];
    if (from || to) parts.push('Fiscal Year: ' + (from || 'Start') + ' – ' + (to || 'Latest'));
    parts.push('Tracking Type: ' + NDR_TYPE);
    const subtitle = parts.join('  |  ');

    const btn = $nd('ndr-xm-submit');
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Exporting…';
    try {
        const records = await nd_fetchAll(f);
        if (!records.length) { nd_toast('No NDRRMC records match the selected filters.', 'warning'); return; }
        const data = nd_exportRows(records, unitKey);
        format === 'pdf' ? nd_exportPdf(data, unitKey, subtitle) : nd_exportCsv(data, unitKey);
        nd_closeOverlay('ndr-xm-ov');
    } catch (e) {
        console.error('[nd_exportSubmit]', e);
        nd_toast('Export failed: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = label;
    }
}

/* ── Events ─────────────────────────────────────────────────── */
function nd_bind() {
    $nd('ndr-refresh').addEventListener('click', async () => {
        const btn = $nd('ndr-refresh');
        btn.classList.add('loading');
        try { await Promise.all([nd_reload(), nd_checkType()]); } finally { btn.classList.remove('loading'); }
    });
    $nd('ndr-add').addEventListener('click', nd_add);
    $nd('ndr-export-open').addEventListener('click', nd_exportOpen);

    $nd('ndr-apply').addEventListener('click', nd_apply);
    $nd('ndr-reset').addEventListener('click', nd_resetFilters);
    ['ndr-fy-from', 'ndr-fy-to', 'ndr-limit'].forEach(id => $nd(id).addEventListener('change', nd_apply));
    $nd('ndr-unit').addEventListener('change', e => nd_setUnit(e.target.value));

    const search = $nd('ndr-search'), clear = $nd('ndr-search-clear');
    search.addEventListener('input', () => {
        clear.hidden = !search.value;
        clearTimeout(nd.searchTimer);
        nd.searchTimer = setTimeout(nd_apply, 400);
    });
    clear.addEventListener('click', () => { search.value = ''; clear.hidden = true; search.focus(); nd_apply(); });

    $nd('ndr-view-close').addEventListener('click', () => nd_closeOverlay('ndr-view-ov'));
    $nd('ndr-view-done').addEventListener('click', () => nd_closeOverlay('ndr-view-ov'));
    $nd('ndr-view-edit').addEventListener('click', () => nd_edit(nd_viewId));

    $nd('ndr-xm-close').addEventListener('click', () => nd_closeOverlay('ndr-xm-ov'));
    $nd('ndr-xm-cancel').addEventListener('click', () => nd_closeOverlay('ndr-xm-ov'));
    $nd('ndr-xm-submit').addEventListener('click', nd_exportSubmit);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { nd_closeMenus(); ['ndr-view-ov', 'ndr-xm-ov'].forEach(nd_closeOverlay); }
    });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
async function nd_boot() {
    nd_bind();
    nd_loadTable();
    nd_loadCards();
    await Promise.all([nd_loadYears(), nd_checkType()]);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', nd_boot);
} else {
    nd_boot();
}
</script>
