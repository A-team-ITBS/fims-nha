# Status of Funds

Registry → **Status of Funds**. Read-only: where each fund source stands — what is available, what has been disbursed — with the
records behind it, and a printable per-SARO statement (PDF). Page `app/pages/status-of-fund-page.php` (view `views/StatusOfFundPage.php`,
controller `StatusOfFundPageController`, menu item 972 under Registry 551), API `app/routes/status_of_fund.php`, service
`app/services/StatusOfFundService.php`. **No table of its own** — it reads what the other fund pages keep. The one column it depends on optionally is `budget_allocation.fund_tracking_id` (`03 - alter_table/68`, the SARO an RFA is charged to): with it
the statement lists the RFAs connected to a SARO exactly; without it the page works as before.

## What a "fund source" is

FIMS has no fund-source master table (`fund_source` is plain text on `fims.bank_accounts` and `fims.disbursement_vouchers`), so a fund source here is one of three
groups — the same three the **Type of Fund** of a budget line tells apart. There is **no Supplemental source**: a supplemental budget is a way of *adding* projects to the budget,
not a source of money (see "Supplemental budgets" below).

| Key | Fund source | Records | Budget lines (by Type of Fund) |
|---|---|---|---|
| `NG` | NG Subsidy | every SARO + NCA of `fims.fund_tracking`, **whatever its Nature of Fund** (a SUPPLEMENTAL-nature SARO is NG Subsidy too) | `NG SUPPORT - GAA / NF / UF` (`NG SUPPORT%`, `NG SUBSIDY%`) |
| `TRUST` | Trust Funds | TRUST FUND records and the OR records under them | `TRUST FUND` |
| `CORP` | Corporate Receipts | none — FIMS keeps no receipts record for them | `CORPORATE RECEIPT` (the COE budget is funded from it) |

An NCA follows its SARO's Program (`parent_id`); an NCA with no SARO has none. A record of any other tracking type belongs to no fund source. Soft-deleted records are never
counted. Each record counts in its own `fiscal_year`, a budget line in its budget request's.

## The figures

| Figure | NG | TRUST | CORP |
|---|---|---|---|
| SARO released | Σ SARO amounts | — | — |
| NCA released | Σ NCA amounts | — | — |
| Receipts | — | Σ OR amounts | — |
| Budget | — | — | Σ **revised amount** (`budget_line_items.revised_amount` = suggested + adjustment, the COB's Revised Amount) of the Corporate Receipt lines of **Approved** budget requests |
| **Funds available** | NCA released | Receipts | Budget |
| **Disbursed** | Σ gross amount of the **RELEASED** vouchers, each counted ONCE — see "Where a voucher counts" below | the RFA / LAA part only; `null` (shown "—", not 0) until an RFA / LAA of the Trust Fund type of fund has a released voucher | the same: RFA / LAA part only, `null` until one has a released voucher |
| Balance | available − disbursed | available − disbursed | available − disbursed |
| Utilization | disbursed / available × 100 (null when there is nothing to measure against) | null | disbursed / budget × 100 |
| Unreleased | SARO released − NCA released | — | — |

NG and CORP also come split **per Program**. NG: the SARO's `sub_program` → `fims.sub_program` → `fims.program` (a SARO with no sub-program is under "No program"; an NCA goes under
its SARO's program) with SARO released, NCA released, Disbursed, Undisbursed NCA (NCA released − disbursed) and Utilization (disbursed / NCA released). CORP: the budget line's own Program
block (`budget_req_program`; a COE request's lines have none, so they are "No program") with Budget, Disbursed, Undisbursed (budget − disbursed) and Utilization (disbursed / budget).
TRUST comes per trust fund, with the ORs under it (`receipts`, `or_count`); ORs with no trust fund are in the totals only.

Without `fund_tracking.dv_id` (the alter file has not been run) the SARO part is missing: NG's `disbursed` is only what the RFAs / LAAs brought, `null` when that is nothing.

### Supplemental budgets

A supplemental budget (Budget Amendment → **Supplemental** tab: new projects released by a DBM SARO) is not a fund source of its own. When it is approved its projects become budget lines
(tagged `supplemental_revision_id`) with the **Type of Fund of their project**, so they count where that Type of Fund says — NG SUPPORT → NG Subsidy, TRUST FUND → Trust Funds,
CORPORATE RECEIPT → Corporate Receipts — in the Corporate Receipts budget (their revised amount is the supplemental amount) and in what RFAs / LAAs drawing on them have disbursed. The SARO a
supplemental request is linked to (`budget_revision.supp_fund_tracking_id`) is a SARO like any other: it and its NCAs count in NG Subsidy. The link is what the **statement** uses (below).
Nothing shows for a supplemental budget until it is **Approved** (that is when its lines exist) and an RFA / LAA has drawn on them and a voucher is released.

## Where a voucher counts

A RELEASED disbursement voucher (`disbursement_vouchers.status_id` = RELEASED — the check is released) counts in a fund source by the first link it has. It is never counted twice.

1. **A SARO** — the voucher form's SARO field (`fund_tracking.dv_id`). Its gross amount is under NG Subsidy, in that SARO's program.
2. **An RFA / LAA** — the RFA / LAA the voucher is connected to (`budget_allocation.dv_id`, the voucher form's RFA field) drew from budget lines (`budget_line_item_earmark`, status `converted`). The voucher's gross amount is spread over those lines in proportion to what each drew — the same split the RFA / LAA Monitoring page uses — and each line says where its share goes, by its Type of Fund (a line a supplemental budget created included):

   | The budget line's Type of Fund | Fund source |
   |---|---|
   | `NG SUPPORT - GAA / NF / UF` (`NG SUPPORT%`, `NG SUBSIDY%`) | NG Subsidy |
   | `TRUST FUND` | Trust Funds |
   | `CORPORATE RECEIPT` | Corporate Receipts |
   | any other, or none | none on this page |

   The share is under the budget line's own program (`budget_req_program`) and in the fiscal year of its budget request, so the Fiscal Year filter and the per-program table follow the budget request, not the SARO.
3. **Neither** — counted nowhere. The page says so (below).

`vouchers` (in both API answers, always over every fiscal year) reconciles it: `released_count` / `released` (all RELEASED vouchers), `counted` (in a fund source), `not_counted`, `unlinked_count` / `unlinked` (no SARO and no live RFA / LAA — the ones to fix), `other_fund` (went through a budget line with no Type of Fund, or one that is not NG Support, Trust Fund or Corporate Receipt).

## API (`app/routes/status_of_fund.php`, behind the JWT middleware)

- `GET /status_of_fund/overview?fiscal_year=` — `data.fiscal_years` (years a live record or a budget request carries, newest first), `data.sources[]` (one summary row per
  fund source: the figures above plus the counts, and `disbursed_rfa` — the part of `disbursed` that came through an RFA / LAA), `data.totals`
  (`sources`, `available`, `disbursed`, `balance`, `utilization`) and `data.vouchers` (the reconciliation above).
- `GET /status_of_fund/source/{key}?fiscal_year=` — one fund source in full: the same row plus `programs[]` (NG / CORP) or `trust_funds[]` (TRUST), and `vouchers`.
  404 for a key other than `NG` / `TRUST` / `CORP`.
- `fiscal_year` omitted = every year combined.

The SARO → NCA tree on the page is the existing `GET /fund_tracking/list` (`type=SARO&type=NCA&roots_only=1&root_type=SARO`, plus `fiscal_year`) — every SARO, whatever its Nature of Fund.

## The statement (print type `SOF`)

The client's per-SARO workbooks (`for print` sheet — see "BATANGAS - August 2026.xls") as a PDF, built by `StatusOfFundPrintService` (A4 portrait, Helvetica 8pt, no
letterhead; HTML / PDF only, `format: 'docx'` answers 400). Layout: left-aligned title block (NATIONAL HOUSING AUTHORITY / STATUS OF FUNDS FOR <SARO description> /
(In Million Pesos) / As of <today>, plus a *Responsibility Center* line when an RC is picked), then a ruled table **PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED ·
ACCOUNTS PAYABLE**: the SARO (`SARO NO. … dated …`, its amount under OBLIGATED), each of its NCAs (amount under DISBURSED — the cash released), **TOTAL**, then
*Obligations:* — one row per RFA / LAA — **Total**, **B A L A N C E**, and Prepared / Reviewed / Noted by lines. Amounts are in million pesos to three decimals, a
negative in brackets. The sheet's *Validity Period* line is not printed: FIMS keeps no validity date on a SARO.

**Obligations** (`StatusOfFundService::loadObligations()`) — the *approved* RFAs / LAAs (those that drew from a CBA — `budget_line_item_earmark` rows `converted`, not deleted), found up to three ways, together:

- **Connected to the SARO** — the RFAs whose form names it: the RFA form has an optional **SARO** field (`03 - alter_table/68`, `budget_allocation.fund_tracking_id`). This is **exact**: everything such an RFA
  drew counts, on whatever budget lines, whatever their Sub-Program or Type of Fund. These rows carry `connected: true`; `connected` (statement) counts the RFAs / LAAs charged to the SARO whatever their
  status — a Draft already counts, though nothing is listed for it until it is approved and has drawn — and the SARO picker on the page shows the number next to each SARO. (An LAA has no SARO field, so
  today only RFAs are connected.) Soft-deleted RFAs never count. Without the column nothing is connected and the statement is exactly what it was before.
- **A SARO that supplemental budgets are linked to** (`budget_revision.supp_fund_tracking_id`; declined and deleted requests do not count) also lists **exactly** the RFAs / LAAs that drew on the budget lines
  its **approved** supplemental requests created (`budget_line_items.supplemental_revision_id`) — whatever those lines' Type of Fund (the SARO was picked on the request). `mode` = `supplemental`;
  `basis` says how many of the linked requests are approved. A request that is only Saved / Submitted has no lines yet: the statement says so (`note`) and lists nothing for it.
- **Any other SARO** — the RFAs / LAAs that name no SARO are matched **by its Sub-Program**: on NG Subsidy budget lines (Type of Fund NG SUPPORT) in a budget request of the SARO's fiscal year whose Program
  block has the SARO's `sub_program`. This is an approximation, and an RFA / LAA **connected to another SARO is left out** (it is listed under that one — so linking an RFA moves it off the guess). A line a
  supplemental budget created is left out (it belongs to the SARO of its own request). Two such SAROs of one Sub-Program and year show the same unconnected RFAs / LAAs; a SARO with no Sub-Program (or no
  fiscal year) matches none this way — it shows only what is connected to it, or says why there is nothing. `mode` = `sub_program`.

`basis` joins the ways in words ("… under the Sub-Program …, not connected to another SARO + RFAs / LAAs connected to this SARO (3)"), and the page's info line adds how many of the listed rows are connected.

Per RFA / LAA, in the order they were made:

| Column | Meaning |
|---|---|
| Payee | the RFA / LAA's vendor (`budget_allocation.vendor_id`), else the claimant of its voucher |
| Particulars / RFA # | its `description` / `allocation_number` |
| Obligated | what it drew on those lines (the sum of its `converted` earmark rows) |
| Disbursed | the gross amount of the **RELEASED** voucher it is connected to (`budget_allocation.dv_id`), spread over every RFA / LAA that voucher pays in proportion to what each drew (so a voucher is never counted twice); 0 without a released voucher |
| Accounts Payable | Obligated − Disbursed |

The statement's **Total** is the sum of the rows shown; **BALANCE** = SARO amount − obligated (under OBLIGATED) and NCA released − disbursed (under DISBURSED). The Disbursed here
is per RFA / LAA; it can differ from the page's fund-source figure, which also counts a voucher paid through the SARO itself (`fund_tracking.dv_id`).

**RC filter** — the modal has a *Responsibility Center* picker next to the SARO picker. Its options are the RCs that have an RFA / LAA under the SARO (`budget_allocation.requesting_rc_id`,
with how many); picking one keeps only that RC's RFAs / LAAs, and the totals and balance follow the rows shown (the SARO / NCA block stays the SARO's). Picking another SARO starts
again with every RC.

**API** — `GET /status_of_fund/saros?fiscal_year=` (the SAROs to pick from, newest first — every SARO is NG Subsidy) and `GET /status_of_fund/statement/{id}?rc_id=` (the SARO, its `ncas[]`,
`mode`, `basis`, `rcs[]`, `obligations[]`, `totals` and `note`; 404 when the id is not a SARO). The page posts what it loaded to `POST /print/sof` (`PrintService`), the way the Trial Balance does; the print
service works the payable, totals and balances out again from the rows. File name `Status-of-Funds_<SARO no.>[_<RC>].pdf`.

## The page

- **Overview**: three cards (fund sources, funds available, disbursed), filters (Fiscal Year — newest year by default — and Fund Source), the
  Fund sources table (an open icon per row, a print-statement icon on NG Subsidy only — Trust Funds and Corporate Receipts have no SARO — and a TOTAL row), and the header's **Print Statement**.
- **Detail** (`#NG`, `#TRUST`, `#CORP` in the URL; the chips switch source): cards, the per-program (or per-trust-fund) table, and — for NG Subsidy — the
  SARO → NCA tree table (the look of `saro-registry-page.php`, without its Actions column, "+" buttons and forms: this page only reads; paged, 10 SAROs).
- **A notice** (amber, above the filters, not printed) when released vouchers are counted nowhere: how much, how many have no SARO and no RFA / LAA ("pick the SARO on the voucher, or connect its RFA / LAA"), and how much went through a Type of Fund that is not a fund source here. It is what to look at when a voucher was released and nothing moved.
- **Statement** (modal, from the header's **Print Statement** or NG Subsidy's print icon): the Status of Funds of ONE SARO as a **PDF** — see "The statement" below.
  There is no Excel / CSV version, and no browser-print version: the preview is the PDF the server renders, and **Print** / **Download PDF** use that same file.

## Not built (no data behind it)

The mockups also showed requests *waiting for assignment / review* per fund source, NDRRMC, Trust Funds split by book (NGC / PPMO), a fund code / book / status per source, and a GAA
allocation. None of these exist in the database today. **Corporate Receipts is the budget only**: FIMS has no record of what was actually received for it (the Official Receipts register,
`fims.official_receipts`, is not tied to a fund), so "available" is the approved budget of its lines, not receipts. RFAs / LAAs carry no fund source of their own (only a free-text
`fund_source_name` on the CFA / CBA prints), and there is no fund-source master. They need a decision and a table before they can be added.

## Checked

`StatusOfFundService` and the SOF print against a real PostgreSQL loaded with every `_assets/sql` file (2026-11-29, 58 checks): the three sources and no Supplemental one (`#SUPP` → 404), every SARO in NG
whatever its nature, the Corporate Receipts budget (approved requests only, a COE line as "No program", per-program split, disbursed / balance / utilization), a supplemental line counted by its Type of
Fund (NG and TRUST), the RFA / LAA path (released vouchers only, a voucher shared by two RFAs split in proportion), the statements — Sub-Program mode, supplemental mode (approved vs submitted vs declined
requests; a supplemental line not picked up by another SARO of the same Sub-Program), the RC filter, no Sub-Program, an NCA id (404) — and the PDF itself (rasterized and looked at, a 60-row statement across pages).
The page's JavaScript in jsdom with the service's payloads (39 checks: the three sources, the Corporate Receipts detail view, the statement modal — SARO / RC pickers, the PDF request, Print / Download PDF,
closing, stale answers, no SARO). Earlier, with the previous three-source model (NG / Trust / Supplemental), the figures had 53 + 26 checks; the Supplemental parts of those no longer apply.
