<?php
/**
 * Regional Operating Cash Advance — Authority and Schedule Registry (the LIST side).
 *
 * Built on app/pages/pcf-page.php (same layout, helper layer and row-action menu). Each row is the cash advance
 * AUTHORITY granted to a regional Special Disbursing Officer (SDO): who holds it, the bank account it is credited to,
 * the COB budget behind it, and how much may be released per cycle and how often.
 *
 *   ca-page.php            this file: header, KPI cards, filters, table, row actions, the shared ca_ helper layer and
 *                          the lookups loaded once for both sides.
 *   form/ca-form.php       Add / Edit modal (ca_openModal) — the four parts + remarks + supporting documents;
 *                          Save Draft / Submit for Approval.
 *   readone/ca-readone.php Read-only View modal (cav_open).
 *
 * API: app/routes/cash_advance.php -> CashAdvanceService -> fims.cash_advances.
 * Supporting documents use the standard two-step: each file goes to POST /upload/file for its storage link, then the
 * batch to POST /upload/multi-upload, whose multiple_node_id is PATCHed onto the record.
 *
 * NOT HERE YET (later parts of the module): Request for Release (-> LAA), DV / check postings, the region's
 * Confirmation of Receipt and Cash in Bank register, utilization, and Liquidation.
 */

namespace PHPMaker2024\FIMS;

$_ca_api = Config('API.FIMS_URL');
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* ── Actions dropdown — same pattern as the Petty Cash Fund page ───────────── */
#ca-root .nha-tools-menu { position:relative;display:inline-block; }
#ca-root .nha-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;
    font-size:11px;font-weight:600;cursor:pointer;border:1px solid var(--afims-border, #E4ECF2);
    background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;
    font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
#ca-root .nha-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
#ca-root .nha-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.ca-dropdown { display:none;position:fixed;min-width:190px;background:var(--afims-surface, #FFFFFF);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);
    z-index:9999;padding:4px 0; }
.ca-dropdown.open { display:block; }
.ca-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;
    color:var(--afims-text, #1A1B21);text-decoration:none;white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;transition:background .1s; }
.ca-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.ca-menu-item.danger:hover { background:var(--afims-danger-soft, #FAE1E3);color:var(--afims-danger, #DC3545); }
.ca-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }
.ca-sub { margin-top:3px;font-size:11px;color:var(--afims-text-muted, #62657E); }
/* The Add / Edit modal and the View modal bring their own CSS — see form/ca-form.php and readone/ca-readone.php. */
</style>

<div id="ca-root" class="nha-root">

    <!-- ── HEADER ───────────────────────────────────────────── -->
    <div class="nha-hdr no-print">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <div>
                <div class="nha-hdr-title">Regional Cash Advance Registry</div>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button id="ca-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="ca-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Register a regional cash advance authority">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Register Cash Advance
            </button>
        </div>
    </div>

    <!-- ── KPI CARDS (every row matching the filters, not just this page) ── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Registered</div>
                <div class="nha-sc-val" id="ca-kpi-total">—</div>
            </div></div>
            <p class="nha-kpi-sub">Matches current filters</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">For Approval</div>
                <div class="nha-sc-val" id="ca-kpi-approval">—</div>
            </div></div>
            <p class="nha-kpi-sub">Awaiting review</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Approved</div>
                <div class="nha-sc-val" id="ca-kpi-approved">—</div>
            </div></div>
            <p class="nha-kpi-sub">Authorities in force</p>
        </div>
        <div class="nha-sc nha-sc-blue">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Authorized per Cycle</div>
                <div class="nha-sc-val" id="ca-kpi-amount">—</div>
            </div></div>
            <p class="nha-kpi-sub">Approved authorities only</p>
        </div>
    </div>

    <!-- ── FILTERS ──────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Status</label>
                <select id="ca-filter-status" class="nha-filter-select"><option value="">All Status</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <select id="ca-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Fund Source</label>
                <select id="ca-filter-fund" class="nha-filter-select"><option value="">All Fund Sources</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="ca-filter-search" class="nha-filter-input" placeholder="Search registration no., officer, region…">
                    <button class="nha-filter-clear-btn" id="ca-search-clear" hidden type="button">&times;</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ────────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Registration No.</th>
                        <th>Accountable Officer (SDO)</th>
                        <th>Region / RC</th>
                        <th>Fund Source</th>
                        <th>Release</th>
                        <th style="text-align:right;">Authorized per Cycle</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ca-tbody">
                    <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="ca-from">0</span>–<span id="ca-to">0</span></strong> of <strong><span id="ca-total">0</span></strong></span>
            <div id="ca-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- Add / Edit modal — its CSS, markup and JS (ca_openModal, ca_save, the Supporting Documents rows…) live in the form file. -->
    <?php include __DIR__ . '/form/ca-form.php'; ?>

    <!-- Read-only View modal (Actions → View): cav_open(id). -->
    <?php include __DIR__ . '/readone/ca-readone.php'; ?>

</div><!-- /#ca-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   REGIONAL CASH ADVANCE REGISTRY   prefix: ca_
   API: app/routes/cash_advance.php
═══════════════════════════════════════════════════════════════ */

const CA_BASE = '<?php echo rtrim((string) $_ca_api, '/'); ?>';
const CA_API  = CA_BASE + '/cash-advances';
const CA_PAGE_SIZE = 15;

let ca_page = 1;
// Loaded once on boot and reused by both the filters and the modal.
let ca_officers = [];
let ca_rcs      = [];
let ca_funds    = [];
let ca_years    = [];
let ca_statuses = [];
let ca_freqs    = [];
// The rows currently on screen, so a row action reads its OWN record instead of baking values into an onclick.
let ca_rows     = [];

const $ca = id => document.getElementById(id);

/* Fetch helper — a non-2xx or a { success:false } body both become a thrown Error carrying the server's own message.
   Pass the path WITHOUT a leading slash (ca_api('cash-advances/list')): on a sub-folder deployment
   _shared/subfolder-prefix.php prefixes every quoted "/word" string, which would double the folder after CA_BASE. */
async function ca_api(path, opts = {}) {
    const res = await fetch(CA_BASE + '/' + String(path).replace(/^\/+/, ''), { credentials: 'same-origin', ...opts });
    let json = null;
    try { json = await res.json(); } catch (_) { /* empty or non-JSON body */ }
    if (!res.ok || !json?.success) {
        throw new Error(json?.message || `Request failed (HTTP ${res.status}).`);
    }
    return json;
}

async function ca_confirm(title, text, confirmText = 'Yes', icon = 'question') {
    return (await Swal.fire({ title, text, icon, showCancelButton: true, confirmButtonText: confirmText })).isConfirmed;
}

/* Resolves the typed text, or null if cancelled. `required` makes the text mandatory. */
async function ca_askRemarks(title, placeholder, confirmText, required = true, requiredMsg = 'Remarks are required.') {
    const res = await Swal.fire({ title, input: 'textarea', inputPlaceholder: placeholder, showCancelButton: true, confirmButtonText: confirmText,
        inputValidator: v => (required && (!v || !v.trim()) ? requiredMsg : undefined) });
    return res.isConfirmed ? (res.value || '').trim() : null;
}

function ca_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}

function ca_money(n) {
    return '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function ca_moneyShort(n) {
    const v = Number(n) || 0;
    if (Math.abs(v) >= 1e6) return '₱' + (v / 1e6).toFixed(1) + 'M';
    if (Math.abs(v) >= 1e3) return '₱' + (v / 1e3).toFixed(1) + 'K';
    return ca_money(v);
}

// "2026-12-07 14:33:21" -> "Dec 7, 2026". Built from the parts so no timezone can shift the day.
function ca_date(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ''));
    if (!m) return '';
    const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    return isNaN(d) ? '' : d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

function ca_freqLabel(code) {
    return ca_freqs.find(f => f.code === code)?.label || code || '';
}

/* The badge color comes from the status row itself (settings_status.color). Guarded to a plain hex. */
function ca_statusBadge(row) {
    const name = row.status_name || 'Unknown';
    const color = /^#[0-9a-fA-F]{3,8}$/.test(String(row.status_color || '')) ? row.status_color : '#64748B';
    return `<span class="nha-bdg" style="background:${color}1A;color:${color};border:1px solid ${color}40;">${ca_esc(name)}</span>`;
}

const CA_EDITABLE = ['DRAFT', 'RETURNED'];
const ca_isEditable = r => CA_EDITABLE.includes(String(r.status_code || '').toUpperCase());
const ca_isForApproval = r => String(r.status_code || '').toUpperCase() === 'FOR_APPROVAL';

/* ── Boot ──────────────────────────────────────────────────── */
async function ca_boot() {
    // Lookups first: the Status / Year / Fund Source filters are built from them.
    await ca_loadLookups();
    ca_bindEvents();
    ca_load();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', ca_boot);
} else {
    ca_boot();
}

/* Officers, responsibility centers, fund sources, fiscal years, statuses + frequencies — one pass for BOTH the filters here
   and the modal's own selects (form/ca-form.php fills those from the arrays this sets). A failure in any one is reported
   without taking the others down. */
async function ca_loadLookups() {
    const [officers, rcs, funds, years, lookups] = await Promise.allSettled([
        ca_api('accountable-officers/all?status=ACTIVE&with_accountability=1'),
        ca_api('responsibility-center/all?status=Active'),
        ca_api('type_of_fund/all'),
        ca_api('fiscal_year/all'),
        ca_api('cash-advances/lookups'),
    ]);

    if (officers.status === 'fulfilled') ca_officers = officers.value.data ?? [];
    else ca_toast('Could not load accountable officers: ' + officers.reason.message, 'error');

    if (rcs.status === 'fulfilled') ca_rcs = rcs.value.data ?? [];
    else ca_toast('Could not load responsibility centers: ' + rcs.reason.message, 'error');

    if (funds.status === 'fulfilled') {
        ca_funds = funds.value.data ?? [];
        $ca('ca-filter-fund').insertAdjacentHTML('beforeend', ca_funds.map(f =>
            `<option value="${ca_esc(f.type_of_fund_id)}">${ca_esc(f.name)}</option>`).join(''));
    } else ca_toast('Could not load fund sources: ' + funds.reason.message, 'error');

    if (years.status === 'fulfilled') {
        ca_years = years.value.data ?? [];
        $ca('ca-filter-fy').insertAdjacentHTML('beforeend', ca_years.map(y =>
            `<option value="${ca_esc(y.fiscal_yr)}">${ca_esc(y.fiscal_yr)}</option>`).join(''));
    } else ca_toast('Could not load fiscal years: ' + years.reason.message, 'error');

    if (lookups.status === 'fulfilled') {
        ca_statuses = lookups.value.data ?? [];
        ca_freqs    = lookups.value.frequencies ?? [];
        $ca('ca-filter-status').insertAdjacentHTML('beforeend', ca_statuses.map(s =>
            `<option value="${ca_esc(s.status_code)}">${ca_esc(s.name)}</option>`).join(''));
    } else ca_toast('Could not load statuses: ' + lookups.reason.message, 'error');

    ca_fillModalLookups();   // Region / Fiscal Year / Fund Source / Frequency — form/ca-form.php
}

function ca_bindEvents() {
    $ca('ca-refresh').addEventListener('click', () => { ca_page = 1; ca_load(); });
    $ca('ca-add').addEventListener('click', () => ca_openModal('add'));
    ca_bindModalEvents();

    ['ca-filter-status', 'ca-filter-fy', 'ca-filter-fund'].forEach(id =>
        $ca(id).addEventListener('change', () => { ca_page = 1; ca_load(); }));

    let searchTimer;
    const searchEl = $ca('ca-filter-search');
    const clearBtn = $ca('ca-search-clear');
    searchEl.addEventListener('input', () => {
        clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { ca_page = 1; ca_load(); }, 300);
    });
    clearBtn.addEventListener('click', () => {
        searchEl.value = '';
        searchEl.focus();
        clearBtn.hidden = true;
        ca_page = 1;
        ca_load();
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.nha-tools-menu')) ca_closeMenus();
    });
    document.addEventListener('scroll', ca_closeMenus, true);
}

/* ── Load ──────────────────────────────────────────────────── */
async function ca_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({
            search         : $ca('ca-filter-search').value || '',
            status_code    : $ca('ca-filter-status').value || '',
            fiscal_yr      : $ca('ca-filter-fy').value || '',
            type_of_fund_id: $ca('ca-filter-fund').value || '',
            central        : '1',   // the server only honours this for the central review RC
            page           : ca_page,
            limit          : CA_PAGE_SIZE,
        });
        const json = await ca_api(`cash-advances/list?${params}`);

        ca_renderTable(json.data ?? []);
        ca_renderPagination(json.pagination ?? {});

        const s = json.summary ?? {};
        $ca('ca-kpi-total').textContent    = json.pagination?.total ?? (json.data ?? []).length;
        $ca('ca-kpi-approval').textContent = s.for_approval ?? '—';
        $ca('ca-kpi-approved').textContent = s.approved ?? '—';
        $ca('ca-kpi-amount').textContent   = ca_moneyShort(s.authorized_total);
    } catch (e) {
        ca_renderTable([], e.message);
        ca_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

function ca_renderTable(rows, errMsg) {
    ca_rows = Array.isArray(rows) ? rows : [];
    const tbody = $ca('ca-tbody');
    if (errMsg) {
        tbody.innerHTML = `<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${ca_esc(errMsg)}</span></div></td></tr>`;
        return;
    }
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No regional cash advances found.</span></div></td></tr>';
        return;
    }
    const offset = (ca_page - 1) * CA_PAGE_SIZE;
    tbody.innerHTML = rows.map((r, i) => `<tr>
        <td class="nha-td-seq">${offset + i + 1}</td>
        <td><code class="nha-code">${ca_esc(r.ca_number || '—')}</code><div class="ca-sub">FY ${ca_esc(r.fiscal_yr || '—')}</div></td>
        <td><div style="font-weight:600;">${ca_esc(r.officer_name)}</div>${r.position_title ? `<div class="ca-sub">${ca_esc(r.position_title)}</div>` : ''}</td>
        <td>${r.rc_code ? `<span class="nha-bdg nha-bdg-blue">${ca_esc(r.rc_code)} — ${ca_esc(r.rc_name)}</span>` : '—'}</td>
        <td>${ca_esc(r.fund_source_name || '—')}</td>
        <td>${ca_esc(ca_freqLabel(r.release_frequency) || '—')}${r.effectivity_date ? `<div class="ca-sub">Effective ${ca_esc(ca_date(r.effectivity_date))}</div>` : ''}</td>
        <td style="text-align:right;font-family:'IBM Plex Mono',monospace;font-weight:600;">${ca_money(r.authorized_amount)}</td>
        <td>${ca_statusBadge(r)}</td>
        <td>${ca_actionMenu(r)}</td>
    </tr>`).join('');
}

const CA_ICON = {
    eye: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
    edit: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
    send: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>',
    check: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>',
    undo: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>',
    trash: '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>',
};

/* What the menu offers follows the status: Draft / Returned can be edited, submitted or deleted; For Approval can be
   approved or returned; everything can be viewed. */
function ca_actionMenu(r) {
    const id = Number(r.cash_advance_id);
    const item = (fn, icon, label, cls = '') =>
        `<a class="ca-menu-item ${cls}" href="javascript:void(0);" onclick="ca_closeMenus();${fn}">${icon}${label}</a>`;
    let html = item(`cav_open(${id})`, CA_ICON.eye, 'View');
    if (ca_isEditable(r)) {
        html += item(`ca_edit(${id})`, CA_ICON.edit, 'Edit')
              + item(`ca_submit(${id})`, CA_ICON.send, 'Submit for Approval')
              + '<div class="ca-menu-divider"></div>'
              + item(`ca_delete(${id})`, CA_ICON.trash, 'Delete', 'danger');
    } else if (ca_isForApproval(r)) {
        html += '<div class="ca-menu-divider"></div>'
              + item(`ca_review(${id}, 'approve')`, CA_ICON.check, 'Approve')
              + item(`ca_review(${id}, 'return')`, CA_ICON.undo, 'Return for Revision');
    }
    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" onclick="ca_toggleMenu(this)">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="ca-dropdown">${html}</div>
    </div>`;
}

/* Positioned with fixed coordinates so the table's own overflow never clips it. */
function ca_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.ca-dropdown');
    const isOpen = drop.classList.contains('open');
    ca_closeMenus();
    if (isOpen) return;
    const rect = btn.getBoundingClientRect();
    drop.style.top = (rect.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - rect.right) + 'px';
    drop.classList.add('open');
}

function ca_closeMenus() {
    document.querySelectorAll('.ca-dropdown.open').forEach(d => d.classList.remove('open'));
}

/* ── Pagination ────────────────────────────────────────────── */
function ca_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = CA_PAGE_SIZE } = p;
    $ca('ca-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $ca('ca-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $ca('ca-total').textContent = total;

    const container = $ca('ca-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="ca_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="ca_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="ca_goTo(${current_page + 1})">›</button>`;
}

function ca_goTo(page) { if (page >= 1) { ca_page = page; ca_load(); } }

/* ── Workflow actions (list menu and the View modal's footer both call these) ───────────────────────────────
   Each returns whether it actually happened — declining the confirmation or a failed call give false, which the
   View modal checks before closing itself. */
async function ca_submit(id) {
    if (!await ca_confirm('Submit for approval?', 'Once submitted it can no longer be edited unless it is returned.', 'Submit')) return false;
    try {
        const json = await ca_api(`cash-advances/submit/${encodeURIComponent(id)}`, { method: 'PATCH' });
        ca_toast(json.message || 'Submitted for approval.', 'success');
        ca_load();
        return true;
    } catch (e) {
        ca_toast(e.message, 'error');
        return false;
    }
}

async function ca_review(id, action) {
    let remarks = '';
    if (action === 'return') {
        remarks = await ca_askRemarks('Return for revision', 'What needs to be corrected?', 'Return', true, 'State the reason for returning it.');
        if (remarks === null) return false;
    } else {
        if (!await ca_confirm('Approve this cash advance authority?', 'The region may then request releases against it.', 'Approve')) return false;
    }
    try {
        const json = await ca_api(`cash-advances/review/${encodeURIComponent(id)}`, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action, remarks }),
        });
        ca_toast(json.message || 'Done.', 'success');
        ca_load();
        return true;
    } catch (e) {
        ca_toast(e.message, 'error');
        return false;
    }
}

async function ca_delete(id) {
    if (!await ca_confirm('Delete this cash advance?', 'Its registration number will not be reissued.', 'Delete', 'warning')) return false;
    try {
        await ca_api(`cash-advances/delete/${encodeURIComponent(id)}`, { method: 'DELETE' });
        ca_toast('Cash advance deleted.', 'success');
        ca_load();
        return true;
    } catch (e) {
        ca_toast(e.message, 'error');
        return false;
    }
}

/* ── Toast — same stack the other registry pages use, so they share one #nha-toast-wrap. ───────────────── */
function ca_toast(msg, type = 'info') {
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
    span.textContent = msg;                 // textContent — messages may carry server text
    const close = document.createElement('button');
    close.innerHTML = '&times;';
    close.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
    close.onclick = () => t.remove();
    t.append(span, close);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
