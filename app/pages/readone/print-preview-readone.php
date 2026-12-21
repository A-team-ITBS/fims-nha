<?php
/**
 * print-preview-readone.php.
 *
 * Print preview modal for every printed form — CBA, CAF, RFA, LAA (PrintService::DOCS):
 *   prp_open(payload, { type: 'CBA' | 'CAF' | 'RFA' | 'LAA' })
 * Shows the form as HTML, then downloads it as PDF or DOCX — all three come from
 * POST /api/print/{doc} (app/routes/print.php → PrintService), so the preview is
 * exactly what gets printed.
 *
 * "Edit Letterhead" (same modal) — a header designer:
 *   the header is freely placed items — images and titles. Drag them anywhere
 *   on the preview's header (snapping to the centre / each other), resize with
 *   the corner handle, nudge with the arrow keys, or type X / Y; add an image
 *   (button, or drop a file where it should go) or a title, remove items; edit
 *   the footer text line.
 *   Edits apply to THIS print only (payload `letterhead`); closing the preview
 *   or the tab drops them. Saver roles (LetterheadLayoutService::SAVER_LEVELS)
 *   also get "Save as default header" (used by everyone's prints from then on)
 *   and "Restore original" (back to the built-in NHA letterhead).
 *   API: GET / POST / DELETE /api/letterhead/{doc} (LetterheadLayoutService) —
 *   each form keeps its own saved default.
 *
 * Trigger: prp_open(payload, { type }) — payload fields are documented on each
 * form's model() (CbaPrintService, CafPrintService, RfaPrintService, LaaPrintService).
 *
 * RFA, for an FMD user / superadmin — TWO prints, chosen with the "Print: Full RFA | Part II only" switch above the preview
 * (it always opens on Full RFA; the Print buttons stay ONE item):
 *   prp_open(payload, { type: 'RFA', partTwoChoice: true })
 * "Part II only" is FMD's own part printed onto the originating office's printed copy: payload `part2_only` makes the RFA keep its
 * layout but show only the Part II amounts and the FMD Department Manager's name (RfaPrintService / gen_rfa_docx.js). The switch is
 * cosmetic — POST /print/rfa honours part2_only for FMD users and superadmins only (routes/print.php).
 *
 * Not wired into any page yet. To use it, include it in a page that already
 * loads _shared/css/nha-fims.css:
 *   <?php include __DIR__ . '/readone/print-preview-readone.php'; ?>
 * Self-contained: wraps itself in .nha-root and needs no page helpers.
 */
$_prp_api = \PHPMaker2024\FIMS\Config('API.FIMS_URL');
?>

<style>
.nha-root .prp-frame-wrap { background: #eceff1; border-radius: var(--rs, 7px); overflow: hidden; }
.nha-root .prp-frame { display: block; width: 100%; height: 72vh; border: 0; background: #eceff1; }
.nha-root .prp-lh-open .prp-frame { height: calc(72vh - 300px); min-height: 230px; }
/* 'full' forms (the GCG Quarterly Report — every column on one line): u-modal-full width + a taller frame */
.nha-root .nha-modal.prp-full .prp-frame { height: 80vh; }
.nha-root .prp-msg { padding: 60px 20px; text-align: center; color: var(--subtle, #62657E); font-size: 13px; }
.nha-root .prp-err {
    margin-top: 10px; padding: 8px 12px; border-radius: var(--rs, 7px);
    background: #FDECEC; color: #B42318; font-size: 13px;
}
/* Page-image previews (the DV — prp_showPages()): the zoom control, over the preview's top-right (or in a pane header) */
.nha-root .prp-frame-wrap { position: relative; }
.nha-root .prp-frame-wrap > .prp-zoom { position: absolute; top: 8px; right: 22px; z-index: 2; }
.prp-zoom { display: inline-flex; align-items: center; gap: 2px; padding: 2px; border-radius: 6px; background: rgba(255,255,255,.95);
    box-shadow: 0 1px 3px rgba(0,0,0,.18); font: 600 12px/1 Arial, sans-serif; text-transform: none; letter-spacing: 0; }
.prp-zoom[hidden] { display: none; }
.prp-zoom button { min-width: 26px; height: 24px; padding: 0 6px; border: 0; border-radius: 4px; background: transparent; color: #1a1b21;
    font: inherit; cursor: pointer; }
.prp-zoom button:hover { background: #eef1f5; }
.prp-zoom .prp-zoom-val { min-width: 44px; text-align: center; color: #475569; }
.nha-root .prp-msg[hidden], .nha-root .prp-err[hidden], .nha-root .prp-frame[hidden], .nha-root .prp-lh[hidden],
.nha-root .prp-lh-sec[hidden], .nha-root .prp-lh-item[hidden] { display: none; }

/* ── RFA: Full RFA | Part II only (FMD) ── */
.nha-root .prp-mode { display: flex; align-items: center; flex-wrap: wrap; gap: 6px 12px; margin-bottom: 12px; }
.nha-root .prp-mode[hidden] { display: none; }
.nha-root .prp-mode-k { font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--subtle, #62657E); }
.nha-root .prp-mode-seg { display: inline-flex; border: 1px solid var(--bdr, #E4ECF2); border-radius: 8px; overflow: hidden; background: #fff; }
.nha-root .prp-mode-btn { padding: 6px 14px; font-size: 12.5px; font-weight: 600; border: 0; background: transparent; cursor: pointer;
    color: var(--subtle, #62657E); }
.nha-root .prp-mode-btn + .prp-mode-btn { border-left: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-mode-btn.is-on { background: var(--afims-heading-fill, #000E3E); color: #fff; }
.nha-root .prp-mode-btn:disabled { opacity: .55; cursor: default; }
.nha-root .prp-mode-hint { flex: 1 1 260px; font-size: 12px; line-height: 1.4; color: var(--subtle, #62657E); }

/* ── Letterhead designer ── */
.nha-root .prp-lh { border: 1px solid var(--bdr, #E4ECF2); border-radius: var(--rs, 7px); padding: 8px 12px; margin-bottom: 12px;
    max-height: 300px; overflow-y: auto; font-size: 12px; }
.nha-root .prp-lh-help { margin: 0 0 4px; color: var(--subtle, #62657E); }
.nha-root .prp-lh-sec { display: flex; align-items: center; gap: 8px; margin: 8px 0 4px; font-size: 11px; font-weight: 700;
    letter-spacing: .05em; text-transform: uppercase; color: var(--subtle, #62657E); }
.nha-root .prp-lh-sec .grow { flex: 1; }
.nha-root .prp-lh-item { display: grid; grid-template-columns: 36px 1fr auto auto; gap: 10px; align-items: center;
    padding: 6px 0; border-top: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-lh-no { font-weight: 700; color: var(--subtle, #62657E); text-align: center; cursor: grab; user-select: none; white-space: nowrap; touch-action: none; }
.nha-root .prp-lh-item.is-dragging { opacity: .4; }
.nha-root .prp-lh-item.is-drop { box-shadow: inset 0 2px 0 var(--afims-heading-fill, #000E3E); }
.nha-root .prp-lh-item.is-sel { background: var(--surf, #F4F7FA); box-shadow: inset 3px 0 0 var(--afims-heading-fill, #000E3E); }
.nha-root .prp-lh-body { display: flex; align-items: center; gap: 8px; min-width: 0; flex-wrap: wrap; }
.nha-root .prp-lh-badge { font-size: 10px; font-weight: 700; text-transform: uppercase; padding: 2px 6px; border-radius: 4px;
    background: var(--surf, #F4F7FA); color: var(--subtle, #62657E); }
.nha-root .prp-lh-thumb { width: 90px; height: 34px; display: flex; align-items: center; justify-content: center; border-radius: 6px;
    background: repeating-conic-gradient(#f3f4f6 0% 25%, #fff 0% 50%) 50% / 12px 12px; overflow: hidden; }
.nha-root .prp-lh-thumb img { max-width: 100%; max-height: 30px; }
.nha-root .prp-lh-field { display: inline-flex; align-items: center; gap: 4px; color: var(--subtle, #62657E); white-space: nowrap; }
.nha-root .prp-lh-in { padding: 4px 6px; font-size: 12px; border: 1px solid var(--bdr, #E4ECF2); border-radius: 6px; background: #fff; }
.nha-root .prp-lh-in.num { width: 56px; }
.nha-root .prp-lh-in.txt { flex: 1 1 180px; min-width: 140px; }
.nha-root .prp-lh-place { display: flex; align-items: center; gap: 6px; }
.nha-root .prp-lh-icon { padding: 3px 8px; font-size: 12px; line-height: 1.2; border: 1px solid var(--bdr, #E4ECF2); border-radius: 6px;
    background: #fff; cursor: pointer; }
.nha-root .prp-lh-icon:disabled { opacity: .35; cursor: default; }
.nha-root .prp-lh-actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; padding-top: 8px; border-top: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-lh-actions .grow { flex: 1; }
.nha-root .prp-lh-status { min-height: 16px; margin-top: 4px; color: var(--subtle, #62657E); }
.nha-root .prp-lh-status.ok { color: #067647; }
.nha-root .prp-lh-status.bad { color: #B42318; }
.nha-root .prp-lh input[type=file] { display: none; }
@media (max-width: 760px) { .nha-root .prp-lh-item { grid-template-columns: 36px 1fr; } }

/* ── Form details (Edit Form / Form Preview tabs) — the old ACCOUNTING BIR 2307 window's look ── */
.nha-root .prp-tabs { display: flex; border-bottom: 1px solid var(--bdr, #E4ECF2); margin: -4px 0 12px; }
.nha-root .prp-tabs[hidden] { display: none; }
.nha-root .prp-tab { padding: 9px 18px; font-size: 12px; font-weight: 600; border: 0; border-bottom: 2px solid transparent;
    background: transparent; color: var(--subtle, #62657E); cursor: pointer; }
.nha-root .prp-tab.is-on { border-bottom-color: var(--afims-heading-fill, #000E3E); color: var(--afims-heading, #000E3E); }
.nha-root .prp-frame-wrap[hidden] { display: none; }
.nha-root .prp-ff { height: 72vh; overflow-y: auto; font-size: 12px; }
.nha-root .prp-ff[hidden] { display: none; }
.nha-root .prp-ff-note { margin: 0 0 8px; padding: 8px 10px; border-radius: 6px; background: var(--surf, #F4F7FA); color: var(--subtle, #62657E); }
.nha-root .prp-ff-legend { display: flex; flex-wrap: wrap; gap: 14px; margin: 0 0 10px; color: var(--subtle, #62657E); font-size: 11px; }
.nha-root .prp-ff-legend i { display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: -2px; margin-right: 4px; }
.nha-root .prp-ff-legend .lg-edit { background: var(--afims-primary-soft, #E6EBF6); border: 1px solid var(--afims-primary, #0035A9); }
.nha-root .prp-ff-legend .lg-lock { background: var(--surf, #F4F7FA); border: 1px dashed var(--afims-border-strong, #A9AAB8); }
.nha-root .prp-ff-legend .lg-chg  { background: var(--afims-warning-soft, #FFF8DB); border: 1px solid var(--afims-warning, #FCD20F); }
.nha-root .prp-ff-form { border: 1.5px solid var(--afims-heading-fill, #000E3E); }
.nha-root .prp-ff-head { display: flex; align-items: center; gap: 14px; padding: 8px 12px; border-bottom: 1.5px solid var(--afims-heading-fill, #000E3E); }
.nha-root .prp-ff-formno { text-align: center; line-height: 1.1; font-size: 10px; }
.nha-root .prp-ff-formno b { display: block; font-size: 22px; }
.nha-root .prp-ff-title { flex: 1; text-align: center; font-size: 15px; font-weight: 700; }
.nha-root .prp-ff-part { padding: 4px 10px; text-align: center; font-weight: 700; background: var(--surf, #F4F7FA);
    border-bottom: 1px solid var(--bdr, #E4ECF2); border-top: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-ff-line { display: flex; flex-wrap: wrap; border-bottom: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-ff-cell { flex: 1 1 160px; padding: 6px 10px; border-right: 1px solid var(--bdr, #E4ECF2); min-width: 0; }
.nha-root .prp-ff-cell:last-child { border-right: 0; }
.nha-root .prp-ff-lbl { font-size: 10.5px; font-weight: 600; color: var(--subtle, #62657E); margin-bottom: 3px; }
.nha-root .prp-ff-no { display: inline-block; min-width: 18px; font-weight: 700; color: var(--afims-heading, #000E3E); }
.nha-root .prp-ff-req { color: #B42318; }
.nha-root .prp-ff input, .nha-root .prp-ff select, .nha-root .prp-ff textarea { width: 100%; padding: 5px 7px; font-size: 12px;
    border: 1px solid var(--afims-primary, #0035A9); border-radius: 5px; background: var(--afims-primary-soft, #E6EBF6);
    color: var(--afims-text, #1A1B21); font-family: inherit; }
.nha-root .prp-ff textarea { resize: vertical; }
.nha-root .prp-ff .edited { background: var(--afims-warning-soft, #FFF8DB) !important; border-color: var(--afims-warning, #FCD20F) !important; }
.nha-root .prp-ff .is-locked input, .nha-root .prp-ff .is-locked textarea, .nha-root .prp-ff input.lock {
    background: var(--surf, #F4F7FA); border: 1px dashed var(--afims-border-strong, #A9AAB8); color: var(--subtle, #62657E); cursor: not-allowed; }
.nha-root .prp-ff .is-locked .prp-ff-lbl::after { content: " \1F512"; font-size: 9px; opacity: .6; }
.nha-root .prp-ff table { width: 100%; border-collapse: collapse; }
.nha-root .prp-ff th { padding: 5px 6px; font-size: 11px; background: var(--surf, #F4F7FA); border-bottom: 1px solid var(--bdr, #E4ECF2); text-align: left; }
.nha-root .prp-ff td { padding: 4px 6px; border-bottom: 1px solid var(--bdr, #E4ECF2); }
.nha-root .prp-ff .r { text-align: right; }
.nha-root .prp-ff td.r input { text-align: right; font-family: "IBM Plex Mono", monospace; }
.nha-root .prp-ff tfoot td { font-weight: 700; }
.nha-root .prp-ff-warn { padding: 6px 10px; font-size: 11px; font-weight: 600; color: #B42318; background: #FDECEC; }
.nha-root .prp-ff-back { font-size: 10.5px; color: var(--subtle, #62657E); display: inline-block; margin-top: 2px; }
</style>

<!-- ── PRINT PREVIEW MODAL ───────────────────────────── -->
<div id="prp-root" class="nha-root">
    <div id="prp-overlay" class="nha-overlay no-print">
        <div class="nha-modal u-modal-lg" role="dialog" aria-modal="true" aria-labelledby="prp-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="prp-title">Print Preview — Certificate of Budget Allocation</h3>
                <button type="button" class="nha-modal-close" id="prp-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="prp-body">
                <!-- RFA, FMD users / superadmins only (prp_open opts.partTwoChoice): the two prints — see prp_setMode().
                     DV (prp_open opts.dvParts): Full DV | FMD part | Accounting entries — see prp_dvSetPart(); p3 is the DV's alone. -->
                <div class="prp-mode" id="prp-mode" role="group" aria-label="What to print" hidden>
                    <span class="prp-mode-k">Print</span>
                    <div class="prp-mode-seg">
                        <button type="button" class="prp-mode-btn is-on" id="prp-mode-full" data-part2="0" aria-pressed="true">Full RFA</button>
                        <button type="button" class="prp-mode-btn" id="prp-mode-p2" data-part2="1" aria-pressed="false">Part II only</button>
                        <button type="button" class="prp-mode-btn" id="prp-mode-p3" aria-pressed="false" hidden>Accounting entries</button>
                    </div>
                    <span class="prp-mode-hint" id="prp-mode-hint"></span>
                </div>
                <div class="prp-lh" id="prp-lh" hidden>
                    <p class="prp-lh-help" id="prp-lh-help">
                        <b>Drag items anywhere in the header of the preview below</b> — they snap to the centre and to each
                        other (hold Alt to place freely); click one to select it, then drag its corner handle to resize or
                        use the arrow keys to nudge it. Changes apply to <b>this printout only</b>
                        (preview, PDF and DOCX) — closing the preview brings back the default header.
                    </p>

                    <div class="prp-lh-sec">
                        <span class="grow">Header items</span>
                        <input type="file" id="prp-lh-addfile" accept="image/*">
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="prp-lh-add-image">+ Add image</button>
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="prp-lh-add-title">+ Add title</button>
                    </div>
                    <div id="prp-lh-items"></div>

                    <div class="prp-lh-sec" id="prp-lh-footer-sec"><span class="grow">Footer</span></div>
                    <div class="prp-lh-item" id="prp-lh-footer-row" style="grid-template-columns: 1fr auto;">
                        <input type="text" class="prp-lh-in" id="prp-lh-footer" maxlength="300" autocomplete="off" aria-label="Footer text">
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="prp-lh-footer-reset">Use default</button>
                    </div>

                    <div class="prp-lh-actions">
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="prp-lh-reset">Reset to default</button>
                        <span class="grow"></span>
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="prp-lh-restore" hidden>Restore original</button>
                        <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" id="prp-lh-save" hidden>Save as default header</button>
                    </div>
                    <div class="prp-lh-status" id="prp-lh-status" role="status"></div>
                </div>
                <!-- Form details panel (prp_ffOpen()) — a pdfOnly form whose PRP_TYPES entry has `prefill`: its prefilled
                     values to check / change before printing (blue = editable, grey = locked), e.g. the BIR 2307's payee
                     and signatory. Each change re-renders the PDF below. -->
                <div class="prp-tabs" id="prp-tabs" role="tablist" hidden>
                    <button type="button" class="prp-tab is-on" data-tab="edit" role="tab">Edit Form</button>
                    <button type="button" class="prp-tab" data-tab="preview" role="tab">Form Preview</button>
                </div>
                <div class="prp-ff" id="prp-ff" hidden></div>
                <div class="prp-frame-wrap" id="prp-frame-wrap">
                    <div class="prp-msg" id="prp-msg">Loading preview&hellip;</div>
                    <!-- allow-same-origin (no allow-scripts): nothing runs inside, but the
                         designer can update the header in place for instant feedback -->
                    <iframe class="prp-frame" id="prp-frame" title="CBA print preview" sandbox="allow-same-origin" hidden></iframe>
                </div>
                <div class="prp-err" id="prp-err" role="alert" hidden></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-outline" id="prp-lh-toggle" style="margin-right:auto;" aria-expanded="false" aria-controls="prp-lh">Edit Letterhead</button>
                <button type="button" class="nha-btn nha-btn-ghost" id="prp-cancel">Close</button>
                <button type="button" class="nha-btn nha-btn-outline" id="prp-xlsx" hidden disabled>Export to Excel</button>
                <button type="button" class="nha-btn nha-btn-outline" id="prp-docx" disabled>Download DOCX</button>
                <button type="button" class="nha-btn nha-btn-primary" id="prp-pdf" disabled>Download PDF</button>
            </div>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   PRINT PREVIEW MODAL   prefix: prp_
═══════════════════════════════════════════════════════════════ */

const PRP_API            = '<?php echo $_prp_api; ?>';
// Printed documents this preview handles — prp_open(payload, { type }).
// hdrPt = the header's printed width (CBA: A4 with 1in sides; RFA: legal with 0.5in sides);
// wide = a landscape form, shown in the xl modal;
// letterhead: false = the form has its own printed title block — no letterhead, no editor
// (matches LetterheadLayoutService::DOCUMENTS, which lists only the letterhead forms).
const PRP_TYPES = {
    CBA: { title: 'Certificate of Budget Allocation',        print: 'print/cba', hdrPt: 468 },
    RFA: { title: 'Request for Fund Allotment',              print: 'print/rfa', hdrPt: 540 },
    LAA: { title: 'Letter of Advice of Allotment',           print: 'print/laa', hdrPt: 480 },
    CAF: { title: 'Certificate as to Availability of Funds', print: 'print/caf', hdrPt: 468 },
    LAAREQ: { title: 'LAA Release Request',                 print: 'print/laareq', hdrPt: 468 },
    PO:  { title: 'Purchase Order',                          print: 'print/po', letterhead: false },
    PR:  { title: 'Purchase Requisition',                    print: 'print/pr', hdrPt: 532.8 },
    IAR: { title: 'Inspection and Acceptance Report',        print: 'print/iar', letterhead: false },
    LV:  { title: 'Liquidation Voucher',                     print: 'print/lv', letterhead: false },
    JEV: { title: 'Journal Entry Voucher',                   print: 'print/jev', letterhead: false, wide: true },   // A4 landscape
    GL:  { title: 'General Ledger',                          print: 'print/gl', letterhead: false },   // NHA Form No. 11 (monthly summary per journal)
    SL:  { title: 'Subsidiary Ledger',                       print: 'print/sl', letterhead: false },
    FTLA: { title: 'Fund Transfer Letter of Advice',         print: 'print/ftla', hdrPt: 510 },
    FTLAREQ: { title: 'FTLA Request',                        print: 'print/ftlareq', hdrPt: 468 },   // the LAA release request's memo layout
    CFA: { title: 'Certified Funds Available',               print: 'print/cfa', hdrPt: 451.28 },   // funding-request memo (A4, shared memo layout)
    MEMO: { title: 'Memo Request',                           print: 'print/memo', hdrPt: 451.28 },   // the originating unit's memo (non-FMD; A4, shared memo layout)    // pdfOnly: an official PDF form — the preview shows the PDF itself; no DOCX, no letterhead editor.
    DV:  { title: 'Disbursement Voucher',                    print: 'print/dv', pdfOnly: true },
    // payload { dv_id }; `prefill` — the details panel (prp_ffOpen()): payee + signatory prefilled from the DV / settings, editable
    BIR2307: { title: 'BIR Form 2307 — Certificate of Creditable Tax Withheld at Source', print: 'print/bir2307', pdfOnly: true,
               prefill: p => 'print/prefill/bir2307/' + encodeURIComponent(p.dv_id) + (p.payroll_record_id ? '?record=' + encodeURIComponent(p.payroll_record_id) : ''),
               form: 'prp_ffForm2307' },   // a CoSW payroll DV: one 2307 per worker (payroll_record_id; the form's worker picker)
    // payload { fiscal_yr, employee_id } — Payroll Management → Annualization → Annualization of Income; `excel`: the modal's Export to Excel
    ANNUALWS: { title: 'Annualization of Income', print: 'print/annualws', pdfOnly: true, excel: 'print/annualws/excel' },
    GCG:      { title: 'GCG Quarterly Report', print: 'print/gcg', pdfOnly: true, excel: 'print/gcg/excel', full: true },
    // payload { fiscal_yr, employee_id } — from Payroll Management → Annualization
    BIR2316: { title: 'BIR Form 2316 — Certificate of Compensation Payment / Tax Withheld', print: 'print/bir2316', pdfOnly: true,
               prefill: p => 'print/prefill/bir2316?year=' + encodeURIComponent(p.fiscal_yr) + '&employee_id=' + encodeURIComponent(p.employee_id),
               form: 'prp_ffForm2316' },
    // payload { fiscal_yr, month } — from Payroll → Remittance (a month's BIR line)
    BIR1601C: { title: 'BIR Form 1601-C — Monthly Remittance Return of Income Taxes Withheld on Compensation', print: 'print/bir1601c', pdfOnly: true,
               prefill: p => 'print/prefill/bir1601c?year=' + encodeURIComponent(p.fiscal_yr) + '&month=' + encodeURIComponent(p.month),
               form: 'prp_ffForm1601c' },
    BIR0619E: { title: 'BIR Form 0619-E — Monthly Remittance Form of Creditable Income Taxes Withheld (Expanded)', print: 'print/bir0619e', pdfOnly: true,
               prefill: p => 'print/prefill/bir0619e?year=' + encodeURIComponent(p.fiscal_yr) + '&month=' + encodeURIComponent(p.month),
               form: 'prp_ffForm0619e' },
    BIR1600PT: { title: 'BIR Form 1600-PT — Monthly Remittance Return of Other Percentage Taxes Withheld', print: 'print/bir1600pt', pdfOnly: true,
               prefill: p => 'print/prefill/bir1600pt?year=' + encodeURIComponent(p.fiscal_yr) + '&month=' + encodeURIComponent(p.month),
               form: 'prp_ffForm1600' },
    BIR1600VT: { title: 'BIR Form 1600-VT — Monthly Remittance Return of Value-Added Tax Withheld', print: 'print/bir1600vt', pdfOnly: true,
               prefill: p => 'print/prefill/bir1600vt?year=' + encodeURIComponent(p.fiscal_yr) + '&month=' + encodeURIComponent(p.month),
               form: 'prp_ffForm1600' },
    // payload { fiscal_yr, month } — any month of the quarter (the Remittance List opens it from the 3rd)
    BIR1601EQ: { title: 'BIR Form 1601-EQ — Quarterly Remittance Return of Creditable Income Taxes Withheld (Expanded)', print: 'print/bir1601eq', pdfOnly: true,
               prefill: p => 'print/prefill/bir1601eq?year=' + encodeURIComponent(p.fiscal_yr) + '&month=' + encodeURIComponent(p.month),
               form: 'prp_ffForm1601eq' },
    // payload { fiscal_yr } — from Payroll Management → Annualization; `excel`: the alphalist of employees (Schedule 1) from the annualization
    BIR1604C: { title: 'BIR Form 1604-C — Annual Information Return of Income Taxes Withheld on Compensation', print: 'print/bir1604c', pdfOnly: true,
               excel: 'print/bir1604c/excel', excelLabel: 'Alphalist (Excel)',
               prefill: p => 'print/prefill/bir1604c?year=' + encodeURIComponent(p.fiscal_yr), form: 'prp_ffForm1604c' },
    // payload { fiscal_yr } — from the Remittance List; `excel`: the alphalist of payees (Schedule 3)
    BIR1604E: { title: 'BIR Form 1604-E — Annual Information Return of Creditable Income Taxes Withheld (Expanded)', print: 'print/bir1604e', pdfOnly: true,
               excel: 'print/bir1604e/excel', excelLabel: 'Alphalist (Excel)',
               prefill: p => 'print/prefill/bir1604e?year=' + encodeURIComponent(p.fiscal_yr), form: 'prp_ffForm1604e' },
};
let prp_type = 'CBA';
// The print paths carry no leading "/" (the "/" is joined here, outside any quoted literal): on a sub-folder
// deployment _shared/subfolder-prefix.php prefixes every bare-quoted "/word" in the page's JS, which would
// double-prefix them (…/api/fims-nha/print/…) — same convention as app/pages/voucher/form.php.
const prp_printApi      = () => PRP_API + '/' + PRP_TYPES[prp_type].print;
const prp_letterheadApi = () => PRP_API + '/letterhead/' + prp_type;
const PRP_IMAGE_MAX_BYTES = 2 * 1024 * 1024;
const PRP_MAX_ITEMS       = 8;

let prp_payload = null;   // payload of the certificate currently shown
let prp_timer   = null;   // debounce for re-rendering while typing

// Letterhead designer state for the open preview:
//   base   — what this print starts from (saved default, else the built-in layout)
//   layout — the working copy being edited; sent as payload.letterhead once dirty
let prp_lh = { base: null, layout: null, dirty: false, saved: false, canSave: false, factory: null, assets: {} };

const $prp = id => document.getElementById(id);
const prp_clone = o => JSON.parse(JSON.stringify(o));

function prp_headers(json) {
    const token = window.ew?.API_JWT_TOKEN;
    return Object.assign(json ? { 'Content-Type': 'application/json' } : {}, token ? { 'X-Authorization': 'Bearer ' + token } : {});
}

async function prp_fetchJson(url, opts = {}) {
    const res = await fetch(url, Object.assign({ credentials: 'same-origin' }, opts));
    const raw = await res.text();
    let json;
    try { json = JSON.parse(raw); } catch (_) {
        // not JSON — usually a PHP warning/fatal printed into the response; show its start so it can be diagnosed
        throw new Error(`Server returned a non-JSON response (${res.status}): ` + raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200));
    }
    if (!res.ok || !json.success) throw new Error(json.message || `Request failed (${res.status}).`);
    return json;
}

function prp_request(format, extra = {}) {
    return prp_fetchJson(prp_printApi(), {
        method: 'POST',
        headers: prp_headers(true),
        body: JSON.stringify(Object.assign({}, prp_payload, extra, { format })),
    });
}

document.addEventListener('DOMContentLoaded', () => {
    $prp('prp-close')?.addEventListener('click', prp_close);
    $prp('prp-cancel')?.addEventListener('click', prp_close);
    $prp('prp-pdf')?.addEventListener('click', () => prp_download('pdf'));
    $prp('prp-docx')?.addEventListener('click', () => prp_download('docx'));
    $prp('prp-xlsx')?.addEventListener('click', () => prp_download('xlsx'));
    $prp('prp-lh-toggle')?.addEventListener('click', prp_lhToggle);
    // the same buttons serve the RFA (Full | Part II only) and the DV (Full DV | its parts — prp_dvParts, in button order)
    $prp('prp-mode-full')?.addEventListener('click', () => prp_type === 'DV' ? prp_dvSetPart('') : prp_setMode(false));
    $prp('prp-mode-p2')?.addEventListener('click', () => prp_type === 'DV' ? prp_dvSetPart(prp_dvParts[0] || '') : prp_setMode(true));
    $prp('prp-mode-p3')?.addEventListener('click', () => prp_type === 'DV' && prp_dvSetPart(prp_dvParts[1] || ''));
    document.querySelectorAll('#prp-tabs .prp-tab').forEach(b => b.addEventListener('click', () => prp_ffTab(b.dataset.tab)));

    $prp('prp-lh-add-image')?.addEventListener('click', () => $prp('prp-lh-addfile').click());
    $prp('prp-lh-addfile')?.addEventListener('change', e => prp_lhReadPng(e.target, src =>
        prp_lhAdd({ type: 'image', src, height: 55 })));
    $prp('prp-lh-add-title')?.addEventListener('click', () =>
        prp_lhAdd({ type: 'title', line1: 'NEW TITLE', line2: '', size1: 14, size2: 9, bold1: true, width: 300, align: 'center' }));

    $prp('prp-lh-footer')?.addEventListener('input', e => {
        prp_lh.layout.footer_text = e.target.value;
        prp_lhChanged(false);
    });
    $prp('prp-lh-footer-reset')?.addEventListener('click', () => {
        prp_lh.layout.footer_text = prp_lh.base.footer_text;
        $prp('prp-lh-footer').value = prp_lh.layout.footer_text;
        prp_lhChanged(false);
    });

    $prp('prp-lh-reset')?.addEventListener('click', prp_lhResetToBase);

    // Image files dropped on the modal: on the designer panel → added at the end;
    // anywhere else in the modal → ignored (never opened by the browser).
    // Drops on the preview's header are handled inside the preview (prp_frameWire).
    const overlay = $prp('prp-overlay');
    overlay?.addEventListener('dragover', e => {
        if (!prp_hasFiles(e)) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = e.target.closest('#prp-lh') ? 'copy' : 'none';
    });
    overlay?.addEventListener('drop', e => {
        if (!prp_hasFiles(e)) return;
        e.preventDefault();
        if (e.target.closest('#prp-lh') && prp_lh.layout) prp_dropFile(e.dataTransfer.files[0], { mode: 'append' });
    });
    $prp('prp-lh-save')?.addEventListener('click', prp_lhSave);
    $prp('prp-lh-restore')?.addEventListener('click', prp_lhRestore);
});

document.addEventListener('keydown', e => {
    if (!$prp('prp-overlay')?.classList.contains('open')) return;
    if (e.key === 'Escape') return prp_close();
    prp_hdrKey(e);   // arrow keys nudge the selected header item (focus stays on this page while dragging)
});

function prp_setReady(ready) {
    $prp('prp-pdf').disabled  = !ready;
    $prp('prp-docx').disabled = !ready;
    $prp('prp-xlsx').disabled = !ready;
}

function prp_showError(message) {
    $prp('prp-err').textContent = message;
    $prp('prp-err').hidden = !message;
}

/**
 * Opens the preview with the caller's data and the DEFAULT letterhead.
 * opts.type — a PRP_TYPES key: 'CBA' (default), 'RFA', 'LAA', 'CAF', 'LAAREQ', 'PO', 'PR',
 * 'IAR', 'LV', 'JEV', 'FTLA', 'FTLAREQ', 'CFA', 'MEMO' or 'DV'.
 */
/* Types whose printing is paused until their layout is settled — every caller (list menu, memo form) goes through
   prp_open(), so this one guard keeps them from printing. Nothing is paused right now. To pause a type again, add it here
   as TYPE: 'message shown to the user'; the Print buttons (memo list, memo form) then disable themselves.
   History: RFA and LAA were paused while an RFA / LAA that draws from several parent CBAs (one project block each) had no
   print layout. Both are printing again — the amounts are summed across every block; an RFA prints the FIRST block's
   project (see PrintPayloadService::allocationPayload()), an LAA prints no project at all. */
const PRP_PAUSED = {};
function prp_isPaused(type) { return !!PRP_PAUSED[String(type || '').toUpperCase()]; }

async function prp_open(payload, opts = {}) {
    if (prp_isPaused(opts.type)) {
        alert(PRP_PAUSED[String(opts.type).toUpperCase()]);
        return;
    }
    // The modal is position:fixed, but a hidden ancestor still hides it: a page that includes this file inside a tab pane (Check Preparation includes it
    // with the FTLA tab, then opens it from the Remittances tab) would open it invisibly. Lift it to <body> so it shows whichever pane opened it.
    const root = $prp('prp-root');
    if (root && root.parentNode !== document.body) document.body.appendChild(root);
    prp_type = PRP_TYPES[String(opts.type || '').toUpperCase()] ? String(opts.type).toUpperCase() : 'CBA';
    const coe = String(payload?.document_type || '').toUpperCase() === 'COE';             // CBA / LAA have a COE version
    const regional = String(payload?.issuing_office || '').toUpperCase() === 'REGIONAL';  // CBA / CAF have a regional version
    $prp('prp-title').textContent = 'Print Preview — ' + PRP_TYPES[prp_type].title
        + (coe && (prp_type === 'CBA' || prp_type === 'LAA') ? ' (COE)' : '')
        + (regional && (prp_type === 'CBA' || prp_type === 'CAF') ? ' (Regional)' : '');
    prp_payload = Object.assign({}, payload || {});
    delete prp_payload.letterhead;   // letterhead edits belong to one open preview only
    // RFA, for an FMD user / superadmin (the opener says so — opts.partTwoChoice; the API decides again): the Full RFA | Part II only switch
    const modeChoice = prp_type === 'RFA' && opts.partTwoChoice === true;
    // opts.forcePart2 (the Budget Officer, per mrq_openPrint()): opens straight on Part II with no switch at all
    // to flip back — Part I is the originating office's own part, never offered here. Nobody else sets this.
    if (prp_type === 'RFA') prp_payload.part2_only = opts.forcePart2 === true;
    else delete prp_payload.part2_only;
    // DV (opts.dvParts — the parts the opener lets this user print, e.g. ['FMD']): Full DV | those parts; opts.dvPart = the one it opens on
    prp_dvParts = prp_type === 'DV' && Array.isArray(opts.dvParts) ? opts.dvParts.filter(p => PRP_DV_PARTS[p]).slice(0, 2) : [];
    if (prp_type === 'DV') prp_payload.part = prp_dvParts.includes(opts.dvPart) ? opts.dvPart : '';
    else delete prp_payload.part;
    $prp('prp-mode').hidden = !modeChoice && !prp_dvParts.length;
    prp_modeLabels();
    if (prp_type === 'DV') prp_dvModeSync();
    const pdfOnly = !!PRP_TYPES[prp_type].pdfOnly;
    const letterhead = !pdfOnly && PRP_TYPES[prp_type].letterhead !== false;   // editable letterhead?
    $prp('prp-docx').hidden = pdfOnly;
    $prp('prp-xlsx').hidden = !PRP_TYPES[prp_type].excel;   // a form with its own Excel export (the annualization worksheet)
    $prp('prp-xlsx').textContent = PRP_TYPES[prp_type].excelLabel || 'Export to Excel';   // e.g. the 1604-C's alphalist
    // "Part II only" prints no letterhead (it goes onto a sheet that has one), so there is nothing to design
    $prp('prp-lh-toggle').hidden = !letterhead || prp_payload.part2_only === true;
    if ((!letterhead || prp_payload.part2_only === true) && !$prp('prp-lh').hidden) prp_lhToggle();   // close a designer left open by another form
    if (prp_type === 'RFA') prp_modeSync();   // the switch + the title (others keep the title set above)
    // landscape forms ('wide') get u-modal-xl, a sheet as wide as the screen ('full' — the GCG Quarterly Report)
    // u-modal-full, the rest u-modal-lg
    const dialog = $prp('prp-overlay').querySelector('.nha-modal');
    const full = !!PRP_TYPES[prp_type].full;
    dialog.classList.toggle('u-modal-xl', !!PRP_TYPES[prp_type].wide && !full);
    dialog.classList.toggle('u-modal-full', full);
    dialog.classList.toggle('u-modal-lg', !PRP_TYPES[prp_type].wide && !full);
    dialog.classList.toggle('prp-full', full);   // + a taller preview frame
    $prp('prp-overlay').classList.add('open');
    if (pdfOnly && PRP_TYPES[prp_type].prefill) {   // its Edit Form tab first (prefilled values), the PDF on Form Preview
        await prp_ffOpen(opts.previewOnly === true);
        return;
    }
    $prp('prp-tabs').hidden = true;
    $prp('prp-ff').hidden = true;
    $prp('prp-frame-wrap').hidden = false;
    await (pdfOnly ? prp_renderPdf() : Promise.all([letterhead ? prp_lhLoad() : null, prp_render()]));
}

/* ── RFA: Full RFA | Part II only ──────────────────────────────────────────────────
 * FMD's two RFA prints. "Part II only" is for printing onto the originating office's printed copy (FMD's part, aligned to the template):
 * only the Part II amounts and the Finance Unit Head's name come out, in the spots the full form has them. The switch re-renders the
 * preview; PDF / DOCX follow it (payload `part2_only`). */
function prp_modeSync() {
    const on = prp_type === 'RFA' && prp_payload && prp_payload.part2_only === true;
    $prp('prp-mode-full').classList.toggle('is-on', !on);
    $prp('prp-mode-full').setAttribute('aria-pressed', String(!on));
    $prp('prp-mode-p2').classList.toggle('is-on', on);
    $prp('prp-mode-p2').setAttribute('aria-pressed', String(on));
    $prp('prp-mode-hint').textContent = on
        ? 'Only the Part II amounts and the Finance Unit Head\u2019s name (the FMD Department Manager), in the exact spots of the template — feed the originating office\u2019s printed RFA through the printer to print them onto it. The letterhead and everything else are left blank.'
        : 'The whole form — Part I as the originating office filled it, plus FMD\u2019s Part II amounts and signatory.';
    const base = PRP_TYPES[prp_type] ? PRP_TYPES[prp_type].title : '';
    $prp('prp-title').textContent = 'Print Preview \u2014 ' + base + (on ? ' (Part II only)' : '');
}

/* ── DV: Full DV | FMD part | Accounting entries ──────────────────────────────────────
 * The Originating office prints the whole DV; FMD and Accounting print the DV form with only their own entries filled in (payload
 * `part` — DvPrintService::model()): FMD the header (DV no., agency, claimant, TIN), Particulars with deductions, amount, the
 * OBLIGATION / F.P.A. / OBJECT CODE columns, Box B's amount and its Department Manager's name; Accounting the Account Code / Debit /
 * Credit rows, the TOTAL and the accountant's name. The preview shows the form faded with those highlighted; the PDF is the data only. */
const PRP_DV_PARTS = {
    FMD:        { label: 'FMD part',           hint: 'The DV form with only FMD’s entries filled in — the DV number, paying agency, claimant’s name and address, TIN, Particulars with its deductions, amount, the OBLIGATION (the RFA no.), F.P.A. and OBJECT CODE columns, “in the amount of ₱” and the FMD Department Manager’s name.' },
    ACCOUNTING: { label: 'Accounting entries', hint: 'The DV form with only Accounting’s entries filled in — the Account Code / Debit / Credit rows, the TOTAL and the accountant’s name.' },
};
let prp_dvParts = [];   // the parts the open DV preview offers, in button order (p2, p3)

/** The switch's button labels: the RFA's two, or the DV's Full DV + its parts. */
function prp_modeLabels() {
    const dv = prp_type === 'DV';
    $prp('prp-mode-full').textContent = dv ? 'Full DV' : 'Full RFA';
    $prp('prp-mode-p2').textContent   = dv ? (PRP_DV_PARTS[prp_dvParts[0]]?.label || '') : 'Part II only';
    $prp('prp-mode-p2').hidden        = dv && !prp_dvParts[0];
    $prp('prp-mode-p3').textContent   = dv ? (PRP_DV_PARTS[prp_dvParts[1]]?.label || '') : '';
    $prp('prp-mode-p3').hidden        = !dv || !prp_dvParts[1];
}

function prp_dvModeSync() {
    const part = prp_payload?.part || '';
    [['prp-mode-full', ''], ['prp-mode-p2', prp_dvParts[0]], ['prp-mode-p3', prp_dvParts[1]]].forEach(([id, p]) => {
        const on = p !== undefined && p === part;
        $prp(id).classList.toggle('is-on', on);
        $prp(id).setAttribute('aria-pressed', String(on));
    });
    $prp('prp-mode-hint').textContent = part ? PRP_DV_PARTS[part].hint : 'The whole DV — the form with every entry, as the originating office prints it.';
    $prp('prp-title').textContent = 'Print Preview — ' + PRP_TYPES.DV.title + (part ? ' (' + PRP_DV_PARTS[part].label + ')' : '');
}

async function prp_dvSetPart(part) {
    if (prp_type !== 'DV' || !prp_payload || (prp_payload.part || '') === part) return;
    prp_payload.part = part;
    prp_dvModeSync();
    await prp_renderPdf();
}

async function prp_setMode(partTwoOnly) {
    if (prp_type !== 'RFA' || !prp_payload || (prp_payload.part2_only === true) === partTwoOnly) return;
    prp_payload.part2_only = partTwoOnly;
    if (partTwoOnly && prp_lhEditing()) prp_lhToggle();   // no letterhead on this print: close the designer
    $prp('prp-lh-toggle').hidden = partTwoOnly || PRP_TYPES[prp_type].letterhead === false;
    prp_modeSync();
    await prp_render();
}

/* ── Form details: Edit Form / Form Preview ──────────────────────────────────────
 * A pdfOnly form whose PRP_TYPES entry has `prefill` (the BIR 2307) opens like the old ACCOUNTING "BIR Form 2307" window
 * (dv-processing.php #bir2307Modal): an Edit Form tab laid out like the paper form, prefilled from the record
 * (Bir2307PrintService::prefill()) — blue = you can fill in or change, grey dashed + lock = locked (NHA's payor details,
 * the DV's ATC amounts), yellow = changed from the prefilled value — and a Form Preview tab with the real PDF (rendered
 * when opened after a change). The edited values travel in the payload; nothing is saved. Download PDF works from either. */
let prp_ffDirty = false;   // an edit since the PDF was last rendered
let prp_ffData  = null;    // the prefill: { editable, locked, signatories }

function prp_ffTab(tab) {
    document.querySelectorAll('#prp-tabs .prp-tab').forEach(b => b.classList.toggle('is-on', b.dataset.tab === tab));
    $prp('prp-ff').hidden = tab !== 'edit';
    $prp('prp-frame-wrap').hidden = tab !== 'preview';
    if (tab === 'preview' && (prp_ffDirty || !prp_pdfUrl)) {
        prp_ffDirty = false;
        prp_renderPdf();
    }
}

/** "123456789000" → "123-456-789-000" (3-3-3 + up to 5); the old window's TIN typing aid. */
function prp_ffTin(v) {
    const d = String(v || '').replace(/\D/g, '').slice(0, 14);
    return [d.slice(0, 3), d.slice(3, 6), d.slice(6, 9), d.slice(9)].filter(Boolean).join('-');
}

/* previewOnly (prp_open opts.previewOnly — e.g. Treasury's BIR returns, which are looked at, not edited): the form's values are still read and seeded into the
   payload, but no Edit Form / Form Preview tabs are offered — the preview opens straight on the PDF and Download PDF prints it as prefilled. */
async function prp_ffOpen(previewOnly = false) {
    const box = $prp('prp-ff');
    $prp('prp-tabs').hidden = previewOnly;
    prp_ffDirty = false;
    if (prp_pdfUrl) { URL.revokeObjectURL(prp_pdfUrl); prp_pdfUrl = null; }
    prp_ffTab('edit');
    prp_showError('');
    box.innerHTML = '<p class="prp-ff-note">Loading the form details…</p>';
    try {
        prp_ffData = (await prp_fetchJson(PRP_API + '/' + PRP_TYPES[prp_type].prefill(prp_payload), { headers: prp_headers(false) })).data;
    } catch (e) {
        prp_setReady(false);
        box.innerHTML = '<p class="prp-ff-note">This form can\'t be printed.</p>';
        prp_showError(e.message);
        return false;
    }
    window[PRP_TYPES[prp_type].form](box, prp_ffData);   // the form's own Edit Form layout (prp_ffForm2307 / prp_ffForm2316)
    if (previewOnly) { prp_ffTab('preview'); return true; }   // the PDF renders and enables Download PDF itself
    prp_setReady(true);
    return true;
}

/** The BIR 2307's Edit Form — the old ACCOUNTING dv-processing.php #bir2307Modal. */
function prp_ffForm2307(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, sigs = data.signatories || [];
    prp_payload = Object.assign({ dv_id: prp_payload.dv_id }, lk.payroll_record_id ? { payroll_record_id: lk.payroll_record_id } : {},
        ed, { descriptions: [...(ed.descriptions || [])] });
    delete prp_payload.quarter;
    // a CoSW payroll DV pays many contract of service workers: one 2307 each — pick the worker (reloads the form for him)
    const workers = data.workers || [];
    const workerPick = workers.length ? `<div class="prp-ff-line">${`<div class="prp-ff-cell is-editable" style="flex:1 1 100%;"><div class="prp-ff-lbl">Worker (CoSW payroll — one 2307 per worker)</div>
        <select id="prp-ff-worker">${workers.map(w => `<option value="${Number(w.payroll_record_id)}"${Number(w.payroll_record_id) === Number(lk.payroll_record_id) ? ' selected' : ''}>${esc(w.name)}${w.tin ? ' — TIN ' + esc(w.tin) : ''} — tax ${peso(w.tax)}</option>`).join('')}</select></div>`}</div>` : '';

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}${opts.req ? ' <span class="prp-ff-req">*</span>' : ''}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const totalBase = (lk.rows || []).reduce((s, r) => s + Number(r.tax_base || 0), 0);
    const totalTax  = (lk.rows || []).reduce((s, r) => s + Number(r.withholding_tax || 0), 0);
    const sigOpts = sigs.map((s, i) => `<option value="${i}">${esc(s.name)}${s.title ? ` (${esc(s.title)})` : ''}</option>`).join('');

    box.innerHTML = `
        <div class="prp-ff-note">Filled from DV ${esc(lk.dv_no)}, its tax lines and the payee record. The ATC amounts are locked to the DV so the
            2307 always matches the DV, its journal entry and the remittance; NHA's payor details are fixed. Changes here apply to this
            printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the DV / NHA</span>
            <span><i class="lg-chg"></i>Changed from the DV / payee value</span></div>
        ${workerPick}
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>2307</b>January 2018 (ENCS)</div>
                <div class="prp-ff-title">Certificate of Creditable Tax Withheld at Source</div></div>
            <div class="prp-ff-line">
                ${cell('1', 'Quarter', `<select id="prp-ff-quarter">${[1, 2, 3, 4].map(q => `<option value="${q}"${q === Number(ed.quarter) ? ' selected' : ''}>Q${q} (${['Jan–Mar', 'Apr–Jun', 'Jul–Sep', 'Oct–Dec'][q - 1]})</option>`).join('')}</select>`)}
                ${cell('', 'For the Period — From', `<input type="date" data-key="period_from" value="${esc(ed.period_from)}">`)}
                ${cell('', 'To', `<input type="date" data-key="period_to" value="${esc(ed.period_to)}">`)}
            </div>
            <div class="prp-ff-part">Part I - Payee Information</div>
            <div class="prp-ff-line">${cell('2', 'Taxpayer Identification Number (TIN)', inp('payee_tin', 'inputmode="numeric" maxlength="17" placeholder="000-000-000-00000" data-tin="1"'), { req: true })}</div>
            <div class="prp-ff-line">${cell('3', 'Payee\'s Name (Last Name, First Name, Middle Name for Individual OR Registered Name for Non-Individual)', inp('payee_name', 'placeholder="Registered business name"'), { req: true })}</div>
            <div class="prp-ff-line">
                ${cell('4', 'Registered Address', `<textarea data-key="payee_address" rows="2" placeholder="Unit/Bldg., Street, Barangay, City">${esc(ed.payee_address)}</textarea>`, { style: 'flex:4 1 300px;' })}
                ${cell('4A', 'ZIP Code', inp('payee_zip', 'inputmode="numeric" maxlength="4" placeholder="e.g. 1101"'))}
            </div>
            <div class="prp-ff-part">Part II - Payor Information</div>
            <div class="prp-ff-line">${cell('6', 'Taxpayer Identification Number (TIN)', lock(lk.payor_tin), { locked: true })}${cell('', 'Nature of Business', lock(lk.payor_nature), { locked: true })}</div>
            <div class="prp-ff-line">${cell('7', 'Payor\'s Name (Registered Name for Non-Individual)', lock(lk.payor_name), { locked: true })}</div>
            <div class="prp-ff-line">
                ${cell('8', 'Registered Address', `<textarea rows="2" readonly tabindex="-1">${esc(lk.payor_address)}</textarea>`, { locked: true, style: 'flex:4 1 300px;' })}
                ${cell('8A', 'ZIP Code', lock(lk.payor_zip), { locked: true })}
            </div>
            <div class="prp-ff-part">Part III - Details of Monthly Income Payments and Taxes Withheld</div>
            <table><thead><tr><th>Income Payments Subject to Expanded Withholding Tax</th><th style="width:130px;">ATC</th>
                <th class="r" style="width:150px;">Amount of Income Payments (Total for the Quarter, ₱)</th><th class="r" style="width:140px;">Tax Withheld for the Quarter (₱)</th></tr></thead>
                <tbody>${(lk.rows || []).map((r, i, all) => `${/^WB/i.test(r.atc_code) && !(i > 0 && /^WB/i.test(all[i - 1].atc_code))
                    // percentage-tax codes (WB…) go in the form's second table, as on the printed 2307 (the rows come EWT first, then WB)
                    ? '<tr><th colspan="4" style="text-align:left;">Money Payments Subject to Withholding of Business Tax (Government &amp; Private)</th></tr>' : ''}<tr>
                    <td class="is-editable"><input type="text" data-desc="${i}" value="${esc((ed.descriptions || [])[i])}" placeholder="e.g. Purchase of office supplies" title="Description of the income payment — printed on the certificate"></td>
                    <td class="is-locked"><input type="text" class="lock" value="${esc(r.atc_code)}${r.rate != null ? ` (${Number(r.rate)}%)` : ''}" readonly tabindex="-1" title="Locked — from the DV's tax lines"></td>
                    <td class="r is-locked"><input type="text" class="lock" value="${peso(r.tax_base)}" readonly tabindex="-1"></td>
                    <td class="r is-locked"><input type="text" class="lock" value="${peso(r.withholding_tax)}" readonly tabindex="-1"></td></tr>`).join('')}</tbody>
                <tfoot><tr><td colspan="2" class="r">Total</td><td class="r">₱${peso(totalBase)}</td><td class="r">₱${peso(totalTax)}</td></tr></tfoot></table>
            ${totalBase - Number(lk.gross || 0) > 0.005 ? `<div class="prp-ff-warn">Total tax base (₱${peso(totalBase)}) exceeds DV gross amount (₱${peso(lk.gross)})</div>` : ''}
            <div class="prp-ff-part">Signature over Printed Name of Payor/Payor's Authorized Representative/Tax Agent</div>
            <div class="prp-ff-line">
                ${cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', `<select id="prp-ff-sig" title="Who signs for NHA — pick from the list or choose 'Enter manually'">
                    ${sigOpts}<option value="__other__">— Enter manually —</option></select>
                    <input type="text" id="prp-ff-sig-text" data-key="signatory_name" placeholder="Type full name" style="display:none;margin-top:4px;">
                    <a href="#" class="prp-ff-back" id="prp-ff-sig-back" style="display:none;">← Back to list</a>`, { style: 'flex:2 1 260px;' })}
                ${cell('', 'Title / Designation', inp('signatory_title', 'placeholder="e.g. Officer-In-Charge, Acctg. Dept."'), { style: 'flex:2 1 220px;' })}
            </div>
            <div class="prp-ff-line">
                ${cell('', 'TIN of Signatory', inp('signatory_tin', 'inputmode="numeric" maxlength="17" placeholder="000-000-000" data-tin="1"'))}
                ${cell('', 'Date Signed <span style="font-weight:400;">(not printed — the form has no box for it)</span>', `<input type="date" data-key="signatory_date" value="${esc(ed.signatory_date)}">`)}
            </div>
        </div>`;

    // every change → the payload, the yellow "changed" mark, and a fresh PDF next time Form Preview opens
    const changed = (el, original) => { el.classList.toggle('edited', el.value !== String(original ?? '')); prp_ffDirty = true; };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener('input', () => {
        if (el.dataset.tin) el.value = prp_ffTin(el.value);
        prp_payload[el.dataset.key] = el.value;
        changed(el, ed[el.dataset.key]);
    }));
    box.querySelectorAll('[data-desc]').forEach(el => el.addEventListener('input', () => {
        prp_payload.descriptions[Number(el.dataset.desc)] = el.value;
        changed(el, (ed.descriptions || [])[Number(el.dataset.desc)]);
    }));
    // the worker of a CoSW payroll DV → that worker's 2307 (payee + tax lines): reload the form for him
    $prp('prp-ff-worker')?.addEventListener('change', e => {
        prp_payload = { dv_id: prp_payload.dv_id, payroll_record_id: Number(e.target.value) };
        prp_ffOpen();
    });
    // 1 Quarter → the period's first and last day (in the DV's fiscal year), as the old window
    $prp('prp-ff-quarter').addEventListener('change', e => {
        const q = Number(e.target.value), y = Number(lk.fiscal_year), m1 = (q - 1) * 3 + 1, pad = n => String(n).padStart(2, '0');
        const set = (k, v) => { const el = box.querySelector(`[data-key="${k}"]`); el.value = v; el.dispatchEvent(new Event('input')); };
        set('period_from', `${y}-${pad(m1)}-01`);
        set('period_to', `${y}-${pad(m1 + 2)}-${pad(new Date(y, m1 + 2, 0).getDate())}`);
        e.target.classList.toggle('edited', q !== Number(ed.quarter));
    });
    // signatory: pick from the list (its title / TIN fill in) or "Enter manually"
    const sel = $prp('prp-ff-sig'), txt = $prp('prp-ff-sig-text'), back = $prp('prp-ff-sig-back');
    const setField = (k, v) => { const el = box.querySelector(`[data-key="${k}"]`); el.value = v; prp_payload[k] = v; changed(el, ed[k]); };
    sel.addEventListener('change', () => {
        if (sel.value === '__other__') {
            sel.style.display = 'none'; txt.style.display = ''; back.style.display = ''; txt.value = ''; prp_payload.signatory_name = '';
            txt.focus(); prp_ffDirty = true;
            return;
        }
        const s = sigs[Number(sel.value)] || {};
        prp_payload.signatory_name = s.name || '';
        sel.classList.toggle('edited', (s.name || '') !== String(ed.signatory_name ?? ''));
        setField('signatory_title', s.title || '');
        setField('signatory_tin', s.tin || '');
    });
    back.addEventListener('click', e => {
        e.preventDefault();
        sel.style.display = ''; txt.style.display = 'none'; back.style.display = 'none';
        sel.value = '0'; sel.dispatchEvent(new Event('change'));
    });
}

/**
 * The BIR 2316's Edit Form — the old ACCOUNTING income-tax-withheld.php 2316 window: the employee's Part I details,
 * minimum wage earner, the previous employer (Part III), the signatories and the CTC are editable; the year, the
 * employee's name, NHA (Part II) and every amount (19–52, from the annualization) are locked. Items 23–28 follow the
 * previous employer's figures as they're typed (the server recomputes them the same way when printing).
 */
function prp_ffForm2316(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, am = lk.amounts || {};
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr, employee_id: prp_payload.employee_id }, ed);

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const date = k => `<input type="date" data-key="${k}" value="${esc(ed[k])}">`;
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const amt  = (id, v) => `<input type="text" class="lock" id="prp-ff-${id}" value="${peso(v)}" readonly tabindex="-1" style="text-align:right;font-family:'IBM Plex Mono',monospace;">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };

    box.innerHTML = `
        <div class="prp-ff-note">Filled from ${esc(lk.employee_name)}'s ${esc(lk.year)} annualization (Payroll Management → Annualization). The amounts are
            locked to it — correct the payroll and annualize again to change them; NHA's employer details are fixed. Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the annualization / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>2316</b>September 2021 (ENCS)</div>
                <div class="prp-ff-title">Certificate of Compensation Payment / Tax Withheld<br><small style="font-weight:400;">For Compensation Payment With or Without Tax Withheld</small></div></div>
            ${line(cell('1', 'For the Year', lock(lk.year), L), cell('2', 'For the Period — From (MMDD)', inp('period_from', 'maxlength="4" inputmode="numeric"')), cell('', 'To (MMDD)', inp('period_to', 'maxlength="4" inputmode="numeric"')))}
            <div class="prp-ff-part">Part I - Employee Information</div>
            ${line(cell('3', 'Taxpayer Identification Number (TIN)', inp('employee_tin', 'inputmode="numeric" maxlength="16" placeholder="000-000-000-0000" data-tin="1"')), cell('4', 'RDO Code', inp('rdo_code', 'maxlength="5"')))}
            ${line(cell('5', 'Employee\'s Name (Last Name, First Name, Middle Name)', lock(lk.employee_name), L))}
            ${line(cell('6', 'Registered Address', inp('employee_address'), { style: 'flex:4 1 300px;' }), cell('6A', 'ZIP Code', inp('employee_zip', 'maxlength="4" inputmode="numeric"')))}
            ${line(cell('6B', 'Local Home Address', inp('employee_home_address'), { style: 'flex:4 1 300px;' }), cell('6C', 'ZIP Code', inp('employee_home_zip', 'maxlength="4" inputmode="numeric"')))}
            ${line(cell('6D', 'Foreign Address', inp('employee_foreign_address')))}
            ${line(cell('7', 'Date of Birth', date('date_of_birth')), cell('8', 'Contact Number', inp('contact_number')))}
            ${line(cell('9', 'Statutory Minimum Wage rate per day', inp('mwe_rate_day', 'inputmode="decimal"')), cell('10', 'Statutory Minimum Wage rate per month', inp('mwe_rate_month', 'inputmode="decimal"')),
                   cell('11', 'Minimum Wage Earner (MWE)', `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" id="prp-ff-mwe" style="width:auto;"${ed.is_mwe ? ' checked' : ''}> whose compensation is exempt</label>`))}
            <div class="prp-ff-part">Part II - Employer Information (Present)</div>
            ${line(cell('12', 'Taxpayer Identification Number (TIN)', lock(lk.employer_tin), L), cell('15', 'Type of Employer', lock('Main Employer'), L))}
            ${line(cell('13', 'Employer\'s Name', lock(lk.employer_name), L))}
            ${line(cell('14', 'Registered Address', lock(lk.employer_address), { locked: true, style: 'flex:4 1 300px;' }), cell('14A', 'ZIP Code', lock(lk.employer_zip), L))}
            <div class="prp-ff-part">Part III - Employer Information (Previous)</div>
            ${line(cell('16', 'Taxpayer Identification Number (TIN)', inp('prev_employer_tin', 'inputmode="numeric" maxlength="16" placeholder="000-000-000-0000" data-tin="1"')), cell('17', 'Employer\'s Name', inp('prev_employer_name'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('18', 'Registered Address', inp('prev_employer_address'), { style: 'flex:4 1 300px;' }), cell('18A', 'ZIP Code', inp('prev_employer_zip', 'maxlength="4" inputmode="numeric"')))}
            <div class="prp-ff-part">Part IV-A - Summary</div>
            ${line(cell('19', 'Gross Compensation Income from Present Employer', amt('i19', am.i19), L), cell('20', 'Less: Total Non-Taxable / Exempt Compensation (38)', amt('i20', am.i20), L))}
            ${line(cell('21', 'Taxable Compensation Income from Present Employer (52)', amt('i21', am.i21), L), cell('22', 'Add: Taxable Compensation Income from Previous Employer', inp('taxable_previous', 'inputmode="decimal" placeholder="0.00"')))}
            ${line(cell('23', 'Gross Taxable Compensation Income', amt('i23', am.i23), L), cell('24', 'Tax Due', amt('i24', am.i24), L))}
            ${line(cell('25A', 'Amount of Taxes Withheld — Present Employer', amt('i25a', am.i25a), L), cell('25B', 'Amount of Taxes Withheld — Previous Employer', inp('tax_withheld_previous', 'inputmode="decimal" placeholder="0.00"')))}
            ${line(cell('26', 'Total Amount of Taxes Withheld as adjusted', amt('i26', am.i26), L), cell('27', '5% Tax Credit (PERA Act of 2008)', amt('i27', am.i27), L), cell('28', 'Total Taxes Withheld', amt('i28', am.i28), L))}
            <div class="prp-ff-note" id="prp-ff-adj" style="margin:0;border-radius:0;">${Number(am.adjustment) > 0.5 ? `Still to withhold (December): ₱${peso(am.adjustment)}` : (Number(am.adjustment) < -0.5 ? `Over-withheld — to refund: ₱${peso(-am.adjustment)}` : 'Withheld tax equals the tax due.')}</div>
            <div class="prp-ff-part">Part IV-B - Details of Compensation Income</div>
            ${line(cell('34', '13th Month Pay and Other Benefits (≤ ₱90,000)', amt('i34', am.i34), L), cell('35', 'De Minimis Benefits', amt('i35', am.i35), L))}
            ${line(cell('36', 'SSS, GSIS, PHIC, Pag-IBIG Contributions and Union Dues', amt('i36', am.i36), L), cell('37', 'Salaries and Other Forms of Compensation (non-taxable — PERA)', amt('i37', am.i37), L))}
            ${line(cell('38', 'Total Non-Taxable / Exempt Compensation Income', amt('i38', am.i38), L))}
            ${line(cell('39', 'Basic Salary (taxable, less contributions)', amt('i39', am.i39), L), cell('48', '13th Month Pay and Other Benefits (over ₱90,000)', amt('i48', am.i48), L), cell('52', 'Total Taxable Compensation Income', amt('i52', am.i52), L))}
            <div class="prp-ff-part">Signatures</div>
            ${line(cell('53', 'Present Employer / Authorized Agent — Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('employer_signatory'), { style: 'flex:2 1 260px;' }), cell('', 'Date Signed', date('date_signed')))}
            ${line(cell('54', 'Employee — Printed Name', inp('employee_signatory'), { style: 'flex:2 1 260px;' }), cell('', 'Date Signed', date('date_signed_2')))}
            ${line(cell('', 'CTC / Valid ID No. of Employee', inp('ctc_no')), cell('', 'Place of Issue', inp('ctc_place')), cell('', 'Date Issued', date('ctc_date')), cell('', 'Amount Paid, if CTC', inp('ctc_amount', 'inputmode="decimal"')))}
        </div>`;

    // items 23–28 follow the previous employer's figures (as the server computes them): 23 = 21 + 22; 24/26/28 = tax on 23
    const TAX = [[8000000, 2202500, 0.35], [2000000, 402500, 0.30], [800000, 102500, 0.25], [400000, 22500, 0.20], [250000, 0, 0.15]];
    const tax = x => { for (const [o, b, r] of TAX) if (x > o) return Math.round((b + (x - o) * r) * 100) / 100; return 0; };
    const num = v => Number(String(v || '').replace(/,/g, '')) || 0;
    const recalc = () => {
        const i23 = Math.round((Number(am.i21) + num(prp_payload.taxable_previous)) * 100) / 100, i24 = tax(i23);
        const adj = Math.round((i24 - Number(am.i25a) - num(prp_payload.tax_withheld_previous)) * 100) / 100;
        $prp('prp-ff-i23').value = peso(i23);
        ['i24', 'i26', 'i28'].forEach(k => { $prp('prp-ff-' + k).value = peso(i24); });
        $prp('prp-ff-adj').textContent = adj > 0.5 ? `Still to withhold (December): ₱${peso(adj)}` : (adj < -0.5 ? `Over-withheld — to refund: ₱${peso(-adj)}` : 'Withheld tax equals the tax due.');
    };
    const changed = (el, original) => { el.classList.toggle('edited', el.value !== String(original ?? '')); prp_ffDirty = true; };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener('input', () => {
        if (el.dataset.tin) el.value = prp_ffTin(el.value);
        prp_payload[el.dataset.key] = el.value;
        changed(el, ed[el.dataset.key]);
        if (el.dataset.key === 'taxable_previous' || el.dataset.key === 'tax_withheld_previous') recalc();
    }));
    $prp('prp-ff-mwe').addEventListener('change', e => {
        prp_payload.is_mwe = e.target.checked;
        e.target.closest('label').classList.toggle('edited', e.target.checked !== !!ed.is_mwe);
        prp_ffDirty = true;
    });
}

/**
 * The BIR 1601-C's Edit Form (Bir1601cPrintService::prefill()): Part II's payroll figures (14, 17–20, 25) are locked to the month's
 * employee payrolls; the items FIMS doesn't keep (15/16 MWE, 23, 26, 28/29, 32–34), NHA's RDO / contact / email, the signatory and
 * Part III's payment are editable. The totals (21, 22, 24, 27, 30, 31, 35, 36) follow as they're typed — the server computes them
 * the same way when printing.
 */
function prp_ffForm1601c(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, fg = lk.figures || {};
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr, month: prp_payload.month }, ed);

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const money = k => inp(k, 'inputmode="decimal" style="text-align:right;font-family:\'IBM Plex Mono\',monospace;"');
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const amt  = (id, v) => `<input type="text" class="lock" id="prp-ff-${id}" value="${peso(v)}" readonly tabindex="-1" style="text-align:right;font-family:'IBM Plex Mono',monospace;">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const chk = (k, label) => `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="${k}" style="width:auto;"${ed[k] ? ' checked' : ''}> ${label}</label>`;
    const rows = [['', '— none —'], ['37', '37 Cash / Bank Debit Memo'], ['38', '38 Check'], ['39', '39 Tax Debit Memo'], ['40', '40 Others (specify)']];

    box.innerHTML = `
        <div class="prp-ff-note">${esc(lk.month_name)} ${esc(lk.year)} — ${esc((lk.payrolls || []).join(' · '))} (${esc(lk.employees)} employees; a CoSW payroll is not
            compensation and is left out). Items 14, 17–20 and 25 are locked to the imported payroll — correct the payroll to change them; NHA's details are
            fixed. ${(lk.remittances || []).length ? `Part III is prefilled from the month's BIR remittance DV ${esc((lk.remittances || []).map(r => r.dv_no).filter(Boolean).join(', '))}.` : 'No BIR remittance DV for this month yet — fill in Part III when it is paid.'}
            Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the payroll / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>1601-C</b>January 2018 (ENCS)</div>
                <div class="prp-ff-title">Monthly Remittance Return of Income Taxes Withheld on Compensation</div></div>
            ${line(cell('1', 'For the Month', lock(`${String(lk.month).padStart(2, '0')}/${lk.year}`), L), cell('2', 'Amended Return?', chk('amended', 'Yes')),
                   cell('3', 'Any Taxes Withheld?', lock(Number(fg.i25) > 0 ? 'Yes' : 'No'), L), cell('4', 'Number of Sheet/s Attached', inp('sheets_attached', 'maxlength="2"')), cell('5', 'ATC', lock('WW010'), L))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('6', 'TIN', lock(lk.agent_tin), L), cell('7', 'RDO Code', inp('rdo_code', 'maxlength="5"')))}
            ${line(cell('8', 'Withholding Agent\'s Name', lock(lk.agent_name), L))}
            ${line(cell('9', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('9A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('10', 'Contact Number', inp('contact_number')), cell('11', 'Category', lock('Government'), L), cell('12', 'Email Address', inp('email')))}
            ${line(cell('13', 'Payees availing of tax relief (Special Law / Tax Treaty)?', chk('relief', 'Yes')), cell('13A', 'If yes, specify', inp('relief_specify'), { style: 'flex:2 1 260px;' }))}
            <div class="prp-ff-part">Part II - Computation of Tax</div>
            ${line(cell('14', 'Total Amount of Compensation', amt('i14', fg.i14), L))}
            ${line(cell('15', 'Statutory Minimum Wage (MWEs)', money('i15')), cell('16', 'Holiday / OT / Night Shift / Hazard Pay (MWEs)', money('i16')))}
            ${line(cell('17', '13th Month Pay and Other Benefits (≤ ₱90,000, year-to-date)', amt('i17', fg.i17), L), cell('18', 'De Minimis Benefits', amt('i18', fg.i18), L))}
            ${line(cell('19', 'SSS, GSIS, PHIC, HDMF Contributions & Union Dues (employee share)', amt('i19', fg.i19), L), cell('20', 'Other Non-Taxable Compensation', amt('i20', fg.i20), L), cell('', 'Specify', inp('i20_specify')))}
            ${line(cell('21', 'Total Non-Taxable Compensation', amt('i21', fg.i21), L), cell('22', 'Total Taxable Compensation', amt('i22', fg.i22), L))}
            ${line(cell('23', 'Less: Taxable compensation not subject to withholding (₱250,000 & below a year)', money('i23')), cell('24', 'Net Taxable Compensation', amt('i24', fg.i24), L))}
            ${line(cell('25', 'Total Taxes Withheld', amt('i25', fg.i25), L), cell('26', 'Add/(Less): Adjustment from Previous Month/s', money('i26')), cell('27', 'Taxes Withheld for Remittance', amt('i27', fg.i27), L))}
            ${line(cell('28', 'Less: Tax Remitted in Return Previously Filed (amended)', money('i28')), cell('29', 'Other Remittances Made', money('i29')), cell('', 'Specify', inp('i29_specify')))}
            ${line(cell('30', 'Total Tax Remittances Made', amt('i30', fg.i30), L), cell('31', 'Tax Still Due / (Over-remittance)', amt('i31', fg.i31), L))}
            ${line(cell('32', 'Surcharge', money('i32')), cell('33', 'Interest', money('i33')), cell('34', 'Compromise', money('i34')), cell('35', 'Total Penalties', amt('i35', fg.i35), L))}
            ${line(cell('36', 'TOTAL AMOUNT STILL DUE / (Over-remittance)', amt('i36', fg.i36), L))}
            ${prp_1601cComputation(lk)}
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }), cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', 'Tax Agent Accreditation No. / Attorney\'s Roll No.', inp('tax_agent_no')), cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`), cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
            <div class="prp-ff-part">Part III - Details of Payment</div>
            ${line(cell('', 'Paid by', `<select data-key="payment_row">${rows.map(([v, t]) => `<option value="${v}"${String(ed.payment_row) === v ? ' selected' : ''}>${t}</option>`).join('')}</select>`),
                   cell('', 'Drawee Bank / Agency', inp('pay_bank')), cell('', 'Number', inp('pay_no')))}
            ${line(cell('', 'Date', `<input type="date" data-key="pay_date" value="${esc(ed.pay_date)}">`), cell('', 'Amount', money('pay_amt')), cell('', '40 Others — specify (7 characters)', inp('pay_specify', 'maxlength="7"')))}
        </div>`;

    // the totals follow the typed items (the server computes them the same way): 21 = 15…20, 22 = 14 − 21, 24 = 22 − 23, 27 = 25 + 26,
    // 30 = 28 + 29, 31 = 27 − 30, 35 = 32 + 33 + 34, 36 = 31 + 35
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const r2 = x => Math.round(x * 100) / 100;
    const recalc = () => {
        const p = prp_payload, g = k => num(p[k]);
        const i21 = r2(g('i15') + g('i16') + Number(fg.i17) + Number(fg.i18) + Number(fg.i19) + Number(fg.i20)), i22 = r2(Number(fg.i14) - i21), i24 = r2(i22 - g('i23'));
        const i27 = r2(Number(fg.i25) + g('i26')), i30 = r2(g('i28') + g('i29')), i31 = r2(i27 - i30), i35 = r2(g('i32') + g('i33') + g('i34'));
        Object.entries({ i21, i22, i24, i27, i30, i31, i35, i36: r2(i31 + i35) }).forEach(([k, v]) => { $prp('prp-ff-' + k).value = peso(v); });
    };
    const changed = (el, original) => { el.classList.toggle('edited', el.value !== String(original ?? '')); prp_ffDirty = true; };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => {
        prp_payload[el.dataset.key] = el.value;
        changed(el, ed[el.dataset.key]);
        if (/^i\d+$/.test(el.dataset.key)) recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/**
 * 1601-C "Show computation": the month's items per employee (PayrollManagementService::bir1601cFigures() per_employee) — compensation (14),
 * 13th month & benefits exempt this month (17, the ₱90,000 cap counted year-to-date; the year-to-date total beside it), de minimis (18),
 * contributions (19), other non-taxable / PERA (20), taxable (14 less 17–20) and tax withheld (25), with totals that equal those items.
 * Collapsed by default; display only. (Review item — remove this function, its call in prp_ffForm1601c() and per_employee if not kept.)
 */
function prp_1601cComputation(lk) {
    const rows = lk.per_employee || [];
    if (!rows.length) return '';
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const cols = [['compensation', '14 Compensation'], ['benefits', '17 Benefits exempt'], ['de_minimis', '18 De minimis'], ['contributions', '19 Contributions'],
                  ['non_taxable', '20 PERA / non-taxable'], ['taxable', 'Taxable (14 − 17…20)'], ['tax', '25 Tax withheld']];
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:right;background:var(--afims-surface-subtle,#F4F7FA);white-space:nowrap;';
    const td = 'padding:5px 8px;border-top:1px solid var(--afims-border,#E4ECF2);font-size:var(--fs-sm);text-align:right;white-space:nowrap;';
    const sum = k => rows.reduce((a, r) => a + Number(r[k] || 0), 0);
    const body = rows.map(r => `<tr><td style="${td}text-align:left;">${esc(r.name)}<div style="font-size:var(--fs-xs);color:var(--subtle,#62657E);">${esc(r.employee_no)}</div></td>
        ${cols.map(([k]) => `<td style="${td}">${peso(r[k])}</td>`).join('')}<td style="${td}color:var(--subtle,#62657E);">${peso(r.benefits_ytd)}</td></tr>`).join('');
    const total = `<tr style="font-weight:700;"><td style="${td}text-align:left;">Total (${rows.length})</td>${cols.map(([k]) => `<td style="${td}">${peso(sum(k))}</td>`).join('')}<td style="${td}"></td></tr>`;
    return `<details class="prp-1601c-comp" style="margin:10px 0 4px;">
        <summary style="cursor:pointer;font-weight:600;font-size:var(--fs-sm);color:var(--afims-primary,#0B3D91);">Show computation — the items above per employee</summary>
        <p style="margin:6px 0;font-size:var(--fs-xs);color:var(--subtle,#62657E);">From the month's employee payrolls, by each pay item's Tax Treatment (Payroll Setup). Benefits are
            exempt up to ₱90,000 per employee for the year and de minimis up to each benefit's limit, both counted year-to-date (the last column: exempt benefits so far this year).
            The totals equal items 14, 17, 18, 19, 20, 22 (with 15 / 16 / 23 at zero) and 25.</p>
        <div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;min-width:900px;">
            <thead><tr><th style="${th}text-align:left;">Employee</th>${cols.map(([, l]) => `<th style="${th}">${l}</th>`).join('')}<th style="${th}">Benefits exempt YTD</th></tr></thead>
            <tbody>${body}${total}</tbody></table></div></details>`;
}

/**
 * The BIR 0619-E's Edit Form (Bir0619ePrintService::prefill()): item 14 is locked to the month's EWT on the Remittance List (vendors and
 * CoSW workers; percentage tax is on 1600-PT), shown per ATC; 15, 17A–17C, NHA's RDO / contact / email, the signatory and Part III's
 * payment are editable. 16, 17D and 18 follow as they're typed — the server computes them the same way when printing.
 */
function prp_ffForm0619e(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, fg = lk.figures || {};
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr, month: prp_payload.month }, ed);

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const money = k => inp(k, 'inputmode="decimal" style="text-align:right;font-family:\'IBM Plex Mono\',monospace;"');
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const amt  = (id, v) => `<input type="text" class="lock" id="prp-ff-${id}" value="${peso(v)}" readonly tabindex="-1" style="text-align:right;font-family:'IBM Plex Mono',monospace;">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const rows = [['', '— none —'], ['19', '19 Cash / Bank Debit Memo'], ['20', '20 Check'], ['21', '21 Tax Debit Memo'], ['22', '22 Others (specify)']];
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:left;background:var(--afims-surface-subtle,#F4F7FA);';
    const td = 'padding:5px 8px;border-top:1px solid var(--afims-border,#E4ECF2);font-size:var(--fs-sm);';
    const atcRows = (lk.atc || []).map(a => `<tr><td style="${td}font-weight:600;">${esc(a.atc_code)}</td><td style="${td}">${esc(a.nature)}</td>
        <td style="${td}text-align:right;">${a.rate !== null ? esc(Number(a.rate)) + '%' : '—'}</td><td style="${td}text-align:right;">${peso(a.base)}</td>
        <td style="${td}text-align:right;font-weight:600;">${peso(a.amount)}</td></tr>`).join('');
    const dvs = lk.remit_dvs || [];

    box.innerHTML = `
        <div class="prp-ff-note">${esc(lk.month_name)} ${esc(lk.year)} — the EWT withheld on ${esc(lk.vouchers)} released voucher(s) on the Remittance List
            (vendors and CoSW workers; a percentage tax such as WB080 is filed on 1600-PT and is left out). Item 14 is locked to those lines; NHA's details are fixed.
            ${dvs.length && !Number(lk.not_remitted) ? `Part III is prefilled from the month's BIR Remittance DV ${esc(dvs.map(v => v.dv_no).join(', '))} — type the BIR receipt / eROR no.`
              : `₱${peso(lk.not_remitted)} of it is not in a released BIR Remittance DV yet — fill in Part III when it is paid.`} Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the Remittance List / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>0619-E</b>January 2018</div>
                <div class="prp-ff-title">Monthly Remittance Form of Creditable Income Taxes Withheld (Expanded)</div></div>
            ${line(cell('1', 'For the Month (MM/YYYY)', lock(`${String(lk.month).padStart(2, '0')}/${lk.year}`), L), cell('2', 'Due Date', lock(lk.due_date), L),
                   cell('3', 'Amended Form?', `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="amended" style="width:auto;"${ed.amended ? ' checked' : ''}> Yes</label>`),
                   cell('4', 'Any Taxes Withheld?', lock(Number(fg.i14) > 0 ? 'Yes' : 'No'), L), cell('5', 'ATC', lock('WME10'), L), cell('6', 'Tax Type Code', lock('WE'), L))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('7', 'TIN', lock(lk.agent_tin), L), cell('8', 'RDO Code', inp('rdo_code', 'maxlength="5"')))}
            ${line(cell('9', "Withholding Agent's Name", lock(lk.agent_name), L))}
            ${line(cell('10', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('10A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('11', 'Contact Number', inp('contact_number')), cell('12', 'Category', lock('Government'), L), cell('13', 'Email Address', inp('email')))}
            <div class="prp-ff-part">Part II - Tax Remittance</div>
            <div style="overflow-x:auto;margin-bottom:8px;"><table style="width:100%;border-collapse:collapse;">
                <thead><tr><th style="${th}">ATC</th><th style="${th}">Nature of Income Payment</th><th style="${th}text-align:right;">Rate</th>
                    <th style="${th}text-align:right;">Tax Base</th><th style="${th}text-align:right;">Tax Withheld</th></tr></thead>
                <tbody>${atcRows}</tbody></table></div>
            ${line(cell('14', 'Amount of Remittance', amt('i14', fg.i14), L), cell('15', 'Less: Amount Remitted from Previously Filed Form (amended)', money('i15')), cell('16', 'Net Amount of Remittance', amt('i16', fg.i16), L))}
            ${line(cell('17A', 'Surcharge', money('i17a')), cell('17B', 'Interest', money('i17b')), cell('17C', 'Compromise', money('i17c')), cell('17D', 'Total Penalties', amt('i17d', fg.i17d), L))}
            ${line(cell('18', 'TOTAL AMOUNT OF REMITTANCE', amt('i18', fg.i18), L))}
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }), cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', 'Tax Agent Accreditation No. / Attorney\'s Roll No.', inp('tax_agent_no')), cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`), cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
            <div class="prp-ff-part">Part III - Details of Payment</div>
            ${line(cell('', 'Paid by', `<select data-key="payment_row">${rows.map(([v, t]) => `<option value="${v}"${String(ed.payment_row) === v ? ' selected' : ''}>${t}</option>`).join('')}</select>`),
                   cell('', 'Drawee Bank / Agency', inp('pay_bank')), cell('', 'Number', inp('pay_no')))}
            ${line(cell('', 'Date', `<input type="date" data-key="pay_date" value="${esc(ed.pay_date)}">`), cell('', 'Amount', money('pay_amt')), cell('', '22 Others — specify (7 characters)', inp('pay_specify', 'maxlength="7"')))}
        </div>`;

    // the totals follow the typed items (the server computes them the same way): 16 = 14 − 15, 17D = 17A + 17B + 17C, 18 = 16 + 17D
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const r2 = x => Math.round(x * 100) / 100;
    const recalc = () => {
        const g = k => num(prp_payload[k]);
        const i16 = r2(Number(fg.i14) - g('i15')), i17d = r2(g('i17a') + g('i17b') + g('i17c'));
        Object.entries({ i16, i17d, i18: r2(i16 + i17d) }).forEach(([k, v]) => { $prp('prp-ff-' + k).value = peso(v); });
    };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => {
        prp_payload[el.dataset.key] = el.value;
        el.classList.toggle('edited', el.value !== String(ed[el.dataset.key] ?? ''));
        prp_ffDirty = true;
        if (/^i\d+[a-d]?$/.test(el.dataset.key)) recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/**
 * The BIR 1601-EQ's Edit Form (Bir1601eqPrintService::prefill()): item 19 is locked to the quarter's EWT on the Remittance List (vendors and CoSW
 * workers), shown per ATC (rows 13–18); 20 / 21 (the 1st / 2nd month's 0619-E remittances, prefilled with those months' EWT), 22–24, the penalties
 * 27–29, NHA's RDO / contact / email, the signatory and Part III's payment (the 3rd month's BIR Remittance DV) are editable. 25, 26, 30 and 31
 * follow as they're typed — the server computes them the same way when printing.
 */
function prp_ffForm1601eq(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, fg = lk.figures || {};
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr, month: prp_payload.month }, ed);

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const money = k => inp(k, 'inputmode="decimal" style="text-align:right;font-family:\'IBM Plex Mono\',monospace;"');
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const amt  = (id, v) => `<input type="text" class="lock" id="prp-ff-${id}" value="${peso(v)}" readonly tabindex="-1" style="text-align:right;font-family:'IBM Plex Mono',monospace;">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const opts = (list, cur) => list.map(([v, t]) => `<option value="${v}"${String(cur) === v ? ' selected' : ''}>${t}</option>`).join('');
    const rows = [['', '— none —'], ['32', '32 Cash / Bank Debit Memo'], ['33', '33 Check'], ['34', '34 Tax Debit Memo'], ['35', '35 Others (specify)']];
    const over = [['', '— none —'], ['refund', 'To be refunded'], ['tcc', 'To be issued a Tax Credit Certificate'], ['carry', 'To be carried over as a tax credit']];
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:left;background:var(--afims-surface-subtle,#F4F7FA);';
    const td = 'padding:5px 8px;border-top:1px solid var(--afims-border,#E4ECF2);font-size:var(--fs-sm);';
    const r = 'text-align:right;';
    const atc = lk.atc || [], months = lk.months || [], dvs = lk.remit_dvs || [];
    const atcRows = atc.map((a, i) => `<tr><td style="${td}">${i < 6 ? 13 + i : '<i>attach</i>'}</td><td style="${td}font-weight:600;">${esc(a.atc_code) || '—'}</td><td style="${td}">${esc(a.nature)}</td>
        <td style="${td}${r}">${peso(a.base)}</td><td style="${td}${r}">${a.rate !== null ? esc(Number(a.rate)) + '%' : '—'}</td><td style="${td}${r}font-weight:600;">${peso(a.amount)}</td></tr>`).join('');
    const more = atc.length > 6 ? ' More than 6 ATC codes: the rest go on an attached sheet (item 5).' : '';

    box.innerHTML = `
        <div class="prp-ff-note">${['', '1st', '2nd', '3rd', '4th'][lk.quarter]} quarter ${esc(lk.year)} — the EWT withheld on ${esc(lk.vouchers)} released voucher(s) on the Remittance List
            (vendors and CoSW workers; a percentage tax such as WB080 is filed on 1600-PT, a withholding VAT on 1600-VT, and both are left out). Item 19 is locked to those lines; NHA's details are fixed.${more}
            Items 20 and 21 are prefilled with the EWT of ${esc((months[0] || {}).month_name)} (₱${peso((months[0] || {}).ewt)}) and ${esc((months[1] || {}).month_name)} (₱${peso((months[1] || {}).ewt)}) — what their 0619-E remitted.
            ${dvs.length && !Number(lk.not_remitted) ? `Part III is prefilled from ${esc((months[2] || {}).month_name)}'s BIR Remittance DV ${esc(dvs.map(v => v.dv_no).join(', '))} — type the BIR receipt / eROR no.`
              : `₱${peso(lk.not_remitted)} of ${esc((months[2] || {}).month_name)}'s EWT is not in a released BIR Remittance DV yet — fill in Part III when it is paid.`} Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the Remittance List / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>1601-EQ</b>January 2019 (ENCS)</div>
                <div class="prp-ff-title">Quarterly Remittance Return of Creditable Income Taxes Withheld (Expanded)</div></div>
            ${line(cell('1', 'For the Year (YYYY)', lock(lk.year), L), cell('2', 'Quarter', lock(['', '1st', '2nd', '3rd', '4th'][lk.quarter]), L),
                   cell('3', 'Amended Return?', `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="amended" style="width:auto;"${ed.amended ? ' checked' : ''}> Yes</label>`),
                   cell('4', 'Any Taxes Withheld?', lock(Number(fg.i19) > 0 ? 'Yes' : 'No'), L), cell('5', 'Number of Sheet/s Attached', inp('sheets_attached', 'maxlength="2"')))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('6', 'TIN', lock(lk.agent_tin), L), cell('7', 'RDO Code', inp('rdo_code', 'maxlength="5"')))}
            ${line(cell('8', "Withholding Agent's Name", lock(lk.agent_name), L))}
            ${line(cell('9', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('9A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('10', 'Contact Number', inp('contact_number')), cell('11', 'Category', lock('Government'), L), cell('12', 'Email Address', inp('email')))}
            <div class="prp-ff-part">Part II - Computation of Tax</div>
            <div style="overflow-x:auto;margin-bottom:8px;"><table style="width:100%;border-collapse:collapse;">
                <thead><tr><th style="${th}">Item</th><th style="${th}">ATC</th><th style="${th}">Nature of Income Payment</th><th style="${th}${r}">Tax Base</th>
                    <th style="${th}${r}">Rate</th><th style="${th}${r}">Tax Withheld</th></tr></thead>
                <tbody>${atcRows}</tbody></table></div>
            ${line(cell('19', 'Total Taxes Withheld for the Quarter', amt('i19', fg.i19), L))}
            ${line(cell('20', 'Less: Remittances Made — 1st Month of the Quarter', money('i20')), cell('21', 'Less: Remittances Made — 2nd Month of the Quarter', money('i21')),
                   cell('22', 'Over-remittance from Previous Quarter of the same taxable year', money('i22')))}
            ${line(cell('23', 'Tax Remitted in Return Previously Filed (amended)', money('i23')), cell('24', 'Other Payments Made', money('i24')), cell('25', 'Total Remittances Made', amt('i25', fg.i25), L))}
            ${line(cell('26', 'Tax Still Due / (Over-remittance)', amt('i26', fg.i26), L))}
            ${line(cell('27', 'Surcharge', money('i27')), cell('28', 'Interest', money('i28')), cell('29', 'Compromise', money('i29')), cell('30', 'Total Penalties', amt('i30', fg.i30), L))}
            ${line(cell('31', 'TOTAL AMOUNT STILL DUE / (Over-remittance)', amt('i31', fg.i31), L),
                   cell('', 'If over-remittance, mark one', `<select data-key="over_option">${opts(over, ed.over_option)}</select>`))}
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }), cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', 'Tax Agent Accreditation No. / Attorney\'s Roll No.', inp('tax_agent_no')), cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`), cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
            <div class="prp-ff-part">Part III - Details of Payment</div>
            ${line(cell('', 'Paid by', `<select data-key="payment_row">${opts(rows, ed.payment_row)}</select>`),
                   cell('', 'Drawee Bank / Agency', inp('pay_bank')), cell('', 'Number (last 6 characters print)', inp('pay_no')))}
            ${line(cell('', 'Date', `<input type="date" data-key="pay_date" value="${esc(ed.pay_date)}">`), cell('', 'Amount', money('pay_amt')), cell('', '35 Others — specify (7 characters)', inp('pay_specify', 'maxlength="7"')))}
        </div>`;

    // the totals follow the typed items (the server computes them the same way): 25 = 20 + … + 24, 26 = 19 − 25, 30 = 27 + 28 + 29, 31 = 26 + 30
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const r2 = x => Math.round(x * 100) / 100;
    const recalc = () => {
        const g = k => num(prp_payload[k]);
        const i25 = r2(g('i20') + g('i21') + g('i22') + g('i23') + g('i24')), i26 = r2(Number(fg.i19) - i25), i30 = r2(g('i27') + g('i28') + g('i29'));
        Object.entries({ i25, i26, i30, i31: r2(i26 + i30) }).forEach(([k, v]) => { $prp('prp-ff-' + k).value = peso(v); });
    };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => {
        prp_payload[el.dataset.key] = el.value;
        el.classList.toggle('edited', el.value !== String(ed[el.dataset.key] ?? ''));
        prp_ffDirty = true;
        if (/^i\d+$/.test(el.dataset.key)) recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/**
 * The BIR 1600-PT / 1600-VT Edit Form (Bir1600PrintService::prefill()): Part II's rows 13–17 (per ATC) and 18, and page 2's
 * Schedule 1 (per payee) are locked to the month's lines on the Remittance List; 19, 20, 23–25, NHA's RDO / contact / email, tax
 * relief, the signatory and Part III's payment are editable. 21, 22, 26 and 27 follow as they're typed — the server computes them
 * the same way when printing.
 */
function prp_ffForm1600(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, fg = lk.figures || {};
    const vt = lk.type === 'VT';
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr, month: prp_payload.month }, ed);

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const money = k => inp(k, 'inputmode="decimal" style="text-align:right;font-family:\'IBM Plex Mono\',monospace;"');
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const amt  = (id, v) => `<input type="text" class="lock" id="prp-ff-${id}" value="${peso(v)}" readonly tabindex="-1" style="text-align:right;font-family:'IBM Plex Mono',monospace;">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const chk = (k, label) => `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="${k}" style="width:auto;"${ed[k] ? ' checked' : ''}> ${label}</label>`;
    const rows = [['', '— none —'], ['28', '28 Cash / Bank Debit Memo'], ['29', '29 Check'], ['30', '30 Tax Debit Memo'], ['31', '31 Others (specify)']];
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:left;background:var(--afims-surface-subtle,#F4F7FA);';
    const td = 'padding:5px 8px;border-top:1px solid var(--afims-border,#E4ECF2);font-size:var(--fs-sm);';
    const r = 'text-align:right;';
    const pct = x => x !== null && x !== undefined ? esc(Number(x)) + '%' : '—';
    const atc = lk.atc || [], payees = lk.payees || [], dvs = lk.remit_dvs || [];
    const atcRows = atc.map((a, i) => `<tr><td style="${td}">${i < 5 ? 13 + i : '<i>attach</i>'}</td><td style="${td}font-weight:600;">${esc(a.atc_code)}</td>
        <td style="${td}">${esc(a.nature)}</td><td style="${td}${r}">${peso(a.base)}</td><td style="${td}${r}">${pct(a.rate)}</td>
        <td style="${td}${r}font-weight:600;">${peso(a.amount)}</td></tr>`).join('');
    const payeeRows = payees.map((p, i) => `<tr><td style="${td}">${i + 1}${i >= 5 ? ' <i>(attach)</i>' : ''}</td><td style="${td}">${esc(p.tin) || '<span style="color:var(--afims-danger,#DC3545);">no TIN</span>'}</td>
        <td style="${td}">${esc(p.name)}</td><td style="${td}">${esc(p.atc_code)}</td><td style="${td}${r}">${peso(p.base)}</td><td style="${td}${r}">${pct(p.rate)}</td>
        <td style="${td}${r}">${peso(p.amount)}</td></tr>`).join('');
    const more = atc.length > 5 || payees.length > 5 ? ' More than 5 ATC codes or payees: the rest go on an attached sheet (item 4).' : '';

    box.innerHTML = `
        <div class="prp-ff-note">${esc(lk.month_name)} ${esc(lk.year)} — the ${vt ? 'withholding VAT' : 'percentage tax'} withheld on ${esc(lk.vouchers)} released voucher(s) on the
            Remittance List. Parts II and the payees (Schedule 1) are locked to those lines; NHA's details are fixed.${more}
            ${dvs.length && !Number(lk.not_remitted) ? `Part III is prefilled from the month's BIR Remittance DV ${esc(dvs.map(v => v.dv_no).join(', '))} — type the BIR receipt / eROR no.`
              : `₱${peso(lk.not_remitted)} of it is not in a released BIR Remittance DV yet — fill in Part III when it is paid.`} Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the Remittance List / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>1600-${vt ? 'VT' : 'PT'}</b>January 2018 (ENCS)</div>
                <div class="prp-ff-title">Monthly Remittance Return of ${vt ? 'Value-Added Tax' : 'Other Percentage Taxes'} Withheld</div></div>
            ${line(cell('1', 'For the Month (MM/YYYY)', lock(`${String(lk.month).padStart(2, '0')}/${lk.year}`), L), cell('2', 'Amended Return?', chk('amended', 'Yes')),
                   cell('3', 'Any Taxes Withheld?', lock(Number(fg.i18) > 0 ? 'Yes' : 'No'), L), cell('4', 'Number of Sheet/s Attached', inp('sheets_attached', 'maxlength="2"')))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('5', 'TIN', lock(lk.agent_tin), L), cell('6', 'RDO Code', inp('rdo_code', 'maxlength="3"')))}
            ${line(cell('7', "Withholding Agent's Name", lock(lk.agent_name), L))}
            ${line(cell('8', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('8A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('9', 'Contact Number', inp('contact_number')), cell('10', 'Category', lock('Government'), L), cell('11', 'Email Address', inp('email')))}
            ${line(cell('12', 'Payees availing of tax relief (Special Law / Tax Treaty)?', chk('relief', 'Yes')), cell('12A', 'If yes, specify', inp('relief_specify', 'maxlength="16"'), { style: 'flex:2 1 260px;' }))}
            <div class="prp-ff-part">Part II - Computation of Tax</div>
            <div style="overflow-x:auto;margin-bottom:8px;"><table style="width:100%;border-collapse:collapse;">
                <thead><tr><th style="${th}">Item</th><th style="${th}">ATC</th><th style="${th}">Nature of Income Payment</th><th style="${th}${r}">Tax Base</th>
                    <th style="${th}${r}">Rate</th><th style="${th}${r}">Tax Required to be Withheld</th></tr></thead>
                <tbody>${atcRows}</tbody></table></div>
            ${line(cell('18', 'Total Tax Required to be Withheld and Remitted', amt('i18', fg.i18), L))}
            ${line(cell('19', 'Less: Tax Remitted in Return Previously Filed (amended)', money('i19')), cell('20', 'Other Remittances Made', money('i20')), cell('21', 'Total Tax Remittances Made', amt('i21', fg.i21), L))}
            ${line(cell('22', 'Tax Still Due / (Over-remittance)', amt('i22', fg.i22), L))}
            ${line(cell('23', 'Surcharge', money('i23')), cell('24', 'Interest', money('i24')), cell('25', 'Compromise', money('i25')), cell('26', 'Total Penalties', amt('i26', fg.i26), L))}
            ${line(cell('27', 'TOTAL AMOUNT STILL DUE / (Over-remittance)', amt('i27', fg.i27), L))}
            <div class="prp-ff-part">Schedule 1 - Alphalist of Payees (page 2)</div>
            <div style="overflow-x:auto;margin-bottom:8px;"><table style="width:100%;border-collapse:collapse;">
                <thead><tr><th style="${th}">Seq</th><th style="${th}">TIN</th><th style="${th}">Payee</th><th style="${th}">ATC</th><th style="${th}${r}">Income Payment</th>
                    <th style="${th}${r}">Rate</th><th style="${th}${r}">Tax Withheld</th></tr></thead>
                <tbody>${payeeRows}</tbody></table></div>
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }), cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', 'Tax Agent Accreditation No. / Attorney\'s Roll No.', inp('tax_agent_no')), cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`), cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
            <div class="prp-ff-part">Part III - Details of Payment</div>
            ${line(cell('', 'Paid by', `<select data-key="payment_row">${rows.map(([v, t]) => `<option value="${v}"${String(ed.payment_row) === v ? ' selected' : ''}>${t}</option>`).join('')}</select>`),
                   cell('', 'Drawee Bank / Agency (5 characters)', inp('pay_bank', 'maxlength="5"')), cell('', 'Number (last 8 characters print)', inp('pay_no')))}
            ${line(cell('', 'Date', `<input type="date" data-key="pay_date" value="${esc(ed.pay_date)}">`), cell('', 'Amount', money('pay_amt')), cell('', '31 Others — specify (7 characters)', inp('pay_specify', 'maxlength="7"')))}
        </div>`;

    // the totals follow the typed items (the server computes them the same way): 21 = 19 + 20, 22 = 18 − 21, 26 = 23 + 24 + 25, 27 = 22 + 26
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const r2 = x => Math.round(x * 100) / 100;
    const recalc = () => {
        const g = k => num(prp_payload[k]);
        const i21 = r2(g('i19') + g('i20')), i22 = r2(Number(fg.i18) - i21), i26 = r2(g('i23') + g('i24') + g('i25'));
        Object.entries({ i21, i22, i26, i27: r2(i22 + i26) }).forEach(([k, v]) => { $prp('prp-ff-' + k).value = peso(v); });
    };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => {
        prp_payload[el.dataset.key] = el.value;
        el.classList.toggle('edited', el.value !== String(ed[el.dataset.key] ?? ''));
        prp_ffDirty = true;
        if (/^i\d+$/.test(el.dataset.key)) recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/**
 * The BIR 1604-C's Edit Form (Bir1604cPrintService::prefill()): Part II's Taxes Withheld per month are locked to each month's 1601-C
 * (item 25 — the employee payroll); the remittance date / bank / TRA (prefilled from the month's BIR payroll remittance), the
 * adjustment and penalties, Part I's RDO / contact / email, items 11–13 and the signatory are editable. Each month's Total Amount
 * Remitted and the TOTAL row follow as they're typed. "Alphalist (Excel)" downloads Schedule 1 from the year's annualization.
 */
function prp_ffForm1604c(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, taxes = lk.taxes || [];
    const M = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr }, ed, { months: (ed.months || []).map(m => Object.assign({}, m)) });

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const mono = "text-align:right;font-family:'IBM Plex Mono',monospace;";
    const mVal = (i, k) => esc(((ed.months || [])[i] || {})[k] ?? '');
    const mIn = (i, k, attrs = '') => `<input type="text" data-month="${i}" data-mkey="${k}" value="${mVal(i, k)}" autocomplete="off" ${attrs}>`;
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:left;background:var(--afims-surface-subtle,#F4F7FA);';
    const rowsHtml = M.map((name, i) => `<tr>
            <td style="padding:4px 8px;font-weight:600;">${name}</td>
            <td style="padding:2px 4px;"><input type="date" data-month="${i}" data-mkey="date" value="${mVal(i, 'date')}"></td>
            <td style="padding:2px 4px;">${mIn(i, 'bank')}</td>
            <td style="padding:2px 4px;">${mIn(i, 'tra')}</td>
            <td style="padding:2px 4px;"><input type="text" class="lock" value="${peso(taxes[i])}" readonly tabindex="-1" style="${mono}"></td>
            <td style="padding:2px 4px;">${mIn(i, 'adjustment', `inputmode="decimal" style="${mono}"`)}</td>
            <td style="padding:2px 4px;">${mIn(i, 'penalties', `inputmode="decimal" style="${mono}"`)}</td>
            <td style="padding:2px 4px;"><input type="text" class="lock" id="prp-ff-rem-${i}" readonly tabindex="-1" style="${mono}"></td>
        </tr>`).join('');
    const yesNo = [['', '—'], ['yes', 'Yes'], ['no', 'No']].map(([v, l]) => `<option value="${v}"${ed.refund_released === v ? ' selected' : ''}>${l}</option>`).join('');

    box.innerHTML = `
        <div class="prp-ff-note">For the year ${esc(lk.year)}. Each month's Taxes Withheld is locked to that month's BIR 1601-C (item 25 — the employee payroll;
            CoSW is not compensation) — correct the payroll to change it. The remittance date and TRA are prefilled from the month's BIR payroll remittance
            (Payroll → Remittance). <b>Alphalist (Excel)</b> downloads Schedule 1 from the ${esc(lk.year)} annualization${Number(lk.employees) ? ` (${esc(lk.employees)} employees)` : ' — Annualize the year first'}.
            Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the payroll / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>1604-C</b>January 2018</div>
                <div class="prp-ff-title">Annual Information Return of Income Taxes Withheld on Compensation</div></div>
            ${line(cell('1', 'For the Year', lock(lk.year), L),
                   cell('2', 'Amended Return?', `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="amended" style="width:auto;"${ed.amended ? ' checked' : ''}> Yes</label>`),
                   cell('3', 'Number of Sheet/s Attached', inp('sheets_attached', 'maxlength="2"')))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('4', 'TIN', lock(lk.agent_tin), L), cell('5', 'RDO Code', inp('rdo_code', 'maxlength="5"')))}
            ${line(cell('6', "Withholding Agent's Name", lock(lk.agent_name), L))}
            ${line(cell('7', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('7A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('8', 'Category', lock('Government'), L), cell('9', 'Contact Number', inp('contact_number')), cell('10', 'Email Address', inp('email')))}
            ${line(cell('11', 'Over-withholding refunds released to employees after the year-end adjustment?', `<select data-key="refund_released">${yesNo}</select>`),
                   cell('11A', 'Date of refund', `<input type="date" data-key="refund_date" value="${esc(ed.refund_date)}">`))}
            ${line(cell('12', 'Total amount of over-remittance on tax withheld under compensation', inp('overremittance', `inputmode="decimal" style="${mono}"`)),
                   cell('13', 'Month of First Crediting of Over-remittance (MM)', inp('first_credit_month', 'maxlength="2" inputmode="numeric"')))}
            <div class="prp-ff-part">Part II - Summary of Remittances per BIR Form No. 1601-C</div>
            <div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;min-width:900px;">
                <thead><tr><th style="${th}">Month</th><th style="${th}">Date of Remittance</th><th style="${th}">Drawee Bank / Agency</th><th style="${th}">TRA / eROR / eAR No.</th>
                    <th style="${th}text-align:right;">Taxes Withheld</th><th style="${th}text-align:right;">Adjustment</th><th style="${th}text-align:right;">Penalties</th><th style="${th}text-align:right;">Total Amount Remitted</th></tr></thead>
                <tbody>${rowsHtml}</tbody>
                <tfoot><tr><td style="padding:6px 8px;font-weight:700;">TOTAL</td><td colspan="3"></td>
                    <td style="padding:6px 8px;${mono}font-weight:700;">${peso(taxes.reduce((s, x) => s + Number(x || 0), 0))}</td>
                    <td style="padding:6px 8px;${mono}font-weight:700;" id="prp-ff-tadj"></td><td style="padding:6px 8px;${mono}font-weight:700;" id="prp-ff-tpen"></td>
                    <td style="padding:6px 8px;${mono}font-weight:700;" id="prp-ff-trem"></td></tr></tfoot>
            </table></div>
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }),
                   cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', "Tax Agent Accreditation No. / Attorney's Roll No.", inp('tax_agent_no')),
                   cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`),
                   cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
        </div>`;

    // each month's Total Amount Remitted = taxes withheld + adjustment + penalties, and the TOTAL row (the server computes them the same way)
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const recalc = () => {
        let ta = 0, tp = 0, tr = 0;
        prp_payload.months.forEach((m, i) => {
            const a = num(m.adjustment), p = num(m.penalties), r = Math.round((Number(taxes[i] || 0) + a + p) * 100) / 100;
            ta += a; tp += p; tr += r;
            $prp('prp-ff-rem-' + i).value = peso(r);
        });
        $prp('prp-ff-tadj').textContent = peso(ta);
        $prp('prp-ff-tpen').textContent = peso(tp);
        $prp('prp-ff-trem').textContent = peso(tr);
    };
    recalc();
    const changed = (el, original) => { el.classList.toggle('edited', el.value !== String(original ?? '')); prp_ffDirty = true; };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', () => {
        prp_payload[el.dataset.key] = el.value;
        changed(el, ed[el.dataset.key]);
    }));
    box.querySelectorAll('[data-month]').forEach(el => el.addEventListener('input', () => {
        const i = Number(el.dataset.month);
        prp_payload.months[i][el.dataset.mkey] = el.value;
        changed(el, ((ed.months || [])[i] || {})[el.dataset.mkey]);
        recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/**
 * The BIR 1604-E's Edit Form (Bir1604ePrintService::prefill()): Schedule 1's Taxes Withheld per quarter is locked to that quarter's EWT on the
 * Remittance List (its 1601-EQ item 19); the date of remittance (prefilled from the quarter's 3rd-month BIR Remittance DV), drawee bank,
 * TRA / eROR / eAR no. and penalties are typed, with NHA's RDO / contact / email and the signatory. Schedule 3 (the payees) is shown locked;
 * "Alphalist (Excel)" downloads it. Each quarter's Total Amount Remitted follows as it's typed — the server computes it the same way.
 */
function prp_ffForm1604e(box, data) {
    const esc  = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const peso = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ed = data.editable || {}, lk = data.locked || {}, qs = lk.quarters || [], payees = lk.payees || [];
    prp_payload = Object.assign({ fiscal_yr: prp_payload.fiscal_yr }, ed, { quarters: (ed.quarters || []).map(q => Object.assign({}, q)) });

    const cell = (no, label, inner, opts = {}) => `<div class="prp-ff-cell ${opts.locked ? 'is-locked' : 'is-editable'}" style="${opts.style || ''}">
        <div class="prp-ff-lbl">${no ? `<span class="prp-ff-no">${no}</span>` : ''}${label}</div>${inner}</div>`;
    const inp  = (k, attrs = '') => `<input type="text" data-key="${k}" value="${esc(ed[k])}" autocomplete="off" ${attrs}>`;
    const lock = v => `<input type="text" value="${esc(v)}" readonly tabindex="-1">`;
    const line = (...cells) => `<div class="prp-ff-line">${cells.join('')}</div>`;
    const L = { locked: true };
    const mono = "text-align:right;font-family:'IBM Plex Mono',monospace;";
    const th = 'padding:6px 8px;font-size:var(--fs-xs);font-weight:700;text-transform:uppercase;text-align:left;background:var(--afims-surface-subtle,#F4F7FA);';
    const td = 'padding:5px 8px;border-top:1px solid var(--afims-border,#E4ECF2);font-size:var(--fs-sm);';
    const qVal = (i, k) => esc(((ed.quarters || [])[i] || {})[k] ?? '');
    const qIn = (i, k, attrs = '') => `<input type="text" data-q="${i}" data-qkey="${k}" value="${qVal(i, k)}" autocomplete="off" ${attrs}>`;
    const Q = ['1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter'];
    const qRows = Q.map((name, i) => `<tr>
            <td style="padding:4px 8px;font-weight:600;">${name}</td>
            <td style="padding:2px 4px;"><input type="date" data-q="${i}" data-qkey="date" value="${qVal(i, 'date')}"></td>
            <td style="padding:2px 4px;">${qIn(i, 'bank')}</td>
            <td style="padding:2px 4px;">${qIn(i, 'tra')}</td>
            <td style="padding:2px 4px;"><input type="text" class="lock" value="${peso((qs[i] || {}).tax)}" readonly tabindex="-1" style="${mono}"></td>
            <td style="padding:2px 4px;">${qIn(i, 'penalties', `inputmode="decimal" style="${mono}"`)}</td>
            <td style="padding:2px 4px;"><input type="text" class="lock" id="prp-ff-qrem-${i}" readonly tabindex="-1" style="${mono}"></td>
        </tr>`).join('');
    const pending = qs.map((q, i) => Number(q.not_remitted) > 0 ? `${Q[i]} (₱${peso(q.not_remitted)})` : '').filter(Boolean);
    const fits = payees.length <= Number(lk.rows || 3);
    const pRows = payees.map((p, i) => `<tr><td style="${td}">${i + 1}</td><td style="${td}">${esc(p.tin) || '<i>no TIN</i>'}</td><td style="${td}">${esc(p.name)}</td>
        <td style="${td}font-weight:600;">${esc(p.atc_code) || '—'}</td><td style="${td}text-align:right;">${peso(p.income)}</td>
        <td style="${td}text-align:right;">${p.rate !== null ? esc(Number(p.rate)) + '%' : '—'}</td><td style="${td}text-align:right;font-weight:600;">${peso(p.tax)}</td></tr>`).join('');
    const noTin = payees.filter(p => !String(p.tin || '').trim()).length;

    box.innerHTML = `
        <div class="prp-ff-note">For the year ${esc(lk.year)} — the EWT withheld on ${esc(lk.vouchers)} released voucher(s) on the Remittance List (a percentage tax is filed on 1600-PT,
            a withholding VAT on 1600-VT, and both are left out). Each quarter's Taxes Withheld is locked to its BIR 1601-EQ item 19. The date of remittance is prefilled from the
            quarter's 3rd-month BIR Remittance DV — type the drawee bank and TRA / eROR no.${pending.length ? ` Not remitted yet: ${pending.join(', ')}.` : ''}
            Schedule 2 (BIR 1606) and Schedule 4 (exempt payees) are not used and print blank.
            ${fits ? 'Schedule 3 lists every payee on the form.' : `Schedule 3 has ${payees.length} payees — more than the form's ${esc(lk.rows || 3)} rows, so the form prints only its TOTAL; <b>Alphalist (Excel)</b> downloads the full list.`}
            ${noTin ? ` <b>${noTin} payee(s) have no TIN</b> — add it on the vendor / DV before filing.` : ''} Changes here apply to this printout only.</div>
        <div class="prp-ff-legend"><span><i class="lg-edit"></i>You can fill in or change</span><span><i class="lg-lock"></i>Locked — from the Remittance List / NHA</span>
            <span><i class="lg-chg"></i>Changed from the prefilled value</span></div>
        <div class="prp-ff-form">
            <div class="prp-ff-head"><div class="prp-ff-formno">BIR Form No.<b>1604-E</b>January 2018 (ENCS)</div>
                <div class="prp-ff-title">Annual Information Return of Creditable Income Taxes Withheld (Expanded) / Income Payments Exempt from Withholding Tax</div></div>
            ${line(cell('1', 'For the Year', lock(lk.year), L),
                   cell('2', 'Amended Return?', `<label style="display:flex;gap:6px;align-items:center;font-weight:400;"><input type="checkbox" data-check="amended" style="width:auto;"${ed.amended ? ' checked' : ''}> Yes</label>`),
                   cell('3', 'Number of Sheet/s Attached', inp('sheets_attached', 'maxlength="2"')))}
            <div class="prp-ff-part">Part I - Background Information</div>
            ${line(cell('4', 'TIN', lock(lk.agent_tin), L), cell('5', 'RDO Code', inp('rdo_code', 'maxlength="3"')))}
            ${line(cell('6', "Withholding Agent's Name", lock(lk.agent_name), L))}
            ${line(cell('7', 'Registered Address', lock(lk.agent_address), { locked: true, style: 'flex:4 1 300px;' }), cell('7A', 'ZIP Code', lock(lk.agent_zip), L))}
            ${line(cell('8', 'Category', lock('Government'), L), cell('9', 'Contact Number', inp('contact_number', 'maxlength="11"')), cell('10', 'Email Address', inp('email', 'maxlength="29"')))}
            <div class="prp-ff-part">Schedule 1 - Remittance per BIR Form No. 1601-EQ</div>
            <div style="overflow-x:auto;"><table style="width:100%;border-collapse:collapse;min-width:820px;">
                <thead><tr><th style="${th}">Quarter</th><th style="${th}">Date of Remittance</th><th style="${th}">Drawee Bank / Agency</th><th style="${th}">TRA / eROR / eAR No.</th>
                    <th style="${th}text-align:right;">Taxes Withheld</th><th style="${th}text-align:right;">Penalties</th><th style="${th}text-align:right;">Total Amount Remitted</th></tr></thead>
                <tbody>${qRows}</tbody>
                <tfoot><tr><td style="padding:6px 8px;font-weight:700;">TOTAL</td><td colspan="3"></td>
                    <td style="padding:6px 8px;${mono}font-weight:700;">${peso(qs.reduce((s, q) => s + Number(q.tax || 0), 0))}</td>
                    <td style="padding:6px 8px;${mono}font-weight:700;" id="prp-ff-qpen"></td><td style="padding:6px 8px;${mono}font-weight:700;" id="prp-ff-qtot"></td></tr></tfoot>
            </table></div>
            <div class="prp-ff-part">Schedule 3 - Alphalist of Payees Subject to Expanded Withholding Tax</div>
            <div style="overflow-x:auto;max-height:260px;"><table style="width:100%;border-collapse:collapse;">
                <thead><tr><th style="${th}">Seq</th><th style="${th}">TIN</th><th style="${th}">Name of Payee</th><th style="${th}">ATC</th>
                    <th style="${th}text-align:right;">Income Payment</th><th style="${th}text-align:right;">Rate</th><th style="${th}text-align:right;">Tax Withheld</th></tr></thead>
                <tbody>${pRows}</tbody>
                <tfoot><tr><td colspan="4" style="padding:6px 8px;font-weight:700;">TOTAL</td><td style="padding:6px 8px;${mono}font-weight:700;">${peso(lk.income)}</td><td></td>
                    <td style="padding:6px 8px;${mono}font-weight:700;">${peso(lk.tax)}</td></tr></tfoot>
            </table></div>
            <div class="prp-ff-part">Signature (Non-Individual)</div>
            ${line(cell('', 'Printed Name <span style="font-weight:400;">(pre-filled — editable)</span>', inp('signatory_name'), { style: 'flex:2 1 260px;' }),
                   cell('', 'Title / Designation', inp('signatory_title'), { style: 'flex:2 1 260px;' }))}
            ${line(cell('', "Tax Agent Accreditation No. / Attorney's Roll No.", inp('tax_agent_no')),
                   cell('', 'Date of Issue', `<input type="date" data-key="tax_agent_issue" value="${esc(ed.tax_agent_issue)}">`),
                   cell('', 'Date of Expiry', `<input type="date" data-key="tax_agent_expiry" value="${esc(ed.tax_agent_expiry)}">`))}
        </div>`;

    // each quarter's Total Amount Remitted = taxes withheld + penalties, and the TOTAL row (the server computes them the same way)
    const num = v => Number(String(v ?? '').replace(/,/g, '')) || 0;
    const recalc = () => {
        let tp = 0, tt = 0;
        prp_payload.quarters.forEach((q, i) => {
            const p = num(q.penalties), t = Math.round((Number((qs[i] || {}).tax || 0) + p) * 100) / 100;
            tp += p; tt += t;
            $prp('prp-ff-qrem-' + i).value = peso(t);
        });
        $prp('prp-ff-qpen').textContent = peso(tp);
        $prp('prp-ff-qtot').textContent = peso(tt);
    };
    recalc();
    const changed = (el, original) => { el.classList.toggle('edited', el.value !== String(original ?? '')); prp_ffDirty = true; };
    box.querySelectorAll('[data-key]').forEach(el => el.addEventListener('input', () => {
        prp_payload[el.dataset.key] = el.value;
        changed(el, ed[el.dataset.key]);
    }));
    box.querySelectorAll('[data-q]').forEach(el => el.addEventListener('input', () => {
        const i = Number(el.dataset.q);
        prp_payload.quarters[i][el.dataset.qkey] = el.value;
        changed(el, ((ed.quarters || [])[i] || {})[el.dataset.qkey]);
        recalc();
    }));
    box.querySelectorAll('[data-check]').forEach(el => el.addEventListener('change', () => {
        prp_payload[el.dataset.check] = el.checked;
        el.closest('label').classList.toggle('edited', el.checked !== !!ed[el.dataset.check]);
        prp_ffDirty = true;
    }));
}

/* ── Module record → print payload ─────────────────────────────────────────────
 * One mapping per record type, shared by every page that prints it
 * (field names: system_docs/modules/PRINT-FORMS.md). */

/** A DV (GET /voucher/read/{id} — DisbursementVoucherService) → the DV form. */
function prp_dvPayload(dv) {
    const gross  = Number(dv.gross_amount) || 0;
    const peso   = n => '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const hasRate = r => r != null && r !== '';
    // what a rate was applied to, as the Computation on the printed DV words it: "of gross" when it is the DV's gross, else "of tax base ₱…"
    const basis  = base => (base == null || base === '' || Math.abs(Number(base) - gross) < 0.005) ? 'of gross' : 'of tax base ' + peso(base);
    // a VAT line whose base is the whole gross is VAT added on top of it (Exclusive), not withheld from it — same rule as
    // DisbursementVoucherService::netAmountDeductions()
    const isAdded = d => d.code === 'VAT' && Number(d.gross_amount) >= gross - 0.005;
    const dedLabel = d => {
        const name = d.code === 'VAT' ? (isAdded(d) ? 'VAT' : 'Withholding VAT') : (d.name || 'Deduction');
        return hasRate(d.rate) ? `${name} (${Number(d.rate)}% ${basis(d.gross_amount)})` : name;
    };
    return {
        voucher_number: dv.dv_no || '',
        payee_name: dv.claimant_name || '',
        payee_address: dv.claimant_address || '',
        payee_tin: dv.employee_no_tin || '',
        particulars: dv.particulars || '',
        // Box B's budget block (OBLIGATION / OBJECT CODE columns) is worked out server-side from the DV's RFAs; box_b carries what FMD typed over
        rfa_ids: dv.rfa_ids || (dv.rfas || []).map(r => r.allocation_id).filter(Boolean),
        dv_id: dv.dv_id || 0,
        box_b: dv.box_b || null,
        cert_officer1_name: dv.cert_officer_name || '',     // Box A — the Originating office's certifying officer (typed in the DV form)
        cert_officer1_title: dv.cert_officer_title || '',
        fmd_officer_name: dv.fmd_officer_name || '',     // Box B — FMD's certifying officer, when typed in the DV form (blank: the current FMD Department Manager)
        hide_fmd: !!dv.hide_fmd,     // the viewer's role has no FMD / Accounting card → the print leaves that unit's boxes out (DvPrintService)
        hide_acct: !!dv.hide_acct,
        typed_signers: !!dv.typed_signers,   // the DV form's preview: only the names typed in its certification cards (no default managers)
        accountant_name: dv.accountant_name || '',     // Box B — Accounting's certifying officer, when typed in the DV form (blank: the current Accounting Department Manager)
        gross_amount: dv.gross_amount,
        // The DV's amount (AMOUNT column, Box B, Box C + words): what THIS DV charges to its RFA — a payroll DV uses up gross + the
        // government share its JEV books (PayrollManagementService::forDv() total_payroll); any other DV its gross.
        // Not dv.obligation_amount: that is the RFA's whole budget.
        obligation_amount: dv.payroll?.total_payroll ?? dv.gross_amount,
        // the Computation under the particulars: the deductions, then the withholding taxes (ATC lines), each with what its rate applied to
        deductions: [
            ...(dv.deductions || []).map(d => ({ description: dedLabel(d), amount: d.deduction_amount, add: isAdded(d) })),
            ...(dv.atc_lines || []).map(a => ({
                description: ((a.atc_code || 'Withholding tax') + (hasRate(a.rate) ? ` – ${Number(a.rate).toFixed(2)}% ${basis(a.tax_base)}` : '')).trim(),
                amount: a.withholding_tax,
            })),
        ],
        net_amount: dv.net_amount,   // the Computation's Net Amount, as saved
        accounting_entries: prp_dvEntriesWithObligation(dv),
    };
}

/**
 * The DV's accounting entries (its SETUP JEV lines) with Section B's OBLIGATION column filled: the obligating document is
 * the DV's linked RFA, so every DEBIT line (what the DV charges) carries an RFA number (allocation_number; its reference
 * no. while it has none) — the RFA whose lines have that account (the same code, or an SL under it), or, when none does
 * (e.g. PERA on a payroll DV whose RFA lists only Salaries — the DV is still funded by it), all of the DV's RFAs.
 * Credit lines — the payables and cash — stay blank, as on a hand-filled DV. With no debit lines yet (the entry isn't
 * made), the RFA number prints on a row of its own.
 */
function prp_dvEntriesWithObligation(dv) {
    const rfas = (dv.rfas || []).map(r => {
        let lines = r.line_transaction;
        if (typeof lines === 'string') { try { lines = JSON.parse(lines); } catch (e) { lines = []; } }
        const codes = (Array.isArray(lines) ? lines : []).map(l => String(l?.account_code || '').trim()).filter(Boolean);
        return { no: String(r.allocation_number || r.request_referrence_no || '').trim(), codes };
    }).filter(r => r.no);
    const entries = (dv.jev_live || dv.jev?.lines || []).map(l => ({ obligation: '', account_code: l.account_code, debit: l.debit, credit: l.credit }));
    if (!rfas.length) return entries;

    const isDebit = e => Number(e.debit) > 0;
    const covers  = (code, acct) => acct !== '' && (acct === code || acct.startsWith(code + '-'));
    const all     = [...new Set(rfas.map(r => r.no))].join(', ');
    entries.forEach(e => {
        if (!isDebit(e)) return;
        const acct = String(e.account_code || '').trim();
        const nos  = rfas.filter(r => r.codes.some(c => covers(c, acct))).map(r => r.no);
        e.obligation = nos.length ? [...new Set(nos)].join(', ') : all;
    });
    if (!entries.some(isDebit)) entries.unshift({ obligation: all, account_code: '', debit: 0, credit: 0 });
    return entries;
}

/**
 * The journal printed on the 2nd line of the JEV's top-right box (as on the official form). A PAYMENT JEV
 * (Treasury's Dr Accounts Payable / Cr Cash entry — GeneralLedgerService::createPaymentJev()) belongs to the
 * journal of its instrument, named in doc_ref_no: "CHECK NO. …" → CKDJ (Check Disbursements Journal),
 * "ADA …" or an FTLA number "FTLA-…" (FtlaService::submitPaymentJev() — Treasury's bank-transfer release, the
 * ADA side) → ADADJ (Advice to Debit Account Disbursement Journal). Any other JEV (a DV's SETUP entry, a
 * standalone one) belongs to the General Journal, which is NOT printed: GJ is only the category it is filed
 * under on the Journals page, so the box shows no journal line for it.
 */
function prp_jevJournal(j) {
    if (String(j.jev_type || '').toUpperCase() !== 'PAYMENT') return '';
    const ref = String(j.doc_ref_no || '').trim().toUpperCase();
    if (ref.startsWith('CHECK')) return 'CKDJ';
    if (ref.startsWith('ADA') || ref.startsWith('FTLA')) return 'ADADJ';
    return '';
}

/**
 * The JEV of a DV (dv.jev + its lines) → the JEV form. Account titles — and SL titles: a line carries only its
 * sl_code, an account in the Chart of Accounts — are filled in server-side. The office box is the JEV's book
 * (jev.book_name: Main Office, CISFA, …); RFA No. = the RFA(s) linked to the DV (dv.rfas — the DV's own
 * rfa_allocation_number column was dropped).
 */
function prp_jevFromDv(dv, jev) {
    // `jev` lets callers print a SPECIFIC JEV (e.g. a PAYMENT JEV from dv.payment_jevs); defaults to
    // the DV's SETUP JEV (dv.jev) when omitted, keeping existing callers unchanged.
    const j = jev || dv.jev || {};
    const rfas = (dv.rfas || []).map(r => r.allocation_number).filter(Boolean);
    return {
        office: j.book_name || '',
        journal: prp_jevJournal(j),
        jev_number: j.jev_no || '',
        jev_date: j.jev_date || '',
        lines: (j.lines || []).map(l => ({
            account_code: l.account_code, debit: l.debit, credit: l.credit, description: l.description || '',
            sl_code: l.sl_code || '', sl_path: [l.sl_name, l.sl_detail_name].filter(Boolean).join(' › '),
            responsibility_center: l.rc_id ? [l.rc_id, l.rc_name].filter(Boolean).join(' — ') : '',
        })),
        reference_no: dv.dv_no || '',
        payee_name: dv.claimant_name || '',
        particulars: j.particulars || dv.particulars || '',
        rfa_number: rfas.length ? rfas.join(', ') : (dv.rfa_allocation_number || ''),
    };
}

/**
 * One GL account's ledger for one fiscal year and one book (the General Ledger page's GET /general_ledger/ledger?account_code=
 * …&fiscal_yr=…&book_id=… response: { account { account_code, account_title }, debit_normal, data [{ posting_date, jev_no,
 * doc_ref_no, debit, credit }] } — the GL account with its SL accounts' postings rolled in) → the GENERAL LEDGER sheet,
 * NHA Form No. 11 (GeneralLedgerPrintService): the monthly summary per journal. The journal of each posting and the
 * Beginning Balance (the book's Opening Balance) are worked out server-side. `opts`: fiscal_year, book_id, fund (the
 * book's name), sheet_no (blank: filled in by hand).
 */
function prp_glPayload(resp, opts = {}) {
    const a = (resp && resp.account) || {};
    return {
        account_code: a.account_code || '',
        account_title: a.account_title || '',
        debit_normal: resp && resp.debit_normal !== false,
        fiscal_year: opts.fiscal_year || '',
        book_id: opts.book_id || '',
        fund: opts.fund || '',
        sheet_no: opts.sheet_no || '',
        lines: ((resp && resp.data) || []).map(l => ({
            posting_date: l.posting_date, jev_no: l.jev_no || '', doc_ref_no: l.doc_ref_no || '', debit: l.debit, credit: l.credit,
        })),
    };
}

/**
 * One GL account with the SL accounts under it (the General Ledger page's GET /general_ledger/ledger-sl?account_code=…
 * &fiscal_yr=…&book_id=… response: { account { account_code, account_title }, debit_normal, sub_ledgers [{ sl
 * { account_code, account_title }, data }] }; each data row { posting_date, jev_no, doc_ref_no, description, debit,
 * credit }) → the SUBSIDIARY LEDGER sheets (SubsidiaryLedgerPrintService, type SL), one per SL account. The server
 * leaves out SLs with nothing in the book and year, fills each posting's month, particulars and FOLIO from its JEV, the
 * beginning balance from the Opening Balances, and the bank / account no. for a bank account's SL. The GL account's own
 * postings (not through an SL) are not an SL — they are on the General Ledger sheet. `opts`: fund (the book's name),
 * book_id, fiscal_year.
 */
function prp_glSlPayload(resp, opts = {}) {
    const a = (resp && resp.account) || {};
    const lines = rows => (rows || []).map(l => ({
        posting_date: l.posting_date, jev_no: l.jev_no || '', doc_ref_no: l.doc_ref_no || '',
        particulars: l.description || '', debit: l.debit, credit: l.credit,
    }));
    return {
        gl_account_code: a.account_code || '',
        gl_account_title: a.account_title || '',
        fund: opts.fund || '',
        book_id: opts.book_id || '',
        fiscal_year: opts.fiscal_year || '',
        debit_normal: resp && resp.debit_normal !== false,
        ledgers: ((resp && resp.sub_ledgers) || []).map(s => ({ sl_code: s.sl?.account_code || '', sl_name: s.sl?.account_title || '', lines: lines(s.data) })),
    };
}

/**
 * One SL account's ledger card (the Subsidiary Ledger page's GET /general_ledger/subsidiary-ledger?sl_code=… response:
 * { master { account_code, account_title, account_type }, debit_normal, data [{ posting_date, jev_no, doc_ref_no,
 * description, debit, credit }] }) → one SUBSIDIARY LEDGER sheet (SubsidiaryLedgerPrintService). The GL account (the
 * SL's parent), the month / particulars / FOLIO of each posting and the beginning balance are filled server-side.
 * Still reads the older { sl_code, sl_name, account_code } master. `opts`: fund (the Book filter's name), book_id,
 * fiscal_year, opening_balance (overrides the lookup), gl_account_code / gl_account_title (skip the lookup).
 */
function prp_slPayload(resp, opts = {}) {
    const m = (resp && resp.master) || {};
    const data = (resp && resp.data) || [];
    const legacy = !!m.sl_code;   // the old SL-master shape: account_code was the control (GL) account
    const ctl = legacy ? (data.find(l => l.account_code && l.account_code === m.account_code) || {}) : {};
    return {
        sl_code: m.sl_code || m.account_code || '',
        sl_name: m.sl_name || m.account_title || '',
        gl_account_code: opts.gl_account_code || (legacy ? m.account_code || '' : ''),
        gl_account_title: opts.gl_account_title || ctl.account_title || '',
        fund: opts.fund || '',
        book_id: opts.book_id || '',
        fiscal_year: opts.fiscal_year || '',
        debit_normal: resp && resp.debit_normal !== false,
        opening_balance: opts.opening_balance ?? '',
        lines: data.map(l => ({
            posting_date: l.posting_date, jev_no: l.jev_no || '', doc_ref_no: l.doc_ref_no || '',
            particulars: l.description || '', debit: l.debit, credit: l.credit,
        })),
    };
}

/**
 * A PO's IAR (a row of GET /po-dr/list — PoDrService: po_number, iar_number, si_number / si_date,
 * receipts [{ dr_number, delivery_date, total_amount, entries [{ account_code, account_title, amount }],
 * items [{ description, serial_no, amount, property_no }] }], and the PO's vendor_name, po_date,
 * po_amount, dr_total) → the IAR form. Each item of a receipt is a line (property no. → stock no.,
 * amount → unit price, quantity 1); a receipt without items (they only apply from ₱50,000) prints as
 * one line — its account titles, its total. Date inspected = the latest delivery; partial delivery
 * while the delivered total is below the PO amount. `po` (optional) overrides the PO details.
 */
function prp_iarPayload(rec, po = {}) {
    const receipts = rec.receipts || [];
    const dates = receipts.map(d => d.delivery_date).filter(Boolean).sort();
    const delivered = Number(rec.dr_total) || receipts.reduce((s, d) => s + (Number(d.total_amount) || 0), 0);
    const poTotal = Number(po.total_amount ?? po.po_amount ?? rec.po_amount) || 0;
    const items = [];
    receipts.forEach(d => {
        const dr = d.dr_number ? `DR No. ${d.dr_number}` : '';
        if ((d.items || []).length) {
            d.items.forEach(it => items.push({
                stock_no: it.property_no || '',
                unit_cost: it.amount,
                quantity: 1,
                description: [it.description, it.serial_no ? `S/N ${it.serial_no}` : '', dr ? `(${dr})` : ''].filter(Boolean).join(' '),
            }));
        } else {
            const titles = (d.entries || []).map(e => e.account_title || e.account_code).filter(Boolean).join(', ');
            items.push({ stock_no: '', unit_cost: d.total_amount, quantity: 1,
                description: [titles, dr ? `(${dr})` : ''].filter(Boolean).join(' ') || dr });
        }
    });
    return {
        iar_number: rec.iar_number || '',
        po_number: rec.po_number || '',
        po_date: po.po_date || rec.po_date || '',
        supplier_name: po.vendor_name || rec.vendor_name || '',
        si_number: rec.si_number || '',
        si_date: rec.si_date || '',
        requesting_department: rec.requesting_office || '',
        items,
        date_inspected: dates.length ? dates[dates.length - 1] : '',
        delivery: poTotal > 0 && delivered + 0.005 < poTotal ? 'partial' : 'complete',
    };
}

/**
 * One delivery receipt of a PO's pro-forma JEV (GET /po-dr/proforma → data.receipts[i]) → the JEV form:
 * the rows as edited on screen (receipt.draft.rows — { code, title, debit, credit }, iar-module.php) when
 * there is a draft, else the stored rows ({ account_code, account_title, debit, credit }).
 */
function prp_jevFromProforma(poNumber, receipt) {
    const rows = receipt.draft
        ? receipt.draft.rows.map(r => ({ account_code: r.code, account_title: r.title, debit: r.debit, credit: r.credit }))
        : (receipt.rows || []);
    // once submitted, the printout carries the real JEV number and date (and the submitted particulars)
    const submitted = !!receipt.jev_no;
    return {
        rfa_number: receipt.rfa_number || '',                                  // printed as "RFA No." on the JEV form
        lines: rows.map(r => ({ account_title: r.account_title, account_code: r.account_code, debit: r.debit, credit: r.credit })),
        // what the user typed in the Particulars box (the draft's value, edited or pre-filled); the generic line only when there is none
        particulars: (receipt.draft?.particulars || '').trim() || receipt.print_particulars || `Pro-forma JEV — Delivery Receipt No. ${receipt.dr_number} of PO No. ${poNumber}`,
        ...(submitted ? { jev_number: receipt.jev_no, jev_date: receipt.jev_date || '' } : {}),
    };
}

let prp_pdfUrl = null;   // blob URL of the PDF shown for a pdfOnly form

/* ── Page-image previews ── a form that draws its preview as page images (the DV — DvPrintService::previewPages(), the
   response's `pages`, base64 PNGs) shows them like the RFA's HTML preview: no PDF viewer controls, only a zoom (prp_zoomBar()).
   Zoom 100 % = the page fits the frame's width. Also used by the DV view's own preview pane (voucher/readone.php). */
const PRP_ZOOM_STEPS = [50, 67, 75, 90, 100, 110, 125, 150, 175, 200, 250, 300];

function prp_pagesHtml(pages, zoom) {
    return '<!doctype html><html style="--z:' + zoom + '"><head><meta charset="utf-8"><style>'
        + 'html,body{margin:0;background:#eceff1;}body{padding:14px 0 2px;}'
        + '.pg{display:block;margin:0 auto 14px;width:calc((100vw - 32px) * var(--z) / 100);height:auto;background:#fff;'
        + 'box-shadow:0 1px 4px rgba(0,0,0,.22);}'
        + '</style></head><body>'
        + pages.map((p, i) => '<img class="pg" alt="Page ' + (i + 1) + '" src="data:image/png;base64,' + p + '">').join('')
        + '</body></html>';
}

/** Show page images in `frame` (replaced by a fresh copy — see prp_render()); returns the new frame. */
function prp_showPages(frame, pages, zoom = 100) {
    const fresh = frame.cloneNode(false);
    fresh.removeAttribute('src');
    fresh.setAttribute('sandbox', 'allow-same-origin');   // images only: nothing runs inside; the zoom sets --z from outside
    fresh.hidden = false;
    fresh.srcdoc = prp_pagesHtml(pages, zoom);
    frame.replaceWith(fresh);
    return fresh;
}

/**
 * The zoom control (− 100 % +, click the value for 100 %) for page images: created once in `host`, it zooms whatever
 * getFrame() returns at the time. Returns { el, zoom() }; el.hidden while the preview isn't page images.
 */
function prp_zoomBar(host, getFrame) {
    let el = host.querySelector(':scope > .prp-zoom');
    if (!el) {
        el = document.createElement('div');
        el.className = 'prp-zoom';
        el.setAttribute('role', 'group');
        el.setAttribute('aria-label', 'Zoom');
        el.innerHTML = '<button type="button" data-z="-1" title="Zoom out" aria-label="Zoom out">&minus;</button>'
            + '<button type="button" class="prp-zoom-val" data-z="0" title="Fit width">100%</button>'
            + '<button type="button" data-z="1" title="Zoom in" aria-label="Zoom in">+</button>';
        el.dataset.zoom = '100';
        el.hidden = true;
        el.addEventListener('click', e => {
            const b = e.target.closest('button[data-z]');
            if (!b) return;
            const cur = Number(el.dataset.zoom) || 100;
            const d = Number(b.dataset.z);
            const next = d === 0 ? 100
                : d > 0 ? (PRP_ZOOM_STEPS.find(z => z > cur) ?? cur)
                : ([...PRP_ZOOM_STEPS].reverse().find(z => z < cur) ?? cur);
            el.dataset.zoom = String(next);
            el.querySelector('.prp-zoom-val').textContent = next + '%';
            getFrame()?.contentDocument?.documentElement?.style.setProperty('--z', String(next));
        });
        host.appendChild(el);
    }
    return { el, zoom: () => Number(el.dataset.zoom) || 100 };
}

/** pdfOnly forms (the DV): fetch the PDF and show it in the frame (the browser's PDF viewer) — or its page images, when the form draws them. */
async function prp_renderPdf() {
    const seq = ++prp_renderSeq;
    const current = $prp('prp-frame');
    prp_showError('');
    prp_setReady(false);
    current.hidden = true;
    $prp('prp-frame-wrap').querySelector(':scope > .prp-zoom')?.setAttribute('hidden', '');   // back once the page images show
    $prp('prp-msg').hidden = false;
    $prp('prp-msg').textContent = 'Loading preview…';
    try {
        // preview: a DV part print shows the form faded behind its entries; Download PDF gets the entries only (DvPrintService)
        const json = await prp_request('pdf', { preview: true });
        if (seq !== prp_renderSeq) return;
        const zoomBar = prp_zoomBar($prp('prp-frame-wrap'), () => $prp('prp-frame'));
        zoomBar.el.hidden = !Array.isArray(json.pages);
        if (Array.isArray(json.pages)) {   // page images: no PDF viewer controls, only the zoom
            if (prp_pdfUrl) { URL.revokeObjectURL(prp_pdfUrl); prp_pdfUrl = null; }
            prp_showPages(current, json.pages, zoomBar.zoom());
            $prp('prp-msg').hidden = true;
            prp_setReady(true);
            return;
        }
        const bin = atob(json.data);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        if (prp_pdfUrl) URL.revokeObjectURL(prp_pdfUrl);
        prp_pdfUrl = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        // A sandboxed frame can't run the PDF viewer — this one is unsandboxed (blob: URL, our own PDF).
        const frame = current.cloneNode(false);
        frame.removeAttribute('srcdoc');
        frame.removeAttribute('sandbox');
        frame.hidden = false;
        frame.src = prp_pdfUrl;
        current.replaceWith(frame);
        $prp('prp-msg').hidden = true;
        prp_setReady(true);
    } catch (e) {
        if (seq !== prp_renderSeq) return;
        $prp('prp-msg').textContent = 'The preview could not be loaded.';
        prp_showError(e.message);
    }
}

let prp_renderSeq = 0;   // only the newest render may update the frame

/**
 * (Re)load the certificate HTML into the preview frame.
 * opts.silent — keep the current preview on screen and swap the new content
 * into it in place (no "Loading…", scroll position kept); used to confirm the
 * designer's instant header changes against the server's rendering.
 */
async function prp_render(opts = {}) {
    const current = $prp('prp-frame');
    const silent = !!opts.silent && !current.hidden && !!current.contentDocument?.body;
    const seq = ++prp_renderSeq;
    prp_showError('');
    $prp('prp-frame-wrap').querySelector(':scope > .prp-zoom')?.setAttribute('hidden', '');   // HTML preview: no page-image zoom
    if (!silent) {
        prp_setReady(false);
        current.hidden = true;
        $prp('prp-msg').hidden = false;
        $prp('prp-msg').textContent = 'Loading preview…';
    }

    try {
        const json = await prp_request('html');
        if (seq !== prp_renderSeq) return true;   // a newer render is on its way

        if (silent) {
            if (prp_dragging) {
                // Never swap the header out from under a drag — try again after it.
                clearTimeout(prp_timer);
                prp_timer = setTimeout(() => prp_render({ silent: true }), 600);
                return true;
            }
            // Same document, new content: nothing flashes and the scroll stays.
            const doc = $prp('prp-frame').contentDocument;
            const fresh = new DOMParser().parseFromString(json.html, 'text/html');
            doc.head.replaceWith(doc.importNode(fresh.head, true));
            doc.body.replaceWith(doc.importNode(fresh.body, true));
            prp_lhPatch();   // re-attach the header editing handles while designing
        } else {
            // Fresh iframe per full render — Chrome can leave a reused,
            // re-hidden iframe blank when its srcdoc is replaced.
            const frame = current.cloneNode(false);
            frame.removeAttribute('srcdoc');
            frame.removeAttribute('src');                        // after a pdfOnly form
            frame.setAttribute('sandbox', 'allow-same-origin');  // HTML preview: no scripts
            frame.hidden = false;
            frame.addEventListener('load', () => prp_lhPatch());
            frame.srcdoc = json.html;
            current.replaceWith(frame);
            $prp('prp-msg').hidden = true;
        }
        prp_setReady(true);
        return true;
    } catch (e) {
        if (seq !== prp_renderSeq) return false;
        if (!silent) $prp('prp-msg').textContent = 'The preview could not be loaded.';
        prp_showError(e.message);
        return false;
    }
}

/** Closing drops this print's letterhead edits. */
function prp_close() {
    $prp('prp-overlay').classList.remove('open');
    clearTimeout(prp_timer);
    if (prp_payload) delete prp_payload.letterhead;
    prp_lh.dirty = false;
}

async function prp_download(format) {
    const btn = $prp({ pdf: 'prp-pdf', docx: 'prp-docx', xlsx: 'prp-xlsx' }[format]);
    const label = btn.textContent;
    prp_showError('');
    prp_setReady(false);
    btn.textContent = 'Generating…';
    try {
        // Excel: the form's own export endpoint (PRP_TYPES[…].excel) with the same payload; PDF / DOCX: the print endpoint
        const json = format === 'xlsx'
            ? await prp_fetchJson(PRP_API + '/' + PRP_TYPES[prp_type].excel, { method: 'POST', headers: prp_headers(true), body: JSON.stringify(prp_payload) })
            : await prp_request(format);
        const bin = atob(json.data);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        const url = URL.createObjectURL(new Blob([bytes], { type: json.mime }));
        const a = document.createElement('a');
        a.href = url;
        a.download = json.filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    } catch (e) {
        prp_showError(e.message);
    } finally {
        btn.textContent = label;
        prp_setReady(true);
    }
}

/* ══ Letterhead designer ══════════════════════════════════════ */

function prp_lhToggle() {
    const panel = $prp('prp-lh');
    const show = panel.hidden;
    panel.hidden = !show;
    $prp('prp-body').classList.toggle('prp-lh-open', show);
    $prp('prp-lh-toggle').setAttribute('aria-expanded', String(show));
    $prp('prp-lh-toggle').textContent = show ? 'Hide Letterhead' : 'Edit Letterhead';
    if (show || prp_lh.dirty) {
        prp_lhPatch();   // designing: header items become draggable in the preview
    } else {
        prp_render({ silent: true });   // nothing changed: back to the exact default header
    }
}

/** The designer is open — the preview's header is editable. */
function prp_lhEditing() {
    return !$prp('prp-lh').hidden;
}

function prp_lhStatus(text, cls) {
    $prp('prp-lh-status').textContent = text || '';
    $prp('prp-lh-status').className = 'prp-lh-status' + (cls ? ' ' + cls : '');
}

/** Load what this print starts from: the saved default, else the built-in layout. */
async function prp_lhLoad() {
    try {
        const json = await prp_fetchJson(prp_letterheadApi(), { headers: prp_headers(false) });
        const d = json.data;
        prp_lh = { base: d.layout, layout: prp_clone(d.layout), dirty: false, saved: d.saved,
            canSave: d.can_save, hasFooter: d.has_footer !== false, factory: d.factory, assets: d.assets || {} };
        // Documents without a footer line (RFA) hide the footer editor.
        $prp('prp-lh-footer-sec').hidden = !prp_lh.hasFooter;
        $prp('prp-lh-footer-row').hidden = !prp_lh.hasFooter;
        prp_lhStatus(d.saved ? 'Starting from the saved default header.' : 'Starting from the original NHA header.');
    } catch (e) {
        prp_lh.layout = null;
        prp_lhStatus('The letterhead could not be loaded: ' + e.message, 'bad');
    }
    prp_lhRenderItems();
}

/**
 * Something changed: send the working layout with the print, update the
 * preview's header instantly, and confirm with a quiet server render once the
 * user pauses (the server's rendering is what the PDF / DOCX use).
 */
function prp_lhChanged(structural) {
    prp_lh.dirty = true;
    prp_payload.letterhead = prp_clone(prp_lh.layout);
    if (structural) prp_lhRenderItems(); else prp_lhTotal();
    prp_lhStatus('Changed for this print.');
    prp_lhPatch();
    clearTimeout(prp_timer);
    prp_timer = setTimeout(() => prp_render({ silent: true }), 900);
}

/* ── Instant header / footer in the preview ──
   Mirrors LetterheadLayoutService::toParts() + DocumentBranding::composeHeaderHtml():
   every size and position is in units — px on a 630 px wide letterhead — and is
   printed at the document's header width (CBA 468 pt, RFA 540 pt, LAA 480 pt). */
const PRP_LH_PX  = 630;
const PRP_AREA_H = 150;   // header area height in units (LetterheadLayoutService::AREA_HEIGHT)
const PRP_SNAP   = 4;     // snapping distance in units (hold Alt while dragging to turn it off)
const prp_hdrPt = () => PRP_TYPES[prp_type].hdrPt;   // printed header width (pt)
const prp_pt    = v => Math.round(v * (prp_hdrPt() / PRP_LH_PX) * 100) / 100 + 'pt';
const prp_round = v => Math.round(v * 10) / 10;
const prp_dims = {};   // image src → {w, h} (natural size)

function prp_imgSrc(item) {
    return item.src || prp_lh.assets[item.asset] || '';
}

/** Natural size of an image; unknown → load it and patch again when known. */
function prp_imgDims(src) {
    if (prp_dims[src]) return prp_dims[src].w ? prp_dims[src] : null;
    prp_dims[src] = {};
    const img = new Image();
    img.onload = () => { prp_dims[src] = { w: img.naturalWidth, h: img.naturalHeight }; if (!prp_dragging) prp_lhPatch(); };
    img.src = src;
    return null;
}

/** Height (units) of a title's text: each non-empty line at 1.15 × its size. */
function prp_titleH(it) {
    return [[it.line1, it.size1], [it.line2, it.size2]]
        .reduce((h, [text, size]) => h + ((text || '').trim() ? (Number(size) || 11) * 1.15 : 0), 0);
}

/** An item's box {w, h} in units, or null while an image's size is still unknown. */
function prp_itemBox(it) {
    if (it.type === 'title') {
        // An empty title prints nothing, but while designing it keeps a box to grab.
        return { w: Number(it.width) || 300, h: Math.max(prp_titleH(it), prp_lhEditing() ? 14 : 0) };
    }
    const d = prp_imgSrc(it) ? prp_imgDims(prp_imgSrc(it)) : null;
    if (!d) return null;
    const h = Number(it.height) || 55;
    return { w: h * d.w / d.h, h };
}

/** Keep an item's box on the header area. */
function prp_clampPos(it, b) {
    it.x = prp_round(Math.max(0, Math.min(PRP_LH_PX - Math.min(b.w, PRP_LH_PX), Number(it.x) || 0)));
    it.y = prp_round(Math.max(0, Math.min(PRP_AREA_H - Math.min(b.h, PRP_AREA_H), Number(it.y) || 0)));
}

/** Draw the header (and footer) from the working layout — when edited, or while designing. */
function prp_lhPatch() {
    const doc = $prp('prp-frame')?.contentDocument;
    const L = prp_lh.layout;
    if (doc?.body) prp_frameWire(doc);   // file drops + arrow keys in the preview
    if (PRP_TYPES[prp_type].letterhead === false) return;   // own title block — never paint a letterhead (state may be another form's)
    if (!doc || !L || (!prp_lh.dirty && !prp_lhEditing())) return;
    const hdr = doc.querySelector('.hdr');
    const ftr = doc.querySelector('.ftr-text');
    if (hdr) {
        hdr.replaceChildren(...prp_lhHeaderNodes(doc, L.items));
        // The outlines / handles / guides belong to designing only — gone as
        // soon as the designer is hidden (the edits themselves stay).
        hdr.classList.toggle('lh-editing', prp_lhEditing());
        if (!prp_lhEditing()) doc.getElementById('prp-edit-css')?.remove();
        prp_hdrDecorate(doc);
    }
    if (ftr) ftr.textContent = (L.footer_text || '').trim() || prp_lh.factory?.footer_text || '';
}

/** The header as the server prints it: a box with every item at its x / y. */
function prp_lhHeaderNodes(doc, items) {
    const editing = prp_lhEditing();
    const canvas = doc.createElement('div');
    canvas.className = 'lh-canvas';
    let bottom = 0;
    items.forEach((it, index) => {
        if (!editing && it.type === 'title' && !(it.line1 || '').trim() && !(it.line2 || '').trim()) return;
        const b = prp_itemBox(it);
        if (!b) return;   // patched again once the image has loaded
        const el = doc.createElement('div');
        el.className = 'lh-item';
        el.dataset.index = String(index);
        el.style.cssText = `position:absolute;left:${prp_pt(Number(it.x) || 0)};top:${prp_pt(Number(it.y) || 0)};`
            + `width:${prp_pt(b.w)};` + (it.type === 'title' ? `text-align:${it.align || 'center'};` : '');
        if (it.type === 'title') {
            [[it.line1, it.size1, it.bold1], [it.line2, it.size2, false]].forEach(([text, size, bold]) => {
                if (!(text || '').trim()) return;
                const div = doc.createElement('div');
                div.style.cssText = `font-family:Arial,sans-serif;font-size:${prp_pt(Number(size) || 11)};`
                    + `font-weight:${bold ? 'bold' : 'normal'};color:#000;line-height:1.15;white-space:nowrap;`;
                div.textContent = text.trim();
                el.appendChild(div);
            });
        } else {
            const img = doc.createElement('img');
            img.alt = '';
            img.draggable = false;
            img.src = prp_imgSrc(it);
            img.style.cssText = `display:block;width:${prp_pt(b.w)};height:${prp_pt(b.h)};`;
            el.appendChild(img);
        }
        canvas.appendChild(el);
        bottom = Math.max(bottom, (Number(it.y) || 0) + b.h);
    });
    if (!canvas.children.length && !editing) return [];
    // Designing: never shorter than 30 units, so an empty header can still take a drop.
    canvas.style.cssText = `position:relative;width:${prp_hdrPt()}pt;height:${prp_pt(editing ? Math.max(bottom, 30) : bottom)};margin:0 auto;`;
    return [canvas];
}

/* ── Free placement right in the preview's header (while designing) ──
   Drag an item anywhere on the header; it snaps to the centre line and to the
   other items' edges / middles (hold Alt to place freely). The selected item
   has a corner handle: images scale, titles get wider / narrower. Arrow keys
   nudge the selected item by 1 unit (Shift: 10). The preview iframe runs no
   scripts of its own; these listeners belong to this page. Outlines, handles
   and guides exist only on screen — the PDF and DOCX come from the server. */

let prp_dragging = false;   // a header drag is in progress
let prp_sel = -1;           // selected item index (highlighted in header + list)

// Every rule is scoped to `.hdr.lh-editing` (set only while the designer is open),
// so nothing of it can show on the preview once designing stops.
const PRP_EDIT_CSS =
    '.hdr.lh-editing{position:relative;}' +
    '.lh-editing .lh-canvas{outline:1px dashed rgba(98,101,126,.45);outline-offset:2px;}' +
    '.lh-editing .lh-item{cursor:grab;outline:1px dashed rgba(98,101,126,.55);outline-offset:1px;touch-action:none;user-select:none;}' +
    '.lh-editing .lh-item:hover{outline-color:#000E3E;background:rgba(0,14,62,.03);}' +
    '.lh-editing .lh-item.lh-sel{outline:2px solid #000E3E;z-index:5;}' +
    '.lh-editing .lh-item.lh-dragging{opacity:.75;cursor:grabbing;}' +
    '.lh-editing .lh-item.lh-empty::after{content:"(empty title)";font:italic 9pt Arial,sans-serif;color:#9aa4b2;}' +
    '.lh-editing .lh-handle{position:absolute;right:-6px;bottom:-6px;width:10px;height:10px;background:#fff;border:2px solid #000E3E;border-radius:2px;cursor:nwse-resize;z-index:6;}' +
    '.lh-editing .lh-item.lh-title .lh-handle{cursor:ew-resize;bottom:auto;top:50%;margin-top:-6px;}' +
    '.lh-editing .lh-guide{position:absolute;background:#d92d20;pointer-events:none;z-index:7;}' +
    '.lh-editing .lh-guide.v{top:-6pt;bottom:-6pt;width:1px;}' +
    '.lh-editing .lh-guide.h{left:-6pt;right:-6pt;height:1px;}' +
    '.lh-editing .lh-item.lh-drop-replace{outline:2px dashed #0f766e;background:rgba(15,118,110,.10);}' +
    '.lh-editing .lh-drop-point{position:absolute;width:14px;height:14px;margin:-7px 0 0 -7px;border-radius:50%;border:2px solid #0f766e;background:rgba(15,118,110,.25);pointer-events:none;z-index:8;}' +
    '.lh-editing .lh-tip{position:absolute;left:0;right:0;bottom:-15pt;text-align:center;font:8pt Arial,sans-serif;color:#62657E;pointer-events:none;}';

/** Make the preview's header items draggable / resizable / selectable. */
function prp_hdrDecorate(doc) {
    if (!prp_lhEditing()) return;
    if (!doc.getElementById('prp-edit-css')) {
        const st = doc.createElement('style');
        st.id = 'prp-edit-css';
        st.textContent = PRP_EDIT_CSS;
        doc.head.appendChild(st);
    }
    const hdr = doc.querySelector('.hdr');
    doc.querySelectorAll('.hdr .lh-item[data-index]').forEach(el => {
        const i = Number(el.dataset.index);
        const it = prp_lh.layout.items[i];
        el.classList.toggle('lh-title', it?.type === 'title');
        el.classList.toggle('lh-sel', i === prp_sel);
        el.classList.toggle('lh-empty', !el.textContent.trim() && !el.querySelector('img'));
        el.title = 'Drag to place anywhere · click to select · Alt = no snapping';
        if (i === prp_sel) {
            const handle = doc.createElement('div');
            handle.className = 'lh-handle';
            handle.title = it?.type === 'title' ? 'Drag to change the title box width' : 'Drag to resize';
            el.appendChild(handle);
        }
        el.addEventListener('pointerdown', e => prp_hdrPointerDown(e, doc, el));
    });
    if (hdr && !hdr.querySelector('.lh-tip')) {
        const tip = doc.createElement('div');
        tip.className = 'lh-tip';
        tip.textContent = 'Drag items anywhere · corner handle resizes · arrow keys nudge · drop an image file here to add it';
        hdr.appendChild(tip);
    }
}

/** Units per screen pixel on the preview's header right now. */
function prp_unitsPerPx(doc) {
    const c = doc.querySelector('.hdr .lh-canvas');
    const w = c ? c.getBoundingClientRect().width : 0;
    return w ? PRP_LH_PX / w : 1;
}

/**
 * Snap a moving box {x, y, w, h} to the header's centre / edges and to the
 * other items' edges and middles. Returns the snapped x / y and the guide
 * lines to show ({v: [x…], h: [y…]} in units).
 */
function prp_snap(box, skip) {
    const xs = [0, PRP_LH_PX / 2, PRP_LH_PX];
    const ys = [0];
    prp_lh.layout.items.forEach((it, i) => {
        if (i === skip) return;
        const b = prp_itemBox(it);
        if (!b) return;
        const x = Number(it.x) || 0, y = Number(it.y) || 0;
        xs.push(x, x + b.w / 2, x + b.w);
        ys.push(y, y + b.h / 2, y + b.h);
    });
    const best = (anchors, lines) => {
        let hit = null;
        anchors.forEach(([off, v]) => lines.forEach(line => {
            const d = Math.abs(line - v);
            if (d <= PRP_SNAP && (!hit || d < hit.d)) hit = { d, pos: line - off, line };
        }));
        return hit;
    };
    const hx = best([[0, box.x], [box.w / 2, box.x + box.w / 2], [box.w, box.x + box.w]], xs);
    const hy = best([[0, box.y], [box.h / 2, box.y + box.h / 2], [box.h, box.y + box.h]], ys);
    return {
        x: hx ? hx.pos : box.x,
        y: hy ? hy.pos : box.y,
        guides: { v: hx ? [hx.line] : [], h: hy ? [hy.line] : [] },
    };
}

function prp_showGuides(doc, guides) {
    const canvas = doc.querySelector('.hdr .lh-canvas');
    canvas?.querySelectorAll('.lh-guide').forEach(g => g.remove());
    if (!canvas || !guides) return;
    guides.v.forEach(x => {
        const g = doc.createElement('div');
        g.className = 'lh-guide v';
        g.style.left = prp_pt(x);
        canvas.appendChild(g);
    });
    guides.h.forEach(y => {
        const g = doc.createElement('div');
        g.className = 'lh-guide h';
        g.style.top = prp_pt(y);
        canvas.appendChild(g);
    });
}

function prp_hdrPointerDown(e, doc, el) {
    if (e.button !== 0) return;
    e.preventDefault();
    e.stopPropagation();
    const i = Number(el.dataset.index);
    const it = prp_lh.layout.items[i];
    const b0 = prp_itemBox(it);
    if (!it || !b0) return;
    const resizing = !!e.target.closest('.lh-handle');
    const k = prp_unitsPerPx(doc);
    const sx = e.clientX, sy = e.clientY;
    const x0 = Number(it.x) || 0, y0 = Number(it.y) || 0;
    const h0 = Number(it.height) || 55, w0 = Number(it.width) || 300;
    el.setPointerCapture?.(e.pointerId);
    prp_dragging = true;

    const canvas = doc.querySelector('.hdr .lh-canvas');
    const grow = () => {   // the header grows / shrinks with its lowest item, live
        let bottom = 0;
        prp_lh.layout.items.forEach(o => { const b = prp_itemBox(o); if (b) bottom = Math.max(bottom, (Number(o.y) || 0) + b.h); });
        if (canvas) canvas.style.height = prp_pt(Math.max(bottom, 30));
    };

    let moved = false;
    const onMove = ev => {
        const dx = (ev.clientX - sx) * k, dy = (ev.clientY - sy) * k;
        if (!moved && Math.abs(ev.clientX - sx) < 3 && Math.abs(ev.clientY - sy) < 3) return;
        if (!moved) { moved = true; el.classList.add('lh-dragging'); }

        if (resizing) {
            if (it.type === 'title') {
                it.width = prp_round(Math.max(20, Math.min(PRP_LH_PX - x0, w0 + dx)));
            } else {
                // Scale with the pointer, keeping the image's proportions.
                const s = Math.max((b0.w + dx) / b0.w, (b0.h + dy) / b0.h);
                it.height = prp_round(Math.max(10, Math.min(PRP_AREA_H - y0, h0 * s)));
            }
            const b = prp_itemBox(it);
            el.style.width = prp_pt(b.w);
            const img = el.querySelector('img');
            if (img) { img.style.width = prp_pt(b.w); img.style.height = prp_pt(b.h); }
            prp_showGuides(doc, null);
        } else {
            const snap = ev.altKey ? { x: x0 + dx, y: y0 + dy, guides: null } : prp_snap({ x: x0 + dx, y: y0 + dy, w: b0.w, h: b0.h }, i);
            it.x = snap.x;
            it.y = snap.y;
            prp_clampPos(it, b0);
            el.style.left = prp_pt(it.x);
            el.style.top = prp_pt(it.y);
            prp_showGuides(doc, snap.guides);
        }
        grow();
    };
    const onEnd = ev => {
        el.removeEventListener('pointermove', onMove);
        el.removeEventListener('pointerup', onEnd);
        el.removeEventListener('pointercancel', onEnd);
        prp_dragging = false;
        el.classList.remove('lh-dragging');
        prp_showGuides(doc, null);
        if (!moved || ev.type !== 'pointerup') {
            if (!moved) prp_lhSelect(i);
            return;
        }
        prp_sel = i;
        prp_lhChanged(true);
    };
    el.addEventListener('pointermove', onMove);
    el.addEventListener('pointerup', onEnd);
    el.addEventListener('pointercancel', onEnd);
}

/** Arrow keys move the selected item (1 unit, Shift: 10) while designing. */
function prp_hdrKey(e) {
    if (!prp_lhEditing() || prp_sel < 0 || !prp_lh.layout) return;
    if (e.target.closest?.('input, textarea, select, [contenteditable]')) return;
    const d = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[e.key];
    const it = prp_lh.layout.items[prp_sel];
    const b = it && prp_itemBox(it);
    if (!d || !b) return;
    e.preventDefault();
    const step = e.shiftKey ? 10 : 1;
    it.x = (Number(it.x) || 0) + d[0] * step;
    it.y = (Number(it.y) || 0) + d[1] * step;
    prp_clampPos(it, b);
    prp_lhChanged(true);
}

/** Select an item: outline it in the header and highlight its settings row. */
function prp_lhSelect(i) {
    prp_sel = i;
    prp_lhPatch();   // moves the resize handle onto it
    document.querySelectorAll('#prp-lh-items .prp-lh-item[data-index]').forEach(row => {
        const on = Number(row.dataset.index) === i;
        row.classList.toggle('is-sel', on);
        if (on) row.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
}

/** Add an item — placed centred at the top of the header unless it says where. */
function prp_lhAdd(item) {
    if (prp_lh.layout.items.length >= PRP_MAX_ITEMS) return prp_lhStatus(`The header can have at most ${PRP_MAX_ITEMS} items.`, 'bad');
    if (item.x == null) {
        const b = prp_itemBox(item) || { w: item.width || 55, h: item.height || 55 };
        item.x = (PRP_LH_PX - b.w) / 2;
        item.y = 0;
        prp_clampPos(item, b);
    }
    prp_lh.layout.items.push(item);
    prp_sel = prp_lh.layout.items.length - 1;
    prp_lhChanged(true);
}

/** Waits for an image's natural size (for placing a new image). */
function prp_imgReady(src) {
    return new Promise(resolve => {
        if (prp_dims[src]?.w) return resolve(prp_dims[src]);
        const img = new Image();
        img.onload = () => { prp_dims[src] = { w: img.naturalWidth, h: img.naturalHeight }; resolve(prp_dims[src]); };
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

/** File input → image (any common type) → done(PNG data URL). */
function prp_lhReadPng(input, done) {
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    prp_imageFromFile(file).then(src => prp_imgReady(src).then(() => done(src)), e => prp_lhStatus(e.message, 'bad'));
}

/**
 * Any image the browser can open (PNG, JPG, WebP, GIF, …) → PNG data URL the
 * server accepts: a small PNG is kept as-is; anything else is drawn onto a
 * canvas (large photos scaled down — a header item never needs more) and
 * re-encoded as PNG, shrinking further until it is under 2 MB.
 */
async function prp_imageFromFile(file) {
    if (!file || !/^image\//.test(file.type)) throw new Error('That file is not an image.');
    const readUrl = blob => new Promise((resolve, reject) => {
        const r = new FileReader();
        r.onload = () => resolve(String(r.result));
        r.onerror = () => reject(new Error('The file could not be read.'));
        r.readAsDataURL(blob);
    });
    const url = URL.createObjectURL(file);
    try {
        const img = await new Promise((resolve, reject) => {
            const im = new Image();
            im.onload = () => resolve(im);
            im.onerror = () => reject(new Error('This image type cannot be used — try PNG or JPG.'));
            im.src = url;
        });
        const w0 = img.naturalWidth, h0 = img.naturalHeight;
        if (!w0 || !h0) throw new Error('The image is empty.');
        let k = Math.min(1, 2400 / w0, 1000 / h0);
        if (file.type === 'image/png' && k === 1 && file.size <= PRP_IMAGE_MAX_BYTES) return await readUrl(file);

        for (let tries = 0; tries < 6; tries++, k *= 0.75) {
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(10, Math.round(w0 * k));
            canvas.height = Math.max(10, Math.round(h0 * k));
            canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
            const png = canvas.toDataURL('image/png');
            if ((png.length - 22) * 0.75 <= PRP_IMAGE_MAX_BYTES) return png;
        }
        throw new Error('The image is too large even after resizing.');
    } finally {
        URL.revokeObjectURL(url);
    }
}

/* ── Drop an image file from the computer onto the header ──
   On the middle of an image item → replaces it (green outline);
   anywhere else on the header → added right where it was dropped (green dot).
   Not designing → opens the designer and adds the image. */

const prp_hasFiles = e => [...(e.dataTransfer?.types || [])].includes('Files');

/** Listeners on the preview document (once per document; survive quiet refreshes). */
function prp_frameWire(doc) {
    if (!doc || doc.__prpWired) return;
    doc.__prpWired = true;
    doc.addEventListener('keydown', prp_hdrKey);
    doc.addEventListener('dragover', e => {
        if (!prp_hasFiles(e)) return;
        e.preventDefault();   // never let the browser open the file instead
        const t = prp_dropTarget(doc, e);
        e.dataTransfer.dropEffect = t ? 'copy' : 'none';
        prp_dropShow(doc, t);
    });
    doc.addEventListener('dragleave', e => { if (!e.relatedTarget) prp_dropShow(doc, null); });
    doc.addEventListener('drop', e => {
        if (!prp_hasFiles(e)) return;
        e.preventDefault();
        const t = prp_dropTarget(doc, e);
        prp_dropShow(doc, null);
        if (t) prp_dropFile(e.dataTransfer.files[0], t);
    });
}

/** Where a file dropped at this point would go, or null (outside the header). */
function prp_dropTarget(doc, e) {
    const hdr = doc.querySelector('.hdr');
    if (!hdr || !prp_lh.layout) return null;
    const hr = hdr.getBoundingClientRect();
    // Forgiving: anywhere from the top of the page down to just below the header.
    if (e.clientY > hr.bottom + 24) return null;
    if (!prp_lhEditing()) return { mode: 'append' };

    const items = prp_lh.layout.items;
    for (const el of [...doc.querySelectorAll('.hdr .lh-item[data-index]')].reverse()) {   // topmost first
        const r = el.getBoundingClientRect();
        const i = Number(el.dataset.index);
        if (items[i]?.type === 'image' && e.clientX >= r.left + r.width * 0.2 && e.clientX <= r.right - r.width * 0.2
            && e.clientY >= r.top + r.height * 0.2 && e.clientY <= r.bottom - r.height * 0.2) {
            return { mode: 'replace', index: i, el };
        }
    }
    const canvas = doc.querySelector('.hdr .lh-canvas');
    if (!canvas) return { mode: 'append' };
    const cr = canvas.getBoundingClientRect();
    const k = prp_unitsPerPx(doc);
    return { mode: 'place', x: (e.clientX - cr.left) * k, y: Math.max(0, (e.clientY - cr.top) * k), px: e.clientX - cr.left, py: e.clientY - cr.top };
}

/** Show where the drop will land (dot / outline), or clear it (t = null). */
function prp_dropShow(doc, t) {
    doc.querySelectorAll('.hdr .lh-drop-replace').forEach(el => el.classList.remove('lh-drop-replace'));
    let dot = doc.getElementById('prp-drop-point');
    if (!t || t.mode !== 'place') dot?.remove();
    if (!t) return;
    if (t.mode === 'replace') { t.el.classList.add('lh-drop-replace'); return; }
    if (t.mode === 'place') {
        if (!dot) {
            dot = doc.createElement('div');
            dot.id = 'prp-drop-point';
            dot.className = 'lh-drop-point';
            doc.querySelector('.hdr .lh-canvas')?.appendChild(dot);
        }
        dot.style.left = t.px + 'px';
        dot.style.top = t.py + 'px';
    }
}

/** Put a dropped image file where the drop target says. */
async function prp_dropFile(file, t) {
    let src;
    try {
        src = await prp_imageFromFile(file);
        await prp_imgReady(src);
    } catch (e) {
        if (!prp_lhEditing()) prp_lhToggle();
        return prp_lhStatus(e.message, 'bad');
    }
    if (!prp_lhEditing()) prp_lhToggle();
    const items = prp_lh.layout.items;
    if (t.mode === 'replace') {
        items[t.index].src = src;
        delete items[t.index].asset;
        prp_sel = t.index;
        prp_lhChanged(true);
        prp_lhStatus('Image replaced for this print.');
        return;
    }
    const item = { type: 'image', src, height: 55 };
    if (t.mode === 'place') {
        const b = prp_itemBox(item);
        item.x = t.x - b.w / 2;   // centred on the drop point
        item.y = t.y - b.h / 2;
        prp_clampPos(item, b);
    }
    prp_lhAdd(item);
    if (prp_lh.layout.items.includes(item)) prp_lhStatus('Image added for this print.');
}

/* small DOM helpers */
function prp_el(tag, attrs, children) {
    const el = document.createElement(tag);
    Object.entries(attrs || {}).forEach(([k, v]) => {
        if (k === 'text') el.textContent = v;
        else if (k === 'on') Object.entries(v).forEach(([ev, fn]) => el.addEventListener(ev, fn));
        else if (v === true) el.setAttribute(k, '');
        else if (v !== false && v != null) el.setAttribute(k, v);
    });
    (children || []).forEach(c => c && el.appendChild(c));
    return el;
}

function prp_num(label, value, min, max, step, onInput) {
    return prp_el('label', { class: 'prp-lh-field' }, [
        document.createTextNode(label),
        prp_el('input', { type: 'number', class: 'prp-lh-in num', min, max, step, value,
            on: { input: e => { if (e.target.value !== '') onInput(Number(e.target.value)); } } }),
    ]);
}

/** Draw one row per header item (left to right). */
function prp_lhRenderItems() {
    const wrap = $prp('prp-lh-items');
    const L = prp_lh.layout;
    const can = !!prp_lh.canSave;
    $prp('prp-lh-save').hidden = !can;
    $prp('prp-lh-restore').hidden = !(can && prp_lh.saved);
    $prp('prp-lh-restore').textContent = 'Restore original';
    delete $prp('prp-lh-restore').dataset.armed;
    if (!L) { wrap.replaceChildren(); return; }

    $prp('prp-lh-footer').value = L.footer_text || '';
    $prp('prp-lh-add-image').disabled = L.items.length >= PRP_MAX_ITEMS;
    $prp('prp-lh-add-title').disabled = L.items.length >= PRP_MAX_ITEMS;

    if (!L.items.length) {
        wrap.replaceChildren(prp_el('div', { class: 'prp-lh-item', style: 'grid-template-columns:1fr;',
            text: 'No header items — the printout has no header. Add an image or a title.' }));
        return;
    }

    const rows = L.items.map((item, i) => {
        const set = (key, val) => { item[key] = val; prp_lhChanged(false); };
        let body;
        if (item.type === 'image') {
            const input = prp_el('input', { type: 'file', accept: 'image/*',
                on: { change: e => prp_lhReadPng(e.target, src => { item.src = src; delete item.asset; prp_lhChanged(true); }) } });
            body = prp_el('div', { class: 'prp-lh-body' }, [
                prp_el('span', { class: 'prp-lh-badge', text: 'Image' }),
                prp_el('div', { class: 'prp-lh-thumb' }, [prp_el('img', { alt: '', src: item.src || prp_lh.assets[item.asset] || '' })]),
                input,
                prp_el('button', { type: 'button', class: 'prp-lh-icon', text: 'Replace…', on: { click: () => input.click() } }),
                prp_num('Size', item.height, 15, 120, 1, v => set('height', v)),
            ]);
        } else {
            body = prp_el('div', { class: 'prp-lh-body' }, [
                prp_el('span', { class: 'prp-lh-badge', text: 'Title' }),
                prp_el('input', { type: 'text', class: 'prp-lh-in txt', maxlength: 80, value: item.line1, 'aria-label': 'Title line 1',
                    on: { input: e => set('line1', e.target.value) } }),
                prp_num('pt', item.size1, 6, 28, 0.5, v => set('size1', v)),
                prp_el('label', { class: 'prp-lh-field' }, [
                    prp_el('input', { type: 'checkbox', checked: !!item.bold1, on: { change: e => set('bold1', e.target.checked) } }),
                    document.createTextNode('Bold'),
                ]),
                prp_el('input', { type: 'text', class: 'prp-lh-in txt', maxlength: 80, value: item.line2, placeholder: 'Line 2 (optional)',
                    'aria-label': 'Title line 2', on: { input: e => set('line2', e.target.value) } }),
                prp_num('pt', item.size2, 5, 20, 0.5, v => set('size2', v)),
            ]);
        }

        // Position (units on the 630-wide header); a title also has its box width + alignment.
        const setPos = (key, val) => {
            item[key] = val;
            const b = prp_itemBox(item);
            if (b) prp_clampPos(item, b);
            prp_lhChanged(false);
        };
        const place = prp_el('div', { class: 'prp-lh-place' }, [
            prp_num('X', item.x, 0, PRP_LH_PX, 1, v => setPos('x', v)),
            prp_num('Y', item.y, 0, PRP_AREA_H, 1, v => setPos('y', v)),
            ...(item.type === 'title' ? [
                prp_num('Width', item.width, 20, PRP_LH_PX, 1, v => set('width', v)),
                prp_el('select', { class: 'prp-lh-in', 'aria-label': 'Text alignment', on: { change: e => set('align', e.target.value) } },
                    ['left', 'center', 'right'].map(a => prp_el('option', { value: a, text: a[0].toUpperCase() + a.slice(1), selected: item.align === a }))),
            ] : []),
        ]);
        const center = () => {
            const b = prp_itemBox(item);
            if (!b) return;
            item.x = prp_round((PRP_LH_PX - b.w) / 2);
            prp_lhChanged(true);
        };
        const tools = prp_el('div', { class: 'prp-lh-place' }, [
            prp_el('button', { type: 'button', class: 'prp-lh-icon', title: 'Centre across the page', 'aria-label': 'Centre', text: '↔', on: { click: center } }),
            prp_el('button', { type: 'button', class: 'prp-lh-icon', title: 'Remove', 'aria-label': 'Remove', text: '✕',
                on: { click: () => { L.items.splice(i, 1); prp_sel = -1; prp_lhChanged(true); } } }),
        ]);
        // Press the ⠿ grip and drag onto another row to change the drawing order
        // (lower rows are drawn on top). Pointer events: works with mouse and touch.
        const grip = prp_el('div', { class: 'prp-lh-no', title: 'Drag to change which item is drawn on top', text: '⠿ ' + (i + 1) });
        grip.addEventListener('pointerdown', e => prp_dragStart(e, i, grip));
        return prp_el('div', { class: 'prp-lh-item' + (i === prp_sel ? ' is-sel' : ''), 'data-index': i }, [grip, body, place, tools]);
    });

    rows.push(prp_el('div', { class: 'prp-lh-help', id: 'prp-lh-total', style: 'margin-top:4px;' }));
    wrap.replaceChildren(...rows);
    prp_lhTotal();
    // Measure every image now, so the first instant update already has their sizes.
    L.items.forEach(it => { if (it.type === 'image' && prp_imgSrc(it)) prp_imgDims(prp_imgSrc(it)); });
}

/** Item row under a screen point, or null. */
function prp_rowAt(x, y) {
    const el = document.elementFromPoint(x, y)?.closest('#prp-lh-items .prp-lh-item[data-index]');
    return el || null;
}

function prp_dragStart(e, from, grip) {
    if (e.button !== undefined && e.button !== 0) return;
    e.preventDefault();
    const wrap = $prp('prp-lh-items');
    const srcRow = grip.closest('.prp-lh-item');
    srcRow.classList.add('is-dragging');
    let target = null;

    const move = ev => {
        const row = prp_rowAt(ev.clientX, ev.clientY);
        if (row !== target) {
            target?.classList.remove('is-drop');
            target = row && row !== srcRow ? row : null;
            target?.classList.add('is-drop');
        }
    };
    const end = ev => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', end);
        window.removeEventListener('pointercancel', end);
        window.removeEventListener('blur', end);
        if (ev?.type === 'pointerup') move(ev);   // the release point decides the target
        wrap.querySelectorAll('.is-dragging, .is-drop').forEach(el => el.classList.remove('is-dragging', 'is-drop'));
        if (!target || ev?.type !== 'pointerup') return;
        const to = Number(target.dataset.index);
        const items = prp_lh.layout.items;
        const [moved] = items.splice(from, 1);
        items.splice(to, 0, moved);
        prp_lhChanged(true);
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', end);
    window.addEventListener('pointercancel', end);
    window.addEventListener('blur', end);
}

function prp_lhTotal() {
    const el = $prp('prp-lh-total');
    if (!el || !prp_lh.layout) return;
    el.textContent = `X / Y are the item's top-left corner on the header (${PRP_LH_PX} wide, up to ${PRP_AREA_H} tall); `
        + 'the printed header is as tall as its lowest item. Drag ⠿ to change which item is drawn on top (lower rows are on top).';
}

/** Back to what this print started from (the saved default or the original). */
async function prp_lhResetToBase() {
    prp_lh.layout = prp_clone(prp_lh.base);
    prp_lh.dirty = false;
    delete prp_payload.letterhead;
    prp_lhRenderItems();
    prp_lhStatus(prp_lh.saved ? 'Back to the saved default header.' : 'Back to the original NHA header.');
    await prp_render({ silent: true });
}

/** Saver roles: make the current design everyone's default header. */
async function prp_lhSave() {
    const btn = $prp('prp-lh-save');
    btn.disabled = true;
    prp_lhStatus('Saving…');
    try {
        const json = await prp_fetchJson(prp_letterheadApi(), {
            method: 'POST', headers: prp_headers(true), body: JSON.stringify({ layout: prp_lh.layout }),
        });
        prp_lh.base = json.data.layout;
        prp_lh.layout = prp_clone(json.data.layout);
        prp_lh.saved = true;
        prp_lh.dirty = false;
        delete prp_payload.letterhead;   // the saved default is now what prints
        prp_lhRenderItems();
        prp_lhStatus(json.message + ' Everyone\'s prints use it from now on.', 'ok');
        await prp_render({ silent: true });
    } catch (e) {
        prp_lhStatus(e.message, 'bad');
    } finally {
        btn.disabled = false;
    }
}

/** Saver roles: drop the saved default (click twice to confirm). */
async function prp_lhRestore() {
    const btn = $prp('prp-lh-restore');
    if (!btn.dataset.armed) {
        btn.dataset.armed = '1';
        btn.textContent = 'Click again to restore the original';
        setTimeout(() => { if (btn.dataset.armed) { delete btn.dataset.armed; btn.textContent = 'Restore original'; } }, 4000);
        return;
    }
    delete btn.dataset.armed;
    btn.disabled = true;
    try {
        const json = await prp_fetchJson(prp_letterheadApi(), { method: 'DELETE', headers: prp_headers(false) });
        prp_lh.base = json.data.layout;
        prp_lh.layout = prp_clone(json.data.layout);
        prp_lh.saved = false;
        prp_lh.dirty = false;
        delete prp_payload.letterhead;
        prp_lhRenderItems();
        prp_lhStatus(json.message, 'ok');
        await prp_render({ silent: true });
    } catch (e) {
        prp_lhStatus(e.message, 'bad');
    } finally {
        btn.disabled = false;
    }
}
</script>
