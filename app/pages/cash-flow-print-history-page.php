<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Cash Flows — Print History. The audit trail of every time the Cash Flow statement was
// explicitly printed or downloaded (cash-flow-page.php records one here on each Print / Download). Each row
// keeps a snapshot of the exact figures printed; "Check for changes" re-opens the statement for the same
// filters (incl. View + Method) and compares the live figures against that snapshot. "View printed copy"
// shows the stored figures.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED approval chain (same shape as Trial
// Balance's / Balance Sheet's / Income Statement's / Statement of Changes's); the grid shows
// CERTIFIED ("Approved") rows by default, with a Status filter to review/act on rows still in progress.
//   API: app/routes/cash_flow_print_log.php → BalanceSheetPrintLogService (fims.report_print_log, report_type='CF'). Prefix: cfh_ / cfh-.
$_cfh_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_cfh_api = preg_match('~/api$~', $_cfh_api) ? $_cfh_api : $_cfh_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="cfh-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Cash Flows — Print History</h1>
            <p class="app-page-subtitle">Every time the Statement of Cash Flows is printed or downloaded, a copy of the exact figures is saved here.
                Use <strong>Check for changes</strong> to see whether the current figures still match a printed copy — i.e. whether anything
                was edited after it was printed.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="CashFlowPage" class="nha-btn-hdr" title="Back to the Statement of Cash Flows">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back
            </a>
            <button id="cfh-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="cfh-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="cfh-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cfh-filter-fy">Fiscal Year</label>
                <select id="cfh-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" style="flex:1;">
                <label class="nha-filter-label" for="cfh-filter-search">Printed By</label>
                <input type="text" id="cfh-filter-search" class="nha-filter-select" placeholder="Search by name…">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cfh-filter-status">Status</label>
                <select id="cfh-filter-status" class="nha-filter-select">
                    <option value="approved">Approved (Certified)</option>
                    <option value="pending">In progress (Draft/Prepared/Reviewed)</option>
                    <option value="all">All</option>
                </select>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr>
                        <th>Printed / Downloaded</th>
                        <th>Printed By</th>
                        <th class="text-center">Fiscal Year</th>
                        <th>View / Method</th>
                        <th>Period Covered</th>
                        <th class="text-center">Action</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Check</th>
                    </tr>
                </thead>
                <tbody id="cfh-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── VIEW PRINTED COPY (modal) ──────────────────────── -->
    <div id="cfh-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="cfh-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="cfh-x-title">Printed copy</h3>
                <button type="button" class="nha-modal-close" id="cfh-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p id="cfh-x-meta" class="nha-fs-hint" style="margin:0 0 10px;"></p>
                <div class="nha-tbl-scroll" style="max-height:60vh;overflow:auto;">
                    <table class="nha-tbl fims-report-table" id="cfh-x-table"><tbody></tbody></table>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#cfh-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   CASH FLOW PRINT HISTORY   prefix: cfh_
═══════════════════════════════════════════════════════════════ */
const CFH_BASE = <?= json_encode($_cfh_api) ?>;
const CFH_API  = CFH_BASE + '/cash-flow/print-log';
let cfh_timer = null;

const $cfh = id => document.getElementById(id);

function cfh_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function cfh_boot() {
    $cfh('cfh-refresh')?.addEventListener('click', cfh_load);
    $cfh('cfh-filter-fy')?.addEventListener('change', cfh_load);
    $cfh('cfh-filter-search')?.addEventListener('input', () => { clearTimeout(cfh_timer); cfh_timer = setTimeout(cfh_load, 300); });
    $cfh('cfh-filter-status')?.addEventListener('change', cfh_load);
    $cfh('cfh-x-close')?.addEventListener('click', cfh_closeModal);
    $cfh('cfh-overlay')?.addEventListener('click', e => { if (e.target === $cfh('cfh-overlay')) cfh_closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') cfh_closeModal(); });
    cfh_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', cfh_boot);
else cfh_boot();

async function cfh_load() {
    cfh_hideError();
    const tbody = $cfh('cfh-tbody');
    tbody.innerHTML = `<tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    const params = new URLSearchParams({ report_type: 'CF', limit: '200' });
    const fy = $cfh('cfh-filter-fy').value;
    const search = $cfh('cfh-filter-search').value.trim();
    const approval = $cfh('cfh-filter-status').value || 'approved';
    if (fy) params.set('fiscal_year', fy);
    if (search) params.set('search', search);
    params.set('approval', approval);
    try {
        const res = await cfh_authFetch(`${CFH_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load print history.');
        cfh_fillYears(json.data || []);
        cfh_render(json.data || []);
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load print history.</span></div></td></tr>`;
        cfh_showError(e.message);
    }
}

/* Seed the Fiscal Year filter from the years present in the log (only once, keeping the current choice). */
function cfh_fillYears(rows) {
    const sel = $cfh('cfh-filter-fy');
    if (sel.options.length > 1) return;
    const years = [...new Set(rows.map(r => r.fiscal_year).filter(Boolean))].sort((a, b) => b - a);
    sel.innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
}

function cfh_cap(s) { return s ? (s.charAt(0).toUpperCase() + s.slice(1)) : ''; }

const CFH_STAGE_NEXT = { DRAFT: 'prepare', PREPARED: 'review', REVIEWED: 'certify' };
const CFH_STAGE_NEXT_LABEL = { DRAFT: 'Prepare', PREPARED: 'Review', REVIEWED: 'Certify (Approve)' };

function cfh_render(rows) {
    const tbody = $cfh('cfh-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No prints recorded yet.</span></div></td></tr>`;
        return;
    }
    const period = r => (r.period_from || r.period_to) ? `${cfh_date(r.period_from) || '…'} – ${cfh_date(r.period_to) || '…'}` : '—';
    tbody.innerHTML = rows.map(r => {
        const a = r.approval || {};
        const status = a.status || 'DRAFT';
        const signOff = ['prepared', 'reviewed', 'certified']
            .filter(k => a[k])
            .map(k => `${k[0].toUpperCase() + k.slice(1)} by ${a[k].name}${a[k].position ? ' (' + a[k].position + ')' : ''} on ${cfh_datetime(a[k].at)}`)
            .join(' · ');
        const badge = `<span class="nha-bdg" style="background:${a.color || '#6B7280'}22;color:${a.color || '#6B7280'};" title="${cfh_esc(signOff)}">${cfh_esc(status[0] + status.slice(1).toLowerCase())}</span>`;
        const nextAction = CFH_STAGE_NEXT[status];
        const canNext = nextAction === 'prepare' ? a.can_prepare : nextAction === 'review' ? a.can_review : nextAction === 'certify' ? a.can_certify : false;
        let actionBtn = '';
        if (nextAction && canNext) {
            actionBtn = `<button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="cfh_workflow(${r.print_log_id},'${nextAction}')">${CFH_STAGE_NEXT_LABEL[status]}</button>`;
        }
        const returnBtn = (status !== 'DRAFT' && a.can_return)
            ? `<button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="cfh_workflow(${r.print_log_id},'return')">Return to Draft</button>`
            : '';
        return `
        <tr>
            <td style="white-space:nowrap;">${cfh_datetime(r.printed_at)}</td>
            <td>${cfh_esc(r.printed_by_name || '—')}</td>
            <td class="text-center">${cfh_esc(r.fiscal_year || '—')}</td>
            <td>${cfh_esc(cfh_cap(r.view_mode) || '—')}</td>
            <td style="white-space:nowrap;">${cfh_esc(period(r))}</td>
            <td class="text-center">
                <span class="nha-bdg ${r.action === 'download' ? 'nha-bdg-gray' : 'nha-bdg-green'}">${r.action === 'download' ? 'Download' : 'Print'}</span>
                <small style="color:#888;">${(r.format || '').toUpperCase()}</small>
            </td>
            <td class="text-center" style="white-space:nowrap;">${badge}<br>${actionBtn}${returnBtn}</td>
            <td class="text-end" style="white-space:nowrap;">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="cfh_viewCopy(${r.print_log_id})">View printed copy</button>
                <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="cfh_checkChanges(${r.print_log_id})">Check for changes</button>
            </td>
        </tr>`;
    }).join('');
}

/* Move a print through the approval chain: prepare | review | certify | return. Re-loads the grid so
   a row that just got Certified appears/disappears per the current Status filter. */
async function cfh_workflow(id, action) {
    cfh_hideError();
    try {
        const res = await cfh_authFetch(`${CFH_API}/${id}/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not update this print.');
        cfh_load();
    } catch (e) { cfh_showError(e.message); }
}

/* Re-open the Statement of Cash Flows for the filters this copy was printed with, in verify mode
   (?verifyLog=ID). View + Method come from the stored snapshot so the same figures re-render. */
async function cfh_checkChanges(id) {
    try {
        const res = await cfh_authFetch(`${CFH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not open this copy.');
        const r = json.data, snap = r.snapshot || {};
        const p = new URLSearchParams({ verifyLog: String(id) });
        if (r.fiscal_year)        p.set('fiscal_yr', r.fiscal_year);
        if (r.view_mode)          p.set('vmode', r.view_mode);   // NOT "view" — that is PHPMaker's reserved template-selector param
        else if (snap.view)       p.set('vmode', snap.view);
        if (snap.method)          p.set('method', snap.method);
        if (r.book_id)            p.set('book_id', r.book_id);
        if (r.period_from)        p.set('period_from', r.period_from);
        if (r.period_to)          p.set('period_to', r.period_to);
        window.location.href = 'CashFlowPage?' + p.toString();
    } catch (e) {
        cfh_showError(e.message);
    }
}

/* Show the exact figures that were printed (the stored snapshot), read-only. */
async function cfh_viewCopy(id) {
    cfh_hideError();
    try {
        const res = await cfh_authFetch(`${CFH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load this copy.');
        const r = json.data, snap = r.snapshot || {};
        $cfh('cfh-x-title').textContent = r.report_title || 'Printed copy';
        $cfh('cfh-x-meta').textContent = `Printed by ${r.printed_by_name || '—'} on ${cfh_datetime(r.printed_at)}`
            + ` · ${cfh_cap(r.view_mode)}${snap.method ? ' / ' + cfh_cap(snap.method) : ''} · ${(r.format || '').toUpperCase()} · ${r.action === 'download' ? 'Download' : 'Print'}`;

        const cols = snap.columns || [];
        const head = `<thead><tr>${cols.map((c, i) => `<th class="${i === 0 ? '' : 'text-end'}">${cfh_esc(c)}</th>`).join('')}</tr></thead>`;
        const body = (snap.rows || []).map(row => {
            const kind = row.kind || 'account';
            if (kind === 'major') return `<tr class="fims-report-table-major-row"><td colspan="${cols.length}">${cfh_esc(row.title)}</td></tr>`;
            const cls = (kind === 'grand' || kind === 'total') ? 'fims-report-table-grand-row'
                      : kind === 'subtotal' ? 'fims-report-table-subtotal-row'
                      : kind === 'group' ? 'fims-report-table-group-row'
                      : kind === 'subgroup' ? 'fims-report-table-subgroup-row' : 'fims-report-table-row';
            const cells = (row.values || []).map(v => `<td class="text-end nha-mono fims-report-table-num">${cfh_amt(v)}</td>`).join('');
            return `<tr class="${cls}"><td>${cfh_esc(row.title)}</td>${cells}</tr>`;
        }).join('');
        $cfh('cfh-x-table').innerHTML = head + `<tbody>${body}</tbody>`;
        $cfh('cfh-overlay').classList.add('open');
    } catch (e) {
        cfh_showError(e.message);
    }
}

function cfh_closeModal() { $cfh('cfh-overlay').classList.remove('open'); }

/* ── Formatters ────────────────────────────────────────────── */
function cfh_amt(v) {
    if (v === null || v === undefined || v === '') return '';
    if (typeof v === 'string') return cfh_esc(v);
    const n = Number(v);
    if (Math.abs(n) < 0.005) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function cfh_date(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : ''; }
function cfh_datetime(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH') : '—'; }
function cfh_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function cfh_showError(msg) { $cfh('cfh-error').style.display = 'flex'; $cfh('cfh-error-msg').textContent = msg; }
function cfh_hideError()    { $cfh('cfh-error').style.display = 'none'; }
</script>
