<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * project-ledger-page.php — Project Subsidiary Ledger (page ProjectLedgerPage; API app/routes/project_ledger.php → ProjectLedgerService).
 * Read-only, system-generated: the POSTED General Ledger lines of each project, by account, rolled up Program › Sub-Program › Region ›
 * Project. Lines come from the project's DV entries (split by the project's share of the DV) and the infrastructure JEVs that carry
 * the project (general_ledger.project_code). Beginning balance = the project's postings of the earlier years.
 * Print ▾ Per Project / Per Program → the SUBSIDIARY LEDGER sheets in a preview window (Print / Excel), like the General Ledger page.
 */
$_pl_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_pl_api = preg_match('~/api$~', $_pl_api) ? $_pl_api : $_pl_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />
<!-- ExcelJS — the Excel export (same CDN build as the General Ledger / Trial Balance pages) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<style>
/* page-only: the table's minimum width (everything else comes from nha-fims.css — nha-tbl-bar, nha-tree, nha-sc-plain, nha-tools-menu …) */
#pl-root .pl-tbl { min-width: 1100px; }
</style>

<div id="pl-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4h12l4 4v12H4zM8 10h8M8 14h8M8 18h5"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Project Subsidiary Ledger</h1>
            <p class="app-page-subtitle">System-generated ledger of each project's posted entries, by account, per program, sub-program, region and project</p>
        </div>
        <div class="app-page-header-actions">
            <div class="nha-tools-menu" id="pl-print-menu">
                <button id="pl-print" type="button" class="nha-btn-hdr" title="Print the Subsidiary Ledger sheets of the projects shown" aria-haspopup="true">
                    <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print ▾
                </button>
                <div class="nha-tools-dropdown" role="menu">
                    <a class="nha-menu-item" data-mode="project" role="menuitem" title="One sheet per project">Per Project</a>
                    <a class="nha-menu-item" data-mode="program" role="menuitem" title="A program's projects on one sheet">Per Program</a>
                </div>
            </div>
            <button id="pl-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-summary">
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Projects</div><div class="nha-sc-val" id="pl-k-count">—</div>
        </div></div><p class="nha-kpi-sub" id="pl-k-count-sub">With posted entries</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Total Debit</div><div class="nha-sc-val" id="pl-k-dr">—</div>
        </div></div><p class="nha-kpi-sub" id="pl-k-dr-sub">Postings of the year</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Total Credit</div><div class="nha-sc-val" id="pl-k-cr">—</div>
        </div></div><p class="nha-kpi-sub">Postings of the year</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Ending Balance (net)</div><div class="nha-sc-val" id="pl-k-end">—</div>
        </div></div><p class="nha-kpi-sub" id="pl-k-end-sub">Beginning + debit − credit</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pl-f-fy">Fiscal Year</label>
                <select id="pl-f-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pl-f-book">Book</label>
                <select id="pl-f-book" class="nha-filter-select"><option value="">All Books</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pl-f-program">Program</label>
                <select id="pl-f-program" class="nha-filter-select"><option value="">All Programs</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pl-f-region">Region</label>
                <select id="pl-f-region" class="nha-filter-select"><option value="">All Regions</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pl-f-accounts">Accounts</label>
                <select id="pl-f-accounts" class="nha-filter-select">
                    <option value="all">All accounts</option>
                    <option value="cost">Cost accounts only</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="pl-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="pl-f-q" type="search" class="nha-filter-input" placeholder="Project code or name…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="pl-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-bar">
            <span class="nha-tbl-bar-hint">Click an account to see its postings. An account's balance is on its normal side; an amount in ( ) is on the opposite side.</span>
            <div class="nha-tbl-bar-tools">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pl-expand">Expand all</button>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pl-collapse">Collapse all</button>
            </div>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl nha-tree pl-tbl">
                <thead><tr>
                    <th>Code</th>
                    <th>Program / Sub-Program / Region / Project / Account</th>
                    <th class="text-right">Beginning Balance</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th class="text-right">Ending Balance</th>
                </tr></thead>
                <tbody id="pl-body"><tr><td colspan="6"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <p class="nha-tbl-note">
            <b>Entries</b>: posted General Ledger lines of the project's DVs (their setup and payment JEVs; a DV over several projects is split by each project's share of its RFA amount — marked "split"; Admin Fee DVs excluded) and of the infrastructure JEVs that carry the project.
            Standalone JEVs with no project are not included.
            <b>Beginning Balance</b>: the project's postings of the earlier fiscal years (the account opening balances are not per project).
        </p>
    </div>
</div>

<script>
const PL_API = '<?php echo $_pl_api; ?>';
const $pl = id => document.getElementById(id);
const pl = { tree: [], totals: null, fy: null, open: new Set(), allOpen: true, seq: 0, timer: null, details: new Map(), detailsDone: new Map(), pending: new Set(), print: null };

const pl_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const pl_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const PL_VIEW_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const PL_DASH = '<span class="nha-text-muted">—</span>';
const pl_amt = n => Math.abs(Number(n || 0)) < 0.005 ? PL_DASH : pl_money(n);
// A balance from its net (debit − credit). On an account it is shown on the account's normal side (debit-normal: assets / expenses;
// credit-normal: liabilities / equity / income), so a payable reads as a plain positive amount; the opposite side shows in ( ).
// Group and total rows (debitNormal undefined) show the plain net. No Dr / Cr tags.
const pl_side = (n, debitNormal) => { const v = Number(n || 0); return debitNormal === false ? -v : v; };
const pl_paren = v => v < 0 ? `(${pl_money(-v)})` : pl_money(v);
const pl_bal = (n, debitNormal) => { const v = pl_side(n, debitNormal); return Math.abs(v) < 0.005 ? PL_DASH : pl_paren(v); };
const pl_kpiBal = n => { const v = Number(n || 0); return '₱ ' + (Math.abs(v) < 0.005 ? pl_money(0) : pl_paren(v)); };

function pl_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
// `path` has no leading slash, e.g. pl_req('project-ledger/filters'). The sub-folder shim (_shared/subfolder-prefix.php) adds the
// sub-folder to any quoted string that starts with a slash, so a leading slash here would request /fims-nha/api/fims-nha/project-ledger/….
async function pl_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(PL_API + '/' + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const pl_filters = () => ({ fiscal_year: $pl('pl-f-fy').value, book_id: $pl('pl-f-book').value, program_code: $pl('pl-f-program').value,
                            region_id: $pl('pl-f-region').value, accounts: $pl('pl-f-accounts').value, q: $pl('pl-f-q').value.trim() });
// what a project's detail depends on (the cache key)
const pl_detailKey = code => { const f = pl_filters(); return [code, pl.fy, f.book_id, f.accounts].join('|'); };

// ── filters ──
async function pl_loadFilters() {
    try {
        const d = (await pl_req('project-ledger/filters')).data;
        const fy = $pl('pl-f-fy');
        fy.innerHTML = d.fiscal_years.length ? d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join('') : `<option value="">${new Date().getFullYear()}</option>`;
        $pl('pl-f-book').insertAdjacentHTML('beforeend', d.books.map(b => `<option value="${b.id}">${pl_esc(b.name)}</option>`).join(''));
        $pl('pl-f-program').insertAdjacentHTML('beforeend', d.programs.map(p => `<option value="${pl_esc(p.code)}">${pl_esc(p.code)} — ${pl_esc(p.name)}</option>`).join(''));
        $pl('pl-f-region').insertAdjacentHTML('beforeend', d.regions.map(r => `<option value="${pl_esc(r.id)}">${pl_esc(r.name)}</option>`).join(''));
    } catch (e) { pl_toast(e.message, 'error'); }
}

// ── summary + tree ──
async function pl_load() {
    const seq = ++pl.seq;
    $pl('pl-body').innerHTML = '<tr><td colspan="6"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    try {
        const r = await pl_req('project-ledger/summary', pl_filters());
        if (seq !== pl.seq) return;
        pl.tree = r.data || [];
        pl.totals = r.totals;
        pl.fy = r.fiscal_year;
        pl.details.clear();
        pl_kpis(r.totals, r.project_count);
        pl_render();
    } catch (e) {
        if (seq !== pl.seq) return;
        pl.tree = [];
        pl_kpis(null, 0);
        $pl('pl-body').innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><div class="nha-empty-title">No data available.</div><div class="nha-empty-text">The ledger could not be loaded: ${pl_esc(e.message)}. Press Refresh to try again.</div></div></td></tr>`;
    }
}
function pl_kpis(t, count) {
    $pl('pl-k-count').textContent = t ? String(count) : '0';
    $pl('pl-k-count-sub').textContent = `With posted entries${pl.fy ? ' · FY ' + pl.fy : ''}`;
    $pl('pl-k-dr').textContent = '₱ ' + pl_money(t ? t.debit : 0);
    $pl('pl-k-cr').textContent = '₱ ' + pl_money(t ? t.credit : 0);
    $pl('pl-k-end').textContent = pl_kpiBal(t ? t.ending_net : 0);
    $pl('pl-k-end-sub').textContent = `Beginning ${pl_kpiBal(t ? t.beginning_net : 0)} + debit − credit`;
}
function pl_paths(nodes, base = '', out = []) {
    nodes.forEach(n => { const p = `${base}/${n.type}:${n.key}`; if (n.type !== 'project') { out.push(p); pl_paths(n.children || [], p, out); } });
    return out;
}
function pl_projects(nodes = pl.tree, out = []) {
    nodes.forEach(n => n.type === 'project' ? out.push(n) : pl_projects(n.children || [], out));
    return out;
}
function pl_render() {
    if (!pl.tree.length) {
        const f = pl_filters(), filtered = f.book_id || f.program_code || f.region_id || f.q || f.accounts === 'cost';
        $pl('pl-body').innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><div class="nha-empty-title">${filtered ? 'No data available for the selected filters.' : 'No data available.'}</div>
            <div class="nha-empty-text">No posted entry of FY ${pl_esc(pl.fy || $pl('pl-f-fy').value || '')} belongs to a project yet.</div></div></td></tr>`;
        return;
    }
    if (pl.allOpen) { pl.open = new Set(pl_paths(pl.tree)); pl.allOpen = false; }
    const rows = [`<tr class="nha-tree-total"><td></td><td>TOTAL</td>${pl_cells(pl.totals)}</tr>`];
    const caret = open => `<svg class="nha-tree-caret${open ? ' open' : ''}" viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M9 6l6 6-6 6"/></svg>`;
    const walk = (nodes, d, base) => nodes.forEach(n => {
        const p = `${base}/${n.type}:${n.key}`, open = pl.open.has(p);
        const sub = n.type === 'project'
            ? `<span class="nha-tree-sub">${pl_esc(n.office_name || n.region_name || '')} · ${(n.accounts || []).length} account${(n.accounts || []).length === 1 ? '' : 's'}</span>`
            : `<span class="nha-tree-sub">${n.project_count} project${n.project_count === 1 ? '' : 's'}</span>`;
        rows.push(`<tr class="nha-tree-row nha-tree-group${d ? '' : ' nha-tree-d0'}" data-path="${pl_esc(p)}" tabindex="0">
            <td class="nha-tree-code">${pl_esc(n.code || '')}</td><td class="nha-tree-name" style="--d:${d}">${caret(open)}${pl_esc(n.label)}${sub}</td>${pl_cells(n)}</tr>`);
        if (!open) return;
        if (n.type !== 'project') return walk(n.children || [], d + 1, p);
        (n.accounts || []).forEach(a => {
            const ap = `${p}/account:${a.code}`, aopen = pl.open.has(ap);
            rows.push(`<tr class="nha-tree-row" data-path="${pl_esc(ap)}" data-project="${pl_esc(n.code)}" data-account="${pl_esc(a.code)}" tabindex="0">
                <td class="nha-tree-code">${pl_esc(a.code)}</td><td class="nha-tree-name" style="--d:${d + 1}">${caret(aopen)}${pl_esc(a.label)}
                <span class="nha-tree-sub">${pl_esc(a.account_type || '')} · ${a.line_count} posting${a.line_count === 1 ? '' : 's'}</span></td>${pl_cells(a)}</tr>`);
            if (aopen) rows.push(`<tr class="nha-tree-detail"><td colspan="6" style="--d:${d + 1}">${pl_linesHtml(n.code, a.code)}</td></tr>`);
        });
    });
    walk(pl.tree, 0, '');
    $pl('pl-body').innerHTML = rows.join('');
}
const PL_AMT = 'class="amt-cell u-nowrap"';
const pl_cells = n => `<td ${PL_AMT}>${pl_bal(n.beginning_net, n.debit_normal)}</td><td ${PL_AMT}>${pl_amt(n.debit)}</td><td ${PL_AMT}>${pl_amt(n.credit)}</td><td ${PL_AMT}>${pl_bal(n.ending_net, n.debit_normal)}</td>`;

// ── one project's lines (loaded on demand, cached per year / book / accounts) ──
async function pl_detail(code) {
    const key = pl_detailKey(code);
    if (!pl.details.has(key)) {
        const f = pl_filters();
        pl.details.set(key, pl_req('project-ledger/project/' + encodeURIComponent(code), { fiscal_year: pl.fy, book_id: f.book_id, accounts: f.accounts })
            .then(r => r.data).catch(e => { pl.details.delete(key); throw e; }));
    }
    return pl.details.get(key);
}
function pl_linesHtml(code, account) {
    const key = pl_detailKey(code), cached = pl.detailsDone.get(key);
    if (!cached) {
        if (!pl.pending.has(key)) {
            pl.pending.add(key);
            pl_detail(code).then(d => { pl.detailsDone.set(key, d); pl_render(); })
                .catch(e => { pl_toast('Could not load the postings: ' + e.message, 'error'); })
                .finally(() => pl.pending.delete(key));
        }
        return '<div class="nha-loader"><span class="nha-spinner-sm"></span> Loading postings…</div>';
    }
    const a = cached.accounts.find(x => x.code === account);
    if (!a) return '<div class="nha-empty-text">No postings.</div>';
    const rows = [`<tr class="u-font-semibold"><td></td><td colspan="3">Beginning Balance</td><td></td><td></td><td ${PL_AMT}>${pl_bal(a.beginning_net, a.debit_normal)}</td></tr>`];
    a.lines.forEach(l => rows.push(`<tr><td class="nha-td-date">${pl_esc(l.posting_date)}</td>
        <td class="u-nowrap">${pl_esc(l.jev_no || '#' + l.jev_id)}${l.jev_type ? `<div class="nha-td-xs">${pl_esc(l.jev_type)}</div>` : ''}</td>
        <td class="u-nowrap">${l.dv_id ? `<a class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" href="Voucher?dv=${encodeURIComponent(l.dv_id)}" target="_blank" rel="noopener" title="Open the DV in a new tab">${PL_VIEW_ICON} ${pl_esc(l.dv_no || '#' + l.dv_id)}</a>` : PL_DASH}</td>
        <td>${pl_esc(l.particulars)} ${l.ratio < 0.999999 ? `<span class="nha-bdg nha-bdg-amber nha-bdg-xs" title="This DV covers several projects; this project's share">split ${(l.ratio * 100).toFixed(2)}%</span>` : ''}
            ${l.link === 'tagged' ? '<div class="nha-td-xs">infrastructure entry (project on the line)</div>' : ''}
            ${l.link === 'jev' ? '<div class="nha-td-xs">infrastructure entry (same JEV as the project\'s line)</div>' : ''}</td>
        <td ${PL_AMT}>${pl_amt(l.debit)}</td><td ${PL_AMT}>${pl_amt(l.credit)}</td><td ${PL_AMT}>${pl_bal(l.balance_net, a.debit_normal)}</td></tr>`));
    rows.push(`<tr class="u-font-semibold"><td></td><td colspan="3">Ending Balance</td><td ${PL_AMT}>${pl_amt(a.debit)}</td><td ${PL_AMT}>${pl_amt(a.credit)}</td><td ${PL_AMT}>${pl_bal(a.ending_net, a.debit_normal)}</td></tr>`);
    return `<table class="nha-tbl"><thead><tr><th>Date</th><th>JEV No.</th><th>DV No.</th><th>Particulars</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="text-right">Balance</th></tr></thead><tbody>${rows.join('')}</tbody></table>`;
}

/* ── Print ▾ Per Project / Per Program — the NHA SUBSIDIARY LEDGER sheet (layout of the General Ledger page's Per Project print):
   per project a title block, then one block per account: DATE | PARTICULARS | REF. (JEV / DV) | DEBIT | CREDIT | BALANCE, opening with
   the Beginning Balance and closing with the Ending Balance. The balance is on the account's normal side (negative = (…)). */
const pl_pn = v => Math.abs(v) < 0.005 ? '-' : (v < 0 ? `(${pl_money(-v)})` : pl_money(v));
const pl_normal = (a, net) => a.debit_normal ? net : -net;
function pl_accRows(a) {
    const out = [{ k: 'beg', date: '', part: 'Beginning Balance', ref: '', d: 0, c: 0, bal: pl_normal(a, a.beginning_net) }];
    a.lines.forEach(l => out.push({ k: 'line', date: l.posting_date, part: l.particulars + (l.ratio < 0.999999 ? ` [split ${(l.ratio * 100).toFixed(2)}%]` : ''),
        ref: [l.jev_no ? 'JEV ' + l.jev_no : '', l.dv_no ? 'DV ' + l.dv_no : ''].filter(Boolean).join(' / '), d: l.debit, c: l.credit, bal: pl_normal(a, l.balance_net) }));
    out.push({ k: 'end', date: '', part: 'Ending Balance', ref: '', d: a.debit, c: a.credit, bal: pl_normal(a, a.ending_net) });
    return out;
}
const PL_PRINT_CSS = `<style>
.pj{font-family:Arial,Helvetica,sans-serif;color:#000;margin-bottom:26px} .pj.pb{page-break-before:always;break-before:page}
.pj-top{text-align:center;font-weight:bold;font-size:14px;line-height:1.5;margin-bottom:10px} .pj-top .s{font-weight:normal;font-size:12px}
.pj-ban{background:#b6e6a1;border:1px solid #000;text-align:center;font-weight:bold;padding:4px 0;line-height:1.35;margin-bottom:6px} .pj-ban .a{font-size:18px} .pj-ban .c{font-size:12px}
.pj-hd{display:flex;justify-content:space-between;gap:12px;font-weight:bold;font-size:12.5px;border-top:2px solid #000;padding:4px 0 2px}
.pj-hd2{display:flex;justify-content:space-between;gap:12px;font-size:11.5px;padding-bottom:4px}
.pj-blk{margin-top:12px} .pj-bh{font-weight:bold;font-size:12px;border-top:1px solid #000;padding:2px 0}
table.pj-tb{width:100%;border-collapse:collapse;table-layout:fixed;font-size:11px;border-top:1px solid #000;border-bottom:2px solid #000}
table.pj-tb th{border-bottom:1px solid #000;padding:3px 4px;text-align:center;font-size:10.5px}
table.pj-tb td{padding:3px 6px;vertical-align:top;border-bottom:1px dotted #777} table.pj-tb td.n{text-align:right;white-space:nowrap} table.pj-tb td.d{white-space:nowrap;text-align:center}
table.pj-tb tr{page-break-inside:avoid;break-inside:avoid} table.pj-tb tr.beg td,table.pj-tb tr.end td{font-weight:bold} table.pj-tb tr.end td{border-bottom:2px solid #000}
</style>`;
function pl_projectHtml(p, d) {
    const head = `<div class="pj-hd"><span>${pl_esc(p.code)} — ${pl_esc(p.label.toUpperCase())}</span><span>${pl_esc(d.project.region_name || '')}</span></div>
        <div class="pj-hd2"><span>${pl_esc(d.project.program_name || d.project.program_code || '')}${d.project.sub_program_name ? ' › ' + pl_esc(d.project.sub_program_name) : ''}</span><span>${pl_esc(d.project.office_name || '')}</span></div>`;
    const blocks = d.accounts.map(a => `<div class="pj-blk"><div class="pj-bh">${pl_esc(a.label.toUpperCase())} (${pl_esc(a.code)})</div>
        <table class="pj-tb"><colgroup><col style="width:10%"><col style="width:38%"><col style="width:16%"><col style="width:12%"><col style="width:12%"><col style="width:12%"></colgroup>
        <tr><th>DATE</th><th>PARTICULARS</th><th>REF. / JEV / DV NO.</th><th>DEBIT</th><th>CREDIT</th><th>BALANCE</th></tr>
        ${pl_accRows(a).map(r => `<tr class="${r.k}"><td class="d">${pl_esc(r.date)}</td><td>${pl_esc(r.part)}</td><td>${pl_esc(r.ref)}</td>
            <td class="n">${r.d ? pl_money(r.d) : ''}</td><td class="n">${r.c ? pl_money(r.c) : ''}</td><td class="n">${pl_pn(r.bal)}</td></tr>`).join('')}</table></div>`).join('');
    return head + (blocks || '<p style="font-size:12px">No postings.</p>');
}
function pl_printHtml(P) {
    if (!P.items.length) return '<p style="font:14px Arial">No data available.</p>';
    const sub = `<div class="s">Fiscal Year ${pl_esc(P.fy)} · ${pl_esc(P.book)} · ${P.accounts === 'cost' ? 'Cost accounts only' : 'All accounts'}</div>`;
    if (P.mode === 'project') {
        return PL_PRINT_CSS + P.items.map((it, i) => `<div class="pj${i ? ' pb' : ''}"><div class="pj-top">PROJECT SUBSIDIARY LEDGER${sub}</div>${pl_projectHtml(it.node, it.data)}</div>`).join('');
    }
    return PL_PRINT_CSS + P.programs.map((g, i) => `<div class="pj${i ? ' pb' : ''}"><div class="pj-top">PROJECT SUBSIDIARY LEDGER${sub}</div>
        <div class="pj-ban"><div class="a">${pl_esc(g.name)}</div>${g.regions.length ? `<div class="c">${pl_esc(g.regions.join(', ').toUpperCase())}</div>` : ''}</div>
        ${g.items.map(it => `<div style="margin-top:14px">${pl_projectHtml(it.node, it.data)}</div>`).join('')}</div>`).join('');
}
function pl_writePreview(w, html, name) {
    w.document.open();
    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${pl_esc(name)}</title>
<style>@page{size:landscape;margin:12mm} body{margin:0}
 .bar{position:sticky;top:0;background:#2f3336;padding:10px 24px;display:flex;justify-content:flex-end;gap:10px}
 .bar button{background:#1a73e8;color:#fff;border:0;border-radius:8px;padding:9px 16px;font-weight:600;font-size:14px;cursor:pointer}
 .bar button.alt{background:#fff;color:#1f497d} .page{padding:24px 40px 40px}
 @media print{.bar{display:none}.page{padding:0}}</style></head><body>
<div class="bar"><button class="alt" id="x">Excel</button><button id="p">Print</button></div>
<div class="page">${html}</div>
<script>
 document.getElementById('p').onclick = function () { window.print(); };
 document.getElementById('x').onclick = function () { try { window.opener.pl_excel(); } catch (e) { alert('Close this preview and use the page again to export.'); } };
<\/script></body></html>`);
    w.document.close();
}
async function pl_print(mode) {
    const projects = pl_projects();
    if (!projects.length) { pl_toast('No data available to print.', 'warning'); return; }
    const w = window.open('', '_blank', 'width=1100,height=800');   // opened inside the click, before any await
    if (!w) { pl_toast('Allow pop-ups for this site to open the preview.', 'warning'); return; }
    w.document.write('<p style="font-family:Arial;padding:24px">Preparing the ledger…</p>');
    try {
        const items = [];
        for (let i = 0; i < projects.length; i += 4) {   // a few at a time
            const part = await Promise.all(projects.slice(i, i + 4).map(async n => ({ node: n, data: await pl_detail(n.code) })));
            items.push(...part);
        }
        const programs = [];
        items.forEach(it => {
            const nm = it.data.project.program_name || it.data.project.program_code || 'No program';
            let g = programs.find(x => x.name === nm);
            if (!g) programs.push(g = { name: nm, items: [], regions: [] });
            g.items.push(it);
            const rg = it.data.project.region_name;
            if (rg && !g.regions.includes(rg)) g.regions.push(rg);
        });
        const book = $pl('pl-f-book');
        pl.print = { mode, items, programs, fy: pl.fy, book: book.value ? book.options[book.selectedIndex].text : 'All books', accounts: $pl('pl-f-accounts').value };
        pl_writePreview(w, pl_printHtml(pl.print), `Project-Subsidiary-Ledger_${mode === 'project' ? 'Per-Project' : 'Per-Program'}_FY${pl.fy}`);
    } catch (e) {
        w.close();
        pl_toast('Could not prepare the ledger: ' + e.message, 'error');
    }
}
// Excel of the last preview: one tab per project (Per Project) or per program (Per Program), the same rows as the sheet
async function pl_excel(P = pl.print) {
    if (!P || !P.items.length) return;
    if (!window.ExcelJS) { alert('The Excel library failed to load. Check your internet connection and reload the page.'); return; }
    try {
        const wb = new ExcelJS.Workbook();
        const fmt = '#,##0.00;(#,##0.00);"-"', thin = { style: 'thin', color: { argb: 'FF000000' } };
        const used = new Set();
        const tabName = s => { let n = String(s).replace(/[\\/?*[\]:]/g, ' ').trim().slice(0, 28) || 'Sheet', k = n, i = 2; while (used.has(k.toLowerCase())) k = n.slice(0, 26) + ' ' + i++; used.add(k.toLowerCase()); return k; };
        const newSheet = name => { const ws = wb.addWorksheet(tabName(name), { pageSetup: { orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
            ws.columns = [{ width: 12 }, { width: 60 }, { width: 28 }, { width: 17 }, { width: 17 }, { width: 17 }]; return ws; };
        const merged = (ws, text, o = {}) => { const r = ws.addRow([text]); ws.mergeCells(r.number, 1, r.number, 6); const c = r.getCell(1);
            c.font = { bold: !o.plain, size: o.size || 11 }; c.alignment = { horizontal: 'center' }; if (o.fill) c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: o.fill } }; return r; };
        const title = ws => { merged(ws, 'PROJECT SUBSIDIARY LEDGER', { size: 13 });
            merged(ws, `Fiscal Year ${P.fy} · ${P.book} · ${P.accounts === 'cost' ? 'Cost accounts only' : 'All accounts'}`, { plain: true }); };
        const project = (ws, it) => {
            const p = it.data.project;
            ws.addRow([]);
            const h1 = ws.addRow([`${it.node.code} — ${it.node.label.toUpperCase()}`, '', '', '', '', p.region_name || '']);
            const h2 = ws.addRow([`${p.program_name || p.program_code || ''}${p.sub_program_name ? ' › ' + p.sub_program_name : ''}`, '', '', '', '', p.office_name || '']);
            h1.font = { bold: true }; [h1, h2].forEach(r => { r.getCell(6).alignment = { horizontal: 'right' }; });
            h1.eachCell({ includeEmpty: true }, c => { c.border = { top: { style: 'medium' } }; });
            it.data.accounts.forEach(a => {
                ws.addRow([]);
                ws.addRow([`${a.label.toUpperCase()} (${a.code})`]).font = { bold: true };
                ws.addRow(['DATE', 'PARTICULARS', 'REF. / JEV / DV NO.', 'DEBIT', 'CREDIT', 'BALANCE']).eachCell({ includeEmpty: true }, c => {
                    c.font = { bold: true }; c.alignment = { horizontal: 'center' }; c.border = { top: thin, bottom: thin }; });
                pl_accRows(a).forEach(x => {
                    const r = ws.addRow([x.date, x.part, x.ref, x.d || null, x.c || null, Math.abs(x.bal) < 0.005 ? 0 : x.bal]);
                    [4, 5, 6].forEach(i => { r.getCell(i).numFmt = fmt; });
                    r.getCell(2).alignment = { wrapText: true, vertical: 'top' };
                    if (x.k !== 'line') r.font = { bold: true };
                    if (x.k === 'end') r.eachCell({ includeEmpty: true }, c => { c.border = { bottom: { style: 'medium' } }; });
                });
            });
        };
        if (P.mode === 'project') {
            P.items.forEach(it => { const ws = newSheet(it.node.code); title(ws); project(ws, it); });
        } else {
            P.programs.forEach(g => { const ws = newSheet(g.name); title(ws); merged(ws, g.name, { fill: 'FFB6E6A1', size: 12 });
                if (g.regions.length) merged(ws, g.regions.join(', ').toUpperCase(), { plain: true }); g.items.forEach(it => project(ws, it)); });
        }
        const buf = await wb.xlsx.writeBuffer();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
        a.download = `Project-Subsidiary-Ledger_${P.mode === 'project' ? 'Per-Project' : 'Per-Program'}_FY${P.fy}.xlsx`;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    } catch (e) {
        alert('Could not build the Excel file: ' + e.message);
    }
}

// ── events ──
document.addEventListener('DOMContentLoaded', async () => {
    await pl_loadFilters();
    pl_load();
    ['pl-f-fy', 'pl-f-book', 'pl-f-program', 'pl-f-region', 'pl-f-accounts'].forEach(id => $pl(id).addEventListener('change', () => { pl.allOpen = true; pl_load(); }));
    $pl('pl-f-q').addEventListener('input', () => { clearTimeout(pl.timer); pl.timer = setTimeout(() => { pl.allOpen = true; pl_load(); }, 350); });
    $pl('pl-clear').addEventListener('click', () => {
        const fy = $pl('pl-f-fy'); fy.selectedIndex = 0;
        ['pl-f-book', 'pl-f-program', 'pl-f-region', 'pl-f-q'].forEach(id => { $pl(id).value = ''; });
        $pl('pl-f-accounts').value = 'all';
        pl.allOpen = true; pl_load();
    });
    $pl('pl-refresh').addEventListener('click', () => { pl.detailsDone.clear(); pl_load(); });
    $pl('pl-expand').addEventListener('click', () => { pl.open = new Set(pl_paths(pl.tree)); pl_render(); });
    $pl('pl-collapse').addEventListener('click', () => { pl.open.clear(); pl_render(); });
    const onRow = tr => {
        if (!tr) return;
        const p = tr.dataset.path;
        pl.open.has(p) ? pl.open.delete(p) : pl.open.add(p);
        pl_render();
    };
    $pl('pl-body').addEventListener('click', e => { if (!e.target.closest('a')) onRow(e.target.closest('tr.nha-tree-row')); });
    $pl('pl-body').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onRow(e.target.closest('tr.nha-tree-row')); } });
    const menu = $pl('pl-print-menu'), drop = menu.querySelector('.nha-tools-dropdown');
    $pl('pl-print').addEventListener('click', e => {
        e.stopPropagation();
        if (drop.classList.contains('open')) { drop.classList.remove('open'); return; }
        const rect = e.currentTarget.getBoundingClientRect();
        drop.style.top = (rect.bottom + 4) + 'px';
        drop.style.right = (window.innerWidth - rect.right) + 'px';
        drop.classList.add('open');
    });
    menu.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => { drop.classList.remove('open'); pl_print(b.dataset.mode); }));
    document.addEventListener('click', e => { if (!menu.contains(e.target)) drop.classList.remove('open'); });
    window.addEventListener('scroll', () => drop.classList.remove('open'), true);
});
</script>
