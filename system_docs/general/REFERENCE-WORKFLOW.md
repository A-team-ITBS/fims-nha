# FIMS NHA — End-to-End Workflow

> Derived from `app/` and `_assets/sql/` (updated 2026-12-21 on `fixing-style-pages`, last change: Administration Fee — FMD's **Create RFA** for an approved billing (`admin_fee_billings.rfa_allocation_id`, migration 109); the Admin Fee DV is made on that RFA once Approved, locked, and uses its balance; before that (2026-12-04 on `module-memo-request`): the Memo Request (CBA/RFA/LAA) review chain's first step now reads "Budget Officer", the SAME uac.user_levels row Budget Request's own chain uses — reverting the separate "FMD Budget Officer" level tried right before this (renamed from FMD Section Chief), merged back into it; the For Division Chief / FMD Division Chief step inserted alongside that attempt stays (For Review → For Division Chief → For Division Manager → For Department Manager → Approved); before that (2026-12-03, same branch): the review chain's first step renamed FMD Section Chief → FMD Budget Officer, with that new For Division Chief / FMD Division Chief step inserted right after it; before that (2026-12-02 on `module-admin-fee`): Project Costing — the Financial % column removed; before that: its column "Physical %" renamed **% Accomplishment** (the IAR module's label); before that: the new **Project Costing** page (Monitoring: cost per Program › Sub-Program › Region › Project — budget, RFA / LAA, DVs, posted GL cost, % Accomplishment) and the Admin Fee page's "No data available." state; before that: the Admin Fee DV amount is editable (saving updates the billing's fee) and deductions are allowed (e.g. "Other" on 4-02-02-340 / 5-02-14-990: Cr the deduction, AP = the net); before that: the Admin Fee DV's CPA-approved entry (Dr the billing's account / Cr AP – NHA Corporate Fund SL, in the billing's book), vendor V-SB-005, no zero "Other" rows, one source for form / view / Accounting / print / GL (migration 02 - alter_table/83); earlier: the FTLA Request Memo saved as a Draft FTLA with its own Type and RFA picker, linking the Admin Fee billings it requests; versions 2026-11-13, 2026-11-17, 2026-11-18, 2026-11-23, 2026-11-26 and 2026-12-01).
> `_assets/sql/README.md` is stale: it says 49 files, but there are 252 `.sql` files. The diagram was built from
> route files, service constants/docblocks and migration headers. Pricing Request, FTLA and CAF were only skimmed.
> Dotted edges are inferences: PO → DV (no direct foreign key found) and the CAF / FTLA placement.
> Where a service docblock disagrees with its code, the code was followed (see "Stale comments" below).

```mermaid
flowchart TD
  %% ───────── 0. SETUP ─────────
  subgraph S0["0 · Install (_assets/sql, node install_system.js)"]
    A1["00 public: schemas + uuid-ossp"] --> A2["00 uac: tables, alters, audit view, seed roles/users, notifications hub"]
    A2 --> A3["01 fims/01 tables"] --> A4["02 sample/seed data"] --> A5["03 alter_table + 03 alter (FKs, renames, DV, JEV, GL/SL columns)"] --> A6["04 seed: FMD + region finance users, status chains, program/project, payroll items"] --> A7["05 views: v_journals, v_trial_balance"]
  end
  A7 --> L

  %% ───────── 1. ACCESS ─────────
  subgraph S1["1 · Access (app/lib, pages/login.php)"]
    L["Login → JWT in uac.jwt_sessions"] --> M["Slim API /api: jwtMiddleware + accessMiddleware (stub)"]
    M --> UA["User Access · Departments · Positions"]
    M --> NT["Notification bell: uac.notifications + notification_reads, 30 s poll, optional EMQX push"]
  end
  M --> R

  %% ───────── 2. MASTER DATA ─────────
  subgraph S2["2 · Reference data"]
    R["Fiscal Year · Responsibility Centers · Chart of Accounts (+ books) · Expense Class · Type of Fund · Component Type · Agencies · Books · Budget Category"]
    R --> PGM["Program → Sub-Program → Project"]
    R --> GLSL["GL + SL picker: Vendors · Accountable Officers · Collecting Officers · Bank Accounts (create the SL child account in place)"]
  end

  %% ───────── 3. BUDGET REQUEST ─────────
  subgraph S3["3 · Budget Request, shown as Budget Proposal in the menu (budget_req)"]
    B1["Originating office drafts: Program → Project → Line items (COE requests: line items with no Program)"] --> B2["Submit for review"]
    B2 --> B3{"For Review: Budget Officer endorses?"}
    B3 -- "Return" --> B1
    B3 -- "Endorse (fund type, component, suggested amt)" --> B4{"Endorsed: Budget Head approves?"}
    B4 -- "Return to Budget Officer" --> B3
    B4 -- "Approve" --> B5(["Budget Request APPROVED"])
  end
  PGM --> B1
  B5 --> RV
  B5 --> F1
  B5 --> COB

  subgraph S3b["3b · Budget Amendment, formerly Budget Revision (budget_revision)"]
    RV["Saved: move amount from line to line (still editable)"] -- "Process" --> RV1{"Submitted: FMD review"}
    RV1 -- "Approve" --> RV3["Approved: row in budget_line_item_revision_transaction; trigger sets line adjustment, revised_amount generated"]
    RV1 -- "Decline" --> RV4["Declined: nothing changed"]
  end

  %% ───────── 4. FUND SOURCING ─────────
  subgraph S4["4 · Fund Tracking"]
    F1["SARO (unreleased = amount − its NCAs) → NCA (children) · Trust Fund → OR · Supplemental (fund_tracking)"] --> F2["Dashboard / fund sourcing determination"]
  end

  %% ───────── 5. MEMO REQUEST ─────────
  subgraph S5["5 · Memo Request (budget_allocation: CBA / CFA / RFA / LAA)"]
    M1["Draft: one or more Project blocks (budget_allocation_project), each RFA / LAA block draws from its own parent CBA or, for COE, directly from an account code (is_direct_draw), line items, supporting docs (MinIO)"] --> M2{"For Review: Budget Officer"}
    M2 -- "approve" --> M2b{"For Division Chief"}
    M2b -- "approve" --> M3{"For Division Manager"}
    M3 -- "approve" --> M4{"For Department Manager"}
    M4 -- "approve" --> M5(["Approved + allocation no. + line-item earmark (per project)"])
    M4 -- "Returned to Division Manager" --> M3
    M3 -- "Returned to Division Chief" --> M2b
    M2b -- "Returned to Budget Officer" --> M2
    M2 -- "Returned" --> M1
  end
  F2 --> M1
  B5 --> M1
  M5 --> CAF["CAF: Certificate as to Availability of Funds (fims.caf), FMD only, one per Approved RFA"]

  %% ───────── 5b. BUDGET MONITORING ─────────
  subgraph S5b["5b · Budget monitoring (read-only)"]
    COB["COB Monitoring: approved vs. revised vs. used, split into CO (Program tree) and COE (PS / MOOE)"]
    LBA["Ledger of Budget Allocation: RFA / LAA drawn against a CBA, running balance"]
    MON["RFA / LAA Monitoring (same CO / COE split)"]
    BUR["Budget Utilization Report: PS / MOOE (5-01, 5-02) of Approved budget requests, by chart-of-accounts tree"]
    PCO["Project Costing: per Program › Sub-Program › Region › Project — approved budget, RFA / LAA, DVs released / in process (split per project), posted GL cost, % Accomplishment (latest SWA)"]
  end
  M5 --> PCO
  D5 --> PCO
  IN1 --> PCO
  B5 --> BUR
  M5 --> COB
  M5 --> LBA
  M5 --> MON

  %% ───────── 6. PROCUREMENT ─────────
  subgraph S6["6 · Procurement and property"]
    P0["Pricing Request"] --> P1["Purchase Order: DRAFT → SUBMITTED → APPROVED / REJECTED / CANCELLED"]
    P1 --> P2["IAR (po_dr): Inspection and Acceptance"]
    P2 --> P3["Property Records: search PO in NHA PIS API, pick items, save (fims.property_records)"]
    P2 --> PJ["Pro-forma JEV per delivery receipt → standalone JEV"]
    IN1["IAR Infrastructure tab: approved infra RFA with no PO → SWA record (contract, dates, work items with % accomplishment)"] --> IN2["Pro-forma JEV (Work-in-Process) → standalone JEV"]
    IN2 --> IN3["Work in Process page: SWA records whose JEV carries 1-04-03-020"]
  end
  M5 --> IN1
  PJ --> JC
  IN2 --> JC
  M5 --> P0
  M5 --> D1

  %% ───────── 6b. PAYROLL ─────────
  subgraph S6b["6b · Payroll, deductions and remittances"]
    PY1["Payroll Management: import payroll month (payroll_periods / records / record_items)"] --> PY2["Deductions per agency: PENDING (computed)"]
    PY2 -- "Accounting: Schedule for Treasury" --> PY3["SCHEDULED (fims.payroll_remittances)"]
    PY3 -- "Create Remittance DV (claimant = agency, no RFA)" --> PY4["IN_DV"]
    PY4 --> PY5["REMITTED (DV released)"] -- "Confirm Receipt (agency OR)" --> PY6(["CONFIRMED"])
    PY3 -- "Unschedule" --> PY2
    PY1 --> PY7["Annualize (year-end tax on compensation, fims.payroll_annualization) → BIR 2316 per employee"]
  end
  PY4 --> D1

  %% ───────── 7. DISBURSEMENT ─────────
  subgraph S7["7 · Disbursement Voucher (FMD → Accounting ×3 → Treasury)"]
    D1["DRAFT (Originating): pick RFA (or remittance), optional SARO, claimant/vendor, deductions / ATC; a PO must already have an IAR"] --> D2{"FOR_FMD_REVIEW (RC 013)"}
    D2 -- "REJECTED" --> D1x["REJECTED: edit and resubmit, or cancel"]
    D1x -.-> D1
    D2 --> D3{"FOR_ACCOUNTING (RC 012): Section Chief, ATC lines + balanced SETUP JEV"}
    D3 --> D3b{"FOR_DIVISION_MANAGER (RC 012)"}
    D3b --> D3c{"FOR_DEPARTMENT_MANAGER (RC 012)"}
    D3c -- "approve: SETUP JEV auto-POSTED" --> D4{"FOR_TREASURY (RC 014)"}
    D3 -- "REJECTED" --> D1x
    D3b -- "REJECTED" --> D1x
    D3c -- "REJECTED" --> D1x
    D4 --> D5(["RELEASED"])
    D4 -- "cancel: JEV reversed" --> DX["CANCELLED (terminal)"]
    D1x --> DX
  end
  P1 -.->|"payment basis"| D1
  D5 --> PY5
  D4 --> RL["Remittance List (Deductions): what approved DVs withheld; one BIR Remittance DV per month and tax (EWT · Withholding VAT · Penalty Tax)"]
  RL --> D1
  D4 --> B2307["BIR 2307 print (DV with ATC lines)"]

  %% ───────── 7b. ADMINISTRATION FEE ─────────
  subgraph S7b["7b · Administration Fee (admin-fee-page.php, fims.admin_fee_billings)"]
    AFR["Admin Fee Rates page: one Active rate (default 3%, MC 2016-050)"] -.-> AF1
    AF1["Accounting (RC 012) · Select Billing DVs: RELEASED DVs that pay an RFA project and whose particulars contain 'billing'"] --> AF2["DRAFT row per DV: fee = billing amount × Active rate (trust / subsidy split by the RFA lines' type of fund)"]
    AF2 -- "Submit all to FMD" --> AF3{"FOR_FMD: FMD (RC 013) Approve / Disapprove each row (remarks required to disapprove), Undo until sent"}
    AF3 -- "Submit all to Accounting (every row decided)" --> AF4["APPROVED"]
    AF3 --> AF4x["DISAPPROVED: Accounting may Remove it (the DV can be picked again)"]
    AF4 -- "FMD · Create RFA → GET rfa-seed → RfaLaaMemoRequestPage?open=new&cba=id&cbalines=…&afee=id" --> AF4r["FMD's RFA for the fee (one block on the billing's own CBA, the fee spread over its budget lines like the billing's RFA; payee NHA Corporate Fund) → For Review → review chain → Approved (Accounting notified); linked on save (PATCH /admin-fee/billings/{id}/rfa → admin_fee_billings.rfa_allocation_id)"]
    AF4 --> AF5{"Collect Admin Fee"}
    AF4r -. "needed (Approved) for the DV" .-> AF5
    AF5 -- "Create Admin Fee DV (ONE row, FMD's RFA Approved) → Voucher?admin_fee=id" --> AF6["Admin Fee DV: payee NHA Corporate Fund, on FMD's RFA for the fee (locked; the fee uses its balance — a pre-2026-12-21 DV stays on the billing DV's RFA without using it); vendor V-SB-005; ONE entry (AdminFeeService::entryFor, app_settings) in the billing's book: Dr the billing's account (e.g. 1-04-03-020) = the DV amount (starts at the fee, editable; saving updates the billing's fee) / Cr each deduction (e.g. Other 4-02-02-340, 5-02-14-990) / Cr 2-01-01-010-05 AP – NHA Corporate Fund = net; release → payment JEV Dr AP / Cr Cash"]
    AF5 -- "Create FTLA Request Memo (one or more rows) → CheckDisbursementVoucherPage?ftla_request=1 (FTLA Preparation tab)" --> AF7["FTLA Request Memo filled in (Type: Admin Fee Fund Transfer) → Submit to Treasury = a DRAFT FTLA (memo_status SUBMITTED, memo locked); on Submit the ticked rows are linked (fund_transfer_id) → In FTLA, Collected when the FTLA is COMPLETED; a cancelled FTLA frees them"]
    AF6 --> AF8(["Row shows In DV → Collected when the DV is RELEASED; a cancelled / deleted DV frees the row"])
  end
  D5 -.->|"released billings"| AF1
  AF6 --> D1
  AF7 -->|"Treasury completes the Draft FTLA (debit account, DVs)"| FT

  %% ───────── 8. CHECKS & CASH ─────────
  subgraph S8["8 · Treasury: checks, ADA and cash"]
    C0["Bank accounts (GL + SL) + check booklets/register: UNUSED"] --> C1["Preparation: pick DV in FOR_TREASURY + unused check"]
    C1 --> C2["Check PREPARED → printed → ISSUED (DV set RELEASED)"]
    C2 --> C3["Release to claimant / region: notice email, acknowledge"]
    C3 --> C4{"Outcome"}
    C4 -- "cashed" --> C5["ENCASHED / OUTSTANDING"]
    C4 -- "problem" --> C6["Cancel / replace · VOIDED · SPOILED · STALE"]
    C2 --> CP["Cash Position: balances, SOA upload/compare, alerts, reports"]
    C5 --> CP
    CO1["Collections: Collection Report by Collecting Officer = collections by GL account + deposits with deposit slip (fims.collection_reports)"] --> CO2["Prefill Collection JEV (Dr Cash-Collecting Officers) and Deposit JEV (Dr bank GL) → standalone JEV"]
    CO1 --> SW["Fund Sweeping (on the configured sweep day): region deposits not yet swept → draft FTLA to the main depository account"]
    SW --> FT
    FT["FTLA (fims.fund_transfers): DRAFT → (FOR_RM_APPROVAL) → FOR_REVIEW → FOR_APPROVAL → APPROVED → TRANSMITTED → VALIDATED"] --> FT2["SUBMITTED_TO_ACCOUNTING: posts one payment JEV, releases the linked DVs"] --> FT3(["COMPLETED"])
    BR["Bank Reconciliation (COA template): GL lines auto-matched to the uploaded SOA, forced clear / unclear; Per Books Add/Less → adjusting JEV"]
  end
  BR --> JC
  CO2 --> JC
  FT2 --> J4
  J4 --> BR
  D4 --> C1
  C2 --> D5
  CP --> F2
  CP -.-> FT

  %% ───────── 9. GENERAL LEDGER ─────────
  subgraph S9["9 · Accounting: Journal Entries, General Ledger and statements"]
    J1["SETUP JEV: prepared by Accounting inside the DV (jev_type SETUP)"]
    J2["PAYMENT JEV: 'Prepare Payment JEV' on a RELEASED DV, Dr Accounts Payable / Cr Cash"]
    J3["Standalone JEV (dv_id NULL): manual entry"]
    JC{"JEV review chain: DRAFT → FOR_SECTION_CHIEF → FOR_DIVISION_MANAGER → FOR_DEPARTMENT_MANAGER (remarks + review history)"}
    J4(["POSTED: lines written to fims.general_ledger (post-once); REVERSED = offsetting entry"])
    J2 --> JC
    J3 --> JC
    JC -- "Department Manager approves + posts" --> J4
    J4 --> G1["Journals: GJ · CKDJ checks · ADADJ ADA · CRDJ official receipts"]
    J4 --> G2["General Ledger (one account, running balance) · Subsidiary Ledger · Trial Balance, filtered by book"]
    J4 --> G4["Project Subsidiary Ledger: posted lines per project by account (DV entries split by project share + infrastructure JEVs with project_code), beginning / ending balance, Print / Excel"]
    J4 --> G3["Financial statements: Balance Sheet · Income Statement · Cash Flow (direct method) · Statement of Changes in Equity, with prior-year column, Print and Excel export"]
    OB["Opening Balance: per account / book / year in fims.opening_balances (not a JEV), added into v_trial_balance"] --> G2
    CL["Closing Balance: zero Revenue / Expense into Government Equity, posts a CLOSING JEV"] --> J4
  end
  D3c --> J1
  J1 -. "posts with the DV chain" .-> J4
  D5 --> J2
  C2 -.-> G1

  %% ───────── 10. FIDELITY BOND ─────────
  subgraph S10["10 · Fidelity Bond (accountable officers)"]
    FB1["Bond listing: EXPIRING → EXPIRED"] --> FB2["Application (renewal or new officer) → APPLIED"]
    FB2 --> FB3["CL upload (BTr Confirmation Letter, unique risk no.) → ACTIVE"]
    FB3 --> FB4["CLOSED → Bond History · CL Register for COA"]
  end
  GLSL --> FB1
```

## Notes

- **Two review chains for budgets.**
  - Budget Request: `For Review → Endorsed → Approved`.
  - Memo Request: `For Review → For Division Chief → For Division Manager → For Department Manager → Approved`. The first step was called `For Preview` until migration `40 - settings_status_rename_for_preview_to_for_review.sql` (2026-11-16), and its actor was `FMD Section Chief` (with no Division Chief step at all) until `01 - fims/02 - alter_table/88` inserted the new `For Division Chief` step right after it. A separate `FMD Budget Officer` level was tried for that first step's actor in between, then merged back into the plain `Budget Officer` level (`00 - uac/02 - alter_table/07`) — see the next bullet.
  - Return states: `Returned`, `Returned to Budget Officer`, `Returned to Division Chief`, `Returned to Division Manager` (Memo Request — `Returned to Budget Officer` was `Returned to Section Chief`); `Returned`, `Returned to Budget Officer` (Budget Request — a same-named but DISTINCT status, different `status_for`). A return needs remarks.
  - Budget Request acts by user level (Budget Officer, Budget Head). Memo Request's first step (`For Review` / `Returned to Budget Officer`) acts by that SAME `Budget Officer` level — deliberately shared, not a separate FMD-only one (`00 - uac/02 - alter_table/07` merges any such level a database already has into it); its later steps act by their own FMD user levels (FMD Division Chief, FMD Division Manager, FMD Department Manager). Both chains require the FMD responsibility center (`35-074-0000000-032`).
  - Approving a Memo Request creates a `budget_line_item_earmark` row (now with a `project_id`, migration `49`) and updates the line item's obligation and payable. Deleting an approved CBA / CFA through the API releases the earmark.
- **Memo Request covers several projects.** A memo request no longer has `program_code`, `sub_program_code`, `project_code` or `line_transaction` on `budget_allocation`. Each Project block is a row in `fims.budget_allocation_project` (`allocation_id`, `sort_order`, its own Program / Sub-Program / Project and `line_transaction`, soft-deleted with `deleted_at`). Migrations `03 - alter_table/46` (FKs), `47` (backfill) and `48` (drop the old columns). Code that still reads `a.program_code` or `a.line_transaction` from `budget_allocation` breaks.
- **Budget Revision.** Statuses are now looked up by name (`status_for = 'budget_revision'`) instead of bare numbers: `Saved → Submitted → Approved / Declined`. "Process" (`BudgetRevisionService::process()`) moves Saved to Submitted; only Saved can be edited. Seed `04 - seed_data/08 - budget_revision_statuses.sql` renames the old `Pending` to `Submitted` and adds the FK.
- **COB monitoring: CO and COE.** A budget line is classified by its account code: `1…` = CO, `5-01…` = PS, `5-02…` = MOOE (PS + MOOE = COE). Lines with no program are COE. With `split_coe`, the COB and RFA / LAA Monitoring trees start with two roots: CO (Program › Sub-Program › Originating Unit › Project) and COE (PS / MOOE › Originating Unit › request).
- **Fund Tracking.** `fund_tracking.unreleased` is back (migrations `47`, `48`): for a SARO it is the amount less its NCAs, kept up to date by `FundTrackingServices`.
- **DV pipeline.** The transitions are in `DisbursementVoucherService::TRANSITIONS`: `DRAFT → FOR_FMD_REVIEW → FOR_ACCOUNTING → FOR_DIVISION_MANAGER → FOR_DEPARTMENT_MANAGER → FOR_TREASURY → RELEASED`. `REJECTED` is reachable from every review stage and is editable (`EDITABLE = DRAFT, REJECTED`); `CANCELLED` is terminal. FMD is RC 013, Treasury is RC 014, and the three Accounting steps are all RC 012 (Section Chief, Division Manager and Department Manager are positions inside one office, so any Accounting user may advance each step).
- **Remittance DV.** Payroll deductions are remitted to each agency (GSIS, BIR, PhilHealth, Pag-IBIG, …) through a normal DV with the agency as claimant and no RFA (`DeductionRemittanceService`, table `fims.payroll_remittances`). Stored statuses are `SCHEDULED`, `CONFIRMED`, `CANCELLED`; `IN_DV` and `REMITTED` are read from the linked DV. Deductions on an expense account only reduce salary; deductions on a receivable (`1-…`, e.g. housing loan) are collected by NHA and shown as INTERNAL.
- **JEV types and chain.**
  - `SETUP` JEV: prepared by Accounting while the DV is in `FOR_ACCOUNTING`. It rides the DV's own chain and cannot be advanced separately.
  - `PAYMENT` JEV: created from a `RELEASED` DV (`POST /voucher/{id}/prepare-payment-jev`).
  - Standalone JEV: `dv_id` is NULL (migration `33`), created by hand.
  - `PAYMENT` and standalone JEVs have their own chain: `DRAFT → FOR_SECTION_CHIEF → FOR_DIVISION_MANAGER → FOR_DEPARTMENT_MANAGER → POSTED` (`changeJevStatus()`, Accounting or superadmin only).
  - Each step can carry remarks; they are logged in `fims.status_change_log` (`status_for = 'journal_entry_voucher'`) and returned as `status_history` on the JEV.
  - The earlier "JEV must be balanced before Treasury" gate still holds: a JEV that is not balanced is re-checked just before posting.
- **Posting.** `GeneralLedgerService::postJev()` writes the JEV lines to `fims.general_ledger`; a partial unique index on `jev_line_id` keeps it post-once. For a DV it runs inside the `changeStatus()` transaction when the DV moves to `FOR_TREASURY` (from `FOR_DEPARTMENT_MANAGER`). `reverseJev()` inserts offsetting rows when a DV is cancelled from `FOR_TREASURY`; posted rows are never deleted.
- **Reports** (all read-only):
  - Journals (GJ, plus CKDJ from `fims.checks`, ADADJ from `fims.ada_releases`, CRDJ from `fims.official_receipts`), General Ledger, Subsidiary Ledger and Trial Balance. Built on `fims.general_ledger`, `v_journals` and `v_trial_balance`, filterable by book. The subsidiary ledger no longer uses `sl_masters` / `sl_details` (dropped by migration `37`); the SL code comes from the GL/SL columns on vendors, accountable officers and bank accounts.
  - Balance Sheet (`BalanceSheetService`): cumulative up to the year, SL accounts rolled up into their GL, revenue and expense netted into one "Net Surplus/(Deficit) — unclosed" equity line, "Net Value" rows after contra accounts. Current / Non-Current is defined by UACS group lists in the service, not by the chart.
  - Income Statement (`IncomeStatementService`): one fiscal year, NGAS Statement of Financial Performance layout.
  - Statement of Cash Flows (`CashFlowService`): direct method; `LINE_ITEMS` maps each printed line to account codes. Lines with no account in the chart print as 0 (`NO_ACCOUNT_LINES`). Ending cash = beginning cash + net change, not queried again.
  - Statement of Changes in Equity (`StatementOfChangesService`): equity (3-xx) plus unclosed revenue − expense, cumulative, so it agrees with the Balance Sheet. Every direct 3-xx posting lands in one "Adjustments" line.
  - General Ledger page: expand / collapse per account and a Subsidiary Ledger popup.
  - FAR 1, 1-A, 3, 4 and 5 (`FarReportService`, `/far_report/*`, page `far-report-page.php`, `FAR-ERD.md`) exist only on branch `module-FAR`; not merged into `main` yet.
- **Budget line balance.** `BudgetLineBalanceSql` is now the one formula used by approvals and by the COB / RFA-LAA reports:
  - `suggested_amount` is Budget Processing's approved figure and never changes afterwards.
  - `adjustment` is the total of the line's rows in `fims.budget_line_item_revision_transaction` (one row per line changed by an approved revision). A trigger keeps it in step (`03 - alter_table/52`, `53`); no app code writes it.
  - `revised_amount` is a generated column = `suggested_amount + adjustment` (`54`).
  - Available (remaining balance) = revised − active CBA earmarks − converted RFA / LAA earmarks.
- **RFA / LAA with several parent CBAs.** The parent is now per Project block: `budget_allocation_project.parent_allocation_id` (`03 - alter_table/51`). `budget_allocation.parent_id` is only a display copy of the first parent (`53`). Each converted earmark records its `source_earmark_id` (`52`), so deleting an RFA gives back exactly what it took.
- **Superadmin approvals.** In Budget Request and Memo Request, a superadmin (user level `-1`) may decide at any step without the FMD RC or the step's user level (`isSuperAdmin()` in `BudgetReqService` / `BudgetAllocationService`). The Budget Revision page also got admin review actions.
- **IAR Infrastructure (SWA).** `InfraIarService`, table `fims.statement_work_accomplishments` (`01 - table/50`): one row per approved RFA that has no PO and a line on one of `INFRA_RFA_ACCOUNTS` (Work-in-Process, land, buildings, structures, …).
  - The record keeps only the contract, the dates and `line_transaction` (work items, account entries, pro-forma JEV link).
  - Project, contractor and costs are read live from the RFA. Original cost = the budget lines' suggested amount; variation order = their `adjustment`; revised cost = both added.
  - An item's `accomplishment_pct` is its share of the whole project (at most 100 in total).
  - The pro-forma becomes a standalone JEV (`/infra-iar/proforma-submit`). The Work in Process page lists the records whose JEV has account `1-04-03-020`.
- **Collections.** `CollectionsService`, tables `fims.collection_reports` / `_lines` / `_deposits` (`01 - table/51`). Collections and deposits are not forced to agree.
  - Two JEVs can be prefilled as standalone DRAFT JEVs: the collection leg (Dr Cash-Collecting Officers / Cr each collection line's account) and the deposit leg (Dr the bank account's GL / Cr Cash-Collecting Officers).
  - `collection_jev_id` / `deposit_jev_id` link them to the report (`03 - alter/57`).
- **Fund Sweeping → FTLA.** `BankManagementService::previewFundSweep()` / `processFundSweep()` (`/bank-management/fund-sweep/*`) take a region's collection deposits that are not yet swept and create a draft FTLA to the main depository account.
  - Deposits are marked as swept (`03 - alter/56`), so they are never counted twice.
  - `bank_accounts.main_depository_account_id` says which account is each account's main depository (`55`).
- **FTLA payment.** On `VALIDATED → SUBMITTED_TO_ACCOUNTING`, `FtlaService` builds and posts ONE payment JEV (Dr Accounts Payable per linked DV / Cr Cash of the destination bank) and releases every linked DV. Like checks, this bypasses the JEV review chain. The JEV is linked by `fund_transfers.jev_id` (`03 - alter_table/57`).
- **Opening and Closing Balance.**
  - Opening Balance (`OpeningBalanceService`) is no longer a JEV. It stores one figure per year, book and permanent account (Asset / Liability / Equity) in `fims.opening_balances` (`01 - table/52`), and `v_trial_balance` adds it to GL activity (`03 - alter_table/56`). Saving again replaces the set. Older years may still have a legacy OPENING JEV.
  - Closing Balance (`ClosingBalanceService`) reads the year's Revenue / Expense activity from the GL and posts one CLOSING JEV that zeroes them into Government Equity. There is no draft step; once the CLOSING JEV exists, that year and book are locked.
- **Bank Reconciliation.** `BankReconciliationService`, tables `fims.bank_reconciliations` (one per account per month) and `fims.bank_reconciliation_cleared_items`.
  - Book side: the GL book balance, plus credit memos and interest, less debit memos.
  - Bank side: the bank balance typed in, plus deposits in transit, less outstanding checks; both are itemized from GL lines not yet cleared.
  - Reconciled when the two adjusted balances agree within a centavo.
- **Budget Amendment.** "Budget Revision" is now called "Budget Amendment" on the pages and menus (and "Revision" → "Amendment" in the COB labels). The table, routes and service keep the old `budget_revision` names. A realignment's To line is now limited to the From line's originating unit.
- **COE direct draw.** An RFA / LAA block can draw straight from a COE account code with no parent CBA or project: `budget_allocation_project.is_direct_draw` (`03 - alter_table/58`). On approval it gets its own earmark (`BudgetLineItemService::createDirectEarmarkForRfaApproval()`).
- **CAF.** Only FMD can create a CAF, only for an Approved RFA, and only one per RFA; a superadmin is exempt (`CafService`). Printing a CAF is also limited to FMD and superadmin (`PrintPayloadService`).
- **DV changes.**
  - Row-level visibility (`DisbursementVoucherService::visibilitySql()`): FMD, Accounting, Treasury and superadmin see every voucher; any other office sees only vouchers created by its own RC or an RC under it, and opening another office's DV by id answers "not found".
  - A DV against a PO needs that PO's IAR first (`GET /voucher/po-iar`); the form warns.
  - A DV may cite one SARO (with the bank account its check is drawn on): `fund_tracking.dv_id` / `bank_account_id` (`03 - alter_table/61`), kept one-DV-at-a-time by `linkSaro()`, like RFAs.
  - The JEV review chain also lets a superadmin act at any step.
- **Administration Fee.** `AdminFeeService`, routes `app/routes/admin_fee.php` (`/admin-fee/*`), pages `admin-fee-page.php` (one table of billings) and `admin-fee-rates-page.php` (rates), tables `fims.admin_fee_rates` and `fims.admin_fee_billings` (`01 - table/57`). Accounting SRS v4 §2.1.2.7 / §2.1.2.8.
  - **Rate.** A percent and a status; only one rate is Active (partial unique index `uq_admin_fee_rates_one_active`). Saving a rate as Active makes the others Inactive. The fee is computed when a row is added and kept on the row, so a later rate change does not alter it.
  - **Billings.** One row per DV (`admin_fee_billings.dv_id` UNIQUE). Offered: `RELEASED` DVs that draw from an RFA with project blocks (the DV's own `rfa_allocation_ids` → `budget_allocation_project`; not `budget_allocation.dv_id`, which is only the RFA's latest DV, so every billing of a partly used RFA is offered), whose `particulars` contain "billing" (`ILIKE '%billing%'`), and that are not Admin Fee DVs themselves. The fee is split trust / subsidy by the RFA lines' `type_of_fund` (TRUST FUND = trust, everything else = subsidy).
  - **Statuses.** `DRAFT → FOR_FMD → APPROVED | DISAPPROVED`. FMD's choice is kept in `fmd_decision` until FMD's "Submit all to Accounting", which needs every row decided. Accounting can remove DRAFT and DISAPPROVED rows. "Submit all" acts on every row in that status, not per user.
  - **Who.** By office (`uac.users.rc_id`), not user level: Accounting RC 012 selects, submits, removes, maintains the rate and makes the DV; FMD RC 013 decides and raises the RFA of each approved fee; a superadmin can do everything.
  - **FMD's RFA (2026-12-21).** On an APPROVED row with no live DV / memo / RFA, FMD's **Create RFA** opens the RFA/LAA Memo Request page's New RFA form filled in (`GET /admin-fee/billings/{id}/rfa-seed` → `?open=new&cba=<parent CBA>&cbalines=<fee per budget line>&payee=&desc=&afee=<id>`, the Petty Cash handoff; `cbaModal.open()`'s `parentCbaId` / `lineAmounts` options; one block on the billing's own CBA, no Requirements Checklist; no CBA or several → no block, FMD picks). It follows the login: the CBA is preset only when the user's office can see it (the office-scoped CBA list, never widened), so for FMD the region's CBA is not preset: the form opens with one COE Account block (direct draw, no CBA) holding the fee and FMD picks its own approved COE budget line. On save `memo-req-page.php` `mrq_onMemoSaved()` → `PATCH /admin-fee/billings/{id}/rfa` → `AdminFeeService::linkRfa()` (FMD / superadmin; row APPROVED, no live DV / memo / RFA; a live RFA not on another billing) sets `admin_fee_billings.rfa_allocation_id` (`02 - alter_table/109`, one RFA per billing; a deleted RFA counts as none). The RFA then runs the memo review chain to Approved; on that final approval `BudgetAllocationService::process()` calls `AdminFeeService::notifyRfaApproved()`, which notifies every active Accounting user (RC 012, `NotificationService::toRc()`, event key `afee_rfa_approved:<id>`, link `AdminFeePage`) while the billing still has no live Admin Fee DV / FTLA memo.
  - **Admin Fee DV.** One DV per approved billing ("Create Admin Fee DV" is for exactly one ticked row; several ticked → an alert). It redirects to `Voucher?admin_fee=<id>`; `voucher/form.php` reads the parameter itself (`vf_bootAdminFee` → `vf_openForAdminFee`, `voucher.php` unchanged) and opens the New DV form filled from `GET /admin-fee/dv-data/{id}`: vendor **V-SB-005 NHA Corporate Fund** (locked, with its address / TIN), particulars, amount = the fee, **FMD's RFA for the fee (must be Approved), locked**, the Book = the billing DV's book, section B = one account line (the fee on that RFA, editable — saving sets the billing's `fee_amount` to the DV amount, trust / subsidy kept in proportion, `AdminFeeService::syncDvLink()`), deductions allowed (e.g. "Other" on 4-02-02-340 / 5-02-14-990).
    - **Entry (CPA-approved 2026-12-02), one source of truth.** `AdminFeeService::entryFor()` builds Dr the billing DV's account (setting `admin_fee_debit_account` = BILLING, e.g. 1-04-03-020) / Cr each deduction's account, Cr `admin_fee_credit_account` 2-01-01-010 as the payee's SL (2-01-01-010-05) for the net, in the billing's book (`entryFor($id, $gross, $deductions)`); settings in `fims.app_settings` (migration `02 - alter_table/83`, also the payee `admin_fee_payee_vendor_code` = V-SB-005). `DisbursementVoucherService::prepare()` forces that vendor, entry, account and book on every create / update (the client's lines are ignored) and saves it as the SETUP JEV; the New DV preview, the DV view (`readone.php` reads the saved JEV for an Admin Fee DV), Accounting's step (`vje_syncAutoLines()` leaves it as saved — no extra AP line), the print (`prp_dvEntriesWithObligation()`, the saved lines) and the GL posting all use it. Release makes the normal payment JEV (Dr AP – Corporate Fund / Cr Cash). 4-02-02-340 Management Fees is on the DV only as a deduction Accounting adds (the Corporate Fund's own receipt entry is not built). Empty "Other" deductions (no rate, 0.00) are dropped on save for every DV; migration 83 also removed the old ones and moved the unposted Admin Fee DVs to this entry and vendor.
    - `disbursement_vouchers.admin_fee_id` (FK, `01 - table/57`) marks the DV as an Admin Fee DV and keeps its billing even after a cancel; `admin_fee_billings.disbursement_voucher_id` is the billing's live DV (cleared on cancel / delete).
    - `DisbursementVoucherService` takes `admin_fee_id` like a remittance link: the DV's RFAs must be exactly FMD's Approved RFA for the fee (a legacy billing editing its own existing DV with no FMD RFA passes as before), one live DV per billing; the amount may differ from the fee — `syncDvLink()` then sets the billing's `fee_amount` to it (`AdminFeeService::validateDvLink / syncDvLink / releaseDv / forDv`).
    - The fee uses FMD's RFA like any DV: balance check (`checkAmountAgainstRfas`, `AdminFeeService::usesFeeRfa()`), counted in its paid amount (`priorPaymentsForRfa` → `rfaBalances`), and it becomes that RFA's `budget_allocation.dv_id` (`linkRfas`, the delete re-derive) — every sum filters with `AdminFeeService::spendsFromSql()` (an Admin Fee DV counts only on its billing's FMD RFA). A legacy Admin Fee DV (before 2026-12-21, on the billing DV's RFA) is still skipped and left out of that RFA's paid amount and `dv_id`.
    - The row shows *In DV*, then *Collected* when the DV is `RELEASED` (by check or by an FTLA listing the DV).
  - **Empty / failed load.** No billings, or no billing matching the filters, shows **"No data available."** ("… for the selected filters"). If `GET /admin-fee/billings` fails, the table shows "No data available." with the reason and "Press Refresh to try again", the rate line says "not available" and the action buttons are hidden (`af_showNoData()`), instead of staying on "Loading…".
  - **FTLA Request Memo.** "Create FTLA Request Memo" (one or more ticked rows) redirects to `CheckDisbursementVoucherPage?ftla_request=1&amount=&particulars=&subject=&type=ADMIN_FEE_FUND_TRANSFER[&rfa=]` (`rfa` only when every ticked billing has the same RFA). The Check Disbursement Voucher page embeds `ftla-page.php` as its **FTLA Preparation** tab; `ftlreq_openFromUrl()` switches to that tab, then `ftlreq_open(prefill)` → `ftlreq_selectRfa()` opens the memo filled in. The memo is saved as a Draft FTLA (see **FTLA Request Memo** below). The link also carries `admin_fee_ids`; on **Submit to Treasury** `FtlaService::saveMemo()` links those billings in the same transaction (`AdminFeeService::linkMemo()`, `admin_fee_billings.fund_transfer_id`, migration `02 - alter_table/70`): they must be APPROVED, not in a live Admin Fee DV and not in another live memo, and only Accounting / superadmin may link them. A linked billing leaves Collect Admin Fee and shows **In FTLA** (FTLA no. · status), **Collected** once the FTLA is COMPLETED; `validateDvLink()` refuses an Admin Fee DV for it. A CANCELLED FTLA frees its billings (the link is ignored, not cleared). A non-settlement FTLA can only reach `SUBMITTED_TO_ACCOUNTING` when it pays a DV, so the transfer itself still goes through the Admin Fee DV.
- **FTLA Request Memo** (the memo to Treasury, `ftla-page.php` "FTLA Request" button or the Admin Fee link; `FtlaService::saveMemo()`, migration `02 - alter_table/69`).
  - One button, **Submit to Treasury** (Save Draft was removed on request): it creates a `fims.fund_transfers` row with status `DRAFT` and `memo_status = 'SUBMITTED'` + `memo_submitted_at` / `memo_submitted_by` in one step; the memo is then locked (read-only form, save refused). The API still accepts a save without `?submit=1` (`memo_status = 'DRAFT'`, editable), but the page never sends one. The FTLA itself stays `DRAFT`, so Treasury completes it (debit account, DVs) with Edit in the FTLA form and submits it into the normal FTLA chain. `memo_status` NULL = an ordinary FTLA.
  - Field mapping: date → `transfer_date`, amount → `transfer_amount`, particulars → `purpose`, Credit Account → `to_bank_account_id`, FOR / THRU / subject / signatory → `for_name` … `signatory_position_memo`, RFA / LAA → `rfa_id` / `laa_id` plus `signatories.rfa_number / rfa_date / laa_number / fiscal_year` (the FTLA form's keys).
  - **Type** (required): `REGIONAL_FUND_TRANSFER` or the new `ADMIN_FEE_FUND_TRANSFER` ("Admin Fee Fund Transfer"). Default by the user's RC (`GET /ftla/memo/defaults`): Accounting RC 012 → Admin Fee, anyone else → Regional; the Admin Fee link always passes Admin Fee. Any other type sent falls back to the default.
  - Required: FOR — Name, FOR — Title, Particulars (and Amount > 0 to save), checked on the page and on the server.
  - **RFA Number** is a search picker (like the DV form's) listing only Approved RFAs with a balance (office, FY, "₱ X left of ₱ Y"); the Admin Fee link can still prefill a fully used RFA. LAA / RFA options come from `GET /ftla/allocations?type=RFA|LAA` (every Approved allocation, not office-scoped, RFA with budget / paid / remaining from `DisbursementVoucherService::rfaBalances()`); the FTLA form uses the same route. The old `budget_allocation/variance/list` call never existed.
  - Saved memos show only in the FTLA list (as Draft FTLAs); there is no separate memo list and no way to reopen a memo in the memo form.
- **Project Costing** (2026-12-02). Project Costing (`ProjectCostingPage`, Monitoring, `app/pages/project-costing-page.php` → `app/routes/project_costing.php` `GET /project-costing/filters | summary | project/{code}` → `ProjectCostingService`). Read-only; no tables of its own. Per project:
  - **Approved Budget** = Σ `budget_line_items.revised_amount` of its lines in Approved budget requests (the COB figure).
  - **RFA / LAA** = the requested amounts of its blocks (`budget_allocation_project.line_transaction`) on Approved, not-deleted RFAs / LAAs.
  - **Disbursed** = gross of the DVs citing those RFAs (`rfa_allocation_ids`): *Released* (RELEASED) and *In Process* (any other live status; DRAFT, CANCELLED, REJECTED and Admin Fee DVs left out). A DV over several blocks / projects is split by each block's share of its amount, so nothing is counted twice.
  - **JEV / GL Cost** = posted `general_ledger` debit − credit on cost accounts (5-…, and 1-… except Cash 1-01 and Receivables 1-03) of the project's DV JEVs (split like the DV) plus the standalone JEVs whose GL rows carry `project_code` (infrastructure JEVs).
  - **% Accomplishment** = the latest Statement of Work Accomplishment of its RFAs (IAR Infrastructure; each billing's statement is cumulative). Group rows weigh % Accomplishment by each project's RFA / LAA.
  - **Region** = `fims.project.rc_id`, else the first RFA's `requesting_rc_id`, else the budget request's office; a district rolls up to its region, anything else is Central Office (the `CobService::regionOf()` rule). Filters: fiscal year, program, region, search. Every logged-in user sees every project (no RC scope).
  - Clicking a project opens tabs RFA / LAA (amount, used, released, balance), DV Billings (links to the DV), JEVs (lines on click) and Accomplishment (SWA work items).
- **Project Subsidiary Ledger** (2026-12-03). `app/pages/project-ledger-page.php` (view `ProjectLedgerPage`, scaffold by the team) → `app/routes/project_ledger.php` `GET /project-ledger/filters | summary | project/{code}` → `ProjectLedgerService`. Read-only; no tables of its own, no schema change.
  - A posted `general_ledger` line belongs to a project by exact links only: (1) **tagged** — `general_ledger.project_code` (the infrastructure WIP / CIP / transfer JEVs, migration `02 - alter_table/69`), whole amount; (2) **by its DV** — the JEV's `dv_id` → `rfa_allocation_ids` → Approved RFA / LAA blocks of the project, both setup and payment JEVs, split by the block's share of the DV (`ProjectCostingService::dvShareSql(false)`, summed per project). A tagged line is never also taken through its DV. Admin Fee DVs are left out; cancelled DVs are kept (entry and reversal net to zero).
  - Standalone JEVs with no `project_code` (manual / adjusting) are **not** included — the JEV form has no Project field yet (the column `journal_entry_voucher_lines.project_code` exists).
  - Per fiscal year (default the latest with project postings) and book; **Beginning Balance** = the project's postings of the earlier years (`fims.opening_balances` is per account, not per project). Balances are debit − credit (Dr / Cr) on screen; the print puts them on the account's normal side.
  - Filters: fiscal year, book, program, region, **Accounts** (all / cost accounts only — 5-…, 1-… except 1-01 / 1-03, the Project Costing rule), search. Tree Program › Sub-Program › Region › Project › Account; clicking an account loads its postings (date, JEV, DV link, particulars, debit, credit, running balance, "split xx%" when the DV covers several projects).
  - **Print ▾** Per Project (one SUBSIDIARY LEDGER sheet per project, one block per account: Beginning Balance → postings → Ending Balance) / Per Program (green program banner, its projects stacked), in a preview window with Print and **Excel** (ExcelJS, one tab per project / program).
  - Differs from the General Ledger page's Print → Per Project / Per Program (`GeneralLedgerService::fetchProjectLedger()`), which covers ONE account and finds the project by text (DV `dept_project` / SL title); its docblock's "postings carry no project key" is out of date since migration 69.
- **Remittance List (Deductions).** `RemittanceListService`, page `remittance-list-page.php`, table `fims.dv_deduction_remittances` (`01 - table/54`).
  - One row per deduction / ATC line of a DV from `FOR_TREASURY` on: `WITHHELD` (approved, not yet released) → `READY` (released) → `IN_DV` → `REMITTED`; Retention and Advance Recoupment are `NOT_REMITTED`.
  - "Remit — create DV" opens a Remittance DV for one month and one BIR tax (EWT, Withholding VAT, Penalty Tax): claimant BIR, no RFA, Dr the liability account / Cr Cash in Bank.
  - This is separate from the payroll remittances (`DeductionRemittanceService`), which cover payroll deductions.
- **BIR forms.** BIR 2307 (`Bir2307PrintService`) for one DV with ATC lines, and BIR 2316 (`Bir2316PrintService`) for one employee and year. Both fill a PDF template with pdftk after an editable prefill step; the edits are not saved. NHA's withholding-agent details come from `fims.app_settings` (`01 - table/55`).
- **Payroll annualization.** `POST /payroll-management/annualize { year }` rebuilds `fims.payroll_annualization` (`01 - table/56`, one row per employee and year) from the year's imported payroll by each item's tax treatment. It feeds BIR 2316; to fix a figure, correct the payroll and annualize again.
- **Collecting Officers.** `CollectingOfficerService`, table `fims.collecting_officers` (`01 - table/54`), GL + SL tagged like accountable officers but separate from them (no fidelity bond). A Collection Report now names its officer (`collection_reports.collecting_officer_id`, `03 - alter/58`), and a deposit can carry a deposit slip file (`slip_url`, `59`).
- **Fund Sweeping page.** `fund-sweeping-page.php` now has the page: preview per Region / Office, a per-account deposit breakdown, and "Process Fund Sweep", allowed only on the sweep day (default Thursday, `fims.app_settings.fund_sweep_day_of_week`, changeable with the Settings button and checked again on the server).
- **FTLA.** Its statuses are now rows in `fims.settings_status` (`status_for = 'fund_transfers'`) with a stable `status_code` and an editable display name (`02 - sample_data/12`, `03 - alter/62`). FTLA also has a settlement JEV (type `SETTLEMENT_TO_MAIN`, "Settlement to Main Depository"). The FTLA page is embedded in the Check Disbursement Voucher page as the **FTLA Preparation** tab (title "FTLA Preparation & Status Tracking", buttons New FTLA / FTLA Request / Refresh). New transfer type `ADMIN_FEE_FUND_TRANSFER` (prints the default subject "AUTHORITY TO DEBIT/CREDIT ACCOUNT").
- **Bank Reconciliation (revised).** The worksheet follows NHA's COA Bank Reconciliation Statement (`03 - alter_table/59`). GL lines are auto-matched to the uploaded SOA by date and amount, and the user can force a line cleared or not cleared (`forced_cleared`, `58`). The Per Books Add/Less items become an adjusting JEV, linked by `bank_reconciliations.jev_id` (`60`), so next month's book balance includes them.
- **Budget Utilization Report (BUR).** `BurService`, `/bur/*`, page `bur-page.php`: read-only rollup of every Approved budget request's PS (`5-01`) and MOOE (`5-02`) lines by chart-of-accounts tree, with or without a program.
- **Print.** The General Ledger header Print gives NHA Form No. 11 plus the SL sheets in the books' layout; RFA / LAA printing on the memo list is still paused. The four financial statements have Print and Excel export.
- **Budget Request print.** "Print COB" on the Budget Request list exports real `.xlsx` files Per Region and Per Program (`BudgetReqCobReportService`), for requests of any status. CO / COE is decided by whether the line has a project, not by the account code.
- **GL + SL picker.** Vendors (migration `50`), Accountable Officers (`51`) and Bank Accounts (`53`) all store a GL account (`coa_account_id`) plus an SL child account (`sl_code`). The forms let the user pick the GL, then pick or create the SL. For bank accounts the old flat `account_code` is kept in sync, because `postPaymentJev()` still uses it to pick the Cash account.
- **Property Records.** `PropertyRecordService` searches a PO in the NHA Property Inventory System (`PIS_API_BASE_URL` / `PIS_API_TOKEN` in `.env`). Only POs already in the IAR module can be searched or saved; only PIS statuses 1–4 are offered. Each PO gets one responsibility center (PIS RC code, then department / district name, then the IAR's RFA).
- **Fidelity Bond.** `FidelityBondService`: a `bond_listings` row stays in one table for its whole life (`EXPIRING → EXPIRED → APPLIED → ACTIVE → CLOSED`), so risk-number uniqueness is one check. Accountable officers now record `created_by` (migration `54`).
- **Two different "ledgers".** The Ledger of Budget Allocation (`/ledger_budget_allocation/list`) is the budget-side register of RFAs and LAAs against a CBA. The General Ledger is the accounting book. They share a name only.
- **DV → check handoff.** `CheckProcessingService` takes a DV in `FOR_TREASURY`, assigns an `UNUSED` check, and sets the DV to `RELEASED` in the same transaction.
- **Budget dependency.** A DV draws on an approved memo request of type RFA (except Remittance DVs and Admin Fee DVs). Several DVs can draw on one RFA until its balance runs out.
- **Users.** Region 1 and Region 6 Finance users are seeded (`04 - seed_data/09`, `10`) with `rc_id` set and `region_code` NULL, like `r3.finance`.
- **Notifications.** Services raise them with `NotificationService::toUser()` and its siblings (for example, creating a Program notifies the creator). Polling is the delivery guarantee; EMQX push is optional (`README-Docker.md`).

## Stale comments

- The `GeneralLedgerService` docblock and the `postStandaloneJev()` comment still say posting happens on `FOR_ACCOUNTING → FOR_TREASURY`. That transition no longer exists, but the code checks `$new === 'FOR_TREASURY'`, so posting still fires, now from `FOR_DEPARTMENT_MANAGER`.
- `app/routes/general_ledger.php` says posting is never called from that file. That is still true; posting is in `DisbursementVoucherService`.
- `_assets/sql/README.md` still describes 49 files and does not list the `01 - fims/03 - alter` folder (migrations `50`–`57`), which sits next to `03 - alter_table`.
- `ClosingBalanceService` says it posts "through the same pipeline Opening Balance uses", and `03 - alter_table/55` says Opening Balance uses OPENING JEVs. Opening Balance no longer creates JEVs (it uses `fims.opening_balances`); the OPENING classification is now only for legacy years.
- `CollectionsService`'s docblock still says collections are "not yet posted"; collection and deposit JEVs can now be prefilled (`03 - alter/57`).
- `construction-in-progress-page.php`, `fixed-assets-page.php`, `merchandise-inventory-page.php` and `property-and-equipment-for-distribution-page.php` are empty files: the menu items exist, the pages are not built yet.
- "Budget Revision" is still the name in the table (`budget_revision`), routes and service docblocks, while the pages say "Budget Amendment".

## Not verified

- The CAF, FTLA and Pricing Request placement in the diagram is inferred from their service docblocks, not from foreign keys.
- The Payroll import and Fidelity Bond flows were read from service docblocks only.
- Nothing was browser-tested for this update; the migrations were read, not applied.
- The Collections, Fund Sweeping, FTLA payment JEV, Bank Reconciliation, Cash Flow and Statement of Changes flows were read from service docblocks and migration headers only. The IAR Infrastructure flow was checked against the API with sample data (`SAMPLE INFRA`).
- The Administration Fee module was tested through the API (rates, billing selection, submit to FMD, FMD decide / submit back; the Admin Fee DV on the billing's RFA: other RFA / no RFA / second DV refused; since 2026-12-02 a different amount is accepted and updates the billing's fee, RFA balance and `dv_id` unchanged through FOR_TREASURY, cancel frees the billing) and in a headless browser (`Voucher?admin_fee=<id>` filled with the RFA locked, save, edit and re-save, delete). Test data: the partial RFA 2642-87-29 (1,000,000; billing DVs 26-11-0007..0010). Not tested: an Admin Fee DV released by check or FTLA (the *Collected* state).
- The FTLA Request Memo (2026-12-01) was tested through the API (save draft, update, submit, edit after submit refused — the page now has Submit only, required fields, Type default for Accounting / R03 / superadmin, a non-memo type falls back) and in a headless browser (Admin Fee link → Check DV page FTLA Preparation tab with the memo filled, Save Draft → Submit → locked; the RFA picker lists only RFAs with a balance). Test rows tagged `SAMPLE MEMO TEST` were deleted.
- The 2026-11-26 additions (Remittance List, BIR 2307 / 2316, annualization, Collecting Officers, BUR, SARO → DV link, DV visibility, CAF rules, FTLA settlement, the bank-reconciliation adjusting JEV) were read from commit messages, service docblocks and migration headers only.

## Sources

- `app/README.md`, `app/routes/README.md`
- `app/routes/*.php`, `app/services/*.php` (notably `DisbursementVoucherService`, `GeneralLedgerService`, `BudgetAllocationService`, `BudgetReqService`, `BudgetRevisionService`, `CobService`, `DeductionRemittanceService`, `PropertyRecordService`, `InfraIarService`, `CollectionsService`, `BankManagementService`, `FtlaService`, `BankReconciliationService`, `OpeningBalanceService`, `ClosingBalanceService`, `FidelityBondService`, `BalanceSheetService`, `IncomeStatementService`, `CashFlowService`, `StatementOfChangesService`, `BudgetLineBalanceSql`, `BudgetReqCobReportService`, `RemittanceListService`, `Bir2307PrintService`, `Bir2316PrintService`, `CollectingOfficerService`, `BurService`, `CafService`, `NotificationService`, `AdminFeeService`, `ProjectCostingService`, `ProjectLedgerService`)
- `_assets/sql/README.md`, `_assets/sql/**/*.sql` (notably `01 - fims/01 - table/43`, `47`; `03 - alter_table/33`, `37`, `38`, `40`, `46`–`49`; `03 - alter_table/50`–`61`, `69`; `03 - alter/50`–`62`; `01 - table/50`–`57`; `02 - sample_data/12`; `04 - seed_data/08`–`10`, `23`–`25`)
- `git log` on `main`, 2026-11-17 to 2026-11-25
