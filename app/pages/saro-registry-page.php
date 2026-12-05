<?php

namespace PHPMaker2024\FIMS;

/**
 * saro-registry-page.php — "SARO / NCA Tracking": the register of every SARO and NCA of fims.fund_tracking
 * (SRS 1.2.1 — Fund Sourcing Division, Financial Management Department).
 *
 * Ported from the FMD app's FP-FS/saro-processing-page.php to FIMS, in the same shape as budget-prop-page.php and
 * supplemental-funds-page.php: the shared nha-fims.css look, one "Actions" dropdown per row, modals instead of
 * separate pages. What stays from the FMD page is the filters, summary cards, Amount Unit and Export around the table.
 *
 * One tree table: each SARO is a parent row that expands into the NCAs released under it (same columns, indented); an NCA with no SARO
 * is a top-level row of its own. The columns run Date → Amount → NCA Received → Unreleased (a SARO's amount less its NCAs): a SARO's
 * amount is under Amount, an NCA's under NCA Received. The
 * Tracking Type filter (All Types / SARO / NCA) narrows the table — NCA lists the NCA records flat. There is no "New Entry" button: the
 * "+" in the SARO ID header opens the entry form for a new SARO, connected to nothing, and the "+" beside a SARO's NCA Received
 * amount opens it for a new NCA with that SARO already picked.
 * Data comes from the FIMS API only:
 *   /fund_tracking/list  /fund_tracking/read/{id}  /fund_tracking/fund_sourcing_determination   (fims.fund_tracking)
 *   /fiscal_year/all  /fund-tracking-type/all
 *
 * What belongs here: only SARO and NCA records (never a Trust Fund or an OR), and never a record whose Nature of Fund is
 * SUPPLEMENTAL — those are listed on supplemental-funds-page.php. The list and the summary cards ask the API for exactly
 * that (type=SARO&type=NCA, exclude_nature_of_fund=SUPPLEMENTAL), so totals and paging stay exact; a record with no
 * nature of fund still shows. The entry form is held to the same rule (see the include below).
 *
 * RFAs charged to a SARO: an RFA that has this SARO picked on its form takes its amount out of it once the RFA has had its LAST approval (status Approved) — picking the SARO on a Draft /
 * under-review RFA deducts nothing — and the SARO's own Amount is never rewritten. It is recorded in the SARO's
 * ledger, fims.saro_transaction ("01 - table/59", SaroTransactionService: a CHARGE when the RFA is approved, an ADJUSTMENT when the approved RFA's amount changes, a REVERSAL when the SARO is taken
 * off or the RFA is deleted), and the API works two figures out of it on every SARO row — `rfa_charged` and `saro_balance` (= amount − rfa_charged). They are the last two columns,
 * RFA Charged and Balance, and View Details lists the SARO's transactions, each with the balance after it. Unreleased is a different figure (the SARO's amount less its NCAs, the cash
 * released); the two are independent.
 *
 * The register does not list a record's sub_program, so it has no Program filter and no Program / Sub-Program column. Its Unreleased figure is worked
 * out here from a SARO's NCAs — fims.fund_tracking also has an `unreleased` column again ("03 - alter_table/47"), the same balance saved by the API on each SARO, which this page does not read.
 * Its Date is typed in on the entry form (Fiscal Year too — both are manual).
 * The SARO ID and Description columns are fims.fund_tracking.reference_id and .description (renamed from reference_number and name by
 * "03 - alter_table/45").
 *
 * The entry / edit form is the "SARO processing form" modal in form/saro-processing-form.php (included below):
 * window.sarModal.open(id?, { type }). An NCA is its own entry (choose NCA, then the SARO it was released under). After a save
 * the form calls window.sr_reload(), which this page defines.
 * View Details opens a modal of this page, built from /fund_tracking/read/{id} (a SARO lists its NCA releases).
 * Delete (last item of the row's Actions menu) asks first, then calls DELETE /fund_tracking/delete/{id}.
 */
@session_start();
$_sr_api = Config('API.FIMS_URL');
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    #sr-root { --sr-amt-scale: .85; --sr-line: color-mix(in srgb, var(--afims-success, #11A752) 50%, transparent); }

    /* ── Summary cards: grow with the amount instead of clipping it ── */
    #sr-root .nha-summary { display: flex; flex-wrap: wrap; gap: 14px; }
    #sr-root .nha-summary > .nha-sc { flex: 1 1 210px; min-width: 210px; }
    #sr-root .nha-sc-val { white-space: nowrap; }
    #sr-root .sr-amt-val { zoom: var(--sr-amt-scale, 1); }

    #sr-root .sr-range { display: flex; align-items: center; gap: 6px; }
    #sr-root .sr-range .nha-filter-select { width: 100px; }
    #sr-root .sr-fy-group { flex: 0 0 auto; max-width: none; }   /* two selects need more than nha-filter-group-lg's 200px */
    /* Widths come from these page classes alone (not the shared -md / -lg caps of 180 / 200px): Amount Unit's longest option,
       "Centavos (Full Amount)", is wider than 180px in IBM Plex Sans.
       PHPMaker's generated FIMS.css gives EVERY input[type=text]:not([size]) `min-width: 250px`, which a plain class selector cannot
       beat — hence the id-scoped rule below that lets the search box shrink to its group. */
    #sr-root .nha-filter-search-wrap { min-width: 0; }
    #sr-root .nha-filter-input { min-width: 0; max-width: 100%; }
    #sr-root .sr-unit-group { flex: 0 1 240px; min-width: 200px; }
    #sr-root .sr-unit-group .nha-filter-select { min-width: 0; text-overflow: ellipsis; }

    /* ── Tree table: a SARO is the strong parent row, the NCAs released under it the recessed rows below it ── */
    #sr-root .sr-tbl { min-width: 1440px; }
    #sr-root .sr-tbl .sr-num { font-family: 'IBM Plex Mono', monospace; text-align: right; white-space: nowrap; }
    #sr-root .sr-amt { font-size: calc(1em * var(--sr-amt-scale, 1)); white-space: nowrap; }
    /* Description is long text: the table shows its first lines (the whole text is the tooltip and is in View Details) */
    #sr-root .sr-desc { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; max-width: 340px;
        font-size: 12px; white-space: normal; overflow-wrap: anywhere; }
    #sr-root .sr-empty { text-align: center; color: var(--afims-text-disabled, #A9AAB8); padding: 32px; font-size: 13px; }

    /* Each row sets --sr-row-bg; its cells paint it. The Actions cell is sticky (below), so it needs the same
       opaque colour as its row — a variable keeps that in one place for every row state. */
    #sr-root .sr-parent { --sr-row-bg: var(--afims-surface, #FFFFFF); }
    #sr-root .sr-parent > td, #sr-root .sr-child > td { background: var(--sr-row-bg); }
    #sr-root .sr-parent.has-kids { cursor: pointer; }
    #sr-root .sr-parent:hover { --sr-row-bg: var(--afims-surface-subtle, #F4F7FA); }

    /* Actions stay reachable at the right edge while the wide table scrolls sideways */
    #sr-root .sr-tbl thead th:last-child { position: sticky; right: 0; z-index: 3; background: var(--afims-heading-fill, #000E3E); }
    #sr-root .sr-parent > td:last-child, #sr-root .sr-child > td:last-child { position: sticky; right: 0; z-index: 2; box-shadow: -10px 0 10px -10px rgba(15, 32, 69, .28); }

    /* ── Actions dropdown (the same menu as budget-prop-page.php / supplemental-funds-page.php) ──────────────────────
       The menu is `position: fixed`, so the table's own overflow never clips it — but it sits inside the sticky Actions
       cell, which is a stacking context of its own. Every row's cell has the same z-index, so the cells of the rows BELOW
       would paint over the open menu: the cell that owns it is lifted above them while it is open. */
    #sr-root .nha-tools-menu { position: relative; display: inline-block; }
    #sr-root .nha-menu-trigger { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 6px;
        font-size: 11px; font-weight: 600; cursor: pointer; border: 1px solid var(--afims-border, #E4ECF2);
        background: var(--afims-surface, #FFFFFF); color: var(--afims-text, #1A1B21); white-space: nowrap;
        font-family: 'IBM Plex Sans', sans-serif; transition: all .15s; }
    #sr-root .nha-menu-trigger:hover, #sr-root .nha-menu-trigger[aria-expanded="true"] { background: var(--afims-surface-subtle, #F4F7FA); border-color: var(--afims-text-disabled, #A9AAB8); }
    #sr-root .nha-menu-trigger svg { width: 12px; height: 12px; flex-shrink: 0; }
    #sr-root .nha-tools-dropdown { display: none; position: fixed; min-width: 170px; background: var(--afims-surface, #FFFFFF);
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
        z-index: 9999; padding: 4px 0; text-align: left; }
    #sr-root .nha-tools-dropdown.open { display: block; }
    #sr-root .nha-menu-item { display: flex; align-items: center; gap: 8px; padding: 8px 12px; font-size: 12px; font-weight: 500;
        color: var(--afims-text, #1A1B21); text-decoration: none; white-space: nowrap; cursor: pointer;
        border: none; background: none; width: 100%; text-align: left; transition: background .1s; font-family: 'IBM Plex Sans', sans-serif; }
    #sr-root .nha-menu-item:hover, #sr-root .nha-menu-item:focus-visible { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-heading-fill, #000E3E); outline: none; }
    #sr-root .nha-menu-item svg { width: 13px; height: 13px; flex-shrink: 0; opacity: .7; }
    #sr-root .nha-menu-divider { border-top: 1px solid var(--afims-border, #E4ECF2); margin: 3px 0; }
    #sr-root .nha-menu-item.danger { color: var(--afims-danger, #DC3545); }
    #sr-root .nha-menu-item.danger:hover, #sr-root .nha-menu-item.danger:focus-visible { background: var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }
    /* Dark mode (SARO and NCA tabs share this menu): hover/focus text was the navy fill colour (navy on dark), the trigger was
       dim, and Delete's hover was a light-pink block */
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-trigger { color: #FFFFFF; background: #3861BC; border-color: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-trigger:hover,
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-trigger[aria-expanded="true"] { background: #2E59B8; border-color: #2E59B8; }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-tools-dropdown { background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270); box-shadow: 0 8px 24px rgba(0,0,0,.45); }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item { color: var(--afims-text, #E4ECF2); }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item svg { opacity: .85; }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item:hover,
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item:focus-visible { color: #FFFFFF; background: var(--afims-primary-soft, #0F2456); }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item.danger { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item.danger:hover,
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-item.danger:focus-visible { color: #FCA5A5; background: rgba(220,53,69,.18); }
    html.afims-dark[data-bs-theme="dark"] #sr-root .nha-menu-divider { border-top-color: var(--afims-border-strong, #4A5270); }
    #sr-root .sr-tbl .sr-parent > td.sr-menu-open, #sr-root .sr-tbl .sr-child > td.sr-menu-open { z-index: 30; }

    /* parent: the STRONG row — bolder type; opened, a deeper blue band, a blue left rail and a stem down to its NCAs */
    #sr-root .sr-parent > td:first-child { vertical-align: top; white-space: nowrap; }
    #sr-root .sr-parent .sr-ref { font-size: 13px; font-weight: 700; }
    #sr-root .sr-parent.expanded { --sr-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 90%, var(--afims-primary, #0035A9)); }
    #sr-root .sr-parent.expanded > td { border-bottom: none; }
    #sr-root .sr-parent.expanded:hover { --sr-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 80%, var(--afims-primary, #0035A9)); }
    #sr-root .sr-parent.expanded > td:first-child { position: relative; box-shadow: inset 4px 0 0 var(--afims-primary, #0035A9); }
    #sr-root .sr-parent.expanded > td:first-child::after { content: ''; position: absolute; left: 26px; top: 34px; bottom: -1px; width: 2px; background: var(--sr-line); }

    #sr-root .sr-ref-line { display: flex; align-items: center; }
    #sr-root .sr-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 5px; padding-left: 28px; }
    #sr-root .sr-caret { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; margin-right: 6px;
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; background: var(--afims-surface, #FFFFFF); color: var(--afims-heading, #000E3E);
        transition: background .15s, color .15s, border-color .15s; }
    #sr-root .sr-caret svg { width: 12px; height: 12px; transition: transform .15s; }
    #sr-root .sr-caret.none { visibility: hidden; }
    #sr-root .sr-parent.has-kids:hover .sr-caret { border-color: var(--afims-heading, #000E3E); }
    #sr-root .sr-parent.expanded .sr-caret { background: var(--afims-heading-fill, #000E3E); border-color: var(--afims-primary, #0035A9); color: var(--afims-pure-white, #FFFFFF); }
    #sr-root .sr-parent.expanded .sr-caret svg { transform: rotate(90deg); }

    /* children: the LIGHTER rows — smaller type, a green rail, a tree connector (│ └) from the parent's chevron, dashed
       row lines and a solid closing line after the last one */
    #sr-root .sr-child { --sr-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 14%, var(--afims-surface, #FFFFFF)); }
    #sr-root .sr-child > td { border-bottom: 1px dashed var(--afims-border, #E4ECF2); font-size: 12px; }
    #sr-root .sr-child:hover { --sr-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 34%, var(--afims-surface, #FFFFFF)); }
    #sr-root .sr-child.last > td { border-bottom: 2px solid var(--afims-border-strong, #C5CEDA); }
    #sr-root .sr-child > td:first-child { position: relative; white-space: nowrap; box-shadow: inset 3px 0 0 var(--afims-success, #11A752); }
    #sr-root .sr-child > td:first-child::before { content: ''; position: absolute; left: 26px; top: 0; bottom: -1px; width: 2px; background: var(--sr-line); }
    #sr-root .sr-child.last > td:first-child::before { bottom: 50%; }
    #sr-root .sr-child > td:first-child::after { content: ''; position: absolute; left: 26px; top: 50%; width: 16px; height: 2px; background: var(--sr-line); }
    #sr-root .sr-child-ref { padding-left: 40px; }
    #sr-root .sr-child-ref .sr-tags { padding-left: 0; }
    #sr-root .sr-child .sr-ref { font-size: 12px; font-weight: 600; }

    /* the "+" in the SARO ID header: a new SARO, connected to nothing. The header is navy, so it is an outlined light circle that
       fills on hover. */
    #sr-root .sr-th-add { display: inline-flex; align-items: center; gap: 8px; }
    #sr-root .sr-th-plus { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 20px; height: 20px; padding: 0;
        border-radius: 50%; cursor: pointer; border: 1px solid rgba(255, 255, 255, .75); background: transparent; color: var(--afims-pure-white, #FFFFFF);
        transition: background .15s, color .15s, box-shadow .15s; }
    #sr-root .sr-th-plus svg { width: 11px; height: 11px; }
    #sr-root .sr-th-plus:hover, #sr-root .sr-th-plus:focus-visible { background: var(--afims-pure-white, #FFFFFF); color: var(--afims-heading-fill, #000E3E); outline: none;
        box-shadow: 0 0 0 3px rgba(255, 255, 255, .28); }

    /* the "+" beside a SARO's NCA Received amount: files a new NCA under that SARO */
    #sr-root .sr-nca-cell { display: inline-flex; align-items: center; justify-content: flex-end; gap: 8px; }
    #sr-root .sr-add-nca { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; padding: 0;
        border-radius: 50%; cursor: pointer; border: 1px solid var(--afims-success, #11A752); background: var(--afims-surface, #FFFFFF);
        color: var(--afims-success, #11A752); transition: background .15s, color .15s, box-shadow .15s; }
    #sr-root .sr-add-nca svg { width: 12px; height: 12px; }
    #sr-root .sr-add-nca:hover:not(:disabled), #sr-root .sr-add-nca:focus-visible:not(:disabled) {
        background: var(--afims-success, #11A752); color: var(--afims-pure-white, #FFFFFF); outline: none; box-shadow: 0 0 0 3px color-mix(in srgb, var(--afims-success, #11A752) 22%, transparent); }
    #sr-root .sr-add-nca:disabled { cursor: not-allowed; opacity: .4; border-color: var(--afims-border, #E4ECF2); color: var(--afims-text-disabled, #A9AAB8); }

    #sr-root .sr-tag { display: inline-flex; align-items: center; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; white-space: nowrap; }
    #sr-root .sr-tag-parent { background: var(--afims-primary-text, #0035A9); color: var(--afims-surface, #FFFFFF); letter-spacing: .04em; }
    #sr-root .sr-tag-count { background: var(--afims-surface, #FFFFFF); color: var(--afims-success-hover, #0C7539); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--afims-success, #11A752) 45%, transparent); }
    #sr-root .sr-tag-child { background: var(--afims-success-soft, #DBF2E5); color: var(--afims-success-hover, #0C7539); }
    #sr-root .sr-tag-none { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); }

    /* ── Modals (shared .nha-overlay / .nha-modal) ── */
    #sr-root .sr-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }

    /* ── View Details modal — the look of the Budget Preview modal (readone/budget-preview-readone.php): the SARO ID in the
       title, bordered info cards of label / value rows ── */
    #sr-root .srv-ref { margin-left: 8px; font-family: var(--mono); font-weight: 600; letter-spacing: .02em;
        color: color-mix(in srgb, var(--afims-primary, #0035A9) 40%, #FFFFFF); }
    #sr-root .srv-badge { margin-left: 12px; vertical-align: 1px; }
    #sr-root .srv-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 20px; }
    #sr-root .srv-stat { padding: 12px 16px; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-left: 3px solid var(--afims-primary, #0035A9); border-radius: 12px; }
    #sr-root .srv-stat-l { font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #sr-root .srv-stat-v { margin-top: 5px; font: 700 17px/1.2 var(--mono); color: var(--afims-heading, #000E3E); white-space: nowrap; }
    #sr-root .srv-sec { margin-bottom: 20px; }
    #sr-root .srv-sec:last-child { margin-bottom: 0; }
    #sr-root .srv-sec-hd { margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #sr-root .srv-info { display: grid; gap: 9px; padding: 15px 18px; background: var(--surf); border: 1px solid var(--bdr); border-radius: 12px; }
    #sr-root .srv-row { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 12px; align-items: baseline; font-size: 13px; }
    #sr-root .srv-k { font-weight: 600; color: var(--sec); }
    #sr-root .srv-v { color: var(--txt); overflow-wrap: anywhere; }
    #sr-root .srv-muted { color: var(--subtle); }
    #sr-root .srv-doc { display: flex; align-items: center; gap: 10px; padding: 9px 12px; margin-bottom: 6px; font-size: 13px;
        background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-radius: 10px; }
    #sr-root .srv-doc svg { width: 16px; height: 16px; flex-shrink: 0; color: var(--afims-primary, #0035A9); }
    #sr-root .srv-doc a, #sr-root .srv-doc span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    /* the NCA releases of a SARO, as a small table */
    #sr-root .srv-nca-wrap { overflow-x: auto; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-radius: 12px; }
    #sr-root .srv-nca { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    #sr-root .srv-nca th { padding: 8px 12px; text-align: left; white-space: nowrap; font-size: 10.5px; font-weight: 700; letter-spacing: .05em;
        text-transform: uppercase; color: var(--sec); background: var(--surf); border-bottom: 1px solid var(--bdr); }
    #sr-root .srv-nca td { padding: 9px 12px; border-bottom: 1px solid var(--bdr); }
    #sr-root .srv-nca tr:last-child td { border-bottom: none; }
    #sr-root .srv-nca .r { text-align: right; white-space: nowrap; font-family: var(--mono); }
    @media (max-width: 640px) { #sr-root .srv-row { grid-template-columns: 1fr; gap: 2px; } }

</style>

<div id="sr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">SARO / NCA Tracking</h1>
            <p class="app-page-subtitle">Special Allotment Release Order — Fund Tracking &amp; Monitoring</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="sr-export-open" type="button" class="nha-btn-hdr" title="Export">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Export
            </button>
            <span class="nha-hdr-upd" id="sr-updated">—</span>
        </div>
    </div>

    <!-- Error banner -->
    <div id="sr-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sr-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group sr-fy-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <div class="sr-range">
                    <select id="sr-fy-from" class="nha-filter-select"><option value="">From</option></select>
                    <span class="nha-text-muted">–</span>
                    <select id="sr-fy-to" class="nha-filter-select"><option value="">To</option></select>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label">Tracking Type</label>
                <select id="sr-type" class="nha-filter-select"><option value="">All Types</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">SARO ID</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="sr-search" class="nha-filter-input" placeholder="Filter by SARO ID…">
                    <button class="nha-filter-clear-btn" id="sr-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-sm">
                <label class="nha-filter-label">Per Page</label>
                <select id="sr-limit" class="nha-filter-select">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                </select>
            </div>
            <div class="nha-filter-group sr-unit-group">
                <label class="nha-filter-label">Amount Unit</label>
                <select id="sr-unit" class="nha-filter-select">
                    <option value="full">Centavos (Full Amount)</option>
                    <option value="thousand">Thousands (K)</option>
                    <option value="million">Millions (M)</option>
                    <option value="billion">Billions (B)</option>
                    <option value="trillion">Trillions (T)</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="sr-apply" type="button" class="nha-btn nha-btn-primary nha-btn-sm">Apply</button>
                <button id="sr-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary" id="sr-cards">
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Records</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">SARO + NCA entries</p></div>
        <div class="nha-sc nha-sc-blue"><div class="nha-sc-top"><div><div class="nha-sc-label">Total SARO</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
        <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Total NCA</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl sr-tbl">
                <thead>
                    <tr>
                        <th style="min-width:210px;">
                            <span class="sr-th-add">SARO ID
                                <!-- icon only: a new SARO that is not connected to anything (sr_addSaro) -->
                                <button type="button" id="sr-add-saro" class="sr-th-plus no-print" title="New SARO" aria-label="New SARO"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg></button>
                            </span>
                        </th>
                        <th style="min-width:240px;">Description</th>
                        <th>Nature of Fund</th>
                        <th>Fiscal Year</th>
                        <th>Date</th>
                        <th style="text-align:right;">Amount (₱)</th>
                        <th style="text-align:right;">NCA Received (₱)</th>
                        <th style="text-align:right;" title="What is left of a SARO: its amount less the NCAs released under it">Unreleased (₱)</th>
                        <th style="text-align:right;" title="What the RFAs that have this SARO picked have taken off it — the total of its SARO transactions. The SARO's own Amount is never changed">RFA Charged (₱)</th>
                        <th style="text-align:right;" title="What is left of a SARO after the RFAs charged to it: its amount less RFA Charged">Balance (₱)</th>
                        <th class="no-print" style="text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody id="sr-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info">Showing <strong><span id="sr-from">0</span>–<span id="sr-to">0</span></strong> of <strong><span id="sr-total">0</span></strong> records — click a row with a chevron to expand its NCAs</span>
            <div id="sr-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══════════════ VIEW MODAL ══════════════ -->
    <div id="sr-view-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="sr-view-title">SARO / NCA Record</h3>
                <button type="button" class="nha-modal-close" id="sr-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="sr-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="sr-view-done">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="sr-view-edit">Edit</button>
            </div>
        </div>
    </div>

    <?php
    // The entry / edit form is the "SARO processing form", a modal in its own file. It opens with window.sarModal.open(id?)
    // and calls window.sr_reload() (defined below) after a save. This register only holds SAROs and NCAs, so those are
    // the two tracking types the form offers (an OR belongs to a Trust Fund, a Supplemental record to its own page).
    // $sarExcludeNatures: SUPPLEMENTAL is not offered as a Nature of Fund here — a record saved with it would vanish from this
    // register at once. $sarParentTypes: the Parent Fund search only offers SAROs and NCAs, never a Trust Fund or an OR (nor,
    // by the exclusion above, a Supplemental record).
    $sarAllowedTypes = ['SARO', 'NCA'];
    $sarExcludeNatures = ['SUPPLEMENTAL'];
    $sarParentTypes = ['SARO', 'NCA'];
    // $sarTypeFirst: the form starts by asking what is being added — a SARO, or an NCA released under one (a new entry starts as the
    // Tracking Type filter's type, or a SARO when that is "All Types")
    $sarTypeFirst = true;
    include __DIR__ . '/form/saro-processing-form.php';
    ?>

    <!-- ══════════════ EXPORT MODAL ══════════════ -->
    <div id="sr-xm-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Export SARO / NCA Tracking</h3>
                <button type="button" class="nha-modal-close" id="sr-xm-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p class="sr-hint" style="margin:0 0 14px;">All matching records are exported, not just the current page.</p>
                <div class="nha-fg">
                    <label>Fiscal Year</label>
                    <div class="sr-range">
                        <select id="sr-xm-fy-from"><option value="">From</option></select>
                        <span class="nha-text-muted">–</span>
                        <select id="sr-xm-fy-to"><option value="">To</option></select>
                    </div>
                </div>
                <div class="nha-fg">
                    <label for="sr-xm-type">Tracking Type</label>
                    <select id="sr-xm-type"><option value="">All Types</option></select>
                </div>
                <div class="nha-fg">
                    <label for="sr-xm-unit">Amount Unit</label>
                    <select id="sr-xm-unit">
                        <option value="full">Centavos (Full Amount)</option>
                        <option value="thousand">Thousands (K)</option>
                        <option value="million">Millions (M)</option>
                        <option value="billion">Billions (B)</option>
                        <option value="trillion">Trillions (T)</option>
                    </select>
                </div>
                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="sr-xm-format">Export As</label>
                    <select id="sr-xm-format">
                        <option value="csv">Excel-compatible (.csv)</option>
                        <option value="pdf">PDF (opens the print dialog — Save as PDF)</option>
                    </select>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="sr-xm-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="sr-xm-submit">Export</button>
            </div>
        </div>
    </div>

</div><!-- /#sr-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   SARO / NCA TRACKING   prefix: sr_
   SRS 1.2.1 | Fund Sourcing Division | API-driven
═══════════════════════════════════════════════════════════════ */

const SR_API = <?= json_encode($_sr_api) ?>;
const SR_U = {
    list:     SR_API + '/fund_tracking/list',
    read:     id => SR_API + '/fund_tracking/read/' + encodeURIComponent(id),
    del:      id => SR_API + '/fund_tracking/delete/' + encodeURIComponent(id),
    summary:  SR_API + '/fund_tracking/fund_sourcing_determination',
    years:    SR_API + '/fiscal_year/all',
    types:    SR_API + '/fund-tracking-type/all',
};

// This register holds SAROs and NCAs only — every request is locked to these two tracking types (a Trust Fund and an OR are
// never asked for) …
const SR_ALLOWED_TYPES = ['SARO', 'NCA'];
// … and never a record of this nature of fund: Supplemental Funds have their own page. Sent as exclude_nature_of_fund.
const SR_EXCLUDE_NATURE = 'SUPPLEMENTAL';
// The "+" beside a SARO's NCA Received amount (files an NCA under that SARO) is drawn only for a SARO that has a Journal Entry Voucher
// connected to it (see sr_hasJev / sr_addNcaButton).

const $sr = id => document.getElementById(id);
const sr_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── State ──────────────────────────────────────────────────── */
const sr = {
    fyFrom: '', fyTo: '', type: '', search: '',   // type: '' = All Types, or 'SARO' / 'NCA' (the Tracking Type filter)
    typeCodes: [],            // the tracking types the database defines among the allowed ones (the Export's Tracking Type offers them too)
    page: 1, limit: 10,
    total: 0,                 // top-level rows matching the filters
    rows: [],                 // this page's rows, each with its `children` (the NCAs released under a SARO)
    loaded: false, error: null,
    req: 0,                   // bumped per request so a stale response never overwrites a newer one
    cardsReq: 0,
    expanded: new Set(),      // ids of the rows currently expanded
    cards: null,              // last summary, kept so an Amount Unit change needn't refetch
    unit: 'full',
    searchTimer: null,
};

/* ── API helpers ────────────────────────────────────────────── */
async function sr_api(url, opts = {}) {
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

function sr_toast(msg, type = 'info') {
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
    t.innerHTML = `<div style="flex:1"><span>${sr_esc(msg)}</span></div><button type="button" style="border:none;background:none;cursor:pointer;color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;padding:0 2px;flex-shrink:0">&times;</button>`;
    t.querySelector('button').addEventListener('click', () => t.remove());
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4500);
}

function sr_showError(msg) { $sr('sr-error').style.display = 'flex'; $sr('sr-error-msg').textContent = msg; }
function sr_hideError() { $sr('sr-error').style.display = 'none'; }
function sr_setUpdated() {
    $sr('sr-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' });
}

/* ── Amount Unit — display-scale for every peso amount on the page (cards + table).
      A pure display preference: it never changes what is fetched, so switching it
      re-renders from the data already loaded. ───────────────── */
const SR_UNITS = {
    full:     { divisor: 1,             suffix: '',  label: 'Centavos (Full Amount)', scale: 0.85 },
    thousand: { divisor: 1000,          suffix: 'K', label: 'Thousands (K)',          scale: 0.9 },
    million:  { divisor: 1000000,       suffix: 'M', label: 'Millions (M)' },
    billion:  { divisor: 1000000000,    suffix: 'B', label: 'Billions (B)' },
    trillion: { divisor: 1000000000000, suffix: 'T', label: 'Trillions (T)' },
};

// A scaled value under 1 (e.g. ₱2,000,000 shown in Billions = 0.002) would round to "0.00" and look
// like an actually-zero amount — widen the fraction digits just enough to show two significant digits.
function sr_decimals(scaled) {
    const abs = Math.abs(scaled);
    if (abs === 0 || abs >= 1) return 2;
    return Math.min(8, Math.max(2, Math.ceil(-Math.log10(abs)) + 1));
}

function sr_peso(v, unitKey = sr.unit) {
    const unit = SR_UNITS[unitKey] || SR_UNITS.full;
    const scaled = (parseFloat(v) || 0) / unit.divisor;
    return '₱ ' + scaled.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: sr_decimals(scaled) }) + unit.suffix;
}

function sr_pesoFull(v) {
    return '₱ ' + (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function sr_setUnit(key) {
    if (!SR_UNITS[key]) return;
    sr.unit = key;
    $sr('sr-root').style.setProperty('--sr-amt-scale', SR_UNITS[key].scale || 1);
    sr_renderCards(sr.cards);
    sr_renderTable();
}

function sr_fmtDate(s) {
    if (!s) return '—';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s));
    const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(s);
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}

/* ── Record accessors (fims.fund_tracking row shape) ─────────── */
const sr_kids = r => (Array.isArray(r.children) ? r.children : []);
const sr_typeCode = r => String(r.tracking_type?.fund_tracking_code || '').trim().toUpperCase();
const sr_parentOf = r => (Array.isArray(r.parent) && r.parent.length ? r.parent[0] : null);
// Whether a record belongs on this register (see SR_ALLOWED_TYPES / SR_EXCLUDE_NATURE). The API already keeps the others out of
// the list and the cards; this is for what arrives some other way — the children inside a record's View Details.
const sr_belongs = r => SR_ALLOWED_TYPES.includes(sr_typeCode(r))
    && String(r.nature_of_fund?.name || '').trim().toUpperCase() !== SR_EXCLUDE_NATURE;
const sr_sum = list => list.reduce((s, c) => s + (parseFloat(c.amount) || 0), 0);

/* ── Summary cards ───────────────────────────────────────────────
   From /fund_tracking/fund_sourcing_determination — an aggregate by tracking type, not the paginated table data, so
   the totals cover EVERY matching SARO / NCA record, not just the page on screen — except Supplemental ones
   (exclude_nature_of_fund). It follows the Fiscal Year range; Tracking Type and the SARO ID search narrow the table only. */
function sr_renderCards(gf) {
    gf = gf || {};
    const nSaro = gf.saro_record_count || 0, nNca = gf.nca_record_count || 0;
    const card = (cls, label, valueHtml, sub) =>
        `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${label}</div>${valueHtml}</div></div>${sub}</div>`;
    const cnt = n => `<div class="nha-sc-val">${Number(n || 0).toLocaleString()}</div>`;
    const amt = v => `<div class="nha-sc-val sr-amt-val" title="${sr_esc(sr_pesoFull(v))}">${sr_esc(sr_peso(v))}</div>`;
    const sub = text => `<p class="nha-kpi-sub">${text}</p>`;

    $sr('sr-cards').innerHTML =
        card('nha-sc-navy', 'Total Records', cnt(nSaro + nNca), sub('SARO + NCA entries')) +
        card('nha-sc-blue', 'Total SARO', amt(gf.saro_allocation), sub(nSaro.toLocaleString() + ' SARO entries')) +
        card('nha-sc-green', 'Total NCA', amt(gf.nca_received), sub(nNca.toLocaleString() + ' NCA entries'));
}

async function sr_loadCards() {
    const token = ++sr.cardsReq;
    try {
        const p = new URLSearchParams();
        if (sr.fyFrom) p.set('fiscal_year_from', sr.fyFrom);
        if (sr.fyTo) p.set('fiscal_year_to', sr.fyTo);
        p.set('exclude_nature_of_fund', SR_EXCLUDE_NATURE);
        const json = await sr_api(SR_U.summary + '?' + p);
        if (token !== sr.cardsReq) return;                // superseded by a newer request
        sr.cards = json.data?.government_funds || {};
        sr_renderCards(sr.cards);
        sr_setUpdated();
    } catch (e) {
        if (token !== sr.cardsReq) return;
        console.warn('[sr_loadCards]', e);
    }
}

/* ── Filter dropdowns ───────────────────────────────────────── */
async function sr_loadYears() {
    try {
        const json = await sr_api(SR_U.years);
        const years = [...new Set((json.data || []).map(r => Number(r.fiscal_yr)).filter(Boolean))].sort((a, b) => a - b);
        const opts = years.map(y => `<option value="${y}">${y}</option>`).join('');
        $sr('sr-fy-from').insertAdjacentHTML('beforeend', opts);
        $sr('sr-fy-to').insertAdjacentHTML('beforeend', opts);
    } catch (e) { console.warn('[sr_loadYears]', e); }
}

async function sr_loadTypes() {
    try {
        const json = await sr_api(SR_U.types);
        sr.typeCodes = [...new Set((json.data || [])
            .filter(t => !t.deleted_at && SR_ALLOWED_TYPES.includes(String(t.fund_tracking_code || '').toUpperCase()))
            .map(t => String(t.fund_tracking_code).toUpperCase()))];
        $sr('sr-type').insertAdjacentHTML('beforeend', sr.typeCodes.map(c => `<option value="${sr_esc(c)}">${sr_esc(c)}</option>`).join(''));
    } catch (e) { console.warn('[sr_loadTypes]', e); }
}

/* ── Cells ───────────────────────────────────────────────────── */
const sr_dash = '<span class="nha-text-muted">—</span>';

// an NCA has no Nature of Fund (the form no longer asks for one), so its cell is always a dash
const sr_natureCell = r => (r.nature_of_fund && sr_typeCode(r) !== 'NCA' ? `<span class="nha-bdg nha-bdg-navy">${sr_esc(r.nature_of_fund.name)}</span>` : sr_dash);
const sr_yearCell = r => (r.fiscal_year ? `<span style="font-size:11px;">FY ${sr_esc(r.fiscal_year)}</span>` : sr_dash);
const sr_nameCell = r => (r.description && String(r.description).trim() ? `<span class="sr-desc" title="${sr_esc(r.description)}">${sr_esc(r.description)}</span>` : sr_dash);

// The Date column: the date, with a tag under it saying whose date it is — "SARO date" on a SARO row, "NCA date" on an NCA row (the same
// colours as the type tags in the SARO ID column). A row with no date shows a dash and no tag.
function sr_dateCell(r) {
    const has = r.date && sr_fmtDate(r.date) !== '—';
    const isNca = sr_typeCode(r) === 'NCA';
    return `<td class="nha-td-date" style="white-space:nowrap;">${sr_esc(sr_fmtDate(r.date))}`
        + (has ? `<div style="margin-top:4px;"><span class="sr-tag ${isNca ? 'sr-tag-child' : 'sr-tag-parent'}">${isNca ? 'NCA' : 'SARO'} date</span></div>` : '')
        + '</td>';
}

function sr_amountCell(v) {
    const val = parseFloat(v) || 0;
    return val ? `<span class="sr-amt" title="${sr_esc(sr_pesoFull(val))}">${sr_esc(sr_peso(val))}</span>` : '—';
}

// A SARO's Unreleased amount: its amount less every NCA released under it. The stored amount is never rewritten (it stays the original
// allotment, and the Fund Sourcing dashboard already deducts the NCAs from the SARO total) — this is worked out from the SARO's own
// NCAs, so it follows an NCA being added, changed or deleted. Red when the NCAs add up to more than the SARO.
function sr_unreleasedCell(r, kids) {
    const bal = (parseFloat(r.amount) || 0) - sr_sum(kids);
    if (!bal && !kids.length) return '—';
    const over = bal < 0;
    return `<span class="sr-amt"${over ? ' style="color:var(--afims-danger, #DC3545);"' : ''} title="${sr_esc(sr_pesoFull(bal))}${over ? ' — the NCAs released exceed the SARO amount' : ''}">${sr_esc(sr_peso(bal))}</span>`;
}

// RFA Charged and Balance of a SARO — from its ledger (fims.saro_transaction), worked out by the API: `rfa_charged` is what the RFAs that have this SARO picked have taken off it, `saro_balance`
// the SARO's amount less that. The stored amount is never rewritten. A row the API sent no figures for (an NCA, or an API without the ledger) shows a dash. Balance is red when the RFAs
// charged add up to more than the SARO.
const sr_chargedCell = r => (r.rfa_charged === undefined || r.rfa_charged === null ? '—' : sr_amountCell(r.rfa_charged));
function sr_balanceCell(r) {
    if (r.saro_balance === undefined || r.saro_balance === null) return '—';
    const bal = parseFloat(r.saro_balance) || 0, over = bal < 0;
    return `<span class="sr-amt"${over ? ' style="color:var(--afims-danger, #DC3545);"' : ''} title="${sr_esc(sr_pesoFull(bal))}${over ? ' — the RFAs charged to it exceed the SARO amount' : ''}">${sr_esc(sr_peso(bal))}</span>`;
}

// A SARO "has a JEV" once a Journal Entry Voucher carries its SARO ID — picked in the "SARO Reference No." field of the Add / Edit JEV form
// (journal-entry-voucher.php, saved as the text journal_entry_vouchers.reference_id, matched to this SARO's own SARO ID). /fund_tracking/list and
// /fund_tracking/read/{id} send that as `jev_count` (+ the `jevs` themselves) on every SARO row; an API that does not send it (not migrated /
// not deployed yet) counts as no JEV, so the "+" stays hidden. Any JEV counts, whatever its status.
const sr_hasJev = r => (parseInt(r.jev_count, 10) || 0) > 0;

// The "+" beside a SARO's NCA Received amount: opens the NCA form with this SARO already picked (sr_addNca). Drawn only once the SARO has a
// JEV (sr_hasJev) — until then it is not there at all (the SARO's details say why). It is switched off when the SARO has nothing left to
// release (its amount less its NCAs is zero or less) — the form could not save an NCA against it anyway. It stops the click from reaching
// the row, which would expand / collapse it.
function sr_addNcaButton(r, kids) {
    if (!sr_hasJev(r)) return '';
    const ref = r.reference_id || '#' + r.id;
    const off = (parseFloat(r.amount) || 0) - sr_sum(kids) <= 0;
    const title = off ? `SARO ${ref} has nothing left to release` : `Add an NCA released under SARO ${ref}`;
    return `<button type="button" class="sr-add-nca" title="${sr_esc(title)}" aria-label="${sr_esc(title)}"${off ? ' disabled' : ''}
        onclick="event.stopPropagation();sr_addNca(${Number(r.id)})"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg></button>`;
}

const sr_refLink = r =>
    `<a href="#" class="nha-tbl-link nha-mono sr-ref" onclick="event.preventDefault();event.stopPropagation();sr_view(${Number(r.id)})">${sr_esc(r.reference_id || '—')}</a>`;

/* ── Tree table ──────────────────────────────────────────────────
   GET /fund_tracking/list?type=SARO&type=NCA&roots_only=1 returns only top-level records (no parent), each with a
   `children` array of the NCAs whose parent is it. page/limit count the top-level rows, so paging walks SAROs — a
   SARO's NCAs are never split across pages. An NCA with no parent SARO is a top-level row too: it reads "NCA · no SARO"
   and has nothing to expand.
     Tracking Type = SARO → root_type=SARO keeps the top-level rows to SAROs (their NCAs still come back).
     Tracking Type = NCA  → a flat list of NCA records (no tree); each shows the SARO it belongs to.
   Search (SARO ID) and Fiscal Year narrow the top-level rows only; a SARO that matches always shows all
   of its NCAs. */
const SR_CARET = '<span class="sr-caret__CLS__" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>';
const SR_VIEW_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const SR_EDIT_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>';
const SR_DELETE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
const SR_MENU_ICON = '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';

// One "Actions" button per row that opens a menu — the same control as budget-prop-page.php (View Details / Edit, then
// Delete under a divider). The cell stops the click from reaching the row, which would expand / collapse it.
// A SARO that has NCAs connected to it has no Delete at all (the API refuses it too: its NCAs would be left pointing at a hidden parent);
// delete its NCAs first. The NCAs counted are the ones the row carries (`children`).
const sr_toolsCell = r => {
    const id = Number(r.id);
    const hasNcas = sr_typeCode(r) === 'SARO' && sr_kids(r).length > 0;
    return `
    <td class="no-print" style="text-align:center;" onclick="event.stopPropagation()">
        <div class="nha-tools-menu">
            <button type="button" class="nha-menu-trigger" aria-haspopup="menu" aria-expanded="false" onclick="sr_toggleMenu(this)">${SR_MENU_ICON}Actions</button>
            <div class="nha-tools-dropdown" role="menu">
                <button type="button" role="menuitem" class="nha-menu-item" onclick="sr_closeMenus();sr_view(${id})">${SR_VIEW_ICON}View Details</button>
                <button type="button" role="menuitem" class="nha-menu-item" onclick="sr_closeMenus();sr_edit(${id})">${SR_EDIT_ICON}Edit</button>
                ${hasNcas ? '' : `<div class="nha-menu-divider" role="separator"></div>
                <button type="button" role="menuitem" class="nha-menu-item danger" onclick="sr_closeMenus();sr_delete(${id})">${SR_DELETE_ICON}Delete</button>`}
            </div>
        </div>
    </td>`;
};

/* ── Actions dropdown — open / close ───────────────────────────────
   Positioned with fixed coordinates from the button (so the table's own scrolling never clips it); it opens upwards
   instead when there is no room below (the last rows of a page). Only one is open at a time. It closes on a click
   elsewhere, Escape, scrolling and resizing. */
function sr_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const wasOpen = drop.classList.contains('open');
    sr_closeMenus();
    if (wasOpen) return;

    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    btn.closest('td').classList.add('sr-menu-open');   // lifts the sticky cell above the rows below (see the CSS)
    const rect = btn.getBoundingClientRect(), h = drop.offsetHeight;
    const fitsBelow = rect.bottom + 4 + h <= window.innerHeight - 8;
    drop.style.top = (fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - 4 - h)) + 'px';
    drop.style.right = (document.documentElement.clientWidth - rect.right) + 'px';
}

function sr_closeMenus() {
    document.querySelectorAll('#sr-root .nha-tools-dropdown.open').forEach(drop => {
        drop.classList.remove('open');
        const menu = drop.closest('.nha-tools-menu');
        menu.querySelector('.nha-menu-trigger').setAttribute('aria-expanded', 'false');
        menu.closest('td').classList.remove('sr-menu-open');
    });
}

// mousedown, not click: the Actions cell swallows clicks (see above), but not this
document.addEventListener('mousedown', e => { if (!e.target.closest('.nha-tools-menu')) sr_closeMenus(); });
document.addEventListener('scroll', sr_closeMenus, true);
window.addEventListener('resize', sr_closeMenus);

// What a top-level row IS: a SARO says how many NCAs sit beneath it; an NCA says whether it has a SARO.
function sr_parentTags(r, kids) {
    const type = sr_typeCode(r);
    if (type === 'NCA') {
        const p = sr_parentOf(r);
        return p
            ? `<span class="sr-tag sr-tag-child">NCA</span><span class="sr-tag sr-tag-none" title="The record this NCA belongs to">${sr_esc(sr_typeCode(p) || 'SARO')} ${sr_esc(p.reference_id || '#' + p.id)}</span>`
            : `<span class="sr-tag sr-tag-child" title="This NCA has no parent SARO">NCA · no SARO</span>`;
    }
    return `<span class="sr-tag sr-tag-parent">${sr_esc(type || 'SARO')}</span>` + (kids.length
        ? `<span class="sr-tag sr-tag-count" title="${kids.length} NCA under this SARO">${kids.length} NCA</span>`
        : `<span class="sr-tag sr-tag-none">No NCA yet</span>`);
}

// Columns: SARO ID · Description · Nature of Fund · Fiscal Year · Date · Amount · NCA Received · Unreleased · RFA Charged · Balance · Actions.
// Amount is a SARO's own amount. An NCA's amount goes in the NCA Received column (a dash under Amount); a SARO's NCA Received is the sum of its NCAs, and
// Unreleased (a SARO's amount less its NCAs), RFA Charged (what its RFAs took off it) and Balance (its amount less that) are SARO-only figures.
function sr_parentRow(r, expanded) {
    const kids = sr_kids(r);
    const hasKids = kids.length > 0;
    const isSaro = sr_typeCode(r) === 'SARO';
    return `
    <tr class="sr-parent${hasKids ? ' has-kids' : ''}${expanded ? ' expanded' : ''}"
        ${hasKids ? `aria-expanded="${expanded ? 'true' : 'false'}" onclick="sr_toggle(${Number(r.id)})"` : ''}>
        <td>
            <div class="sr-ref-line">${SR_CARET.replace('__CLS__', hasKids ? '' : ' none')}${sr_refLink(r)}</div>
            <div class="sr-tags">${sr_parentTags(r, kids)}</div>
        </td>
        <td>${sr_nameCell(r)}</td>
        <td>${sr_natureCell(r)}</td>
        <td>${sr_yearCell(r)}</td>
        ${sr_dateCell(r)}
        <td class="sr-num">${isSaro ? sr_amountCell(r.amount) : '—'}</td>
        <td class="sr-num">${isSaro
            ? `<span class="sr-nca-cell">${hasKids ? sr_amountCell(sr_sum(kids)) : '—'}${sr_addNcaButton(r, kids)}</span>`
            : sr_amountCell(r.amount)}</td>
        <td class="sr-num">${isSaro ? sr_unreleasedCell(r, kids) : '—'}</td>
        <td class="sr-num">${isSaro ? sr_chargedCell(r) : '—'}</td>
        <td class="sr-num">${isSaro ? sr_balanceCell(r) : '—'}</td>
        ${sr_toolsCell(r)}
    </tr>`;
}

// One NCA under its SARO — same columns, but a recessed row with a tree connector back to the parent's chevron.
// This NCA's own amount is in the NCA Received column; Amount and Unreleased are SARO-level figures, so they stay blank here.
function sr_childRow(c, isLast) {
    return `
    <tr class="sr-child${isLast ? ' last' : ''}">
        <td>
            <div class="sr-child-ref">
                <div class="sr-ref-line">${sr_refLink(c)}</div>
                <div class="sr-tags"><span class="sr-tag sr-tag-child">${sr_esc(sr_typeCode(c) || 'NCA')}</span></div>
            </div>
        </td>
        <td>${sr_nameCell(c)}</td>
        <td>${sr_natureCell(c)}</td>
        <td>${sr_yearCell(c)}</td>
        ${sr_dateCell(c)}
        <td class="sr-num">—</td>
        <td class="sr-num">${sr_amountCell(c.amount)}</td>
        <td class="sr-num">—</td>
        <td class="sr-num">—</td>
        <td class="sr-num">—</td>
        ${sr_toolsCell(c)}
    </tr>`;
}

function sr_renderTable() {
    const body = $sr('sr-tbody');

    if (sr.error) {
        body.innerHTML = `<tr><td colspan="11" class="sr-empty">Could not load records: ${sr_esc(sr.error)}</td></tr>`;
    } else if (!sr.loaded) {
        body.innerHTML = `<tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    } else if (!sr.rows.length) {
        body.innerHTML = `<tr><td colspan="11"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No SARO / NCA records found.</span></div></td></tr>`;
    } else {
        body.innerHTML = sr.rows.map(r => {
            const expanded = sr_kids(r).length > 0 && sr.expanded.has(Number(r.id));
            return sr_parentRow(r, expanded)
                + (expanded ? sr_kids(r).map((c, i, all) => sr_childRow(c, i === all.length - 1)).join('') : '');
        }).join('');
    }
    sr_renderPager();
}

function sr_toggle(id) {
    // accordion: opening one SARO closes whichever other one was open
    id = Number(id);
    const wasOpen = sr.expanded.has(id);
    sr.expanded.clear();
    if (!wasOpen) sr.expanded.add(id);
    sr_renderTable();
}

/* ── Pagination ─────────────────────────────────────────────── */
function sr_renderPager() {
    const total = sr.loaded && !sr.error ? sr.total : 0;
    const from = total ? (sr.page - 1) * sr.limit + 1 : 0;
    const to = total ? Math.min(from + sr.rows.length - 1, total) : 0;
    $sr('sr-from').textContent = from;
    $sr('sr-to').textContent = to;
    $sr('sr-total').textContent = total.toLocaleString();

    const box = $sr('sr-pagination');
    const last = Math.max(1, Math.ceil(total / sr.limit));
    if (last <= 1) { box.innerHTML = ''; return; }

    const cur = sr.page;
    const nums = [...new Set([1, last, cur - 1, cur, cur + 1])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${cur <= 1 ? ' disabled' : ''}" onclick="sr_goTo(${cur - 1})">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === cur ? ' active' : ''}" onclick="sr_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${cur >= last ? ' disabled' : ''}" onclick="sr_goTo(${cur + 1})">›</button>`;
    box.innerHTML = html;
}

function sr_goTo(page) {
    const last = Math.max(1, Math.ceil(sr.total / sr.limit));
    if (page < 1 || page > last || page === sr.page) return;
    sr.page = page;
    sr_loadTable();
}

/* ── Load ───────────────────────────────────────────────────── */
// The filters every list request shares — from the Filters bar, or (for the Export modal) from the filters picked there (f)
function sr_filterParams(p, f) {
    p.set('exclude_nature_of_fund', SR_EXCLUDE_NATURE);      // never a Supplemental record — as a row, a child or a total
    if (f.fyFrom) p.set('fiscal_year_from', f.fyFrom);
    if (f.fyTo) p.set('fiscal_year_to', f.fyTo);
    return p;
}

// The tree request behind the table
function sr_treeParams(f = sr) {
    const p = new URLSearchParams();
    if (f.type === 'NCA') {
        p.append('type', 'NCA');                         // Tracking Type = NCA: a flat list of NCA records
    } else {
        // Both types are needed even for "SARO": `type` also decides which CHILDREN come back, so asking for SARO alone
        // would drop every NCA. root_type keeps the top-level rows to SAROs.
        SR_ALLOWED_TYPES.forEach(t => p.append('type', t));
        p.set('roots_only', '1');
        if (f.type === 'SARO') p.set('root_type', 'SARO');
    }
    if (f.search) p.set('search', f.search);
    return sr_filterParams(p, f);
}

async function sr_loadTable() {
    const token = ++sr.req;
    try {
        const p = sr_treeParams();
        p.set('page', sr.page);
        p.set('limit', sr.limit);
        const json = await sr_api(SR_U.list + '?' + p);
        if (token !== sr.req) return;                    // superseded by a newer request
        sr.rows = json.data || [];
        sr.total = json.pagination?.total ?? sr.rows.length;
        sr.loaded = true;
        sr.error = null;
        sr_hideError();
        sr_setUpdated();
    } catch (e) {
        if (token !== sr.req) return;
        sr.error = e.message;
        sr_showError(e.message);
    }
    sr_renderTable();
}

function sr_reloadTable() { sr.page = 1; return sr_loadTable(); }

function sr_reload() { return Promise.all([sr_loadCards(), sr_loadTable()]); }

/* ── Apply / reset filters ──────────────────────────────────── */
function sr_apply() {
    // Auto-swap From/To if entered backwards
    let from = $sr('sr-fy-from').value, to = $sr('sr-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) {
        [from, to] = [to, from];
        $sr('sr-fy-from').value = from;
        $sr('sr-fy-to').value = to;
    }
    sr.fyFrom = from;
    sr.fyTo = to;
    sr.type = $sr('sr-type').value;
    sr.search = $sr('sr-search').value.trim();
    sr.limit = parseInt($sr('sr-limit').value) || 10;
    sr.expanded.clear();
    sr_reloadTable();
    sr_loadCards();
}

function sr_resetFilters() {
    ['sr-fy-from', 'sr-fy-to', 'sr-type', 'sr-search'].forEach(id => { $sr(id).value = ''; });
    $sr('sr-search-clear').hidden = true;
    $sr('sr-limit').value = '10';
    sr_apply();
}

/* ── View modal ─────────────────────────────────────────────── */
let sr_viewId = null;   // the record open in the View Details modal — what its Edit button edits

function sr_openOverlay(id) { $sr(id).classList.add('open'); }
function sr_closeOverlay(id) { $sr(id).classList.remove('open'); }

const SR_DOC_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>';

const sr_vrow = (label, valueHtml) => `<div class="srv-row"><div class="srv-k">${label}</div><div class="srv-v">${valueHtml}</div></div>`;
const sr_vsec = (title, innerHtml) => `<div class="srv-sec"><h4 class="srv-sec-hd">${title}</h4>${innerHtml}</div>`;
const sr_vstat = (label, v) => `<div class="srv-stat"><div class="srv-stat-l">${label}</div><div class="srv-stat-v">${sr_esc(sr_pesoFull(v))}</div></div>`;

async function sr_view(id) {
    window.PagePreloader?.show();
    try {
        const d = (await sr_api(SR_U.read(id))).data;
        sr_viewId = Number(d.id);
        const type = sr_typeCode(d);
        const parent = sr_parentOf(d);
        const kids = sr_kids(d).filter(sr_belongs);   // /read returns every child, whatever its type or nature of fund
        const supp = d.supplemental;
        const has = v => v !== null && v !== undefined && String(v).trim() !== '';
        const text = v => (has(v) ? sr_esc(v) : sr_dash);
        const date = v => (has(v) ? sr_esc(sr_fmtDate(v)) : sr_dash);
        const money = v => (parseFloat(v) ? sr_esc(sr_pesoFull(v)) : sr_dash);

        // title: "SARO ID <ref>" ("NCA ID <ref>" for an NCA) and the tracking type as a badge
        $sr('sr-view-title').innerHTML = `${type === 'NCA' ? 'NCA ID' : 'SARO ID'} <span class="srv-ref">${sr_esc(d.reference_id || '#' + d.id)}</span>`
            + (type ? `<span class="srv-badge nha-bdg nha-bdg-navy">${sr_esc(type)}</span>` : '');

        // a SARO with NCAs under it: what it has left once they are deducted
        let html = `<div class="srv-stats">${sr_vstat('Amount', d.amount)}${kids.length ? sr_vstat('NCA Received', sr_sum(kids)) : ''}`
            + `${type === 'SARO' && kids.length ? sr_vstat('Unreleased', (parseFloat(d.amount) || 0) - sr_sum(kids)) : ''}`
            // what the RFAs attached to this SARO have taken off it, and what is left (the API works both out of the SARO's ledger; the Amount above is the original)
            + `${type === 'SARO' && d.saro_balance !== undefined ? sr_vstat('RFA Charged', d.rfa_charged) + sr_vstat('Balance', d.saro_balance) : ''}</div>`;

        const classification = [
            sr_vrow('Tracking Type', d.tracking_type ? `${sr_esc(d.tracking_type.fund_tracking_code)} <span class="srv-muted">— ${sr_esc(d.tracking_type.fund_tracking_name || '')}</span>` : sr_dash),
            // an NCA has no Nature of Fund
            ...(type === 'NCA' ? [] : [sr_vrow('Nature of Fund', d.nature_of_fund ? sr_esc(d.nature_of_fund.name) : sr_dash)]),
            sr_vrow('Fiscal Year', d.fiscal_year ? 'FY ' + sr_esc(d.fiscal_year) : sr_dash),
        ];
        if (parent) {
            classification.push(sr_vrow(type === 'NCA' ? 'SARO' : 'Parent Fund', `<a href="#" class="nha-tbl-link nha-mono" onclick="event.preventDefault();sr_view(${Number(parent.id)})">${sr_esc(parent.reference_id || '#' + parent.id)}</a> `
                + `<span class="srv-muted">${sr_esc(parent.tracking_type?.fund_tracking_code || '')}</span>`));
        }
        html += sr_vsec('Classification', `<div class="srv-info">${classification.join('')}</div>`);

        const info = [sr_vrow('Date', date(d.date))];
        if (has(d.description)) info.unshift(sr_vrow('Description', `<span style="white-space:pre-line;">${sr_esc(d.description)}</span>`));
        if (has(d.purpose)) info.push(sr_vrow('Purpose', sr_esc(d.purpose)));
        if (has(d.bank_account_no)) info.push(sr_vrow('Bank Account No.', sr_esc(d.bank_account_no)));
        if (d.agency && has(d.agency.name)) info.push(sr_vrow('Agency', sr_esc(d.agency.name)));
        if (has(d.remarks)) info.push(sr_vrow('Remarks', sr_esc(d.remarks)));
        html += sr_vsec('Fund Information', `<div class="srv-info">${info.join('')}</div>`);

        // the NCAs released under this SARO
        if (kids.length) {
            const rows = kids.map(c => `<tr>
                <td><a href="#" class="nha-tbl-link nha-mono" onclick="event.preventDefault();sr_view(${Number(c.id)})">${sr_esc(c.reference_id || '#' + c.id)}</a></td>
                <td>${c.fiscal_year ? 'FY ' + sr_esc(c.fiscal_year) : sr_dash}</td>
                <td class="r">${sr_esc(sr_pesoFull(c.amount))}</td>
                <td style="white-space:nowrap;">${sr_esc(sr_fmtDate(c.date))}</td>
            </tr>`).join('');
            html += sr_vsec(`NCA Releases (${kids.length})`, `<div class="srv-nca-wrap"><table class="srv-nca">
                <thead><tr><th>NCA ID</th><th>Fiscal Year</th><th class="r">Amount</th><th>Date</th></tr></thead>
                <tbody>${rows}</tbody></table></div>`);
        }

        // the Journal Entry Vouchers connected to this SARO (their "SARO Reference No." is this SARO's ID). A SARO needs at least one before an
        // NCA can be added under it (the "+" in the table row), so with none the section says how to connect one.
        if (type === 'SARO') {
            const jevs = Array.isArray(d.jevs) ? d.jevs : [];
            const JEV_BDG = { DRAFT: 'nha-bdg-gray', APPROVED: 'nha-bdg-amber', FOR_SECTION_CHIEF: 'nha-bdg-amber', FOR_DIVISION_MANAGER: 'nha-bdg-purple',
                FOR_DEPARTMENT_MANAGER: 'nha-bdg-navy', POSTED: 'nha-bdg-green', REVERSED: 'nha-bdg-red' };
            const jevStatus = s => (s ? `<span class="nha-bdg ${JEV_BDG[String(s).toUpperCase().replace(/ /g, '_')] || 'nha-bdg-gray'} nha-bdg-xs">${sr_esc(String(s).replace(/_/g, ' '))}</span>` : sr_dash);
            html += sr_vsec(`Journal Entry Vouchers (${jevs.length})`, jevs.length
                ? `<div class="srv-nca-wrap"><table class="srv-nca">
                    <thead><tr><th>JEV No.</th><th>Date</th><th>Status</th><th>Particulars</th><th class="r">Amount</th></tr></thead>
                    <tbody>${jevs.map(j => `<tr>
                        <td><a class="nha-tbl-link nha-mono" href="JournalEntryVoucher?view_jev=${encodeURIComponent(j.jev_id)}&status=${encodeURIComponent(j.jev_status || '')}" title="Open this Journal Entry Voucher">${sr_esc(j.jev_no || 'JEV #' + j.jev_id)}</a></td>
                        <td style="white-space:nowrap;">${sr_esc(sr_fmtDate(j.jev_date))}</td>
                        <td>${jevStatus(j.jev_status)}</td>
                        <td>${j.particulars ? sr_esc(j.particulars) : sr_dash}</td>
                        <td class="r">${sr_esc(sr_pesoFull(j.total_debit))}</td>
                    </tr>`).join('')}</tbody></table></div>`
                : `<div class="srv-info"><span class="srv-muted">No Journal Entry Voucher is connected to this SARO yet. Enter this SARO's ID (<span class="nha-mono">${sr_esc(d.reference_id || '#' + d.id)}</span>) in the <b>SARO Reference No.</b> field of a Journal Entry Voucher — the "+" to add an NCA under this SARO appears once it has one.</span></div>`);
        }

        // the SARO's ledger (fims.saro_transaction): every time an RFA took something from this SARO or gave it back, oldest first, with the SARO's balance after it. The
        // SARO's own Amount is never changed — its Balance is that amount plus these rows.
        if (type === 'SARO' && Array.isArray(d.rfa_transactions)) {
            const tx = d.rfa_transactions;
            const TX_LABEL = { CHARGE: ['Charge', 'nha-bdg-navy'], ADJUSTMENT: ['Adjustment', 'nha-bdg-amber'], REVERSAL: ['Reversal', 'nha-bdg-green'], AUTHORITY: ['Funding Authority', 'nha-bdg-purple'] };
            const signed = v => {
                const n = parseFloat(v) || 0;
                return n < 0 ? `<span style="color:var(--afims-danger, #DC3545);">−${sr_esc(sr_pesoFull(-n))}</span>` : `<span style="color:var(--afims-success, #11A752);">+${sr_esc(sr_pesoFull(n))}</span>`;
            };
            const rfa = t => (t.allocation_id
                ? `<span class="nha-mono">${sr_esc(t.rfa_no || 'RFA #' + t.allocation_id)}</span>${t.rfa_deleted ? ' <span class="srv-muted">(deleted)</span>' : (t.rfa_status ? ` <span class="srv-muted">${sr_esc(t.rfa_status)}</span>` : '')}`
                : sr_dash);
            html += sr_vsec(`SARO Transactions (${tx.length})`, tx.length
                ? `<div class="srv-nca-wrap"><table class="srv-nca">
                    <thead><tr><th>Date</th><th>Type</th><th>RFA</th><th>Remarks</th><th class="r">Amount</th><th class="r">Balance After</th></tr></thead>
                    <tbody>${tx.map(t => {
                        const [label, cls] = TX_LABEL[t.type] || [t.type, 'nha-bdg-gray'];
                        return `<tr>
                            <td style="white-space:nowrap;">${sr_esc(sr_fmtDate(t.created_at))}</td>
                            <td><span class="nha-bdg ${cls} nha-bdg-xs">${sr_esc(label)}</span></td>
                            <td>${rfa(t)}</td>
                            <td>${t.remarks ? sr_esc(t.remarks) : sr_dash}</td>
                            <td class="r">${signed(t.amount)}</td>
                            <td class="r">${sr_esc(sr_pesoFull(t.balance_after))}</td>
                        </tr>`;
                    }).join('')}</tbody></table></div>`
                : `<div class="srv-info"><span class="srv-muted">No RFA has been charged to this SARO yet. When an RFA is saved with this SARO picked on its form, what it takes is recorded here; the SARO's own amount is never changed.</span></div>`);
        }

        if (supp) {
            html += sr_vsec('Supplemental Details', `<div class="srv-info">${[
                sr_vrow('Region', text(supp.regional_office)),
                sr_vrow('Budgetary Requirement', money(supp.budgetary_requirement)),
                sr_vrow('Date Received', date(supp.date_received)),
                sr_vrow('Date Forwarded to NDRRMC', date(supp.date_forwarded_ndrrmc)),
                sr_vrow('No. of Days with FMD', text(supp.days_fmd)),
                sr_vrow('Date Forwarded to OP', date(supp.date_forwarded_op)),
                sr_vrow('No. of Days with NDRRMC', text(supp.days_ndrrmc)),
                sr_vrow('Date of OP Approval', date(supp.date_approved_op)),
                sr_vrow('No. of Days with OP', text(supp.days_op)),
                sr_vrow('Total No. of Days', text(supp.days_total)),
            ].join('')}</div>`);
        }

        const files = (d.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
        if (files.length) {
            html += sr_vsec('Supporting Documents', files.map(f => {
                const meta = f.file_meta || {};
                const url = meta.view_url || (/^https?:\/\//i.test(meta.link || '') ? meta.link : '');
                const name = sr_esc(meta.document_name || 'Document');
                return `<div class="srv-doc">${SR_DOC_ICON}${url ? `<a class="nha-tbl-link" href="${sr_esc(url)}" target="_blank" rel="noopener">${name}</a>` : `<span>${name}</span>`}</div>`;
            }).join(''));
        }

        $sr('sr-view-body').innerHTML = html;
        $sr('sr-view-body').scrollTop = 0;
        sr_openOverlay('sr-view-ov');
    } catch (e) {
        sr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── New / Edit ─────────────────────────────────────────────────
   The form is the modal in form/saro-processing-form.php (included above): window.sarModal.open() for a new entry and
   window.sarModal.open(id) to edit. After a save the form calls window.sr_reload() — that name is fixed by the form — so the cards
   and the table refresh, staying on the current page. */
window.sr_reload = sr_reload;

// Opens the entry form. With an id it EDITS that record; without one it is a NEW record and opts is what the form takes: { type } to
// start as SARO / NCA, { parent } to start an NCA with its SARO already picked.
async function sr_openForm(opts = {}, id = null) {
    if (!window.sarModal) { sr_toast('The entry form could not be loaded. Please refresh the page.', 'error'); return; }
    try {
        await window.sarModal.open(id, id ? {} : opts);
    } catch (e) {
        console.error('[sr_openForm]', e);
        sr_toast('Could not open the entry form: ' + e.message, 'error');
    }
}

// Edit: from a row's Actions menu, or from the View Details modal (which closes first)
const sr_edit = id => {
    id = Number(id);
    if (!id) return Promise.resolve();   // nothing to edit (no id would open the form for a NEW record)
    sr_closeOverlay('sr-view-ov');
    return sr_openForm({}, id);
};

// The "+" in the SARO ID header: a new SARO — a SARO has no parent and nothing is picked for it, so it is not connected to any row
const sr_addSaro = () => sr_openForm({ type: 'SARO' });

// The "+" on a SARO's NCA Received amount: a new NCA with that SARO already picked (the form then shows what it has left)
function sr_addNca(id) {
    id = Number(id);
    const saro = sr_findRecord(id);
    return sr_openForm({
        type: 'NCA',
        parent: { id, reference_id: saro ? saro.reference_id : '', type: (saro && sr_typeCode(saro)) || 'SARO' },
    });
}

/* ── Delete ─────────────────────────────────────────────────────
   DELETE /fund_tracking/delete/{id} — a soft delete (the API stamps deleted_at). The API refuses with a 409 and says why
   while other records still have this one as their parent — a SARO that still has NCAs under it — so delete (or move) those
   first; the message is shown as it comes. On success the cards and table refresh, staying on the current page — or stepping
   back one page when the deleted row was the only one on a page that is not the first. */
function sr_findRecord(id) {
    for (const r of sr.rows) {
        if (Number(r.id) === id) return r;
        const kid = sr_kids(r).find(c => Number(c.id) === id);
        if (kid) return kid;
    }
    return null;
}

async function sr_delete(id) {
    id = Number(id);
    const rec = sr_findRecord(id);
    const label = (rec && sr_typeCode(rec)) || 'SARO / NCA';
    const ref = (rec && rec.reference_id) || '#' + id;
    if (!confirm(`Delete ${label} record ${ref}? This cannot be undone.`)) return;

    window.PagePreloader?.show();
    try {
        await sr_api(SR_U.del(id), { method: 'DELETE' });
        sr_toast(`Record ${ref} deleted.`, 'success');
        if (sr.rows.length === 1 && Number(sr.rows[0].id) === id && sr.page > 1) sr.page--;
        await sr_reload();
    } catch (e) {
        sr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Export ──────────────────────────────────────────────────────
   Has its own Fiscal Year / Tracking Type / Amount Unit, independent of the Filters bar and of the table's
   paging — it walks /fund_tracking/list page by page and includes EVERY matching record, once each, as a flat list (a
   NCA's SARO is in the Parent SARO ID column). Excel-compatible CSV, or a print-ready table for "Save as PDF"
   (no spreadsheet / PDF library is installed in this app). */
function sr_exportOpen() {
    [['sr-xm-fy-from', 'sr-fy-from'], ['sr-xm-fy-to', 'sr-fy-to']].forEach(([to, from]) => {
        $sr(to).innerHTML = $sr(from).innerHTML;
        $sr(to).value = '';
    });
    // Tracking Type: all of them, or one — it starts as the page's Tracking Type filter
    $sr('sr-xm-type').innerHTML = '<option value="">All Types</option>' + sr.typeCodes.map(c => `<option value="${sr_esc(c)}">${sr_esc(c)}</option>`).join('');
    $sr('sr-xm-type').value = sr.typeCodes.includes(sr.type) ? sr.type : '';
    $sr('sr-xm-unit').value = sr.unit;                   // default to the page's current unit
    $sr('sr-xm-format').value = 'csv';
    sr_openOverlay('sr-xm-ov');
}

// Walks /fund_tracking/list page by page (no row cap) and returns every record
async function sr_fetchAll(f) {
    const PAGE = 500;
    const rows = [];
    let page = 1, last = 1;
    do {
        const p = new URLSearchParams({ page, limit: PAGE });
        (f.type ? [f.type] : SR_ALLOWED_TYPES).forEach(t => p.append('type', t));
        sr_filterParams(p, f);
        const json = await sr_api(SR_U.list + '?' + p);
        rows.push(...(json.data || []));
        last = json.pagination?.last_page ?? 1;
        page++;
    } while (page <= last);
    return rows;
}

const SR_EXPORT_HEAD = ['SARO ID', 'Description', 'Tracking Type', 'Nature of Fund', 'Fiscal Year', 'Amount', 'Date', 'Parent SARO ID'];
const SR_EXPORT_AMOUNT_COLS = [5];

// One flat line per record — the table's columns. Amount is divided by the chosen unit.
function sr_exportRows(records, unitKey) {
    const unit = SR_UNITS[unitKey] || SR_UNITS.full;
    const scale = v => { const s = (parseFloat(v) || 0) / unit.divisor; return Number(s.toFixed(sr_decimals(s))); };
    return records.map(r => {
        const parent = sr_parentOf(r);
        return [
            r.reference_id || '',
            (r.description || '').trim(),
            sr_typeCode(r),
            r.nature_of_fund?.name || '',
            r.fiscal_year ? 'FY ' + r.fiscal_year : '',
            scale(r.amount),
            r.date ? sr_fmtDate(r.date) : '',
            parent ? (parent.reference_id || '') : '',
        ];
    });
}

function sr_download(filename, mime, content) {
    const url = URL.createObjectURL(new Blob([content], { type: mime }));
    const a = Object.assign(document.createElement('a'), { href: url, download: filename });
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function sr_exportHead(unitKey) {
    const unit = SR_UNITS[unitKey] || SR_UNITS.full;
    const suffix = unit.suffix ? ', in ' + unit.label.replace(/\s*\(.*\)/, '') : '';
    return SR_EXPORT_HEAD.map((h, i) => (SR_EXPORT_AMOUNT_COLS.includes(i) ? `${h} (PHP${suffix})` : h));
}

function sr_exportCsv(data, unitKey) {
    // a text cell that starts with = + - @ would be run as a formula by Excel — a leading ' makes it plain text
    const cell = v => `"${(typeof v === 'string' && /^[=+\-@\t\r]/.test(v) ? "'" + v : String(v ?? '')).replace(/"/g, '""')}"`;
    const lines = [sr_exportHead(unitKey).map(cell).join(',')].concat(data.map(r => r.map(cell).join(',')));
    // BOM so Excel opens it as UTF-8
    sr_download('SARO_NCA_Tracking_' + new Date().toISOString().slice(0, 10) + '.csv', 'text/csv;charset=utf-8', String.fromCharCode(0xFEFF) + lines.join('\r\n'));
}

function sr_exportPdf(data, unitKey, subtitle) {
    const head = sr_exportHead(unitKey).map((h, i) => `<th${SR_EXPORT_AMOUNT_COLS.includes(i) ? ' class="r"' : ''}>${sr_esc(h)}</th>`).join('');
    const body = data.map(r => '<tr>' + r.map((v, i) => SR_EXPORT_AMOUNT_COLS.includes(i)
        ? `<td class="r">${sr_esc(Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: sr_decimals(Number(v)) }))}</td>`
        : `<td>${sr_esc(v)}</td>`).join('') + '</tr>').join('');

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>SARO / NCA Tracking</title><style>
        body{font:9px 'IBM Plex Sans',Arial,sans-serif;color:#1A1B21;margin:0}
        h1{font-size:15px;margin:0 0 2px;color:#000E3E} p{margin:0 0 10px;color:#62657E;font-size:10px}
        table{border-collapse:collapse;width:100%} th{background:#000E3E;color:#fff;text-align:left;padding:5px 6px;font-size:8.5px}
        td{padding:4px 6px;border-bottom:1px solid #E4ECF2;vertical-align:top} th.r,td.r{text-align:right;white-space:nowrap}
        tr{page-break-inside:avoid} thead{display:table-header-group} @page{size:A4 landscape;margin:10mm}
    </style></head><body><h1>SARO / NCA Tracking — National Housing Authority</h1><p>${sr_esc(subtitle)}</p>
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

async function sr_exportSubmit() {
    const format = $sr('sr-xm-format').value === 'pdf' ? 'pdf' : 'csv';
    const unitKey = $sr('sr-xm-unit').value;
    let from = $sr('sr-xm-fy-from').value, to = $sr('sr-xm-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) [from, to] = [to, from];
    const f = { fyFrom: from, fyTo: to, type: $sr('sr-xm-type').value };

    const parts = [];
    if (from || to) parts.push('Fiscal Year: ' + (from || 'Start') + ' – ' + (to || 'Latest'));
    parts.push('Tracking Type: ' + (f.type || SR_ALLOWED_TYPES.join(', ')));
    const subtitle = parts.join('  |  ');

    const btn = $sr('sr-xm-submit');
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Exporting…';
    try {
        const records = await sr_fetchAll(f);
        if (!records.length) { sr_toast('No SARO / NCA records match the selected filters.', 'warning'); return; }
        const data = sr_exportRows(records, unitKey);
        format === 'pdf' ? sr_exportPdf(data, unitKey, subtitle) : sr_exportCsv(data, unitKey);
        sr_closeOverlay('sr-xm-ov');
    } catch (e) {
        console.error('[sr_exportSubmit]', e);
        sr_toast('Export failed: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = label;
    }
}

/* ── Events ─────────────────────────────────────────────────── */
function sr_bind() {
    $sr('sr-refresh').addEventListener('click', async () => {
        const btn = $sr('sr-refresh');
        btn.classList.add('loading');
        try { await sr_reload(); } finally { btn.classList.remove('loading'); }
    });
    $sr('sr-add-saro').addEventListener('click', sr_addSaro);
    $sr('sr-export-open').addEventListener('click', sr_exportOpen);

    $sr('sr-apply').addEventListener('click', sr_apply);
    $sr('sr-reset').addEventListener('click', sr_resetFilters);
    ['sr-fy-from', 'sr-fy-to', 'sr-type', 'sr-limit'].forEach(id => $sr(id).addEventListener('change', sr_apply));
    $sr('sr-unit').addEventListener('change', e => sr_setUnit(e.target.value));

    const search = $sr('sr-search'), clear = $sr('sr-search-clear');
    search.addEventListener('input', () => {
        clear.hidden = !search.value;
        clearTimeout(sr.searchTimer);
        sr.searchTimer = setTimeout(sr_apply, 400);
    });
    clear.addEventListener('click', () => { search.value = ''; clear.hidden = true; search.focus(); sr_apply(); });

    $sr('sr-view-close').addEventListener('click', () => sr_closeOverlay('sr-view-ov'));
    $sr('sr-view-done').addEventListener('click', () => sr_closeOverlay('sr-view-ov'));
    $sr('sr-view-edit').addEventListener('click', () => sr_edit(sr_viewId));

    $sr('sr-xm-close').addEventListener('click', () => sr_closeOverlay('sr-xm-ov'));
    $sr('sr-xm-cancel').addEventListener('click', () => sr_closeOverlay('sr-xm-ov'));
    $sr('sr-xm-submit').addEventListener('click', sr_exportSubmit);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { sr_closeMenus(); ['sr-view-ov', 'sr-xm-ov'].forEach(sr_closeOverlay); }
    });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
async function sr_boot() {
    sr_bind();
    sr_loadTable();
    sr_loadCards();
    await Promise.all([sr_loadYears(), sr_loadTypes()]);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sr_boot);
} else {
    sr_boot();
}
</script>
