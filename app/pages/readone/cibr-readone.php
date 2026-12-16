<?php
/**
 * cibr-readone.php — Cash In Bank Register (CIBR) detail view (read-only). Trigger: cibrd_open(id).
 *
 * Ported from a sibling project's own readone/cibr-readone.php, but NOT as a literal port — that one
 * is built entirely around a government bank-register ledger (one row per linked DV with a running
 * balance and a MOOE object-code breakdown, rendered via DataTables + FixedColumns) backed by
 * CashInBankRegisterService::fetchLedgerRows(), plus a "Preview & Print" PDF export. Neither the
 * ledger endpoint nor the PDF service exist in this project (CibrService's own doc comment: no MOOE
 * ledger/PDF — no equivalent feature here yet), so this is a plain detail view instead: summary
 * cards, the header's own fields, and a simple table of its linked Disbursement Vouchers — over
 * CibrService::fetchEntry() (GET /cibr/read/{id}), no DataTables, no print button.
 *
 * Editing/Posting/Deleting stay the list's own Actions dropdown's job (cibr-page.php) — this modal is
 * read-only, same separation of concerns the source project's own readone kept (its one and only
 * action was Print).
 *
 * No namespace declaration (matches every other file in app/pages/form|readone/ — e.g.
 * budget-processing-form.php), so Config() is called fully qualified. Included directly into
 * cibr-page.php, which already defines window.nha_toast (used here too).
 */
$_cibrd_api = \PHPMaker2024\FIMS\Config('API.FIMS_URL');
?>

<style>
    #cibrd-overlay { display:none; position:fixed; inset:0; z-index:9200;
        background:rgba(15,32,69,.6); align-items:center; justify-content:center;
        backdrop-filter:blur(3px); padding:20px; }
    #cibrd-overlay.open { display:flex; }
    #cibrd-card { background:var(--afims-surface, #FFFFFF); border-radius:16px; box-shadow:0 32px 80px rgba(0,0,0,.28);
        width:860px; max-width:100%; max-height:92vh; display:flex; flex-direction:column;
        overflow:hidden; font-family:'IBM Plex Sans',sans-serif; }

    #cibrd-hdr { display:flex; align-items:center; justify-content:space-between;
        padding:14px 22px; background:var(--afims-heading-fill, #000E3E); flex-shrink:0; gap:12px; }
    #cibrd-hdr-info { display:flex; align-items:center; gap:12px; min-width:0; }
    #cibrd-hdr-ico { width:36px; height:36px; border-radius:10px; background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 8%, transparent);
        display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    #cibrd-hdr-ico svg { width:18px; height:18px; stroke:var(--afims-primary-soft, #E6EBF6); stroke-width:1.5; }
    .cibrd-hdr-sub { font-size:10px; color:var(--afims-text-disabled, #A9AAB8); margin:0 0 2px; text-transform:uppercase; letter-spacing:.08em; font-weight:600; }
    .cibrd-hdr-num { font-size:15px; font-weight:700; color:var(--afims-warning-text, #7E6908); margin:0;
        font-family:'IBM Plex Mono',monospace; white-space:nowrap; line-height:1.2; }
    #cibrd-hdr-status { margin-left:10px; }
    #cibrd-close { border:none; background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 8%, transparent); cursor:pointer; width:30px; height:30px;
        border-radius:8px; display:flex; align-items:center; justify-content:center; flex-shrink:0;
        color:var(--afims-text-disabled, #A9AAB8); font-size:18px; line-height:1; transition:background .15s,color .15s; }
    #cibrd-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 20%, transparent); color:var(--afims-pure-white, #FFFFFF); }

    #cibrd-body { flex:1; overflow:auto; padding:20px 22px; background:var(--afims-surface-subtle, #F4F7FA); }
    #cibrd-loading { display:flex; align-items:center; justify-content:center; padding:60px 24px; gap:10px; font-size:13px; color:var(--afims-text-disabled, #A9AAB8); }
    .cibrd-spinner { width:18px; height:18px; border:2px solid var(--afims-border, #E4ECF2); border-top-color:var(--afims-heading-fill, #000E3E);
        border-radius:50%; animation:cibrdSpin .6s linear infinite; flex-shrink:0; }
    @keyframes cibrdSpin { to { transform:rotate(360deg); } }
    #cibrd-error { display:none; margin-bottom:16px; background:var(--afims-danger-soft, #FAE1E3); border:1px solid var(--afims-danger-soft, #FAE1E3);
        border-radius:10px; padding:12px 15px; font-size:12.5px; color:var(--afims-danger, #DC3545); }

    #cibrd-cards { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:18px; }
    .cibrd-card { border-radius:12px; padding:12px 14px; display:flex; flex-direction:column; gap:4px;
        background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); }
    .cibrd-card-navy { background:var(--afims-heading-fill, #000E3E); border-color:var(--afims-heading-fill, #000E3E); }
    .cibrd-card-label { font-size:9.5px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--afims-text-muted, #62657E); }
    .cibrd-card-navy .cibrd-card-label { color:rgba(255,255,255,.6); }
    .cibrd-card-val { font-size:17px; font-weight:700; font-family:'IBM Plex Mono',monospace; color:var(--afims-text, #1A1B21); line-height:1.2; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .cibrd-card-navy .cibrd-card-val { color:var(--afims-warning-text, #7E6908); }
    .cibrd-card-sub { font-size:10.5px; color:var(--afims-text-disabled, #A9AAB8); }
    .cibrd-card-navy .cibrd-card-sub { color:rgba(255,255,255,.5); }

    .cibrd-fbox { background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); border-radius:12px; padding:15px 17px; margin-bottom:16px; }
    .cibrd-fgrid { display:grid; grid-template-columns:repeat(3,1fr); gap:12px 20px; }
    .cibrd-field { display:flex; flex-direction:column; gap:3px; min-width:0; }
    .cibrd-field.span2 { grid-column:span 2; }
    .cibrd-field.span3 { grid-column:span 3; }
    .cibrd-lbl { font-size:9.5px; font-weight:700; color:var(--afims-text-disabled, #A9AAB8); text-transform:uppercase; letter-spacing:.06em; }
    .cibrd-val { font-size:12.5px; font-weight:500; color:var(--afims-text, #1A1B21); overflow-wrap:anywhere; }
    .cibrd-val.mono { font-family:'IBM Plex Mono',monospace; font-size:12px; }

    #cibrd-remarks { margin-bottom:16px; border-radius:10px; overflow:hidden; border:1px solid var(--afims-warning-soft, #FFF8DB); }
    #cibrd-remarks-hd { display:flex; align-items:center; gap:8px; background:var(--afims-warning-soft, #FFF8DB); padding:8px 14px; }
    #cibrd-remarks-hd span { font-size:10px; font-weight:700; color:var(--afims-warning-text, #7E6908); text-transform:uppercase; letter-spacing:.06em; }
    #cibrd-remarks-hd svg { width:13px; height:13px; stroke:var(--afims-warning-text, #7E6908); stroke-width:2; flex-shrink:0; }
    #cibrd-remarks-text { background:var(--afims-surface, #FFFFFF); padding:11px 14px; font-size:12px; color:var(--afims-text-muted, #62657E); line-height:1.6; white-space:pre-wrap; margin:0; }

    .cibrd-sec-hd { display:flex; align-items:baseline; gap:10px; margin:0 0 10px; }
    .cibrd-sec-hd span:first-child { font-size:10.5px; font-weight:700; color:var(--afims-heading, #000E3E); text-transform:uppercase; letter-spacing:.06em; white-space:nowrap; }
    .cibrd-sec-line { flex:1; height:1px; background:var(--afims-border, #E4ECF2); }
    .cibrd-sec-ref { font-size:10.5px; color:var(--afims-text-disabled, #A9AAB8); white-space:nowrap; }

    .cibrd-dv-tbl { width:100%; border-collapse:collapse; font-size:12px; background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; overflow:hidden; }
    .cibrd-dv-tbl th { background:var(--afims-surface-subtle, #F4F7FA); padding:8px 10px; text-align:left; font-size:10px; font-weight:700; color:var(--afims-text-muted, #62657E); text-transform:uppercase; letter-spacing:.04em; border-bottom:1px solid var(--afims-border, #E4ECF2); }
    .cibrd-dv-tbl td { padding:8px 10px; border-bottom:1px solid var(--afims-surface-subtle, #F4F7FA); color:var(--afims-heading, #000E3E); vertical-align:middle; }
    .cibrd-dv-tbl tr:last-child td { border-bottom:none; }
    .cibrd-dv-tbl .num { text-align:right; font-family:'IBM Plex Mono',monospace; }
    .cibrd-dv-empty { text-align:center; color:var(--afims-text-disabled, #A9AAB8); padding:18px; font-size:12px; }
    .cibrd-dv-tfoot td { font-weight:700; background:var(--afims-surface-subtle, #F4F7FA); border-top:2px solid var(--afims-border, #E4ECF2); }

    #cibrd-footer { padding:12px 22px; border-top:1px solid var(--afims-border, #E4ECF2); background:var(--afims-surface, #FFFFFF); flex-shrink:0; display:flex; justify-content:flex-end; }
    #cibrd-footer .cibrd-btn-close { height:34px; padding:0 18px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; font-family:'IBM Plex Sans',sans-serif; border:1px solid var(--afims-border, #E4ECF2); background:var(--afims-surface, #FFFFFF); color:var(--afims-text, #1A1B21); }
    #cibrd-footer .cibrd-btn-close:hover { background:var(--afims-surface-subtle, #F4F7FA); }

    .cibrd-bdg { display:inline-block; padding:2px 9px; border-radius:99px; font-size:10.5px; font-weight:700;
        font-family:'IBM Plex Sans',sans-serif; vertical-align:middle; }
    .cibrd-bdg-amber { background:var(--afims-warning-soft, #FFF8DB); color:var(--afims-warning-text, #7E6908); }
    .cibrd-bdg-green { background:var(--afims-success-soft, #DBF2E5); color:var(--afims-success-hover, #0C7539); }
    .cibrd-bdg-red    { background:var(--afims-danger-soft, #FAE1E3); color:var(--afims-danger-text, #8F222D); }
    .cibrd-bdg-gray   { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-text-muted, #62657E); }

    @media (max-width:640px) {
        #cibrd-cards { grid-template-columns:1fr 1fr; }
        .cibrd-fgrid { grid-template-columns:1fr 1fr; }
        .cibrd-field.span2, .cibrd-field.span3 { grid-column:span 2; }
    }
</style>

<div id="cibrd-overlay">
    <div id="cibrd-card">

        <div id="cibrd-hdr">
            <div id="cibrd-hdr-info">
                <div id="cibrd-hdr-ico">
                    <svg fill="none" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round"
                            d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <div style="min-width:0;">
                    <p class="cibrd-hdr-sub">Cash In Bank Register</p>
                    <p class="cibrd-hdr-num" id="cibrd-hdr-number">—<span id="cibrd-hdr-status"></span></p>
                </div>
            </div>
            <button id="cibrd-close" onclick="cibrd_close()" title="Close">&times;</button>
        </div>

        <div id="cibrd-body">
            <div id="cibrd-loading"><div class="cibrd-spinner"></div> Loading register entry…</div>
            <div id="cibrd-error"></div>
            <div id="cibrd-content" style="display:none;"></div>
        </div>

        <div id="cibrd-footer">
            <button type="button" class="cibrd-btn-close" onclick="cibrd_close()">Close</button>
        </div>

    </div>
</div>

<script>
/* ═══════════════════════════════════════════════════════════════
   CIBR Detail View — prefix: cibrd_
═══════════════════════════════════════════════════════════════ */
const CIBRD_API = {
    read: '<?php echo $_cibrd_api; ?>' + '/cibr/read/',
};

let cibrd_currentId = null;

const $cibrd = id => document.getElementById(id);

const CIBRD_STATUS_MAP = {
    DRAFT:     ['cibrd-bdg-amber', 'Draft'],
    POSTED:    ['cibrd-bdg-green', 'Posted'],
    CANCELLED: ['cibrd-bdg-red',   'Cancelled'],
};

function cibrd_esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function cibrd_numAlways(v) { return (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function cibrd_peso(v) { return '₱ ' + cibrd_numAlways(v); }
function cibrd_fmtDate(str) {
    if (!str) return '—';
    return new Date(str).toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function cibrd_fmtDateTime(str) {
    if (!str) return '—';
    return new Date(str).toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
function cibrd_statusBadge(s) {
    const [cls, label] = CIBRD_STATUS_MAP[s] ?? ['cibrd-bdg-gray', s || '—'];
    return `<span class="cibrd-bdg ${cls}">${label}</span>`;
}

/* ── Fetch and open ───────────────────────────────────────────── */
window.cibrd_open = async function (id) {
    cibrd_currentId = id;
    $cibrd('cibrd-hdr-number').innerHTML  = 'Loading…';
    $cibrd('cibrd-loading').style.display = 'flex';
    $cibrd('cibrd-error').style.display   = 'none';
    $cibrd('cibrd-content').style.display = 'none';
    $cibrd('cibrd-overlay').classList.add('open');

    try {
        const res  = await fetch(CIBRD_API.read + id, { credentials: 'same-origin' });
        const json = await res.json().catch(() => null);
        if (!json) throw new Error('HTTP ' + res.status);
        if (!json.success) throw new Error(json.message || 'Failed to load register entry.');
        cibrd_populate(json.data);
    } catch (e) {
        $cibrd('cibrd-loading').style.display = 'none';
        $cibrd('cibrd-error').style.display   = 'block';
        $cibrd('cibrd-error').textContent     = 'Error: ' + e.message;
    }
};

window.cibrd_close = function () {
    $cibrd('cibrd-overlay').classList.remove('open');
    cibrd_currentId = null;
};

/* ── Populate ─────────────────────────────────────────────────── */
function cibrd_populate(e) {
    $cibrd('cibrd-hdr-number').innerHTML =
        cibrd_esc(e.cibr_number || ('CIBR #' + cibrd_currentId)) +
        `<span id="cibrd-hdr-status">${cibrd_statusBadge(e.status)}</span>`;

    const dvs         = e.disbursement_vouchers || [];
    const dvCount      = dvs.length;
    const totalAmount  = parseFloat(e.total_amount) || 0;
    const beginning    = parseFloat(e.beginning_balance) || 0;
    const endingBal    = beginning - totalAmount;
    const bankLabel    = e.bank_name ? `${e.bank_name} — ${e.account_number || '—'}` : '—';

    const remarksHtml = e.particulars ? `
        <div id="cibrd-remarks">
            <div id="cibrd-remarks-hd">
                <svg fill="none" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round"><path d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-3 3v-3z"/></svg>
                <span>Particulars / Remarks</span>
            </div>
            <p id="cibrd-remarks-text">${cibrd_esc(e.particulars)}</p>
        </div>` : '';

    const dvRowsHtml = dvCount
        ? dvs.map(dv => `
            <tr>
                <td class="nha-mono">${cibrd_esc(dv.dv_no)}</td>
                <td>${cibrd_fmtDate(dv.dv_date)}</td>
                <td>${cibrd_esc(dv.claimant_name || '—')}</td>
                <td class="nha-mono">${cibrd_esc(dv.check_number || '—')}</td>
                <td class="num">${cibrd_numAlways(dv.net_amount)}</td>
            </tr>`).join('')
        : `<tr><td colspan="5" class="cibrd-dv-empty">No Disbursement Vouchers linked.</td></tr>`;

    $cibrd('cibrd-content').innerHTML = `
        <div id="cibrd-cards">
            <div class="cibrd-card cibrd-card-navy">
                <span class="cibrd-card-label">Total Amount</span>
                <span class="cibrd-card-val">${cibrd_peso(totalAmount)}</span>
                <span class="cibrd-card-sub">Ending balance ${cibrd_peso(endingBal)}</span>
            </div>
            <div class="cibrd-card">
                <span class="cibrd-card-label">DVs Covered</span>
                <span class="cibrd-card-val">${dvCount}</span>
                <span class="cibrd-card-sub">Released Disbursement Vouchers</span>
            </div>
            <div class="cibrd-card">
                <span class="cibrd-card-label">Bank Account</span>
                <span class="cibrd-card-val" style="font-size:13px;">${cibrd_esc(e.bank_name || '—')}</span>
                <span class="cibrd-card-sub">${cibrd_esc(e.account_number || '—')}</span>
            </div>
            <div class="cibrd-card">
                <span class="cibrd-card-label">Registration Date</span>
                <span class="cibrd-card-val" style="font-size:13px;">${cibrd_fmtDate(e.transaction_date)}</span>
                <span class="cibrd-card-sub">Prepared by ${cibrd_esc(e.prepared_by_name || '—')}</span>
            </div>
        </div>

        ${remarksHtml}

        <div class="cibrd-fbox">
            <div class="cibrd-fgrid">
                <div class="cibrd-field">
                    <span class="cibrd-lbl">CIBR Number</span>
                    <span class="cibrd-val mono">${cibrd_esc(e.cibr_number || '—')}</span>
                </div>
                <div class="cibrd-field">
                    <span class="cibrd-lbl">Reference No.</span>
                    <span class="cibrd-val mono">${cibrd_esc(e.reference_number || '—')}</span>
                </div>
                <div class="cibrd-field">
                    <span class="cibrd-lbl">Beginning Balance</span>
                    <span class="cibrd-val mono">${cibrd_peso(beginning)}</span>
                </div>
                <div class="cibrd-field span2">
                    <span class="cibrd-lbl">Bank Account</span>
                    <span class="cibrd-val">${cibrd_esc(bankLabel)}</span>
                </div>
                <div class="cibrd-field">
                    <span class="cibrd-lbl">Status</span>
                    <span class="cibrd-val">${cibrd_statusBadge(e.status)}</span>
                </div>
                <div class="cibrd-field">
                    <span class="cibrd-lbl">Prepared By</span>
                    <span class="cibrd-val">${cibrd_esc(e.prepared_by_name || '—')}</span>
                </div>
                <div class="cibrd-field span2">
                    <span class="cibrd-lbl">Posted</span>
                    <span class="cibrd-val">${e.posted_at ? `${cibrd_esc(e.posted_by_name || '—')} · ${cibrd_fmtDateTime(e.posted_at)}` : '— not yet posted —'}</span>
                </div>
            </div>
        </div>

        <div class="cibrd-sec-hd">
            <span>Linked Disbursement Vouchers</span>
            <span class="cibrd-sec-line"></span>
            <span class="cibrd-sec-ref">${dvCount} entr${dvCount !== 1 ? 'ies' : 'y'}</span>
        </div>
        <table class="cibrd-dv-tbl">
            <thead>
                <tr><th>DV Number</th><th>DV Date</th><th>Claimant</th><th>Check No.</th><th class="num">Net Amount</th></tr>
            </thead>
            <tbody>${dvRowsHtml}</tbody>
            ${dvCount ? `<tfoot><tr class="cibrd-dv-tfoot"><td colspan="4" style="text-align:right;">Total</td><td class="num">${cibrd_numAlways(totalAmount)}</td></tr></tfoot>` : ''}
        </table>`;

    $cibrd('cibrd-loading').style.display = 'none';
    $cibrd('cibrd-content').style.display = 'block';
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && $cibrd('cibrd-overlay')?.classList.contains('open')) cibrd_close();
});
</script>
