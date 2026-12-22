# Print Forms — CBA, RFA, LAA, CAF, CFA, Memo Request, LAA release request, PO, PR, IAR, LV, JEV, FTLA, FTLA request and DV

Printed forms for every department, built **one form per document**: when the
same document exists in several old department modules (FMD, REGIONAL, GSD,
GLOBAL, ACCOUNTING, TREASURY), it is built once here and each department's
differences are options in that form (payload fields / variants), never a copy.

Built so far: the **CBA** (Certificate of Budget Allocation, CO / COE), the
**RFA** (Request for Fund Allotment), the **LAA** (Letter of Advice of
Allotment, CO / COE), the **CAF** (Certificate as to Availability of Funds) and
the **LAA release request** (the regional office's memorandum). All share one
print pipeline (`PrintService`), the preview modal
(`prp_open(payload, { type: 'CBA' | 'RFA' | 'LAA' | 'CAF' | 'LAAREQ' })`) and the
letterhead designer (saved default kept per document). The **PO**, **PR**,
**IAR**, **LV**, **JEV**, **FTLA** and **FTLA request** follow the same pattern;
the **DV** is PDF only — a pdftk fill of the official form (see "DV —
Disbursement Voucher").

### Department options

| Form | FMD (default) | REGIONAL (`issuing_office: 'REGIONAL'`) | GLOBAL |
|---|---|---|---|
| CBA | CO / COE (`document_type`) | regional wording + signatory — see "Regional CBA" | used FMD's generators — nothing to add |
| CAF | FMD wording | 3 payee wordings (`body_variant`), same template layout — see "Regional CAF" | — |
| RFA | forms 1a–2d (`form_variant`) | "RFA Form No." label, "Request for Fund Allotment" + bold "Re:" particulars — see RFA | used FMD's generators |
| LAA | CO / COE | the region's "LAA" is a different document → the **LAA release request** form (`LAAREQ`) | used FMD's generators |
| PO | FMD printed the screen only | same form as GSD (REGIONAL's DOCX + HTML merged) | printed the screen only |
| PR | FMD printed the screen only | same form as GSD (REGIONAL's DOCX + HTML merged) | printed the screen only |
| IAR | — (only ACCOUNTING's PIS printed it — one form) | — | — |
| LV | the obligation ledger (`obligation`) in the OBLIGATION column — FMD's pre-printed-stock print | the full form (REGIONAL's DOCX + PDF merged): cash-advance breakdown, petty cash summary page | — |
| JEV | the NHA paper JEV (DCD layout — the default); GAD: `office` "MAIN OFFICE", `approved_by_label` "Approved by:", `responsibility_center` | the same form with the regional office as `office` (replaces REGIONAL's simplified preview) | already printed this form (`JevServices::renderPrintHtml`) |
| FTLA | FMD's fund transfer letter = TREASURY's (one letter); TREASURY's variants are options: `subject`, signatories, the DRFTLA `dv_numbers` footer | the region's FTLA is a different document → the **FTLA request** memo (`FTLAREQ`) | — |
| DV | MAIN route (`route`, default): FMD manager + accountant certify Box B | `route: 'REGIONAL'`: accountant alone in Box B, approving officer in Box C | — |

The **PO** merges GSD's and REGIONAL's printouts (they were the same form) — see
"PO — Purchase Order".

Compared field by field with the old REGIONAL generators (`REGIONAL/scripts/gen_{cba,caf,rfa,laa}_docx.js`)
and `BudgetAllocationPdfService` (2026-11-10).

## Structure

Follows the repo's conventions: one flat, auto-loaded service per feature in
`app/services/`, one route file per service in `app/routes/`, readone partials
in `app/pages/readone/`, DOCX generators in `scripts/` (as in the other FIMS
modules' `scripts/`).

```
app/services/PrintService.php        shared pipeline: DOCS registry, print(doc, payload, format),
                                     PDF (Dompdf), DOCX (node), header / footer, amount in words,
                                     money, dates, signatory lookup — static helpers
app/services/CbaPrintService.php     CBA (CO / COE / regional): model(), html(); STYLE + style()
app/services/CafPrintService.php     CAF (FMD / regional): model(); html() = the CBA's layout
app/services/RfaPrintService.php     RFA (forms 1a–2d, regional labels): model(), html()
app/services/LaaPrintService.php     LAA (CO / COE): model(), html()
app/services/LaaRequestPrintService.php   LAA release request (regional memo): model(), html() — the shared memo layout
app/services/FtlaPrintService.php    FTLA (letter to the bank): model(), html()
app/services/FtlaRequestPrintService.php  FTLA request (regional memo): model(); html() = the LAA release request's
app/services/CfaPrintService.php     CFA (funding-request memo FMD certifies): model(); html() = the LAA release request's
app/services/MemoRequestPrintService.php  MEMO (originating unit's memo request, non-FMD): model(), bodyBlocks(); html() = the LAA release request'sapp/services/PurchaseOrderPrintService.php PO: model() (from po_id and/or payload), html()
app/services/PurchaseRequestPrintService.php PR: model(), html()
app/services/IarPrintService.php     IAR: model(), html()
app/services/LvPrintService.php      LV: model(), html()
app/services/JevPrintService.php     JEV: model(), html() — A4 landscape
app/services/DvPrintService.php      DV (PDF only): model(), pdf() — pdftk fill of the official form
app/services/DvHtmlService.php       DV on-screen preview as HTML (front / attachment / back)
app/services/LetterheadLayoutService.php   letterhead layout + saved default per document
app/services/PrintPayloadService.php the print payload of a SAVED memo request / CAF: forAllocation(), forCaf() (+ the static mappings)
app/routes/print.php                 POST /api/print/{doc}, GET /api/print/resolve-signatory,
                                     GET /api/print/payload/allocation/{id}, GET /api/print/payload/caf/{id}
app/routes/letterhead.php            GET / POST / DELETE /api/letterhead/{doc}
app/pages/readone/print-preview-readone.php   preview modal + letterhead designer (prefix prp_)
scripts/gen_{cba,rfa,laa,laareq,po,pr,iar,lv,jev,ftla}_docx.js   Word layouts (the CAF uses gen_cba_docx.js,
                                     the FTLA request, the CFA and the MEMO gen_laareq_docx.js)
_shared/template/dv_form.pdf, dv_background.pdf, dv.pdf   DV fillable forms + background
```

**Certificate styles.** The CBA, the CAF and their regional versions are one
layout (`CbaPrintService::html()` / `gen_cba_docx.js`). How each looks is the
model's `style` — `CbaPrintService::STYLE` is the CBA's own look and each variant
changes only its keys via `CbaPrintService::style([...])`: `size`, `title_size`,
`title_bold`, `title_italic`, `date_italic`, `date_align`, `indent_pt`,
`line_height`, `name_italic`, `foot_size`, `foot_italic`, `foot_bold`
(`label` | `value` | `none`), `allocnum_bold`, `sig_layout` (`right` | `certified`).

Flow: page Print button → `prp_open(payload, {type})` → `POST /api/print/{doc}` →
`PrintService::print()` → the form's `model()` + letterhead → `html()` (preview,
and the PDF through Dompdf) or `scripts/gen_<form>_docx.js` (DOCX).

Form services call the shared helpers statically (`PrintService::money(...)`)
rather than extending a base class: services load alphabetically
(`app/api.php`), so `CbaPrintService.php` loads before `PrintService.php`.

### Adding a form

1. `app/services/XxxPrintService.php` — `model(array $p): array` (every printed
   word; returns at least `file_base`) and `html(array $m, string $media): string`
   (use `PrintService::headerHtml()`, `repeatingHeaderCss()`, `bodyOpen()` /
   `bodyClose()` for the letterhead). Department variants are options here. A
   form that shares another's layout calls that form's `html()` (as
   `CafPrintService` does with `CbaPrintService`).
2. One line in `PrintService::DOCS` (service, generator, paper, PDF font;
   `'orientation' => 'landscape'` for a landscape form) and — only when it uses
   the NHA letterhead — in `LetterheadLayoutService::DOCUMENTS` (has a footer
   line?). A form with its own printed title block stays out of `DOCUMENTS`.
3. `scripts/gen_xxx_docx.js` — only when no existing layout fits (the CAF reuses
   the CBA's).
4. The preview's `PRP_TYPES` (title, `/print/xxx`; header width in pt for a
   letterhead form, or `letterhead: false` for one with its own title block;
   `wide: true` opens a landscape form in the xl modal), and a section in this doc.

### Naming

- **Print service:** when the form's module already has a data service here,
  name it after that service, so the two sit side by side —
  `PurchaseOrderService` → `PurchaseOrderPrintService`, and the PR →
  `PurchaseRequestPrintService`. Forms NHA calls by their acronym, with no data
  service here, use the acronym in PascalCase: `CbaPrintService`,
  `CafPrintService`, `RfaPrintService`, `LaaPrintService`, `DvPrintService`,
  `LvPrintService`, `JevPrintService`, `IarPrintService`, `FtlaPrintService`.
- **`PrintService::DOCS` key / URL:** the form's short code — `CBA`, `PO`, `DV`
  → `POST /api/print/cba`, `/print/po`, `/print/dv`.
- **DOCX generator:** `scripts/gen_<code>_docx.js` in lower case (`gen_po_docx.js`),
  as in the other FIMS modules' `scripts/`.
- **Images:** lower-kebab file names under `_shared/images/letterhead/`.

**Header on every page (all forms):** the DOCX letterhead is a Word header,
so it repeats on every page. The PDF does the same: in print media the header
(and the footer line) sit directly in `<body>` as `position:fixed` elements,
which Dompdf repeats on every page, and the `@page` top margin reserves the
header's real height (`headerHeightPt()` / `repeatingHeaderCss()` /
`bodyOpen()` in `PrintService`) — page 1 looks the same, later pages
keep the letterhead. The on-screen preview is one continuous sheet.

**Long text (PDF):** Dompdf can't split a table row across pages (a row taller
than a page leaves a blank page and runs into the footer), so long text is
kept out of rows: the LAA description stays beside the amount block up to
`LAA_SIDE_BY_SIDE_MAX` (600) characters and flows below it when longer; RFA
particulars lines are plain blocks, the last one sharing a row with the amount
unless it is longer than `RFA_AMOUNT_ROW_MAX` (300) characters. Normal-length
text prints exactly as the template; the DOCX (Word splits rows) is unchanged.

**Long words:** a run with no spaces (a reference, a URL, test input) breaks at
the edge on every form, as the form's textarea wraps it — `PrintService::html()`
adds `word-wrap / overflow-wrap: break-word` to each form's style (Word already
breaks such words in the DOCX).

## CBA — Certificate of Budget Allocation

Status: **print form only** (2026-11-09). The CBA request workflow (create / save /
approve, reading `fims.budget_allocation`) is not built yet; the print takes its
data from a payload the caller sends. It is not yet wired into any page or menu.

Ported from the old FMD module (`FMD/scripts/gen_cba_docx.js` +
`gen_coe_cba_docx.js`, `_shared/FMD/budget-allocation-print/js/print-preview.js`),
rebuilt on this repo's components.

**Who may print it:** the Financial Management Department and administrators — and the same
goes for the **LAA** and the **CAF**. The user's `uac.users.rc_id` is
joined to `fims.responsibility_code` and its `rc_code` must be FMD's
(`GlobalService::CENTRAL_REVIEW_RC_CODE`, `35-074-0000000-032` — recognised by rc_code, not by
rc_id, whose format differs between datasets) — or the user is a superadmin (user level -1, the
built-in administrator included; `GlobalService::canPrintAllocationForm()`). The API enforces it —
`POST /print/cba`, `/print/laa`, `/print/caf` (`PrintPayloadService::FMD_ONLY_DOCS`),
`GET /print/payload/allocation/{id}` (for a CBA / LAA) and `GET /print/payload/caf/{id}` answer 403 for anyone else, so the preview, PDF and DOCX are
all closed — and those forms' Print / Print Preview buttons (and the row's **Print CAF**, which an FMD user only gets once the RFA has a CAF — a superadmin always gets it) are hidden for everyone else (the memo
request pages' row menu, the request details modal, and the memo form). The CFA, LAA release
request and the other forms are not restricted.

**The RFA is wider.** Besides FMD and administrators, it is printed by the **office that raised it** (the
originating office, `budget_allocation.requesting_rc_id`) and by the **Region above that office** — the same
scope the memo request list shows a user: their RC and every descendant (`GlobalService::getRcIdsInScope()`), so a
Region also prints its district offices' RFAs and a District only its own. `GlobalService::canPrintRfa()` decides:
`GET /print/payload/allocation/{id}` answers 403 (`PrintPayloadService::RFA_PRINT_DENIED`) when the RFA's requesting
office is outside the user's scope. `POST /print/rfa` renders a payload the caller supplies and names no record, so
it only requires that the user has an office (a user with no `rc_id` is refused, like everything here fails closed).
The RFA's **CAF** is not widened — it stays FMD / superadmin only.

## Pieces

| File | Role |
|---|---|
| `app/services/CbaPrintService.php` | `model()` holds all certificate wording; `html()` (preview + PDF) |
| `app/services/PrintService.php` | Pipeline: Dompdf PDF, DOCX via Node, letterhead, signatory lookup |
| `app/services/LetterheadLayoutService.php` | Letterhead layout (header items + footer text): built-in layout, validation, saved default (`fims.letterhead_layout`), conversion to header parts |
| `app/routes/print.php` | `POST /api/print/cba` (`format` = html / pdf / docx), `GET /api/print/resolve-signatory` |
| `app/routes/letterhead.php` | `GET / POST / DELETE /api/letterhead/{doc}` — editor data, save default, restore original |
| `scripts/gen_cba_docx.js` | Lays out the model as DOCX (`docx` npm package) |
| `app/pages/readone/print-preview-readone.php` | Preview modal: `prp_open(payload, { type })`, Download PDF / DOCX, Edit Letterhead designer |
| `_shared/images/letterhead/nha-letterhead-banner.png` | Built-in banner (printed when nothing is edited or saved) |
| `_shared/images/letterhead/{nha-logo,pambansang-pabahay,bagong-pilipinas}.png` | Built-in header items (cut from the banner) — asset keys `logo` / `brand` / `seal` in layouts |
| `_shared/DocumentBranding.php`, `_shared/docx-branding.js` | Shared letterhead composer — extended (additively) so callers can pass header parts directly; DOCX title text now scales with the header width like the HTML side |
| `_assets/sql/01 - fims/01 - table/16 - fims_letterhead_layout.sql` | Table for the saved default header |

One model renders all three outputs, so the preview, PDF and DOCX always match.

## Payload (all optional)

`allocation_number`, `document_type` (`CO` default / `COE`), `project_description`,
`requested_amount`, `allocated_amount`, `fiscal_year_label` (or `fiscal_year`),
`fund_source_name`, `program_of_cob`, `category_name`, `purpose` (free text — the Memo
Request form's Purpose pick, e.g. "Bidding Purpose"; matched case-insensitively on the
word "bidding", not an exact string, so blank/missing defaults to not-bidding),
`date` (default today, "F d, Y"), `approved_by_name` ("NAME" or "NAME — Title"),
`letterhead` (`{items, footer_text}` — this print's letterhead, see below).

## Rules carried over from FMD

- Amount printed = `requested_amount`, else `allocated_amount`; a "Cash Requirement"
  phrase is added whenever `allocated_amount` > 0.
- **CO**: bold title; validity says "for bidding purposes" when `purpose` contains the
  word "bidding", else "for whatever legal purpose it may serve";
  "Sources of Fund" drops the trailing "(CODE)" and appends "(Program of COB)";
  "Program: <category>" only when there is a Cash Requirement; two reminders.
- **COE**: plain title, first-line indent, "for whatever legal purpose it may serve",
  fund source printed as sent, one reminder.
- Signatory: `approved_by_name`, else the first user (lowest `user_id`) holding the
  `uac.user_levels` role **FMD Department Manager** — printed as **first and last name
  only** (no middle initial / suffix) over "Department Manager / Financial Management
  Department" — else the old FMD default name.

### Regional CBA (`issuing_office: 'REGIONAL'`)

From the old REGIONAL `gen_cba_docx.js` / `BudgetAllocationPdfService::buildCbaHtml()`
(`CbaPrintService::regionalModel()`):

- One italic paragraph: "This is to certify that **budgetary
  requirement** necessary to cover the <description> in the amount of **<One
  Thousand Pesos> (P<amount>)** **is** provided for in the Approved
  Corporate Operating Budget for CY <year>." (no year → "… Operating Budget.")
  The amount — in words and figure — is **bold** (as on the main-office CBA).
  Centavos are written only when there are some ("One Thousand and 50/100 Pesos");
  a whole-peso total reads "One Thousand Pesos", with no "and 00/100".
- Validity: "for bidding purposes" when `purpose` contains the word "bidding", else
  "for whatever legal purpose it may serve" — same rule as the main-office CO, above —
  "and valid up to December 31, <year>." (no "only").
- Signatory from the payload — `signatory_name` (or `approved_by_name`),
  `signatory_title`, `signatory_office` — name bold italic, title and office
  italic. When the payload names nobody (name, title and office all blank — which is
  what the memo form's Print Preview and `PrintPayloadService` send), it is signed by
  the **FMD Department Manager** exactly like the main-office CBA: first and last name
  of the `uac.user_levels` role holder over "Department Manager / Financial Management
  Department". A signatory that IS sent is printed as sent.
- Footnote: the CBA number (**bold**) and "**Source of Funds:** <fund> (<program>)"
  (label bold, fund plain), italic, as on the main-office CBA. The request's
  `program_name` prints in parens right after the fund ("NG Subsidy (RESETTLEMENT)") —
  the regional counterpart of the main-office CO's "(Program of COB)" suffix; it is
  left out when no program is sent. No separate "Program:" line. Below it, the CO's
  two **Reminders** (the MOA / null-and-void one and the RFA one —
  `CbaPrintService::REMINDER_MOA` / `REMINDER_RFA`, shared with the main-office CBA).
- 12pt at 1.5 lines, title 15pt bold, paragraphs indented 1in.
- Payload: `allocation_number` (or `cba_no`), `date`, `project_description` (or
  `description`), `amount` (else `allocated_amount` / `requested_amount` — the
  regional order), `fiscal_year_label` (or `fiscal_year`), `fund_source_name` (or
  `source_of_funds`), `program_name`, the signatory fields above. Preview title
  "… (Regional)".

## Letterhead

### Where a print's letterhead comes from

1. **Edited in the preview** (payload `letterhead`) — that printout only.
2. **Saved default** for the document (`fims.letterhead_layout`, "Save as default header").
3. **Built-in**: the NHA banner (`letterhead/nha-letterhead-banner.png`, or UAC Header
   Management once that is set up in this repo) + the default footer text.

Only the forms listed in `LetterheadLayoutService::DOCUMENTS` have a letterhead
(CBA, RFA, LAA, CAF, CFA, Memo Request, LAA release request, PR, FTLA, FTLA request). The forms with their own printed
title block — **PO, IAR, LV, JEV** — print **no header and no footer**, and it
can't be edited: `PrintService::model()` sets them empty whatever the payload or a
saved default says, `/api/letterhead/{doc}` answers 404 for them, and the preview
hides Edit Letterhead (`PRP_TYPES … letterhead: false`). The DV (an official PDF
form) has none either. A new form with its own title block: leave it out of
`DOCUMENTS` and set `letterhead: false` in `PRP_TYPES`.

### Header designer (Edit Letterhead, in the preview)

The header is **freely placed items**, each an **image** or a **title**, set anywhere on the header area. All sizes and positions are in **units**: px on a 630 px wide letterhead. The header area is 630 × 150 units, and each printout scales it to its own header width (CBA 468 pt, RFA 540 pt, LAA 480 pt).

- **+ Add image** (PNG) / **+ Add title** adds a new item centred at the top. **✕** removes an item. Up to 8 items.
- **Drag in the preview's header** (while the designer is open):
  - Drag an item **anywhere**. It snaps (red guide lines) to the page centre, to the edges, and to the other items' edges and middles. Hold **Alt** to place it freely.
  - The header grows or shrinks live with its lowest item.
  - Click an item to select it; its settings row is highlighted.
  - The selected item has a **corner handle**. On an image it scales the image (proportions kept). On a title it changes the box width; font sizes are set in the list.
  - **Arrow keys** nudge the selected item 1 unit, or 10 with Shift.
  - Outlines, handles, guides and the hint exist only on screen (`prp_hdrDecorate()`). The PDF and DOCX are rendered by the server and never have them.
- **Drop an image file from the computer onto the header**:
  - On the middle of an image item: it replaces that image (green outline).
  - Anywhere else on the header: it is added, centred where it was dropped (green dot).
  - Designer closed: the designer opens and the image is added at the top.
  - Dropped on the designer panel: added at the top.
  - Anywhere else in the preview, the drop is ignored (the browser never opens the file).
- Any image the browser can open (PNG, JPG, WebP, GIF…) works, whether dropped, added with **+ Add image**, or swapped with **Replace…**. The browser converts it to PNG and scales large photos down (max 2400 × 1000 px) to stay under 2 MB (`prp_imageFromFile()`). The server still accepts only PNG.
- **In the item list:**
  - **X / Y**: the item's top-left corner.
  - **↔**: centres the item across the page.
  - Image **Size**: its height (10–150).
  - Title fields: line 1 / line 2 text (max 80 characters each), line sizes, bold for line 1, box **Width**, and text **alignment** inside the box. Title lines never wrap.
  - Drag the **⠿** grip to change the drawing order. Lower rows are drawn on top.
- **Real-time:** every change updates the preview's header and footer instantly in the browser (`prp_lhPatch()` mirrors `toParts()` + `composeHeaderHtml()`). About 0.9 s after the last change, a quiet server render confirms it in place. There is no "Loading…" and the scroll position is kept. The preview iframe is `sandbox="allow-same-origin"` (no scripts), so the designer can patch it.
- **Footer** text line (max 300 characters), with **Use default**.

Edits apply to that printout only. **Closing the preview or the tab drops them**: `prp_open()` always starts from the saved default, or the built-in layout if there is none. **Reset to default** returns to that starting point while the preview is open.

**Save as default header** / **Restore original** are only for System Administrator (`-1`) and FMD Department Manager (`4`) (`LetterheadLayoutService::SAVER_LEVELS`; the API checks too).
- Save stores the current design (items + footer) as the default for everyone's prints.
- Restore deletes it so the built-in letterhead is used again (click twice to confirm).

The built-in layout is the NHA banner as items: NHA logo, the title "NATIONAL HOUSING AUTHORITY" / "Build Better and More Housing" (Arial 16 / 9, line 1 bold), Pambansang Pabahay, and Bagong Pilipinas. It is placed by `LetterheadLayoutService::fromRow()` so it looks exactly like the banner.

**Older layouts.** A saved default from before free placement is a row with `width_pct` / `align` columns. It is converted to positions on load (`fromRow()`) and looks the same.

**Rendering** reuses the shared composers:
- **HTML/PDF:** `DocumentBranding::composeHeaderHtml()` places every item absolutely in a box as tall as the lowest item.
- **DOCX:** `docx-branding.buildHeaderChildren({parts, origin})` builds:
  - a first paragraph exactly that tall;
  - images floating in front of the text;
  - titles as text frames.

  Everything is positioned from the page edge. `origin` = the generator's left margin and header distance, in twips.

An empty item list prints no header.

### Layout JSON (payload `letterhead`, table column `layout`)

```json
{ "items": [
    { "type": "image", "asset": "logo", "x": 14.8, "y": 4.5, "height": 57 },
    { "type": "image", "src": "data:image/png;base64,…", "x": 500, "y": 0, "height": 55 },
    { "type": "title", "line1": "…", "line2": "…", "size1": 16, "size2": 9, "bold1": true,
      "x": 91.2, "y": 18.6, "width": 315.3, "align": "center" } ],
  "footer_text": "…" }
```

- `asset` = a built-in image (`logo` / `brand` / `seal`); `src` = an uploaded PNG.
- Items are drawn in list order, so later items sit on top.
- Validated server-side: PNG only, ≤ 2 MB each, ≤ 5 MB total, ≤ 8 items. Positions are clamped to the header area.

### Setup

Saving needs the table: run
`_assets/sql/01 - fims/01 - table/16 - fims_letterhead_layout.sql` (`npm run sql`).
Without it, printing and per-print edits work; Save returns a message saying so.

## RFA — Request for Fund Allotment

Ported from the old FMD `gen_rfa_docx.js` / `print-preview.js` `buildRfaHtml()`.

| | |
|---|---|
| Endpoint | `POST /api/print/rfa` (`format` = html / pdf / docx) |
| Model / HTML | `RfaPrintService::model()` / `html()` |
| DOCX | `scripts/gen_rfa_docx.js` |
| Preview | `prp_open(payload, { type: 'RFA' })` |
| Paper | Legal (8.5" × 14"), 0.5" sides, Arial 11pt; header 540pt (DOCX 720 px) |
| Letterhead | Same designer, saved default under `RFA`; **no footer** (`LetterheadLayoutService::DOCUMENTS`) |
| File name | `RFA-<number>` (no double prefix when the number already starts with RFA) |

**Form variant** (`RFA_VARIANTS`): `form_variant` (1a 1a2 1b 2a 2b 2c 2d), else
by the requesting office's `uac.departments.department_type` (payload
`requesting_department_type`, or looked up from `requesting_department_id` /
`requesting_region_id`): **MAIN → 1a STAFF form** (filled out by FMD, Part I
signed "(Group/ Department Manager)", Part II by the Financial Management
Department); anything else → **2a REGIONAL OFFICE form** (filled out by
Regional Offices, "(Regional/ /District Manager)", Part II by the Finance Unit).
`filled_out_by` / `rfa_type` override the variant.

**Content:** Part I — RFA No., type line, "allotment to be made in favor of"
(`payee_name`, trailing "(CODE)" dropped), date, description lines
(`particulars`, amount on the last line), Certified Correct signatory
(`cert_correct_name/_title/_office`). Part II — A. Program/Project Reference
(a–g, worked out by `RfaPrintService::model()` from the COB lines the RFA draws on —
the payload's `cob_line_item_ids`, any number — read through
`CobService::figuresForLines()`: the COB's current balance (Remaining Balance), its
Account Payable and its Disbursement, **summed over every COB line**:
**a** = COB balance + Account Payable, **b** = RFA amount + Account Payable,
**c** = a − b, **d** = not filled up (blank), e = `payments_outstanding`,
f = `this_request` (= amount), **g** = total disbursement of the COB / SARO for the
year; `program_source_name` prints on the a row (the Program Source of the RFA's
first COB line — falls back to `project_name` for an older payload without it).
With no COB line to read, a, b, c and g
print blank; a negative c prints with its minus sign), B. Allotment Reference
(**h** and **j** = the RFA amount, `adjustment_additive/_deductive` for i),
C. Funding Source (`funding_source`: subsidy,
equity, corporate_receipts checkboxes; SARO / OR no. + date; agency name — the **SARO no. and date** are the SARO picked on the RFA form
(`budget_allocation.fund_tracking_id`: the SARO's number and its date, written like the RFA's own date, `August 05, 2026`; blank when none is picked — a saved RFA
reads it in `PrintPayloadService`, the form's Print Preview from the field — and they print for FMD users / superadmins only, see below; the OR lines are always blank),
Certified Funds Available (`certified_funds_name`, title default "Chief
Corporate Accountant"), Recommending Approval / Approved. Amounts print in
14-character underlined slots; blanks print as underscores.

**Part II's amounts, the SARO No. / Date and the Finance Unit Head's name are printed for FMD users only.** The Part II template — its
headings, the a–j labels, C. Funding Source (its "No.:" / "Date:" lines), Certified Funds Available — prints on every
copy, but the amounts in it (**a–g, h, i, j**) and the **SARO No. and Date** (FMD assigns the SARO) are the Finance Unit's, so the copy the **originating
office** prints (and a Region's print of a district's RFA) has every Part II amount slot **blank** and the SARO "No.: ______" / "Date: ______" lines blank
(`P______`); Part I's AMOUNT is always there. Only an FMD user (`GlobalService::canPrintAllocationForm()`:
the FMD's `rc_code`, or a superadmin) gets them filled in. `POST /print/rfa` decides it from the
logged-in user and writes `show_part2_amounts` into the payload over anything the client sent, so it
cannot be asked for; `RfaPrintService::model()` carries it (default **false** — a caller that does not
set it prints the slots blank, and the COB is not read) and the preview, PDF (`html()`) and DOCX
(`gen_rfa_docx.js`) all take their text from the same model. The same flag also decides the **Finance
Unit Head's name** under RECOMMENDING APPROVAL (the FMD Department Manager, auto-assigned): FMD users and
superadmins get it; on the originating office's / Region's copy the name is blank (`____________________`,
and not even looked up) while the "(Finance Unit Head)" label stays. The APPROVED name and Part I's
Certified Correct signatory are not affected.

**FMD's two RFA prints — Full RFA, and "Part II only".** The originating office prints its RFA (Part II blank) and sends the
sheet to FMD; FMD fills Part II **onto that printed sheet**, so for an FMD user / superadmin the RFA has a second print that
shows nothing but FMD's own entries, in the exact spots the template has them: the Part II **amounts** (a–g, h, i, j), the
**SARO No. and Date** (at the start of their blank lines) and the name under RECOMMENDING APPROVAL (the FMD Department Manager,
auto-assigned as always). Everything else — Part I, every label and rule, Certified Funds Available, APPROVED, the letterhead — is **laid out but
unprinted**: white in the PDF / DOCX (Dompdf cannot show a child of a `visibility:hidden` parent, so the template is white and
the values black), light grey on the on-screen preview with the values highlighted and a banner saying so (the banner and the
grey are screen-only). Because the whole form still flows exactly as the full print, each value lands where the originating
copy has its blank slot (values are right-aligned to the slot's end; the "P" prefix is template, not repeated). The RFA No. spot
is always the blank placeholder in this print (the originating's copy was printed before approval — a longer number must not be
able to wrap the line and shift everything below it). File name `RFA-…_PART-II`.
`payload.part2_only` switches it (`RfaPrintService::model()` → `'part2_only'`, rendered by `html()` and
`scripts/gen_rfa_docx.js`). It is FMD's own part, so it follows the same rule as the amounts: `POST /print/rfa` honours it
for an FMD user or a superadmin only and **forces it false** for everyone else, whatever the client sent, and the model
ignores it without `show_part2_amounts`. **The Print buttons are not split** — the requests list's row **Print**, the request
details modal's **Print RFA** (and the RFA form's Print Preview button) are ONE item for everybody; an FMD user / superadmin
chooses inside the preview: the preview modal (`readone/print-preview-readone.php`, `prp_open(payload, { type: 'RFA',
partTwoChoice: true })`) carries a **Full RFA | Part II only** switch above the preview, always opening on Full RFA, that
re-renders it (PDF / DOCX follow the switch; "Edit Letterhead" is hidden on Part II only — it prints no letterhead). The DOCX keeps the letterhead's
boxes as a transparent image of the same size, so the body starts where it does in the full DOCX; alignment between a
**DOCX** and a **PDF** print is not exact (they were never the same layout) — use the same format as the originating copy.

**DOCX needs the `docx` npm package.** The DOCX download of every form runs `node scripts/gen_*_docx.js`, which
`require('docx')`. It is declared in the root `package.json` (v9) but `node_modules/` is not in git, so a checkout
that never ran `docker compose exec php npm install` answers a DOCX download with "DOCX generation failed" and
`PrintService: gen_<form>_docx.js exited 1: Cannot find module 'docx'` in `log/log-<date>.log` (PDF and the preview are
unaffected). Declared 2026-12-03 — before that nothing in the repo (`package.json`, the lockfile, the Dockerfile) said
the package was needed.

**The RFA No. prints only once the RFA is Approved.** The number is generated by the server at the
RFA's final approval (`BudgetAllocationService::process()`), so until then the "REQUEST FOR FUND
ALLOTMENT NO." spot is **blank** (`____________`, the file is named `RFA-DRAFT`) — whatever number the
browser made up for its preview is not used. `POST /print/rfa` decides it for every user (FMD
included): it ignores the payload's `allocation_number` / `rfa_no` and sets both from the saved record
named by the payload's `allocation_id` (`BudgetAllocationService::printableRfaNumber()`: only a live
`RFA` row whose status is **Approved**, with the number it holds), and only if that user may print
that RFA (`GlobalService::canPrintRfa()` against the record's requesting office). No `allocation_id`
(a request not saved yet), an RFA that is not Approved, a deleted row, another office's RFA or a failed
lookup all print the blank slot. A saved RFA printed from the list carries `allocation_id` in its
`GET /print/payload/allocation/{id}` payload; the memo form's Print Preview sends the id of the record
it is editing and no number. The form's number card (edit mode) is blank for an RFA that is not
Approved yet, for the same reason.

**Signatories** (kept as on the old FMD form — confirmed 2026-11-09): RECOMMENDING APPROVAL prints
`recommending_name`, else the current **FMD Department Manager**; APPROVED
prints `approved_name`, else a blank line. (Labels "(Finance Unit Head)" /
"(Regional Manager)" are fixed by the form.)

**Regional RFA** (`issuing_office: 'REGIONAL'`, old REGIONAL `gen_rfa_docx.js`):
"RFA Form No. <variant>" (e.g. "RFA Form No. 2a") bold at the top right; a bold
"Request for Fund Allotment" line under DESCRIPTION/NATURE OF REQUEST; the
particulars print bold, the first line prefixed "Re:". RECOMMENDING APPROVAL
(over "(Finance Unit Head)") prints `recommending_name`, else the current FMD
Department Manager — the same as the FMD form, and as the regional CBA is signed
by the FMD Department Manager when nobody is named. Everything else as the FMD
form (pick the regional `form_variant`, 2a–2d).

In the PDF, ₱ ☐ ☒ ● use DejaVu Sans (not in Helvetica).

## LAA — Letter of Advice of Allotment (CO and COE)

Ported from the old FMD `gen_laa_docx.js` / `print-preview.js` `buildCoLaaHtml()`
("LAA - Corporate Receipts Source of Fund" template). The **COE** LAA (old
`gen_coe_laa_docx.js`) is the same letter and layout, printed with
`document_type: 'COE'` — see "COE LAA" below.

| | |
|---|---|
| Endpoint | `POST /api/print/laa` (`format` = html / pdf / docx) |
| Model / HTML | `LaaPrintService::model()` / `html()` |
| DOCX | `scripts/gen_laa_docx.js` |
| Preview | `prp_open(payload, { type: 'LAA' })` |
| Paper | A4, 0.8" margins (480pt text width); Arial — date / title 12pt, body 11.5pt, details sheet 10pt, footer 9pt |
| Letterhead | Same designer, saved default under `LAA`; has a footer line (designer footer text) |
| File name | `LAA-<number>` (spaces → `_`; no double prefix) |

**Content:** date set in at 5" (`date`: `Y-m-d` → "March 4, 2026", other text
as given, blank → today); title "LETTER OF ADVICE OF ALLOTMENT No. **<number>
(<office without its code>) CY <year>**" (year = the 4-digit year in
`fiscal_year_label`, else a 4-digit `fiscal_year`); addressee (`to_name`, else
the office; `to_title`; `to_org` "National Housing Authority"; `to_address`
"Elliptical Rd., Diliman, Quezon City"); `greeting` "Dear Sir/Madam:"; intro
naming the source of fund; **details sheet** — "To transfer obligation partially
made to" + "<office> to cover the <description>", **P <amount>** double
underlined, "** AMOUNT IN WORDS **", Source of Fund, "Certified as to
Availability of Allotment:" signatory, bottom-left "Source of Fund: <fund>" /
`program_of_cob`; closing; "Very truly yours," + closing signatory.

**Data:** office = `office_name`, else `uac.departments.department_name` of
`requesting_department_id` / `requesting_region_id`; amount = `amount`, else
`allocated_amount` / `requested_amount`; fund = `fund_source_name` without
"(CODE)", default "Corporate Receipts".

**Signatories:** certifier = `cert_name`, else the current **FMD Department
Manager** (title "Department Manager", "Financial Management Department");
closing = `close_name`, else the current **FSG Group Manager** (this repo's
role; old code used "Group Manager", tried as a fallback), else the old FMD
default name (title "Group Manager", "Financial Services Group").

HTML note: the details sheet is built from simple fixed-width tables (no row
spans) because Dompdf mis-sizes the template's merged grid; the DOCX keeps the
template's exact merged grid (columns A–H, 9602 twips).

### COE LAA (`document_type: 'COE'`)

Same endpoint, model, HTML, generator, paper, letterhead (saved default `LAA`)
and signatories as the CO LAA. Preview title "… (COE)"; file name `COE-LAA-<number>`.
What differs (old `gen_coe_laa_docx.js`):

- **Addressee** — the Regional Manager by name: `to_name` (bold, e.g.
  "ENGR. JOVITA G. PANOPIO"), `to_title` "Regional Manager", `to_org` "National
  Housing Authority", `to_address` "Elliptical Road, Diliman, Q.C.".
- **Greeting** — `greeting`, else built from `to_name`'s title + surname
  ("Dear Engr. Panopio,"; Engr. / Atty. / Ar. / Arch. / Dr. / Mr. / Ms. / Mrs.),
  else "Dear Sir/Madam:".
- **Details sheet** — no label line; one sentence "To transfer obligation made
  to <office without its code> to cover the payment for the <description>"
  (no "partially").
- **Amount in words** — "** … PESOS & 4/100 **" (centavos only when not zero).
- **No** bottom-left "Source of Fund: … / <program>" notes.

`to_name` is not on the allocation record and isn't resolved automatically
(a "Regional Manager" role holder can't be tied to the requesting region yet) —
the caller passes it when the form is wired in; without it the letter prints
title / org / address and "Dear Sir/Madam:".

## CAF — Certificate as to Availability of Funds

Ported from the old FMD `gen_caf_docx.js` / `print-preview.js` `buildCafHtml()`
("CAF_if_for_LGU" template). A one-page certificate with the CBA's layout, so it
**reuses the CBA renderers**: `CafPrintService::model()` sets `kind: 'CAF'`, and `CafPrintService::html()` (= `CbaPrintService::html()`) /
`scripts/gen_cba_docx.js` switch to the CAF styles.

| | |
|---|---|
| Endpoint | `POST /api/print/caf` (`format` = html / pdf / docx) |
| Model / HTML | `CafPrintService::model()` / `html()` (the CBA layout, kind CAF) |
| DOCX | `scripts/gen_cba_docx.js` (kind CAF) |
| Preview | `prp_open(payload, { type: 'CAF' })` |
| Paper | A4, 1in margins; Times New Roman 12pt, title 14pt |
| Letterhead | Same designer, saved default under `CAF`; has a footer line |
| File name | `CAF-<caf number>` (no double prefix; blank → `CAF-DRAFT`) |

**Layout — the CAF template** (`CAF-2641-87-01.docx`, signed by the Department Manager; `CafPrintService::templateStyle()`, used by
**every** CAF, main office or regional): two empty lines, then the date (upright, centred over the right-hand part of the page — a 4in
left indent, first line a further 0.5in in), an empty line, the title "*CERTIFICATE AS TO AVAILABILITY OF FUNDS*" (14pt bold italic),
an empty line, then one italic, **left-aligned** certify paragraph at 1.5 lines with a 0.5in first-line indent:

> This is to certify that the amount of **<WORDS & nn/100 PESOS> (<amount>)**
> necessary to cover <purpose> to be released to **<payee> <payee_title>**, with
> principal office at <address> is available from <fund> per RFA# <rfa>.

(payee / title / address parts only when given; no fund → "the appropriate fund
source"; the purpose is printed **as typed** — no "the" is added, and a blank purpose leaves the phrase out; ordinals in the purpose —
"1st", "2nd" — get a superscript suffix); signatory centred in the right half (name bold italic); footnote "**RFA# <rfa>**"
and "Source of Fund: **<fund>**" (italic, 12pt). No validity paragraph, no reminders, and no CAF number on the page.

**Data:** `caf_number`, `allocation_number` (or `rfa_number`, the linked RFA),
`caf_amount` (or `amount`), `purpose`, `payee_name`, `payee_title`,
`payee_office_address`, `fund_source_name`, `date`, `approved_by_name`. The fund is printed **as given, code included**
("NG Support - GAA (NG-GAA)"); a trailing code like " (CR)" / " (GSD)" is dropped only from the main-office payee name.

**Signatory:** `approved_by_name`, else the current **FMD Department Manager**
(same as the CBA). The old CAF's placeholder name (used only when nobody holds
the role) differed from the CBA's; the CBA's default is used for both.

### Regional CAF (`issuing_office: 'REGIONAL'`)

From the old REGIONAL `gen_caf_docx.js` / `cafServices::buildPrintPayload()`. A Regional / District requesting office uses **the same
template layout as every CAF** (above) — it no longer has a layout of its own (it used to print the date top-left, a justified
paragraph and a "Certified:" block with a blank name and no `RFA#` / `Source of Fund` lines). What is regional is the **payee wording**
(the payee in capitals), chosen by `body_variant`. The signatory is the Department Manager unless the payload names `certified_name`
(then that name, `certified_title` — default "Chief Corporate Accountant A" — and `certified_office` are printed in the same block).

| `body_variant` | Wording |
|---|---|
| `entered_into_with` (default) | "… necessary to cover <purpose> entered into with **<PAYEE>** with principal office at <address> is available from <fund> per RFA# <no>." |
| `in_favor_of` (e.g. EHAP) | "… in favor of **<PAYEE>** necessary to cover <purpose> is available from <fund> per RFA# <no>." |
| `in_favor_of_petty` | "… in favor of **<PAYEE>**, <purpose> is available from <fund>." — title "… AVAILABILITY OF **FUND**" |

`ref_type: 'LAA'` prints "LAA#" instead of "RFA#" (in the sentence and in the footnote). The old module guessed the
variant (and the payee) from the purpose text; here the caller sends
`body_variant`.

Payload: `caf_number`, `date`, `caf_amount` (or `amount`), `purpose` (or
`description`), `payee_name`, `payee_office_address`, `fund_source_name` (printed
as given, e.g. "Corporate Receipts (CR)"), `allocation_number` (or `rfa_number` /
`laa_number`), `ref_type`, `certified_name`, `certified_title` (default "Chief
Corporate Accountant A"), `certified_office`, `body_variant`.

## Printing a saved record — memo request (CBA / RFA / LAA) and CAF

The Memo Request list prints a **saved** request or CAF without opening a form: **Actions → Print** (every row, on the CBA / RFA
/ LAA tabs), **Actions → Print CAF** (RFA tab), and the **Print** button of the request details modal — one button: it prints the
request, or, for an RFA that has a CAF, opens a menu to choose **Print RFA** or **Print CAF** (one entry per CAF when there are
several). The API builds the payload from the record (`PrintPayloadService`); the page then opens the usual
preview — the same `prp_open(payload, { type })` the memo form's Print Preview uses.

| Endpoint | Answers |
|---|---|
| `GET /api/print/payload/allocation/{id}` | a memo request → `{ success, doc: 'CBA' \| 'RFA' \| 'LAA', payload }` — its `allocation_type` picks the form; any other type → 400 |
| `GET /api/print/payload/caf/{id}` | a CAF → `{ success, doc: 'CAF', payload }` |

**Memo request** (`allocationPayload()`) — the fields `printCBA()` sends for the same request, from the saved record: allocation
number, fiscal year, document type, category (name looked up from `category_id`), Program / Sub-Program / Project, description
(`project_description`; `particulars` for the RFA, `description` for the LAA), requested amount (the sum of the lines'
`requested_amount`), allocated amount (the sum of `allocated_amount` — the CO CBA's "Cash Requirement"), bidding, remarks, fund
source (the first line's Type of Fund) and the created date (the LAA writes its day without the leading zero). RFA / LAA add their
own fields as in `printCBA()`; the signatories are blank (the FMD Department Manager is filled in by the print service). The
**requesting office's `office_type`** decides the variant: Regional / District → `issuing_office: 'REGIONAL'` (the RFA also gets
`requesting_department_type`, MAIN → the STAFF form).

- The **allocation number** is given at the **Budget Officer's step** — `BudgetAllocationService::reserveAllocationNumber()`,
  called by the Process modal as it opens (`POST /budget_allocation/reserve_number/{id}`) — and the request keeps it from then
  on, so everything printed from that step onwards carries the real number. A request still with its requesting office has none
  and prints that spot blank (the memo form shows a provisional number only while a CBA/LAA is being filled in; an RFA is never
  given a made-up one). The final approval only still numbers a request that somehow reached it without a number.
- A CBA also sends `amount` (the requested amount, else the allocated). The regional CBA reads its one amount as
  `amount ?? allocated_amount ?? requested_amount`, and `??` takes an *empty* `allocated_amount` (`''` — a CBA has no cash
  requirement) over the requested one, so without `amount` it prints **P0.00**. The main-office CBA never reads `amount`.
  *(The memo form's own Print Preview sends no `amount` for a CBA, so a regional CBA printed from the form has the same P0.00 —
  not changed here.)*

**CAF** (`cafPayload()`) — `caf_number` (the RFA's number), `allocation_number` (the RFA's: "per RFA# …"), `caf_amount` (the sum of
the lines' `caf_amount`), `purpose` (the RFA's description), `fund_source_name` (the first line's Type of Fund), `date` (the day the
CAF was created, `Y-m-d`), `payee_name` / `payee_office_address` (the RFA's vendor and its address). An RFA of a Regional / District
office prints the regional CAF: `body_variant` `entered_into_with` with the vendor, or `in_favor_of` the requesting office when the
RFA has no vendor. A CAF whose RFA is gone still prints, from its own lines.

## LAA release request — regional memorandum

The region's memorandum asking FMD to release an LAA (old REGIONAL
`gen_laa_docx.js`, which the REGIONAL module called its "LAA"). A different
document from the LAA, so its own form.

| | |
|---|---|
| Endpoint | `POST /api/print/laareq` (`format` = html / pdf / docx) |
| Model / HTML | `LaaRequestPrintService::model()` / `html()` |
| DOCX | `scripts/gen_laareq_docx.js` |
| Preview | `prp_open(payload, { type: 'LAAREQ' })` |
| Paper | Letter, 1in sides; Arial 11pt |
| Letterhead | Same designer, saved default under `LAAREQ`; no footer line |
| File name | `LAA-REQUEST-<laa number>` (or `LAA-REQUEST`) |

**Content:** date; **MEMORANDUM**; rows **FOR** / **THRU** (name bold, title
below — each only with a name) and **SUBJECT** (bold, default "Request for the
Release of Letter of Advice of Allotment (LAA)"); a rule; "May we respectfully
request for the release of Letter of Advice of Allotment (LAA) for the proposed
budget for <description> amounting to **<Words> (Php <amount>)**."; "For your
consideration and appropriate action please."; "Thank you."; signatory (name
bold, title).

Payload: `date`, `for_name` / `for_title`, `thru_name` / `thru_title`,
`subject`, `description` (or `project_description`), `amount`, `sig_name` /
`sig_title` / `sig_office`, `laa_number` (file name only).

Small fixes against the old text: a space in "Allotment (LAA)" (the old form
had "Allotment(LAA)" and "WORDS(Php …)"), and a period after the amount.

**Shared memo layout.** `html()` and `gen_laareq_docx.js` print any memo model:
`date`, `rows` (FOR / THRU — `LaaRequestPrintService::memoRows()`), `subject`,
`paragraphs` (justified, each a list of `{text, bold}` runs), `closing` (the
last plain line), `signatory` {`name`, `title`, `office`}. The **FTLA request**
(`FtlaRequestPrintService`) builds that model and prints through it. Optional
parts (the **CFA** uses them; the LAA / FTLA requests print byte-identical
without them): `paper` 'A4', `letterhead_first_page_only`, a `{ list: [[label,
value], …] }` paragraph, `certification` (lines of runs on the right),
`signature_rows` [{ `label`, `signers`: [{ `name`, `title_lines` }] }], an empty
`closing`, `brand_document`, and `pdf_running_header` (PrintService). The
**Memo Request** (`MemoRequestPrintService`) adds: `{ block: 'item' }` paragraphs
(hanging-indent "I." / "a." / "1." items, a right `aside` column, continuations),
`{ block: 'table' }` paragraphs (bordered; header, group and total rows), a run's
`underline`, a signature row's `center`, and the running header's `page_first` /
`italic` — the others still print byte-identical (checked: LAAREQ, FTLAREQ, CFA
HTML + DOCX XML unchanged).

## PO — Purchase Order

One form merged from the old REGIONAL `gen_po_docx.js` and the GSD / REGIONAL
`BudgetAllocationPdfService::buildPoHtml()` (the same form; FMD and GLOBAL only
printed the screen). Prints straight from a saved PO in this repo
(`fims.purchase_orders` + items).

| | |
|---|---|
| Endpoint | `POST /api/print/po` (`format` = html / pdf / docx) |
| Model / HTML | `PurchaseOrderPrintService::model()` / `html()` |
| DOCX | `scripts/gen_po_docx.js` |
| Preview | `prp_open({ po_id }, { type: 'PO' })` |
| Paper | Legal, 0.55in sides; Times New Roman 9pt, everything in one outlined box |
| Letterhead | **None** — the form's own title block (NHA logo, as GSD's); not editable, no footer line |
| File name | `PO-<number>` (no double prefix; blank → `PO-DRAFT`) |

**Data:** `po_id` (or `id`) loads the saved PO through
`PurchaseOrderService::fetchById()` — number, date, supplier name / address / TIN,
delivery place / date / terms, payment terms, items, total, particulars (as the
Purpose). Any payload field also sent **overrides** the saved value; without
`po_id` the payload alone is printed. Not stored on a PO here, so payload only:
`mode_of_procurement`, `requisitioners`, `references` (or `pr_number` → "Refer to
P.R. No. …"), `warranty`, the signatories, `prepared_by_initials`,
`funds_available`, `alobs_no` (or `allocation_number`), `alobs_amount`, `alobs_adj`.

**Content:** title block "PURCHASE ORDER / NATIONAL HOUSING AUTHORITY / Agency";
Supplier / Address / TIN | P.O. No. / Date / Mode of Procurement; "Gentlemen: Please
furnish this Office …"; Place / Date of Delivery | Delivery / Payment Term; items
(Item No., Unit, Description, Quantity, Unit Cost, Amount — at least 4 rows, as
GSD's); TOTAL LOT PRICE; X-X-X-X-X-X-X-X-X-X; Purpose / Requisitioners / References /
Warranty (each only when set); Total Amount in Words; the penalty clause (1/10 of
1% per day of delay); Conforme (supplier signature, DATE) | approving officer
(default title "Chairperson, CBAC") and General Manager; prepared-by initials;
Funds Available (certified by — default the current **FMD Department Manager**,
title "Manager, FMD") | ALOBS No. / Amount / Adj. Blank boxes print as lines to
fill in by hand, as on the old forms.

## PR — Purchase Requisition

One form merged from the old REGIONAL `gen_pr_docx.js` and the GSD / REGIONAL
`PurchaseRequestPdfService` (identical apart from comments; FMD and GLOBAL only
printed the screen). No PR module in this repo yet, so it prints from the
payload.

| | |
|---|---|
| Endpoint | `POST /api/print/pr` (`format` = html / pdf / docx) |
| Model / HTML | `PurchaseRequestPrintService::model()` / `html()` |
| DOCX | `scripts/gen_pr_docx.js` |
| Preview | `prp_open(payload, { type: 'PR' })` |
| Paper | Legal, 0.55in sides; Times New Roman 9pt |
| Letterhead | The NHA letterhead (saved default under `PR`); no footer line |
| File name | `PR-<number>` (no double prefix; blank → `PR-DRAFT`) |

**Content:** PURCHASE REQUISITION + P.R. NO.; "To the Purchasing Officer — Please
Purchase the following item(s)" + Date; items (Warehouse Stock on Hand, QTY,
UNIT, DESCRIPTION, Dept./Office Qty. on Hand, Estimated Cost per unit / total — at
least 10 rows), "NOTE: Included Tax" (`note`), two blank rows, Total; END
USER/PURPOSE; CHARGE TO + Requested Delivery Date; "To be accomplished by
Financial Management Department": A. Program/Project Reference (a–g) | B.
Allotment Reference (h–n) on underlined amount lines; "Request for fund
allotment No."; four signatory boxes.

**Data:** `pr_number`, `pr_date`, `purpose`, `department_name` (or `charge_to`),
`delivery_date`, `items` [{ `item_description`, `unit_of_measure`,
`quantity_requested`, `unit_cost`, `total_cost`?, `warehouse_stock`?,
`dept_qty_on_hand`? }], `total_amount` (default the items' sum), `note`;
FMD part — `project_description` (under a.), `total_estimate_cost` (a),
`total_funds_available` (b), `funded_to_date` (c), `fund_balance` (d),
`outstanding_payable` (e), `request_if_approved` (f), `total_payments_project` (g),
`total_contract_cost` (h), `additional_allotment` (i), `total_allotment` (j),
`prior_payment` (k), `this_payment` (l), `total_payments` (m),
`balance_to_complete` (n) — a, h, j and n default to the total; c and d print
without "₱" (as the old form); `fund_allotment_no` (or `allocation_number`);
`sig1_name` … `sig4_name` with roles `sig1_role` … `sig4_role` (defaults
"Transport Operations Supvr. GSD", "Officer-In-Charge, GSD", "Dept. Manager,
FMD", "Group Manager, MSG").

Lines f, i and l were blank on GSD's HTML; REGIONAL's DOCX filled them — the
merged form prints them when sent.

## IAR — Inspection and Acceptance Report

Ported from the old ACCOUNTING (PIS) `IarPdfService` and the browser-print route
in `PmsClearingAccounts.php` (the same form; no other department printed an IAR).
No inspection module in this repo yet, so it prints from the payload — the shape
of the old `PmsClearingAccountsService::getIarData()`.

| | |
|---|---|
| Endpoint | `POST /api/print/iar` (`format` = html / pdf / docx) |
| Model / HTML | `IarPrintService::model()` / `html()` |
| DOCX | `scripts/gen_iar_docx.js` |
| Preview | `prp_open(payload, { type: 'IAR' })` |
| Paper | Letter, 0.55in margins; Times New Roman 10pt |
| Letterhead | **None** (as the old form); not editable, no footer line |
| File name | `IAR-<iar_number>` (blank → the PO number, then `IAR-DRAFT`) |

**Content:** INSPECTION AND ACCEPTANCE REPORT; Supplier + IAR No.; P.O. No. + date,
S.I. No. + date; Requisitioning Office/Dept.; items (Stock No., Unit Price,
Description, Quantity) closed by "*** Nothing Follows ***", at least 15 rows;
two "Date Inspected" checks + Complete / Partial delivery; three signatories.

**Data:** `iar_number`, `supplier_name`, `po_number`, `po_date`, `si_number`,
`si_date`, `requesting_department`, `items` [{ `stock_no`?, `unit_cost`,
`description`, `quantity` }], `date_inspected`, `delivery` (`complete` default |
`partial`; or `is_complete_delivery` true/false), `inspector_name` / `_label`,
`div_manager_name` / `_label`, `dept_manager_name` / `_label` (labels default
"Inspector, Accounting Rep.", "Div. Mgr., MMD-GSD", "Dept. Manager, GSD").
Complete delivery checks "Inspected, accepted … specification" (with the date)
and "Complete delivery"; partial checks "Inspected, verified … quantity" (with
the date) and "Partial delivery".

Changes from the old print: the S.I. date prints (the old PDF left it blank;
its browser print showed it), Stock No. prints when sent (always blank before),
quantities keep their decimals, and "Div. Mgnr." is spelled "Div. Mgr.".

## LV — Liquidation Voucher

One form merged from the old REGIONAL `gen_lv_docx.js` and
`LiquidationVoucherServices::buildLvHtml()` (the full form — its DOCX and PDF
had drifted apart) and FMD's `gen_liquidation_docx.js` (text for pre-printed LV
stock, whose own content — the obligation ledger — prints here in the
OBLIGATION column). ACCOUNTING's DCD pages print cash-advance registers, not the
LV. No LV module in this repo yet, so it prints from the payload.

| | |
|---|---|
| Endpoint | `POST /api/print/lv` (`format` = html / pdf / docx) |
| Model / HTML | `LvPrintService::model()` / `html()` |
| DOCX | `scripts/gen_lv_docx.js` |
| Preview | `prp_open(payload, { type: 'LV' })` |
| Paper | Legal, 0.5in margins; Times New Roman 9pt (REGIONAL's PDF paper — its DOCX was letter) |
| Letterhead | **None** — the form's own "NATIONAL HOUSING AUTHORITY / LIQUIDATION VOUCHER" box; not editable, no footer line |
| File name | `LV-<lv_number>` (no double prefix; blank → `LV-DRAFT`) |

**Content:** title box + LV No.; Disbursing Officer/Regional Bank Account;
Department/Region; PARTICULARS / AMOUNT (the lines, "Chargeability:", the
cash-advance breakdown — at least 15 rows); AMOUNT IN WORDS; AMOUNT OF CASH
ADVANCE PER DV NO. / AMOUNT REFUNDED (arrow + ₱ box); OBLIGATION + ACCOUNTING
ENTRIES (account code, debit, credit — at least 15 rows); Journalized by/date,
Indexed by/date; certifications A (Regional Manager), B (OIC of FMD, with the
allotment amount), C (OIC of Accounting, JEV No.); page 2 "SUMMARY OF PETTY
CASH" when `pc_summary` is sent.

**Data:** `lv_number`, `disbursing_officer`, `department_region`;
`particulars` — text (one line with `gross_amount`) or lines [{ `description`,
`amount`, `sub`? }] (`sub` = indented VAT-type line, left out of the sum);
`gross_amount` (default the lines' sum), `amount_in_words` (default "… PESOS
AND … CENTAVOS ONLY"), `chargeability` (or `fund_source_code` +
`fund_source_name`);
cash advance — `ca_dv_number`, `ca_amount`, `prior_liquidations` [{ `lv_number`,
`amount` }], `tax_deposit_amount`, `cash_refund_deposit_amount` → the breakdown
rows (Cash Advance thru DV No. / Less: / prior LVs / This Liq / Tax Deposit /
Cash Refund Deposit, with REGIONAL's three amount columns: item, running
subtotal, cash advance total);
`refund_or_number` ("AMOUNT REFUNDED PER OR NO. … AND DTD"; without it
"…PER DEPOSIT DATED:"), `refund_date`, `refund_amount` (default
`cash_refund_deposit_amount`);
`obligation` — FMD's ledger { `dept_proj`, `fund_source`, `budget_ref`,
`budget`, `obligation_ref`, `obligation`, `balance`, `payments_ref`,
`payments`, `this_request_ref`, `this_request`, `total_payments` };
`accounting_entries` [{ `obligation`?, `account_code`, `debit`, `credit` }];
`journalized_by_date`, `indexed_by_date`; `cert_a_name` / `_title`,
`cert_b_name` / `_title`, `cert_b_amount` (default `gross_amount`),
`cert_c_name` / `_title`, `jev_no`; `pc_summary` [{ `type` (received | less |
add | balance), `label`, `amount` }].

Changes from the old prints: the LV No. prints in the DOCX too (REGIONAL's
DOCX left it blank); one breakdown layout for both outputs (REGIONAL's DOCX and
PDF differed); "LV" isn't doubled before numbers that already start with it.
Not ported: FMD's text-only print for pre-printed LV stock — its positions were
tuned to a physical form we have no template of.

## JEV — Journal Entry Voucher

**From a DV (`prp_jevFromDv`):** the office box is the JEV's book (`jev.book_name`: Main Office, CISFA, …;
"MAIN OFFICE" when none); the journal label follows `jev_type` / `doc_ref_no` (CKDJ / ADADJ / GJ); RFA No. lists
the RFAs linked to the DV (`dv.rfas[].allocation_number` — the DV's `rfa_allocation_number` column was
dropped); an SL line's title is looked up from its `sl_code` (a Chart of Accounts code).

One form: the NHA paper JEV, from the old GLOBAL
`JevServices::renderPrintHtml()` — itself the merge of ACCOUNTING's
`/jev-listing/print` (GAD) and `/jev-listing/dcd-print` (DCD) templates. DCD's
`check-db-journal.php` / `jev-form.js` previews and PCDS's Excel export are
copies of the same form. Not carried over: REGIONAL's simplified
`jev-readone` preview (the regional office prints this form instead) and its
payroll-remittance summary sheet (`gen_jev_remittance_docx.js` — a remittance
JEV prints on this form with its entries). No JEV module in this repo yet, so it
prints from the payload.

| | |
|---|---|
| Endpoint | `POST /api/print/jev` (`format` = html / pdf / docx) |
| Model / HTML | `JevPrintService::model()` / `html()` |
| DOCX | `scripts/gen_jev_docx.js` |
| Preview | `prp_open(payload, { type: 'JEV' })` (xl modal — landscape) |
| Paper | A4 landscape, 12mm sides / 9mm top-bottom; Arial 7.5–8pt, amounts in Courier New |
| Letterhead | **None** — the form's "JOURNAL ENTRY VOUCHER / NATIONAL HOUSING AUTHORITY" box; not editable, no footer line |
| File name | `JEV-<jev_number>` (no double prefix; blank → `JEV-DRAFT`) |

**Content:** title box + office / JEV No. / Date; entries table —
Responsibility Center, Accounts and Explanation, SL Code, Subsidiary Ledger
Debit / Credit, Account Code, P, General Ledger Debit / Credit (at least 8
entry rows); Reference: DV# + payee; Particulars; RFA No.; SARO; TOTAL (SL and
GL, "-" when zero); Prepared by / Reviewed by / Certified Correct (or Approved
by); footer remarks; "Temporary Reference No." for an unposted JEV.

**Data:** `jev_number` (blank or `TEMP-…` → the No. stays blank and the
temporary reference prints under the form, as the old form), `jev_date`,
`office` (default "MAIN OFFICE"; the book or regional office name),
`responsibility_center` (every line's default), `lines` [{ `account_title`,
`account_code`, `debit`, `credit`, `description`?, `sl_code`?, `sl_path`?
("Parent › Child"), `responsibility_center`? }] — a line with an SL also prints
its description and an indented SL row with the SL code and SL debit / credit
(the SL code defaults to the path's last part), `reference_no` (DV#),
`payee_name`, `particulars`, `rfa_number`, `saro_number`, `prepared_by_name` /
`_title`, `reviewed_by_name` / `_title`, `approved_by_name` / `_title` (titles
default "Chief Corporate Accountant", "Division Manager", "Department
Manager"), `approved_by_label` (default "Certified Correct:"),
`footer_remarks`.

## FTLA — Fund Transfer Letter of Advice

The letter to the bank — "AUTHORITY TO DEBIT/CREDIT ACCOUNT". One form for every
page that printed it: TREASURY `ftlafundtransfer.php` ("Print FTLA"),
`ftla-preparation.php` ("Print DRFTLA" — Disbursement Record thru FTLA),
`ftlasettlement.php` (settlement letter), FMD `fund-transfer-form.php` /
`gen_fund_transfer_docx.js` (which filled a sample Word template) and
`FP-FS/cross-access-readone.php`. The region's "FTLA" is a request memo to
Treasury — the separate **FTLA request** below. DCD's print on its FTLA page is
the FTLA's JEV (the JEV form). No fund-transfer module in this repo yet, so it
prints from the payload.

| | |
|---|---|
| Endpoint | `POST /api/print/ftla` (`format` = html / pdf / docx) |
| Model / HTML | `FtlaPrintService::model()` / `html()` |
| DOCX | `scripts/gen_ftla_docx.js` |
| Preview | `prp_open(payload, { type: 'FTLA' })` |
| Paper | A4, 15mm sides / 12mm top-bottom; Arial 9.5pt |
| Letterhead | The NHA letterhead (as the old prints), saved default under `FTLA`; no footer line |
| File name | `FTLA-<ftla_number>` (no double prefix; blank → `FTLA-DRAFT`) |

**Content:** date; TO (bank, branch) / SUBJECT; the body — picked from the
accounts (`model['layout']`):

- `single` — one debit → one credit: "Please debit our Account ___ Account No.
  ___ the amount of PESOS: ___(words)___ Php ___ and credit ___ Account No.: ___
  representing ___(purpose)___";
- `debit_list` — several debit accounts → one credit account: "Please **debit**
  the following depository/disbursing accounts:" BANK ACCOUNT (NUMBER / NAME /
  AMOUNT) + TOTAL, then "and **credit** the account of (no.) (name) in the total
  amount of (words) (Php …)";
- `pairs` — anything else: "Please effect the fund transfer as follows:" FROM
  (Account No., Name) / TO (Account No., Name) / AMOUNT + TOTAL — a FROM account
  shared by several rows spans them.

Then the declaration ("We declare under penalty of perjury …"), the certified
true copy request, two signatories (left / right), the DRFTLA footer ("* DV
NO.s:" + the fund class and FTLA number) when sent, and **FOR BANK USE ONLY**
(Signature Verified by / Checked by / Approved by / Posted by).

**Data:** `ftla_number`, `date` (or `transfer_date`), `to_bank_name` (default
"LANDBANK OF THE PHILIPPINES"), `to_bank_branch`, `subject` (default "AUTHORITY
TO DEBIT/CREDIT ACCOUNT"; the old pages also used "AUTHORITY TO TRANSFER FUNDS",
"AUTHORITY TO TRANSFER FUNDS TO GENERAL FUND ACCOUNT", "AUTHORITY TO TRANSFER
SETTLEMENT FUNDS TO MAIN DEPOSITORY ACCOUNT"); one transfer — `from_account_name`,
`from_account_number`, `to_account_name`, `to_account_number`, `amount` (or
`transfer_amount`), `purpose`; or several — `transfers` [{
`from_account_number`, `from_account_name`, `to_account_number`,
`to_account_name`, `amount` }] (each row pairs a debit with a credit);
`sig_left_name` / `_title`, `sig_right_name` / `_title` (titles default
"Officer-in-Charge / Treasury Department" and "Acting Group Manager / Financial
Services Group"; a `\n` breaks the line — the settlement letter used "Financial
Planning Analyst" + "Officer-In-Charge / Treasury Department"); `dv_numbers`
(list or one per line) and `fund_classification` (default "COE/MOOE" — prints
with the FTLA number); `bank_sig_verified`, `bank_checked`, `bank_approved`,
`bank_posted`. Amounts in words: "… Pesos and … Centavos Only".

Changes from the old prints: TREASURY's placeholder signatory names ("MARIA C.
SANTOS", "JOSE R. DELA CRUZ") aren't printed — blank until sent; the
certified-copy request prints on every layout (TREASURY's multi-account print
left it out; the settlement letter had it); the settlement letter's
"aggregate amount" debit table prints as the `debit_list` layout.

## FTLA request — regional memorandum

The regional office's memo asking Treasury for a fund transfer, ported from the
old REGIONAL `gen_ftla_docx.js` / `FtlaPdfService`. Prints through the **LAA
release request's memo layout** (see "Shared memo layout" there) — the same
MEMORANDUM / FOR / THRU / SUBJECT format.

| | |
|---|---|
| Endpoint | `POST /api/print/ftlareq` (`format` = html / pdf / docx) |
| Model / HTML | `FtlaRequestPrintService::model()` / `LaaRequestPrintService::html()` |
| DOCX | `scripts/gen_laareq_docx.js` |
| Preview | `prp_open(payload, { type: 'FTLAREQ' })` |
| Paper | Letter, 1in sides; Arial 11pt (the memo layout — REGIONAL's DOCX was A4 Times 12pt) |
| Letterhead | Same designer, saved default under `FTLAREQ`; no footer line |
| File name | `FTLA-REQUEST-<ftla number>` (or `FTLA-REQUEST`) |

**Content:** date; MEMORANDUM; FOR / THRU (each only with a name) / SUBJECT; a
rule; "We humbly request the transfer of fund to cover the <particulars> in the
amount of **<WORDS> (Php <amount>).**"; "The above-mentioned amount is funded
under the LAA No. **<no.> (<department>)** CY <year> & RFA No. **<no.>** dated
<date>. Kindly transfer said amount to **<account>.**" (LAA and RFA each
optional); "Kindly inform us and provide us with a copy of Fund Transfer Letter
Advice (FTLA) once it is approved."; "For your consideration."; signatory (name,
title, office).

**Data:** `date`, `for_name` / `for_title`, `thru_name` / `thru_title`,
`subject` (default "Request for Fund Transfer"), `particulars`, `amount`,
`amount_words` (default from `amount`), `laa_number`, `laa_department`,
`fiscal_year`, `rfa_number`, `rfa_date`, `bank_account_line`, `sig_name` /
`sig_title` / `sig_office` (or `signatory_name` / `_title` / `_office`, the old
keys), `ftla_number` (file name only). DV numbers aren't printed (as the old
memo). "Php" instead of "₱" — the memo font has no ₱ in the PDF.

## CFA — Certified Funds Available

> **Status (team change, 2026-11):** no page offers CFA any more. The memo form is hosted only by the
> "CBA Memo Request" page (type CBA) and the "RFA/LAA Memo Request" page (RFA, LAA), and it removes every other
> type; the saved-record print (`PrintPayloadService`) and the FMD review modal have no CFA either. The CFA print
> below is kept as is, unused, until the team brings CFA back. Then it prints from the form again with no change
> on our side.

The requesting office's **funding-request memorandum** that FMD certifies — not
the CAF certificate (CafPrintService). Printed from the Memo Request form when
`allocation_type` is CFA (offered for COE only). Built from a scanned CFA
(December 2023, Gratuity Pay). Prints through the **shared memo layout** (see
"Shared memo layout" under the LAA release request) with its optional parts.

| | |
|---|---|
| Endpoint | `POST /api/print/cfa` (`format` = html / pdf / docx) |
| Model / HTML | `CfaPrintService::model()` / `LaaRequestPrintService::html()` |
| DOCX | `scripts/gen_laareq_docx.js` |
| Preview | `prp_open(payload, { type: 'CFA' })` |
| Paper | A4, 1in sides; Arial 11pt |
| Letterhead | The NHA letterhead on **page 1 only** (saved default under `CFA`); no footer line |
| Page 2 on | Running title (italic, top right) + "Page X of Y" — PDF: `pdf_running_header` (PrintService::renderPdf, Dompdf page_script); DOCX: the default header after a first-page header |
| File name | `CFA-<cfa number>` (or `CFA`) |

**Content:** date; MEMORANDUM; FOR / THRU / SUBJECT (upper case); a rule; the
request — the body as typed (each line a paragraph, blank lines only separate),
then the fixed indented list **Main Office :** / **Regional Offices :** (labels
underlined, values entered), then the paragraphs after it (`body_after`, e.g. the
cost and the closing); "Label : value" lines typed in the body also print as an
indented list; "Certified Funds Available: **Php …**" and "RFA# … / <FUND SOURCE>" on the right;
the requesting department manager and FMD's certifying officer side by side;
"Recommending Approval:" (side by side) and "Approved:".

**Fixed vs entered:** only the form's labels and wording are fixed (MEMORANDUM,
FOR / THRU / SUBJECT, the "Main Office" / "Regional Offices" labels, "Certified
Funds Available: Php", "RFA# …", "Recommending Approval:", "Approved:", "Page X of
Y"). Every value — every name and title included — prints **only as entered, no
defaults**: the FOR / THRU / SUBJECT rows and the Main Office / Regional Offices
list always print (fixed labels), an empty value prints blank, a blank running
title leaves page 2's header as just "Page X of Y".

**Data:** `date` (blank → the print date), `for_name` / `for_title`,
`thru_name` / `thru_title`, `subject`, `body` (text) or `paragraphs` [text],
`main_office`, `regional_offices`, `body_after`, `amount`, `rfa_number`, `fund_source_name`, `requested_by_name` / `_title`,
`certified_by_name` / `_title`, `recommending` [{ `name`, `title` }] (none → the
section is left out), `approved_by_name` / `_title`, `running_title`,
`cfa_number` (file name). A `\n` in a title starts a new line.

From the Memo Request form: `body` = Purpose / Description, `amount` = the
requested amount, `rfa_number` = the linked (parent) memo. The rest comes from
the form's **Certified Funds Available** section (`#cfa_section`, shown
only when `allocation_type` is CFA — `cfaApplyMode()`): FOR / THRU (name +
title), Subject, Main Office / Regional Offices, the paragraphs after the list,
the fund source, the page-2 header title, the requesting / certifying officers,
Recommending Approval rows (`cfaAddRecommending()`) and Approved by —
collected by `cfaPayloadFields()`. No defaults: an empty input prints blank.
These inputs are **not saved** with the memo request yet (print-time only);
reprinting a saved memo needs a column for them first.

## MEMO — Memo Request (originating unit)

The **originating unit's memorandum** to the General Manager asking for a budget,
which FMD then certifies ("Certified Budget Allocation" + the CBA#). Printed from
the Memo Request form by **every unit except FMD** — FMD users keep printing the
CBA / RFA / LAA / CFA. Built from a scanned memo (January 2024, Amendment to
Order No. 4, security services). Prints through the **shared memo layout** (see
"Shared memo layout" under the LAA release request) with its optional parts.

| | |
|---|---|
| Endpoint | `POST /api/print/memo` (`format` = html / pdf / docx) |
| Model / HTML | `MemoRequestPrintService::model()` / `LaaRequestPrintService::html()` |
| DOCX | `scripts/gen_laareq_docx.js` |
| Preview | `prp_open(payload, { type: 'MEMO' })` |
| Paper | A4, 1in sides; Arial 11pt (tables 10pt) |
| Letterhead | The NHA letterhead on **page 1 only** (saved default under `MEMO`); no footer line |
| Page 2 on | "Page X of Y" **first**, then the running title — upright, top right (`pdf_running_header.page_first`, `italic: false`) |
| File name | `MEMO-<memo number>` (or `MEMO`) |

**Content:** date; MEMORANDUM; FOR / THRU / SUBJECT (upper case); a rule; the
request as typed (below); "Certified Budget Allocation: Php <amount underlined>"
and "CBA#… / <fund>" on the right; the originating unit's head and FMD's
certifying officer side by side; "Recommending Approval:" (side by side);
"Approved by:" **centered**. Each signature label stays on the page of its names.

**The body as typed** (`MemoRequestPrintService::bodyBlocks()`) — one line = one
block, blank lines only separate:

| Typed line | Prints as |
|---|---|
| `I. Backgrounder` | section heading, bold — numeral at the margin, text at 0.5in |
| `a. The first-year …` | lettered item — letter at 0.5in, text at 0.75in (hanging) |
| `    This amendment …` (leading spaces) | continues at the last item's text indent |
| `1. Summary of Computation \| – Annex "A"` | numbered item; after ` \| ` a right column at 4.25in; a list prints tight |
| `\| No. \| Areas \| … \|` (lines starting with `\|`) | a bordered table: first line = header (centered); a one-cell line spans the table; a line with fewer cells = total row (label spans the rest, right, bold). Whole numbers center, amounts right |
| anything else | a justified paragraph |
| `**text**` anywhere | bold |

**Fixed vs entered:** only the form's labels and wording are fixed (MEMORANDUM,
FOR / THRU / SUBJECT, "Certified Budget Allocation: Php", "CBA#",
"Recommending Approval:", "Approved by:", "Page X of Y"). Every value prints
**only as entered, no defaults**. With no amount the certification prints a blank
line for FMD to fill in; the "CBA#… / <fund>" line prints only when entered.

**Data:** `date` (blank → the print date), `for_name` / `for_title`,
`thru_name` / `thru_title`, `subject`, `body`, `amount`, `cba_number`,
`fund_source_name`, `requested_by_name` / `_title`, `certified_by_name` /
`_title`, `recommending` [{ `name`, `title` }] (none → left out),
`approved_by_name` / `_title`, `running_title`, `memo_number` (file name).
A `\n` in a title starts a new line.

**Not wired yet:** the Memo Request form (`form/budget-allocation-form.php`) does
not offer this print yet — it is being changed on another branch. After that
merge: non-FMD users print `MEMO`, FMD keeps the CBA / RFA / LAA / CFA.

## DV — Disbursement Voucher

General Form No. 1 (revised November 3, 1992). **PDF only**: the official form
is a fillable PDF filled with pdftk, ported from the old REGIONAL
`DisbursementService::buildDvFieldMap()` / `fillDvTemplate()` — no HTML or DOCX
layout, no letterhead (the form carries its own heading). No DV module in this
repo yet, so it prints from the payload.

**More than the form holds** (the voucher module allows any number of lines and
any length): the box keeps what fits and says so, and an **attachment page** —
inserted after the front (and before the back page, if `back_page: true` asked for it), only when something overflowed —
lists everything with totals:
- accounting entries: **GL codes only**, one row per GL — a line posted to an SL account prints as its 4-part GL
  (2-02-01-020-10 → 2-02-01-020) and the lines of one GL are summed (`entryRows()`) — and a last row with the
  **TOTAL** of the debits and credits. Up to 10 GL rows use the form's own rows (row 11 = TOTAL). **More than 10
  (plain paper):** the grid is **redrawn** in the same space (`gridOverlayPdf()`, Dompdf, stamped over the form with
  pdftk): the scanned rows are blanked inside the border — the column headers and the outer frame stay — and ruled
  into one row per line + the TOTAL on the form's column lines, the text sized to the rows (8 pt down to 5.5 pt). Up
  to **18 lines** fit; past that the 18th row carries the rest — **SEE ATTACHED** with their sums — and the
  attachment page lists every line. Pre-printed stock (`paper: 'preprinted'`) can't be redrawn: it keeps rows 1–10
  + TOTAL, with SEE ATTACHED on row 10 past 10 lines. The grid's position (`GRID_TOP` 503.0 / `GRID_BOTTOM` 349.1 /
  column lines, in PDF points) was measured on `dv_background.pdf` — re-measure it if the background is replaced;
- deductions > 12 → rows 1–11, then row 12 **See attached** with the rest's sum;
- particulars that don't fit the box's 4 lines → their start (cut at a word) + "... (see attached)". "Fit" is
  measured (`wrapParticulars()`: Helvetica 10 pt widths word-wrapped to the field's width, each typed line break a new
  line), not counted — six short typed lines are cut too, where the old character limit let them be clipped silently.

**Particulars box on plain paper (the Computation layout).** The PARTICULARS OF PAYMENT box is not filled through the
form's `PARTICULARS` / `AMOUNT` / `DEDUC_*` fields on plain paper — `DvPrintService::particularsLayout()` lays it out and
`compOverlayPdf()` (Dompdf, stamped over the filled form like the redrawn grid) draws it: the particulars in bold ending in
**"amounting to ........"** (added after what was typed, unless the text already says "amounting to") with the amount in the
AMOUNT column, then — only when the DV has deductions — the **Computation:** block: *Gross Amount*, *Less:* one row per
deduction / withholding tax (`description` + amount, e.g. "Retention (10% of gross)", "WC157 – 2.00% of tax base ₱4,464,285.71"),
a rule, and *Net Amount* with a double underline. Payload additions: `deductions[].add` (true = added to the gross, an Exclusive VAT
line, printed "Add: …") and `net_amount` (the Net Amount as saved; default gross − deductions). `prp_dvPayload()` builds the
descriptions ("of gross" when the rate applied to the DV's gross, "of tax base ₱…" otherwise). Capacity (box height 178 pt):
at most **9** deduction rows (the 9th says "Others (see attached)" with the rest's sum, the full list goes on the attachment page) and as
many particulars lines as are left (cut + "... (see attached)"). A blank voucher (nothing typed, no amount) prints nothing in the box.
Pre-printed stock (`paper: 'preprinted'`) keeps its own fields. The Accounting part print has no part of this box; FMD's has all of it.

**Box B's budget block (plain paper, not the Accounting part).** `DvPrintService::boxBLayout()` / `boxBOverlayPdf()` (Dompdf, stamped over the
filled form like the Computation) write into the OBLIGATION / F.P.A. / OBJECT CODE columns, one line per grid row (the redrawn grid's rows when there are
more than 10 entries): OBLIGATION — Program Source, Approved COB, Less: Obligated for the Year, Available Amount, Disbursement for the year, Add: This
Current DV, Total, Source of Fund (amounts end inside the narrow F.P.A. column, sized to stay clear of the rule); OBJECT CODE — DV no., RFA no.(s),
RFA Amount, Less: This Current DV, Balance. Payload: `rfa_ids` (+ `dv_id`, the DV being printed) → `DisbursementVoucherService::boxBForPrint()` reads the COB
line(s) the RFAs are allotted against (program source — "COE" for a COE line: no project / the COE component, so no program and no CBA —, revised amount = Approved COB, approved RFAs' / LAAs' obligation (the converted earmarks; not CBA reservations) = Obligated, the other active DVs' gross spread over
the RFAs / lines they draw on (from each DV's `rfa_allocation_ids`; the COB sheet's Disbursement only sees an RFA's latest DV), without this DV, Type of Fund, the RFAs' numbers and what they have left); `box_b` { program_source, source_of_fund, approved_cob, obligated,
disbursement } overrides any of them (what FMD typed in the form's Obligation card). Available = COB − Obligated; Total = Disbursement + this DV
(`obligation_amount`); Balance = RFA Amount − this DV. Pre-printed stock keeps its old per-line OBLIGATION.

**Live preview in the DV form.** `voucher/form.php` shows this same preview beside the form (right pane, like the View modal):
every change re-posts the form's current state — described to `prp_dvPayload()` as a voucher-shaped object — to `POST /print/dv`
(`preview: true`, debounced). While Accounting's hidden Pro Forma grid is still empty, the accounting entries it sends are the form's own "Accounting Entry (Auto-generated)" lines (`vf_acctPreviewLines`), so ACCOUNT CODE / DEBIT / CREDIT and the TOTAL show as soon as an RFA amount is entered.

**The on-screen preview is real HTML (`DvHtmlService`, 12-17)**, like the RFA's — not the PDF in the browser's viewer and not page
images. `POST /print/dv` with `preview: true` answers `{ success, mime: 'text/html', html }` (`PrintService::DOCS` `'preview_html'`);
without `preview` it answers the filled PDF as before (Download PDF / Print). `html` is a whole page (`<html style="--z:100">`, no
scripts, no external files) that the shared preview, the DV form's right pane and the View modal's pane show in a sandboxed frame
(`prp_showHtml()`), with the zoom bar (`prp_zoomBar()` sets `--z`; 100 % = the page fits the frame's width). Pages: the **front**,
and the **attachment** (when something overflowed); the **back** (Instructions + the 14-section Checklist) only with `back_page: true`, which nothing sends. The front is the form
re-drawn as one SVG in points — boxes, rules and printed labels measured off `dv_background.pdf` — with the values over it at the
PDF fields' own positions (`dv_form.pdf`'s AcroForm rectangles; the PDF fills its fields from the top, so the baseline is placed the
same way). The Particulars + Computation, Box B's budget block and the redrawn >10-line grid are `DvPrintService`'s own overlay
layouts (`compOverlayHtml()` / `boxBOverlayHtml()` / `gridOverlayHtml()` — the PDF overlays are built from the same HTML), so the preview
places them where the PDF does. Lengths are `cqw` (1 pt = 100/612 of the sheet's width), so the proportions hold at any zoom. The
values are blue; a part print (FMD / Accounting) shows the form faded with only that unit's own entries on a yellow highlight (the
RFA's "Part II only"). Plain paper only — a `paper: 'preprinted'` preview shows the plain form. It is a **re-creation**: the PDF stays
the official print, and the two can differ in small details (fonts, a label a pixel off). Nothing in the DV's preview can open the
browser's PDF viewer any more, and it needs no `pdftk` / Ghostscript / Imagick (only the download does).

| | |
|---|---|
| Endpoint | `POST /api/print/dv` (`format` = pdf only — html / docx → 400; `preview: true` → the HTML preview) |
| Model / PDF / preview | `DvPrintService::model()` / `pdf()` (`PrintService::DOCS` `'pdf_only' => true`) / `DvHtmlService::html()` (`'preview_html'`) |
| Preview | `prp_open(payload, { type: 'DV' })` — the form as HTML with a zoom bar; no DOCX, no Edit Letterhead |
| Paper | Legal |
| File name | `<voucher_number>` (blank → `DV-DRAFT`) |
| Requires | `pdftk` on the PHP host for the PDF (`/usr/bin/pdftk` in the Docker image; `PDFTK_PATH` overrides); the preview needs nothing |

**Two papers (`paper`):**

- `plain` (default) — prints the whole form on blank paper:
  `_shared/template/dv_form.pdf` (the fields) filled and flattened over page 1 of
  `dv_background.pdf` (the form itself) — **one page** (12-17: the back, Instructions +
  Checklist, is no longer printed; `back_page: true` adds it as page 2, nothing sends that).
- `preprinted` — `_shared/template/dv.pdf`, REGIONAL's original field layout for
  the physical green forms: text only, to feed pre-printed DV stock. One page.

**Templates.** `dv_background.pdf` is the cleaned 200-dpi scan of the official
form, front and back, from `ACCOUNTING/app/pdf-forms/templates/DV-10-9-2026.pdf`
(the clearest copy available; replace it when a cleaner one turns up — keep 2
legal pages, front first). `dv_form.pdf` is `dv.pdf` with every field's
rectangle moved onto the scan's boxes; Amount in Words is taller (up to 3 lines,
7pt) than on `dv.pdf`. If the background is replaced, the field rectangles have
to be re-aligned to it.

pdftk works on temp copies of the templates — run straight from a mounted
folder (the Docker dev setup) each call took 20 s+.

**Data:** `voucher_number`, `route` (`MAIN` | `REGIONAL` — also the agency line
"NATIONAL HOUSING AUTHORITY - MAIN OFFICE" / "- REGIONAL OFFICE"; `paying_agency`
overrides it), `payee_name`, `payee_address`, `payee_tin`, `particulars`,
`gross_amount` (or `amount`; printed in the amount column, Box B's "₱" line and
Box C with the amount in words), `deductions` [{ `description`, `amount` }] (up
to 12 lines, listed under the particulars, then "Total Deductions" —
`total_deductions` or their sum), `accounting_entries` [{ `obligation`, `fpa`,
`object_code`, `account_code`, `debit`, `credit` }] (up to 18 rows + the TOTAL row on plain paper) — from the
voucher page, `prp_dvPayload()` fills **OBLIGATION** with the linked RFA's number
(`prp_dvEntriesWithObligation()`): on every debit line, the RFA whose lines carry
that account (or an SL under it), else all of the DV's RFAs (e.g. PERA on a payroll
DV whose RFA lists only Salaries); credit lines stay blank; with no entries yet the
RFA number prints on a row of its own. On plain paper that per-line OBLIGATION text is replaced by Box B's budget block (below); FPA stays blank;
Box A — `cert_officer1_name` / `_title` (centred), with `cert_officer2_name` /
`_title` the two print side by side; Box B — MAIN: `fmd_officer_name` / `_title`
(blank → the current FMD Department Manager, "Department Manager, FMD") and
`accountant_name` / `_title`; REGIONAL: `accountant_name` / `_title` alone;
Box C — `approving_officer` / `approver_title` (REGIONAL; MAIN leaves it blank).

**Role cards.** The DV form (draft) and the View modal (once submitted) show the same cards, by role — `app/pages/voucher/card-roles.php`: Certification (Box A) → Originating (regional) + superadmin; Obligation (Box B), Object Code (Box B) and Funds Certification (with the SARO / bank fund source inside it) → FMD + superadmin; Accounting Entry (Box B), Pre-Audit Checklist, Journal, Accounting Certification → Accounting + superadmin. The certifying officers typed in the cards (`cert_officer_name` / `_title`, `fmd_officer_name`, `accountant_name`) are saved per voucher — sent as `signers` with the DV save and with `POST /voucher/{id}/status`, kept as JSON in `fims.status_change_log` (`status_for = 'dv_signers'`, newest row wins; `DisbursementVoucherService::saveSigners/loadSigners`), returned by `GET /voucher/read`, so the next office's preview / Print shows them. Every other card value (Journal, Pre-Audit ticks, Certified boxes, remarks, FMD's Obligation figures) is saved the same way as `signers.cards` (key → text / bool) and comes back as `cards` on `GET /voucher/read`, so the next office's card shows it as left. The Obligation figures come from `GET /voucher/box-b` (`fetchBoxB`: COB figures, `rfa_numbers`, `rfa_amount`, `fund_saro`). **The form and the preview differ on purpose:** the form shows only the viewer's own cards (FMD has no Accounting Entry; Accounting has no Obligation / Object Code cards), while the preview is cumulative — Originating → FMD → Accounting — so the whole DV always opens (`part` ''): FMD sees Originating's Box A beside its own boxes, Accounting also sees FMD's Obligation / Object Code (`hide_fmd` / `hide_acct` hide only the units *after* the viewer). The FMD / Accounting part-only print stays one click away for printing onto the Originating copy. **Auto-fill:** the card a user acts on fills in by itself — the certifying officer is the signed-in user ("First M. Last Suffix", from `uac.users`; Box A's designation is their `uac.positions` title) and the Certified box is ticked — only where nothing is typed or saved yet (`card-roles.php` `$_vf_meName` / `$_vf_meTitle`; `vf_seedMe()` in the form, `vr_rcSeedMe()` in the View modal, by status like `vr_rcRequire`). The Pre-Audit document ticks stay manual.

Not on the form's fields (filled by hand, as on the old print): Journalized /
Indexed, the CHECK and OFFICIAL RECEIPT boxes, Received From / releasing
officer, and For COA Use Only.

## BIR2307 — Certificate of Creditable Tax Withheld at Source (BIR Form 2307)

`Bir2307PrintService` (print type `BIR2307`, PDF only). The January 2018 ENCS form, `_shared/template/bir_2307.pdf` (the old
ACCOUNTING template with its hand-named AcroForm fields), filled and flattened with pdftk through the shared
`PrintService::fillPdfForm()`, page 1 kept. One certificate per **Disbursement Voucher**: the DV view's **BIR 2307**
button (next to Print) shows when the DV withholds an EWT or percentage tax and isn't cancelled
(`vr_hasBir2307()` in `voucher/readone.php`); `prp_open({ dv_id }, { type: 'BIR2307' })`.

**Edit Form / Form Preview** — the same window as the old ACCOUNTING "BIR Form 2307" (dv-processing.php
`#bir2307Modal`): the preview opens on an **Edit Form** tab laid out like the paper form (`prp_ffOpen()`, any pdfOnly
type with `prefill` in `PRP_TYPES`), filled from `GET /print/prefill/bir2307/{dvId}` (`Bir2307PrintService::prefill()`);
**Form Preview** shows the real PDF (re-rendered when opened after a change); Download PDF works from either.
Blue = you can fill in or change, grey dashed + 🔒 = locked, yellow = changed from the prefilled value:
- **1** Quarter (Q1–Q4 — sets the period to its first / last day) and For the Period From / To — editable;
- **Part I** — 2 payee TIN (dashes added as you type), 3 name, 4 registered address, 4A ZIP — editable;
- **Part II** — 6 TIN, Nature of Business ("Government Agency"), 7 name, 8 address, 8A ZIP — locked (NHA);
- **Part III** — each row's description editable (default: its ATC's wording, else the DV's particulars); ATC (with
  its rate), income payment and tax withheld locked to the DV; the totals, and a warning when the tax bases exceed the
  DV's gross;
- **Signatory** — Printed Name picked from a list: NHA's default signatory first and **preselected (CRISALYN T. HUGO,
  Officer-In-Charge, Acctg. Dept., TIN 416-806-839)**, then the DV's own Accounting signatories (Section Chief,
  Division Manager, Department Manager), or "— Enter manually —"; picking one fills the title and TIN (editable);
  Date Signed (not printed — the form has no box for the payor's signing date).
The edits travel in the payload (`Bir2307PrintService::EDITABLE` keys) and are not saved (the old window stored a
certificate with notes and an audit trail — not built). NHA's payor details and default signatory come from
`fims.app_settings` and fall back to the old module's values (`Bir2307PrintService::FALLBACK`) while a key is missing.

**Data** — payload `{ dv_id }` (+ the edited values above); the service reads the rest:
- **Period:** the quarter of the DV date (item 1, MMDDYYYY); each ATC line's whole tax base goes in the column of the
  DV date's month (1st / 2nd / 3rd month of the quarter).
- **Part I (payee):** the DV's vendor (name, TIN, address), else the DV's claimant / claimant address / TIN. The TIN
  boxes are 3-3-3 + a 5-box branch code (the template has no `TIN_Payee_4`); no ZIP is kept, so 4A prints blank.
- **Part II (payor) and the payor's signature:** NHA's, from `fims.app_settings` — `bir_payor_tin`, `bir_payor_name`,
  `bir_payor_address`, `bir_payor_zip`, `bir_signatory_name`, `bir_signatory_title`, `bir_signatory_tin` (seeded in
  `01 - table/55 - fims_app_settings.sql`). The conforme prints the payee's name and TIN.
- **Part III:** the DV's ATC lines with tax withheld (`disbursement_voucher_atc_lines` + `atc_codes.description`, cut
  to ~96 characters at a word) — income-tax codes (WI / WC…) in the EWT table (rows 1–10), percentage-tax codes
  (WB…) in the business-tax table (rows 13–22); each table's totals. Withholding VAT (WV…) is not on a 2307. More
  than 10 rows in a table: the rest are left off (the form has 10).
- A DV with no EWT / percentage-tax line → HTTP 400 "DV … has no withholding tax … to certify on a BIR 2307."

Not built (the old ACCOUNTING module had them): a stored certificate (number, DRAFT → ISSUED), editable rows, and the
quarterly per-payee certificate that sums all of a vendor's DVs in a quarter by month.

## ANNUALWS — Annualization of Income (worksheet, client template)

`AnnualizationPrintService` (print type `ANNUALWS`, PDF only through Dompdf — `GlobalService::renderPdf()`, letter
portrait) in the layout of the client's **ANNUALIZATION TEMPLATE.xlsx** (sheet EMP ANZN), for one employee and fiscal
year: Payroll Management → Annualization → **Annualization of Income** on the row; payload `{ fiscal_yr, employee_id }`. The preview
modal has **Export to Excel** (`PRP_TYPES.ANNUALWS.excel` → `POST /print/annualws/excel`, `xlsx()` through `XlsxWriter`,
one sheet "EMP ANZN", same blocks, real numbers).
Data: `PayrollManagementService::annualizationWorksheet()` — the year's payroll lines by tax treatment (same signs and
ceilings as `annualize()`): per month BASIC (taxable pay — basic, RA / TA, differentials; LWOP / recoupments take away),
TAX, GSIS / HDMF / PHIC / UNION DUES (contribution lines by account 2-02-01-020 / -030 / -040 / other) and the net; OTHER
ALLOWANCES / BONUSES (each 13th month / other-benefit item + excess de minimis, total, less ₱90,000, taxable); DE MINIMIS
(every active benefit of `fims.payroll_de_minimis_benefits` — rice, uniform, cash gift, loyalty linked to the monthly-import items; SRI / PEI listed but fed only once their
special-payroll template exists — actual,
limit, excess; a MONTH limit is ×12 and shows e.g. "2,000.00 / month"; a DE_MINIMIS item not linked to a benefit gets
its own row with no limit, all excess); TAX EXEMPT; INCOME (basic less tax exempt) + income over the
90,000 threshold = TAXABLE INCOME, TRAIN tax due, less tax withheld = TAX DUE / (REFUND); the tax table. PERA is left
out, as in the client's sheet. The "BIR FORM 2316" (previous employer) row prints blank; the client's "SCA – DV#…" /
"SRI TAX" rows are parked. Not copied: the client sheet's UCA excess formula (6,000 vs a 7,000 limit) and its de minimis
excess total that skipped Loyalty.
Wording is the template's, word for word: BIR FORM 2316 / months / SRI TAX / TOTAL; OTHER ALLOWANCES/ BONUSES: with its
fixed rows YEAR END BONUS, MID YEAR BONUS, CHILDREN ALLOWANCE, PROFESSIONAL DEV'T INCENTIVES, MEAL ALLOWANCE (other
13th-month / benefit items follow under their own names), EXCESS OF DE MINIMIS BENEFITS, TOTAL, (90,000.00), TAXABLE;
DE MINIMIS BENEFITS: rows = the benefit names (seeded RICE SUBSIDY/MONTH, UCA/YEAR, CASH GIFT, SRI, PEI, LOYALTY), LIMIT as
entered, a TOTAL under ACTUAL / LIMIT / EXCESS; GROSS TAXABLE INCOME, INCOME IN EXCESS OF 90,000 TRESHHOLD (the template's
spelling), TAXABLE INCOME, TOTAL TAX DUE, LESS : TAX WITHHELD, TAX DUE / (REFUND); IF TAXABLE INCOME IS : / TAX DUE IS:.
Only NAME: and DEPT: in the heading (as the template).
The de minimis limits are editable on **Payroll Setup → De Minimis Limits** (`GET /payroll-setup/de-minimis`,
`POST …/de-minimis/add`, `PUT …/de-minimis/update/{id}`); a payroll item counts as one through Tax Treatment
**De minimis** + its benefit (`payroll_items.de_minimis_id`). A changed limit applies on the next **Annualize**.

## GCG — GCG Quarterly Report

`GcgReportPrintService` (print type `GCG`) — a copy of the client's template **GCG_Quarterly_Template_Preview.xlsx**
(GENERAL LEDGER folder; the DBM forms are not built). Payroll Management → Year-to-Date Report → **GCG Quarter** (Q1–Q4)
+ **GCG Report**, for the tab's fiscal year; payload `{ fiscal_yr, period }`.
- **Excel** (`POST /print/gcg/excel`, the preview's Export to Excel) — the template filled: sheet "GCG Report"; A1
  "GCG Report (Q1 2026)" (merged A–AR, Arial 12 bold, centred); A2 "National Housing Authority (NHA)" (merged, bold 9);
  row 4 the template's 44 headers (bold 9, wrapped, bordered, 48 pt; "name⏎account"): EMP. NO., LAST NAME, FIRST NAME,
  MIDDLE NAME, POSITION, JOB GRADE, STEP, BASIC SALARY, PERA … Terminal Leave, NET PAY; the template's column widths;
  frozen at A5, auto-filter on row 4 (`XlsxWriter::freeze()` / `autoFilter()` / `gridLines()`, added for it).
- Rows: one per employee paid in the quarter, grouped by position (then name); a yellow bold subtotal per position
  (position in A, count in F, every column summed); a bold GRAND TOTAL (count in F, every column summed).
- **PDF** — the same sheet with every column A–AR on one line: the page is as wide as the sheet (≈ 3,270 × 1,370 pt,
  about 70 rows a page, header repeated), and the print preview opens full screen for it (`PRP_TYPES.GCG.full` →
  `.prp-full`, 98vw).
- Data: the quarter's imported monthly payroll (`fims.payroll_record_items`). A line goes to a column by its item where
  the template's code isn't an account in our chart (`ITEM_COLUMN`: 2016_CNA_IN_REF → C.N.A, LOYALTY, MEAL_SUBSIDY,
  CHILDREN'S_ALLOWANCE / _ADJ, RICE_SUBSIDY — the template's 5-01-02-170…270 / 5-01-04-040…060 aren't in the COA),
  otherwise by its 4-part account (`ACCOUNT_COLUMN`; BASIC SALARY = 5-01-01-010, Life & Retirement … PFAI = the employer
  shares 5-01-03-010…050). Earnings, refunds and employer shares add; deductions on a PS account (LWOP, undertime) take
  away. NET PAY = the payroll records' `net_amount`. PS items with no column (today MEDICAL, 3K, 50K, MYFA_2017) are
  listed below the report; loans, withholdings and recoupments aren't PS expense.
- Blank for now: JOB GRADE / POSITION (the import doesn't fill them — everyone in one blank-position group), STEP (not
  kept); columns no monthly-import item feeds (Quarters, Honoraria, Hazard, OT, PBB, SCA, PRAISE, SRI, Cashier's, GAD,
  Monetization of LC, SOA, GPAI, Laundry, Terminal Leave).
Not built (the old module had them): the report history table and DBM Forms 703-A1 / 703-A2.

## BIR2316 — Certificate of Compensation Payment / Tax Withheld (BIR Form 2316)

`Bir2316PrintService` (print type `BIR2316`, PDF only): `_shared/template/bir_2316.pdf` (September 2021 ENCS, the old ACCOUNTING template with its named fields) filled through `PrintService::fillPdfForm()`. One per **employee and fiscal year**, from the stored tax annualization (`fims.payroll_annualization` — Payroll Management → Annualization → **2316** on the row); payload `{ fiscal_yr, employee_id }`. Opens on an **Edit Form** (`prp_ffForm2316`, prefilled by `GET /print/prefill/bir2316?year=&employee_id=`) like the old income-tax-withheld 2316 window:
- **editable** — 2 period (MMDD); Part I employee TIN (from the payroll directory), RDO, registered / home / foreign address + ZIP, birth date, contact no., minimum wage earner + rates; Part III previous employer (TIN, name, address, ZIP, its taxable compensation (22) and tax withheld (25B) — items 23–28 recompute as typed); 53 the employer's signatory (prefilled CRISALYN T. HUGO from the settings / fallback) and 54 the employee, dates signed; CTC / valid ID;
- **locked** — 1 year, 5 name, Part II NHA (main employer), and every amount: 19 gross, 20 non-taxable, 21 taxable, 23 = 21 + 22, 24 tax due on 23 (TRAIN table), 25A withheld here, 26 = 28 = 24 (as adjusted, as the old form), 34 benefits ≤ ₱90,000, 35 de minimis, 36 contributions, 37 PERA, 38 total non-taxable, 39 taxable pay less contributions, 48 benefits over ₱90,000, 52 = 21. RA / TA aren't kept apart from basic pay by the import, so 40 / 41 stay blank (in 39); 29–33 (minimum wage earners) aren't computed.
Not built (old module had them): saving the edits / employee details for later years, a 2316 certificate number, the 1604-C and alphalist.

## GL — General Ledger (NHA Form No. 11)

`GeneralLedgerPrintService` + `scripts/gen_gl_docx.js` (print type `GL`). Letter portrait, Arial 9pt, no letterhead.
The layout of the books' own GENERAL LEDGER sheets (Main Office, CISFA, NGC, MPLC / PPMO workbooks — one sheet per
4-part GL account, per book):

- **Header** (repeats on every page): "NHA Form No. 11"; GENERAL LEDGER; NATIONAL HOUSING AUTHORITY (Agency);
  **Fund:** the book · **Account Code:**; **Account Title:** · **Sheet No.** (blank — filled in by hand); then
  Date (month | day) · Particulars · Reference · Debit · Credit · Balance.
- **Rows — the monthly summary, not every posting:**
  - the year, then **Jan 1 Beginning Balance** — the book's Opening Balance for the year (`fims.opening_balances` of
    the account and the SL accounts under it), on its normal side (0.00 when none);
  - per month, one line per journal, dated the month's last day, in this order, with the journal's debit and credit
    totals; the balance on the month's last line:

    | Reference | Particulars | Postings |
    |---|---|---|
    | CKDJ | Disbursements | PAYMENT JEVs from a check ("CHECK NO. …") |
    | CRDJ | Collections and Deposits (Main Office: Collections & Deposits) | JEVs journalized from a Collections report (`collection_reports.collection_jev_id` / `deposit_jev_id`) |
    | ADADJ | Various Fund Transfer (Main Office: Advice to Debit Account Disb.) | PAYMENT JEVs from an ADA / FTLA ("ADA…", "FTLA-…") |
    | GJ | Various Adjustments | every other JEV (DV setup entries, standalone JEVs) |

  - **Dec 31 Closing Entry** (GJ) — the year-end closing JEV (`jev_classification = 'CLOSING'`) on its own line; a
    legacy OPENING JEV adds to the Beginning Balance instead;
  - blank filler rows, then **"<year> Dec 31 Ending Balance"**: total debit, total credit (the Beginning Balance on its
    side) and the ending balance — the Trial Balance figure for the account and book.
- **Balance:** `debit_normal` (Asset / Expense) gives debit − credit; otherwise credit − debit. A balance against the
  normal side prints in brackets, e.g. (15,000.00).
- **Month and year of a posting = its JEV's date and fiscal year** (the accounting period), not the ledger's posting date — the ledger stamps the day the JEV was posted, so a JEV dated in March but posted in November still prints under March.
- The journal of each posting is worked out server-side from its JEV (looked up by `jev_no`); a payload line may set
  `journal` (CKDJ | CRDJ | ADADJ | GJ | CLOSING | OPENING).

**Payload:** `account_code`, `account_title`, `fund`, `book_id`, `fiscal_year`, `debit_normal`, `sheet_no`,
`opening_balance` (optional — overrides the Opening Balance lookup), `lines [{ posting_date, jev_no, doc_ref_no, debit,
credit, journal? }]`.

**Data:** the General Ledger page's `GET /general_ledger/ledger?account_code=&fiscal_yr=&book_id=` (the GL account with
its SL accounts' postings rolled in) mapped by `prp_glPayload(resp, { fiscal_year, book_id, fund })`, printed with
`prp_open(payload, { type: 'GL' })` from the header **Print ▾** menu (shown once one account is picked in the Account search) → General Ledger; the same menu's Subsidiary Ledger lists the SL sheets (see SL). **One book and one fiscal
year per sheet:** Print asks for a Book when "All Books" is selected, and for a Fiscal Year when the postings span
several.

**Books' sheets vs this form:** the wording follows the book (Main Office vs the other books, as above); the books list
the journals in varying order — this form uses the order above. An account with only an Opening Balance (no postings)
has no row in the list: pick it in the Account search, and the header Print lists its sheet ("Beginning balance only"). The books' off-form check
columns (H/I — the Trial Balance figure and the difference) are not printed.

## SL — Subsidiary Ledger

`SubsidiaryLedgerPrintService` + `scripts/gen_sl_docx.js` (print type `SL`). Letter portrait, Arial 9pt, no letterhead.
The layout of the books' own SUBSIDIARY LEDGER sheets (e.g. Main Office's "SL-MO-SAVINGS-PNB-LBP" workbook: one sheet
per bank savings account under 1-01-02-030 Cash in Bank – Savings, plus a TOP SHEET schedule):

```
<BOOK> - <GL ACCOUNT TITLE> <YEAR>                                 <Fund>   <GL code>
SUBSIDIARY LEDGER                                     <BANK  account no.>  (or the SL code)
                                                      <account name>       (or the SL title)
DATE | PARTICULARS | FOLIO | JEV# | DEBITS | CREDITS | BALANCE
<year>
JAN  | Beginning balance |       |       |        |         | <beginning>
<MON>| <explanation>     | <journal> | <JEV no.> | <debit> | <credit> |      (no running balance on the lines)
DEC  | Ending balance    |       |       | <total debits> | <total credits> | <ending>
```

- **One sheet per SL account** (a bottom-level child of the GL account in the Chart of Accounts) with postings or a
  beginning balance in the book and year; SLs with nothing are left out. The GL account's own postings (not through
  an SL) are not an SL — they are on the General Ledger sheet. Nothing at all → one blank sheet.
- **Header:** when the SL account is a bank account's sub-ledger (`fims.bank_accounts.sl_code` = the SL's account_id,
  or `account_code` = its code — set with Bank Management's GL / SL picker), the bank name + account number and the
  account name, as on the books' sheets; otherwise the SL code and title.
- **Lines:** one per posting — DATE = the month of its JEV date; PARTICULARS = the JEV's particulars, else its DV's,
  else the posting's own description; FOLIO = the journal (CKDJ check, CRDJ collections, ADADJ ADA / FTLA, GJ the
  rest — the same rule as the General Ledger form); JEV# = the JEV no. The year is the JEV's fiscal year.
- **Beginning balance** = the SL account's Opening Balance for the book and year (`fims.opening_balances`); a legacy
  OPENING JEV adds to it. **Ending balance:** total debits and credits of the lines (the beginning **not** included,
  as on the books' sheets) and beginning + the year's net. Balances against the normal side print in brackets.
- Not printed: the books' off-form check columns (bank / account no. / balance vs the TOP SHEET). The TOP SHEET
  schedule (every SL with its balance) is not built.

**Payload:** `gl_account_code`, `gl_account_title` (looked up from the first SL's parent when blank), `fund`,
`book_id`, `fiscal_year`, `debit_normal`, `ledgers [{ sl_code, sl_name, opening_balance?, lines }]` (or, for one SL:
`sl_code`, `sl_name`, `opening_balance`, `lines`); `lines [{ posting_date, jev_no, doc_ref_no, particulars, debit,
credit, journal? }]`.

**Data:**
- **General Ledger page** — the header **Print ▾** (one account picked) → *Subsidiary Ledger* lists only the book + fiscal year
  sheets where an SL under the account has postings or a beginning balance (`GET /print/gl-sheets`: `sl_postings`,
  `sl_opening`); clicking one fetches `GET /general_ledger/ledger-sl?account_code=&fiscal_yr=&book_id=` →
  `prp_glSlPayload`. The SL popup's **Print SL** prints the data it loaded.
- **Subsidiary Ledger page** (not in the sidebar): `GET /general_ledger/subsidiary-ledger` → `prp_slPayload` — one SL.

- **What an SL is:** a **bottom-level** account in `fims.chart_of_accounts` (it has a parent and no children; the
  SL tables `sl_masters` / `sl_details` were dropped). Its GL account is its parent. The SL search
  (`DisbursementVoucherService::fetchSlCodes`) and the SL ledger (`GeneralLedgerService::fetchSubsidiaryLedger` /
  `fetchAllSubsidiaryLedgers`) only take bottom-level accounts, so group accounts (e.g. "2-01-01 Payables")
  are not SLs.

**JEV:** the SL line of a JEV now carries only `sl_code` (an account code). `JevPrintService` fills its title
from `fims.chart_of_accounts`, together with the account titles.

## TB — Trial Balance

`TrialBalancePrintService` (print type `TB`). A4 portrait, Arial 9.5pt, no letterhead (its own title block). **HTML / PDF
only** — registered in `PrintService::DOCS` without a `script`, so `format: 'docx'` answers 400 ("no DOCX version").
It is the report the Trial Balance page shows, laid out like its print view and its Excel export:

- **Title block** (box): NHA logo | NATIONAL HOUSING AUTHORITY / TRIAL BALANCE [— book] / office (`MAIN OFFICE`) / as-of date |
  Pambansang Pabahay + Bagong Pilipinas.
- **Table** — Accounts · Acct. Code · Debit Balances · Credit Balances (heading repeats on every page): a bold shaded
  major-class row (Assets / Liabilities / Equity / Revenue / Expenses), the account-group row under it (bold for Assets; a
  plain row with its code for the other classes), then the accounts (indented); a **Total** row (single rule above, double
  below); then the "I HEREBY CERTIFY …" paragraph and the *Signature Over Printed Name / Head of Accounting Department* line.
- A zero prints `-` and a negative in brackets, as the Excel number format does.
- **No stranded headings:** Dompdf has no "keep with next", so the heading rows (major class / group) are printed *together
  with the first account below them* inside one unbreakable row (a nested table of the same column widths) — a heading is never
  left alone at the foot of a page. (Found by rendering a 3-page report; the plain-row version orphaned "Liabilities".)

**Payload** (all optional): `rows [{ major_group, account_group, account_group_code, account_title, account_code, total_debit,
total_credit }]`, `as_of` (the date line; default today), `book_name` (adds "— <book>"), `office`, `fiscal_yr` (file name only).
The totals are summed from the rows. File name `Trial-Balance_<year | all-years>` — the same stem the page's Excel uses.

**Data / UI** — `app/pages/trial-balance-page.php`: the single header button **Print / Export ▾** opens a menu (PDF | Excel);
the choice opens a preview modal with **Print** (PDF only) and **Download** on a bar above the preview.
- **PDF** — the page posts the rows it already loaded (`GET /general_ledger/trial-balance`) to `POST /print/tb`
  (`format: 'pdf'`); the preview is that PDF itself, so Print and Download give exactly what is shown.
- **Excel** — still built in the browser with ExcelJS (`tb_buildWorkbook()`); the preview (`tb_excelPreviewHtml()`) is an
  imitation of that sheet — keep the two in step when the workbook changes.

## FAR1 — FAR No. 1 (Statement of Appropriations, Allotments, Obligations, Disbursements and Balances)

`FarPrintService` (print type `FAR1`). **Legal landscape**, Arial 6.5pt, no letterhead, no signature block. **HTML / PDF only**
(no `script`, so `format: 'docx'` answers 400). It is the FAR 1 Reports page's table, in the colours of the GAD FAR export:

- **Title block**: NATIONAL HOUSING AUTHORITY / STATEMENT OF APPROPRIATIONS, ALLOTMENTS, OBLIGATIONS, DISBURSEMENTS AND BALANCES /
  `FAR No. 1 | Fiscal Year <year>` (purple), with a boxed `FAR No. 1` at the right.
- **Table** — two-row grouped heading (Program / Project · Appropriation · Allotment · Obligations Q1–Q4 + Total · Disbursements
  Q1–Q4 + Total · Balances: Not yet released / obligated / paid; obligations amber, disbursements red, balances teal): a purple band
  per Program, its Projects under it (name, code beneath), then a purple **GRAND TOTAL** row. A zero prints `-`, a negative in brackets.

**Payload**: `fiscal_year`, `rows [{ program_code, program_name, project_code, project_name, appropriation, allotment,
obligation_q1..q4, obligation, disbursement_q1..q4, disbursement, unreleased_appropriation, unobligated_allotment, unpaid_obligation }]`
in print order (the `data` of `GET /far_report/far1`). The grand total is summed from the rows. File name `FAR-1_<year>`.

**Data / UI** — `app/pages/far1-reports-page.php`: the header button **Print / Export ▾** (Excel | PDF) opens the preview modal
(**Print** for PDF only, **Download**). PDF = `POST /print/far1`; Excel is built in the browser (ExcelJS) from `far_sheet()`, the
same sheet model the preview (`far_excelPreviewHtml()`) draws, so the file and its preview cannot drift.

## FAR1A — FAR No. 1-A (Summary by Object of Expenditures)

`Far1aPrintService` (print type `FAR1A`). **A4 landscape**, Arial 7.5pt, no letterhead, no signature block. **HTML / PDF only**.
FAR 1's look (see FAR1 above) for the FAR 1-A Reports page's table: title block (`FAR No. 1-A | Fiscal Year <year>`), heading
Account · Appropriation · Allotment · Obligation · Disbursement · Not yet released / obligated / paid, a purple band per object class
(PS / MOOE / CO / Others) with its accounts (code + title) and a **Subtotal** row, then a purple **GRAND TOTAL**.

**Payload**: `fiscal_year`, `groups [{ object_class, accounts [{ account_code, account_title, appropriation, allotment, obligation,
disbursement, unreleased_appropriation, unobligated_allotment, unpaid_obligation }] }]` (the `data` of `GET /far_report/far1a`).
Subtotals and the grand total are summed from the accounts. File name `FAR-1A_<year>`.

**Data / UI** — `app/pages/far1a-reports-page.php`: same **Print / Export ▾** → preview modal as FAR 1; PDF = `POST /print/far1a`;
Excel built in the browser (ExcelJS) from `far_sheet()`, which the preview draws too.

## FAR3 — FAR No. 3 (Aging of Due and Demandable Obligations)

`Far3PrintService` (print type `FAR3`). **A4 landscape**, Arial 7.5pt, no letterhead, no signature block. **HTML / PDF only**.
The GAD FAR 3 export's structure on the FAR 3 Reports page's own data (unpaid RFAs / LAAs): title block (`FAR No. 3 | Unpaid as of <date>`, Agency),
then a lavender **program** banner (`program_code`, with its total) → a softer **office** banner (`rc_name`) → one row per RFA / LAA → the office **Total**,
programs and offices A–Z, and a purple **GRAND TOTAL (n)**. Columns: Payee / Contractor · RFA / LAA No. (type · project beneath) · PO / DV (DV no. and status
beneath) · Obligated on · Due since · Days · Age (0–30 green, 31–90 amber, 91–365 orange, over a year red) · RFA / LAA amount · Paid · Unpaid.
(GAD's Particulars, SARO and carry-over / current disbursement columns are not here: this data has no particulars / SARO, and Paid is one figure as of the date.)

**Payload**: `as_of` (YYYY-MM-DD), `rows [{ allocation_number | request_referrence_no, allocation_type, project_code, program_code, payee, rc_name,
po_number, dv_no, dv_status, obligated_date, due_date, days_outstanding, age_bucket, obligated_amount, paid_amount, amount }]` (the `data` of `GET /far_report/far3`).
Grouping and all totals are worked out from the rows. File name `FAR-3_<date>`.

**Data / UI** — `app/pages/far3-reports-page.php`: same **Print / Export ▾** (Excel | PDF) → preview modal as FAR 1; PDF =
`POST /print/far3`; Excel built in the browser (ExcelJS) from `far_sheet()`, which the preview draws too.

## FAR4 — FAR No. 4 (Monthly Report of Disbursements)

`Far4PrintService` (print type `FAR4`). **A4 landscape**, Arial 7.5pt, no letterhead, no signature block. **HTML / PDF only**.
The GAD FAR export's look on the FAR 4 Reports page's data: title block (`FAR No. 4 | For the month of <month year>`, Agency), a two-row heading coloured by
group (Paid this month **by** Check / ADA — lavender · **for** PS / MOOE / CO / Others — orange · Total this Month and Paid Year to Date — red · NCA Balance —
teal), one row per bank account (name, number beneath) with NCA Received · Check · ADA · PS · MOOE · CO · Others · Total this Month · Paid Year to Date ·
NCA Balance, a purple **PAYMENTS THIS MONTH (n)** banner with one row per check / ADA (mode, document no. and date · payee and DV no. · object class · amount),
and a purple **TOTAL** row. (GAD's FAR 4 is a per-programme budget layout — Current / Prior Year's Budget, Accounts Payable, Payment Mode; this form keeps the page's own columns.)

**Payload**: `fiscal_year`, `month` (1–12), `rows [{ account_name | bank_name, account_number, nca_received, checks, ada, ps, mooe, co, others,
total_month, disbursed_to_date, nca_balance }]`, `details [{ mode CHECK | ADA, doc_no, doc_date, payee, dv_no, object_class, amount }]` (the `data` and
`details` of `GET /far_report/far4`). The total row is summed from the rows. File name `FAR-4_<year>-<month>`.

**Data / UI** — `app/pages/far4-reports-page.php`: same **Print / Export ▾** (PDF | Excel) → preview modal as FAR 3; PDF = `POST /print/far4`; Excel built
in the browser (ExcelJS) from `far_sheet()`, which the preview draws too.

## SOF — Status of Funds (one SARO)

`StatusOfFundPrintService` (print type `SOF`). A4 portrait, Helvetica 8pt, no letterhead (its own title block). **HTML / PDF** (and **Excel**, below) — registered without a `script`, so
`format: 'docx'` answers 400. The client's per-SARO `for print` sheet: left-aligned title (NATIONAL HOUSING AUTHORITY / STATUS OF FUNDS FOR <SARO description> / (In Million Pesos) /
As of <today> / optional *Region* — the RC's name), a ruled table PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED · ACCOUNTS PAYABLE (heading repeats on every page): the SARO and
each NCA, **TOTAL**, *Obligations:* with one row per RFA / LAA, **Total**, **B A L A N C E**, then Prepared / Reviewed / Noted by. Million pesos to three decimals, a negative in brackets,
a zero left blank on an RFA row. The payload's `unit` (2026-12-09: `P` the full amount in pesos, to the centavo · `K` thousand pesos · `M` million pesos — the default, the sheet's own · `B` billion pesos; anything else is `M`) sets the unit: the "(In … Pesos)" line and every amount follow it (million / billion → 3 decimals, thousand / full amount → 2), and in pesos the three amount columns are widened so a full amount fits. The Status of Funds page's dialog has the picker.

**Excel** (2026-12-21 — the dialog's **Download Excel**; the Status of Funds sheet was PDF-only since 2026-11-29, Excel was added back on request, the PDF layout is untouched) — `POST /print/sof/excel` (`app/routes/print.php`, like `/print/gcg/excel`; same JWT + access middleware, same payload as the PDF minus `format`) → `{ success, filename, mime, data: <base64 .xlsx> }`; `StatusOfFundPrintService::xlsx(model())` through `XlsxWriter`, so it is built from the SAME `model()` as the PDF (the totals, payable and balances are the ones the PDF prints). One worksheet "Status of Funds", A4 portrait, fit to one page wide: the title block, then PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED · ACCOUNTS PAYABLE with the SARO / NCA rows (label merged over A:C), TOTAL, *Obligations:*, one row per RFA / LAA, Total, B A L A N C E, the note and the Prepared / Reviewed / Noted by lines; every table cell has a thin border. An amount is a **number** in the unit of the print (49.910 in million pesos, 49,910,000.00 in pesos — the cell holds what it shows, so it adds up in Excel and agrees with the "(In … Pesos)" line), shown to the unit's decimals with a negative in brackets; a row's own zero is an empty cell, as on the PDF. Text is written as inline strings, so a payee that starts with `=` stays text. File name `Status-of-Funds_<SARO no.>[_<RC>].xlsx`.

**Payload**: `saro { reference, description, date, amount }`, `ncas [{ reference, date, amount }]`, `obligations [{ number, payee, particulars, obligated, disbursed }]`, optional `rc_name`,
`as_of` (default today), `note`. The payable, totals and balances are worked out here from the rows. File name `Status-of-Funds_<SARO no.>[_<RC>]`.
**Data / UI** — `status-of-fund-page.php` (a click on a SARO row of the register, or the header **Print Statement**): `GET /status_of_fund/saros` + `GET /status_of_fund/statement/{id}?rc_id=` →
`POST /print/sof`; the preview is that PDF itself, with **Print**, **Download PDF** and **Download Excel** (`POST /print/sof/excel`; on as soon as the statement is loaded — it does not wait for the PDF and still works if the PDF fails; off while a statement is loading or its own file is being prepared; a failure is said above the PDF, which stays). The obligations are the RFAs / LAAs **connected** to the SARO (its number picked on the RFA form — exact), plus the RFAs / LAAs on the lines of the supplemental budgets linked to
the SARO, or — with none — those that name no SARO matched by its Sub-Program; and the RC filter: `system_docs/modules/STATUS-OF-FUNDS.md`.

## DUE — List of Due and Demandable Accounts Payable (one SARO)

`DueAccountsPayablePrintService` (print type `DUE`, 2026-12-21 — the Status of Funds page's second report, asked for with the `DUE-P20.000` tab of the client's "BUKIDNON AIRPORT - August 2026.xls" as the layout). **A4 landscape**, Arial, no letterhead (its own title block); **HTML / PDF** (`POST /print/due`, the generic route) and **Excel** (`POST /print/due/excel`, like `/print/sof/excel`); no DOCX (`format: 'docx'` answers 400). Same payload as SOF — the statement the page already loaded — so the dialog switches between the two reports without loading anything again.

Layout, as the tab: a left-aligned title block (List of Due and Demandable Accounts Payable / Other Executive Offices / NATIONAL HOUSING AUTHORITY / Fund: / As of <today> / In Million Pesos, plus a *Region* line when one is picked), then one ruled table — **Priority No. · Program/Project · Sub-Project · Name of Creditor · Name of Obligation · Obligation No. · SARO No. · GAA · Obligation · Payment · Gross Amount · Tax · Other Deductions (10% Ret. · Liquidation of Mobilization Fee) · Net Amount** (the heading repeats on every page). First the SARO block (the SARO's title under Program/Project, its number, GAA `CY <fiscal year>`, then `dtd mm-dd-yy` and its amount), then **Total**, then one row per RFA / LAA: creditor = the payee, name of obligation = the RFA / LAA's particulars, obligation no. = its number, Obligation = what it obligated, Payment = what has been disbursed against it, **Gross = Obligation − Payment**, **Net = Gross − Tax − Other Deductions**; then Prepared by / Reviewed by / Certified Correct, each with the sheet's warranty statement. Priority No. and Sub-Project are columns of the sheet that FIMS has nothing for: printed empty.

Rules (checked against the P20.000 tab: with the 10% retention it types by hand on LAA 0039 the report reproduces the tab's Total 20.000 / 19.950 / 0.050 / 0.000 / 1.862 / 0.000 / (1.812) and its rows):
- **Only what is still due is listed** — an RFA / LAA with Gross 0 and Net 0 is left out (the client hides LAA 0041 of that tab by hand; on its P41.000 tab the paid rows are shown — the report follows the tab asked for). **Total counts every RFA / LAA, listed or not**, as the sheet's does; a line under the table says how many were left out ("1 obligation with nothing due (fully paid) is not listed; the Total counts it."). None listed: "Nothing is due and demandable under this SARO … every obligation has been paid." / "No RFA / LAA is obligated under this SARO."
- **Tax, 10% Ret. and Liquidation of Mobilization Fee** are printed only when the payload gives them (`tax`, `retention`, `mobilization` on an obligation, in pesos) — FIMS keeps no figure for what will be withheld from the UNPAID part (the sheet's retention is typed by hand, `=Obligation*0.1` on the rows it applies to — on P20.000 that is LAA 0039, which is fully paid, so its Net is negative; `disbursement_voucher_deductions` / the ATC lines are what vouchers already withheld, a different thing). So the Status of Funds dialog has a panel for them (below): the user types them as the client does; with nothing typed they are blank and Net = Gross. Gross, Net and the totals are always worked out in `model()`. A row is listed when its Gross **or its Net** is not 0, so a paid LAA with a retention is listed, as on the sheet.
- Amount Unit as SOF (`P` · `K` · `M` default · `B`, `StatusOfFundPrintService::UNITS`); a negative in brackets; a row's own Tax / deductions are blank when zero. **Excel**: one sheet "Due and Demandable", A4 landscape one page wide, thin borders, amounts as numbers in the unit (49.910 in million pesos), text as text.
- Signatories: optional `prepared_by` / `reviewed_by` / `certified_by` ("NAME — Title"); by default Prepared and Reviewed are left to sign (with *Financial Planning and Control Division*, and *Division Manager* under Reviewed) and Certified Correct is the FMD Department Manager (`PrintService::signatory()` — the name from the role, else the app's default). `fund` (after "Fund:", blank by default, as the sheet), `as_of` and `note` are optional too. File name `Due-and-Demandable_<SARO no.>[_<RC>]`.

**Data / UI** — `status-of-fund-page.php`: the statement dialog's **Report** list (first of its pickers): *Status of Funds (SARO statement)* — the default every time the dialog opens — or *List of Due and Demandable Accounts Payable*. Picking one prints the statement already loaded again as that report (title, the info line above the PDF, the preview, **Print**, **Download PDF** and **Download Excel** all follow it); the SARO, Region and Amount Unit pickers keep working under either. Under the DUE report a **Tax and Other Deductions** panel lists EVERY RFA / LAA of the statement (fully paid ones too) — Obligation No., Creditor, Obligation, Gross Amount (Obligation − Payment, the working on hover), then fields for **Tax**, **10% Ret.** and **Liquidation of Mobilization Fee**, and the row's **Net Amount**. Amounts are typed in **pesos** whatever the Amount Unit is (commas, a peso sign and spaces are accepted; rounded to centavos; blank = none; text or a negative is refused with a red field and a message). The **10%** chip fills the retention with 10% of the row's OBLIGATION (the sheet's `=I*0.1`); a second click takes it off. **Clear all** empties the panel. Typing disables Print / Download PDF at once and the report is printed again about half a second after the last change (several fields in a row cost one request); Download Excel sends what is typed at the click. What is typed is kept while the dialog stays on that SARO — another report, Amount Unit or Region keeps it (keyed by the RFA / LAA's `allocation_id`) — and is NOT saved: closing the dialog or picking another SARO clears it. The Status of Funds statement is sent without them. Doc: `system_docs/modules/STATUS-OF-FUNDS.md`.

## BS — Balance Sheet (Statement of Financial Position)

`BalanceSheetPrintService` (print type `BS`). A4, Arial, no letterhead (its own title block). **HTML / PDF only** (no `script`
in `PrintService::DOCS`, so `format: 'docx'` answers 400). It prints whichever **View** the Balance Sheet page is showing:

| View | Columns | Page |
|---|---|---|
| Detailed / Condensed | Account Title · Current Year · Prior Year (As Restated) · INCREASE (DECREASE) | portrait |
| Consolidated | Accounts · one column per book · TOTAL | landscape (more than 4 columns) |

The model sets `orientation`; `PrintService::print()` uses it ahead of the form's `DOCS` entry (`$model['orientation'] ??
$cfg['orientation'] ?? 'portrait'`), because the layout depends on the data. Column widths follow the column count
(`TITLE_SHARE`).

- **Title block**: NHA logo | the page's title lines (agency, statement title, book / office or "As at …", date, "(In Philippine
  Peso)") | Pambansang Pabahay + Bagong Pilipinas; then the table, the "I HEREBY CERTIFY …" paragraph and the signature line.
- **Filter:** when the page's **GL Account** (account types) filter is on, the title block carries one more line after the date,
  e.g. "GL Account: Asset, Liability". The Excel sheet shows the same line.
- **Rows** follow the page's own styling (`.fims-report-table-*`): `major` section band, `group` (shaded, uppercase), `subgroup`
  (bold, indented), `account` (indented), `contra` (italic), `netvalue` (bold, ruled above), `subtotal` (bold, ruled above),
  `grand` (shaded, ruled above and below). A zero prints `-`, a negative in brackets.
- **No stranded headings:** `major` / `group` / `subgroup` rows are printed *together with the next row* inside one unbreakable
  row (nested table of the same widths) — Dompdf has no "keep with next".

**Payload:** `lines [{ text, bold }]`, `columns [string]`, `rows [{ kind, title, values [number|null] }]` (one value per amount
column; an unknown `kind` prints as `account`), `fiscal_yr`, `view` (file name only). File name
`Balance-Sheet_<year>_<view>` — the same as the page's Excel.

**Data / UI** — `app/pages/balance-sheet-page.php`: the single header button **Print / Export ▾** → menu (PDF | Excel) → preview
modal with **Print** (PDF only) and **Download** above the preview; the Excel preview is centred.
- One source: `bs_sheetModel()` reads the table on screen once (title lines, headings, rows with their classes, amounts parsed back
  to numbers). The **PDF payload** (`bs_printPayload()`), the **Excel preview** (`bs_excelPreviewHtml()`) and the **workbook**
  (`bs_buildWorkbook()`, ExcelJS, in the browser) are all made from it, so they can't disagree. Works for the sample-data
  preview (`balance_sheet = true`) too.
- **PDF** — posted to `POST /print/bs` (`format: 'pdf'`); the preview is that PDF itself, so Print and Download give what is shown.

## IS — Income Statement (Statement of Financial Performance)

`IncomeStatementPrintService` (print type `IS`). The Balance Sheet's layout — same title block, Views (Detailed / Condensed
portrait; Consolidated landscape), row kinds and payload — so it calls `BalanceSheetPrintService::model()` / `html()` and changes
only the certification wording ("… Statement of Financial Performance … revenue earned and expenses incurred …") and the file
name `Income-Statement_<year>_<view>` (the same layout-sharing as the CAF → CBA). `BalanceSheetPrintService::model()` takes
`$filePrefix` and `$certification` for this and keeps the model's `certification` for `html()`; `PrintService` still calls
`model($payload)` alone, so the Balance Sheet prints as before. HTML / PDF only. The `grand` rows are the running
**Surplus (Deficit)** checkpoints (from current operations / before subsidy / after subsidy).

**UI** — `app/pages/income-statement-page.php`: the same single **Print / Export ▾** button → PDF | Excel → preview modal
(Print / Download above the preview, Excel preview centred) as the Balance Sheet; `is_sheetModel()` is the one source for the PDF
payload, the Excel preview and the workbook. Excel keeps its own indents (accounts two levels, subgroups one).

## SC — Statement of Changes in Net Assets/Equity

`StatementOfChangesPrintService` (print type `SC`). The Balance Sheet's layout again (delegates to `BalanceSheetPrintService`),
portrait: **Description · Consolidated (or the picked book) · NHA (Main Office)**. The page's Prior Year column is never filled
in, so it is in neither the Excel nor the PDF. Section bands (`BALANCE AT JANUARY 1`, `CHANGES IN NET ASSETS/EQUITY`, `BALANCE AT
DECEMBER 31`) are `major`, the lines `account`, "Net Changes" `subtotal`, the closing balance `grand`. Own certification wording,
column widths `[56, 22, 22]` (payload `widths` overrides) and file name `Statement-of-Changes_<year>`. HTML / PDF only.

**UI** — `app/pages/statement-of-changes-page.php`: the single **Print / Export ▾** button → PDF | Excel → preview modal;
`sc_sheetModel()` is the one source for the PDF payload (`POST /print/sc`), the Excel preview and the workbook. A "—" (no NHA
figure for that book) is a blank cell in both.

## CF — Statement of Cash Flows

`CashFlowPrintService` (print type `CF`). The Balance Sheet's layout (delegates to `BalanceSheetPrintService`), portrait:
**Particulars · Note · Current Year · Previous Year**. The Note column is narrow, centred and blank — the page never fills it
(the printed form leaves it for note numbers) — so the payload sends it as blank. Rows: the three activity headers `major`;
the lines `account`; the lines under "Disbursements made for:" `detail` (one level deeper); section totals `subtotal`; the Net
Increase and Ending rows `total`. Own certification wording and file name `Statement-of-Cash-Flows_<year>`. HTML / PDF only.

**UI** — `app/pages/cash-flow-page.php`: the same button / menu / preview modal; `cf_sheetModel()` is the one source for the PDF
payload (`POST /print/cf`), the Excel preview and the workbook.

**Shared layout additions** (made for SC / CF, harmless to BS / IS — a payload that sends none of them prints as before):
- row kind `detail` (an `account` indented one level further) and `total` (a `grand` row in normal case, not capitals — the page's
  `fims-report-table-normalcase`);
- optional payload `widths` (percent per column) and `aligns` (`left` | `center` | `right` per column); a list that doesn't match
  the column count, or has a bad entry, is ignored (default split).

## Requirements

- Node on the PHP host (Dockerfile installs it) and the `docx` npm package —
  listed in `package.json` / `package-lock.json`, so `npm install` brings it.

## Module integration

Where each form prints from (every page includes
`app/pages/readone/print-preview-readone.php` with `include_once`). The
record → payload mappings live **once**, in that partial, next to `prp_open()`:
`prp_dvPayload(dv)`, `prp_jevFromDv(dv)`, `prp_iarPayload(rec, po)`,
`prp_jevFromProforma(poNumber, receipt)` — a page that prints the same record
calls the same helper.

| Module page | Button | Form | Data |
|---|---|---|---|
| Memo Request — `form/budget-allocation-form.php` | Print Preview | CBA / RFA / LAA / CFA (by `allocation_type`) | the form on screen (`printCBA()`) |
| Purchase Orders — `po/page.php` (row) and `po/readone.php` | Print | PO | `{ po_id }` — PurchaseOrderPrintService loads the PO |
| Disbursement Vouchers — `voucher/readone.php` (`voucher.php`'s view modal) | Print | DV | `GET /voucher/read/{id}` → `prp_dvPayload` (its JEVs print from the Journal Entry Voucher register) |
| Journal Entry Vouchers — `journal-entry-voucher.php` (row) | Print | JEV | the row's DV (`/voucher/read/{dv_id}`) → `prp_jevFromDv` |
| General Ledger — `general-ledger-page.php` (header **Print ▾**, shown once one account is picked in the Account search) | Print ▾ → **General Ledger** | GL (NHA Form No. 11) | the menu lists only the **book + fiscal year sheets that have data** for that account (`GET /print/gl-sheets` → `GeneralLedgerPrintService::availableSheets`: postings or an Opening Balance, honouring the Fiscal Year filter); clicking one prints it — that account's ledger for that book and year (`GET /general_ledger/ledger`) → `prp_glPayload`; needs one Book (→ Fund) and one Fiscal Year; Beginning Balance = the book's Opening Balance |
| General Ledger — `general-ledger-page.php` (header Print ▾ → **Subsidiary Ledger** — lists the book + year sheets with SL data; or the SL popup's Print SL) | Subsidiary Ledger / Print SL | SL | `GET /general_ledger/ledger-sl` (that book and year) → `prp_glSlPayload`: a sheet per SL with postings, plus the GL account's own postings; Book → Fund |
| Subsidiary Ledger — `subsidiary-ledger-page.php` (not in the sidebar; header, shown once one SL code is picked) | Print | SL | the loaded ledger (`GET /general_ledger/subsidiary-ledger`) → `prp_slPayload`: one SL, one sheet; Book → Fund; GL account = the SL account's parent (looked up) |
| Trial Balance — `trial-balance-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | TB (PDF) | the rows the page loaded (`GET /general_ledger/trial-balance`) → `POST /print/tb`; Excel is built in the browser (ExcelJS) from the same rows |
| FAR 1 — `far1-reports-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | FAR1 (PDF) | the rows the page loaded (`GET /far_report/far1`) → `POST /print/far1`; Excel is built in the browser (ExcelJS) from the same rows |
| FAR 1-A — `far1a-reports-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | FAR1A (PDF) | the groups the page loaded (`GET /far_report/far1a`) → `POST /print/far1a`; Excel is built in the browser (ExcelJS) from the same data |
| FAR 3 — `far3-reports-page.php` (header **Print / Export ▾**) | Excel / PDF → preview → Print / Download | FAR3 (PDF) | the rows the page loaded (`GET /far_report/far3`) → `POST /print/far3`; Excel is built in the browser (ExcelJS) from the same rows |
| FAR 4 — `far4-reports-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | FAR4 (PDF) | the accounts + payments the page loaded (`GET /far_report/far4`) → `POST /print/far4`; Excel is built in the browser (ExcelJS) from the same data |
| Status of Funds — `status-of-fund-page.php` (a click on a SARO row, or the header **Print Statement**) | the SARO clicked (the picker can change it; optionally an RC) → preview → Print / Download PDF | SOF (PDF) | `GET /status_of_fund/statement/{id}?rc_id=` → `POST /print/sof`; no Excel |
| Balance Sheet — `balance-sheet-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | BS (PDF) | the table on screen (any View) via `bs_sheetModel()` → `POST /print/bs`; Excel is built in the browser (ExcelJS) from the same model |
| Income Statement — `income-statement-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | IS (PDF) | the table on screen (any View) via `is_sheetModel()` → `POST /print/is`; Excel is built in the browser (ExcelJS) from the same model |
| Statement of Changes — `statement-of-changes-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | SC (PDF) | the table on screen (Consolidated or one book) via `sc_sheetModel()` → `POST /print/sc`; Excel is built in the browser (ExcelJS) from the same model |
| Statement of Cash Flow — `cash-flow-page.php` (header **Print / Export ▾**) | PDF / Excel → preview → Print / Download | CF (PDF) | the table on screen via `cf_sheetModel()` → `POST /print/cf`; Excel is built in the browser (ExcelJS) from the same model |
| IAR Module — `iar-module.php` (row; pro-forma view) | Print IAR; Print JEV | IAR; JEV | the row (IAR header + delivery lines) + its PO (`/purchase-order/all?search=`) → `prp_iarPayload`; the delivery receipt's pro-forma → `prp_jevFromProforma` |

DV deductions print with the withholding taxes (ATC lines) under the
particulars; JEV account titles are filled in server-side from
`fims.chart_of_accounts` (`JevPrintService::accountTitles()`); the IAR's date
inspected is the latest delivery, and it is a complete delivery when the
delivered amount reaches the PO total.

## Next (not done)

- **Done — Memo Request:** the memo request form
  (`app/pages/form/budget-allocation-form.php`, the modal of `memo-req-page.php`)
  prints through this preview: **Print Preview** → `printCBA()` builds the payload
  from the form and calls `prp_open(payload, { type })` — `allocation_type` CBA →
  CBA (CO / COE), RFA → RFA, LAA → LAA, CFA → CFA; a Regional / District
  requesting office prints the regional CBA. Still open there: the LAA's
  FOR / THRU (no fields on the form yet — prints "Dear Sir/Madam"), the CO
  "Sources of Fund" line (only when a budget line has a Type of Fund), and a Print
  action on the list rows (the list's records keep their amounts in
  `line_transaction`).
- **Done — PO, DV, JEV, IAR:** see "Module integration" above. Not printed by
  those modules yet: the DV's FPA / OBJECT CODE columns and its budget ledger
  (OBLIGATION prints the RFA number), the IAR's inspector / signatories and inspection status (no data —
  prints blank / complete-by-amount), the PO readone (no PHPMaker route serves
  `po/readone.php`, so its Print isn't reachable until one does).
- Call `prp_open(..., { type: 'LV' })` from the LV module once it exists.
- Call `prp_open(..., { type: 'FTLA' })` / `{ type: 'FTLAREQ' }` from the fund
  transfer pages once they exist.
- Next: the Payroll / Check / Replenishment DV variants — see "Adding a form" above.
