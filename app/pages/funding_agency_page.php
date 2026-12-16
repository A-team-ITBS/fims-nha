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
 *                               The GL pick list suggests Accounts Payable (2-01-01-010, the parent payables account) FIRST, tagged "Recommended" (AgencyServices::glOptions()).
 *                               A NEW agency opens with Accounts Payable already picked as its GL (change or clear it), and when it is saved with no SL the sub-ledger is made for it: titled with the
 *                               agency name (or what is typed in "New Sub-Ledger Title"), under the GL, in the same transaction (POST /agency/add `auto_ledger` — AgencyServices::create()).
 *
 * No tables of its own: the GL / SL are columns of the agency, and the two pickers read the chart of accounts. The table lists every agency (name, acronym, status,
 * GL and SL); Edit changes all of it. The agency's NAME is stored as text on the fund records that use it, so the API still counts them (`fund_count`, not shown in the table): a rename
 * follows into those records, and an agency a fund record names cannot be deleted — the form says so and disables Delete (set it Inactive). Prefix: fag_ / FAG_. API: GET /agency/register, /agency/gl-options, /agency/sl-options/{gl account_id}; POST /agency/add; PATCH /agency/update/{id};
 * DELETE /agency/delete/{id}  (AgencyServices).
 */
$_fag_api = Config('API.FIMS_URL');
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

/* the Add / Edit window: .nha-modal is a flex column capped at 90vh whose body scrolls — but the <form> sits between the two, so it must be the flex column too, or a tall form
   (the sub-ledger block made it one) overflows the window and its footer (Delete / Cancel / Save) is clipped with nothing to scroll */
.nha-root #fag-overlay .nha-modal > form { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }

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

/* Agency / Fund Cluster → General Ledger → Subsidiary Ledger */
.nha-root .fag-lv { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px; margin: 0 0 8px; font-size: 13px; font-weight: 700; color: var(--afims-heading, #000E3E); }
.nha-root .fag-lv.is-next { margin-top: 18px; }
.nha-root .fag-lv-n { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%; font-size: 12px; font-weight: 700; color: var(--afims-pure-white, #FFFFFF); background: var(--afims-heading-fill, #000E3E); }
.nha-root .fag-lv-sub { font-size: 12px; font-weight: 400; color: var(--subtle, #62657E); }
.nha-root .fag-code { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; font-size: 12.5px; }
.nha-root .fag-pill { display: inline-block; padding: 1px 8px; font-size: 11px; font-weight: 600; border-radius: 999px; background: var(--surf, #F4F7FA); color: var(--sec, #62657E); border: 1px solid var(--bdr, #E4ECF2); }
.nha-root .fag-pill.is-warn { background: var(--red-bg, #FAE1E3); color: var(--red-txt, #8F222D); border-color: transparent; }
.nha-root .fag-pill.is-rec { margin-left: 6px; background: var(--blue-bg, #E6EBF6); color: var(--afims-primary-text, #0035A9); border-color: transparent; vertical-align: 1px; }
.nha-root .fag-new-sl { margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--bdr, #E4ECF2); }
.nha-root .fag-auto { color: var(--afims-primary-text, #0035A9); }
.nha-root .fag-inline { display: flex; align-items: stretch; gap: 8px; }
.nha-root .fag-inline .fag-in { flex: 1 1 auto; }
.nha-root .fag-inline .nha-btn { flex: 0 0 auto; white-space: nowrap; }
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
                <input type="text" id="fag-f-search" class="nha-filter-select" style="min-width:0;" placeholder="Agency, acronym or GL / SL code…" autocomplete="off">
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
                        <th>SL Account</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="fag-tbody"><tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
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
                <h3 class="nha-modal-title" id="fag-modal-title">Add Agency</h3>
                <button type="button" class="nha-modal-close" id="fag-modal-close" aria-label="Close">&times;</button>
            </div>
            <form id="fag-form" novalidate autocomplete="off">
                <div class="nha-modal-body">
                    <div class="fag-banner" id="fag-form-error" role="alert" hidden></div>
                    <div class="fag-lv"><span class="fag-lv-n">1</span> Agency / Fund Cluster</div>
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
                            <label class="fag-check" for="fag-active"><input type="checkbox" id="fag-active" checked> Active <span class="fag-opt">— offered on the fund forms</span></label>
                        </div>
                    </div>

                    <div class="fag-lv is-next"><span class="fag-lv-n">2</span> General Ledger (GL) <span class="fag-lv-sub">the 4-segment account code, e.g. 1-06-03-010</span></div>
                    <div class="fag-grid">
                        <div class="full">
                            <label class="fag-lbl" for="fag-gl-account">GL Account <span class="fag-opt">(optional)</span></label>
                            <div class="fag-combo">
                                <input type="text" class="fag-in" id="fag-gl-account" placeholder="Search the chart of accounts — code or title…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="fag-gl-list" aria-autocomplete="list">
                                <ul class="fag-pick" id="fag-gl-list" role="listbox" hidden></ul>
                            </div>
                            <div class="fag-hint">Accounts Payable (2-01-01-010), the parent payables account, is suggested first — pick it, or search for another GL account.</div>
                        </div>
                    </div>

                    <div class="fag-lv is-next"><span class="fag-lv-n">3</span> Subsidiary Ledger (SL) <span class="fag-lv-sub">the 5th segment under that GL account, e.g. 1-06-03-010-01</span></div>
                    <div class="fag-grid">
                        <div class="full">
                            <label class="fag-lbl" for="fag-sl-account">SL Account <span class="fag-opt">(optional)</span></label>
                            <div class="fag-combo">
                                <input type="text" class="fag-in" id="fag-sl-account" placeholder="Pick the GL account first" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="fag-sl-list" aria-autocomplete="list" disabled>
                                <ul class="fag-pick" id="fag-sl-list" role="listbox" hidden></ul>
                            </div>
                            <div class="fag-hint">Pick an existing sub-ledger under this GL account, or create a new one below.</div>
                            <div class="fag-hint fag-auto" id="fag-sl-auto" hidden></div>
                        </div>
                        <div class="full fag-new-sl">
                            <label class="fag-lbl" for="fag-sl-new">New Sub-Ledger Title</label>
                            <div class="fag-inline">
                                <input type="text" class="fag-in" id="fag-sl-new" maxlength="255" placeholder="e.g., DEPARTMENT OF PUBLIC WORKS AND HIGHWAYS" autocomplete="off" disabled>
                                <button type="button" class="nha-btn nha-btn-ghost" id="fag-sl-create" disabled>+ Create Sub-Ledger Account</button>
                            </div>
                            <div class="fag-hint">Not in the list above? Type a title and click Create — it is added to the Chart of Accounts under the GL account and picked here.</div>
                        </div>
                    </div>
                </div>
                <div class="nha-modal-foot">
                    <button type="button" class="nha-btn nha-btn-danger fag-foot-left" id="fag-delete" hidden>Delete</button>
                    <button type="button" class="nha-btn nha-btn-ghost" id="fag-cancel">Cancel</button>
                    <button type="submit" class="nha-btn nha-btn-primary" id="fag-save">Save</button>
                </div>
            </form>
        </div>
    </div>

</div><!-- /#fag-root -->

<script>
/* ═════════════════════════════════════════════════════════════════════════════════════
   FUNDING AGENCY   prefix: fag_ / FAG_
   Agency (fims.agency) → its General Ledger account (coa_account_id) → its Subsidiary Ledger account (sl_code), both picked from the chart of accounts by account code.
   AgencyServices holds every rule; this page lists, edits and offers the two pickers.
══════════════════════════════════════════════════════════════════════════════════════ */
const FAG_BASE = '<?php echo $_fag_api; ?>';
const FAG_API  = FAG_BASE + '/agency';
const $fag = id => document.getElementById(id);

const FAG = { page: 1, size: 15, rows: [], editId: null, glSel: null, busy: false, pickers: {}, recGl: null, defSeq: 0 };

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

/* the searchable pick list: cfg { input, list, fetch(q) -> Promise<items>, label(it), sub(it)?, tag(it)? (a small "Recommended"-style pill after the label), empty, onPick(it|null) } — a typed value that is not picked is dropped */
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
            ? items.map((it, i) => `<li role="option" data-i="${i}">${fag_esc(cfg.label(it))}${cfg.tag && cfg.tag(it) ? `<span class="fag-pill is-rec">${fag_esc(cfg.tag(it))}</span>` : ''}${cfg.sub ? `<small>${fag_esc(cfg.sub(it))}</small>` : ''}</li>`).join('')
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

/* ══ the register ═══════════════════════════════════════════════════════════ */
async function fag_load() {
    const tbody = $fag('fag-tbody');
    tbody.innerHTML = '<tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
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
        tbody.innerHTML = `<tr><td colspan="5"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load the agencies.</span><div class="nha-td-sub">${fag_esc(e.message)}</div></div></td></tr>`;
        fag_toast('Could not load the agencies: ' + e.message, 'error');
    }
}
function fag_statusBadge(r) {
    const on = !(r.is_active === false || r.is_active === 'f' || r.is_active === 0);
    return `<span class="nha-bdg ${on ? 'nha-bdg-green' : 'nha-bdg-gray'}">${on ? 'Active' : 'Inactive'}</span>`;
}
// a chart-of-accounts account in a table cell: its code, the title under it, and a flag when the client has since deactivated it
function fag_acctCell(code, title, status) {
    if (!code) return '<span class="nha-td-sub">—</span>';
    const off = status && status !== 'Active';
    return `<span class="fag-code">${fag_esc(code)}</span>${off ? ' <span class="fag-pill is-warn">Inactive</span>' : ''}${title ? `<div class="nha-td-sub">${fag_esc(title)}</div>` : ''}`;
}
function fag_renderTable(rows) {
    const tbody = $fag('fag-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="5"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No agencies found.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => `<tr>
        <td><span class="fag-open" role="button" tabindex="0" data-act="edit" data-id="${r.agency_id}" title="Edit">${fag_esc(r.name)}</span>${r.acronym ? `<span class="fag-acr">${fag_esc(r.acronym)}</span>` : ''}${r.fund_cluster ? `<div class="nha-td-sub">Fund Cluster: ${fag_esc(r.fund_cluster)}</div>` : ''}</td>
        <td>${fag_statusBadge(r)}</td>
        <td>${fag_acctCell(r.gl_account_code, r.gl_account_title, r.gl_account_status)}</td>
        <td>${fag_acctCell(r.sl_account_code, r.sl_account_title, r.sl_account_status)}</td>
        <td><button type="button" class="nha-btn-act" data-act="edit" data-id="${r.agency_id}">Edit</button></td>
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
// the SL list belongs to the picked GL account: off until one is picked
function fag_slState() {
    FAG.pickers.sl.disable(!FAG.glSel);
    $fag('fag-sl-new').disabled = !FAG.glSel || FAG.busy;
    $fag('fag-sl-create').disabled = !FAG.glSel || FAG.busy;
    $fag('fag-sl-account').placeholder = FAG.glSel
        ? (FAG.editId ? 'Search the sub-ledgers of ' + FAG.glSel.account_code + '…' : 'Leave empty to create one from the agency name — or search the sub-ledgers of ' + FAG.glSel.account_code)
        : 'Pick the GL account first';
    fag_autoHint();
}
// a NEW agency with a GL picked and no SL: say what Save will create (the API makes it — create() with auto_ledger — titled with the agency name, or the New Sub-Ledger Title typed)
function fag_autoHint() {
    const box = $fag('fag-sl-auto');
    if (FAG.editId || !FAG.glSel || FAG.pickers.sl?.get()) { box.hidden = true; return; }
    const title = $fag('fag-sl-new').value.trim() || $fag('fag-name').value.trim();
    box.textContent = (title ? `Save also creates the sub-ledger “${title}”` : 'Save also creates a sub-ledger titled with the agency name') + ` under ${FAG.glSel.account_code} for this agency (an unused one with that title is reused).`;
    box.hidden = false;
}
// a NEW agency opens with the recommended GL (Accounts Payable — the API says which one is `recommended`) already picked; it can still be changed or cleared
async function fag_defaultGl() {
    const mine = ++FAG.defSeq;
    try {
        if (!FAG.recGl) FAG.recGl = ((await fag_req(`${FAG_API}/gl-options`)).data || []).find(x => x.recommended) || null;
    } catch (e) { return; }
    if (mine !== FAG.defSeq || FAG.editId || FAG.glSel || !FAG.recGl || !fag_isOpen('fag-overlay')) return;   // another form was opened, or a GL was already picked
    FAG.glSel = FAG.recGl;
    FAG.pickers.gl.set(FAG.recGl);
    fag_slState();
}
function fag_openForm(row) {
    FAG.defSeq++;   // a default GL still being fetched for the previous form must not land in this one
    FAG.editId = row ? Number(row.agency_id) : null;
    $fag('fag-modal-title').textContent = row ? 'Edit Agency' : 'Add Agency';
    $fag('fag-acronym').value = row?.acronym || '';
    $fag('fag-name').value = row?.name || '';
    $fag('fag-cluster').value = row?.fund_cluster || '';
    FAG.glSel = row?.coa_account_id ? { account_id: row.coa_account_id, account_code: row.gl_account_code || '', account_title: row.gl_account_title || '' } : null;
    FAG.pickers.gl.set(FAG.glSel);
    FAG.pickers.sl.set(row?.sl_code ? { account_id: row.sl_code, account_code: row.sl_account_code || '', account_title: row.sl_account_title || '' } : null);
    $fag('fag-sl-new').value = '';
    fag_slState();
    $fag('fag-active').checked = row ? !(row.is_active === false || row.is_active === 'f' || row.is_active === 0) : true;
    $fag('fag-name-hint').textContent = row && Number(row.fund_count) > 0 ? `${row.fund_count} fund record${Number(row.fund_count) > 1 ? 's' : ''} name this agency — a new name is carried over to them.` : '';
    const del = $fag('fag-delete');
    del.hidden = !row;
    del.disabled = !!row && Number(row.fund_count) > 0;
    del.title = del.disabled ? 'A fund record names this agency — set it Inactive instead' : '';
    fag_showErr('fag-form-error', '');
    fag_open('fag-overlay');
    $fag('fag-name').focus();
    if (!row) fag_defaultGl();
}
// "+ Create Sub-Ledger Account" (as on the Vendor form): the next GL-NN sub-ledger is added to the chart of accounts under the picked GL account (POST /accounting/sl/create), then picked here
async function fag_createSl() {
    if (FAG.busy) return;
    fag_showErr('fag-form-error', '');
    const title = $fag('fag-sl-new').value.trim();
    if (!FAG.glSel) { fag_showErr('fag-form-error', 'Pick the GL account first.'); return; }
    if (!title) { fag_showErr('fag-form-error', 'Enter a title for the new sub-ledger.'); $fag('fag-sl-new').focus(); return; }
    FAG.busy = true; fag_slState();
    try {
        const json = await fag_json('POST', `${FAG_BASE}/accounting/sl/create`, { parent_account_id: FAG.glSel.account_id, account_title: title });
        const c = json.data || {};
        FAG.pickers.sl.set({ account_id: c.account_id, account_code: c.account_code, account_title: c.account_title });
        $fag('fag-sl-new').value = '';
        fag_toast(json.message || 'Sub-ledger account created.', 'success');
    } catch (e) { fag_showErr('fag-form-error', e.message); }
    finally { FAG.busy = false; fag_slState(); }
}
async function fag_saveAgency() {
    if (FAG.busy) return;
    const name = $fag('fag-name').value.trim();
    if (!name) { fag_showErr('fag-form-error', 'Enter the Agency Name.'); $fag('fag-name').focus(); return; }
    const gl = FAG.pickers.gl.get(), sl = FAG.pickers.sl.get();
    // always sent, so that emptying a picker clears the account; the API checks a GL / SL only when it is new or changed
    const body = { name, acronym: $fag('fag-acronym').value.trim(), fund_cluster: $fag('fag-cluster').value.trim(), is_active: $fag('fag-active').checked,
                   coa_account_id: gl ? gl.account_id : '', sl_code: gl && sl ? sl.account_id : '' };
    // a NEW agency with a GL and no SL gets its own sub-ledger (titled with its name, or the typed New Sub-Ledger Title) — made by the API in the same transaction as the agency
    if (!FAG.editId && gl && !sl) {
        body.auto_ledger = true;
        const t = $fag('fag-sl-new').value.trim();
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
async function fag_deleteAgency() {
    if (FAG.busy || !FAG.editId) return;
    const row = FAG.rows.find(r => Number(r.agency_id) === FAG.editId);
    if (!confirm(`Delete "${row?.name || 'this agency'}"?\n\nThe chart of accounts is not changed.`)) return;
    FAG.busy = true;
    try {
        const json = await fag_req(`${FAG_API}/delete/${FAG.editId}`, { method: 'DELETE' });
        fag_toast(json.message || 'Deleted.', 'success');
        fag_close('fag-overlay');
        fag_load();
    } catch (e) { fag_showErr('fag-form-error', e.message); }
    finally { FAG.busy = false; }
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
        const row = FAG.rows.find(r => Number(r.agency_id) === Number(el.dataset.id));
        if (el.dataset.act === 'edit' && row) fag_openForm(row);
    };
    $fag('fag-tbody').addEventListener('click', rowAct);
    $fag('fag-tbody').addEventListener('keydown', e => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.fag-open')) { e.preventDefault(); rowAct(e); } });

    // the agency form
    $fag('fag-form').addEventListener('submit', e => { e.preventDefault(); fag_saveAgency(); });
    $fag('fag-modal-close').addEventListener('click', () => fag_close('fag-overlay'));
    $fag('fag-cancel').addEventListener('click', () => fag_close('fag-overlay'));
    $fag('fag-delete').addEventListener('click', fag_deleteAgency);
    $fag('fag-sl-create').addEventListener('click', fag_createSl);
    $fag('fag-name').addEventListener('input', fag_autoHint);
    $fag('fag-sl-new').addEventListener('input', fag_autoHint);
    // Enter in the title box creates the sub-ledger — it must not submit (save) the agency form
    $fag('fag-sl-new').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); fag_createSl(); } });

    // the GL account (4-segment code), then its SL account (the 5th segment under it) — both from the chart of accounts
    FAG.pickers.gl = fag_picker({
        input: 'fag-gl-account', list: 'fag-gl-list', empty: 'No Active GL account matches (a 4-segment code, e.g. 1-06-03-010)',
        fetch: async q => (await fag_req(`${FAG_API}/gl-options?search=${encodeURIComponent(q)}`)).data || [],
        label: it => `${it.account_code} — ${it.account_title}`, sub: it => it.account_type || '', tag: it => (it.recommended ? 'Recommended' : ''),
        onPick: it => { FAG.glSel = it; FAG.pickers.sl.set(null); fag_slState(); fag_showErr('fag-form-error', ''); },
    });
    FAG.pickers.sl = fag_picker({
        input: 'fag-sl-account', list: 'fag-sl-list', empty: 'No Active sub-ledger under this GL account — add one on the Chart of Accounts page',
        fetch: async q => FAG.glSel ? ((await fag_req(`${FAG_API}/sl-options/${encodeURIComponent(FAG.glSel.account_id)}?search=${encodeURIComponent(q)}`)).data || []) : [],
        label: it => `${it.account_code} — ${it.account_title}`, onPick: () => { fag_showErr('fag-form-error', ''); fag_autoHint(); },
    });

    // Escape closes the top-most window
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if (fag_isOpen('fag-overlay')) fag_close('fag-overlay');
    });

    fag_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fag_bind); else fag_bind();
</script>
