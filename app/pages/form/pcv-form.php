<?php

/**
 * pcv-form.php — Petty Cash Voucher (PCV) form.
 *
 * Ported from the REGIONAL project's app/pages/form/pcv-form.php (and the JS that actually drove it,
 * District/1.5 Petty Cash Fund Processing/petty-cash.php) at the user's request, "same design" —
 * same fields/sections/look — but FLATTENED: REGIONAL's 4-step ("Expenses -> Deductions -> Acctg.
 * Entries -> Signatories") and 2-step ("Petty Cash Custodian -> Signature of Payee") wizards are
 * replaced by one scrolling body each, no stepper, one Save button. Whatever REGIONAL computed on a
 * step transition (gross amount from the expense lines, the Acctg. Entries summary) is instead kept
 * live as the relevant inputs change.
 *
 * Included from app/pages/pcf-page.php's Petty Cash Voucher tab. Two modals:
 *   #pcvf-add-overlay        — "Add Petty Cash Voucher" (pcvf_openAdd())
 *   (Liquidation moved to the global Liquidation Voucher page: app/pages/liquidation-voucher-page.php.)
 * Own open/close helpers (pcvf_openModal/pcvf_closeModal) rather than reusing pcf_closeModal() —
 * form/pcf-form.php already defines a zero-argument pcf_closeModal() of its own (closes the single
 * #pcf-overlay), and this file's modals need one that takes an id.
 *
 * BACKEND: app/routes/petty_cash_voucher.php -> PettyCashVoucherService -> fims.petty_cash_vouchers.
 * pcvf_saveAdd() POSTs /petty-cash-vouchers/add (petty_cash_fund_id comes from pcvf_currentFundId,
 * set by pcv_triggerAdd() in pcf-page.php — the Fund filter doubles as the fund picker, since a
 * voucher is always recorded against exactly one fund).
 * It refreshes the list via pcv_load() (pcf-page.php) on success.
 * The local-only pieces (VAT toggle, ATC/Other-deduction row math, money formatting, the Accounting
 * Entries balance check, add/remove line rows) are fully ported from REGIONAL and work as-is. The two
 * pieces that needed a live REGIONAL endpoint are re-pointed at this project's own equivalents instead
 * of standing them up fresh:
 *   - ATC codes:        REGIONAL's GET /atc-codes/all       -> this project's GET /voucher/atc-codes
 *                        (same fims.atc_codes table, see app/routes/README.md).
 *   - Account/SL search: REGIONAL's /jev/coa/search +        -> this project's /accounting/coa/search +
 *                        /disbursement/sl-masters                /accounting/sl/search (the same pair
 *                        app/pages/accountable-officer-page.php's Link SL modal already uses).
 * Signatories (Box A/B here, Box C/D on the Liquidate modal) keep the same visual "card" but have no
 * workflow-signatories endpoint to auto-load from yet, so they render as plain typed name/position
 * fields rather than REGIONAL's auto-sourced ones.
 */

namespace PHPMaker2024\FIMS;

$_pcvf_api = Config('API.FIMS_URL');
?>
<style>
/* ── Petty Cash Voucher form — ported from REGIONAL's petty-cash-form.php .pcvm-* rules, trimmed to
   what a flattened (no-stepper) layout still needs: field groups/labels/inputs, the section title
   rule, the Box-style toggle switches and the 2-col grid. The stepper-only rules (.pcvm-step*,
   .pcvm-panel's show/hide) are dropped — every section just renders in document order now. ── */
.pcvm-group { margin-bottom: 14px; }
.pcvm-label { display:block;font-size:11.5px;font-weight:600;color:var(--afims-text, #1A1B21);margin-bottom:5px; }
.pcvm-req { color:var(--afims-danger, #DC3545); }
.pcvm-input, .pcvm-select {
    width:100%;padding:8px 10px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:8px;
    font-size:12.5px;font-family:'IBM Plex Sans',sans-serif;color:var(--afims-text, #1A1B21);
    background:var(--afims-surface, #FFFFFF);box-sizing:border-box;transition:border-color .15s;
}
.pcvm-input:focus, .pcvm-select:focus { border-color:var(--afims-heading-fill, #000E3E);outline:none; }
.pcvm-input:disabled { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-disabled, #A9AAB8); }
.pcvm-grid-2 { display:grid;grid-template-columns:1fr 1fr;gap:14px; }
.pcvm-sec-title { font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;
    color:var(--afims-heading, #000E3E);margin:20px 0 12px;padding-bottom:8px;border-bottom:2px solid var(--afims-heading-fill, #000E3E); }
.pcvm-sec-title:first-child { margin-top:0; }
.pcvm-fc-tgl { display:flex;gap:10px;flex-wrap:wrap; }
.pcvm-fc-tgl label { display:flex;align-items:center;gap:7px;padding:7px 12px;border:1.5px solid var(--afims-border, #E4ECF2);
    border-radius:8px;font-size:11.5px;font-weight:600;color:var(--afims-text-muted, #62657E);cursor:pointer;transition:all .15s; }
.pcvm-fc-tgl label.active { border-color:var(--afims-heading-fill, #000E3E);background:var(--afims-heading-fill, #000E3E);color:#fff; }

/* Expense lines (Step 1 in REGIONAL) */
.pcvf-line { position:relative;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 44px 14px 12px;margin-bottom:10px;
    display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:12px;align-items:end; }   /* Expense Name + Expense (₱) on ONE row */
.pcvf-line .pcvm-group { margin-bottom:0 !important; }
@media (max-width:760px) { .pcvf-line { grid-template-columns:1fr; } }
.pcvf-vat-info { margin-top:10px;padding:8px 10px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:var(--afims-surface-subtle, #F4F7FA);
    font-size:11.5px;color:var(--afims-text-muted, #62657E);display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center; }
.pcvf-vat-info b { color:var(--afims-text, #1A1B21);font-family:'IBM Plex Mono',monospace; }
.pcvf-vat-wh { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;margin-top:6px; }
.pcvv-atc-base[readonly] { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-muted, #62657E); }
.pcvv-other-row select { flex:1;min-width:0;padding:6px 7px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:6px;font-size:11.5px;background:var(--afims-surface, #fff); }
.pcvf-line-remove { position:absolute;top:50%;transform:translateY(-50%);right:10px;border:none;background:var(--afims-danger-soft, #FAE1E3);
    color:var(--afims-danger, #DC3545);border-radius:6px;width:26px;height:26px;cursor:pointer;font-size:14px;line-height:1; }
.pcvf-line-remove:disabled { opacity:.4;cursor:not-allowed; }
.pcvf-add-link { display:inline-flex;align-items:center;gap:6px;font-size:12px;color:var(--afims-heading, #000E3E);
    font-weight:600;margin-top:2px;text-decoration:none;cursor:pointer;background:none;border:none;padding:0; }

/* VAT toggle */
.pcvv-vat-tgl { display:flex;gap:6px;margin-bottom:14px; }
.pcvv-vat-tgl label { flex:1;display:flex;align-items:center;justify-content:center;gap:5px;
    padding:7px 6px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:11.5px;
    font-weight:600;color:var(--afims-text-muted, #62657E);cursor:pointer;transition:all .15s;user-select:none; }
.pcvv-vat-tgl label.active { border-color:var(--afims-heading-fill, #000E3E);background:var(--afims-heading-fill, #000E3E);color:#fff; }

/* ATC (Withholding Tax Classification) grid */
.pcvv-atc-wrap { background:var(--afims-surface, #FFFFFF);border:1.5px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:16px;margin-bottom:14px; }
.pcvv-atc-hdr { display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px; }
.pcvv-atc-hint { font-size:10.5px;font-weight:600;color:var(--afims-warning-text, #7E6908);background:var(--afims-warning-soft, #FFF8DB);
    border-radius:6px;padding:4px 9px;white-space:nowrap; }
.pcvv-atc-grid { border:1.5px solid var(--afims-border, #E4ECF2);border-radius:10px;overflow:hidden; }
.pcvv-atc-grid-row { display:grid;grid-template-columns:minmax(150px,2.4fr) 62px minmax(110px,1fr) minmax(120px,1fr) 28px;
    gap:10px;align-items:center;padding:8px 10px; }
.pcvv-atc-grid-row > * { min-width:0; }
.pcvv-atc-grid-head { background:var(--afims-surface-subtle, #F4F7FA);font-size:9.5px;font-weight:700;color:var(--afims-text-disabled, #A9AAB8);
    text-transform:uppercase;letter-spacing:.05em;border-bottom:1.5px solid var(--afims-border, #E4ECF2); }
#pcvv-atc-tbody .pcvv-atc-grid-row { border-bottom:1px solid var(--afims-surface-subtle, #F4F7FA); }
#pcvv-atc-tbody .pcvv-atc-grid-row:last-child { border-bottom:none; }
.pcvv-atc-grid-row select, .pcvv-atc-grid-row input {
    width:100%;padding:6px 7px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:6px;font-size:11.5px;
    font-family:'IBM Plex Sans',sans-serif;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);box-sizing:border-box;
}
.pcvv-atc-grid-row select:focus, .pcvv-atc-grid-row input:focus { border-color:var(--afims-heading-fill, #000E3E);outline:none; }
.pcvv-atc-wht-cell { text-align:right; }
.pcvv-atc-wht { font-weight:700;color:var(--afims-heading, #000E3E);font-family:'IBM Plex Mono',monospace;font-size:12.5px; }
.pcvv-atc-empty { display:none;padding:16px 10px;text-align:center;font-size:12px;color:var(--afims-text-disabled, #A9AAB8);
    font-style:italic;border:1.5px dashed var(--afims-border, #E4ECF2);border-radius:10px;margin-top:8px; }
.pcvv-atc-del { width:24px;height:24px;border:none;background:transparent;color:var(--afims-danger, #DC3545);
    font-size:15px;line-height:1;cursor:pointer;border-radius:6px;justify-self:center; }
.pcvv-atc-del:hover { background:var(--afims-danger-soft, #FAE1E3); }
.pcvv-atc-footer { display:flex;align-items:stretch;gap:12px;margin-top:12px;flex-wrap:wrap; }
.pcvv-atc-add-btn { padding:7px 14px;background:transparent;border:1.5px dashed var(--afims-text-disabled, #A9AAB8);
    border-radius:8px;font-size:12px;font-weight:600;color:var(--afims-heading, #000E3E);cursor:pointer;white-space:nowrap; }
.pcvv-atc-add-btn:hover { border-color:var(--afims-heading-fill, #000E3E);background:var(--afims-surface-subtle, #F4F7FA); }
.pcvv-atc-total-bar { flex:1;min-width:220px;display:flex;align-items:center;justify-content:space-between;
    background:var(--afims-heading-fill, #000E3E);border-radius:8px;padding:8px 16px; }
.pcvv-atc-total-bar span:first-child { font-size:10.5px;font-weight:700;color:rgba(255,255,255,.65);text-transform:uppercase;letter-spacing:.05em; }
.pcvv-atc-total-val { font-size:14px;font-weight:700;color:var(--afims-warning-text, #7E6908);font-family:'IBM Plex Mono',monospace; }
.pcvv-atc-code-dd, .pcvf-ae-coa-drop, .pcvf-ae-sl-drop {
    display:none;position:fixed;z-index:99999;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);
    border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.15);max-height:240px;overflow-y:auto;padding:4px 0;
}
.pcvv-atc-code-dd.open, .pcvf-ae-coa-drop.open, .pcvf-ae-sl-drop.open { display:block; }
.pcvv-atc-code-opt, .pcvf-ae-opt { padding:7px 12px;cursor:pointer;font-size:12px;color:var(--afims-text, #1A1B21); }
.pcvv-atc-code-opt:hover, .pcvf-ae-opt:hover { background:var(--afims-heading-fill, #000E3E);color:#fff; }
.pcvv-atc-code-empty, .pcvf-ae-opt-empty { padding:10px 12px;font-size:12px;color:var(--afims-text-disabled, #A9AAB8);font-style:italic; }

/* Other Deductions */
.pcvv-other-row { display:flex;align-items:center;gap:8px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:8px;padding:8px;margin-top:8px; }
.pcvv-other-row input { padding:6px 7px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:6px;font-size:11.5px;
    font-family:'IBM Plex Sans',sans-serif;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);box-sizing:border-box; }
.pcvv-other-row input:focus { border-color:var(--afims-heading-fill, #000E3E);outline:none; }
.pcvv-other-desc { flex:1;min-width:0; }
.pcvv-other-amt { flex:0 0 110px;min-width:0; }
.pcvv-other-del { flex:0 0 auto;width:22px;height:22px;border:none;background:transparent;color:var(--afims-danger, #DC3545);
    font-size:14px;line-height:1;cursor:pointer;border-radius:6px; }
.pcvv-other-del:hover { background:var(--afims-danger-soft, #FAE1E3); }
.pcvv-other-empty { display:none;margin-top:6px;font-size:11px;color:var(--afims-text-disabled, #A9AAB8);font-style:italic; }
.pcvv-other-add-btn { margin-top:8px;padding:6px 12px;background:transparent;border:1.5px dashed var(--afims-text-disabled, #A9AAB8);
    border-radius:8px;font-size:11.5px;font-weight:600;color:var(--afims-heading, #000E3E);cursor:pointer; }
.pcvv-other-add-btn:hover { border-color:var(--afims-heading-fill, #000E3E);background:var(--afims-surface-subtle, #F4F7FA); }

/* Live deduction summary */
.pcvv-ded-summary { background:var(--afims-heading-fill, #000E3E);border-radius:12px;padding:16px 20px; }
.pcvv-ded-summary-mini { display:flex;gap:20px;flex-wrap:wrap;margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid rgba(255,255,255,.12); }
.pcvv-ded-summary-mini span { font-size:11px;color:rgba(255,255,255,.55);font-weight:600; }
.pcvv-ded-summary-mini b { color:#fff;font-weight:700;margin-left:6px;font-family:'IBM Plex Mono',monospace; }
.pcvv-ded-summary-main { display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap; }
.pcvv-ded-summary-lbl { display:block;font-size:10.5px;font-weight:700;color:rgba(255,255,255,.6);text-transform:uppercase;letter-spacing:.05em;margin-bottom:4px; }
.pcvv-ded-summary-val { font-size:18px;font-weight:700;color:var(--afims-danger-soft, #FAE1E3);font-family:'IBM Plex Mono',monospace; }
.pcvv-ded-summary-net { color:var(--afims-warning-text, #7E6908);font-size:22px; }

/* Accounting Entries */
#pcvf-ae-summary { padding:12px 16px;background:var(--afims-surface-subtle, #F4F7FA);border:1.5px solid var(--afims-border, #E4ECF2);border-radius:10px;margin-bottom:14px; }
.pcvf-ae-sum-grid { display:grid;grid-template-columns:2fr 1fr 2fr;gap:12px; }
.pcvf-ae-sum-lbl { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
.pcvf-ae-sum-val { font-size:13px;font-weight:600;color:var(--afims-text, #1A1B21);white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
#pcvf-ae-totals { display:flex;align-items:center;padding:10px 16px;border:1.5px solid var(--afims-border, #E4ECF2);border-top:none;
    border-radius:0 0 10px 10px;background:var(--afims-surface-subtle, #F4F7FA);font-size:12px;font-weight:700; }
.pcvf-ae-inp { width:100%;padding:6px 10px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:6px;font-size:12px;
    font-family:'IBM Plex Sans',sans-serif;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);box-sizing:border-box; }
.pcvf-ae-inp:focus { border-color:var(--afims-heading-fill, #000E3E);outline:none; }
.pcvf-ae-inp.mono { font-family:'IBM Plex Mono',monospace; }
.pcvf-ae-inp-num { text-align:right; }
.pcvf-ae-coa-wrap, .pcvf-ae-sl-wrap { position:relative; }

/* Signatories (Box A/B, Box C/D) — no live workflow source yet, see file docblock */
.pcvf-sig-box { border:1.5px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:18px 20px;margin-bottom:14px; }
.pcvf-sig-box-hdr { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--afims-heading, #000E3E);
    margin-bottom:6px; }
.pcvf-sig-box p { font-size:11.5px;color:var(--afims-text-muted, #62657E);margin:0 0 14px;line-height:1.5; }

/* ── Document layout: same look as the Disbursement Voucher form (navy lettered section bars, card bodies, pill VAT row) ── */
.pcvf-doc-hdr { font-size:13px;font-weight:700;color:#fff;background:var(--afims-heading, #000E3E);margin:22px 0 12px;padding:10px 14px;
    border-radius:8px;text-transform:uppercase;letter-spacing:.02em; }
.pcvf-doc-hdr:first-child { margin-top:0; }
.pcvf-doc-note { margin:0 0 10px;font-size:12px;color:var(--afims-text-muted, #62657E); }
.pcvf-card { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:14px 18px;margin-bottom:14px; }
.pcvf-card .pcvv-atc-wrap { border:0;padding:0;margin:0 0 4px;border-radius:0; }
.pcvf-card .pcvm-sec-title { margin:12px 0 8px; }
.pcvf-vat-line { display:flex;align-items:center;flex-wrap:wrap;gap:8px; }
.pcvf-vat-line > b { font-size:13px;color:var(--afims-heading, #000E3E); }
.pcvf-card .pcvv-vat-tgl { margin:0;gap:6px;flex:none; }
.pcvf-card .pcvv-vat-tgl label { flex:none;padding:5px 12px;border:1px solid var(--afims-border, #E4ECF2);border-radius:6px;font-size:12px;
    background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-muted, #62657E); }
.pcvf-card .pcvv-vat-tgl label.active { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-primary, #0035A9);color:var(--afims-primary-text, #0035A9); }
.pcvf-card .pcvf-vat-info { border:0;background:transparent;padding:0;margin-top:8px;font-size:12px;color:var(--afims-text-muted, #62657E); }
.pcvf-card .pcvf-vat-wh { margin-top:10px; }
.pcvf-net-row { display:flex;justify-content:space-between;align-items:center;padding:12px 14px;margin:12px -18px -14px;
    background:var(--afims-surface-subtle, #F4F7FA);border-top:1px solid var(--afims-border, #E4ECF2);border-radius:0 0 12px 12px;font-size:14px;color:var(--afims-heading, #000E3E); }
.pcvf-net-row b { font-size:14px; }
/* the add-on summary becomes the light "Net amount" bar */
.pcvf-card .pcvv-ded-summary { background:transparent;border-radius:0;padding:0;margin-top:12px !important; }
.pcvf-card .pcvv-ded-summary-mini { border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcvf-card .pcvv-ded-summary-mini span, .pcvf-card .pcvv-ded-summary-lbl { color:var(--afims-text-muted, #62657E); }
.pcvf-card .pcvv-ded-summary-mini b { color:var(--afims-text, #1A1B21); }
.pcvf-card .pcvv-ded-summary-val { color:var(--afims-heading, #000E3E);font-size:15px; }
.pcvf-card .pcvv-ded-summary-net { color:var(--afims-heading, #000E3E);font-size:17px; }
.pcvf-ded-card .pcvv-atc-wrap { margin:0; }
.pcvf-ded-card .pcvv-other-row { margin-bottom:8px; }
.pcvf-ded-types { display:flex;align-items:center;gap:8px;padding:10px 0 2px;font-size:12px;color:var(--afims-text-muted, #62657E);border-top:1px solid var(--afims-border, #E4ECF2);margin-top:8px; }
.pcvf-ded-types select { border:1px dashed var(--afims-heading, #000E3E);border-radius:8px;padding:6px 10px;font-size:12px;background:var(--afims-surface, #fff);color:var(--afims-text-muted, #62657E);min-width:190px; }
.pcvf-ap-table { width:100%;border-collapse:collapse;font-size:14px; }
.pcvf-ap-table th { padding:12px 16px;text-align:left;font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.02em;
    color:var(--afims-text-muted, #475069);background:var(--afims-surface-subtle, #F4F7FA);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcvf-ap-table td { padding:10px 16px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
.pcvf-ap-table td:nth-child(3), .pcvf-ap-table td:nth-child(4) { text-align:right;font-variant-numeric:tabular-nums; }
.pcvf-ap-table tr.pcvf-ap-total td { font-weight:700;border-bottom:0; }
.pcvf-ap-table tr.pcvf-ap-bad td:nth-child(3), .pcvf-ap-table tr.pcvf-ap-bad td:nth-child(4) { color:var(--afims-danger-text, #8F222D); }
.pcvf-ap-table tr.pcvf-ap-empty td { text-align:center;color:var(--afims-text-muted, #62657E);padding:18px; }
.pcvf-ap-sl { margin-top:4px;font-size:12px;color:var(--afims-text-muted, #62657E);display:flex;align-items:center;gap:4px;flex-wrap:wrap; }
.pcvf-ap-chip { background:var(--afims-primary-soft, #E3EBFB);color:var(--afims-primary-text, #0035A9);font-weight:700;font-size:11px;padding:2px 7px;border-radius:4px; }
.pcvf-ae-edit { margin-bottom:14px; }
.pcvf-ae-edit > summary { cursor:pointer;font-size:12px;font-weight:600;color:var(--afims-primary-text, #0035A9);margin-bottom:10px; }
.pcvf-ae-tbl { width:100%;border-collapse:collapse;font-size:13px; }
.pcvf-ae-tbl th { padding:10px 6px;font-size:12px;font-weight:700;color:var(--afims-heading, #000E3E);background:var(--afims-surface-subtle, #F4F7FA); }
.pcvf-ae-tbl th:first-child { padding-left:8px; }
.pcvf-ae-tbl td { padding:8px 4px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
.pcvf-ae-tbl tfoot td { border-bottom:0;padding-top:12px; }
.pcvf-ae-inp { padding:9px 10px !important;border-radius:8px !important; }
.pcvf-ae-sl-line { display:flex;align-items:center;gap:6px;margin-top:6px; }
.pcvf-ae-sl-line { display:none; }  /* the SL is picked in the Account Code box itself (it searches GL and SL accounts) — these fields just carry the value */
.pcvf-ae-sl-line > span { font-size:10px;font-weight:700;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.pcvf-ae-sl-line .pcvf-ae-inp { padding:4px 8px !important;font-size:11.5px;border-style:dashed; }
.pcvf-ae-del { width:30px;height:30px;border:1px solid var(--afims-danger-soft, #F3C4C8);background:var(--afims-danger-soft, #FAE1E3);color:var(--afims-danger-text, #8F222D);border-radius:8px;cursor:pointer;font-size:15px; }
/* ── Add modal: form | live paper preview ── */
/* As tall as the viewport allows; 85vw wide. */
#pcvf-add-overlay .nha-modal { max-height:100%;width:100% !important;max-width:85vw !important; }   /* 85% of the screen wide (the u-modal-* size utilities are !important, so this is too) */
#pcvf-add-overlay .pcvf-split { min-height:0;max-height:none;flex:1 1 auto; }
#pcvf-add-overlay .pcvf-split-form { flex:1 1 60%;min-width:0;overflow-y:auto;padding:20px; }
#pcvf-add-overlay .pcvf-preview-pane { flex:1 1 40%;min-width:0;display:flex;flex-direction:column;border-left:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface-subtle, #F4F7FA); }
.pcvf-preview-hdr { flex-shrink:0;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 16px;font-size:11px;font-weight:700;letter-spacing:.05em;
    text-transform:uppercase;color:var(--afims-text-secondary, #475569);background:var(--afims-surface, #fff);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcvf-preview-zoom { display:flex;align-items:center;gap:6px;text-transform:none;letter-spacing:normal; }
.pcvf-preview-zoom button { width:22px;height:22px;border:1px solid var(--afims-border, #E4ECF2);border-radius:5px;background:var(--afims-surface, #fff);cursor:pointer;font-size:14px;line-height:1;padding:0; }
.pcvf-preview-zoom span { min-width:34px;text-align:center;font-weight:600; }
.pcvf-preview-scroll { flex:1 1 auto;overflow:auto;padding:16px; }
@media (max-width:1100px) { #pcvf-add-overlay .pcvf-preview-pane { display:none; } }

/* The paper form itself — General Petty Cash Voucher layout, filled in by pcvf_renderPaper(). */
.pcvf-paper { background:#fff;color:#111;font-family:Arial,Helvetica,sans-serif;font-size:12px;width:560px;margin:0 auto;border:1.5px solid #222;box-shadow:0 2px 10px rgba(0,0,0,.12); }
/* Two fixed columns per row (grid, not flex): the vertical divider lands on the same x in every row, whatever the content/padding. */
.pcvf-paper .pp-row { display:grid;grid-template-columns:minmax(0,55%) minmax(0,45%);border-bottom:1.5px solid #222; }
/* As on the printed form: the header block (title / No. / Date / Payee / RC code) splits further right than the body below it. */
.pcvf-paper .pp-row.pp-head { grid-template-columns:minmax(0,61%) minmax(0,39%); }
.pcvf-paper .pp-row > * { min-width:0;box-sizing:border-box; }
.pcvf-paper .pp-row:last-child { border-bottom:0; }
.pcvf-paper .pp-cell { padding:6px 8px;box-sizing:border-box; }
.pcvf-paper .pp-bl { border-left:1.5px solid #222; }
.pcvf-paper .pp-c { text-align:center; }
.pcvf-paper .pp-title { font-weight:700;font-size:14px;letter-spacing:.03em; }
.pcvf-paper .pp-sub { font-size:10px;color:#444; }
.pcvf-paper .pp-line { border-bottom:1px solid #222;min-height:16px;padding:0 4px;font-family:'Segoe Print','Comic Sans MS',cursive;color:#1b3f8b;display:inline-block;min-width:110px; }
.pcvf-paper .pp-ink { font-family:'Segoe Print','Comic Sans MS',cursive;color:#1b3f8b; }
.pcvf-paper .pp-hd { font-weight:700;font-style:italic;font-size:12px; }
.pcvf-paper .pp-tbl { width:100%;border-collapse:collapse;table-layout:fixed; }
.pcvf-paper .pp-tbl th:last-child, .pcvf-paper .pp-tbl td:last-child { width:36%; }
.pcvf-paper .pp-tbl th { border-bottom:1.5px solid #222;padding:3px;font-weight:400;text-align:center; }
.pcvf-paper .pp-tbl td { padding:4px 8px;vertical-align:top;font-family:'Segoe Print','Comic Sans MS',cursive;color:#1b3f8b; }
.pcvf-paper .pp-tbl td + td, .pcvf-paper .pp-tbl th + th { border-left:1.5px solid #222; }
.pcvf-paper .pp-box { display:inline-block;width:12px;height:12px;border:1.5px solid #222;margin-right:6px;vertical-align:middle; }
.pcvf-paper .pp-tag { display:inline-block;border:1.5px solid #222;padding:0 7px;font-weight:700;font-size:11px; }
.pcvf-paper .pp-sig { margin-top:14px;text-align:center; }
.pcvf-paper .pp-sig .pp-ink { display:block;border-bottom:1px solid #222;min-height:18px;margin:0 14px 2px; }
.pcvf-paper .pp-sig small { font-size:10px;color:#333; }
.pcvf-paper .pp-pending { color:#9aa1b2;font-style:italic;font-family:Arial,sans-serif; }
.pcvf-ae-card { padding:0;overflow:hidden; }
.pcvf-ae-card .nha-tbl-scroll { margin:0; }
.pcvf-ae-card .nha-tbl th { background:var(--afims-surface-subtle, #F4F7FA);font-size:12px;text-transform:uppercase;letter-spacing:.02em;color:var(--afims-text-muted, #475069); }
.pcvf-ae-card-foot { padding:10px 16px 14px; }
</style>

<!-- ══ Modal: Add Petty Cash Voucher ════════════════════════════════════ -->
<div class="nha-overlay" id="pcvf-add-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title">Add Petty Cash Voucher</div>
            <button type="button" class="nha-modal-close" onclick="pcvf_closeModal('pcvf-add-overlay')">&times;</button>
        </div>
        <!-- Form (left) + the actual Petty Cash Voucher paper form, filled in live as you type (right) — same split as the RFA's
             readone/memo-process-readone.php, but drawn from the form's own values (pcvf_renderPaper()) since a PCV has no saved print yet. -->
        <div class="nha-modal-body nha-modal-body-split pcvf-split">
          <div class="pcvf-split-form">
            <form id="pcvf-add-form" onsubmit="pcvf_saveAdd(event)">

                <!-- Expense Lines -->
                <p class="pcvf-doc-hdr">Expense Lines</p>
                <div class="pcvf-card">
                    <div id="pcvf-add-rows"></div>
                    <button type="button" class="pcvf-add-link" onclick="pcvf_addLine()">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" style="width:13px;height:13px;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add Line
                    </button>
                </div>

                <!-- VAT — same treatment as the Disbursement Voucher form: Inclusive / Exclusive / Non-VAT (statutory 12%), an
                     informational VAT + Tax base, and an optional Withholding VAT rate applied to that base. -->
                <p class="pcvf-doc-hdr">Amount and VAT Computation</p>
                <p class="pcvf-doc-note">Amounts come from the expense lines above. Pick how VAT applies to the gross.</p>
                <div class="pcvf-card">
                    <div class="pcvf-vat-line"><span style="font-size:13px;">Less:</span> <b>VAT withheld</b>
                    <div class="pcvv-vat-tgl">
                        <label id="pcvf-vat-inclusive" class="active" onclick="pcvf_vatSetType('inclusive')" title="Gross already includes VAT">Inclusive</label>
                        <label id="pcvf-vat-exclusive" onclick="pcvf_vatSetType('exclusive')" title="VAT is added on top of the gross">Exclusive</label>
                        <label id="pcvf-vat-none" onclick="pcvf_vatSetType('none')" title="No VAT applies to this transaction">Non-VAT / No VAT</label>
                    </div></div>
                    <div class="pcvf-vat-wh" id="pcvf-vat-wh" style="display:none;">
                        <div class="pcvm-group" style="margin-bottom:0">
                            <label class="pcvm-label">Withholding VAT rate (%) <span style="font-weight:400;color:var(--afims-text-muted, #62657E);">— optional</span></label>
                            <input type="number" class="pcvm-input" id="pcvf-vat-rate" min="0" max="100" step="0.01" placeholder="e.g. 5" oninput="pcvf_vatRateInput(this.value)">
                        </div>
                        <div class="pcvm-group" style="margin-bottom:0">
                            <label class="pcvm-label">Withholding VAT (₱)</label>
                            <input type="text" class="pcvm-input" id="pcvf-vat-wamt" readonly placeholder="0.00">
                        </div>
                    </div>
                    <div class="pcvf-vat-info">
                        <span>VAT computation (informational, not deducted): statutory 12%</span>
                        <span>VAT <b id="pcvf-vat-stat">₱0.00</b></span>
                        <span>Tax base <b id="pcvf-vat-base">₱0.00</b></span>
                    </div>
                    <p id="pcvf-vat-hint" style="margin:6px 0 0;font-size:10.5px;color:var(--afims-text-muted, #62657E);"></p>
                </div>

                <!-- Section C — same shape as the DV form: the deduction rows (ATC cards + other deductions), then a single
                     "Less: + Add deduction…" picker, then the Net amount bar. The old per-block headings / summary stay in the DOM,
                     hidden, because the calculation code still writes to them. -->
                <p class="pcvf-doc-hdr">Taxes and Other Deductions</p>
                <div class="pcvf-card pcvf-ded-card">
                    <div class="pcvv-atc-wrap">
                        <div class="pcvv-atc-grid">
                            <div class="pcvv-atc-grid-row pcvv-atc-grid-head" id="pcvf-atc-head" style="display:none;">
                                <div>ATC Code — Description</div>
                                <div>Rate (%)</div>
                                <div>Tax Base (₱) <span style="font-weight:400;text-transform:none;">— from VAT</span></div>
                                <div class="pcvv-atc-wht-cell">Withholding Tax (₱)</div>
                                <div></div>
                            </div>
                            <div id="pcvv-atc-tbody"></div>
                        </div>
                        <div id="pcvv-other-tbody"></div>
                    </div>
                    <div class="pcvf-ded-types">
                        <span>Less:</span>
                        <select id="pcvf-ded-pick" onchange="pcvf_dedPick(this)"><option value="">+ Add deduction…</option></select>
                    </div>
                    <div class="pcvf-net-row"><span>Net amount</span><b id="pcvf-net-vis">₱ 0.00</b></div>

                    <div style="display:none;">
                        <div id="pcvv-atc-empty"></div><div id="pcvv-other-empty"></div><span id="pcvv-atc-total"></span>
                        <span id="pcvv-res-ewt"></span><span id="pcvv-res-vat"></span><span id="pcvv-res-other"></span>
                        <span id="pcvv-res-total-ded"></span><span id="pcvv-res-net"></span>
                    </div>
                </div>

                <!-- Accounting Entries — laid out like the DV view's editable entries card -->
                <p class="pcvf-doc-hdr">Accounting Entry (Auto-generated)</p>
                <div id="pcvf-ae-summary" style="display:none;">
                    <div class="pcvf-ae-sum-grid">
                        <div><div class="pcvf-ae-sum-lbl">Payee / Custodian</div><div class="pcvf-ae-sum-val" id="pcvf-ae-payee">—</div></div>
                        <div><div class="pcvf-ae-sum-lbl">Gross Amount</div><div class="pcvf-ae-sum-val" id="pcvf-ae-gross" style="font-family:'IBM Plex Mono',monospace;color:var(--afims-success-hover, #0C7539);">—</div></div>
                        <div><div class="pcvf-ae-sum-lbl">Fund Source</div><div class="pcvf-ae-sum-val" id="pcvf-ae-fundsrc">—</div></div>
                    </div>
                </div>
                <div class="pcvf-card">
                    <p class="pcvm-sec-title" style="margin-top:0;border:0;padding:0;">Accounting Entries <span style="font-weight:400;text-transform:none;letter-spacing:0;">(auto-generated, editable)</span></p>
                    <p class="pcvf-doc-note">One line per journal entry. Lines are built from the expense lines, taxes and deductions above.</p>
                    <div style="overflow-x:auto;">
                        <table class="pcvf-ae-tbl">
                            <thead><tr>
                                <th style="text-align:left;min-width:260px;">Account Code</th>
                                <th style="text-align:left;min-width:180px;">Particular</th>
                                <th style="text-align:right;width:130px;">Debit (₱)</th>
                                <th style="text-align:right;width:130px;">Credit (₱)</th>
                                <th style="width:40px;"></th>
                            </tr></thead>
                            <tbody id="pcvf-ae-tbody"></tbody>
                            <tfoot><tr>
                                <td colspan="2" style="text-align:right;font-weight:700;">Total</td>
                                <td style="text-align:right;font-weight:700;" id="pcvf-ae-total-dr">₱0.00</td>
                                <td style="text-align:right;font-weight:700;" id="pcvf-ae-total-cr">₱0.00</td>
                                <td></td>
                            </tr></tfoot>
                        </table>
                    </div>
                    <button type="button" class="nha-btn nha-btn-ghost" style="margin-top:8px;" onclick="pcvf_aeAddRow()">+ Add Line</button>
                    <p id="pcvf-ae-balance-err" style="display:none;font-size:12px;color:var(--afims-danger, #DC3545);margin:8px 0 0;font-weight:600;">
                        Entries are not balanced. Total Debit must equal Total Credit.
                    </p>
                </div>

                <!-- Signatories (Box A/B) -->
                <p class="pcvf-doc-hdr">Signatories</p>
                <div class="pcvf-sig-box">
                    <div class="pcvm-grid-2">
                        <div class="pcvm-group" style="margin-bottom:0;">
                            <label class="pcvm-label">Requested By</label>
                            <input type="text" class="pcvm-input" id="pcvf-sig-requested-name" placeholder="Name">
                        </div>
                        <div class="pcvm-group" style="margin-bottom:0;">
                            <label class="pcvm-label">Position</label>
                            <input type="text" class="pcvm-input" id="pcvf-sig-requested-pos" placeholder="Position / Designation">
                        </div>
                    </div>
                </div>
                <div class="pcvf-sig-box">
                    <div class="pcvm-grid-2">
                        <div class="pcvm-group" style="margin-bottom:0;">
                            <label class="pcvm-label">Approved By</label>
                            <input type="text" class="pcvm-input" id="pcvf-sig-approved-name" placeholder="Name">
                        </div>
                        <div class="pcvm-group" style="margin-bottom:0;">
                            <label class="pcvm-label">Position</label>
                            <input type="text" class="pcvm-input" id="pcvf-sig-approved-pos" placeholder="Position / Designation">
                        </div>
                    </div>
                </div>
            </form>
          </div>
          <div class="pcvf-preview-pane" id="pcvf-preview-pane">
            <div class="pcvf-preview-hdr">
                <span>Petty Cash Voucher Preview</span>
                <div class="pcvf-preview-zoom">
                    <button type="button" id="pcvf-zoom-out" title="Zoom out" onclick="pcvf_paperZoom(-0.1)">&minus;</button>
                    <span id="pcvf-zoom-pct">70%</span>
                    <button type="button" id="pcvf-zoom-in" title="Zoom in" onclick="pcvf_paperZoom(0.1)">+</button>
                </div>
            </div>
            <div class="pcvf-preview-scroll"><div class="pcvf-paper" id="pcvf-paper"></div></div>
          </div>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" onclick="pcvf_closeModal('pcvf-add-overlay')">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" onclick="document.getElementById('pcvf-add-form').requestSubmit()">Save</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   PETTY CASH VOUCHER FORM   prefix: pcvf_ (new, generic open/close + wiring)
                             kept:   pcvv_ (Add modal internals)
   Ported from REGIONAL's petty-cash.php — see this file's own docblock for what changed and why.
═══════════════════════════════════════════════════════════════ */
const PCVF_BASE = '<?php echo rtrim((string) $_pcvf_api, '/'); ?>';

/* ── Generic modal open/close — distinct from pcf-form.php's zero-arg pcf_closeModal() ── */
function pcvf_openModal(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.add('open'); document.body.style.overflow = 'hidden'; }
}
function pcvf_closeModal(id) {
    const el = document.getElementById(id);
    if (el) { el.classList.remove('open'); document.body.style.overflow = ''; }
}

/* ── Fetch helper, same contract as pcf_api() in pcf-page.php ── */
// `path` carries NO leading "/" (the "/" is joined here, outside any quoted literal): on a sub-folder deployment _shared/subfolder-prefix.php
// prefixes every bare-quoted "/word" in the page's JS ("/chart_of_accounts/…" -> "/fims-nha/chart_of_accounts/…"), and PCVF_BASE already carries
// that prefix — the result was https://host/fims-nha/api/fims-nha/chart_of_accounts/… (401 on every call). Same convention as print-preview-readone.php.
async function pcvf_api(path, opts = {}) {
    const res = await fetch(PCVF_BASE + '/' + path, { credentials: 'same-origin', ...opts });
    let json = null;
    try { json = await res.json(); } catch (_) { /* empty or non-JSON body */ }
    if (!res.ok || !json?.success) {
        throw new Error(json?.message || `Request failed (HTTP ${res.status}).`);
    }
    return json;
}

function pcvf_money(n) {
    return '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/* Comma-group a monetary input live, preserving caret position (same approach REGIONAL's
   pcvv_liveFormatMoney uses). */
function pcvf_liveFormatMoney(el) {
    const before = el.value;
    const caretFromEnd = before.length - el.selectionStart;
    let digits = before.replace(/[^\d.]/g, '');
    const firstDot = digits.indexOf('.');
    if (firstDot !== -1) digits = digits.slice(0, firstDot + 1) + digits.slice(firstDot + 1).replace(/\./g, '');
    const [intPart, decPart] = digits.split('.');
    const grouped = (intPart || '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    el.value = grouped + (decPart !== undefined ? '.' + decPart : (digits.endsWith('.') ? '.' : ''));
    const pos = Math.max(0, el.value.length - caretFromEnd);
    el.setSelectionRange(pos, pos);
}
function pcvf_fmtMoneyInput(el) {
    const raw = parseFloat((el.value || '').toString().replace(/,/g, ''));
    if (isNaN(raw)) return;
    el.value = raw.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function pcvf_parseMoney(v) {
    return parseFloat((v || '').toString().replace(/,/g, '')) || 0;
}

/* ══ Expense Lines (REGIONAL Step 1) ══════════════════════════════════ */
let pcvf_lines = [];
let pcvf_lineSeq = 0;

function pcvf_addLine() {
    pcvf_lines.push({ id: ++pcvf_lineSeq, expense_name: '', expense_amount: '', account_id: '', account_code: '', account_title: '' });
    pcvf_renderLines();
    pcvf_dedCalculate();
}
function pcvf_removeLine(id) {
    if (pcvf_lines.length <= 1) return;
    pcvf_lines = pcvf_lines.filter(r => r.id !== id);
    pcvf_renderLines();
    pcvf_dedCalculate();
}
function pcvf_updateLine(id, field, value) {
    const row = pcvf_lines.find(r => r.id === id);
    if (row) row[field] = value;
    pcvf_dedCalculate();
}
function pcvf_renderLines() {
    const wrap = document.getElementById('pcvf-add-rows');
    const q = t => String(t || '').replace(/"/g, '&quot;');
    wrap.innerHTML = pcvf_lines.map(row => `<div class="pcvf-line" data-line-id="${row.id}">
        <button type="button" class="pcvf-line-remove" onclick="pcvf_removeLine(${row.id})" ${pcvf_lines.length <= 1 ? 'disabled' : ''} title="Remove line">&times;</button>
        <div class="pcvm-group">
            <label class="pcvm-label">Expense Name</label>
            <input type="text" class="pcvm-input" value="${q(row.expense_name)}" placeholder="Expense Name"
                   oninput="pcvf_updateLine(${row.id}, 'expense_name', this.value)">
        </div>
        <div class="pcvm-group">
            <label class="pcvm-label">Expense (₱) <span class="pcvm-req">*</span></label>
            <input type="text" inputmode="decimal" class="pcvm-input" value="${row.expense_amount || ''}" placeholder="0.00"
                   oninput="pcvf_liveFormatMoney(this); pcvf_updateLine(${row.id}, 'expense_amount', this.value)"
                   onblur="pcvf_fmtMoneyInput(this); pcvf_updateLine(${row.id}, 'expense_amount', this.value)">
        </div>
    </div>`).join('');
}

/* Account Code of an expense line (COA live search — the same /accounting/coa/search the entries grid uses). The picked account
   drives that line's debit in the auto-built Accounting Entries. */
let pcvf_lineAcctTimer;
function pcvf_lineAcctInput(inp, lineId) {
    const row = pcvf_lines.find(r => r.id === lineId);
    if (row) { row.account_id = ''; row.account_code = ''; row.account_title = ''; }
    const term = inp.value.trim();
    clearTimeout(pcvf_lineAcctTimer);
    pcvf_lineAcctTimer = setTimeout(async () => {
        const dd = inp.nextElementSibling;
        let items = [];
        if (term) {
            try { items = (await pcvf_api('accounting/coa/search?q=' + encodeURIComponent(term) + '&limit=20')).data ?? []; } catch (e) { /* none */ }
        }
        dd.innerHTML = !items.length ? '<div class="pcvf-ae-opt-empty">No matches found.</div>'
            : items.map(it => `<div class="pcvf-ae-opt" data-id="${it.account_id}" data-code="${it.account_code}" data-title="${(it.account_title || '').replace(/"/g, '&quot;')}"><strong>${it.account_code}</strong> — ${it.account_title || ''}</div>`).join('');
        const rect = inp.getBoundingClientRect();
        dd.style.left = rect.left + 'px'; dd.style.top = (rect.bottom + 4) + 'px'; dd.style.width = rect.width + 'px';
        dd.classList.add('open');
        dd.querySelectorAll('.pcvf-ae-opt').forEach(opt => opt.addEventListener('mousedown', ev => {
            ev.preventDefault();
            const r = pcvf_lines.find(x => x.id === lineId);
            if (r) { r.account_id = opt.dataset.id; r.account_code = opt.dataset.code; r.account_title = opt.dataset.title; }
            inp.value = `${opt.dataset.code} — ${opt.dataset.title}`;
            dd.classList.remove('open');
            pcvf_dedCalculate();
        }));
    }, 250);
}
function pcvf_grossAmount() {
    return pcvf_lines.reduce((sum, r) => sum + pcvf_parseMoney(r.expense_amount), 0);
}

/* ══ VAT — same treatment as the Disbursement Voucher form (vf_vatSplit() / vf_syncVat()) ══════════
   Statutory 12%: Inclusive backs the VAT out of the gross, Exclusive adds it on top (base stays the gross), Non-VAT has none. The
   optional Withholding VAT rate applies to that VAT-exclusive base. The same base is what every ATC row withholds on. */
const PCVF_VAT_RATE = 12;
let pcvf_vatType = 'inclusive';   // 'inclusive' | 'exclusive' | 'none'
let pcvf_vatRate = 0;             // Withholding VAT rate (%), 0 = none

function pcvf_r2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }
function pcvf_vatSplit(gross) {
    if (pcvf_vatType === 'none') return { vat: 0, base: pcvf_r2(gross) };
    const vat  = pcvf_r2(pcvf_vatType === 'exclusive' ? gross * PCVF_VAT_RATE / 100 : gross - gross / (1 + PCVF_VAT_RATE / 100));
    const base = pcvf_r2(pcvf_vatType === 'exclusive' ? gross : gross - vat);
    return { vat, base };
}
function pcvf_vatBase() { return pcvf_vatSplit(pcvf_grossAmount()).base; }
function pcvf_withholdingVat() {
    return pcvf_vatType !== 'none' && pcvf_vatRate > 0 ? pcvf_r2(pcvf_vatBase() * pcvf_vatRate / 100) : 0;
}
function pcvf_vatSetType(type) {
    pcvf_vatType = ['inclusive', 'exclusive', 'none'].includes(type) ? type : 'inclusive';
    pcvf_vatRate = 0;   // this section only gives the tax base — what is withheld is entered as ATC rows (e.g. WV020 Final Withholding VAT) below
    ['inclusive', 'exclusive', 'none'].forEach(t => document.getElementById('pcvf-vat-' + t)?.classList.toggle('active', t === pcvf_vatType));
    const rateEl = document.getElementById('pcvf-vat-rate');
    if (rateEl) rateEl.disabled = pcvf_vatType === 'none';
    pcvf_dedCalculate();
}
function pcvf_vatRateInput(v) {
    pcvf_vatRate = Math.max(0, parseFloat(v) || 0);
    pcvf_dedCalculate();
}

/* ══ ATC (Withholding Tax Classification) rows ══════════════════════════ */
let pcvf_atcCodes = [];   // cached GET /voucher/atc-codes — this project's equivalent of REGIONAL's /atc-codes/all
let pcvf_atcSeq = 0;

async function pcvf_loadAtcCodes() {
    if (pcvf_atcCodes.length) return;
    try {
        const json = await pcvf_api('voucher/atc-codes');
        pcvf_atcCodes = json.data ?? [];
    } catch (e) {
        // Non-fatal — the ATC code box just won't offer suggestions.
    }
}

function pcvf_atcAddRow(prefill = null) {
    const id = ++pcvf_atcSeq;
    const tbody = document.getElementById('pcvv-atc-tbody');
    const row = document.createElement('div');
    row.className = 'pcvv-atc-grid-row';
    row.dataset.rowId = id;
    row.innerHTML = `
        <div class="pcvv-atc-code-wrap" style="position:relative;">
            <input type="text" class="pcvv-atc-code-inp" placeholder="Search ATC code or description…"
                   oninput="pcvf_atcCodeInput(this)" onfocus="pcvf_atcCodeInput(this, true)">
            <input type="hidden" class="pcvv-atc-code-val">
            <div class="pcvv-atc-code-dd"></div>
        </div>
        <input type="number" class="pcvv-atc-rate" min="0" step="0.01" placeholder="0" oninput="pcvf_atcRecalcRow(this)">
        <input type="text" class="pcvv-atc-base" readonly title="Taken from the VAT section — the VAT-exclusive tax base"
               value="${pcvf_vatBase() ? pcvf_vatBase().toFixed(2) : ''}">
        <div class="pcvv-atc-wht-cell"><span class="pcvv-atc-wht">₱ 0.00</span></div>
        <button type="button" class="pcvv-atc-del" onclick="pcvf_atcRemoveRow(this)" title="Remove row">&times;</button>`;
    tbody.appendChild(row);
    pcvf_atcUpdateEmptyState();
}
function pcvf_atcCodeInput(inp, focusOnly = false) {
    const row = inp.closest('.pcvv-atc-grid-row');
    // Typing un-picks the code; merely focusing the box must NOT (it used to, which silently dropped the ATC from the saved voucher).
    if (!focusOnly) row.querySelector('.pcvv-atc-code-val').value = '';
    const q = focusOnly && row.querySelector('.pcvv-atc-code-val').value ? '' : inp.value.trim().toLowerCase();
    const filtered = q
        ? pcvf_atcCodes.filter(c => String(c.atc_code).toLowerCase().includes(q) || String(c.description || '').toLowerCase().includes(q))
        : pcvf_atcCodes;
    pcvf_atcRenderDropdown(inp, filtered);
}
function pcvf_atcRenderDropdown(inp, items) {
    const dd = inp.nextElementSibling.nextElementSibling; // code-val input, then the dropdown div
    if (!items.length) {
        dd.innerHTML = '<div class="pcvv-atc-code-empty">No ATC codes found.</div>';
    } else {
        dd.innerHTML = items.slice(0, 50).map(c =>
            `<div class="pcvv-atc-code-opt" data-code="${c.atc_code}">${c.atc_code} — ${(c.description || '').replace(/"/g, '&quot;')}</div>`
        ).join('');
    }
    const rect = inp.getBoundingClientRect();
    dd.style.left = rect.left + 'px';
    dd.style.top = (rect.bottom + 4) + 'px';
    dd.style.width = rect.width + 'px';
    dd.classList.add('open');
    dd.querySelectorAll('.pcvv-atc-code-opt').forEach(opt => {
        opt.addEventListener('mousedown', (e) => {
            e.preventDefault();
            const code = opt.dataset.code;
            const c = pcvf_atcCodes.find(x => String(x.atc_code) === String(code));
            inp.value = c ? `${c.atc_code} — ${c.description}` : code;
            const row = inp.closest('.pcvv-atc-grid-row');
            row.querySelector('.pcvv-atc-code-val').value = code;
            if (c && c.tax_rate != null) {
                row.querySelector('.pcvv-atc-rate').value = c.tax_rate;
                pcvf_atcRecalcRow(row.querySelector('.pcvv-atc-rate'));
            }
            dd.classList.remove('open');
        });
    });
}
document.addEventListener('click', (e) => {
    if (!e.target.closest('.pcvv-atc-code-wrap')) {
        document.querySelectorAll('.pcvv-atc-code-dd.open').forEach(d => d.classList.remove('open'));
    }
});
function pcvf_atcRecalcRow(el) { pcvf_dedCalculate(); }
/* Every ATC row withholds on the VAT section's tax base (server-authoritative too) — keep them in step with the gross / VAT type. */
function pcvf_atcSyncBases() {
    const base = pcvf_vatBase();
    document.querySelectorAll('#pcvv-atc-tbody .pcvv-atc-grid-row').forEach(r => {
        r.querySelector('.pcvv-atc-base').value = base ? base.toFixed(2) : '';
        const rate = parseFloat(r.querySelector('.pcvv-atc-rate').value) || 0;
        const wht = pcvf_r2(base * rate / 100);
        r.querySelector('.pcvv-atc-wht').textContent = pcvf_money(wht);
        r.dataset.wht = wht;
    });
    let total = 0;
    document.querySelectorAll('#pcvv-atc-tbody .pcvv-atc-grid-row').forEach(r => { total += Number(r.dataset.wht) || 0; });
    document.getElementById('pcvv-atc-total').textContent = pcvf_money(total);
}
function pcvf_atcRecalcTotal() { pcvf_dedCalculate(); }
function pcvf_atcRemoveRow(btn) {
    btn.closest('.pcvv-atc-grid-row')?.remove();
    pcvf_atcRecalcTotal();
    pcvf_atcUpdateEmptyState();
}
function pcvf_atcUpdateEmptyState() {
    const has = document.querySelectorAll('#pcvv-atc-tbody .pcvv-atc-grid-row').length > 0;
    document.getElementById('pcvv-atc-empty').style.display = has ? 'none' : 'block';
    const hd = document.getElementById('pcvf-atc-head'); if (hd) hd.style.display = has ? '' : 'none';
}
function pcvf_atcGetRows() {
    return [...document.querySelectorAll('#pcvv-atc-tbody .pcvv-atc-grid-row')]
        .map(r => ({
            atc_code: r.querySelector('.pcvv-atc-code-val').value,
            ewt_rate: parseFloat(r.querySelector('.pcvv-atc-rate').value) || 0,
            tax_base: pcvf_parseMoney(r.querySelector('.pcvv-atc-base').value),
            withholding_tax: Number(r.dataset.wht) || 0,
        }))
        .filter(r => r.atc_code);
}
function pcvf_atcTotal() {
    return pcvf_atcGetRows().reduce((s, r) => s + r.withholding_tax, 0);
}

/* ══ Other Deductions — picked from the deduction types (GET /voucher/deduction-types, the DV form's own list), each mapped to the
   account its credit goes to in the Accounting Entries. The VAT type is excluded: VAT is handled by the VAT section above. ══ */
let pcvf_dedTypes = [];       // selectable "other" deductions (no VAT)
let pcvf_dedTypesAll = [];    // every type — the VAT one supplies the account Withholding VAT is credited to
async function pcvf_loadDedTypes() {
    if (pcvf_dedTypesAll.length) return;
    try {
        pcvf_dedTypesAll = (await pcvf_api('voucher/deduction-types')).data ?? [];
        pcvf_dedTypes = pcvf_dedTypesAll.filter(t => String(t.code || '').toUpperCase() !== 'VAT');
    } catch (e) { /* the select just stays empty */ }
}
// The single "Less: + Add deduction…" picker (as on the DV form): the other deduction types plus an ATC row.
function pcvf_dedPickerFill() {
    const sel = document.getElementById('pcvf-ded-pick'); if (!sel) return;
    sel.innerHTML = '<option value="">+ Add deduction…</option>'
        + pcvf_dedTypes.map(t => `<option value="t:${t.deduction_type_id}">${String(t.name).replace(/</g, '&lt;')}</option>`).join('')
        + '<option value="atc">ATC row (withholding tax)</option>';
}
function pcvf_dedPick(sel) {
    const v = sel.value; sel.value = '';
    if (!v) return;
    if (v === 'atc') pcvf_atcAddRow();
    else pcvf_otherAddRow({ deduction_type_id: v.slice(2) });
}
function pcvf_vatDedAccount() { return pcvf_dedTypesAll.find(t => String(t.code || '').toUpperCase() === 'VAT')?.account_code || ''; }

function pcvf_otherAddRow(prefill = null) {
    const tbody = document.getElementById('pcvv-other-tbody');
    const row = document.createElement('div');
    row.className = 'pcvv-other-row';
    const amt  = prefill?.amount != null ? prefill.amount : '';
    row.innerHTML = `
        <select class="pcvv-other-type" onchange="pcvf_dedCalculate()">
            <option value="">— Select deduction —</option>
            ${pcvf_dedTypes.map(t => `<option value="${t.deduction_type_id}" ${String(prefill?.deduction_type_id) === String(t.deduction_type_id) ? 'selected' : ''}>${String(t.name).replace(/</g, '&lt;')}</option>`).join('')}
        </select>
        <input type="text" inputmode="decimal" class="pcvv-other-amt" placeholder="0.00" value="${amt}"
               oninput="pcvf_liveFormatMoney(this); pcvf_dedCalculate()" onblur="pcvf_fmtMoneyInput(this)">
        <button type="button" class="pcvv-other-del" onclick="pcvf_otherRemoveRow(this)" title="Remove row">&times;</button>`;
    tbody.appendChild(row);
    pcvf_otherUpdateEmptyState();
    pcvf_dedCalculate();
}
function pcvf_otherRemoveRow(btn) {
    btn.closest('.pcvv-other-row')?.remove();
    pcvf_otherUpdateEmptyState();
    pcvf_dedCalculate();
}
function pcvf_otherUpdateEmptyState() {
    const has = document.querySelectorAll('#pcvv-other-tbody .pcvv-other-row').length > 0;
    document.getElementById('pcvv-other-empty').style.display = has ? 'none' : 'block';
}
function pcvf_otherGetRows() {
    return [...document.querySelectorAll('#pcvv-other-tbody .pcvv-other-row')]
        .map(r => {
            const typeId = r.querySelector('.pcvv-other-type').value;
            const t = pcvf_dedTypes.find(x => String(x.deduction_type_id) === String(typeId));
            return {
                deduction_type_id: typeId ? Number(typeId) : null,
                description: t ? t.name : '',
                account_code: t?.account_code || '',
                amount: pcvf_parseMoney(r.querySelector('.pcvv-other-amt').value),
            };
        })
        .filter(r => r.amount > 0 && r.deduction_type_id);
}
function pcvf_otherTotal() {
    return pcvf_otherGetRows().reduce((s, r) => s + r.amount, 0);
}

/* ══ Live deduction summary — recomputed on every relevant change, not on a step transition ══ */
function pcvf_dedCalculate() {
    const gross = pcvf_grossAmount();
    const { vat: statVat, base } = pcvf_vatSplit(gross);
    const wvat  = pcvf_withholdingVat();
    pcvf_atcSyncBases();
    const ewt   = pcvf_atcTotal();
    const other = pcvf_otherTotal();
    // Exclusive: the Withholding VAT is VAT added on top of the gross (raises the net) — the opposite of every other deduction.
    const net = gross + (pcvf_vatType === 'exclusive' ? wvat : -wvat) - ewt - other;
    const totalDed = ewt + wvat + other;

    document.getElementById('pcvf-vat-stat').textContent = pcvf_money(statVat);
    document.getElementById('pcvf-vat-base').textContent = pcvf_money(base);
    document.getElementById('pcvf-vat-wamt').value = wvat > 0 ? pcvf_money(wvat).replace('₱', '') : '';
    document.getElementById('pcvf-vat-hint').textContent = pcvf_vatType === 'none'
        ? 'No VAT applies — Tax base = Gross, nothing withheld.'
        : (pcvf_vatType === 'inclusive' ? 'Tax base = Gross ÷ 1.12 — the base every ATC row below withholds on.' : 'Tax base = Gross (VAT is added on top) — the base every ATC row below withholds on.');

    document.getElementById('pcvv-res-ewt').textContent   = pcvf_money(ewt);
    document.getElementById('pcvv-res-vat').textContent   = pcvf_money(wvat);
    document.getElementById('pcvv-res-other').textContent = pcvf_money(other);
    document.getElementById('pcvv-res-total-ded').textContent = pcvf_money(totalDed);
    document.getElementById('pcvv-res-net').textContent        = pcvf_money(net);
    document.getElementById('pcvf-net-vis').textContent        = pcvf_money(net);

    document.getElementById('pcvf-ae-gross').textContent = pcvf_money(gross);
    pcvf_aeSync(gross, wvat, net);
    pcvf_aeCalcTotals();
    window.pcvf_schedulePaper?.();
}
function pcvf_netAmount() {
    const gross = pcvf_grossAmount(), wvat = pcvf_withholdingVat();
    return gross + (pcvf_vatType === 'exclusive' ? wvat : -wvat) - pcvf_atcTotal() - pcvf_otherTotal();
}

/* ══ Accounting Entries — Account Code / SL Code live-search, same contract as
   accountable-officer-page.php's Link SL modal, but pointed at /accounting/coa/search and
   /accounting/sl/search (this project's equivalents of REGIONAL's /jev/coa/search and
   /disbursement/sl-masters). ══════════════════════════════════════════ */
let pcvf_aeSeq = 0;

function pcvf_aeAddRow() {
    const id = ++pcvf_aeSeq;
    const tbody = document.getElementById('pcvf-ae-tbody');
    const tr = document.createElement('tr');
    tr.dataset.aeRow = id;
    tr.innerHTML = `
        <td>
            <div class="pcvf-ae-coa-wrap">
                <input type="hidden" class="pcvf-ae-account-id">
                <input type="hidden" class="pcvf-ae-account-code">
                <input type="text" class="pcvf-ae-inp pcvf-ae-coa-search" placeholder="Search account code or title…"
                       oninput="pcvf_aeCoaInput(this)" onfocus="pcvf_aeCoaInput(this, true)">
                <div class="pcvf-ae-coa-drop"></div>
            </div>
            <div class="pcvf-ae-sl-wrap pcvf-ae-sl-line">
                <span>SL</span>
                <input type="hidden" class="pcvf-ae-sl-code">
                <input type="text" class="pcvf-ae-inp pcvf-ae-sl-search" placeholder="— select account first —" disabled
                       oninput="pcvf_aeSlInput(this)" onfocus="pcvf_aeSlInput(this)">
                <div class="pcvf-ae-sl-drop"></div>
            </div>
        </td>
        <td><input type="text" class="pcvf-ae-inp pcvf-ae-desc" placeholder="Particular"></td>
        <td><input type="text" inputmode="decimal" class="pcvf-ae-inp mono pcvf-ae-inp-num pcvf-ae-debit" placeholder="0.00"
                    oninput="pcvf_liveFormatMoney(this); pcvf_aeCalcTotals()" onblur="pcvf_fmtMoneyInput(this)"></td>
        <td><input type="text" inputmode="decimal" class="pcvf-ae-inp mono pcvf-ae-inp-num pcvf-ae-credit" placeholder="0.00"
                    oninput="pcvf_liveFormatMoney(this); pcvf_aeCalcTotals()" onblur="pcvf_fmtMoneyInput(this)"></td>
        <td style="text-align:center;">
            <button type="button" class="pcvf-ae-del" onclick="pcvf_aeRemoveRow(this)" title="Remove row">&times;</button>
        </td>`;
    tbody.appendChild(tr);
    pcvf_aeCalcTotals();
    return tr;
}
function pcvf_aeRemoveRow(btn) {
    btn.closest('tr')?.remove();
    pcvf_aeCalcTotals();
}

let pcvf_aeCoaTimer;
function pcvf_aeCoaInput(inp, focusOnly = false) {
    const wrap = inp.closest('.pcvf-ae-coa-wrap');
    const trw = inp.closest('tr');
    // Typing un-picks the account; merely focusing the box must not.
    if (!focusOnly) {
        wrap.querySelector('.pcvf-ae-account-id').value = '';
        wrap.querySelector('.pcvf-ae-account-code').value = '';
        trw.querySelector('.pcvf-ae-sl-code').value = '';
        trw.querySelector('.pcvf-ae-sl-search').value = '';
    }
    const term = focusOnly && wrap.querySelector('.pcvf-ae-account-code').value ? '' : inp.value.trim();
    clearTimeout(pcvf_aeCoaTimer);
    pcvf_aeCoaTimer = setTimeout(() => pcvf_aeFetchCoa(inp, term), 250);
}
async function pcvf_aeFetchCoa(inp, term) {
    // Debit (expense) lines pick from MOOE (5-02) accounts only.
    const isDr = (inp.closest('tr')?.dataset.auto || '').startsWith('dr:');
    try {
        if (isDr) {
            const json = await pcvf_api('chart_of_accounts/all?postable_only=1&type=MOOE&search=' + encodeURIComponent(term || ''));
            pcvf_aeRenderDrop(inp, (json.data ?? []).slice(0, 50), 'coa');
            return;
        }
        if (!term) { pcvf_aeRenderDrop(inp, [], 'coa', 'Type an account code or title to search (e.g. 5-02-03 or Supplies).'); return; }
        const json = await pcvf_api('accounting/coa/search?q=' + encodeURIComponent(term) + '&limit=20');
        pcvf_aeRenderDrop(inp, json.data ?? [], 'coa');
    } catch (e) {
        // Say what failed instead of a flat "No matches found." — that hid a failed request (auth, server error) as an empty chart of accounts.
        pcvf_aeRenderDrop(inp, [], 'coa', 'Could not load the chart of accounts — ' + (e && e.message ? e.message : 'request failed') + '.');
    }
}
function pcvf_aeSlInput(inp) {
    const row = inp.closest('tr');
    const accountId = row.querySelector('.pcvf-ae-account-id').value;
    if (!accountId) return;
    const term = inp.value.trim();
    pcvf_aeFetchSl(inp, accountId, term);
}
async function pcvf_aeFetchSl(inp, accountId, term) {
    try {
        const json = await pcvf_api('accounting/sl/search?account_id=' + encodeURIComponent(accountId)
            + '&q=' + encodeURIComponent(term || '') + '&limit=50');
        pcvf_aeRenderDrop(inp, json.data ?? [], 'sl');
    } catch (e) {
        pcvf_aeRenderDrop(inp, [], 'sl', 'Could not load the sub-ledgers — ' + (e && e.message ? e.message : 'request failed') + '.');
    }
}
// A sub-ledger's GL is its parent — the joined parent code when the API sent it, else the SL code minus its last segment.
function pcvf_aeParentCode(item) {
    if (!item.parent_account_id) return '';
    return item.parent_account_code || String(item.account_code || '').split('-').slice(0, -1).join('-');
}
function pcvf_aeRenderDrop(inp, items, kind, emptyMsg = 'No matches found.') {
    const dd = inp.nextElementSibling;
    if (!dd) return;
    if (!items.length) {
        dd.innerHTML = `<div class="pcvf-ae-opt-empty">${emptyMsg}</div>`;
    } else {
        dd.innerHTML = items.map(item => `<div class="pcvf-ae-opt" data-id="${item.account_id}" data-code="${item.account_code}" data-title="${(item.account_title || '').replace(/"/g, '&quot;')}"
                data-parent-id="${item.parent_account_id ?? ''}" data-parent-code="${pcvf_aeParentCode(item)}" data-parent-title="${(item.parent_account_title || '').replace(/"/g, '&quot;')}">
            <strong>${item.account_code}</strong> — ${item.account_title || ''}${item.parent_account_id ? ` <span style="color:#8a8da6;font-size:11px;">(SL of ${pcvf_aeParentCode(item)})</span>` : ''}
        </div>`).join('');
    }
    const rect = inp.getBoundingClientRect();
    dd.style.left = rect.left + 'px';
    dd.style.top = (rect.bottom + 4) + 'px';
    dd.style.width = rect.width + 'px';
    dd.classList.add('open');
    dd.querySelectorAll('.pcvf-ae-opt').forEach(opt => {
        opt.addEventListener('mousedown', (e) => {
            e.preventDefault();
            const row = inp.closest('tr');
            if (kind === 'coa') {
                inp.value = `${opt.dataset.code} — ${opt.dataset.title}`;
                const slInp = row.querySelector('.pcvf-ae-sl-search');
                if (opt.dataset.parentId) {
                    // A sub-ledger: post to its parent GL account, with this code as the SL.
                    row.querySelector('.pcvf-ae-account-id').value = opt.dataset.parentId;
                    row.querySelector('.pcvf-ae-account-code').value = opt.dataset.parentCode;
                    row.querySelector('.pcvf-ae-sl-code').value = opt.dataset.code;
                    slInp.value = inp.value;
                } else {
                    row.querySelector('.pcvf-ae-account-id').value = opt.dataset.id;
                    row.querySelector('.pcvf-ae-account-code').value = opt.dataset.code;
                    row.querySelector('.pcvf-ae-sl-code').value = '';
                    slInp.value = '';
                }
                slInp.disabled = false;
            } else {
                inp.value = `${opt.dataset.code} — ${opt.dataset.title}`;
                row.querySelector('.pcvf-ae-sl-code').value = opt.dataset.code;
            }
            dd.classList.remove('open');
        });
    });
}
document.addEventListener('click', (e) => {
    if (!e.target.closest('.pcvf-ae-coa-wrap') && !e.target.closest('.pcvf-ae-sl-wrap')) {
        document.querySelectorAll('.pcvf-ae-coa-drop.open, .pcvf-ae-sl-drop.open').forEach(d => d.classList.remove('open'));
    }
});
function pcvf_aeCalcTotals() {
    let dr = 0, cr = 0;
    document.querySelectorAll('#pcvf-ae-tbody tr').forEach(tr => {
        dr += pcvf_parseMoney(tr.querySelector('.pcvf-ae-debit')?.value);
        cr += pcvf_parseMoney(tr.querySelector('.pcvf-ae-credit')?.value);
    });
    document.getElementById('pcvf-ae-total-dr').textContent = pcvf_money(dr);
    document.getElementById('pcvf-ae-total-cr').textContent = pcvf_money(cr);
    const hasRows = dr > 0 || cr > 0;
    const balanced = !hasRows || Math.abs(dr - cr) < 0.01;
    document.getElementById('pcvf-ae-balance-err').style.display = balanced ? 'none' : 'block';
    return balanced;
}
// Read-only preview, laid out like the DV form's "Accounting Entry (Auto-generated)" table — built from the editable rows below it.
function pcvf_aeRenderPreview(dr, cr, balanced) {
    const body = document.getElementById('pcvf-ae-prev-body'); if (!body) return;
    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
    const num = n => n > 0 ? pcvf_money(n).replace('₱', '').trim() : '';
    const titleOf = v => { const i = String(v || '').indexOf(' — '); return i >= 0 ? v.slice(i + 3) : ''; };
    const rows = [...document.querySelectorAll('#pcvf-ae-tbody tr')].map(tr => ({
        code: tr.querySelector('.pcvf-ae-account-code').value,
        title: titleOf(tr.querySelector('.pcvf-ae-coa-search').value),
        sl: tr.querySelector('.pcvf-ae-sl-code').value,
        slTitle: titleOf(tr.querySelector('.pcvf-ae-sl-search').value),
        desc: tr.querySelector('.pcvf-ae-desc').value,
        d: pcvf_parseMoney(tr.querySelector('.pcvf-ae-debit').value),
        c: pcvf_parseMoney(tr.querySelector('.pcvf-ae-credit').value),
    })).filter(r => r.code && (r.d > 0 || r.c > 0));
    if (!rows.length) { body.innerHTML = '<tr class="pcvf-ap-empty"><td colspan="4">Add an expense line above — the entry is generated from it.</td></tr>'; return; }
    body.innerHTML = rows.map(r => {
        const chips = r.sl ? `<div class="pcvf-ap-sl">SL Code: ${r.sl.split('-').map(x => `<span class="pcvf-ap-chip">${esc(x)}</span>`).join('')} ${esc(r.slTitle)}</div>` : '';
        const sub = !r.sl && r.desc ? `<div class="pcvf-ap-sl">${esc(r.desc)}</div>` : '';
        return `<tr><td>${esc(r.code)}</td><td>${esc(r.title || r.desc || '')}${chips}${sub}</td><td>${num(r.d)}</td><td>${num(r.c)}</td></tr>`;
    }).join('') + `<tr class="pcvf-ap-total${balanced ? '' : ' pcvf-ap-bad'}"><td></td><td>Total</td><td>${num(dr) || '0.00'}</td><td>${num(cr) || '0.00'}</td></tr>`;
}
function pcvf_aeCollect() {
    return [...document.querySelectorAll('#pcvf-ae-tbody tr')]
        .map(tr => ({
            account_id: tr.querySelector('.pcvf-ae-account-id').value || null,
            account_code: tr.querySelector('.pcvf-ae-account-code').value || null,
            sl_code: tr.querySelector('.pcvf-ae-sl-code').value || null,
            description: tr.querySelector('.pcvf-ae-desc').value || null,
            debit: pcvf_parseMoney(tr.querySelector('.pcvf-ae-debit').value),
            credit: pcvf_parseMoney(tr.querySelector('.pcvf-ae-credit').value),
        }))
        .filter(r => (r.account_id || r.account_code) && (r.debit > 0 || r.credit > 0));
}

/* Auto-built entries — the same idea as the DV form's vje_syncAutoLines(): Dr each expense line's account, Cr each ATC row / the
   Withholding VAT / each other deduction to its mapped account, Cr the Petty Cash Fund (the custodian's GL + SL) for the net. Lines are
   tagged data-auto and refreshed whenever an amount changes; a line you add by hand (no tag) is never touched. Everything stays editable. */
let pcvf_fund = {};   // the fund this voucher is recorded against — set by pcvf_openAdd(ctx)

/* An auto-built line (Withholding VAT, an ATC row, an Other Deduction) is known by its account CODE only. Look the account up once (code -> id + title) so the line
   shows "code — title" and carries its id like a picked account, instead of a bare code. Re-runs the sync when the answer arrives. */
const pcvf_acctCache = {};   // code -> account object | false (not found) | 'pending'
function pcvf_acctByCode(code) {
    const c = String(code || '').trim();
    if (!c) return null;
    const hit = pcvf_acctCache[c];
    if (hit === 'pending' || hit === false) return null;
    if (hit) return hit;
    pcvf_acctCache[c] = 'pending';
    pcvf_api('accounting/coa/search?q=' + encodeURIComponent(c) + '&limit=10')
        .then(j => { pcvf_acctCache[c] = (j.data ?? []).find(a => String(a.account_code) === c) || false; })
        .catch(() => { pcvf_acctCache[c] = false; })
        .finally(() => { if (pcvf_acctCache[c]) pcvf_dedCalculate(); });
    return null;
}

function pcvf_aeUpsertAuto(key, d) {
    const tbody = document.getElementById('pcvf-ae-tbody');
    let tr = [...tbody.children].find(r => r.dataset.auto === key);
    if (!tr) { tr = pcvf_aeAddRow(); tr.dataset.auto = key; }
    // A debit line has no account of its own (the expense lines don't carry one) — keep whatever the user picked in the grid.
    if (!d.account_code && !d.account_id && tr.querySelector('.pcvf-ae-account-code').value) {
        const ti = v => { const i = String(v || '').indexOf(' — '); return i >= 0 ? v.slice(i + 3) : ''; };
        d = { ...d,
            account_id: tr.querySelector('.pcvf-ae-account-id').value, account_code: tr.querySelector('.pcvf-ae-account-code').value,
            account_title: ti(tr.querySelector('.pcvf-ae-coa-search').value),
            sl_code: tr.querySelector('.pcvf-ae-sl-code').value, sl_title: ti(tr.querySelector('.pcvf-ae-sl-search').value) };
    }
    if (d.account_code && !d.account_id) {
        const a = pcvf_acctByCode(d.account_code);
        if (a) d = { ...d, account_id: a.account_id, account_title: d.account_title || a.account_title };
    }
    const label = d.sl_code ? (d.sl_title ? `${d.sl_code} — ${d.sl_title}` : d.sl_code)
        : d.account_code ? (d.account_title ? `${d.account_code} — ${d.account_title}` : d.account_code) : '';
    tr.querySelector('.pcvf-ae-account-id').value   = d.account_id || '';
    tr.querySelector('.pcvf-ae-account-code').value = d.account_code || '';
    tr.querySelector('.pcvf-ae-coa-search').value   = label;
    tr.querySelector('.pcvf-ae-desc').value         = d.description || '';
    const slInp = tr.querySelector('.pcvf-ae-sl-search');
    slInp.disabled = !(d.account_id || d.account_code);
    slInp.placeholder = slInp.disabled ? '— select account first —' : 'Search SL code (optional)…';
    tr.querySelector('.pcvf-ae-sl-code').value = d.sl_code || '';
    slInp.value = d.sl_code ? (d.sl_title ? `${d.sl_code} — ${d.sl_title}` : d.sl_code) : '';
    const fmt = n => n > 0 ? pcvf_money(n).replace('₱', '') : '';
    tr.querySelector('.pcvf-ae-debit').value  = fmt(d.debit || 0);
    tr.querySelector('.pcvf-ae-credit').value = fmt(d.credit || 0);
    return tr;
}
function pcvf_aeSync(gross, wvat, net) {
    const keys = [];
    const up = (key, d) => { keys.push(key); pcvf_aeUpsertAuto(key, d); };

    pcvf_lines.forEach(l => {
        const amt = pcvf_parseMoney(l.expense_amount);
        if (amt <= 0) return;
        up('dr:' + l.id, { account_id: l.account_id, account_code: l.account_code, account_title: l.account_title, debit: amt, description: l.expense_name });
    });
    if (wvat > 0 && pcvf_vatType === 'exclusive') {
        up('vat', { account_code: pcvf_vatDedAccount(), debit: wvat, description: 'Withholding VAT' });
    }
    document.querySelectorAll('#pcvv-atc-tbody .pcvv-atc-grid-row').forEach(r => {
        const code = r.querySelector('.pcvv-atc-code-val').value;
        const wht = Number(r.dataset.wht) || 0;
        const def = pcvf_atcCodes.find(c => String(c.atc_code) === String(code));
        if (!code || wht <= 0 || !def) return;
        up('atc:' + r.dataset.rowId, { account_code: def.account_code || '', credit: wht, description: `${r.querySelector('.pcvv-atc-rate').value}% ${def.description || def.atc_code}` });
    });
    if (wvat > 0 && pcvf_vatType !== 'exclusive') {
        up('vat', { account_code: pcvf_vatDedAccount(), credit: wvat, description: 'Withholding VAT' });
    }
    document.querySelectorAll('#pcvv-other-tbody .pcvv-other-row').forEach((r, i) => {
        const t = pcvf_dedTypes.find(x => String(x.deduction_type_id) === r.querySelector('.pcvv-other-type').value);
        const amt = pcvf_parseMoney(r.querySelector('.pcvv-other-amt').value);
        if (!t || amt <= 0) return;
        // A deduction type with no mapped account still gets its credit line (blank account — pick one) so the entry stays balanced.
        up('oth:' + i, { account_code: t.account_code || '', credit: amt, description: t.name });
    });
    if (net > 0) {
        up('fund', {
            account_id: pcvf_fund.coa_account_id, account_code: pcvf_fund.coa_account_code, account_title: pcvf_fund.coa_account_title,
            sl_code: pcvf_fund.sl_account_code, sl_title: pcvf_fund.sl_account_title,
            credit: net, description: 'Petty Cash Fund',
        });
    }

    const tbody = document.getElementById('pcvf-ae-tbody');
    [...tbody.children].forEach(tr => { if (tr.dataset.auto && !keys.includes(tr.dataset.auto)) tr.remove(); });
    // auto lines in the order built (Dr first, then Cr), hand-added lines after them
    keys.forEach(k => { const tr = [...tbody.children].find(r => r.dataset.auto === k); if (tr) tbody.appendChild(tr); });
    [...tbody.children].filter(r => !r.dataset.auto).forEach(tr => tbody.appendChild(tr));
}

/* ══ Open / reset the Add modal ══════════════════════════════════════
   ctx.petty_cash_fund_id is required — pcv_triggerAdd() (pcf-page.php) supplies it from the Fund
   filter, since a voucher is always recorded against exactly one fund. ══════════════════════ */
let pcvf_currentFundId = null;

function pcvf_openAdd(ctx = {}) {
    pcvf_currentFundId = ctx.petty_cash_fund_id || null;
    pcvf_fund = ctx;
    pcvf_lines = [];
    pcvf_lineSeq = 0;
    document.getElementById('pcvv-atc-tbody').innerHTML = '';
    document.getElementById('pcvv-other-tbody').innerHTML = '';
    document.getElementById('pcvf-ae-tbody').innerHTML = '';
    pcvf_atcUpdateEmptyState();
    pcvf_otherUpdateEmptyState();
    pcvf_vatRate = 0;
    const rateEl = document.getElementById('pcvf-vat-rate'); if (rateEl) rateEl.value = '';
    pcvf_addLine();
    pcvf_vatSetType('inclusive');
    document.getElementById('pcvf-ae-payee').textContent   = ctx.payee_name   || '—';
    document.getElementById('pcvf-ae-fundsrc').textContent = ctx.fund_source || '—';
    document.getElementById('pcvf-sig-requested-name').value = ctx.payee_name || '';
    document.getElementById('pcvf-sig-requested-pos').value  = '';
    document.getElementById('pcvf-sig-approved-name').value  = '';
    document.getElementById('pcvf-sig-approved-pos').value   = '';
    pcvf_loadAtcCodes();
    pcvf_loadDedTypes().then(() => { pcvf_dedPickerFill(); pcvf_dedCalculate(); });   // the deduction types supply the Withholding VAT / deduction accounts
    pcvf_dedCalculate();
    pcvf_openModal('pcvf-add-overlay');
    pcvf_renderPaper();
}


/* ══ Live paper preview (right pane of the Add modal) ═════════════════════
   Redrawn from the form's current values: payee, particulars + amounts (section I), the Box A signatories, and the custodian (Box B/C).
   Section II (liquidation) and boxes C/D are left blank on purpose — they are filled in later, at liquidation. */
let pcvf_paperScale = 0.7;
function pcvf_paperZoom(delta) {
    pcvf_paperScale = Math.min(1.2, Math.max(0.4, Math.round((pcvf_paperScale + delta) * 10) / 10));
    document.getElementById('pcvf-zoom-pct').textContent = Math.round(pcvf_paperScale * 100) + '%';
    const paper = document.getElementById('pcvf-paper'); if (paper) paper.style.zoom = pcvf_paperScale;
}
function pcvf_renderPaper() {
    const paper = document.getElementById('pcvf-paper'); if (!paper) return;
    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const val = id => (document.getElementById(id)?.value || '').trim();
    const money = n => (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const custodian = (pcvf_fund && pcvf_fund.payee_name) || '';
    const requested = val('pcvf-sig-requested-name') || custodian;
    const lines = (pcvf_lines || []).filter(l => (l.expense_name || '').trim() || pcvf_parseMoney(l.expense_amount) > 0);
    const gross = pcvf_grossAmount();
    const net = pcvf_netAmount();
    const today = new Date().toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
    const rows = lines.map(l => `<div style="display:flex;justify-content:space-between;gap:8px;"><span>${esc(l.expense_name) || '—'}</span><span>${money(pcvf_parseMoney(l.expense_amount))}</span></div>`).join('');
    const taxNote = Math.abs(net - gross) > 0.004
        ? `<div style="margin-top:8px;padding-top:4px;border-top:1px dashed #1b3f8b;display:flex;justify-content:space-between;"><span>Net of taxes / deductions</span><span>${money(net)}</span></div>` : '';

    paper.innerHTML = `
      <div class="pp-row pp-head">
        <div class="pp-cell pp-c" style="flex:1.7;"><div class="pp-title">PETTY CASH VOUCHER</div><div class="pp-ink" style="margin-top:8px;border-bottom:1px solid #222;">National Housing Authority</div><div class="pp-sub">Agency</div></div>
        <div class="pp-bl" style="flex:1;">
          <div class="pp-cell" style="border-bottom:1.5px solid #222;">No. <span class="pp-pending">PCV number — assigned on save</span></div>
          <div class="pp-cell">Date: <span class="pp-ink">${esc(today)}</span></div>
        </div>
      </div>
      <div class="pp-row pp-head">
        <div class="pp-cell" style="flex:1.7;">Payee/Office : <span class="pp-line" style="min-width:230px;">${esc(requested)}</span><br><span style="display:inline-block;margin-top:10px;">Address &nbsp;&nbsp;&nbsp;: <span class="pp-line" style="min-width:230px;"></span></span></div>
        <div class="pp-cell pp-bl pp-c" style="flex:1;">Responsibility Center Code:<div style="border-bottom:1px solid #222;margin:16px 14px 0;"></div></div>
      </div>
      <div class="pp-row">
        <div style="flex:1.7;">
          <div class="pp-cell pp-hd" style="border-bottom:1.5px solid #222;">I. To be filled up upon request</div>
          <table class="pp-tbl" style="min-height:150px;"><thead><tr><th>Particulars</th><th>Amount</th></tr></thead>
            <tbody><tr><td style="height:150px;">${lines.map(l => `<div>${esc(l.expense_name) || '—'}</div>`).join('')}</td>
            <td style="text-align:right;">${lines.map(l => `<div>${money(pcvf_parseMoney(l.expense_amount))}</div>`).join('')}${taxNote ? `<div style="margin-top:8px;font-size:11px;">${money(net)}</div>` : ''}</td></tr></tbody></table>
        </div>
        <div class="pp-bl" style="flex:1;">
          <div class="pp-cell pp-hd">II. To be filled up upon liquidation</div>
          <div class="pp-cell" style="margin-top:6px;">Total Amount Granted <span class="pp-line" style="min-width:60px;"></span></div>
          <div class="pp-cell">Total Amount Paid per<br><span style="margin-left:26px;">OR No. <span class="pp-line" style="min-width:36px;"></span> <span class="pp-line" style="min-width:48px;"></span></span></div>
          <div class="pp-cell" style="margin-top:24px;">Amount Refunded/<br><span style="margin-left:14px;">(Reimbursed)</span> <span class="pp-line" style="min-width:50px;"></span></div>
        </div>
      </div>
      <div class="pp-row">
        <div class="pp-cell" style="flex:1.7;min-height:150px;">
          <span class="pp-tag">A</span> <i>Requested by:</i>
          <div class="pp-sig"><span class="pp-ink">${esc(requested)}</span><small>Name of Requestor</small></div>
          <div style="margin-top:12px;"><i>Approved by:</i></div>
          <div class="pp-sig" style="margin-top:6px;"><span class="pp-ink">${esc(val('pcvf-sig-approved-name'))}</span><small>Immediate Supervisor</small></div>
        </div>
        <div class="pp-cell pp-bl" style="flex:1;">
          <span class="pp-tag">C</span> <span class="pp-box" style="margin-left:14px;"></span><i>Received Refund</i><br>
          <span class="pp-box" style="margin-left:60px;"></span><i>Reimbursement Paid</i>
          <div class="pp-sig" style="margin-top:46px;"><span class="pp-ink"></span><small>Petty Cash Custodian</small></div>
        </div>
      </div>
      <div class="pp-row">
        <div class="pp-cell" style="flex:1.7;min-height:150px;">
          <span class="pp-tag">B</span> <i>Paid by:</i>
          <div class="pp-sig"><span class="pp-ink">${esc(custodian)}</span><small>Petty Cash Custodian</small></div>
          <div style="margin-top:12px;"><i>Cash Received by:</i></div>
          <div class="pp-sig" style="margin-top:6px;"><span class="pp-ink">${esc(requested)}</span><small>Signature over Printed Name of Payee</small></div>
        </div>
        <div class="pp-cell pp-bl" style="flex:1;">
          <span class="pp-tag">D</span> <span class="pp-box" style="margin-left:14px;"></span><i>Liquidation Submitted:</i><br>
          <span class="pp-box" style="margin-left:60px;"></span><i>Reimbursement Received by:</i>
          <div class="pp-sig" style="margin-top:46px;"><span class="pp-ink"></span><small>Signature of Payee</small></div>
          <div style="margin-top:10px;">Date: <span class="pp-line" style="min-width:90px;"></span></div>
        </div>
      </div>`;
    paper.style.zoom = pcvf_paperScale;
}
// Redraw on any edit inside the form (typing, picking VAT, add/remove lines all fire input/change/click).
(function () {
    let raf = 0;
    const schedule = () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(pcvf_renderPaper); };
    const bind = () => { const form = document.getElementById('pcvf-add-form'); ['input', 'change', 'click'].forEach(ev => form?.addEventListener(ev, schedule)); };
    if (document.getElementById('pcvf-add-form')) bind(); else document.addEventListener('DOMContentLoaded', bind);
    window.pcvf_schedulePaper = schedule;
})();

let pcvf_saving = false;
async function pcvf_saveAdd(ev) {
    ev.preventDefault();
    if (pcvf_saving) return;
    if (!pcvf_currentFundId) { pcf_toast?.('No petty cash fund selected — close this and pick one from the Fund filter first.', 'error'); return; }
    const particulars = pcvf_lines
        .map(r => ({
            expense_name: (r.expense_name || '').trim() || null, expense_amount: pcvf_parseMoney(r.expense_amount),
            account_id: r.account_id || null, account_code: r.account_code || null, account_title: r.account_title || null,
        }))
        .filter(r => r.expense_amount > 0);
    if (!particulars.length) { pcf_toast?.('Enter at least one valid expense amount.', 'error'); return; }
    const aeMissing = [...document.querySelectorAll('#pcvf-ae-tbody tr')].some(tr =>
        (pcvf_parseMoney(tr.querySelector('.pcvf-ae-debit').value) > 0 || pcvf_parseMoney(tr.querySelector('.pcvf-ae-credit').value) > 0)
        && !tr.querySelector('.pcvf-ae-account-code').value);
    if (aeMissing) { pcf_toast?.('Pick an Account Code for every Accounting Entry line.', 'error'); return; }
    if (!pcvf_aeCalcTotals()) { pcf_toast?.('Accounting entries are not balanced.', 'error'); return; }

    const payload = {
        petty_cash_fund_id: pcvf_currentFundId,
        particulars,
        vat_type: pcvf_vatType,
        vat_inclusive: pcvf_vatType === 'inclusive',
        vat_rate: pcvf_vatRate,
        atc_lines: pcvf_atcGetRows(),
        other_deductions: pcvf_otherGetRows(),
        entries: pcvf_aeCollect(),
        requested_by_name: document.getElementById('pcvf-sig-requested-name').value.trim(),
        requested_by_position: document.getElementById('pcvf-sig-requested-pos').value.trim(),
        approved_by_name: document.getElementById('pcvf-sig-approved-name').value.trim(),
        approved_by_position: document.getElementById('pcvf-sig-approved-pos').value.trim(),
    };

    pcvf_saving = true;
    try {
        const json = await pcvf_api('petty-cash-vouchers/add', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        pcf_toast?.(json.message || 'Petty cash voucher saved.', 'success');
        pcvf_closeModal('pcvf-add-overlay');
        pcv_load?.();
    } catch (e) {
        pcf_toast?.(e.message, 'error');
    } finally {
        pcvf_saving = false;
    }
}

</script>
