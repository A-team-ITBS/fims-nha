<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_prq_api = Config('API.FIMS_URL');

// WHO MAY CREATE / EDIT / DELETE — decided by the user's office (uac.users.rc_id): the Financial Management Department (its rc_code
// 35-074-0000000-032 — compared by rc_code, not rc_id, whose format differs between datasets; rc_id 013 here) and the superadmin (the built-in
// administrator, or a user whose level list has -1). Everybody else — Accounting, every other office, a user with no RC — only views (the
// Create button, the rows' Edit / Delete and the View modal's Edit / Delete are not shown). The API enforces the same rule (the write routes of
// app/routes/pricing_requests.php answer 403 — GlobalService::isFmdUser / isSuperAdminUser). FAILS CLOSED: a failed lookup only views.
$_prq_userId = (int) CurrentUserID();
$_prq_canManage = $_prq_userId === -1 || in_array(-1, array_map('intval', explode(',', (string) CurrentUserLevel())), true);
if (!$_prq_canManage && $_prq_userId > 0) {
    try {
        $_prq_u = ExecuteRow(
            'SELECT u.user_level_id, rc.rc_code FROM uac.users u LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = '.$_prq_userId,
            'DB'
        ) ?: null;
        if ($_prq_u) {
            $_prq_canManage = in_array('-1', array_map('trim', explode(',', (string) ($_prq_u['user_level_id'] ?? ''))), true)
                || trim((string) ($_prq_u['rc_code'] ?? '')) === '35-074-0000000-032';
        }
    } catch (\Throwable $e) {
        $_prq_canManage = false;
        LogError('pricing-page: could not look up the current user\'s office / level — '.$e->getMessage());
    }
}
?>

<link rel="preconnect" href="https://fonts.googleapis.com" />
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
<link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@300;400;500;600;700&family=IBM+Plex+Mono:wght@400;600&display=swap" rel="stylesheet" />
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="prq-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="nha-hdr no-print">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
            </div>
            <div>
                <div class="nha-hdr-title">Pricing Requests</div>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button id="prq-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <?php if ($_prq_canManage) { /* FMD / superadmin only */ ?>
            <button id="prq-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Create a pricing request">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Create
            </button>
            <?php } ?>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="prq-filter-search" class="nha-filter-input" placeholder="Search project, remarks, assigned…">
                    <button class="nha-filter-clear-btn" id="prq-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="prq-filter-status">Status</label>
                <select id="prq-filter-status" class="nha-filter-input">
                    <option value="">All</option>
                    <option value="In Process / Pending">In Process / Pending</option>
                    <option value="For approval">For approval</option>
                    <option value="Approved">Approved</option>
                    <option value="Returned">Returned</option>
                </select>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Project</th>
                        <th>Type of Request</th>
                        <th>Status</th>
                        <th>Date Received</th>
                        <th>Total Days</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="prq-tbody">
                    <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="prq-from">0</span>–<span id="prq-to">0</span></strong> of <strong><span id="prq-total">0</span></strong></span>
            <div id="prq-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

<?php include __DIR__ . '/form/pricing-request-form.php'; ?>
<?php include __DIR__ . '/readone/pricing-request-readone.php'; ?>

</div><!-- /#prq-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   PRICING REQUESTS   prefix: prq_
═══════════════════════════════════════════════════════════════ */

const PRQ_API = '<?php echo $_prq_api; ?>' + '/pricing_requests';
const PRQ_PROJECT_API = '<?php echo $_prq_api; ?>' + '/project';
const PRQ_ATTACHMENT_API = '<?php echo $_prq_api; ?>' + '/pricing_request_attachments';
const PRQ_CAN_MANAGE = <?= json_encode($_prq_canManage) ?>;   // FMD / superadmin: Create, Edit, Delete; everybody else View only (the API refuses them too)

const $prq = id => document.getElementById(id);

/* payload key (= fims.pricing_requests column) → input id */
const PRQ_FIELDS = {
    project_code                : 'prq-project-code',
    type_of_request             : 'prq-type-of-request',
    status                      : 'prq-status',
    signed_by                   : 'prq-signed-by',
    assigned_to                 : 'prq-assigned-to',
    unsold_inventories          : 'prq-unsold-inventories',
    regional_office_id          : 'prq-regional-office-id',
    district_office_id          : 'prq-district-office-id',
    date_received               : 'prq-date-received',
    date_received_complete_docs : 'prq-date-received-complete-docs',
    date_forwarded_fsg          : 'prq-date-forwarded-fsg',
    days_with_fmd               : 'prq-days-with-fmd',
    date_forwarded_ogm          : 'prq-date-forwarded-ogm',
    days_with_fsg               : 'prq-days-with-fsg',
    date_approved_ogm           : 'prq-date-approved-ogm',
    days_with_ogm               : 'prq-days-with-ogm',
    total_days                  : 'prq-total-days',
    remarks                     : 'prq-remarks',
};
const PRQ_INT_FIELDS = ['regional_office_id', 'district_office_id', 'days_with_fmd', 'days_with_fsg', 'days_with_ogm', 'total_days'];

let prq_districts = [];   // every district option; filtered by the selected regional office
let prq_page = 1;
const PRQ_PAGE_SIZE = 15;
let prq_rows = {};        // id -> row of the page currently listed

function prq_bootstrap() {
    prq_bindEvents();
    // View only: the View modal (readone/pricing-request-readone.php) keeps Close alone, still on the right (its footer is space-between with Delete on the left)
    if (!PRQ_CAN_MANAGE) {
        ['prqv-btn-edit', 'prqv-btn-delete'].forEach(id => { const b = $prq(id); if (b) b.style.display = 'none'; });
        const closeGroup = $prq('prqv-btn-close')?.parentElement;
        if (closeGroup) closeGroup.style.marginLeft = 'auto';
    }
    // The selects must be filled before a record is opened for edit, or its office would save back as blank.
    prq_loadProjects();
    prq_loadOffices();
    prq_load();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', prq_bootstrap);
} else {
    prq_bootstrap();
}

function prq_bindEvents() {
    $prq('prq-add')?.addEventListener('click', () => prq_openModal());
    $prq('prq-refresh')?.addEventListener('click', prq_load);

    let searchTimer;
    const searchEl = $prq('prq-filter-search');
    const clearBtn = $prq('prq-search-clear');
    searchEl?.addEventListener('input', () => {
        if (clearBtn) clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { prq_page = 1; prq_load(); }, 300);
    });
    clearBtn?.addEventListener('click', () => {
        if (searchEl) { searchEl.value = ''; searchEl.focus(); }
        clearBtn.hidden = true;
        prq_page = 1; prq_load();
    });
    $prq('prq-filter-status')?.addEventListener('change', () => { prq_page = 1; prq_load(); });

    $prq('prq-modal-close')?.addEventListener('click', prq_closeModal);
    $prq('prq-cancel')?.addEventListener('click', prq_closeModal);
    $prq('prq-form')?.addEventListener('submit', prq_save);
    $prq('prq-regional-office-id')?.addEventListener('change', prq_renderDistricts);
    ['prq-date-received-complete-docs', 'prq-date-forwarded-fsg', 'prq-date-forwarded-ogm', 'prq-date-approved-ogm']
        .forEach(id => $prq(id)?.addEventListener('change', prq_recalcDays));
    $prq('prq-doc-add-upload')?.addEventListener('click', () => prq_addDocRow({ mode: 'upload' }));
    $prq('prq-doc-add-link')?.addEventListener('click', () => prq_addDocRow({ mode: 'link' }));
}

/* ── List ──────────────────────────────────────────────────── */
async function prq_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({
            search : $prq('prq-filter-search')?.value || '',
            status : $prq('prq-filter-status')?.value || '',
            page   : prq_page,
            limit  : PRQ_PAGE_SIZE,
        });
        const res  = await fetch(`${PRQ_API}/list?${params}`, { credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load pricing requests.');

        // Deleting/filtering can leave the current page past the end — step back once.
        const last = json.pagination?.last_page ?? 1;
        if (prq_page > last && last >= 1) { prq_page = last; return prq_load(); }

        prq_renderTable(json.data ?? []);
        prq_renderPagination(json.pagination ?? {});
    } catch (e) {
        prq_renderTable([]);
        prq_renderPagination({});
        prq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

function prq_renderTable(rows) {
    const tbody = $prq('prq-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No pricing requests found.</span></div></td></tr>';
        return;
    }
    const offset = (prq_page - 1) * PRQ_PAGE_SIZE;
    prq_rows = Object.fromEntries(rows.map(r => [r.id, r]));   // for prq_delete()'s confirmation text
    tbody.innerHTML = rows.map((r, i) => `<tr>
        <td class="nha-td-seq">${offset + i + 1}</td>
        <td>
            <div style="font-weight:600;">${prq_esc(r.project_name || r.project_code)}</div>
            <code class="nha-code">${prq_esc(r.project_code)}</code>
        </td>
        <td>${prq_esc(r.type_of_request) || '—'}</td>
        <td>${prq_esc(r.status) || '—'}</td>
        <td>${prq_esc(r.date_received) || '—'}</td>
        <td>${r.total_days ?? '—'}</td>
        <td>
            <button class="nha-btn-act view" onclick="prqv_open(${Number(r.id)})" title="View">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                View
            </button>
            ${PRQ_CAN_MANAGE ? `<button class="nha-btn-act edit" onclick="prq_edit(${Number(r.id)})" title="Edit">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </button>
            <button class="nha-btn-act danger" onclick="prq_delete(${Number(r.id)})" title="Delete">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Delete
            </button>` : ''}
        </td>
    </tr>`).join('');
}

function prq_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = PRQ_PAGE_SIZE } = p;
    $prq('prq-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $prq('prq-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $prq('prq-total').textContent = total;

    const container = $prq('prq-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="prq_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="prq_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="prq_goTo(${current_page + 1})">›</button>`;
}

function prq_goTo(page) {
    if (page < 1) return;
    prq_page = page;
    prq_load();
}

/* Delete — asks first; removes the request and its supporting documents. Resolves true when deleted. */
async function prq_delete(id) {
    if (!PRQ_CAN_MANAGE) return false;
    const r = prq_rows[id];
    const label = r ? `'${r.project_name || r.project_code}'${r.type_of_request ? ` (${r.type_of_request})` : ''}` : `#${id}`;
    if (!confirm(`Delete the pricing request for ${label}?\n\nIts supporting documents will be deleted too. This cannot be undone.`)) return false;

    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${PRQ_API}/delete/${encodeURIComponent(id)}`, { method: 'DELETE', credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to delete the pricing request.');

        prq_toast('Pricing request deleted successfully.', 'success');
        prq_load();
        return true;
    } catch (e) {
        prq_toast(e.message, 'error');
        return false;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Edit — read the full record first (the list rows carry no documents and may be stale). */
async function prq_edit(id) {
    if (!PRQ_CAN_MANAGE) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${PRQ_API}/read/${encodeURIComponent(id)}`, { credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the pricing request.');
        prq_openModal(json.data);
    } catch (e) {
        prq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Project select (project name shown, project_code saved) ── */
async function prq_loadProjects() {
    try {
        const res  = await fetch(`${PRQ_PROJECT_API}/all`, { credentials: 'same-origin' });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load projects.');
        prq_setProjects(json.data ?? []);
    } catch (e) {
        prq_toast(e.message, 'error');
    }
}

function prq_setProjects(rows) {
    const sel = $prq('prq-project-code');
    const cur = sel.value;
    sel.innerHTML = '<option value="">— Select project —</option>' + rows.map(p =>
        `<option value="${prq_esc(p.project_code)}">${prq_esc(p.project_name || p.project_code)} (${prq_esc(p.project_code)})</option>`
    ).join('');
    sel.value = cur;
}

/* ── Office selects (uac.offices) ──────────────────────────────
   /pricing_requests/offices returns every office with its parent_office_id.
   Regional office = an office that has child offices; district office = an
   office that has a parent (the list follows the selected region). */
async function prq_loadOffices() {
    try {
        const res  = await fetch(`${PRQ_API}/offices`, { credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load offices.');
        const offices = json.data ?? [];
        const parentIds = new Set(offices.filter(o => o.parent_office_id != null).map(o => String(o.parent_office_id)));
        prq_setDistrictOffices(offices.filter(o => o.parent_office_id != null));
        prq_setRegionalOffices(offices.filter(o => parentIds.has(String(o.office_id))));
    } catch (e) {
        prq_toast(e.message, 'error');
    }
}
function prq_setRegionalOffices(rows) {
    const sel = $prq('prq-regional-office-id');
    const cur = sel.value;
    sel.innerHTML = '<option value="">— none —</option>' + rows.map(o =>
        `<option value="${Number(o.office_id)}">${prq_esc(o.office_name)}</option>`
    ).join('');
    sel.value = cur;
    prq_renderDistricts();
}

function prq_setDistrictOffices(rows) {
    prq_districts = rows;
    prq_renderDistricts();
}

/* District list follows the selected regional office (district.parent_office_id). */
function prq_renderDistricts() {
    const region = $prq('prq-regional-office-id').value;
    const sel    = $prq('prq-district-office-id');
    const cur    = sel.value;
    const list   = region ? prq_districts.filter(d => String(d.parent_office_id) === String(region)) : [];
    sel.innerHTML = '<option value="">— none —</option>' + list.map(d =>
        `<option value="${Number(d.office_id)}">${prq_esc(d.office_name)}</option>`
    ).join('');
    sel.value = list.some(d => String(d.office_id) === cur) ? cur : '';
}

/* ── Modal ─────────────────────────────────────────────────── */
function prq_openModal(row = null) {
    if (!PRQ_CAN_MANAGE) return;
    prq_hideErr();
    $prq('prq-form').reset();
    $prq('prq-id').value = row?.id || '';
    $prq('prq-modal-title').textContent = row ? 'Pricing Request — Edit Entry' : 'Pricing Request — New Entry';

    if (row) {
        for (const [key, id] of Object.entries(PRQ_FIELDS)) {
            $prq(id).value = row[key] ?? '';
        }
        prq_renderDistricts();
        $prq('prq-district-office-id').value = row.district_office_id ?? '';

        // type_of_request / status are free text in the DB — keep a value that is not in the list selectable.
        [['prq-type-of-request', row.type_of_request], ['prq-status', row.status]].forEach(([selId, val]) => {
            const sel = $prq(selId);
            if (val && sel.value !== val) {
                sel.insertAdjacentHTML('beforeend', `<option value="${prq_esc(val)}">${prq_esc(val)}</option>`);
                sel.value = val;
            }
        });
    }
    prq_clearDocRows();
    if (row?.id) prq_loadDocs(row.id);
    $prq('prq-overlay').classList.add('open');
}

function prq_closeModal() {
    $prq('prq-overlay').classList.remove('open');
    $prq('prq-form').reset();
    prq_renderDistricts();
    prq_clearDocRows();
    prq_hideErr();
}

function prq_showErr(msg) {
    const el = $prq('prq-err');
    el.textContent = msg;
    el.style.display = 'block';
}
function prq_hideErr() {
    $prq('prq-err').style.display = 'none';
}

/* ── Save ──────────────────────────────────────────────────── */
async function prq_save(ev) {
    ev.preventDefault();
    prq_hideErr();
    const id = $prq('prq-id').value;

    const payload = {};
    for (const [key, inputId] of Object.entries(PRQ_FIELDS)) {
        const v = $prq(inputId).value.trim();
        payload[key] = v === '' ? null : (PRQ_INT_FIELDS.includes(key) ? Number(v) : v);
    }
    if (payload.unsold_inventories !== null) payload.unsold_inventories = Number(payload.unsold_inventories);

    if (!payload.project_code) { prq_showErr('Project Name is required.'); return; }

    const docFiles = [];
    payload.supporting_documents = prq_getDocPayload(docFiles);

    window.PagePreloader?.show();
    try {
        const url = id ? `${PRQ_API}/update/${encodeURIComponent(id)}` : `${PRQ_API}/add`;
        // PHP only populates $_FILES/multipart bodies on POST — an edit normally
        // PUTs, but switches to POST when there is a new file to carry.
        const method = (id && !docFiles.length) ? 'PUT' : 'POST';
        let fetchOpts;
        if (docFiles.length) {
            const fd = new FormData();
            fd.append('data', JSON.stringify(payload));
            docFiles.forEach((f, i) => fd.append('doc_file_' + i, f));
            fetchOpts = { method, credentials: 'same-origin', body: fd };
        } else {
            fetchOpts = { method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) };
        }
        const res  = await fetch(url, fetchOpts);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save the pricing request.');

        prq_toast(`Pricing request ${id ? 'updated' : 'created'} successfully.`, 'success');
        prq_closeModal();
        if (!id) prq_page = 1;   // a new request is listed first
        prq_load();
    } catch (e) {
        prq_showErr(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Turnaround days ───────────────────────────────────────────
   (c) days with FMD = (a) → (b)      (e) days with FSG = (b) → (d)
   (g) days with OGM = (d) → (f)      (h) total         = (c) + (e) + (g)
   Working days (Mon–Fri) after the start date up to and including the end
   date, so the same day = 0. Blank when a date is missing or the end is
   before the start. There is no holiday table yet: add 'YYYY-MM-DD' strings
   to PRQ_HOLIDAYS to exclude them. */
const PRQ_HOLIDAYS = [];

function prq_workingDays(from, to) {
    if (!from || !to) return '';
    const start = new Date(from + 'T00:00:00');
    const end   = new Date(to + 'T00:00:00');
    if (isNaN(start) || isNaN(end) || end < start) return '';
    let days = 0;
    for (const d = new Date(start); d < end; ) {
        d.setDate(d.getDate() + 1);
        const dow = d.getDay();
        const iso = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        if (dow !== 0 && dow !== 6 && !PRQ_HOLIDAYS.includes(iso)) days++;
    }
    return days;
}

function prq_recalcDays() {
    const a = $prq('prq-date-received-complete-docs').value;
    const b = $prq('prq-date-forwarded-fsg').value;
    const d = $prq('prq-date-forwarded-ogm').value;
    const f = $prq('prq-date-approved-ogm').value;

    const c = prq_workingDays(a, b);
    const e = prq_workingDays(b, d);
    const g = prq_workingDays(d, f);
    $prq('prq-days-with-fmd').value = c;
    $prq('prq-days-with-fsg').value = e;
    $prq('prq-days-with-ogm').value = g;
    $prq('prq-total-days').value    = (c === '' && e === '' && g === '') ? '' : (Number(c) || 0) + (Number(e) || 0) + (Number(g) || 0);
}

/* ── Supporting Documents ──────────────────────────────────────
   Staged client-side until Save (sent as doc_file_N parts + a
   supporting_documents list), except deleting an already-saved
   attachment, which is an immediate server action.
   Mirrors the Budget Request modal (bgr_*Doc* in budget-req-form.php). */
const PRQ_DOC_MAX_BYTES = 20 * 1024 * 1024; // 20 MB
const PRQ_DOC_ALLOWED_EXT = new Set(['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif']);
let prq_docRowSeq = 0;

function prq_syncDocTable() {
    $prq('prq-doc-tbl').style.display = $prq('prq-doc-tbody').querySelector('tr') ? '' : 'none';
}

function prq_clearDocRows() {
    $prq('prq-doc-tbody').innerHTML = '';
    prq_syncDocTable();
}

/* Existing attachments of a saved request (edit). */
async function prq_loadDocs(pricingRequestId) {
    try {
        const params = new URLSearchParams({ pricing_request_id: pricingRequestId });
        const res  = await fetch(`${PRQ_ATTACHMENT_API}/list?${params}`, { credentials: 'same-origin' });
        const json = await res.json();
        if (!json.success) return;
        (json.data || []).forEach(a => prq_addDocRow({
            mode: a.storage_key ? 'upload' : 'link',
            name: a.document_name,
            attachmentId: a.attachment_id,
            viewUrl: a.view_url,
            link: a.external_link || '',
        }));
    } catch (e) { /* the documents list is optional — leave the form usable */ }
}

// opts: { mode: 'upload'|'link', name?, attachmentId?, viewUrl?, link? }
function prq_addDocRow(opts) {
    const rowId  = 'prq-doc-row-' + (++prq_docRowSeq);
    const fileId = rowId + '-file';
    const tr = document.createElement('tr');
    tr.id = rowId;
    tr.dataset.mode = opts.mode;
    if (opts.attachmentId) tr.dataset.attachmentId = opts.attachmentId;

    const open = opts.viewUrl
        ? `<a href="${prq_esc(opts.viewUrl)}" target="_blank" rel="noopener" class="prq-doc-open">Open ↗</a>` : '';
    const panel = opts.mode === 'link'
        ? `<div class="prq-doc-panel">
               <input type="text" class="prq-input prq-doc-link" value="${prq_esc(opts.link || '')}" placeholder="https://drive.google.com/…" style="font-size:12px;padding:6px 9px;">
               ${open}
           </div>`
        : `<div class="prq-doc-panel">
               <input type="file" id="${fileId}" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.gif" style="display:none;">
               <button type="button" class="prq-doc-upload-btn">${opts.attachmentId ? prq_esc(opts.name) : 'Choose File'}</button>
               <span class="prq-doc-uploaded-name">${opts.attachmentId ? prq_esc(opts.name) : ''}</span>
               ${open}
           </div>`;

    tr.innerHTML = `
        <td><input type="text" class="prq-input prq-doc-name" value="${prq_esc(opts.name || '')}" placeholder="Document name" style="font-size:12.5px;padding:6px 9px;"></td>
        <td>${panel}</td>
        <td><button type="button" class="prq-doc-remove" title="Remove document">&times;</button></td>`;
    $prq('prq-doc-tbody').appendChild(tr);
    prq_syncDocTable();

    if (opts.mode === 'upload' && !opts.attachmentId) {
        const fileInput = tr.querySelector(`#${fileId}`);
        tr.querySelector('.prq-doc-upload-btn').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => prq_handleDocFile(fileInput, tr));
    } else if (opts.mode === 'link') {
        tr.querySelector('.prq-doc-link').addEventListener('input', ev => prq_onDocLinkInput(ev.target));
    }
    tr.querySelector('.prq-doc-remove').addEventListener('click', () => prq_removeDocRow(tr));
    return tr;
}

function prq_handleDocFile(input, row) {
    const file = input.files[0];
    if (!file) return;

    const ext = file.name.split('.').pop().toLowerCase();
    if (!PRQ_DOC_ALLOWED_EXT.has(ext)) {
        prq_toast(`File type not allowed. Accepted: ${[...PRQ_DOC_ALLOWED_EXT].join(', ')}`, 'error');
        input.value = '';
        return;
    }
    if (file.size > PRQ_DOC_MAX_BYTES) {
        prq_toast(`File too large — max is ${PRQ_DOC_MAX_BYTES / 1024 / 1024} MB.`, 'error');
        input.value = '';
        return;
    }

    row._fileObj = file;
    const nameInput = row.querySelector('.prq-doc-name');
    if (nameInput && !nameInput.value.trim()) nameInput.value = file.name.replace(/\.[^.]+$/, '');
    row.querySelector('.prq-doc-uploaded-name').textContent = file.name;
    row.querySelector('.prq-doc-upload-btn').textContent = 'Re-select';
}

function prq_onDocLinkInput(input) {
    const panel = input.closest('.prq-doc-panel');
    let anchor = panel.querySelector('a.prq-doc-open');
    const link = input.value.trim();
    if (link) {
        if (!anchor) {
            anchor = document.createElement('a');
            anchor.className = 'prq-doc-open';
            anchor.target = '_blank';
            anchor.rel = 'noopener';
            anchor.textContent = 'Open ↗';
            panel.appendChild(anchor);
        }
        anchor.href = link;
    } else if (anchor) {
        anchor.remove();
    }
}

async function prq_removeDocRow(row) {
    const attachmentId = row.dataset.attachmentId;
    if (attachmentId) {
        if (!confirm('Delete this document now? This cannot be undone.')) return;
        try {
            const res  = await fetch(`${PRQ_ATTACHMENT_API}/delete/${attachmentId}`, { method: 'DELETE', credentials: 'same-origin' });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to delete document.');
            prq_toast('Document deleted successfully.', 'success');
        } catch (e) {
            prq_toast(e.message, 'error');
            return;
        }
    }
    row.remove();
    prq_syncDocTable();
}

// Builds the supporting_documents list, pushing staged File objects onto fileList
// (doc_file_N index = position in fileList).
function prq_getDocPayload(fileList) {
    const docs = [];
    for (const row of $prq('prq-doc-tbody').querySelectorAll('tr')) {
        const name = row.querySelector('.prq-doc-name')?.value.trim() || '';
        const attachmentId = row.dataset.attachmentId;
        if (attachmentId) {
            docs.push({ attachment_id: Number(attachmentId), document_name: name });
        } else if (row.dataset.mode === 'upload' && row._fileObj) {
            docs.push({ file_index: fileList.length, document_name: name });
            fileList.push(row._fileObj);
        } else if (row.dataset.mode === 'link') {
            const link = row.querySelector('.prq-doc-link')?.value.trim() || '';
            if (link) docs.push({ link, document_name: name });
        }
    }
    return docs;
}

/* ── Helpers ───────────────────────────────────────────────── */
function prq_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}

function prq_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const color = colors[type] || colors.info;
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${color};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
    const span = document.createElement('span');
    span.style.flex = '1';
    span.textContent = msg;
    const close = document.createElement('button');
    close.innerHTML = '&times;';
    close.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
    close.onclick = () => t.remove();
    t.append(span, close);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
