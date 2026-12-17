<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * special-program-fund-ledger-page.php — Special Program Fund Ledger (page SpecialProgramFundLedgerPage; API
 * app/routes/special_program_fund_ledger.php → SpecialProgramFundLedgerService). Read-only. A cash book per special program fund:
 *   Subsidy Fund (NG Subsidy)  receipts = the NCAs; the SAROs are memo rows (Allotment column, no effect on the balance)
 *   Trust Fund                 receipts = the ORs; the Trust Fund records are memo rows
 *   both                       disbursements = the RELEASED DVs that reach the fund through a SARO or their RFA / LAA's budget lines
 *                              (a DV split between funds shows its share). Standalone JEVs carry no fund and are not listed.
 * The rules are Status of Funds' (StatusOfFundService), so a year's receipts / disbursements / balance equal that page's figures.
 */
$_spf_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_spf_api = preg_match('~/api$~', $_spf_api) ? $_spf_api : $_spf_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />
<style>
/* page-only (everything else comes from nha-fims.css): the table width, the 2-line particulars, the memo amounts, the opening / totals rows */
#spf-root .spf-tbl { min-width: 1380px; }
#spf-root .spf-part { max-width: 320px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
#spf-root .spf-memo { color: var(--afims-text-muted, #62657E); font-style: italic; }
#spf-root .spf-neg { color: var(--red-txt, #B42318); }
#spf-root tr.spf-open td, #spf-root tr.spf-tot td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 600; }
</style>

<div id="spf-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Special Program Fund Ledger</h1>
            <p class="app-page-subtitle">Cash book of the Subsidy and Trust funds: receipts, disbursements and the running balance</p>
        </div>
        <div class="app-page-header-actions">
            <button id="spf-excel" type="button" class="nha-btn-hdr" title="Download this ledger as Excel">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Excel
            </button>
            <button id="spf-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-tabs no-print">
        <button type="button" class="nha-tab active" data-fund="SUBSIDY">Subsidy Fund (NG Subsidy)</button>
        <button type="button" class="nha-tab" data-fund="TRUST">Trust Fund</button>
    </div>

    <div class="nha-kpi-grid">
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Opening Balance</div><div class="nha-sc-val" id="spf-k-open">—</div>
        </div></div><p class="nha-kpi-sub" id="spf-k-open-sub">Before the period</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label" id="spf-k-in-label">Receipts</div><div class="nha-sc-val" id="spf-k-in">—</div>
        </div></div><p class="nha-kpi-sub" id="spf-k-in-sub">—</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Disbursements</div><div class="nha-sc-val" id="spf-k-out">—</div>
        </div></div><p class="nha-kpi-sub">Released DVs charged to the fund</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Closing Balance</div><div class="nha-sc-val" id="spf-k-close">—</div>
        </div></div><p class="nha-kpi-sub">Opening + receipts − disbursements</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label" id="spf-k-allot-label">Allotment</div><div class="nha-sc-val" id="spf-k-allot">—</div>
        </div></div><p class="nha-kpi-sub" id="spf-k-allot-sub">—</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="spf-f-fy">Fiscal Year</label>
                <select id="spf-f-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" id="spf-g-prog">
                <label class="nha-filter-label" for="spf-f-prog">Program</label>
                <select id="spf-f-prog" class="nha-filter-select"><option value="">All Programs</option></select>
            </div>
            <div class="nha-filter-group" id="spf-g-tf" hidden>
                <label class="nha-filter-label" for="spf-f-tf">Trust Fund</label>
                <select id="spf-f-tf" class="nha-filter-select"><option value="">All Trust Funds</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="spf-f-from">Date From</label>
                <input id="spf-f-from" type="date" class="nha-filter-input">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="spf-f-to">Date To</label>
                <input id="spf-f-to" type="date" class="nha-filter-input">
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="spf-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="spf-f-q" type="search" class="nha-filter-input" placeholder="SARO / NCA / OR / DV no., payee, particulars…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="spf-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl spf-tbl">
                <thead><tr>
                    <th>Date</th>
                    <th>Type</th>
                    <th>Reference</th>
                    <th>Program</th>
                    <th>Payee / Particulars</th>
                    <th class="text-right" title="Memo only: the authority (SARO / Trust Fund), not cash — no effect on the balance">Allotment</th>
                    <th class="text-right">Receipts</th>
                    <th class="text-right">Disbursements</th>
                    <th class="text-right">Balance</th>
                    <th>Entry / Payment</th>
                    <th class="text-center no-print">Actions</th>
                </tr></thead>
                <tbody id="spf-body"><tr><td colspan="11"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
                <tfoot id="spf-foot"></tfoot>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="spf-from">0</span>–<span id="spf-to">0</span></strong> of <strong><span id="spf-total">0</span></strong> entries</span>
            <div id="spf-pagination" class="nha-pag-btns"></div>
        </div>
        <p class="nha-tbl-note" id="spf-recon" hidden></p>
        <p class="nha-tbl-note" id="spf-note"></p>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   SPECIAL PROGRAM FUND LEDGER   prefix: spf_
═══════════════════════════════════════════════════════════════ */
const SPF_API = <?= json_encode($_spf_api) ?>;
const SPF_URL = {
    dv:    <?= json_encode(GetUrl('Voucher')) ?>,              // ?dv=<dv_id>
    jev:   <?= json_encode(GetUrl('JournalEntryVoucher')) ?>,  // ?view_jev=<jev_id>
    saro:  <?= json_encode(GetUrl('SaroRegistryPage')) ?>,
    trust: <?= json_encode(GetUrl('TrustFundsPage')) ?>,
};
const SPF_PAGE_SIZE = 25;
const $spf = id => document.getElementById(id);
const spf = { fund: 'SUBSIDY', rows: [], res: null, page: 1, seq: 0, timer: null, funds: {} };

// per fund: what its receipts and allotments are called, where its records open
const SPF_FUND = {
    SUBSIDY: { inLabel: 'Receipts (NCA)', inSub: 'Notices of Cash Allocation', allotLabel: 'Allotment (SARO)', recLink: 'saro', note:
        'Receipts are the NCAs (SARO / NCA Tracking). The SAROs are memo rows in the Allotment column: the authority to spend, not cash, so they do not move the balance. ' +
        'Disbursements are the released DVs a SARO points at, and the released DVs whose RFA / LAA drew on NG Support / NG Subsidy budget lines (a DV split between funds shows its share).' },
    TRUST: { inLabel: 'Receipts (OR)', inSub: 'Official Receipts', allotLabel: 'Trust Fund Amount', recLink: 'trust', note:
        'Receipts are the Official Receipts (Trust Funds page). The Trust Fund records are memo rows in the Allotment column. ' +
        'Disbursements are the released DVs whose RFA / LAA drew on Trust Fund budget lines (a DV split between funds shows its share).' },
};

const spf_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const SPF_DASH = '<span class="nha-text-muted">—</span>';
const spf_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const spf_peso = n => (Number(n) < 0 ? '−₱ ' : '₱ ') + spf_money(Math.abs(Number(n || 0)));
const spf_amt = n => Number(n) ? spf_money(n) : SPF_DASH;
const spf_bal = n => `<b class="${Number(n) < 0 ? 'spf-neg' : ''}">${Number(n) < 0 ? '(' + spf_money(-n) + ')' : spf_money(n)}</b>`;
const SPF_KIND = { ALLOTMENT: ['Allotment', 'gray'], RECEIPT: ['Receipt', 'green'], DISBURSEMENT: ['Disbursement', 'amber'] };

function spf_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
async function spf_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(SPF_API + '/' + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const spf_filters = () => ({
    fund: spf.fund, fiscal_year: $spf('spf-f-fy').value,
    program_code: spf.fund === 'SUBSIDY' ? $spf('spf-f-prog').value : '',
    trust_fund_id: spf.fund === 'TRUST' ? $spf('spf-f-tf').value : '',
    date_from: $spf('spf-f-from').value, date_to: $spf('spf-f-to').value, q: $spf('spf-f-q').value.trim(),
});

// ── filters ──
async function spf_loadFilters() {
    try {
        const d = (await spf_req('special-program-fund-ledger/filters')).data;
        $spf('spf-f-fy').insertAdjacentHTML('beforeend', d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join(''));
        if (d.fiscal_years.length) $spf('spf-f-fy').value = String(d.fiscal_years[0]);   // the latest year
        $spf('spf-f-prog').insertAdjacentHTML('beforeend', d.programs.map(p => `<option value="${spf_esc(p.code)}">${spf_esc(p.code)} ${spf_esc(p.name)}</option>`).join(''));
        $spf('spf-f-tf').insertAdjacentHTML('beforeend', d.trust_funds.map(t =>
            `<option value="${t.id}">${spf_esc(t.reference || '#' + t.id)}${t.description ? ' — ' + spf_esc(t.description) : ''}${t.fiscal_year ? ' (' + t.fiscal_year + ')' : ''}</option>`).join(''));
        d.funds.forEach(f => { spf.funds[f.code] = f.name; });
    } catch (e) { spf_toast(e.message, 'error'); }
}

// ── ledger ──
async function spf_load() {
    const seq = ++spf.seq;
    $spf('spf-body').innerHTML = '<tr><td colspan="11"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    $spf('spf-foot').innerHTML = '';
    try {
        const r = await spf_req('special-program-fund-ledger/ledger', spf_filters());
        if (seq !== spf.seq) return;
        spf.res = r;
        spf.rows = r.data || [];
        spf.page = 1;
        spf_kpis();
        spf_render();
    } catch (e) {
        if (seq !== spf.seq) return;
        $spf('spf-body').innerHTML = `<tr><td colspan="11"><div class="nha-error">${spf_esc(e.message)}</div></td></tr>`;
    }
}

function spf_kpis() {
    const t = spf.res.totals, cfg = SPF_FUND[spf.fund];
    const f = spf_filters();
    $spf('spf-k-open').textContent = spf_peso(t.opening);
    $spf('spf-k-open-sub').textContent = f.date_from ? `Before ${f.date_from}` : 'Period starts at zero';
    $spf('spf-k-in-label').textContent = cfg.inLabel;
    $spf('spf-k-in').textContent = spf_peso(t.receipts);
    $spf('spf-k-in-sub').textContent = cfg.inSub;
    $spf('spf-k-out').textContent = spf_peso(t.disbursements);
    $spf('spf-k-close').textContent = spf_peso(t.closing);
    $spf('spf-k-close').classList.toggle('spf-neg', Number(t.closing) < 0);
    $spf('spf-k-allot-label').textContent = cfg.allotLabel;
    $spf('spf-k-allot').textContent = spf_peso(t.allotments);
    $spf('spf-k-allot-sub').textContent = spf.fund === 'SUBSIDY'
        ? `Not yet covered by an NCA: ${spf_peso(t.unreleased)}`
        : 'Memo only — not cash';
}

function spf_ref(r) {
    const main = `<b class="nha-mono u-nowrap">${spf_esc(r.ref_no || '#' + r.ref_id)}</b>`;
    const sub = r.kind === 'DISBURSEMENT'
        ? (r.source === 'SARO' ? `via SARO ${spf_esc(r.related_ref || '')}` : 'via RFA / LAA budget lines')
        : (r.related_ref ? `${r.doc_type === 'NCA' ? 'SARO' : 'Trust Fund'} ${spf_esc(r.related_ref)}` : '');
    return `${main}<div class="u-text-xs u-text-muted">${spf_esc(r.doc_type)}${sub ? ' · ' + sub : ''}</div>`;
}

function spf_row(r) {
    const [kLabel, kColor] = SPF_KIND[r.kind] || [r.kind, 'gray'];
    const who = `${r.payee ? `<b>${spf_esc(r.payee)}</b>` : ''}<div class="spf-part u-text-sm">${spf_esc(r.particulars || '')}</div>`;
    const out = r.disbursement
        ? `<b>${spf_money(r.disbursement)}</b>${r.share ? `<div class="u-text-xs u-text-muted">share of ${spf_money(r.gross)}</div>` : ''}`
            + (r.net !== null && !r.share && Number(r.net) !== Number(r.disbursement) ? `<div class="u-text-xs u-text-muted">net ${spf_money(r.net)}</div>` : '')
        : SPF_DASH;
    const refs = [];
    if (r.jev_no) refs.push(`<div class="u-nowrap">Entry <span class="nha-mono">${spf_esc(r.jev_no)}</span></div>`);
    if (r.check_no) refs.push(`<div class="u-nowrap">Check <b class="nha-mono">${spf_esc(r.check_no)}</b></div>`);
    if (r.ftla_no) refs.push(`<div class="u-nowrap">FTLA <b class="nha-mono">${spf_esc(r.ftla_no)}</b></div>`);
    if (r.pay_jev_no) refs.push(`<div class="u-nowrap u-text-xs u-text-muted">Payment ${spf_esc(r.pay_jev_no)}</div>`);
    const href = r.kind === 'DISBURSEMENT' ? `${SPF_URL.dv}?dv=${encodeURIComponent(r.dv_id)}` : SPF_URL[SPF_FUND[spf.fund].recLink];
    const open = r.kind === 'DISBURSEMENT' ? 'Open DV' : (spf.fund === 'SUBSIDY' ? 'SARO / NCA' : 'Trust Funds');
    return `<tr>
        <td class="u-nowrap">${spf_esc(String(r.date || '').slice(0, 10)) || SPF_DASH}</td>
        <td><span class="nha-bdg nha-bdg-${kColor}">${kLabel}</span></td>
        <td>${spf_ref(r)}</td>
        <td>${r.program_code ? `<span class="nha-mono">${spf_esc(r.program_code)}</span><div class="u-text-xs u-text-muted">${spf_esc(r.program_name || '')}</div>` : SPF_DASH}</td>
        <td>${who}</td>
        <td class="amt-cell u-nowrap spf-memo">${spf_amt(r.allotment)}</td>
        <td class="amt-cell u-nowrap">${r.receipt ? `<b>${spf_money(r.receipt)}</b>` : SPF_DASH}</td>
        <td class="amt-cell u-nowrap">${out}</td>
        <td class="amt-cell u-nowrap">${spf_bal(r.balance)}</td>
        <td>${refs.join('') || SPF_DASH}</td>
        <td class="text-center no-print"><a class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" href="${href}" target="_blank" rel="noopener">${open}</a></td>
    </tr>`;
}

function spf_render() {
    const r = spf.res, t = r.totals, total = spf.rows.length, f = spf_filters();
    $spf('spf-note').textContent = SPF_FUND[spf.fund].note + ' Standalone JEVs carry no fund and are not listed.'
        + (spf.fund === 'TRUST' && f.trust_fund_id ? ' Filtered by one Trust Fund: its disbursements cannot be told apart (budget lines do not name a trust fund), so none are shown.' : '')
        + (f.q ? ' Search narrows the rows shown; the balance and the totals stay those of the whole period.' : '');
    const rc = r.reconciliation || {};
    $spf('spf-recon').hidden = !rc.unlinked_count;
    $spf('spf-recon').innerHTML = rc.unlinked_count
        ? `<b>${rc.unlinked_count} released DV${rc.unlinked_count === 1 ? '' : 's'} (${spf_peso(rc.unlinked)})</b> ${rc.unlinked_count === 1 ? 'is' : 'are'} linked to no SARO and no RFA / LAA, so ${rc.unlinked_count === 1 ? 'it is' : 'they are'} on no fund ledger.`
        : '';

    const opening = `<tr class="spf-open"><td colspan="8">Opening balance${f.date_from ? ' (before ' + spf_esc(f.date_from) + ')' : ''}</td><td class="amt-cell u-nowrap">${spf_bal(t.opening)}</td><td colspan="2"></td></tr>`;
    $spf('spf-foot').innerHTML = `<tr class="spf-tot">
        <td colspan="5"><b>Period totals</b> · ${t.count} entr${t.count === 1 ? 'y' : 'ies'}</td>
        <td class="amt-cell u-nowrap spf-memo">${spf_money(t.allotments)}</td>
        <td class="amt-cell u-nowrap"><b>${spf_money(t.receipts)}</b></td>
        <td class="amt-cell u-nowrap"><b>${spf_money(t.disbursements)}</b></td>
        <td class="amt-cell u-nowrap">${spf_bal(t.closing)}</td>
        <td colspan="2"></td></tr>`;

    if (!total) {
        spf_pager(0);
        $spf('spf-body').innerHTML = opening + `<tr><td colspan="11"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No receipts or disbursements for these filters.</span>
            <div class="nha-empty-text">The ledger comes from SARO / NCA Tracking, Trust Funds, and the released DVs whose RFA / LAA drew on NG Subsidy or Trust Fund budget lines.</div></div></td></tr>`;
        return;
    }
    spf_pager(total);
    const start = (spf.page - 1) * SPF_PAGE_SIZE;
    $spf('spf-body').innerHTML = (spf.page === 1 ? opening : '') + spf.rows.slice(start, start + SPF_PAGE_SIZE).map(spf_row).join('');
}

function spf_pager(total) {
    const last = Math.max(1, Math.ceil(total / SPF_PAGE_SIZE));
    spf.page = Math.min(Math.max(1, spf.page), last);
    $spf('spf-from').textContent  = total ? (spf.page - 1) * SPF_PAGE_SIZE + 1 : 0;
    $spf('spf-to').textContent    = Math.min(spf.page * SPF_PAGE_SIZE, total);
    $spf('spf-total').textContent = total;
    const box = $spf('spf-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const btn = (p, label, cls = '') => `<button type="button" class="nha-pag-btn${cls}" data-page="${p}">${label}</button>`;
    const pages = [];
    for (let i = Math.max(1, spf.page - 2); i <= Math.min(last, spf.page + 2); i++) pages.push(btn(i, i, i === spf.page ? ' active' : ''));
    box.innerHTML = btn(spf.page - 1, '‹', spf.page === 1 ? ' disabled' : '') + pages.join('') + btn(spf.page + 1, '›', spf.page === last ? ' disabled' : '');
    box.querySelectorAll('[data-page]').forEach(b => b.addEventListener('click', () => {
        const p = Number(b.dataset.page);
        if (p >= 1 && p <= last && p !== spf.page) { spf.page = p; spf_render(); }
    }));
}

function spf_setFund(fund) {
    spf.fund = fund;
    document.querySelectorAll('#spf-root .nha-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.fund === fund));
    $spf('spf-g-prog').hidden = fund !== 'SUBSIDY';
    $spf('spf-g-tf').hidden = fund !== 'TRUST';
    spf_load();
}

// ── Excel: the whole ledger shown (every page) ──
async function spf_excel() {
    if (!window.ExcelJS) { spf_toast('The Excel library did not load — check the internet connection.', 'error'); return; }
    if (!spf.res) return;
    const t = spf.res.totals, f = spf_filters();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet(spf.fund === 'SUBSIDY' ? 'Subsidy Fund' : 'Trust Fund');
    ws.addRow(['NATIONAL HOUSING AUTHORITY']).font = { bold: true, size: 13 };
    ws.addRow([`SPECIAL PROGRAM FUND LEDGER — ${(spf.funds[spf.fund] || spf.fund).toUpperCase()}`]).font = { bold: true };
    const prog = $spf('spf-f-prog'), tf = $spf('spf-f-tf');
    ws.addRow([[f.fiscal_year ? 'FY ' + f.fiscal_year : 'All years', f.program_code ? prog.options[prog.selectedIndex].text : '',
        f.trust_fund_id ? tf.options[tf.selectedIndex].text : '', f.date_from || f.date_to ? `${f.date_from || '…'} to ${f.date_to || '…'}` : '',
        f.q ? `search "${f.q}"` : ''].filter(Boolean).join(' · ')]);
    ws.addRow([]);
    const head = ws.addRow(['Date', 'Type', 'Doc Type', 'Reference', 'Related (SARO / Trust Fund)', 'Program', 'Payee', 'Particulars',
        'Allotment (memo)', 'Receipts', 'Disbursements', 'Balance', 'Share of Gross', 'Entry JEV', 'Check No.', 'FTLA No.', 'Payment JEV']);
    head.font = { bold: true, color: { argb: 'FFFFFFFF' } };
    head.eachCell(c => { c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF000E3E' } }; });
    ws.addRow(['', 'Opening balance', '', '', '', '', '', f.date_from ? 'Before ' + f.date_from : '', null, null, null, Number(t.opening)]).font = { bold: true };
    spf.rows.forEach(r => ws.addRow([String(r.date || '').slice(0, 10), (SPF_KIND[r.kind] || [r.kind])[0], r.doc_type, r.ref_no || '', r.related_ref || '',
        r.program_code ? `${r.program_code} ${r.program_name || ''}` : '', r.payee || '', r.particulars || '',
        r.allotment ? Number(r.allotment) : null, r.receipt ? Number(r.receipt) : null, r.disbursement ? Number(r.disbursement) : null, Number(r.balance),
        r.share ? Number(r.gross) : null, r.jev_no || '', r.check_no || '', r.ftla_no || '', r.pay_jev_no || '']));
    ws.addRow(['TOTAL', '', '', '', '', '', '', '', Number(t.allotments), Number(t.receipts), Number(t.disbursements), Number(t.closing)]).font = { bold: true };
    [9, 10, 11, 12, 13].forEach(c => { ws.getColumn(c).numFmt = '#,##0.00;(#,##0.00)'; });
    [12, 13, 10, 18, 18, 26, 28, 46, 16, 16, 16, 16, 16, 18, 12, 18, 18].forEach((w, i) => { ws.getColumn(i + 1).width = w; });
    const buf = await wb.xlsx.writeBuffer();
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
    a.download = `Special-Program-Fund-Ledger-${spf.fund === 'SUBSIDY' ? 'Subsidy' : 'Trust'}${f.fiscal_year ? '-FY' + f.fiscal_year : ''}.xlsx`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

// ── wiring ──
(async function spf_init() {
    ['spf-f-fy', 'spf-f-prog', 'spf-f-tf', 'spf-f-from', 'spf-f-to'].forEach(id => $spf(id).addEventListener('change', spf_load));
    $spf('spf-f-q').addEventListener('input', () => { clearTimeout(spf.timer); spf.timer = setTimeout(spf_load, 350); });
    $spf('spf-clear').addEventListener('click', () => {
        ['spf-f-prog', 'spf-f-tf', 'spf-f-from', 'spf-f-to', 'spf-f-q'].forEach(id => { $spf(id).value = ''; });
        spf_load();
    });
    document.querySelectorAll('#spf-root .nha-tabs .nha-tab').forEach(b => b.addEventListener('click', () => { if (b.dataset.fund !== spf.fund) spf_setFund(b.dataset.fund); }));
    $spf('spf-refresh').addEventListener('click', spf_load);
    $spf('spf-excel').addEventListener('click', () => spf_excel().catch(e => spf_toast('Excel export failed: ' + e.message, 'error')));
    await spf_loadFilters();
    spf_load();
})();
</script>
