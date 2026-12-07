# FAR reports — where each column comes from

National Housing Authority · FIMS. Five read-only reports (nothing is saved or changed). This page says, for every column you see on screen, **which database table and column feeds it**.
Updated 2026-12-07.

Names are written `table → column` (all tables are in the `fims` schema).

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

## FAR 1 and FAR 1-A — the five figures

| Figure | In plain words | Database column |
|---|---|---|
| **Appropriation** | The approved budget | `budget_line_items → revised_amount` of every line of an **Approved** budget request (`budget_req → status_id`, `settings_status → name = 'Approved'`), for the year in `budget_req → fiscal_yr` |
| **Allotment** | Funds reserved on a budget line by a CBA, plus what RFAs / LAAs have already taken from it | `budget_line_item_earmark → amount`, where `status` is `active` (reserved), or `converted` on an RFA / LAA (`budget_allocation → allocation_type`) |
| **Obligation** | What approved RFAs / LAAs committed, shown by the quarter they were approved | `budget_line_item_earmark → amount` of RFA / LAA rows. Approval date: `status_change_log → changed_at` (status "Approved"), else `budget_line_item_earmark → released_at` |
| **Disbursement** | What was actually paid, by the quarter Treasury released the payment | `disbursement_vouchers → gross_amount` of the DV the RFA / LAA is paid through (`budget_allocation → dv_id`), only if its status is **RELEASED**. Date: `disbursement_vouchers → treasury_released_at`. If one DV pays several RFAs, the amount is split by what each took |
| **Balances** | What is left at each step | calculated — see below |

Balances: **Not yet released** = Appropriation − Allotment · **Not yet obligated** = Allotment − Obligation · **Not yet paid** = Obligation − Disbursement. A negative balance shows in red.

Office filter: Appropriation follows `budget_req → rc_id`. Allotment, Obligation and Disbursement follow `budget_allocation → requesting_rc_id`.

---

## FAR 1 — Budget Status

| Screen column | What it shows | Database column |
|---|---|---|
| Program (section row) | Program name | `program → program_name` (via `budget_req_program → program_code`) |
| Project | Project name and code | `project → project_name`, `budget_req_project → project_code` |
| Appropriation | Approved budget | `budget_line_items → revised_amount` |
| Allotment | Reserved / drawn funds | `budget_line_item_earmark → amount` |
| Obligations Q1–Q4, Total | Committed per quarter, then the year | `budget_line_item_earmark → amount` + approval date |
| Disbursements Q1–Q4, Total | Paid per quarter, then the year | `disbursement_vouchers → gross_amount` + `treasury_released_at` |
| Not yet released / obligated / paid | Balances | calculated |
| Card: SARO received | Total of SAROs of the year (information only; not part of Allotment) | `fund_tracking → amount` where `tracking_type_id = 1` and `fiscal_year` matches |

A budget line with no project (a COE line) is counted too, under **"No program (COE and unassigned lines)"**.

## FAR 1-A — By Expense Type

| Screen column | What it shows | Database column |
|---|---|---|
| Account | Account code and title | `chart_of_accounts → account_code`, `account_title` (from `budget_line_items → account_id`) |
| Appropriation / Allotment / Obligation / Disbursement | Same figures as FAR 1, one total for the year | same as above |
| Not yet released / obligated / paid | Balances | calculated |
| Group heading (PS / MOOE / CO / Others) | Account code starts with `5-01` = PS · `5-02` = MOOE · `1-` = CO · anything else = Others | `chart_of_accounts → account_code` |

Each group ends with a Subtotal; the Grand Total equals FAR 1's Grand Total.

---

## FAR 3 — Unpaid Obligations (aging)

One row per approved RFA / LAA that is committed on the chosen date and not fully paid.

| Screen column | What it shows | Database column |
|---|---|---|
| RFA / LAA No. | Document number, type, project | `budget_allocation → allocation_number` (else `request_referrence_no`), `allocation_type`; `budget_req_project → project_code` |
| Payee | Supplier | `vendors → vendor_name` (via `budget_allocation → vendor_id`) |
| Office | Requesting office | `responsibility_code → rc_name` (via `budget_allocation → requesting_rc_id`) |
| PO / DV | Purchase order and payment voucher, with its status | `budget_allocation → po_number`; `disbursement_vouchers → dv_no`, status (`settings_status → name`) |
| Obligated | Date it was approved | `status_change_log → changed_at`, else `budget_line_item_earmark → released_at` |
| Due since | Date it became payable: delivery accepted, else the inspection report opened, else the approval date | `inspection_acceptance_report → delivery_accepted_at`, `created_at` (matched by `po_number`) |
| Days / Age | Days since due; badge 0–30, 31–90, 91–365, over 365 | calculated |
| Unpaid | Obligated amount less what its released DV paid by that date | `budget_line_item_earmark → amount`, `disbursement_vouchers → gross_amount`, `treasury_released_at` |

Cards: total unpaid in each age band.

---

## FAR 4 — Monthly Disbursements (cash)

One row per bank account.

| Screen column | What it shows | Database column |
|---|---|---|
| Bank Account | Name and number | `bank_accounts → account_name`, `bank_name`, `account_number` |
| NCA Received | NCAs received up to the end of the month | `fund_tracking → amount` where `tracking_type_id = 2`, matched by `bank_account_no = bank_accounts → account_number` |
| Paid this month · Check | Checks dated in the month | `checks → amount`, `check_date` (cancelled / void ones left out) |
| Paid this month · ADA | ADA dated in the month | `ada_releases → amount`, `ada_date` (cancelled ones left out) |
| Paid for PS / MOOE / CO / Others | The month's payments by type of expense | `disbursement_vouchers → account_code` (`5-01` PS · `5-02` / `5-03` MOOE · `1-06` / `1-07` CO · else Others) |
| Total this Month | Checks + ADA | calculated |
| Paid Year to Date | January up to the end of the month | `checks → amount`, `ada_releases → amount` |
| NCA Balance | NCA Received − Paid Year to Date | calculated |
| Payments this month (list) | Each check / ADA: number, date, payee, DV no. | `checks → check_number`, `payee`; `ada_releases → ada_no`, `payee`; `disbursement_vouchers → dv_no` (found through `checks → dv_number`, `ada_releases → dv_number`) |

## FAR 5 — Quarterly Receipts (cash)

One row per revenue account.

| Screen column | What it shows | Database column |
|---|---|---|
| Revenue Account | Account code and title | `official_receipt_lines → account_code`; `chart_of_accounts → account_title` |
| 1st / 2nd / 3rd month | Collected in each month of the quarter | `official_receipt_lines → amount`, by month of `official_receipts → or_date` |
| Quarter Total | The three months added | same |
| Year to Date | January up to the end of the quarter | same |
| Card: official receipts | Number of receipts | `official_receipts → receipt_id` |

---

## Good to know

- **FAR 1 vs FAR 4 differ on purpose.** FAR 1 counts the voucher's gross amount (budget view); FAR 4 counts the check / ADA amount actually paid (cash view).
- **COE lines.** Budget lines saved without a project are COE. They appear under "No program" in FAR 1 and under their account in FAR 1-A.
- **Office filter needs a requesting office.** If an RFA / CBA has no `requesting_rc_id`, its Allotment / Obligation / Disbursement disappear when the report is limited to one office (Appropriation still shows).
- **FAR 4 limits.** Nothing in the app writes `ada_releases` yet, so the ADA column stays at ₱0. A check is linked to its DV by `checks → dv_id`, else by `checks → dv_number`, so the PS / MOOE / CO split works. A check whose DV number matches no voucher falls into "Others".
  - *Why both:* when a check is prepared (`CheckProcessingService::saveCheck()`), the app saves only the DV **number** on the check, not the DV **id**, so `checks → dv_id` stays empty. The table design says `dv_id` is the real link (`28 - fims_checks.sql`); every other check screen already matches by number. A replacement check copies the old check's two fields, so it has the same gap.
  - *To fix at the source:* add `dv_id` to the check INSERT in `saveCheck()`, then fill old checks once: `UPDATE fims.checks c SET dv_id = d.dv_id FROM fims.disbursement_vouchers d WHERE d.dv_no = c.dv_number AND c.dv_id IS NULL;`. Not done yet; the report works either way.
- **FAR 5 limits.** Receipts have no status column, so a cancelled receipt cannot be left out.
