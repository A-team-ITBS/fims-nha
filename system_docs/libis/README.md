# LIBIS integration API (`/LIBIS/api/v1`)

The endpoints the **LIBIS** system (BCS Operator / Treasury) calls on FIMS. They are plain PHP entry points —
one folder per endpoint, `LIBIS/api/v1/<name>/index.php` — that **bypass the PHPMaker / Slim stack** on purpose, so LIBIS
has its own small, stable contract that does not move when the app's routes do.

This is the old LIBIS module ported to the current FIMS data model (the single `fims` schema, `fims.chart_of_accounts`,
`fims.bank_accounts`, `fims.or_si_series`). Read **Differences from the earlier module** before wiring a client written
against the old one.

| Method | URL | What it does |
|---|---|---|
| `GET`  | `/LIBIS/api/v1/health` | Liveness + database ping. No token. |
| `POST` | `/LIBIS/api/v1/login` | `username` + `password` → `{ "JWT": "…" }`. |
| `POST` | `/LIBIS/api/v1/logout` | Revokes the token that is sent. |
| `GET`  | `/LIBIS/api/v1/chart-of-accounts` | Posting accounts (GL-only rows and sub-ledger rows) for the Order of Payment / Collection pickers. |
| `GET`  | `/LIBIS/api/v1/bank-accounts` | The bank accounts (+ a distinct `banks[]` roll-up) for the Collection / Treasury screens. |
| `POST` | `/LIBIS/api/v1/invoice-inventory/register` | Registers an OR / Sales Invoice series. |
| `POST` | `/LIBIS/api/v1/invoice-inventory/deliver` | Records a booklet delivery of a series to an accountable officer. |
| `GET`  | `/LIBIS/api/v1/invoice-inventory/list` | Series with their per-officer stock. |
| `POST` | `/LIBIS/api/v1/invoice-inventory/tag-status` | Tags a series `ACTIVE` / `DEPLETED`. |

The request / response shapes are documented (and can be tried) in Swagger: `/swagger-docs/libis/swagger-ui.php`.

## Setup (once per database)

Run these, in this order. The installer (`node install_system.js`) runs every `.sql` file under `_assets/sql` by path, so a
normal install already includes them; they are written to be safe to run again.

| # | File | Purpose |
|---|---|---|
| 1 | `_assets/sql/01 - fims/01 - table/69 - fims_or_si_deliveries.sql` | The deliveries table (new). |
| 2 | `_assets/sql/01 - fims/01 - table/70 - libis_account_types.sql` | `fims.libis_account_types` — the LIBIS ACCT_TYPE reference file, one row per ACCT_TYPE. |
| 3 | `_assets/sql/01 - fims/04 - seed_data/53 - libis_account_types.sql` | Fills it with the 187 rows of `ACCOUNT TYPE.pdf`. |
| 4 | `_assets/sql/00 - uac/04 - seed_data/10 - libis_service_account.sql` | The `libis_service` account — created **inactive, with no usable password**. |

`chart-of-accounts` answers 503 until 2 and 3 have run. (`02 - alter_table/103 - chart_of_accounts_add_libis_acct_type.sql` and
`04 - seed_data/52 - chart_of_accounts_libis_acct_type_backfill.sql` are from the first version of that route; nothing reads the
`libis_acct_type` column any more, so it is harmless where it already exists.)

Then give LIBIS its credentials (the file header repeats this):

```bash
php -r "echo password_hash(strtolower('<the password>'), PASSWORD_DEFAULT);"
```
```sql
UPDATE uac.users SET password_hash = '<the hash>', is_active = TRUE WHERE username = 'libis_service';
```

`.env`: nothing new is required. It uses `DB_*` and `JWT_SECRET`. Optional: `LIBIS_JWT_EXPIRE_TIME` (seconds, see below).

`nginx.conf` has a `LIBIS` block (the endpoints, a JSON 404 for anything else, and `deny` for `LIBIS/app/` and
`LIBIS/api/v1/_shared/`). After pulling, **reload nginx** (`docker compose exec nginx nginx -s reload`, or restart the container).

## Authentication

1. `POST /login` with `username` + `password` (JSON or form body — **not** the query string). The password is checked the same way
   as the FIMS login (`CASE_SENSITIVE_PASSWORD = false`, so it is case-folded). **Only a LIBIS account can log in** (next section).
2. Send the returned token on every other call as `X-Authorization: Bearer <JWT>` (`Authorization: Bearer …` also works).

### Only a LIBIS account may use this API

A LIBIS account is a `uac.users` row whose `profile` (a JSON text) contains `"system":"LIBIS"` — the marker the seed
`10 - libis_service_account.sql` puts on `libis_service` (it is matched case-insensitively). Every other FIMS account is
**unauthorized** here:

* **`login`** answers `401 Invalid credentials.` for any account without the marker — **even when the password is right**, and
  with exactly the same words as for a wrong password, so the endpoint cannot be used to learn whether somebody's FIMS password is
  correct. The attempt counts towards the login throttle, no token or session is created, and the reason
  (`user_id N is not a LIBIS account`) goes to the PHP error log.
* **`logout` and every other call** check the marker again on each request, so a token that belongs to an account without it
  (for example one issued before this check existed) is answered `401` and its session is revoked (`not-libis-account`). Taking
  the marker off a LIBIS account therefore ends its tokens at once, like switching the account off.
* No marker, an empty or malformed `profile`, or `"system"` set to anything else = not a LIBIS account (the check fails closed).

The marker lives in PHPMaker's own `profile` field (it also keeps keys such as `LoginRetryCount` and `Sessions` there; they are
left alone). To make another account a LIBIS account — keeping what is already in its `profile`:

```sql
UPDATE uac.users
   SET profile = (COALESCE(NULLIF(btrim(profile), ''), '{}')::jsonb || '{"system":"LIBIS"}'::jsonb)::text
 WHERE username = '<the account>';
```

(To take it away: `UPDATE uac.users SET profile = (profile::jsonb - 'system')::text WHERE username = '<the account>';`.) The account
must also be active and have a password set the way the section above shows.

How the token behaves:

* HS512, signed with the shared `JWT_SECRET`. Its payload uses `user_id` / `user_level_id` / `system: "LIBIS"` — deliberately **not**
  the `userid` / `userlevel` of an application token — and it is only valid while it has a live row in `uac.jwt_sessions`.
  So an application token is refused here. A LIBIS token is refused by the app's own routes too (see "The other direction" below).
* **One live token per account.** A new login revokes the previous one (`superseded-by-new-login`). `logout` revokes it too.
* A token is refused (401) when its session is revoked or expired, when its stored expiry or user does not match the token,
  when the session was not issued by LIBIS (`uac.jwt_sessions.system` is not `LIBIS`), when the account has been switched off
  (`is_active = FALSE`) or when it is not a LIBIS account — switching the account off ends a live token at once.
* Lifetime: about **10 years** by default (so an integration is not logged out mid-day). Set `LIBIS_JWT_EXPIRE_TIME` (seconds) to shorten it;
  that, or revoking the session, is the way to cut a token short.
* Login is throttled: **10 wrong attempts in 15 minutes** from one address → **429** with `Retry-After`, for 15 minutes.

## Responses

Every endpoint answers JSON in one envelope (`login` and `health` excepted — see the table above):

```json
{ "status": 200, "success": true, "data": { … }, "message": "optional" }
```

| Status | When |
|---|---|
| 200 | OK |
| 400 | A missing / malformed field (the message names it) |
| 401 | No / bad / revoked / expired token, wrong credentials, or the account is not a LIBIS account |
| 404 | Nothing matches (or the URL is not an endpoint) |
| 405 | Wrong HTTP method (the `Allow` header says which) |
| 409 | Conflict: overlapping range, duplicate series code, cancelled series, inactive officer |
| 429 | Login throttled |
| 503 | The database is not reachable / a query failed (details go to the PHP error log, never to the client) |

## How the data maps to FIMS

**Chart of accounts** (`fims.chart_of_accounts` + `fims.libis_account_types`). **One row per ACCT_TYPE** of the LIBIS ACCT_TYPE
reference file (`ACCOUNT TYPE.pdf`: 187 ACCT_TYPEs over 57 general ledger accounts), kept as the file has it in
`fims.libis_account_types`. Several ACCT_TYPEs can post to the same account — `510` *LR-LGU(NHA)* and `511` *LR-LGU(CISFA)* are two
rows on `1-03-01-040` — so they are never merged. A row is listed when its account is in the FIMS chart of accounts. Nothing else is
listed: no other general ledger account and no sub-ledger row (the file has none).

Each row has **only** the columns of LIBIS's own account table:

| Field | Value |
|---|---|
| `acct_type` | the LIBIS ACCT_TYPE, e.g. `510` |
| `ngas_code` | `chart_of_accounts.account_code` of the account it posts to, as it is (the 4-part account code) |
| `edesc` | `EDESC` of the file for this ACCT_TYPE |
| `ldesc` | `LDESC` of the file for this ACCT_TYPE |
| `tag` | `chart_of_accounts.parent_account_id`, as it is — the `account_id` of the parent account |

The default call returns only the rows whose account can be posted to (active and posting-allowed); `selectable=false` also returns
the rows of inactive accounts. Rows come ordered by `acct_type`. The **7** accounts of the file that are not in the FIMS chart of accounts
(`1-03-01-011`, `1-03-05-020`, `1-03-05-280`, `1-03-05-990`, `4-06-01-020`, `4-06-03-010`, `4-06-03-990`) cannot be listed until FIMS has
them. If the file changes, update seed 53 and run it again — it updates rows in place.

**Bank accounts** (`fims.bank_accounts`). `region_id` / `region_code` / `region_name` are the account's Responsibility Center
(`rc_id` / `rc_code` / `rc_name`); an account with no valid center is still listed, with those three `null`.

**Invoice series** are `fims.or_si_series` — the same records the Treasury *OR/SI Series Management* page keeps. A series LIBIS
registers shows on that page, and one made there can be listed, delivered to and tagged here (a series cancelled on the page takes
no delivery and cannot be re-tagged). **Deliveries** are `fims.or_si_deliveries`; the **officer** is a `fims.accountable_officers` row.

## Differences from the earlier module

A client written against the old LIBIS module needs these changes:

| | Earlier | Now |
|---|---|---|
| `chart-of-accounts` rows | every GL and sub-ledger account | **one row per ACCT_TYPE of `ACCOUNT TYPE.pdf`** (`fims.libis_account_types`), no sub-ledger rows |
| `chart-of-accounts` row fields | `account_id`, `uacs_code`, `ngas_code`, `account_title`, `sl_detail_id`, `sl_code`, `edesc`, `ldesc`, `selectable`, `account_type` | **only** `acct_type`, `ngas_code`, `edesc`, `ldesc`, `tag` |
| `acct_type` | `account_type`, from the old `ACCT_TYPE` columns | the ACCT_TYPE itself — one per row, never merged or empty |
| `edesc` / `ldesc` | the account / sub-ledger title | `EDESC` / `LDESC` of the file for that ACCT_TYPE |
| `ngas_code` | `uacs_code` + `-` + `sl_code`, or `uacs_code` + `-00` for a GL-only row | the `account_code` itself (no `-00`) |
| `tag` | LIBIS-owned, not sent | the account's `parent_account_id` |
| `fund_source_id` / `_code` / `_name` | lookup table | one text field **`fund_source`**; filter `fund_source` (exact, any case) |
| `region_id` | integer | the Responsibility Center id, a string (`"012"`) |
| `bank-accounts` `status` | `ACTIVE` / `INACTIVE` / `CLOSED` | `ACTIVE` / `DORMANT` / `CLOSED` / `ALL` (default `ACTIVE`) |
| credentials in the query string | accepted | **not accepted** (body only) |
| series overlap check | any type | within the same `invoice_type` — an OR range and a Sales Invoice range are different books |
| duplicate `series_code` | — | `409` |
| `deliver` | any officer, any serials | the officer must exist (404) and be active (409); serials must lie inside the series (400); `delivery_type` is validated |
| `delivery_type` `RETURN` | counted like a delivery | counts **negatively** in the officer's stock |
| `officer_id` on `list` | filtered the breakdown only | also filters the series (those delivered to that officer) |
| `officer_code` | the officer's code | always `null` (accountable officers carry no code in FIMS) |
| `booklets_used` | issuances | always `0` (FIMS has no booklet issuance ledger yet) — `booklets_balance` = `booklets_received` |
| `delivery_no` | random 4 digits | `DEL-YYYYMMDD-<delivery id>` — unique |

### The other direction: a LIBIS account cannot use FIMS

A LIBIS account is for this API only. It never gets a FIMS token or session, and a FIMS token or session that belongs to one is
refused. Same marker as above (`profile` → `"system":"LIBIS"`), all checks in `_shared/libis-account.php` and `app/api.php`:

| Where | What happens |
|---|---|
| `POST /api/login` (the call that issues FIMS tokens) | `401` with an **empty body** — identical to a wrong password, so nothing says the account exists or what it is. No token. Guard: `app/api.php`, **attached to the login route itself**, so it reads exactly the data the login code reads — form, JSON, XML, multipart, the name in the query *and* the body, twice, as a list — and cannot be sidestepped by the way the request is written. |
| Any token about to be **issued** (last line of defence) | Every API answer that would hand out `{"JWT": ...}` is inspected; a token for a LIBIS account is withheld (empty `401`) and the session the login just created is destroyed. Holds even if the login-route guard were missing. Guard: `app/api.php`. |
| The FIMS web login form | Back to the login page with the normal "login failed" notice, like a wrong password; no session, no `last_login`. Guard: `models/Login.php` → `userLoggingIn()`. **That file is generated**, so the same code is also in `_source/FIMS.pmp` (the login page's `User_LoggingIn` server event) — keep them together when you regenerate. |
| Any API call carrying a FIMS token (`X-Authorization` **or** `Authorization`, both are read) of a LIBIS account | `401` `{"error":"Unauthorized","message":"A LIBIS account cannot use the FIMS API."}` — on every route, including the ones PHPMaker generates (`/api/list/…`). Also covers a token that names the account but carries no id. Guard: `app/api.php`. Covers tokens issued before the marker was set. |
| A live browser session of a LIBIS account on the custom routes | Same `401`. Guard: `$jwtMiddleware` in `app/api.php`. |

Tried against it (65 attempts, all with the LIBIS account's correct password — see "Verified" below): every credential format (form, JSON, `+json`,
XML ×3, multipart, no/odd Content-Type), the user name in query and body at once / twice / as a list / nested, 13 spellings of the name
(case, spaces, tab, newline, NUL, `LIKE` wildcards, full-width and look-alike Unicode), 10 spellings of the URL (`%6c`, `//`, `/./`,
trailing slash, …), other methods and override headers, the web form, and tokens in either header, both headers, with and without `Bearer`.

These FIMS-side checks **fail open**: if the database cannot be read, nobody is locked out of FIMS (every FIMS route needs the
database anyway). The LIBIS-side checks above fail closed. Taking the marker off the account makes it an ordinary FIMS account
again on the FIMS side — and a non-LIBIS account on this API.

## Known gaps

* The default token lifetime (~10 years) is a convenience, not a recommendation; see `LIBIS_JWT_EXPIRE_TIME`.
* Login throttling counts by `REMOTE_ADDR` only (the same choice as the app's `/api`, because `X-Forwarded-For` is client-controlled).
  In this Docker stack nginx does not pass the caller's address on, so **all callers share one counter**: ten wrong passwords from anyone
  lock the LIBIS login for 15 minutes. A token that is already issued keeps working meanwhile; only a new login waits.
