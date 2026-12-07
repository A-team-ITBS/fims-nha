# Fund Utilization Monitoring

Page `app/pages/fund-utilization-monitoring-page.php` (PHPMaker menu **Monitoring → Fund Utilization Monitoring**, view `views/FundUtilizationMonitoringPage.php`), service
`app/services/FundUtilizationService.php`, routes `app/routes/fund_utilization.php`. Read-only: nothing is stored, no table was added. **Nothing is printed or opened from the page** — the per-fund
Status of Funds statement (`StatusOfFundService::fetchFundStatement()`, `GET /fund_utilization/statement/{id}`, printed with `POST /print/sof` + `fund_label`, see [STATUS-OF-FUNDS.md](STATUS-OF-FUNDS.md))
was taken off the page on 2026-12-07 at the user's request; the API side is still there, unused by the page.

The client's request: *"may tab for SARO, TF and NDRRMC · nakalist lahat ng fund na niregister · option na mafilter per year, per region if applicable, per program, per project ·
may action na pwedeng pindutin para makita ang details per fund · yung layout, pwede yung layout ng Status of Funds."*

## The page

- **Tabs** — SARO · Trust Fund · NDRRMC, each with the number of funds the filters leave (`#SARO`, `#TRUST`, `#NDRRMC` in the URL open a tab).
- **Filters** — Fiscal Year (every year by default: the client asked for *all* registered funds), Region, Program, Project (its list narrows to the Program picked, and a Project that is not in a newly
  picked Program is let go), a Search (reference no., description, program or project, by name or code), Per Page and Reset.
- **Cards** (of the open tab, for the funds the filters leave) — funds, Funding Authority, NCA Released / OR Received, Obligated (with the utilization), Disbursed, Balance. NDRRMC has two: funds and Funding Authority.
- **Table** — SARO ID / Trust Fund No. / NDRRMC ID (with its description and an *Adjusted* tag when approved Fund Adjustments changed its authority), Fiscal Year, Program / Project, Region, Authority, NCA Released
  (OR Received), Obligated, Disbursed, Balance, Utilization (bar). There is no row action.
  A **TOTAL** row follows the page's rows and sums **all** the funds the filters leave, not just the page. The NDRRMC tab has only the ID, year, program / project, region and authority:
  an RFA / LAA cannot be charged to an NDRRMC record (`BudgetAllocationService` only takes a SARO or a Trust Fund), so it has nothing released, obligated or disbursed to show.
- **Details / printing — removed (2026-12-07).** The page used to open, from the eye on a row (or a click on it), a dialog with the fund's Status of Funds statement as the server-rendered PDF with Print,
  Download PDF and a Region picker. All of it is gone from the page; to bring it back, the statement endpoint and `fund_label` below are still in place.

The page asks for the register **once** (`GET /fund_utilization/list?with_options=1`) and filters in the browser, so a filter, a tab or a page never goes back to the server; **Refresh** asks again and keeps the filters.
Reason: the Region filter needs the figures of every fund, and those are the slow part (about 12 ms a fund — a register of 320 funds took 4 s on the test database; with a filter applied on the server and no
Region, 0.02 s, which is why the server still accepts the same filters for other callers).

## What is in the register

| Tab | Funds | Notes |
|---|---|---|
| SARO | the **approved** SAROs of the SARO Registry (`fund_tracking`, type SARO; status Approved, or no status — a SARO saved before the Draft → For Approval → Approved flow counts as approved) | a Draft / For Approval / Returned SARO cannot be charged yet, so it is not listed |
| Trust Fund | the Trust Funds (type `TRUST FUND`, `TRUST`) | the ORs under it (`parent_id`) are its cash |
| NDRRMC | the NDRRMC records (type `NDRRMC`) | |

An NCA or an OR is never a row of its own: it is the *NCA Released* / *OR Received* of its SARO / Trust Fund.

## The figures

Per fund — and they are **the figures of its statement**: `StatusOfFundService::fundFigures()` runs the very same lookups as the statement (`saroObligations()` for a SARO — connected RFAs, supplemental budgets or
Sub-Program match; `loadObligations()` for a Trust Fund — the RFAs charged to it on their own form), so a row of the list and the statement it opens cannot disagree (checked for every fund of a test register).

| Column | Meaning |
|---|---|
| Authority | the fund's amount + the approved **Fund Adjustments** on it (`saro_transaction` rows of type AUTHORITY, `SaroTransactionService::authorityBySaro()`) — what the SARO Registry shows as its balance too. The Status of Funds page's own statement (`fetchStatement()`) does not count them; this page's does (`saro.base_amount`, `saro.adjustments`) |
| NCA Released / OR Received | the NCAs under a SARO / the ORs under a Trust Fund |
| Obligated | what the approved RFAs / LAAs under it drew (converted earmark rows) |
| Disbursed | what the **released** vouchers of those RFAs / LAAs paid, each voucher once, split in proportion over the RFAs / LAAs it pays |
| Balance | Authority − Obligated (the statement's BALANCE under OBLIGATED) |
| Utilization | Obligated ÷ Authority, in percent (blank when the authority is 0) |

## The filters

A fund has no region, program or project column of its own; they are worked out from what it is tied to:

- **Project** — the fund's own `project_code` and the projects of its Part 2 Fund Allocation (`fund_tracking_allocation`).
- **Program** — the program of its Sub-Program (`fund_tracking.sub_program`) and of each of those projects.
- **Region** — the region of each of those projects (`fims.project.rc_id`) and of the RFAs / LAAs that drew on the fund (`requesting_rc_id`): a District Office counts for its Regional Office, any other RC is
  *Central Office*. A fund tied to no office at all has no region ("if applicable") and is found only with Region = All.

A fund of several projects / programs / regions is found under each (the table shows the first and "+N", the rest in the tooltip). The options on offer are those of **every** fund, whatever the filters, and a region
is offered only when a fund is tied to it the way the rows are, so an option never finds nothing for want of a region.

Without the optional pieces of the schema (`fund_tracking.project_code` — `02 - alter_table/85`, `fund_tracking_allocation` — `01 - table/61`, `project.rc_id` — `54`, `budget_allocation.fund_tracking_id` — `68`) the
matching part is simply empty; nothing errors.

## API (`app/routes/fund_utilization.php`, behind the JWT middleware)

- `GET /fund_utilization/list` — `data.rows[]` (`id`, `kind` SARO / TRUST / NDRRMC, `kind_label`, `reference`, `description`, `fiscal_year`, `date`, `authority`, `base_amount`, `adjustments`, `released`, `obligated`,
  `disbursed`, `balance`, `utilization`, `rfa_count`, `programs[]`, `projects[]`, `regions[]`), `data.counts` and `data.summary` per kind. Optional `fiscal_year`, `region_id` (an RC id or `central`), `program_code`,
  `project_code`, `search`; `with_options=1` adds `data.options` (`fiscal_years`, `regions`, `programs`, `projects` — each project says its `program_code`).
- `GET /fund_utilization/statement/{id}?rc_id=` — the statement of a SARO / Trust Fund / NDRRMC record in the shape of `GET /status_of_fund/statement/{id}` plus `data.fund` (`kind`, `label`, `released_label`);
  404 for any other id (an NCA, an OR, a deleted fund). A Trust Fund's ORs come as `ncas[]`, its `mode` is `connected`; an NDRRMC record's `obligations[]` is empty and `note` says why.
- The sheet is printed with `POST /print/sof` and the optional `fund_label` (`SARO` by default, `Trust Fund`, `NDRRMC`) — everything else about the sheet is as it was.

## Not covered / decisions to confirm

- Only approved SAROs are listed; there is no Status filter. Adding Draft / Returned ones is a one-line change in `FundUtilizationService::loadFunds()`.
- **Utilization** here is obligated ÷ authority; the Status of Funds page's own utilization is disbursed ÷ funds available (NCA released). Both are in the table (Obligated, Disbursed, Released).
- No RC scoping: like the Status of Funds page, everyone who can open the page sees every fund and statement (a regional user included).
- The Region of a fund comes from its projects and RFAs / LAAs, because a fund has no office of its own — confirm that is what the client means by *region if applicable*.

## Checked

Real services against a throwaway PostgreSQL loaded with every `_assets/sql` file (2026-12-06, 55 checks): the register (approved + legacy SAROs, no Draft, no NCA / OR rows, newest first), the figures of a SARO with
connected, Sub-Program-matched and district RFAs and a released voucher, of a SARO with a Part 2 allocation and approved Fund Adjustments (authority 800,000 + 200,000 − 50,000), of a Trust Fund (ORs, a charged RFA, its
voucher) and of an NDRRMC record; **every fund of the list against the totals of its own statement**; the SARO statement of the Status of Funds page **byte-identical to the previous version** for every SARO × four RC
filters (the refactor only added `fund`); the statements of the three kinds and their 404s; every filter alone and combined, the search, hostile filter values; the options; the print (`TRUST FUND NO.`, `NDRRMC NO.`,
`SARO NO.` unchanged, a real PDF — rasterized and looked at) and the timing with 321 funds. The page in jsdom with the services' own answers (62 checks: tabs and counts, the columns of each tab, every filter and the
Program → Project narrowing, pagination and the all-pages TOTAL row, the details dialog — statement and print requests, Region picker, Print / Download, a stale answer, a failing statement, a failing register,
Refresh, the URL hash, markup in a description) and a headless-Chrome screenshot of the page and the dialog. Not yet seen in the live app. (Those checks were made before the details dialog was removed from the page on 2026-12-07;
the dialog / print ones no longer apply, and the page after the removal was only syntax-checked — `php -l` and `node --check` — not re-run.)
