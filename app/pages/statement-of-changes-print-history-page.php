<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Changes in Net Assets/Equity — Print History. The audit trail of every time the SCNAE was
// explicitly printed or downloaded (statement-of-changes-page.php records one here on each Print / Download).
// Each row keeps a snapshot of the exact figures printed; "Check for changes" re-opens the statement for the
// same filters and compares the live figures against that snapshot. "View printed copy" shows the stored figures.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED approval chain (same shape as Trial
// Balance's / Balance Sheet's / Income Statement's); the grid shows CERTIFIED ("Approved") rows by
// default, with a Status filter to review/act on rows still in progress.
//   API: app/routes/statement_of_changes_print_log.php → BalanceSheetPrintLogService (fims.report_print_log, report_type='SC'). Prefix: sch_ / sch-.
$_sch_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_sch_api = preg_match('~/api$~', $_sch_api) ? $_sch_api : $_sch_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="sch-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Changes — Print History</h1>
            <p class="app-page-subtitle">Every time the Statement of Changes in Net Assets/Equity is printed or downloaded, a copy of the exact
                figures is saved here. Use <strong>Check for changes</strong> to see whether the current figures still match a printed copy —
                i.e. whether anything was edited after it was printed.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="StatementOfChangesPage" class="nha-btn-hdr" title="Back to the Statement of Changes">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back
            </a>
            <button id="sch-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="sch-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sch-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sch-filter-fy">Fiscal Year</label>
                <select id="sch-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" style="flex:1;">
                <label class="nha-filter-label" for="sch-filter-search">Printed By</label>
                <input type="text" id="sch-filter-search" class="nha-filter-select" placeholder="Search by name…">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sch-filter-status">Status</label>
                <select id="sch-filter-status" class="nha-filter-select">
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
                        <th>Period Covered</th>
                        <th class="text-center">Action</th>
                        <th class="text-center">Status</th>
                        <th class="text-end">Check</th>
                    </tr>
                </thead>
                <tbody id="sch-tbody">
                    <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── VIEW PRINTED COPY (modal) ──────────────────────── -->
    <div id="sch-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="sch-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="sch-x-title">Printed copy</h3>
                <button type="button" class="nha-modal-close" id="sch-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p id="sch-x-meta" class="nha-fs-hint" style="margin:0 0 10px;"></p>
                <div class="nha-tbl-scroll" style="max-height:60vh;overflow:auto;">
                    <table class="nha-tbl fims-report-table" id="sch-x-table"><tbody></tbody></table>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#sch-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   STATEMENT OF CHANGES PRINT HISTORY   prefix: sch_
═══════════════════════════════════════════════════════════════ */
const SCH_BASE = <?= json_encode($_sch_api) ?>;
const SCH_API  = SCH_BASE + '/statement-of-changes/print-log';
let sch_timer = null;

const $sch = id => document.getElementById(id);

function sch_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function sch_boot() {
    $sch('sch-refresh')?.addEventListener('click', sch_load);
    $sch('sch-filter-fy')?.addEventListener('change', sch_load);
    $sch('sch-filter-search')?.addEventListener('input', () => { clearTimeout(sch_timer); sch_timer = setTimeout(sch_load, 300); });
    $sch('sch-filter-status')?.addEventListener('change', sch_load);
    $sch('sch-x-close')?.addEventListener('click', sch_closeModal);
    $sch('sch-overlay')?.addEventListener('click', e => { if (e.target === $sch('sch-overlay')) sch_closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') sch_closeModal(); });
    sch_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sch_boot);
else sch_boot();

async function sch_load() {
    sch_hideError();
    const tbody = $sch('sch-tbody');
    tbody.innerHTML = `<tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    const params = new URLSearchParams({ report_type: 'SC', limit: '200' });
    const fy = $sch('sch-filter-fy').value;
    const search = $sch('sch-filter-search').value.trim();
    const approval = $sch('sch-filter-status').value || 'approved';
    if (fy) params.set('fiscal_year', fy);
    if (search) params.set('search', search);
    params.set('approval', approval);
    try {
        const res = await sch_authFetch(`${SCH_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load print history.');
        sch_fillYears(json.data || []);
        sch_render(json.data || []);
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load print history.</span></div></td></tr>`;
        sch_showError(e.message);
    }
}

/* Seed the Fiscal Year filter from the years present in the log (only once, keeping the current choice). */
function sch_fillYears(rows) {
    const sel = $sch('sch-filter-fy');
    if (sel.options.length > 1) return;
    const years = [...new Set(rows.map(r => r.fiscal_year).filter(Boolean))].sort((a, b) => b - a);
    sel.innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
}

const SCH_STAGE_NEXT = { DRAFT: 'prepare', PREPARED: 'review', REVIEWED: 'certify' };
const SCH_STAGE_NEXT_LABEL = { DRAFT: 'Prepare', PREPARED: 'Review', REVIEWED: 'Certify (Approve)' };

function sch_render(rows) {
    const tbody = $sch('sch-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No prints recorded yet.</span></div></td></tr>`;
        return;
    }
    const period = r => (r.period_from || r.period_to) ? `${sch_date(r.period_from) || '…'} – ${sch_date(r.period_to) || '…'}` : '—';
    tbody.innerHTML = rows.map(r => {
        const a = r.approval || {};
        const status = a.status || 'DRAFT';
        const signOff = ['prepared', 'reviewed', 'certified']
            .filter(k => a[k])
            .map(k => `${k[0].toUpperCase() + k.slice(1)} by ${a[k].name}${a[k].position ? ' (' + a[k].position + ')' : ''} on ${sch_datetime(a[k].at)}`)
            .join(' · ');
        const badge = `<span class="nha-bdg" style="background:${a.color || '#6B7280'}22;color:${a.color || '#6B7280'};" title="${sch_esc(signOff)}">${sch_esc(status[0] + status.slice(1).toLowerCase())}</span>`;
        const nextAction = SCH_STAGE_NEXT[status];
        const canNext = nextAction === 'prepare' ? a.can_prepare : nextAction === 'review' ? a.can_review : nextAction === 'certify' ? a.can_certify : false;
        let actionBtn = '';
        if (nextAction && canNext) {
            actionBtn = `<button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="sch_workflow(${r.print_log_id},'${nextAction}')">${SCH_STAGE_NEXT_LABEL[status]}</button>`;
        }
        const returnBtn = (status !== 'DRAFT' && a.can_return)
            ? `<button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="sch_workflow(${r.print_log_id},'return')">Return to Draft</button>`
            : '';
        return `
        <tr>
            <td style="white-space:nowrap;">${sch_datetime(r.printed_at)}</td>
            <td>${sch_esc(r.printed_by_name || '—')}</td>
            <td class="text-center">${sch_esc(r.fiscal_year || '—')}</td>
            <td style="white-space:nowrap;">${sch_esc(period(r))}</td>
            <td class="text-center">
                <span class="nha-bdg ${r.action === 'download' ? 'nha-bdg-gray' : 'nha-bdg-green'}">${r.action === 'download' ? 'Download' : 'Print'}</span>
                <small style="color:#888;">${(r.format || '').toUpperCase()}</small>
            </td>
            <td class="text-center" style="white-space:nowrap;">${badge}<br>${actionBtn}${returnBtn}</td>
            <td class="text-end" style="white-space:nowrap;">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="sch_viewCopy(${r.print_log_id})">View printed copy</button>
                <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="sch_checkChanges(${r.print_log_id})">Check for changes</button>
            </td>
        </tr>`;
    }).join('');
}

/* Move a print through the approval chain: prepare | review | certify | return. Re-loads the grid so
   a row that just got Certified appears/disappears per the current Status filter. */
async function sch_workflow(id, action) {
    sch_hideError();
    try {
        const res = await sch_authFetch(`${SCH_API}/${id}/${action}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{}' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not update this print.');
        sch_load();
    } catch (e) { sch_showError(e.message); }
}

/* Re-open the Statement of Changes for the filters this copy was printed with, in verify mode (?verifyLog=ID). */
async function sch_checkChanges(id) {
    try {
        const res = await sch_authFetch(`${SCH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not open this copy.');
        const r = json.data;
        const p = new URLSearchParams({ verifyLog: String(id) });
        if (r.fiscal_year) p.set('fiscal_yr', r.fiscal_year);
        if (r.book_id)     p.set('book_id', r.book_id);
        if (r.period_from) p.set('period_from', r.period_from);
        if (r.period_to)   p.set('period_to', r.period_to);
        window.location.href = 'StatementOfChangesPage?' + p.toString();
    } catch (e) {
        sch_showError(e.message);
    }
}

/* Show the exact figures that were printed (the stored snapshot), read-only. */
async function sch_viewCopy(id) {
    sch_hideError();
    try {
        const res = await sch_authFetch(`${SCH_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load this copy.');
        const r = json.data, snap = r.snapshot || {};
        $sch('sch-x-title').textContent = r.report_title || 'Printed copy';
        $sch('sch-x-meta').textContent = `Printed by ${r.printed_by_name || '—'} on ${sch_datetime(r.printed_at)}`
            + ` · ${(r.format || '').toUpperCase()} · ${r.action === 'download' ? 'Download' : 'Print'}`;

        const cols = snap.columns || [];
        const head = `<thead><tr>${cols.map((c, i) => `<th class="${i === 0 ? '' : 'text-end'}">${sch_esc(c)}</th>`).join('')}</tr></thead>`;
        const body = (snap.rows || []).map(row => {
            const kind = row.kind || 'account';
            if (kind === 'major') return `<tr class="fims-report-table-major-row"><td colspan="${cols.length}">${sch_esc(row.title)}</td></tr>`;
            const cls = kind === 'grand' ? 'fims-report-table-grand-row'
                      : kind === 'subtotal' ? 'fims-report-table-subtotal-row'
                      : kind === 'group' ? 'fims-report-table-group-row'
                      : kind === 'subgroup' ? 'fims-report-table-subgroup-row' : 'fims-report-table-row';
            const cells = (row.values || []).map(v => `<td class="text-end nha-mono fims-report-table-num">${sch_amt(v)}</td>`).join('');
            return `<tr class="${cls}"><td>${sch_esc(row.title)}</td>${cells}</tr>`;
        }).join('');
        $sch('sch-x-table').innerHTML = head + `<tbody>${body}</tbody>`;
        $sch('sch-overlay').classList.add('open');
    } catch (e) {
        sch_showError(e.message);
    }
}

function sch_closeModal() { $sch('sch-overlay').classList.remove('open'); }

/* ── Formatters ────────────────────────────────────────────── */
function sch_amt(v) {
    if (v === null || v === undefined || v === '') return '';
    if (typeof v === 'string') return sch_esc(v);
    const n = Number(v);
    if (Math.abs(n) < 0.005) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function sch_date(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : ''; }
function sch_datetime(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH') : '—'; }
function sch_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function sch_showError(msg) { $sch('sch-error').style.display = 'flex'; $sch('sch-error-msg').textContent = msg; }
function sch_hideError()    { $sch('sch-error').style.display = 'none'; }
</script>
