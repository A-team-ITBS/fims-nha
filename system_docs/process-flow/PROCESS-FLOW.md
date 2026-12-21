# FIMS NHA — System Process Flow

**Step-by-step walkthrough, from set-up to the posted ledgers — for SQA testing and CPA review**

> **Status:** written 2026-11-17, updated 2026-12-21 (8C steps 4b–4d / 5 / 5b / 5c: FMD's **Create RFA** for an approved billing — opens on the billing's own CBA with the fee per budget line, Accounting notified when it is Approved; the Admin Fee DV is on that RFA once Approved, locked, and uses its balance), 2026-12-10 (Section 11 step 6: Project Costing's project-window tabs are paginated; 8C step 9: Export Schedule (.xlsx) with a side-by-side preview), 2026-12-04 (new Section 7B: Infrastructure IAR — Statement of Work Accomplishment), 2026-12-03 (Section 11 step 7: Project Subsidiary Ledger), 2026-12-02 (Section 11 step 6: Project Costing, no Financial % column; 8C step 1c: "No data available."; 8C: Admin Fee DV amount editable — saving updates the billing's fee — and deductions allowed, e.g. "Other" on 4-02-02-340 / 5-02-14-990; new 8C Administration Fee — rate, FMD approval, Admin Fee DV with the CPA-approved entry Dr the billing's account / Cr AP – NHA Corporate Fund SL in the billing's book, vendor V-SB-005, FTLA memo path; Section 1 step 12; Section 9 step 6d; Section 12 limitations), 2026-12-01 (FTLA Request Memo saved as a Draft FTLA with Submit to Treasury, Type by RC, RFA search picker; FTLA as the FTLA Preparation tab of Disbursement Preparation), 2026-11-25 (BIR 2307 from a DV with withholding tax; payroll Tax Annualization + BIR 2316; FTLA fund-sweeping settlement JEV; financial statements Print / Excel; DV: optional SARO, PO→IAR warning, "Return" label, DV print in GL codes with RFA obligation / TOTAL / up to 18 rows, payroll deductions amount-only; RFA / LAA printing resumed; payroll DV checked against its RFA: gross + employer share, Approved RFA, same fiscal year, Personnel Services line; Budget Amendment, CBA / RFA / LAA printing for FMD only, GL and SL prints, one Budget Proposal page for offices and FMD, Payroll sidebar group, FTLA release, Collections journalizing, GL roll-up; earlier: per-agency remittance DVs, automatic payment JEV, Payroll
> Management YTD / File Template, print notes) from the current code (`app/`) and the status chains in its services. Follows the
> sidebar modules (`views/menu.php`). Tables behind each step: `system_docs/ERD/README.md`.
> PDF version: `system_docs/process-flow/PROCESS-FLOW.pdf` — the flowcharts of this file, one process per page in
> order, in the ITBS process-flow layout (letterhead, process title, flowchart). The walkthrough tables are in this
> file only.

## How to use this document

- **Follow the sections in order.** Each section uses what the sections before it created: a CBA needs an approved
  COB, an RFA needs an approved CBA, a Disbursement Voucher needs an approved RFA, and so on. The line **Needs:** at
  the top of each section says what must exist first.
- Each section has a **walkthrough table** — Step, *Log in as*, *Where* (sidebar → page), *Do this*, *Expected
  result* — followed by its **flowchart**.
- **Expected result** is what to check on screen: the status shown, a number assigned, an amount that changes. A
  result that differs is a finding.
- Rows marked **(alternative)** are the "No" branch of the flowchart: test them too, then continue from the step they
  point back to.
- **Reading the flowcharts:** rounded box = start / end; STEP box = line 1 the step, line 2 *who acts and on which
  page*, bullets = what is done and the resulting status; diamond = a decision; a **No** branch goes to a correction
  box and back to the step that redoes the work; dotted arrows are side processes.

## Before you start — accounts needed

Approvals are checked in two ways: memo requests and budget requests check the user's **user level** (role name);
Disbursement Vouchers and Journal Entry Vouchers check the user's **office** (Responsibility Center). Each tester
account needs both set correctly (Section 1, step 2).

| Role (user level) | Office (Responsibility Center) | Acts in sections |
|---|---|---|
| System Administrator | any | 1 |
| Requesting office user | a Regional / District office | 3, 5, 6, 8 |
| Budget Officer | Financial Management Department — FMD (RC 013) | 3, 5, 6 |
| Budget Head | FMD (RC 013) | 3 |
| FMD Division Chief | FMD (RC 013) | 5, 6 |
| FMD Division Manager | FMD (RC 013) | 5, 6 |
| FMD Department Manager | FMD (RC 013) | 5, 6 |
| FMD user (Fund Sourcing) | FMD (RC 013) | 2, 8 (FMD review of the DV), 8C (approve the admin fee billings) |
| Accounting Section Chief | Accounting Department (RC 012) | 1 (Admin Fee Rate), 8, 8B, 8C, 10 |
| Accounting Division Manager | Accounting Department (RC 012) — a different account from the Section Chief | 8, 10 |
| Accounting Department Manager | Accounting Department (RC 012) — a different account from the two above | 8, 10 |
| Treasury Officer | Treasury Department (RC 014) | 8B, 9 |
| Payroll officer | any office given access to Payroll Setup (Accounts Set-up) and the Payroll group (Payroll Management, Remittance) | 1, 8A |
| Any user (read-only checks) | any | 11 |

## Contents

0. [End-to-end overview](#0-end-to-end-overview)
1. [Set-up and administration](#1-set-up-and-administration)
2. [Fund sources (registry)](#2-fund-sources-registry)
3. [Budget preparation (COB)](#3-budget-preparation-cob)
4. [Budget amendment (optional)](#4-budget-amendment-optional)
5. [Request for Allocation — CBA](#5-request-for-allocation--cba)
6. [Request for Allocation — RFA / LAA and CAF](#6-request-for-allocation--rfa--laa-and-caf)
7. [Deliveries and IAR](#7-deliveries-and-iar)
7B. [Infrastructure IAR — Statement of Work Accomplishment](#7b-infrastructure-iar--statement-of-work-accomplishment)
8. [Disbursement Voucher](#8-disbursement-voucher)
8A. [Payroll — import and payroll DV](#8a-payroll--import-and-payroll-dv)
8B. [Payroll deductions — remittance](#8b-payroll-deductions--remittance)
8C. [Administration Fee](#8c-administration-fee)
9. [Check release and payment entry](#9-check-release-and-payment-entry)
10. [Adjusting entries (Journal Entry Voucher)](#10-adjusting-entries-journal-entry-voucher)
11. [Verification — ledgers and monitoring](#11-verification--ledgers-and-monitoring)
12. [Not built yet and known limitations](#12-not-built-yet-and-known-limitations)

## 0. End-to-end overview

The whole cycle on one page. Sections 1 to 11 below go through each box in this order.

```mermaid
flowchart TD
    START(["Start"]) --> A["1 — SET-UP AND ADMINISTRATION<br/>System Administrator<br/>• Users, roles, offices<br/>• Programs, Chart of Accounts, banks, vendors"]
    A --> FS["2 — FUND SOURCES<br/>FMD<br/>• SARO and NCA, trust funds, supplemental funds"]
    FS --> B["3 — BUDGET PREPARATION (COB)<br/>Requesting office → FMD<br/>• Offices propose budget lines<br/>• FMD endorses and approves the COB"]
    B -.-> REV["4 — BUDGET AMENDMENT (optional)<br/>• Move amounts between approved lines"]
    B --> C["5 — CBA<br/>Requesting office → FMD review chain<br/>• Reserve approved COB funds"]
    C --> D["6 — RFA / LAA AND CAF<br/>Requesting office → FMD review chain<br/>• Draw down the CBA's reserved funds<br/>• CAF for the RFA"]
    D --> IAR["7 — DELIVERIES AND IAR<br/>Inventory<br/>• Deliveries against the RFA's PO"]
    D -.->|"infrastructure RFA, no PO"| SWA["7B — INFRASTRUCTURE IAR (SWA)<br/>Inventory → Accounting<br/>• Contract, dates, work items, % accomplishment<br/>• WIP / CIP recording JEV"]
    SWA -.-> E
    A -.-> PR["8A — PAYROLL<br/>Payroll officer<br/>• Import the monthly payroll<br/>• Payroll DV from the imported month"]
    PR -.-> E
    PR -.-> RM["8B — REMITTANCE<br/>Accounting → FMD → Treasury<br/>• Deductions per agency<br/>• Remittance DV per agency, check, receipt"]
    IAR --> E["8 — DISBURSEMENT VOUCHER<br/>FMD → Accounting → Treasury<br/>• Voucher, journal entry, approvals<br/>• FOR_TREASURY posts the entry to the GL"]
    E --> F["9 — CHECK RELEASE AND PAYMENT ENTRY<br/>Treasury<br/>• Check prepared and released, or FTLA bank transfer<br/>• Payment JEV posted automatically"]
    F -.->|"released project billings"| AF["8C — ADMINISTRATION FEE<br/>Accounting → FMD → Accounting<br/>• 3% fee per released billing<br/>• Admin Fee DV to the NHA Corporate Fund,<br/>or an FTLA Request Memo"]
    AF -.->|"Admin Fee DV"| E
    F --> J["10 — ADJUSTING ENTRIES<br/>Accounting<br/>• Journal Entry Vouchers without a DV"]
    J --> V["11 — VERIFICATION<br/>Any user<br/>• General / Subsidiary Ledger, Journals,<br/>Trial Balance, COB Monitoring"]
    V --> END(["Cycle complete"])
```

## 1. Set-up and administration

**Needs:** nothing — this comes first. **Sidebar:** Administration, Accounts Set-up.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | System Administrator | Administration → Position Management | Add the position categories and positions | They are listed |
| 2 | System Administrator | Administration → User Access Management | Create one user per role in *Before you start*; set each user's user level, position and Responsibility Center | Each user can log in and sees only the menus of that role |
| 3 | System Administrator | Administration → User Level Management | Review the roles and their permissions | Each role has access to its modules |
| 4 | System Administrator | Administration → Department Management | Check the departments and budget units | Org hierarchy is correct |
| 5 | System Administrator | Accounts Set-up → Program, then Sub Program | Add a program and its sub-programs | Listed under the program |
| 6 | System Administrator | Accounts Set-up → Chart of Accounts | Check the GL accounts and their bottom-level (SL) accounts are Active; set their Books | Accounts show as Active |
| 7 | System Administrator | Accounts Set-up → Responsibility Center | Check FMD (013), Accounting (012), Treasury (014) and the requesting offices are Active | Listed as Active |
| 8 | System Administrator | Accounts Set-up → Banks Accounts | Add the disbursing bank account and tag its Cash account (GL account code, e.g. 1-01-02-020) | Status ACTIVE; Cash account shown |
| 9 | System Administrator | Accounts Set-up → Vendors | Add a vendor with its assigned Chart of Accounts account | Vendor is ACTIVE and can be picked in an RFA |
| 10 | Payroll officer | Accounts Set-up → Payroll Setup | Add one payroll item per amount column of the payroll import form: item code = the column name (e.g. BASIC_SALARY), category (Earning / Deduction / Refund / Employer Share) and its account | Items ACTIVE; Payroll Management → File Template shows those columns as set up |
| 11 | Each new user | Change Password | Change the initial password | Password updated |
| 12 | Accounting Section Chief (RC 012) | Accounts Set-up → Administration Fee Rate | Add the admin fee rate (default 3%, MC 2016-050) and set it **Active** | Exactly one rate is Active (saving another as Active makes the others Inactive); Administration Fees shows "Admin fee rate: 3%" |
| 12a | System Administrator | Accounts Set-up → Vendors | Check the payee vendor **V-SB-005 NHA Corporate Fund** is ACTIVE, with its GL 2-01-01-010 and SL 2-01-01-010-05 (and its TIN) | The Admin Fee DV's vendor and its AP SL line come from it (setting `admin_fee_payee_vendor_code`) |
| 12b | Non-Accounting user (alternative) | Administration Fee Rate | Add or change a rate | Refused — "Only Accounting Department staff can maintain the rates" |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — POSITIONS<br/>System Administrator — Position Management<br/>• Position categories and positions"]
    S1 --> S2["STEP 2 — USERS<br/>System Administrator — User Access Management<br/>• Create the user account<br/>• Assign user level (role), position<br/>and Responsibility Center (office)"]
    S2 --> S3["STEP 3 — ROLES AND DEPARTMENTS<br/>System Administrator<br/>• User Level Management: permissions<br/>• Department Management: org hierarchy"]
    S3 --> S4["STEP 4 — PROGRAM STRUCTURE<br/>Accounts Set-up — Program, Sub Program<br/>• Programs and sub-programs<br/>(projects are added in Budget Proposal)"]
    S4 --> S5["STEP 5 — CHART OF ACCOUNTS<br/>Accounts Set-up — Chart of Accounts<br/>• GL accounts and their bottom-level SL accounts<br/>• Books, Active / Inactive"]
    S5 --> S6["STEP 6 — OFFICES, BANKS, VENDORS<br/>Accounts Set-up<br/>• Responsibility Centers<br/>• Bank accounts (ACTIVE)<br/>• Vendors with their COA account"]
    S6 --> SP["STEP 7 — PAYROLL ITEMS<br/>Payroll officer — Payroll Setup<br/>• One item per payroll column:<br/>code, category, account"]
    SP --> S7["STEP 8 — FIRST SIGN-IN<br/>Each user — Change Password"]
    S6 -.-> AFR["STEP 12 — ADMIN FEE RATE<br/>Accounting — Administration Fee Rate<br/>• One Active rate (3%)<br/>• Payee vendor V-SB-005 NHA Corporate Fund"]
    S7 --> END(["Ready — go to Section 2"])
```

## 2. Fund sources (registry)

**Needs:** Section 1. **Sidebar:** Registry/NCA, Fund Sourcing. Independent of the budget cycle; recorded as fund
documents arrive.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | FMD user | Registry/NCA → SARO Registry (SARO tab) | Add a SARO: number, date, agency, amount | Listed in the SARO tab |
| 2 | FMD user | Registry/NCA → SARO Registry (NCA tab) | Add an NCA under that SARO | Shown under its SARO |
| 3 | FMD user | Fund Sourcing → Trust Funds | Add a trust fund, then its Official Receipts | ORs listed under the trust fund |
| 4 | FMD user | Fund Sourcing → Supplemental Funds | Add a supplemental fund request | Status IN_PROCESS |
| 5 | FMD user | Fund Sourcing → Supplemental Funds | Move it AT_NDRRMC → AT_OP → APPROVED (or DENIED) | Status updates at each move |
| 6 | FMD user | Fund Sourcing → Fund Sourcing Dashboard | Review the totals | SARO, NCA, trust and supplemental totals include the new records |

```mermaid
flowchart TD
    START(["Start"]) --> D0{"What fund document<br/>was received?"}
    D0 -->|"SARO / NCA"| A1["STEP 1 — RECORD THE SARO<br/>FMD — SARO Registry<br/>• Number, date, agency, amount"]
    A1 --> A2["STEP 2 — RECORD THE NCA<br/>FMD — SARO Registry, NCA tab<br/>• Each NCA under its SARO"]
    D0 -->|"Trust fund"| B1["STEP 1 — RECORD THE TRUST FUND<br/>FMD — Trust Funds"]
    B1 --> B2["STEP 2 — RECORD THE OFFICIAL RECEIPTS<br/>FMD — Trust Funds<br/>• ORs under the trust fund"]
    D0 -->|"Supplemental fund"| C1["STEP 1 — RECORD THE REQUEST<br/>FMD — Supplemental Funds<br/>• Status: IN_PROCESS"]
    C1 --> C2["STEP 2 — FOLLOW THE REQUEST<br/>FMD — Supplemental Funds<br/>• AT_NDRRMC → AT_OP"]
    C2 --> D1{"Approved?"}
    D1 -->|"No"| CX(["DENIED"])
    D1 -->|"Yes"| C3["APPROVED"]
    A2 --> M["STEP 3 — MONITOR<br/>FMD — Fund Sourcing Dashboard<br/>• SARO, NCA, trust and supplemental totals"]
    B2 --> M
    C3 --> M
    M --> END(["Recorded — go to Section 3"])
```

## 3. Budget preparation (COB)

**Needs:** Section 1. **Sidebar:** COB Preparation → Budget Proposal — one page for both: each office sees and edits its
own request; FMD sees every office's request (one row per request, plus **View Proposal** for the whole fiscal year).
The separate FMD Budget Proposal page was removed.
**Statuses:** Draft, For Review, Endorsed, Approved, Returned, Returned to Budget Officer.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Requesting office user | COB Preparation → Budget Proposal | Create the request for the fiscal year; add a Program, its Projects, and budget lines (Chart of Accounts account + proposed amount); attach documents; save | Status Draft — still editable |
| 2 | Requesting office user | Budget Proposal | Submit for Review | Status For Review — request locked |
| 3 | Budget Officer (FMD) | COB Preparation → Budget Proposal → row Actions → **Budget Processing** | Open the request: set the suggested amount, type of fund and component per line → Endorse | Status Endorsed |
| 3a | Budget Officer (alternative) | Budget Proposal | Return with remarks | Status Returned — office edits and repeats step 2 |
| 4 | Budget Head (FMD) | Budget Proposal → row Actions → **Budget Review** | Approve | Status Approved; the row then has no Actions for the Budget Head |
| 4a | Budget Head (alternative) | Budget Preview | Return with remarks | Status Returned to Budget Officer — repeat step 3 |
| 5 | Any user | Monitoring → COB Monitoring | Find the office and fiscal year | Lines shown; Approved Amount = the suggested amount |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — BUDGET REQUEST<br/>Requesting office — Budget Proposal page<br/>• One request per office per fiscal year<br/>• Programs → Projects → budget lines<br/>(Chart of Accounts + proposed amount)<br/>• Supporting documents<br/>• Status: Draft"]
    S1 --> S2["STEP 2 — SUBMIT FOR REVIEW<br/>Requesting office — Budget Proposal page<br/>• Status: For Review (locked)"]
    S2 --> S3["STEP 3 — PROCESSING (ENDORSEMENT)<br/>Budget Officer — Budget Proposal, Budget Processing<br/>• Suggested amount, type of fund,<br/>component per line<br/>• Endorse"]
    S3 --> D1{"Endorsed?"}
    D1 -->|"No — Return"| R1["Office informed — Returned<br/>• Return remarks logged<br/>• Office corrects the request"]
    R1 --> S2
    D1 -->|"Yes"| S4["STEP 4 — APPROVAL<br/>Budget Head — Budget Proposal, Budget Review<br/>• Status: Endorsed<br/>• Review and approve"]
    S4 --> D2{"Approved?"}
    D2 -->|"No — Return"| R2["Returned to Budget Officer<br/>• Remarks logged"]
    R2 --> S3
    D2 -->|"Yes"| S5["STEP 5 — APPROVED COB<br/>• Status: Approved<br/>• The lines become the COB<br/>(suggested amount = available balance)<br/>• Shown in COB Monitoring"]
    S5 --> END(["COB approved — go to Section 5<br/>(or Section 4 to revise)"])
```

## 4. Budget amendment (optional)

**Needs:** an approved COB (Section 3). **Sidebar:** COB Preparation → Budget Amendment (the page was called Budget
Revision; the records are still budget revisions).
**Statuses:** Saved → Submitted → Approved (or Declined).

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Budget office user | COB Preparation → Budget Amendment | Add a revision: From budget line, new amount, reason — or, on the Realignment tab, From line, To line and the amount to transfer, reason | Status Saved — still editable (Actions → Edit) |
| 1a | Budget office user | Budget Amendment | Actions → Process on the saved request | Status Submitted — it can no longer be edited |
| 2 | Reviewer | Budget Amendment | Review → Approve (Submitted requests only) | Status Approved; a transaction is recorded for each line (From goes down, To goes up) — COB Monitoring's Revision / Realignment column adds them up (− in red on the budget that gave funds up, + in green on the one that received them) |
| 2a | Reviewer (alternative) | Budget Amendment | Review → Decline | Status Declined; no amounts change |
| 3 | Any user | Monitoring → COB Monitoring | Open the revised lines | Revision / Realignment column shows the change (red −, green +) |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — FILE THE REVISION<br/>Budget office — Budget Amendment<br/>• From line (and To line)<br/>• New amount (or amount to transfer) and reason<br/>• Status: Saved (can still be edited)"]
    S1 --> SP["STEP 1a — PROCESS<br/>Budget office — Actions → Process<br/>• Status: Submitted (no more editing)"]
    SP --> S2["STEP 2 — REVIEW<br/>Reviewer — Budget Amendment"]
    S2 --> D1{"Approved?"}
    D1 -->|"No"| X(["Declined — budget unchanged"])
    D1 -->|"Yes"| S3["STEP 3 — APPLIED<br/>• A transaction is recorded for the From line<br/>• and one for the To line, which receives the difference<br/>• COB Monitoring: Revision / Realignment (red − / green +)"]
    S3 --> END(["Revision applied — go to Section 5"])
```

### 4a. Supplemental budget (a new project released by a SARO)

**Needs:** a DBM **SARO** of the **current year** recorded in Fund Tracking (the form's SARO dropdown lists only this year's SAROs, by `fund_tracking.fiscal_year`), and the filing user's office to have an **Approved** budget request for the SARO's fiscal year (or none yet — one is then created, already Approved).
**Sidebar:** COB Preparation → Budget Amendment → the **Supplemental** tab. **Statuses:** Saved → Submitted → Approved (or Declined), the same as above.

A supplemental request is for a project that is **not in the approved COB**. There is no payee and no budget line to pick: you pick the Program (and Sub-Program), the SARO, name the project and enter its line items.
The form follows the Budget Request form: **Fiscal Year** (read-only — the SARO's) · **Region** (one for the whole request, required before a project can be typed) · **Grand Total**, then a Program block with a card per project. The card's **Project Code** is read-only — an existing project's own, or a **preview** of the code a new project is given when the request is approved (it carries the Region, like a Budget Request's; nothing is reserved, so the real code can differ if another project is created in between). An existing project also shows its remaining balance from the preceding fiscal year, as a reference only. **Component** and **Sub-Component** work as on the Budget Request form: Component does not offer COE, and Sub-Component stays disabled until a Component is picked, then lists only that Component's own entries.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Budget office user | COB Preparation → Budget Amendment → Add Request → **Supplemental** tab | Pick the Program, Sub-Program (optional) and SARO (the Program / Sub-Program narrow the SAROs to the ones tagged to them); enter the project's name and location (optional); add its line items (account, particulars, amount) | Status Saved — editable (Actions → Edit). Nothing is added to the budget yet |
| 1a | Budget office user | Budget Amendment | Actions → Process | Status Submitted — no more editing |
| 2 | Reviewer | Budget Amendment | Review → Approve | Status Approved; the project is created with a generated code and added to the filing office's budget request of the SARO's fiscal year, with one budget line per item |
| 2a | Reviewer (alternative) | Budget Amendment | Review → Decline | Status Declined; nothing is added |
| 3 | Any user | Monitoring → COB Monitoring | Open the project under its Program / Sub-Program | The amount is in the **Revision / Realignment (Amendment)** column; the Approved Amount is 0 |

The approval is refused, with the reason, when the office's budget request for that year exists but is not yet Approved, or when the filing user has no office.

The project appears in **COB Monitoring** and **RFA / LAA Monitoring** only. It does **not** appear on **Budget Requirements** (its list, View Proposal, or the Excel / print export) — it was never part of a proposal; its budget lines carry a tag for this.

## 5. Request for Allocation — CBA

**Needs:** an approved COB (Section 3). **Sidebar:** Budget Process → Request for Allocation (CBA). FMD reviews from
the same list with **Process**. **Statuses:** Draft, For Review, For Division Chief, For Division Manager, For Department Manager,
Approved, Returned, Returned to Budget Officer, Returned to Division Chief, Returned to Division Manager.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Requesting office user | Budget Process → Request for Allocation (CBA) | New: pick approved COB budget lines, requested amount per line, program / project, category, description; attach documents; save | Status Draft — Print Preview available |
| 2 | Requesting office user | Request for Allocation (CBA) | Submit for Review | Status For Review |
| 3 | Budget Officer | Request for Allocation (CBA) → Process | Approve | Status For Division Chief |
| 3a | Budget Officer (alternative) | Process | Return with remarks | Status Returned — office edits and repeats step 2 |
| 4 | FMD Division Chief | Process | Approve | Status For Division Manager |
| 4a | FMD Division Chief (alternative) | Process | Return | Status Returned to Budget Officer — repeat step 3 |
| 5 | FMD Division Manager | Process | Approve | Status For Department Manager |
| 5a | FMD Division Manager (alternative) | Process | Return | Status Returned to Division Chief — repeat step 4 |
| 6 | FMD Department Manager | Process | Approve | Status Approved; a CBA number is assigned |
| 6a | FMD Department Manager (alternative) | Process | Return | Status Returned to Division Manager — repeat step 5 |
| 7 | FMD user or administrator (print); any user (COB Monitoring) | Request for Allocation (CBA) → Print; Monitoring → COB Monitoring | Print the CBA (FMD and administrators only — others have no Print, and the API refuses them); open the COB lines | CBA column = the CBA amount; Available reduced by it |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — CREATE THE CBA<br/>Requesting office — Request for Allocation (CBA)<br/>• Approved COB lines and requested amounts<br/>• Program / project, category, description<br/>• Supporting documents<br/>• Status: Draft"]
    S1 --> S2["STEP 2 — SUBMIT FOR REVIEW<br/>Requesting office<br/>• Status: For Review"]
    S2 --> S3["STEP 3 — BUDGET OFFICER<br/>Budget Officer — Process"]
    S3 --> D1{"Approved?"}
    D1 -->|"No — Return"| R1["Office informed — Returned<br/>• Remarks required<br/>• Office edits and resubmits"]
    R1 --> S2
    D1 -->|"Yes"| S4["STEP 4 — DIVISION CHIEF<br/>FMD Division Chief — Process<br/>• Status: For Division Chief"]
    S4 --> D1b{"Approved?"}
    D1b -->|"No — Return"| R1b["Returned to Budget Officer"]
    R1b --> S3
    D1b -->|"Yes"| S5["STEP 5 — DIVISION MANAGER<br/>FMD Division Manager — Process<br/>• Status: For Division Manager"]
    S5 --> D2{"Approved?"}
    D2 -->|"No — Return"| R2["Returned to Division Chief"]
    R2 --> S4
    D2 -->|"Yes"| S6["STEP 6 — DEPARTMENT MANAGER<br/>FMD Department Manager — Process<br/>• Status: For Department Manager"]
    S6 --> D3{"Approved?"}
    D3 -->|"No — Return"| R3["Returned to Division Manager"]
    R3 --> S5
    D3 -->|"Yes"| S7["STEP 7 — APPROVED<br/>• Status: Approved<br/>• CBA number assigned<br/>• Funds reserved on each COB line<br/>(available balance goes down)<br/>• Print the CBA"]
    S7 --> END(["CBA approved — go to Section 6"])
```

## 6. Request for Allocation — RFA / LAA and CAF

**Needs:** an approved CBA (Section 5). **Sidebar:** Budget Process → Request for Allocation (RFA/LAA). Same review
chain and statuses as the CBA.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Requesting office user | Budget Process → Request for Allocation (RFA/LAA) | New RFA (or LAA): link the approved parent CBA; for an RFA the vendor, PR and PO numbers and amounts; amount per budget line; save | Status Draft |
| 2 | Requesting office user | Request for Allocation (RFA/LAA) | Submit for Review | Status For Review |
| 3–6 | Budget Officer → Division Chief → Division Manager → Department Manager | Process | Approve at each step (returns work as in Section 5) | Status Approved; RFA / LAA number assigned |
| 6b | FMD Department Manager (alternative) | Process | Approve an amount larger than the CBA's remaining reserved balance | Approval blocked — lower the amount or link another CBA |
| 7 | FMD user (a superadmin is exempt from the restrictions) | Approved RFA row → Actions → Create CAF | Create the Certificate as to Availability of Funds — only an FMD user can, only for an RFA whose status is Approved, and only while that RFA has no CAF yet (the action disappears once it has one) | CAF saved; Print CAF available |
| 8 | FMD user or administrator (print); any user (COB Monitoring) | Print; Monitoring → COB Monitoring | Print the RFA / LAA (FMD and administrators only) and the CAF; open the COB lines. An RFA / LAA drawing from several CBAs prints the summed amounts — an RFA shows the first block's project, an LAA no project | RFA / LAA column increased; Remaining reduced |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — CREATE THE RFA / LAA<br/>Requesting office — Request for Allocation (RFA/LAA)<br/>• RFA or LAA, CO / COE<br/>• Parent CBA (approved)<br/>• RFA: vendor, PR and PO numbers<br/>• Amount per budget line<br/>• Status: Draft"]
    S1 --> S2["STEP 2 — SUBMIT FOR REVIEW<br/>Requesting office<br/>• Status: For Review"]
    S2 --> S3["STEP 3 TO 6 — FMD REVIEW CHAIN<br/>Budget Officer → Division Chief →<br/>Division Manager → Department Manager — Process"]
    S3 --> D1{"Approved at every step?"}
    D1 -->|"No — Return"| R1["Returned one step back<br/>(or to the office)<br/>• Remarks required"]
    R1 --> S2
    D1 -->|"Yes"| D2{"Parent CBA has enough<br/>reserved balance?"}
    D2 -->|"No"| R2["Final approval blocked<br/>• Lower the amount or<br/>link another CBA"]
    R2 --> S1
    D2 -->|"Yes"| S7["STEP 7 — APPROVED<br/>• Status: Approved<br/>• RFA / LAA number assigned<br/>• CBA's reserved funds drawn down<br/>• Print the RFA / LAA"]
    S7 --> D3{"Is it an RFA?"}
    D3 -->|"No — LAA"| END2(["LAA issued"])
    D3 -->|"Yes"| S8["STEP 8 — CAF<br/>RFA row — Create CAF<br/>• Certificate as to Availability of Funds<br/>• Print CAF"]
    S8 --> END(["RFA ready — go to Section 7 / 8"])
```

## 7. Deliveries and IAR

**Needs:** an approved RFA with a PO number (Section 6). **Sidebar:** Inventory → IAR Module (Deliveries tab).
For purchases; skip for payments without deliveries. An infrastructure project with no PO goes through Section 7B instead.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Inventory user | Inventory → IAR Module (Deliveries) | Select the PO number of the RFA | PO amount and remaining balance shown |
| 2 | Inventory user | IAR Module | Add the delivery receipt: DR number, date, amount, accounts; items with serial / property numbers (₱50,000 and up) | Delivery saved |
| 2a | Inventory user (alternative) | IAR Module | Enter a DR above the PO balance, or a repeated DR / serial number | Rejected with a message |
| 3 | Inventory user | IAR Module | Enter the IAR number and sales invoice number / date | IAR recorded for the PO |
| 4 | Inventory user | IAR Module → pro-forma JEV | Print JEV | Dr delivery accounts / Cr Accounts Payable |
| 5 | Inventory user | IAR Module | Repeat step 2 until the PO is fully delivered | Remaining balance reaches zero |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — SELECT THE PO<br/>Inventory — IAR Module (Deliveries)<br/>• PO number from the RFA<br/>• PO amount and balance shown"]
    S1 --> S2["STEP 2 — RECORD THE DELIVERY<br/>Inventory — IAR Module<br/>• DR number, date, amount, accounts<br/>• Items with serial / property numbers<br/>(deliveries of ₱50,000 and up)"]
    S2 --> D1{"Within the PO balance,<br/>DR and serials unique?"}
    D1 -->|"No"| R1["Correct the delivery"]
    R1 --> S2
    D1 -->|"Yes"| S3["STEP 3 — IAR<br/>Inventory — IAR Module<br/>• IAR number<br/>• Sales invoice number and date"]
    S3 --> S4["STEP 4 — PRO-FORMA JEV<br/>Inventory — IAR Module<br/>• Dr delivery accounts / Cr Accounts Payable<br/>• Print JEV (not saved as a JEV)"]
    S4 --> D2{"PO fully delivered?"}
    D2 -->|"No — more deliveries"| S2
    D2 -->|"Yes"| END(["Deliveries complete — go to Section 8"])
```

## 7B. Infrastructure IAR — Statement of Work Accomplishment

**Needs:** an approved RFA (Section 6) for an infrastructure project: **no PO** (the PO field is blank, or holds a contract /
reference number that is not a PO), at least one line on an infrastructure account (Work-in-Process 1-04-03-020, land,
buildings, structures, investment property, or a sub-ledger of one), **no active DV yet**, and no record yet (one record per RFA).
**Sidebar:** Inventory → IAR Module (**Infrastructure** tab). **Numbering:** SWA-YYYY-MM-0001, generated on save.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Inventory user | Inventory → IAR Module (Infrastructure) | Add Infrastructure Record; pick the RFA (search by RFA number, reference number, project or contractor) | Read-only: office, project, location, program, contractor; Original Contract Cost, Variation Order (approved budget revisions), Revised Contract Cost |
| 1a | Inventory user (alternative) | IAR Module (Infrastructure) | Look for an RFA that has a PO, no infrastructure account, an active DV or a record already | Not listed |
| 2 | Inventory user | IAR Module (Infrastructure) | Enter the Contract, Area in sq.m. / units (required), TCT number (optional), Date Started and Completion Date (Revised) (both required) | Contract Duration filled in as "N calendar days" (can be typed over) |
| 3 | Inventory user | IAR Module (Infrastructure) | Check the Account Entries pre-filled from the RFA: ONE Work-in-Process or Construction-in-Progress sub-ledger account (other accounts such as Advances to Contractors may sit beside it); total not above the RFA amount | Entries accepted |
| 3a | Inventory user (alternative) | IAR Module (Infrastructure) | An RFA line on the WIP control account or on a capital-asset account | Shown in amber; the account picker opens for the right group (WIP or CIP sub-ledgers) |
| 4 | Inventory user | IAR Module (Infrastructure) | Add the Statement of Work items: description, cost, % accomplishment (each item's share of the whole project); save | SWA number assigned; the items' cost may not pass the Account Entries total and the % may not pass 100 in total |
| 5 | Inventory user | IAR Module → Actions → Pro-forma | Check the pro-forma JEV (Book, Particulars); Print JEV; Submit | Dr the WIP / CIP account(s) / Cr the contractor's Accounts Payable sub-ledger; created as a standalone JEV and sent for approval; the record's Category is set |
| 6 | Accounting | DV Processing → Journal Entry Voucher | Approve and post the recording JEV (Section 10 approval chain) | The project appears on **Work-In-Process Inventory** (WIP account) or **Construction in Progress** (CIP account) |
| 7 | Requesting office → Treasury | DV Processing → Disbursement Voucher | Each progress billing: a DV on the RFA (Section 8), released by check or FTLA (Section 9) | Amount Paid, Percentage of Completion and Billing Progress on the WIP / CIP page |
| 8 | Inventory user | IAR Module → Actions → Add Accomplishment | Add the next work item as the work progresses (or Edit to change only the contract, area, TCT, dates and duration) | Overall % accomplishment = the items' % added up (at most 100) |
| 9 | Inventory user → Accounting | Inventory → Work-In-Process / Construction in Progress → Actions | At 90% or more (WIP: by payments; CIP: by physical accomplishment), Transfer to MI / PED or Transfer to Fixed Assets; submit the transfer pro-forma; Accounting approves it | Dr the new account / Cr the WIP / CIP account; once approved the project moves to Merchandise Inventory, Property and Equipment for Distribution or Fixed Assets |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — PICK THE RFA<br/>Inventory — IAR Module (Infrastructure)<br/>• Approved infrastructure RFA, no PO, no active DV<br/>• Project, contractor and costs shown read-only"]
    S1 --> S2["STEP 2 — PROJECT DETAILS<br/>Inventory — IAR Module<br/>• Contract, area, TCT number<br/>• Date started, completion date (revised), duration"]
    S2 --> S3["STEP 3 — ACCOUNT ENTRIES<br/>Inventory — IAR Module<br/>• Pre-filled from the RFA<br/>• One WIP or CIP sub-ledger account"]
    S3 --> D1{"One WIP / CIP account,<br/>total within the RFA amount?"}
    D1 -->|"No"| R1["Pick the right sub-ledger<br/>or correct the amount"]
    R1 --> S3
    D1 -->|"Yes"| S4["STEP 4 — STATEMENT OF WORK<br/>Inventory — IAR Module<br/>• Work items: description, cost, %<br/>• Save → SWA number"]
    S4 --> D2{"Cost within the entries,<br/>% total 100 or less?"}
    D2 -->|"No"| R2["Correct the work items"]
    R2 --> S4
    D2 -->|"Yes"| S5["STEP 5 — PRO-FORMA JEV<br/>Inventory — Actions → Pro-forma<br/>• Dr WIP / CIP / Cr contractor AP<br/>• Submit → standalone JEV for approval"]
    S5 --> S6["STEP 6 — APPROVE THE JEV<br/>Accounting — Journal Entry Voucher<br/>• Approved / posted<br/>• Project on Work-In-Process or<br/>Construction in Progress"]
    S6 --> S7["STEP 7 — BILLINGS<br/>Requesting office → Treasury<br/>• Billing DV on the RFA (Sections 8 and 9)<br/>• Amount paid, % of completion"]
    S7 --> S8["STEP 8 — ADD ACCOMPLISHMENT<br/>Inventory — Actions → Add Accomplishment<br/>• Next work item and its %"]
    S8 --> D3{"90% or more?"}
    D3 -->|"No — more billings"| S7
    D3 -->|"Yes"| S9["STEP 9 — TRANSFER<br/>WIP → MI / PED · CIP → Fixed Assets<br/>• Transfer pro-forma, Accounting approves"]
    S9 --> END(["Project transferred — Fixed Assets / MI / PED"])
```

## 8. Disbursement Voucher

**Needs:** an approved RFA (Section 6); for purchases, the deliveries (Section 7); for an infrastructure project, its Statement of Work Accomplishment (Section 7B). **Sidebar:** DV Processing →
Disbursement Voucher. **Statuses:** DRAFT, FOR_FMD_REVIEW, FOR_ACCOUNTING, FOR_DIVISION_MANAGER,
FOR_DEPARTMENT_MANAGER, FOR_TREASURY, RELEASED, REJECTED, CANCELLED. Only the office holding the voucher can move it.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Requesting office user | DV Processing → Disbursement Voucher | New DV: claimant / payee, particulars, gross amount; link the approved RFA(s); optionally the **SARO** its bank account comes from (one per DV — Check Preparation then fills that bank account in); a PO number without an IAR shows a warning; deductions and withholding taxes (ATC); attach documents; save. The accounting entries (Section D) are not on the create form — Accounting enters them in step 4 | Status DRAFT |
| 1a | Requesting office user (alternative) | New DV | Enter an amount above the RFA's remaining balance, or deductions above the amount | Not saved — the reason is shown. Only an **Approved** RFA can be picked or saved on any DV. Remittance DVs carry no RFA (Section 8B); payroll DVs have their own RFA check (Section 8A step 5d) |
| 2 | Requesting office user | Disbursement Voucher | Submit to FMD | Status FOR_FMD_REVIEW |
| 3 | FMD user (RC 013) | Disbursement Voucher → view | Move to the next stage | Status FOR_ACCOUNTING |
| 3a | FMD user (alternative) | view | **Return** with a reason (the button was "Reject") | Status REJECTED (shown as RETURNED) — it can only be cancelled; a new DV is needed |
| 4 | Accounting Section Chief (RC 012) | Disbursement Voucher → Accounting Entries | **Choose the Book** (required); enter the balanced journal entry: accounts, SL accounts, responsibility centers; move to the next stage (the entries are saved automatically on forward) | Status FOR_DIVISION_MANAGER |
| 4a | Accounting Section Chief (alternative) | Accounting Entries | Forward with no Book chosen, or debits ≠ credits | Refused — choose the Book / balance the entry first |
| 5 | Accounting Division Manager (RC 012) — **a different user** from step 4 | view | Move to the next stage | Status FOR_DIVISION_MANAGER → FOR_DEPARTMENT_MANAGER |
| 5a | (alternative) | view | The same user who acted in step 4 tries to forward again | Refused — each Accounting level must be a different user |
| 6 | Accounting Department Manager (RC 012) — a different user from steps 4 and 5 | view | Approve | Status FOR_TREASURY; its journal entry is POSTED |
| 7 | Any user | Disbursement Voucher → Print; DV Processing → Journal Entry Voucher | Print the DV; find its journal entry | The SETUP JEV shows POSTED. The DV print's Accounting Entries show **GL codes only** — SL lines summed into their 4-part GL (e.g. 2-02-01-020-10 → 2-02-01-020), one row per GL; OBLIGATION = the RFA number on the debit lines; the last row is the TOTAL of debits and credits; over 10 lines the grid is redrawn with smaller rows so up to 18 lines fit on the form (past 18, the last row reads SEE ATTACHED and the attachment page lists them all) |
| 7a | Any user | Disbursement Voucher → view → **BIR 2307** (shown when the DV withholds an EWT / percentage tax — not VAT) | Edit Form: check the payee (TIN, name, address, ZIP), the quarter / period, each row's description and the signatory (CRISALYN T. HUGO pre-selected, or the DV's Accounting signatories, or typed); Form Preview; Download PDF | The payee's BIR 2307 for the DV's quarter: NHA as payor, EWT codes in the first table, WB codes in the business-tax table, the tax base in the DV month's column |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — CREATE THE DV<br/>Requesting office — Disbursement Voucher<br/>• Claimant / payee, particulars, gross amount<br/>• Approved RFA(s)<br/>• Deductions and withholding taxes (ATC)<br/>• Status: DRAFT"]
    S1 --> S2["STEP 2 — SUBMIT TO FMD<br/>Requesting office<br/>• Status: FOR_FMD_REVIEW"]
    S2 --> S3["STEP 3 — FMD REVIEW<br/>FMD (RC 013)<br/>• Check against the RFA(s)"]
    S3 --> D1{"OK?"}
    D1 -->|"Yes"| S4["STEP 4 — ACCOUNTING ENTRIES<br/>Accounting Section Chief (RC 012)<br/>• Status: FOR_ACCOUNTING<br/>• Choose the Book (required)<br/>• Balanced journal entry (SETUP JEV):<br/>accounts, SL accounts, offices<br/>• Saved automatically on forward"]
    S4 --> D2{"OK?"}
    D2 -->|"Yes"| S5["STEP 5 — DIVISION MANAGER<br/>Accounting Division Manager (RC 012)<br/>• A different user from step 4<br/>• Status: FOR_DIVISION_MANAGER"]
    S5 --> D3{"OK?"}
    D3 -->|"Yes"| S6["STEP 6 — DEPARTMENT MANAGER<br/>Accounting Department Manager (RC 012)<br/>• A different user from steps 4 and 5<br/>• Status: FOR_DEPARTMENT_MANAGER"]
    S6 --> D4{"Approved?"}
    D4 -->|"Yes"| S7["STEP 7 — FOR TREASURY<br/>• Status: FOR_TREASURY<br/>• Journal entry POSTED to the General Ledger<br/>• Print the DV (GL codes)<br/>• BIR 2307 when tax is withheld"]
    S7 --> END(["Go to Section 9"])
    D1 -->|"No"| X["RETURNED (status REJECTED)<br/>• Reason required<br/>• Can only be cancelled —<br/>prepare a new DV"]
    D2 -->|"No"| X
    D3 -->|"No"| X
    D4 -->|"No"| X
    X --> XE(["DV closed — CANCELLED"])
```

> A DV can also be **cancelled** at any open stage by the office holding it or its creator. Cancelling at
> FOR_TREASURY reverses the posted General Ledger entry — test it on a separate DV.

## 8A. Payroll — import and payroll DV

**Needs:** Section 1 (payroll items in Payroll Setup) and an RFA for the payroll (Section 6). **Sidebar:** Payroll →
Payroll Management, DV Processing → Disbursement Voucher. **Payroll month status:** Imported → DV Created
(back to Imported when the DV is cancelled or deleted). The payroll DV then follows Section 8 from step 2.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Payroll officer | Payroll Management → File Template | Follow the steps card; check the readiness banner (every amount column set up in Payroll Setup); look up a column in the amount-columns list (search box); Download Import Form; fill one row per employee (employee no., names and the amounts) | The file has the payroll office's columns and no employee rows |
| 2 | Payroll officer | Payroll Management → Payroll Imports → Import Payroll | Pick the month and year, choose the file, Preview | Employees, gross, deductions, refunds, net and employer share shown; nothing saved yet |
| 2a | Payroll officer (alternative) | Import Payroll → Preview | A file with a column not set up in Payroll Setup, a repeated employee no. or a text amount | "Cannot import yet" with the reason — add the item in Payroll Setup / fix the file, then Preview again |
| 2b | Payroll officer (alternative) | Import Payroll → Preview | A column HR filled in whose Payroll Setup item is INACTIVE, has no account, or posts to an account that is Inactive / not in the Chart of Accounts / not postable (e.g. CORP/SHARE_PFAI → 5-01-03-050) | "Cannot import yet" — "These columns have amounts but no account is assigned to them in Payroll Setup: … (was 5-01-03-050, no longer in the Chart of Accounts). In Payroll Setup, edit each item and assign its account, then import again." Columns left empty are not checked. An item whose account is no longer in the Chart of Accounts counts as **No account** in Payroll Setup (badge, KPI and filter); its Edit form opens with the account empty |
| 3 | Payroll officer | Import Payroll | Import | Month listed: Import Date, status Imported, Total Payroll Amount = gross |
| 3a | Payroll officer (alternative) | Import Payroll | Import the same month again | Asked to replace it; Replace Import replaces the month |
| 4 | Payroll officer | Payroll Management → Year-to-Date Report | Pick the Fiscal Year and Month (Whole Year or one month) — the report loads by itself (no Generate button) | One row per month: employees, gross, deductions, refunds, net pay, employer share, with totals; they agree with the file. The month name in Payroll Imports is plain text (no records window) |
| 4a | Payroll officer | Year-to-Date Report → **Export CSV** | Export for the same filter | CSV with one row per employee: Emp No., Last / First / Middle name, Department, Months, Gross Pay, Deductions, Refunds, Net Pay, Employer Share, and a TOTAL row |
| 4b | Payroll officer / Accounting | Payroll Management → **Annualization** | Pick the fiscal year, click **Annualize** (after the year's months are imported; again after any correction) | One row per employee: gross, non-taxable, taxable income, tax due, tax withheld, adjustment and UNDERPAID / OVERPAID / CORRECT; totals; Export CSV. Items without a Tax Treatment are flagged — set them in Payroll Setup |
| 4c | Accounting | Annualization → **2316** on an employee | Check / fill the Edit Form (TIN, RDO, addresses, previous employer, signatories — CRISALYN T. HUGO prefilled), Form Preview, Download PDF | The employee's BIR 2316: amounts locked to the annualization; with a previous employer, items 23–28 include it |
| 5 | Payroll officer | Payroll Management → Payroll Imports → **Create RFA** on the month | The month's RFA is created (Draft) and the memo request form opens on it: a direct COE draw, one line per imported expense account — the earnings accounts (less leave without pay) and the employer share accounts — with the imported amounts, each charged to the fiscal year's approved budget line of that account. Review and submit it | RFA column shows the RR no. and **Draft** (then **For Review** …); the button is **Open RFA** while Draft / Returned, then "Awaiting approval". The RFA's total = the payroll's gross + employer share |
| 5e | Payroll officer (alternative) | Payroll Imports → Create RFA | The fiscal year's approved budget has no line for one of the accounts, or not enough available on it | No RFA created — each account short is listed (account, amount needed, available) |
| 5f | Payroll officer (alternative) | Payroll Imports | Replace or delete a month that has its RFA | Refused — "has its RFA … made from this import. Delete that RFA first." |
| 5g | FMD (Budget Officer → Division Chief → Division Manager → Department Manager) | Memo Request → RFA/LAA | Process the payroll RFA as any RFA | Approved; the month's button becomes **Create DV** |
| 5h | Requesting office user | Payroll Imports → **Create DV** on the month | Disbursement Voucher opens a New DV for the month (Vendor or Payroll = "Payroll — month") with the month's RFA already selected; save | Claimant, particulars, amount, deductions, the balanced accounting entry and the RFA were filled; DV DRAFT; the month shows **DV Created** and its button becomes **View DV**. On save the server re-reads the Amount and deductions from the imported month (edits to them are ignored). On the payroll DV (form, view and at Accounting) each deduction shows its name and amount only — no Rate box (the import has none), no remove / "+ TYPE" buttons |
| 5d | Requesting office user (alternative) | New DV (payroll) | Choose a month whose RFA is missing or not Approved yet; or save with another RFA than the month's own (or with extra RFAs) | Not filled / not saved — "has no RFA yet. Create it in Payroll Management …", "… must be Approved …" or "must be charged to its own RFA …, and to that RFA only." |
| 5a | Requesting office user (alternative) | New DV | Change Vendor or Payroll back to None | Every field the payroll filled is cleared |
| 5b | Payroll officer (alternative) | Payroll Imports | Replace the month while it has a DV | Refused — "used by Disbursement Voucher …". An import cannot be deleted from the page |
| 5c | Any user | Payroll Imports → **View DV** | Open the month's DV | The DV's view opens in Disbursement Voucher |
| 6 | (Section 8) | Disbursement Voucher | Submit and process the payroll DV as in Section 8, steps 2–7 | FOR_TREASURY; the payroll entry is posted |
| 6a | Office holding the DV (alternative) | Disbursement Voucher | Cancel the payroll DV | The month is back to Imported and can be used by a new DV |

The payroll DV's accounting entry (JEV) — debits first, credits indented below them on the printed JEV: Dr each earnings
account (e.g. Salaries and Wages, PERA) and Dr each government-share account (5-01-03-010 Retirement and Life Insurance,
-020 Pag-IBIG, -030 PhilHealth, -040 ECC); Cr each deduction account (Due to BIR, the GSIS / Pag-IBIG / PhilHealth
sub-ledgers, other payables), Cr the agency's Due to … for the government share (Due to GSIS — also ECC —, Due to Pag-IBIG,
Due to PhilHealth, Due to PFAI), Cr Accounts Payable for the net pay. The DV's Amount, deductions and net stay the
employees' (the government share is not paid to them). On the printed JEV each Due to … is one GL line with its
employee-share sub-ledgers and its "Government share" line under it.

**Payroll Amount = RFA = what the DV uses up.** Payroll Imports shows Gross Pay, Gov't Share and **Total Payroll Amount**
(gross + government share). Create RFA requests exactly that total; the payroll DV must use that RFA alone and only if
the RFA is still exactly that total (an RFA edited to another amount is refused: "the payroll RFA must be exactly the
payroll total"). The DV's This Request = gross + government share, so its Balance is 0.00 and the RFA has nothing left.
A payroll RFA can't be used by any other DV. The remittance DVs (Section 8B) need no RFA: they Dr the agency's Due to …
(employee share and government share) and Cr Accounts Payable.

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — IMPORT FORM<br/>Payroll officer — Payroll Management, File Template<br/>• Download the import form<br/>• One row per employee"]
    S1 --> S2["STEP 2 — PREVIEW<br/>Payroll officer — Payroll Imports<br/>• Month, year, file<br/>• Totals shown, nothing saved"]
    S2 --> D1{"Every column set up,<br/>file valid?"}
    D1 -->|"No"| R1["Add the missing item in Payroll Setup<br/>or fix the file"]
    R1 --> S2
    D1 -->|"Yes"| S3["STEP 3 — IMPORT<br/>Payroll officer — Payroll Imports<br/>• Month listed<br/>• Status: Imported"]
    S3 --> S4["STEP 4 — CHECK<br/>Payroll officer — Year-to-Date Report<br/>• Per month totals (loads by itself)<br/>• Export CSV: per employee"]
    S4 -.->|"year end"| A1["STEP 4B — ANNUALIZATION<br/>Payroll / Accounting — Payroll Management, Annualization<br/>• Annualize the fiscal year<br/>• Per employee: taxable income, tax due,<br/>withheld, adjustment<br/>• UNDERPAID / OVERPAID / CORRECT"]
    A1 --> A2["STEP 4C — BIR 2316<br/>Accounting — Annualization, 2316<br/>• Edit Form: employee details,<br/>previous employer, signatories<br/>• Amounts locked to the annualization"]
    S4 --> R5["STEP 5 — PAYROLL RFA<br/>Payroll officer — Payroll Imports, Create RFA<br/>• Draft RFA: imported accounts and amounts<br/>(gross + employer share)<br/>• Review, submit; FMD approves"]
    R5 --> S5["STEP 5H — PAYROLL DV<br/>Requesting office — Payroll Imports, Create DV<br/>• New DV filled from the month,<br/>its RFA selected<br/>• Save — DV DRAFT<br/>• Month: DV Created, button View DV"]
    S5 --> S6["STEP 6 — DV APPROVALS<br/>Section 8, steps 2 to 7<br/>• Entry posted at FOR_TREASURY"]
    S6 --> D2{"DV cancelled?"}
    D2 -->|"Yes"| X["Month back to Imported<br/>• A new DV can use it"]
    X --> S5
    D2 -->|"No"| END(["Go to Section 9"])
```

## 8B. Payroll deductions — remittance

**Needs:** Section 8A (an imported payroll month). The payroll DV does **not** have to exist first — the remittance DVs
are separate DVs. For the check: Section 9's set-up — blank checks registered and cash recorded for the bank (Cash
Position). **Sidebar:** Payroll → Remittance; DV Processing → Disbursement Voucher, Disbursement Preparation.
**Month status:** Pending (no agency has a DV) → In process → Remitted (every agency paid) → Confirmed (every agency
confirmed). **Agency status:** Pending → DV in process → Remitted → Confirmed. There is **no Schedule step**. Each
agency is paid through **its own remittance DV** (claimant = the agency) and needs **no RFA** — the government share is
budgeted with the payroll; the payroll DV and its RFA are only shown for reference.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Any user with access | Payroll → Remittance | Filter by year / month / status; click a month row to expand it | One row per month with its status and the hint "N employees · Payroll DV … · RFA …". Only one month is open at a time — opening another closes the first |
| 2 | Any user with access | Remittance → open month → click an agency name | Check the agency's detail | One row per agency (GSIS, BIR, PhilHealth, Pag-IBIG, Other Payables): employee share, government share, total to remit; the detail lists the items and each employee's amounts. NHA receivables show "Collected by NHA" and have no button |
| 3 | Accounting Section Chief (RC 012) | Remittance → open month → **Create DV** on an agency | The New DV opens filled for that agency only: claimant = the agency, amount = total to remit, particulars naming the payroll DV / RFA; the card reads "Belongs to payroll DV … · RFA … — no RFA needed on this DV". Vendor / PO, address, RFA and deductions are hidden. Save | DV DRAFT; the agency row shows **DV in process** with the DV no.; the month becomes **In process** |
| 3a | Non-Accounting user (alternative) | Remittance | Look for Create DV | Not shown — "Only Accounting Department staff can create remittance DVs" |
| 3b | Accounting (alternative) | Remittance | Create DV again on an agency that already has a live DV | Not offered / refused — one remittance DV per agency per month |
| 4 | (Section 8) | Disbursement Voucher | Submit; FMD; Accounting Section Chief chooses the Book → Division Manager → Department Manager | FOR_TREASURY; the entry posts — Dr the agency's "Due to …" payable (+ Dr the government-share expense) / Cr Accounts Payable |
| 4a | Office holding the DV (alternative) | Disbursement Voucher | Cancel the remittance DV | The agency goes back to **Pending** and Create DV is offered again |
| 5 | Treasury Officer (RC 014) | DV Processing → Disbursement Preparation → Prepare Check | Pick the remittance DV and the bank (the next blank check fills in) | Check PREPARED; the DV becomes RELEASED; the **payment JEV is created and posted automatically** (Dr Accounts Payable / Cr Cash in Bank); the agency row shows **Remitted** with the check no. |
| 5a | Treasury (alternative) | Prepare Check | The bank has no cash recorded | Refused — "Insufficient cash"; record it in Cash Position first |
| 6 | Treasury or Accounting | Remittance → **Confirm Receipt** on the agency | Agency receipt / confirmation no. and date | Agency **Confirmed**; when every agency is confirmed the month is Confirmed |
| 6a | Treasury or Accounting (alternative) | Remittance | Confirm before the DV is released | Refused — only a Remitted agency can be confirmed |

```mermaid
flowchart TD
    START(["Imported payroll month"]) --> S1["STEP 1 — MONTH ROW<br/>Any user — Remittance<br/>• One row per month, expand it<br/>• Payroll DV / RFA shown for reference"]
    S1 --> S2["STEP 2 — AGENCIES<br/>Any user — Remittance<br/>• Per agency: employee share,<br/>government share, total"]
    S2 --> S3["STEP 3 — REMITTANCE DV PER AGENCY<br/>Accounting (RC 012) — Create DV<br/>• Claimant = the agency, no RFA<br/>• Agency: DV in process"]
    S3 --> S4["STEP 4 — DV APPROVALS<br/>FMD → Accounting (Section 8)<br/>• FOR_TREASURY, entry posted<br/>• Dr Due to … / Cr AP"]
    S4 --> D2{"DV cancelled?"}
    D2 -->|"Yes"| X["Agency back to Pending<br/>• Create DV again"]
    X --> S3
    D2 -->|"No"| D1{"Cash recorded<br/>for the bank?"}
    D1 -->|"No"| R1["Record it in Cash Position"]
    R1 --> D1
    D1 -->|"Yes"| S5["STEP 5 — CHECK<br/>Treasury (RC 014) — Disbursement Preparation<br/>• Check prepared, DV RELEASED<br/>• Payment JEV posted automatically<br/>• Agency: Remitted"]
    S5 --> S6["STEP 6 — CONFIRM RECEIPT<br/>Treasury or Accounting — Remittance<br/>• Agency OR no. and date<br/>• Agency: Confirmed"]
    S6 --> END(["Remittance complete"])
```

## 8C. Administration Fee

**Needs:** Section 1, step 12 (an Active admin fee rate; payee vendor V-SB-005 NHA Corporate Fund) and a **released
project billing DV** — a DV RELEASED in Section 9 that draws from an RFA with project blocks and is ticked as a
**Project billing voucher** (the checkbox under Particulars on the DV form, `disbursement_vouchers.is_billing`). **Sidebar:** DV Processing → Administration Fees (the billings),
Disbursement Voucher, Disbursement Preparation (FTLA Preparation tab); Accounts Set-up → Administration Fee Rate.
**User guide with screenshots (Word, for Accounting / FMD / Treasury):** [ADMIN-FEE-PROCESS-FLOW.docx](ADMIN-FEE-PROCESS-FLOW.docx) — the whole flow from
the billing DV to the Admin Fee DV and the FTLA Request Memo, recorded on 2026-12-17 with the "E2E TEST" records (RFA 2643-87-01, billing DVs 26-12-0003 / 26-12-0004,
Admin Fee DV 26-12-0005, FTLA-2026-12-0001); updated 2026-12-21 with Step 5B (FMD's Create RFA: billing DVs 26-12-0006 / 26-12-0007, FMD budget BP-002
5-02-99-990, FMD's RFA 2643-57-01) and Step 6A on FMD's RFA (Admin Fee DV 26-12-0008), screenshots taken as fmd.sectionchief and acctg.sectionchief.
On the billing DV, pick the **RFA before the vendor**: the RFA fills in the vendor and the DV's account code (the RFA line's project account, e.g.
1-04-03-020). Picking a vendor first sets the account code to the vendor's own account (e.g. 2-01-01-010 Accounts Payable) and the RFA does not overwrite it;
the Admin Fee DV then debits Accounts Payable instead of the project account (`AdminFeeService::entryFor()` falls back to the billing's SETUP JEV debit,
which for a PO / contract DV is 2-01-01-010-01 Accounts Payable 1).
**Billing status:** Draft → For FMD Approval → Approved / Disapproved → (FMD's RFA) → In DV / In FTLA → Collected.
NHA charges an administration fee (rate × billing amount) on each released project billing; it is paid **from the
project's fund to the NHA Corporate Fund** through an **Admin Fee DV** — one DV per billing, on the **RFA FMD raises for that fee**
(since 2026-12-21: locked, and the fee **uses** that RFA's balance) — or requested from Treasury with an **FTLA Request Memo**.
An Admin Fee DV made before 2026-12-21 stays on the billing DV's RFA and does not use its balance.

**The Admin Fee DV entry** (CPA-approved; built once and saved as the DV's SETUP JEV — the New DV form, the DV view,
Accounting's step, the print and the GL posting all show this same entry), in the **billing DV's fund book**:

| Account | Debit | Credit |
|---|---|---|
| The billing DV's project cost account (e.g. 1-04-03-020 Work-in-Process Inventory) | the DV amount | |
| Each deduction's account, if any (e.g. "Other" on 4-02-02-340 Management Fees or 5-02-14-990 Assistance/Subsidies/Contribution-Others) | | the deduction |
| 2-01-01-010 Accounts Payable — SL 2-01-01-010-05 NHA Corporate Fund | | the net (amount − deductions) |

The DV amount starts at the billing's fee and can be changed; saving the DV sets the billing's fee to the DV amount
(the trust / subsidy split is kept in proportion), replacing the FMD-approved figure.

On release (Section 9) the normal payment JEV posts: Dr Accounts Payable – NHA Corporate Fund / Cr Cash in Bank. The
Management Fees income (4-02-02-340) is on this DV only if Accounting adds it as a deduction — see Section 12. The accounts and the payee are settings
(`fims.app_settings`: `admin_fee_debit_account` = BILLING, `admin_fee_credit_account` = 2-01-01-010,
`admin_fee_payee_vendor_code` = V-SB-005).

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Accounting Section Chief (RC 012) | DV Processing → Administration Fees → **Select Billing DVs** | Filter (program, released dates, search); tick one or more released billing DVs; **Add to Draft** | One **Draft** row per DV; fee = billing amount × the Active rate (shown per row with the rate); the DVs leave the Select list |
| 1a | Accounting (alternative) | Select Billing DVs | No Active rate | Refused — "There is no Active admin fee rate — set one on the Admin Fee Rates page first" |
| 1b | Accounting (alternative) | Administration Fees → **Remove** on a Draft row | Remove it | Row deleted; its DV can be picked again |
| 1c | Any user (alternative) | Administration Fees | Open the page with no billings, filter to nothing, or the list cannot be loaded | The table says **"No data available."** ("… for the selected filters"; when loading fails, the reason and "Press Refresh to try again" — no action buttons) |
| 2 | Accounting Section Chief | Administration Fees → **Submit all to FMD** | Confirm | Every Draft row → **For FMD Approval** (it can no longer be removed). "Submit all" acts on every Draft row, not only yours |
| 3 | FMD user (RC 013) | Administration Fees | **Approve** or **Disapprove** each row (Disapprove needs remarks; **Undo** until sent) | The row shows "✓ Approved / ✗ Disapproved — not yet submitted" |
| 3a | FMD (alternative) | Administration Fees → **Submit all to Accounting** | Submit while a row is undecided | Refused — "decide every row first" |
| 4 | FMD user | Administration Fees → **Submit all to Accounting** | Confirm | Rows → **Approved** / **Disapproved**; the remarks show under the status |
| 4a | Accounting (alternative) | Administration Fees → **Remove** on a Disapproved row | Remove it | Row deleted; its DV can be picked again |
| 4b | FMD user (RC 013) | Administration Fees → **Create RFA** on an Approved row (no DV, no memo, no RFA yet) | The RFA/LAA Memo Request page opens its **New RFA** form filled in: Allotment Type RFA (locked), Description "Administration fee (3%) on project billing DV …", one block on the **billing's own CBA** (e.g. CBA 2026-43-86-01, project 2026-R03-101-001-0001) with the fee spread over its budget lines like the billing's RFA (e.g. Trust Fund ₱1,800 / NG Support – GAA ₱1,200 of ₱3,000), Payee NHA Corporate Fund, no Requirements Checklist. Check the amounts against each line's CBA Available Balance; **Submit Request**. The form follows your login: the billing's CBA is preset only if your office can see it. For an FMD user the billing's CBA belongs to the region, so the form opens with one **COE Account** block already holding the fee — pick FMD's own approved COE budget line in **Account Code** (e.g. 5-02-99-990 Other Maintenance and Operating Expenses) and submit; no CBA is needed (a CBA is for a project's CO budget; a COE line is drawn directly). FMD therefore needs its own approved COE budget (Section 3, created under an FMD login). (The same happens when the billing's RFA drew from no CBA or from several.) | RFA **For Review** (requesting office = FMD); toast "Linked to the admin fee billing"; on Administration Fees the row shows **RFA «no.» · For Review** and the Create RFA action is gone |
| 4c | FMD / Budget Officer chain (Section 2) | RFA/LAA Memo Request → **Process** | Endorse / approve the RFA through the review chain | RFA **Approved**; the billing row shows **RFA «no.» · Approved**; every Accounting user (RC 012) gets the notification **"Admin fee RFA approved: «RFA no.»"** (bell icon), which opens Administration Fees |
| 4d | Accounting (alternative) | Administration Fees → **Create RFA** (any non-FMD user calling `PATCH /admin-fee/billings/{id}/rfa`) | — | The action is not shown; the API refuses — "Only FMD staff can raise the RFA of an admin fee." |
| 5 | Accounting Section Chief | Administration Fees → **Collect Admin Fee** → tick **one** billing whose **RFA (FMD)** column says Approved → **Create Admin Fee DV** | The New DV opens filled: vendor **V-SB-005 NHA Corporate Fund** (locked) with its address / TIN; particulars naming the billing DV and RFA; **Book** = the billing DV's book; section B = **one account line** (the billing's account, on **FMD's RFA, locked** — the amount is checked against its remaining balance, amount = the fee, **editable**); deductions can be added (e.g. "Other" on 4-02-02-340 / 5-02-14-990); section C = Dr the billing's account / Cr each deduction / Cr 2-01-01-010-05 = net, balanced. Save / Save & Submit | DV DRAFT (or FOR_FMD_REVIEW); the billing shows **In DV** with the DV no. and leaves the Collect list |
| 5a | Accounting (alternative) | Collect Admin Fee | Tick **two** billings → Create Admin Fee DV | Refused — "Select only one billing" (one DV per billing, on its own FMD RFA) |
| 5b | Accounting (alternative) | Disbursement Voucher | Change the amount, the RFA or the vendor / entry of an Admin Fee DV | Amount: saved if it fits FMD's RFA's remaining balance (else "cannot exceed the selected RFA(s)' remaining balance"), and the billing's fee becomes that amount; RFA: locked to FMD's RFA (the server refuses any other); vendor and entry: always saved as the Corporate Fund and the entry above (deductions included) |
| 5c | Accounting (alternative) | Collect Admin Fee | Create Admin Fee DV for a billing with no FMD RFA, or whose RFA is not Approved yet | Refused — "RFA not ready" (FMD has not created / approved the RFA for this billing yet) |
| 6 | (Section 8) | Disbursement Voucher | FMD → **Accounting Section Chief** (the entry shows Dr the billing's account / Cr AP – NHA Corporate Fund, balanced — no extra AP line) → Division Manager → Department Manager | FOR_TREASURY; the entry posts to the GL in the billing's book |
| 6a | Office holding the DV (alternative) | Disbursement Voucher | **Cancel** (or delete) the Admin Fee DV | The billing goes back to **Approved — not collected** and is offered in Collect Admin Fee again |
| 7 | Treasury Officer (RC 014) | Disbursement Preparation | Release by check (or FTLA) — Section 9 | DV RELEASED; payment JEV Dr AP – NHA Corporate Fund / Cr Cash; the billing shows **Collected** |
| 8 | Accounting Section Chief (alternative path) | Administration Fees → Collect Admin Fee → tick one or more → **Create FTLA Request Memo** | The memo opens on Disbursement Preparation → FTLA Preparation, filled: amount = total fee, Type Admin Fee Fund Transfer, FOR Treasury Department Manager, THRU Accounting Division Manager, Signatory Accounting Section Chief; type the names; **Submit to Treasury** (Section 9, step 6b) | Saved as a Draft FTLA; the ticked billings show **In FTLA** (FTLA no. · status) and leave the Collect list; **Collected** once the FTLA is COMPLETED |
| 8a | Treasury (alternative) | FTLA Preparation | **Cancel** the memo's FTLA | Its billings go back to **Approved — not collected** |
| 8b | Accounting (alternative) | Collect Admin Fee | Create an Admin Fee DV for a billing that is In FTLA (or a second memo) | Refused — "already requested … by FTLA Request Memo …" |
| 9 | Accounting Section Chief (any user who can open the page) | Administration Fees → **Export Schedule (.xlsx)** | Pick the **fund** (program › sub-program; only those with billings), the **period** (a quarter + year, or Custom months From–To), optional **Less: Admin Expenses** (hidden for now — see below), and the Prepared / Reviewed / Certified correct names and positions (remembered on that browser). A **preview** of the sheet sits beside the form and updates as you change them (zoom 100% / 75% / Fit to width; the footer shows the lines, the fee and the amount to be collected); **Download (.xlsx)** | File "Admin Fee - «fund» - «period».xlsx", laid out like BAPD's workbook: one block per month (lines or "No transactions", month total), "ADDITIONAL (FROM PRIOR PERIODS)" (billings released earlier that FMD approved in the period, or disapproved — no available fund), TOTAL DISBURSEMENTS, Less: Admin Expenses, **ADMIN FEE TO BE COLLECTED** (= fee with available fund − expenses), MC 2016-050 footnote, signatories. Nothing is saved. *Hidden for now (2026-12-14): the field and the Less: Admin Expenses row are left out, so the amount to be collected = the fee with available fund* |
| 9a | Accounting (alternative) | Export Schedule | To month before From month, or admin expenses not a number / below zero (only while the field is shown) | Refused with a message; no file |

```mermaid
flowchart TD
    START(["Released project billing DV<br/>+ Active admin fee rate"]) --> S1["STEP 1 — SELECT BILLING DVs<br/>Accounting (RC 012) — Administration Fees<br/>• Draft row per DV<br/>• Fee = billing × rate"]
    S1 --> S2["STEP 2 — SUBMIT ALL TO FMD<br/>Accounting<br/>• Draft → For FMD Approval"]
    S2 --> S3["STEP 3–4 — FMD DECISION<br/>FMD (RC 013) — Administration Fees<br/>• Approve / Disapprove each row<br/>• Submit all to Accounting"]
    S3 --> D1{"Approved?"}
    D1 -->|"No"| X1["DISAPPROVED<br/>• Accounting may Remove it<br/>• the DV can be picked again"]
    D1 -->|"Yes"| D2{"Collect how?"}
    D2 -->|"Admin Fee DV<br/>(one billing)"| S4B["STEP 4b–4c — FMD's RFA<br/>FMD — Create RFA (RFA/LAA Memo Request)<br/>• Block on the billing's CBA = the fee per budget line, payee Corporate Fund<br/>• Review chain → Approved<br/>• Linked to the billing"]
    S4B --> S5["STEP 5 — ADMIN FEE DV<br/>Accounting — Collect Admin Fee<br/>• Vendor V-SB-005 NHA Corporate Fund<br/>• One line on FMD's RFA (locked, uses its balance)<br/>• Amount = fee, editable (updates the billing)<br/>• Deductions allowed<br/>• Dr billing's account / Cr deductions / Cr AP – Corporate Fund SL (net)<br/>• Billing: In DV"]
    S5 --> S6["STEP 6 — DV CHAIN (Section 8)<br/>FMD → Accounting ×3<br/>• Same entry, balanced<br/>• FOR_TREASURY: posted in the billing's book"]
    S6 --> D3{"DV cancelled?"}
    D3 -->|"Yes"| X2["Billing back to<br/>Approved — not collected"]
    X2 --> D2
    D3 -->|"No"| S7["STEP 7 — RELEASE (Section 9)<br/>Treasury<br/>• Payment JEV Dr AP / Cr Cash<br/>• Billing: Collected"]
    D2 -->|"FTLA Request Memo<br/>(one or more)"| S8["STEP 8 — FTLA REQUEST MEMO<br/>Accounting — FTLA Preparation<br/>• Submit to Treasury: Draft FTLA<br/>• Billings: In FTLA"]
    S8 --> D4{"FTLA cancelled?"}
    D4 -->|"Yes"| X2
    D4 -->|"No"| S9["FTLA chain (Section 9, steps 6–8)<br/>Treasury<br/>• Billings: Collected when COMPLETED"]
    S7 --> END(["Admin fee collected"])
    S9 --> END
```

## 9. Check release and payment entry

**Needs:** a DV at FOR_TREASURY (Section 8). **Sidebar:** DV Processing → Disbursement Preparation (Treasury),
Disbursement Voucher and Journal Entry Voucher (Accounting); FTLA = the **FTLA Preparation** tab of Disbursement Preparation
(also the standalone page `FtlaPage`). A DV is released
**either by check (steps 1–5) or by FTLA bank transfer (steps 6–8)** — never both. **Check:** PREPARED → RELEASED → ENCASHED /
OUTSTANDING → STALE, or CANCELLED / VOIDED. **Release:** PENDING → NOTIFIED → RELEASED → ACKNOWLEDGED, or UNCLAIMED.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Treasury Officer (RC 014) | DV Processing → Disbursement Preparation | Prepare the check for the DV: bank account, check number | Check PREPARED; the DV becomes RELEASED; the **payment JEV is created and POSTED automatically** (Dr Accounts Payable / Cr Cash in Bank; the Cash line uses the bank's Cash SL account when one is tagged) — there is no separate Prepare Payment JEV step |
| 1a | Treasury Officer (alternative) | Prepare Check | The bank's Cash account is not tagged | Refused — "no Cash account mapped". Tag it in Bank Management → Tag Account Code: pick the Cash in Bank GL account (e.g. 1-01-02-020) and, if used, its SL in the GL / SL picker |
| 2 | Treasury Officer | Disbursement Preparation → releases | Create the release and notify the payee | Release PENDING → NOTIFIED (email sent) |
| 3 | Treasury Officer | Disbursement Preparation → releases | Release the check to the payee; record the acknowledgment | RELEASED → ACKNOWLEDGED |
| 3a | Treasury Officer (alternative) | releases | Mark it unclaimed | UNCLAIMED; the check becomes STALE |
| 4 | Any user | DV Processing → Journal Entry Voucher | Find the DV's payment JEV; **View** (opens the print preview) | Payment JEV POSTED; the print shows the journal (CKDJ) |
| 5 | Any user | Ledgers → Journals (CKDJ tab) | Find the check | Check listed in the Check Disbursements Journal |
| 6 | Treasury Officer (RC 014) | FTLA → Register | Bank-transfer release instead of a check: from / to bank accounts, and the DV no. on each debit row (only FOR_TREASURY DVs not already on a check or another FTLA are offered) | FTLA DRAFT |
| 6a | Treasury Officer (alternative) | FTLA / Prepare Check | Use a DV already on an FTLA for a check, or the reverse | Not offered / refused — one release per DV |
| 6b | Accounting (RC 012) or a regional office | Disbursement Preparation → FTLA Preparation → **FTLA Request** (or Administration Fee → Collect Admin Fee → Create FTLA Request Memo) | Fill the memo to Treasury: Type (Accounting defaults to Admin Fee Fund Transfer, others to Regional Fund Transfer), FOR name / title (required), Particulars (required), Amount, Credit Account, RFA Number (search; only RFAs with a balance), signatory; **Submit to Treasury** (confirm) | Saved as a **DRAFT FTLA** in the FTLA list with that Type; the memo is locked at once (read-only, print only). Treasury opens the Draft FTLA with Edit, adds the debit account and DVs, and continues with steps 6–8 |
| 6c | Any user (negative) | FTLA Request | Submit to Treasury with FOR — Name, FOR — Title or Particulars blank, or amount 0 | Refused — "… is required." / "Amount must be greater than zero." |
| 6d | Accounting (RC 012) | DV Processing → Administration Fees → Collect Admin Fee → **Create FTLA Request Memo** (Section 8C, step 8) | The memo opens here filled for the ticked admin fee billings (amount, Type Admin Fee Fund Transfer, titles); type the names; **Submit to Treasury** | The billings show **In FTLA** on Administration Fees and leave Collect Admin Fee; **Collected** once this FTLA is COMPLETED; cancelling the FTLA frees them |
| 7 | Treasury | FTLA | Move it through For RM Approval → For Review → For Approval → Approved → Transmitted to Bank → Validated (bank confirmed) | Status Validated |
| 8 | Treasury | FTLA | Submit to Accounting | **One combined payment JEV posted** for every DV on the FTLA (Dr Accounts Payable per DV / Cr Cash); every listed DV becomes RELEASED; the JEV print shows **ADADJ** |
| 8a | Treasury | FTLA (Settlement to Main Depository — fund sweeping) | Submit to Accounting | **Settlement JEV posted** (Dr the Main Depository bank, Cr each swept bank — each bank's own Cash SL when tagged, else its GL); no DV is involved |

```mermaid
flowchart TD
    START(["DV at FOR_TREASURY"]) --> S1["STEP 1 — PREPARE THE CHECK<br/>Treasury (RC 014) — Disbursement Preparation<br/>• Bank account and check number<br/>• Check: PREPARED<br/>• DV: RELEASED<br/>• Payment JEV created and POSTED automatically"]
    S1 --> S2["STEP 2 — NOTIFY THE PAYEE<br/>Treasury — Disbursement Preparation<br/>• Release: PENDING → NOTIFIED (email)"]
    S2 --> D1{"Check claimed?"}
    D1 -->|"No — Unclaimed"| U["UNCLAIMED<br/>• Check becomes STALE<br/>• Cancel / replace if needed"]
    D1 -->|"Yes"| S3["STEP 3 — RELEASE<br/>Treasury — Disbursement Preparation<br/>• RELEASED → ACKNOWLEDGED"]
    S1 --> S4["STEP 4 — PAYMENT JEV (automatic)<br/>Any user — Journal Entry Voucher<br/>• Dr Accounts Payable / Cr Cash in Bank<br/>• Status: POSTED, print shows CKDJ"]
    S4 --> S5["STEP 5 — JOURNALS<br/>Any user — Ledgers, Journals<br/>• Check listed in the CKDJ journal"]
    S3 --> END(["Payment completed — go to Section 10"])
    S5 --> END
    START -.->|"or by bank transfer"| F1["STEP 6 — FTLA<br/>Treasury — FTLA, Register<br/>• FOR_TREASURY DVs on the debit rows<br/>• One release per DV (no check)"]
    F1 --> F2["STEP 7 — FTLA APPROVALS<br/>Treasury<br/>• RM approval → review → approval<br/>• Transmitted → Validated by the bank"]
    F2 --> F3["STEP 8 — SUBMIT TO ACCOUNTING<br/>Treasury — FTLA<br/>• One payment JEV for all its DVs, POSTED<br/>• Every DV: RELEASED<br/>• JEV print: ADADJ"]
    F3 --> END
    F2 -.->|"fund sweeping"| F4["STEP 8A — SETTLEMENT TO MAIN DEPOSITORY<br/>Treasury — FTLA, Submit to Accounting<br/>• Settlement JEV POSTED<br/>• Dr Main Depository / Cr swept banks"]
    F4 --> END
```

## 10. Adjusting entries (Journal Entry Voucher)

**Needs:** Section 1 (accounts and books). **Sidebar:** DV Processing → Journal Entry Voucher (**+ Add JEV**). For
entries without a DV: accruals, depreciation, prepayments, closing. **Statuses:** DRAFT, FOR_SECTION_CHIEF,
FOR_DIVISION_MANAGER, FOR_DEPARTMENT_MANAGER, POSTED. Only Accounting can move it; there is no return step.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Accounting Section Chief (RC 012) | DV Processing → Journal Entry Voucher → + Add JEV | Book, fiscal year, date, classification, particulars, attachments; debit / credit lines (accounts, SL accounts, responsibility centers); save | Status DRAFT |
| 1a | Accounting Section Chief (alternative) | + Add JEV | Save with debits ≠ credits or fewer than 2 lines | Not saved — "Debits and credits must balance" |
| 2 | Accounting Section Chief | Journal Entry Voucher | Move forward | Status FOR_SECTION_CHIEF → FOR_DIVISION_MANAGER |
| 3 | Accounting Division Manager | Journal Entry Voucher | Move forward | Status FOR_DEPARTMENT_MANAGER |
| 4 | Accounting Department Manager | Journal Entry Voucher | Post | Status POSTED |
| 5 | Any user | Journal Entry Voucher → **View** | Opens the JEV in the print preview (there is no separate Print item); print it | Printed JEV matches the entry. The journal box is blank for a General Journal entry ("GJ" is only the list category); payment JEVs show CKDJ (check) or ADADJ (ADA / FTLA) |
| 6 | Accounting Section Chief | Registry → Collections and Deposits → a report → **Journalize** (Collection or Deposit leg) | Check the pre-filled lines; submit | A DRAFT JEV is created for that leg (each leg only once) and follows steps 2–4 |

```mermaid
flowchart TD
    START(["Start"]) --> S1["STEP 1 — CREATE THE JEV<br/>Accounting (RC 012) — Journal Entry Voucher<br/>• Book, fiscal year, date, classification<br/>• Particulars and attachments<br/>• Debit / credit lines<br/>• Status: DRAFT"]
    S1 --> D1{"Debits = credits,<br/>2 or more lines?"}
    D1 -->|"No"| R1["Fix the entry"]
    R1 --> S1
    D1 -->|"Yes"| S2["STEP 2 — SECTION CHIEF<br/>Accounting Section Chief<br/>• Status: FOR_SECTION_CHIEF"]
    S2 --> S3["STEP 3 — DIVISION MANAGER<br/>Accounting Division Manager<br/>• Status: FOR_DIVISION_MANAGER"]
    S3 --> S4["STEP 4 — DEPARTMENT MANAGER<br/>Accounting Department Manager<br/>• Status: FOR_DEPARTMENT_MANAGER"]
    S4 --> S5["STEP 5 — POSTED<br/>• Status: POSTED<br/>• Posted to the General Ledger<br/>• Print the JEV"]
    S5 --> END(["Adjustment recorded — go to Section 11"])
```

## 11. Verification — ledgers and monitoring

**Needs:** Sections 3 to 10. **Sidebar:** Ledgers, Monitoring. Read-only pages: check that every posted entry and
every approved amount from the earlier sections shows up correctly.

| Step | Log in as | Where (sidebar → page) | Do this | Expected result |
|---|---|---|---|---|
| 1 | Any user | Ledgers → General Ledger | Pick an account used in Sections 8–10 and the fiscal year | Every posted entry listed with its JEV / DV, debit, credit and running balance — an SL account's postings are included in its GL account (SL code shown on the line); click the GL code for each SL's own postings. Pick the account in the Account search; the header **Print ▾**: under **General Ledger** it lists only the book and fiscal year sheets that have data for that account (e.g. "Main Office — FY 2026") — click one to print it, no filters needed; under **Subsidiary Ledger** it lists the sheets where an SL under the account has data, and prints one SUBSIDIARY LEDGER sheet per SL (bank + account no. for a bank account's SL; Date · Particulars · Folio · JEV# · Debits · Credits · Balance; Beginning and Ending balance). General Ledger (pick one Book and one Fiscal Year) gives the **NHA Form No. 11** sheet: Fund = the book, Jan 1 Beginning Balance (the book's Opening Balance), per month one line per journal (CKDJ Disbursements, CRDJ Collections and Deposits, ADADJ Advice to Debit Account Disb., GJ Various Adjustments), the Closing Entry, and the Dec 31 Ending Balance — which agrees with the Trial Balance |
| 2 | Any user | Ledgers → General Ledger → click the GL code | Find the SL (bottom-level) account used | Its postings and running balance in the SL popup; the popup's **Print SL** prints the same SUBSIDIARY LEDGER sheets. The Subsidiary Ledger page is no longer in the sidebar (it still opens at `SubsidiaryLedgerPage`) |
| 3 | Any user | Ledgers → Journals | Open the GJ and CKDJ tabs | GJ: posted journal entries; CKDJ: the checks from Section 9 |
| 4 | Any user | Ledgers → Trial Balance | Pick the fiscal year and book | Total debits = total credits; the figures include the year's Opening Balances |
| 4a | Any user | Reports → Trial Balance, Balance Sheet, Income Statement, Statement of Changes in Net Assets / Equity, Cash Flow | Pick the fiscal year / book; **Print** or **Export to Excel** (header buttons) | The statements agree with the Trial Balance; the print and the Excel file show the same figures |
| 5 | Any user | Monitoring → COB Monitoring | Open the office and fiscal year from Section 3 | Approved, Revision, CBA, RFA, LAA, Available and Remaining agree with Sections 3–6; PDF and Excel reports download |
| 6 | Any user | Monitoring → **Project Costing** | Pick the fiscal year (and a program / region, or search a project); expand Program › Sub-Program › Region › Project; click a project | Per project: Approved Budget (Section 3), RFA / LAA (Section 6), Disbursed — Released / In Process (Sections 8–9; a DV over several projects is split between them; Admin Fee DVs not counted), JEV / GL Cost (posted cost accounts, Sections 8–10), % Accomplishment (latest IAR Infrastructure statement, Section 7B). Each level totals its projects. The project window has tabs RFA / LAA, DV Billings, JEVs (click for the lines) and Accomplishment, each paginated (10 per page; Accomplishment 5) |
| 7 | Any user | **Project Subsidiary Ledger** | Pick the fiscal year (and book, program, region, Accounts = all / cost accounts only, or search a project); expand Program › Sub-Program › Region › Project › Account; click an account; Print ▾ Per Project / Per Program → Print or Excel | Per project and account: Beginning Balance (the project's earlier years), the year's posted lines — the project's DV setup and payment JEVs (split by the project's share when a DV covers several projects; Admin Fee DVs not counted) and the infrastructure JEVs carrying the project (Section 7) — and the Ending Balance; Accounts Payable nets to zero once the DV is paid. Standalone JEVs with no project are not listed. The print is the NHA SUBSIDIARY LEDGER sheet, one per project (or per program) |

```mermaid
flowchart TD
    DV["Section 8 — DV at FOR_TREASURY<br/>(journal entry posted)"] --> GL["STEP 1 — GENERAL LEDGER<br/>Any user — Ledgers, General Ledger<br/>• Postings per account, running balance<br/>• Print: NHA Form No. 11 (one book, one year)"]
    PAY["Section 9 — Payment JEV POSTED"] --> GL
    ADJ["Section 10 — Adjusting JEV POSTED"] --> GL
    GL --> SL["STEP 2 — SUBSIDIARY LEDGERS<br/>Any user — General Ledger, click the GL code<br/>• Postings per SL account (popup)<br/>• Popup: Print SL"]
    SL --> JR["STEP 3 — JOURNALS<br/>Any user — Ledgers, Journals<br/>• General Journal (GJ)<br/>• Check Disbursements Journal (CKDJ)"]
    JR --> TB["STEP 4 — TRIAL BALANCE<br/>Any user — Ledgers, Trial Balance<br/>• Total debits = total credits"]
    COB["Sections 3 to 6 — approved COB,<br/>CBA, RFA / LAA"] --> MON["STEP 5 — COB MONITORING<br/>Any user — Monitoring, COB Monitoring<br/>• Approved, revised, CBA, RFA, LAA,<br/>available and remaining per line<br/>• PDF / Excel report"]
    TB --> FS["STEP 4A — FINANCIAL STATEMENTS<br/>Any user — Reports<br/>• Balance Sheet, Income Statement,<br/>Changes in Equity, Cash Flow<br/>• Print / Export to Excel"]
    FS --> END(["Verification complete"])
    MON --> FMRS["STEP 5A — FMR<br/>Any user — Reports, FMR<br/>• Seven reports from the approved COB<br/>• Preview, print, PDF / Excel"]
    FMRS --> END
    MON --> PCS["STEP 6 — PROJECT COSTING<br/>Any user — Monitoring, Project Costing<br/>• Program › Sub-Program › Region › Project<br/>• Budget, RFA / LAA, DVs, GL cost<br/>• % Accomplishment"]
    PCS --> END
    MON --> PSL["STEP 7 — PROJECT SUBSIDIARY LEDGER<br/>Any user<br/>• posted lines per project, by account<br/>• beginning / ending balance<br/>• Print / Excel per project or program"]
    PSL --> END
```

## 12. Not built yet and known limitations

**Sidebar items that open an empty page** (no process to test yet):

| Sidebar group | Menu item |
|---|---|
| DV Processing | Liquidation Voucher, Remittance List (Deductions) |
| Registry/NCA | Accountable Forms Registry |
| Inventory | Construction In Progress, Property and Equipment for Distribution, Merchandise Inventory, Fixed Assets |
| Fund Sourcing | Pricing (the request form and API exist; the page is empty) |

**Known limitations — expected behaviour today, not test failures:**

- **CFA** (Certified Funds Available) cannot be created: both memo request pages offer only CBA or RFA / LAA.
- **ADA and Cash Receipts journals** (Journals → ADADJ, CRDJ): an FTLA covering several DVs posts one payment JEV with
  no single DV, so it may not resolve in the ADADJ tab; Collections JEVs (Section 10, step 6) are ordinary journal
  entries — their print shows no CRDJ journal line yet.
- **Fund Sourcing Dashboard** — the Fund Transfer / Borrowing card shows sample data.
- **COB Monitoring** — the Approved Amount is also the live balance, so Revised and Available can count a CBA or a
  revision twice; confirm the figures by hand (see `system_docs/ERD/README.md`, Known gaps).
- **Journals CKDJ** can list a check twice once its Payment JEV exists.
- **Journal Entry Vouchers** have no return step; a **rejected DV** can only be cancelled.
- **RFA / LAA print, several CBAs**: printing is back on (no longer paused); an RFA / LAA that draws from several
  CBAs prints the summed amounts, with only the first block's project on an RFA (none on an LAA) — a per-project
  layout is still to be agreed with the budget team.
- **DV print**: the form's Accounting Entries hold up to 18 lines plus the TOTAL row (past 10 the grid is
  redrawn with smaller rows); a DV with more than 18 lines prints "SEE ATTACHED" on the last row and lists every
  line on the attachment page. FPA and
  OBJECT CODE are not filled yet.
- **DV / JEV print signatories** (prepared / reviewed / approved by) are not filled in yet.
- **Administration Fee — Corporate Fund side** (Section 8C): the Admin Fee DV records only the project side (Dr the
  billing's account / Cr any deductions / Cr Accounts Payable – NHA Corporate Fund, then the payment). An "Other"
  deduction on 4-02-02-340 only credits it on the DV. The **receipt entry in the NHA
  Corporate Fund's books** (Dr Cash / Cr 4-02-02-340 Management Fees) is **not built** — record it by hand
  (Journal Entry Voucher, Section 10) until it is. The Administration Fees dashboard / report per year, program,
  region and project (Accounting SRS §2.1.2.7) is not built either. Changing the Admin Fee DV amount overwrites the
  billing's FMD-approved fee (no history of the original figure is kept). V-SB-005 NHA Corporate Fund has no TIN on file —
  the Admin Fee DV's TIN stays blank until it is added in Vendors.
- **Administration Fee via FTLA memo**: a billing shows **Collected** only once its memo's FTLA is COMPLETED; an FTLA
  that pays no DV cannot pass Submit to Accounting, so the transfer itself still goes through an Admin Fee DV.
- **Remittance List (Deductions)** report for the agencies is not built; the Remittance page and the YTD CSV are the
  current sources.
- **Payroll DV deductions** show as one "Other" line until the payroll deduction types are seeded
  (`04 - seed_data/08`); the accounting entry is right either way.
- Pages that work but are **not in the sidebar**: Purchase Orders, FTLA, Subsidiary Ledger (its postings and print
  are covered by the General Ledger's SL popup).
- **Subsidiary Ledger print:** a bank account shows on its SL sheet only once the bank account is linked to its own SL
  account (Bank Management → GL / SL picker); the TOP SHEET schedule (every SL with its balance) is not built.
  **Collections** print as CRDJ on the GL sheet only once journalized from Collections.
