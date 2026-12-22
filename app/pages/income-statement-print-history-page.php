<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Income Statement Print History — the audit trail of every Income Statement that was explicitly printed or
// downloaded (income-statement-page.php records one here on each Print / Download). Each row keeps a snapshot
// of the exact figures that were printed; "Check for changes" re-opens the Income Statement for the same
// filters and compares the live figures against that snapshot, so you can tell whether anything was edited
// after the copy was printed. "View printed copy" shows the stored figures as they were.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED approval chain (same shape as Trial
// Balance's / Balance Sheet's / Bank Reconciliation's); the grid shows CERTIFIED ("Approved") rows by
// default, with a Status filter to review/act on rows still in progress.
//   API: app/routes/income_statement_print_log.php → BalanceSheetPrintLogService (table fims.report_print_log, report_type='IS'). Prefix: iph_ / iph-.
$_iph_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_iph_api = preg_match('~/api$~', $_iph_api) ? $_iph_api : $_iph_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="iph-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Income Statement — Print History</h1>
            <p class="app-page-subtitle">Every time the Income Statement is printed or downloaded, a copy of the exact figures is saved here.
                Use <strong>Check for changes</strong> to see whether the current figures still match a printed copy — i.e. whether anything
                was edited after it was printed.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="IncomeStatementPage" class="nha-btn-hdr" title="Back to the Income Statement">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back
            </a>
            <button id="iph-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="iph-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="iph-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iph-filter-fy">Fiscal Year</label>
                <select id="iph-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" style="flex:1;">
                <label class="nha-filter-label" for="iph-filter-search">Printed By</label>
                <input type="text" id="iph-filter-search" class="nha-filter-select" placeholder="Search by name…">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iph-filter-status">Status</label>
                <select id="iph-filter-status" class="nha-filter-select">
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
                        <th>View</th>
                        <th>Period Covered</th>
                        <th class="text-center">Action</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Check</th>
                    </tr>
                </thead>
                <tbody id="iph-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── VIEW PRINTED COPY (modal) ──────────────────────── -->
    <div id="iph-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="iph-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="iph-x-title">Printed copy</h3>
                <button type="button" class="nha-modal-close" id="iph-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p id="iph-x-meta" class="nha-fs-hint" style="margin:0 0 10px;"></p>
                <div class="nha-tbl-scroll" style="max-height:60vh;overflow:auto;">
                    <table class="nha-tbl fims-report-table" id="iph-x-table"><tbody></tbody></table>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#iph-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   INCOME STATEMENT PRINT HISTORY   prefix: iph_
═══════════════════════════════════════════════════════════════ */
const IPH_BASE   = <?= json_encode($_iph_api) ?>;
const IPH_API    = IPH_BASE + '/income-statement/print-log';
let iph_timer = null;

const $iph = id => document.getElementById(id);

function iph_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function iph_boot() {
    $iph('iph-refresh')?.addEventListener('click', iph_load);
    $iph('iph-filter-fy')?.addEventListener('change', iph_load);
    $iph('iph-filter-search')?.addEventListener('input', () => { clearTimeout(iph_timer); iph_timer = setTimeout(iph_load, 300); });
    $iph('iph-filter-status')?.addEventListener('change', iph_load);
    $iph('iph-x-close')?.addEventListener('click', iph_closeModal);
    $iph('iph-overlay')?.addEventListener('click', e => { if (e.target === $iph('iph-overlay')) iph_closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') iph_closeModal(); });
    iph_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iph_boot);
else iph_boot();

async function iph_load() {
    iph_hideError();
    const tbody = $iph('iph-tbody');
    tbody.innerHTML = `<tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    const params = new URLSearchParams({ report_type: 'IS', limit: '200' });
    const fy = $iph('iph-filter-fy').value;
    const search = $iph('iph-filter-search').value.trim();
    const approval = $iph('iph-filter-status').value || 'approved';
    if (fy) params.set('fiscal_year', fy);
    if (search) params.set('search', search);
    params.set('approval', approval);
    try {
        const res = await iph_authFetch(`${IPH_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load print history.');
        iph_fillYears(json.data || []);
        iph_render(json.data || []);
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load print history.</span></div></td></tr>`;
        iph_showError(e.message);
    }
}

/* Seed the Fiscal Year filter from the years present in the log (only once, keeping the current choice). */
function iph_fillYears(rows) {
    const sel = $iph('iph-filter-fy');
    if (sel.options.length > 1) return;
    const years = [...new Set(rows.map(r => r.fiscal_year).filter(Boolean))].sort((a, b) => b - a);
    sel.innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
}

const IPH_STAGE_NEXT = { DRAFT: 'prepare', PREPARED: 'review', REVIEWED: 'certify' };
const IPH_STAGE_NEXT_LABEL = { DRAFT: 'Prepare', PREPARED: 'Review', REVIEWED: 'Certify (Approve)' };

function iph_render(rows) {
    const tbody = $iph('iph-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No prints recorded yet.</span></div></td></tr>`;
        return;
    }
    const viewLabel = v => v ? (v.charAt(0).toUpperCase() + v.slice(1)) : '—';
    const period = r => (r.period_from || r.period_to) ? `${iph_date(r.period_from) || '…'} – ${iph_date(r.period_to) || '…'}` : '—';
    tbody.innerHTML = rows.map(r => {
        const a = r.approval || {};
        const status = a.status || 'DRAFT';
        const signOff = ['prepared', 'reviewed', 'certified']
            .filter(k => a[k])
            .map(k => `${k[0].toUpperCase() + k.slice(1)} by ${a[k].name}${a[k].position ? ' (' + a[k].position + ')' : ''} on ${iph_datetime(a[k].at)}`)
            .join(' · ');
        const badge = `<span class="nha-bdg" style="background:${a.color || '#6B7280'}22;color:${a.color || '#6B7280'};" title="${iph_esc(signOff)}">${iph_esc(status[0] + status.slice(1).toLowerCase())}</span>`;
        const nextAction = IPH_STAGE_NEXT[status];
        const canNext = nextAction === 'prepare' ? a.can_prepare : nextAction === 'review' ? a.can_review : nextAction === 'certify' ? a.can_certify : false;
        let actionBtn = '';
        if (nextAction && canNext) {
            actionBtn = `<button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="iph_workflow(${r.print_log_id},'${nextAction}')">${IPH_STAGE_NEXT_LABEL[status]}</button>`;
        }
        const returnBtn = (status !== 'DRAFT' && a.can_return)
            ? `<button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="iph_workflow(${r.print_log_id},'return')">Return to Draft</button>`
            : '';
        return `
        <tr>
            <td style="white-space:nowrap;">${iph_datetime(r.printed_at)}</td>
            <td>${iph_esc(r.printed_by_name || '—')}</td>
            <td class="text-center">${iph_esc(r.fiscal_year || '—')}</td>
            <td>${iph_esc(viewLabel(r.view_mode))}</td>
            <td style="white-space:nowrap;">${iph_esc(period(r))}</td>
            <td class="text-center">
                <span class="nha-bdg ${r.action === 'download' ? 'nha-bdg-gray' : 'nha-bdg-green'}">${r.action === 'download' ? 'Download' : 'Print'}</span>
                <small style="color:#888;">${(r.format || '').toUpperCase()}</small>
            </td>
            <td class="text-center" style="white-space:nowrap;">${badge}<br>${actionBtn}${returnBtn}</td>
            <td class="text-end" style="white-space:nowrap;">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="iph_viewCopy(${r.print_log_id})">View printed copy</button>
                <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="iph_checkChanges(${r.print_log_id})">Check for changes</button>
            </td>
        </tr>`;
    }).join('');
}

/* Move a print through the approval chain: prepare | review | certify | return. Re-loads the grid so
   a row that just got Certified appears/disappears per the current Status filter. */
async function iph_workflow(id, action) {
    iph_hideError();
    try {
        const res = await iph_authFetch(`${IPH_API}/${id}/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not update this print.');
        iph_load();
    } catch (e) { iph_showError(e.message); }
}

/* Re-open the Income Statement for the filters this copy was printed with, in verify mode (?verifyLog=ID).
   The Income Statement page reloads the live figures and compares them against this copy's snapshot. */
async function iph_checkChanges(id) {
    try {
        const res = await iph_authFetch(`${IPH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not open this copy.');
        const r = json.data;
        const p = new URLSearchParams({ verifyLog: String(id) });
        if (r.fiscal_year) p.set('fiscal_yr', r.fiscal_year);
        if (r.view_mode)   p.set('vmode', r.view_mode);   // NOT "view" — that is PHPMaker's reserved template-selector param
        if (r.book_id)     p.set('book_id', r.book_id);
        if (r.period_from) p.set('period_from', r.period_from);
        if (r.period_to)   p.set('period_to', r.period_to);
        window.location.href = 'IncomeStatementPage?' + p.toString();
    } catch (e) {
        iph_showError(e.message);
    }
}

/* Show the exact figures that were printed (the stored snapshot), read-only. */
async function iph_viewCopy(id) {
    iph_hideError();
    try {
        const res = await iph_authFetch(`${IPH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load this copy.');
        const r = json.data, snap = r.snapshot || {};
        $iph('iph-x-title').textContent = r.report_title || 'Printed copy';
        $iph('iph-x-meta').textContent = `Printed by ${r.printed_by_name || '—'} on ${iph_datetime(r.printed_at)}`
            + ` · ${(r.format || '').toUpperCase()} · ${r.action === 'download' ? 'Download' : 'Print'}`;

        const cols = snap.columns || [];
        const head = `<thead><tr>${cols.map((c, i) => `<th class="${i === 0 ? '' : 'text-end'}">${iph_esc(c)}</th>`).join('')}</tr></thead>`;
        const body = (snap.rows || []).map(row => {
            const kind = row.kind || 'account';
            if (kind === 'major') return `<tr class="fims-report-table-major-row"><td colspan="${cols.length}">${iph_esc(row.title)}</td></tr>`;
            const cls = kind === 'grand' ? 'fims-report-table-grand-row'
                      : kind === 'subtotal' ? 'fims-report-table-subtotal-row'
                      : kind === 'group' ? 'fims-report-table-group-row'
                      : kind === 'subgroup' ? 'fims-report-table-subgroup-row' : 'fims-report-table-row';
            const cells = (row.values || []).map(v => `<td class="text-end nha-mono fims-report-table-num">${iph_amt(v)}</td>`).join('');
            return `<tr class="${cls}"><td>${iph_esc(row.title)}</td>${cells}</tr>`;
        }).join('');
        $iph('iph-x-table').innerHTML = head + `<tbody>${body}</tbody>`;
        $iph('iph-overlay').classList.add('open');
    } catch (e) {
        iph_showError(e.message);
    }
}

function iph_closeModal() { $iph('iph-overlay').classList.remove('open'); }

/* ── Formatters ────────────────────────────────────────────── */
function iph_amt(v) {
    if (v === null || v === undefined || v === '') return '';
    if (typeof v === 'string') return iph_esc(v);
    const n = Number(v);
    if (Math.abs(n) < 0.005) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function iph_date(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : ''; }
function iph_datetime(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH') : '—'; }
function iph_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function iph_showError(msg) { $iph('iph-error').style.display = 'flex'; $iph('iph-error-msg').textContent = msg; }
function iph_hideError()    { $iph('iph-error').style.display = 'none'; }
</script>
