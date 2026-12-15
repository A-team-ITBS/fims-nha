<?php
namespace PHPMaker2024\FIMS;
// Cash Flow Line Setup — manage the editable layout of the Detailed Statement of Cash Flows
// (fims.cash_flow_detailed_lines via /cash_flow/detailed/lines CRUD). Reached at /CashFlowPage/setup.
$_cfs_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_cfs_api = preg_match('~/api$~', $_cfs_api) ? $_cfs_api : $_cfs_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="cfs-root" class="nha-root nha-fs">

    <!-- Header -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Cash Flow Line Setup</h1>
            <p class="app-page-subtitle">Add, edit, reorder and delete the Statement of Cash Flows lines. Choose the <strong>View</strong> and <strong>Method</strong>
                below — the same as the report — to edit that format's lines. Lines mapped to chart-of-accounts code(s) pull figures from
                the General Ledger; the rest print as 0 placeholders. Changes take effect immediately.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="/CashFlowPage" class="nha-btn-hdr" title="Back to the Cash Flow report">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Back to report
            </a>
            <button id="cfs-add" type="button" class="nha-btn-hdr nha-btn-primary" title="Add a new line">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add line
            </button>
        </div>
    </div>

    <div id="cfs-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="cfs-error-msg"></span>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cfs-view">View</label>
                <select id="cfs-view" class="nha-filter-select">
                    <option value="consolidated" selected>Consolidated</option>
                    <option value="detailed">Detailed</option>
                    <option value="condensed">Condensed</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cfs-method">Method</label>
                <select id="cfs-method" class="nha-filter-select">
                    <option value="indirect" selected>Indirect Method</option>
                    <option value="direct">Direct Method</option>
                </select>
            </div>
        </div>
        <p id="cfs-layout-note" style="font-size:12px; color:#667; margin:10px 2px 0; text-transform:none;"></p>
    </div>

    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr>
                        <th style="width:44%;">Particulars</th>
                        <th style="width:10%;">Group</th>
                        <th style="width:14%;">Type</th>
                        <th style="width:22%;">Accounts</th>
                        <th class="text-end" style="width:10%;">Actions</th>
                    </tr>
                </thead>
                <tbody id="cfs-tbody">
                    <tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

<!-- Add / Edit modal (inside .nha-root so the overlay CSS applies) -->
<div id="cfs-overlay" class="nha-overlay no-print">
    <div class="nha-modal" role="dialog" aria-modal="true" aria-labelledby="cfs-m-title" style="max-width:640px;">
        <div class="nha-modal-hdr">
            <h3 class="nha-modal-title" id="cfs-m-title">Add line</h3>
            <button type="button" class="nha-modal-close" id="cfs-m-close" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body">
            <input type="hidden" id="cfs-f-id">
            <div class="nha-filter-group" style="margin-bottom:12px;">
                <label class="nha-filter-label" for="cfs-f-label">Label <span style="color:#c00;">*</span></label>
                <input type="text" id="cfs-f-label" class="nha-filter-select" style="width:100%;" placeholder="e.g. Rental Income from DOTC">
            </div>
            <div style="display:flex; gap:12px; margin-bottom:12px; flex-wrap:wrap;">
                <div class="nha-filter-group" id="cfs-grp-section" style="flex:1; min-width:180px;">
                    <label class="nha-filter-label" for="cfs-f-section">Section</label>
                    <select id="cfs-f-section" class="nha-filter-select" style="width:100%;">
                        <option value="operating">Operating Activities</option>
                        <option value="investing">Investing Activities</option>
                        <option value="financing">Financing Activities</option>
                    </select>
                </div>
                <div class="nha-filter-group" id="cfs-grp-reco" style="flex:1; min-width:180px; display:none;">
                    <label class="nha-filter-label" for="cfs-f-reco-source">Computed from</label>
                    <select id="cfs-f-reco-source" class="nha-filter-select" style="width:100%;">
                        <option value="net_income">Net Income (base surplus)</option>
                        <option value="non_cash">Non-cash add-back (e.g. Depreciation)</option>
                        <option value="working_capital">Change in working capital</option>
                        <option value="accounts">Custom — mapped accounts</option>
                        <option value="none">Placeholder (0)</option>
                    </select>
                </div>
                <div class="nha-filter-group" id="cfs-grp-recoop" style="flex:1; min-width:150px; display:none;">
                    <label class="nha-filter-label" for="cfs-f-reco-op">Operation</label>
                    <select id="cfs-f-reco-op" class="nha-filter-select" style="width:100%;">
                        <option value="add">Add to Net Income</option>
                        <option value="subtract">Subtract from Net Income</option>
                    </select>
                </div>
                <div class="nha-filter-group" id="cfs-grp-group" style="flex:1; min-width:180px;">
                    <label class="nha-filter-label" for="cfs-f-group">Group</label>
                    <select id="cfs-f-group" class="nha-filter-select" style="width:100%;">
                        <option value="inflow">Cash Inflows</option>
                        <option value="outflow">Cash Outflows</option>
                    </select>
                </div>
            </div>
            <div style="display:flex; gap:12px; margin-bottom:12px; flex-wrap:wrap; align-items:flex-end;">
                <div class="nha-filter-group" id="cfs-grp-subgroup" style="flex:1; min-width:180px;">
                    <label class="nha-filter-label" for="cfs-f-subgroup">Sub-group header <small style="font-weight:400;">(optional)</small></label>
                    <input type="text" id="cfs-f-subgroup" class="nha-filter-select" style="width:100%;" placeholder="e.g. Borrowed (Revert) from Trust Funds:">
                </div>
                <div class="nha-filter-group" id="cfs-grp-indent" style="flex:1; min-width:180px; display:none;">
                    <label class="nha-filter-label">Placement</label>
                    <label style="display:flex; align-items:center; gap:8px; font-size:13px; padding:7px 0;">
                        <input type="checkbox" id="cfs-f-indent"> Indent under “Disbursements made for:”
                    </label>
                </div>
                <div class="nha-filter-group" style="width:110px;">
                    <label class="nha-filter-label" for="cfs-f-order">Order</label>
                    <input type="number" id="cfs-f-order" class="nha-filter-select" style="width:100%;" placeholder="auto">
                </div>
            </div>
            <div class="nha-filter-group" id="cfs-grp-mode" style="margin-bottom:12px;">
                <label class="nha-filter-label" for="cfs-f-mode">Figures</label>
                <select id="cfs-f-mode" class="nha-filter-select" style="width:100%;">
                    <option value="net">Net movement from the General Ledger</option>
                    <option value="credit" data-std>Gross receipts only (credits)</option>
                    <option value="debit" data-std>Gross payments only (debits)</option>
                    <option value="none">Placeholder — always prints 0</option>
                </select>
            </div>

            <div id="cfs-mapping">
                <div class="nha-filter-group" style="margin-bottom:12px;">
                    <label class="nha-filter-label" for="cfs-f-normal">Account side</label>
                    <select id="cfs-f-normal" class="nha-filter-select" style="width:100%;">
                        <option value="credit">Credit-normal (income / inflow)</option>
                        <option value="debit">Debit-normal (expense / asset / outflow)</option>
                    </select>
                </div>

                <div class="nha-filter-group" style="margin-bottom:8px;">
                    <label class="nha-filter-label">Accounts</label>
                    <div id="cfs-chips" style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:6px;"></div>
                    <div style="position:relative;">
                        <input type="text" id="cfs-acct-search" class="nha-filter-select" style="width:100%;" placeholder="Search a chart-of-accounts code or title to add…" autocomplete="off">
                        <div id="cfs-acct-results" class="nha-pop" style="display:none; position:absolute; left:0; right:0; top:100%; max-height:240px; overflow:auto; z-index:50;"></div>
                    </div>
                </div>

                <details style="margin-bottom:4px;">
                    <summary style="cursor:pointer; font-size:12px; color:#555;">Advanced: account-code prefixes</summary>
                    <div class="nha-filter-group" style="margin-top:8px;">
                        <input type="text" id="cfs-f-prefixes" class="nha-filter-select" style="width:100%;" placeholder="Comma-separated, e.g. 5-01, 5-02">
                        <small style="color:#888;">Matches every posting account whose code starts with a prefix (used for broad groups like Personnel Services).</small>
                    </div>
                </details>
            </div>

            <div id="cfs-m-err" class="nha-xp-err" role="alert" hidden style="margin-top:8px;"></div>
        </div>
        <div class="nha-modal-hdr" style="justify-content:flex-end; gap:8px; border-top:1px solid #e5e7eb; border-bottom:none;">
            <button type="button" class="nha-btn nha-btn-outline" id="cfs-m-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="cfs-m-save">Save</button>
        </div>
    </div>
</div>

</div><!-- /#cfs-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   CASH FLOW LINE SETUP   prefix: cfs_
═══════════════════════════════════════════════════════════════ */
const CFS_BASE  = <?= json_encode($_cfs_api) ?>;
const CFS_API   = CFS_BASE + '/cash_flow/detailed/lines';
const CFS_COA   = CFS_BASE + '/chart_of_accounts/all';

const $cfs = id => document.getElementById(id);
let cfs_rows = [];
let cfs_codes = [];          // the codes picked in the modal (chips)
let cfs_acctTimer = null;
// The setup mirrors the Cash Flow report's View + Method; the editable layout is resolved from them.
let cfs_view   = 'consolidated'; // consolidated | detailed | condensed (matches the report's View)
let cfs_method = 'indirect';     // indirect | direct (matches the report's Method)
let cfs_layout = 'indirect';     // resolved: detailed → 'detailed'; else Direct → 'standard', Indirect → 'indirect'
let cfs_editLayout = 'indirect'; // the layout the OPEN modal is editing (a row's own layout; may differ from cfs_layout in the Indirect view, which also shows the shared Direct investing/financing lines)

const CFS_LAYOUT_NOTE = {
    standard: 'The flat statement shared by the Consolidated and Condensed reports (Direct method).',
    detailed: 'The Detailed report: Cash Inflows / Cash Outflows groups with the full named-line breakdown.',
    indirect: 'The Indirect reconciliation (Net Income → adjustments → operating cash flow) used by the Consolidated & Condensed reports when Method = Indirect.',
};

/* Resolve which editable layout the chosen View + Method maps to (and dim Method for the Direct-only Detailed view). */
function cfs_resolveLayout() {
    const detailed = cfs_view === 'detailed';
    cfs_layout = detailed ? 'detailed' : (cfs_method === 'indirect' ? 'indirect' : 'standard');
    const m = $cfs('cfs-method');
    m.disabled = detailed;
    m.closest('.nha-filter-group').style.opacity = detailed ? 0.5 : 1;
}

const CFS_SECTION = { operating: 'Operating', investing: 'Investing', financing: 'Financing' };
const CFS_GROUP   = { inflow: 'Cash Inflows', outflow: 'Cash Outflows' };

function cfs_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}
function cfs_esc(s) { const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML.replace(/"/g, '&quot;'); }
function cfs_err(msg) { $cfs('cfs-error').style.display = 'flex'; $cfs('cfs-error-msg').textContent = msg; }
function cfs_hideErr() { $cfs('cfs-error').style.display = 'none'; }

async function cfs_boot() {
    $cfs('cfs-view').addEventListener('change', e => { cfs_view = e.target.value; cfs_resolveLayout(); cfs_load(); });
    $cfs('cfs-method').addEventListener('change', e => { cfs_method = e.target.value; cfs_resolveLayout(); cfs_load(); });
    cfs_resolveLayout();
    $cfs('cfs-add').addEventListener('click', () => cfs_openModal(null));
    $cfs('cfs-m-close').addEventListener('click', cfs_closeModal);
    $cfs('cfs-m-cancel').addEventListener('click', cfs_closeModal);
    $cfs('cfs-overlay').addEventListener('click', e => { if (e.target === $cfs('cfs-overlay')) cfs_closeModal(); });
    $cfs('cfs-m-save').addEventListener('click', cfs_save);
    $cfs('cfs-f-mode').addEventListener('change', cfs_syncMapping);
    $cfs('cfs-f-reco-source').addEventListener('change', cfs_syncMapping);
    $cfs('cfs-f-group').addEventListener('change', () => { $cfs('cfs-f-normal').value = $cfs('cfs-f-group').value === 'outflow' ? 'debit' : 'credit'; });
    $cfs('cfs-acct-search').addEventListener('input', cfs_acctSearch);
    document.addEventListener('click', e => { if (!e.target.closest('#cfs-acct-search') && !e.target.closest('#cfs-acct-results')) $cfs('cfs-acct-results').style.display = 'none'; });
    cfs_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', cfs_boot); else cfs_boot();

let cfs_loadSeq = 0;   // guards against overlapping loads (a quick Layout switch) rendering out of order
async function cfs_load() {
    const mySeq = ++cfs_loadSeq;
    cfs_hideErr();
    $cfs('cfs-layout-note').textContent = CFS_LAYOUT_NOTE[cfs_layout] || '';
    try {
        if (cfs_layout === 'indirect') {
            // The Indirect view also manages the shared Direct investing/financing lines (they feed the
            // Indirect report's Net Cash from Investing/Financing totals), so load both.
            const [ri, rs] = await Promise.all([
                cfs_authFetch(CFS_API + '?layout=indirect').then(r => r.json()),
                cfs_authFetch(CFS_API + '?layout=standard').then(r => r.json()),
            ]);
            if (mySeq !== cfs_loadSeq) return;
            if (!ri.success) throw new Error(ri.message || 'Failed to load.');
            cfs_rows = [...(ri.data || []), ...((rs.data || []).filter(r => r.section === 'investing' || r.section === 'financing'))];
        } else {
            const res = await cfs_authFetch(CFS_API + '?layout=' + cfs_layout);
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to load.');
            if (mySeq !== cfs_loadSeq) return;
            cfs_rows = json.data || [];
        }
        cfs_render();
    } catch (e) {
        if (mySeq !== cfs_loadSeq) return;
        cfs_err('Could not load lines: ' + e.message);
        $cfs('cfs-tbody').innerHTML = '';
    }
}

/* ── Grid — rendered in the same layout as the Cash Flow report ─────────────────────────────────
   Editable rows carry Edit / Delete; the structural rows the statement computes (sub-headers,
   subtotals / Net Cash lines, the Beginning → Ending roll-forward) are shown read-only for context. */
const CFS_SECT = ['operating', 'investing', 'financing'];
const CFS_SECT_BAND = {
    operating: 'CASH FLOWS FROM OPERATING ACTIVITIES',
    investing: 'CASH FLOWS FROM INVESTING ACTIVITIES',
    financing: 'CASH FLOWS FROM FINANCING ACTIVITIES',
};

function cfs_render() {
    const tbody = $cfs('cfs-tbody');
    if (!cfs_rows.length) {
        tbody.innerHTML = '<tr><td colspan="5"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No lines yet.</span></div></td></tr>';
        return;
    }

    const typeLabel = r => r.mode === 'none' ? '<span style="color:#999;">Placeholder (0)</span>'
        : (r.mode === 'credit' ? 'Gross receipts' : (r.mode === 'debit' ? 'Gross payments' : (r.normal === 'debit' ? 'Net (debit-normal)' : 'Net (credit-normal)')));
    const acctLabel = r => (r.account_codes && r.account_codes.length) ? r.account_codes.join(', ')
        : (r.prefixes && r.prefixes.length ? r.prefixes.map(p => p + '*').join(', ') : '<span style="color:#bbb;">—</span>');

    // Row builders.
    const band     = l => `<tr class="fims-report-table-major-row"><td colspan="5">${cfs_esc(l)}</td></tr>`;
    const group    = l => `<tr class="fims-report-table-group-row"><td colspan="5">${cfs_esc(l)}</td></tr>`;
    const subgroup = l => `<tr class="fims-report-table-subgroup-row"><td colspan="5" style="padding-left:28px;">${cfs_esc(l)}</td></tr>`;
    const subhead  = (l, pad = 28) => `<tr class="fims-report-table-row" style="font-style:italic; color:#667;"><td colspan="5" style="padding-left:${pad}px;">${cfs_esc(l)}</td></tr>`;
    const computed = (l, cls) => `<tr class="${cls}"><td>${cfs_esc(l)}</td><td></td><td><span style="color:#bbb; font-style:italic; font-size:11px;">computed</span></td><td></td><td></td></tr>`;
    const rollForward = () => [
        computed('Net Increase/(Decrease) in Cash and Cash Equivalents', 'fims-report-table-grand-row fims-report-table-normalcase'),
        computed('Add: Cash and Cash Equivalents - Beginning', 'fims-report-table-row'),
        computed('Cash and Cash Equivalents, Ending', 'fims-report-table-grand-row fims-report-table-normalcase'),
    ];
    const editDirect = (r, pad) => `<tr class="fims-report-table-row">
        <td style="padding-left:${pad}px;">${cfs_esc(r.label)}</td>
        <td>${r.layout === 'detailed' ? (CFS_GROUP[r.group_kind] || r.group_kind || '') : '<span style="color:#bbb;">—</span>'}</td>
        <td>${typeLabel(r)}</td>
        <td class="nha-mono" style="font-size:12px;">${acctLabel(r)}</td>
        <td class="text-end" style="white-space:nowrap;">
            <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" data-edit="${r.id}" title="Edit">Edit</button>
            <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" data-del="${r.id}" title="Delete" style="color:#c0392b;">Delete</button>
        </td></tr>`;
    // Inline "+ Add …" button that opens the modal for a given layout + section (+ group, for Detailed).
    const addRow = (label, layout, section, group) => `<tr><td colspan="5" style="padding:3px 0 3px 28px;">
        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" data-add-layout="${layout}" data-add-section="${section}"${group ? ` data-add-group="${group}"` : ''} style="color:#1d4ed8;">+ ${cfs_esc(label)}</button></td></tr>`;

    const html = [];

    if (cfs_layout === 'indirect') {
        const SRC = { net_income: 'Net income (base)', non_cash: 'Non-cash add-back', working_capital: 'Working capital', accounts: 'Custom accounts', none: 'Placeholder (0)' };
        const editIndirect = r => {
            const base = r.reco_source === 'net_income';
            const op = base ? '<span style="color:#bbb;">base</span>' : (r.reco_op === 'subtract' ? '&minus; Subtract' : '+ Add');
            const accts = r.reco_source === 'accounts'
                ? ((r.account_codes && r.account_codes.length) ? r.account_codes.join(', ') : (r.prefixes && r.prefixes.length ? r.prefixes.map(p => p + '*').join(', ') : '<span style="color:#bbb;">—</span>'))
                : '<span style="color:#bbb;">auto</span>';
            return `<tr class="fims-report-table-row">
                <td style="padding-left:${base ? 16 : 44}px;">${cfs_esc(r.label)}</td>
                <td>${op}</td>
                <td>${SRC[r.reco_source] || r.reco_source}</td>
                <td class="nha-mono" style="font-size:12px;">${accts}</td>
                <td class="text-end" style="white-space:nowrap;">
                    <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" data-edit="${r.id}">Edit</button>
                    ${base ? '' : `<button type="button" class="nha-btn nha-btn-outline nha-btn-sm" data-del="${r.id}" style="color:#c0392b;">Delete</button>`}
                </td></tr>`;
        };
        // Operating = the Indirect reconciliation rows; Investing/Financing = the shared Direct (standard) lines.
        const indRows = cfs_rows.filter(r => r.layout === 'indirect');
        const invRows = cfs_rows.filter(r => r.layout === 'standard' && r.section === 'investing');
        const finRows = cfs_rows.filter(r => r.layout === 'standard' && r.section === 'financing');

        html.push(band('RECONCILIATION: NET INCOME TO OPERATING CASH FLOW'));
        const base = indRows.find(r => r.reco_source === 'net_income');
        if (base) html.push(editIndirect(base));
        html.push(subhead('Adjustments for non-cash items:'));
        indRows.filter(r => r.reco_source !== 'net_income').forEach(r => html.push(editIndirect(r)));
        html.push(addRow('Add adjustment', 'indirect', 'operating'));
        html.push(computed('Net Cash from Operating Activities', 'fims-report-table-subtotal-row'));

        html.push(band('CASH FLOWS FROM INVESTING ACTIVITIES'));
        invRows.forEach(r => html.push(editDirect(r, 28)));
        html.push(addRow('Add investing line', 'standard', 'investing'));
        html.push(computed('Net Cash from Investing Activities', 'fims-report-table-subtotal-row'));

        html.push(band('CASH FLOWS FROM FINANCING ACTIVITIES'));
        finRows.forEach(r => html.push(editDirect(r, 28)));
        html.push(addRow('Add financing line', 'standard', 'financing'));
        html.push(computed('Net Cash from Financing Activities', 'fims-report-table-subtotal-row'));

        html.push(...rollForward());
    } else if (cfs_layout === 'standard') {
        const NET = { operating: 'Net cash provided by (used in) operating activities', investing: 'Net Cash Provided by (Used in) Investing Activities', financing: 'Net Cash Provided by (Used in) Financing Activities' };
        CFS_SECT.forEach(sec => {
            html.push(band(CFS_SECT_BAND[sec]));
            let disb = false;
            cfs_rows.filter(r => r.section === sec).forEach(r => {
                if (r.indent && !disb) { disb = true; html.push(subhead('Disbursements made for:')); }
                html.push(editDirect(r, r.indent ? 44 : 28));
            });
            html.push(addRow('Add line', 'standard', sec));
            html.push(computed(NET[sec], 'fims-report-table-subtotal-row'));
        });
        html.push(...rollForward());
    } else { // detailed
        const NET = { operating: 'Net Cash Provided by (Used in) Operating Activities', investing: 'Net Cash Provided by (Used in) Investing Activities', financing: 'Net Cash Provided by (Used in) Financing Activities' };
        CFS_SECT.forEach(sec => {
            const secRows = cfs_rows.filter(r => r.section === sec);
            html.push(band(CFS_SECT_BAND[sec]));
            ['inflow', 'outflow'].forEach(gk => {
                const gRows = secRows.filter(r => r.group_kind === gk);
                if (!gRows.length && sec !== 'operating') return;   // Operating always shows both groups; others only if used
                html.push(group(gk === 'inflow' ? 'Cash Inflows:' : 'Cash Outflows:'));
                let curSub = null;
                gRows.forEach(r => {
                    if ((r.subgroup || '') !== (curSub || '')) { curSub = r.subgroup || ''; if (curSub) html.push(subgroup(curSub)); }
                    html.push(editDirect(r, r.subgroup ? 44 : 28));
                });
                html.push(addRow('Add line', 'detailed', sec, gk));
                html.push(computed(gk === 'inflow' ? 'Total Cash Inflows' : 'Total Cash Outflows', 'fims-report-table-subtotal-row'));
            });
            html.push(computed(NET[sec], 'fims-report-table-subtotal-row'));
        });
        html.push(...rollForward());
    }

    tbody.innerHTML = html.join('');
    tbody.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => cfs_openModal(Number(b.dataset.edit))));
    tbody.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', () => cfs_delete(Number(b.dataset.del))));
    tbody.querySelectorAll('[data-add-layout]').forEach(b => b.addEventListener('click', () => cfs_openModal(null, b.dataset.addLayout, b.dataset.addSection, b.dataset.addGroup)));
}

/* ── Modal ────────────────────────────────────────────────────── */
function cfs_openModal(id, addLayout, addSection, addGroup) {
    const r = id ? cfs_rows.find(x => x.id === id) : null;
    // The modal edits a row in its OWN layout (so Indirect's shared Direct investing/financing lines edit as Standard).
    cfs_editLayout = r ? r.layout : (addLayout || cfs_layout);
    const standard = cfs_editLayout === 'standard';
    const detailed = cfs_editLayout === 'detailed';
    const indirect = cfs_editLayout === 'indirect';
    // Field visibility per layout.
    $cfs('cfs-grp-section').style.display = indirect ? 'none' : '';
    $cfs('cfs-grp-group').style.display = detailed ? '' : 'none';
    $cfs('cfs-grp-subgroup').style.display = detailed ? '' : 'none';
    $cfs('cfs-grp-indent').style.display = standard ? '' : 'none';
    $cfs('cfs-grp-reco').style.display = indirect ? '' : 'none';
    $cfs('cfs-grp-recoop').style.display = indirect ? '' : 'none';
    $cfs('cfs-grp-mode').style.display = indirect ? 'none' : '';
    $cfs('cfs-f-mode').querySelectorAll('option[data-std]').forEach(o => { o.hidden = !standard; });

    $cfs('cfs-m-title').textContent = (r ? 'Edit' : 'Add') + ' line — ' + (indirect ? 'Indirect' : (standard ? 'Standard' : 'Detailed'));
    $cfs('cfs-f-id').value = r ? r.id : '';
    $cfs('cfs-f-label').value = r ? r.label : '';
    $cfs('cfs-f-section').value = r ? r.section : (addSection || 'operating');
    $cfs('cfs-f-group').value = r ? (r.group_kind || 'inflow') : (addGroup || 'inflow');
    $cfs('cfs-f-subgroup').value = r ? (r.subgroup || '') : '';
    $cfs('cfs-f-indent').checked = r ? !!r.indent : false;
    $cfs('cfs-f-reco-source').value = r ? (r.reco_source || 'accounts') : 'accounts';
    $cfs('cfs-f-reco-op').value = r ? (r.reco_op || 'add') : 'add';
    $cfs('cfs-f-order').value = r ? r.sort_order : '';
    $cfs('cfs-f-mode').value = r ? r.mode : 'net';
    $cfs('cfs-f-normal').value = r ? (r.normal || 'credit') : 'credit';
    $cfs('cfs-f-prefixes').value = r && r.prefixes ? r.prefixes.join(', ') : '';
    cfs_codes = r && r.account_codes ? [...r.account_codes] : [];
    cfs_renderChips();
    cfs_syncMapping();
    $cfs('cfs-m-err').hidden = true;
    $cfs('cfs-acct-search').value = '';
    $cfs('cfs-acct-results').style.display = 'none';
    $cfs('cfs-overlay').classList.add('open');
    setTimeout(() => $cfs('cfs-f-label').focus(), 50);
}
function cfs_closeModal() { $cfs('cfs-overlay').classList.remove('open'); }
function cfs_syncMapping() {
    if (cfs_editLayout === 'indirect') {
        // Indirect: accounts only matter for a 'Custom — mapped accounts' adjustment.
        const custom = $cfs('cfs-f-reco-source').value === 'accounts';
        $cfs('cfs-mapping').style.display = custom ? '' : 'none';
        $cfs('cfs-f-normal').closest('.nha-filter-group').style.display = custom ? '' : 'none';
        return;
    }
    const mode = $cfs('cfs-f-mode').value;
    $cfs('cfs-mapping').style.display = mode === 'none' ? 'none' : '';
    // Account side only applies to a net movement; gross receipts/payments imply the side.
    $cfs('cfs-f-normal').closest('.nha-filter-group').style.display = mode === 'net' ? '' : 'none';
}

function cfs_renderChips() {
    $cfs('cfs-chips').innerHTML = cfs_codes.length ? cfs_codes.map(c =>
        `<span class="nha-bdg nha-bdg-gray" style="display:inline-flex; align-items:center; gap:6px;">${cfs_esc(c)}
            <span data-rm="${cfs_esc(c)}" style="cursor:pointer; font-weight:700;">&times;</span></span>`).join('')
        : '<span style="color:#bbb; font-size:12px;">No accounts — this line prints 0 unless you add one (or a prefix).</span>';
    $cfs('cfs-chips').querySelectorAll('[data-rm]').forEach(x => x.addEventListener('click', () => {
        cfs_codes = cfs_codes.filter(c => c !== x.dataset.rm); cfs_renderChips();
    }));
}

async function cfs_acctSearch() {
    const term = $cfs('cfs-acct-search').value.trim();
    clearTimeout(cfs_acctTimer);
    if (term.length < 2) { $cfs('cfs-acct-results').style.display = 'none'; return; }
    cfs_acctTimer = setTimeout(async () => {
        try {
            const res = await cfs_authFetch(`${CFS_COA}?postable_only=1&search=${encodeURIComponent(term)}`);
            const json = await res.json();
            const rows = (json.data || []).slice(0, 20);
            const box = $cfs('cfs-acct-results');
            box.innerHTML = rows.length ? rows.map(a =>
                `<button type="button" class="nha-pop-item" data-code="${cfs_esc(a.account_code)}">
                    <strong>${cfs_esc(a.account_code)}</strong><small>${cfs_esc(a.account_title)}</small></button>`).join('')
                : '<div style="padding:8px 12px; color:#999; font-size:12px;">No matches.</div>';
            box.style.display = '';
            box.querySelectorAll('[data-code]').forEach(b => b.addEventListener('click', () => {
                if (!cfs_codes.includes(b.dataset.code)) cfs_codes.push(b.dataset.code);
                cfs_renderChips();
                $cfs('cfs-acct-search').value = '';
                box.style.display = 'none';
            }));
        } catch (e) { /* ignore */ }
    }, 250);
}

async function cfs_save() {
    const mode = $cfs('cfs-f-mode').value;
    const payload = {
        layout: cfs_editLayout,
        label: $cfs('cfs-f-label').value.trim(),
        section: $cfs('cfs-f-section').value,
        group_kind: $cfs('cfs-f-group').value,
        subgroup: $cfs('cfs-f-subgroup').value.trim(),
        indent: $cfs('cfs-f-indent').checked,
        reco_source: $cfs('cfs-f-reco-source').value,
        reco_op: $cfs('cfs-f-reco-op').value,
        sort_order: $cfs('cfs-f-order').value,
        mode: mode,
        normal: $cfs('cfs-f-normal').value,
        account_codes: cfs_codes,
        prefixes: $cfs('cfs-f-prefixes').value,
    };
    if (!payload.label) { $cfs('cfs-m-err').hidden = false; $cfs('cfs-m-err').textContent = 'Label is required.'; return; }
    const id = $cfs('cfs-f-id').value;
    $cfs('cfs-m-save').disabled = true;
    try {
        const res = await cfs_authFetch(id ? `${CFS_API}/${id}` : CFS_API, {
            method: id ? 'PUT' : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Save failed.');
        cfs_closeModal();
        await cfs_load();
    } catch (e) {
        $cfs('cfs-m-err').hidden = false; $cfs('cfs-m-err').textContent = e.message;
    } finally {
        $cfs('cfs-m-save').disabled = false;
    }
}

async function cfs_delete(id) {
    const r = cfs_rows.find(x => x.id === id);
    if (!confirm(`Delete "${r ? r.label : 'this line'}"? This removes it from the report.`)) return;
    try {
        const res = await cfs_authFetch(`${CFS_API}/${id}`, { method: 'DELETE' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Delete failed.');
        await cfs_load();
    } catch (e) {
        cfs_err('Could not delete: ' + e.message);
    }
}
</script>
