# Remittance List (Deductions) — UI and current process

Reference for analysis / modification. Describes how the page works **today**.

| | |
|---|---|
| Page | `app/pages/remittance-list-page.php` (Reports menu) |
| API routes | `app/routes/remittance_list.php` (REST, under `/api/remittance-list/...`) |
| Business logic | `app/services/RemittanceListService.php` |
| DV form (modal reused from Voucher page) | `app/pages/voucher/form.php` → `vf_openForDvRemit(period)` |
| BIR form preview (PDF) | `app/pages/readone/print-preview-readone.php` → `prp_open(...)` |
| Stack | PHPMaker 2024 (PHP) page, vanilla JS (prefix `rl_`), PostgreSQL (`fims.*` schema), JWT-protected REST API |

---

## 1. What the page is for

It answers one question: **"How much tax did we withhold in month X, and has it been paid to BIR yet?"**

When a Disbursement Voucher (DV) pays a vendor, tax is withheld from the vendor (EWT, withholding VAT, percentage tax). That money is owed to BIR. Once a month, **Accounting creates ONE Remittance DV** that pays BIR all the taxes withheld that month, for every vendor. This page is where that DV is prepared from.

The page itself never queries the DB directly. Everything comes from the REST API.

---

## 1a. Three tabs (added 2026-12-10)

The page follows Accounting's **REMITTANCE LIST AND ALPHALIST** workbook, and its month is the workbook's: **the month is the date of the voucher's check** (the latest check not cancelled / voided / spoiled — its check date, else the day it was prepared), because tax is withheld when the supplier is paid. Until a check is prepared the **DV date** stands in, so a voucher still at FOR_TREASURY can move to its check's month once the check is prepared (`payDateSql()`; the Year filter is the year of that date).

| Tab | What it is | Workbook sheets | API |
|---|---|---|---|
| 1 · Summary | Total + Create DV, one card per tax (Withholding VAT · Percentage Tax · EWT — the workbook's order), then the workbook's SUMMARY table titled `BIR REMITTANCE — MONTH`: per tax its ATC rows (ATC with its nature of payment under it · RATE · TAX BASE · TAX) in rate order and the tax's total. Amounts right-aligned, `-` for none. **No Penalty Tax** (§5.1). | `SUMMARY` | `summary`, `taxes`, `tax-rows` |
| 2 · Schedule by fund | Schedule of Internal Revenue Taxes Withheld for ONE tax: lines grouped by **fund = the bank account of the check**, in check-number order, a subtotal per fund, `OTHERS` = no check. Columns, word for word from the workbook's schedule sheets (their visible ones): **REFERENCE (DV/LV) · CHECK # · CONTRACTORS / SUPPLIERS · GROSS AMOUNT** · one column per rate · **TOTAL** (VAT: `5%VAT GOODS` WV010, `5% VAT SERVICES` WV020; PT: `3% / 2% / 1% PERCENTAGE TAX`; EWT: `1% / 2% / 5% / 10% / 15% WITH-HOLDING TAX`; the 1% PT and 15% EWT columns, which the workbook hides, appear only when used; a rate or VAT code with no workbook column gets an extra column so the Total still adds up). The workbook's hidden columns (RFA #, TIN #, dept / source of funds, hand-over, particulars, amount withheld) are not shown. The single TAX RATE column belongs to the alphalist (Tab 3, the 1600 VT / 1600 PT / 0619 E sheets). Fund filter (view only). **Print / Export ▾** (PDF or Excel → preview modal → Print / Download, same as the Trial Balance page; always every fund). | `GMP VAT`, `GMP PT`, `EWT` | `schedule?period=&tax=&payroll=` |
| 3 · Alphalist per BIR form | Alphabetical list of payees, one row per **TIN + ATC**, grouped by ATC in rate order then payee name; withholding agent TIN/name from `app_settings` (`bir_payor_*`); three signatory names typed on the page and remembered in the browser (`localStorage rl_signers`). **Print / Export ▾** (PDF or Excel preview, Print / Download). | `1600 VT`, `1600 PT`, `0619 E` | `alphalist?period=&tax=&payroll=` |

Where the data comes from (all in `RemittanceListService::taxDetailLines()`): fund / check # = latest non-cancelled/voided/spoiled row of `fims.checks` for the DV → `fims.bank_accounts`; handover = latest `fims.check_releases` row (RELEASED/ACKNOWLEDGED → handed over, type REGION → via region, UNCLAIMED, otherwise unreleased); TIN = payroll worker's, else `fims.vendors.tin`, else the DV's `employee_no_tin`; RFA # = `rfa_allocation_ids` → `fims.budget_allocation`; department = that RFA's requesting RC (`responsibility_code.rc_name`) else the DV's `dept_project`, joined with `fund_source`.

Things to know:
- **CoSW payroll is not on this page** — not in the totals, the Create DV amount, the summary, the schedules or the alphalists (it has its own page: Payroll → Remittance).
- **The voucher form's VAT line is not listed** (Inclusive or Exclusive): it is already booked to 2-02-01-120 Value Added Tax Payable on the voucher, so `RemittanceListService::itemsSql()` skips every `VAT` deduction line. Withholding VAT reaches this page only through an ATC line whose code is a withholding-VAT code (`fims.atc_codes.tax_type` = WG — WV010, WV020 …).
- **VAT goods vs services** needs the ATC code on the voucher (WV010 / WV020). The older VAT *deduction* lines carry no ATC code, so they show in a "VAT (no ATC code)" column / a row with no ATC and the alphalist warns.
- Tab 2's "Department / source" is only as good as the DV's RFA link or `dept_project` / `fund_source` text (`requesting_department_id` is deliberately always null).
- There is no LV (liquidation voucher) module, so the workbook's "DV / LV" column holds DVs only.
- The Excel files are built in the browser with ExcelJS (CDN, already loaded for the dormant form preview).
- The old `breakdown` endpoint is no longer used by the page (Tab 1 uses `tax-rows`).

## 2. What the UI looks like (the layout below is Tab 1 before the 2026-12-10 reshape; see §1a)

Top to bottom:

```
┌──────────────────────────────────────────────────────────────────────────┐
│ [icon] National Housing Authority · FIMS                      [⟳ Refresh]│
│        Remittance List (Deductions)                                      │
└──────────────────────────────────────────────────────────────────────────┘
 (red error banner — only shown if loading failed)

 Year [ 2026 ▾ ]   Month [ December ▾ ]          ← filters

┌─ 1. WHAT WILL BE PAID TO BIR ────────────────────────────────────────────┐
│ TO REMIT TO BIR — December 2026                                          │
│ ₱ 125,430.00                                   [ Create DV ]  [BIR 0619-E]│
│ 14 released vouchers · every tax, every vendor, in one DV                │
│ ──────────────────────────────────────────────────────────────────────── │
│ ⚠ ₱ 8,000.00 from 2 vouchers are not released yet, so they are not in    │
│   this DV. A follow-up DV can pay them once released.      (yellow strip)│
└──────────────────────────────────────────────────────────────────────────┘

┌─ 2. SUMMARY OF TAXES WITHHELD ───────────────────  38 lines · 14 vouchers┐
│ TAX TYPE          BIR FORM                                     AMOUNT    │
│ ▸ EWT             0619-E  (or 1601-EQ on 3rd month of quarter)  ₱ 90,000 │
│ ▾ VAT             1600-VT                                       ₱ 30,000 │
│ ┌───────────────────────────────────────────────────────────────────────┐│
│ │ BIR Form 1600-VT — Withholding VAT                         (title bar)││
│ │ ATC    | Nature of payment | Rate | Tax base | Tax withheld           ││
│ │ WV010  | ...               | 5%   | 400,000  | 20,000                 ││
│ │ ...                                                                   ││
│ │ Total taxes withheld                              30,000              ││
│ └───────────────────────────────────────────────────────────────────────┘│
│ ▸ Percentage Tax  1600-PT                                       ₱ 5,430  │
└──────────────────────────────────────────────────────────────────────────┘
```

### 2.1 Header
- Title, and a **Refresh** button (reloads the Year list and all figures).

### 2.2 Filters
- **Year** — years that have taxes withheld, plus the current year. Newest first. No "all years".
- **Month** — always January–December of the chosen year; opens on the **current month**. A month with no tax simply shows "No taxes withheld".
- "Month" = the date of the voucher's **check** (its DV date until a check is prepared).
- Changing Year keeps the same month number; changing either filter collapses every open tax row and reloads.

### 2.3 Panel 1 — "What will be paid to BIR"
- **Big total** = `ready + in_dv + remitted` for the month (all of the month's *released* tax, whether or not a DV already took it, so the number looks the same before and after the DV is made).
- **Sub-lines** under the total (depends on state):
  - DV exists → `DV <number> · <stage>` (e.g. "Draft", "With Accounting", "Paid"). If more tax was released after the DV was made: "₱X released after the DV was made is not in it".
  - No DV, something releasable → "N released vouchers · every tax, every vendor, in one DV".
  - Nothing released → "Nothing has been released yet."
  - No tax at all → "No tax was withheld in <month>."
- **Action button** (right side), one of:
  | Situation | What shows |
  |---|---|
  | Month already has a Remittance DV | **View** (one button per DV if there is more than one, labeled "View <dv_no>") |
  | No DV, user is Accounting/superadmin, and there is released tax not yet in a DV | **Create DV** (enabled) |
  | Same but nothing ready | **Create DV** (disabled, tooltip explains) |
  | No DV, user is not Accounting | Text: "Only Accounting Department staff can create the remittance DV." |
- **BIR 0619-E button** next to it: only when the month has EWT **and** the month is the 1st or 2nd of its quarter (3rd month's EWT goes on the quarterly 1601-EQ, so no button). Opens the shared print preview (Edit Form → Download PDF).
- **Yellow warning strip**: shown when some of the month's tax is still *withheld but not released* (voucher approved but payment not released yet). Says it is not in the DV and a follow-up DV can pay it.
- Empty state: "No taxes to remit yet — Choose a month. Taxes appear here once a voucher with a withholding tax or withholding VAT is approved."

### 2.4 Panel 2 — "Summary of taxes withheld"
- Hidden when the month has no summary; shows an empty-state message (why: not released yet / no tax withheld) when there are no lines.
- Header shows `N lines · M vouchers`.
- Table: **Tax Type · BIR Form · Amount**, one row per tax that has lines:

  | Tax type | `form_key` | BIR form |
  |---|---|---|
  | EWT | `EWT` | **0619-E** (month 1–2 of quarter) / **1601-EQ** (month 3) |
  | VAT (withholding VAT) | `VAT` | **1600-VT** |
  | Percentage Tax | `PT` | **1600-PT** |

- **Click a row (or Enter/Space)** → expands a breakdown table styled like the BIR form: title bar, column headings, **one row per ATC code**, and a total.
  - EWT columns: Individual ATC · Non-individual ATC · Nature of payment · Rate · Tax base · Tax withheld (an individual's ATC code sits beside the non-individual one for the same nature of payment).
  - VAT / PT columns: ATC · Nature of payment · Rate · Tax base · Tax withheld.
- **BIR form number cell**: a link (opens the shared print preview for that form/month) only if the form has a generator (`RL_FORM_PRINT`: 0619-E, 1601-EQ, 1600-VT, 1600-PT, 1601-C). Otherwise plain muted text with tooltip "Not available yet" (e.g. 0619-F, 1601-FQ).

### 2.5 Modals on this page
1. **DV form modal** — the Voucher page's own new-DV form (`voucher/form.php`), opened pre-filled by "Create DV".
2. **Shared print preview** — for BIR forms (PDF, editable before download).
3. **Print / Export preview** (`#rl-x-overlay`, Tabs 2 and 3) — menu (`#rl-x-menu`) → PDF or Excel. PDF: the page posts the loaded data to `POST /print/rlist` (`PrintService` doc `RLIST` → `RemittanceListPrintService`, Dompdf, legal landscape for the schedule / portrait for the alphalist) and shows the returned PDF in an iframe (Print / Download PDF). Excel: the workbook is built by `rl_scheduleBook()` / `rl_alphaBook()` and the preview (`rl_sheetHtml`) draws that same workbook (Download Excel saves it).
4. **BIR form Excel preview** (`#rl-fx-overlay`) — spreadsheet-style preview + "Download Excel" (ExcelJS, from CDN). **Currently disabled**: `RL_FORM_SHEET['0619-E'].enabled = false`, so nothing opens it. Code is finished and waiting.

"View" does **not** open a modal here — it navigates to the Voucher page (`?dv=<id>`, or `?edit_dv=<id>` if the DV is still a Draft and the user may edit it).

---

## 3. Data loading (page → API)

On boot: `rl_loadPeriods()` (fills Year/Month, opens on current month) → `rl_load()`.

`rl_load()` calls three endpoints in parallel for the selected `period` (`YYYY-MM`):

| Endpoint | Used for |
|---|---|
| `GET /remittance-list/summary?period=` | Panel 1: totals (`ready`, `in_dv`, `remitted`, `withheld`, `vouchers`, `withheld_vouchers`), `dvs[]` (the month's DV: `dv_id`, `dv_no`, `status`), `can_remit`, `can_create`, `period_label` |
| `GET /remittance-list/taxes?period=&scope=ALL` | Panel 2 line list (released vouchers' tax lines, in a DV or not). `ALL` so the figures don't change after the DV is submitted |
| `GET /remittance-list/breakdown?period=` | The per-ATC breakdown under each tax: `{ EWT\|VAT\|PT: { rows, base, amount } }` |

Other calls:
- `GET /remittance-list/periods` — which years have tax (Year filter only).
- `GET /remittance-list/dv-data/{YYYY-MM}` — fills the DV form on "Create DV" (called by the form, not by this page's JS). Returns 403 for non-Accounting users.
- `GET /remittance-list/atc-codes?period=` — Excel preview sheet (feature currently switched off).
- The routes file also still has `list`, `by-dv`, `all`, `tax-summary` — **not used by this page** (legacy from an older flat/by-voucher list view).

Every request sends the JWT in `X-Authorization: Bearer <token>`.

---

## 4. The current business process

### 4.1 Where the tax lines come from (`RemittanceListService::itemsSql`)
Two sources are UNION'd into one list of tax lines:
1. **Voucher deductions** — `fims.disbursement_voucher_deductions` (types: VAT = withholding VAT, Penalty Tax, Retention, Advance Recoupment, Other; payroll `PAYROLL_*` excluded).
2. **ATC lines** — `fims.disbursement_voucher_atc_lines` (EWT, one line per ATC code per voucher).

Which BIR form a line goes on is decided by the **ATC code's `tax_type` in `fims.atc_codes`**, not the type the line is filed under: `OPT` → PT (1600-PT), `WG` → VAT (1600-VT), `EWT` → EWT. A code with a blank tax_type (WB010 / WB020, the 1 % goods / 2 % services income-tax codes) stays on its line's type (EWT) — it is not guessed from its letters; only a code missing from the table falls back to its prefix (`WV…` → VAT) (`formKey()`). To be confirmed with Accounting: that WB010 / WB020 are EWT, not percentage tax.

### 4.2 When does a voucher's tax show up
A voucher's tax is listed from status **`FOR_TREASURY`** onward (that is when Accounting's approval posts the journal entry and the withholding becomes a real payable: "Due to BIR…"). Cancelled / rejected / not-yet-approved vouchers are not listed.

Each tax line has a `remit_status`:

| remit_status | Meaning |
|---|---|
| `WITHHELD` | Voucher approved (FOR_TREASURY) but its own payment is **not released** yet |
| `READY` | Voucher is `RELEASED`, tax not yet in any Remittance DV → **can be remitted** |
| `IN_DV` | Included in a Remittance DV that is still in process |
| `REMITTED` | That Remittance DV is `RELEASED` (paid) |
| `NOT_REMITTED` | Retention / Advance Recoupment — not paid to an agency |

Panel 1/2 only show `READY`, `IN_DV`, `REMITTED` (i.e. **released** vouchers). `WITHHELD` only appears as the yellow warning amount.

### 4.3 Monthly cycle (step by step)
1. Vendor DVs are approved and released during the month. Their withheld taxes accumulate on this page under the month of the **check date** (the DV date until the check is prepared).
2. Accounting opens the page, picks Year + Month, and sees the total owed to BIR and the breakdown per tax/ATC code.
3. Accounting clicks **Create DV**. This opens the Voucher form, pre-filled from `dv-data`:
   - Claimant: **Bureau of Internal Revenue (BIR)**
   - Particulars: "Remittance of <taxes> withheld for the month of <Month Year>" + per-rate totals + grand total
   - Amount: the month's total of all READY tax lines (every tax, every vendor) — validated server-side to match exactly
   - Entry: **Dr** each liability account the withholding was credited to (Due to BIR `2-02-01-010`, Value Added Tax Payable `2-02-01-120`, or the line's own account) / **Cr** Accounts Payable `2-01-01-010`
   - "Amount to Remit" table (per tax → per ATC code/rate) and a voucher-by-voucher schedule
   - **No RFA, nothing to pick** (no tax or vendor selection): everything READY for that month goes in.
4. Accounting saves as **Draft** or submits. Saving creates the DV through `DisbursementVoucherService::create()`, which calls `validateLink()` then `syncLink()`: inserts one row per (source voucher, tax) into **`fims.dv_deduction_remittances`**. Those lines become `IN_DV`.
5. The page reloads: **Create DV → View**, with the DV number and stage under the total.
6. **Approval flow of the Remittance DV**: Draft → **straight to Accounting** (there is **no FMD step**, because the source vouchers already obligated the funds) → Division Manager → Department Manager → Treasury (`FOR_TREASURY`). Rejected DVs show as "Returned". All of this happens on the **Voucher page** ("View" navigates there).
7. **Treasury remits** — BIR is paid by bank transfer, **not by a check and not through an FTLA**. Treasury (RC `014` / superadmin) does it in **Check Preparation → Remittances → BIR (Tax)** (`remittance-bir-tax-panel.php`), which lists the Remittance DVs at `FOR_TREASURY` and the released ones (`GET /remittance-list/treasury`). **Remit** asks for the bank account the money left from, BIR's receipt / confirmation no. and date, an optional reference per return and the proof upload. `RemittanceListService::remit()` then, in one transaction: posts the payment JEV (Dr Accounts Payable / Cr Cash in Bank of that account — `GeneralLedgerService::createPaymentJev()` + `postJev()`), stores the receipt in **`fims.dv_remittance_receipts`** and releases the DV (`FOR_TREASURY → RELEASED`), which makes its lines `REMITTED`. Same pattern as the payroll remittance (`DeductionRemittanceService::remit()`).
   - **BIR returns per row**: EWT → **0619-E** (the quarter's 3rd month: **1601-EQ**), withholding VAT → **1600-VT**, percentage tax → **1600-PT** — each opens in the shared print preview. The header's **BIR 1604-E** is the annual return of the year's EWT with the alphalist of payees.
   - **Fallback — File receipt**: a DV released some other way (a check / an FTLA) has no receipt; Treasury or Accounting use **File receipt** (`recordReceipt()`). It posts nothing and changes no status.
   - **Guard**: `GeneralLedgerService::createPaymentJev()` refuses a Remittance DV unless `RemittanceListService::$remitting` is set (only `remit()` sets it), so Check Preparation can't prepare a check for it. FTLA builds its own JEV and is **not** blocked by code (FtlaService is untouched) — once a DV is remitted it is `RELEASED`, so FTLA (FOR_TREASURY only) can no longer take it; the rule is that Treasury does not tag a remittance DV to an FTLA.
   - The payroll BIR line (compensation tax, 1601-C) stays in the **Payroll** section of the same tab — a different DV.
8. A voucher released **after** the DV was made is not in it (a DV that is already linked keeps exactly what it has — editing never picks up new vouchers). It becomes READY again for a **follow-up DV** for the same month.
9. If the Remittance DV is cancelled or deleted, `releaseDv()` deletes its link rows and the tax goes back to READY so a new DV can be made.

### 4.4 Who can do what
- **View the page and its figures**: any user with the page's permission.
- **Create / edit / submit the Remittance DV**: only **Accounting Department staff (RC `012`)** and the **superadmin** — `RemittanceListService::canCreateDv()`, enforced server-side (`dv-data` returns 403 otherwise). The UI mirrors this with `can_create` (button replaced by a note; "View" opens the read-only modal instead of edit).
- A Draft Remittance DV opens in the **edit** modal (`?edit_dv=`) for those who can edit; otherwise the view modal (`?dv=`).

### 4.5 What is deliberately NOT on this page
- Retention, advance recoupment, other deductions (not paid to BIR).
- Payroll deductions (GSIS etc.) — they have their own page: Payroll → Remittance (`DeductionRemittanceService`).
- Final withholding forms 0619-F / 1601-FQ (no generator exists yet).

---

## 5. Things to be aware of when changing it

1. **Penalty Tax is not remitted here.** `RemittanceListService::REMIT_TYPES` = `EWT`, `VAT` only (percentage-tax ATC lines ride under EWT and are told apart by `formKey()` → PT). Penalty Tax stays on its voucher (Section C) and is in neither the Panel 1 total, the Panel 2 rows nor the "Create DV" amount — matching Accounting's REMITTANCE LIST workbook, which has no Penalty Tax. (Changed 2026-12-10; before that the total and the DV included it while the table did not.) A Remittance DV created *before* the change may still have `PENALTY_TAX` rows in `fims.dv_deduction_remittances`; its amount keeps that figure but its schedule no longer lists them — cancel and re-create such a DV.
2. **One DV per month, all taxes together.** There is no per-tax or per-vendor DV. Changing that touches `dvData()`, `validateLink()`, `syncLink()` and the link table.
3. **Month = check date** (the DV date until a check is prepared), not the DV date. A voucher dated in November whose check is dated in December is in the **December** remittance — the tax was withheld when the supplier was paid.
4. **No FMD step** for this DV type is detected via `isRemittanceDv()` (presence of link rows) inside `DisbursementVoucherService`.
5. **Amount is validated server-side** (`validateLink`) to equal exactly the month's open tax; the form's amount can't be hand-edited to a different number.
6. **Page is read-only except the Create DV hand-off.** The DV status changes (submit, forward, return) are on the Voucher page; the release at `FOR_TREASURY` is Treasury's Remit in Check Preparation → Remittances → BIR (Tax) (§4.3 step 7).
7. **Excel preview is dead code for now** (`enabled: false`) and loads ExcelJS from a CDN on every page view.
8. **Hooks the page exposes to the voucher form:** `window.vf_onSaved(data, message)` (reload periods + data after save) and `window.vl_toast`.
9. **Dependency:** table `fims.dv_deduction_remittances` must exist (`validateLink` fails with a generic "contact your administrator" message if not).
10. **Unused API routes** (`list`, `by-dv`, `all`, `tax-summary`) and service methods remain from an older design of this page.

---

## 6. Key identifiers cheat-sheet

**JS (page):** `rl_boot`, `rl_load`, `rl_renderSummary`, `rl_renderList`, `rl_taxTable`, `rl_toggleTax`, `rl_remit`, `rl_viewDv`, `rl_birFormBtn`, `rl_formCell`, `rl_previewForm`, `rl_openForm` (Excel, disabled), `rl_dvStageLabel`, `rl_canEditDv`; constants `RL_TAX`, `RL_FORM`, `RL_BD_TITLE`, `RL_FORM_PRINT`, `RL_FORM_SHEET`, `RL_MONTHS`.

**PHP (service):** `canCreateDv`, `itemsSql`, `fetchPeriods`, `fetchSummary`, `fetchTaxLines`, `fetchTaxBreakdown`, `fetchEwtAtcSheet`, `dvData`, `validateLink`, `syncLink`, `releaseDv`, `isRemittanceDv`, `forDv`, `monthLines`, `formKey`.

**Remit (2026-12-16):** panel `app/pages/remittance-bir-tax-panel.php` (`bt_` JS: `bt_load`, `bt_openStep`, `bt_saveStep`, `bt_formBtn`); PHP `treasuryList`, `canRemit`, `canRecordReceipt`, `remit`, `recordReceipt`, `receiptFor`; routes `GET /remittance-list/treasury`, `POST /remittance-list/dv/{id}/remit` and `/receipt`; table **`fims.dv_remittance_receipts`** (`_assets/sql/01 - fims/01 - table/69 - fims_dv_remittance_receipts.sql`; one row per Remittance DV — must exist or Remit says "contact your system administrator").

**DB:** `fims.disbursement_vouchers`, `fims.disbursement_voucher_deductions`, `fims.disbursement_voucher_atc_lines`, `fims.atc_codes`, `fims.deduction_types`, `fims.chart_of_accounts`, `fims.settings_status`, **`fims.dv_deduction_remittances`** (the link: source voucher + tax type → remittance DV).

**Accounts:** Accounts Payable `2-01-01-010` (credited); Due to BIR `2-02-01-010` (EWT / penalty tax default); Value Added Tax Payable `2-02-01-120` (VAT default).
