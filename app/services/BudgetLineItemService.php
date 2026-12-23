<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * One line item = one chart-of-accounts allocation under a Project "line
 * item" (fims.budget_req_project), which itself belongs to a budget_req
 * header. Used both to add individual line items and to edit/delete one
 * in isolation.
 */
class BudgetLineItemService
{
    // Source of Fund — a fixed short list, plain text (no lookup table; see migration
    // "65 - budget_line_items_add_source_of_fund.sql"), same convention this codebase already uses
    // for fund-source-like fields with no admin-managed list (fims.disbursement_vouchers.fund_source,
    // fims.bank_accounts.fund_source). Required on the Budget Request form's regular (non-COE) flow
    // (see BudgetReqService::validateLineItem()).
    public const SOURCE_OF_FUND_OPTIONS = ['BEGINNING BALANCE', 'NEW FUNDS', 'ACCOUNTS PAYABLE'];

    private string $table = 'fims.budget_line_items';
    private string $tableBudgetReq = 'fims.budget_req';
    private string $tableBudgetReqProject = 'fims.budget_req_project';
    private string $tableChartOfAccounts = 'fims.chart_of_accounts';
    private string $tableProject = 'fims.project';
    private string $tableTypeOfFund = 'fims.type_of_fund';
    private string $tableComponentType = 'fims.component_type';
    private string $tableSubComponentType = 'fims.sub_component_type';
    private string $tableProgramSource = 'fims.program_source';
    private string $tableBudgetReqProgram = 'fims.budget_req_program';
    private string $tableStatus = 'fims.settings_status';
    private string $tableEarmark = 'fims.budget_line_item_earmark';
    private string $tableBudgetAllocation = 'fims.budget_allocation';
    private string $tableAllocationProject = 'fims.budget_allocation_project';
    private string $tableRc = 'fims.responsibility_code';

    public function fetchAlls(?int $page = null, int $limit = 10, string $fiscalYr = ''): array
    {
        try {
            $where = ['1=1'];
            if ($fiscalYr !== '') {
                $where[] = 'br.fiscal_yr = '.(int) $fiscalYr;
            }
            $whereSql = implode(' AND ', $where);

            $joinSql = "SELECT li.*, br.fiscal_yr,
                               brp.project_code, pj.project_name,
                               coa.account_code, coa.account_title,
                               st.name AS status_name, st.color AS status_color
                        FROM {$this->table} li
                        JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                        LEFT JOIN {$this->tableBudgetReqProject} brp ON brp.budget_req_project_id = li.budget_req_project_id
                        LEFT JOIN {$this->tableProject} pj ON pj.project_code = brp.project_code
                        LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
                        LEFT JOIN fims.settings_status st ON st.id = br.status_id
                        WHERE {$whereSql}";

            if ($page === null) {
                $data = App\ExecuteRows($joinSql.' ORDER BY br.fiscal_yr DESC, li.budget_line_item_id DESC', 'DB');

                return ['success' => true, 'data' => $data ?: []];
            }

            $offset = ($page - 1) * $limit;

            $countSql = "SELECT COUNT(*) FROM {$this->table} li
                         JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                         WHERE {$whereSql}";
            $total = (int) App\ExecuteScalar($countSql, 'DB');
            $data = App\ExecuteRows($joinSql." ORDER BY br.fiscal_yr DESC, li.budget_line_item_id DESC LIMIT {$limit} OFFSET {$offset}", 'DB');

            $sumSql = "SELECT COALESCE(SUM(li.proposed_amount), 0) FROM {$this->table} li
                       JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                       WHERE {$whereSql}";
            $totalAmount = (float) App\ExecuteScalar($sumSql, 'DB');

            return [
                'success' => true,
                'data' => $data ?: [],
                'total_amount' => $totalAmount,
                'pagination' => [
                    'total' => $total,
                    'per_page' => $limit,
                    'current_page' => $page,
                    'last_page' => (int) ceil($total / $limit),
                ],
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), DataType::STRING, 'DB');
    }

    /**
     * Line items of APPROVED budget requests — the Memo Request form's COB list, ordered by Account Code. Every row
     * carries its Type of Fund, Account Code and source_of_fund. An ACCOUNTS PAYABLE-sourced line never comes back
     * at all — see approvedConditions()'s own doc comment. Each optional filter narrows the list to what is attached to that Program /
     * Sub-Program / Project (and, with $typeOfFundId, to line items of that Type of Fund): a line item hangs off
     * budget_line_items -> budget_req_project (project_code) -> budget_req_program (program_code, sub_program_code).
     * Only a budget_req whose status is 'Approved' (fims.settings_status, status_for = 'budget_req') qualifies.
     * Line items of an older request that never got its program block (budget_req_program_id IS NULL) have no
     * program to match, so they appear only while no program / sub-program is chosen.
     *
     * available_amount is the real derived ceiling (BudgetLineBalanceSql::availableExpr()) — the exact figure
     * lockAndGetAvailable() re-checks at approval time — NOT suggested_amount itself, which is now a stable,
     * never-depleted figure (see this class's Earmarks section header comment).
     *
     * revised_amount is that same line BEFORE anything is taken off it (BudgetLineBalanceSql::revisedExpr() =
     * suggested_amount + adjustment). It is what the Memo Request form shows as "COB Balance" next to the
     * CBA Issued drill-down (budget-allocation-form.php's baaShowEarmarksPanel()): COB Balance less what the
     * listed CBAs hold IS available_amount, so the two must come from different expressions — sending only
     * available_amount made the panel show the net figure twice and the deductions appear not to have happened.
     *
     * $rcId — see approvedConditions()'s own doc comment: scopes to the caller's own office (plus its
     * descendants), '' (an admin) leaves it system-wide.
     */
    public function fetchApproved(string $programCode = '', string $subProgramCode = '', string $projectCode = '', string $fiscalYr = '', string $typeOfFundId = '', string $rcId = ''): array
    {
        try {
            $where = $this->approvedConditions($programCode, $subProgramCode, $projectCode, $fiscalYr, $typeOfFundId, $rcId);

            // account_code/account_title: NULL for a CO line (brp.project_code IS NOT NULL — the same
            // "tied to a Project" rule BudgetReqCobReportService/BudgetReqService use to tell CO from
            // COE) — a CO line is always account 214, "Work-in-Process Inventory", an internal posting
            // detail the office never picks or sees; the Memo Request form's own Account Code box
            // (budget-allocation-form.php's cobApplyAccountCodeVisibility()) is hidden for exactly this
            // reason, and CO/COE detection there now reads project_code (always present for CO, never
            // for COE), not these two fields, precisely so they're free to come back empty. A COE line
            // keeps its real account_code/account_title — a genuine pick among several accounts.
            //
            // component_name/sub_component_name/program_source_name: shown read-only on a CO line's own row
            // in the Memo Request form (budget-allocation-form.php's cobSelect()) next to Available Amount —
            // all three are optional on budget-req-form.php's Project block, so any can legitimately come
            // back NULL.
            $sql = 'SELECT li.budget_line_item_id, li.budget_reference_number, br.fiscal_yr,
                           brpr.program_code, brpr.sub_program_code, brp.project_code, pj.project_name,
                           li.type_of_fund_id, tf.name AS type_of_fund, li.source_of_fund,
                           li.account_id,
                           CASE WHEN brp.project_code IS NOT NULL THEN NULL ELSE coa.account_code END AS account_code,
                           CASE WHEN brp.project_code IS NOT NULL THEN NULL ELSE coa.account_title END AS account_title,
                           li.proposed_amount, li.suggested_amount, li.adjustment, li.obligation,
                           '.BudgetLineBalanceSql::revisedExpr('li').' AS revised_amount,
                           '.BudgetLineBalanceSql::availableExpr('li', 'ear')." AS available_amount,
                           li.particulars, st.name AS status_name,
                           ct.name AS component_name, sct.name AS sub_component_name, ps.name AS program_source_name
                    FROM {$this->table} li
                    JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                    JOIN {$this->tableStatus} st ON st.id = br.status_id
                    LEFT JOIN {$this->tableBudgetReqProject} brp ON brp.budget_req_project_id = li.budget_req_project_id
                    LEFT JOIN {$this->tableBudgetReqProgram} brpr ON brpr.budget_req_program_id = brp.budget_req_program_id
                    LEFT JOIN {$this->tableProject} pj ON pj.project_code = brp.project_code
                    LEFT JOIN {$this->tableTypeOfFund} tf ON tf.type_of_fund_id = li.type_of_fund_id
                    LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
                    LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
                    LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
                    LEFT JOIN {$this->tableProgramSource} ps ON ps.program_source_id = li.program_source_id
                    LEFT JOIN (".BudgetLineBalanceSql::earmarkAggregateSql($this->tableEarmark, $this->tableBudgetAllocation).') ear
                           ON ear.budget_line_item_id = li.budget_line_item_id
                    WHERE '.implode(' AND ', $where).'
                    ORDER BY coa.account_code ASC NULLS LAST, li.budget_line_item_id ASC';

            return ['success' => true, 'data' => App\ExecuteRows($sql, 'DB') ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetLineItemService::fetchApproved '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load line items.'];
        }
    }

    /**
     * The SAME live fields fetchApproved() shows (Component / Sub-Component / Source of Fund / Program Source /
     * Available Amount — none of which are saved onto a budget_allocation's own line_transaction snapshot, only
     * ever looked up live), but by budget_line_item_id instead of "approved for this project" — for a line a
     * request ALREADY references (memo-process-readone.php's "Budget Details" card), regardless of whether the
     * line's own originating budget_req is still 'Approved' right now. Unknown/deleted ids are silently dropped,
     * not an error — the card just shows nothing for that line.
     *
     * @param array<int,int|string> $ids budget_line_item_id values
     */
    public function fetchByIds(array $ids): array
    {
        try {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if (!$ids) {
                return ['success' => true, 'data' => []];
            }
            $idList = implode(', ', $ids);

            $sql = 'SELECT li.budget_line_item_id, li.budget_reference_number,
                           li.type_of_fund_id, tf.name AS type_of_fund, li.source_of_fund,
                           li.account_id, coa.account_code, coa.account_title,
                           li.proposed_amount, li.suggested_amount, li.adjustment, li.obligation,
                           '.BudgetLineBalanceSql::revisedExpr('li').' AS revised_amount,
                           '.BudgetLineBalanceSql::availableExpr('li', 'ear')." AS available_amount,
                           ct.name AS component_name, sct.name AS sub_component_name, ps.name AS program_source_name
                    FROM {$this->table} li
                    LEFT JOIN {$this->tableTypeOfFund} tf ON tf.type_of_fund_id = li.type_of_fund_id
                    LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
                    LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
                    LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
                    LEFT JOIN {$this->tableProgramSource} ps ON ps.program_source_id = li.program_source_id
                    LEFT JOIN (".BudgetLineBalanceSql::earmarkAggregateSql($this->tableEarmark, $this->tableBudgetAllocation).") ear
                           ON ear.budget_line_item_id = li.budget_line_item_id
                    WHERE li.budget_line_item_id IN ({$idList})";

            return ['success' => true, 'data' => App\ExecuteRows($sql, 'DB') ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetLineItemService::fetchByIds '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load budget line items.'];
        }
    }

    /**
     * WHERE conditions of "an approved line item", narrowed by whichever of the filters are given. Shared by the COB
     * list and by the list of available types of fund, so the two always agree — and, since both are the only place
     * either a CBA or an RFA/LAA picks which budget_req lines it may draw against, this one method is what makes a
     * line "approved" for both.
     *
     * "Approved" is NOT one rule any more — CO and COE are no longer symmetric
     * (BudgetReqService::submitForReview()'s own doc comment): a CO line (li.budget_req_project_id IS NOT NULL —
     * the same "tied to a Project" test used elsewhere to tell CO from COE, e.g. fetchApproved()'s own
     * account_code/account_title CASE) is approved once the Budget Head approved the CO side (br.program_approved_at — CO has its own
     * status, program_status_id), so br.status_id (which belongs to COE alone) says nothing about it. A COE line
     * (budget_req_project_id IS NULL) keeps the original rule: br.status_id must read 'Approved' — it still goes
     * through the full Budget Officer -> Budget Head chain.
     *
     * An ACCOUNTS PAYABLE-sourced line (budget_line_items.source_of_fund) is excluded outright — a CBA may not be
     * issued against one, and neither the Memo Request form's COB list nor its Type of Fund dropdown (the two
     * callers of this method) is meant to offer one, for a CBA, RFA, or LAA alike.
     *
     * $rcId scopes to one office's own budget requests, PLUS every descendant office's (GlobalService::
     * getRcIdsInScope() — same "a parent sees its children's rows too" rule /budget_req/list's own
     * resolveBudgetReqRcFilter()+getRcIdsInScope() pair applies) — '' (an admin, or the caller resolved
     * no scope) leaves every office's approved line items on the table, same as before this existed.
     *
     * @return string[]
     */
    private function approvedConditions(string $programCode, string $subProgramCode, string $projectCode, string $fiscalYr, string $typeOfFundId = '', string $rcId = ''): array
    {
        $where = [
            "(
                (li.budget_req_project_id IS NOT NULL AND br.program_approved_at IS NOT NULL)
                OR (li.budget_req_project_id IS NULL AND st.status_for = 'budget_req' AND LOWER(st.name) = 'approved')
            )",
            "COALESCE(UPPER(li.source_of_fund), '') != 'ACCOUNTS PAYABLE'",
        ];
        if (trim($programCode) !== '') {
            $where[] = 'brpr.program_code = '.$this->str($programCode);
        }
        if (trim($subProgramCode) !== '') {
            $where[] = 'brpr.sub_program_code = '.$this->str($subProgramCode);
        }
        if (trim($projectCode) !== '') {
            $where[] = 'brp.project_code = '.$this->str($projectCode);
        }
        if (trim($fiscalYr) !== '') {
            $where[] = 'br.fiscal_yr = '.(int) $fiscalYr;
        }
        if (trim($typeOfFundId) !== '') {
            $where[] = 'li.type_of_fund_id = '.(int) $typeOfFundId;
        }
        if (trim($rcId) !== '') {
            $rcIds = GlobalService::getRcIdsInScope($rcId) ?: [$rcId];
            $quotedRcIds = implode(', ', array_map(fn ($id) => $this->str($id), $rcIds));
            $where[] = "br.rc_id IN ({$quotedRcIds})";
        }

        return $where;
    }

    /**
     * The types of fund that exist on approved line items — the options of the Memo Request form's Type of Fund
     * dropdown. Narrowed by the same Program / Sub-Program / Project / fiscal year filters as the COB list, but not by
     * type of fund itself (it is what is being chosen). A type of fund no approved line item uses is not offered, and
     * neither are line items with no type of fund.
     */
    public function fetchApprovedTypesOfFund(string $programCode = '', string $subProgramCode = '', string $projectCode = '', string $fiscalYr = '', string $rcId = ''): array
    {
        try {
            $where = $this->approvedConditions($programCode, $subProgramCode, $projectCode, $fiscalYr, '', $rcId);
            $where[] = 'tf.deleted_at IS NULL';

            $sql = "SELECT DISTINCT tf.type_of_fund_id, tf.name
                    FROM {$this->table} li
                    JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                    JOIN {$this->tableStatus} st ON st.id = br.status_id
                    JOIN {$this->tableTypeOfFund} tf ON tf.type_of_fund_id = li.type_of_fund_id
                    LEFT JOIN {$this->tableBudgetReqProject} brp ON brp.budget_req_project_id = li.budget_req_project_id
                    LEFT JOIN {$this->tableBudgetReqProgram} brpr ON brpr.budget_req_program_id = brp.budget_req_program_id
                    WHERE ".implode(' AND ', $where).'
                    ORDER BY tf.name ASC, tf.type_of_fund_id ASC';

            return ['success' => true, 'data' => App\ExecuteRows($sql, 'DB') ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetLineItemService::fetchApprovedTypesOfFund '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load types of fund.'];
        }
    }

    // -----------------------------------------------------------------------
    // Earmarks — fims.budget_line_item_earmark. One row per Approved budget_allocation (CBA / RFA / LAA /
    // CFA) line reserving an amount against a line item's balance. Created by createForApproval() (CBA/CFA)
    // or convertEarmarkForRfaApproval() (RFA/LAA) — both called from BudgetAllocationService::process() the
    // moment a request reaches Approved — and released/reversed by releaseForAllocation() — called from
    // BudgetAllocationService::delete(). Every method here runs INSIDE the caller's own open transaction
    // (BudgetAllocationService already wraps its status change in BEGIN/COMMIT); none of these open, commit
    // or roll one back themselves. See the table's own SQL file for the full column/lifecycle comment:
    // "_assets/sql/01 - fims/01 - table/26 - fims_budget_line_item_earmark.sql".
    //
    // THE MODEL (since migration "51 - budget_line_items_stable_suggested_amount.sql" — see
    // BudgetLineBalanceSql's class doc for the full formula): suggested_amount is Budget Processing's
    // approved figure and STAYS stable forever — no approval, deletion or revision ever moves it again.
    // A CBA/CFA's final approval only RESERVES (inserts an 'active' earmark row; createForApproval() does
    // NOT touch suggested_amount, obligation, or anything else on the line item — it still bumps
    // account_payable, which is intentionally out of scope for this model, see createForApproval()'s own
    // comment). An RFA/LAA's final approval draws down its parent CBA's earmark AND is the ONLY thing that
    // ever increases budget_line_items.obligation (convertEarmarkForRfaApproval()) — the real financial
    // commitment. What's still available to request against a line is computed on the fly
    // (BudgetLineBalanceSql::availableExpr() / lockAndGetAvailable() below), never stored. Deleting an
    // Approved CBA/CFA just releases its still-active earmark row(s) (releaseForAllocation()); deleting an
    // Approved RFA/LAA reverses its draw — obligation down, the parent CBA's earmark restored
    // (reverseConversions()).
    // -----------------------------------------------------------------------

    /**
     * Normalizes a decoded line_transaction value — an array of line objects, a single line object (an
     * associative array, not a list), or null/empty — into a flat list of
     * ['budget_line_item_id' => int, 'requested_amount' => float] pairs, one per entry that actually
     * names a line item with a positive requested amount. Mirrors
     * BudgetAllocationService::requestedTotalSql()'s tolerance for comma-formatted amount strings, so
     * the two always agree on what a line "is worth".
     */
    public function parseLineTransaction(mixed $lineTransaction): array
    {
        if (is_string($lineTransaction)) {
            $lineTransaction = json_decode($lineTransaction, true);
        }
        if (!is_array($lineTransaction) || $lineTransaction === []) {
            return [];
        }
        // A single line comes back as an associative array (string keys), not a list.
        $entries = array_is_list($lineTransaction) ? $lineTransaction : [$lineTransaction];

        $parsed = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $lineItemId = (int) ($entry['budget_line_item_id'] ?? 0);
            if ($lineItemId <= 0) {
                continue;
            }
            $amount = $this->parseAmount($entry['requested_amount'] ?? null);
            if ($amount <= 0) {
                continue;
            }
            $parsed[] = ['budget_line_item_id' => $lineItemId, 'requested_amount' => $amount];
        }

        return $parsed;
    }

    private function parseAmount(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            $clean = str_replace(',', '', trim($value));
            if (preg_match('/^-?[0-9]+(\.[0-9]+)?$/', $clean)) {
                return (float) $clean;
            }
        }

        return 0.0;
    }

    /**
     * The balance still available to request against one line item: suggested_amount + adjustment, less
     * what is still actively reserved (CBA/CFA 'active' earmarks) and what has already been drawn
     * (RFA/LAA 'converted' earmarks) — see BudgetLineBalanceSql for the full formula. Locks the
     * budget_line_items row (SELECT ... FOR UPDATE) FIRST, then derives the figure in a second statement
     * — the lock is what makes this a safe mutex (see BudgetLineBalanceSql's locking contract); the
     * caller must already be inside an open transaction. Returns null when the line item no longer exists.
     */
    public function lockAndGetAvailable(int $budgetLineItemId): ?float
    {
        $locked = App\ExecuteRow(
            "SELECT budget_line_item_id FROM {$this->table}
             WHERE budget_line_item_id = {$budgetLineItemId} FOR UPDATE",
            'DB'
        );
        if (!$locked) {
            return null;
        }

        return $this->getAvailable($budgetLineItemId);
    }

    /**
     * The same figure as lockAndGetAvailable(), with no row lock — for a read-only pre-check outside a
     * transaction (validateDirectDrawAmounts()). Not a safe mutex on its own; only lockAndGetAvailable()
     * (called from inside the caller's open transaction, after locking the row) is.
     */
    private function getAvailable(int $budgetLineItemId): ?float
    {
        $row = App\ExecuteRow(
            'SELECT '.BudgetLineBalanceSql::availableExpr('li', 'ear')." AS available_amount
             FROM {$this->table} li
             LEFT JOIN (".BudgetLineBalanceSql::earmarkAggregateSql($this->tableEarmark, $this->tableBudgetAllocation).") ear
                    ON ear.budget_line_item_id = li.budget_line_item_id
             WHERE li.budget_line_item_id = {$budgetLineItemId}",
            'DB'
        );

        return $row ? (float) $row['available_amount'] : null;
    }

    /**
     * Validates every COB of a decoded (or still-JSON) line_transaction against its available balance
     * (lines against the same COB are totalled together before checking, so neither looks small enough
     * on its own) and, only if every one has enough room, inserts one 'active' earmark row PER DISTINCT
     * COB (not one per raw line_transaction entry — two lines against the same COB become one combined
     * row). That keeps exactly one active row per (allocation, COB) pair, which
     * convertEarmarkForRfaApproval() below relies on to shrink cleanly as RFAs/LAAs draw it down.
     *
     * Each COB's line item also gets its account_payable bumped by the combined requested amount R
     * (account_payable is out of scope for the stable-suggested_amount model — it keeps its
     * pre-existing behavior as a CBA/CFA reservation marker, reversed the same way by
     * releaseForAllocation()). suggested_amount and obligation are untouched: a CBA/CFA only
     * RESERVES — see "THE MODEL" in this class's Earmarks section header comment, above.
     *
     * Returns ['success' => true] (including when there is nothing to reserve) or
     * ['success' => false, 'message' => ...]; on failure nothing is written — the caller
     * (mid-transaction) is expected to roll back.
     *
     * $budgetAllocationProjectId: the project BLOCK (fims.budget_allocation_project) this line_transaction
     * belongs to — stamped on every earmark row it creates, so a later RFA/LAA draw against this specific
     * project can resolve the correct block's earmark even when the CBA has other blocks drawing the same COB.
     * Called once per project block (BudgetAllocationService::process() loops $row['projects']).
     */
    public function createForApproval(int $allocationId, int $budgetAllocationProjectId, mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return ['success' => true];
        }

        $totals = [];
        foreach ($lines as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }
        // Lock every line item this call touches in a consistent order (BudgetLineBalanceSql's locking
        // contract) so two concurrent multi-line approvals can never deadlock against each other.
        ksort($totals, SORT_NUMERIC);

        foreach ($totals as $lineItemId => $requested) {
            $available = $this->lockAndGetAvailable($lineItemId);
            if ($available === null) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} no longer exists."];
            }
            if ($requested > $available) {
                return ['success' => false, 'message' => 'Requested amount ('.number_format($requested, 2).
                    ') exceeds the remaining available balance ('.number_format($available, 2).
                    ") for budget line item #{$lineItemId}."];
            }
        }

        foreach ($totals as $lineItemId => $requested) {
            $amount = App\QuotedValue(round($requested, 2), DataType::NUMBER, 'DB');
            App\Execute(
                "INSERT INTO {$this->tableEarmark} (budget_line_item_id, allocation_id, budget_allocation_project_id, amount, original_amount, status, balance_applied)
                 VALUES ({$lineItemId}, {$allocationId}, {$budgetAllocationProjectId}, {$amount}, {$amount}, 'active', FALSE)",
                'DB'
            );
            App\Execute(
                "UPDATE {$this->table}
                 SET account_payable = account_payable + {$amount}
                 WHERE budget_line_item_id = {$lineItemId}",
                'DB'
            );
        }

        return ['success' => true];
    }

    /**
     * Converts (part of) a parent CBA's earmark into a real obligation — called when an RFA/LAA reaches
     * Approved, once per THIS RFA/LAA's own project block, against THAT block's own parent CBA
     * ($parentAllocationId — fims.budget_allocation_project.parent_allocation_id; an RFA/LAA can draw from
     * several different parent CBAs at once, one per block). For each distinct COB in the block's own
     * line_transaction (lines against the same COB totalled together first):
     *   - the parent CBA's active earmark row for that COB is reduced by the drawn amount — fully drawn
     *     -> flips to 'converted' (amount zeroed); partially drawn -> stays 'active' with the smaller
     *     remaining amount, so a later RFA/LAA can still draw down what's left;
     *   - a new 'converted' row is inserted, attributed to this RFA/LAA's OWN allocation_id, so what
     *     each RFA/LAA actually converted stays traceable independently of what the CBA still has left.
     *     It also records source_earmark_id — the EXACT parent earmark row it just decremented — so a
     *     later reversal (reverseConversions() / restoreParentEarmark()) restores that exact row instead
     *     of re-matching project_code against a parent that may have several blocks drawing the same COB;
     *   - budget_line_items.obligation is increased by the same amount, UNCONDITIONALLY — an RFA/LAA's
     *     approval is the ONLY thing that ever writes this column (its sole counterpart is
     *     reverseConversions(), -R, when an Approved RFA/LAA is deleted). A CBA/CFA's own approval never
     *     touches obligation at all (createForApproval()) — it only reserves.
     * Refuses (nothing written, caller should roll back) if the CBA has no active earmark for a COB at
     * all, or if the drawn amount for any COB exceeds what's still actively earmarked there.
     *
     * $budgetAllocationProjectId is THIS RFA/LAA's own project block (stamped on the 'converted' row it
     * inserts). $parentProjectCode is that block's own project — the lookup below only matches the parent
     * CBA's earmark for the block whose project_code is this one, so a CBA with several project blocks
     * drawing the same COB can never have one RFA/LAA cross-draw a different block's earmark.
     */
    public function convertEarmarkForRfaApproval(int $allocationId, int $budgetAllocationProjectId, int $parentAllocationId, string $parentProjectCode, mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return ['success' => true];
        }

        $parentBlockId = (int) App\ExecuteScalar(
            "SELECT budget_allocation_project_id FROM {$this->tableAllocationProject}
             WHERE allocation_id = {$parentAllocationId} AND project_code = ".$this->str($parentProjectCode).' AND deleted_at IS NULL',
            'DB'
        );
        if ($parentBlockId <= 0) {
            return ['success' => false, 'message' => "Parent CBA #{$parentAllocationId} has no project block matching '{$parentProjectCode}'."];
        }

        $totals = [];
        foreach ($lines as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }
        // Lock every line item this call touches in a consistent order (BudgetLineBalanceSql's locking
        // contract) so two concurrent multi-line approvals can never deadlock against each other.
        ksort($totals, SORT_NUMERIC);

        // Validate every COB first (locking its budget_line_items row and the parent's earmark row for it) —
        // nothing is written until every COB in this request has enough still actively earmarked.
        $earmarkRows = [];
        foreach ($totals as $lineItemId => $requested) {
            App\ExecuteRow("SELECT 1 FROM {$this->table} WHERE budget_line_item_id = {$lineItemId} FOR UPDATE", 'DB');

            $earmark = App\ExecuteRow(
                "SELECT earmark_id, amount FROM {$this->tableEarmark}
                 WHERE allocation_id = {$parentAllocationId} AND budget_line_item_id = {$lineItemId} AND status = 'active'
                   AND budget_allocation_project_id = {$parentBlockId}
                 FOR UPDATE",
                'DB'
            );
            if (!$earmark) {
                return ['success' => false, 'message' => "Parent CBA #{$parentAllocationId}'s project '{$parentProjectCode}' has no active earmark for budget line item #{$lineItemId}."];
            }
            if ($requested > (float) $earmark['amount']) {
                return ['success' => false, 'message' => 'Requested amount ('.number_format($requested, 2).
                    ') exceeds what the parent CBA still has actively earmarked ('.number_format((float) $earmark['amount'], 2).
                    ") for budget line item #{$lineItemId}."];
            }
            $earmarkRows[$lineItemId] = $earmark;
        }

        foreach ($totals as $lineItemId => $requested) {
            $earmark = $earmarkRows[$lineItemId];
            $remaining = round((float) $earmark['amount'] - $requested, 2);

            if ($remaining <= 0) {
                App\Execute(
                    "UPDATE {$this->tableEarmark} SET amount = 0, status = 'converted', released_at = CURRENT_TIMESTAMP
                     WHERE earmark_id = {$earmark['earmark_id']}",
                    'DB'
                );
            } else {
                App\Execute(
                    "UPDATE {$this->tableEarmark} SET amount = ".App\QuotedValue($remaining, DataType::NUMBER, 'DB')."
                     WHERE earmark_id = {$earmark['earmark_id']}",
                    'DB'
                );
            }

            $amount = App\QuotedValue($requested, DataType::NUMBER, 'DB');
            App\Execute(
                "INSERT INTO {$this->tableEarmark} (budget_line_item_id, allocation_id, budget_allocation_project_id, amount, original_amount, status, released_at, source_earmark_id)
                 VALUES ({$lineItemId}, {$allocationId}, {$budgetAllocationProjectId}, {$amount}, {$amount}, 'converted', CURRENT_TIMESTAMP, {$earmark['earmark_id']})",
                'DB'
            );

            // The real financial commitment — see this method's doc comment: obligation has exactly one
            // other writer, reverseConversions(), which undoes this same amount if this RFA/LAA is later
            // deleted while Approved.
            App\Execute(
                "UPDATE {$this->table} SET obligation = obligation + ".App\QuotedValue($requested, DataType::NUMBER, 'DB')."
                 WHERE budget_line_item_id = {$lineItemId}",
                'DB'
            );
        }

        return ['success' => true];
    }

    /**
     * May this account code be drawn against DIRECTLY (no Parent CBA, no Project — see
     * createDirectEarmarkForRfaApproval())? The point of the rule is to stop CAPITAL OUTLAY being
     * sneaked around the normal CBA flow, nothing more.
     *
     * The app's shorthand for that is CobService::expenseClassSql(): account_code LIKE '1%' = CO,
     * everything else = COE. That shorthand is too wide here — '1' is the whole ASSET side of the
     * chart of accounts, not just capital outlay — so it also caught the CASH group, '1-01':
     *
     *   1-01-01-010  Cash-Collecting Officers
     *   1-01-01-020  Petty Cash          <- what a petty cash fund's own RFA is raised against
     *   1-01-02-0xx  Cash in Bank-Local Currency, …
     *
     * Cash is not capital outlay, and an RFA for a petty cash fund has no CBA or project behind it —
     * a direct draw is exactly what it is. So '1-01' is allowed through and the rest of the '1' side
     * (1-02 investments, 1-03 receivables, … 1-07 PPE) stays refused as before.
     *
     * Used by nonCoeLineItemIds(), which both the create/update-time validation
     * (BudgetAllocationService::validateReferences()) and the approval-time re-check call — so the
     * two can never disagree about what a direct draw may name.
     */
    private function isCoeAccountCode(?string $accountCode): bool
    {
        $code = trim((string) $accountCode);
        if ($code === '') {
            return false;
        }

        return !str_starts_with($code, '1') || str_starts_with($code, '1-01');
    }

    /**
     * Every distinct budget_line_item_id in a line_transaction that is NOT a COE account — [] when every
     * line is COE (including when there is nothing to check). Used by both the create/update-time
     * validation (BudgetAllocationService::validateReferences()) and the approval-time re-check below, so
     * the two can never silently disagree on what counts as COE.
     */
    public function nonCoeLineItemIds(mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return [];
        }
        $ids = array_values(array_unique(array_column($lines, 'budget_line_item_id')));
        $rows = App\ExecuteRows(
            "SELECT li.budget_line_item_id, coa.account_code FROM {$this->table} li
             LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
             WHERE li.budget_line_item_id IN (".implode(', ', array_map('intval', $ids)).')',
            'DB'
        ) ?: [];

        $bad = [];
        foreach ($rows as $row) {
            if (!$this->isCoeAccountCode($row['account_code'] ?? null)) {
                $bad[] = (int) $row['budget_line_item_id'];
            }
        }

        return $bad;
    }

    /**
     * A direct COE draw's final approval — called once per RFA/LAA project block that has NO Parent CBA
     * (budget_allocation_project.is_direct_draw — see that column's own migration comment), in place of
     * convertEarmarkForRfaApproval() above. There is no parent earmark to find and shrink: this block IS
     * the first-order reservation, same shape as a CBA's own createForApproval() but inserted straight as
     * 'converted' (source_earmark_id NULL — nothing to trace back to) and immediately counted toward
     * budget_line_items.obligation, since an RFA/LAA's approval is what that column means (see
     * convertEarmarkForRfaApproval()'s own doc comment — "THE MODEL"). Refuses (nothing written) if any
     * COB isn't COE, or if the requested amount for any COB exceeds its own general available balance.
     *
     * $budgetAllocationProjectId is THIS block's own id (stamped on the earmark row it inserts, exactly as
     * createForApproval() stamps it for a CBA/CFA block).
     */
    public function createDirectEarmarkForRfaApproval(int $allocationId, int $budgetAllocationProjectId, mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return ['success' => true];
        }

        $totals = [];
        foreach ($lines as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }
        // Lock every line item this call touches in a consistent order (BudgetLineBalanceSql's locking
        // contract) so two concurrent approvals can never deadlock against each other.
        ksort($totals, SORT_NUMERIC);

        $nonCoe = $this->nonCoeLineItemIds($lineTransaction);
        if ($nonCoe) {
            return ['success' => false, 'message' => 'Budget line item #'.$nonCoe[0].' is not a COE account — a direct draw (no Parent CBA) is only for COE allocations.'];
        }

        foreach ($totals as $lineItemId => $requested) {
            $available = $this->lockAndGetAvailable($lineItemId);
            if ($available === null) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} no longer exists."];
            }
            if ($requested > $available) {
                return ['success' => false, 'message' => 'Requested amount ('.number_format($requested, 2).
                    ') exceeds the remaining available balance ('.number_format($available, 2).
                    ") for budget line item #{$lineItemId}."];
            }
        }

        foreach ($totals as $lineItemId => $requested) {
            $amount = App\QuotedValue(round($requested, 2), DataType::NUMBER, 'DB');
            App\Execute(
                "INSERT INTO {$this->tableEarmark} (budget_line_item_id, allocation_id, budget_allocation_project_id, amount, original_amount, status, released_at, source_earmark_id)
                 VALUES ({$lineItemId}, {$allocationId}, {$budgetAllocationProjectId}, {$amount}, {$amount}, 'converted', CURRENT_TIMESTAMP, NULL)",
                'DB'
            );

            // Same real financial commitment as convertEarmarkForRfaApproval() — see its own doc comment.
            App\Execute(
                "UPDATE {$this->table} SET obligation = obligation + {$amount}
                 WHERE budget_line_item_id = {$lineItemId}",
                'DB'
            );
        }

        return ['success' => true];
    }

    /**
     * Read-only sanity check for a direct-draw RFA/LAA block (no Parent CBA — see
     * createDirectEarmarkForRfaApproval()'s own doc comment): is each COB's Requested Amount within its
     * OWN general available balance (BudgetLineBalanceSql::availableExpr(), via getAvailable()) — the
     * same ceiling a CBA's own createForApproval() checks? No locking here (not yet Approved), same as
     * validateRfaAmounts() below. Returns ['success' => true] (including when there is nothing to check)
     * or ['success' => false, 'message' => ...].
     */
    public function validateDirectDrawAmounts(mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return ['success' => true];
        }

        $totals = [];
        foreach ($lines as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }

        foreach ($totals as $lineItemId => $requested) {
            $available = $this->getAvailable($lineItemId);
            if ($available === null) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} no longer exists."];
            }
            if ($requested > $available) {
                return ['success' => false, 'message' => 'Requested amount ('.number_format($requested, 2).
                    ') exceeds the remaining available balance ('.number_format($available, 2).
                    ") for budget line item #{$lineItemId}."];
            }
        }

        return ['success' => true];
    }

    /**
     * Read-only sanity check for an RFA / LAA being created or edited (NOT yet Approved — no locking, no
     * writes): is each COB's Requested Amount within what the parent CBA currently still has actively
     * earmarked there? Mirrors the grouping and the ceiling convertEarmarkForRfaApproval() enforces at
     * Approval time, so a request that passes this can't later be rejected at Approval purely over an
     * amount that was already wrong when it was submitted. Returns ['success' => true] (including when
     * there is nothing to check) or ['success' => false, 'message' => ...].
     *
     * $parentProjectCode scopes the lookup to the matching project block on the parent CBA — same reasoning
     * as convertEarmarkForRfaApproval() above.
     */
    public function validateRfaAmounts(int $parentAllocationId, string $parentProjectCode, mixed $lineTransaction): array
    {
        $lines = $this->parseLineTransaction($lineTransaction);
        if (!$lines) {
            return ['success' => true];
        }

        $parentBlockId = (int) App\ExecuteScalar(
            "SELECT budget_allocation_project_id FROM {$this->tableAllocationProject}
             WHERE allocation_id = {$parentAllocationId} AND project_code = ".$this->str($parentProjectCode).' AND deleted_at IS NULL',
            'DB'
        );
        if ($parentBlockId <= 0) {
            return ['success' => false, 'message' => "Parent CBA #{$parentAllocationId} has no project block matching '{$parentProjectCode}'."];
        }

        $totals = [];
        foreach ($lines as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }

        foreach ($totals as $lineItemId => $requested) {
            $earmark = App\ExecuteRow(
                "SELECT amount FROM {$this->tableEarmark}
                 WHERE allocation_id = {$parentAllocationId} AND budget_line_item_id = {$lineItemId} AND status = 'active'
                   AND budget_allocation_project_id = {$parentBlockId}",
                'DB'
            );
            if (!$earmark) {
                return ['success' => false, 'message' => "Parent CBA #{$parentAllocationId}'s project '{$parentProjectCode}' has no active earmark for budget line item #{$lineItemId}."];
            }
            if ($requested > (float) $earmark['amount']) {
                return ['success' => false, 'message' => 'Requested amount ('.number_format($requested, 2).
                    ') exceeds the parent CBA\'s available balance ('.number_format((float) $earmark['amount'], 2).
                    ") for budget line item #{$lineItemId}."];
            }
        }

        return ['success' => true];
    }

    /**
     * Reverses what convertEarmarkForRfaApproval() did, for one Approved RFA/LAA being deleted — the fix
     * for a confirmed gap: an RFA/LAA's own 'converted' earmark rows never set balance_applied, so the
     * old releaseForAllocation() (keyed on that flag) never matched them and never gave anything back.
     * For each of this allocation's own 'converted' rows (already locked FOR UPDATE by the caller):
     *   - restores the parent CBA's earmark row this draw came from — see restoreParentEarmark(): the
     *     EXACT row by source_earmark_id when the row carries one, or (legacy rows converted before that
     *     column existed) a re-match against the block's own parent_allocation_id. Each row's OWN block
     *     may have its OWN parent (an RFA/LAA can draw from several CBAs at once), so this is resolved
     *     per row, never once for the whole allocation;
     *   - decrements budget_line_items.obligation by the total R reversed for that line item (logged
     *     first, not silently clamped, if that would go negative — a sign of drift elsewhere);
     *   - retires this row itself (status = 'released'); amount/original_amount are left intact as an
     *     audit trail of what this RFA/LAA once drew.
     * Runs inside the caller's transaction (releaseForAllocation() / BudgetAllocationService::delete()).
     *
     * $convertedRows: this allocation's own earmark rows with status = 'converted' — each needs
     * earmark_id, budget_line_item_id, budget_allocation_project_id, amount, source_earmark_id.
     */
    private function reverseConversions(int $allocationId, array $convertedRows): void
    {
        $byLineItem = [];
        foreach ($convertedRows as $row) {
            $byLineItem[(int) $row['budget_line_item_id']][] = $row;
        }
        // Lock every affected line item in ascending id order before touching its earmark rows
        // (BudgetLineBalanceSql's locking contract) — consistent order across every writer, so two
        // concurrent deletions can never deadlock against each other.
        ksort($byLineItem, SORT_NUMERIC);

        foreach ($byLineItem as $lineItemId => $rowsForItem) {
            $current = (float) (App\ExecuteRow(
                "SELECT obligation FROM {$this->table} WHERE budget_line_item_id = {$lineItemId} FOR UPDATE",
                'DB'
            )['obligation'] ?? 0);

            $totalReversed = 0.0;
            foreach ($rowsForItem as $row) {
                $amount = round((float) $row['amount'], 2);
                if ($amount > 0) {
                    $totalReversed += $amount;
                    $sourceEarmarkId = isset($row['source_earmark_id']) && $row['source_earmark_id'] !== null
                        ? (int) $row['source_earmark_id'] : null;
                    $this->restoreParentEarmark($allocationId, $lineItemId, (int) $row['budget_allocation_project_id'], $amount, $sourceEarmarkId);
                }

                App\Execute(
                    "UPDATE {$this->tableEarmark}
                     SET status = 'released', released_at = COALESCE(released_at, CURRENT_TIMESTAMP)
                     WHERE earmark_id = ".(int) $row['earmark_id'],
                    'DB'
                );
            }

            if ($totalReversed <= 0) {
                continue;
            }
            if ($current < $totalReversed) {
                App\LogError("BudgetLineItemService::reverseConversions — allocation #{$allocationId}: line item #{$lineItemId}'s obligation ({$current}) is less than the amount being reversed ({$totalReversed}).");
            }
            App\Execute(
                'UPDATE '.$this->table.' SET obligation = GREATEST(0, obligation - '
                    .App\QuotedValue(round($totalReversed, 2), DataType::NUMBER, 'DB')
                    ." ) WHERE budget_line_item_id = {$lineItemId}",
                'DB'
            );
        }
    }

    /**
     * Restores $amount to the parent CBA's earmark row for one (line item, project block) of an
     * RFA/LAA being reversed — see reverseConversions(). Two paths:
     *   - $sourceEarmarkId set (every row converted after this column was introduced): restore that
     *     EXACT row by id — no re-matching, so it is correct regardless of how many parents this
     *     RFA/LAA draws from, and immune to the parent/project of the own block having changed since
     *     approval;
     *   - $sourceEarmarkId null (a legacy row converted before the column existed): fall back to the
     *     old re-match — $ownBlockId's own parent_allocation_id, then that parent's block of the same
     *     project_code as $ownBlockId.
     * Either way, when the parent row can't be found (the parent was itself deleted, its matching block
     * no longer exists, or the source row id is stale), the restore is skipped and logged — never
     * silently invents money.
     */
    private function restoreParentEarmark(int $allocationId, int $lineItemId, int $ownBlockId, float $amount, ?int $sourceEarmarkId): void
    {
        if ($sourceEarmarkId !== null && $sourceEarmarkId > 0) {
            $parentEarmark = App\ExecuteRow(
                "SELECT earmark_id FROM {$this->tableEarmark} WHERE earmark_id = {$sourceEarmarkId} FOR UPDATE",
                'DB'
            );
        } else {
            $parentId = (int) App\ExecuteScalar(
                "SELECT parent_allocation_id FROM {$this->tableAllocationProject} WHERE budget_allocation_project_id = {$ownBlockId}",
                'DB'
            );
            $parentBlockId = 0;
            if ($parentId > 0) {
                $projectCode = (string) App\ExecuteScalar(
                    "SELECT project_code FROM {$this->tableAllocationProject} WHERE budget_allocation_project_id = {$ownBlockId}",
                    'DB'
                );
                if ($projectCode !== '') {
                    $parentBlockId = (int) App\ExecuteScalar(
                        "SELECT budget_allocation_project_id FROM {$this->tableAllocationProject}
                         WHERE allocation_id = {$parentId} AND project_code = ".$this->str($projectCode).' AND deleted_at IS NULL',
                        'DB'
                    );
                }
            }

            $parentEarmark = $parentBlockId > 0 ? App\ExecuteRow(
                "SELECT earmark_id FROM {$this->tableEarmark}
                 WHERE allocation_id = {$parentId} AND budget_line_item_id = {$lineItemId}
                   AND budget_allocation_project_id = {$parentBlockId} AND status IN ('active', 'converted')
                 FOR UPDATE",
                'DB'
            ) : null;
        }

        if (!$parentEarmark) {
            App\LogError("BudgetLineItemService::reverseConversions — allocation #{$allocationId}'s parent earmark for line item #{$lineItemId} (amount ".round($amount, 2).') could not be found; its draw was not restored to the parent CBA.');

            return;
        }

        App\Execute(
            "UPDATE {$this->tableEarmark}
             SET amount = amount + ".App\QuotedValue(round($amount, 2), DataType::NUMBER, 'DB').", status = 'active', released_at = NULL
             WHERE earmark_id = {$parentEarmark['earmark_id']}",
            'DB'
        );
    }

    /**
     * Frees whatever an allocation is holding (e.g. it was deleted after being Approved). Dispatches on
     * the allocation's own type:
     *   - CBA / CFA: reverses its account_payable charge — createForApproval()'s only remaining
     *     line-item write under the stable-suggested_amount model — for every earmark row that
     *     actually carried one (balance_applied = TRUE; kept exactly as this column's pre-existing,
     *     out-of-scope behavior already worked, same rows and same original_amount basis as before).
     *     suggested_amount / obligation are never touched by a CBA/CFA's approval any more, so there is
     *     nothing else to give back.
     *   - RFA / LAA: reverseConversions() — the fix for the confirmed gap: reverses obligation and
     *     restores the parent CBA's earmark for every one of this allocation's own 'converted' rows.
     * Either way, every remaining 'active'/'converted' row of this allocation is swept to 'released' at
     * the end — which also makes a second call a no-op. Runs inside the caller's transaction
     * (BudgetAllocationService::delete() opens one).
     */
    public function releaseForAllocation(int $allocationId): void
    {
        $type = strtoupper(trim((string) App\ExecuteScalar(
            "SELECT allocation_type FROM {$this->tableBudgetAllocation} WHERE allocation_id = {$allocationId}",
            'DB'
        )));

        if ($type === 'RFA' || $type === 'LAA') {
            $converted = App\ExecuteRows(
                "SELECT earmark_id, budget_line_item_id, budget_allocation_project_id, amount, source_earmark_id FROM {$this->tableEarmark}
                 WHERE allocation_id = {$allocationId} AND status = 'converted' AND office = 'main'
                 ORDER BY budget_line_item_id, earmark_id FOR UPDATE",
                'DB'
            ) ?: [];
            if ($converted) {
                $this->reverseConversions($allocationId, $converted);
            }
        } else {
            $held = App\ExecuteRows(
                "SELECT earmark_id, budget_line_item_id, original_amount FROM {$this->tableEarmark}
                 WHERE allocation_id = {$allocationId} AND balance_applied = TRUE AND status IN ('active', 'converted') AND office = 'main'
                 ORDER BY earmark_id FOR UPDATE",
                'DB'
            ) ?: [];

            foreach ($held as $row) {
                $amount = App\QuotedValue(round((float) $row['original_amount'], 2), DataType::NUMBER, 'DB');
                App\Execute(
                    "UPDATE {$this->table} SET account_payable = account_payable - {$amount}
                     WHERE budget_line_item_id = ".(int) $row['budget_line_item_id'],
                    'DB'
                );
            }
        }

        App\Execute(
            "UPDATE {$this->tableEarmark} SET status = 'released', released_at = COALESCE(released_at, CURRENT_TIMESTAMP)
             WHERE allocation_id = {$allocationId} AND status IN ('active', 'converted') AND office = 'main'",
            'DB'
        );
    }

    /**
     * Releases a CBA's own UNUSED remainder — called when it is marked Fully Utilized
     * (BudgetAllocationService::update()). Deliberately narrower than releaseForAllocation() above (used when
     * the whole CBA/CFA is DELETED, which sweeps 'converted' rows too, since the entire reservation is gone):
     * here the CBA still exists and stays Approved, and whatever a child RFA/LAA already DREW ('converted' —
     * its history, amount already shrunk to reflect it) must stay exactly as it is. Only a row still 'active'
     * — money nobody ever drew — is released; a block fully drawn down (flipped to 'converted', amount 0 — see
     * convertEarmarkForRfaApproval()) already has nothing active left to give back.
     *
     * Mirrors releaseForAllocation()'s own account_payable reversal for any legacy balance_applied=TRUE row
     * (new CBAs no longer set it — see the "stable suggested_amount" model, migration 51 — but an older one
     * marked Fully Utilized today should still have it reversed the same way a delete would) and its final
     * sweep-to-'released' idiom, locked in ascending budget_line_item_id order (this class's own locking
     * contract). Runs inside the caller's transaction (BudgetAllocationService::update() opens one).
     */
    public function releaseUnusedCbaRemainder(int $allocationId): array
    {
        try {
            $held = App\ExecuteRows(
                "SELECT earmark_id, budget_line_item_id, original_amount FROM {$this->tableEarmark}
                 WHERE allocation_id = {$allocationId} AND status = 'active' AND balance_applied = TRUE AND office = 'main'
                 ORDER BY budget_line_item_id, earmark_id FOR UPDATE",
                'DB'
            ) ?: [];

            foreach ($held as $row) {
                $amount = App\QuotedValue(round((float) $row['original_amount'], 2), DataType::NUMBER, 'DB');
                App\Execute(
                    "UPDATE {$this->table} SET account_payable = account_payable - {$amount}
                     WHERE budget_line_item_id = ".(int) $row['budget_line_item_id'],
                    'DB'
                );
            }

            App\Execute(
                "UPDATE {$this->tableEarmark} SET status = 'released', released_at = COALESCE(released_at, CURRENT_TIMESTAMP)
                 WHERE allocation_id = {$allocationId} AND status = 'active' AND office = 'main'",
                'DB'
            );

            return ['success' => true];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Releases an RFA/LAA's own UNUSED ceiling — called when a DV marks it as the final payment against
     * that RFA and the DV itself reaches RELEASED (BudgetAllocationService::markRfaFullyUtilized()).
     *
     * Unlike a CBA (whose earmark shrinks as children draw it down — convertEarmarkForRfaApproval()), an
     * RFA's OWN earmark row(s) are set ONCE, at ITS approval, to its full approved ceiling, and nothing —
     * least of all a Disbursement Voucher, which never touches the earmark table at all (DVs are their own,
     * entirely separate ledger: DisbursementVoucherService.php never writes to
     * fims.budget_line_item_earmark or budget_line_items.obligation) — ever shrinks it again. So an RFA
     * approved for more than it ultimately paid out keeps its FULL ceiling held against the COB line
     * forever, unless this runs.
     *
     * $disbursedTotal is the caller's own figure (BudgetAllocationService::rfaDisbursedTotalSql() — the sum
     * of every non-cancelled DV's net_amount against this RFA, the same total DisbursementVoucherService's
     * own priorPaymentsForRfa() already computes for the form's "RFA Balance" column) — what to shrink the
     * ceiling DOWN TO, not an amount to subtract. Rows are reduced in ascending budget_line_item_id order
     * (this class's own locking contract) until $disbursedTotal is fully accounted for; an RFA with a
     * single earmark row (the overwhelmingly common case — one Project/account per RFA) just has that one
     * row's amount set to $disbursedTotal directly. budget_line_items.obligation — which the RFA's OWN
     * approval increased, not a DV (see this class's "THE MODEL" section) — is decremented by the same
     * amount released, per line item, mirroring reverseConversions()'s own obligation bookkeeping for a
     * fully-deleted RFA; original_amount is left untouched throughout, same as everywhere else in this
     * file, as the permanent record of what was originally approved.
     */
    public function releaseUnusedRfaRemainder(int $allocationId, float $disbursedTotal): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT earmark_id, budget_line_item_id, amount FROM {$this->tableEarmark}
                 WHERE allocation_id = {$allocationId} AND status = 'converted' AND office = 'main'
                 ORDER BY budget_line_item_id, earmark_id FOR UPDATE",
                'DB'
            ) ?: [];

            $keep = round(max(0.0, $disbursedTotal), 2);
            foreach ($rows as $row) {
                $current = round((float) $row['amount'], 2);
                $newAmount = min($current, $keep);
                $keep = round($keep - $newAmount, 2);
                $released = round($current - $newAmount, 2);
                if ($released <= 0) {
                    continue;
                }

                App\Execute(
                    "UPDATE {$this->tableEarmark} SET amount = ".App\QuotedValue($newAmount, DataType::NUMBER, 'DB')."
                     WHERE earmark_id = ".(int) $row['earmark_id'],
                    'DB'
                );
                App\Execute(
                    'UPDATE '.$this->table.' SET obligation = GREATEST(0, obligation - '
                        .App\QuotedValue($released, DataType::NUMBER, 'DB')
                        .' ) WHERE budget_line_item_id = '.(int) $row['budget_line_item_id'],
                    'DB'
                );
            }

            return ['success' => true];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Every CBA/CFA earmark row against one budget line item, oldest first. Two callers:
     *   - "Where this COB's balance is held" drill-down (baaToggleEarmarks()): pure CBA/CFA only (status
     *     'active'/'released') — an RFA/LAA's own 'converted' row
     *     (see BudgetLineItemService::convertEarmarkForRfaApproval()) is deliberately excluded here; what it
     *     drew is already reflected in the parent's own (unchanged) original_amount vs. its now-smaller
     *     amount. Displays original_amount — what the CBA/CFA was originally approved for against this
     *     COB, not its current remaining balance, so the figure shown doesn't shrink as RFAs/LAAs draw
     *     against it.
     *   - An RFA/LAA's "CBA Available Balance" (baaRefreshCbaAmount()): looks up its own parent CBA's row
     *     here by allocation_id + status = 'active' and uses its `amount` (NOT original_amount) — the real,
     *     currently-remaining ceiling that lookup needs, unaffected by the CBA/CFA-only filter since a
     *     parent is always a CBA.
     * Carries each row's own allocation's reference number, type and current status so the UI can show
     * "RR-001 (CBA, Approved) — ₱50,000.00, active" per row without a second lookup.
     */
    public function fetchEarmarks(int $budgetLineItemId): array
    {
        try {
            $sql = "SELECT e.earmark_id, e.budget_line_item_id, e.allocation_id, e.budget_allocation_project_id,
                           e.amount, e.original_amount,
                           e.status AS earmark_status, e.created_at, e.released_at,
                           a.request_referrence_no, a.allocation_number, a.allocation_type,
                           st.name AS allocation_status_name, st.color AS allocation_status_color,
                           rc.rc_name AS requesting_rc_name,
                           bap.project_code AS earmark_project_code
                    FROM {$this->tableEarmark} e
                    JOIN {$this->tableBudgetAllocation} a ON a.allocation_id = e.allocation_id
                    LEFT JOIN {$this->tableStatus} st ON st.id = a.status_id
                    LEFT JOIN {$this->tableRc} rc ON rc.rc_id = a.requesting_rc_id
                    LEFT JOIN {$this->tableAllocationProject} bap ON bap.budget_allocation_project_id = e.budget_allocation_project_id
                    WHERE e.budget_line_item_id = ".(int) $budgetLineItemId."
                      AND UPPER(a.allocation_type) IN ('CBA', 'CFA')
                    ORDER BY e.created_at ASC, e.earmark_id ASC";

            return ['success' => true, 'data' => App\ExecuteRows($sql, 'DB') ?: []];
        } catch (\Exception $e) {
            App\LogError('BudgetLineItemService::fetchEarmarks '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load earmarks.'];
        }
    }

    public function fetchById(int|string $id): array
    {
        try {
            $sql = "SELECT li.*, br.fiscal_yr,
                           brp.project_code, pj.project_name,
                           coa.account_code, coa.account_title,
                           st.name AS status_name, st.color AS status_color
                    FROM {$this->table} li
                    JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
                    LEFT JOIN {$this->tableBudgetReqProject} brp ON brp.budget_req_project_id = li.budget_req_project_id
                    LEFT JOIN {$this->tableProject} pj ON pj.project_code = brp.project_code
                    LEFT JOIN {$this->tableChartOfAccounts} coa ON coa.account_id = li.account_id
                    LEFT JOIN fims.settings_status st ON st.id = br.status_id
                    WHERE li.budget_line_item_id = ".(int) $id;

            $data = App\ExecuteRow($sql, 'DB');

            if (!$data) {
                return ['success' => false, 'message' => "Line item #{$id} not found."];
            }

            return ['success' => true, 'data' => $data];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * @param array $body budget_reference_number, account_id, proposed_amount, particulars, and OPTIONALLY
     *                    budget_req_project_id — absent/blank for a COE request's line item (no Project at
     *                    all; the column is nullable precisely for this — see migration 03's own comment)
     */
    public function create(array $body): array
    {
        try {
            $budgetReferenceNumber = trim((string) ($body['budget_reference_number'] ?? ''));
            $budgetReqProjectId = trim((string) ($body['budget_req_project_id'] ?? ''));
            $accountId = trim((string) ($body['account_id'] ?? ''));
            $amount = $body['proposed_amount'] ?? $body['amount'] ?? '';
            $particulars = trim((string) ($body['particulars'] ?? ''));
            // Optional — defaults to the table's own DEFAULT (0) when not sent, same as always: a COE line's
            // suggested_amount is only ever set later, by Budget Processing (createForApproval()), so its own
            // call sites (addCoeRequest()) never pass this. A CO line has no Budget Processing step of its own
            // any more (it auto-approves on submission — BudgetReqService::submitForReview()'s own doc
            // comment), so BudgetReqService::insertProjectsAndLineItems() passes its own proposed_amount here —
            // without that, a CO line's suggested_amount would stay 0 forever, and every "Available Amount" /
            // "COB Balance" reading it (budget-allocation-form.php) would too.
            $suggestedAmount = $body['suggested_amount'] ?? null;
            if ($suggestedAmount !== null && (!is_numeric($suggestedAmount) || (float) $suggestedAmount < 0)) {
                return ['success' => false, 'message' => 'suggested_amount must be a non-negative number.'];
            }
            // Optional — historically only ever set later, by Budget Processing (see createForApproval()).
            // The Budget Request form's regular (non-COE) flow now collects it up front too, so a caller
            // may pass it here as the office's own initial pick; still NULL for any caller that doesn't.
            $typeOfFundId = trim((string) ($body['type_of_fund_id'] ?? ''));
            // Optional, same as everywhere else this column is used (budget-processing-form.php/
            // budget-preview-readone.php keep it hidden, not required) — no DB-level FK either (see
            // migration "06 - budget_line_items_add_adjustment_obligation_disbursement_payable_component.sql"),
            // so this is a courtesy existence check, not an integrity constraint the database already enforces.
            $componentId = trim((string) ($body['component_id'] ?? ''));
            // Optional, flat classification independent of component_id (fims.sub_component_type —
            // see its own doc comment); the Budget Request form's regular flow collects it alongside
            // Component. Has a real DB-level FK (migration "59 - budget_line_items_add_sub_component_id.sql").
            $subComponentId = trim((string) ($body['sub_component_id'] ?? ''));
            // Optional here (same "shared by callers that don't collect it" reasoning as Type of
            // Fund/Component above) — required by the Budget Request form's regular flow instead (see
            // BudgetReqService::validateLineItem()). Fixed list, not FK'd (see SOURCE_OF_FUND_OPTIONS).
            $sourceOfFund = trim((string) ($body['source_of_fund'] ?? ''));
            // Optional, flat classification (fims.program_source — "Program (Source)", a list of
            // specific named source programs/projects, independent of type_of_fund_id/component_id/
            // sub_component_id/source_of_fund). Has a real DB-level FK (migration
            // "66 - budget_line_items_add_program_source_id.sql").
            $programSourceId = trim((string) ($body['program_source_id'] ?? ''));

            if ($budgetReferenceNumber === '' || $accountId === '' || $amount === '' || !is_numeric($amount) || $particulars === '') {
                return ['success' => false, 'message' => 'budget_reference_number, account_id, a numeric proposed_amount, and particulars are required.'];
            }
            if ($sourceOfFund !== '' && !in_array($sourceOfFund, self::SOURCE_OF_FUND_OPTIONS, true)) {
                return ['success' => false, 'message' => "Source of fund '{$sourceOfFund}' is not valid."];
            }
            if ($typeOfFundId !== '') {
                $typeOfFundExists = (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM {$this->tableTypeOfFund} WHERE type_of_fund_id = ".App\QuotedValue($typeOfFundId, DataType::NUMBER, 'DB')." AND deleted_at IS NULL",
                    'DB'
                );
                if ($typeOfFundExists === 0) {
                    return ['success' => false, 'message' => "Type of fund '{$typeOfFundId}' does not exist."];
                }
            }
            if ($componentId !== '') {
                $componentExists = (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM {$this->tableComponentType} WHERE component_type_id = ".App\QuotedValue($componentId, DataType::NUMBER, 'DB')." AND deleted_at IS NULL",
                    'DB'
                );
                if ($componentExists === 0) {
                    return ['success' => false, 'message' => "Component '{$componentId}' does not exist."];
                }
            }
            if ($subComponentId !== '') {
                $subComponentExists = (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM {$this->tableSubComponentType} WHERE sub_component_type_id = ".App\QuotedValue($subComponentId, DataType::NUMBER, 'DB')." AND deleted_at IS NULL",
                    'DB'
                );
                if ($subComponentExists === 0) {
                    return ['success' => false, 'message' => "Sub-component '{$subComponentId}' does not exist."];
                }
            }
            if ($programSourceId !== '') {
                $programSourceExists = (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM {$this->tableProgramSource} WHERE program_source_id = ".App\QuotedValue($programSourceId, DataType::NUMBER, 'DB')." AND deleted_at IS NULL",
                    'DB'
                );
                if ($programSourceExists === 0) {
                    return ['success' => false, 'message' => "Program source '{$programSourceId}' does not exist."];
                }
            }

            $header = App\ExecuteRow(
                "SELECT budget_reference_number FROM {$this->tableBudgetReq} WHERE budget_reference_number = ".App\QuotedValue($budgetReferenceNumber, DataType::STRING, 'DB'),
                'DB'
            );
            if (!$header) {
                return ['success' => false, 'message' => "Budget request {$budgetReferenceNumber} does not exist."];
            }

            if ($budgetReqProjectId !== '') {
                $project = App\ExecuteRow(
                    "SELECT budget_req_project_id FROM {$this->tableBudgetReqProject} WHERE budget_req_project_id = ".(int) $budgetReqProjectId,
                    'DB'
                );
                if (!$project) {
                    return ['success' => false, 'message' => "Project line item #{$budgetReqProjectId} does not exist."];
                }
            }

            $account = App\ExecuteRow(
                "SELECT account_id FROM {$this->tableChartOfAccounts}
                 WHERE account_id = ".App\QuotedValue($accountId, DataType::STRING, 'DB')."
                   AND status = 'Active' AND posting_allowed = TRUE",
                'DB'
            );
            if (!$account) {
                return ['success' => false, 'message' => "Chart of accounts entry '{$accountId}' does not exist or is not postable."];
            }

            $sql = "INSERT INTO {$this->table} (budget_reference_number, budget_req_project_id, account_id, proposed_amount, particulars, type_of_fund_id, component_id, sub_component_id, source_of_fund, program_source_id, suggested_amount)
                    VALUES (".App\QuotedValue($budgetReferenceNumber, DataType::STRING, 'DB').', '
                        .($budgetReqProjectId !== '' ? (int) $budgetReqProjectId : 'NULL').', '
                        .App\QuotedValue($accountId, DataType::STRING, 'DB').', '
                        .App\QuotedValue($amount, DataType::NUMBER, 'DB').', '
                        .App\QuotedValue($particulars, DataType::STRING, 'DB').', '
                        .($typeOfFundId !== '' ? (int) $typeOfFundId : 'NULL').', '
                        .($componentId !== '' ? (int) $componentId : 'NULL').', '
                        .($subComponentId !== '' ? (int) $subComponentId : 'NULL').', '
                        .($sourceOfFund !== '' ? App\QuotedValue($sourceOfFund, DataType::STRING, 'DB') : 'NULL').', '
                        .($programSourceId !== '' ? (int) $programSourceId : 'NULL').', '
                        .($suggestedAmount !== null ? App\QuotedValue($suggestedAmount, DataType::NUMBER, 'DB') : 'DEFAULT').')
                    RETURNING budget_line_item_id';

            $row = App\ExecuteRow($sql, 'DB');

            return [
                'success' => true,
                'message' => 'Line item created successfully.',
                'budget_line_item_id' => $row['budget_line_item_id'] ?? null,
            ];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function update(int|string $id, array $body): array
    {
        try {
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            $accountId = trim((string) ($body['account_id'] ?? ''));
            $amount = $body['proposed_amount'] ?? $body['amount'] ?? null;
            $particulars = trim((string) ($body['particulars'] ?? ''));

            $setParts = [];

            if ($accountId !== '') {
                $account = App\ExecuteRow(
                    "SELECT account_id FROM {$this->tableChartOfAccounts}
                     WHERE account_id = ".App\QuotedValue($accountId, DataType::STRING, 'DB')."
                       AND status = 'Active' AND posting_allowed = TRUE",
                    'DB'
                );
                if (!$account) {
                    return ['success' => false, 'message' => "Chart of accounts entry '{$accountId}' does not exist or is not postable."];
                }
                $setParts[] = 'account_id = '.App\QuotedValue($accountId, DataType::STRING, 'DB');
            }
            if ($amount !== null && $amount !== '' && is_numeric($amount)) {
                $setParts[] = 'proposed_amount = '.App\QuotedValue($amount, DataType::NUMBER, 'DB');
            }
            if ($particulars !== '') {
                $setParts[] = 'particulars = '.App\QuotedValue($particulars, DataType::STRING, 'DB');
            }

            if (empty($setParts)) {
                return ['success' => false, 'message' => 'No valid fields provided for update.'];
            }

            App\Execute(
                "UPDATE {$this->table} SET ".implode(', ', $setParts).' WHERE budget_line_item_id = '.(int) $id,
                'DB'
            );

            return ['success' => true, 'message' => 'Line item updated successfully.'];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Budget Processing: applies type_of_fund_id / component_id / suggested_amount / account_id to line items of
     * one budget request. Does NOT open its own transaction — the caller (BudgetReqService::endorse) wraps it
     * together with its status change.
     * Returns an error message, or null once every item has been applied.
     *
     * account_id is OPTIONAL: the Budget Officer may re-code a line to another chart-of-accounts entry.
     *   key absent             -> left unchanged
     *   key present, blank     -> rejected (fims.budget_line_items.account_id is NOT NULL)
     *   key present, same as the line's current account -> left unchanged (nothing to check)
     *   key present, other id  -> must be an Active, postable fims.chart_of_accounts entry (same rule as update())
     *
     * @param array $items      [['budget_line_item_id' => .., 'type_of_fund_id' => .., 'component_id' => .., 'suggested_amount' => .., 'account_id' => ..], ...]
     * @param bool  $requireAll when true, every item must carry a type of fund (suggested_amount, account_id, and
     *                          component_id all stay optional — component_id is hidden in Budget Processing's own
     *                          form and no longer required even when this is true, see the check below)
     */
    public function applyProcessing(array $items, string $budgetReferenceNumber, bool $requireAll = false): ?string
    {
        if (empty($items)) {
            return 'No line items provided.';
        }

        // Each distinct lookup id is verified once (and must not be soft-deleted).
        $validFunds = [];
        $validComponents = [];
        $validAccounts = [];

        foreach ($items as $i => $item) {
            $n = $i + 1;
            $id = (int) ($item['budget_line_item_id'] ?? 0);

            if ($id <= 0) {
                return "Item {$n}: budget_line_item_id is required.";
            }

            // Must be a line item of THIS budget request, not someone else's.
            $exists = App\ExecuteRow(
                "SELECT budget_line_item_id, account_id FROM {$this->table}
                 WHERE budget_line_item_id = {$id} AND budget_reference_number = ".App\QuotedValue($budgetReferenceNumber, DataType::STRING, 'DB'),
                'DB'
            );
            if (!$exists) {
                return "Line item #{$id} does not belong to budget request {$budgetReferenceNumber}.";
            }

            // account_id (see the method comment): null = leave the line's account as it is.
            $accountId = null;
            if (array_key_exists('account_id', $item)) {
                $value = $item['account_id'];
                $accountId = is_scalar($value) ? trim((string) $value) : '';
                if ($accountId === '') {
                    return "Line item #{$id}: account_id cannot be blank.";
                }
                if ($accountId === (string) ($exists['account_id'] ?? '')) {
                    $accountId = null;   // unchanged — nothing to check or write
                } else {
                    if (!isset($validAccounts[$accountId])) {
                        $validAccounts[$accountId] = (bool) App\ExecuteRow(
                            "SELECT account_id FROM {$this->tableChartOfAccounts}
                             WHERE account_id = ".App\QuotedValue($accountId, DataType::STRING, 'DB')."
                               AND status = 'Active' AND posting_allowed = TRUE",
                            'DB'
                        );
                    }
                    if (!$validAccounts[$accountId]) {
                        return "Line item #{$id}: chart of accounts entry '{$accountId}' does not exist or is not postable.";
                    }
                }
            }

            $fundId = $item['type_of_fund_id'] ?? null;
            // Same "key absent -> leave unchanged" rule as account_id above: Budget Processing's own form
            // never sends this key (it's hidden there — see budget-processing-form.php's bpr_collectItems),
            // so writing component_id = NULL whenever it's merely absent silently wiped out every line
            // item's Component on every Endorse, even though the Budget Request form requires it at
            // creation. A caller that DOES send the key (blank or otherwise) still clears/sets it as before.
            $hasComponentKey = array_key_exists('component_id', $item);
            $componentId = $hasComponentKey ? $item['component_id'] : null;

            if ($fundId !== null && $fundId !== '') {
                if (!is_numeric($fundId)) {
                    return "Line item #{$id}: invalid type_of_fund_id.";
                }
                $fundId = (int) $fundId;
                if (!isset($validFunds[$fundId])) {
                    $validFunds[$fundId] = (bool) App\ExecuteRow(
                        "SELECT type_of_fund_id FROM {$this->tableTypeOfFund} WHERE type_of_fund_id = {$fundId} AND deleted_at IS NULL",
                        'DB'
                    );
                }
                if (!$validFunds[$fundId]) {
                    return "Line item #{$id}: type of fund #{$fundId} does not exist.";
                }
            } else {
                $fundId = null;
            }

            if ($componentId !== null && $componentId !== '') {
                if (!is_numeric($componentId)) {
                    return "Line item #{$id}: invalid component_id.";
                }
                $componentId = (int) $componentId;
                if (!isset($validComponents[$componentId])) {
                    $validComponents[$componentId] = (bool) App\ExecuteRow(
                        "SELECT component_type_id FROM {$this->tableComponentType} WHERE component_type_id = {$componentId} AND deleted_at IS NULL",
                        'DB'
                    );
                }
                if (!$validComponents[$componentId]) {
                    return "Line item #{$id}: component #{$componentId} does not exist.";
                }
            } else {
                $componentId = null;
            }

            // suggested_amount is OPTIONAL: NUMERIC(18,2), 0 up to 9,999,999,999,999,999.99.
            //   key absent        -> left unchanged
            //   key present, blank -> 0 (the column is NOT NULL DEFAULT 0, so "no suggested amount" = 0)
            //   key present, number -> that number
            $suggested = $item['suggested_amount'] ?? null;
            if ($suggested === null || $suggested === '') {
                $suggested = array_key_exists('suggested_amount', $item) ? '0' : null;
            } elseif (!is_numeric($suggested) || (float) $suggested < 0 || (float) $suggested >= 1e16) {
                return "Line item #{$id}: suggested_amount must be a number from 0 to 9,999,999,999,999,999.99.";
            }

            // Component is no longer required even when $requireAll is true — it's hidden in
            // Budget Processing's own form (budget-processing-form.php's BPR_THEAD/bpr_rowHtml),
            // which never sends component_id anymore; still accepted/validated above if present.
            if ($requireAll && $fundId === null) {
                return 'Type of Fund is required for every line item.';
            }

            $setParts = [
                'type_of_fund_id = '.($fundId ?? 'NULL'),
            ];
            if ($hasComponentKey) {
                $setParts[] = 'component_id = '.($componentId ?? 'NULL');
            }
            if ($suggested !== null) {
                $setParts[] = 'suggested_amount = '.App\QuotedValue($suggested, DataType::NUMBER, 'DB');
                // revised_amount is NOT written here: the table generates it (suggested_amount + adjustment —
                // "54 - budget_line_items_revised_amount_generated.sql"), so it follows the Suggested Amount by itself
                // (a line Budget Processing endorses has no adjustment yet, so it starts out equal to it) and a later
                // approved Budget Revision moves it through the line's adjustment. Writing it is an error.
            }
            if ($accountId !== null) {
                $setParts[] = 'account_id = '.App\QuotedValue($accountId, DataType::STRING, 'DB');
            }

            App\Execute(
                "UPDATE {$this->table} SET ".implode(', ', $setParts)." WHERE budget_line_item_id = {$id}",
                'DB'
            );
        }

        return null;
    }

    public function delete(int|string $id): array
    {
        try {
            $check = $this->fetchById($id);
            if (!$check['success']) {
                return $check;
            }

            App\Execute("DELETE FROM {$this->table} WHERE budget_line_item_id = ".(int) $id, 'DB');

            return ['success' => true, 'message' => "Line item #{$id} deleted successfully."];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // -----------------------------------------------------------------------
    // Regional cash advance utilization (fims.budget_line_items.region_obligation / region_disbursement)
    //
    // A cash advance is obligated and disbursed at the MAIN office (the release LAA: obligation + the DV). What the region then spends is its own
    // RFA/LAA + DV, which must not charge the budget again — so these methods never touch `obligation`, the main earmark rows or available_amount.
    // They write earmark rows with office = 'region' (same statuses as a main row; every main reader filters office = 'main' — see BudgetLineBalanceSql)
    // and keep the two running totals beside `obligation`. Same locking contract as every other writer: the line's row first, ascending id.
    // Callers run inside their own transaction (no BEGIN / COMMIT here); a failure result tells them to roll back.
    // -----------------------------------------------------------------------

    /** Per-line totals of a line_transaction, ascending by line id — the lock order. */
    private function regionLineTotals(mixed $lineTransaction): array
    {
        $totals = [];
        foreach ($this->parseLineTransaction($lineTransaction) as $line) {
            $id = $line['budget_line_item_id'];
            $totals[$id] = ($totals[$id] ?? 0) + $line['requested_amount'];
        }
        ksort($totals, SORT_NUMERIC);

        return $totals;
    }

    /**
     * A regional RFA/LAA's approval: one office = 'region' 'converted' earmark row per line, and region_obligation up by the same amount. No COB balance
     * check and nothing taken from the line's available balance — the cash was already obligated by the release; the caller checks the amount against the
     * cash advance's own balance instead. $budgetAllocationProjectId is the RFA/LAA's own project block. Idempotent per allocation: refuses a second
     * obligation for an allocation that already has region rows.
     */
    public function regionObligate(int $allocationId, int $budgetAllocationProjectId, mixed $lineTransaction): array
    {
        $totals = $this->regionLineTotals($lineTransaction);
        if (!$totals) {
            return ['success' => true];
        }
        $already = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableEarmark} WHERE allocation_id = {$allocationId} AND office = 'region' AND status = 'converted'",
            'DB'
        );
        if ($already > 0) {
            return ['success' => false, 'message' => "Request #{$allocationId} is already obligated by its region."];
        }
        foreach ($totals as $lineItemId => $requested) {
            if (!App\ExecuteRow("SELECT budget_line_item_id FROM {$this->table} WHERE budget_line_item_id = {$lineItemId} FOR UPDATE", 'DB')) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} no longer exists."];
            }
        }
        foreach ($totals as $lineItemId => $requested) {
            $amount = App\QuotedValue(round($requested, 2), DataType::NUMBER, 'DB');
            App\Execute(
                "INSERT INTO {$this->tableEarmark} (budget_line_item_id, allocation_id, budget_allocation_project_id, amount, original_amount, status, released_at, source_earmark_id, office)
                 VALUES ({$lineItemId}, {$allocationId}, {$budgetAllocationProjectId}, {$amount}, {$amount}, 'converted', CURRENT_TIMESTAMP, NULL, 'region')",
                'DB'
            );
            App\Execute("UPDATE {$this->table} SET region_obligation = region_obligation + {$amount} WHERE budget_line_item_id = {$lineItemId}", 'DB');
        }

        return ['success' => true];
    }

    /**
     * Undoes regionObligate() for an allocation (it was deleted or returned after approval): its region rows are released and region_obligation comes
     * back down. Refused when that would leave a line with more paid than committed — money already paid on it must be reversed first.
     */
    public function regionReverse(int $allocationId): array
    {
        $rows = App\ExecuteRows(
            "SELECT earmark_id, budget_line_item_id, amount FROM {$this->tableEarmark}
             WHERE allocation_id = {$allocationId} AND office = 'region' AND status = 'converted'
             ORDER BY budget_line_item_id, earmark_id FOR UPDATE",
            'DB'
        ) ?: [];
        $locked = [];
        foreach ($rows as $row) {
            $lineItemId = (int) $row['budget_line_item_id'];
            if (!isset($locked[$lineItemId])) {
                App\ExecuteRow("SELECT 1 FROM {$this->table} WHERE budget_line_item_id = {$lineItemId} FOR UPDATE", 'DB');
                $locked[$lineItemId] = true;
            }
        }
        foreach ($rows as $row) {
            $lineItemId = (int) $row['budget_line_item_id'];
            $amount = App\QuotedValue(round((float) $row['amount'], 2), DataType::NUMBER, 'DB');
            $line = App\ExecuteRow("SELECT region_obligation, region_disbursement FROM {$this->table} WHERE budget_line_item_id = {$lineItemId}", 'DB');
            if ($line && round((float) $line['region_obligation'] - (float) $row['amount'], 2) < round((float) $line['region_disbursement'], 2)) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} has region payments recorded against it — reverse those first."];
            }
            App\Execute("UPDATE {$this->table} SET region_obligation = GREATEST(0, region_obligation - {$amount}) WHERE budget_line_item_id = {$lineItemId}", 'DB');
            App\Execute(
                "UPDATE {$this->tableEarmark} SET status = 'released', released_at = COALESCE(released_at, CURRENT_TIMESTAMP) WHERE earmark_id = ".(int) $row['earmark_id'],
                'DB'
            );
        }

        return ['success' => true];
    }

    /** Spreads $amount over an allocation's region earmark rows in proportion to what each committed. Returns [budget_line_item_id => share], remainder on the last. */
    private function regionShares(int $allocationId, float $amount): array
    {
        $rows = App\ExecuteRows(
            "SELECT budget_line_item_id, SUM(amount) AS amount FROM {$this->tableEarmark}
             WHERE allocation_id = {$allocationId} AND office = 'region' AND status = 'converted'
             GROUP BY budget_line_item_id ORDER BY budget_line_item_id",
            'DB'
        ) ?: [];
        $total = array_sum(array_map(fn ($r) => (float) $r['amount'], $rows));
        if ($total <= 0) {
            return [];
        }
        $shares = [];
        $given = 0.0;
        $last = count($rows) - 1;
        foreach ($rows as $i => $r) {
            $share = $i === $last ? round($amount - $given, 2) : round($amount * (float) $r['amount'] / $total, 2);
            $given = round($given + $share, 2);
            $shares[(int) $r['budget_line_item_id']] = $share;
        }

        return $shares;
    }

    /**
     * A regional DV's release: region_disbursement up by the DV's amount, spread over the lines of the regional RFA/LAA it draws on. Refused when a line
     * would have more paid than committed.
     */
    public function regionDisburse(int $allocationId, float $amount): array
    {
        return $this->applyRegionDisbursement($allocationId, round($amount, 2), 1);
    }

    /** Undoes regionDisburse() (the DV was cancelled after release). */
    public function regionReverseDisbursement(int $allocationId, float $amount): array
    {
        return $this->applyRegionDisbursement($allocationId, round($amount, 2), -1);
    }

    private function applyRegionDisbursement(int $allocationId, float $amount, int $sign): array
    {
        if ($amount <= 0) {
            return ['success' => true];
        }
        $shares = $this->regionShares($allocationId, $amount);
        if (!$shares) {
            return ['success' => false, 'message' => "Request #{$allocationId} has no regional obligation to pay against."];
        }
        foreach ($shares as $lineItemId => $share) {
            App\ExecuteRow("SELECT 1 FROM {$this->table} WHERE budget_line_item_id = {$lineItemId} FOR UPDATE", 'DB');
            $line = App\ExecuteRow("SELECT region_obligation, region_disbursement FROM {$this->table} WHERE budget_line_item_id = {$lineItemId}", 'DB');
            if (!$line) {
                return ['success' => false, 'message' => "Budget line item #{$lineItemId} no longer exists."];
            }
            $next = round((float) $line['region_disbursement'] + $sign * $share, 2);
            if ($next > round((float) $line['region_obligation'], 2) + 0.004) {
                return ['success' => false, 'message' => "Payments on budget line item #{$lineItemId} would be more than the region has committed there."];
            }
            App\Execute(
                "UPDATE {$this->table} SET region_disbursement = GREATEST(0, {$next}) WHERE budget_line_item_id = {$lineItemId}",
                'DB'
            );
        }

        return ['success' => true];
    }

    /**
     * Recomputes region_obligation (from the office = 'region' 'converted' earmark rows) and region_disbursement (from the Released DVs of those RFA/LAAs,
     * spread by each line's share of the DV) and returns every line where a stored column differs. Read-only; a column nothing writes is the only
     * way these can drift, and this is how to find out.
     */
    public function reconcileRegionColumns(): array
    {
        return App\ExecuteRows(
            "WITH ob AS (
                 SELECT e.budget_line_item_id, SUM(e.amount) AS amount
                 FROM {$this->tableEarmark} e
                 JOIN {$this->tableBudgetAllocation} a ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL
                 WHERE e.office = 'region' AND e.status = 'converted'
                 GROUP BY e.budget_line_item_id
             ), dv AS (
                 SELECT e.budget_line_item_id,
                        SUM(d.gross_amount * e.amount / NULLIF(tot.total, 0)) AS amount
                 FROM {$this->tableEarmark} e
                 JOIN {$this->tableBudgetAllocation} a ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL AND a.dv_id IS NOT NULL
                 JOIN fims.disbursement_vouchers d ON d.dv_id = a.dv_id
                 JOIN fims.settings_status ds ON ds.id = d.status_id AND UPPER(ds.name) = 'RELEASED'
                 JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total
                         FROM {$this->tableEarmark} e2
                         JOIN {$this->tableBudgetAllocation} a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL
                        WHERE e2.office = 'region' AND e2.status = 'converted' AND a2.dv_id IS NOT NULL
                        GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
                 WHERE e.office = 'region' AND e.status = 'converted'
                 GROUP BY e.budget_line_item_id
             )
             SELECT li.budget_line_item_id,
                    li.region_obligation, ROUND(COALESCE(ob.amount, 0), 2) AS expected_obligation,
                    li.region_disbursement, ROUND(COALESCE(dv.amount, 0), 2) AS expected_disbursement
             FROM {$this->table} li
             LEFT JOIN ob ON ob.budget_line_item_id = li.budget_line_item_id
             LEFT JOIN dv ON dv.budget_line_item_id = li.budget_line_item_id
             WHERE li.region_obligation <> ROUND(COALESCE(ob.amount, 0), 2)
                OR li.region_disbursement <> ROUND(COALESCE(dv.amount, 0), 2)
             ORDER BY li.budget_line_item_id",
            'DB'
        ) ?: [];
    }
}
