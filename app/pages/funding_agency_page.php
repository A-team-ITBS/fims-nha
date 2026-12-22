<?php

namespace PHPMaker2024\FIMS;

/**
 * funding_agency_page.php — "Funding Agency" (menu: Funding Agency; view views/FundingAgencyPage.php): the register of the agencies that fund, and for each one the General
 * Ledger (GL) and Subsidiary Ledger (SL) account it uses —  Agency / Fund Cluster  →  General Ledger (GL)  →  Subsidiary Ledger (SL).
 *
 *   1 · Agency / Fund Cluster   fims.agency — the sample data is the client's 20 funding agencies (DPWH, DOTR, Pasig LGU, PCSO, … seed 48; before 12-10 it was the 40 UACS departments of their "Unified Accounts Code Structure" PDF) plus NDRRMC (12-10: the Funding Agency of the NDRRMC records); more can be added.
 *                               Its Fund Cluster is free text (e.g. "01 - Regular Agency Fund").
 *   2 · General Ledger (GL)     taken from the CHART OF ACCOUNTS by the account code: the 4-segment code, e.g. 1-06-03-010 Road Networks  (fims.agency.coa_account_id).
 *   3 · Subsidiary Ledger (SL)  the child of that GL account with the 5th segment, e.g. 1-06-03-010-01 ABC Construction – EDSA Widening Project  (fims.agency.sl_code — an account_id,
 *                               the same convention as the vendors and bank accounts). Like the Vendor form: pick an existing sub-ledger under the GL account, or type a title and
 *                               "+ Create Sub-Ledger Account" (POST /accounting/sl/create — the next GL-NN under it) and it is picked.
 *                               Nothing is recommended or pre-picked (12-16, the user's call): the GL pick list is plain code order (AgencyServices::glOptions()) and the GL of a NEW agency starts BLANK.
 *                               A NEW agency saved with no GL gets none (saved bare); with a GL picked and no SL, the sub-ledger is made for it — titled with the agency name (or what is typed in
 *                               "New Sub-Ledger Title"), under the GL, in the same transaction (POST /agency/add `auto_ledger` — AgencyServices::create()).
 *
 * The tools are the Vendor page's (vendors-page.php + form/vendor-form.php): every row has an Actions menu with Edit (the whole agency), Delete (also in the Edit form's footer; greyed out for an agency
 * a fund record names) and Link SL (a small window that only sets
 * the GL → SL — PATCH /agency/update/{id} with coa_account_id + sl_code); the Add / Edit form carries the same "Chart of Accounts Assignment" block (1. GL, 2. Sub-Ledger, the
 * "GL: …" / "Selected: …" boxes, the "no child accounts yet" note, New Sub-Ledger Title + Create). That block is ONE piece of code (fag_block) used by both windows, ids prefixed
 * fag-form- (the form) and fag-lk- (Link SL). The pickers still read /agency/gl-options and /agency/sl-options — they keep the agency's rules (Active accounts, a 4-segment GL).
 *
 * Bank Account (12-21): the agency's bank account is a fourth, optional field of the Add / Edit form (a searchable list of fims.bank_accounts — GET /bank-management/all, read when the form opens —
 * saved as fims.agency.bank_account_id, "02 - alter_table/110"), and a column of the table. The Trust Fund / NDRRMC form shows it when that agency is picked and saves it on the fund record
 * (fims.fund_tracking.bank_account_id); changing it here does not rewrite fund records already saved — each keeps the account it was saved with.
 *
 * No tables of its own: the GL / SL are columns of the agency, and the two pickers read the chart of accounts. The table lists every agency (name, acronym, status,
 * GL and Sub-Ledger); Edit changes all of it. The agency's NAME is stored as text on the fund records that use it, so the API still counts them (`fund_count`, not shown in the table): a rename
 * follows into those records, and an agency a fund record names cannot be deleted — the form says so and disables Delete (set it Inactive). Prefix: fag_ / FAG_. API: GET /agency/register, /agency/gl-options, /agency/sl-options/{gl account_id}; POST /agency/add; PATCH /agency/update/{id};
 * DELETE /agency/delete/{id}  (AgencyServices). fims.agency has updated_at (stamped by every edit — the Edit form and Link SL) and deleted_at (Delete is a SOFT delete: it only sets
 * deleted_at, the row stays and is hidden everywhere; "02 - alter_table/106"). Nothing on this page shows either column.
 */
$_fag_api = Config('API.FIMS_URL');

// The "1. Select GL Account / 2. Select or Create Sub-Ledger" block — the Vendor form's "Chart of Accounts Assignment". {P} is the id prefix: it is printed once in the Add / Edit window (fag-form-)
// and once in the Link SL window (fag-lk-), and fag_block() (below) drives either.
$_fag_ledger_html = <<<'HTML'
<p class="fag-step">1. Select GL Account</p>
<div class="fag-field">
    <label class="fag-lbl" for="{P}gl">Search GL Account <span class="fag-opt">(optional)</span></label>
    <div class="fag-combo">
        <input type="text" class="fag-in" id="{P}gl" placeholder="Search the chart of accounts — code or title…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="{P}gl-list" aria-autocomplete="list">
        <ul class="fag-pick" id="{P}gl-list" role="listbox" hidden></ul>
    </div>
    <div class="fag-hint">The GL account is the 4-segment code, e.g. 1-06-03-010 — search the chart of accounts by code or title.</div>
    <div class="fag-sel" id="{P}gl-box"></div>
</div>

<div class="fag-sl-sect is-off" id="{P}sl-sect">
    <p class="fag-step">2. Select or Create Sub-Ledger (Child Account)</p>
    <div class="fag-field">
        <label class="fag-lbl" for="{P}sl">Search Sub-Ledger <span class="fag-opt">(optional)</span></label>
        <div class="fag-combo">
            <input type="text" class="fag-in" id="{P}sl" placeholder="Select a GL account first…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="{P}sl-list" aria-autocomplete="list" disabled>
            <ul class="fag-pick" id="{P}sl-list" role="listbox" hidden></ul>
        </div>
        <div class="fag-hint">Pick an existing child account under this GL, or create a new one below. A sub-ledger is the 5th segment under the GL account, e.g. 1-06-03-010-01.</div>
        <div class="fag-note" id="{P}sl-empty" hidden>No child accounts exist under this GL account yet. Create one below.</div>
        <div class="fag-hint fag-auto" id="{P}sl-auto" hidden></div>
        <div class="fag-sel" id="{P}sl-box"></div>
    </div>
    <div class="fag-new-sl">
        <label class="fag-lbl" for="{P}sl-new">New Sub-Ledger Title</label>
        <div class="fag-inline">
            <input type="text" class="fag-in" id="{P}sl-new" maxlength="255" placeholder="e.g., DEPARTMENT OF PUBLIC WORKS AND HIGHWAYS" autocomplete="off" disabled>
            <button type="button" class="nha-btn nha-btn-primary" id="{P}sl-create" disabled>+ Create Sub-Ledger Account</button>
        </div>
        <div class="fag-hint">Not in the list above? Type a title and click Create — it is added to the Chart of Accounts under the GL account and picked here.</div>
    </div>
</div>
HTML;
?>

<?php /* GetUrl() without a leading slash adds the app's base path (the app may live in a sub-folder / virtual directory), and the
          cache-buster is read from the file next to this page, not from DOCUMENT_ROOT — so a changed stylesheet is never served
          from a browser's stale cache. */ ?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
/* ── Funding Agency ─────────────────────────────────────────────────────────── scoped to .nha-root so it picks up the nha-fims.css tokens */
.nha-root .fag-open { cursor: pointer; font-weight: 600; color: var(--afims-heading-fill, #000E3E); }
.nha-root .fag-open:hover, .nha-root .fag-open:focus { text-decoration: underline; outline: none; }
.nha-root .fag-acr { display: inline-block; margin-left: 6px; padding: 1px 8px; font-size: 11px; font-weight: 700; border-radius: 999px; background: var(--blue-bg, #E6EBF6); color: var(--afims-primary-text, #0035A9); }

/* the Add / Edit and Link SL windows: .nha-modal is a flex column capped at 90vh whose body scrolls — but the <form> sits between the two, so it must be the flex column too, or a tall form
   (the sub-ledger block made it one) overflows the window and its footer (Delete / Cancel / Save) is clipped with nothing to scroll */
.nha-root .nha-overlay .nha-modal > form { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; margin: 0; }
/* the small tag over the window title, as on the Vendor windows */
.nha-root .fag-hdr-tag { margin: 0 0 2px; font-size: 10px; letter-spacing: .06em; text-transform: uppercase; color: var(--afims-text-disabled, #A9AAB8); }

/* forms */
.nha-root .fag-lbl { display: block; margin: 0 0 5px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec, #62657E); }
.nha-root .fag-req { color: var(--red, #DC3545); }
.nha-root .fag-opt { font-weight: 600; letter-spacing: 0; text-transform: none; color: var(--subtle, #62657E); }
.nha-root .fag-in { display: block; box-sizing: border-box; width: 100%; padding: 8px 12px; font: inherit; font-size: 13px; color: var(--txt, #1A1B21); background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2); border-radius: var(--rs, 7px); }
.nha-root .fag-in[type="text"] { min-width: 0 !important; }
.nha-root .fag-in::placeholder { color: var(--afims-text-disabled, #A9AAB8); }
.nha-root .fag-in:focus { outline: none; border-color: var(--afims-heading-fill, #000E3E); box-shadow: 0 0 0 3px rgba(15, 32, 69, .1); }
.nha-root .fag-in[readonly], .nha-root .fag-in:disabled { color: var(--sec, #62657E); background: var(--surf, #F4F7FA); cursor: default; }
.nha-root .fag-hint { margin-top: 4px; font-size: 11.5px; color: var(--subtle, #62657E); }
.nha-root .fag-grid { display: grid; gap: 12px 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.nha-root .fag-grid .full { grid-column: 1 / -1; }
@media (max-width: 767px) { .nha-root .fag-grid { grid-template-columns: 1fr; } }
.nha-root .fag-check { display: flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer; }
.nha-root .fag-banner { margin: 0 0 14px; padding: 9px 12px; font-size: 12.5px; line-height: 1.45; border-radius: var(--rs, 7px); border-left: 3px solid currentColor; background: var(--red-bg, #FAE1E3); color: var(--red-txt, #8F222D); }
.nha-root .fag-banner[hidden] { display: none; }
.nha-root .nha-overlay .nha-modal-foot { flex-wrap: wrap; }
.nha-root .nha-overlay .nha-modal-foot .fag-foot-left { margin-right: auto; }
.nha-root .nha-overlay .nha-modal-foot [hidden] { display: none; }

/* the searchable pick list */
.nha-root .fag-combo { position: relative; min-width: 0; }
/* positioned from JS (fag_picker place()) as fixed, so the scrolling body of the window never clips it; absolute is only the fallback */
.nha-root .fag-pick { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 4px); max-height: 220px; overflow-y: auto; margin: 0; padding: 4px 0; list-style: none; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2); border-radius: var(--rs, 7px); box-shadow: 0 8px 24px rgba(0, 0, 0, .12); }
.nha-root .fag-pick[hidden] { display: none; }
.nha-root .fag-pick li { padding: 7px 12px; font-size: 13px; cursor: pointer; line-height: 1.35; }
.nha-root .fag-pick li:hover, .nha-root .fag-pick li.is-hot { background: var(--surf, #F4F7FA); }
.nha-root .fag-pick li small { display: block; color: var(--subtle, #62657E); font-size: 11.5px; }
.nha-root .fag-pick li.fag-pick-empty { color: var(--subtle, #62657E); cursor: default; font-style: italic; }
.nha-root .fag-pick li.fag-pick-empty:hover { background: none; }

/* Chart of Accounts Assignment (as on the Vendor form): section titles, "1. GL", "2. Sub-Ledger", the "GL: … / Selected: …" boxes */
.nha-root .fag-sect { margin: 0 0 12px; padding-bottom: 6px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--sec, #62657E); border-bottom: 1px solid var(--bdr, #E4ECF2); }
.nha-root .fag-sect.is-next { margin-top: 22px; }
.nha-root .fag-sect-sub { margin: -6px 0 14px; font-size: 12px; color: var(--sec, #62657E); }
.nha-root .fag-step { margin: 0 0 10px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--txt, #1A1B21); }
.nha-root .fag-sel { display: none; margin-top: 8px; padding: 10px; font-size: 13px; line-height: 1.4; border-radius: 6px; background: var(--surf, #F4F7FA); }
.nha-root .fag-sel.is-on { display: block; }
.nha-root .fag-sl-sect { margin-top: 18px; }
.nha-root .fag-sl-sect.is-off { opacity: .5; pointer-events: none; }
.nha-root .fag-note { margin-top: 4px; font-size: 11.5px; color: var(--red, #DC3545); }
.nha-root .fag-note[hidden] { display: none; }
.nha-root .fag-agency { margin: 0 0 16px; padding: 9px 12px; font-size: 13px; border-radius: var(--rs, 7px); background: var(--surf, #F4F7FA); }
.nha-root .fag-code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; font-size: 12.5px; }
.nha-root .fag-pill { display: inline-block; padding: 1px 8px; font-size: 11px; font-weight: 600; border-radius: 999px; background: var(--surf, #F4F7FA); color: var(--sec, #62657E); border: 1px solid var(--bdr, #E4ECF2); }
.nha-root .fag-pill.is-warn { background: var(--red-bg, #FAE1E3); color: var(--red-txt, #8F222D); border-color: transparent; }
/* a Delete item that is switched off (a fund record names the agency): faded, no red hover */
.nha-root .nha-menu-item.fag-menu-off { opacity: .5; cursor: not-allowed; }
.nha-root .nha-menu-item.fag-menu-off:hover { background: none; color: var(--afims-danger, #DC3545); }
.nha-root .fag-new-sl { margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--bdr, #E4ECF2); }
.nha-root .fag-auto { color: var(--afims-primary-text, #0035A9); }
.nha-root .fag-inline { display: flex; align-items: stretch; gap: 8px; }
.nha-root .fag-inline .fag-in { flex: 1 1 auto; }
.nha-root .fag-inline .nha-btn { flex: 0 0 auto; white-space: nowrap; }

/* dark mode: the boxes carry their own light background */
html.afims-dark[data-bs-theme="dark"] .nha-root .fag-sel { background: #0F2456; color: #E4ECF2; border: 1px solid #2E3656; }
html.afims-dark[data-bs-theme="dark"] .nha-root .fag-agency { background: #0F2456; color: #E4ECF2; }
</style>

<div id="fag-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Funding Agency</h1>
            <p class="app-page-subtitle">The agencies that fund, and the General Ledger (GL) and Subsidiary Ledger (SL) account each one uses, taken from the Chart of Accounts — Agency → GL → SL.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fag-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="fag-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Add an agency">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Agency
            </button>
        </div>
    </div>

    <!-- ── KPI CARDS (cover every agency matching the filters, not just this page) ── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Agencies</div><div class="nha-sc-val" id="fag-kpi-total">—</div></div></div><p class="nha-kpi-sub">Matches current filters</p></div>
        <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Active</div><div class="nha-sc-val" id="fag-kpi-active">—</div></div></div><p class="nha-kpi-sub">Offered on the fund forms</p></div>
        <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">With a GL Account</div><div class="nha-sc-val" id="fag-kpi-gl">—</div></div></div><p class="nha-kpi-sub">Agencies tied to a GL account</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div><div class="nha-sc-label">With an SL Account</div><div class="nha-sc-val" id="fag-kpi-sl">—</div></div></div><p class="nha-kpi-sub">Agencies tied to a sub-ledger</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="fag-f-status">Status</label>
                <select id="fag-f-status" class="nha-filter-select">
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="fag-f-search">Search</label>
                <input type="text" id="fag-f-search" class="nha-filter-select" style="min-width:0;" placeholder="Agency, acronym, GL / SL code or bank account…" autocomplete="off">
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>Agency</th>
                        <th>Status</th>
                        <th>GL Account</th>
                        <th>Sub-Ledger</th>
                        <th>Bank Account</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="fag-tbody"><tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="fag-from">0</span>–<span id="fag-to">0</span></strong> of <strong><span id="fag-total">0</span></strong></span>
            <div id="fag-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── ADD / EDIT AGENCY ──────────────────────────────── -->
    <div id="fag-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-md" role="dialog" aria-modal="true" aria-labelledby="fag-modal-title">
            <div class="nha-modal-hdr">
                <div>
                    <p class="fag-hdr-tag">Funding Agency Master Data</p>
                    <h3 class="nha-modal-title" id="fag-modal-title">Add Agency</h3>
                </div>
                <button type="button" class="nha-modal-close" id="fag-modal-close" aria-label="Close">&times;</button>
            </div>
            <form id="fag-form" novalidate autocomplete="off">
                <div class="nha-modal-body">
                    <div class="fag-banner" id="fag-form-error" role="alert" hidden></div>
                    <p class="fag-sect">Agency / Fund Cluster</p>
                    <div class="fag-grid">
                        <div class="full">
                            <label class="fag-lbl" for="fag-name">Agency Name <span class="fag-req">*</span></label>
                            <input type="text" class="fag-in" id="fag-name" maxlength="200" placeholder="e.g. Department of Public Works and Highways (DPWH)">
                            <div class="fag-hint" id="fag-name-hint"></div>
                        </div>
                        <div>
                            <label class="fag-lbl" for="fag-acronym">Acronym <span class="fag-opt">(optional)</span></label>
                            <input type="text" class="fag-in" id="fag-acronym" maxlength="50" placeholder="e.g. DPWH">
                        </div>
                        <div>
                            <label class="fag-lbl" for="fag-cluster">Fund Cluster <span class="fag-opt">(optional)</span></label>
                            <input type="text" class="fag-in" id="fag-cluster" maxlength="100" placeholder="e.g. 01 - Regular Agency Fund">
                        </div>
                        <div class="full">
                            <label class="fag-lbl" for="fag-bank">Bank Account <span class="fag-opt">(optional)</span></label>
                            <div class="fag-combo">
                                <input type="text" class="fag-in" id="fag-bank" placeholder="Search account number, bank name or account name…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="fag-bank-list" aria-autocomplete="list">
                                <ul class="fag-pick" id="fag-bank-list" role="listbox" hidden></ul>
                            </div>
                            <div class="fag-hint">The bank account of this agency. A Trust Fund or NDRRMC record shows it, and keeps it, when this agency is picked as its Funding Agency.</div>
                        </div>
                        <div class="full">
                            <label class="fag-check" for="fag-active"><input type="checkbox" id="fag-active" checked> Active <span class="fag-opt">— offered on the fund forms</span></label>
                        </div>
                    </div>

                    <p class="fag-sect is-next">Chart of Accounts Assignment</p>
                    <p class="fag-sect-sub">Optional. The GL and Sub-Ledger can also be linked later with “Link SL” on the agency list.</p>
                    <?php echo str_replace('{P}', 'fag-form-', $_fag_ledger_html); ?>
                </div>
                <div class="nha-modal-foot">
                    <button type="button" class="nha-btn nha-btn-danger fag-foot-left" id="fag-delete" hidden>Delete</button>
                    <button type="button" class="nha-btn nha-btn-ghost" id="fag-cancel">Cancel</button>
                    <button type="submit" class="nha-btn nha-btn-primary" id="fag-save">Save Agency</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ── LINK SL (the Vendor page's "Link SL": only the GL → SL of one agency) ── -->
    <div id="fag-lk-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-md" role="dialog" aria-modal="true" aria-labelledby="fag-lk-title">
            <div class="nha-modal-hdr">
                <div>
                    <p class="fag-hdr-tag">Sub-Ledger Assignment</p>
                    <h3 class="nha-modal-title" id="fag-lk-title">Link Sub-Ledger Code</h3>
                </div>
                <button type="button" class="nha-modal-close" id="fag-lk-close" aria-label="Close">&times;</button>
            </div>
            <form id="fag-lk-form" novalidate autocomplete="off">
                <div class="nha-modal-body">
                    <div class="fag-banner" id="fag-lk-error" role="alert" hidden></div>
                    <div class="fag-agency">Agency: <strong id="fag-lk-agency"></strong></div>
                    <?php echo str_replace('{P}', 'fag-lk-', $_fag_ledger_html); ?>
                </div>
                <div class="nha-modal-foot">
                    <button type="button" class="nha-btn nha-btn-ghost" id="fag-lk-cancel">Cancel</button>
                    <button type="submit" class="nha-btn nha-btn-primary" id="fag-lk-save">Assign Sub-Ledger</button>
                </div>
            </form>
        </div>
    </div>

</div><!-- /#fag-root -->

<script>
/* ═════════════════════════════════════════════════════════════════════════════════════
   FUNDING AGENCY   prefix: fag_ / FAG_
   Agency (fims.agency) → its General Ledger account (coa_account_id) → its Subsidiary Ledger account (sl_code), both picked from the chart of accounts by account code.
   AgencyServices holds every rule; this page lists, edits, links the SL and offers the two pickers.
══════════════════════════════════════════════════════════════════════════════════════ */
const FAG_BASE = '<?php echo $_fag_api; ?>';
const FAG_API  = FAG_BASE + '/agency';
const $fag = id => document.getElementById(id);

// form / link = the two GL → SL blocks (fag_block: the Edit form's and the Link SL window's), made in fag_bind()
const FAG = { page: 1, size: 15, rows: [], editId: null, linkRow: null, busy: false, form: null, link: null, bank: null, banks: null };

/* ── helpers ──────────────────────────────────────────────────────────────── */
function fag_esc(t) {
    if (t === null || t === undefined) return '';
    const d = document.createElement('div');
    d.textContent = t;
    return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}
function fag_headers(extra = {}) {
    const headers = { ...extra };
    if (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) headers[ew.API_JWT_AUTHORIZATION_HEADER || 'X-Authorization'] = 'Bearer ' + ew.API_JWT_TOKEN;
    return headers;
}
async function fag_req(url, init = {}) {
    const res  = await fetch(url, { credentials: 'same-origin', ...init, headers: fag_headers(init.headers || {}) });
    const json = await res.json().catch(() => null);
    if (!res.ok || !json || json.success === false) {
        const err = new Error(json?.message || ('HTTP ' + res.status));
        err.status = res.status;
        throw err;
    }
    return json;
}
const fag_json = (method, url, body) => fag_req(url, { method, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) });

function fag_toast(msg, type = 'info') {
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
    t.innerHTML = `<div style="flex:1"><span>${fag_esc(msg)}</span></div><button type="button" aria-label="Dismiss" onclick="this.parentElement.remove()" style="border:none;background:none;cursor:pointer;color:#94a3b8;font-size:16px;line-height:1;padding:0;">&times;</button>`;
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4500);
}
function fag_showErr(id, msg) { const b = $fag(id); b.textContent = msg || ''; b.hidden = !msg; }
const fag_open  = id => $fag(id).classList.add('open');
const fag_close = id => $fag(id).classList.remove('open');
const fag_isOpen = id => $fag(id).classList.contains('open');
const fag_label = r => (r.acronym ? r.acronym + ' — ' : '') + r.name;

/* the searchable pick list: cfg { input, list, fetch(q) -> Promise<items>, label(it), sub(it)?, empty, onPick(it|null) } — a typed value that is not picked is dropped */
function fag_picker(cfg) {
    const input = $fag(cfg.input), list = $fag(cfg.list);
    let picked = null, items = [], hot = -1, seq = 0, timer = null;
    const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); hot = -1; };
    // fixed, under the field — or over it when the window's bottom edge leaves no room
    const place = () => {
        const r = input.getBoundingClientRect(), room = window.innerHeight - r.bottom - 12, h = Math.min(220, list.scrollHeight || 220);
        list.style.position = 'fixed'; list.style.left = r.left + 'px'; list.style.right = 'auto'; list.style.width = r.width + 'px';
        if (room < h && r.top > room) { list.style.top = 'auto'; list.style.bottom = (window.innerHeight - r.top + 4) + 'px'; list.style.maxHeight = Math.min(220, r.top - 12) + 'px'; }
        else { list.style.bottom = 'auto'; list.style.top = (r.bottom + 4) + 'px'; list.style.maxHeight = Math.min(220, Math.max(90, room)) + 'px'; }
    };
    const replace = () => { if (!list.hidden) place(); };
    window.addEventListener('resize', replace);
    document.addEventListener('scroll', replace, true);   // the window body scrolls under the list
    const render = () => {
        list.innerHTML = items.length
            ? items.map((it, i) => `<li role="option" data-i="${i}">${fag_esc(cfg.label(it))}${cfg.sub ? `<small>${fag_esc(cfg.sub(it))}</small>` : ''}</li>`).join('')
            : `<li class="fag-pick-empty">${fag_esc(cfg.empty || 'Nothing to pick')}</li>`;
        list.hidden = false; input.setAttribute('aria-expanded', 'true'); hot = -1;
        place();
    };
    // a field that already holds a pick lists everything again (its own label would filter the list down to that one entry)
    const run = async () => {
        const mine = ++seq;
        let r = [];
        try { r = await cfg.fetch(picked ? '' : input.value.trim()); } catch (e) { r = []; }
        if (mine !== seq) return;
        items = r || [];
        render();
    };
    const pick = it => { picked = it; input.value = cfg.label(it); close(); cfg.onPick(it); };
    input.addEventListener('focus', () => { if (!input.disabled && !input.readOnly) run(); });
    input.addEventListener('input', () => {
        if (picked) { picked = null; cfg.onPick(null); }
        clearTimeout(timer); timer = setTimeout(run, 250);
    });
    input.addEventListener('keydown', e => {
        const lis = [...list.querySelectorAll('li[data-i]')];
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (list.hidden) { run(); return; }
            hot = e.key === 'ArrowDown' ? Math.min(lis.length - 1, hot + 1) : Math.max(0, hot - 1);
            lis.forEach((li, i) => li.classList.toggle('is-hot', i === hot));
            lis[hot]?.scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter' && !list.hidden) {
            e.preventDefault();
            const it = items[hot >= 0 ? hot : 0];
            if (it) pick(it);
        } else if (e.key === 'Escape' && !list.hidden) { e.stopPropagation(); close(); }
    });
    list.addEventListener('mousedown', e => {
        const li = e.target.closest('li[data-i]');
        if (!li) return;
        e.preventDefault();
        pick(items[Number(li.dataset.i)]);
    });
    input.addEventListener('blur', () => setTimeout(() => { close(); if (!picked) input.value = ''; }, 120));
    return { set(it) { picked = it; input.value = it ? cfg.label(it) : ''; }, get() { return picked; }, disable(on) { input.disabled = !!on; } };
}

/* ══ the GL → SL block (the Vendor form's "Chart of Accounts Assignment") ═══════════════════
   Drives the markup of $_fag_ledger_html whose ids start with the prefix p. One block per window: FAG.form (the Add / Edit form) and FAG.link (Link SL).
   o { err(msg)          shows an error in the window,
       isNew()           true on the Add form (a NEW agency: Save makes its sub-ledger when a GL is picked and no SL),
       agencyName()      the agency's name (the suggested title of a new sub-ledger) }
   Returns { glSel, gl, sl (the two pickers), setGl(it), setSl(it), reset(), probe(), auto(), state(), create() }. */
function fag_block(p, o) {
    const el = s => $fag(p + s);
    const B = { glSel: null, seq: 0 };
    const paint = (box, html) => { box.innerHTML = html; box.classList.toggle('is-on', !!html); };
    const showGl = it => paint(el('gl-box'), it ? `<strong>GL:</strong> <span class="fag-code">${fag_esc(it.account_code)}</span> — ${fag_esc(it.account_title || '')}` : '');
    const showSl = it => paint(el('sl-box'), it ? `<strong>Selected:</strong> <span class="fag-code">${fag_esc(it.account_code)}</span>${it.account_title ? ' — ' + fag_esc(it.account_title) : ''}` : '');

    // the SL part belongs to the picked GL account: greyed out and off until one is picked
    B.state = () => {
        const on = !!B.glSel;
        B.sl.disable(!on);
        el('sl-sect').classList.toggle('is-off', !on);
        el('sl-new').disabled = !on || FAG.busy;
        el('sl-create').disabled = !on || FAG.busy;
        el('sl').placeholder = !on ? 'Select a GL account first…'
            : (o.isNew() ? `Leave empty to create one from the agency name — or search the sub-ledgers of ${B.glSel.account_code}` : `Search the sub-ledgers of ${B.glSel.account_code}…`);
        B.auto();
    };
    // a NEW agency with a GL picked and no SL: say what Save will create (the API makes it — create() with auto_ledger — titled with the agency name, or the New Sub-Ledger Title typed)
    B.auto = () => {
        const box = el('sl-auto');
        if (!o.isNew() || !B.glSel || B.sl.get()) { box.hidden = true; return; }
        const title = el('sl-new').value.trim() || o.agencyName();
        box.textContent = (title ? `Save also creates the sub-ledger “${title}”` : 'Save also creates a sub-ledger titled with the agency name') + ` under ${B.glSel.account_code} for this agency (an unused one with that title is reused).`;
        box.hidden = false;
    };

    // set from code (an agency being edited / linked, a sub-ledger just created) — the pickers' own onPick() only fires on a click
    B.setGl = it => {
        B.seq++;
        B.glSel = it || null;
        B.gl.set(B.glSel); showGl(B.glSel);
        B.sl.set(null); showSl(null);
        el('sl-empty').hidden = true;
        B.state();
    };
    B.setSl = it => { B.sl.set(it || null); showSl(it); B.auto(); };
    B.reset = () => {
        B.setGl(null);
        el('sl-new').value = '';
        B.state();
    };

    // does the picked GL have any sub-ledger? none → the "no child accounts yet" note, and (editing / linking) the title of a new one is suggested from the agency name, as the Vendor form does.
    // A NEW agency needs neither: Save makes its sub-ledger.
    B.probe = async () => {
        const gl = B.glSel, mine = ++B.seq;
        if (!gl || o.isNew()) return;
        let rows = [];
        try { rows = (await fag_req(`${FAG_API}/sl-options/${encodeURIComponent(gl.account_id)}?search=`)).data || []; } catch (e) { return; }
        if (mine !== B.seq || B.glSel !== gl || B.sl.get()) return;
        el('sl-empty').hidden = rows.length > 0;
        if (!rows.length && !el('sl-new').value.trim() && o.agencyName()) el('sl-new').value = o.agencyName();
    };

    // "+ Create Sub-Ledger Account" (as on the Vendor form): the next GL-NN sub-ledger is added to the chart of accounts under the picked GL account (POST /accounting/sl/create), then picked here
    B.create = async () => {
        if (FAG.busy) return;
        o.err('');
        const title = el('sl-new').value.trim();
        if (!B.glSel) { o.err('Select a GL account first.'); return; }
        if (!title) { o.err('Enter a title for the new sub-ledger.'); el('sl-new').focus(); return; }
        FAG.busy = true; B.state();
        try {
            const json = await fag_json('POST', `${FAG_BASE}/accounting/sl/create`, { parent_account_id: B.glSel.account_id, account_title: title });
            const c = json.data || {};
            B.setSl({ account_id: c.account_id, account_code: c.account_code, account_title: c.account_title });
            el('sl-new').value = '';
            el('sl-empty').hidden = true;
            fag_toast(json.message || 'Sub-ledger account created.', 'success');
        } catch (e) { o.err(e.message); }
        finally { FAG.busy = false; B.state(); }
    };

    // the GL account (4-segment code), then its SL account (the 5th segment under it) — both from the chart of accounts
    B.gl = fag_picker({
        input: p + 'gl', list: p + 'gl-list', empty: 'No Active GL account matches (a 4-segment code, e.g. 1-06-03-010)',
        fetch: async q => (await fag_req(`${FAG_API}/gl-options?search=${encodeURIComponent(q)}`)).data || [],
        label: it => `${it.account_code} — ${it.account_title}`, sub: it => it.account_type || '',
        onPick: it => {
            B.seq++;
            B.glSel = it;
            B.sl.set(null); showGl(it); showSl(null);
            el('sl-empty').hidden = true;
            B.state();
            o.err('');
            if (it) B.probe();
        },
    });
    B.sl = fag_picker({
        input: p + 'sl', list: p + 'sl-list', empty: 'No Active sub-ledger under this GL account — create one below',
        fetch: async q => B.glSel ? ((await fag_req(`${FAG_API}/sl-options/${encodeURIComponent(B.glSel.account_id)}?search=${encodeURIComponent(q)}`)).data || []) : [],
        label: it => `${it.account_code} — ${it.account_title}`,
        onPick: it => { showSl(it); if (it) el('sl-empty').hidden = true; o.err(''); B.auto(); },
    });

    el('sl-create').addEventListener('click', B.create);
    el('sl-new').addEventListener('input', B.auto);
    // Enter in the title box creates the sub-ledger — it must not submit (save) the window's form
    el('sl-new').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); B.create(); } });
    return B;
}
// an agency's stored GL / SL into a block
function fag_blockFromRow(block, row) {
    if (!row?.coa_account_id) return;
    block.setGl({ account_id: row.coa_account_id, account_code: row.gl_account_code || '', account_title: row.gl_account_title || '' });
    if (row.sl_code) block.setSl({ account_id: row.sl_code, account_code: row.sl_account_code || '', account_title: row.sl_account_title || '' });
    else block.probe();
}

/* ══ the register ═══════════════════════════════════════════════════════════ */
async function fag_load() {
    const tbody = $fag('fag-tbody');
    tbody.innerHTML = '<tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    const p = new URLSearchParams({ page: FAG.page, limit: FAG.size });
    [['status', 'fag-f-status'], ['search', 'fag-f-search']].forEach(([k, id]) => { const v = $fag(id).value.trim(); if (v) p.set(k, v); });
    try {
        const json = await fag_req(`${FAG_API}/register?${p}`);
        const s = json.summary || {};
        $fag('fag-kpi-total').textContent = s.total ?? 0;
        $fag('fag-kpi-active').textContent = s.active ?? 0;
        $fag('fag-kpi-gl').textContent = s.with_gl ?? 0;
        $fag('fag-kpi-sl').textContent = s.with_sl ?? 0;
        FAG.rows = json.data || [];
        fag_renderTable(FAG.rows);
        fag_renderPagination(json.pagination || { total: 0, per_page: FAG.size, current_page: 1, last_page: 1 });
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load the agencies.</span><div class="nha-td-sub">${fag_esc(e.message)}</div></div></td></tr>`;
        fag_toast('Could not load the agencies: ' + e.message, 'error');
    }
}
function fag_statusBadge(r) {
    const on = !(r.is_active === false || r.is_active === 'f' || r.is_active === 0);
    return `<span class="nha-bdg ${on ? 'nha-bdg-green' : 'nha-bdg-gray'}">${on ? 'Active' : 'Inactive'}</span>`;
}
// the chart-of-accounts accounts in a table cell, as on the Vendor page — the GL as a code, the SL as a green badge ("None" when unlinked); the title under it, and a flag when the client has since deactivated the account
const fag_off = status => (status && status !== 'Active' ? ' <span class="fag-pill is-warn">Inactive</span>' : '');
function fag_glCell(r) {
    if (!r.gl_account_code) return '<span class="nha-td-sub">—</span>';
    return `<code class="nha-code">${fag_esc(r.gl_account_code)}</code>${fag_off(r.gl_account_status)}${r.gl_account_title ? `<div class="nha-td-sub">${fag_esc(r.gl_account_title)}</div>` : ''}`;
}
function fag_slCell(r) {
    if (!r.sl_code) return '<span class="nha-bdg nha-bdg-gray">None</span>';
    return `<span class="nha-bdg nha-bdg-green">${fag_esc(r.sl_account_code || r.sl_code)}</span>${fag_off(r.sl_account_status)}${r.sl_account_title ? `<div class="nha-td-sub">${fag_esc(r.sl_account_title)}</div>` : ''}`;
}
// The agency's bank account (fims.bank_accounts): "<number> — <bank name> · <type>" in the picker and the form, the number with the bank and account name under it in the table.
const FAG_BANK_TYPES = { CURRENT: 'Current', SAVINGS: 'Savings', NON_DRAWING_SAVINGS: 'Non-Drawing Savings', TIME_DEPOSIT: 'Time Deposit', TRUST: 'Trust' };
const fag_bankDesc = b => [String(b.bank_name || '').trim(), FAG_BANK_TYPES[String(b.account_type || '').trim().toUpperCase()] || String(b.account_type || '').trim()].filter(Boolean).join(' · ');
const fag_bankLabel = b => { const d = fag_bankDesc(b); return String(b.account_number || '').trim() + (d ? ' — ' + d : ''); };
function fag_bankCell(r) {
    if (!r.bank_account_id || !r.bank_account_number) return '<span class="nha-bdg nha-bdg-gray">None</span>';
    const d = fag_bankDesc({ bank_name: r.bank_name, account_type: r.bank_account_type });
    return `<code class="nha-code">${fag_esc(r.bank_account_number)}</code>${d ? `<div class="nha-td-sub">${fag_esc(d)}</div>` : ''}${r.bank_account_name ? `<div class="nha-td-sub">${fag_esc(r.bank_account_name)}</div>` : ''}`;
}

// the Actions menu of the Vendor page (nha-tools-menu): Edit, Link SL, Delete. The items are <a>, not <button> (custom.css turns any button in a table cell into a pill).
// An agency that a fund record names cannot be deleted (the API refuses too): its Delete item is greyed out, with the reason as a tooltip.
const FAG_USED_MSG = 'A fund record names this agency — set it Inactive instead';
function fag_actionMenu(r) {
    const id = Number(r.agency_id), used = Number(r.fund_count) > 0;
    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" data-act="menu">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="nha-tools-dropdown">
            <a class="nha-menu-item" href="javascript:void(0);" data-act="edit" data-id="${id}">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </a>
            <a class="nha-menu-item" href="javascript:void(0);" data-act="link-sl" data-id="${id}">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.658 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                Link SL
            </a>
            <div class="nha-menu-divider"></div>
            <a class="nha-menu-item nha-menu-danger${used ? ' fag-menu-off' : ''}" href="javascript:void(0);" data-act="delete" data-id="${id}"${used ? ` aria-disabled="true" title="${FAG_USED_MSG}"` : ''}>
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Delete
            </a>
        </div>
    </div>`;
}
// opens / closes the menu — placed with fixed coordinates so the table's own overflow never clips it
function fag_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const wasOpen = drop.classList.contains('open');
    fag_closeMenus();
    if (wasOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
}
function fag_closeMenus() { document.querySelectorAll('#fag-root .nha-tools-dropdown.open').forEach(d => d.classList.remove('open')); }
function fag_renderTable(rows) {
    const tbody = $fag('fag-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No agencies found.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => `<tr>
        <td><span class="fag-open" role="button" tabindex="0" data-act="edit" data-id="${r.agency_id}" title="Edit">${fag_esc(r.name)}</span>${r.acronym ? `<span class="fag-acr">${fag_esc(r.acronym)}</span>` : ''}${r.fund_cluster ? `<div class="nha-td-sub">Fund Cluster: ${fag_esc(r.fund_cluster)}</div>` : ''}</td>
        <td>${fag_statusBadge(r)}</td>
        <td>${fag_glCell(r)}</td>
        <td>${fag_slCell(r)}</td>
        <td>${fag_bankCell(r)}</td>
        <td>${fag_actionMenu(r)}</td>
    </tr>`).join('');
}
function fag_renderPagination(p) {
    const total = Number(p.total) || 0, per = Number(p.per_page) || FAG.size, cur = Number(p.current_page) || 1, last = Math.max(1, Number(p.last_page) || 1);
    $fag('fag-from').textContent = total ? (cur - 1) * per + 1 : 0;
    $fag('fag-to').textContent = Math.min(cur * per, total);
    $fag('fag-total').textContent = total;
    const btn = (n, label, on, dis) => `<button type="button" class="nha-pag-btn${on ? ' active' : ''}" data-page="${n}"${dis ? ' disabled' : ''}>${label}</button>`;
    let html = btn(cur - 1, '‹', false, cur <= 1);
    for (let n = Math.max(1, cur - 2); n <= Math.min(last, cur + 2); n++) html += btn(n, n, n === cur, false);
    html += btn(cur + 1, '›', false, cur >= last);
    $fag('fag-pagination').innerHTML = last > 1 ? html : '';
}

/* ══ the agency form ═════════════════════════════════════════════════════════ */
function fag_openForm(row) {
    FAG.editId = row ? Number(row.agency_id) : null;   // before the block is reset: it reads isNew()
    $fag('fag-modal-title').textContent = row ? 'Edit Agency' : 'Add Agency';
    $fag('fag-acronym').value = row?.acronym || '';
    $fag('fag-name').value = row?.name || '';
    $fag('fag-cluster').value = row?.fund_cluster || '';
    FAG.form.reset();   // the GL / SL start blank on Add; Edit fills them from the agency
    fag_blockFromRow(FAG.form, row);
    FAG.banks = null;   // the bank account list is read again for this open (accounts may have been added since)
    FAG.bank.set(row && row.bank_account_id ? { bank_account_id: row.bank_account_id, account_number: row.bank_account_number, account_name: row.bank_account_name, bank_name: row.bank_name, account_type: row.bank_account_type } : null);
    $fag('fag-active').checked = row ? !(row.is_active === false || row.is_active === 'f' || row.is_active === 0) : true;
    $fag('fag-name-hint').textContent = row && Number(row.fund_count) > 0 ? `${row.fund_count} fund record${Number(row.fund_count) > 1 ? 's' : ''} name this agency — a new name is carried over to them.` : '';
    const del = $fag('fag-delete');
    del.hidden = !row;
    del.disabled = !!row && Number(row.fund_count) > 0;
    del.title = del.disabled ? FAG_USED_MSG : '';
    fag_showErr('fag-form-error', '');
    fag_open('fag-overlay');
    $fag('fag-name').focus();
}
async function fag_saveAgency() {
    if (FAG.busy) return;
    const name = $fag('fag-name').value.trim();
    if (!name) { fag_showErr('fag-form-error', 'Enter the Agency Name.'); $fag('fag-name').focus(); return; }
    const gl = FAG.form.gl.get(), sl = FAG.form.sl.get();
    // always sent, so that emptying a picker clears the account; the API checks a GL / SL only when it is new or changed
    const body = { name, acronym: $fag('fag-acronym').value.trim(), fund_cluster: $fag('fag-cluster').value.trim(), is_active: $fag('fag-active').checked,
                   coa_account_id: gl ? gl.account_id : '', sl_code: gl && sl ? sl.account_id : '',
                   bank_account_id: FAG.bank.get() ? FAG.bank.get().bank_account_id : '' };   // '' clears it
    // a NEW agency with a GL and no SL gets its own sub-ledger (titled with its name, or the typed New Sub-Ledger Title) — made by the API in the same transaction as the agency.
    // With no GL picked nothing is sent for the chart of accounts: the agency is saved without a GL / SL.
    if (!FAG.editId && gl && !sl) {
        body.auto_ledger = true;
        const t = $fag('fag-form-sl-new').value.trim();
        if (t) body.sl_title = t;
    }
    FAG.busy = true; $fag('fag-save').disabled = true;
    try {
        const json = FAG.editId ? await fag_json('PATCH', `${FAG_API}/update/${FAG.editId}`, body) : await fag_json('POST', `${FAG_API}/add`, body);
        fag_toast(json.message || 'Saved.', 'success');
        fag_close('fag-overlay');
        fag_load();
    } catch (e) { fag_showErr('fag-form-error', e.message); }
    finally { FAG.busy = false; $fag('fag-save').disabled = false; }
}
// Delete one agency — from its Actions menu, or from the Edit form's footer. The chart of accounts is not touched.
async function fag_deleteAgency(row) {
    if (FAG.busy || !row) return;
    if (Number(row.fund_count) > 0) { fag_toast(`${FAG_USED_MSG}.`, 'warning'); return; }
    if (!confirm(`Delete "${row.name || 'this agency'}"?\n\nThe chart of accounts is not changed.`)) return;
    FAG.busy = true;
    try {
        const json = await fag_req(`${FAG_API}/delete/${encodeURIComponent(row.agency_id)}`, { method: 'DELETE' });
        fag_toast(json.message || 'Deleted.', 'success');
        fag_close('fag-overlay');
        if (FAG.rows.length === 1 && FAG.page > 1) FAG.page--;   // that was the last row of this page: show the one before it
        fag_load();
    } catch (e) {
        if (fag_isOpen('fag-overlay')) fag_showErr('fag-form-error', e.message); else fag_toast(e.message, 'error');
    } finally { FAG.busy = false; }
}

/* ══ Link SL — only the GL → SL of one agency (the Vendor page's "Link SL") ═══════════════ */
function fag_openLink(row) {
    FAG.linkRow = row;
    $fag('fag-lk-agency').textContent = fag_label(row);
    fag_showErr('fag-lk-error', '');
    FAG.link.reset();
    fag_blockFromRow(FAG.link, row);   // the agency's own GL / SL when it has them, otherwise empty
    fag_open('fag-lk-overlay');
}
function fag_closeLink() { fag_close('fag-lk-overlay'); FAG.linkRow = null; }
async function fag_saveLink() {
    if (FAG.busy || !FAG.linkRow) return;
    const gl = FAG.link.gl.get(), sl = FAG.link.sl.get();
    if (!gl) { fag_showErr('fag-lk-error', 'Please select a GL account.'); return; }
    if (!sl) { fag_showErr('fag-lk-error', 'Please select or create a sub-ledger account.'); return; }
    FAG.busy = true; $fag('fag-lk-save').disabled = true;
    try {
        await fag_json('PATCH', `${FAG_API}/update/${FAG.linkRow.agency_id}`, { coa_account_id: gl.account_id, sl_code: sl.account_id });
        fag_toast('Sub-ledger assigned successfully.', 'success');
        fag_closeLink();
        fag_load();
    } catch (e) { fag_showErr('fag-lk-error', e.message); }
    finally { FAG.busy = false; $fag('fag-lk-save').disabled = false; }
}

/* ══ wiring ═════════════════════════════════════════════════════════════════ */
function fag_bind() {
    $fag('fag-refresh').addEventListener('click', () => { FAG.page = 1; fag_load(); });
    $fag('fag-add').addEventListener('click', () => fag_openForm(null));
    $fag('fag-f-status').addEventListener('change', () => { FAG.page = 1; fag_load(); });
    let t = null;
    $fag('fag-f-search').addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => { FAG.page = 1; fag_load(); }, 300); });
    $fag('fag-pagination').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { FAG.page = Number(b.dataset.page); fag_load(); } });

    const rowAct = e => {
        const el = e.target.closest('[data-act]');
        if (!el) return;
        if (el.dataset.act === 'menu') { fag_toggleMenu(el); return; }
        fag_closeMenus();
        const row = FAG.rows.find(r => Number(r.agency_id) === Number(el.dataset.id));
        if (!row) return;
        if (el.dataset.act === 'edit') fag_openForm(row);
        else if (el.dataset.act === 'link-sl') fag_openLink(row);
        else if (el.dataset.act === 'delete') fag_deleteAgency(row);
    };
    $fag('fag-tbody').addEventListener('click', rowAct);
    $fag('fag-tbody').addEventListener('keydown', e => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.fag-open')) { e.preventDefault(); rowAct(e); } });
    document.addEventListener('click', e => { if (!e.target.closest('.nha-tools-menu')) fag_closeMenus(); });
    document.addEventListener('scroll', fag_closeMenus, true);

    // the agency form
    $fag('fag-form').addEventListener('submit', e => { e.preventDefault(); fag_saveAgency(); });
    $fag('fag-modal-close').addEventListener('click', () => fag_close('fag-overlay'));
    $fag('fag-cancel').addEventListener('click', () => fag_close('fag-overlay'));
    $fag('fag-delete').addEventListener('click', () => fag_deleteAgency(FAG.rows.find(r => Number(r.agency_id) === FAG.editId)));

    // Link SL
    $fag('fag-lk-form').addEventListener('submit', e => { e.preventDefault(); fag_saveLink(); });
    $fag('fag-lk-close').addEventListener('click', fag_closeLink);
    $fag('fag-lk-cancel').addEventListener('click', fag_closeLink);

    // the Bank Account picker of the agency form: every bank account on file (GET /bank-management/all, read once per open), narrowed by what is typed — number, bank name, account name or type
    FAG.bank = fag_picker({
        input: 'fag-bank', list: 'fag-bank-list', empty: 'No bank accounts found',
        fetch: async q => {
            if (!FAG.banks) FAG.banks = (await fag_req(`${FAG_BASE}/bank-management/all`)).data || [];
            const kw = q.toLowerCase();
            return FAG.banks.filter(b => String(b.account_number || '').trim() !== ''
                && (!kw || [b.account_number, b.account_name, b.bank_name, fag_bankDesc(b)].some(v => String(v || '').toLowerCase().includes(kw))));
        },
        label: fag_bankLabel,
        sub: b => [String(b.account_name || '').trim(), b.status && String(b.status).toUpperCase() !== 'ACTIVE' ? String(b.status).toLowerCase() : ''].filter(Boolean).join(' · '),
        onPick: () => fag_showErr('fag-form-error', ''),
    });

    // the GL → SL block of each window
    FAG.form = fag_block('fag-form-', { err: m => fag_showErr('fag-form-error', m), isNew: () => !FAG.editId, agencyName: () => $fag('fag-name').value.trim() });
    FAG.link = fag_block('fag-lk-', { err: m => fag_showErr('fag-lk-error', m), isNew: () => false, agencyName: () => FAG.linkRow ? FAG.linkRow.name : '' });
    $fag('fag-name').addEventListener('input', FAG.form.auto);   // a new agency's auto-made sub-ledger is titled with its name

    // Escape closes the top-most window
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (fag_isOpen('fag-lk-overlay')) fag_closeLink();
        else if (fag_isOpen('fag-overlay')) fag_close('fag-overlay');
    });

    fag_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fag_bind); else fag_bind();
</script>
