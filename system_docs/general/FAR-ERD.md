# FAR Reports — ERD

The DBM **Financial Accountability Reports** are built from existing FIMS tables. There are no SQL views and no new
tables: every query is in `app/services/FarReportService.php` (using `LEFT JOIN`), exposed by
`app/routes/far_report.php`. Nothing is written to the database.

| Report | What it shows | API |
|---|---|---|
| **FAR 1** | Appropriations, Allotments, Obligations, Disbursements and Balances, per Program / Project (by quarter) | `GET /api/far_report/far1?fiscal_year=2026` |
| **FAR 1-A** | Same as FAR 1, per Object of Expenditure (PS / MOOE / CO / Others) and account | `GET /api/far_report/far1a?fiscal_year=2026` |
| **FAR 3** | Aging of unpaid obligations from any fiscal year: 0–30, 31–90, 91–365, over 365 days | `GET /api/far_report/far3?as_of=2026-11-30` |
| **FAR 4** | Monthly Report of Disbursements: checks + ADA per bank account, against NCAs received | `GET /api/far_report/far4?fiscal_year=2026&month=11` |
| **FAR 4** (NHA layout) | Same report per Program / Project: the month's released DVs by PS / MOOE / Fin. Exp / CO, plus prior years' payables, Previous Report / This Month / As of Date | `GET /api/far_report/far4p?fiscal_year=2026&month=11` |
| **FAR 5** | Quarterly Report of Revenues and Other Receipts: Collection Reports and Official Receipts per classification of revenue, with deposits | `GET /api/far_report/far5?fiscal_year=2026&quarter=4` |

## Diagram

```mermaid
erDiagram
    budget_req ||--o{ budget_req_program : "FAR1 appropriation"
    budget_req_program ||--o{ budget_req_project : ""
    budget_req_project ||--o{ budget_line_items : "amounts"
    budget_line_items }o--|| chart_of_accounts : "FAR1-A account"

    budget_allocation }o--|| settings_status : "Approved = allotted (LAA) / obligated (RFA)"
    budget_allocation ||--o{ status_change_log : "date it was Approved"
    budget_allocation ||--o{ budget_allocation_project : "project blocks + line_transaction"
    budget_allocation_project }o--o| program : "FAR1 grouping"
    budget_allocation_project }o--o| project : "FAR1 grouping"
    budget_allocation }o--o| disbursement_vouchers : "FAR1 paid / FAR3 unpaid"
    budget_allocation }o--o| inspection_acceptance_report : "FAR3 due date (po_number)"

    fund_tracking }o--|| fund_tracking_type : "1 SARO (FAR1) / 2 NCA (FAR4)"
    fund_tracking }o--o| bank_accounts : "NCA bank account (FAR4)"
    disbursement_vouchers ||--o{ checks : "FAR4 check"
    disbursement_vouchers ||--o{ ada_releases : "FAR4 ADA (dv_number)"
    bank_accounts ||--o{ checks : ""
    bank_accounts ||--o{ ada_releases : ""

    official_receipts ||--o{ official_receipt_lines : "FAR5 collections"
    official_receipt_lines }o--|| chart_of_accounts : "FAR5 revenue account"
```

## Where each number comes from

| Figure | Source |
|---|---|
| Appropriation | Approved `budget_req` → `budget_line_items.revised_amount` (`suggested_amount` + the revision / realignment / supplemental ledger = the COB's Revised Amount); COE lines (no project) included |
| Allotment | What is reserved on the budget lines: `budget_line_item_earmark` rows `active` (CBA / CFA) + `converted` (drawn by an RFA / LAA) = the COB's "CBA Requested". The SARO total (`fund_tracking` type 1) is shown as a card only |
| Obligation | Approved RFAs **and LAAs**: their `converted` earmark rows (the draw that raises `budget_line_items.obligation`) |
| Obligation date | When the RFA / LAA was Approved (`status_change_log`), else the earmark's `released_at` (written at approval) |
| Disbursement | The DV an RFA / LAA is drawn into (`budget_allocation.dv_id`) once its status is RELEASED: the voucher's `gross_amount` spread over the RFAs / LAAs it pays, in proportion to what each drew; dated by `treasury_released_at` |
| Balances | Not yet released = Appropriation − Allotment (COB Remaining Balance) · Not yet obligated = Allotment − Obligation (still held by CBAs) · Not yet paid = Obligation − Disbursement (RFA / LAA Monitoring Account Payable) |
| FAR 3 unpaid | Approved RFAs **and LAAs** of any fiscal year (their `converted` earmarks, same as FAR 1's Obligation), obligated on or before `as_of`: Obligated − Paid, where Paid = the DV's share (as in FAR 1's Disbursement) once the DV is RELEASED on or before `as_of`. A part-paid RFA / LAA lists only what is still unpaid; a cancelled or unreleased DV leaves it fully unpaid |
| FAR 3 due date | The day the PO's delivery was accepted (`inspection_acceptance_report.delivery_accepted_at`), else the day its IAR was opened (`created_at`), else the obligation date (an RFA / LAA with no PO or no delivery); only dates on or before `as_of` count. Days run from there to `as_of` |
| FAR 4 | `checks` (`check_date`) + `ada_releases` (`ada_date`); NCAs = `fund_tracking` type 2 |
| FAR 5 | `collection_reports` + `collection_report_lines` (collections) and `collection_report_deposits` (deposits) + `official_receipts` + `official_receipt_lines` (credited accounts), classified by `chart_of_accounts` code |
| PS / MOOE / CO (FAR 1-A) | From the budget line's account code, the COB's rule: `5-01` PS, `5-02` MOOE, any other `1-…` account CO, anything else Others. FAR 1-A uses FAR 1's figures per `budget_line_items.account_id` → `chart_of_accounts`, so its totals equal FAR 1's |
| PS / MOOE / CO (FAR 4) | From the paid DV line's account code: `5-01` PS, `5-02`/`5-03` MOOE, `1-06`/`1-07` CO, anything else Others |

## Notes
- Obligation = Approved RFA or LAA (FIMS has no separate ORS table); a CBA only reserves (Allotment).
- FAR 1 counts a payment only in the fiscal year it is released; a later-year payment of an earlier year's obligation shows in FAR 3.
- FAR 1 (and its Q1–Q4 columns) uses the quarter an RFA / LAA was approved; one approved just before the year counts in Q1, just after it in Q4.
- FAR 3 has no fiscal year filter: it is a snapshot of every unpaid obligation on the `as_of` date, so older
  unpaid obligations (including ones over 1 year) are included. Its total equals FAR 1's "Not yet paid" when `as_of` is the year's end
  and no earlier year's obligations are still open.
- FAR 3 limits: `budget_allocation.dv_id` is not cleared when a DV is cancelled (a cancelled DV pays nothing, so it shows as unpaid with its status); LAAs are
  not yet drawn into a DV, so they stay unpaid; an RFA / LAA with no PO has no delivery date, so it ages from the day it was approved.
- All appropriations count as "current" (FIMS does not mark continuing appropriations yet).
- FAR 1, 1-A and 3 follow the user's RC scope (their RC and the RCs under it; FMD and admins see all).
  FAR 4 and 5 are agency-wide.
