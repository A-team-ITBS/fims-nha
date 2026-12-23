<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * CRUD for fims.budget_allocation — the Memo Request page (memo / PR / PO
 * tracking per fiscal year, requesting RC and district).
 *
 * Soft-deleted via deleted_at, same as ComponentTypeService. A new memo request
 * starts as the 'Draft' status (fims.settings_status, status_for =
 * 'budget_allocation'). Program / Sub-Program / Project are referenced by code.
 * requesting_district_id points at uac.departments and requesting_rc_id at
 * fims.responsibility_code (rc_id); neither carries a DB foreign key (see
 * "08 - budget_allocation_add_fk.sql"), so they are validated here instead.
 *
 * user_id (the creator) and requesting_rc_id (the creator's Responsibility Center,
 * uac.users.rc_id) are set on create only and are never taken from the body.
 */
class BudgetAllocationService
{
    private string $table = 'fims.budget_allocation';
    private string $tableFiscalYear = 'fims.fiscal_year';
    private string $tableVendor = 'fims.vendors';
    private string $tableStatus = 'fims.settings_status';
    private string $tableProgram = 'fims.program';
    private string $tableSubProgram = 'fims.sub_program';
    private string $tableProject = 'fims.project';
    private string $tableAllocationProject = 'fims.budget_allocation_project';
    private string $tableBudgetLineItem = 'fims.budget_line_items';
    private string $tableChartOfAccounts = 'fims.chart_of_accounts';
    private string $tableSubComponentType = 'fims.sub_component_type';
    private string $tableDepartment = 'uac.departments';
    private string $tableUser = 'uac.users';
    private string $tableRc = 'fims.responsibility_code';
    private string $tableCaf = 'fims.caf';
    private string $tableFundTracking = 'fims.fund_tracking';
    private string $tableFundTrackingType = 'fims.fund_tracking_type';

    /** settings_status.status_for value that scopes this table's statuses. */
    private const STATUS_FOR = 'budget_allocation';

    /** Longest "Return" remarks accepted (characters); the Process modal's textarea uses the same limit. */
    public const REMARKS_MAX_LENGTH = 2000;

    /**
     * The statuses of the review step, by NAME (their ids differ per install, so they are looked up — see
     * getStatusIdByName()). A request is "For Review" once its requester submits it; the Financial Management
     * Department then moves it step by step to Approved, or to Returned (process(), REVIEW_STEPS). Seeded by
     * sample_data/06 and 07 and seed_data/04, 17, 18.
     */
    private const STATUS_FOR_REVIEW = 'For Review';
    private const STATUS_FOR_DIVISION_CHIEF = 'For Division Chief';
    private const STATUS_FOR_DIVISION_MANAGER = 'For Division Manager';
    private const STATUS_FOR_DEPARTMENT_MANAGER = 'For Department Manager';
    private const STATUS_APPROVED = 'Approved';
    private const STATUS_RETURNED = 'Returned';
    private const STATUS_RETURNED_TO_BUDGET_OFFICER = 'Returned to Budget Officer';
    private const STATUS_RETURNED_TO_DIVISION_CHIEF = 'Returned to Division Chief';
    private const STATUS_RETURNED_TO_DIVISION_MANAGER = 'Returned to Division Manager';

    /**
     * The review chain inside FMD, one step per status: who acts on a request in that status (the NAME of a
     * uac.user_levels row — its id differs per install), the status an approval ('next') moves it to and the status a
     * Return ('return') moves it to. Only the last approval ('Approved') gives the request its allocation number.
     *
     *   For Review  -> Budget Officer -> For Division Chief -> FMD Division Chief -> For Division Manager
     *               -> FMD Division Manager -> For Department Manager -> FMD Department Manager -> Approved
     *
     * (A new Division Chief step was inserted right after the first one — "02 - alter_table/88" (fims) renames the
     * "Returned to ..." status that used to read "Returned to Section Chief". The first step's actor is the SAME
     * "Budget Officer" uac.user_levels row BudgetReqService's own review chain uses — deliberately shared, not a
     * separate "FMD Budget Officer" level: "00 - uac/02 - alter_table/07" merges any such level a database already
     * has into it. Holding "Budget Officer" therefore grants both chains; there is no FMD-only variant of it.)
     *
     * A Return goes back ONE step, to the user who endorsed it, who then sees it in their own status and can endorse
     * it again or return it further; only the Budget Officer's Return reaches the requesting office ('Returned'):
     *   Department Manager returns -> 'Returned to Division Manager' (acted on by the Division Manager)
     *   Division Manager returns   -> 'Returned to Division Chief'   (acted on by the Division Chief)
     *   Division Chief returns     -> 'Returned to Budget Officer'   (acted on by the Budget Officer)
     *   Budget Officer returns     -> 'Returned'                     (back to the requesting office)
     */
    private const REVIEW_STEPS = [
        self::STATUS_FOR_REVIEW => [
            'actor' => 'Budget Officer',         'next' => self::STATUS_FOR_DIVISION_CHIEF,     'return' => self::STATUS_RETURNED,
        ],
        self::STATUS_FOR_DIVISION_CHIEF => [
            'actor' => 'FMD Division Chief',     'next' => self::STATUS_FOR_DIVISION_MANAGER,   'return' => self::STATUS_RETURNED_TO_BUDGET_OFFICER,
        ],
        self::STATUS_FOR_DIVISION_MANAGER => [
            'actor' => 'FMD Division Manager',   'next' => self::STATUS_FOR_DEPARTMENT_MANAGER, 'return' => self::STATUS_RETURNED_TO_DIVISION_CHIEF,
        ],
        self::STATUS_FOR_DEPARTMENT_MANAGER => [
            'actor' => 'FMD Department Manager', 'next' => self::STATUS_APPROVED,               'return' => self::STATUS_RETURNED_TO_DIVISION_MANAGER,
        ],
        self::STATUS_RETURNED_TO_BUDGET_OFFICER => [
            'actor' => 'Budget Officer',         'next' => self::STATUS_FOR_DIVISION_CHIEF,     'return' => self::STATUS_RETURNED,
        ],
        self::STATUS_RETURNED_TO_DIVISION_CHIEF => [
            'actor' => 'FMD Division Chief',     'next' => self::STATUS_FOR_DIVISION_MANAGER,   'return' => self::STATUS_RETURNED_TO_BUDGET_OFFICER,
        ],
        self::STATUS_RETURNED_TO_DIVISION_MANAGER => [
            'actor' => 'FMD Division Manager',   'next' => self::STATUS_FOR_DEPARTMENT_MANAGER, 'return' => self::STATUS_RETURNED_TO_DIVISION_CHIEF,
        ],
    ];

    /**
     * The clock an allocation number is stamped with. The number carries the year, quarter and month of the day it
     * is given, and the agency works in Philippine time — the server itself runs on UTC, which would date a number
     * wrongly for the first eight hours of a month.
     */
    private const ALLOCATION_NUMBER_TIMEZONE = 'Asia/Manila';

    /** VARCHAR columns → max length. Program / Sub-Program / Project moved to fims.budget_allocation_project
     *  (one row per project block, see normalizeProjectBlocksShape() / resolveProjectBlocks()) — a record can
     *  now cover several, so they are no longer columns on this table. */
    private const STRING_FIELDS = [
        'allocation_type' => 20,
        'allocation_number' => 100,
        'document_type' => 20,
        'pr_number' => 50,
        'po_number' => 50,
        'workflow_route' => 20,
        'payee_name' => 255, // free-text Payee, mutually exclusive with vendor_id — see normalize() and validateReferences()
        'purpose' => 100, // the Memo Request form's Purpose pick, free text (e.g. "Bidding Purpose", "Others") — see "02 - alter_table/86"
    ];

    /** VARCHAR columns of ONE project block (fims.budget_allocation_project) → max length. Same widths as the
     *  record-level columns these replaced (see the STRING_FIELDS comment above, pre-multi-project). */
    private const BLOCK_STRING_FIELDS = [
        'program_code' => 64,
        'sub_program_code' => 64,
        'project_code' => 64,
    ];

    /**
     * fund_tracking_id is the SARO a CBA's balance is checked against ("03 - alter_table/68"): CBA only, a live fims.fund_tracking SARO — see validateReferences(). Sending it
     * empty (or null) on an update takes the SARO off the request.
     */
    private const INT_FIELDS = [
        'fiscal_year', 'requesting_district_id',
        'vendor_id', 'parent_id', 'category_id', 'status_id', 'fund_tracking_id', 'ref_id',
    ];

    /**
     * VARCHAR(50), the creator's fims.responsibility_code.rc_id. Deliberately NOT in STRING_FIELDS:
     * it is never read from the body — create() fills it from the verified user (see requestingRcOf()).
     */
    private const REQUESTING_RC_FIELD = 'requesting_rc_id';

    /**
     * request_referrence_no (VARCHAR(50), "RR-001", "RR-002", ...) is generated BY THE DATABASE: the column's DEFAULT
     * takes the next value of a sequence (alter_table/19). It is deliberately in none of the writable lists above, so
     * a body value is ignored: create() never names the column (the default always applies) and update() can never
     * change or blank it. Note the spelling — it is the column's name. List / read return it; create returns the
     * one just generated.
     */
    private const GENERATED_REFERENCE_FIELD = 'request_referrence_no';

    private const AMOUNT_FIELDS = ['pr_amount', 'po_amount'];

    /**
     * A project block's Program / Sub-Program / Project that does not exist yet can be TYPED instead of picked: the
     * block then carries its name (and no code) and it is created here, together with the memo request — see
     * resolveProjectBlocks(). block key => level. The three name fields are VARCHAR(255).
     */
    private const TYPED_NAME_FIELDS = ['program' => 'program_name', 'sub_program' => 'sub_program_name', 'project' => 'project_name'];
    private const TYPED_NAME_MAX = 255;

    /** Largest amount accepted (NUMERIC(18,2) holds more; this keeps float math exact to the centavo). */
    private const MAX_AMOUNT = 9999999999999.99;

    /** Every column of this table — used by list / all (per-block data, including line_transaction, is attached
     *  separately as `projects` — see fetchProjectBlocksFor()). */
    private const LIST_COLUMNS = 'a.allocation_id, a.request_referrence_no, a.allocation_type, a.allocation_number, a.fiscal_year,
        a.requesting_rc_id, a.requesting_district_id,
        a.vendor_id, a.payee_name, a.parent_id, a.ref_id, a.document_type, a.description, a.pr_number, a.pr_amount, a.po_number, a.po_amount,
        a.workflow_route, a.category_id, a.purpose, a.multiple_node_id, a.status_id, a.user_id, a.is_fully_utilized,
        a.created_at, a.updated_at';

    // -----------------------------------------------------------------------
    // Fetch all — no pagination (for /budget_allocation/all, e.g. the Parent picker)
    // Fetch with pagination (for /budget_allocation/list) when $page is provided
    //
    // $filters: search, fiscal_year, status_id, status (a status NAME), allocation_type, exclude_id,
    //           rc_id (the requesting office — see below),
    //           document_type (CO / COE, comma-separated for several), category_id, requesting_rc_id + requesting_district_id
    //           (narrow to ONE requesting office / district — see below), sort_by + sort_dir (see orderSql()),
    //           class_totals (truthy: every row also carries ps_total / mooe_total / equipment_total — see classTotalColumnsSql())
    // -----------------------------------------------------------------------
    public function fetchAlls(?int $page = null, int $limit = 10, array $filters = []): array
    {
        try {
            $where = ['a.deleted_at IS NULL'];

            $search = trim((string) ($filters['search'] ?? ''));
            if ($search !== '') {
                $s = App\QuotedValue('%'.$search.'%', DataType::STRING, 'DB');
                $where[] = "(a.request_referrence_no ILIKE {$s} OR a.allocation_number ILIKE {$s} OR a.pr_number ILIKE {$s}
                             OR a.po_number ILIKE {$s} OR a.description ILIKE {$s} OR v.vendor_name ILIKE {$s})";
            }
            if (($fy = $this->intFilter($filters, 'fiscal_year')) !== null) {
                $where[] = "a.fiscal_year = {$fy}";
            }
            if (($statusId = $this->intFilter($filters, 'status_id')) !== null) {
                $where[] = "a.status_id = {$statusId}";
            }
            // status: a status NAME (settings_status.name of a memo-request status, e.g. "Approved") for callers that
            // cannot know the id — it differs per install, which is also why Draft is looked up by name. A name that
            // matches no status matches no row: it never falls back to "everything".
            $statusName = trim((string) ($filters['status'] ?? ''));
            if ($statusName !== '') {
                $where[] = "a.status_id IN (SELECT s.id FROM {$this->tableStatus} s WHERE s.status_for = "
                    .App\QuotedValue(self::STATUS_FOR, DataType::STRING, 'DB')
                    .' AND LOWER(s.name) = LOWER('.App\QuotedValue($statusName, DataType::STRING, 'DB').'))';
            }
            if (($excludeId = $this->intFilter($filters, 'exclude_id')) !== null) {
                $where[] = "a.allocation_id <> {$excludeId}";
            }
            // with_balance: only CBAs/CFAs that still hold at least one 'active' earmark — a CBA fully drawn by
            // RFAs/LAAs has every one of its earmark rows flipped to 'converted' (amount 0), so it can fund no
            // further RFA/LAA (BudgetLineItemService::convertEarmarkForRfaApproval()). Used by the RFA/LAA form's
            // Parent CBA picker (budget-allocation-form.php) so a depleted CBA never shows up to draw from.
            if (filter_var($filters['with_balance'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $where[] = "EXISTS (SELECT 1 FROM fims.budget_line_item_earmark e
                                     WHERE e.allocation_id = a.allocation_id AND e.status = 'active' AND e.amount > 0)";
            }
            // rc_id: only the requests of this office (requesting_rc_id) AND of the offices under it — a parent office also
            // sees its child offices' requests (a Region 3 user sees Region 3's district offices too), exactly as
            // BudgetReqService::fetchAlls does. '' = every office. The routes fill this from the LOGGED-IN user, never
            // from what the client sent (see budget_allocation.php).
            $rcId = trim((string) ($filters['rc_id'] ?? ''));
            if ($rcId !== '') {
                $rcIds = GlobalService::getRcIdsInScope($rcId) ?: [$rcId];
                $where[] = 'a.requesting_rc_id IN ('.implode(', ', array_map(
                    fn ($id) => App\QuotedValue($id, DataType::STRING, 'DB'),
                    $rcIds
                )).')';
            }
            // allocation_type: one type ("CBA") or several, comma-separated ("RFA,LAA" — the RFA / LAA memo request page lists both).
            $types = array_values(array_filter(array_map('trim', explode(',', (string) ($filters['allocation_type'] ?? ''))), 'strlen'));
            if ($types) {
                $where[] = 'UPPER(a.allocation_type) IN ('.implode(', ', array_map(
                    fn ($t) => 'UPPER('.App\QuotedValue($t, DataType::STRING, 'DB').')',
                    $types
                )).')';
            }
            // document_type: one ("COE") or several, comma-separated ("CO,COE") — the Document Type the request was filed under
            // (the Budget Allocation dashboard's CO / COE / both filter).
            $docTypes = array_values(array_filter(array_map('trim', explode(',', (string) ($filters['document_type'] ?? ''))), 'strlen'));
            if ($docTypes) {
                $where[] = 'UPPER(a.document_type) IN ('.implode(', ', array_map(
                    fn ($t) => 'UPPER('.App\QuotedValue($t, DataType::STRING, 'DB').')',
                    $docTypes
                )).')';
            }
            if (($categoryId = $this->intFilter($filters, 'category_id')) !== null) {
                $where[] = "a.category_id = {$categoryId}";
            }
            if (($districtId = $this->intFilter($filters, 'requesting_district_id')) !== null) {
                $where[] = "a.requesting_district_id = {$districtId}";
            }
            // requesting_rc_id: ONE requesting office (and the offices under it) — a plain extra AND on top of the rc_id SCOPE
            // above, so it can only narrow what the caller may already see, never widen it.
            $reqRcId = trim((string) ($filters['requesting_rc_id'] ?? ''));
            if ($reqRcId !== '') {
                $reqRcIds = GlobalService::getRcIdsInScope($reqRcId) ?: [$reqRcId];
                $where[] = 'a.requesting_rc_id IN ('.implode(', ', array_map(
                    fn ($id) => App\QuotedValue($id, DataType::STRING, 'DB'),
                    $reqRcIds
                )).')';
            }
            $rcId = trim((string) ($filters['rc_id'] ?? ''));
            if ($rcId !== '') {
                // The user's RC plus every descendant RC (a Region also sees its district offices) — not a flat equality.
                $rcIds = GlobalService::getRcIdsInScope($rcId) ?: [$rcId];
                $quotedRcIds = implode(', ', array_map(
                    fn ($id) => App\QuotedValue($id, DataType::STRING, 'DB'),
                    $rcIds
                ));
                $where[] = "a.requesting_rc_id IN ({$quotedRcIds})";
            }
            $whereSql = implode(' AND ', $where);
            $order = $this->orderSql($filters);
            // class_totals: the dashboard's PS / MOOE / Equipment cards. Opt-in — three more sub-selects per row that the pickers,
            // the memo-request list and every other caller of this method have no use for.
            $columns = self::LIST_COLUMNS;
            if (filter_var($filters['class_totals'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $columns .= ",\n        ".$this->classTotalColumnsSql();
            }

            if ($page === null) {
                $data = App\ExecuteRows($this->baseSelect($columns)." WHERE {$whereSql} {$order}", 'DB') ?: [];
                $this->attachProjects($data);

                return ['success' => true, 'data' => $data];
            }

            $limit = min(200, max(1, $limit));
            $page = max(1, $page);
            $offset = ($page - 1) * $limit;

            // Count + totals cover every row matching the filters (not just this page) for the KPI cards.
            $core = "{$this->table} a LEFT JOIN {$this->tableVendor} v ON v.vendor_id = a.vendor_id";
            $summary = App\ExecuteRow(
                "SELECT COUNT(*) AS total,
                        COALESCE(SUM(a.pr_amount), 0) AS total_pr_amount,
                        COALESCE(SUM(a.po_amount), 0) AS total_po_amount,
                        COALESCE(SUM({$this->requestedTotalSql()}), 0) AS total_requested_amount,
                        COALESCE(SUM({$this->allocatedTotalSql()}), 0) AS total_allocated_amount
                 FROM {$core} WHERE {$whereSql}",
                'DB'
            );
            $total = (int) ($summary['total'] ?? 0);

            $data = App\ExecuteRows(
                $this->baseSelect($columns)." WHERE {$whereSql} {$order} LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];
            $this->attachProjects($data);

            return [
                'success' => true,
                'data' => $data,
                'summary' => $summary,
                'pagination' => [
                    'total' => $total,
                    'per_page' => $limit,
                    'current_page' => $page,
                    'last_page' => (int) ceil($total / $limit),
                ],
            ];
        } catch (\Exception $e) {
            App\LogError('BudgetAllocationService::fetchAlls '.$e->getMessage());

            return $this->fail('Failed to load memo requests.');
        }
    }

    // -----------------------------------------------------------------------
    // Fetch one by ID — /budget_allocation/read/{id}
    //
    // $withFiles adds file_attachments[]: the Supporting Documents of its multiple_node_id
    // (fims.file_attachments -> fims.ip_filemeta, see FileUploadServices::attachmentsFor()).
    // Internal callers (update / delete) leave it off.
    // -----------------------------------------------------------------------
    public function fetchById(int|string $id, bool $withFiles = false): array
    {
        try {
            $id = (int) $id; // safe cast — no QuotedValue needed for integers
            $data = App\ExecuteRow($this->baseSelect('a.*')." WHERE a.allocation_id = {$id} AND a.deleted_at IS NULL", 'DB');

            if (!$data) {
                return $this->fail("Memo request #{$id} not found.");
            }
            $rows = [$data];
            $this->attachProjects($rows);
            $this->attachSaro($rows);
            $data = $rows[0];
            if (isset($data['requirements_checklist']) && is_string($data['requirements_checklist'])) {
                $data['requirements_checklist'] = json_decode($data['requirements_checklist'], true);
            }
            if ($withFiles) {
                $data['file_attachments'] = (new FileUploadServices())->attachmentsFor($data['multiple_node_id'] ?? null);
            }
            // a payroll RFA (Payroll Management → Create RFA, fims.payroll_periods.rfa_allocation_id): the form hides its Requirements Checklist
            // a Petty Cash RFA (the one that funds a fund's establishment, or a replenishment's): no Requirements Checklist either — the FMD review hides it
            $data['is_petty_cash'] = (bool) App\ExecuteScalar(
                "SELECT 1 WHERE EXISTS (SELECT 1 FROM fims.petty_cash_funds WHERE allocation_id = {$id}) OR EXISTS (SELECT 1 FROM fims.petty_cash_replenishments WHERE allocation_id = {$id})",
                'DB'
            );
            $data['payroll_period_id'] = App\ExecuteScalar("SELECT payroll_period_id FROM fims.payroll_periods WHERE rfa_allocation_id = {$id} LIMIT 1", 'DB') ?: null;

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            App\LogError('BudgetAllocationService::fetchById '.$e->getMessage());

            return $this->fail('Failed to load memo request.');
        }
    }

    // -----------------------------------------------------------------------
    // Create — /budget_allocation/add
    //
    // Program / Sub-Program / Project: send the code of an existing one (program_code, ...) OR the name of a new one
    // (program_name, ...). A new one is created — found by name first, so typing an existing name never duplicates it —
    // in the SAME transaction as the memo request: if anything fails, nothing at all is saved.
    // -----------------------------------------------------------------------
    public function create(array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            [$clean, $err] = $this->normalize($body);
            if ($err) {
                return $this->fail($err);
            }
            // parent_id is never client-authoritative — see firstParentIdOf(), called below once this
            // record's blocks (and their own parent_allocation_id) are resolved and validated.
            unset($clean['parent_id']);
            [$rawBlocks, $err] = $this->normalizeProjectBlocksShape($body);
            if ($err) {
                return $this->fail($err);
            }
            if ($rawBlocks === null) {
                return $this->fail('projects is required: at least one project is needed.');
            }
            if (($clean['fiscal_year'] ?? null) === null) {
                return $this->fail('fiscal_year is required.');
            }
            // The requesting office is the creator's own Responsibility Center: uac.users.rc_id, looked up from
            // the verified user — whatever the body says about it is ignored. A user without an RC leaves it NULL.
            if ($userId !== null && $userId !== 0 && ($rcId = $this->requestingRcOf($userId)) !== null) {
                $clean[self::REQUESTING_RC_FIELD] = $rcId;
            }

            // The row and its project block(s) are always one transaction: a failure partway (a bad reference, a
            // typed Program/Project that fails to create) must leave neither behind.
            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            [$blocks, $created, $err] = $this->resolveProjectBlocks($rawBlocks, $clean['fiscal_year'] ?? null, $userId);
            if ($err) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail($err);
            }

            if ($err = $this->validateReferences($clean, $blocks)) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail($err);
            }

            // parent_id stays a maintained LEGACY DISPLAY MIRROR of the first block's own parent_allocation_id
            // (RFA/LAA only) — see migration 53. Nothing that moves money may read it; the authoritative,
            // per-draw parent is each block's own parent_allocation_id (validateReferences() above, process()
            // below). Kept for the list/read join and the Ledger page, which still group by one parent.
            $clean['parent_id'] = $this->firstParentIdOf($blocks, (string) ($clean['allocation_type'] ?? ''));

            if (($clean['status_id'] ?? null) === null && ($draft = $this->getStatusIdByName('Draft')) !== null) {
                $clean['status_id'] = $draft;
            }

            $columns = [];
            $values = [];
            foreach ($clean as $field => $value) {
                $columns[] = App\QuotedName($field, 'DB');
                $values[] = $this->literal($field, $value);
            }
            if ($userId !== null && $userId !== 0) {
                $columns[] = App\QuotedName('user_id', 'DB');
                $values[] = (string) $userId;
            }

            // RETURNING also hands back the reference number the database generated for this row (RR-001, ...).
            $row = App\ExecuteRow(
                "INSERT INTO {$this->table} (".implode(', ', $columns).') VALUES ('.implode(', ', $values).') RETURNING allocation_id, '.self::GENERATED_REFERENCE_FIELD,
                'DB'
            );
            $allocationId = isset($row['allocation_id']) ? (int) $row['allocation_id'] : 0;
            if ($allocationId <= 0) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail('Failed to create memo request.');
            }

            $this->insertProjectBlocks($allocationId, $blocks);

            // a CBA with no SARO tagged, or over what is left on the one it names, is not created (saroShortfall()) — nothing of it is kept
            if ($err = $this->saroShortfall($allocationId, 'save')) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail($err);
            }

            // an RFA saved with a SARO charges it: the SARO ledger takes the RFA's amount (see syncSaroLedger()); same transaction
            $this->syncSaroLedger($allocationId, $userId);

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            // Usually 'Draft' (the default just above), but a caller-supplied status_id is honored too.
            $initialStatus = App\ExecuteScalar("SELECT name FROM {$this->tableStatus} WHERE id = ".(int) $clean['status_id'], 'DB') ?: 'Draft';
            GlobalService::logStatusChange('budget_allocation', $allocationId, (string) $initialStatus, $userId);

            $result = [
                'success' => true,
                'message' => 'Memo request created successfully.',
                'allocation_id' => $allocationId,
                self::GENERATED_REFERENCE_FIELD => $row[self::GENERATED_REFERENCE_FIELD] ?? null,
            ];
            if ($created) {
                $result['created'] = $created;   // the codes of the Program / Sub-Program / Project this call created, per block
            }

            return $result;
        } catch (\Exception $e) {
            if ($inTransaction) {
                App\Execute('ROLLBACK', 'DB');
            }
            App\LogError('BudgetAllocationService::create '.$e->getMessage());

            return $this->fail('Failed to create memo request.');
        }
    }

    // -----------------------------------------------------------------------
    // Update — /budget_allocation/update/{id}   (PATCH: only the fields sent change)
    // -----------------------------------------------------------------------
    public function update(int|string $id, array $body, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $id = (int) $id;
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            [$clean, $err] = $this->normalize($body);
            if ($err) {
                return $this->fail($err);
            }
            // parent_id is never client-authoritative — see firstParentIdOf(), re-derived below only when
            // the body actually touches `projects`. A body that sent ONLY parent_id (no other field, no
            // `projects`) is therefore the same as an empty update, below.
            unset($clean['parent_id']);
            [$rawBlocks, $err] = $this->normalizeProjectBlocksShape($body);
            if ($err) {
                return $this->fail($err);
            }
            if (!$clean && $rawBlocks === null) {
                return $this->fail('No valid fields provided for update.');
            }
            if (array_key_exists('fiscal_year', $clean) && $clean['fiscal_year'] === null) {
                return $this->fail('fiscal_year cannot be empty.');
            }

            // Fully Utilized: CBA only, FMD/superadmin only, one-way (never un-set once true) — checked here,
            // before BEGIN, same as the other outright refusals above. The actual release (COB earmark + SARO
            // charge) happens further down, inside the transaction, once the column itself is written.
            if (array_key_exists('is_fully_utilized', $clean)) {
                $effectiveType = strtoupper(trim((string) (array_key_exists('allocation_type', $clean) ? $clean['allocation_type'] : ($check['data']['allocation_type'] ?? ''))));
                if ($effectiveType !== 'CBA') {
                    return $this->fail('Only a CBA can be marked Fully Utilized.');
                }
                if (!$this->isSuperAdmin($userId) && !$this->isReviewer($userId)) {
                    return $this->fail('Only the Financial Management Department can mark a CBA Fully Utilized.');
                }
                $alreadyUtilized = self::isTrue($check['data']['is_fully_utilized'] ?? false);
                if ($alreadyUtilized && !$clean['is_fully_utilized']) {
                    return $this->fail('This CBA has already been marked Fully Utilized and cannot be un-marked.');
                }
                if (!$clean['is_fully_utilized']) {
                    // Setting it to false on a CBA that was never utilized is a no-op — nothing to release,
                    // nothing to write; drop it so the UPDATE below doesn't touch a column that's already FALSE.
                    unset($clean['is_fully_utilized']);
                }
            }

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            // Typed (new) Program / Sub-Program / Project per block: created first, inside the same transaction as
            // the change itself. $rawBlocks === null means the body didn't touch `projects` at all — the stored
            // blocks are left exactly as they are (and are what validateReferences() below checks against).
            $created = [];
            $blocks = null;
            if ($rawBlocks !== null) {
                $effectiveFiscalYear = array_key_exists('fiscal_year', $clean) ? $clean['fiscal_year'] : ($check['data']['fiscal_year'] ?? null);
                [$blocks, $created, $err] = $this->resolveProjectBlocks($rawBlocks, $effectiveFiscalYear, null);
                if ($err) {
                    App\Execute('ROLLBACK', 'DB');

                    return $this->fail($err);
                }
            }

            if ($err = $this->validateReferences($clean, $blocks ?? $check['data']['projects'], $check['data'], $id)) {
                App\Execute('ROLLBACK', 'DB');

                return $this->fail($err);
            }

            // Re-derive the parent_id legacy mirror (see firstParentIdOf()) only when the body actually
            // touched `projects` — otherwise the stored blocks (and whatever parent_id already mirrors
            // them) are left exactly as they are.
            if ($blocks !== null) {
                $effectiveType = array_key_exists('allocation_type', $clean) ? $clean['allocation_type'] : ($check['data']['allocation_type'] ?? '');
                $clean['parent_id'] = $this->firstParentIdOf($blocks, (string) $effectiveType);
            }

            if ($clean) {
                $set = [];
                foreach ($clean as $field => $value) {
                    $set[] = App\QuotedName($field, 'DB').' = '.$this->literal($field, $value);
                }
                $set[] = 'updated_at = CURRENT_TIMESTAMP';
                App\Execute("UPDATE {$this->table} SET ".implode(', ', $set)." WHERE allocation_id = {$id} AND deleted_at IS NULL", 'DB');
            }

            if ($blocks !== null) {
                $this->replaceProjectBlocks($id, $blocks);
            }

            // A SARO being set, or the blocks (the amount) being sent: the CBA has to have one tagged and fit what is left on it (saroShortfall()). A save that touches neither
            // (a remark, the status) is not held to it, so an old request with no SARO tagged yet, or one already over its SARO, can still be worked on without this rule blocking it.
            if (($blocks !== null || !empty($clean['fund_tracking_id'])) && ($err = $this->saroShortfall($id, 'save'))) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail($err);
            }

            // Just marked Fully Utilized (the column was just written TRUE above): release whatever this CBA's
            // own earmark still holds UNUSED (status='active' — money no child RFA/LAA ever drew) back to its
            // account code's available balance. MUST run BEFORE syncSaroLedger() below: that flips the row's
            // status to 'released', which syncSaroLedger()'s own figure (cbaLiveTotalSql()) excludes — so the
            // SARO charge only drops once this release has actually happened, in the same transaction.
            if (!empty($clean['is_fully_utilized'])) {
                $release = (new BudgetLineItemService())->releaseUnusedCbaRemainder($id);
                if (!$release['success']) {
                    App\Execute('ROLLBACK', 'DB');
                    $inTransaction = false;

                    return $this->fail($release['message'] ?? 'Failed to release the CBA\'s unused remainder.');
                }
            }

            // the SARO picked / taken off, the amount of its blocks changed, or it was just marked Fully
            // Utilized (its charge drops to only what was drawn — see this method's own doc comment): the SARO
            // ledger follows (syncSaroLedger()); same transaction
            $this->syncSaroLedger($id, $userId);

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            $result = ['success' => true, 'message' => 'Memo request updated successfully.'];
            if ($created) {
                $result['created'] = $created;
            }

            return $result;
        } catch (\Exception $e) {
            if ($inTransaction) {
                App\Execute('ROLLBACK', 'DB');
            }
            App\LogError('BudgetAllocationService::update '.$e->getMessage());

            return $this->fail('Failed to update memo request.');
        }
    }

    /**
     * An RFA's own counterpart to update()'s "is_fully_utilized" handling (releaseUnusedCbaRemainder() +
     * syncSaroLedger()) — except this one is never reached through update() or an FMD officer's own click.
     * It is system-triggered: DisbursementVoucherService calls this, once per RFA its DV's own
     * rfa_final_payment flags true, the moment that DV reaches its terminal RELEASED status — so it runs
     * INSIDE that DV save's own open transaction (no BEGIN/COMMIT/ROLLBACK of its own here; a failure just
     * bubbles up for the caller to roll back).
     *
     * Idempotent: an RFA already marked Fully Utilized is a no-op success, not a refusal — a DV can be
     * resaved, or more than one of a DV's RFAs can point at the same allocation_id in an edge case, without
     * this double-releasing anything. Sets is_fully_utilized, releases whatever ceiling this RFA was
     * approved for but never actually disbursed back to its line item's available balance
     * (BudgetLineItemService::releaseUnusedRfaRemainder(), sized against the same GROSS-amount-plus-payroll-
     * employer-share figure as DisbursementVoucherService::priorPaymentsForRfa()), then re-syncs the SARO
     * ledger (syncSaroLedger() — its own RFA branch drops the charge to this same disbursed figure once
     * is_fully_utilized is set, releasing the rest back to the SARO).
     *
     * When this RFA draws through a parent CBA (parent_id set): releasing this RFA's own unused remainder
     * also re-syncs the PARENT's own SARO charge (cbaLiveTotalSql() — see syncSaroLedger()'s own doc
     * comment), so the release flows all the way back to the SARO immediately, not only once the whole CBA
     * is separately marked Fully Utilized too.
     */
    public function markRfaFullyUtilized(int $allocationId, ?int $userId = null): array
    {
        $row = App\ExecuteRow(
            "SELECT allocation_type, deleted_at, is_fully_utilized, parent_id FROM {$this->table} WHERE allocation_id = {$allocationId}",
            'DB'
        );
        if (!$row || $row['deleted_at'] !== null) {
            return $this->fail('RFA not found.');
        }
        // An LAA can back a DV too (a Regional Cash Advance's Request for Release of Cash — see DisbursementVoucherService), so it
        // is closed out the same way: its unused remainder goes back to the line item. syncSaroLedger() below charges a CBA / RFA
        // only, so for an LAA it is a no-op.
        if (!in_array(strtoupper(trim((string) ($row['allocation_type'] ?? ''))), ['RFA', 'LAA'], true)) {
            return $this->fail('Only an RFA or LAA can be marked Fully Utilized this way.');
        }
        if (self::isTrue($row['is_fully_utilized'] ?? false)) {
            return ['success' => true, 'message' => 'RFA already marked Fully Utilized.'];
        }

        App\Execute("UPDATE {$this->table} SET is_fully_utilized = TRUE, updated_at = CURRENT_TIMESTAMP WHERE allocation_id = {$allocationId}", 'DB');

        $disbursedTotal = (float) (App\ExecuteScalar(
            "SELECT COALESCE(SUM(dv.gross_amount
                        + (SELECT COALESCE(SUM(r.total_employer_share), 0) FROM fims.payroll_records r WHERE r.disbursement_voucher_id = dv.dv_id)), 0)
             FROM fims.disbursement_vouchers dv
             LEFT JOIN {$this->tableStatus} st ON st.id = dv.status_id
             WHERE {$allocationId} = ANY(dv.rfa_allocation_ids)
               AND dv.admin_fee_id IS NULL
               AND COALESCE(st.name, '') NOT IN ('CANCELLED', 'REJECTED')",
            'DB'
        ) ?? 0);

        $release = (new BudgetLineItemService())->releaseUnusedRfaRemainder($allocationId, $disbursedTotal);
        if (!$release['success']) {
            return $this->fail($release['message'] ?? 'Failed to release the RFA\'s unused remainder.');
        }

        $this->syncSaroLedger($allocationId, $userId);

        $parentId = (int) ($row['parent_id'] ?? 0);
        if ($parentId > 0) {
            $this->syncSaroLedger($parentId, $userId);
        }

        return ['success' => true, 'message' => 'RFA marked Fully Utilized.'];
    }

    // -----------------------------------------------------------------------
    // Delete (soft) — /budget_allocation/delete/{id}
    // Blocked while other memo requests still have this one as their parent, and blocked for an Approved
    // RFA/LAA that already has a non-cancelled/rejected disbursement voucher against it (see below).
    // Deleting an Approved CBA/CFA releases its reservations (its approval never moved money on the line
    // item itself — see BudgetLineItemService::createForApproval()); deleting an Approved RFA/LAA reverses
    // its draw — obligation down, the parent CBA's earmark restored
    // (BudgetLineItemService::releaseForAllocation() / reverseConversions()). Either way the soft delete
    // and that reversal are ONE transaction, so a failure part-way leaves both untouched.
    // -----------------------------------------------------------------------
    public function delete(int|string $id, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            $id = (int) $id;
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            // "Still a parent" is now a BLOCK-level question (parent_allocation_id — a CBA can be funding
            // several different RFA/LAA blocks, not just the one request that happens to mirror it as its
            // "first" parent_id) — the old header-only `WHERE parent_id = {$id}` check would miss a CBA
            // that is someone's SECOND or later parent, which is exactly the case this feature adds.
            $children = (int) App\ExecuteScalar(
                "SELECT COUNT(DISTINCT c.allocation_id)
                 FROM {$this->tableAllocationProject} p
                 JOIN {$this->table} c ON c.allocation_id = p.allocation_id AND c.deleted_at IS NULL
                 WHERE p.parent_allocation_id = {$id} AND p.deleted_at IS NULL",
                'DB'
            );
            if ($children > 0) {
                return $this->fail("Memo request #{$id} is the parent of {$children} other memo request(s) — delete or re-parent those first.");
            }

            // An Approved RFA/LAA's delete reverses a real financial commitment (obligation, the parent
            // CBA's earmark) — reversing one that has already been paid out is worse than refusing the
            // delete, so it's blocked outright while a non-cancelled/rejected voucher still points at it.
            $allocationType = strtoupper(trim((string) ($check['data']['allocation_type'] ?? '')));
            $isApproved = strtolower(trim((string) ($check['data']['status_name'] ?? ''))) === 'approved';
            $dvId = (int) ($check['data']['dv_id'] ?? 0);
            if (($allocationType === 'RFA' || $allocationType === 'LAA') && $isApproved && $dvId > 0) {
                $dvStatus = strtoupper(trim((string) App\ExecuteScalar(
                    "SELECT s.name FROM fims.disbursement_vouchers dv
                     LEFT JOIN {$this->tableStatus} s ON s.id = dv.status_id
                     WHERE dv.dv_id = {$dvId}",
                    'DB'
                )));
                if ($dvStatus !== '' && !in_array($dvStatus, ['CANCELLED', 'REJECTED'], true)) {
                    return $this->fail("Memo request #{$id} has a disbursement voucher against it that is not cancelled or rejected — cancel or reject it first.");
                }
            }

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            App\Execute(
                "UPDATE {$this->table} SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE allocation_id = {$id}",
                'DB'
            );

            // Frees whatever this request was holding against its COB(s) and reverses whatever its approval
            // did to them — a no-op if it was never Approved (nothing held, nothing applied).
            (new BudgetLineItemService())->releaseForAllocation($id);

            // A regional cash advance RFA's own commitment (office = 'region' earmark rows, region_obligation) is undone too — refused when payments were
            // recorded on it (the DV check above already blocks a live voucher).
            $regionBack = (new BudgetLineItemService())->regionReverse($id);
            if (!$regionBack['success']) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail($regionBack['message']);
            }

            // a deleted RFA gives back what it charged its SARO (see syncSaroLedger()); same transaction
            $this->syncSaroLedger($id, $userId);

            // releaseForAllocation() just restored this RFA's draw back onto its parent CBA's OWN earmark
            // (reverseConversions()) — the parent's SARO charge (cbaLiveTotalSql()) reads that same earmark
            // live, so it must be re-synced here too, or it stays stale until something else touches the CBA.
            $parentId = (int) ($check['data']['parent_id'] ?? 0);
            if ($parentId > 0) {
                $this->syncSaroLedger($parentId, $userId);
            }

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            return ['success' => true, 'message' => "Memo request #{$id} deleted successfully."];
        } catch (\Exception $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('BudgetAllocationService::delete '.$e->getMessage());

            return $this->fail('Failed to delete memo request.');
        }
    }

    // -----------------------------------------------------------------------
    // Lookups for the Memo Request form
    // -----------------------------------------------------------------------

    /** Active departments (uac.departments) for the Requesting Department / District pickers. */
    public function fetchDepartments(): array
    {
        try {
            $data = App\ExecuteRows(
                "SELECT department_id, department_name, department_code, department_acronym, department_type
                 FROM {$this->tableDepartment}
                 WHERE COALESCE(is_active, TRUE)
                 ORDER BY department_name",
                'DB'
            );

            return ['success' => true, 'data' => $data ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetAllocationService::fetchDepartments '.$e->getMessage());

            return $this->fail('Failed to load departments.');
        }
    }

    /** Statuses defined for memo requests (settings_status.status_for = 'budget_allocation'). */
    public function fetchStatuses(): array
    {
        try {
            $data = App\ExecuteRows(
                "SELECT id, name, color FROM {$this->tableStatus}
                 WHERE status_for = ".App\QuotedValue(self::STATUS_FOR, DataType::STRING, 'DB').'
                 ORDER BY id',
                'DB'
            );

            return ['success' => true, 'data' => $data ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetAllocationService::fetchStatuses '.$e->getMessage());

            return $this->fail('Failed to load statuses.');
        }
    }

    /**
     * The SAROs an RFA can be charged to — the options of the RFA form's SARO field: every live SARO of fims.fund_tracking, newest fiscal year first.
     * Each is { id (fims.fund_tracking.id — what the RFA saves), reference_id (the SARO number), description, fiscal_year, amount (the SARO's own, never changed), date,
     * authority_adjustment (what approved Fund Adjustments added to / took off its authority — the AUTHORITY rows of the ledger), charged (what the RFAs charged to it have taken off — the SARO ledger, SaroTransactionService), balance (amount + authority_adjustment − charged) }. An RFA being edited is already inside
     * `charged` of the SARO it is attached to.
     */
    // $projectCode: when given, narrows to the SARO(s) tagged to that project (fims.fund_tracking.project_code —
    // "02 - alter_table/91" — set on the SARO's own form, a soft reference to fims.project.project_code, no FK).
    // An RFA/LAA charges whichever SARO its own project is tagged to (budget-allocation-form.php's SARO section is
    // read-only for this reason: the tagging happens on the SARO, not here) rather than picking one freely.
    public function fetchSaros(?string $projectCode = null): array
    {
        try {
            $projectCode = trim((string) $projectCode);
            $where = "ft.deleted_at IS NULL";
            if ($projectCode !== '') {
                $where .= ' AND ft.project_code = '.App\QuotedValue($projectCode, DataType::STRING, 'DB');
            }
            $rows = App\ExecuteRows(
                "SELECT ft.id, ft.reference_id, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date, ft.project_code,
                        ft.agency_name, tt.fund_tracking_code
                 FROM {$this->tableFundTracking} ft
                 {$this->saroJoinSql()}
                 WHERE {$where}
                 ORDER BY ft.fiscal_year DESC NULLS LAST, ft.id DESC",
                'DB'
            ) ?: [];
            $ledger = new SaroTransactionService();
            $charged = $ledger->chargedBySaro(array_column($rows, 'id'));
            $authority = $ledger->authorityBySaro(array_column($rows, 'id'));   // what approved Fund Adjustments added to / took off the SARO's authority
            $ors = $this->latestOrsByParent(array_column($rows, 'id'));

            return ['success' => true, 'data' => array_map(static function (array $r) use ($charged, $authority, $ors): array {
                $amount = round((float) $r['amount'], 2);
                $took = $charged[(int) $r['id']] ?? 0.0;
                $adj = $authority[(int) $r['id']] ?? 0.0;
                $or = $ors[(int) $r['id']] ?? null;

                return [
                    'id' => (int) $r['id'],
                    'reference_id' => trim((string) ($r['reference_id'] ?? '')),
                    'description' => trim((string) ($r['description'] ?? '')),
                    'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
                    'amount' => $amount,
                    'date' => $r['date'] ?? null,
                    'authority_adjustment' => $adj,
                    'project_code' => trim((string) ($r['project_code'] ?? '')) ?: null,
                    'funding_source' => trim((string) ($r['fund_tracking_code'] ?? '')) ?: null,
                    // Trust Fund only — the OR's own number/date (parent_id → this record), "if any": null when
                    // the Trust Fund has no OR raised against it yet (latestOrsByParent()).
                    'agency_name' => trim((string) ($r['agency_name'] ?? '')) ?: null,
                    'or_no' => $or['reference_id'] ?? null,
                    'or_date' => $or['date'] ?? null,
                    'charged' => $took,
                    'balance' => round($amount + $adj - $took, 2),
                ];
            }, $rows)];
        } catch (\Throwable $e) {
            App\LogError('BudgetAllocationService::fetchSaros '.$e->getMessage());

            return $this->fail('Failed to load the SAROs.');
        }
    }

    /** The join that keeps a fund_tracking row to SAROs or Trust Funds (its tracking type's code is SARO / TRUST FUND) — a project can be tagged to either. Alias `ft` is the fund_tracking row. */
    private function saroJoinSql(): string
    {
        return "JOIN {$this->tableFundTrackingType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) IN ('SARO', 'TRUST FUND')";
    }

    /**
     * For each given fund_tracking id (a SARO or Trust Fund), the most recent live OR (fund_tracking_code = 'OR')
     * raised against it (parent_id = that id) — { reference_id (the OR No.), date } or absent when it has none yet. Only a Trust
     * Fund's OR is ever shown (memo-process-readone.php's SARO card), but this works the same for either.
     *
     * @param array<int,int|string> $parentIds
     * @return array<int,array{reference_id:?string,date:?string}>
     */
    private function latestOrsByParent(array $parentIds): array
    {
        $parentIds = array_values(array_unique(array_filter(array_map('intval', $parentIds))));
        if (!$parentIds) {
            return [];
        }
        $rows = App\ExecuteRows(
            "SELECT DISTINCT ON (ft.parent_id) ft.parent_id, ft.reference_id, ft.date
             FROM {$this->tableFundTracking} ft
             JOIN {$this->tableFundTrackingType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                 AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) = 'OR'
             WHERE ft.deleted_at IS NULL AND ft.parent_id IN (".implode(', ', $parentIds).')
             ORDER BY ft.parent_id, ft.id DESC',
            'DB'
        ) ?: [];
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int) $r['parent_id']] = [
                'reference_id' => trim((string) ($r['reference_id'] ?? '')) ?: null,
                'date' => $r['date'] ?? null,
            ];
        }

        return $byParent;
    }

    /** Whether this is the id of a live SARO (a fund_tracking record of type SARO, not deleted). */
    private function isLiveSaro(int $id): bool
    {
        return (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableFundTracking} ft {$this->saroJoinSql()} WHERE ft.id = {$id} AND ft.deleted_at IS NULL",
            'DB'
        ) > 0;
    }

    /**
     * Attaches the SARO each row is charged to IN PLACE (rows from baseSelect(), the read view only): `saro` = { id, reference_id, description, fiscal_year, amount, date } or null,
     * with `saro_no` and `saro_date` (YYYY-MM-DD) mirrored onto the row for the RFA print, which reads exactly those two. A SARO that has since been deleted still shows —
     * what the RFA was charged to does not disappear with the record. A row with no fund_tracking_id (every request made before "03 - alter_table/68") gets null / ''.
     *
     * @param array<int,array<string,mixed>> &$rows
     */
    private function attachSaro(array &$rows): void
    {
        $ids = [];
        foreach ($rows as $r) {
            if (!empty($r['fund_tracking_id'])) {
                $ids[(int) $r['fund_tracking_id']] = true;
            }
        }
        $byId = [];
        if ($ids) {
            // tt.fund_tracking_code (fims.fund_tracking_type — SARO / NCA / TRUST FUND / OR) is this record's
            // "Funding Source": copied onto the RFA alongside its SARO No. and Date, same as those two already
            // were, so the Process/View modal's own card can show all three (readone/memo-process-readone.php,
            // mpr_saroReadHtml()/mpr_saroPickerHtml()). A TRUST FUND record also carries agency_name, and (via
            // latestOrsByParent()) whichever OR was raised against it — that card shows those instead of SARO No.
            $ors = $this->latestOrsByParent(array_keys($ids));
            foreach (App\ExecuteRows(
                "SELECT ft.id, ft.reference_id, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date,
                        ft.agency_name, tt.fund_tracking_code
                 FROM {$this->tableFundTracking} ft
                 LEFT JOIN {$this->tableFundTrackingType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                 WHERE ft.id IN (".implode(', ', array_keys($ids)).')',
                'DB'
            ) ?: [] as $s) {
                $or = $ors[(int) $s['id']] ?? null;
                $byId[(int) $s['id']] = [
                    'id' => (int) $s['id'],
                    'reference_id' => trim((string) ($s['reference_id'] ?? '')),
                    'description' => trim((string) ($s['description'] ?? '')),
                    'fiscal_year' => $s['fiscal_year'] !== null ? (int) $s['fiscal_year'] : null,
                    'amount' => round((float) $s['amount'], 2),
                    'date' => $s['date'] ?? null,
                    'funding_source' => trim((string) ($s['fund_tracking_code'] ?? '')) ?: null,
                    'agency_name' => trim((string) ($s['agency_name'] ?? '')) ?: null,
                    'or_no' => $or['reference_id'] ?? null,
                    'or_date' => $or['date'] ?? null,
                ];
            }
        }
        foreach ($rows as &$r) {
            $saro = !empty($r['fund_tracking_id']) ? ($byId[(int) $r['fund_tracking_id']] ?? null) : null;
            $r['saro'] = $saro;
            $r['saro_no'] = $saro['reference_id'] ?? '';
            $r['saro_date'] = $saro !== null && $saro['date'] !== null ? substr((string) $saro['date'], 0, 10) : '';
        }
        unset($r);
    }

    /**
     * What the RFAs that are charging a SARO NOW have used of each project: project_code => amount (positive) — the requested amounts of the RFA's project blocks, the figure that makes up the
     * RFA's `requested_total`, so the projects add up to what the SARO ledger holds for those RFAs. Only live RFAs whose charge is in the ledger (an RFA charges its SARO at its final approval —
     * see syncSaroLedger()). Used by Fund Adjustment & Realignment: a project's current fund assignment is what the SARO gave it less what RFAs have already used of it. A project block with no
     * project is left out; nothing when the ledger table is not there yet.
     *
     * @return array<string,float>
     */
    public function chargedByProject(int $fundTrackingId): array
    {
        if ($fundTrackingId <= 0 || !(new SaroTransactionService())->available()) {
            return [];
        }
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT TRIM(bap.project_code) AS project_code, COALESCE(SUM({$this->lineAmountExprSql('requested_amount')}), 0) AS amt
               FROM {$this->table} a
               JOIN (SELECT allocation_id FROM fims.saro_transaction
                      WHERE fund_tracking_id = {$fundTrackingId} AND allocation_id IS NOT NULL
                      GROUP BY allocation_id HAVING SUM(amount) < 0) l ON l.allocation_id = a.allocation_id
               JOIN {$this->tableAllocationProject} bap ON bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
               CROSS JOIN LATERAL jsonb_array_elements({$this->lineArraySql()}) AS ln(value)
              WHERE a.deleted_at IS NULL AND UPPER(COALESCE(a.allocation_type, '')) = 'RFA'
                AND jsonb_typeof(ln.value) = 'object' AND COALESCE(TRIM(bap.project_code), '') <> ''
              GROUP BY TRIM(bap.project_code)",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['project_code']] = round((float) $r['amt'], 2);
        }

        return $out;
    }

    // -----------------------------------------------------------------------
    // Internals
    // -----------------------------------------------------------------------

    /**
     * Brings the SARO ledger (fims.saro_transaction — SaroTransactionService) in line with this request. WHAT
     * charges, and HOW MUCH, now depends on allocation_type — the reservation happens once, at the CBA, not
     * twice:
     *   - CBA: charges cbaLiveTotalSql() — everything still genuinely outstanding downstream (see that
     *     method's own doc comment). The moment of final approval, nothing has been released anywhere yet, so
     *     this already equals the CBA's full total (requestedTotalSql()) — the reservation against the SARO.
     *     From then on it shrinks in real time as money is actually released: by the CBA's OWN remainder
     *     (releaseUnusedCbaRemainder(), triggered by marking the CBA itself Fully Utilized), or by any CHILD
     *     RFA's own unused remainder (releaseUnusedRfaRemainder(), triggered by markRfaFullyUtilized()) — a
     *     child's release flows straight back to the SARO immediately, without needing the whole CBA marked
     *     Fully Utilized too.
     *   - RFA (LAA stays excluded, as before this change — see the next paragraph): an RFA/LAA block is EITHER
     *     a direct COE draw (is_direct_draw, no parent — see validateReferences()) OR a child of an Approved
     *     parent CBA (parent_allocation_id) that ALREADY charges the SARO for that block's money through the
     *     CBA's own cbaLiveTotalSql() above (BudgetLineItemService::convertEarmarkForRfaApproval() converts
     *     that same earmark — this is not a second, independent draw on it). So an RFA charges only
     *     directDrawTotalSql() — the sum of its OWN direct-draw blocks' requested amounts — never the
     *     parent-drawing ones, or the same money would be deducted from the SARO twice (once through the
     *     CBA, again for the RFA that converts it). A fully parent-drawing RFA therefore charges 0 (nothing
     *     left for it to charge on its own, Fully Utilized or not — see this method's own capped formula
     *     below); a fully direct-draw RFA charges the same as requestedTotalSql() would (no parent blocks to
     *     exclude); a mixed RFA charges only its direct-draw portion.
     *   - Anything else (CFA, LAA, no SARO tagged, deleted, or not approved yet) charges none.
     * Picking a SARO on a Draft / under-review CBA or RFA therefore deducts nothing: the SARO's balance only
     * moves once the last reviewer approves (process() calls this at that moment, inside its transaction).
     * Only the DIFFERENCE from what the ledger already holds is written, so it is safe to call after every
     * create / update / delete / approval; call it inside their transaction, after the row and its blocks are
     * written. The SARO's own amount is never touched: its balance is worked out from the ledger.
     *
     * LAA is deliberately still excluded, same as before this change (unrelated to the CBA/RFA double-charge
     * fix above) — the Status of Funds statement and the Fund Utilization report's own SARO figures still
     * read only a CBA's or RFA's own fund_tracking_id, not an LAA's.
     */
    private function syncSaroLedger(int $allocationId, ?int $userId = null): void
    {
        $row = App\ExecuteRow(
            "SELECT a.allocation_type, a.fund_tracking_id, a.deleted_at, a.is_fully_utilized, a.parent_id, st.name AS status_name,
                    {$this->requestedTotalSql()} AS total, {$this->directDrawTotalSql()} AS direct_draw_total,
                    {$this->cbaLiveTotalSql()} AS cba_live_total, {$this->rfaDisbursedTotalSql()} AS rfa_disbursed_total
             FROM {$this->table} a
             LEFT JOIN {$this->tableStatus} st ON st.id = a.status_id
             WHERE a.allocation_id = {$allocationId}",
            'DB'
        );
        if (!$row) {
            return;
        }
        $deleted = $row['deleted_at'] !== null;
        $approved = strtolower(trim((string) ($row['status_name'] ?? ''))) === strtolower(self::STATUS_APPROVED);
        $allocationType = strtoupper(trim((string) ($row['allocation_type'] ?? '')));
        $hasSaro = !empty($row['fund_tracking_id']);
        $fullyUtilized = self::isTrue($row['is_fully_utilized'] ?? false);

        $charges = !$deleted && $approved && $hasSaro && in_array($allocationType, ['CBA', 'RFA'], true);
        // CBA: charges cbaLiveTotalSql() — everything still genuinely outstanding downstream (its own
        // not-yet-converted earmark, plus whatever its still-live children haven't released). This is
        // ALWAYS the right figure, Fully Utilized or not: with nothing released anywhere yet it equals the
        // CBA's full total (nothing has left the building), and it shrinks in real time the moment ANY of
        // that money is actually released — whether the CBA's OWN remainder (releaseUnusedCbaRemainder(),
        // triggered by marking the CBA itself Fully Utilized) or a CHILD RFA's own unused remainder
        // (releaseUnusedRfaRemainder(), triggered by markRfaFullyUtilized() below) — so a child's release
        // flows all the way back to the SARO immediately, not only once the whole CBA is separately closed
        // out. (This never lets a NEW RFA draw more than it should: that is governed entirely by the CBA's
        // own earmark 'amount' column, untouched by any of this.)
        // An RFA charges only the slice it draws directly (not via a parent CBA, which already charges this
        // same money through cbaLiveTotalSql() above — see this method's own doc comment) — unless IT has
        // been marked Fully Utilized too (via a DV's rfa_final_payment reaching RELEASED —
        // markRfaFullyUtilized()), in which case its charge drops to only what was actually disbursed against
        // it — BUT capped at direct_draw_total: an RFA can never owe the SARO more than it could ever have
        // charged directly, so a fully parent-drawing RFA (direct_draw_total 0 — every block of it drew
        // through a parent CBA) stays at 0 even once Fully Utilized, no matter how much it disbursed — only
        // the slice of what it disbursed that its OWN direct-draw blocks could account for is ever charged
        // here.
        $amount = $allocationType === 'CBA'
            ? (float) $row['cba_live_total']
            : ($fullyUtilized ? min((float) $row['direct_draw_total'], (float) $row['rfa_disbursed_total']) : (float) $row['direct_draw_total']);

        (new SaroTransactionService())->apply($allocationId, $charges ? (int) $row['fund_tracking_id'] : null, $amount, $userId, $deleted);
    }

    /**
     * Everything still genuinely outstanding downstream of a CBA, right now — its own earmark rows
     * (allocation_id = a.allocation_id) not yet released, PLUS every live child RFA/LAA's own earmark rows
     * (allocation_id IN the CBA's own children, by parent_id) not yet released, summed by their CURRENT
     * `amount` (not original_amount — this is "how much is still live", not "how much was ever handed out").
     * status <> 'released' excludes only what has actually been given back (releaseUnusedCbaRemainder() on
     * the CBA's own rows; releaseUnusedRfaRemainder() never flips a child's row to 'released', it just
     * shrinks `amount` directly, which this SUM already reflects by reading the live column).
     *
     * With nothing released anywhere yet this equals the CBA's own full total exactly (every peso is still
     * live somewhere: either still sitting on the CBA's own row, or fully converted onto a child's row) — so
     * this formula can replace a fixed "total" outright, with no separate Fully-Utilized branch needed: it
     * is always correct, and syncSaroLedger() uses it unconditionally for a CBA's own SARO charge.
     */
    private function cbaLiveTotalSql(): string
    {
        return "COALESCE((
                    SELECT SUM(e.amount)
                    FROM fims.budget_line_item_earmark e
                    WHERE e.status <> 'released' AND e.office = 'main'
                      AND (
                            e.allocation_id = a.allocation_id
                         OR e.allocation_id IN (SELECT allocation_id FROM {$this->table} WHERE parent_id = a.allocation_id)
                          )
                ), 0)";
    }

    /**
     * How much has actually been disbursed against an RFA, ever — mirrors DisbursementVoucherService::
     * priorPaymentsForRfa() exactly (same GROSS amount + payroll employer-share figure, same CANCELLED/
     * REJECTED and Admin-Fee-DV exclusions), just correlated here to the outer a.allocation_id instead of a
     * bound parameter. Used by syncSaroLedger() so an RFA marked Fully Utilized (markRfaFullyUtilized(), via
     * a DV's rfa_final_payment reaching RELEASED) drops its SARO charge to only what genuinely went out the
     * door, releasing the rest — the RFA's own counterpart to cbaLiveTotalSql().
     */
    private function rfaDisbursedTotalSql(): string
    {
        return "COALESCE((
                    SELECT SUM(dv.gross_amount
                                + (SELECT COALESCE(SUM(r.total_employer_share), 0) FROM fims.payroll_records r WHERE r.disbursement_voucher_id = dv.dv_id))
                    FROM fims.disbursement_vouchers dv
                    LEFT JOIN {$this->tableStatus} st ON st.id = dv.status_id
                    WHERE a.allocation_id = ANY(dv.rfa_allocation_ids)
                      AND dv.admin_fee_id IS NULL
                      AND COALESCE(st.name, '') NOT IN ('CANCELLED', 'REJECTED')
                ), 0)";
    }

    /**
     * Whether a CBA is good against a SARO: '' when it is — or when there is nothing to check (not a CBA, a deleted
     * row) — else the reason, in words, for a refusal. $action ('save' | 'approve') only words it. Two refusals,
     * both new (moved here from RFA, which never required one at all — see saveToSaro's own history):
     *   - NO SARO tagged to the CBA's own project at all (fund_tracking_id empty, or the SARO it names has since
     *     been deleted) — a CBA cannot be saved or approved without one, full stop, whatever its amount.
     *   - the CBA's amount is MORE than what is left on the SARO it names (checked only once an amount exists —
     *     requested_total 0 has nothing yet to size up).
     *
     * "Left" = the SARO's own amount less what OTHER requests charged to it (SaroTransactionService::chargedByOthers()) — a CBA that is already Approved has its own charge
     * in the ledger (syncSaroLedger() charges a CBA its full amount on its own final approval — the reservation happens there, not when a child RFA later draws it
     * down), which is not held against it here, specifically so re-validating an already-Approved CBA (e.g. on a later save) never fails against its own charge. A
     * Draft / under-review CBA has none yet, so two CBAs can each fit the SARO while both are pending — only one of them actually charges it once approved. The SARO's row is locked
     * (FOR UPDATE) so two approvals racing for the same SARO are decided one after the other — call this inside the transaction that will write the change.
     *
     * Applied to a save (create(); update() when the SARO or the project blocks — the amount — are in the body) and to every APPROVE of the review chain (process());
     * a Return is never held back.
     */
    private function saroShortfall(int $allocationId, string $action): string
    {
        $row = App\ExecuteRow(
            "SELECT a.allocation_type, a.fund_tracking_id, a.deleted_at, {$this->requestedTotalSql()} AS total
             FROM {$this->table} a WHERE a.allocation_id = {$allocationId}",
            'DB'
        );
        if (!$row || $row['deleted_at'] !== null || strtoupper(trim((string) ($row['allocation_type'] ?? ''))) !== 'CBA') {
            return '';
        }
        if (empty($row['fund_tracking_id'])) {
            return $action === 'approve'
                ? 'This CBA cannot be approved: no SARO is tagged to its project yet. Tag one on the SARO\'s own form, or return the CBA.'
                : 'No SARO is tagged to this CBA\'s project yet — it cannot be saved. Tag one on the SARO\'s own form first.';
        }

        $required = round((float) $row['total'], 2);
        $saroId = (int) $row['fund_tracking_id'];
        $saro = App\ExecuteRow("SELECT ft.reference_id, COALESCE(ft.amount, 0) AS amount FROM {$this->tableFundTracking} ft WHERE ft.id = {$saroId} AND ft.deleted_at IS NULL FOR UPDATE", 'DB');
        if (!$saro) {
            return $action === 'approve'
                ? 'This CBA cannot be approved: the SARO tagged to its project has since been deleted. Tag another on the SARO\'s own form, or return the CBA.'
                : 'The SARO tagged to this CBA\'s project has since been deleted — it cannot be saved. Tag another on the SARO\'s own form first.';
        }
        if ($required <= 0) {
            return ''; // nothing to size up yet (no amount entered) — the SARO itself is tagged and live
        }

        $available = round((float) $saro['amount'] - (new SaroTransactionService())->chargedByOthers($saroId, $allocationId), 2);
        $short = round($required - $available, 2);
        if ($short <= 0.004) {
            return '';
        }

        $money = static fn (float $v): string => '₱'.number_format($v, 2);
        $no = trim((string) ($saro['reference_id'] ?? '')) !== '' ? 'SARO '.trim((string) $saro['reference_id']) : 'the SARO';
        $facts = "{$no} has only ".$money(max(0.0, $available)).' left and this CBA is '.$money($required).' ('.$money($short).' short)';

        return $action === 'approve'
            ? "This CBA cannot be approved: {$facts}. Pick a SARO with enough balance, or return the CBA so its amount is lowered."
            : "Not enough balance on the SARO: {$facts}. Lower the requested amount or pick another SARO — the CBA is not saved.";
    }

    private function fail(string $message): array
    {
        return ['success' => false, 'message' => $message];
    }

    /** A DB boolean column read back as PHP bool, 't'/'f', '1'/'0', or 'true'/'false' — all normalized to bool. */
    private static function isTrue(mixed $v): bool
    {
        return $v === true || $v === 1 || $v === '1' || $v === 't' || strtolower((string) $v) === 'true';
    }

    // -----------------------------------------------------------------------
    // Review — /budget_allocation/process/{id}
    //
    // The Financial Management Department (FMD) reviews a request that its office submitted for review, in four steps
    // (REVIEW_STEPS): For Review (Budget Officer) -> For Division Chief (FMD Division Chief) ->
    // For Division Manager (FMD Division Manager) -> For Department Manager (FMD Department Manager) -> Approved. At
    // each step:
    //   approve -> the next status of the chain; the LAST approval gives 'Approved' and the ALLOCATION NUMBER (below);
    //   return  -> ONE step back, to the user who endorsed it (status 'Returned to Division Manager' / 'Returned to
    //              Division Chief' / 'Returned to Budget Officer', which that user acts on); the Budget Officer's return
    //              gives 'Returned' (back to the requesting office). No number either way. EVERY return needs REMARKS
    //              (the reason: required, at most REMARKS_MAX_LENGTH characters): they are saved on budget_allocation.remarks (alter_table/28) in the
    //              same UPDATE as the status change, and the Process / View modal shows them on a returned request. An
    //              approval leaves them as they were.
    // Only an FMD user may do this (the central review RC, GlobalService::isCentralReviewRc — read with getUserRcId, which
    // fails closed), only to a request that is in one of the four review statuses, and only when the user holds the
    // user level of that step — EXCEPT a superadmin (isSuperAdmin), who needs neither the FMD office nor the step's user
    // level and may approve or return at every step. The status change and the number are written in ONE transaction, and the UPDATE itself
    // re-checks the status, so two reviewers acting at once cannot both succeed.
    //
    // Returns { success, message, status_name, allocation_number }; a refusal for the caller's office or user level also
    // carries `forbidden: true` (the route answers 403 for it).
    // -----------------------------------------------------------------------
    public function process(int|string $id, string $decision, ?int $userId = null, ?string $remarks = null): array
    {
        $inTransaction = false;
        try {
            $decision = strtolower(trim($decision));
            if (!in_array($decision, ['approve', 'return'], true)) {
                return $this->fail("decision must be 'approve' or 'return'.");
            }
            // A superadmin has no restriction here: not tied to the FMD office, and may act at every step of the chain.
            $isSuperAdmin = $this->isSuperAdmin($userId);
            if (!$isSuperAdmin && !$this->isReviewer($userId)) {
                return $this->fail('Only the Financial Management Department can process memo requests.') + ['forbidden' => true];
            }

            $id = (int) $id;
            $found = $this->fetchById($id);
            if (!$found['success']) {
                return $found;
            }
            $row = $found['data'];

            // Which step of the chain is it at, and is this user the one who acts on that step?
            $step = $this->reviewStepOf($row);
            if ($step === null) {
                return $this->fail('Only a memo request that is under review ('.implode(', ', array_keys(self::REVIEW_STEPS))
                    .') can be approved or returned — this one is '
                    .(($row['status_name'] ?? '') !== '' ? $row['status_name'] : 'without a status').'.');
            }
            if (!$isSuperAdmin && !$this->hasUserLevel($userId, $step['actor'])) {
                return $this->fail("This memo request is {$step['status']}: only the {$step['actor']} can approve or return it at this step.")
                    + ['forbidden' => true];
            }

            // A Return always says why (checked after the permission checks above, so a refusal for the caller comes first).
            $remarks = is_string($remarks) ? trim($remarks) : '';
            if ($decision === 'return') {
                if ($remarks === '') {
                    return $this->fail('Remarks are required to return a memo request — tell the next person what to fix.');
                }
                if (mb_strlen($remarks) > self::REMARKS_MAX_LENGTH) {
                    return $this->fail('Remarks must be at most '.self::REMARKS_MAX_LENGTH.' characters.');
                }
            }

            // The status the decision gives. Missing = the seed was not run: say so, change nothing.
            $currentId = (int) ($row['status_id'] ?? 0);
            $targetName = $decision === 'approve' ? $step['next'] : $step['return'];
            $targetId = $this->getStatusIdByName($targetName);
            if ($targetId === null) {
                return $this->fail("The status \"{$targetName}\" is not set up in the database yet, so nothing was changed. "
                    .'Ask an administrator to run the SQL installer (node install_system.js --sql-only).');
            }
            $isFinal = $targetName === self::STATUS_APPROVED;

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            // Every APPROVE (an endorsement too, not only the last one) needs the CBA to have a SARO tagged and fit what is left on it — a Return does not (saroShortfall())
            if ($decision === 'approve' && ($err = $this->saroShortfall($id, 'approve'))) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail($err);
            }

            $set = ["status_id = {$targetId}", 'updated_at = CURRENT_TIMESTAMP'];
            if ($decision === 'return') {
                $set[] = 'remarks = '.App\QuotedValue($remarks, DataType::STRING, 'DB');
            }
            // The certificate's printed date (PrintPayloadService::forAllocation()) is the Budget Officer's own
            // approval, not when the request was drafted — stamped only on THAT step's approve, overwritten if they
            // ever re-approve after a Return (the latest endorsement is the one that matters for what prints).
            if ($decision === 'approve' && $step['actor'] === 'Budget Officer') {
                $set[] = 'budget_officer_processed_at = CURRENT_TIMESTAMP';
            }
            $number = trim((string) ($row['allocation_number'] ?? ''));
            if ($isFinal && $number === '') {
                // (one that already has a number keeps it — approving never renumbers; normally it was given one at
                // the Budget Officer's step already, see reserveAllocationNumber(), and this is only the fallback for
                // a request that somehow reached the final approval without one)
                $number = $this->nextAllocationNumber((string) ($row['allocation_type'] ?? ''), $row['document_type'] ?? null);
                $set[] = 'allocation_number = '.App\QuotedValue($number, DataType::STRING, 'DB');
            }
            $done = App\ExecuteRow(
                "UPDATE {$this->table} SET ".implode(', ', $set)
                ." WHERE allocation_id = {$id} AND deleted_at IS NULL AND status_id = {$currentId} RETURNING allocation_id",
                'DB'
            );
            if (!$done) {   // somebody else got there first (or deleted it) between the check above and now
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;

                return $this->fail('This memo request was changed by someone else in the meantime. Reload the list and try again.');
            }

            // The final approval moves money against each COB — the ceiling is a derived "available" figure
            // (BudgetLineBalanceSql::availableExpr(), via BudgetLineItemService::lockAndGetAvailable()), never
            // a single stored column. A CBA (or CFA) only RESERVES: it inserts an 'active' earmark row for its
            // requested_amount R, nothing else (createForApproval()). An RFA/LAA instead DRAWS DOWN its OWN
            // parent CBA's earmark PER BLOCK (parent_allocation_id — it can draw from several different CBAs
            // at once) and is the ONLY thing that ever adds to budget_line_items.obligation; approving one
            // with any block missing a parent, or one that would draw more than its own parent CBA still has
            // actively earmarked for a COB, is refused. Either way, refusing here rolls
            // back the status change too.
            if ($isFinal) {
                $allocationType = strtoupper(trim((string) ($row['allocation_type'] ?? '')));
                $lineItemService = new BudgetLineItemService();
                $blocks = $row['projects'] ?? [];

                // Lock every budget_line_item this approval touches, across EVERY block, in one ascending-id
                // pass before the per-block loop below — BudgetLineBalanceSql's locking contract requires a
                // consistent lock order across everything one call touches; a block-by-block loop alone only
                // honors that within each individual convertEarmarkForRfaApproval()/createForApproval() call,
                // not across the whole approval, which matters more now that a request can draw from several
                // parent CBAs (more line items touched per approval than before).
                $lineItemIds = [];
                foreach ($blocks as $block) {
                    $lt = $block['line_transaction'] ?? null;
                    if (!is_array($lt)) {
                        continue;
                    }
                    foreach (array_is_list($lt) ? $lt : [$lt] as $line) {
                        if (is_array($line) && isset($line['budget_line_item_id']) && is_numeric($line['budget_line_item_id'])) {
                            $lineItemIds[(int) $line['budget_line_item_id']] = true;
                        }
                    }
                }
                if ($lineItemIds) {
                    $sortedIds = array_keys($lineItemIds);
                    sort($sortedIds, SORT_NUMERIC);
                    App\ExecuteRows(
                        'SELECT 1 FROM fims.budget_line_items WHERE budget_line_item_id IN ('.implode(', ', $sortedIds).') ORDER BY budget_line_item_id FOR UPDATE',
                        'DB'
                    );
                }

                if ($allocationType === 'RFA' || $allocationType === 'LAA') {
                    // Each of THIS request's own project blocks draws against ITS OWN parent CBA
                    // (parent_allocation_id — an RFA/LAA can draw from several different CBAs at once, one
                    // per block; validateReferences() already required every block to have one, even at
                    // Draft save, but this is checked again here as the last line of defense before money
                    // actually moves) — UNLESS the block is a direct COE draw (is_direct_draw, no parent at
                    // all — see createDirectEarmarkForRfaApproval()'s own doc comment), validated the same
                    // way at Draft save.
                    // A regional cash advance RFA (ref_id): the release already obligated this money at the main office, so it draws nothing from the COB —
                    // it records its own office = 'region' earmark rows and budget_line_items.region_obligation instead (BudgetLineItemService::regionObligate()),
                    // after the reference LAA's balance is checked once more.
                    $regionalRef = $allocationType === 'RFA' ? (int) ($row['ref_id'] ?? 0) : 0;
                    if ($regionalRef > 0) {
                        $regionalTotal = 0.0;
                        foreach ($blocks as $b) {
                            foreach ($lineItemService->parseLineTransaction($b['line_transaction'] ?? null) as $l) {
                                $regionalTotal += $l['requested_amount'];
                            }
                        }
                        if ($err = (new CashAdvanceService())->checkRegionalReference($regionalRef, (string) ($row['requesting_rc_id'] ?? ''), round($regionalTotal, 2), $id)) {
                            App\Execute('ROLLBACK', 'DB');
                            $inTransaction = false;

                            return $this->fail($err);
                        }
                        foreach ($blocks as $block) {
                            $earmark = $lineItemService->regionObligate($id, (int) $block['budget_allocation_project_id'], $block['line_transaction'] ?? null);
                            if (!$earmark['success']) {
                                App\Execute('ROLLBACK', 'DB');
                                $inTransaction = false;

                                return $this->fail($earmark['message']);
                            }
                        }
                    }
                    foreach ($regionalRef > 0 ? [] : $blocks as $i => $block) {
                        if (!empty($block['is_direct_draw'])) {
                            $earmark = $lineItemService->createDirectEarmarkForRfaApproval(
                                $id,
                                (int) $block['budget_allocation_project_id'],
                                $block['line_transaction'] ?? null
                            );
                            if (!$earmark['success']) {
                                App\Execute('ROLLBACK', 'DB');
                                $inTransaction = false;

                                return $this->fail($earmark['message']);
                            }

                            continue;
                        }

                        $blockParentId = (int) ($block['parent_allocation_id'] ?? 0);
                        if ($blockParentId <= 0) {
                            App\Execute('ROLLBACK', 'DB');
                            $inTransaction = false;

                            return $this->fail('Project block '.($i + 1)." has no Parent CBA — a {$allocationType} can only be approved once every project block draws from one (or is a direct COE draw).");
                        }
                        $earmark = $lineItemService->convertEarmarkForRfaApproval(
                            $id,
                            (int) $block['budget_allocation_project_id'],
                            $blockParentId,
                            (string) ($block['project_code'] ?? ''),
                            $block['line_transaction'] ?? null
                        );
                        if (!$earmark['success']) {
                            App\Execute('ROLLBACK', 'DB');
                            $inTransaction = false;

                            return $this->fail($earmark['message']);
                        }
                    }
                } else {
                    foreach ($blocks as $block) {
                        $earmark = $lineItemService->createForApproval($id, (int) $block['budget_allocation_project_id'], $block['line_transaction'] ?? null);
                        if (!$earmark['success']) {
                            App\Execute('ROLLBACK', 'DB');
                            $inTransaction = false;

                            return $this->fail($earmark['message']);
                        }
                    }
                }

                // The LAST approval is what charges the SARO: until now the SARO ledger held nothing for this row, however long the SARO had been picked on the form
                // (see syncSaroLedger()). The status above is already Approved inside this transaction, so the ledger follows it — and a refusal / failure above or
                // here rolls the charge back with the approval. For a CBA, this IS the reservation; for an RFA/LAA it only charges whatever direct-draw portion isn't
                // already covered by a parent CBA's own charge (syncSaroLedger()'s own doc comment). Does nothing for an LAA, a CFA, or a row with no SARO.
                $this->syncSaroLedger($id, $userId);
            }

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            // LAA/RFA/CBA are all fims.budget_allocation rows (allocation_type tells them apart) —
            // one shared log entry per decision, regardless of type.
            GlobalService::logStatusChange('budget_allocation', $id, $targetName, $userId, $decision === 'return' ? $remarks : null);

            if ($decision === 'return') {
                $message = isset(self::REVIEW_STEPS[$targetName])
                    ? 'Memo request returned to the '.self::REVIEW_STEPS[$targetName]['actor']." (now {$targetName})."
                    : 'Memo request returned to the requesting office.';
            } elseif ($isFinal) {
                $message = 'Memo request approved.'.($number !== '' ? " Allocation number: {$number}." : '');
            } else {
                $message = "Memo request endorsed: it is now {$targetName} (".self::REVIEW_STEPS[$targetName]['actor'].').';
            }

            return [
                'success' => true,
                'message' => $message,
                'status_name' => $targetName,
                'allocation_number' => $number !== '' ? $number : null,
            ];
        } catch (\Exception $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('BudgetAllocationService::process '.$e->getMessage());

            return $this->fail('Failed to process the memo request.');
        }
    }

    // -----------------------------------------------------------------------
    // The allocation number, given EARLY — POST /budget_allocation/reserve_number/{id}
    //
    // The number used to be given only by the LAST approval (process(), $isFinal): the Budget Officer — the FIRST step
    // of the chain, and the one who prints the certificate — saw an empty "CBA / RFA / LAA Number" and a blank spot on
    // the printed form. The Process modal (readone/memo-process-readone.php, mpr_reserveNumber()) now asks for the
    // number as it opens, so the number is on the record from that step on and every later step, every print and the
    // final approval all show the SAME one (process() only numbers a request that has none, so it never renumbers it).
    //
    // Same rules process() applies, for the Budget Officer's step only: an FMD user (or a superadmin), a request that
    // is under review AND at a step whose actor is the Budget Officer ('For Review', or 'Returned to Budget Officer').
    // Nothing else about the request changes — not its status, not its review step: this only fills in the number.
    //
    // Numbering this early means a request that is later returned or cancelled KEEPS the number it took, so the series
    // has gaps. That is by design and safe: nextAllocationNumber() counts every row it ever gave out (deleted ones
    // included), so a number is still never given twice.
    //
    // Idempotent — a request that already has a number gets that one back and nothing is written.
    //
    // Returns { success, message, allocation_number }; a refusal for the caller's office or user level also carries
    // `forbidden: true` (the route answers 403 for it).
    // -----------------------------------------------------------------------
    public function reserveAllocationNumber(int|string $id, ?int $userId = null): array
    {
        $inTransaction = false;
        try {
            // A superadmin has no restriction here either — same latitude process() gives them.
            $isSuperAdmin = $this->isSuperAdmin($userId);
            if (!$isSuperAdmin && !$this->isReviewer($userId)) {
                return $this->fail('Only the Financial Management Department can process memo requests.') + ['forbidden' => true];
            }

            $id = (int) $id;
            $found = $this->fetchById($id);
            if (!$found['success']) {
                return $found;
            }
            $row = $found['data'];

            $existing = trim((string) ($row['allocation_number'] ?? ''));
            if ($existing !== '') {
                return ['success' => true, 'message' => 'This memo request already has its allocation number.', 'allocation_number' => $existing];
            }

            // Only the Budget Officer's own step gives the number — at any later step an un-numbered request is left
            // alone (the final approval still covers it), so a Division Chief / Manager opening one changes nothing.
            $step = $this->reviewStepOf($row);
            if ($step === null || $step['actor'] !== self::REVIEW_STEPS[self::STATUS_FOR_REVIEW]['actor']) {
                return $this->fail('A memo request is given its allocation number at the Budget Officer\'s step — this one is '
                    .(($row['status_name'] ?? '') !== '' ? $row['status_name'] : 'without a status').'.');
            }
            if (!$isSuperAdmin && !$this->hasUserLevel($userId, $step['actor'])) {
                return $this->fail("Only the {$step['actor']} can give this memo request its allocation number.") + ['forbidden' => true];
            }

            App\Execute('BEGIN', 'DB');
            $inTransaction = true;

            // nextAllocationNumber() takes the advisory lock that serializes numbering, held until this COMMIT — and
            // the UPDATE itself only writes a row that STILL has no number, so two Budget Officers opening the same
            // request at once cannot both write one.
            $number = $this->nextAllocationNumber((string) ($row['allocation_type'] ?? ''), $row['document_type'] ?? null);
            $done = App\ExecuteRow(
                "UPDATE {$this->table}
                    SET allocation_number = ".App\QuotedValue($number, DataType::STRING, 'DB').", updated_at = CURRENT_TIMESTAMP
                  WHERE allocation_id = {$id} AND deleted_at IS NULL AND COALESCE(TRIM(allocation_number), '') = ''
                  RETURNING allocation_number",
                'DB'
            );
            if (!$done) {
                App\Execute('ROLLBACK', 'DB');
                $inTransaction = false;
                // Numbered (or deleted) by somebody else between the read above and the UPDATE — whatever the record
                // holds now is the answer; the number this call worked out is simply dropped, never forced over theirs.
                $current = App\ExecuteRow("SELECT allocation_number FROM {$this->table} WHERE allocation_id = {$id} AND deleted_at IS NULL", 'DB');
                $existing = is_array($current) ? trim((string) ($current['allocation_number'] ?? '')) : '';

                return $existing !== ''
                    ? ['success' => true, 'message' => 'This memo request already has its allocation number.', 'allocation_number' => $existing]
                    : $this->fail('This memo request was changed by someone else in the meantime. Reload the list and try again.');
            }

            App\Execute('COMMIT', 'DB');
            $inTransaction = false;

            return [
                'success' => true,
                'message' => "Allocation number {$number} assigned to this memo request.",
                'allocation_number' => $number,
            ];
        } catch (\Exception $e) {
            if ($inTransaction) {
                try {
                    App\Execute('ROLLBACK', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('BudgetAllocationService::reserveAllocationNumber '.$e->getMessage());

            return $this->fail('Failed to assign the allocation number.');
        }
    }

    /**
     * Where a request stands in the review chain, for the "Process" modal (GET /budget_allocation/read/{id} adds it as
     * data.review): in_review, the status it is in, who acts on it (actor, a user level name), the status an approval
     * gives (next_status), whether that is the final approval (is_final) and whether THIS user may decide it now
     * (can_decide: an FMD user holding the step's user level, or a superadmin at any step). process() enforces the same rules again.
     */
    public function reviewInfo(array $row, ?int $userId): array
    {
        $step = $this->reviewStepOf($row);
        if ($step === null) {
            return ['in_review' => false, 'can_decide' => false];
        }

        return [
            'in_review' => true,
            'status' => $step['status'],
            'actor' => $step['actor'],
            'next_status' => $step['next'],
            'is_final' => $step['next'] === self::STATUS_APPROVED,
            // where a Return sends it, and whom (the actor of that step; null = back to the requesting office)
            'return_status' => $step['return'],
            'return_actor' => self::REVIEW_STEPS[$step['return']]['actor'] ?? null,
            'is_returned' => in_array($step['status'], [self::STATUS_RETURNED_TO_BUDGET_OFFICER, self::STATUS_RETURNED_TO_DIVISION_CHIEF, self::STATUS_RETURNED_TO_DIVISION_MANAGER], true),
            // a superadmin may decide it at any step; anyone else must be FMD AND hold the step's user level
            'can_decide' => $this->isSuperAdmin($userId)
                || ($this->isReviewer($userId) && $this->hasUserLevel($userId, $step['actor'])),
        ];
    }

    /** The REVIEW_STEPS entry (+ 'status') of the status this row is in, or null when it is not under review. */
    private function reviewStepOf(array $row): ?array
    {
        $name = strtolower(trim((string) ($row['status_name'] ?? '')));
        foreach (self::REVIEW_STEPS as $status => $step) {
            if ($name === strtolower($status)) {
                return $step + ['status' => $status];
            }
        }

        return null;
    }

    /**
     * Does this user hold the user level called $levelName? uac.users.user_level_id is a VARCHAR that may list several
     * ids ("3,10"); each is looked up in uac.user_levels and compared by NAME, ignoring case. A missing user, no level,
     * or a lookup failure is "no" — never "yes".
     */
    private function hasUserLevel(?int $userId, string $levelName): bool
    {
        try {
            $userId = (int) $userId;
            if ($userId <= 0) {
                return false;
            }
            $raw = (string) App\ExecuteScalar("SELECT user_level_id FROM {$this->tableUser} WHERE user_id = {$userId}", 'DB');
            $ids = [];
            foreach (explode(',', $raw) as $part) {
                if (preg_match('/^-?\d+$/', $part = trim($part))) {
                    $ids[] = (int) $part;
                }
            }
            if (!$ids) {
                return false;
            }

            return (int) App\ExecuteScalar(
                'SELECT COUNT(*) FROM uac.user_levels WHERE user_level_id IN ('.implode(', ', $ids).')'
                .' AND LOWER(TRIM(name)) = LOWER('.App\QuotedValue(trim($levelName), DataType::STRING, 'DB').')',
                'DB'
            ) > 0;
        } catch (\Throwable $e) {
            App\LogError('BudgetAllocationService::hasUserLevel '.$e->getMessage());

            return false;
        }
    }

    /**
     * Is this user a superadmin (user level -1)? The built-in administrator (user_id -1, which has no uac.users row — or an id
     * the API could not resolve, then the logged-in level is read instead), or a uac.users row whose user_level_id lists -1
     * (a VARCHAR that may hold several ids, "-1,3"). Same people as
     * GlobalService::getUserRcScope()['is_admin'], but this check FAILS CLOSED — a missing user, no level, or a lookup failure is
     * "no", never "yes" — because it gates moving money (the final approval), where getUserRcScope() fails open for listing.
     */
    private function isSuperAdmin(?int $userId): bool
    {
        try {
            $userId = (int) $userId;
            if ($userId === -1) {
                return true;
            }
            if ($userId <= 0) {
                // The id could not be resolved: api.php turns a JWT user id <= 0 (PHPMaker's built-in administrator is -1) into the
                // session's UAC id, or 0. The middleware has still logged the user in with the level from the signed JWT / session,
                // so that level — the same one LetterheadLayoutService::canSave() reads — says whether this is the administrator.
                foreach (explode(',', (string) App\CurrentUserLevel()) as $level) {
                    if (trim($level) === '-1') {
                        return true;
                    }
                }

                return false;
            }
            $raw = (string) App\ExecuteScalar("SELECT user_level_id FROM {$this->tableUser} WHERE user_id = {$userId}", 'DB');
            foreach (explode(',', $raw) as $part) {
                if (trim($part) === '-1') {
                    return true;
                }
            }

            return false;
        } catch (\Throwable $e) {
            App\LogError('BudgetAllocationService::isSuperAdmin '.$e->getMessage());

            return false;
        }
    }

    /** Is this user of the central review RC (FMD)? A missing user, no RC, or a lookup failure is "no" — never "yes". */
    private function isReviewer(?int $userId): bool
    {
        try {
            $userId = (int) $userId;

            return $userId > 0 && GlobalService::isCentralReviewRc(GlobalService::getUserRcId($userId));
        } catch (\Throwable $e) {
            App\LogError('BudgetAllocationService::isReviewer '.$e->getMessage());

            return false;
        }
    }

    // -----------------------------------------------------------------------
    // Allocation number templates — the ones the Memo Request form shows (buildAllocationNumber() in
    // form/budget-allocation-form.php), by allocation type and document type. With y = year, yy = its last two digits,
    // q = quarter (1-4), m = month within the quarter (1-3) of the day the number is given:
    //
    //   CBA   CBA <y>-<q><m>-86-<series>          e.g.  CBA 2026-42-86-01
    //   RFA   <yy><q><m>-<code>-<series>          e.g.  2642-87-01     code 57 for document type COE, 87 for CO
    //   LAA   LAA <y>-<q><m>-<series>             e.g.  LAA 2026-42-01
    //   other <TYPE> <y>-<q><m>-<series>
    //
    // <series> is two digits at least (01, 02, … 99, 100). It counts within one PREFIX (everything before the series),
    // so it starts again at 01 each month for each type — and never repeats within a prefix. Numbers of deleted
    // requests count too, so a number is never given twice. A number is handed out at the BUDGET OFFICER's step
    // (reserveAllocationNumber()), so a request later returned or cancelled keeps the one it took: gaps in the
    // series are normal.
    // -----------------------------------------------------------------------
    public static function allocationNumberPrefix(string $type, ?string $documentType, \DateTimeInterface $at): string
    {
        $type = strtoupper(trim($type));
        $type = $type === '' ? 'CBA' : $type;
        $y = $at->format('Y');
        $yy = substr($y, -2);
        $mo = (int) $at->format('n');
        $q = (int) ceil($mo / 3);
        $qm = $q.($mo - ($q - 1) * 3);

        return match ($type) {
            'CBA' => "CBA {$y}-{$qm}-86-",
            'RFA' => "{$yy}{$qm}-".(strtoupper(trim((string) $documentType)) === 'COE' ? '57' : '87').'-',
            'LAA' => "LAA {$y}-{$qm}-",
            default => "{$type} {$y}-{$qm}-",
        };
    }

    /**
     * The number a PRINTED RFA may show — read from the saved record, never taken from the browser. An RFA gets its number at the
     * BUDGET OFFICER's step (reserveAllocationNumber(), as the Process modal opens; the final approval still covers one that somehow
     * reached it without a number), so the spot on the form is blank only while there genuinely is no number yet: an RFA still with
     * its requesting office, one that was never saved, a deleted one, a request that is not an RFA, or a lookup that fails all answer
     * with no number. Used by POST /print/rfa (routes/print.php), which blanks the form's RFA No. spot unless this has one.
     *
     * @return array{number: string, requesting_rc_id: string} both '' when there is nothing to print; requesting_rc_id lets the caller
     *                                                         check that the user may print this RFA (GlobalService::canPrintRfa)
     */
    public function printableRfaNumber(int|string $id): array
    {
        $none = ['number' => '', 'requesting_rc_id' => ''];
        try {
            $id = (int) $id;
            if ($id <= 0) {
                return $none;
            }
            $row = App\ExecuteRow(
                "SELECT allocation_number, requesting_rc_id FROM {$this->table}
                  WHERE allocation_id = {$id} AND deleted_at IS NULL AND allocation_type = 'RFA'",
                'DB'
            );

            return $row
                ? ['number' => trim((string) ($row['allocation_number'] ?? '')), 'requesting_rc_id' => trim((string) ($row['requesting_rc_id'] ?? ''))]
                : $none;
        } catch (\Throwable $e) {
            App\LogError('BudgetAllocationService::printableRfaNumber '.$e->getMessage());

            return $none;
        }
    }

    public static function formatAllocationNumber(string $prefix, int $series): string
    {
        return $prefix.str_pad((string) $series, 2, '0', STR_PAD_LEFT);
    }

    /**
     * The next free allocation number for this type / document type, today (Philippine time). Call it INSIDE the
     * transaction that stores the number: it takes a transaction-level advisory lock first, so two approvals running
     * at once are numbered one after the other and cannot read the same "last series" — the lock is released by the
     * COMMIT / ROLLBACK of that transaction.
     */
    private function nextAllocationNumber(string $type, ?string $documentType): string
    {
        App\ExecuteScalar("SELECT pg_advisory_xact_lock(hashtext('fims.budget_allocation.allocation_number'))", 'DB');

        $prefix = self::allocationNumberPrefix($type, $documentType, new \DateTimeImmutable('now', new \DateTimeZone(self::ALLOCATION_NUMBER_TIMEZONE)));
        $len = mb_strlen($prefix);
        $from = $len + 1;
        $last = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CASE WHEN SUBSTRING(allocation_number FROM {$from}) ~ '^[0-9]{1,6}\$'
                                      THEN CAST(SUBSTRING(allocation_number FROM {$from}) AS INTEGER) END), 0)
             FROM {$this->table}
             WHERE LEFT(allocation_number, {$len}) = ".App\QuotedValue($prefix, DataType::STRING, 'DB'),
            'DB'
        );

        return self::formatAllocationNumber($prefix, $last + 1);
    }

    /**
     * Looked up by name each time rather than hardcoding its id — the id a seed
     * row lands on depends on insert order (same approach as BudgetReqService).
     */
    private function getStatusIdByName(string $name): ?int
    {
        $row = App\ExecuteRow(
            "SELECT id FROM {$this->tableStatus} WHERE status_for = ".App\QuotedValue(self::STATUS_FOR, DataType::STRING, 'DB')
            .' AND name = '.App\QuotedValue($name, DataType::STRING, 'DB'),
            'DB'
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    /**
     * What the regional RFAs raised against a release LAA ($refId = that LAA's allocation_id) have asked for so far — every live one (not deleted, not
     * Returned), whatever its stage, so a region cannot overspend a release while a request is still in review. $excludeId leaves one request out: the one
     * being edited / approved, which would otherwise count against itself.
     */
    public function referenceUsedTotal(int $refId, ?int $excludeId = null): float
    {
        $exclude = $excludeId !== null && $excludeId > 0 ? " AND a.allocation_id <> {$excludeId}" : '';

        return round((float) App\ExecuteScalar(
            "SELECT COALESCE(SUM({$this->requestedTotalSql()}), 0)
               FROM {$this->table} a
               LEFT JOIN {$this->tableStatus} st ON st.id = a.status_id
              WHERE a.ref_id = {$refId} AND a.deleted_at IS NULL AND UPPER(COALESCE(st.name, '')) NOT LIKE 'RETURNED%'{$exclude}",
            'DB'
        ), 2);
    }

    /**
     * SQL for the sum of "requested_amount" over the lines of EVERY project block's line_transaction (jsonb; an
     * array of lines, or a single line object) belonging to this allocation row. A line whose requested_amount is
     * missing, blank or not a number counts as 0, so one bad line can never fail the whole list. Commas in a text
     * amount ("1,500,000.00") are ignored. Constant SQL (correlated to the outer query's `a` alias), no user input.
     */
    private function requestedTotalSql(): string
    {
        return $this->lineAmountTotalSql('requested_amount');
    }

    /**
     * Same as requestedTotalSql(), but summed over only this allocation's DIRECT-DRAW blocks
     * (budget_allocation_project.parent_allocation_id IS NULL — a block drawing from a parent CBA is
     * excluded). Used by syncSaroLedger() so an RFA/LAA never re-charges the SARO for money its parent
     * CBA already charged at its own approval — see that method's own doc comment. Meaningless for a CBA
     * (its blocks never have a parent, so this equals requestedTotalSql() for one) — only called for that
     * case defensively, syncSaroLedger() itself never uses this result for a CBA row.
     */
    private function directDrawTotalSql(): string
    {
        return "COALESCE((
                    SELECT SUM({$this->lineAmountExprSql('requested_amount')})
                    FROM {$this->tableAllocationProject} bap
                    CROSS JOIN LATERAL jsonb_array_elements({$this->lineArraySql()}) AS ln(value)
                    WHERE bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
                      AND bap.parent_allocation_id IS NULL
                      AND jsonb_typeof(ln.value) = 'object'
                ), 0)";
    }

    /** The same sum over the lines' `allocated_amount` — what FMD allocated against what was requested (the COE dashboard). */
    private function allocatedTotalSql(): string
    {
        return $this->lineAmountTotalSql('allocated_amount');
    }

    /** $key is one of the two constants above, never client input. */
    private function lineAmountTotalSql(string $key): string
    {
        return "COALESCE((
                    SELECT SUM({$this->lineAmountExprSql($key)})
                    FROM {$this->tableAllocationProject} bap
                    CROSS JOIN LATERAL jsonb_array_elements({$this->lineArraySql()}) AS ln(value)
                    WHERE bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
                      AND jsonb_typeof(ln.value) = 'object'
                ), 0)";
    }

    /** One line's amount under $key (a JSON number, or text with commas) as numeric; blank / not a number = 0. Needs the `ln` alias. */
    private function lineAmountExprSql(string $key): string
    {
        return "CASE
                  WHEN jsonb_typeof(ln.value->'{$key}') = 'number' THEN (ln.value->>'{$key}')::numeric
                  WHEN jsonb_typeof(ln.value->'{$key}') = 'string'
                       AND REPLACE(ln.value->>'{$key}', ',', '') ~ '^-?[0-9]+([.][0-9]+)?$'
                    THEN REPLACE(ln.value->>'{$key}', ',', '')::numeric
                  ELSE 0
                END";
    }

    /** A project block's line_transaction as a jsonb array (it may be saved as an array, or as one line object). Needs the `bap` alias. */
    private function lineArraySql(): string
    {
        return "CASE jsonb_typeof(bap.line_transaction)
                  WHEN 'array'  THEN bap.line_transaction
                  WHEN 'object' THEN jsonb_build_array(bap.line_transaction)
                  ELSE '[]'::jsonb
                END";
    }

    /**
     * The columns class_totals adds: the sum of each class of COB line over the allocation's lines' requested_amount — ps_total,
     * mooe_total, equipment_total (the Budget Allocation dashboard's PS / MOOE / Equipment cards). The class is read off the line's COB
     * (its budget line item, `budget_line_item_id`): its Sub-Component — PERSONNEL SERVICES, MOOE, EQUIPMENT OUTLAY — and, when that
     * says nothing, the chart-of-accounts code under the same prefix rule CobService / DisbursementVoucherService use
     * (5-01 = PS, 5-02 = MOOE, 1-06-05 … 1-06-09 = Equipment). The line's own `account_code` snapshot is the last resort (a CO line
     * has none; a COE line keeps it). A line of any other class — the other capital-outlay sub-components, say — is in none of the three.
     */
    private function classTotalColumnsSql(): string
    {
        $cols = [];
        foreach (['PS' => 'ps_total', 'MOOE' => 'mooe_total', 'EQUIPMENT' => 'equipment_total'] as $class => $alias) {
            $cols[] = $this->lineClassTotalSql($class)." AS {$alias}";
        }

        return implode(",\n        ", $cols);
    }

    /** $class is one of the three literals classTotalColumnsSql() passes, never client input. */
    private function lineClassTotalSql(string $class): string
    {
        $code = "COALESCE(coa.account_code, NULLIF(TRIM(ln.value->>'account_code'), ''))";
        $classExpr = "CASE
                        WHEN UPPER(TRIM(sct.name)) = 'PERSONNEL SERVICES' THEN 'PS'
                        WHEN UPPER(TRIM(sct.name)) = 'MOOE'               THEN 'MOOE'
                        WHEN UPPER(TRIM(sct.name)) = 'EQUIPMENT OUTLAY'   THEN 'EQUIPMENT'
                        WHEN {$code} LIKE '5-01%'                          THEN 'PS'
                        WHEN {$code} LIKE '5-02%'                          THEN 'MOOE'
                        WHEN {$code} ~ '^1-06-0[5-9]'                      THEN 'EQUIPMENT'
                      END";

        return "COALESCE((
                    SELECT SUM({$this->lineAmountExprSql('requested_amount')})
                    FROM {$this->tableAllocationProject} bap
                    CROSS JOIN LATERAL jsonb_array_elements({$this->lineArraySql()}) AS ln(value)
                    LEFT JOIN {$this->tableBudgetLineItem} li
                           ON li.budget_line_item_id = CASE WHEN ln.value->>'budget_line_item_id' ~ '^[0-9]{1,9}$'
                                                            THEN (ln.value->>'budget_line_item_id')::int END
                    LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
                    LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
                    WHERE bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
                      AND jsonb_typeof(ln.value) = 'object'
                      AND ({$classExpr}) = '{$class}'
                ), 0)";
    }

    /** SELECT + every join the list / read views need; callers append WHERE / ORDER BY. Program / Sub-Program /
     *  Project (now per project block) are attached separately — see attachProjects(). */
    private function baseSelect(string $columns): string
    {
        return "SELECT {$columns},
                       st.name  AS status_name,
                       st.color AS status_color,
                       v.vendor_name,
                       rc.rc_code     AS requesting_rc_code,
                       rc.rc_name     AS requesting_rc_name,
                       rc.office_type AS requesting_rc_office_type,
                       dd.department_name AS requesting_district_name,
                       -- FIRST parent only (a.parent_id is a maintained legacy mirror — see firstParentIdOf(),
                       -- migration 53); a caller that needs every parent CBA an RFA/LAA draws from reads the
                       -- `parents` array attachProjects() attaches instead.
                       pa.request_referrence_no AS parent_request_referrence_no,
                       pa.allocation_number AS parent_allocation_number,
                       -- the reference LAA of a regional cash advance RFA (ref_id) and the cash advance it belongs to
                       ra.request_referrence_no AS ref_request_referrence_no,
                       ra.allocation_number AS ref_allocation_number,
                       rca.ca_number AS ref_ca_number,
                       {$this->requestedTotalSql()} AS requested_total,
                       {$this->allocatedTotalSql()} AS allocated_total,
                       -- how many CAFs (not deleted) certify this request: an RFA that has one gets no more - the memo request
                       -- list hides its Create CAF action and the CAF service refuses it (a superadmin is exempt)
                       (SELECT COUNT(*) FROM {$this->tableCaf} cf
                         WHERE cf.allocation_id = a.allocation_id AND cf.deleted_at IS NULL) AS caf_count
                FROM {$this->table} a
                LEFT JOIN {$this->tableStatus} st     ON st.id = a.status_id
                LEFT JOIN {$this->tableVendor} v      ON v.vendor_id = a.vendor_id
                LEFT JOIN {$this->tableRc} rc         ON rc.rc_id = a.requesting_rc_id
                LEFT JOIN {$this->tableDepartment} dd ON dd.department_id = a.requesting_district_id
                LEFT JOIN {$this->table} pa           ON pa.allocation_id = a.parent_id
                LEFT JOIN {$this->table} ra           ON ra.allocation_id = a.ref_id
                LEFT JOIN fims.cash_advance_releases rcr ON rcr.allocation_id = a.ref_id
                LEFT JOIN fims.cash_advances rca      ON rca.cash_advance_id = rcr.cash_advance_id";
    }

    /**
     * Attaches `projects` (every project block of each row, see fetchProjectBlocksFor()) IN PLACE, plus a
     * compatibility mirror of the FIRST block's program_code / sub_program_code / project_code / program_name /
     * sub_program_name / project_name onto the row itself — callers written before multi-project support (print
     * payloads, the ledger, read-only views) that only ever read one project per record keep working unchanged
     * for the (still by far the common) single-block case; a multi-block record simply shows its first block
     * there until those callers are updated to read the full `projects` array. line_transaction, unlike those
     * single-value fields, is MERGED across every block (in block order) rather than taken from the first one
     * alone — a caller summing/listing lines off this field must see every one of them.
     *
     * Also attaches `parents` — the distinct parent CBAs across this row's own blocks, in block order, each
     * {allocation_id, request_referrence_no, allocation_number} — for RFA/LAA, which can now draw from
     * several at once. The row's own `parent_id` column (and baseSelect()'s `parent_request_referrence_no`)
     * stays a mirror of only the FIRST one — see firstParentIdOf(); a caller that needs the full set reads
     * `parents` instead.
     *
     * @param array<int,array<string,mixed>> &$rows rows from baseSelect(), modified in place
     */
    private function attachProjects(array &$rows): void
    {
        if (!$rows) {
            return;
        }
        $byAllocation = $this->fetchProjectBlocksFor(array_column($rows, 'allocation_id'));
        foreach ($rows as &$row) {
            $blocks = $byAllocation[(int) $row['allocation_id']] ?? [];
            $row['projects'] = $blocks;
            $first = $blocks[0] ?? null;
            foreach (['program_code', 'sub_program_code', 'project_code', 'program_name', 'sub_program_name', 'project_name'] as $field) {
                $row[$field] = $first[$field] ?? null;
            }
            $lines = [];
            $parents = [];
            foreach ($blocks as $block) {
                $blockLines = $block['line_transaction'] ?? null;
                if (is_array($blockLines)) {
                    array_push($lines, ...(array_is_list($blockLines) ? $blockLines : [$blockLines]));
                }
                $pid = $block['parent_allocation_id'] ?? null;
                if ($pid !== null && !isset($parents[$pid])) {
                    $parents[$pid] = [
                        'allocation_id' => (int) $pid,
                        'request_referrence_no' => $block['parent_request_referrence_no'] ?? null,
                        'allocation_number' => $block['parent_allocation_number'] ?? null,
                    ];
                }
            }
            $row['line_transaction'] = $lines ?: null;
            $row['parents'] = array_values($parents);
        }
        unset($row);
    }

    /**
     * Every project block (fims.budget_allocation_project) of the given allocations, with Program / Sub-Program /
     * Project names joined in, ordered by sort_order — the batched read-side counterpart to insertProjectBlocks() /
     * replaceProjectBlocks(). One query regardless of how many allocation ids are passed (same batching precedent
     * as BudgetReqService::attachProgramsToHeaders()).
     *
     * @param array<int,int|string> $allocationIds
     *
     * @return array<int, array<int, array<string,mixed>>> allocation_id => its blocks, decoded line_transaction
     */
    private function fetchProjectBlocksFor(array $allocationIds): array
    {
        $allocationIds = array_values(array_unique(array_map('intval', $allocationIds)));
        if (!$allocationIds) {
            return [];
        }

        $rows = App\ExecuteRows(
            "SELECT p.budget_allocation_project_id, p.allocation_id, p.sort_order,
                    p.program_code, p.sub_program_code, p.project_code, p.line_transaction,
                    p.parent_allocation_id, p.is_direct_draw,
                    pg.program_name, sp.sub_program_name, pj.project_name,
                    pa.request_referrence_no AS parent_request_referrence_no,
                    pa.allocation_number     AS parent_allocation_number
             FROM {$this->tableAllocationProject} p
             LEFT JOIN {$this->tableProgram} pg    ON pg.program_code = p.program_code
             LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = p.sub_program_code
             LEFT JOIN {$this->tableProject} pj    ON pj.project_code = p.project_code
             LEFT JOIN {$this->table} pa           ON pa.allocation_id = p.parent_allocation_id
             WHERE p.deleted_at IS NULL AND p.allocation_id IN (".implode(', ', $allocationIds).')
             ORDER BY p.allocation_id, p.sort_order, p.budget_allocation_project_id',
            'DB'
        ) ?: [];

        $byAllocation = [];
        foreach ($rows as $row) {
            if (isset($row['line_transaction']) && is_string($row['line_transaction'])) {
                $row['line_transaction'] = json_decode($row['line_transaction'], true);
            }
            $row['budget_allocation_project_id'] = (int) $row['budget_allocation_project_id'];
            $row['parent_allocation_id'] = isset($row['parent_allocation_id']) ? (int) $row['parent_allocation_id'] : null;
            $row['is_direct_draw'] = filter_var($row['is_direct_draw'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $byAllocation[(int) $row['allocation_id']][] = $row;
        }

        return $byAllocation;
    }

    /** The Responsibility Center (rc_id) of a user: uac.users.rc_id, that column only. Null when the user has none. */
    private function requestingRcOf(int $userId): ?string
    {
        $rcId = trim((string) App\ExecuteScalar("SELECT rc_id FROM {$this->tableUser} WHERE user_id = {$userId}", 'DB'));

        return $rcId === '' ? null : $rcId;
    }

    /**
     * ORDER BY for the list: `sort_by` is one of a FIXED set (never the client's text in SQL) and `sort_dir` asc / desc; anything
     * else — or nothing — is the default, newest first. The allocation id is always the last key, so paging is stable.
     * Needs the aliases baseSelect() defines (a, st, rc).
     */
    private function orderSql(array $filters): string
    {
        $columns = [
            'created_at' => 'a.created_at',
            'allocation_number' => 'a.allocation_number',
            'allocation_type' => 'a.allocation_type',
            'fiscal_year' => 'a.fiscal_year',
            'status' => 'st.name',
            'requesting_office' => 'rc.rc_name',
            'requested_total' => $this->requestedTotalSql(),
            'allocated_total' => $this->allocatedTotalSql(),
        ];
        $by = strtolower(trim((string) ($filters['sort_by'] ?? '')));
        if (!isset($columns[$by])) {
            return 'ORDER BY a.created_at DESC, a.allocation_id DESC';
        }
        $dir = strtolower(trim((string) ($filters['sort_dir'] ?? ''))) === 'asc' ? 'ASC' : 'DESC';

        return "ORDER BY {$columns[$by]} {$dir} NULLS LAST, a.allocation_id DESC";
    }

    private function intFilter(array $filters, string $key): ?int
    {
        $v = $filters[$key] ?? null;

        return ($v !== null && $v !== '' && is_numeric($v)) ? (int) $v : null;
    }

    /**
     * Validates the SHAPE of the request body's `projects` array — one entry per project block — without
     * resolving typed names or touching the database yet (see resolveProjectBlocks() for that, which must run
     * inside the caller's open transaction). Each block may carry program_code / sub_program_code / project_code
     * (picked) and/or program_name / sub_program_name / project_name (typed — see resolveProjectBlocks()),
     * optionally budget_allocation_project_id (update(): which existing block this is — absent means "new block"),
     * and line_transaction (that block's own itemized COB draws, same shape the record's line_transaction used to
     * carry directly).
     *
     * @return array{0: ?array, 1: ?string} [blocks (raw, still unresolved), error] — blocks is null when the body
     *                                      has no `projects` key at all (create() requires it; update() leaves
     *                                      the stored blocks untouched when it's absent)
     */
    private function normalizeProjectBlocksShape(array $body): array
    {
        if (!array_key_exists('projects', $body)) {
            return [null, null];
        }
        $projects = $body['projects'];
        if (is_string($projects)) {
            $projects = json_decode($projects, true);
        }
        if (!is_array($projects) || !array_is_list($projects)) {
            return [null, 'projects must be a JSON array of project blocks.'];
        }
        if (!$projects) {
            return [null, 'At least one project is required.'];
        }

        $blocks = [];
        foreach ($projects as $i => $block) {
            $n = $i + 1;
            if (!is_array($block)) {
                return [null, "Project block {$n} must be an object."];
            }

            $clean = [];
            if (isset($block['budget_allocation_project_id']) && $block['budget_allocation_project_id'] !== '') {
                if (!is_numeric($block['budget_allocation_project_id'])) {
                    return [null, "Project block {$n}: budget_allocation_project_id must be a whole number."];
                }
                $clean['budget_allocation_project_id'] = (int) $block['budget_allocation_project_id'];
            }

            // The parent CBA THIS block draws its budget from (RFA/LAA only — see validateReferences(),
            // which rejects it on any other allocation_type and requires it on every RFA/LAA block, even
            // on a Draft save, UNLESS the block is a direct draw — see is_direct_draw below). array_key_exists
            // (not isset) so an explicit null can clear a previously picked parent on update().
            if (array_key_exists('parent_allocation_id', $block)) {
                $v = trim((string) ($block['parent_allocation_id'] ?? ''));
                if ($v === '') {
                    $clean['parent_allocation_id'] = null;
                } elseif (!preg_match('/^\d+$/', $v) || (int) $v > 2147483647) {
                    return [null, "Project block {$n}: parent_allocation_id must be a whole number."];
                } else {
                    $clean['parent_allocation_id'] = (int) $v;
                }
            }

            // A direct COE draw (RFA/LAA only — see validateReferences()): no Parent CBA, no Project, just
            // this block's own line_transaction against a COE account code. Defaults to false — absent/blank
            // means a normal (CBA/CFA, or Parent-CBA-driven RFA/LAA) block, same as every block before this
            // flag existed.
            $clean['is_direct_draw'] = filter_var($block['is_direct_draw'] ?? false, FILTER_VALIDATE_BOOLEAN);

            foreach (self::BLOCK_STRING_FIELDS as $field => $max) {
                if (!array_key_exists($field, $block)) {
                    continue;
                }
                if ($block[$field] !== null && !is_scalar($block[$field])) {
                    return [null, "Project block {$n}: {$field} must be a plain value."];
                }
                $v = trim((string) ($block[$field] ?? ''));
                if (mb_strlen($v) > $max) {
                    return [null, "Project block {$n}: {$field} must be {$max} characters or fewer."];
                }
                $clean[$field] = $v === '' ? null : $v;
            }

            foreach (self::TYPED_NAME_FIELDS as $key) {
                if (!array_key_exists($key, $block)) {
                    continue;
                }
                $v = $block[$key];
                if ($v !== null && !is_scalar($v)) {
                    return [null, "Project block {$n}: {$key} must be a plain value."];
                }
                $v = trim((string) preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
                if ($v === '') {
                    continue;
                }
                if (mb_strlen($v) > self::TYPED_NAME_MAX) {
                    return [null, "Project block {$n}: {$key} must be ".self::TYPED_NAME_MAX.' characters or fewer.'];
                }
                $clean[$key] = $v;
            }

            if (array_key_exists('line_transaction', $block)) {
                $lt = $block['line_transaction'];
                if ($lt === null || $lt === '') {
                    $clean['line_transaction'] = null;
                } else {
                    $decoded = $lt;
                    if (is_string($lt)) {
                        $decoded = json_decode($lt, true);
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            return [null, "Project block {$n}: line_transaction is not valid JSON."];
                        }
                    }
                    if (!is_array($decoded)) {
                        return [null, "Project block {$n}: line_transaction must be a JSON array or object."];
                    }
                    $clean['line_transaction'] = $decoded;
                }
            } else {
                $clean['line_transaction'] = null;
            }

            $blocks[] = $clean;
        }

        return [$blocks, null];
    }

    /**
     * Turns each block's typed name(s) into codes, creating what does not exist yet — in the order Program,
     * Sub-Program, Project, because each belongs to the one before it (same find-or-create precedent the record
     * itself used to have — see findOrCreateProgram() / findOrCreateSubProgram() / findOrCreateProject() below,
     * unchanged). A level whose code was PICKED on that block wins over any typed name for it. Must run inside the
     * caller's open transaction (the caller rolls back on an error, so nothing created here survives a failed save).
     *
     * @param array<int,array<string,mixed>> $rawBlocks  from normalizeProjectBlocksShape()
     * @param ?int                           $fiscalYear the record's effective fiscal_year (a newly typed Project
     *                                                   is created under it)
     *
     * @return array{0: array, 1: array<string,string>, 2: ?string} [resolved blocks, created codes (keyed
     *                                                              "projects.<i>.<field>"), error]
     */
    private function resolveProjectBlocks(array $rawBlocks, ?int $fiscalYear, ?int $userId): array
    {
        $resolved = [];
        $created = [];

        foreach ($rawBlocks as $i => $block) {
            $n = $i + 1;
            $program = $block['program_code'] ?? null;
            $sub = $block['sub_program_code'] ?? null;
            $project = $block['project_code'] ?? null;

            // A direct COE draw has no Program/Sub-Program/Project to resolve or create — it only ever
            // carries codes the body picked directly (never typed names), so skip the find-or-create chain
            // entirely. validateReferences() is what actually enforces this block stays empty of them.
            if (!empty($block['is_direct_draw'])) {
                $resolved[] = [
                    'budget_allocation_project_id' => $block['budget_allocation_project_id'] ?? null,
                    'program_code' => null,
                    'sub_program_code' => null,
                    'project_code' => null,
                    'line_transaction' => $block['line_transaction'] ?? null,
                    'parent_allocation_id' => null,
                    'is_direct_draw' => true,
                ];
                continue;
            }

            if ($program === null && isset($block['program_name'])) {
                [$program, $isNew, $err] = $this->findOrCreateProgram($block['program_name'], $userId);
                if ($err) {
                    return [[], $created, "Project block {$n}: {$err}"];
                }
                if ($isNew) {
                    $created["projects.{$i}.program_code"] = $program;
                }
            }
            if ($sub === null && isset($block['sub_program_name'])) {
                if ($program === null) {
                    return [[], $created, "Project block {$n}: a new sub-program needs a program — pick or type the program first."];
                }
                [$sub, $isNew, $err] = $this->findOrCreateSubProgram($block['sub_program_name'], (string) $program);
                if ($err) {
                    return [[], $created, "Project block {$n}: {$err}"];
                }
                if ($isNew) {
                    $created["projects.{$i}.sub_program_code"] = $sub;
                }
            }
            if ($project === null && isset($block['project_name'])) {
                if ($program === null) {
                    return [[], $created, "Project block {$n}: a new project needs a program — pick or type the program first."];
                }
                [$project, $isNew, $err] = $this->findOrCreateProject($block['project_name'], (string) $program, $sub, $fiscalYear);
                if ($err) {
                    return [[], $created, "Project block {$n}: {$err}"];
                }
                if ($isNew) {
                    $created["projects.{$i}.project_code"] = $project;
                }
            }

            $resolved[] = [
                'budget_allocation_project_id' => $block['budget_allocation_project_id'] ?? null,
                'program_code' => $program,
                'sub_program_code' => $sub,
                'project_code' => $project,
                'line_transaction' => $block['line_transaction'] ?? null,
                'parent_allocation_id' => $block['parent_allocation_id'] ?? null,
                'is_direct_draw' => false,
            ];
        }

        return [$resolved, $created, null];
    }

    /** SQL literal for a nullable VARCHAR block field. */
    private function blockStringLiteral(?string $value): string
    {
        return $value === null ? 'NULL' : App\QuotedValue($value, DataType::STRING, 'DB');
    }

    /** SQL literal for a nullable INTEGER block field (e.g. parent_allocation_id) — already a validated int by the time it gets here. */
    private function blockIntLiteral(?int $value): string
    {
        return $value === null ? 'NULL' : (string) $value;
    }

    /**
     * budget_allocation.parent_id's value as a maintained LEGACY DISPLAY MIRROR of the FIRST (lowest
     * sort_order) block's own parent_allocation_id — RFA/LAA only; CBA/CFA never have one. See migration
     * 53: nothing that moves money may read this column — the authoritative per-draw parent is each
     * block's own parent_allocation_id (validateReferences(), process()). Called from create()/update()
     * right after blocks are resolved and validated, so create and update can never derive it differently.
     */
    private function firstParentIdOf(array $blocks, string $allocationType): ?int
    {
        $allocationType = strtoupper(trim($allocationType));
        if ($allocationType !== 'RFA' && $allocationType !== 'LAA') {
            return null;
        }
        $parentId = ($blocks[0] ?? null)['parent_allocation_id'] ?? null;

        return $parentId !== null ? (int) $parentId : null;
    }

    /** SQL literal (::jsonb) for a block's line_transaction. */
    private function blockLineTransactionLiteral(mixed $value): string
    {
        return $value === null ? 'NULL'
            : App\QuotedValue(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), DataType::STRING, 'DB').'::jsonb';
    }

    /** create(): every resolved block is brand new — one INSERT per block, in the order given (sort_order). */
    private function insertProjectBlocks(int $allocationId, array $blocks): void
    {
        foreach ($blocks as $i => $block) {
            App\Execute(
                "INSERT INTO {$this->tableAllocationProject} (allocation_id, sort_order, program_code, sub_program_code, project_code, line_transaction, parent_allocation_id, is_direct_draw)
                 VALUES ({$allocationId}, {$i}, "
                    .$this->blockStringLiteral($block['program_code']).', '
                    .$this->blockStringLiteral($block['sub_program_code']).', '
                    .$this->blockStringLiteral($block['project_code']).', '
                    .$this->blockLineTransactionLiteral($block['line_transaction']).', '
                    .$this->blockIntLiteral($block['parent_allocation_id'] ?? null).', '
                    .(!empty($block['is_direct_draw']) ? 'TRUE' : 'FALSE').')',
                'DB'
            );
        }
    }

    /**
     * update(): a block carrying a budget_allocation_project_id that still belongs to this allocation is updated
     * IN PLACE (never dropped and recreated — fims.budget_line_item_earmark rows reference a block's id, and that
     * FK is ON DELETE CASCADE); a block with no id (or one that doesn't match) is a new block, inserted. Any
     * existing block not present among $blocks is SOFT-deleted (deleted_at), never hard-deleted, for the same
     * earmark-safety reason — see the table's own SQL file.
     */
    private function replaceProjectBlocks(int $allocationId, array $blocks): void
    {
        $existingIds = array_map('intval', array_column(
            App\ExecuteRows(
                "SELECT budget_allocation_project_id FROM {$this->tableAllocationProject}
                 WHERE allocation_id = {$allocationId} AND deleted_at IS NULL",
                'DB'
            ) ?: [],
            'budget_allocation_project_id'
        ));
        $keptIds = [];

        foreach ($blocks as $i => $block) {
            $programLit = $this->blockStringLiteral($block['program_code']);
            $subLit = $this->blockStringLiteral($block['sub_program_code']);
            $projectLit = $this->blockStringLiteral($block['project_code']);
            $ltLit = $this->blockLineTransactionLiteral($block['line_transaction']);
            $parentLit = $this->blockIntLiteral($block['parent_allocation_id'] ?? null);
            $directLit = !empty($block['is_direct_draw']) ? 'TRUE' : 'FALSE';

            $blockId = $block['budget_allocation_project_id'] ?? null;
            if ($blockId !== null && in_array((int) $blockId, $existingIds, true)) {
                $blockId = (int) $blockId;
                $keptIds[] = $blockId;
                App\Execute(
                    "UPDATE {$this->tableAllocationProject}
                     SET sort_order = {$i}, program_code = {$programLit}, sub_program_code = {$subLit},
                         project_code = {$projectLit}, line_transaction = {$ltLit}, parent_allocation_id = {$parentLit},
                         is_direct_draw = {$directLit}, updated_at = CURRENT_TIMESTAMP
                     WHERE budget_allocation_project_id = {$blockId} AND allocation_id = {$allocationId}",
                    'DB'
                );
            } else {
                App\Execute(
                    "INSERT INTO {$this->tableAllocationProject} (allocation_id, sort_order, program_code, sub_program_code, project_code, line_transaction, parent_allocation_id, is_direct_draw)
                     VALUES ({$allocationId}, {$i}, {$programLit}, {$subLit}, {$projectLit}, {$ltLit}, {$parentLit}, {$directLit})",
                    'DB'
                );
            }
        }

        $removedIds = array_diff($existingIds, $keptIds);
        if ($removedIds) {
            App\Execute(
                "UPDATE {$this->tableAllocationProject} SET deleted_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                 WHERE budget_allocation_project_id IN (".implode(', ', $removedIds).')',
                'DB'
            );
        }
    }

    /** @return array{0: ?string, 1: bool, 2: ?string} [program_code, created?, error] — an existing program with that name (any case) is reused */
    private function findOrCreateProgram(string $name, ?int $userId): array
    {
        $row = App\ExecuteRow(
            "SELECT program_code FROM {$this->tableProgram} WHERE LOWER(program_name) = LOWER(".App\QuotedValue($name, DataType::STRING, 'DB').') ORDER BY program_code LIMIT 1',
            'DB'
        );
        if ($row) {
            return [(string) $row['program_code'], false, null];
        }

        $result = (new ProgramService())->create(['program_name' => $name], $userId);
        if (!($result['success'] ?? false)) {
            return [null, false, "Could not create the program \"{$name}\": ".($result['message'] ?? 'unknown error')];
        }

        return [(string) $result['data']['program_code'], true, null];
    }

    /** @return array{0: ?string, 1: bool, 2: ?string} [sub_program_code, created?, error] — reused when this program already has one with that name */
    private function findOrCreateSubProgram(string $name, string $programCode): array
    {
        $row = App\ExecuteRow(
            "SELECT sub_program_code FROM {$this->tableSubProgram} WHERE program_code = ".App\QuotedValue($programCode, DataType::STRING, 'DB')
            .' AND LOWER(sub_program_name) = LOWER('.App\QuotedValue($name, DataType::STRING, 'DB').') ORDER BY sub_program_code LIMIT 1',
            'DB'
        );
        if ($row) {
            return [(string) $row['sub_program_code'], false, null];
        }

        try {
            $next = GlobalService::nextSubProgramNumber($programCode);
            $code = GlobalService::formatSubProgramCode($next['prefix'], $next['next']);
        } catch (\InvalidArgumentException $e) {
            return [null, false, "Could not create the sub-program \"{$name}\": ".$e->getMessage()];
        }

        $result = (new SubProgramService())->create(['sub_program_code' => $code, 'sub_program_name' => $name, 'program_code' => $programCode]);
        if (!($result['success'] ?? false)) {
            return [null, false, "Could not create the sub-program \"{$name}\": ".($result['message'] ?? 'unknown error')];
        }

        return [$code, true, null];
    }

    /**
     * @return array{0: ?string, 1: bool, 2: ?string} [project_code, created?, error] — reused when the same program AND
     *                                                sub-program (or, with no sub-program, a project that has none) already has one with that name
     */
    private function findOrCreateProject(string $name, string $programCode, ?string $subProgramCode, ?int $fiscalYr): array
    {
        $subCondition = $subProgramCode === null
            ? 'sub_program_code IS NULL'
            : 'sub_program_code = '.App\QuotedValue($subProgramCode, DataType::STRING, 'DB');
        $row = App\ExecuteRow(
            "SELECT project_code FROM {$this->tableProject} WHERE program_code = ".App\QuotedValue($programCode, DataType::STRING, 'DB')
            ." AND {$subCondition} AND LOWER(project_name) = LOWER(".App\QuotedValue($name, DataType::STRING, 'DB').') ORDER BY project_code LIMIT 1',
            'DB'
        );
        if ($row) {
            return [(string) $row['project_code'], false, null];
        }

        $result = (new ProjectService())->create([
            'project_name' => $name,
            'program_code' => $programCode,
            'sub_program_code' => $subProgramCode ?? '',
            'fiscal_yr' => $fiscalYr,
        ]);
        if (!($result['success'] ?? false)) {
            return [null, false, "Could not create the project \"{$name}\": ".($result['message'] ?? 'unknown error')];
        }

        return [(string) $result['project_code'], true, null];
    }

    /**
     * Turns the request body into typed PHP values, one per writable column that
     * is present in the body ('' / null → null). Unknown keys are ignored, which
     * also keeps user_id / created_at / deleted_at / allocation_id out of reach.
     *
     * @return array{0: array<string, mixed>, 1: ?string} [values, error]
     */
    private function normalize(array $body): array
    {
        $clean = [];

        foreach (self::STRING_FIELDS as $field => $max) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            if ($body[$field] !== null && !is_scalar($body[$field])) {
                return [[], "{$field} must be a plain value."];
            }
            $v = trim((string) ($body[$field] ?? ''));
            if (mb_strlen($v) > $max) {
                return [[], "{$field} must be {$max} characters or fewer."];
            }
            $clean[$field] = $v === '' ? null : $v;
        }

        if (array_key_exists('description', $body)) {
            if ($body['description'] !== null && !is_scalar($body['description'])) {
                return [[], 'description must be plain text.'];
            }
            $v = trim((string) ($body['description'] ?? ''));
            $clean['description'] = $v === '' ? null : $v;
        }

        foreach (self::INT_FIELDS as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            if ($body[$field] !== null && !is_scalar($body[$field])) {
                return [[], "{$field} must be a whole number."];
            }
            $v = trim((string) ($body[$field] ?? ''));
            if ($v === '') {
                $clean[$field] = null;
            } elseif (!preg_match('/^\d+$/', $v) || (int) $v > 2147483647) {
                return [[], "{$field} must be a whole number."];
            } else {
                $clean[$field] = (int) $v;
            }
        }

        foreach (self::AMOUNT_FIELDS as $field) {
            if (!array_key_exists($field, $body)) {
                continue;
            }
            if ($body[$field] !== null && !is_scalar($body[$field])) {
                return [[], "{$field} must be a number."];
            }
            $v = str_replace(',', '', trim((string) ($body[$field] ?? '')));
            if ($v === '') {
                $clean[$field] = null;
            } elseif (!is_numeric($v) || (float) $v < 0 || (float) $v > self::MAX_AMOUNT) {
                return [[], "{$field} must be a number from 0 to 9,999,999,999,999.99."];
            } else {
                $clean[$field] = (float) $v;
            }
        }

        // Vendor / Payee are mutually exclusive: picking a real Vendor clears any typed Payee and vice versa
        // (see validateReferences() for the "one of the two" requirement). Only enforced when the body actually
        // touches one of them — an update that sends neither leaves both columns alone.
        if (array_key_exists('vendor_id', $clean) && $clean['vendor_id'] !== null) {
            $clean['payee_name'] = null;
        } elseif (array_key_exists('payee_name', $clean) && $clean['payee_name'] !== null) {
            $clean['vendor_id'] = null;
        }

        if (array_key_exists('multiple_node_id', $body)) {
            $v = trim((string) ($body['multiple_node_id'] ?? ''));
            if ($v === '') {
                $clean['multiple_node_id'] = null;
            } elseif (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v)) {
                return [[], 'multiple_node_id must be a UUID.'];
            } else {
                $clean['multiple_node_id'] = strtolower($v);
            }
        }

        // requirements_checklist: the CBA issuance checklist (CBA only — see "02 - alter_table/84"), keyed by
        // requirement id, e.g. {"1": {"original": false, "photocopy": true}, ...}. Sent as a JSON string by the
        // form (same shape as a project block's line_transaction, see blockLineTransactionLiteral()); accepted as
        // an array too for callers that already decoded it. Not validated item-by-item — the form owns that shape.
        if (array_key_exists('requirements_checklist', $body)) {
            $v = $body['requirements_checklist'];
            if (is_string($v)) {
                $v = trim($v) === '' ? null : json_decode($v, true);
            }
            if ($v !== null && !is_array($v)) {
                return [[], 'requirements_checklist must be a JSON object.'];
            }
            $clean['requirements_checklist'] = $v;
        }

        // is_fully_utilized: CBA only, FMD/superadmin only, one-way — all enforced in update() itself (needs
        // $check['data']/$userId, not available here); this just coerces whatever was sent to a real boolean.
        if (array_key_exists('is_fully_utilized', $body)) {
            $clean['is_fully_utilized'] = self::isTrue($body['is_fully_utilized']);
        }

        return [$clean, null];
    }

    /** SQL literal for one normalized value. Everything user-supplied goes through QuotedValue or a strict cast. */
    private function literal(string $field, mixed $value): string
    {
        if ($field === 'is_fully_utilized') {
            return $value ? 'TRUE' : 'FALSE';
        }
        if ($value === null) {
            return 'NULL';
        }
        if (isset(self::STRING_FIELDS[$field]) || $field === 'description' || $field === self::REQUESTING_RC_FIELD) {
            return App\QuotedValue((string) $value, DataType::STRING, 'DB');
        }
        if (in_array($field, self::INT_FIELDS, true)) {
            return (string) (int) $value;
        }
        if (in_array($field, self::AMOUNT_FIELDS, true)) {
            return number_format((float) $value, 2, '.', '');
        }
        if ($field === 'multiple_node_id') {
            return App\QuotedValue((string) $value, DataType::STRING, 'DB').'::uuid';
        }
        if ($field === 'requirements_checklist') {
            return App\QuotedValue(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), DataType::STRING, 'DB').'::jsonb';
        }

        throw new \LogicException("No SQL literal rule for field '{$field}'.");
    }

    private function exists(string $table, string $column, int|string $value, string $extraWhere = ''): bool
    {
        $lit = is_int($value) ? (string) $value : App\QuotedValue($value, DataType::STRING, 'DB');

        return (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$table} WHERE {$column} = {$lit}{$extraWhere}", 'DB') > 0;
    }

    /**
     * Friendly errors for bad references (the FKs would reject them too, but with
     * an opaque DB message). $current / $id are set on update: the parent may not
     * be the row itself or one of its descendants. $blocks is the record's
     * EFFECTIVE set of project blocks — resolved ones from resolveProjectBlocks()
     * when the body touched `projects`, otherwise the stored blocks (fetchById()'s
     * `projects`) — each checked for its own Program → Sub-Program → Project chain.
     *
     * @param array<int,array<string,mixed>> $blocks
     *
     * @return ?string error message, or null when everything checks out
     */
    private function validateReferences(array $clean, array $blocks, ?array $current = null, ?int $id = null): ?string
    {
        $checks = [
            ['fiscal_year',               $this->tableFiscalYear, 'fiscal_yr',     '',                                             'Fiscal year'],
            ['vendor_id',                 $this->tableVendor,     'vendor_id',     '',                                             'Vendor'],
            ['status_id',                 $this->tableStatus,     'id',            " AND status_for = '".self::STATUS_FOR."'", 'Status'],
            [self::REQUESTING_RC_FIELD,   $this->tableRc,         'rc_id',         '',                                             'Requesting RC'],
            ['requesting_district_id',    $this->tableDepartment, 'department_id', '',                                             'Requesting district'],
        ];
        foreach ($checks as [$field, $table, $column, $extra, $label]) {
            $value = $clean[$field] ?? null;
            if ($value !== null && !$this->exists($table, $column, $value, $extra)) {
                return "{$label} '{$value}' does not exist.";
            }
        }

        // ── Parent CBA(s) ─────────────────────────────────────────────────────
        // The parent now lives PER BLOCK (fims.budget_allocation_project.parent_allocation_id) — an RFA/LAA
        // can draw from several different CBAs at once, one per block; budget_allocation.parent_id is only
        // a maintained legacy display mirror of the first one (see firstParentIdOf(), migration 53) and is
        // never itself validated or read here. A top-level body `parent_id` is simply ignored/overwritten
        // by create()/update() — the authoritative input is each block's own parent_allocation_id.
        $effective = static fn (string $f) => array_key_exists($f, $clean) ? $clean[$f] : ($current[$f] ?? null);
        $effectiveType = strtoupper(trim((string) ($effective('allocation_type') ?? '')));
        $isRfaOrLaa = $effectiveType === 'RFA' || $effectiveType === 'LAA';

        if (!$blocks) {
            return 'At least one project is required.';
        }

        // ── Reference LAA (a regional cash advance RFA) ──────────────────────────
        // ref_id (migration 112) names the release LAA whose cash the region is spending. Only an RFA may carry one; it spends cash the release already
        // obligated, so it has no SARO, only Direct COE blocks (nothing to draw from a Parent CBA), and its total must fit what is left on that LAA —
        // CashAdvanceService::checkRegionalReference() is the rule (Approved authority, confirmed receipt, same region, enough left).
        $refId = $effective('ref_id');
        if ($refId !== null) {
            if ($effectiveType !== 'RFA') {
                return 'A reference LAA can only be set on an RFA.';
            }
            if ($effective('fund_tracking_id') !== null) {
                return 'An RFA raised against a cash advance is not charged to a SARO.';
            }
            if (array_filter($blocks, static fn (array $b) => empty($b['is_direct_draw']))) {
                return 'An RFA raised against a cash advance can only have Direct COE account blocks.';
            }
            $refLineService = new BudgetLineItemService();
            $refTotal = 0.0;
            foreach ($blocks as $b) {
                foreach ($refLineService->parseLineTransaction($b['line_transaction'] ?? null) as $l) {
                    $refTotal += $l['requested_amount'];
                }
            }
            if ($err = (new CashAdvanceService())->checkRegionalReference((int) $refId, (string) ($effective(self::REQUESTING_RC_FIELD) ?? ''), round($refTotal, 2), $id)) {
                return $err;
            }
        }

        // ── Vendor / Payee ────────────────────────────────────────────────────
        // Required for every allocation type except CBA (the form hides Vendor Details for CBA entirely) —
        // UNLESS this is an RFA/LAA whose every block is a Direct COE draw (is_direct_draw: no Parent CBA, no
        // Project), which has no procurement behind it to name a vendor for. Either a real Vendor (vendor_id)
        // or a typed Payee (payee_name, kept as-is when the typed name matched no fims.vendors row) satisfies
        // this. Mirrors the client's cbaApplyVendorRequirement() (budget-allocation-form.php) so a request
        // built by calling the API directly (bypassing the form's own `required` attribute) can't skip
        // Vendor/Payee where the UI wouldn't have let it.
        if ($effectiveType !== 'CBA') {
            $allBlocksDirect = $isRfaOrLaa && !array_filter($blocks, static fn (array $b) => empty($b['is_direct_draw']));
            if (!$allBlocksDirect && $effective('vendor_id') === null && $effective('payee_name') === null) {
                return 'Vendor or Payee is required.';
            }
        }

        // ── SARO ──────────────────────────────────────────────────────────────
        // fund_tracking_id now serves TWO independent purposes, never both at once since a record is only ever one type:
        //   - RFA (the ORIGINAL use, untouched): the SARO the RFA's own form auto-resolves and shows (the SARO section),
        //     charged to the ledger on final approval (syncSaroLedger()), printed in the RFA's Funding Source, and what
        //     Status of Funds / Fund Utilization list the RFA under.
        //   - CBA (NEW): the SARO the CBA form silently checks the amount against (BudgetAllocationService::saroShortfall()),
        //     which also requires one to actually be tagged before a CBA can be saved or approved — this here only
        //     validates a value that IS sent, it has to be a live SARO. Never charged to the ledger, never printed,
        //     never counted by either report.
        // Only a value being SET is checked — the request's own type may change in the same PATCH, so the type it ends
        // up as is what counts. A SARO deleted since it was picked does not block an unrelated edit: only a change of
        // SARO is checked (an update that leaves it alone sends none).
        $saroId = $clean['fund_tracking_id'] ?? null;
        $isRfaOrCba = $effectiveType === 'RFA' || $effectiveType === 'CBA';
        if ($saroId !== null) {
            if (!$isRfaOrCba) {
                return 'A SARO can only be charged to an RFA or a CBA.';
            }
            if (!$this->isLiveSaro((int) $saroId)) {
                return "SARO '{$saroId}' does not exist.";
            }
        } elseif (array_key_exists('fund_tracking_id', $clean) === false && !$isRfaOrCba && !empty($current['fund_tracking_id'])) {
            // the type is being changed away from RFA/CBA while the SARO is left in place
            return 'A SARO can only be charged to an RFA or a CBA — take the SARO off before changing the type.';
        }

        // One pass to collect/validate every distinct parent CBA referenced across this record's blocks,
        // batched into a couple of queries rather than one per block.
        //   - CBA / CFA never draw from a parent: a parent_allocation_id on one of their blocks is rejected.
        //     A direct draw (is_direct_draw) is RFA/LAA-only for the same reason — CBA/CFA already draw
        //     directly against a COB with no parent, so the flag would be meaningless for them.
        //   - RFA / LAA requires EITHER a parent on every block, OR that block to be a direct draw (COE,
        //     no Project — see the loop below), even on a Draft save (not just at Approval) — a block can
        //     never be saved half-configured.
        //   - The same parent CBA may not be selected on two blocks of the same record (each parent funds
        //     exactly one block — ambiguous otherwise).
        //   - Each parent must exist, be a CBA, be Approved, and not be this row itself. Cycles are
        //     structurally impossible once a CBA can never itself have a parent — a strictly stronger
        //     guarantee than the old hop-limited parent_id chain walk this replaces, so no walk is needed.
        $parentIds = [];
        foreach ($blocks as $i => $block) {
            $n = $i + 1;
            $blockParentId = $block['parent_allocation_id'] ?? null;
            $isDirect = !empty($block['is_direct_draw']);

            if (!$isRfaOrLaa) {
                if ($blockParentId !== null) {
                    return "Project block {$n}: a {$effectiveType} does not draw from a parent CBA.";
                }
                if ($isDirect) {
                    return "Project block {$n}: a {$effectiveType} cannot be a direct COE draw — that's an RFA/LAA concept.";
                }
                continue;
            }

            if ($isDirect) {
                if ($blockParentId !== null) {
                    return "Project block {$n}: a direct COE draw cannot also have a Parent CBA.";
                }
                continue;
            }

            if ($blockParentId === null) {
                return "Project block {$n}: a Parent CBA is required.";
            }
            if (isset($parentIds[$blockParentId])) {
                return "Project block {$n}: parent CBA #{$blockParentId} is already selected on another project block — each parent CBA funds one block.";
            }
            $parentIds[$blockParentId] = true;
        }

        $parentProjectCodesByParent = [];
        if ($parentIds) {
            $parentIdList = array_map('intval', array_keys($parentIds));
            $approvedStatusId = $this->getStatusIdByName(self::STATUS_APPROVED);
            $parentById = [];
            foreach (App\ExecuteRows(
                "SELECT allocation_id, allocation_type, status_id, is_fully_utilized FROM {$this->table}
                 WHERE allocation_id IN (".implode(', ', $parentIdList).') AND deleted_at IS NULL',
                'DB'
            ) ?: [] as $pr) {
                $parentById[(int) $pr['allocation_id']] = $pr;
            }
            foreach ($parentIdList as $pid) {
                if ($id !== null && $pid === $id) {
                    return "Parent CBA #{$pid}: a memo request cannot be its own parent.";
                }
                $pr = $parentById[$pid] ?? null;
                if (!$pr) {
                    return "Parent CBA #{$pid} does not exist.";
                }
                if (strtoupper(trim((string) $pr['allocation_type'])) !== 'CBA') {
                    return "Parent CBA #{$pid} is not a CBA.";
                }
                if ($approvedStatusId === null || (int) $pr['status_id'] !== $approvedStatusId) {
                    return "Parent CBA #{$pid} is not Approved.";
                }
                // Marking a CBA Fully Utilized already releases its own unused earmark remainder (see
                // BudgetLineItemService::releaseUnusedCbaRemainder(), called from update()) — the
                // with_balance filter (fetchAlls()) that drives the Parent CBA picker already excludes it
                // as a side effect of that release, but a direct API call could still name it, so this
                // gives a clearer refusal than whatever convertEarmarkForRfaApproval() would say once it
                // finds no earmark left to draw from.
                if (self::isTrue($pr['is_fully_utilized'] ?? false)) {
                    return "Parent CBA #{$pid} has been marked Fully Utilized — it has nothing left to draw from.";
                }
            }

            // RFA / LAA: every project block must be one the parent CBA itself has a block for — the
            // parent-earmark lookup (convertEarmarkForRfaApproval() / validateRfaAmounts()) matches by
            // project_code, so a project that isn't one of the parent's own blocks could otherwise never
            // resolve an earmark at all.
            foreach (App\ExecuteRows(
                "SELECT allocation_id, project_code FROM {$this->tableAllocationProject}
                 WHERE allocation_id IN (".implode(', ', $parentIdList).') AND deleted_at IS NULL',
                'DB'
            ) ?: [] as $cr) {
                $parentProjectCodesByParent[(int) $cr['allocation_id']][] = $cr['project_code'];
            }
        }

        // ── Edit-lock: a block that already has money earmarked against it (its Approved RFA/LAA already
        // drew, or it is a CBA/CFA block already reserved) can no longer change its parent, project, or
        // line items — those are exactly what that earmark is keyed to. Only meaningful on update(), for
        // an EXISTING block (one carrying its own budget_allocation_project_id) whose parent/project/lines
        // actually changed from what is currently stored.
        if ($id !== null && $current !== null) {
            $oldBlocksById = [];
            foreach (($current['projects'] ?? []) as $ob) {
                if (isset($ob['budget_allocation_project_id'])) {
                    $oldBlocksById[(int) $ob['budget_allocation_project_id']] = $ob;
                }
            }
            foreach ($blocks as $i => $block) {
                $blockId = $block['budget_allocation_project_id'] ?? null;
                if ($blockId === null || !isset($oldBlocksById[(int) $blockId])) {
                    continue; // a brand-new block — nothing to protect yet
                }
                $old = $oldBlocksById[(int) $blockId];
                $changed = (($block['parent_allocation_id'] ?? null) !== ($old['parent_allocation_id'] ?? null))
                    || (($block['project_code'] ?? null) !== ($old['project_code'] ?? null))
                    || (!empty($block['is_direct_draw']) !== !empty($old['is_direct_draw']))
                    || (json_encode($block['line_transaction'] ?? null) !== json_encode($old['line_transaction'] ?? null));
                if (!$changed) {
                    continue;
                }
                $hasEarmark = (int) App\ExecuteScalar(
                    'SELECT COUNT(*) FROM fims.budget_line_item_earmark
                     WHERE budget_allocation_project_id = '.(int) $blockId." AND status IN ('active', 'converted')",
                    'DB'
                ) > 0;
                if ($hasEarmark) {
                    $n = $i + 1;

                    return "Project block {$n}: this block already has money earmarked against it — its Parent CBA, Project, or line items can no longer be changed.";
                }
            }
        }

        $lineItemService = new BudgetLineItemService();
        foreach ($blocks as $i => $block) {
            $n = $i + 1;

            // ── Every project block needs at least one real account code (COB) ───────────────
            // A block with no line_transaction at all, or one whose entries are all blank (no
            // budget_line_item_id, or a zero/blank requested_amount — parseLineTransaction()'s own
            // filter), is not a usable allocation — it would save, then sail through to Approved with
            // nothing actually earmarked. Checked here, before the type-specific checks below, so every
            // allocation type (CBA/CFA and RFA/LAA alike) is held to the same minimum.
            if (!$lineItemService->parseLineTransaction($block['line_transaction'] ?? null)) {
                return "Project block {$n}: at least one account code (COB) with a Requested Amount is required.";
            }

            // ── Direct COE draw (RFA/LAA only, already confirmed above): no Program/Sub-Program/Project at
            // all — just its own COB line(s), each required to be a COE account, within its own general
            // available balance (not a parent's earmark — there is none). Skips the Program/Project
            // belong-together checks below entirely; they don't apply to a block with no Project.
            if (!empty($block['is_direct_draw'])) {
                if (($block['program_code'] ?? null) !== null || ($block['sub_program_code'] ?? null) !== null || ($block['project_code'] ?? null) !== null) {
                    return "Project block {$n}: a direct COE draw cannot also carry a Program, Sub-Program, or Project.";
                }
                $lt = $block['line_transaction'] ?? null;
                $nonCoe = $lineItemService->nonCoeLineItemIds($lt);
                if ($nonCoe) {
                    return "Project block {$n}: budget line item #{$nonCoe[0]} is not a COE account — a direct draw is only for COE allocations.";
                }
                // A regional cash advance RFA is not held to the COB's available balance — the release already obligated that money; its own limit is the
                // reference LAA's balance, checked above.
                if ($effective('ref_id') === null) {
                    $check = $lineItemService->validateDirectDrawAmounts($lt);
                    if (!$check['success']) {
                        return "Project block {$n}: ".$check['message'];
                    }
                }
                continue;
            }

            $program = $block['program_code'] ?? null;
            $sub = $block['sub_program_code'] ?? null;
            $project = $block['project_code'] ?? null;

            // ── Program → Sub-Program → Project must belong together ─────────
            if ($program !== null && !$this->exists($this->tableProgram, 'program_code', $program)) {
                return "Project block {$n}: program '{$program}' does not exist.";
            }
            if ($sub !== null) {
                $row = App\ExecuteRow(
                    "SELECT program_code FROM {$this->tableSubProgram} WHERE sub_program_code = ".App\QuotedValue($sub, DataType::STRING, 'DB'),
                    'DB'
                );
                if (!$row) {
                    return "Project block {$n}: sub-program '{$sub}' does not exist.";
                }
                if ($program === null) {
                    return "Project block {$n}: select a program for the sub-program.";
                }
                if ($row['program_code'] !== $program) {
                    return "Project block {$n}: sub-program '{$sub}' does not belong to program '{$program}'.";
                }
            }
            if ($project === null) {
                return "Project block {$n}: a project is required.";
            }
            $row = App\ExecuteRow(
                "SELECT program_code, sub_program_code FROM {$this->tableProject} WHERE project_code = ".App\QuotedValue($project, DataType::STRING, 'DB'),
                'DB'
            );
            if (!$row) {
                return "Project block {$n}: project '{$project}' does not exist.";
            }
            if ($program === null) {
                return "Project block {$n}: select a program for the project.";
            }
            if ($row['program_code'] !== $program) {
                return "Project block {$n}: project '{$project}' does not belong to program '{$program}'.";
            }
            if ($sub !== null && ($row['sub_program_code'] ?? null) !== null && $row['sub_program_code'] !== $sub) {
                return "Project block {$n}: project '{$project}' belongs to sub-program '{$row['sub_program_code']}', not '{$sub}'.";
            }

            if ($isRfaOrLaa) {
                $blockParentId = (int) ($block['parent_allocation_id'] ?? 0);
                if (!in_array($project, $parentProjectCodesByParent[$blockParentId] ?? [], true)) {
                    return "Project block {$n}: project '{$project}' is not one of parent CBA #{$blockParentId}'s project blocks.";
                }

                // This block's Requested Amount per COB must not exceed what its OWN parent CBA still has
                // actively earmarked there — the same ceiling convertEarmarkForRfaApproval() enforces at
                // Approval time, checked here too (create and update) so a request isn't accepted only to
                // be rejected later purely over an amount that was already wrong when it was submitted.
                // (line_transaction is already known non-empty — the universal account-code check above.)
                $check = $lineItemService->validateRfaAmounts($blockParentId, (string) $project, $block['line_transaction']);
                if (!$check['success']) {
                    return "Project block {$n}: ".$check['message'];
                }
            }
        }

        return null;
    }
}
