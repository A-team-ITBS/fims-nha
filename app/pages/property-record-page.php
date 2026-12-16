<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_prp_api = Config('API.FIMS_URL');
$_prp_me = ['name' => '', 'position' => ''];
try {
    $__uid = (int) CurrentUserID();
    if ($__uid > 0) {
        $__u = ExecuteRow("SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name, p.position_title FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id WHERE u.user_id = {$__uid}", 'DB');
        $_prp_me = ['name' => (string) ($__u['name'] ?? ''), 'position' => (string) ($__u['position_title'] ?? '')];
    }
} catch (Throwable $e) { /* the box is then filled by hand */ }
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>

    .prp-jst { display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap;background:#DCF1E3;color:#166534; }
    .prp-jst.pend { background:#FEF3C7;color:#92400E; }
    /* category cards (one per GL code) */
    .prp-sec-title { margin:6px 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading, #000E3E);display:flex;align-items:center;gap:8px; }
    .prp-sec-title::before { content:'';width:4px;height:15px;border-radius:2px;background:var(--afims-primary, #0035A9); }
    .prp-cats { display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:20px; }
    @media (max-width:1400px) { .prp-cats { grid-template-columns:repeat(4,minmax(0,1fr)); } }
    @media (max-width:1100px) { .prp-cats { grid-template-columns:repeat(3,minmax(0,1fr)); } }
    @media (max-width:760px)  { .prp-cats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    .prp-cat .val { overflow-wrap:anywhere; }
    .prp-cat { cursor:pointer;padding:14px 16px;border:1px solid var(--afims-border, #E4ECF2);border-left:4px solid var(--afims-primary, #0035A9);border-radius:10px;
        background:var(--afims-surface, #FFFFFF);box-shadow:0 1px 2px rgba(15,32,69,.05);transition:box-shadow .15s, border-color .15s, background .15s; }
    .prp-cat:hover { box-shadow:0 4px 12px rgba(15,32,69,.10); }
    .prp-cat.active { background:var(--afims-primary-soft, #E6EBF6);border-color:var(--afims-primary, #0035A9); }
    .prp-cat .gl { font-family:'IBM Plex Mono',monospace;font-size:11px;font-weight:600;color:var(--afims-primary-text, #0035A9); }
    .prp-cat .nm { margin:0 0 6px;font-size:12px;font-weight:600;line-height:1.35;color:var(--afims-text, #1A1B21); }
    .prp-cat .val { font-size:18px;font-weight:700;color:var(--afims-heading, #000E3E);font-variant-numeric:tabular-nums; }
    .prp-cat .sub { margin-top:2px;font-size:11px;color:var(--afims-text-muted, #62657E); }
    .nha-root .nha-sc.prp-clickable { cursor:pointer; }
    .nha-root .nha-sc.prp-clickable.active { outline:2px solid var(--afims-primary, #0035A9);outline-offset:-2px; }

    table.prp-reg.nha-tbl { min-width:2700px; }
    table.prp-reg.prp-don.nha-tbl { width:1920px;min-width:100%;table-layout:fixed; }   /* the donated assets register: the same width for every column on every page (in px, so a narrow screen scrolls sideways, like the property register); a long text wraps inside its column */
    /* the header: the general table rule keeps it on ONE line (nowrap) — here it wraps at its spaces inside its column, so it never runs into the next one */
    table.prp-don.nha-tbl thead th { white-space:normal;overflow-wrap:break-word;word-break:normal;padding:11px 8px;line-height:1.35; }
    /* the amounts stay whole (₱62,955.00 never breaks in two lines) */
    table.prp-don td.prp-money, table.prp-don td.prp-money strong { white-space:nowrap;overflow-wrap:normal;word-break:normal; }
    table.prp-don th, table.prp-don td { white-space:normal;overflow-wrap:anywhere;word-break:break-word; }
    table.prp-don a.prp-doc { color:var(--afims-primary, #0035A9);font-weight:600;text-decoration:none; }
    table.prp-don a.prp-doc:hover { text-decoration:underline; }
    table.prp-don td.prp-desc { text-align:left; }
    table.prp-don code.nha-code { white-space:normal;overflow-wrap:anywhere;word-break:break-word; }
    table.prp-reg.nha-tbl thead th { text-align:center;vertical-align:middle;line-height:1.35; }
    table.prp-reg.nha-tbl thead th .fx { display:block;font-size:10px;font-weight:400;opacity:.8;text-transform:none; }
    table.prp-reg.nha-tbl tfoot td { padding:11px 12px;font-weight:700;font-size:13px;white-space:nowrap;background:var(--afims-surface-subtle, #F4F7FA);border-top:2px solid var(--afims-border, #E4ECF2); }
    table.prp-reg.nha-tbl tr.prp-grp td { padding:12px 10px;font-weight:700;font-size:13px;color:var(--afims-heading, #000E3E);background:var(--afims-surface-2, #F1F5F9);border-top:1px solid var(--afims-border, #E4ECF2); }
    /* ── Actions dropdown (same menu as the Memo Requests list) ── */
    .prp-menu { position:relative;display:inline-block; }
    .prp-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
        border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
    .prp-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
    .prp-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
    .prp-menu-drop { display:none;position:fixed;min-width:170px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;
        box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
    .prp-menu-drop.open { display:block; }
    .prp-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
        border:none;background:none;width:100%;text-align:left;transition:background .1s;font-family:'IBM Plex Sans',sans-serif; }
    .prp-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
    .prp-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }

    /* ── Details modal (same design as the Memo Request details) ── */
    .prp-md-ov { display:none;position:fixed;inset:0;z-index:9060;padding:16px;box-sizing:border-box;align-items:center;justify-content:center;background:rgba(15,32,69,.55);font-family:'IBM Plex Sans',sans-serif; }
    .prp-md-ov.open { display:flex; }
    .prp-md { display:flex;flex-direction:column;max-height:100%;overflow:hidden;border-radius:14px;background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text, #1A1B21);box-shadow:0 24px 64px rgba(0,0,0,.35); }
    .prp-md-hdr { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;background:var(--afims-heading-fill, #000E3E);color:#fff; }
    .prp-md-title { margin:0;font-size:15px;font-weight:600;color:inherit; }
    .prp-md-ref { margin-left:8px;font-family:'IBM Plex Mono',monospace;font-weight:600;letter-spacing:.02em;color:#C7D4F5; }
    .prp-md-status { margin-left:12px;vertical-align:1px; }
    .prp-md-close { width:30px;height:30px;font-size:20px;line-height:1;color:#fff;cursor:pointer;border-radius:8px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25); }
    .prp-md-close:hover { background:rgba(255,255,255,.22); }
    .prp-md-body { padding:18px 20px 6px;overflow-y:auto; }
    .prp-md-card { margin-bottom:14px;padding:14px 18px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:12px; }
    .prp-md-card-title { margin:0 0 10px;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--afims-text-secondary, #475569); }
    .prp-md-row { display:grid;grid-template-columns:190px minmax(0,1fr);gap:12px;align-items:baseline;padding:4px 0;font-size:13px; }
    .prp-md-k { font-weight:600;color:var(--afims-text-secondary, #475569); }
    .prp-md-v { overflow-wrap:anywhere; }
    .prp-md-muted { color:#8A94A6; }
    .prp-md-code { display:inline-block;padding:2px 7px;font:600 11px/1.4 'IBM Plex Mono',monospace;color:#1D4ED8;background:var(--afims-surface, #FFFFFF);border:1px solid #E6EBF6;border-radius:4px; }
    .prp-md-num { font:700 13px/1.4 'IBM Plex Mono',monospace;letter-spacing:.02em; }
    .prp-md-sub { margin-top:2px;font-size:11.5px;color:#8A94A6; }
    .prp-md-tblwrap { overflow-x:auto;border:1px solid var(--afims-border, #E4ECF2);border-radius:10px; }
    .prp-md-tbl { width:100%;border-collapse:collapse;font-size:12.5px; }
    .prp-md-tbl th { padding:9px 12px;text-align:left;font-size:11px;letter-spacing:.04em;text-transform:uppercase;white-space:nowrap;color:var(--afims-text-secondary, #475569);background:var(--afims-surface-subtle, #F4F7FA); }
    .prp-md-tbl th .fx { display:block;font-size:10px;font-weight:400;text-transform:none;letter-spacing:0; }
    .prp-md-tbl td { padding:9px 12px;vertical-align:top;border-top:1px solid var(--afims-border, #E4ECF2); }
    .prp-md-tbl .amt { text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums; }
    .prp-md-tbl tfoot td { font-weight:700;background:var(--afims-surface-subtle, #F4F7FA); }
    .prp-md-foot { display:flex;justify-content:flex-end;gap:10px;padding:12px 20px;background:var(--afims-surface, #FFFFFF);border-top:1px solid var(--afims-border, #E4ECF2); }
    .prp-md-btn { padding:8px 18px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;border-radius:8px;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2); }
    .prp-md-btn:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    @media (max-width:640px) { .prp-md-row { grid-template-columns:1fr;gap:2px; } }

    .prp-empty { padding:56px 20px;text-align:center;color:var(--afims-text-muted, #62657E); }
    .prp-empty strong { display:block;margin-bottom:6px;font-size:15px;color:var(--afims-heading, #000E3E); }
    .prp-note { margin:0 0 14px;padding:9px 14px;border-radius:8px;font-size:12px;color:#92400E;background:#FEF3C7;border:1px solid #FDE68A; }
    .prp-err { margin:0 0 14px;padding:9px 14px;border-radius:8px;font-size:13px;color:var(--afims-danger, #DC3545);background:var(--afims-danger-soft, #FAE1E3);border:1px solid color-mix(in srgb, var(--afims-danger, #DC3545) 25%, transparent); }
    .prp-sub { margin-top:2px;font-size:11px;color:var(--afims-text-muted, #62657E); }
    .prp-money { text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums; }

    /* the PO strip of a search result: PO, date, ONE responsibility center */
    .prp-po { display:flex;flex-wrap:wrap;gap:14px 32px;align-items:flex-start;margin:0 0 16px;padding:14px 18px;border:1px solid var(--afims-border, #E4ECF2);
        border-left:4px solid var(--afims-primary, #0035A9);border-radius:10px;background:var(--afims-surface, #FFFFFF); }
    .prp-po .k { font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
    .prp-po .v { font-size:14px;font-weight:700;color:var(--afims-text, #1A1B21); }

    .prp-po .rc-none { color:#92400E; }

    /* save bar under the search results */
    .prp-savebar { display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--afims-border, #E4ECF2); }
    .prp-savebar .sel { font-size:13px;color:var(--afims-text-muted, #62657E); }
    .prp-savebar .sel b { color:var(--afims-heading, #000E3E); }
    .prp-savebtn { height:38px;padding:0 22px;border-radius:8px;border:1px solid var(--afims-heading-fill, #000E3E);background:var(--afims-heading-fill, #000E3E);color:#fff;
        font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer; }
    .prp-savebtn:disabled { opacity:.5;cursor:not-allowed; }
    .prp-chk { width:16px;height:16px;cursor:pointer; }
    .prp-chk:disabled { cursor:not-allowed; }
    tr.prp-saved-row { background:color-mix(in srgb, var(--afims-success, #11A752) 6%, transparent); }

    .prp-pl { float:left; }                                  /* the peso sign sits at the left of an amount cell */
    /* pro-forma account rows (account | debit | credit | remove) */
    .prp-dpg { display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:18px;align-items:start; }
    .prp-dpg-l, .prp-dpg-r { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:16px;min-width:0; }
.prp-zoom { display:inline-flex;align-items:center;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden;background:var(--afims-surface, #fff); }
    .prp-zoom button { border:0;background:none;padding:5px 11px;font-size:13px;font-weight:600;cursor:pointer;color:var(--afims-text, #1A1B21); }
    .prp-zoom button:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    .prp-zoom #prp-zoom-val { min-width:56px;border-left:1px solid var(--afims-border, #E4ECF2);border-right:1px solid var(--afims-border, #E4ECF2);font-size:12px; }
    .prp-dp-sch { width:100%;height:calc(100vh - 275px);min-height:420px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:#fff; }
    @media (max-width:900px) { .prp-dpg { grid-template-columns:1fr; } }
    .prp-jev { border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;background:var(--afims-surface-subtle, #F4F7FA);font-size:13px; }
    .prp-jev-row { display:grid;grid-template-columns:minmax(0,4fr) minmax(0,1.3fr) minmax(0,1.3fr) 34px;align-items:center;gap:10px;padding:8px 12px;border-bottom:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF); }
    .prp-jev-head { background:var(--afims-surface-subtle, #F4F7FA);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text, #1A1B21); }
    .prp-jev-total { background:var(--afims-surface-subtle, #F4F7FA);border-bottom:0;border-radius:0 0 12px 12px; }
    .prp-jev-amt { text-align:right;white-space:nowrap; }
    .prp-jev-row .nha-filter-input { width:100%;height:36px; }
    .prp-jev-row input.prp-jev-num { text-align:right; }
    .prp-jev-del { border:0;background:none;color:#DC3545;font-size:18px;cursor:pointer;line-height:1; }
    .prp-pf-grid { display:grid;grid-template-columns:minmax(0,1fr);gap:14px; }   /* the Book only: the Quarter and the Year (hidden, still the latest completed quarter) are not shown */
    .prp-pf-grid .nha-filter-group[hidden] { display:none !important; }
    @media (max-width:760px) { .prp-pf-grid { grid-template-columns:minmax(0,1fr); } }
    /* Pro-forma JEV modal: buttons (close, + Add row, remove row, Print JEV, Submit) */
    #prp-pf-overlay .nha-modal-close { width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;padding:0;font-size:20px;line-height:1;cursor:pointer;
        border-radius:8px;color:#fff;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.25); }
    #prp-pf-overlay .nha-modal-close:hover { background:rgba(255,255,255,.24); }
    #prp-pf-overlay #prp-pf-add { display:inline-flex;align-items:center;gap:4px;height:34px;padding:0 16px;font-size:12px;font-weight:600;cursor:pointer;
        border-radius:8px;color:#fff;background:var(--afims-primary, #0035A9);border:1px solid var(--afims-primary, #0035A9); }
    #prp-pf-overlay #prp-pf-add:hover { filter:brightness(1.12); }
    #prp-pf-overlay .prp-jev-del { width:30px;height:30px;display:inline-flex;align-items:center;justify-content:center;padding:0;font-size:18px;font-weight:600;line-height:1;cursor:pointer;
        border-radius:6px;color:#DC3545;background:transparent;border:1px solid color-mix(in srgb, #DC3545 35%, transparent); }
    #prp-pf-overlay .prp-jev-del:hover { color:#fff;background:#DC3545;border-color:#DC3545; }
    #prp-pf-overlay .nha-modal-foot .nha-btn { height:36px;padding:0 20px;font-size:13px !important;font-weight:600;border-radius:8px;cursor:pointer; }
    #prp-pf-overlay #prp-pf-print { color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2); }
    #prp-pf-overlay #prp-pf-print:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    #prp-pf-overlay #prp-pf-submit { color:#fff;background:var(--afims-primary, #0035A9);border:1px solid var(--afims-primary, #0035A9); }
    #prp-pf-overlay #prp-pf-submit:hover { filter:brightness(1.12); }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-add,
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-submit { background:#3861BC;border-color:#3861BC; }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-add:hover,
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-submit:hover { background:#2E59B8;border-color:#2E59B8;filter:none; }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-print { color:#E4ECF2;background:#22294A;border-color:#4A5270; }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay #prp-pf-print:hover { background:#2E3656; }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay .prp-jev-del { color:#F87171;border-color:rgba(248,113,113,.4); }
    html.afims-dark[data-bs-theme="dark"] #prp-pf-overlay .prp-jev-del:hover { color:#fff;background:#DC3545;border-color:#DC3545; }
    #prp-pf-overlay button:disabled { opacity:.5;cursor:not-allowed; }
    /* Items from the IAR module: an account row with an arrow that opens its items */
    .prp-v-toggle { width:28px;height:28px;border:1px solid var(--afims-border, #E4ECF2);border-radius:6px;background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);cursor:pointer;font-size:12px;line-height:1; }
    .prp-v-toggle:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    .prp-v-pill { display:inline-block;margin-left:8px;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;color:#1D4ED8;background:color-mix(in srgb, #2563EB 12%, transparent); }
    .prp-v-sub > td { background:var(--afims-surface-subtle, #F4F7FA);padding:12px 16px 16px; }
    .prp-v-inner { background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden; }
    .prp-v-tbl { width:100%;border-collapse:collapse;font-size:13px; }
    /* this table sits INSIDE .nha-tbl, whose header rules (white text) would apply to it too: override them with !important */
    #prp-root .prp-v-inner .prp-v-tbl thead th { padding:9px 14px !important;text-align:left;font-size:11px !important;font-weight:700 !important;text-transform:uppercase;letter-spacing:.04em;
        color:var(--afims-text, #1A1B21) !important;background:var(--afims-surface-subtle, #F4F7FA) !important;border-bottom:1px solid var(--afims-border, #E4ECF2) !important; }
    #prp-root .prp-v-inner .prp-v-tbl thead th[style*="right"] { text-align:right; }
    #prp-root .prp-v-inner .prp-v-tbl td { padding:9px 14px;color:var(--afims-text, #1A1B21);border-bottom:1px solid var(--afims-border, #E4ECF2); }
    .prp-v-tbl tbody tr:last-child td { border-bottom:0; }
    .prp-v-tbl tbody tr:hover td { background:var(--afims-surface-subtle, #F4F7FA); }

    /* details modal */
    .prp-grid { display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px 20px;margin-bottom:18px; }
    .prp-grid .wide { grid-column:1 / -1; }
    .prp-grid .k { font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
    .prp-grid .v { font-size:13px;font-weight:600;color:var(--afims-text, #1A1B21);word-break:break-word; }
    .prp-mh { margin:0 0 12px;padding-bottom:8px;border-bottom:1px solid var(--afims-border, #E4ECF2);font-size:13px;font-weight:700;color:var(--afims-heading, #000E3E);display:flex;align-items:center;gap:8px; }
    .prp-mh::before { content:'';width:4px;height:14px;border-radius:2px;background:var(--afims-primary, #0035A9); }
    @media (max-width:760px) { .prp-grid { grid-template-columns:minmax(0,1fr) minmax(0,1fr); } }

</style>

<div id="prp-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Property Records</h1>
            <p class="app-page-subtitle">Property, plant and equipment by category, with their depreciation and the quarter's pro-forma JEV.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="prp-refresh" type="button" class="nha-btn-hdr" title="Reload the property records">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="prp-rec-lapsing" type="button" class="nha-btn-hdr" title="Preview the Lapsing Schedule of the property records (one page per category, or the selected category), print for signature">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Lapsing Schedule
            </button>
            <button id="prp-rec-fd" type="button" class="nha-btn-hdr" title="List of the Fully Depreciated items, by category — the donated assets and the others together (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Fully Depreciated
            </button>
            <button id="prp-rec-qdep" type="button" class="nha-btn-hdr" title="Preview the Depreciation Schedule of the property records (the donated assets together), print for signature">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Depreciation Schedule
            </button>
            <button id="prp-don-lapsing" type="button" class="nha-btn-hdr" style="display:none;" title="Preview the Lapsing Schedule of the donated assets (one page per category, or the selected category), print for signature">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Lapsing Schedule
            </button>
            <button id="prp-don-fd" type="button" class="nha-btn-hdr" style="display:none;" title="List of the Fully Depreciated items, by category — the donated assets and the others together (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Fully Depreciated
            </button>
            <button id="prp-don-qdep" type="button" class="nha-btn-hdr" style="display:none;" title="Preview the Depreciation Schedule of the donated assets, print for signature">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Depreciation Schedule
            </button>
            <button id="prp-pf" type="button" class="nha-btn-hdr" title="Create the depreciation JEV of a category for a quarter (the donated and the other property records together)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Create JEV
            </button>
            <button id="prp-add" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Search a PO number in the Property Inventory System and add its items to the property records">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add from PIS
            </button>
        </div>
    </div>

    <!-- ── TABS: Property Records / Donated Assets (the donated assets only, same details) ── -->
    <div class="nha-tabs no-print">
        <button type="button" class="nha-tab active" data-tab="records" onclick="prp_switchTab('records')">Property Records</button>
        <button type="button" class="nha-tab" data-tab="donated" onclick="prp_switchTab('donated')">Donated Assets</button>
        <button type="button" class="nha-tab" data-tab="dep" onclick="prp_switchTab('dep')">Depreciation Entries</button>
    </div>

    <div id="prp-error" class="prp-err" style="display:none;"></div>

    <!-- ═════════ THE LIST: the rows of fims.property_records (cards, then the table). Nothing here is read from PIS. ═════════ -->
    <div id="prp-view-saved">

        <!-- Property Record Breakdown by Category: one card per property account (click one to filter the list) -->
        <div id="prp-cats-wrap">
            <div class="prp-sec-title">Property Record Breakdown by Category</div>
            <div class="prp-cats" id="prp-cats"></div>
        </div>

        <div id="prp-saved-result" style="display:none;">

            <div class="nha-filters no-print">
                <div class="nha-filter-row">
                    <div class="nha-filter-group">
                        <label class="nha-filter-label">Status</label>
                        <select id="prp-f-status" class="nha-filter-select">
                            <option value="">All Status</option>
                            <option value="SERVICEABLE">Serviceable</option>
                            <option value="2">Unserviceable</option>
                        </select>
                    </div>
                    <div class="nha-filter-group">
                        <label class="nha-filter-label">Responsibility Center</label>
                        <select id="prp-f-rc" class="nha-filter-select"><option value="">All Centers</option></select>
                    </div>
                    <div class="nha-filter-group nha-filter-group-search">
                        <label class="nha-filter-label">Search</label>
                        <div class="nha-filter-search-wrap">
                            <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            </svg>
                            <input type="text" id="prp-f-q" class="nha-filter-input" placeholder="Property no., IAR / PO no., description, model, serial, location, custodian…">
                            <button class="nha-filter-clear-btn" id="prp-f-clear" hidden type="button">×</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="nha-table-wrap">
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl prp-reg">
                        <thead>
                            <tr>
                                <th rowspan="2" style="min-width:160px;">Responsibility Area</th>
                                <th rowspan="2" style="min-width:320px;">Complete description of item</th>
                                <th rowspan="2" style="min-width:150px;">Location/<br>Department within<br>Responsibility<br>Area</th>
                                <th rowspan="2" style="min-width:150px;">JEV<br>Reference/Date **</th>
                                <th colspan="2" style="text-align:left;padding-left:16px;">Basis of the</th>
                                <th rowspan="2" style="min-width:150px;">PROPERTY<br>NUMBER</th>
                                <th rowspan="2" style="min-width:110px;">UNIT COST</th>
                                <th rowspan="2" style="min-width:130px;">Acquisition Cost<span class="fx">a</span></th>
                                <th rowspan="2" style="min-width:130px;">Additional Cost ****<span class="fx">b</span></th>
                                <th rowspan="2" style="min-width:130px;">Total book balance<span class="fx">c = a + b</span></th>
                                <th rowspan="2" style="min-width:120px;">Estimated Useful<br>life (in Years)</th>
                                <th rowspan="2" style="min-width:130px;">Salvage/<br>Residual value</th>
                                <th rowspan="2" style="min-width:130px;">Accumulated Dep.<br>January 1, <span id="prp-yr"></span></th>
                                <th rowspan="2" style="min-width:120px;">Depreciation for<br>the year<span class="fx">e</span></th>
                                <th rowspan="2" style="min-width:110px;">MONTHLY DEPR'N.</th>
                                <th rowspan="2" style="min-width:130px;">Accumulated<br>Depreciation<span class="fx">f = d + e</span></th>
                                <th rowspan="2" style="min-width:120px;">Book Value<span class="fx">c - f</span></th>
                                <th rowspan="2" style="min-width:130px;">Remarks *****</th>
                                <th rowspan="2" style="min-width:150px;">Status</th>
                                <th rowspan="2" style="width:90px;">Actions</th>
                            </tr>
                            <tr>
                                <th style="min-width:120px;">Particular<br>document ***</th>
                                <th style="min-width:130px;">Date<br>Acquired/Donated</th>
                            </tr>
                        </thead>
                        <tbody id="prp-tbody"></tbody>
                        <tfoot id="prp-tfoot"></tfoot>
                    </table>
                </div>
                <div class="nha-pag-wrap">
                    <span class="nha-pag-info">Showing <strong><span id="prp-from">0</span>–<span id="prp-to">0</span></strong> of <strong><span id="prp-total">0</span></strong></span>
                    <div id="prp-pagination" class="nha-pag-btns"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ═════════ ITEMS FROM THE IAR MODULE: the items entered for the property accounts (click one for its details) ═════════ -->
    <div id="prp-iar-section">
        <!-- Donated Assets tab: Property Record Breakdown by Category (one card per property account, of the donated assets) -->
        <div id="prp-don-cats-wrap" style="display:none;">
            <div class="prp-sec-title">Property Record Breakdown by Category</div>
            <div class="prp-cats" id="prp-don-cats"></div>
        </div>
        <div class="nha-summary" id="prp-iar-kpis" style="grid-template-columns:repeat(3,minmax(0,1fr));"></div>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Responsibility Center</label>
                    <input type="text" id="prp-i-rc" class="nha-filter-input" placeholder="All Centers — type to search" style="width:100%;">
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Account Code</label>
                    <input type="text" id="prp-i-gl" class="nha-filter-input" placeholder="All Accounts — type to search" style="width:100%;">
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="prp-i-q" class="nha-filter-input" placeholder="Responsibility center, account code / name, item, serial or property no…">
                        <button class="nha-filter-clear-btn" id="prp-i-clear" hidden type="button">×</button>
                    </div>
                </div>
            </div>
        </div>
        <div id="prp-acc-wrap">
        <div style="display:flex;justify-content:flex-end;margin-bottom:8px;">
            <button type="button" id="prp-i-expand" class="nha-btn nha-btn-secondary" style="font-size:12px;">Expand All</button>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th style="width:56px;"></th>
                            <th style="text-align:center;">ITEM</th>
                            <th style="text-align:center;">ACCT. CODE</th>
                            <th style="text-align:center;">Amount</th>
                            <th style="text-align:center;">Acct. Code</th>
                            <th style="text-align:center;">Accu. Depr'n</th>
                            <th style="text-align:center;">Net Book Value</th>
                        </tr>
                    </thead>
                    <tbody id="prp-iar-tbody"><tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
        </div>
        </div><!-- /#prp-acc-wrap -->
        <!-- Donated Assets tab: the donated assets as a register -->
        <div id="prp-don-reg-wrap" style="display:none;">
            <div class="nha-table-wrap"><div class="nha-tbl-scroll">
                <table class="nha-tbl prp-reg prp-don"><colgroup><col style="width:150px"><col style="width:300px"><col style="width:110px"><col style="width:170px"><col style="width:160px"><col style="width:140px"><col style="width:140px"><col style="width:140px"><col style="width:140px"><col style="width:130px"><col style="width:110px"><col style="width:120px"><col style="width:110px"></colgroup>
                    <thead><tr>
                        <th>Responsibility Area</th>
                        <th>Complete description of item</th>
                        <th>Department</th>
                        <th>JEV<br>Reference/Date **</th>
                        <th>Property Number</th>
                        <th>Particular<br>document **</th>
                        <th>Date<br>Acquired/<wbr>Donated</th>
                        <th>Total book<br>balance</th>
                        <th>Accumulated<br>Depreciation</th>
                        <th>Book Value</th>
                        <th>Remarks ****</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr></thead>
                    <tbody id="prp-don-reg-tbody"></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="prp-don-from">0</span>–<span id="prp-don-to">0</span></strong> of <strong><span id="prp-don-total">0</span></strong></span>
                <div id="prp-don-pagination" class="nha-pag-btns"></div>
            </div></div>
        </div>
    </div>

    <!-- ═════════ DEPRECIATION ENTRIES tab: the submitted depreciation JEVs (one per category and quarter) ═════════ -->
    <div id="prp-dep-pane" style="display:none;">
        <div class="nha-table-wrap"><div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead><tr><th style="text-align:center;">Period</th><th style="text-align:center;">JEV No.</th><th style="text-align:center;">Date</th><th>Particulars</th><th style="text-align:center;">Status</th><th style="text-align:center;">Actions</th></tr></thead>
                <tbody id="prp-dep-tbody"></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="prp-dep-count">0</strong> depreciation entr<span id="prp-dep-count-s">ies</span></span></div></div>
    </div>

    <!-- ═════════ CREATE JEV, step 1: choose the category, the year and the quarter (like Fixed Assets) — the pro-forma shows after the quarter is chosen ═════════ -->
    <style>
        .prp-qtr-picker { display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px; }
        .prp-qtr-opt { display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 4px;border-radius:8px;cursor:pointer;font-size:15px;font-weight:700;font-family:inherit;border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #fff);color:var(--afims-text, #1A1B21); }
        .prp-qtr-opt small { font-size:10px;font-weight:500;color:var(--afims-text-muted, #62657E); }
        .prp-qtr-opt:hover { border-color:var(--afims-primary, #0035A9);background:var(--afims-primary-soft, #E6EBF6); }
    </style>
    <div id="prp-dq-overlay" class="nha-overlay">
        <div class="nha-modal" style="max-width:400px;">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title">Create JEV — Depreciation</h3><button type="button" class="nha-modal-close" id="prp-dq-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="nha-filter-group" style="margin-bottom:14px;"><label class="nha-filter-label">Year</label><input type="number" id="prp-dp-year" class="nha-filter-input" min="2000" max="2100" step="1" style="width:100%;"></div>
                <div class="nha-filter-label" style="margin-bottom:8px;">Choose the quarter</div>
                <div id="prp-dq-picker" class="prp-qtr-picker">
                    <button type="button" class="prp-qtr-opt" data-qtr="1">Q1<small>Jan – Mar</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="2">Q2<small>Apr – Jun</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="3">Q3<small>Jul – Sep</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="4">Q4<small>Oct – Dec</small></button>
                </div>
            </div>
        </div>
    </div>

    <!-- ═════════ EDIT an item of the register: its Location (within the responsibility center), Property Number and Item Description ═════════ -->
    <div id="prp-ed-overlay" class="nha-overlay">
        <div class="nha-modal" style="max-width:560px;">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title">Edit Item</h3><button type="button" class="nha-modal-close" id="prp-ed-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div id="prp-ed-err" class="prp-err" style="display:none;margin-bottom:12px;"></div>
                <div id="prp-ed-ctx" style="font-size:12px;color:var(--afims-text-muted, #62657E);margin-bottom:12px;"></div>
                <div class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Item Description</label><textarea id="prp-ed-desc" class="nha-filter-input" rows="3" style="width:100%;height:auto;padding:8px 10px;"></textarea></div>
                <div id="prp-ed-dep-g" class="nha-filter-group" style="margin-bottom:12px;display:none;"><label class="nha-filter-label">Department</label><input type="text" id="prp-ed-dep" class="nha-filter-input" style="width:100%;" maxlength="50" placeholder="e.g. ACC"></div>
                <div id="prp-ed-loc-g" class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Location within the Responsibility Center</label><input type="text" id="prp-ed-loc" class="nha-filter-input" style="width:100%;" maxlength="255" placeholder="e.g. 2nd Floor, Accounting Division"></div>
                <div class="nha-filter-group"><label class="nha-filter-label">Property Number</label><div id="prp-ed-pns"></div></div>
                <div id="prp-ed-st-g" class="nha-filter-group" style="margin-top:12px;display:none;">
                    <label class="nha-filter-label">Status</label>
                    <select id="prp-ed-st" class="nha-filter-input" style="width:100%;"></select>
                    <div style="font-size:11px;color:var(--afims-text-muted, #62657E);margin-top:4px;">Only an Unserviceable item can be added to Asset Disposal. It stays here, as Unserviceable, until its disposal JEV is posted (an item already added cannot be changed).</div>
                </div>
            </div>
            <div class="nha-modal-foot" style="display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;">
                <button type="button" class="nha-btn nha-btn-secondary" id="prp-ed-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="prp-ed-save">Save</button>
            </div>
        </div>
    </div>

    <!-- ═════════ SIGNATORIES: asked before a report opens ═════════ -->
    <div id="prp-sig-overlay" class="nha-overlay">
        <div class="nha-modal" style="max-width:460px;">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title">Signatories</h3><button type="button" class="nha-modal-close" id="prp-sig-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="nha-filter-label" style="margin-bottom:4px;">Prepared by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="prp-sig-n0" class="nha-filter-input" placeholder="Name"><input type="text" id="prp-sig-p0" class="nha-filter-input" placeholder="Position/Title"></div>
                <div class="nha-filter-label" style="margin-bottom:4px;">Reviewed by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="prp-sig-n1" class="nha-filter-input" placeholder="Name"><input type="text" id="prp-sig-p1" class="nha-filter-input" placeholder="Position/Title"></div>
                <div class="nha-filter-label" style="margin-bottom:4px;">Certified correct</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"><input type="text" id="prp-sig-n2" class="nha-filter-input" placeholder="Name"><input type="text" id="prp-sig-p2" class="nha-filter-input" placeholder="Position/Title"></div>
            </div>
            <div class="nha-modal-ftr" style="display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;">
                <button type="button" class="nha-btn nha-btn-secondary" id="prp-sig-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="prp-sig-ok">Open report</button>
            </div>
        </div>
    </div>

    <!-- ═════════ QUARTERLY DEPRECIATION report: choose the year and the quarter ═════════ -->
    <div id="prp-qd-overlay" class="nha-overlay">
        <div class="nha-modal" style="max-width:400px;">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title">Depreciation Schedule</h3><button type="button" class="nha-modal-close" id="prp-qd-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="nha-filter-group" style="margin-bottom:14px;"><label class="nha-filter-label">Year</label><input type="number" id="prp-qd-year" class="nha-filter-input" min="2000" max="2100" step="1" style="width:100%;"></div>
                <div class="nha-filter-label" style="margin-bottom:8px;">Choose the quarter</div>
                <div id="prp-qd-picker" class="prp-qtr-picker">
                    <button type="button" class="prp-qtr-opt" data-qtr="1">Q1<small>Jan – Mar</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="2">Q2<small>Apr – Jun</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="3">Q3<small>Jul – Sep</small></button>
                    <button type="button" class="prp-qtr-opt" data-qtr="4">Q4<small>Oct – Dec</small></button>
                </div>
            </div>
        </div>
    </div>

    <!-- ═════════ CREATE JEV, step 2: the pro-forma of ONE category in ONE quarter (Book, Particulars, Debit expense / Credit accumulated depreciation) ═════════ -->
    <div id="prp-dp-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-2xl" style="width:100vw !important;max-width:100vw !important;height:100vh !important;max-height:100vh !important;border-radius:0 !important;">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title">Create Depreciation JEV</h3><button type="button" class="nha-modal-close" id="prp-dp-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body"><div id="prp-dp-body"></div></div>
            <div class="nha-modal-foot"><button type="button" class="nha-btn nha-btn-secondary" id="prp-dp-close2" style="font-size:12px;">Close</button></div>
        </div>
    </div>

    <!-- ═════════ VIEW: a submitted depreciation JEV ═════════ -->
    <div id="prp-dv-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title" id="prp-dv-title">Depreciation Entry</h3><button type="button" class="nha-modal-close" id="prp-dv-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body" id="prp-dv-body"></div>
        </div>
    </div>
    <!-- ═════════ PRO-FORMA JEV: the depreciation of a quarter, by category (Book, Quarter, Particulars, account rows) ═════════ -->
    <div id="prp-pf-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-2xl">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Pro-forma JEV — Depreciation of PPE</h3>
                <button type="button" class="nha-modal-close" id="prp-pf-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="prp-pf-grid">
                    <div class="nha-filter-group"><label class="nha-filter-label">Book <span style="color:#DC3545;">*</span></label>
                        <select id="prp-pf-book" class="nha-filter-select"><option value="">Select a book…</option></select></div>
                    <div class="nha-filter-group" hidden><label class="nha-filter-label">Quarter</label>
                        <select id="prp-pf-q" class="nha-filter-select">
                            <option value="1">1st Quarter (January - March)</option><option value="2">2nd Quarter (April - June)</option>
                            <option value="3">3rd Quarter (July - September)</option><option value="4">4th Quarter (October - December)</option>
                        </select></div>
                    <div class="nha-filter-group" hidden><label class="nha-filter-label">Year</label>
                        <input type="number" id="prp-pf-y" class="nha-filter-input" min="2000" max="2100" style="width:100%;"></div>
                </div>
                <div class="nha-filter-group" style="margin-top:12px;"><label class="nha-filter-label">Particulars</label>
                    <textarea id="prp-pf-part" class="nha-filter-input" rows="2" style="width:100%;height:auto;padding:8px 10px;"></textarea></div>
                <div style="display:flex;justify-content:flex-end;margin:14px 0 8px;">
                    <button type="button" class="nha-btn nha-btn-secondary" id="prp-pf-add" style="font-size:12px;">+ Add row</button>
                </div>
                <!-- the account rows: editable (account, debit or credit), like the IAR module's pro-forma -->
                <div class="prp-jev">
                    <div class="prp-jev-row prp-jev-head"><div>Account Code - Account Name</div><div style="text-align:center;">Debit (₱)</div><div style="text-align:center;">Credit (₱)</div><div></div></div>
                    <div id="prp-pf-rows"></div>
                    <div class="prp-jev-row prp-jev-total"><div style="text-align:right;">TOTAL</div>
                        <div class="prp-jev-amt"><span class="prp-pl">₱</span><b id="prp-pf-td">0.00</b></div>
                        <div class="prp-jev-amt"><span class="prp-pl">₱</span><b id="prp-pf-tc">0.00</b></div><div></div></div>
                </div>
                <div id="prp-pf-msg" style="margin-top:10px;font-size:13px;color:var(--afims-text-muted, #62657E);min-height:18px;"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-secondary" id="prp-pf-print" style="font-size:12px;">Print JEV</button>
                <button type="button" class="nha-btn nha-btn-primary" id="prp-pf-submit" style="font-size:12px;">Submit</button>
            </div>
        </div>
    </div>

    <!-- ── print preview of the pro-forma JEV (the JEV form from POST /print/jev) ── -->
    <div id="prp-pv-overlay" class="nha-overlay" style="z-index:100001;">
        <div class="nha-modal u-modal-2xl" style="height:92vh;display:flex;flex-direction:column;">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Journal Entry Voucher — Print Preview</h3>
                <button type="button" class="nha-modal-close" id="prp-pv-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" style="flex:1;padding:0;min-height:0;">
                <div id="prp-pv-msg" style="padding:16px;font-size:13px;">Loading preview…</div>
                <iframe id="prp-pv-frame" title="JEV preview" style="display:none;width:100%;height:100%;border:0;" sandbox="allow-same-origin"></iframe>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-secondary" id="prp-pv-done" style="font-size:12px;">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="prp-pv-pdf" style="font-size:12px;" disabled>Download PDF</button>
            </div>
        </div>
    </div>

    <!-- ═════════ ADD FROM PIS (window): PIS is only a source to search; the selected items are INSERTED into fims.property_records ═════════ -->
    <div id="prp-add-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-xl">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Add Property Records from the Property Inventory System</h3>
                <button type="button" class="nha-modal-close" id="prp-add-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div id="prp-add-error" class="prp-err" style="display:none;"></div>
    <!-- search a PO in PIS → select items → save -->
    <div id="prp-view-search">

        <div class="nha-filters no-print">
            <div class="nha-filter-row" style="grid-template-columns:minmax(260px,1fr) auto;align-items:end;gap:12px;">
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">PO Number</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="prp-po" class="nha-filter-input" maxlength="100" placeholder="Enter a PO number that is in the IAR module, e.g. RX-2406044" autocomplete="off">
                    </div>
                </div>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="nha-btn nha-btn-primary" id="prp-search" style="font-size:12px;">Search</button>
                    <button type="button" class="nha-btn nha-btn-secondary" id="prp-reset" style="font-size:12px;">Reset</button>
                </div>
            </div>
        </div>

        <div id="prp-search-empty" class="nha-table-wrap">
            <div class="prp-empty"><strong>Search a PO number</strong>
                Only a PO that already has an IAR in the IAR module can be searched. Its items (status Issued, Returned or Donation) are read from the Property Inventory System; select the ones to save to the property records.</div>
        </div>

        <div id="prp-search-result" style="display:none;">
            <!-- the PO, its date and its ONE responsibility center -->
            <div class="prp-po" id="prp-po-strip"></div>

            <div class="nha-summary">
                <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Items Found</div><div class="nha-sc-val" id="prp-s-found">—</div></div></div><p class="nha-kpi-sub">Status Issued / Returned / Donation</p></div>
                <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Cost</div><div class="nha-sc-val" id="prp-s-cost">—</div></div></div><p class="nha-kpi-sub">Of the items found</p></div>
                <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Already Saved</div><div class="nha-sc-val" id="prp-s-saved">—</div></div></div><p class="nha-kpi-sub">Cannot be saved again</p></div>
                <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">Selected</div><div class="nha-sc-val" id="prp-s-sel">0</div></div></div><p class="nha-kpi-sub" id="prp-s-selcost">₱0.00</p></div>
            </div>

            <div id="prp-hidden-note" class="prp-note" style="display:none;"></div>

            <div class="nha-table-wrap">
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl">
                        <thead>
                            <tr>
                                <th style="width:36px;"><input type="checkbox" class="prp-chk" id="prp-chk-all" title="Select all items that are not saved yet"></th>
                                <th>Property No.</th>
                                <th>Description</th>
                                <th>Category</th>
                                <th>Unit</th>
                                <th>Date Acquired</th>
                                <th style="text-align:right;">Unit Cost</th>
                                <th style="min-width:170px;">Location/Department within<br>Responsibility Area</th>
                                <th>Status</th>
                                <th>Saved</th>
                            </tr>
                        </thead>
                        <tbody id="prp-s-tbody"></tbody>
                    </table>
                </div>
                <div class="prp-savebar">
                    <span class="sel"><b id="prp-sb-count">0</b> item(s) selected</span>
                    <button type="button" class="prp-savebtn" id="prp-save" disabled>Save Selected</button>
                </div>
            </div>
        </div>
    </div>

            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-secondary" id="prp-add-done" style="font-size:12px;">Close</button>
            </div>
        </div>
    </div>

    <!-- ── DETAILS (read-only; same design as the Memo Request details) ── -->
    <div id="prp-overlay" class="prp-md-ov">
        <div class="prp-md u-modal-2xl" role="dialog" aria-modal="true" aria-labelledby="prp-md-title">
            <div class="prp-md-hdr">
                <h3 class="prp-md-title" id="prp-md-title"><span>Property Record Details</span><span class="prp-md-ref" id="prp-md-ref"></span><span class="prp-md-status" id="prp-md-status"></span></h3>
                <button type="button" class="prp-md-close" id="prp-modal-close" aria-label="Close">&times;</button>
            </div>
            <div class="prp-md-body" id="prp-modal-body"></div>
            <div class="prp-md-foot">
                <button type="button" class="prp-md-btn" id="prp-modal-done">Close</button>
            </div>
        </div>
    </div>

</div><!-- /#prp-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   PROPERTY RECORDS   prefix: prp_
   The LIST (this page)  : GET  /property-record/list     reads ONLY fims.property_records (saved per PO as JSONB): cards + table. Never PIS.
   "Add from PIS" window : GET  /property-record/search   searches ONE PO number in the Property Inventory System (status 1-4 items + the PO's ONE
                                                          responsibility center); PIS is only a source of data to insert
                           POST /property-record/save     inserts only the SELECTED items (inv_ids) into fims.property_records
═══════════════════════════════════════════════════════════════ */

const PRP_API = '<?php echo $_prp_api; ?>' + '/property-record';
const PRP_PAGE_SIZE = 15;
const PRP_STATUS_COLOR = { '1': '#16A34A', '2': '#DC2626', '3': '#2563EB', '4': '#7C3AED', '5': '#DC2626', '6': '#7C2D12', '7': '#7C3AED', '8': '#2563EB', SERVICEABLE: '#16A34A' };
const PRP_STATUS_LABEL = { SERVICEABLE: 'Serviceable', '2': 'Unserviceable' };   // an item added from the IAR module or as a donation is Serviceable (donated or not)

// saved records
let prp_pis   = [];                       // the items saved from the PIS
let prp_items = [];                       // every item of the register: the PIS ones + the IAR items
let prp_cats  = [];
let prp_view  = [];                       // after the filters
let prp_page  = 1;
let prp_flt   = { status: '', rc: '', cat: '', q: '' };
// search
let prp_found = null;                     // the last search result { po_number, iar_number, items, rc, … }
let prp_sel   = new Set();                // inv_id of the items ticked

const $prp = id => document.getElementById(id);

function prp_authHeaders(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
function prp_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
const prp_money = v => '₱' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function prp_date(v) {
    if (!v) return '—';
    const d = new Date(String(v).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? prp_esc(v) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
}
const prp_dash = v => (v === null || v === undefined || String(v).trim() === '') ? '—' : prp_esc(v);
function prp_badge(code, label) {
    const c = PRP_STATUS_COLOR[code] || '#6B7280';
    return `<span class="nha-bdg" style="color:${c};background:color-mix(in srgb, ${c} 14%, #fff);white-space:nowrap;">${prp_esc(label || PRP_STATUS_LABEL[code] || code)}</span>`;
}
function prp_specs(it) {
    return [it.model_no && it.model_no !== 'N/A' && it.model_no !== '0' ? 'Model: ' + it.model_no : '',
            it.serial_no && it.serial_no !== 'N/A' && it.serial_no !== '0' ? 'Serial: ' + it.serial_no : ''].filter(Boolean).join(' · ');
}
function prp_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${colors[type] || colors.info};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:380px;pointer-events:auto;`;
    const span = document.createElement('span'); span.style.flex = '1'; span.textContent = msg;
    const x = document.createElement('button'); x.innerHTML = '&times;';
    x.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;';
    x.onclick = () => t.remove();
    t.append(span, x); wrap.appendChild(t);
    setTimeout(() => t.remove(), 5000);
}
function prp_showErr(msg) { const el = $prp('prp-error'); el.textContent = msg; el.style.display = ''; }
function prp_hideErr() { $prp('prp-error').style.display = 'none'; }
function prp_showAddErr(msg) { const el = $prp('prp-add-error'); el.textContent = msg; el.style.display = ''; }   // errors of the Add-from-PIS window
function prp_hideAddErr() { $prp('prp-add-error').style.display = 'none'; }

/* ── the "Add from PIS" window ───────────────────────────── */
function prp_openAdd() {
    prp_hideAddErr();
    $prp('prp-add-overlay').classList.add('open');
    $prp('prp-po').focus();
}
function prp_closeAdd() { $prp('prp-add-overlay').classList.remove('open'); }

/* ── events ───────────────────────────────────────────────── */
function prp_bind() {
    $prp('prp-add').addEventListener('click', prp_openAdd);
    $prp('prp-add-close').addEventListener('click', prp_closeAdd);
    $prp('prp-add-done').addEventListener('click', prp_closeAdd);
    $prp('prp-add-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-add-overlay')) prp_closeAdd(); });
    $prp('prp-refresh').addEventListener('click', () => { prp_loadSaved(); prp_loadIar(); });

    // saved records: filters
    $prp('prp-f-status').addEventListener('change', e => { prp_flt.status = e.target.value; prp_apply(); });
    $prp('prp-f-rc').addEventListener('change', e => { prp_flt.rc = e.target.value; prp_apply(); });
    let timer;
    $prp('prp-f-q').addEventListener('input', e => {
        $prp('prp-f-clear').hidden = !e.target.value;
        clearTimeout(timer);
        timer = setTimeout(() => { prp_flt.q = e.target.value.trim().toLowerCase(); prp_apply(); }, 250);
    });
    $prp('prp-f-clear').addEventListener('click', () => { $prp('prp-f-q').value = ''; $prp('prp-f-clear').hidden = true; prp_flt.q = ''; prp_apply(); });

    // search PIS
    $prp('prp-search').addEventListener('click', () => prp_search($prp('prp-po').value));
    $prp('prp-po').addEventListener('keydown', e => { if (e.key === 'Enter') prp_search($prp('prp-po').value); });
    $prp('prp-reset').addEventListener('click', prp_resetSearch);
    $prp('prp-chk-all').addEventListener('change', e => {
        (prp_found ? prp_found.items : []).forEach(it => { if (!it.saved && it.is_property) { e.target.checked ? prp_sel.add(it.inv_id) : prp_sel.delete(it.inv_id); } });
        prp_renderSearchRows(); prp_updateSel();
    });
    $prp('prp-save').addEventListener('click', prp_save);

    // details
    $prp('prp-modal-close').addEventListener('click', () => $prp('prp-overlay').classList.remove('open'));
    $prp('prp-modal-done').addEventListener('click', () => $prp('prp-overlay').classList.remove('open'));
    $prp('prp-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-overlay')) $prp('prp-overlay').classList.remove('open'); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { $prp('prp-overlay').classList.remove('open'); prp_closeAdd(); } });
}

/* ══════════════ SAVED RECORDS ══════════════ */
async function prp_loadSaved() {
    prp_hideErr();
    window.PagePreloader?.show();
    try {
        const res  = await fetch(PRP_API + '/list', { credentials: 'same-origin', headers: prp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the property records.');
        const d = json.data;
        prp_pis   = d.items || [];
        prp_flt   = { status: '', rc: '', cat: '', q: '' };
        $prp('prp-f-q').value = ''; $prp('prp-f-clear').hidden = true; $prp('prp-f-status').value = '';
        prp_rebuild();
    } catch (e) {
        prp_showErr(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function prp_apply() {
    const q = prp_flt.q;
    prp_view = prp_items.filter(it =>
        (!prp_flt.status || (it.statuses || [it.status]).includes(prp_flt.status)) &&
        (!prp_flt.rc || it.rc_name === prp_flt.rc) &&
        (!prp_flt.cat || it.gl_code === prp_flt.cat) &&
        (!q || [it.iar_number, it.saved_po, it.po_no, it.property_no, it.description_full, it.category, it.sub_category, it.department, it.location, it.rc_name]
                .some(v => String(v || '').toLowerCase().includes(q)))
    );
    prp_view.sort((a, b) => String(a.rc_name || '').localeCompare(String(b.rc_name || ''), undefined, { numeric: true }));
    prp_page = 1;
    $prp('prp-f-status').value = prp_flt.status;
    $prp('prp-f-rc').value = prp_flt.rc;
    prp_renderCats();
    prp_renderTable();
}

const PRP_CAT_COLORS = ['#0035A9', '#0E9F6E', '#7C3AED', '#D97706', '#DC2626', '#0891B2', '#DB2777', '#4F46E5', '#65A30D', '#EA580C'];   // the left line of each category card
/* an IAR item as a row of the register (the same columns as an item saved from the PIS): quantity 1, depreciation worked out from its cost and acquired date */
function prp_iarRow(it, i) {
    const d = prp_depr(it), cost = Number(it.amount || 0), r2 = v => Math.round(v * 100) / 100, begin = prp_accumAt(it, (Number(prp_asOf.slice(0, 4)) - 1) + '-12-31');
    return { iar_index: i, row_type: 'PAR', qty: null, unit: '', description: it.description, description_full: it.desc_override || (it.description || '') + (it.serial_no ? '; ' + it.serial_no : '') + (it.property_no ? ' (PAR No. ' + it.property_no + ')' : ''),
        departments: [], department: '', location: it.location || '', edit_key: it.edit_key || '', iar_number: it.iar_number, jev_no: it.jev_no, jev_date: it.jev_date, dv_no: it.dv_no, saved_po: it.po_number, po_no: it.po_number, donated: false, date_acquired: it.date_acquired,
        property_nos: it.property_no ? [it.property_no] : [], property_no: it.property_no || '', cost, acq_cost: cost, add_cost: 0, total_cost: cost, life_years: prp_lifeMonths(it.account_code) / 12, salvage: r2(cost * 0.1),
        accum_begin: begin, depr_year: r2(Math.max(0, d.accum - begin)), monthly_depr: d.monthly, accum_depr: d.accum, book_value: d.nbv, remarks: d.fully ? 'Fully Depreciated' : '',
        status: 'SERVICEABLE', statuses: ['SERVICEABLE'], units: [], gl_code: prp_glOf(it.account_code), category: it.account_title, sub_category: '', rc_name: it.rc_name || '' };
}
/* the register = the items saved from the PIS + the IAR items (not the donated assets: they are on their own tab); then the cards and the filters */
function prp_rebuild() {
    prp_items = [...prp_pis, ...prp_iar.map((it, i) => [it, i]).filter(([it]) => !it.donated).map(([it, i]) => prp_iarRow(it, i))];
    prp_cats = PRP_ACCOUNTS.map(([gl, name]) => {
        const rows = prp_items.filter(r => r.gl_code === gl);
        return { gl_code: gl, category: name, count: rows.length, total_cost: rows.reduce((t, r) => t + Number(r.total_cost || 0), 0), total_book: rows.reduce((t, r) => t + Number(r.book_value || 0), 0), total_depr: rows.reduce((t, r) => t + Number(r.accum_depr || 0), 0) };
    });
    prp_renderCats();
    if (!prp_items.length) { $prp('prp-saved-result').style.display = 'none'; return; }
    $prp('prp-saved-result').style.display = '';
    const rcs = [...new Set(prp_items.map(it => it.rc_name).filter(Boolean))].sort();
    $prp('prp-f-rc').innerHTML = '<option value="">All Centers</option>' + rcs.map(n => '<option value="' + prp_esc(n) + '">' + prp_esc(n) + '</option>').join('');
    prp_apply();
}
function prp_viewItem(i) { const it = prp_items[i]; if (it && it.iar_index !== undefined) prp_openIar(it.iar_index); else prp_open(i); }
function prp_pickCat(i) {
    const gl = prp_cats[i] ? prp_cats[i].gl_code : '';
    prp_flt.cat = (prp_flt.cat === gl) ? '' : gl;           // click again to clear
    prp_iarF.gl = prp_flt.cat;                              // the accounts table follows the card too
    $prp('prp-i-gl').value = prp_flt.cat ? prp_flt.cat + ' — ' + ((PRP_ACCOUNTS.find(a => a[0] === prp_flt.cat) || ['', ''])[1]) : '';
    prp_apply();
    prp_renderIar();
}

function prp_renderCats() {
    if (!$prp('prp-cats')) return;
    $prp('prp-cats').innerHTML = prp_cats.map((c, i) => {
        const idx = PRP_ACCOUNTS.findIndex(a => a[0] === c.gl_code), col = PRP_CAT_COLORS[(idx < 0 ? i : idx) % PRP_CAT_COLORS.length], on = prp_flt.cat && prp_flt.cat === c.gl_code;
        return `<div class="prp-cat${on ? ' active' : ''}" onclick="prp_pickCat(${i})" title="Click to filter the list by this category" style="border-left-color:${col};${on ? 'background:color-mix(in srgb, ' + col + ' 12%, #fff);border-color:' + col + ';' : ''}">
            <div class="nm">${prp_esc(c.category || 'Uncategorized').toUpperCase()}</div>
            <div class="val">${prp_money(c.total_book)}</div>
            <div class="sub" style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                <span>Depr: ${prp_money(c.total_depr)}</span>
                <span class="nha-bdg" style="background:var(--afims-primary-soft, #E6EBF6);color:var(--afims-primary, #0035A9);white-space:nowrap;">${c.count} record${c.count === 1 ? '' : 's'}</span>
            </div>
        </div>`;
    }).join('');
}

function prp_renderTable() {
    const tbody = $prp('prp-tbody');
    const total = prp_view.length;
    if (!total) {
        tbody.innerHTML = '<tr><td colspan="21"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No items match the filters.</span></div></td></tr>';
        $prp('prp-tfoot').innerHTML = '';
        prp_renderPagination();
        return;
    }
    const offset = (prp_page - 1) * PRP_PAGE_SIZE;
    let lastRc = null;
    tbody.innerHTML = prp_view.slice(offset, offset + PRP_PAGE_SIZE).map((it, n) => {
        const par = it.row_type === 'PAR';
        const na  = '<span style="color:#94a3b8;">N/A</span>';
        const stack = (arr, fn) => (arr && arr.length ? arr : ['']).map(v => '<div style="margin:2px 0;">' + fn(v) + '</div>').join('');
        // the register loops per responsibility center: a "{center}:" line, then its items (the first column of the items stays blank)
        const grp = (it.rc_name || '') !== lastRc
            ? `<tr class="prp-grp"><td colspan="21">${prp_esc(it.rc_name || 'No responsibility center')}:</td></tr>` : '';
        lastRc = it.rc_name || '';
        const mid = (v, c) => `<td style="vertical-align:top;text-align:center;${c || ''}">${v}</td>`;
        return grp + `<tr>
            <td></td>
            <td style="vertical-align:top;"><div style="font-weight:600;">${prp_dash(it.description_full)}</div></td>
            ${mid((it.location ? '<div style="margin:2px 0;">' + prp_esc(it.location) + '</div>' : stack(it.departments, v => prp_dash(v))))}
            <td style="vertical-align:top;text-align:center;">${it.donated
                ? `<div class="prp-sub"><code class="nha-code">${prp_dash(it.jev_no)}</code></div><div class="prp-sub">${it.jev_date ? prp_date(it.jev_date) : ''}</div><div class="prp-sub">${prp_esc(it.saved_po)}</div>`
                : `<div class="prp-sub"><code class="nha-code">${prp_dash(it.jev_no || it.iar_number)}</code></div>${it.jev_date ? '<div class="prp-sub">' + prp_date(it.jev_date) + '</div>' : ''}${it.dv_no ? '<div class="prp-sub">DV#' + prp_esc(it.dv_no) + '</div>' : ''}<div class="prp-sub">PO#${prp_esc(it.saved_po)}</div>`}</td>
            <td style="vertical-align:top;text-align:center;">${it.donated ? 'Deed of Donation' : (it.dv_no ? 'Disbursement<br>Voucher' : '')}</td>
            ${mid(prp_date(it.date_acquired), 'white-space:nowrap;')}
            ${mid(stack(it.property_nos, v => '<code class="nha-code">' + prp_dash(v) + '</code>'))}
            <td style="vertical-align:top;" class="prp-money">${prp_money(it.cost)}</td>
            <td style="vertical-align:top;" class="prp-money">${prp_money(it.acq_cost)}</td>
            <td style="vertical-align:top;" class="prp-money">${prp_money(it.add_cost)}</td>
            <td style="vertical-align:top;" class="prp-money"><strong>${prp_money(it.total_cost)}</strong></td>
            <td style="vertical-align:top;text-align:center;">${it.life_years} years</td>
            <td style="vertical-align:top;" class="prp-money">${prp_money(it.salvage)}</td>
            <td style="vertical-align:top;color:#dc2626;" class="prp-money">${par ? prp_money(it.accum_begin) : na}</td>
            <td style="vertical-align:top;" class="prp-money">${par ? prp_money(it.depr_year) : na}</td>
            <td style="vertical-align:top;" class="prp-money">${par ? prp_money(it.monthly_depr) : na}</td>
            <td style="vertical-align:top;color:#dc2626;" class="prp-money">${par ? prp_money(it.accum_depr) : na}</td>
            <td style="vertical-align:top;color:#16a34a;font-weight:700;" class="prp-money">${prp_money(it.book_value)}</td>
            <td style="vertical-align:top;font-style:italic;font-size:11px;">${prp_esc(it.remarks)}</td>
            <td style="vertical-align:top;text-align:center;">${(it.statuses || [it.status]).map(c => prp_badge(c, (it.units.find(u => u.status === c) || {}).status_label)).join('<br>')}</td>
            <td style="vertical-align:top;text-align:center;white-space:nowrap;">
                <div class="prp-menu">
                    <button type="button" class="prp-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="prp_toggleMenu(this)">
                        <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                        Actions
                    </button>
                    <div class="prp-menu-drop">
                        <button type="button" class="prp-menu-item" onclick="prp_closeMenus();prp_viewItem(${prp_items.indexOf(it)});">
                            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            View
                        </button>
                        <button type="button" class="prp-menu-item" onclick="prp_closeMenus();prp_editReg(${prp_items.indexOf(it)});">
                            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            Edit
                        </button>
                    </div>
                </div>
            </td>
        </tr>`;
    }).join('');
    prp_renderTotal();
    prp_renderPagination();
}

/* the grand total of the register: every row that matches the filters (not just this page) */
function prp_renderTotal() {
    const sum = k => prp_view.reduce((t, it) => t + Number(it[k] || 0), 0);
    const m = k => '<td class="prp-money">' + prp_money(sum(k)) + '</td>';
    $prp('prp-tfoot').innerHTML = `<tr>
        <td style="text-align:right;">GRAND TOTAL</td>
        <td colspan="9"></td>
        ${m('total_cost')}
        <td></td>
        ${m('salvage')}${m('accum_begin')}${m('depr_year')}${m('monthly_depr')}${m('accum_depr')}${m('book_value')}
        <td colspan="3"></td>
    </tr>`;
}

function prp_renderPagination() {
    const total = prp_view.length, last = Math.max(1, Math.ceil(total / PRP_PAGE_SIZE));
    $prp('prp-from').textContent  = total ? (prp_page - 1) * PRP_PAGE_SIZE + 1 : 0;
    $prp('prp-to').textContent    = Math.min(prp_page * PRP_PAGE_SIZE, total);
    $prp('prp-total').textContent = total;
    const box = $prp('prp-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, prp_page - 2); i <= Math.min(last, prp_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === prp_page ? ' active' : ''}" onclick="prp_goTo(${i})">${i}</button>`);
    }
    box.innerHTML = `<button class="nha-pag-btn${prp_page === 1 ? ' disabled' : ''}" onclick="prp_goTo(${prp_page - 1})">‹</button>` + pages.join('')
                  + `<button class="nha-pag-btn${prp_page === last ? ' disabled' : ''}" onclick="prp_goTo(${prp_page + 1})">›</button>`;
}
function prp_goTo(p) {
    const last = Math.max(1, Math.ceil(prp_view.length / PRP_PAGE_SIZE));
    if (p < 1 || p > last) return;
    prp_page = p; prp_renderTable();
}

/* ══════════════ ITEMS FROM THE IAR MODULE ══════════════
   GET /property-record/iar-items: the items entered in the IAR module for the property accounts. A row opens the item's details. */
let prp_iar = [];
let prp_iarGl = '';
const PRP_ACCOUNTS = [                                       // the property accounts: one row each, even with no item
    ['1-06-05-020', 'Office Equipment'], ['1-06-05-030', 'Info. And Comm. Tech. Equip.'], ['1-06-05-070', 'Communication Equipment'],
    ['1-06-05-080', 'Construction & Heavy Equip.'], ['1-06-05-110', 'Medical Equipment'], ['1-06-05-130', 'Sports Equipment'],
    ['1-06-05-990', 'Other Machinery & Equipment'], ['1-06-06-010', 'Motor Vehicles'], ['1-06-07-010', 'Furniture & Fixtures'],
    ['1-06-99-990', 'Other Property, Plant & Equipment'],
];
const prp_glOf = code => (String(code || '').match(/^(\d+-\d+-\d+-\d+)/) || [])[1] || '';
async function prp_loadIar() {
    try {
        const res  = await fetch(PRP_API + '/iar-items', { credentials: 'same-origin', headers: prp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the items of the IAR module.');
        prp_iar = json.data.items || [];
    } catch (e) {
        prp_iar = [];
        prp_toast(e.message, 'error');                         // the accounts are still listed (0.00)
    }
    // the searchable center list: the centers of the items (re-read on every load)
    const rcs = new Map(prp_iar.filter(it => it.rc_name).map(it => [it.rc_name, it.rc_id || it.rc_name]));
    nhaSearchableSelect($prp('prp-i-rc'), [...rcs.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([name, id]) => ({ value: String(id), label: name })),
        opt => { $prp('prp-i-rc').value = opt ? opt.label : ''; prp_iarF.rc = opt ? opt.label : ''; prp_renderIar(); });
    if (prp_iarF.rc && !rcs.has(prp_iarF.rc)) { prp_iarF.rc = ''; $prp('prp-i-rc').value = ''; }
    prp_rebuild();
    prp_renderIar();
}
/* Depreciation of an item (straight line; the register's convention: whole months used, 10% residual value):
     Monthly Depreciation     = Acquisition Cost x .9 / useful life in months   (360 building, 120 land improvement, 60 equipment)
     Accumulated Depreciation = Monthly Depreciation x number of months used (acquisition date → the "as of" date), never above 90% of the cost
     Net Book Value           = Acquisition Cost - Accumulated Depreciation
   The property accounts are equipment (60 months); the GL code decides the life, so a building / land improvement account would too. */
function prp_lifeMonths(code) { return /^1-06-04/.test(code) ? 360 : /^1-06-03/.test(code) ? 120 : 60; }
const prp_pad = n => String(n).padStart(2, '0');
// "as of": the current date (the net book value is always as of today)
const prp_asOf = (() => { const n = new Date(); return n.getFullYear() + '-' + prp_pad(n.getMonth() + 1) + '-' + prp_pad(n.getDate()); })();
function prp_asOfLabel() { const [y, m, d] = prp_asOf.split('-').map(Number); return m + '/' + d + '/' + y; }
// Depreciation starts the MONTH AFTER the acquisition (delivery) date: acquired Jan 1, 2026 → the first month is February 2026.
// So the months used are the calendar months after the acquisition month, up to and including the month of the "as of" date.
function prp_monthsUsed(from, to) {
    const a = String(from || '').slice(0, 10).split('-').map(Number), b = String(to).split('-').map(Number);
    if (a.length < 3 || a.some(isNaN)) return 0;
    return Math.max(0, (b[0] - a[0]) * 12 + (b[1] - a[1]));
}
function prp_depr(it) {
    const cost = Number(it.amount || 0), r2 = v => Math.round(v * 100) / 100;
    const monthly = r2(cost * 0.9 / prp_lifeMonths(it.account_code));
    const accum   = Math.min(r2(monthly * prp_monthsUsed(it.date_acquired, prp_asOf)), r2(cost * 0.9));
    // fully depreciated: the whole 90% is depreciated (after the useful life, e.g. 60 months for equipment) → the item's Remarks say so
    return { residual: r2(cost * 0.1), monthly, accum, nbv: r2(cost - accum), fully: cost > 0 && accum >= r2(cost * 0.9) };
}
/* ══════════════ PRO-FORMA JEV: depreciation of a quarter ══════════════
   Per property account (category): the depreciation of its items within the quarter is DEBITED to the depreciation expense account
   (+ its SL) and CREDITED to the accumulated depreciation account. Depreciation of an item within a quarter = its accumulated
   depreciation at the end of the quarter - at the end of the previous quarter (same formula as the item table above). */
const PRP_JEV_CFG = {                                        // GL code of the category → debit (expense) account + SL, credit (accumulated depreciation) account
    '1-06-05-020': { d: '5-05-01-050', sl: '02', c: '1-06-05-021' },
    '1-06-05-030': { d: '5-05-01-050', sl: '03', c: '1-06-05-031' },
    '1-06-05-070': { d: '5-05-01-050', sl: '07', c: '1-06-05-071' },
    '1-06-05-080': { d: '5-05-01-050', sl: '08', c: '1-06-05-081' },
    '1-06-05-110': { d: '5-05-01-050', sl: '11', c: '1-06-05-111' },
    '1-06-05-130': { d: '5-05-01-050', sl: '13', c: '1-06-05-131' },
    '1-06-05-990': { d: '5-05-01-050', sl: '99', c: '1-06-05-991' },
    '1-06-06-010': { d: '5-05-01-060', sl: '01', c: '1-06-06-011' },
    '1-06-07-010': { d: '5-05-01-070', sl: '',   c: '1-06-07-011' },
    '1-06-99-990': { d: '5-05-01-990', sl: '',   c: '1-06-99-991' },
};
const PRP_QUARTERS = { 1: ['1st', 'January - March'], 2: ['2nd', 'April - June'], 3: ['3rd', 'July - September'], 4: ['4th', 'October - December'] };
let prp_pfBooks = null, prp_pfTitles = {}, prp_pfPartEdited = false;
const prp_ymd = d => d.getFullYear() + '-' + prp_pad(d.getMonth() + 1) + '-' + prp_pad(d.getDate());
function prp_accumAt(it, date) {                             // accumulated depreciation of an item at a date
    const cost = Number(it.amount || 0), r2 = v => Math.round(v * 100) / 100, monthly = r2(cost * 0.9 / prp_lifeMonths(it.account_code));
    return Math.min(r2(monthly * prp_monthsUsed(it.date_acquired, date)), r2(cost * 0.9));
}
function prp_pfRows() {
    const q = Number($prp('prp-pf-q').value), y = Number($prp('prp-pf-y').value);
    const end = prp_ymd(new Date(y, q * 3, 0)), prev = prp_ymd(new Date(y, (q - 1) * 3, 0));   // last day of the quarter / of the previous quarter
    const byGl = new Map();
    prp_iar.forEach(it => {
        const gl = prp_glOf(it.account_code);
        if (!PRP_JEV_CFG[gl]) return;
        byGl.set(gl, Math.round(((byGl.get(gl) || 0) + prp_accumAt(it, end) - prp_accumAt(it, prev)) * 100) / 100);
    });
    const debits = new Map(), credits = new Map();
    PRP_ACCOUNTS.forEach(([gl]) => {
        const amt = byGl.get(gl) || 0, c = PRP_JEV_CFG[gl];
        if (amt <= 0) return;
        const dCode = c.d + (c.sl ? '-' + c.sl : '');
        debits.set(dCode, Math.round(((debits.get(dCode) || 0) + amt) * 100) / 100);
        credits.set(c.c, Math.round(((credits.get(c.c) || 0) + amt) * 100) / 100);
    });
    return { debits: [...debits.entries()], credits: [...credits.entries()] };
}
function prp_pfParticulars() {
    const q = Number($prp('prp-pf-q').value), y = $prp('prp-pf-y').value, b = $prp('prp-pf-book');
    const book = b.value ? b.options[b.selectedIndex].text : '';
    return `To take up Depreciation Cost of PPE for the ${PRP_QUARTERS[q][0]} Quarter (${PRP_QUARTERS[q][1]}) ${y}${book ? ' ' + book : ''}`;
}
/* The pro-forma rows are kept in prp_pfState = [{ code, title, debit, credit }]: they start from the quarter's depreciation (debits, then
   credits) and can then be edited like the IAR module's pro-forma (account, a debit OR a credit amount, add / remove a row).
   Changing the quarter or the year rebuilds them from the depreciation; changing the book only changes the particulars. */
let prp_pfState = [], prp_pfAccounts = null;
/* the depreciation accounts offered first: every expense (+ SL) and accumulated-depreciation code of PRP_JEV_CFG, expense accounts first */
function prp_pfDepOptions() {
    const codes = [...new Set([...Object.values(PRP_JEV_CFG).map(c => c.d + (c.sl ? '-' + c.sl : '')), ...Object.values(PRP_JEV_CFG).map(c => c.c)])];
    return codes.map(code => ({ value: code, label: ((prp_pfAccounts || []).find(a => a.value === code) || {}).label || prp_pfTitles[code] || '' }));
}
const prp_num = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const prp_unfmt = s => parseFloat(String(s || '').replace(/,/g, '')) || 0;
function prp_pfBuild() {
    const { debits, credits } = prp_pfRows();
    prp_pfState = [...debits.map(([c, v]) => ({ code: c, title: prp_pfTitles[c] || '', debit: v, credit: 0 })),
                   ...credits.map(([c, v]) => ({ code: c, title: prp_pfTitles[c] || '', debit: 0, credit: v }))];
}
function prp_pfRender() {
    if (!prp_pfPartEdited) $prp('prp-pf-part').value = prp_pfParticulars();
    const lbl = r => r.code ? r.code + (r.title ? ' - ' + r.title : '') : '';
    $prp('prp-pf-rows').innerHTML = prp_pfState.length ? prp_pfState.map((r, i) => `<div class="prp-jev-row" data-i="${i}">
            <input type="text" class="nha-filter-input prp-pf-acct" placeholder="Search account code or title" value="${prp_esc(lbl(r))}" autocomplete="off">
            <input type="text" inputmode="decimal" class="nha-filter-input prp-jev-num prp-pf-d" placeholder="0.00" value="${r.debit > 0 ? prp_num(r.debit) : ''}">
            <input type="text" inputmode="decimal" class="nha-filter-input prp-jev-num prp-pf-c" placeholder="0.00" value="${r.credit > 0 ? prp_num(r.credit) : ''}">
            <button type="button" class="prp-jev-del" title="Remove row">&times;</button></div>`).join('')
        : '<div class="prp-jev-row" style="display:block;"><div class="prp-empty" style="padding:14px;"><strong>No depreciation</strong>None of the items has depreciation in this quarter. Add rows to enter an entry manually.</div></div>';
    document.querySelectorAll('#prp-pf-rows .prp-jev-row[data-i]').forEach(el => {
        const i = Number(el.dataset.i), row = prp_pfState[i], acct = el.querySelector('.prp-pf-acct');
        const d = el.querySelector('.prp-pf-d'), c = el.querySelector('.prp-pf-c');
        // account: type to filter the chart of accounts (loaded once), click one to pick it
        // With nothing typed the list offers ONLY the depreciation accounts (the expense + accumulated depreciation accounts of PRP_JEV_CFG, like the IAR
        // module's picker offers the property accounts); once the user types, the whole chart of accounts is searched. These two listeners are added
        // BEFORE nhaSearchableSelect so the option list is switched before the dropdown draws it.
        const allOpts = prp_pfAccounts || [];
        const depOpts = prp_pfDepOptions();
        const pickList = () => { acct._nhaOptions = acct.value.trim() ? allOpts : depOpts; };
        acct.addEventListener('focus', () => { acct.value = ''; acct._nhaOptions = depOpts; });     // clicking into the field clears it to start a search
        acct.addEventListener('input', pickList);
        nhaSearchableSelect(acct, depOpts, opt => { if (opt) { row.code = opt.value; row.title = opt.label; } acct.value = lbl(row); prp_pfRefresh(); });
        acct.addEventListener('blur', () => setTimeout(() => { acct.value = lbl(row); }, 150));       // half-typed text goes back to the picked account
        // a row is either a debit or a credit: typing in one clears the other
        d.addEventListener('input', () => { row.debit = prp_unfmt(d.value); if (d.value) { c.value = ''; row.credit = 0; } prp_pfRefresh(); });
        c.addEventListener('input', () => { row.credit = prp_unfmt(c.value); if (c.value) { d.value = ''; row.debit = 0; } prp_pfRefresh(); });
        d.addEventListener('blur', () => { if (d.value) d.value = prp_num(prp_unfmt(d.value)); });
        c.addEventListener('blur', () => { if (c.value) c.value = prp_num(prp_unfmt(c.value)); });
        el.querySelector('.prp-jev-del').addEventListener('click', () => { prp_pfState.splice(i, 1); prp_pfRender(); });
    });
    // already submitted as a JEV: read-only — no editing, no Add row, no remove, and it cannot be submitted again
    const locked = !!prp_pfLock;
    document.querySelectorAll('#prp-pf-rows input').forEach(i => { i.disabled = locked; });
    document.querySelectorAll('#prp-pf-rows .prp-jev-del').forEach(b => { b.style.display = locked ? 'none' : ''; });
    $prp('prp-pf-add').style.display = locked ? 'none' : '';
    $prp('prp-pf-part').disabled = locked;
    prp_pfRefresh();
}
/* The JEV this quarter's pro-forma was already submitted as (same book + the standard particulars, or the typed ones). When there is one the
   pro-forma shows what was submitted, read-only, like the IAR module's pro-forma; changing the quarter / year / book looks again. */
let prp_pfLock = null, prp_pfSeq = 0, prp_pfTimer = null;
async function prp_pfCheck() {
    const seq = ++prp_pfSeq, book = $prp('prp-pf-book').value, base = PRP_API.replace(/\/property-record$/, '');
    let found = null;
    if (book) {
        const qs = new URLSearchParams({ book_id: book });
        [prp_pfParticulars(), $prp('prp-pf-part').value.trim()].forEach(t => { if (t) qs.append('p[]', t); });
        try {
            const res = await fetch(PRP_API + '/proforma-jev?' + qs.toString(), { credentials: 'same-origin', headers: prp_authHeaders() });
            const json = await res.json();
            found = json.success ? json.data : null;
        } catch (e) { found = null; }
    }
    if (seq !== prp_pfSeq) return;                            // a newer check is on its way
    if (!found) {
        const was = !!prp_pfLock;
        prp_pfLock = null;
        if (was) { prp_pfPartEdited = false; prp_pfBuild(); prp_pfRender(); } else prp_pfRefresh();
        return;
    }
    let lock = { ...found, status: '', jev_date: '' };
    try {                                                     // what was submitted: its own lines, particulars and date
        const jr = await fetch(base + '/voucher/journal-entry/' + encodeURIComponent(found.jev_id), { credentials: 'same-origin', headers: prp_authHeaders() });
        const jj = await jr.json();
        if (jj.success) {
            lock.status = jj.data.jev_status || ''; lock.jev_date = jj.data.jev_date || '';
            prp_pfState = (jj.data.lines || []).map(l => ({ code: l.account_code, title: l.account_title || '', debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }));
            if (jj.data.particulars) { $prp('prp-pf-part').value = jj.data.particulars; }
        }
    } catch (e) { /* the pro-forma rows stay (locked) */ }
    if (seq !== prp_pfSeq) return;
    prp_pfLock = lock; prp_pfPartEdited = true;               // keep the submitted particulars on screen
    prp_pfRender();
}
/* totals + the message under the rows + the Submit / Print buttons */
function prp_pfError() {
    const cents = k => Math.round(prp_pfState.reduce((s, r) => s + (Number(r[k]) || 0), 0) * 100);
    if (prp_pfState.length < 2) return 'A journal entry needs at least two rows (a debit and a credit).';
    if (prp_pfState.some(r => !r.code || !((Number(r.debit) > 0) || (Number(r.credit) > 0)))) return 'Choose an account code and enter a debit or a credit amount for every row.';
    if (cents('debit') !== cents('credit')) return 'Not balanced: total debit ₱' + prp_num(cents('debit') / 100) + ' and total credit ₱' + prp_num(cents('credit') / 100) + ' are not equal.';
    return '';
}
function prp_pfRefresh() {
    const sum = k => prp_pfState.reduce((s, r) => s + (Number(r[k]) || 0), 0);
    $prp('prp-pf-td').textContent = prp_num(sum('debit'));
    $prp('prp-pf-tc').textContent = prp_num(sum('credit'));
    if (prp_pfLock) {                                         // already submitted: read-only, it cannot be submitted again
        const b = $prp('prp-pf-submit');
        b.disabled = true; b.style.display = 'none';           // no Submit button once submitted: only Print JEV is left
        $prp('prp-pf-print').disabled = false;
        $prp('prp-pf-msg').innerHTML = 'Submitted as Journal Entry Voucher <strong>' + prp_esc(prp_pfLock.jev_no) + '</strong>'
            + (prp_pfLock.status ? ' (' + prp_esc(String(prp_pfLock.status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';
        return;
    }
    $prp('prp-pf-submit').style.display = '';
    const err = prp_pfError();
    $prp('prp-pf-msg').textContent = err;
    $prp('prp-pf-submit').disabled = !!err;
    $prp('prp-pf-print').disabled = !!err;
}
/* the JEV lines / header as the print form and the submit call take them */
function prp_pfPayload() {
    const q = Number($prp('prp-pf-q').value), y = Number($prp('prp-pf-y').value), b = $prp('prp-pf-book');
    return {
        jev_date: prp_ymd(new Date(y, q * 3, 0)),            // the last day of the quarter
        book_id: b.value, office: b.value ? b.options[b.selectedIndex].text : '',
        particulars: $prp('prp-pf-part').value.trim(),
        lines: prp_pfState.map(r => ({ account_code: r.code, account_title: r.title, debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })),
    };
}
async function prp_pfSubmit() {
    const err = prp_pfError(), p = prp_pfPayload();
    if (err) { prp_toast(err, 'warning'); return; }
    if (!p.book_id) { prp_toast('Select a Book before submitting.', 'warning'); $prp('prp-pf-book').focus(); return; }
    const text = 'It is submitted for approval right away (Section Chief review).';
    if (window.Swal) {
        const ok = await window.Swal.fire({ icon: 'question', title: 'Submit this Journal Entry Voucher?', text, showCancelButton: true,
            confirmButtonText: 'Submit', cancelButtonText: 'Cancel', confirmButtonColor: '#0f2045' });
        if (!ok.isConfirmed) return;
    } else if (!confirm('Submit this Journal Entry Voucher? ' + text)) return;
    const btn = $prp('prp-pf-submit'); btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(PRP_API + '/proforma-submit', { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ jev_date: p.jev_date, book_id: p.book_id, particulars: p.particulars, jev_classification: 'REGULAR',
                lines: prp_pfState.map(r => ({ account_code: r.code, rc_id: '', debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })) }) });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors && json.errors.length ? json.errors.join('\n') : null) || json.message || 'Failed to submit the Journal Entry Voucher.');
        prp_toast(json.message || 'Journal Entry Voucher submitted for approval.', 'success');
        $prp('prp-pf-overlay').classList.remove('open');
        window.location.href = 'JournalEntryVoucher';          // continue on the Journal Entry Vouchers page
    } catch (e) {
        prp_toast(e.message, 'error');
        prp_pfRefresh();
    } finally {
        window.PagePreloader?.hide();
    }
}
/* Print JEV: the JEV form rendered by POST {api}/print/jev (the same call as the print preview of the other modules) */
let prp_pvPayload = null;
const prp_pvUrl = () => PRP_API.replace(/\/property-record$/, '') + '/print/jev';
async function prp_pfPrint() {
    const p = prp_pfPayload();
    prp_pvPayload = { office: p.office, jev_date: p.jev_date, particulars: p.particulars, lines: p.lines,
        ...(prp_pfLock ? { jev_number: prp_pfLock.jev_no, jev_date: prp_pfLock.jev_date || p.jev_date } : {}) };   // a submitted JEV prints with its number and date
    $prp('prp-pv-overlay').classList.add('open');
    $prp('prp-pv-frame').style.display = 'none';
    $prp('prp-pv-msg').style.display = ''; $prp('prp-pv-msg').textContent = 'Loading preview…';
    $prp('prp-pv-pdf').disabled = true;
    try {
        const res  = await fetch(prp_pvUrl(), { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ...prp_pvPayload, format: 'html' }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The preview could not be loaded.');
        const frame = $prp('prp-pv-frame');
        frame.srcdoc = json.html; frame.style.display = ''; $prp('prp-pv-msg').style.display = 'none';
        $prp('prp-pv-pdf').disabled = false;
    } catch (e) { $prp('prp-pv-msg').textContent = e.message; }
}
async function prp_pfPdf() {
    const btn = $prp('prp-pv-pdf'), label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Generating…';
    try {
        const res  = await fetch(prp_pvUrl(), { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ...prp_pvPayload, format: 'pdf' }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The PDF could not be generated.');
        const bin = atob(json.data), bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([bytes], { type: json.mime })); a.download = json.filename;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    } catch (e) { prp_toast(e.message, 'error'); }
    finally { btn.textContent = label; btn.disabled = false; }
}
async function prp_pfOpen() {
    $prp('prp-pf-overlay').classList.add('open');
    if (!$prp('prp-pf-y').value) {                           // default: the latest completed quarter
        const n = new Date(), q = Math.floor(n.getMonth() / 3);
        $prp('prp-pf-q').value = q === 0 ? 4 : q;
        $prp('prp-pf-y').value = q === 0 ? n.getFullYear() - 1 : n.getFullYear();
    }
    if (prp_pfBooks === null) {                              // fims.books, once (the same list as the IAR module's pro-forma)
        try {
            const res = await fetch(PRP_API.replace(/\/property-record$/, '') + '/books/all', { credentials: 'same-origin', headers: prp_authHeaders() });
            const json = await res.json();
            prp_pfBooks = json.success ? (json.data || []) : [];
        } catch (e) { prp_pfBooks = []; }
        const main = prp_pfBooks.find(b => String(b.book_id) === '1' || b.book_code === 'MAIN-OFFICE');
        $prp('prp-pf-book').innerHTML = '<option value="">Select a book…</option>' + prp_pfBooks.map(b => `<option value="${prp_esc(b.book_id)}">${prp_esc(b.name)}</option>`).join('');
        if (main) $prp('prp-pf-book').value = String(main.book_id);      // Main Office unless the user picks another
    }
    // account titles of every code the pro-forma can use
    const codes = Object.values(PRP_JEV_CFG).flatMap(c => [c.d + (c.sl ? '-' + c.sl : ''), c.c]);
    try {
        const res = await fetch(PRP_API + '/account-titles?codes=' + encodeURIComponent(codes.join(',')), { credentials: 'same-origin', headers: prp_authHeaders() });
        const json = await res.json();
        if (json.success) prp_pfTitles = json.data || {};
    } catch (e) { /* the codes alone are shown */ }
    if (prp_pfAccounts === null) {                           // the accounts the rows can pick: active, postable, and a GL that has sub-ledgers is replaced by them
        try {
            const res = await fetch(PRP_API.replace(/\/property-record$/, '') + '/chart-of-accounts/all', { credentials: 'same-origin', headers: prp_authHeaders() });
            const json = await res.json();
            const on  = v => v === true || v === 't' || v === 'true' || v === 1;
            const act = (json.success ? json.data || [] : []).filter(a => on(a.posting_allowed) && String(a.status || 'Active').toLowerCase() === 'active');
            const parents = new Set(act.map(a => a.parent_account_id).filter(Boolean));
            prp_pfAccounts = act.filter(a => !parents.has(a.account_id)).map(a => ({ value: a.account_code, label: a.account_title }));
        } catch (e) { prp_pfAccounts = []; }
    }
    prp_pfPartEdited = false;
    prp_pfLock = null;
    prp_pfBuild();
    prp_pfRender();
    prp_pfCheck();                                           // locks it when this quarter was already submitted
}
function prp_bindPf() {
    $prp('prp-pf').addEventListener('click', prp_dpOpen);
    $prp('prp-pf-close').addEventListener('click', () => $prp('prp-pf-overlay').classList.remove('open'));
    $prp('prp-pf-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-pf-overlay')) $prp('prp-pf-overlay').classList.remove('open'); });
    // the book only changes the particulars; the quarter / year rebuild the rows from that quarter's depreciation
    $prp('prp-pf-book').addEventListener('change', () => { prp_pfRender(); prp_pfCheck(); });
    ['prp-pf-q', 'prp-pf-y'].forEach(id => $prp(id).addEventListener('change', () => { prp_pfLock = null; prp_pfPartEdited = false; prp_pfBuild(); prp_pfRender(); prp_pfCheck(); }));
    $prp('prp-pf-part').addEventListener('input', () => {                                  // a typed particulars is kept (and checked against the submitted JEVs)
        prp_pfPartEdited = true; clearTimeout(prp_pfTimer); prp_pfTimer = setTimeout(prp_pfCheck, 500);
    });
    $prp('prp-pf-add').addEventListener('click', () => { prp_pfState.push({ code: '', title: '', debit: 0, credit: 0 }); prp_pfRender(); const a = document.querySelectorAll('#prp-pf-rows .prp-pf-acct'); a[a.length - 1]?.focus(); });
    $prp('prp-pf-submit').addEventListener('click', prp_pfSubmit);
    $prp('prp-pf-print').addEventListener('click', prp_pfPrint);
    $prp('prp-pv-close').addEventListener('click', () => $prp('prp-pv-overlay').classList.remove('open'));
    $prp('prp-pv-done').addEventListener('click', () => $prp('prp-pv-overlay').classList.remove('open'));
    $prp('prp-pv-pdf').addEventListener('click', prp_pfPdf);
}
/* the tabs: Property Records (the register + the accounts) / Donated Assets (the accounts table with the donated assets only) */
let prp_tab = (() => { const t = (new URLSearchParams(window.location.search).get('tab') || '').toLowerCase(); return t === 'donated' || t === 'dep' ? t : 'records'; })();
function prp_syncTab() {
    document.querySelectorAll('.nha-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === prp_tab));
    $prp('prp-view-saved').hidden = prp_tab !== 'records';
    $prp('prp-dep-pane').style.display = prp_tab === 'dep' ? '' : 'none';   // Depreciation Entries: its own list
    $prp('prp-iar-kpis').style.display = 'none';   // the summary cards are replaced by the Property Record Breakdown by Category cards (both tabs)
    $prp('prp-don-cats-wrap').style.display = prp_tab === 'donated' ? '' : 'none';
    $prp('prp-cats-wrap').style.display = '';
    $prp('prp-acc-wrap').style.display = 'none';          // the donated assets are listed as a register, not by account
    $prp('prp-don-reg-wrap').style.display = '';
    $prp('prp-iar-section').style.display = prp_tab === 'donated' ? '' : 'none';   // Property Records tab: the old register; the filters + list of this section are the Donated Assets tab's
    $prp('prp-don-lapsing').style.display = prp_tab === 'donated' ? '' : 'none';
    $prp('prp-don-fd').style.display = prp_tab === 'donated' ? '' : 'none';
    $prp('prp-rec-fd').style.display = prp_tab === 'records' ? '' : 'none';
    $prp('prp-cats-wrap').style.display = prp_tab === 'records' ? '' : 'none';
    $prp('prp-rec-lapsing').style.display = prp_tab === 'records' ? '' : 'none';
    $prp('prp-rec-qdep').style.display = prp_tab === 'records' ? '' : 'none';
    $prp('prp-don-qdep').style.display = prp_tab === 'donated' ? '' : 'none';
    $prp('prp-pf').style.display = '';   // Create JEV: on every tab (one depreciation JEV per quarter, the donated and the other property records together)
    try { const u = new URL(window.location.href); if (prp_tab !== 'records') u.searchParams.set('tab', prp_tab); else u.searchParams.delete('tab'); window.history.replaceState(window.history.state, '', u); } catch (e) { /* not remembered */ }
}
function prp_switchTab(t) {
    if (t === prp_tab) return;
    prp_tab = t;
    prp_syncTab();
    prp_iarOpen.clear();
    prp_renderIar();
    if (t === 'dep') prp_depLoad();
}
const prp_iarF = { rc: '', gl: '', q: '' };                  // filters of the list: responsibility center, account code, search text
function prp_bindIar() {
    // Responsibility Center / Account Code: type to filter the list, click one to pick it; emptying the box shows all again
    nhaSearchableSelect($prp('prp-i-gl'), PRP_ACCOUNTS.map(([c, n]) => ({ value: c, label: n })),
        opt => { $prp('prp-i-gl').value = opt ? opt.value + ' — ' + opt.label : ''; prp_iarF.gl = opt ? opt.value : ''; prp_renderIar(); });
    [['prp-i-rc', 'rc'], ['prp-i-gl', 'gl']].forEach(([id, key]) => $prp(id).addEventListener('input', e => {
        if (!e.target.value.trim() && prp_iarF[key]) { prp_iarF[key] = ''; prp_renderIar(); }
    }));
    $prp('prp-i-expand').addEventListener('click', prp_expandAllIar);
    $prp('prp-don-lapsing').addEventListener('click', () => prp_sigAsk(prp_donLapsing));
    $prp('prp-rec-lapsing').addEventListener('click', () => prp_sigAsk(prp_recLapsing));
    ['prp-rec-fd', 'prp-don-fd'].forEach(id => $prp(id).addEventListener('click', () => prp_sigAsk(prp_fullyDepr)));
    let timer;
    $prp('prp-i-q').addEventListener('input', e => {
        $prp('prp-i-clear').hidden = !e.target.value;
        clearTimeout(timer);
        timer = setTimeout(() => { prp_iarF.q = e.target.value.trim().toLowerCase(); prp_renderIar(); }, 250);
    });
    $prp('prp-i-clear').addEventListener('click', () => { $prp('prp-i-q').value = ''; $prp('prp-i-clear').hidden = true; prp_iarF.q = ''; prp_renderIar(); });
}
/* Donated Assets tab: Property Record Breakdown by Category — a card per property account: the cost of its donated assets, their accumulated depreciation, their number; click one to filter the table to it */
function prp_renderDonCats() {
    const box = $prp('prp-don-cats');
    const don = prp_iar.filter(it => prp_tab === 'donated' ? !!it.donated : !it.donated);   // the items of this tab
    const colors = PRP_CAT_COLORS;
    box.innerHTML = PRP_ACCOUNTS.map(([code, title], idx) => {
        const col = colors[idx % colors.length];
        const items = don.filter(it => prp_glOf(it.account_code) === code);
        const cost = items.reduce((s, it) => s + Number(it.amount || 0), 0), depr = items.reduce((s, it) => s + prp_depr(it).accum, 0);
        return `<div class="prp-cat${prp_iarF.gl === code ? ' active' : ''}" data-gl="${code}" title="${prp_esc(code)}" style="border-left-color:${col};${prp_iarF.gl === code ? 'background:color-mix(in srgb, ' + col + ' 12%, #fff);border-color:' + col + ';' : ''}">
            <div class="nm">${prp_esc(title).toUpperCase()}</div>
            <div class="val">${prp_money(cost)}</div>
            <div class="sub" style="display:flex;justify-content:space-between;align-items:center;"><span>Depr: ${prp_money(depr)}</span><span class="nha-bdg" style="background:var(--afims-primary-soft, #E6EBF6);color:var(--afims-primary, #0035A9);">${items.length} record${items.length === 1 ? '' : 's'}</span></div></div>`;
    }).join('');
    box.querySelectorAll('.prp-cat').forEach(c => c.addEventListener('click', () => {
        const code = c.dataset.gl, same = prp_iarF.gl === code;
        prp_iarF.gl = same ? '' : code;
        $prp('prp-i-gl').value = same ? '' : code + ' — ' + (PRP_ACCOUNTS.find(a => a[0] === code) || ['', ''])[1];
        prp_renderIar();
    }));
}
/* Donated Assets tab: the donated assets as a register — Responsibility Area, Complete description of item, Location, JEV Reference/Date, Property Number, Particular document,
   Date Acquired/Donated, Total book balance, Accumulated Depreciation, Book Value, Remarks (Fully Depreciated, italic) — grouped by responsibility area, newest first within it */
let prp_donPage = 1, prp_donMatch = null;
/* a click on the Particular document opens the document uploaded with the donation (read again, so its link is fresh) */
async function prp_openDeed(id, i) {
    const w = window.open('', '_blank');   // opened at once (a popup blocker only allows it inside the click), then pointed at the document
    try {
        const res  = await fetch(`${PRP_API}/donated/read?id=${encodeURIComponent(id)}`, { credentials: 'same-origin', headers: prp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load the document.');
        const m = ((json.data.file_attachments || [])[i] || {}).file_meta || {}, url = m.view_url || m.link || '';
        if (!url || !/^https?:\/\//i.test(url)) throw new Error('This document has no link to open.');
        if (w) { w.opener = null; w.location.href = url; } else window.open(url, '_blank', 'noopener');
    } catch (e) {
        if (w) w.close();
        prp_toast(e.message, 'error');
    }
}
function prp_donGo(p) { prp_donPage = p; if (prp_donMatch) prp_renderDonReg(prp_donMatch); }
function prp_renderDonReg(match) {
    prp_donMatch = match;
    const body = $prp('prp-don-reg-tbody');
    const all = prp_iar.filter(it => (prp_tab === 'donated' ? !!it.donated : !it.donated) && match(it)).sort((a, b) => String(a.rc_name || '').localeCompare(String(b.rc_name || '')) || String(b.date_acquired).localeCompare(String(a.date_acquired)));
    const total = all.length, last = Math.max(1, Math.ceil(total / PRP_PAGE_SIZE));
    prp_donPage = Math.min(Math.max(1, prp_donPage), last);
    const items = all.slice((prp_donPage - 1) * PRP_PAGE_SIZE, prp_donPage * PRP_PAGE_SIZE);
    $prp('prp-don-from').textContent = total ? (prp_donPage - 1) * PRP_PAGE_SIZE + 1 : 0;
    $prp('prp-don-to').textContent = Math.min(prp_donPage * PRP_PAGE_SIZE, total);
    $prp('prp-don-total').textContent = total;
    const pbox = $prp('prp-don-pagination');
    if (last <= 1) pbox.innerHTML = '';
    else {
        const pages = [];
        for (let i = Math.max(1, prp_donPage - 2); i <= Math.min(last, prp_donPage + 2); i++) pages.push(`<button class="nha-pag-btn${i === prp_donPage ? ' active' : ''}" onclick="prp_donGo(${i})">${i}</button>`);
        pbox.innerHTML = `<button class="nha-pag-btn${prp_donPage === 1 ? ' disabled' : ''}" onclick="prp_donGo(${prp_donPage - 1})">‹</button>` + pages.join('') + `<button class="nha-pag-btn${prp_donPage === last ? ' disabled' : ''}" onclick="prp_donGo(${prp_donPage + 1})">›</button>`;
    }
    if (!items.length) { body.innerHTML = '<tr><td colspan="13"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + (prp_tab === 'donated' ? 'No donated assets found.' : 'No property records found.') + '</span></div></td></tr>'; return; }
    const mid = (v, c) => `<td style="vertical-align:top;text-align:center;${c || ''}">${v}</td>`;
    body.innerHTML = items.map(it => {
        const d = prp_depr(it), cost = Number(it.amount || 0);
        const full = it.desc_override ? prp_esc(it.desc_override) : '1 ' + prp_esc(it.description) + (it.serial_no ? '; ' + prp_esc(it.serial_no) : '') + (it.property_no ? ' (PAR No. ' + prp_esc(it.property_no) + ')' : '');
        return `<tr>
            <td style="vertical-align:top;">${prp_dash(it.rc_name)}</td>
            <td class="prp-desc" style="vertical-align:top;"><div style="font-weight:600;">${full}</div></td>
            ${mid(prp_dash(it.procured_by_dept) + (it.location ? '<div class="prp-sub" style="text-align:center;">' + prp_esc(it.location) + '</div>' : ''))}
            <td style="vertical-align:top;text-align:center;"><div class="prp-sub"><code class="nha-code">${prp_dash(it.jev_no)}</code></div><div class="prp-sub">${it.jev_date ? prp_date(it.jev_date) : ''}</div></td>
            ${mid('<code class="nha-code">' + prp_dash(it.property_no) + '</code>')}
            ${mid(it.donated ? (it.documents && it.documents.length ? it.documents : ['Deed of Donation']).map((n, i) => `<a href="#" class="prp-doc" title="Open the uploaded document" onclick="prp_openDeed(${it.donation_id}, ${i});return false;">${prp_esc(n)}</a>`).join('<br>') : (it.dr_number ? 'Delivery Receipt<br>' + prp_esc(it.dr_number) : ''), 'white-space:normal;')}
            ${mid(prp_date(it.date_acquired), 'white-space:nowrap;')}
            <td style="vertical-align:top;" class="prp-money"><strong>${prp_money(cost)}</strong></td>
            <td style="vertical-align:top;color:#dc2626;" class="prp-money">${prp_money(d.accum)}</td>
            <td style="vertical-align:top;color:#16a34a;font-weight:700;" class="prp-money">${prp_money(d.nbv)}</td>
            <td style="vertical-align:top;font-style:italic;font-size:11px;">${d.fully ? 'Fully Depreciated' : ''}</td>
            <td style="vertical-align:top;text-align:center;">${prp_badge('SERVICEABLE')}</td>
            <td style="vertical-align:top;text-align:center;"><div class="prp-menu">
                <button type="button" class="prp-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="prp_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="prp-menu-drop">
                    <button type="button" class="prp-menu-item" onclick="prp_closeMenus();prp_viewDon(${prp_iar.indexOf(it)});">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="prp-menu-item" onclick="prp_closeMenus();prp_editDon(${prp_iar.indexOf(it)});">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                    </button>
                </div>
            </div></td></tr>`;
    }).join('');
}/* ══════════════════════════════════════════════════════════════
   EDIT an item (Actions → Edit; the Donated Assets list's Edit): only the Location within the responsibility center, the Property Number and the Item Description.
   POST /property-record/item-edit { edits: [{ item_key, property_no, item_description, location }] } — the source (IAR module, PIS, donation) is never changed; the edit is read over it.
   An item saved from the PIS can be a row of several units: the Property Number of each unit is then asked.
═══════════════════════════════════════════════════════════════ */
let prp_edUnits = [];
let prp_edDefault = '';
let prp_edDon = false;   // a donated asset: Description, Property Number and Department
function prp_editOpen(ctx, desc, location, units, dept) {
    // Status: an item of the PIS / a donation (not of the IAR module), not yet added to Asset Disposal
    const stOk = units.length > 0 && units.every(u => /^(PIS|DON)\|/.test(u.key || ''));
    $prp('prp-ed-st-g').style.display = stOk ? '' : 'none';
    if (stOk) {
        const added = units.some(u => u.transferred);   // already added to Asset Disposal: the status stays Unserviceable
        const uns = added || units.every(u => String(u.status) === '2');
        const sel = $prp('prp-ed-st');
        sel.innerHTML = '<option value="SERVICEABLE"' + (uns ? '' : ' selected') + '>Serviceable</option><option value="UNSERVICEABLE"' + (uns ? ' selected' : '') + '>Unserviceable</option>';
        sel.dataset.orig = uns ? 'UNSERVICEABLE' : 'SERVICEABLE';
        sel.disabled = added;
    }
    prp_edDon = dept !== undefined;
    $prp('prp-ed-dep-g').style.display = prp_edDon ? '' : 'none';
    $prp('prp-ed-loc-g').style.display = prp_edDon ? 'none' : '';
    $prp('prp-ed-dep').value = dept || '';
    prp_edUnits = units;
    prp_edDefault = desc || '';   // the description as the list shows it: kept as is unless the user types another
    $prp('prp-ed-err').style.display = 'none';
    $prp('prp-ed-ctx').innerHTML = ctx;
    $prp('prp-ed-desc').value = desc || '';
    $prp('prp-ed-loc').value = location || '';
    $prp('prp-ed-pns').innerHTML = units.map((u, i) => (units.length > 1 ? '<div style="font-size:11px;color:var(--afims-text-muted, #62657E);margin:6px 0 2px;">' + prp_esc(u.label) + '</div>' : '') + '<input type="text" class="nha-filter-input prp-ed-pn" data-i="' + i + '" style="width:100%;" maxlength="100" value="' + prp_esc(u.property_no || '') + '" placeholder="Property Number">').join('');
    $prp('prp-ed-overlay').classList.add('open');
}
function prp_editIar(i, shown) {
    const it = prp_iar[i];
    if (!it || !it.edit_key) { prp_toast('This item cannot be edited.', 'warning'); return; }
    const full = shown || it.desc_override || ('1 ' + (it.description || '') + (it.serial_no ? '; ' + it.serial_no : '') + (it.property_no ? ' (PAR No. ' + it.property_no + ')' : ''));
    prp_editOpen('<strong>' + prp_esc(it.rc_name || '—') + '</strong> · ' + prp_esc(it.category || it.account_title || ''), full, it.location, [{ key: it.edit_key, property_no: it.property_no || '', label: it.description }]);
}
function prp_editDon(i) {
    const it = prp_iar[i];
    if (!it || !it.edit_key) { prp_toast('This item cannot be edited.', 'warning'); return; }
    const full = it.desc_override || ('1 ' + (it.description || '') + (it.serial_no ? '; ' + it.serial_no : '') + (it.property_no ? ' (PAR No. ' + it.property_no + ')' : ''));
    prp_editOpen('<strong>' + prp_esc(it.rc_name || '—') + '</strong> · ' + prp_esc(it.category || it.account_title || ''), full, '', [{ key: it.edit_key, property_no: it.property_no || '', status: it.status, transferred: !!it.transferred, label: it.description }], it.procured_by_dept || '');
}
function prp_editReg(i) {
    const it = prp_items[i];
    if (!it) return;
    if (it.iar_index !== undefined && it.iar_index !== null) { prp_editIar(it.iar_index, it.description_full); return; }   // an item of the IAR module
    const units = (it.units || []).filter(u => u.edit_key);
    if (!units.length) { prp_toast('This item cannot be edited.', 'warning'); return; }
    prp_editOpen('<strong>' + prp_esc(it.rc_name || '—') + '</strong> · ' + prp_esc(it.category || ''), it.description_full, it.location || it.department || '', units.map(u => ({ key: u.edit_key, property_no: u.property_no || '', status: u.status, transferred: !!u.transferred, label: [u.serial_no, u.model_no].filter(Boolean).join(' · ') || ('Unit ' + (u.inv_id || '')) })));
}
async function prp_editSave() {
    const err = $prp('prp-ed-err'), btn = $prp('prp-ed-save');
    const desc = $prp('prp-ed-desc').value.trim(), loc = $prp('prp-ed-loc').value.trim();
    const edits = prp_edUnits.map((u, i) => ({ item_key: u.key, property_no: (document.querySelector('.prp-ed-pn[data-i="' + i + '"]').value || '').trim(), item_description: desc === prp_edDefault ? '' : desc, ...(prp_edDon ? { department: $prp('prp-ed-dep').value.trim() } : { location: loc }), ...($prp('prp-ed-st-g').style.display !== 'none' && !$prp('prp-ed-st').disabled && $prp('prp-ed-st').value !== $prp('prp-ed-st').dataset.orig ? { status: $prp('prp-ed-st').value } : {}) }));
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(PRP_API + '/item-edit', { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ edits }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save the changes.');
        $prp('prp-ed-overlay').classList.remove('open');
        prp_toast('Saved.', 'success');
        await Promise.all([prp_loadSaved(), prp_loadIar()]);
    } catch (e) {
        err.textContent = e.message; err.style.display = 'block';
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}
/* ══════════════════════════════════════════════════════════════
   PREVIEW REPORT — "Lapsing Schedule - Donated Assets" (Donated Assets tab), print for signature.
   The layout of the old Property Records lapsing schedule (old_data_for_report/js/property-records.js → _printLapsingForSignature): the register columns, grouped by
   responsibility area with a SUB-TOTAL, "GRAND TOTAL", the signatories. It lists the donated assets of the tab (the filters / the category card apply).
═══════════════════════════════════════════════════════════════ */
const PRP_UAC = {
    '1-06-05-020': '1-06-05-020/1-06-05-021', '1-06-05-030': '1-06-05-030/1-06-05-031', '1-06-05-070': '1-06-05-070/1-06-05-071', '1-06-05-080': '1-06-05-080/1-06-05-081',
    '1-06-05-110': '1-06-05-110/1-06-05-111', '1-06-05-130': '1-06-05-130/1-06-05-131', '1-06-05-990': '1-06-05-990/1-06-05-991', '1-06-06-010': '1-06-06-010/1-06-06-011',
    '1-06-07-010': '1-06-07-010/1-06-07-011', '1-06-99-990': '1-06-99-990/1-06-99-991',
};
/* ══════════════════════════════════════════════════════════════
   PREVIEW REPORT — "Lapsing Schedule" of the PROPERTY RECORDS (Property Records tab), print for signature.
   The design of the old Property Records lapsing schedule (old_data_for_report/js/property-records.js → _printLapsingForSignature) as it is: Responsibility Area, Qty, Unit,
   Description, Location, JEV Reference/Date, Basis of the particular document, Date Acquired, Property Number, Unit Cost, Total book balance, Accum. Depreciation January 1,
   Depreciation for the year, Monthly Depr'n., Accumulated Depreciation, Book Value; grouped by responsibility area with a SUB-TOTAL, "Ending Book Balance*", the signatories.
   Lists the rows of the register (the filters apply): one page per category, or only the selected category.
═══════════════════════════════════════════════════════════════ */
async function prp_recLapsing() {
    const rows = prp_view;   // the rows of the register as filtered
    const cats = (prp_flt.cat ? PRP_ACCOUNTS.filter(a => a[0] === prp_flt.cat) : PRP_ACCOUNTS).filter(([code]) => rows.some(r => r.gl_code === code));
    if (!cats.length) { prp_toast('No property records found for the selected filters.', 'warning'); return; }
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { prp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Preparing the Lapsing Schedule…</p>');
    let titles = {};
    try { const j = await (await fetch(`${PRP_API}/account-titles?codes=${encodeURIComponent(cats.map(c => c[0]).join(','))}`, { credentials: 'same-origin', headers: prp_authHeaders() })).json(); titles = (j && j.data) || {}; } catch (e) { /* the short names are used */ }
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = prp_esc;
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; return raw ? new Date(raw + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) : ''; };
    const y = Number(prp_asOf.slice(0, 4));
    const asOfLabel = new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();   // the date the report is opened
    const annotatedHdr = (label, formula) => `<div style="height:100%;display:flex;flex-direction:column;"><div style="flex:1;display:flex;align-items:flex-end;justify-content:center;padding:3px 6px 2px;">${label}</div><div style="border-top:1px solid #000;padding:1px 6px;font-weight:400;text-align:center;">${formula}</div></div>`;
    const sig = prp_sigHtml();
    const KEYS = ['acq_cost', 'total_cost', 'accum_begin', 'depr_year', 'monthly_depr', 'accum_depr', 'book_value'];
    const sum = list => list.reduce((s, r) => { KEYS.forEach(k => { s[k] += Number(r[k] || 0); }); return s; }, Object.fromEntries(KEYS.map(k => [k, 0])));
    const totalCols = 14;
    const deprCells = s => `<td class="frp-amt">${money(s.accum_begin)}</td><td class="frp-amt">${money(s.depr_year)}</td><td class="frp-amt">${money(s.monthly_depr)}</td><td class="frp-amt">${money(s.accum_depr)}</td><td class="frp-amt">${money(s.book_value)}</td>`;
    const widths = [5, 23, 6, 8, 6, 7, 7, 6, 6, 6, 5, 5, 5, 5];   // fixed: the same columns on every page
    const pages = cats.map(([code, shortName], pi) => {
        const list = rows.filter(r => r.gl_code === code).sort((a, b) => String(a.rc_name || '').localeCompare(String(b.rc_name || ''), undefined, { numeric: true }));
        const groups = new Map();
        list.forEach(r => { const k = r.rc_name || 'N/A'; if (!groups.has(k)) groups.set(k, []); groups.get(k).push(r); });
        let rowsHtml = '';
        groups.forEach((items, rc) => {
            rowsHtml += `<tr class="frp-rc-row"><td>${esc(rc)}:</td>${'<td></td>'.repeat(totalCols - 1)}</tr><tr class="frp-rc-spacer">${'<td>&nbsp;</td>'.repeat(totalCols)}</tr>`;
            items.forEach(it => {
                const jev = ((it.jev_no || it.iar_number) ? `<div>${esc(it.jev_no || it.iar_number)}</div>` : '') + (it.jev_date ? `<div>${esc(fmtDate(it.jev_date))}</div>` : '') + (it.dv_no ? `<div>DV#${esc(it.dv_no)}</div>` : '') + (it.saved_po ? `<div>PO#${esc(String(it.saved_po).replace(/^PO-/i, ''))}</div>` : '');
                const locs = it.location ? `<div>${esc(it.location)}</div>` : (it.departments && it.departments.length ? it.departments : [it.department || '']).map(d => `<div>${esc(d || '')}</div>`).join('');
                const props = (it.property_nos && it.property_nos.length ? it.property_nos : [it.property_no || '']).map(p => `<div>${esc(p || '')}</div>`).join('');
                rowsHtml += `<tr><td></td>
                    <td style="white-space:normal;word-break:break-word;text-align:left;">${esc(it.description_full || it.description || '')}</td>
                    <td style="text-align:center;">${locs}</td><td style="text-align:center;">${jev}</td><td style="text-align:center;">${it.dv_no ? 'Disbursement<br>Voucher' : ''}</td>
                    <td style="text-align:center;">${esc(fmtDate(it.date_acquired))}</td><td style="text-align:center;">${props}</td>
                    <td class="frp-amt">${money(it.acq_cost)}</td><td class="frp-amt">${money(it.total_cost)}</td>${deprCells(it)}</tr>`;
            });
            const s = sum(items);
            rowsHtml += `<tr class="frp-sub-row"><td></td><td>SUB-TOTAL</td><td></td><td></td><td></td><td></td><td></td><td class="frp-amt">${money(s.acq_cost)}</td><td class="frp-amt">${money(s.total_cost)}</td>${deprCells(s)}</tr>`;
        });
        const tot = sum(list);
        return `<div class="frp-wrap frp-lapsing${pi < cats.length - 1 ? ' frp-pagebreak' : ''}">
            <div class="frp-title"><div>National Housing Authority</div><div>Lapsing Schedule - ${esc(titles[code] || shortName)}</div><div>${esc(PRP_UAC[code] || code)}</div><div>As of ${esc(asOfLabel)}*</div></div>
            <table class="frp-tbl frp-boxed"><colgroup>${widths.map(w => `<col style="width:${w}%">`).join('')}</colgroup><thead>
                <tr>
                    <th rowspan="2">Responsibility Area</th><th rowspan="2">Complete description of item</th>
                    <th rowspan="2">Location/<br>Department within<br>Responsibility<br>Area</th><th rowspan="2">JEV<br>Reference/Date **</th>
                    <th colspan="2" style="text-align:left;">Basis of the</th><th rowspan="2">PROPERTY<br>NUMBER</th><th rowspan="2">UNIT COST</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr('Total book balance', 'c = a + b')}</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr('Accum. Depreciation<br>January 1, ' + y, '&nbsp;')}</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr('Depreciation for<br>the year', 'e')}</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr("MONTHLY<br>DEPR'N.", '&nbsp;')}</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr('Accumulated<br>Depreciation', 'f = d + e')}</th>
                    <th rowspan="2" style="padding:0;height:34px;">${annotatedHdr('Book Value', 'c - f')}</th>
                </tr>
                <tr><th>Particular<br>document ***</th><th>Date<br>Acquired/Donated</th></tr>
            </thead>
            <tbody>${rowsHtml}</tbody>
            <tfoot><tr class="frp-rc-spacer">${'<td>&nbsp;</td>'.repeat(totalCols)}</tr>
                <tr class="frp-total-row"><td style="text-align:left;">Ending Book Balance*</td>${'<td></td>'.repeat(6)}<td class="frp-amt">${money(tot.acq_cost)}</td><td class="frp-amt">${money(tot.total_cost)}</td>${deprCells(tot)}</tr></tfoot>
            </table>${sig}</div>`;
    });
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Lapsing Schedule — Print for Signature</title><style>
        html, body { margin:0; padding:0; background:#fff; }
        .frp-print-toolbar { position:sticky;top:0;z-index:100;background:#0d47a1;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif; }
        .frp-print-hint { flex:1;font-size:.82rem;opacity:.9; }
        .frp-print-btn { padding:6px 16px;border:1px solid #fff;background:#fff;color:#0d47a1;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem; }
        .frp-print-btn:hover { background:#ffca28;color:#0d47a1;border-color:#ffca28; }
        .frp-print-btn.secondary { background:transparent;color:#fff; }
        @media print { .no-print { display:none !important; } .frp-pagebreak { page-break-after:always;break-after:page; } }
        @page { margin:0; size:landscape; }
        body { font-family:Arial,Helvetica,sans-serif;font-size:6pt;color:#000;background:#fff; }
        * { box-sizing:border-box; }
        .frp-wrap { width:100%;padding:10mm 12mm; }
        .frp-pagebreak { border-bottom:2px dashed #90caf9; }
        .frp-title { text-align:center;margin-bottom:10px; }
        .frp-title div { font-weight:700;font-size:6pt; }
        .frp-tbl { width:100%;border-collapse:collapse;font-size:6pt;table-layout:fixed; }
        .frp-tbl th, .frp-tbl td { padding:3px 6px;vertical-align:middle;overflow-wrap:anywhere;word-break:break-word; }
        .frp-tbl thead th { font-weight:700;text-align:center; }
        .frp-amt { text-align:right; }
        .frp-boxed th, .frp-boxed td { border:1px solid #000; }
        .frp-tbl td:last-child, .frp-tbl th:last-child { border-right:1px solid #0f2045 !important; }
        .frp-rc-row td { font-weight:700;text-align:left; }
        .frp-rc-spacer td { padding:1px 6px; }
        .frp-sub-row td { font-weight:700;border-bottom:2px solid #000 !important; }
        .frp-total-row td { font-weight:700; }
        .frp-lapsing .frp-total-row td { border-bottom:2px solid #000; }
        .rpt-sig-tbl { width:100%;border-collapse:collapse;margin-top:24px;table-layout:fixed; }
        .rpt-sig-tbl td { padding:3px 6px;font-size:6pt;vertical-align:top;text-align:center; }
        .rpt-sig-tbl tr:first-child td { font-weight:700;padding-top:20px; }
        .rpt-sig-tbl tr.rpt-sig-sign-row td { height:30px;vertical-align:bottom; }
        .rpt-sig-tbl input.rpt-sig-input { width:100%;padding:2px 4px;text-align:center;box-sizing:border-box;border:none;border-radius:3px;background:transparent;font-family:inherit;font-size:6pt;color:#000; }
        .rpt-sig-tbl input.rpt-sig-input:focus { outline:none;border-color:#0d47a1;background:#fff; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-name { font-weight:700;text-transform:uppercase; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-title { color:#374151; }
        @media print { .frp-pagebreak { border-bottom:none; } .rpt-sig-tbl input.rpt-sig-input { border:none !important;background:transparent !important;padding:0 !important; } body, .frp-title div, .frp-tbl, .rpt-sig-tbl td, .rpt-sig-tbl input.rpt-sig-input { font-size:4pt !important; } }
        </style></head><body>
            <div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>${cats.length > 1 ? cats.length + ' pages (one per category). ' : ''}The signatories are the ones entered before the report opened. Click Print (a blank name is left for the signatory to hand-write).</i></span>
                <button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>
            ${pages.join('')}
        </body></html>`);
    doc.close();
}
async function prp_donLapsing() {
    const match = prp_donMatch || (() => true);
    const all = prp_iar.filter(it => it.donated && match(it));
    // a selected category (a card or the Account Code filter) → that category only; none → one page per category (the ones that have donated assets)
    const cats = (prp_iarF.gl ? PRP_ACCOUNTS.filter(a => a[0] === prp_iarF.gl) : PRP_ACCOUNTS).filter(([code]) => all.some(it => prp_glOf(it.account_code) === code));
    if (!cats.length) { prp_toast('No donated assets found for the selected filters.', 'warning'); return; }
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { prp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Preparing the Lapsing Schedule…</p>');
    // the full titles of the accounts (the chart of accounts), e.g. "Information and Communication Technology Equipment"
    let titles = {};
    try { const j = await (await fetch(`${PRP_API}/account-titles?codes=${encodeURIComponent(cats.map(c => c[0]).join(','))}`, { credentials: 'same-origin', headers: prp_authHeaders() })).json(); titles = (j && j.data) || {}; } catch (e) { /* the short names are used */ }

    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = prp_esc, r2 = v => Math.round(v * 100) / 100;
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; return raw ? new Date(raw + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) : ''; };
    const y = Number(prp_asOf.slice(0, 4)), janPrev = (y - 1) + '-12-31';
    const asOfLabel = new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();   // the date the report is opened, e.g. DECEMBER 4, 2026
    const sig = prp_sigHtml();
    const sum = list => list.reduce((s, r) => ({ cost: s.cost + r.cost, begin: s.begin + r.begin, year: s.year + r.year, monthly: s.monthly + r.monthly, accum: s.accum + r.accum, book: s.book + r.book }), { cost: 0, begin: 0, year: 0, monthly: 0, accum: 0, book: 0 });
    const totalCols = 11;
    // the amount columns: Total book balance, Accumulated Depreciation, Book Value, Remarks (Fully Depreciated, italic)
    const amtCells = (s, remark) => `<td class="frp-amt">${money(s.cost)}</td><td class="frp-amt">${money(s.accum)}</td><td class="frp-amt">${money(s.book)}</td><td style="font-style:italic;">${remark || ''}</td>`;

    // one page per category
    const pages = cats.map(([code, shortName], pi) => {
        const items = all.filter(it => prp_glOf(it.account_code) === code).sort((a, b) => String(a.rc_name || '').localeCompare(String(b.rc_name || '')) || String(a.date_acquired).localeCompare(String(b.date_acquired)));
        const rows = items.map(it => {
            const cost = Number(it.amount || 0), d = prp_depr(it), begin = prp_accumAt(it, janPrev);
            return { it, cost, begin, year: r2(Math.max(0, d.accum - begin)), monthly: d.monthly, accum: d.accum, book: d.nbv, fully: d.fully };
        });
        const groups = new Map();
        rows.forEach(r => { const k = r.it.rc_name || 'N/A'; if (!groups.has(k)) groups.set(k, []); groups.get(k).push(r); });
        let rowsHtml = '';
        groups.forEach((list, rc) => {
            rowsHtml += `<tr class="frp-rc-row"><td>${esc(rc)}:</td>${'<td></td>'.repeat(totalCols - 1)}</tr><tr class="frp-rc-spacer">${'<td>&nbsp;</td>'.repeat(totalCols)}</tr>`;
            list.forEach(r => {
                const it = r.it;
                const full = it.desc_override ? esc(it.desc_override) : esc(it.description) + (it.serial_no ? '; ' + esc(it.serial_no) : '') + (it.property_no ? ' (PAR No. ' + esc(it.property_no) + ')' : '');
                rowsHtml += `<tr><td></td>
                    <td style="white-space:normal;word-break:break-word;text-align:left;">${full}</td>
                    <td style="text-align:center;">${esc(it.procured_by_dept || '')}${it.location ? `<div>${esc(it.location)}</div>` : ''}</td>
                    <td style="text-align:center;">${it.jev_no ? '<div>' + esc(it.jev_no) + '</div>' : ''}${it.jev_date ? '<div>' + esc(fmtDate(it.jev_date)) + '</div>' : ''}</td>
                    <td style="text-align:center;">${esc(it.property_no || '')}</td>
                    <td style="text-align:center;white-space:normal;word-break:break-word;width:90px;max-width:90px;">${esc((it.documents || []).join(', '))}</td>
                    <td style="text-align:center;">${esc(fmtDate(it.date_acquired))}</td>
                    ${amtCells(r, r.fully ? 'Fully Depreciated' : '')}</tr>`;
            });
            const s = sum(list);
            rowsHtml += `<tr class="frp-sub-row"><td></td><td>SUB-TOTAL</td><td></td><td></td><td></td><td></td><td></td>${amtCells(s)}</tr>`;
        });
        const tot = sum(rows);
        return `<div class="frp-wrap frp-lapsing${pi < cats.length - 1 ? ' frp-pagebreak' : ''}">
            <div class="frp-title"><div>National Housing Authority</div><div>Lapsing Schedule - ${esc(titles[code] || shortName)}</div><div>${esc(PRP_UAC[code] || code)}</div><div>As of ${esc(asOfLabel)}*</div></div>
            <table class="frp-tbl frp-boxed"><colgroup><col style="width:6%"><col style="width:24%"><col style="width:7%"><col style="width:9%"><col style="width:8%"><col style="width:8%"><col style="width:8%"><col style="width:8%"><col style="width:8%"><col style="width:8%"><col style="width:6%"></colgroup><thead>
                <tr>
                    <th rowspan="2">Responsibility Area</th><th rowspan="2">Complete description of item</th>
                    <th rowspan="2">Location/<br>Department within<br>Responsibility<br>Area</th><th rowspan="2">JEV<br>Reference/Date **</th><th rowspan="2">PROPERTY<br>NUMBER</th>
                    <th colspan="2" style="text-align:left;">Basis of the</th>
                    <th rowspan="2">Total book<br>balance</th><th rowspan="2">Accumulated<br>Depreciation</th><th rowspan="2">Book Value</th><th rowspan="2">Remarks ****</th>
                </tr>
                <tr><th>Particular<br>document ***</th><th>Date<br>Acquired/Donated</th></tr>
            </thead>
            <tbody>${rowsHtml}</tbody>
            <tfoot><tr class="frp-rc-spacer">${'<td>&nbsp;</td>'.repeat(totalCols)}</tr>
                <tr class="frp-total-row"><td style="text-align:left;">GRAND TOTAL</td>${'<td></td>'.repeat(6)}${amtCells(tot)}</tr></tfoot>
            </table>${sig}</div>`;
    });
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Lapsing Schedule — Print for Signature</title><style>
        html, body { margin:0; padding:0; background:#fff; }
        .frp-print-toolbar { position:sticky;top:0;z-index:100;background:#0d47a1;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif; }
        .frp-print-hint { flex:1;font-size:.82rem;opacity:.9; }
        .frp-print-btn { padding:6px 16px;border:1px solid #fff;background:#fff;color:#0d47a1;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem; }
        .frp-print-btn:hover { background:#ffca28;color:#0d47a1;border-color:#ffca28; }
        .frp-print-btn.secondary { background:transparent;color:#fff; }
        @media print { .no-print { display:none !important; } .frp-pagebreak { page-break-after:always;break-after:page; } }
        @page { margin:0; size:landscape; }
        body { font-family:Arial,Helvetica,sans-serif;font-size:6pt;color:#000;background:#fff; }
        * { box-sizing:border-box; }
        .frp-wrap { width:100%;padding:10mm 12mm; }
        .frp-pagebreak { border-bottom:2px dashed #90caf9; }
        .frp-title { text-align:center;margin-bottom:10px; }
        .frp-title div { font-weight:700;font-size:6pt; }
        .frp-tbl { width:100%;border-collapse:collapse;font-size:6pt;table-layout:fixed; }   /* the same column widths on every page; a long text wraps inside its column */
        .frp-tbl th, .frp-tbl td { padding:3px 6px;vertical-align:middle;overflow-wrap:anywhere;word-break:break-word; }
        .frp-tbl thead th { font-weight:700;text-align:center; }
        .frp-amt { text-align:right; }
        .frp-boxed th, .frp-boxed td { border:1px solid #000; }
        .frp-tbl td:last-child, .frp-tbl th:last-child { border-right:1px solid #0f2045 !important; }
        .frp-rc-row td { font-weight:700;text-align:left; }
        .frp-rc-spacer td { padding:1px 6px; }
        .frp-sub-row td { font-weight:700;border-bottom:2px solid #000 !important; }
        .frp-total-row td { font-weight:700; }
        .frp-lapsing .frp-total-row td { border-bottom:2px solid #000; }
        .rpt-sig-tbl { width:100%;border-collapse:collapse;margin-top:24px;table-layout:fixed; }
        .rpt-sig-tbl td { padding:3px 6px;font-size:6pt;vertical-align:top;text-align:center; }
        .rpt-sig-tbl tr:first-child td { font-weight:700;padding-top:20px; }
        .rpt-sig-tbl tr.rpt-sig-sign-row td { height:30px;vertical-align:bottom; }
        .rpt-sig-tbl input.rpt-sig-input { width:100%;padding:2px 4px;text-align:center;box-sizing:border-box;border:none;border-radius:3px;background:transparent;font-family:inherit;font-size:6pt;color:#000; }
        .rpt-sig-tbl input.rpt-sig-input:focus { outline:none;border-color:#0d47a1;background:#fff; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-name { font-weight:700;text-transform:uppercase; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-title { color:#374151; }
        @media print { .frp-pagebreak { border-bottom:none; } .rpt-sig-tbl input.rpt-sig-input { border:none !important;background:transparent !important;padding:0 !important; } body, .frp-title div, .frp-tbl, .rpt-sig-tbl td, .rpt-sig-tbl input.rpt-sig-input { font-size:4pt !important; } }
        </style></head><body>
            <div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>${cats.length > 1 ? cats.length + ' pages (one per category). ' : ''}The signatories are the ones entered before the report opened. Click Print (a blank name is left for the signatory to hand-write).</i></span>
                <button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>
            ${pages.join('')}
        </body></html>`);
    doc.close();
}
function prp_renderIar(keepPage) {
    if (keepPage !== true) prp_donPage = 1;   // a filter, a card or a tab: back to page 1
    prp_renderDonCats();
    // the list: one row per account (Account | Account Code | Amount) with an arrow that opens its items, like the delivery receipts of the IAR module
    // every property account is listed, with 0.00 when it has no item (an item posted to a sub-ledger counts under its GL account);
    // the filters narrow the items, and the Account Code filter narrows the accounts. While a center / search filter is on, accounts without a match are left out.
    const f = prp_iarF, narrowing = !!(f.rc || f.q) || prp_tab === 'donated';
    const match = it => (prp_tab === 'donated' ? !!it.donated : !it.donated) && (!f.gl || prp_glOf(it.account_code) === f.gl) && (!f.rc || it.rc_name === f.rc)
        && (!f.q || [it.rc_name, it.account_code, it.account_title, it.description, it.serial_no, it.property_no, it.po_number, it.iar_number].some(v => String(v || '').toLowerCase().includes(f.q)));
    const list = PRP_ACCOUNTS.filter(([code]) => !f.gl || code === f.gl).map(([code, title]) => {
        const items = prp_iar.map((it, i) => [it, i]).filter(([it]) => prp_glOf(it.account_code) === code && match(it));
        // total cost, accumulated depreciation and net book value (as of today) of the account's items
        const dep = items.map(([it]) => prp_depr(it));
        return [code, { title, items, total: items.reduce((s, [it]) => s + Number(it.amount || 0), 0),
            accum: dep.reduce((s, d) => s + d.accum, 0), nbv: dep.reduce((s, d) => s + d.nbv, 0) }];
    }).filter(([, g]) => !narrowing || g.items.length);
    prp_renderDonReg(match);   // the Donated Assets tab lists them as a register
    // amount cell: the peso sign at the left of the cell, the number at the right; only the FIRST account and the TOTAL show the sign
    const numFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const amtCell = (v, peso, bold) => `<td style="text-align:right;white-space:nowrap;${bold ? 'font-weight:700;' : ''}">${peso ? '<span class="prp-pl">₱</span>' : ''}${numFmt(v)}</td>`;
    // the cards (three to a row) — of the items in the list, as of today: depreciation of the current quarter and of the year to date,
    // accumulated depreciation, and the fully depreciated items (their number and acquisition cost)
    {
        const today = prp_asOf, y = Number(today.slice(0, 4)), q = Math.floor((Number(today.slice(5, 7)) - 1) / 3);
        const qPrev = prp_ymd(new Date(y, q * 3, 0)), yPrev = (y - 1) + '-12-31', r2 = v => Math.round(v * 100) / 100;
        const all = list.flatMap(([, g]) => g.items.map(([it]) => it));
        let quarterly = 0, ytd = 0, accum = 0, fullyN = 0;
        all.forEach(it => {
            const a = prp_accumAt(it, today), cost = Number(it.amount || 0);
            quarterly += a - prp_accumAt(it, qPrev);
            ytd       += a - prp_accumAt(it, yPrev);
            accum     += a;
            if (cost > 0 && a >= r2(cost * 0.9)) fullyN++;                             // the whole 90% is depreciated
        });
        const card = (cls, label, val, sub) => `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${label}</div><div class="nha-sc-val">${val}</div></div></div><p class="nha-kpi-sub">${sub}</p></div>`;
        $prp('prp-iar-kpis').innerHTML =
            card('nha-sc-navy',  'QUARTERLY DEPRECIATION', prp_money(r2(quarterly)), PRP_QUARTERS[q + 1][0] + ' Quarter (' + PRP_QUARTERS[q + 1][1] + ') ' + y + ', to date') +
            card('nha-sc-teal',  'YEAR-TO-DATE DEPRECIATION', prp_money(r2(ytd)), 'January 1 – ' + prp_asOfLabel()) +
            card('nha-sc-amber', 'ACCUMULATED DEPRECIATION', prp_money(r2(accum)), 'As of ' + prp_asOfLabel()) +
            card('nha-sc-green', 'FULLY DEPRECIATED', fullyN, 'Fully depreciated items only') +
            card('nha-sc-navy',  '# OF ITEMS', all.length, 'All the items listed') +
            card('nha-sc-teal',  'AMOUNT', prp_money(r2(all.reduce((s, it) => s + Number(it.amount || 0), 0))), 'Total amount (acquisition cost) of the items');
    }
    const grand = list.reduce((s, [, g]) => s + g.total, 0), grandAccum = list.reduce((s, [, g]) => s + g.accum, 0), grandNbv = list.reduce((s, [, g]) => s + g.nbv, 0);
    $prp('prp-iar-tbody').innerHTML = list.map(([code, g], idx) => {
        const has  = g.items.length > 0;
        const open = has && prp_iarOpen.has(code);
        // the whole account row opens / closes its items (the arrow only shows the state)
        return `<tr${has ? ` style="cursor:pointer;" onclick="prp_toggleIar('${prp_esc(code)}')" title="Click to ${open ? 'hide' : 'show'} the items"` : ''}>
            <td>${has ? `<button type="button" class="prp-v-toggle" aria-expanded="${open}" tabindex="-1">${open ? '&#9662;' : '&#9656;'}</button>` : ''}</td>
            <td style="font-weight:700;">${prp_dash(g.title)}</td>
            <td style="text-align:center;"><code class="nha-code">${prp_esc(code)}</code></td>
            ${amtCell(g.total, idx === 0, false)}
            <td style="text-align:center;"><code class="nha-code">${prp_esc((PRP_JEV_CFG[code] || {}).c || '')}</code></td>
            ${amtCell(g.accum, idx === 0, false)}
            ${amtCell(g.nbv, idx === 0, false)}
        </tr>` + (open ? `<tr class="prp-v-sub"><td colspan="7"><div class="prp-v-inner"><table class="prp-v-tbl">
            <thead><tr><th>Description - Item</th><th>Serial No.</th><th>Property No.</th><th>Responsibility Center</th><th>JEV Reference/Date **</th><th>Acq. Date</th><th style="text-align:right;">Acq. Cost</th><th style="text-align:right;">Residual<br>Value</th><th style="text-align:right;">Monthly<br>Depr'n.</th><th style="text-align:right;">Accumulated<br>Depreciation</th><th style="text-align:right;">Net Book Value<br>as of ${prp_asOfLabel()}</th><th>Remarks *****</th></tr></thead>
            <tbody>${g.items.map(([it, i]) => `<tr style="cursor:pointer;" onclick="prp_openIar(${i})" title="Click to see the details of this item">
                <td>${prp_dash(it.description)}</td><td>${prp_dash(it.serial_no)}</td><td>${prp_dash(it.property_no)}</td>
                <td>${prp_dash(it.rc_name)}</td>
                <td style="white-space:nowrap;"><div>${it.jev_no ? '<code class="nha-code">' + prp_esc(it.jev_no) + '</code>' : '—'}</div>
                    <div class="prp-sub">PO# ${prp_dash(it.po_number)}</div></td>
                <td style="white-space:nowrap;">${prp_date(it.date_acquired)}</td>
                <td style="text-align:right;white-space:nowrap;">${prp_money(it.amount)}</td>` + (d => `<td style="text-align:right;white-space:nowrap;">${prp_money(d.residual)}</td>
                <td style="text-align:right;white-space:nowrap;">${prp_money(d.monthly)}</td>
                <td style="text-align:right;white-space:nowrap;">${prp_money(d.accum)}</td>
                <td style="text-align:right;white-space:nowrap;">${prp_money(d.nbv)}</td>
                <td style="white-space:nowrap;">${d.fully ? '<em>Fully Depreciated</em>' : ''}</td></tr>`)(prp_depr(it))).join('')}</tbody></table></div></td></tr>` : '');
    }).join('') + (list.length ? `<tr style="background:var(--afims-surface-subtle, #F4F7FA);"><td></td><td style="font-weight:700;">TOTAL</td><td></td>${amtCell(grand, true, true)}<td></td>${amtCell(grandAccum, true, true)}${amtCell(grandNbv, true, true)}</tr>` : '');
    // the button reads "Collapse All" once every account with items is open
    const withItems = list.filter(([, g]) => g.items.length);
    const btn = $prp('prp-i-expand');
    btn.textContent = withItems.length && withItems.every(([c]) => prp_iarOpen.has(c)) ? 'Collapse All' : 'Expand All';
    btn.disabled = !withItems.length;
}
const prp_iarOpen = new Set();                                // the accounts whose items are shown
// Expand All / Collapse All: opens the items of every account in the list (that has items), or closes them all
function prp_expandAllIar() {
    const codes = [...document.querySelectorAll('#prp-iar-tbody tr[onclick]')].map(tr => (tr.getAttribute('onclick').match(/'([^']+)'/) || [])[1]).filter(Boolean);
    const allOpen = codes.length && codes.every(c => prp_iarOpen.has(c));
    codes.forEach(c => allOpen ? prp_iarOpen.delete(c) : prp_iarOpen.add(c));
    prp_renderIar();
}
function prp_toggleIar(code) { prp_iarOpen.has(code) ? prp_iarOpen.delete(code) : prp_iarOpen.add(code); prp_renderIar(); }

/* ONE details window for every item of the lists — an item of the IAR module, a donated asset, an item saved from the PIS: the item, its source (Purchase Order / Donation), the responsibility center and department, the cost and the depreciation */
function prp_details(d) {
    const row  = (k, v) => `<div class="prp-md-row"><div class="prp-md-k">${k}</div><div class="prp-md-v">${v}</div></div>`;
    const card = (title, inner) => `<div class="prp-md-card"><h4 class="prp-md-card-title">${title}</h4>${inner}</div>`;
    const num  = v => `<span class="prp-md-num">${prp_money(v)}</span>`;
    const code = v => `<span class="prp-md-code">${prp_dash(v)}</span>`;
    $prp('prp-md-title').firstElementChild.textContent = d.title;
    $prp('prp-md-ref').textContent = d.ref || '';
    $prp('prp-md-status').innerHTML = d.status;
    $prp('prp-modal-body').innerHTML =
        card(d.kind,
            row('Description', prp_dash(d.description)) +
            row('Category', prp_dash(d.category) + (d.gl ? ` <span class="prp-md-muted">(${prp_esc(d.gl)})</span>` : '')) +
            row('Serial No.', prp_dash(d.serial)) +
            row('Property Number', code(d.property_no))) +
        card(d.srcTitle, d.src) +
        card('Responsibility Center &amp; Department',
            row('Responsibility Center', prp_dash(d.rc) + (d.rcSub ? `<div class="prp-md-sub">${prp_esc(d.rcSub)}</div>` : '')) +
            row(d.deptLabel, d.dept)) +
        (d.extra || '') +
        card('Cost &amp; Depreciation',
            row('Total Book Balance', num(d.cost)) +
            row('Estimated Useful Life', prp_esc(d.life) + ' years') +
            row('Salvage / Residual Value', num(d.salvage)) +
            row('Accumulated Depreciation, January 1, ' + new Date().getFullYear(), num(d.begin)) +
            row('Depreciation for the Year', num(d.year)) +
            row("Monthly Depr'n.", num(d.monthly)) +
            row('Accumulated Depreciation', num(d.accum)) +
            row('Book Value', num(d.book)) +
            row('Remarks', d.remarks ? prp_esc(d.remarks) : '<span class="prp-md-muted">—</span>'));
    $prp('prp-overlay').classList.add('open');
}
/* an item of the IAR module or a donated asset (prp_iar): its row of the register carries the depreciation */
function prp_iarDetails(i, donated) {
    const it = prp_iar[i];
    if (!it) return;
    const r = prp_iarRow(it, i), row = (k, v) => `<div class="prp-md-row"><div class="prp-md-k">${k}</div><div class="prp-md-v">${v}</div></div>`;
    const code = v => `<span class="prp-md-code">${prp_dash(v)}</span>`;
    const full = it.desc_override || (donated ? '1 ' : '') + (it.description || '') + (it.serial_no ? '; ' + it.serial_no : '') + (it.property_no ? ' (PAR No. ' + it.property_no + ')' : '');
    const docs = (it.documents && it.documents.length ? it.documents : ['Deed of Donation']).map((n, k) => `<a href="#" class="prp-doc" onclick="prp_openDeed(${it.donation_id}, ${k});return false;">${prp_esc(n)}</a>`).join('<br>');
    const jev = (it.jev_no ? code(it.jev_no) : '<span class="prp-md-muted">—</span>') + (it.jev_date ? ' · ' + prp_date(it.jev_date) : '');
    prp_details({
        title: donated ? 'Donated Asset Details' : 'Item Details', ref: donated ? it.po_number : (it.iar_number || it.po_number), status: prp_badge('SERVICEABLE'),
        kind: donated ? 'Donated Asset' : 'Property Record', description: full, category: it.category || it.account_title, gl: it.account_code, serial: it.serial_no, property_no: it.property_no,
        srcTitle: donated ? 'Donation' : 'Purchase Order',
        src: donated
            ? row('Donation Number', code(it.po_number)) + row('Date Acquired / Donated', prp_date(it.date_acquired)) + row('Donor Department', prp_dash(it.department)) + row('Particular Document', docs) + row('JEV Reference / Date', jev)
            : row('IAR Number', it.iar_number ? code(it.iar_number) : '<span class="prp-md-muted">—</span>') + row('PO Number', code(it.po_number)) + row('Delivery Receipt', prp_dash(it.dr_number)) + row('Date Acquired', prp_date(it.date_acquired)) + row('JEV Reference / Date', jev) + row('Disbursement Voucher', prp_dash(it.dv_no)),
        rc: it.rc_name, deptLabel: donated ? 'Department' : 'Location/Department within Responsibility Area',
        dept: donated ? prp_dash(it.procured_by_dept) : prp_dash(it.location || it.procured_by_dept),
        cost: r.total_cost, life: r.life_years, salvage: r.salvage, begin: r.accum_begin, year: r.depr_year, monthly: r.monthly_depr, accum: r.accum_depr, book: r.book_value, remarks: r.remarks,
    });
}
function prp_openIar(i) { prp_iarDetails(i, false); }
function prp_viewDon(i) { prp_iarDetails(i, true); }

/* details of an item saved from the PIS (read-only): the same window; a row of several units also lists them */
function prp_open(i) {
    const it = prp_items[i];
    if (!it) return;
    const row  = (k, v) => `<div class="prp-md-row"><div class="prp-md-k">${k}</div><div class="prp-md-v">${v}</div></div>`;
    const card = (title, inner) => `<div class="prp-md-card"><h4 class="prp-md-card-title">${title}</h4>${inner}</div>`;
    const units = it.units || [];
    const units_html = units.length > 1 ? card('Units (' + units.length + ')',
        `<div class="prp-md-tblwrap"><table class="prp-md-tbl"><thead><tr><th>PAR No. (Property No.)</th><th>Department</th><th>Serial No.</th><th>Model No.</th><th style="text-align:right;">Cost</th><th>Status</th></tr></thead><tbody>` +
        units.map(u => `<tr><td><span class="prp-md-code">${prp_dash(u.property_no)}</span></td><td>${prp_dash(u.department)}</td><td>${prp_dash(u.serial_no)}</td><td>${prp_dash(u.model_no)}</td><td class="amt">${prp_money(u.cost)}</td><td>${prp_badge(u.status, u.status_label)}</td></tr>`).join('') +
        `</tbody><tfoot><tr><td colspan="4">Total</td><td class="amt">${prp_money(it.acq_cost)}</td><td></td></tr></tfoot></table></div>`) : '';
    const code = v => `<span class="prp-md-code">${prp_dash(v)}</span>`;
    prp_details({
        title: 'Property Record Details', ref: it.iar_number || it.saved_po, status: (it.statuses || [it.status]).map(c => prp_badge(c, (units.find(u => u.status === c) || {}).status_label || it.status_label)).join(' '),
        kind: 'Property Record', description: it.description_full, category: it.category, gl: it.gl_code, serial: (units.map(u => u.serial_no).filter(Boolean).join(', ')), property_no: it.property_no,
        srcTitle: 'Purchase Order',
        src: row('IAR Number', it.iar_number ? code(it.iar_number) : '<span class="prp-md-muted">—</span>') + row('PO Number', code(it.po_no || it.saved_po)) + row('Date Acquired', prp_date(it.date_acquired)),
        rc: it.rc_name, rcSub: it.rc_center_code, deptLabel: 'Location/Department within Responsibility Area',
        dept: prp_dash(it.location || it.district) + (it.department ? ' (' + prp_esc(it.department) + ')' : ''),
        extra: units_html,
        cost: it.total_cost, life: it.life_years, salvage: it.salvage, begin: it.accum_begin, year: it.depr_year, monthly: it.monthly_depr, accum: it.accum_depr, book: it.book_value, remarks: it.remarks,
    });
}

/* Actions dropdown of a row (fixed position, so the table's scrolling never clips it) */
function prp_toggleMenu(btn) {
    const drop = btn.closest('.prp-menu').querySelector('.prp-menu-drop');
    const isOpen = drop.classList.contains('open');
    prp_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function prp_closeMenus() {
    document.querySelectorAll('.prp-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.prp-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.prp-menu')) prp_closeMenus(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') prp_closeMenus(); });
document.addEventListener('scroll', prp_closeMenus, true);

/* ══════════════ SEARCH PIS → SELECT → SAVE ══════════════ */
function prp_resetSearch() {
    $prp('prp-po').value = '';
    prp_found = null; prp_sel = new Set();
    prp_hideAddErr();
    $prp('prp-search-result').style.display = 'none';
    $prp('prp-search-empty').style.display = '';
    $prp('prp-po').focus();
}

async function prp_search(po) {
    po = String(po || '').trim();
    prp_hideAddErr();
    if (!po) { prp_showAddErr('Enter a PO number to search.'); return; }
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${PRP_API}/search?po_number=${encodeURIComponent(po)}`, { credentials: 'same-origin', headers: prp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to search the Property Inventory System.');
        prp_found = json.data;
        prp_sel = new Set();
        prp_renderSearch(po);
    } catch (e) {
        prp_showAddErr(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function prp_renderSearch(typed) {
    const d = prp_found;
    if (!d.items.length) {
        $prp('prp-search-result').style.display = 'none';
        $prp('prp-search-empty').style.display = '';
        const hid = d.hidden_by_status || 0;
        $prp('prp-search-empty').innerHTML = `<div class="prp-empty"><strong>No items found</strong>
            PO <b>${prp_esc(typed)}</b> has no PAR items with status Issued, Returned or Donation in the Property Inventory System.
            ${hid ? `<br>(${hid} item${hid === 1 ? '' : 's'} of this PO ${hid === 1 ? 'has' : 'have'} another status and ${hid === 1 ? 'is' : 'are'} not offered.)` : ''}</div>`;
        return;
    }
    $prp('prp-search-empty').style.display = 'none';
    $prp('prp-search-result').style.display = '';

    // the PO strip: PO number, date and the ONE responsibility center (and how it was found)
    const rc = d.rc;
    $prp('prp-po-strip').innerHTML = `
        <div><div class="k">IAR Number</div><div class="v">${prp_esc(d.iar_number)}</div></div>
        <div><div class="k">PO Number</div><div class="v">${prp_esc(d.po_number)}</div></div>
        <div><div class="k">Responsibility Center</div><div class="v">${rc
            ? prp_esc(rc.rc_name) + ' <span class="prp-sub" style="font-weight:600;">(' + prp_esc(rc.rc_code) + ')</span>'
            : '<span class="rc-none">No responsibility center could be matched</span>'}</div></div>`;

    $prp('prp-s-found').textContent = d.items.filter(it => it.is_property).length;
    $prp('prp-s-cost').textContent  = prp_money(d.summary.total_cost);
    $prp('prp-s-saved').textContent = d.saved_count;

    const note = $prp('prp-hidden-note');
    const msgs = [];
    if (d.hidden_by_status > 0) {
        const n = d.hidden_by_status;
        msgs.push(n + ' other item' + (n === 1 ? '' : 's') + ' of this PO ha' + (n === 1 ? 's' : 've') + ' a dropped status (Disposed, Destroyed, Donation or Transfer) and ' + (n === 1 ? 'is' : 'are') + ' not offered.');
    }
    note.style.display = msgs.length ? '' : 'none';
    note.innerHTML = msgs.map(prp_esc).join('<br>');
    prp_renderSearchRows();
    prp_updateSel();
}

function prp_renderSearchRows() {
    $prp('prp-s-tbody').innerHTML = prp_found.items.map((it, i) => {
        const specs = prp_specs(it);
        const lock = it.saved || !it.is_property;
        return `<tr class="${lock ? 'prp-saved-row' : ''}" style="${lock ? '' : 'cursor:pointer;'}" ${lock ? '' : `onclick="prp_toggle(${i}, event)"`}>
            <td style="vertical-align:top;"><input type="checkbox" class="prp-chk" ${lock ? 'disabled' : ''} ${prp_sel.has(it.inv_id) ? 'checked' : ''} onclick="event.stopPropagation();prp_toggle(${i}, event, true)"></td>
            <td style="vertical-align:top;"><code class="nha-code">${prp_dash(it.property_no)}</code></td>
            <td style="vertical-align:top;"><div style="font-weight:600;">${prp_dash(it.description)}</div>${specs ? `<div class="prp-sub">${prp_esc(specs)}</div>` : ''}</td>
            <td style="vertical-align:top;"><div>${prp_dash(it.category)}</div><div class="prp-sub">${prp_esc(it.gl_code)}${it.sub_category ? ' · ' + prp_esc(it.sub_category) : ''}</div></td>
            <td style="vertical-align:top;">${prp_dash(it.unit)}</td>
            <td style="vertical-align:top;white-space:nowrap;">${prp_date(it.date_acquired)}</td>
            <td style="vertical-align:top;" class="prp-money"><strong>${prp_money(it.cost)}</strong></td>
            <td style="vertical-align:top;"><div style="font-weight:700;">${prp_dash(it.location || it.district)}</div><div class="prp-sub">${prp_esc(it.department)}</div></td>
            <td style="vertical-align:top;">${prp_badge(it.status, it.status_label)}</td>
            <td style="vertical-align:top;">${it.saved ? '<span class="nha-bdg nha-bdg-green">Saved</span>' : (!it.is_property ? '<span class="nha-bdg" style="color:#B45309;background:#FEF3C7;white-space:normal;" title="PIS TYPENO ' + prp_esc(it.type_no) + '">Not a property record</span>' : '—')}</td>
        </tr>`;
    }).join('');
}

function prp_toggle(i, ev, fromCheckbox) {
    const it = prp_found.items[i];
    if (!it || it.saved || !it.is_property) return;
    if (fromCheckbox) { ev.target.checked ? prp_sel.add(it.inv_id) : prp_sel.delete(it.inv_id); }
    else { prp_sel.has(it.inv_id) ? prp_sel.delete(it.inv_id) : prp_sel.add(it.inv_id); prp_renderSearchRows(); }
    prp_updateSel();
}

function prp_updateSel() {
    const items = prp_found ? prp_found.items : [];
    const picked = items.filter(it => prp_sel.has(it.inv_id));
    const open = items.filter(it => !it.saved && it.is_property);
    $prp('prp-s-sel').textContent     = picked.length;
    $prp('prp-s-selcost').textContent = prp_money(picked.reduce((t, it) => t + Number(it.cost || 0), 0));
    $prp('prp-sb-count').textContent  = picked.length;
    $prp('prp-save').disabled         = picked.length === 0;
    const all = $prp('prp-chk-all');
    all.checked = open.length > 0 && picked.length === open.length;
    all.disabled = open.length === 0;
}

async function prp_save() {
    if (!prp_found || !prp_sel.size) return;
    const po  = prp_found.po_number;
    const ids = [...prp_sel];
    const btn = $prp('prp-save');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(PRP_API + '/save', {
            method: 'POST', credentials: 'same-origin',
            headers: prp_authHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ po_number: po, inv_ids: ids }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save the property records.');
        prp_toast(json.message || 'Saved.', 'success');
        // saved: close the window, clear the search (the next "Add from PIS" starts empty) and show the new rows in the list
        prp_closeAdd();
        prp_found = null; prp_sel = new Set();
        $prp('prp-po').value = '';
        $prp('prp-search-result').style.display = 'none';
        $prp('prp-search-empty').style.display = '';
        prp_loadSaved();
    } catch (e) {
        prp_showAddErr(e.message);
        prp_updateSel();
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── start ────────────────────────────────────────────────── */
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', prp_start);
} else {
    prp_start();
}
/* ══════════════════════════════════════════════════════════════
   DEPRECIATION ENTRIES   prefix: prp_dp / prp_dep   (GET /property-record/depreciation-entries · depreciation-proforma · depreciation-schedule, POST depreciation-submit)
   Like the Fixed Assets page: ONE depreciation JEV per CATEGORY and QUARTER — Debit the Depreciation expense, Credit the Accumulated Depreciation. The amount is worked out on the server from ALL
   the items of the category: the IAR items, the items saved from the PIS and the donated assets (their JEV approved / posted). The tab lists the submitted ones (Schedule, View).
═══════════════════════════════════════════════════════════════ */
const PRP_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
let prp_depRows = [], prp_dpPf = null, prp_dpViewJev = null;
const prp_dpGet = async url => (await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: prp_authHeaders() })).json();
const prp_dpSubmittedMsg = c => 'Submitted as Journal Entry Voucher <strong>' + prp_esc(c.jev_no) + '</strong>' + (c.jev_status ? ' (' + prp_esc(String(c.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';

async function prp_depLoad() {
    window.PagePreloader?.show();
    try {
        const json = await prp_dpGet(`${PRP_API}/depreciation-entries`);
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        prp_depRows = json.data || [];
        $prp('prp-dep-tbody').innerHTML = prp_depRows.length ? prp_depRows.map((r, i) => `<tr>
            <td style="white-space:nowrap;font-weight:600;text-align:center;">${prp_esc(r.period)}</td>
            <td style="white-space:nowrap;font-weight:600;text-align:center;color:var(--afims-primary, #0035A9);">${prp_dash(r.jev_no)}</td>
            <td style="white-space:nowrap;text-align:center;">${prp_dash(r.jev_date)}</td>
            <td style="min-width:320px;white-space:normal;">${prp_dash(r.particulars)}</td>
            <td style="white-space:nowrap;text-align:center;">${r.jev_status ? `<span class="prp-jst${['APPROVED', 'POSTED'].includes(r.jev_status) ? '' : ' pend'}">${prp_esc(PRP_JEV_STATUS[r.jev_status] || r.jev_status)}</span>` : '—'}</td>
            <td style="white-space:nowrap;text-align:center;"><button type="button" class="nha-btn nha-btn-secondary" style="font-size:12px;margin-right:6px;" onclick="prp_sigAsk(() => prp_depSchedule(${i}))" title="The Depreciation Schedule of this entry">Schedule</button><button type="button" class="nha-btn nha-btn-secondary" style="font-size:12px;" onclick="prp_dpOpenEntry(${i})">View</button></td></tr>`).join('')
            : '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No depreciation JEV has been submitted yet. Use Create JEV.</span></div></td></tr>';
        $prp('prp-dep-count').textContent = prp_depRows.length;
        $prp('prp-dep-count-s').textContent = prp_depRows.length === 1 ? 'y' : 'ies';
    } catch (e) {
        $prp('prp-dep-tbody').innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${prp_esc(e.message)}</span></div></td></tr>`;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Print JEV → the print preview of this page (the same as the old depreciation pro-forma): the rows as shown, the Particulars as typed; a created JEV prints with its number and date */
async function prp_dpPrintJev(office, date, particulars, lines, jevNo) {
    prp_pvPayload = { office, jev_date: date, particulars, lines, ...(jevNo ? { jev_number: jevNo } : {}) };
    $prp('prp-pv-overlay').classList.add('open');
    $prp('prp-pv-frame').style.display = 'none';
    $prp('prp-pv-msg').style.display = ''; $prp('prp-pv-msg').textContent = 'Loading preview…';
    $prp('prp-pv-pdf').disabled = true;
    try {
        const res  = await fetch(prp_pvUrl(), { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ...prp_pvPayload, format: 'html' }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The preview could not be loaded.');
        const frame = $prp('prp-pv-frame');
        frame.srcdoc = json.html; frame.style.display = ''; $prp('prp-pv-msg').style.display = 'none';
        $prp('prp-pv-pdf').disabled = false;
    } catch (e) { $prp('prp-pv-msg').textContent = e.message; }
}

/* Create JEV: choose the category, the year and the quarter; the Book is chosen in the card; the particulars and the Debit / Credit accounts are those of the category */
function prp_dpDefaultQuarter() {
    const n = new Date(), y = n.getFullYear(), m = n.getMonth() + 1;
    const q = Math.floor((m - 1) / 3) + 1;                       // the quarter we are in: its entry can be created from its last month
    return (m % 3 === 0) ? [y, q] : (q === 1 ? [y - 1, 4] : [y, q - 1]);
}
function prp_dpOpen() {
    $prp('prp-dp-year').value = new Date().getFullYear();
    $prp('prp-dq-overlay').classList.add('open');
}
/* the quarter was chosen: the pro-forma of that category, year and quarter */
function prp_dpPickQuarter(q) {
    const year = parseInt($prp('prp-dp-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { prp_toast('Enter a valid year (2000 – 2100).', 'warning'); $prp('prp-dp-year').focus(); return; }
    $prp('prp-dq-overlay').classList.remove('open');
    $prp('prp-dp-overlay').classList.add('open');
    prp_dpLoad(year, q);
}
/* Create JEV window: LEFT = the reference (the quarterly depreciation of each category), RIGHT = the pro-forma JEV (Book, Particulars, entries); the account (category) and the amount of every entry can be changed */
let prp_dpRows = [];
let prp_dpSch = null, prp_zoom = 100;
/* the schedule of the left side, all the categories or only the chosen one */
function prp_dpSchDoc(gl) {
    const sc = prp_dpSch;
    if (!sc) return '';
    const items = (sc.data || []).filter(x => !gl || x.gl === gl), cats = (sc.categories || []).filter(c => !gl || c.account === gl);
    return prp_quarterlySrcdoc(items, cats, sc.meta || {});
}
const prp_dpFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const prp_dpNum = v => { const n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; };
function prp_dpAcctOptions(sel) {
    const ac = (prp_dpPf && prp_dpPf.accounts) || [];
    const grp = (label, side) => '<optgroup label="' + label + '">' + ac.filter(x => x.side === side).map(x => '<option value="' + prp_esc(x.code) + '"' + (x.code === sel ? ' selected' : '') + '>' + prp_esc(x.code + ' - ' + x.title) + '</option>').join('') + '</optgroup>';
    return '<option value="">Select the account</option>' + grp('Depreciation expense (Debit)', 'debit') + grp('Accumulated depreciation (Credit)', 'credit');
}
function prp_dpRowsDraw() {
    const d = prp_dpPf, c = d.created;
    const box = $prp('prp-dp-rows');
    if (c) {
        box.innerHTML = prp_dpRows.map(r => '<div class="prp-jev-row"><div><input type="text" class="nha-filter-input" style="width:100%;" value="' + prp_esc(r.label) + '" readonly tabindex="-1"></div><div class="prp-jev-amt"><input type="text" class="nha-filter-input" style="text-align:right;" value="' + (r.debit ? prp_dpFmt(r.debit) : '') + '" readonly tabindex="-1"></div><div class="prp-jev-amt"><input type="text" class="nha-filter-input" style="text-align:right;" value="' + (r.credit ? prp_dpFmt(r.credit) : '') + '" readonly tabindex="-1"></div><div></div></div>').join('');
    } else {
        box.innerHTML = prp_dpRows.map((r, i) => '<div class="prp-jev-row" data-i="' + i + '"><div><input type="text" class="nha-filter-input prp-dp-acct" style="width:100%;" placeholder="Search the account (code or name)"></div>'
            + '<div><input type="text" inputmode="decimal" class="nha-filter-input prp-jev-num prp-dp-deb" placeholder="0.00" value="' + (r.debit ? prp_dpFmt(r.debit) : '') + '"></div>'
            + '<div><input type="text" inputmode="decimal" class="nha-filter-input prp-jev-num prp-dp-crd" placeholder="0.00" value="' + (r.credit ? prp_dpFmt(r.credit) : '') + '"></div>'
            + '<div><button type="button" class="prp-jev-del prp-dp-del" title="Remove the row">&times;</button></div></div>').join('');
    }
    if (!c) prp_dpBindAcct();
    prp_dpTotals();
}
function prp_dpSyncRow(row, r) {
    row.querySelector('.prp-dp-deb').value = r.debit ? prp_dpFmt(r.debit) : '';
    row.querySelector('.prp-dp-crd').value = r.credit ? prp_dpFmt(r.credit) : '';
    prp_dpTotals();
}
/* the account of every row is searchable: type the code or the name, click a match */
function prp_dpBindAcct() {
    document.querySelectorAll('.nha-ss-dropdown[data-own="prp-dp"]').forEach(x => x.remove());
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    const opts = ((prp_dpPf && prp_dpPf.accounts) || []).map(x => ({ value: x.code, label: x.title }));
    document.querySelectorAll('#prp-dp-rows .prp-dp-acct').forEach(inp => {
        const i = Number(inp.closest('.prp-jev-row').dataset.i);
        const show = () => { const a = opts.find(x => x.value === prp_dpRows[i].code); inp.value = a ? a.value + ' - ' + a.label : ''; };
        nhaSearchableSelect(inp, opts, o => { if (o) { prp_dpRows[i].code = o.value; } show(); });
        inp.addEventListener('focus', () => { inp.value = ''; inp.dispatchEvent(new Event('input')); });
        inp.addEventListener('blur', show);
        show();
    });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.dataset.own = 'prp-dp'; });
}
function prp_dpTotals() {
    const totD = prp_dpRows.reduce((x, r) => x + (r.debit || 0), 0), totC = prp_dpRows.reduce((x, r) => x + (r.credit || 0), 0);
    $prp('prp-dp-td').textContent = prp_dpFmt(totD); $prp('prp-dp-tc').textContent = prp_dpFmt(totC);
    const bal = $prp('prp-dp-bal');
    if (!bal) return;
    const diff = Math.round((totD - totC) * 100) / 100;
    bal.textContent = diff === 0 ? (totD > 0 ? 'Balanced' : '') : 'Out of balance by ₱' + prp_dpFmt(Math.abs(diff)) + ' (' + (diff > 0 ? 'Debit' : 'Credit') + ' is higher)';
    bal.style.color = diff === 0 ? '#166534' : '#B91C1C';
}
function prp_dpEntries() {
    const ac = Object.fromEntries(((prp_dpPf && prp_dpPf.accounts) || []).map(x => [x.code, x.title]));
    return prp_dpRows.filter(r => r.code || r.debit || r.credit).map(r => ({ account_code: r.code, account_title: ac[r.code] || r.code, debit: r.debit || 0, credit: r.credit || 0 }));
}
async function prp_dpLoad(year, quarter) {
    $prp('prp-dp-body').innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
    try {
        const [json, sch] = await Promise.all([prp_dpGet(`${PRP_API}/depreciation-proforma?year=${year}&quarter=${quarter}`), prp_dpGet(`${PRP_API}/depreciation-schedule?year=${year}&quarter=${quarter}`).catch(() => null)]);
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        prp_dpPf = json.data;
        prp_dpSch = sch && sch.success ? sch : null;
        const schDoc = prp_dpSch ? prp_dpSchDoc('') : '';
        const d = prp_dpPf, c = d.created;
        const note = c ? '' : d.amount <= 0 ? 'There is no depreciation to record for ' + prp_esc(d.period) + ' — no property record is depreciating in that quarter.'
            : !d.can_create ? 'The depreciation of ' + prp_esc(d.period) + ' can be created from the last month of the quarter.' : '';
        prp_dpRows = c ? (c.lines || []).map(l => ({ label: l.account_code + ' - ' + (l.account_title || ''), code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
            : (d.lines || []).map(l => ({ code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }));
        const ref = d.reference || [], refTot = ref.reduce((x, r) => x + (Number(r.amount) || 0), 0);
        const rst = 'font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E);margin-bottom:10px;';
        const refRows = ref.map(r => `<tr><td><div style="font-weight:600;">${prp_esc(r.name)}</div><div style="font-family:'IBM Plex Mono',monospace;font-size:11px;color:var(--afims-text-muted, #62657E);">${prp_esc(r.account)}</div></td><td style="text-align:right;white-space:nowrap;${Number(r.amount) > 0 ? 'font-weight:600;' : 'color:var(--afims-text-muted, #62657E);'}">${prp_money(r.amount)}</td></tr>`).join('');
        const bookOpts = (d.books || []).map(b => `<option value="${prp_esc(b.value)}"${c ? (String(b.value) === String(c.book_id) ? ' selected' : '') : (b.label === 'Main Office' ? ' selected' : '')}>${prp_esc(b.label)}</option>`).join('');
        const addRow = c ? '' : `<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;"><button type="button" class="nha-btn nha-btn-secondary" id="prp-dp-add" style="font-size:12px;">+ Add row</button><span id="prp-dp-bal" style="font-size:12px;font-weight:600;"></span></div>`;
        $prp('prp-dp-body').innerHTML = `
            <div id="prp-dp-msg" class="${c ? 'prp-ok' : 'prp-err'}" style="${c || note ? 'display:block;' : 'display:none;'}margin-bottom:12px;${c ? 'padding:10px 12px;border-radius:8px;background:#ECF8F0;border:1px solid #B6DEC2;color:#166534;font-size:13px;' : ''}">${c ? prp_dpSubmittedMsg(c) : note}</div>
            <div class="prp-dpg">
              <div class="prp-dpg-l"><div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;"><div style="${rst}margin:0;">Depreciation Schedule — ${prp_esc(d.period)}</div>${schDoc ? '<div class="prp-zoom"><button type="button" id="prp-zoom-out" title="Zoom out">&minus;</button><button type="button" id="prp-zoom-val" title="Reset to 100%">100%</button><button type="button" id="prp-zoom-in" title="Zoom in">+</button></div>' : ''}</div>
                ${schDoc ? `<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;"><label class="nha-filter-label" style="margin:0;white-space:nowrap;">Category</label><select id="prp-dp-cat" class="nha-filter-select" style="flex:1;min-width:0;"><option value="">All categories — ${prp_money(refTot)}</option>${ref.map(r => `<option value="${prp_esc(r.account)}">${prp_esc(r.account + ' - ' + r.name)} — ${prp_money(r.amount)}</option>`).join('')}</select></div>` : ''}
                ${schDoc ? '<iframe id="prp-dp-sch" class="prp-dp-sch" title="Depreciation Schedule"></iframe>' : '<div style="padding:20px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:12px;">No property record is depreciating in this quarter.</div>'}
                <div style="margin-top:8px;font-size:11px;color:var(--afims-text-muted, #62657E);">The property records and the donated assets (approved / posted). The entries on the right can be changed.</div></div>
              <div class="prp-dpg-r"><div style="${rst}">Pro-forma JEV</div>
                <div class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Book <span style="color:#DC3545;">*</span></label>
                    <select id="prp-dp-book" class="nha-filter-select"${c ? ' disabled' : ''}><option value="">Select the book</option>${bookOpts}</select></div>
                <div class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Particulars <span style="font-weight:400;">(optional)</span></label>
                    <textarea id="prp-dp-part" class="nha-filter-input" rows="2" style="width:100%;height:auto;padding:8px 10px;"${c ? ' readonly' : ''}>${prp_esc(c ? c.particulars : d.particulars)}</textarea></div>
                <div class="prp-jev">
                    <div class="prp-jev-row prp-jev-head"><div>Account Code - Account Name</div><div style="text-align:center;">Debit (₱)</div><div style="text-align:center;">Credit (₱)</div><div></div></div>
                    <div id="prp-dp-rows"></div>
                    <div class="prp-jev-row prp-jev-total"><div style="text-align:right;">TOTAL</div><div class="prp-jev-amt">₱ <b id="prp-dp-td">0.00</b></div><div class="prp-jev-amt">₱ <b id="prp-dp-tc">0.00</b></div><div></div></div>
                </div>
                ${addRow}
                <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;">
                    <button type="button" class="nha-btn nha-btn-secondary" id="prp-dp-print" style="font-size:12px;">Print JEV</button>
                    <button type="button" class="nha-btn nha-btn-primary" id="prp-dp-save" style="font-size:12px;"${d.can_create ? '' : ' disabled'}${c ? ' hidden' : ''}>Submit</button>
                </div></div>
            </div>`;
        if (schDoc) {
            const fr = $prp('prp-dp-sch');
            prp_zoom = 100;
            const apply = () => { $prp('prp-zoom-val').textContent = prp_zoom + '%'; try { fr.contentDocument.body.style.zoom = prp_zoom / 100; } catch (e) { /* not ready */ } };
            fr.addEventListener('load', () => {
                apply();
                fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); prp_zoom = Math.min(250, Math.max(40, prp_zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false });
            });
            fr.srcdoc = schDoc;
            $prp('prp-zoom-out').addEventListener('click', () => { prp_zoom = Math.max(40, prp_zoom - 10); apply(); });
            $prp('prp-zoom-in').addEventListener('click', () => { prp_zoom = Math.min(250, prp_zoom + 10); apply(); });
            $prp('prp-zoom-val').addEventListener('click', () => { prp_zoom = 100; apply(); });
            $prp('prp-dp-cat').addEventListener('change', e => { const doc = prp_dpSchDoc(e.target.value); $prp('prp-dp-sch').srcdoc = doc || '<p style="font-family:Arial;padding:16px;font-size:12px;">No item of this category is depreciating in this quarter.</p>'; });
        }
        prp_dpRowsDraw();
        $prp('prp-dp-print').addEventListener('click', prp_dpPrint);
        $prp('prp-dp-save').addEventListener('click', prp_dpSubmit);
        if (!c) {
            const box = $prp('prp-dp-rows');
            const idx = e => Number(e.target.closest('.prp-jev-row').dataset.i);
            box.addEventListener('change', e => {
                const i = idx(e), r = prp_dpRows[i];
                if (e.target.classList.contains('prp-dp-acct')) return;
                if (e.target.classList.contains('prp-dp-deb')) { r.debit = prp_dpNum(e.target.value); if (r.debit) { r.credit = 0; } }
                if (e.target.classList.contains('prp-dp-crd')) { r.credit = prp_dpNum(e.target.value); if (r.credit) { r.debit = 0; } }
                prp_dpSyncRow(e.target.closest('.prp-jev-row'), r);
            });
            box.addEventListener('input', e => {
                const i = idx(e), r = prp_dpRows[i];
                if (e.target.classList.contains('prp-dp-deb')) { r.debit = prp_dpNum(e.target.value); prp_dpTotals(); }
                if (e.target.classList.contains('prp-dp-crd')) { r.credit = prp_dpNum(e.target.value); prp_dpTotals(); }
            });
            box.addEventListener('click', e => { if (e.target.closest('.prp-dp-del')) { prp_dpRows.splice(idx(e), 1); prp_dpRowsDraw(); } });
            $prp('prp-dp-add').addEventListener('click', () => { prp_dpRows.push({ code: '', debit: 0, credit: 0 }); prp_dpRowsDraw(); });
        }
    } catch (e) {
        prp_dpPf = null;
        $prp('prp-dp-body').innerHTML = `<div class="prp-err" style="display:block;">${prp_esc(e.message)}</div>`;
    }
}
function prp_dpPrint() {
    const d = prp_dpPf;
    if (!d) return;
    const part = String(($prp('prp-dp-part') || {}).value || d.particulars).trim(), b = $prp('prp-dp-book'), office = b && b.value ? b.options[b.selectedIndex].text : '';
    const lines = d.created && d.created.lines && d.created.lines.length
        ? d.created.lines.map(l => ({ account_code: l.account_code, account_title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
        : prp_dpEntries();
    const qEnd = new Date(d.year, d.quarter * 3, 0), date = d.created && d.created.jev_date ? d.created.jev_date : prp_ymd(qEnd < new Date() ? qEnd : new Date());
    prp_dpPrintJev(office, date, part, lines, d.created ? d.created.jev_no : '');
}
async function prp_dpSubmit() {
    const d = prp_dpPf, msg = $prp('prp-dp-msg'), btn = $prp('prp-dp-save'), book = $prp('prp-dp-book').value;
    const fail = t => { msg.className = 'prp-err'; msg.style.cssText = 'display:block;margin-bottom:12px;'; msg.textContent = t; msg.scrollIntoView({ block: 'nearest' }); };
    if (!book) { fail('Select the Book of Accounts.'); return; }
    const entries = prp_dpEntries();
    if (entries.some(e => !e.account_code)) { fail('Choose the account of every row.'); return; }
    if (entries.some(e => (e.debit > 0) === (e.credit > 0))) { fail('Every row needs either a Debit or a Credit amount.'); return; }
    const td = entries.reduce((x, e) => x + e.debit, 0), tc = entries.reduce((x, e) => x + e.credit, 0);
    if (!(td > 0) || Math.abs(td - tc) > 0.004) { fail('Debit and Credit must be equal and greater than zero.'); return; }
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${PRP_API}/depreciation-submit`, { method: 'POST', credentials: 'same-origin', headers: prp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ year: d.year, quarter: d.quarter, book_id: book, particulars: $prp('prp-dp-part').value.trim(), entries: entries.map(e => ({ account_code: e.account_code, debit: e.debit, credit: e.credit })) }) });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors && json.errors.length ? json.errors.join(' ') : '') || json.message || 'Failed to create the JEV.');
        if (prp_tab === 'dep') prp_depLoad();
        await prp_dpLoad(d.year, d.quarter);   // redrawn read-only from the saved JEV
    } catch (e) {
        fail(e.message);
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}
/* View: the SUBMITTED pro-forma of the entry — the same window as Create JEV (its book, particulars and entries, read-only, with the "Submitted as Journal Entry Voucher" message and Print JEV) */
function prp_dpOpenEntry(i) {
    const r = prp_depRows[i];
    if (!r) return;
    $prp('prp-dp-overlay').classList.add('open');
    prp_dpLoad(r.year, r.quarter);
}
/* (the old plain View window, no longer used) */
async function prp_dpView(i) {
    const r = prp_depRows[i];
    if (!r || !r.jev_id) return;
    window.PagePreloader?.show();
    try {
        const json = await prp_dpGet(PRP_API.replace(/\/property-record$/, '') + '/voucher/journal-entry/' + encodeURIComponent(r.jev_id));
        if (!json.success) throw new Error(json.message || 'Failed to load the Journal Entry Voucher.');
        const j = json.data, m = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        prp_dpViewJev = j;
        const kv = (k, v) => `<div><div style="font-size:11px;font-weight:600;text-transform:uppercase;color:var(--afims-text-muted, #62657E);">${k}</div><div style="font-size:13px;margin-top:2px;">${v}</div></div>`;
        const lines = (j.lines || []).map(l => `<tr><td style="white-space:nowrap;">${prp_dash(l.account_code)}</td><td>${prp_dash(l.account_title)}</td><td style="text-align:right;white-space:nowrap;">${Number(l.debit) ? m(l.debit) : ''}</td><td style="text-align:right;white-space:nowrap;">${Number(l.credit) ? m(l.credit) : ''}</td></tr>`).join('');
        $prp('prp-dv-title').textContent = 'Depreciation Entry — ' + (j.jev_no || '');
        $prp('prp-dv-body').innerHTML = `
            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 24px;margin-bottom:12px;">
                ${kv('JEV No.', prp_dash(j.jev_no))}${kv('Approval', prp_dash(PRP_JEV_STATUS[j.jev_status] || j.jev_status))}
                ${kv('Book of Accounts', prp_dash(j.book_name))}${kv('Date', prp_dash(String(j.jev_date || '').split('T')[0]))}
                ${kv('Period', prp_esc(r.period))}
                <div style="grid-column:1 / -1;">${kv('Particulars', prp_dash(j.particulars))}</div>
            </div>
            <div class="nha-tbl-scroll"><table class="nha-tbl"><thead><tr><th>Account Code</th><th>Account Title</th><th style="text-align:right;">Debit (₱)</th><th style="text-align:right;">Credit (₱)</th></tr></thead>
                <tbody>${lines || '<tr><td colspan="4">No lines.</td></tr>'}</tbody>
                <tfoot><tr><td colspan="2" style="text-align:right;font-weight:700;">Total</td><td style="text-align:right;font-weight:700;">${m(j.total_debit)}</td><td style="text-align:right;font-weight:700;">${m(j.total_credit)}</td></tr></tfoot></table></div>
            <div style="text-align:right;margin-top:12px;"><button type="button" class="nha-btn nha-btn-secondary" style="font-size:12px;" id="prp-dv-print">Print JEV</button></div>`;
        $prp('prp-dv-print').addEventListener('click', () => {
            const jj = prp_dpViewJev;
            prp_dpPrintJev(jj.book_name || '', String(jj.jev_date || '').split('T')[0], String(jj.particulars || '').trim(),
                (jj.lines || []).map(l => ({ account_code: l.account_code, account_title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 })), jj.jev_no);
        });
        $prp('prp-dv-overlay').classList.add('open');
    } catch (e) {
        prp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Schedule: the Quarterly Depreciation Schedule of the entry's category and quarter (the layout of the Fixed Assets one) — every item of the category: the IAR items, the PIS items and the donated assets */
async function prp_depSchedule(i) {
    const r = prp_depRows[i];
    if (!r) return;
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { prp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading schedule…</p>');
    try {
        const json = await prp_dpGet(`${PRP_API}/depreciation-schedule?year=${r.year}&quarter=${r.quarter}`);
        if (!json.success) throw new Error(json.message || 'Failed to load the schedule.');
        prp_printQuarterlyAll(win, json.data || [], json.categories || [], json.meta);
    } catch (e) {
        win.close();
        prp_toast(e.message, 'error');
    }
}
/* The Depreciation Schedule of a quarter — the format of the OLD Property Records quarterly depreciation (old_data_for_report/js/property-records.js → _printQuarterlyDepreciationForSignature):
   National Housing Authority / DEPRECIATION SCHEDULE / PROPERTY, PLANT, AND EQUIPMENT / AS OF {quarter end}; grouped category → sub category → items → TOTAL … → TOTAL {category}; GRAND TOTAL PPE. */
const PRP_QD_CSS = `
        html, body { margin:0; padding:0; background:#fff; }
        .frp-print-toolbar { position:sticky;top:0;z-index:100;background:#0d47a1;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif; }
        .frp-print-hint { flex:1;font-size:.82rem;opacity:.9; }
        .frp-print-btn { padding:6px 16px;border:1px solid #fff;background:#fff;color:#0d47a1;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem; }
        .frp-print-btn:hover { background:#ffca28;color:#0d47a1;border-color:#ffca28; }
        .frp-print-btn.secondary { background:transparent;color:#fff; }
        @media print { .no-print { display:none !important; } }
        @page { margin:0; size:landscape; }
        body { font-family:Arial,Helvetica,sans-serif;font-size:6pt;color:#000;background:#fff; }
        * { box-sizing:border-box; }
        .frp-wrap { width:100%;padding:10mm 12mm; }
        .frp-title { text-align:center;margin-bottom:10px; }
        .frp-title div { font-weight:700;font-size:6pt; }
        .frp-tbl { width:100%;border-collapse:collapse;font-size:6pt; }
        .frp-tbl th, .frp-tbl td { padding:3px 6px;vertical-align:middle; }
        .frp-tbl thead th { font-weight:700;text-align:center; }
        .frp-amt { text-align:right; }
        .frp-boxed th, .frp-boxed td { border:1px solid #000; }
        .frp-tbl td:last-child, .frp-tbl th:last-child { border-right:1px solid #0f2045 !important; }
        .frp-rc-row td { font-weight:700;text-align:left; }
        .frp-rc-spacer td { padding:1px 6px; }
        .frp-rc-spacer-noborder td, .frp-tbl .frp-rc-spacer-noborder td:last-child { border:none !important; }
        .frp-sub-row td { font-weight:700;border-bottom:2px solid #000 !important; }
        .frp-total-row td { font-weight:700; }
        .frp-lapsing .frp-total-row td { border-bottom:2px solid #000; }
        .frp-grand-total-row .frp-grand-amt, .frp-tbl .frp-grand-total-row .frp-grand-amt:last-child { border-top:1px solid #000 !important;border-bottom:3px double #000 !important;border-left:none !important;border-right:none !important; }
        .frp-grand-total-row .frp-grand-blank, .frp-tbl .frp-grand-total-row .frp-grand-blank:last-child { border:none !important; }
        .frp-cat-total-row .frp-cat-total-amt, .frp-tbl .frp-cat-total-row .frp-cat-total-amt:last-child { border-bottom:3px double #000 !important;border-left:none !important;border-right:none !important; }
        .frp-cat-total-row .frp-grand-blank, .frp-tbl .frp-cat-total-row .frp-grand-blank:last-child { border-top:1px solid #000 !important;border-bottom:3px double #000 !important;border-left:none !important;border-right:none !important; }
        .frp-cat-total-row + .frp-rc-spacer-noborder td { border-top:none !important; }
        .rpt-sig-tbl { width:100%;border-collapse:collapse;margin-top:24px;table-layout:fixed; }
        .rpt-sig-tbl td { padding:3px 6px;font-size:6pt;vertical-align:top;text-align:center; }
        .rpt-sig-tbl tr:first-child td { font-weight:700;padding-top:20px; }
        .rpt-sig-tbl tr.rpt-sig-sign-row td { height:30px;vertical-align:bottom; }
        .rpt-sig-tbl input.rpt-sig-input { width:100%;padding:2px 4px;text-align:center;box-sizing:border-box;border:none;border-radius:3px;background:transparent;font-family:inherit;font-size:6pt;color:#000; }
        .rpt-sig-tbl input.rpt-sig-input:focus { outline:none;border-color:#0d47a1;background:#fff; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-name { font-weight:700;text-transform:uppercase; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-title { color:#374151; }
        @media print { .rpt-sig-tbl input.rpt-sig-input { border:none !important;background:transparent !important;padding:0 !important; } body, .frp-title div, .frp-tbl, .rpt-sig-tbl td, .rpt-sig-tbl input.rpt-sig-input { font-size:4pt !important; } }
        `;
function prp_quarterlyBuild(items, categories, meta, withSig) {
    const q = meta.quarter, year = meta.year, esc = prp_esc, r2 = v => Math.round(v * 100) / 100;
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; return raw ? new Date(raw + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : ''; };
    const MON = ['JAN.', 'FEB.', 'MAR.', 'APR.', 'MAY', 'JUN.', 'JUL.', 'AUG.', 'SEP.', 'OCT.', 'NOV.', 'DEC.'];
    const lab = d => MON[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear();                                     // DEC. 31, 2026
    const qEnd = new Date(year, q * 3, 0), prior = q === 1 ? new Date(year - 1, 11, 31) : new Date(year, (q - 1) * 3, 0), yearPrev = new Date(year - 1, 11, 31);
    const asOf = qEnd.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();      // DECEMBER 31, 2026
    const qDeprLabel = PRP_QUARTERS[q][0].toUpperCase() + " QTR DEPR'N (" + MON[(q - 1) * 3] + ' - ' + MON[q * 3 - 1] + ' ' + year + ')';
    const qDeprHdr = esc(qDeprLabel).replace(/^(.*? QTR) (DEPR&#39;N \(.*? - )(.*)$/, '$1<br>$2<br>$3').replace(/^(.*? QTR) (DEPR'N \(.*? - )(.*)$/, '$1<br>$2<br>$3');
    // months used up to a date: the register's rule (depreciation starts the month AFTER the acquisition); accumulated = monthly × months, capped at the depreciable cost
    const monthsTo = (acq, to) => Math.max(0, (to.getFullYear() - acq.getFullYear()) * 12 + (to.getMonth() - acq.getMonth()));
    const KEYS = ['cost', 'accPrior', 'accEnd', 'carry', 'res', 'monthly', 'qdep', 'nbv'];
    const rows = [];
    items.forEach(x => {
        const acq = new Date(String(x.date).split('T')[0] + 'T00:00:00'), cost = Number(x.cost || 0), life = Number(x.life_months || 0);
        if (!life || isNaN(acq) || cost <= 0) return;
        const base = r2(cost * 0.9), monthly = r2(base / life);
        const accAt = d => Math.min(base, r2(monthly * monthsTo(acq, d)));
        const aEnd = accAt(qEnd), aStart = accAt(prior);
        rows.push({ gl: x.gl, description: x.description + (x.property_no ? ' (PAR No. ' + x.property_no + ')' : ''), end_user: x.end_user || '', acq: x.date,
            cost, accPrior: accAt(yearPrev), accEnd: aEnd, carry: r2(cost - aStart), res: r2(cost * 0.1), monthly, qdep: r2(aEnd - aStart), nbv: r2(cost - aEnd) });
    });
    if (!rows.length) return null;
    const sums = list => Object.fromEntries(KEYS.map(k => [k, list.reduce((a, r) => a + r[k], 0)]));
    const amtCells = (s, cls) => KEYS.map(k => `<td class="frp-amt${cls ? ' ' + cls : ''}">${money(s[k])}</td>`).join('');
    const spacer = noBorder => `<tr class="frp-rc-spacer${noBorder ? ' frp-rc-spacer-noborder' : ''}">${'<td>&nbsp;</td>'.repeat(11)}</tr>`;
    let body = '';
    categories.forEach(c => {
        const list = rows.filter(r => r.gl === c.account);
        if (!list.length) return;
        const full = (c.account + ' - ' + c.name).toUpperCase();
        body += `<tr class="frp-rc-row"><td colspan="11" style="font-size:8pt;">${esc(full)}</td></tr>` + spacer(false);
        list.forEach(r => {   // no sub category: the items follow the category header
            body += `<tr><td style="white-space:normal;word-break:break-word;">${esc(r.description)}</td><td style="text-align:center;">${esc(r.end_user)}</td><td style="text-align:center;">${esc(fmtDate(r.acq))}</td>${amtCells(r)}</tr>`;
        });
        body += `<tr class="frp-total-row frp-cat-total-row"><td class="frp-grand-blank" colspan="3" style="text-align:left;">TOTAL ${esc(c.name.toUpperCase())}</td>${amtCells(sums(list), 'frp-cat-total-amt')}</tr>` + spacer(true);
    });
    const tot = sums(rows);
    const sig = withSig ? prp_sigHtml() : '';
    const html = `<div class="frp-wrap frp-lapsing">
        <div class="frp-title"><div>National Housing Authority</div><div>DEPRECIATION SCHEDULE</div><div>${esc(meta.subject || 'PROPERTY, PLANT, AND EQUIPMENT')}</div><div>AS OF ${esc(asOf)}</div></div>
        <table class="frp-tbl frp-boxed" style="table-layout:fixed;"><thead><tr>
            <th style="width:16%;">DESCRIPTION</th><th>END-USER</th><th>ACQ-DATE</th><th>ACQ. COST</th>
            <th>ACCUM.<br>DEPR'N AS OF<br>${esc(lab(yearPrev))}</th><th>ACCUM. DEPR'N<br>AS OF ${esc(lab(qEnd))}</th><th>CARRYING<br>AMOUNT AS OF<br>${esc(lab(prior))}</th>
            <th>RESIDUAL<br>VALUE</th><th>MONTHLY<br>DEPR'N.</th><th>${qDeprHdr}</th><th>NET BOOK<br>VALUE AS OF<br>${esc(lab(qEnd))}</th></tr></thead>
        <tbody>${body}</tbody>
        <tfoot><tr class="frp-total-row frp-grand-total-row"><td class="frp-grand-blank" colspan="3" style="text-align:center;">GRAND TOTAL PPE</td>${amtCells(tot, 'frp-grand-amt')}</tr></tfoot></table>
        ${sig}</div>`;
    return html;
}
/* the report in its own window, for printing */
function prp_printQuarterlyAll(win, items, categories, meta) {
    const html = prp_quarterlyBuild(items, categories, meta, true);
    if (!html) { win.close(); prp_toast('No property records in the ' + PRP_QUARTERS[meta.quarter][0] + ' quarter ' + meta.year + '.', 'warning'); return; }
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Depreciation Schedule — Print for Signature</title><style>' + PRP_QD_CSS + '</style></head><body><div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>The signatories are the ones entered before the report opened. Click Print (a blank name is left for the signatory to hand-write).</i></span><button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>' + html + '</body></html>');
    doc.close();
}
/* the same schedule shown on the LEFT of the Create JEV window (an isolated frame; readable sizes on screen) */
function prp_quarterlySrcdoc(items, categories, meta) {
    const html = prp_quarterlyBuild(items, categories, meta, false);
    if (!html) return '';
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + PRP_QD_CSS + ' body, .frp-tbl, .frp-title div { font-size:8pt !important; } .frp-wrap { padding:6px 8px !important; } .frp-tbl { min-width:900px; }</style></head><body>' + html + '</body></html>';
}
/* ══════════════════════════════════════════════════════════════
   REPORT — "List of Fully Depreciated" property, plant and equipment (beside the Lapsing Schedule), print for signature.
   ALL the items together — the property records (PIS, IAR module) and the donated assets — grouped by category (Account Code - Account Name): Description, ACQ. DATE,
   ACQ. COST, ACCU. DEPR'N., NET BOOK VALUE, END-USER, and the Total of each category. An item is fully depreciated when its whole 90% is depreciated (the Remarks of the registers).
═══════════════════════════════════════════════════════════════ */
async function prp_fullyDepr() {
    const rows = [...prp_pis.filter(r => r.remarks === 'Fully Depreciated').map(r => ({ gl: r.gl_code, description: r.description_full || r.description, date: r.date_acquired, cost: Number(r.total_cost || 0), accum: Number(r.accum_depr || 0), nbv: Number(r.book_value || 0), end_user: r.department || '' })),
        ...prp_iar.map((it, i) => [it, prp_iarRow(it, i)]).filter(([, r]) => r.remarks === 'Fully Depreciated').map(([it, r]) => ({ gl: r.gl_code, description: r.description_full || r.description, date: r.date_acquired, cost: Number(r.total_cost || 0), accum: Number(r.accum_depr || 0), nbv: Number(r.book_value || 0), end_user: it.donated ? (it.procured_by_dept || '') : (it.procured_by_dept || '') }))];
    if (!rows.length) { prp_toast('No fully depreciated item found.', 'warning'); return; }
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { prp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Preparing the report…</p>');
    const cats = PRP_ACCOUNTS.filter(([code]) => rows.some(r => r.gl === code));
    let titles = {};
    try { const j = await (await fetch(`${PRP_API}/account-titles?codes=${encodeURIComponent(cats.map(c => c[0]).join(','))}`, { credentials: 'same-origin', headers: prp_authHeaders() })).json(); titles = (j && j.data) || {}; } catch (e) { /* the short names are used */ }
    const esc = prp_esc, money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; return /^\d{4}-\d{2}/.test(raw) ? raw.slice(5, 7) + '.' + raw.slice(0, 4) : raw; };   // 11.2012
    const asOf = new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();
    const sum = list => ({ cost: list.reduce((a, r) => a + r.cost, 0), accum: list.reduce((a, r) => a + r.accum, 0), nbv: list.reduce((a, r) => a + r.nbv, 0) });
    const sig = prp_sigHtml();
    // ONE PAGE PER CATEGORY: its header (Account Code - Account Name), the items, TOTAL {category}; the donated assets and the others of the category are together
    const pages = cats.map(([code, shortName], pi) => {
        const list = rows.filter(r => r.gl === code).sort((a, b) => String(a.date).localeCompare(String(b.date)));
        const name = (titles[code] || shortName).toUpperCase(), t = sum(list);
        const lines = list.map(r => `<tr><td style="white-space:normal;word-break:break-word;text-align:left;">${esc(r.description)}</td><td style="text-align:center;white-space:nowrap;">${esc(fmtDate(r.date))}</td><td class="frp-amt">${money(r.cost)}</td><td class="frp-amt">${money(r.accum)}</td><td class="frp-amt">${money(r.nbv)}</td><td style="text-align:center;white-space:normal;">${esc(r.end_user)}</td></tr>`).join('');
        return `<div class="frp-wrap frp-lapsing frp-fd${pi < cats.length - 1 ? ' frp-pagebreak' : ''}">
        <div class="frp-title"><div>National Housing Authority</div><div>LIST OF FULLY DEPRECIATED</div><div>PROPERTY, PLANT, AND EQUIPMENT</div><div>AS OF ${esc(asOf)}</div></div>
        <div style="font-weight:700;font-size:8pt;margin:6px 0 4px;">${esc(code + '  - ' + name)}</div>
        <table class="frp-tbl frp-boxed" style="table-layout:fixed;"><colgroup><col style="width:40%"><col style="width:10%"><col style="width:13%"><col style="width:13%"><col style="width:13%"><col style="width:11%"></colgroup>
        <thead><tr><th>DESCRIPTION</th><th>ACQ. DATE</th><th>ACQ. COST</th><th>ACCU. DEPR'N.</th><th>NET BOOK VALUE</th><th>END-USER</th></tr></thead>
        <tbody>${lines}
        <tr class="frp-total-row frp-cat-total-row"><td class="frp-grand-blank" style="text-align:center;">TOTAL ${esc(name)}</td><td class="frp-grand-blank"></td><td class="frp-amt frp-cat-total-amt">${money(t.cost)}</td><td class="frp-amt frp-cat-total-amt">${money(t.accum)}</td><td class="frp-amt frp-cat-total-amt">${money(t.nbv)}</td><td class="frp-grand-blank"></td></tr></tbody></table>
        ${sig}</div>`;
    });
    const html = pages.join('');
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>List of Fully Depreciated — Print for Signature</title><style>' + PRP_QD_CSS + '@media print { .no-print { display:none !important; } .frp-pagebreak { page-break-after:always;break-after:page; } } .frp-pagebreak { border-bottom:2px dashed #90caf9; } @media print { .frp-pagebreak { border-bottom:none; } } .frp-fd .frp-cat-total-row .frp-grand-blank, .frp-fd.frp-lapsing .frp-cat-total-row .frp-grand-blank:last-child { border:none !important; } .frp-fd .frp-cat-total-row .frp-cat-total-amt { border-top:1px solid #000 !important; border-bottom:3px double #000 !important; border-left:none !important; border-right:none !important; }</style></head><body><div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>' + pages.length + ' page' + (pages.length === 1 ? '' : 's') + ' (one per category). The signatories are the ones entered before the report opened. Click Print (a blank name is left for the signatory to hand-write).</i></span><button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>' + html + '</body></html>');
    doc.close();
}
/* Quarterly Depreciation report (beside the Lapsing Schedule): the Year + the quarter, then the Depreciation Schedule of the quarter — mode 'all' = the property records with the donated assets, 'donated' = the donated assets only */
let prp_qdMode = 'all';
/* Signatories of the reports: asked first; Prepared by = the signed-in user (name + position) */
const PRP_ME = <?php echo json_encode($_prp_me, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
let prp_sig = null, prp_sigNext = null;
function prp_sigAsk(next) {
    const d = prp_sig || [{ n: PRP_ME.name, p: PRP_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    d.forEach((x, i) => { $prp('prp-sig-n' + i).value = x.n; $prp('prp-sig-p' + i).value = x.p; });
    prp_sigNext = next;
    $prp('prp-sig-overlay').classList.add('open');
}
function prp_sigOk() {
    const d = [0, 1, 2].map(i => ({ n: $prp('prp-sig-n' + i).value.trim(), p: $prp('prp-sig-p' + i).value.trim() }));
    // the names are optional: a report opens without them (the signatories then hand-write on the printed copy)
    prp_sig = d;
    $prp('prp-sig-overlay').classList.remove('open');
    const fn = prp_sigNext; prp_sigNext = null;
    if (fn) fn();
}
function prp_sigHtml() {
    const d = prp_sig || [{ n: '', p: '' }, { n: '', p: '' }, { n: '', p: '' }];
    const e = prp_esc;
    const row = (cls, ph, key) => '<tr>' + d.map(x => '<td><input type="text" class="rpt-sig-input ' + cls + '" readonly tabindex="-1" value="' + e(x[key]) + '"></td>').join('') + '</tr>';
    return '<table class="rpt-sig-tbl"><tr><td>PREPARED BY:</td><td>REVIEWED BY:</td><td>CERTIFIED CORRECT:</td></tr><tr class="rpt-sig-sign-row"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>' + row('rpt-sig-name', 'Name', 'n') + row('rpt-sig-title', 'Position/Title', 'p') + '</table>';
}
function prp_qdOpen(mode) {
    prp_qdMode = mode;
    $prp('prp-qd-year').value = new Date().getFullYear();
    $prp('prp-qd-overlay').classList.add('open');
}
async function prp_qdRun(q) {
    const year = parseInt($prp('prp-qd-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { prp_toast('Enter a valid year (2000 – 2100).', 'warning'); $prp('prp-qd-year').focus(); return; }
    $prp('prp-qd-overlay').classList.remove('open');
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { prp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading schedule…</p>');
    try {
        const json = await prp_dpGet(`${PRP_API}/depreciation-schedule?year=${year}&quarter=${q}`);
        if (!json.success) throw new Error(json.message || 'Failed to load the schedule.');
        const donated = prp_qdMode === 'donated';
        prp_printQuarterlyAll(win, (json.data || []).filter(x => !donated || x.donated), json.categories || [], { ...json.meta, subject: donated ? 'PROPERTY, PLANT, AND EQUIPMENT - DONATED ASSETS' : '' });
    } catch (e) {
        win.close();
        prp_toast(e.message, 'error');
    }
}
function prp_dpBind() {
    $prp('prp-rec-qdep').addEventListener('click', () => prp_sigAsk(() => prp_qdOpen('all')));
    $prp('prp-don-qdep').addEventListener('click', () => prp_sigAsk(() => prp_qdOpen('donated')));
    $prp('prp-ed-save').addEventListener('click', prp_editSave);
    ['prp-ed-close', 'prp-ed-cancel'].forEach(id => $prp(id).addEventListener('click', () => $prp('prp-ed-overlay').classList.remove('open')));
    $prp('prp-sig-ok').addEventListener('click', prp_sigOk);
    $prp('prp-sig-cancel').addEventListener('click', () => $prp('prp-sig-overlay').classList.remove('open'));
    $prp('prp-sig-close').addEventListener('click', () => $prp('prp-sig-overlay').classList.remove('open'));
    $prp('prp-qd-close').addEventListener('click', () => $prp('prp-qd-overlay').classList.remove('open'));
    $prp('prp-qd-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-qd-overlay')) $prp('prp-qd-overlay').classList.remove('open'); });
    $prp('prp-qd-picker').addEventListener('click', e => { const b = e.target.closest('.prp-qtr-opt'); if (b) prp_qdRun(Number(b.dataset.qtr)); });
    ['prp-dp-close', 'prp-dp-close2'].forEach(id => $prp(id).addEventListener('click', () => $prp('prp-dp-overlay').classList.remove('open')));
    $prp('prp-dp-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-dp-overlay')) $prp('prp-dp-overlay').classList.remove('open'); });
    $prp('prp-dq-close').addEventListener('click', () => $prp('prp-dq-overlay').classList.remove('open'));
    $prp('prp-dq-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-dq-overlay')) $prp('prp-dq-overlay').classList.remove('open'); });
    $prp('prp-dq-picker').addEventListener('click', e => { const b = e.target.closest('.prp-qtr-opt'); if (b) prp_dpPickQuarter(Number(b.dataset.qtr)); });
    $prp('prp-dv-close').addEventListener('click', () => $prp('prp-dv-overlay').classList.remove('open'));
    $prp('prp-dv-overlay').addEventListener('mousedown', e => { if (e.target === $prp('prp-dv-overlay')) $prp('prp-dv-overlay').classList.remove('open'); });
}
function prp_start() {
    $prp('prp-yr').textContent = new Date().getFullYear();
    prp_syncTab();
    if (prp_tab === 'dep') prp_depLoad();
    prp_bind();
    prp_loadSaved();
    prp_bindIar();
    prp_bindPf();
    prp_dpBind();
    prp_loadIar();
}
</script>
