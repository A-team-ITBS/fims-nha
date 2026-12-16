<?php

/**
 * Hand-written details of the FIMS document (api-docs.php of this folder) for the routes whose answers and bodies cannot be read from the code:
 * the LIBIS Sales routes (app/routes/libis_sales.php, LibisSalesService), the Chart Of Accounts routes (chart_of_accounts.php,
 * ChartOfAccountsService) and the Bank Management routes (bank-management.php, BankManagementService).
 *
 * Swaggerize finds the routes by itself; what it cannot know is the SHAPE of what comes back and the fields of the bodies, so those are
 * written here from the services. When a service changes, change this file with it.
 *
 * (The LIBIS document, ../libis/, is a different thing: the /LIBIS/api/v1/* integration contract.)
 *
 * Returns a function that is handed the Swaggerize object.
 */

return function (Swaggerize $swagz): void {
    $num   = ['type' => 'number', 'nullable' => true];
    $str   = ['type' => 'string', 'nullable' => true];
    $ref   = fn (string $name) => ['$ref' => '#/components/schemas/' . $name];
    $obj   = fn (array $properties, array $required = []) => array_filter(['type' => 'object', 'required' => $required, 'properties' => $properties]);
    $ok    = ['type' => 'boolean', 'example' => true];
    $list  = fn (string $name) => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/' . $name]];
    $account = $obj(['account_code' => ['type' => 'string', 'example' => '1-03-01-270'], 'account_title' => ['type' => 'string']]);

    // ── schemas ───────────────────────────────────────────────────────────────────────────────────────────────────
    $swagz->addSchema('LibisError', $obj([
        'success' => ['type' => 'boolean', 'example' => false],
        'message' => ['type' => 'string', 'example' => 'Enter the project code first.'],
        'warning' => ['description' => 'Set when the page should show the message as a warning (the awards cannot be taken up as selected) rather than as a failure.'],
        'data'    => ['type' => 'object', 'description' => 'Sometimes carries `skipped` (why selected awards were left out).', 'additionalProperties' => true],
    ]))->addSchema('LibisPagination', $obj([
        'total'        => ['type' => 'integer'],
        'per_page'     => ['type' => 'integer'],
        'current_page' => ['type' => 'integer'],
        'last_page'    => ['type' => 'integer'],
        'libis_total'  => ['type' => 'integer', 'description' => 'Adjustments without `project_code` only: the total rows LIBIS has.'],
    ]))->addSchema('LibisProject', $obj([
        'project_code' => ['type' => 'string', 'description' => 'The Merchandise Inventory record\'s Project Reference = the LIBIS project code.'],
        'project_name' => ['type' => 'string'],
        'records'      => ['type' => 'integer', 'description' => 'Merchandise Inventory records that carry this Project Reference.'],
    ]))->addSchema('LibisProjectsResponse', $obj([
        'success' => $ok,
        'data'    => $list('LibisProject'),
    ]))->addSchema('LibisSalesLot', $obj([
        'common_code'         => ['type' => 'string', 'description' => 'The lot\'s code in LIBIS; one row per lot.'],
        'no_of_accounts'      => ['type' => 'integer', 'description' => 'Beneficiary rows sharing the lot ("Multiple" awardee when more than one).'],
        'awardee_name'        => $str, 'last_name' => $str, 'first_name' => $str, 'middle_name' => $str,
        'awardees'            => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Every awardee of the lot.'],
        'phase'               => $str, 'block' => $str, 'lot' => $str,
        'area_sqm'            => $num, 'price_per_sqm' => $num, 'total_selling_price' => $num,
        'sales_report_no'     => $str, 'sales_register_date' => $str, 'remarks' => $str,
        'project_code'        => $str, 'project_name' => $str,
    ]))->addSchema('LibisSalesRegisterResponse', $obj([
        'success'     => $ok,
        'source'      => ['type' => 'string', 'example' => 'LIBIS'],
        'data'        => $list('LibisSalesLot'),
        'pagination'  => $ref('LibisPagination'),
        'ready_codes' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Lots with area, price per sqm and total selling price all present and not recorded yet — the page pre-selects them.'],
        'capacity'    => ['type' => 'object', 'additionalProperties' => true, 'description' => 'What the project still has: `name`, `area`, `recorded`, `remaining` (sqm) — the page does not let the awards go past it.'],
        'lot_areas'   => ['type' => 'object', 'additionalProperties' => ['type' => 'number'], 'description' => 'common_code → area (sqm) of every lot of the project.'],
        'totals'      => $obj([
            'lots' => ['type' => 'integer'], 'accounts' => ['type' => 'integer'],
            'area_sqm' => ['type' => 'number'], 'total_selling_price' => ['type' => 'number'],
        ]),
    ]))->addSchema('LibisAdjustment', $obj([
        'date'          => $str,
        'common_code'   => ['type' => 'string'],
        'awardee_name'  => $str, 'last_name' => $str, 'first_name' => $str, 'middle_name' => $str,
        'lot'           => ['type' => 'string', 'example' => 'Blk 3 Lot 12'],
        'project_code'  => $str, 'project_name' => $str,
        'area_sqm'      => $num, 'price_per_sqm' => $num,
        'type'          => ['type' => 'string', 'enum' => ['CANCELLATION', 'PRICE_INCREASE', 'PRICE_DECREASE', 'AREA_INCREASE', 'AREA_DECREASE']],
        'old_value'     => ['type' => 'number', 'description' => 'Price before (price types and cancellation) or area before (area types).'],
        'new_value'     => ['type' => 'number', 'description' => 'Price / area after; 0 for a cancellation.'],
        'amount_delta'  => ['type' => 'number', 'description' => 'Peso effect: new − old price; minus the whole price for a cancellation; 0 for area changes.'],
        'reference_no'  => ['type' => 'string', 'example' => 'LIBIS-CANCEL-123'],
        'remarks'       => $str,
    ]))->addSchema('LibisAdjustmentsResponse', $obj([
        'success'    => $ok,
        'source'     => ['type' => 'string', 'example' => 'LIBIS'],
        'browse'     => ['type' => 'boolean', 'description' => 'true when no `project_code` was given and one LIBIS page was read.'],
        'data'       => $list('LibisAdjustment'),
        'pagination' => $ref('LibisPagination'),
        'totals'     => $obj([
            'adjustments' => ['type' => 'integer'], 'cancellations' => ['type' => 'integer'],
            'price_increases' => ['type' => 'integer'], 'price_decreases' => ['type' => 'integer'],
            'area_increases' => ['type' => 'integer'], 'area_decreases' => ['type' => 'integer'],
            'amount_delta' => ['type' => 'number'],
        ]),
    ]))->addSchema('LibisItem', $obj([
        'common_code'  => ['type' => 'string', 'description' => 'The lot\'s common code (from the Sales Register / Sales Adjustments list).'],
        'project_code' => ['type' => 'string', 'description' => 'The LIBIS project code. Optional for awards; give it for cancellations (all items of ONE project).'],
    ], ['common_code']))->addSchema('LibisItemsRequest', $obj([
        'items' => ['type' => 'array', 'items' => $ref('LibisItem'), 'description' => 'The selected rows (at most 500 are read).'],
    ], ['items']))->addSchema('LibisProformaResponse', $obj([
        'success' => $ok,
        'data'    => $obj([
            'lots'                => ['type' => 'integer', 'description' => 'Number of lots that can be taken up.'],
            'accounts'            => ['type' => 'integer'],
            'area_sqm'            => ['type' => 'number'],
            'total_selling_price' => ['type' => 'number'],
            'lines'               => ['type' => 'array', 'description' => 'The proposed JEV lines.', 'items' => $obj([
                'account_code' => ['type' => 'string'], 'account_title' => ['type' => 'string'],
                'debit' => ['type' => 'number'], 'credit' => ['type' => 'number'],
            ])],
            'cost'                => ['type' => 'number', 'description' => 'Area × the project\'s cost per sqm.'],
            'revenue'             => ['type' => 'number', 'description' => 'Total selling price − cost.'],
            'particulars'         => ['type' => 'string', 'example' => 'Cost of Sales: 42 accounts; 849 sq. m.'],
            'credit'              => $account,
            'credit_options'      => ['type' => 'array', 'items' => $account, 'description' => 'The Merchandise Inventory accounts a Credit may be.'],
            'project'             => ['type' => 'object', 'additionalProperties' => true, 'description' => 'The project\'s Merchandise Inventory record, when found.'],
            'books'               => ['type' => 'array', 'items' => $obj(['value' => ['type' => 'string'], 'label' => ['type' => 'string']]), 'description' => 'Books of Accounts to pick from.'],
            'skipped'             => $obj([
                'already' => ['type' => 'integer', 'description' => 'Selected lots already recorded.'],
                'loss'    => ['type' => 'integer', 'description' => 'Lots without area / price / total selling price ("Loss").'],
                'failed'  => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Common codes not found in LIBIS.'],
            ]),
        ]),
    ]))->addSchema('LibisRecordRequest', $obj([
        'items'          => ['type' => 'array', 'items' => $ref('LibisItem')],
        'book_id'        => ['type' => 'integer', 'description' => 'Book of Accounts of the JEV (from the pro-forma `books`).'],
        'particulars'    => ['type' => 'string', 'description' => 'Optional; defaults to "Cost of Sales: N accounts; X sq. m.".'],
        'credit_account' => ['type' => 'string', 'description' => 'A Completed Development for Sale account. Replaced by the project\'s own account when its Merchandise Inventory record is found.'],
        'debits'         => ['type' => 'array', 'description' => 'The Debit rows; they must add up to the total selling price.', 'items' => $obj([
            'account_code' => ['type' => 'string'], 'amount' => ['type' => 'number'],
        ], ['account_code', 'amount'])],
        'entries'        => ['type' => 'array', 'description' => 'Alternative to `debits` + `credit_account`: the JEV lines exactly as the user set them (any account and amount; total Debit = total Credit; each row has a debit OR a credit; accounts must be active posting accounts).', 'items' => $obj([
            'account_code' => ['type' => 'string'], 'debit' => ['type' => 'number'], 'credit' => ['type' => 'number'],
        ], ['account_code'])],
    ], ['items', 'book_id']))->addSchema('LibisRecordResponse', $obj([
        'success' => $ok,
        'message' => ['type' => 'string', 'example' => '42 awards recorded to the Sales Register.'],
        'data'    => $obj([
            'jev_id'     => ['type' => 'integer'],
            'jev_no'     => ['type' => 'string'],
            'jev_status' => ['type' => 'string', 'description' => 'The JEV is created standalone and sent for approval.'],
            'recorded'   => ['type' => 'integer', 'description' => 'Awards recorded.'],
            'skipped'    => ['type' => 'object', 'additionalProperties' => true, 'description' => 'Selected awards left out and why (already recorded, Loss, not found).'],
        ]),
    ]))->addSchema('LibisCancelProformaResponse', $obj([
        'success' => $ok,
        'data'    => $obj([
            'lots'                => ['type' => 'integer'],
            'accounts'            => ['type' => 'integer'],
            'area_sqm'            => ['type' => 'number'],
            'total_selling_price' => ['type' => 'number', 'description' => 'Total of the cancelled awards: their selling price; when LIBIS gives none, area × price per sqm; else area × the project\'s cost per sqm.'],
            'basis'               => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['selling price', 'cost per sqm']]],
            'cost_per_sqm'        => ['type' => 'number'],
            'particulars'         => ['type' => 'string', 'example' => 'To cancel sales taken up for <project> due to change of lot assignment'],
            'debit'               => $account,
            'project'             => $obj([
                'name' => ['type' => 'string'], 'code' => $str, 'region' => $str, 'category' => $str,
                'book_id' => $str, 'book_name' => $str,
            ]),
            'books'               => ['type' => 'array', 'items' => $obj(['value' => ['type' => 'string'], 'label' => ['type' => 'string']])],
        ]),
    ]))->addSchema('LibisCancelRecordRequest', $obj([
        'items'       => ['type' => 'array', 'items' => $ref('LibisItem'), 'description' => 'All the awards of ONE project.'],
        'book_id'     => ['type' => 'integer'],
        'particulars' => ['type' => 'string'],
        'credits'     => ['type' => 'array', 'description' => 'The Credit rows the user chose; they must add up to the total of the cancelled awards. The Debit is fixed: the project\'s Completed Development for Sale account.', 'items' => $obj([
            'account_code' => ['type' => 'string'], 'amount' => ['type' => 'number'],
        ], ['account_code', 'amount'])],
    ], ['items', 'book_id', 'credits']))->addSchema('LibisCancelRecordResponse', $obj([
        'success' => $ok,
        'message' => ['type' => 'string', 'example' => '3 cancellations recorded.'],
        'data'    => $obj([
            'jev_id' => ['type' => 'integer'], 'jev_no' => ['type' => 'string'],
            'jev_status' => ['type' => 'string'], 'recorded' => ['type' => 'integer'],
        ]),
    ]));

    // ── what the 400 means, and the responses that do not apply to these routes ──────────────────────────────────
    $json = fn (string $schema) => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/' . $schema]]];
    $bad  = [
        'description' => 'The request could not be carried out — a LIBIS problem (unreachable, no key set, ...) or a business rule (nothing selected, JEV not balanced, Book missing, ...). The reason is in `message`. LIBIS problems answer 400, not 502.',
        'content'     => $json('LibisError'),
    ];
    $drop = ['403' => null, '404' => null, '422' => null];

    // ── the routes ────────────────────────────────────────────────────────────────────────────────────────────────
    $swagz->addTag('LIBIS Sales', 'The Merchandise Inventory page, tabs **Sales Register** and **Sales Adjustment**: the lot sales LIBIS reports, and the pro-forma JEV that takes them up (or reverses them) in FIMS.');

    $swagz->patchOperation('GET', '/api/libis-sales/projects', [
        'summary'     => 'Projects for the picker',
        'description' => "The Merchandise Inventory projects that have a Project Reference — the LIBIS project code — with how many Merchandise Inventory records carry it. Read from FIMS, not from LIBIS.\n\nRoute file: `app/routes/libis_sales.php`.",
        'responses'   => ['200' => ['description' => 'The projects', 'content' => $json('LibisProjectsResponse')], '400' => $bad] + $drop,
    ])->patchOperation('GET', '/api/libis-sales/register', [
        'summary'     => 'Sales Register of one project',
        'description' => "The AWARDED lots of ONE project, read from LIBIS (`GET {LIBIS_API_BASE}/fims/lot-sales`) and grouped by lot (`common_code`). Lots already recorded in FIMS are left out. The project's rows are kept for 5 minutes, so the first call after that can take several seconds.\n\n`search` matches the awardee, the lot (common code, phase / block / lot), the sales report no. and the remarks.\n\nRoute file: `app/routes/libis_sales.php`.",
        'parameters'  => [
            ['name' => 'project_code', 'required' => true, 'description' => 'The LIBIS project code (the Project Reference). Without it the answer is 400 "Enter the project code first."'],
            ['name' => 'search', 'description' => 'Awardee, lot, sales report no. or remarks contains this text.'],
            ['name' => 'page', 'schema' => ['type' => 'integer', 'default' => 1, 'minimum' => 1]],
            ['name' => 'limit', 'schema' => ['type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 200], 'description' => 'Rows per page (at most 200).'],
        ],
        'responses'   => ['200' => ['description' => 'One page of lots with totals', 'content' => $json('LibisSalesRegisterResponse')], '400' => $bad] + $drop,
    ])->patchOperation('GET', '/api/libis-sales/adjustments', [
        'summary'     => 'Sales Adjustments from LIBIS',
        'description' => "The adjustments LIBIS reports, derived from its rows: a **cancellation** (the award's selling price goes back), a **price** increase / decrease (a history entry whose old price differs from the current one) and an **area** increase / decrease (no peso effect of its own). Newest first.\n\nWith `project_code` the whole project is read and paged here. Without it LIBIS is browsed one page of 1,000 rows at a time and `page` is LIBIS's page (`browse: true` in the answer).\n\nRoute file: `app/routes/libis_sales.php`.",
        'parameters'  => [
            ['name' => 'project_code', 'required' => false, 'description' => 'The LIBIS project code. Optional: leave out to browse LIBIS page by page.'],
            ['name' => 'type', 'schema' => ['type' => 'string', 'enum' => ['CANCELLATION', 'PRICE_INCREASE', 'PRICE_DECREASE', 'AREA_INCREASE', 'AREA_DECREASE']], 'description' => 'Only this kind of adjustment (the totals still count all kinds).'],
            ['name' => 'search', 'description' => 'Awardee, lot or reference contains this text.'],
            ['name' => 'page', 'schema' => ['type' => 'integer', 'default' => 1, 'minimum' => 1]],
            ['name' => 'limit', 'schema' => ['type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 200], 'description' => 'Rows per page with `project_code` (at most 200).'],
        ],
        'responses'   => ['200' => ['description' => 'Adjustments with totals', 'content' => $json('LibisAdjustmentsResponse')], '400' => $bad] + $drop,
    ])->patchOperation('POST', '/api/libis-sales/proforma', [
        'summary'     => 'Pro-forma JEV for selected awards',
        'description' => "\"Record selected awards to Sales Register\" — step 1. Reads the selected lots from LIBIS **again** (nothing is taken from the browser) and answers the JEV window: totals, the proposed lines, the fixed Credit account (the project's Completed Development for Sale account) and the Books to choose from. Lots already recorded, without a price (\"Loss\") or not found in LIBIS are left out and counted in `skipped`. Nothing is saved.\n\nAnswers 400 with `warning` when the awards do not match a Merchandise Inventory project or would go past what the project has left.\n\nRoute file: `app/routes/libis_sales.php`.",
        'requestBody' => ['required' => true, 'content' => $json('LibisItemsRequest')],
        'responses'   => ['200' => ['description' => 'The pro-forma JEV', 'content' => $json('LibisProformaResponse')], '400' => $bad] + $drop,
    ])->patchOperation('POST', '/api/libis-sales/record', [
        'summary'     => 'Record selected awards to the Sales Register',
        'description' => "\"Record selected awards to Sales Register\" — step 2. Submits the pro-forma: creates the JEV standalone and sends it for approval, then saves ONE row in `fims.merchandise_inventory` (type `SR-AWARDED`: the totals and the common codes) which keeps those lots out of the Sales Register list. The lots are read from LIBIS again; only the common code, number of accounts, price per sqm, total selling price, SR number and SR date are kept.\n\nSend either `debits` (+ `credit_account`) or `entries`. Debits must equal the total selling price.\n\nThis route **writes** (a JEV and a Merchandise Inventory row).\n\nRoute file: `app/routes/libis_sales.php`.",
        'requestBody' => ['required' => true, 'content' => $json('LibisRecordRequest')],
        'responses'   => ['200' => ['description' => 'Recorded', 'content' => $json('LibisRecordResponse')], '400' => $bad] + $drop,
    ])->patchOperation('POST', '/api/libis-sales/cancel-proforma', [
        'summary'     => 'Pro-forma JEV for selected cancellations',
        'description' => "Sales Adjustment → \"Record selected cancellations\" — step 1. The selected cancelled awards (all of ONE project) are read from LIBIS again. LIBIS returns a cancelled award without a price, so each amount is its selling price, else area × price per sqm, else area × the project's cost per sqm (`basis`). Answers the JEV window with the fixed Debit account. Nothing is saved.\n\nRoute file: `app/routes/libis_sales.php`.",
        'requestBody' => ['required' => true, 'content' => $json('LibisItemsRequest')],
        'responses'   => ['200' => ['description' => 'The pro-forma JEV', 'content' => $json('LibisCancelProformaResponse')], '400' => $bad] + $drop,
    ])->patchOperation('POST', '/api/libis-sales/cancel-record', [
        'summary'     => 'Record selected cancellations',
        'description' => "Sales Adjustment → \"Record selected cancellations\" — step 2. Debit = the project's Completed Development for Sale account for the TOTAL of the cancelled awards (fixed); Credit = the accounts sent in `credits`, which must add up to that total. The JEV is created standalone and sent for approval, and ONE row is saved in `fims.merchandise_inventory` (type `SR-CANCELLATION`: the totals and the common codes).\n\nThis route **writes**.\n\nRoute file: `app/routes/libis_sales.php`.",
        'requestBody' => ['required' => true, 'content' => $json('LibisCancelRecordRequest')],
        'responses'   => ['200' => ['description' => 'Recorded', 'content' => $json('LibisCancelRecordResponse')], '400' => $bad] + $drop,
    ]);

    // ════════════════════════════════════════════════════════════════════════════════════════════════════════════════
    // Chart of Accounts (app/routes/chart_of_accounts.php) and Bank Management (app/routes/bank-management.php)
    // ════════════════════════════════════════════════════════════════════════════════════════════════════════════════
    $swagz->addTag('Chart Of Accounts', 'The NGAS chart of accounts of FIMS (`fims.chart_of_accounts`): lookups for pickers and account maintenance. General Ledger accounts and their Subsidiary Ledger (SL) children are the same table — an SL is a leaf account with a parent.');
    $swagz->addTag('Bank Management', 'The NHA bank accounts (`fims.bank_accounts`): the register, the option lists other forms pick a bank account from, the GL / SL tag of each account, and Fund Sweeping into the Main Depository.');

    $tf   = ['type' => 'string', 'enum' => ['1'], 'description' => 'Send `1` to switch it on.'];
    $id   = fn (string $what) => ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'], 'description' => $what];
    $page = ['name' => 'page', 'schema' => ['type' => 'integer', 'default' => 1, 'minimum' => 1]];
    $coaFilters = [
        ['name' => 'search', 'description' => 'Account code or title contains this text.'],
        ['name' => 'account_type', 'description' => 'Only this account type (Asset, Liability, Equity, Revenue, Expense, ...).'],
        ['name' => 'region_code', 'description' => 'Only this region\'s accounts. Overridden by the signed-in user\'s own region scope when they have one.'],
        ['name' => 'project_code', 'description' => 'Only the accounts of this project.'],
        ['name' => 'status', 'description' => 'Active or Inactive.'],
    ];

    $swagz->addSchema('ChartAccountInput', $obj([
        'account_code'        => ['type' => 'string', 'example' => '1-01-01-010', 'description' => 'Required on add; must not exist yet.'],
        'account_title'       => ['type' => 'string', 'description' => 'Required on add.'],
        'account_id'          => ['type' => 'string', 'description' => 'Left out on add: the next number is used.'],
        'account_type'        => ['type' => 'string'],
        'parent_account_id'   => ['type' => 'string', 'description' => 'The `account_id` of the parent (an SL has one); must exist.'],
        'posting_allowed'     => ['type' => 'boolean'],
        'status'              => ['type' => 'string', 'enum' => ['Active', 'Inactive']],
        'source_document'     => ['type' => 'string'],
        'region_code'         => ['type' => 'string', 'description' => 'Replaced by the user\'s own region when they have a region scope.'],
        'project_code'        => ['type' => 'string'],
        'account_purpose'     => ['type' => 'string'],
        'books'               => ['type' => 'string'],
        'for_budget_proposal' => ['type' => 'boolean', 'description' => 'The account may be picked on a Budget Request.'],
    ]))->addSchema('BankAccountInput', $obj([
        'account_name'               => ['type' => 'string', 'description' => 'Required on store.'],
        'account_number'             => ['type' => 'string', 'description' => 'Required on store; must be unique.'],
        'bank_name'                  => ['type' => 'string', 'description' => 'Required on store.'],
        'bank_branch'                => ['type' => 'string'],
        'account_type'               => ['type' => 'string', 'enum' => ['CURRENT', 'SAVINGS', 'NON_DRAWING_SAVINGS', 'TIME_DEPOSIT', 'TRUST']],
        'status'                     => ['type' => 'string', 'enum' => ['ACTIVE', 'DORMANT', 'CLOSED'], 'default' => 'ACTIVE'],
        'rc_id'                      => ['type' => 'string', 'description' => 'Region / office (`/lookup/responsibility-centers`); must exist.'],
        'coa_account_id'             => ['type' => 'string', 'description' => 'GL account (`account_id` of the chart of accounts); must exist.'],
        'sl_code'                    => ['type' => 'string', 'description' => 'Subsidiary-ledger account (`account_id`); must exist. The account\'s posting code is worked out from it.'],
        'is_main_depository'         => ['type' => 'boolean', 'description' => 'A plain flag: any number of accounts may carry it.'],
        'main_depository_account_id' => ['type' => 'string', 'description' => 'The Main Depository account this one is swept into.'],
        'date_opened'                => ['type' => 'string', 'format' => 'date'],
        'last_transaction_date'      => ['type' => 'string', 'format' => 'date'],
    ]));

    // ── Chart of Accounts ─────────────────────────────────────────────────────────────────────────────────────────
    $swagz->patchOperation('GET', '/api/chart_of_accounts/all', [
        'summary'     => 'Accounts for a dropdown (no paging)',
        'description' => "Fetch all, no pagination — for dropdowns. Default: the active accounts matching `search`.\n\n`prefix` (legacy): the postable accounts under that chart branch (e.g. `5-01`). `postable_only=1`: every active, postable account whatever its branch — the Budget Request form's Account Code picker; with `for_budget_proposal=1` only the accounts flagged for budget proposal. `sl_only=1`: true Subsidiary Ledger accounts (a leaf account with a parent) **with `account_id`**, for pickers that write into a `*_code` column joined by `account_id` (`accountable_officers.sl_code`, `vendors.sl_code`) — not the same shape as `/voucher/sl-codes`.\n\nNote the path: `chart_of_accounts` with underscores (the other routes use hyphens).\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => [
            ['name' => 'search', 'description' => 'Account code or title contains this text.'],
            ['name' => 'prefix', 'description' => 'Legacy: only the postable accounts under this branch, e.g. `5-01`.'],
            ['name' => 'postable_only', 'schema' => $tf],
            ['name' => 'for_budget_proposal', 'schema' => $tf, 'description' => 'With `postable_only=1`: only accounts flagged for budget proposal.'],
            ['name' => 'sl_only', 'schema' => $tf, 'description' => 'Only Subsidiary Ledger accounts, with `account_id`.'],
        ],
    ])->patchOperation('GET', '/api/chart-of-accounts/my-scope', [
        'summary'     => 'Region scope of the signed-in user',
        'description' => "The user's region scope; the Chart of Accounts page locks its Region filter with it (`region_code` null = no restriction).\n\nRoute file: `app/routes/chart_of_accounts.php`.",
    ])->patchOperation('GET', '/api/chart-of-accounts/all', [
        'summary'     => 'All accounts, filtered and region-scoped (no paging)',
        'description' => "Every account matching the filters, not paged — the Chart of Accounts page tree and its parent picker. Region-scoped: a user with a region sees only that region's accounts.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => $coaFilters,
    ])->patchOperation('GET', '/api/chart-of-accounts/regions', [
        'summary'     => 'Regions lookup',
        'description' => "For the Region filter / dropdown.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
    ])->patchOperation('GET', '/api/chart-of-accounts/projects', [
        'summary'     => 'Projects lookup',
        'description' => "For the Project filter / dropdown.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
    ])->patchOperation('GET', '/api/chart-of-accounts/list', [
        'summary'     => 'Accounts, paged',
        'description' => "The same filters as `/chart-of-accounts/all`, with paging. Region-scoped.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => array_merge($coaFilters, [$page, ['name' => 'limit', 'schema' => ['type' => 'integer', 'default' => 10, 'minimum' => 1], 'description' => 'Rows per page.']]),
    ])->patchOperation('GET', '/api/chart-of-accounts/read/{id}', [
        'summary'     => 'One account',
        'description' => "Answers 404 when the account is outside the user's region scope.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => [$id('The account\'s `account_id`.')],
    ])->patchOperation('POST', '/api/chart-of-accounts/add', [
        'summary'     => 'Add an account',
        'description' => "Needs `account_code` (unique) and `account_title`; `parent_account_id`, when given, must exist. A user with a region scope always adds into their own region. Answers 201 on success.\n\nThis route **writes**.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'requestBody' => ['required' => true, 'content' => $json('ChartAccountInput')],
        'responses'   => ['201' => ['description' => 'Account created', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Success']]]]],
    ])->patchOperation('PUT', '/api/chart-of-accounts/update/{id}', [
        'summary'     => 'Update an account',
        'description' => "Send the fields to change. 404 when the account is outside the user's region scope.\n\nThis route **writes**.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => [$id('The account\'s `account_id`.')],
        'requestBody' => ['required' => true, 'content' => $json('ChartAccountInput')],
    ])->patchOperation('PATCH', '/api/chart-of-accounts/{id}/toggle-status', [
        'summary'     => 'Toggle Active / Inactive',
        'description' => "This route **writes**.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => [$id('The account\'s `account_id`.')],
    ])->patchOperation('DELETE', '/api/chart-of-accounts/delete/{id}', [
        'summary'     => 'Delete an account',
        'description' => "This route **writes**.\n\nRoute file: `app/routes/chart_of_accounts.php`.",
        'parameters'  => [$id('The account\'s `account_id`.')],
    ]);

    // ── Bank Management ───────────────────────────────────────────────────────────────────────────────────────────
    $rcParam = fn (string $d) => ['name' => 'rc_id', 'required' => true, 'description' => $d];
    $swagz->patchOperation('GET', '/api/bank-management/stats', [
        'summary'     => 'Bank account counts (KPI cards)',
        'description' => "`total`, `active`, `dormant`, `closed`, and `near_dormant` (active accounts whose last transaction was 300–365 days ago).\n\nRoute file: `app/routes/bank-management.php`.",
    ])->patchOperation('GET', '/api/bank-management/list', [
        'summary'     => 'Bank accounts (register)',
        'description' => "Every bank account with its region / office, GL and SL account and Main Depository names, in the DataTables shape `{ draw, recordsTotal, recordsFiltered, data[] }`.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [
            ['name' => 'status', 'schema' => ['type' => 'string', 'enum' => ['ACTIVE', 'DORMANT', 'CLOSED']], 'description' => 'Only this status.'],
            ['name' => 'search', 'description' => 'Account name, account number or bank name contains this text.'],
            ['name' => 'draw', 'schema' => ['type' => 'integer'], 'description' => 'DataTables counter, echoed back.'],
        ],
    ])->patchOperation('GET', '/api/bank-management/all', [
        'summary'     => 'Every bank account (option list)',
        'description' => "`bank_account_id`, `account_name`, `account_number`, `bank_name`, `account_type` (CURRENT / SAVINGS / NON_DRAWING_SAVINGS / TIME_DEPOSIT / TRUST, or null), `status`, `is_active` of every account **whatever its status** — the option list for a \"Bank Account No.\" dropdown outside this page (the SARO / NCA form). Deliberately not limited to active accounts: a SARO may sit on an account that has since gone dormant or closed.\n\nRoute file: `app/routes/bank-management.php`.",
    ])->patchOperation('GET', '/api/bank-management/dormancy-alerts', [
        'summary'     => 'Accounts nearing dormancy',
        'description' => "Active accounts whose last transaction was 300–365 days ago, oldest first, with `days_inactive`.\n\nRoute file: `app/routes/bank-management.php`.",
    ])->patchOperation('GET', '/api/bank-management/lookup/responsibility-centers', [
        'summary'     => 'Regions / offices lookup',
        'description' => "The active responsibility centers (`rc_id`, `rc_code`, `rc_name`) for the Region / Office field.\n\nRoute file: `app/routes/bank-management.php`.",
    ])->patchOperation('GET', '/api/bank-management/accounts-for-region', [
        'summary'     => 'Accounts to pick a Main Depository from',
        'description' => "Every account (any account, not just the one being edited) with its region / office and Main Depository fields. `rc_id` is sent by the page, but the query does not filter on it.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [['name' => 'rc_id', 'required' => false, 'description' => 'Region / office the page is on (not used to filter).']],
    ])->patchOperation('GET', '/api/bank-management/fund-sweep/preview', [
        'summary'     => 'Fund Sweeping preview',
        'description' => "The accounts of one region / office with the balance of deposits not yet swept: deposits dated up to **yesterday**, weekends excluded, with no lower bound.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [$rcParam('The region / office whose accounts are previewed.')],
    ])->patchOperation('POST', '/api/bank-management/fund-sweep/process', [
        'summary'     => 'Sweep the deposits',
        'description' => "Sweeps the un-swept deposits (the same cutoff as the preview) of the chosen accounts into their Main Depository. With `book_id` it also creates, per swept account, the settlement JEV as a DRAFT (Dr the Main Depository's SL / GL code, Cr the swept account's) and links it to the FTLA; a JEV failure keeps the FTLA and is reported as `jev_error` on that row.\n\nThis route **writes**.\n\nRoute file: `app/routes/bank-management.php`.",
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $obj([
            'rc_id'       => ['type' => 'string', 'description' => 'The region / office.'],
            'account_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '`bank_account_id` of the accounts to sweep.'],
            'book_id'     => ['type' => 'integer', 'description' => 'Optional: the Book of Accounts of the settlement JEVs. Without it no JEV is created.'],
        ], ['rc_id', 'account_ids'])]]],
    ])->patchOperation('GET', '/api/bank-management/fund-sweep/deposits', [
        'summary'     => 'Deposits behind an account\'s sweep balance',
        'description' => "The individual Deposit rows that make up one account's balance in the preview, so the Fund Sweeping tab can show what it is about to sweep.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [['name' => 'bank_account_id', 'required' => true, 'schema' => ['type' => 'integer'], 'description' => 'The account.']],
    ])->patchOperation('POST', '/api/bank-management/store', [
        'summary'     => 'Register a bank account',
        'description' => "Needs `account_name`, `account_number` (unique), `bank_name`, a valid `rc_id`, GL (`coa_account_id`) and SL (`sl_code`) account. The account's posting code is taken from the SL. Answers `{ success, data: { bank_account_id } }`.\n\nThis route **writes**.\n\nRoute file: `app/routes/bank-management.php`.",
        'requestBody' => ['required' => true, 'content' => $json('BankAccountInput')],
    ])->patchOperation('GET', '/api/bank-management/{id}', [
        'summary'     => 'One bank account',
        'parameters'  => [$id('The `bank_account_id`.')],
        'description' => "Route file: `app/routes/bank-management.php`.",
    ])->patchOperation('POST', '/api/bank-management/{id}/update', [
        'summary'     => 'Update a bank account',
        'description' => "Same fields as registering. This route **writes** (and logs the change).\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [$id('The `bank_account_id`.')],
        'requestBody' => ['required' => true, 'content' => $json('BankAccountInput')],
    ])->patchOperation('POST', '/api/bank-management/{id}/status', [
        'summary'     => 'Change the status',
        'description' => "ACTIVE, DORMANT or CLOSED. This route **writes**.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [$id('The `bank_account_id`.')],
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $obj([
            'status' => ['type' => 'string', 'enum' => ['ACTIVE', 'DORMANT', 'CLOSED']],
        ], ['status'])]]],
    ])->patchOperation('POST', '/api/bank-management/{id}/tag-account-code', [
        'summary'     => 'Tag the GL / SL account',
        'description' => "Quick tag of the account's GL (`coa_account_id`) and SL (`sl_code`) chart-of-accounts entries. This route **writes**.\n\nRoute file: `app/routes/bank-management.php`.",
        'parameters'  => [$id('The `bank_account_id`.')],
        'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $obj([
            'coa_account_id' => ['type' => 'string', 'description' => 'GL account (`account_id`).'],
            'sl_code'        => ['type' => 'string', 'description' => 'SL account (`account_id`).'],
        ], ['coa_account_id', 'sl_code'])]]],
    ]);
};
