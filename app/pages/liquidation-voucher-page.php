<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Liquidation Voucher list (views/LiquidationVoucherPage.php includes this). Global: a liquidation is recorded against a source document
// (a Petty Cash Voucher today, a DV later) — API app/routes/liquidation_voucher.php -> LiquidationVoucherService -> fims.liquidations_voucher.
// The New Liquidation modal is form/lv-form.php and the View modal is readone/lv-readone.php, both included below (same arrangement as
// voucher.php + voucher/form.php + voucher/readone.php).
//   ?pcv=<petty_cash_voucher_id> — the PCV list's "Liquidate" / "View Liquidation" buttons land here: opens its liquidation if it has one,
//   otherwise the New Liquidation form with that PCV preselected. Named "pcv", not "view"/"edit" (names the framework itself reads).
$_lv_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_lv_pcv = (int) ($_GET['pcv'] ?? 0);
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="lv-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Liquidation Vouchers</h1>
            <p class="app-page-subtitle">Account for released cash: the actual amount spent per expense, the OR / SI presented, and any excess cash returned.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="lv-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="lv-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Record a liquidation" onclick="lvf_open()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New Liquidation
            </button>
        </div>
    </div>

    <div id="lv-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="lv-error-msg">Failed to load data.</span>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Source</label>
                <select id="lv-filter-type" class="nha-filter-select">
                    <option value="">All Sources</option>
                    <option value="PCV">Petty Cash Voucher</option>
                    <option value="DV">Disbursement Voucher</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="lv-filter-search" class="nha-filter-input" placeholder="LV number, document no., custodian…">
                </div>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>LV Number</th>
                        <th>Source</th>
                        <th>Custodian / Payee</th>
                        <th class="text-end">Amount Granted</th>
                        <th class="text-end">Actual Paid</th>
                        <th class="text-end">Excess / Additional</th>
                        <th>Liquidated</th>
                        <th class="no-print">Actions</th>
                    </tr>
                </thead>
                <tbody id="lv-tbody"><tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="lv-from">0</span>–<span id="lv-to">0</span></strong> of <strong><span id="lv-total">0</span></strong></span>
            <div id="lv-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- The modals must live inside .nha-root — every .nha-overlay / .nha-modal rule in nha-fims.css is scoped to it -->
<?php
include __DIR__ . '/form/lv-form.php';        // New Liquidation modal — lvf_open(ctx), calls window.lvf_onSaved
include __DIR__ . '/readone/lv-readone.php';  // View modal — lvr_open(id)
?>
</div>

<script>
/* ══ LIQUIDATION VOUCHER LIST   prefix: lv_ ═══════════════════════════ */
const LV_BASE = <?= json_encode($_lv_api) ?>;
const LV_PCV  = <?= (int) $_lv_pcv ?>;   // PCV to liquidate / view on load (0 = none)
const LV_PAGE_SIZE = 15;
let lv_page = 1;
let lv_searchTimer = null;
const $lv = id => document.getElementById(id);

// `path` carries NO leading "/" (the "/" is joined here, outside any quoted literal): on a sub-folder deployment _shared/subfolder-prefix.php
// prefixes every bare-quoted "/word" in the page's JS, and LV_BASE already carries that prefix — a "/liquidation-vouchers/…" literal became
// https://host/fims-nha/api/fims-nha/liquidation-vouchers/… (401). Same convention as print-preview-readone.php.
async function lv_api(path, opts = {}) {
    const res = await fetch(LV_BASE + '/' + path, { credentials: 'same-origin', ...opts });
    let json = null;
    try { json = await res.json(); } catch (_) { /* empty or non-JSON body */ }
    if (!res.ok || !json?.success) throw new Error(json?.message || `Request failed (HTTP ${res.status}).`);
    return json;
}
function lv_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div'); d.textContent = text; return d.innerHTML.replace(/"/g, '&quot;');
}
function lv_money(n) { return '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function lv_fmtDate(s) {
    if (!s) return '—';
    const d = new Date(String(s).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function lv_toast(msg, type = 'info') {
    let wrap = document.getElementById('nha-toast-container');
    if (!wrap) { wrap = document.createElement('div'); wrap.id = 'nha-toast-container'; document.body.appendChild(wrap); }
    const t = document.createElement('div');
    t.className = 'nha-toast nha-toast-' + (['success', 'error', 'warning', 'info'].includes(type) ? type : 'info');
    const body = document.createElement('div'); body.className = 'nha-toast-body'; body.textContent = msg;
    const close = document.createElement('button'); close.className = 'nha-toast-close'; close.innerHTML = '&times;'; close.onclick = () => t.remove();
    t.append(body, close); wrap.appendChild(t);
    requestAnimationFrame(() => t.classList.add('show'));
    setTimeout(() => t.remove(), 4000);
}

async function lv_load() {
    $lv('lv-error').style.display = 'none';
    try {
        const params = new URLSearchParams({ page: lv_page, limit: LV_PAGE_SIZE, source_type: $lv('lv-filter-type').value, search: $lv('lv-filter-search').value.trim() });
        const json = await lv_api('liquidation-vouchers/list?' + params);
        lv_renderTable(json.data ?? []);
        lv_renderPagination(json.pagination ?? {});
    } catch (e) {
        lv_renderTable([]);
        $lv('lv-error').style.display = 'flex'; $lv('lv-error-msg').textContent = 'Could not load data: ' + e.message;
    }
}

function lv_renderTable(rows) {
    const tbody = $lv('lv-tbody');
    if (!rows.length) { tbody.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No liquidation vouchers found.</span></div></td></tr>'; return; }
    tbody.innerHTML = rows.map(r => {
        const extra = Number(r.additional_reimbursement) > 0;
        const diff = extra ? r.additional_reimbursement : r.excess_cash;
        return `<tr>
        <td class="nha-mono"><a href="javascript:void(0)" class="nha-tbl-link" onclick="lvr_open(${r.liquidation_voucher_id})">${lv_esc(r.lv_number) || '—'}</a></td>
        <td>${lv_esc(r.source_type)} <span class="nha-mono">${lv_esc(r.source_no)}</span></td>
        <td>${lv_esc(r.payee_name) || '—'}</td>
        <td class="text-end nha-mono">${lv_money(r.amount_granted)}</td>
        <td class="text-end nha-mono">${lv_money(r.total_amount_paid)}</td>
        <td class="text-end nha-mono">${lv_money(diff)} <span style="font-size:10px;color:var(--afims-text-muted, #62657E);">${extra ? 'additional' : 'excess'}</span></td>
        <td class="nha-td-date">${lv_fmtDate(r.liquidated_at)}</td>
        <td class="no-print"><button type="button" class="nha-btn-act view" onclick="lvr_open(${r.liquidation_voucher_id})">View</button></td>
    </tr>`;
    }).join('');
}

function lv_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = LV_PAGE_SIZE } = p;
    $lv('lv-from').textContent = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $lv('lv-to').textContent = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $lv('lv-total').textContent = total;
    const box = $lv('lv-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++)
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="lv_goTo(${i})">${i}</button>`);
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="lv_goTo(${current_page - 1})">‹</button>` + pages.join('')
        + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="lv_goTo(${current_page + 1})">›</button>`;
}
function lv_goTo(page) { if (page >= 1) { lv_page = page; lv_load(); } }

// After a liquidation is saved: refresh the list and show the voucher that was just created.
window.lvf_onSaved = json => { lv_load(); const id = json?.data?.liquidation_voucher_id; if (id) lvr_open(id); };

async function lv_boot() {
    $lv('lv-refresh').addEventListener('click', lv_load);
    $lv('lv-filter-type').addEventListener('change', () => { lv_page = 1; lv_load(); });
    $lv('lv-filter-search').addEventListener('input', () => { clearTimeout(lv_searchTimer); lv_searchTimer = setTimeout(() => { lv_page = 1; lv_load(); }, 300); });
    lv_load();
    if (LV_PCV > 0) {
        history.replaceState(null, '', location.pathname); // a refresh must not reopen it
        try {
            const j = await lv_api('liquidation-vouchers/by-source?type=PCV&id=' + LV_PCV);
            lvr_open(j.data.liquidation_voucher_id);
        } catch (_) { lvf_open({ source_type: 'PCV', source_id: LV_PCV }); }
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', lv_boot);
else lv_boot();
</script>
