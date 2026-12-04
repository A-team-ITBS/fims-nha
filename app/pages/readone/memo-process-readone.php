<?php
/**
 * The details modal of the Memo Request list (memo-req-page.php), in two modes — the page includes it for every user:
 *   View     mpr_open(id, true)  — the "View" action of a row's Actions menu, for everybody: the details only, read-only,
 *            never any Return / Endorse / Approve button (not even for an FMD user who could decide the request).
 *   Process  mpr_open(id)        — the "Process" action, Financial Management Department (FMD) users and superadmins only (the
 *            page only offers it to them, and the API refuses anyone else: PATCH /budget_allocation/process/{id} answers 403):
 *            the same details plus the decision buttons described below.
 *
 * It reads the request (GET /budget_allocation/read/{id}) and shows its
 * details read-only: the request itself, Program / Sub-Program / Project, PR / PO, the purpose, the budget
 * allocation lines and the supporting documents.
 *
 * The review is a chain of four steps, each acted on by one user level (BudgetAllocationService::REVIEW_STEPS):
 *   For Review (Budget Officer — shared with BudgetReqService's own chain, not an FMD-only level) -> For Division
 *   Chief (FMD Division Chief) -> For Division Manager (FMD Division Manager) -> For Department Manager
 *   (FMD Department Manager) -> Approved
 * The read answers with data.review { in_review, actor, next_status, is_final, can_decide } for the logged-in user.
 *
 * Tabs — once a CAF has been saved for an RFA (form/caf-form.php -> fims.caf), the modal gets two tabs under its header: "Details"
 * (the default: everything above) and "CAF" (what the CAF is about — the RFA's Program, Sub-Program, Project and its purpose /
 * description — then the CAF's own details: number, document type, fiscal year, date created, and its lines with the CAF Amount). The CAFs are read from GET /caf/all?allocation_id={id} right after the request itself; an RFA can
 * have more than one, each shown in turn on the CAF tab. An RFA with no CAF, and every CBA / LAA, shows no tabs and no CAF request
 * is even made for them — the modal is exactly as it was. The tabs are in both modes (View and Process); the footer buttons are the
 * same on either tab.
 *
 * Print — ONE Print button in the footer. A CBA / LAA, or an RFA with no CAF, has one thing to print, so the button ("Print CBA",
 * "Print RFA", …) prints it. An RFA that has a CAF has two: the button then reads "Print ▾" and opens a small menu — "Print RFA" /
 * "Print CAF" (one "Print CAF n of N" per CAF when there are several). Printing goes through the page's mrq_printAllocation() /
 * mrq_printCaf() -> the shared print preview (readone/print-preview-readone.php), which memo-req-page.php lifts above this modal;
 * while it is open, this modal's own Escape and Tab handling stand aside so they do not close this modal or steal the focus.
 *
 * Footer — Return and Endorse / Approve appear only when review.can_decide: the request is at a step of the chain AND the
 * user holds that step's user level (the API enforces both again); otherwise the modal is a read-only view with Close,
 * which says who the request is waiting for:
 *   Endorse  PATCH /budget_allocation/process/{id} { decision: "approve" } at the first two steps: status -> the next one.
 *   Approve  the same call at the last step: status -> "Approved", and the request is given its ALLOCATION NUMBER, by
 *            allocation type and document type (CBA / RFA / LAA; RFA 57 for COE, 87 for CO), in the same step. The
 *            number is not shown before that: it is only generated then.
 *   Return   { decision: "return", remarks } at any step, ONE step back: the Department Manager's goes to "Returned to Division
 *            Manager", the Division Manager's to "Returned to Division Chief" and the Division Chief's to "Returned to
 *            Budget Officer" — those statuses are steps of the chain too, so that user sees Endorse / Return again; the
 *            Budget Officer's goes to "Returned", back to the
 *            requesting office. No number. EVERY return needs REMARKS — the box under the details (required, at most
 *            2000 characters; checked here and by the API), saved on fims.budget_allocation.remarks. On a request that is
 *            back with someone ("Returned…") the last return's remarks show in a card at the top, in View mode too, so the
 *            requesting office sees why it came back.
 * Both ask for a confirmation first. After either the modal closes, a message says what happened (with the number, for an
 * approval) and the list reloads.
 *
 * Self-contained styling (mpr-*): it does not depend on the shared stylesheet, so a missing or older cached copy of it can
 * never turn this into an inline block (the same safeguard the memo form has). Depends on these from memo-req-page.php:
 * mrq_request, mrq_esc, mrq_money, mrq_statusBadge, mrq_statusColor, mrq_refOf, mrq_toast, mrq_load and MRQ_API.
 */
?>

<style>
.mpr-overlay { display:none;position:fixed;inset:0;z-index:9060;padding:16px;box-sizing:border-box;align-items:center;justify-content:center;
    background:rgba(15,32,69,.55);font-family:'IBM Plex Sans',sans-serif; }
.mpr-overlay.open { display:flex; }
.mpr-modal { display:flex;flex-direction:column;max-height:100%;overflow:hidden;border-radius:14px;
    background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text, #1A1B21);box-shadow:0 24px 64px rgba(0,0,0,.35); }
.mpr-hdr { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;
    background:var(--afims-heading-fill, #000E3E);color:#fff; }
.mpr-title { margin:0;font-size:15px;font-weight:600;color:inherit; }
.mpr-ref { margin-left:8px;font-family:'IBM Plex Mono',monospace;font-weight:600;letter-spacing:.02em;color:#C7D4F5; }
.mpr-status { margin-left:12px;vertical-align:1px; }
.mpr-close { width:30px;height:30px;font-size:20px;line-height:1;color:#fff;cursor:pointer;border-radius:8px;
    background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25); }
.mpr-close:hover { background:rgba(255,255,255,.22); }
/* Details | CAF tab bar (only for an RFA that has a CAF — see mpr_renderTabs()); sits under the header, outside the scrolling body */
.mpr-tabs { display:flex;flex-shrink:0;gap:4px;padding:0 20px;background:var(--afims-surface, #FFFFFF);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.mpr-tabs[hidden] { display:none; }
.mpr-tab { margin-bottom:-1px;padding:11px 16px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;
    color:var(--afims-text-secondary, #475569);background:none;border:none;border-bottom:2px solid transparent; }
.mpr-tab:hover { color:var(--afims-heading-fill, #000E3E); }
.mpr-tab.is-active { color:var(--afims-heading-fill, #000E3E);border-bottom-color:var(--afims-primary, #0035A9); }
.mpr-tab-count { display:inline-block;min-width:18px;margin-left:5px;padding:0 5px;font-size:11px;line-height:18px;text-align:center;border-radius:9px;
    color:#fff;background:var(--afims-primary, #0035A9); }
.mpr-body { padding:18px 20px 6px;overflow-y:auto; }
/* Details (left) + live Print Preview (right) side by side — mpr_loadPreview(). Only the left column shows at all
   for a type/user the Print button is itself hidden for (mpr-preview-pane stays [hidden], mpr-split stays one column). */
.mpr-split { display:flex;min-height:0;flex:1 1 auto;overflow:hidden; }
.mpr-body-col { flex:1 1 50%;min-width:0;display:flex;flex-direction:column;overflow-y:auto; }
.mpr-preview-pane { flex:1 1 50%;min-width:0;display:flex;flex-direction:column;
    border-left:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF); }
.mpr-preview-pane[hidden] { display:none; }
.mpr-preview-hdr { flex-shrink:0;padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.mpr-preview-frame { flex:1 1 auto;width:100%;border:none;background:#fff; }
.mpr-preview-frame[hidden] { display:none; }
.mpr-preview-msg { padding:18px;text-align:center;font-size:12.5px;color:#8A94A6; }
.mpr-preview-msg[hidden] { display:none; }
@media (max-width:991.98px) {
    .mpr-split { flex-direction:column;overflow-y:auto; }
    .mpr-body-col { overflow-y:visible; }
    .mpr-preview-pane { border-left:none;border-top:1px solid var(--afims-border, #E4ECF2);min-height:420px; }
}
.mpr-card { margin-bottom:14px;padding:14px 18px;background:var(--afims-surface, #FFFFFF);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:12px; }
/* font-weight is already maxed at 900 — the typeface has no heavier file for the browser to pick, so a further
   "bolder" request is synthesized with a text-stroke (thickens the glyph outline) rather than a weight number. */
.mpr-card-title { margin:0 0 10px;padding-bottom:10px;font-size:14px;font-weight:900;letter-spacing:.05em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569);border-bottom:1px solid var(--afims-border, #E4ECF2);
    -webkit-text-stroke:.5px currentColor; }
.mpr-row { display:grid;grid-template-columns:190px minmax(0,1fr);gap:12px;align-items:baseline;padding:4px 0;font-size:13px; }
.mpr-k { font-weight:600;color:var(--afims-text-secondary, #475569); }
.mpr-v { overflow-wrap:anywhere; }
.mpr-muted { color:#8A94A6; }
.mpr-code { display:inline-block;padding:2px 7px;font:600 11px/1.4 'IBM Plex Mono',monospace;color:#1D4ED8;
    background:var(--afims-surface, #FFFFFF);border:1px solid #E6EBF6;border-radius:4px; }
.mpr-num { font:700 13px/1.4 'IBM Plex Mono',monospace;letter-spacing:.02em; }
.mpr-sub { margin-top:2px;font-size:11.5px;color:#8A94A6; }
/* The Review Step row's 4-box chain (mpr_reviewStepGrid()) — Budget Officer / Division Chief / Division Manager /
   Department Manager, in order; the current one highlighted, everything before it checked off as done. */
.mpr-steps-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:8px;max-width:480px;margin-bottom:6px; }
.mpr-step-card { padding:8px 12px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:var(--afims-surface, #FFFFFF); }
.mpr-step-card.is-current { border-color:var(--afims-primary, #0035A9);background:color-mix(in srgb, var(--afims-primary, #0035A9) 6%, var(--afims-surface, #FFFFFF)); }
.mpr-step-card.is-done { opacity:.65; }
.mpr-step-role { font-size:12.5px;font-weight:700;color:var(--afims-heading, #000E3E); }
.mpr-step-sub { margin-top:2px;font-size:11px;color:#8A94A6; }
.mpr-step-card.is-current .mpr-step-sub { color:var(--afims-primary, #0035A9);font-weight:600; }
.mpr-step-check { color:#16A34A;font-weight:700; }
@media (max-width:520px) { .mpr-steps-grid { grid-template-columns:1fr;max-width:none; } }
.mpr-desc { white-space:pre-wrap;font-size:13px;line-height:1.55; }
.mpr-tbl-wrap { overflow-x:auto;border:1px solid var(--afims-border, #E4ECF2);border-radius:10px; }
.mpr-tbl { width:100%;border-collapse:collapse;font-size:12.5px; }
.mpr-tbl th { padding:9px 12px;text-align:left;font-size:11px;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap;
    color:var(--afims-text-secondary, #475569);background:var(--afims-surface-subtle, #F4F7FA); }
.mpr-tbl td { padding:9px 12px;vertical-align:top;border-top:1px solid var(--afims-border, #E4ECF2); }
.mpr-tbl .mpr-amt { text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums; }
.mpr-tbl tfoot td { font-weight:700;background:var(--afims-surface-subtle, #F4F7FA); }
.mpr-fmd-chk { width:16px;height:16px;cursor:pointer; }
.mpr-empty, .mpr-loading { padding:14px;text-align:center;font-size:12.5px;color:#8A94A6; }
.mpr-docs { margin:0;padding-left:18px;font-size:13px; }
.mpr-docs a { color:#1D4ED8;text-decoration:none; }
.mpr-docs a:hover { text-decoration:underline; }
/* Purpose / Description is editable in Process mode (any FMD reviewer, not just the current step's actor),
   read-only in View mode. Saved together with Endorse / Return / Approve — see mpr_decide(). */
.mpr-desc-input { display:block;width:100%;min-height:70px;padding:8px 10px;font:13px/1.55 inherit;color:inherit;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;resize:vertical;box-sizing:border-box; }
/* Budget Details card (mpr_budgetDetailsCard()) — 3-column grid of read-only boxes, mirroring the Memo Request
   form's own "COB Balance" look (form/budget-allocation-form.php's .baa-earmarks-balance). */
.mpr-bd-sub { margin-bottom:10px;font-size:12.5px;color:#8A94A6; }
.mpr-bd-grid { display:grid;grid-template-columns:repeat(3, minmax(0,1fr));gap:12px; }
.mpr-bd-label { margin-bottom:4px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569); }
.mpr-bd-box { padding:8px 10px;font-size:13px;font-variant-numeric:tabular-nums;color:var(--afims-text, #1A1B21);
    background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.mpr-bd-box.is-strong { font-weight:700; }
@media (max-width:640px) { .mpr-bd-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
/* Purpose and Description card: Purpose (left) + Description (right), same two-column layout as the
   Memo Request form's own Purpose and Description section (form/budget-allocation-form.php). CBA only — RFA / LAA
   show a single "Description / Nature of Request" card instead (mpr_render()), same as that form's own section
   does for those two types; .mpr-pd-grid is unused there. */
.mpr-pd-grid { display:grid;grid-template-columns:repeat(2, minmax(0,1fr));gap:14px; }
.mpr-pd-label { margin-bottom:4px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569); }
@media (max-width:640px) { .mpr-pd-grid { grid-template-columns:1fr; } }
/* Remarks of a Return: the box the reviewer types them in (Process mode, on their own step), and — on a request that was
   returned — the card that shows the last return's remarks (in View mode too). */
.mpr-desc-input.is-invalid { border-color:#DC3545;box-shadow:0 0 0 3px rgba(220,53,69,.15); }
.mpr-card-returned { background:#FFF8EB;border-color:#F59E0B; }
.mpr-card-returned .mpr-card-title { color:#92400E; }
.mpr-hint { margin:0 0 8px;font-size:12px;color:#8A94A6; }
.mpr-err { margin:0 0 12px;padding:8px 10px;font-size:12.5px;border-radius:7px;background:#FAE1E3;color:#8F222D; }
.mpr-err[hidden] { display:none; }
.mpr-foot { display:flex;justify-content:flex-end;gap:10px;padding:12px 20px;background:var(--afims-surface, #FFFFFF);
    border-top:1px solid var(--afims-border, #E4ECF2); }
.mpr-btn { padding:8px 18px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;border-radius:8px;border:1px solid transparent; }
.mpr-btn[hidden] { display:none; }
/* The footer's Print button, and — for an RFA that has a CAF — the little menu it opens upwards: Print RFA / Print CAF. */
.mpr-print { position:relative; }
.mpr-print[hidden] { display:none; }
.mpr-btn.has-menu::after { content:'';display:inline-block;margin-left:8px;vertical-align:middle;border:4px solid transparent;border-top-color:currentColor;border-bottom:0; }
.mpr-print-menu { position:absolute;left:0;bottom:calc(100% + 6px);z-index:5;min-width:200px;padding:4px;background:var(--afims-surface, #FFFFFF);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.16); }
.mpr-print-menu[hidden] { display:none; }
.mpr-print-item { display:flex;align-items:center;justify-content:space-between;gap:14px;width:100%;padding:8px 12px;font-family:inherit;font-size:13px;
    font-weight:500;text-align:left;white-space:nowrap;cursor:pointer;color:var(--afims-text, #1A1B21);background:none;border:none;border-radius:7px; }
.mpr-print-item:hover, .mpr-print-item:focus-visible { background:var(--afims-surface-subtle, #F4F7FA);outline:none; }
.mpr-print-item small { font-size:11px;font-weight:400;color:#8A94A6; }
.mpr-btn[disabled] { opacity:.6;cursor:not-allowed; }
.mpr-btn-ghost { color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border-color:var(--afims-border, #E4ECF2); }
.mpr-btn-ghost:hover:not([disabled]) { background:var(--afims-surface-subtle, #F4F7FA); }
/* Return / Approve are tinted with the colours of the statuses they give (settings_status.color), set per button as --mpr-c */
.mpr-btn-return { color:var(--mpr-c, #B45309);background:var(--afims-surface, #FFFFFF);border-color:var(--mpr-c, #F59E0B); }
.mpr-btn-return:hover:not([disabled]) { background:color-mix(in srgb, var(--mpr-c, #F59E0B) 10%, #fff); }
.mpr-btn-approve { color:#fff;background:var(--mpr-c, #16A34A);border-color:var(--mpr-c, #16A34A); }
.mpr-btn-approve:hover:not([disabled]) { opacity:.92; }
@media (max-width:640px) { .mpr-row { grid-template-columns:1fr;gap:2px; } }
/* Dark mode: --afims-text-secondary is not defined by the theme, so the labels above fell back to the light-mode
   slate (#475569) — near-invisible on the dark surface. Use the theme's muted text colour instead. */
html.afims-dark[data-bs-theme="dark"] .mpr-k,
html.afims-dark[data-bs-theme="dark"] .mpr-card-title,
html.afims-dark[data-bs-theme="dark"] .mpr-pd-label,
html.afims-dark[data-bs-theme="dark"] .mpr-bd-label,
html.afims-dark[data-bs-theme="dark"] .mpr-tbl th,
html.afims-dark[data-bs-theme="dark"] .mpr-tab { color:var(--afims-text-muted, #AAAFBE); }
html.afims-dark[data-bs-theme="dark"] .mpr-tab:hover,
html.afims-dark[data-bs-theme="dark"] .mpr-tab.is-active { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .mpr-muted,
html.afims-dark[data-bs-theme="dark"] .mpr-sub,
html.afims-dark[data-bs-theme="dark"] .mpr-hint,
html.afims-dark[data-bs-theme="dark"] .mpr-empty,
html.afims-dark[data-bs-theme="dark"] .mpr-loading,
html.afims-dark[data-bs-theme="dark"] .mpr-step-sub,
html.afims-dark[data-bs-theme="dark"] .mpr-bd-sub { color:#9AA3B5; }
/* Code chips (RR no., RC code, program / project codes, account code): the light-mode dark blue on a near-white
   border was unreadable on the dark surface — use the theme's light blue text on a soft blue fill. */
html.afims-dark[data-bs-theme="dark"] .mpr-code { color:#FFFFFF;background:#3861BC;border-color:#5B7FCF; }
/* Allocation Type / Document Type badges (shared .nha-bdg classes — only restyled inside this modal) */
html.afims-dark[data-bs-theme="dark"] .mpr-modal .nha-bdg-blue { color:#FFFFFF;background:#3861BC; }
html.afims-dark[data-bs-theme="dark"] .mpr-modal .nha-bdg-gray { color:#FFFFFF;background:#4A5270; }
html.afims-dark[data-bs-theme="dark"] .mpr-docs a { color:var(--afims-primary-text, #94AADB); }
/* SARO (RFA only) — editable in Process mode (any FMD reviewer), same latitude as Purpose / Description above;
   read-only in View mode. Saved together with Endorse / Return / Approve — see mpr_decide(). */
.mpr-saro-wrap { position:relative;max-width:420px; }
.mpr-saro-input { display:block;width:100%;padding:8px 10px;font:13px/1.4 inherit;color:inherit;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-sizing:border-box; }
.mpr-saro-input:disabled { background:var(--afims-surface-subtle, #F4F7FA);color:#8A94A6; }
.mpr-saro-dd { display:none;position:absolute;top:calc(100% + 4px);left:0;right:0;z-index:20;max-height:220px;overflow-y:auto;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
.mpr-saro-dd.open { display:block; }
.mpr-saro-item { padding:8px 12px;font-size:13px;cursor:pointer; }
.mpr-saro-item:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.mpr-saro-item .mpr-sub { margin-top:1px; }
/* the picked SARO's current balance beside this RFA's amount (mpr_saroRenderBalance()) — red when the RFA is more than what is left */
.mpr-saro-bal { display:grid;grid-template-columns:repeat(3, minmax(0, 1fr));gap:1px;margin-top:8px;overflow:hidden;
    background:var(--afims-border, #E4ECF2);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px; }
.mpr-saro-bal[hidden], .mpr-saro-alert[hidden] { display:none; }
.mpr-saro-bal-cell { display:flex;flex-direction:column;gap:2px;padding:8px 12px;background:var(--afims-surface, #FFFFFF); }
.mpr-saro-bal-k { font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--afims-text-muted, #62657E); }
.mpr-saro-bal-v { font:600 14px/1.3 'IBM Plex Mono', monospace;color:var(--afims-heading, #000E3E);overflow-wrap:anywhere; }
.mpr-saro-bal.is-short .mpr-saro-bal-cell:last-child { background:rgba(220, 53, 69, .08); }
.mpr-saro-bal.is-short .mpr-saro-bal-cell:last-child .mpr-saro-bal-v { color:var(--afims-danger, #DC3545); }
.mpr-saro-alert { margin:8px 0 0;padding:8px 12px;font-size:12.5px;font-weight:500;line-height:1.45;color:var(--afims-danger, #DC3545);
    background:rgba(220, 53, 69, .08);border:1px solid rgba(220, 53, 69, .35);border-radius:8px; }
@media (max-width:640px) { .mpr-saro-bal { grid-template-columns:1fr; } }
html.afims-dark[data-bs-theme="dark"] .mpr-saro-bal-cell { background:var(--afims-surface, #1A1F38); }
html.afims-dark[data-bs-theme="dark"] .mpr-saro-bal-v { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .mpr-saro-input,
html.afims-dark[data-bs-theme="dark"] .mpr-saro-dd { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .mpr-saro-item:hover { background:var(--afims-primary-soft, #0F2456); }
</style>

<!-- ── MEMO REQUEST: DETAILS MODAL (View / Process) ───────── -->
<div id="mpr-overlay" class="mpr-overlay">
    <div class="mpr-modal u-modal-lg" id="mpr-modal" role="dialog" aria-modal="true" aria-labelledby="mpr-title">
        <div class="mpr-hdr">
            <h3 class="mpr-title" id="mpr-title"><span id="mpr-title-text">Process Memo Request</span><span class="mpr-ref" id="mpr-ref"></span><span class="mpr-status" id="mpr-status"></span></h3>
            <button type="button" class="mpr-close" id="mpr-close" aria-label="Close">&times;</button>
        </div>
        <div class="mpr-tabs" id="mpr-tabs" role="tablist" aria-label="Memo request sections" hidden></div>
        <div class="mpr-split" id="mpr-split">
            <div class="mpr-body-col">
                <div class="mpr-body" id="mpr-body"></div>
                <div class="mpr-body" style="padding-top:0;overflow:visible;"><div class="mpr-err" id="mpr-err" hidden></div></div>
            </div>
            <!-- The request's own printed form, loaded live (mpr_loadPreview()) — the same html the footer's Print button
                 would open, shown here instead of behind a click. Only for whoever the Print button is already shown to
                 (mpr_printEntries()) — the API would 403 anyone else's fetch anyway, so this never even attempts it for them. -->
            <div class="mpr-preview-pane" id="mpr-preview-pane" hidden>
                <div class="mpr-preview-hdr"><span>Print Preview</span></div>
                <div class="mpr-preview-msg" id="mpr-preview-msg">Loading preview…</div>
                <iframe class="mpr-preview-frame" id="mpr-preview-frame" title="Print preview" sandbox="allow-same-origin" hidden></iframe>
            </div>
        </div>
        <div class="mpr-foot">
            <div class="mpr-print" id="mpr-print-wrap" hidden>
                <button type="button" class="mpr-btn mpr-btn-ghost" id="mpr-print" title="Print this request" aria-haspopup="false" aria-expanded="false" hidden>Print</button>
                <div class="mpr-print-menu" id="mpr-print-menu" role="menu" aria-label="Print" hidden></div>
            </div>
            <button type="button" class="mpr-btn mpr-btn-ghost" id="mpr-cancel">Close</button>
            <button type="button" class="mpr-btn mpr-btn-return" id="mpr-return" hidden>Return</button>
            <button type="button" class="mpr-btn mpr-btn-approve" id="mpr-approve" hidden>Approve</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   MEMO REQUEST PROCESS MODAL   prefix: mpr_   (see the notes at the top of this file)
═══════════════════════════════════════════════════════════════ */

// Names of the memo-request statuses the two buttons give (settings_status, status_for 'budget_allocation'); only used
// to tint the buttons with their colours — the API looks the statuses up itself.
const MPR_APPROVED = 'Approved';
const MPR_RETURNED = 'Returned';
// Longest Return remarks (characters) — keep in sync with BudgetAllocationService::REMARKS_MAX_LENGTH, which enforces it.
const MPR_REMARKS_MAX = 2000;

const mpr_$ = id => document.getElementById(id);

let mpr_row    = null;    // the request shown: the full record from /budget_allocation/read/{id}
let mpr_seq    = 0;       // bumped on every open / close, so a slow answer for a request that was closed meanwhile is dropped
let mpr_busy   = false;   // an Approve / Return is in flight
let mpr_opener = null;    // what had the focus before the modal opened
let mpr_viewOnly = false; // opened by "View": the details only, no decision buttons
let mpr_cafs   = [];      // the CAFs saved for the RFA shown (rows of fims.caf); [] for an RFA without one and for CBA / LAA
let mpr_tab    = 'details'; // the tab shown: 'details' (the default) or 'caf' — only meaningful while mpr_cafs is not empty
let mpr_saros  = [];      // every live SARO (Process mode, RFA only — see mpr_loadSaros()); [] otherwise
let mpr_saroPicked = null; // the SARO currently chosen in the picker (Process mode); null = none picked
let mpr_saroDebounce = null;
let mpr_saroShort = '';    // why the RFA cannot be endorsed / approved on the SARO picked now (more than what is left of it), or '' — see mpr_saroRenderBalance()

/* ── Open / close ──────────────────────────────────────────── */
// viewOnly = true: the read-only "View" (the details, for any user); otherwise "Process" (the details + the decision buttons
// for the FMD user whose step it is).
async function mpr_open(id, viewOnly = false) {
    const seq = ++mpr_seq;
    mpr_row    = null;
    mpr_busy   = false;
    mpr_saroShort = '';
    mpr_$('mpr-approve').disabled = false;   // a previous request may have left it off (mpr_saroRenderBalance())
    mpr_viewOnly = viewOnly === true;
    mpr_opener = document.activeElement;
    mpr_$('mpr-title-text').textContent = mpr_viewOnly ? 'Memo Request Details' : 'Process Memo Request';
    mpr_$('mpr-ref').textContent = '';
    mpr_$('mpr-status').innerHTML = '';
    mpr_cafs = [];
    mpr_renderTabs();                       // no tabs until the request and its CAFs are known
    mpr_hidePrint();                        // nor a Print button
    mpr_hidePreview();                      // nor the live preview of a previous row
    mpr_$('mpr-body').innerHTML = '<div class="mpr-loading">Loading…</div>';
    mpr_showErr('');
    mpr_setButtons(false);
    mpr_$('mpr-overlay').classList.add('open');
    mpr_$('mpr-cancel').focus();

    // The global page preloader (app/preloader.php) — its own fetch/XHR tracking only runs during the page's
    // initial load, so a later open like this one needs the manual show()/hide() it exposes for exactly that.
    // Sits well above this modal (z-index 999999 vs. .mpr-overlay's 9060), covering its own "Loading…"
    // placeholder with the app's usual branded one while the request's details (and an RFA's CAFs) come in.
    if (window.PagePreloader) window.PagePreloader.show();

    try {
        const json = await mrq_request(`${MRQ_API}/read/${encodeURIComponent(id)}`);
        if (seq !== mpr_seq) return;
        // An RFA's CAFs (any mode) and, Process mode only, the live SARO list to pick from (mpr_loadSaros()) — in
        // parallel, neither depends on the other.
        const [cafs, saros] = await Promise.all([mpr_loadCafs(json.data), mpr_loadSaros(json.data)]);
        if (seq !== mpr_seq) return;
        mpr_row  = json.data;
        mpr_cafs = cafs;
        mpr_saros = saros;
        mpr_saroPicked = null; // mpr_render() seeds it from mpr_row.saro, below
        mpr_render(mpr_row);
        mpr_loadPreview(mpr_row, seq);          // fire-and-forget: its own seq guard covers a row opened right after
    } catch (e) {
        if (seq !== mpr_seq) return;
        mpr_$('mpr-body').innerHTML = `<div class="mpr-err">${mrq_esc(e.message)}</div>`;
    } finally {
        // Only when this is still the most recent open() — a superseded call (another row opened right after)
        // must leave the preloader for that newer call's own finally to hide.
        if (seq === mpr_seq && window.PagePreloader) window.PagePreloader.hide();
    }
}

// The CAFs saved for an RFA (GET /caf/all?allocation_id=), oldest first. Only an RFA can have one, so nothing is asked for a
// CBA / LAA. A failure must not take the request's details away: it is reported and the modal shows no CAF tab.
async function mpr_loadCafs(row) {
    if (!row || String(row.allocation_type || '').toUpperCase() !== 'RFA') return [];
    try {
        const json = await mrq_request(`${MRQ_BASE}/caf/all?allocation_id=${encodeURIComponent(row.allocation_id)}`);
        return Array.isArray(json.data) ? json.data : [];
    } catch (e) {
        mrq_toast(`Could not load the CAF of this RFA: ${e.message}`, 'warning');
        return [];
    }
}

// Every live SARO (GET /budget_allocation/saros) — the same data form/budget-allocation-form.php's own SARO
// picker uses, so this modal's own picker (Process mode only — mpr_render()/mpr_saroPickerHtml()) can offer an
// RFA the one it is charged to, or let FMD assign/change it. Not asked for in View mode, or for a CBA/LAA:
// nothing there would show it.
async function mpr_loadSaros(row) {
    if (mpr_viewOnly || !row || String(row.allocation_type || '').toUpperCase() !== 'RFA') return [];
    try {
        const json = await mrq_request(`${MRQ_BASE}/budget_allocation/saros`);
        return Array.isArray(json.data) ? json.data : [];
    } catch (e) {
        mrq_toast(`Could not load the list of SAROs: ${e.message}`, 'warning');
        return [];
    }
}

function mpr_close() {
    if (mpr_busy) return;                    // not while an Approve / Return is being saved
    mpr_seq++;
    // In case this closes while mpr_open()'s own load is still in flight — that call's seq no longer matches
    // after the increment above, so its finally will skip hiding and leave the preloader stuck otherwise.
    if (window.PagePreloader) window.PagePreloader.hide();
    mpr_row = null;
    mpr_closePrintMenu();
    mpr_$('mpr-overlay').classList.remove('open');
    if (mpr_opener && typeof mpr_opener.focus === 'function') mpr_opener.focus();
}

function mpr_showErr(msg) {
    const box = mpr_$('mpr-err');
    box.textContent = msg || '';
    box.hidden = !msg;
}

function mpr_setBusy(busy) {
    mpr_busy = busy;
    ['mpr-return', 'mpr-approve', 'mpr-cancel', 'mpr-close'].forEach(id => { mpr_$(id).disabled = busy; });
    if (!busy) mpr_saroApplyGuard();          // Endorse / Approve stay off while the RFA does not fit its SARO
}

// The step the request shown is at (data.review of the read), or {} when there is none.
function mpr_review() { return (mpr_row && mpr_row.review) || {}; }

// Return and Endorse / Approve only when this user may decide the current step; tinted with the colours of the statuses
// they give when those are known. The second button reads "Approve" at the last step and "Endorse" before it.
function mpr_setButtons(canDecide) {
    const ret = mpr_$('mpr-return'), app = mpr_$('mpr-approve');
    const rv  = mpr_review();
    ret.hidden = app.hidden = !canDecide;
    app.textContent = (!canDecide || rv.is_final) ? 'Approve' : 'Endorse';
    app.title = canDecide && rv.next_status ? `Its status becomes ${rv.next_status}` : '';
    // "Return to Budget Officer" (or whichever step is one back) when it goes one step back, plain "Return" when it goes to the requesting office
    ret.textContent = canDecide && rv.return_actor ? `Return to ${rv.return_actor}` : 'Return';
    ret.title = canDecide && rv.return_status ? `Its status becomes ${rv.return_status}` : '';
    [[app, (canDecide && rv.next_status) || MPR_APPROVED], [ret, (canDecide && rv.return_status) || MPR_RETURNED]].forEach(([btn, status]) => {
        const c = mrq_statusColor(status);
        if (c) btn.style.setProperty('--mpr-c', c); else btn.style.removeProperty('--mpr-c');
    });
}

/* ── Decide ────────────────────────────────────────────────── */
async function mpr_decide(action) {
    if (!mpr_row || mpr_busy) return;
    const approve = action === 'approve';
    // An RFA more than what is left on its SARO cannot be endorsed or approved (the API refuses it too — BudgetAllocationService::saroShortfall()); a Return is never held back.
    if (approve) {
        mpr_saroResolveTyped();               // a SARO number typed in full counts as picked
        mpr_saroRenderBalance();
        if (mpr_saroShort) { mpr_showErr(`${mpr_saroShort} Pick a SARO with enough balance, or return the RFA so its amount is lowered.`); return; }
    }
    const ref = mrq_refOf(mpr_row) ? `"${mrq_refOf(mpr_row)}"` : `#${mpr_row.allocation_id}`;
    const rv  = mpr_review();
    const isEndorse = approve && !rv.is_final && rv.next_status;
    const ask = !approve
        ? `Return memo request ${ref} to ${rv.return_actor || 'the requesting office'}? Its status will change to ${rv.return_status || MPR_RETURNED}.`
        : isEndorse
            ? `Endorse memo request ${ref}? Its status will change to ${rv.next_status}.`
            : `Approve memo request ${ref}? It will be given its allocation number and its status will change to ${MPR_APPROVED}.`;
    // Same Swal.fire() confirm convention as budget-req-page.php (title/text/icon, confirmButtonColor by
    // severity) — Swal is loaded globally by views/layout.php.
    // Every Return needs remarks — the box above the footer (see mpr_render()); checked before anything is asked or sent.
    let remarks = '';
    if (!approve) {
        const box = mpr_$('mpr-remarks');
        remarks = box ? box.value.trim() : '';
        if (remarks === '') {
            mpr_showTab('details');   // the remarks box is on the Details tab: show it before pointing at it
            if (box) { box.classList.add('is-invalid'); box.focus(); }
            mpr_showErr(`Remarks are required when returning a request — tell ${rv.return_actor || 'the requesting office'} what to fix.`);
            return;
        }
    }
    const confirmed = await Swal.fire({
        title: !approve ? 'Return Memo Request' : isEndorse ? 'Endorse Memo Request' : 'Approve Memo Request',
        text: ask,
        icon: approve ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonText: !approve ? 'Yes, return' : isEndorse ? 'Yes, endorse' : 'Yes, approve',
        cancelButtonText: 'Cancel',
        confirmButtonColor: approve ? '#0f2045' : '#dc3545',
    });
    if (!confirmed.isConfirmed) return;

    const seq = mpr_seq;
    mpr_setBusy(true);
    mpr_showErr('');
    try {
        // Purpose / Description may have been edited in place (any FMD reviewer may fix a missing/wrong
        // purpose or description — see mpr_render()) — there's no separate Save button for either any more, so
        // they're saved here, together with this one decision, instead. Only sent if actually changed.
        const descEl = mpr_$('mpr-desc-input');
        if (descEl) {
            const descValue = descEl.value.trim();
            if (descValue !== (mpr_row.description || '')) {
                await mrq_request(`${MRQ_API}/update/${encodeURIComponent(mpr_row.allocation_id)}`, {
                    method : 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ description: descValue }),
                });
                mpr_row.description = descValue;
            }
        }
        const purposeEl = mpr_$('mpr-purpose-input');
        if (purposeEl) {
            const purposeValue = purposeEl.value.trim();
            if (purposeValue !== (mpr_row.purpose || '')) {
                await mrq_request(`${MRQ_API}/update/${encodeURIComponent(mpr_row.allocation_id)}`, {
                    method : 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ purpose: purposeValue }),
                });
                mpr_row.purpose = purposeValue;
            }
        }

        // SARO — same "edited in place, saved together with the decision" convention as Purpose / Description
        // above (RFA, Process mode only — see mpr_render()). Only sent if it actually changed; mpr_saroResolveTyped()
        // settles a SARO number typed in full first, same as the create form's own sarEnsure() does before its save.
        if (mpr_$('mpr-saro-search')) {
            mpr_saroResolveTyped();
            const newSaroId = mpr_saroPicked ? Number(mpr_saroPicked.id) : null;
            const originalSaroId = mpr_row.fund_tracking_id ? Number(mpr_row.fund_tracking_id) : null;
            if (newSaroId !== originalSaroId) {
                await mrq_request(`${MRQ_API}/update/${encodeURIComponent(mpr_row.allocation_id)}`, {
                    method : 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ fund_tracking_id: newSaroId }),
                });
                mpr_row.fund_tracking_id = newSaroId;
            }
        }

        // FMD Check (CBA / RFA / LAA Requirements Checklist) — same "edited in place, saved together with the
        // decision" convention as Purpose / Description / SARO above. Only rendered as checkboxes at all when this
        // user can decide the request's current step (mpr_render()'s canDecide), so their presence alone means
        // this is the Budget Officer; Original / Photocopy are never touched here. Only sent if something
        // actually changed.
        const fmdChecks = document.querySelectorAll('.mpr-fmd-chk');
        if (fmdChecks.length) {
            const original = (mpr_row.requirements_checklist && typeof mpr_row.requirements_checklist === 'object') ? mpr_row.requirements_checklist : {};
            const updated = { ...original };
            let changed = false;
            fmdChecks.forEach(cb => {
                const id = cb.dataset.fmdId;
                const row = original[id] || {};
                updated[id] = { ...row, fmd_check: cb.checked };
                if (!!row.fmd_check !== cb.checked) changed = true;
            });
            if (changed) {
                await mrq_request(`${MRQ_API}/update/${encodeURIComponent(mpr_row.allocation_id)}`, {
                    method : 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ requirements_checklist: JSON.stringify(updated) }),
                });
                mpr_row.requirements_checklist = updated;
            }
        }

        const json = await mrq_request(`${MRQ_API}/process/${encodeURIComponent(mpr_row.allocation_id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify(approve ? { decision: action } : { decision: action, remarks }),
        });
        mpr_setBusy(false);
        mrq_toast(json.message || (approve ? 'Memo request processed.' : 'Memo request returned.'), 'success');
        mpr_close();
        mrq_load();
    } catch (e) {
        mpr_setBusy(false);
        if (seq === mpr_seq) mpr_showErr(e.message);   // stays open: the reason is shown where the buttons are
    }
}

/* ── Render ────────────────────────────────────────────────── */
// Postgres timestamps arrive as "2026-11-10 08:30:00.123456+08": make that ISO enough for every browser, show "Nov 10, 2026".
function mpr_fmtDate(value) {
    if (!value) return '';
    const iso = String(value).trim().replace(' ', 'T').replace(/(\.\d{3})\d+/, '$1').replace(/([+-]\d{2})$/, '$1:00');
    const d = new Date(iso);
    return isNaN(d) ? String(value) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
}

// A link from the database is only ever followed when it is http(s): never javascript:, data: and the like.
function mpr_safeUrl(u) {
    try {
        const url = new URL(String(u || ''), window.location.href);
        return (url.protocol === 'http:' || url.protocol === 'https:') ? url.href : '';
    } catch (_) { return ''; }
}

const mpr_dash   = '<span class="mpr-muted">—</span>';
const mpr_row_   = (k, vHtml) => `<div class="mpr-row"><div class="mpr-k">${mrq_esc(k)}</div><div class="mpr-v">${vHtml || mpr_dash}</div></div>`;
const mpr_card   = (title, inner) => `<div class="mpr-card"><h4 class="mpr-card-title">${mrq_esc(title)}</h4>${inner}</div>`;
const mpr_chip   = text => text ? `<code class="mpr-code">${mrq_esc(text)}</code>` : '';
// "<name> <code>" for a Program / Sub-Program / Project / office
const mpr_named  = (name, code) => (name || code) ? `${mrq_esc(name || '')}${code ? ` ${mpr_chip(code)}` : ''}` : '';
const mpr_docRow = (label, number, amount) => mpr_row_(label, (number || (amount !== null && amount !== undefined && amount !== ''))
    ? `${number ? mpr_chip(number) : ''}${amount !== null && amount !== undefined && amount !== '' ? `<div class="mpr-sub">${mrq_money(amount)}</div>` : ''}` : '');

/* ── SARO (RFA only, Process mode) ──────────────────────────── */
// "FY 2026 · ₱120,000,000.00 · dated Aug 05, 2026 · description" — same shape form/budget-allocation-form.php's
// own sarSub() builds, using this file's own mpr_fmtDate()/mrq_money() instead.
// `noBalance`: leave the balance out (the picked SARO's balance has its own panel — mpr_saroRenderBalance()); the dropdown rows keep it, to choose by.
function mpr_saroSub(s, noBalance) {
    const date = mpr_fmtDate(s.date);
    const bal  = !noBalance && s.balance !== undefined && s.balance !== null ? `balance ${mrq_money(s.balance)}` : '';
    return [s.fiscal_year ? `FY ${s.fiscal_year}` : '', mrq_money(s.amount), bal, date ? `dated ${date}` : '', s.description || ''].filter(Boolean).join(' · ');
}

// The picked SARO's balance set beside this RFA's amount. An RFA that is being processed is under review, so none of it is in the SARO's ledger yet (it is charged at the
// final approval): what is left for it is the SARO's whole balance. null with no SARO picked, or one the list carries no balance for.
function mpr_saroFigures() {
    const s = mpr_saroPicked && (mpr_saros.find(x => String(x.id) === String(mpr_saroPicked.id)) || mpr_saroPicked);
    if (!s || s.balance === undefined || s.balance === null || !mpr_row) return null;
    const requested = Number(mpr_row.requested_total) || 0;
    const left      = Number(s.balance) || 0;
    const over      = requested - left;
    return { saro: s, requested, left, after: left - requested, short: over > 0.004 ? over : 0 };
}

// Endorse / Approve are off while the RFA does not fit its SARO (Return stays); the reason is its tooltip.
function mpr_saroApplyGuard() {
    const app = mpr_$('mpr-approve');
    if (!app) return;
    app.disabled = mpr_busy || mpr_saroShort !== '';
    // the tooltip: why it is off, else what its status becomes (what mpr_setButtons() gave it)
    const rv = mpr_review();
    app.title = mpr_saroShort || (!app.hidden && rv.next_status ? `Its status becomes ${rv.next_status}` : '');
}

// The panel under the SARO picker: Current balance · This RFA · Balance after this RFA, red with a message when the RFA is more than what is left.
function mpr_saroRenderBalance() {
    const box = mpr_$('mpr-saro-bal'), alertEl = mpr_$('mpr-saro-alert');
    const f = mpr_saroFigures();
    mpr_saroShort = f && f.short > 0
        ? `SARO ${f.saro.saro_id || ('#' + f.saro.id)} has only ${mrq_money(Math.max(0, f.left))} left and this RFA is ${mrq_money(f.requested)} (${mrq_money(f.short)} short).`
        : '';
    if (box) {
        box.hidden = !f;
        box.classList.toggle('is-short', mpr_saroShort !== '');
        if (f) {
            const cell = (k, v) => `<div class="mpr-saro-bal-cell"><span class="mpr-saro-bal-k">${k}</span><span class="mpr-saro-bal-v">${mrq_esc(v)}</span></div>`;
            box.innerHTML = cell('Current balance', mrq_money(f.left)) + cell('This RFA', mrq_money(f.requested))
                + cell('Balance after this RFA', (f.after < 0 ? '-' : '') + mrq_money(Math.abs(f.after)));
        }
    }
    if (alertEl) {
        alertEl.hidden = mpr_saroShort === '';
        alertEl.textContent = mpr_saroShort ? `Not enough balance: ${mpr_saroShort} It cannot be endorsed or approved on this SARO.` : '';
    }
    mpr_saroApplyGuard();
}

// View mode: a plain read-out, nothing to pick.
function mpr_saroReadHtml(s) {
    if (!s) return '<div class="mpr-empty">No SARO charged.</div>';
    return `<div>${mpr_chip(s.saro_id || ('#' + s.id))}<div class="mpr-sub">${mrq_esc(mpr_saroSub(s))}</div></div>`;
}

// Process mode: a type-to-search, pick-only combobox — same idea as the create form's own SARO field
// (form/budget-allocation-form.php, sar*), rebuilt here since this modal is self-contained (no shared JS).
function mpr_saroPickerHtml(s) {
    const label = s ? (s.saro_id || ('#' + s.id)) : '';
    return `<div class="mpr-saro-wrap">
            <input type="text" id="mpr-saro-search" class="mpr-saro-input" placeholder="Search SARO number or description…" value="${mrq_esc(label)}" autocomplete="off">
            <input type="hidden" id="mpr-saro-id" value="${s ? mrq_esc(s.id) : ''}">
            <div class="mpr-saro-dd" id="mpr-saro-dd"></div>
        </div>
        <div class="mpr-saro-bal" id="mpr-saro-bal" hidden></div>
        <p class="mpr-saro-alert" id="mpr-saro-alert" role="alert" hidden></p>
        <p class="mpr-hint" id="mpr-saro-hint">${s ? mrq_esc(mpr_saroSub(s, true)) : 'The SARO this RFA is charged to. Optional — leave blank for none. Its current balance shows once one is picked; an RFA that is more than what is left on it cannot be endorsed or approved.'}</p>`;
}

function mpr_saroFilter(q) {
    if (!q) return mpr_saros;
    return mpr_saros.filter(s => String(s.saro_id || '').toLowerCase().includes(q) || String(s.description || '').toLowerCase().includes(q));
}

function mpr_saroRenderDropdown(rows) {
    const dd = mpr_$('mpr-saro-dd');
    if (!dd) return;
    if (!rows.length) {
        dd.innerHTML = '<div class="mpr-saro-item mpr-muted">No matching SARO</div>';
        dd.classList.add('open');
        return;
    }
    dd.innerHTML = rows.map(s => `<div class="mpr-saro-item" data-id="${mrq_esc(s.id)}">
            <div>${mrq_esc(s.saro_id || ('#' + s.id))}</div>
            <div class="mpr-sub">${mrq_esc(mpr_saroSub(s))}</div>
        </div>`).join('');
    dd.classList.add('open');
    dd.querySelectorAll('.mpr-saro-item[data-id]').forEach(item => {
        item.addEventListener('mousedown', e => {
            e.preventDefault();
            const s = mpr_saros.find(x => String(x.id) === item.dataset.id);
            if (s) mpr_saroSelect(s);
        });
    });
}

function mpr_saroSelect(s) {
    mpr_saroPicked = s;
    const idEl = mpr_$('mpr-saro-id'), searchEl = mpr_$('mpr-saro-search'), hint = mpr_$('mpr-saro-hint'), dd = mpr_$('mpr-saro-dd');
    if (idEl) idEl.value = s.id;
    if (searchEl) searchEl.value = s.saro_id || ('#' + s.id);
    if (hint) hint.textContent = mpr_saroSub(s, true);
    if (dd) dd.classList.remove('open');
    mpr_saroRenderBalance();
}

// The text in the box was edited: whatever was picked is withdrawn (pick-only — nothing is kept from typed
// text until it matches a real SARO, same convention the create form's own picker uses).
function mpr_saroWithdraw() {
    mpr_saroPicked = null;
    const idEl = mpr_$('mpr-saro-id'), hint = mpr_$('mpr-saro-hint');
    if (idEl) idEl.value = '';
    if (hint) hint.textContent = 'The SARO this RFA is charged to. Optional — leave blank for none. Its current balance shows once one is picked; an RFA that is more than what is left on it cannot be endorsed or approved.';
    mpr_saroRenderBalance();
}

// A SARO number typed in full (case-insensitive) counts as picking it.
function mpr_saroResolveTyped() {
    const searchEl = mpr_$('mpr-saro-search');
    if (!searchEl) return;
    const text = searchEl.value.trim().toLowerCase();
    if (!text || mpr_saroPicked) return;
    const exact = mpr_saros.filter(s => String(s.saro_id || '').trim().toLowerCase() === text);
    if (exact.length === 1) mpr_saroSelect(exact[0]); // two SAROs of one number: ambiguous, left unpicked
}

function mpr_saroSetupSearch() {
    const searchEl = mpr_$('mpr-saro-search'), dd = mpr_$('mpr-saro-dd');
    if (!searchEl || !dd) return;

    searchEl.addEventListener('input', () => {
        const q = searchEl.value.trim().toLowerCase();
        mpr_saroWithdraw();
        clearTimeout(mpr_saroDebounce);
        mpr_saroDebounce = setTimeout(() => mpr_saroRenderDropdown(mpr_saroFilter(q)), 150);
    });
    searchEl.addEventListener('focus', () => {
        if (!mpr_$('mpr-saro-id')?.value && !searchEl.value.trim()) mpr_saroRenderDropdown(mpr_saroFilter(''));
    });
    searchEl.addEventListener('blur', () => {
        clearTimeout(mpr_saroDebounce);
        setTimeout(() => dd.classList.remove('open'), 150);
        mpr_saroResolveTyped();
    });
}

// "Budget Details (from the approved Budget / COB Proposal)" — shown right after Program, Sub-Program and
// Project. Only Type of Fund, Approved in COB and This Request are real (the request's own first budget line,
// r.line_transaction[0] — denormalised at save time, see "01 - table/README" / the ERD). Everything else shown
// here needs data this modal doesn't fetch anywhere today: which Budget Proposal (budget_req) the COB line came
// from, its live Component / Sub-Component / Source of Fund / Program Source (only ever looked up by the form's
// own cobSelect(), not saved onto the CBA), and "CBAs Issued to Date" / "Balance After This CBA" (summing every
// OTHER CBA's earmark against the same COB — BudgetLineItemService's earmarks endpoint, not called here). Built
// as a placeholder shell for now (dashes / zero, never an invented figure) — explicitly flagged "sample figures"
// in its own footer, same as the SOL pivot table's own placeholder tranche figures elsewhere in this project.
// A later pass can wire each box to its real source once that data is actually fetched here.
function mpr_budgetDetailsCard(r) {
    const lines = Array.isArray(r.line_transaction) ? r.line_transaction : [];
    const first = lines[0] || {};
    const field = (label, value, strong) => `<div class="mpr-bd-field"><div class="mpr-bd-label">${mrq_esc(label)}</div>` +
        `<div class="mpr-bd-box${strong ? ' is-strong' : ''}">${value}</div></div>`;
    return `<div class="mpr-bd-sub">Budget Proposal ${mpr_dash} · FY ${mrq_esc(r.fiscal_year || '—')} · ${mrq_esc(r.requesting_rc_name || '—')}</div>` +
        `<div class="mpr-bd-grid">` +
            field('Type of Fund', first.type_of_fund ? mrq_esc(first.type_of_fund) : mpr_dash) +
            field('Component', mpr_dash) +
            field('Sub-Component', mpr_dash) +
            field('Source of Fund', mpr_dash) +
            field('Program Source', mpr_dash) +
            field('Approved in COB', mrq_money(first.suggested_amount ?? first.proposed_amount)) +
            field('CBAs Issued to Date', mrq_money(0)) +
            field('This Request', mrq_money(first.requested_amount)) +
            field('Balance After This CBA', mrq_money(0), true) +
        `</div>` +
        `<p class="mpr-hint">Read-only · sample figures</p>`;
}

function mpr_linesHtml(lines) {
    lines = Array.isArray(lines) ? lines : [];
    if (!lines.length) return '<div class="mpr-empty">No budget allocation lines.</div>';
    let requested = 0, allocated = 0;
    const body = lines.map(l => {
        requested += Number(l.requested_amount || 0);
        allocated += Number(l.allocated_amount || 0);
        return `<tr>
            <td>${mrq_esc(l.type_of_fund || '') || mpr_dash}</td>
            <td>${l.account_code ? mpr_chip(l.account_code) : ''}${l.account_title ? `<div class="mpr-sub">${mrq_esc(l.account_title)}</div>` : (l.account_code ? '' : mpr_dash)}</td>
            <td class="mpr-amt">${mrq_money(l.proposed_amount)}</td>
            <td class="mpr-amt">${mrq_money(l.requested_amount)}</td>
            <td class="mpr-amt">${mrq_money(l.allocated_amount)}</td>
        </tr>`;
    }).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Type of Fund</th><th>Account</th><th class="mpr-amt">Proposed</th><th class="mpr-amt">Requested</th><th class="mpr-amt">Allocated</th></tr></thead>
        <tbody>${body}</tbody>
        <tfoot><tr><td colspan="3">Total</td><td class="mpr-amt">${mrq_money(requested)}</td><td class="mpr-amt">${mrq_money(allocated)}</td></tr></tfoot>
    </table></div>`;
}

function mpr_docsHtml(files) {
    files = Array.isArray(files) ? files : [];
    if (!files.length) return '<div class="mpr-empty">No supporting documents.</div>';
    return `<ul class="mpr-docs">${files.map(f => {
        const m    = (f && f.file_meta) || {};
        const name = m.document_name || 'Document';
        const href = mpr_safeUrl(m.view_url || m.link);
        return `<li>${href ? `<a href="${mrq_esc(href)}" target="_blank" rel="noopener noreferrer">${mrq_esc(name)}</a>` : mrq_esc(name)}</li>`;
    }).join('')}</ul>`;
}

/* ── Requirements Checklist (CBA only) ────────────────────────
   "Issuance of Certificate of Budget Allocation (CBA)" — same ids, text and order as the form's own copy
   (budget-allocation-form.php, CBA_REQUIREMENTS). Original / Photocopy are always a read-only checkmark/blank here
   (they are only ever set on the form, by the preparer) — FMD Check is the one column the Budget Officer ticks
   from THIS modal, while processing their own step (editable === canDecide, see mpr_render()); collected and saved
   together with the decision by mpr_collectFmdChecklist() / mpr_decide(). */
const MPR_CBA_REQUIREMENTS = [
    { id: 1, text: 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%' },
    { id: 2, text: 'Approved Budget for the Contract (ABC) for Bid-Out Projects or Project Profile for Community Based Initiative Approach (CBIA)/LGU Implemented Projects' },
    { id: 3, text: 'Cost Estimates (for Insurance Premium, Security/Janitorial Services, etc)' },
    { id: 4, text: 'Management Approved Annual Procurement Plan' },
    { id: 5, text: 'Project Proposal' },
    { id: 6, text: 'For Variation Order (VO), endorsement from the HTTRD or POSDD' },
];

function mpr_requirementsChecklistHtml(checklist, fiscalYear, editable) {
    checklist = (checklist && typeof checklist === 'object') ? checklist : {};
    const year = fiscalYear || '____';
    const mark = (item, col) => {
        const row = checklist[item.id] || checklist[String(item.id)] || {};
        return row[col] ? '✓' : '';
    };
    const fmdCell = item => editable
        ? `<input type="checkbox" class="mpr-fmd-chk" data-fmd-id="${item.id}"${mark(item, 'fmd_check') ? ' checked' : ''}>`
        : mark(item, 'fmd_check');
    const body = MPR_CBA_REQUIREMENTS.map(item => `<tr>
        <td>${item.id}. ${mrq_esc(item.text.replace('%YEAR%', year))}</td>
        <td style="text-align:center;">${mark(item, 'original')}</td>
        <td style="text-align:center;">${mark(item, 'photocopy')}</td>
        <td style="text-align:center;">${fmdCell(item)}</td>
    </tr>`).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Requirements</th><th style="text-align:center;">Original</th><th style="text-align:center;">Photocopy</th><th style="text-align:center;">FMD Check</th></tr></thead>
        <tbody>${body}</tbody>
    </table></div>`;
}

/* ── Requirements Checklist (RFA only) ────────────────────────
   "Processing of Request for Fund Allotment (RFA) and Issuance of Certificate as to Availability of Funds (CAF)" —
   same ids, text and order as the form's own copy (budget-allocation-form.php, RFA_REQUIREMENTS). Item 1 stands
   alone; items 2-6 are a group heading (no checkbox) over its own lettered sub-items. Read-only here — shown on the
   RFA's own Details card (mpr_render()) and again, from the same data, on the CAF tab (mpr_cafContextHtml()) since a
   CAF has no checklist of its own. */
const MPR_RFA_REQUIREMENTS = [
    { id: '1', text: 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%' },
    { group: 'For CBIA Projects', items: [
        { id: '2a', letter: 'a', text: 'Issued CBA for the Project' },
        { id: '2b', letter: 'b', text: 'Notice of Award (NOA)' },
        { id: '2c', letter: 'c', text: 'Board Resolution' },
        { id: '2d', letter: 'd', text: 'Approved ABC/Project Proposal duly approved by the GM' },
    ] },
    { group: 'For Bid-Out Projects', items: [
        { id: '3a', letter: 'a', text: 'Issued CBA for the Project' },
        { id: '3b', letter: 'b', text: 'NOA' },
        { id: '3c', letter: 'c', text: 'Board Resolution' },
        { id: '3d', letter: 'd', text: 'Approved ABC/Project Proposal duly approved by the GM' },
    ] },
    { group: 'For LGU-Implemented Project', items: [
        { id: '4a', letter: 'a', text: 'Issued CBA for the Project' },
        { id: '4b', letter: 'b', text: 'Notarized Memorandum of Agreement (MOA)' },
    ] },
    { group: 'For Emergency Housing Assistance Program (EHAP)', items: [
        { id: '5a', letter: 'a', text: 'Project Proposal duly approved by the Regional Manager' },
    ] },
    { group: 'For COE/MOOE chargeable against the SARO/GAAAO or Downloaded Funds from Partner-Agency', items: [
        { id: '6a', letter: 'a', text: 'Memorandum for funding to be approved by the General Manager' },
    ] },
];

function mpr_rfaRequirementsChecklistHtml(checklist, fiscalYear, editable) {
    checklist = (checklist && typeof checklist === 'object') ? checklist : {};
    const year = fiscalYear || '____';
    const mark = (id, col) => {
        const row = checklist[id] || {};
        return row[col] ? '✓' : '';
    };
    const fmdCell = id => editable
        ? `<input type="checkbox" class="mpr-fmd-chk" data-fmd-id="${id}"${mark(id, 'fmd_check') ? ' checked' : ''}>`
        : mark(id, 'fmd_check');
    let n = 1;
    const body = MPR_RFA_REQUIREMENTS.map(entry => {
        if (entry.items) {
            n++;
            const groupRow = `<tr style="background:var(--afims-surface-subtle, #F4F7FA);font-weight:700;"><td colspan="4">${n}. ${mrq_esc(entry.group)}</td></tr>`;
            const subRows = entry.items.map(item => `<tr>
                <td style="padding-left:24px;">${item.letter}. ${mrq_esc(item.text)}</td>
                <td style="text-align:center;">${mark(item.id, 'original')}</td>
                <td style="text-align:center;">${mark(item.id, 'photocopy')}</td>
                <td style="text-align:center;">${fmdCell(item.id)}</td>
            </tr>`).join('');
            return groupRow + subRows;
        }

        return `<tr>
            <td>${n}. ${mrq_esc(entry.text.replace('%YEAR%', year))}</td>
            <td style="text-align:center;">${mark(entry.id, 'original')}</td>
            <td style="text-align:center;">${mark(entry.id, 'photocopy')}</td>
            <td style="text-align:center;">${fmdCell(entry.id)}</td>
        </tr>`;
    }).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Requirements</th><th style="text-align:center;">Original</th><th style="text-align:center;">Photocopy</th><th style="text-align:center;">FMD Check</th></tr></thead>
        <tbody>${body}</tbody>
    </table></div>`;
}

/* ── Requirements Checklist (LAA only) ────────────────────────
   "Issuance of Letter of Advice of Allotment (LAA)" — same ids, text and order as the form's own copy
   (budget-allocation-form.php, LAA_REQUIREMENTS). Item 3 ("For LGU-Implemented Project") really does skip letter
   "b" on the official form — kept as-is. Read-only here, same shape as mpr_rfaRequirementsChecklistHtml(). */
const MPR_LAA_REQUIREMENTS = [
    { id: '1', text: 'The above Project is included in the Board Approved Corporate Operating Budget (COB) for CY %YEAR%' },
    { group: 'For Bid-Out Projects', items: [
        { id: '2a', letter: 'a', text: 'Issued CBA for the Project' },
        { id: '2b', letter: 'b', text: 'NOA' },
        { id: '2c', letter: 'c', text: 'Board Resolution' },
    ] },
    { group: 'For LGU-Implemented Project', items: [
        { id: '3a', letter: 'a', text: 'Issued CBA for the Project' },
        { id: '3c', letter: 'c', text: 'Notarized MOA' },
    ] },
    { group: 'For Emergency Housing Assistance Program (EHAP)', items: [
        { id: '4a', letter: 'a', text: 'Project Proposal duly approved by the Regional Manager' },
    ] },
];

function mpr_laaRequirementsChecklistHtml(checklist, fiscalYear, editable) {
    checklist = (checklist && typeof checklist === 'object') ? checklist : {};
    const year = fiscalYear || '____';
    const mark = (id, col) => {
        const row = checklist[id] || {};
        return row[col] ? '✓' : '';
    };
    const fmdCell = id => editable
        ? `<input type="checkbox" class="mpr-fmd-chk" data-fmd-id="${id}"${mark(id, 'fmd_check') ? ' checked' : ''}>`
        : mark(id, 'fmd_check');
    let n = 1;
    const body = MPR_LAA_REQUIREMENTS.map(entry => {
        if (entry.items) {
            n++;
            const groupRow = `<tr style="background:var(--afims-surface-subtle, #F4F7FA);font-weight:700;"><td colspan="4">${n}. ${mrq_esc(entry.group)}</td></tr>`;
            const subRows = entry.items.map(item => `<tr>
                <td style="padding-left:24px;">${item.letter}. ${mrq_esc(item.text)}</td>
                <td style="text-align:center;">${mark(item.id, 'original')}</td>
                <td style="text-align:center;">${mark(item.id, 'photocopy')}</td>
                <td style="text-align:center;">${fmdCell(item.id)}</td>
            </tr>`).join('');
            return groupRow + subRows;
        }

        return `<tr>
            <td>${n}. ${mrq_esc(entry.text.replace('%YEAR%', year))}</td>
            <td style="text-align:center;">${mark(entry.id, 'original')}</td>
            <td style="text-align:center;">${mark(entry.id, 'photocopy')}</td>
            <td style="text-align:center;">${fmdCell(entry.id)}</td>
        </tr>`;
    }).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Requirements</th><th style="text-align:center;">Original</th><th style="text-align:center;">Photocopy</th><th style="text-align:center;">FMD Check</th></tr></thead>
        <tbody>${body}</tbody>
    </table></div>`;
}

/* ── CAF tab ───────────────────────────────────────────────── */
// A CAF's lines: the RFA line it was made from (type of fund, account, requested amount) and the CAF Amount certified for it.
function mpr_cafLines(c) {
    const lt = c && c.line_transaction;
    return Array.isArray(lt) ? lt.filter(l => l && typeof l === 'object') : ((lt && typeof lt === 'object') ? [lt] : []);
}

function mpr_cafLinesHtml(c) {
    const lines = mpr_cafLines(c);
    if (!lines.length) return '<div class="mpr-empty">No CAF lines.</div>';
    let requested = 0, certified = 0;
    const body = lines.map(l => {
        requested += Number(l.requested_amount || 0);
        certified += Number(l.caf_amount || 0);
        return `<tr>
            <td>${mrq_esc(l.type_of_fund || '') || mpr_dash}</td>
            <td>${l.account_code ? mpr_chip(l.account_code) : ''}${l.account_title ? `<div class="mpr-sub">${mrq_esc(l.account_title)}</div>` : (l.account_code ? '' : mpr_dash)}</td>
            <td class="mpr-amt">${mrq_money(l.requested_amount)}</td>
            <td class="mpr-amt">${mrq_money(l.caf_amount)}</td>
        </tr>`;
    }).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Type of Fund</th><th>Account</th><th class="mpr-amt">RFA Requested</th><th class="mpr-amt">CAF Amount</th></tr></thead>
        <tbody>${body}</tbody>
        <tfoot><tr><td colspan="2">Total</td><td class="mpr-amt">${mrq_money(requested)}</td><td class="mpr-amt">${mrq_money(certified)}</td></tr></tfoot>
    </table></div>`;
}

// What the CAF is about — the RFA's Program / Sub-Program / Project and its purpose / description. Shown once at the top of the
// CAF tab (it is the RFA's, the same for every CAF of it), read-only and from the RFA already loaded: it is not stored on the CAF.
function mpr_cafContextHtml(r) {
    return mpr_card('Program, Sub-Program and Project',
            mpr_row_('Program', mpr_named(r.program_name, r.program_code)) +
            mpr_row_('Sub-Program', mpr_named(r.sub_program_name, r.sub_program_code)) +
            mpr_row_('Project', mpr_named(r.project_name, r.project_code))) +
        mpr_card('Purpose / Description',
            r.description ? `<div class="mpr-desc">${mrq_esc(r.description)}</div>` : '<div class="mpr-empty">No description.</div>') +
        // The CAF has no checklist of its own — it is the RFA's (see MPR_RFA_REQUIREMENTS above).
        mpr_card('Requirements Checklist', mpr_rfaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year));
}

// The CAF tab: the RFA's context once, then for each CAF a card with its own details and a card with its lines.
function mpr_cafHtml(cafs, r) {
    const many = cafs.length > 1;
    return mpr_cafContextHtml(r) + cafs.map((c, i) => {
        const total = mpr_cafLines(c).reduce((sum, l) => sum + Number(l.caf_amount || 0), 0);
        const tag = many ? ` ${i + 1} of ${cafs.length}` : '';
        return mpr_card(`CAF${tag}`,
                mpr_row_('CAF Number', c.caf_number ? `<span class="mpr-num">${mrq_esc(c.caf_number)}</span>` : '<span class="mpr-muted">Not assigned</span>') +
                mpr_row_('Document Type', c.document_type ? `<span class="nha-bdg nha-bdg-gray">${mrq_esc(c.document_type)}</span>` : '') +
                mpr_row_('Fiscal Year', mrq_esc(c.fiscal_year)) +
                mpr_row_('Total CAF Amount', `<span class="mpr-num">${mrq_money(total)}</span>`) +
                mpr_row_('Date Created', mrq_esc(mpr_fmtDate(c.created_at)))) +
            mpr_card(`CAF${tag} Lines`, mpr_cafLinesHtml(c));
    }).join('');
}

// The Details | CAF tab bar: only while the RFA shown has a CAF (otherwise it is empty and hidden). Always starts on Details.
function mpr_renderTabs() {
    const bar = mpr_$('mpr-tabs');
    if (!mpr_cafs.length) { bar.innerHTML = ''; bar.hidden = true; mpr_tab = 'details'; return; }
    bar.innerHTML =
        `<button type="button" class="mpr-tab" role="tab" id="mpr-tab-details" data-tab="details" aria-controls="mpr-panel-details">Details</button>` +
        `<button type="button" class="mpr-tab" role="tab" id="mpr-tab-caf" data-tab="caf" aria-controls="mpr-panel-caf">CAF` +
            `${mpr_cafs.length > 1 ? `<span class="mpr-tab-count">${mpr_cafs.length}</span>` : ''}</button>`;
    bar.hidden = false;
    mpr_showTab('details');
}

// Shows one tab's panel and hides the other. A no-op without CAFs (there is then only the details, with no panels).
function mpr_showTab(name) {
    const previous = mpr_tab;
    mpr_closePrintMenu();
    mpr_tab = (name === 'caf' && mpr_cafs.length) ? 'caf' : 'details';
    document.querySelectorAll('#mpr-tabs .mpr-tab').forEach(b => {
        const on = b.dataset.tab === mpr_tab;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    const details = mpr_$('mpr-panel-details'), caf = mpr_$('mpr-panel-caf');
    if (details) details.hidden = mpr_tab !== 'details';
    if (caf)     caf.hidden     = mpr_tab !== 'caf';
    if (mpr_tab !== previous) mpr_$('mpr-body').scrollTop = 0;   // a different tab starts at its top; the same one is left where it is
}

// The review chain's 4 fixed roles, in order — BudgetAllocationService::REVIEW_STEPS always has exactly these,
// so the box count/order never varies per request, only which one is current/done/upcoming does. `label` is each
// role's fixed description (not relative to the current step — see the conversation this shipped from): Budget
// Officer "Process"es a fresh request in; Division Chief gives it its first "Review", noted "Initial"; Division
// Manager gives its own "Initial"; Department Manager's approval is final, so "Signature" (it's also the one whose
// name prints on the certificate, PrintService::signatory()). Matched against rv.actor by a plain substring (its
// value is always "FMD <role>") rather than the exact status name, so it doesn't care whether the request is
// currently AT a step or has been bounced back to it ("Returned to ...").
const MPR_CBA_STEPS = [
    { role: 'Budget Officer',     match: 'budget officer',     label: 'Process' },
    { role: 'Division Chief',     match: 'division chief',     label: 'Review · Initial' },
    { role: 'Division Manager',   match: 'division manager',   label: 'Initial' },
    { role: 'Department Manager', match: 'department manager', label: 'Signature' },
];

// 4 boxes, one per MPR_CBA_STEPS entry: the one matching rv.actor is highlighted and gets "· now"; everything
// before it in the fixed order reads as already done (a check mark, dimmed) — true even on a request currently
// bounced back to an earlier step, where only ITS box (now current again) and later ones are not-done.
function mpr_reviewStepGrid(rv) {
    const currentActor = String(rv.actor || '').toLowerCase();
    const currentIdx = MPR_CBA_STEPS.findIndex(s => currentActor.includes(s.match));
    const cards = MPR_CBA_STEPS.map((s, i) => {
        const isCurrent = i === currentIdx;
        const isDone = currentIdx >= 0 && i < currentIdx;
        const cls = ['mpr-step-card', isCurrent ? 'is-current' : '', isDone ? 'is-done' : ''].filter(Boolean).join(' ');
        return `<div class="${cls}">` +
            `<div class="mpr-step-role">${i + 1}. ${mrq_esc(s.role)}</div>` +
            `<div class="mpr-step-sub">${isDone ? '<span class="mpr-step-check">&check;</span> ' : ''}${mrq_esc(s.label)}${isCurrent ? ' · now' : ''}</div>` +
            `</div>`;
    }).join('');
    return `<div class="mpr-steps-grid">${cards}</div>`;
}

function mpr_render(r) {
    const rv        = r.review || {};
    const isActor   = rv.can_decide === true;               // this user holds the user level of the step the request is at
    const canDecide = isActor && !mpr_viewOnly;             // ... and the modal was opened by "Process": the buttons
    // FMD Check is the Budget Officer's own check, not "whoever can decide the current step" — canDecide alone is
    // true for the Division Chief / Division Manager / Department Manager too, once the request reaches their step,
    // which would wrongly let them tick it. Only true at the two steps whose actor IS the Budget Officer (the first
    // review, and after a Division Chief Return) — see BudgetAllocationService::REVIEW_STEPS.
    const canFmdCheck = canDecide && rv.actor === 'Budget Officer';
    mpr_$('mpr-ref').textContent  = mrq_refOf(r);
    mpr_$('mpr-status').innerHTML = mrq_statusBadge(r.status_name, r.status_color);

    // the allocation number is only generated by the final approval (the FMD Department Manager's)
    const number = r.allocation_number
        ? `<span class="mpr-num">${mrq_esc(r.allocation_number)}</span>`
        : (rv.in_review ? '<span class="mpr-muted">Not assigned yet — it is generated, from the allocation type and document type, on the final approval.</span>' : '');
    // who the request is waiting for at this step, and where an approval sends it — the 4-box chain alone
    // (mpr_reviewStepGrid()) now carries this; the old detail line under it ("Waiting for this user level to
    // act.", "(you)", "Endorse: X · Return: Y") was dropped as redundant with it.
    const step = !rv.in_review ? '' : mpr_row_('Review Step', mpr_reviewStepGrid(rv));
    const types  = [r.allocation_type ? `<span class="nha-bdg nha-bdg-blue">${mrq_esc(r.allocation_type)}</span>` : '',
                    r.document_type   ? `<span class="nha-bdg nha-bdg-gray">${mrq_esc(r.document_type)}</span>` : '']
                    .filter(Boolean).join(' ');
    const office = (r.requesting_rc_name || r.requesting_rc_code)
        ? `${mpr_named(r.requesting_rc_name, r.requesting_rc_code)}${r.requesting_district_name ? `<div class="mpr-sub">${mrq_esc(r.requesting_district_name)}</div>` : ''}`
        : (r.requesting_district_name ? mrq_esc(r.requesting_district_name) : '');

    // The reason of the last Return (budget_allocation.remarks), for everybody who opens a request that is back with someone:
    // "Returned", "Returned to Budget Officer", … Once it is endorsed again its status is no longer a returned one and the
    // card is gone (the remarks stay in the database until the next Return replaces them).
    const returnedCard = (r.remarks && /^returned/i.test(String(r.status_name || '').trim()))
        ? `<div class="mpr-card mpr-card-returned"><h4 class="mpr-card-title">Returned — Remarks</h4><div class="mpr-desc">${mrq_esc(r.remarks)}</div></div>`
        : '';
    // The box a Return's remarks are typed in: only for the user who can decide this step (Process mode); empty each time.
    const remarksCard = !canDecide ? '' : mpr_card('Remarks / Compliance Needed',
        `<p class="mpr-hint">Required when returning${rv.return_actor ? ` — they go to the ${mrq_esc(rv.return_actor)}` : ' — they go to the requesting office'}. Not used when endorsing or approving.</p>` +
        `<textarea id="mpr-remarks" class="mpr-desc-input" rows="3" maxlength="${MPR_REMARKS_MAX}" placeholder="e.g. missing supporting documents, wrong amount"></textarea>`);

    // SARO — RFA only. Editable in Process mode (any FMD reviewer, same latitude as Purpose / Description
    // above), read-only in View mode. mpr_saroPicked seeds from r.saro (the SARO this RFA is already charged
    // to, attached by BudgetAllocationService::attachSaro()) — null for an RFA with none yet.
    const isRfa = String(r.allocation_type || '').toUpperCase() === 'RFA';
    mpr_saroPicked = isRfa ? ((r.saro && mpr_saros.find(x => String(x.id) === String(r.saro.id))) || r.saro || null) : null;
    const saroCard = !isRfa ? '' : mpr_card('SARO', mpr_viewOnly
        ? mpr_saroReadHtml(mpr_saroPicked)
        : mpr_saroPickerHtml(mpr_saroPicked));

    // Requirements Checklist — CBA only. Original / Photocopy are read-only in both View and Process mode (only ever
    // set on the form); FMD Check is editable here too, but only for the Budget Officer specifically (canFmdCheck,
    // not canDecide — the Division Chief / Division Manager / Department Manager can decide their OWN step too, but
    // must not get to tick this). Collected and saved by mpr_decide().
    const isCba = String(r.allocation_type || '').toUpperCase() === 'CBA';
    const requirementsCard = !isCba ? '' : mpr_card('Requirements Checklist', mpr_requirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

    // Requirements Checklist — RFA only ("Processing of RFA and Issuance of CAF", one shared checklist: the CAF this
    // RFA leads to has no checklist of its own — see mpr_cafContextHtml(), which shows this same data on the CAF tab).
    // Same FMD Check latitude as the CBA checklist above (canFmdCheck).
    const rfaRequirementsCard = !isRfa ? '' : mpr_card('Requirements Checklist', mpr_rfaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

    // Requirements Checklist — LAA only ("Issuance of Letter of Advice of Allotment (LAA)"). Same FMD Check latitude
    // as the CBA checklist above (canFmdCheck).
    const isLaa = String(r.allocation_type || '').toUpperCase() === 'LAA';
    const laaRequirementsCard = !isLaa ? '' : mpr_card('Requirements Checklist', mpr_laaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

    const detailsHtml = [
        returnedCard,
        mpr_card('Request',
            mpr_row_('Request Reference Number', mpr_chip(mrq_refOf(r))) +
            step +
            mpr_row_(`${String(r.allocation_type || '').toUpperCase() || 'Allocation'} Number`, number) +
            mpr_row_('Allocation Type', types) +
            mpr_row_('Fiscal Year', mrq_esc(r.fiscal_year)) +
            mpr_row_('Requesting Office', office) +
            (r.parent_allocation_number || r.parent_request_referrence_no ? mpr_row_('Parent Request', mpr_chip(r.parent_allocation_number || r.parent_request_referrence_no)) : '') +
            mpr_row_('Date Created', mrq_esc(mpr_fmtDate(r.created_at)))),
        // RFA / LAA: no Purpose control at all here either — same reasoning as the form's own Purpose and
        // Description section (budget-allocation-form.php): Purpose is silently inherited from the Parent CBA(s)
        // at creation, never independently editable, so showing it here would invite "fixing" a value that was
        // never meant to be picked. #mpr-purpose-input simply doesn't exist for these two types; mpr_decide()'s
        // `if (purposeEl)` guard already no-ops when it's missing, so purpose is never touched by this screen for
        // an RFA/LAA. Editable latitude is UNCHANGED from before (any FMD reviewer currently processing it, same
        // as Description always was) — only the Purpose control and the two-column layout go away.
        (isRfa || isLaa)
            ? mpr_card('Description / Nature of Request',
                (mpr_viewOnly
                    ? (r.description ? `<div class="mpr-desc">${mrq_esc(r.description)}</div>` : '<div class="mpr-empty">No description.</div>')
                    : `<textarea id="mpr-desc-input" class="mpr-desc-input" rows="3" placeholder="No description.">${mrq_esc(r.description || '')}</textarea>` +
                      `<div class="mpr-hint" style="margin:8px 0 0;">Prefilled from the Originating Unit — you can edit this text.</div>`))
            : mpr_card('Purpose and Description',
                `<div class="mpr-pd-grid">` +
                    `<div><div class="mpr-pd-label">Purpose</div>` +
                    (mpr_viewOnly
                        ? (r.purpose ? `<div class="mpr-v">${mrq_esc(r.purpose)}</div>` : '<div class="mpr-empty">No purpose.</div>')
                        : `<select id="mpr-purpose-input" class="mpr-desc-input" style="min-height:auto;">` +
                            `<option value="">Select purpose</option>` +
                            ['Bidding Purpose', 'Others'].map(p =>
                                `<option value="${mrq_esc(p)}"${r.purpose === p ? ' selected' : ''}>${mrq_esc(p)}</option>`).join('') +
                          `</select>`) +
                    `</div>` +
                    `<div><div class="mpr-pd-label">Description</div>` +
                    (mpr_viewOnly
                        ? (r.description ? `<div class="mpr-desc">${mrq_esc(r.description)}</div>` : '<div class="mpr-empty">No description.</div>')
                        : `<textarea id="mpr-desc-input" class="mpr-desc-input" rows="3" placeholder="No description.">${mrq_esc(r.description || '')}</textarea>`) +
                    `</div>` +
                `</div>`),
        mpr_card('Program, Sub-Program and Project',
            mpr_row_('Program', mpr_named(r.program_name, r.program_code)) +
            mpr_row_('Sub-Program', mpr_named(r.sub_program_name, r.sub_program_code)) +
            mpr_row_('Project', mpr_named(r.project_name, r.project_code))),
        mpr_card('Budget Details (from the approved Budget / COB Proposal)', mpr_budgetDetailsCard(r)),
        // no Vendor row: the vendor is not part of the request's details, for the requesting office (View) or for FMD (Process)
        mpr_card('Purchase Documents',
            mpr_docRow('Purchase Request (PR)', r.pr_number, r.pr_amount) +
            mpr_docRow('Purchase Order (PO)', r.po_number, r.po_amount)),
        saroCard,
        mpr_card('Budget Allocation Lines', mpr_linesHtml(r.line_transaction)),
        mpr_card('Supporting Documents', mpr_docsHtml(r.file_attachments)),
        requirementsCard,
        rfaRequirementsCard,
        laaRequirementsCard,
        remarksCard,
    ].join('');
    // With a CAF the body holds two panels (Details, the default, and CAF) switched by the tab bar; without one it is the
    // details alone, exactly as before.
    mpr_$('mpr-body').innerHTML = mpr_cafs.length
        ? `<div id="mpr-panel-details" role="tabpanel" aria-labelledby="mpr-tab-details">${detailsHtml}</div>` +
          `<div id="mpr-panel-caf" role="tabpanel" aria-labelledby="mpr-tab-caf" hidden>${mpr_cafHtml(mpr_cafs, r)}</div>`
        : detailsHtml;
    mpr_renderTabs();
    mpr_$('mpr-remarks')?.addEventListener('input', e => { e.target.classList.remove('is-invalid'); mpr_showErr(''); });
    // Process mode: an edited (not yet saved) Purpose or Description re-renders the live preview — see
    // mpr_schedulePreviewRefresh()'s own comment on why this needs its own staleness token.
    mpr_$('mpr-purpose-input')?.addEventListener('change', mpr_schedulePreviewRefresh);
    mpr_$('mpr-desc-input')?.addEventListener('input', mpr_schedulePreviewRefresh);
    if (!mpr_viewOnly && isRfa) mpr_saroSetupSearch();
    mpr_setButtons(canDecide);
    if (!mpr_viewOnly && isRfa) mpr_saroRenderBalance();   // the SARO this RFA already names: its balance, and Endorse / Approve off when the RFA does not fit it

    mpr_renderPrint();
}

/* ── Print ─────────────────────────────────────────────────── */
// The footer's ONE Print button. What there is to print: the request's own form — CBA / RFA / LAA, by its allocation type
// (the page's mrq_printAllocation()) — and, for an RFA, each of its CAFs (mrq_printCaf()). With one thing to print the button
// prints it; with more (an RFA that has a CAF) it opens a small menu above it: "Print RFA", "Print CAF" — one "Print CAF n of N"
// per CAF when there are several. Any other allocation type has no printed form: no button. (An RFA's two prints for FMD — Full RFA /
// Part II only — are not separate items here: the preview has the switch.)
function mpr_printEntries() {
    if (!mpr_row) return [];
    const type = String(mpr_row.allocation_type || '').toUpperCase();
    if (!['CBA', 'RFA', 'LAA'].includes(type)) return [];
    // The CBA and LAA forms and an RFA's CAFs are for FMD users and administrators to print (the API refuses everyone else too).
    // An RFA is also printed by the office that raised it and by the Region above it — any user with an office (MRQ_HAS_OFFICE;
    // the API checks the record's office again). For anyone else there is nothing to print, so no Print button at all.
    const fmdOrAdmin = MRQ_IS_FMD || MRQ_IS_ADMIN;
    if (!(fmdOrAdmin || (type === 'RFA' && MRQ_HAS_OFFICE))) return [];
    const entries = [];
    entries.push({ label: `Print ${type}`, sub: '', run: () => mrq_printAllocation(mpr_row.allocation_id) });
    if (type === 'RFA' && fmdOrAdmin) {
        const many = mpr_cafs.length > 1;
        mpr_cafs.forEach((c, i) => entries.push({
            label: many ? `Print CAF ${i + 1} of ${mpr_cafs.length}` : 'Print CAF',
            sub:   many ? mpr_fmtDate(c.created_at) : '',
            run:   () => mrq_printCaf(c.id),
        }));
    }
    return entries;
}

function mpr_hidePrint() {
    mpr_closePrintMenu();
    mpr_$('mpr-print-wrap').hidden = mpr_$('mpr-print').hidden = true;
}

/* ── Live Print Preview (right pane) ──────────────────────────────────────────
 * The same two calls the footer's Print button makes (mrq_printAllocation(): GET .../print/payload/allocation/{id}
 * for the payload, then POST .../print/{doc} {format:'html'} for the rendered html) — fetched directly here instead
 * of through print-preview-readone.php's own prp_* system, which owns ONE shared overlay/iframe meant for a single
 * print at a time, not one running alongside this modal's own. Eligibility is exactly mpr_printEntries()'s (empty
 * there = no Print button = nothing this could show either — the API would 403 the fetch below, so it is never even
 * attempted for them). Guarded by the SAME mpr_seq a newer mpr_open() bumps, so a slow fetch for a row the user has
 * since clicked past can never land on top of the next row's own preview. */
function mpr_hidePreview() {
    mpr_$('mpr-modal')?.classList.remove('u-modal-full');
    mpr_$('mpr-modal')?.classList.add('u-modal-lg');
    const pane = mpr_$('mpr-preview-pane');
    if (pane) pane.hidden = true;
    const frame = mpr_$('mpr-preview-frame');
    if (frame) { frame.hidden = true; frame.removeAttribute('srcdoc'); }
    const msg = mpr_$('mpr-preview-msg');
    if (msg) { msg.hidden = false; msg.textContent = 'Loading preview…'; }
}

// The fetched html is the real printed page at its real (A4/legal) size — far wider and taller than this side
// pane, so without this it only ever showed a corner of it. zoom (not transform: scale — that doesn't affect
// an element's layout box, so the iframe would still reserve/scroll its full unscaled size underneath) shrinks
// the page's own layout to fit, leaving the iframe free to show the whole thing with little or no scrolling.
// Injected into the html itself (not onto the <iframe> element) — zoom on the iframe tag only resizes its box
// in the PARENT document, it does not reach inside to the separate document the iframe renders.
function mpr_shrinkPreviewHtml(html) {
    const style = '<style>html{zoom:.55}</style>';
    return html.includes('</head>') ? html.replace('</head>', style + '</head>') : style + html;
}

function mpr_previewHeaders() {
    const token = window.ew?.API_JWT_TOKEN;
    return Object.assign({ 'Content-Type': 'application/json' }, token ? { 'X-Authorization': 'Bearer ' + token } : {});
}

// The doc type + payload of the preview currently loaded (set by mpr_loadPreview()) — kept so an in-progress
// Purpose / Description edit (Process mode, not saved yet) can re-render the SAME payload with just those two
// fields overridden, instead of re-fetching /print/payload/allocation/{id} (which would only ever reflect what
// is already saved, not what the reviewer is still typing).
let mpr_previewDoc = null;
let mpr_previewPayload = null;
let mpr_previewDebounce = null;

// POSTs one payload to /print/{doc} and puts the result in the iframe — the part mpr_loadPreview() and
// mpr_schedulePreviewRefresh() both need, the only difference being where the payload came from and what makes
// their result stale. `isStale()` is checked right before the result is actually written to the frame (not just
// at the top, before the await) — it must cover the fetch itself landing out of order against a newer one.
async function mpr_renderPreviewHtml(doc, payload, isStale) {
    const frame = mpr_$('mpr-preview-frame');
    const msg   = mpr_$('mpr-preview-msg');
    if (!frame || !msg) return;
    try {
        const { html } = await mrq_request(`${MRQ_BASE}/print/${doc}`, {
            method : 'POST',
            headers: mpr_previewHeaders(),
            body   : JSON.stringify(Object.assign({}, payload, { format: 'html' })),
        });
        if (isStale()) return;
        frame.srcdoc = mpr_shrinkPreviewHtml(html);
        frame.hidden = false;
        msg.hidden = true;
    } catch (e) {
        if (isStale()) return;
        msg.hidden = false;
        msg.textContent = 'Preview not available.';
    }
}

async function mpr_loadPreview(r, seq) {
    mpr_previewDoc = null;
    mpr_previewPayload = null;
    if (!mpr_printEntries().length) { mpr_hidePreview(); return; }

    const pane  = mpr_$('mpr-preview-pane');
    const frame = mpr_$('mpr-preview-frame');
    const msg   = mpr_$('mpr-preview-msg');
    if (!pane || !frame || !msg) return;

    pane.hidden = false;
    mpr_$('mpr-modal')?.classList.remove('u-modal-lg');
    mpr_$('mpr-modal')?.classList.add('u-modal-full');
    frame.hidden = true;
    frame.removeAttribute('srcdoc');
    msg.hidden = false;
    msg.textContent = 'Loading preview…';

    try {
        const { doc, payload } = await mrq_request(`${MRQ_BASE}/print/payload/allocation/${encodeURIComponent(r.allocation_id)}`);
        if (seq !== mpr_seq) return;
        mpr_previewDoc = doc;
        mpr_previewPayload = payload;
        await mpr_renderPreviewHtml(doc, payload, () => seq !== mpr_seq);
    } catch (e) {
        if (seq !== mpr_seq) return;
        msg.hidden = false;
        msg.textContent = 'Preview not available.';
    }
}

// Process mode only: Purpose / Description can be edited before the decision is saved (mpr_decide()) — this re-
// renders the preview from whatever is CURRENTLY typed, not what's saved, so the reviewer sees the certificate
// change as they fix a missing/wrong Purpose or Description, same as this form's own Print Preview would once
// saved. Debounced (300ms) so fast typing in Description doesn't fire a render per keystroke; the trailing call
// always wins (each call bumps its own token, checked after the fetch instead of relying on mpr_seq alone, since
// the ROW hasn't changed here — only its fields have — so mpr_seq by itself wouldn't catch an outrun older call).
let mpr_previewLiveToken = 0;
function mpr_schedulePreviewRefresh() {
    if (!mpr_previewPayload) return;   // nothing loaded (ineligible, or still loading) — nothing to patch
    clearTimeout(mpr_previewDebounce);
    mpr_previewDebounce = setTimeout(() => {
        const seq = mpr_seq;
        const token = ++mpr_previewLiveToken;
        const purposeEl = mpr_$('mpr-purpose-input');
        const descEl = mpr_$('mpr-desc-input');
        const patched = Object.assign({}, mpr_previewPayload, {
            purpose: purposeEl ? purposeEl.value : mpr_previewPayload.purpose,
            project_description: descEl ? descEl.value : mpr_previewPayload.project_description,
        });
        mpr_renderPreviewHtml(mpr_previewDoc, patched, () => seq !== mpr_seq || token !== mpr_previewLiveToken);
    }, 300);
}

function mpr_renderPrint() {
    mpr_closePrintMenu();
    const entries = mpr_printEntries();
    const btn = mpr_$('mpr-print');
    mpr_$('mpr-print-wrap').hidden = btn.hidden = entries.length === 0;
    if (!entries.length) return;
    const choose = entries.length > 1;
    btn.textContent = choose ? 'Print' : entries[0].label;
    btn.classList.toggle('has-menu', choose);
    btn.setAttribute('aria-haspopup', choose ? 'menu' : 'false');
    btn.title = choose ? 'Print this RFA or its CAF'
        : (entries[0].label.startsWith('Print CAF') ? 'Print the CAF of this RFA' : `Print this ${String(mpr_row.allocation_type).toUpperCase()}`);
}

// The menu's buttons exist only while it is open (so a closed menu leaves nothing for the Tab key to land on).
function mpr_openPrintMenu() {
    const entries = mpr_printEntries();
    if (entries.length < 2) return;
    const menu = mpr_$('mpr-print-menu');
    menu.innerHTML = entries.map((en, i) =>
        `<button type="button" class="mpr-print-item" role="menuitem" data-i="${i}">${mrq_esc(en.label)}${en.sub ? `<small>${mrq_esc(en.sub)}</small>` : ''}</button>`).join('');
    menu.hidden = false;
    mpr_$('mpr-print').setAttribute('aria-expanded', 'true');
    menu.querySelector('.mpr-print-item').focus();
}

function mpr_closePrintMenu() {
    const menu = mpr_$('mpr-print-menu');
    menu.hidden = true;
    menu.innerHTML = '';
    mpr_$('mpr-print').setAttribute('aria-expanded', 'false');
}

/* ── Wiring ────────────────────────────────────────────────── */
mpr_$('mpr-tabs').addEventListener('click', e => {
    const tab = e.target.closest('.mpr-tab');
    if (tab) mpr_showTab(tab.dataset.tab);
});
// Print: one thing to print -> print it; several (an RFA with a CAF) -> open / close the menu
mpr_$('mpr-print').addEventListener('click', () => {
    const entries = mpr_printEntries();
    if (entries.length === 1) { entries[0].run(); return; }
    if (mpr_$('mpr-print-menu').hidden) mpr_openPrintMenu(); else mpr_closePrintMenu();
});
// a choice in the menu: close it (focus back on Print) and print that
mpr_$('mpr-print-menu').addEventListener('click', e => {
    const item = e.target.closest('.mpr-print-item');
    if (!item) return;
    const entry = mpr_printEntries()[Number(item.dataset.i)];
    mpr_closePrintMenu();
    mpr_$('mpr-print').focus();
    if (entry) entry.run();
});
// a click anywhere else in the modal closes an open menu
mpr_$('mpr-overlay').addEventListener('click', e => { if (!e.target.closest('#mpr-print-wrap')) mpr_closePrintMenu(); });
mpr_$('mpr-close').addEventListener('click', mpr_close);
mpr_$('mpr-cancel').addEventListener('click', mpr_close);
mpr_$('mpr-approve').addEventListener('click', () => mpr_decide('approve'));
mpr_$('mpr-return').addEventListener('click', () => mpr_decide('return'));
// a click on the dark backdrop (not on the box) closes it
mpr_$('mpr-overlay').addEventListener('mousedown', e => { if (e.target === mpr_$('mpr-overlay')) mpr_close(); });
document.addEventListener('keydown', e => {
    if (!mpr_$('mpr-overlay').classList.contains('open')) return;
    // The print preview (opened from the Print buttons) is on top of this modal: its Escape closes IT, and its Tab order is its
    // own — not ours to close this modal with, or to pull the focus back into.
    if (document.getElementById('prp-overlay')?.classList.contains('open')) return;
    // An open Print menu is closed first (Escape), and is moved through with the arrow keys.
    if (!mpr_$('mpr-print-menu').hidden) {
        if (e.key === 'Escape') { e.preventDefault(); mpr_closePrintMenu(); mpr_$('mpr-print').focus(); return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const items = [...mpr_$('mpr-print-menu').querySelectorAll('.mpr-print-item')];
            const at = items.indexOf(document.activeElement);
            items[(at + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
            return;
        }
    }
    if (e.key === 'Escape') { e.preventDefault(); mpr_close(); return; }
    if (e.key === 'Tab') {   // keep the focus inside the modal
        const els = [...mpr_$('mpr-overlay').querySelectorAll('button:not([hidden]):not([disabled]), a[href]')];
        if (!els.length) return;
        const first = els[0], last = els[els.length - 1];
        if (!mpr_$('mpr-overlay').contains(document.activeElement) || (e.shiftKey && document.activeElement === first)) { e.preventDefault(); (e.shiftKey ? last : first).focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
});
</script>
