<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_brv_api = Config('API.FIMS_URL');
$_amp_api = $_brv_api;
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* ── Actions dropdown (the same menu as the Memo Requests list) ── */
.iar-menu { position:relative;display:inline-block; }
.iar-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
.iar-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
.iar-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.iar-menu-drop { display:none;position:fixed;min-width:170px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;
    box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
.iar-menu-drop.open { display:block; }
.iar-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;transition:background .1s;font-family:'IBM Plex Sans',sans-serif; }
.iar-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.iar-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
.iar-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }
/* Dark mode: the hovered item's text was the navy fill colour (navy on dark — "View" went blank on hover) */
html.afims-dark[data-bs-theme="dark"] .iar-menu-drop { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);
    box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item svg { opacity:.85; }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-divider { border-top-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
html.afims-dark[data-bs-theme="dark"] .iar-menu-trigger:hover { background:#2E59B8;border-color:#2E59B8; }
/* Dark mode: the IAR / PO number chips (shared .nha-code, restyled on this page only) — white text on the brand blue,
   the same look as the Memo Request modal's code chips */
html.afims-dark[data-bs-theme="dark"] #amp-root .nha-code { color:#FFFFFF;background:#3861BC;border-color:#5B7FCF; }
/* three KPI cards here: fill the row (the shared .nha-summary assumes four) */
#amp-root .nha-summary { grid-template-columns: repeat(3, 1fr); }
@media (max-width: 900px) { #amp-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }


</style>

<div id="amp-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Certificate of Accomplishment</h1>
            <p class="app-page-subtitle">Record the work accomplishments of infrastructure projects and donated assets, and prepare their pro-forma journal entries.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="amp-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="amp-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Add an Infrastructure record">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span id="amp-add-label">Add Infrastructure Record</span>
            </button>
            <button id="amp-add-donated" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);" title="Add a donated asset (not based on an RFA)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                Add Donated Asset
            </button>
        </div>
    </div>

    <!-- ═════════ INFRASTRUCTURE RECORDS / DONATED ASSETS ═════════ -->
    <div id="amp-pane-infrastructure">
        <!-- approved Infrastructure RFAs without a PO → fims.statement_work_accomplishments (form/infra-iar-form.php) -->
        <div class="dna-switch no-print">
            <button type="button" class="dna-sw active" id="dna-sw-ifr" onclick="dna_showView('ifr')">Infrastructure Records</button>
            <button type="button" class="dna-sw" id="dna-sw-dna" onclick="dna_showView('dna')">Donated Assets</button>
        </div>
        <div id="ifr-main">
        <!-- ── CARDS (GET /infra-iar/summary), by PHYSICAL accomplishment, like Construction in Progress; clicking one filters the list ── -->
        <div class="nha-summary no-print" id="ifr-cards" style="grid-template-columns:repeat(3, minmax(0, 1fr));">
            <!-- Accounting Department only (shown by ifr_loadCaps()): the projects with an unposted accounting event -->
            <div class="nha-sc nha-sc-teal ifr-card-btn" id="ifr-card-pending-wrap" data-status="pending_jev" role="button" tabindex="0" hidden title="Show the projects with an unposted accounting event: the pro-forma JEV not yet prepared or not yet posted, or a transfer JEV not yet posted">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Pending JEV Posting</div><div class="nha-sc-val" id="ifr-card-pending">—</div></div></div>
                <p class="nha-kpi-sub">Unposted accounting event</p>
            </div>
            <div class="nha-sc nha-sc-navy ifr-card-btn" data-status="ongoing" role="button" tabindex="0" title="Show the projects still being built (under 100% physical accomplishment)">
                <div class="nha-sc-top"><div><div class="nha-sc-label">On Going Projects</div><div class="nha-sc-val" id="ifr-card-ongoing">—</div></div></div>
                <p class="nha-kpi-sub">Under 100% physical accomplishment</p>
            </div>
            <div class="nha-sc nha-sc-amber ifr-card-btn" data-status="transfer" role="button" tabindex="0" title="Show the projects at 90% or more of physical accomplishment">
                <div class="nha-sc-top"><div><div class="nha-sc-label">For Transfer</div><div class="nha-sc-val" id="ifr-card-transfer">—</div></div></div>
                <p class="nha-kpi-sub">90% or more physical accomplishment</p>
            </div>
            <div class="nha-sc nha-sc-green ifr-card-btn" data-status="completed" role="button" tabindex="0" title="Show the projects that reached 100% physical accomplishment">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Completed Project</div><div class="nha-sc-val" id="ifr-card-completed">—</div></div></div>
                <p class="nha-kpi-sub">100% physical accomplishment</p>
            </div>
        </div>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="ifr-filter-search" class="nha-filter-input" placeholder="Search IAR no., RFA no., project, location, program, contractor, work item…">
                        <button class="nha-filter-clear-btn" id="ifr-search-clear" hidden type="button">×</button>
                    </div>
                </div>
                <!-- searchable dropdowns (built by ifr_fcBuild() in form/infra-iar-form.php; the choices come from GET /infra-iar/filter-options) -->
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Regional Office/District Office</label>
                    <div class="amp-fc" id="ifr-fc-office" data-all="All offices"></div>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Contractor</label>
                    <div class="amp-fc" id="ifr-fc-contractor" data-all="All contractors"></div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>SWA Number</th>
                            <th>RFA Number</th>
                            <th>Project Name</th>
                            <th>Contractor</th>
                            <th>Regional Office/District Office</th>
                            <th style="text-align:right;">Revised Contract Cost</th>
                            <th>% Accomplishment</th>
                            <th id="ifr-th-status" hidden>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ifr-tbody">
                        <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="ifr-from">0</span>–<span id="ifr-to">0</span></strong> of <strong><span id="ifr-total">0</span></strong></span>
                <div id="ifr-pagination" class="nha-pag-btns"></div>
            </div>
        </div>
        </div><!-- /#ifr-main -->

        <!-- donated assets (not based on an RFA): form/donated-asset-form.php -->
        <div id="dna-pane" hidden>
            <div class="nha-filters no-print">
                <div class="nha-filter-row">
                    <div class="nha-filter-group nha-filter-group-search">
                        <label class="nha-filter-label">Search</label>
                        <div class="nha-filter-search-wrap">
                            <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            </svg>
                            <input type="text" id="dna-filter-search" class="nha-filter-input" placeholder="Search donation no., description, contractor (donor), location, TCT…">
                            <button class="nha-filter-clear-btn" id="dna-search-clear" hidden type="button">×</button>
                        </div>
                    </div>
                    <div class="nha-filter-group">
                        <label class="nha-filter-label">Regional Office/District Office</label>
                        <div class="amp-fc" id="dna-fc-office" data-all="All offices"></div>
                    </div>
                </div>
            </div>
            <div class="nha-table-wrap">
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Donation Number</th>
                                <th>Description</th>
                                <th>Contractor</th>
                                <th>Regional Office/District Office</th>
                                <th>Location</th>
                                <th>Donated Date</th>
                                <th style="text-align:right;">Acquisition Cost</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="dna-tbody">
                            <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="nha-pag-wrap">
                    <span class="nha-pag-info">Showing <strong><span id="dna-from">0</span>–<span id="dna-to">0</span></strong> of <strong><span id="dna-total">0</span></strong></span>
                    <div id="dna-pagination" class="nha-pag-btns"></div>
                </div>
            </div>
        </div><!-- /#dna-pane -->
    </div><!-- /#amp-pane-infrastructure -->

<?php include __DIR__ . '/form/dr-module-form.php'; ?>
<?php include __DIR__ . '/form/infra-iar-form.php'; ?>
<?php include __DIR__ . '/form/donated-asset-form.php'; ?>
<?php include __DIR__ . '/form/infra-moa-form.php'; ?>

</div><!-- /#amp-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   CERTIFICATE OF ACCOMPLISHMENT   prefix: amp_ (the helpers shared with form/dr-module-form.php, form/infra-iar-form.php, form/donated-asset-form.php)
   The Infrastructure tab of the IAR module, as its own page: the infrastructure records (ifr_), the donated assets (dna_), their pro-forma JEV window.
═══════════════════════════════════════════════════════════════ */

const AMP_API = '<?php echo $_amp_api; ?>' + '/po-dr';

const $amp = id => document.getElementById(id);

function amp_bindEvents() {
    $amp('amp-refresh')?.addEventListener('click', () => {
        if (typeof dna_view !== 'undefined' && dna_view === 'dna') { dna_page = 1; dna_load(); return; }
        ifr_page = 1; ifr_load();
    });
    $amp('amp-add')?.addEventListener('click', () => ifr_openModal('add'));
    $amp('amp-add-donated')?.addEventListener('click', () => dna_openModal('add'));
    // the header buttons follow the role (the API refuses the rest too)
    if (typeof ifr_loadCaps === 'function') ifr_loadCaps().then(c => {
        if (c && c.add === false) $amp('amp-add')?.style.setProperty('display', 'none');                 // Accounting adds no Infrastructure record
        if (c && c.donated === false) $amp('amp-add-donated')?.style.setProperty('display', 'none');     // only Accounting adds a Donated Asset
    });
}
function amp_bootstrapLoad() {
    amp_bindEvents();
    if (typeof ifr_load === 'function' && !ifr_loaded) ifr_load();      // the Infrastructure list
    // ?proforma=<swa_id> (the Accounting Department's notification of an added record): open that record's Pro-forma JEV right away
    const pf = parseInt(new URLSearchParams(window.location.search).get('proforma') || '', 10);
    if (pf > 0 && typeof ifr_proforma === 'function') {
        ifr_loadCaps().then(c => { if (c && c.proforma) ifr_proforma(pf); });
        const u = new URL(window.location.href); u.searchParams.delete('proforma'); window.history.replaceState(window.history.state, '', u);
    }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', amp_bootstrapLoad);
} else {
    amp_bootstrapLoad();
}


// Actions dropdown of a row (fixed position, so the table's scrolling never clips it)
function amp_toggleMenu(btn) {
    const drop = btn.closest('.iar-menu').querySelector('.iar-menu-drop');
    const isOpen = drop.classList.contains('open');
    amp_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function amp_closeMenus() {
    document.querySelectorAll('.iar-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.iar-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.iar-menu')) amp_closeMenus(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') amp_closeMenus(); });
document.addEventListener('scroll', amp_closeMenus, true);

/* ── Pro-forma JEV: one tab per delivery receipt ───────────── */
let amp_pf = { po: '', iar: '', rc: '', receipts: [], kind: 'po', id: 0 };   // kind 'infra' = the Infrastructure tab's pro-forma (one receipt = the record; id = its swa_id)
let amp_books = null;                                          // fims.books, loaded once (GET /books/all) for the pro-forma's Book picker

async function amp_loadBooks() {
    if (amp_books) return amp_books;
    try {
        const res  = await fetch(AMP_API.replace(/\/po-dr$/, '') + '/books/all', { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        amp_books = json.success ? (json.data || []) : [];
    } catch (e) { amp_books = []; }
    return amp_books;
}

/* The pro-forma of one delivery receipt, built from that DR's stored account lines (line_transaction.lines): each line is a
   debit, and the DR total is credited to Accounts Payable. Every row can be edited — the account, and either a debit or a
   credit amount — and rows can be added / removed, in a draft kept per delivery receipt (tab). The total debit and the total
   credit may NOT exceed the DR's total amount: Submit is disabled while either does. The two totals must also be EQUAL (balanced). Nothing is saved yet. */
function amp_pfDraft(rc) {
    if (!rc.draft) {
        rc.draft = {
            rows: rc.rows.map(r => ({ code: r.account_code, title: r.account_title || '', debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })),
            // fims.books.book_id, required to submit — defaults to Main Office (book 1) until the user picks another
            book: String((amp_books || []).find(b => String(b.book_id) === '1' || b.book_code === 'MAIN-OFFICE')?.book_id ?? ''),
            particulars: rc.particulars || ('To record the delivery of ' + rc.dr_number + ' (PO ' + amp_pf.po + ')'),   // pre-filled sentence, editable
        };
        if (!rc.draft.rows.length) rc.draft.rows.push({ code: '', title: '', debit: 0, credit: 0 });
    }
    return rc.draft;
}

function amp_pfTotals(rc) {
    const d = amp_pfDraft(rc);
    const cents = k => Math.round(d.rows.reduce((t, r) => t + (Number(r[k]) || 0), 0) * 100);
    return { debit: cents('debit'), credit: cents('credit') };
}

function amp_renderProforma(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) { $amp('amp-view-body').innerHTML = '<p>No delivery receipts.</p>'; return; }
    const d   = amp_pfDraft(rc);
    const num = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const lbl = r => r.code ? r.code + (r.title ? ' - ' + r.title : '') : '';
    const infra = amp_pf.kind === 'infra';
    const rowHtml = (r, i) => `<div class="amp-jev-row amp-pf-row" data-i="${i}">
            <div class="amp-jev-c1">
                <div class="amp-combo"><input type="text" class="amp-input amp-pf-acct" placeholder="Search account code or title" value="${amp_attrEsc(lbl(r))}"
                        data-code="${amp_attrEsc(r.code)}" data-label="${amp_attrEsc(lbl(r))}"><div class="amp-combo-list"></div></div>
                <button type="button" class="amp-link-danger amp-pf-del" title="Remove row"${d.rows.length < 2 ? ' disabled' : ''}>&times;</button>
            </div>
            <div class="amp-jev-amt"><span>${i === 0 ? '₱' : ''}</span><input type="text" inputmode="decimal" class="amp-input amp-pf-debit" placeholder="0.00" value="${Number(r.debit) > 0 ? amp_attrEsc(num(r.debit)) : ''}"></div>
            <div class="amp-jev-amt"><span></span><input type="text" inputmode="decimal" class="amp-input amp-pf-credit" placeholder="0.00" value="${Number(r.credit) > 0 ? amp_attrEsc(num(r.credit)) : ''}"></div>
        </div>`;
    const tab = (r, i) => `<button type="button" class="amp-tab${i === active ? ' active' : ''}" onclick="amp_renderProforma(${i})">${amp_esc(r.dr_number || '—')}</button>`;
    const vrow = (k, v) => `<div class="amp-vw-row"><div class="amp-vw-k">${k}</div><div class="amp-vw-v">${v}</div></div>`;
    $amp('amp-view-body').innerHTML = `
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">${infra ? 'Infrastructure Record' : 'Delivery Receipt'}</h4>
            ${vrow(infra ? 'SWA Number' : 'IAR Number',amp_pf.iar ? '<span class="amp-vw-code">' + amp_esc(amp_pf.iar) + '</span>' : '—')}
            ${infra ? vrow('RFA Number', amp_esc(amp_pf.po)) + vrow('Regional Office/District Office', amp_esc(rc.office || '—')) + vrow('Project Code', amp_esc(rc.project_code || '—')) + vrow('Project Name', amp_esc(rc.project || '—')) + vrow('Program', amp_esc(rc.program || '—')) + vrow('Location', amp_esc(rc.location || '—')) + vrow('Contractor', amp_esc(rc.contractor || '—')) : vrow('Delivery Receipt No.', amp_esc(rc.dr_number))}
            ${infra ? '' : vrow('Total Amount', '<span class="amp-vw-num">₱' + num(rc.total) + '</span>')}
        </div>
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">Pro-forma JEV</h4>
        ${infra ? '' : '<div class="amp-tabs">' + amp_pf.receipts.map(tab).join('') + '</div>'}
        <div style="margin-top:14px;">
            <div class="amp-row c2" style="margin-bottom:12px;">
                <div class="amp-group">
                    <label class="amp-label" for="amp-pf-book">Book <span class="req">*</span></label>
                    <select id="amp-pf-book" class="amp-input"><option value="">Select a book…</option>${(amp_books || []).map(b => `<option value="${amp_attrEsc(b.book_id)}"${String(d.book) === String(b.book_id) ? ' selected' : ''}>${amp_esc(b.name)}</option>`).join('')}</select>
                </div>
            </div>
            <div class="amp-group">
                <label class="amp-label" for="amp-pf-particulars">Particulars <span class="opt">(optional)</span></label>
                <textarea id="amp-pf-particulars" class="amp-input" rows="2" placeholder="Particulars of the entry">${amp_esc(d.particulars)}</textarea>
            </div>
        </div>
        <div class="amp-pf-top"><button type="button" class="amp-add-btn" id="amp-pf-add">+ Add row</button></div>
        <div class="amp-jev">
            <div class="amp-jev-head">
                <div class="amp-jev-h">Account Code - Account Name</div>
                <div class="amp-jev-h amp-jev-ctr">Debit (₱)</div>
                <div class="amp-jev-h amp-jev-ctr">Credit (₱)</div>
            </div>
            ${d.rows.map(rowHtml).join('')}
            <div class="amp-jev-row amp-jev-total">
                <div class="amp-jev-c1" style="gap:10px;">Total <span class="amp-jev-pill bad" id="amp-pf-pill" style="display:none;padding:4px 10px;font-size:11px;text-transform:none;letter-spacing:0;">&#10006; Exceeds DR total</span></div>
                <div class="amp-jev-amt"><span>₱</span><span id="amp-pf-tot-debit">0.00</span></div>
                <div class="amp-jev-amt"><span>₱</span><span id="amp-pf-tot-credit">0.00</span></div>
            </div>
        </div>
        <div class="amp-pf-bar">
            <span class="amp-pf-msg" id="amp-pf-msg"></span>
        </div>
        <div class="amp-jev-actions">
            <button type="button" class="nha-btn-act" style="margin-right:8px;" onclick="amp_printProformaJev(${active})" title="Print this pro-forma JEV (the rows as edited)">Print JEV</button>
            <button type="button" class="amp-jev-btn" id="amp-pf-submit" onclick="amp_submitJev(${active})">Submit</button>
        </div></div>`;

    // Book / Particulars are kept in this delivery receipt's draft
    $amp('amp-pf-book').addEventListener('change', e => { d.book = e.target.value; });
    $amp('amp-pf-particulars').addEventListener('input', e => { d.particulars = e.target.value; });

    // wire the editable rows
    document.querySelectorAll('#amp-view-body .amp-pf-row').forEach(el => {
        const i = Number(el.dataset.i), row = d.rows[i];
        amp_pfCombo(el.querySelector('.amp-combo'), acc => { row.code = acc.account_code; row.title = acc.account_title; amp_pfRefresh(active); });
        const deb = el.querySelector('.amp-pf-debit'), cre = el.querySelector('.amp-pf-credit');
        // a row is either a debit or a credit: typing in one clears the other
        deb.addEventListener('input', () => { deb.value = amp_liveFmt(deb.value, true); row.debit = parseFloat(amp_unfmt(deb.value)) || 0; if (deb.value) { cre.value = ''; row.credit = 0; } amp_pfRefresh(active); });
        cre.addEventListener('input', () => { cre.value = amp_liveFmt(cre.value, true); row.credit = parseFloat(amp_unfmt(cre.value)) || 0; if (cre.value) { deb.value = ''; row.debit = 0; } amp_pfRefresh(active); });
        deb.addEventListener('blur', () => { if (deb.value) deb.value = amp_fmtMoney(amp_unfmt(deb.value)); });
        cre.addEventListener('blur', () => { if (cre.value) cre.value = amp_fmtMoney(amp_unfmt(cre.value)); });
        el.querySelector('.amp-pf-del').addEventListener('click', () => { d.rows.splice(i, 1); amp_renderProforma(active); });
    });
    $amp('amp-pf-add').addEventListener('click', () => {
        d.rows.push({ code: '', title: '', debit: 0, credit: 0 });
        amp_renderProforma(active);
        const all = document.querySelectorAll('#amp-view-body .amp-pf-acct');
        all[all.length - 1]?.focus();
    });
    amp_pfRefresh(active);
}

/* null when the pro-forma can be submitted, else { text, hard, pill, submitOnly } — hard = shown as a red pill (exceeds the DR total);
   submitOnly = not shown while editing: it is only reported, as a SweetAlert warning, when Submit is clicked (not balanced) */
function amp_pfError(rc) {
    const d = amp_pfDraft(rc);
    const t = amp_pfTotals(rc);
    const cap = Math.round((Number(rc.total) || 0) * 100);
    if (d.rows.some(r => !r.code || !((Number(r.debit) > 0) || (Number(r.credit) > 0)))) return { text: 'Choose an account code and enter a debit or a credit amount for every row.', hard: false };
    if (amp_pf.kind !== 'infra' && (t.debit > cap || t.credit > cap)) {   // an infrastructure pro-forma is not limited to the record's amount: the user enters it
        const f = c => (c / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return { text: 'The total (₱' + f(Math.max(t.debit, t.credit)) + ') exceeds the total amount of this ' + (amp_pf.kind === 'infra' ? 'IAR' : 'delivery receipt') + ' (₱' + f(cap) + ').', hard: true, pill: amp_pf.kind === 'infra' ? '&#10006; Exceeds IAR total' : '&#10006; Exceeds DR total' };
    }
    if (t.debit !== t.credit) {                     // a journal entry must balance
        const f = c => (c / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return { text: 'Not balanced: total debit ₱' + f(t.debit) + ' and total credit ₱' + f(t.credit) + ' are not equal (difference ₱' + f(Math.abs(t.debit - t.credit)) + ').', submitOnly: true };
    }
    return null;
}

/* Updates the totals, the warning and the Submit button without redrawing (the inputs keep their focus) */
function amp_pfRefresh(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const t = amp_pfTotals(rc);
    const set = (id, text) => { const el = $amp(id); if (el) el.textContent = text; };
    set('amp-pf-tot-debit', money(t.debit / 100));
    set('amp-pf-tot-credit', money(t.credit / 100));
    const err = amp_pfError(rc), msg = $amp('amp-pf-msg'), pill = $amp('amp-pf-pill');
    if (pill) { pill.innerHTML = err && err.pill ? err.pill : ''; pill.style.display = err && err.hard ? '' : 'none'; }   // warning pill: exceeds DR total / not balanced
    if (msg) {
        msg.textContent = err && !err.hard && !err.submitOnly ? err.text : '';           // grey: an incomplete row
        msg.classList.add('muted');
    }
    const btn = $amp('amp-pf-submit');
    if (btn) btn.disabled = !!err && !err.submitOnly;                                  // "not balanced" is reported on click, so the button stays enabled
    if (rc.jev_no) {                                                                    // already submitted as a JEV: it cannot be submitted again
        if (btn) { btn.disabled = true; btn.textContent = 'Submitted'; }
        if (msg) { msg.innerHTML = 'Submitted as Journal Entry Voucher <strong>' + amp_esc(rc.jev_no) + '</strong>' + (rc.jev_status ? ' (' + amp_esc(String(rc.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>'; msg.classList.add('muted'); }
        ['amp-pf-book', 'amp-pf-particulars'].forEach(id => { const el = $amp(id); if (el) el.disabled = true; });
        document.querySelectorAll('#amp-view-body .amp-pf-row input').forEach(el => { el.disabled = true; });
        // nothing left to edit or submit: no Add row, Submit or remove (×) buttons — only Print JEV remains
        ['amp-pf-add', 'amp-pf-submit'].forEach(id => { const el = $amp(id); if (el) el.style.display = 'none'; });
        document.querySelectorAll('#amp-view-body .amp-pf-del').forEach(el => { el.style.display = 'none'; });
    }
}

// Submit the pro-forma as a Journal Entry Voucher — the same call as the Journal Entry Vouchers page's "Add JEV"
// (POST /voucher/journal-entry/add, journal-entry-voucher.php jaf_save): a standalone JEV saved as DRAFT, which Accounting then
// sends along that page's review chain. Date = the delivery date, fiscal year = its year, lines = the rows as edited (each line
// carries the PO's responsibility center), Book and Particulars from the form above. Only Accounting staff may prepare a JEV
// (the API refuses anyone else and says so).
async function amp_submitJev(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    const err = amp_pfError(rc);
    if (err && err.submitOnly) {                              // not balanced: a SweetAlert warning (the app loads SweetAlert2 globally)
        if (window.Swal) {
            window.Swal.fire({ icon: 'warning', title: 'Not balanced', text: err.text, confirmButtonText: 'OK', confirmButtonColor: '#0f2045', customClass: { container: 'amp-swal' } });
        } else {
            amp_toast(err.text, 'warning');
        }
        return;
    }
    if (err) { amp_toast(err.text, 'error'); return; }

    const d = amp_pfDraft(rc);
    if (!d.book) { amp_toast('Select a Book before submitting.', 'warning'); $amp('amp-pf-book')?.focus(); return; }
    const confirmText = 'It is submitted for approval right away (Section Chief review).';
    if (window.Swal) {
        const ok = await window.Swal.fire({
            icon: 'question', title: 'Submit the Journal Entry Voucher for ' + rc.dr_number + '?', text: confirmText,
            showCancelButton: true, confirmButtonText: 'Submit', cancelButtonText: 'Cancel',
            confirmButtonColor: '#0f2045', customClass: { container: 'amp-swal' },
        });
        if (!ok.isConfirmed) return;
    } else if (!confirm('Submit the Journal Entry Voucher for ' + rc.dr_number + '? ' + confirmText)) {
        return;
    }

    const date = /^\d{4}-\d{2}-\d{2}$/.test(String(rc.delivery_date || '')) ? rc.delivery_date : new Date().toISOString().slice(0, 10);
    const infra = amp_pf.kind === 'infra';
    const body = {
        ...(infra ? { id: amp_pf.id } : { po_number: amp_pf.po, dr_number: rc.dr_number }),
        jev_date          : date,
        fiscal_yr         : date.slice(0, 4),
        book_id           : d.book,
        jev_classification: 'REGULAR',
        particulars       : (d.particulars || '').trim() || rc.particulars || ('To record the delivery of ' + rc.dr_number + ' (PO ' + amp_pf.po + ')'),
        lines             : d.rows.map(r => ({ account_code: r.code, rc_id: amp_pf.rc || '', debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })),
    };
    const btn = $amp('amp-pf-submit');
    if (btn) btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch((infra ? AMP_API.replace(/\/po-dr$/, '') + '/infra-iar' : AMP_API) + '/proforma-submit', {
            method: 'POST', credentials: 'same-origin',
            headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(body),
        });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors?.length ? json.errors.join('\n') : null) || json.message || 'Failed to submit the Journal Entry Voucher.');
        rc.jev_no = json.data?.jev_no || 'saved';                // this delivery receipt can no longer be submitted
        amp_toast(json.message || ('Journal Entry Voucher submitted for ' + rc.dr_number + ' for approval.'), 'success');
        $amp('amp-view-overlay').classList.remove('open');
        window.location.href = 'JournalEntryVoucher';              // continue on the Journal Entry Vouchers page
    } catch (e) {
        amp_toast(e.message, 'error');
        if (btn) btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Print (the shared print preview, included at the end) ─── */

// Print JEV (pro-forma view) → the JEV form for the delivery receipt on screen, with the rows as edited (its draft).
function amp_printProformaJev(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    prp_open(prp_jevFromProforma(amp_pf.po, rc), { type: 'JEV' });
    $amp('amp-view-overlay').classList.remove('open');          // close the Pro-forma window; the print preview takes over
}

/* Searchable account code dropdown of a pro-forma row (GET /po-dr/accounts?search=): only an account picked from the list is kept */
function amp_pfCombo(wrap, onPick) {
    const input = wrap.querySelector('.amp-pf-acct'), list = wrap.querySelector('.amp-combo-list');
    let typed = false, timer = null, seq = 0, hits = [];
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => {
        list.innerHTML = hits.length
            ? hits.map((a, i) => '<div class="amp-combo-opt' + (a.account_code === input.dataset.code ? ' active' : '') + '" data-i="' + i + '">' + amp_textEsc(label(a)) + '</div>').join('')
            : '<div class="amp-combo-empty">No matching account code</div>';
    };
    const load = async () => {
        const mine = ++seq;
        try {
            const q    = typed ? input.value.trim() : '';
            const res  = await fetch(AMP_API + '/accounts?search=' + encodeURIComponent(q) + (amp_pf.kind === 'infra' ? '&infra=1' : ''), { credentials: 'same-origin', headers: amp_authHeaders() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    const pick = a => {
        input.value = input.dataset.label = label(a);
        input.dataset.code = a.account_code;
        typed = false;
        wrap.classList.remove('open');
        onPick(a);
    };
    input.addEventListener('focus', () => { typed = false; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { typed = true; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 250); });
    list.addEventListener('mousedown', e => {
        const opt = e.target.closest('.amp-combo-opt');
        if (!opt) return;
        e.preventDefault();
        pick(hits[Number(opt.dataset.i)]);
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') wrap.classList.remove('open');
        if (e.key === 'Enter' && wrap.classList.contains('open')) { e.preventDefault(); if (hits[0]) pick(hits[0]); }
    });
    input.addEventListener('blur', () => {
        wrap.classList.remove('open');
        typed = false;
        if (input.value !== (input.dataset.label || '')) input.value = input.dataset.label || '';
    });
}

/* ── Helpers ───────────────────────────────────────────────── */
function amp_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function amp_escAttr(text) {
    return String(text ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
}

function amp_toast(msg, type = 'info') {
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
    const span = document.createElement('span');
    span.style.flex = '1';
    span.textContent = msg;
    const x = document.createElement('button');
    x.innerHTML = '&times;';
    x.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;';
    x.onclick = () => t.remove();
    t.append(span, x);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
<?php
// Print JEV → the shared print preview (prp_open + prp_jevFromProforma).
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
