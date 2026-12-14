<?php

namespace PHPMaker2024\FIMS;

$_brv_form_api = Config('API.FIMS_URL');
$user_id = CurrentUserID();

// Who is filing: the current user's office. uac.users gives only the user's rc_id, LEFT JOINed to fims.responsibility_code for the RC
// itself. The Financial Management Department (FMD: rc_code 35-074-0000000-032, rc_id 013 in this data, a Department) is not an
// originating office with budgets of its own — it files revisions / realignments for ANY office's approved budget, so for FMD the
// budget line pickers list every originating unit (no office restriction); everyone else only gets their own office's (the API scopes
// that). FMD is recognised by its rc_code, NOT its rc_id (the id's format differs between datasets: "013" vs "RC-013") — mirrors
// GlobalService::CENTRAL_REVIEW_RC_CODE, which the API checks again server-side before it honours central=1. A user whose office can't be
// found (no users row — e.g. the built-in administrator —, no rc_id, or a failed lookup) is not FMD: never an error, never the wider list.
$_brv_form_fmdRcCode = '35-074-0000000-032';
$_brv_form_isFmd = false;
try {
    $_brv_form_rc = ExecuteRow(
        'SELECT u.rc_id, rc.rc_code, rc.rc_name FROM uac.users u '
        .'LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = '.(int) $user_id,
        'DB'
    ) ?: null;
    $_brv_form_isFmd = $_brv_form_rc !== null && trim((string) ($_brv_form_rc['rc_code'] ?? '')) === $_brv_form_fmdRcCode;
} catch (\Throwable $e) {
    $_brv_form_isFmd = false;
    LogError('budget-rev-form: could not look up the current user\'s RC — '.$e->getMessage());
}
?>
<style>
/* ── Budget amendment form ──────────────────────────────────────────────────
   Scoped to .nha-root so it picks up the nha-fims.css tokens. It does not rely on Bootstrap's form classes: every control is
   styled here, so the form looks the same wherever it is included. */

/* a wide modal for the two budget-line cards and the arrow between them */

/* The modal is a flex column (header · scrolling body · footer) capped at 90vh, but this form's body and footer sit INSIDE a <form>.
   The form has to be the flex item that passes the height on; left as a plain block it just grows past the modal, which clips it —
   the body would not scroll and the footer (Cancel / Save Request) would be pushed out of sight. */
.nha-root #brv-overlay .nha-modal > form { display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }
.nha-root #brv-overlay .nha-modal-body { min-height: 0; }
.nha-root #brv-overlay .nha-modal-foot { flex-shrink: 0; }

.nha-root .brv-intro { margin: 0 0 18px; font-size: var(--fs-base); line-height: 1.5; color: var(--sec, #62657E); }

/* ── numbered steps ── */
.nha-root .brv-step + .brv-step { margin-top: 24px; padding-top: 22px; border-top: 1px solid var(--bdr, #E4ECF2); }
.nha-root .brv-step-hd {
    display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px; margin: 0 0 14px;
    font-size: var(--fs-md); font-weight: 700; color: var(--afims-heading, #000E3E);
}
.nha-root .brv-step-n {
    display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%;
    font-size: var(--fs-sm); font-weight: 700; color: var(--afims-pure-white, #FFFFFF); background: var(--afims-heading-fill, #000E3E);
}
.nha-root .brv-step-sub { font-size: var(--fs-sm); font-weight: 400; color: var(--subtle, #62657E); }

/* ── labels, inputs ── */
.nha-root .brv-lbl {
    display: block; margin: 0 0 5px; font-size: var(--fs-xs); font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
    color: var(--sec, #62657E);
}
.nha-root .brv-req { color: var(--red, #DC3545); }
.nha-root .brv-optional { font-weight: 600; letter-spacing: 0; text-transform: none; color: var(--subtle, #62657E); }
.nha-root .brv-in {
    display: block; box-sizing: border-box; width: 100%; padding: 8px 12px; font: inherit; font-size: var(--fs-base); color: var(--txt, #1A1B21);
    background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2); border-radius: 8px;
    transition: border-color .15s, box-shadow .15s;
}
/* the theme gives every text input min-width:250px (FIMS.css, >= 576px) — it would overflow the compact filter bar */
.nha-root .brv-in[type="text"] { min-width: 0 !important; }
.nha-root .brv-in::placeholder { color: var(--afims-text-disabled, #A9AAB8); }
.nha-root .brv-in:focus { outline: none; border-color: var(--afims-heading-fill, #000E3E); box-shadow: 0 0 0 3px rgba(15, 32, 69, .1); }
.nha-root .brv-in:disabled { color: var(--subtle, #62657E); background: var(--surf, #F4F7FA); cursor: not-allowed; }
.nha-root textarea.brv-in { min-height: 84px; resize: vertical; line-height: 1.45; }

/* ── step 1: From budget line → To budget line ──
   Three columns (card · arrow · card). Where the browser supports subgrid the cards share their three rows (label, box, summary), so
   the two boxes are the same height and the arrow sits level with them; elsewhere the arrow is centred on the whole row. */
.nha-root .brv-cobrow { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; align-items: start; }
.nha-root .brv-cobcol { min-width: 0; }
.nha-root .brv-flow {
    display: flex; align-items: center; justify-content: center; flex-shrink: 0; width: 30px; height: 30px; border-radius: 50%; justify-self: center; align-self: center;
    color: var(--sec, #62657E); background: var(--surf, #F4F7FA); border: 1px solid var(--bdr, #E4ECF2);
}
.nha-root .brv-flow svg { width: 15px; height: 15px; }
@media (max-width: 767px) { .nha-root .brv-cobrow > .brv-flow svg { transform: rotate(90deg); } }
@media (min-width: 768px) {
    .nha-root .brv-cobrow { grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); column-gap: 12px; row-gap: 0; }
    /* explicit columns: the arrow is pinned to a row below, and an item with a fixed row but no column would be auto-placed first */
    .nha-root .brv-cobrow > :nth-child(1) { grid-column: 1; }
    .nha-root .brv-cobrow > :nth-child(2) { grid-column: 2; }
    .nha-root .brv-cobrow > :nth-child(3) { grid-column: 3; }
}
@media (min-width: 768px) {
    @supports (grid-template-rows: subgrid) {
        .nha-root .brv-cobrow { grid-template-rows: auto auto auto; }
        .nha-root .brv-cobcol { display: grid; grid-row: span 3; grid-template-rows: subgrid; }
        .nha-root .brv-cobrow > .brv-flow { grid-row: 2; }
    }
}

/* Revision / Realignment tabs (setType). A Revision has no To budget line, so its row is just the From card, full width; the To card and
   the arrow are `hidden` — which `display: grid / flex` above would otherwise override. */
.nha-root .brv-type-tabs { margin-bottom: 14px; }
.nha-root .brv-cobrow > [hidden] { display: none; }
@media (min-width: 768px) {
    .nha-root .brv-cobrow.is-single { grid-template-columns: minmax(0, 1fr); }
}

/* a card's title row: the label + what the card is for */
.nha-root .brv-cob-hd { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.nha-root .brv-cob-hd .brv-lbl { margin: 0; }
.nha-root .brv-cob-role { font-size: 11.5px; color: var(--subtle, #62657E); text-align: right; }

/* the box: the filter bar on top, the search field below. No overflow:hidden — the dropdown lists open outside it. */
.nha-root .brv-reqgroup { display: flex; flex-direction: column; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2); border-radius: 10px; }
.nha-root .brv-filterbar {
    position: relative;
    /* one filter per row: the "Filter" heading, then Originating Unit, Program and Project each on a line of its own */
    display: flex; flex-direction: column; align-items: stretch; gap: 8px;
    padding: 8px 10px; background: var(--surf, #F4F7FA);
    border-bottom: 1px solid var(--bdr, #E4ECF2);
    border-radius: 9px 9px 0 0;
}
.nha-root .brv-filterbar-label {
    display: inline-flex; align-items: center; gap: 5px;
    font-size: var(--fs-xs); font-weight: 700; letter-spacing: .06em; text-transform: uppercase;
    color: var(--sec, #62657E);
}
.nha-root .brv-filterbar .brv-combo { position: relative; min-width: 0; }   /* each row's list opens right under that row */
.nha-root .brv-combo-field { position: relative; }   /* holds the input + its clear (×) button */
.nha-root .brv-filterbar .brv-in { height: 30px; padding: 3px 26px 3px 10px; font-size: 12.5px; }
.nha-root .brv-filterbar .brv-combo-clear { right: 3px; font-size: var(--fs-lg); }
/* a filter list is as wide as its row (the row spans the bar), so it never overflows the modal */
.nha-root .brv-filterbar .brv-combo-list { left: 0; right: 0; top: calc(100% + 4px); }
.nha-root .brv-filter-reset {
    margin-left: auto; border: 0; background: transparent; padding: 2px 4px; cursor: pointer;
    font-size: var(--fs-sm); font-weight: 600; text-decoration: underline;
    color: var(--afims-primary-text, #0035A9);
}
.nha-root .brv-filter-reset[hidden] { display: none; }
.nha-root .brv-reqfield { padding: 10px; }

/* searchable dropdown (combobox) */
.nha-root .brv-combo { position: relative; }
.nha-root .brv-combo .brv-in { padding-right: 34px; }
.nha-root .brv-combo-clear {
    position: absolute; top: 50%; right: 6px; transform: translateY(-50%);
    border: 0; background: transparent; color: var(--muted, #A9AAB8);
    font-size: var(--fs-xl); line-height: 1; padding: 2px 6px; cursor: pointer;
}
.nha-root .brv-combo-clear:hover { color: var(--txt, #1A1B21); }
.nha-root .brv-combo-list {
    position: absolute; z-index: 20; top: calc(100% + 4px); left: 0; right: 0;
    max-height: 240px; overflow-y: auto; margin: 0; padding: 4px; list-style: none;
    background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2);
    border-radius: 10px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
}
.nha-root .brv-combo-clear[hidden],
.nha-root .brv-combo-list[hidden],
.nha-root .brv-summary[hidden],
.nha-root .brv-change[hidden] { display: none; }
.nha-root .brv-opt {
    display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 1px 8px; align-items: center;
    padding: 8px 10px; border-radius: 7px; cursor: pointer;
    font-size: var(--fs-base); color: var(--txt, #1A1B21);
}
.nha-root .brv-opt:hover,
.nha-root .brv-opt.is-active { background: var(--navy-lt, #F4F7FA); }
.nha-root .brv-opt-main { font-weight: 600; overflow-wrap: anywhere; }
.nha-root .brv-opt-sub { grid-column: 1 / -1; font-size: 11.5px; color: var(--subtle, #62657E); }
.nha-root .brv-opt-empty { padding: 10px; font-size: 12.5px; text-align: center; color: var(--subtle, #62657E); }
.nha-root .brv-hint { margin-top: 4px; font-size: 11.5px; color: var(--subtle, #62657E); }
/* "Showing n of N" on the left, the Clear filters link on the right — it never changes the box height */
.nha-root .brv-hintrow { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; min-height: 22px; }

/* the picked budget request */
.nha-root .brv-summary {
    margin-top: 10px; padding: 11px 14px; font-size: 12.5px;
    background: var(--blue-bg, #E6EBF6); border: 1px solid var(--navy-bdr, #E6EBF6); border-left: 3px solid var(--afims-heading-fill, #000E3E);
    border-radius: 10px;
}
.nha-root .brv-summary-top { display: flex; align-items: center; gap: 8px; font-size: var(--fs-base); }
.nha-root .brv-summary-sub { margin-top: 3px; color: var(--subtle, #62657E); white-space: pre-line; overflow-wrap: anywhere; line-height: 1.45; }
.nha-root .brv-summary-amt { margin-top: 7px; }

/* ── step 2: the revision ── */
.nha-root .brv-rev { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; align-items: start; }
@media (min-width: 640px) {
    .nha-root .brv-rev { grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); }
    /* the arrow sits level with the two inputs (below their labels) */
    .nha-root .brv-rev > .brv-flow { margin-top: 24px; align-self: start; }
}
@media (max-width: 639px) { .nha-root .brv-rev > .brv-flow svg { transform: rotate(90deg); } }   /* stacked: the arrow points down */
.nha-root .brv-fld { min-width: 0; }
/* Only the amount to enter is shown: the From / Current Amount field (disabled, it only follows the picked budget line — the card above
   already shows the line's amounts) and the arrow to the other field are hidden. The hidden input still holds the value the form's checks
   and the save read. */
.nha-root .brv-rev.is-single { grid-template-columns: minmax(0, 1fr); }
.nha-root .brv-rev.is-single > .brv-fld:first-child,
.nha-root .brv-rev.is-single > .brv-flow { display: none; }
.nha-root .brv-money { position: relative; }
.nha-root .brv-money-sym { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: var(--fs-base); color: var(--sec, #62657E); pointer-events: none; }
.nha-root .brv-money .brv-in { padding-left: 28px; text-align: right; font-size: 15px; font-weight: 700; font-variant-numeric: tabular-nums; -moz-appearance: textfield; }
.nha-root .brv-money .brv-in::-webkit-outer-spin-button,
.nha-root .brv-money .brv-in::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

/* from/to change indicator */
.nha-root .brv-change {
    margin-top: 12px; padding: 9px 12px; border-radius: 8px; font-size: 12.5px; font-weight: 600;
    background: var(--surf, #F4F7FA); color: var(--subtle, #62657E);
    white-space: pre-line;   /* a realignment's note runs to a second line: what each budget line goes to */
}
.nha-root .brv-change.is-up   { background: var(--green-bg, #DBF2E5); color: var(--green-txt, #0C7539); }
.nha-root .brv-change.is-down { background: var(--red-bg, #FAE1E3);   color: var(--red-txt, #8F222D); }
.nha-root .brv-change.is-move { background: var(--blue-bg, #E6EBF6);  color: var(--afims-primary-text, #0035A9); }
.nha-root .brv-reason-fld { margin-top: 16px; }   /* not .brv-reason: the page's table uses that name for its truncated Reason cell */

/* ── Dark mode — same palette as the Memo Request / Budget Preview modals ──
   The secondary / subtle tokens are light-mode greys and the navy fill stays navy, so labels, hints and the step numbers
   were too dim on the dark surface, and the disabled From Amount rendered near-black. */
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay { color-scheme: dark; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay :is(.brv-intro, .brv-summary-sub) { color: var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-step-hd { color: #FFFFFF; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-step-n { color: #FFFFFF; background: #3861BC; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay :is(.brv-lbl, .brv-filterbar-label, .brv-money-sym) { color: var(--afims-text-muted, #AAAFBE); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay :is(.brv-step-sub, .brv-cob-role, .brv-optional, .brv-hint, .brv-opt-sub, .brv-opt-empty) { color: #9AA3B5; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-in {
    color: var(--afims-text, #E4ECF2); background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270);
}
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-in::placeholder { color: #9AA3B5; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-in:focus {
    border-color: var(--afims-primary, #3861BC); box-shadow: 0 0 0 3px color-mix(in srgb, var(--afims-primary, #3861BC) 25%, transparent);
}
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-in:disabled {
    color: var(--afims-text, #E4ECF2); background: var(--afims-surface-subtle, #22294A); opacity: 1;
}
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-in:disabled::placeholder { color: #9AA3B5; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-flow { color: var(--afims-text, #E4ECF2); border-color: var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-combo-clear { color: #9AA3B5; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-combo-clear:hover { color: #FFFFFF; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-opt { color: var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay :is(.brv-opt:hover, .brv-opt.is-active) { background: var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-filter-reset { color: var(--afims-primary-text, #94AADB); }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-summary {
    color: var(--afims-text, #E4ECF2); background: var(--afims-primary-soft, #0F2456);
    border-color: color-mix(in srgb, #3861BC 50%, transparent); border-left-color: #3861BC;
}
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay .brv-change.is-move { color: var(--afims-primary-text, #94AADB); background: var(--afims-primary-soft, #0F2456); }
/* footer: Cancel readable, Submit on the brand blue */
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay #brv-cancel {
    color: var(--afims-text, #E4ECF2); background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270);
}
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay #brv-save { color: #FFFFFF; background: #3861BC; border-color: #3861BC; }
html.afims-dark[data-bs-theme="dark"] .nha-root #brv-overlay #brv-save:hover:not([disabled]) { background: #2E59B8; }

/* ── Supplemental tab: NEW projects released by a SARO ──
   The Amendment / Realignment steps and the Supplemental panel are two <fieldset>s; setType() hides AND disables the one that is not on, so the
   required fields of the hidden tab never block the submit. The request-level row (Fiscal Year · Region · Grand Total), the Program blocks and the project cards follow the Budget
   Request form's (Project, Project Code, Location / Type of Fund, Component, Sub-Component, Source of Fund, Program Source, Proposed Amount / Supporting Documents). */
.nha-root #brv-overlay fieldset.brv-fs { border: 0; padding: 0; margin: 0; min-width: 0; }
.nha-root #brv-overlay fieldset.brv-fs[hidden] { display: none; }
.nha-root .brv-sp-saro {
    margin-top: 12px; padding: 10px 14px; font-size: var(--fs-base); line-height: 1.5;
    background: var(--blue-bg, #E6EBF6); border: 1px solid var(--navy-bdr, #E6EBF6); border-left: 4px solid var(--afims-heading-fill, #000E3E); border-radius: 4px 10px 10px 4px;
}
.nha-root .brv-sp-saro[hidden] { display: none; }
.nha-root .brv-sp-saro-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.nha-root .brv-sp-saro-sub { color: var(--subtle, #62657E); }

/* the request-level row: Fiscal Year (the SARO's — read-only) · Region (ONE for the whole request) · Grand Total (read-only), as on the Budget Request form */
.nha-root .brv-sp-top { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; margin-bottom: 16px; }
@media (min-width: 640px) { .nha-root .brv-sp-top { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.nha-root .brv-sp-ro { background: var(--surf, #F4F7FA); cursor: default; }
.nha-root .brv-sp-grandval { text-align: right; font-weight: 700; font-family: var(--font-mono); font-variant-numeric: tabular-nums; }

/* a Program block: its Program / Sub-Program and the project cards under it */
.nha-root .brv-sp-pblock {
    padding: 16px; background: var(--afims-surface, #FFFFFF); border-radius: 12px;
    border: 1px solid color-mix(in srgb, var(--afims-heading-fill, #000E3E) 20%, var(--bdr, #E4ECF2));
}
.nha-root .brv-sp-pblock + .brv-sp-pblock { margin-top: 18px; }
.nha-root .brv-sp-pblock-hd { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 4px; }
.nha-root .brv-sp-pblock-fields { flex: 1; min-width: 0; display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
@media (min-width: 768px) { .nha-root .brv-sp-pblock-fields { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.nha-root .brv-sp-subhd {
    margin: 12px 0 10px; padding-bottom: 7px; font-size: var(--fs-sm); font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
    color: var(--afims-heading-fill, #000E3E); border-bottom: 2px solid var(--bdr, #E4ECF2);
}
.nha-root .brv-sp-cards { display: flex; flex-direction: column; gap: 16px; margin-bottom: 12px; }

/* a project card */
.nha-root .brv-sp-card {
    padding: 14px; background: var(--surf, #F4F7FA); border-radius: 10px; box-shadow: 0 1px 3px rgba(15, 32, 69, .08);
    border: 1px solid color-mix(in srgb, var(--bdr, #E4ECF2) 55%, var(--subtle, #62657E));
}
.nha-root .brv-sp-card-hd {
    display: flex; flex-wrap: wrap; align-items: flex-start; gap: 10px; padding-bottom: 14px; margin-bottom: 14px;
    border-bottom: 1px solid color-mix(in srgb, var(--bdr, #E4ECF2) 55%, var(--subtle, #62657E));
}
/* wide enough: the whole header on one row — chevron · Project · Project Code · Location · remove (the last track is empty while the card cannot be removed) */
@media (min-width: 1000px) {
    .nha-root .brv-sp-card-hd {
        display: grid; align-items: start;
        grid-template-columns: 42px minmax(220px, 2.4fr) minmax(190px, 1.2fr) minmax(170px, 1.2fr) auto;
    }
}
.nha-root .brv-sp-card.is-collapsed .brv-sp-card-hd { padding-bottom: 0; margin-bottom: 0; border-bottom: 0; }
.nha-root .brv-sp-card.is-collapsed .brv-sp-card-body { display: none; }
.nha-root .brv-sp-card-project { flex: 1 1 240px; min-width: 0; }
.nha-root .brv-sp-card-code    { flex: 0 0 230px; min-width: 0; }
.nha-root .brv-sp-card-loc     { flex: 0 0 230px; min-width: 0; }
/* an existing project's own remaining balance from the PRECEDING fiscal year — a reference figure only, never written into an amount (as on the Budget Request form) */
.nha-root .brv-sp-prior { margin: 4px 0 0; font-size: var(--fs-xs); color: var(--subtle, #62657E); }
.nha-root .brv-sp-prior[hidden] { display: none; }
.nha-root .brv-sp-codeview::placeholder { font-family: var(--font-body); }
.nha-root .brv-sp-codeview { font-family: var(--font-mono); background: var(--afims-surface, #FFFFFF); border-style: dashed; color: var(--subtle, #62657E); cursor: default; }
.nha-root .brv-sp-toggle, .nha-root .brv-sp-card-rm, .nha-root .brv-sp-pblock-rm {
    flex-shrink: 0; width: 42px; height: 42px; margin-top: 20px; border-radius: 8px; line-height: 1; cursor: pointer; transition: background .15s, color .15s, transform .15s;
}
.nha-root .brv-sp-toggle { display: flex; align-items: center; justify-content: center; border: 1px solid var(--bdr, #E4ECF2); background: var(--afims-surface, #FFFFFF); color: var(--afims-heading-fill, #000E3E); }
.nha-root .brv-sp-toggle:hover { background: var(--surf, #F4F7FA); }
.nha-root .brv-sp-card.is-collapsed .brv-sp-toggle { transform: rotate(-90deg); }
.nha-root .brv-sp-card-rm, .nha-root .brv-sp-pblock-rm { border: 1px solid var(--red-bg, #FAE1E3); background: var(--red-bg, #FAE1E3); color: var(--red, #DC3545); font-size: 24px; }
.nha-root .brv-sp-card-rm:hover, .nha-root .brv-sp-pblock-rm:hover { background: var(--red, #DC3545); color: var(--afims-pure-white, #FFFFFF); }
.nha-root .brv-sp-card-rm[hidden], .nha-root .brv-sp-pblock-rm[hidden] { display: none; }
.nha-root .brv-sp-card-body { display: flex; flex-direction: column; gap: 12px; }
/* Type of Fund · Component · Sub-Component · Source of Fund · Program Source · Proposed Amount — six fields, as on the Budget Request form */
.nha-root .brv-sp-row6 { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
@media (min-width: 640px) { .nha-root .brv-sp-row6 { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (min-width: 1000px) { .nha-root .brv-sp-row6 { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
/* Program Source: type to search (a list of full sentences), so once the fields sit side by side its menu is wider than its own column and floats over the fields
   to its LEFT while open (anchored to the right edge: it is the fifth of six columns, so growing rightwards would run out of the modal) */
.nha-root .brv-sp-ps { position: relative; }
.nha-root .brv-sp-ps-menu {
    position: absolute; z-index: 30; top: 100%; left: 0; width: 100%; margin-top: 4px; max-height: 260px; overflow-y: auto;
    background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .14);
}
@media (min-width: 640px) { .nha-root .brv-sp-ps-menu { left: auto; right: 0; width: 420px; max-width: min(420px, 85vw); } }
.nha-root .brv-sp-ps-menu[hidden] { display: none; }
.nha-root .brv-sp-ps-opt { padding: 8px 12px; font-size: var(--fs-base); line-height: 1.35; color: var(--afims-text, #1A1B21); cursor: pointer; }
.nha-root .brv-sp-ps-opt:hover, .nha-root .brv-sp-ps-opt.is-active { background: var(--afims-heading-fill, #000E3E); color: var(--afims-pure-white, #FFFFFF); }
.nha-root .brv-sp-ps-none { padding: 8px 12px; font-size: var(--fs-sm); font-style: italic; color: var(--afims-text-disabled, #A9AAB8); }
.nha-root .brv-sp-amtwrap { display: flex; align-items: stretch; overflow: hidden; border: 1px solid var(--bdr, #E4ECF2); border-radius: 8px; background: var(--afims-surface, #FFFFFF); }
.nha-root .brv-sp-amtwrap:focus-within { border-color: var(--afims-heading-fill, #000E3E); box-shadow: 0 0 0 3px rgba(15, 32, 69, .08); }
.nha-root .brv-sp-amtpre { display: flex; align-items: center; padding: 0 12px; font-size: var(--fs-base); font-weight: 700; color: var(--subtle, #62657E); background: var(--surf, #F4F7FA); border-right: 1px solid var(--bdr, #E4ECF2); }
.nha-root .brv-sp-amtwrap .brv-in { border: 0; border-radius: 0; text-align: right; font-family: var(--font-mono); font-variant-numeric: tabular-nums; }
.nha-root .brv-sp-amtwrap .brv-in:focus { box-shadow: none; }

/* supporting documents of a project */
.nha-root .brv-sp-docs { margin-top: 4px; padding-top: 14px; border-top: 1px solid var(--bdr, #E4ECF2); }
.nha-root .brv-sp-docs-title { margin: 0 0 4px; font-size: var(--fs-xs); font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
.nha-root .brv-sp-docs-hint { margin: 0 0 10px; font-size: var(--fs-xs); color: var(--subtle, #62657E); }
.nha-root .brv-sp-doctbl { width: 100%; margin-bottom: 10px; border-collapse: collapse; }
.nha-root .brv-sp-doctbl th {
    height: 30px; padding: 0 6px; text-align: left; font-size: var(--fs-2xs); font-weight: 700; letter-spacing: .04em; text-transform: uppercase;
    color: var(--sec, #62657E); background: var(--surf, #F4F7FA); border-bottom: 2px solid var(--bdr, #E4ECF2);
}
.nha-root .brv-sp-doctbl th:nth-child(1) { width: 35%; }
.nha-root .brv-sp-doctbl th:nth-child(3) { width: 34px; }
.nha-root .brv-sp-doctbl td { padding: 6px; vertical-align: middle; border-bottom: 1px solid var(--bdr, #E4ECF2); }
.nha-root .brv-sp-doctbl .brv-in { padding: 6px 9px; font-size: 12.5px; border-radius: 6px; }
.nha-root .brv-sp-docpanel { display: flex; align-items: center; gap: 6px; min-width: 0; }
.nha-root .brv-sp-docpick {
    flex-shrink: 0; padding: 6px 10px; font-size: var(--fs-xs); font-weight: 600; white-space: nowrap; cursor: pointer; border-radius: 6px;
    color: var(--afims-text, #1A1B21); background: var(--surf, #F4F7FA); border: 1px solid var(--bdr, #E4ECF2);
}
.nha-root .brv-sp-docpick:hover { background: var(--afims-surface, #FFFFFF); }
.nha-root .brv-sp-docfile { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: var(--fs-xs); color: var(--subtle, #62657E); }
.nha-root .brv-sp-docopen { flex-shrink: 0; font-size: 11.5px; font-weight: 600; white-space: nowrap; text-decoration: none; color: var(--afims-heading-fill, #000E3E); }
.nha-root .brv-sp-docrm { flex-shrink: 0; width: 24px; height: 24px; border: 0; border-radius: 6px; background: transparent; color: var(--red, #DC3545); font-size: var(--fs-lg); line-height: 1; cursor: pointer; }
.nha-root .brv-sp-docrm:hover { background: var(--red-bg, #FAE1E3); }
.nha-root .brv-sp-docactions { display: flex; flex-wrap: wrap; gap: 8px; }

.nha-root .brv-sp-ghost {
    height: 34px; padding: 0 16px; font-size: var(--fs-sm); font-weight: 600; cursor: pointer; border-radius: 8px;
    color: var(--afims-text, #1A1B21); background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr, #E4ECF2);
}
.nha-root .brv-sp-ghost:hover { background: var(--surf, #F4F7FA); }
.nha-root .brv-sp-add-program { margin-top: 14px; }
.nha-root .brv-sp-note { margin-top: 8px; font-size: var(--fs-sm); font-weight: 600; color: var(--red-txt, #8F222D); }
.nha-root .brv-sp-note[hidden] { display: none; }
</style>

<!-- The wrapper makes the modal styles apply wherever this form is included
     (every .nha-modal rule is scoped to .nha-root); nha-root-embed (nha-fims.css)
     drops its padding / background so it takes no space on the page. -->
<div class="nha-root nha-root-embed">

<!-- ── ADD / EDIT MODAL ─────────────────────────────────── -->
<div id="brv-overlay" class="nha-overlay">
    <div class="nha-modal brv-modal-wide u-modal-xl">
        <div class="nha-modal-hdr">
            <h3 class="nha-modal-title" id="brv-modal-title">Add Budget Amendment Request</h3>
            <button type="button" class="nha-modal-close" id="brv-modal-close" aria-label="Close">&times;</button>
        </div>
        <form id="brv-form">
            <div class="nha-modal-body">
                <input type="hidden" id="brv-mode" value="add">
                <input type="hidden" id="brv-id" value="">
                <input type="hidden" id="brv-line-id" value="">
                <input type="hidden" id="brv-to-line-id" value="">
                <input type="hidden" id="brv-type" value="REVISION">

                <!-- what is being filed: a Revision changes one line's amount; a Realignment moves funds to a second line (setType) -->
                <div class="nha-tabs brv-type-tabs" id="brv-type-tabs" role="tablist" aria-label="What are you filing?">
                    <button type="button" class="nha-tab active" role="tab" aria-selected="true" data-type="REVISION">Amendment</button>
                    <button type="button" class="nha-tab" role="tab" aria-selected="false" data-type="REALIGNMENT">Realignment</button>
                    <button type="button" class="nha-tab" role="tab" aria-selected="false" data-type="SUPPLEMENTAL">Supplemental</button>
                </div>

                <p class="brv-intro" id="brv-intro"></p>

                <!-- Amendment / Realignment: steps 1 and 2. A <fieldset> so the Supplemental tab can disable all of it (setType) — disabled fields are not validated. -->
                <fieldset id="brv-std" class="brv-fs">

                <!-- ── 1 · the budget lines: From → To (a Revision has no To line) ── -->
                <section class="brv-step">
                    <h4 class="brv-step-hd"><span class="brv-step-n">1</span> <span id="brv-step1-title">Budget line</span> <span class="brv-step-sub" id="brv-step1-sub"></span></h4>

                    <div class="brv-cobrow is-single" id="brv-cobrow">

                        <!-- From budget line (budget_revision.from_budget_line_item_id): a filter bar (Originating Unit · Program · Project) attached to the searchable field -->
                        <div class="brv-cobcol">
                            <div class="brv-cob-hd">
                                <label class="brv-lbl" for="brv-req-input">From Budget Line <span class="brv-req">*</span></label>
                                <span class="brv-cob-role">The line being amended</span>
                            </div>

                            <div class="brv-reqgroup">
                                <div class="brv-filterbar" role="group" aria-label="Filter the budget lines">
                                    <span class="brv-filterbar-label">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                                        Filter
                                    </span>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-unit-input" placeholder="Originating Unit" aria-label="Filter by originating unit"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-unit-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-unit-clear" aria-label="Clear originating unit" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-unit-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-program-input" placeholder="Program" aria-label="Filter by program"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-program-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-program-clear" aria-label="Clear program" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-program-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-project-input" placeholder="Project" aria-label="Filter by project"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-project-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-project-clear" aria-label="Clear project" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-project-list" role="listbox" hidden></ul>
                                    </div>
                                </div>

                                <div class="brv-reqfield">
                                    <div class="brv-combo">
                                        <input type="text" class="brv-in" id="brv-req-input" placeholder="Search by account, particulars, reference no. or project"
                                               required autocomplete="off"
                                               role="combobox" aria-expanded="false" aria-controls="brv-req-list" aria-autocomplete="list">
                                        <button type="button" class="brv-combo-clear" id="brv-req-clear" aria-label="Clear budget line" hidden>&times;</button>
                                        <ul class="brv-combo-list" id="brv-req-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-hintrow">
                                        <div class="brv-hint" id="brv-req-hint">Loading budget requests…</div>
                                        <button type="button" class="brv-filter-reset" id="brv-filter-reset" hidden>Clear filters</button>
                                    </div>
                                </div>
                            </div>

                            <div class="brv-summary" id="brv-req-summary" hidden>
                                <div class="brv-summary-top">
                                    <span class="nha-bdg nha-bdg-gray" id="brv-sum-type">Status</span>
                                    <strong id="brv-sum-title"></strong>
                                </div>
                                <div class="brv-summary-sub" id="brv-sum-sub"></div>
                                <div class="brv-summary-amt">
                                    <span>Current balance <strong id="brv-sum-amount"></strong></span>
                                </div>
                            </div>
                        </div>

                        <!-- the funds flow from the From line to the To line (Realignment only) -->
                        <div class="brv-flow" id="brv-cob-flow" hidden aria-hidden="true" title="Funds move from the From budget line to the To budget line">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                        </div>

                        <!-- To budget line (budget_revision.to_budget_line_item_id): the line that receives the funds the From line gives up.
                             Only on the Realignment tab, where it is required; a Revision hides it. The same box as the From line (the same
                             filter bar on top, the searchable field below). -->
                        <div class="brv-cobcol" id="brv-to-col" hidden>
                            <div class="brv-cob-hd">
                                <label class="brv-lbl" for="brv-to-req-input">To Budget Line <span class="brv-req">*</span></label>
                                <span class="brv-cob-role">Receives the funds</span>
                            </div>

                            <div class="brv-reqgroup">
                                <div class="brv-filterbar" role="group" aria-label="Filter the To budget lines">
                                    <span class="brv-filterbar-label">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                                        Filter
                                    </span>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-to-unit-input" placeholder="Originating Unit" aria-label="Filter the To budget lines by originating unit"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-to-unit-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-to-unit-clear" aria-label="Clear originating unit" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-to-unit-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-to-program-input" placeholder="Program" aria-label="Filter the To budget lines by program"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-to-program-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-to-program-clear" aria-label="Clear program" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-to-program-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-combo">
                                        <div class="brv-combo-field">
                                            <input type="text" class="brv-in" id="brv-to-project-input" placeholder="Project" aria-label="Filter the To budget lines by project"
                                                   autocomplete="off"
                                                   role="combobox" aria-expanded="false" aria-controls="brv-to-project-list" aria-autocomplete="list">
                                            <button type="button" class="brv-combo-clear" id="brv-to-project-clear" aria-label="Clear project" hidden>&times;</button>
                                        </div>
                                        <ul class="brv-combo-list" id="brv-to-project-list" role="listbox" hidden></ul>
                                    </div>
                                </div>

                                <div class="brv-reqfield">
                                    <div class="brv-combo">
                                        <input type="text" class="brv-in" id="brv-to-req-input" placeholder="Search by account, particulars, reference no. or project"
                                               autocomplete="off"
                                               role="combobox" aria-expanded="false" aria-controls="brv-to-req-list" aria-autocomplete="list">
                                        <button type="button" class="brv-combo-clear" id="brv-to-req-clear" aria-label="Clear To budget line" hidden>&times;</button>
                                        <ul class="brv-combo-list" id="brv-to-req-list" role="listbox" hidden></ul>
                                    </div>
                                    <div class="brv-hintrow">
                                        <div class="brv-hint" id="brv-to-req-hint">Loading budget requests…</div>
                                        <button type="button" class="brv-filter-reset" id="brv-to-filter-reset" hidden>Clear filters</button>
                                    </div>
                                </div>
                            </div>

                            <div class="brv-summary" id="brv-to-req-summary" hidden>
                                <div class="brv-summary-top">
                                    <span class="nha-bdg nha-bdg-gray" id="brv-to-sum-type">Status</span>
                                    <strong id="brv-to-sum-title"></strong>
                                </div>
                                <div class="brv-summary-sub" id="brv-to-sum-sub"></div>
                                <div class="brv-summary-amt">
                                    <span>Current balance <strong id="brv-to-sum-amount"></strong></span>
                                </div>
                            </div>
                        </div>

                    </div><!-- /.brv-cobrow -->
                </section>

                <!-- ── 2 · the revision: amounts and reason ── -->
                <section class="brv-step">
                    <h4 class="brv-step-hd"><span class="brv-step-n">2</span> <span id="brv-step2-title">Amendment</span></h4>

                    <div class="brv-rev is-single">
                        <div class="brv-fld">
                            <label class="brv-lbl" for="brv-from-amount"><span id="brv-from-lbl">Current Amount</span> <span class="brv-req">*</span></label>
                            <div class="brv-money">
                                <span class="brv-money-sym">&#8369;</span>
                                <input type="text" inputmode="decimal" autocomplete="off" class="brv-in" id="brv-from-amount" placeholder="Auto-filled" disabled>
                            </div>
                            <div class="brv-hint" id="brv-from-hint">The budget line's current amount.</div>
                        </div>
                        <div class="brv-flow" aria-hidden="true">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6l6 6-6 6"/></svg>
                        </div>
                        <div class="brv-fld">
                            <label class="brv-lbl" for="brv-to-amount"><span id="brv-to-lbl">New Amount</span> <span class="brv-req">*</span></label>
                            <div class="brv-money">
                                <span class="brv-money-sym">&#8369;</span>
                                <input type="text" inputmode="decimal" autocomplete="off" class="brv-in" id="brv-to-amount" placeholder="0.00" required>
                            </div>
                            <div class="brv-hint" id="brv-to-hint">What the budget line's amount becomes.</div>
                        </div>
                    </div>

                    <div class="brv-change" id="brv-change" hidden></div>

                    <div class="brv-fld brv-reason-fld">
                        <label class="brv-lbl" for="brv-reason">Reason</label>
                        <textarea class="brv-in" id="brv-reason" rows="3" placeholder="Explain why this budget needs to be amended"></textarea>
                    </div>
                </section>

                </fieldset><!-- /#brv-std -->

<!-- ── SUPPLEMENTAL: NEW projects released by a SARO — shown (and enabled) by setType('SUPPLEMENTAL'); filled by the script at the bottom of this file (window.brvSupp).
                     The SARO is the request's, and so is the Region (one for every project, like the Budget Request form's); the Programs and the projects under them are built by the
                     script (the same cards the Budget Request form uses). Each card's Project Code is read-only: an existing project's own, or a preview of the one a new project is
                     given when the request is approved (BudgetRevisionService::approveSupplemental()). ── -->
                <fieldset id="brv-supp" class="brv-fs" hidden disabled>

                    <section class="brv-step">
                        <h4 class="brv-step-hd">SARO <span class="brv-step-sub">Pick the SARO DBM released the projects under. Only this year's SAROs (FY <?php echo date('Y'); ?>) are listed, and the Program / Sub-Program picked below narrow them to the SAROs tagged to it.</span></h4>

                        <div class="brv-fld">
                            <label class="brv-lbl" for="brv-sp-saro">SARO <span class="brv-req">*</span></label>
                            <select class="brv-in" id="brv-sp-saro" required><option value="">Loading…</option></select>
                        </div>
                        <div class="brv-sp-saro" id="brv-sp-saro-card" hidden></div>
                        <div class="brv-hint" id="brv-sp-hint"></div>
                    </section>

                    <section class="brv-step">
                        <h4 class="brv-step-hd">Projects <span class="brv-step-sub">Pick the Region, add a Program, then the new projects under it — none of them is in the approved COB. "+ Add Program" adds another Program with its own projects.</span></h4>

                        <!-- the request-level row, as on the Budget Request form: the Fiscal Year is the SARO's (the server takes it from there), ONE Region for every project, and the Grand Total
                             of every project's Proposed Amount — what is checked against the SARO's amount -->
                        <div class="brv-sp-top">
                            <div class="brv-fld">
                                <label class="brv-lbl" for="brv-sp-fy">Fiscal Year</label>
                                <input type="text" class="brv-in brv-sp-ro" id="brv-sp-fy" readonly tabindex="-1" value="<?php echo date('Y'); ?>" title="The fiscal year of the SARO">
                            </div>
                            <div class="brv-fld">
                                <label class="brv-lbl" for="brv-sp-region">Region <span class="brv-req">*</span></label>
                                <select class="brv-in" id="brv-sp-region"><option value="">— Select region —</option></select>
                            </div>
                            <div class="brv-fld">
                                <label class="brv-lbl" for="brv-sp-total">Grand Total</label>
                                <input type="text" class="brv-in brv-sp-ro brv-sp-grandval" id="brv-sp-total" readonly tabindex="-1" value="0.00">
                            </div>
                        </div>

                        <!-- one block per Program (built by the script): its Program / Sub-Program and the project cards under it -->
                        <div id="brv-sp-pblocks"></div>
                        <button type="button" class="brv-sp-ghost brv-sp-add-program" id="brv-sp-add-program">+ Add Program</button>

                        <div class="brv-sp-note" id="brv-sp-note" hidden></div>

                        <div class="brv-fld brv-reason-fld">
                            <label class="brv-lbl" for="brv-sp-reason">Reason <span class="brv-optional">(optional)</span></label>
                            <textarea class="brv-in" id="brv-sp-reason" rows="2" placeholder="Anything FMD should know about these projects"></textarea>
                        </div>
                    </section>

                </fieldset><!-- /#brv-supp -->
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="brv-cancel">Cancel</button>
                <!-- saving files the request as Saved (still editable); "Process" in its Actions menu is what submits it for review -->
                <button type="submit" class="nha-btn nha-btn-primary" id="brv-save">Save Request</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════════════════
   Budget line pickers — data comes from GET /budget_req/all (fetched once, shared): the user's own office's requests, or — for the
   Financial Management Department (IS_FMD) — every originating unit's (?central=1), so FMD can revise any office's approved budget.

   A revision changes a BUDGET LINE: one chart-of-accounts line item (fims.budget_line_items) of a budget request. The request
   is a header (reference no. "BP-001", office, fiscal year, status) carrying programs[] > projects[] > line_items[]; the pickers
   flatten that into one list of lines — only the lines of an APPROVED request (a request still in review / draft / returned has
   no budget to revise yet). A revision saved earlier against a line of another status still opens in Edit with that line shown. A line's CURRENT amount is its suggested amount (its Current balance) — what approving a
   revision changes (the From line's goes down, the To line's goes up). The value a picker holds is the line's id.

   Two pickers share one layout, and each has its OWN filters and selection:
     From budget line — required (budget_revision.from_budget_line_item_id)
     To budget line   — only on the Realignment tab, where it is required (budget_revision.to_budget_line_item_id): the line that
                        receives the funds the From line gives up. Its list never offers the From line. A Revision hides it.

   Each picker is four searchable dropdowns that work together:
     Originating Unit — the office that filed the request (budget_req.rc_id), by RC code. It narrows the lines, and Program / Project
                    then offer only that office's. For FMD, who sees every office's approved lines, it is how to find one office's
     Program      — programs that have a budget line
     Project      — projects only. Pick a program first and it lists just that
                    program's projects; pick a project first and it fills in
                    its program.
     the field    — the filters form a compact bar attached to it (with a
                    "Clear" link); the list is narrowed by them and by whatever
                    is typed into the field itself (account, particulars, reference
                    no., office, program, project or status)

   Self-contained: needs nothing from the host page. It exposes:
     window.brvBudgetReqsReady  promise → [{ value, label }] — the budget REQUESTS, value = the reference number (the host page
                                reuses it for its own filter, no second request)
     window.brvForm.setBudgetLine(fromId, toId)   preselect the From / To line by id (used by Edit); does NOT touch From Amount,
                                so a saved value survives

   From Amount is disabled: it always follows the picked From line. Picking a
   From line fills it with that line's current amount; clearing the line
   clears it.

   Originating unit: a Realignment stays within the From line's originating unit, so the To picker's Originating Unit filter cannot be
   changed — it follows the From side (the picked From line's office, else the unit picked in the From filter) and is locked to it
   (syncToUnit()). Until the From side has a unit the To filter is free; a To line of another unit does not stay. UI only — the server
   (BudgetRevisionService) still accepts a realignment into another office's line.

   Year: there is no Year filter. The From picker offers the budget lines of the CURRENT year only (CURRENT_YEAR, the server's date). A
   Realignment moves funds only within one fiscal year, so the To picker offers the From line's year — the current year until a From line
   is picked, which for a new request is the same thing (see toYear()). A request filed earlier against another year's line still opens
   with its lines (setBudgetLine looks them up among ALL lines), and its To list follows that line's year. The server refuses a transfer
   between years too (BudgetRevisionService::sameYearError()).

   With a To line the revision MOVES funds, and on the Realignment tab the Amount typed IS the amount that moves: the From line goes down by
   it and the To line goes up by it. It is saved as to_amount = (the From line's amount) − Amount (amounts()), so the table, the details and
   the approval keep reading from_amount → to_amount as "the From line's amount before → after"; the Change column is −Amount. A Revision's
   Amount is the line's new amount, saved as typed.
══════════════════════════════════════════════════════════════════════════ */
(function () {
    const $ = id => document.getElementById(id);
    // true when the logged-in user belongs to the Financial Management Department (see the PHP at the top of this file)
    const IS_FMD = <?php echo $_brv_form_isFmd ? 'true' : 'false'; ?>;
    // The budget requests the pickers draw on. For FMD, central=1 lifts the office restriction: every originating unit's requests (the API
    // honours it only for the central review RC — for anyone else it changes nothing and they keep their own office's). The pickers
    // themselves only ever list the lines of APPROVED requests (isApproved), so FMD sees every approved budget line of every office.
    const API = '<?php echo $_brv_form_api; ?>' + '/budget_req/all' + (IS_FMD ? '?central=1' : '');
    // The year whose budget lines the pickers offer (there is no Year filter): this year, by the server's date — the same default the
    // Budget Requirements page uses for its Fiscal Year filter.
    const CURRENT_YEAR = '<?php echo date('Y'); ?>';
    const peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const signedPeso = v => (v < 0 ? '−' : '+') + peso(Math.abs(v));
    const LIST_MAX = 100;   // most lines listed at once; typing narrows the rest down

    // reqs: the budget requests · lines: the budget lines the pickers OFFER — only those of an Approved budget request, flattened
    // (both pickers read these) · allLines: every budget line whatever its request's status, only used to look up a line by id (a
    // revision filed earlier may point at a line of a request that is not Approved, and Edit must still be able to show it) ·
    // loaded: the first fetch has finished
    const S = { reqs: [], lines: [], allLines: [], loaded: false };

    // What is being filed — the tab the form is on (setType): 'REVISION' changes one budget line's amount, 'REALIGNMENT' moves funds to a
    // To budget line. Only a Realignment has (and requires) the To line.
    let type = 'REVISION';
    const TYPE_TEXT = {
        REVISION: {
            intro: "Amend a budget line's amount. Saving files it as Saved, and you can still edit it; choose Process in its Actions menu to submit it for review (after that it cannot be edited). An amendment only takes effect once it has been approved; then the line's adjustment and revised amount change by the difference.",
            step1: 'Budget line', step1Sub: 'Pick the budget line to amend.',
            step2: 'Amendment', from: 'Current Amount', to: 'New Amount',
            fromHint: "The budget line's current amount.", toHint: "What the budget line's amount becomes.",
            reasonPh: 'Explain why this budget needs to be amended',
        },
        REALIGNMENT: {
            intro: "Move funds from one budget line to another. Saving files it as Saved, and you can still edit it; choose Process in its Actions menu to submit it for review (after that it cannot be edited). A realignment only takes effect once it has been approved; then the From line's adjustment and revised amount go down and the To line's go up.",
            step1: 'Budget lines', step1Sub: 'Pick the line to take funds from and the line that receives them.',
            // On this tab the amount typed is the amount that MOVES (saved as to_amount = the From line's amount − it, see amounts())
            step2: 'Realignment', from: 'From Amount', to: 'Amount to Transfer',
            fromHint: "The From budget line's current amount.", toHint: 'How much moves from the From budget line to the To budget line.',
            reasonPh: 'Explain why this budget needs to be realigned',
        },
    };
    // SUPPLEMENTAL has its own panel (#brv-supp, window.brvSupp): only the intro is used; the rest keeps the (hidden) Amendment wording so setType never meets an undefined text.
    TYPE_TEXT.SUPPLEMENTAL = Object.assign({}, TYPE_TEXT.REVISION, {
        intro: "Record the additional projects DBM released a SARO for — projects that are not in the approved COB. One request can carry several projects. Saving files it as Saved, and you can still edit it; choose Process in its Actions menu to submit it for review (after that it cannot be edited). Once it is approved the projects are added to the budget, and their amounts go to the Amendment column of the COB, not to the Approved Amount.",
    });

    // Only a line of an Approved budget request may be revised or receive funds (status compared ignoring case and spaces,
    // the same rule BudgetLineItemService::fetchApproved() uses for the Memo Request form's COBs)
    const isApproved = l => String(l.status || '').trim().toLowerCase() === 'approved';

    // One line, as the pickers use it: its id, the request it belongs to (reference no., fiscal year, office, status), its program and
    // project, its account, its particulars and its amounts. Its CURRENT amount (amountOf) is its remaining balance: suggested_amount + its Revision Amount (the ledger) less what CBAs hold.
    function toLines(requests) {
        const out = [];
        requests.forEach(h => (Array.isArray(h.programs) ? h.programs : []).forEach(pg =>
            (Array.isArray(pg.projects) ? pg.projects : []).forEach(pj =>
                (Array.isArray(pj.line_items) ? pj.line_items : []).forEach(li => {
                    const proposed = Number(li.proposed_amount || 0);
                    // revision: the line's Revision Amount — the net of its approved revisions / realignments, summed from the ledger
                    // (fims.budget_line_item_revision_transaction; GET /budget_req/all sends it as revision_amount). Signed: a decrease is negative.
                    const revision = Number(li.revision_amount || 0);
                    // latest: the line's LATEST adjustment — the amount of its last ledger row (GET /budget_req/all sends it as latest_adjustment; negative on the From line of a
                    // realignment, positive on the To line); the card shows it next to the approved amount, and the revised amount carries the net of all of them
                    const latest = Number(li.latest_adjustment || 0);
                    // approved: the amount the card calls "Approved amount" — the line's suggested_amount, NOT the office's proposed_amount. An approved revision no
                    // longer changes it (it writes the ledger). Only a line that has no suggested_amount at all (NULL / not set yet) falls back to proposed_amount;
                    // a real 0 stays 0.
                    const suggested = Number(li.suggested_amount || 0);
                    const approved = li.suggested_amount === null || li.suggested_amount === undefined || li.suggested_amount === '' ? proposed : suggested;
                    // revised: the approved amount plus the Revision Amount (the ledger total) — what the line's budget now is, before anything is held against it.
                    const revised = suggested + revision;
                    // held: what approved CBAs / CFAs hold against the line and RFAs / LAAs have drawn from them — the deduction (GET /budget_req/all sends it as
                    // held_amount, summed from the earmark table fims.budget_line_item_earmark).
                    const held = Number(li.held_amount || 0);
                    // current: the line's REMAINING balance = revised - held (= the COB's Remaining Balance). This is the "Current balance", the From Amount, and what a
                    // revision lowers or a realignment draws on; the server measures against the same figure (BudgetLineBalanceSql::correlatedAvailableExpr()).
                    const current = revised - held;
                    out.push({
                        id: li.budget_line_item_id, ref: String(h.budget_reference_number), fy: h.fiscal_yr,
                        // rcId / officeCode: the originating unit — the office that filed the request (budget_req.rc_id) — and its RC code, to order by
                        rcId: h.rc_id === null || h.rc_id === undefined ? '' : String(h.rc_id), officeCode: h.rc_code || '',
                        office: h.rc_name || h.rc_code || '', parentOffice: h.rc_parent_name || '', status: h.status_name, statusColor: h.status_color,
                        programCode: pg.program_code || '', programName: pg.program_name || '', projectCode: pj.project_code || '', projectName: pj.project_name || '',
                        accountId: li.account_id || '', accountCode: li.account_code || '', accountTitle: li.account_title || '', particulars: li.particulars || '',
                        proposed, revision, latest, approved, revised, held, current,
                    });
                }))));
        return out;
    }

    const keyOf      = l => String(l.id);
    // A line's CURRENT amount is its remaining balance — suggested_amount plus its Revision Amount from the ledger, less what CBAs / CFAs hold and RFAs / LAAs have
    // drawn — the same figure the card shows as "Current balance", the COB shows as Remaining Balance, and the one the server measures a revision against
    // (BudgetRevisionService: currentAmountOf()). So a New Amount is the line's new remaining balance, and one equal to the Current balance is "No change".
    const amountOf   = l => l.current;
    const withName   = (code, name) => (code ? code + (name ? ' — ' + name : '') : '');
    // "5-02-010 — Travelling Expenses"; a line with no account known shows its id
    const titleOf    = l => withName(l.accountCode, l.accountTitle) || l.accountTitle || `Budget line #${l.id}`;
    // "5-02-010 (BP-001)": short enough for a sentence
    const nameOf     = l => (l.accountCode || `line #${l.id}`) + ` (${l.ref})`;
    // Whether two lines are the SAME budget line item: the same account in the same project of the same budget request (two rows that differ only in their particulars are
    // still that one item), so funds cannot be moved between them. The same line is trivially the same item. The server refuses it too (BudgetRevisionService::sameItemError()).
    const sameItem   = (a, b) => !!a && !!b && (keyOf(a) === keyOf(b)
        || (a.ref === b.ref && a.programCode === b.programCode && a.projectCode === b.projectCode && a.accountId !== '' && a.accountId === b.accountId));
    const placeOf    = l => [l.programCode, l.projectCode].filter(Boolean).join(' / ') || 'No project yet';
    const shortLabel = l => `FY ${l.fy} — ${l.ref} — ${titleOf(l)}`;
    // What a picker's input shows once a line is picked: its account. The full shortLabel is the input's tooltip and the summary
    // card shows the rest.
    const inputLabel = l => titleOf(l);
    const plural     = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
    const programLabel = code => {
        const l = S.lines.find(x => x.programCode === code);
        return l ? withName(code, l.programName) : code;
    };
    const searchText = l => [l.ref, l.fy, l.office, l.parentOffice, l.status, l.programCode, l.programName, l.projectCode, l.projectName,
        l.accountId, l.accountCode, l.accountTitle, l.particulars].filter(v => v !== null && v !== undefined && v !== '').join(' ').toLowerCase();
    const rowItem = l => ({
        row: l,
        main: titleOf(l),
        // FMD sees every originating unit's lines side by side, so each one says which office it belongs to
        sub: `${l.ref}${IS_FMD && l.office ? ' · ' + l.office : ''} · FY ${l.fy} · ${placeOf(l)} · ${peso(amountOf(l))}`,
        status: { name: l.status, color: l.statusColor },
    });
    // A budget request, as the host page's Budget Request filter lists it
    const reqLabel = h => `FY ${h.fiscal_yr} — ${h.budget_reference_number}` + ((h.rc_name || h.rc_code) ? ' — ' + (h.rc_name || h.rc_code) : '');

    // A status pill in the status's own colour (settings_status.color) — the same look as the Budget Requests list. Only a plain
    // #RRGGBB colour is put into a style; anything else (or none) falls back to a grey pill.
    const HEX_COLOR = /^#[0-9A-Fa-f]{6}$/;
    function paintStatus(el, name, color) {
        el.textContent = name || '—';
        if (name && HEX_COLOR.test(color || '')) {
            el.className = 'nha-bdg';
            el.style.cssText = `color:${color};background:${color}1A;border:1px solid ${color}40;`;
        } else {
            el.className = 'nha-bdg nha-bdg-gray';
            el.style.cssText = '';
        }
        return el;
    }

    // the form-level fields (not part of either picker)
    const el = { form: $('brv-form'), from: $('brv-from-amount'), to: $('brv-to-amount'), change: $('brv-change') };

    /* ── Amount inputs: shown with thousands separators (1,000.00), read back without them ─────────────
       They are text inputs (a number input cannot show commas). What is typed is regrouped as it goes — digits and one dot only, at
       most two decimals, the caret kept where it was — and the amount is padded to two decimals when the field is left. Anything that
       READS an amount strips the commas first (amtRaw); the host page does the same when it saves. */
    const amtRaw  = s => String(s ?? '').replace(/,/g, '').trim();   // "1,000.50" → "1000.50"
    const amtText = v => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? '' : Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    function amtGroup(str) {
        const s = String(str).replace(/[^\d.]/g, '');
        const dot = s.indexOf('.');
        const int = (dot === -1 ? s : s.slice(0, dot)).replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const dec = dot === -1 ? null : s.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        return dec === null ? int : (int || '0') + '.' + dec;
    }
    function wireAmount(input) {
        input.addEventListener('input', () => {
            const before = input.value, caret = input.selectionStart;
            const sig = before.slice(0, caret).replace(/[^\d.]/g, '').length;   // digits / dots left of the caret
            const next = amtGroup(before);
            if (next === before) return;
            input.value = next;
            let pos = 0, seen = 0;
            while (pos < next.length && seen < sig) { if (/[\d.]/.test(next.charAt(pos))) seen++; pos++; }
            input.setSelectionRange(pos, pos);
        });
        input.addEventListener('blur', () => { input.value = amtText(amtRaw(input.value)); });
    }
    wireAmount(el.to);
    wireAmount(el.from);   // disabled and filled in for the user, but kept in the same shape

    // element ids of each picker (the From picker keeps the original ids)
    const FROM_IDS = {
        id: 'brv-line-id',
        unIn: 'brv-unit-input', unClear: 'brv-unit-clear', unList: 'brv-unit-list',
        prIn: 'brv-program-input', prClear: 'brv-program-clear', prList: 'brv-program-list',
        pjIn: 'brv-project-input', pjClear: 'brv-project-clear', pjList: 'brv-project-list',
        reqIn: 'brv-req-input', reqClear: 'brv-req-clear', reqList: 'brv-req-list',
        hint: 'brv-req-hint', reset: 'brv-filter-reset',
        summary: 'brv-req-summary', sumType: 'brv-sum-type', sumTitle: 'brv-sum-title', sumSub: 'brv-sum-sub', sumAmount: 'brv-sum-amount',
    };
    const TO_IDS = {
        id: 'brv-to-line-id',
        unIn: 'brv-to-unit-input', unClear: 'brv-to-unit-clear', unList: 'brv-to-unit-list',
        prIn: 'brv-to-program-input', prClear: 'brv-to-program-clear', prList: 'brv-to-program-list',
        pjIn: 'brv-to-project-input', pjClear: 'brv-to-project-clear', pjList: 'brv-to-project-list',
        reqIn: 'brv-to-req-input', reqClear: 'brv-to-req-clear', reqList: 'brv-to-req-list',
        hint: 'brv-to-req-hint', reset: 'brv-to-filter-reset',
        summary: 'brv-to-req-summary', sumType: 'brv-to-sum-type', sumTitle: 'brv-to-sum-title', sumSub: 'brv-to-sum-sub', sumAmount: 'brv-to-sum-amount',
    };

    /* ── searchable dropdown helper ────────────────────────────────────── */
    // locked: () => true while the field is held to a value it may not change — it never opens, and has no × to clear it
    function combo({ input, list, clear, items, query, empty, onPick, onType, onClear, onBlur, locked = () => false }) {
        let shown = [], active = -1;
        const isOpen = () => !list.hidden;
        const syncClear = () => { if (clear) clear.hidden = !input.value || locked(); };

        function render() {
            shown = items(query());
            list.textContent = '';
            active = -1;
            if (!shown.length) {
                const li = document.createElement('li');
                li.className = 'brv-opt-empty';
                li.textContent = !S.loaded ? 'Loading…' : (empty ? empty() : 'No matches');
                list.appendChild(li);
                return;
            }
            shown.forEach((it, i) => {
                const li = document.createElement('li');
                li.className = 'brv-opt';
                li.setAttribute('role', 'option');
                li.dataset.i = String(i);
                const main = document.createElement('span');
                main.className = 'brv-opt-main';
                main.textContent = it.main;
                li.appendChild(main);
                if (it.status && it.status.name) li.appendChild(paintStatus(document.createElement('span'), it.status.name, it.status.color));
                if (it.sub) {
                    const s = document.createElement('span');
                    s.className = 'brv-opt-sub';
                    s.textContent = it.sub;
                    li.appendChild(s);
                }
                list.appendChild(li);
            });
            if (shown.more > 0) {   // a long list is cut short: say so
                const li = document.createElement('li');
                li.className = 'brv-opt-empty';
                li.textContent = `Showing the first ${shown.length} of ${shown.length + shown.more} — type to narrow down`;
                list.appendChild(li);
            }
        }
        function open()  { if (locked()) return; render(); list.hidden = false; input.setAttribute('aria-expanded', 'true'); }
        function close() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); active = -1; }
        function setActive(i) {
            const opts = list.querySelectorAll('.brv-opt');
            opts.forEach(o => o.classList.remove('is-active'));
            if (!opts.length) { active = -1; return; }
            active = (i + opts.length) % opts.length;
            opts[active].classList.add('is-active');
            opts[active].scrollIntoView({ block: 'nearest' });
        }
        function pick(i) {
            const it = shown[i];
            if (!it) return;
            close();
            onPick(it);
            syncClear();
        }

        input.addEventListener('focus', open);
        input.addEventListener('click', () => { if (!isOpen()) open(); });
        input.addEventListener('input', () => { onType && onType(input.value); syncClear(); open(); });
        input.addEventListener('blur', () => { close(); onBlur && onBlur(); syncClear(); });
        input.addEventListener('keydown', e => {
            if (e.key === 'ArrowDown')      { e.preventDefault(); if (!isOpen()) open(); setActive(active + 1); }
            else if (e.key === 'ArrowUp')   { e.preventDefault(); if (!isOpen()) open(); setActive(active - 1); }
            else if (e.key === 'Enter' && isOpen()) {
                e.preventDefault();                       // never submit the form while picking
                if (active >= 0) pick(active);
                else if (shown.length === 1) pick(0);
            }
            else if (e.key === 'Escape' && isOpen()) { e.preventDefault(); e.stopPropagation(); close(); }
            else if (e.key === 'Tab') close();
        });
        // mousedown (not click) so the input keeps focus and blur never beats the pick
        list.addEventListener('mousedown', e => {
            e.preventDefault();
            const li = e.target.closest('.brv-opt');
            if (li) pick(Number(li.dataset.i));
        });
        if (clear) clear.addEventListener('click', () => { onClear(); syncClear(); input.focus(); });
        document.addEventListener('mousedown', e => { if (!input.parentElement.contains(e.target) && !list.contains(e.target)) close(); });

        return { close, syncClear };
    }

    // The card under a picker (From and To share the same layout): the request's status, the line's account, then — one per line —
    // its request / office / fiscal year, its program › project, its particulars, its approved amount (its suggested_amount) and
    // Revision Amount (when approved revisions changed it), its revised amount (approved + revision) and what CBAs hold against it; the bold amount is its current
    // balance, the remaining balance (revised amount less CBA Requested).
    function renderCard(l, box, statusEl, titleEl, subEl, amountEl) {
        box.hidden = !l;
        if (!l) return;
        paintStatus(statusEl, l.status, l.statusColor);
        titleEl.textContent = titleOf(l);
        const place = [withName(l.programCode, l.programName), withName(l.projectCode, l.projectName)].filter(Boolean).join(' › ') || 'No project yet';
        subEl.textContent = [
            `${l.ref}${l.office ? ' · ' + l.office : ''} · FY ${l.fy}`,
            place,
            l.particulars,
            // the LATEST adjustment (a realignment is − on the From line and + on the To line); the revised amount is the approved amount net of ALL the adjustments, which
            // is shown beside it when there has been more than one
            l.revision !== 0 ? `Approved amount ${peso(l.approved)} · Latest adjustment ${signedPeso(l.latest)}` : '',
            // a line that has never been revised has no revised amount: it shows its approved amount instead
            l.revision !== 0 ? `Revised amount ${peso(l.revised)}${Math.abs(l.latest - l.revision) > 0.004 ? ` (net of all adjustments ${signedPeso(l.revision)})` : ''}` : `Approved amount ${peso(l.approved)}`,
            // the deduction: what approved CBAs hold against the line and RFAs / LAAs have drawn (read from the earmark table)
            l.held !== 0 ? `Less CBA Requested ${peso(l.held)}` : '',
        ].filter(Boolean).join('\n');
        amountEl.textContent = peso(l.current);   // the line's current balance = its remaining balance: revised amount less CBA Requested
    }

    /* ── one picker: filter bar + searchable field + summary card ──────────
       ids       the element ids (FROM_IDS / TO_IDS)
       exclude   () => a line the list must not offer — nor any line that is the same budget line item as it (the To picker excludes the From line's item)
       required  the field is mandatory — native validation until a line is picked. true / false, or a function that says so right now
                 (the To picker: only on the Realignment tab — call sync() when that changes)
       onSelect  (line, { autofill }) after the selection changed
       onClear   the user pressed × on the field (runs just before the selection is cleared)
       year      () => the fiscal year whose budget lines this picker offers (the current year unless told otherwise)
       onUnitChange  the Originating Unit filter was picked or cleared by the user (the From picker tells the To picker, see syncToUnit())
       It also answers unit() — the originating unit it is narrowed to — and lockUnit(unit | null), which holds its Originating Unit
       filter to a given unit (the user can no longer open, type in or clear it) or lets it go again. */
    function makePicker(ids, { exclude = () => null, required = false, requiredMsg = '', onSelect = () => {}, onClear = () => {}, year = () => CURRENT_YEAR, onUnitChange = () => {} } = {}) {
        const isRequired = typeof required === 'function' ? required : () => required;
        const pe = {};
        Object.keys(ids).forEach(k => { pe[k] = $(ids[k]); });

        // unit: null | { key, label, full } (key = the originating office's rc_id) · program: null | { code, label, full }
        // project: null | { code, label, full, program }
        // selected: the picked budget line or null · unitLocked: the unit was imposed (lockUnit()) and cannot be changed here
        const P = { unit: null, program: null, project: null, selected: null, unitLocked: false };

        // every line this picker may offer: the approved lines of ITS year, less the one it must not offer (and what is the same budget line item as it)
        const baseRows = () => {
            const ex = exclude(), y = String(year());
            return S.lines.filter(l => String(l.fy) === y && !(ex && sameItem(l, ex)));
        };

        /* ── filtering ── */
        // Lines that satisfy the active filters. Each dropdown switches off the
        // filter(s) it feeds, so its suggestions only react to the OTHER filters.
        function matchRows({ unit = true, program = true, project = true, q = '' } = {}) {
            const needle = q.toLowerCase();
            return baseRows().filter(l => {
                if (unit && P.unit && l.rcId !== P.unit.key) return false;
                if (program && P.program && l.programCode !== P.program.code) return false;
                if (project && P.project && l.projectCode !== P.project.code) return false;
                if (!needle) return true;
                return searchText(l).includes(needle);
            });
        }

        // The originating units — the offices that filed a request — that have a budget line, by RC code. Reacts to Program / Project, not
        // to itself. A District office says which office it sits under (its parent RC).
        function unitItems(q) {
            const units = new Map();   // rc_id → { name, code, parent, n }
            matchRows({ unit: false }).forEach(l => {
                if (!l.rcId) return;
                const u = units.get(l.rcId) || { name: l.office || l.rcId, code: l.officeCode, parent: l.parentOffice, n: 0 };
                u.n++;
                units.set(l.rcId, u);
            });
            const needle = q.toLowerCase();
            return [...units.entries()]
                .sort(([, a], [, b]) => a.code.localeCompare(b.code, undefined, { numeric: true }) || a.name.localeCompare(b.name))
                .filter(([key, u]) => !needle || `${key} ${u.name} ${u.parent}`.toLowerCase().includes(needle))
                .map(([key, u]) => ({
                    key, label: u.name, full: withName(key, u.name), main: u.name,
                    sub: (u.parent ? `Under ${u.parent} · ` : '') + plural(u.n, 'budget line'),
                }));
        }

        // The programs that have a budget line.
        function programItems(q) {
            const progs = new Map();   // code → { name, n }
            matchRows({ program: false, project: false }).forEach(l => {
                if (!l.programCode) return;
                const p = progs.get(l.programCode) || { name: l.programName, n: 0 };
                p.n++;
                progs.set(l.programCode, p);
            });
            const needle = q.toLowerCase();
            return [...progs.keys()].sort()
                .filter(code => !needle || `${code} ${progs.get(code).name}`.toLowerCase().includes(needle))
                .map(code => {
                    const label = withName(code, progs.get(code).name);
                    return { code, label, main: label, sub: plural(progs.get(code).n, 'budget line') };
                });
        }

        // Projects only — just the picked program's projects when a program is set.
        function projectItems(q) {
            const projs = new Map();   // code → { name, program, programName, n }
            matchRows({ project: false }).forEach(l => {
                if (!l.projectCode) return;
                const p = projs.get(l.projectCode) || { name: l.projectName, program: l.programCode, programName: l.programName, n: 0 };
                p.n++;
                projs.set(l.projectCode, p);
            });
            const needle = q.toLowerCase();
            return [...projs.entries()]
                .sort(([ac, a], [bc, b]) => String(a.program).localeCompare(String(b.program)) || ac.localeCompare(bc))
                .filter(([code, p]) => !needle || `${code} ${p.name} ${p.program}`.toLowerCase().includes(needle))
                .map(([code, p]) => {
                    const label = withName(code, p.name);
                    return {
                        code, label, main: label, program: p.program,
                        // with a program already picked the parent is obvious; otherwise show it
                        sub: (P.program ? '' : `Under ${withName(p.program, p.programName)} · `) + plural(p.n, 'budget line'),
                    };
                });
        }

        const reqItems = q => {
            const all = matchRows({ q });
            const items = all.slice(0, LIST_MAX).map(rowItem);
            items.more = all.length - items.length;
            return items;
        };

        /* ── state → UI ── */
        function refresh() {
            if (S.loaded) {
                const all = baseRows().length;
                pe.hint.textContent = all ? `Showing ${matchRows().length} of ${all} budget lines` : `No approved budget lines for ${year()}`;
            }
            // "Clear filters" shows only while a filter is on — a locked unit does not count: clearing it is not allowed
            pe.reset.hidden = !((P.unit && !P.unitLocked) || P.program || P.project);
        }

        // The native "pick one" message while the field is required and nothing is picked; none otherwise (a hidden, optional field must
        // never leave the form invalid).
        function syncRequired() {
            pe.reqIn.setCustomValidity(isRequired() && !P.selected ? requiredMsg : '');
        }

        // Sets the three filters to where a budget line sits: its originating unit (the office that filed its request), its program and its
        // project — shown exactly as picking them in the filter bar would, and applied the same way (they narrow the list; "Clear filters"
        // drops them). A line with no program / project leaves that filter empty.
        function syncFiltersTo(l) {
            if (!P.unitLocked) P.unit = l.rcId ? { key: l.rcId, label: l.office || l.rcId, full: withName(l.rcId, l.office) } : null;   // a locked unit stays
            P.program = l.programCode ? { code: l.programCode, label: withName(l.programCode, l.programName), full: withName(l.programCode, l.programName) } : null;
            P.project = l.projectCode ? { code: l.projectCode, label: l.projectCode, full: withName(l.projectCode, l.projectName), program: l.programCode } : null;
            showUnit(); showProgram(); showProject();
            [unCombo, prCombo, pjCombo].forEach(c => c.syncClear());
            refresh();
        }

        // Set (or clear) the picked budget line. opts.syncFilters: the user picked this line directly (by its account code, not through the
        // filters), so the filters follow it — see syncFiltersTo().
        function select(line, opts = {}) {
            const ex = exclude();
            if (line && ex && sameItem(line, ex)) line = null;   // never the same budget line item as the other picker
            if (line && P.unitLocked && P.unit && line.rcId !== P.unit.key) line = null;   // never a line of another originating unit than the locked one
            P.selected = line || null;
            pe.id.value = line ? keyOf(line) : '';   // the budget line's id
            pe.reqIn.value = line ? inputLabel(line) : '';
            pe.reqIn.title = line ? shortLabel(line) : '';
            pe.reqClear.hidden = !line;
            if (line && opts.syncFilters) syncFiltersTo(line);
            // native validation message when submitting without a pick
            syncRequired();
            renderCard(P.selected, pe.summary, pe.sumType, pe.sumTitle, pe.sumSub, pe.sumAmount);
            onSelect(P.selected, opts);
        }

        /* ── wire the dropdowns ── */
        // A typed value is only a search; the applied filter changes on pick/clear,
        // and leaving the field restores the applied value.
        // The Program filter shows "code — name" (label); the Project filter shows just the code, with its full "code — name" as the tooltip.
        const showUnit    = () => { pe.unIn.value = P.unit ? P.unit.label : ''; pe.unIn.title = P.unit ? P.unit.full : ''; };
        const showProgram = () => { pe.prIn.value = P.program ? P.program.label : ''; pe.prIn.title = P.program ? P.program.full : ''; };
        const showProject = () => { pe.pjIn.value = P.project ? P.project.label : ''; pe.pjIn.title = P.project ? P.project.full : ''; };
        const unQuery = () => (P.unit && pe.unIn.value === P.unit.label ? '' : pe.unIn.value.trim());
        const prQuery = () => (P.program && pe.prIn.value === P.program.label ? '' : pe.prIn.value.trim());
        const pjQuery = () => (P.project && pe.pjIn.value === P.project.label ? '' : pe.pjIn.value.trim());

        const clearProject = () => { P.project = null; showProject(); pjCombo.syncClear(); };

        // Originating Unit: narrows the list to that office's budget lines (and so what Program / Project offer). Independent of the others —
        // it neither fills in nor clears Program or Project.
        const unCombo = combo({
            input: pe.unIn, list: pe.unList, clear: pe.unClear, items: unitItems, query: unQuery,
            onPick: it => { if (P.unitLocked) return; P.unit = { key: it.key, label: it.label, full: it.full }; showUnit(); refresh(); onUnitChange(); },
            onClear: () => { if (P.unitLocked) return; P.unit = null; showUnit(); refresh(); onUnitChange(); },
            onBlur: () => showUnit(),
            locked: () => P.unitLocked,
        });

        const prCombo = combo({
            input: pe.prIn, list: pe.prList, clear: pe.prClear, items: programItems, query: prQuery,
            onPick: it => {
                P.program = { code: it.code, label: it.label, full: it.label };   // the box reads "101 — Resettlement", not just "101"
                showProgram();
                // a project only makes sense under its own program
                if (P.project && P.project.program !== it.code) clearProject();
                refresh();
            },
            onClear: () => { P.program = null; showProgram(); clearProject(); refresh(); },
            onBlur: () => showProgram(),
        });

        const pjCombo = combo({
            input: pe.pjIn, list: pe.pjList, clear: pe.pjClear, items: projectItems, query: pjQuery,
            empty: () => (P.program && !pjQuery() ? 'No projects under this program' : 'No matches'),
            onPick: it => {
                P.project = { code: it.code, label: it.code, full: it.label, program: it.program };
                showProject();
                // picking a project fills in the program it belongs to
                if (!P.program || P.program.code !== it.program) {
                    P.program = { code: it.program, label: programLabel(it.program), full: programLabel(it.program) };
                    showProgram();
                    prCombo.syncClear();
                }
                refresh();
            },
            onClear: () => { P.project = null; showProject(); refresh(); },
            onBlur: () => showProject(),
        });

        const reqCombo = combo({
            input: pe.reqIn, list: pe.reqList, clear: pe.reqClear, items: reqItems,
            query: () => (P.selected && pe.reqIn.value === inputLabel(P.selected) ? '' : pe.reqIn.value.trim()),
            onPick: it => select(it.row, { autofill: true, syncFilters: true }),   // picked directly: the filters follow the line
            onClear: () => { onClear(); select(null); },
            onBlur: () => { pe.reqIn.value = P.selected ? inputLabel(P.selected) : ''; },
        });

        // Drop every filter. The picked budget line, if any, is left alone — and so is a locked unit, which is not the user's to drop.
        function clearFilters() {
            if (!P.unitLocked) P.unit = null;
            P.program = null; P.project = null;
            showUnit(); showProgram(); showProject();
            [unCombo, prCombo, pjCombo].forEach(c => { c.close(); c.syncClear(); });
            refresh();
            onUnitChange();
        }
        pe.reset.addEventListener('click', clearFilters);

        // The originating unit this picker is narrowed to: its picked line's own office — a line preselected for Edit has no filters
        // set, so the line is what says — else its Originating Unit filter, else null.
        function unit() {
            const l = P.selected;
            if (l && l.rcId) return { key: l.rcId, label: l.office || l.rcId, full: withName(l.rcId, l.office) };
            return P.unit;
        }

        // Hold the Originating Unit filter to `u` ({ key, label, full }): it shows that unit and can no longer be opened, typed in or
        // cleared, and "Clear filters" leaves it alone. null lets it go — the unit that was imposed goes with it. `why` is the tooltip.
        function lockUnit(u, why = '') {
            if (u) {
                // moved to ANOTHER unit: the Program / Project filters were chosen against the old one, so they start over (left alone they
                // would hide every line of the new unit — e.g. the program of the To line that just had to go)
                if (P.unit && P.unit.key !== u.key) { P.program = null; P.project = null; showProgram(); showProject(); prCombo.syncClear(); pjCombo.syncClear(); }
                P.unit = { key: u.key, label: u.label, full: u.full }; P.unitLocked = true;
            }
            else if (P.unitLocked) { P.unit = null; P.unitLocked = false; }
            else return;   // nothing was locked: nothing to let go
            pe.unIn.disabled = P.unitLocked;
            pe.unIn.parentElement.title = P.unitLocked ? why : '';
            unCombo.close(); showUnit(); unCombo.syncClear();
            refresh();
        }

        // filters + pick back to empty
        function reset() {
            lockUnit(null);   // a form reset lets the unit go too
            clearFilters();
            reqCombo.close();
            select(null);
        }

        return { select, selected: () => P.selected, refresh, reset, sync: syncRequired, unit, lockUnit };
    }

    /* ── the two pickers ───────────────────────────────────────────────── */
    let fromPicker, toPicker;   // each one's callbacks look at the other

    fromPicker = makePicker(FROM_IDS, {
        required: true,
        requiredMsg: 'Please select a From budget line from the list.',
        onSelect: (line, { autofill = false } = {}) => {
            // funds can't move from a budget line item to itself (the same account in the same project of the same budget request), so picking a From line that is the
            // same item as the To line drops the To line
            const to = toPicker && toPicker.selected();
            if (line && to && sameItem(to, line)) toPicker.select(null);
            // autofill: true only when the USER picks a line. Preselecting one for Edit
            // must leave the saved From Amount alone.
            if (line && autofill) el.from.value = amtText(amountOf(line));   // From Amount (disabled) = its current amount
            if (toPicker) toPicker.refresh();   // the To list no longer offers the From line, and follows its year
            dropToIfOtherYear();                // a Realignment's To line has to be in the From line's fiscal year
            syncToUnit();                       // ... and in the From line's originating unit
            updateChange();
        },
        // From Amount follows the From line, so clearing the line clears it too
        onClear: () => { el.from.value = ''; },
        // an Originating Unit picked (or cleared) in the From filter carries over to the To picker
        onUnitChange: () => syncToUnit(),
    });
    toPicker = makePicker(TO_IDS, {
        exclude: () => fromPicker && fromPicker.selected(),
        required: () => type === 'REALIGNMENT',   // a Realignment moves funds to it; a Revision has no To line at all
        requiredMsg: 'Please select a To budget line from the list.',
        year: () => toYear(),   // funds only move within one fiscal year: the From line's
        onSelect: () => updateChange(),
    });

    /* ── which year's lines ─────────────────────────────────────────────────────────────────────────────────────────────────────
       There is no Year filter: the From picker offers the CURRENT year's lines. A Realignment moves funds only within one fiscal year, so
       the To picker offers the From line's year — the current year until a From line is picked (for a new request, the same thing).
       A request filed earlier against another year's line still opens, and its To list follows that line's year. The server refuses a
       transfer between years too (BudgetRevisionService::sameYearError()). */
    function toYear() {
        const from = fromPicker && fromPicker.selected();
        return from ? String(from.fy) : CURRENT_YEAR;
    }

    function dropToIfOtherYear() {
        const to = toPicker.selected();
        if (to && String(to.fy) !== toYear()) toPicker.select(null);   // a To line of another year cannot stay
    }

    /* ── which originating unit ─────────────────────────────────────────────────────────────────────────────────────────────────
       A Realignment moves funds within the From line's originating unit, so the To picker's Originating Unit filter is not the user's
       to choose: it follows the From side — the From line's own office once one is picked, else the unit picked in the From filter — and is
       locked to it (greyed, no list, no ×). Until the From side has a unit the To filter is free; clearing the From unit frees it again. A To
       line of another unit does not stay (returns true when it was dropped). The server does not enforce this: it only decides what the form offers. */
    function dropToIfOtherUnit() {
        const to = toPicker.selected(), u = fromPicker.unit();
        if (to && u && to.rcId !== u.key) { toPicker.select(null); return true; }
        return false;
    }

    function syncToUnit() {
        if (!fromPicker || !toPicker) return;
        toPicker.lockUnit(fromPicker.unit(), "Locked to the From budget line's originating unit — a realignment stays within one originating unit");
        dropToIfOtherUnit();
    }

    // The From line may not be left with a negative balance. Its current amount is its remaining balance and approving sets it to To Amount, so it can go down as far as
    // zero and no further (which also keeps the line's revised amount from going below what CBAs / RFAs / LAAs hold). Returns the message, or '' when it is fine
    // (an increase, or a decrease that fits). The server checks the same rule (BudgetRevisionService::fromBalanceError()).
    function fromBalanceError(line, toAmount) {
        if (!line) return '';
        const left = Math.round(Number(toAmount) * 100) / 100;
        if (isNaN(left) || left >= 0) return '';
        return `The From budget line can't go below zero — that would leave its balance at −${peso(-left)}.`;
    }

    const round2 = n => Math.round(n * 100) / 100;

    // What a Realignment's Amount is checked against and taken from: the From line's current amount once it is picked (the server measures a
    // transfer against the live line too), else whatever the (disabled) From Amount field holds. NaN when neither is known yet.
    function moveBase() {
        const line = fromPicker && fromPicker.selected();
        return line ? amountOf(line) : Number(amtRaw(el.from.value) === '' ? NaN : amtRaw(el.from.value));
    }

    // The note for a Realignment Amount that cannot be transferred ('' when it is fine). The amount typed is the amount that MOVES, so it
    // has to be more than zero and no more than the From line's amount (it cannot go below zero). Taking all of it is fine.
    function moveAmountError(amount, fromAmount) {
        const x = round2(Number(amount)), f = round2(Number(fromAmount));
        if (amount === '' || amount === null || amount === undefined || isNaN(x)) return 'Enter the amount to transfer.';
        if (x <= 0) return 'The amount to transfer must be more than zero.';
        if (!isNaN(f) && x > f) return `The amount to transfer must not exceed the From budget line's current balance (${peso(f)}).`;
        return '';
    }

    // The two amounts a request is SAVED with. A Revision stores what was typed (the line's new amount). A Realignment stores the From line's
    // amount at filing and what it becomes once the typed Amount has moved to the To line: to_amount = from_amount − Amount. The amount
    // typed is therefore the amount transferred, and the table / details (From, To, Change = −Amount) and the approval read it back unchanged.
    function amounts() {
        const f = amtRaw(el.from.value), t = amtRaw(el.to.value);
        if (type !== 'REALIGNMENT') return { from_amount: f, to_amount: t };
        const base = moveBase(), x = Number(t);
        if (t === '' || isNaN(x) || isNaN(base)) return { from_amount: f, to_amount: '' };   // incomplete: the checks report it
        return { from_amount: round2(base).toFixed(2), to_amount: round2(base - x).toFixed(2) };
    }

    function updateChange() {
        const f = amtRaw(el.from.value), t = amtRaw(el.to.value);   // without the thousands commas
        const from = fromPicker.selected(), to = toPicker.selected();
        el.to.setCustomValidity('');   // set again below when the amounts are invalid
        if (type === 'SUPPLEMENTAL') { el.change.hidden = true; return; }   // no budget line, no From → To amounts
        const show = (cls, text, invalid) => {
            el.change.hidden = false;
            el.change.className = 'brv-change' + (cls ? ' ' + cls : '');
            el.change.textContent = text;
            if (invalid) el.to.setCustomValidity(text);
        };

        if (type === 'REALIGNMENT') {
            // The Amount is what moves from the From line to the To line. Nothing to say until an amount is typed.
            if (t === '' || isNaN(t)) { el.change.hidden = true; return; }
            const base = moveBase(), x = round2(Number(t));
            const bad = moveAmountError(t, base);
            if (bad) { show('is-down', bad, true); return; }
            // the From line may not be left with a negative balance (checked against what it will become)
            const low = from ? fromBalanceError(from, round2(base - x)) : '';
            if (low) { show('is-down', low, true); return; }
            const fromName = from ? nameOf(from) : 'the From budget line', toName = to ? nameOf(to) : 'the To budget line';
            // once both lines are picked, say what each one goes to
            const lines = from && to
                ? `\n${fromName}: ${peso(amountOf(from))} → ${peso(round2(amountOf(from) - x))}   ·   ${toName}: ${peso(amountOf(to))} → ${peso(round2(amountOf(to) + x))}`
                : '';
            show('is-move', `${peso(x)} moves from ${fromName} to ${toName}${lines}`);
            return;
        }

        if (f === '' || t === '' || isNaN(f) || isNaN(t)) { el.change.hidden = true; return; }
        const d = round2(Number(t) - Number(f));

        // nothing is submitted that would leave the From line negative
        const low = fromBalanceError(from, t);
        if (low) { show('is-down', low, true); return; }

        show(d > 0 ? 'is-up' : d < 0 ? 'is-down' : '', d === 0 ? 'No change' : `${d > 0 ? 'Increase' : 'Decrease'} of ${peso(Math.abs(d))}`);
    }
    el.to.addEventListener('input', updateChange);

    /* ── Revision | Realignment tabs ───────────────────────────────────────
       A Revision changes one budget line's amount, so the To budget line (and the arrow to it) is hidden and emptied; a Realignment
       moves funds, so the To line is shown and required. The wording of the form follows. The host page picks the tab when it opens
       the modal (brvForm.setType) and reads it back from #brv-type when it saves. */
    const tabs = Array.from(document.querySelectorAll('#brv-type-tabs .nha-tab'));
    function setType(next) {
        type = next === 'REALIGNMENT' ? 'REALIGNMENT' : next === 'SUPPLEMENTAL' ? 'SUPPLEMENTAL' : 'REVISION';
        const re = type === 'REALIGNMENT', supp = type === 'SUPPLEMENTAL', t = TYPE_TEXT[type];
        $('brv-type').value = type;
        // Supplemental: the budget-line steps are hidden and DISABLED (a disabled fieldset's fields are not validated, so their required inputs never block the
        // submit), and the Supplemental panel is shown and enabled instead — the other way round on the other two tabs
        $('brv-std').hidden = supp;   $('brv-std').disabled = supp;
        $('brv-supp').hidden = !supp; $('brv-supp').disabled = !supp;
        tabs.forEach(b => {
            const on = b.dataset.type === type;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        $('brv-to-col').hidden = !re;
        $('brv-cob-flow').hidden = !re;
        $('brv-cobrow').classList.toggle('is-single', !re);
        if (!re) toPicker.select(null);   // a Revision has no To line — whatever was picked goes
        toPicker.sync();                  // the To line is required on a Realignment only
        $('brv-intro').textContent = t.intro;
        $('brv-step1-title').textContent = t.step1;
        $('brv-step1-sub').textContent = t.step1Sub;
        $('brv-step2-title').textContent = t.step2;
        $('brv-from-lbl').textContent = t.from;
        $('brv-to-lbl').textContent = t.to;
        $('brv-from-hint').textContent = t.fromHint;
        $('brv-to-hint').textContent = t.toHint;
        $('brv-reason').placeholder = t.reasonPh;
        updateChange();
    }
    $('brv-type-tabs').addEventListener('click', e => {
        const b = e.target.closest('.nha-tab');
        if (!b || b.dataset.type === type) return;
        // The Amount means something else on each tab (a Revision's new amount, a Realignment's amount to transfer), so one typed on the
        // other tab is dropped rather than quietly read as the wrong thing.
        el.to.value = '';
        setType(b.dataset.type);
    });

    function resetUI() {
        fromPicker.reset();
        toPicker.reset();
        setType('REVISION');   // back to the default tab (also refreshes the change chip)
    }
    // the host page calls form.reset() when closing the modal
    el.form.addEventListener('reset', () => setTimeout(resetUI, 0));
    fromPicker.select(null);
    toPicker.select(null);
    setType('REVISION');

    /* ── load data ─────────────────────────────────────────────────────── */
    // Fetch /budget_req/all (every originating unit's for FMD — see IS_FMD) into S.reqs + S.lines; resolves to the [{ value, label }] list of
    // budget requests the host page uses.
    async function loadRows() {
        const res = await fetch(API, { credentials: 'same-origin' });
        // Read the body even on an error status, so the server's own message is shown rather than a bare "HTTP 4xx".
        const json = await res.json().catch(() => null);
        if (!res.ok || !json || !json.success) throw new Error((json && json.message) || (res.ok ? 'Failed to load budget requests.' : 'HTTP ' + res.status));

        // newest year first; within a year by office, then by reference number (BP-2 before BP-10)
        const officeOf = h => h.rc_name || h.rc_code || '';
        S.reqs = (json.data ?? []).slice().sort((a, b) =>
            (b.fiscal_yr - a.fiscal_yr)
            || officeOf(a).localeCompare(officeOf(b))
            || String(a.budget_reference_number).localeCompare(String(b.budget_reference_number), undefined, { numeric: true }));
        // the lines follow that order, then program, project and account
        S.allLines = toLines(S.reqs).map((l, i) => ({ l, i })).sort((a, b) =>
            (a.l.ref === b.l.ref ? 0 : a.i - b.i)
            || a.l.programCode.localeCompare(b.l.programCode) || a.l.projectCode.localeCompare(b.l.projectCode)
            || a.l.accountCode.localeCompare(b.l.accountCode, undefined, { numeric: true }) || a.i - b.i).map(x => x.l);
        S.lines = S.allLines.filter(isApproved);   // what the From / To pickers list
        S.loaded = true;
        fromPicker.refresh();
        toPicker.refresh();
        return S.reqs.map(h => ({ value: String(h.budget_reference_number), label: reqLabel(h) }));
    }

    const ready = (async function () {
        try {
            return await loadRows();
        } catch (e) {
            S.loaded = true;
            [FROM_IDS.hint, TO_IDS.hint].forEach(id => { $(id).textContent = 'Could not load budget lines.'; });
            if (typeof window.brv_toast === 'function') window.brv_toast(e.message, 'error');
            else console.error(e);
            return [];
        }
    })();

    window.brvBudgetReqsReady = ready;
    window.brvForm = {
        ready,
        // Pick the Revision or Realignment tab ('REVISION' | 'REALIGNMENT'); a Revision hides and empties the To budget line.
        setType,
        getType: () => type,
        // The note for a Realignment Amount that cannot be transferred — zero, or more than the From line's amount ('' when it is fine). The page
        // uses it when it saves: moveAmountError(amount typed, From line's amount).
        moveAmountError,
        // { from_amount, to_amount } to save the request with. A Realignment's typed Amount is the amount TRANSFERRED, saved as
        // to_amount = from_amount − Amount; a Revision's is the line's new amount, saved as it is. Both are plain number strings.
        amounts,
        // Preselect the From line and the To line by id (the latter may be omitted / '' / null for none; a line that is no longer on
        // the list — or a revision filed before budget lines were revised, which has none — leaves that picker empty). The host
        // page has already put the saved From/To Amount in the inputs, so refresh the chip too.
        // A saved line is looked up among ALL lines, so a request filed against another year's line still opens with it.
        setBudgetLine: (fromId, toId) => ready.then(() => {
            const find = v => (v === '' || v == null ? null : (S.allLines.find(l => keyOf(l) === String(v)) || null));
            fromPicker.select(find(fromId));   // (locks the To picker's Originating Unit to the From line's)
            const to = find(toId), u = fromPicker.unit();
            const otherUnit = !!(to && u && to.rcId !== u.key);   // a saved Realignment into another originating unit: the To picker refuses it (select())
            toPicker.select(to);
            dropToIfOtherYear();   // a saved Realignment across two years (filed before the same-year rule) loses its To line here — it must be picked again
            if (otherUnit && typeof window.brv_toast === 'function') {
                window.brv_toast("The saved To budget line belongs to another originating unit than the From line, so it was cleared — pick the To line again.", 'warning');
            }
            updateChange();
        }),
        // Re-fetch the budget requests — a line's amount changes when a revision is approved.
        // Keeps the current From / To pick (with its fresh amount) but never touches From Amount,
        // which only follows a user pick. Resolves to the new [{ value, label }] list of requests, or null on failure.
        reload: async () => {
            try {
                const items = await loadRows();
                const fresh = line => (line ? S.allLines.find(l => keyOf(l) === keyOf(line)) || null : null);
                if (fromPicker.selected()) fromPicker.select(fresh(fromPicker.selected()));
                if (toPicker.selected()) toPicker.select(fresh(toPicker.selected()));
                return items;
            } catch (e) {
                console.error(e);
                return null;
            }
        },
    };
})();
</script>

<script>
/* ══════════════════════════════════════════════════════════════════════════
   Supplemental tab (#brv-supp) — NEW projects released by a SARO and not in the approved COB.

   The user picks the SARO (the request's own), then builds the projects the way the Budget Request form does. The request-level row holds the Fiscal Year (read-only: the SARO's),
   the Region (ONE for every project of the request — it is not asked per project) and the Grand Total. Under it, a Program block (Program + optional Sub-Program) and under that a card per
   project — Project (type to search an existing project of the Region, or enter a new one), Project Code (read-only), Location, Type of Fund, Component, Sub-Component, Source of Fund
   (required; a fixed list), Program Source (optional; type to search fims.program_source), ONE Proposed Amount and Supporting Documents (an uploaded
   file ≤ 20 MB or a pasted link each). "+ Add Project" adds a card to a Program, "+ Add Program" adds another Program block. The card's chevron collapses it.
   The Grand Total (the total of ALL the projects' amounts) is what is held to the SARO's amount.
   Project Code is an existing project's own code, or — for a new project — a PREVIEW of the code it is given when the request is approved: GET /project/next-code (program, sub-program,
   the SARO's fiscal year, the Region) answers the next free series and the new projects of that group are numbered from it in filing order. Nothing is reserved; approveSupplemental()
   works the real code out with the same Region. An existing project also shows, under its name, its remaining balance from the preceding fiscal year (GET /budget_req/project-prior-balance).
   The Project field stays disabled until a Region is picked.

   Lists (fetched once, the first time the tab is opened): GET /program/all, /sub_program/all, /fund_tracking/list?type=SARO&fiscal_year=<this year> (only this year's
   SAROs are offered; a saved request whose SARO is of another year still shows that SARO when it is opened for Edit), /responsibility-center/all (the Regional offices are
   the Regions), /type_of_fund/all, /component_type/all (without "COE", which is a request type of its own on the Budget Request form) and /program_source/all. A card's
   Sub-Component is disabled until its Component is picked, then loads that Component's own list: GET /sub_component_type/all?component=<name> (once per Component).
   The Project field searches GET /project/all?search=&program_code=&sub_program_code=&rc_id=
   as the user types. Picking a SARO whose sub-program is known fills the first empty Program block. The fiscal year is not asked for: the server takes it from the SARO.
   Removing a SAVED document of an existing project is immediate (DELETE /budget_revision/attachment/delete/{id}, after a confirm); every other change is sent with Save.

   The host page (budget-revision-page.php) uses it through window.brvSupp:
     ready()     → promise, resolves once the lists are loaded
     reset()     → empties the panel (the form's reset event does it too)
     fill(row)   → shows a saved request (the row read from /budget_revision/read/{id}, with its projects[] and their supporting_documents[]) for Edit
     payload()   → the body to save with: { request_type: 'SUPPLEMENTAL', fund_tracking_id, projects[], reason }; a project's new files are referenced by file_index
     files()     → the File objects those file_index values point at (call after payload()); empty = a plain JSON save is enough, otherwise send multipart FormData
     validate()  → '' or the message of what is wrong (the server checks everything again)
══════════════════════════════════════════════════════════════════════════ */
(function () {
    const $ = id => document.getElementById(id);
    const BASE = '<?php echo $_brv_form_api; ?>';
    // The SARO dropdown lists only this year's SAROs (fims.fund_tracking.fiscal_year = this year, by the server's date — the same CURRENT_YEAR the budget-line pickers use).
    const CURRENT_YEAR = '<?php echo date('Y'); ?>';
    const peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const amtRaw = s => String(s ?? '').replace(/,/g, '').trim();
    const amtText = v => (v === '' || v === null || v === undefined || isNaN(Number(v)) ? '' : Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
    // Regroup what is typed into a Proposed Amount as it goes: digits and one dot only, at most two decimals, thousands commas added (1000 → 1,000).
    function amtGroup(str) {
        const s = String(str).replace(/[^\d.]/g, '');
        const dot = s.indexOf('.');
        const int = (dot === -1 ? s : s.slice(0, dot)).replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const dec = dot === -1 ? null : s.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        return dec === null ? int : (int || '0') + '.' + dec;
    }
    const round2 = n => Math.round(n * 100) / 100;
    const DOC_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif'];   // keep in sync with BudgetRevisionService::ATTACHMENT_ALLOWED_EXT
    const DOC_MAX = 20 * 1024 * 1024;                                                       // … and ATTACHMENT_MAX_BYTES

    const saro = $('brv-sp-saro'), saroCard = $('brv-sp-saro-card'), pblocks = $('brv-sp-pblocks');
    const total = $('brv-sp-total'), note = $('brv-sp-note'), hint = $('brv-sp-hint');
    const region = $('brv-sp-region'), fyEl = $('brv-sp-fy');   // the request-level Region and (read-only) Fiscal Year

    // the lists; extra: the SARO of a request opened for Edit when it is not on this year's list (an earlier year's, or deleted since) — kept apart so it never joins the list for the next request
    const S = { programs: [], subs: [], saros: [], regions: [], funds: [], components: [], programSources: [], extra: null, ready: false, loading: null };
    // Source of Fund is a fixed list (plain text on the budget line) — keep in sync with BudgetLineItemService::SOURCE_OF_FUND_OPTIONS and the Budget Request form
    const SOURCE_FUNDS = [['BEGINNING BALANCE', 'Beginning Balance'], ['NEW FUNDS', 'New Funds'], ['ACCOUNTS PAYABLE', 'Accounts Payable']];
    const NO_SARO_YET = `There is no SARO for FY ${CURRENT_YEAR} in Fund Tracking yet.`;
    let seq = 0, lastFiles = [];

    function toast(msg, type) { if (typeof window.brv_toast === 'function') window.brv_toast(msg, type); }

    // The API wants the JWT PHPMaker puts on the page (ew.API_JWT_TOKEN), as the host page's own requests send it.
    function authHeaders() {
        const h = {};
        if (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) h[ew.API_JWT_AUTHORIZATION_HEADER || 'X-Authorization'] = 'Bearer ' + ew.API_JWT_TOKEN;
        return h;
    }
    async function getList(url) {
        const res = await fetch(url, { credentials: 'same-origin', headers: authHeaders() });
        const json = await res.json().catch(() => null);
        if (!res.ok || !json || !json.success) throw new Error((json && json.message) || 'HTTP ' + res.status);
        return json.data ?? [];
    }

    /* ── the blocks and cards ── */
    const pblockEls = () => Array.from(pblocks.querySelectorAll('.brv-sp-pblock'));
    const cardsOf = pb => Array.from(pb.querySelectorAll('.brv-sp-card'));
    const allCards = () => Array.from(pblocks.querySelectorAll('.brv-sp-card'));

    function fillSelect(sel, placeholder, items, valueKey, labelFn, keep) {
        sel.innerHTML = `<option value="">${esc(placeholder)}</option>` + items.map(i => `<option value="${esc(i[valueKey])}">${esc(labelFn(i))}</option>`).join('');
        sel.value = items.some(i => String(i[valueKey]) === String(keep)) ? String(keep) : '';
    }
    const fillPrograms = (sel, keep = '') => fillSelect(sel, 'Select a program', S.programs, 'program_code', p => `${p.program_code} — ${p.program_name}`, keep);
    function fillSubs(sel, programCode, keep = '') {
        fillSelect(sel, '— None —', programCode ? S.subs.filter(s => s.program_code === programCode) : [], 'sub_program_code', s => `${s.sub_program_code} — ${s.sub_program_name}`, keep);
    }
    // the request's ONE Region: every project is filed under it (its project search and its generated code follow it)
    const fillRegion = (keep = region.value) => fillSelect(region, '— Select region —', S.regions, 'rc_id', rc => rc.rc_name, keep);
    // Component: "COE" is a request type of its own on the Budget Request form (Personnel Services / MOOE), not the component of a project, so it is not offered here either
    const projectComponents = () => S.components.filter(c => String(c.name ?? '').trim().toUpperCase() !== 'COE');
    function fillCardLists(card, keep = {}) {
        const v = sel => card.querySelector(sel).value;
        fillSelect(card.querySelector('.brv-sp-fund'), '— Select type of fund —', S.funds, 'type_of_fund_id', f => f.name, keep.type_of_fund_id ?? v('.brv-sp-fund'));
        fillSelect(card.querySelector('.brv-sp-comp'), '— None —', projectComponents(), 'component_type_id', c => c.name, keep.component_id ?? v('.brv-sp-comp'));
        // the Sub-Component list is not filled here: it depends on the Component picked (syncSubComponent())
    }

    /* ── Component → Sub-Component, as on the Budget Request form ──
       The Sub-Component is disabled ("— Select component first —") until a Component is picked; then only that Component's own Sub-Components are offered — the server narrows the
       list (GET /sub_component_type/all?component=<name>: Other-Capital Outlay, Capital Outlay or COE each have their own bucket). Changing the Component keeps the Sub-Component picked
       when the new Component also offers it, and lets it go otherwise. The lists are asked for once per Component. */
    const componentName = id => (S.components.find(c => String(c.component_type_id) === String(id)) || {}).name || '';
    const SUB_LISTS = new Map();   // component name (upper case) -> promise of its Sub-Components
    function subComponentsOf(name) {
        const key = String(name).trim().toUpperCase();
        if (!SUB_LISTS.has(key)) SUB_LISTS.set(key, getList(BASE + '/sub_component_type/all?' + new URLSearchParams({ component: name })).catch(e => { SUB_LISTS.delete(key); throw e; }));
        return SUB_LISTS.get(key);
    }
    function syncSubComponent(card, keep = '') {
        const sub = card.querySelector('.brv-sp-subcomp'), comp = card.querySelector('.brv-sp-comp').value, my = sub._seq = (sub._seq || 0) + 1;
        if (!comp) {
            sub.innerHTML = '<option value="">— Select component first —</option>';
            sub.value = '';
            sub.disabled = true;
            return Promise.resolve();
        }
        sub.disabled = false;
        if (sub.options.length < 2) sub.innerHTML = '<option value="">— None —</option>';   // was waiting for a Component: it is a plain optional field now
        return subComponentsOf(componentName(comp))
            .then(list => { if (my === sub._seq) fillSelect(sub, '— None —', list, 'sub_component_type_id', c => c.name, keep); })   // a newer Component pick has been made since: its answer wins
            .catch(e => toast('Could not load the sub-components: ' + e.message, 'error'));
    }
    // the lists arrived after the blocks were drawn (the panel is drawn before the tab is first opened): fill what is on screen, keeping what was picked
    function refillAll() {
        fillRegion();
        pblockEls().forEach(pb => {
            const ps = pb.querySelector('.brv-sp-program'), ss = pb.querySelector('.brv-sp-subprogram');
            const p = ps.value, sub = ss.value;
            fillPrograms(ps, p); fillSubs(ss, ps.value, sub);
            cardsOf(pb).forEach(c => { fillCardLists(c); syncSubComponent(c, c.querySelector('.brv-sp-subcomp').value); });
        });
    }

    /* ── SARO: narrowed by the Programs / Sub-Programs picked below ── */
    const findSaro = id => S.saros.find(s => String(s.id) === String(id)) || (S.extra && String(S.extra.id) === String(id) ? S.extra : null);
    const selSaro = () => findSaro(saro.value);
    const saroOption = s => `<option value="${esc(s.id)}">${esc(s.reference_id)}${s.fiscal_year ? ' — FY ' + esc(s.fiscal_year) : ''}${Number(s.amount) > 0 ? ' — ' + peso(s.amount) : ''}</option>`;
    // A SARO is tied to a program only through its sub-program (fims.fund_tracking.sub_program holds a sub-program code). With several Program blocks it is listed when it
    // fits ANY of them: a picked Sub-Program keeps the SAROs of that sub-program, a Program alone those of any of its sub-programs. A SARO with no sub-program is only
    // listed while no Program is picked at all.
    function saroMatches(s) {
        const picked = pblockEls().map(pb => [pb.querySelector('.brv-sp-program').value, pb.querySelector('.brv-sp-subprogram').value]).filter(p => p[0]);
        if (!picked.length) return true;
        const code = String(s.sub_program ?? '').trim();
        const sp = S.subs.find(x => x.sub_program_code === code);
        return picked.some(([prog, sub]) => (sub ? code === sub : !!sp && sp.program_code === prog));
    }
    // Rebuilds the SARO dropdown from this year's SAROs that fit; $keepId (a request's own SARO, when it is opened for Edit) is listed even when it does not fit. Returns how many are listed.
    function fillSaros(keepId = '') {
        const list = S.saros.filter(saroMatches);
        const kept = keepId ? findSaro(keepId) : null;
        if (kept && !list.includes(kept)) list.push(kept);
        saro.innerHTML = '<option value="">Select a SARO</option>' + list.map(saroOption).join('');
        return list.length;
    }
    // A Program / Sub-Program changed: narrow the SAROs. The one that was picked stays only if it still fits — otherwise it is cleared, with its card.
    function refreshSaros() {
        const cur = selSaro();
        const keep = cur && saroMatches(cur) ? String(cur.id) : '';
        const n = fillSaros(keep);
        saro.value = keep;
        renderSaro();
        updateTotal();
        if (S.ready && S.saros.length) hint.textContent = n === 0 ? 'No SARO for FY ' + CURRENT_YEAR + ' is tagged to the Program / Sub-Program picked.' : '';
    }
    // "2015-12-23" → "12-23-2015", as a SARO is written ("SARO NO. … dtd. 12-23-2015")
    const fmtDate = d => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(d || '')); return m ? `${m[2]}-${m[3]}-${m[1]}` : ''; };
    function renderSaro() {
        const s = selSaro();
        saroCard.hidden = !s;
        if (s) {
            const dt = fmtDate(s.date);
            saroCard.innerHTML = `<div class="brv-sp-saro-top"><span class="nha-bdg nha-bdg-blue">SARO</span> <strong>SARO NO. ${esc(s.reference_id)}${dt ? ' dtd. ' + esc(dt) : ''}</strong></div>`
                + `<div class="brv-sp-saro-sub">${s.fiscal_year ? 'FY ' + esc(s.fiscal_year) + ' · ' : ''}Released through Fund Tracking</div>`
                + (Number(s.amount) > 0 ? `<div>SARO amount <strong>${peso(s.amount)}</strong></div>` : '');
        }
        syncFiscalYear();
    }
    // The Fiscal Year is not asked for: the server takes it from the SARO, so the field shows the picked SARO's (this year's until one is picked). Its change moves
    // the generated project codes (the year is in them) and the prior-year balances (the year before it).
    const fiscalYear = () => { const s = selSaro(); return s && s.fiscal_year ? String(s.fiscal_year) : CURRENT_YEAR; };
    function syncFiscalYear() {
        const fy = fiscalYear();
        if (fyEl.value === fy) return;
        fyEl.value = fy;
        refreshCodes();
        allCards().forEach(refreshPrior);
    }
    saro.addEventListener('change', () => {
        // a SARO that names a known sub-program tells the program too — filled into the first Program block that has none yet
        const s = selSaro();
        const sp = s && s.sub_program ? S.subs.find(x => x.sub_program_code === String(s.sub_program).trim()) : null;
        const empty = sp ? pblockEls().find(pb => !pb.querySelector('.brv-sp-program').value) : null;
        if (empty) {
            const ps = empty.querySelector('.brv-sp-program'), ss = empty.querySelector('.brv-sp-subprogram');
            ps.value = sp.program_code; fillSubs(ss, sp.program_code, sp.sub_program_code);
            refreshSaros(); const keep = String(s.id); if (findSaro(keep)) { saro.value = keep; renderSaro(); }
            return;
        }
        renderSaro();
        updateTotal();
    });

    /* ── totals ── */
    const cardAmount = c => { const n = Number(amtRaw(c.querySelector('.brv-sp-amount').value)); return isNaN(n) ? 0 : n; };
    const itemsTotal = () => round2(allCards().reduce((sum, c) => sum + cardAmount(c), 0));
    function updateTotal() {
        const t = itemsTotal(), s = selSaro(), cap = s ? Number(s.amount) : 0;
        total.value = amtText(t) || '0.00';
        if (s && cap > 0 && t > cap + 0.004) {
            note.hidden = false;
            note.textContent = `The total (${peso(t)}) is more than the SARO's amount (${peso(cap)}).`;
        } else {
            note.hidden = true;
            note.textContent = '';
        }
    }
    // a lone Program block / a lone project card has nothing to be removed down to
    function updateRemoveButtons() {
        const blocks = pblockEls();
        blocks.forEach(pb => {
            pb.querySelector('.brv-sp-pblock-rm').hidden = blocks.length < 2;
            const cards = cardsOf(pb);
            cards.forEach(c => { c.querySelector('.brv-sp-card-rm').hidden = cards.length < 2; });
        });
    }

    /* ── the Project field: type to search an existing project, or enter a new one ── */
    const usedCodes = except => allCards().filter(c => c !== except && c._match).map(c => c._match.code);
    // an existing project picked: its own code shows in Project Code (refreshCodes()) and its prior-year balance under the field
    function setMatch(card, p) {
        card._match = { code: p.project_code, name: p.project_name, rc_id: p.rc_id || '', label: `${p.project_code} — ${p.project_name}` };
        refreshCodes();
        refreshPrior(card);
    }
    function clearMatch(card) {
        if (!card._match) return;
        card._match = null;
        refreshPrior(card);
        refreshCodes();
    }

    /* The Project field needs the request's Region: the search is filtered to it and a new project's code carries it, so there is nothing valid to type until it is picked
       (the same as the Budget Request form). */
    function syncProjectInputs() {
        const has = !!region.value;
        allCards().forEach(c => {
            const inp = c.querySelector('.brv-sp-name');
            inp.disabled = !has;
            inp.placeholder = has ? 'Type to search or add a new project…' : 'Select a region first';
        });
    }

    /* ── Project Code: read-only — an existing project's own, or a PREVIEW of what GlobalService::generateProjectCode() gives a new one when the request is approved ──
       A new project's code is <fiscal year>-<region>-<program>-<sub-program>-<series>. The server is asked once per (program, sub-program, region, fiscal year) — GET /project/next-code
       answers the next free series — and the new projects of that group are numbered from it in the order they are approved (the Program blocks, then the cards, as filed), as
       approveSupplemental() creates them one after another. Nothing is reserved: the real code is worked out at approval, and may differ if a project was created in between. */
    const CODE_CACHE = new Map();   // "program|sub|region|fy" -> { prefix, first } | 'loading' | 'error'
    function refreshCodes() {
        const rc = region.value, fy = fiscalYear(), used = new Map();
        allCards().forEach(c => {
            const view = c.querySelector('.brv-sp-codeview');
            if (c._match) { view.value = c._match.code; return; }
            view.value = '';
            const pb = c.closest('.brv-sp-pblock'), program = pb.querySelector('.brv-sp-program').value, sub = pb.querySelector('.brv-sp-subprogram').value;
            if (!program) { view.placeholder = 'Select a program first'; return; }
            if (!rc) { view.placeholder = 'Select a region first'; return; }
            const key = [program, sub, rc, fy].join('|'), e = CODE_CACHE.get(key);
            if (e && e.prefix) {
                const i = used.get(key) || 0;
                used.set(key, i + 1);
                view.value = e.prefix + String(e.first + i).padStart(4, '0');
                return;
            }
            view.placeholder = e === 'error' ? 'Code unavailable' : 'Generating…';
            if (!e) fetchCode(key, program, sub, rc, fy);
        });
    }
    async function fetchCode(key, program, sub, rc, fy) {
        CODE_CACHE.set(key, 'loading');
        try {
            const params = new URLSearchParams({ program_code: program, sub_program_code: sub, fiscal_yr: fy, rc_id: rc });
            const res = await fetch(BASE + '/project/next-code?' + params, { credentials: 'same-origin', headers: authHeaders() });
            const json = await res.json().catch(() => null);
            if (!res.ok || !json || !json.success) throw new Error((json && json.message) || 'HTTP ' + res.status);
            const m = String(json.data.project_code).match(/^(.*-)(\d{4})$/);
            if (!m) throw new Error('Unexpected project code.');
            CODE_CACHE.set(key, { prefix: m[1], first: parseInt(m[2], 10) });
        } catch (e) {
            CODE_CACHE.set(key, 'error');   // shown as "Code unavailable" until the Program / Sub-Program / Region is touched again (codeInputsChanged())
        }
        refreshCodes();
    }
    // the Program / Sub-Program / Region changed (or a card came or went, which moves the numbering): preview again, and give a failed lookup another try
    function codeInputsChanged() {
        CODE_CACHE.forEach((v, k) => { if (v === 'error') CODE_CACHE.delete(k); });
        refreshCodes();
    }

    // An existing project's own remaining balance from the fiscal year before this request's — GET /budget_req/project-prior-balance. A reference only (never written into
    // the Proposed Amount); hidden for a new project, or when the project had no approved request that year.
    async function refreshPrior(card) {
        const el = card.querySelector('.brv-sp-prior'), my = card._priorSeq = (card._priorSeq || 0) + 1;
        const hide = () => { el.hidden = true; el.textContent = ''; };
        if (!card._match) { hide(); return; }
        try {
            const params = new URLSearchParams({ project_code: card._match.code, fiscal_yr: fiscalYear() });
            const res = await fetch(BASE + '/budget_req/project-prior-balance?' + params, { credentials: 'same-origin', headers: authHeaders() });
            const json = await res.json().catch(() => null);
            if (my !== card._priorSeq) return;   // a newer pick / year has been asked for since
            const d = json && json.success ? json.data : null;
            if (!d || !d.found) { hide(); return; }
            el.textContent = `FY ${d.fiscal_yr} remaining balance: ₱${amtText(d.available_amount) || '0.00'}`;
            el.hidden = false;
        } catch (e) { if (my === card._priorSeq) hide(); }
    }
    function onNameInput(card) {
        const v = card.querySelector('.brv-sp-name').value.trim();
        const hit = card._opts && card._opts.get(v);
        if (hit && !usedCodes(card).includes(hit.project_code)) setMatch(card, hit);
        else if (card._match && v !== card._match.label) clearMatch(card);
        clearTimeout(card._timer);
        card._timer = setTimeout(() => searchProjects(card), 250);
    }
    async function searchProjects(card) {
        const pb = card.closest('.brv-sp-pblock');
        // the search needs the Program and the request's Region: only that Region's projects are offered (the server filters by rc_id)
        if (!pb || !pb.querySelector('.brv-sp-program').value || !region.value) { card.querySelector('.brv-sp-dl').innerHTML = ''; card._opts = new Map(); return; }
        const v = card.querySelector('.brv-sp-name').value.trim();
        const params = new URLSearchParams({ search: card._match ? '' : (v.includes(' — ') ? '' : v), program_code: pb.querySelector('.brv-sp-program').value, sub_program_code: pb.querySelector('.brv-sp-subprogram').value, rc_id: region.value });
        try {
            const list = await getList(BASE + '/project/all?' + params);
            const used = usedCodes(card);
            card._opts = new Map(list.filter(p => !used.includes(p.project_code)).map(p => [`${p.project_code} — ${p.project_name}`, p]));
            card.querySelector('.brv-sp-dl').innerHTML = Array.from(card._opts.keys()).slice(0, 12).map(l => `<option value="${esc(l)}"></option>`).join('');
            const hit = card._opts.get(card.querySelector('.brv-sp-name').value.trim());
            if (hit && !card._match) setMatch(card, hit);
        } catch (e) { /* a failed search just offers no suggestions: the typed name is still a new project */ }
    }

    /* ── Supporting Documents ── */
    function syncDocTable(card) {
        const tbl = card.querySelector('.brv-sp-doctbl');
        tbl.hidden = !tbl.querySelector('tbody tr');
    }
    // opts: { mode: 'upload'|'link', name?, attachmentId?, viewUrl?, link? }
    function addDocRow(card, opts) {
        const tr = document.createElement('tr');
        tr.dataset.mode = opts.mode;
        if (opts.attachmentId) tr.dataset.attachmentId = opts.attachmentId;
        const open = opts.viewUrl ? `<a href="${esc(opts.viewUrl)}" target="_blank" rel="noopener" class="brv-sp-docopen">Open ↗</a>` : '';
        const panel = opts.mode === 'link'
            ? `<div class="brv-sp-docpanel"><input type="text" class="brv-in brv-sp-doclink" value="${esc(opts.link || '')}" placeholder="https://drive.google.com/…" aria-label="Link">${open}</div>`
            : opts.attachmentId
                ? `<div class="brv-sp-docpanel"><span class="brv-sp-docfile">${esc(opts.name || 'Saved file')}</span>${open}</div>`
                : '<div class="brv-sp-docpanel"><input type="file" class="brv-sp-docinput" hidden accept=".' + DOC_EXT.join(',.') + '">'
                    + '<button type="button" class="brv-sp-docpick">Choose File</button><span class="brv-sp-docfile"></span></div>';
        tr.innerHTML = `<td><input type="text" class="brv-in brv-sp-docname" value="${esc(opts.name || '')}" placeholder="Document name" aria-label="Document name"></td><td>${panel}</td>`
            + '<td><button type="button" class="brv-sp-docrm" title="Remove document" aria-label="Remove document">&times;</button></td>';
        card.querySelector('.brv-sp-doctbody').appendChild(tr);
        syncDocTable(card);

        const input = tr.querySelector('.brv-sp-docinput');
        if (input) {
            tr.querySelector('.brv-sp-docpick').addEventListener('click', () => input.click());
            input.addEventListener('change', () => {
                const f = input.files && input.files[0];
                if (!f) return;
                const ext = f.name.split('.').pop().toLowerCase();
                if (!DOC_EXT.includes(ext)) { toast('File type not allowed. Accepted: ' + DOC_EXT.join(', '), 'error'); input.value = ''; return; }
                if (f.size > DOC_MAX) { toast('File too large — max is ' + (DOC_MAX / 1024 / 1024) + ' MB.', 'error'); input.value = ''; return; }
                tr._file = f;
                const nm = tr.querySelector('.brv-sp-docname');
                if (!nm.value.trim()) nm.value = f.name.replace(/\.[^.]+$/, '');
                tr.querySelector('.brv-sp-docfile').textContent = f.name;
                tr.querySelector('.brv-sp-docpick').textContent = 'Re-select';
            });
        }
        tr.querySelector('.brv-sp-docrm').addEventListener('click', async () => {
            const id = tr.dataset.attachmentId;
            if (id) {
                // a document that is already saved is removed at once, not with Save
                if (!window.confirm('Delete this document now? This cannot be undone.')) return;
                try {
                    const res = await fetch(BASE + '/budget_revision/attachment/delete/' + id, { method: 'DELETE', credentials: 'same-origin', headers: authHeaders() });
                    const json = await res.json().catch(() => null);
                    if (!res.ok || !json || !json.success) throw new Error((json && json.message) || 'Failed to delete the document.');
                    toast('Document deleted successfully.', 'success');
                } catch (e) { toast(e.message, 'error'); return; }
            }
            tr.remove();
            syncDocTable(card);
        });
        return tr;
    }
    // this card's supporting_documents for the body; each new file is pushed onto `files` and referenced by its running index (doc_file_N of the multipart upload)
    function docsOf(card, files) {
        const docs = [];
        card.querySelectorAll('.brv-sp-doctbody tr').forEach(tr => {
            const name = tr.querySelector('.brv-sp-docname').value.trim();
            if (tr.dataset.attachmentId) docs.push({ attachment_id: Number(tr.dataset.attachmentId), document_name: name });
            else if (tr.dataset.mode === 'upload' && tr._file) { docs.push({ file_index: files.length, document_name: name }); files.push(tr._file); }
            else if (tr.dataset.mode === 'link') {
                const link = tr.querySelector('.brv-sp-doclink').value.trim();
                if (link) docs.push({ link, document_name: name });
            }
        });
        return docs;
    }

    /* ── Program Source: type to search a flat list of named source programs / projects ──
       The visible input is the search box (focusing it lists everything, typing narrows it); picking an entry keeps its id on the card (card._ps). The id is let go
       the moment the text stops being that entry's name. Optional — an empty box is fine; text that is not a pick is not (validate()). */
    function wireProgramSource(card) {
        const input = card.querySelector('.brv-sp-ps-name'), menu = card.querySelector('.brv-sp-ps-menu');
        let shown = [], active = -1;
        const close = () => { menu.hidden = true; active = -1; };
        const pick = item => {
            card._ps = { id: item.program_source_id, name: item.name };
            input.value = item.name; input.title = item.name;
            close();
        };
        const mark = i => {
            active = i;
            Array.from(menu.querySelectorAll('.brv-sp-ps-opt')).forEach((el, n) => el.classList.toggle('is-active', n === i));
            const el = menu.querySelector('.brv-sp-ps-opt.is-active');
            if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
        };
        const open = () => {
            const q = input.value.trim().toLowerCase();
            // a picked entry's own name is not a search: the whole list is offered, so the pick can be changed
            const all = q && !(card._ps && input.value === card._ps.name) ? S.programSources.filter(x => String(x.name).toLowerCase().includes(q)) : S.programSources;
            shown = all.slice(0, 50);
            menu.innerHTML = shown.length
                ? shown.map((x, i) => `<div class="brv-sp-ps-opt" role="option" data-i="${i}">${esc(x.name)}</div>`).join('')
                : `<div class="brv-sp-ps-none">${S.ready ? 'No matching program source.' : 'Loading…'}</div>`;
            active = -1;
            menu.hidden = false;
        };
        input.addEventListener('focus', open);
        input.addEventListener('input', () => {
            if (card._ps && input.value !== card._ps.name) { card._ps = null; input.title = ''; }
            open();
        });
        input.addEventListener('blur', close);
        input.addEventListener('keydown', e => {
            if (e.key === 'Escape' && !menu.hidden) { e.stopPropagation(); close(); return; }
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (menu.hidden) open();
                if (shown.length) mark(e.key === 'ArrowDown' ? (active + 1) % shown.length : (active - 1 + shown.length) % shown.length);
            } else if (e.key === 'Enter' && !menu.hidden && active >= 0 && shown[active]) {
                e.preventDefault();   // picks the highlighted entry; it must not submit the form
                pick(shown[active]);
            }
        });
        // mousedown (not click) with preventDefault: the input keeps focus, so its blur does not close the menu before the pick lands
        menu.addEventListener('mousedown', e => {
            e.preventDefault();
            const el = e.target.closest('.brv-sp-ps-opt');
            if (el && shown[Number(el.dataset.i)]) pick(shown[Number(el.dataset.i)]);
        });
    }

    /* ── a project card ── prefill: { supplemental_project_id, project_code, project_name, rc_id, location, type_of_fund_id, component_id, sub_component_id, source_of_fund, program_source_id, program_source_name, proposed_amount, supporting_documents } */
    function addCard(pb, prefill) {
        const p = prefill || {}, n = ++seq;
        const card = document.createElement('div');
        card.className = 'brv-sp-card';
        card._pid = p.supplemental_project_id || null;
        card._match = null; card._opts = new Map(); card._ps = null;
        card.innerHTML =
            '<div class="brv-sp-card-hd">'
            + '<button type="button" class="brv-sp-toggle" title="Collapse" aria-label="Collapse project"><svg width="24" height="24" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg></button>'
            + `<div class="brv-sp-card-project"><label class="brv-lbl" for="brv-sp-nm-${n}">Project <span class="brv-req">*</span></label>`
            +   `<input type="text" class="brv-in brv-sp-name" id="brv-sp-nm-${n}" list="brv-sp-dl-${n}" maxlength="255" autocomplete="off" placeholder="Type to search or add a new project…"><datalist class="brv-sp-dl" id="brv-sp-dl-${n}"></datalist>`
            +   '<p class="brv-sp-prior" hidden></p></div>'
            + `<div class="brv-sp-card-code"><label class="brv-lbl" for="brv-sp-cd-${n}">Project Code</label><input type="text" class="brv-in brv-sp-codeview" id="brv-sp-cd-${n}" readonly tabindex="-1" placeholder="Select a program first"></div>`
            + `<div class="brv-sp-card-loc"><label class="brv-lbl" for="brv-sp-lc-${n}">Location</label><input type="text" class="brv-in brv-sp-loc" id="brv-sp-lc-${n}" maxlength="255" autocomplete="off" placeholder="e.g. Brgy. San Jose, Quezon City"></div>`
            + '<button type="button" class="brv-sp-card-rm" title="Remove project" aria-label="Remove project">&times;</button>'
            + '</div>'
            + '<div class="brv-sp-card-body"><div class="brv-sp-row6">'
            +   `<div><label class="brv-lbl" for="brv-sp-tf-${n}">Type of Fund <span class="brv-req">*</span></label><select class="brv-in brv-sp-fund" id="brv-sp-tf-${n}"><option value="">— Select type of fund —</option></select></div>`
            +   `<div><label class="brv-lbl" for="brv-sp-cp-${n}">Component</label><select class="brv-in brv-sp-comp" id="brv-sp-cp-${n}"><option value="">— None —</option></select></div>`
            +   `<div><label class="brv-lbl" for="brv-sp-sc-${n}">Sub-Component</label><select class="brv-in brv-sp-subcomp" id="brv-sp-sc-${n}" disabled><option value="">— Select component first —</option></select></div>`
            +   `<div><label class="brv-lbl" for="brv-sp-sf-${n}">Source of Fund <span class="brv-req">*</span></label><select class="brv-in brv-sp-srcfund" id="brv-sp-sf-${n}"><option value="">— Select source of fund —</option>`
            +     SOURCE_FUNDS.map(([v, l]) => `<option value="${esc(v)}">${esc(l)}</option>`).join('') + '</select></div>'
            +   `<div class="brv-sp-ps"><label class="brv-lbl" for="brv-sp-ps-${n}">Program Source</label><input type="text" class="brv-in brv-sp-ps-name" id="brv-sp-ps-${n}" autocomplete="off" placeholder="Type to search…"><div class="brv-sp-ps-menu" role="listbox" hidden></div></div>`
            +   `<div><label class="brv-lbl" for="brv-sp-am-${n}">Proposed Amount <span class="brv-req">*</span></label><div class="brv-sp-amtwrap"><span class="brv-sp-amtpre">₱</span><input type="text" inputmode="decimal" class="brv-in brv-sp-amount" id="brv-sp-am-${n}" autocomplete="off" placeholder="0.00"></div></div>`
            + '</div>'
            + '<div class="brv-sp-docs"><p class="brv-sp-docs-title">Supporting Documents</p><p class="brv-sp-docs-hint">Upload a file (≤20 MB — PDF, Word, Excel, or image) or paste a link per document.</p>'
            +   '<table class="brv-sp-doctbl" hidden><thead><tr><th>Document Name</th><th>Attachment</th><th></th></tr></thead><tbody class="brv-sp-doctbody"></tbody></table>'
            +   '<div class="brv-sp-docactions"><button type="button" class="brv-sp-ghost brv-sp-doc-upload">+ Upload File</button><button type="button" class="brv-sp-ghost brv-sp-doc-link">+ Paste Link</button></div></div>'
            + '</div>';
        pb.querySelector('.brv-sp-cards').appendChild(card);
        fillCardLists(card, { type_of_fund_id: p.type_of_fund_id ?? '', component_id: p.component_id ?? '' });
        syncSubComponent(card, p.sub_component_id ?? '');   // disabled until a Component is picked; a saved request's Component brings its own Sub-Components
        card.querySelector('.brv-sp-comp').addEventListener('change', () => syncSubComponent(card, card.querySelector('.brv-sp-subcomp').value));

        const name = card.querySelector('.brv-sp-name'), amt = card.querySelector('.brv-sp-amount');
        if (p.project_code) {
            // an existing project was picked when the request was saved: its own name
            const label = `${p.project_code} — ${p.project_name || ''}`;
            name.value = label;
            card._opts.set(label, { project_code: p.project_code, project_name: p.project_name || '', rc_id: p.rc_id || '' });
            setMatch(card, { project_code: p.project_code, project_name: p.project_name || '', rc_id: p.rc_id || '' });
        } else if (p.project_name) {
            name.value = p.project_name;
        }
        card.querySelector('.brv-sp-loc').value = p.location || '';
        // Source of Fund is a fixed list, so a saved value is simply selected (a value that is not in the list, which the server would not have accepted, leaves it empty)
        card.querySelector('.brv-sp-srcfund').value = SOURCE_FUNDS.some(([v]) => v === p.source_of_fund) ? p.source_of_fund : '';
        wireProgramSource(card);
        if (p.program_source_id) {
            card._ps = { id: p.program_source_id, name: p.program_source_name || '' };
            const psIn = card.querySelector('.brv-sp-ps-name');
            psIn.value = card._ps.name; psIn.title = card._ps.name;
        }
        if (p.proposed_amount !== undefined && p.proposed_amount !== null && p.proposed_amount !== '') amt.value = amtText(p.proposed_amount);

        name.addEventListener('input', () => onNameInput(card));
        name.addEventListener('focus', () => { if (!card._opts.size) searchProjects(card); });
        amt.addEventListener('input', () => {
            const before = amt.value, caret = amt.selectionStart;
            const sig = before.slice(0, caret).replace(/[^\d.]/g, '').length;   // digits / dots left of the caret
            const next = amtGroup(before);
            if (next !== before) {
                amt.value = next;
                let pos = 0, seen = 0;   // put the caret back after the same digit it was after
                while (pos < next.length && seen < sig) { if (/[\d.]/.test(next.charAt(pos))) seen++; pos++; }
                amt.setSelectionRange(pos, pos);
            }
            updateTotal();
        });
        amt.addEventListener('blur', () => { const r = amtRaw(amt.value); if (r !== '' && !isNaN(Number(r))) amt.value = amtText(r); updateTotal(); });
        card.querySelector('.brv-sp-toggle').addEventListener('click', () => {
            const collapsed = card.classList.toggle('is-collapsed');
            card.querySelector('.brv-sp-toggle').title = collapsed ? 'Expand' : 'Collapse';
        });
        card.querySelector('.brv-sp-card-rm').addEventListener('click', () => {
            if (cardsOf(pb).length < 2) return;   // a Program keeps at least one project
            card.remove(); updateRemoveButtons(); updateTotal(); refreshCodes();   // the cards after it move up the numbering
        });
        card.querySelector('.brv-sp-doc-upload').addEventListener('click', () => addDocRow(card, { mode: 'upload' }));
        card.querySelector('.brv-sp-doc-link').addEventListener('click', () => addDocRow(card, { mode: 'link' }));
        (p.supporting_documents || []).forEach(d => addDocRow(card, {
            mode: d.storage_key ? 'upload' : 'link', name: d.document_name, attachmentId: d.attachment_id, viewUrl: d.view_url, link: d.external_link || '',
        }));
        updateRemoveButtons();
        updateTotal();
        syncProjectInputs();
        refreshCodes();
        return card;
    }

    /* ── a Program block ── prefill: { program_code, sub_program_code, projects[] } */
    function addPblock(prefill) {
        const p = prefill || {}, n = ++seq;
        const pb = document.createElement('div');
        pb.className = 'brv-sp-pblock';
        pb.innerHTML =
            '<div class="brv-sp-pblock-hd"><div class="brv-sp-pblock-fields">'
            + `<div class="brv-fld"><label class="brv-lbl" for="brv-sp-pg-${n}">Program <span class="brv-req">*</span></label><select class="brv-in brv-sp-program" id="brv-sp-pg-${n}"><option value="">Select a program</option></select></div>`
            + `<div class="brv-fld"><label class="brv-lbl" for="brv-sp-sp-${n}">Sub-Program <span class="brv-optional">(optional)</span></label><select class="brv-in brv-sp-subprogram" id="brv-sp-sp-${n}"><option value="">— None —</option></select></div>`
            + '</div><button type="button" class="brv-sp-pblock-rm" title="Remove program" aria-label="Remove program">&times;</button></div>'
            + '<p class="brv-sp-subhd">Projects</p><div class="brv-sp-cards"></div>'
            + '<button type="button" class="brv-sp-ghost brv-sp-add-project">+ Add Project</button>';
        pblocks.appendChild(pb);

        const ps = pb.querySelector('.brv-sp-program'), ss = pb.querySelector('.brv-sp-subprogram');
        fillPrograms(ps, p.program_code || '');
        fillSubs(ss, ps.value, p.sub_program_code || '');
        // a different Program / Sub-Program: a picked existing project belongs to the old one, so it is let go; the SAROs are narrowed again
        const projectsChanged = () => { cardsOf(pb).forEach(c => { if (c._match) { c.querySelector('.brv-sp-name').value = ''; clearMatch(c); } c._opts = new Map(); c.querySelector('.brv-sp-dl').innerHTML = ''; }); codeInputsChanged(); refreshSaros(); };
        ps.addEventListener('change', () => { fillSubs(ss, ps.value); projectsChanged(); });
        ss.addEventListener('change', projectsChanged);
        pb.querySelector('.brv-sp-add-project').addEventListener('click', () => { const c = addCard(pb); c.querySelector('.brv-sp-name').focus(); });
        pb.querySelector('.brv-sp-pblock-rm').addEventListener('click', () => {
            if (pblockEls().length < 2) return;   // the request keeps at least one Program
            pb.remove(); updateRemoveButtons(); refreshSaros(); updateTotal(); refreshCodes();
        });

        const projects = p.projects && p.projects.length ? p.projects : [null];
        projects.forEach(pr => addCard(pb, pr));
        updateRemoveButtons();
        return pb;
    }
    // The request's Region changed: the Project search and every new project's code depend on it. A picked existing project of another Region no longer fits (the search only
    // offers the Region's own), so it is let go.
    region.addEventListener('change', () => {
        allCards().forEach(c => {
            if (c._match && c._match.rc_id && String(c._match.rc_id) !== region.value) { c.querySelector('.brv-sp-name').value = ''; clearMatch(c); }
            c._opts = new Map(); c.querySelector('.brv-sp-dl').innerHTML = '';
        });
        syncProjectInputs();
        codeInputsChanged();
    });
    $('brv-sp-add-program').addEventListener('click', () => {
        const pb = addPblock();
        refreshSaros();
        if (pb.scrollIntoView) pb.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        pb.querySelector('.brv-sp-program').focus();
    });

    /* ── loading the lists ── */
    async function load() {
        hint.textContent = 'Loading programs, SAROs, regions and funds…';
        try {
            const [programs, subs, saros, rcs, funds, comps, programSources] = await Promise.all([
                getList(BASE + '/program/all'),
                getList(BASE + '/sub_program/all'),
                getList(BASE + '/fund_tracking/list?type=SARO&fiscal_year=' + CURRENT_YEAR + '&limit=1000'),
                getList(BASE + '/responsibility-center/all'),
                getList(BASE + '/type_of_fund/all'),
                getList(BASE + '/component_type/all'),
                getList(BASE + '/program_source/all'),
            ]);
            S.programs = programs; S.subs = subs; S.saros = saros;
            S.regions = rcs.filter(rc => rc.office_type === 'Regional');
            S.funds = funds; S.components = comps; S.programSources = programSources;
            refillAll();
            fillSaros('');
            S.ready = true;
            hint.textContent = saros.length ? '' : NO_SARO_YET;
        } catch (e) {
            S.loading = null;   // asked again the next time the tab is opened
            hint.textContent = 'Could not load the lists: ' + e.message;
            toast('Could not load the Supplemental form’s lists: ' + e.message, 'error');
        }
    }
    function ensureLoaded() {
        if (!S.loading) S.loading = load();
        return S.loading;
    }

    /* ── the host page's hooks ── */
    function reset() {
        S.extra = null;
        $('brv-sp-reason').value = '';
        CODE_CACHE.clear();   // a code previewed earlier may have been taken since: ask again
        fillRegion('');
        pblocks.innerHTML = '';
        addPblock();
        if (S.ready) { fillSaros(''); hint.textContent = S.saros.length ? '' : NO_SARO_YET; }   // this year's whole list again (before the first load there is nothing to list)
        saro.value = '';
        renderSaro();
        updateTotal();
    }

    async function fill(row) {
        await ensureLoaded();
        const savedSaro = String(row.supp_fund_tracking_id ?? '');
        S.extra = null;
        if (savedSaro && !S.saros.some(s => String(s.id) === savedSaro)) {
            // a SARO that is not on this year's list (an earlier year's, or deleted since) still shows on the request that was filed against it
            S.extra = { id: row.supp_fund_tracking_id, reference_id: row.supp_saro_no || ('#' + savedSaro), fiscal_year: row.supp_fiscal_yr, amount: row.supp_saro_amount, date: row.supp_saro_date, sub_program: '' };
        }
        $('brv-sp-reason').value = row.reason || '';
        CODE_CACHE.clear();
        // the Region is the request's: a saved request holds it per project, so the first project's is shown (a Region that is not on the list leaves it to be picked again)
        fillRegion(String(((row.projects || [])[0] || {}).rc_id ?? ''));
        pblocks.innerHTML = '';
        // the projects come back flat, each with its Program: the Program blocks are rebuilt from them, in the order each Program first appears
        const groups = new Map();
        (row.projects || []).forEach(pr => {
            const key = (pr.program_code || '') + '|' + (pr.sub_program_code || '');
            if (!groups.has(key)) groups.set(key, { program_code: pr.program_code || '', sub_program_code: pr.sub_program_code || '', projects: [] });
            groups.get(key).projects.push(pr);
        });
        if (groups.size) groups.forEach(g => addPblock(g)); else addPblock();
        fillSaros(savedSaro);   // narrowed by those Programs / Sub-Programs, but never without the request's own SARO
        saro.value = savedSaro;
        renderSaro();
        if (S.ready && S.saros.length) hint.textContent = '';
        updateTotal();
    }

    function payload() {
        const files = [];
        let order = 0;
        const projects = [];
        pblockEls().forEach(pb => {
            const program = pb.querySelector('.brv-sp-program').value, sub = pb.querySelector('.brv-sp-subprogram').value;
            cardsOf(pb).forEach(c => {
                order++;
                const m = c._match;
                projects.push({
                    supplemental_project_id: c._pid || undefined,
                    program_code: program,
                    sub_program_code: sub,
                    project_code: m ? m.code : '',
                    project_name: m ? m.name : c.querySelector('.brv-sp-name').value.trim(),
                    rc_id: region.value,   // the request's Region (the server takes an existing project's own)
                    location: c.querySelector('.brv-sp-loc').value.trim(),
                    type_of_fund_id: c.querySelector('.brv-sp-fund').value,
                    component_id: c.querySelector('.brv-sp-comp').value,
                    sub_component_id: c.querySelector('.brv-sp-subcomp').value,
                    source_of_fund: c.querySelector('.brv-sp-srcfund').value,
                    program_source_id: c._ps ? c._ps.id : '',
                    proposed_amount: amtRaw(c.querySelector('.brv-sp-amount').value),
                    supporting_documents: docsOf(c, files),
                });
            });
        });
        lastFiles = files;
        return { request_type: 'SUPPLEMENTAL', fund_tracking_id: saro.value, projects, reason: $('brv-sp-reason').value.trim() };
    }
    const getFiles = () => lastFiles;

    function validate() {
        const blocks = pblockEls();
        if (!blocks.length || !allCards().length) return 'Add at least one project.';
        if (!region.value) return 'Select the region.';
        const manyBlocks = blocks.length > 1, manyCards = allCards().length > 1;
        const names = new Map(), codes = new Map();
        let n = 0;
        for (let b = 0; b < blocks.length; b++) {
            const pb = blocks[b];
            const program = pb.querySelector('.brv-sp-program').value;
            if (!program) return (manyBlocks ? `Program ${b + 1}: ` : '') + 'select a program.';
            for (const c of cardsOf(pb)) {
                n++;
                const pre = manyCards ? `Project ${n}: ` : '';
                const m = c._match, name = m ? m.name : c.querySelector('.brv-sp-name').value.trim();
                if (!name) return pre + 'pick a project or enter the name of the new one.';
                if (!c.querySelector('.brv-sp-fund').value) return pre + 'select the type of fund.';
                if (!c.querySelector('.brv-sp-srcfund').value) return pre + 'select the source of fund.';
                if (!c._ps && c.querySelector('.brv-sp-ps-name').value.trim()) return pre + 'pick the program source from the list, or clear the field.';
                if (!(Number(amtRaw(c.querySelector('.brv-sp-amount').value)) > 0)) return pre + 'the proposed amount must be more than zero.';
                if (m) {
                    if (codes.has(m.code)) return `Project ${n}: ${m.code} is already project ${codes.get(m.code)} of this request — a project can be in it once.`;
                    codes.set(m.code, n);
                }
                const key = program + '|' + name.toLowerCase();
                if (names.has(key)) return `Project ${n}: "${name}" is already project ${names.get(key)} of this request under the same program — a project can be in it once.`;
                names.set(key, n);
                const rows = Array.from(c.querySelectorAll('.brv-sp-doctbody tr'));
                for (let i = 0; i < rows.length; i++) {
                    const tr = rows[i];
                    if (tr.dataset.attachmentId) continue;
                    if (tr.dataset.mode === 'upload' && !tr._file) return `${pre}Document ${i + 1}: choose a file, or remove the row.`;
                    if (tr.dataset.mode === 'link') {
                        const l = tr.querySelector('.brv-sp-doclink').value.trim();
                        if (l && !/^https?:\/\/\S+$/i.test(l)) return `${pre}Document ${i + 1}: the link must start with http:// or https://.`;
                    }
                }
            }
        }
        const s = selSaro(), t = itemsTotal();
        if (s && Number(s.amount) > 0 && t > Number(s.amount) + 0.004) return `The total (${peso(t)}) is more than the SARO's amount (${peso(s.amount)}).`;
        return '';
    }

    $('brv-type-tabs').addEventListener('click', e => {
        const b = e.target.closest('.nha-tab');
        if (b && b.dataset.type === 'SUPPLEMENTAL') ensureLoaded();
    });
    $('brv-form').addEventListener('reset', () => setTimeout(reset, 0));
    reset();

    window.brvSupp = { ready: ensureLoaded, reset, fill, payload, files: getFiles, validate };
})();
</script>

</div><!-- /.nha-root (form wrapper) -->
