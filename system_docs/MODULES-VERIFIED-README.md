# FIMS NHA — Verified Modules

> Generated 2026-12-02 from a grep-level re-verification sweep against the live `app/` tree (not
> memory notes). Every page/service name below was confirmed to exist at the stated path. See
> `system_docs/cross-match-developermodules-srs.md` §11 note 13 and §14 for the full cross-match
> this list was drawn from, including SRS alignment ratings.
>
> Root-level `README.md` describes an older, larger predecessor codebase (pre the 2026-11-06
> from-scratch rebuild) and should not be treated as current — use this file or
> `system_docs/developerguide/DEVELOPER-GUIDE.md` instead.

## Accounting Department

| Module | Page(s) | Service(s) |
|---|---|---|
| Chart of Accounts | `chart-of-accounts-page.php` | `ChartOfAccountsService` |
| Disbursement Voucher | `app/pages/voucher/{page,form,readone}.php` | `DisbursementVoucherService`, `DvPrintService` |
| Journal Entry Vouchers | `journal-entry-voucher.php` | `JevPrintService` |
| General Ledger / Subsidiary Ledger / Journals | `general-ledger-page.php`, `subsidiary-ledger-page.php`, `journals-page.php` | `GeneralLedgerService` (incl. `fetchProjectLedger()`) |
| Trial Balance | `trial-balance-page.php` | `TrialBalancePrintService` |
| Books of Accounts | — | `BookService` |
| Opening / Closing Balance | `opening-balance-page.php`, `closing-balance-page.php` | `OpeningBalanceService`, `ClosingBalanceService` |
| Bank Reconciliation | `bank-reconciliation-page.php` | `BankReconciliationService` |
| Balance Sheet / Income Statement / Cash Flow / Statement of Changes | `balance-sheet-page.php`, `income-statement-page.php`, `cash-flow-page.php`, `statement-of-changes-page.php` | matching `*Service` + `*PrintService` each |
| Check Disbursement Journal / ADADJ / CRDJ (print layer) | inside `journals-page.php` | `GeneralLedgerPrintService` |
| FTLA | `ftla-page.php` | `FtlaService`, `FtlaPrintService`, `FtlaRequestPrintService` |
| Deduction Remittance / Withholding Tax | `remittance-page.php` | `DeductionRemittanceService`, `Bir2307PrintService`, `Bir2316PrintService`, `AnnualizationPrintService` |
| Collections | `collections-page.php` | `CollectionsService`, `CollectingOfficerService` |
| Accountable Officers / Fidelity Bond | `accountable-officer-page.php`, `fidelity-bond-page.php` | `AccountableOfficerService`, `FidelityBondService` |
| Property Records (PIS intake) | `property-record-page.php` | `PropertyRecordService` |
| **PPE / Inventory financial-view cluster** | `work-in-process-page.php`, `construction-in-progress-page.php`, `fixed-assets-page.php`, `merchandise-inventory-page.php`, `investment-property-page.php`, `property-and-equipment-for-distribution-page.php` | `InfraIarService` |
| Payroll | `payroll-page.php`, `payroll-setup-page.php`, `remittance-page.php`, `remittance-list-page.php` | `PayrollManagementService`, `PayrollRemittanceService`, `PayrollSetupService`, `PayrollDeductionService`, `PayrollEmployeeService`, `PayrollRecordService` |
| Vendors | `vendors-page.php` | `VendorService` |
| Pricing Requests | *page is an empty stub* | `PricingRequestService` (backend only) |
| GCG Report | *print-only, no page* | `GcgReportPrintService` |

## Financial Management Department (FMD)

| Module | Page(s) | Service(s) |
|---|---|---|
| Corporate Operating Budget | `cob-page.php` | `CobService`, `CobReportService` |
| Memo Request (CBA / RFA / LAA) | `memo-req-page.php` (+ redirects `cba-memo-request-page.php`, `rfa-laa-memo-request-page.php`) | `BudgetAllocationService` |
| RFA/LAA Monitoring | `rfa-laa-monitoring-page.php` | `BudgetAllocationService` |
| Budget Revision | `budget-revision-page.php` | `BudgetRevisionService` |
| Fund Sourcing Dashboard | `fund-sourcing-dashboard-page.php` | — |
| Fund Tracking (SARO / NCA / Trust / Supplemental) | `saro-registry-page.php`, `trust-funds-page.php`, `supplemental-funds-page.php` | `fund_trackingServices.php` |
| FMR | `fmr-page.php` | `FmrService` |
| BUR | `bur-page.php` | `BurService` |
| Ledger Budget Allocation | `ledger-budget-allocation.php` | `LedgerBudgetAllocationService` |
| Status of Funds | `status-of-fund-page.php` | `StatusOfFundService`, `StatusOfFundPrintService` |
| Purchase Order | `app/pages/po/*` | `PurchaseOrderService`, `PurchaseOrderPrintService` |
| Type of Fund / Fund Source | feeds `budget-req-page.php`'s line-item form | `TypeOfFundService`, `ProgramSourceService` |

## Treasury Department

| Module | Page(s) | Service(s) |
|---|---|---|
| Check Processing | `check-disbursement-voucher-page.php`, `check-registry-page.php` | `CheckProcessingService` |
| Bank Account Management | `bank-management-page.php` | `BankManagementService` |
| Cash Position | `cash-position-page.php` | `CashPositionService`, `CashPositionSoaService`, `CashPositionReportsService` |
| FTLA (shared with Accounting) | `ftla-page.php` | `FtlaService` |
| Fund Sweeping | `fund-sweeping-page.php` | `BankManagementService::previewFundSweep()` / `processFundSweep()` |
| Fidelity Bond | `fidelity-bond-page.php`, `accountable-officer-page.php` | `FidelityBondService`, `AccountableOfficerService` |

## Registered but empty (0-line stub, not working)

These are wired into `definitions.php`/`userlevelsettings.php` and reachable in theory, but the file
itself has no content:

- `pricing-page.php`
- `liquidation-voucher-page.php`
- `fund-source-page.php`
- `program-sources-page.php`
- `accountable-forms-registry-page.php`
- `admin-fee-page.php`
- `admin-fee-rates-page.php`
- `supplier-contract-page.php`
- `ledger-page.php`

## Simplified-FIMS proposal (`Summary Acctg/FMD/Treasury.pdf`) — item-by-item

Every row below is one line item from the three proposal PDFs (see §13 of the cross-match doc for
full notes per item). Split into what's **confirmed built** (✅ exact / 🟡 partial) vs. what's
**still genuinely unverified** (🔵 — not checked this pass, not confirmed missing). The "confirmed
NOT built" (⬜) list is below this one.

### Confirmed built (✅ / 🟡) — Accounting

Financial balances/movements of PPE · Recognition through DV/JEV (fixed assets) · Integration with
PIS · Import depreciation schedules and post JEV (pro-forma, not imported) · Record financial effects
from disposal/transfer (transfer only, no disposal) · Financial inventory balances/movements ·
Inventory valuation/cost recognition (merchandise) · Receivable balances/aging/collection monitoring ·
Accounting SL and external receivable reconciliation · Financial cost accumulation per
program/project · GL-based income/expense reports · Revenue recognition and collection entries · DV
and JEV transactions · Approved pricing references (backend only, no page) · Appropriation/fund-level
monitoring (GAA per SARO) · Separate accounting books · Automatic JEV numbering · Central accounting
engine (GL/SL posting) · Accounting journals · Centralized GL/SL master data (COA/UACS) ·
Reconciliation and adjusting entries · General JEV processing (adjusting entries) · GL/SL
inquiry/drill-down · Financial statement generation · Pre-closing/adjusted/post-closing TB (one stage
only) · Integrated budget/accounting/treasury reports · Monthly/quarterly financial reports ·
Common DV workflow · Generated from approved accounting entries (CKDJ) · Financial entries from
confirmed transfers (FTLA) · Import approved payroll financial data · Payroll DV and payment
processing · Liability and remittance monitoring (payroll) · Financial reports from payroll data
(GCG only, not DBM) · Transaction categories under one DV interface · Tax and other deduction line
items · Import payroll tax results / validated tax schedules (annualization) · Central payee master
data (suppliers/contractors, unscoped) · Automatically updated collections ledger

### Confirmed built (✅ / 🟡) — FMD

COB preparation/encoding/approval/revision · Generate COB report and monitor submission (report only)
· Budget adjustment transactions with approval · Budget earmarking (CBA issuance) · Automatic
document numbering (CBA ID) · Fund allotment request workflow (RFA) · Allotment issuance/monitoring
(LAA, not wired to DV) · Integrated budget monitoring dashboard (aggregates only) · Budget
utilization ledger · System-generated report (FMR, no saved history) · NG subsidy registry and
reporting · Trust fund registry and utilization · Special fund monitoring (NDRRMC) · Appropriation-
year monitoring · SARO/NCA registry · Report generation and submission status (FMR) · COB by RC and
expenditure category · Approved procurement refs and budget commitments (PO, wrong direction; PR not
built) · Budget/funding validation within voucher workflow · PS/MOOE/CO monitoring · Fund source
assignment and validation · Approved cross-access and reversion workflow (as FTLA transfer type) ·
Supplemental funding workflow · Integrated fund monitoring report

### Confirmed built (✅ / 🟡) — Treasury

Generate checks from approved DVs · Bank and fund balance validation · Centralized check register ·
Accountable forms registry (inventory of checks) · Configurable minimum stock alert (hardcoded, not
admin-configurable) · Controlled cancellation and reissuance · Release record/acknowledgment · Check
transmittal and receipt monitoring · Fund transfer workflow (FTLA preparation) · Configurable approval
hierarchy (FTLA, not confirmed configurable) · Upload bank confirmation (validated FTLA) · Automatic
routing to Accounting (FTLA) · Corrective transfer / accounting adjustment (erroneous chargeability)
· Payment of approved payroll DVs · Payment of approved remittance DVs · Daily collection/deposit
monitoring (partial, via Cash Position) · System-generated CRR/CRDR (both are the one CRDJ, not
separate reports) · Collection and deposit accountability report (partial) · Cash position dashboard
· Central bank account master data · Cash availability by bank and fund · Approved interfund cash
transactions (cross-access, as FTLA transfer type) · Reversion and settlement transactions (as FTLA
transfer type) · Shared registry with FMD (SARO/NCA) · Centralized fidelity bond registry · Bond
coverage/premium/validity · Registry updates and expiration alerts (not verified) · Central bank
master file · Fund sweeping schedule and transfer recording · Accountable officer designation records
(document upload only, no issuance-tracking workflow)

## Unverified or Not Built (simplified-FIMS proposal items)

Everything below either hasn't been checked yet (🔵 **unverified** — a to-do, not a verdict) or was
grep-confirmed absent (⬜ **not built** — zero file/table/route match anywhere in `app/` or
`_assets/sql/`). Tagged inline so you know which is which.

### Accounting

- Admin fees recognition/billing/collection monitoring — 🔵 unverified
- Required financial schedules and regulatory reports — 🔵 unverified
- Accrual JEV and payable recognition (beyond `jev_classification`) — 🔵 unverified
- Shared collection dashboard — 🔵 unverified
- Supplies/materials inventory — ⬜ not built (no matching account group in the PPE/Inventory cluster)
- Asset disposal — ⬜ not built (the PPE/Inventory cluster has a transfer endpoint, no disposal endpoint)
- Payable Registry / AP subsidiary ledger, incl. AP aging report — ⬜ not built
- FAR 1–5 reports — ⬜ not built
- Petty Cash module — ⬜ not built (only survives as a COA account name)
- A dedicated Cash Advance & Liquidation workflow — ⬜ not built (only a print-form service, `LvPrintService`, exists)
- A unified bookkeeping dashboard — ⬜ not built
- Financial dashboards / comparative reports — ⬜ not built
- Performance scorecard — ⬜ not built
- A standalone BAPD/PCDS subsystem (receivables, project costing) — ⬜ not built
- DBM-specific payroll report — ⬜ not built (GCG variant exists, DBM doesn't)

### FMD

- CPD work-program reference/import — 🔵 unverified
- CAF as a distinct RFA subprocess — 🔵 unverified
- Read-only Accounting AP access for FMD — 🔵 unverified
- Fund and budget balance monitoring (new funds/carry-over) — 🔵 unverified
- Consolidated financial reports from departments — 🔵 unverified
- Memo-proposal attachments — 🔵 unverified
- Trust fund MOA registry/supporting documents — 🔵 unverified
- A configurable documentary-completeness checklist for budget requests — ⬜ not built
- Amortization schedules — ⬜ not built (only a dropdown label + an unrelated payroll field)
- DBM submission status tracking for COB — ⬜ not built

### Treasury

- Check-disbursement payment monitoring dashboard — 🔵 unverified
- Configurable check templates / batch printing — 🔵 unverified
- Unreleased/unclaimed check status and aging report — 🔵 unverified
- Outstanding/stale/encashed check reconciliation — 🔵 unverified
- Return-of-paid-DV document tracking — 🔵 unverified
- Bank transmittal record — 🔵 unverified
- Internal bank-to-bank fund transfer — 🔵 unverified
- Daily collection summary / manual recording — 🔵 unverified
- LGU/agency collection source classification — 🔵 unverified
- NG subsidy cash balance monitoring — 🔵 unverified
- MOA-linked trust fund cash receipts — 🔵 unverified
- Cash balances per trust fund and bank — 🔵 unverified
- Read-only Accounting access (SL/NOCA viewing) — 🔵 unverified
- A LIBIS data-integration pipeline — ⬜ not built (LIBIS appears only as a JWT login/session-source
  tag) — so LIBIS-sourced collections and imported LIBIS payment-application data don't exist either
- NHA invoice inventory / invoice-booklet monitoring — ⬜ not built
- Cash-flow-for-general-fund — ⬜ not built (intentionally stubbed per the Developer Guide)

## Where this came from

- `system_docs/cross-match-developermodules-srs.md` — the full cross-match against all five SRS
  documents and the three simplified-FIMS proposal PDFs, including alignment ratings (§14 is the
  module-first index this file summarizes).
- `system_docs/developerguide/DEVELOPER-GUIDE.md` — the narrative feature-by-feature developer guide.
