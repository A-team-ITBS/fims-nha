<?php

namespace PHPMaker2024\FIMS;

@session_start();
$_cibrv_api = Config('API.FIMS_URL');

/**
 * cibr-page.php — Cash In Bank Register (CIBR) list.
 *
 * Ported from the REGIONAL module's app/pages/Region/cibr-page.php (same list: summary cards, Bank
 * Account / Status / Date / search filters, one row per CIBR entry, an Actions dropdown with
 * View / Edit / Post to Register / Delete) — PAGE ONLY, adapted to this project's own conventions:
 *   - namespace PHPMaker2024\FIMS + Config('API.FIMS_URL'), not REGIONAL's own namespace/API base;
 *   - permission checks follow this file's own simple user-level/superadmin pattern (see
 *     budget-req-page.php / memo-req-page.php's own top-of-file checks) instead of REGIONAL's
 *     PagePermission class, which doesn't exist in this project;
 *   - the table is this project's own hand-rolled "nha-tbl" + manual pagination (the bgr_ / mrq_
 *     prefixed pattern used throughout this app) instead of the jQuery DataTables plugin the source page used — no
 *     other page here pulls in DataTables, so this stays consistent rather than adding a new
 *     front-end dependency for one page.
 *
 * The backend (app/services/CibrService.php + app/routes/cibr.php, backed by a new fims.cibr table
 * and fims.disbursement_vouchers.cibr_id — see "60 - fims_cibr.sql" / "86 - disbursement_vouchers_
 * add_cibr_id.sql") is a from-scratch rewrite against THIS project's own schema, not a port of the
 * source's CashInBankRegisterService — that one is built on accounting.vouchers/treasury.checks/
 * regional.cash_in_bank_register/uac.departments, none of which exist here. The real equivalents are
 * fims.disbursement_vouchers (a DV qualifies once its own status is RELEASED — see
 * DisbursementVoucherService's own doc comment) and fims.checks (its released check's own
 * bank_account_id, never picked by the caller); CIBR entries are scoped by rc_id (fims.
 * responsibility_code), this project's org-unit column everywhere else, not department_id.
 *
 * Create/Edit (cibrf_open, form/cibr-form.php) and View (cibrd_open, readone/cibr-readone.php) are
 * both wired to the real backend now. The source's readone was NOT ported as-is, though — it's built
 * entirely around a MOOE object-code ledger/PDF export (CashInBankRegisterService::fetchLedgerRows(),
 * a government bank-register print format) that has no equivalent here; this project's own readone is
 * a plain detail view (header fields + linked DV table) over CibrService::fetchEntry(), no ledger/PDF.
 */

$userid = CurrentUserID();
$userLevel = CurrentUserLevel();
// Same superadmin recognition as every other page here (budget-req-page.php, memo-req-page.php): user
// id -1, or a user_level_id list that includes -1. No CIBR-specific role/permission table exists yet in
// this project (the source's PagePermission read one from REGIONAL's own schema) — until one is added,
// every logged-in user who reaches this page can view, add, edit and delete, same as any other page
// here with no extra role gate of its own. Swap $_cibrv_canAdd/$_cibrv_canEdit/$_cibrv_canDelete for
// real checks once that's defined.
$_cibrv_isAdmin = (int) $userid === -1
    || in_array(-1, array_map('intval', explode(',', (string) $userLevel)), true);
$_cibrv_canAdd = true;
$_cibrv_canEdit = true;
$_cibrv_canDelete = true;
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
/* ── Actions dropdown menu — the same markup/behavior every other list page here uses
   (budget-req-page.php, memo-req-page.php each keep their own copy inline too). ── */
.nha-tools-menu { position: relative; display: inline-block; }
.nha-menu-trigger {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 5px 10px; border-radius: 6px; font-size: 11px;
    font-weight: 600; cursor: pointer; border: 1px solid var(--afims-border, #E4ECF2);
    background: var(--afims-surface, #FFFFFF); color: var(--afims-text, #1A1B21); white-space: nowrap;
    font-family: 'IBM Plex Sans', sans-serif; transition: all .15s;
}
.nha-menu-trigger:hover { background: var(--afims-surface-subtle, #F4F7FA); border-color: var(--afims-text-disabled, #A9AAB8); }
.nha-menu-trigger svg { width: 12px; height: 12px; flex-shrink: 0; }
.nha-tools-dropdown {
    display: none; position: fixed;
    min-width: 160px; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--afims-border, #E4ECF2);
    border-radius: 8px; box-shadow: 0 8px 24px rgba(0,0,0,.12);
    z-index: 9999; padding: 4px 0;
}
.nha-tools-dropdown.open { display: block; }
.nha-menu-item {
    display: flex; align-items: center; gap: 8px;
    padding: 8px 12px; font-size: 12px; font-weight: 500;
    color: var(--afims-text, #1A1B21); text-decoration: none; white-space: nowrap;
    cursor: pointer; transition: background .1s;
}
.nha-menu-item:hover { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-heading, #000E3E); }
.nha-menu-item svg { width: 13px; height: 13px; flex-shrink: 0; opacity: .7; }
.nha-menu-divider { border-top: 1px solid var(--afims-border, #E4ECF2); margin: 3px 0; }
</style>

<div id="cibrv-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="nha-hdr no-print">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg width="22" height="22" fill="none" viewBox="0 0 24 24">
                    <path stroke="#fff" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                </svg>
            </div>
            <div>
                <p class="nha-hdr-title">Cash In Bank Register (CIBR)</p>
            </div>
        </div>
        <div class="nha-hdr-r">
            <?php if ($_cibrv_canAdd) { ?>
            <button type="button" id="cibrv-btn-new" class="nha-btn-hdr" onclick="cibrf_open()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                </svg>
                New CIBR Entry
            </button>
            <?php } ?>
            <button class="nha-btn-hdr" id="cibrv-refresh" title="Refresh data" onclick="cibrvLoad()">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── ERROR BANNER ───────────────────────────────────── -->
    <div id="cibrv-error-banner" style="display:none;" class="nha-error">
        <svg fill="none" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        <span id="cibrv-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary fade-up" id="cibrv-cards">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Total Registered Amount</div>
                    <div class="nha-sc-val" id="cibrv-kpi-total">—</div>
                </div>
                <div class="nha-sc-ico nha-ico-navy">
                    <svg fill="none" viewBox="0 0 24 24" width="18" height="18">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
            </div>
            <p class="nha-kpi-sub" id="cibrv-kpi-total-sub">0 entries</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Posted</div>
                    <div class="nha-sc-val" id="cibrv-kpi-posted">0</div>
                </div>
                <div class="nha-sc-ico nha-ico-green">
                    <svg fill="none" viewBox="0 0 24 24" width="18" height="18">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <p class="nha-kpi-sub">Finalized register entries</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Draft</div>
                    <div class="nha-sc-val" id="cibrv-kpi-draft">0</div>
                </div>
                <div class="nha-sc-ico nha-ico-amber">
                    <svg fill="none" viewBox="0 0 24 24" width="18" height="18">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
            </div>
            <p class="nha-kpi-sub">Not yet posted</p>
        </div>
        <div class="nha-sc nha-sc-red">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">DVs Covered</div>
                    <div class="nha-sc-val" id="cibrv-kpi-dvs">0</div>
                </div>
                <div class="nha-sc-ico nha-ico-red">
                    <svg fill="none" viewBox="0 0 24 24" width="18" height="18">
                        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
            </div>
            <p class="nha-kpi-sub">Across listed entries</p>
        </div>
    </div>

    <!-- ── FILTER BAR ─────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">

            <div class="nha-filter-group">
                <label class="nha-filter-label">Bank Account</label>
                <select id="cibrv-filter-bank" class="nha-filter-select" onchange="cibrvLoad()">
                    <option value="">All Banks</option>
                </select>
            </div>

            <div class="nha-filter-group">
                <label class="nha-filter-label">Status</label>
                <select id="cibrv-filter-status" class="nha-filter-select" onchange="cibrvLoad()">
                    <option value="">All Status</option>
                    <option value="DRAFT">Draft</option>
                    <option value="POSTED">Posted</option>
                    <option value="CANCELLED">Cancelled</option>
                </select>
            </div>

            <div class="nha-filter-group nha-filter-group-fixed">
                <label class="nha-filter-label">Date From</label>
                <input type="date" id="cibrv-filter-date-from" class="nha-filter-input" onchange="cibrvLoad()">
            </div>

            <div class="nha-filter-group nha-filter-group-fixed">
                <label class="nha-filter-label">Date To</label>
                <input type="date" id="cibrv-filter-date-to" class="nha-filter-input" onchange="cibrvLoad()">
            </div>

            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="cibrv-filter-search" class="nha-filter-input"
                        placeholder="CIBR number, reference, DV number…"
                        oninput="cibrv_onSearch(this.value);this.nextElementSibling.hidden=!this.value" />
                    <button class="nha-filter-clear-btn" id="cibrv-search-clear" hidden type="button"
                        onclick="document.getElementById('cibrv-filter-search').value='';this.hidden=true;cibrv_onSearch('')">×</button>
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
                        <th>#</th>
                        <th>CIBR Number</th>
                        <th>Registration Date</th>
                        <th>Bank Account</th>
                        <th class="text-center">DVs</th>
                        <th class="text-right">Total Amount (₱)</th>
                        <th class="text-center">LV</th>
                        <th class="no-print text-center">Actions</th>
                    </tr>
                </thead>
                <tbody id="cibrv-tbody"></tbody>
            </table>
        </div>
    </div>
    <div class="nha-pagination" id="cibrv-pagination"></div>

</div><!-- /#cibrv-root -->

<!-- ── TOAST ──────────────────────────────────────── -->
<div id="nha-toast-container"></div>

<script>
/* ═══════════════════════════════════════════════════════════════
   NHA-FIMS — Cash In Bank Register (CIBR) List Page
   API-driven | prefix: cibrv_
   Pagination is this project's own hand-rolled pattern (fetch a page, render rows, render page
   buttons) — see budget-req-page.php's bgr_load()/bgr_renderTable()/bgr_goTo() for the same idea —
   rather than the jQuery DataTables plugin the source REGIONAL page used.
═══════════════════════════════════════════════════════════════ */

const CIBRV_API = {
    list:   '<?php echo $_cibrv_api; ?>' + '/cibr/list',
    delete: '<?php echo $_cibrv_api; ?>' + '/cibr/delete/',
    post:   '<?php echo $_cibrv_api; ?>' + '/cibr/post/',
    banks:  '<?php echo $_cibrv_api; ?>' + '/cibr/bank-accounts',
};

const CIBRV_CAN_EDIT   = <?php echo $_cibrv_canEdit ? 'true' : 'false'; ?>;
const CIBRV_CAN_DELETE = <?php echo $_cibrv_canDelete ? 'true' : 'false'; ?>;

let cibrv_rows = [];
let cibrv_page = 1;
const CIBRV_PAGE_SIZE = 10;
let cibrv_lastPage = 1;
let cibrv_state = {
    bankFilter: '', statusFilter: '', dateFrom: '', dateTo: '', search: '', searchTimer: null,
};

const $cibrv = id => document.getElementById(id);

function cibrv_fmtPeso(v) {
    v = parseFloat(v) || 0;
    if (Math.abs(v) >= 1e9) return '₱' + (v / 1e9).toFixed(2) + 'B';
    if (Math.abs(v) >= 1e6) return '₱' + (v / 1e6).toFixed(2) + 'M';
    if (Math.abs(v) >= 1e3) return '₱' + (v / 1e3).toFixed(1) + 'K';
    return '₱' + v.toFixed(2);
}
function cibrv_fmtPesoFull(v) {
    v = parseFloat(v) || 0;
    return '₱ ' + v.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function cibrv_fmtDate(str) {
    if (!str) return '—';
    return new Date(str).toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function cibrv_esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function cibrv_showError(msg) { $cibrv('cibrv-error-banner').style.display = 'flex'; $cibrv('cibrv-error-msg').textContent = msg; }
function cibrv_hideError()    { $cibrv('cibrv-error-banner').style.display = 'none'; }

async function cibrv_apiFetch(url) {
    const res  = await fetch(url, { credentials: 'same-origin' });
    const json = await res.json().catch(() => null);
    // Surface the server's own message when it sent one (CibrService wraps every failure as
    // {success:false, message:'...'}, even on a 500) — a bare "HTTP 500" told the caller nothing.
    if (!res.ok) throw new Error((json && json.message) || ('HTTP ' + res.status));
    return json ?? { success: false, message: 'Empty response from server.' };
}

/* ── Load bank account filter options ────────────────────────── */
async function cibrv_loadBanks() {
    try {
        const json = await cibrv_apiFetch(CIBRV_API.banks);
        const rows = json.data || json.records || [];
        const sel  = $cibrv('cibrv-filter-bank');
        rows.forEach(b => {
            const opt = document.createElement('option');
            opt.value = b.bank_account_id;
            opt.textContent = `${b.bank_name} — ${b.account_name} (${b.account_number})`;
            sel.appendChild(opt);
        });
    } catch (_) { /* bank filter unavailable — silently skip rather than block the rest of the page */ }
}

/* ── Update summary cards ─────────────────────────────────────── */
function cibrv_updateCards(data) {
    data = data || [];
    let totalAmt = 0, posted = 0, draft = 0, dvCount = 0;
    data.forEach(r => {
        totalAmt += parseFloat(r.total_amount || 0);
        if (r.status === 'POSTED') posted++;
        if (r.status === 'DRAFT')  draft++;
        dvCount  += parseInt(r.dv_count || 0, 10);
    });
    $cibrv('cibrv-kpi-total').textContent     = cibrv_fmtPeso(totalAmt);
    $cibrv('cibrv-kpi-total-sub').textContent = `${cibrv_fmtPesoFull(totalAmt)} · ${data.length} entr${data.length !== 1 ? 'ies' : 'y'}`;
    $cibrv('cibrv-kpi-posted').textContent    = posted;
    $cibrv('cibrv-kpi-draft').textContent     = draft;
    $cibrv('cibrv-kpi-dvs').textContent       = dvCount;
}

/* ── Table ─────────────────────────────────────────────────────── */
function cibrv_renderTable(rows) {
    const tbody = $cibrv('cibrv-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" style="width:32px;height:32px;margin-bottom:8px;"><path d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
            <span class="nha-empty-title">No CIBR entries found</span>
        </div></td></tr>`;
        return;
    }

    tbody.innerHTML = rows.map((r, i) => {
        const isDraft = r.status === 'DRAFT';
        const canEdit = CIBRV_CAN_EDIT && isDraft;
        const canDel  = CIBRV_CAN_DELETE && isDraft;
        const seq = (cibrv_page - 1) * CIBRV_PAGE_SIZE + i + 1;
        return `<tr>
            <td class="nha-td-seq">${seq}</td>
            <td><a href="javascript:void(0);" onclick="cibrd_open(${r.id})" class="nha-tbl-link nha-mono">${cibrv_esc(r.cibr_number || '—')}</a></td>
            <td><span class="nha-td-date">${cibrv_fmtDate(r.transaction_date)}</span></td>
            <td>${cibrv_esc(r.bank_name || '—')}<br><small class="nha-mono" style="color:var(--afims-text-disabled, #A9AAB8);">${cibrv_esc(r.account_number || '')}</small></td>
            <td class="text-center"><span class="nha-bdg nha-bdg-blue">${parseInt(r.dv_count, 10) || 0}</span></td>
            <td class="text-right nha-mono"><strong title="${cibrv_fmtPesoFull(r.total_amount)}">${cibrv_fmtPeso(r.total_amount)}</strong></td>
            <td class="text-center">${r.lv_number
                ? `<span class="nha-bdg nha-bdg-green nha-mono">${cibrv_esc(r.lv_number)}</span>`
                : `<span style="color:var(--afims-text-disabled, #A9AAB8);">—</span>`}</td>
            <td class="no-print text-center">
                <div class="nha-tools-menu">
                    <button class="nha-menu-trigger" onclick="cibrv_toggleMenu(this)">
                        <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                        Actions
                    </button>
                    <div class="nha-tools-dropdown">
                        <a class="nha-menu-item" href="javascript:void(0);" onclick="cibrd_open(${r.id});cibrv_closeMenus();">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            View
                        </a>
                        ${canEdit ? `
                        <a class="nha-menu-item" href="javascript:void(0);" onclick="cibrf_open(${r.id});cibrv_closeMenus();">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                            Edit
                        </a>
                        <a class="nha-menu-item" href="javascript:void(0);" onclick="cibrv_postEntry(${r.id});cibrv_closeMenus();" style="color:var(--afims-success-hover, #0C7539);">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Post to Register
                        </a>` : ''}
                        ${canDel ? `
                        <div class="nha-menu-divider"></div>
                        <a class="nha-menu-item" href="javascript:void(0);" onclick="cibrv_deleteEntry(${r.id});cibrv_closeMenus();" style="color:var(--afims-danger, #DC3545);">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            Delete
                        </a>` : ''}
                    </div>
                </div>
            </td>
        </tr>`;
    }).join('');
}

/* ── Pagination (same pattern as budget-req-page.php's bgr_renderPagination/bgr_goTo) ──────────── */
function cibrv_renderPagination(currentPage, lastPage) {
    const container = $cibrv('cibrv-pagination');
    if (lastPage <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, currentPage - 2); i <= Math.min(lastPage, currentPage + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === currentPage ? ' active' : ''}" onclick="cibrv_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${currentPage === 1 ? ' disabled' : ''}" onclick="cibrv_goTo(${currentPage - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${currentPage === lastPage ? ' disabled' : ''}" onclick="cibrv_goTo(${currentPage + 1})">›</button>`;
}
function cibrv_goTo(page) {
    if (page < 1 || page > cibrv_lastPage) return;
    cibrv_page = page;
    cibrvLoad(false);
}

/* ── Load one page from the API ───────────────────────────────── */
async function cibrvLoad(resetPage = true) {
    if (resetPage) cibrv_page = 1;
    window.PagePreloader?.show();
    cibrv_hideError();

    cibrv_state.bankFilter   = $cibrv('cibrv-filter-bank')?.value      || '';
    cibrv_state.statusFilter = $cibrv('cibrv-filter-status')?.value    || '';
    cibrv_state.dateFrom     = $cibrv('cibrv-filter-date-from')?.value || '';
    cibrv_state.dateTo       = $cibrv('cibrv-filter-date-to')?.value   || '';

    const params = new URLSearchParams({ page: cibrv_page, limit: CIBRV_PAGE_SIZE });
    if (cibrv_state.bankFilter)   params.set('bank_account_id', cibrv_state.bankFilter);
    if (cibrv_state.statusFilter) params.set('status', cibrv_state.statusFilter);
    if (cibrv_state.dateFrom)     params.set('date_from', cibrv_state.dateFrom);
    if (cibrv_state.dateTo)       params.set('date_to', cibrv_state.dateTo);
    if (cibrv_state.search)       params.set('search', cibrv_state.search);

    try {
        const json = await cibrv_apiFetch(`${CIBRV_API.list}?${params}`);
        if (!json.success) throw new Error(json.message || 'Failed to load CIBR entries.');
        cibrv_rows = json.data ?? [];
        cibrv_lastPage = json.pagination?.last_page ?? 1;
        cibrv_renderTable(cibrv_rows);
        cibrv_renderPagination(cibrv_page, cibrv_lastPage);
        cibrv_updateCards(cibrv_rows);
    } catch (e) {
        cibrv_showError('Could not load data: ' + e.message);
        cibrv_renderTable([]);
    } finally {
        window.PagePreloader?.hide();
    }
}

function cibrv_onSearch(val) {
    cibrv_state.search = val;
    clearTimeout(cibrv_state.searchTimer);
    cibrv_state.searchTimer = setTimeout(() => cibrvLoad(true), 400);
}

/* ── Dropdown menu helpers ───────────────────────────────────── */
function cibrv_toggleMenu(btn) {
    const drop   = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const isOpen = drop.classList.contains('open');
    document.querySelectorAll('.nha-tools-dropdown.open').forEach(d => d.classList.remove('open'));
    if (isOpen) return;
    const rect = btn.getBoundingClientRect();
    drop.style.top   = (rect.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - rect.right) + 'px';
    drop.classList.add('open');
}
function cibrv_closeMenus() {
    document.querySelectorAll('.nha-tools-dropdown.open').forEach(d => d.classList.remove('open'));
}
document.addEventListener('click', e => {
    if (!e.target.closest('.nha-tools-menu')) cibrv_closeMenus();
});
document.addEventListener('scroll', cibrv_closeMenus, true);

/* ── Post / Delete actions ───────────────────────────────────── */
function cibrv_postEntry(id) {
    Swal.fire({
        title: 'Post to Register?',
        text: 'This will finalize the CIBR entry and post each linked DV to the Cashbook Registry. This cannot be undone.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, post',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#0f2045',
    }).then(async result => {
        if (!result.isConfirmed) return;
        try {
            const res  = await fetch(CIBRV_API.post + id, { method: 'PATCH', credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Post failed');
            nha_toast('CIBR entry posted to register.', 'success');
            cibrvLoad(false);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: e.message, confirmButtonColor: '#0f2045' });
        }
    });
}

function cibrv_deleteEntry(id) {
    Swal.fire({
        title: 'Delete this CIBR entry?',
        text: 'This draft entry will be permanently deleted.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#be123c',
    }).then(async result => {
        if (!result.isConfirmed) return;
        try {
            const res  = await fetch(CIBRV_API.delete + id, { method: 'DELETE', credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Delete failed');
            nha_toast('CIBR entry deleted.', 'success');
            cibrvLoad(false);
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error', text: e.message, confirmButtonColor: '#0f2045' });
        }
    });
}

/* ── Shared toast utility — same convention as memo-req-page.php's own window.nha_toast ──────────── */
window.nha_toast = window.nha_toast || (function () {
    let _c = null;
    function _container() {
        if (!_c) { _c = document.createElement('div'); _c.id = 'nha-toast-container'; document.body.appendChild(_c); }
        return _c;
    }
    const _icons = {
        success: `<svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="#10b981" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>`,
        error:   `<svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="#ef4444" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>`,
        warning: `<svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="#f59e0b" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>`,
        info:    `<svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="#3b82f6" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>`,
    };
    return function (msg, type = 'success') {
        const item = document.createElement('div');
        const cls  = { error: ' nha-toast-error', warning: ' nha-toast-warning', info: ' nha-toast-info' }[type] || '';
        item.className = 'nha-toast-item' + cls;
        item.innerHTML = `<div class="nha-toast-icon">${_icons[type] || _icons.info}</div><span class="nha-toast-text">${msg}</span>`;
        _container().appendChild(item);
        setTimeout(() => {
            item.style.animation = 'nha-toast-out .22s ease forwards';
            setTimeout(() => item.remove(), 230);
        }, 3500);
    };
}());

window.cibrf_onSaved = () => cibrvLoad(false); // called by cibr-form.php after a save

/* ── Bootstrap ──────────────────────────────────────────────── */
cibrv_loadBanks();
cibrvLoad();
</script>

<?php include __DIR__ . '/form/cibr-form.php'; ?>
<?php include __DIR__ . '/readone/cibr-readone.php'; ?>
