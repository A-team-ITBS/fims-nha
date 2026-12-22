<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Trial Balance — Print History. The audit trail of every time the Trial Balance was explicitly printed or
// downloaded (trial-balance-page.php records one here on each Print / Download, including the Worksheet .xlsx).
// Each row keeps a snapshot of the exact figures printed; "Check for changes" re-opens the Trial Balance for the
// same filters (incl. the accounting-cycle Stage) and compares the live figures against that snapshot.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED approval chain (same shape as Bank
// Reconciliation's) before it counts; the grid shows CERTIFIED ("Approved") rows by default, with a
// Status filter to review/act on rows still in progress.
//   API: app/routes/trial_balance_print_log.php → BalanceSheetPrintLogService (fims.report_print_log, report_type='TB'). Prefix: tbh_ / tbh-.
$_tbh_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_tbh_api = preg_match('~/api$~', $_tbh_api) ? $_tbh_api : $_tbh_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="tbh-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Trial Balance — Print History</h1>
            <p class="app-page-subtitle">Every time the Trial Balance is printed or downloaded, a copy of the exact figures is saved here.
                Use <strong>Check for changes</strong> to see whether the current figures still match a printed copy — i.e. whether anything
                was edited after it was printed.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="TrialBalancePage" class="nha-btn-hdr" title="Back to the Trial Balance">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back
            </a>
            <button id="tbh-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="tbh-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="tbh-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="tbh-filter-fy">Fiscal Year</label>
                <select id="tbh-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" style="flex:1;">
                <label class="nha-filter-label" for="tbh-filter-search">Printed By</label>
                <input type="text" id="tbh-filter-search" class="nha-filter-select" placeholder="Search by name…">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="tbh-filter-status">Status</label>
                <select id="tbh-filter-status" class="nha-filter-select">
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
                        <th>Stage</th>
                        <th>Period Covered</th>
                        <th class="text-center">Action</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Check</th>
                    </tr>
                </thead>
                <tbody id="tbh-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── VIEW PRINTED COPY (modal) ──────────────────────── -->
    <div id="tbh-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="tbh-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="tbh-x-title">Printed copy</h3>
                <button type="button" class="nha-modal-close" id="tbh-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p id="tbh-x-meta" class="nha-fs-hint" style="margin:0 0 10px;"></p>
                <div class="nha-tbl-scroll" style="max-height:60vh;overflow:auto;">
                    <table class="nha-tbl fims-report-table" id="tbh-x-table"><tbody></tbody></table>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#tbh-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   TRIAL BALANCE PRINT HISTORY   prefix: tbh_
═══════════════════════════════════════════════════════════════ */
const TBH_BASE = <?= json_encode($_tbh_api) ?>;
const TBH_API  = TBH_BASE + '/trial-balance/print-log';
const TBH_STAGE_LABEL = { preclosing: 'Pre-Closing', adjusted: 'Adjusted', postclosing: 'Post-Closing', worksheet: 'Worksheet' };
let tbh_timer = null;

const $tbh = id => document.getElementById(id);

function tbh_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function tbh_boot() {
    $tbh('tbh-refresh')?.addEventListener('click', tbh_load);
    $tbh('tbh-filter-fy')?.addEventListener('change', tbh_load);
    $tbh('tbh-filter-search')?.addEventListener('input', () => { clearTimeout(tbh_timer); tbh_timer = setTimeout(tbh_load, 300); });
    $tbh('tbh-filter-status')?.addEventListener('change', tbh_load);
    $tbh('tbh-x-close')?.addEventListener('click', tbh_closeModal);
    $tbh('tbh-overlay')?.addEventListener('click', e => { if (e.target === $tbh('tbh-overlay')) tbh_closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') tbh_closeModal(); });
    tbh_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tbh_boot);
else tbh_boot();

async function tbh_load() {
    tbh_hideError();
    const tbody = $tbh('tbh-tbody');
    tbody.innerHTML = `<tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    const params = new URLSearchParams({ report_type: 'TB', limit: '200' });
    const fy = $tbh('tbh-filter-fy').value;
    const search = $tbh('tbh-filter-search').value.trim();
    const approval = $tbh('tbh-filter-status').value || 'approved';
    if (fy) params.set('fiscal_year', fy);
    if (search) params.set('search', search);
    params.set('approval', approval);
    try {
        const res = await tbh_authFetch(`${TBH_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load print history.');
        tbh_fillYears(json.data || []);
        tbh_render(json.data || []);
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load print history.</span></div></td></tr>`;
        tbh_showError(e.message);
    }
}

/* Seed the Fiscal Year filter from the years present in the log (only once, keeping the current choice). */
function tbh_fillYears(rows) {
    const sel = $tbh('tbh-filter-fy');
    if (sel.options.length > 1) return;
    const years = [...new Set(rows.map(r => r.fiscal_year).filter(Boolean))].sort((a, b) => b - a);
    sel.innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
}

const TBH_STAGE_NEXT = { DRAFT: 'prepare', PREPARED: 'review', REVIEWED: 'certify' };
const TBH_STAGE_NEXT_LABEL = { DRAFT: 'Prepare', PREPARED: 'Review', REVIEWED: 'Certify (Approve)' };

function tbh_render(rows) {
    const tbody = $tbh('tbh-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No prints recorded yet.</span></div></td></tr>`;
        return;
    }
    const period = r => (r.period_from || r.period_to) ? `${tbh_date(r.period_from) || '…'} – ${tbh_date(r.period_to) || '…'}` : '—';
    tbody.innerHTML = rows.map(r => {
        const a = r.approval || {};
        const status = a.status || 'DRAFT';
        const signOff = ['prepared', 'reviewed', 'certified']
            .filter(k => a[k])
            .map(k => `${k[0].toUpperCase() + k.slice(1)} by ${a[k].name}${a[k].position ? ' (' + a[k].position + ')' : ''} on ${tbh_datetime(a[k].at)}`)
            .join(' · ');
        const badge = `<span class="nha-bdg" style="background:${a.color || '#6B7280'}22;color:${a.color || '#6B7280'};" title="${tbh_esc(signOff)}">${tbh_esc(status[0] + status.slice(1).toLowerCase())}</span>`;
        const nextAction = TBH_STAGE_NEXT[status];
        const canNext = nextAction === 'prepare' ? a.can_prepare : nextAction === 'review' ? a.can_review : nextAction === 'certify' ? a.can_certify : false;
        let actionBtn = '';
        if (nextAction && canNext) {
            actionBtn = `<button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="tbh_workflow(${r.print_log_id},'${nextAction}')">${TBH_STAGE_NEXT_LABEL[status]}</button>`;
        }
        const returnBtn = (status !== 'DRAFT' && a.can_return)
            ? `<button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="tbh_workflow(${r.print_log_id},'return')">Return to Draft</button>`
            : '';
        return `
        <tr>
            <td style="white-space:nowrap;">${tbh_datetime(r.printed_at)}</td>
            <td>${tbh_esc(r.printed_by_name || '—')}</td>
            <td class="text-center">${tbh_esc(r.fiscal_year || '—')}</td>
            <td>${tbh_esc(TBH_STAGE_LABEL[r.view_mode] || r.view_mode || '—')}</td>
            <td style="white-space:nowrap;">${tbh_esc(period(r))}</td>
            <td class="text-center">
                <span class="nha-bdg ${r.action === 'download' ? 'nha-bdg-gray' : 'nha-bdg-green'}">${r.action === 'download' ? 'Download' : 'Print'}</span>
                <small style="color:#888;">${(r.format || '').toUpperCase()}</small>
            </td>
            <td class="text-center" style="white-space:nowrap;">${badge}<br>${actionBtn}${returnBtn}</td>
            <td class="text-end" style="white-space:nowrap;">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="tbh_viewCopy(${r.print_log_id})">View printed copy</button>
                <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="tbh_checkChanges(${r.print_log_id})">Check for changes</button>
            </td>
        </tr>`;
    }).join('');
}

/* Move a print through the approval chain: prepare | review | certify | return. Re-loads the grid so
   a row that just got Certified appears/disappears per the current Status filter. */
async function tbh_workflow(id, action) {
    tbh_hideError();
    try {
        const res = await tbh_authFetch(`${TBH_API}/${id}/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not update this print.');
        tbh_load();
    } catch (e) { tbh_showError(e.message); }
}

/* Re-open the Trial Balance for the filters this copy was printed with, in verify mode (?verifyLog=ID).
   The Trial Balance page already reads ?stage / fiscal_yr / book_id; we add period + verifyLog. */
async function tbh_checkChanges(id) {
    try {
        const res = await tbh_authFetch(`${TBH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not open this copy.');
        const r = json.data;
        const p = new URLSearchParams({ verifyLog: String(id) });
        if (r.fiscal_year) p.set('fiscal_yr', r.fiscal_year);
        if (r.view_mode)   p.set('stage', r.view_mode);   // the accounting-cycle stage (TrialBalancePage reads ?stage=)
        if (r.book_id)     p.set('book_id', r.book_id);
        if (r.period_from) p.set('period_from', r.period_from);
        if (r.period_to)   p.set('period_to', r.period_to);
        window.location.href = 'TrialBalancePage?' + p.toString();
    } catch (e) {
        tbh_showError(e.message);
    }
}

/* Show the exact figures that were printed (the stored snapshot), read-only. */
async function tbh_viewCopy(id) {
    tbh_hideError();
    try {
        const res = await tbh_authFetch(`${TBH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load this copy.');
        const r = json.data, snap = r.snapshot || {};
        $tbh('tbh-x-title').textContent = r.report_title || 'Printed copy';
        $tbh('tbh-x-meta').textContent = `Printed by ${r.printed_by_name || '—'} on ${tbh_datetime(r.printed_at)}`
            + ` · ${TBH_STAGE_LABEL[r.view_mode] || r.view_mode || ''} · ${(r.format || '').toUpperCase()} · ${r.action === 'download' ? 'Download' : 'Print'}`;

        const cols = snap.columns || [];
        const head = `<thead><tr>${cols.map((c, i) => `<th class="${i === 0 ? '' : (i === 1 ? '' : 'text-end')}">${tbh_esc(c)}</th>`).join('')}</tr></thead>`;
        const body = (snap.rows || []).map(row => {
            const kind = row.kind || 'account';
            if (kind === 'major') return `<tr class="fims-report-table-major-row"><td colspan="${cols.length}">${tbh_esc(row.title)}</td></tr>`;
            const cls = (kind === 'grand' || kind === 'total') ? 'fims-report-table-total-row'
                      : kind === 'subtotal' ? 'fims-report-table-subtotal-row' : 'fims-report-table-row';
            // First value is the account code (text, left-aligned); the rest are amounts (right-aligned).
            const cells = (row.values || []).map((v, i) => i === 0
                ? `<td class="nha-mono fims-report-table-num">${tbh_esc(v)}</td>`
                : `<td class="text-end nha-mono fims-report-table-num">${tbh_amt(v)}</td>`).join('');
            return `<tr class="${cls}"><td>${tbh_esc(row.title)}</td>${cells}</tr>`;
        }).join('');
        $tbh('tbh-x-table').innerHTML = head + `<tbody>${body}</tbody>`;
        $tbh('tbh-overlay').classList.add('open');
    } catch (e) {
        tbh_showError(e.message);
    }
}

function tbh_closeModal() { $tbh('tbh-overlay').classList.remove('open'); }

/* ── Formatters ────────────────────────────────────────────── */
function tbh_amt(v) {
    if (v === null || v === undefined || v === '') return '';
    if (typeof v === 'string') return tbh_esc(v);
    const n = Number(v);
    if (Math.abs(n) < 0.005) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function tbh_date(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : ''; }
function tbh_datetime(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH') : '—'; }
function tbh_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function tbh_showError(msg) { $tbh('tbh-error').style.display = 'flex'; $tbh('tbh-error-msg').textContent = msg; }
function tbh_hideError()    { $tbh('tbh-error').style.display = 'none'; }
</script>
