# FIMS NHA — Developer Guide

> Status: this guide documents the **actual code in this repository** as of **2026-11-13** (branch
> `documents`; the Inspection and Acceptance Report module — §8.4 / §7.5 — added 2026-11-10; §8.5–§8.8
> — Disbursement Vouchers/JEV, Bank Management, Cash Position, Check Processing, Fund Tracking
> (SARO/NCA/Trust/Supplemental), Pricing Requests, and Printing/Letterhead — added 2026-11-13 once
> those modules landed in `app/`), **plus later additions noted inline by date**: a Bank Reconciliation
> module with a Draft→Prepared→Reviewed→Certified approval workflow and SOA line-pairing (§8.6,
> 2026-12-01), a Per-Project/Per-Program General Ledger view (§8.5, 2026-12-01), and Trial Balance
> narrowed to postable accounts only (§8.5, 2026-12-02). It is deliberately narrower than `README.md`
> at the repo root — see
> [A note on other documentation in this repo](#a-note-on-other-documentation-in-this-repo) for why
> the two disagree, and don't be misled by the older doc's module list.

## 1. What this repo is

**FIMS** (also called **AFIMS** — Accounting and Financial Information Management System) is the
National Housing Authority's financial system. This specific checkout is a **from-scratch rebuild**:
a single, unified PHPMaker 2024 + Slim 4 project named `FIMS`, started 2026-11-06. It currently
implements a slice of the full target scope — User Access administration plus the early Budgeting
and Procurement workflows of the Financial Management Department. Everything lives in **one**
PHP namespace (`PHPMaker2024\FIMS`), **one** set of `controllers/`, `models/`, `views/` folders, and
**two** Postgres schemas (`uac`, `fims`) — there is no per-module folder split (no `UAC/`, `FMD/`,
`ACCOUNTING-*/`, `TREASURY/`, `REGIONAL/` directories in this repo).

The full intended scope of NHA's financial system — Accounting Department, District offices, FMD,
Regional offices, Treasury Department — is specified in the SRS documents under
`system_docs/modules/*.docx` (and duplicated at `_assets/System Requirements/`). Treat those as the
**target roadmap**, and this guide as **what's actually built today**. Section
[12](#12-roadmap-what-isnt-built-yet) maps the gap.

---

## 2. Architecture at a glance

| Layer | Technology |
|---|---|
| Language | PHP 8.1+ |
| Code generator | PHPMaker 2024 (generates `controllers/`, `models/`, `views/`) |
| Web framework | Slim 4 (routing, middleware, DI container) |
| ORM | Doctrine DBAL / ORM (used by the generated layer; hand-written services use raw SQL helpers instead — see §5) |
| Database | PostgreSQL, schemas `uac` and `fims` |
| Auth | JWT (`firebase/php-jwt`), cookie + header bearer token |
| Frontend | Bootstrap 5, AdminLTE 3, jQuery, DataTables, SweetAlert2 |
| Containerization | Docker Compose (`docker-compose.yml`) |
| Reverse proxy | Nginx (`nginx.conf`), app on `http://localhost:8090` |

### Two front controllers

- **`index.php`** (repo root) — renders pages (`views/*.php` wrapping `app/pages/*.php`). Base path `/`.
- **`api/index.php`** — a *separate* Slim app, base path `/api`. Every route registered in
  `app/routes/*.php` is reached externally with an `/api` prefix, e.g. a route declared as
  `/vendors/all` is actually `GET /api/vendors/all`.

Both share the same `src/` framework code, DI container (`src/definitions.php`), and permission
tables — they're two entry points into one codebase, not two apps.

### Route registration (PHPMaker side)

Custom pages are wired through PHP 8 attributes on controller methods (`#[Map(...)]`,
`#[Get(...)]`, etc. in `src/Attributes/`), **not** a central route file. These attributes are
scanned and cached into `log/cache/RouteAttributes.php` (and `ApiRouteAttributes.php`) by:

```bash
composer routes
```

(defined in `composer.json` → `"routes": "PHPMaker2024\\FIMS\\RouteAttributes::dispatch"`). Run this
after adding a new controller or changing a `#[Map(...)]` route pattern. In Docker:

```bash
docker exec fims-nha-php sh -lc "composer routes"
```

`_docker/php/php.ini` sets `opcache.validate_timestamps = 1` with a 2-second revalidate frequency —
unlike some sibling NHA projects, you do **not** need to flush OPcache by hand after editing PHP;
just wait ~2 seconds or reload the page.

### API route registration (Slim side, `app/routes/`)

Unlike the PHPMaker attribute routes above, files in `app/services/` and `app/routes/` are
**auto-discovered** — `app/api.php` globs every `*.php` file in both folders (skipping anything
starting with `_`) and `require_once`s it. **You do not need to manually include a new
service/route file anywhere** — just drop it in the folder:

```php
// app/api.php (excerpt)
foreach (glob($appBase . 'services/[!_]*.php') ?: [] as $f) { require_once $f; }
foreach (glob($appBase . 'routes/[!_]*.php') ?: [] as $f) { require_once $f; }
```

This is simpler than the manual two-include pattern used in older NHA FIMS modules — if you've
worked on a predecessor project, drop that habit here.

---

## 3. Directory map

```
fims-nha/
├── app/
│   ├── api.php           # Slim API bootstrap — JWT/access middleware, auto-discovery of services+routes
│   ├── global.php        # App config / DB connection bootstrap
│   ├── global_script.php
│   ├── preloader.php
│   ├── lib/              # Hand-written helpers not auto-discovered (GlobalService.php, etc.)
│   ├── pages/            # Custom page bodies (HTML+PHP+JS), one file per custom feature
│   │   ├── form/          # Create/edit form fragments (budget, IAR, Memo/CBA, pricing request, …)
│   │   ├── readone/       # Detail/view fragments
│   │   ├── po/            # Purchase Order page/form/readone trio
│   │   └── voucher/       # Disbursement Voucher page/form/readone trio (§8.5)
│   ├── routes/            # Slim route files (auto-discovered, see §2)
│   └── services/          # Business-logic service classes (auto-discovered)
├── controllers/          # PHPMaker-generated — one *Controller.php per page/table (58 files)
├── models/                # PHPMaker-generated page/table classes (191 files)
├── views/                 # PHPMaker-generated view wrappers (thin — include the app/pages/ file)
├── src/                   # Framework: DI definitions, attributes, middleware, user-level settings
├── _shared/               # Cross-cutting: auth.php, PagePermission.php, workflow-manager/, notification.php, file-manager/, document/
├── _guidelines/            # House style guides — READ THESE before writing new pages/routes (§5)
├── _assets/               # SQL source tree + SRS Word docs (see §11)
├── system_docs/           # This guide, ERD notes, module SRS docs, flowcharts
├── install_system.js      # SQL + composer installer (see caveats in §13)
├── docker-compose.yml     # php / nginx / postgres / redis / minio / adminer
└── composer.json          # `composer routes` regenerates the attribute route cache
```

---

## 4. How a feature gets built here: two patterns

Every page in this app falls into one of two categories. Knowing which one you're looking at (or
need to build) saves a lot of confusion.

### Pattern A — PHPMaker-generated CRUD (master/reference tables)

For simple tables that just need Add/Edit/Delete/List/View, PHPMaker generates the full set:
`<Table>Add.php`, `<Table>Edit.php`, `<Table>Delete.php`, `<Table>List.php`, `<Table>View.php`,
`<Table>Grid.php` across `controllers/`, `models/`, `views/`. Examples in this repo: `Users`,
`Departments`, `Positions`, `PositionCategories`, `PlantillaItems`, `Offices`, `UserOffices`,
`DocumentAssetTypes`, `DocumentHeaderAssets`, `DocumentHeaderSlots`, `Systems`, `DepartmentSystems`,
`ApiSystems`, `ApiResources`, `ApiLogs`, `AuditLogs`, `JwtSessions`, `UserLevels`,
`UserLevelPermissions`, `UserLevelAssignments`, `Psgc`.

**Don't hand-edit these** unless you know PHPMaker's generation model — they're meant to be
regenerated from the `.pmp` project file.

### Pattern B — hand-built custom single-page feature (everything else)

This is how almost every business page in this repo works (`BudgetReqPage`, `ChartOfAccountsPage`,
`VendorsPage`, the `po/` Purchase Order trio, `IarModule`, `MainDashboard`, `UserAccess`,
`DepartmentManagement`, …). There is no generated Add/Edit/List split — one controller/model/view
triplet renders one page, and that page does its own CRUD via `fetch()` calls against a Slim API
route. Recipe, with a real example (`BudgetReqPage`):

1. **Service** — `app/services/BudgetReqService.php`. Plain class with methods like `getAll()`,
   `create($data)`; uses `ExecuteRowsAssociative` / `ExecuteScalar` / `QuotedValue` / `DataType`
   (no namespace prefix needed here — see the table in §5).
2. **Route** — `app/routes/budget_req.php`. `$app->get(...)`, `$app->post(...)` etc., chained with
   `->add($accessMiddleware)->add($jwtMiddleware)`. **No manual wiring needed** — auto-discovered
   (§2).
3. **Page body** — `app/pages/budget-req-page.php`. Plain PHP+HTML+JS. Reads `CurrentUserLevel()`
   for role-based UI gating (see §5), fetches data client-side with
   `'X-Authorization': 'Bearer ' + ew.API_JWT_TOKEN`. Styling: wrap the page in
   `<div id="<x>-root" class="nha-root">`, start it with the `app-page-header` banner and build it from the
   global classes in `_shared/css/nha-fims.css`. **Required:** use its classes and variables before writing
   any page `<style>` or inline style, in the order given in **§5 → Global styles** ("REQUIRED: use
   `nha-fims.css` before you write a custom style"). No new stylesheet, no font `<link>`, no hard-coded font
   sizes, colours, radii or shadows.
4. **Page class** — `models/BudgetReqPage.php`. Clone of an existing single-page model
   (e.g. `models/MainDashboard.php`), renaming `PageObjName` / `CurrentPageName` / breadcrumb /
   heading. PSR-4 autoload — no `composer dump-autoload` needed for a new class under `models/`.
5. **View** — `views/BudgetReqPage.php`. Thin wrapper: sets `$<Name> = &$Page;`, calls
   `$Page->showMessage()`, then `include`s the `app/pages/<name>.php` body.
6. **Controller** — `controllers/BudgetReqPageController.php`:
   ```php
   class BudgetReqPageController extends ControllerBase
   {
       #[Map(["GET", "POST", "OPTIONS"], "/BudgetReqPage[/{params:.*}]", [PermissionMiddleware::class], "custom.budget_req_page")]
       public function custom(Request $request, Response $response, array $args): Response
       {
           return $this->runPage($request, $response, $args, "BudgetReqPage");
       }
   }
   ```
7. **Register the DI binding** — `src/definitions.php`: `"budget_req_page" => \DI\create(BudgetReqPage::class),`
8. **Register the menu entry** — `views/menu.php`:
   ```php
   $sideMenu->addMenuItem(81, "mi_budget_req_page", $Language->menuPhrase("81", "MenuText"),
       "BudgetReqPage", -1, "", AllowListMenu('{FIMS}budget-req-page.php'), false, false, "", "", false, true);
   ```
9. **Register for permission sync** — `src/userlevelsettings.php` → `$USER_LEVEL_TABLES` /
   `$USER_LEVEL_PRIVS` so the page shows up in the permission matrix and gets default-deny rows for
   `Anonymous`/`Default`.
10. **Regenerate the route cache**: `composer routes` (§2). Route is then `/BudgetReqPage`.

Some features skip the model/view/controller scaffold entirely and are **pure API + page**, with no
PHPMaker table model at all — `Vendors` and `Purchase Orders` are the clearest examples: there is no
`models/Vendors.php`; `VendorService.php` + `app/routes/vendor.php` + `app/pages/vendors-page.php`
are the whole feature. Use this lighter form when the page is fully self-contained and doesn't need
PHPMaker's page-object conveniences (breadcrumbs, built-in export, etc.).

---

## 5. Conventions you need to know

### Namespace prefix on data helpers

| Where | Prefix | Example |
|---|---|---|
| `app/services/*.php`, `app/lib/*.php` | `App\` | `App\ExecuteRow(...)` |
| `app/pages/*.php` (custom page bodies) | none | `ExecuteRow(...)` |
| `app/routes/*.php` (API route closures) | none | `ExecuteRows(...)` |

### SQL parameter quoting — always `QuotedValue()`

```php
$sql = "SELECT * FROM fims.vendors WHERE vendor_code = " .
    QuotedValue($code, DataType::STRING, "DB");
```
Never concatenate raw user input into SQL. `DataType` constants: `STRING`, `NUMBER`, `BOOLEAN`,
`DATE`, `TIME`, `MEMO`, `BLOB`, `GUID`, `XML`.

Full query-pattern reference (ExecuteScalar/ExecuteRow/ExecuteRows/Execute/transactions, response
formatting, pagination): `_guidelines/api-route-service-guidelines.md`. Page-body patterns (hybrid
server+client data loading, modals, DataTables wiring): `_guidelines/page-creation-guidelines.md`.

### Permissions

Two layers, used together:

1. **Coarse, page-level**: `AllowListMenu('{FIMS}<page-or-table>.php')` in `menu.php`, checked
   against `uac.user_level_permissions` (keyed by the `{FIMS}` project tag + table/page name) for
   the logged-in user's level. `user_level_id = -1` (superadmin) bypasses every check.
2. **Fine-grained, in-page**: custom pages read `CurrentUserLevel()` directly and hide/disable
   controls per numeric level — e.g. `app/pages/budget-req-page.php` hard-codes "level 2 = Budget
   Officer can't Add/Edit/Delete" and "level 8 = Budget Head sees Budget Preview". There's no
   declarative role system yet for this fine-grained layer — it's inline `if` checks per page.
   Follow the existing comment style there (name the role, explain the gate) when adding a new one.

Route-level enforcement: `[PermissionMiddleware::class]` in the controller's `#[Map(...)]` attribute
(page routes) and `$accessMiddleware`/`$jwtMiddleware` chained onto Slim routes (API routes). Note:
as of this writing `$accessMiddleware` in `app/api.php` is a pass-through stub (see its comment) —
API routes are JWT-authenticated but not yet permission-gated at the route layer; the enforcement
today is the in-page `CurrentUserLevel()` checks described above. Don't assume the route itself
blocks unauthorized calls.

### Global styles — one stylesheet for every page

The whole app has **one stylesheet**: `_shared/css/nha-fims.css`. PHPMaker loads it on every page
(`src/config.php` → `STYLESHEET_FILES`, after `_shared/css/custom.css`, which holds the theme colour tokens
`--afims-*` and the dark palette). The old `app/fims-css/fims.css` and `_shared/css/fmd.css` were merged into
it and deleted (2026-11-26). The file is organised in numbered sections (see its header comment): fonts →
tokens → global defaults → `u-` utilities → modal sizes → `.nha-*` components → `fims-*` / `app-*` components →
the opt-in `.nha-legacy` form kit → token wiring.

**Rules for a new page or a new UI feature**

- Do **not** create another stylesheet or `<link>` one, and do **not** `<link>` Google Fonts — the fonts are
  imported once at the top of `nha-fims.css`. The only `<link>` a page may have is the one cache-busting line the
  existing pages use, so a CSS change shows without a hard refresh:
  `<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />`
- Wrap the page in `<div id="<x>-root" class="nha-root">` and build it from the shared components:
  `app-page-header` (banner), `nha-filters`, `nha-tbl`, `nha-sc` (KPI cards), `nha-bdg`, `nha-btn-*`,
  `nha-overlay` / `nha-modal`. The class list is in the comment above section 6 of the file.
- Use the **type scale** and **`u-` utilities** instead of hard-coded `font-size` / `font-weight` / `font-family`.
- **REQUIRED: put a class from `nha-fims.css` on the element — don't write the variable in a page rule.** When an
  element needs a font size, weight, line height, letter spacing, case, text colour, alignment, layout (display /
  flex / gap / grid), margin or padding, add the **`u-` class** for it in the markup (or in the HTML the script
  builds). Writing the same thing as a page rule with a variable is not allowed when a class exists:

  | Don't (page `<style>`) | Do (class on the element) |
  |---|---|
  | `#x-root .x-note { font-size: var(--fs-sm); }` | `<p class="u-text-sm">` |
  | `#x-root .x-name { font-weight: var(--fw-semibold); }` | `<div class="u-font-semibold">` |
  | `#x-root .x-hint { font-size: var(--fs-xs); color: var(--afims-text-muted); text-transform: uppercase; letter-spacing: var(--ls-wide); }` | `<span class="u-text-xs u-text-muted u-uppercase u-tracking-wide">` |
  | `#x-root .x-bar { display: flex; align-items: center; gap: 8px; margin-top: 12px; }` | `<div class="u-flex u-items-center u-gap-8 u-mt-12">` |
  | `#x-root .x-box { padding: 10px 14px; }` | `<div class="u-px-14 u-py-10">` |
  | `#x-root .x-card { border: 1px solid var(--afims-border); border-radius: 8px; }` | `<div class="u-border u-rounded-8">` |
  | `#x-root .x-row { border-bottom: 1px dashed var(--afims-border); }` | `<li class="u-border-b u-border-dashed">` |
  | `#x-root .x-toast-wrap { pointer-events: none; }` | `<div class="u-pointer-events-none">` |

  The **variables** (`--fs-*`, `--fw-*`, `--lh-*`, `--ls-*`, `--font-*`, colour tokens) are only for the rules that
  can't be a class on the element:
  - a **state or part** a class can't reach: `:hover`, `:focus`, `::before`, `::placeholder`, `[aria-expanded="true"]`,
    a dark-mode override (`html.afims-dark[data-bs-theme="dark"] …`);
  - markup the page doesn't write: a shared include, PHPMaker output, a third-party widget;
  - a **table cell's font size**: `_shared/js/custom.js` sizes every `td` / `th` from the user's text-size setting,
    so don't put `u-text-*` on a `<td>` / `<th>`. Put it on a `<span>` inside the cell instead;
  - a property with no utility (a background, shadow, an exact width or column template, position; a border colour
    that isn't one of the `u-border-*` colours). Since 2026-12-17 a 1px / 2px border, its style, the usual border
    colours, the corner radius and `pointer-events` are utilities too (`u-border-*`, `u-rounded-*`,
    `u-pointer-events-*`, table below).
    Such a page rule keeps only those properties; the font size, spacing and layout of the same element still go as
    `u-` classes in the markup.
- **REQUIRED: the font family comes from `nha-fims.css` only — a page never sets its own.** The three fonts are
  defined once, as tokens in `nha-fims.css` §2, and the body, the page roots and the titles already get them, so
  most elements need **no `font-family` at all** (it is inherited).
  - Where an element must switch font, use a class: `u-font-body`, `u-font-heading`, `u-font-mono`, or a shared
    component that already has it (`nha-mono`, `nha-code`, `amt-cell` …).
  - In a page `<style>` that truly needs it, write only the token: `font-family: var(--font-body)`,
    `var(--font-heading)` or `var(--font-mono)` (inside `.nha-root` also `var(--font)` / `var(--mono)`).
  - **Never write a font name** — `'IBM Plex Sans', sans-serif`, `"IBM Plex Mono", monospace`, `Arial`,
    `monospace`, `inherit` copies of the body font … — in a page `<style>`, an inline `style="…"`, or a style set
    from JavaScript. Don't `<link>` or `@import` a font from a page either.
  - The only exception is a **print / PDF window** opened with `window.open()` or an `<iframe>`: it is a separate
    document that doesn't load `nha-fims.css`, so its own print CSS may name the fonts.
- **Layout comes from the `u-` layout utilities, not page CSS.** `display`, `flex-direction`, `flex-wrap`,
  `align-items`, `justify-content`, `gap`, simple `grid-template-columns` and `word-break` / `white-space` all have a
  class (table "Utility classes" below): `<div class="u-flex u-items-center u-justify-between u-gap-8">`, not a page
  rule or `style="display:flex;align-items:center;…"`. A page rule is only for what no utility covers (an exact
  column template such as `190px minmax(0, 1fr)`, a `min-width`).
- Colours: use the `--afims-*` tokens (or the `.nha-root` vars such as `--navy`, `--txt`, `--muted`), never a bare
  hex, so dark mode works by itself. Dark-mode overrides use `html.afims-dark[data-bs-theme="dark"] …`.
- **REQUIRED: use `nha-fims.css` before you write a custom style.** Every page must be styled from the classes and
  variables in `_shared/css/nha-fims.css` (plus the `--afims-*` colour tokens from `_shared/css/custom.css`). A page
  `<style>` block, an inline `style="…"` attribute or a style set from JavaScript (`el.style.color = …`) is allowed
  **only after** you have followed these steps in this order:
  1. **Search the stylesheet for a class.** Look in `_shared/css/nha-fims.css` (the class list is in the comment above
     section 6, and the table below covers the common needs) and in the `u-` utilities. If one does the job, use it.
     Combining classes (`nha-btn nha-btn-sm`, `amt-cell u-nowrap`, `u-text-sm u-text-muted u-mt-4`) is the normal way
     to get a variant — a class on the element always comes before a page rule with a variable (rule above).
  2. **If no class fits but other pages could use it, add it to `nha-fims.css`.** Put it in section 6 with a comment
     saying what it is for and its class names, build it from the variables below, and use it from there. Don't
     keep it in the page, even if only one page uses it today.
  3. **Only a rule that is truly specific to this one page goes in the page's own `<style>` block** (for example
     one table's `min-width`, or a column width). Every selector is scoped under the page root id
     (`#bgr-root .my-thing { … }`), and every value comes from a **variable** in the table below: no hard-coded
     px font sizes, font names, hex / `rgb()` colours, radii or shadows. The rule holds only what no `u-` class can
     do (see "put a class on the element" above) — no `font-size`, `font-weight`, `margin`, `padding`, `display`,
     `gap` … that a class on the element could carry.
  4. **Inline styles** are only for a value computed at run time (a bar's `width:${pct}%`) and for showing / hiding
     an element (`display: none`). Anything else is a class.

  When a page does need its own `<style>`, add a short comment above each rule saying why no shared class could do
  it. Code review sends back a page whose `<style>` repeats something `nha-fims.css` already has.

  **Variables a page style must use** (never write the raw value) — for the rules that can't be a class on the
  element; where a `u-` class exists, use the class instead:

  | For | Use | Defined in |
  |---|---|---|
  | Font family | `--font-body`, `--font-heading`, `--font-mono` (inside `.nha-root` also `--font`, `--mono`) | `nha-fims.css` §2 |
  | Font size | `--fs-2xs` `--fs-xs` `--fs-sm` `--fs-base` `--fs-md` `--fs-lg` `--fs-xl` `--fs-2xl` `--fs-3xl` (table below) | `nha-fims.css` §2 |
  | Font weight / line height / letter spacing | `--fw-normal` … `--fw-bold`, `--lh-none` … `--lh-relaxed`, `--ls-tight` … `--ls-wider` | `nha-fims.css` §2 |
  | Text colour | `--txt` (main), `--body` / `--sec` (secondary), `--muted` (disabled), `--navy` (headings) | `.nha-root` (§6) |
  | Surfaces and borders | `--card`, `--surf`, `--surf2`, `--bdr`, `--bdr-lt`, `--navy-lt`, `--navy-bdr` | `.nha-root` (§6) |
  | Status colours (text / soft background) | `--green` `--green-bg` `--green-txt`, `--red` `--red-bg` `--red-txt`, `--amber` `--amber-bg` `--amber-txt`, `--blue-bg` `--blue-txt` (also teal / purple / orange) | `.nha-root` (§6) |
  | Radius / shadow | `--r` (12px), `--rs` (7px), `--rxs` (5px); `--sh-sm`, `--sh-md`, `--sh-hdr` | `.nha-root` (§6) |
  | Page spacing / modal width | `--page-gutter`, `--page-pad-y`, `--page-max-width`; modal widths only through the `u-modal-*` classes | `nha-fims.css` §2 |
  | Any other colour (outside `.nha-root`, charts, sidebar) | `--afims-*`, e.g. `--afims-primary`, `--afims-text-muted`, `--afims-border`, `--afims-chart-1` … `-6` | `_shared/css/custom.css` |

  The `.nha-root` variables only exist inside an element with `class="nha-root"`; outside it, use the `--afims-*`
  token the variable points to. Both switch to the dark palette by themselves, which a raw hex can't do.

  **Before you commit a page, check it:** search the page for `<style`, `style="` and `.style.`, and for `px`, `#` hex
  colours, `rgb(` and font names inside them (`font-family` with anything but a `var(--font-…)` token is always a
  fix: see the font-family rule above). Each hit must be a step-3 or step-4 case above; anything else moves
  to a shared class. A page rule that sets `font-size: var(--fs-…)`, `font-weight`, `margin`, `padding`, `display`
  or `gap` on an element the page writes itself is also a fix: move it to `u-` classes on that element.

  Common needs and the class to use:

  | Need | Use |
  |---|---|
  | Money / amount cell | `<td class="amt-cell u-nowrap">` in a `.nha-tbl` |
  | Empty cell dash | `<span class="nha-text-muted">—</span>` |
  | Empty / failed state | `nha-empty nha-empty-sm` + `nha-empty-title` / `nha-empty-text` ("No data available.") |
  | Secondary line in a cell | `nha-td-sub`, `nha-td-xs`; dates `nha-td-date`; links `nha-tbl-link` |
  | Small coloured tag | `nha-bdg nha-bdg-<colour> nha-bdg-xs` (amber, green, red, blue, teal, purple, orange, gray) |
  | KPI cards | `nha-summary` (4 columns, responsive; `nha-summary-2` / `nha-summary-3` for two / three cards) + `nha-sc`; no coloured stripe → add `nha-sc-plain`; small stats → `nha-kpi-grid` + `nha-kpi-card nha-kpi-static` + `nha-kpi-label` / `nha-kpi-val nha-kpi-val-md` |
  | Bar above a table / footnote under it | `nha-tbl-bar` (`nha-tbl-bar-hint`, `nha-tbl-bar-tools`) / `nha-tbl-note` |
  | Expandable tree table | `nha-tbl nha-tree` with `nha-tree-row`, `nha-tree-group`, `nha-tree-d0`, `nha-tree-total`, `nha-tree-code`, `nha-tree-name` (`style="--d:<depth>"`), `nha-tree-caret [open]`, `nha-tree-sub`, `nha-tree-detail` |
| Parent row with child rows that open and close | chevron `<button class="nha-row-toggle [collapsed]">` (spacer `nha-row-toggle-spacer` on a row without children); the page toggles `.collapsed` and the child rows' `hidden` |
| Column widths that must hold while rows are hidden / shown | `nha-tbl nha-tbl-fixed` (fixed layout, headers and cells wrap); set the widths in the page's `<style>` |
  | Tabs | `nha-tabs` / `nha-tab` + panels `nha-panel` (`.active` shows it) |
  | A row with one action only (e.g. View on Income and Expense Monitoring, COB, RFA / LAA) | a plain `<button class="nha-btn-act view">` with the eye icon and "View" in the cell — no Actions drop-down for a single item |
  | Dropdown menu (e.g. Print ▾) | `nha-tools-menu` + `nha-tools-dropdown` (`.open`; `position: fixed`, place it under the button from JS as `ftla-page.php` does) + `nha-menu-item` (Delete: `nha-menu-danger`, or the older `danger`, red on hover only; a switched-off item: the `disabled` attribute) |
  | A negative amount | the financial statements (Income Statement, Balance Sheet, Trial Balance, GL, Cash Flow, FAR reports …) write it in **( )**, Excel `#,##0.00;(#,##0.00)`; the monitoring pages (Income and Expense Monitoring since 2026-12-15, Fund Utilization, Status of Fund …) with a **minus sign**, red on screen (`u-text-danger`), Excel `#,##0.00;-#,##0.00;"-"` |
  | Green Add / Create button in the page banner | `nha-btn-hdr nha-btn-hdr-green` (a second action: `nha-btn-hdr-blue`) |
| A client-side pager under a table (e.g. Income and Expense Monitoring, Expense Processing) | `nha-pag-wrap` › `nha-pag-info` + `nha-pag-btns` › `nha-pag-btn` (`.active`, `.disabled`); set `hidden` on `nha-pag-btns` when there is one page only (the shared `[hidden]` rule hides it) — not inline-styled buttons |
| Wrapper of an included form / modal (`form/*.php`) | `<div class="nha-root nha-root-embed">` — scopes the `.nha-root` styles without padding or background (not `style="padding:0;background:none"`) |
| Disabled button | the `disabled` attribute — `nha-btn` / `nha-btn-hdr` fade and show a not-allowed cursor |
| Filter bar | `nha-filters` › `nha-filter-row` › `nha-filter-group` (search: `nha-filter-group-search`; buttons: `nha-filter-group-actions`) |
  | A `fims-*` page's filter toolbar panel joined to its table panel (Bank Reconciliation since 2026-12-16; Bank Management, Actual Fund Receipt, Cash Position and Check Disbursement Voucher still write it inline) | `<div class="fims-table-panel fims-panel-top">` (the toolbar) then `<div class="fims-table-panel fims-panel-square">` (the table), not `style="border-radius:…;border-bottom:none;margin-bottom:0"` / `style="border-radius:0"` |
  | Close "×" of a `fims-modal` window that looks like a button (the 28px bordered box of `nha-modal-close`; white-on-navy in dark mode) | `<button type="button" class="fims-modal-close fims-modal-x" aria-label="Close">&times;</button>` (Bank Reconciliation since 2026-12-16). Its size can't come from a font size: `custom.js` sets every `<button>` to `1em` of its parent, so the × shows at 13px here and in `nha-modal-close` alike |
  | % with a small bar | `fims-coverage-bar` › `fims-coverage-fill fims-progress-fill` (`danger` / `warning` / `success`) |

  **Table cells take their font size from the user's text-size setting**: `_shared/js/custom.js` adds `td, th { font-size: calc(1em * var(--td-scale)) !important; }`, so a `style="font-size:…"` on a `<td>` never shows. Don't put a `u-text-*` size class on a `<td>` / `<th>` either — its own `!important` would win and switch off the user's setting for that cell. Size a `<span>` inside the cell instead (found on the Fund Sourcing Dashboard, 2026-12-15). The same script also sets `font-family: "IBM Plex Sans", sans-serif !important` on `body, button, input, select, textarea, td, th`, so a page rule that changes the font family of an input or a cell never shows, and `u-font-body` on them is not needed (found on Bank Reconciliation, 2026-12-16).

  A value computed at run time (a bar's `width:${pct}%`) may stay inline. A **print preview window** opened with
  `window.open()` is a separate document that does not load `nha-fims.css`, so its own print CSS is allowed there.
- Do not copy the `app-page-header` CSS into a page — it is global.
- **Page container**: the page root (`.nha-root`, `.fims-wrap`, or a Bootstrap `.container-fluid`) sitting directly in
  PHPMaker's layout gets the same 20px space on every side from one global rule (tokens `--page-gutter`, `--page-pad-y`,
  `--page-max-width`). Don't give the root its own outer padding / margin, and don't wrap it in another container.

**Fonts** (imported at the top of `nha-fims.css`)

| Role | Font | Token | Utility |
|---|---|---|---|
| Body text, tables, forms, buttons | IBM Plex Sans 400 / 700 | `--font-body` | `u-font-body` |
| Page / section / modal titles, KPI numbers | Barlow Semi Condensed 500 | `--font-heading` | `u-font-heading` |
| Money and code columns | IBM Plex Mono 400 / 600 | `--font-mono` | `u-font-mono` |

IBM Plex Sans is loaded in 400 and 700 only, so `u-font-medium` / `u-font-semibold` render with the nearest loaded
weight. The titles listed in section 9 of the file (`app-page-title`, `nha-hdr-title`, `nha-modal-title`,
`fims-modal-title`, `.modal-title`, `fims-panel-title`, `nha-sc-val`, headings inside `.nha-root`) get the heading
font automatically.

**Recommended font sizes** (the type scale — the page default is `--fs-base`, 13px)

| Token | Utility | Size | Use for |
|---|---|---|---|
| `--fs-2xs` | `u-text-2xs` | 10px | badges, tiny tags, KPI labels |
| `--fs-xs` | `u-text-xs` | 11px | table headers, filter labels, hints |
| `--fs-sm` | `u-text-sm` | 12px | dense table cells, secondary text, small buttons |
| `--fs-base` | `u-text-base` | 13px | **body, table cells, inputs, buttons** |
| `--fs-md` | `u-text-md` | 14px | form controls inside modals, page subtitle, emphasised text |
| `--fs-lg` | `u-text-lg` | 16px | card / panel / section titles |
| `--fs-xl` | `u-text-xl` | 18px | modal titles, `nha-hdr-title` |
| `--fs-2xl` | `u-text-2xl` | 22px | KPI values |
| `--fs-3xl` | `u-text-3xl` | 26px | page title (`app-page-title`) |

The shared components already take their sizes from these tokens (section 9 of the file), so a page built from them
needs no font-size rules. To size an element, put the **utility class** on it (`<span class="u-text-sm">`), not a
page rule. Only a rule that can't be a class (a `::before`, a dark-mode override, a `:hover` the state variants below don't
cover, markup the page doesn't write) writes the variable, `font-size: var(--fs-sm)` — and never `12px`.

**Utility classes** (Tailwind-like, prefixed `u-` so they never clash with Bootstrap's `.fs-*` / `.fw-*` /
`.text-*`; all use `!important`, so a utility on an element always wins)

| Group | Classes |
|---|---|
| Font family | `u-font-body` `u-font-heading` `u-font-mono` — on a `td` / `th`, `u-font-mono` beats the IBM Plex Sans that custom.js forces on every cell (`td, th { font-family … !important }`), so it does change the cell (a page rule never could) |
| Font size | `u-text-2xs` `u-text-xs` `u-text-sm` `u-text-base` `u-text-md` `u-text-lg` `u-text-xl` `u-text-2xl` `u-text-3xl`; the in-between sizes many pages already use (2026-12-17): `u-text-xs-plus` (11.5px, `--fs-xs-plus`) `u-text-sm-plus` (12.5px, `--fs-sm-plus`) |
| Font weight | `u-font-normal` (400) `u-font-medium` (500) `u-font-semibold` (600) `u-font-bold` (700) |
| Style / numbers | `u-italic` `u-not-italic` `u-tabular-nums` (lines up digits in money columns) |
| Line height | `u-leading-none` (1) `u-leading-tight` (1.2) `u-leading-snug` (1.35) `u-leading-normal` (1.5) `u-leading-relaxed` (1.7); in between (2026-12-17), the number = line height × 100: `u-leading-130` `u-leading-140` `u-leading-145` `u-leading-160` |
| Letter spacing | `u-tracking-tight` (−.01em) `u-tracking-normal` (0) `u-tracking-wide` (.04em) `u-tracking-wider` (.08em); in between (2026-12-17), the number = hundredths of an em: `u-tracking-2` `u-tracking-3` `u-tracking-5` `u-tracking-6` |
| Case | `u-uppercase` `u-lowercase` `u-capitalize` `u-normal-case` |
| Alignment | `u-text-left` `u-text-center` `u-text-right` `u-text-justify` `u-text-start` `u-text-end` (2026-12-17) |
| Vertical align (2026-12-17) | `u-align-top` `u-align-middle` `u-align-bottom` `u-align-baseline` `u-align-text-top` `u-align-text-bottom` — a table cell, or an icon / badge next to text |
| Wrapping / word break | `u-truncate` (one line with …) `u-nowrap` `u-break-words` (wrap a long word anywhere) `u-break-all` (`word-break: break-all`) `u-break-keep` `u-break-normal` `u-whitespace-normal` `u-pre-line` (keep the line breaks of typed text) `u-pre-wrap` |
| Colour (dark-aware) | `u-text-heading` `u-text-body` `u-text-muted` `u-text-primary` `u-text-success` `u-text-danger` `u-text-warning` `u-text-white`; (2026-12-17) `u-text-disabled` (light grey: a placeholder, an empty note) `u-text-red` `u-text-green` `u-text-blue` (the vivid `--afims-danger` / `--afims-success` / `--afims-primary` — an amount below zero, a gain; `u-text-danger` / `-success` / `-primary` are the softer reading shades) `u-text-inherit` |
| Display | `u-block` `u-inline-block` `u-inline` `u-flex` `u-inline-flex` `u-grid` `u-inline-grid` `u-contents` `u-hidden` — to show / hide from JS use the `hidden` attribute (it still hides an element with a display utility) |
| Flex direction / wrap / size | `u-flex-row` `u-flex-col` `u-flex-row-reverse` `u-flex-col-reverse`; `u-flex-wrap` `u-flex-nowrap` `u-flex-wrap-reverse`; `u-flex-1` (take the free space, can shrink) `u-flex-auto` `u-flex-none` `u-shrink-0` `u-min-w-0` |
| Align items / self | `u-items-start` `u-items-center` `u-items-end` `u-items-baseline` `u-items-stretch`; `u-self-start` `u-self-center` `u-self-end` `u-self-stretch` |
| Justify content | `u-justify-start` `u-justify-center` `u-justify-end` `u-justify-between` `u-justify-around` `u-justify-evenly`; `u-place-center` (grid: centre both ways) |
| Margin (px) | `u-m-*` (all sides) `u-mt-*` `u-mr-*` `u-mb-*` `u-ml-*` `u-mx-*` (left + right) `u-my-*` (top + bottom), sizes `0` `2` `3` `4` `5` `6` `8` `9` `10` `12` `14` `16` `18` `20` `24` `28` `32` `40` (3 / 5 / 9 / 18 / 28 / 40 added 2026-12-17) — e.g. `u-mt-8`, `u-mb-0`; `u-m-auto` `u-mx-auto` `u-ml-auto` (push to the right of a flex row) `u-mr-auto` `u-mt-auto` |
| Padding (px) | `u-p-*` `u-pt-*` `u-pr-*` `u-pb-*` `u-pl-*` `u-px-*` `u-py-*`, same sizes — e.g. `u-px-12 u-py-6` |
| Gap (px) | `u-gap-0` `u-gap-2` `u-gap-4` `u-gap-6` `u-gap-8` `u-gap-10` `u-gap-12` `u-gap-14` `u-gap-16` `u-gap-20` `u-gap-24`, in between (2026-12-17) `u-gap-3` `u-gap-5` `u-gap-9` `u-gap-18`; columns only `u-gap-x-4/8/12/16/20`, rows only `u-gap-y-4/8/12/16/20` |
| Grid | with `u-grid`: `u-grid-cols-1` … `u-grid-cols-6` (equal columns; 2–6 stack into one column under 640px), `u-grid-fit-160` / `-200` / `-240` / `-300` (as many columns of at least that width as fit — wraps by itself), `u-col-span-2` `u-col-span-3` `u-col-span-full`; (2026-12-17) `u-grid-cols-1fr-auto` (a column that takes the room + one as wide as its content: a field and its button) `u-grid-cols-auto-1fr` (a label and its value) |
| Border (2026-12-17) | 1px solid in the border colour (`--afims-border`, dark-aware): `u-border` (all sides) `u-border-t` `u-border-r` `u-border-b` `u-border-l`; `u-border-2` (2px on the sides that have a line), `u-border-t-2` (a 2px line on top only, 2026-12-17); remove: `u-border-0` `u-border-t-0` `u-border-r-0` `u-border-b-0` `u-border-l-0`; style: `u-border-solid` `u-border-dashed` `u-border-dotted`; colour (only of a line that is there): `u-border-strong` `u-border-primary` `u-border-success` `u-border-warning` `u-border-danger` `u-border-transparent` `u-border-default` `u-border-heading` (the navy of the table headers; both 2026-12-17) — e.g. `u-border-b u-border-dashed`, `u-border-l u-border-2 u-border-primary` |
| Border radius (px, 2026-12-17) | `u-rounded-0` `u-rounded-2` `u-rounded-4` `u-rounded-6` `u-rounded-8` `u-rounded-10` `u-rounded-12` `u-rounded-16` `u-rounded-full` (pill / circle); two corners of one side: `u-rounded-t-0` `u-rounded-r-0` `u-rounded-b-0` `u-rounded-l-0`, `u-rounded-t-8` `u-rounded-b-8` `u-rounded-t-10` `u-rounded-b-10` `u-rounded-t-12` `u-rounded-b-12` — e.g. `u-rounded-12 u-rounded-b-0` (a panel joined to the one below) |
| Pointer events (2026-12-17) | `u-pointer-events-none` (clicks pass through: an overlay, a toast container, a decoration) `u-pointer-events-auto` (turn them back on for a child, e.g. the toast inside the container). Not for disabling a button: use the `disabled` attribute, which also stops the keyboard |
| White space (2026-12-17) | besides `u-nowrap` `u-whitespace-normal` `u-pre-line` `u-pre-wrap` (in *Wrapping* above): `u-pre` (keep every space and line break, never wrap) `u-break-spaces` |
| Box sizing (2026-12-17) | `u-box-border` (width / height include padding and border — an input at 100% width that must not overflow) `u-box-content` |
| Cursor (2026-12-17) | `u-cursor-pointer` `u-cursor-default` `u-cursor-not-allowed` `u-cursor-text` `u-cursor-help` `u-cursor-wait` `u-cursor-progress` `u-cursor-move` `u-cursor-grab` `u-cursor-grabbing`. A disabled button still needs the `disabled` attribute |
| Outline (2026-12-17) | `u-outline-none` (only on an element that shows focus another way — its own `:focus` border / shadow — never on a plain button or link) `u-outline-2` (2px primary ring, e.g. a selected card) `u-outline-offset-2` |
| Opacity (2026-12-17) | `u-opacity-0` `-25` `-50` `-60` `-70` `-75` `-85` `-90` `-100` (the number is the percent) |
| Background (2026-12-17) | dark-aware: `u-bg-surface` (cards) `u-bg-subtle` (a light band, a hovered row) `u-bg-heading` (the navy of the table headers / banners) `u-bg-primary-soft` `u-bg-success-soft` `u-bg-warning-soft` `u-bg-danger-soft`; `u-bg-white` (white in dark mode too: printed paper, a logo box) `u-bg-transparent` `u-bg-none` (also removes a background image) |
| Position (2026-12-17) | `u-static` `u-relative` `u-absolute` `u-fixed` `u-sticky`; `u-inset-0` (fill the positioned parent) `u-top-0` `u-right-0` `u-bottom-0` `u-left-0` `u-top-full` (right under its field: a drop-down); `u-center-y` (top 50% + translateY(−50%): an icon inside an input) `u-center` (both ways) |
| Overflow (2026-12-17) | `u-overflow-auto` `u-overflow-hidden` `u-overflow-visible` `u-overflow-x-auto` (a wide table) `u-overflow-y-auto` (a scrolling list) `u-overflow-x-hidden` |
| Size (2026-12-17) | `u-w-full` `u-w-auto` `u-h-full` `u-h-auto` `u-max-w-full` `u-max-w-none` `u-min-w-full` `u-min-h-0` (lets a flex / grid child scroll inside its parent); width and height together: `u-size-12` `-14` `-16` `-18` `-20` `-24` `-30` `-36` (an icon, a round button, a dot) |
| Z-index (2026-12-17) | `u-z-0` `u-z-1` `u-z-2` `u-z-10` inside a component; the layers over the page: `u-z-dropdown` (`--z-dropdown` 1000) `u-z-modal` (`--z-modal` 9100) `u-z-toast` (`--z-toast` 99999) |
| Shadow (2026-12-17) | `u-shadow-sm` `u-shadow-md` (drop-downs) `u-shadow-lg` `u-shadow-modal` `u-shadow-none` — tokens `--shadow-sm` / `-md` / `-lg` / `-modal`; `u-ring` (the 3px soft primary ring of a focused field — use it as `focus:u-ring`) |
| Transition / transform (2026-12-17) | `u-transition` (colours, border, shadow and opacity over .15s — put it with the `hover:` classes) `u-transition-transform` `u-transition-none`; `u-rotate-90` `u-rotate-180`; `u-animate-spin` (a loading icon) |
| Text decoration (2026-12-17) | `u-underline` `u-no-underline` |
| Tables (2026-12-17) | `u-border-collapse` `u-table-fixed` (the columns keep the widths they are given) |
| Misc (2026-12-17) | `u-resize-y` `u-resize-none` (a textarea) `u-select-none` `u-list-none` `u-appearance-none` `u-visible` `u-invisible` (hidden but keeps its room, unlike `u-hidden`) `u-sr-only` (hidden on screen, still read by a screen reader: the label of an icon-only button) |
| **State variants** (2026-12-17) | Tailwind prefixes `hover:` `focus:` `focus-visible:` `disabled:` on every background, text colour and border colour class, every `u-opacity-*`, `u-shadow-sm` / `-md` / `-lg` / `-none`, `u-ring`, `u-underline` / `u-no-underline` — e.g. `<button class="u-bg-surface hover:u-bg-subtle u-transition focus-visible:u-ring disabled:u-opacity-50">`. In HTML the colon is written as it is; in CSS it is escaped (`.hover\:u-bg-subtle:hover`). A state class beats the plain one |
| **Screen-width variants** (2026-12-17) | desktop-first, like the pages' own media queries: `max-lg:` (900px and narrower) `max-md:` (760px) `max-sm:` (640px), on `u-block` `u-inline-block` `u-inline` `u-flex` `u-inline-flex` `u-grid` `u-hidden`, `u-flex-row` `u-flex-col` `u-flex-wrap` `u-flex-nowrap` `u-flex-1` `u-flex-none`, `u-items-start/center/stretch`, `u-justify-start/center/end/between`, `u-grid-cols-1…4` `u-grid-cols-1fr-auto` `u-col-span-full`, `u-gap-0/4/6/8/10/12/16`, `u-text-left/center/right` `u-whitespace-normal`, `u-w-full` `u-w-auto` `u-max-w-full` `u-min-w-0`, `u-p-` / `u-px-` / `u-py-0/8/12/16`, `u-m-0` `u-mt-0` `u-mb-0` `u-ml-0` `u-ml-auto` `u-mt-8` `u-mt-12` — e.g. `<div class="u-grid u-grid-cols-3 max-md:u-grid-cols-2 max-sm:u-grid-cols-1">`. The narrower screen wins over the wider one; the `hidden` attribute still hides an element with a `max-*:` display class. No `dark:` prefix: the colour classes use the theme tokens, which switch in dark mode by themselves |

Example: `<td class="u-font-mono u-text-right u-tabular-nums">1,250,000.00</td>`,
`<span class="u-text-xs u-uppercase u-tracking-wide u-text-muted">Status</span>`,
`<div class="u-flex u-flex-wrap u-items-center u-justify-between u-gap-8">…</div>` (a toolbar row),
`<div class="u-grid u-grid-cols-2 u-gap-12">…</div>` (two form fields side by side),
`<div class="u-grid u-grid-fit-200 u-gap-12">…</div>` (cards that wrap),
`<button class="u-bg-surface hover:u-bg-subtle u-transition disabled:u-opacity-50">` (a state without a page rule),
`<div class="u-flex max-md:u-flex-col u-gap-12">…</div>` (a row that stacks on a narrow screen).

**Modal sizes** — put one class on the modal's box (`.nha-modal`, `.fims-modal-dialog`, Bootstrap `.modal-dialog`
or a hand-built card), instead of a per-page `max-width` rule. Modal widths are responsive: **laptop / desktop (992px and wider) 70% of the screen, tablet (768–991px) 90%, phone (under 768px) the full width** (tokens `--modal-desktop`, `--modal-tablet`).

| Class | Width / height |
|---|---|
| `u-modal-md` / `u-modal-lg` / `u-modal-xl` / `u-modal-2xl` (and a box with no class) | 70% of the screen on laptop / desktop (all four are the same width now; the names stay so a size can be changed per class later) |
| `u-modal-sm` | 480px on laptop / desktop — for confirm / remarks dialogs |
| `u-modal-full` | 96% of the screen on laptop / desktop |
| `u-modal-w-50` … `u-modal-w-90` (steps of 10) | 50–90% of the screen width on laptop / desktop |
| any of the above | 90% on a tablet, the full width on a phone |
| `u-modal-h-50` … `u-modal-h-90` (steps of 10) | fixed 50–90% of the screen height; the modal body scrolls |

Example: `<div class="nha-modal u-modal-lg u-modal-h-80">…</div>`.

The `u-modal-*` classes are the **only** way a modal gets its size. The old `nha-modal-sm / -md / -lg / -xl / -full`
modifiers were removed (2026-11-26), and no page may set `width` / `max-width` on a modal box in its own `<style>` or
inline. A box with no class is `u-modal-md` wide. To change a modal's size from JavaScript, swap the class
(`box.classList.replace('u-modal-lg', 'u-modal-xl')`), never set `style.maxWidth`.

**Page header** — every page starts with the User Access banner (global, no CSS needed):

```html
<div class="app-page-header">
    <div class="app-page-header-icon"><i class="fas fa-file-invoice"></i></div>
    <div>
        <h1 class="app-page-title">Page Title</h1>
        <p class="app-page-subtitle">One line on what the page is for.</p>
    </div>
    <div class="app-page-header-actions"><!-- Refresh / Add buttons --></div>
</div>
```

**Legacy form kit** — the CAF / CBA form and read-page classes from the old `fmd.css` (`.caf-form-container`,
`.form-section`, `.form-row`, `.rd-*`, `.tl-*`, `.alloc-bar-*` …) are kept but only work inside a
`<div class="nha-legacy">` wrapper, so they can't restyle Bootstrap's `.form-select` / `.form-label` elsewhere. Don't use
them for new work.

### CSS: PHPMaker gives every text input `min-width: 250px`

The generated `css/FIMS.css` has `input[type=text]:not([size]) { min-width: 250px }`, which applies on every page, inside `.nha-root` too. A text input
in a narrow `.nha-filter-group` (the `-sm` / `-md` / `-lg` caps are 150 / 180 / 200px) therefore refuses to shrink and spills out of its group over the next
filter — the Fund Sourcing Dashboard's (since removed) Program box sat on top of Amount Unit. A selector with the same weight as the shared class cannot beat that rule, so
give the page's own filter group an **ID-scoped** override (`#my-root .my-group .nha-filter-input { min-width: 0; }`) and set the group's width on the page
class. Selects are not affected; only `type=text` / `password` without a `size` attribute.

### Sub-folder deployment: never pass an API path that starts with a slash

On dev-bms the app runs under `/fims-nha/`. `_shared/subfolder-prefix.php` (PHP `auto_prepend_file`, only when nginx sets
`FIMS_SUBPATH`) puts the folder in front of every quoted string in the page that starts with `/` and a letter (`'/login'` →
`'/fims-nha/login'`) — except a string right after a `+` (`BASE + '/x'`), because the base (`Config('API.FIMS_URL')`) already has it.
So a request helper that takes the path as an **argument** breaks there: `af_req('GET', '/billings')` became
`…/api/admin-fee/fims-nha/billings` (401). Locally (no sub-folder) it works, so this only shows on dev.

- Join the path inside the helper and pass it without the slash: `fetch(AF_API + '/' + path)`, `af_req('GET', 'billings')`,
  `` af_req('POST', `billings/${id}/decide`) `` — or build the URL in a template literal / after a `+`
  (`` fetch(`${BRV_API}/list?…`) ``).
- Fixed this way 2026-12-14: `admin-fee-page.php`, `admin-fee-rates-page.php`. **Still written the old way** (they will 401 on dev):
  `asset-disposal-page.php` (`adp_get` / `adp_post`), `pcf-page.php` + `form/pcf-form.php` + `readone/pcf-readone.php` (`pcf_api`),
  `special-program-fund-ledger-page.php` (`spf_req`).

### Default dev login

`username/password: superadmin / superadmin123` (seeded by
`_assets/sql/00 - uac/04 - seed_data/01 - superadmin_user.sql`). Passwords are stored
case-folded — the hash is of the **lowercased** password — so don't hand-write a mixed-case bcrypt
seed.

---

## 6. `app/` in depth: two generations of service wiring

`app/` is where almost all hand-written logic lives (pages, services, routes, shared libs) — the
rest of the repo (`controllers/`, `models/`, `views/`, `src/`) is PHPMaker-generated scaffolding
(§4). Within `app/`, know which wiring generation a file belongs to:

**`app/services/` (current convention — use this for new work).** Auto-discovered by `app/api.php`
(§2) — no manual registration needed.

**`app/lib/` (older convention, inherited from a predecessor module).** `app/global.php` and
`app/api.php` manually `include_once`/`require_once` these — the auto-discovery glob does **not**
touch `app/lib/`. Of the 6 files there, 4 are correctly wired (`GlobalService.php` via `api.php`;
`ApiService.php`, `NotificationManager.php`, `UserAccessService.php` via `global.php`) and 2 are
not — see §7.1. If you add a new file to `app/lib/`, it will **not** load automatically; either
wire it by hand in `global.php` or just put it in `app/services/` instead.

Two other bootstrap files: `app/global_script.php` is an opt-in shared HTML/JS partial (`include`d
by individual pages that need it — currently empty, meant for cross-page modals/helpers as they
arise), and `app/preloader.php` is the full-page loading-overlay markup/JS, included globally from
`_shared/foot.php`.

---

## 7. Known issues in `app/` (verified against a running instance, 2026-11-09)

These were found by reading every file under `app/` and live-testing suspicious wiring against the
Docker stack — not just static inspection. Fix-worthiness roughly in priority order.

### 7.1 `DepartmentManagementService` / `PositionManagementService` are never loaded
**Confirmed via `curl` against the running stack:**
```
POST http://localhost:8090/api/department-management/departments
→ {"error":{"type":"Error","description":"...Class \"PHPMaker2024\\FIMS\\Service\\DepartmentManagementService\" not found"}}

POST http://localhost:8090/api/position-management/categories
→ {"error":{"type":"Error","description":"...Class \"PHPMaker2024\\FIMS\\Service\\PositionManagementService\" not found"}}
```
**Effect:** Add/Edit Department on `department-management.php`, and Add Category/Position on
`position-management.php`, are all currently broken (the fatal above, surfaced to the user as a
generic failure toast). **Fix:** add to `app/global.php`, next to the three lines that already work:
```php
include_once(dirname(__DIR__, 1) . "/app/lib/DepartmentManagementService.php");
include_once(dirname(__DIR__, 1) . "/app/lib/PositionManagementService.php");
```
Not applied yet — flagging for a decision before touching live behavior.

### 7.2 ~~Two pages link a stylesheet path that doesn't exist~~ — fixed
`app/pages/cob-page.php` and `app/pages/budget-revision-page.php` used to link `href="/css/nha-fims.css"`,
which doesn't exist (the real file is `_shared/css/nha-fims.css`), so both rendered without the shared NHA
theme. Both now link `GetUrl('_shared/css/nha-fims.css')` like every other custom page — `cob-page.php` was
rewritten (see `system_docs/modules/COB-MONITORING.md`) and `budget-revision-page.php` was already corrected.

### 7.3 ~~`app/pages/form/budget-allocation-form.php` targets a different, non-existent API~~ — fixed
**Resolved** as part of building out the Memo Request module (2026-11-10/12, see §8.2). The file now
declares `namespace PHPMaker2024\FIMS;` and calls `Config('API.FIMS_URL')`, with a comment at the top
explaining why the namespace line is required (an include from `views/BudgetAllocationForm.php`
doesn't inherit that file's namespace). No longer targets `FMD`/`API.FMD_URL`.

### 7.4 `app/routes/crud.php` + `app/services/crudServices.php` are dead code pointing at a schema that doesn't exist
Both declare the leftover template namespace `PHPMaker2024\FMD` / `PHPMaker2024\FMD\Service`.
`CRUDServices` hardcodes `$table = 'shared.programs'` — but **no `shared` schema exists anywhere in
this repo** (only `uac` and `fims`). Grepped all of `app/pages/**` for any call to `/crud/...` —
**zero matches**. Live (auto-discovered) but uncalled; if invoked it would SQL-error on the missing
schema, not the class-not-found error from §7.1. Treat as dead code — delete it or repoint it at a
real `fims` table if the generic-CRUD idea is still wanted. Don't copy its namespace into new
service/route files — use `PHPMaker2024\FIMS`.

### 7.5 ~~`memo-req-page.php` is registered but empty~~ — built out; `AirModule` leftovers remain
**No longer empty.** `app/pages/memo-req-page.php` was built out 2026-11-10/12 into the full Memo
Request list — see §8.2. The `AirModule` leftovers below are still accurate:

`app/pages/air-module.php` (the other former empty stub) is gone: the module was built out as the
**Inspection and Acceptance Report (IAR)** module — see §8.4 — in `app/pages/iar-module.php`, served
by the PHPMaker page **`IarModule`** (`controllers/IarModuleController.php`, `models/IarModule.php`,
`views/IarModule.php`, menu item `mi_IARModule`). The original `AirModule` controller/model/view
(`*AirModule*`) are still in the tree from the earlier scaffold; `views/AirModule.php` was repointed at
`iar-module.php`, but nothing in the menu uses them any more — safe to remove once the `.pmp` project
no longer generates them.

> If you're fixing any of the above: §7.1 and §7.2 are independent, low-risk, verified fixes. §7.4
> is a safe delete (confirmed zero callers). §7.3 and §7.5's original issues are now resolved (see
> their updated text above) — only §7.5's `AirModule` leftover cleanup remains open. None of these,
> besides §7.3/§7.5 resolving themselves via the Memo Request build-out, have been applied — this
> guide only reports what's there.

---

## 8. Feature reference

There's no formal module/folder split yet (see §1), so "module" here means a logical grouping of
pages that work together. Most `app/services/` + `app/routes/` pairs follow one uniform REST shape
(all reached with an `/api` prefix externally, e.g. `/vendors/all` → `GET /api/vendors/all`):

```
GET    /{feature}/all          — unpaginated, for dropdowns
GET    /{feature}/list         — paginated (page, limit) + filters, usually returns a `summary` block too
GET    /{feature}/read/{id}    — one record
POST   /{feature}/add          — create
PUT    /{feature}/update/{id}  — update
DELETE /{feature}/delete/{id}  — delete (often blocked if referenced elsewhere — soft-delete via status toggle instead)
```
Deviations are called out per-feature below.

### 8.1 User Access & Administration (`uac` schema)
| Feature | Files | Purpose |
|---|---|---|
| Login / session | `app/pages/login.php`, `views/Login.php`, `models/Login.php`, `_shared/auth.php` | Standalone page (not wrapped by the shared header/footer); redirects to `$_SESSION['nha_home_url']` (default `/MainDashboard`) if already logged in. Also reads `_shared/system.php` for a legacy "subsystem" dropdown (see §13) |
| `MainDashboard` | `app/pages/main-dashboard.php` | User/system/user-level counts + a 6-month user-growth chart, queried directly against `uac.users`/`systems`/`user_levels` |
| `UserAccess` | `app/pages/user-access.php` (88KB — largest page in `app/`) + `app/routes/user-access.php` + `app/lib/UserAccessService.php` | User/role CRUD, permission-matrix editing, user-level assignment — fully documented in `app/routes/README.md` |
| `UserManagement`, `Users`, `UserLevels`, `UserLevelPermissions`, `UserLevelAssignments` | generated CRUD (Pattern A) | Underlying tables behind `UserAccess`'s UI |
| `DepartmentManagement` | `app/pages/department-management.php` + `app/routes/department-management.php` + `app/lib/DepartmentManagementService.php` | **Broken — see §7.1.** Department master data, hierarchy (cycle-checked on update). KPI cards: total/active departments, budget-unit count, top-level dept count |
| `PositionManagement` | `app/pages/position-management.php` + `app/routes/position-management.php` + `app/lib/PositionManagementService.php` | **Broken — see §7.1.** Position categories + positions + `PlantillaItems`. KPIs: total/active/inactive positions, category count |
| `Departments`, `Positions`, `PositionCategories`, `PlantillaItems`, `Offices`, `UserOffices` | generated CRUD | Supporting master tables |
| `SecurityManagement` | `app/pages/security-management.php` | Read-only consolidated dashboard (users/departments/positions/user-levels breakdowns + links into the pages above) — no CRUD of its own, no dedicated route/service |
| `SignatoryManagement` | custom page | Signatory assignment for approvals/printed forms |
| `Systems`, `SystemsMaster`, `DepartmentSystems`, `ApiSystems`, `ApiResources`, `ApiLogs` | generated CRUD | System/module registry + API inventory (scaffolding for a future multi-system model — currently only one system, `FIMS`, is registered) |
| `AuditLogs`, `AggregatedAuditLogsList/Grid/View` | generated CRUD + custom aggregation page | Audit trail, with a rollup view |
| `ChangePassword`, `ResetPassword` | custom pages | Self-service password management |
| `WorkflowManager` | custom page + `_shared/workflow-manager/` | Approval workflow definitions (engine is shared infra, see §9) |
| `DocumentTypeManager`, `DocumentTypeEditor`, `DocumentAssetTypes`, `DocumentHeaderAssets`, `DocumentHeaderSlots` | custom pages + generated CRUD | Document/report header & type configuration |
| `FileManager`, `PageEditor` | custom pages | S3-backed file browser; ONLYOFFICE embedded editor |
| `IdGenerator` (`IDGenerator`) | custom page | Document/voucher ID-format configuration |
| `PsgcMap`, `Psgc` | custom page + generated CRUD | Philippine Standard Geographic Code reference + map UI |
| `EventPlayground`, `BullMqManager` | custom pages | Real-time event tester; background job queue inspector |
| `AiAssistant` | custom page | AI-assisted helper panel |
| `PermissionModuleCaptions` | custom page/table | Lets you rename a module/page row's display caption in the permission matrix without touching the generated `$USER_LEVEL_TABLES` registry |

### 8.2 Budgeting & Planning (`fims` schema)
The furthest-along business workflow in the repo — a Budget Request → Revision → Allocation cycle.

| Feature | Files | Backing table(s) | Purpose |
|---|---|---|---|
| Budget Request | `app/pages/budget-req-page.php` + `form/budget-req-form.php` + `form/budget-processing-form.php` + `readone/budget-req-readone.php` + `readone/budget-preview-readone.php` + `BudgetReqService.php` + `app/routes/budget_req.php` | `fims.budget_req`, `budget_req_program`, `budget_req_project`, `budget_line_items` + reference tables | The richest service in `app/` — not flat CRUD. One request (per fiscal year) holds nested Program → Project → COA-line-item blocks. `/budget_req/add` adds one Program-block (auto-creates the request header if absent); `/budget_req/program/update/{id}` replaces one Program-block. State machine: `submit-for-review` → `endorse` → `approve`/`return`, moving status `Draft → For Review → Endorsed → Approved`/`Returned`. `budget-processing-form.php` is the "Endorse" modal (Type of Fund + Component required per line, Suggested Amount optional). Role-gated: level 2 = Budget Officer (no Add/Edit/Delete), level 8 = Budget Head (no Add; sees Budget Preview) — the **only** page in `app/` with inline per-level UI gating |
| Budget Proposal | `app/pages/budget-prop-page.php` (+ the shared `form/budget-req-form.php` helpers, `form/budget-processing-form.php`, `readone/budget-preview-readone.php`) + `BudgetReqService.php` + `app/routes/fmd_budget_req.php` | `fims.budget_req` (+ its program / project / line-item tables) | The Financial Management Department's list of every Regional / District office's request: Submission Ref No., Region / Originating Unit, Submitted Date (`budget_req.submitted_at`), Amount, Status. Fetched from `GET /fmd/budget_req/list`, which fixes the scope server-side (every Regional / District office, for any logged-in user — no longer FMD only) — the page sends no RC parameters |
| Budget Revision | `app/pages/budget-revision-page.php` + `form/budget-rev-form.php` + `form/budget-rev-review.php` + `BudgetRevisionService.php` + `app/routes/budget_revision.php` | `fims.budget_req`, `budget_revision` | Revises an existing approved request; the Add/Edit form has Revision / Realignment / Supplemental tabs (a Realignment moves funds to a To budget line; a Supplemental request adds a NEW SARO-funded project — its project, budget lines and ledger rows are only created when it is approved, with a generated project code and the amount going to the COB's Amendment column) and the table's Type column shows `budget_revision.request_type`; `budget-rev-review.php` is the approve/reject reviewer modal (`PUT /budget_revision/review/{id}`) |
| Memo Request (CBA / RFA / LAA) | `app/pages/memo-req-page.php` (list, tabbed CBA/RFA/LAA) + `form/budget-allocation-form.php` (the Add/Edit form, opened as a modal, `window.cbaModal`) + `readone/memo-process-readone.php` (FMD's Approve/Return review screen) + `BudgetAllocationService.php` + `app/routes/budget_allocation.php` | `fims.budget_allocation`, `fims.budget_line_item_earmark` (+ `budget_line_items` it reserves against) | Built out 2026-11-10/12 (§7.3/§7.5's old issues are resolved by this — see there). One table, one `allocation_type` column drives three document types: **CBA** (Certificate of Budget Allocation, the root reservation against a budget line item — no Program/Sub-Program/Project fields in the form), **RFA** (Request for Fund Allotment, draws down a parent CBA, used under ₱50M) and **LAA** (Letter of Advice of Allotment, same conversion as RFA, ₱50M and up) — both require picking a Parent CBA (`GET /budget_allocation/all?allocation_type=CBA&status=Approved`). FMD review chain (`PATCH /budget_allocation/process/{id}`): `For Review` (Budget Officer) → `For Division Chief` (Division Chief) → `For Division Manager` → `For Department Manager` → `Approved`, or returned one step back; only FMD users (rc_code `35-074-0000000-032`) holding the current step's user level may act — everyone else gets a read-only "Process" action hidden and sees only their own office's requests (server-decided, not client-sent). On final Approval the request gets a server-generated `allocation_number` (template varies by type — `CBA 2026-42-86-01` / `2642-87-01` / `LAA 2026-42-01`, see `app/routes/README.md`) and an `active` row is inserted/converted in `budget_line_item_earmark` (see `system_docs/ERD/README.md` §2.1). An Approved RFA also soft-links (`budget_allocation.dv_id`, no FK) to the one Disbursement Voucher it's currently drawn into — LAA isn't wired into the DV module yet. Supporting Documents upload via `file_upload.php` (§8.5-adjacent, see `app/routes/README.md`) |
| Corporate Operating Budget (COB) — Monitoring menu | `app/pages/cob-page.php` + `readone/cob-readone.php` (the View modal, `window.cobModal`) + `CobService.php` + `app/routes/cob.php`; the PDF / Excel reports are a page of their own (**Reports → COB**): `app/pages/cob-report.php` + `readone/cob-report-preview-readone.php` (Report Preview, `window.cobReportPreview`) + `CobReportService.php` + `XlsxWriter.php` | `fims.budget_req` and what hangs off it: `budget_req_program`, `budget_req_project`, `budget_line_items`, `budget_req_project_attachment`, plus `budget_line_item_earmark` / `budget_allocation` for what CBAs / RFAs / LAAs drew | Read-only monitoring of **Approved** budget requests only, in the columns of the Corporate Operating Budget Monitoring sheet (Approved Amount, Revision / Realignment, Revised Amount, CBA Requested, Available for Earmarking, RFA Approved, LAA Issued, Remaining Balance; Approved Amount = `budget_line_items.suggested_amount`). See `system_docs/modules/COB-MONITORING.md` |
| Fiscal Year | `FiscalYearService.php` + `app/routes/fiscal_year.php` | `fims.fiscal_year` (reads `budget_req`) | Read key is `{fiscal_yr}`, not `{id}`. Create/delete only, no update route. No dedicated page — feeds dropdowns on the budget pages |
| Expense Class | `ExpenseClassService.php` + `app/routes/expense_class.php` | `fims.expense_class` | Standard CRUD shape. No dedicated page — dropdown source |
| Component Type | `ComponentTypeService.php` + `app/routes/component_type.php` | `fims.component_type` | Standard CRUD shape. Used by the Budget Processing line-item form |
| Type of Fund | `TypeOfFundService.php` + `app/routes/type_of_fund.php` | `fims.type_of_fund` | Standard CRUD shape. Used by the Budget Processing line-item form |

### 8.3 Reference / Master Data
| Feature | Files | Backing table(s) | Purpose |
|---|---|---|---|
| Program (with its Sub-Programs) | `app/pages/program-page.php` + `form/program-form.php` + `form/sub-program-form.php` + `ProgramService.php` + `app/routes/program.php` | `fims.program`, `sub_program`, `project` | One tree-table page in the shape of the SARO register: a program row expands into its sub-programs; the "+" in the Program Code header adds a program, the "+" on a program row opens the Add Sub-Program form with that program picked (the page drives that form with its `spf_*` functions, so it has no "Add Program" button). Keyed by `{code}`. `GET /program/next-code` previews a server-generated code (`GlobalService::generateProgramCode()`). `GET /program/list?with_sub_programs=1` adds `sub_programs[]` and `sub_program_count` to each program and lets the search match a sub-program's code / name; without the flag (and on `/program/all`) the rows are as before. `DELETE /program/delete/{code}` is refused while the program has sub-programs (`sub_program.program_code` references it, no cascade), projects, or anything else that references it (budget requests, …) — with a message saying what, never the raw foreign-key error (`GlobalService::referencesTo()` reads the database's own foreign keys); the page shows no Delete button for a row that has sub-programs |
| Sub-Program (own page) | `app/pages/sub-program-page.php` + `form/sub-program-form.php` + `SubProgramService.php` + `app/routes/sub_program.php` | `fims.program`, `sub_program` | Keyed by `{code}`. `POST /sub_program/add-with-items` batch-creates multiple sub-programs under one program in one call. `DELETE /sub_program/delete/{code}` is refused while projects, budget requests or memo requests still use the sub-program, with a message naming them (same helper). The same form is also used by the Programs page (above); the form file is markup and styling only, each page carries its own behaviour for it |
| Project | `app/pages/project-page.php` + `form/project-form.php` + `ProjectService.php` + `app/routes/project.php` | `fims.program`, `project`, `sub_program` | Keyed by `{code}`. Service also exposes an internal (unrouted) `findOrCreateByName()` helper used by the budget-request add/update flow |
| Chart of Accounts | `app/pages/chart-of-accounts-page.php` + `form/chart-of-accounts-form.php` + `ChartOfAccountsService.php` + `app/routes/chart_of_accounts.php` | `fims.chart_of_accounts` | Hierarchical (parent/child), server-generated `ACC00001…` ids, soft-deletes via status toggle when referenced by PO items. Fully documented in `app/routes/README.md` |
| Responsibility Center | `app/pages/responsibility-center-page.php` + `form/responsibility-center-form.php` + `ResponsibilityCenterService.php` + `app/routes/responsibility_center.php` | `fims.responsibility_code` | Hierarchical, server-generated `RC-000…` ids. Fully documented in `app/routes/README.md` |

### 8.4 Procurement
| Feature | Files | Backing table(s) | Purpose |
|---|---|---|---|
| Purchase Order | `app/pages/po/page.php` (list) + `po/form.php` (add/edit modal, included by `page.php` — not its own route) + `po/readone.php` (detail, separate PHPMaker page `PurchaseOrderReadone`) + `PurchaseOrderService.php` + `app/routes/purchase-order.php` | `fims.purchase_orders`, `purchase_order_items` | Header comments say this was **ported from a `GLOBAL/` predecessor module and trimmed** to fit the `fims` schema (no PR linkage, no allocation/workflow engine, no payment workflow). Status machine `DRAFT → SUBMITTED → APPROVED/REJECTED → CANCELLED`; generates `PO-YYYY-MM-NNNN` numbers. Fully documented in `app/routes/README.md` |
| Vendors | `app/pages/vendors-page.php` + `form/vendor-form.php` + `VendorService.php` + `app/routes/vendor.php` | `fims.vendors`, `vendor_types` | Standard CRUD shape. Fully documented in `app/routes/README.md`. **Styles (2026-12-16):** the KPI cards are `nha-sc-plain` (no coloured left border); the row Actions menu is the shared `nha-tools-menu` kit of nha-fims.css (dark through `nha-tools-dark` on `#vnd-root`), so the page no longer carries its own copy. The GL / Sub-Ledger pickers of the Add / Edit form and the Link SL modal share page classes (`vnd-pick`, `vnd-dd` + `vnd-dd-item` / `-code` / `-title` / `-empty`, `vnd-picked`, `vnd-off` for the locked step 2, `vnd-note-bad`, `vnd-new-sl`, `vnd-create-sl`) instead of inline styles; the script shows and hides the lists, "Selected" boxes, notes and error banners with the `hidden` attribute (`#vnd-root [hidden]`), not `style.display`. The toast is `vnd-toast-*`; font sizes / weights / family in both files use the `--fs-*` / `--fw-*` / `--font-body` tokens. No visible change apart from the cards. |
| Inspection and Acceptance Report (IAR) | `app/pages/iar-module.php` (list) + `form/dr-module-form.php` (add/edit modal **and** the read-only "Actual Delivery" view modal, both included by the list page) + `PoDrService.php` + `app/routes/po_dr.php`; PHPMaker page `IarModule` | `fims.inspection_acceptance_report` (`01 - table/25 - fims_inspection_acceptance_report.sql`) | Records what was delivered against a PO: **1 PO → 1 IAR → many delivery receipts (DR)**, all in **one table** — the DRs are the `line_transaction` JSONB of the PO's IAR row. The PO is picked from the Budget Allocation (an RFA's PO number). Pattern B with a PHPMaker page shell. See the notes below the table |
| Property Records | `app/pages/property-record-page.php` + `PropertyRecordService.php` + `app/routes/property_record.php`; PHPMaker page `PropertyRecordPage` | `fims.property_records` (`01 - table/34`) + the Property Inventory System (PIS) API | The user **searches a PO number in PIS, selects PAR items and saves them** — one row per PO, the saved items as JSONB. The list shows the register of the saved items (never read from PIS); **Add from PIS** opens the search window. See the notes below |
| Asset Disposal | `app/pages/asset-disposal-page.php` + `form/asset-disposal-form.php` (the *Disposed Asset* pro-forma of Fixed Assets / Investment Property) + `AssetDisposalService.php` + `app/routes/asset_disposal.php`; PHPMaker page `AssetDisposalPage` | **no table of its own** — the dropped items stay in `fims.property_records.line_transaction` (see §8.16) + the PIS API | The items the PIS dropped (status 5-8) → Transfer → Manual JEV → posted JEV → Disposed Assets. Section 8.16 |

**IAR module notes** (`PoDrService.php` header comment is the quick reference):

- **Addressing.** A PO is addressed by its `po_number` passed as `?po_number=…` (numbers may contain `/`
  or `-`), not by an id. Routes (all `->add($jwtMiddleware)`): `GET /po-dr/list`, `GET /po-dr/pos`
  (PO picker), `GET /po-dr/accounts` (Account Code picker; `?all=1` skips the ten-account limit, `?infra=1&cat=` = the CIP / WIP accounts of the Infrastructure tab, see below), `GET /po-dr/filter-options` (the list's Requesting Office/Dept and Supplier dropdowns), `GET /po-dr/read`, `GET /po-dr/proforma`,
  `POST /po-dr/proforma-submit` (the Pro-forma's Submit), `POST /po-dr/add`, `PUT /po-dr/update`, `DELETE /po-dr/delete`.
- **Budget allocation lines.** `fims.budget_allocation.line_transaction` was dropped (alter 48): the RFA's lines live on its project blocks
  (`fims.budget_allocation_project.line_transaction`, one row per block). `PoDrService::allocationLinesSql()` reads whichever layout the database has
  — never reference `a.line_transaction` directly. A PO whose RFA is linked to an **active Disbursement Voucher** (`budget_allocation.dv_id`, DV not
  CANCELLED / REJECTED) is left out of the PO picker and `create()` refuses it (`PoDrService::dvOf()`).
- **One table, delivery receipts in JSONB.** `inspection_acceptance_report` has one row per PO: `po_number` (unique),
  the user-entered `iar_number` (required, unique, editable), the Sales Invoice # / date (once per PO) and
  `line_transaction` (JSONB **array**, one element per delivery receipt — the same idea as
  `budget_allocation.line_transaction`):
  `[{dr_number, delivery_date, total_amount, lines:[{account_code, amount}], items?:[{description,
  serial_no, amount, property_no}]}]`. `items` (any number of items, **one line each**) is present only when
  a row of 50,000 or more on a property / equipment account was entered (see "Items are per account row" below). There are no separate DR / entry tables and no FK: deleting the PO's row deletes its DRs.
  A DR is identified inside its PO by its `dr_number` (unique within the PO); a serial number is unique across all
  items of all DRs. Both are checked in PHP (`PoDrService::drError()`) — JSONB array elements can't carry a DB unique key — and the
  row is locked (`FOR UPDATE`) while a DR is added / edited.
- **One DR per save.** Payload: `{po_number, iar_number, si_number?, si_date?, dr:{dr_ref? (edit: the dr_number the DR had
  when loaded), dr_number, delivery_date, entries:[{account_code, amount}], items?:[{description?, serial_no?,
  amount?, property_no?}]}}`. **Add** appends the DR to the PO's `line_transaction` (creating the IAR row if the
  PO has none; if it has one, the IAR number sent must match it — the form pre-fills it when the PO is picked).
  The account titles are looked up in the chart of accounts and stored with the rows. There is no per-DR delete yet (only Delete PO).
- **Edit is limited.** The edit modal (with a DR picker for POs with several DRs) can change only the **Sales Invoice # / date** and the chosen DR's
  items' **description, serial no. and property no.** Everything else is locked (IAR number, DR number / date, PO, account rows, items' amounts and
  categories; no Add row / Add item / remove). `PoDrService::update()` enforces this: a different `po_number` is refused (`The PO number cannot be
  changed`); the IAR number, DR number / date, entries, amounts and categories sent are ignored (the stored ones are kept); the items are matched by
  position (a different count is refused), the description is required, and serial numbers stay unique — so an edit can never change the PO balance.
- **Pre-fill from the Budget Allocation.** Picking a PO on a new DR pre-fills the account rows from the RFA's
  `line_transaction` (`account_code` + `requested_amount`; `GET /po-dr/pos` returns them as `lines`). The rows are
  filled in order until the PO's available balance is used up, and the user can change the accounts and amounts.
  Only a new DR whose rows are still untouched is pre-filled — an edit never is.
- **Business rules (server-enforced in `PoDrService::clean()`).** DR number + delivery date required;
  at least one account row; each row has an account code that exists in `fims.chart_of_accounts` and an
  **amount** > 0. There is **no debit/credit to balance** — the user only enters account codes and amounts;
  the validation is the PO balance (next bullet). The DR **Amount** (`total_amount`) is the sum of the
  row amounts, computed server-side. **Items are per account row**: every account row of **50,000 or more on a property / equipment account** (`ITEM_MIN_AMOUNT` + `PRIORITY_ACCOUNTS` in the service via `PoDrService::needsItems()`,
  `AMP_ITEM_MIN_AMOUNT` + `AMP_ITEM_ACCOUNTS` in the form; the accounts are 1-06-05-020 / -030 / -070 / -080 / -110 / -130 / -990, 1-06-06-010, 1-06-07-010 and 1-06-99-990, or a sub-ledger of one) needs items;
  rows below 50,000 **and rows on any other account (whatever the amount) have none and are not validated**. The form creates one item per qualifying row (amount pre-filled, **description
  required**); every item has a **category** (one of the qualifying accounts, stored as `account_code` on the item), and amounts / categories are
  editable, items can be added or removed — so one account amount can be split into several items. The items **of each account must add up to that
  account's amount** (checked in the form and in `PoDrService::clean()`; items sent without categories are only compared in total). A serial number is
  unique across all items of all DRs; a DR number is unique within its PO.
- **PO balance limit.** A DR's total may not exceed the PO's **available balance** = PO amount − the totals of
  the PO's *other* DRs (the DR being edited isn't counted against itself). Enforced in
  `PoDrService::drError()` on add and update; the form shows the **Balance (after this DR)** field next to
  PO Amount and disables Save with an "Exceeds PO balance" pill when the total (shown under the Amount column) is over it. A PO that is no longer
  an RFA PO (legacy data) has no limit. `GET /po-dr/pos` returns `dr_total` (already delivered) for the picker and
  **leaves out POs with no balance left** (`po_amount - dr_total <= 0`), so a fully delivered PO can't be picked for a new DR;
  an existing IAR of such a PO stays in the list and can still be viewed and edited.
- **Account Code picker** (`GET /po-dr/accounts`): with nothing typed it offers **only the ten property accounts** (`PoDrService::PRIORITY_ACCOUNTS`:
  `1-06-05-020 … 1-06-99-990`, and their sub-ledgers); once the user types, the **whole chart of accounts** is searched (active, `posting_allowed`; by code
  or title, 30 hits, the property accounts first). An SL is a child row of its GL account (`parent_account_id`, e.g. `5-02-03-010-01`); a GL account that has
  postable SLs is not offered itself. Only the code is stored; the form shows "code - title". A new SL's `account_id` is generated as MAX(digits)+1.
- **PO comes from the Budget Allocation.** The PO Number field is a search-and-pick combobox
  (`GET /po-dr/pos?search=`), not free text. It lists the `po_number` of `fims.budget_allocation` rows with
  `allocation_type = 'RFA'` (one per PO number, PO number + PO date shown). **A PO that already has an IAR row is not offered** (nor one with an active DV or no balance left):
  further delivery receipts are added from that row's **Actions → Add Deliveries** (shown while the balance is above 0 and the delivery is not accepted; opens the form with the PO and IAR number locked and the
  RFA lines pre-filled — `GET /po-dr/read` returns `lines` for this — then the same `POST /po-dr/add` appends the DR).
  **Actions → Delivery Acceptance** (`POST /po-dr/accept-delivery {po_number, subject_to, inspection_notes?}`, `PoDrService::acceptDelivery()`): the button is offered **only when the pro-forma JEV of
  every delivery receipt has been submitted** (each DR has a `jev_id`; the server enforces it and lists the DRs still missing). It opens a form with **Date** (backend, read-only),
  **Subject to ICS/PAR** (required, typed → `subject_to`) and **Inspection Notes** (optional → `inspection_notes`); **Inspected By** is not on the form — the server stores the logged-in user
  (`delivery_accepted_by`) and the name is read live from `uac.users` as `inspected_by`. Saving sets **`delivery_accepted = TRUE`** (+ `delivery_accepted_at`) on the IAR row — one-way, independent of the PO balance;
  other modules can key off the flag. Clicking Delivery Acceptance on an accepted row shows Date, Inspected By, Subjected To and Inspection Notes read-only. An accepted PO shows an **Accepted** pill,
  loses Add Deliveries and Edit, and `create()`, `update()` and `delete()` refuse it (View and Pro-forma still work).
  **GSD is notified**: after the acceptance is saved, `PoDrService::notifyGsd()` calls `NotificationService::toRc('010', …)` (`GSD_RC`, General Services Department) — one notification per active user of RC 010,
  "**Delivery Acceptance**: PO …" (the wording is "Delivery Acceptance", not "Delivery accepted") with the IAR no., Subject to and notes, **linking to `Voucher?po=<po_number>` — the DV page, not the IAR module**.
  `voucher.php` reads `?po=` (`VL_PO`, then clears it from the URL) and calls `vf_openForPo()` (`voucher/form.php`): it opens the new-DV modal and picks the approved RFA carrying that PO, so the PO Number, the
  **Vendor (Supplier / Contractor)**, Dept/Project, amount and particulars fill in exactly as when the RFA is picked by hand (a payroll month is still chosen in the same Vendor dropdown; the field is optional). When no
  approved, DV-free RFA holds that PO the modal opens with an explanation instead. The notification's `event_key` is `delivery_accepted:<po>:iar<iarId>` (per IAR, so a later delivery of the same PO is not deduplicated; earlier text said `<po>:<user_id>`) — the previous key: `delivery_accepted:<po>:<user_id>`, so it is never sent twice; the accepting user is skipped; a failure is only
  logged and never undoes the acceptance. The GSD sample account is seeded by `00 - uac/04 - seed_data/07 - gsd_role.sql` (user level **17 GSD Officer**, pages: Voucher, IAR module, Property Records, dashboard,
  notifications) and `01 - fims/04 - seed_data/26 - gsd_user.sql` (user **`gsd.officer`**, RC 010, password `password123` — change it on a real server). Add more GSD users with RC 010 and they are notified too. Columns: `25 - fims_inspection_acceptance_report.sql` (idempotent `ADD COLUMN IF NOT EXISTS`;
  re-run it on an existing DB). Picking a PO fills the read-only
  Requesting Office/Dept (`responsibility_code.rc_name` of `requesting_rc_id`), Vendor (`vendors.vendor_name`),
  PO Date and PO Amount. **PO Amount = sum of `requested_amount` over `line_transaction`**.
  `PoDrService::create()` (and `update()` when the PO number changes) rejects a PO that isn't an RFA PO.
  **PO Date is the RFA's `created_at` date** — `budget_allocation` has no PO-date column; change the
  `po_date` expression in `PoDrService::poSource()` if one is added. There is still no DB FK to the PO.
- **List page** columns: `# | IAR Number | PO Number | PO Date | Requesting Office/Dept | Vendor | Sales Invoice # |
  PO Amount | Total DR Amount | Balance | Actions`. **Balance = PO Amount − Total DR Amount** (red when
  over-delivered, green at 0; "—" for a legacy PO that no longer matches an RFA). Actions: **View** (every
  DR with its account entries, amount and item details), **Pro-forma**, Edit (no Delete button — a PO's IAR can no longer be deleted from the page; `DELETE /po-dr/delete` still exists in the API).
- **Pro-forma JEV** (`GET /po-dr/proforma`, returns `po_number`, `iar_number` and one entry per DR): one tab per delivery receipt. The header shows
  the **IAR Number**, the **Delivery Receipt No.** and the DR's **Total Amount**. The list has three columns — `Account Code - Account Name`,
  `Debit`, `Credit` — and is built from the DR's stored `lines`: each line is a **debit**, and the DR total is **credited to `2-01-01-010`**
  (Accounts Payable) — the **vendor's own AP sub-ledger** (`vendors.sl_code` → a chart-of-accounts child row, e.g. `2-01-01-010-01`) when it has one, else the **default "Account Payable 1" `2-01-01-010-01`** (`PoDrService::payableAccount()`, shared with the Infrastructure tab), else the first active SL under
  `2-01-01-010`, else `2-01-01-010`. **Book** (defaults to Main Office, book 1) and **Particulars** (pre-filled "To record the delivery of {DR} (PO {PO})") sit inside each DR's tab.
  A **Total** row shows the debit and credit totals under their columns.
  The entries are **editable** in the modal: change a row's account (searchable over the chart of accounts) and its **debit or credit** amount (a row is
  one or the other), add a row (the **+ Add row** button is above the table) or remove one. The edits are a draft kept per DR tab (switching tabs keeps them;
  closing the modal drops them) — nothing is stored. **Submit** is disabled when a row is incomplete or when the **total debit or the total credit exceeds
  the DR's total amount** (red "Exceeds DR total" pill beside the Total). The entry must also **balance** (total debit = total credit), but that is only
  checked when **Submit is clicked**: a SweetAlert warning "Not balanced: total debit ₱X and total credit ₱Y are not equal (difference ₱Z)" is shown
  and nothing is submitted — no pill or message is shown while editing. **Submit** (SweetAlert confirm) calls `POST /po-dr/proforma-submit`: it creates a standalone JEV
  (`DisbursementVoucherService::createStandaloneJev`, date = the delivery date), records `jev_id` / `jev_no` on the DR inside `line_transaction`
  (`PoDrService::linkJev`), then moves it DRAFT → `FOR_SECTION_CHIEF` (`changeJevStatus`) and redirects to the Journal Entry Vouchers page (Accounting Dept /
  superadmin only). A DR with a JEV cannot be submitted again (409): its Pro-forma is **read-only** (saved rows, no Add row / Submit, "Submitted as … JEV"), and **Print JEV**
  prints with the JEV number and date. `PoDrService::shape()` must return `jev_id` / `jev_no` or the lock silently fails.
- **Deliveries list filters and order.** Filter bar: Search, **Requesting Office/Dept** and **Supplier** (searchable dropdowns built by `amp_fcBuild()`; the choices come from `GET /po-dr/filter-options`,
  i.e. only offices / suppliers of POs that have an IAR), **Date From** and **Date To** (the **PO Date** = latest non-cancelled `purchase_orders.po_date`, else the RFA's `created_at`; From defaults to Jan 1 of the
  current year, To to today, clear a box to drop the limit). `GET /po-dr/list` takes `rc_id`, `vendor_id`, `date_from`, `date_to`. The list is ordered **not-accepted first**, accepted deliveries last
  (`ORDER BY delivery_accepted ASC, iar_id DESC`). The Account Entries items rule: item details are asked only for a line of **50,000 or more on one of the ten property accounts** (`PoDrService::needsItems()`).
- **Infrastructure tab** (second tab of the IAR page; `form/infra-iar-form.php` + `InfraIarService.php` + `app/routes/infra_iar.php`; table `fims.statement_work_accomplishments`,
  `01 - table/50`; sample RFAs / locations `02 - sample_data/12`). One record per **approved Infrastructure RFA without a PO** (`allocation_type='RFA'`, status Approved,
  no `po_number` **or a number in that field that is not a PO** (a CONTRACT / other reference number — `PoDrService::isPoSql()`: a PO starts with `PO` + a separator, e.g. `PO-2026-0101`, `SAMPLE-PO-PPE-01`, or exists in `purchase_orders`; the RFA form's field is labelled "Purchase Order Number / Contract or Reference Number"; such an RFA is also left out of the Deliveries PO picker; the Infrastructure picker shows "Ref. …", searches it and starts the record's Contract with it), no active DV, no record yet, and **at least one line on an infrastructure account** — the RFAs have no category, so the rule is by account code:
  `InfraIarService::INFRA_RFA_ACCOUNTS` = 1-04-03-020, 1-05-01-010, 1-05-01-020, 1-06-01-010, 1-06-02-990, 1-06-04-010, 1-06-04-990, 1-06-09-020 or a sub-ledger of one; edit that constant to change the list).
  The RFA's account comes from `PoDrService::allocationLinesSql()`, which fills a line's empty `account_code` / `account_title` from its budget line item
  (`budget_line_item_id` → `budget_line_items.account_id` → `chart_of_accounts`): the memo form saves project lines with the budget line item only
  (`budget-allocation-form.php` `baaLineObject()`), so without it new RFAs never matched this filter (fixed 2026-12-04; the Deliveries pre-fill gets the same lines).
  **Account titles are never stored** — `line_transaction` lines (here and in Deliveries) keep only `account_code` + `amount`; titles are read live from `fims.chart_of_accounts`
  (`PoDrService::accountTitles()` / `withTitles()`), because a title can be renamed; the table scripts `25` / `50` migrate older rows. The header button reads **Add Infrastructure Record**; the list shows SWA Number, RFA Number, Project Name, Contractor,
  **Regional Office/District Office**, **Category**, Revised Contract Cost and % Accomplishment. **Filters**: Search, **Regional Office/District Office** and **Contractor** (searchable dropdowns, `ifr_fcBuild()`;
  choices from `GET /infra-iar/filter-options`; `GET /infra-iar/list` takes `rc_id` and `vendor_id`) — no date range here.
  - **What is stored**: only `swa_number`, `allocation_id`, **Contract**, **`total_land_area`** (Area in SQM / Units, NUMERIC 18,2, optional), **`tct_number`** (optional, ≤100), **`category`**, the dates / duration and `line_transaction`. Everything the RFA already knows — RFA number, project code / name, program,
    contractor, location, regional / district office **and the cost figures** (original contract cost, variation order, revised contract cost, `rfa_amount`) — is **read live** by
    `InfraIarService::live()` through `allocation_id` (RFA → project / program / vendor / budget request / budget line items) every time (list, view, pro-forma, search), like the IAR reads its PO and
    supplier; those columns were dropped (`01 - table/50` migrates an older table: `iar_number` → `swa_number`, drops the columns, converts `line_transaction`).
  - **`line_transaction`** (same idea as a delivery receipt in the IAR module's `line_transaction`): one element `{ items[] (the work items), lines[] (the account entries), jev_id, jev_no }`.
    `jev_id` / `jev_no` are written into it when the pro-forma is submitted (`linkJev()` / `jevOf()`).
  - **Add**: pick the RFA (searchable) and the form loads, all read-only: Regional Office/District Office, **Project Name**, **Location** (`budget_req_project.location`), **Program**, **Contractor** (the
    RFA's vendor) and the cost breakdown — **Original Contract Cost** (Σ `suggested_amount` of the budget line items the RFA draws on; `proposed_amount`, then the RFA amount, when there is none),
    **Variation Order** (Σ of those lines' `budget_line_items.adjustment` = the net of their *approved* Budget Revisions / Realignments; + increase green, − decrease red; **0 until a revision is
    approved** — a request that is only filed or in review does not move it) and **Revised Contract Cost** (original + variation; the RFA amount when no line is linked). The user types **Contract**
    (free text, up to 255 characters), **Date Started** and **Completion Date (Revised)**; **Contract Duration** is auto-computed ("N calendar days", start → end inclusive) or can be typed (typing
    stops the auto value, clearing the box brings it back).
  - **SWA Number**: generated, never typed — `SWA-YYYY-MM-0001`… (`InfraIarService::nextSwaNumber()`, stored in `swa_number`). The Add form previews it read-only (`GET /infra-iar/next-number`);
    the server assigns it again on save.
  - **Area in SQM / Units** and **TCT Number** (the **area is REQUIRED**, greater than 0, formatted live with 2 decimals — the cost per sqm / unit of the Merchandise Inventory is worked out from it; the TCT number is optional). **Date Started** and **Completion Date (Revised)** are **REQUIRED** too (server `clean()` and the form's Save) sit under Contract in the form, and show in the View and the Work-In-Process view.
  - **Account Entries**: pre-filled from the RFA lines. The Account Code picker (`GET /po-dr/accounts?infra=1&cat=`, `PoDrService::searchInfraAccounts()`) lists, with nothing typed, ONLY the CIP / WIP accounts
    (`PoDrService::INFRA_CATEGORIES`: CIP 1-06-99-010 / -020 / -030 and 1-06-99-020-01…-04; WIP 1-04-03-020 and -01…-05) under a CIP / WIP heading, the group that fits the RFA highlighted (**CIP** when any
    RFA line is on a capital-asset account `CIP_RFA_ACCOUNTS`: 1-06-04-010, 1-06-09-020, 1-06-01-010, 1-06-04-990, 1-06-02-990, 1-05-01-010, 1-05-01-020 or a sub-ledger; else **WIP**; `categoryOf()`); typing
    searches the whole chart. Rules, all enforced again by `InfraIarService::clean()`: (1) an account with active sub-ledgers is never posted to directly — the amount goes under a sub-ledger
    (1-04-03-020 → -01…-05, 1-06-99-020 → -01…-04); (2) a capital-asset account is refused ("record under a CIP account"); (3) **only ONE CIP / WIP account per record** — not several, not CIP with WIP —
    while other accounts (e.g. 1-99-02-010 Advances to Contractors) may be added beside it. An RFA line whose account is invalid there (WIP parent or capital-asset) is shown **in the input** (amber) with its amount
    and the picker opens by itself for the right group (`en.pick`, `ifr_openNextPick()`). The total may not exceed the **RFA amount** (`rfa_amount`). Entries are **not editable after the record exists**.
  - **Category** (`category` column): set by `linkJev()` when the pro-forma JEV is submitted, as **"account code - title"** of the record's one CIP / WIP entry (e.g. `1-04-03-020-01 - Sites and Services`);
    empty (shown "—") until then. A **transfer** (below) later moves it to the new account. `01 - table/50` backfills records whose JEV was already submitted. Seed `01 - fims/04 - seed_data/27 - coa_cip_wip_accounts.sql` adds the CIP accounts to the chart.
  - **Statement of Work Accomplishments** (items): `Description | Cost | % Accomplishment` (no quantity). Description is a dropdown below the box with the standard work items
    (`IFR_SWA_ITEMS` in the form; filters while typing) and can still be typed freely. Two rules, both shown in red and enforced again by the server:
    **the items' total cost may not exceed the total of the Account Entries** (from the item that takes the running total past it, its cost box turns red, as does the Total cost figure), and
    **each item's % is its share of the whole project, so the % column adds up to at most 100** (rows past 100 turn red; the overall accomplishment is the sum, shown uncapped, e.g. 60 + 50 = 110% in red).
    Save is disabled while either is broken. At least one item.
  - **Edit** changes only the **project details**: contract, area, TCT number, dates and contract duration (RFA, SWA number, account entries **and the Statement of Work items** stay; the items section is hidden
    and the server ignores any `items` sent — `update()` keeps them). No Delete.
  - **Actions → Add Accomplishment** (`POST /infra-iar/add-accomplishment?id=` `{description, cost, accomplishment_pct}`, `InfraIarService::addAccomplishment()`): a window in the Add/Edit design (`#ifr-aa-overlay`)
    that appends ONE work item without opening the edit. Existing items are shown read-only; the totals and "left" figures follow the new row, and an amber warning shows (and Add is disabled) when the cost
    would pass the Account Entries total or the accomplishment 100%. The server enforces the same two limits.
  - **View** card: SWA No., RFA No., Location, Contractor / Regional Office/District Office, Project Code, Project Name, Program, Contract, Original Contract Cost, Variation Order, Revised Contract Cost,
    dates, duration, the Account Entries and the Statement of Work items.
  - **Pro-forma JEV** (Actions → Pro-forma; the Deliveries window with `amp_pf.kind = 'infra'`, `GET /infra-iar/proforma`): no receipt tabs and no Total Amount card (one record per RFA);
    the card shows the SWA no., RFA, **Regional Office/District Office**, **Project Code**, **Project Name**, **Program**, **Location** and **Contractor**. Each account entry is a debit and the total is
    credited to the contractor's AP SL, else the default `2-01-01-010-01`. The amounts are entered by the user — **not capped at the record's amount** (only debit = credit is required). Submit →
    `POST /infra-iar/proforma-submit`, same creation + auto-submit as Deliveries, and `jev_id` / `jev_no` are stored in the record's `line_transaction` (409 on resubmit; the pro-forma then opens read-only).
  - **Print JEV** (Deliveries and Infrastructure): prints the **RFA No.** and the **Particulars** text exactly as typed (the generic "Pro-forma JEV — …" line is only the fallback for an empty box).
  - **Certificate of Accomplishment page styles (2026-12-16)** (`certificate-of-accomplishment-page.php`, which hosts this tab): built from `nha-fims.css` — the row Actions menu of both lists is the shared `nha-tools-menu` / `nha-menu-trigger` / `nha-tools-dropdown` / `nha-menu-item` (dark through `nha-tools-dark` on `#amp-root`; `amp_toggleMenu()` looks for `.nha-tools-menu`, which also made the Donated Assets menu open — it already used the shared classes while the script still looked for the old `.iar-menu`), the KPI cards are `nha-summary nha-summary-3` with **`nha-sc-plain`** (no coloured left border; `ifr-cards-4` still makes four columns when the Pending JEV Posting card shows), the header buttons `nha-btn-hdr-green` / `nha-btn-hdr-blue`, money headers `u-text-right`. The page `<style>` keeps the dark `.nha-code` chip, a few Pro-forma JEV helpers (`amp-pf-form`, `amp-pf-totlbl`, `amp-pf-pill`, `amp-mr-8`) and the toast classes (`amp-toast-*`), with the `--fs-*` tokens; header buttons, the Exceeds pill, Add row / Submit / × are hidden with the `hidden` attribute (`#amp-root [hidden]`). No inline styles are left on the page.
- **Infrastructure project lifecycle pages** (all read `InfraIarService`, routes in `app/routes/infra_iar.php`, table `fims.statement_work_accomplishments`; each page is a PHPMaker shell `views/<Name>Page.php` that includes `app/pages/<name>-page.php`; all share `.nha-*` styles, a Book of Accounts / Region (Regional Office/District Office) searchable-dropdown filter, centered column headers and an Actions → View window):
  - **Work-In-Process Inventory** (`work-in-process-page.php`): one row per project whose pro-forma JEV was **submitted** and carries `1-04-03-020` (or a sub-ledger). **Tabs**: one per WIP sub-ledger 1-04-03-020-01…-05 (`GET /infra-iar/wip-categories`, account title only); a tab lists the records whose stored `category` starts with that code (`?account=`). **Cards under the tabs** (`GET /infra-iar/wip-summary?account=`, per tab): **On Going Projects** (not transferred), **For Transfer** (Percentage of Completion — by PAYMENT — 90% or more, not transferred), **Completed Project** (transferred out of that category, or 100% paid; a transferred project keeps counting under the WIP category it came from = `transfer_line.from_account_code`). **Clicking a card filters the list** (`?status=ongoing|transfer|completed`, default ongoing; transferred projects show only under Completed Project; the filtering/paging is done in PHP because the % comes from the RFA's cost). Columns: Book of Accounts, Regional Office/District Office, Name of Project, Location, Contractor, Contract, Original Contract Cost, Variation Order, Revised Contract Cost, Physical Accomplishment (work items' % added up), **Amount Paid** (the RFA's DV `gross_amount` once the DV is **RELEASED**), **Percentage of Completion** (paid / revised cost), **Unbilled Amount** (revised − paid, never below 0), Actions. Sample payments: DVs `SAMPLE-DV-INFRA-*`. **Styles (2026-12-15)**: the same as Construction in Progress below (shared Actions menu, `nha-summary-3` cards with `nha-sc-plain`, `fims-coverage-bar`, `u-modal-full` Transfer window, `--fs-*` tokens in the page `<style>`, dark-mode transfer messages).
  - **Construction in Progress** (`construction-in-progress-page.php`): same row shape, records whose submitted JEV carries a CIP account (1-06-99-010 / -020 / -030 or a sub-ledger; `InfraIarService::CIP_BASES`, shared query `jevProjects()`). **A project shows here (and on Work-In-Process) only once its RECORDING JEV is APPROVED / POSTED** (`approvedJevSql('j')` in `jevProjects()`); until then it stays in the IAR module's Infrastructure tab. **Tabs**: the six CIP accounts of `PoDrService::INFRA_CATEGORIES['CIP']` (`GET /infra-iar/cip-categories`): 1-06-99-010, 1-06-99-020-01…-04 and 1-06-99-030. The control account 1-06-99-020 (it has sub-ledgers) is **not a category any more** — neither a tab nor an account of the Infrastructure Account Entries picker; likewise the WIP control account 1-04-03-020 is no longer offered (only its sub-ledgers -01…-05). `jevProjects()` still matches `1-06-99-020-%` through `CIP_BASES`. **Cards** (`GET /infra-iar/cip-summary?account=`) go by **PHYSICAL accomplishment**, not payments: On Going (< 100%, not transferred), For Transfer (≥ 90%, not transferred), Completed (transferred, or 100%); clicking a card filters the list the same way (`?status=`). Actions: View · **Transfer to Fixed Assets** (offered at ≥ 90% physical accomplishment). **Styles (2026-12-15)**: built from `nha-fims.css` — Actions menu `nha-tools-menu` / `nha-tools-dropdown` / `nha-menu-item` (dark via `nha-tools-dark` on `#cip-root`), cards `nha-summary nha-summary-3` with `nha-sc-plain` (no coloured left stripe), % bars `fims-coverage-bar`, money cells `u-text-right u-nowrap`, Variation Order `nha-text-success` / `nha-text-danger`; the Transfer window is `u-modal-full` (96% wide — the old page width rule lost to `u-modal-lg`, which squeezed the account picker). The page `<style>` keeps only its own pieces (filter dropdowns, View-window sections, Financials boxes, transfer layout, pro-forma form), written with the `--fs-*` / `--fw-*` / `--ls-*` tokens; the transfer messages have dark-mode colours. No inline styles except the bars' run-time width.
  - **Transfers** (`transferProforma()` / `prepareTransfer()` / `linkTransfer()`; `GET /infra-iar/transfer-proforma?id=&kind=`, `POST /infra-iar/transfer-submit {kind,id,debit_account,amount,particulars}`): a pro-forma reclassification JEV in the Pro-forma window design (Book read-only from the ORIGINAL JEV, Particulars pre-filled "To transfer Proj.Devt.cost of <project> from <old account> to <new account> account" and rewritten when the account is picked, Print JEV + Submit inside the card; Print JEV opens the shared print preview ON TOP — the transfer window stays open). **Debit = the new account the user picks, Credit = the old account** (the record's category), amount ≤ the original JEV's WIP / CIP debit, the JEV date is today, JEV created standalone and sent for approval like the other pro-formas. `kind=wip` (Work-In-Process → **Transfer to MI/PED**, eligible at ≥ 90% of payments): Debit one of `TRANSFER_ACCOUNTS` 1-04-01-010-01 Completed Development for Sale - Land, -02 - Building, 1-04-02-090-01 / -02 (shown as "Property and Equipment for Distribution - Land / Building / Community Facilities"). `kind=fa` (Construction in Progress → **Transfer to Fixed Assets**, eligible at ≥ 90% physical accomplishment): Debit one of `FA_ACCOUNTS` 1-06-04-010, 1-06-09-020, 1-06-01-010, 1-06-04-990-03, 1-06-02-990-02, 1-05-01-010, 1-05-01-020. **Saved in the `transfer_line` JSONB column** (`[{jev_id, jev_no, jev_date, amount, from_account_code, lines[{account_code, debit, credit}]}]`, NULL until transferred; a second transfer is refused with 409) **and the `category` moves from the old account to the new one** ("code - title"); `update()` / `addAccomplishment()` keep it. The transferred row's action reads "Transferred — JEV-…" and redirects to the page it was transferred to (`?tab=&q=&open=` — **not `?view=`**, which the framework reads as a template name).
  - **Merchandise Inventory** (`merchandise-inventory-page.php`, `/infra-iar/merchandise-inventory`, `mi-categories`, `mi-filter-options`): tabs 1-04-01-010-01 / -02; **Property and Equipment for Distribution** (`property-and-equipment-for-distribution-page.php`, `/infra-iar/property-distribution`, `ped-categories`, `ped-filter-options`): tabs 1-04-02-090-01 Land / -02 Building / Community Facilities. Both list the transferred projects (`transferList()`): Book of Accounts (the transfer JEV's book), Regional Office/District Office, Project Code, Project Name, Area / Units, Total Amount (the amount transferred), Cost Per Sqm / Unit (total / area).
  - **Merchandise Inventory page styles (2026-12-16)** (`merchandise-inventory-page.php`): built from `nha-fims.css` — the row Actions menu is the shared `nha-tools-menu` / `nha-menu-trigger` / `nha-tools-dropdown` / `nha-menu-item` (dark through `nha-tools-dark` on `#mi-root`); the Sales Register (4) and Sales Adjustment (5) cards are `nha-summary` + **`nha-sc-plain`** (no coloured left border), kept on one row by `mi-sales-cards` / `mi-adj-cards`; the REMARKS and TYPE pills are `nha-jev-st` (Ready for take-up) with page colours `mi-st-loss` and `mi-adj-t-<type>` (`MI_ADJ_TYPES` now holds only the labels); the required mark is `nha-req`; the cells use `u-nowrap` / `u-text-center` / `mi-num`. The page `<style>` keeps only its own pieces (filter dropdowns, the Record bar `mi-rec-bar` / `mi-rec-msg` with `.bad` / `.ok`, View / Edit windows, the Ledger Card table, the pro-forma card and its account search) with the `--fs-*` / `--fw-*` / `--ls-*` tokens. The tab panes and the cards are shown and hidden with the `hidden` attribute (`#mi-root [hidden]`); the pro-forma message and the Edit error with `.mi-ef-err.show`. `mi_lcTable()` keeps its inline styles because the Ledger Card print window uses them.
  - **Fixed Assets** (`fixed-assets-page.php`, `/infra-iar/fixed-assets`, `fa-categories`, `fa-filter-options`): tabs `FA_TAB_ACCOUNTS` (Buildings, Leased Asset Improvements, Land, Other Structures - Properties Held for Rent Building, Other Land Improvements; the Investment Property accounts are transfer targets but have no tab). Columns: Responsibility Center, Description (project name), Location, Contractor, **JEV Reference (= the CIP transfer JEV, `transfer_jev_no`)**, Date Acquired / Donated (= Completion Date), Acquisition Cost (= amount transferred), Total Book Balance (= acquisition cost), Estimated Useful Life (years), Salvage / Residual Value (10% of cost), Accum. Depreciation, Book Value. **Depreciation** (`fixedAssets()`, `FA_LIFE_MONTHS`): monthly = cost × .9 ÷ life months (buildings 360 months — Buildings, Leased Asset Improvements, Other Structures; land improvements 120 months — Other Land Improvements), accumulated = monthly × whole months used (acquired date → today, 0 before it, capped at the life), book value = cost − accumulated. **Land is not depreciated**: its tab hides the useful life / salvage / accumulated columns (`#fxa-root.fxa-land`) and has no Depreciation card.
  - **Approved-JEV rule** (`APPROVED_JEV`, `approvedJevSql()`, `shape()` → `transfer_approved`): a transfer counts only once its transfer JEV status is **APPROVED or POSTED** (`transfer_jev_status` is read live in `COLS`). Until then the project stays in its CIP / WIP category (the tab filter also matches `transfer_line.from_account_code` for a not-yet-approved transfer), counts under On Going, is NOT offered under For Transfer, cannot be transferred again (409), and its action reads "For approval — JEV-…" (opens the read-only pro-forma). MI / PED / Fixed Assets (`transferList()`, `transferFilters()`, `faMplcCards()`) list a project only when `tj.status_id` is approved; the CIP / WIP Completed card and the redirect to the destination page also wait for approval.
  - **One card per project** (`InfraIarService::bucketOf($r, $physical, $needMoa)`, used by `infraBucket()`, `wipSummary()`, `cipSummary()` and the status filter of `jevProjects()` — the cards and the lists can never disagree): a project is in exactly one of **ongoing / for transfer / completed**, decided in this order — (1) transfer **approved** → *completed*; (2) **SWA percentage = the physical accomplishment (the work items' % added up) ≥ 90 (`TRANSFER_MIN_PCT`) and the MOA uploaded** (`reference_number`; the Infrastructure tab does not ask for the MOA — that is where it is uploaded) → *for transfer*, **including while its transfer JEV waits for approval** (the row action then reads "For approval — JEV-…"; it moves to *completed* only when that JEV is APPROVED / POSTED); (3) at 100% → *completed* (the physical accomplishment, and on Work in Process the payments); (4) otherwise *ongoing*. The transfer window offers the transfer and `prepareTransfer()` accepts it under the same rule for **both** kinds (`transferProforma()` `percent_completion` is the SWA percentage; the amount paid is only shown). The pro-forma entries of the transfer are **not editable** (Debit = the account chosen among the MI/PED / Fixed Assets accounts and the amount, Credit = the old WIP / CIP account, filled in by the system).
  - **MPLC rule** (`MPLC_FA_ACCOUNTS`): when the project's Book of Accounts is MPLC (`book_code`), `kind=fa` offers ONLY 1-06-03-050 Power Supply Systems, 1-06-04-020 School Buildings, 1-06-04-030 Hospitals and Health Centers, 1-06-04-040 Markets (other books never see them); the Fixed Assets page has an **MPLC tab** (`fa-categories` adds it; `?tab=MPLC&sub=<account>`) that opens on **Power Supply Systems** (`FXA_MPLC_DEFAULT`); the MPLC account is chosen with the MPLC cards of the page's top **breakdown** (below), there are no cards inside the tab any more (`GET /infra-iar/fa-mplc-cards` still exists). All four use 360 months.
  - **Deliveries samples / rules added later**: the Add PO picker (`PoDrService::poSource()`, `$onlyWithBalance`) lists only POs whose RFA is **Approved**, not deleted, a real PO (`isPoSql()`), without an IAR, without an active DV and with a balance; the Delivery Acceptance confirm button reads **Submit**; the DV payable line uses the vendor's SL (`payableAccount($vendorId)`: `vendors.sl_code` → chart SL, else 2-01-01-010-01; local sample SL 2-01-01-010-03); the DV RFA list needs `rfa_allocation_ids` (`03 - alter_table/64 - disbursement_vouchers_add_rfa_allocation_ids.sql`). Sample POs are PO-32941…47 (direct DB data, not SQL files).
  - **Investment Property** (`investment-property-page.php`, `/infra-iar/investment-property`, `ip-categories`, `ip-filter-options`; `IP_ACCOUNTS` 1-05-01-010 Land / 1-05-01-020 Buildings, also Transfer-to-Fixed-Assets targets): list columns Responsibility Center, Project, Date (Completion Date), Location, Area, TCT No., Cost, Total Book Balance, Estimated Useful Life, Salvage / Residual, Accum. Depreciation, Book Value, Actions. **Only Buildings depreciate** (cost × .9 ÷ 360 months, `FA_LIFE_MONTHS`); the Land tab keeps Total Book Balance / Book Value but hides the three depreciation columns and the View window's Depreciation card. `depreciate()` is shared with `fixedAssets()`. **Styles (2026-12-15)**: the page `<style>` keeps only what nha-fims.css has no class for, with `--fs-*` / `--fw-*` / `--ls-*` tokens. Shared classes: the Actions menu (`nha-tools-menu`, dark through `nha-tools-dark` on `#ipr-root`), `nha-jev-st` for the Depreciation Entries status, `nha-split nha-split-7-5` / `nha-split-panel` / `nha-zoom` in Create JEV, and `u-text-right u-nowrap` for the amounts. The tab switch uses the `hidden` attribute (page rule `#ipr-root :is(.nha-btn-hdr, .nha-filters, .nha-table-wrap, #ipr-dep-pane)[hidden]`). Inline styles became page classes (`ipr-modal-full`, `ipr-modal-sig`, `ipr-modal-qtr`, `ipr-sig-row`, `ipr-dp-bar`, `ipr-dp-bal.ok/.bad`, `ipr-ef-show`). The only visible change is the Actions menu: 170px wide instead of 190px. The printed reports keep their own CSS. **Utilities (2026-12-17)**: the type, spacing, layout, borders and corners moved from page rules onto the elements as `u-*` classes, in the script-built HTML too: the View window's labels / values (`u-text-xs u-font-semibold u-uppercase u-tracking-wide u-text-muted`, `u-mt-2 u-text-base u-text-body u-break-words`), its cards (`ipr-card u-border u-rounded-10 u-py-14 u-px-16 u-mb-14`, the 2-column grid `ipr-grid u-grid`), the Signatories rows (`u-grid u-grid-cols-2 u-gap-8`), the quarter picker (`u-grid u-grid-cols-4 u-gap-8`, each button `u-flex u-flex-col u-items-center …`), the filter dropdown list / options, the status chip and the new-asset tag (`u-inline-block u-rounded-full …`), and the pro-forma card (rows `u-grid u-items-center` with `u-border-t` from the 2nd row, table `u-border u-rounded-10`, header `u-rounded-t-10`, total `u-rounded-b-10`; the last two are new in nha-fims.css). The inputs carry `u-text-base` (13px), not `u-text-md`: a shared rule already made them 13px over the old page rule's 14px, and the `!important` utility would have enlarged them. Left in the `<style>`: the colours with no token (green / red chips and messages, the delete ×, the JEV number and the chosen filter option, which stay `--afims-primary` because `u-text-primary` is lighter in dark mode), the borders of the inputs and the quarter buttons (their `:focus` / `:hover` / active colour must win), the 9px paddings, the table-cell rules, positions, widths / heights, grid columns and z-index. The class names `ipr-k`, `ipr-v`, `ipr-sig-k`, `ipr-sig-row`, `ipr-qtr-k`, `ipr-qtr-picker`, `ipr-ef`, `ipr-dpg-head`, `ipr-dpg-empty`, `ipr-pf-title`, `ipr-pf-field`, `ipr-pf-tbl`, `ipr-pf-actions`, `ipr-dp-bar` and `ipr-mr-6` are gone. Checked before / after with headless Chrome (18 states: list, Actions menu, filters, View, Land, Depreciation Entries, Signatories, Quarter, the pro-forma open / unbalanced / error / submitted, light and dark, at 1440px and 820px): every screenshot is pixel-identical.
  - **Area display**: Area in SQM / Units is shown with the unit, e.g. `160,431 sq.m.` (max 2 decimals), on every list / View window; the Infrastructure Add/Edit input stays a plain number.
  - **New asset acquisition** (`transferList()` adds `acquisition_year`, `new_acquisition`): a project whose transfer JEV date is in the current year is highlighted on Fixed Assets and Investment Property (green row, "NEW ASSET ACQUISITION <year>" tag, note in the View window).
  - **Add Donated Asset / Donated Assets** (IAR module, Infrastructure tab; `form/donated-asset-form.php`; routes `/infra-iar/donated/{options,'' list,read,add,update,documents}`; migration `03 - alter_table/83 - statement_work_accomplishments_add_donation_details.sql` makes `allocation_id` nullable and adds the JSONB `donation_details` {description (Donation Name), contractor (the donor), location, rc_id, multiple_node_id}; `…/84 - …_add_status.sql` adds `status` 'Existing' | 'Demolished'). Not based on an RFA. The donated date is stored in `completion_date_revised`; the Donation No. is `DON-YYYY-MM-0001`. Add creates AND submits the JEV at once (no pro-forma on add; credit 4-04-02-020 Donations in Kind, debits only the five Fixed Assets accounts + the four MPLC accounts, ONE permanent account per donation, the first entry's credit editable); documents are a Drive link or an upload (`multiple_node_id`); after submit only the details are editable, the Accounting Entries are not. The list shows Description / Contractor / Regional Office-District Office / Location / Donated Date / Acquisition Cost; its pro-forma is a read-only preview with Print JEV. The donated asset appears on Fixed Assets once its JEV is approved (`transferList()` reads `donation_details`; donated rows carry `donated`, a DONATED tag).
  - **Disposed Asset** (Fixed Assets / Investment Property Actions; `form/asset-disposal-form.php`, `GET /infra-iar/disposal-proforma`, `POST /infra-iar/disposal-submit`): a pro-forma JEV that REVERSES the asset's entries (credit the asset account, debit the original credit account such as 4-04-02-020); the Book is read-only from the original submission; saved as element 1 of `transfer_line` (`disposal:true`); once submitted the asset's `status` becomes **Demolished** (statuses are only Existing / Demolished; shown on Fixed Assets and Investment Property, and on the Preview Report as Existing / Demolished).
  - **Fixed Assets page — cards, reports, depreciation** (`fixed-assets-page.php`). **Cards** (`GET /infra-iar/fa-summary`, `faSummary()`): Total Fixed Assets (acquisition cost + number of assets), Accumulated Depreciation (as of today, Land excluded), Net Book Value, and **Fixed Asset Breakdown by Category** — one card per category (the five tabs + the four MPLC accounts: net book value, accumulated depreciation, records); a click opens that tab (MPLC cards select the MPLC account). Demolished assets are not counted. **Monthly Depreciation** and **Status** columns; **Preview Report** (Lapsing Schedule as of today, old template) and **Quarterly Report** (Year input — current year by default — and quarter; the formula is `fxa_printQuarterly()`: per asset monthly × the months of the quarter inside the life, nothing before the month after acquisition, nothing for an asset fully depreciated before the quarter or transferred after its end). The active tab stays in the URL (`?tab=`, `&sub=`), so a refresh keeps it.
  - **Fixed Assets page styles (2026-12-16)** (`fixed-assets-page.php`): built from `nha-fims.css` — the row Actions menu is the shared `nha-tools-menu` / `nha-menu-trigger` / `nha-tools-dropdown` / `nha-menu-item` (dark through `nha-tools-dark` on `#fxa-root`), the cards (the three totals `nha-summary nha-summary-3`, the category breakdown `fxa-bd-grid`) are **`nha-sc-plain`** (no coloured left border), the breakdown heading is `nha-sec-title`, the JEV approval pills `nha-jev-st` / `nha-jev-st-pend`, Create JEV's schedule / pro-forma `nha-split nha-split-7-5` + `nha-split-panel` with the zoom buttons `nha-zoom` / `nha-zoom-val`, and the cells `u-text-right` / `u-nowrap` / `u-text-center` / `u-font-*`. The page `<style>` keeps only its own pieces (filter dropdowns, asset status / DONATED / NEW tags, the pro-forma card, Signatories / Quarterly / Edit / View windows) with the `--fs-*` / `--fw-*` / `--ls-*` tokens. The Depreciation Entries tab, the header buttons and the pro-forma message are shown and hidden with the `hidden` attribute (`#fxa-root [hidden]`). The printed reports (Lapsing Schedule, Quarterly Depreciation Schedule) keep their own CSS.
  - **Depreciation Entries and Create JEV** (Fixed Assets tab `DEP`; `InfraIarService::depreciationEntries/depreciationProforma/depreciationSubmit`, routes `GET /infra-iar/depreciation-entries?category=&scope=fa|ip`, `GET /infra-iar/depreciation-proforma?account=&year=&quarter=`, `POST /infra-iar/depreciation-submit {account,year,quarter,book_id,particulars?}`; the old module's Asset Depreciation Tracking is the model): **ONE depreciation JEV per category per quarter**. Each depreciating category's own tab has a **Create JEV** header button → Year / Quarter window → the pro-forma card (Book — Main Office by default; Particulars editable, default "To take up depreciation cost of {name} for the {2nd} Quarter of {2026}."; Debit the Depreciation expense account, Credit the Accumulated Depreciation account; Print JEV + Submit; after submit the green "Submitted as Journal Entry Voucher … read-only. Open Journal Entry Vouchers" message, like the IAR module). The amount is worked out on the server (`quarterDepreciation()`, same formula as the Quarterly Report) and recomputed on submit; it can be created from the first day of the quarter's last month. The standalone JEV service saves every JEV as REGULAR, so submit sets `jev_classification = 'DEPRECIATION'` and a **marker in `doc_ref_no`** (`FA-DEPR|<asset account>|<year>|Q<n>`, ≤ 50 chars) — that marker, not the particulars, tells which category/quarter a JEV is for (duplicate check, "created"); the date is the quarter end (or today). A created JEV opens its submitted pro-forma read-only. The **Depreciation Entries** tab lists only the submitted ones (Period, JEV No., Date, Particulars, **Schedule**, View; Category filter; newest period first); **Schedule** opens that entry's category / quarter Quarterly Depreciation Schedule. Accounts (`FA_DEPR_JEV`): Buildings → Dr 5-05-01-040-01 / Cr 1-06-04-011; Leased Assets Improvements → 5-05-01-090-02 / 1-06-09-021; Other Structures-Held for Rent → 5-05-01-040-02 / 1-06-04-991; Land Improvements → 5-05-01-020 / 1-06-02-991; MPLC (the old module had none — chosen, **unconfirmed debits**): Power Supply Systems → 5-05-01-030 / 1-06-03-051, School Buildings → 5-05-01-040-01 / 1-06-04-021, Hospitals and Health Centers → 5-05-01-040-01 / 1-06-04-031, Markets → 5-05-01-040-01 / 1-06-04-041. Land is not depreciated. The Property Records PPE depreciation JEV ("To take up Depreciation Cost of PPE …") belongs to that module and is not listed. Nothing about the depreciation itself is stored: it is recomputed from cost / acquired date / life each time; only the JEV is saved. **Create JEV window (Fixed Assets, Investment Property and Property Records alike)**: full screen, LEFT the category's Quarterly Depreciation Schedule for the chosen quarter (isolated frame, zoom control, Ctrl+wheel), RIGHT the pro-forma whose rows are **editable**: a searchable account (the whole chart of accounts, the depreciation accounts first — `depreciationProforma()` returns `accounts`), Debit / Credit amounts, + Add row, balance message; `POST /infra-iar/depreciation-submit` accepts `entries[{account_code, debit, credit}]` (any account of that list, balanced, > 0) instead of the computed two lines. The Depreciation Entries table has a **Status** column (the JEV's `settings_status` name, a green / amber chip). The Lapsing Schedule, the Quarterly Depreciation report and each entry's Schedule button first ask for the **Signatories** (Prepared by = the signed-in user, name + position; names required) — `fxa_sigAsk()` / `ipr_sigAsk()`.
  - **Investment Property depreciation** (`investment-property-page.php`, same pieces with the `ipr_` prefix; `IP_DEPR_JEV`): Buildings 1-05-01-020 → Dr 5-05-01-010 Depreciation-Investment Property / Cr 1-05-01-021 Accumulated Depreciation-Investment Property, Buildings; particulars "To take up depreciation cost of Investment Property-Buildings for the 1st Quarter of 2026. (See attached quarterly Schedule of Depreciation)". Create JEV is on the Buildings tab, the Depreciation Entries tab (`scope=ip`) lists only these, Schedule works the same.
  - **Samples for testing** (scratchpad SQL, plain SQL — the local PostgreSQL blocks the plpgsql library, so no `DO` blocks): multi-responsibility-center and CISFA (book 2) records transferred to 1-04-01-010-01, fully / partly depreciated old donated Fixed Assets (2016–2017, one per category), old Investment Property buildings. Remove them before real data goes in.
  - **Billing progress** (View window of Work-In-Process and Construction in Progress; `billingProgress($swaId)`, `GET /infra-iar/billing-progress?id=`): Financials cards (Contract Cost = revised cost, Billing Progress = total billed, Unbilled = cost − billed, floor 0) and a table Date / JEV Number / JEV Status / Billed / Running Total / Particulars, labelled First Billing, Second Billing, …. A billing is (1) a DV of the RFA (`rfa_allocation_ids` contains it, or the RFA's `dv_id`; Billed = `gross_amount`, as in the DV module) recognised when **RELEASED or its JEV is APPROVED/POSTED** (stricter than the DV module, which counts any non-cancelled/rejected DV against the RFA; with no JEV the row shows "DV <no>" and the DV status), or (2) an APPROVED/POSTED JEV with `dv_id` NULL whose `doc_ref_no` is the SWA or RFA number (nothing sets this yet). The project's own recording and transfer JEVs are not billings. Amount Paid / Percentage of Completion still use only the RFA's `dv_id` DV.
  - **Chart of accounts**: `01 - fims/04 - seed_data/27 - coa_cip_wip_accounts.sql` (idempotent) adds the CIP accounts and the fixed-asset sub-ledgers 1-06-04-990-03 and 1-06-02-990-02; the WIP sub-ledgers come from the sub-ledger seed. `01 - table/50` adds `category`, `transfer_line`, `total_land_area`, `tct_number` (idempotent ALTERs + category backfill).
- **Screens.** The list's Actions column is one **Actions** dropdown (View · Pro-forma · Edit), the same menu as the Memo Requests list. The **View** (Actual Delivery) and **Pro-forma JEV** windows share one
  modal in the Memo Request details design (dark header with the IAR number, light body of white cards, Close in the footer); the Pro-forma opens wider (1500px). There is **no PAR # field**: the PIS property
  number is the PAR number (Property Records), so an item line is Description | Serial No. | Amount | Prop. No.
- **View card** (Actions → View): `IAR No. | Total Amount`, `Supplier | RFA No.`, `P.O. No. | P.O. Date`, `S.I. No. | S.I. Date`, `Requisitioning Office/Dept`, then the delivery
  receipts. The add / edit form also shows the read-only **RFA Number** (`budget_allocation.allocation_number`, returned as `rfa_number`).
- **JEV print** (`JevPrintService`, used by every JEV print): lines are ordered **debit first, then credit, by GL code**; an account code with a 5th part
  (`2-01-01-010-01`) prints as a bold GL row (the GL amount) with an indented SL row (SL code `01`, amount in the Subsidiary Ledger columns); a GL with no SL
  also fills the Subsidiary Ledger columns, so both totals equal the voucher total. No separate "P" column: one ₱ at the left of the first debit in the SL and in
  the GL columns (and in the TOTAL row); the TOTAL label sits in the Accounts column. `scripts/gen_jev_docx.js` (DOCX) was not updated.
- **Sample data.** `02 - sample_data/12 - fims_iar_property_sample.sql` adds six RFA POs (`SAMPLE-PO-PPE-01…06`) with IARs and property items (Jan–Jul 2026, several
  responsibility centers) for testing the Property Records page and the depreciation pro-forma; idempotent, works with either `budget_allocation` layout.
- **Install.** `01 - table/25 - fims_inspection_acceptance_report.sql` creates the one table. If an earlier local
  version exists, drop `po_delivery_receipt_entry`, `po_delivery_receipt` and `iar_module` first (the script is
  `IF NOT EXISTS`; the table was renamed from `iar_module` and absorbed the delivery-receipt tables).
  The service was exercised end to end against the database on 2026-11-12 (add / duplicate DR and serial / balance and
  IAR-number checks / edit and rename / list and search / pro-forma / delete); the pages were not browser-tested.

**Property Records notes** (`PropertyRecordService.php` header comment is the quick reference):

- **The list never reads PIS.** The page (cards + register) is `GET /api/property-record/list`, which reads only `fims.property_records`. PIS is just a source of data to insert: **Add from PIS** (header) opens a window
  (nothing is requested until the user searches) — **search → select → save**. `GET /api/property-record/search?po_number=` reads the PO's items from the NHA **Property Inventory System**
  (`GET {PIS_API_BASE_URL}/inventory_by_po?page=&pageSize=&PO_NO=`, `Authorization: Bearer {PIS_API_TOKEN}`, all pages) and returns the items with status **1 Issued, 2 Returned: Unserviceable, 3 Returned: Serviceable,
  4 Donation** (the API only allows the `PO_NO` filter, so the status is filtered in PHP). The user ticks items and clicks **Save Selected** → `POST /api/property-record/save {po_number, inv_ids[]}`. **PIS is asked again on
  save**: only the PO number and the chosen `inv_id` values come from the browser; an id that is not in that PO, has another status, or is already saved is not saved. A PO typed with this system's `PO-` prefix that finds nothing is retried without it.
- **Only POs that are in the IAR module** (`fims.inspection_acceptance_report.po_number`; with or without the `PO-` prefix, any case). Otherwise: *"PO '…' is not in the IAR module. Only a PO that already has an IAR can be searched — add its IAR in the IAR module first."*
  Checked first in `search()` (PIS is not even called) and again in `save()`.
- **Only PAR (PIS `TYPENO` = 1) is a property record.** Other types (e.g. 2) are listed in the search window but disabled, tagged *Not a property record*, with a warning; `save()` refuses them too
  ("This is not a property record: only items with TYPENO 1 (PAR) can be saved…").
- **One responsibility center per PO** (`fims.responsibility_code`), the first that matches: PIS `RCCODE` = `rc_code` → PIS department / district text equal to a center's name → the center of the PO in the IAR module (its budget allocation RFA).
  An existing PO row keeps its center. The user does not choose it.
- **Page layout now.** The **Add from PIS** button is hidden (its code is kept); there is no empty-state box and no category cards. The page shows the **items entered in the IAR module**
  for the property accounts: `GET /property-record/iar-items` (`PropertyRecordService::iarItems()`) returns the DR `items` whose account is one of the 10 property GL codes
  (`CATEGORIES`, or a sub-ledger of one), with the PO's responsibility center (the RFA's `requesting_rc_id`), the DR's delivery date as the acquisition date and the item amount as the
  acquisition cost. An item saved before the category existed is matched to the account row of the same amount.
- **The list** (one row per property account, all ten even at 0.00): `ITEM | ACCT. CODE | Amount | Acct. Code (the accumulated-depreciation account, e.g. 1-06-05-021) | Accu. Depr'n | Net Book Value`,
  a bold **TOTAL** row (₱ at the left of the amount, only on the first row and the total), filters (searchable Responsibility Center and Account Code, a text Search), **Expand All / Collapse All**,
  and clicking a row opens its items (`Description - Item | Serial No. | Property No. | Responsibility Center | Acq. Date | Acq. Cost | Residual Value | Monthly Depr'n. | Accumulated Depreciation |
  Net Book Value as of today`); clicking an item opens its details.
- **Depreciation** (computed in the page, `prp_depr()`; `PropertyRecordService::monthsSince()` follows the same rule for the saved register): Monthly = cost × .9 ÷ life months (**360** buildings
  `1-06-04…`, **120** land improvements `1-06-03…`, **60** everything else); Residual value = 10% of the cost; Accumulated = Monthly × months used, capped at 90%; Net Book Value = cost − accumulated.
  **Depreciation starts the month after the acquisition (delivery) date** (delivered Jan 1 → first month February); the "as of" date is today.
- **Pro-forma JEV** (header button beside Refresh): the depreciation of a quarter. Book (default Main Office), Quarter + Year (default the latest completed quarter) and Particulars ("To take up Depreciation
  Cost of PPE for the 2nd Quarter (April - June) 2026 Main Office"). Per property category the quarter's depreciation (accumulated at quarter end − at the previous quarter end) is debited to the
  depreciation expense account + SL and credited to the accumulated-depreciation account (`PRP_JEV_CFG` in the page: e.g. Office Equipment → Dr `5-05-01-050-02`, Cr `1-06-05-021`; the SLs come from
  `02 - sample_data` / the SL seed `09 - fims_chart_of_accounts_sl.sql`). The rows are editable like the IAR pro-forma; **Submit** = `POST /property-record/proforma-submit`
  (standalone JEV dated the last day of the quarter, sent for approval; refused when a JEV of that book with the same particulars exists — `proformaJev()` / `GET /property-record/proforma-jev` lock the
  window read-only for a submitted quarter); **Print JEV** posts the lines to `POST /print/jev` (own preview + PDF download — the shared print preview can't be included here, it uses the same `prp_` names).
  `GET /property-record/account-titles?codes=` supplies the account titles.
- **Later additions (all in `PropertyRecordService` / `property-record-page.php`; none needs a table).**
  - **Edit** (Actions → Edit, `POST /property-record/item-edit`, `itemEdit()`): Location within the responsibility center, Property Number and the WHOLE item description — stored **in place** on the item (IAR DR item keys `property_no` / `description_full` / `location`; saved PIS item keys `PROPNO` / `DESC_FULL` / `LOCATION`; a donated asset's *Department* = `procured_by_dept`). `edit_key` formats: `IAR|po|dr|k`, `DON|property_record_id|k`, `PIS|po|inv_id`. A blank description goes back to the composed one. The location replaces the department in the list.
  - **One details window** for every item (IAR item, saved PIS item, donated asset; `prp_details()`): the item, *Purchase Order* or *Donation*, Responsibility Center & Department, Cost & Depreciation (no Sub Category / Quantity). The donated register has an **Actions** menu (View, Edit) and a Status column; the donated register is a fixed 1,920 px wide table (column widths in px; its header wraps inside its column — the general `.nha-tbl thead th` rule is `nowrap` — and amounts never split) that scrolls sideways.
  - **Status.** Every item without a status of its own (IAR items, donated assets, saved without one) is **Serviceable** (`STATUS_LABELS['SERVICEABLE']`). `5-8` (Dropped: Disposed / Destroyed / Donation / Transfer) are set by Asset Disposal → Transfer.
  - **Reports** (header buttons; every one asks the **signatories** first, `prp_sigAsk()`: Prepared by = the signed-in user's name + position, Reviewed by / Certified correct have default titles; **the names are optional**): Lapsing Schedule, Quarterly Depreciation Schedule, and **Fully Depreciated** (`prp_fullyDepr()`: one page per category — header "{GL} - {name}", columns DESCRIPTION · ACQ. DATE (mm.yyyy) · QTY · UNIT COST · ACQ. COST · ACCU. DEPR'N. · NET BOOK VALUE · END-USER, a TOTAL line with the double line under the amounts only; donated and not donated items together).
  - **Which items are listed.** (1) An **IAR item** reaches the register / cards / depreciation only when the JEV of its delivery is **POSTED** (a delivery with no JEV, or a JEV in draft / approval / approved, has none here). (2) **No duplicate with the PIS:** an IAR item whose **property number** (PAR no., e.g. `AC-01-(95)` — the IAR deliveries have no PIS id) equals one already saved from the PIS — a property record or a donated asset (the donations come from the PIS) — is hidden; the comparison ignores capitals, spaces and punctuation; an IAR item with no property number is always listed. (3) A **dropped item** (Asset Disposal) leaves the register, the Donated Assets tab, the cards, the depreciation and every report **only when its disposal JEV is POSTED** (`isDropped()`: the item's `DISP_JEV`); until then it stays, with its dropped status. Donated assets still need their donation JEV APPROVED / POSTED.
  - **Styles (2026-12-15).** The page `<style>` keeps only what nha-fims.css has no class for, with `--fs-*` / `--fw-*` / `--ls-*` tokens (the quarter-picker `<style>` was folded into it). Shared classes: `nha-root nha-tools-dark` on `#prp-root`, the Actions menu (`nha-tools-menu` / `nha-tools-dropdown` / `nha-menu-item`), `nha-sec-title`, the category cards (`nha-cat-grid` / `nha-cat-card`; each card's edge colour is still set inline from `PRP_CATS`), `nha-jev-st` for the Depreciation Entries status, `nha-split nha-split-7-5` / `nha-split-panel` / `nha-zoom` in Create JEV, and `u-text-center` / `u-nowrap` / `u-font-semibold` in the register. Inline styles became page classes (`prp-money`, `prp-red`, `prp-green`, `prp-mw-*` / `prp-w-*` column widths, `prp-modal-400/460/560/full`, `prp-foot`, `prp-sig-row`, `prp-dp-bar`, `prp-dp-bal.ok/.bad`, `prp-dp-msg` + `prp-ok/prp-err`, `prp-toast-*`, `prp-pv-*`). Tabs, messages and panes are shown with the `hidden` attribute (`#prp-root [hidden]{display:none !important}`). custom.css gives `min-width:0` only to children of an *inline* grid inside a window, so the page sets it on `.prp-po-row`, `.prp-dv-grid` and `.prp-sig-row`. Visible changes: the dark Actions menu uses the shared dark border / shadow, and the donated-card badge row has an 8px gap. The printed reports (register, schedules, JEV) keep their own CSS. A td's font size comes from custom.js `--td-scale`, so cells don't carry `u-text-*` size classes.
  - **Cards without the coloured border (2026-12-16).** Every card of Property Records has a plain 1px border, `nha-sc-plain`: the category cards (Property Records and Donated Assets tabs; the per-category `border-left-color` from `PRP_CAT_COLORS` is no longer set, the colours only tint the picked card), the Depreciation KPI cards (`prp-iar-kpis`) and the Add-from-PO result cards (Items Found / Total Cost / Already Saved / Selected). `nha-fims.css` now also accepts `nha-sc-plain` on `.nha-cat-card` (opt-in; Asset Disposal's cards use it too since 2026-12-16, §8.16).
- **Token.** `PIS_API_BASE_URL` / `PIS_API_TOKEN` are in `.env` (git-ignored; `.env.example` has the placeholders), read with `Env()` on the server only; PIS needs a `Bearer` token.
- **One table, one row per PO, items as JSONB.** `fims.property_records`: `po_number` (unique), `rc_id` (FK → `responsibility_code.rc_id`) and `line_transaction` (JSONB array, one element per saved unit). Only these PIS fields are kept, under the PIS's own names:
  `inv_id, TYPENO, GL, accnt_desc, GLCODE_SUB, inv_glcode_sub, PROPNO, SNO, ITEMDESC, MODELNO, DATEACQD, COST, UNIT, SERV, RCCODE, dept_proj_desc, PO_NO, DEPTCD, District`. Saving more items of a PO appends to its row; `inv_id` uniqueness is checked in PHP.
  `created_by` is filled from the logged-in user (empty for the built-in admin, who has no `uac.users` row).
- **The list = the register.** Built by `PropertyRecordService::groupRows()`, **looped per responsibility center** (a `{center}:` line, then its items). Units of the **same PO + category (GL) + sub category + item name** are ONE row (model, serial,
  property number, department, cost and status may differ; punctuation / case are ignored): quantity added, property numbers and departments stacked, description `{qty} {unit} {ITEMDESC}; {serial} / …, {model} (PAR No. {PROPNO}, …)`.
  Columns: Responsibility Area · Qty · Unit · Description · Location/Department within Responsibility Area (the department code, e.g. BML) · JEV Reference/Date (IAR # and PO #) · Particular document · Date Acquired/Donated · Property Number ·
  **Unit Cost** (one unit; the average if the units differ) · **Acquisition Cost (a)** (qty × unit cost) · **Additional Cost (b)** (0 — not in PIS) · **Total book balance (c = a + b)** · **Estimated Useful Life** (5 years) · **Salvage/Residual value** (10% of c) ·
  Accumulated Dep. at January 1 · Depreciation for the year · Monthly Depr'n. · Accumulated Depreciation (f = d + e) · Book Value (c − f) · Remarks · Status · Actions, then a **GRAND TOTAL** row (of every row matching the filters) for Total book balance, Salvage, the depreciation columns and Book Value.
  Depreciation is straight line from each unit's own acquisition date (60 months, 10% salvage) — PIS carries no useful life, so these are assumptions.
- **Cards.** Only *Property Record Breakdown by Category*: the 10 register categories by GL code (1-06-05-020 Office Equipment … 1-06-99-990 Other Property, Plant & Equipment), each with book value, `Depr:` accumulated depreciation and number of rows; 5 per line; a click filters the table.
- **View window** (Actions → View): the Memo Request details design — Property Record, Purchase Order (IAR/PO number, date acquired, Unit Cost, Acquisition Cost a, Additional Cost b), Responsibility Center & Location (the center and the description of the department code, e.g.
  `Bukidnon | Misamis Occidental | Lanao del Norte District Office (BML)`), a Units table and a Depreciation table.
- **Install.** `01 - table/34 - fims_property_records.sql` creates the table (`IF NOT EXISTS`). The service and the page were exercised against the real PIS API and the local database; the page was not browser-tested.

- **Donated assets (PIS `SERV` 4).** `IAR module → Deliveries tab → Add Donated Asset` (`form/property-donation-form.php`, included by `iar-module.php`; the list is the *Donated Assets* switch of the tab). `PropertyRecordService::donationRows()` reads `GET {PIS_API_BASE_URL}/inventory_by_status?SERV=4&page&pageSize=1000` with its OWN bearer token `PIS_DONATION_TOKEN` (`.env` only; `.env.example` has an empty entry), PAR (`TYPENO` 1) only, cached 5 minutes; the items already saved (`inv_id` in `donation_details`) are hidden. The window: Deed of Donation (name + link, or upload through `/upload/file` + `/upload/multi-upload`) on the left; on the right ONE PIS item is selected (radio), then the pro-forma (Book first, particulars "To record receipt of donated … from {dept} per Deed of Donation dated {date acquired}, and Property Acknowledgement Receipt (PAR) No. …", debit/credit rows editable, debit accounts limited to the ten property accounts, credit 4-04-02-020). `POST /property-record/donation-add` saves ONE `fims.property_records` row per PAR (`po_number` = `DON-YYYY-MM-NNNN`; columns `donation_details` JSONB, `procured_by_dept`, `procured_by_dept_description` ← PIS `dept_proj_desc`; migration `02 - alter_table/87`) and ONE JEV for the batch (sent for approval, rolled back with the rows if the JEV fails). A donation counts in Property Records only when its JEV is APPROVED / POSTED. The item description is saved WITHOUT the serial (`withoutSerial()`); the serial is kept in `SNO`.
- **Property Records tabs.** *Property Records* (the register: PIS-saved + IAR items, never the donations; monthly depreciation, DV# of the PO), *Donated Assets* (the donated register, own category cards) and *Depreciation Entries*. Header buttons: **Lapsing Schedule** (old template, one page per category, no Qty / Unit), **Depreciation Schedule** (old *Quarterly Depreciation* format: National Housing Authority / DEPRECIATION SCHEDULE / PROPERTY, PLANT, AND EQUIPMENT / AS OF {quarter end}, category → items → TOTAL, GRAND TOTAL PPE; on the Donated Assets tab only the donations), **Create JEV**. Every report first opens a **Signatories** window (Prepared by = the signed-in user's name + position from `uac.users` / `uac.positions`; Reviewed by / Certified correct typed; names required) whose values fill the report's signature block.
- **Depreciation (Property Records).** Monthly = cost × 0.9 ÷ life (60 months; 360 for 1-06-04, 120 for 1-06-03), starting the month AFTER acquisition, accumulated capped at 90%; the quarter amount = accumulated at the quarter end − at the previous quarter end, over ALL items (IAR + PIS-saved + approved donations). Nothing is stored but the JEV: ONE JEV per quarter for ALL categories (`jev_classification='DEPRECIATION'`, `doc_ref_no='PR-DEPR|ALL|<year>|Q<n>'`; accounts per category in `DEPR_JEV`, Dr 5-05-01-050-xx … / Cr 1-06-0x-0x1), creatable from the first day of the quarter's last month. Routes: `GET /property-record/depreciation-entries`, `depreciation-proforma?year&quarter`, `depreciation-schedule?year&quarter`, `POST depreciation-submit {year, quarter, book_id, particulars?, entries?[{account_code, debit, credit}]}`. **Create JEV** (Year + quarter picker, then a full-screen window): LEFT = that quarter's Depreciation Schedule (an isolated frame, zoom − / % / + and Ctrl+wheel, **Category** filter showing each category's amount), RIGHT = the pro-forma — Book, Particulars, rows whose **account is searchable over the whole chart of accounts** (`accounts` of the pro-forma = the active posting accounts, the depreciation ones first; `nhaSearchableSelect`) and whose Debit / Credit are editable, + Add row, live balance; the server accepts `entries[]` only when every account is an allowed one and Debit = Credit. The *Depreciation Entries* tab lists the submitted JEVs (Period, JEV No., Date, Particulars, **Status**, Schedule, View); View reopens the same window read-only.
- **Samples for testing** (remove before real data): `fims.property_records` rows `SAMPLE-DEPR-0001` … `-0005` (five items acquired Jan–Mar 2026 in five categories → Q2 2026 depreciates ₱54,450.00).

### 8.5 Disbursement Vouchers & Journal Entries

API: `app/routes/voucher.php` (`/voucher/*`). Pages: `app/pages/voucher/{page,form,readone}.php` +
`app/pages/journal-entry-voucher.php`. Service: `DisbursementVoucherService.php` (+ `DvPrintService`,
`JevPrintService` — see §8.8). Fully documented in the ERD doc's **§2.3**, not duplicated here — read
that for the table-level detail (Deductions, multi-row ATC, Subsidiary Ledger). Summary: one generic
DV shape backs every claimant/payment type, pipelined `DRAFT → FOR_FMD_REVIEW → FOR_ACCOUNTING →
FOR_TREASURY → RELEASED` (or `REJECTED`/`CANCELLED`), with the **SETUP** Journal Entry prepared
during `FOR_ACCOUNTING` (its Accounting Entries grid auto-filled from the DV's Deduction/ATC rows, and
its **Book of Accounts** + optional **classification** chosen there too — see below). A DV now carries
**one SETUP JEV plus any number of PAYMENT JEVs** (not strictly one JEV per DV any more — see the
Payment-settlement note). `CheckProcessingService` (§8.6) is the only thing that can move a DV from
`FOR_TREASURY` to `RELEASED`, by preparing a check against it.

**General Ledger posting (2026-11-14):** `GeneralLedgerService.php` posts a DV's JEV to
`fims.general_ledger` the moment Accounting approves it (`FOR_ACCOUNTING → FOR_TREASURY`) —
`DisbursementVoucherService::changeStatus()` now wraps its own status update and
`GeneralLedgerService::postJev()` in one DB transaction (that method wasn't transactional before
this change). A DV cancelled from `FOR_TREASURY` (the only point a posted JEV can still be unwound —
`RELEASED` is terminal) triggers `GeneralLedgerService::reverseJev()` instead, which inserts
offsetting entries rather than deleting anything. `fims.v_journals`/`fims.v_trial_balance` are the
reports built on top. Fully documented, including the design differences from the original draft, in
the ERD doc's **§2.8** — read that before extending posting/reversal logic.

**Route + UI — four separate modules (2026-11-14):** `GeneralLedgerPage`/`JournalsPage`/
`TrialBalancePage`/`SubsidiaryLedgerPage` are four independent custom pages (not tabs of one page —
an earlier same-day iteration combined Journals + Trial Balance into one page's tabs; that was split
apart once the intended module boundary was clarified), all backed by `app/routes/general_ledger.php`
(all four endpoints read-only — posting itself is never reachable via a route, only from
`DisbursementVoucherService::changeStatus()`) and `GeneralLedgerService.php`:

| Module | Page | Endpoint | Shows |
|---|---|---|---|
| Journals | `app/pages/journals-page.php` | `GET /general_ledger/journals` | The book of original entry — every posted line, chronological, paged. Filterable by fiscal year/account code/JEV or DV number. **Styles (2026-12-17):** the page has no inline styles. The type, spacing, layout, cursor and muted colours are `u-*` classes on the elements, for all four tabs (GJ / CKDJ / ADADJ / CRDJ): the tab bar `u-flex u-gap-4 u-m-0 u-mb-14 u-border-b`, the tab buttons `u-cursor-pointer u-text-base u-font-semibold`, the hints `u-m-0 u-mb-14 u-text-muted u-text-base`, Period Covered `u-flex-none u-min-w-0` with `u-flex u-items-center u-gap-6` inside, the Print group `u-ml-auto u-self-end`, its icon `u-mr-6`. The error banner is `nha-error u-flex` and is shown and hidden with the `hidden` attribute (`jr_showError` / `jr_hideError`), not `style.display`. The `<style>` keeps the tab button reset, padding and the colour / underline that change with `.active`, the tab panels, the widths (`jr-filter-acct` 160px, the date inputs 140px) and the CRDJ line above each new receipt (`tr.jr-or-first`, 2px; a `u-border-2` would also thicken the row's 1px bottom border). The printed journals keep their own CSS. Checked before / after with headless Chrome (11 states: each tab, CRDJ with sample rows, the error banner, light and dark, at 1440px and 760px): every screenshot is pixel-identical. |
| General Ledger | `app/pages/general-ledger-page.php` | `GET /general_ledger/ledger?account_code=` | Pick ONE chart-of-accounts account (combobox over `GET /chart_of_accounts/all?postable_only=1`) → every posting to it, oldest first, with a **running balance** signed the normal accounting way (`GeneralLedgerService::DEBIT_NORMAL_TYPES` — Asset/Expense accounts run debit-minus-credit, Liability/Equity/Revenue run credit-minus-debit) |
| Subsidiary Ledger | `app/pages/subsidiary-ledger-page.php` | `GET /general_ledger/subsidiary-ledger?sl_code=` | Same ledger-card idea as General Ledger, but keyed by SL code (+ optional SL detail, reusing the existing `GET /voucher/sl-codes` / `.../{sl_code}/details` pickers) instead of a GL account — e.g. one vendor's Accounts Payable sub-ledger. Normal-balance side follows the SL master's own control account (`fims.sl_masters.account_code`); falls back to credit-normal if a master has none |
| Trial Balance | `app/pages/trial-balance-page.php` | `GET /general_ledger/trial-balance` | Total debit/credit per account, as of now, with a Balanced/Out-of-balance badge. As of **2026-12-02** restricted to `posting_allowed = TRUE` accounts only (the query's `WHERE` no longer OR's in non-postable rollup rows unless they themselves have postings), account-group sub-header rows (e.g. "Financial Liabilities") dropped from screen/print/Excel, the book selector's "All Books" option relabelled **"Consolidated"**, and the fiscal-year dropdown now defaults to the current year (falling back to the latest year with data if the current year has none) |

Each page is a full PHPMaker custom page (controller + model + view, DI-bound in
`src/definitions.php`, registered in `src/userlevelsettings.php`) under a new sidebar group,
**"Ledgers"** (menu id 394, icon `fa-scale-balanced`) — General Ledger (393), Subsidiary Ledger (395),
Journals (396), Trial Balance (397), in that order; General Ledger's menu item moved out of the
"Vouchers" group into this new one.

**Verified end-to-end against the live dev stack** (2026-11-14): the migration was applied for real
to the app's actual database (`host.docker.internal:5432/fims` — *not* the separate
`fims-nha-postgres` docker-compose container on port 5433, a different, unrelated Postgres instance;
don't confuse the two when applying a migration for real, see §10), `composer routes` regenerated,
then confirmed via `curl` with a real session cookie end to end: created a DV, approved it through to
`FOR_TREASURY` (posting fired), confirmed the General Ledger ledger-card, Subsidiary Ledger
ledger-card (a second DV whose JEV line carried an `sl_code`), Journals, and Trial Balance **all**
show the posting with correctly-signed running balances; cancelled it from `FOR_TREASURY`
(`reverseJev()` fired) and confirmed both ledger cards net back to exactly `0.00`; confirmed the
idempotency guard (retrying an already-`FOR_TREASURY` transition is rejected by the state machine,
no double-post); and confirmed all four pages render 200 with no PHP errors and the new "Ledgers"
menu group appears on `/MainDashboard`.

**Extended 2026-11-15** (the SQL for this is **uncommitted** in `_assets/sql/` as of this writing;
read from code, not re-verified against a fresh install). Read the ERD doc's **§2.8** for the
schema-level detail — the summary of what's new, and where each piece lives:

- **Books of Accounts** (`fims.books` — Main Office, CISFA, NGC, MPLC/PPMO, PPMO). A "Book" is an
  Accounting classification chosen on the DV's Accounting Entries section (`readone.php`'s
  `vje_entriesCard()`), **not** a DV-header field — it's saved onto the JEV (`persistJournalEntry()`'s
  `$bookId`) and copied down to each `general_ledger` row at post time. All four ledger pages (and the
  JEV register, CKDJ/ADADJ) scope by it. `book_id` was added to `journal_entry_vouchers`,
  `general_ledger`, and `official_receipts` (`03 - alter_table/30`); `fims.books` is `01 - table/41`.
- **Payment-settlement JEVs** (`GeneralLedgerService::postPaymentJev()`, called from
  `CheckProcessingService::prepareCheck()` right after a DV is `RELEASED`). The SETUP JEV raises
  Accounts Payable at approval time; this inserts a **second, distinct** JEV (`jev_type = 'PAYMENT'`,
  `source_module = 'TREASURY'`, `doc_ref_no = 'CHECK NO. …'`) that Debits AP / Credits the bank
  account's mapped Cash account (`fims.bank_accounts.account_code`, new nullable FK) and posts it —
  closing the loop so AP comes back down and Cash moves. Errors out if the bank account has no Cash
  account mapped; a clean no-op if the SETUP JEV never routed through AP. This is why
  `journal_entry_vouchers.dv_id` is no longer `UNIQUE` — the guarantee became a partial unique index
  on `(dv_id) WHERE jev_type = 'SETUP'` (`03 - alter_table/31`). `source_module`/`doc_ref_no` are on
  both `journal_entry_vouchers` and `general_ledger`.
- **JEV classification** (`journal_entry_vouchers.jev_classification`: `REGULAR` default / `ACCRUAL` /
  `DEPRECIATION` / `PREPAYMENTS` / `CLOSING`, `03 - alter_table/32`) — a reporting label, **orthogonal
  to `jev_type`** (SETUP/PAYMENT, which is posting mechanics). Passed to `saveJournalEntry()` /
  `POST /voucher/{id}/journal-entry` as an optional `jev_classification` field.
- **Standalone (no-DV) Journal Entry Vouchers** (`03 - alter_table/33` makes `dv_id` nullable). For
  period-end adjusting/closing entries Accounting books directly, with no Disbursement Voucher. Backed
  by `DisbursementVoucherService::{create,update,delete,post}StandaloneJev()` and new routes under
  `app/routes/voucher.php`: `GET /voucher/journal-entry/{id}`, `POST /voucher/journal-entry/add`,
  `PUT /voucher/journal-entry/update/{id}`, `DELETE /voucher/journal-entry/delete/{id}`,
  `POST /voucher/journal-entry/{id}/post` (the standalone equivalent of a DV's
  `FOR_ACCOUNTING → FOR_TREASURY` transition triggering a post). The Add-JEV form lives in
  `app/pages/journal-entry-voucher.php` (the JEV-register page, +411 lines). Deep link:
  `JournalEntryVoucher?new_jev_nca=<NCA number>` opens that Add form with **Reference No.** filled in
  (`jaf_openAddForNca()`; nothing else is prefilled) — it is where the Funding Registry's **Create JEV** row action lands.
  The JEV's **Reference No.** is an **NCA** number (it was a SARO's ID until 12-08): the dropdown is fed by
  `GET /voucher/journal-entry/ncas` (`fetchNcasForJev()`), the JEV read returns the matching live `nca`
  (`findLiveNcaByReference()`), and the NCA rows of the fund-tracking list carry `jev_count` / `jevs[]`.
- **Actual Fund Receipts on the NCA / SARO / Trust Fund / NDRRMC View Details** (12-16). `FundTrackingServices::fetchById()` calls `attachActualReceipts()`, which asks `ActualFundReceiptService::forFunds()` for the receipts of the NCA / Trust Fund / NDRRMC record
  (or of the NCAs under a SARO, Supplemental ones left out) — `actual_receipts[]`, `actual_received_total`, and (not on a SARO) `actual_receipt_status`. `fund-registry-page.php` (`fr_view()`) renders them as the
  **Actual Fund Receipts** section (receipt date, [NCA], bank credit reference no., amount, status, supporting documents, total / still-to-receive rows). A failed lookup leaves the keys out (no section, never a
  false "none"); the list does not carry them.
- **JEV register page / view.** `app/pages/journal-entry-voucher.php` lists JEVs from the new
  `fims.v_journal_entry_vouchers` view (`05 - views/02`) — one row per JEV header with its DV, book,
  and both `jev_status`/`dv_status` labels. `GET /voucher/journal-entries` now reads this view and
  accepts `jev_type` / `jev_classification` filters in addition to `fiscal_yr` / `search`. The JEV's
  own lifecycle (`DRAFT → APPROVED → POSTED`, or `REVERSED`) is distinct from its DV's; note that while
  all four statuses are seeded and badged, `postJev()` currently writes `DRAFT → POSTED` directly (no
  code path writes `APPROVED` yet — see the ERD §2.8 correction note).

**Per-Project / Per-Program ledger (2026-12-01).** `GeneralLedgerService::fetchProjectLedger()` /
`GET /general_ledger/project-ledger?account_code=` (new page section in `general-ledger-page.php`)
slices one GL account's postings by the project they belong to, for a "Per Project" print (yearly
blocks of Beginning Balance → postings → Ending Balance, same shape as the ledger-card pages above).
No posting table carries a real project FK, so the project is inferred per line: the DV's free-text
`dept_project` if set, else the SL account title it posted through, else `'Unassigned project'`; that
project string is then matched (case/space-insensitive) against `fims.project.project_name` to pull
in its `fims.program` — no match falls back to `'Unassigned program'`. Region/office comes from the
posting's responsibility center, or the DV creator's RC if the posting itself has none. This is a
best-effort join over existing free-text fields, not a first-class project dimension on
`voucher_details` — don't assume it's exact for projects whose name drifted from `fims.project`.

### 8.6 Treasury operations: Bank Management, Cash Position, Check Processing

These three modules are **ports of the separate `TREASURY` reference project**, adapted to this
repo's `fims` schema and RC-based (not department-based) scoping. Each service's header comment names
exactly which TREASURY page/service it came from and what was deliberately **not** ported (usually:
whatever needs a TREASURY subsystem — Collections, Investments, FTLA, Garnished/Expropriation
Accounts — that doesn't exist here) — read those comments before extending any of the three, they're
more detailed than this table.

| Feature | Files | Backing table(s) | Purpose |
|---|---|---|---|
| Bank Account Management | `app/pages/bank-management-page.php` + `BankManagementService.php` + `app/routes/bank-management.php` | `fims.bank_accounts` (+ `bank_account_documents`) | One row per disbursing bank account; `fund_source` is free text (no `shared.fund_sources` lookup here, unlike TREASURY); Region/Office is a Responsibility Center (`rc_id`, unenforced), not `uac.departments`. `status` (ACTIVE/DORMANT/CLOSED) is kept in sync with the pre-existing `is_active` boolean. Documents are Google-Drive links, not uploads |
| Cash Position | `app/pages/cash-position-page.php` + `CashPositionService.php` / `CashPositionSoaService.php` / `CashPositionReportsService.php` + `app/routes/cash-position.php` | `fims.cash_position`, `cash_position_activity_log`, `bank_transactions`/`soa_bank_transactions` | 4 tabs, 3 real + 1 mostly stubbed. **Dashboard** and **Position Updates** (manual entries + SOA upload — a verbatim-ported pure-PHP xlsx parser, `ZipArchive`+`SimpleXML`, no PhpSpreadsheet) and **Available Cash Balances Tracking** are fully wired. **Reports** (18 report types off one `report_type` dispatch) has daily/period/working-paper/individual-ledger/new-FY-opening-balance real against this schema; the rest (`cash_flow`, `investment`, `interest_earnings*`, `garnished`, `expropriation*`, `investment_schedule`) are **intentionally stubbed** — each needs a whole TREASURY subsystem (Collections/Investments/FTLA/Garnished/Expropriation Accounts) this project has never built |
| Check Disbursement Voucher (Check Processing) | `app/pages/check-disbursement-voucher-page.php` + `CheckProcessingService.php` + `app/routes/check-processing.php` | `fims.checks`, `check_booklets`, `check_register`, `check_cancellations`, `check_claimant_releases`, `check_claimant_email_log`, `check_region_releases`, `check_region_email_log` | 7 tabs ported from TREASURY's 7 check-processing pages: **Check Preparation** (only a `FOR_TREASURY` DV can get a check — doing so calls `DisbursementVoucherService::changeStatus()` to flip it `RELEASED`, same auth as every other caller, and then posts a **payment-settlement JEV** via `GeneralLedgerService::postPaymentJev()` — see §8.5's 2026-11-15 note — so Accounts Payable comes down and Cash moves; the bank account must have a Cash `account_code` mapped first), **Check Registry** (`check_booklets`/`check_register`, incl. the RAF inventory tab computed live from `fims.checks` rows in a booklet's number range, not stored), **Released to Claimants**, **Released to Regions/Departments** (both send real SMTP email via `App\SendEmail()`, a PHPMailer wrapper — Regions' Google-Drive attachment is still a `saveRegionDriveLink()` stub), and **Cancellation & Replacements**. All RC-scoped like Bank Management, not department-scoped |
| Bank Reconciliation | `app/pages/bank-reconciliation-page.php` + `BankReconciliationService.php` + `app/routes/bank-reconciliation.php` | `fims.bank_reconciliations`, `bank_reconciliation_cleared_items`, `fims.settings_status` (`status_for = 'bank_reconciliation'`) | One reconciliation per bank account per period: book-side GL lines matched against uploaded SOA (statement-of-account) transactions. `setCleared()` (2026-12-01) now pairs a GL line to a specific SOA line (not just a bulk "cleared" flag), with check-number-based pairing suggestions. **Approval workflow (2026-12-01):** `Draft → Prepared → Reviewed → Certified` (status rows in `fims.settings_status`, same `next_actors` JSON gate — `{"users":[…],"userLevel":"…","department":"…"}` — used elsewhere; `userMatchesActors()` + an `isSuperAdmin()` fail-closed check decide who may transition a given reconciliation); reaching `Reviewed` or `Certified` locks the record until it's returned to `Draft`. A new `PATCH`-style workflow-action endpoint in `bank-reconciliation.php` drives the transitions from the page. **Styles (2026-12-16):** the font size / weight, spacing and layout are `u-*` classes on the elements, in the markup and in the script-built rows: the form labels are `fims-label u-text-base` and the "Add:" / "Less:" lines `u-text-base` (13px, `--fs-base`; bigger than the shared 11.5px label so the worksheet is easier to read, 2026-12-16), the hints in brackets inside a label `u-text-xs`, the other hints `u-font-normal u-text-2xs u-text-muted u-normal-case u-tracking-normal`, column titles `u-text-sm u-font-bold u-uppercase u-tracking-wide u-text-muted u-mb-10`, amounts `u-tabular-nums u-text-right`, the ledger tags `BR_TAG` (`br-soa-tag` + `u-inline-block u-ml-4 u-text-2xs u-font-bold u-uppercase u-nowrap`, colour `br-soa-tag-soa` / `-manual`). The filter panel is `fims-panel-top` / `fims-panel-square` (§5); the banner's button row is the shared `app-page-header-actions`. The `<style>` keeps the colours, borders, backgrounds, the grid columns (with the 900px stacking), the ledger table's cells, the toast's position and the JEV account search's drop-down. The posted-JEV note is shown and hidden with the `hidden` attribute (`#brModule [hidden]`), because its `u-flex` would beat `style.display = 'none'`. No visible change. The three windows' close "×" is the boxed `fims-modal-close fims-modal-x` (§5), and the worksheet window has no Cancel button any more (2026-12-16): it is closed with the × (or a click outside it). |

### 8.7 Fund Tracking (SARO / NCA / Trust Funds / Supplemental)

One table, `fims.fund_tracking`, backs **4 distinct pages** filtered by `tracking_type_id` /
`is_supplemental` — know which page you're looking at before assuming a filter is missing:

| Page | Files | Filter | Purpose |
|---|---|---|---|
| SARO / NCA Tracking | `app/pages/saro-registry-page.php` + `form/saro-processing-form.php` | `tracking_type IN (SARO, NCA)`, `exclude_supplemental=1` | One tree table, no tabs: every SARO is a parent row with its NCA releases nested under it (an NCA with no SARO is a row of its own), and the Tracking Type filter (All Types / SARO / NCA — NCA is a flat list) narrows it. Columns run Date → Amount → NCA Received → Unreleased (a SARO's amount less its NCAs, calculated from the NCAs, not read from the stored `unreleased` column). The entry form opens with "What are you adding?" (SARO or NCA, `$sarTypeFirst`); choosing SARO removes the parent field (a SARO has no parent and is saved with `parent_id` null); choosing NCA shows a **SARO** field (SAROs only) for the SARO it was released under **Styles (2026-12-16):** the summary cards are `nha-sc-plain` and the View Details figure cards (`srv-stat`) have no coloured left border either; the row Actions menu is the shared `nha-tools-menu` kit of nha-fims.css (dark through `nha-tools-dark` on `#sr-root`, Delete is `nha-menu-danger`); the page `<style>` keeps the tree rows, tags, sticky Actions column, open-trigger look, View Details pieces and the toast (`sr-toast-*`), with `--fs-*` / `--fw-*` / `--lh-*` tokens. Below-zero Unreleased / Balance is `sr-amt sr-over`; the error banner uses the `hidden` attribute; the PDF export keeps its own print CSS. **Utilities (2026-12-17):** the type, spacing, layout, the muted / body / heading colours, borders and corners moved from the page `<style>` onto the elements as `u-*` classes, in the script-built HTML too: the summary row `u-flex u-flex-wrap u-gap-14` and `nha-sc-val u-nowrap`; the tree cells (first cell `u-align-top u-nowrap`, reference line `u-flex u-items-center`, tags row `sr-tags u-flex u-flex-wrap u-gap-6`, caret `sr-caret u-inline-flex … u-mr-6 u-rounded-6`, amounts `u-text-right u-nowrap`, `has-kids u-cursor-pointer`); the tags (`sr-tag u-inline-flex u-items-center u-text-xs u-font-semibold u-py-2 u-px-8 u-rounded-full u-nowrap` + the colour class `sr-tag-parent` / `-count` / `-child` / `-none`); both "+" buttons (`u-inline-flex u-items-center u-justify-center u-shrink-0 u-p-0 u-rounded-full`); View Details (stat cards `srv-stat u-py-12 u-px-16 u-border u-rounded-12`, section titles `u-m-0 u-mb-8 u-text-xs u-font-bold u-tracking-5 u-uppercase u-text-muted`, rows `srv-row u-grid u-items-baseline u-text-base` with label `u-font-semibold u-text-muted` and value `u-text-body u-break-words`, `srv-info u-grid u-border u-rounded-12`, documents `srv-doc u-flex … u-border u-rounded-10` with `u-min-w-0 u-truncate` names); the Export note; the toast (`sr-toast u-flex u-items-start u-gap-10 u-rounded-8 u-text-base …`). The class names `sr-fy`, `sr-date-tag`, `sr-num`, `sr-nca-cell`, `sr-ref-line`, `sr-xm-note`, `sr-fg-last`, `srv-sec-hd`, `srv-k`, `srv-v`, `srv-muted`, `srv-pre`, `sr-toast-msg` and the View tables' `r` are gone. Left in the `<style>`: sizes with no token (10.5 / 12.5 / 17px; 5 / 9 / 15 / 18 / 28 / 40px spacing), widths, colours / backgrounds with no utility, the row backgrounds and sticky Actions column, the tree lines, everything that changes on `:hover` / `:focus` / `:disabled` / `.expanded` / `.sr-over`, the View tables' cell rules and `.srv-row`'s columns / gap (its 640px media query changes them). The amount cells carry no `u-font-mono`: custom.js injects `td, th { font-family: "IBM Plex Sans" !important }`, so the old page mono rule never showed, and a `u-font-mono` would beat it and widen the table by 36px. Checked before / after with headless Chrome (18 states: list, expanded tree, Actions menu, over-released and scrolled, billions, View of a SARO and of an NCA, Export, error banner, empty, list load error, toast, light and dark, at 1440px and 760px): every screenshot is pixel-identical apart from the header's "Updated" clock. |
| Funding Registry | `app/pages/fund-registry-page.php` (+ the SARO / Trust Fund forms below, picked by type through `$sarLockType` / `$sarOrForm`) | tabs **All / SARO / Trust Fund / NDRRMC** (`tracking_type` SARO · TRUST · NDRRMC; an NCA is not a tab — it lives under its SARO, an OR under its Trust Fund) | One register for the whole table; the old SARO, Trust Fund and NDRRMC pages are untouched. **A Trust Fund and an NDRRMC record are the same form here — `form/trust-fund-form.php`, `window.trustFundModal.open(id?, { type: 'NDRRMC' })` (the SARO form is SARO / NCA / OR only on this page).** Part 1 General Information of that form is the funding agreement — Reference ID, Fiscal Year, Fund Source (`fund_source`: TF - NGA · TF - LGU · NDRRMC · Other External Funds; fixed to NDRRMC on an NDRRMC record, NDRRMC switched off on a Trust Fund), Funding Agency (`agency_name`, typed or picked — **a Trust Fund only: an NDRRMC record has no Funding Agency (12-08), the field is hidden, not required and `agency_name` is never sent**), Type of Funding Authority (`funding_authority_type`: MOA · Fund Transfer Agreement · Grant Agreement · Others), Document Reference No. (`document_reference_no`), Date of Agreement (`agreement_date`), Subject to Liquidation (`subject_to_liquidation`, which shows the required Liquidation Deadline, `liquidation_deadline`) and the Approved Funding Amount (`amount`); choosing Other External Funds shows **Name of External Fund** (`external_fund_name`, required then, cleared for any other source) — picked from the external funds already entered (`GET /fund_tracking/external-funds`: the distinct names on live records, no table of its own) or typed to add a new one; it also has optional **Supporting Documents** (after Remarks — drag a file or click to upload, ≤ 25MB via `POST /upload/file`, or a link for a bigger one; saved the SARO form's way: the record first, then `POST /upload/multi-upload` → `multiple_node_id` PATCHed onto it; View Details lists them); the columns come from `03 - alter_table/91` and `92` (until they are run every `fund_tracking` read fails — `baseSelect()` selects them), `FundTrackingServices::normalizeAgreementFields()` checks them (codes in `FUND_SOURCES` / `FUNDING_AUTHORITY_TYPES`; a deadline is required while subject to liquidation and cleared otherwise) and every read returns them with `fund_source_label` / `funding_authority_type_label`. The NDRRMC tab's columns are the Trust Fund tab's without the ORs; the Date column shows the Date of Agreement when there is one. Its **SARO tab** is the only one with Part 2 and the approval flow (below): it sets `$sarSaroSteps = true` before including `saro-processing-form.php`, which turns the form into two steps; `saro-registry-page.php` doesn't, so it keeps the one-step form **Cards (2026-12-16):** the summary cards of every tab are `nha-sc-plain` (a plain 1px border, no coloured left stripe) — the placeholders in the markup and `card()` in `fr_renderCards()`. |
| Supplemental Fund Tracking | `app/pages/supplemental-funds-page.php` | `supplemental=1` (`is_supplemental = TRUE`) | Flat list, no tree. **Styles (2026-12-16):** the summary cards are `nha-sc-plain` and the View Details figure cards (`srv-stat`) have no coloured left border either; the row Actions menu is the shared `nha-tools-menu` kit of nha-fims.css (dark through `nha-tools-dark` on `#sr-root`, Delete is `nha-menu-danger`); the page `<style>` keeps the filter widths, tags, sticky Actions column, open-trigger look, View Details pieces and the toast (`sr-toast-*`), with `--fs-*` / `--fw-*` / `--lh-*` tokens. Column widths / alignment are classes (`sr-th-id`, `sr-th-name`, `u-text-right`, `u-text-center`, `u-nowrap`); the error banner uses the `hidden` attribute; the PDF export keeps its own print CSS. |
| Trust Funds | `app/pages/trust-funds-page.php` + `form/trust-fund-form.php` | `tracking_type = TRUST` | One tree table, no tabs: each Trust Fund is a parent row with its Official Receipts nested under it (an OR with no Trust Fund is a row of its own); the Trust Fund form takes a typed 4-digit Fiscal Year and carries the funding-agreement Part 1 fields (see Funding Registry above) |
| NDRRMC Registry | `app/pages/ndrrmc-registry-page.php` + `form/saro-processing-form.php` (`$sarAllowedTypes = ['NDRRMC']`) | `tracking_type = NDRRMC`, `exclude_supplemental=1` | Flat list (an NDRRMC record has no parent and no children); the "+" in the NDRRMC ID header opens the form. **Styles (2026-12-16):** the row Actions menu is the shared `nha-tools-menu` kit of nha-fims.css (dark through `nha-tools-dark` on `#ndr-root`, Delete is `nha-menu-danger`); the page `<style>` keeps only the sticky Actions column, the open-trigger look and the `ndr-menu-open` lift, the table / View Details pieces and the toast (`ndr-toast-*`), with `--fs-*` / `--fw-*` / `--lh-*` tokens. The error and notice banners are shown and hidden with the `hidden` attribute (`#ndr-root [hidden]`); the column widths / alignment are classes (`ndr-th-id`, `ndr-th-desc`, `u-text-right`, `u-text-center`, `u-nowrap`). No visible change. The PDF export keeps its own print CSS. |
| Fund Sourcing Dashboard | `app/pages/fund-sourcing-dashboard-page.php` | (aggregated, no single filter) | Summary view over the whole table — `GET /fund_tracking/fund_sourcing_determination` / `/supplemental_status_summary` / `/dashboard`. Styles (2026-12-15): no inline styles except the chart-legend dots (colour from the chart data); banners use the `hidden` attribute; chart heights `fsd-ch-h190…240`, skeleton `fsd-skel-l1…l3`, fund-source dots `fsd-dot-saro/nca/trust/supp`; font sizes from the `--fs-*` tokens |
| Fund Utilization Monitoring | `app/pages/fund-utilization-monitoring-page.php`, `app/routes/fund_utilization.php`, `app/services/FundUtilizationService.php` (+ `StatusOfFundService::fetchFundStatement()` / `fundFigures()`, `StatusOfFundPrintService` `fund_label`) | the approved SAROs · Trust Funds · NDRRMC records (tabs), filtered by year / region / program / project, each with its authority, released, obligated, disbursed, balance and utilization; read-only, prints nothing — on the SARO tab, clicking a SARO row opens its composition as a table in the Status of Funds sheet's layout (PAYEE · PARTICULARS · RFA/LAA # · OBLIGATED, in the page's **Amount Unit** — Pesos / Thousand / Million, a browser-side display filter that also drives the cards, headers, table and TOTAL; `GET /fund_utilization/statement/{id}`), its header has a **Go to Report** button (shown only to a user who may open that page — `AllowListMenu('{FIMS}status-of-fund-page.php')`) that goes to `StatusOfFundPage?saro=<id>`, where `sof_openFromLink()` opens that SARO's printable statement and takes the parameter off the address (2026-12-09); the earlier PDF details dialog having been taken off on 2026-12-07 — `system_docs/modules/FUND-UTILIZATION.md` |
| Status of Funds | `app/pages/status-of-fund-page.php`, `app/routes/status_of_fund.php`, `app/services/StatusOfFundService.php` | NG Subsidy (SARO + NCA) · Trust Funds (TRUST + OR) · Corporate Receipts (CORPORATE RECEIPT budget lines) — no Supplemental source; budget lines count by Type of Fund | Registry → Status of Funds, read-only: since 2026-12-08 the page is the SARO / Trust Fund / NDRRMC register of Fund Utilization Monitoring (`GET /fund_utilization/list`, `FundUtilizationService`) and a click on a SARO row prints that SARO's Status of Funds statement as a PDF (SOF). `?saro=<id>` on the address (the Go to Report button of Fund Utilization Monitoring) opens that SARO's statement straight away. The fund-source figures below (disbursed = the RELEASED voucher linked to each SARO through `fund_tracking.dv_id`, per-program split, SARO → NCA tree) are still served by `GET /status_of_fund/overview` / `/source/{key}` but no longer drawn. No new table. See `system_docs/modules/STATUS-OF-FUNDS.md` |

`unreleased` (and `sub_program_code`) were dropped from `fims.fund_tracking` (`_assets/sql/01 - fims/03 - alter_table/41`, destructive: the values were lost);
`unreleased` NUMERIC(18,2) is back (`03 - alter_table/47`, backfilled by `48`): on a SARO it is its **balance** — the SARO's amount less every live NCA released under it —
which the API (`FundTrackingServices::refreshSaroUnreleased()`) saves and keeps up to date whenever a SARO or one of its NCAs is added, changed or deleted
(Excel imports included); it is NULL on every other record and a request can't write it. The SARO / NCA Tracking page still works its Unreleased column out
from the SARO's NCAs, which comes to the same figure.
The record's number and title columns are `reference_id` (was `reference_number`) and `description` (was `name`), renamed by `03 - alter_table/45`, which also
brought back `sub_program` VARCHAR(225) (the API reads and writes it; the SARO entry form's Sub-Program picker — a SARO only — saves the chosen `fims.sub_program` code in it, and no other page lists it yet). The SARO / NCA Tracking page labels them **SARO ID** and **Description**. A record's `date` is **typed in**: the SARO entry form (SARO, NCA and Supplemental) has a required Date, sent on add and update, and its
Fiscal Year is a typed 4-digit year too (no longer a pick-list). A request that sends no date — the Trust Fund and OR forms have no Date field — is dated
the day it is created; the Excel imports keep a date their sheet carries and default to the import day.

Backing services: `fund_trackingServices.php` + `app/routes/fund_tracking.php` (`/fund_tracking/*` —
also `/import` and `/import-trust-fund` for spreadsheet ingestion). `fims.fund_tracking` declares
**no FOREIGN KEYs at all**; `validateReferences()` checks every id/code in code instead. Two lookup
tables feed it: `fund_tracking_type` (`fund_tracking_type_id`: SARO/NCA/TRUST/OR/NDRRMC — Supplemental is
**not** a tracking type but the boolean `fund_tracking.is_supplemental`, don't confuse the two) via
`fund_trackingTypeServices.php` + `app/routes/fund_tracking_type.php`. **There is no Nature of Fund on a
fund-tracking record any more** (2026-12-08): `nature_of_fund_id` was dropped by
`02 - alter_table/94` (after `93` added `is_supplemental` and backfilled it from the old SUPPLEMENTAL
nature); the `nature_of_fund` lookup table, `nature_of_fundServices.php` and
`app/routes/nature_of_fund.php` still exist as a standalone CRUD but nothing in fund tracking reads them.
The Reference No. is generated by the API for every new record (`<PREFIX>-<FISCAL YEAR>-<NNNN>`, e.g. `SARO-2026-0001` — `FundTrackingServices::nextReferenceNumber()`); the forms show it and the user can **change** it (12-10; the API refuses a number another record already has). A **new** record's form already SHOWS the number it would get (`refPreview()` → `GET /fund_tracking/next-reference`, `previewReferenceNumber()`; looked up when the type / Fiscal Year is known and again when either changes; nothing is reserved) and sends it back as `reference_id` + `reference_suggested`; `create()` re-checks it under the advisory lock and issues the next free one if it was taken meanwhile (`reference_replaced`, and the form says so in a toast). A number typed over the shown one goes as `reference_id` alone and is kept as typed (`referenceTaken()` → 400 if it is another record's), and the lookup stops overwriting it. A saved record never looks up a number and sends its number only when it was changed (it cannot be blanked); no year yet / lookup failed → the field stays empty and the API generates the number on save. A second lookup, **Agency**
(`fims.agency` — source agency of a fund tracking record) via `agencyServices.php` +
`app/routes/agency.php`, is referenced from `fund_tracking.agency_name` **by name, not id** (the
lookup table is for picking a value, the column stores the string).

**Part 2 — Fund Allocation and Assignment + Draft → For Approval → Approved / Returned** (a SARO, a Trust Fund and an NDRRMC record — the Funding Registry's SARO / Trust Fund / NDRRMC tabs; the text says “SARO”, read it as “the fund”).
`FundTrackingAllocationService.php` holds all of it; `FundTrackingServices::prepareSaroSave()` calls it from `create()` / `update()`, and
`app/routes/fund_tracking.php` adds `GET /project-budgets` and `GET /projects-held` (full contract: `app/routes/README.md`; tables and rules:
`system_docs/ERD/README.md` → "SARO Part 2"). What to know before touching it:
- **Allocated Amount = the fund's remaining balance (12-08)** — a form-only rule (no API change): in `saro-processing-form.php` and `trust-fund-form.php` the FIRST project card that has no saved amount fills in the fund's Amount (`syncAutoAlloc()`, flag `a.auto`) and follows it until the user types their own; later cards start blank; saved amounts (0.00 too) are left alone. The other way round, a change the user makes in a card sets the fund's Amount to the total of the projects (`syncAmountFromAllocs()`; a cleared / 0 total leaves it alone; the auto-fill itself never triggers it, so no loop). Allocating deducts nothing, so the Part 2 summary has no "Remaining"; the COB cap and the "projects ≤ Amount" check are unchanged.
- **Storage** — `fims.fund_tracking_allocation` (`01 - table/61`): one row per project (`project_code`, `approved_budget` snapshot, `allocated_amount`), replaced as a set on every save that sends `allocations`. It is a new SQL file — run the installer. **There is no approval flow / status for a SARO, Trust Fund or NDRRMC record (removed 12-10)** — the Draft → For Approval → Approved / Returned flow, its seed (`04 - seed_data/44`) and its `settings_status` rows are no longer used by any code; `fund_tracking.status_id` is never written or read for these funds.
- **Approved Budget (COB)** = the project's **Approved Amount** (`budget_line_items.suggested_amount`, not revised) of the Approved requests of the SARO's fiscal year across every office and fund group — `CobService::sourcesAndUses()` grouped by project code. It is read live (`cobBudgets()`), snapshotted on the row, and returns `null` (so a save with amounts is refused with a message) when the COB can't be read.
- **Rules live in one place — `prepare()` / `missingPart1()`**, called by `FundTrackingServices::prepareSaroSave()`: a save that **sends `allocations`** is strict (≥ 1 project, each amount that is given ≤ that project's Approved Budget, total ≤ the SARO Amount / Approved Funding Amount) and a NEW fund must also have Part 1 complete (a Trust Fund / NDRRMC record's Part 1 is the funding agreement); a save that sends none is as lenient as the API always was. The kind of a record comes from its tracking type (`kindOfTypeCode()`; wording from `kindLabel()` / `amountName()`). The client's `status_id` and `save_as` are ignored for all three.
- **No status gate anywhere** — RFA charging, Status of Funds, the JEV link, Fund Utilization, Fund Adjustment and the registry's summary cards all take every saved SARO / Trust Fund / NDRRMC record (the old `approved_only` option, `approvedOnlyCond()` and the `approval_status` list filter are gone).
- **Registry summary cards** — `fund-registry-page.php` calls `GET /fund_tracking/fund_sourcing_determination` (every record counts; no status). The cards and the tab count badges — one endpoint — follow the Fiscal Year range. Which cards show follows the open tab (`fr_renderCards`): **Total Records** on every tab, plus all three kind cards (SARO / Trust Fund / NDRRMC) on All, or only that kind's card on its own tab.
- **Create JEV on an NCA row** (Actions menu, `fr_toolsCell` → `fr_createJev(ref)`; moved from the SARO row to the NCA row on 12-08 — the JEV is for the NCA): goes to `JournalEntryVoucher?new_jev_nca=<NCA number>` (see §8.5, standalone JEVs). Shown on an NCA row (the NCA tab, or an NCA under a SARO) that has no JEV yet (`jev_count` 0 / not sent), and a SARO no longer needs a JEV before an NCA can be added under it (the NCA "+" always shows), and only to **the Accounting Department and the admin** (12-08): the page computes `$_fr_canCreateJev` → `FR_CAN_CREATE_JEV` in its PHP prelude — the logged-in user's office is `fims.responsibility_code.rc_code` = `35-074-0000000-031` (`uac.users.rc_id` `012` here; compared by rc_code, not rc_id), or the user is the admin (the built-in administrator, or a level list holding -1). FMD does not get it by being FMD, and an Accounting user still sees View Details only otherwise (`FR_CAN_MANAGE` is a separate rule). Fails closed. It only hides the menu item; the JEV page / API keep their own permissions.
- **Who may write (12-07)** — the **Financial Management Department** (rc_code `35-074-0000000-032`, rc_id `013`) **or the admin / superadmin** (`FundTrackingAllocationService::canManageFunds`); everybody else only reads. (There are no approvers any more — the approval flow was removed 12-10.)
- **Trust Fund / NDRRMC form** (`form/trust-fund-form.php`, only when the host sets `$tfSteps` — the Funding Registry does): the same stepper / cards / `allocSend()` / documents-before-save as the SARO form below, with `tf-` ids; its `makeCombo` has `destroy()` / `redraw()` so a removed project card takes its picker with it. Fund Utilization and Fund Adjustment list every fund.
- **Form** (`form/saro-processing-form.php`, only when `$sarSaroSteps`): stepper, one card per project via `makeCombo`, Part 2 is sent only when `allocSend()` says so (a new SARO always; a saved one only once Part 2 was touched), documents are uploaded **before** the save (`uploadDocs`) so they travel with it, and the SARO's `project_code` / `sub_program` are the first allocation's.
- A Trust Fund and an NDRRMC record use the same allocation table. The separate Funding Authority & Agreement Registry mock-up (funds other than a SARO — `system_docs/mockups/funding-authority/`) is still **not built**.

**Fund Adjustment and Realignment** (modify a released SARO / Trust Fund / NDRRMC authority and its projects' fund assignment, with approval; never touches the COB).
`FundAdjustmentService.php` + `app/routes/fund_adjustment.php`; tables `fims.fund_adjustment` / `_line` / `_attachment` (`01 - table/62`) and the `AUTHORITY` type of the SARO ledger (`02 - alter_table/90`) — run the installer. The UI is **its own page** (menu *Fund Adjustment and Realignment*: `views/FundAdjustmentAndRealignmentPage.php` → `app/pages/fund_adjustment_and_realignment_page.php`, `fad_` / `fad-*`; header, register, form and details modal in the one file, with its own toast). Until 12-08 it was the second tab of `budget-revision-page.php` (`form/fund-adjustment.php`, now deleted); that page holds only the Budget Amendments again. The form has **two kinds** (12-09): *Fund Realignment*, and *Increase / Reduction in Funding Authority* — one form for both, whose direction is the **sign of the amount** in Part 3 (12-16, replacing an Increase | Reduction switch: `-50,000` is a reduction, `50,000` an increase; `fad_syncDir()` keeps `FAD.type` = what is stored, `INCREASE` / `REDUCTION`, in step with it and the form sends the size of the amount, so the API, the ledger rows, the list badges and the type filter are unchanged). Full contract: `app/routes/README.md`; model and rules: `system_docs/ERD/README.md` → "Fund Adjustment and Realignment". What to know before touching it:
- **Nothing original is rewritten.** A project's assignment under a funding = its base (SARO Part 2 rows, or the funding's own `project_code`) + the SUM of `delta` of APPROVED adjustment lines; the funding authority = `fund_tracking.amount` + the SUM of the `AUTHORITY` rows of `saro_transaction`. Never `UPDATE fund_tracking.amount` or a Part 2 row for an adjustment. `chargedBySaro()` must keep excluding `AUTHORITY` rows (they are not RFA charges), and anything new that computes a SARO balance must add `authorityBySaro()`.
- **One place for the rules** — `check($d, $exceptId, $strict)`: a draft is lenient, submit / approve strict, and approve re-runs it on live data inside the transaction with the funding row `FOR UPDATE` (a funding that moved since it was filed answers `409` / `422`). Approvers are FMD + superadmin (`canReview()`); the row flags `can_edit … can_return` come from the service, the page only obeys them.
- **The Funding Registry's View Details shows it (12-09).** `FundTrackingServices::fetchById()` → `attachFundAdjustments()` ← `FundAdjustmentService::registryView($id)` (an Approved SARO / Trust Fund / NDRRMC record only; a failed lookup — table 62 missing — just leaves the read as it was): `authority_adjustment` / `funding_authority`, each allocation's `adjusted` / `rfa_used` / `current_assignment`, a `from_adjustment` row for a project reached only through an adjustment, and `fund_adjustments[]`. In `fund-registry-page.php` (`fr_view`) the Part 2 table grows **Adjusted · Used by RFAs · Current Fund Assignment** columns only when something changed (`revised`; keys absent → unchanged), a **Funding Authority (revised)** stat appears next to the amount when an increase / reduction was approved (the stat above it stays the original amount), and a **Fund Adjustments & Realignments** section lists each approved request with before → after per project. The register's list rows and `allocated_total` are untouched.
- **RFA use comes off the project (12-09).** A project's current fund assignment = its base (Part 2 / `project_code`) + the approved adjustment deltas − what the approved RFAs charged to the SARO have used of it: `BudgetAllocationService::chargedByProject($saroId)` sums each live RFA's `requested_amount` lines per project block, for the RFAs whose charge is in the SARO ledger (so a Draft RFA, a CBA, a deleted or reversed RFA, another SARO's RFA and a block with no project are not counted). Only a project the SARO already has is reduced — a charge on any other project is ignored, so it can never make a project "belong" to the SARO (that would sidestep the one-funding rule). `assignmentMap()` returns `charged` too; the form's cards show "₱X used by RFAs" and a tooltip; the strict checks, the saved lines' `current_assignment` / `revised_assignment` and the From / reduction pickers all use the net figure. A project can go negative (an RFA over-used it): the From side then does not offer it. Trust Fund / NDRRMC: nothing is charged.
- **One funding per project (12-09, widened 12-10).** A project that already belongs to another funding *of ANY type — a SARO, a Trust Fund or an NDRRMC record* (12-10, user: a project that already has a fund tracking cannot be selected for a SARO, Trust Fund or NDRRMC; before that only the same type counted) — Part 2 row, a legacy `project_code`, or given by an approved adjustment of that funding; any status of the other funding counts, a deleted one does not) cannot receive funds: `projectsHeldElsewhere()` feeds `fundContext().elsewhere`, the To / increase pickers leave those projects out, and `check()` refuses them for a draft too (`422`, naming the other funding). A project this funding already has is never blocked. **The Part 2 of the SARO / Trust Fund / NDRRMC forms holds to the same rule** (the user said yes to it, 12-09): the one implementation is `FundTrackingAllocationService::projectsHeld($exceptFundId)` — `prepare(..., $kind, $fundId)` refuses a held project on a save / submit (a project already in the fund's own saved Part 2 is not refused, so an older duplicate does not lock the fund), `GET /fund_tracking/projects-held?except_id=` feeds the forms' Part 2 project pickers (`loadHeld()` in `saro-processing-form.php` / `trust-fund-form.php`; a failed read offers everything — the API still refuses), and `FundAdjustmentService` delegates to it. The adjustment-line leg is left out when table 62 has not been run (`to_regclass`, so no failed statement inside a transaction).
- **Styles (2026-12-17).** The page `<style>` keeps only what nha-fims.css has no class for; the type, spacing, layout, the colours with a token (`--sec` / `--subtle` = `u-text-muted`, `--red-txt` = `u-text-danger`, `--afims-heading` = `u-text-heading`), the borders and the corners are `u-*` classes on the elements, in the HTML the script builds too (combo options, Part 2 cells, document rows, the details modal). Inline styles are gone: **New Fund Adjustment** is `nha-btn-hdr nha-btn-hdr-green`, and the toast is `fad-toast` / `fad-toast-{success,error,warning}` with `u-*` classes (it lives on the body, so its rules aren't under `.nha-root`). Left in the `<style>`, on purpose:
  - **sizes with no token**: 11.5 / 12.5 / 13.5px type, 5 / 7 / 9 / 18 / 22px spacing, the 7px `--rs` corner;
  - **grid columns** (they change at 767px / 900px), so the grids carry only `u-grid`;
  - **borders / colours that change with a state**: `.fad-in` (`:focus`), `.fad-cell` (`.is-key`), `.fad-card` (`.is-from` / `.is-to`), `.fad-doc-x` (`:hover`), and `.fad-cell-v`'s weight (`.is-empty`).

  The document rows' inputs carry no padding / size utility (`.fad-doc .fad-in` makes them smaller), and the file input has no font size (the old 12px never applied: another rule made it 13px). Gone: `fad-acts`, `fad-v-hd`, `fad-step-sub`, `fad-intro` margins, `fad-opt`, `fad-stat-note`, `fad-docs`, `fad-foot-note`, `fad-cell-k`, `fad-type-tabs`, `.full` (→ `u-col-span-full`), `.num` (→ `u-text-right u-tabular-nums`), `.when`. Checked before / after with headless Chrome: 16 states (list, form realignment / increase-reduction / open dropdown / error / documents, details with history and the Return box, toasts; light and dark) at 1440px and 760px, every screenshot pixel-identical.
- **Never in a page: a bare `'/path'` literal as a URL.** The sub-folder shim rewrites them; the partial builds URLs from `FAD_BASE` (`Config('API.FIMS_URL')`) in template literals / after a `+`.
- **`.nha-btn` beats the `hidden` attribute** (it sets `display:inline-flex`) — the partial carries `.nha-btn[hidden]{display:none}` for the details footer; do the same for any button you hide that way.

**Funding Agency** (`app/pages/funding_agency_page.php`, view `FundingAgencyPage`; client spec 12-09: "create data agency that connect with the SL and GL" + the UACS department list).
`AgencyServices.php` + `app/routes/agency.php`; table `fims.agency` (+ `acronym` — `02 - alter_table/95`; `coa_account_id`, `sl_code`, `fund_cluster` — `96`; the UACS Code was added by 95 and **dropped by `98 - agency_drop_uacs_code.sql`, 12-10 — nothing ever read it**, so run 98 AFTER deploying the API) and seed `04 - seed_data/48 - agency_funding_agencies.sql` (the client's 20 funding agencies — DPWH, DOTR, Pasig LGU, PCSO, HUDCC, OPAPRU, DENR, CAAP, OCD, NGCP, MIAA, Freeman Financial Group, NG SUBSIDY-CISFA, Ayala Land Inc., Primelux Holdings Development Inc., Tahir Foundation-Mayapada Group, Various Donations, National Government Center Housing Development Project, PEA, PINATUBO; it REPLACES the old seed 47 = the 40 UACS departments, and on a database that ran 47 it retires those rows: deleted, or kept Inactive when a fund record names one; **it also generates each agency's GL / SL** — GL = Accounts Payable `2-01-01-010`, SL = a new sub-ledger under it titled with the agency name, same rules as `AgencyServices::create()` `auto_ledger`; an agency that already has a GL / SL is left alone, an unused same-title sub-ledger is reused, so a re-run adds nothing) — **run alters 95 + 96 and seed 48 BEFORE deploying the API, alter 98 AFTER it** (the register, the import resolver and the agency save read the new columns). Contract: `app/routes/README.md` → agency.php; table: `system_docs/ERD/README.md`.
- **No tables of its own — the GL / SL come from the chart of accounts by account code** (the user's correction after a first draft with `agency_gl_account` / `agency_sl_account` link tables, which alter 96 drops). Agency / Fund Cluster → General Ledger = a chart account whose code has **4 segments** (`1-06-03-010`, `fims.agency.coa_account_id`) → Subsidiary Ledger = its child with the **5th segment** (`1-06-03-010-01`, `fims.agency.sl_code`, which holds an `account_id` like `vendors.sl_code` does). One GL and one SL per agency, both optional. `AgencyServices::checkLedgers()` enforces the shape (and that the SL is a child of *that* GL; Active; only when the account is new or changed); `glOptions()` / `slOptions()` feed the form's two pickers. New sub-ledgers are made on the Chart of Accounts page (*Add Sub-Ledger*) **or, since 12-10, right in the agency form** like the Vendor form (a title + *+ Create Sub-Ledger Account* → `POST /accounting/sl/create`, the next `GL-NN`, then it is picked). The GL pick list puts **Accounts Payable (`2-01-01-010`) first, tagged Recommended** (`AgencyServices::glOptions()`, `RECOMMENDED_GL_CODE`) — a suggestion in the list, **and a NEW agency's form opens with it already picked** (changeable / clearable; Edit never defaults it). **A new agency also gets its own sub-ledger (12-10, user request)**: when it is saved with a GL and no SL the page sends `auto_ledger: true` (+ `sl_title` if a *New Sub-Ledger Title* was typed) to `POST /agency/add`, and `AgencyServices::create()` creates the next `GL-NN` under the GL, **titled with the agency name**, and links it as the agency's `sl_code` — in one transaction with the agency (`ledgerFor()`); an Active same-title sub-ledger of that GL that no agency/vendor holds is reused instead (delete + re-add makes no duplicate). The API alone also defaults to Accounts Payable when `auto_ledger` comes with no GL. Without `auto_ledger` (Trust Fund form's new agency, importers) no account is created; **the sample-data seed 48 does the same thing in SQL for its 20 agencies** (a `DO` block), so a fresh install already has them linked.
- **The agency name is still the key of `fund_tracking.agency_name`** (text, no FK), so renaming an agency rewrites those rows in the same transaction and deleting one that a fund record names is refused. `FundTrackingServices::resolveAgencyName` (Trust Fund import) matches the name **or the acronym**.
- **Seed 48 adds, it does not duplicate** — an existing agency with the same name (case-insensitive) is kept as it is; only the missing ones are inserted (list order), and the earlier 40 UACS departments are retired by exact name. Re-runs add nothing (tested on a throwaway Postgres: fresh install, re-run, a database that ran the old seed 47).
- **Page conventions** — everything prefixed `fag_` / `fag-`; the agency form is the only window (Add / Edit / Delete): level 1 agency + fund cluster, level 2 the GL picker, level 3 the SL picker (off until a GL is picked; a new GL empties it); row actions are `nha-btn-act` buttons (no plain `<button>` in a table cell — custom.css turns it into a pill); both pickers are the page's own typeahead (a picker that already holds a pick lists everything again on focus); both ids are always sent on save so that emptying a picker clears it; escape every API string (`fag_esc`).

### 8.8 Pricing Requests

`app/pages/pricing-page.php` + `form/pricing-request-form.php` + `readone/pricing-request-readone.php`
+ `PricingRequestService.php` + `app/routes/pricing_requests.php`. Fund Sourcing Division requests,
keyed by `project_code`; day-count fields and a total are computed client-side and saved as sent;
attachments are an uploaded object-storage key or a pasted link. **The backing tables
(`fims.pricing_requests`/`pricing_request_attachments`) have no SQL file anywhere in this repo — see
§7.6.** Don't rely on this feature working against a fresh install until that's fixed.

### 8.9 Printing & document branding

**`PrintService.php`** (`app/routes/print.php`, `POST /print/{doc}`) is the shared pipeline behind
every printed form — one registry (`PrintService::DOCS`) maps a doc code to its own
`<Doc>PrintService` (wording/layout) plus an optional DOCX generator script
(`scripts/gen_<form>_docx.js`, Node + the `docx` package):

| Doc code | Service | Notes |
|---|---|---|
| `CBA` / `CAF` | `CbaPrintService` / `CafPrintService` | CAF reuses the CBA layout |
| `RFA` | `RfaPrintService` | |
| `LAA` / `LAAREQ` | `LaaPrintService` / `LaaRequestPrintService` | `LAAREQ` is the release request's memo layout |
| `FTLA` / `FTLAREQ` | `FtlaPrintService` / `FtlaRequestPrintService` | `FTLAREQ` reuses `LAAREQ`'s memo layout |
| `CFA` | `CfaPrintService` | Funding-request memo, the shared memo layout |
| `MEMO` | `MemoRequestPrintService` | The originating unit's (non-FMD) memo request, same shared memo layout |
| `PO` / `PR` | `PurchaseOrderPrintService` / `PurchaseRequestPrintService` | |
| `IAR` | `IarPrintService` | |
| `LV` | `LvPrintService` | |
| `JEV` | `JevPrintService` | A4 landscape |
| `DV` | `DvPrintService` | **`pdf_only`** — an official PDF form filled directly, no HTML/DOCX layout or letterhead |

Every non-`pdf_only` doc renders through one path so preview/PDF/DOCX can't drift: `html()` → preview
(`app/pages/readone/print-preview-readone.php`) and the Dompdf-rendered PDF; the DOCX script reads the
same `model()` payload. `GET /print/resolve-signatory` looks up the current holder of a signatory
role for the form's signature block.

**`LetterheadLayoutService.php`** (`app/routes/letterhead.php`, `/letterhead/{doc}`) stores a
per-document-code default header/footer layout (`fims.letterhead_layout` — freely positioned logo/
brand/seal/title items + a footer line, in px on a 630px-wide reference header that each form scales
to its own paper width). "Save as default header" in the print preview writes a row; deleting it
("Restore original") falls back to the built-in `_shared/DocumentBranding.php` banner. Not every doc
code registered in `PrintService::DOCS` necessarily has a matching data-entry page yet (e.g. `LV`,
`FTLA`) — the print registry can be ahead of the feature it prints.

**File uploads**: `app/routes/file_upload.php` (`/upload/single-upload`, `/upload/multi-upload`,
`/upload/file`) is the one shared object-storage upload endpoint several of the modules above
(Pricing Request attachments, Bank Management documents, Budget Request supporting docs) are meant to
funnel through — see `GlobalService::uploadFileToStorage()` (§5) for the underlying primitive.

### 8.10 Platform utilities (not page-backed)
| Feature | Files | Purpose |
|---|---|---|
| Notifications | `app/routes/notifications.php` + `app/services/NotificationService.php` | Notification hub on `uac.notifications` / `uac.notification_reads`: recent / count / mark-read / mark-all-read / send (super admin only). Raised from code with `NotificationService::toUser(...)` etc. — see **§8.11**. Consumed by the shared notification bell (`_shared/notification.php`). The old `app/lib/NotificationManager.php` is legacy and no longer used by the routes |
| Swagger generation trigger | `app/routes/service.php` | `GET /Service` — generates OpenAPI docs via `ApiService` |
| Generic CRUD template | `app/routes/crud.php` + `app/services/crudServices.php` | **Dead code — see §7.4** |

> Full current API surface for `user-access`, `department-management`, `position-management`,
> `vendor`, `purchase-order`, `chart_of_accounts`, and `responsibility_center` routes is kept in
> **`app/routes/README.md`** — read it before calling or extending any of those endpoints; it's more
> current than this guide for exact HTTP verbs/paths. The newer modules in §8.5–§8.9 are not yet
> covered by that file — read their service header comments instead.

### 8.11 Notifications (bell + optional real-time push)

**Storage** (`_assets/sql/00 - uac/02 - alter_table/06 - notifications_hub.sql`): `uac.notifications`
(`id`, `type`, `target`, `subject`, `body`, `link`, `from_system`, `sender_id`, `event_key`, `created_at`)
and `uac.notification_reads` (one row per user who has read a notification). A partial unique index on
`event_key` makes a repeated event a no-op.

**Audience** — a notification is addressed with `type` + `target`; there are no other types:

| `type` | `target` | Who sees it |
|---|---|---|
| `all` | `all` | everyone |
| `system` | `uac.systems.system_id` | users with a level assignment for that system |
| `user` | `uac.users.user_id` | that user |
| `userlevel` | `uac.user_levels.user_level_id` | users assigned that level |
| `office` | `uac.offices.office_id` | active members of that office |
| `usergroup` | supervisor's `user_id` | users who report to that supervisor |

**Raise one from business code** (`app/services/NotificationService.php`) — static helpers that never
throw (they return the new id, or `null` when de-duped or failed):

```php
NotificationService::toUser($userId, "Program {$code} created", "{$name} was added to Programs.",
    '/ProgramPage', ['event_key' => "program-created:{$code}"]);
// also: toAll, toSystem, toUserLevel, toOffice, toUserGroup
```

`link` must be a relative same-origin path (anything else is dropped). `event_key` is optional; use a
stable key so retries don't notify twice. Example in use: `ProgramService::create()` notifies the creating
user.

**API** (`app/routes/notifications.php`, all behind `$jwtMiddleware`): `GET /notifications/recent`,
`GET /notifications/count`, `POST /notifications/mark-read`, `POST /notifications/mark-all-read`,
`POST /notifications/send` (super admin only). The browser sends `X-Authorization: Bearer ew.API_JWT_TOKEN`.
`_shared/notification.php` builds its base URL from `Config('API.FIMS_URL')` and strips a trailing `/api`
before appending `/api/notifications`, so it works whether or not the config value ends in `/api`.

**Delivery:** the bell polls `/recent` every 30 s (and on tab focus) — polling is the guarantee. After an
insert, `NotificationService` also publishes to EMQX (`POST {EMQX.API_URL}/api/v5/publish`, topic
`app/notifications/{type}/{target}`) when `EMQX_API_URL` and `EMQX_API_KEY` are set; the browser client
(`_shared/mqtt-notification.js`) then triggers an immediate refresh. With EMQX off or unconfigured,
nothing breaks — notifications just arrive on the next poll. After a local action the page can refresh at
once with `window.NotificationManager?.updateNotifications()` (done in `program-page.php`).

**EMQX:** the `emqx` service in `docker-compose.yml` (`README-Docker.md` has setup and the API key steps).
`EMQX_API_URL` must point at the REST port `18083`, not the MQTT port `1883`.

**Known gaps:** `app/lib/NotificationManager.php` and its include in `app/global.php` are legacy and can be
removed; `mqtt-notification.js` hard-codes `wss://localhost:8084/mqtt` and `/node_modules/mqtt/dist/mqtt.min.js`
returns 404, so push is not active yet and the bell relies on polling; there is no retention job for old rows.

### 8.12 Administration Fee

Accounting SRS v4 §2.1.2.7 (Administration Fees Dashboard) / §2.1.2.8 (Administration Fee Collections Processing). NHA charges
an administration fee on the released project billings; Accounting picks the billings, FMD approves them, and the fee is
collected from the **NHA Corporate Fund** through an Admin Fee DV.

| Piece | Files | Backing table(s) |
|---|---|---|
| Billings (one table, no tabs) | `app/pages/admin-fee-page.php` (page `AdminFeePage`) | `fims.admin_fee_billings` — one row per billing DV (`dv_id` UNIQUE) |
| Rates | `app/pages/admin-fee-rates-page.php` | `fims.admin_fee_rates` — a percent + status; **one Active rate** (partial unique index `uq_admin_fee_rates_one_active`) |
| Service / API | `app/services/AdminFeeService.php` + `app/routes/admin_fee.php` (`/admin-fee/*`) | migration `_assets/sql/01 - fims/01 - table/57 - fims_admin_fee.sql` (default rate 3%, MC 2016-050) |

**Flow** (row `status`):

1. **Select Billing DVs** (Accounting) — the modal lists DVs that are `RELEASED`, draw from an RFA with project blocks
   (the DV's own `rfa_allocation_ids` → `budget_allocation_project` — **not** `budget_allocation.dv_id`, which only points at the RFA's
   latest DV, so it would hide the earlier billings of a partly used RFA), ticked as a **Project billing voucher** (`disbursement_vouchers.is_billing` BOOLEAN — the checkbox under Particulars on the DV form, `02 - alter_table/97`; it replaced the old `particulars ILIKE '%billing%'` rule, backfilled by that migration),
   are not Admin Fee DVs themselves (`admin_fee_id IS NULL`), and are not in the table yet. Picked DVs become **DRAFT** rows. The fee is computed **when the row is added** — billing amount × the Active rate —
   and stored on the row (`rate`, `fee_amount`, plus `trust_fee` / `subsidy_fee` split by the RFA lines' `type_of_fund`: TRUST FUND =
   trust, everything else = subsidy). A later rate change does not alter existing rows. Accounting can **Remove** a DRAFT row.
2. **Submit all to FMD** (Accounting) — every DRAFT row → **FOR_FMD**.
3. **FMD** — Approve / Disapprove each row (disapprove needs remarks; **Undo** until sent). The choice is held in `fmd_decision`;
   **Submit all to Accounting** (only when every FOR_FMD row is decided) sets `status = fmd_decision` → **APPROVED** / **DISAPPROVED**.
   Accounting can Remove a DISAPPROVED row so its DV can be picked again.
3b. **Create RFA** (FMD, 2026-12-21) — an APPROVED row with no live Admin Fee DV, no live FTLA memo and no RFA yet (`af_needsRfa()`) gets the
   row action **Create RFA** (`af_createRfa()`). The fee is paid from the project's fund, so it first asks `GET /admin-fee/billings/{id}/rfa-seed`
   (`AdminFeeService::rfaSeed()`, FMD only): the billing's **parent CBA** — the one CBA the billing DV's RFA block(s) drew from
   (`budget_allocation_project.parent_allocation_id`) — and the fee spread over that CBA's budget lines in the proportion the billing's RFA requested
   them (60 / 40 → ₱1,800 / ₱1,200 of ₱3,000; rounding remainder on the largest line). **It follows the login** (user decision 2026-12-21): the CBA is
   preset only when the logged-in user's office can see it — the same office scope as the form's CBA list `GET /budget_allocation/all`
   (`GlobalService::resolveBudgetReqRcFilter()` → `requesting_rc_id` in the user's office and the offices under it; superadmin / no office: every CBA).
   The list is never widened, so for an FMD user the billing's CBA (another office's) is not preset: the form opens straight away (no message box;
   the seed's `note` is not shown) with ONE **COE Account** block holding the fee (`?coe=1&amount=<fee>` → `cbaModal.open(null, {directCoe, requestedAmount})`,
   the Petty Cash path): a direct draw from the office's own approved COE budget line — no CBA, since a CBA is project-based (CO) — and FMD picks the
   account (test data: FMD's BP-002, 5-02-99-990, created under an FMD login since a budget takes the office from its creator). Otherwise it redirects to
   `RfaLaaMemoRequestPage?open=new&cba=<id>&cbalines=[{budget_line_item_id, amount}]&payee=<NHA Corporate Fund>&desc=…&afee=<id>` — the same handoff as
   Petty Cash Fund → Create RFA: `memo-req-page.php` `mrq_openFromUrl()` → `window.cbaModal.open(null, {parentCbaId, lineAmounts, payeeName, description,
   hideChecklist})`. The shared `form/budget-allocation-form.php` (2026-12-21, opt-in options): `parentCbaId` presets the type RFA and one block on that
   parent CBA like `?type=RFA&parent_cba_id=` (`cbaBoot()`), `lineAmounts` replaces the default "Requested Amount = the CBA's whole Available Balance"
   on that CBA's lines (`baaRefreshCbaAmount()`, a line not listed gets 0), and the opener's payee / description are re-applied after the CBA's own
   autofill (`cbaApplyOpenerPayeeAndDescription()`; the "Autofilled from CBA" hint is hidden). No Requirements Checklist. When the billing's RFA drew from
   no CBA or several, or one the user's office can't see, the form opens with the COE Account block holding the fee. FMD checks it and submits it (For Review → the memo
   review chain → Approved); the requesting office is FMD's own RC.
   **Fix (2026-12-21), every memo-request modal:** Submit threw "Cannot set properties of null (setting 'disabled')" after the confirmation and sent
   nothing, because `cbaModal.open()` moves the button bar into `#cba-modal-foot`, outside the `<form>` (since commit dbafa29f, 2026-12-17), and
   `cbaOnSubmit()` looked the button up with `this.querySelector()`. It now uses `document.getElementById('submit_cba_btn')`. On save `mrq_onMemoSaved()` calls `PATCH /admin-fee/billings/{id}/rfa`
   (`AdminFeeService::linkRfa()`: FMD / superadmin only, row APPROVED, no live DV / memo / RFA yet, the allocation a live RFA not linked to another
   billing) → `admin_fee_billings.rfa_allocation_id` (migration `02 - alter_table/109`, partial unique index = one RFA per billing; a deleted RFA
   counts as none, so FMD can raise a new one). The row's status cell shows **RFA no. · status**, or *Awaiting FMD's RFA* (`af_feeRfa()`).
   **Notification (2026-12-21):** when that RFA gets its final approval, `BudgetAllocationService::process()` (after the COMMIT, RFA only) calls
   `AdminFeeService::notifyRfaApproved($id, $userId)`: if the RFA is a billing's `rfa_allocation_id` and the billing is still APPROVED with no live
   Admin Fee DV and no live FTLA memo, every active Accounting user (RC 012, `NotificationService::toRc()`) gets "Admin fee RFA approved: «RFA no.»"
   — "FMD's RFA … for the admin fee of billing DV … (₱fee) is Approved. Open Administration Fees → Collect Admin Fee to create the Admin Fee DV." —
   linking to `AdminFeePage`; the approver is left out, `event_key` `afee_rfa_approved:<allocation_id>`. Never throws, never blocks the approval.
4. **Collect Admin Fee** (Accounting, APPROVED rows without a live DV; the modal's **RFA No. (FMD)** column shows FMD's RFA and its status, the billing DV's RFA beneath) — two options:
   - **Create Admin Fee DV** — exactly **one** ticked row whose RFA from FMD is **Approved** (several ticked, or the RFA missing / not Approved → an alert, `af_continueDv()`).
     Redirects to `Voucher?admin_fee=<id>`. `voucher/form.php` reads the parameter itself (`vf_bootAdminFee()` at the end of its script →
     `vf_openForAdminFee(id)`; `voucher.php` is unchanged) and fills the New DV form from `GET /admin-fee/dv-data/{id}`: payee
     **V-SB-005 NHA Corporate Fund** (locked, with its address / TIN), amount = the fee (editable), particulars naming the billing DV and RFA,
     **FMD's RFA for the fee, locked** (`dv-data` `rfa_locked` → `vf_selectAdminFeeRfa()` sets `vf_adminFeeRfaLocked`: no remove button on the chip,
     the RFA search disabled; the form's own ceiling check applies), the **Book** = the billing DV's book, section B = **one account line**
     (the entry's debit account, on that RFA, amount = the fee, editable — `vf_rfaBreakdownRows()`); deductions can be added.
     A **legacy** Admin Fee DV (made before 2026-12-21, its billing has no FMD RFA) keeps the billing DV's RFA, not locked, and the fee does not use its balance.
     Saving with another amount sets the billing's `fee_amount` to it (trust / subsidy kept in proportion — `syncDvLink($dvId, $id, $amount)`).
     **Entry (CPA-approved 2026-12-02) — one source of truth.** `AdminFeeService::entryFor($id, $amount, $deductions)` builds it once:
     Dr the billing DV's account (`app_settings.admin_fee_debit_account` = `BILLING`, e.g. 1-04-03-020 Work-in-Process) /
     Cr `admin_fee_credit_account` 2-01-01-010 as the payee's SL under it (2-01-01-010-05 AP – NHA Corporate Fund); Dr = the DV amount, one Cr per deduction (its account, else the type's), AP = the net; in the
     billing DV's SETUP JEV book; the payee is `admin_fee_payee_vendor_code` = V-SB-005 (`payee()`). Settings seeded by migration
     `02 - alter_table/83` (the constants in `SETTING_DEFAULTS` are only fallbacks). `DisbursementVoucherService::prepare()` forces that
     vendor, entry (`lines`), account and book on every create / update of an Admin Fee DV — whatever the client sends — and saves it as
     the SETUP JEV. Everything reads that saved entry: the New DV preview (`vf_renderAcctPreview()`), the DV view (`vr_rfaBreakdownHtml()` /
     `vr_acctEntryHtml()` for `dv.admin_fee`), Accounting's editor (`vje_syncAutoLines()` leaves an Admin Fee DV as saved — no auto AP line),
     the print (`prp_dvEntriesWithObligation()`) and the GL posting. Release makes the normal payment JEV (Dr AP – Corporate Fund / Cr Cash).
     4-02-02-340 Management Fees is on the DV only as a deduction (the Corporate Fund's own receipt entry is not built — PROCESS-FLOW §12). Empty "Other"
     deductions (no rate, 0.00) are dropped on save for every DV (`prepareDeductions()`); migration 83 also deleted the old ones and moved
     the unposted Admin Fee DVs (vendor, account, SETUP lines, book). The trust / subsidy split stays on the billing (`trust_fee` /
     `subsidy_fee`) and the DV card. The row then shows **In DV**, and **Collected** once the DV is `RELEASED`.
   - **Create FTLA Request Memo** — one or more ticked rows. Redirects to
     `CheckDisbursementVoucherPage?ftla_request=1&amount=&particulars=&subject=&type=ADMIN_FEE_FUND_TRANSFER[&rfa=]`
     (`rfa` only when every ticked billing has the same RFA — FMD's RFA for the fee when the billing has one, else the billing DV's). That page embeds `ftla-page.php` as its **FTLA Preparation** tab;
     `ftlreq_openFromUrl()` clicks that tab (`#cpTabNav [data-cp-tab="ftla"]`, a no-op on the standalone `FtlaPage`), then
     `ftlreq_open(prefill)` → `ftlreq_selectRfa()` opens the memo filled in. The memo can be saved — see **FTLA Request Memo** below.
     The link also carries `admin_fee_ids`; **Submit to Treasury** links those billings in the same transaction
     (`AdminFeeService::linkMemo()` → `admin_fee_billings.fund_transfer_id`, migration `02 - alter_table/70`; APPROVED, no live Admin Fee DV,
     no other live memo, Accounting / superadmin only — any failure rolls the memo back). A linked billing leaves Collect Admin Fee
     (`af_freeApproved()`), shows **In FTLA** (FTLA no. · status) and **Collected** once the FTLA is COMPLETED; `validateDvLink()` refuses
     an Admin Fee DV for it. A CANCELLED FTLA frees them: every query joins the FTLA with `status <> 'CANCELLED'`, the link is kept.

**FTLA Request Memo** (`ftla-page.php`, prefix `ftlreq_`; `FtlaService::saveMemo()` / `getMemo()` / `memoDefaults()`; migration
`_assets/sql/01 - fims/02 - alter_table/69 - fund_transfers_add_memo_request.sql`)

- A memo is saved as a **Draft FTLA** in `fims.fund_transfers`, marked by the new `memo_status` column (NULL = ordinary FTLA,
  `DRAFT`, `SUBMITTED`) plus `memo_submitted_at` / `memo_submitted_by`.
  - The page has one button, **Submit to Treasury** (Save Draft was removed on request) → `POST /ftla/memo?submit=1`: creates the
    FTLA (via `create()` with `status: DRAFT`) and sets `memo_status = SUBMITTED` in one step; the memo is locked (form read-only,
    a later save is refused). The FTLA stays **DRAFT** so Treasury can complete it (debit account, DVs) with Edit in the FTLA form.
  - The API still supports a draft memo (no `?submit=1` → `memo_status = DRAFT`; `POST /ftla/memo/{id}` updates it with its own
    UPDATE, since `update()` would move a DRAFT to FOR_REVIEW), but the page never sends one.
- Field mapping: date → `transfer_date`, amount → `transfer_amount`, particulars → `purpose`, Credit Account → `to_bank_account_id`,
  FOR / THRU / subject / signatory → `for_name` … `signatory_position_memo`, RFA / LAA → `rfa_id` / `laa_id` (looked up by number) plus
  `signatories.rfa_number / rfa_date / laa_number / fiscal_year` (the same keys the FTLA form reads).
- **Type** (required select): `REGIONAL_FUND_TRANSFER` or `ADMIN_FEE_FUND_TRANSFER` ("Admin Fee Fund Transfer", added to
  `FtlaService::TRANSFER_TYPES` and to the label maps in `ftla-page.php` / `readone/ftla-readone.php`). Default from
  `GET /ftla/memo/defaults` by the user's RC (`GlobalService::getUserRcId()`): Accounting `012` → Admin Fee, else Regional; a `?type=` in
  the link wins. The server only accepts those two (anything else → the default). The FTLA form keeps a record's type on Edit.
- Required: FOR — Name, FOR — Title, Particulars; Amount > 0 to save (page `ftlreq_validate()` and server).
- **RFA Number** is a search picker (`ftlreq_renderRfaDropdown()`, like the voucher form's) that lists only RFAs with a remaining
  balance; a prefilled RFA from the Admin Fee link is kept even when fully used. LAA / RFA options:
  `GET /ftla/allocations?type=RFA|LAA` (`FtlaService::getAllocationOptions()`) — every Approved allocation, **not** office-scoped
  (Accounting / Treasury request no RFAs, so `/budget_allocation/list` would be empty for them); RFAs carry `budget_amount` /
  `paid_amount` / `remaining_balance` from `DisbursementVoucherService::rfaBalances()` (same rule as the voucher picker). The FTLA form
  (`form/ftla-form.php`) uses the same route. Before this both pages called `budget_allocation/variance/list`, which never existed (401).
- There is no memo list on the page (removed on request): a saved memo appears in the FTLA list as its Draft FTLA and cannot be
  reopened in the memo form. `GET /ftla/memo/list` and `GET /ftla/memo/{id}` exist but are not used by the page.

**DV integration** — same pattern as the payroll-remittance DV (`DeductionRemittanceService`), plus the RFA rules:

- Links: `disbursement_vouchers.admin_fee_id` (FK → `admin_fee_billings`, added in migration 57) marks an Admin Fee DV and keeps its billing
  even after a cancel (history, so no unique index); `admin_fee_billings.disbursement_voucher_id` is the billing's **live** DV.
- `DisbursementVoucherService` reads `admin_fee_id` from the body (`$fields['_adminFeeId']`); `AdminFeeService::validateDvLink()` in
  `create()` / `update()` (row APPROVED, not in another live DV, not in a live FTLA memo, FMD's RFA exists and is **Approved**, the DV's RFAs = exactly
  `[rfa_allocation_id]`; a legacy billing editing its own existing DV with no FMD RFA passes as before);
  `syncDvLink($dvId, $id, $amount)` after the insert / update (sets both links; a DV amount different from the fee becomes the billing's
  `fee_amount`, `trust_fee` / `subsidy_fee` scaled in proportion); `releaseDv()` on cancel and delete; `forDv()` in `fetchById()` (`$row['admin_fee']`,
  restored by `vf_loadExisting()` with the RFA kept locked).
- **The fee uses FMD's RFA** (2026-12-21): the Admin Fee DV draws from it like any DV. Every RFA balance sum filters with
  `AdminFeeService::spendsFromSql($dv, $rfaExpr)` = `admin_fee_id IS NULL OR <rfa> = the billing's rfa_allocation_id` instead of the old bare
  `admin_fee_id IS NULL`: `priorPaymentsForRfa()` (→ `rfaBalances()`, the DV / FTLA RFA pickers, the ceiling), `linkRfas()` and the delete
  re-derive (so FMD's RFA's `budget_allocation.dv_id` becomes the Admin Fee DV), the line-item disbursement sum in the DV's RFA detail, and
  `BudgetAllocationService::markRfaFullyUtilized()` / `rfaDisbursedTotalSql()`. `checkAmountAgainstRfas()` checks the amount against FMD's RFA
  (`usesFeeRfa()`); only a **legacy** Admin Fee DV (on the billing DV's RFA, no FMD RFA) is still skipped and left out of that RFA's paid amount
  and `dv_id`. `ProjectCostingService` / `PettyCashFundService` still leave every Admin Fee DV out (not project cost, not petty cash).

**API**

```
GET    /admin-fee/rates                      rates + permissions
POST   /admin-fee/rates   PUT /admin-fee/rates/{id}       add / edit a rate (Accounting)
GET    /admin-fee/billings                   the table: rows (+ the Admin Fee DV no. / status, FMD's RFA fee_rfa_id / fee_rfa_number / fee_rfa_status), totals, Active rate, permissions, payee
GET    /admin-fee/available-dvs              Select Billing DVs (?search=&program_code=&released_from=&released_to=)
POST   /admin-fee/billings                   add DRAFT rows {dv_ids}           DELETE /admin-fee/billings/{id}   remove (DRAFT / DISAPPROVED)
POST   /admin-fee/billings/submit            Accounting: every DRAFT → FOR_FMD
POST   /admin-fee/billings/{id}/decide       FMD: {decision: APPROVED | DISAPPROVED | '' (undo), remarks}
POST   /admin-fee/billings/return            FMD: every FOR_FMD row decided → APPROVED / DISAPPROVED
PATCH  /admin-fee/billings/{id}/rfa         FMD: {allocation_id} — link the RFA just raised for an APPROVED billing's fee (memo-req-page.php ?afee=); 403 for others
GET    /admin-fee/billings/{id}/rfa-seed    FMD: what Create RFA opens the form with — {parent_cba_id, parent_cba_number, lines: [{budget_line_item_id, amount}], fee_amount, note};
                                             parent_cba_id only when the caller's office can see that CBA; 403 for others
GET    /admin-fee/dv-data/{id}               the Admin Fee DV form fill for one APPROVED billing with an Approved FMD RFA: rfa_allocation_ids = [that RFA], rfa_locked (Accounting)
GET    /admin-fee/schedule                   read-only Administration Fee Schedule of one fund for a period (?program_code=&sub_program_code=
                                             &from=YYYY-MM&to=YYYY-MM; default this quarter, max 24 months) — plan AFEE-SCHED-1210, see below
GET    /admin-fee/schedule/export            the same schedule as an .xlsx download, JSON {success, filename, mime, data base64}; extra
                                             params: expenses (Less: Admin Expenses, ≥ 0; ignored while hidden), prepared_/reviewed_/certified_ name + position

FTLA Request Memo (app/routes/ftla.php, registered before /ftla/{id}):
GET    /ftla/allocations?type=RFA|LAA        Approved RFAs / LAAs for the dropdowns (RFA: + budget / paid / remaining)
GET    /ftla/memo/defaults                   the Type options + the user's default (RC 012 → ADMIN_FEE_FUND_TRANSFER, else REGIONAL)
POST   /ftla/memo   POST /ftla/memo/{id}     save the memo as a Draft FTLA; ?submit=1 = Submit to Treasury (locks it)
GET    /ftla/memo/{id}   GET /ftla/memo/list one memo / the memos (?memo_status=&search=&page=&page_size=) — not used by the page
```

Administration Fee Schedule (`AdminFeeService::schedule()` + `scheduleXlsx()`, 2026-12-10; steps 1–3 of plan AFEE-SCHED-1210).
On `admin-fee-page.php` the header button **Export Schedule (.xlsx)** opens a modal: fund (the `funds` list of `GET /admin-fee/schedule`),
period (quarter + year, or Custom months), admin expenses, three signatories (name + position, kept in localStorage
`fims.adminFee.scheduleSignatories`; default positions Sr. Corporate Accountant / Chief Corporate Accountant / Division Manager, BAPD);
"Download (.xlsx)" calls the export route and saves the base64 file as a blob. The modal is 90% of the screen
(`u-modal-w-90 u-modal-h-90`, split body: the form left, a **live preview** right). The preview re-reads `GET /admin-fee/schedule` when the fund
or period changes (debounced; a late answer for an older choice is dropped) and redraws on every expenses / signatory keystroke, with
the same rows, columns, labels and footnotes as `scheduleXlsx()` (`af_xRender()` — change both together). Zoom 100% / 75% / Fit to width.
Sheet styles: the shared `.nha-xls*` classes in nha-fims.css (Excel look: header fill D9E1F2, grand total FFF2CC, Arial). It rebuilds BAPD's Excel schedule "Administration Fee of «fund» / For the period …":
- **Fund** = program › sub-program for now (`program_code`, `sub_program_code`; Accounting still has to say what a "fund" is). `funds` lists
  the program / sub-programs that have billings.
- **Months**: every month of the period, each with its lines (billing DVs *released* that month, any row status) and a subtotal; an empty
  month is still listed. **Prior**: billing DVs released before the period that FMD approved within it, or that FMD disapproved (no
  available fund — carried until collected).
- **Line**: date (release), JEV no. (the billing DV's own SETUP JEV), DV no., check no. (`fims.checks`), RFA, SARO (`fund_tracking.dv_id`),
  region (billing office → project office → first RFA's office; district → its region), payee, project, particulars, amount (gross),
  fee (`fee_amount`; `below_rate` when under gross × rate), with_fund (APPROVED) / no_fund (DISAPPROVED), remarks (status, FMD remarks,
  Admin Fee DV, FTLA memo).
- **Totals**: period, prior, total; `to_collect` = the with-fund total (admin expenses are deducted at export time).
- **xlsx** (`scheduleXlsx()`, `XlsxWriter`, one sheet "Admin Fee Schedule", A4 landscape fit-to-width, frozen below the header):
  title + "For the period …" → 15-column header (row 4) → per month a label row, its lines (or "No transactions") and "Total «Month»"
  → "ADDITIONAL (FROM PRIOR PERIODS)" when there are prior lines → TOTAL DISBURSEMENTS FOR THE PERIOD, Less: Admin Expenses,
  ADMIN FEE TO BE COLLECTED (= with-fund total − expenses) → footnotes (MC 2016-050; below-rate note; pending-lines note) →
  Prepared / Reviewed / Certified correct signatories. Filename "Admin Fee - «fund» - «period».xlsx". xlsx only (no PDF).
- **Hidden for now** (2026-12-14): `AdminFeeService::SHOW_ADMIN_EXPENSES = false` — the modal hides the admin expenses field, the preview and the file leave out the "Less: Admin Expenses" row, `?expenses=` is ignored, and ADMIN FEE TO BE COLLECTED = the with-fund total. `GET /admin-fee/schedule` returns the flag as `show_expenses`; set the constant to `true` to bring all three back.

**Who may act** — by office (`uac.users.rc_id`, `GlobalService::getUserRcScope()`), **not** by user level, the same as the DV chain:
Accounting RC `012` selects, submits, removes, maintains the rate and creates the DV; FMD RC `013` approves / disapproves and sends back;
a superadmin (user level `-1`) can do everything. Opening the two pages is the usual PHPMaker page permission (User Level Management).

**Gotchas**

- "Submit all to FMD" / "Submit all to Accounting" act on **every** row in that status, not per user or per batch.
- The FTLA Request Memo is not a transfer: a non-settlement FTLA can only reach `SUBMITTED_TO_ACCOUNTING` when it pays a DV
  (`FtlaService::submitPaymentJev()`), so the money itself still moves through the Admin Fee DV (paid by check or by an FTLA).
- Migration `02 - alter_table/69` must be run before the memo code is deployed — without `memo_status` every memo save fails.
- A memo's Draft FTLA can be cancelled from the FTLA list like any FTLA; there is no memo delete.
- The "billing" check is the `disbursement_vouchers.is_billing` flag (the DV form's **Project billing voucher** checkbox), not the particulars text. It is never saved TRUE on an Admin Fee or remittance DV. Project Costing's "Billing" badge reads the same flag.
- The PHPMaker scaffold of both pages (controller / model / view / menu / lang / `userlevelsettings`) is generated in PHPMaker — don't hand-write it.
- Not yet built from the SRS: the dashboard / report per year · program · region · project (§2.1.2.7).
- Empty / failed load: the table says "No data available." ("… for the selected filters"); a failed `GET /admin-fee/billings` goes through
  `af_showNoData(reason)` — empty table with the reason, rate line "not available", action buttons hidden — instead of staying on "Loading…".

### 8.13 Project Costing (Monitoring)

Read-only cost accumulation per **Program › Sub-Program › Region › Project** (added 2026-12-02). No tables of its own; the PHPMaker scaffold
(`views/ProjectCostingPage.php`, menu 978 under Monitoring) was generated by the team.

| Piece | Files |
|---|---|
| Page | `app/pages/project-costing-page.php` (root `#pc-root`, prefix `pc_`): KPI cards, filters (fiscal year, program, region, search), tree table, project modal with tabs |
| API | `app/routes/project_costing.php`: `GET /project-costing/filters`, `GET /project-costing/summary` (tree + totals), `GET /project-costing/project/{code}` |
| Service | `app/services/ProjectCostingService.php` |

- `projectRows()` runs a few grouped queries keyed by `project_code` and merges them: budget (approved lines, `BudgetLineBalanceSql::revisedExpr()`; "approved" = `APPROVED_LINE_SQL`, the same rule as COB Monitoring's
  `CobService::conditions()`: a CO / project line once `budget_req.program_submitted_at` is set, a COE line when `budget_req.status_id` = Approved.
  Before 2026-12-15 it needed status Approved, so a CO-only request (status stays Draft) showed no Approved Budget; the fiscal-year filter uses the same rule),
  RFA / LAA (`blockRowsSql()`: Approved, not-deleted allocation blocks, amount = Σ `requested_amount` of `line_transaction`), DVs (`dvShareSql()`:
  each live DV × each block it cites, `ratio` = the block's share of the DV's blocks, `share` = gross × ratio; Admin Fee / CANCELLED / REJECTED left out,
  DRAFT not counted), posted GL cost (`costAccountSql()`: 5-… and 1-… except 1-01 / 1-03; DV JEVs × ratio + standalone JEVs with `general_ledger.project_code`),
  % Accomplishment (`physical_pct`, `DISTINCT ON` the latest SWA per project, `InfraIarService::overallPct()`).
- Region: `project.rc_id` → first RFA's `requesting_rc_id` → the budget request's `rc_id`, then `regionOf()` (district → parent region, regional → itself, else Central Office).
- `buildTree()` sums every level; `publicNode()` adds `physical_pct` (weighted by RFA / LAA).
- `project()` = the modal: allocations (amount / used / released / balance), DVs (gross / net, link `Voucher?dv=`; the API still returns `project_share`, but the DV Billings tab no longer shows it — column removed 2026-12-10), JEVs with lines, SWAs with items.
- The modal's four tabs are paged on the browser side (2026-12-10): `project()` still returns every row; `pc_pane(tab)` slices `pc.detail[tab]` by
  `PC_PAGE_SIZE` (RFA / LAA, DV Billings, JEVs 10 per page; Accomplishment 5 SWA cards) and adds the shared pager (`nha-pag-wrap` / `nha-pag-btn`,
  "Showing x–y of n", ‹ 1 2 ›). A JEV and its lines count as one row. The tab labels keep the full counts; opening a project resets every tab to page 1.
- No RC scope: every logged-in user sees every project. No export yet.
- `projectRows()`, `blockRowsSql()`, `dvShareSql(bool $liveOnly = true)` and `costAccountSql()` are public: the Project Subsidiary Ledger (§8.14) reuses them
  (`dvShareSql(false)` keeps CANCELLED / REJECTED DVs, whose posted entry and reversal net to zero).

### 8.14 Project Subsidiary Ledger

Read-only, system-generated subsidiary ledger per project (added 2026-12-03). No tables of its own, no schema change; the PHPMaker scaffold
(`views/ProjectLedgerPage.php` including `app/pages/project-ledger-page.php`, menu, user-level settings) is created by the team.

| Piece | Files |
|---|---|
| Page | `app/pages/project-ledger-page.php` (root `#pl-root`, prefix `pl_`): KPI cards, filters (fiscal year, book, program, region, accounts all / cost, search), tree Program › Sub-Program › Region › Project › Account, account postings on click, Print ▾ Per Project / Per Program preview with Excel (ExcelJS) |
| API | `app/routes/project_ledger.php`: `GET /project-ledger/filters`, `GET /project-ledger/summary` (tree + totals, accounts without lines), `GET /project-ledger/project/{code}` (accounts with lines) |
| Service | `app/services/ProjectLedgerService.php` |

- `linkSql()` = `(gl_id, project_code, ratio, link)`: tagged lines (`general_ledger.project_code`, ratio 1, link `tagged`) UNION ALL the untagged
  lines of a standalone JEV (no DV) whose tagged lines are all of one project (ratio 1, link `jev`; e.g. the Accounts Payable credit of an Infrastructure
  recording JEV, where migration 02/69 tags only the WIP / CIP lines, so the project's entry balances; added 2026-12-04) UNION ALL untagged lines of a
  DV's JEVs joined to `ProjectCostingService::dvShareSql(false)` summed per (dv, project). Admin Fee DVs are excluded there. Standalone JEVs without any
  `project_code` never match.
- `accountRows()`: per (project, account) `beginning_net` (fiscal_yr < FY), `debit` / `credit` (fiscal_yr = FY), all × ratio; `lineRows()`: the year's lines of one
  project; the running balance (`balance_net`) is built in PHP. Book filter on `general_ledger.book_id`; cost accounts via `costAccountSql()`.
- Project names / program / sub-program / region come from `ProjectCostingService::projectRows()` (its program / region / q filters); a project with postings
  but no costing row is named from `fims.project` (Central Office) when no program / region filter is set.
- The page caches each project's detail per (FY, book, accounts); Print fetches every project shown, four at a time.
- Not included: standalone JEVs with no project (no Project field on the JEV form yet), `fims.opening_balances` (per account, not per project).

### 8.14a Expense Processing

**Added 2026-12-04.** Read-only. It is one list of the expense transactions, DVs and JEVs, each with where it is in its chain. There
are no tables of its own and no schema change. The team creates the PHPMaker scaffold: `views/ExpenseProcessingPage.php`, which
includes `app/pages/expense-processing-page.php`, plus menu item 993 and the user-level settings.

| Piece | Files |
|---|---|
| Page | `app/pages/expense-processing-page.php` (root `#ep-root`, prefix `ep_`). Stage KPI cards: In Process, For Payment, Paid / Posted, Total; clicking one sets the stage filter, labelled **Status**. Filters: fiscal year (defaults to the latest), status (the stage), expense group 5-01 … 5-05, book, date range, search. A client-paged table (20 rows) with Open DV (`Voucher?dv=`) / Open JEV (`JournalEntryVoucher?view_jev=&status=`). Excel (ExcelJS) of every filtered row. The Type (DV / JEV) filter was removed 2026-12-14; the table still shows a Type column, and the API still accepts `kind` |
| API | `app/routes/expense_processing.php`: `GET /expense-processing/filters`, `GET /expense-processing/list` (rows + totals per stage) |
| Service | `app/services/ExpenseProcessingService.php` |

**What counts as an expense:** a debit on a 5-… account.

**DV rows:** one row per DV.
- **Which DVs:** a DV is listed when its SETUP JEV has a 5-… debit line. (Accounting creates that JEV when it saves the DV's entry; it
  is a draft JEV until the Department Manager posts it.)
- **Before Accounting has made the entry:** the DV header's `account_code` decides.
- **Amount:** the sum of those 5-… debits, or the gross amount when there is no entry yet.
- **Account:** the largest of those debit lines.
- **On the row:** the SETUP JEV no. / status, the check (not CANCELLED / VOIDED), the FTLA whose `dv_numbers` lists the DV, and the
  PAYMENT JEV (`dv_id` = the DV, or `doc_ref_no` = that FTLA).

  None of these become rows of their own, so nothing is counted twice.

**JEV rows:** standalone JEVs (`dv_id IS NULL`) that have a 5-… debit line.

**Stages:**
- DRAFT;
- IN_PROCESS (every other in-chain status);
- FOR_PAYMENT (DV FOR_TREASURY);
- PAID (DV RELEASED / JEV POSTED);
- CANCELLED (DV REJECTED / CANCELLED, JEV REVERSED).

**SQL:** `rowsSql()` builds the rows. It was checked against rollback-only test rows; a DV whose header is 5-… but whose entry debits
WIP is left out, because the entry wins.

---

### 8.14 Financial Schedules

`app/pages/financial-schedules-page.php` (shell `views/FinancialSchedulesPage.php`; routes `app/routes/financial_schedules.php`; `FinancialScheduleService`; sidebar Reports). The schedule of ONE account, like the General Ledger but grouped by **responsibility center and project**. Filters: Account (searchable; an account that has sub-ledgers is not offered), Fiscal year (the schedule is as of its last day, or today for the current year), As of, Book (**Consolidated** = every book, the default). The amount of a project is the net balance (debit − credit) of the account and its sub-ledgers on `fims.general_ledger` up to the as-of date — so **only POSTED / approved JEVs count** (a pending JEV is not in the ledger). One line per SWA / donated asset (a JEV without one falls back to its project code, then to the JEV particulars); the label data (project code / name, contractor, location, contract, area, TCT) is read live from the record. A project **transferred out** of the account (transfer JEV approved) is not listed there, only in the account it went to. "Print Preview" prints the same schedule. A GRAND TOTAL is always shown.

Layouts (`fsc_tableHtml()`): the **general** layout is PROJECT/LOCATION | CONTRACT (contractor, and under it the SWA's contract) | AMOUNT under sector → office; **Work-in-Process sub-ledgers** (1-04-03-020-01…-05) and **Construction in Progress** accounts: NAME OF PROJECT | LOCATION | CONTRACTOR | CONTRACT | the as-of month (`Dec-26`), sector (short name, e.g. Region 10) only, totals in the first column; **Investment Property** (1-05-01-010 / -020): PROJECT | DATE (completion date = date acquired, not the JEV date) | LOCATION | AREA | TCT NO. | COST; **Merchandise Inventory** (1-04-01-010-01 / -02) and **Property and Equipment for Distribution** (1-04-02-090-01 / -02): the boxed PROJECT CODE | PROJECT | AREA IN SQM / UNITS | TOTAL COST, **looped by book** (the service returns `books[{name, groups}]` for these accounts; Consolidated = one block per book, CISFA spelled out) then sector → office → project, like the old "Schedule of Merchandise Inventory".
### 8.15 Merchandise Inventory: Project Reference, Sales Register, Sales Adjustment (LIBIS)

**Project Reference (MOA).** Infrastructure list → Actions → *Upload MOA/Transfer* (`form/infra-moa-form.php`, `InfraIarService::moaRead/moaSave`): the **Reference Number** (required, **unique** — compared case-insensitively on `LOWER(TRIM())`; a clash answers only "Already existed") plus the MOA document (upload or link). Saved in `statement_work_accomplishments.reference_number` / `moa_node_id` (`02 - alter_table/85`). It is the **Project Code shown on WIP / CIP / MI / PED / Fixed Assets / Investment Property and the Financial Schedules**, and the **link to LIBIS** (it must equal the LIBIS `project_code`, e.g. `C92`). The *original* project code stays on the JEV lines. A transfer (and the For Transfer card of WIP / CIP) needs the MOA; the first upload notifies the users with level Accounting Officer (deep link opens the project's transfer window). On Merchandise Inventory the Project Code is editable (Edit) until the project has a Sales Register (`withSalesRegister()`; the server refuses with 409).

**LIBIS** (`LibisSalesService`, `routes/libis_sales.php`, key/base in the git-ignored `.env`: `LIBIS_API_BASE`, `LIBIS_API_KEY`, sent as Bearer). Endpoint `GET /fims/lot-sales` (page, limit ≤ 1000, `project_code`; ~70,000 rows, ~5 s a call, no server-side status filter). Rows are cached 5 minutes per project in the temp dir. Never use the jsonb `?` / `?|` operators in app SQL (the DB layer reads `?` as a placeholder).

**Sales Register tab** (`merchandise-inventory-page.php`, `?tab=SALES`): the project code is required before anything is listed (`GET /libis-sales/register`). Rows = `awarded` lots grouped by `common_code`; a row missing area / price per sqm / total selling price is *Loss*, the others *Ready for take-up* (auto-selected when the project is chosen). *Record selected awards* → `POST /libis-sales/proforma` (read-only Project / Book / Region from the project's Merchandise Inventory record; **the entries are pre-filled and ALL editable** — Dr **1-03-01-270 Installment Sales Receivable** = the total selling price, Cr the project's account (**1-04-01-010-01 Land / -02 Building**) = the awards' **area × the project's Cost Per Sqm / Unit**, Cr **4-02-02-160 Sales Revenue** = the difference (a negative difference becomes a Debit); each row has a searchable account, Debit / Credit amounts, + Add row, balance; particulars "Cost of Sales: N accounts; X sq. m.") → `POST /libis-sales/record` creates the standalone JEV (sent for approval), tags every line with the project's **original** project code and its `rc_id`, and saves ONE row in `fims.merchandise_inventory` (`60 - fims_merchandise_inventory.sql`): `type_of_merchandise` = `SR-AWARDED`, `total_no_accounts`, `total_area`, `total_selling_price`, `common_codes` (JSONB, hides the lots from the list), `swa_id`, `project_code`, `jev_id`. A project code that matches no Merchandise Inventory record is refused with the warning "The Project Code X does not exist in the Merchandise Inventory." (`unmatchedCodes()`), on both steps. `record()` accepts `entries[{account_code, debit, credit}]` (active posting accounts, Debit = Credit); the batch's stored cost (`merchandise_inventory.total_selling_price`, which the Ledger Card reads as the Cost) is what the JEV credits to the inventory account. **Limits** (`exceedsCapacity()` / `capacityOf()`, checked by `proforma()` and `record()`; `GET /libis-sales/register` returns `capacity` {area, recorded, remaining, amount_left, cost_per_unit} and `lot_areas`): the selected awards' area may not exceed the project's Area / Units left (its area less the awards recorded, plus the cancellations), and their cost (area × cost per sqm) may not exceed the Total Amount left; the page shows a SweetAlert warning when the user clicks *Record selected awards* and does NOT open the pro-forma.

**Sales Adjustment tab** (`?tab=ADJUSTMENT`, `GET /libis-sales/adjustments`): derived from the LIBIS rows like the old module (`deriveAdjustments()`): `CANCELLATION` (status cancelled), `PRICE_INCREASE` / `PRICE_DECREASE` (a `price_area_changes` entry whose `old_principal_amount` differs from the current total selling price), `AREA_INCREASE` / `AREA_DECREASE` (`old_area` vs `area_sqm`; no amount). Without a project code LIBIS is browsed one page (1,000 rows) at a time; with one, the whole project. Filters: searchable Project Code / Adjustment Type (default Cancellation) / search; five cards. **Only cancellations can be recorded** (the others are list only — their accounting is not decided): tick cancellations of ONE project (else a warning) → `POST /libis-sales/cancel-proforma` / `cancel-record`: **Debit = the project's inventory account (read-only), Credit = accounts the user picks** (balanced); particulars "To cancel sales taken up for {project} due to change of lot assignment"; saved as `type_of_merchandise` = `SR-CANCELLATION`. **Amount of a cancelled award** = its total selling price, else area × price per sqm, else area × the project's *cost per sqm* (LIBIS sends no price for cancelled awards); an award without an amount gives the warning "There is no cancellation amount for X."

**Ledger Card** (Merchandise Inventory → Actions → Ledger Card, `GET /infra-iar/ledger-card`, opens the print preview directly): first line = the project as transferred (transfer JEV, disposable area, project cost), then one line per recorded batch whose JEV is APPROVED / POSTED — awards reduce the balance, cancellations are shown in parentheses and **add back** (`miDispositions()`, `sign`). The list's Area/Units and Total Amount show the balance; Cost per sqm stays the project's. The Financial Schedules (MI / PED layouts) are posted-GL based; a Sales Register / cancellation JEV is tied to its project through `merchandise_inventory.jev_id → swa_id`.

### 8.16 Asset Disposal (`asset-disposal-page.php`)

The items the Property Inventory System (PIS) **dropped** — status of the item **5 Dropped: Disposed · 6 Dropped: Destroyed · 7 Dropped: Donation · 8 Dropped: Transfer** — are brought into the books here. Ported from the old *Asset Disposal & Transfer* (Property Records side). Service `AssetDisposalService`, routes `app/routes/asset_disposal.php`, JS prefix `adp_`.

**No table of its own** (the user rejected an `asset_disposal_entries` table). A transferred item stays an **item of `fims.property_records.line_transaction`**: its `SERV` becomes 5-8 and it carries the disposal details — `DISP_PROMPT` (1|2) · `DISP_COST` · `DISP_MONTHLY` · `DISP_PRIOR` (prior year's depreciation = 12 months at the monthly rate, capped) · `DISP_BOOK` · `DISP_CARRY` / `DISP_SELL` / `DISP_GAIN` · `DISP_AT` · `DISP_JEV` (the JEV id once created) · `DISP_NEW` (the transfer added the item to the property records — a row of its PO, or its own `DISP-<inv_id>`) · `DISP_PREV_SERV`. Manual JEV = items with `DISP_PROMPT` and no `DISP_JEV`; Disposal Entries / Disposed Assets = those with one. Edits of the item's description / End-User / date / property number go to `ITEMDESC` / `PROCURED_BY_DEPT` / `DATEACQD` / `PROPNO`, the center to `RCCODE`. Always read the item JSON with `jsonb_typeof(...) = 'array'` guards and never the jsonb `?` operator.

**Source.** `GET {PIS_API_BASE_URL}/inventory_by_status?SERV=5..8` with the donations' token (`PIS_DONATION_TOKEN`, git-ignored `.env`), cached 5 minutes per status in the temp dir; only **TYPENO 1** (PAR; 2 = ICS is never shown, for the donations too) and only the PPE accounts **`1-06-…`** (the semi-expendable `5-02-…` items are not in the register). Depreciation to date: 90% of the cost over 60 months from the acquisition date.

**Tabs.**
- **Pending Entries** (`GET /asset-disposal/pis-entries`): status cards, searchable Status / Category filters, search; columns Property No. · Description · Category · Date Acquired · Acq. Cost · Accum. Depr'n. · Book Value · End-User (**the code `PROCURED_BY_DEPT`**; the PIS sometimes sends "undefined" → the department code `DEPTCD`) · Status · **Transfer**. A transferred item leaves the list.
- **Transfer window** (`POST /asset-disposal/transfer`): everything that is saved can be edited — Description, End-User, Acq. Date, Property Number, **Book Value** (≤ Acq. Cost), and for **Prompt 2** Acq. Cost, Monthly Depr'n., Depreciation Expense (prior year's); **Select Prompt**: *Prompt 1 (JEV 1 – Reclassification & Lot Allocation)* saves Total Carrying Value + Total Selling Price (Gain on Sale = book value ÷ carrying value × selling price unless typed), *Prompt 2 (JEV 2 – Sale Finalization & Gain/Loss)* saves only the Appraised Value / Gain on Sale. The **Responsibility Center** is the PIS `RCCODE`'s; the user can always pick another one (searchable) and **must** pick one when none matched (the message names the PIS department `dept_proj_desc`). The prompt cannot be changed afterwards (Edit does not show it).
- **Manual JEV** (`GET /asset-disposal/manual-jev`): a **Prompt** filter (the columns change with it: P1 Description · End-User · Acq. Date · Property Number · Book Value · Type of Disposal · Total Carrying Value · Total Selling Price; P2 Description · End-User · Acq. Date · Property Number · Acq. Cost · Monthly Depr'n. · Depreciation Expense (prior year's) · Book Value · Type of Disposal · Appraised Value / Gain on Sale), **Edit** per row (`POST /asset-disposal/entry-update`; no Remove). Header buttons (like Property Records, shown on this tab): **Preview** (the report of the listed entries; signatories first) and **Create JEV**, which takes **all the listed entries** (no checkboxes; one prompt per JEV).
- **Create JEV window** (full screen, the Property Records depreciation window): left the report of the entries (zoom, no signatories), right the editable pro-forma (Book *, Particulars, searchable accounts, Debit **or** Credit, **+ Add row** and the balance below the table, **Print JEV** — `POST /print/jev` — and **Submit**, which asks with the SweetAlert "Submit this Journal Entry Voucher?"). `GET /asset-disposal/proforma?ids=` / `POST /asset-disposal/jev-submit {ids, book_id, particulars, entries[]}` → `DisbursementVoucherService::createStandaloneJev` (needs the `reference_id` column of "02 - alter_table/87" + "89": run the migrations after a merge) → `DISP_JEV` on the items → `FOR_SECTION_CHIEF`. **Prompt 1:** Debit 4-05-01-170 Gain on Sale (the gain, up to the book value) · Debit 5-05-04-090 Loss of Assets (the rest) · Credit 1-99-99-990 Other Assets (the book value); particulars "To recognize the dropping of unserviceable PE's recorded in the {Other Assets} account disposed of through sale via public bidding. See attached documents." **Prompt 2:** Debit 3-01-01-010-03 Prior Years' Credits (gain) · Debit 3-01-01-010-02 Prior Years' Charges (loss) · per category Debit its Accumulated Depreciation (cost − book value) and Credit its asset account (cost); particulars "To recognize the dropping in the books of account of the unserviceable {sub category} of {Region} disposed of through sale dated {n/j/y}. See attached documents." ("destroyed on / donated on / transferred on" for the other types; several items are joined with "and").
- **Disposed Assets** (`GET /asset-disposal/disposed`): the dropped items whose JEV is **POSTED** — exactly the ones that disappear from Property Records / Donated Assets. Category breakdown cards (the 10 property categories, even empty; click to filter), searchable Type of Disposal / Year (of the JEV) filters, list Description · Acq. Date ("December 01, 1995") · Acq. Cost · Accum. Depr'n. · Net Book Value · Reference (the JEV) · End-User. **Preview** (header, needs a category chosen first) opens the "DROPPED EQUIPMENTS" report of that category — lines DESCRIPTION · ACCT. CODE · ACQ/ DATE · UNIT COST · ACQ. COST · ACCUM. DEPR'N. · NET BOOK VALUE · REFERENCE (`JEV#26.02.1279`) · END USER, fixed column widths with a wrapping description, sorted by acquisition date newest first, units of the same description / date / cost / JEV / end-user combined ("2 units …"), signatories first.
- **Disposal Entries** (`GET /asset-disposal/historical`): one row per submitted JEV like the Depreciation Entries of Property Records — Prompt · JEV No. · Date · Particulars · Status chip · **Preview** (the report of its items, no header title) / **View** (the same full-screen window, read-only, with Print JEV).
- **Styles (2026-12-16).** The `<style>` block keeps only what no class does: the colours with no token (the red / green notes, the toast, the `#fff` report paper), borders, backgrounds, widths / min-widths, the grid columns (`#adp-kpis`, `.adp-grid` with its 760px breakpoint, `.adp-r`, `.adp-sig-row`) and the preview's z-index. Everything else is a `u-` class on the element:
  - **Text:** the form labels are `u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted`, the panel titles likewise with `u-font-bold`, the small grey lines `u-text-xs u-text-muted`. Amount cells are `u-text-right u-nowrap`; their headers only `u-nowrap` (the headers stay left-aligned, as before). The wrapping cells are `u-whitespace-normal u-break-words`.
  - **Mono:** the property numbers and JEV numbers are `u-font-mono u-text-sm` (the shared IBM Plex Mono; the page no longer names its own monospace fonts).
  - **Layout and spacing:** the Manual JEV bar, the report head, the JEV bars and the window footers are `u-flex` with `u-items-*` / `u-justify-*` / `u-gap-*`; the margins and paddings are `u-m*` / `u-p*`.
  - **Show / hide:** the tabs, the header buttons, the error note, the Transfer window's groups and the print-preview frame use the `hidden` attribute (`#adp-root [hidden]{display:none !important}`), not `style.display`.
  - **Toast:** `adp_toast` builds `adp-toast-wrap` / `adp-toast adp-toast-<type>` (classes, not `cssText`).
  - **Cards:** the Disposed Assets category cards are `nha-sc-plain`: a plain 1px border with no coloured left stripe. The category colour now only tints the picked card. To bring the stripe back, remove `nha-sc-plain` in `adp_dCatsDraw()` and set `border-left-color` from `ADP_CAT_COLORS` again. (The status cards of the old Pending Entries tab were removed with the Add window, 2026-12-16.)
  - **Borders, corners, pointer-events (2026-12-17):** the `u-border*` / `u-rounded-*` / `u-pointer-events-*` utilities on the elements: the Transfer box `u-border u-rounded-10`, the report iframe `u-border u-rounded-8`, the pro-forma table `u-border u-rounded-12` with its rows `u-border-b` (total row `u-border-b-0 u-rounded-b-12`), the notes and the toast `u-rounded-8`, the toast container `u-pointer-events-none` and each toast `u-pointer-events-auto`, the full-screen window `u-rounded-0`, the preview iframe and the row × `u-border-0`; the Add window's overlay `u-items-start u-pt-24`. Left in the `<style>`: borders in a colour with no class (`.adp-ok`'s green, the toast's 4px coloured edge), the inputs' border (`.adp-in`: its `:focus` colour must win over a utility), the tfoot's top line (a table cell) and the old category row (`tr.adp-cat`).
  - **After the merge of 2026-12-16 (48e97e66)** the restyle was partly undone: the Add / Preview header buttons, the tab sections and the Responsibility Center picker were toggled with `style.display` again while the markup still had `hidden`, which left **Disposed Assets and Disposal Entries blank, the Create JEV / Preview / Disposed Assets Preview buttons and the Responsibility Center picker never shown**; and some rows used class names whose rules were gone (`adp-bar`, `adp-code`, `adp-desc`, `adp-sub`, `amt`). Fixed 2026-12-17: `adp_tab()` and `adp_trFill()` set `hidden` again, the Add button is `nha-btn-hdr nha-btn-hdr-green` with `hidden`, and those rows use the `u-*` classes above. When a merge touches this page, keep `hidden` (not `style.display`) for anything that has a `hidden` attribute.

**Pitfalls.** The CLI `php` has no `pdo_pgsql` and no CA bundle: test with `php -d extension=pgsql -d extension=pdo_pgsql -d curl.cainfo=<cacert.pem>` and PDO stand-ins for the `App\Execute` / `ExecuteRows` helpers. Shell here and in `node -e` strips backslashes — write patch scripts with the Write tool. The guide file and some pages are CRLF: normalise before matching.
---

## 9. Shared infrastructure (`_shared/`)

Cross-cutting code used by every page — coordinate before changing:

| Component | Path |
|---|---|
| Global stylesheet (fonts, type scale, `u-` utilities, modal sizes, all components) | `_shared/css/nha-fims.css` — see §5 → Global styles |
| Theme colour tokens + dark palette | `_shared/css/custom.css` |
| Auth | `_shared/auth.php` |
| Page permissions | `_shared/PagePermission.php` (+ `_shared/README-PagePermission.md`) |
| Notifications | `_shared/notification.php` (bell UI), `_shared/mqtt-notification.js` (optional MQTT push) — design in `_shared/NOTIFICATION-IMPLEMENTATION-PLAN.md`, usage in `_shared/NOTIFICATION_README.md`, summary in §8.11 |
| Workflow engine | `_shared/workflow-manager/` |
| File manager | `_shared/file-manager/` |
| Document/editor | `_shared/document/` |
| Chat widget | `_shared/chat-widget/` |
| Job queue | `_shared/bullmq-manager/` |
| Swagger generation | `_shared/Swaggerize.php` (reads `app/routes`), served from `swagger-docs/fims/` and `swagger-docs/libis/` (`_shared/swagger-serve.php`); gate `_shared/swagger-access.php` |
| LIBIS integration API | `LIBIS/api/v1/<name>/index.php` (standalone, bypasses Slim) + `LIBIS/app/services/Libis*Service.php`, shared helpers/JWT in `LIBIS/api/v1/_shared/auth.php`; set-up, mapping and differences from the earlier module in `system_docs/libis/README.md`; documented in `swagger-docs/libis/` |
| Branding / templates | `_shared/branding/`, `_shared/template/`, `_shared/nha-logos/` |

---

## 10. Running it locally

```bash
docker-compose up -d
# php-fpm + nginx (localhost:8090) + postgres (localhost:5433) + redis (6380) + minio (9020/9021) + emqx (1883/8083/18083) + adminer (8091)
```

First boot runs `composer install` automatically (named volume `fims-vendor`). Load the schema with
`install_system.js` (see caveats below) or by hand via `psql`/Adminer using the files under
`_assets/sql/` in folder-number order: `00 - public` → `00 - uac` → `01 - fims`.

`composer routes` must be re-run inside the container after adding/changing a `#[Map(...)]` route
attribute (§2).

**Two different Postgres instances, same DB name — don't confuse them (verified 2026-11-14).**
`docker-compose.yml` runs its own `postgres` service (container `fims-nha-postgres`, exposed on host
port **5433**, also named database `fims`), and Adminer is pre-wired to it. But `.env`'s
`DB_HOST=host.docker.internal` / `DB_PORT=5432` means `fims-nha-php` actually connects to a
**separate Postgres on the host machine itself, port 5432** — the docker-compose `postgres` service
is not in that connection path at all. If you apply a migration or seed by hand, target
`host.docker.internal:5432` (from inside a container) / `localhost:5432` (from the host) — applying
it to the `fims-nha-postgres` container on 5433 instead will silently do nothing for the running app.

---

## 11. Documentation index

| Document | Covers |
|---|---|
| **This file** | Current, verified architecture + module inventory |
| `_guidelines/page-creation-guidelines.md` | Page body patterns: data loading, UI components, forms/modals, error handling |
| `_guidelines/api-route-service-guidelines.md` | Service/route implementation, query patterns, middleware, transactions |
| `app/routes/README.md` | Authoritative per-endpoint reference for the routes it covers (see §8 note) |
| `_assets/sql/README.md` | SQL folder conventions — **partially stale**, see §13 |
| `system_docs/modules/*.docx` (also at `_assets/System Requirements/`) | Full target-scope SRS: Accounting Department, District, FMD, Regional, Treasury Department — the roadmap, not current state |
| `system_docs/ERD/` | Entity-relationship diagrams for `uac` + `fims` (rewritten 2026-11-09, latest update 2026-11-13) — expand as schemas grow |
| `README-Docker.md`, `README-DEPLOY.md`, `README-installation.md` | Docker setup, on-prem deploy, local install and run |

---

## 12. Roadmap: what isn't built yet

Per the SRS docs in `system_docs/modules/`, the target system also covers **Accounting Department**
(Disbursement Control, Branch & Property, General Division — vouchers, JEVs, ledgers, payroll,
assets, receivables), **Treasury Department** (checks, cash position, FTLA, bonds, fund sweeping),
and **Regional/District offices** (field-office accounting cycle). As of 2026-11-13 this is **no
longer all unbuilt** — Disbursement Vouchers & Journal Entries (§8.5), Bank Account Management, Cash
Position, and Check Processing (§8.6, ported from the separate `TREASURY` reference project) exist
and are largely wired against this schema; the Administration Fee (§8.12, Accounting SRS §2.1.2.8) was added 2026-11-26.
Still genuinely missing: payroll, fixed assets,
receivables, bonds/fund-sweeping, FTLA, and the full Regional/District field-office cycle — none of
those tables or pages exist here yet. When scoping new work, check the relevant SRS docx first; don't
assume prior-NHA-FIMS conventions (per-module folders, multi-schema `fmd`/`accounting`/`treasury`/
`regional` layout) apply here until they're actually implemented, and check §8 before assuming a
Treasury-sounding feature is unbuilt — several now are.

---

## 13. A note on other documentation in this repo

Several existing docs describe a **different, larger architecture** than what's actually on disk —
they were carried over from a predecessor NHA FIMS project as forward-looking reference material and
haven't been rewritten for this rebuild yet. Don't let them mislead you:

- **`README.md`** (root) describes per-module folders (`UAC/`, `FMD/`, `GSD/`, `ACCOUNTING-DCD/`,
  `ACCOUNTING-BAPD/`, `ACCOUNTING-GAD/`, `TREASURY/`, `REGIONAL/`, `LIBIS/`) with their own
  `composer.json`/`app/`/`src/` each. **None of these folders exist in this repo.** Everything is
  flat at the repo root (§3).
- **`_assets/sql/README.md`** describes 371 files across 9 schemas (`shared`, `uac`, `fmd`,
  `accounting`, `treasury`, `workflow`, `regional`, `district`, `integration`) including an
  `ACCOUNTING-BAPD/sql/` tree. The actual `_assets/sql/` tree today has **139 files** (14 under
  `00 - uac`, 123 under `01 - fims`, 2 under `00 - public`) across two schemas (`uac`, `fims`) — see
  §3/§10. Use this guide's description, not that README's, until it's updated. The count has grown a
  lot since the 2026-11-09 rewrite (49 files then) as §8.5–§8.9's modules landed — see the ERD doc's
  §2 for the table-level detail, not duplicated here.
- **`install_system.js`** still contains logic referencing an `ACCOUNTING-BAPD/sql/` root that
  doesn't exist here — **verified 2026-11-09 that this is harmless**: the script checks
  `fs.pathExists()` before walking a root, so the missing folder just contributes zero files and
  doesn't error. A full dry run (the 49 files under `_assets/sql/` as of that date, in the exact
  order the script computes) on a throwaway database completed with **no errors** and produced the
  expected 30 `uac` + 20 `fims` tables, with `superadmin` seeded correctly. The 90 files added since
  (§8.5–§8.9's tables) have **not** been re-verified with a fresh dry run as of this update — they
  follow the same `IF NOT EXISTS`/idempotent convention and install in folder-number order, so this
  is low-risk, but don't take the "no errors" claim above as covering them. So: the installer's
  file-discovery and execution logic is sound for this repo as-is — you do not need to fix it before
  using it (for the part that has actually been re-verified).
  One piece of real (cosmetic) cruft found during that dry run: `00 - public/schema.sql` still runs
  `CREATE SCHEMA IF NOT EXISTS` for `fmd` and `workflow` — leftover from the old multi-schema plan.
  Both schemas get created empty (no tables land in them anywhere in this repo) — harmless, but
  worth dropping from `schema.sql` next time someone's in that file, so `\dn` doesn't show two dead
  schemas. Not tested in this pass: the interactive prompt flow itself (host/port/db-name questions,
  the composer-install step, and `--consolidated`/`--reset-only`/re-run idempotency) — only the SQL
  discovery-and-execution path was verified.
- **`_shared/system.php`** still lists the old multi-system roster (`UAC`, `FMD`, `ACCOUNTING-GAD`,
  `ACCOUNTING-BAPD`, `ACCOUNTING-PCDS`, `ACCOUNTING-DCD`, `TREASURY`, `REGIONAL`, `GSD`, `DOCUMENT`,
  `LIBIS`) and is read by `models/Login.php` to populate a "subsystem" dropdown on login. Only one
  system (`FIMS`) actually exists, so that dropdown currently lists mostly-dead entries — worth
  cleaning up when someone touches the login page.
- **`app/routes/crud.php`** + **`app/services/crudServices.php`** are declared under namespace
  `PHPMaker2024\FMD\Service` / `PHPMaker2024\FMD` (not `PHPMaker2024\FIMS`, like everything else in
  this repo) — a leftover from the `__BASE__` template this project was generated from. It still
  loads fine (PHP namespaces don't collide with the auto-discovery glob), but don't copy its
  namespace when creating a new service/route file — use `PHPMaker2024\FIMS`.

If you fix one of the above, update this section rather than deleting it outright, so the next
person knows what changed and when.

---

## 14. Where to start (new contributor)

1. `docker-compose up -d`, load the schema (§10), log in as `superadmin` / `superadmin123` (§5).
2. Read `_guidelines/page-creation-guidelines.md` and `_guidelines/api-route-service-guidelines.md`.
3. Pick one small, already-working feature and trace it end-to-end: `ResponsibilityCenterPage` is a
   good choice — page (`app/pages/responsibility-center-page.php`) → route
   (`app/routes/responsibility_center.php`) → service (`ResponsibilityCenterService.php`) → table
   (`fims.responsibility_code`).
4. Re-read §4 of this guide before building your first new page, so you pick the right pattern
   (generated CRUD vs. hand-built custom page vs. pure API+page) instead of over- or
   under-building.
5. Read **§5 → Global styles** before writing any CSS. Styling a page from the classes and variables in
   `_shared/css/nha-fims.css` is required; a page's own `<style>` is the last step, not the first.
