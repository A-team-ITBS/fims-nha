# Financial Monitoring Report (FMR)

Page `app/pages/fmr-page.php` (menu: **Reports → FMR**), preview dialog `app/pages/readone/fmr-preview-readone.php` (`window.fmrPreview`), service `app/services/FmrService.php`
(+ `XlsxWriter.php`, Dompdf), routes `app/routes/fmr.php`. SRS reference: FMD §1.1.2.7 *FMR Generation*. Read-only, and **nothing is stored** — there is no FMR table, no FMR number, no
history and no status (Draft / For Review / Approved / Submitted): a report is generated from the COB every time it is asked for.

The page is the old FMR page (FMD app, `fmr-page.php`) rebuilt on the new COB. It keeps its seven reports, their names and their layouts; what it does not keep is listed under
[Not in this version](#not-in-this-version), and **where each figure now comes from is the part to read** — see [Where the figures come from](#where-the-figures-come-from).

## The page

KPI cards, then one card to configure a report, then **Preview Report**.

- **KPI cards** (for the Fiscal Year range chosen below; amounts in full pesos): Approved Requests, Revised Budget, Funds Obligated, Funds Disbursed, Accounts Payable, Unobligated Balance,
  Utilization Rate (Funds Obligated ÷ Revised Budget, with a bar) and Outstanding CBA.
- **Report Configuration**: **Fiscal Year From / To** (the fiscal years that have approved data, oldest first; both open on the newest; given the wrong way round they are swapped),
  **Number Format** (Up to Last Centavo / In Thousands / In Millions / In Billions — remembered per browser), **Detail** (how far down the report goes, deepest by default; it follows the report
  chosen and each report's choice is remembered) and **Report Title** (printed under the heading; it follows the fiscal year until it is typed over).
- **Financial Components**: the seven reports, one to pick.
- **Preview Report** opens the dialog: **Report** (the on-screen look) and **Print Preview** (the print sheet in a frame, exactly as it prints), with **Print**, **Export to PDF** and **Export to Excel**.
  The exports ask for exactly what the preview was drawn from and stay off while it loads or when it is empty. Reset goes back to the newest fiscal year, the first report and the default title.

## The seven reports

| Report (`report=`) | Tree | Columns |
|---|---|---|
| **Funds Raised by Source** (`fundsraised`) | Type of Fund → Component → Sub-Component → Program → Sub-Program → Project | Revised Budget, Funds Raised, % to Budget, % to Total Accom. |
| **Funds Obligated and Balances by Source** (`fundsobligated`) | by Source | Revised Budget, Funds Raised, Funds Obligated, Funds Disbursed, % to Total, % Obligated vs. Funds Raised, % Disbursed vs. Obligated, Balance, % to Funds Raised, % to Total Accom. |
| **Funds Obligated by Use** (`obligatedbyuse`) | Component → Sub-Component → Program → Sub-Program → Project (the `use` layout) | Revised Budget, Funds Raised, Obligated (Total, RFA Approved, LAA Issued), % to Budget, % to Total Actual |
| **Funds Disbursed by Use** (`disbursedbyuse`) | by Use | Revised Budget, Funds Raised, Obligated, Disbursed, % to Funds Raised / Obligated / Disbursed |
| **Funds Raised vs Target** (`fundsvstarget`) | by Source | Revised Budget, Funds Raised, Difference, % of Raised over Budget (zero prints as 0.00, percents with %) |
| **Status of Funds** (`statusoffunds`) | by Source | Revised Budget, Funds Raised, Funds Utilized, Fund Balance, % of Utilized/Raised, Funds Disbursed, % of Disbursed/Utilized, Accounts Payable |
| **Status of Corporate and Other Receipts** (`corpreceipts`) | the Corporate Receipt fund only: Component → Sub-Component → Program | Funds / Cash, then Obligations / Payments — the printed form: I. Corporate and Other Receipts, II. Obligations/Disbursements, Balance after Obligation/Payment |

Every report is the COB's own roll-up (`CobService::rollup()`), so it shows **only Approved** budget requests, only what the caller's RC may see, for the Fiscal Year range, and every row foots to the
one above it. A first row **TOTAL** comes before the tree. A program with no Sub-Program has no Sub-Program row (its projects sit one step in). A line with no Type of Fund / Component / Program is kept, as
*Unassigned* / *No program* / *No project*, and sorted last. With several fiscal years in the report a project carries its year (`· FY 2026`), because a long-running project is budgeted every year.

**Sub-Components** are a level under every Component, named and ordered as in the COB's Generate Report (Project Development — its carry-over and new-works Sub-Components are one row —, Housing Support, Land
Acquisition, Other Project-Related Capital Outlay, NHA Building Construction and Repair, Equipment, Personnel Services, MOOE; any other name title-cased after them), and *No Sub-Component* (last) for a line
that has none. **COE stops at its Sub-Components** — *Personnel Services*, *MOOE* — because a COE budget request has no program and no project; every other component goes on from its Sub-Components to Program →
Sub-Program → Project. In the by-Use reports the rows under a Component are drawn plain, not bold, like the COB sheet. The amounts do not move: it is the same lines cut one level finer, and every row still foots.

*Detail* is "down to" a level: for the by-Source reports Type of Fund → + Component → + Sub-Component → + Program → + Sub-Program → + Projects; for the by-Use ones Component → + Sub-Component → + Program →
+ Sub-Program → + Projects; the corporate report has three (Component, + Sub-Component, + Program). The Detail list on the page is built from these, so it gained a *+ Sub-Component* choice and the
deepest one is still the default.

## Where the figures come from

The old FMR was built on the old COB preparation's **fund balance, carry-over obligations and new funds**, and on its own obligation and voucher tables. None of those has a source in the new system
(see COB-MONITORING.md, "Not in this version"). The figures are therefore read off the COB like this — a choice made when the page was rebuilt, and **the one thing to revisit** when real
funds-raised data exists:

| Figure | What it is now | COB column |
|---|---|---|
| **Revised Budget** | the Revised Amount of the approved budget (the "target") | `revised_amount` |
| **Funds Raised** | **the same Revised Amount** — nothing records funds raised apart from the budget. So *% to Budget* is 100 and the *Difference* of "Funds Raised vs Target" is nil until a real source exists. `FmrService::fundsRaised()` is the one place to change | `revised_amount` |
| **Funds Obligated** (Funds Utilized) | what approved RFAs and issued LAAs have drawn from the CBAs. An *outstanding* CBA is a reservation, not an obligation, so it is not in it | `rfa_approved + laa_issued` |
| **Funds Disbursed** | what the disbursement vouchers of those RFAs / LAAs have disbursed (cancelled / rejected vouchers count for nothing) | `disbursement` |
| **Balance** / Fund Balance | Funds Raised − Funds Obligated (the unobligated balance — *not* the COB's Budget Balance, which also takes off outstanding CBAs) | derived |
| **Accounts Payable** | Funds Obligated − Funds Disbursed | derived |
| percents | whole numbers, as on the printed report; 0 when the divisor is 0 | derived |

The reports say so themselves: each carries a line under its notes naming what Funds Raised / Obligated / Disbursed are.

## Print sheet, PDF and Excel

- The **print sheet** (`FmrService::printHtml()`) is a complete page — plain black on white, dotted row lines, the tree indented, bold group rows, a thin gap above each block, a header repeated on every page —
  portrait or landscape as the old report was (`orient`). The Print Preview frame shows it and **Print** prints that frame. The **PDF** (Dompdf, A4, "Page X of Y") is laid out from the very same HTML, so what
  is previewed is what prints. The percent widths of the first header row are what Dompdf honours. The page has a **12 mm margin on all four sides**: the print sheet resets `body`'s margin but must **not**
  reset `html`'s, because Dompdf applies the `@page` margin to the root `<html>` element — `html{margin:0}` made the PDF come out with no margins (the table ran to the paper's edge and the last rows of a
  page printed under the "Page X of Y" footer). The figure columns are sized from the figures the report really prints (`FmrService::fitPrint()`): the widest text of each column, in DejaVu Sans, **bold
  where its row is bold** (the totals are the biggest figures), plus the cell padding — never less than the layout's own width. That holds a 34-billion-peso budget to the centavo (17 characters) and several
  fiscal years added up (`102,806,535,005.40`, 18). If the columns would leave the tree column under 150 pt, the font is shrunk a quarter point at a time (to 5.5 pt) until they fit — Dompdf never squeezes a
  number, it overflows onto its neighbour. The result is stored on the model as `print_pt` and `col_w`.
- The **on-screen report** (`reportHtml()`) is the navy-cover look, rows tinted by level, scrolling inside its box.
- **Excel** (`XlsxWriter`, one sheet named after the report): title lines, the same two header rows merged as on the print sheet, indented rows, bold where the report is bold. Cells keep the **full peso
  value**; the number format only scales what is shown (a trailing comma divides by 1,000), so a Millions workbook still sums correctly. A zero shows as a dash (0.00 on "vs Target"), a negative in brackets.
- Files are named `FMR_Funds_Raised_by_Source_FY_2026_20261130.pdf` (report, fiscal year, date).
- A **PDF over 600 rows is refused** (413, with advice to choose a shallower Detail or a narrower range): Dompdf keeps the whole table in memory (see COB-MONITORING.md). Excel has no limit, and the
  Print Preview and Print have none either. The on-screen preview shows every row.

## How it works

- `GET /fmr/options`, `GET /fmr/summary`, `GET /fmr/report` — see `app/routes/README.md`. Filters are the COB's (`CobService::normalizeFilters()`); the FMR page sends `fiscal_yr_from` / `fiscal_yr_to`, which the
  COB gained for it (a range of years, either end optional; `fiscal_yr`, when sent, still wins).
- `CobService` gained one layout for the FMR, **`use`** (Component → Program → Sub-Program → Project, no Type of Fund between), and the range filter. Nothing the COB page shows changes.
- `FmrService::build()` calls `rollup(..., $withSubComponents = true)` (the last argument; the `fund_source` and `use` layouts only). Every Component's children are then `subcomponent` nodes (read off the
  line's Sub-Component, `fims.sub_component_type`, labelled by `CobService::subLabel()` — the Generate Report's names), a COE one cut off there and every other one going on to the program levels. Off by
  default, so the COB page, the COB report and the RFA / LAA Monitoring get the tree they always had; with it on, every figure of every node is the same as without (checked).
- `FmrService::report()` answers `json` with the report's header, `row_count`, `has_data`, `report_html` and `print_html` (the rows themselves stay on the server), or the file as `{ filename, mime, data: base64 }`.

## Who sees what

Same rule as the COB and the Budget Request list (`GlobalService::getUserRcScope()` / `resolveBudgetReqRcFilter()`): a user with an RC sees that RC and its descendants; a superadmin or a user with no RC
sees every RC; the central review RC (FMD) sees every RC when the request carries `central=1` — the page always sends it, the server honours it only for FMD. Page access is the existing `fmr-page.php`
permission (menu *FMR*).

## Not in this version

What the old FMR page had that this one does not:

- **History** — the saved reports (`fmd.fmr_reports`), FMR numbers, the Draft / For Review / Approved / Submitted status and its changes, the filters and the DataTable over them, delete. There is no table; a
  report can be generated again at any time, from the same filters.
- **Report Type** (Monthly / Quarterly / Annual / As Needed) and the report **period** (start / end dates) — they were attributes of a saved record. A report is for a Fiscal Year range; the "As of" date of the
  corporate report is the day it is generated, because the COB figures are live.
- **Beginning Balances** (Carry-over Obligations, Fund Balance) and **New Funds** sections above the by-Source tree, the Carry Over / Current split of *Obligated by Use* (it is RFA Approved / LAA Issued now), and
  *Classification* as a level of the by-Use tree — they have no source.
- The corporate report's **receipts detail** (A. Per AMD's Collection Report and the lines beneath it) and its **Cash** column: still the printed form's blank lines, with the same warning, because nothing records
  them.
- The report is built by the server (Dompdf / `XlsxWriter`), not in the browser with pdfmake / SheetJS.
