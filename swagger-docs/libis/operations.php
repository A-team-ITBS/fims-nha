<?php

/**
 * The LIBIS integration API: what FIMS offers to LIBIS (Land Information & Billing System), all under /LIBIS/api/v1/.
 *
 * These endpoints ARE served by this FIMS (LIBIS/api/v1/<name>/index.php, services in LIBIS/app/services, set-up and differences from the
 * earlier module in system_docs/libis/README.md), so "Try it out" works against a database that has the LIBIS set-up applied and a password on the
 * libis_service account. The operations are written out here by hand (they bypass Slim, so there is no route file to read) and the
 * Libis* schemas below REPLACE the ones Swaggerize still carries from the earlier system (integer ids, fund_source_id, ...).
 *
 * Returns a function that is handed the Swaggerize object.
 */

return function (Swaggerize $swagz): void {
    $ref  = fn (string $name) => ['$ref' => '#/components/schemas/' . $name];
    $json = fn (array $schema) => ['application/json' => ['schema' => $schema]];
    $obj  = fn (array $properties, array $required = []) => array_filter(['type' => 'object', 'required' => $required, 'properties' => $properties]);
    $str  = fn (string $example = '', string $description = '', bool $nullable = false) => array_filter(['type' => 'string', 'example' => $example === '' ? null : $example, 'description' => $description === '' ? null : $description, 'nullable' => $nullable ?: null], fn ($v) => $v !== null);
    $int  = fn (int $example = 0, string $description = '') => array_filter(['type' => 'integer', 'example' => $example, 'description' => $description === '' ? null : $description], fn ($v) => $v !== null);
    $q    = fn (string $name, array $schema, string $description) => ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $schema, 'description' => $description];
    $page = $q('page', ['type' => 'integer', 'default' => 1, 'minimum' => 1], 'Page number.');
    $lock = [['Bearer' => []]];

    /** The envelope every endpoint answers with (login and health excepted): status / success / data / message. */
    $envelope = fn (array $data) => $obj([
        'status'  => ['type' => 'integer', 'example' => 200, 'description' => 'Mirrors the HTTP status.'],
        'success' => ['type' => 'boolean', 'example' => true],
        'data'    => $data,
        'message' => ['type' => 'string', 'description' => 'Present on some answers.'],
    ], ['status', 'success', 'data']);
    $paged = fn (string $listKey, array $items, array $extra = []) => ['type' => 'object', 'properties' => array_merge([
        'total'    => $int(250, 'Rows that match, over all pages.'),
        'page'     => $int(1),
        'per_page' => $int(100),
    ], $extra, [$listKey => ['type' => 'array', 'items' => $items]])];

    // ── schemas (replace the embedded ones of the earlier system) ─────────────────────────────────────────────────
    $swagz->addSchema('LibisApiError', $obj([
        'status'  => ['type' => 'integer', 'example' => 409, 'description' => 'Mirrors the HTTP status.'],
        'success' => ['type' => 'boolean', 'example' => false],
        'data'    => ['nullable' => true, 'description' => 'null on an error.'],
        'message' => ['type' => 'string', 'example' => 'Receipt range 100001-100500 overlaps an existing registered series (Series #12, range 100000-100100).'],
    ], ['status', 'success', 'message']));

    $swagz->addSchema('LibisLoginResponse', $obj([
        'JWT'        => ['type' => 'string', 'description' => 'HS512 token. Send it as `X-Authorization: Bearer <token>`.', 'example' => 'eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzUxMiJ9...'],
        'issued_at'  => ['type' => 'string', 'format' => 'date-time', 'example' => '2026-12-15T10:04:08+08:00'],
        'expires_at' => ['type' => 'string', 'format' => 'date-time', 'example' => '2036-12-13T10:04:08+08:00', 'description' => 'About 10 years after issue unless `LIBIS_JWT_EXPIRE_TIME` (seconds) says otherwise.'],
    ], ['JWT']));

    $swagz->addSchema('LibisHealthResponse', $obj([
        'status'    => ['type' => 'string', 'enum' => ['ok', 'degraded'], 'example' => 'ok'],
        'version'   => ['type' => 'string', 'example' => '1.0.0'],
        'timestamp' => ['type' => 'string', 'format' => 'date-time'],
        'database'  => ['type' => 'string', 'enum' => ['ok', 'unreachable'], 'example' => 'ok'],
    ], ['status', 'version', 'timestamp', 'database']));

    $swagz->addSchema('LibisChartOfAccount', $obj([
        'acct_type' => $str('510', 'The LIBIS ACCT_TYPE (one per row, from the LIBIS ACCT_TYPE file). Unique: the key of the row. Several ACCT_TYPEs can share one `ngas_code`.'),
        'ngas_code' => $str('1-03-01-040', 'The `account_code` (4-part) of the FIMS account this ACCT_TYPE posts to, as it is.'),
        'edesc'     => $str('LR-LGU(NHA)', 'EDESC of the file for this ACCT_TYPE (the short description).'),
        'ldesc'     => $str('Loans Rec. - LGU(NHA)', 'LDESC of the file for this ACCT_TYPE (the long description).'),
        'tag'       => $str('86', 'The account\'s `parent_account_id`, as it is: the id (`fims.chart_of_accounts.account_id`) of its parent account. null for a top-level account.', true),
    ], ['acct_type', 'ngas_code', 'edesc', 'ldesc']));
    $swagz->addSchema('LibisChartOfAccountsResponse', $envelope($paged('chart_of_accounts', $ref('LibisChartOfAccount'))));

    $swagz->addSchema('LibisBankAccount', $obj([
        'bank_account_id'        => $int(1),
        'account_number'         => $str('1461-5566-10'),
        'account_name'           => $str('NHA Regional Disbursing - R4'),
        'bank_name'              => $str('Land Bank of the Philippines'),
        'bank_branch'            => $str('', '', true),
        'account_type'           => $str('CURRENT', 'CURRENT, SAVINGS, NON_DRAWING_SAVINGS, TIME_DEPOSIT or TRUST.', true),
        'account_classification' => $str('', '', true),
        'fund_source'            => $str('General Fund', 'Free text (there is no fund-source table).', true),
        'region_id'              => $str('012', 'The account\'s Responsibility Center id; null when it has none.', true),
        'region_code'            => $str('35-074-0000000-031', '', true),
        'region_name'            => $str('Accounting Department', '', true),
        'is_main_depository'     => ['type' => 'boolean', 'example' => false],
        'status'                 => ['type' => 'string', 'enum' => ['ACTIVE', 'DORMANT', 'CLOSED'], 'example' => 'ACTIVE'],
    ], ['bank_account_id', 'account_number', 'account_name', 'bank_name', 'status']));
    $swagz->addSchema('LibisBankAccountsResponse', $envelope($paged('bank_accounts', $ref('LibisBankAccount'), [
        'banks' => ['type' => 'array', 'description' => 'The distinct bank names of the WHOLE filtered set (not just this page).', 'items' => $obj([
            'bank_name'     => $str('Land Bank of the Philippines'),
            'account_count' => $int(9),
        ])],
    ])));

    $swagz->addSchema('LibisInvoiceDistribution', $obj([
        'officer_id'        => $int(1, '`fims.accountable_officers.accountable_officer_id`.'),
        'officer_name'      => $str('Ricardo K Evangelista'),
        'officer_code'      => $str('', 'Always null — accountable officers carry no code in FIMS.', true),
        'region'            => $str('NCR North Sector- Regional Office', 'The officer\'s Responsibility Center name.', true),
        'booklets_received' => $int(60, 'Delivered booklets, net of RETURN deliveries.'),
        'booklets_used'     => $int(0, 'Always 0 — FIMS has no booklet issuance ledger yet.'),
        'booklets_balance'  => $int(60, '`booklets_received` − `booklets_used`.'),
        'is_low_stock'      => ['type' => 'boolean', 'example' => true, 'description' => '`booklets_balance` ≤ the series\' `low_stock_threshold`.'],
    ]));
    $swagz->addSchema('LibisInvoiceSeries', $obj([
        'series_id'           => $int(15),
        'series_code'         => $str('OR-2026-NCR-01'),
        'invoice_type'        => $str('Official Receipt'),
        'year_issued'         => $int(2026),
        'series_from'         => $int(100001),
        'series_to'           => $int(100500),
        'status'              => ['type' => 'string', 'enum' => ['ACTIVE', 'DEPLETED', 'CANCELLED'], 'example' => 'ACTIVE', 'description' => '`CANCELLED` can only be set on the Treasury OR/SI Series Management page.'],
        'low_stock_threshold' => $int(1200),
        'total_delivered'     => $int(60, 'Booklets delivered over all officers, net of RETURN deliveries.'),
        'officer_count'       => $int(1, 'Officers that have a delivery of this series.'),
        'distribution'        => ['type' => 'array', 'items' => $ref('LibisInvoiceDistribution')],
    ]));
    $swagz->addSchema('LibisAccountableFormsListResponse', $envelope($paged('series', $ref('LibisInvoiceSeries'))));

    $swagz->addSchema('LibisAccountableFormRegisterResponse', $envelope($obj([
        'series_id'           => $int(15),
        'series_code'         => $str('OR-2026-NCR-01'),
        'invoice_type'        => $str('Official Receipt'),
        'year_issued'         => $int(2026),
        'series_from'         => $int(100001),
        'series_to'           => $int(100500),
        'low_stock_threshold' => $int(1200),
        'status'              => $str('ACTIVE'),
    ])));
    $swagz->addSchema('LibisInvoiceDeliveryRecordResponse', $envelope($obj([
        'delivery_id'        => $int(7),
        'delivery_no'        => $str('DEL-20260803-0007', '`DEL-YYYYMMDD-<delivery id>` — unique.'),
        'series_id'          => $int(15),
        'officer_id'         => $int(1),
        'delivery_date'      => ['type' => 'string', 'format' => 'date', 'example' => '2026-08-03'],
        'booklets_delivered' => $int(50),
        'series_from'        => $int(100001, '0 when the request gave none.'),
        'series_to'          => $int(100050, '0 when the request gave none.'),
        'delivery_type'      => ['type' => 'string', 'enum' => ['INITIAL', 'REPLENISHMENT', 'TRANSFER', 'RETURN'], 'example' => 'INITIAL'],
        'raf_reference'      => $str('RAF-001', '', true),
        'status'             => $str('DELIVERED'),
    ])));
    $swagz->addSchema('LibisAccountableFormTagStatusResponse', $envelope($obj([
        'series_id'       => $int(15),
        'series_code'     => $str('OR-2026-NCR-01'),
        'series_from'     => $int(100001),
        'series_to'       => $int(100500),
        'previous_status' => ['type' => 'string', 'enum' => ['ACTIVE', 'DEPLETED'], 'example' => 'ACTIVE'],
        'new_status'      => ['type' => 'string', 'enum' => ['ACTIVE', 'DEPLETED'], 'example' => 'DEPLETED'],
        'changed_at'      => ['type' => 'string', 'example' => '2026-12-15T10:20:00'],
    ])));
    $swagz->addSchema('LibisLogoutResponse', $envelope(['nullable' => true]));

    $err = fn (string $description) => ['description' => $description, 'content' => $json($ref('LibisApiError'))];
    $e400 = $err('Validation failure — a required field is missing or malformed, or a value is not allowed. The message names the field.');
    $e401 = $err('No token, or the token is malformed, signed wrongly, expired, revoked (logged out / replaced by a newer login), or its account is switched off or is not a LIBIS account.');
    $e404 = $err('Nothing matches the request (an empty list is a 404, not an empty 200).');
    $e503 = $err('FIMS or its database is unreachable. LIBIS must not carry on with an unclassified entry; try again later.');
    $ok   = fn (string $description, string $schema) => ['description' => $description, 'content' => $json($ref($schema))];

    // ── tags ──────────────────────────────────────────────────────────────────────────────────────────────────────
    $swagz->addTag('Authentication', 'The LIBIS service account (`libis_service`) signs in and gets an HS512 JWT, then sends it as `X-Authorization: Bearer <token>` on every other call. One live token per account: a new login revokes the previous one.');
    $swagz->addTag('Chart Of Accounts', 'API 1 — the chart of accounts of the LIBIS ACCT_TYPE file (`ACCOUNT TYPE.pdf`) that LIBIS\'s BCS Operator picks from when creating an Order of Payment or a Collection. Read-only. SRS FR-BCS-001, FR-BCS-002.');
    $swagz->addTag('Bank Accounts', 'API 6 — the NHA bank listing: the depository account a collection is deposited to. Read-only. SRS FR-BCS-001, FR-BCS-002.');
    $swagz->addTag('Invoice Inventory', 'APIs 2–5 — LIBIS\'s Treasury module registers invoice (OR / SI) series, records booklet deliveries to accountable officers and tags series status; FIMS is the system of record (the same series the Treasury OR/SI Series Management page keeps). SRS 3.1.2.4; FR-TR-001, FR-TR-002.');
    $swagz->addTag('Health', 'Liveness and database check. No token.');

    $base = '/LIBIS/api/v1';

    // ── health / login / logout ────────────────────────────────────────────────────────────────────────────
    $swagz->addOperation('GET', $base . '/health', [
        'tags'        => ['Health'],
        'summary'     => 'Liveness and database check',
        'description' => 'Answers 200 `{ "status": "ok", "database": "ok" }`, or 503 `{ "status": "degraded", "database": "unreachable" }` when the database does not answer. No token. Not in the `{ status, success, data }` envelope.',
        'operationId' => 'libis_health',
        'security'    => [],
        'responses'   => ['200' => $ok('The service and its database are up', 'LibisHealthResponse'), '503' => $ok('The database does not answer', 'LibisHealthResponse')],
    ]);

    $swagz->addOperation('POST', $base . '/login', [
        'tags'        => ['Authentication'],
        'summary'     => 'Sign in (service account)',
        'description' => "Authenticate against FIMS UAC and receive a JWT (`JWT` in the answer). Send it as `X-Authorization: Bearer <token>` (or `Authorization: Bearer <token>`) on every other call.\n\n"
            . "* The credentials go in the **body** (JSON or form) — never the query string. The password is checked like the FIMS login (case-folded).\n"
            . "* A new login **revokes the account's previous LIBIS token**.\n"
            . "* The token lasts about 10 years unless `LIBIS_JWT_EXPIRE_TIME` (seconds) is set, and ends at once on logout or when the account is switched off.\n"
            . "* 10 wrong attempts in 15 minutes lock the login for 15 minutes (429, `Retry-After`).\n\n"
            . 'This and `/health` are the only endpoints whose answer is not the `{ status, success, data, message }` envelope.',
        'operationId' => 'libis_login',
        'security'    => [],
        'requestBody' => ['required' => true, 'content' => [
            'application/x-www-form-urlencoded' => ['schema' => $obj([
                'username' => ['type' => 'string', 'example' => 'libis_service'],
                'password' => ['type' => 'string', 'format' => 'password'],
            ], ['username', 'password'])],
            'application/json' => ['schema' => $obj([
                'username' => ['type' => 'string', 'example' => 'libis_service'],
                'password' => ['type' => 'string', 'format' => 'password'],
            ], ['username', 'password'])],
        ]],
        'responses'   => [
            '200' => $ok('Signed in', 'LibisLoginResponse'),
            '400' => $err('`username` or `password` missing (credentials in the query string do not count).'),
            '401' => $err('Wrong user name or password, the account is switched off, or the account is not a LIBIS account (a FIMS account that is not marked `"system":"LIBIS"` in its profile is refused even with the right password, with the same message as a wrong password).'),
            '429' => $err('Too many wrong attempts; wait `Retry-After` seconds.'),
            '503' => $e503,
        ],
    ]);

    $swagz->addOperation('POST', $base . '/logout', [
        'tags'        => ['Authentication'],
        'summary'     => 'Sign out (revoke the token)',
        'description' => 'Revokes the token that is sent; it answers 401 from then on.',
        'operationId' => 'libis_logout',
        'responses'   => ['200' => $ok('Token revoked', 'LibisLogoutResponse'), '401' => $e401, '503' => $e503],
        'security'    => $lock,
    ]);

    // ── API 1: chart of accounts ──────────────────────────────────────────────────────────────────────────────────
    $swagz->addOperation('GET', $base . '/chart-of-accounts', [
        'tags'        => ['Chart Of Accounts'],
        'summary'     => 'Chart of accounts (one row per ACCT_TYPE)',
        'description' => "The rows of the LIBIS ACCT_TYPE reference file (`ACCOUNT TYPE.pdf`: 187 ACCT_TYPEs over 57 general ledger accounts) whose account FIMS has in its chart of accounts — **one row per ACCT_TYPE**, and only those: no other general ledger account, no sub-ledger row. Several ACCT_TYPEs can post to the same account (`510` LR-LGU(NHA) and `511` LR-LGU(CISFA) are two rows on `1-03-01-040`); they are never merged. LIBIS uses it to fill its account-title dropdown.\n\n"
            . "* Each row has only the columns of LIBIS's own account table: `acct_type`, `ngas_code`, `edesc`, `ldesc`, `tag`.\n"
            . "* `acct_type`, `edesc` and `ldesc` are the file's own values for that ACCT_TYPE; `ngas_code` is the FIMS `account_code` it posts to; `tag` is that account's `parent_account_id`.\n"
            . "* Ordered by `acct_type`. By default only the rows whose account can be posted to (active and posting-allowed) are returned; `selectable=false` adds the rows of inactive accounts.\n\n"
            . 'Read-only: FIMS does not take in LIBIS Order-of-Payment transactions. SRS FR-BCS-001, FR-BCS-002.',
        'operationId' => 'libis_get_chart_of_accounts',
        'parameters'  => [
            $q('selectable', ['type' => 'boolean', 'default' => true], 'Only the accounts that can be posted to — active and posting-allowed (default). `false` also returns the rows of inactive accounts.'),
            $q('search', ['type' => 'string'], 'Case-insensitive text found in `acct_type`, `ngas_code`, `edesc` or `ldesc`. `%` and `_` are literal.'),
            $page,
            $q('per_page', ['type' => 'integer', 'default' => 100, 'minimum' => 1, 'maximum' => 500], 'Rows per page (at most 500).'),
        ],
        'responses'   => ['200' => $ok('One page of ACCT_TYPE rows', 'LibisChartOfAccountsResponse'), '400' => $e400, '401' => $e401, '404' => $e404, '503' => $e503],
        'security'    => $lock,
    ]);

    // ── API 6: bank accounts ──────────────────────────────────────────────────────────────────────────────────────
    $swagz->addOperation('GET', $base . '/bank-accounts', [
        'tags'        => ['Bank Accounts'],
        'summary'     => 'NHA bank listing',
        'description' => "The paginated NHA bank listing (`fims.bank_accounts`), with the account's Responsibility Center as its region labels, plus `banks[]`: the DISTINCT bank names over the **whole** filtered set (not just this page) with an account count each, so LIBIS can drive a \"pick a bank → pick an account\" selector from one call. The main depository account(s) come first.\n\nRead-only: LIBIS never creates or edits bank accounts through this API. SRS FR-BCS-001, FR-BCS-002.",
        'operationId' => 'libis_get_bank_accounts',
        'parameters'  => [
            $q('status', ['type' => 'string', 'enum' => ['ACTIVE', 'DORMANT', 'CLOSED', 'ALL'], 'default' => 'ACTIVE'], 'Only accounts with this status (any case); `ALL` for every status.'),
            $q('bank_name', ['type' => 'string'], 'Exact bank name, case-insensitive.'),
            $q('account_type', ['type' => 'string'], 'e.g. `CURRENT`, `SAVINGS`, `NON_DRAWING_SAVINGS`, `TIME_DEPOSIT`, `TRUST`.'),
            $q('fund_source', ['type' => 'string'], 'Exact fund-source text, case-insensitive.'),
            $q('region_id', ['type' => 'string'], 'Only accounts of this Responsibility Center (its `rc_id`, e.g. `012`).'),
            $q('is_main_depository', ['type' => 'boolean'], 'Only the main depository account(s) (`true`) or all the others (`false`).'),
            $q('search', ['type' => 'string'], 'Text found in the bank, branch, account name, account number or classification. `%` and `_` are literal.'),
            $page,
            $q('per_page', ['type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 500], 'Rows per page (at most 500).'),
        ],
        'responses'   => ['200' => $ok('One page of bank accounts', 'LibisBankAccountsResponse'), '400' => $e400, '401' => $e401, '404' => $e404, '503' => $e503],
        'security'    => $lock,
    ]);

    // ── APIs 2–5: invoice inventory ───────────────────────────────────────────────────────────────────────────────
    $swagz->addOperation('POST', $base . '/invoice-inventory/register', [
        'tags'        => ['Invoice Inventory'],
        'summary'     => 'Register an invoice series',
        'description' => "API 2 — registers a new invoice series (an OR / Sales Invoice booklet range) in `fims.or_si_series`, the same records the Treasury OR/SI Series Management page keeps. The signed-in account is stored as `created_by`.\n\n"
            . "Keep the returned `series_id`: `/deliver` and `/tag-status` need it.\n\n"
            . "* **409** when the range overlaps a series of the **same `invoice_type`** (an OR range and a Sales Invoice range are different books), or when `series_code` is already registered.\n"
            . '* The series starts `ACTIVE`. SRS FR-TR-001.',
        'operationId' => 'libis_register_invoice_series',
        'requestBody' => ['required' => true, 'content' => $json($obj([
            'series_code'         => ['type' => 'string', 'maxLength' => 50, 'example' => 'OR-2026-NCR-01', 'description' => 'Unique series identifier.'],
            'invoice_type'        => ['type' => 'string', 'maxLength' => 50, 'example' => 'Official Receipt', 'description' => 'Type of invoice, e.g. `Official Receipt`, `Sales Invoice`.'],
            'year_issued'         => ['type' => 'integer', 'example' => 2026, 'description' => 'Four-digit year, 1900–2100.'],
            'series_from'         => ['type' => 'integer', 'example' => 100001, 'description' => 'First serial number (positive).'],
            'series_to'           => ['type' => 'integer', 'example' => 100500, 'description' => 'Last serial number; not below `series_from`.'],
            'low_stock_threshold' => ['type' => 'integer', 'default' => 1200, 'minimum' => 0, 'description' => 'Optional. Booklet count that triggers a low-stock alert.'],
        ], ['series_code', 'invoice_type', 'year_issued', 'series_from', 'series_to']))],
        'responses'   => ['200' => $ok('Series registered', 'LibisAccountableFormRegisterResponse'), '400' => $e400, '401' => $e401, '409' => $err('The serial range overlaps a registered series of the same type, or the series code is already registered.'), '503' => $e503],
        'security'    => $lock,
    ]);

    $swagz->addOperation('POST', $base . '/invoice-inventory/deliver', [
        'tags'        => ['Invoice Inventory'],
        'summary'     => 'Record a booklet delivery',
        'description' => "API 3 — records a delivery of booklets from an invoice series to an accountable officer (`fims.or_si_deliveries`). Register the series first to get its `series_id`.\n\n"
            . "* The officer is a `fims.accountable_officers` row: unknown → 404, not `ACTIVE` → 409.\n"
            . "* A `CANCELLED` series (set on the Treasury page) takes no delivery → 409.\n"
            . "* `series_from` / `series_to`, when given, must lie inside the series' range (400).\n"
            . "* `RETURN` takes booklets back from the officer: it counts negatively in the officer's stock.\n\n"
            . 'SRS FR-TR-001.',
        'operationId' => 'libis_deliver_invoice_booklets',
        'requestBody' => ['required' => true, 'content' => $json($obj([
            'series_id'          => ['type' => 'integer', 'example' => 15, 'description' => 'From `/register`.'],
            'officer_id'         => ['type' => 'integer', 'example' => 1, 'description' => 'The accountable officer receiving the booklets.'],
            'delivery_date'      => ['type' => 'string', 'format' => 'date', 'example' => '2026-08-03', 'description' => 'A real calendar date, `YYYY-MM-DD`.'],
            'booklets_delivered' => ['type' => 'integer', 'example' => 50, 'minimum' => 1],
            'series_from'        => ['type' => 'integer', 'description' => 'Optional. First serial of this batch.'],
            'series_to'          => ['type' => 'integer', 'description' => 'Optional. Last serial of this batch.'],
            'delivery_type'      => ['type' => 'string', 'enum' => ['INITIAL', 'REPLENISHMENT', 'TRANSFER', 'RETURN'], 'default' => 'INITIAL', 'description' => 'Optional, any case.'],
            'raf_reference'      => ['type' => 'string', 'maxLength' => 100, 'description' => 'Optional. Reference of the RAF (requisition) behind the delivery.'],
            'remarks'            => ['type' => 'string', 'maxLength' => 2000, 'description' => 'Optional.'],
        ], ['series_id', 'officer_id', 'delivery_date', 'booklets_delivered']))],
        'responses'   => ['200' => $ok('Delivery recorded (status always DELIVERED)', 'LibisInvoiceDeliveryRecordResponse'), '400' => $e400, '401' => $e401, '404' => $err('The series or the accountable officer was not found.'), '409' => $err('The series is cancelled, or the officer is not active.'), '503' => $e503],
        'security'    => $lock,
    ]);

    $swagz->addOperation('GET', $base . '/invoice-inventory/list', [
        'tags'        => ['Invoice Inventory'],
        'summary'     => 'List invoice series with stock',
        'description' => "API 4 — searches and filters the invoice series (`fims.or_si_series`), each with its per-officer stock breakdown from the deliveries. Answers 404 when nothing matches.\n\n"
            . "`booklets_used` is always 0 for now (FIMS has no booklet issuance ledger), so an officer's balance is what was delivered, net of returns.\n\n"
            . 'SRS FR-TR-002.',
        'operationId' => 'libis_list_invoice_series',
        'parameters'  => [
            $q('invoice_type', ['type' => 'string'], 'Exact type, case-insensitive, e.g. `Official Receipt`.'),
            $q('year_issued', ['type' => 'integer'], 'Fiscal year of the series.'),
            $q('status', ['type' => 'string', 'enum' => ['ACTIVE', 'DEPLETED', 'CANCELLED']], 'Only series with this status (any case).'),
            $q('officer_id', ['type' => 'integer'], 'Only series delivered to this accountable officer — and only that officer in each `distribution`.'),
            $q('search', ['type' => 'string'], 'Text found in the series code.'),
            $page,
            $q('per_page', ['type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 100], 'Rows per page (at most 100).'),
        ],
        'responses'   => ['200' => $ok('One page of series', 'LibisAccountableFormsListResponse'), '400' => $e400, '401' => $e401, '404' => $e404, '503' => $e503],
        'security'    => $lock,
    ]);

    $swagz->addOperation('POST', $base . '/invoice-inventory/tag-status', [
        'tags'        => ['Invoice Inventory'],
        'summary'     => 'Tag a series ACTIVE or DEPLETED',
        'description' => "API 5 — moves an invoice series to `ACTIVE` or `DEPLETED` (`fims.or_si_series.status`). The signed-in account is stored as `updated_by` for the audit trail. A `CANCELLED` series cannot be re-tagged (409); `CANCELLED` itself is not accepted here.\n\nSRS FR-TR-002.",
        'operationId' => 'libis_tag_invoice_series_status',
        'requestBody' => ['required' => true, 'content' => $json($obj([
            'series_id' => ['type' => 'integer', 'example' => 15],
            'status'    => ['type' => 'string', 'enum' => ['ACTIVE', 'DEPLETED'], 'description' => 'Any case.'],
        ], ['series_id', 'status']))],
        'responses'   => ['200' => $ok('Status updated', 'LibisAccountableFormTagStatusResponse'), '400' => $e400, '401' => $e401, '404' => $e404, '409' => $err('The series is cancelled.'), '503' => $e503],
        'security'    => $lock,
    ]);
};
