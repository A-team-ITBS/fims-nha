# Developer Guide ↔ SRS Cross-Match — FIMS NHA

> Built 2026-11-09, **refreshed 2026-11-20** (adds §6–§10: Accounting, Treasury, Fund Monitoring, Print forms, Payroll — all built after the first pass); **updated 2026-11-25** (Fund Sweeping, Annualization of Withholding Taxes now built; Payroll Remittance UI confirmed); **updated 2026-12-02** (Bank Reconciliation now has a formal Draft→Prepared→Reviewed→Certified approval workflow + explicit SOA line-pairing; General Ledger gained a Per-Project/Per-Program ledger view; Trial Balance narrowed to postable accounts only; **adds §13**, a cross-match against the three `Summary Acctg/FMD/Treasury.pdf` simplified-FIMS proposal documents; **adds §14**, a module-first index); **re-verified 2026-12-02** (three parallel grep sweeps against the live `app/` tree found several earlier "built ✅" claims were false — Payable Registry, FAR 1–5, Cash Advance & Liquidation, Petty Cash, a LIBIS data pipeline, and a BAPD/PCDS subsystem **do not exist in this codebase** — while a few "not built ⬜" claims were too conservative — the `InfraIarService` PPE/Inventory cluster, Opening/Closing Balance, and FTLA's Cross-Access/Reversion/Erroneous-Chargeability transfer types **are built**; see §11 note 13 for the full list) by reading every module/feature row in
> `system_docs/developerguide/DEVELOPER-GUIDE.md` §8 ("Feature reference") against the numbered
> requirement tables in all five SRS Word docs under `system_docs/modules/` (also duplicated at
> `_assets/System Requirements/`):
>
> | Short name used below | File |
> |---|---|
> | **Accounting** | `SOFTWARE-REQUIREMENT-SPECIFICATION-Accounting-Department-v4-final-revision.docx` |
> | **FMD** | `SOFTWARE-REQUIREMENT-SPECIFICATION-FMD-v4.docx` |
> | **Regional** | `SOFTWARE-REQUIREMENT-SPECIFICATION-REGIONAL-V4.docx` |
> | **District** | `SOFTWARE-REQUIREMENT-SPECIFICATION-District-V4.docx` |
> | **TD** | `SOFTWARE-REQUIREMENT-SPECIFICATION-TD-v4.docx` |
>
> Every SRS citation below (`§2.2.1.6`, `§1.1.1.2`, …) is the requirement's own numbered ID inside
> that document's tables — open the docx and search for the number to see the full user-story text.

## How to read this

Each implemented feature gets an **alignment rating**, not just a citation — several rows below
cite the *closest* SRS section while plainly stating it is **not** a 1:1 match:

| Rating | Meaning |
|---|---|
| ✅ **Exact** | The SRS section's title and described behavior match what's built |
| 🟡 **Partial** | Same business object/section, but scope or data flow differs in a specific, named way |
| 🔵 **Conceptual** | No SRS section names this feature; the closest requirement is cited for context only |
| ⬜ **No SRS** | Nothing in any of the five SRS docs covers this — it's platform infrastructure the TOR implies is necessary but never enumerates as a numbered requirement |

Don't read a 🔵/⬜ row as "this feature is wrong." Several of the richest things built so far
(the whole Budget Request cascade, all of User Access & Administration) are **deliberate
engineering abstractions that don't exist as named SRS requirements at all** — see
[§11 Findings](#11-findings--honesty-notes) for why that's a real, useful thing to flag rather than
paper over.

---

## 1. User Access & Administration (`uac` schema) — DEVELOPER-GUIDE §8.1

| Feature | Alignment | SRS section | Note |
|---|---|---|---|
| Login/session, `UserAccess`, `UserManagement`, `DepartmentManagement`, `PositionManagement`, `SecurityManagement`, `SignatoryManagement`, `Systems`/`DepartmentSystems`/`Api*`, `AuditLogs`, `ChangePassword`/`ResetPassword`, `WorkflowManager`, `DocumentTypeManager`/document branding, `FileManager`/`PageEditor`, `IdGenerator`, `PsgcMap`, `EventPlayground`/`BullMqManager`, `AiAssistant`, `PermissionModuleCaptions` | ⬜ **No SRS** | — | Searched all five docs for "user access", "user level", "login", "permission", "department management", "position management", "plantilla", "audit log" (as a section title), "document header"/"letterhead", "file manager", "id generator", "notification system" (as a module), "security management" — **none appear as a named requirement**. The only near-hits are incidental "audit trail" bullets *inside* unrelated business features (e.g. Accounting §2.2.1.4 "Posting and Generation of General Ledger" lists an audit trail as one bullet among several) — that's a property a ledger page needs, not a System Administration module spec |

**Why this whole group is unmatched:** the five SRS docs are organized **by department's business
process** (Accounting, FMD, Regional, District, Treasury), not by platform capability. User/role/
permission administration, department & position management, document branding, file sharing,
notifications-as-infrastructure, and the AI assistant are cross-cutting platform features every
department needs, but none of the five docs specify them as their own module — they're assumed.
Treat `_guidelines/` + `DEVELOPER-GUIDE.md` §8.1 as the only spec these features have today.

---

## 2. Budgeting & Planning (`fims` schema) — DEVELOPER-GUIDE §8.2

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| Budget Request / Budget Proposal (menu renamed "Budget Proposal") (Program → Project → COA-line-item cascade, state machine Draft → For Review → Endorsed → Approved/Returned) | 🔵 **Conceptual** | FMD §1.1.1.1 *Budget Allocation Dashboard*, §1.1.1.2 *Certificate of Budget Allocation (CBA) Issuance*, §1.1.2.2 *Corporate Operating Budget (COB) Preparation* | No SRS section describes a self-service "Budget Request" form that a department fills in with nested Program/Project/COA line items. The SRS's actual budgeting workflow is **document-centric**: FMD *issues* a CBA against an already-approved COB, departments/regions *request* RFA/LAA against an issued CBA (FMD §1.1.1.2/.4/.5, Regional §1.1.1–.3, District §1.2.1–.3). What's built is a different shape — a planning-side data-entry cascade — standing in for that document chain, not an implementation of it |
| Budget Revision | 🔵 **Conceptual** | FMD §1.1.2.8.8 *Realignment of budget*, §1.1.3.6.3 (COE) | SRS calls this "budget realignment," one bullet inside monitoring sections, not its own workflow with a reviewer approve/reject step like `budget-rev-review.php` implements |
| Budget Allocation / Memo Request (CBA · RFA · LAA) | 🟡 **Partial — now built** | FMD §1.1.1.2 *CBA Issuance*, §1.1.1.4 *RFA/CAF*, §1.1.1.5 *LAA*; Regional §1.1.4 *CBA* | The earlier "non-existent namespace" problem is fixed (DEVELOPER-GUIDE §7.3). `memo-req-page.php` runs a tabbed CBA/RFA/LAA list with FMD Approve/Return review, and CBA/CAF/RFA/LAA/CFA/MEMO print forms exist (§9). Still not matched: GM-signed transmittal, completeness-checklist validation with deficiency list (§1.1.1.7) |
| Corporate Operating Budget (COB) monitoring | 🟡 **Partial — now built** | FMD §1.1.2.2 *COB Preparation*, §1.1.2.6 *Budget Execution/Utilization*, §1.1.3.4 *COE allocations* | `cob-page.php` + `CobService`/`CobReportService` (see `system_docs/modules/COB-MONITORING.md`): Region → Program → Sub-Program → Project tree over *Approved* budget requests, CO/PS/MOOE/EO split, CBA/RFA/LAA drawdown columns, PDF/Excel report. Missing vs §1.1.2.2: multiple COB versions, DBM submission (§1.1.2.4) |
| Memo Request (COE funding memo) | 🟡 **Partial — no longer a stub** | FMD §1.1.3.5 *COE funding requests* | Built out (DEVELOPER-GUIDE §7.5); `MEMO`/`CFA` print forms exist. COE authorization issuance and status tracking (§1.1.3.5.6–.7) not verified |
| Fiscal Year | 🔵 **Conceptual** | — (implicit everywhere; every FMD/Accounting table has a "per year" dependency) | No section defines fiscal year as its own master-data object; it's a cross-cutting dimension in the SRS, same as here |
| Expense Class (`CO`/`PS`/`MOOE`/`EO`) | 🔵 **Conceptual, and orphaned in code** | FMD §1.1.3.4 *COE Budget Allocations Management* (PS/MOOE/Trust Fund/Equipment Outlay), Accounting §2.3.10.3/§2.3.10.4 (MOOE/Capital Outlay voucher categories) | Closest SRS anchor is the COE allocation-category list, which is a loose match at best. Separately — see `system_docs/ERD/README.md` §3 — `fims.expense_class` is no longer referenced by any FK in this codebase (`budget_req.expense_class_id` was dropped), so this table is currently disconnected from both the SRS concept *and* the live schema |
| Component Type (CO/Other-CO/COE) | 🔵 **Conceptual** | FMD §1.1.3.4 *COE Budget Allocations Management* | Same source list as Expense Class above; SRS doesn't distinguish a separate "Component Type" lookup from "Expense Class" the way this codebase does |
| Type of Fund (NG Subsidy-GAA/NF/UF, Trust Fund, Corporate Receipt) | ✅ **Exact vocabulary, no dedicated section** | FMD §1.1.2.6.3 *Calculate budget utilization rates by… Fund source (NG Subsidy, Trust Fund, Supplemental, Corporate Receipts)* | The fund-source list matches almost word-for-word; it's just never promoted to its own numbered requirement in the SRS, only a sub-bullet inside monitoring |

---

## 3. Reference / Master Data — DEVELOPER-GUIDE §8.3

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| Program / Sub-Program / Project (master data + cascade) | 🔵 **Conceptual** | Accounting §2.1.2.1 *Project Costing Dashboard*, §2.1.2.2 *Ledgers per Program/Project Maintenance* | SRS treats Program/Project as an existing dimension that *ledgers* are kept per, not as its own CRUD master-data feature with a Program → Sub-Program → Project hierarchy and server-generated codes (`GlobalService::generateProgramCode()`) the way it's built here. The *ledgers-per-project* half of this gap is now closed — see `GeneralLedgerService::fetchProjectLedger()` in §6 |
| **Chart of Accounts** | ✅ **Exact** | **Accounting §2.2.1.6** *Chart of Accounts (UACS) Management* | Direct, strong match. §2.2.1.6's bullets are: *"Unified Account Code Structure per IPSAS"*, *"Responsibility Center Code"*, *"Account Hierarchy and Classifications"*, *"Account types: Asset, Liability, Equity, Income, Expense"* — all four map onto what `ChartOfAccountsService`/`fims.chart_of_accounts` actually implements (hierarchical parent/child, `account_type`, server-generated `ACC00001…` ids). Also referenced (view-only, by a consumer) in Regional §1.6.1 *Chart of Accounts* ("view…maintained by Accounting Department for reference") and District §1.5.5/§1.5.6 |
| **Responsibility Center** | ✅ **Exact — same SRS requirement as COA** | **Accounting §2.2.1.6** *Chart of Accounts (UACS) Management* | This is **not** a separate SRS section — "Responsibility Center Code" is one of the four bullets *inside* §2.2.1.6, consistent with RCA being a UACS segment (see `project_coa_book_selector`/`project_coa_code_pathb`-style context in this repo's own ERD notes). The codebase splits it into its own `fims.responsibility_code` table/page/service where the SRS keeps it as one feature — a reasonable implementation choice, but worth knowing there's one SRS citation behind two built features |

---

## 4. Procurement — DEVELOPER-GUIDE §8.4

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| **Purchase Order** | 🟡 **Partial — different shape, not just missing scope** | **Regional §1.3.2** *Purchase Order (PO)*; also FMD §1.1.3.2 *Processing of PR/PO* | Title/object matches, but the *direction* of the workflow doesn't: Regional §1.3.2 says the system "shall accept only POs that have been **fully approved and certified as to Funds Available**" — i.e. Regional's PO feature is a **read/record-only intake** of a PO that was approved *elsewhere* (District/Program office), with no PR linkage requirement stated. What's built (`fims.purchase_orders`) is the opposite shape: an **originating** `DRAFT → SUBMITTED → APPROVED/REJECTED → CANCELLED` workflow that owns its own approval chain. DEVELOPER-GUIDE §8.4 already flags "no PR linkage" as a deliberate omission vs. the predecessor `GLOBAL/` module — this cross-match adds that the *direction* (originate vs. record-approved-input) also differs from Regional §1.3.2. Purchase Request (PR) itself (Regional §1.3.1) has **no built equivalent at all** |
| **Vendors** | 🟡 **Partial — one generic master vs. three scoped ones** | Accounting §2.3.10.9 *Supplier/Contractor Records*; Regional §1.3.3 *Supplier/Contractor Records*; District §1.1.1 *Supplier/Contractor Masterlist* | Same title/fields (TIN, address, contacts, bank details, payment method) appears **independently in three SRS docs**, each scoped to its own office (Accounting's Voucher Section, each Regional office, each District office) with District additionally wanting "filter by region/district, program, project" (Accounting §2.3.10.9) and Excel export (District §1.1.1). What's built is a single flat `fims.vendors` table with no office/region scoping — closest to Accounting's version (it's the one with `vendor_type`/`tax_classification`/`is_vat_registered`, matching "tax classification" in §2.3.10.9), but doesn't yet implement payment-history tracking or the region/district/program filter both SRS docs ask for |

---

## 5. Platform utilities — DEVELOPER-GUIDE §8.10–§8.11

| Feature | Alignment | SRS section | Note |
|---|---|---|---|
| Notifications (`app/routes/notifications.php`, bell + optional real-time push, DEVELOPER-GUIDE §8.11) | 🔵 **Conceptual** | FMD §1.1.2.5 *Notification System* ("Dashboard and email notifications… alerted to important updates and actions") | Title/intent match, but §1.1.2.5 is written as one bullet inside Fund Sourcing monitoring, not a platform-wide service the way it's built here — same cross-cutting-vs-department-specific gap as §1 above |
| Swagger generation trigger | ⬜ **No SRS** | — | Internal API-documentation tooling; not a business requirement |
| Generic CRUD template (`crud.php`/`crudServices.php`) | ⬜ **No SRS** | — | Confirmed dead code pointing at a non-existent `shared` schema (DEVELOPER-GUIDE §7.4) — nothing to cross-match |

---

## 6. Accounting Department — DEVELOPER-GUIDE §8.4–§8.5 (+ `app/pages/*`)

Accounting SRS numbering below is the section's own ID (§2.x.x.x); titles taken from the docx.

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| Disbursement Voucher (`voucher.php`, `DisbursementVoucherService`, `DvPrintService`) | ✅ **Exact (core)** | Accounting §2.3.2 *DVs Creation*, §2.3.10.2 *DVs Processing with Supporting Documents*; District §1.3.2; Regional §1.4.1 | Lifecycle, approval chain and official-PDF print built. Per-office dashboards (§2.3.1, §2.3.10.1, District §1.3.1) not verified |
| Journal Entry Vouchers (`journal-entry-voucher.php`, `JevPrintService`) | ✅ **Exact** | §2.2.1.3 *System Generated JEV Number*, §2.2.1.9 *JEV for Bank Transactions*, §2.2.1.10 *Adjusting Entries* | Numbering and posting built; adjusting-entry-specific workflow not separately confirmed |
| Journals / General Ledger / Subsidiary Ledger (`journals-page`, `general-ledger-page`, `subsidiary-ledger-page`) | ✅ **Exact** | §2.2.1.4 *Posting & Generation of GL and SL*, §2.2.1.5 *Journals*; District §1.5.5 | One ledger-card idea keyed by account or SL code |
| General Ledger — Per-Project / Per-Program ledger view (`GeneralLedgerService::fetchProjectLedger()`, added 2026-12-01) | 🟡 **Partial — now built** | §2.1.2.2 *Ledgers per Program/Project Maintenance* | Tags each posting (DV's `dept_project` else the SL account posted to) with a project, then resolves that project's program via `fims.project`/`fims.program`; yearly blocks of Beginning→postings→Ending Balance feed a "Per Project" print. Postings carry no real project FK, so matching is name-based (case/space-insensitive) with an "Unassigned project/program" fallback — a best-effort join, not a first-class project dimension on `voucher_details` |
| Trial Balance | ✅ **Exact** | §2.2.2.3 *Trial Balance Reports Preparation* | As of 2026-12-02, restricted to postable (`posting_allowed = TRUE`) accounts only and account-group sub-headers (e.g. "Financial Liabilities") dropped from print/Excel/screen — closer to a standard postable-accounts TB than the earlier version that also surfaced non-postable rollup rows |
| Balance Sheet, Income Statement, Cash Flow, Statement of Changes in Equity | 🟡 **Partial** | §2.2.2.2 *Automatic/real-time generation (consolidated and per books)*, §2.2.2.8 *Status of Financial Operations*; District §1.5.6 *Financial Statement* | Built as pages/services; per-book vs consolidated and the monthly/quarterly SFO format not confirmed |
| Opening Balance & Closing Balance (`opening-balance-page.php`, `closing-balance-page.php`, `OpeningBalanceService`/`ClosingBalanceService`) | 🟡 **Partial — built, corrected 2026-12-02** | §2.2.1.8 *GL/SL Accuracy Maintenance*; FMD §1.1.2.8.3–.4 *beginning balances*, §1.1.2.8.7 *year-end/year-start* | **Correction: this is a real, wired module**, not conceptual — `GET/POST /opening_balance` (+ `/opening_balance/carry_forward`), `GET/POST /closing_balance` (+ `/closing_balance/reverse`), ~500-line pages and services each. Previous rating was based on stale notes, not a file check. SRS beginning balances are per **fund source** (FMD), this is per-account/per-book (Accounting) — still a conceptual *mapping* gap even though the accounting-side feature itself is built |
| Bank Reconciliation | 🟡 **Partial — upgraded 2026-12-01** | §2.2.1 *Bookkeeping and Bank Reconciliation*, §2.2.1.7 *Account Reconciliations Performance* | Now has a formal `Draft → Prepared → Reviewed → Certified` approval workflow (`fims.settings_status`, `status_for = 'bank_reconciliation'`, `next_actors` gating who can transition it; locks at Reviewed) plus explicit SOA-line pairing in `setCleared()` (GL lines matched/paired to statement-of-account transactions, with check-number-based pairing suggestions). SRS §2.2.1.7 doesn't specify an approval chain for reconciliations the way this does — the workflow is a deliberate addition beyond the cited requirement, not a gap being closed |
| Chart of Accounts (see §3) | ✅ **Exact** | §2.2.1.6 | Recent COA updates committed |
| Check Registry / Check Disbursement | 🟡 **Partial** | §2.3.5 *Check Disbursement Journal* | Registry and processing exist; the CKDJ journal format itself not confirmed |
| Liquidation Voucher / Cash Advances | ⬜ **Correction 2026-12-02: print-only, not a workflow** | §2.3.3 *Cash Advances and Liquidation*; District §1.4.3 | **Previous rows (here and in §13/§14) overstated this.** A full re-verification sweep found: `liquidation-voucher-page.php` is a **0-line empty stub**, `DisbursementVoucherService.php` has zero "LIQUIDATION" matches, and no Cash Advance page/service exists anywhere (`find app/pages -iname "*cash-advance*"` → nothing). The only real artifact is `LvPrintService.php` — a substantial **print-form generator** (fields like `ca_dv_number`, `prior_liquidations`) that assumes data from a CA/Liquidation module that doesn't exist. Earlier claims of a "CA & Liquidation demo seed 38" and a Petty Cash module (`PettyCashService`) were **not found anywhere in the repo** — likely carried over from a memory note describing an older, pre-rebuild codebase (see this repo's own memory warning about that). "Petty Cash" only appears as a COA account name (`1-01-01-020`) and inside `LvPrintService`'s print template |
| Deduction Remittance (`remittance-page`, `DeductionRemittanceService`) | ✅ **Exact** | §2.3.10.5 *Deduction Management*, §2.3.10.6 *Remittance Management* | |
| Collections | 🟡 **Partial** | §2.4.2 *Corporate Receipts/Collections Ledger Updates*, §2.4.1 *Collection Performance Tracking* | Performance tracking vs FMD target not confirmed |
| Accountable Officers / Fidelity Bond | ✅ **Exact** | **TD §3.2.1** *Fidelity Bond Coverage* (§3.2.1.1–.5); District §1.2.4 | 60-day aging notification (§3.2.1.4.9) not verified |
| Property Records (PIS API) (`property-record-page.php`, `PropertyRecordService`) | 🟡 **Partial** | §2.1.1.3 *Property & Equipment Records (PIS)* | Searches a PO number in PIS, picks items, saves to `fims.property_records` (one row per PO, items as JSONB). This is PIS-sourced intake, separate from the GL-derived PPE cluster below |
| **PPE / Inventory financial-view cluster** (`InfraIarService.php`, 1683 lines, `app/routes/infra_iar.php` — 30+ endpoints) — **correction 2026-12-02: previously undocumented, not conceptual-only** | 🟡 **Partial — substantially built** | §2.1.1.2 *Fixed Asset Acquisitions*, §2.1.1.4 *Depreciation Tracking*, §2.1.1.5 *Disposal and Transfers*; FMD §1.1.1.6 *short-term obligations from goods received* | Six real, DI-registered custom pages, all GL-account-scoped "live" views computed from posted JEVs (not separate ledger tables): **Work-In-Process** (`work-in-process-page.php`, account `1-04-03-020`), **Construction in Progress** (`construction-in-progress-page.php`, accounts `1-06-99-0{10,20,30}`, incl. Infrastructure SWA/billing-progress and a WIP/CIP→Fixed-Asset **transfer workflow** — `transfer-proforma`/`transfer-submit`), **Fixed Assets** (`fixed-assets-page.php`, incl. a live `depreciate()` pro-forma and MPLC cards), **Merchandise Inventory** (`merchandise-inventory-page.php`, accounts `1-04-01-010-0{1,2}`), **Investment Property** (`investment-property-page.php`), **Property and Equipment for Distribution** (`property-and-equipment-for-distribution-page.php`, accounts `1-04-02-090-0{1,2}` — Land / Building & Community Facilities, a WIP transfer target). No **disposal** endpoint exists (transfer ≠ dispose — still a real gap vs §2.1.1.5), and no account group maps to "supplies and materials inventory" specifically (§2.1.1.9 remains unbuilt) |
| Purchase Request (PR) | ⬜ **Not built as a page** | Regional §1.3.1 | Only `PurchaseRequestPrintService` exists |
| Payable Registry / AP Subsidiary Ledger | ⬜ **Correction 2026-12-02: does not exist** | §2.3.10.1 *Payable Registry*, §2.4.3 *Aging of Due and Demandable Obligations* | **New row — a previous pass had wrongly rated this ✅ "Exact" in §13/§14.** Re-verified by grep: zero matches for `payable_registry` anywhere in `app/` or `_assets/sql/`. The only "payable" artifacts are an incidental `03 - alter_table/06 - …_payable_component.sql` on budget line items, and a derived `accounts_payable` number (obligated − disbursed) computed inline in `BudgetReqCobReportService.php`/`StatusOfFundService.php` — an FMD monitoring figure, not an AP subsidiary ledger with per-vendor aging |
| Financial Accountability Reports (FAR 1–5) | ⬜ **Correction 2026-12-02: does not exist** | §2.2.2.4 *Financial Accountability Reports (FAR 1-5)* | **New row — a previous pass had wrongly rated this 🟡 "FAR1/1-A wired, FAR3 aligned to FMD" in §13/§14.** Re-verified by grep: zero matches for "FAR", "far_1", "FAR1", "financial accountability" anywhere in `app/` or `_assets/sql/`. No FAR service, page, route, or table exists at all |

## 7. Treasury Department — DEVELOPER-GUIDE §8.6

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| Bank Account Management | ✅ **Exact** | **TD §3.2.2** *Active NHA Depository Bank Accounts*, §3.2.1.5.1–.3 | |
| Cash Position (Dashboard / SOA / Reports) | ✅ **Exact** | **TD §3.1.3.1** *Cash Position Reports* | One tab mostly stubbed per the guide |
| Check Processing | 🟡 **Partial** | Accounting §2.3.5; TD §3.1.2 *Receiving Section* | Booklets, register, cancellations, releases, **and a real low-stock alert** — `CheckProcessingService::RAF_LOW_STOCK_THRESHOLD = 10` plus `getRafSummary()`/`getRafList()`/`getRafYears()` (confirmed 2026-12-02; the service header comment calling RAF "still a stub" is itself stale — `cancelCheck()` and RAF are both fully implemented). `app/pages/accountable-forms-registry-page.php` is a separate **0-line empty stub**, unrelated to this real RAF logic |
| FTLA (`ftla-page`, `FtlaService`, `FtlaPrintService`, `FtlaRequestPrintService`) | 🟡 **Partial** | Accounting §2.3.6 *FTLA Processing*; FMD §1.2.1.8.3 *Validated Fund Transfer Letters* | Payment-JEV submission for FOR_TREASURY DVs recently added. **Correction 2026-12-02:** an earlier pass claimed FTLA has a "Consolidate → JEV prefill" action — that's wrong; the `jev-prefill` route (`/collections/{id}/jev-prefill/{leg}`) exists only on **Collections** (`app/routes/collections.php`, `collections-page.php`), not FTLA. `FtlaService::TRANSFER_TYPES` does genuinely include `CROSS_ACCESS`, `REVERSION`, `ERRONEOUS_CHARGEABILITY`, `ERRONEOUS_DEPOSIT` as selectable transfer types with a full approval-status pipeline (`DRAFT→FOR_RM_APPROVAL→…→VALIDATED→SUBMITTED_TO_ACCOUNTING`) — see the corrected Cross Access row below |
| Inward Sweep Schedule (fund sweeping) | 🟡 **Partial — now built** | TD §3.2.3 | `app/pages/fund-sweeping-page.php` + `BankManagementService` (previewFundSweep/processFundSweep); bulk-prepares draft FTLAs from Region/Office un-swept Deposits. User-triggered (not automatic), day-of-week configurable (§3.2.3). Manual assignment of main_depository_account_id required per Bank Account. |
| Cross Access & Reversion; Erroneous Chargeability | 🟡 **Partial — correction 2026-12-02: built, not absent** | TD §3.1.3.2, §3.1.4 | **A previous pass rated this ⬜ "Not built" — wrong.** `FtlaService::TRANSFER_TYPES` includes `CROSS_ACCESS` ("Cross Access"), `REVERSION` ("Reversion"), `ERRONEOUS_CHARGEABILITY`, and `ERRONEOUS_DEPOSIT` as real, selectable FTLA transaction types, each running the same approval-status pipeline as a normal fund transfer. It's built as an **FTLA transaction type**, not a standalone cross-access module — a real but differently-shaped implementation, same pattern as the Purchase Order direction mismatch (§11 note 3) |
| Approved Office Orders for Disbursing | 🟡 **Partial — correction 2026-12-02** | TD §3.2.4 | `fidelity-bond-page.php` has a real "Upload Office Order (max 25MB)" file-attachment UI tied to officer designation — not a bare ⬜. But the page's own header comment states Office Order *issuance* is tracked by a different module not present here, and `office_order_requests` is referenced only as a table other modules would FK into, never implemented. So: document attachment exists; a dedicated designation/issuance-tracking workflow does not |

## 8. FMD Fund Sourcing & Monitoring — DEVELOPER-GUIDE §8.7–§8.8

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| SARO / NCA Tracking (`saro-registry-page`) | ✅ **Exact** | **FMD §1.2.1.4** *SARO*, §1.2.1.6 *NCA*, §1.1.2.13, §1.2.1.7 | Tree SARO → NCA; `unreleased` balance kept in sync |
| Supplemental Fund Tracking | ✅ **Exact** | FMD §1.2.1.8.4–.8, §1.1.2.11 | |
| Trust Funds | ✅ **Exact** | FMD §1.1.2.10, §1.2.1.10; TD §3.1.4.2 | |
| Fund Sourcing Dashboard | 🟡 **Partial** | FMD §1.1.2.1, §1.1.2.9 *Status of NG Support* | Aggregates only |
| Pricing Requests | 🟡 **Partial — backend real, page empty (2026-12-02)** | Accounting §2.1.2.9 *Pricing Coordination with FMD* | **Correction:** the "no SQL file" claim is out of date — `fims_pricing_requests.sql` + `fims_pricing_request_attachments.sql` exist, and `PricingRequestService.php` (615 lines) + route `pricing_requests.php` are real and wired. But `app/pages/pricing-page.php` — the actual front end — is a **0-line empty file**, though it's registered in `definitions.php`/`userlevelsettings.php`. Backend ready, no working UI |
| `fmr-page` | ✅ **Resolved 2026-12-02** | FMD §1.1.2.7 *FMR* | `FmrService.php` (924 lines) + `fmr-page.php` (396 lines), real and wired. No submission-history table found — matches "built on demand, no saved history" (§11 note 7) |
| `bur-page` | ✅ **Resolved 2026-12-02** | — | `BurService.php`-backed, 395 lines, real page — not a stub |
| `ledger-budget-allocation` | ✅ **Resolved 2026-12-02** | — | A distinct feature: a budget-earmark running-balance/drill-down ledger (`LedgerBudgetAllocationService::fetchLedger()`/`runningBalances()`), not a duplicate of COB |
| `rfa-laa-monitoring-page.php` | ✅ **Resolved 2026-12-02** | — | 710 lines, real; separate from `memo-req-page.php`'s RFA/LAA request-entry tabs — this is the monitoring/status view |
| `fund-source-page.php`, `program-sources-page.php` | ⬜ **Resolved 2026-12-02: both empty stubs** | Accounting §2.1.2.10 | Both confirmed **0-line empty files**. The real fund-source/type-of-fund assignment logic lives elsewhere: `TypeOfFundService`/`ProgramSourceService` feed a "Type of Fund" lookup field inside `budget-req-page.php`'s line-item form, not standalone pages |
| `accountable-forms-registry-page.php`, `cba-memo-request-page.php`, `rfa-laa-memo-request-page.php` | ⬜ **Resolved 2026-12-02: stubs/redirects, not features** | — | `accountable-forms-registry-page.php` is a 0-line empty stub (real RAF logic lives in Treasury's `CheckProcessingService`, see §7). `cba-memo-request-page.php` and `rfa-laa-memo-request-page.php` are both 8-line files — thin redirects into `memo-req-page.php`'s tabs, not separate features |

## 9. Print forms — DEVELOPER-GUIDE §8.9

⬜ **No SRS** as a module. `PrintService` (`POST /print/{doc}`) drives CBA, CAF, RFA, LAA(+request), FTLA(+request), CFA, MEMO, PO, PR, IAR, LV, JEV and DV. They serve the SRS bullets "generate … document with official format" (FMD §1.1.1.2.4, §1.1.1.4.2) but no section describes the print layer. See `system_docs/modules/PRINT-FORMS.md`.

## 10. Payroll — `PAYROLL_*.md`, `payroll*` routes/services

| Feature | Alignment | SRS section(s) | Note |
|---|---|---|---|
| Payroll Setup (items master) | 🔵 **Conceptual** | Accounting §2.3.9.2 | |
| Payroll Management (monthly Excel import) | ✅ **Exact (title)** | §2.3.9.2, §2.3.9.1 *Payroll Dashboard* | Payroll DV is prepared in the DV module |
| Payroll Disbursement | 🟡 **Partial** | §2.3.9.3 | Via DV module, no dedicated page |
| Payroll Remittance | ✅ **Exact** | §2.3.9.4 | `app/pages/remittance-page.php` + `remittance-list-page.php` + `DeductionRemittanceService` wired; one remittance DV per agency per month; PENDING → IN_DV → REMITTED → CONFIRMED workflow with status tracking in `fims.payroll_remittances`; agencies (GSIS/BIR/PhilHealth/Pag-IBIG/others) auto-detected from deduction items; email notifications to agencies on release |
| GCG and DBM Report; Income & Taxes Withheld | 🟡 **Partial — GCG confirmed, DBM not** | §2.3.9.5, §2.3.9.6 | `GcgReportPrintService.php` is real (model/PDF/xlsx export methods) and generates a GCG-format report. No separate DBM-specific report variant found in the same file or elsewhere — DBM reporting remains unconfirmed, not just "unverified" in the generic sense |
| Annualization of Withholding Taxes | ✅ **Exact — re-verified 2026-12-02** | §2.3.10.8 | `AnnualizationPrintService.php`, `Bir2307PrintService.php`, `Bir2316PrintService.php` are all real; `atc_lines`/`voucher_deductions` confirmed as the vendor-EWT data source. **Correction:** the earlier "seed 42" citation is dropped — `_assets/sql/` has no numbered demo-seed folders at all (its top level is flat: `00 - public`, `00 - uac`, `01 - fims` only), so that citation was unverifiable and likely stale |

---

## 11. Findings & honesty notes

1. **`uac` has zero SRS coverage.** Every feature in DEVELOPER-GUIDE §8.1 is platform
   infrastructure the department SRS docs simply never describe, because none of the five docs is
   about system administration — they're each one department's business process. This isn't a gap
   in what's built; it's a gap in what these particular SRS documents cover at all. If a System
   Administration SRS exists elsewhere (it isn't under `system_docs/modules/` or
   `_assets/System Requirements/` today), this doc should be updated to cite it.
2. **The built "Budget Request" feature is a reinterpretation, not an implementation, of the SRS's
   CBA/RFA/LAA/COB document chain.** The SRS's actual Financial Planning & Control workflow (FMD
   §1.1.1.1–§1.1.1.9) is almost entirely **not built**: CBA issuance with official-format numbering
   and GM-signed transmittal, RFA processing with CAF issuance, LAA with streamlined (no-GM)
   approval, document-completeness checklist validation, and the whole Financial Monitoring Section
   (§1.1.2.1–§1.1.2.16 — COB prep, FMR generation, SARO/NCA tracking, Trust Fund/NDRRMC status,
   fund-balance aging) and Fund Sourcing Division (§1.2.1.1–§1.2.1.10 — cross-access/borrowing,
   SARO/NCA processing from DBM, supplemental fund requests) have **no built equivalent at all**.
   What exists instead is a Program/Project/COA-line-item planning cascade that covers some of the
   same ground conceptually (budget ceilings, line-item detail, an approval state machine) but
   isn't the document-centric workflow the SRS specifies. Don't assume "Budget Request is done" —
   it's a different design occupying similar territory.
3. **Purchase Order direction mismatch is a real design decision to revisit, not just missing
   scope.** Regional §1.3.2 wants a record-only intake of externally-pre-approved POs; what's built
   is a self-contained origination-to-approval workflow. Both are legitimate designs — but if this
   feature is ever asked to satisfy Regional's SRS literally, the gap is the *workflow shape*, not
   a missing field.
4. **Chart of Accounts and Responsibility Center are the strongest matches in the whole repo** —
   both land cleanly on Accounting §2.2.1.6, with the SRS's own bullet list almost exactly
   describing what's implemented. If asked "what's actually SRS-compliant today," lead with these
   two.
5. **Vendors/Supplier-Contractor Records exists in three separate SRS docs with three different
   scopes** (Accounting/Voucher-Section-wide, per-Regional-office, per-District-office) and this
   repo has one unscoped version. Worth a deliberate decision later: either the one `fims.vendors`
   table stays the single source of truth system-wide (simplest, diverges from all three SRS
   scopings), or region/district scoping gets added when Regional/District work actually starts.
6. **`fims.expense_class` sits at the intersection of two gaps**: loosely SRS-matched (closest is
   FMD §1.1.3.4's PS/MOOE/Trust Fund/Equipment Outlay list, not an exact title match) *and*
   structurally orphaned in the live schema (see `system_docs/ERD/README.md` §3 — no FK references
   it since `budget_req.expense_class_id` was dropped). Both facts point the same direction: this
   table's design hasn't been revisited since the Budget Request redesign that removed its only
   consumer.

7. **The original honesty note #2 is partly out of date.** Memo Request (CBA/RFA/LAA), COB monitoring, SARO/NCA, Trust and Supplemental tracking are built since 2026-11-09. The *document-chain* gaps that remain are the GM-signed transmittal, completeness-checklist validation, and the saved history of FMR generation (the FMR itself is built since 2026-11-30 — generated on demand from the COB, see `system_docs/modules/FMR.md`). **Correction 2026-12-02:** borrowing/cross-access is *not* a remaining gap — it's built as `FtlaService::TRANSFER_TYPES` (`CROSS_ACCESS`/`REVERSION`), see note 13.
8. **Treasury is no longer "not built".** Bank Accounts, Cash Position, Check Processing, FTLA and Fidelity Bond exist; Fund Sweeping and cross-access are now partially/fully built as of 2026-11-25.
9. **Several rows in §6/§8 are marked unverified on purpose.** This refresh matched pages to SRS titles and the developer guide; it did not exercise each page against the SRS bullet text. Treat "not verified" as a to-do, not a gap or a pass.
10. **Payroll is now complete (2026-11-16).** Six services (`PayrollManagementService`, `PayrollRemittanceService`, `PayrollSetupService`, `PayrollDeductionService`, `PayrollEmployeeService`, `PayrollRecordService`), ~10 SQL tables (`fims_payroll_employees`, `_deduction_types`, `_periods`, `_records`, `_deductions`, `_remittances`, `_items`, `_record_items`, `_annualization`, `_de_minimis_benefits`), 3+ pages. §2.3.9.1–§2.3.9.4 and §2.3.10.8 (Annualization) confirmed built 2026-12-02; §2.3.9.5–§2.3.9.6 (GCG/DBM reports) — GCG confirmed, DBM not. **Correction:** earlier "7 SQL tables" and "seed 42" citations are dropped — re-verification found ~10 tables and no numbered demo-seed folder anywhere in `_assets/sql/`.
11. **Fund Sweeping added 2026-11-25.** Full `fund-sweeping-page.php` + `BankManagementService` endpoints; user-triggered (not automatic), day-of-week configurable per `fims.app_settings`. Closes TD §3.2.3 gap.
12. **Bank Reconciliation's new approval workflow and GL's new Per-Project ledger (both 2026-12-01) are engineering additions, not SRS gap closures.** Neither §2.2.1.7 (Account Reconciliations) nor §2.1.2.2 (Ledgers per Program/Project) asks for a `Draft→Prepared→Reviewed→Certified` state machine or a name-matched project/program rollup — both outrun their cited requirement rather than merely satisfying it. The project-ledger join is also worth flagging on its own: it resolves "which project" from a DV's free-text field or the SL account title, because no posting table carries a real project FK — a best-effort bridge, not a first-class dimension.
13. **A full re-verification sweep on 2026-12-02 found several memory-sourced "built ✅" claims in this document were false, and a few "not built ⬜" claims were too conservative — both because earlier passes trusted memory notes instead of grepping the live `app/` tree.** This repo's own memory system carries an explicit warning ("repo was restarted from scratch 2026-11-06… most memories describe a different, older predecessor codebase — verify paths exist before trusting them") that earlier passes of this document did not apply. Corrections made 2026-12-02, grep-verified against `D:\projects\fims-nha`:
    - **False positives (claimed built, don't exist):** Payable Registry / AP subsidiary ledger (zero matches anywhere), FAR 1–5 reports (zero matches anywhere), Petty Cash module (`PettyCashService` doesn't exist — "petty cash" only appears as a COA account name and inside a print template), Cash Advance & Liquidation workflow (`liquidation-voucher-page.php` is a 0-line dead stub; only a print-form service, `LvPrintService`, exists), "FTLA Consolidate → JEV prefill" (the `jev-prefill` route is actually a **Collections** feature, not FTLA's), LIBIS as a data-integration pipeline with GL/SL split and ACCT_TYPE mapping (LIBIS appears in code only as a JWT login/session-source tag — `uac.jwt_sessions`, columns defaulting to values like `'LIBIS'`/`'FIMS'` — no data pipeline exists), "FAR 3 ↔ FMD hybrid" (zero matches for "FAR 3" anywhere).
    - **False negatives (claimed not built, actually exist):** the `InfraIarService` PPE/Inventory cluster — six real, wired pages (Work-In-Process, Construction-in-Progress, Fixed Assets, Merchandise Inventory, Investment Property, Property-for-Distribution) backed by a 1683-line service with 30+ endpoints — previously undocumented entirely; Opening Balance & Closing Balance (`OpeningBalanceService`/`ClosingBalanceService`, both real with carry-forward/reversal); Cross-Access/Reversion/Erroneous-Chargeability (built as `FtlaService::TRANSFER_TYPES`, not a standalone module); NDRRMC fund tracking (real routing-date fields in the SARO form); a check-stock low-stock alert (`RAF_LOW_STOCK_THRESHOLD` in `CheckProcessingService`); an Office-Order document-upload UI inside Fidelity Bond (though not a full designation/issuance workflow); `fmr-page`/`bur-page`/`ledger-budget-allocation`/`rfa-laa-monitoring-page` (all real, previously left "unverified").
    - **Take-away:** every claim in this document citing a specific file, table, or service name should be treated as *that session's* grep result, not a durable fact — re-verify before relying on it for a decision, especially anything carried forward from before 2026-12-02.

## 12. Coverage by SRS document (rough, feature-count basis)

| SRS document | Sections cited above | Total numbered sections in doc | Rough coverage |
|---|---|---|---|
| **FMD** (`SOFTWARE-REQUIREMENT-SPECIFICATION-FMD-v4.docx`) | ~21 cited (Budget cascade, COB, CBA/RFA/LAA memos, SARO/NCA/Trust/Supplemental, FMR, BUR, Cross-Access/Reversion, NDRRMC) | 42 | **Moderate** — Fund Sourcing & tracking are genuinely matched (§8); FMR is built on demand without saved history; Cross-Access/Reversion and NDRRMC turned out to be built (2026-12-02 correction), not missing; checklist validation and GM transmittal remain not built |
| **Accounting** (`…Accounting-Department-v4-final-revision.docx`) | ~34 of ~68 numbered items cited after the 2026-12-02 re-verification (§6, §10) — **down from ~37** after removing Payable Registry, FAR 1–5, and CA/Liquidation/Petty Cash (none exist), partly offset by newly-confirmed Opening/Closing Balance and the InfraIarService PPE cluster | ~68 | **Moderate, revised down** — bookkeeping, vouchers, ledgers (incl. per-project/per-program GL view), remittance, payroll core, Annualization of Withholding Taxes, and the PPE/inventory financial-view cluster are built; **Payable Registry, FAR 1–5, Cash Advance/Liquidation workflow, and Petty Cash do not exist in this codebase** despite earlier claims — see §11 note 13 |
| **Regional** (`…REGIONAL-V4.docx`) | 4 cited (§1.3.1 PR — unmatched, §1.3.2 PO — partial, §1.3.3 Vendors — partial, §1.4.1 DV — exact, §1.6.1 COA — consumer-only) | 29 | Low — no region-scoped workflow; DV reuse is the main overlap |
| **District** (`…District-V4.docx`) | 2 of 18 tables cited | 18 | Low — Supplier masterlist/DV overlap via the head-office modules (Liquidation itself is print-only, see §6); no district-scoped scoping |
| **TD** (`…TD-v4.docx`) | Bank accounts, Cash Position, Fidelity Bond, FTLA-adjacent, Fund Sweeping, Cross-Access/Reversion, check-stock alert (§7, §6) | ~40 numbered items | **Partial, revised up** — Fidelity Bond, Bank Accounts, Cash Position, Fund Sweeping and Cross-Access/Reversion (as an FTLA transfer type) now confirmed built; LIBIS integration is NOT a data pipeline (login-tag only); genuine gaps remain: invoice/booklet monitoring, full office-order issuance tracking, CRR/CRDR as distinct reports (only a combined CRDJ exists) |

This table is a feature-count sanity check, not a certification — a cited section being "covered"
above usually means 🟡/🔵, not ✅. Only §2.2.1.6 (Chart of Accounts/Responsibility Center) earns an
unqualified ✅ against its full SRS text.

---

## 13. Simplified-FIMS Proposal Cross-Match (`Summary Acctg/FMD/Treasury.pdf`)

Added 2026-12-02. These three PDFs (`Summary Acctg.pdf`, `Summary FMD.pdf`, `Summary Treasury.pdf`,
sitting at the repo root — **untracked in git as of this update**, not yet moved under
`system_docs/`) are a **different artifact** from the five SRS docs cross-matched in §1–§10: each is
a two-column condensation — *"Original SRS requirement"* (a short label, not the SRS's own numbered
text) → *"Proposed treatment in simplified FIMS"* (the design decision FIMS actually commits to) —
plus a recommended menu structure per department. Read them as the **product-management
translation layer** between the raw SRS asks and what this repo builds, not as the SRS itself.

Because the left column is already a paraphrase, the table below rates the **right column** (the
simplified-FIMS commitment) against the current codebase, using the same ✅/🟡/🔵/⬜ scale as §1–§10.
🔵 here means *not checked in this pass* (genuinely unverified), not "conceptual-only" as in earlier
sections — treat 🔵 rows as a to-do list, not a verdict.

### 13.1 Accounting Department (AD)

| Simplified-FIMS item (proposed treatment) | Status | Note |
|---|---|---|
| Financial balances and movements of PPE | 🟡 | **Corrected 2026-12-02**: covered by the `InfraIarService` PPE cluster (Fixed Assets, Investment Property, Property for Distribution) + Property Records (PIS), §6 — not just Property Records alone |
| Recognition through DV or approved JEV (fixed assets) | ✅ | Standard DV/JEV posting path; WIP/CIP→Fixed-Asset transfer-submit also posts |
| Integration with Property Information System (PIS) | 🟡 | Coverage gap — PIS API doesn't cover all FIMS needs ([[project_pis_api_gap]]) |
| Import approved depreciation schedules and post JEV | 🟡 | `fixed-assets-page.php` runs a live pro-forma `depreciate()`, not an *imported schedule* — still a gap vs. the proposed treatment's wording, but far more built than previously recorded |
| Record financial effects from approved property transactions (disposal/transfer) | 🟡 | **Corrected 2026-12-02**: WIP/CIP → Fixed Asset **transfer** is built (`transfer-proforma`/`transfer-submit` in `InfraIarService`); **disposal** has no endpoint anywhere — half built, not wholly ⬜ |
| Financial inventory balances and movements (dashboard) | 🟡 | **Corrected 2026-12-02**: `InfraIarService` provides live category/summary views for WIP, CIP, Merchandise Inventory, Fixed Assets, Investment Property, Property-for-Distribution (`wipSummary`, `cipSummary`, `miCategories`, etc.) across 6 real pages — not a dashboard-shaped single screen, but the underlying balances/movements views exist. The repo-root `Construction-In-Progress-…xlsx` / `Work-In-Process-Inventory-…xlsx` files are reference samples, separate from this built feature |
| Inventory valuation and cost recognition (merchandise) | 🟡 | **Corrected 2026-12-02**: `merchandise-inventory-page.php` + `InfraIarService::merchandiseInventory()`, accounts `1-04-01-010-0{1,2}` — built as a GL-derived balance view; "valuation and cost recognition" as a distinct costing method not confirmed |
| Financial recording of supplies/materials acquisitions, issuances, adjustments | ⬜ | Still not built — no `InfraIarService` account group maps to supplies/materials (its accounts are WIP/CIP/Merchandise/Fixed-Asset/Investment-Property/PED only) |
| Receivable balances, aging and collection monitoring | 🟡 | Collections row, §6 |
| Accounting SL and external receivable reconciliation | 🟡 | **Corrected 2026-12-02**: no dedicated "BAPD Receivables" subsystem exists in this repo (zero matches for "BAPD"/"PCDS" anywhere in `app/`) — receivable-adjacent logic lives only inside `CollectionsService`/`collections-page.php` and the Balance Sheet/Income Statement pages; no standalone receivables-aging module |
| Financial cost accumulation per program/project | 🟡 | **Corrected 2026-12-02**: no dedicated "PCDS Project Costing Dashboard" exists (zero matches for "PCDS" anywhere) — the real project-costing answer is `InfraIarService`'s project tagging (`infra-iar-form.php`, WIP/CIP pages) plus `GeneralLedgerService::fetchProjectLedger()`, both already covered above |
| System-generated project subsidiary ledger | 🟡 | Now built — GL Per-Project/Per-Program ledger, 2026-12-01 (§6); name-matched, not FK-based |
| Fund-level financial ledgers (special program funds) | 🟡 | Trust/Supplemental tracking lives on the FMD side (§8); no dedicated AD fund ledger |
| GL-based income and expense reports | ✅ | Balance Sheet / Income Statement pages, §6 |
| Revenue recognition and collection entries | 🟡 | Collections / CRDJ, §6 |
| DV and JEV transactions (expense processing) | ✅ | |
| Recognition, billing reference and collection monitoring (admin fees) | 🔵 | Unverified |
| Approved pricing references; no separate pricing engine | 🟡 | **Corrected 2026-12-02**: `PricingRequestService` + SQL tables are real; `pricing-page.php` (the UI) is a 0-line empty stub — backend ready, no front end, §8 |
| AP aging report | ⬜ | **Corrected 2026-12-02**: no Payable Registry exists at all (see §6) — only a derived `accounts_payable` figure (obligated − disbursed) in FMD's `BudgetReqCobReportService`/`StatusOfFundService`, not a per-vendor AP ledger with aging |
| Appropriation and fund-level financial monitoring (GAA per SARO) | ✅ | SARO/NCA Tracking, §8.7 (FMD side) |
| Posted/unposted transactions, account balances (bookkeeping dashboard) | ⬜ | No unified dashboard; pages exist individually |
| Separate accounting books using common master data | ✅ | `fims.books`, §8.5 2026-11-15 |
| Automatic numbering by applicable series (JEV no.) | ✅ | |
| Central accounting engine (GL/SL posting) | ✅ | |
| Accounting journals (auto-generated) | ✅ | |
| Centralized GL and SL master data (COA/UACS) | ✅ | Exact, §3 |
| Reconciliation and adjusting entries (account reconciliation) | ✅ | Bank Reconciliation + approval workflow, 2026-12-01 (§6) |
| General JEV processing (adjusting entries) | 🟡 | Standalone (no-DV) JEVs with a `jev_classification` field (incl. `ADJUSTING`) are part of the confirmed Journal Entry Vouchers feature above; a dedicated "DCD Adjusting Entries mirror" claimed by an earlier pass does not correspond to any module name found in this repo (`DCD`/`GAD` don't exist here) — dropped as unverifiable |
| GL/SL inquiry and transaction drill-down | ✅ | Ledger-card pages, §8.5 |
| Financial statement generation per applicable standards | 🟡 | BS/IS/CF/SCE built; per-book vs consolidated, SFO format unconfirmed |
| Pre-closing, adjusted and post-closing TB | 🟡 | One TB view exists (narrowed to postable accounts 2026-12-02); no separate pre-closing/adjusted/post-closing stages |
| Financial accountability reporting (FAR 1–5) | ⬜ | **Corrected 2026-12-02**: zero matches for "FAR"/"far_1"/"financial accountability" anywhere in `app/` or `_assets/sql/` — no FAR service, page, route or table exists. Earlier "FAR1/1-A wired" claim was false, §6 |
| Financial dashboards and comparative reports | ⬜ | Not found |
| Required financial schedules and regulatory reports | 🔵 | Unverified |
| Integrated budget, accounting and treasury reports (fund utilization) | 🟡 | Status of Funds page, §8.7; Treasury side not integrated into it |
| Monthly and quarterly financial reports | 🟡 | Format/cadence unconfirmed |
| Financial performance indicators (scorecard) | ⬜ | Not built |
| Common DV workflow | ✅ | Exact, §6 |
| Integrated CA and liquidation module | ⬜ | **Corrected 2026-12-02**: no CA/liquidation data module exists — `liquidation-voucher-page.php` is a 0-line dead stub, `DisbursementVoucherService` has zero "LIQUIDATION" matches, no cash-advance page/service anywhere. Only `LvPrintService` (a print-form generator) is real, §6 |
| Automatic AP subsidiary ledger (payable registry) | ⬜ | **Corrected 2026-12-02**: zero matches for `payable_registry` anywhere in the repo — this feature does not exist, §6 |
| Generated from approved accounting entries (CKDJ) | ✅ | Confirmed in `GeneralLedgerPrintService.php`, driven by `doc_ref_no` prefix + `fims.collection_reports` |
| Financial entries from confirmed transfers (FTLA) | ✅ | `FtlaService`/`FtlaPrintService` real; full review/approval hierarchy is Treasury-side (§13.3). **Corrected 2026-12-02:** the earlier "Consolidate → JEV prefill" citation was wrong — that route belongs to Collections, not FTLA |
| Petty cash establishment, replenishment and liquidation | ⬜ | **Corrected 2026-12-02**: no `PettyCashService` or petty-cash workflow exists anywhere — "petty cash" only appears as a COA account name and inside `LvPrintService`'s print template, §6 |
| Accrual JEV and payable recognition | 🔵 | Adjusting-entry JEV classification exists (`jev_classification`); a dedicated accrual/payable-recognition workflow beyond that not independently re-verified this pass |
| Import approved payroll financial data | ✅ | Six confirmed payroll services, §10 |
| Payroll DV and payment processing | 🟡 | Via DV module, no dedicated page (same as §6/§10 row) |
| Liability and remittance monitoring (payroll) | ✅ | `PayrollRemittanceService::linkToDisbursementVoucher()` confirmed, Exact §10 |
| Financial reports from available payroll data (GCG/DBM) | 🟡 | **Corrected 2026-12-02**: `GcgReportPrintService` confirmed real (GCG format only); no DBM-specific variant found, §10 |
| Transaction categories under one DV interface (MOOE/CO) | ✅ | |
| Tax and other deduction line items | ✅ | Deduction Management, Exact §6 |
| Replenishment or replacement transaction (cash replacement) | ⬜ | **Corrected 2026-12-02**: no petty-cash or cash-replacement module exists at all (see above) — not merely unverified |
| Import payroll tax results or validated tax schedules (annualization) | ✅ | `AnnualizationPrintService`/`Bir2307PrintService`/`Bir2316PrintService`/`atc_lines` confirmed real, 2026-12-02 |
| Central payee master data (suppliers/contractors) | 🟡 | One flat `fims.vendors`, no office/region scoping — same gap as §4 |
| Shared collection dashboard | 🔵 | Unverified |
| Automatically updated from posted collection entries (corporate receipts ledger) | 🟡 | Collections row, §6 |

### 13.2 Financial Management Department (FMD)

| Simplified-FIMS item (proposed treatment) | Status | Note |
|---|---|---|
| COB preparation, encoding, approval and revision | ✅ | `cob-page.php`, §2 |
| Reference or import approved programs and projects (CPD work program) | 🔵 | Unverified |
| Generate COB report and monitor submission (to DBM) | 🟡 | Report exists; DBM submission tracking (§1.1.2.4) not confirmed |
| Budget adjustment transactions with approval (realignment/supplemental) | 🟡 | Budget Revision + Supplemental Fund Tracking built separately; combined flow not confirmed as one workflow |
| Budget earmarking (CBA issuance) | ✅ | `budget_line_item_earmark`, §2 |
| Automatic document numbering (CBA ID) | ✅ | `allocation_number` template, §2 |
| Fund allotment request workflow (RFA) | ✅ | `memo-req-page.php`, §2 |
| Allotment issuance and monitoring (LAA) | 🟡 | Built but not wired into the DV module, §2 |
| Subprocess of RFA or applicable funding workflow (CAF) | 🔵 | Unverified whether modeled as a distinct subprocess |
| Configurable documentary checklist | ⬜ | Not built — flagged missing in §11 note 2 |
| Read-only access to Accounting AP records | 🔵 | Unverified |
| Integrated budget monitoring dashboard (RFA/CAF/utilization status) | 🟡 | Fund Sourcing Dashboard, §8 — aggregates only |
| Budget utilization ledger | 🟡 | COB monitoring page, §2 |
| System-generated report (FMR) | 🟡 | Built on demand, no saved history, `FmrService.php`/`fmr-page.php` confirmed real 2026-12-02 |
| Fund and budget balance monitoring (new funds/carry-over) | 🔵 | Unverified |
| NG subsidy registry and reporting | 🟡 | Fund Sourcing Dashboard §1.1.2.9 |
| Trust fund registry and utilization | ✅ | §8.7 |
| Special fund monitoring (NDRRMC) | 🟡 | **Corrected 2026-12-02**: `form/saro-processing-form.php` has real NDRRMC routing-date fields (`date_forwarded_ndrrmc`, `days_ndrrmc`) feeding a routing-stage computation (`IN_PROCESS`/`AT_NDRRMC`/`AT_OP`) — a genuine tracking field inside the Supplemental SARO form, not a standalone NDRRMC page |
| Appropriation-year monitoring (GAA per year) | ✅ | Fiscal-year scoping is repo-wide |
| SARO/NCA registry | ✅ | §8.7 |
| Consolidated financial reports (status from departments) | 🔵 | Unverified |
| Report generation and submission status (monthly FMR) | 🟡 | Generation yes; submission-status tracking unconfirmed |
| COB by responsibility center and expenditure category (COE allocation) | ✅ | COB tree by RC, CO/PS/MOOE/EO split, §2 |
| Approved procurement references and budget commitments only (PR/PO) | 🟡 | PO built but wrong *direction* vs intake-only ask (§4); PR not built |
| Budget and funding validation within common voucher workflow (LV/DV) | 🟡 | DV built; explicit FMD funding-validation step unconfirmed |
| Attachments to budget or funding requests (memo proposals) | 🔵 | Unverified |
| PS, MOOE and CO monitoring (operating expense utilization) | 🟡 | COB CO/PS/MOOE split exists |
| Financial schedules for applicable amortization transactions | ⬜ | Not built |
| Fund source assignment and validation | ✅ | **Corrected 2026-12-02**: real location is `TypeOfFundService`/`ProgramSourceService` feeding `budget-req-page.php`'s line-item form — the standalone pages `fund-source-page.php`/`program-sources-page.php` are both confirmed 0-line empty stubs, §8 |
| Approved cross-access and reversion workflow | 🟡 | **Corrected 2026-12-02**: built — `FtlaService::TRANSFER_TYPES` includes `CROSS_ACCESS`/`REVERSION`/`ERRONEOUS_CHARGEABILITY`/`ERRONEOUS_DEPOSIT` with a full approval pipeline, as an FTLA transaction type rather than a standalone module, §7 |
| Supplemental funding workflow | ✅ | Supplemental Fund Tracking, §8.7 |
| MOA financial registry and supporting documents (trust fund MOAs) | 🔵 | Unverified |
| Integrated fund monitoring report (funds raised/obligations/disbursements) | 🟡 | **Corrected 2026-12-02**: the earlier "FAR 3 ↔ FMD hybrid" citation was false (FAR doesn't exist, see §6) — rate this via `StatusOfFundService` only, §8 |

### 13.3 Treasury Department (TD)

| Simplified-FIMS item (proposed treatment) | Status | Note |
|---|---|---|
| Payment monitoring dashboard (check disbursement) | 🔵 | Unverified |
| Generate checks from approved DVs | ✅ | Check Preparation tab, §7 |
| Configurable check templates (multiple formats/batch) | 🔵 | Unverified |
| Bank and fund balance validation (cash availability) | 🟡 | Cash Position dashboard, §7 |
| Centralized check register | ✅ | §7 |
| Accountable forms registry (inventory of checks) | ✅ | RAF inventory tab, computed live inside `CheckProcessingService`/`check-registry-page.php`, §7. **Note:** the dedicated `accountable-forms-registry-page.php` file is a 0-line empty stub — this item is covered by Check Processing, not that file |
| Configurable minimum stock alert | 🟡 | **Corrected 2026-12-02**: a low-stock alert is real — `CheckProcessingService::RAF_LOW_STOCK_THRESHOLD = 10` — but it's a hardcoded class constant, not admin-configurable per the proposal's wording, §7 |
| Controlled cancellation and reissuance | ✅ | §7 |
| Release record and acknowledgment (proper claimants) | ✅ | §7 |
| Check transmittal and receipt monitoring (Regions/Depts) | ✅ | §7 |
| Status and aging report (unreleased/unclaimed checks) | 🔵 | Unverified |
| Check status and reconciliation (outstanding/stale/encashed) | 🔵 | Unverified |
| Document tracking (return of paid DVs) | 🔵 | Unverified |
| Fund transfer workflow (FTLA preparation) | ✅ | §7 |
| Configurable approval hierarchy (FTLA review/approval) | 🟡 | FTLA built; configurable hierarchy not confirmed |
| Transmittal record (to bank) | 🔵 | Unverified |
| Upload bank confirmation (validated FTLA) | ✅ | "Validated Fund Transfer Letters", FMD §1.2.1.8.3, §6 |
| Automatic routing to Accounting (FTLA submission) | ✅ | **Corrected 2026-12-02**: the earlier "Consolidate→JEV prefill" citation was wrong (that's a Collections feature, §6); routing is real via `FtlaService`'s own approval-status pipeline ending in `SUBMITTED_TO_ACCOUNTING` |
| Internal fund transfer transaction (between bank accounts) | 🔵 | Unverified |
| Corrective transfer and accounting adjustment (erroneous chargeability) | 🟡 | **Corrected 2026-12-02**: built — `FtlaService::TRANSFER_TYPES` includes `ERRONEOUS_CHARGEABILITY`/`ERRONEOUS_DEPOSIT` as real transfer types, §7 |
| Payment of approved payroll DVs | ✅ | Payroll DV via DV module |
| Payment of approved remittance DVs | ✅ | Payroll Remittance |
| Daily collection and deposit monitoring (cash receiving dashboard) | 🟡 | Partially covered by Cash Position dashboard |
| Daily collection summary and manual collection recording | 🔵 | Unverified |
| Integration of approved daily financial summaries (LIBIS collections) | ⬜ | **Corrected 2026-12-02**: no LIBIS data-integration pipeline exists — the only LIBIS reference anywhere in `app/` is as a JWT login/session-source tag (`uac.jwt_sessions`, `system` column defaulting to values like `'LIBIS'`/`'FIMS'`). No GL/SL split, ACCT_TYPE mapping, or data pipeline is implemented — the earlier memory-sourced claim describing one was false for this codebase |
| System-generated CRR | 🟡 | **Corrected 2026-12-02**: no literal "CRR"/"Cash Receipt Register" exists — what's built is **CRDJ**, a combined Collections+Deposits journal (`GeneralLedgerPrintService.php`, fed from `fims.collection_reports`) that conceptually covers the same ask under a different acronym, not a separate report |
| System-generated CRDR | 🟡 | Same CRDJ as above — "CRR" and "CRDR" are the same one combined journal in this codebase, not two distinct reports |
| Imported LIBIS payment application data | ⬜ | **Corrected 2026-12-02**: not found — consistent with LIBIS having no real data-integration pipeline, see above |
| Collection and deposit accountability report (per officer) | 🟡 | Accountable Officers/Fidelity Bond exists; accountability report not confirmed |
| Collection source classification (LGUs/agencies) | 🔵 | Unverified |
| LIBIS integration or accountable forms registry (NHA invoice inventory) | ⬜ | Not built |
| Stock and issuance monitoring (invoice booklets) | ⬜ | Not built |
| Cash position dashboard (daily) | ✅ | §7 |
| Central bank account master data | ✅ | §7 |
| Cash availability by bank and fund | ✅ | Available Cash Balances Tracking tab, §7 |
| Cash inflow/outflow monitoring (general fund cash flow) | ⬜ | Intentionally stubbed (`cash_flow` report type), §7 |
| Approved interfund cash transactions (cross-access) | 🟡 | **Corrected 2026-12-02**: built via `FtlaService::TRANSFER_TYPES` (`CROSS_ACCESS`), same evidence as §13.2's FMD row |
| Reversion and settlement transactions (cash reversions) | 🟡 | **Corrected 2026-12-02**: built via `FtlaService::TRANSFER_TYPES` (`REVERSION`), same evidence as §13.2's FMD row |
| Subsidy cash monitoring (NG subsidy balances) | 🔵 | Unverified |
| Shared registry with FMD (SARO/NCA fund downloads) | ✅ | Shared `fims.fund_tracking` table, §8.7 |
| MOA-linked cash receipts (trust fund downloads) | 🔵 | Unverified |
| Cash balances per trust fund and bank | 🔵 | Unverified |
| Centralized fidelity bond registry (dashboard) | ✅ | §6/§7 |
| Bond coverage, premium and validity (AO bond register) | ✅ | §6 |
| Registry updates and expiration alerts (renewal/cancellation/increase) | 🟡 | 60-day aging notification not verified, §6 |
| Central bank master file (authority-wide accounts) | ✅ | §7 |
| Fund sweeping schedule and actual transfer recording | ✅ | Built 2026-11-25, §7 |
| Accountable officer designation records (approved office orders) | 🟡 | **Corrected 2026-12-02**: `fidelity-bond-page.php` has a real "Upload Office Order" file-attachment UI tied to officer designation; a dedicated issuance/designation-tracking workflow is confirmed absent (the page's own comments say so), §7 |
| Read-only access to applicable Accounting records (SL/NOCA viewing) | 🔵 | Unverified |

### 13.4 Notes on this pass

- **This section was fully re-verified 2026-12-02** against the live `app/` tree (three parallel
  grep sweeps, one per department) after discovering that the first pass of §13/§14 had leaned on
  memory notes instead of checking files, and several memory notes turned out to describe a
  different, older predecessor codebase. See §11 note 13 for the full list of corrections. Rows not
  explicitly touched by that sweep (still 🔵) remain genuinely unverified — a to-do list, not a
  verdict.
- The simplified-FIMS proposal and the actual build agree closely on the **core ledger/voucher
  spine** (DV, JEV, GL/SL, COA, Deduction Remittance/Withholding Tax, Payroll) and on **Treasury's
  check/bank-account/fidelity-bond/fund-sweeping cluster** — these are the same features already
  rated ✅ in §6/§7/§10. **Payable Registry, FAR 1–5, Cash Advance & Liquidation, and Petty Cash are
  not part of this agreement — they don't exist in this codebase**, despite being rated ✅ before
  2026-12-02.
- The proposal surfaces a few gaps that genuinely have no row anywhere else in this document:
  **invoice-booklet monitoring**, **a unified bookkeeping dashboard**, **CRR/CRDR as reports distinct
  from CRDJ**, and **supplies/materials inventory** (the one account group `InfraIarService` doesn't
  cover). Worth tracking as real, open asks.
- Inventory/PPE valuation turned out to be **substantially built**, not the weakest cluster — the
  `InfraIarService` cluster (Work-In-Process, Construction-in-Progress, Fixed Assets, Merchandise
  Inventory, Investment Property, Property-for-Distribution) was undocumented before this pass. The
  repo-root sample schedules (`Construction-In-Progress-…xlsx`, `Work-In-Process-Inventory-…xlsx`)
  are reference material separate from this built feature, not evidence of a missing one. The
  genuinely missing pieces in this cluster are narrower than previously stated: **disposal** (no
  endpoint anywhere — transfer ≠ dispose) and **supplies/materials inventory** (no matching account
  group).

---

## 14. Module-centric index (which built module covers which §13 item)

§13 reads item-first (one simplified-FIMS ask → one status). This table flips it: **module-first** —
for each actual built module/page in `app/`, which §13 items does it answer, and at what rating. Use
this when the question is "what does page X actually cover" rather than "is ask Y covered." Modules
with no simplified-FIMS item mapped to them (UAC, Budget Request cascade, Printing, Notifications —
see §1/§5/§9) are platform/cross-cutting and sit outside all three PDFs, so they're omitted here; see
§11 note 1 for why.

**Fully re-verified 2026-12-02** — every page/service name below was grep-confirmed to exist in
`D:\projects\fims-nha` at the stated path (not carried over from memory). A "0-line stub" note means
the file exists, is registered in `definitions.php`/`userlevelsettings.php`, but is empty — reachable
in theory, dead in practice. See §11 note 13 for what this replaced.

### Accounting Department modules

| Module / page (file, verified) | Backing service | §13.1 items covered | Rating |
|---|---|---|---|
| Chart of Accounts — `chart-of-accounts-page.php` | `ChartOfAccountsService` | Centralized GL and SL master data | ✅ |
| Disbursement Voucher — `app/pages/voucher/{page,form,readone}.php`, route `voucher.php` | `DisbursementVoucherService`, `DvPrintService` | DV/JEV expense recognition, common DV workflow, DV creation and processing, MOOE/CO voucher categories, payroll DV processing | ✅ / 🟡 (payroll DV has no dedicated page) |
| Journal Entry Vouchers — `journal-entry-voucher.php` | `DisbursementVoucherService` (standalone JEV CRUD), `JevPrintService` | System-generated JEV number, GL/SL posting, adjusting entries | ✅ |
| General Ledger / Subsidiary Ledger / Journals — `general-ledger-page.php`, `subsidiary-ledger-page.php`, `journals-page.php` | `GeneralLedgerService` | GL/SL posting, accounting journals, account monitoring/drill-down | ✅ |
| GL Per-Project/Per-Program ledger (2026-12-01) — part of `general-ledger-page.php` | `GeneralLedgerService::fetchProjectLedger()` (line 1086) | Project costing, program/project ledgers | 🟡 (name-matched, not FK-based) |
| Trial Balance — `trial-balance-page.php` | `TrialBalancePrintService` + `GeneralLedgerService` queries | Pre-closing/adjusted/post-closing TB | 🟡 (one stage only, narrowed to postable accounts 2026-12-02) |
| Books of Accounts — no dedicated page, consumed across GL/JEV/TB | `BookService`, `fims.books` (SQL `01 - table/41`) | Separate accounting books using common master data | ✅ |
| Opening Balance / Closing Balance — `opening-balance-page.php`, `closing-balance-page.php` | `OpeningBalanceService`, `ClosingBalanceService` | GL/SL accuracy maintenance (beginning/ending balances) | ✅ (confirmed real 2026-12-02 — previously miscategorized as unbuilt) |
| Bank Reconciliation + approval workflow (2026-12-01) — `bank-reconciliation-page.php` | `BankReconciliationService` | Reconciliation and adjusting entries (account reconciliation) | ✅ |
| Balance Sheet / Income Statement / Cash Flow / Statement of Changes — `balance-sheet-page.php`, `income-statement-page.php`, `cash-flow-page.php`, `statement-of-changes-page.php` | `BalanceSheetService`, `IncomeStatementService`, `CashFlowService`, `StatementOfChangesService` (+ matching `*PrintService`) | Financial statement generation, income & expense monitoring | 🟡 |
| Check Disbursement Journal / ADADJ / CRDJ — print layer inside `journals-page.php` | `GeneralLedgerPrintService` (CKDJ/CRDJ/ADADJ keyed by `doc_ref_no` prefix + `fims.collection_reports`) | Generated Check Disbursement Journal; System-generated CRR/CRDR (via CRDJ, not literal separate reports) | ✅ / 🟡 |
| FTLA (Accounting side) — `ftla-page.php` | `FtlaService`, `FtlaPrintService`, `FtlaRequestPrintService` | Financial entries from confirmed transfers; also carries Cross-Access/Reversion/Erroneous-Chargeability as transfer types (`FtlaService::TRANSFER_TYPES`) | ✅ / 🟡 |
| Deduction Remittance / Withholding Tax — `remittance-page.php` | `DeductionRemittanceService`, `Bir2307PrintService`, `Bir2316PrintService`, `AnnualizationPrintService` | Deduction management, annualization of withholding taxes | ✅ |
| Collections — `collections-page.php` | `CollectionsService`, `CollectingOfficerService` | Revenue recognition, collection monitoring, corporate receipts ledger; also owns the `jev-prefill` route (not FTLA's, see §6/§7 corrections) | ✅ / 🟡 |
| Accountable Officers / Fidelity Bond — `accountable-officer-page.php`, `fidelity-bond-page.php` | `AccountableOfficerService`, `FidelityBondService` | Fidelity bond dashboard, AO bond register; Office-Order document upload (not a full issuance workflow) | ✅ / 🟡 |
| Property Records (PIS intake) — `property-record-page.php` | `PropertyRecordService` | PO-sourced property records into `fims.property_records` (JSONB) | 🟡 |
| **PPE / Inventory financial-view cluster** — `work-in-process-page.php`, `construction-in-progress-page.php`, `fixed-assets-page.php`, `merchandise-inventory-page.php`, `investment-property-page.php`, `property-and-equipment-for-distribution-page.php` | `InfraIarService` (1683 lines, 30+ endpoints) | PPE financial balances, fixed-asset acquisitions, depreciation (pro-forma), WIP/CIP→Fixed-Asset transfer, merchandise inventory valuation | 🟡 (no disposal endpoint; supplies/materials inventory has no matching account group) |
| Payroll system — `payroll-page.php`, `payroll-setup-page.php`, `remittance-list-page.php` | `PayrollManagementService`, `PayrollRemittanceService`, `PayrollSetupService`, `PayrollDeductionService`, `PayrollEmployeeService`, `PayrollRecordService` | Payroll management, payroll remittances (incl. DV linkage), liability monitoring | ✅ |
| Vendors master — `vendors-page.php` | `VendorService` | Central payee/supplier-contractor master data; `coa_account_id`/`sl_code` FK confirmed (alter 50) | 🟡 (one flat table, no office scoping) |
| Pricing Requests — route+service real, `pricing-page.php` is a **0-line empty stub** | `PricingRequestService` (615 lines) | Approved pricing references | 🟡 (backend wired, no working front end) |
| GCG report — no dedicated page (print-only) | `GcgReportPrintService` | Financial reports from available payroll data (GCG only, not DBM) | 🟡 |
| *(no module — confirmed absent 2026-12-02, not merely unverified)* | — | **Payable Registry / AP subsidiary ledger, FAR 1–5, Cash Advance & Liquidation workflow, Petty Cash** (all previously miscategorized as built — see §11 note 13), plus: inventory dashboard as a single screen, supplies/materials inventory, asset disposal, admin fees, unified bookkeeping dashboard, financial data analysis, COA compliance reports, performance scorecard, DBM-specific payroll report, shared collection dashboard | ⬜ |

### FMD modules

| Module / page (file, verified) | Backing service | §13.2 items covered | Rating |
|---|---|---|---|
| Corporate Operating Budget — `cob-page.php` | `CobService`, `CobReportService` | COB preparation/encoding/approval/revision, COE allocation by RC/expenditure category, PS/MOOE/CO utilization (no separate EO class confirmed) | ✅ |
| Memo Request (CBA/RFA/LAA) — `memo-req-page.php` (+ thin redirects `cba-memo-request-page.php`/`rfa-laa-memo-request-page.php`, 8 lines each) | `BudgetAllocationService` | CBA issuance + ID, RFA processing, LAA issuance/monitoring, 4-step approval chain | ✅ / 🟡 (LAA not wired to DV) |
| RFA/LAA Monitoring — `rfa-laa-monitoring-page.php` (710 lines, confirmed real 2026-12-02) | `BudgetAllocationService` | RFA/CAF/utilization status dashboard | 🟡 |
| Budget Revision — `budget-revision-page.php`, `form/budget-rev-review.php` | `BudgetRevisionService` (2020 lines) | Budget adjustment with approval (realignment) | 🟡 |
| Fund Sourcing Dashboard — `fund-sourcing-dashboard-page.php` | — | Integrated budget monitoring dashboard, NG subsidy registry | 🟡 (aggregates only; page itself documents `cross_access_funds` as not carried in the real payload) |
| Fund Tracking (SARO/NCA/Trust/Supplemental) — `saro-registry-page.php`, `trust-funds-page.php`, `supplemental-funds-page.php` | `fund_trackingServices.php`, `fims.fund_tracking` | Trust fund registry/utilization, GAA per year, SARO/NCA registry, supplemental fund requests, NDRRMC routing fields (inside `form/saro-processing-form.php`) | ✅ / 🟡 |
| FMR — `fmr-page.php` (396 lines, confirmed real 2026-12-02) | `FmrService` (924 lines) | Financial Monitoring Report | 🟡 (generated on demand, no saved history) |
| BUR — `bur-page.php` (395 lines, confirmed real 2026-12-02) | `BurService` | Budget utilization ledger | 🟡 |
| Ledger Budget Allocation — `ledger-budget-allocation.php` (313 lines, confirmed a distinct feature 2026-12-02) | `LedgerBudgetAllocationService` (`fetchLedger()`/`runningBalances()`) | Budget utilization ledger (earmark running balance), distinct from COB | 🟡 |
| Status of Funds — `status-of-fund-page.php` | `StatusOfFundService`, `StatusOfFundPrintService` | Integrated fund monitoring report (funds raised/obligations/disbursements) | 🟡 |
| Purchase Order — `app/pages/po/*` | `PurchaseOrderService`, `PurchaseOrderPrintService` | Approved procurement refs + budget commitments (PR/PO) | 🟡 (wrong workflow direction vs. Regional's intake-only ask; PR has no page, only `PurchaseRequestPrintService`) |
| Disbursement Voucher (consumer) — shared with AD | `DisbursementVoucherService` | Budget/funding validation within common voucher workflow (LV/DV) | 🟡 |
| Fund source / Type of Fund — no standalone page; feeds `budget-req-page.php`'s line-item form | `TypeOfFundService`, `ProgramSourceService` | Fund source assignment and validation | ✅ |
| FTLA transfer types (shared with Treasury) — `ftla-page.php` | `FtlaService::TRANSFER_TYPES` | Cross-access and reversion workflow, erroneous chargeability | 🟡 (built as FTLA transfer types, not a standalone module) |
| *(no module — confirmed absent or stub 2026-12-02)* | — | Document-completeness checklist (false positives only — dev-onboarding checklist and a static PDF template section, not a validator), amortization schedules (only a dropdown label + an unrelated payroll field), memorandum-proposal attachments, CPD work-program import, DBM submission status, trust fund MOA registry, AP read-only view for FMD. **Empty stubs:** `fund-source-page.php`, `program-sources-page.php` (both 0-line — real logic lives in Type of Fund row above), `accountable-forms-registry-page.php` (0-line — real RAF logic is Treasury's, §7) | ⬜ |

### Treasury Department modules

| Module / page (file, verified) | Backing service | §13.3 items covered | Rating |
|---|---|---|---|
| Check Processing — `check-disbursement-voucher-page.php`, `check-registry-page.php` | `CheckProcessingService` | Check preparation/printing, registry, RAF inventory, low-stock alert (`RAF_LOW_STOCK_THRESHOLD = 10`, hardcoded not configurable), cancellation/replacement (`cancelCheck()` fully real, despite a stale header comment calling it a stub), release to claimants/regions | ✅ / 🟡 |
| Bank Account Management — `bank-management-page.php` | `BankManagementService` | Central bank account master data, authority-wide bank accounts, cash availability by bank/fund | ✅ |
| Cash Position — `cash-position-page.php` | `CashPositionService`, `CashPositionSoaService`, `CashPositionReportsService` | Daily cash position dashboard, available cash balances tracking, cash availability verification | ✅ / 🟡 |
| Bank Reconciliation (also AD-facing) — `bank-reconciliation-page.php` | `BankReconciliationService` | Check status and reconciliation (shared with account reconciliation, §13.1); real SOA-line pairing via `setCleared()` | ✅ |
| FTLA (Treasury side) — `ftla-page.php` | `FtlaService`, `FtlaPrintService`, `FtlaRequestPrintService` | FTLA preparation, validated FTLA (bank confirmation upload), automatic routing to Accounting (`SUBMITTED_TO_ACCOUNTING` status — **not** via "Consolidate→JEV prefill", that's a Collections route), cross-access/reversion/erroneous-chargeability (`TRANSFER_TYPES`) | ✅ / 🟡 |
| Fund Sweeping — `fund-sweeping-page.php` (2026-11-25) | `BankManagementService::previewFundSweep()`/`processFundSweep()` | Fund sweeping schedule and actual transfer recording | ✅ |
| Fidelity Bond — `fidelity-bond-page.php`, `accountable-officer-page.php` | `FidelityBondService`, `AccountableOfficerService` | Fidelity bond dashboard, AO bond register, Office-Order document upload | ✅ / 🟡 (designation/issuance *tracking* workflow confirmed absent; expiration alert unverified) |
| Fund Tracking (shared with FMD) — `saro-registry-page.php` | `fund_trackingServices.php` | SARO/NCA fund downloads (shared registry) | ✅ |
| CRDJ — print layer in `journals-page.php` | `GeneralLedgerPrintService` | System-generated CRR/CRDR — **corrected 2026-12-02: these acronyms don't exist separately**, both map to the one combined CRDJ | 🟡 |
| Payroll/Remittance (consumer) — shared with AD | `PayrollRemittanceService` (`linkToDisbursementVoucher()`) | Payment of approved payroll DVs, payment of approved remittance DVs | ✅ |
| *(no module — confirmed absent 2026-12-02)* | — | **LIBIS as a data-integration pipeline** (corrected: LIBIS exists only as a JWT login/session-source tag in `uac.jwt_sessions`, no GL/SL split or ACCT_TYPE mapping or data pipeline), unreleased/unclaimed/stale-check status reports, return-of-paid-DV tracking, internal bank-to-bank transfers, daily collection recording, cash accountability report, LGU/agency collection classification, NHA invoice inventory, invoice-booklet monitoring, cash-flow-for-general-fund (intentionally stubbed per DEVELOPER-GUIDE), trust-fund-downloads/balances, SL/NOCA read-only view | ⬜ |

---

## Related docs

- `system_docs/developerguide/DEVELOPER-GUIDE.md` §8 — the feature inventory this doc cross-matches
  against; §12 — the department-level roadmap gap (Accounting/Treasury/Regional/District not built).
- `system_docs/ERD/README.md` — table-level schema detail for every `fims`/`uac` table named above.
- `system_docs/modules/*.docx` (also `_assets/System Requirements/`) — the five SRS source documents.
- `Summary Acctg.pdf` / `Summary FMD.pdf` / `Summary Treasury.pdf` (repo root) — the simplified-FIMS
  proposal cross-matched in §13.
- This repo's own memory system (`memory/project_fresh_rebuild_2026_11.md` equivalent) — carries the
  warning that triggered the 2026-12-02 re-verification sweep (§11 note 13): most memory notes predate
  the 2026-11-06 from-scratch rebuild and describe a different codebase. Re-verify, don't recall, for
  anything this document doesn't already cite with an exact file path.
