<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Trial Balance — total debit/credit per account, as of whatever has been posted so far
// (fims.v_trial_balance, over fims.general_ledger), laid out like the standard NGAS/COA Trial
// Balance report: a centered title block, then accounts grouped under a bold major classification
// header (Assets/Liabilities/Equity/Revenue/Expenses) and a bold account-group sub-header (e.g.
// "Cash and Cash Equivalents") — both resolved from chart_of_accounts.parent_account_id, see
// GeneralLedgerService::attachAccountGroups(). Read-only — see GeneralLedgerService.php and
// system_docs/ERD/README.md §2.8. Separate module from Journals (chronological register),
// General Ledger (per-account ledger card) and Subsidiary Ledger (per-SL-code ledger card).
$_tb_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_tb_api = preg_match('~/api$~', $_tb_api) ? $_tb_api : $_tb_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />


<style>
    /* The page uses the financial statement kit of _shared/css/nha-fims.css (nha-fs-*, nha-pop*, nha-xp-*) and the
       report table (fims-report-table*). Only this page's Excel preview differs: a wider sheet, a fixed row-number
       column, and amounts that may wrap (the kit keeps them on one line). */
    #tb-root table.nha-xp-xl { min-width: 760px; }
    #tb-root table.nha-xp-xl td.rn { width: 34px; }
    #tb-root table.nha-xp-xl td.n { white-space: normal; }

    /* Accounting-cycle stage selector — a segmented control (Pre-Closing · Adjusted · Post-Closing). */
    #tb-root .tb-seg { display: inline-flex; border: 1px solid #cbd5e1; border-radius: 7px; overflow: hidden; }
    #tb-root .tb-seg-btn { border: 0; border-left: 1px solid #cbd5e1; background: #fff; color: #475569;
        font: inherit; font-size: 13px; line-height: 1; padding: 8px 14px; cursor: pointer; white-space: nowrap; }
    #tb-root .tb-seg-btn:first-child { border-left: 0; }
    #tb-root .tb-seg-btn:hover { background: #f1f5f9; }
    #tb-root .tb-seg-btn.is-active { background: #1e3a8a; color: #fff; font-weight: 600; }
    #tb-root .tb-seg-btn.is-active:hover { background: #1e3a8a; }
    #tb-root .tb-stage-note { margin: 8px 0 0; font-size: 12px; color: #64748b; }

    /* Period Covered — two fixed-width date inputs + a dash (same shape as the Journals page). */
    #tb-root .nha-filter-group.tb-filter-period { flex: 0 0 auto; min-width: 0; }
    #tb-root .tb-period { display: flex; align-items: center; gap: 6px; }
    #tb-root .tb-period input[type="date"] { width: 140px; flex: 0 0 auto; }
    #tb-root .tb-period-dash { color: #62657E; }
    /* Print button pushed to the right end of the filter row. */
    #tb-root .nha-filter-group.tb-filter-print { margin-left: auto; align-self: flex-end; }
    #tb-root .tb-closing-link { display: inline-block; margin-left: 8px; font-weight: 600; color: #1e3a8a; text-decoration: none; white-space: nowrap; }
    #tb-root .tb-closing-link:hover { text-decoration: underline; }
</style>

<div id="tb-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h7"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Trial Balance</h1>
            <p class="app-page-subtitle">The total debit and credit posted to every account, grouped under its major classification
                (Assets, Liabilities, Equity, Revenue, Expenses) — a snapshot of all General Ledger balances as of today.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="tb-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="tb-export" type="button" class="nha-btn-hdr" title="Print or export the Trial Balance — PDF or Excel" aria-haspopup="true" aria-expanded="false">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                Print / Export &#9662;
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="tb-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="tb-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="tb-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="tb-x-title">Trial Balance</h3>
                <button type="button" class="nha-modal-close" id="tb-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="tb-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="tb-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="tb-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="tb-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="tb-x-frame" title="Trial Balance PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="tb-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="tb-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- Error banner -->
    <div id="tb-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="tb-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Stage</label>
                <!-- The three points of the accounting cycle a Trial Balance is prepared at. The server folds in more
                     JEV classifications at each stage (see GeneralLedgerService::fetchTrialBalance $stage). -->
                <div id="tb-stage" class="tb-seg" role="tablist" aria-label="Trial balance stage">
                    <button type="button" class="tb-seg-btn" data-stage="preclosing"  role="tab">Pre-Closing</button>
                    <button type="button" class="tb-seg-btn" data-stage="adjusted"     role="tab">Adjusted</button>
                    <button type="button" class="tb-seg-btn is-active" data-stage="postclosing" role="tab">Post-Closing</button>
                </div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <select id="tb-filter-fy" class="nha-filter-select">
                    <option value="">All Years</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Book</label>
                <select id="tb-filter-book" class="nha-filter-select">
                    <option value="">All Books</option>
                </select>
            </div>
            <!-- Period Covered — narrows the posted GL activity to postings dated within this range
                 (GeneralLedgerService::fetchTrialBalance $fromDate/$toDate). Opening balances are always kept. -->
            <div class="nha-filter-group tb-filter-period">
                <label class="nha-filter-label">Period Covered</label>
                <div class="tb-period">
                    <input type="date" id="tb-filter-from" class="nha-filter-select" title="From date">
                    <span class="tb-period-dash">–</span>
                    <input type="date" id="tb-filter-to" class="nha-filter-select" title="To date">
                </div>
            </div>
            <div class="nha-filter-group" hidden>
                <label class="nha-filter-label">Status</label>
                <span id="tb-badge" class="nha-bdg nha-bdg-gray">—</span>
            </div>
            <div class="nha-filter-group tb-filter-print">
                <button type="button" class="nha-btn" id="tb-print-btn" title="Print the Trial Balance for the current filters">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                    Print
                </button>
            </div>
        </div>
        <p id="tb-stage-note" class="tb-stage-note"></p>
    </div>

    <!-- ── REPORT TITLE (shown only on print) ────────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-title-lg nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div><span id="tb-report-stage"></span>TRIAL BALANCE<span id="tb-report-book"></span></div>
                <div>MAIN OFFICE</div>
                <div class="nha-fs-title-sub"><span id="tb-report-date">—</span></div>
            </td>
            <td class="nha-fs-lh-r">
                <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="Pambansang Pabahay" class="nha-fs-lh-seal">
                <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="Bagong Pilipinas" class="nha-fs-lh-seal">
            </td>
        </tr></table>
    </div>

    <!-- ── OPENING BALANCE NOTE (screen only) — the Opening Balance JEVs these figures include ── -->

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr>
                        <th>Accounts</th>
                        <th>Acct. Code</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Credit</th>
                    </tr>
                </thead>
                <tbody id="tb-tbody">
                    <tr><td colspan="4"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
                <tfoot>
                    <tr class="fims-report-table-total-row">
                        <td colspan="2">Total</td>
                        <td class="text-end nha-mono fims-report-table-num" id="tb-total-debit">₱ 0.00</td>
                        <td class="text-end nha-mono fims-report-table-num" id="tb-total-credit">₱ 0.00</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- ── CERTIFICATION (shown only on print) ───────────── -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <p>I HEREBY CERTIFY that the trial balance is a true and complete statement of all
            accounts as shown in the ledger prepared and presented in conformity with International Public Sector
            Accounting Standards (IPSAS).</p>
        <div class="nha-fs-cert-sig">
            <div class="nha-fs-cert-line">Signature Over Printed Name</div>
            <div>Head of Accounting Department</div>
        </div>
    </div>

</div><!-- /#tb-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   TRIAL BALANCE   prefix: tb_
═══════════════════════════════════════════════════════════════ */

const TB_BASE = <?= json_encode($_tb_api) ?>;
const TB_API  = TB_BASE + '/general_ledger';
const TB_FY_API = TB_BASE + '/fiscal_year/all';
const TB_BOOK_API = TB_BASE + '/books/all';
let tb_books = []; // [{book_id, name}] — kept around to label the report title
let tb_stage = 'postclosing'; // accounting-cycle stage: 'preclosing' | 'adjusted' | 'postclosing' (default)

// Stage → the title label and the one-line explanation shown under the filters.
const TB_STAGES = {
    preclosing:  { label: 'Pre-Closing',  note: 'Unadjusted — opening balances and regular postings only, before any adjusting or closing entries.' },
    adjusted:    { label: 'Adjusted',     note: 'After adjusting entries (accruals, depreciation, prepayments), but before the year-end closing entries.' },
    postclosing: { label: 'Post-Closing', note: 'After the year-end closing entries — nominal income and expense accounts are closed out, leaving the real accounts.' },
};

const $tb = id => document.getElementById(id);

function tb_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

async function tb_boot() {
    await Promise.all([tb_loadFiscalYears(), tb_loadBooks()]);
    tb_applyUrlParams();   // deep links (e.g. the "Books closed" notification) scope the page: stage, fiscal_yr, book_id
    tb_bindEvents();
    tb_load();
}

/* Honour stage / fiscal_yr / book_id from the URL so a link can open the page on an exact scope + stage —
   used by the Closing Balance "Books closed" notification (TrialBalancePage?stage=postclosing&fiscal_yr=…&book_id=…). */
function tb_applyUrlParams() {
    const q = new URLSearchParams(location.search);
    const stage = q.get('stage');
    if (stage && TB_STAGES[stage]) {
        tb_stage = stage;
        $tb('tb-stage')?.querySelectorAll('.tb-seg-btn').forEach(b => b.classList.toggle('is-active', b.dataset.stage === stage));
    }
    const fy = q.get('fiscal_yr');
    if (fy && [...$tb('tb-filter-fy').options].some(o => o.value === fy)) $tb('tb-filter-fy').value = fy;
    const book = q.get('book_id');
    if (book && [...$tb('tb-filter-book').options].some(o => o.value === book)) $tb('tb-filter-book').value = book;
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', tb_boot);
else tb_boot();

function tb_bindEvents() {
    $tb('tb-refresh')?.addEventListener('click', tb_load);
    $tb('tb-filter-fy')?.addEventListener('change', tb_load);
    $tb('tb-filter-book')?.addEventListener('change', tb_load);
    $tb('tb-filter-from')?.addEventListener('change', tb_load);
    $tb('tb-filter-to')?.addEventListener('change', tb_load);
    // Print button in the filter bar → the same PDF preview the header's Print / Export → PDF opens.
    $tb('tb-print-btn')?.addEventListener('click', () => tb_openExport('pdf'));

    // Stage segmented control: Pre-Closing · Adjusted · Post-Closing
    $tb('tb-stage')?.addEventListener('click', e => {
        const btn = e.target.closest('.tb-seg-btn');
        if (!btn || btn.dataset.stage === tb_stage) return;
        tb_stage = btn.dataset.stage;
        $tb('tb-stage').querySelectorAll('.tb-seg-btn').forEach(b => b.classList.toggle('is-active', b === btn));
        tb_load();
    });
    tb_renderStageNote();

    // Print / Export: the header button's menu (PDF | Excel) → the preview modal
    $tb('tb-export')?.addEventListener('click', e => { e.stopPropagation(); tb_toggleMenu($tb('tb-export-menu').style.display === 'none'); });
    $tb('tb-export-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        tb_toggleMenu(false);
        tb_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => tb_toggleMenu(false));
    window.addEventListener('scroll', () => tb_toggleMenu(false), true);
    window.addEventListener('resize', () => tb_toggleMenu(false));
    $tb('tb-x-close')?.addEventListener('click', tb_closeExport);
    $tb('tb-overlay')?.addEventListener('click', e => { if (e.target === $tb('tb-overlay')) tb_closeExport(); });
    $tb('tb-x-print')?.addEventListener('click', tb_printPdf);
    $tb('tb-x-download')?.addEventListener('click', tb_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $tb('tb-overlay').classList.contains('open')) { e.preventDefault(); tb_closeExport(); }
    });
}

/* Fiscal years come from fims.fiscal_year via GET /fiscal_year/all → {success, data:[{fiscal_yr}]}. */
async function tb_loadFiscalYears() {
    const sel = $tb('tb-filter-fy');
    try {
        const res  = await tb_authFetch(TB_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        sel.innerHTML = '<option value="">All Years</option>' +
            (json.data ?? []).map(r => `<option value="${tb_esc(r.fiscal_yr)}">${tb_esc(r.fiscal_yr)}</option>`).join('');
        // Default to the current year; if it has no fiscal_year row, fall back to the latest one available.
        const years = (json.data ?? []).map(r => String(r.fiscal_yr));
        const cur = String(new Date().getFullYear());
        const pick = years.includes(cur) ? cur : (years.slice().sort().pop() || '');
        if (pick) sel.value = pick;
    } catch (e) {
        tb_showError('Fiscal years: ' + e.message);
    }
}

/* Books come from fims.books via GET /books/all → {success, data:[{book_id, code, name}]}. */
async function tb_loadBooks() {
    const sel = $tb('tb-filter-book');
    try {
        const res  = await tb_authFetch(TB_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        tb_books = json.data ?? [];
        sel.innerHTML = '<option value="">All Books</option>' +
            tb_books.map(r => `<option value="${tb_esc(r.book_id)}">${tb_esc(r.name)}</option>`).join('');
    } catch (e) {
        tb_showError('Books: ' + e.message);
    }
}

/* ── Load ──────────────────────────────────────────────────── */
async function tb_load() {
    window.PagePreloader?.show();
    tb_hideError();
    try {
        const fy   = $tb('tb-filter-fy').value;
        const book = $tb('tb-filter-book').value;
        const from = $tb('tb-filter-from').value, to = $tb('tb-filter-to').value;
        const params = new URLSearchParams();
        if (fy) params.set('fiscal_yr', fy);
        if (book) params.set('book_id', book);
        params.set('stage', tb_stage);
        if (from) params.set('from_date', from);
        if (to) params.set('to_date', to);

        const res  = await tb_authFetch(`${TB_API}/trial-balance?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Trial Balance.');

        tb_renderDate(fy);
        tb_renderBookLabel(book);
        tb_renderStageNote();
        tb_render(json);
    } catch (e) {
        tb_render({ data: [], total_debit: 0, total_credit: 0, balanced: true });
        tb_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* The report's date line. With a Period Covered it reads the range ("For the period … to …" / "As of …" /
   "From …"); otherwise "As of December 31, {fiscal_yr}" for one year, or today's date for all-years. */
function tb_renderDate(fiscalYr) {
    const from = $tb('tb-filter-from').value, to = $tb('tb-filter-to').value;
    const fmt = s => new Date(s + 'T00:00:00').toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' });
    let text;
    if (from && to)      text = `For the period ${fmt(from)} to ${fmt(to)}`;
    else if (to)         text = `As of ${fmt(to)}`;
    else if (from)       text = `From ${fmt(from)}`;
    else {
        const d = fiscalYr ? new Date(Number(fiscalYr), 11, 31) : new Date();
        text = d.toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' });
    }
    $tb('tb-report-date').textContent = text;
}

/* "TRIAL BALANCE — CISFA" when one book is picked; plain "TRIAL BALANCE" for all books combined. */
function tb_renderBookLabel(bookId) {
    const book = tb_books.find(b => String(b.book_id) === String(bookId));
    $tb('tb-report-book').textContent = book ? ` — ${book.name}` : '';
}

/* The selected stage: a one-line explanation under the filters, and the "POST-CLOSING " prefix on the printed title.
   On Post-Closing it also links to the Closing Balance Entry page — the tool that actually posts the year-end
   CLOSING JEV this stage reflects (ClosingBalanceService; its JEV is jev_classification 'CLOSING', which is exactly
   what this stage folds in). The link carries the current Fiscal Year / Book so that page opens on the same scope. */
function tb_renderStageNote() {
    const s = TB_STAGES[tb_stage] || TB_STAGES.postclosing;
    const note = $tb('tb-stage-note');
    if (note) {
        let html = tb_esc(s.note);
        if (tb_stage === 'postclosing') {
            const p = new URLSearchParams();
            const fy = $tb('tb-filter-fy').value, book = $tb('tb-filter-book').value;
            if (fy) p.set('fiscal_yr', fy);
            if (book) p.set('book_id', book);
            const qs = p.toString();
            html += ` <a href="ClosingBalancePage${qs ? '?' + qs : ''}" class="tb-closing-link">Open Closing Balance Entry →</a>`;
        }
        note.innerHTML = html;
    }
    $tb('tb-report-stage').textContent = s.label.toUpperCase() + ' ';
}

/* The stage label for file names / titles: "Pre-Closing" → "Pre-Closing". */
function tb_stageLabel() { return (TB_STAGES[tb_stage] || TB_STAGES.postclosing).label; }

/* ── Table ─────────────────────────────────────────────────── */
let tb_last = { data: [], total_debit: 0, total_credit: 0 }; // last rendered result, reused by the Excel export

function tb_render(json) {
    tb_last = json;
    const rows  = json.data ?? [];
    const tbody = $tb('tb-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="4"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet.</span></div></td></tr>';
    } else {
        let lastMajor = null, lastGroup = null;
        tbody.innerHTML = rows.map(r => {
            let header = '';
            if (r.major_group !== lastMajor) {
                header += `<tr class="fims-report-table-major-row"><td colspan="4">${tb_esc(r.major_group)}</td></tr>`;
                lastGroup = null; // a new major group always restarts its own sub-groups
            }
            // Account-group sub-headers (e.g. "Financial Liabilities") are intentionally not shown — postable accounts only.
            lastMajor = r.major_group;
            lastGroup = r.account_group;

            const contra = /^(Accumulated Depreciation|Allowance for Impairment)/i.test(String(r.account_title || ''));
            // An account with a balance links to its General Ledger (same Fiscal year / Book), whose first line is
            // the Opening Balance JEV.
            const hasBal = Number(r.total_debit) || Number(r.total_credit);
            const title = tb_esc(r.account_title) || '—';
            return header + `<tr class="fims-report-table-row${contra ? ' fims-report-table-contra-row' : ''}">
                <td>${hasBal ? `<a href="${tb_esc(tb_glUrl(r))}" title="Open this account's General Ledger" style="color:inherit;text-decoration:underline dotted;">${title}</a>` : title}</td>
                <td class="nha-mono fims-report-table-num">${tb_esc(r.account_code)}</td>
                <td class="text-end nha-mono fims-report-table-num">${tb_pesoOrDash(r.total_debit)}</td>
                <td class="text-end nha-mono fims-report-table-num">${tb_pesoOrDash(r.total_credit)}</td>
            </tr>`;
        }).join('');
    }
    $tb('tb-total-debit').textContent  = tb_peso(json.total_debit);
    $tb('tb-total-credit').textContent = tb_peso(json.total_credit);
}

/* The General Ledger page for one account, on this page's Fiscal year / Book (general-ledger-page.php reads these). */
function tb_glUrl(r) {
    const p = new URLSearchParams({ account_code: r.account_code, account_title: r.account_title || '' });
    const fy = $tb('tb-filter-fy').value, book = $tb('tb-filter-book').value;
    if (fy) p.set('fiscal_yr', fy);
    if (book) p.set('book_id', book);
    return 'GeneralLedgerPage?' + p;
}

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/tb → PrintService 'TB', Dompdf, like the other printed forms); the preview IS that
           PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from the rows on screen (tb_buildWorkbook); the preview imitates that sheet. */
const TB_PRINT_API = TB_BASE + '/print/tb';
const tb_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function tb_toggleMenu(open) {
    const menu = $tb('tb-export-menu'), btn = $tb('tb-export');
    if (!menu || !btn) return;
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: Trial-Balance_<stage>_<year | all-years> (the PDF keeps the server's own name). */
function tb_fileStem() { return 'Trial-Balance_' + tb_stageLabel() + '_' + ($tb('tb-filter-fy').value || 'all-years'); }

/* What the server prints: the rows the page loaded + the title block's labels. */
function tb_printPayload() {
    const book = tb_books.find(b => String(b.book_id) === String($tb('tb-filter-book').value));
    return {
        fiscal_yr: $tb('tb-filter-fy').value,
        as_of: $tb('tb-report-date').textContent,
        book_name: book ? book.name : '',
        stage_label: tb_stageLabel().toUpperCase(),
        rows: (tb_last.data ?? []).map(r => ({
            major_group: r.major_group, account_group: '', account_group_code: '',
            account_title: r.account_title, account_code: r.account_code, total_debit: r.total_debit, total_credit: r.total_credit,
        })),
    };
}

function tb_xState(msg, err) {
    $tb('tb-x-msg').hidden = !msg;
    if (msg) $tb('tb-x-msg').textContent = msg;
    $tb('tb-x-err').hidden = !err;
    if (err) $tb('tb-x-err').textContent = err;
}
function tb_xReady(on) {
    $tb('tb-x-print').disabled = $tb('tb-x-download').disabled = !on;
}
function tb_releaseFile() {
    if (tb_x.url) URL.revokeObjectURL(tb_x.url);
    tb_x.url = null; tb_x.file = null;
}

async function tb_openExport(format) {
    if (!(tb_last.data ?? []).length) { tb_showError('Nothing to export — no postings yet.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { tb_showError('Excel library failed to load. Check your internet connection and reload.'); return; }
    tb_hideError();

    const my = ++tb_x.seq;
    tb_releaseFile();
    tb_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = tb_x.format === 'pdf';
    $tb('tb-x-title').textContent = 'Trial Balance — ' + (pdf ? 'PDF' : 'Excel');
    $tb('tb-x-info').textContent = tb_stageLabel() + ' · ' + $tb('tb-report-date').textContent + ($tb('tb-report-book').textContent || '');
    $tb('tb-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $tb('tb-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    tb_xReady(false);
    $tb('tb-x-frame').hidden = true; $tb('tb-x-frame').removeAttribute('src');
    $tb('tb-x-sheet').hidden = true;
    tb_xState('Loading preview…', '');
    $tb('tb-overlay').classList.add('open');

    try {
        if (pdf) await tb_loadPdf(my); else await tb_loadExcel(my);
    } catch (e) {
        if (my !== tb_x.seq) return;                       // closed or reopened while loading
        tb_xState('The preview could not be loaded.', e.message);
    }
}

function tb_closeExport() {
    tb_x.seq++;
    $tb('tb-overlay').classList.remove('open');
    $tb('tb-x-frame').hidden = true; $tb('tb-x-frame').removeAttribute('src');
    $tb('tb-x-sheet').innerHTML = '';
    tb_releaseFile();
}

async function tb_loadPdf(my) {
    const res  = await tb_authFetch(TB_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(tb_printPayload(), { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== tb_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    tb_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (tb_fileStem() + '.pdf') };
    tb_x.url  = URL.createObjectURL(tb_x.file.blob);

    $tb('tb-x-frame').src = tb_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $tb('tb-x-frame').hidden = false;
    tb_xState('', '');
    tb_xReady(true);
}

async function tb_loadExcel(my) {
    const buf = await tb_buildWorkbook().xlsx.writeBuffer();
    if (my !== tb_x.seq) return;
    tb_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: tb_fileStem() + '.xlsx' };
    $tb('tb-x-sheet').innerHTML = tb_excelPreviewHtml();
    $tb('tb-x-sheet').hidden = false;
    tb_xState('', '');
    tb_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function tb_printPdf() {
    const frame = $tb('tb-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (tb_x.url) window.open(tb_x.url, '_blank');
    }
}

function tb_downloadFile() {
    if (!tb_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(tb_x.file.blob);
    a.href = url;
    a.download = tb_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* The Excel preview: the sheet tb_buildWorkbook() writes (same rows, same order), drawn as a spreadsheet — keep the two in step. */
function tb_excelPreviewHtml() {
    const rows = tb_last.data ?? [];
    const num = v => {
        v = Number(v || 0);
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const out = [];
    let n = 0;
    const row = (cells, trStyle = '') => { n++; out.push(`<tr style="${trStyle}"><td class="rn">${n}</td>${cells}</tr>`); };
    const merged = (text, style = '') => row(`<td colspan="4" style="${style}">${tb_esc(text)}</td>`);

    const bookSel = tb_books.find(b => String(b.book_id) === String($tb('tb-filter-book').value));
    merged('NATIONAL HOUSING AUTHORITY', 'text-align:center;font-weight:700;');
    if (bookSel) merged(String(bookSel.name).toUpperCase(), 'text-align:center;font-weight:700;');
    merged(tb_stageLabel().toUpperCase() + ' TRIAL BALANCE', 'text-align:center;font-weight:700;');
    merged($tb('tb-report-date').textContent, 'text-align:center;font-weight:700;');
    row('<td></td><td></td><td></td><td></td>');
    const hd = 'font-weight:700;text-align:center;vertical-align:middle;border:1px solid #000;border-left:2px solid #000;';
    n++; out.push(`<tr><td class="rn">${n}</td><td rowspan="2" style="${hd}border-top:2px solid #000;">ACCOUNT</td><td rowspan="2" style="${hd}border-top:2px solid #000;">ACCOUNT CODE</td><td colspan="2" style="${hd}border-top:2px solid #000;border-right:2px solid #000;">BALANCES</td></tr>`);
    n++; out.push(`<tr><td class="rn">${n}</td><td style="${hd}border-bottom:2px solid #000;">DEBIT</td><td style="${hd}border-bottom:2px solid #000;border-right:2px solid #000;">CREDIT</td></tr>`);

    let lastMajor = null, lastGroup = null;
    rows.forEach(r => {
        if (r.major_group !== lastMajor) {
            merged(r.major_group, 'font-weight:700;');
            lastGroup = null;
        }
        lastMajor = r.major_group;
        lastGroup = r.account_group;
        row(`<td style="padding-left:40px;">${tb_esc(r.account_title) || '—'}</td><td style="text-align:center;">${tb_esc(r.account_code ?? '')}</td><td class="n">${num(r.total_debit)}</td><td class="n">${num(r.total_credit)}</td>`);
    });

    const tot = 'font-weight:700;border-top:1px solid #000;border-bottom:3px double #000;';
    row(`<td colspan="2" style="${tot}">Total</td><td class="n" style="${tot}">${num(tb_last.total_debit)}</td><td class="n" style="${tot}">${num(tb_last.total_credit)}</td>`);
    row('<td></td><td></td><td></td><td></td>');
    merged('I HEREBY CERTIFY that the trial balance is a true and complete statement of all accounts as shown in the ledger prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).', 'height:48px;vertical-align:top;white-space:normal;');
    row('<td></td><td></td><td></td><td></td>');
    row('<td></td><td></td><td></td><td></td>');
    row('<td style="border-top:1px solid #000;text-align:center;">Signature Over Printed Name</td><td></td><td></td><td></td>');
    row('<td style="text-align:center;">Head of Accounting Department</td><td></td><td></td><td></td>');

    return `<table class="nha-xp-xl"><colgroup><col style="width:34px"><col style="width:380px"><col style="width:120px"><col style="width:140px"><col style="width:140px"></colgroup>`
        + `<thead><tr><th></th><th>A</th><th>B</th><th>C</th><th>D</th></tr></thead><tbody>${out.join('')}</tbody></table>`;
}

/* ── Excel workbook ────────────────────────────────────────── */
/* Mirrors the on-screen/print layout: title block, then Major group → account group → accounts, then Total + certification. */
function tb_buildWorkbook() {
    const rows = tb_last.data ?? [];

    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Trial Balance', {
        pageSetup: { paperSize: 9, orientation: 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    ws.columns = [{ width: 58 }, { width: 18 }, { width: 22 }, { width: 22 }];
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin' };

    const title = (text, bold = true) => {
        const r = ws.addRow([text]);
        ws.mergeCells(r.number, 1, r.number, 4);
        r.getCell(1).alignment = { horizontal: 'center' };
        r.getCell(1).font = { bold, size: 11 };
    };
    // Per book: NHA / <selected book> / TRIAL BALANCE / date. "All Books" has no book line.
    const bookSel = tb_books.find(b => String(b.book_id) === String($tb('tb-filter-book').value));
    title('NATIONAL HOUSING AUTHORITY');
    if (bookSel) title(String(bookSel.name).toUpperCase());
    title(tb_stageLabel().toUpperCase() + ' TRIAL BALANCE');
    title($tb('tb-report-date').textContent);
    ws.addRow([]);

    // Two-row header: ACCOUNT / ACCOUNT CODE span both rows, BALANCES spans DEBIT + CREDIT. Plain white, thick outer border.
    const med = { style: 'medium' };
    const h1 = ws.addRow(['ACCOUNT', 'ACCOUNT CODE', 'BALANCES', '']);
    const h2 = ws.addRow(['', '', 'DEBIT', 'CREDIT']);
    ws.mergeCells(h1.number, 1, h2.number, 1);
    ws.mergeCells(h1.number, 2, h2.number, 2);
    ws.mergeCells(h1.number, 3, h1.number, 4);
    [h1, h2].forEach(hr => [1, 2, 3, 4].forEach(i => {
        const c = hr.getCell(i);
        c.font = { bold: true };
        c.alignment = { horizontal: 'center', vertical: 'middle' };
        c.border = {
            top: hr === h1 ? med : thin, bottom: hr === h2 ? med : thin,
            left: (i === 1 || i === 2 || i === 3) ? med : thin, right: (i === 4) ? med : thin,
        };
    }));
    const head = h2;

    let lastMajor = null, lastGroup = null;
    rows.forEach(r => {
        if (r.major_group !== lastMajor) {
            const m = ws.addRow([r.major_group]);
            ws.mergeCells(m.number, 1, m.number, 4);
            m.getCell(1).font = { bold: true };
            lastGroup = null;
        }
        lastMajor = r.major_group;
        lastGroup = r.account_group;

        const row = ws.addRow([r.account_title || '—', r.account_code ?? '', Number(r.total_debit || 0), Number(r.total_credit || 0)]);
        row.getCell(1).alignment = { indent: 3 };
        row.getCell(2).alignment = { horizontal: 'center' };
        row.getCell(3).numFmt = NUM;
        row.getCell(4).numFmt = NUM;
    });

    const tot = ws.addRow(['Total', '', Number(tb_last.total_debit || 0), Number(tb_last.total_credit || 0)]);
    ws.mergeCells(tot.number, 1, tot.number, 2);
    tot.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: { style: 'double' } }; });
    tot.getCell(3).numFmt = NUM;
    tot.getCell(4).numFmt = NUM;

    ws.addRow([]);
    const cert = ws.addRow(['I HEREBY CERTIFY that the trial balance is a true and complete statement of all accounts as shown in the ledger prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).']);
    ws.mergeCells(cert.number, 1, cert.number, 4);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    ws.addRow([]);
    ws.addRow([]);
    const sig = ws.addRow(['Signature Over Printed Name']);
    sig.getCell(1).border = { top: thin };
    sig.getCell(1).alignment = { horizontal: 'center' };
    ws.addRow(['Head of Accounting Department']).getCell(1).alignment = { horizontal: 'center' };

    ws.views = [{ state: 'frozen', ySplit: head.number }];

    return wb;
}

/* ── Formatters ────────────────────────────────────────────── */
function tb_peso(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
/* An empty side of an account (balance method: one side per account) shows "-" instead of ₱ 0.00. */
function tb_pesoOrDash(v) {
    return Math.abs(Number(v || 0)) < 0.005 ? '-' : tb_peso(v);
}
function tb_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function tb_showError(msg) { $tb('tb-error').style.display = 'flex'; $tb('tb-error-msg').textContent = msg; }
function tb_hideError()    { $tb('tb-error').style.display = 'none'; }
</script>
