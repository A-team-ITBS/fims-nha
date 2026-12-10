# FAR reports — where each column comes from

National Housing Authority · FIMS. Five read-only reports (nothing is saved or changed). This page says, for every column you see on screen, **which process (screen) creates the data** and **which database table and column feeds it**.
Updated 2026-12-09. Each report has a diagram showing the same thing visually (Mermaid; it draws in the VS Code Markdown preview and on GitHub).

Names are written `table → column` (all tables are in the `fims` schema). Process names are the sidebar labels.

| Report | What it is for | Filters |
|---|---|---|
| **FAR 1** | Budget status per Program / Project: how much was appropriated, released, obligated and paid | Fiscal Year |
| **FAR 1-A** | The same figures per account, grouped as PS / MOOE / CO / Others | Fiscal Year |
| **FAR 3** | Obligations that are due but still unpaid, by how old they are | Unpaid as of (date) |
| **FAR 4** | Cash paid out in a month (checks and ADA) against the NCA received | Fiscal Year, Month |
| **FAR 5** | Money collected through Official Receipts, per revenue account | Fiscal Year, Quarter |

FAR 1, 1-A, 3 and 4 read ready-made SQL views, so their definitions live in one place:
`v_far1_figures` (file 57), `v_far1a_accounts` (file 58, built on 57), `v_far3_obligations` (file 59) and `v_far4_cash` (file 60). FAR 1 and FAR 1-A therefore always show the same totals.
FAR 3's view holds the RFAs / LAAs and their raw dates and amounts; the report applies the chosen "Unpaid as of" date itself. FAR 4's view lists every check, ADA and NCA with its date, amount and bank account; the report picks the month and adds them up per bank account. FAR 5 reads the tables directly.

---

## Where the data comes from — the processes

A FAR report creates no data. Everything on it is entered in one of these processes and only read here, in this order of the budget flow:

| # | Process (sidebar) | What the user does there | What it gives the FARs | Used by |
|---|---|---|---|---|
| 1 | **Budget Proposal** (COB Preparation) — the *budget request* | Offices file a budget request (programs → projects → budget lines); FMD endorses and the Budget Head approves it | The approved budget lines → **Appropriation**; the program / project / account on every row | FAR 1, 1-A |
| 2 | **Budget Revision** (Amendment) | Revision, Realignment or Supplemental request that moves money between lines or adds new projects | Changes a line's revised amount, so it changes **Appropriation** once approved | FAR 1, 1-A |
| 3 | **SARO Registry** (Registry/NCA) | Treasury / FMD records each SARO and the NCAs under it | SARO card on FAR 1; **NCA Received** on FAR 4 | FAR 1, 4 |
| 4 | **Request for Allocation (CBA)** | FMD reserves part of a budget line for an office | **Allotment** (reserved funds) | FAR 1, 1-A |
| 5 | **Request for Allocation (RFA / LAA)** | An office draws from its CBA to commit funds to a payee | **Allotment** (drawn funds), **Obligation**, and the RFA / LAA, payee, office and PO shown on FAR 3 | FAR 1, 1-A, 3 |
| 6 | **IAR Module** (Inventory) | Records inspection and acceptance of the delivery | FAR 3's **Due since** date | FAR 3 |
| 7 | **Disbursement Voucher** (DV Processing) | Accounting prepares the voucher for an RFA / LAA and routes it to Treasury | **Disbursement** (gross amount, release date) and the DV no. / status on FAR 3 | FAR 1, 1-A, 3, 4 |
| 8 | **Disbursement Preparation** (checks) | Treasury prepares and releases the check; this moves the DV to RELEASED | **Paid this month — Check**, check numbers, payees | FAR 4 |
| 9 | **Official Receipts** (collections) | Cashier records money collected, by revenue account | Everything on FAR 5 | FAR 5 |
| — | **Set-up screens** (Chart of Accounts, Program / Project, Responsibility Center, Vendors, Banks Accounts, Fiscal Year) | Maintain the names and codes | Account titles, program / project names, office names, payee names, bank account names | all |

In short: **FAR 1 / 1-A** follow one budget line through Budget Request → (Revision) → CBA → RFA / LAA → DV. **FAR 3** is the RFA / LAA and its DV viewed as "committed but not paid". **FAR 4** is the Treasury side (SARO / NCA and checks). **FAR 5** is the collection side (Official Receipts).

### How to read the diagrams

Each FAR below opens with its own diagram, one line per column. Read it left to right: the **column you see on the report** (green) → the **plain-language figure** behind it (grey, e.g. "Final approved budget", "CBA value") → the **process** where it is entered (blue). One column, one line — no mixing. Yellow boxes are worked out by the report itself. The exact database tables and columns are listed in the tables just under each diagram.

Which tables each report reads, at a glance (● = reads it):

| Table (fed by process) | FAR 1 | FAR 1-A | FAR 3 | FAR 4 | FAR 5 |
|---|:-:|:-:|:-:|:-:|:-:|
| `budget_req`, `budget_line_items` (Budget Proposal, Budget Revision) | ● | ● | ● | | |
| `budget_allocation`, `budget_line_item_earmark` (CBA, RFA / LAA) | ● | ● | ● | | |
| `fund_tracking` (SARO Registry) | ● (SARO card) | | | ● (NCA) | |
| `inspection_acceptance_report` (IAR Module) | | | ● | | |
| `disbursement_vouchers` (Disbursement Voucher) | ● | ● | ● | ● (PS / MOOE / CO split) | |
| `checks`, `ada_releases` (Disbursement Preparation) | | | | ● | |
| `official_receipts`, `official_receipt_lines` (Official Receipts) | | | | | ● |

---

## FAR 1 and FAR 1-A — the five figures

| Figure | Comes from (process) | In plain words | Database column |
|---|---|---|---|
| **Appropriation** | **Budget Proposal** (the approved budget request), changed by **Budget Revision** | The approved budget | `budget_line_items → revised_amount` of every line of an **Approved** budget request (`budget_req → status_id`, `settings_status → name = 'Approved'`), for the year in `budget_req → fiscal_yr`. `revised_amount` is the approved amount plus what approved revisions added or took away |
| **Allotment** | **Request for Allocation (CBA)**, then **RFA / LAA** | Funds reserved on a budget line by a CBA, plus what RFAs / LAAs have already taken from it | `budget_line_item_earmark → amount`, where `status` is `active` (reserved by a CBA), or `converted` on an RFA / LAA (`budget_allocation → allocation_type`) |
| **Obligation** | **RFA / LAA** (once fully approved) | What approved RFAs / LAAs committed, shown by the quarter they were approved | `budget_line_item_earmark → amount` of RFA / LAA rows. Approval date: `status_change_log → changed_at` (status "Approved"), else `budget_line_item_earmark → released_at` |
| **Disbursement** | **Disbursement Voucher**, paid by Treasury | What was actually paid, by the quarter Treasury released the payment | `disbursement_vouchers → gross_amount` of the DV the RFA / LAA is paid through (`budget_allocation → dv_id`), only if its status is **RELEASED**. Date: `disbursement_vouchers → treasury_released_at`. If one DV pays several RFAs, the amount is split by what each took |
| **Balances** | the report itself | What is left at each step | calculated — see below |

Balances: **Not yet released** = Appropriation − Allotment · **Not yet obligated** = Allotment − Obligation · **Not yet paid** = Obligation − Disbursement. A negative balance shows in red.

Office filter: Appropriation follows `budget_req → rc_id` (the office that filed the budget request). Allotment, Obligation and Disbursement follow `budget_allocation → requesting_rc_id` (the office on the CBA / RFA / LAA).

---

## FAR 1 — Budget Status

**Where the data comes from** — each report column (green) with the figure behind it (grey) and the process that enters it (blue). The balances are worked out by the report itself (yellow).

```mermaid
flowchart LR
    classDef out fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef data fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef proc fill:#dbeafe,stroke:#2563eb,color:#1e3a8a
    classDef calc fill:#fef3c7,stroke:#d97706,color:#78350f
    classDef gap fill:#fee2e2,stroke:#dc2626,color:#7f1d1d,stroke-dasharray: 4 3

    R1["Program / Project"]:::out --> D1["Program and project names on the budget request"]:::data --> A1["Budget Proposal"]:::proc
    R2["Appropriation"]:::out --> D2["Final approved budget, after approved revisions"]:::data --> A2["Budget Proposal + Budget Revision"]:::proc
    R3["Allotment"]:::out --> D3["CBA value, plus what RFAs / LAAs already drew"]:::data --> A3["Request for Allocation — CBA / RFA / LAA"]:::proc
    R4["Obligations Q1–Q4, Total"]:::out --> D4["Approved RFA / LAA amount, by quarter approved"]:::data --> A4["Request for Allocation — RFA / LAA"]:::proc
    R5["Disbursements Q1–Q4, Total"]:::out --> D5["Amount paid on the voucher, by quarter Treasury released it"]:::data --> A5["Disbursement Voucher"]:::proc
    R6["Card: SARO received"]:::out --> D6["SARO amount received"]:::data --> A6["SARO Registry"]:::proc
    R7["Not yet released"]:::out --> C7["Appropriation − Allotment"]:::calc
    R8["Not yet obligated"]:::out --> C8["Allotment − Obligation"]:::calc
    R9["Not yet paid"]:::out --> C9["Obligation − Disbursement"]:::calc
```

| Screen column | Comes from (process) | What it shows | Database column |
|---|---|---|---|
| Program (section row) | Budget Proposal (program picked on the request); name from Program set-up | Program name | `program → program_name` (via `budget_req_program → program_code`) |
| Project | Budget Proposal (project on the request); name from Project set-up | Project name and code | `project → project_name`, `budget_req_project → project_code` |
| Appropriation | Budget Proposal + Budget Revision | Approved budget | `budget_line_items → revised_amount` |
| Allotment | CBA, RFA / LAA | Reserved / drawn funds | `budget_line_item_earmark → amount` |
| Obligations Q1–Q4, Total | RFA / LAA approval | Committed per quarter, then the year | `budget_line_item_earmark → amount` + approval date |
| Disbursements Q1–Q4, Total | Disbursement Voucher (released by Treasury) | Paid per quarter, then the year | `disbursement_vouchers → gross_amount` + `treasury_released_at` |
| Not yet released / obligated / paid | the report | Balances | calculated |
| Card: SARO received | SARO Registry | Total of SAROs of the year (information only; not part of Allotment) | `fund_tracking → amount` where `tracking_type_id = 1` and `fiscal_year` matches |

A budget line with no project (a COE line) is counted too, under **"No program (COE and unassigned lines)"**.

## FAR 1-A — By Expense Type

**Where the data comes from** — the same figures as FAR 1 (same view, so the totals always match), cut by account instead of by project.

```mermaid
flowchart LR
    classDef out fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef data fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef proc fill:#dbeafe,stroke:#2563eb,color:#1e3a8a
    classDef calc fill:#fef3c7,stroke:#d97706,color:#78350f
    classDef gap fill:#fee2e2,stroke:#dc2626,color:#7f1d1d,stroke-dasharray: 4 3

    R1["Account"]:::out --> D1["Account code and title of the budget line"]:::data --> A1["Budget Proposal + Chart of Accounts"]:::proc
    R2["Appropriation"]:::out --> D2["Final approved budget, after approved revisions"]:::data --> A2["Budget Proposal + Budget Revision"]:::proc
    R3["Allotment"]:::out --> D3["CBA value, plus what RFAs / LAAs already drew"]:::data --> A3["Request for Allocation — CBA / RFA / LAA"]:::proc
    R4["Obligation"]:::out --> D4["Approved RFA / LAA amount"]:::data --> A4["Request for Allocation — RFA / LAA"]:::proc
    R5["Disbursement"]:::out --> D5["Amount paid on the voucher"]:::data --> A5["Disbursement Voucher"]:::proc
    R6["Group heading<br/>PS / MOOE / CO / Others"]:::out --> D6["Account code: 5-01 PS · 5-02 MOOE · 1- CO · other = Others"]:::data --> A6["Chart of Accounts set-up"]:::proc
    R7["Not yet released / obligated / paid"]:::out --> C7["Same three balances as FAR 1"]:::calc
    R8["Subtotal per group and Grand Total"]:::out --> C8["Sum of the rows, Grand Total = FAR 1 Grand Total"]:::calc
```

| Screen column | Comes from (process) | What it shows | Database column |
|---|---|---|---|
| Account | Budget Proposal (the account chosen on each budget line); title from Chart of Accounts | Account code and title | `chart_of_accounts → account_code`, `account_title` (from `budget_line_items → account_id`) |
| Appropriation / Allotment / Obligation / Disbursement | same processes as FAR 1 | Same figures as FAR 1, one total for the year | same as above |
| Not yet released / obligated / paid | the report | Balances | calculated |
| Group heading (PS / MOOE / CO / Others) | Chart of Accounts (set-up) | Account code starts with `5-01` = PS · `5-02` = MOOE · `1-` = CO · anything else = Others | `chart_of_accounts → account_code` |

Each group ends with a Subtotal; the Grand Total equals FAR 1's Grand Total.

---

## FAR 3 — Unpaid Obligations (aging)

**Where the data comes from** — each report column (green) with the figure behind it (grey) and the process that enters it (blue). Days / Age and the cards are worked out by the report (yellow).

```mermaid
flowchart LR
    classDef out fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef data fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef proc fill:#dbeafe,stroke:#2563eb,color:#1e3a8a
    classDef calc fill:#fef3c7,stroke:#d97706,color:#78350f
    classDef gap fill:#fee2e2,stroke:#dc2626,color:#7f1d1d,stroke-dasharray: 4 3

    R1["RFA / LAA No."]:::out --> D1["Document number stamped on final approval, type, project"]:::data --> A1["Request for Allocation — RFA / LAA"]:::proc
    R2["Payee"]:::out --> D2["Supplier chosen on the request"]:::data --> A2["Request for Allocation — RFA / LAA + Vendors set-up"]:::proc
    R3["Office"]:::out --> D3["Requesting office"]:::data --> A3["Request for Allocation — RFA / LAA + Responsibility Center set-up"]:::proc
    R4["PO / DV"]:::out --> D4["PO number, voucher number and voucher status"]:::data --> A4["RFA / LAA + Disbursement Voucher"]:::proc
    R5["Obligated"]:::out --> D5["Date the RFA / LAA was approved"]:::data --> A5["Request for Allocation — RFA / LAA"]:::proc
    R6["Due since"]:::out --> D6["Date delivery was accepted, else inspection started, else approval date"]:::data --> A6["IAR Module"]:::proc
    R7["Unpaid"]:::out --> D7["Approved RFA / LAA amount less what its voucher paid by the chosen date"]:::data --> A7["RFA / LAA + Disbursement Voucher"]:::proc
    R8["Days / Age"]:::out --> C8["Days since Due since: 0–30 · 31–90 · 91–365 · over 365"]:::calc
    R9["Cards: unpaid per age band"]:::out --> C9["Total of Unpaid in each age band"]:::calc
```

One row per approved RFA / LAA that is committed on the chosen date and not fully paid.

| Screen column | Comes from (process) | What it shows | Database column |
|---|---|---|---|
| RFA / LAA No. | RFA / LAA (number stamped on final approval) | Document number, type, project | `budget_allocation → allocation_number` (else `request_referrence_no`), `allocation_type`; `budget_req_project → project_code` |
| Payee | RFA / LAA (vendor chosen on the request); name from Vendors set-up | Supplier | `vendors → vendor_name` (via `budget_allocation → vendor_id`) |
| Office | RFA / LAA (requesting office); name from Responsibility Center set-up | Requesting office | `responsibility_code → rc_name` (via `budget_allocation → requesting_rc_id`) |
| PO / DV | PO number from the RFA / LAA; voucher from Disbursement Voucher | Purchase order and payment voucher, with its status | `budget_allocation → po_number`; `disbursement_vouchers → dv_no`, status (`settings_status → name`) |
| Obligated | RFA / LAA approval | Date it was approved | `status_change_log → changed_at`, else `budget_line_item_earmark → released_at` |
| Due since | IAR Module (delivery accepted / inspection report opened); else RFA / LAA approval | Date it became payable: delivery accepted, else the inspection report opened, else the approval date | `inspection_acceptance_report → delivery_accepted_at`, `created_at` (matched by `po_number`) |
| Days / Age | the report | Days since due; badge 0–30, 31–90, 91–365, over 365 | calculated |
| Unpaid | RFA / LAA (amount) less Disbursement Voucher (paid) | Obligated amount less what its released DV paid by that date | `budget_line_item_earmark → amount`, `disbursement_vouchers → gross_amount`, `treasury_released_at` |

Cards: total unpaid in each age band.

---

## FAR 4 — Monthly Disbursements (cash)

**Where the data comes from** — each report column (green) with the figure behind it (grey) and the process that enters it (blue). The ADA line is red: no screen enters it yet.

```mermaid
flowchart LR
    classDef out fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef data fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef proc fill:#dbeafe,stroke:#2563eb,color:#1e3a8a
    classDef calc fill:#fef3c7,stroke:#d97706,color:#78350f
    classDef gap fill:#fee2e2,stroke:#dc2626,color:#7f1d1d,stroke-dasharray: 4 3

    R1["Bank Account"]:::out --> D1["Bank name, account name and number"]:::data --> A1["Banks Accounts set-up"]:::proc
    R2["NCA Received"]:::out --> D2["NCA amounts received up to the end of the month"]:::data --> A2["SARO Registry — NCA tab"]:::proc
    R3["Paid this month · Check"]:::out --> D3["Checks dated in the month"]:::data --> A3["Disbursement Preparation"]:::proc
    R4["Paid this month · ADA"]:::out --> D4["ADA dated in the month — stays at ₱0 for now"]:::gap --> A4["ADA release — no screen enters it yet"]:::gap
    R5["Paid for PS / MOOE / CO / Others"]:::out --> D5["Type of expense on the voucher"]:::data --> A5["Disbursement Voucher"]:::proc
    R6["Paid Year to Date"]:::out --> D6["Checks and ADA from January to the end of the month"]:::data --> A6["Disbursement Preparation"]:::proc
    R7["Payments this month (list)"]:::out --> D7["Each check / ADA: number, date, payee, DV number"]:::data --> A7["Disbursement Preparation"]:::proc
    R8["Total this Month"]:::out --> C8["Check + ADA"]:::calc
    R9["NCA Balance"]:::out --> C9["NCA Received − Paid Year to Date"]:::calc
```

One row per bank account.

| Screen column | Comes from (process) | What it shows | Database column |
|---|---|---|---|
| Bank Account | Banks Accounts set-up | Name and number | `bank_accounts → account_name`, `bank_name`, `account_number` |
| NCA Received | SARO Registry (NCA tab) | NCAs received up to the end of the month | `fund_tracking → amount` where `tracking_type_id = 2`, matched by `bank_account_no = bank_accounts → account_number` |
| Paid this month · Check | Disbursement Preparation (check prepared by Treasury) | Checks dated in the month | `checks → amount`, `check_date` (cancelled / void ones left out) |
| Paid this month · ADA | ADA releases (not yet entered by any screen) | ADA dated in the month | `ada_releases → amount`, `ada_date` (cancelled ones left out) |
| Paid for PS / MOOE / CO / Others | Disbursement Voucher (the account on the voucher) | The month's payments by type of expense | `disbursement_vouchers → account_code` (`5-01` PS · `5-02` / `5-03` MOOE · `1-06` / `1-07` CO · else Others) |
| Total this Month | the report | Checks + ADA | calculated |
| Paid Year to Date | Disbursement Preparation, ADA | January up to the end of the month | `checks → amount`, `ada_releases → amount` |
| NCA Balance | the report | NCA Received − Paid Year to Date | calculated |
| Payments this month (list) | Disbursement Preparation; DV from Disbursement Voucher | Each check / ADA: number, date, payee, DV no. | `checks → check_number`, `payee`; `ada_releases → ada_no`, `payee`; `disbursement_vouchers → dv_no` (found through `checks → dv_number`, `ada_releases → dv_number`) |

## FAR 5 — Quarterly Receipts (cash)

**Where the data comes from** — each report column (green) with the figure behind it (grey) and the process that enters it (blue). The totals are worked out by the report (yellow).

```mermaid
flowchart LR
    classDef out fill:#dcfce7,stroke:#16a34a,color:#14532d
    classDef data fill:#f3f4f6,stroke:#6b7280,color:#111827
    classDef proc fill:#dbeafe,stroke:#2563eb,color:#1e3a8a
    classDef calc fill:#fef3c7,stroke:#d97706,color:#78350f
    classDef gap fill:#fee2e2,stroke:#dc2626,color:#7f1d1d,stroke-dasharray: 4 3

    R1["Revenue Account"]:::out --> D1["Account on each receipt line and its title"]:::data --> A1["Official Receipts + Chart of Accounts set-up"]:::proc
    R2["1st / 2nd / 3rd month"]:::out --> D2["Amount collected, by month of the receipt date"]:::data --> A2["Official Receipts"]:::proc
    R3["Card: official receipts"]:::out --> D3["Number of receipts"]:::data --> A3["Official Receipts"]:::proc
    R4["Quarter Total"]:::out --> C4["The three months added"]:::calc
    R5["Year to Date"]:::out --> C5["January up to the end of the quarter"]:::calc
```

One row per revenue account.

| Screen column | Comes from (process) | What it shows | Database column |
|---|---|---|---|
| Revenue Account | Official Receipts (account on each receipt line); title from Chart of Accounts | Account code and title | `official_receipt_lines → account_code`; `chart_of_accounts → account_title` |
| 1st / 2nd / 3rd month | Official Receipts | Collected in each month of the quarter | `official_receipt_lines → amount`, by month of `official_receipts → or_date` |
| Quarter Total | the report | The three months added | same |
| Year to Date | the report | January up to the end of the quarter | same |
| Card: official receipts | Official Receipts | Number of receipts | `official_receipts → receipt_id` |

---

## Good to know

- **FAR 1 vs FAR 4 differ on purpose.** FAR 1 counts the voucher's gross amount (budget view, from the Disbursement Voucher); FAR 4 counts the check / ADA amount actually paid (cash view, from Disbursement Preparation).
- **Appropriation includes approved revisions.** A Budget Revision (revision, realignment or supplemental) that is approved changes the line's revised amount, so FAR 1 / 1-A show the budget *after* amendments, not only the original budget request. A supplemental request also creates its own budget request lines (a project not in the original request) that FAR 1 picks up.
- **Appropriation only counts an Approved budget request.** A request still in For Review / Endorsed / Returned shows nothing, however many lines it has.
- **COE lines.** Budget lines saved without a project are COE. They appear under "No program" in FAR 1 and under their account in FAR 1-A.
- **Office filter needs a requesting office.** If an RFA / CBA has no `requesting_rc_id`, its Allotment / Obligation / Disbursement disappear when the report is limited to one office (Appropriation still shows).
- **FAR 4 limits.** Nothing in the app writes `ada_releases` yet, so the ADA column stays at ₱0. A check is linked to its DV by `checks → dv_id`, else by `checks → dv_number`, so the PS / MOOE / CO split works. A check whose DV number matches no voucher falls into "Others".
  - *Why both:* when a check is prepared (`CheckProcessingService::saveCheck()`), the app saves only the DV **number** on the check, not the DV **id**, so `checks → dv_id` stays empty. The table design says `dv_id` is the real link (`28 - fims_checks.sql`); every other check screen already matches by number. A replacement check copies the old check's two fields, so it has the same gap.
  - *To fix at the source:* add `dv_id` to the check INSERT in `saveCheck()`, then fill old checks once: `UPDATE fims.checks c SET dv_id = d.dv_id FROM fims.disbursement_vouchers d WHERE d.dv_no = c.dv_number AND c.dv_id IS NULL;`. Not done yet; the report works either way.
- **FAR 5 limits.** Receipts have no status column, so a cancelled receipt cannot be left out.
