# Entity-Relationship Diagrams — FIMS NHA (by sidebar module)

> **Status:** rewritten 2026-11-17, last updated 2026-12-10 (Administration Fees: Export Schedule (.xlsx), no schema change; Sidebar index rebuilt from `views/menu.php` with a sidebar diagram; Project Costing: the project window's tabs are paginated; 2026-12-03: new Project Subsidiary Ledger page; 2026-12-02: new Project Costing page under Monitoring; Admin Fee: FTLA memo link `fund_transfer_id`, memo columns on `fund_transfers`, Admin Fee DV amount / deductions update the billing fee; 2026-11-25: payroll Tax Annualization + `payroll_items.tax_treatment`, BIR 2307 / 2316,
> FTLA settlement JEV and its status lookup, financial statements Print / Excel; earlier: DV ↔ SARO link and PO→IAR check,
> `fund_tracking.dv_id` / `bank_account_id`, Bank Reconciliation adjusting JEV) against the code in `app/` and the effective database structure in
> `_assets/sql/` (base tables **plus every alter** in `03 - alter_table`, `03 - alter` and `02 - alter_table`).
> Organized the way users see the system: **one section per sidebar group and menu item** (`views/menu.php`),
> each listing the page, routes and services behind it, the tables it writes and reads, its status workflow,
> and an ER diagram of its own tables. Tables shared by many modules are described once, in
> [Shared reference tables](#shared-reference-tables) and [Platform & cross-cutting tables](#platform--cross-cutting-tables).
> The previous version (organized by schema, last updated 2026-11-16) is in git history.

## Scope

| Schema | Tables | Notes |
|---|---|---|
| `fims` | **62** tables + 3 views (`v_journals`, `v_trial_balance`, `v_journal_entry_vouchers`) | 68 tables are created by the SQL, 10 are later dropped (`sl_masters`, `sl_details`, the 4 old check-release tables, `iar_module`, `po_delivery_receipt`, `po_delivery_receipt_entry`; `property_records`' DROP is commented out, so it stays) |
| `uac` | **30** tables + 1 view (`aggregated_audit_logs`) + 1 function (`generate_next_id`) | 24 in the base dump `00 - uac/01 - table/01 - uac_structure_data.sql`, 6 added later. The base dump declares **no foreign keys**; after the alters only 6 real FKs exist (see [Platform](#platform--cross-cutting-tables)) |
| `fmd`, `workflow` | 0 | Schemas exist (`00 - public`), nothing is created in them — but `fmd.supplemental_fund_details` is **read by code without any DDL** (see [Known gaps](#known-gaps--open-questions)) |

## How to read the diagrams

- Each module's diagram shows only **its own core tables** and their relationships, with the **key columns**
  (PK, FKs, status, amounts, business columns) — not every column. Lookups owned by another module appear only
  as an edge.
- Cardinality: `||--o{` one-to-many (optional), `||--|{` one-to-many (at least one).
- **`soft:`** in a relationship label = the column holds the other table's key but there is **no FK constraint**
  (checked only by the service, or not at all). `cross-schema:` = a link between `uac` and `fims`.
- "Tables written / read" come from the services' SQL (`app/services/*.php`), not from the page.
- Status: **Built** (page + API + tables), **Partial**, **Empty placeholder** (the page file is 0 bytes — the
  menu item opens a blank page), **PHPMaker-generated**.

## Sidebar index

The sidebar as `views/menu.php` builds it (menu labels from `lang/FIMS.en-US.xml`), checked 2026-12-10. Every page is listed under
its group, in menu order. **(empty)** = the page file in `app/pages/` is 0 bytes, so the menu item opens a blank page.
Which items a user actually sees depends on their user level (`AllowListMenu`).

```mermaid
flowchart LR
    SB(["FIMS sidebar"])
    SB --> D["<b>Dashboard</b>"]
    SB --> COB["<b>COB Preparation</b><br/>• Budget Proposal<br/>• Budget Amendment"]
    SB --> BP["<b>Budget Process</b><br/>• Allocation (CBA)<br/>• Allotment (RFA/LAA)"]
    SB --> DV["<b>DV Processing</b><br/>• Disbursement Voucher<br/>• Remittance List (Deductions)<br/>• Liquidation Voucher (empty)<br/>• Journal Entry Voucher<br/>• Disbursement Preparation<br/>• Administration Fees"]
    SB --> PPE["<b>Property, Plant and Equipment</b><br/>• Certificate of Accomplishment<br/>• Construction In Progress<br/>• Fixed Assets<br/>• Investment Property<br/>• Property Record<br/>• Asset Disposal"]
    SB --> INV["<b>Inventory</b><br/>• Deliveries<br/>• Work-In-Process<br/>• Merchandise Inventory<br/>• Property and equipment for Distribution<br/>• Supplies & Materials (empty)"]
    SB --> MON["<b>Monitoring</b><br/>• COB Monitoring<br/>• RFA / LAA Monitoring<br/>• Cash Position<br/>• Project Costing<br/>• Fund Utilization Monitoring<br/>• Expense Processing<br/>• OR/SI Registry"]
    SB --> TRX["<b>Transactions</b><br/>• Fund Sweeping<br/>• Collections and Deposits<br/>• Cross Access and Reversion"]
    SB --> FM["<b>Fund Management</b><br/>• Check Registry<br/>• Pricing<br/>• Funding Registry<br/>• Petty Cash Fund<br/>• Fund Adjustment and Realignment"]
    SB --> PAY["<b>Payroll</b><br/>• Payroll Management<br/>• Remittance"]
    SB --> REP["<b>Reports</b><br/>• FMR · Trial Balance<br/>• Balance Sheet · Income Statement<br/>• Changes in Net Assets/Equity · Cash Flow<br/>• Bank Reconciliation<br/>• Budget Utilization Report<br/>• SOA Generator (For Testing)<br/>• Financial Schedules · Treasury Reports<br/>• FAR 1 · FAR 1-A · FAR 3 · FAR 4 · FAR 5<br/>• COB · Status of Fund"]
    SB --> LED["<b>Ledgers</b><br/>• General / Subsidiary Ledger<br/>• Journals<br/>• Ledger Per Project"]
    SB --> SET["<b>Accounts Set-up</b><br/>• Program / Sub Program<br/>• Chart of Accounts<br/>• Responsibility Center<br/>• Bank Accounts · Vendors<br/>• Accountable Officer<br/>• Payroll Setup · Fidelity Bond<br/>• Opening Balance · Closing Balance<br/>• Administration Fee Rate<br/>• Funding Agency"]
    SB --> ADM["<b>Administration</b><br/>• Position Management<br/>• User Access Management<br/>• User Level Management<br/>• Department Management<br/>• Change Password"]
    SB -.->|"group 330 not defined — not shown"| FS["<b>Fund Sourcing</b> (hidden)<br/>• Fund Sourcing Dashboard<br/>• Supplemental Funds"]

    classDef root fill:#000E3E,stroke:#000E3E,color:#fff
    classDef grp fill:#EEF3FF,stroke:#0035A9,color:#000E3E
    classDef hidden fill:#F4F7FA,stroke:#A9AAB8,color:#62657E,stroke-dasharray:4 3
    class SB root
    class D,COB,BP,DV,PPE,INV,MON,TRX,FM,PAY,REP,LED,SET,ADM grp
    class FS hidden
```

| Sidebar group | Menu item | Page (`app/pages/`) | Status |
|---|---|---|---|
| — (top level) | [Dashboard](#dashboard) | `main-dashboard.php` | Built |
| COB Preparation | [Budget Proposal](#budget-proposal) (page `BudgetReqPage`; offices and FMD) | `budget-req-page.php` | Built |
| COB Preparation | [Budget Amendment](#budget-revision) | `budget-revision-page.php` | Built |
| Budget Process | [Allocation (CBA)](#request-for-allocation-cba) | `cba-memo-request-page.php` → `memo-req-page.php` | Built |
| Budget Process | [Allotment (RFA/LAA)](#request-for-allocation-rfalaa) | `rfa-laa-memo-request-page.php` → `memo-req-page.php` | Built |
| DV Processing | [Disbursement Voucher](#disbursement-voucher) | `voucher.php` (+ `voucher/form.php`, `voucher/readone.php`) | Built |
| DV Processing | [Remittance List (Deductions)](#remittance-list-deductions) | `remittance-list-page.php` | Built — withheld deductions per voucher, a month filter, a monthly remittance summary and one "Create DV" that pays BIR every tax of the month |
| DV Processing | [Liquidation Voucher](#liquidation-voucher) | `liquidation-voucher-page.php` | **Empty placeholder** (0-byte page) |
| DV Processing | [Journal Entry Voucher](#journal-entry-voucher) | `journal-entry-voucher.php` | Built |
| DV Processing | [Disbursement Preparation](#disbursement-preparation) | `check-disbursement-voucher-page.php` (Check Preparation + FTLA Preparation tabs, the latter `ftla-page.php`) | Built, with stubs |
| DV Processing | Administration Fees | `admin-fee-page.php` | Built — see the Developer Guide §8.12 and Process Flow §8C; header button **Export Schedule (.xlsx)** (Administration Fee Schedule per fund and period, read-only; live preview beside the form) |
| Property, Plant and Equipment | Certificate of Accomplishment | `certificate-of-accomplishment-page.php` | Built |
| Property, Plant and Equipment | Construction In Progress | `construction-in-progress-page.php` | Built |
| Property, Plant and Equipment | Fixed Assets | `fixed-assets-page.php` | Built |
| Property, Plant and Equipment | Investment Property | `investment-property-page.php` | Built |
| Property, Plant and Equipment | [Property Record](#property-records) | `property-record-page.php` | Built |
| Property, Plant and Equipment | Asset Disposal | `asset-disposal-page.php` | Built |
| Inventory | [Deliveries](#iar-module) (the IAR Module, page `IarModule`) | `iar-module.php` | Partial |
| Inventory | Work-In-Process | `work-in-process-page.php` | Built |
| Inventory | Merchandise Inventory | `merchandise-inventory-page.php` | Built |
| Inventory | Property and equipment for Distribution | `property-and-equipment-for-distribution-page.php` | Built |
| Inventory | Supplies & Materials | `supplies-and-materials-page.php` | **Empty placeholder** (0-byte page) |
| Monitoring | [COB Monitoring](#cob-monitoring) | `cob-page.php` | Built |
| Monitoring | [RFA / LAA Monitoring](#rfa--laa-monitoring) | `rfa-laa-monitoring-page.php` | Built |
| Monitoring | [Cash Position](#cash-position-and-ftla) | `cash-position-page.php` | Built |
| Monitoring | [Project Costing](#project-costing) | `project-costing-page.php` | Built (read-only) |
| Monitoring | Fund Utilization Monitoring | `fund-utilization-monitoring-page.php` | Built — see `system_docs/modules/FUND-UTILIZATION.md` |
| Monitoring | [Expense Processing](#expense-processing) | `expense-processing-page.php` | Built |
| Monitoring | OR/SI Registry | `or-si-registry-page.php` | Built |
| Transactions | Fund Sweeping | `fund-sweeping-page.php` | Built — unswept deposit balances per bank account and the sweep cut-off settings (`BankManagementService` fund-sweep methods, `fims.app_settings`) |
| Transactions | Collections and Deposits | `collections-page.php` | Built — reports can be journalized (see [Known gaps](#known-gaps--open-questions)); `GET /collections/undeposited-summary?rc_id=` gives an office's collected / deposited / undeposited totals; each report names its **Collecting Officer** (`collection_reports.collecting_officer_id`), whose own GL / SL tag is used on the JEV line; deposit slips can be attached (`collection_report_deposits` slip url) |
| Transactions | Cross Access and Reversion | `cross-access-and-reversion-page.php` | Built — needs `fims.cross_access_requests` (`01 - table/61`) and alters `02 - alter_table/90`–`91` |
| Fund Management | [Check Registry](#check-registry) | `check-registry-page.php` | Built |
| Fund Management | [Pricing](#pricing) | `pricing-page.php` | Built |
| Fund Management | Funding Registry | `fund-registry-page.php` | Built |
| Fund Management | Petty Cash Fund | `pcf-page.php` | Built |
| Fund Management | Fund Adjustment and Realignment | `fund_adjustment_and_realignment_page.php` | Built |
| Payroll | [Payroll Management](#payroll-management) | `payroll-page.php` | Built (import only) |
| Payroll | [Remittance](#remittance) | `remittance-page.php` | Built |
| Reports | [FMR](#fmr) | `fmr-page.php` | Built (the page now has content; the FMR section below predates it) |
| Reports | [Trial Balance](#trial-balance) | `trial-balance-page.php` | Built (read-only) |
| Reports | Balance Sheet, Income Statement, Changes in Net Assets/Equity, Cash Flow | `balance-sheet-page.php`, `income-statement-page.php`, `statement-of-changes-page.php`, `cash-flow-page.php` | Built — each has **Print** and **Export to Excel** header buttons (also the Trial Balance) |
| Reports | Bank Reconciliation | `bank-reconciliation-page.php` | Built |
| Reports | Budget Utilization Report | `bur-page.php` | Built |
| Reports | SOA Generator (For Testing) | `soa-generator-page.php` | Built — labelled "For Testing" in the menu |
| Reports | Financial Schedules | `financial-schedules-page.php` | Built |
| Reports | Treasury Reports | `treasury-reports-page.php` | Built |
| Reports | FAR 1, FAR 1-A, FAR 3, FAR 4, FAR 5 | `far1-reports-page.php`, `far1a-reports-page.php`, `far3-reports-page.php`, `far4-reports-page.php`, `far5-reports-page.php` | Built — columns in [FAR-COLUMNS.md](FAR-COLUMNS.md) |
| Reports | COB | `cob-report.php` | Built |
| Reports | Status of Fund | `status-of-fund-page.php` | Built — see `system_docs/modules/STATUS-OF-FUNDS.md` |
| Ledgers | [General / Subsidiary Ledger](#general-ledger) | `general-ledger-page.php` | Built — SL postings roll up; click a GL code for its SLs (the old [Subsidiary Ledger](#subsidiary-ledger) page is no longer in the menu) |
| Ledgers | [Journals](#journals) | `journals-page.php` | Built (read-only) |
| Ledgers | [Ledger Per Project](#project-subsidiary-ledger) | `project-ledger-page.php` | Built (read-only) — documented below as the Project Subsidiary Ledger |
| Accounts Set-up | [Program / Sub Program](#program) | `program-page.php` | Built |
| Accounts Set-up | [Chart of Accounts](#chart-of-accounts) | `chart-of-accounts-page.php` | Built |
| Accounts Set-up | [Responsibility Center](#responsibility-center) (menu text spells it "Responsibilty") | `responsibility-center-page.php` | Built |
| Accounts Set-up | [Bank Accounts](#banks-accounts) | `bank-management-page.php` | Built |
| Accounts Set-up | [Vendors](#vendors) | `vendors-page.php` | Built |
| Accounts Set-up | [Accountable Officer](#accountable-officer) | `accountable-officer-page.php` | Built — also a **Collecting Officers** tab (`fims.collecting_officers`, `app/routes/collecting_officer.php`: `/collecting-officers/all\|list\|read/{id}\|add\|update/{id}`) |
| Accounts Set-up | [Payroll Setup](#payroll-setup) | `payroll-setup-page.php` | Built |
| Accounts Set-up | [Fidelity Bond](#fidelity-bond) | `fidelity-bond-page.php` | Built |
| Accounts Set-up | Opening Balance, Closing Balance | `opening-balance-page.php`, `closing-balance-page.php` | Built |
| Accounts Set-up | Administration Fee Rate | `admin-fee-rates-page.php` | Built |
| Accounts Set-up | Funding Agency | `funding_agency_page.php` | Built |
| Administration | [Position Management](#position-management) | `position-management.php` | Built |
| Administration | [User Access Management](#user-access-management) | `user-access.php` | Built |
| Administration | [User Level Management](#user-level-management) | `security-management.php` | Built |
| Administration | [Department Management](#department-management) | `department-management.php` | Built |
| Administration | [Change Password](#change-password) | `change-pass.php` | Built |
| *Fund Sourcing (hidden)* | [Fund Sourcing Dashboard](#fund-sourcing-dashboard) | `fund-sourcing-dashboard-page.php` | Partial — **not shown**: its parent group 330 is not defined in `views/menu.php` |
| *Fund Sourcing (hidden)* | [Supplemental Funds](#supplemental-funds) | `supplemental-funds-page.php` | Built — **not shown**, same reason |

**Status** for items without their own section below comes from the page file only (it has content, or it is 0 bytes).

**No menu item any more** (their sections below are kept for the tables): [SARO Registry](#saro-registry),
[Accountable Forms Registry](#accountable-forms-registry), [Trust Funds](#trust-funds), [Subsidiary Ledger](#subsidiary-ledger),
[Notification reads](#notification-reads). The section headings below still follow the earlier grouping (Registry/NCA, Fund Sourcing);
the sidebar groups are the ones in the diagram and table above.

## Dashboard & notifications

### Dashboard

- **Status:** Built — `views/MainDashboard.php` includes `app/pages/main-dashboard.php`, which runs its SQL inline (no route/service); it is a UAC/user-activity dashboard, not a budget one.
- **Code:** page `app/pages/main-dashboard.php` (inline `ExecuteScalar` / `ExecuteRowsAssociative` on connection "DB", unqualified table names, lines ~19-235). No API route, no service. Also calls external `ipapi.co` + `api.open-meteo.com` (weather widget) from JS.
- **Tables written:** none. **Tables read:** `uac.users`, `uac.systems`, `uac.user_levels`, `uac.user_level_assignments`, `uac.aggregated_audit_logs` (VIEW over `uac.audit_logs`, `_assets/sql/00 - uac/03 - views/01 - aggregated_audit_logs.sql`).
- **Status workflow:** none.

```mermaid
erDiagram
    users {
        int user_id PK
        varchar username
        varchar email
        varchar user_level_id "CSV of level ids (PHPMaker)"
        bool is_active
        timestamp date_created
        varchar rc_id FK "fims.responsibility_code (alter fims/09)"
    }
    user_levels {
        int user_level_id PK
        varchar name
        int system_id "soft: systems"
    }
    systems {
        int system_id PK
        varchar system_name
        varchar system_code UK
        bool is_active
    }
    user_level_assignments {
        int assignment_id PK
        int user_id "soft: users"
        int user_level_id "soft: user_levels"
        int system_id "soft: systems"
    }
    audit_logs {
        int id PK
        timestamp date_time
        varchar user
        varchar action
        varchar table
        text key_value
    }
    users ||--o{ user_level_assignments : "soft: user_id"
    user_levels ||--o{ user_level_assignments : "soft: user_level_id"
    systems ||--o{ user_levels : "soft: system_id"
    audit_logs ||--o{ aggregated_audit_logs : "VIEW groups per minute/action"
```
- **Table notes:**
  - `uac.users` — login users; `user_level_id` is a VARCHAR comma list (PHPMaker); `rc_id` added by `01 - fims/03 - alter_table/09 - users_replace_rc_code_with_rc_id.sql` (real FK to fims.responsibility_code); `position_id/employee_id/rc_code/must_change_password` added by `00 - uac/02 - alter_table/03`.
  - `uac.user_levels` / `uac.systems` / `uac.user_level_assignments` — PHPMaker security tables; `00 - uac/01 - table/01 - uac_structure_data.sql` declares **zero** FOREIGN KEYs in uac, so every edge above is soft.
  - `uac.aggregated_audit_logs` — VIEW (not a table): groups `uac.audit_logs` rows by script/user/action/table/key_value/minute; created because PHPMaker scaffolded an entity for it.

### Notification reads

- **Status:** PHPMaker-generated — list/add/edit/view/delete scaffold over `uac.notification_reads`; the real feature is the bell API.
- **Code:** menu `views/menu.php:11` → `NotificationReadsList` (`models/NotificationReads.php`, `UpdateTable = uac.notification_reads`, Dbid `DB`; `models/NotificationReads{List,Add,Edit,View,Delete}.php`). Live code: routes `app/routes/notifications.php` (`GET /notifications/recent`, `GET /notifications/count`, `POST /notifications/mark-read`, `POST /notifications/mark-all-read`, `POST /notifications/send`) → `app/services/NotificationService.php` (also MQTT publish). Legacy `app/lib/NotificationManager.php` is not called anywhere.
- **Tables written:** uac.notification_reads (PHPMaker CRUD; `NotificationService::markRead/markAllRead` insert), uac.notifications (`NotificationService::insert`, `ON CONFLICT (event_key) DO NOTHING`). **Tables read:** uac.notifications, uac.notification_reads, uac.user_level_assignments, uac.user_offices, uac.users (audience resolution).
- **Status workflow:** none.

```mermaid
erDiagram
    uac_notifications ||--o{ uac_notification_reads : "FK notification_id ON DELETE CASCADE"
    uac_users ||--o{ uac_notification_reads : "soft: user_id (no FK)"
    uac_users ||--o{ uac_notifications : "soft: sender_id / legacy user_id"
    uac_notifications }o..o{ uac_user_level_assignments : "soft polymorphic: target when type=userlevel/system"
    uac_notifications }o..o{ uac_user_offices : "soft polymorphic: target when type=office"
    uac_notifications {
        varchar id PK "ntf_<24 hex>"
        varchar type "CHECK all|system|user|userlevel|office|usergroup"
        varchar target "id as text; meaning depends on type"
        varchar subject
        text body
        varchar link "relative only"
        varchar from_system "varchar(30)"
        int sender_id "soft -> users"
        varchar event_key "unique when not null (dedupe)"
        timestamptz created_at
        bool is_read "legacy, unused"
        text read_users "legacy CSV, unused"
    }
    uac_notification_reads {
        varchar notification_id PK,FK
        int user_id PK "soft -> users"
        timestamptz read_at
    }
    uac_users {
        int4 user_id PK
        int4 reports_to_user_id "usergroup audience"
    }
    uac_user_level_assignments {
        int4 user_id
        int4 user_level_id
        int4 system_id
    }
    uac_user_offices {
        int4 user_id
        int4 office_id
        bool is_active
    }
```
- **Table notes:**
  - uac.notifications — hub table upgraded in place by `00 - uac/02 - alter_table/06 - notifications_hub.sql` (+sender_id, event_key, NOT NULLs, type CHECK, audience index); legacy `timestamp`, `user_id`, `is_read`, `read_users` stay but are unused. The alter aborts if legacy rows with old types exist. `NotificationManager.php` would violate the CHECK (old types) — dead code.
  - uac.notification_reads — per-user read state (composite PK); it is in **uac**, not fims, despite the `{FIMS}notification_reads` permission key (`src/userlevelsettings.php:157-158,285`).

## COB Preparation

### Budget Proposal

- **Status:** Built — the FMD review of every Regional/District office's budget request. **Since 2026-11-23 there is no separate page:** `budget-prop-page.php` was deleted and the review lives on the one COB Preparation page (`BudgetReqPage`, sidebar label "Budget Proposal") — FMD users get one row per request with Actions → View / **Budget Processing** (Budget Officer: endorse / return) / **Budget Review** (Budget Head: approve / return; no Actions once Approved), plus a **View Proposal** toolbar button (every request for the fiscal year, by originating unit). `views/BudgetPropPage.php`, `controllers/BudgetPropPageController.php` and `models/BudgetPropPage.php` are left over and still include the deleted file.
- **Code (FMD side):** `app/pages/budget-req-page.php` (`$_bgr_isFmd`, `bgr_fmdActionButtons()`) (+ `readone/budget-req-readone.php`, `form/budget-req-form.php` [helpers only], `form/budget-processing-form.php`, `readone/budget-preview-readone.php`). Routes: `app/routes/fmd_budget_req.php` (`GET /fmd/budget_req/list` — central-review RC only), `app/routes/budget_req.php` (`GET /budget_req/all`, `/budget_req/grand-total`, `/budget_req/read/{id}`, `PUT /budget_req/endorse/{id}`, `PUT /budget_req/approve/{id}`, `PUT /budget_req/return/{id}`, `DELETE /budget_req/delete/{id}`, `GET /budget_req_project_attachment/list`), plus lookups `/type_of_fund/all`, `/component_type/all`, `/chart_of_accounts/all`. Services: `app/services/BudgetReqService.php` (both routes use it), `app/services/BudgetLineItemService.php::applyProcessing()`, `app/lib/GlobalService.php::logStatusChange()`.
- **Tables written:** `fims.budget_req` (status_id), `fims.budget_line_items` (endorse: `type_of_fund_id`, `component_id`, `suggested_amount`, `account_id`), `fims.status_change_log`; delete cascades the whole tree. **Tables read:** `fims.budget_req_program`, `fims.budget_req_project`, `fims.budget_req_project_attachment`, `fims.settings_status`, `fims.responsibility_code`, `fims.program`, `fims.sub_program`, `fims.project`, `fims.chart_of_accounts`, `fims.type_of_fund`, `fims.component_type`, `fims.fiscal_year`, `uac.users`, `uac.user_levels`.
- **Status workflow:** (`settings_status.status_for='budget_req'`, `BudgetReqService::REVIEW_STEPS`) For Review →(Budget Officer endorses)→ Endorsed →(Budget Head approves)→ Approved; returns go one step back: Endorsed → Returned to Budget Officer, For Review/Returned to Budget Officer → Returned (to the office).

```mermaid
erDiagram
    budget_req {
        varchar budget_reference_number PK "BP-NNN"
        smallint fiscal_yr FK "UQ(fiscal_yr, rc_id)"
        varchar rc_id FK "NOT NULL"
        int status_id FK
        timestamptz submitted_at
    }
    budget_req_program {
        int budget_req_program_id PK
        varchar budget_reference_number FK
        varchar program_code FK
        varchar sub_program_code FK
    }
    budget_req_project {
        int budget_req_project_id PK
        varchar budget_reference_number FK
        int budget_req_program_id FK
        varchar project_code FK
        varchar location
    }
    budget_line_items {
        int budget_line_item_id PK
        varchar budget_reference_number FK
        int budget_req_project_id FK
        varchar account_id FK
        numeric proposed_amount "office's ask"
        numeric suggested_amount "FMD amount = live balance"
        numeric adjustment
        numeric obligation
        numeric account_payable
        numeric disbursement
        int type_of_fund_id "soft: type_of_fund"
        int component_id "soft: component_type"
    }
    budget_req_project_attachment {
        int attachment_id PK
        varchar budget_reference_number FK
        int budget_req_program_id FK
        varchar project_code FK
        varchar storage_key
        varchar external_link
    }
    status_change_log {
        int status_change_log_id PK
        varchar status_for "budget_req"
        varchar record_id "soft: budget_reference_number"
        varchar status
        text remarks
        int changed_by FK
    }
    budget_req ||--o{ budget_req_program : "budget_reference_number (CASCADE)"
    budget_req ||--o{ budget_req_project : "budget_reference_number (CASCADE)"
    budget_req ||--o{ budget_line_items : "budget_reference_number (CASCADE)"
    budget_req_program ||--o{ budget_req_project : "budget_req_program_id (CASCADE)"
    budget_req_project ||--o{ budget_line_items : "budget_req_project_id (CASCADE)"
    budget_req_program ||--o{ budget_req_project_attachment : "budget_req_program_id (CASCADE)"
    budget_req ||--o{ budget_req_project_attachment : "budget_reference_number (CASCADE)"
    budget_req ||--o{ status_change_log : "soft: record_id"
    settings_status ||--o{ budget_req : "status_id"
    fiscal_year ||--o{ budget_req : "fiscal_yr"
    responsibility_code ||--o{ budget_req : "rc_id"
    chart_of_accounts ||--o{ budget_line_items : "account_id"
    type_of_fund ||--o{ budget_line_items : "soft: type_of_fund_id"
    component_type ||--o{ budget_line_items : "soft: component_id"
```
- **Table notes:**
  - `fims.budget_req` — header, one per (fiscal_yr, rc_id) (`03 - alter_table/10`); PK became VARCHAR "BP-NNN" in alter 15; `expense_class_id/program_code/project_code/amount/location` dropped (alters 02, 04); `rc_id` added (10); `submitted_at` added (16); `remarks` added (13) then dropped (36).
  - `fims.budget_req_program` — program (+ optional sub-program) block of a request.
  - `fims.budget_req_project` — project row under a program block; `budget_req_program_id` added by alter 05, `location` by alter 11; keeps its own redundant `budget_reference_number`.
  - `fims.budget_line_items` — COA lines; `requested_amount` renamed `proposed_amount` (03); `adjustment/obligation/disbursement/account_payable/component_id/type_of_fund_id` added (06, **no FK** on component/fund); `suggestion_amount` (07) renamed `suggested_amount` (12); `program_source_code`/`program_uses` added (17/18) and dropped (22). `budget_reference_number` is denormalised (also reachable via project→program).
  - `fims.budget_req_project_attachment` — supporting docs per (program block, project); S3 key or link (base table 16 + duplicate CREATE in `03 - alter_table/16`).
  - `fims.status_change_log` — shared polymorphic audit of status moves (status_for + record_id as text); written by `GlobalService::logStatusChange()`; Return remarks live here.

### Budget Request

- **Status:** Built — sidebar label **"Budget Proposal"**. The originating office's (RC-scoped) create/edit/submit page, and (for FMD) the review list described above. Preview and Print / Export of the COB per layout: `BudgetReqCobReportService` (xlsx, or PDF via `GlobalService::renderPdf()`).
- **Code:** `views/BudgetReqPage.php` → `app/pages/budget-req-page.php` (+ `readone/budget-req-readone.php`, `form/budget-req-form.php`, `form/budget-processing-form.php`, `readone/budget-preview-readone.php`). Route `app/routes/budget_req.php`: `GET /budget_req/list`, `/budget_req/all`, `/budget_req/read/{id}`, `POST /budget_req/add` (creates header or appends a Program to a Draft), `PUT|POST /budget_req/program/update/{budget_req_program_id}`, `PUT /budget_req/submit-for-review/{id}`, `DELETE /budget_req/delete/{id}`, `DELETE /budget_req/program/delete/{id}`, `GET /budget_req_project_attachment/list`, `DELETE /budget_req_project_attachment/delete/{id}`; lookups `/program/all`, `/sub_program/all`, `/project/all`, `/project/next-code`, `/fiscal_year/all`, `/chart_of_accounts/all?for_budget_proposal=1`. Services: `BudgetReqService`, `BudgetLineItemService::create()`, `ProjectService::findOrCreateByName()`, `GlobalService`.
- **Tables written:** `fims.budget_req`, `fims.budget_req_program`, `fims.budget_req_project`, `fims.budget_line_items` (account_id, proposed_amount, particulars), `fims.budget_req_project_attachment` (+ S3 upload), `fims.project` (typed new project via ProjectService), `fims.status_change_log`. **Tables read:** `fims.settings_status`, `fims.fiscal_year`, `fims.responsibility_code`, `fims.program`, `fims.sub_program`, `fims.project`, `fims.chart_of_accounts`, `uac.users`.
- **Status workflow:** Draft (default on create) → For Review (submit-for-review; locks the request) → then the FMD chain described under Budget Proposal; Returned brings it back to the office.

```mermaid
erDiagram
    budget_req {
        varchar budget_reference_number PK
        smallint fiscal_yr FK
        varchar rc_id FK
        int status_id FK
        timestamptz submitted_at
    }
    budget_req_program {
        int budget_req_program_id PK
        varchar budget_reference_number FK
        varchar program_code FK
        varchar sub_program_code FK
    }
    budget_req_project {
        int budget_req_project_id PK
        varchar budget_reference_number FK
        int budget_req_program_id FK
        varchar project_code FK
        varchar location
    }
    budget_line_items {
        int budget_line_item_id PK
        varchar budget_reference_number FK
        int budget_req_project_id FK
        varchar account_id FK
        numeric proposed_amount
        text particulars
    }
    budget_req_project_attachment {
        int attachment_id PK
        int budget_req_program_id FK
        varchar project_code FK
        varchar document_name
        varchar storage_key
        int uploaded_by "soft: uac.users"
    }
    budget_req ||--o{ budget_req_program : "budget_reference_number"
    budget_req_program ||--o{ budget_req_project : "budget_req_program_id"
    budget_req_project ||--o{ budget_line_items : "budget_req_project_id"
    budget_req_program ||--o{ budget_req_project_attachment : "budget_req_program_id"
    program ||--o{ budget_req_program : "program_code"
    sub_program ||--o{ budget_req_program : "sub_program_code"
    project ||--o{ budget_req_project : "project_code"
    project ||--o{ budget_req_project_attachment : "project_code"
    chart_of_accounts ||--o{ budget_line_items : "account_id"
    responsibility_code ||--o{ budget_req : "rc_id"
    fiscal_year ||--o{ budget_req : "fiscal_yr"
```
- **Table notes:** same tables as Budget Proposal (see notes there). Office side only writes `proposed_amount`/`particulars`/`account_id`; FMD later fills `suggested_amount`, `type_of_fund_id`, `component_id`. Editing a Draft program deletes and re-creates its project/line-item rows (hence budget_revision has no FK to line items). Attachment↔project link is a composite soft match (`budget_req_program_id`, `project_code`), not an FK to `budget_req_project`.

### Budget Revision

- **Status:** Built — file/edit/approve/decline revisions that move amounts between approved budget lines, and **Supplemental** requests that add one or more new SARO-funded projects to the budget (see "Supplemental requests" below).
- **Code:** `views/BudgetRevisionPage.php` → `app/pages/budget-revision-page.php` (+ `form/budget-rev-form.php`, `form/budget-rev-review.php`). Route `app/routes/budget_revision.php`: `GET /budget_revision/all|list|read/{id}`, `POST /budget_revision/add`, `PUT /budget_revision/update/{id}` (Saved only), `PUT /budget_revision/process/{id}` (Saved → Submitted), `PUT /budget_revision/review/{id}` (Submitted only), `DELETE /budget_revision/delete/{id}`; also `GET /budget_req/all` (line picker) and `/fiscal_year/all`; the Supplemental tab also reads `GET /program/all`, `/sub_program/all`, `/responsibility-center/all` (the Regional offices are the Regions), `/type_of_fund/all`, `/component_type/all`, `/sub_component_type/all`, `/program_source/all`, `/project/all?search=&program_code=&sub_program_code=` (the Project field's search) and `/fund_tracking/list?type=SARO&fiscal_year=<current year>` (its SARO dropdown lists only SAROs whose `fund_tracking.fiscal_year` is the current year, by the server's date; the API itself still accepts a SARO of any year, and a request already filed against an older one still opens with it; the Programs / Sub-Programs picked on the tab narrow that list further — a SARO has no program column, it is tied to a program only through `fund_tracking.sub_program` (a sub-program code), so a Sub-Program keeps the SAROs with that code and a Program alone keeps those whose sub-program belongs to it, and with several Program blocks a SARO is listed when it fits ANY of them; a SARO with no sub-program is listed only while no Program is picked). A save that adds new supporting-document files is multipart (`data` = the JSON body, `doc_file_N` = the files; `POST` for both add and update, since PHP only fills uploaded files on a POST); `DELETE /budget_revision/attachment/delete/{id}` removes one saved document (Saved requests only). Service `app/services/BudgetRevisionService.php`.
- **Tables written:** `fims.budget_revision` (+ `fims.budget_revision_supplemental_project` and `fims.budget_revision_supplemental_project_attachment` for a Supplemental request; `fims.budget_revision_supplemental_item` is legacy and no longer written); `fims.budget_line_item_revision_transaction` (on approval: one ledger row per line the request changed — see below), `fims.budget_line_items` (on approval of an Amendment / Realignment nothing is written to it directly: triggers on the ledger set `adjustment` = the total of the line's ledger rows; **`suggested_amount` is not touched**; approving a **Supplemental** request INSERTS its lines, with `suggested_amount` left at 0), and — Supplemental approval only — `fims.budget_req`, `fims.budget_req_program`, `fims.budget_req_project`, `fims.project`. **Tables read:** `fims.budget_req`, `fims.budget_req_project`, `fims.budget_req_program`, `fims.program`, `fims.sub_program`, `fims.project`, `fims.chart_of_accounts`, `fims.responsibility_code`, `fims.settings_status`, `fims.fund_tracking`, `fims.fund_tracking_type`, `fims.fiscal_year`, `uac.users`.
- **Status workflow:** (`status_for='budget_revision'`, seed `04 - seed_data/08`) Saved → Submitted → Approved | Declined (soft delete via `deleted_at`). Filing saves a request as Saved (the only status that can be edited); **Process** submits it; only Submitted requests are reviewed. The seed renames the old `Pending` to `Submitted`.

```mermaid
erDiagram
    budget_revision {
        int id PK
        int from_budget_line_item_id "soft: budget_line_items"
        int to_budget_line_item_id "soft: budget_line_items, nullable"
        numeric from_amount
        numeric to_amount "new amount of the From line (a Realignment saves from_amount minus the amount transferred)"
        text reason
        int user_id "soft: uac.users"
        int status_id FK
        varchar request_type "REVISION | REALIGNMENT | SUPPLEMENTAL"
        smallint supp_fiscal_yr "SUPPLEMENTAL: the SARO's fiscal year"
        int supp_fund_tracking_id "SUPPLEMENTAL: soft: fund_tracking (the SARO)"
        timestamp deleted_at
    }
    budget_revision_supplemental_project {
        int supplemental_project_id PK
        int budget_revision_id FK "ON DELETE CASCADE"
        int sort_order "the order entered"
        varchar program_code "the Program block it is under"
        varchar sub_program_code "nullable, belongs to program_code"
        varchar project_code "an existing project picked in the form; else generated on approval (NULL before)"
        varchar project_name "typed (new) or the picked project's own; unique per request and program, ignoring case"
        varchar location "nullable"
        varchar rc_id "the Region (a Regional office) - becomes fims.project.rc_id for a NEW project"
        int type_of_fund_id "required"
        int component_id "optional"
        int sub_component_id "optional"
        varchar source_of_fund "BEGINNING BALANCE / NEW FUNDS / ACCOUNTS PAYABLE; required when filed / edited, NULL on older requests"
        int program_source_id "optional, soft: fims.program_source"
        numeric proposed_amount "ONE amount, more than zero"
        int budget_line_item_id "the line created on approval, soft"
    }
    budget_revision_supplemental_project_attachment {
        int attachment_id PK
        int supplemental_project_id FK "ON DELETE CASCADE"
        varchar document_name
        varchar storage_key "uploaded file (object storage), or"
        varchar external_link "a pasted link"
        int uploaded_by
    }
    budget_revision_supplemental_item {
        int item_id PK
        int budget_revision_id FK "ON DELETE CASCADE"
        int supplemental_project_id FK "ON DELETE CASCADE"
        varchar account_id FK "chart_of_accounts"
        text particulars
        numeric amount "more than zero"
        int budget_line_item_id "the line created on approval, soft"
    }
    budget_revision ||--o{ budget_revision_supplemental_project : "budget_revision_id"
    budget_revision ||--o{ budget_revision_supplemental_item : "budget_revision_id"
    budget_revision_supplemental_project ||--o{ budget_revision_supplemental_item : "supplemental_project_id (legacy)"
    budget_revision_supplemental_project ||--o{ budget_revision_supplemental_project_attachment : "supplemental_project_id"
    budget_line_items {
        int budget_line_item_id PK
        varchar budget_reference_number FK
        numeric proposed_amount
        numeric adjustment "total of the ledger rows (trigger)"
        numeric suggested_amount "as FMD suggested - stable, not changed by revisions or CBAs"
        int supplemental_revision_id "SUPPLEMENTAL tag: soft link to budget_revision, NULL on ordinary lines"
    }
    budget_line_item_revision_transaction {
        int transaction_id PK
        int budget_revision_id FK "NULL for LEGACY rows"
        int budget_line_item_id FK "ON DELETE CASCADE"
        varchar transaction_type "REVISION | REALIGNMENT_OUT | REALIGNMENT_IN | SUPPLEMENTAL | LEGACY"
        numeric previous_amount
        numeric amount "signed change"
        numeric new_amount "previous_amount + amount"
        int created_by "approver; soft: uac.users"
    }
    budget_line_items ||--o{ budget_line_item_revision_transaction : "budget_line_item_id (CASCADE)"
    budget_revision ||--o{ budget_line_item_revision_transaction : "budget_revision_id"
    budget_line_items ||--o{ budget_revision : "soft: from_budget_line_item_id"
    budget_line_items ||--o{ budget_revision : "soft: to_budget_line_item_id"
    settings_status ||--o{ budget_revision : "status_id (fk_budget_revision_status)"
    budget_req ||--o{ budget_line_items : "budget_reference_number"
```
- **Table notes:**
  - `fims.budget_revision` — base `01 - table/05 - budget_rev.sql`; `budget_req_id`→`from_budget_req_id` + `to_budget_req_id` in `02 - alter_table/03` (note: a separate `02 - alter_table` folder); `from/to_budget_line_item_id` added and `from_budget_req_id` made nullable in `03 - alter_table/23 - budget_revision_on_budget_reference_number.sql` (no FK by design: Draft edits recreate lines); `status_id` FK added by `04 - seed_data/08`. Column is `update_at` (sic). `request_type` (`03 - alter_table/42`, `CHECK IN ('REVISION','REALIGNMENT')` — widened to also allow `'SUPPLEMENTAL'` by `03 - alter_table/62`, default REVISION): REVISION = no To line, REALIGNMENT = has a To line (the API keeps it in step); the same alter dropped the legacy `from_budget_req_id` / `to_budget_req_id`. A Realignment's To line must be in the same fiscal year as the From line and be a different budget line **item**: two lines with the same account in the same project of the same budget request count as one item, so the form's To picker does not offer it and `BudgetRevisionService::transferError()` / `approve()` refuse it (`sameItemError()`).
  - **Supplemental requests** (`request_type = 'SUPPLEMENTAL'`; `01 - table/56 - fims_budget_revision_supplemental_item.sql` (legacy), `01 - table/57 - fims_budget_revision_supplemental_project.sql`, `01 - table/58 - fims_budget_revision_supplemental_project_attachment.sql`, `03 - alter_table/62 - budget_revision_add_supplemental.sql`, `64 - budget_revision_supplemental_multiple_projects.sql`, `65 - budget_revision_supplemental_project_fields.sql` and `67 - budget_revision_supplemental_project_source_of_fund.sql`; the third tab of the Budget Amendment form) — **one or more new projects**, released by ONE DBM SARO, that are not in the approved COB. It has **no From / To budget line**: `from_amount = 0`, `to_amount` = the total of ALL its projects' proposed amounts. What the user typed lives in the `supp_*` columns of the request — the SARO (`supp_fund_tracking_id`) and its fiscal year (`supp_fiscal_yr`), **shared by every project** (prefixed because the API's SELECT also returns the budget line's own `fiscal_yr` / `program_code` / `project_code` / `project_name`) — and, per project, in `fims.budget_revision_supplemental_project`: the same card the Budget Request form uses — its **Program / Sub-Program** (the form has Program blocks, "+ Add Program"; the table keeps them flat, one Program per project row), **Region** (`rc_id`, a Regional office), **Project** (an existing project picked by its code, or a new name; the **Project Code is not on the form** — a new project's `project_code` stays NULL until approval), **Location**, **Type of Fund** (required), **Component** and **Sub-Component** (optional), **Source of Fund** (`source_of_fund`, required — a fixed list, BEGINNING BALANCE / NEW FUNDS / ACCOUNTS PAYABLE, `03 - alter_table/67`) and **Program Source** (`program_source_id`, optional — `fims.program_source`, picked by type-to-search; `GET /program_source/all`) and **ONE `proposed_amount`** — and its supporting documents in `fims.budget_revision_supplemental_project_attachment` (an uploaded file ≤ 20 MB, same object storage and `GlobalService::uploadFileToStorage()` as the Budget Request's documents under the prefix `budget-revision-attachments/`, or a link). A Saved request is edited by updating its project rows IN PLACE (the form sends each existing project's `supplemental_project_id` back), so its documents stay; a project left out is removed with its documents (their stored objects are deleted once the save has committed). A project name may be used once per request and program (ignoring case), and a picked project once per request: approval looks a project up by name under the program, so two of one name would become one project. The list row carries only the FIRST project's name and Program (`supp_project_name`, `supp_program_code` / `supp_sub_program_code` and their names) with `supp_project_count` and `supp_program_count`; `GET /budget_revision/read/{id}` returns `projects[]` with their names (program, region, fund, component, sub-component) and `supporting_documents[]` (each with a `view_url`). Before `03 - alter_table/64` a request was exactly one project, kept in `supp_project_name` / `supp_location` / `supp_project_code` on `fims.budget_revision`; that file turns every such request into a request with one project and drops the three columns. `03 - alter_table/65` moved the Program onto each project (and dropped `supp_program_code` / `supp_sub_program_code` from the request) and replaced the line items by ONE amount: the sum of a project's old line items. `fims.budget_revision_supplemental_item` is left in place, no longer written or read. Filing, editing and Process only keep and re-check it (`checkSupplemental()`: the SARO exists, is a `SARO`, has a fiscal year that is set up; the program / sub-program belong together; every project has its program, a name (or a picked project), a Regional office as region (a picked project's own is used), a type of fund and a proposed amount; a component / sub-component / program source, when given, exists, and a source of fund, when stored, is one of the three (it is REQUIRED only when a request is filed or edited — a request stored before `67` has none and can still be processed and approved); account 214 is usable; the total of ALL the projects does not exceed what the SARO has left after its other not-declined supplemental requests). **Approval** (`BudgetRevisionService::approveSupplemental()`, ONE transaction) then: (1) marks the request Approved (guarded on Submitted); (2) finds the `fims.budget_req` header of that fiscal year for the **office of the user who filed it** (`uac.users.rc_id`; one header per fiscal year and office) — it must be **Approved**, otherwise the approval is refused; if there is none one is created, already Approved; (3) then, per project in the order entered: its `fims.budget_req_program` row (reused when that program / sub-program is already in the budget request); the project — the one picked in the form, else one of that name under the program, otherwise a new one is created with a **generated** code (`GlobalService::generateProjectCode()`, for the filing user's office; each code is worked out after the previous project is written, so no two projects share one) and the **picked Region as its `rc_id`** — its `fims.budget_req_project` row (with the location), and **ONE `fims.budget_line_items` row** against account `214` (Work-in-Process Inventory — the same account the Budget Request form records a project's amount against; `proposed_amount` = the project's amount, **`suggested_amount` left at 0**, with its type of fund / component / sub-component / source of fund / program source) and one ledger row with `transaction_type = 'SUPPLEMENTAL'` (previous 0, amount, new = amount); (4) writes each project's code and budget line back to its `fims.budget_revision_supplemental_project` row. The documents stay on the supplemental request (they are not copied to the budget request's own project attachments). A failure in ANY project rolls the whole approval back, the earlier projects included. Each budget line created in (4) is **tagged** with the request that created it: `fims.budget_line_items.supplemental_revision_id` (`03 - alter_table/63`, a nullable soft link — no FK — plus a partial index; the migration also backfills it from the ledger's `SUPPLEMENTAL` rows; NULL on every ordinary line). The tag is what keeps the project out of the **Budget Requirements (proposal) screens**: `BudgetReqService::fetchAlls()` / `attachProgramsToHeaders()` and `BudgetReqCobReportService` leave tagged lines out, and a request / program / project whose lines are all tagged (a program or project row is REUSED when it already exists, so one can hold both kinds — it stays, with its ordinary lines), while COB / RFA-LAA Monitoring still show it. Because the amount is a ledger amount, the COB shows it in **Revision / Realignment** (Amendment) and **not** in Approved Amount; Revised = Approved (0) + the amount. Decline only changes the status. `BudgetRevisionService::failure()` tells the user to run files 56, 57, 58, 62, 63, 64, 65 and 67 when the database lacks them.
  - `fims.budget_line_item_revision_transaction` — the ledger of approved revisions (`01 - table/50 - fims_budget_line_item_revision_transaction.sql`; `03 - alter_table/62` adds `'SUPPLEMENTAL'` to its `transaction_type` check; what an older approval had already put in `adjustment` is moved into it by `03 - alter_table/52 - budget_line_item_revision_transaction_backfill.sql`, idempotent, which never touches `suggested_amount`). One row per line a request changed: a Revision writes a `REVISION` row for its From line, a Realignment writes `REALIGNMENT_OUT` (From, negative) and `REALIGNMENT_IN` (To, positive); each row holds `previous_amount`, the signed `amount` and `new_amount` (`CHECK new = previous + amount`). Unique per (`budget_revision_id`, `budget_line_item_id`), so a request can't be applied twice. `LEGACY` rows (no `budget_revision_id`) carry what was approved before the table existed.
  - `fims.budget_line_items` — a line's revised amount is `suggested_amount + SUM(ledger.amount)` (`BudgetLineBalanceSql::revisedExpr()`) and its current amount — the "Current balance" the form shows, the COB's Remaining Balance — is that minus what CBAs/CFAs hold and RFAs/LAAs drew (the earmark table; `BudgetLineBalanceSql::correlatedAvailableExpr()`). A revision's New Amount is the line's new current amount, so it can't go below zero (which keeps the revised amount from dropping below what is held). Approval writes the ledger and **leaves `suggested_amount` and `proposed_amount` alone**: From line `amount = to_amount − its current balance` (its balance becomes `to_amount`); To line gets the opposite; the ledger's `previous_amount` / `new_amount` are those balances. Each ledger row also has an `adjustment` — the line's running total after it (the earlier total + its `amount`) — set by a BEFORE INSERT trigger, and an AFTER trigger keeps `budget_line_items.adjustment` = the total of the line's ledger rows (`03 - alter_table/53 - budget_line_item_revision_transaction_adjustment.sql`), so approving only inserts the ledger row. `budget_line_items.revised_amount` is a **generated** column — `suggested_amount + adjustment` (`03 - alter_table/54 - budget_line_items_revised_amount_generated.sql`) — so the revised amount is always `suggested_amount` + the ledger total, and nothing writes it.

### Ledger

- **Status:** Empty placeholder (0-byte page) — `views/LedgerPage.php` includes `app/pages/ledger-page.php`, which is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet.

## Budget Process

### Request for Allocation (CBA)

- **Status:** Built — `cba-memo-request-page.php` sets `$alloc_type='CBA'` and includes `memo-req-page.php`; CBA-only list + create/edit form + FMD Process modal.
- **Code:** `views/CbaMemoRequestPage.php` → `app/pages/cba-memo-request-page.php` → `app/pages/memo-req-page.php` (+ `form/budget-allocation-form.php`, `readone/memo-process-readone.php`, `form/caf-form.php`, `readone/print-preview-readone.php`). Route `app/routes/budget_allocation.php`: `GET /budget_allocation/departments|statuses|all|list|read/{id}`, `POST /budget_allocation/add`, `PATCH /budget_allocation/update/{id}` (also Submit for Review = PATCH status_id), `PATCH /budget_allocation/process/{id}` (approve/return), `DELETE /budget_allocation/delete/{id}`; `GET /budget_line_item/approved`, `/budget_line_item/approved/type_of_fund`, `/budget_line_item/{id}/earmarks`; lookups `/program/all`, `/sub_program/all`, `/project/all`, `/vendors/all|read`, `/budget_category/all`; `/upload/multi-upload` (attachments); `/print/payload/...`. Services: `BudgetAllocationService.php`, `BudgetLineItemService.php` (earmarks), `ProgramService`/`SubProgramService`/`ProjectService` (typed new entities), `file_uploadServices.php`, `GlobalService::logStatusChange()`, print: `MemoRequestPrintService`, `CbaPrintService`, `CfaPrintService`.
- **Tables written:** `fims.budget_allocation`, `fims.budget_line_item_earmark`, `fims.budget_line_items` (suggested_amount −, obligation +, account_payable + on CBA approval; reversed on delete), `fims.status_change_log`, `fims.file_attachments` + `fims.ip_filemeta`, `fims.program`/`fims.sub_program`/`fims.project` (when typed instead of picked). **Tables read:** `fims.settings_status`, `fims.fiscal_year`, `fims.vendors`, `fims.budget_category`, `fims.responsibility_code`, `uac.users`, `uac.departments`, `uac.user_levels`, `fims.budget_req*`, `fims.chart_of_accounts`, `fims.type_of_fund`.
- **Status workflow:** (`status_for='budget_allocation'`, `BudgetAllocationService::REVIEW_STEPS`) Draft → For Review →(Budget Officer — shared with Budget Request's own chain, not an FMD-only level)→ For Division Chief →(FMD Division Chief)→ For Division Manager →(FMD Division Manager)→ For Department Manager →(FMD Department Manager)→ Approved (allocation_number stamped, earmark created); returns: Returned to Division Manager / Returned to Division Chief / Returned to Budget Officer / Returned. Earmark status: active → converted | released.

```mermaid
erDiagram
    budget_allocation {
        int allocation_id PK
        varchar request_referrence_no UK "RR-NNN, DB default"
        varchar allocation_type "CBA|RFA|LAA|CFA"
        varchar allocation_number "set on final approval"
        int fiscal_year FK
        varchar requesting_rc_id "soft: responsibility_code"
        varchar program_code FK
        varchar sub_program_code FK
        varchar project_code FK
        int vendor_id FK
        int parent_id FK "self: parent CBA"
        int status_id FK
        jsonb line_transaction "COB lines"
        uuid multiple_node_id "soft: file_attachments"
        int dv_id "soft: disbursement_vouchers"
    }
    budget_line_item_earmark {
        int earmark_id PK
        int budget_line_item_id FK
        int allocation_id FK
        numeric amount "remaining"
        numeric original_amount
        varchar status "active|released|converted"
        bool balance_applied
        timestamp released_at
    }
    budget_line_items {
        int budget_line_item_id PK
        numeric suggested_amount
        numeric obligation
        numeric account_payable
    }
    file_attachments {
        int id PK
        uuid multiple_node_id
        uuid file_node_id "soft: ip_filemeta.node_id"
    }
    ip_filemeta {
        int id PK
        uuid node_id UK
        varchar document_name
        text link
    }
    budget_allocation ||--o{ budget_allocation : "parent_id"
    budget_allocation ||--o{ budget_line_item_earmark : "allocation_id (CASCADE)"
    budget_line_items ||--o{ budget_line_item_earmark : "budget_line_item_id (CASCADE)"
    budget_line_items ||--o{ budget_allocation : "soft: line_transaction[].budget_line_item_id"
    budget_allocation ||--o{ file_attachments : "soft: multiple_node_id"
    ip_filemeta ||--o{ file_attachments : "soft: file_node_id"
    settings_status ||--o{ budget_allocation : "status_id"
    fiscal_year ||--o{ budget_allocation : "fiscal_year"
    vendors ||--o{ budget_allocation : "vendor_id"
    program ||--o{ budget_allocation : "program_code"
    sub_program ||--o{ budget_allocation : "sub_program_code"
    project ||--o{ budget_allocation : "project_code"
    responsibility_code ||--o{ budget_allocation : "soft: requesting_rc_id"
    budget_category ||--o{ budget_allocation : "soft: category_id"
    budget_allocation ||--o{ status_change_log : "soft: record_id"
```
- **Table notes:**
  - `fims.budget_allocation` — one table for CBA/RFA/LAA/CFA memo requests (`allocation_type` discriminator), soft delete `deleted_at`. FKs from `03 - alter_table/08` (fiscal_year, program, sub_program, project, vendor, parent, status). `requesting_department_id`→`requesting_rc_id` VARCHAR(50) (alter 14, no FK); `program_id/sub_program_id/project_id` int columns dropped (09); `request_referrence_no` sequence/default/unique (19, misspelt on purpose); `memo_ref_no` dropped (20); `dv_id` added (23, no FK — RFA→DV link lives here); `remarks` added (28, Return reason). Other columns: `requesting_district_id` (soft → uac.departments), `document_type` (CO/COE), `pr_number/pr_amount/po_number/po_amount`, `workflow_route`, `category_id` (soft → budget_category.budget_category_id), `purpose` VARCHAR(100) free text (e.g. "Bidding Purpose", "Others" — replaces `is_bidding` BOOLEAN, dropped by alter 86), `description`, `user_id`.
  - `line_transaction` (JSONB) — array of COB lines: `budget_line_item_id, type_of_fund_id, type_of_fund, account_code, account_title, fiscal_yr, proposed_amount, suggested_amount, requested_amount, allocated_amount` (denormalised copies of the line item at save time); parsed by `BudgetLineItemService::parseLineTransaction()`.
  - `fims.budget_line_item_earmark` — reservation ledger: one 'active' row per (CBA/CFA, COB) on approval (`balance_applied=TRUE`); `original_amount` added by alter 23, `balance_applied` by alter 29. RFA/LAA approvals shrink/convert the parent's row and insert their own 'converted' row.
  - `fims.file_attachments` / `fims.ip_filemeta` — generic attachment group (`multiple_node_id`) → file meta (`node_id`); no FKs.
  - `fims.status_change_log` — see Budget Proposal; status_for='budget_allocation', record_id = allocation_id.

### Request for Allocation (RFA/LAA)

- **Status:** Built — `rfa-laa-memo-request-page.php` sets `$alloc_type='RFA/LAA'` and includes the same `memo-req-page.php`; RFA rows additionally get Create CAF / Print CAF — Create CAF only for an FMD user on an **Approved** RFA that has **no CAF yet** (`caf_count` on the list / read rows; a superadmin: any RFA row); `CafService::create()` enforces it with a 403 — a 409 for an RFA that already has a CAF. CFA cannot be created from either sidebar page (`$_mrq_allowedTypes = ['CBA','RFA','LAA']` in memo-req-page.php line 13 feeds `$cbaAllowedTypes`), but the CFA option, CFA print and CFA earmark/COB logic remain in `budget-allocation-form.php`, `BudgetLineItemService`, `CobService`.
- **Code:** `views/RfaLaaMemoRequestPage.php` → `app/pages/rfa-laa-memo-request-page.php` → `memo-req-page.php` (same includes/routes/services as CBA) + `app/pages/form/caf-form.php` → `app/routes/caf.php` (`GET /caf/all|list|read/{id}`, `POST /caf/add`, `PATCH /caf/update/{id}`, `DELETE /caf/delete/{id}`) → `app/services/CafService.php`; print `RfaPrintService`, `LaaPrintService`, `CafPrintService` (`/print/payload/caf/{id}`).
- **Tables written:** `fims.budget_allocation` (type RFA/LAA, `parent_id` = CBA), `fims.budget_line_item_earmark` (convert parent CBA earmark + own 'converted' row), `fims.budget_line_items.obligation` (only for legacy parent earmarks with `balance_applied=FALSE`), `fims.caf`, `fims.status_change_log`, `fims.file_attachments`/`fims.ip_filemeta`. **Tables read:** same lookups as CBA, plus `fims.fiscal_year` (CAF validation).
- **Status workflow:** same `budget_allocation` chain as CBA (Draft → For Review → For Division Manager → For Department Manager → Approved / Returned*); final approval requires a `parent_id` CBA with enough active earmark. `fims.caf` has no status (soft delete only).

- **SARO (RFA only):** the RFA form has an optional **SARO** field — the SARO the RFA is charged to (`03 - alter_table/68`, `budget_allocation.fund_tracking_id`, a soft link to `fims.fund_tracking`; the options come from `GET /budget_allocation/saros`). It prints in the RFA’s *C. Funding Source* block (SARO No. + Date) and Status of Funds lists the RFA under that SARO exactly (see `system_docs/modules/STATUS-OF-FUNDS.md`). **It also takes the RFA’s amount out of the SARO — but only once the RFA has had its last approval (status Approved); picking the SARO on a Draft / under-review RFA deducts nothing** — recorded in the SARO ledger, `fims.saro_transaction` (`01 - table/59`; see [SARO Registry](#saro-registry)): the SARO’s own amount is never rewritten, its balance is worked out from the ledger. The RFA form’s SARO list shows each SARO’s balance, and once one is picked a panel under the field shows its **current balance**, this RFA’s amount and the balance after it (the Process modal’s SARO picker has the same panel). **An RFA whose total is more than what is left on its SARO cannot be created / saved or approved** — the form and the modal stop it (Submit refuses, Endorse / Approve are off, the panel turns red) and `BudgetAllocationService::saroShortfall()` refuses it again on the server at create, at an update that touches the SARO or the amount, and at every `approve` of the review chain (a Return is never held back); see `app/routes/README.md`.
```mermaid
erDiagram
    budget_allocation {
        int allocation_id PK
        varchar allocation_type "RFA|LAA (parent is CBA)"
        varchar allocation_number "RFA: yyqm-57/87-NN, LAA: LAA y-qm-NN"
        int parent_id FK "self: CBA"
        varchar document_type "CO|COE"
        int fiscal_year FK
        int status_id FK
        jsonb line_transaction
        int dv_id "soft: disbursement_vouchers"
        int fund_tracking_id "soft: fund_tracking — the SARO an RFA is charged to (RFA only, optional)"
    }
    budget_line_item_earmark {
        int earmark_id PK
        int budget_line_item_id FK
        int allocation_id FK
        numeric amount
        numeric original_amount
        varchar status "converted for RFA/LAA rows"
        bool balance_applied
    }
    caf {
        int id PK
        varchar caf_number "= RFA allocation_number"
        varchar document_type "RFA's CO/COE"
        int allocation_id FK
        int fiscal_year FK
        jsonb line_transaction "RFA lines + caf_amount"
        int user_id "soft: uac.users"
        timestamp deleted_at
    }
    budget_allocation ||--o{ budget_allocation : "parent_id (CBA -> RFA/LAA)"
    budget_allocation ||--o{ budget_line_item_earmark : "allocation_id"
    budget_line_items ||--o{ budget_line_item_earmark : "budget_line_item_id"
    budget_allocation ||--o{ caf : "allocation_id (fk_caf_allocation)"
    fiscal_year ||--o{ caf : "fiscal_year (fk_caf_fiscal_year)"
    fiscal_year ||--o{ budget_allocation : "fiscal_year"
    settings_status ||--o{ budget_allocation : "status_id"
```
- **Table notes:**
  - `fims.budget_allocation` — see CBA. RFA/LAA rows point to their CBA through `parent_id`; `dv_id` (alter 23) is set from the DV side (`DisbursementVoucherService`), DV's own `rfa_allocation_id/number` were dropped (alter 26).
  - `fims.caf` — `01 - table/38 - fims_caf.sql`; FKs to budget_allocation and fiscal_year added by `03 - alter_table/30 - caf_add_fk.sql`; `line_transaction` JSONB = each RFA line copied + `caf_amount`; UI creates CAFs only from RFA rows, but `CafService` does not enforce allocation_type = 'RFA' or one CAF per RFA.
  - `fims.budget_line_item_earmark` — see CBA; COB columns `rfa_approved` / `laa_issued` sum the 'converted' rows attributed to RFA/LAA allocation_ids.

## DV Processing

### Disbursement Voucher

- **Status:** Built — Full CRUD, the 9-status pipeline, the Accounting Entries (SETUP JEV) editor, ATC and deduction lines, RFA linking, and the payment JEV are all wired to real SQL. The payment JEV is now created **and posted** automatically when Treasury prepares the check (`CheckProcessingService` → `GeneralLedgerService::createPaymentJev()`, same transaction); the old `POST /voucher/{id}/prepare-payment-jev` route remains but the UI no longer needs it. Rules: the Section Chief must choose the Book before forwarding (the grid is saved on forward); each Accounting level must be a different user; only an **Approved** RFA can be picked or saved; a DV cannot exceed the linked RFA's remaining balance and deductions cannot exceed the amount. Remittance DVs carry no RFA. A **payroll DV** (`checkPayrollAgainstRfas()`) needs an RFA of the payroll month's fiscal year with a Personnel Services line (5-01-…) whose remaining balance covers the month's gross + employer share (`payroll_records.total_employer_share`); its Amount and deductions are re-read from the import on save (`withPayrollAmounts()`). An RFA's paid amount counts each DV's gross (+ employer share for a payroll DV) (`priorPaymentsForRfa()`). A DV may cite one **SARO** (`linkSaro()` writes `fund_tracking.dv_id`; one DV per SARO at a time) — Check Preparation then fills the SARO's bank account (`CheckProcessingService::getSaroForDv()`); a PO number with no IAR shows a warning (`checkPoIar()`). The reject action is labelled **Return** (status stays `REJECTED`, shown as RETURNED). On a **payroll DV** the deductions show name + amount only (no Rate, no add / remove — they are the import's); at FOR_ACCOUNTING Accounting's deduction editor is still rendered, hidden, so the Accounting Entries load and save. The DV print (`DvPrintService`): Accounting Entries in 4-part GL codes (SL lines summed into their GL), OBLIGATION = the linked RFA's number on the debit rows, a TOTAL row, up to 18 GL rows on the form (past 10 the grid is redrawn smaller); the Particulars box is fitted by lines. The JEV print leaves the journal box blank for GJ.
- **Code:** `views/Voucher.php` → `app/pages/voucher.php` (list) + `app/pages/voucher/form.php` (create/edit) + `app/pages/voucher/readone.php` (view, Accounting Entries, status actions). Route `app/routes/voucher.php`: `GET /voucher/list|all|fiscal-years|dv-number|po-iar|atc-codes|deduction-types|sl-codes|sl-codes/{sl_code}/details|rfa/all|rfa/read/{id}|saro/all|read/{id}`, `POST /voucher/add`, `PUT /voucher/update/{id}`, `POST /voucher/{id}/status`, `POST /voucher/{id}/journal-entry` (save the SETUP JEV, ATC lines, and deductions), `POST /voucher/{id}/prepare-payment-jev`, `POST /voucher/journal-entry/{id}/jev-status`, `DELETE /voucher/delete/{id}`. Service: `app/services/DisbursementVoucherService.php`, which calls `GeneralLedgerService::postJev()/reverseJev()/createPaymentJev()`. Print: `DvPrintService`/`JevPrintService` through `/print-preview-readone`.
- **Tables written:** fims.disbursement_vouchers, fims.disbursement_voucher_deductions, fims.disbursement_voucher_atc_lines, fims.journal_entry_vouchers, fims.journal_entry_voucher_lines, fims.budget_allocation (only `dv_id`, in `linkRfas()`), fims.fund_tracking (only `dv_id`, in `linkSaro()` — the DV's SARO), fims.payroll_records (only `disbursement_voucher_id` — a payroll DV, see [Payroll Management](#payroll-management)), fims.payroll_remittances (only `disbursement_voucher_id` — a remittance DV, which needs no RFA, see [Remittance](#remittance)), fims.dv_deduction_remittances (a monthly BIR Remittance DV created from the [Remittance List](#remittance-list-deductions) — also no RFA), fims.general_ledger (indirectly, through postJev/reverseJev), fims.status_change_log (JEV status only, through `GlobalService::logStatusChange`). **Tables read:** fims.settings_status (`status_for='disbursement_voucher'` and `'journal_entry_voucher'`), fims.vendors (joins `vendors.sl_code` → `chart_of_accounts.account_id` for the vendor AP sub-ledger), fims.chart_of_accounts (also the source of the SL list: leaf accounts with `parent_account_id`), fims.responsibility_code, fims.fiscal_year, fims.books, fims.atc_codes, fims.deduction_types, fims.budget_allocation (`allocation_type='RFA'`), fims.budget_category, fims.budget_line_items (the account of the RFA's first line), fims.fund_tracking (SAROs, `/voucher/saro/all`), fims.inspection_acceptance_report (the PO's IAR, `/voucher/po-iar`), fims.payroll_records / payroll_periods (a payroll DV's amounts and RFA checks), fims.checks (the latest non-cancelled check by `dv_number`, for the payment JEV), fims.bank_accounts (`account_code`, the Cr Cash line), fims.file_attachments (by `multiple_node_id`), fims.v_journal_entry_vouchers, uac.users (`rc_id` for stage authorization).
- **Status workflow:** `DRAFT → FOR_FMD_REVIEW (RC 013) → FOR_ACCOUNTING (RC 012, Section Chief saves a balanced JEV) → FOR_DIVISION_MANAGER (012) → FOR_DEPARTMENT_MANAGER (012) → FOR_TREASURY (014; this step POSTS the SETUP JEV to the GL) → RELEASED` (set by Check Disbursements `saveCheck`). Any non-terminal status can go to `REJECTED` (reason required) or `CANCELLED`. `FOR_TREASURY→CANCELLED` reverses the GL entries. `REJECTED→CANCELLED` only. Source: `DisbursementVoucherService::TRANSITIONS` (l.100) and `STAGE_HOLDER_RC`. Seeds: `02 - sample_data/01 - fims_settings_status.sql`.

```mermaid
erDiagram
    disbursement_vouchers {
        serial dv_id PK
        varchar dv_no UK
        date dv_date
        smallint fiscal_yr FK
        int status_id FK
        int vendor_id FK
        varchar claimant_name
        varchar account_code "soft: COA, no FK"
        boolean is_billing "Project billing voucher (Admin Fee)"
        numeric gross_amount
        numeric net_amount "service-computed"
        numeric obligation_amount
        numeric payments_prior_amount
        numeric balance_amount
        uuid multiple_node_id "soft: file_attachments"
    }
    disbursement_voucher_deductions {
        serial dv_deduction_id PK
        int dv_id FK
        int line_number
        int deduction_type_id FK
        numeric rate
        numeric gross_amount
        numeric deduction_amount
    }
    deduction_types {
        serial deduction_type_id PK
        varchar code UK
        varchar name
        varchar account_code FK
        bool is_active
    }
    disbursement_voucher_atc_lines {
        serial dv_atc_line_id PK
        int dv_id FK
        int line_number
        varchar atc_code FK
        numeric rate
        numeric tax_base
        numeric withholding_tax
        varchar chargeability FK "rc_id"
    }
    atc_codes {
        varchar atc_code PK
        text description
        numeric tax_rate
        varchar tax_type
        varchar account_code FK
    }
    journal_entry_vouchers {
        serial jev_id PK
        varchar jev_no UK
        int dv_id FK "nullable; unique only WHERE jev_type=SETUP"
        varchar jev_type "SETUP|PAYMENT"
        varchar source_module "ACCOUNTING|TREASURY"
        varchar doc_ref_no
        varchar jev_classification
        int book_id FK
        int status_id FK
        smallint fiscal_yr
        numeric total_debit
        numeric total_credit
        varchar reference_id "the NCA number text (standalone JEV, optional) — not a link to fund_tracking"
    }
    journal_entry_voucher_lines {
        serial jevl_id PK
        int jev_id FK
        int line_number
        varchar account_code FK
        varchar rc_id FK
        varchar sl_code "legacy, FK dropped"
        int sl_detail_id "legacy, FK dropped"
        numeric debit
        numeric credit
    }
    budget_allocation {
        int allocation_id PK
    }
    vendors {
        int vendor_id PK
    }
    fiscal_year {
        smallint fiscal_yr PK
    }
    settings_status {
        int id PK
    }
    books {
        int book_id PK
    }
    chart_of_accounts {
        varchar account_code UK
    }
    responsibility_code {
        varchar rc_id PK
    }
    checks {
        int check_id PK
    }

    disbursement_vouchers ||--o{ disbursement_voucher_deductions : "dv_id (cascade)"
    deduction_types ||--o{ disbursement_voucher_deductions : deduction_type_id
    disbursement_vouchers ||--o{ disbursement_voucher_atc_lines : "dv_id (cascade)"
    atc_codes ||--o{ disbursement_voucher_atc_lines : atc_code
    responsibility_code |o--o{ disbursement_voucher_atc_lines : chargeability
    disbursement_vouchers |o--o{ journal_entry_vouchers : "dv_id: 1 SETUP + 0..1 PAYMENT"
    journal_entry_vouchers ||--o{ journal_entry_voucher_lines : "jev_id (cascade)"
    chart_of_accounts ||--o{ journal_entry_voucher_lines : account_code
    responsibility_code |o--o{ journal_entry_voucher_lines : rc_id
    books |o--o{ journal_entry_vouchers : book_id
    settings_status |o--o{ journal_entry_vouchers : status_id
    settings_status |o--o{ disbursement_vouchers : status_id
    fiscal_year |o--o{ disbursement_vouchers : fiscal_yr
    vendors |o--o{ disbursement_vouchers : vendor_id
    chart_of_accounts |o--o{ deduction_types : account_code
    chart_of_accounts |o--o{ atc_codes : account_code
    disbursement_vouchers |o..o{ budget_allocation : "soft: budget_allocation.dv_id"
    disbursement_vouchers |o..o{ checks : "soft: checks.dv_number = dv_no"
```

- **Table notes:**
  - `fims.disbursement_vouchers` (`01 - table/16`) is the voucher header. Alter 11 added the FKs to fiscal_year and vendors. Alter 13 added `atc_code`, then alter 17 dropped `vat_rate/vat_amount/wtax_rate/wtax_amount/atc_code` and turned `net_amount` from a generated column into a service-computed snapshot. Alter 16 added `payments_prior_amount`. Alter 21 replaced the free-text `status` column with `status_id`, an FK to settings_status. Alter 24 added `multiple_node_id`. Alter 26 dropped `rfa_allocation_id/rfa_allocation_number`. Alter 34 added `division_reviewed_by/at` and `department_approved_by/at`. The per-stage actor columns remain: `submitted_*`, `fmd_approved_*`, `accounting_processed_*`, `treasury_released_*`, `rejected_*`. `requesting_department_id` is always written NULL (service l.280). `expense_class` is derived from `account_code`. There is no `book_id` column, by design (see the header of alter 30).
  - `fims.disbursement_voucher_deductions` (`01 - table/21`) holds the non-tax deductions (e.g. RETENTION). The whole set is replaced on save (`replaceDeductions`).
  - `fims.deduction_types` (`01 - table/20`) is the lookup. Seeds include RETENTION, plus `04 - seed_data/08` (other/recoupment/penalty/VAT). Alter 18 added `account_code`, an FK to COA, used as the default credit account.
  - `fims.disbursement_voucher_atc_lines` (`01 - table/22`) holds the BIR withholding lines, which Accounting prepares together with the JEV. `chargeability` is an FK to responsibility_code. These lines replaced the dropped single `dv.atc_code`.
  - `fims.atc_codes` (`01 - table/17`) is the lookup. Alter 18 added `account_code` (default `2-02-01-010`). Alter 25 widened `description` to TEXT, added `tax_type` (EWT/OPT/WG), and seeded the full BIR list.
  - `fims.journal_entry_vouchers` (`01 - table/18`) is the JEV header. It started as 1:1 with the DV. Alter 29 added `status_id/posted_by/posted_at`. Alter 30 added `book_id`. Alter 31 dropped the UNIQUE on `dv_id`, added `jev_type` (SETUP|PAYMENT), `source_module`, and `doc_ref_no`, and created the partial unique index `(dv_id) WHERE jev_type='SETUP'`. Alter 32 added `jev_classification` (CHECK: REGULAR|ACCRUAL|DEPRECIATION|PREPAYMENTS|CLOSING). Alter 33 made `dv_id` nullable (standalone JEVs). Alter 35 added `multiple_node_id`. Alter 87 added `reference_id` (VARCHAR 225) — the **NCA number itself, as text**, of the NCA the entry is for (it held a SARO's ID until 2026-12-08, when the JEV moved from the SARO to the NCA — rows saved before that still hold SARO IDs and no longer attach to anything; there is no migration): the standalone JEV form's optional **Reference No.** field (a searchable dropdown, like the budget line picker of the Budget Amendment form: click it, type to search the NCAs by number / description / fiscal year / amount, pick one, × clears; `GET /voucher/journal-entry/ncas` feeds the list, which leaves out the NCAs that already have a JEV). It is deliberately **not** a link: no id column, no FK, no link table to `fund_tracking` — and **the NCA need not exist**: text typed in the field that no suggestion matches is saved on the JEV as typed. `DisbursementVoucherService::validateJevReference()` only refuses a non-text value or one over 225 characters (and stores the number as a live NCA spells it when one has it); the register shows the number under the JEV number. A functional partial index on `LOWER(BTRIM(reference_id))` serves the by-text lookups. A PAYMENT JEV is created by `GeneralLedgerService::createPaymentJev()` (Dr AP `2-01-01-010` / Cr the bank's `account_code`) at FOR_SECTION_CHIEF.
  - `fims.journal_entry_voucher_lines` (`01 - table/19`) holds the JEV lines. Alter 17 added `sl_code/sl_detail_id` with FKs to sl_masters/sl_details. Alter 37 (`DROP ... CASCADE`) dropped those FKs, but the columns remain and are still written. Alter 27 added `rc_id`, an FK to responsibility_code.
  - `fims.budget_allocation` is shared and covered elsewhere. Alter 23 added `dv_id` as a soft link with no FK. One RFA points to at most one active DV. A DV can cite many RFAs. The link is maintained by `linkRfas()` and cleared on DV delete.

### Expense Processing

- **Status:** Built (2026-12-04). It is read-only: one list of the expense DVs and JEVs (5-… debits), each with its status.
  - DV rows: one per DV, carrying its SETUP JEV, check, FTLA and payment JEV.
  - JEV rows: standalone JEVs only.
- **Code:** `views/ExpenseProcessingPage.php` → `app/pages/expense-processing-page.php`. Route `app/routes/expense_processing.php`
  (`GET /expense-processing/filters|list`). Service: `app/services/ExpenseProcessingService.php`. See DEVELOPER-GUIDE §8.14a.
- **Tables written:** none.
- **Tables read:** fims.disbursement_vouchers, fims.journal_entry_vouchers, fims.journal_entry_voucher_lines, fims.settings_status,
  fims.chart_of_accounts, fims.vendors, fims.checks, fims.fund_transfers, fims.books.

### Special Program Fund Ledger

- **Status:** Built (2026-12-04). Read-only cash book of the two special program funds, by the rules of Status of Funds:
  - Subsidy Fund (NG Subsidy): receipts = NCAs, SAROs as memo (allotment) rows.
  - Trust Fund: receipts = ORs, Trust Fund records as memo rows.
  - Disbursements (both): RELEASED DVs a SARO points at (`fund_tracking.dv_id`, Subsidy), else their RFA / LAA's share by the budget
    line's Type of Fund. Running balance and an opening balance before `date_from`. Standalone JEVs carry no fund and are not listed.
- **Code:** `views/SpecialProgramFundLedgerPage.php` (PHPMaker scaffold, to be generated) → `app/pages/special-program-fund-ledger-page.php`.
  Route `app/routes/special_program_fund_ledger.php` (`GET /special-program-fund-ledger/filters|ledger`). Service:
  `app/services/SpecialProgramFundLedgerService.php` (shares `StatusOfFundService::sourceKeyCaseSql()`). See DEVELOPER-GUIDE §8.7.
- **Tables written:** none.
- **Tables read:** fims.fund_tracking, fims.fund_tracking_type, fims.sub_program, fims.program, fims.disbursement_vouchers,
  fims.settings_status, fims.vendors, fims.budget_allocation, fims.budget_line_item_earmark, fims.budget_line_items, fims.budget_req,
  fims.budget_req_project, fims.budget_req_program, fims.type_of_fund, fims.journal_entry_vouchers, fims.checks, fims.fund_transfers.

### Liquidation Voucher

- **Status:** Empty placeholder (0-byte page) — `app/pages/liquidation-voucher-page.php` is 0 bytes (`views/LiquidationVoucherPage.php` includes it). Only a print form exists: `app/services/LvPrintService.php`, which prints from a payload and says "There is no LV module in this repo yet".
- **Code:** `views/LiquidationVoucherPage.php` → `app/pages/liquidation-voucher-page.php` (empty). No route, no service.
- **Tables:** No tables yet.

### Journal Entry Voucher

- **Status:** Built — a JEV register for every JEV (SETUP, PAYMENT, and standalone), plus create/edit/delete of standalone (no-DV) JEVs and their review/post chain.
- **Code:** `views/JournalEntryVoucher.php` → `app/pages/journal-entry-voucher.php`. Route `app/routes/voucher.php`: `GET /voucher/journal-entries` (from v_journal_entry_vouchers, + the JEV's `reference_id`), `GET /voucher/journal-entry/ncas` (the NCA picker), `GET /voucher/journal-entry/{id}`, `POST /voucher/journal-entry/add`, `PUT /voucher/journal-entry/update/{id}`, `DELETE /voucher/journal-entry/delete/{id}`, `POST /voucher/journal-entry/{id}/post`, `POST /voucher/journal-entry/{id}/jev-status`. It also uses `/books/all`, `/chart_of_accounts/all`, `/voucher/fiscal-years`, `/upload/multi-upload`, and `/voucher/read/{id}` for DV-linked rows. Service: `DisbursementVoucherService` (`fetchJevList`, `create/update/delete/postStandaloneJev`, `changeJevStatus`), which calls `GeneralLedgerService::postJev()`.
- **Tables written:** fims.journal_entry_vouchers, fims.journal_entry_voucher_lines, fims.general_ledger (on POSTED), fims.status_change_log. **Tables read:** fims.v_journal_entry_vouchers (view over journal_entry_vouchers + disbursement_vouchers + books + settings_status×2), fims.chart_of_accounts, fims.books, fims.fiscal_year, fims.responsibility_code, fims.settings_status, fims.file_attachments.
- **Status workflow:** (`status_for='journal_entry_voucher'`, seeds in `02 - sample_data/11`) values are DRAFT, APPROVED, FOR_SECTION_CHIEF, FOR_DIVISION_MANAGER, FOR_DEPARTMENT_MANAGER, POSTED, REVERSED. PAYMENT and standalone JEVs follow `DRAFT → FOR_SECTION_CHIEF → FOR_DIVISION_MANAGER → FOR_DEPARTMENT_MANAGER → POSTED` (`changeJevStatus`, l.1870; PAYMENT JEVs start at FOR_SECTION_CHIEF). SETUP JEVs ride the DV chain: they become POSTED on DV→FOR_TREASURY and REVERSED on FOR_TREASURY→CANCELLED. APPROVED is seeded but no code writes it.

```mermaid
erDiagram
    journal_entry_vouchers {
        serial jev_id PK
        varchar jev_no UK
        date jev_date
        int dv_id FK "NULL = standalone"
        varchar jev_type "SETUP|PAYMENT"
        varchar source_module
        varchar doc_ref_no
        varchar jev_classification
        int book_id FK
        int status_id FK
        numeric total_debit
        numeric total_credit
        uuid multiple_node_id "soft: file_attachments"
        varchar reference_id "the SARO ID (Reference No.) — text, not a link to fund_tracking"
    }
    journal_entry_voucher_lines {
        serial jevl_id PK
        int jev_id FK
        int line_number
        varchar account_code FK
        varchar rc_id FK
        numeric debit
        numeric credit
        varchar description
    }
    general_ledger {
        serial gl_id PK
        int jev_id FK
        int jev_line_id FK
    }
    disbursement_vouchers {
        int dv_id PK
    }
    books {
        int book_id PK
    }
    settings_status {
        int id PK
    }
    chart_of_accounts {
        varchar account_code UK
    }
    responsibility_code {
        varchar rc_id PK
    }

    journal_entry_vouchers ||--o{ journal_entry_voucher_lines : "jev_id (cascade)"
    disbursement_vouchers |o--o{ journal_entry_vouchers : dv_id
    books |o--o{ journal_entry_vouchers : book_id
    settings_status |o--o{ journal_entry_vouchers : status_id
    chart_of_accounts ||--o{ journal_entry_voucher_lines : account_code
    responsibility_code |o--o{ journal_entry_voucher_lines : rc_id
    journal_entry_vouchers ||--o{ general_ledger : jev_id
    journal_entry_voucher_lines ||--o{ general_ledger : jev_line_id
```

- **Table notes:**
  - `fims.journal_entry_vouchers` and `fims.journal_entry_voucher_lines`: see the Disbursement Voucher section. Standalone JEVs have `dv_id` NULL and `jev_type` SETUP, and are inserted with `status_id` = DRAFT. DV-linked SETUP JEVs are inserted by `persistJournalEntry` without a `status_id` (NULL until postJev sets POSTED).
  - `fims.v_journal_entry_vouchers` (`05 - views/02`) is the read-only register view and includes `jev_status`, `dv_status`, and `jev_classification`.

### Disbursement Preparation

- **Status:** Built, with stubs — Check preparation, registry (blank stock), releases (unified, with real SMTP), cancellation/replacement, and inventory/RAF are wired. `getSubsidyReport`, `getReleaseDocuments`, and `saveDriveLink` are stubs ("schema migration pending").
- **Code:** `views/CheckDisbursements.php` → `app/pages/check-disbursement-voucher-page.php`. Route `app/routes/check-processing.php` (`/check-processing/...`): `preparation/{bank-accounts,dvs-for-prep,checks,unused-checks/{bankId},cash-availability,check/{id},check/{id}/history,check/{id}/mark-printed,check/{id}/set-status,save}`, `registry/{list,summary,series-list,booklets,add-batch,update-status,{id}}`, `releases/{save,unclaimed,email-log,departments,pending/{deptId},acknowledgment-list,dv-monitoring,bulk-send-notice,bulk-resend-email/{logId},{id}/send-notice|follow-up|set-claimant|acknowledge|update-status|mark-stale|record-dv-return}`, `cancellation/{kpis,lookups,list,cancel,replace,{id},{id}/history}`, `raf/{summary,years,list}`, `print-agent-package`. Service: `app/services/CheckProcessingService.php`. `saveCheck` calls `DisbursementVoucherService::changeStatus(dv,'RELEASED')`.
- **Tables written:** fims.checks, fims.check_register, fims.check_cancellations, fims.check_releases, fims.check_release_email_log, fims.cash_position (`saveCheck` deducts from today's row or inserts one), fims.disbursement_vouchers (status → RELEASED, through the DV service). **Tables read:** fims.bank_accounts, fims.disbursement_vouchers (only FOR_TREASURY rows for preparation), fims.settings_status, fims.budget_allocation + fims.program (program names of a DV's RFAs), fims.cash_position (available_balance), uac.departments.
- **Status workflow:** `checks.status` goes `PREPARED → RELEASED → ENCASHED | OUTSTANDING → STALE`, with `CANCELLED`/`VOIDED` also possible (alter 25 uppercased the values). Release status changes are pushed onto the check (RELEASED or ACKNOWLEDGED → RELEASED, UNCLAIMED → STALE). `check_releases.status` is `PENDING → NOTIFIED → RELEASED → ACKNOWLEDGED`, or `UNCLAIMED`. `check_register.current_status` is one of `UNUSED|ISSUED|ENCASHED|OUTSTANDING|CANCELLED|VOIDED|SPOILED|STALE` (`REGISTER_STATUSES`). Preparing a check moves the DV from FOR_TREASURY to RELEASED.

```mermaid
erDiagram
    checks {
        serial check_id PK
        int bank_account_id FK
        int booklet_id FK "never written"
        varchar check_number "UK with bank_account_id"
        date check_date
        int dv_id FK "only set on replacement"
        varchar dv_number "soft: dv_no"
        varchar payee
        numeric amount
        varchar status
        timestamp printed_at
        int prepared_by
    }
    check_booklets {
        serial booklet_id PK
        int bank_account_id FK
        varchar series
        varchar start_check_no
        varchar end_check_no
        int low_stock_threshold
    }
    check_register {
        serial register_entry_id PK
        int bank_account_id "soft, no FK"
        varchar check_number
        varchar booklet_no
        int check_id "soft, no FK"
        varchar entry_type
        varchar current_status
        varchar voucher_reference
        numeric amount
    }
    check_cancellations {
        serial cancellation_id PK
        int check_id FK "UNIQUE"
        varchar reason
        date cancelled_date
        int replacement_check_id FK
    }
    check_releases {
        serial release_id PK
        int check_id "soft, no FK"
        varchar release_type "DIRECT|EMAIL_NOTICE|REGION"
        varchar claimant_type
        varchar claimant_name
        int department_id FK
        varchar status
        date release_date
        bool dv_returned
    }
    check_release_email_log {
        serial log_id PK
        int release_id "soft"
        int check_id "soft"
        int department_id FK
        varchar recipient_email
        int checks_count
        numeric total_amount
        varchar status "SENT|FAILED"
    }
    bank_accounts {
        serial bank_account_id PK
        varchar account_name
        varchar account_code FK "COA Cash acct"
        varchar rc_id "soft"
        varchar status
    }
    cash_position {
        serial cash_position_id PK
        int bank_account_id "soft"
        date position_date
        numeric closing_balance
        numeric available_balance "generated"
    }
    disbursement_vouchers {
        int dv_id PK
    }
    departments {
        int department_id PK
    }

    bank_accounts ||--o{ checks : bank_account_id
    check_booklets |o--o{ checks : booklet_id
    bank_accounts ||--o{ check_booklets : bank_account_id
    disbursement_vouchers |o--o{ checks : "dv_id FK (rarely set)"
    disbursement_vouchers |o..o{ checks : "soft: dv_number=dv_no"
    checks ||--o| check_cancellations : check_id
    checks |o--o{ check_cancellations : replacement_check_id
    checks |o..o{ check_releases : "soft: check_id"
    checks |o..o{ check_register : "soft: check_id"
    bank_accounts |o..o{ check_register : "soft: bank_account_id"
    check_releases |o..o{ check_release_email_log : "soft: release_id"
    departments |o--o{ check_releases : department_id
    departments |o--o{ check_release_email_log : department_id
    bank_accounts |o..o{ cash_position : "soft: bank_account_id"
```

- **Table notes:**
  - `fims.checks` (`01 - table/28`) is one row per issued check. Alter 21 added FKs to bank_accounts, check_booklets, and disbursement_vouchers. Alter 25 uppercased the status values (default PREPARED). Alter 27 added `printed_at`. `saveCheck` writes only `dv_number` (soft) and leaves `dv_id`/`booklet_id` NULL. `dv_id` is copied only when a replacement is created.
  - `fims.check_booklets` (`01 - table/27`) has its FK added by alter 21 but is never written. The service comment (l.2040) says RAF is computed from check_register instead.
  - `fims.check_register` (`01 - table/34`) is the blank check stock ported from TREASURY. It has no FKs, and its unique key is `(bank_account_id, check_number, COALESCE(booklet_no,''))`. Preparing a check flips the matching UNUSED row to ISSUED and sets its `check_id`.
  - `fims.check_cancellations` (`01 - table/29`) is 1:1 with the cancelled check. `replacement_check_id` points to the new check. Both FKs were added by alter 21.
  - `fims.check_releases` and `fims.check_release_email_log` (`01 - table/38`) are the unified replacement for check_claimant_releases, check_region_releases, and their email logs, which alter 29 (`drop_old_split_release_tables`) drops. The only FK is `department_id` → uac.departments. `check_id`/`release_id` are soft.
  - `fims.bank_accounts` (`01 - table/26`) is shared with Bank Management. Alter 23 added management fields plus bank_account_documents and bank_account_audit_log. Alter 24 renamed `department_id` to `rc_id` VARCHAR(50) with no FK. Alter 31 added `account_code`, an FK to COA (the Cash account for the payment JEV). Tagging now stores `coa_account_id` (+ optional `sl_code`) from the GL / SL picker; `account_code` is set to the SL's code when an SL is picked (else the GL's), and the check and FTLA payment JEVs credit that Cash SL (`POST /bank-management/{id}/tag-account-code` with `{coa_account_id, sl_code}`, same pattern as vendors and accountable officers); an untagged bank stops check preparation with "no Cash account mapped".
  - `fims.cash_position` (`01 - table/35`) is owned by Cash Position. Here it is only read for sufficiency and written as a deduction. `available_balance` is a generated column (`closing_balance - restricted_amount`).
  - `fims.ada_releases` and `fims.official_receipts` are not touched by this module. They are read only by the Journals page (ADADJ/CRDJ).

## Inventory

### IAR Module

- **Status:** Partial — The "Deliveries" tab (PO → DR, IAR, SI, pro-forma JEV) is built. The "Infrastructure" tab shows "coming soon" (`iar-module.php` l.147–150).
- **Code:** `views/IarModule.php` → `app/pages/iar-module.php`. Route `app/routes/po_dr.php`: `GET /po-dr/list|pos|accounts|read|proforma`, `POST /po-dr/add`, `PUT /po-dr/update`, `DELETE /po-dr/delete`. Service: `app/services/PoDrService.php`. Print: `IarPrintService` and the pro-forma JEV print through `/print-preview-readone`.
- **Tables written:** fims.inspection_acceptance_report (only this one). **Tables read:** fims.budget_allocation (`allocation_type='RFA'`, `deleted_at IS NULL`, `po_number`, `line_transaction[].requested_amount` = PO amount, `requesting_rc_id`, `vendor_id`, `created_at` as PO date), fims.responsibility_code, fims.vendors, fims.chart_of_accounts (DR entry accounts, plus the AP `2-01-01-010` title for the pro-forma). It does **not** read fims.purchase_orders.
- **Status workflow:** none. There is no status column. The rules are: DR total ≤ PO balance (PO amount − other DRs), `dr_number` is unique within the PO, serial numbers are unique across all DRs, and items are kept only when the DR total is ≥ 50,000.

```mermaid
erDiagram
    inspection_acceptance_report {
        serial iar_id PK
        varchar iar_number UK
        varchar po_number UK "soft: budget_allocation.po_number"
        varchar si_number
        date si_date
        jsonb line_transaction "DRs: dr_number, delivery_date, total_amount, lines[account_code, amount], items[]"
        int created_by
        timestamptz created_at
    }
    budget_allocation {
        int allocation_id PK
        varchar po_number
        varchar allocation_type "RFA"
        jsonb line_transaction
    }
    property_records {
        serial property_record_id PK
        varchar po_number UK "soft: IAR po_number"
        varchar rc_id FK
        jsonb line_transaction "PIS items"
    }
    chart_of_accounts {
        varchar account_code UK
    }
    responsibility_code {
        varchar rc_id PK
    }
    vendors {
        int vendor_id PK
    }

    budget_allocation |o..o| inspection_acceptance_report : "soft: po_number (RFA)"
    chart_of_accounts |o..o{ inspection_acceptance_report : "soft: line_transaction[].lines[].account_code"
    inspection_acceptance_report |o..o| property_records : "soft: po_number (app-checked)"
    responsibility_code |o--o{ property_records : rc_id
    responsibility_code |o..o{ budget_allocation : "soft: requesting_rc_id"
    vendors |o--o{ budget_allocation : vendor_id
```

- **Table notes:**
  - `fims.inspection_acceptance_report` (`01 - table/25`) has one row per PO. `iar_number` and `po_number` are each UNIQUE. A CHECK requires `line_transaction` to be an array, and there is a GIN index on it. No alters apply.
  - The pro-forma JEV (`GET /po-dr/proforma`) is computed (Dr DR accounts / Cr AP `2-01-01-010`) and is **not** saved to journal_entry_vouchers.
  - `fims.property_records` (`01 - table/34`) belongs to the separate Property Record page (`PropertyRecordService`). It links to the IAR only by `po_number` and an app-side check ("PO is not in the IAR module"). IAR items carry `property_no`/`par_no` text but there is no reverse link.
  - `fims.purchase_orders` and `fims.purchase_order_items` (`01 - table/09`) exist but are not used by this module. Despite its name, "PO" here means an RFA's `budget_allocation.po_number`.

## Monitoring

### COB Monitoring

- **Status:** Built — read-only monitoring of Approved budget requests vs. memo-request drawdowns, with tree views and PDF/XLSX report.
- **Code:** `views/CobPage.php` → `app/pages/cob-page.php` (+ `readone/cob-readone.php`); the reports have their own page, `views/CobReport.php` → `app/pages/cob-report.php` (+ `readone/cob-report-preview-readone.php`). Route `app/routes/cob.php`: `GET /cob/filters`, `/cob/summary`, `/cob/rollup`, `/cob/read/{id}`, `/cob/report` (json/pdf/xlsx). Services `app/services/CobService.php`, `app/services/CobReportService.php` (Dompdf + `XlsxWriter.php`), RC scope via `GlobalService::resolveBudgetReqRcFilter()`.
- **Tables written:** none. **Tables read:** `fims.budget_req`, `fims.budget_req_program`, `fims.budget_req_project`, `fims.budget_line_items`, `fims.budget_req_project_attachment`, `fims.budget_line_item_earmark`, `fims.budget_allocation`, `fims.settings_status`, `fims.program`, `fims.sub_program`, `fims.project`, `fims.type_of_fund`, `fims.component_type`, `fims.chart_of_accounts`, `fims.responsibility_code` (self-join to parent for region), `uac.users` (scope).
- **Status workflow:** none written; only `budget_req` rows with status 'Approved' (status_for='budget_req') are included; earmarks of soft-deleted allocations excluded.

```mermaid
erDiagram
    budget_req {
        varchar budget_reference_number PK
        smallint fiscal_yr FK
        varchar rc_id FK
        int status_id FK "must be Approved"
    }
    budget_line_items {
        int budget_line_item_id PK
        varchar budget_reference_number FK
        int budget_req_project_id FK
        varchar account_id FK
        numeric suggested_amount "Approved Amount"
        numeric adjustment "Revision/Realignment"
        int type_of_fund_id "soft"
        int component_id "soft"
    }
    budget_line_item_earmark {
        int earmark_id PK
        int budget_line_item_id FK
        int allocation_id FK
        numeric amount "RFA/LAA converted"
        numeric original_amount "CBA requested"
        varchar status
        bool balance_applied
    }
    budget_allocation {
        int allocation_id PK
        varchar allocation_type
        timestamp deleted_at
    }
    responsibility_code {
        varchar rc_id PK
        varchar rc_code UK
        varchar parent_rc_id FK
        varchar office_type "regional/district"
    }
    budget_req ||--o{ budget_req_program : "budget_reference_number"
    budget_req_program ||--o{ budget_req_project : "budget_req_program_id"
    budget_req_project ||--o{ budget_line_items : "budget_req_project_id"
    budget_req ||--o{ budget_line_items : "budget_reference_number"
    budget_line_items ||--o{ budget_line_item_earmark : "budget_line_item_id"
    budget_allocation ||--o{ budget_line_item_earmark : "allocation_id"
    responsibility_code ||--o{ budget_req : "rc_id"
    responsibility_code ||--o{ responsibility_code : "parent_rc_id (region)"
    settings_status ||--o{ budget_req : "status_id"
    type_of_fund ||--o{ budget_line_items : "soft: type_of_fund_id"
    component_type ||--o{ budget_line_items : "soft: component_id"
```
- **Table notes:** no own tables. Per line: approved = `suggested_amount`; revision = Σ`amount` of the line's rows in the ledger `fims.budget_line_item_revision_transaction` (`BudgetLineBalanceSql::revisionExpr()`); revised = approved + revision; cba_requested = Σ`amount` of 'active' earmarks (CBA/CFA) + 'converted' RFA/LAA earmarks (`BudgetLineBalanceSql::earmarkAggregateSql()`); rfa_approved / laa_issued = Σ`amount` of 'converted' rows of RFA / LAA allocations; available = remaining = revised − cba (the RFA / LAA page's `unallocated_amount` is the same figure; `CobService::earmarkSql()`/`lineAmountExprs()`, both built on `BudgetLineBalanceSql`). Attachments joined by (`budget_req_program_id`, `project_code`) for a count.

### RFA / LAA Monitoring

- **Status:** Empty placeholder (0-byte page) — `views/RfaLaaMonitoringPage.php` includes `app/pages/rfa-laa-monitoring-page.php`, which is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet.

### Project Costing

- **Status:** Built (2026-12-02) — read-only cost accumulation per Program › Sub-Program › Region › Project; sidebar Monitoring → Project Costing (menu 978).
- **Code:** `app/pages/project-costing-page.php` (view `views/ProjectCostingPage.php`); route `app/routes/project_costing.php` (`GET /project-costing/filters`, `GET /project-costing/summary`, `GET /project-costing/project/{code}`); service `app/services/ProjectCostingService.php`.
- **Tables:** none of its own. **Tables read:** fims.budget_req / budget_req_program / budget_req_project / budget_line_items (approved budget), fims.budget_allocation + budget_allocation_project (Approved RFA / LAA blocks), fims.disbursement_vouchers (`rfa_allocation_ids`, `admin_fee_id`), fims.journal_entry_vouchers / journal_entry_voucher_lines / general_ledger (`project_code`), fims.statement_work_accomplishments, fims.project / program / sub_program / responsibility_code, fims.settings_status, fims.books, fims.chart_of_accounts.
- **Approved Budget:** the project's approved budget lines by COB Monitoring's rule — a CO line once `budget_req.program_submitted_at` is set (the CO side has no review chain; `status_id` stays Draft on a CO-only request), a COE line when `status_id` = Approved (fixed 2026-12-15; it used to need status Approved for both).
- **Figures:** see `ProjectCostingService`'s docblock — a DV over several projects is split by block share; GL cost = posted debit − credit on cost accounts; % Accomplishment (column, as in the IAR module) = the latest SWA.
- **Project window:** the RFA / LAA, DV Billings, JEVs and Accomplishment tabs are paginated (10 rows per page; Accomplishment 5 statements), on the page only — no API or schema change (2026-12-10).

### Project Subsidiary Ledger

- **Status:** Built (2026-12-03) — read-only, system-generated ledger of each project's posted entries by account, Program › Sub-Program › Region › Project, Print / Excel. Page scaffold (`ProjectLedgerPage`, menu) by the team.
- **Code:** `app/pages/project-ledger-page.php`; route `app/routes/project_ledger.php` (`GET /project-ledger/filters`, `GET /project-ledger/summary`, `GET /project-ledger/project/{code}`); service `app/services/ProjectLedgerService.php`.
- **Tables:** none of its own. **Tables read:** fims.general_ledger (`project_code`, `fiscal_yr`, `book_id`), fims.journal_entry_vouchers (`dv_id`), fims.disbursement_vouchers (`rfa_allocation_ids`, `admin_fee_id`), fims.budget_allocation + budget_allocation_project (Approved RFA / LAA blocks), fims.chart_of_accounts, fims.books, plus the Project Costing sources for names / region.
- **Link rule:** a GL line is the project's when it carries `project_code` (infrastructure JEVs) or its JEV is of a DV on the project's RFA / LAA blocks (split by the block's share). Standalone JEVs without a project are not included.

## Registry/NCA

### SARO Registry

- **Status:** Built — The 77 KB page has SARO and NCA tabs (a tree of each SARO with its NCAs) and uses the shared `form/saro-processing-form.php` modal.
- **Code:** `app/pages/saro-registry-page.php` (view `views/SaroRegistryPage.php`) + `app/pages/form/saro-processing-form.php`; routes `app/routes/fund_tracking.php` (`GET /fund_tracking/list`, `GET /fund_tracking/read/{id}`, `POST /fund_tracking/add`, `PATCH /fund_tracking/update/{id}`, `DELETE /fund_tracking/delete/{id}`, `GET /fund_tracking/fund_sourcing_determination`, `POST /fund_tracking/import`), `app/routes/fund_tracking_type.php` (`GET /fund-tracking-type/all`), `app/routes/fiscal_year.php` (`/fiscal_year/all`), upload `POST /upload/file`, `/upload/multi-upload`; services `app/services/fund_trackingServices.php` (FundTrackingServices), `fund_tracking_typeServices.php`, `file_uploadServices.php`.
- **Tables written:** fims.fund_tracking (soft delete via deleted_at), fims.ip_filemeta, fims.file_attachments (supporting docs), fims.agency (it auto-inserts an agency name if missing, `fund_trackingServices.php:503`). **Tables read:** fims.fund_tracking_type, fims.agency, fims.settings_status, fims.fiscal_year, fims.saro_transaction (the SARO ledger, below) with fims.budget_allocation / fims.settings_status for its RFA labels, fmd.supplemental_fund_details (no SQL in the repo).
- **Status workflow:** none on this page (and none for a SARO / Trust Fund / NDRRMC record anywhere since 12-10). `status_id` is an optional settings_status id. The list filters to type SARO/NCA and leaves out Supplemental records (`exclude_supplemental=1`). **The Funding Registry's SARO tab (`fund-registry-page.php`, which sets `$sarSaroSteps = true`) has the Draft → For Approval → Approved / Returned flow — see "SARO Part 2" below.**
- **NCA ↔ JEV — the Journal Entry Voucher is for the NCA** (2026-12-08: moved from the SARO to the NCA; `03 - alter_table/87 - journal_entry_vouchers_add_reference_id.sql`, `journal_entry_vouchers.reference_id`, the NCA number as text — not a link to `fund_tracking`): the Add / Edit JEV form (`journal-entry-voucher.php`, standalone JEVs) has an optional **Reference No.** field, and `FundTrackingServices::attachNcaJevs()` puts `jev_count` and `jevs[]` — the JEVs whose `reference_id` equals the NCA's own number — on every **NCA** row of `GET /fund_tracking/list` and `/read/{id}` (a top-level NCA row and the NCAs inside a SARO's `children[]`; a SARO row carries neither). The Funding Registry offers **Create JEV** on an NCA row (Accounting Department / admin) only while `jev_count` is 0 — it opens `JournalEntryVoucher?new_jev_nca=<NCA number>` with the Reference No. filled in — and View Details of an NCA lists the connected JEVs (each linking to `JournalEntryVoucher?view_jev=<id>&status=<status>`) or says how to connect one. **A SARO no longer needs a JEV before an NCA can be added under it**: the NCA "+" beside a SARO's *NCA Received* amount (`sr_addNcaButton()` / `fr_addNcaButton()`; it opens the NCA form with that SARO picked, and is disabled when the SARO has nothing left to release) always shows (the gate was a UI rule only — `POST /fund_tracking/add` always accepted an NCA under any SARO). The **SARO form** no longer fills its **Amount** from a JEV (`jevLookup()` and its hint are gone; `GET /fund_tracking/jev-amount` stays but no form calls it). The match is by the number text, ignoring case and spaces, so a JEV saved with an NCA number **before that NCA exists** attaches to it the moment it is entered. The JEV form's dropdown suggests only the NCAs that have **no** JEV yet (`GET /voucher/journal-entry/ncas`, fetched on each open; with `?jev_id=` the edited JEV's own NCA stays in) — a suggestion filter, not a constraint: typing the number of an NCA that already has a JEV still saves. Because the JEV holds the number as text, changing an NCA's number later leaves its JEVs with the old text (they no longer count for it), and two NCAs that share a number both list the same JEVs. JEVs saved before the move still carry **SARO IDs** and attach to nothing (no migration was written). Until `87` has run, `jev_count` reads 0.
- **NCA / SARO / Trust Fund / NDRRMC View Details ← Actual Fund Receipts** (2026-12-16, no schema change): `fims.actual_fund_receipts` (`01 - table/65`) keeps `fund_tracking_id` as a soft reference to the NCA (or Trust Fund / NDRRMC) the money was received for. The Funding Registry's `GET /fund_tracking/read/{id}` now also returns, for an **NCA**, a **Trust Fund** and an **NDRRMC** record, their own live receipts (`actual_receipts[]`, `actual_received_total`, `actual_receipt_status`), and for a **SARO** the receipts of the NCAs under it (each with `nca_id` / `nca_reference_id`; Supplemental NCAs left out, like its NCA Releases) — read-only, nothing is copied onto `fund_tracking`, the status stays computed (running total per NCA against its amount). An OR gets none (a receipt is recorded against the fund itself, not its ORs).
- **Actual Fund Receipt ← GL / SL account** (2026-12-17, `02 - alter_table/108 - actual_fund_receipts_add_gl_sl.sql`): `fims.actual_fund_receipts` gains `coa_account_id` (the GL, a `chart_of_accounts.account_id` whose code has 4 segments, e.g. `1-06-03-010`) and `sl_code` (the SL — also an `account_id` — a child of that GL with the 5th segment, e.g. `1-06-03-010-01`), both optional, both `ON DELETE SET NULL` FKs to `fims.chart_of_accounts` — the same convention as `fims.agency` ("96"). The receipt form (`actual-fund-receipt-page.php`) has the Funding Agency page's GL → SL pickers (`GET /agency/gl-options`, `GET /agency/sl-options/{gl}`, `POST /accounting/sl/create`); `POST /actual-fund-receipts/save` takes `coa_account_id` / `sl_code` (blank = none; leaving both keys out keeps what the receipt has; a changed GL without `sl_code` drops the old SL; an account is checked — Active, right shape, SL under that GL, `422` otherwise — only when new or changed), and the list / fund receipts return `gl_account_code|title|status` and `sl_account_code|title|status`. Until alter 108 has run every receipt read fails, and says which file to run. The receipt's View Details shows its GL / SL (and a GL / Sub-Ledger column in the fund's receipt history), and the Funding Registry's View Details "Actual Fund Receipts" table (NCA, SARO, Trust Fund, NDRRMC) has a GL / Sub-Ledger column too — `ActualFundReceiptService::forFunds()` returns `coa_account_id`, `sl_code`, `gl_account_code|title`, `sl_account_code|title` per receipt, and reads the receipts without them (cells show "—") while alter 108 is not applied, so the registry section does not disappear.
- **SARO ledger — what RFAs charge to a SARO** (`fims.saro_transaction`, `01 - table/59 - fims_saro_transaction.sql`; backfill `03 - alter_table/83 - saro_transaction_backfill.sql`, approved RFAs only; `03 - alter_table/86 - saro_transaction_charge_on_approval.sql` re-syncs a ledger filled under the earlier charge-on-attach rule). An RFA that has a SARO on it (the RFA form’s SARO field, `budget_allocation.fund_tracking_id`) takes its amount out of the SARO **when it gets its last approval (status Approved) — not when the SARO is picked** — and **never by rewriting the SARO**: `fund_tracking.amount` stays the original allotment, and each movement is one signed row of the ledger, so **SARO balance = `fund_tracking.amount` + SUM(`saro_transaction.amount`)** (a charge is negative) — the same idea as the budget lines’ `budget_line_item_revision_transaction`. The RFA’s amount is `requested_total`, the sum of the requested amounts of its project blocks. `SaroTransactionService::apply()` is called by `BudgetAllocationService::create()` / `update()` / `delete()` (inside their transaction, through `syncSaroLedger()`) and appends only the **difference** from what the ledger already holds for that RFA, so any edit comes out right: a `CHARGE` when the SARO is attached (or the RFA first gets an amount), an `ADJUSTMENT` when the amount changes, a `REVERSAL` when the SARO is taken off, another SARO is picked (the old one is reversed, the new one charged) or the RFA is deleted. A charge is made **at the RFA’s last approval** (status Approved), not before, and stays until one of those. Rows are append-only (an RFA’s own rows add up to what it charges now, 0 once reversed). An RFA that is more than what is left of its SARO is **refused** at create / save and at every approval (`saroShortfall()`: left = the SARO’s amount less what the OTHER RFAs charged — `SaroTransactionService::chargedByOthers()`), so the balance only goes negative for rows charged before this rule (still red in the register). `fetchSaros()` (`GET /budget_allocation/saros`) adds `charged` and `balance` to each SARO; `FundTrackingServices` adds `rfa_charged` and `saro_balance` to every SARO row of `GET /fund_tracking/list` and `/read/{id}`, and `rfa_transactions[]` (each `{ id, type, amount, remarks, created_at, allocation_id, rfa_no, rfa_status, rfa_deleted, balance_after }`, oldest first) to `/read/{id}`. The register shows them as the **RFA Charged** and **Balance** columns (after *Unreleased*, which is a different figure: the SARO’s amount less its NCAs) and a **SARO Transactions** list in View Details. Until the SQL installer has run, the table is simply absent: every method then does nothing (an RFA still saves, the SARO shows nothing charged) and the backfill posts what was missed. The backfill gives each live RFA that already names a live SARO and has no ledger row one `CHARGE` of its amount.

```mermaid
erDiagram
    fund_tracking ||--o{ saro_transaction : "soft: fund_tracking_id"
    budget_allocation ||--o{ saro_transaction : "soft: allocation_id (the RFA)"
    saro_transaction {
        serial saro_transaction_id PK
        int fund_tracking_id "soft: the SARO"
        int allocation_id "soft: the RFA (NULL on an AUTHORITY row)"
        varchar transaction_type "CHARGE|ADJUSTMENT|REVERSAL|AUTHORITY"
        numeric amount "signed: a charge is negative"
        varchar remarks
        int created_by "soft: uac.users"
        timestamp created_at
    }
```

- **Part 2 — Fund Allocation and Assignment of a SARO, a Trust Fund and an NDRRMC record — NO approval flow / status any more (removed 12-10; it was Draft → For Approval → Approved / Returned: a saved fund is in effect at once, `fund_tracking.status_id` is never written or read for these funds, seed 44 and `status_change_log` rows are left unused)** (the same table and service for the three — a Trust Fund / NDRRMC record's own amount is its Approved Funding Amount and its Part 1 is the funding agreement; the text below says “SARO”: read it as “the fund”. Trust Fund / NDRRMC UI = `form/trust-fund-form.php`, switched on by the host page var `$tfSteps`, set by `fund-registry-page.php`) (`fims.fund_tracking_allocation`, `01 - table/61 - fims_fund_tracking_allocation.sql`; service `app/services/FundTrackingAllocationService.php`, hooked into `FundTrackingServices::create()/update()` through `prepareSaroSave()`; routes in `app/routes/fund_tracking.php`; UI = `form/saro-processing-form.php` two-step mode, switched on by the host page var `$sarSaroSteps`, only `fund-registry-page.php` sets it). Client spec (SARO Registry): Part 1 General Information (Reference No. = the SARO number, Fiscal Year, SARO Date, Fund Source — automatic **NG Support**, SARO Amount, Purpose / Particulars) and Part 2: pick a **Project** (its Program and Sub-Program fill in), **Approved Budget** (read-only, from the COB), a typable **Allocated Amount**, *Add another project*, Supporting Documents, then **Save**.
  - **Table:** one row per project a SARO is assigned to — `fund_tracking_id` (soft link to the SARO), `project_code`, `sub_program`, `approved_budget` (snapshot of the project's COB Approved Amount when the row was saved), `allocated_amount`, `sort_order`, timestamps. No FKs; the rows are replaced as a set on each save. The SARO's own `project_code` / `sub_program` columns follow the first allocation.
  - **Approved Budget (COB)** = the project's **Approved Amount** (`budget_line_items.suggested_amount`, not the revised amount) summed over the Approved budget requests of the SARO's fiscal year, **across every office and fund group** (`CobService::sourcesAndUses()` grouped by project code; `cobBudgets()`; `GET /fund_tracking/project-budgets`). It is shown and checked as it is — not gated on the COB being Approved beyond that, and there is no per-fund-source split. A project with no Approved Amount has no budget and can't be submitted.
  - **Caps (our reading of the spec — confirm with the client):** each allocated amount ≤ that project's Approved Budget **when it has one** (a project with no Approved Budget on the COB for the fiscal year — none, or 0.00 — has no cap since 12-16, at the user's request; it used to be refused); the allocations together ≤ the SARO Amount. Enforced on every save that sends Part 2 (`allocations`). **The Allocated Amount itself is recommended, not required (12-08):** a project may be saved with none (stored `0.00`; the label is plain “Allocated Amount” — no asterisk, no tag — and a card with no amount only shows an amber hint); the caps only apply to amounts that are given, and at least one project is still needed. **The Allocated Amount is the fund's remaining balance (12-08, "SARO 120,000 → allocated 120,000"):** in the forms (`saro-processing-form.php`, `trust-fund-form.php`) the FIRST project card — for a record with no saved amount for it — fills in the fund's Amount by itself and follows it as it is typed until the user types their own (`syncAutoAlloc()`); further projects start blank; a saved amount, 0.00 included, is never overwritten. **And the other way round (12-08, "if change the amount of the allocated it should change also the amount of the saro amount"):** a change the user makes in a project's Allocated Amount sets the fund's Amount to the total of the projects' amounts (`syncAmountFromAllocs()`; one project = its own amount; every keystroke; removing a project that held an amount too; a cleared / 0 total leaves the Amount alone) — a form-only rule, the API stores whatever the save sends. Allocating deducts nothing: the summary no longer has a "Remaining" (Amount − Allocated) — only SARO Amount / Allocated, Allocated going red when the projects add up to more than the Amount — and the COB cap is unchanged (a project whose Approved Budget is lower still has to be lowered by hand). No API / data change: the amount is still stored per project as before.
  - **Status flow — REMOVED 12-10.** There used to be `DRAFT` → `FOR_APPROVAL` → `APPROVED` | `RETURNED` (`fims.settings_status`, `status_for = 'fund_tracking'`, approved by FMD / the admin, every step in `fims.status_change_log`). Now a SARO / Trust Fund / NDRRMC record has no status at all: no Save as Draft, no Submit for Approval, no Approve / Return, no lock, no Status column or filter, no `approved_only` on the summary cards, no `submit` / `approve` / `return` routes. A save that sends Part 2 is held to the caps below the old *submit* rules (at least one project, amounts within the COB Approved Budget and the fund's Amount, and a NEW fund to a complete Part 1 — `FundTrackingServices::prepareSaroSave()`); a save that sends no `allocations` stays as lenient as before. A `status_id` a fund still carries from the old flow is simply ignored (nothing reads it); the optional clean-up is `UPDATE fims.fund_tracking SET status_id = NULL WHERE status_id IN (SELECT id FROM fims.settings_status WHERE status_for = 'fund_tracking')` — not needed.
  - **UI (fund-registry-page.php):** View Details shows the Part 2 table and **Edit** (for FMD / the admin); no Status column / filter on the SARO, Trust Fund and NDRRMC tabs. The form is a stepper (1 General Information → Next → 2 Fund Allocation and Assignment → Save Record; a saved fund shows Next | Update Record on step 1) with a summary strip (Reference No. / SARO Amount / Allocated) and a red card on a project that is over its budget; supporting documents are uploaded **before** the save in this mode, so they travel with it.
  - **Who may manage funds (2026-12-07):** the **Financial Management Department** (the user's RC — `uac.users.rc_id` → `fims.responsibility_code.rc_code` = `35-074-0000000-032`, rc_id `013` here) and the **superadmin** (the built-in administrator, or a level list with `-1`) — `FundTrackingAllocationService::canManageFunds()` (`GlobalService::isFmdUser` / `isSuperAdminUser`; fails closed). They get every action of the Funding Registry: the header "+" New Record, the "+" beside a SARO's NCA / a Trust Fund's OR, Edit and Delete. **Everybody else — Accounting (`012`), every other office, a user with no RC — sees View Details only, except that Create JEV (SARO row) is offered to the Accounting Department (12-08: the user's `rc_code` `35-074-0000000-031` / rc_id `012`) and to the admin / superadmin — not to FMD as such; the JEV page / API keep their own permissions).** The page hides the buttons (`$_fr_canManage` → `FR_CAN_MANAGE` / `FR_CAN_CREATE_JEV`), and the API enforces it: the write routes of `app/routes/fund_tracking.php` answer them 403. The API rule also covers the SARO Registry, Trust Funds, NDRRMC Registry and Supplemental Funds pages (their buttons are still shown; a save there is refused). Side effect: the built-in administrator (id −1, which the route passes as no id) is recognised as superadmin.
  - **Reference ID + Reference No. split — REVERTED (2026-12-10, user request: "return it to original"):** the typed `fund_tracking.reference_no` (`02 - alter_table/97`) is gone again — `02 - alter_table/99` drops it (run it AFTER deploying; 97 stays as history and is harmless to run first). The SARO form, the NCA form's SARO picker (**SARO Reference ID**) and the registry (no Reference No. column / View Details row) are back to the single generated number, called **Reference No.** (OR No. / NCA Number on those types; the Trust Fund / NDRRMC form says Reference ID as before). What changed instead: that number is **editable** (see the next bullet).
  - **Reference No. = generated but editable (2026-12-10):** **(2026-12-16: for a SARO only — an NCA / OR / Trust Fund / NDRRMC record's number is now typed and required, see the "typed, not generated" bullet below.)** `reference_id` is still issued by the API (`<PREFIX>-<FY>-<NNNN>`, `FundTrackingServices::nextReferenceNumber()`) and the forms still SHOW the next number up front, but the field can be typed over (SARO / NCA / OR form and Trust Fund / NDRRMC form). A number left as shown goes back as `reference_id` + `reference_suggested` (the API re-checks it and may issue the next free one); a number typed over it goes as `reference_id` alone and is kept as typed — `create()` refuses it (400) when another non-deleted record already has it (trimmed, case-insensitive), under the same advisory lock as the generator; `update()` takes `reference_id` only when it was changed, refuses a blank one and, for a changed number, the same duplicate. Still no unique index — `referenceTaken()` is the check; existing duplicates are not cleaned up and do not block saving a record with its number unchanged.
  - **Reference No. (typed) on a Funding Registry SARO (2026-12-16):** `fims.fund_tracking.reference_no` VARCHAR(225), `02 - alter_table/107` (also in `01 - table/29`) — free text, optional, **not unique**, never generated, a SARO's only (the SARO form shows it on the Funding Registry host, labelled "Reference No."; the NCA / OR / Trust Fund / NDRRMC forms neither show nor send it). It sits beside the generated `reference_id`, which is unchanged and is labelled "Reference ID" on the SARO form — the labels follow the column names (user request, 2026-12-16: it was the other way round for a few hours). `FundTrackingServices` trims it, stores an empty one as NULL and refuses more than 225 characters; `GET /fund_tracking/list|read` return it. The Funding Registry table has a "Reference No." column right after the SARO ID (SARO and All tabs; a dash for every other row) and View Details has a "Reference No." row. `97` added a column of this name once and `99` dropped it again (12-10) — both stay as history; `107` runs after them and brings it back. **Later the same day:** on the form the Reference No. sits ABOVE the Reference ID, because a NEW Funding Registry SARO's Reference ID (`reference_id`) is now built from it instead of `SARO-<FY>-<NNNN>` — **Reference No. + "-" + the Sub-Program NAME (not its code) of the first project picked in Part 2** (e.g. `DOC-123` + `FOR ISFs Along Danger Zones` → `DOC-123-FOR ISFs Along Danger Zones`; no project yet or a project with no Sub-Program → just the Reference No.; no Reference No. → the generated number as before). It is built in the form (`refComposed()` / `refFollow()`), follows the Reference No. and the project until the user types a number of their own in the Reference ID, and is sent as a typed number — so the API's uniqueness check applies: two SAROs with the same Reference No. and the same Sub-Program are refused. A saved record's number is never rebuilt. No API / SQL change.
  - **NCA / OR / Trust Fund / NDRRMC: the number is typed, not generated (2026-12-16, user request: "remove the NCA Number auto generated, same goes to Trust Fund, NDRRMC and OR"):** the NCA Number, OR No. and the Trust Fund / NDRRMC Reference ID are TYPED on their forms (starred, required, nothing looked up) and saved in the same `fund_tracking.reference_id` column as before — **no new column, no `reference_no`, no copy** (an earlier attempt that kept the typed number in `reference_no` and copied it to `reference_id` was built and reverted the same day). `FundTrackingServices::create()` refuses these four types without a number ("NCA Number is required." …) or with one another record has, never calls the generator for them and ignores `reference_suggested`; the `ncas` / `ors` child lists need a number per item. Only the SARO's Reference ID is still generated (`nextReferenceNumber()`). **No migration (user's choice):** existing NCA / OR / Trust Fund / NDRRMC records keep the `NCA-2026-0001` style number they were given. The Excel imports are not touched.
  - **UPDATE 2026-12-21 — the Nature of Fund is BACK on the Funding Registry's SARO.** `fims.fund_tracking.nature_of_fund_id` (INT4, optional, soft reference to `fims.nature_of_fund`) is re-added by `02 - alter_table/109` (empty after 94 — only the `is_supplemental` records get the SUPPLEMENTAL nature back; a fresh install runs 94 then 109, and the base table file `29` has the column). The API returns it again as `nature_of_fund` { nature_of_fund_id, name }, `add` / `update` accept `nature_of_fund_id` (400 when it matches no row; `''` leaves it, `null` clears it), and an NCA / OR created together with its parent inherits it. The list has one nature filter again (12-21): `GET /fund_tracking/list?nature_of_fund=<id | name | none>` (`none` = records with no nature; an unknown value = an empty list) — it narrows the rows the query returns (with `roots_only`, the roots; their NCAs / ORs are attached unfiltered); the old `exclude_nature_of_fund` / `nature_tree` are not back. A Supplemental fund is still the boolean `is_supplemental`, the nature is only a label. The Funding Registry's **SARO tab** has a Nature of Fund filter box (All / each nature / — None —) that sends it. UI: the SARO form shows the optional field on a host that sets `$sarShowNature` (only `fund-registry-page.php`, which also sets `$sarExcludeNatures = ['SUPPLEMENTAL']`), and that page has a Nature of Fund column (All + SARO tabs), a View Details row and an export column; every other page is as described next. **Run 109 BEFORE deploying the API** (every fund_tracking read selects the column).
  - **No Nature of Fund any more (2026-12-08) — on the registers other than the Funding Registry (see the 12-21 update above):** the Nature of Fund dropdown is off the SARO form (`form/saro-processing-form.php`) and every register (Funding Registry, SARO Registry, NDRRMC Registry, Supplemental Funds, Fund Sourcing Dashboard), and the column itself is gone: `fims.fund_tracking.nature_of_fund_id` is dropped (`02 - alter_table/94`) and the fund-tracking API / service no longer join, filter or return `nature_of_fund`. A Supplemental fund is now the boolean `fims.fund_tracking.is_supplemental` (NOT NULL, default FALSE — `02 - alter_table/93`, which also backfills it from the old SUPPLEMENTAL nature). API: list filters `supplemental=1` / `exclude_supplemental=1` / `supplemental_tree=1`, `fund_sourcing_determination?exclude_supplemental=1`; `add` / `update` accept `is_supplemental`; NCA and OR children inherit it. Host flags on the SARO form: `$sarExcludeSupplemental` (the Parent Fund search skips Supplemental records) and `$sarSupplemental` (Supplemental Funds page only — every record it saves is flagged). The Reference No. is **generated for every new record** (`<PREFIX>-<FISCAL YEAR>-<NNNN>` — SARO / NCA / TF / OR / NDRRMC, running number per prefix and year; soft-deleted and hand-typed numbers in that format are counted so none is reused; taken under an advisory lock in the create transaction) — the forms show it read-only and, on a NEW record, already display the number it would get (`GET /fund_tracking/next-reference` — nothing reserved) and send it back as `reference_id` + `reference_suggested`: `create()` re-checks it under the lock and issues the next free one if it was taken meanwhile (`reference_replaced`); a saved record never sends it; the API still keeps a `reference_id` a request carries without the flag (Excel imports). The Amount auto-fill from a JEV (`GET /fund_tracking/jev-amount`) therefore no longer fires on the form — a new SARO has no ID to look up yet (and since the JEV moved to the NCA the form's JEV code is removed altogether); start the JEV from the NCA's row (**Create JEV**) instead. **Run order:** 93 BEFORE the new API is deployed, 94 AFTER (it deletes the nature data; it refuses to run while 93 has not).
  - **Run:** migrations `61` (table), `44` (seed) are new SQL files — the installer has to be run by the user.
- **NCA Registry — Part 1 General Information (client spec, 12-05)** — no new table or API: an NCA is still a `fims.fund_tracking` row of type NCA whose `parent_id` is its SARO, entered on the same `form/saro-processing-form.php` (`ncaUnderSaro()`, "NCA Details" grid), so the SARO Registry and the Funding Registry both get it. Client field → what the form shows: **NCA Number** (`reference_id`; was "NCA ID"), **NCA Date** (`date`), **SARO Reference ID** (`parent_id`, required — a *select*: the field opens with every SARO (`GET /fund_tracking/list?type=SARO`, read once per open, no Approved-only filter) and typing only narrows it; text that is not picked from the list is dropped), **NCA Amount** (`amount`, must be > 0 and within what the SARO has left — shown live), **Designated Bank** (`bank_account_no` + `bank_account_id`: the same Bank Account No. picker the SARO has, from `fims.bank_accounts`, optional — before this an NCA hid it). The Fiscal Year stays (the form needs it; not in the client's list); Description is still not on an NCA (and there is no Nature of Fund any more). The View Details of an NCA says the same words (NCA Amount / NCA Date / SARO Reference ID / Designated Bank). Fields are in the client's order: number, date, SARO, amount (+ fiscal year), the SARO's balance, bank.

```mermaid
erDiagram
    fund_tracking ||--o{ fund_tracking_allocation : "soft: fund_tracking_id (the SARO)"
    settings_status ||--o{ fund_tracking : "soft: status_id (fund_tracking statuses)"
    fund_tracking_allocation {
        serial id PK
        int fund_tracking_id "soft: the SARO"
        varchar project_code "soft: the COB project"
        varchar sub_program
        numeric approved_budget "COB Approved Amount when saved"
        numeric allocated_amount
        int sort_order
        timestamp created_at
        timestamp updated_at
    }
```

- **Fund Adjustment and Realignment — modify a released funding authority and the fund assignment of its projects, with approval (client spec 12-05)** (`fims.fund_adjustment` / `fund_adjustment_line` / `fund_adjustment_attachment`, `01 - table/62 - fims_fund_adjustment.sql`; `02 - alter_table/90 - saro_transaction_add_authority_type.sql`; service `app/services/FundAdjustmentService.php`; routes `app/routes/fund_adjustment.php`; UI = its own page, the **Fund Adjustment and Realignment** menu item (`views/FundAdjustmentAndRealignmentPage.php` → `app/pages/fund_adjustment_and_realignment_page.php`, JS prefix `fad_`; until 12-08 it was a second tab of `budget-revision-page.php`, which now holds only the Budget Amendments). It is a separate register, and the COB-level Realignment request of the Budget Amendment page is a different thing). The form has two kinds (12-09) — Fund Realignment, and Increase / Reduction in one form whose direction is the **sign of the amount** (12-16: typing `-50,000` makes it a reduction, `50,000` an increase — there is no Increase | Reduction switch any more; the form sends the size of the amount plus the matching `adjustment_type`); the stored `adjustment_type` is still `REALIGNMENT` / `INCREASE` / `REDUCTION`, so no schema change. It **never touches the COB**: approving writes no `budget_*` row (checked by a before / after signature of the COB tables).
  - **The request** — Part 1 General Information: Adjustment Ref. No. (`adjustment_no`, generated: `ADJ-<year of the adjustment date>-<NNNN>`, a per-year running number under `pg_advisory_xact_lock(7731202)`, a deleted number is not reused), Adjustment Date, Adjustment Type (`REALIGNMENT` / `INCREASE` / `REDUCTION`), the funding to amend (`fund_tracking_id`, a soft link — a SARO, Trust Fund or NDRRMC record; its fund source and funding agency are read from it), Reason / Justification, Document Reference No., Supporting Documents (`fund_adjustment_attachment`: an uploaded file under `fund-adjustment-attachments/` or a pasted link). Part 2 Current Funding Status is **not stored while the request is open** — it is read live (and snapshotted into `funding_snapshot` JSONB when the request is approved, which is what the details show afterwards). Part 3 Proposed Adjustment = `fund_adjustment_line` rows: a realignment has a `FROM` and a `TO` line (the TO amount equals the FROM amount, server-side), an increase / reduction one `TARGET` line; each line keeps the project, its sub-program, `current_assignment`, `amount`, the signed `delta` and `revised_assignment` (current − / + the amount).
  - **Fund Transfer, SARO → SARO (12-21)** — a fourth `adjustment_type`, `TRANSFER`, in the same three tables (`02 - alter_table/111 - fund_adjustment_add_transfer.sql`; a fresh database gets it from `01 - table/62`): `fund_adjustment.to_fund_tracking_id` (INTEGER, soft reference like `fund_tracking_id`) = the SARO the funds go TO, `fund_tracking_id` = the SARO they leave; CHECK `chk_fund_adjustment_transfer_to` (a TRANSFER has a `to_fund_tracking_id` different from `fund_tracking_id`, every other type has none); two lines — `FROM` (a project of the first SARO, `delta` −) and `TO` (a project of the second, `delta` +). Number `TRF-<year>-<NNNN>` (its own running number under the same advisory lock). Approving appends **two** `AUTHORITY` rows to `fims.saro_transaction` (− on the SARO it leaves, + on the one it goes to) in one transaction; a project's assignment under a SARO counts the FROM lines of transfers filed on it and the TO lines of transfers filed to it, and `FundTrackingAllocationService::projectsHeld()` gives a TO project to the receiving SARO.
  - **RFA of an Increase / Reduction (12-22)** — `rfa_allocation_id INTEGER` on `fims.fund_adjustment` (`02 - alter_table/112 - fund_adjustment_add_rfa.sql`; a fresh database gets it from `01 - table/62`): the Approved RFA (`fims.budget_allocation.allocation_id`, `allocation_type = 'RFA'`) the request is attached to — `INCREASE` / `REDUCTION` only (the API refuses one on a realignment / transfer; NULL there). Required by the API when an increase / reduction is **submitted**; a draft may be without it, so the column is nullable. Soft reference (no FK, like `fund_tracking_id`), indexed. Display / reference only — an approval does not read it. Checked when the request is saved (must be a live Approved RFA with an RFA No.); the RFA No., payee, particulars and projects shown with the request come from `budget_allocation` (+ `vendors`, `budget_allocation_project`).
  - **Status** is a VARCHAR column with a CHECK (`DRAFT` → `FOR_APPROVAL` → `APPROVED`, or `FOR_APPROVAL` → `RETURNED` → `FOR_APPROVAL`), **not** a `settings_status` row; each step is written with `GlobalService::logStatusChange('fund_adjustment', …)` (the History in the details; Return needs remarks). **Approvers = FMD (`GlobalService::isFmdUser`) and a superadmin**; everyone else files and follows. A draft is lenient, **submit and approve are strict** and re-check against the live data inside a transaction with the funding row locked `FOR UPDATE`.
  - **Eligible fundings** — any SARO, any Trust Fund, any NDRRMC record (12-10: no status gate any more). An NCA and an OR are not.
  - **Fund assignment of a project under a funding** = its **base** (the SARO's Part 2 rows in `fund_tracking_allocation`; a funding with none but a `project_code` is assigned wholly to that project) + the SUM of `delta` of the **APPROVED** adjustment lines. Nothing original is rewritten, so the assignment history stays.
  - **Funding authority** = `fund_tracking.amount` + the SUM of the signed `AUTHORITY` rows of `saro_transaction` (written by `SaroTransactionService::addAuthority()` when an increase / reduction is approved). `fund_tracking.amount` is never rewritten. "Charged" (`chargedBySaro()`) excludes the AUTHORITY rows; the registry's Balance, `GET /budget_allocation/saros` and the RFA picker use `amount + authority_adjustment − charged`; `chargedByOthers()` stays net. A realignment does not change the authority.
  - **Part 2 figures** (`fundingStatus()`): *NCA Issued* = the NCAs under the funding; *Actual Funds Received* = the ORs under a Trust Fund, and for any other funding the NCAs (FIMS keeps no separate receipt of an NCA); *Obligations (RFA)* = what the RFAs charged to the SARO have taken (its ledger — the registry's "RFA Charged"); *Actual Disbursements* = the released vouchers of those RFAs (`StatusOfFundService::fetchStatement()`); *Outstanding AP* = obligations − disbursements (never < 0); *Outstanding CBA Earmarked* = the active earmarks of the CBAs that are parents of the RFAs charged to the SARO; *Funding Balance* = authority − obligations. RFAs charge a SARO only, so for a Trust Fund / NDRRMC record the four RFA-based figures are 0 and `notes[]` says so.
  - **Guards** — a From / reduction amount ≤ that project's current assignment; a reduction ≤ the funding balance (the authority cannot drop below what is obligated); an increase has no cap. Editing a SARO's Part 2 later does not re-cap against adjusted amounts.
  - **Run:** `01 - table/62` and `02 - alter_table/90` are new SQL files — the installer has to be run by the user.

```mermaid
erDiagram
    fund_tracking_type ||--o{ fund_tracking : "soft: tracking_type_id"
    settings_status ||--o{ fund_tracking : "soft: status_id"
    fiscal_year ||--o{ fund_tracking : "soft: fiscal_year"
    fund_tracking ||--o{ fund_tracking : "soft: parent_id (NCA -> SARO)"
    agency ||--o{ fund_tracking : "soft: agency_name = agency.name"
    fund_tracking ||--o{ file_attachments : "soft: multiple_node_id"
    ip_filemeta ||--o{ file_attachments : "soft: node_id = file_node_id"
    fund_tracking {
        serial id PK
        int fiscal_year
        int tracking_type_id
        varchar reference_number
        bool is_supplemental "NOT NULL default false (alter 93; replaces nature_of_fund_id, dropped by alter 94)"
        varchar name
        date date "default CURRENT_DATE"
        numeric amount
        varchar bank_account_no
        varchar agency_name
        varchar fund_source "Trust Fund / NDRRMC: TF_NGA|TF_LGU|NDRRMC|OTHER_EXTERNAL (alter 91)"
        varchar external_fund_name "name of the external fund; only when fund_source = OTHER_EXTERNAL (alter 92)"
        varchar funding_authority_type "MOA|FUND_TRANSFER_AGREEMENT|GRANT_AGREEMENT|OTHERS (alter 91)"
        varchar document_reference_no "the agreement's document reference no. (alter 91)"
        date agreement_date "Date of Agreement (alter 91)"
        bool subject_to_liquidation "NOT NULL default false (alter 91)"
        date liquidation_deadline "only while subject_to_liquidation (alter 91)"
        uuid multiple_node_id
        int status_id
        int parent_id
        int dv_id "soft: the DV this SARO is drawn into (alter 61)"
        int bank_account_id "soft: bank_accounts (alter 61)"
        timestamp deleted_at
    }
    fund_tracking_type {
        serial fund_tracking_type_id PK
        varchar fund_tracking_code "SARO|NCA|TRUST FUND|OR"
        varchar fund_tracking_name
        timestamptz deleted_at
    }
    agency {
        serial agency_id PK
        varchar name UK
        varchar50 acronym "alter 95"
        varchar100 fund_cluster "alter 96, free text"
        varchar10 coa_account_id FK "alter 96 - the GL (chart_of_accounts.account_id)"
        varchar10 sl_code FK "alter 96 - the SL (chart_of_accounts.account_id)"
        bool is_active
    }
    chart_of_accounts {
        varchar10 account_id PK
        varchar30 account_code UK "GL = 4 segments, SL = 5th segment"
        varchar10 parent_account_id FK
    }
    agency }o--o| chart_of_accounts : "coa_account_id = the GL"
    agency }o--o| chart_of_accounts : "sl_code = the SL (an account_id)"
    file_attachments {
        serial id PK
        uuid multiple_node_id
        uuid file_node_id
        uuid node_id UK
    }
    ip_filemeta {
        serial id PK
        varchar document_name
        text link
        uuid node_id UK
    }
```
- **Table notes:**
  - fims.fund_tracking (`01 - table/29`): one table holds SARO, NCA, Trust Fund and OR records, told apart by tracking_type_id. `03 - alter_table/61` adds `dv_id` (the DV a SARO is drawn into — set by the Disbursement Voucher, not this page) and `bank_account_id` (the SARO's bank account by id; `bank_account_no` stays as text). It has **no FOREIGN KEYs**, so the service checks references in code (`validateReferences`). Alter 41 dropped `unreleased` and `sub_program_code` and set `date` to default CURRENT_DATE; both came back: `unreleased` (NUMERIC 18,2, alter 47, backfilled by 48) is a SARO's balance (its amount less its NCAs), kept up to date by `fund_trackingServices::refreshSaroUnreleased()`, NULL on other records; `sub_program` (VARCHAR 225, alter 45) holds a `fims.sub_program.sub_program_code` with no DB FK. Alter 46 renamed `reference_number`/`name` to `reference_id`/`description` (TEXT). `date` is entered on the SARO / NCA / Supplemental form; without one it is the creation day. Other columns: `remarks`, `purpose`, `user_id`, `created_at/updated_at`.
  - fims.fund_tracking_type (`26`): seeded with SARO, NCA, TRUST FUND, OR. Soft delete.
  - fims.nature_of_fund (`27`): seeded with Insertions, Equity, GAAAO, Unprogrammed, SUPPLEMENTAL. **Referenced by fund tracking again (2026-12-21)** — `fund_tracking.nature_of_fund_id` was dropped on 12-08 (`02 - alter_table/94`) and re-added by `02 - alter_table/109`; the Funding Registry's SARO form lists it (`/nature-of-fund/all`), and the table, its API (`/nature-of-fund`) and its settings page stay. What the SUPPLEMENTAL value used to do (route a record to the Supplemental Funds page) is now the boolean `fund_tracking.is_supplemental` (`02 - alter_table/93`, backfilled from the old SUPPLEMENTAL nature; run 93 BEFORE deploying the new API and 94 AFTER).
  - fims.agency (`28`): the pick-list of agencies. fund_tracking stores the agency **name** as text, not agency_id.
  - **fims.agency.bank_account_id (2026-12-21, `02 - alter_table/110 - agency_add_bank_account_id.sql`)** — the Funding Agency's optional **bank account**: INTEGER, a REAL foreign key to `fims.bank_accounts(bank_account_id)` ON DELETE SET NULL (index `idx_agency_bank_account_id`). Set on the Funding Agency page (Add / Edit → "Bank Account", a searchable list of `GET /bank-management/all`); `AgencyServices::checkBank()` refuses an unknown account. The register rows carry `bank_account_number` / `bank_account_name` / `bank_name` / `bank_account_type` (joined); `/agency/all` (public) carries only the id. The Trust Fund / NDRRMC form shows the picked agency's account (read-only) and saves just the id on the fund record as `fims.fund_tracking.bank_account_id` (the column that has been there since alter 61 — a soft reference like the other fund_tracking references, no constraint added); `fund_tracking` reads join `fims.bank_accounts` and return `bank_account` { bank_account_id, account_number, account_name, bank_name, account_type } (null when none), which View Details shows. The fund record keeps ITS OWN id: changing an agency's account later does not rewrite fund records already saved. Run alter 110 BEFORE deploying the API (agency reads/writes select the column).
  - fims.agency (`28`, + `02 - alter_table/95` and `96`) is also the **Funding Agency** master (the sample data is the client's 20 funding agencies plus NDRRMC (the Funding Agency of the NDRRMC records — 12-10), seed `04 - seed_data/48 - agency_funding_agencies.sql`, names exactly as the client wrote them; it replaced the old seed 47 = the 40 UACS departments, which it retires: deleted, or kept Inactive when a fund record names one; an agency that already exists is kept as it is; each of the 20 with no GL/SL also gets GL = Accounts Payable `2-01-01-010` and a NEW sub-ledger under it titled with the agency name (`chart_of_accounts`, the next `-NN`; an unused same-title one is reused), so the seed is safe to re-run), `acronym`, `fund_cluster` (free text; the old `uacs_code` was dropped by alter `98`, 12-10 — nothing read it) and the agency's **GL / SL taken from the chart of accounts by account code, with no tables of their own**: `coa_account_id` → `fims.chart_of_accounts.account_id` of a 4-segment account (the General Ledger, e.g. `1-06-03-010`) and `sl_code` → the `account_id` of a child of it with the 5th segment (the Subsidiary Ledger, e.g. `1-06-03-010-01`) — the same convention as `fims.vendors` / `bank_accounts`; both FKs are `ON DELETE SET NULL`, both optional, checked by `AgencyServices::checkLedgers()`. `fims.sl_masters` / `sl_details` stay retired (alter 37): the sub-ledger *is* a chart-of-accounts child row. A rename cascades to `fund_tracking.agency_name`; delete is refused while a fund record names it. (An earlier draft kept `fims.agency_gl_account` / `agency_sl_account` link tables; alter 96 drops them if a database has them.)
  - fims.ip_filemeta / fims.file_attachments (`17`, `18`): a generic attachment store. A record's documents are grouped by `multiple_node_id`.

### Check Registry

- **Status:** Empty placeholder (0-byte page) — `app/pages/check-registry-page.php` is 0 bytes and `views/CheckRegistryPage.php` only includes it.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet for this page. Related tables do exist: `fims.check_register` (`01 - table/34`, header: "Backs the Check Disbursement Voucher module's 'Check Registry' tab"), `fims.checks` (`28`) and `fims.check_booklets` (`27`). They are used by `CheckProcessingService.php` and `CashPositionService.php`, not by this page.

### Accountable Forms Registry

- **Status:** Empty placeholder (0-byte page) — `app/pages/accountable-forms-registry-page.php` is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet. Nearest related table: `fims.official_receipts` / `official_receipt_lines` (`01 - table/40`), which backs the CRDJ tab on the Journals page, not this registry.

## Reports

### FMR

- **Status:** Built — generated on demand, **nothing is stored**. Seven reports (Funds Raised by Source, Funds Obligated and Balances by Source, Funds Obligated by Use, Funds Disbursed by Use, Funds Raised vs Target, Status of Funds, Status of Corporate and Other Receipts) over the COB's Approved budget requests, for a Fiscal Year range; preview, print preview, print, and export to PDF / Excel. The old FMR's saved history and status workflow are not part of it. See `system_docs/modules/FMR.md` — in particular **Funds Raised is the Revised Amount** (nothing records funds raised apart from the budget).
- **Code:** `views/FmrPage.php` → `app/pages/fmr-page.php` (+ `readone/fmr-preview-readone.php`, `window.fmrPreview`). Route `app/routes/fmr.php`: `GET /fmr/options`, `/fmr/summary`, `/fmr/report` (json / pdf / xlsx). Service `app/services/FmrService.php` (Dompdf + `XlsxWriter.php`), built on `CobService::rollup()` (layouts `fund_source` and the new `use`; the new `fiscal_yr_from` / `fiscal_yr_to` filter), RC scope via `GlobalService::resolveBudgetReqRcFilter()`.
- **Tables:** none of its own — no FMR table. It reads what the COB reads: `fims.budget_req` and its programs / projects / `fims.budget_line_items`, `fims.budget_line_item_earmark` (RFA Approved / LAA Issued), `fims.budget_allocation` + `fims.disbursement_vouchers` (disbursement).

### Remittance List (Deductions)

- **Status:** Built — about the taxes that will be remitted to BIR, nothing else. A **Year** filter and then a **Month** filter (the voucher's DV date; the Month list always has January to December and the page opens on the current month; the Year list has the years that have taxes plus the current year — no "all years"; a month without any tax reads "No taxes withheld") drive the page: a summary of **what will be paid** (the total and per tax, with the rates), the single **Create DV** button, and the tax lines behind that amount (grouped by tax). There is no Remitted list: once the month's taxes are in a Remittance DV they leave the list (the page then reads "Nothing left to remit"), and the DV — with who holds it — is under **Summary of Tax Deductions**. A header button **Summary of Tax Deductions** opens a window on the page's month **in detail** — the month's totals (total withheld, to remit, not released yet, each with its number of vouchers; the tables below still split every amount into remitted / to remit / not released yet), each tax **by ATC code and rate** with the ATC description (vouchers, tax base, tax withheld and the same split — BIR's withholding returns and the quarterly alphalist are organized by ATC; the VAT and Penalty Tax deductions have no ATC code and are listed by rate), each **vendor** (the payees the BIR 2307s are issued to, with the TIN on record — the vendor's own, else the voucher's, the same rule as the 2307 — each tax, the total and the split; a payee with a creditable ATC line but no TIN is flagged, because the 2307 and the alphalist require it) and the **remittance DVs** already made for it; every breakdown adds up to the month's total. Retention, Advance Recoupment and Other deductions are not remitted to BIR and are not on the page; vouchers not yet released are only mentioned as an amount ("not released yet — a follow-up DV can pay it"). A voucher appears from `FOR_TREASURY` (Accounting's approval has posted its journal entry, so the amounts are payables) and stays through `RELEASED`; cancelled / rejected / not-yet-approved vouchers and payroll deductions (`PAYROLL_*`, which belong to the payroll Deductions & Remittances page) are left out. Each line is tagged `WITHHELD` (voucher approved, payment not yet released), `READY` (voucher released — can be remitted), `IN_DV` (a Remittance DV exists and is still in process), `REMITTED` (that DV was `RELEASED`) or `NOT_REMITTED` (Retention and Advance Recoupment, which are not paid to an agency).
- **Remittance summary and the one Create DV:** BIR is paid once a **month**, like the paper "Remittance of Withholding Taxes withheld for the month of …" DV — **one DV for the whole month: every BIR tax (EWT, Withholding VAT, Penalty Tax) of every vendor.** There is no tax and no vendor to pick. For the selected month the top panel shows what is ready to remit (the vouchers are `RELEASED` and in no Remittance DV yet — the headline amount), a tile per tax with its rates, and a single **Create DV** button (disabled when nothing is ready). It opens the **new-DV form right on the Remittance List page** (the Voucher page's own form partial `app/pages/voucher/form.php`, included by the page; `vf_openForDvRemit(period)`), filled from `GET /remittance-list/dv-data/{period}`. The form's "Vouchers paid" list shows each source DV as a row with its tax / ATC lines as children. Claimant = BIR (every one of these taxes is posted to a BIR payable, so the claimant follows from the account), particulars "Remittance of Expanded Withholding Taxes, Withholding VAT and Penalty Tax withheld for the month of …" with the breakdown by tax and rate (1% / 2% / 5% / 10% / 15% for EWT) and the vendors each amount was withheld from, amount = the month's total, a read-only Accounting entries table (account, title, Dr/Cr), entry Dr each liability account (Due to BIR `2-02-01-010` / Value Added Tax Payable `2-02-01-120`) and Cr Cash in Bank `1-01-02-020` (no payment entry follows: nothing routes through Accounts Payable), no RFA. **Who creates it:** Accounting Department staff (`uac.users.rc_id` 012) and the superadmin — the same rule as the payroll remittance DV, since it is not an Originating DV (no RFA, no vendor, it pays every office's withholding at once). Creating, editing and submitting are checked on the server (`RemittanceListService::canCreateDv()`, used by `DisbursementVoucherService::create()/update()/changeStatus()` and by the form fill `GET /remittance-list/dv-data`, which answers 403); the other levels that can open the page only read it and see a note instead of the Create DV button. **No FMD step:** there is nothing to obligate, so the form's button is "Save & Submit to Accounting" and the DV goes DRAFT → `FOR_ACCOUNTING` (`DisbursementVoucherService::transitionsFor()`), then Division Manager → Department Manager → Treasury as for any DV (a remittance DV already in `FOR_FMD_REVIEW` from before can still be approved by FMD). Accounting reviews it and saves it as a draft or submits it; the save (`POST /voucher/add`, `remit_period`) creates the DV, and the page then reloads and the panel shows the new DV number. `Voucher?remit_period=YYYY-MM` opens the same form on the Voucher page. The month is the voucher's DV date. Saving the DV links every open voucher of that month and tax (`DisbursementVoucherService::create()/update()` → `RemittanceListService::validateLink()` / `syncLink()`); the DV's Amount must equal the month's open total, and editing a saved DV keeps exactly the vouchers it already has. A voucher released after the DV was made is paid by a follow-up Create DV for that month. **BIR 2307:** the Certificate of Creditable Tax Withheld at Source is the payee's, for the *source* voucher the tax was withheld from (the withholding agent gives it to each payee within 20 days after the quarter ends, or on request — RR 2-98 §2.58), so the remittance DV, which pays BIR, has none of its own. It is reached from the remittance flow instead: the remittance DV's view and the Create DV form's "Vouchers included" list show each source voucher with a **BIR 2307** link, which opens the same preview as the voucher's own BIR 2307 button (`Bir2307PrintService`, one certificate per voucher). The page's lists have no 2307 column. Only creditable ATC lines have one: `WV…` (withholding VAT) is not on a 2307, and the VAT and Penalty Tax deduction lines carry no ATC code. Note: every ATC line is counted as "Withholding Tax (EWT)" in the summary, including `WB…` percentage-tax and `WV…` codes, which BIR remits on other returns (1600-PT / 1600-VT) — a known simplification. Cancelling or deleting the Remittance DV frees its vouchers (`releaseDv()`), a rejected one keeps them. Retention, Advance Recoupment and Other deductions are listed but not remitted this way (their payee is not BIR). Not built: the "Due from Other Funds" split for other funds' books, and the Payroll column of the paper form (payroll tax is remitted from the payroll page).
- **Code:** `views/RemittanceListPage.php` → `app/pages/remittance-list-page.php`. Route `app/routes/remittance_list.php`: `GET /remittance-list/by-dv` (the default "By voucher" view — one entry per voucher with its matching deduction / ATC lines under `items`, paginated by voucher, plus totals), `GET /remittance-list/list` (the flat "By deduction" view, paginated by line), `GET /remittance-list/all` (the flat CSV export), `GET /remittance-list/periods` (the Month filter's options), `GET /remittance-list/summary` (the month's remittance summary), `GET /remittance-list/taxes?scope=OPEN|REMITTED` (the tax lines of the two tabs), `GET /remittance-list/tax-summary?period=YYYY-MM` (the Summary of Tax Deductions of one month, in detail) and `GET /remittance-list/dv-data/{YYYY-MM}` (Remittance DV form fill); the list routes also take `period=YYYY-MM` (the page itself reads `periods`, `summary`, `taxes` and `tax-summary`). Service: `app/services/RemittanceListService.php` (`fetchByDv`, `fetchAlls`, `fetchPeriods`, `fetchSummary`, `fetchMonthDetail`, `fetchTaxLines`, `dvData`, `validateLink`, `syncLink`, `releaseDv`, `isRemittanceDv`, `forDv`). A voucher's own status is `NOT_REMITTED` when none of its lines is remittable, else `READY` while anything is left to remit on a released voucher, else `WITHHELD`, `IN_DV` or `REMITTED`. The service does nothing (and Create DV reports a general error) until the link table script has been run.
- **Tables read:** `fims.disbursement_voucher_deductions` (`01 - table/21`), `fims.disbursement_voucher_atc_lines` (`22`), `fims.deduction_types` (`20`), `fims.atc_codes` (`17`), `fims.disbursement_vouchers`, `fims.settings_status`, `fims.chart_of_accounts`. **Tables written:** `fims.dv_deduction_remittances` (`01 - table/54` — one row per source voucher + tax: `source_dv_id`, `type_key` EWT|VAT|PENALTY_TAX, `remit_dv_id`, `amount`; unique per source voucher + type, so the one monthly Remittance DV has many rows — a voucher with both a withholding tax and a VAT has two; both DV foreign keys cascade on delete), written when a Remittance DV is saved.

## Ledgers

### General Ledger

- **Status:** Built — a read-only ledger card for one account, or all accounts, with a running balance. The GL table itself is written by DV/JEV posting.
- **Code:** `views/GeneralLedgerPage.php` → `app/pages/general-ledger-page.php`. Route `app/routes/general_ledger.php`: `GET /general_ledger/ledger` (`fetchGeneralLedger`/`fetchAllGeneralLedgers`) — an SL (leaf child) account's postings now roll up into its GL account (`glRollupCte()`; each line carries `sl_account_code`), and `GET /general_ledger/ledger-sl?account_code=` (`fetchGlSubLedgers`) returns every SL under one GL account with its own postings and running balance, plus the GL account's direct postings (the page's click-a-GL-code popup, with expand / collapse). It also uses `/books/all`, `/chart_of_accounts/all`, `/fiscal_year/all`, and print via `GeneralLedgerPrintService` (type GL — NHA Form No. 11, one account / book / year: Beginning Balance from `fims.opening_balances`, monthly lines per journal CKDJ / CRDJ / ADADJ / GJ resolved from each JEV, Closing Entry, Ending Balance) — the SL popup's Print SL uses `SubsidiaryLedgerPrintService` (type SL). Service: `app/services/GeneralLedgerService.php`. Posting is `postJev()` (l.106) and `reverseJev()` (l.179).
- **Tables written:** none from this page. fims.general_ledger is written by `postJev`/`reverseJev`, called from DV `changeStatus` (→FOR_TREASURY / FOR_TREASURY→CANCELLED), `changeJevStatus` (→POSTED), and `postStandaloneJev`. **Tables read:** fims.v_journals (general_ledger + journal_entry_vouchers + disbursement_vouchers + chart_of_accounts + books), fims.chart_of_accounts (account_type for debit/credit-normal sign), fims.books, fims.fiscal_year.
- **Status workflow:** none of its own. Rows are insert-only and are never updated. A reversal inserts swapped rows with `reversed_gl_id` set, and the JEV status moves POSTED → REVERSED.

```mermaid
erDiagram
    general_ledger {
        serial gl_id PK
        int jev_id FK
        int jev_line_id FK "unique WHERE reversed_gl_id IS NULL"
        varchar account_code FK
        varchar rc_id FK
        int book_id FK
        smallint fiscal_yr "copied from JEV"
        date posting_date
        numeric debit "one-sided CHECK"
        numeric credit
        varchar reference_no "jev_no or jev_no-REV"
        int reversed_gl_id FK "self"
        varchar source_module
        varchar doc_ref_no
    }
    journal_entry_vouchers {
        int jev_id PK
    }
    journal_entry_voucher_lines {
        int jevl_id PK
    }
    chart_of_accounts {
        varchar account_code UK
    }
    responsibility_code {
        varchar rc_id PK
    }
    books {
        int book_id PK
    }

    journal_entry_vouchers ||--o{ general_ledger : jev_id
    journal_entry_voucher_lines ||--o{ general_ledger : "jev_line_id (1 original + 0..1 reversal)"
    chart_of_accounts ||--o{ general_ledger : account_code
    responsibility_code |o--o{ general_ledger : rc_id
    books |o--o{ general_ledger : book_id
    general_ledger |o--o| general_ledger : reversed_gl_id
```

- **Table notes:**
  - `fims.general_ledger` (`01 - table/38`) has one row per posted JEV line. The CHECK constraint `chk_general_ledger_one_sided` allows debit or credit, never both. Alter 30 added `book_id` (FK books). Alter 31 added `source_module` and `doc_ref_no`. The original `sl_code`/`sl_detail_id` FKs to sl_masters/sl_details were removed by alter 37's `DROP TABLE ... CASCADE`, but the columns remain and postJev still copies them from the JEV line.
  - `fims.v_journals` (`05 - views/01`, re-created identically by alter 38) has one row per GL line with jev_no, dv_no, account_title, and book_name. `sl_name` and `sl_detail_name` are hard-coded to NULL.
  - `fims.books` (`01 - table/41`) seeds 5 books: MAIN-OFFICE, CISFA, NGC, MPLC, PPMO. `chart_of_accounts.books` (alter 39) is an unrelated comma-separated text tag (e.g. "MO, CISFA") and is not an FK.

### Subsidiary Ledger

- **Status:** Built (read-only) — An SL is a bottom-level chart_of_accounts row: `parent_account_id IS NOT NULL` and it has no children. There are no SL tables.
- **Code:** `views/SubsidiaryLedgerPage.php` → `app/pages/subsidiary-ledger-page.php`. Routes: `GET /general_ledger/subsidiary-ledger` (`GeneralLedgerService::fetchSubsidiaryLedger`/`fetchAllSubsidiaryLedgers`, l.741/806) and `GET /voucher/sl-codes` (`DisbursementVoucherService::fetchSlCodes`, l.534). `GET /voucher/sl-codes/{sl_code}/details` always returns `[]` (l.561). Print uses `SubsidiaryLedgerPrintService`.
- **Tables written:** none. **Tables read:** fims.v_journals (filtered by `account_code = <SL leaf account>`), fims.chart_of_accounts (self-join on `parent_account_id` for the leaf test and the parent's account_type), fims.books, fims.fiscal_year.
- **Status workflow:** none.

```mermaid
erDiagram
    chart_of_accounts {
        varchar account_id PK
        varchar account_code UK
        varchar account_title
        varchar account_type
        varchar parent_account_id FK "self; leaf = SL"
        varchar status
    }
    general_ledger {
        serial gl_id PK
        varchar account_code FK "SL = leaf account_code"
        varchar sl_code "legacy, unused for SL report"
        numeric debit
        numeric credit
    }
    vendors {
        int vendor_id PK
        varchar coa_account_id FK "COA account_id"
        varchar sl_code "soft: COA account_id of AP child"
    }
    chart_of_accounts |o--o{ chart_of_accounts : parent_account_id
    chart_of_accounts ||--o{ general_ledger : account_code
    chart_of_accounts |o--o{ vendors : coa_account_id
    chart_of_accounts |o..o{ vendors : "soft: vendors.sl_code = account_id"
```

- **Table notes:**
  - `fims.chart_of_accounts` is shared. The SL hierarchy is `parent_account_id` → `account_id` (VARCHAR(10)). Alter 36 added `account_purpose`, and alter 39 added `books`.
  - `fims.sl_masters` and `fims.sl_details` (`01 - table/23/24`) are DROPPED by alter 37. Alter 20 (`sl_masters_set_account_code`) is therefore moot.
  - `fims.vendors`: `03 - alter/50` added `coa_account_id` (FK to COA `account_id`, ON DELETE SET NULL) and `sl_code` (soft link to a COA child `account_id`). The DV readone uses this to credit the vendor's AP sub-ledger account.

### Journals

- **Status:** Built (read-only) — It has four tabs: GJ (from the GL), and CKDJ, ADADJ, and CRDJ (each read from its own source table, not the GL).
- **Code:** `views/JournalsPage.php` → `app/pages/journals-page.php`. Route `app/routes/general_ledger.php`: `GET /general_ledger/journals` (`fetchJournals`, paged, from v_journals), `GET /general_ledger/ckdj` (`fetchCkdj`), `GET /general_ledger/adadj` (`fetchAdadj`), `GET /general_ledger/crdj` (`fetchCrdj`). Service: `GeneralLedgerService`.
- **Tables written:** none. **Tables read:** fims.v_journals, fims.checks, fims.ada_releases, fims.official_receipts, fims.official_receipt_lines, fims.disbursement_vouchers (joined by `dv_no = dv_number`), fims.journal_entry_vouchers (`dv_id`, book_id, jev_no), fims.bank_accounts, fims.chart_of_accounts, fims.books, fims.fiscal_year.
- **Status workflow:** none. It displays `checks.status` and `ada_releases.status` (RELEASED|CANCELLED).

```mermaid
erDiagram
    ada_releases {
        serial ada_id PK
        varchar ada_no UK
        date ada_date
        varchar dv_number "soft: dv_no"
        int bank_account_id FK
        varchar payee
        numeric amount
        varchar status "RELEASED|CANCELLED"
    }
    official_receipts {
        serial receipt_id PK
        varchar or_no UK
        date or_date
        smallint fiscal_yr
        varchar payor_name
        varchar debit_account_code FK
        numeric total_amount
        int book_id FK
    }
    official_receipt_lines {
        serial line_id PK
        int receipt_id FK
        int line_number
        varchar account_code FK
        numeric amount
    }
    checks {
        int check_id PK
        varchar dv_number "soft: dv_no"
        int bank_account_id FK
        numeric amount
    }
    disbursement_vouchers {
        int dv_id PK
    }
    journal_entry_vouchers {
        int jev_id PK
    }
    general_ledger {
        int gl_id PK
    }
    bank_accounts {
        int bank_account_id PK
    }
    chart_of_accounts {
        varchar account_code UK
    }
    books {
        int book_id PK
    }

    official_receipts ||--o{ official_receipt_lines : "receipt_id (cascade)"
    chart_of_accounts ||--o{ official_receipt_lines : account_code
    chart_of_accounts |o--o{ official_receipts : debit_account_code
    books |o--o{ official_receipts : book_id
    bank_accounts |o--o{ ada_releases : bank_account_id
    bank_accounts ||--o{ checks : bank_account_id
    disbursement_vouchers |o..o{ ada_releases : "soft: dv_number"
    disbursement_vouchers |o..o{ checks : "soft: dv_number"
    disbursement_vouchers |o--o{ journal_entry_vouchers : dv_id
    journal_entry_vouchers ||--o{ general_ledger : "jev_id (GJ via v_journals)"
```

- **Table notes:**
  - `fims.ada_releases` (`01 - table/39`) records ADA payments. It has no `book_id`; the book is read through the JEV. No code in `app/` inserts into it.
  - `fims.official_receipts` and `fims.official_receipt_lines` (`01 - table/40`) record collections and are not posted to the GL. Alter 30 added `official_receipts.book_id`. No code in `app/` inserts into either table.
  - CKDJ and ADADJ join `journal_entry_vouchers ON jev.dv_id = d.dv_id` without filtering on `jev_type`.

### Trial Balance

- **Status:** Built (read-only) — per-account debit / credit totals from the `fims.v_trial_balance` view.
- **Code:** `views/TrialBalancePage.php` → `app/pages/trial-balance-page.php`. Route: `GET /general_ledger/trial-balance` (`GeneralLedgerService::fetchTrialBalance`, l.539, with `attachAccountGroups` doing a recursive CTE up `parent_account_id` for the major/sub group headers).
- **Tables written:** none. **Tables read:** fims.v_trial_balance (general_ledger grouped by fiscal_yr, book_id, and account, FULL OUTER JOINed with fims.opening_balances so a year's beginning balances are included; balance = debit − credit — `05 - views/01`, kept in sync with `03 - alter_table/56`), fims.chart_of_accounts (recursive), fims.books, fims.fiscal_year.
- **Status workflow:** none.

```mermaid
erDiagram
    general_ledger {
        serial gl_id PK
        varchar account_code FK
        smallint fiscal_yr
        int book_id FK
        numeric debit
        numeric credit
    }
    chart_of_accounts {
        varchar account_id PK
        varchar account_code UK
        varchar account_title
        varchar account_type
        varchar parent_account_id FK
    }
    books {
        int book_id PK
    }
    chart_of_accounts ||--o{ general_ledger : account_code
    chart_of_accounts |o--o{ chart_of_accounts : parent_account_id
    books |o--o{ general_ledger : book_id
```

- **Table notes:**
  - `fims.v_trial_balance` (`05 - views/01`) groups by fiscal_yr, book_id, book_name, account_code, account_id, account_title, and account_type. The service re-aggregates across books when no book filter is given. Reversal rows are included, so they net out.

## Accounts Set-up

### Program

- **Status:** Built — The page does CRUD on fims.program.
- **Code:** `app/pages/program-page.php`; `app/routes/program.php` (`GET /program/next-code`, `/program/all`, `/program/list`, `/program/read/{code}`, `POST /program/add`, `PUT /program/update/{code}`, `DELETE /program/delete/{code}`); `app/services/ProgramService.php`.
- **Tables written:** fims.program (hard DELETE). **Tables read:** fims.project (the delete guard counts child projects, `ProgramService.php:167`).
- **Status workflow:** none.

```mermaid
erDiagram
    program ||--o{ sub_program : "program_code"
    program ||--o{ project : "program_code"
    sub_program ||--o{ project : "sub_program_code"
    program {
        varchar64 program_code PK
        varchar program_name
    }
    sub_program {
        varchar64 sub_program_code PK
        varchar sub_program_name
        varchar64 program_code FK
    }
    project {
        varchar30 project_code PK
        varchar project_name
        varchar64 program_code FK
        varchar64 sub_program_code FK
    }
```
- **Table notes:**
  - fims.program (`01 - table/03`): a natural-key PK (program_code). It has no status or audit columns.
  - fims.project (`04`): alter `01 - project_add_sub_program_code` added `sub_program_code` with an FK. Alter 14 widened `project_code` to VARCHAR(30). Alters 11 and 15 widened program_code and sub_program_code to VARCHAR(64).

### Sub Program

- **Status:** Built — The page does CRUD, plus a batch add of several sub-programs under one program.
- **Code:** `app/pages/sub-program-page.php`; `app/routes/sub_program.php` (`GET /sub_program/next-code|all|list|read/{code}`, `POST /sub_program/add`, `POST /sub_program/add-with-items` (createBatch), `PUT /sub_program/update/{code}`, `DELETE /sub_program/delete/{code}`), plus `GET /program/all`; `app/services/SubProgramService.php`.
- **Tables written:** fims.sub_program. **Tables read:** fims.program.
- **Status workflow:** none.

```mermaid
erDiagram
    program ||--o{ sub_program : "program_code"
    sub_program ||--o{ project : "sub_program_code"
    program {
        varchar64 program_code PK
        varchar program_name
    }
    sub_program {
        varchar64 sub_program_code PK
        varchar sub_program_name
        varchar64 program_code FK "NOT NULL"
    }
    project {
        varchar30 project_code PK
        varchar64 sub_program_code FK
    }
```
- **Table notes:**
  - fims.sub_program (`01 - table/10`): the child of program. "add-with-items" inserts several sub-programs at once, not projects.

### Chart of Accounts

- **Status:** Built — The page does CRUD, toggles status and filters by region/project scope. A soft delete sets status to Inactive.
- **Code:** `app/pages/chart-of-accounts-page.php`; `app/routes/chart_of_accounts.php` (`GET /chart_of_accounts/all`, `/chart-of-accounts/my-scope|all|regions|projects|list|read/{id}`, `POST /chart-of-accounts/add`, `PUT /chart-of-accounts/update/{id}`, `PATCH /chart-of-accounts/{id}/toggle-status`, `DELETE /chart-of-accounts/delete/{id}`); `app/routes/accounting.php` (`GET /accounting/coa/search`, `/accounting/sl/by-account`, `/accounting/sl/search`, `POST /accounting/sl/create`); services `app/services/ChartOfAccountsService.php`, `app/services/AccountingService.php`.
- **Tables written:** fims.chart_of_accounts. The delete is a soft delete that sets status = 'Inactive' (`ChartOfAccountsService.php:285`). `AccountingService::createChildAccount` inserts SL rows. **Tables read:** fims.responsibility_code (the regions lookup), fims.project (the projects lookup).
- **Status workflow:** `status` is 'Active' or 'Inactive', switched by toggle-status.

```mermaid
erDiagram
    chart_of_accounts ||--o{ chart_of_accounts : "parent_account_id (GL -> SL)"
    responsibility_code ||--o{ chart_of_accounts : "region_code -> rc_code"
    project ||--o{ chart_of_accounts : "project_code"
    chart_of_accounts ||--o{ vendors : "coa_account_id"
    chart_of_accounts ||--o{ vendors : "soft: sl_code = account_id"
    books ||--o{ chart_of_accounts : "soft: books (comma-separated codes)"
    chart_of_accounts {
        varchar10 account_id PK
        varchar30 account_code UK
        varchar account_title
        varchar account_type
        varchar10 parent_account_id FK
        bool posting_allowed
        varchar status "Active|Inactive"
        varchar30 region_code FK
        varchar30 project_code FK
        bool for_budget_proposal
        varchar100 account_purpose
        varchar255 books
    }
    responsibility_code {
        varchar10 rc_id PK
        varchar30 rc_code UK
        varchar rc_name
    }
    project {
        varchar30 project_code PK
        varchar project_name
    }
    books {
        serial book_id PK
        varchar code UK
        varchar name
    }
    vendors {
        serial vendor_id PK
        varchar10 coa_account_id FK
        varchar100 sl_code
    }
```
- **Table notes:**
  - fims.chart_of_accounts (`01 - table/06`): a self-referencing tree.
    - **An SL is a leaf child** created by `/accounting/sl/create`. The child gets account_id = MAX(numeric id) + 1, account_code = parent code + `-NN`, posting_allowed = TRUE and the parent's account_type (`AccountingService.php:111-161`).
    - Alter `01 - chart_of_accounts_add_region_project` added `region_code` (FK to responsibility_code.**rc_code**, ON DELETE SET NULL) and `project_code` (FK to project, ON DELETE SET NULL).
    - Alter 12 added `for_budget_proposal` (and seeded it TRUE for a list of codes). Alter 36 added `account_purpose`. Alter 39 added `books` (comma-separated text).
    - Other column: `source_document`.
    - The old `sl_masters` / `sl_details` tables were dropped by alter 37.

### Responsibility Center

- **Status:** Built — The page does CRUD, toggles status and hard-deletes.
- **Code:** `app/pages/responsibility-center-page.php`; `app/routes/responsibility_center.php` (`GET /responsibility-center/all|list|read/{id}`, `POST /responsibility-center/add`, `PUT /responsibility-center/update/{id}`, `PATCH /responsibility-center/{id}/toggle-status`, `DELETE /responsibility-center/delete/{id}`); `app/services/ResponsibilityCenterService.php`.
- **Tables written:** fims.responsibility_code. **Tables read:** fims.responsibility_code (the parent picker).
- **Status workflow:** `status` is 'Active' or 'Inactive'.

```mermaid
erDiagram
    responsibility_code ||--o{ responsibility_code : "parent_rc_id"
    responsibility_code ||--o{ chart_of_accounts : "rc_code = region_code"
    responsibility_code ||--o{ users : "rc_id (uac.users)"
    responsibility_code ||--o{ bank_accounts : "soft: rc_id"
    responsibility_code {
        varchar10 rc_id PK
        varchar30 rc_code UK
        varchar rc_name
        varchar10 parent_rc_id FK
        varchar office_type
        varchar status "Active|Inactive"
        varchar source_document
        bool is_budget_holding_rc
    }
    chart_of_accounts {
        varchar10 account_id PK
        varchar30 region_code FK
    }
    users {
        int user_id PK
        varchar10 rc_id FK
    }
    bank_accounts {
        serial bank_account_id PK
        varchar50 rc_id
    }
```
- **Table notes:**
  - fims.responsibility_code (`01 - table/07`): a self-referencing tree. No alters touch its columns.
  - Alter `09 - users_replace_rc_code_with_rc_id` gave `uac.users` an `rc_id` FK to this table (ON DELETE SET NULL) and dropped `users.rc_code`.
  - budget_allocation.requesting_rc_id also points here (alter 14). That table is out of scope for this file.

### Banks Accounts

- **Status:** Built — The page covers the list, stats, dormancy alerts, create/update, status change and Google Drive document links.
- **Code:** `app/pages/bank-management-page.php` (view `views/BankManagementPage.php`); `app/routes/bank-management.php` (`GET /bank-management/stats|list|dormancy-alerts|lookup/responsibility-centers|lookup/fund-sources|{id}|{id}/documents`, `POST /bank-management/store|{id}/update|{id}/status|{id}/documents/link|{id}/documents/remove`); `app/services/BankManagementService.php`.
- **Tables written:** fims.bank_accounts, fims.bank_account_documents (link insert and hard DELETE), fims.bank_account_audit_log (CREATE / UPDATE / STATUS_CHANGE with before/after JSONB). **Tables read:** fims.responsibility_code. The fund-sources lookup is a `SELECT DISTINCT fund_source` from bank_accounts itself.
- **Status workflow:** `status` is ACTIVE, DORMANT or CLOSED (`BankManagementService.php:86`). `is_active` is kept in sync (TRUE only when ACTIVE). A "dormancy alert" is an ACTIVE account whose last_transaction_date is 300-365 days old.

```mermaid
erDiagram
    bank_accounts ||--o{ bank_account_documents : "bank_account_id"
    bank_accounts ||--o{ bank_account_audit_log : "soft: bank_account_id"
    responsibility_code ||--o{ bank_accounts : "soft: rc_id"
    bank_accounts {
        serial bank_account_id PK
        varchar account_name
        varchar account_number
        varchar bank_name
        varchar account_type
        varchar account_classification
        varchar fund_source "free text"
        varchar50 rc_id
        bool is_main_depository
        numeric current_balance
        date last_transaction_date
        varchar status "ACTIVE|DORMANT|CLOSED"
    }
    bank_account_documents {
        serial document_id PK
        int bank_account_id FK
        varchar link_name
        varchar gdrive_link
        int added_by
    }
    bank_account_audit_log {
        serial log_id PK
        int bank_account_id
        varchar action "CREATE|UPDATE|STATUS_CHANGE"
        jsonb before_data
        jsonb after_data
        int performed_by
    }
    responsibility_code {
        varchar10 rc_id PK
        varchar rc_name
    }
```
- **Table notes:**
  - fims.bank_accounts (`01 - table/26`): base columns are account_name, account_number, bank_name, office_type, department_type, current_balance, is_active, created_by and timestamps.
    - Alter 23 added account_type, account_classification, bank_branch, fund_source, department_id, is_main_depository, date_opened, last_transaction_date and status.
    - Alter 24 dropped the uac.departments FK and renamed department_id to **rc_id VARCHAR(50)**. **No FK was re-added.** The column is wider than responsibility_code.rc_id (VARCHAR(10)).
    - It is also referenced by fund_transfers (real FK) and by cash_position, check_register and bank_transactions (soft links).
  - fims.bank_account_documents (created in alter 23): has a real FK to bank_accounts. Rows are hard-deleted on remove.
  - fims.bank_account_audit_log (created in alter 23): **has no FK constraint**, only an index on bank_account_id.

### Vendors

- **Status:** Built — The page does list, stats, create and update. It has no delete endpoint; status is used instead.
- **Code:** `app/pages/vendors-page.php`; `app/routes/vendor.php` (`GET /vendors/types|all|list|read/{id}`, `POST /vendors/add`, `PUT /vendors/update/{id}`); `app/services/VendorService.php`.
- **Tables written:** fims.vendors. **Tables read:** fims.vendor_types, fims.chart_of_accounts (joined twice: `c` on coa_account_id = GL and `s` on sl_code = SL, `VendorService.php:105-106`).
- **Status workflow:** `status` is ACTIVE or anything else (inactive). A NULL status counts as ACTIVE.

```mermaid
erDiagram
    vendor_types ||--o{ vendors : "vendor_type"
    chart_of_accounts ||--o{ vendors : "coa_account_id (GL)"
    chart_of_accounts ||--o{ vendors : "soft: sl_code = account_id (SL)"
    vendors {
        serial vendor_id PK
        varchar vendor_code UK
        varchar vendor_name
        varchar20 vendor_type FK
        varchar tin
        varchar tax_classification
        bool is_vat_registered
        varchar bank_name
        varchar bank_account_number
        varchar status "ACTIVE default"
        varchar10 coa_account_id FK
        varchar100 sl_code
    }
    vendor_types {
        serial vendor_type_id PK
        varchar20 vendor_type UK
        text description
        bool is_active
    }
    chart_of_accounts {
        varchar10 account_id PK
        varchar30 account_code UK
        varchar account_title
        varchar10 parent_account_id FK
    }
```
- **Table notes:**
  - fims.vendors (`01 - table/08`): the FK on vendor_type points to vendor_types.**vendor_type** (a text natural key), not to its id. Alter `03 - alter/50` added `coa_account_id` (FK to chart_of_accounts.account_id, ON DELETE SET NULL) and `sl_code` VARCHAR(100). `sl_code` has no FK but holds a chart_of_accounts.account_id (the SL child).
  - fims.vendor_types (`07`): seeded with SUPPLIER, CONTRACTOR, CONSULTANT, SERVICE_PROVIDER, EMPLOYEE.

### Fund Source

- **Status:** Empty placeholder (0-byte page) — `app/pages/fund-source-page.php` is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet. "Fund source" exists today only as free-text columns: `bank_accounts.fund_source` (alter 23), `disbursement_vouchers.fund_source` and `fund_transfers.fund_source_id` (an INTEGER with no target table). `shared.fund_sources` (from TREASURY) does not exist here (`BankManagementService.php:13-17`, `CashPositionService.php:22`).

### Program Sources

- **Status:** Empty placeholder (0-byte page) — `app/pages/program-sources-page.php` is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet. `budget_line_items.program_source_code` and `program_uses` were added in alters 17/18 and dropped again in alter 22.

### Accountable Officer

- **Status:** Empty placeholder (0-byte page) — `app/pages/accountable-officer-page.php` is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet. Nothing in `_assets/sql` mentions accountable officers.

### Payroll Setup

- **Status:** Built — the catalogue of payroll items: list with KPIs and filters, add, edit (item code is fixed once saved). No delete: an item used by a payroll can only be set INACTIVE. Below it, **De Minimis Limits**: the de minimis benefits and their editable tax-exempt limits (add / edit inline).
- **Code:** `app/pages/payroll-setup-page.php` + `app/pages/form/payroll-form.php`; `app/routes/payroll_setup.php` (`GET /payroll-setup/list|accounts|read/{id}`, `POST /payroll-setup/add`, `PUT /payroll-setup/update/{id}`, `GET /payroll-setup/de-minimis`, `POST /payroll-setup/de-minimis/add`, `PUT /payroll-setup/de-minimis/update/{id}`); `app/services/PayrollSetupService.php`.
- **Tables written:** fims.payroll_items; fims.payroll_de_minimis_benefits; fims.chart_of_accounts (only when an item is saved with a 5th / 6th-part sub-ledger account that does not exist yet — created with the item, removed again if the item fails). **Tables read:** fims.chart_of_accounts.
- **Status workflow:** `status` ACTIVE | INACTIVE. An item's **category** (EARNING / DEDUCTION / REFUND / EMPLOYER_SHARE) decides how its amounts count and the side it posts to (DEDUCTION = credit, the others = debit).
- **Used by:** Payroll Management — `item_code` is the column name in the payroll import form.

```mermaid
erDiagram
    chart_of_accounts ||--o{ payroll_items : "account_code"
    payroll_de_minimis_benefits ||--o{ payroll_items : "de_minimis_id"
    payroll_items {
        serial payroll_item_id PK
        varchar60 item_code UK "= import column name"
        varchar150 item_name
        varchar20 category "EARNING | DEDUCTION | REFUND | EMPLOYER_SHARE"
        varchar20 tax_treatment "annualization: TAXABLE | NON_TAXABLE | DE_MINIMIS | BENEFIT_90K | CONTRIBUTION | WITHHOLDING_TAX | NONE"
        int de_minimis_id FK "when DE_MINIMIS"
        varchar30 account_code FK "nullable until set"
        int sort_order
        varchar20 status "ACTIVE | INACTIVE"
    }
    chart_of_accounts {
        varchar30 account_code UK
        varchar account_title
        bool posting_allowed
    }
    payroll_de_minimis_benefits {
        serial de_minimis_id PK
        varchar30 code UK
        varchar150 name
        numeric limit_amount "exempt amount"
        varchar5 limit_per "MONTH (x12) | YEAR"
        varchar20 status "ACTIVE | INACTIVE"
    }
```
- **Table notes:**
  - fims.payroll_de_minimis_benefits (`01 - table/57`, also adds `payroll_items.de_minimis_id`): seeded rice 2,000 / month, uniform 7,000, cash gift / SRI / PEI 5,000, loyalty 10,000 a year (client worksheet values, to be confirmed); re-running keeps edited limits.
  - fims.payroll_items (`01 - table/48`): FKs from `03 - alter_table/37` — `account_code` → chart_of_accounts.account_code, `created_by` / `updated_by` → uac.users. `tax_treatment` (default NONE) says how the item counts in the year-end tax annualization (Payroll Setup's **Tax Treatment** dropdown; seeded for the 108 import columns at the end of `04 - seed_data/19`).

### Payroll Management

- **Status:** Built (import only) — imports the monthly employee payroll (the payroll office's form `_shared/template/MONTHLY-PAYROLL-TEMPLATE.xlsx`) and keeps one summary row per month. Tabs: **Payroll Imports** (preview → import / replace, list with Month, Year, Import Date, Status, Total Payroll Amount = gross and one action — **Create DV** / **View DV**; the month name is plain text — the records window and Delete Import were removed from the page, though the `records`, `record-items` and `delete` routes remain), **Year-to-Date Report** (Fiscal Year + Month / Whole Year, loads on filter change; one row per month — employees, gross, deductions, refunds, net, employer share; **Export CSV** calls `ytd?detail=employees` for one row per employee with a TOTAL row; **GCG Quarter** + **GCG Report** opens the GCG Quarterly Report (client template) for the fiscal year — `GcgReportPrintService`, print type GCG, PDF + Excel, see PRINT-FORMS.md), **File Template** (steps card, readiness banner, employee-details and searchable amount-columns tables vs Payroll Setup, download the blank form). No DV is created here.
- **Code:** `app/pages/payroll-page.php` (PayrollPage); `app/routes/payroll_management.php` (`GET /payroll-management/list|records/{periodId}|record-items/{id}|ytd|annualization|template-columns|template|available|dv-data/{periodId}`, `POST /payroll-management/preview|import|annualize`, `DELETE /payroll-management/delete/{periodId}`); `app/services/PayrollManagementService.php`.
- **Tables written:** fims.payroll_periods (one per month, created when missing; `prepared_at` / `prepared_by` = import date / user), fims.payroll_employees (employees not in the directory yet; existing ones unchanged), fims.payroll_records (one per employee per month, category totals), fims.payroll_record_items (one per employee per item with an amount). **Tables read:** fims.payroll_items, fims.chart_of_accounts, fims.disbursement_vouchers + fims.settings_status (DV link), uac.users.
- **Annualization tab (year-end tax on compensation):** **Annualize** (`annualize()`) rebuilds `fims.payroll_annualization` (`01 - table/56`, one row per employee per fiscal year, UNIQUE (fiscal_yr, employee_id)) from every payroll line of the year by its item's `tax_treatment` (signed by category): gross, non-taxable (PERA, de minimis up to each benefit's limit in fims.payroll_de_minimis_benefits, 13th month & other benefits up to ₱90,000, contributions), taxable income, tax due (TRAIN 2023 table, `annualTax()`), tax withheld, adjustment and status UNDERPAID / OVERPAID / CORRECT (the December adjustment is shown, not applied). Each row prints the employee's **BIR 2316** (`Bir2316PrintService`, see PRINT-FORMS.md).
- **Import rules:** each amount column must match an ACTIVE Payroll Setup item code (quotes from the HRIS export ignored); a column with amounts and no item, a repeated employee no. or a non-numeric value stops the import. Inactive items are skipped. A month already imported is replaced only on request, and never while a live DV uses it or the period is LOCKED / CLOSED.
- **Status workflow (summary):** Imported → DV Created (every record linked to a non-cancelled DV) / Partly in a DV. Derived from `payroll_records.disbursement_voucher_id`, not stored.
- **DV link:** the list's **Create DV** opens Disbursement Voucher (`Voucher?payroll={payroll_period_id}`) with a new DV for the month; **View DV** opens its DV (`Voucher?dv={dv_id}`). On the DV form the month sits in the Vendor dropdown's "Payroll (imported months)" group (months no live DV uses); picking it fills claimant, particulars, account, gross, deductions and the accounting entry (Dr expense accounts, Cr deduction accounts, Cr Accounts Payable 2-01-01-010 for the net pay; employer share not included). Saving sets `payroll_records.disbursement_voucher_id`; cancelling or deleting the DV clears it. Choosing None or a vendor instead clears everything the month filled.

```mermaid
erDiagram
    payroll_periods ||--o{ payroll_records : "payroll_period_id"
    payroll_employees ||--o{ payroll_records : "employee_id"
    payroll_records ||--o{ payroll_record_items : "payroll_record_id (cascade)"
    payroll_items ||--o{ payroll_record_items : "payroll_item_id"
    chart_of_accounts ||--o{ payroll_record_items : "account_code (snapshot)"
    disbursement_vouchers ||--o{ payroll_records : "disbursement_voucher_id"
    payroll_periods {
        serial payroll_period_id PK
        smallint fiscal_yr "UK with payroll_month"
        smallint payroll_month "1-12 (13 = year-end)"
        varchar100 period_name
        date period_start_date
        date period_end_date
        varchar20 status "OPEN | LOCKED | CLOSED"
        timestamp prepared_at "import date"
        int prepared_by FK "importer"
    }
    payroll_employees {
        serial employee_id PK
        varchar50 employee_no UK
        varchar last_name
        varchar first_name
        varchar middle_name
        varchar full_name "generated"
        varchar department
        varchar employment_status
    }
    payroll_records {
        serial payroll_record_id PK
        int payroll_period_id FK "UK with employee_id"
        int employee_id FK
        numeric total_earnings
        numeric total_deductions
        numeric total_refunds
        numeric total_employer_share
        numeric gross_amount "generated = total_earnings"
        numeric net_amount "generated = earnings + refunds - deductions"
        varchar20 status "DRAFT on import"
        int disbursement_voucher_id FK "payroll DV"
    }
    payroll_record_items {
        serial payroll_record_item_id PK
        int payroll_record_id FK "UK with payroll_item_id"
        int payroll_item_id FK
        numeric amount
        varchar30 account_code FK "snapshot of the item's account"
    }
    payroll_items {
        serial payroll_item_id PK
        varchar60 item_code UK
        varchar20 category
        varchar30 account_code FK
    }
    disbursement_vouchers {
        serial dv_id PK
        varchar dv_no UK
    }
    chart_of_accounts {
        varchar30 account_code UK
    }
```
- **Table notes:**
  - fims.payroll_periods (`01 - table/44`), fims.payroll_employees (`42`), fims.payroll_records (`45`), fims.payroll_record_items (`49`); FKs from `03 - alter_table/36` and `/37`. `03 - alter_table/38` regenerates `gross_amount` / `net_amount` from the category totals (the old `regular_pay` … `other_income` columns stay, deprecated).
  - `03 - alter_table/36` also added `disbursement_vouchers.payroll_record_id` (FK → payroll_records); this module does not use it — a payroll DV covers a whole month, so the link is kept on the records side.
  - fims.payroll_deduction_types (`43`, 12 seeded rows) and fims.payroll_deductions (`46`) belong to the earlier payroll design (fims.payroll_remittances, `47`, is used by [Remittance](#remittance)); `payroll_record_items` replaces payroll_deductions (see alter 38's clean-up note). The routes in `app/routes/payroll.php` that read them are not registered (the file returns a closure that `app/api.php` never calls).
  - The payroll DV's deductions use fims.deduction_types `PAYROLL_GSIS`, `PAYROLL_PHILHEALTH`, `PAYROLL_PAGIBIG`, `PAYROLL_WTAX`, `PAYROLL_OTHER` (`04 - seed_data/08`); until that seed is run they show under OTHER.

### Remittance

- **Status:** Built — one page for the payroll **deductions and their remittance** (menu "Remittance", page title "Deductions & Remittances"). Each imported payroll month is listed **per agency** (GSIS, BIR, PhilHealth, Pag-IBIG, Other Payables; NHA receivables such as the housing loan are shown but not remitted) with the employee share, government share and total to remit; the agency name opens its items and per-employee amounts. Months are listed one row each (expandable, one open at a time; hint shows the payroll DV / RFA for reference) with the agencies inside. Every agency is paid through its own **Remittance DV** (claimant = the agency) in the normal DV flow — no Schedule step, no RFA, and no dependency on the payroll DV.
- **Code:** `app/pages/remittance-page.php` (RemittancePage); `app/routes/deduction_remittance.php` (`GET /deduction-remittance/list|detail/{periodId}/{agency}|dv-data/{id}`, `POST /deduction-remittance/start-dv` (`{payroll_period_id, agency}` — creates or reuses the agency row and returns its id for `Voucher?remittance={id}`), `POST /deduction-remittance/{id}/unschedule|confirm`); `app/services/DeductionRemittanceService.php`. DV side: `app/pages/voucher.php` (`Voucher?remittance={id}`), `app/pages/voucher/form.php` (`vf_openForRemittance()`), `DisbursementVoucherService` (no RFA for a remittance DV; link / unlink on save, cancel, delete).
- **Tables written:** fims.payroll_remittances (one live row per month per agency, created when Accounting clicks Create DV), fims.status_change_log (`status_for` = payroll_remittance). The Remittance DV itself is a normal fims.disbursement_vouchers row (+ its JEV). **Tables read:** fims.payroll_periods, fims.payroll_records, fims.payroll_record_items, fims.payroll_items, fims.payroll_employees, fims.chart_of_accounts, fims.disbursement_vouchers + fims.settings_status, fims.checks (check no. of the released DV).
- **Status workflow:** per agency — **Pending** (no row, or a row without a live DV) → Create DV (Accounting only; `start-dv` stores the row as SCHEDULED, meaning "has / gets a DV") → **DV in process** (claimant = agency, amount = total to remit, **no RFA** — the government share is budgeted with the payroll's RFA; vendor / PO, address, RFA and deductions are hidden on the form; entry Dr the "Due to …" payables + Dr the government-share expense / Cr Accounts Payable) → FMD → Accounting → FOR_TREASURY (entry posts; the payables clear) → Treasury check = DV RELEASED + payment JEV posted automatically = **Remitted** (shows the check no.) → **Confirm Receipt** (agency OR; Treasury or Accounting) = **Confirmed**. Cancelling / deleting the remittance DV returns the agency to Pending. Per month (derived): Pending (no agency has a DV) → In process → Remitted (all agencies) → Confirmed (all agencies). Stored statuses are SCHEDULED / CONFIRMED / CANCELLED — "DV in process" and "Remitted" are read from the linked DV.
- **Agency of an amount** (by the payroll item's account): 2-02-01-020 / 5-01-03-010 / 5-01-03-040 → GSIS (premiums, loans, government share, ECC) · 2-02-01-040 / 5-01-03-030 → PhilHealth · 2-02-01-030 / 5-01-03-020 → Pag-IBIG · 2-02-01-010 → BIR · 1-… → NHA receivable (not remitted) · everything else → Other Payables. Employee share = DEDUCTION − REFUND on the payable; a deduction on an expense account (5-…, e.g. leave without pay) only reduces salary and is not remitted.

```mermaid
erDiagram
    payroll_periods ||--o{ payroll_remittances : "payroll_period_id"
    disbursement_vouchers ||--o| payroll_remittances : "disbursement_voucher_id (remittance DV)"
    payroll_periods ||--o{ payroll_records : "payroll_period_id"
    payroll_records ||--o{ payroll_record_items : "amounts per item (agency by account)"
    payroll_remittances {
        serial payroll_remittance_id PK
        int payroll_period_id FK
        varchar30 remittance_agency "GSIS | BIR | PHILHEALTH | PAGIBIG | OTHERS"
        numeric total_amount "employee + government share at scheduling"
        date due_date
        varchar20 remittance_status "SCHEDULED | CONFIRMED | CANCELLED"
        int disbursement_voucher_id FK "remittance DV"
        date remittance_date "DV release date"
        varchar remittance_no "check no."
        varchar remittance_receipt_no "agency OR"
        date receipt_date
        varchar tax_return_form "1601-C for BIR"
    }
    disbursement_vouchers {
        serial dv_id PK
        varchar dv_no UK
        varchar claimant_name "the agency"
    }
    payroll_periods {
        serial payroll_period_id PK
        smallint fiscal_yr
        smallint payroll_month
    }
```
- **Table notes:**
  - fims.payroll_remittances (`01 - table/47`): FKs from `03 - alter_table/36` (period, DV, users) and `/37` (payroll_item_id, not used — one row per agency). `due_date` was added for this page (structure file + ALTER). `deduction_type_id`, `is_consolidated` (always TRUE here), `amount_remitted` / `amount_pending` (set at confirmation) are the original columns.

### Fidelity Bond

- **Status:** Empty placeholder (0-byte page) — `app/pages/fidelity-bond-page.php` is 0 bytes.
- **Code:** none — the page file is 0 bytes.
- **Tables:** No tables yet.

## Fund Sourcing

### Fund Sourcing Dashboard

- **Status:** Partial — The SARO/NCA/Trust/Supplemental figures are live. The Fund Transfer / Borrowing card and tab are static sample data (`FSD_STATIC`): the page calls `/fund_transfer/summary` and `/fund_transfer/list`, and **neither route exists**.
- **Code:** `app/pages/fund-sourcing-dashboard-page.php`; `app/routes/fund_tracking.php` (`GET /fund_tracking/dashboard`, `GET /fund_tracking/list`), `/fiscal_year/all`; `app/services/fund_trackingServices.php`.
- **Tables written:** none. **Tables read:** fims.fund_tracking, fims.fund_tracking_type, fims.agency, fmd.supplemental_fund_details (for supplemental totals), fims.fiscal_year.
- **Status workflow:** none.

```mermaid
erDiagram
    fund_tracking_type ||--o{ fund_tracking : "soft: tracking_type_id"
    fund_tracking ||--o| supplemental_fund_details : "soft: fund_tracking_id (fmd schema)"
    fund_tracking {
        serial id PK
        int fiscal_year
        int tracking_type_id
        bool is_supplemental "NOT NULL default false (alter 93; replaces nature_of_fund_id, dropped by alter 94)"
        numeric amount
        varchar agency_name
        int parent_id
        int dv_id "soft: the DV this SARO is drawn into (alter 61)"
        int bank_account_id "soft: bank_accounts (alter 61)"
        timestamp deleted_at
    }
    fund_tracking_type {
        serial fund_tracking_type_id PK
        varchar fund_tracking_code
    }
    supplemental_fund_details {
        int fund_tracking_id UK
        varchar status
        numeric budgetary_requirement
    }
```
- **Table notes:**
  - The dashboard payload (`government_funds`, `special_funds`) is computed from fund_tracking by type and nature (`fund_trackingServices.php` ~1000-1060).
  - No `cross_access_funds` is computed because `treasury.fund_transfers` does not exist (`routes/fund_tracking.php:361`). fims.fund_transfers (FTLA) does exist but is not wired to the dashboard.

### Supplemental Funds

- **Status:** Built — a flat list of fund_tracking rows with is_supplemental = TRUE (`supplemental=1`; the host sets `$sarSupplemental = true`, so every record saved there is flagged). It reuses `form/saro-processing-form.php` and the 1:1 supplemental details block. That details table has no DDL in the repo.
- **Code:** `app/pages/supplemental-funds-page.php` + `app/pages/form/saro-processing-form.php`; `app/routes/fund_tracking.php` (`list`, `read/{id}`, `add`, `update/{id}`, `delete/{id}`, `GET /fund_tracking/supplemental_status_summary`), `/fund-tracking-type/all`, `/fiscal_year/all`, `/upload/*`; `app/services/fund_trackingServices.php`.
- **Tables written:** fims.fund_tracking, fmd.supplemental_fund_details (upsert, `fund_trackingServices.php:1399`), fims.ip_filemeta, fims.file_attachments. **Tables read:** fims.fund_tracking_type, fims.settings_status, shared.v_rc_regions (validates regional_office; no SQL in the repo).
- **Status workflow:** `supplemental_fund_details.status` goes IN_PROCESS → AT_NDRRMC → AT_OP → APPROVED / DENIED. A record with no details row counts as IN_PROCESS (`fund_trackingServices.php:50, 1190-1204`).

```mermaid
erDiagram
    fund_tracking_type ||--o{ fund_tracking : "soft: tracking_type_id (SARO|NCA|OR)"
    fund_tracking ||--o{ fund_tracking : "soft: parent_id"
    fund_tracking ||--o| supplemental_fund_details : "soft: fund_tracking_id (UNIQUE)"
    v_rc_regions ||--o{ supplemental_fund_details : "soft: regional_office = rc_name"
    fund_tracking ||--o{ file_attachments : "soft: multiple_node_id"
    fund_tracking {
        serial id PK
        int fiscal_year
        int tracking_type_id
        varchar reference_number
        bool is_supplemental "NOT NULL default false (alter 93; replaces nature_of_fund_id, dropped by alter 94)"
        numeric amount
        uuid multiple_node_id
        int status_id
        int parent_id
        int dv_id "soft: the DV this SARO is drawn into (alter 61)"
        int bank_account_id "soft: bank_accounts (alter 61)"
        timestamp deleted_at
    }
    supplemental_fund_details {
        int fund_tracking_id UK
        varchar status "IN_PROCESS|AT_NDRRMC|AT_OP|APPROVED|DENIED"
        varchar regional_office
        numeric budgetary_requirement
        date date_received
        date date_forwarded_ndrrmc
        int days_fmd
        date date_forwarded_op
        int days_ndrrmc
        date date_approved_op
        int days_op
        int days_total
    }
    fund_tracking_type {
        serial fund_tracking_type_id PK
        varchar fund_tracking_code
    }
    v_rc_regions {
        varchar rc_name
    }
    file_attachments {
        serial id PK
        uuid multiple_node_id
    }
```
- **Table notes:**
  - fmd.supplemental_fund_details: the columns are inferred from `SUPPLEMENTAL_FIELDS` in `fund_trackingServices.php:52-64`. **There is no CREATE TABLE in `_assets/sql`.** Its reads are wrapped in try/catch, so the page works without it.
  - shared.v_rc_regions: also missing from the SQL.

### Trust Funds

- **Status:** Built — One tree table, no tabs (like the SARO / NCA register): each Trust Fund is a parent row with its ORs as children (OR.parent_id → Trust Fund); an OR recorded with no Trust Fund is a row of its own, tagged "OR · no Trust Fund" (the list is asked for `type=TRUST_FUND&type=OR&roots_only=1` without `root_type`, so it comes back as a top-level record). The *Total Records* card counts the trust funds; *Total OR Amount* includes ORs with no trust fund and says how many. Export is for Trust Funds only. It uses two modals: `form/trust-fund-form.php` and `form/saro-processing-form.php` (held to the OR type — `$sarAllowedTypes = ['OR']`: with one allowed type the *Tracking Type* field is not shown, OR is selected automatically; the OR form has no *Bank Account No.* and never sends it (there is no Nature of Fund any more); its Parent Fund field is the *Trust Fund*, disabled once set — an OR with no trust fund keeps it enabled so one can be picked). The Trust Fund form's **Fiscal Year** is a typed 4-digit year (digits only, 1900–2200), not a pick from `fims.fiscal_year` — a new entry starts at the current year. Entries are made the way the SARO / NCA register makes them, with no "New Entry" button: the **+** in the *Reference No.* header opens the Trust Fund form, and the **+** beside a trust fund's *OR Total* opens the OR form with that trust fund already picked (`window.sarModal.open(null, { type: 'OR', parent })`) — as the **+** beside a SARO's *NCA Received* opens the NCA form. An OR is its own entry: the Trust Fund form no longer has an "Add OR" block (the API's `ors` on `POST /fund_tracking/add` still exists; nothing on this page sends it).
- **Code:** `app/pages/trust-funds-page.php`, `app/pages/form/trust-fund-form.php`, `app/pages/form/saro-processing-form.php`; `app/routes/fund_tracking.php` (`list`, `read/{id}`, `add`, `update/{id}`, `delete/{id}` (refused while ORs are linked), `POST /fund_tracking/import-trust-fund`), `app/routes/agency.php` (`GET /agency/all`), `/fiscal_year/all` (the page's Fiscal Year filter only), `/upload/*`; services `fund_trackingServices.php`, `agencyServices.php`.
- **Tables written:** fims.fund_tracking, fims.agency (a new name gets inserted), fims.ip_filemeta, fims.file_attachments. **Tables read:** fims.fund_tracking_type, fims.agency, fims.settings_status.
- **Status workflow:** none (`status_id` is optional).

```mermaid
erDiagram
    fund_tracking_type ||--o{ fund_tracking : "soft: tracking_type_id (TRUST FUND|OR)"
    fund_tracking ||--o{ fund_tracking : "soft: parent_id (OR -> Trust Fund)"
    agency ||--o{ fund_tracking : "soft: agency_name = agency.name"
    fund_tracking ||--o{ file_attachments : "soft: multiple_node_id"
    fund_tracking {
        serial id PK
        int fiscal_year
        int tracking_type_id
        varchar reference_number
        varchar name
        numeric amount
        varchar agency_name
        varchar fund_source "TF_NGA|TF_LGU|NDRRMC|OTHER_EXTERNAL (alter 91)"
        varchar external_fund_name "name of the external fund; only when fund_source = OTHER_EXTERNAL (alter 92)"
        varchar funding_authority_type "MOA|FUND_TRANSFER_AGREEMENT|GRANT_AGREEMENT|OTHERS (alter 91)"
        varchar document_reference_no "alter 91"
        date agreement_date "Date of Agreement (alter 91)"
        bool subject_to_liquidation "alter 91"
        date liquidation_deadline "alter 91"
        text purpose
        text remarks
        uuid multiple_node_id
        int parent_id
        int dv_id "soft: the DV this SARO is drawn into (alter 61)"
        int bank_account_id "soft: bank_accounts (alter 61)"
        timestamp deleted_at
    }
    agency {
        serial agency_id PK
        varchar name UK
        varchar50 acronym "alter 95"
        varchar100 fund_cluster "alter 96, free text"
        varchar10 coa_account_id FK "alter 96 - the GL (chart_of_accounts.account_id)"
        varchar10 sl_code FK "alter 96 - the SL (chart_of_accounts.account_id)"
        bool is_active
    }
    fund_tracking_type {
        serial fund_tracking_type_id PK
        varchar fund_tracking_code
    }
    file_attachments {
        serial id PK
        uuid multiple_node_id
        uuid file_node_id
    }
```
- **Table notes:**
  - fims.fund_tracking: Trust Fund and OR are rows of the same table as SARO/NCA. The MOA party is stored as agency name text.
  - fims.agency (`01 - table/28`): agencies are auto-inserted by the service when a trust fund or import names one that does not exist (`fund_trackingServices.php:480-503`).

### Pricing

- **Status:** Built — `app/pages/pricing-page.php` lists the requests (search, Status filter, paging) with View / Edit / Delete and a Create button; it hosts `app/pages/form/pricing-request-form.php` (its `prq_save()`) and `app/pages/readone/pricing-request-readone.php`, on `app/routes/pricing_requests.php` and `app/services/PricingRequestService.php`.
- **Who may create / edit / delete (2026-12-07):** the **Financial Management Department** (the user's RC — `uac.users.rc_id` → `fims.responsibility_code.rc_code` = `35-074-0000000-032`, rc_id `013` here) and the **superadmin** (the built-in administrator, or a level list with `-1`). **Everybody else — Accounting (`012`), every other office, a user with no RC — only views:** the page does not show Create, the rows' Edit / Delete or the View modal's Edit / Delete (`$_prq_canManage` → `PRQ_CAN_MANAGE`), and the API's add / update / delete / attachment delete answer them 403 (`GlobalService::isFmdUser` / `isSuperAdminUser`). Same rule as the Funding Registry.
- **Code:** routes `GET /pricing_requests/all|list|read/{id}`, `POST /pricing_requests/add`, `PUT|POST|PATCH /pricing_requests/update/{id}` (multipart with a `data` JSON field + `doc_file_N`), `GET /pricing_request_attachments/list`, `DELETE /pricing_request_attachments/delete/{id}`; service `PricingRequestService.php`.
- **Tables written:** fims.pricing_requests (hard DELETE in the service, through `DELETE /pricing_requests/delete/{id}`), fims.pricing_request_attachments (soft delete). **Tables read:** fims.project, uac.offices.
- **Status workflow:** `status` is free VARCHAR(50). No CHECK constraint or settings_status link was found. The routing timeline is date_received → FSG → OGM → approved, with day counts.

```mermaid
erDiagram
    project ||--o{ pricing_requests : "project_code"
    offices ||--o{ pricing_requests : "regional_office_id"
    offices ||--o{ pricing_requests : "district_office_id"
    pricing_requests ||--o{ pricing_request_attachments : "pricing_request_id (CASCADE)"
    pricing_requests {
        serial id PK
        varchar30 project_code FK
        varchar type_of_request
        varchar status
        numeric unsold_inventories
        int regional_office_id FK
        int district_office_id FK
        date date_received
        date date_forwarded_fsg
        date date_forwarded_ogm
        date date_approved_ogm
        int total_days
    }
    pricing_request_attachments {
        serial attachment_id PK
        int pricing_request_id FK
        varchar document_name
        varchar storage_key
        varchar external_link
        timestamp deleted_at
    }
    project {
        varchar30 project_code PK
        varchar project_name
    }
    offices {
        int office_id PK
        varchar office_name
    }
```
- **Table notes:**
  - fims.pricing_requests (`01 - table/34`): UNIQUE on (project_code, type_of_request, date_received). Other columns: signed_by, assigned_to, date_received_complete_docs, days_with_fmd/fsg/ogm, remarks, is_active, created_by.
  - fims.pricing_request_attachments (`35`): a CHECK requires storage_key OR external_link. The FK uses ON DELETE CASCADE.

## Administration

### Position Management

- **Status:** Built — custom page + Slim API; PHPMaker CRUD for Positions/PositionCategories also generated but not in the sidebar.
- **Code:** `views/PositionManagement.php` → `app/pages/position-management.php`; routes `app/routes/position-management.php` (`POST/PUT /api/position-management/categories[/{id}]`, `POST/PUT /api/position-management/positions[/{id}]`); service `app/lib/PositionManagementService.php`. PHPMaker models `models/Positions*.php`, `models/PositionCategories*.php` (not linked from the menu).
- **Tables written:** uac.position_categories (insert/update), uac.positions (insert/update, `created_by` set). No deletes. **Tables read:** uac.positions, uac.position_categories.
- **Status workflow:** none.

```mermaid
erDiagram
    uac_position_categories ||--o{ uac_positions : "soft: position_category_id (no FK)"
    uac_positions ||--o{ uac_users : "FK users_position_id_fkey (ON DELETE SET NULL)"
    uac_positions ||--o{ uac_plantilla_items : "soft: position_id"
    uac_position_categories {
        int4 position_category_id PK
        varchar category_name "dup-checked case-insensitively in service"
        text description
        bool is_active
        timestamptz created_at
    }
    uac_positions {
        int4 position_id PK
        int4 position_category_id "soft -> position_categories"
        varchar position_code "unique by service, not by DB"
        varchar position_title
        int4 position_level
        int4 salary_grade "SG 1-33"
        int4 step_increment
        text job_description
        text qualification_standards
        jsonb competency_requirements "not set by the page"
        bool is_active
        int4 created_by "soft -> uac.users"
    }
    uac_users {
        int4 user_id PK
        int4 position_id FK
    }
    uac_plantilla_items {
        int4 plantilla_item_id PK
        int4 department_id "soft"
        int4 position_id "soft"
    }
```
- **Table notes:**
  - uac.position_categories — position classification (First/Second/Third Level…); sequence setval to 8 in the dump implies ~7 seeded categories in the original DB but no seed file in this repo inserts them.
  - uac.positions — generic position templates; `position_code` uniqueness only enforced in `PositionManagementService::validatePositionFields` (an index exists, no UNIQUE). Referenced by `uac.users.position_id` (the only real FK into positions).
  - uac.plantilla_items — shown only for context; no code in this app reads/writes it (listed in the hidden-module list of `app/pages/user-access.php`).

### User Access Management

- **Status:** Built — custom page + Slim API.
- **Code:** `views/UserAccess.php` → `app/pages/user-access.php` (2,474 lines); routes `app/routes/user-access.php` (`POST/PUT /api/user-access/users`, `POST /user-access/permissions`, `POST /user-access/sync-modules`, `POST /user-access/module-caption`, `POST /user-access/module-visibility`, `POST/PUT /user-access/user-levels`, `POST /user-access/assignments`); service `app/lib/UserAccessService.php`. Module list comes from PHPMaker's `$USER_LEVEL_TABLES` (`src/userlevelsettings.php`).
- **Tables written:** uac.users (insert/update: username, email, password_hash, employee_id, name parts, mobile, is_active, rc_id, position_id; `user_level_id` on assignment), uac.user_levels (insert with `MAX+1` id / update), uac.user_level_permissions (upsert `ON CONFLICT (user_level_id, table_name)`; zero rows seeded for every module on new level; sync-modules inserts missing rows), uac.user_level_assignments (insert), uac.permission_module_captions (upsert caption / is_hidden). Also uac.audit_logs indirectly via PHPMaker audit trail (`src/config.php:371-383`). **Tables read:** uac.users, uac.departments, uac.user_offices, uac.offices, uac.user_level_assignments, uac.user_levels, uac.systems, uac.user_level_permissions, uac.permission_module_captions, uac.positions, fims.responsibility_code.
- **Status workflow:** none.

```mermaid
erDiagram
    uac_users ||--o{ uac_user_level_assignments : "soft: user_id"
    uac_user_levels ||--o{ uac_user_level_assignments : "soft: user_level_id"
    uac_systems ||--o{ uac_user_level_assignments : "soft: system_id (nullable)"
    uac_systems ||--o{ uac_user_levels : "soft: system_id"
    uac_user_levels ||--o{ uac_user_level_permissions : "soft: user_level_id (part of PK)"
    uac_user_levels ||--o{ uac_users : "soft: users.user_level_id VARCHAR (CSV-capable)"
    uac_permission_module_captions ||--o{ uac_user_level_permissions : "soft: table_name (unprefixed vs {FIMS}-prefixed)"
    uac_positions ||--o{ uac_users : "FK position_id"
    fims_responsibility_code ||--o{ uac_users : "cross-schema FK: rc_id"
    uac_departments ||--o{ uac_users : "soft: department_id"
    uac_users ||--o{ uac_user_offices : "soft: user_id"
    uac_offices ||--o{ uac_user_offices : "soft: office_id"
    uac_users {
        int4 user_id PK
        varchar username UK
        varchar email UK
        varchar password_hash "bcrypt, lowercased pwd"
        varchar user_level_id "VARCHAR; what the PHPMaker login reads"
        bool is_active
        int4 department_id "soft"
        int4 reports_to_user_id "soft self-ref"
        int4 position_id FK
        varchar rc_id FK "varchar(10) -> fims.responsibility_code"
        varchar employee_id
        bool must_change_password
    }
    uac_user_levels {
        int4 user_level_id PK "not serial; -2/-1/0 reserved"
        varchar name
        text description
        int4 system_id "soft"
    }
    uac_user_level_permissions {
        int4 user_level_id PK
        varchar table_name PK "e.g. {FIMS}users / {FIMS}UserAccess.php"
        int4 permission "bitmask"
    }
    uac_user_level_assignments {
        int4 assignment_id PK
        int4 system_id "soft"
        int4 user_id "soft"
        int4 user_level_id "soft"
        int4 assigned_by "soft -> users"
        timestamp created_at
    }
    uac_permission_module_captions {
        varchar table_name PK "unprefixed key"
        varchar caption
        bool is_hidden
        timestamptz updated_at
    }
    uac_systems {
        int4 system_id PK
        varchar system_code UK
        varchar system_name
        jsonb level_permissions
        bool is_active
    }
    uac_user_offices {
        int4 user_office_id PK
        int4 user_id "soft"
        int4 office_id "soft"
        bool is_primary
        bool is_active
    }
    uac_offices {
        int4 office_id PK
        varchar office_name
    }
    uac_departments {
        int4 department_id PK
        varchar department_name
    }
    uac_positions {
        int4 position_id PK
        varchar position_title
    }
    fims_responsibility_code {
        varchar rc_id PK "varchar(10)"
        varchar rc_code UK
        varchar rc_name
    }
```
- **Table notes:**
  - uac.users — login table (`USER_TABLE_NAME`, `LOGIN_PASSWORD_FIELD_NAME=password_hash`, `USER_LEVEL_FIELD_NAME=user_level_id`, `src/config.php:447-454`). Effective columns after alters: + `position_id` (FK), `employee_id`, `must_change_password` (`00 - uac/02 - alter_table/03`), + `rc_id varchar(10)` FK to fims.responsibility_code and `rc_code` dropped (`01 - fims/03 - alter_table/09`). `profile` (text/JSON) is read by `_shared/auth.php:140`. `department_id` is never set by this page (only read).
  - uac.user_levels — roles; PK is NOT a sequence — `UserAccessService` computes `GREATEST(1, MAX+1)`. Config `USER_LEVEL_TABLE = uac.user_levels` (`src/config.php:430`). Must contain -2 (see Platform section).
  - uac.user_level_permissions — PHPMaker bitmask privileges (`USER_LEVEL_PRIV_TABLE`), composite PK (user_level_id, table_name); table_name carries the `{FIMS}` project prefix.
  - uac.user_level_assignments — this page's per-system role log; the login engine does NOT read it, so `assignUserLevel` also writes `users.user_level_id` (`UserAccessService.php:762-778`). The page unions both sources to display access.
  - uac.permission_module_captions — admin rename/hide override for the module list; key is the unprefixed table name (`normalizeTableKey()`); hiding never deletes permission rows.
  - uac.systems — read for role/assignment labels; `level_permissions` JSONB also read by `_shared/PagePermission.php`.
  - uac.user_offices / uac.offices — read only (primary office label); no writer in this app.
  - fims.responsibility_code — RC dropdown + existence check for `users.rc_id`; this FK makes uac depend on fims (uac alter must run after fims tables).

### User Level Management

- **Status:** Built — but it is a read-only dashboard: menu item `UserManagement` (`views/menu.php:61`) includes `app/pages/security-management.php`, which shows counts/breakdowns, an audit-log browser and quick links; no writes, no route/service.
- **Code:** `views/UserManagement.php` → `app/pages/security-management.php`. Quick links to `UserAccess`, `DepartmentManagement`, `PositionManagement`, `UserLevelsList`, `SystemsList` (PHPMaker controllers `controllers/UserLevelsController.php`, `SystemsController.php`; models `models/UserLevels*.php`, `models/Systems*.php`).
- **Tables written:** none (PHPMaker pages behind the quick links can write uac.user_levels / uac.systems). **Tables read:** uac.users, uac.user_level_assignments, uac.departments, uac.positions, uac.position_categories, uac.user_levels, uac.systems, uac.audit_logs.
- **Status workflow:** none.

```mermaid
erDiagram
    uac_users ||--o{ uac_user_level_assignments : "soft: user_id"
    uac_departments ||--o{ uac_users : "soft: department_id"
    uac_position_categories ||--o{ uac_positions : "soft: position_category_id"
    uac_systems ||--o{ uac_user_levels : "soft: system_id"
    uac_audit_logs }o..o{ uac_users : "soft text: audit_logs.user = username/id string"
    uac_users {
        int4 user_id PK
        varchar username
        bool is_active
        int4 department_id "soft"
        timestamp date_created
    }
    uac_user_level_assignments {
        int4 assignment_id PK
        int4 user_id "soft"
    }
    uac_departments {
        int4 department_id PK
        varchar department_name
        varchar department_type
        bool is_budget_unit
    }
    uac_positions {
        int4 position_id PK
        int4 position_category_id "soft"
    }
    uac_position_categories {
        int4 position_category_id PK
        varchar category_name
    }
    uac_user_levels {
        int4 user_level_id PK
        int4 system_id "soft"
    }
    uac_systems {
        int4 system_id PK
        bool is_active
    }
    uac_audit_logs {
        int4 id PK
        timestamp date_time
        varchar script
        varchar user "quoted column name"
        varchar action
        varchar table "quoted column name"
        varchar field
        text key_value
        text old_value
        text new_value
    }
```
- **Table notes:**
  - uac.audit_logs — PHPMaker audit trail sink (`AUDIT_TRAIL_TABLE_NAME=audit_logs`, `src/config.php:371-383`), one row per changed field; no FK, user stored as text. Filtered/paged here; aggregated by view `uac.aggregated_audit_logs` (read by `app/pages/main-dashboard.php:99`).
  - Other tables: same as previous sections, counted only (`COUNT(*)`, `GROUP BY`).

### Department Management

- **Status:** Built — custom page + Slim API.
- **Code:** `views/DepartmentManagement.php` → `app/pages/department-management.php`; routes `app/routes/department-management.php` (`POST /api/department-management/departments`, `PUT /…/departments/{id}`); service `app/lib/DepartmentManagementService.php`. PHPMaker CRUD `models/Departments*.php`, `DepartmentSystems*.php`, `VDepartmentHierarchyList` also generated (not in this menu).
- **Tables written:** uac.departments (insert/update of department_name, department_acronym, department_code, description, department_type, parent_department_id, hierarchy_level, is_budget_unit, is_active). **Tables read:** uac.departments (self-join for parent, recursive CTE cycle check), uac.offices (office name), uac.users (department head name).
- **Status workflow:** none.

```mermaid
erDiagram
    uac_departments ||--o{ uac_departments : "soft self-ref: parent_department_id"
    uac_users ||--o{ uac_departments : "soft: department_head_id"
    uac_offices ||--o{ uac_departments : "soft: office_id"
    fims_responsibility_code ||--o{ uac_departments : "cross-schema soft: rc_id (int4 vs varchar(10) - type mismatch)"
    uac_departments ||--o{ uac_users : "soft: users.department_id"
    uac_departments ||--o{ uac_department_systems : "soft: department_id"
    uac_departments {
        int4 department_id PK
        varchar department_name "dup-checked by service"
        varchar department_code
        varchar department_acronym
        int4 parent_department_id "soft self"
        int4 department_head_id "soft -> users"
        int4 office_id "soft -> offices"
        int4 rc_id "soft, int4"
        varchar department_type "MAIN/DIVISION/SECTION/UNIT/REGIONAL/DISTRICT"
        int4 hierarchy_level "service derives parent+1"
        bool is_budget_unit
        bool is_active
    }
    uac_offices {
        int4 office_id PK
        varchar office_name
        varchar office_code
        int4 parent_office_id "soft self"
        int4 rc_id "soft"
    }
    uac_users {
        int4 user_id PK
        int4 department_id "soft"
    }
    uac_department_systems {
        int4 department_system_id PK
        int4 department_id "soft"
        int4 system_id "soft"
    }
    fims_responsibility_code {
        varchar rc_id PK
    }
```
- **Table notes:**
  - uac.departments — org hierarchy; no FKs at all (parent, head, office, rc all soft). Service enforces unique name, existing parent and no cycles (recursive CTE). `department_head_id`, `office_id`, `rc_id`, contact fields are displayed but never written by this page. Inbound real FKs from fims: `fims.check_releases.department_id` and `fims.check_release_email_log.department_id` (`01 - fims/01 - table/38 - fims_check_releases_unified.sql`); bank_accounts' FK was dropped by alter 24.
  - uac.offices — read for the office label only; also target of real FKs `fims.pricing_requests.regional_office_id / district_office_id` (`01 - fims/01 - table/34 - fims_pricing_requests.sql`).
  - uac.department_systems — department→system access mapping; PHPMaker CRUD only, not used by this page.

### Change Password

- **Status:** Built — custom UI shell over PHPMaker's ChangePassword handler.
- **Code:** `views/ChangePass.php` → `app/pages/change-pass.php` (fetches a CSRF token from `/changepassword`, then does a real form POST); handler `models/ChangePassword.php` (PHPMaker) using `_shared/auth.php`.
- **Tables written:** uac.users.password_hash (via the user entity, `models/ChangePassword.php:349-357`). **Tables read:** uac.users.
- **Status workflow:** none.

```mermaid
erDiagram
    uac_users ||--o{ uac_jwt_sessions : "FK jwt_sessions_user_fk (not touched here)"
    uac_users {
        int4 user_id PK
        varchar username UK
        varchar email UK
        varchar password_hash "updated here"
        bool must_change_password "NOT cleared by this flow"
        bool is_active
        timestamp last_login
    }
    uac_jwt_sessions {
        int4 session_id PK
        int4 user_id FK
    }
```
- **Table notes:**
  - uac.users — only `password_hash` changes; PHPMaker compares lowercased passwords (`CASE_SENSITIVE_PASSWORD` false, see `00 - uac/04 - seed_data/01 - superadmin_user.sql` comment). `must_change_password` is referenced only by PHPMaker Users models/Entity — no code sets/clears or enforces it in app/ or _shared/.

## Pages not in the sidebar

These pages are built and have tables, but `views/menu.php` has no entry for them (reachable only by URL or from other pages).

### Purchase Orders
- **Status:** Built — not in the sidebar (`views/PoPage.php` → `app/pages/po/{page,form,readone}.php`).
- **Code:** `app/routes/vendor.php`, `app/routes/purchase-order.php`; `PurchaseOrderService` (status changes in `changeStatus()`).
- **Tables written:** `purchase_orders`, `purchase_order_items`. **Tables read:** `vendors`, `vendor_types`, `fiscal_year`, `program`, `project`, `chart_of_accounts`.
- **Status workflow:** DRAFT → SUBMITTED → APPROVED / REJECTED; DRAFT / SUBMITTED / REJECTED can be CANCELLED.

```mermaid
erDiagram
    vendor_types ||--o{ vendors : "vendor_type"
    vendors ||--o{ purchase_orders : "vendor_id"
    fiscal_year ||--o{ purchase_orders : "fiscal_yr"
    program ||--o{ purchase_orders : "program_code (optional)"
    project ||--o{ purchase_orders : "project_code (optional)"
    purchase_orders ||--|{ purchase_order_items : "po_id (cascade)"
    chart_of_accounts ||--o{ purchase_order_items : "account_code (optional)"
```
- **Table notes:**
  - `purchase_orders` — `po_number` UNIQUE (`PO-YYYY-MM-NNNN`); vendor name / address / TIN are a snapshot copied on save. `expense_class` is free text with its own CHECK list (`PS, MOOE, CAPITAL_OUTLAY, CO, OTHER`), not linked to `fims.expense_class`.
  - `purchase_order_items` — `total_cost` generated (`quantity_ordered * unit_cost`); `(po_id, line_number)` UNIQUE; `account_code` FKs to `chart_of_accounts.account_code` (an alternate key, not the PK).
  - Not used by the IAR Module, whose "PO" is the `po_number` of an RFA in `budget_allocation`.

### Property Records
- **Status:** Built — not in the sidebar (`views/PropertyRecordPage.php` → `app/pages/property-record-page.php`).
- **Code:** `app/routes/property_record.php` (`/property-record/*`), `PropertyRecordService`; external source: the NHA Property Inventory System (PIS) API (`inventory_by_po`) — only a PO that already has an IAR can be searched, only PAR items (PIS `TYPENO` 1) can be saved.
- **Tables written:** `property_records`. **Tables read:** `responsibility_code`, `inspection_acceptance_report` (by `po_number`).
- **Status workflow:** none.

```mermaid
erDiagram
    property_records {
        int property_record_id PK
        varchar po_number UK "the PIS PO number"
        varchar rc_id FK "responsibility_code.rc_id"
        jsonb line_transaction "one PIS item per element"
        int created_by
        timestamp created_at
    }
    responsibility_code ||--o{ property_records : "rc_id"
    inspection_acceptance_report ||--o{ property_records : "soft: po_number"
```
- **Table notes:** `line_transaction` keeps the PIS fields under their own names (`inv_id, TYPENO, GL, PROPNO, SNO, ITEMDESC, DATEACQD, COST, UNIT, RCCODE, PO_NO, …`). The register shown in the list (units, acquisition cost, depreciation) is computed on load, not stored.

### Cash Position and FTLA
Both are built but not in the sidebar (`views/CashPositionPage.php` → `cash-position-page.php`; `views/FtlaPage.php` → `ftla-page.php`, which is also embedded as the **FTLA Preparation** tab of `check-disbursement-voucher-page.php`). Their tables (`cash_position`, `cash_position_activity_log`, `soa_transactions`, `bank_transactions`; `fund_transfers`) are in [Shared reference tables](#shared-reference-tables).

- **FTLA as a DV release:** an FTLA's debit rows can carry DV numbers — only DVs at FOR_TREASURY that are not on a non-cancelled check or another FTLA (`GET /ftla/used-dv-numbers`, re-checked server-side in `validateDvNumbers()`). FTLA statuses: DRAFT → FOR_RM_APPROVAL → FOR_REVIEW → FOR_APPROVAL → APPROVED → TRANSMITTED → VALIDATED → SUBMITTED_TO_ACCOUNTING → COMPLETED (or CANCELLED). On VALIDATED → SUBMITTED_TO_ACCOUNTING, `submitPaymentJev()` posts **one** PAYMENT JEV for all its DVs (Dr each DV's Accounts Payable / Cr the destination bank's Cash — its Cash SL when tagged; `doc_ref_no` = the FTLA number, `source_module` = TREASURY) and releases every DV (FOR_TREASURY → RELEASED). The JEV's `dv_id` is NULL when it covers more than one DV; `fund_transfers.jev_id` (`03 - alter_table/57`) records it. The JEV print shows ADADJ for an `FTLA-…` reference. A **Settlement to Main Depository** FTLA (`transfer_type = 'SETTLEMENT_TO_MAIN'`, fund sweeping — no DV) instead posts a **settlement JEV** on the same step (`submitSettlementJev()`): Dr the Main Depository bank, Cr each swept source bank (each bank's own Cash SL when tagged, else its GL), PAYMENT / TREASURY, `doc_ref_no` = the FTLA number.
- **Bank Reconciliation** (Reports → Bank Reconciliation; `app/routes/bank-reconciliation.php`, `BankReconciliationService`) marks book / bank items as cleared in `fims.bank_reconciliation_cleared_items` (`01 - table/53`). A reconciliation's Per Books Add / Less items can be posted as one standalone **adjusting JEV** (`GET /bank-reconciliation/{id}/jev-preview`, `POST /bank-reconciliation/{id}/post-jev` → `BankReconciliationService::postAdjustingJev()` → `DisbursementVoucherService::createStandaloneJev()`, created DRAFT); the link is `bank_reconciliations.jev_id` / `jev_no` (`03 - alter_table/60`). The page follows NHA's COA-style reconciliation layout (`03 - alter_table/59`).
- **Opening Balance → Cash Position:** saving an opening balance refreshes the earliest `cash_position` row of that year for every bank account tagged to a saved account code (`CashPositionService::refreshEarliestOpeningBalanceForAccountCode()`, best-effort).

## Shared reference tables

- **Status:** these are lookups used across modules. None of them has its own sidebar entry, except that Cash Position and FTLA have pages (`views/CashPositionPage.php` → `cash-position-page.php`, `views/FtlaPage.php` → `ftla-page.php`) that are **not in `views/menu.php`**.
- **Code:**
  - Lookup routes, each backed by its own service: `fiscal_year.php` (FiscalYearService), `books.php` (BookService), `budget_category.php` (BudgetCategoryService), `expense_class.php` (ExpenseClassService), `type_of_fund.php` (TypeOfFundService), `component_type.php` (ComponentTypeService).
  - `cash-position.php` → CashPositionService, CashPositionSoaService, CashPositionReportsService.
  - `ftla.php` → FtlaService and FtlaPrintService (`/ftla/list|kpis|bank-accounts|workflow-meta|workflow-steps|{id}|{id}/timeline|{id}/history|{id}/utilization`, `POST /ftla/add|update/{id}|attachment|{id}/print-docx|{id}/print-pdf`).
- **Tables written:**
  - fiscal_year (insert/delete; delete is guarded by budget_req).
  - cash_position, cash_position_activity_log, soa_transactions, bank_transactions (Cash Position).
  - fund_transfers, plus status_change_log through `GlobalService::logStatusChange('fund_transfers', ...)` (FTLA).
- **Tables read:** books, budget_category, expense_class, type_of_fund, component_type, settings_status, bank_accounts, responsibility_code, check_register, checks, disbursement_vouchers (FTLA matches its `dv_numbers` text against DVs), uac.users.
- **Status workflow:**
  - admin_fee_billings.fee_amount / trust_fee / subsidy_fee: set when the row is added (gross × rate); since 2026-12-02 saving its Admin Fee DV with another amount overwrites them (`AdminFeeService::syncDvLink()`, split kept in proportion). The Admin Fee DV's deductions are ordinary `dv_deductions` rows and appear as credits in its SETUP JEV.
  - admin_fee_billings.fund_transfer_id (`02 - alter_table/70`, FK → fund_transfers ON DELETE SET NULL): the FTLA Request Memo that requests the billing's admin fee (set on Submit to Treasury by `AdminFeeService::linkMemo()`); ignored while that FTLA is CANCELLED.
  - fund_transfers.memo_status / memo_submitted_at / memo_submitted_by (`02 - alter_table/69`): an FTLA started from the **FTLA Request Memo** (`FtlaService::saveMemo()`) — NULL = ordinary FTLA, `DRAFT` = memo still editable, `SUBMITTED` = memo sent to Treasury and locked (CHECK `fund_transfers_memo_status_chk`, partial index `idx_fund_transfers_memo_status`). The FTLA itself stays DRAFT until Treasury completes it. Its `transfer_type` is `REGIONAL_FUND_TRANSFER` or `ADMIN_FEE_FUND_TRANSFER` (by the user's RC: Accounting 012 → Admin Fee); `rfa_id` / `laa_id` plus `signatories.rfa_number / rfa_date / laa_number / fiscal_year` hold the memo's RFA / LAA.
  - fund_transfers.status is held by a CHECK constraint: DRAFT → FOR_RM_APPROVAL → FOR_REVIEW → FOR_APPROVAL → APPROVED → TRANSMITTED → VALIDATED → SUBMITTED_TO_ACCOUNTING → COMPLETED, plus CANCELLED. The same names are now also rows of fims.settings_status (`status_for = 'fund_transfers'`, `02 - sample_data/12`; status codes / labels via `03 - alter/62`), so each status's label and badge color come from Settings (FtlaService reads them, `STATUSES` as fallback).
  - fiscal_year.status_id points to settings_status.
- **Mermaid ER diagram**
```mermaid
erDiagram
    settings_status ||--o{ fiscal_year : "status_id"
    bank_accounts ||--o{ fund_transfers : "to_bank_account_id"
    users ||--o{ fund_transfers : "prepared_by/reviewed_by/approved_by/created_by"
    fund_transfers ||--o{ status_change_log : "soft: status_for='fund_transfers', record_id"
    bank_accounts ||--o{ cash_position : "soft: bank_account_id"
    cash_position ||--o{ cash_position_activity_log : "soft: cash_position_id"
    bank_accounts ||--o{ soa_transactions : "soft: bank_account_id"
    bank_accounts ||--o{ bank_transactions : "soft: bank_account_id"
    settings_status {
        serial id PK
        varchar name
        varchar status_for
        varchar color
        jsonb next_actors
    }
    fiscal_year {
        smallint fiscal_yr PK
        int status_id FK
    }
    books {
        serial book_id PK
        varchar30 code UK
        varchar name
    }
    budget_category {
        serial budget_category_id PK
        varchar name
        timestamp deleted_at
    }
    expense_class {
        serial expense_class_id PK
        varchar expense_class_code
        varchar expense_class_name
        timestamptz deleted_at
    }
    type_of_fund {
        serial type_of_fund_id PK
        varchar name
        timestamp deleted_at
    }
    component_type {
        serial component_type_id PK
        varchar name
        timestamp deleted_at
    }
    fund_transfers {
        serial fund_transfer_id PK
        varchar ftla_number UK
        varchar transfer_type
        date transfer_date
        int to_bank_account_id FK
        numeric transfer_amount
        bool is_temporary
        text dv_numbers "soft list of DV nos"
        int laa_id "soft"
        int rfa_id "soft"
        int fund_source_id "soft, no target"
        varchar status "CHECK list"
    }
    status_change_log {
        serial status_change_log_id PK
        varchar status_for
        varchar record_id
        varchar status
        int changed_by FK
    }
    cash_position {
        serial cash_position_id PK
        int bank_account_id
        date position_date
        numeric opening_balance
        numeric total_receipts
        numeric total_disbursements
        numeric closing_balance
        numeric restricted_amount
        numeric available_balance "GENERATED"
        numeric adjustment_amount
        varchar adjustment_direction
        bool reconciled
    }
    cash_position_activity_log {
        serial activity_id PK
        int cash_position_id
        int bank_account_id
        varchar action "CREATE|UPDATE"
    }
    soa_transactions {
        bigserial soa_transaction_id PK
        int bank_account_id
        date transaction_date
        numeric debit_amount
        numeric credit_amount
        uuid upload_batch_id
    }
    bank_transactions {
        bigserial bank_transaction_id PK
        varchar transaction_type "CHECK|COLLECTION|FTLA|INTEREST"
        varchar60 transaction_id UK
        int bank_account_id
        numeric amount
        varchar direction "INFLOW|OUTFLOW"
    }
    bank_accounts {
        serial bank_account_id PK
    }
    users {
        int user_id PK
    }
```
- **Table notes:**
  - fims.settings_status (`01 - table/01`): a generic status catalogue keyed by `status_for`. Alter `21 - settings_status_rename_actors_to_next_actors` renamed `actors` to `next_actors` (JSONB). Alter 40 renamed the "for preview" statuses to "for review" (a data change).
  - fims.fiscal_year (`02`): the PK is the year itself. It has an FK to settings_status.
  - fims.books (`41`): seeded with MAIN-OFFICE, CISFA, NGC, MPLC, PPMO (ids 1-5, upsert). DV, JEV, GL and OR carry a book_id (alter 30).
  - fims.budget_category (`16`), fims.type_of_fund (`13`), fims.component_type (`14`), fims.expense_class (`05`): simple soft-delete lookups seeded by NOT EXISTS inserts.
  - fims.fund_transfers (`34`, FTLA): FKs go to bank_accounts and uac.users (x5). It holds many JSONB columns (supporting_documents, attachments, bank_officers, signatories) and step timestamps. `laa_id`, `rfa_id` and `fund_source_id` have no FK.
  - fims.status_change_log (`35`): a polymorphic history table keyed by (status_for, record_id).
  - fims.cash_position (`35`): UNIQUE (bank_account_id, position_date). `available_balance` is a stored generated column. Alter 26 added restricted_breakdown, adjustment_amount, adjustment_direction, adjustment_details, reference_number and remarks. **There is no FK to bank_accounts.**
  - fims.cash_position_activity_log (`36`), fims.soa_transactions and fims.bank_transactions (`37`): none of them has an FK. bank_transactions.transaction_id is a deterministic natural key.

## Platform & cross-cutting tables

- **Status:** Built (no sidebar page of their own in this app; PHPMaker scaffolds exist for most uac ones).
- **Code:** branding `_shared/DocumentBranding.php` (`ACTIVE_ASSETS_SQL`, `ensurePublished`) called from `app/services/PrintService.php:174`; letterhead `app/services/LetterheadLayoutService.php` + `app/routes/letterhead.php` (`GET/POST/DELETE /letterhead/{doc}`); status log `app/lib/GlobalService.php:440-475` (`logStatusChange` / `getLatestRemarks`) used by BudgetAllocationService, BudgetReqService, DisbursementVoucherService, FtlaService, `app/pages/form/budget-processing-form.php`, `app/pages/readone/budget-preview-readone.php`; uploads `app/services/file_uploadServices.php` + `app/routes/file_upload.php` (`/upload/single-upload`, `/upload/multi-upload`, `/upload/file`); auth helpers `_shared/auth.php`, `_shared/PagePermission.php`; security `src/AdvancedSecurity.php`, `app/api.php`.
- **Tables written:** fims.letterhead_layout (upsert/delete), fims.status_change_log (insert), fims.ip_filemeta + fims.file_attachments (insert), uac.user_levels / uac.user_level_permissions (auto-insert of -2 rows by `AdvancedSecurity::setupUserLevelEx`), uac.audit_logs (PHPMaker audit trail). **Tables read:** uac.document_header_assets, uac.document_asset_types, uac.document_header_slots, fims.letterhead_layout, fims.status_change_log, fims.file_attachments, fims.ip_filemeta, uac.users (rc_id, profile), uac.systems (level_permissions), uac.user_level_permissions, uac.aggregated_audit_logs (view).

```mermaid
erDiagram
    uac_document_asset_types ||--o{ uac_document_header_assets : "FK document_asset_type_id"
    uac_document_header_slots ||--o{ uac_document_header_assets : "FK header_slot_id (NULL = whole-header image)"
    uac_users ||--o{ fims_letterhead_layout : "cross-schema soft: updated_by"
    uac_users ||--o{ fims_status_change_log : "cross-schema FK: changed_by"
    fims_ip_filemeta ||--o{ fims_file_attachments : "soft: file_node_id = ip_filemeta.node_id (UUID)"
    fims_budget_allocation ||--o{ fims_file_attachments : "soft: multiple_node_id (also DV, JEV, fund_tracking)"
    uac_users ||--o{ fims_ip_filemeta : "cross-schema soft: created_by"
    uac_users ||--o{ uac_jwt_sessions : "FK user_id"
    uac_id_format_configs ||--o{ uac_id_sequences : "soft: config_id"
    uac_id_reset_strategies ||--o{ uac_id_format_configs : "soft: reset_strategy"
    uac_document_asset_types {
        int4 document_asset_type_id PK
        varchar category "UK(category,type_code)"
        varchar type_code "HEADER|FOOTER"
        int4 default_render_width
        int4 default_render_height
        bool is_active
    }
    uac_document_header_slots {
        int4 header_slot_id PK
        varchar slot_code UK "LOGO|TITLE|BRAND|SEAL (seeded)"
        varchar part_kind "image|text"
        int4 display_order
        numeric default_column_pct
        varchar default_align
    }
    uac_document_header_assets {
        int4 header_asset_id PK
        varchar asset_code UK
        int4 document_asset_type_id FK
        int4 header_slot_id FK
        varchar scope_system_code "NULL = all"
        varchar scope_document_code "NULL = all"
        varchar part_kind "CHECK payload"
        text image_data "base64, nullable"
        text text_line1
        int4 render_width
        bool is_active "1 active per type+slot+scope"
        int4 created_by "soft -> users"
    }
    fims_letterhead_layout {
        varchar document_code PK "CBA, RFA, LAA, CAF..."
        jsonb layout "items + footer_text"
        int updated_by "soft -> uac.users"
        timestamp updated_at
    }
    fims_status_change_log {
        serial status_change_log_id PK
        varchar status_for "owning table name"
        varchar record_id "owning PK as text, no FK"
        varchar status
        text remarks
        int changed_by FK
        timestamptz changed_at
    }
    fims_ip_filemeta {
        serial id PK
        varchar document_name
        text link "object-storage key or typed link"
        uuid node_id UK
        int created_by "soft"
        timestamp deleted_at "soft delete"
    }
    fims_file_attachments {
        serial id PK
        uuid multiple_node_id "batch id stored on owner"
        uuid file_node_id "-> ip_filemeta.node_id"
        uuid node_id UK
        int created_by "soft"
        timestamp deleted_at
    }
    fims_budget_allocation {
        serial allocation_id PK
        uuid multiple_node_id
    }
    uac_users {
        int4 user_id PK
        varchar rc_id FK
        text profile
    }
    uac_jwt_sessions {
        int4 session_id PK
        char token_hash UK "sha256"
        int4 user_id FK
        varchar system "default LIBIS"
        timestamptz expires_at
        timestamptz revoked_at
    }
    uac_id_format_configs {
        int4 config_id PK
        varchar module_code
        varchar document_type
        varchar reset_strategy "soft -> id_reset_strategies"
        bool partition_by_month "added by alter 01"
    }
    uac_id_sequences {
        int4 sequence_id PK
        int4 config_id "soft"
        int4 current_sequence
    }
    uac_id_reset_strategies {
        varchar strategy_code PK
    }
```
- **Table notes:**
  - uac.document_asset_types — HEADER/FOOTER kinds + render size; no seed row in this repo's SQL (the slot alter's TITLE seed joins on `type_code='HEADER'`, so it inserts nothing until a HEADER type exists).
  - uac.document_header_slots — the four letterhead parts, seeded by `02 - alter_table/02 - document_header_slots.sql` (upsert).
  - uac.document_header_assets — uploaded header/footer parts; partial unique index `uq_dha_active_per_slot_scope`; CHECK `document_header_assets_payload_ck`. Read-only in this app (`DocumentBranding::ensurePublished` mirrors active rows to `_shared/branding/`); the writer UI (`/UAC/HeaderManagement`) is a different system.
  - fims.letterhead_layout — per-document saved default letterhead (JSONB); precedence: print-preview payload > this row > built-in banner (`LetterheadLayoutService.php:31-33`); no row = built-in. Independent of the uac branding tables.
  - fims.status_change_log — shared append-only status audit (`01 - fims/01 - table/35 - fims_status_change_log.sql`); polymorphic (status_for, record_id) with no FK; only real FK is `changed_by → uac.users`. Replaced budget_req.remarks (alter 36); renamed statuses rewritten by alter 40.
  - fims.ip_filemeta / fims.file_attachments — the upload tables: one ip_filemeta row per file, one file_attachments row per file linking it to a batch `multiple_node_id`; owners storing `multiple_node_id`: fims.budget_allocation, fims.disbursement_vouchers (alter 24), fims.journal_entry_vouchers (alter 35), fims.fund_tracking. Both soft-delete via `deleted_at`; no FKs anywhere (UUID soft links).
  - uac.jwt_sessions — JWT registry for LIBIS/other surfaces; only PHPMaker scaffold (`src/Entity/JwtSession.php`) here, no app code uses it.
  - uac.id_format_configs / id_sequences / id_reset_strategies + function `uac.generate_next_id(int4, varchar, date)` — configurable document numbering; not called by any fims-nha code found.
  - uac.systems — module registry; `level_permissions` JSONB read by `_shared/PagePermission.php`.
  - uac.department_systems, user_offices, offices, plantilla_items, psgc — org/geo reference; PHPMaker CRUD only (offices also read by PricingRequestService and FK-targeted by pricing_requests).
  - uac.chat_history / chat_sessions (AI chat), file_shares / file_share_permissions / file_share_activity / shared_folder_access (S3/ONLYOFFICE file sharing) — shared-platform tables; no fims-nha code uses them (file_shares is in the hidden-module list of `app/pages/user-access.php:168`).
  - uac.audit_logs + view uac.aggregated_audit_logs — PHPMaker audit trail and its per-save rollup (main dashboard).
  - **Seed requirement — Anonymous level -2:** `AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID = -2` (`src/AdvancedSecurity.php:11`). `setupUserLevelEx()` (`src/AdvancedSecurity.php:792-801`) INSERTs the -2 row into uac.user_levels (and per-module -2 rows into uac.user_level_permissions) if missing, using `$Language->phrase()`; in API requests `$Language` is null, so every `/api/...` call fails. `app/api.php:146-230` falls back to -2 for unauthenticated JWTs. The UAC structure file DROPs/recreates user_levels and **no seed in `00 - uac/04 - seed_data` inserts -2 (or 0)** — only -1 (`01 - superadmin_user.sql`) and positive role ids (seeds 02/04/06 note "-2/-1/0 are reserved"). The ERD/seed must include `(-2,'Anonymous')` and `(0,'Default')` in uac.user_levels.

## Known gaps & open questions

Found while mapping the modules (2026-11-17). Grouped; each is verified in code or SQL unless marked *(unverified)*.

**Links without a database constraint (soft links)**
- `uac`: the base dump has no FKs. Real FKs after the alters: `users.position_id`, `users.rc_id` → `fims.responsibility_code` (cross-schema, alter `01 - fims/03 - alter_table/09`), `jwt_sessions.user_id`, the two on `document_header_assets`, `notification_reads.notification_id`. Every other `uac` link is soft.
- `budget_allocation.requesting_rc_id / requesting_district_id / category_id / dv_id / multiple_node_id`, `budget_line_items.type_of_fund_id / component_id`, `budget_revision.from/to_budget_line_item_id`, `caf.user_id`, `budget_req_project_attachment.uploaded_by`.
- `fund_tracking` (SARO / NCA / Trust / Supplemental / OR) has **no FKs at all**.
- Tables pointing at `bank_accounts` without an FK: `cash_position`, `cash_position_activity_log`, `soa_transactions`, `bank_transactions`, `bank_account_audit_log`, `check_register`; `check_releases.check_id` too.
- `checks.dv_id` has an FK (alter 21) but the code links a check to its DV by `dv_number` only.
- `vendors.sl_code` (VARCHAR(100), no FK) is joined to `chart_of_accounts.account_id` by `VendorService`.

**Type / value mismatches**
- `uac.departments.rc_id` and `uac.offices.rc_id` are `int4`; `fims.responsibility_code.rc_id` is `varchar(10)` — no FK possible as is.
- `bank_accounts.rc_id` is `varchar(50)` with no FK (alter 24).
- `chart_of_accounts.books` (alter 39) stores the codes `MO, CISFA, NGC, MPLC` from the Chart of Accounts page, but `fims.books.code` is `MAIN-OFFICE, CISFA, NGC, MPLC, PPMO` — "MO" matches nothing.
- `chart_of_accounts.region_code` → `responsibility_code.rc_code` (the only FK to `rc_code` instead of `rc_id`).

**Subsidiary Ledger leftovers** (SLs are now bottom-level accounts in `chart_of_accounts`)
- `journal_entry_voucher_lines.sl_code / sl_detail_id` and `general_ledger.sl_code / sl_detail_id` remain as plain columns (FKs gone with the CASCADE drop in alter 37); the DV form still writes `sl_code`, the SL report keys on `account_code`.
- `01 - table/38` (general_ledger) still declares `REFERENCES fims.sl_masters`; `01 - table/23`, `/24` create the SL tables that alter 37 drops — works only because of install order.
- `v_journals` returns `sl_name`, `sl_detail_name` as NULL; it is defined twice (alter 38 and `05 - views/01`), and the views file's comment says the SL fields are "populated from the Chart of Accounts".

**Tables / columns with no writer**
- `ada_releases`, `official_receipts`, `official_receipt_lines` — nothing in `app/` writes them. FTLA releases post a PAYMENT JEV but deliberately do not write `ada_releases`; Collections reports can be journalized (`GET|POST /collections/{id}/jev-prefill/{collection|deposit}` → a standalone DRAFT JEV through `DisbursementVoucherService::createStandaloneJev()`, linked back on `collection_reports.collection_jev_id` / `deposit_jev_id` — `03 - alter/57`), but those are ordinary journal entries, so the ADADJ / CRDJ tabs can still miss them.
- `check_booklets` (and `checks.booklet_id`); `disbursement_vouchers.requesting_department_id` (always NULL); the seeded `APPROVED` JEV status (never set — DV-linked SETUP JEVs have a NULL status until posted); `uac.users.must_change_password` (nothing sets or enforces it).

**Referenced but not created**
- `fmd.supplemental_fund_details` and `shared.v_rc_regions` are read by `app/services/fund_trackingServices.php`; no SQL creates them.
- The Fund Sourcing Dashboard calls `/fund_transfer/summary` and `/fund_transfer/list`, which don't exist (it shows sample data); FTLA's real table is `fund_transfers`.

**Seeds**
- `uac.user_levels` must contain **−2 (Anonymous)** — `AdvancedSecurity` inserts it on the fly, which fails in API requests, so every `/api` call breaks without it — and **0 (Default)**. No seed in `00 - uac/04 - seed_data` inserts either.
- No seed creates the `uac.document_asset_types` HEADER / FOOTER rows (branding falls back to the built-in banner).

**Behaviour to confirm**
- **COB double count:** `budget_line_items.suggested_amount` is both the COB "Approved Amount" and the live balance (CBA approval and revisions change it), so COB's Revised / Available columns re-count those effects — `CobService` says so in its header.
- **CFA cannot be created anywhere:** every page that hosts the memo form (`cba-memo-request-page.php`, `rfa-laa-memo-request-page.php`, and the old `views/BudgetAllocationForm.php` / `views/MemoReqPage.php`, which include `memo-req-page.php`) limits it to CBA / RFA / LAA. The CFA earmark, COB and print logic still exists.
- **CAF:** the server checks neither that `caf.allocation_id` is an RFA nor one CAF per RFA.
- **Journals CKDJ / ADADJ** join every JEV of a DV, so a check appears twice once its PAYMENT JEV exists.
- **IAR "PO"** is the `po_number` of an RFA (`budget_allocation`), not `purchase_orders`; `property_records` links to the IAR by `po_number` only.

**SQL housekeeping (affects anyone reading the SQL)**
- Duplicate alter numbers: 21, 23, 29, 30, 36 (two `36`s: `budget_req_drop_remarks`, `chart_of_accounts_add_account_purpose`).
- Extra folders beside the main ones: `01 - fims/02 - alter_table`, `02 - seed_data`, `03 - alter` (`50 - add_gl_sl_to_vendors.sql`, `57 - collection_reports_add_jev_links.sql` — easy to miss when running `03 - alter_table`).
- Duplicate 57s across folders (`03 - alter/57`, `03 - alter_table/57`) and two `53`s in `03 - alter_table`.
- `budget_req_project_attachment` is created twice (`01 - table/16` and `03 - alter_table/16`).
- Misleading names/comments: `23 - budget_revision_on_budget_reference_number.sql` (changes budget lines), `30 - add_book_to_dv_jev_gl_or.sql`, the `41 - fims_books.sql` header, the `check_releases` header (cites the dropped `rfa_allocation_number`).
- `_assets/sql/README.md` is out of date (file counts / next number).

**Pages**
- Empty (0-byte) placeholders in the sidebar: Ledger *(no longer in the menu)*, Liquidation Voucher, Accountable Forms Registry, FMR, Pricing (Pricing has a full backend: route, service, form and tables), and the 4 Inventory pages (Construction In Progress, Property and Equipment for Distribution, Merchandise Inventory, Fixed Assets). Fund Source and Program Sources pages are empty and not in the menu. `ledger-budget-allocation.php` is empty and not in the menu.
- Built but **not in the sidebar**: Purchase Orders, FTLA, Subsidiary Ledger (removed from the menu in `329c525`; Cash Position and Property Record are now in the sidebar; see [Pages not in the sidebar](#pages-not-in-the-sidebar)).
- The Security Management quick link `UserLevelsList` has a controller route but no view/model *(may be broken)*.

## Related docs

- `system_docs/developerguide/DEVELOPER-GUIDE.md` — architecture, conventions, modules (process flow).
- `system_docs/modules/COB-MONITORING.md`, `system_docs/modules/PRINT-FORMS.md` — module docs.
- `_assets/sql/README.md` — SQL folders and installer.
