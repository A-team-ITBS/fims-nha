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
 * Print — up to three separate, always-visible buttons in the footer (mpr_printAllowed() / mpr_renderPrint()), never a dropdown:
 * "Print CBA" / "Print RFA" / "Print LAA" for anyone who isn't an FMD user / admin processing an RFA (a CBA/LAA, or an RFA
 * printed by the office that raised it / the Region above it); for an FMD user / admin on an RFA, that one is swapped for
 * "Print Part II (FMD)" (opens the shared preview already switched to Part II only — the Full RFA is still one click away there,
 * via its own switch), alongside "Print CAF" once the RFA has at least one (several -> prints the latest). Printing goes through
 * the page's mrq_printAllocation() / mrq_printAllocationPart2() / mrq_printCaf() -> the shared print preview
 * (readone/print-preview-readone.php), which memo-req-page.php lifts above this modal; while it is open, this modal's own Escape
 * and Tab handling stand aside so they do not close this modal or steal the focus.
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
.mpr-body-col { flex:1 1 60%;min-width:0;display:flex;flex-direction:column;overflow-y:auto; }
.mpr-preview-pane { flex:1 1 40%;min-width:0;display:flex;flex-direction:column;
    border-left:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF); }
.mpr-preview-pane[hidden] { display:none; }
.mpr-preview-hdr { flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 16px;
    font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569);border-bottom:1px solid var(--afims-border, #E4ECF2); }
/* Zoom controls for the preview (mpr_previewZoomIn/Out() — the fetched page's own layout is shrunk via
   html{zoom:} baked into its html, see mpr_shrinkPreviewHtml()'s own comment; these just change that factor
   on the already-loaded iframe document directly, no re-fetch). Same CBA/RFA/LAA pane, so every type gets it. */
.mpr-preview-zoom { display:flex;align-items:center;gap:6px;flex-shrink:0;text-transform:none;letter-spacing:normal; }
.mpr-preview-zoom-btn { width:22px;height:22px;display:inline-flex;align-items:center;justify-content:center;padding:0;
    border:1px solid var(--afims-border, #E4ECF2);border-radius:5px;background:var(--afims-surface, #FFFFFF);
    color:var(--afims-text-secondary, #475569);font-size:14px;line-height:1;cursor:pointer; }
.mpr-preview-zoom-btn:hover:not(:disabled) { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading, #000E3E); }
.mpr-preview-zoom-btn:disabled { opacity:.4;cursor:default; }
.mpr-preview-zoom-pct { min-width:34px;text-align:center;font-weight:600;font-variant-numeric:tabular-nums; }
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
/* Purpose / Description is editable only at the Budget Officer's step (canFmdCheck), read-only for every
   other reviewer and in View mode. Saved together with Endorse / Return / Approve — see mpr_decide(). */
.mpr-desc-input { display:block;width:100%;min-height:70px;padding:8px 10px;font:13px/1.55 inherit;color:inherit;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;resize:vertical;box-sizing:border-box; }
/* Budget Details card (mpr_budgetDetailsCard()) — 3-column grid of read-only boxes, mirroring the Memo Request
   form's own "COB Balance" look (form/budget-allocation-form.php's .baa-earmarks-balance). */
.mpr-bd-sub { margin-bottom:10px;font-size:12.5px;color:#8A94A6; }
.mpr-bd-grid { display:grid;grid-template-columns:repeat(3, minmax(0,1fr));gap:12px; }
/* A grid row stretches every field to the height of its tallest box (e.g. a wrapped Sub-Component name) —
   .mpr-bd-field/.mpr-bd-box are flex columns so the shorter boxes in that same row grow to match instead
   of staying short with blank space below, and their text is vertically centered rather than top-anchored.
   Nothing is truncated either way — the box never gets overflow/white-space rules, so a long value just
   wraps across lines (grid-template-columns: minmax(0, 1fr) is what lets it wrap instead of overflowing). */
.mpr-bd-field { display:flex;flex-direction:column; }
.mpr-bd-label { margin-bottom:4px;font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;
    color:var(--afims-text-secondary, #475569); }
.mpr-bd-box { flex:1 1 auto;display:flex;align-items:center;padding:8px 10px;font-size:13px;font-variant-numeric:tabular-nums;color:var(--afims-text, #1A1B21);
    background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.mpr-bd-box.is-strong { font-weight:700; }
/* Divider between two or more lines' own groups (mpr_loadBudgetDetails() — one request can reference several COBs).
   height+background instead of border-top: an <hr> with no explicit height/opacity can go nearly invisible
   under a framework's own reset (e.g. Bootstrap's reboot sets hr { opacity:.25 }), so this doesn't rely on one. */
.mpr-bd-sep { margin:18px 0;height:1px;border:none;background:var(--afims-border-strong, #CBD5E1);opacity:1; }
@media (max-width:640px) { .mpr-bd-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
/* …and its amount row — Approved in COB / Issued to Date / This Request / Balance After, all four in one row,
   separate from the descriptive fields above them. */
.mpr-bd-grid-4 { grid-template-columns:repeat(4, minmax(0,1fr)); }
@media (max-width:760px) { .mpr-bd-grid-4 { grid-template-columns:repeat(2, minmax(0,1fr)); } }
/* Computed by FIMS card (mpr_computedFimsHtml()) — same .mpr-bd-label/.mpr-bd-box boxes as Budget Details above,
   just 2 columns instead of 3 (six figures read better in pairs than threes). */
.mpr-cf-grid { grid-template-columns:repeat(2, minmax(0,1fr)); }
@media (max-width:480px) { .mpr-cf-grid { grid-template-columns:minmax(0,1fr); } }
/* SARO card, Trust Fund row (mpr_saroFieldsHtml()): Funding Source / Name of Agency / OR No. / Date, one row. */
.mpr-saro-trust-grid { grid-template-columns:repeat(4, minmax(0,1fr)); }
@media (max-width:760px) { .mpr-saro-trust-grid { grid-template-columns:repeat(2, minmax(0,1fr)); } }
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
/* SARO (RFA only) — READ-ONLY in both View and Process mode: not picked here, auto-resolved from the project's
   own tag (fims.fund_tracking.project_code, set on the SARO's own form — mpr_loadSaros()). Re-synced onto the
   record together with Endorse / Return / Approve — see mpr_decide(). */
.mpr-saro-wrap { position:relative;max-width:420px; }
.mpr-saro-input { display:block;width:100%;padding:8px 10px;font:13px/1.4 inherit;color:inherit;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-sizing:border-box; }
.mpr-saro-input:disabled, .mpr-saro-input[readonly] { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text, #1A1B21);cursor:default; }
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
html.afims-dark[data-bs-theme="dark"] .mpr-saro-input { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);color:var(--afims-text, #E4ECF2); }
/* Budget Allocation Lines (CO only — mpr_coLinesHtml()): the Amount input reuses .mpr-saro-input's own box style,
   just right-aligned and narrower, like every other money cell (.mpr-amt) in this modal's tables. */
.mpr-co-amount { max-width:160px;margin-left:auto;text-align:right;font:600 13px/1.4 'IBM Plex Mono', monospace; }
.mpr-co-remove { background:none;border:none;color:var(--afims-text-muted, #62657E);font-size:16px;line-height:1;cursor:pointer;padding:4px 6px; }
.mpr-co-remove:hover { color:var(--afims-danger, #DC3545); }
/* Account picker (mpr_coAccWire()): a search box over a hidden account_code, with its own result list.
   The list is position:FIXED and placed from the box's own getBoundingClientRect() — .mpr-tbl-wrap above
   is overflow-x:auto, and a non-visible overflow on one axis makes the other clip too, so an absolutely
   positioned list would be cut off at the row. (Same reason pcf-page.php positions its Actions menu this
   way.) Being fixed, it cannot follow a scroll either — mpr_coAccClose() runs on any scroll instead. */
.mpr-co-acc { position:relative;min-width:230px; }
.mpr-co-acc-dd { display:none;position:fixed;z-index:9400;max-height:260px;overflow-y:auto;
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);
    border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
.mpr-co-acc-dd.open { display:block; }
.mpr-co-acc-item { padding:8px 12px;cursor:pointer;border-bottom:1px solid var(--afims-border, #E4ECF2); }
.mpr-co-acc-item:last-child { border-bottom:none; }
.mpr-co-acc-item:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.mpr-co-acc-code { font:600 12.5px/1.3 'IBM Plex Mono', monospace;color:var(--afims-text, #1A1B21); }
.mpr-co-acc-title { font-size:11.5px;color:var(--afims-text-muted, #62657E);margin-top:2px; }
.mpr-co-acc-note { padding:9px 12px;font-size:11.5px;color:var(--afims-text-disabled, #A9AAB8); }
/* Nothing picked (the box was cleared or typed into): the amount it carries is not posted anywhere yet. */
.mpr-co-account-search.is-unset { border-color:var(--afims-danger, #DC3545); }
html.afims-dark[data-bs-theme="dark"] .mpr-co-acc-dd { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .mpr-co-acc-item { border-bottom-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .mpr-co-acc-item:hover { background:#222845; }
html.afims-dark[data-bs-theme="dark"] .mpr-co-acc-code { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .mpr-co-acc-title { color:#9AA3B5; }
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
            <!-- The request's own printed form, loaded live (mpr_loadPreview()) — the same html the footer's print
                 buttons would open, shown here instead of behind a click. Only for whoever a print button is already
                 shown to (mpr_printAllowed()) — the API would 403 anyone else's fetch anyway, so this never even
                 attempts it for them. -->
            <div class="mpr-preview-pane" id="mpr-preview-pane" hidden>
                <div class="mpr-preview-hdr">
                    <span>Print Preview</span>
                    <div class="mpr-preview-zoom">
                        <button type="button" class="mpr-preview-zoom-btn" id="mpr-preview-zoom-out" title="Zoom out" aria-label="Zoom out">&minus;</button>
                        <span class="mpr-preview-zoom-pct" id="mpr-preview-zoom-pct">55%</span>
                        <button type="button" class="mpr-preview-zoom-btn" id="mpr-preview-zoom-in" title="Zoom in" aria-label="Zoom in">+</button>
                    </div>
                </div>
                <div class="mpr-preview-msg" id="mpr-preview-msg">Loading preview…</div>
                <iframe class="mpr-preview-frame" id="mpr-preview-frame" title="Print preview" sandbox="allow-same-origin" hidden></iframe>
            </div>
        </div>
        <div class="mpr-foot">
            <button type="button" class="mpr-btn mpr-btn-return" id="mpr-return" hidden>Return</button>
            <button type="button" class="mpr-btn mpr-btn-approve" id="mpr-approve" hidden>Approve</button>
            <button type="button" class="mpr-btn mpr-btn-ghost" id="mpr-print-part2" title="Print this RFA's Part II only (FMD) — the Full RFA is also one click away, inside the preview" hidden>&#128424;&#65039; Print Part II (FMD)</button>
            <button type="button" class="mpr-btn mpr-btn-ghost" id="mpr-print-caf" title="Print the CAF of this RFA" hidden>&#128424;&#65039; Print CAF</button>
            <button type="button" class="mpr-btn mpr-btn-ghost" id="mpr-print-rfa" hidden>&#128424;&#65039; Print</button>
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
let mpr_saros  = [];      // the SARO(s) tagged to this RFA's project (Process mode, RFA only — see mpr_loadSaros()); [] otherwise
let mpr_saroPicked = null; // the SARO currently shown (read-only — auto-resolved, never picked); null = none tagged yet
let mpr_saroShort = '';    // why the RFA cannot be endorsed / approved on the SARO shown now (more than what is left of it), or '' — see mpr_saroRenderBalance()
let mpr_budgetShort = '';  // why it cannot be endorsed / approved on its COB line(s) (Balance After would go negative), or '' — see mpr_loadBudgetDetails()
let mpr_coAccounts = [];  // accounts a CO line's Amount can be split across (Process mode, CO only — see mpr_loadCoAccounts()); [] otherwise
// CBA's own SARO balance check — warning only (no card, no picker, nothing of the SARO itself ever shown): the
// SARO silently tagged to a CBA's own project (Process mode, CBA only — see mpr_loadCbaSaro()), kept only to
// decide mpr_cbaSaroShort. Entirely separate from mpr_saros/mpr_saroPicked/mpr_saroShort above, which are the
// RFA's own, unrelated SARO concept (fund_tracking_id — the ledger charge, printing, Status of Funds; untouched).
let mpr_cbaSaro = null;    // the SARO resolved for this CBA's project, or null (none tagged — itself a refusal now)
let mpr_cbaSaroShort = ''; // why a CBA cannot be endorsed / approved (none tagged, or not enough left on it), or '' — see mpr_cbaSaroRenderWarning()

/* ── Open / close ──────────────────────────────────────────── */
// viewOnly = true: the read-only "View" (the details, for any user); otherwise "Process" (the details + the decision buttons
// for the FMD user whose step it is).
async function mpr_open(id, viewOnly = false) {
    const seq = ++mpr_seq;
    mpr_row    = null;
    mpr_busy   = false;
    mpr_saroShort = '';
    mpr_cbaSaroShort = '';
    mpr_cbaSaro = null;
    mpr_budgetShort = '';
    mpr_$('mpr-approve').disabled = false;   // a previous request may have left it off (mpr_saroRenderBalance() / mpr_loadBudgetDetails())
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
    mpr_$('mpr-close').focus(); // the footer's own "Close" button is gone — the top-right X is the only close control left

    // The global page preloader (app/preloader.php) — its own fetch/XHR tracking only runs during the page's
    // initial load, so a later open like this one needs the manual show()/hide() it exposes for exactly that.
    // Sits well above this modal (z-index 999999 vs. .mpr-overlay's 9060), covering its own "Loading…"
    // placeholder with the app's usual branded one while the request's details (and an RFA's CAFs) come in.
    if (window.PagePreloader) window.PagePreloader.show();

    try {
        const json = await mrq_request(`${MRQ_API}/read/${encodeURIComponent(id)}`);
        if (seq !== mpr_seq) return;
        // An RFA's CAFs (any mode), Process mode only the live SARO tagged to its project (mpr_loadSaros()), and
        // Process mode only on a CO request the accounts a line's Amount can be split across (mpr_loadCoAccounts())
        // — in parallel, none of the three depends on another. mpr_reserveNumber() rides along (its own result is
        // written straight onto json.data, so there is nothing to destructure for it): it must finish before BOTH
        // mpr_render() and mpr_loadPreview() below, which is what awaiting it here buys — otherwise the number row
        // and the print preview would be drawn from a record that has no number yet.
        const [cafs, saros, cbaSaro, coAccounts] = await Promise.all([mpr_loadCafs(json.data), mpr_loadSaros(json.data), mpr_loadCbaSaro(json.data), mpr_loadCoAccounts(json.data), mpr_reserveNumber(json.data), mpr_loadRequirementsChecklists()]);
        if (seq !== mpr_seq) return;
        mpr_row  = json.data;
        mpr_cafs = cafs;
        mpr_saros = saros;
        mpr_cbaSaro = cbaSaro;
        mpr_coAccounts = coAccounts;
        mpr_saroPicked = null; // mpr_render() seeds it from mpr_row.saro, below
        mpr_render(mpr_row);
        mpr_loadPreview(mpr_row, seq);          // fire-and-forget: its own seq guard covers a row opened right after
        mpr_loadBudgetDetails(mpr_row, seq);     // same deal — fills in #mpr-bd-body once its own fetches land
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

// The SARO tagged to this RFA's own project (GET /budget_allocation/saros?project_code=, fims.fund_tracking
// .project_code — "02 - alter_table/91", set on the SARO's own form, not here) — same lookup
// form/budget-allocation-form.php's SARO section now uses (sarAutoResolveFromProject()). Normally one row, or
// none when nothing is tagged yet. Not asked for in View mode, or for a CBA/LAA: nothing there would show it.
async function mpr_loadSaros(row) {
    if (mpr_viewOnly || !row || String(row.allocation_type || '').toUpperCase() !== 'RFA') return [];
    const code = row.project_code || '';
    if (!code) return [];
    try {
        const json = await mrq_request(`${MRQ_BASE}/budget_allocation/saros?project_code=${encodeURIComponent(code)}`);
        return Array.isArray(json.data) ? json.data : [];
    } catch (e) {
        mrq_toast(`Could not load the project's SARO: ${e.message}`, 'warning');
        return [];
    }
}

// The SARO tagged to a CBA's own project — loaded silently (Process mode, CBA only), purely to check its
// requested amount against the balance (mpr_cbaSaroRenderWarning()): nothing about the SARO itself is ever
// shown — no card, no picker — unlike mpr_loadSaros() above, which is the RFA's own, unrelated SARO concept.
async function mpr_loadCbaSaro(row) {
    if (mpr_viewOnly || !row || String(row.allocation_type || '').toUpperCase() !== 'CBA') return null;
    const code = row.project_code || '';
    if (!code) return null;
    try {
        const json = await mrq_request(`${MRQ_BASE}/budget_allocation/saros?project_code=${encodeURIComponent(code)}`);
        return Array.isArray(json.data) && json.data.length ? json.data[0] : null;
    } catch (e) {
        mrq_toast(`Could not look up the project's SARO: ${e.message}`, 'warning');
        return null;
    }
}

// The request's own CBA / RFA / LAA number, given HERE — at the Budget Officer's step, as this modal opens (POST
// /budget_allocation/reserve_number/{id}, BudgetAllocationService::reserveAllocationNumber()) rather than at the final
// approval, so the step that prints the certificate already has the real number instead of an empty spot. Written
// straight onto the row, which is what mpr_render() and the print preview then show, and kept by every later step.
//
// Asked for by the Budget Officer only, opening a request at their OWN step ("Process", so not mpr_viewOnly; rv.actor
// is the Budget Officer, so not the later steps; can_decide, so not a bystander) that has no number yet — for
// everybody else this is a no-op that asks the API for nothing. The API checks all of it again regardless.
//
// Never fatal: the details still open without a number (mpr_render() shows its "not assigned yet" note in its place),
// and the final approval would still number the request.
async function mpr_reserveNumber(row) {
    if (mpr_viewOnly || !row || row.allocation_number) return;
    const rv = row.review || {};
    if (!rv.in_review || rv.can_decide !== true || rv.actor !== 'Budget Officer') return;
    try {
        const json = await mrq_request(`${MRQ_API}/reserve_number/${encodeURIComponent(row.allocation_id)}`, {
            method : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body   : '{}',   // nothing to send — but an empty body with a JSON content type trips some body parsers
        });
        if (json.allocation_number) row.allocation_number = json.allocation_number;
    } catch (e) {
        mrq_toast(`Could not assign the allocation number: ${e.message}`, 'warning');
    }
}

// Accounts a CO line's own Amount can be split across (mpr_coLinesHtml()) — every Active, postable account (not
// just account 214, "Work-in-Process Inventory" — a CO line's usual one): the point is DISTRIBUTING that one
// amount across whichever different accounts it actually needs to land on, not just among WIP's own sub-accounts.
// account_code/account_title ARE written back now (mpr_decide()'s CO save) — safe to, unlike an earlier version
// of this feature assumed: CO/COE detection keys off a line's project_code, not whether account_code is null (see
// form/budget-allocation-form.php, cobApplyAccountCodeVisibility()'s own doc comment) — a CO line naming a real
// account here doesn't make it misread as COE anywhere.
async function mpr_loadCoAccounts(row) {
    // CBA never shows the Budget Allocation Lines editor regardless of document_type (mpr_render() skips the
    // card outright for it) — no point fetching the account list it would otherwise feed. Otherwise the list is
    // needed by whatever mpr_splitsAcrossAccounts() says gets the editable grid — CO and COE alike.
    if (mpr_viewOnly || !row || !mpr_splitsAcrossAccounts(row)
        || String(row.allocation_type || '').toUpperCase() === 'CBA') return [];
    try {
        // Every active, postable account — not just the "1-04-03" (Work-in-Process Inventory) branch 214 itself
        // belongs to: the point of splitting a CO line across several rows is to DISTRIBUTE its amount across
        // whichever different accounts it actually needs to land on, not just among WIP's own sub-accounts.
        // Same ?postable_only=1 scope the Budget Request form's own Account Code picker uses (routes/chart_of_accounts.php).
        const json = await mrq_request(`${MRQ_BASE}/chart_of_accounts/all?postable_only=1`);
        return Array.isArray(json.data) ? json.data : [];
    } catch (e) {
        mrq_toast(`Could not load the list of accounts: ${e.message}`, 'warning');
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
    ['mpr-return', 'mpr-approve', 'mpr-close'].forEach(id => { mpr_$(id).disabled = busy; });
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
    app.textContent = '✓ ' + ((!canDecide || rv.is_final) ? 'Approve' : 'Endorse');
    app.title = canDecide && rv.next_status ? `Its status becomes ${rv.next_status}` : '';
    // "Return to Budget Officer" (or whichever step is one back) when it goes one step back, plain "Return" when it goes to the requesting office
    ret.textContent = '↩ ' + (canDecide && rv.return_actor ? `Return to ${rv.return_actor}` : 'Return');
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
        mpr_saroRenderBalance();
        // TEMP: validation checks commented out below — Endorse/Approve no longer blocked by these.
        // if (mpr_saroShort) { mpr_showErr(`${mpr_saroShort} Tag the project to a SARO with enough balance (on the SARO's own form), or return the RFA so its amount is lowered.`); return; }
        // Same deal for a CBA with no SARO tagged to its own project at all, or one that does not fit the SARO it
        // has (mpr_cbaSaroShort — warning only, no card/picker; mpr_cbaSaroRenderWarning() already shows the
        // inline banner, this is the SweetAlert2 fallback for Endorse/Approve, same pattern as mpr_budgetShort
        // just below).
        // if (mpr_cbaSaroShort) {
        //     await Swal.fire({
        //         title: 'SARO Required',
        //         text: `This CBA cannot be endorsed or approved: ${mpr_cbaSaroShort}`,
        //         icon: 'warning',
        //         confirmButtonText: 'OK',
        //         confirmButtonColor: '#dc3545',
        //     });
        //     return;
        // }
        // A line whose Balance After This CBA (Budget Details) would go negative — CBA only, at the user's
        // request; RFA/LAA/CO are left unblocked by this (the other checks above stay commented out for
        // every type). mpr_loadBudgetDetails() computes mpr_budgetShort for any type, so the gate here is on
        // the request's own allocation_type, not on mpr_budgetShort alone.
        if (mpr_budgetShort && String(mpr_row.allocation_type || '').toUpperCase() === 'CBA') {
            await Swal.fire({
                title: 'Insufficient Budget Balance',
                text: `This CBA cannot be endorsed or approved: ${mpr_budgetShort}`,
                icon: 'warning',
                confirmButtonText: 'OK',
                confirmButtonColor: '#dc3545',
            });
            return;
        }
        // CO only (both are no-ops, returning true/ok, for anything else): every line must name an account,
        // and the split must total the RFA's own requested amount, before it can be endorsed or approved.
        // The account check is NOT redundant — the picker is a search box now, and typing in one without
        // choosing from the list deliberately leaves the row with no account (mpr_coAccWire()), where the
        // old <select> could never be empty.
        // if (!mpr_coAccountsPicked()) { mpr_showErr('Every Budget Allocation Line must have an account — pick one from the list for the highlighted row.'); return; }
        // if (!mpr_coRenderTotal()) { mpr_showErr('The Budget Allocation Lines must total the RFA amount before this can be endorsed or approved.'); return; }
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
        // Purpose / Description may have been edited in place (Budget Officer only — see mpr_render()'s
        // canFmdCheck gate) — there's no separate Save button for either any more, so they're saved here,
        // together with this one decision, instead. Only sent if actually changed.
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

        // SARO — read-only here (not picked), but still re-synced on every decision: mpr_saroPicked is whatever
        // GET /budget_allocation/saros?project_code= found for this RFA's project (mpr_loadSaros(), at open) —
        // if the project's own SARO tag changed since this RFA was last saved, this brings fund_tracking_id back
        // in step with it. Only sent if it actually changed. Gated on the request's own type/mode directly (RFA,
        // Process mode — same test mpr_loadSaros() itself uses), not on a specific DOM element's presence: the
        // card's own markup can change freely without silently breaking this sync.
        if (!mpr_viewOnly && mpr_row && String(mpr_row.allocation_type || '').toUpperCase() === 'RFA') {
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

        // Budget Allocation Lines (CO only — same "edited in place, saved together with the decision" convention
        // as Purpose / Description / SARO above). A CO request always has exactly ONE project block
        // (mpr_row.projects[0]); only its line_transaction changes here — every other field of that block (its
        // program_code, project_code, budget_allocation_project_id, ...) is sent back exactly as loaded, never
        // reconstructed, so nothing about the project itself can be corrupted by this save. A Project can carry
        // MORE THAN ONE approved budget line (e.g. two Sub-Components, each its own budget_line_item_id and its
        // own CBA earmark — see mpr_budgetDetailsGroupHtml's own "two or more lines" case) — each row is matched
        // back to ITS OWN original line by budget_line_item_id (mpr_coCollectLines()'s own data-bli-id), not
        // flattened onto the FIRST line's id for every row: doing that used to merge two distinct earmarks into
        // one on save, so a second line's own amount silently started competing against the first line's own
        // (smaller) balance instead of its own — exactly the "exceeds the parent CBA's available balance" error
        // that surfaced once a reviewer opened a multi-line Project here and saved (even without adding a row).
        // A brand-new row (added via "+ Add Line", no data-bli-id of its own yet) still falls back to the first
        // original line — same as before — because there's no UI yet to tell it which OTHER line it should be.
        const coBody = mpr_$('mpr-co-lines-body');
        if (coBody && Array.isArray(mpr_row.projects) && mpr_row.projects[0]) {
            const originalLines = Array.isArray(mpr_row.line_transaction) ? mpr_row.line_transaction : [];
            const base = originalLines[0] || {};
            const byId = new Map(originalLines.filter(o => o.budget_line_item_id != null).map(o => [String(o.budget_line_item_id), o]));
            const newLines = mpr_coCollectLines().map(l => {
                const own = l.budget_line_item_id != null ? byId.get(String(l.budget_line_item_id)) : null;
                const src = own || base;
                return {
                    ...src,
                    account_code: l.account_code || null,
                    account_title: l.account_title || null,
                    requested_amount: l.requested_amount,
                    allocated_amount: src.allocated_amount ?? null,
                };
            });
            const changed = newLines.length !== originalLines.length || newLines.some((l, i) => {
                const o = originalLines[i] || {};
                return l.requested_amount !== (Number(o.requested_amount) || 0) || l.account_code !== (o.account_code || null)
                    || String(l.budget_line_item_id ?? '') !== String(o.budget_line_item_id ?? '');
            });
            if (changed) {
                await mrq_request(`${MRQ_API}/update/${encodeURIComponent(mpr_row.allocation_id)}`, {
                    method : 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ projects: [{ ...mpr_row.projects[0], line_transaction: newLines }] }),
                });
                mpr_row.line_transaction = newLines;
                mpr_row.projects[0].line_transaction = newLines;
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

// Endorse / Approve are off while the RFA does not fit its SARO, a CBA has none tagged (or does not fit the one
// it has — mpr_cbaSaroShort, mpr_cbaSaroRenderWarning(), a separate, warning-only check: no card, no picker, see
// its own comment), or a budget line it draws from would go negative (Return stays either way); the reason is its
// tooltip. Despite the name, this now guards on mpr_saroShort (mpr_saroRenderBalance()), mpr_cbaSaroShort and
// mpr_budgetShort (mpr_loadBudgetDetails()) — kept under its original name since mpr_setBusy() and
// mpr_saroRenderBalance() already call it by it.
function mpr_saroApplyGuard() {
    const app = mpr_$('mpr-approve');
    if (!app) return;
    // mpr_saroShort / mpr_cbaSaroShort (SARO shortfall, RFA and CBA respectively) no longer block the button —
    // commented out at the user's request. mpr_budgetShort (Balance After This CBA going negative) DOES, but
    // CBA only, per the user's own follow-up — RFA/LAA/CO stay unblocked by it.
    const isCba = String((mpr_row && mpr_row.allocation_type) || '').toUpperCase() === 'CBA';
    const reason = isCba ? mpr_budgetShort : '';
    app.disabled = mpr_busy || reason !== '';
    // the tooltip: why it is off, else what its status becomes (what mpr_setButtons() gave it)
    const rv = mpr_review();
    app.title = reason || (!app.hidden && rv.next_status ? `Its status becomes ${rv.next_status}` : '');
}

// The panel under the SARO picker: Current balance · This RFA · Balance after this RFA, red with a message when the RFA is more than what is left.
function mpr_saroRenderBalance() {
    const box = mpr_$('mpr-saro-bal'), alertEl = mpr_$('mpr-saro-alert');
    const f = mpr_saroFigures();
    mpr_saroShort = f && f.short > 0
        ? `SARO ${f.saro.reference_id || ('#' + f.saro.id)} has only ${mrq_money(Math.max(0, f.left))} left and this RFA is ${mrq_money(f.requested)} (${mrq_money(f.short)} short).`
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

// CBA's own SARO balance — warning only (#mpr-cba-saro-alert, rendered only for CBA): no breakdown panel, no
// picker, nothing about the SARO itself is ever shown, unlike mpr_saroRenderBalance() above (the RFA's own,
// unrelated concept). mpr_cbaSaro is loaded once, silently, at open() (mpr_loadCbaSaro()); a CBA's requested_total
// never changes in this modal (it has no editable Budget Allocation Lines here — see mpr_render()'s own comment
// on isCba above), so this needs no recompute hook the way mpr_saroRenderBalance() needs sarRefreshNote()-style
// re-triggering. Unlike the RFA check, "no SARO at all" is ITSELF a refusal here, not a pass-through.
function mpr_cbaSaroRenderWarning() {
    const el = mpr_$('mpr-cba-saro-alert');
    const s = mpr_cbaSaro;
    if (!s) {
        mpr_cbaSaroShort = 'No SARO is tagged to this project yet.';
    } else if (s.balance === undefined || s.balance === null || !mpr_row) {
        mpr_cbaSaroShort = '';
    } else {
        const requested = Number(mpr_row.requested_total) || 0;
        const left = Number(s.balance) || 0;
        const over = requested - left;
        mpr_cbaSaroShort = over > 0.004
            ? `SARO ${s.reference_id || ('#' + s.id)} has only ${mrq_money(Math.max(0, left))} left and this CBA is ${mrq_money(requested)} (${mrq_money(over)} short).`
            : '';
    }
    if (el) {
        el.hidden = mpr_cbaSaroShort === '';
        el.textContent = mpr_cbaSaroShort ? `${mpr_cbaSaroShort} It cannot be endorsed or approved on this SARO.` : '';
    }
    mpr_saroApplyGuard();
}

// View mode: a plain read-out, nothing to pick.
// Program Source / Funding Source / SARO No. / Date — Program Source is NOT the project itself, it's the
// Program Source lookup each of the request's budget lines carries (same field Budget Details shows per line,
// detail.program_source_name — mpr_budgetDetailsGroupHtml() above); a request can reference more than one budget
// line (e.g. a CO line split across accounts, or several COBs), so there can be more than one — filled in by
// mpr_renderSaroProgramSources() below, off the SAME GET /budget_line_item/by_ids rows mpr_loadBudgetDetails()
// already fetches for Budget Details (no second request). The rest is copied straight off the tagged
// fund_tracking record (funding_source = fims.fund_tracking_type.fund_tracking_code, joined server-side —
// BudgetAllocationService::attachSaro() / fetchSaros()) — shown as their own labeled boxes (same
// .mpr-bd-label/.mpr-bd-box look as Budget Details / Computation above) ahead of the rest of the card, in both
// View and Process mode. Nothing here is picked — see mpr_loadSaros()'s own comment. A Trust Fund-tagged project
// has no SARO No. of its own worth showing here, so that row swaps SARO No. for Name of Agency, OR No. and Date
// (the OR raised against it, s.or_no/s.or_date — BudgetAllocationService::latestOrsByParent(), "if any": both are
// null when none has been raised yet) — one row, four boxes, same as Funding Source alongside them.
function mpr_saroFieldsHtml(s) {
    const field = (label, value, hint) => `<div class="mpr-bd-field"><div class="mpr-bd-label">${mrq_esc(label)}</div>` +
        `<div class="mpr-bd-box">${value}</div>` +
        (hint ? `<div class="mpr-hint" style="margin:4px 0 0;">${hint}</div>` : '') +
        `</div>`;
    const sourceBox = `<div class="mpr-bd-field" style="margin-bottom:12px;">` +
        `<div class="mpr-bd-label">Program Source</div>` +
        `<div id="mpr-saro-source-body" style="display:flex;flex-direction:column;gap:6px;"><div class="mpr-bd-box">${mpr_dash}</div></div>` +
        `<div class="mpr-hint" style="margin:4px 0 0;">&#10003; Filled automatically from the approved COB</div>` +
    `</div>`;
    if (!s) return sourceBox;
    const isTrustFund = String(s.funding_source || '').toUpperCase().replace(/_/g, ' ') === 'TRUST FUND';
    if (isTrustFund) {
        return sourceBox + `<div class="mpr-bd-grid mpr-saro-trust-grid" style="margin-bottom:8px;">` +
            field('Funding Source', mrq_esc(s.funding_source)) +
            field('Name of Agency', s.agency_name ? mrq_esc(s.agency_name) : mpr_dash) +
            field('OR No.', s.or_no ? mrq_esc(s.or_no) : mpr_dash) +
            field('Date', s.or_date ? mrq_esc(mpr_fmtDate(s.or_date)) : mpr_dash) +
        `</div>`;
    }
    const balHint = typeof s.balance === 'number' ? `Filtered by Funding Source &middot; balance ${mrq_money(s.balance)}` : '';
    return sourceBox + `<div class="mpr-bd-grid" style="margin-bottom:8px;">` +
        field('Funding Source', s.funding_source ? mrq_esc(s.funding_source) : mpr_dash, 'SARO or Trust Fund') +
        field('SARO No.', s.reference_id ? mrq_esc(s.reference_id) : mpr_dash, balHint) +
        field('Date', s.date ? mrq_esc(mpr_fmtDate(s.date)) : mpr_dash) +
    `</div>`;
}

// Fills #mpr-saro-source-body (inside the SARO card's Program Source box) once mpr_loadBudgetDetails() has its
// own already-fetched budget-line rows — distinct, non-empty program_source_name values, one box per name (most
// requests have exactly one; more appear stacked when the lines resolve to different Program Sources). Absent
// entirely for a CBA/LAA (the SARO card, and this placeholder, is never rendered — isRfa gates it in
// mpr_render()), so the null-check here just lets that case fall through quietly.
function mpr_renderSaroProgramSources(details) {
    const body = mpr_$('mpr-saro-source-body');
    if (!body) return;
    const names = [...new Set((Array.isArray(details) ? details : [])
        .map(d => String(d.program_source_name || '').trim())
        .filter(Boolean))];
    body.innerHTML = names.length
        ? names.map(n => `<div class="mpr-bd-box">${mrq_esc(n)}</div>`).join('')
        : `<div class="mpr-bd-box">${mpr_dash}</div>`;
}

function mpr_saroReadHtml(s) {
    const fields = mpr_saroFieldsHtml(s);
    if (!s) return fields + '<div class="mpr-empty">No SARO charged.</div>';
    return fields + `<div class="mpr-sub">${mrq_esc(mpr_saroSub(s, true))}</div>`;
}

// Process mode: READ-ONLY, same as mpr_saroReadHtml() minus the "amount · dated · description" sub-line — not
// picked here any more (fims.fund_tracking.project_code is tagged on the SARO's own form, found by
// mpr_loadSaros() for this RFA's own project; see that function's own comment). Mirrors the create form's own
// read-only display (form/budget-allocation-form.php, #saro_display). mpr_saroFieldsHtml() above already shows
// the SARO No. itself, so no separate "#mpr-saro-display" box is rendered any more — only an empty-state message
// when nothing is tagged. The shortfall CHECK is untouched (mpr_saroRenderBalance() still sets mpr_saroShort off
// the #mpr-saro-bal/#mpr-saro-alert ids; its null-safe guards just skip the display since neither is rendered any
// more), so Endorse / Approve still gets disabled and mpr_decide() still refuses to save over the SARO's balance.
function mpr_saroPickerHtml(s) {
    const fields = mpr_saroFieldsHtml(s);
    return s ? fields : fields + '<div class="mpr-empty">No SARO is tagged to this project yet.</div>';
}

// "Budget Details (from the approved Budget / COB Proposal)" — shown right after Program, Sub-Program and
// Project. Synchronous placeholder only — mpr_render() can't await a fetch — filled in moments later by
// mpr_loadBudgetDetails(), which has the request's own real budget line(s) to work with (r.line_transaction,
// already on hand) plus two NEW fetches this card is the only caller of: GET /budget_line_item/by_ids (the live
// Component / Sub-Component / Source of Fund / Program Source / ceiling figures — none of which are saved onto
// the request's own line_transaction snapshot, only ever looked up live by the create form's cobSelect()) and
// GET /budget_line_item/{id}/earmarks (every OTHER request currently holding a reservation against the same
// COB line, to total "Issued to Date"). "Budget Proposal" (which budget_req the COB line came from) is still
// not fetched anywhere in this modal, so it stays a dash.
// The Part II figures, read off the print-payload response (payload.computed_by_fims —
// RfaPrintService::computedByFims(), FMD only — PrintPayloadService::forAllocation() omits the key entirely for
// anyone else, or when there is no COB line to read it from). Boxes reuse Budget Details' own
// .mpr-bd-label/.mpr-bd-box look (mpr_budgetDetailsGroupHtml()), 2 columns instead of 3 (.mpr-cf-grid).
function mpr_computedFimsHtml(c) {
    if (!c) return '<div class="mpr-empty">Not available.</div>';
    const field = (label, value, hint) => `<div class="mpr-bd-field"><div class="mpr-bd-label">${mrq_esc(label)}</div>` +
        `<div class="mpr-bd-box">${mrq_money(value)}</div>` +
        `<div class="mpr-hint" style="margin:4px 0 0;">${mrq_esc(hint)}</div></div>`;
    return `<div class="mpr-bd-grid mpr-cf-grid">` +
        field('Funds Available for the Year', c.funds_available, 'New SARO (new works): current-year source · Carry-over: fund balance + accounts payable') +
        field('Contracted / Planned to Date', c.contracted_planned, 'Accounts payable + RFAs currently being processed') +
        field('Balance (B − C)', c.balance, 'B − C') +
        field('Payments for the Year', c.payments_for_year, 'Payments for the year') +
        field('RFA Amount', c.rfa_amount, 'RFA amount from the request') +
        field('Total Allotment (H ± I)', c.total_allotment, 'H ± I (I = de-obligation requested by the Region)') +
    `</div>`;
}

// Fills #mpr-computed-fims-body once the print-payload fetch lands (mpr_loadPreview() calls this right after
// setting mpr_previewPayload — same data, no second API call). Absent entirely — the whole card never rendered
// in the first place, isRfa gates it in mpr_render() — for a CBA/LAA; here the body just shows "Not available."
// for an RFA whose viewer isn't FMD (the key is omitted) or that has no COB line yet to compute from (null).
function mpr_renderComputedFims(payload) {
    const body = mpr_$('mpr-computed-fims-body');
    if (!body) return;
    body.innerHTML = mpr_computedFimsHtml(payload && payload.computed_by_fims);
}

/* Is this request a DIRECT COE DRAW — every one of its project blocks a COE account picked straight off
   the COB, with no Parent CBA and no Program / Sub-Program / Project behind it
   (budget_allocation_project.is_direct_draw)? RFA/LAA only; a CBA never is.

   What it changes: the "Program, Sub-Program and Project" card is dropped, and inside Budget Details the
   Component and Program Source boxes go while Sub-Component is relabelled "Component"
   (mpr_budgetDetailsGroupHtml()). None of those CAN hold anything for such a request — a direct draw is
   refused outright if it carries a Program, Sub-Program or Project
   (BudgetAllocationService::validateReferences()), and a COE line has neither an outer Component nor a
   Program Source — so showing them is a row of empty dashes that reads as missing data rather than as
   not-applicable. Every other kind of request is untouched.

   `every`, not `some`: a request mixing a direct block with a parent-backed one still HAS a programme to
   show, and hiding it there would lose real information. mpr_row.projects is the same per-block array the
   form saves (fetchProjectBlocksFor()); no blocks at all = not a direct draw, so nothing is hidden. */
function mpr_isDirectCoe(r) {
    const blocks = Array.isArray(r?.projects) ? r.projects : [];
    return blocks.length > 0 && blocks.every(b => b && b.is_direct_draw === true);
}

function mpr_budgetDetailsCard(r) {
    const lines = Array.isArray(r.line_transaction) ? r.line_transaction : [];
    if (!lines.length) return '<div class="mpr-empty">No budget line item connected to this request.</div>';
    return `<div class="mpr-bd-sub">Budget Proposal ${mpr_dash} · FY ${mrq_esc(r.fiscal_year || '—')} · ${mrq_esc(r.requesting_rc_name || '—')}</div>` +
        `<div id="mpr-bd-body"><div class="mpr-loading">Loading…</div></div>`;
}

// One line's own group of boxes — detail is one row of GET /budget_line_item/by_ids's data, already joined to
// its live Component / Sub-Component / Source of Fund / Program Source and its ceiling figures (suggested_amount,
// adjustment, obligation). requestedAmount is THIS request's own ask against it (summed from line_transaction,
// in case the same line is named more than once); issuedToDate is every OTHER live request's active earmark
// against it (mpr_loadBudgetDetails() sums it from GET /budget_line_item/{id}/earmarks, excluding this request's
// own row so a request that is already Approved doesn't count its own reservation twice).
// Returns { html, balanceAfter, label } rather than plain html — mpr_loadBudgetDetails() reads balanceAfter back
// to block Endorse / Approve (mpr_budgetShort) when a line would go negative; label names which one, for its message.
// isDirectCoe (mpr_isDirectCoe(), passed by the caller) changes three things about this group, and only
// for a direct COE draw:
//   * Component is dropped — a COE line is budgeted under one classification, not a Component/Sub-Component
//     pair, so the outer one is always empty;
//   * Sub-Component is then LABELLED "Component", since with the pair gone it is simply the line's
//     component. Same value either way (detail.sub_component_name) — only the label changes;
//   * Program Source is dropped, there being none for a COE line;
//   * and with two boxes gone, Source of Fund joins the other two on ONE row instead of being left
//     alone under a half-empty one.
// Every other kind of request keeps the original two rows, all five fields.
function mpr_budgetDetailsGroupHtml(typeLabel, detail, requestedAmount, issuedToDate, isDirectCoe) {
    const field = (label, value, strong) => `<div class="mpr-bd-field"><div class="mpr-bd-label">${mrq_esc(label)}</div>` +
        `<div class="mpr-bd-box${strong ? ' is-strong' : ''}">${value}</div></div>`;
    const ceiling = (Number(detail.revised_amount) || 0) - (Number(detail.obligation) || 0);
    const balanceAfter = ceiling - issuedToDate - requestedAmount;
    // No account_code/account_title header — a CO line's account is always 214 "Work-in-Process Inventory", an
    // internal posting detail the office never picks or sees (same reasoning budget-allocation-form.php's own
    // cobApplyAccountCodeVisibility() hides it for), not a meaningful way to tell two groups apart here either.
    const typeOfFund = field('Type of Fund', detail.type_of_fund ? mrq_esc(detail.type_of_fund) : mpr_dash);
    const sourceOfFund = field('Source of Fund', detail.source_of_fund ? mrq_esc(detail.source_of_fund) : mpr_dash);

    // A direct COE draw has three descriptive fields left, so they go in ONE row of the 3-column grid:
    // dropping Component and Program Source otherwise left Type of Fund + Component short of a third
    // column, and Source of Fund alone on a row of its own below it. The non-COE layout below is
    // unchanged — two rows, 3 columns then 2.
    const descriptive = isDirectCoe
        ? `<div class="mpr-bd-grid">` +
              typeOfFund +
              field('Component', detail.sub_component_name ? mrq_esc(detail.sub_component_name) : mpr_dash) +
              sourceOfFund +
          `</div>`
        : `<div class="mpr-bd-grid">` +
              typeOfFund +
              field('Component', detail.component_name ? mrq_esc(detail.component_name) : mpr_dash) +
              field('Sub-Component', detail.sub_component_name ? mrq_esc(detail.sub_component_name) : mpr_dash) +
          `</div>` +
          `<div class="mpr-bd-grid mpr-cf-grid" style="margin-top:12px;">` +
              sourceOfFund +
              field('Program Source', detail.program_source_name ? mrq_esc(detail.program_source_name) : mpr_dash) +
          `</div>`;

    const html = descriptive +
    `<div class="mpr-bd-grid mpr-bd-grid-4" style="margin-top:12px;">` +
        field('Approved in COB', mrq_money(detail.suggested_amount)) +
        field(`${typeLabel}s Issued to Date`, mrq_money(issuedToDate)) +
        field('This Request', mrq_money(requestedAmount)) +
        field(`Balance After This ${typeLabel}`, mrq_money(balanceAfter), true) +
    `</div>`;
    const label = detail.component_name || detail.type_of_fund || (detail.budget_line_item_id != null ? `Budget line #${detail.budget_line_item_id}` : 'This budget line');
    return { html, balanceAfter, label };
}

// Fills #mpr-bd-body with one group per DISTINCT budget_line_item_id the request references — a line named more
// than once (two project blocks drawing on the same COB) gets its requested amounts summed into ONE group, not
// shown twice. Guarded by mpr_seq, same as mpr_loadPreview() alongside it.
async function mpr_loadBudgetDetails(r, seq) {
    const body = mpr_$('mpr-bd-body');
    if (!body) return;   // mpr_budgetDetailsCard() already rendered "No budget line item…" — nothing to fill in

    const lines = Array.isArray(r.line_transaction) ? r.line_transaction : [];
    const requestedById = {};
    lines.forEach(l => {
        const id = l.budget_line_item_id;
        if (id == null) return;
        requestedById[id] = (requestedById[id] || 0) + (Number(l.requested_amount) || 0);
    });
    const ids = Object.keys(requestedById);
    const typeLabel = String(r.allocation_type || 'CBA').toUpperCase();

    try {
        const detailsJson = await mrq_request(`${MRQ_BASE}/budget_line_item/by_ids?ids=${ids.map(encodeURIComponent).join(',')}`);
        if (seq !== mpr_seq) return;
        const details = Array.isArray(detailsJson.data) ? detailsJson.data : [];
        mpr_renderSaroProgramSources(details);   // SARO card's Program Source box — same rows, no second fetch

        const groups = await Promise.all(details.map(async d => {
            let issuedToDate = 0;
            try {
                const earmarksJson = await mrq_request(`${MRQ_BASE}/budget_line_item/${encodeURIComponent(d.budget_line_item_id)}/earmarks`);
                const earmarks = Array.isArray(earmarksJson.data) ? earmarksJson.data : [];
                issuedToDate = earmarks
                    .filter(e => e.earmark_status === 'active' && String(e.allocation_id) !== String(r.allocation_id))
                    .reduce((sum, e) => sum + (Number(e.amount) || 0), 0);
            } catch (e) { /* leave at 0 — the rest of the group is still worth showing */ }
            return mpr_budgetDetailsGroupHtml(typeLabel, d, requestedById[d.budget_line_item_id] || 0, issuedToDate, mpr_isDirectCoe(r));
        }));

        if (seq !== mpr_seq) return;
        body.innerHTML = groups.length ? groups.map(g => g.html).join('<hr class="mpr-bd-sep">') : '<div class="mpr-empty">No budget line item connected to this request.</div>';

        // Endorse / Approve are off while any line's own Balance After would go negative — mirrors the SARO
        // shortfall guard (mpr_saroShort) right below it; mpr_decide() warns with a SweetAlert2 if it is tried anyway.
        const short = groups.filter(g => g.balanceAfter < -0.004);
        mpr_budgetShort = short.length
            ? short.map(g => `${g.label}: this request would leave it at ${mrq_money(g.balanceAfter)}.`).join(' ')
            : '';
        mpr_saroApplyGuard();
    } catch (e) {
        if (seq !== mpr_seq) return;
        body.innerHTML = `<div class="mpr-err">Could not load budget details: ${mrq_esc(e.message)}</div>`;
    }
}

/* Which requests get the SPLITTABLE Budget Allocation Lines grid (mpr_coLinesHtml) rather than the plain
   read-out — CO and COE, i.e. every document type the Lines card is shown for at all (CBA skips the card
   outright, see mpr_render()).

   It began as CO only, because a CO project resolves to one budget line item on the placeholder WIP account
   and SOMEBODY has to distribute that amount onto the accounts it really belongs to. COE was left read-only
   on the reasoning that its office already picked real accounts on the form — but a reviewer needs the same
   latitude there: the office picks the COB line, the Finance Unit decides which accounts the money actually
   lands on. Same grid, same save path, same arithmetic.

   What it does NOT do, for either: change which COB line a row draws from. Every row keeps its own
   budget_line_item_id (mpr_coCollectLines()), so createForApproval() still sums rows sharing one line item
   into exactly one earmark against it. Splitting across ACCOUNTS is a reclassification; drawing from another
   COB line would be a different request. */
function mpr_splitsAcrossAccounts(r) {
    const doc = String(r?.document_type || '').toUpperCase();
    return doc === 'CO' || doc === 'COE';
}

function mpr_linesHtml(lines, splittable, editable) {
    lines = Array.isArray(lines) ? lines : [];
    if (splittable) return mpr_coLinesHtml(lines, editable);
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

// ── Budget Allocation Lines (CO only — document_type = 'CO') ──────────────────
// A CO project always resolves to exactly ONE approved budget line item (account 214, "Work-in-Process
// Inventory" by default — see form/budget-allocation-form.php's own doc comment on
// cobApplyAccountCodeVisibility()), so there is no Proposed/Allocated breakdown worth showing — just Type of Fund
// (never chosen separately — it travels with the COB), a real Account picker (mpr_loadCoAccounts() — every
// active, postable account, so the Budget Officer can DISTRIBUTE the line's amount across whichever different
// accounts it needs, not just WIP's own sub-accounts), and an Amount the Budget Officer can split across several
// rows. BudgetLineItemService::createForApproval() sums every line sharing one budget_line_item_id into ONE
// earmark against that item regardless of how many rows or accounts they name — the same mechanism a multi-line
// COE request already relies on, so this is safe, not a new code path. Writing a real account_code/account_title
// here is ALSO safe (an earlier version of this feature wrongly assumed it wasn't): CO/COE detection keys off a
// line's project_code, never off account_code being null (cobDeriveDocumentType()/cobMatches()'s own doc
// comment) — a CO line naming a real account doesn't make it misread as COE anywhere.
// Editable in Process mode (any FMD reviewer, same latitude as Purpose / Description / SARO above); a plain
// read-out in View mode, no Add Line / remove / total-check.
// Account_id 214, "Work-in-Process Inventory" — the CO line's own account before this picker ever
// redistributes it elsewhere (same one InfraIarService::WIP_ACCOUNT / BudgetRevisionService::PROJECT_ACCOUNT_ID
// name by id or code elsewhere). A row with nothing picked yet should start there, not at whichever account
// the API's list happens to list first — WIP is what the line is ACTUALLY posted against right now.
const MPR_CO_DEFAULT_ACCOUNT_CODE = '1-04-03-020';

const MPR_CO_ACC_MAX = 50;   // result rows rendered at once; typing narrows the rest

/* The code a row starts on: whatever it was saved with, else WIP when the list offers it, else the first
   account there is. Unchanged from when this was a <select> — only the control around it changed. */
function mpr_coDefaultAccountCode(selectedCode) {
    if (selectedCode) return selectedCode;
    if (mpr_coAccounts.some(a => a.account_code === MPR_CO_DEFAULT_ACCOUNT_CODE)) return MPR_CO_DEFAULT_ACCOUNT_CODE;
    return mpr_coAccounts[0]?.account_code || '';
}

/* "1-04-03-020 — Work-in-Process Inventory" — what the search box shows for a picked code. $fallbackTitle
   is the title saved on the line itself, used when the account list is not loaded (its fetch failed) and
   so cannot supply one. */
function mpr_coAccountLabel(code, fallbackTitle) {
    if (!code) return '';
    const title = (mpr_coAccounts.find(a => a.account_code === code) || {}).account_title || fallbackTitle || '';
    return title ? `${code} — ${title}` : code;
}

// Comma-formatted display for the editable Amount input (mpr-co-amount) — no currency symbol, since the box
// is for typing, not just reading (mrq_money() is for that). mpr_coParseAmt() is its inverse, used wherever
// the raw number is needed back (mpr_coCollectLines(), mpr_coRenderTotal()).
function mpr_coFormatAmt(n) {
    if (n === '' || n == null) return '';
    return Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function mpr_coParseAmt(str) {
    return Number(String(str || '').replace(/,/g, '')) || 0;
}

function mpr_coLineRowHtml(l, i, editable) {
    l = l || {};
    const accountLabel = l.account_code ? `${l.account_code}${l.account_title ? ' — ' + l.account_title : ''}` : mpr_dash;
    // data-bli-id: THIS row's own original budget_line_item_id, when it has one (a brand-new row added via
    // "+ Add Line" has none yet). mpr_coCollectLines() reads it back so a Project with more than one approved
    // COB line (e.g. two Sub-Components, each its own budget_line_item_id — see mpr_budgetDetailsGroupHtml's
    // "two or more lines" case right above) keeps each row tied to ITS OWN line/earmark instead of every row
    // silently collapsing onto the first one's id when this is saved (see the save logic's own comment).
    const bliId = l.budget_line_item_id != null ? ` data-bli-id="${mrq_esc(l.budget_line_item_id)}"` : '';
    // The picked code lives in the hidden .mpr-co-account (what mpr_coCollectLines() reads, exactly as it read
    // the old <select>'s value); the visible box is only for searching. data-title carries the title saved on
    // the line so a save cannot blank it when the account list failed to load and has none to look up.
    const accCode = mpr_coDefaultAccountCode(l.account_code || '');
    return editable
        ? `<tr data-co-idx="${i}"${bliId}>
            <td>${mrq_esc(l.type_of_fund || '') || mpr_dash}</td>
            <td><div class="mpr-co-acc">
                <input type="text" class="mpr-saro-input mpr-co-account-search" data-idx="${i}"
                       value="${mrq_esc(mpr_coAccountLabel(accCode, l.account_title))}"
                       placeholder="Search account code or title…" autocomplete="off"
                       role="combobox" aria-expanded="false" aria-autocomplete="list">
                <input type="hidden" class="mpr-co-account" data-idx="${i}" value="${mrq_esc(accCode)}"
                       data-title="${mrq_esc(l.account_title || '')}">
                <div class="mpr-co-acc-dd" data-idx="${i}"></div>
            </div></td>
            <td class="mpr-amt"><input type="text" class="mpr-saro-input mpr-co-amount" data-idx="${i}" inputmode="decimal" value="${l.requested_amount != null ? mrq_esc(mpr_coFormatAmt(l.requested_amount)) : ''}" placeholder="0.00"></td>
            <td>${i > 0 ? `<button type="button" class="mpr-co-remove" data-idx="${i}" aria-label="Remove line">&times;</button>` : ''}</td>
        </tr>`
        : `<tr>
            <td>${mrq_esc(l.type_of_fund || '') || mpr_dash}</td>
            <td>${mrq_esc(accountLabel)}</td>
            <td class="mpr-amt">${mrq_money(l.requested_amount)}</td>
        </tr>`;
}

function mpr_coLinesHtml(lines, editable) {
    const rows = lines.length ? lines : [{}];
    const body = rows.map((l, i) => mpr_coLineRowHtml(l, i, editable)).join('');
    const addBtn = editable ? `<button type="button" id="mpr-co-add-line" class="btn btn-secondary btn-sm" style="margin-top:10px;">+ Add Line</button>` : '';
    const totalHint = editable ? `<p class="mpr-hint" id="mpr-co-total-hint"></p>` : '';
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Type of Fund</th><th>Account</th><th class="mpr-amt">Amount</th>${editable ? '<th></th>' : ''}</tr></thead>
        <tbody id="mpr-co-lines-body">${body}</tbody>
        <tfoot><tr><td colspan="2">Total</td><td class="mpr-amt" id="mpr-co-total">${mrq_money(lines.reduce((s, l) => s + (Number(l.requested_amount) || 0), 0))}</td>${editable ? '<td></td>' : ''}</tr></tfoot>
    </table></div>${addBtn}${totalHint}`;
}

// Every row's own account + amount, plus its own budget_line_item_id when it has one (mpr_coLineRowHtml's
// data-bli-id) — used both to recompute the total live and to build the PATCH payload (mpr_decide()).
// type_of_fund / allocated_amount still are NOT re-typed per row (that part of the old assumption holds: a
// row never changes WHICH line it draws from, only its account/amount) — but which ORIGINAL line each row
// maps back to must be read per row now, not assumed to be the first one for all of them. A row with no
// data-bli-id (added via "+ Add Line") has none of its own yet — the save logic falls back to the first
// original line for those, same as before.
function mpr_coCollectLines() {
    return Array.prototype.map.call(document.querySelectorAll('#mpr-co-lines-body tr'), tr => {
        const codeEl = tr.querySelector('.mpr-co-account');
        const amt = tr.querySelector('.mpr-co-amount');
        const code = codeEl ? codeEl.value : '';
        // The list's own title first; the one saved on the line (data-title) when the list could not be
        // loaded, so a failed lookup never writes an empty title over a good one.
        const title = (mpr_coAccounts.find(a => a.account_code === code) || {}).account_title
            || (codeEl ? codeEl.dataset.title : '') || '';
        return {
            budget_line_item_id: tr.dataset.bliId || null,
            account_code: code,
            account_title: code ? title : '',
            requested_amount: amt ? mpr_coParseAmt(amt.value) : 0,
        };
    });
}

// Recomputes the Total cell and the "✓ equals RFA amount" / mismatch hint against mpr_row.requested_total — the
// RFA's own requested amount (same field the SARO balance panel already reads). Returns whether it matches, so
// mpr_decide() can block Endorse / Approve on a mismatch the same way it already blocks on a SARO shortfall.
function mpr_coRenderTotal() {
    const totalEl = mpr_$('mpr-co-total'), hintEl = mpr_$('mpr-co-total-hint');
    if (!totalEl) return true; // not a CO request, or View mode — nothing to check
    const total = mpr_coCollectLines().reduce((s, l) => s + l.requested_amount, 0);
    totalEl.textContent = mrq_money(total);
    const target = Number(mpr_row && mpr_row.requested_total) || 0;
    const matches = Math.abs(total - target) < 0.005;
    if (hintEl) {
        hintEl.textContent = matches ? `✓ equals RFA amount (${mrq_money(target)})` : `Total must equal the RFA amount (${mrq_money(target)}) — currently ${mrq_money(total)}.`;
        hintEl.style.color = matches ? '' : 'var(--afims-danger, #DC3545)';
    }
    return matches;
}

/* ── Account picker ────────────────────────────────────────────
   A searchable box over the hidden account_code, matching on the code OR the title — the chart of
   accounts is far too long for a plain <select> to be found in by eye, which is what this replaced.
   Same filter and "first N, type to narrow" convention as the CBA form's own COB picker
   (form/budget-allocation-form.php, cobMatches()/cobRenderDropdown()). ─────────────────────────── */

function mpr_coAccMatches(q) {
    if (!q) return mpr_coAccounts;
    return mpr_coAccounts.filter(a =>
        String(a.account_code || '').toLowerCase().includes(q) ||
        String(a.account_title || '').toLowerCase().includes(q));
}

// Closes every open account list — on an outside click, on a scroll (the list is position:fixed and
// cannot follow one), on Escape, and before another row's list opens.
function mpr_coAccClose() {
    document.querySelectorAll('.mpr-co-acc-dd.open').forEach(dd => {
        dd.classList.remove('open');
        dd.parentElement?.querySelector('.mpr-co-account-search')?.setAttribute('aria-expanded', 'false');
    });
}

function mpr_coAccOpen(tr, q) {
    const search = tr.querySelector('.mpr-co-account-search');
    const dd = tr.querySelector('.mpr-co-acc-dd');
    if (!search || !dd) return;
    mpr_coAccClose();

    const rows = mpr_coAccMatches(q);
    if (!mpr_coAccounts.length) {
        dd.innerHTML = '<div class="mpr-co-acc-note">The list of accounts could not be loaded.</div>';
    } else if (!rows.length) {
        dd.innerHTML = '<div class="mpr-co-acc-note">No matching account.</div>';
    } else {
        const shown = rows.slice(0, MPR_CO_ACC_MAX);
        dd.innerHTML = shown.map(a => `
            <div class="mpr-co-acc-item" data-code="${mrq_esc(a.account_code || '')}">
                <div class="mpr-co-acc-code">${mrq_esc(a.account_code || '')}</div>
                ${a.account_title ? `<div class="mpr-co-acc-title">${mrq_esc(a.account_title)}</div>` : ''}
            </div>`).join('')
            + (rows.length > shown.length
                ? `<div class="mpr-co-acc-note">Showing the first ${shown.length} of ${rows.length} — type to narrow the list</div>`
                : '');
    }

    mpr_coAccPosition(dd, search);
    dd.classList.add('open');
    search.setAttribute('aria-expanded', 'true');
}

/* Anchors the list to its search box. Fixed coordinates off the box itself, so .mpr-tbl-wrap's own
   scrolling can never clip the list — which also means the list does NOT travel with the box on its
   own, and this has to be re-run whenever the box moves (mpr_coAccReposition(), on scroll).
   It flips above the box when there isn't room below. */
function mpr_coAccPosition(dd, search) {
    const r = search.getBoundingClientRect();
    const below = window.innerHeight - r.bottom;
    dd.style.left = r.left + 'px';
    dd.style.width = r.width + 'px';
    dd.style.maxHeight = Math.max(140, Math.min(260, (below > 180 ? below : r.top) - 12)) + 'px';
    if (below > 180 || below >= r.top) {
        dd.style.top = (r.bottom + 4) + 'px';
        dd.style.bottom = 'auto';
    } else {
        dd.style.top = 'auto';
        dd.style.bottom = (window.innerHeight - r.top + 4) + 'px';
    }
}

/* Scrolling used to CLOSE the open list, which made the list's own scrollbar unusable: dragging it
   fired a scroll event that closed the very list being read. Now the list follows its box instead —
   and is only closed when that box has scrolled out of the viewport, where a fixed list would
   otherwise be left floating over unrelated content with nothing to point at. */
function mpr_coAccReposition() {
    const dd = document.querySelector('.mpr-co-acc-dd.open');
    if (!dd) return;
    const search = dd.parentElement?.querySelector('.mpr-co-account-search');
    if (!search) return;
    const r = search.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) {
        mpr_coAccClose();
        return;
    }
    mpr_coAccPosition(dd, search);
}

// Commits a pick: the hidden code (what gets saved), the visible label, and the list closed.
function mpr_coAccPick(tr, code) {
    const search = tr.querySelector('.mpr-co-account-search');
    const hidden = tr.querySelector('.mpr-co-account');
    if (!search || !hidden) return;
    const a = mpr_coAccounts.find(x => x.account_code === code);
    hidden.value = code;
    hidden.dataset.title = (a && a.account_title) || '';
    search.value = mpr_coAccountLabel(code, hidden.dataset.title);
    search.classList.remove('is-unset');
    mpr_coAccClose();
}

function mpr_coAccWire(tr) {
    const search = tr.querySelector('.mpr-co-account-search');
    const hidden = tr.querySelector('.mpr-co-account');
    const dd = tr.querySelector('.mpr-co-acc-dd');
    if (!search || !hidden || !dd) return;

    // Typing withdraws the pick (same rule as the CBA form's COB box): the row has no account until one
    // is chosen from the list, and the red border says so rather than leaving a half-typed code to be saved.
    search.addEventListener('input', () => {
        hidden.value = '';
        hidden.dataset.title = '';
        search.classList.add('is-unset');
        mpr_coAccOpen(tr, search.value.trim().toLowerCase());
    });
    search.addEventListener('focus', () => mpr_coAccOpen(tr, hidden.value ? '' : search.value.trim().toLowerCase()));
    search.addEventListener('keydown', ev => { if (ev.key === 'Escape') { mpr_coAccClose(); search.blur(); } });

    // mousedown, not click: it fires before the box's blur, so the pick isn't lost to the list closing.
    dd.addEventListener('mousedown', ev => {
        const item = ev.target.closest('.mpr-co-acc-item');
        if (!item) return;
        ev.preventDefault();
        mpr_coAccPick(tr, item.dataset.code);
    });

    // Leaving the box with nothing picked puts back whatever was last chosen, so a half-typed search is
    // never left sitting in a row that still holds a real account.
    search.addEventListener('blur', () => {
        setTimeout(() => {
            if (hidden.value) {
                search.value = mpr_coAccountLabel(hidden.value, hidden.dataset.title);
                search.classList.remove('is-unset');
            }
        }, 0);
    });
}

/* Whether every editable line has an account chosen. Rows that don't are marked and the first is focused,
   so "pick one for the highlighted row" points somewhere. True in View mode (no rows to check). */
function mpr_coAccountsPicked() {
    const empty = Array.prototype.filter.call(
        document.querySelectorAll('#mpr-co-lines-body tr'),
        tr => tr.querySelector('.mpr-co-account') && !tr.querySelector('.mpr-co-account').value);
    empty.forEach(tr => tr.querySelector('.mpr-co-account-search')?.classList.add('is-unset'));
    if (empty.length) empty[0].querySelector('.mpr-co-account-search')?.focus();
    return empty.length === 0;
}

function mpr_coWireLine(i) {
    const tr = document.querySelector(`#mpr-co-lines-body tr[data-co-idx="${i}"]`);
    if (!tr) return;
    const amt = tr.querySelector('.mpr-co-amount');
    if (amt) {
        amt.addEventListener('input', mpr_coRenderTotal);
        amt.addEventListener('blur', () => { amt.value = mpr_coFormatAmt(mpr_coParseAmt(amt.value)); });
    }
    mpr_coAccWire(tr);
    const rm = tr.querySelector('.mpr-co-remove');
    if (rm) rm.addEventListener('click', () => { mpr_coAccClose(); tr.remove(); mpr_coRenderTotal(); });
}

/* Wired once for the whole modal, not per row — the account lists are position:fixed, so they have to be
   closed by anything that moves or focuses elsewhere. Registered on first use and then left alone: the
   rows themselves come and go (Add Line / remove / reopening the modal), these do not. */
let mpr_coAccGlobalsWired = false;
function mpr_coAccWireGlobals() {
    if (mpr_coAccGlobalsWired) return;
    mpr_coAccGlobalsWired = true;
    document.addEventListener('mousedown', ev => { if (!ev.target.closest('.mpr-co-acc')) mpr_coAccClose(); });
    // Capture: the modal body scrolls, not the page, so this never reaches document in the bubble phase.
    // A scroll from INSIDE the list is the user reading it — left alone, or the list's own scrollbar
    // would move the list out from under the pointer. Everything else re-anchors it to its box.
    document.addEventListener('scroll', ev => {
        if (ev.target instanceof Element && ev.target.closest('.mpr-co-acc-dd')) return;
        mpr_coAccReposition();
    }, true);
    window.addEventListener('resize', mpr_coAccClose);
}

function mpr_coSetupLines() {
    const body = mpr_$('mpr-co-lines-body');
    if (!body) return; // not a splittable request (mpr_splitsAcrossAccounts), or View mode
    mpr_coAccWireGlobals();
    Array.prototype.forEach.call(body.querySelectorAll('tr[data-co-idx]'), tr => mpr_coWireLine(Number(tr.dataset.coIdx)));
    mpr_$('mpr-co-add-line')?.addEventListener('click', () => {
        const i = body.querySelectorAll('tr').length;
        const firstType = (mpr_row && Array.isArray(mpr_row.line_transaction) && mpr_row.line_transaction[0] && mpr_row.line_transaction[0].type_of_fund) || '';
        body.insertAdjacentHTML('beforeend', mpr_coLineRowHtml({ type_of_fund: firstType }, i, true));
        mpr_coWireLine(i);
        mpr_coRenderTotal();
    });
    mpr_coRenderTotal();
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
// Items live in fims.requirements_checklist_items now (app/services/RequirementsChecklistService.php,
// app/routes/requirements_checklist.php) — admin-editable from the form's own "Manage Requirements" button
// (budget-allocation-form.php) — not these hand-kept arrays. mpr_loadRequirementsChecklists() fills the three
// below from one GET /requirements_checklist/all, awaited (alongside the SAROs/CAFs/etc.) before mpr_render()
// in mpr_open(), so they are always populated by the time anything here reads them.
let MPR_CBA_REQUIREMENTS = [];
let MPR_RFA_REQUIREMENTS = [];
let MPR_LAA_REQUIREMENTS = [];
let MPR_REQCHK_LOADED = false;

async function mpr_loadRequirementsChecklists() {
    if (MPR_REQCHK_LOADED) return;
    try {
        const json = await mrq_request(`${MRQ_BASE}/requirements_checklist/all`);
        const rows = Array.isArray(json.data) ? json.data : [];
        const byType = { CBA: [], RFA: [], LAA: [] };
        rows.filter(r => r.status === 'ACTIVE').forEach(r => {
            if (byType[r.doc_type]) byType[r.doc_type].push({ id: r.item_key, text: r.label });
        });
        MPR_CBA_REQUIREMENTS = byType.CBA;
        MPR_RFA_REQUIREMENTS = byType.RFA;
        MPR_LAA_REQUIREMENTS = byType.LAA;
        MPR_REQCHK_LOADED = true;
    } catch (e) {
        console.error('[mpr_loadRequirementsChecklists]', e); // the cards below just render empty, same as "no data yet"
    }
}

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
   same ids, text and order as the form's own copy (budget-allocation-form.php, RFA_REQUIREMENTS): one flat
   numbered list, the project-type group headings removed. Read-only here — shown on the RFA's own Details card
   (mpr_render()) and again, from the same data, on the CAF tab (mpr_cafContextHtml()) since a CAF has no
   checklist of its own. */
// Items come from mpr_loadRequirementsChecklists() (see MPR_RFA_REQUIREMENTS's declaration above) — same
// ids, text and order as before, kept in step with the form's own copy since both load from the same API.

/* The ids each flat row absorbed when the project-type group headings were removed — see the form's own
   copy (budget-allocation-form.php, RFA_MERGED_LEGACY_IDS) for the full reasoning. A record ticked before
   the flattening may carry its marks only under one of these; they are the same requirement, so they show. */
const MPR_RFA_MERGED_LEGACY_IDS = { '2a': ['3a', '4a'], '2b': ['3b'], '2c': ['3c'], '2d': ['3d'] };
const MPR_LAA_MERGED_LEGACY_IDS = { '2a': ['3a'] };

/* A column's mark for one requirement: its own id, or any id it absorbed ($legacyIds). */
function mpr_reqMark(checklist, id, col, legacyIds) {
    if ((checklist[id] || {})[col]) return '✓';
    return (legacyIds[id] || []).some(old => (checklist[old] || {})[col]) ? '✓' : '';
}

/* One flat numbered row per requirement — the same table the CBA one above renders. Numbered by POSITION:
   the ids are the original form's ("2a", "4b", …), kept only so saved checklists still read, never shown. */
function mpr_flatRequirementsChecklistHtml(requirements, legacyIds, checklist, fiscalYear, editable) {
    checklist = (checklist && typeof checklist === 'object') ? checklist : {};
    const year = fiscalYear || '____';
    const mark = (id, col) => mpr_reqMark(checklist, id, col, legacyIds);
    const fmdCell = id => editable
        ? `<input type="checkbox" class="mpr-fmd-chk" data-fmd-id="${id}"${mark(id, 'fmd_check') ? ' checked' : ''}>`
        : mark(id, 'fmd_check');
    const body = requirements.map((item, i) => `<tr>
        <td>${i + 1}. ${mrq_esc(item.text.replace('%YEAR%', year))}</td>
        <td style="text-align:center;">${mark(item.id, 'original')}</td>
        <td style="text-align:center;">${mark(item.id, 'photocopy')}</td>
        <td style="text-align:center;">${fmdCell(item.id)}</td>
    </tr>`).join('');
    return `<div class="mpr-tbl-wrap"><table class="mpr-tbl">
        <thead><tr><th>Requirements</th><th style="text-align:center;">Original</th><th style="text-align:center;">Photocopy</th><th style="text-align:center;">FMD Check</th></tr></thead>
        <tbody>${body}</tbody>
    </table></div>`;
}

function mpr_rfaRequirementsChecklistHtml(checklist, fiscalYear, editable) {
    return mpr_flatRequirementsChecklistHtml(MPR_RFA_REQUIREMENTS, MPR_RFA_MERGED_LEGACY_IDS, checklist, fiscalYear, editable);
}

/* ── Requirements Checklist (LAA only) ────────────────────────
   "Issuance of Letter of Advice of Allotment (LAA)" — same ids, text and order as the form's own copy
   (budget-allocation-form.php, LAA_REQUIREMENTS): one flat numbered list, the project-type group headings
   removed. Read-only here, same table as mpr_rfaRequirementsChecklistHtml(). */
// Items come from mpr_loadRequirementsChecklists() too (same as MPR_RFA_REQUIREMENTS above).

function mpr_laaRequirementsChecklistHtml(checklist, fiscalYear, editable) {
    return mpr_flatRequirementsChecklistHtml(MPR_LAA_REQUIREMENTS, MPR_LAA_MERGED_LEGACY_IDS, checklist, fiscalYear, editable);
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
        (r.is_petty_cash ? '' : mpr_card('Requirements Checklist', mpr_rfaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year)));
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
    // allocation_type isn't known until the row itself loads (mpr_open() sets the plain "Process Memo Request" /
    // "Memo Request Details" title first, before the fetch) — now that it's here, name it like
    // budget-allocation-form.php's own "New CBA/RFA/LAA Memo Request" title does.
    const typeLabel = r.allocation_type ? `${String(r.allocation_type).toUpperCase()} ` : '';
    mpr_$('mpr-title-text').textContent = mpr_viewOnly ? `${typeLabel}Memo Request Details` : `Process ${typeLabel}Memo Request`;
    mpr_$('mpr-ref').textContent  = mrq_refOf(r);
    mpr_$('mpr-status').innerHTML = mrq_statusBadge(r.status_name, r.status_color);

    // The allocation number is generated at the BUDGET OFFICER's step — by mpr_reserveNumber() above, as this very
    // modal opens — and the request keeps it through every later step. So the note below is only ever seen by someone
    // who cannot be given one here: a request still with its requesting office (View mode, not in review yet), or one
    // sitting at a later step that somehow has no number (the final approval still covers it).
    const number = r.allocation_number
        ? `<span class="mpr-num">${mrq_esc(r.allocation_number)}</span>`
        : (rv.in_review ? '<span class="mpr-muted">Not assigned yet — it is generated, from the allocation type and document type, when the Budget Officer processes the request.</span>' : '');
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

    // SARO — RFA only. READ-ONLY in both modes now — not picked here (fims.fund_tracking.project_code is tagged
    // on the SARO's own form). mpr_saros (mpr_loadSaros(), Process mode only) is the FRESH lookup for this RFA's
    // own project — preferred over r.saro (the record's own saved fund_tracking_id) since the project's tag is
    // the live source of truth; r.saro is the fallback for View mode (mpr_loadSaros() never runs there) and for
    // an RFA whose project no longer resolves to a SARO. null for an RFA with none tagged yet.
    const isRfa = String(r.allocation_type || '').toUpperCase() === 'RFA';
    mpr_saroPicked = isRfa ? (mpr_saros[0] || r.saro || null) : null;
    const saroCard = !isRfa ? '' : mpr_card('SARO or TRUST FUND Details', mpr_viewOnly
        ? mpr_saroReadHtml(mpr_saroPicked)
        : mpr_saroPickerHtml(mpr_saroPicked));

    // Requirements Checklist — CBA only. Original / Photocopy are read-only in both View and Process mode (only ever
    // set on the form); FMD Check is editable here too, but only for the Budget Officer specifically (canFmdCheck,
    // not canDecide — the Division Chief / Division Manager / Department Manager can decide their OWN step too, but
    // must not get to tick this). Collected and saved by mpr_decide().
    const isCba = String(r.allocation_type || '').toUpperCase() === 'CBA';
    const requirementsCard = (!isCba || r.is_petty_cash) ? '' : mpr_card('Requirements Checklist', mpr_requirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

    // Requirements Checklist — RFA only ("Processing of RFA and Issuance of CAF", one shared checklist: the CAF this
    // RFA leads to has no checklist of its own — see mpr_cafContextHtml(), which shows this same data on the CAF tab).
    // Same FMD Check latitude as the CBA checklist above (canFmdCheck).
    const rfaRequirementsCard = (!isRfa || r.is_petty_cash) ? '' : mpr_card('Requirements Checklist', mpr_rfaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

    // Requirements Checklist — LAA only ("Issuance of Letter of Advice of Allotment (LAA)"). Same FMD Check latitude
    // as the CBA checklist above (canFmdCheck).
    const isLaa = String(r.allocation_type || '').toUpperCase() === 'LAA';
    const laaRequirementsCard = (!isLaa || r.is_petty_cash) ? '' : mpr_card('Requirements Checklist', mpr_laaRequirementsChecklistHtml(r.requirements_checklist, r.fiscal_year, canFmdCheck));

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
        // an RFA/LAA. Editable latitude is the Budget Officer's step only (canFmdCheck, same gate as the FMD Check
        // checklist above) — any other reviewer, and View mode, get the read-only rendering.
        (isRfa || isLaa)
            ? mpr_card('Description / Nature of Request',
                (!canFmdCheck
                    ? (r.description ? `<div class="mpr-desc">${mrq_esc(r.description)}</div>` : '<div class="mpr-empty">No description.</div>')
                    : `<textarea id="mpr-desc-input" class="mpr-desc-input" rows="3" placeholder="No description.">${mrq_esc(r.description || '')}</textarea>` +
                      `<div class="mpr-hint" style="margin:8px 0 0;">Prefilled from the Originating Unit — you can edit this text.</div>`))
            : mpr_card('Purpose and Description',
                `<div class="mpr-pd-grid">` +
                    `<div><div class="mpr-pd-label">Purpose</div>` +
                    (!canFmdCheck
                        ? (r.purpose ? `<div class="mpr-v">${mrq_esc(r.purpose)}</div>` : '<div class="mpr-empty">No purpose.</div>')
                        : `<select id="mpr-purpose-input" class="mpr-desc-input" style="min-height:auto;">` +
                            `<option value="">Select purpose</option>` +
                            ['Bidding Purpose', 'Others'].map(p =>
                                `<option value="${mrq_esc(p)}"${r.purpose === p ? ' selected' : ''}>${mrq_esc(p)}</option>`).join('') +
                          `</select>`) +
                    `</div>` +
                    `<div><div class="mpr-pd-label">Description</div>` +
                    (!canFmdCheck
                        ? (r.description ? `<div class="mpr-desc">${mrq_esc(r.description)}</div>` : '<div class="mpr-empty">No description.</div>')
                        : `<textarea id="mpr-desc-input" class="mpr-desc-input" rows="3" placeholder="No description.">${mrq_esc(r.description || '')}</textarea>`) +
                    `</div>` +
                `</div>`),
        // Dropped entirely for a direct COE draw, which cannot have any of the three — see mpr_isDirectCoe().
        (mpr_isDirectCoe(r) ? '' : mpr_card('Program, Sub-Program and Project',
            mpr_row_('Program', mpr_named(r.program_name, r.program_code)) +
            mpr_row_('Sub-Program', mpr_named(r.sub_program_name, r.sub_program_code)) +
            mpr_row_('Project', mpr_named(r.project_name, r.project_code)))),
        // Shown for a CBA only — hidden (not dropped) for an RFA/LAA: the card still renders into a
        // display:none wrapper, so #mpr-bd-body still exists for mpr_loadBudgetDetails() to fill in and still
        // computes mpr_budgetShort off it (Endorse/Approve is still blocked, and mpr_decide() still warns with a
        // SweetAlert, if a COB line this request draws on would go negative) — only the visible card is gone.
        (isCba ? '' : '<div style="display:none">')
            + mpr_card('Budget Details (from the approved Budget / COB Proposal)', mpr_budgetDetailsCard(r))
            + (isCba ? '' : '</div>'),
        // CBA only, warning only — no card, no picker, nothing about the SARO itself ever shown: whichever SARO
        // is silently tagged to this CBA's own project (mpr_loadCbaSaro(), Process mode only) is checked — NONE
        // tagged at all is itself a refusal, same as one that doesn't fit — and this banner appears whenever it
        // is not clean (mpr_cbaSaroRenderWarning(), called at the bottom of mpr_render()), hidden otherwise.
        // Endorse / Approve is blocked the same way (mpr_saroApplyGuard()), and mpr_decide() refuses the decision
        // with a SweetAlert if tried anyway. See BudgetAllocationService::saroShortfall(), the server-side
        // refusal this mirrors.
        (!isCba || mpr_viewOnly) ? '' : '<p class="mpr-saro-alert" id="mpr-cba-saro-alert" role="alert" hidden></p>',
        // no Vendor row: the vendor is not part of the request's details, for the requesting office (View) or for FMD (Process)
        // Purchase Documents — commented out (not shown for now); uncomment to bring it back.
        // mpr_card('Purchase Documents',
        //     mpr_docRow('Purchase Request (PR)', r.pr_number, r.pr_amount) +
        //     mpr_docRow('Purchase Order (PO)', r.po_number, r.po_amount)),
        saroCard,
        // CBA has no "Budget Allocation Lines" of its own to show/split — one request, one (or several) COB
        // line(s), each already fully covered by its own group in Budget Details above (account, amounts,
        // balance). This table/editor is really an RFA/LAA concept (splitting ONE COB draw across several real
        // chart-of-accounts rows, mpr_coLinesHtml()) that used to also render for a CO-document CBA by mistake,
        // since the only check here was document_type, not allocation_type.
        isCba ? '' : mpr_card('Budget Allocation Lines', mpr_linesHtml(r.line_transaction, mpr_splitsAcrossAccounts(r), !mpr_viewOnly)),
        // Computed by FIMS (RFA only) — the Part II figures RfaPrintService::model() already works out from the
        // COB lines this RFA draws on, FMD only (PrintPayloadService::forAllocation() gates it server-side —
        // mpr_renderComputedFims()'s own doc comment). Starts as a loading placeholder: the data rides on the
        // SAME print-payload fetch the preview pane already makes (mpr_loadPreview()), not a second API call —
        // it just isn't back yet by the time this HTML is built, so it fills in a moment later.
        isRfa ? mpr_card('Computation', '<div id="mpr-computed-fims-body"><div class="mpr-empty">Loading…</div></div>') : '',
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
    mpr_coSetupLines(); // CO / COE, Process mode only — a no-op (no #mpr-co-lines-body) otherwise
    mpr_setButtons(canDecide);
    if (!mpr_viewOnly && isRfa) mpr_saroRenderBalance();   // the SARO already tagged to this RFA's project: its balance, and Endorse / Approve off when the RFA does not fit it
    if (!mpr_viewOnly && isCba) mpr_cbaSaroRenderWarning(); // the SARO silently tagged to this CBA's project: warning only, and Endorse / Approve off when none is tagged or the CBA does not fit it

    mpr_renderPrint();
}

/* ── Print ─────────────────────────────────────────────────── */
// Three separate, always-visible footer buttons rather than one Print button with a dropdown: #mpr-print-rfa (the
// plain "Print CBA/RFA/LAA" — a CBA/LAA, or an RFA printed by the office that raised it / the Region above it,
// MRQ_HAS_OFFICE) and, for an FMD user / admin on an RFA, #mpr-print-part2 ("Print Part II (FMD)" — opens the
// shared preview already switched to Part II only; the Full RFA is still one click away there, via its own switch —
// see print-preview-readone.php's prp_setMode()) alongside #mpr-print-caf (shown once the RFA has at least one
// CAF — prints the latest, same "several -> print the latest" rule memo-req-page.php's own mrq_printCafOfRfa()
// uses from the list page's Actions menu). Exactly one of #mpr-print-rfa / #mpr-print-part2 is ever shown for a
// given row — never both.
function mpr_printAllowed() {
    if (!mpr_row) return false;
    const type = String(mpr_row.allocation_type || '').toUpperCase();
    if (!['CBA', 'RFA', 'LAA'].includes(type)) return false;
    // The CBA and LAA forms and an RFA's CAFs are for FMD users and administrators to print (the API refuses everyone else too).
    // An RFA is also printed by the office that raised it and by the Region above it — any user with an office (MRQ_HAS_OFFICE;
    // the API checks the record's office again). For anyone else there is nothing to print, so no Print button at all.
    // This also gates the live Print Preview pane (mpr_loadPreview()), not just the footer button — stays "any FMD
    // user" so the preview keeps working for e.g. a Division Chief processing a CBA. "Print CBA"'s own button is
    // narrowed further (Budget Officer/admin only) in mpr_renderPrint() alone — see its own comment.
    const fmdOrAdmin = MRQ_IS_FMD || MRQ_IS_ADMIN;
    return fmdOrAdmin || (type === 'RFA' && MRQ_HAS_OFFICE);
}

function mpr_hidePrint() {
    ['mpr-print-rfa', 'mpr-print-part2', 'mpr-print-caf'].forEach(id => { const b = mpr_$(id); if (b) b.hidden = true; });
}

/* ── Live Print Preview (right pane) ──────────────────────────────────────────
 * The same two calls the footer's Print buttons make (mrq_printAllocation(): GET .../print/payload/allocation/{id}
 * for the payload, then POST .../print/{doc} {format:'html'} for the rendered html) — fetched directly here instead
 * of through print-preview-readone.php's own prp_* system, which owns ONE shared overlay/iframe meant for a single
 * print at a time, not one running alongside this modal's own. Eligibility is exactly mpr_printAllowed()'s (false
 * there = no print button at all = nothing this could show either — the API would 403 the fetch below, so it is
 * never even attempted for them). Guarded by the SAME mpr_seq a newer mpr_open() bumps, so a slow fetch for a row
 * the user has since clicked past can never land on top of the next row's own preview. */
function mpr_hidePreview() {
    mpr_$('mpr-modal')?.classList.remove('u-modal-full');
    mpr_$('mpr-modal')?.classList.add('u-modal-lg');
    const pane = mpr_$('mpr-preview-pane');
    if (pane) pane.hidden = true;
    const frame = mpr_$('mpr-preview-frame');
    if (frame) { frame.hidden = true; frame.removeAttribute('srcdoc'); }
    const msg = mpr_$('mpr-preview-msg');
    if (msg) { msg.hidden = false; msg.textContent = 'Loading preview…'; }
    mpr_previewZoom = MPR_PREVIEW_ZOOM_DEFAULT; // each row's preview (or lack of one) starts fresh, not wherever the last row's zoom was left
    mpr_applyPreviewZoom();
}

// The fetched html is the real printed page at its real (A4/legal) size — far wider and taller than this side
// pane, so without this it only ever showed a corner of it. zoom (not transform: scale — that doesn't affect
// an element's layout box, so the iframe would still reserve/scroll its full unscaled size underneath) shrinks
// the page's own layout to fit, leaving the iframe free to show the whole thing with little or no scrolling.
// Injected into the html itself (not onto the <iframe> element) — zoom on the iframe tag only resizes its box
// in the PARENT document, it does not reach inside to the separate document the iframe renders.
// Starts at MPR_PREVIEW_ZOOM_DEFAULT; mpr_previewZoomIn()/Out() below adjust mpr_previewZoom afterwards by
// restyling the already-loaded iframe document directly, not by re-running this (no need to re-fetch for it).
const MPR_PREVIEW_ZOOM_DEFAULT = .55;
const MPR_PREVIEW_ZOOM_MIN = .3;
const MPR_PREVIEW_ZOOM_MAX = 1.2;
const MPR_PREVIEW_ZOOM_STEP = .1;
let mpr_previewZoom = MPR_PREVIEW_ZOOM_DEFAULT;

function mpr_shrinkPreviewHtml(html) {
    const style = `<style>html{zoom:${mpr_previewZoom}}</style>`;
    return html.includes('</head>') ? html.replace('</head>', style + '</head>') : style + html;
}

// Reflects mpr_previewZoom onto the currently loaded iframe document (sandbox="allow-same-origin" keeps a
// srcdoc document same-origin to this page for exactly this kind of direct access, even with no allow-scripts)
// and the header's own readout/button states. Safe to call before anything has loaded — swallows the "no
// document yet" case same as mpr_renderPreviewHtml's own try/catch does.
function mpr_applyPreviewZoom() {
    const pct = mpr_$('mpr-preview-zoom-pct');
    if (pct) pct.textContent = `${Math.round(mpr_previewZoom * 100)}%`;
    const out = mpr_$('mpr-preview-zoom-out');
    if (out) out.disabled = mpr_previewZoom <= MPR_PREVIEW_ZOOM_MIN + 1e-9;
    const zin = mpr_$('mpr-preview-zoom-in');
    if (zin) zin.disabled = mpr_previewZoom >= MPR_PREVIEW_ZOOM_MAX - 1e-9;

    try {
        const doc = mpr_$('mpr-preview-frame')?.contentDocument;
        if (doc?.documentElement) doc.documentElement.style.zoom = mpr_previewZoom;
    } catch (e) { /* nothing loaded yet — the zoom baked into the next mpr_shrinkPreviewHtml() call covers it */ }
}

function mpr_previewZoomIn() {
    mpr_previewZoom = Math.min(MPR_PREVIEW_ZOOM_MAX, Math.round((mpr_previewZoom + MPR_PREVIEW_ZOOM_STEP) * 100) / 100);
    mpr_applyPreviewZoom();
}
function mpr_previewZoomOut() {
    mpr_previewZoom = Math.max(MPR_PREVIEW_ZOOM_MIN, Math.round((mpr_previewZoom - MPR_PREVIEW_ZOOM_STEP) * 100) / 100);
    mpr_applyPreviewZoom();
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
    if (!mpr_printAllowed()) {
        mpr_hidePreview();
        mpr_renderComputedFims(null); // no print entries at all (can't print this RFA) — the fetch below never runs, so this card would otherwise stay "Loading…" forever
        return;
    }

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
        mpr_renderComputedFims(payload); // same fetch the preview pane already made — no second API call
        await mpr_renderPreviewHtml(doc, payload, () => seq !== mpr_seq);
    } catch (e) {
        if (seq !== mpr_seq) return;
        msg.hidden = false;
        msg.textContent = 'Preview not available.';
        mpr_renderComputedFims(null);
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
    const rfaBtn = mpr_$('mpr-print-rfa'), part2Btn = mpr_$('mpr-print-part2'), cafBtn = mpr_$('mpr-print-caf');
    if (!mpr_printAllowed()) { mpr_hidePrint(); return; }
    const type = String(mpr_row.allocation_type || '').toUpperCase();
    // Printing itself — every button below, not the live preview pane above (mpr_printAllowed() keeps that
    // open to any FMD user, unchanged) — is Budget Officer/admin only among FMD, at the user's own request:
    // Division Chief, Division Manager and Department Manager get no print button at all, for any of CBA, RFA
    // or LAA. An RFA's own office / Region (MRQ_HAS_OFFICE, not MRQ_IS_FMD) is untouched by this — see below.
    const isBudgetOfficerOrAdmin = MRQ_IS_BUDGET_OFFICER || MRQ_IS_ADMIN;
    const rfaFmd = type === 'RFA' && isBudgetOfficerOrAdmin;
    part2Btn.hidden = !rfaFmd;
    // Shown from the Budget Officer step onward, not just once Approved — before the RFA has a real fims.caf row
    // (mpr_cafs is empty) this prints a PREVIEW built straight from the RFA instead (mrq_printCafPreview()); the
    // button says so, and the preview's own printed page repeats it (PrintPayloadService::cafPreviewPayload()).
    cafBtn.hidden = !rfaFmd;
    if (rfaFmd) {
        cafBtn.textContent = mpr_cafs.length ? '🖨️ Print CAF' : '🖨️ Print CAF (Preview)';
        cafBtn.title = mpr_cafs.length ? 'Print the CAF of this RFA' : 'Preview the CAF this RFA would get — it has not been created yet';
    }
    // Any other FMD user (not Budget Officer/admin): no print button at all — not even the plain one, which
    // stays reserved for the office that raised the RFA / the Region above it.
    const otherFmdBlocked = MRQ_IS_FMD && !isBudgetOfficerOrAdmin;
    rfaBtn.hidden = rfaFmd || otherFmdBlocked;
    if (!rfaBtn.hidden) {
        rfaBtn.textContent = `🖨️ Print ${type}`;
        rfaBtn.title = `Print this ${type}`;
    }
}

/* ── Wiring ────────────────────────────────────────────────── */
mpr_$('mpr-tabs').addEventListener('click', e => {
    const tab = e.target.closest('.mpr-tab');
    if (tab) mpr_showTab(tab.dataset.tab);
});
mpr_$('mpr-preview-zoom-out').addEventListener('click', mpr_previewZoomOut);
mpr_$('mpr-preview-zoom-in').addEventListener('click', mpr_previewZoomIn);
mpr_$('mpr-print-rfa').addEventListener('click', () => { if (mpr_row) mrq_printAllocation(mpr_row.allocation_id); });
mpr_$('mpr-print-part2').addEventListener('click', () => { if (mpr_row) mrq_printAllocationPart2(mpr_row.allocation_id); });
// A real CAF already exists -> several ones print the latest (same rule memo-req-page.php's own
// mrq_printCafOfRfa() uses from the list page; the CAF tab above shows every one of them for anyone who needs an
// older one) — none yet -> a live preview straight from the RFA (mrq_printCafPreview()), not a saved record.
mpr_$('mpr-print-caf').addEventListener('click', () => {
    if (!mpr_row) return;
    if (!mpr_cafs.length) { mrq_printCafPreview(mpr_row.allocation_id); return; }
    if (mpr_cafs.length > 1) mrq_toast(`This RFA has ${mpr_cafs.length} CAFs — printing the latest. See the CAF tab for the others.`, 'info');
    mrq_printCaf(mpr_cafs[mpr_cafs.length - 1].id);
});
mpr_$('mpr-close').addEventListener('click', mpr_close);
mpr_$('mpr-approve').addEventListener('click', () => mpr_decide('approve'));
mpr_$('mpr-return').addEventListener('click', () => mpr_decide('return'));
// a click on the dark backdrop (not on the box) closes it
mpr_$('mpr-overlay').addEventListener('mousedown', e => { if (e.target === mpr_$('mpr-overlay')) mpr_close(); });
document.addEventListener('keydown', e => {
    if (!mpr_$('mpr-overlay').classList.contains('open')) return;
    // The print preview (opened from the Print buttons) is on top of this modal: its Escape closes IT, and its Tab order is its
    // own — not ours to close this modal with, or to pull the focus back into.
    if (document.getElementById('prp-overlay')?.classList.contains('open')) return;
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
