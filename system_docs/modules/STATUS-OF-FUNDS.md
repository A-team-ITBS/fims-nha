# Status of Funds

Registry → **Status of Funds**. Read-only. Since 2026-12-08 the page is the **fund register of Monitoring → Fund Utilization Monitoring** (its tabs, filters, cards and table, copied — see
[FUND-UTILIZATION.md](FUND-UTILIZATION.md)) where a click on a **SARO row prints that SARO's Status of Funds statement** (a PDF, below). The fund-source overview / per-program split / SARO → NCA tree it showed before are no longer on the
page (they stay in this file as the API reference — their routes are still served and nothing in the page calls them; the older sections of this file describe that earlier page). Before that: where each fund source stands — what is available, what has been disbursed — with the
records behind it, and a printable per-SARO statement (PDF). Page `app/pages/status-of-fund-page.php` (view `views/StatusOfFundPage.php`,
controller `StatusOfFundPageController`, menu item 972 under Registry 551), API `app/routes/status_of_fund.php`, service
`app/services/StatusOfFundService.php`. **No table of its own** — it reads what the other fund pages keep. The one column it depends on optionally is `budget_allocation.fund_tracking_id` (`03 - alter_table/68`, the SARO an RFA is charged to): with it
the statement lists the RFAs connected to a SARO exactly; without it the page works as before. (The same link also charges the RFA's amount to the SARO in the SARO ledger — once the RFA has had its last approval — `fims.saro_transaction` — shown on the SARO / NCA Tracking page; this page does not read that ledger: its statement works from the RFAs / LAAs and their vouchers themselves.)

## How it connects — page → route → service → tables → result

```
Sidebar  Registry → Status of Funds            menu 972 (MenuUrl status-of-fund-page.php)
   │
   ▼  PHPMaker shell      StatusOfFundPageController  (/StatusOfFundPage, PermissionMiddleware)
   │                        → views/StatusOfFundPage.php → include app/pages/status-of-fund-page.php
   ▼
status-of-fund-page.php   HTML + one inline <script> (every name prefixed sof_)
   │   SOF_API = Config('API.FIMS_URL')   (.env: API.FIMS_URL=/api)
   │   fetch(url, { credentials: 'same-origin' })      GETs ride the login session; no token is sent
   ▼
app/api.php               auto-loads every app/routes/[!_]*.php and app/services/[!_]*.php
   │   each route is wrapped  ->add($accessMiddleware)->add($jwtMiddleware)
   │   jwtMiddleware: no Authorization header + a logged-in session → trusted; else the JWT is decoded (401 otherwise)
   │   accessMiddleware: a pass-through today (no per-route permission check beyond being logged in)
   ├── app/routes/status_of_fund.php   ──►  StatusOfFundService          ──►  fims.* tables (read-only SQL)
   ├── app/routes/fund_tracking.php    ──►  FundTrackingServices          ──►  fims.fund_tracking (+ 3 lookups)
   ├── app/routes/print.php  POST /print/sof ► PrintService ► StatusOfFundPrintService ► Dompdf ► { data: base64 PDF }
   └── app/routes/print.php  POST /print/sof/excel ► StatusOfFundPrintService::xlsx ► XlsxWriter ► { data: base64 .xlsx }
```

The page never touches the database: it only calls the API. The route files hold no logic either — each handler is `$service->method(...)` →
`$response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500))`. Every service answer has the same envelope:
`{ success: true, data: … }` or `{ success: false, message, status? }`, and the page's `sof_api()` turns any `!res.ok` / `success === false` into an exception that shows in the red banner (`#sof-error`).

### What each action on the page calls

| Page action | Request (`SOF_U.…`) | Route file | Service method | Tables read | What it draws |
|---|---|---|---|---|---|
| Open the page · **Refresh** (the register — filters, tabs and the Amount Unit are all in the browser, no request) | `GET /fund_utilization/list?with_options=1` (`list`) | `fund_utilization.php` | `FundUtilizationService::fetchList()` — see [FUND-UTILIZATION.md](FUND-UTILIZATION.md) | `fund_tracking` and what the figures are worked out from | the cards, the tabs' counts, the table and the filter options |
| *(Before 2026-12-08; the page no longer calls these three — the routes are still served)* Open the page · change **Fiscal Year** · **Refresh** (overview) · open a fund source · the SARO → NCA tree | `GET /status_of_fund/overview` · `GET /status_of_fund/source/{key}` · `GET /fund_tracking/list?type=SARO&type=NCA&roots_only=1&root_type=SARO…` | `status_of_fund.php` · `fund_tracking.php` | `fetchOverview()` · `fetchSource()` · `FundTrackingServices::fetchFiltered()` | see the SQL below | the Fund sources table, the per-program split, the tree |
| **Click a SARO row** (SARO tab; or the header's **Print Statement**) opens the modal | `GET /status_of_fund/saros` (`saros`; a row click lists every SARO, the header button those of the Fiscal Year picked) | `status_of_fund.php` | `fetchSaros()` | `fund_tracking`, `fund_tracking_type`, `sub_program`, `program`, `budget_allocation` (the `connected` count) | the SARO picker |
| Pick a SARO / an RC | `GET /status_of_fund/statement/{id}?rc_id=` (`stmt`) | `status_of_fund.php` | `fetchStatement()` → `loadObligations()`, `supplementalRequestsOf()`, `connectedCount()` | `fund_tracking`, `budget_allocation`, `budget_line_item_earmark`, `budget_line_items`, `budget_req*`, `type_of_fund`, `vendors`, `responsibility_code`, `disbursement_vouchers`, `settings_status`, `budget_revision` | the info line, the RC options |
| (right after) render the PDF | `POST /print/sof` with `X-Authorization: Bearer <ew.API_JWT_TOKEN>` and the statement JSON as the body (`print`) | `print.php` | `PrintService::print('SOF', …, 'pdf')` → `StatusOfFundPrintService` | none — it prints the payload it is given (and works the totals out again) | the PDF in the modal's iframe; Print / Download PDF reuse the same blob |
| **Download Excel** (the dialog header; on once the statement is loaded) | `POST /print/sof/excel` with the same JWT header and the same statement JSON as the PDF, without `format` (`excel`) | `print.php` | `StatusOfFundPrintService::model()` + `xlsx()` (`XlsxWriter`) | none — it prints the payload it is given | a `.xlsx` saved by the browser (`sof_downloadExcel()`); a failure is said above the PDF |
| **Report** list → *List of Due and Demandable Accounts Payable* (the dialog; Print / Download PDF / Download Excel then follow it) | `POST /print/due` (PDF, as `print`) and `POST /print/due/excel` — the same JWT header and statement JSON | `print.php` | `DueAccountsPayablePrintService::model()` + `html()` / `xlsx()` | none — it prints the payload it is given | the PDF of that report; the statement is NOT loaded again |

Only the **POST** needs the JWT header; the GETs go by the session cookie. The register has one request (`sof.seq`) and the statement dialog its own counter (`sof.rp.seq`, bumped by every load and by closing), so an answer that arrives late never overwrites a newer one.

### The tables (all in schema `fims`, all read-only here)

| Table | What the page takes from it |
|---|---|
| `fund_tracking` | the SAROs, NCAs, Trust Funds and ORs — `amount`, `fiscal_year`, `parent_id` (an NCA → its SARO, an OR → its Trust Fund), `sub_program`, `dv_id` (the voucher a SARO funds), `deleted_at` |
| `fund_tracking_type` | `fund_tracking_code` tells SARO / NCA / TRUST_FUND / OR apart |
| `sub_program` → `program` | the SARO's program (the *by program* split) |
| `disbursement_vouchers` + `settings_status` | `gross_amount` of the vouchers whose status is **RELEASED** — the *Disbursed* figure |
| `budget_allocation` | the RFAs / LAAs (`allocation_type`), the voucher they are paid by (`dv_id`), the SARO they are charged to (`fund_tracking_id`), `vendor_id`, `requesting_rc_id` |
| `budget_line_item_earmark` | what an RFA / LAA drew from each budget line (`status = 'converted'`) — the weights that spread a voucher over its lines |
| `budget_line_items` | the line's `revised_amount` (the Corporate Receipts *Budget*), its `type_of_fund_id`, `supplemental_revision_id` |
| `budget_req`, `budget_req_project`, `budget_req_program` | the line's fiscal year (`fiscal_yr`), approved status, and its Program block |
| `type_of_fund` | `NG SUPPORT… / TRUST FUND / CORPORATE RECEIPT` → which fund source a line (and so a voucher share) belongs to (`sourceKeyCaseSql()`) |
| `budget_revision` | `supp_fund_tracking_id` — the SARO a supplemental budget is linked to (statement only) |
| `vendors`, `responsibility_code` | the statement's Payee and RC filter |
| `agency` | joined by `fund_tracking/list` for the SARO tree — the agency is in the answer but not drawn (there is no Nature of Fund on a fund-tracking record any more, 12-08) |
| `information_schema.columns` | feature probes, once per request: `fund_tracking.dv_id`, `budget_allocation.fund_tracking_id`, the supplemental columns — so the page still works before an `alter_table` file is run |

### The queries — the SQL behind each call

`status-of-fund-page.php` runs no SQL; every statement below is in `StatusOfFundService` (or `FundTrackingServices` for the tree) and goes through `App\ExecuteRow / ExecuteRows / ExecuteScalar(…, 'DB')`.
The SQL is **captured from the real service** (the class run with stubbed DB helpers that record each statement), not retyped. Example values stand in for what the service inlines: fiscal year `2026`,
SARO `id` `1`, Sub-Program `'101-001'`. Four fragments repeat, so they are named once here:

```sql
-- ‹RELEASED›     a voucher that is paid out
JOIN fims.settings_status rst ON rst.id = dv.status_id AND UPPER(rst.name) = 'RELEASED'

-- ‹RFA/LAA›      the live (not deleted) RFAs / LAAs — not CBAs / CFAs
a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')

-- ‹NO-SARO-DV›   "a voucher that a live SARO points at is counted there, not again through its RFA / LAA"
AND NOT EXISTS (SELECT 1 FROM fims.fund_tracking fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL)

-- ‹FUND-SOURCE›  which fund source a budget line belongs to (alias tof = fims.type_of_fund)
CASE WHEN UPPER(COALESCE(tof.name, '')) LIKE 'NG SUPPORT%' OR UPPER(COALESCE(tof.name, '')) LIKE 'NG SUBSIDY%' THEN 'NG'
     WHEN UPPER(COALESCE(tof.name, '')) LIKE 'TRUST FUND%'        THEN 'TRUST'
     WHEN UPPER(COALESCE(tof.name, '')) LIKE 'CORPORATE RECEIPT%' THEN 'CORP'
     ELSE 'OTHER' END
```

**The joins — how a SARO, an RFA / LAA and a voucher are connected** (the columns the queries join on; `budget_allocation.fund_tracking_id` is a soft link — nullable, no FK):

```
fund_tracking (SARO) ◄── parent_id ── fund_tracking (NCA)            an NCA belongs to its SARO
fund_tracking.dv_id ──────────────► disbursement_vouchers.dv_id      the one voucher a SARO funds            (alter_table/61)
budget_allocation.fund_tracking_id ► fund_tracking.id                the SARO an RFA is charged to           (alter_table/68)
budget_allocation.dv_id ──────────► disbursement_vouchers.dv_id      the voucher that pays an RFA / LAA
disbursement_vouchers.status_id ──► settings_status.id               'RELEASED' = paid out
budget_allocation.allocation_id ◄─ budget_line_item_earmark.allocation_id   what the RFA / LAA drew (status 'converted')
budget_line_item_earmark.budget_line_item_id ► budget_line_items ► budget_req (fiscal_yr) · budget_req_project ► budget_req_program (program_code, sub_program_code)
budget_line_items.type_of_fund_id ► type_of_fund.name                → NG / TRUST / CORP
fund_tracking.sub_program ► sub_program.sub_program_code ► program   the SARO's program; also the Sub-Program match for unconnected RFAs / LAAs
budget_revision.supp_fund_tracking_id ► fund_tracking.id  ·  budget_line_items.supplemental_revision_id ► budget_revision.id    (a supplemental budget's SARO and its lines, alter_table/62–63)
```

**Q1 · Every SARO / NCA / Trust Fund / OR with its voucher** — `loadRecords()`, used by `/overview` and `/source/{key}`. Fiscal year is filtered in PHP (an NCA looks its SARO up whatever the year).

```sql
SELECT ft.id, ft.parent_id, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.reference_id AS reference, ft.description,
       UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) AS type_code,
       sp.program_code, pr.program_name,
       CASE WHEN UPPER(COALESCE(st.name, '')) = 'RELEASED' THEN COALESCE(dv.gross_amount, 0) ELSE 0 END AS dv_released
FROM fims.fund_tracking ft
LEFT JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
LEFT JOIN fims.sub_program sp ON sp.sub_program_code = ft.sub_program
LEFT JOIN fims.program pr ON pr.program_code = sp.program_code
LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = ft.dv_id
LEFT JOIN fims.settings_status st ON st.id = dv.status_id
WHERE ft.deleted_at IS NULL
ORDER BY ft.id
```

**Q2 · Disbursed through an RFA / LAA** — `loadRfaDisbursed()`. A voucher's gross is spread over the budget lines its RFAs / LAAs drew, in proportion to the earmark `amount` of each, and each share goes to the
fund source its line's Type of Fund says. A voucher a SARO points at is left out (`‹NO-SARO-DV›`) — it is counted in Q1.

```sql
SELECT br.fiscal_yr, brpg.program_code, pg.program_name,
       ‹FUND-SOURCE› AS source_key,
       SUM(COALESCE(dv.gross_amount, 0) * e.amount / NULLIF(tot.total, 0)) AS amount
FROM fims.budget_line_item_earmark e
JOIN fims.budget_allocation a ON a.allocation_id = e.allocation_id AND ‹RFA/LAA›
JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
‹RELEASED›
JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total                       -- everything the voucher's RFAs / LAAs drew
        FROM fims.budget_line_item_earmark e2
        JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
       WHERE e2.status = 'converted' AND a2.dv_id IS NOT NULL
       GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
JOIN fims.budget_line_items li ON li.budget_line_item_id = e.budget_line_item_id
JOIN fims.budget_req br ON br.budget_reference_number = li.budget_reference_number
LEFT JOIN fims.budget_req_project brpj ON brpj.budget_req_project_id = li.budget_req_project_id
LEFT JOIN fims.budget_req_program brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
LEFT JOIN fims.program pg ON pg.program_code = brpg.program_code
LEFT JOIN fims.type_of_fund tof ON tof.type_of_fund_id = li.type_of_fund_id
WHERE e.status = 'converted'
  ‹NO-SARO-DV›
GROUP BY br.fiscal_yr, brpg.program_code, pg.program_name, 4          -- 4 = source_key
```

**Q3 · Corporate Receipts budget** — `loadCorpBudget()`: the revised amount of the CORPORATE RECEIPT lines of APPROVED budget requests.

```sql
SELECT br.fiscal_yr, brpg.program_code, pg.program_name, COUNT(*) AS line_count, COALESCE(SUM(COALESCE(li.revised_amount, 0)), 0) AS amount
FROM fims.budget_line_items li
JOIN fims.budget_req br ON br.budget_reference_number = li.budget_reference_number
JOIN fims.settings_status bst ON bst.id = br.status_id AND bst.status_for = 'budget_req' AND UPPER(bst.name) = 'APPROVED'
JOIN fims.type_of_fund tof ON tof.type_of_fund_id = li.type_of_fund_id AND ‹FUND-SOURCE› = 'CORP'
LEFT JOIN fims.budget_req_project brpj ON brpj.budget_req_project_id = li.budget_req_project_id
LEFT JOIN fims.budget_req_program brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
LEFT JOIN fims.program pg ON pg.program_code = brpg.program_code
GROUP BY br.fiscal_yr, brpg.program_code, pg.program_name
```

**Q4 · Fiscal Year options** — `fiscalYears()`

```sql
SELECT fiscal_year FROM (SELECT fiscal_year FROM fims.fund_tracking WHERE deleted_at IS NULL AND fiscal_year IS NOT NULL
                         UNION SELECT fiscal_yr FROM fims.budget_req WHERE fiscal_yr IS NOT NULL) y
ORDER BY fiscal_year DESC
```

**Q5 · The amber notice — where the released vouchers stand** — `reconciliation()`, three counts over every RELEASED voucher (all years):

```sql
-- all released vouchers
SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM fims.disbursement_vouchers dv ‹RELEASED›;

-- counted through a SARO
SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM fims.disbursement_vouchers dv ‹RELEASED›
 WHERE EXISTS (SELECT 1 FROM fims.fund_tracking fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL);

-- no link at all: no RFA / LAA and no SARO — the ones the user can fix
SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM fims.disbursement_vouchers dv ‹RELEASED›
 WHERE NOT EXISTS (SELECT 1 FROM fims.budget_allocation a WHERE a.dv_id = dv.dv_id AND ‹RFA/LAA›)
   ‹NO-SARO-DV›;
```

`not_counted` = all released − (through a SARO + Q2 rows that are not `OTHER`); `other_fund` = the Q2 rows whose Type of Fund is not a fund source here.

**Q6 · The SARO picker** — `fetchSaros()`, `GET /status_of_fund/saros`. `connected` is the RFAs / LAAs that name the SARO on their form (`0` when `budget_allocation.fund_tracking_id` does not exist yet).

```sql
SELECT ft.id, ft.reference_id AS reference, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date,
       sp.program_code, pr.program_name, COALESCE(lk.n, 0) AS connected
FROM fims.fund_tracking ft
JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                               AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) = 'SARO'
LEFT JOIN fims.sub_program sp ON sp.sub_program_code = ft.sub_program
LEFT JOIN fims.program pr ON pr.program_code = sp.program_code
LEFT JOIN (SELECT a.fund_tracking_id, COUNT(*) AS n FROM fims.budget_allocation a
            WHERE a.fund_tracking_id IS NOT NULL AND ‹RFA/LAA›
            GROUP BY a.fund_tracking_id) lk ON lk.fund_tracking_id = ft.id
WHERE ft.deleted_at IS NULL AND ft.fiscal_year = 2026               -- the year filter is dropped for "All fiscal years"
ORDER BY ft.fiscal_year DESC NULLS LAST, ft.id DESC
```

**Q7 · The statement of one SARO** — `fetchStatement(1)`, `GET /status_of_fund/statement/1`. Five statements, the last is the one that resolves the SARO ↔ RFA / LAA ↔ voucher connection:

```sql
-- 7a  the SARO (404 unless type_code = 'SARO')
SELECT ft.id, ft.reference_id AS reference, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date,
       ft.sub_program AS sub_program_code, sp.sub_program_name, sp.program_code, pr.program_name,
       UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) AS type_code
FROM fims.fund_tracking ft
LEFT JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
LEFT JOIN fims.sub_program sp ON sp.sub_program_code = ft.sub_program
LEFT JOIN fims.program pr ON pr.program_code = sp.program_code
WHERE ft.id = 1 AND ft.deleted_at IS NULL;

-- 7b  its NCAs
SELECT ft.id, ft.reference_id AS reference, COALESCE(ft.amount, 0) AS amount, ft.date
FROM fims.fund_tracking ft
JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) = 'NCA'
WHERE ft.parent_id = 1 AND ft.deleted_at IS NULL
ORDER BY ft.date, ft.id;

-- 7c  how many RFAs / LAAs name this SARO (any status — a Draft counts)
SELECT COUNT(*) FROM fims.budget_allocation a WHERE a.fund_tracking_id = 1 AND ‹RFA/LAA›;

-- 7d  the supplemental budgets linked to this SARO (not declined, not deleted)
SELECT rv.id, UPPER(COALESCE(st.name, '')) AS status
FROM fims.budget_revision rv
LEFT JOIN fims.settings_status st ON st.id = rv.status_id
WHERE rv.request_type = 'SUPPLEMENTAL' AND rv.deleted_at IS NULL AND rv.supp_fund_tracking_id = 1
  AND UPPER(COALESCE(st.name, '')) <> 'DECLINED'
ORDER BY rv.id;

-- 7e  the RFAs / LAAs under the SARO — one row each; `connected` = it names THIS SARO on its form
SELECT a.allocation_id, UPPER(a.allocation_type) AS allocation_type, a.allocation_number, a.request_referrence_no, a.description,
       (a.fund_tracking_id = 1) AS connected,
       a.requesting_rc_id AS rc_id, rc.rc_name, rc.rc_code,
       v.vendor_name, dv.dv_id, dv.dv_no, dv.claimant_name, COALESCE(dv.gross_amount, 0) AS dv_gross,
       UPPER(COALESCE(dst.name, '')) AS dv_status, COALESCE(MAX(tot.total), 0) AS dv_total,
       SUM(e.amount) AS obligated
FROM fims.budget_line_item_earmark e
JOIN fims.budget_allocation a ON a.allocation_id = e.allocation_id AND ‹RFA/LAA›
JOIN fims.budget_line_items li ON li.budget_line_item_id = e.budget_line_item_id
JOIN fims.budget_req br ON br.budget_reference_number = li.budget_reference_number
LEFT JOIN fims.budget_req_project brpj ON brpj.budget_req_project_id = li.budget_req_project_id
LEFT JOIN fims.budget_req_program brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
LEFT JOIN fims.type_of_fund tof ON tof.type_of_fund_id = li.type_of_fund_id
LEFT JOIN fims.vendors v ON v.vendor_id = a.vendor_id
LEFT JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
LEFT JOIN fims.settings_status dst ON dst.id = dv.status_id
LEFT JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total
             FROM fims.budget_line_item_earmark e2
             JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
            WHERE e2.status = 'converted' AND a2.dv_id IS NOT NULL
            GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
WHERE e.status = 'converted' AND ‹SCOPE›
GROUP BY a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.description, a.requesting_rc_id, rc.rc_name, rc.rc_code,
         v.vendor_name, dv.dv_id, dv.dv_no, dv.claimant_name, dv.gross_amount, dst.name, a.fund_tracking_id
ORDER BY a.allocation_id
```

`‹SCOPE›` is the only part that changes — it says which (RFA / LAA, budget line) pairs belong to the SARO, and the pairs of any set that applies count (OR):

```sql
-- SARO with NO approved supplemental budget  (mode 'sub_program') — the Sub-Program guess, for RFAs / LAAs that name no SARO
((br.fiscal_yr = 2026 AND brpg.sub_program_code = '101-001' AND ‹FUND-SOURCE› = 'NG'
  AND li.supplemental_revision_id IS NULL      -- a supplemental line belongs to its own request's SARO
  AND a.fund_tracking_id IS NULL)              -- an RFA connected to ANOTHER SARO is that SARO's, not a guess's
 OR a.fund_tracking_id = 1)                    -- … plus the RFAs / LAAs connected to THIS SARO, exactly

-- SARO with approved supplemental budgets  (mode 'supplemental') — exact: the lines those requests created
(li.supplemental_revision_id IN (7)            -- the APPROVED ids from 7d
 OR a.fund_tracking_id = 1)
```

The statement's *disbursed* is worked out in PHP from 7e: `dv_gross × obligated ÷ dv_total` when `dv_status = 'RELEASED'` (the same split as Q2, so a voucher is never counted twice); *accounts payable* = obligated − disbursed.

**The SARO tree** (NG detail) is `fund_tracking/list?…roots_only=1&root_type=SARO` → `FundTrackingServices::fetchFiltered()`: `baseSelect()` (`fund_tracking` + `fund_tracking_type` + `agency` + the parent row)
filtered by `deleted_at IS NULL`, `parent_id IS NULL`, `fiscal_year`, `tracking_type_id IN (SARO, NCA)` and the SARO root type, a `COUNT(*)` of the same WHERE for the pager, `LIMIT 10 OFFSET …`, then `attachChildren()` fetches
the NCAs of those SAROs in one `WHERE parent_id IN (…)`. It is a general list endpoint (many optional filters), so its SQL is not copied here.

### From the JSON to the screen

| Field in the answer | Where it shows |
|---|---|
| `overview.data.fiscal_years[]` | the Fiscal Year dropdown; the page asks once with no year just to learn them, then re-asks for the **newest** (`sof_boot()`) |
| `overview.data.sources[]` (`key`, `name`, `available`, `disbursed`, `balance`, `utilization`) | one row of the **Fund sources** table — `disbursed: null` is drawn "—", not ₱ 0.00; `utilization` is the bar + %, `null` = "—" |
| `overview.data.totals` | the three top cards (the TOTAL row is added in the browser from the rows left after the **Fund Source** filter, which is client-side and makes no request) |
| `*.data.vouchers` (`not_counted`, `unlinked_count`, `unlinked`, `other_fund`) | the amber notice above the filters — hidden when `not_counted` is 0 |
| `source.data` (`saro_released`, `nca_released`, `disbursed`, `balance`, `utilization`, counts) | NG's four detail cards; TRUST shows `trust_total` / `receipts`; CORP shows `budget` / `disbursed` / `balance` |
| `source.data.programs[]` / `trust_funds[]` | the *by program* / *Trust funds* table and its TOTAL row (the total is the source's own figure, not a sum of the rows) |
| `fund_tracking/list` `data[]` + `children[]`, `pagination.total` | a SARO parent row with its NCA child rows; *NCA Received* = Σ children, *Unreleased* = SARO amount − that, both worked out in the browser |
| `statement.data` | the info line (`basis`, count, `connected`), the RC options (`rcs[]`), and — posted whole to `/print/sof` — the PDF |

### The data result — a real run

Produced by running the real `StatusOfFundService`, `FundTrackingServices::fetchFiltered()` and the SOF print form against a throwaway PostgreSQL loaded with every `_assets/sql` file and a small
**fixture** data set (FY 2026, 2026-12-01 — made-up rows, *not* the live database). The JSON below is trimmed (`…`) but otherwise exactly what the API returned.

**The fixture rows** (so every figure can be traced):

| Row | Amount |
|---|---|
| SARO A `SARO-FX-26-0001` (Sub-Program 101-001, Program RESETTLEMENT) — funds voucher DV4 | ₱ 500,000,000 |
| NCA 1 and NCA 2 under SARO A | ₱ 150,000,000 + ₱ 100,000,000 |
| SARO B `SARO-FX-26-0002` (Sub-Program 102-001, Program HOUSING ASSISTANCE FOR CALAMITY VICTIMS), no NCA | ₱ 200,000,000 |
| Trust Fund `TF-FX-26-0001`, with one OR `OR-FX-26-0001` under it | ₱ 80,000,000 · OR ₱ 30,000,000 |
| Budget lines of Approved requests: NG SUPPORT × 2 · Corporate Receipt (₱ 55M + ₱ 5M adjustment) · Trust Fund | ₱ 120M + ₱ 30M · ₱ 60M · ₱ 10M |
| RFA 1 (RC 001, **connected** to SARO A) drew ₱ 50M on an NG line — voucher DV1 RELEASED | ₱ 40,000,000 |
| RFA 2 (RC 002, names no SARO) drew ₱ 20M on an NG line — voucher DV2 RELEASED | ₱ 15,000,000 |
| RFA 3 drew ₱ 25M on the Corporate Receipt line — voucher DV3 RELEASED | ₱ 25,000,000 |
| DV4 (the voucher SARO A funds, `fund_tracking.dv_id`) RELEASED | ₱ 20,000,000 |
| DV5 RELEASED, linked to no SARO and no RFA / LAA | ₱ 5,000,000 |

**1 · `GET /status_of_fund/overview?fiscal_year=2026`** → `StatusOfFundService::fetchOverview()`

```json
{ "success": true, "data": {
    "fiscal_years": [2026],
    "vouchers": { "released_count": 5, "released": 105000000.0, "counted": 100000000.0, "not_counted": 5000000.0,
                  "unlinked_count": 1, "unlinked": 5000000.0, "other_fund": 0.0 },
    "sources": [
      { "key": "NG",    "name": "NG Subsidy",         "saro_count": 2, "saro_released": 700000000.0, "nca_count": 2, "nca_released": 250000000.0,
        "disbursed": 75000000.0, "disbursed_rfa": 55000000.0, "available": 250000000.0, "balance": 175000000.0, "utilization": 30.0, "unreleased": 450000000.0, … },
      { "key": "TRUST", "name": "Trust Funds",        "trust_count": 1, "trust_total": 80000000.0, "or_count": 1, "receipts": 30000000.0,
        "disbursed": null, "disbursed_rfa": 0.0, "available": 30000000.0, "balance": 30000000.0, "utilization": null, … },
      { "key": "CORP",  "name": "Corporate Receipts", "line_count": 1, "budget": 60000000.0,
        "disbursed": 25000000.0, "disbursed_rfa": 25000000.0, "available": 60000000.0, "balance": 35000000.0, "utilization": 41.7, … } ],
    "totals": { "sources": 3, "available": 340000000.0, "disbursed": 100000000.0, "balance": 240000000.0, "utilization": 29.4 } } }
```

What the page draws from it:

| Fund source | Funds available (₱) | Disbursed (₱) | Balance (₱) | Utilization |
|---|---:|---:|---:|---|
| NG Subsidy | 250,000,000.00 | 75,000,000.00 | 175,000,000.00 | 30.0% |
| Trust Funds | 30,000,000.00 | — | 30,000,000.00 | — |
| Corporate Receipts | 60,000,000.00 | 25,000,000.00 | 35,000,000.00 | 41.7% |
| **TOTAL · 3 fund sources** | 340,000,000.00 | 100,000,000.00 | 240,000,000.00 | 29.4% |

Cards: *Fund sources* **3** · *Funds available* **₱ 340,000,000.00** · *Disbursed* **₱ 100,000,000.00** — "29.4% utilized · ₱ 240,000,000.00 left". Amber notice: "₱ 5,000,000.00 of the released
disbursement vouchers is not counted in any fund source. 1 voucher (₱ 5,000,000.00) has no SARO and no RFA / LAA — pick the SARO on the voucher, or connect its RFA / LAA."

How the figures come out of the tables: **NG available** = the two NCAs (150M + 100M). **NG disbursed 75M** = DV4 20M (through SARO A) + DV1 40M + DV2 15M (through RFA 1 / RFA 2, on NG lines).
**CORP** budget = 55M + 5M adjustment (`revised_amount`), disbursed = DV3 25M (RFA 3, on the Corporate Receipt line). **TRUST available** = the OR (30M); its disbursed is `null` — shown "—" — because
no RFA / LAA of the Trust Fund type of fund has a released voucher. DV5 has no link, so it is in `vouchers.not_counted` and nowhere else: 105M released − 100M counted = 5M.

**2 · `GET /status_of_fund/source/NG?fiscal_year=2026`** → `fetchSource('NG', 2026)` — the same row plus `programs[]` and `vouchers` (`/source/TRUST` has `trust_funds[]` instead, `/source/CORP` a one-program `programs[]`)

```json
{ "success": true, "data": { "key": "NG", "name": "NG Subsidy", "saro_released": 700000000.0, "nca_released": 250000000.0, "disbursed": 75000000.0,
    "available": 250000000.0, "balance": 175000000.0, "utilization": 30.0, "fiscal_year": 2026,
    "programs": [
      { "program_code": "102", "program_name": "HOUSING ASSISTANCE FOR CALAMITY VICTIMS", "saro_released": 200000000.0, "nca_released": 0.0,
        "disbursed": 0.0, "undisbursed": 0.0, "utilization": null },
      { "program_code": "101", "program_name": "RESETTLEMENT", "saro_released": 500000000.0, "nca_released": 250000000.0,
        "disbursed": 75000000.0, "undisbursed": 175000000.0, "utilization": 30.0 } ],
    "trust_funds": [], "vouchers": { … same as above … } } }
```

Drawn as the four NG cards (*SARO released* ₱ 700,000,000.00 · 2 SAROs, *NCA released* ₱ 250,000,000.00 · 35.7% of the SARO released · 2 NCAs, *Disbursed* ₱ 75,000,000.00 · 30.0% of the NCA released, *Balance* ₱ 175,000,000.00)
and the **NG Subsidy by program** table (programs sorted by name):

| Program | SARO released | NCA released | Disbursed | Undisbursed NCA | Utilization |
|---|---:|---:|---:|---:|---|
| HOUSING ASSISTANCE FOR CALAMITY VICTIMS | 200,000,000.00 | 0.00 | 0.00 | 0.00 | — (no NCA to measure against) |
| RESETTLEMENT | 500,000,000.00 | 250,000,000.00 | 75,000,000.00 | 175,000,000.00 | 30.0% |
| **TOTAL** | 700,000,000.00 | 250,000,000.00 | 75,000,000.00 | 175,000,000.00 | 30.0% |

`/source/TRUST` → the *Trust funds* table: `TF-FX-26-0001` · FY 2026 · amount 80,000,000.00 · receipts 30,000,000.00 · not yet received 50,000,000.00 · 1 OR.
`/source/CORP` → the *by program* table: HOUSING ASSISTANCE FOR CALAMITY VICTIMS · budget 60,000,000.00 · disbursed 25,000,000.00 · undisbursed 35,000,000.00 · 41.7%.

**3 · `GET /fund_tracking/list?type=SARO&type=NCA&roots_only=1&root_type=SARO&fiscal_year=2026&page=1&limit=10`** → `FundTrackingServices::fetchFiltered()` (NG detail's tree)

```json
{ "success": true,
  "data": [
    { "id": 1, "reference_id": "SARO-FX-26-0001", "fiscal_year": 2026, "date": "2026-02-15", "amount": "500000000.00", "sub_program": "101-001", "dv_id": 4, "parent_id": null,
      "tracking_type": { "fund_tracking_code": "SARO", … }, "is_supplemental": false, "parent": [],
      "children": [
        { "id": 2, "reference_id": "NCA-FX-26-0001", "amount": "150000000.00", "date": "2026-03-10", "parent_id": 1, "tracking_type": { "fund_tracking_code": "NCA", … }, … },
        { "id": 3, "reference_id": "NCA-FX-26-0002", "amount": "100000000.00", "date": "2026-05-12", "parent_id": 1, "tracking_type": { "fund_tracking_code": "NCA", … }, … } ] },
    { "id": 4, "reference_id": "SARO-FX-26-0002", "amount": "200000000.00", "children": [], … } ],
  "pagination": { "total": 2, "per_page": 10, "current_page": 1, "last_page": 1 } }
```

Amounts here are **strings** (straight from the column), not numbers as in the service answers — the page runs them through `parseFloat`. The browser works the last two columns out:

| SARO ID | FY | Date | Amount | NCA Received | Unreleased |
|---|---|---|---:|---:|---:|
| ▸ `SARO-FX-26-0001` `SARO` `2 NCA` | FY 2026 | Feb 15, 2026 | 500,000,000.00 | 250,000,000.00 | 250,000,000.00 |
| &nbsp;&nbsp;↳ `NCA-FX-26-0001` `NCA` | FY 2026 | Mar 10, 2026 | — | 150,000,000.00 | — |
| &nbsp;&nbsp;↳ `NCA-FX-26-0002` `NCA` | FY 2026 | May 12, 2026 | — | 100,000,000.00 | — |
| `SARO-FX-26-0002` `SARO` `No NCA yet` | FY 2026 | Apr 01, 2026 | 200,000,000.00 | — | 200,000,000.00 |

(*Showing 1–2 of 2 records*. The tree comes from `fund_tracking/list`, not from the service above, so its *Unreleased* is per SARO, while the service's NG `unreleased` — ₱ 450,000,000.00 = 700M − 250M — is the whole source and is not drawn on the page.)

**4 · `GET /status_of_fund/saros?fiscal_year=2026`** → `fetchSaros()` — the SARO picker

```json
{ "success": true, "data": [
    { "id": 4, "reference": "SARO-FX-26-0002", "fiscal_year": 2026, "amount": 200000000.0, "date": "2026-04-01", "program_name": "HOUSING ASSISTANCE FOR CALAMITY VICTIMS", "connected": 0, … },
    { "id": 1, "reference": "SARO-FX-26-0001", "fiscal_year": 2026, "amount": 500000000.0, "date": "2026-02-15", "program_name": "RESETTLEMENT", "connected": 1, … } ] }
```

Options read `SARO-FX-26-0002 · FY 2026 — FIXTURE SARO B …` and `SARO-FX-26-0001 · FY 2026 · 1 RFA / LAA connected — FIXTURE SARO A …` (the `connected` count is what puts the "1 RFA / LAA connected" text there). The first SARO is loaded on open.

**5 · `GET /status_of_fund/statement/1`** → `fetchStatement(1)` — SARO A (`?rc_id=001` keeps only RFA 1: the `obligations` and `totals` follow, `rcs[]` still lists both RCs)

```json
{ "success": true, "data": {
    "saro": { "id": 1, "reference": "SARO-FX-26-0001", "fiscal_year": 2026, "amount": 500000000.0, "date": "2026-02-15",
              "sub_program_code": "101-001", "sub_program_name": "FOR ISFs Affected by Infrastructure", "program_name": "RESETTLEMENT", … },
    "ncas": [ { "id": 2, "reference": "NCA-FX-26-0001", "amount": 150000000.0, "date": "2026-03-10" },
              { "id": 3, "reference": "NCA-FX-26-0002", "amount": 100000000.0, "date": "2026-05-12" } ],
    "mode": "sub_program",
    "basis": "RFAs / LAAs of NG Subsidy in FY 2026 under the Sub-Program 101-001 — FOR ISFs Affected by Infrastructure, not connected to another SARO + RFAs / LAAs connected to this SARO (1)",
    "connected": 1,
    "rcs": [ { "rc_id": "002", "rc_name": "Office of the Assistant General Manager", "count": 1 },
             { "rc_id": "001", "rc_name": "Office of the General Manager",           "count": 1 } ],
    "obligations": [
      { "type": "RFA", "number": "RFA-FX-2026-0001", "payee": "FIXTURE Builders Inc.", "dv_no": "DV-FX-2026-0001", "connected": true,
        "obligated": 50000000.0, "disbursed": 40000000.0, "accounts_payable": 10000000.0, … },
      { "type": "RFA", "number": "RFA-FX-2026-0002", "payee": "FIXTURE Hauling Corp.", "dv_no": "DV-FX-2026-0002", "connected": false,
        "obligated": 20000000.0, "disbursed": 15000000.0, "accounts_payable": 5000000.0, … } ],
    "note": "",
    "totals": { "saro": 500000000.0, "nca": 250000000.0, "obligated": 70000000.0, "disbursed": 55000000.0,
                "accounts_payable": 15000000.0, "balance_obligated": 430000000.0, "balance_disbursed": 195000000.0 } } }
```

The info line reads "RFAs / LAAs of NG Subsidy in FY 2026 under the Sub-Program 101-001 — … + RFAs / LAAs connected to this SARO (1): 2 listed (1 connected to this SARO). Disbursed = released vouchers; amounts in million pesos." (the unit is the one picked in the dialog — pesos, thousand pesos or million pesos)
RFA 1 is in because its form names SARO A (exact); RFA 2 is in because it names no SARO and draws on an NG line of Sub-Program 101-001 (the guess). SARO B (`/statement/4`) lists no obligations — nothing is connected to it and no NG Subsidy RFA is on its Sub-Program (RFA 3 is on a Corporate Receipt line, which the Sub-Program match skips).
Note that the statement's disbursed is **55M**, not the page's NG figure of 75M: the 20M of DV4 was paid through the SARO itself, which the statement (per RFA / LAA) does not list.

**6 · `POST /print/sof`** — the page posts `{ format: 'pdf', saro, ncas, obligations, rc_name, note }` (the five `data` parts above) and gets `{ success, filename, mime, data: <base64 PDF> }`; the modal decodes it to a Blob and shows it in the iframe. Page 1:

```
NATIONAL HOUSING AUTHORITY
STATUS OF FUNDS FOR FIXTURE SARO A - RESETTLEMENT OF ISFS AFFECTED BY INFRASTRUCTURE
(In Million Pesos)
As of December 1, 2026
 PAYEE            PARTICULARS                            RFA #              OBLIGATED   DISBURSED   ACCOUNTS PAYABLE
 SARO NO. SARO-FX-26-0001 dated February 15, 2026                              500.000
 NCA-FX-26-0001 dated March 10, 2026                                                       150.000
 NCA-FX-26-0002 dated May 12, 2026                                                         100.000
 TOTAL                                                                         500.000     250.000
 Obligations:
 FIXTURE Builders Inc.   FIXTURE RFA 1 - site development …   RFA-FX-2026-0001    50.000     40.000          10.000
 FIXTURE Hauling Corp.   FIXTURE RFA 2 - hauling …            RFA-FX-2026-0002    20.000     15.000           5.000
 Total                                                                          70.000     55.000          15.000
 B A L A N C E                                                                  430.000    195.000
 Prepared by: ______   Reviewed by: ______   Noted by: ______
```

## What a "fund source" is

FIMS has no fund-source master table (`fund_source` is plain text on `fims.bank_accounts` and `fims.disbursement_vouchers`), so a fund source here is one of three
groups — the same three the **Type of Fund** of a budget line tells apart. There is **no Supplemental source**: a supplemental budget is a way of *adding* projects to the budget,
not a source of money (see "Supplemental budgets" below).

| Key | Fund source | Records | Budget lines (by Type of Fund) |
|---|---|---|---|
| `NG` | NG Subsidy | every SARO + NCA of `fims.fund_tracking`, **supplemental or not** (a Supplemental SARO is NG Subsidy too) | `NG SUPPORT - GAA / NF / UF` (`NG SUPPORT%`, `NG SUBSIDY%`) |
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

The SARO → NCA tree on the page is the existing `GET /fund_tracking/list` (`type=SARO&type=NCA&roots_only=1&root_type=SARO`, plus `fiscal_year`) — every SARO, Supplemental ones included.

## The statement (print type `SOF`)

The client's per-SARO workbooks (`for print` sheet — see "BATANGAS - August 2026.xls") as a PDF, built by `StatusOfFundPrintService` (A4 portrait, Helvetica 8pt, no
letterhead; HTML / PDF only, `format: 'docx'` answers 400). Layout: left-aligned title block (NATIONAL HOUSING AUTHORITY / STATUS OF FUNDS FOR <SARO description> /
(In Million Pesos) / As of <today>, plus a *Region* line — the RC's name — when one is picked), then a ruled table **PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED ·
ACCOUNTS PAYABLE**: the SARO (`SARO NO. … dated …`, its amount under OBLIGATED), each of its NCAs (amount under DISBURSED — the cash released), **TOTAL**, then
*Obligations:* — one row per RFA / LAA — **Total**, **B A L A N C E**, and Prepared / Reviewed / Noted by lines. Amounts are in the **Amount Unit** of the print (2026-12-09 — `unit` of
`POST /print/sof`: `P` Centavos (Full Amount) · `K` Thousand Pesos · `M` Million Pesos · `B` Billion Pesos, million = the sheet's and the default of the API; the title block's "(In … Pesos)" line follows; million and billion to three decimals, the others to two). The page's own **Amount Unit** filter has the same four choices (2026-12-09, like the Funding Registry's: Centavos (Full Amount) → Billion),
a negative in brackets. The statement dialog has its own **Amount Unit** picker beside SARO and Region: it opens in the unit the page is on (Pesos unless changed) and picking another prints the
statement again in it without loading anything again (the PDF shown, Print and Download PDF are always the same file; **Download Excel** takes the unit at the moment of the click). The sheet is in million pesos, so pick *Million Pesos* to match it. The sheet's *Validity Period* line is not printed: FIMS keeps no validity date on a SARO.

**Excel** (2026-12-21, on request — it had been left out on 2026-11-29): `POST /print/sof/excel` → `StatusOfFundPrintService::xlsx()` writes the same sheet into one worksheet ("Status of Funds", A4 portrait, one page wide, thin borders): the title block, the table, the SARO / NCA rows (label over A:C), **TOTAL**, the obligations, **Total**, **B A L A N C E**, the note, the Prepared / Reviewed / Noted by lines. It is built from `model()`, the PDF's own, so the totals / payable / balances cannot differ. Amounts are **numbers** in the Amount Unit (49.910 million, shown with the unit's decimals, a negative in brackets), a row's zero is an empty cell, text is written as text (a payee that starts with `=` is not a formula). The PDF layout was not changed.

**Second report — List of Due and Demandable Accounts Payable** (2026-12-21, the `DUE-P20.000` tab of "BUKIDNON AIRPORT - August 2026.xls"): the statement dialog's **Report** list switches the preview, Print, Download PDF and Download Excel between the Status of Funds statement (default) and this list of what is still unpaid under the SARO — `POST /print/due` / `POST /print/due/excel`, `DueAccountsPayablePrintService`, printed from the statement already loaded (nothing is loaded again). One row per RFA / LAA with Obligation, Payment, Gross (= Obligation − Payment), Tax, Other Deductions (10% Ret., Liquidation of Mobilization Fee) and Net; an RFA / LAA with nothing left to pay is not listed but the Total counts it. Tax, 10% Ret. and Liquidation of Mobilization Fee are typed per RFA / LAA in a panel under the dialog's filters (pesos; a **10%** chip fills 10% of the obligation, the sheet's `=Obligation*0.1`) — FIMS keeps no figure for them on the unpaid part, so they are not saved: they stay while the dialog is on that SARO and clear on close / another SARO. Nothing typed → blank, Net = Gross. Full rules and layout: [PRINT-FORMS.md](PRINT-FORMS.md) "DUE".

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

**RC filter** — the modal has a *Region* picker (the RC's name, from `responsibility_code`; "All Regions" by default) next to the SARO picker. Its options are the RCs that have an RFA / LAA under the SARO (`budget_allocation.requesting_rc_id`,
with how many); picking one keeps only that RC's RFAs / LAAs, and the totals and balance follow the rows shown (the SARO / NCA block stays the SARO's). Picking another SARO starts
again with every RC.

**API** — `GET /status_of_fund/saros?fiscal_year=` (the SAROs to pick from, newest first — every SARO is NG Subsidy) and `GET /status_of_fund/statement/{id}?rc_id=` (the SARO, its `ncas[]`,
`mode`, `basis`, `rcs[]`, `obligations[]`, `totals` and `note`; 404 when the id is not a SARO). The page posts what it loaded to `POST /print/sof` (`PrintService`), the way the Trial Balance does; the print
service works the payable, totals and balances out again from the rows. File name `Status-of-Funds_<SARO no.>[_<RC>].pdf`.

**Trust Funds and NDRRMC records** — the same statement is available for them from the API of **Monitoring → Fund Utilization Monitoring** ([FUND-UTILIZATION.md](FUND-UTILIZATION.md); that page shows a SARO's — click its row — as a table in this sheet's layout, in the unit picked in the page's Amount Unit filter — Pesos by default, Million Pesos to match the sheet — and prints nothing): `StatusOfFundService::fetchFundStatement()`
(`GET /fund_utilization/statement/{id}`) returns the statement of a SARO, a Trust Fund (its ORs take the place of the NCAs; the RFAs / LAAs charged to it on their form are its obligations) or an NDRRMC record
(no obligations — an RFA cannot be charged to one), and the print takes an optional `fund_label` (`SARO` by default, `Trust Fund`, `NDRRMC`) for its first line. `fetchStatement()` — this page's — is the SARO
statement it always was (it shares the private `statement()` / `saroObligations()` with the new one; checked byte-identical), and does not count Fund Adjustments; `fetchFundStatement()` does.

## The page

- **The register** (since 2026-12-08 — the table of `fund-utilization-monitoring-page.php`, copied with its names re-prefixed `sof_`): tabs **SARO · Trust Fund · NDRRMC** (the URL hash `#SARO` / `#TRUST` / `#NDRRMC` picks one; the old `#NG` / `#CORP` fall back to SARO),
  filters Fiscal Year (All by default) · Region · Program · Project (narrows to the Program) · Search · **Amount Unit** (Centavos (Full Amount) · Thousand · Million · Billion, the full amount by default — the cards, the table, and the unit the statement dialog opens in) · Per Page · Reset, the summary cards of the open tab,
  the info line, and the table with a TOTAL row. What the figures mean: [FUND-UTILIZATION.md](FUND-UTILIZATION.md). The register is asked for once and filtered in the browser.
- **Statement** (modal): **a click anywhere on a SARO row** (its ID is a focusable `span role=button`, Enter / Space; not while text in the row is selected) or the header's **Print Statement** (the first SARO of the list, of the Fiscal Year picked) opens the Status of Funds
  of ONE SARO as a **PDF** — see "The statement" below. A row opens it on that SARO (the picker lists every SARO and can move to another; if the SARO has been deleted since the register was loaded the dialog says so instead of showing another one); the Region picker keeps one RC's RFAs / LAAs.
  Trust Fund and NDRRMC rows have no statement (they have no SARO). The title carries the SARO's number; × / Esc / the dim area close it and the focus goes back to the SARO ID.
  The preview is the PDF the server renders, and **Print** / **Download PDF** use that same file; **Download Excel** (2026-12-21) gives the same statement as a spreadsheet in the Amount Unit picked. There is no CSV and no browser-print version.
  The statement is the Status of Funds one (`fetchStatement()`), so it does **not** count Fund Adjustments — the table's Funding Authority does; the two can differ for an adjusted SARO.

*Before 2026-12-08 the page was: an **Overview** of the fund sources (cards, Fiscal Year + Fund Source filters, the Fund sources table with an open icon per row and a print icon on NG Subsidy, a TOTAL row), a **Detail** per source (`#NG`, `#TRUST`, `#CORP`; chips; the
per-program / per-trust-fund table; for NG Subsidy the SARO → NCA tree table) and an amber **notice** when released vouchers were counted nowhere. The "From the JSON to the screen" and "The data result" sections above describe that page.*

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
closing, stale answers, no SARO). 2026-12-08, the register page (`sof_` copy of the monitoring page + this dialog): jsdom with a stubbed API, 56 checks — the register (one request, tab counts, SARO rows clickable and the TOTAL / Trust Fund rows not, no `<button>` in a cell, `#TRUST` / `#NG` hashes, Amount Unit, Reset), a row click → the SAROs → the statement of THAT SARO → `POST /print/sof` with the JWT → the PDF in the frame, Print / Download enabled, the RC and SARO pickers, Print / Download, Esc / dim-area close and focus back, Enter on the ID, selected text, a SARO gone since, the header button with and without a year, a late answer after closing, a failing statement — plus a headless-Chrome screenshot of the page and the dialog (not against a real PHP / database; the PDF was not rendered in that run — that path is the unchanged one of the earlier page). Earlier, with the previous three-source model (NG / Trust / Supplemental), the figures had 53 + 26 checks; the Supplemental parts of those no longer apply.
