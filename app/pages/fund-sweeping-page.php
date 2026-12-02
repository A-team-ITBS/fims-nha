<?php
/**
 * Fund Sweeping — bulk-prepares DRAFT FTLAs (fims.fund_transfers, via
 * FtlaService::create() — same endpoint the manual FTLA form uses) that move
 * a Region/Office's bank accounts' un-swept Deposits
 * (fims.collection_report_deposits.is_swept = FALSE, NOT
 * fims.bank_accounts.current_balance — that column is never kept in sync by
 * anything) into their already-assigned main_depository_account_id. Doesn't
 * move money itself — see BankManagementService::previewFundSweep()/
 * processFundSweep()'s docblocks. Accounts with no Main Depository assigned
 * are listed as "Not assigned" and skipped; assign one via Bank Account
 * Management's Register/Edit modal first.
 *
 * Split out of app/pages/collections-page.php (where it used to be a
 * second tab) into its own page — the sweep logic itself has always lived
 * in BankManagementService (it operates on fims.bank_accounts), even though
 * the balance it sums comes from Collections' own Deposit records; this
 * page just calls that same API directly instead of being nested inside
 * the Collections module.
 *
 * Markup/CSS classes (fims-page-header, fims-table-panel, fims-modal-overlay
 * conventions, etc.) match _shared/css/nha-fims.css, same as collections-page.php.
 */

namespace PHPMaker2024\FIMS;

$fsCssVer = @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= $fsCssVer ?>" />

<div class="fims-wrap" id="fsModule">

    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header">
        <div class="app-page-header-icon"><i class="fas fa-broom"></i></div>
        <div>
            <h1 class="app-page-title">Fund Sweeping</h1>
            <p class="app-page-subtitle">Bulk-prepare draft FTLAs from a Region/Office's un-swept Deposits</p>
        </div>
    </div>

    <!-- No automatic sweep — Fund Sweep is only ever triggered by a user
         clicking "Process Fund Sweep" below, and runs on ANY day (no day
         gate at all anymore, client or server side — see
         BankManagementService::processFundSweep()'s own comment). See
         #fsPendingAlert below for the thing that actually matters, which is
         whether there's anything to sweep right now. -->

    <!-- Pending-sweep notification — replaces the old day-gate as the thing
         that actually matters: are there un-swept deposits waiting, for
         whichever Region/Office is currently selected below. Purely
         informational (same "notify, don't block" shift as the countdown
         above) — Process Fund Sweep is always clickable regardless of this
         alert's state, as long as at least one eligible account is
         checked. -->
    <div id="fsPendingAlert" class="fims-alert fims-alert-warning" style="display:none;margin-bottom:16px;">
        <i class="fas fa-triangle-exclamation mr-1"></i><span id="fsPendingAlertText"></span>
    </div>

    <div class="fims-table-panel">
        <div class="fims-panel-header">
            <div class="fims-panel-title"><i class="fas fa-broom mr-1"></i>Fund Sweeping</div>
        </div>
        <div style="padding:12px 16px;display:flex;align-items:center;gap:10px;border-bottom:1px solid var(--fims-border, #E4ECF2);">
            <label class="fims-label" style="margin:0;white-space:nowrap;">Region / Office</label>
            <select class="fims-select fims-input-sm" id="fsRegionSelect" style="max-width:320px;">
                <option value="">— Main Office —</option>
            </select>
            <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="fsProcessBtn" disabled>
                <i class="fas fa-paper-plane mr-1"></i>Process Fund Sweep
            </button>
            <span id="fsHint" style="font-size:11px;color:var(--fims-text-subtle);"></span>
        </div>
        <div class="fims-table-wrap">
            <table class="fims-table">
                <thead><tr>
                    <th style="width:32px"><input type="checkbox" id="fsSelectAll"></th>
                    <th>Region Bank Account</th><th>GL / SL Account Code</th><th class="text-right">Balance</th><th>Main Depository Account</th><th style="width:36px"></th>
                </tr></thead>
                <tbody id="fsBody"><tr class="fims-empty"><td colspan="6">Select a Region/Office to preview its accounts.</td></tr></tbody>
            </table>
        </div>
        <div id="fsResults" style="display:none;padding:12px 16px;border-top:1px solid var(--fims-border, #E4ECF2);font-size:12px;"></div>
    </div>

    <!-- Preview before processing — read-only summary of the FTLAs about to be
         drafted and the settlement JEV each one will post (same entries
         FtlaService::submitSettlementJev() builds). Nothing is created until
         "Confirm & Process"; Back returns to the list unchanged. -->
    <div class="fims-modal-overlay" id="fsPreviewModal" style="display:none;">
        <div class="fims-modal-dialog u-modal-2xl">
            <div class="fims-modal-content" style="max-height:92vh;">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Preview — Review before processing</div></div>
                    <button type="button" class="fims-modal-close" id="fsPreviewClose">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="fsPreviewBody"></div>
                    <!-- The JEVs are created (as Drafts) together with the FTLAs on Confirm,
                         so the Book they post under is picked here. -->
                    <div class="fims-form-group" style="max-width:320px;margin-top:14px;">
                        <label class="fims-label">Book for the Journal Entry Vouchers *</label>
                        <select class="fims-select" id="fsPreviewBook"><option value="">Select a book…</option></select>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" id="fsPreviewBack">Back</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="fsConfirmBtn">Confirm &amp; Process</button>
                </div>
            </div>
        </div>
    </div>

    <div id="fsToast" style="display:none;position:fixed;bottom:20px;right:20px;padding:12px 18px;border-radius:8px;color:#fff;font-size:14px;z-index:9999;"></div>

</div>

<style>
#fsModule .fims-card-blue,
#fsModule .fims-card-green,
#fsModule .fims-card-amber,
#fsModule .fims-card-red,
#fsModule .fims-card-gray,
#fsModule .fims-card-indigo { --fims-card-color: #000E3E; }

#fsModule .fims-btn-primary { background:#000E3E; color:#fff; }
#fsModule .fims-btn-primary:hover { background:#000a2e; color:#fff; }
#fsModule .fims-btn-outline { color:#000E3E; border-color:#000E3E; }
#fsModule .fims-btn-outline:hover { background:#000E3E; color:#fff; }

html.afims-dark[data-bs-theme="dark"] #fsModule { color-scheme:dark; }
html.afims-dark[data-bs-theme="dark"] #fsModule .fims-btn-primary { background:#3861BC; border-color:#3861BC; color:#fff; }
html.afims-dark[data-bs-theme="dark"] #fsModule .fims-btn-primary:hover { background:#2E59B8; color:#fff; }
html.afims-dark[data-bs-theme="dark"] #fsModule .fims-btn-outline { color:#94AADB; border-color:#5B7FCF; background:transparent; }
html.afims-dark[data-bs-theme="dark"] #fsModule .fims-btn-outline:hover { background:#3861BC; border-color:#3861BC; color:#fff; }
html.afims-dark[data-bs-theme="dark"] #fsModule :is(select.fims-select, .fims-input) {
    background-color:var(--afims-surface, #1A1F38); color:var(--afims-text, #E4ECF2); border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #fsModule select.fims-select option { background-color:var(--afims-surface, #1A1F38); color:var(--afims-text, #E4ECF2); }
</style>

<script>
(function () {
    // Fund Sweeping operates on fims.bank_accounts — that logic lives in
    // BankManagementService, not a service of this page's own, so it's
    // called directly here (same cross-module call the old Collections tab
    // made). Region/Office lookup is Collections' own endpoint — same
    // fims.responsibility_code list every other "Region/Office" picker in
    // this project reads from.
    const COLLECTIONS_API = '/api/collections';
    const BANK_MANAGEMENT_API = '/api/bank-management';

    const JWT = (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) ? ew.API_JWT_TOKEN : '';

    function authHeaders(extra) {
        return Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Authorization': 'Bearer ' + JWT }, extra || {});
    }
    function jsonHeaders(extra) {
        return authHeaders(Object.assign({ 'Content-Type': 'application/json' }, extra || {}));
    }

    function toast(msg, isError) {
        const el = document.getElementById('fsToast');
        if (!el) return;
        el.textContent = msg;
        el.style.background = isError ? '#dc2626' : '#16a34a';
        el.style.display = 'block';
        setTimeout(() => { el.style.display = 'none'; }, 3500);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function loadRegions() {
        fetch(COLLECTIONS_API + '/lookup/responsibility-centers', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const regions = (json && json.success && Array.isArray(json.data)) ? json.data : [];
                const fsSel = document.getElementById('fsRegionSelect');
                fsSel.innerHTML = '<option value="">— Main Office —</option>' + regions.map(function (rc) {
                    return '<option value="' + rc.rc_id + '">' + escapeHtml(rc.rc_code + ' — ' + rc.rc_name) + '</option>';
                }).join('');
            })
            .catch(() => toast('Could not load Region/Office list.', true));
    }

    document.getElementById('fsRegionSelect').addEventListener('change', loadFundSweepPreview);

    // Fund Sweep only runs when a user clicks "Process Fund Sweep" — no
    // automatic trigger exists, and no day gate either (client or server
    // side — see BankManagementService::processFundSweep()'s own comment).
    function fsUpdateProcessBtn() {
        const checked = document.querySelectorAll('#fsBody .fs-row-check:checked').length;
        document.getElementById('fsProcessBtn').disabled = checked === 0;
        document.getElementById('fsHint').textContent = '';
    }

    document.getElementById('fsSelectAll').addEventListener('change', function () {
        document.querySelectorAll('#fsBody .fs-row-check').forEach(cb => { cb.checked = this.checked; });
        fsUpdateProcessBtn();
    });

    let fsRows = [];            // last loaded preview rows (used to build the JEV preview)
    let fsPendingIds = [];      // account ids awaiting Confirm & Process

    function fmtPeso(n) {
        return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function loadFundSweepPreview() {
        const tbody = document.getElementById('fsBody');
        const rcId = document.getElementById('fsRegionSelect').value;
        const processBtn = document.getElementById('fsProcessBtn');
        const selectAll = document.getElementById('fsSelectAll');
        document.getElementById('fsResults').style.display = 'none';
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">Loading…</td></tr>';
        processBtn.disabled = true;
        selectAll.checked = false;

        fetch(BANK_MANAGEMENT_API + '/fund-sweep/preview?rc_id=' + encodeURIComponent(rcId), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.success && Array.isArray(json.data)) ? json.data : [];
                fsRows = rows;
                fsUpdatePendingAlert(rows);
                if (!rows.length) {
                    tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">No accounts on file for this Region/Office.</td></tr>';
                    return;
                }
                tbody.innerHTML = rows.map(function (r) {
                    const balance = parseFloat(r.current_balance) || 0;
                    const eligible = balance > 0 && !!r.main_depository_account_id;
                    const mainCell = r.main_depository_account_id
                        ? escapeHtml(r.main_depository_account_name || '')
                        : '<span style="color:var(--fims-text-subtle);">— Not assigned —</span>';
                    const glLabel = r.gl_account_code
                        ? escapeHtml(r.gl_account_code + ' — ' + (r.gl_account_title || ''))
                        : '<span style="color:var(--fims-text-subtle);">— Not tagged —</span>';
                    const slLabel = r.sl_account_code ? '<br><span style="font-size:11px;color:var(--fims-text-subtle);">SL: ' + escapeHtml(r.sl_account_code + ' — ' + (r.sl_account_title || '')) + '</span>' : '';
                    return '<tr class="fs-account-row" data-account-id="' + r.bank_account_id + '">' +
                        '<td>' + (eligible ? '<input type="checkbox" class="fs-row-check" data-account-id="' + r.bank_account_id + '" checked>' : '') + '</td>' +
                        '<td>' + escapeHtml(r.account_name) + (r.bank_name ? ' <span style="color:var(--fims-text-subtle);font-size:11px;">(' + escapeHtml(r.bank_name) + ')</span>' : '') + '</td>' +
                        '<td>' + glLabel + slLabel + '</td>' +
                        '<td class="text-right">' + balance.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                        '<td>' + mainCell + '</td>' +
                        '<td class="text-center">' + (balance > 0 ? '<button type="button" class="fims-btn fims-btn-ghost fims-btn-sm fs-breakdown-toggle" data-account-id="' + r.bank_account_id + '" title="Show deposit breakdown"><i class="fas fa-chevron-down"></i></button>' : '') + '</td>' +
                        '</tr>';
                }).join('');
                tbody.querySelectorAll('.fs-row-check').forEach(function (cb) {
                    cb.addEventListener('change', fsUpdateProcessBtn);
                });
                tbody.querySelectorAll('.fs-breakdown-toggle').forEach(function (btn) {
                    btn.addEventListener('click', function () { fsToggleBreakdown(this); });
                });
                selectAll.checked = tbody.querySelectorAll('.fs-row-check').length > 0;
                fsUpdateProcessBtn();
            })
            .catch(() => { tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">Could not reach the server.</td></tr>'; });
    }

    // "Pending sweeping" notification — the thing that replaced the old
    // day-gate as the actual call to action (see this page's top comment
    // and BankManagementService::processFundSweep()'s). Purely a count/sum
    // over whatever loadFundSweepPreview() already fetched for the
    // currently-selected Region/Office — same "eligible" test as each
    // row's own checkbox (balance > 0 and a Main Depository is assigned).
    function fsUpdatePendingAlert(rows) {
        const alertEl = document.getElementById('fsPendingAlert');
        const textEl = document.getElementById('fsPendingAlertText');
        let count = 0;
        let total = 0;
        rows.forEach(function (r) {
            const balance = parseFloat(r.current_balance) || 0;
            if (balance > 0 && r.main_depository_account_id) {
                count++;
                total += balance;
            }
        });
        if (!count) {
            alertEl.style.display = 'none';
            return;
        }
        const peso = total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        textEl.textContent = 'You have ' + count + ' account' + (count === 1 ? '' : 's') +
            ' with pending (un-swept) deposits totaling ₱' + peso + '.';
        alertEl.style.display = '';
    }

    // Expands/collapses a nested breakdown row directly beneath the clicked
    // account row, listing the individual Collection Report Deposits that
    // make up its "Balance" figure (same scope as
    // BankManagementService::unsweptDepositBalanceSql() — up through
    // yesterday, weekends excluded, no lower age bound).
    function fsToggleBreakdown(btn) {
        const accountId = btn.dataset.accountId;
        const accountRow = btn.closest('tr.fs-account-row');
        const existing = accountRow.nextElementSibling;
        if (existing && existing.classList.contains('fs-breakdown-row')) {
            existing.remove();
            btn.querySelector('i').className = 'fas fa-chevron-down';
            return;
        }
        document.querySelectorAll('.fs-breakdown-row').forEach(function (row) {
            const toggleBtn = row.previousElementSibling && row.previousElementSibling.querySelector('.fs-breakdown-toggle i');
            if (toggleBtn) toggleBtn.className = 'fas fa-chevron-down';
            row.remove();
        });

        const detailRow = document.createElement('tr');
        detailRow.className = 'fs-breakdown-row';
        detailRow.innerHTML = '<td></td><td colspan="5" style="padding:0;">' +
            '<div style="padding:10px 14px;background:var(--fims-surface-2,#F7FAFC);">Loading…</div></td>';
        accountRow.parentNode.insertBefore(detailRow, accountRow.nextSibling);
        btn.querySelector('i').className = 'fas fa-chevron-up';

        fetch(BANK_MANAGEMENT_API + '/fund-sweep/deposits?bank_account_id=' + encodeURIComponent(accountId), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.success && Array.isArray(json.data)) ? json.data : [];
                const cell = detailRow.querySelector('td:last-child > div');
                if (!rows.length) {
                    cell.textContent = 'No un-swept deposits on record for this account.';
                    return;
                }
                let total = 0;
                const tableHtml = '<table class="fims-table" style="margin:0;"><thead><tr>' +
                    '<th>Date</th><th>Region / Office</th><th class="text-right">Amount</th>' +
                    '</tr></thead><tbody>' +
                    rows.map(function (d) {
                        total += parseFloat(d.amount) || 0;
                        const regionLabel = d.rc_code ? escapeHtml(d.rc_code + ' — ' + d.rc_name) : '—';
                        return '<tr>' +
                            '<td>' + escapeHtml(d.deposit_date || '—') + '</td>' +
                            '<td>' + regionLabel + (d.collecting_office ? ' <span style="color:var(--fims-text-subtle);font-size:11px;">(' + escapeHtml(d.collecting_office) + ')</span>' : '') + '</td>' +
                            '<td class="text-right">' + (parseFloat(d.amount) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td>' +
                            '</tr>';
                    }).join('') +
                    '</tbody><tfoot><tr style="font-weight:700;"><td colspan="2">Total</td><td class="text-right">' +
                    total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td></tr></tfoot></table>';
                cell.innerHTML = tableHtml;
                cell.style.padding = '10px 14px';
            })
            .catch(() => { detailRow.querySelector('td:last-child > div').textContent = 'Could not reach the server.'; });
    }

    // Step 1 — "Process Fund Sweep" only opens the preview; nothing is created yet.
    document.getElementById('fsProcessBtn').addEventListener('click', function () {
        const accountIds = Array.from(document.querySelectorAll('#fsBody .fs-row-check:checked'))
            .map(cb => parseInt(cb.dataset.accountId));
        if (!accountIds.length) { toast('Select at least one account to sweep.', true); return; }
        fsPendingIds = accountIds;
        renderSweepPreview(accountIds);
        document.getElementById('fsPreviewModal').style.display = '';
        loadBooks();
    });

    let booksLoaded = false;
    function loadBooks() {
        if (booksLoaded) return;
        fetch('/api/books/all', { headers: authHeaders() }).then(r => r.json()).then(function (json) {
            const books = (json && json.data) ? json.data : [];
            document.getElementById('fsPreviewBook').innerHTML = '<option value="">Select a book…</option>' +
                books.map(b => '<option value="' + b.book_id + '">' + escapeHtml(b.name) + '</option>').join('');
            booksLoaded = true;
        }).catch(() => toast('Could not load the Book list.', true));
    }

    function closeSweepPreview() { document.getElementById('fsPreviewModal').style.display = 'none'; }
    document.getElementById('fsPreviewClose').addEventListener('click', closeSweepPreview);
    document.getElementById('fsPreviewBack').addEventListener('click', closeSweepPreview);

    // Mirrors FtlaService::submitSettlementJev(): Dr the Main Depository's GL/SL (total),
    // Cr each swept source account's GL/SL — SL code wins over GL when the bank has one.
    function renderSweepPreview(ids) {
        const picked = fsRows.filter(r => ids.indexOf(parseInt(r.bank_account_id)) !== -1);
        const code = (sl, gl) => sl || gl || '';
        const missing = [];
        let grand = 0;
        let html = '<div style="font-size:13px;margin-bottom:8px;">' + picked.length + ' account' + (picked.length === 1 ? '' : 's') +
            ' will be swept into their Main Depository as draft FTLA(s). Confirm &amp; Process also creates the Journal Entry Voucher(s) below as Drafts under the Book you pick.</div>';

        picked.forEach(function (r) {
            const bal = parseFloat(r.current_balance) || 0;
            grand += bal;
            const fromCode = code(r.sl_account_code, r.bank_account_code);
            const toCode = code(r.main_depository_sl_code, r.main_depository_account_code);
            if (!fromCode) missing.push(r.account_name);
            if (!toCode) missing.push(r.main_depository_account_name);
            html += '<div class="fims-form-section-title" style="margin-top:14px;">' + escapeHtml(r.account_name) + ' → ' + escapeHtml(r.main_depository_account_name || '') + '</div>' +
                '<table class="fims-table"><thead><tr><th>Account</th><th class="text-right" style="width:140px">Debit</th><th class="text-right" style="width:140px">Credit</th></tr></thead><tbody>' +
                '<tr><td>' + escapeHtml(toCode || '— no account code —') + ' — ' + escapeHtml(r.main_depository_account_name || '') + '</td><td class="text-right">' + fmtPeso(bal) + '</td><td></td></tr>' +
                '<tr><td style="padding-left:24px;">' + escapeHtml(fromCode || '— no account code —') + ' — ' + escapeHtml(r.account_name) + '</td><td></td><td class="text-right">' + fmtPeso(bal) + '</td></tr>' +
                '</tbody><tfoot><tr style="font-weight:700;"><td>Total</td><td class="text-right">' + fmtPeso(bal) + '</td><td class="text-right">' + fmtPeso(bal) + '</td></tr></tfoot></table>';
        });
        html += '<div style="font-weight:700;margin-top:12px;font-size:13px;">Total to sweep: ₱' + fmtPeso(grand) + '</div>';
        if (missing.length) {
            html += '<div class="fims-alert fims-alert-warning" style="margin-top:10px;"><i class="fas fa-triangle-exclamation mr-1"></i>No Chart-of-Accounts code mapped for: ' +
                escapeHtml(Array.from(new Set(missing)).join(', ')) + '. The FTLA will still be created, but its JEV will not — configure the code in Bank Account Management.</div>';
        }
        document.getElementById('fsPreviewBody').innerHTML = html;
    }

    // Step 2 — Confirm & Process runs the actual sweep.
    document.getElementById('fsConfirmBtn').addEventListener('click', function () {
        const btn = document.getElementById('fsProcessBtn');
        const rcId = document.getElementById('fsRegionSelect').value;
        const accountIds = fsPendingIds;
        if (!accountIds.length) { closeSweepPreview(); return; }
        const bookId = document.getElementById('fsPreviewBook').value;
        if (!bookId) { toast('Select a Book for the Journal Entry Vouchers.', true); return; }
        closeSweepPreview();
        btn.disabled = true;
        document.getElementById('fsHint').textContent = 'Processing…';
        fetch(BANK_MANAGEMENT_API + '/fund-sweep/process', { method: 'POST', headers: jsonHeaders(), body: JSON.stringify({ rc_id: rcId, account_ids: accountIds, book_id: bookId }) })
            .then(r => r.json())
            .then(function (json) {
                document.getElementById('fsHint').textContent = '';
                if (!json || !json.success) { toast((json && json.message) || 'Fund sweep failed.', true); return; }
                const created = json.data.created || [];
                const skipped = json.data.skipped || [];
                const resultsEl = document.getElementById('fsResults');
                resultsEl.style.display = '';
                let html = '';
                if (created.length) {
                    html += '<div style="color:#16a34a;font-weight:600;margin-bottom:4px;">Created ' + created.length + ' draft FTLA(s):</div>' +
                        '<ul style="margin:0 0 8px 18px;padding:0;">' + created.map(c => '<li>' + escapeHtml(c.account_name) + ' — ' + escapeHtml(c.ftla_number || '') +
                        (c.jev_no ? ' — JEV ' + escapeHtml(c.jev_no) + ' (Draft)' : '') +
                        (c.jev_error ? ' <span style="color:#dc2626;">— JEV not created: ' + escapeHtml(c.jev_error) + '</span>' : '') + '</li>').join('') + '</ul>';
                }
                if (skipped.length) {
                    html += '<div style="color:var(--fims-text-subtle);font-weight:600;margin-bottom:4px;">Skipped ' + skipped.length + ':</div>' +
                        '<ul style="margin:0;padding:0 0 0 18px;color:var(--fims-text-subtle);">' + skipped.map(s => '<li>' + escapeHtml(s.account_name) + (s.reason ? ' — ' + escapeHtml(s.reason) : ' — no balance or no Main Depository assigned') + '</li>').join('') + '</ul>';
                }
                resultsEl.innerHTML = html || 'Nothing to sweep.';
                toast(created.length ? 'Fund sweep prepared ' + created.length + ' draft FTLA(s).' : 'Nothing was eligible to sweep.');
                loadFundSweepPreview();
            })
            .catch(() => { document.getElementById('fsHint').textContent = ''; toast('Could not reach the server.', true); btn.disabled = false; });
    });

    // ── Boot ── no tabs to gate behind anymore — load immediately.
    loadRegions();
    loadFundSweepPreview();
})();
</script>
