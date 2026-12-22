<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Journal Entry Voucher register. Most rows are still DV-driven — prepared from within a DV's
// Accounting stage (see app/pages/voucher/readone.php's "Journal Entry" section +
// DisbursementVoucherService::saveJournalEntry()) and read-only here; click one to open its
// voucher. This page ALSO lets Accounting add a standalone JEV with no DV at all — period-end
// ACCRUAL/DEPRECIATION/PREPAYMENTS/CLOSING entries real NGAS practice books directly in the
// General Journal (dv_id IS NULL, "03 - alter_table/33" — see the jaf_ "Add JEV" modal below,
// DisbursementVoucherService::createStandaloneJev()/postStandaloneJev()). Data comes from the
// REST API (GET /voucher/journal-entries in app/routes/voucher.php).
$_jel_api  = rtrim((string) Config('API.FIMS_URL'), '/');
$_jel_api  = preg_match('~/api$~', $_jel_api) ? $_jel_api : $_jel_api . '/api';
// Voucher.php's own view modal is what actually renders a JEV's lines — this page's "View" action
// just links there instead of duplicating that detail view.
$_jel_voucherView = 'Voucher';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>
    #jel-root :is(.nha-mono, .nha-amt, .u-font-mono, .fims-mono, .amt-cell) { font-family: var(--font-body); font-variant-numeric: tabular-nums; } /* plain zero, no dotted-zero glyph */
    #jel-root .jaf-line-total td { border-top: 2px solid var(--afims-border, #E2E4ED); font-weight: 700; }
    #jel-root .jaf-line-total td.jaf-l-val { text-align: right; font-family:var(--font-body);font-variant-numeric:tabular-nums; }
    #jel-root .jaf-remove-btn { background: none; border: none; cursor: pointer; color: var(--afims-danger, #C0392B); font-size:var(--fs-lg); line-height: 1; padding: 4px 6px; border-radius: 5px; }
    #jel-root .jaf-remove-btn:hover { background: var(--afims-danger-soft, #FAE1E3); }

    /* Debit/Credit line inputs: a plain <input type=number> clips a large peso amount (SARO/NCA entries
       routinely run into 8-9 digits) — the browser's native spin-button arrows alone eat ~20px of an
       already-tight 120px column, on top of which the value then scrolls instead of shrinking to fit.
       Drop the spinner (never used here — amounts are typed, not stepped) and widen the column so a
       nine-figure amount reads in full without the field needing to scroll. */
    #jel-root .jaf-debit, #jel-root .jaf-credit { -moz-appearance: textfield; }
    #jel-root .jaf-debit::-webkit-outer-spin-button, #jel-root .jaf-debit::-webkit-inner-spin-button,
    #jel-root .jaf-credit::-webkit-outer-spin-button, #jel-root .jaf-credit::-webkit-inner-spin-button {
        -webkit-appearance: none; margin: 0;
    }

    /* Account Code cell: one bordered box that reads like a single field — "1-04-03-020 - Work-in-
       Process Inventory", the code in normal text and the title muted — instead of the code in the
       input with its title captioned on a second line below. The code itself still lives in a real
       <input> (so it stays searchable/editable — see jaf_wireAcctSearch()), just borderless and sized
       to the code's own width; the title is a plain adjacent span, not part of the input's value. While
       actively searching (.jaf-acct-editing, toggled on focus/blur) the input takes over the full box
       instead, since the typed query needs the room the title would otherwise occupy. */
    #jel-root .jaf-acct-wrap {
        position: relative; display: flex; align-items: center; min-width: 0;
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; background: var(--afims-surface, #fff);
        padding-right: 26px; /* room for the chevron */
    }
    #jel-root .jaf-acct-wrap:focus-within { border-color: var(--afims-primary, #0035A9); }
    #jel-root .jaf-acct-wrap input.jaf-acct {
        border: none; outline: none; background: transparent; box-shadow: none;
        flex: 0 0 auto; width: 112px; min-width: 0; padding: 8px 4px 8px 10px;
    }
    #jel-root .jaf-acct-wrap .jaf-acct-desc {
        flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
        color: var(--afims-text-muted, #99A1B3); padding-right: 4px;
    }
    #jel-root .jaf-acct-wrap.jaf-acct-editing input.jaf-acct { flex: 1 1 auto; width: auto; }
    #jel-root .jaf-acct-wrap.jaf-acct-editing .jaf-acct-desc { display: none; }

    /* Supporting Documents card — same convention as voucher/form.php's #vf-root .vf-card/.vf-dz/.vf-att-*. */
    #jel-root .jaf-card { background: var(--afims-surface, #fff); border: 1px solid var(--afims-border, #E4ECF2); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; }
    #jel-root .jaf-card-title { font-size:var(--fs-sm); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); margin: 0 0 12px; }
    #jel-root .jaf-dz { border: 2px dashed var(--afims-border, #E4ECF2); border-radius: 10px; padding: 18px; text-align: center; cursor: pointer; }
    #jel-root .jaf-dz.drag-over { border-color: var(--afims-primary, #0035A9); background: var(--afims-primary-soft, #E6EBF6); }
    #jel-root .jaf-dz-hint { font-size:var(--fs-xs); color: var(--afims-text-muted, #62657E); margin-top: 4px; }
    #jel-root .jaf-att-link-row { display: flex; gap: 8px; margin-top: 10px; align-items: center; }
    #jel-root .jaf-att-link-row input { flex: 1; font-size:var(--fs-base); padding: 8px 10px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; box-sizing: border-box; }
    #jel-root .jaf-att-link-row input#jaf-att-link-name { flex: 0 0 200px; }
    #jel-root .jaf-att-list { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
    #jel-root .jaf-att-row { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; }
    #jel-root .jaf-att-name { flex: 1; font-size:var(--fs-base); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #jel-root .jaf-att-name a { color: var(--afims-primary-text, #0035A9); text-decoration: none; }
    #jel-root .jaf-att-name a:hover { text-decoration: underline; }
    #jel-root .jaf-att-remove { background: none; border: none; cursor: pointer; color: var(--afims-danger, #DC3545); font-size:var(--fs-lg); line-height: 1; padding: 2px 6px; border-radius: 5px; }
    #jel-root .jaf-att-remove:hover { background: var(--afims-danger-soft, #FAE1E3); }

    /* Reference No.: a searchable dropdown (type to search, pick from the list) — the same idea as the budget line picker of the Budget Amendment form */
    #jel-root .jaf-combo { position: relative; }
    #jel-root .jaf-combo input { width: 100%; box-sizing: border-box; padding-right: 30px; }
    #jel-root .jaf-combo-clear { position: absolute; top: 50%; right: 5px; transform: translateY(-50%); border: 0; background: transparent; cursor: pointer;
        color: var(--afims-text-disabled, #A9AAB8); font-size: 18px; line-height: 1; padding: 2px 6px; }
    #jel-root .jaf-combo-clear:hover { color: var(--afims-text, #1A1B21); }
    #jel-root .jaf-combo-clear[hidden], #jel-root .jaf-combo-list[hidden] { display: none; }
    /* wider than the box so a description fits; never wider than the screen */
    #jel-root .jaf-combo-list { position: absolute; z-index: 40; top: calc(100% + 4px); left: 0; min-width: 100%; width: 420px; max-width: min(520px, 86vw);
        max-height: 260px; overflow-y: auto; margin: 0; padding: 4px; list-style: none; background: var(--afims-surface, #FFFFFF);
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12); }
    #jel-root .jaf-opt { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 1px 10px; align-items: center; padding: 8px 10px; border-radius: 7px;
        cursor: pointer; font-size: var(--fs-base); color: var(--afims-text, #1A1B21); }
    #jel-root .jaf-opt:hover, #jel-root .jaf-opt.is-active { background: var(--afims-surface-subtle, #F4F7FA); }
    #jel-root .jaf-opt.is-picked .jaf-opt-main::after { content: ' ✓'; color: var(--afims-primary-text, #0035A9); }
    #jel-root .jaf-opt-main { font-weight: 600; overflow-wrap: anywhere; }
    #jel-root .jaf-opt-amt { font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); font-variant-numeric: tabular-nums; white-space: nowrap; }
    #jel-root .jaf-opt-sub { grid-column: 1 / -1; font-size: var(--fs-xs); color: var(--afims-text-muted, #62657E); overflow-wrap: anywhere; }
    #jel-root .jaf-opt-custom { border-top: 1px dashed var(--afims-border, #E4ECF2); border-radius: 0 0 7px 7px; }
    #jel-root .jaf-opt-empty { padding: 8px 10px; font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }

    /* Actions column (last column — review-chain buttons + Print) stays visible without having to
       scroll the table all the way right: pinned via position:sticky, same convention as a frozen
       spreadsheet column. #jel-root gives these enough specificity to beat the shared .nha-tbl rules
       (hover background, etc.) they'd otherwise be overridden by. */
    #jel-root .nha-tbl-scroll { position: relative; }
    #jel-root .nha-tbl th:last-child,
    #jel-root .nha-tbl td:last-child {
        position: sticky;
        right: 0;
        white-space: nowrap;
        box-shadow: -1px 0 0 var(--afims-border, #E2E4ED) inset;
    }
    #jel-root .nha-tbl thead th:last-child { background: var(--afims-heading-fill, #000E3E); z-index: 2; }
    /* opaque (cells scrolled under it must not show through) but in the theme's surface colour, not a hard-coded white */
    #jel-root .nha-tbl tbody td:last-child { background: var(--afims-surface, #FFFFFF); z-index: 1; }
    #jel-root .nha-tbl tbody tr:hover td:last-child { background: var(--afims-surface-subtle, #F4F7FA); }

    /* Actions dropdown menu — same convention as app/pages/budget-req-page.php's nha-tools-menu. */
    .nha-tools-menu { position:relative;display:inline-block; }
    .nha-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;
        font-size:var(--fs-xs);font-weight:600;cursor:pointer;border:1px solid var(--afims-border, #E4ECF2);
        background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;
        font-family:var(--font-body);transition:all .15s; }
    .nha-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
    .nha-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
    .nha-tools-dropdown { display:none;position:fixed;min-width:170px;background:var(--afims-surface, #FFFFFF);
        border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);
        z-index:9999;padding:4px 0; }
    .nha-tools-dropdown.open { display:block; }
    .nha-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:var(--fs-sm);font-weight:500;
        color:var(--afims-text, #1A1B21);text-decoration:none;white-space:nowrap;cursor:pointer;
        border:none;background:none;width:100%;text-align:left;transition:background .1s; }
    .nha-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
    .nha-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
    .nha-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }

    /* Dark mode — the sticky Actions cell, its hover, the Actions button and its dropdown (hover text was the navy fill colour) */
    html.afims-dark[data-bs-theme="dark"] #jel-root .nha-tbl tbody td:last-child { background: var(--afims-surface, #1A1F38); }
    html.afims-dark[data-bs-theme="dark"] #jel-root .nha-tbl tbody tr:hover td:last-child { background: var(--afims-surface-subtle, #22294A); }
    html.afims-dark[data-bs-theme="dark"] #jel-root .nha-tbl th:last-child,
    html.afims-dark[data-bs-theme="dark"] #jel-root .nha-tbl td:last-child { box-shadow: -1px 0 0 var(--afims-border-strong, #4A5270) inset; }
    html.afims-dark[data-bs-theme="dark"] .nha-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
    html.afims-dark[data-bs-theme="dark"] .nha-menu-trigger:hover { background:#2E59B8;border-color:#2E59B8; }
    html.afims-dark[data-bs-theme="dark"] .nha-tools-dropdown { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);
        box-shadow:0 8px 24px rgba(0,0,0,.45); }
    html.afims-dark[data-bs-theme="dark"] .nha-menu-item { color:var(--afims-text, #E4ECF2); }
    html.afims-dark[data-bs-theme="dark"] .nha-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
    html.afims-dark[data-bs-theme="dark"] .nha-menu-divider { border-top-color:var(--afims-border-strong, #4A5270); }

    /* Entries tables (editable form + read-only view) — light header, account title with a muted sub-line,
       right-aligned Debit/Credit; same look as the entries table in the voucher view (voucher/readone.php). */
    #jel-root .jaf-ap-table { width: 100%; border-collapse: collapse; font-size: var(--fs-md); }
    #jel-root .jaf-ap-table thead th { padding: 12px 16px; text-align: left; font-size: var(--fs-sm); font-weight: 600; text-transform: uppercase; letter-spacing: .02em; color: var(--afims-text-muted, #475069); background: var(--afims-surface-subtle, #F4F7FA); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
    #jel-root .jaf-ap-table tbody td { padding: 10px 16px; border-bottom: 1px solid var(--afims-border, #E4ECF2); vertical-align: middle; }
    #jel-root .jaf-ap-table .jaf-col-code { font-variant-numeric: tabular-nums; font-size: var(--fs-base); letter-spacing: .02em; }
    #jel-root .jaf-ap-table .jaf-col-amt { text-align: right; }
    #jel-root .jaf-ap-title { color: var(--afims-text, #1e293b); }
    #jel-root .jaf-ap-title:empty { display: none; }
    #jel-root .jaf-ap-sub:not(:empty) { font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
    #jel-root .jaf-ap-cr { padding-left: 28px !important; }
    #jel-root .jaf-ap-table tr.jaf-ap-total td { font-weight: 700; border-bottom: 0; }
    #jel-root .jaf-ap-table tr.jaf-ap-bad .jaf-col-amt { color: var(--afims-danger-text, #8F222D); }
    #jel-root #jaf-lines-table .jaf-desc { margin-top: 4px; font-size: var(--fs-sm); }
    #jel-root .jaf-ro-card { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; overflow: hidden; }
</style>

<div id="jel-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h4M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Journal Entry Vouchers</h1>
            <p class="app-page-subtitle">Review the journal entries from vouchers and other modules, and take them through approval to posting.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="jel-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="jaf-btn-add" type="button" class="nha-btn-hdr" title="Add a standalone Journal Entry Voucher (no Disbursement Voucher)" onclick="jaf_openAdd()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add JEV
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="jel-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="jel-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="jel-filter-search" class="nha-filter-input" placeholder="JEV number, DV number, claimant…">
                </div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>JEV Number</th>
                        <th>JEV Date</th>
                        <th>Source / Ref No.</th>
                        <th>DV Number</th>
                        <th>Claimant</th>
                        <th>Book</th>
                        <th class="text-end">Total Debit</th>
                        <th class="text-end">Total Credit</th>
                        <th>JEV Status</th>
                        <th>DV Status</th>
                        <th class="no-print">Actions</th>
                    </tr>
                </thead>
                <tbody id="jel-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="jel-from">0</span>–<span id="jel-to">0</span></strong> of <strong><span id="jel-total">0</span></strong></span>
            <div id="jel-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── ADD/EDIT JEV MODAL (standalone — no DV, prefix: jaf_) ──────── -->
    <div id="jaf-overlay" class="nha-overlay no-print">
        <div class="nha-modal u-modal-full u-modal-h-90" role="dialog" aria-modal="true" aria-labelledby="jaf-modal-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="jaf-modal-title">Add Journal Entry Voucher</h3>
                <button type="button" class="nha-modal-close" onclick="jaf_close()" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div id="jaf-error" class="nha-error" style="display:none;">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span id="jaf-error-msg"></span>
                </div>
                <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:10px;">
                    <div class="nha-fg" style="max-width:180px;">
                        <label>JEV Date <span class="nha-req">*</span></label>
                        <input type="date" id="jaf-date">
                    </div>
                    <div class="nha-fg" style="max-width:220px;">
                        <label>Book <span class="nha-req">*</span></label>
                        <select id="jaf-book"><option value="">Select a book…</option></select>
                    </div>
                    <!-- Classification is NOT user-entered. The modules set it from the transaction that creates the JEV
                         (Closing → CLOSING, Fixed-asset depreciation → DEPRECIATION, Opening balances → OPENING, everything else → REGULAR).
                         The select stays in the DOM, hidden, so an existing JEV keeps its stored value when edited here. -->
                    <select id="jaf-classification" hidden>
                        <option value="REGULAR">Regular</option>
                        <option value="ACCRUAL">Accrual (adjusting)</option>
                        <option value="DEPRECIATION">Depreciation (adjusting)</option>
                        <option value="PREPAYMENTS">Prepayments (adjusting)</option>
                        <option value="CLOSING">Closing</option>
                        <option value="OPENING">Opening</option>
                    </select>
                    <div class="nha-fg" style="max-width:240px;">
                        <label>Responsibility Center</label>
                        <select id="jaf-rc"><option value="">— None —</option></select>
                    </div>
                    <!-- The NCA this entry is for (optional): a searchable dropdown of the NCAs that have no JEV yet — click it, type to narrow the list (NCA number,
                         description, fiscal year, amount), pick one — or type an NCA number that is not in the list (the NCA may not exist yet). The NCA number itself (text,
                         not a link to fund_tracking) is saved on the JEV as journal_entry_vouchers.reference_id ("03 - alter_table/87"); the Funding Registry then lists this JEV
                         under the NCA with that number. -->
                    <div class="nha-fg" style="width:300px;max-width:100%;">
                        <label for="jaf-nca">Reference No.</label>
                        <div class="jaf-combo">
                            <input type="text" id="jaf-nca" placeholder="Search a Reference number" autocomplete="off"
                                   role="combobox" aria-expanded="false" aria-controls="jaf-nca-list" aria-autocomplete="list">
                            <button type="button" class="jaf-combo-clear" id="jaf-nca-clear" aria-label="Clear NCA" hidden>&times;</button>
                            <ul class="jaf-combo-list" id="jaf-nca-list" role="listbox" hidden></ul>
                        </div>
                        <small id="jaf-nca-hint" style="display:block;margin-top:3px;font-size:var(--fs-xs);color:var(--afims-text-muted,#62657E);" hidden>Optional — pick an NCA, or type an NCA number that is not in the list yet.</small>
                    </div>
                </div>
                <div class="nha-fg" style="margin-bottom:10px;">
                    <label>Particulars</label>
                    <textarea id="jaf-particulars" rows="2" style="width:100%;"></textarea>
                </div>

                <!-- Supporting Documents (optional) — same fims.file_attachments / multiple_node_id
                     convention as voucher/form.php's Attachments card. Files upload to storage as
                     soon as they're dropped; the batch itself (multiple_node_id) is only registered
                     when the Journal Entry is saved (jaf_save -> jaf_persistAttachments). -->
                <div class="jaf-card" id="jaf-att-card">
                    <p class="jaf-card-title">Supporting Documents</p>
                    <div class="jaf-dz" id="jaf-dz" onclick="document.getElementById('jaf-att-input').click()"
                         ondragover="event.preventDefault(); this.classList.add('drag-over');"
                         ondragleave="this.classList.remove('drag-over');"
                         ondrop="jaf_onAttDrop(event)">
                        <strong>Click to upload</strong> or drag and drop supporting documents here
                        <div class="jaf-dz-hint">Max 25MB each &middot; PDF, DOC, XLS, JPG, PNG</div>
                    </div>
                    <input type="file" id="jaf-att-input" multiple hidden
                           accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" onchange="jaf_onAttChange(event)">
                    <div class="jaf-att-link-row">
                        <input type="text" id="jaf-att-link-name" placeholder="Document name">
                        <input type="text" id="jaf-att-link-url" placeholder="e.g. https://drive.google.com/…">
                        <button type="button" class="nha-btn nha-btn-ghost" onclick="jaf_addLinkAttachment()">+ Add Link</button>
                    </div>
                    <div class="jaf-att-list" id="jaf-att-list"></div>
                </div>

                <!-- Read-only view (non-DRAFT JEV): grouped entries, filled by jaf_renderReadOnlyEntries(). -->
                <div id="jaf-ro-wrap" class="jaf-ro-card" style="display:none;"></div>

                <div id="jaf-edit-wrap">
                <div style="overflow-x:auto;">
                    <table class="jaf-ap-table" id="jaf-lines-table" style="min-width:880px;">
                        <thead><tr>
                            <th style="width:36px;">#</th>
                            <th style="width:340px;">Account Code</th>
                            <th>Account Description</th>
                            <th class="jaf-col-amt" style="width:150px;">Debit (₱)</th>
                            <th class="jaf-col-amt" style="width:150px;">Credit (₱)</th>
                            <th style="width:30px;"></th>
                        </tr></thead>
                        <tbody id="jaf-lines-tbody"></tbody>
                        <tfoot><tr class="jaf-line-total jaf-ap-total">
                            <td colspan="3" class="text-end" style="padding:10px 16px;">Total</td>
                            <td class="jaf-l-val" id="jaf-total-debit">₱ 0.00</td>
                            <td class="jaf-l-val" id="jaf-total-credit">₱ 0.00</td>
                            <td></td>
                        </tr></tfoot>
                    </table>
                </div>
                <button type="button" id="jaf-btn-addline" class="nha-btn nha-btn-ghost" style="margin-top:8px;" onclick="jaf_addLine()">+ Add Line</button>
                <div style="margin-top:12px;">
                    <span id="jaf-balance-msg" style="font-weight:600;font-size:var(--fs-base);"></span>
                </div>
                </div>

                <!-- Review history — each endorse/approve step with its remarks (read-only; filled by jaf_loadForEdit). -->
                <div class="jaf-card" id="jaf-history-card" style="display:none;margin-top:14px;">
                    <p class="jaf-card-title">Review History &amp; Remarks</p>
                    <div id="jaf-history-list"></div>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="jaf-btn-print" style="display:none;margin-right:auto;" onclick="jaf_print()">Print</button>
                <button type="button" class="nha-btn nha-btn-ghost" onclick="jaf_close()">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="jaf-btn-save" onclick="jaf_save()">Save as Draft</button>
            </div>
        </div>
    </div>

    <!-- ── REVIEW-CHAIN CONFIRM MODAL (remarks, then Proceed / Cancel — prefix: jrm_) ──────── -->
    <div id="jrm-overlay" class="nha-overlay no-print">
        <div class="nha-modal u-modal-sm" role="dialog" aria-modal="true" aria-labelledby="jrm-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="jrm-title">Confirm</h3>
                <button type="button" class="nha-modal-close" onclick="jrm_close()" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div id="jrm-error" class="nha-error" style="display:none;">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span id="jrm-error-msg"></span>
                </div>
                <p id="jrm-msg" style="margin:0 0 12px;font-size:var(--fs-base);"></p>
                <div class="nha-fg">
                    <label for="jrm-remarks">Remarks</label>
                    <textarea id="jrm-remarks" rows="3" style="width:100%;" placeholder="Add remarks (optional)…"></textarea>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" onclick="jrm_close()">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="jrm-proceed" onclick="jrm_proceed()">Proceed</button>
            </div>
        </div>
    </div>

</div><!-- /#jel-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   JOURNAL ENTRY VOUCHER REGISTER   prefix: jel_
═══════════════════════════════════════════════════════════════ */

const JEL_BASE = <?= json_encode($_jel_api) ?>;
const JEL_API  = JEL_BASE + '/voucher';
const JEL_VOUCHER_VIEW = <?= json_encode($_jel_voucherView) ?>;

const JEL_PAGE_SIZE = 15;
let jel_page = 1;
let jel_searchTimer = null;

const $jel = id => document.getElementById(id);

function jel_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

async function jel_boot() {
    jel_bindEvents();
    jel_load();
    // Deep link from other modules (e.g. Collections): ?view_jev=<jev_id>&status=<status> opens that
    // voucher straight away — a DRAFT in the editable form, anything else in the print view, same
    // choice the list's own row action makes.
    try {
        const q = new URLSearchParams(window.location.search);
        const viewId = parseInt(q.get('view_jev') || '', 10);
        if (viewId > 0) {
            if ((q.get('status') || '').toUpperCase() === 'DRAFT') await jaf_openEdit(viewId);
            else await jaf_viewPrint(viewId);
            return;
        }
        // Deep link from a source module that doesn't create its own JEV (e.g. the SARO/NCA Registry's
        // "Create JEV" on an NCA row): ?new_jev_from=<module>&fund_tracking_id=<id> opens the "Add" form
        // here, prefilled — this is the one place any module's JEV actually gets created. See
        // jaf_openAddFromFundTracking().
        const fundTrackingId = parseInt(q.get('fund_tracking_id') || '', 10);
        if (q.get('new_jev_from') === 'fund_tracking' && fundTrackingId > 0) {
            await jaf_openAddFromFundTracking(fundTrackingId);
            return;
        }
        // The Closing Balance page's "Prepare Closing Entry": ?new_jev_closing=1&fiscal_yr=…&book_id=… opens the
        // "Add" form prefilled with the year-end closing lines (classification CLOSING), so the closing entry is
        // created, reviewed and approved through this JEV module like any other JEV.
        const closingFy = parseInt(q.get('fiscal_yr') || '', 10);
        const closingBook = parseInt(q.get('book_id') || '', 10);
        if (q.get('new_jev_closing') === '1' && closingFy > 0 && closingBook > 0) {
            await jaf_openAddForClosing(closingFy, closingBook);
            return;
        }
        // The Funding Registry's "Create JEV" on an NCA row: ?new_jev_nca=<NCA number> opens the "Add" form with that NCA already in Reference No.
        const ncaRef = (q.get('new_jev_nca') || '').trim();
        if (ncaRef) { await jaf_openAddForNca(ncaRef); return; }
        // Bank Reconciliation's "Create JEV" (row Actions menu, once Submitted): ?new_jev_from=bank_reconciliation&bank_reconciliation_id=<id>
        // opens the "Add" form prefilled with the adjusting entry — see jaf_openAddFromBankReconciliation().
        const bankReconciliationId = parseInt(q.get('bank_reconciliation_id') || '', 10);
        if (q.get('new_jev_from') === 'bank_reconciliation' && bankReconciliationId > 0) {
            await jaf_openAddFromBankReconciliation(bankReconciliationId);
        }
    } catch (e) { /* the list is still usable if the deep link fails */ }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', jel_boot);
else jel_boot();

function jel_bindEvents() {
    $jel('jel-refresh')?.addEventListener('click', () => { jel_page = 1; jel_load(); });
    $jel('jel-filter-search')?.addEventListener('input', () => {
        clearTimeout(jel_searchTimer);
        jel_searchTimer = setTimeout(() => { jel_page = 1; jel_load(); }, 400);
    });
}

/* ── Load ──────────────────────────────────────────────────── */
async function jel_load() {
    window.PagePreloader?.show();
    jel_hideError();
    try {
        const params = new URLSearchParams({
            page      : jel_page,
            limit     : JEL_PAGE_SIZE,
            search             : $jel('jel-filter-search').value.trim(),
        });
        const res  = await jel_authFetch(`${JEL_API}/journal-entries?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load journal entry vouchers.');

        jel_renderTable(json.data ?? []);
        jel_renderPagination(json.pagination ?? {});
    } catch (e) {
        jel_renderTable([]);
        jel_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Table ─────────────────────────────────────────────────── */
function jel_renderTable(rows) {
    // Drop any dropdown(s) a previous render portaled out to <body> (see jel_toggleMenu) — the
    // fresh tbody.innerHTML below creates brand-new ones, so these would otherwise leak/pile up.
    document.querySelectorAll('body > .nha-tools-dropdown').forEach(d => d.remove());

    const tbody = $jel('jel-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="11"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No journal entry vouchers found.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => {
        const isStandalone = !r.dv_id;
        const rowClick = isStandalone
            ? (r.jev_status === 'DRAFT' ? `jaf_openEdit(${r.jev_id})` : `jaf_viewPrint(${r.jev_id})`)
            : `jel_print(${r.dv_id}, null, ${r.jev_id})`;
        const actions = jel_actionButtons(r, isStandalone);
        return `<tr style="cursor:pointer;" onclick="${rowClick}">
        <td class="nha-mono">${jel_esc(r.jev_no) || '—'}${r.reference_id ? '<br><span style="font-size:var(--fs-xs);color:var(--afims-text-muted,#62657E);" title="The NCA this entry is for">NCA ' + jel_esc(r.reference_id) + '</span>' : ''}</td>
        <td class="nha-td-date">${jel_fmtDate(r.jev_date)}</td>
        <td title="${jel_esc(r.source_module)}${r.doc_ref_no ? ' — ' + jel_esc(r.doc_ref_no) : ''}">
            ${jel_esc(r.source_module) || '—'}${r.doc_ref_no ? '<br><span class="nha-mono" style="font-size:var(--fs-xs);color:var(--afims-text-muted,#62657E);">' + jel_esc(r.doc_ref_no) + '</span>' : ''}
        </td>
        <td class="nha-mono">${r.dv_id ? `<a href="${JEL_VOUCHER_VIEW}?dv=${r.dv_id}" class="nha-tbl-link" onclick="event.stopPropagation()">${jel_esc(r.dv_no) || '—'}</a>` : '— (standalone)'}</td>
        <td style="max-width:220px;" title="${jel_esc(r.claimant_name)}">
            <div style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${jel_esc(r.claimant_name) || '—'}</div>
        </td>
        <td>${jel_esc(r.book_name) || '—'}</td>
        <td class="text-end nha-mono">${jel_peso(r.total_debit)}</td>
        <td class="text-end nha-mono">${jel_peso(r.total_credit)}</td>
        <td>${jel_jevStatusBadge(r.jev_status)}</td>
        <td>${isStandalone ? '—' : jel_statusBadge(r.dv_status)}</td>
        <td class="no-print" style="white-space:nowrap;">${actions}</td>
    </tr>`;
    }).join('');
}

/* ── Actions dropdown menu (same "nha-tools-menu" convention as budget-req-page.php's
   bgr_actionButtons) — one "Actions" trigger per row holding View + the review-chain action +
   Print/Edit/Delete, instead of a row of separate buttons. ──────────────────────────────── */
const JEL_ICON_VIEW    = `<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>`;
const JEL_ICON_EDIT    = `<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>`;
const JEL_ICON_ADVANCE = `<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>`;
const JEL_ICON_DELETE  = `<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>`;

function jel_actionButtons(r, isStandalone) {
    // Review chain (standalone JEVs and DV-linked PAYMENT JEVs — SETUP JEVs ride the DV's own
    // FOR_ACCOUNTING -> ... -> FOR_TREASURY chain instead, so they never get an advance item here).
    // DRAFT -> FOR_SECTION_CHIEF -> FOR_DIVISION_MANAGER -> FOR_DEPARTMENT_MANAGER -> POSTED.
    const nextStep  = { DRAFT: 'FOR_SECTION_CHIEF', FOR_SECTION_CHIEF: 'FOR_DIVISION_MANAGER', FOR_DIVISION_MANAGER: 'FOR_DEPARTMENT_MANAGER', FOR_DEPARTMENT_MANAGER: 'POSTED' };
    const nextLabel = { DRAFT: 'Submit for Review', FOR_SECTION_CHIEF: 'Section Chief: Review', FOR_DIVISION_MANAGER: 'Division Mgr: Review', FOR_DEPARTMENT_MANAGER: 'Dept Mgr: Approve & Post' };

    const viewItem = isStandalone
        ? (r.jev_status === 'DRAFT'
            ? `<a class="nha-menu-item" href="javascript:void(0);" onclick="jel_closeMenus(); jaf_openEdit(${r.jev_id});">${JEL_ICON_EDIT}Edit</a>`
            : `<a class="nha-menu-item" href="javascript:void(0);" onclick="jel_closeMenus(); jaf_viewPrint(${r.jev_id});">${JEL_ICON_VIEW}View</a>`)
        : `<a class="nha-menu-item" href="javascript:void(0);" onclick="jel_closeMenus(); jel_print(${r.dv_id}, null, ${r.jev_id});">${JEL_ICON_VIEW}View</a>`;

    // Hidden once the current user has already taken a step on this JEV (acted_by_me, from the list
    // API) — a different user must do the next one. The server enforces the same rule.
    const canAdvance = !r.acted_by_me && (isStandalone ? !!nextStep[r.jev_status] : (r.jev_type === 'PAYMENT' && !!nextStep[r.jev_status]));
    const advanceItem = canAdvance
        ? `<a class="nha-menu-item" href="javascript:void(0);" onclick="jel_closeMenus(); jaf_jevStatus(${r.jev_id}, '${nextStep[r.jev_status]}', null);">${JEL_ICON_ADVANCE}${nextLabel[r.jev_status]}</a>`
        : '';

    const deleteItem = (isStandalone && r.jev_status === 'DRAFT')
        ? `<a class="nha-menu-item danger" href="javascript:void(0);" onclick="jel_closeMenus(); jaf_delete(${r.jev_id}, null);">${JEL_ICON_DELETE}Delete</a>`
        : '';

    const items = [viewItem, advanceItem].filter(Boolean).join('');
    const deleteSection = deleteItem ? `<div class="nha-menu-divider"></div>${deleteItem}` : '';

    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" onclick="event.stopPropagation(); jel_toggleMenu(this, ${r.jev_id})">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="nha-tools-dropdown" data-jev-id="${r.jev_id}">${items}${deleteSection}</div>
    </div>`;
}

// Open/close. The sticky Actions column (see the #jel-root CSS above) gives each row's last <td>
// its own z-index to stay pinned — which also traps a plain nested position:fixed dropdown inside
// that cell's local stacking context, so a LATER row's opaque sticky cell can paint over an open
// EARLIER row's dropdown. Fix: while open, move the dropdown out to a direct child of <body> (a
// "portal", same trick most dropdown/tooltip libraries use to escape an ancestor's stacking/overflow)
// — found by data-jev-id rather than DOM nesting, since after the first move it's no longer inside
// its row's own .nha-tools-menu. jel_renderTable() purges any leftover body-level dropdowns before
// it rebuilds the table, so closed ones never pile up.
function jel_toggleMenu(btn, jevId) {
    const drop = document.querySelector(`.nha-tools-dropdown[data-jev-id="${jevId}"]`);
    const isOpen = drop.classList.contains('open');
    jel_closeMenus();
    if (isOpen) return;

    if (drop.parentElement !== document.body) document.body.appendChild(drop);
    const rect = btn.getBoundingClientRect();
    drop.style.top = (rect.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - rect.right) + 'px';
    drop.classList.add('open');
}

function jel_closeMenus() {
    document.querySelectorAll('.nha-tools-dropdown.open').forEach(d => d.classList.remove('open'));
}

document.addEventListener('click', e => {
    if (!e.target.closest('.nha-tools-menu')) jel_closeMenus();
});
document.addEventListener('scroll', jel_closeMenus, true);

// Print → the JEV form in the shared print preview (included below): the JEV and its lines come with
// their DV (GET /voucher/read/{id}); prp_jevFromDv() builds the payload.
async function jel_print(dvId, btn, jevId) {
    if (btn) btn.disabled = true;
    try {
        const res  = await jel_authFetch(`${JEL_API}/read/${dvId}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the voucher.');
        const dv = json.data;
        // Print the EXACT JEV this row is for — the SETUP JEV (dv.jev) or a specific PAYMENT JEV
        // (dv.payment_jevs), so a PAYMENT row prints its own Accounts Payable → Cash entry, not the
        // setup entry. A DV can have both since the Treasury check/ADA release adds a PAYMENT JEV.
        let jev = dv.jev;
        if (jevId && (!jev || Number(jev.jev_id) !== Number(jevId))) {
            jev = (dv.payment_jevs || []).find(p => Number(p.jev_id) === Number(jevId)) || jev;
        }
        if (!jev) throw new Error('This voucher has no journal entry yet.');
        await prp_open(prp_jevFromDv(dv, jev), { type: 'JEV' });
    } catch (e) {
        jel_showError(e.message);
    } finally {
        if (btn) btn.disabled = false;
    }
}

/* ── Pagination ────────────────────────────────────────────── */
function jel_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = JEL_PAGE_SIZE } = p;
    $jel('jel-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $jel('jel-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $jel('jel-total').textContent = total;

    const box = $jel('jel-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="jel_goTo(${i})">${i}</button>`);
    }
    box.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="jel_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="jel_goTo(${current_page + 1})">›</button>`;
}
function jel_goTo(page) { if (page >= 1) { jel_page = page; jel_load(); } }

/* ── Badges / formatters ───────────────────────────────────── */
function jel_statusBadge(s) {
    const map = {
        DRAFT: ['nha-bdg-gray', 'Draft'], FOR_FMD_REVIEW: ['nha-bdg-amber', 'For FMD Review'],
        FOR_ACCOUNTING: ['nha-bdg-blue', 'For Accounting'],
        FOR_DIVISION_MANAGER: ['nha-bdg-purple', 'For Division Manager'], FOR_DEPARTMENT_MANAGER: ['nha-bdg-navy', 'For Department Manager'],
        FOR_TREASURY: ['nha-bdg-teal', 'For Treasury'],
        RELEASED: ['nha-bdg-green', 'Released'], REJECTED: ['nha-bdg-red', 'Returned'], CANCELLED: ['nha-bdg-orange', 'Cancelled'], // DV status: REJECTED is shown as "Returned" (as on the Voucher page)
    };
    const [cls, label] = map[s] || ['nha-bdg-gray', s || '—'];
    return `<span class="nha-bdg ${cls}">${jel_esc(label)}</span>`;
}
// The JEV's own lifecycle (DRAFT -> APPROVED -> POSTED, or REVERSED), separate from its DV's.
function jel_jevStatusBadge(s) {
    const map = {
        DRAFT: ['nha-bdg-gray', 'Draft'], APPROVED: ['nha-bdg-amber', 'Approved'],
        FOR_SECTION_CHIEF: ['nha-bdg-amber', 'For Section Chief'],
        FOR_DIVISION_MANAGER: ['nha-bdg-purple', 'For Division Manager'],
        FOR_DEPARTMENT_MANAGER: ['nha-bdg-navy', 'For Department Manager'],
        POSTED: ['nha-bdg-green', 'Posted'], REVERSED: ['nha-bdg-red', 'Reversed'],
    };
    const [cls, label] = map[s] || ['nha-bdg-gray', s || '—'];
    return `<span class="nha-bdg ${cls}">${jel_esc(label)}</span>`;
}
function jel_peso(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function jel_fmtDate(s) {
    if (!s) return '—';
    const d = new Date(String(s).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function jel_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function jel_showError(msg) { $jel('jel-error').style.display = 'flex'; $jel('jel-error-msg').textContent = msg; }
function jel_hideError()    { $jel('jel-error').style.display = 'none'; }

/* ══════════════════════════════════════════════════════════════
   STANDALONE ADD/EDIT JEV (no DV)   prefix: jaf_
   POST /voucher/journal-entry/add, PUT .../update/{id}, GET .../{id},
   POST .../{id}/post, DELETE .../delete/{id} — see app/routes/voucher.php.
═══════════════════════════════════════════════════════════════ */
let JAF_COA = [];   // postable chart-of-accounts rows, loaded once on first open
let JAF_RC  = [];   // responsibility centers (fims.responsibility_code), loaded once on first open
let JAF_NCA = [];  // the NCAs suggested for a JEV — those with no JEV yet ([{ id, reference_id, description, fiscal_year, amount, date }]), loaded on every open
let jaf_ncaLoaded = false;  // JAF_NCA has arrived (the list says "Loading…" until then)
let jaf_ncaSel = null;      // the NCA picked for this JEV (a JAF_NCA row), or null
let jaf_lookupsReady = null; // promise, so a fast double-open doesn't double-fetch
let jaf_editId = null;       // jev_id being edited, or null when adding
let jaf_readOnly = false;    // viewing a non-DRAFT standalone JEV
let jaf_lineSeq = 0;
// Set only while the open "Add" form was prefilled from a source module (currently just the SARO/NCA
// Registry — see jaf_openAddFromFundTracking()): the fims.fund_tracking id to link back to once Save
// succeeds. null for every other Add/Edit, including a plain manual "Add Journal Entry Voucher".
let jaf_fundTrackingLinkId = null;
// Same idea, for a Bank Reconciliation adjusting entry (see jaf_openAddFromBankReconciliation()): the
// fims.bank_reconciliations id to link back to once Save succeeds.
let jaf_bankReconciliationLinkId = null;

async function jaf_ensureLookups() {
    if (jaf_lookupsReady) return jaf_lookupsReady;
    jaf_lookupsReady = (async () => {
        try {
            const [bookJson, coaJson, rcJson] = await Promise.all([
                jel_authFetch(JEL_BASE + '/books/all').then(r => r.json()),
                jel_authFetch(JEL_BASE + '/chart_of_accounts/all?postable_only=1').then(r => r.json()),
                jel_authFetch(JEL_BASE + '/responsibility-center/all').then(r => r.json()),
            ]);
            $jel('jaf-book').innerHTML = '<option value="">Select a book…</option>' +
                (bookJson.data ?? []).map(b => `<option value="${b.book_id}">${jel_esc(b.name)}</option>`).join('');
            JAF_COA = (coaJson.data ?? []).filter(a => a.posting_allowed);
            JAF_RC  = rcJson.data ?? [];
            $jel('jaf-rc').innerHTML = '<option value="">— None —</option>' +
                JAF_RC.map(r => `<option value="${jel_esc(r.rc_id)}">${jel_esc(r.rc_id)} — ${jel_esc(r.rc_name)}</option>`).join('');
            // Lines added before the COA arrived: fill in their account descriptions now.
            document.querySelectorAll('#jaf-lines-tbody .jaf-acct').forEach(el => el.dispatchEvent(new Event('change')));
        } catch (e) {
            jaf_showError('Failed to load form data: ' + e.message);
        }
    })();

    return jaf_lookupsReady;
}

// The NCAs suggested in the Reference No. dropdown — the ones that have no JEV yet. Fetched on EVERY open (not once, like the lookups above): the
// answer changes as JEVs are made. jevId = the JEV being edited, whose own NCA stays in the list. Optional, so a failure here never blocks the form.
async function jaf_loadNcas(jevId) {
    jaf_ncaLoaded = false;
    try {
        const json = await jel_authFetch(`${JEL_API}/journal-entry/ncas${jevId ? '?jev_id=' + encodeURIComponent(jevId) : ''}`).then(r => r.json());
        JAF_NCA = json.success && Array.isArray(json.data) ? json.data : [];
    } catch (e) {
        JAF_NCA = [];
    }
    jaf_ncaLoaded = true;
    jaf_ncaRender();   // if the list is open while it loads
}

/* ── Reference No. ─────────────────────────────────────────
   A searchable dropdown — the same idea as the budget line picker of the Budget Amendment form (form/budget-rev-form.php): click or focus the box and the
   suggested NCAs open under it — the ones that have no JEV yet, newest fiscal year first —, typing narrows them (NCA number, description, fiscal year or amount),
   a pick fills the box with its NCA number, × clears it. The NCA does NOT have to exist: whatever is typed that is not one of the suggestions is offered as
   'Use "…"' and is saved as typed — a JEV can be made for an NCA that has not been entered in the registry yet (it shows up under that NCA once it is).
   What is saved is the NCA number text itself (journal_entry_vouchers.reference_id); the box empty = no NCA. The box's text is the value: leaving it (or Enter, or
   Save) commits what is typed — an NCA number typed in full picks that NCA's row, any other text is kept as it is. */
const JAF_NCA_MAX = 50;   // a long list is cut short, and says so
let jaf_ncaShown = [], jaf_ncaActive = -1;

const jaf_ncaPeso = n => '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const jaf_ncaRef = s => s.reference_id;
// FY · amount · description — whatever the NCA row has (an NCA number that is just typed text has no details)
const jaf_ncaLabel = s => [s.fiscal_year ? 'FY ' + s.fiscal_year : '', s.amount === undefined || s.amount === null ? '' : jaf_ncaPeso(s.amount), s.description || ''].filter(Boolean).join(' · ');
const jaf_ncaSame = (a, b) => String(a.reference_id).trim().toLowerCase() === String(b.reference_id).trim().toLowerCase();
const jaf_ncaText = () => $jel('jaf-nca').value.trim();

// What the box is searching for: nothing while it just shows the picked NCA number (so the whole list opens), else the typed text
function jaf_ncaQuery() {
    const t = jaf_ncaText();
    return (jaf_ncaSel && jaf_ncaSame(jaf_ncaSel, { reference_id: t }) ? '' : t).toLowerCase();
}

function jaf_ncaItems(q) {
    const all = !q ? JAF_NCA : JAF_NCA.filter(s => [jaf_ncaRef(s), s.description, s.fiscal_year ? 'FY ' + s.fiscal_year + ' ' + s.fiscal_year : '', jaf_ncaPeso(s.amount), s.amount]
        .join(' ').toLowerCase().includes(q));
    const items = all.slice(0, JAF_NCA_MAX);
    items.more = all.length - items.length;
    // text that is none of the suggestions (the NCA may not exist yet, or may already have a JEV): offered last, as typed
    const typed = jaf_ncaText();
    if (q && !JAF_NCA.some(s => jaf_ncaSame(s, { reference_id: typed }))) items.push({ reference_id: typed, custom: true });
    return items;
}

function jaf_ncaRender() {
    const list = $jel('jaf-nca-list');
    const add = (cls, text, parent = list, tag = 'li') => { const e = document.createElement(tag); e.className = cls; e.textContent = text; parent.appendChild(e); return e; };
    jaf_ncaShown = jaf_ncaItems(jaf_ncaQuery());
    jaf_ncaActive = -1;
    list.textContent = '';
    jaf_ncaShown.forEach((s, i) => {
        const li = document.createElement('li');
        li.className = 'jaf-opt' + (s.custom ? ' jaf-opt-custom' : jaf_ncaSel && jaf_ncaSame(jaf_ncaSel, s) ? ' is-picked' : '');
        li.setAttribute('role', 'option');
        li.dataset.i = String(i);
        if (s.custom) {
            add('jaf-opt-main', `Use "${s.reference_id}"`, li, 'span');
            add('jaf-opt-sub', 'Not in the list — saved on the JEV as typed (the NCA may not exist yet)', li, 'span');
        } else {
            add('jaf-opt-main', jaf_ncaRef(s), li, 'span');
            add('jaf-opt-amt', jaf_ncaPeso(s.amount), li, 'span');
            const sub = [s.fiscal_year ? 'FY ' + s.fiscal_year : '', s.description || ''].filter(Boolean).join(' · ');
            if (sub) add('jaf-opt-sub', sub, li, 'span');
        }
        list.appendChild(li);
    });
    const real = jaf_ncaShown.filter(s => !s.custom).length;
    if (jaf_ncaShown.more > 0) add('jaf-opt-empty', `Showing the first ${real} of ${real + jaf_ncaShown.more} — type to narrow down`);
    if (!jaf_ncaLoaded) add('jaf-opt-empty', 'Loading…');
    else if (!jaf_ncaShown.length) add('jaf-opt-empty', 'Every NCA already has a JEV — type an NCA number');
}

const jaf_ncaIsOpen = () => !$jel('jaf-nca-list').hidden;
function jaf_ncaOpen() {
    if ($jel('jaf-nca').disabled) return;   // a read-only (non-DRAFT) JEV: nothing to pick
    jaf_ncaRender();
    $jel('jaf-nca-list').hidden = false;
    $jel('jaf-nca').setAttribute('aria-expanded', 'true');
}
function jaf_ncaClose() {
    $jel('jaf-nca-list').hidden = true;
    $jel('jaf-nca').setAttribute('aria-expanded', 'false');
    jaf_ncaActive = -1;
}
function jaf_ncaSetActive(i) {
    const opts = $jel('jaf-nca-list').querySelectorAll('.jaf-opt');
    opts.forEach(o => o.classList.remove('is-active'));
    if (!opts.length) { jaf_ncaActive = -1; return; }
    jaf_ncaActive = (i + opts.length) % opts.length;
    opts[jaf_ncaActive].classList.add('is-active');
    opts[jaf_ncaActive].scrollIntoView({ block: 'nearest' });
}

// the × and the hint follow what is in the box (and the read-only state)
function jaf_ncaSync() {
    const input = $jel('jaf-nca');
    const t = jaf_ncaText();
    $jel('jaf-nca-clear').hidden = !input.value || input.disabled;
    const known = !t ? null : (jaf_ncaSel && jaf_ncaSame(jaf_ncaSel, { reference_id: t }) ? jaf_ncaSel : JAF_NCA.find(s => jaf_ncaSame(s, { reference_id: t })));
    $jel('jaf-nca-hint').textContent = !t ? 'Optional — pick an NCA, or type an NCA number that is not in the list yet.'
        : (known && jaf_ncaLabel(known)) || 'Not a suggested NCA — this NCA number is saved on the JEV as typed.';
}

/** Set the NCA — a JAF_NCA row, or { reference_id } for an NCA number that is only typed text — or none (null): the box shows its NCA number. */
function jaf_ncaSet(s) {
    jaf_ncaSel = s || null;
    const input = $jel('jaf-nca');
    input.value = s ? jaf_ncaRef(s) : '';
    input.title = s ? jaf_ncaLabel(s) || '' : '';
    jaf_ncaSync();
}

// Take what is typed in the box as the NCA number: empty = none; an NCA number typed in full (any case) = that NCA's row; anything else = the text itself
function jaf_ncaCommit() {
    const t = jaf_ncaText();
    if (!t) return jaf_ncaSet(null);
    if (jaf_ncaSel && jaf_ncaSame(jaf_ncaSel, { reference_id: t })) return jaf_ncaSet(jaf_ncaSel);
    jaf_ncaSet(JAF_NCA.find(s => jaf_ncaSame(s, { reference_id: t })) || { reference_id: t });
}

function jaf_ncaPick(i) {
    const s = jaf_ncaShown[i];
    if (!s) return;
    jaf_ncaClose();
    jaf_ncaSet(s.custom ? { reference_id: s.reference_id } : s);
}

function jaf_ncaBind() {
    const input = $jel('jaf-nca'), list = $jel('jaf-nca-list');
    input.addEventListener('focus', jaf_ncaOpen);
    input.addEventListener('click', () => { if (!jaf_ncaIsOpen()) jaf_ncaOpen(); });
    input.addEventListener('input', () => { jaf_ncaSync(); jaf_ncaOpen(); });
    input.addEventListener('blur', () => { jaf_ncaClose(); jaf_ncaCommit(); });
    input.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown')      { e.preventDefault(); if (!jaf_ncaIsOpen()) jaf_ncaOpen(); jaf_ncaSetActive(jaf_ncaActive + 1); }
        else if (e.key === 'ArrowUp')   { e.preventDefault(); if (!jaf_ncaIsOpen()) jaf_ncaOpen(); jaf_ncaSetActive(jaf_ncaActive - 1); }
        else if (e.key === 'Enter' && jaf_ncaIsOpen()) {
            e.preventDefault();   // never act on the form while picking
            if (jaf_ncaActive >= 0) jaf_ncaPick(jaf_ncaActive);
            else { jaf_ncaClose(); jaf_ncaCommit(); }   // nothing highlighted: what is typed is the NCA number
        }
        else if (e.key === 'Escape' && jaf_ncaIsOpen()) { e.preventDefault(); e.stopPropagation(); jaf_ncaClose(); }   // closes the list, not the modal
        else if (e.key === 'Tab') jaf_ncaClose();
    });
    // mousedown (not click) with preventDefault: the box keeps focus, so its blur does not close the list before the pick lands
    list.addEventListener('mousedown', e => {
        e.preventDefault();
        const li = e.target.closest('.jaf-opt');
        if (li) jaf_ncaPick(Number(li.dataset.i));
    });
    $jel('jaf-nca-clear').addEventListener('click', () => { jaf_ncaSet(null); input.focus(); });
    document.addEventListener('mousedown', e => { if (!input.parentElement.contains(e.target)) jaf_ncaClose(); });
}
jaf_ncaBind();

function jaf_setFieldsDisabled(disabled) {
    ['jaf-date', 'jaf-book', 'jaf-classification', 'jaf-rc', 'jaf-nca', 'jaf-particulars'].forEach(id => { $jel(id).disabled = disabled; });
    jaf_ncaClose(); jaf_ncaSync();   // read-only: no list, no ×
    $jel('jaf-btn-save').style.display = disabled ? 'none' : '';
    $jel('jaf-btn-addline').disabled = disabled;
    // Read-only: swap the editable grid for the grouped, static entries table.
    $jel('jaf-edit-wrap').style.display = disabled ? 'none' : '';
    $jel('jaf-ro-wrap').style.display   = disabled ? '' : 'none';
    document.querySelectorAll('#jaf-lines-tbody input, #jaf-lines-tbody select, #jaf-lines-tbody button').forEach(el => { el.disabled = disabled; });
    // Supporting Documents: hide the upload/link controls when read-only — the list (with its
    // Remove buttons already suppressed by jaf_renderAttachments()'s own jaf_readOnly check) stays.
    $jel('jaf-dz').style.display = disabled ? 'none' : '';
    const linkRow = document.querySelector('#jaf-att-card .jaf-att-link-row');
    if (linkRow) linkRow.style.display = disabled ? 'none' : '';
}

async function jaf_openAdd() {
    await Promise.all([jaf_ensureLookups(), jaf_loadNcas(null)]);
    jaf_editId = null;
    jaf_readOnly = false;
    jaf_fundTrackingLinkId = null; // a plain manual Add never links back anywhere
    jaf_bankReconciliationLinkId = null;
    $jel('jaf-modal-title').textContent = 'Add Journal Entry Voucher';
    jaf_hideError();
    $jel('jaf-date').value = new Date().toISOString().slice(0, 10);
    $jel('jaf-book').value = '';
    $jel('jaf-classification').value = 'REGULAR';
    $jel('jaf-rc').value = '';
    jaf_ncaSet(null);
    $jel('jaf-particulars').value = '';
    $jel('jaf-lines-tbody').innerHTML = '';
    jaf_lineSeq = 0;
    jaf_addLine(); jaf_addLine();
    jaf_attachments = [];
    jaf_attDirty = false;
    jaf_existingMultipleNodeId = null;
    jaf_renderAttachments();
    jaf_renderHistory([]); // nothing saved yet — no review history
    jaf_setFieldsDisabled(false);
    $jel('jaf-btn-print').style.display = 'none'; // nothing saved yet — no jev_no to print
    $jel('jaf-overlay').classList.add('open');
}

/**
 * The "Add" form with the Reference No. already filled in — where the Funding Registry's "Create JEV" (an NCA row's Actions menu) lands
 * (`?new_jev_nca=<NCA number>`, see jel_boot()). Nothing else is prefilled: the Book, accounts and amounts are the accountant's to enter, as in any Add.
 * The ID is matched to the suggested NCAs (the ones with no JEV yet) so the field also shows its fiscal year / amount / description; one that is not suggested
 * (it may already have a JEV) is kept as typed text, exactly as if it had been typed in the box — and saved as journal_entry_vouchers.reference_id.
 */
async function jaf_openAddForNca(ncaRef) {
    await jaf_openAdd();
    jaf_ncaSet(JAF_NCA.find(s => jaf_ncaSame(s, { reference_id: ncaRef })) || { reference_id: ncaRef });
}

/**
 * Opens the same "Add" form as jaf_openAdd(), prefilled from a SARO/NCA Registry NCA row
 * (GET /fund_tracking/{id}/jev-prefill — FundTrackingServices::proformaJev(): Dr Cash in Bank-MDS /
 * Cr Subsidy from National Government). The Book/Responsibility Center are still left for the user to
 * pick here, same as any other Add — this only fills in what the source record already determines
 * (date, particulars, accounts, amounts). Saving goes through the exact same POST
 * /voucher/journal-entry/add as a manual entry (jaf_save()); jaf_fundTrackingLinkId just tells that
 * function to link the result back onto fund_tracking.nca_jev_id afterward (POST
 * /fund_tracking/{id}/link-jev — FundTrackingServices::linkJev()).
 *
 * If this NCA was already journalized, redirects to view it instead — same "already" shape
 * CollectionsService's own prefill uses. On any other failure, shows the list-level error banner
 * (the Add form itself never opens, since there'd be nothing valid to show in it).
 *
 * The per-line Sub-Ledger this registry books against (e.g. the NCA's own bank account) has no field
 * on this generic form — folded into each line's Particulars instead ("SL: …") so it's still visible,
 * even though only account_code/debit/credit are actually saved per line here.
 */
async function jaf_openAddFromFundTracking(fundTrackingId) {
    window.PagePreloader?.show();
    try {
        const res = await jel_authFetch(`${JEL_BASE}/fund_tracking/${fundTrackingId}/jev-prefill`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not prepare this Journal Entry Voucher.');
        const d = json.data || {};
        if (d.already) {
            window.location.href = 'JournalEntryVoucher?view_jev=' + encodeURIComponent(d.already.jev_id) + '&status=' + encodeURIComponent(d.already.jev_status || '');
            return;
        }

        await jaf_openAdd();
        jaf_fundTrackingLinkId = fundTrackingId;
        $jel('jaf-modal-title').textContent = 'Add Journal Entry Voucher — from SARO / NCA Registry';
        $jel('jaf-date').value = String(d.jev_date || '').slice(0, 10);
        $jel('jaf-particulars').value = d.particulars || '';
        $jel('jaf-lines-tbody').innerHTML = '';
        jaf_lineSeq = 0;
        (d.lines || []).forEach(l => jaf_addLine({
            account_code: l.account_code,
            description: l.sl_name ? ('SL: ' + l.sl_name) : '',
            debit: l.debit,
            credit: l.credit,
        }));
        jaf_recalc();
        if ((d.warnings || []).length) jaf_showError(d.warnings.join(' '));
    } catch (e) {
        jel_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/**
 * Opens the Add form prefilled from a Bank Reconciliation's adjusting entry (GET
 * /bank-reconciliation/{id}/jev-prefill — BankReconciliationService::jevPrefill(): the bank's net Cash
 * line plus one line per non-zero Per Books Add/Less item, each against its usual contra account where
 * one is known). Same shape/flow as jaf_openAddFromFundTracking() above: Book/Responsibility Center are
 * still left for the user to pick, any line with no known contra account is left blank for the preparer
 * to fill in via this form's own account search, and saving goes through the exact same
 * POST /voucher/journal-entry/add as a manual entry — jaf_bankReconciliationLinkId just tells jaf_save()
 * to link the result back onto bank_reconciliations.jev_id afterward (POST
 * /bank-reconciliation/{id}/link-jev — BankReconciliationService::linkJev()).
 *
 * If this reconciliation already has an adjusting JEV, redirects to view it instead (a reconciliation
 * posts at most one).
 */
async function jaf_openAddFromBankReconciliation(bankReconciliationId) {
    window.PagePreloader?.show();
    try {
        const res = await jel_authFetch(`${JEL_BASE}/bank-reconciliation/${bankReconciliationId}/jev-prefill`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not prepare this Journal Entry Voucher.');
        const d = json.data || {};
        if (d.already) {
            window.location.href = 'JournalEntryVoucher?view_jev=' + encodeURIComponent(d.already.jev_id) + '&status=' + encodeURIComponent(d.already.jev_status || '');
            return;
        }

        await jaf_openAdd();
        jaf_bankReconciliationLinkId = bankReconciliationId;
        $jel('jaf-modal-title').textContent = 'Add Journal Entry Voucher — Bank Reconciliation adjusting entry';
        $jel('jaf-date').value = String(d.jev_date || '').slice(0, 10);
        $jel('jaf-particulars').value = d.particulars || '';
        $jel('jaf-lines-tbody').innerHTML = '';
        jaf_lineSeq = 0;
        (d.lines || []).forEach(l => jaf_addLine({
            account_code: l.account_code,
            description: l.description || '',
            debit: l.debit,
            credit: l.credit,
        }));
        jaf_recalc();
    } catch (e) {
        jel_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Open the Add JEV form prefilled with the year-end closing entry for a fiscal year / book. The lines come from
 * GET /closing_balance (ClosingBalanceService::buildClosingLines) — the same figures the Closing Balance page
 * previews — so the closing JEV is created and approved entirely within this module. If the year is already closed
 * it refuses; if a closing JEV is already pending it opens that one instead of creating a duplicate. */
async function jaf_openAddForClosing(fiscalYr, bookId) {
    window.PagePreloader?.show();
    try {
        const res = await jel_authFetch(`${JEL_BASE}/closing_balance?fiscal_yr=${fiscalYr}&book_id=${bookId}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not prepare the closing entry.');
        const d = json.data || {};
        if (d.is_locked) throw new Error('Fiscal year ' + fiscalYr + ' is already closed for this book.');
        if (d.pending_closing_jev) {   // one is already in the approval chain — open it rather than make another
            window.location.href = 'JournalEntryVoucher?view_jev=' + encodeURIComponent(d.pending_closing_jev.jev_id) + '&status=' + encodeURIComponent(d.pending_closing_jev.status || '');
            return;
        }
        if (Number(d.unposted_count) > 0) throw new Error('Cannot close yet: ' + d.unposted_count + ' Journal Entry Voucher(s) for this year/book are not posted. Post or reverse them first.');
        if (!(d.closing_lines || []).length) throw new Error('No Revenue or Expense activity found for this fiscal year/book — nothing to close.');

        await jaf_openAdd();
        $jel('jaf-modal-title').textContent = 'Add Closing Journal Entry — FY ' + fiscalYr;
        $jel('jaf-date').value = fiscalYr + '-12-31';
        $jel('jaf-book').value = String(bookId);
        $jel('jaf-classification').value = 'CLOSING';
        $jel('jaf-particulars').value = 'Closing Entry — Revenue & Expense sweep to Equity';
        $jel('jaf-lines-tbody').innerHTML = '';
        jaf_lineSeq = 0;
        (d.closing_lines || []).forEach(l => jaf_addLine({
            account_code: l.account_code,
            description: 'Year-end closing',
            debit: Number(l.debit) || 0,
            credit: Number(l.credit) || 0,
        }));
        jaf_recalc();
    } catch (e) {
        jel_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

async function jaf_openEdit(jevId) {
    await jaf_loadForEdit(jevId, false);
}
// A non-DRAFT standalone JEV is already posted/under review — "View" shows it the same way it
// would print (shared print preview, prp_open + prp_jevFromDv) instead of the disabled Add/Edit
// form, so what the user sees matches the document they'd actually print or file.
async function jaf_viewPrint(jevId) {
    window.PagePreloader?.show();
    try {
        const res  = await jel_authFetch(`${JEL_API}/journal-entry/${jevId}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journal Entry Voucher.');
        await prp_open(prp_jevFromDv({}, json.data), { type: 'JEV' });
    } catch (e) {
        jel_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
async function jaf_loadForEdit(jevId, readOnly) {
    await Promise.all([jaf_ensureLookups(), jaf_loadNcas(jevId)]);
    jaf_hideError();
    window.PagePreloader?.show();
    try {
        const res  = await jel_authFetch(`${JEL_API}/journal-entry/${jevId}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journal Entry Voucher.');
        const jev = json.data;

        jaf_editId = jevId;
        jaf_readOnly = readOnly;
        jaf_fundTrackingLinkId = null; // editing/viewing an existing JEV never links anything back
        jaf_bankReconciliationLinkId = null;
        $jel('jaf-modal-title').textContent = readOnly ? `View Journal Entry Voucher — ${jel_esc(jev.jev_no)}` : `Edit Journal Entry Voucher — ${jel_esc(jev.jev_no)}`;
        $jel('jaf-date').value = String(jev.jev_date).slice(0, 10);
        $jel('jaf-book').value = jev.book_id || '';
        $jel('jaf-classification').value = jev.jev_classification || 'REGULAR';
        $jel('jaf-rc').value = (jev.lines ?? []).find(l => l.rc_id)?.rc_id || '';
        // its NCA: the box shows the NCA number the JEV carries — with that NCA's details (the list's own row when it has it, else the one the JEV came
        // with); an ID that no NCA has (it was saved for an NCA that did not exist yet, or the NCA is gone) is kept as it is — just the ID
        const jevRef = String(jev.reference_id ?? '').trim();
        jaf_ncaSet(!jevRef ? null : (JAF_NCA.find(s => jaf_ncaSame(s, { reference_id: jevRef })) || jev.nca || { reference_id: jevRef }));
        $jel('jaf-particulars').value = jev.particulars || '';
        $jel('jaf-lines-tbody').innerHTML = '';
        jaf_lineSeq = 0;
        (jev.lines ?? []).forEach(l => jaf_addLine(l));
        if ((jev.lines ?? []).length < 2) { jaf_addLine(); jaf_addLine(); }
        jaf_recalc();

        jaf_attachments = (jev.file_attachments ?? []).map(a => ({
            document_name: a.file_meta?.document_name || 'Supporting Document',
            link: a.file_meta?.link || null,
            size: null,
        }));
        jaf_attDirty = false;
        jaf_existingMultipleNodeId = jev.multiple_node_id || null;
        jaf_renderAttachments();
        jaf_renderHistory(jev.status_history ?? []);

        if (readOnly) jaf_renderReadOnlyEntries(jev.lines);
        jaf_setFieldsDisabled(readOnly);
        $jel('jaf-btn-print').style.display = ''; // a saved JEV always has a jev_no to print
        $jel('jaf-overlay').classList.add('open');
    } catch (e) {
        jaf_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function jaf_close() {
    $jel('jaf-overlay').classList.remove('open');
}

// Print this standalone JEV via the shared print preview — re-fetches rather than reusing
// in-memory form state, so Print always reflects what was actually saved (see jaf_viewPrint).
async function jaf_print() {
    if (!jaf_editId) return;
    await jaf_viewPrint(jaf_editId);
}

function jaf_addLine(line) {
    const id = ++jaf_lineSeq;
    const tr = document.createElement('tr');
    tr.id = `jaf-line-${id}`;
    tr.innerHTML = `
        <td class="jaf-line-no" style="text-align:center;color:var(--afims-text-muted,#62657E);"></td>
        <td><input type="text" class="nha-filter-input jaf-acct" style="width:100%;" placeholder="Select / search account code or name…" value="${jel_esc(jaf_acctLabel(line?.account_code))}"></td>
        <td><input type="text" class="nha-filter-input jaf-desc" style="width:100%;" placeholder="Particulars / sub-ledger (optional)" value="${jel_esc(line?.description)}"></td>
        <td><input type="text" inputmode="decimal" autocomplete="off" class="nha-filter-input jaf-debit text-end" style="width:100%;" placeholder="0.00" value="${line?.debit > 0 ? Number(line.debit).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ''}" oninput="jaf_onAmountInput(this, 'debit')" onfocus="jaf_unformatAmountField(this)" onblur="jaf_formatAmountField(this)"></td>
        <td><input type="text" inputmode="decimal" autocomplete="off" class="nha-filter-input jaf-credit text-end" style="width:100%;" placeholder="0.00" value="${line?.credit > 0 ? Number(line.credit).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ''}" oninput="jaf_onAmountInput(this, 'credit')" onfocus="jaf_unformatAmountField(this)" onblur="jaf_formatAmountField(this)"></td>
        <td><button type="button" class="jaf-remove-btn" title="Remove line" onclick="jaf_removeLine(${id})">&times;</button></td>
    `;
    $jel('jaf-lines-tbody').appendChild(tr);
    tr.querySelectorAll('input').forEach(el => el.addEventListener('input', jaf_recalc));
    // Searchable select over the chart of accounts: type a code or part of the name, click a match.
    // The box then holds "code — name"; anything not picked from the list is left as typed (and
    // rejected at save time if it isn't a real code).
    const acctInput = tr.querySelector('.jaf-acct');
    nhaSearchableSelect(acctInput, JAF_COA.map(a => ({ value: a.account_code, label: a.account_code + JAF_SEP + a.account_title })),
        (opt, input) => { if (opt) input.value = jaf_acctLabel(opt.value); });
    // Re-opening a filled box selects its text so typing replaces it, and the list still matches
    // (each option's label is the same "code — name" string the box holds).
    acctInput.addEventListener('focus', () => acctInput.select());
    jaf_renumberLines();
}
const JAF_SEP = ' — ';
// The Account Code box holds "code — name"; everything that needs the bare code strips the name.
function jaf_codeOf(v) { return String(v ?? '').split(JAF_SEP)[0].trim(); }
function jaf_acctTitle(code) {
    return JAF_COA.find(a => a.account_code === jaf_codeOf(code))?.account_title || '';
}
function jaf_acctLabel(code) {
    const t = jaf_acctTitle(code);
    return t ? code + JAF_SEP + t : (code ?? '');
}
// Read-only entries (non-DRAFT JEV): one row per account — debit rows first, credit rows indented —
// the account title on top, the line's own description muted beneath, and a bold Total row.
function jaf_renderReadOnlyEntries(lines) {
    const num = n => Number(n) > 0 ? jel_peso(n).replace(/^₱\s*/, '') : '';
    const groups = [];
    const byCode = new Map();
    (lines ?? []).forEach(l => {
        if (!byCode.has(l.account_code)) {
            const g = { code: l.account_code, title: l.account_title || jaf_acctTitle(l.account_code), subs: [], debit: 0, credit: 0 };
            byCode.set(l.account_code, g);
            groups.push(g);
        }
        const g = byCode.get(l.account_code);
        if (l.description) g.subs.push(l.description);
        g.debit  += Number(l.debit)  || 0;
        g.credit += Number(l.credit) || 0;
    });
    const isCr = g => !(g.debit > 0) && g.credit > 0;
    const ordered = groups.filter(g => !isCr(g)).concat(groups.filter(isCr));
    const totalDebit  = ordered.reduce((s, g) => s + g.debit, 0);
    const totalCredit = ordered.reduce((s, g) => s + g.credit, 0);
    const bad = Math.abs(totalDebit - totalCredit) > 0.005;
    const rows = ordered.map(g => `<tr>
        <td class="jaf-col-code${isCr(g) ? ' jaf-ap-cr' : ''}">${jel_esc(g.title ? g.code + JAF_SEP + g.title : g.code)}</td>
        <td>${g.subs.map(s => `<div class="jaf-ap-sub">${jel_esc(s)}</div>`).join('')}</td>
        <td class="jaf-col-amt">${num(g.debit)}</td>
        <td class="jaf-col-amt">${num(g.credit)}</td>
    </tr>`).join('');
    $jel('jaf-ro-wrap').innerHTML = `<table class="jaf-ap-table">
        <thead><tr>
            <th style="width:340px;">Account Code</th><th>Account Description</th>
            <th class="jaf-col-amt" style="width:170px;">Debit</th><th class="jaf-col-amt" style="width:170px;">Credit</th>
        </tr></thead>
        <tbody>${rows}
            <tr class="jaf-ap-total${bad ? ' jaf-ap-bad' : ''}"><td></td><td>Total</td>
                <td class="jaf-col-amt">${num(totalDebit)}</td><td class="jaf-col-amt">${num(totalCredit)}</td></tr>
        </tbody></table>`;
}
function jaf_removeLine(id) {
    const tr = $jel(`jaf-line-${id}`);
    tr?._acctDropdown?.remove(); // the dropdown panel lives on <body>, not inside the row — drop it too
    tr?.remove();
    jaf_renumberLines();
    jaf_recalc();
}
// Keeps the leading "#" column in sync (01, 02, …) whenever a line is added/removed.
function jaf_renumberLines() {
    document.querySelectorAll('#jaf-lines-tbody tr').forEach((tr, idx) => {
        const cell = tr.querySelector('.jaf-line-no');
        if (cell) cell.textContent = String(idx + 1).padStart(2, '0');
    });
}
// Account Code — a type-to-filter combobox against JAF_COA (1,100+ postable accounts; a plain
// <select> would be unusable at that size), same dropdown pattern as Collections' own line account
// picker (collections-page.php wireColLineCoaSearch()): click opens it showing every account, typing
// narrows it, and every row shows the code and title together ("1-01-02-020 — Cash in Bank…").
// The dropdown panel is appended to <body> and positioned with position:fixed from the input's own
// bounding rect, not nested inside the table cell — same reasoning as Collections' version: the table
// sits inside an `overflow-x:auto` wrapper, which forces overflow-y to `auto` too, silently clipping an
// absolutely-positioned child extending below the row.
function jaf_wireAcctSearch(tr) {
    const wrap    = tr.querySelector('.jaf-acct-wrap');
    const input   = tr.querySelector('.jaf-acct');
    const descEl  = tr.querySelector('.jaf-acct-desc');
    const dropdown = document.createElement('div');
    dropdown.className = 'jaf-acct-dropdown';
    dropdown.style.cssText = 'display:none;position:fixed;background:#fff;border:1px solid #E4ECF2;border-radius:6px;max-height:220px;overflow-y:auto;z-index:10000;box-shadow:0 4px 12px rgba(0,0,0,.15);';
    document.body.appendChild(dropdown);

    function positionDropdown() {
        const rect = input.getBoundingClientRect();
        dropdown.style.left  = rect.left + 'px';
        dropdown.style.top   = (rect.bottom + 2) + 'px';
        dropdown.style.width = Math.max(rect.width, 280) + 'px'; // wider than the collapsed code box alone, so code + title fit on one line
    }
    // " - " + title, not the bare title — reads as one line with the code: "1-04-03-020 - Work-in-
    // Process Inventory" (hidden while .jaf-acct-editing — see the CSS — so it never fights the typed
    // search query for room).
    function showAcctDesc() {
        const hit = (typeof JAF_COA !== 'undefined' && Array.isArray(JAF_COA))
            ? JAF_COA.find(a => a.account_code === input.value.trim()) : null;
        descEl.textContent = hit ? (' - ' + hit.account_title) : '';
    }
    // Leaving the field (a selection made, or focus lost elsewhere): back to the collapsed
    // code + muted-title display. Only ever called from an outside click or a selection — never from
    // the input's own 'blur', which can fire before a dropdown item's 'click' and hide it first.
    function closeDropdown() {
        dropdown.style.display = 'none';
        wrap.classList.remove('jaf-acct-editing');
        showAcctDesc();
    }
    function renderDropdown(query) {
        const q = query.trim().toLowerCase();
        const pool = (typeof JAF_COA !== 'undefined' && Array.isArray(JAF_COA)) ? JAF_COA : [];
        const matches = (q ? pool.filter(a =>
            a.account_code.toLowerCase().includes(q) || a.account_title.toLowerCase().includes(q)
        ) : pool).slice(0, 50);

        dropdown.innerHTML = matches.length
            ? matches.map(a => `<div class="jaf-acct-item" data-code="${jel_esc(a.account_code)}" style="padding:7px 12px;cursor:pointer;font-size:12.5px;border-bottom:1px solid #F4F7FA;"><strong>${jel_esc(a.account_code)}</strong> — ${jel_esc(a.account_title)}</div>`).join('')
            : '<div style="padding:8px 12px;font-size:12px;color:var(--afims-text-muted,#62657E);">No matching accounts</div>';
        dropdown.querySelectorAll('.jaf-acct-item').forEach(item => {
            item.addEventListener('mouseover', () => item.style.background = '#F4F7FA');
            item.addEventListener('mouseout', () => item.style.background = 'transparent');
            item.addEventListener('click', () => {
                input.value = item.dataset.code;
                closeDropdown();
                jaf_recalc();
            });
        });
    }
    input.addEventListener('focus', () => { wrap.classList.add('jaf-acct-editing'); positionDropdown(); renderDropdown(input.value); dropdown.style.display = 'block'; });
    input.addEventListener('input', () => { positionDropdown(); renderDropdown(input.value); dropdown.style.display = 'block'; });
    input.addEventListener('change', showAcctDesc); // refreshed once JAF_COA arrives — see jaf_ensureLookups()
    // The muted title takes up most of the box visually, but it's a plain <span>, not the input — a
    // click there wouldn't otherwise focus anything. Clicking the wrapper itself (not already on the
    // input, which handles its own focus/caret placement) focuses it, same as clicking any other
    // combobox.
    wrap.addEventListener('mousedown', e => { if (e.target !== input) { e.preventDefault(); input.focus(); } });
    document.addEventListener('mousedown', e => { if (!wrap.contains(e.target) && !dropdown.contains(e.target)) closeDropdown(); });
    window.addEventListener('scroll', () => { closeDropdown(); }, true);
    window.addEventListener('resize', () => { closeDropdown(); });

    showAcctDesc();
    return dropdown;
}
// A line is either a debit or a credit, never both — clearing the other side when one is typed
// into mirrors readone.php's vje_ grid convention.
function jaf_onAmountInput(el, side) {
    el.value = el.value.replace(/[^0-9.,]/g, ''); // free text now (for the comma formatting), but still amount-only
    const tr = el.closest('tr');
    if (side === 'debit' && jaf_parseAmount(el.value) > 0) tr.querySelector('.jaf-credit').value = '';
    if (side === 'credit' && jaf_parseAmount(el.value) > 0) tr.querySelector('.jaf-debit').value = '';
    jaf_recalc();
}
// Comma-formatted Debit/Credit fields: plain text inputs (not type=number, which can't display
// "20,000,000") — jaf_parseAmount() strips the commas back out before use, jaf_formatAmountField()/
// jaf_unformatAmountField() switch a field between the two on blur/focus.
function jaf_parseAmount(v) {
    return parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
}
function jaf_formatAmountField(el) {
    const n = jaf_parseAmount(el.value);
    el.value = n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
}
function jaf_unformatAmountField(el) {
    const n = jaf_parseAmount(el.value);
    el.value = n ? String(n) : '';
}
// Every line shares the header-level Responsibility Center (jaf-rc) — there is no per-line RC
// control anymore.
function jaf_collectLines() {
    const rcId = $jel('jaf-rc').value.trim();
    return [...document.querySelectorAll('#jaf-lines-tbody tr')].map(tr => ({
        account_code: jaf_codeOf(tr.querySelector('.jaf-acct').value),
        description : tr.querySelector('.jaf-desc').value.trim(),
        rc_id       : rcId,
        debit       : jaf_parseAmount(tr.querySelector('.jaf-debit').value),
        credit      : jaf_parseAmount(tr.querySelector('.jaf-credit').value),
    })).filter(l => l.account_code || l.debit || l.credit);
}
function jaf_recalc() {
    const lines = jaf_collectLines();
    const totalDebit  = lines.reduce((s, l) => s + l.debit, 0);
    const totalCredit = lines.reduce((s, l) => s + l.credit, 0);
    $jel('jaf-total-debit').textContent  = jel_peso(totalDebit);
    $jel('jaf-total-credit').textContent = jel_peso(totalCredit);
    const msg = $jel('jaf-balance-msg');
    const balanced = lines.length >= 2 && totalDebit > 0 && Math.abs(totalDebit - totalCredit) < 0.005;
    msg.textContent = balanced ? '✓ Balanced' : 'Debits and credits must balance (≥2 lines).';
    msg.style.color = balanced ? 'var(--afims-success,#1D8A4C)' : 'var(--afims-danger,#C0392B)';
}

/* ── Supporting Documents (optional — same fims.file_attachments / multiple_node_id convention as
   voucher/form.php's vf_ Attachments card; see FileUploadServices) ──
   Each file uploads to storage (POST /upload/file) as soon as it's picked — jaf_attachments just
   tracks the resulting {document_name, link} entries. The batch itself (multiple_node_id) is only
   registered — via POST /upload/multi-upload — when the Journal Entry is actually saved, see
   jaf_persistAttachments(). ─────────────────────────────────────────────────────────────────────── */
const JAF_ATT_MAX_BYTES = 26214400; // 25MB — mirrors FileUploadServices' own limit
let jaf_attachments = [];             // staged Supporting Documents: { document_name, link, size, uploading }
let jaf_attDirty = false;             // true once the attachments list has changed since open
let jaf_existingMultipleNodeId = null; // this JEV's current multiple_node_id (edit mode), reused as-is when attachments weren't touched

function jaf_onAttDrop(e) {
    e.preventDefault();
    $jel('jaf-dz').classList.remove('drag-over');
    if (e.dataTransfer.files?.length) jaf_stageAttFiles(e.dataTransfer.files);
}
function jaf_onAttChange(e) {
    if (e.target.files?.length) jaf_stageAttFiles(e.target.files);
    e.target.value = '';
}

async function jaf_stageAttFiles(fileList) {
    for (const file of Array.from(fileList)) {
        if (file.size > JAF_ATT_MAX_BYTES) {
            jel_showError(`"${file.name}" is over the 25MB limit and was not added.`);
            continue;
        }
        const row = { document_name: file.name.replace(/\.[^./]+$/, ''), link: null, size: file.size, uploading: true };
        jaf_attachments.push(row);
        jaf_renderAttachments();

        const form = new FormData();
        form.append('file', file);
        try {
            const res  = await jel_authFetch(`${JEL_BASE}/upload/file`, { method: 'POST', body: form });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Upload failed.');
            row.link = json.link;
            row.uploading = false;
            jaf_attDirty = true;
        } catch (e) {
            jaf_attachments = jaf_attachments.filter(r => r !== row);
            jel_showError(`Failed to upload "${file.name}": ${e.message}`);
        }
        jaf_renderAttachments();
    }
}

function jaf_removeAttachment(idx) {
    jaf_attachments.splice(idx, 1);
    jaf_attDirty = true;
    jaf_renderAttachments();
}

/** A typed reference (Google Drive, SharePoint, etc.) instead of an uploaded file — same
    fims.ip_filemeta.link convention FileUploadServices already accepts either way. */
function jaf_addLinkAttachment() {
    const nameEl = $jel('jaf-att-link-name');
    const urlEl  = $jel('jaf-att-link-url');
    const name = nameEl.value.trim();
    const url  = urlEl.value.trim();
    if (!name || !url) { jel_showError('Enter both a document name and a link.'); return; }
    if (!/^https?:\/\//i.test(url)) { jel_showError('Link must start with http:// or https://'); return; }
    jaf_attachments.push({ document_name: name, link: url, size: null });
    jaf_attDirty = true;
    nameEl.value = '';
    urlEl.value  = '';
    jaf_renderAttachments();
}

function jaf_renderAttachments() {
    $jel('jaf-att-list').innerHTML = jaf_attachments.map((a, idx) => {
        const isLink = /^https?:\/\//i.test(a.link || '');
        const name   = isLink
            ? `<a href="${jel_esc(a.link)}" target="_blank" rel="noopener noreferrer">${jel_esc(a.document_name)}</a>`
            : jel_esc(a.document_name);
        const removeBtn = jaf_readOnly ? '' : `<button type="button" class="jaf-att-remove" title="Remove" onclick="jaf_removeAttachment(${idx})">&times;</button>`;
        return `<div class="jaf-att-row">
            <span class="jaf-att-name" title="${jel_esc(a.document_name)}">${a.uploading ? '⏳ ' : ''}${name}${a.size ? ' <small>(' + jaf_fmtSize(a.size) + ')</small>' : ''}</span>
            ${removeBtn}
        </div>`;
    }).join('');
}

// Review History — one row per status change from fims.status_change_log (status, who, when, remarks).
// A log row's `status` is the status the JEV was moved TO, and `actor_name` is who made that move —
// i.e. the officer of the PREVIOUS stage. Labelling the row with the target status next to that
// officer's name reads as if they hold the target role (e.g. "For Division Manager — Carla" when Carla is
// the Section Chief who endorsed it), so each row is labelled by the actor's role + the action instead.
const JAF_HISTORY_STEP = {
    FOR_SECTION_CHIEF:      { role: 'Prepared by',      action: 'Submitted to Section Chief' },
    FOR_DIVISION_MANAGER:   { role: 'Section Chief',    action: 'Endorsed to Division Manager' },
    FOR_DEPARTMENT_MANAGER: { role: 'Division Manager', action: 'Endorsed to Department Manager' },
    POSTED:                 { role: 'Department Manager', action: 'Approved & Posted' },
};
function jaf_renderHistory(rows) {
    const card = $jel('jaf-history-card');
    if (!rows.length) { card.style.display = 'none'; $jel('jaf-history-list').innerHTML = ''; return; }
    $jel('jaf-history-list').innerHTML = rows.map(h => {
        const step = JAF_HISTORY_STEP[h.status] || { role: '', action: h.status || '—' };
        return `<div class="jaf-att-row" style="align-items:flex-start;">
            <div style="flex:1;font-size:var(--fs-base);">
                <div><strong>${jel_esc(h.actor_name) || '—'}</strong>${step.role ? ` <span style="color:var(--afims-text-muted,#62657E);font-size:var(--fs-sm);">· ${jel_esc(step.role)}</span>` : ''}</div>
                <div style="margin-top:2px;"><span style="color:var(--afims-text-muted,#62657E);font-size:var(--fs-sm);">${jel_esc(step.action)}</span></div>
                <div style="margin-top:4px;white-space:pre-wrap;${h.remarks ? '' : 'color:var(--afims-text-muted,#62657E);font-style:italic;'}">${h.remarks ? jel_esc(h.remarks) : 'No remarks'}</div>
            </div>
        </div>`;
    }).join('');
    card.style.display = '';
}

function jaf_fmtSize(bytes) {
    return bytes >= 1024 * 1024 ? (bytes / (1024 * 1024)).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB';
}

/**
 * Registers the staged files as one Supporting Documents batch (POST /upload/multi-upload) and
 * returns the multiple_node_id to save on the Journal Entry — null if there's nothing to attach, or
 * undefined if attachments haven't changed since this JEV was opened (jaf_attDirty), in which case
 * the caller reuses whatever multiple_node_id the JEV already has.
 */
async function jaf_persistAttachments() {
    if (!jaf_attDirty) return undefined;
    if (!jaf_attachments.length) return null;

    const file_data = jaf_attachments.filter(a => a.link).map(a => ({ document_name: a.document_name, link: a.link }));
    if (!file_data.length) return null;

    const res  = await jel_authFetch(`${JEL_BASE}/upload/multi-upload`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ file_data }),
    });
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Failed to save attachments.');
    return json.multiple_node_id;
}

async function jaf_save() {
    jaf_hideError();
    // The Reference No.: the NCA number in the box (typed text is committed first); empty = null, which takes an existing one off
    jaf_ncaCommit();
    const body = {
        jev_date    : $jel('jaf-date').value,
        book_id     : $jel('jaf-book').value,
        jev_classification : $jel('jaf-classification').value || 'REGULAR',
        particulars : $jel('jaf-particulars').value.trim(),
        reference_id     : jaf_ncaSel ? jaf_ncaSel.reference_id : null,
        lines       : jaf_collectLines(),
    };
    window.PagePreloader?.show();
    try {
        const persistedNodeId = await jaf_persistAttachments();
        body.multiple_node_id = persistedNodeId === undefined ? jaf_existingMultipleNodeId : persistedNodeId;

        const url    = jaf_editId ? `${JEL_API}/journal-entry/update/${jaf_editId}` : `${JEL_API}/journal-entry/add`;
        const method = jaf_editId ? 'PUT' : 'POST';
        const res    = await jel_authFetch(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
        const json   = await res.json();
        if (!json.success) throw new Error((json.errors?.length ? json.errors.join('\n') : null) || json.message || 'Failed to save.');

        // Opened from the SARO/NCA Registry (jaf_openAddFromFundTracking()) — link this NCA back onto
        // the JEV just created. Best-effort: the JEV itself is already saved at this point, so a link
        // failure is reported but doesn't undo the save or block closing the form.
        if (!jaf_editId && jaf_fundTrackingLinkId && json.data?.jev_id) {
            try {
                const linkRes  = await jel_authFetch(`${JEL_BASE}/fund_tracking/${jaf_fundTrackingLinkId}/link-jev`, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ jev_id: json.data.jev_id }),
                });
                const linkJson = await linkRes.json();
                if (!linkJson.success) jel_showError(linkJson.message || 'Saved, but could not link this JEV back to the SARO/NCA Registry.');
            } catch (e) { jel_showError('Saved, but could not link this JEV back to the SARO/NCA Registry.'); }
        }
        jaf_fundTrackingLinkId = null;

        // Opened from Bank Reconciliation (jaf_openAddFromBankReconciliation()) — same best-effort link-back.
        if (!jaf_editId && jaf_bankReconciliationLinkId && json.data?.jev_id) {
            try {
                const linkRes  = await jel_authFetch(`${JEL_BASE}/bank-reconciliation/${jaf_bankReconciliationLinkId}/link-jev`, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ jev_id: json.data.jev_id }),
                });
                const linkJson = await linkRes.json();
                if (!linkJson.success) jel_showError(linkJson.message || 'Saved, but could not link this JEV back to the Bank Reconciliation.');
            } catch (e) { jel_showError('Saved, but could not link this JEV back to the Bank Reconciliation.'); }
        }
        jaf_bankReconciliationLinkId = null;

        jaf_close();
        jel_page = 1;
        jel_load();
    } catch (e) {
        jaf_showError(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

// Advance a standalone JEV one step along the review chain (and post it on the final step). Mirrors the
// payment-JEV chain — server re-checks RC-012/sysadmin and the allowed transition (changeJevStatus()).
// Nothing executes on click: this just opens the remarks confirmation modal (jrm_). The status change
// itself only runs from jrm_proceed(); Cancel / X / Esc / backdrop click just close it.
let jrm_pending = null; // { jevId, status } awaiting Proceed

function jaf_jevStatus(jevId, status, btn) {
    jrm_pending = { jevId, status };
    $jel('jrm-title').textContent = 'Confirm — ' + status.replace(/_/g, ' ').toLowerCase().replace(/\b\w/g, c => c.toUpperCase());
    $jel('jrm-msg').textContent = `Move this Journal Entry to ${status.replace(/_/g, ' ')}?${status === 'POSTED' ? ' This posts it to the General Ledger.' : ''}`;
    $jel('jrm-remarks').value = '';
    $jel('jrm-error').style.display = 'none';
    $jel('jrm-proceed').disabled = false;
    $jel('jrm-overlay').classList.add('open');
    setTimeout(() => $jel('jrm-remarks').focus(), 50);
}

function jrm_close() {
    $jel('jrm-overlay').classList.remove('open');
    jrm_pending = null;
}

async function jrm_proceed() {
    if (!jrm_pending) return;
    const { jevId, status } = jrm_pending;
    const remarks = $jel('jrm-remarks').value.trim();
    $jel('jrm-error').style.display = 'none';
    $jel('jrm-proceed').disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await jel_authFetch(`${JEL_API}/journal-entry/${jevId}/jev-status`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status, remarks }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to update the Journal Entry.');
        jrm_close();
        jel_load();
    } catch (e) {
        // Keep the modal open so the remarks aren't lost; show the failure inside it.
        $jel('jrm-error-msg').textContent = e.message;
        $jel('jrm-error').style.display = 'flex';
        $jel('jrm-proceed').disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}

async function jaf_delete(jevId, btn) {
    if (!confirm('Delete this draft Journal Entry Voucher? This cannot be undone.')) return;
    if (btn) btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await jel_authFetch(`${JEL_API}/journal-entry/delete/${jevId}`, { method: 'DELETE' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to delete.');
        jel_load();
    } catch (e) {
        jel_showError(e.message);
    } finally {
        if (btn) btn.disabled = false;
        window.PagePreloader?.hide();
    }
}

function jaf_showError(msg) { $jel('jaf-error').style.display = 'flex'; $jel('jaf-error-msg').textContent = msg; }
function jaf_hideError()    { $jel('jaf-error').style.display = 'none'; }
document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if ($jel('jrm-overlay')?.classList.contains('open')) jrm_close();       // topmost first
    else if ($jel('jaf-overlay')?.classList.contains('open')) jaf_close();
});
$jel('jrm-overlay')?.addEventListener('mousedown', e => { if (e.target === e.currentTarget) jrm_close(); });
</script>
<?php
// Print → the shared print preview (prp_open + prp_jevFromDv).
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
