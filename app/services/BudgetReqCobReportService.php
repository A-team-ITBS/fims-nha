<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Budget Request "Export to Excel" / "Preview and Print" -> the layout picker's modes (self::MODES): a real
 * .xlsx (report(), format='xlsx') or PDF (format='pdf', via GlobalService::renderPdf()) for each, built
 * from the budget_req / budget_line_items tables directly (the SAME source readone/budget-req-readone.php's
 * "View as COB" modal reads via BGR_API + '/all') — NOT CobService's Approved-only COB Monitoring data, since
 * this runs from the Budget Request / Budget Proposal list on whatever requests exist, any status, same as the
 * on-screen modal. Both formats share the same model per mode (buildRegion()/buildProgram()/
 * buildProgramSummary()/buildDetailed()/buildComponent()) — the xlsx* / html* methods only differ in how that
 * model is laid out (an XlsxWriter sheet vs. a plain HTML table), so they can never disagree on a number.
 *
 * "Project"/"Program"/"Detailed" share the SAME structural CO vs. COE split and the SAME Proposed/Amendment/
 * Approved/Amended money columns (full pesos, 2 decimals); they differ only in what the CAPITAL OUTLAY section
 * groups by and how deep it goes:
 *
 *   "Program" (buildProgramSummary/xlsxProgramSummary) — one rolled-up TOTAL row per Program, no Sub-Program/
 *     Project drill-down. Reached from the picker's "Per Program" card, as the shallower of its two choices.
 *   "Project" (buildProgram/xlsxProgram) — the full tree: one row per Program, one per Sub-Program under it,
 *     one per Project under that, each indented one level deeper. Matches the supplied "per project.xlsx"
 *     template's row order/labels — its own "AVAILABLE BUDGET" column and its PROGRAM/SUB-PROGRAM/PROJECT rows'
 *     literal text are NOT reproduced: those three rows are read as a style guide for the indentation the real,
 *     dynamic rows below them should use, not as data of their own. No region axis at all — scoped directly by
 *     $scopeRcId, same as everything else here. Reached from the picker's "Per Program" card, as the deeper of
 *     its two choices (these build/xlsx/html method names predate the Project/Program split and kept their
 *     original names — only the mode key/label changed).
 *   "Detailed" (buildDetailed/xlsxDetailed) — one level deeper than "Project": each Project's own chart-of-
 *     accounts line items, and the CORPORATE OPERATING EXPENDITURE section itemized by PS/MOOE/Other group
 *     instead of just its subtotal.
 *
 * "Per Component" (buildComponent) and "Per Region" (buildRegion) are a DIFFERENT shape entirely — DBM
 * submission reports grouping CO lines by their own stored Component/Sub-Component instead of Region/Program,
 * with Proposed Budget/Beginning Balance/New Funds/Accounts Payable columns (in Millions, 3 decimals) instead
 * of the four above. They share the SAME CAPITAL OUTLAY (PROJECT RELATED + OTHER CAPITAL OUTLAY) / COE tree;
 * "Per Region" differs only in how its "Project Development" row breaks down (by Regional office instead of by
 * New Works/Carry-over Works) — see buildComponent()'s own doc comment for the full tree and buildRegion()'s
 * for what it changes (buildProgramSummary() does the same with a Program tree).
 *
 * CO vs. COE: budget_line_items.budget_req_project_id IS NOT NULL (tied to a Project) = CO, IS NULL (headless) =
 * COE — the SAME structural rule BudgetReqService itself uses to split a header's lines into its programs/projects
 * vs. its headless coe_line_items — NOT an account-code prefix (that's CobService's own rule, for a different,
 * Approved-only COB Monitoring dataset; conflating the two under-counts every CO line whose account code doesn't
 * happen to start with '1'). The account-code prefix IS used, correctly, for the Personnel Services / MOOE
 * sub-split WITHIN the already-headless COE lines (coeBreakdown()) — same rule bgrv_deriveExpenseClass() uses for
 * that same purpose on the "View as COB" modal; a COE line matching neither prefix still counts toward the COE
 * total, just not its own Personnel Services / MOOE row — same as that modal's own behaviour.
 *
 * Four money columns per row (HTML only — xlsx still shows just Proposed/Approved, Amended Amount left
 * commented out there too; see xlsxCommon()'s amountRow()/xlsxHeader()):
 *   Proposed    budget_line_items.proposed_amount  — the office's own original ask
 *   Amendment   budget_line_items.adjustment       — the net adjustment an approved Budget Revision/
 *               Realignment has applied (0 until one is approved; carries its own sign — negative for
 *               a cut, positive for an increase)
 *   Approved    budget_line_items.suggested_amount — Budget Processing's figure (0 until For Endorsement;
 *               STABLE afterwards — see BudgetLineBalanceSql's class doc — no CBA/RFA/LAA or Budget
 *               Revision ever moves it again)
 *   Amended     budget_line_items.revised_amount   — GENERATED by the table as suggested_amount + adjustment
 *               ("54 - budget_line_items_revised_amount_generated.sql"); still hidden in both formats
 * These are the same figures the "View as COB" modal shows (bgrv_cobCollect's proposed/adjustment/
 * revised — its Amendment is that same adjustment, its Amended Amount that same revised_amount), just
 * without that modal's old "suggested, else proposed" display fallback (bgrv_approvedAmount, since
 * removed) — Approved here is exactly suggested_amount, 0 when Budget Processing has not endorsed yet.
 */
class BudgetReqCobReportService
{
    private string $tableBudgetReq = 'fims.budget_req';
    private string $tableLineItems = 'fims.budget_line_items';
    private string $tableBudgetReqProgram = 'fims.budget_req_program';
    private string $tableBudgetReqProject = 'fims.budget_req_project';
    private string $tableProgram = 'fims.program';
    private string $tableSubProgram = 'fims.sub_program';
    private string $tableProject = 'fims.project';
    private string $tableComponentType = 'fims.component_type';
    private string $tableSubComponentType = 'fims.sub_component_type';

    /** Header fill (RGB, no '#') — the same navy CobReportService::xlsx() uses, for a consistent look across the app's Excel exports. */
    private const HEAD = '1F497D';
    private const TOTAL_FILL = 'D9D9D9';
    private const LINE = 'D9D9D9';
    private const NUM_FMT = '#,##0.00;(#,##0.00);"-"';
    // "Per Component" only — its own four columns are shown in Millions (see buildComponent()'s own doc
    // comment), three decimals instead of every other mode's two.
    private const NUM_FMT_MILLIONS = '#,##0.000;(#,##0.000);"-"';
    private const MILLION = 1_000_000.0;

    private static function str(string $v): string
    {
        return App\QuotedValue($v, DataType::STRING, 'DB');
    }

    /** @param string[] $ids */
    private static function inList(array $ids): string
    {
        return implode(', ', array_map(fn ($id) => self::str((string) $id), $ids ?: ['']));
    }

    /** One SUM() row's three amounts, cast to float — proposed/approved/amended. */
    private static function amt(array $row): array
    {
        return ['proposed' => (float) $row['proposed'], 'amendment' => (float) $row['amendment'], 'approved' => (float) $row['approved'], 'amended' => (float) $row['amended']];
    }

    private static function zero(): array
    {
        return ['proposed' => 0.0, 'amendment' => 0.0, 'approved' => 0.0, 'amended' => 0.0];
    }

    /** "Per Component" only — its own four columns (proposed_budget/beginning_balance/new_funds/
     *  accounts_payable, see buildComponent()'s own doc comment), parallel to amt()/zero() above. */
    private static function amtComponent(array $row): array
    {
        return [
            'proposed_budget' => (float) $row['proposed_budget'],
            'beginning_balance' => (float) $row['beginning_balance'],
            'new_funds' => (float) $row['new_funds'],
            'accounts_payable' => (float) $row['accounts_payable'],
        ];
    }

    private static function zeroComponent(): array
    {
        return ['proposed_budget' => 0.0, 'beginning_balance' => 0.0, 'new_funds' => 0.0, 'accounts_payable' => 0.0];
    }

    private static function addComponent(array $a, array $b): array
    {
        return [
            'proposed_budget' => $a['proposed_budget'] + $b['proposed_budget'],
            'beginning_balance' => $a['beginning_balance'] + $b['beginning_balance'],
            'new_funds' => $a['new_funds'] + $b['new_funds'],
            'accounts_payable' => $a['accounts_payable'] + $b['accounts_payable'],
        ];
    }

    // -------------------------------------------------------------------------
    // Shared: Corporate Operating Expenditure (same for both reports)
    // -------------------------------------------------------------------------

    /**
     * ' AND li.supplemental_revision_id IS NULL' — this is the PROPOSAL report ("Export to Excel" / "Preview and Print" of View Proposal), so the lines of the projects added by approved
     * SUPPLEMENTAL budget revisions (tagged, 03 - alter_table/63) are left out of every CO query below. '' on a database that has not had that column yet (nothing is tagged there).
     * A COE line is headless and never tagged, so the COE queries need no filter.
     */
    private function noSuppSql(): string
    {
        return BudgetReqService::excludeSupplemental(true) ? ' AND li.supplemental_revision_id IS NULL' : '';
    }

    /**
     * Every headless line (budget_req_project_id IS NULL), sub-classified PS ('5-01…') / MOOE ('5-02…') by
     * account code. $fyWhere / $scopeWhere are the already-built ' AND br.xxx = …' fragments (possibly '').
     *
     * @return array{ps: array, mooe: array, total: array}
     */
    private function coeBreakdown(string $fyWhere, string $scopeWhere): array
    {
        $rows = App\ExecuteRows(
            "SELECT CASE WHEN coa.account_code LIKE '5-01%' THEN 'PS' WHEN coa.account_code LIKE '5-02%' THEN 'MOOE' ELSE 'OTHER' END AS cls,
                    COALESCE(SUM(li.proposed_amount), 0) AS proposed,
                    COALESCE(SUM(li.adjustment), 0) AS amendment,
                    COALESCE(SUM(li.suggested_amount), 0) AS approved,
                    COALESCE(SUM(li.revised_amount), 0) AS amended
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = li.account_id
             WHERE li.budget_req_project_id IS NULL{$fyWhere}{$scopeWhere}
             GROUP BY CASE WHEN coa.account_code LIKE '5-01%' THEN 'PS' WHEN coa.account_code LIKE '5-02%' THEN 'MOOE' ELSE 'OTHER' END",
            'DB'
        ) ?: [];

        $ps = self::zero();
        $mooe = self::zero();
        $total = self::zero();
        foreach ($rows as $row) {
            $a = self::amt($row);
            if ($row['cls'] === 'PS') {
                $ps = $a;
            } elseif ($row['cls'] === 'MOOE') {
                $mooe = $a;
            }
            foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                $total[$k] += $a[$k];
            }
        }

        return ['ps' => $ps, 'mooe' => $mooe, 'total' => $total];
    }

    /**
     * "Per Component" only — same headless-line rule and account-code PS/MOOE split as coeBreakdown()
     * above, but its own four columns (proposed_budget/beginning_balance/new_funds/accounts_payable)
     * instead of proposed/amendment/approved/amended. COE line items don't collect their own Source of
     * Fund yet (only the regular CO flow's form/budget-req-form.php does — see
     * BudgetLineItemService::SOURCE_OF_FUND_OPTIONS), so beginning_balance/new_funds/accounts_payable
     * are always 0 here for now; proposed_budget is still each COE line's real total.
     *
     * @return array{ps: array, mooe: array, total: array}
     */
    private function coeComponentBreakdown(string $fyWhere, string $scopeWhere): array
    {
        $rows = App\ExecuteRows(
            "SELECT CASE WHEN coa.account_code LIKE '5-01%' THEN 'PS' WHEN coa.account_code LIKE '5-02%' THEN 'MOOE' ELSE 'OTHER' END AS cls,
                    COALESCE(SUM(li.proposed_amount), 0) AS proposed_budget,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'BEGINNING BALANCE'), 0) AS beginning_balance,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'NEW FUNDS'), 0) AS new_funds,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'ACCOUNTS PAYABLE'), 0) AS accounts_payable
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = li.account_id
             WHERE li.budget_req_project_id IS NULL{$fyWhere}{$scopeWhere}
             GROUP BY CASE WHEN coa.account_code LIKE '5-01%' THEN 'PS' WHEN coa.account_code LIKE '5-02%' THEN 'MOOE' ELSE 'OTHER' END",
            'DB'
        ) ?: [];

        $ps = self::zeroComponent();
        $mooe = self::zeroComponent();
        $total = self::zeroComponent();
        foreach ($rows as $row) {
            $a = self::amtComponent($row);
            if ($row['cls'] === 'PS') {
                $ps = $a;
            } elseif ($row['cls'] === 'MOOE') {
                $mooe = $a;
            }
            $total = self::addComponent($total, $a);
        }

        return ['ps' => $ps, 'mooe' => $mooe, 'total' => $total];
    }

    /**
     * The CAPITAL OUTLAY (by Component/Sub-Component) + COE (PS/MOOE) breakdown behind "Per Component"
     * (buildComponent() — the only caller). $fyWhere / $scopeWhere are the already-built
     * ' AND br.xxx = …' fragments (possibly '').
     *
     * Row tree (labels exactly as shown — see xlsxComponent()/htmlComponentBreakdownRows()):
     *   CAPITAL OUTLAY                              every CO line
     *     PROJECT RELATED                           component_type.name = 'CAPITAL OUTLAY'
     *       Project Development                     synthetic subtotal — the next two rows
     *         New Works                             sub_component_type.name = 'PROJECT DEVELOPMENT - NEW WORKS'
     *         Carry-over Works                      'PROJECT DEVELOPMENT - CARRY-OVER WORKS'
     *       Housing Support                         'HOUSING SUPPORT'
     *       Land Acquisition/Assembly                'LAND ACQUISITION/ASSEMBLY'
     *       Other Project Related Capital Outlay     'OTHER PROJECT RELATED CAPITAL OUTLAY'
     *       Unclassified                             anything else under this Component — hidden if zero
     *     OTHER CAPITAL OUTLAY                      component_type.name = 'OTHER-CAPITAL OUTLAY'
     *       NHA Building Construction and Repair     'NHA BUILDING CONSTRUCTION AND REPAIR'
     *       Equipment Outlay                         'EQUIPMENT OUTLAY'
     *       Unclassified                             hidden if zero
     *     Unclassified                               no Component picked (a line saved before this field
     *                                                 existed) or a name this split doesn't recognize —
     *                                                 hidden if zero; keeps the grand total reconciling regardless
     *   COE                                         li.budget_req_project_id IS NULL (same headless rule
     *                                                 every other mode here uses)
     *     Personnel Services / MOOE                 same account-code-prefix split as coeBreakdown() —
     *                                                 see coeComponentBreakdown()'s own doc comment for
     *                                                 why their Beginning Balance/New Funds/Accounts
     *                                                 Payable always show 0 for now
     *
     * @return array{grand: array, capital_outlay_total: array, project_related_total: array,
     *               project_development: array, project_related: array, other_capital_outlay_total: array,
     *               other_capital_outlay: array, capital_unclassified: array, coe_total: array, ps: array,
     *               mooe: array}
     */
    private function componentBreakdown(string $fyWhere, string $scopeWhere): array
    {
        $rows = App\ExecuteRows(
            "SELECT ct.name AS component_name, sct.name AS sub_component_name,
                    COALESCE(SUM(li.proposed_amount), 0) AS proposed_budget,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'BEGINNING BALANCE'), 0) AS beginning_balance,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'NEW FUNDS'), 0) AS new_funds,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'ACCOUNTS PAYABLE'), 0) AS accounts_payable
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
             JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
             LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
             LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
             WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
             GROUP BY ct.name, sct.name",
            'DB'
        ) ?: [];

        $projectRelated = [
            'New Works' => self::zeroComponent(),
            'Carry-over Works' => self::zeroComponent(),
            'Housing Support' => self::zeroComponent(),
            'Land Acquisition/Assembly' => self::zeroComponent(),
            'Other Project Related Capital Outlay' => self::zeroComponent(),
            'Unclassified' => self::zeroComponent(),
        ];
        $otherCapitalOutlay = [
            'NHA Building Construction and Repair' => self::zeroComponent(),
            'Equipment Outlay' => self::zeroComponent(),
            'Unclassified' => self::zeroComponent(),
        ];
        $capitalUnclassified = self::zeroComponent();

        foreach ($rows as $row) {
            $a = self::amtComponent($row);
            $componentName = strtoupper(trim((string) ($row['component_name'] ?? '')));
            $subComponentName = strtoupper(trim((string) ($row['sub_component_name'] ?? '')));

            if ($componentName === 'CAPITAL OUTLAY') {
                $key = match ($subComponentName) {
                    'PROJECT DEVELOPMENT - NEW WORKS' => 'New Works',
                    'PROJECT DEVELOPMENT - CARRY-OVER WORKS' => 'Carry-over Works',
                    'HOUSING SUPPORT' => 'Housing Support',
                    'LAND ACQUISITION/ASSEMBLY' => 'Land Acquisition/Assembly',
                    'OTHER PROJECT RELATED CAPITAL OUTLAY' => 'Other Project Related Capital Outlay',
                    default => 'Unclassified',
                };
                $projectRelated[$key] = self::addComponent($projectRelated[$key], $a);
            } elseif ($componentName === 'OTHER-CAPITAL OUTLAY') {
                $key = match ($subComponentName) {
                    'NHA BUILDING CONSTRUCTION AND REPAIR' => 'NHA Building Construction and Repair',
                    'EQUIPMENT OUTLAY' => 'Equipment Outlay',
                    default => 'Unclassified',
                };
                $otherCapitalOutlay[$key] = self::addComponent($otherCapitalOutlay[$key], $a);
            } else {
                // No Component picked (a line saved before this field existed) or a name this split
                // doesn't recognize — still counted toward the grand total, just under its own
                // catch-all so nothing silently vanishes from the total.
                $capitalUnclassified = self::addComponent($capitalUnclassified, $a);
            }
        }

        $sumOf = function (array $rows): array {
            $total = self::zeroComponent();
            foreach ($rows as $row) {
                $total = self::addComponent($total, $row);
            }

            return $total;
        };

        $projectDevelopment = self::addComponent($projectRelated['New Works'], $projectRelated['Carry-over Works']);
        $projectRelatedTotal = $sumOf($projectRelated);
        $otherCapitalOutlayTotal = $sumOf($otherCapitalOutlay);
        $capitalOutlayTotal = self::addComponent(self::addComponent($projectRelatedTotal, $otherCapitalOutlayTotal), $capitalUnclassified);

        $coe = $this->coeComponentBreakdown($fyWhere, $scopeWhere);
        $grand = self::addComponent($capitalOutlayTotal, $coe['total']);

        return [
            'grand' => $grand,
            'capital_outlay_total' => $capitalOutlayTotal,
            'project_related_total' => $projectRelatedTotal,
            'project_development' => $projectDevelopment,
            'project_related' => $projectRelated,
            'other_capital_outlay_total' => $otherCapitalOutlayTotal,
            'other_capital_outlay' => $otherCapitalOutlay,
            'capital_unclassified' => $capitalUnclassified,
            'coe_total' => $coe['total'],
            'ps' => $coe['ps'],
            'mooe' => $coe['mooe'],
        ];
    }

    /**
     * Every CAPITAL OUTLAY line EXCEPT Project Development's own two Sub-Components (New Works / Carry-over
     * Works) — those are what "Per Program" and "Per Region" each break down their own way (by Program tree /
     * by Regional office), so both models call this for everything else. Same categorization as
     * componentBreakdown() (Component/Sub-Component NAME, not an account-code prefix); $fyWhere /
     * $scopeWhere are the already-built ' AND br.xxx = …' fragments (possibly '').
     *
     * @return array{project_related_other: array, other_capital_outlay: array, capital_unclassified: array}
     */
    private function capitalOutlayExceptProjectDevelopment(string $fyWhere, string $scopeWhere): array
    {
        $rows = App\ExecuteRows(
            "SELECT ct.name AS component_name, sct.name AS sub_component_name,
                    COALESCE(SUM(li.proposed_amount), 0) AS proposed_budget,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'BEGINNING BALANCE'), 0) AS beginning_balance,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'NEW FUNDS'), 0) AS new_funds,
                    COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'ACCOUNTS PAYABLE'), 0) AS accounts_payable
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
             JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
             LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
             LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
             WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
               AND COALESCE(UPPER(sct.name), '') NOT IN ('PROJECT DEVELOPMENT - NEW WORKS', 'PROJECT DEVELOPMENT - CARRY-OVER WORKS')
             GROUP BY ct.name, sct.name",
            'DB'
        ) ?: [];

        $projectRelatedOther = [
            'Housing Support' => self::zeroComponent(),
            'Land Acquisition/Assembly' => self::zeroComponent(),
            'Other Project Related Capital Outlay' => self::zeroComponent(),
            'Unclassified' => self::zeroComponent(),
        ];
        $otherCapitalOutlay = [
            'NHA Building Construction and Repair' => self::zeroComponent(),
            'Equipment Outlay' => self::zeroComponent(),
            'Unclassified' => self::zeroComponent(),
        ];
        $capitalUnclassified = self::zeroComponent();

        foreach ($rows as $row) {
            $a = self::amtComponent($row);
            $componentName = strtoupper(trim((string) ($row['component_name'] ?? '')));
            $subComponentName = strtoupper(trim((string) ($row['sub_component_name'] ?? '')));

            if ($componentName === 'CAPITAL OUTLAY') {
                $key = match ($subComponentName) {
                    'HOUSING SUPPORT' => 'Housing Support',
                    'LAND ACQUISITION/ASSEMBLY' => 'Land Acquisition/Assembly',
                    'OTHER PROJECT RELATED CAPITAL OUTLAY' => 'Other Project Related Capital Outlay',
                    default => 'Unclassified',
                };
                $projectRelatedOther[$key] = self::addComponent($projectRelatedOther[$key], $a);
            } elseif ($componentName === 'OTHER-CAPITAL OUTLAY') {
                $key = match ($subComponentName) {
                    'NHA BUILDING CONSTRUCTION AND REPAIR' => 'NHA Building Construction and Repair',
                    'EQUIPMENT OUTLAY' => 'Equipment Outlay',
                    default => 'Unclassified',
                };
                $otherCapitalOutlay[$key] = self::addComponent($otherCapitalOutlay[$key], $a);
            } else {
                // No Component picked (a line saved before this field existed) or a name this split
                // doesn't recognize — still counted toward the grand total, just under its own catch-all.
                $capitalUnclassified = self::addComponent($capitalUnclassified, $a);
            }
        }

        return [
            'project_related_other' => $projectRelatedOther,
            'other_capital_outlay' => $otherCapitalOutlay,
            'capital_unclassified' => $capitalUnclassified,
        ];
    }

    // -------------------------------------------------------------------------
    // Consolidated (Detailed, once per Regional office) — model
    // -------------------------------------------------------------------------

    /**
     * "Consolidated" (the Detailed card's "All Regions (Consolidated)") — the SAME report as "Detailed" (detailedBreakdown() — Particulars/Proposed Amount/
     * Amendment/Approved Amount, full Program -> Sub-Program -> Project tree, COE itemized by real account
     * code), run ONCE PER Regional office instead of once across whatever scope is in effect — each region
     * gets its own section (xlsxConsolidated()/htmlConsolidated()), led by its own regionTitleFromName() heading. A
     * region's own section is its own requests PLUS every descendant office's (its Districts, via
     * parent_rc_id — any depth).
     *
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC), as resolved by
     *                          GlobalService::resolveBudgetReqRcFilter() — same convention as /budget_req/all
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildConsolidated(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';

            // Every Regional office the caller may see (rc_code order, same list/order the previous "Per
            // Region" report used).
            $regionWhere = "WHERE office_type = 'Regional'".($scopeIds !== null ? ' AND rc_id IN ('.self::inList($scopeIds).')' : '');
            $regions = App\ExecuteRows(
                "SELECT rc_id, rc_name FROM fims.responsibility_code {$regionWhere} ORDER BY rc_code ASC NULLS LAST, rc_name ASC",
                'DB'
            ) ?: [];

            // One full detailedBreakdown() PER region, scoped to that region's own descendant closure
            // (getRcIdsInScope() walks parent_rc_id DOWN from the region's own rc_id, so this is the
            // region itself plus every District under it) — not intersected with the caller's own scope
            // again: $regions above is already limited to it, so only a region the caller may see ever
            // reaches this loop in the first place.
            $regionSections = [];
            foreach ($regions as $rg) {
                $rgIds = GlobalService::getRcIdsInScope((string) $rg['rc_id']) ?: [(string) $rg['rc_id']];
                $rgScopeWhere = ' AND br.rc_id IN ('.self::inList($rgIds).')';
                $regionSections[] = [
                    'title' => self::regionTitleFromName((string) $rg['rc_name']),
                ] + $this->detailedBreakdown($fyWhere, $rgScopeWhere);
            }

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
                'regions' => $regionSections,
            ]];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildConsolidated '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Consolidated report.'];
        }
    }

    /**
     * One xlsxHeader() + xlsxDetailedRows() block PER region (buildConsolidated() — see its own doc comment),
     * each led by its own section-title row (xlsxHeader()'s own $title param) in place of the usual bare
     * FY/date label, with a blank gap row before every region after the first. Same Proposed/Amendment/
     * Approved columns xlsxDetailed() uses (NOT the Millions-based four-column shape xlsxComponent() uses)
     * — this report IS "Detailed", just repeated once per region.
     */
    public function xlsxConsolidated(array $m): string
    {
        $x = new XlsxWriter('Consolidated');
        [$s, $amountRow] = $this->xlsxCommon($x);

        $sLabelLvl = [];
        foreach ([1, 2, 3, 4] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT]);

        $r = 0;
        foreach ($m['regions'] as $i => $rg) {
            if ($i > 0) {
                $x->rowHeight($r++, 10);   // gap row between one region's section and the next
            }
            $r = $this->xlsxHeader($x, $m, $s, $r, $rg['title']);
            $this->xlsxDetailedRows($r, $rg, $amountRow, $s, $sLabelLvl, $sNum);
        }

        $this->xlsxColWidths($x, 60);

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // Per Region — model
    // -------------------------------------------------------------------------

    /**
     * How each Regional office is labelled on the "Per Region" report, in the order it prints — the NCR
     * sectors first (East, West, North, South), then Region I/CAR through XIII, matching the DBM
     * submission template. Keyed by responsibility_code.rc_id (the seed's 'NES'/'R01'/… — see
     * 04 - seed_data/03 - fims_responsibility_code.sql). A Regional office missing from here (one added
     * later) still prints, after these, labelled from its own rc_name (see regionRowLabel()).
     */
    private const REGION_ROW_LABELS = [
        'NES' => 'East Sector',
        'NWS' => 'West Sector',
        'NNS' => 'North Sector',
        'NSS' => 'South Sector',
        'R01' => 'Region I/CAR',
        'R02' => 'Region II',
        'R03' => 'Region III',
        'R04' => 'Region IV',
        'R05' => 'Region V',
        'R06' => 'Region VI',
        'R07' => 'Region VII',
        'R08' => 'Region VIII',
        'R09' => 'Region IX/ARMM',
        'R10' => 'Region X',
        'R11' => 'Region XI',
        'R12' => 'Region XII',
        'R13' => 'Region XIII',
    ];

    /** A Regional office's row label: its REGION_ROW_LABELS entry, else its own rc_name minus a trailing "Regional Office". */
    private static function regionRowLabel(string $rcId, string $rcName): string
    {
        return self::REGION_ROW_LABELS[$rcId]
            ?? (trim((string) preg_replace('/\s*-?\s*Regional Office\s*$/i', '', $rcName)) ?: $rcId);
    }

    /**
     * Each region's own "REGION {n} - APPROVED CORPORATE OPERATING BUDGET" section heading — same phrasing
     * buildDetailed() uses for its own region_title once a single region is picked there. rc_code is an
     * unrelated long numeric string (e.g. "35-074-0000009-000", not a short "R09" one), so the label comes
     * off rc_name instead — every Regional office's own name ends in some form of "Regional Office" (see
     * seed data _assets/sql/01 - fims/04 - seed_data/03 - fims_responsibility_code.sql: "Region 9 -
     * Regional Office", "Region 3 Regional Office" — no dash at all for R01-R07, "NCR North Sector-
     * Regional Office" — no space before ITS dash), so splitting on a fixed separator breaks on at least
     * one of the 17 real rows. Stripping that trailing "Regional Office" (plus whatever, if anything,
     * precedes it) off the END instead handles all 17 the same way.
     */
    private static function regionTitleFromName(string $rcName): string
    {
        $label = trim((string) preg_replace('/\s*-?\s*Regional Office\s*$/i', '', $rcName)) ?: 'REGION';

        return strtoupper($label).' - APPROVED CORPORATE OPERATING BUDGET';
    }

    /**
     * "Per Region" — a DBM submission report, same shape as "Per Component"/"Program" (see buildComponent()'s
     * own doc comment): CAPITAL OUTLAY = PROJECT RELATED + OTHER CAPITAL OUTLAY, COE separate, Proposed
     * Budget/Beginning Balance/New Funds/Accounts Payable columns in Millions. "Project Development" is what
     * breaks down — by REGIONAL OFFICE (one row per Regional office, REGION_ROW_LABELS order: NCR East/West/
     * North/South Sector, then Region I/CAR … XIII) instead of by New Works/Carry-over Works or Program tree.
     * Every other row (Housing Support, Land Acquisition/Assembly, Other Project Related Capital Outlay,
     * OTHER CAPITAL OUTLAY's own rows, COE's Personnel Services/MOOE) is one flat consolidated total, same as
     * buildComponent()/buildProgramSummary().
     *
     * A region's own row = its own requests PLUS every descendant office's (its Districts, via parent_rc_id —
     * any depth). A Project Development line filed by an office under NO Regional office (a Central Office
     * department) is kept in its own "Central Office / Others" row — hidden when zero — so Project
     * Development, and therefore TOTAL, still reconcile with the other consolidated modes.
     *
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC), as resolved by
     *                          GlobalService::resolveBudgetReqRcFilter() — same convention as /budget_req/all
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildRegion(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';
            $scopeWhere = $scopeIds !== null ? ' AND br.rc_id IN ('.self::inList($scopeIds).')' : '';

            ['project_related_other' => $projectRelatedOther, 'other_capital_outlay' => $otherCapitalOutlay, 'capital_unclassified' => $capitalUnclassified]
                = $this->capitalOutlayExceptProjectDevelopment($fyWhere, $scopeWhere);

            // Every office's parent + type, once — each Project Development line below is attributed to the
            // nearest Regional office at or above the office that filed it (climbing parent_rc_id).
            $offices = [];
            foreach ((App\ExecuteRows('SELECT rc_id, rc_name, parent_rc_id, office_type FROM fims.responsibility_code', 'DB') ?: []) as $o) {
                $offices[(string) $o['rc_id']] = [
                    'name' => (string) $o['rc_name'],
                    'parent' => ($o['parent_rc_id'] ?? null) !== null ? (string) $o['parent_rc_id'] : null,
                    'regional' => ($o['office_type'] ?? '') === 'Regional',
                ];
            }

            // One row per Regional office the caller may see, seeded at zero so a region with no
            // Project Development still prints (as "-"), in REGION_ROW_LABELS order (unknown ones last, by rc_id).
            $order = array_flip(array_keys(self::REGION_ROW_LABELS));
            $regionIds = array_keys(array_filter($offices, fn ($o, $id) => $o['regional'] && ($scopeIds === null || in_array((string) $id, $scopeIds, true)), ARRAY_FILTER_USE_BOTH));
            usort($regionIds, fn ($a, $b) => [$order[$a] ?? PHP_INT_MAX, $a] <=> [$order[$b] ?? PHP_INT_MAX, $b]);
            $regions = [];
            foreach ($regionIds as $id) {
                $regions[$id] = ['label' => self::regionRowLabel((string) $id, $offices[$id]['name'])] + self::zeroComponent();
            }
            $centralOffice = ['label' => 'Central Office / Others'] + self::zeroComponent();

            $pdRows = App\ExecuteRows(
                "SELECT br.rc_id,
                        COALESCE(SUM(li.proposed_amount), 0) AS proposed_budget,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'BEGINNING BALANCE'), 0) AS beginning_balance,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'NEW FUNDS'), 0) AS new_funds,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'ACCOUNTS PAYABLE'), 0) AS accounts_payable
                 FROM {$this->tableLineItems} li
                 JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
                 JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
                 JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
                 LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
                 LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
                 WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
                   AND UPPER(ct.name) = 'CAPITAL OUTLAY'
                   AND UPPER(sct.name) IN ('PROJECT DEVELOPMENT - NEW WORKS', 'PROJECT DEVELOPMENT - CARRY-OVER WORKS')
                 GROUP BY br.rc_id",
                'DB'
            ) ?: [];

            $projectDevelopment = self::zeroComponent();
            foreach ($pdRows as $row) {
                $a = self::amtComponent($row);
                $projectDevelopment = self::addComponent($projectDevelopment, $a);

                $id = (string) $row['rc_id'];
                for ($depth = 0; $id !== '' && isset($offices[$id]) && !$offices[$id]['regional'] && $depth < 20; $depth++) {
                    $id = (string) ($offices[$id]['parent'] ?? '');   // guard: a parent_rc_id cycle can't loop forever
                }
                if (isset($regions[$id])) {
                    $regions[$id] = array_merge($regions[$id], self::addComponent($regions[$id], $a));
                } else {
                    $centralOffice = array_merge($centralOffice, self::addComponent($centralOffice, $a));
                }
            }

            $sumOf = function (array $rows): array {
                $total = self::zeroComponent();
                foreach ($rows as $row) {
                    $total = self::addComponent($total, $row);
                }

                return $total;
            };

            $projectRelatedTotal = self::addComponent($projectDevelopment, $sumOf($projectRelatedOther));
            $otherCapitalOutlayTotal = $sumOf($otherCapitalOutlay);
            $capitalOutlayTotal = self::addComponent(self::addComponent($projectRelatedTotal, $otherCapitalOutlayTotal), $capitalUnclassified);

            $coe = $this->coeComponentBreakdown($fyWhere, $scopeWhere);
            $grand = self::addComponent($capitalOutlayTotal, $coe['total']);

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
                'grand' => $grand,
                'capital_outlay_total' => $capitalOutlayTotal,
                'project_related_total' => $projectRelatedTotal,
                'project_development' => $projectDevelopment,
                'regions' => array_values($regions),
                'central_office' => $centralOffice,
                'project_related_other' => $projectRelatedOther,
                'other_capital_outlay_total' => $otherCapitalOutlayTotal,
                'other_capital_outlay' => $otherCapitalOutlay,
                'capital_unclassified' => $capitalUnclassified,
                'coe_total' => $coe['total'],
                'ps' => $coe['ps'],
                'mooe' => $coe['mooe'],
            ]];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildRegion '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Per Region report.'];
        }
    }

    /**
     * Its own header/row layout — same reasoning as xlsxComponent()/xlsxProgramSummary() (this report's own
     * four columns, in Millions, not xlsxCommon()/xlsxHeader()'s Proposed/Approved shape). "Project
     * Development" nests one flat row per Regional office (indent 3) instead of New Works/Carry-over Works.
     */
    public function xlsxRegion(array $m): string
    {
        $x = new XlsxWriter('Per Region');

        $s = [
            'date' => $x->style(['font' => $this->font(['bold' => true, 'color' => self::HEAD])]),
            'th' => $x->style(['font' => $this->font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => self::HEAD, 'border' => 'FFFFFF',
                'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]),
            'labelHead' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'wrap' => true]]),
        ];
        $totalBase = ['font' => $this->font(['bold' => true]), 'fill' => self::TOTAL_FILL, 'border' => self::LINE];
        $s['totalLabel'] = $x->style($totalBase + ['align' => ['h' => 'left', 'v' => 'center']]);
        $s['totalNum'] = $x->style($totalBase + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $s['labelBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center']]);
        $s['numBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $sLabelLvl = [];
        foreach ([1, 2, 3] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);

        $amountRow = function (int &$r, string $label, array $a, int $labelStyle, int $numStyle) use ($x): void {
            $x->set($r, 0, $label, $labelStyle);
            $x->set($r, 1, $a['proposed_budget'] / self::MILLION, $numStyle);
            $x->set($r, 2, $a['beginning_balance'] / self::MILLION, $numStyle);
            $x->set($r, 3, $a['new_funds'] / self::MILLION, $numStyle);
            $x->set($r, 4, $a['accounts_payable'] / self::MILLION, $numStyle);
            $r++;
        };

        $r = 0;
        $x->set($r, 0, $m['fiscal_yr'] !== null ? 'FY '.$m['fiscal_yr'].'   |   '.$m['generated'] : 'All Fiscal Years   |   '.$m['generated'], $s['date']);
        $x->set($r, 1, 'PROPOSED BUDGET (in Millions)', $s['th']);
        $x->set($r, 2, 'BEGINNING BALANCE (in Millions)', $s['th']);
        $x->set($r, 3, 'NEW FUNDS (in Millions)', $s['th']);
        $x->set($r, 4, 'ACCOUNTS PAYABLE (in Millions)', $s['th']);
        $x->rowHeight($r, 32);
        $r++;

        $x->set($r, 0, "REGION/PROGRAM/PROJECT\nLOCATION (City/Municipality)", $s['labelHead']);
        $x->rowHeight($r, 32);
        $r++;

        $x->rowHeight($r++, 8);   // spacer rows, same as every other mode's xlsxHeader()
        $x->rowHeight($r++, 8);

        $amountRow($r, 'TOTAL', $m['grand'], $s['totalLabel'], $s['totalNum']);
        $amountRow($r, 'CAPITAL OUTLAY', $m['capital_outlay_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'PROJECT RELATED', $m['project_related_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'Project Development', $m['project_development'], $sLabelLvl[2], $sNum);
        foreach ($this->regionRows($m) as $rg) {
            $amountRow($r, $rg['label'], $rg, $sLabelLvl[3], $sNum);
        }
        $amountRow($r, 'Housing Support', $m['project_related_other']['Housing Support'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Land Acquisition/Assembly', $m['project_related_other']['Land Acquisition/Assembly'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Other Project Related Capital Outlay', $m['project_related_other']['Other Project Related Capital Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['project_related_other']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['project_related_other']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        $amountRow($r, 'OTHER CAPITAL OUTLAY', $m['other_capital_outlay_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'NHA Building Construction and Repair', $m['other_capital_outlay']['NHA Building Construction and Repair'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Equipment Outlay', $m['other_capital_outlay']['Equipment Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['other_capital_outlay']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        if (abs($m['capital_unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['capital_unclassified'], $sLabelLvl[1], $sNum);
        }
        $amountRow($r, 'COE', $m['coe_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'Personnel Services', $m['ps'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'MOOE', $m['mooe'], $sLabelLvl[1], $sNum);

        $x->colWidth(0, 48);
        $x->colWidth(1, 20);
        $x->colWidth(2, 20);
        $x->colWidth(3, 20);
        $x->colWidth(4, 20);

        return $x->render();
    }

    /** The rows printed under "Project Development" — every Regional office, plus "Central Office / Others" only when it has an amount. */
    private function regionRows(array $m): array
    {
        $rows = $m['regions'];
        if (abs($m['central_office']['proposed_budget']) >= 0.005) {
            $rows[] = $m['central_office'];
        }

        return $rows;
    }

    /** The one "Print COB" entry point every report mode goes through — see MODES below. */
    private const MODES = [
        // 'Per Region' — DBM submission shape (same as 'component'/'program'), "Project Development" broken down by Regional office.
        'region' => ['label' => 'Per Region', 'build' => 'buildRegion', 'xlsx' => 'xlsxRegion', 'html' => 'htmlRegion'],
        // 'Consolidated' — the Detailed card's "All Regions (Consolidated)": the Detailed report once per Regional office.
        'consolidated' => ['label' => 'Consolidated', 'build' => 'buildConsolidated', 'xlsx' => 'xlsxConsolidated', 'html' => 'htmlConsolidated'],
        // 'Project' — Program -> Sub-Program -> Project tree, stopping at the project total. Reuses
        // buildProgram()/xlsxProgram()/htmlProgram() as-is (these predate the Project/Program split and were
        // originally labelled "Per Program" — the method names stayed, only this mode key/label changed).
        'project' => ['label' => 'Project', 'build' => 'buildProgram', 'xlsx' => 'xlsxProgram', 'html' => 'htmlProgram'],
        // 'Program' — a DBM submission report, same shape as 'component'/'region' (see buildComponent()'s
        // own doc comment), except "Project Development" breaks down by the full Program -> Sub-Program ->
        // Project tree instead of New Works/Carry-over Works or Region — see buildProgramSummary()'s own
        // doc comment. Reached from the picker's "Program" card's step 2, as "Program Level" ("Project
        // Level" — mode 'project' above — is untouched, still the old Proposed/Amendment/Approved/Amended
        // shape).
        'program' => ['label' => 'Program', 'build' => 'buildProgramSummary', 'xlsx' => 'xlsxProgramSummary', 'html' => 'htmlProgramSummary'],
        // 'Detailed' — one level deeper than 'project': each Project's own chart-of-accounts line items, and
        // the CORPORATE OPERATING EXPENDITURE section itemized (PS/MOOE/Other groups of line items) instead of
        // just their subtotal.
        'detailed' => ['label' => 'Detailed', 'build' => 'buildDetailed', 'xlsx' => 'xlsxDetailed', 'html' => 'htmlDetailed'],
        // 'Per Component' — a different shape entirely from the four above: CO lines broken down by their
        // own stored Component/Sub-Component instead of Region/Program, and Proposed Budget/Beginning
        // Balance/New Funds/Accounts Payable instead of Proposed/Amendment/Approved/Amended — see
        // buildComponent()'s own doc comment.
        'component' => ['label' => 'Per Component', 'build' => 'buildComponent', 'xlsx' => 'xlsxComponent', 'html' => 'htmlComponent'],
    ];

    /**
     * @param string $mode   one of self::MODES ('region', 'consolidated', 'project', 'program', 'detailed', 'component')
     * @param string $format 'xlsx' (default — "Export to Excel") or 'pdf' ("Preview and Print": rendered via
     *                       GlobalService::renderPdf(), same model/rows as the xlsx — see htmlProgram())
     *
     * @return array{success: bool, filename?: string, mime?: string, data?: string, httpCode?: int, message?: string}
     */
    public function report(string $mode, string $fiscalYr = '', string $scopeRcId = '', string $format = 'xlsx'): array
    {
        if (!isset(self::MODES[$mode])) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'mode must be one of: '.implode(', ', array_keys(self::MODES))];
        }
        if (!in_array($format, ['xlsx', 'pdf'], true)) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'format must be xlsx or pdf.'];
        }
        $cfg = self::MODES[$mode];

        $built = $this->{$cfg['build']}($fiscalYr, $scopeRcId);
        if (!$built['success']) {
            return $built;
        }
        $m = $built['data'];
        $base = 'Budget_Req_'.str_replace(' ', '_', $cfg['label']).($m['fiscal_yr'] !== null ? '_FY'.$m['fiscal_yr'] : '').'_'.date('Ymd');

        try {
            if ($format === 'pdf') {
                $html = $this->{$cfg['html']}($m);
                $bytes = GlobalService::renderPdf($html, 'Legal', 'Helvetica', 'landscape');

                return $bytes === null
                    ? ['success' => false, 'httpCode' => 500, 'message' => 'The '.$cfg['label'].' PDF could not be generated.']
                    : ['success' => true, 'filename' => $base.'.pdf', 'mime' => 'application/pdf', 'data' => base64_encode($bytes)];
            }

            return ['success' => true, 'filename' => $base.'.xlsx', 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'data' => base64_encode($this->{$cfg['xlsx']}($m))];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::report '.$mode.' '.$format.' '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'The '.$cfg['label'].' report could not be generated.'];
        }
    }

    // -------------------------------------------------------------------------
    // Per Program — model
    // -------------------------------------------------------------------------

    /**
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC) — same convention as buildRegion()
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildProgram(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';
            $scopeWhere = $scopeIds !== null ? ' AND br.rc_id IN ('.self::inList($scopeIds).')' : '';

            // CO line items, one row per (Program, Sub-Program, Project) — sub_program_code lives on
            // budget_req_program (a program+sub-program PAIR, not a further-nested table), so the Program /
            // Sub-Program levels come straight off that one row, grouped.
            $rows = App\ExecuteRows(
                "SELECT brp.program_code, pg.program_name,
                        brp.sub_program_code, sp.sub_program_name,
                        bprj.project_code, pj.project_name,
                        COALESCE(SUM(li.proposed_amount), 0) AS proposed,
                        COALESCE(SUM(li.adjustment), 0) AS amendment,
                        COALESCE(SUM(li.suggested_amount), 0) AS approved,
                        COALESCE(SUM(li.revised_amount), 0) AS amended
                 FROM {$this->tableLineItems} li
                 JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
                 JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
                 JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
                 LEFT JOIN {$this->tableProgram} pg ON pg.program_code = brp.program_code
                 LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = brp.sub_program_code
                 LEFT JOIN {$this->tableProject} pj ON pj.project_code = bprj.project_code
                 WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
                 GROUP BY brp.program_code, pg.program_name, brp.sub_program_code, sp.sub_program_name, bprj.project_code, pj.project_name
                 ORDER BY brp.program_code ASC NULLS LAST, brp.sub_program_code ASC NULLS LAST, bprj.project_code ASC NULLS LAST",
                'DB'
            ) ?: [];

            // Flat rows -> nested Program -> Sub-Program -> Project tree, keyed by code while building (so the same
            // Program/Sub-Program recurs across several rows without duplicating its own row), flattened to plain
            // lists below — PHP's own array order preserves the SQL's ORDER BY.
            $programs = [];
            foreach ($rows as $row) {
                $progCode = (string) ($row['program_code'] ?? '');
                $subCode = (string) ($row['sub_program_code'] ?? '');
                $amt = self::amt($row);

                if (!isset($programs[$progCode])) {
                    $programs[$progCode] = [
                        'label' => (string) ($row['program_name'] ?: ($progCode !== '' ? $progCode : 'No Program')),
                    ] + self::zero() + ['subPrograms' => []];
                }
                if (!isset($programs[$progCode]['subPrograms'][$subCode])) {
                    $programs[$progCode]['subPrograms'][$subCode] = [
                        'label' => (string) ($row['sub_program_name'] ?: ($subCode !== '' ? $subCode : 'No Sub-Program')),
                    ] + self::zero() + ['projects' => []];
                }
                $programs[$progCode]['subPrograms'][$subCode]['projects'][] = [
                    'label' => (string) ($row['project_name'] ?: ((string) ($row['project_code'] ?? '') !== '' ? $row['project_code'] : 'Untitled Project')),
                ] + $amt;

                foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                    $programs[$progCode][$k] += $amt[$k];
                    $programs[$progCode]['subPrograms'][$subCode][$k] += $amt[$k];
                }
            }

            $programRows = [];
            $coTotal = self::zero();
            foreach ($programs as $p) {
                $p['subPrograms'] = array_values($p['subPrograms']);
                $programRows[] = $p;
                foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                    $coTotal[$k] += $p[$k];
                }
            }

            $coe = $this->coeBreakdown($fyWhere, $scopeWhere);
            $grand = [
                'proposed' => $coTotal['proposed'] + $coe['total']['proposed'],
                'amendment' => $coTotal['amendment'] + $coe['total']['amendment'],
                'approved' => $coTotal['approved'] + $coe['total']['approved'],
                'amended' => $coTotal['amended'] + $coe['total']['amended'],
            ];

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
                'grand' => $grand,
                'co_total' => $coTotal,
                'coe_total' => $coe['total'],
                'programs' => $programRows,
                'ps' => $coe['ps'],
                'mooe' => $coe['mooe'],
            ]];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildProgram '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Per Program report.'];
        }
    }

    /**
     * The workbook: date + the three amount headers, the Region/Program/Project label, a couple of spacer rows,
     * TOTAL, CAPITAL OUTLAY (+ Program -> Sub-Program -> Project, each one level deeper), CORPORATE OPERATING
     * EXPENDITURE (+ Personnel Services / MOOE).
     */
    public function xlsxProgram(array $m): string
    {
        $x = new XlsxWriter('Per Program');
        [$s, $amountRow] = $this->xlsxCommon($x);

        // One (label) style per indent level — Program (1) -> Sub-Program (2) -> Project (3); Personnel Services /
        // MOOE reuse level 2's indent, same depth as a Sub-Program. One shared number style for all three (the
        // number format/alignment never changes with depth, only the label's indent does).
        $sLabelLvl = [];
        foreach ([1, 2, 3] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT]);

        $r = $this->xlsxHeader($x, $m, $s);

        $amountRow($r, 'TOTAL', $m['grand'], $s['totalLabel'], $s['totalNum']);
        $amountRow($r, 'CAPITAL OUTLAY', $m['co_total'], $s['labelBold'], $s['numBold']);
        foreach ($m['programs'] as $prog) {
            $amountRow($r, $prog['label'], $prog, $sLabelLvl[1], $sNum);
            foreach ($prog['subPrograms'] as $sub) {
                $amountRow($r, $sub['label'], $sub, $sLabelLvl[2], $sNum);
                foreach ($sub['projects'] as $proj) {
                    $amountRow($r, $proj['label'], $proj, $sLabelLvl[3], $sNum);
                }
            }
        }
        $amountRow($r, 'CORPORATE OPERATING EXPENDITURE', $m['coe_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'Personnel Services', $m['ps'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'MOOE', $m['mooe'], $sLabelLvl[2], $sNum);

        $this->xlsxColWidths($x, 60);

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // Program (DBM submission report) — model
    // -------------------------------------------------------------------------

    /**
     * "Per Program" — same shape as buildRegion()/buildComponent() (CAPITAL OUTLAY = PROJECT RELATED +
     * OTHER CAPITAL OUTLAY, COE separate, Proposed Budget/Beginning Balance/New Funds/Accounts Payable
     * columns in Millions), EXCEPT the "Project Development" row breaks down by the EXISTING Program ->
     * Sub-Program -> Project hierarchy (fims.program/fims.sub_program/fims.project — the SAME tree
     * buildProgram()/'project' mode already shows) instead of by New Works/Carry-over Works or Region.
     * Every other row (Housing Support, Land Acquisition/Assembly, Other Project Related Capital Outlay,
     * OTHER CAPITAL OUTLAY's own two rows, COE's Personnel Services/MOOE) stays a single flat total, same
     * as buildComponent()/buildRegion(). Dynamic — whatever Programs/Sub-Programs/Projects actually have
     * budget data show up; none are hardcoded.
     *
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC) — same convention as buildRegion()
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildProgramSummary(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';
            $scopeWhere = $scopeIds !== null ? ' AND br.rc_id IN ('.self::inList($scopeIds).')' : '';

            // Every CAPITAL OUTLAY Sub-Component EXCEPT Project Development (that one's broken down by
            // Program -> Sub-Program -> Project below instead).
            ['project_related_other' => $projectRelatedOther, 'other_capital_outlay' => $otherCapitalOutlay, 'capital_unclassified' => $capitalUnclassified]
                = $this->capitalOutlayExceptProjectDevelopment($fyWhere, $scopeWhere);

            // Project Development, by Program -> Sub-Program -> Project — same nested-tree-building idea
            // as buildProgram() ('project' mode), just this report's own four columns and restricted to
            // Project Development's own two Sub-Components.
            $pdRows = App\ExecuteRows(
                "SELECT brp.program_code, pg.program_name,
                        brp.sub_program_code, sp.sub_program_name,
                        bprj.project_code, pj.project_name,
                        COALESCE(SUM(li.proposed_amount), 0) AS proposed_budget,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'BEGINNING BALANCE'), 0) AS beginning_balance,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'NEW FUNDS'), 0) AS new_funds,
                        COALESCE(SUM(li.proposed_amount) FILTER (WHERE li.source_of_fund = 'ACCOUNTS PAYABLE'), 0) AS accounts_payable
                 FROM {$this->tableLineItems} li
                 JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
                 JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
                 JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
                 LEFT JOIN {$this->tableProgram} pg ON pg.program_code = brp.program_code
                 LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = brp.sub_program_code
                 LEFT JOIN {$this->tableProject} pj ON pj.project_code = bprj.project_code
                 LEFT JOIN {$this->tableComponentType} ct ON ct.component_type_id = li.component_id
                 LEFT JOIN {$this->tableSubComponentType} sct ON sct.sub_component_type_id = li.sub_component_id
                 WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
                   AND UPPER(ct.name) = 'CAPITAL OUTLAY'
                   AND UPPER(sct.name) IN ('PROJECT DEVELOPMENT - NEW WORKS', 'PROJECT DEVELOPMENT - CARRY-OVER WORKS')
                 GROUP BY brp.program_code, pg.program_name, brp.sub_program_code, sp.sub_program_name, bprj.project_code, pj.project_name
                 ORDER BY brp.program_code ASC NULLS LAST, brp.sub_program_code ASC NULLS LAST, bprj.project_code ASC NULLS LAST",
                'DB'
            ) ?: [];

            $programs = [];
            foreach ($pdRows as $row) {
                $progCode = (string) ($row['program_code'] ?? '');
                $subCode = (string) ($row['sub_program_code'] ?? '');
                $a = self::amtComponent($row);

                if (!isset($programs[$progCode])) {
                    $programs[$progCode] = [
                        'label' => (string) ($row['program_name'] ?: ($progCode !== '' ? $progCode : 'No Program')),
                    ] + self::zeroComponent() + ['subPrograms' => []];
                }
                if (!isset($programs[$progCode]['subPrograms'][$subCode])) {
                    $programs[$progCode]['subPrograms'][$subCode] = [
                        'label' => (string) ($row['sub_program_name'] ?: ($subCode !== '' ? $subCode : 'No Sub-Program')),
                    ] + self::zeroComponent() + ['projects' => []];
                }
                $programs[$progCode]['subPrograms'][$subCode]['projects'][] = [
                    'label' => (string) ($row['project_name'] ?: ((string) ($row['project_code'] ?? '') !== '' ? $row['project_code'] : 'Untitled Project')),
                ] + $a;

                foreach (['proposed_budget', 'beginning_balance', 'new_funds', 'accounts_payable'] as $k) {
                    $programs[$progCode][$k] += $a[$k];
                    $programs[$progCode]['subPrograms'][$subCode][$k] += $a[$k];
                }
            }

            $programRows = [];
            $projectDevelopment = self::zeroComponent();
            foreach ($programs as $p) {
                $p['subPrograms'] = array_values($p['subPrograms']);
                $programRows[] = $p;
                $projectDevelopment = self::addComponent($projectDevelopment, $p);
            }

            $sumOf = function (array $rows): array {
                $total = self::zeroComponent();
                foreach ($rows as $row) {
                    $total = self::addComponent($total, $row);
                }

                return $total;
            };

            $projectRelatedTotal = self::addComponent($projectDevelopment, $sumOf($projectRelatedOther));
            $otherCapitalOutlayTotal = $sumOf($otherCapitalOutlay);
            $capitalOutlayTotal = self::addComponent(self::addComponent($projectRelatedTotal, $otherCapitalOutlayTotal), $capitalUnclassified);

            $coe = $this->coeComponentBreakdown($fyWhere, $scopeWhere);
            $grand = self::addComponent($capitalOutlayTotal, $coe['total']);

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
                'grand' => $grand,
                'capital_outlay_total' => $capitalOutlayTotal,
                'project_related_total' => $projectRelatedTotal,
                'project_development' => $projectDevelopment,
                'programs' => $programRows,
                'project_related_other' => $projectRelatedOther,
                'other_capital_outlay_total' => $otherCapitalOutlayTotal,
                'other_capital_outlay' => $otherCapitalOutlay,
                'capital_unclassified' => $capitalUnclassified,
                'coe_total' => $coe['total'],
                'ps' => $coe['ps'],
                'mooe' => $coe['mooe'],
            ]];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildProgramSummary '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Program report.'];
        }
    }

    /**
     * Its own header/row layout — same reasoning as xlsxComponent() (this report's own four columns, in
     * Millions, not xlsxCommon()/xlsxHeader()'s Proposed/Approved shape). "Project Development" nests a
     * full Program -> Sub-Program -> Project tree (3 levels) instead of xlsxComponent()'s flat New Works/
     * Carry-over Works split, so this uses indent levels 1-5 instead of 1-3.
     */
    public function xlsxProgramSummary(array $m): string
    {
        $x = new XlsxWriter('Program');

        $s = [
            'date' => $x->style(['font' => $this->font(['bold' => true, 'color' => self::HEAD])]),
            'th' => $x->style(['font' => $this->font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => self::HEAD, 'border' => 'FFFFFF',
                'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]),
            'labelHead' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'wrap' => true]]),
        ];
        $totalBase = ['font' => $this->font(['bold' => true]), 'fill' => self::TOTAL_FILL, 'border' => self::LINE];
        $s['totalLabel'] = $x->style($totalBase + ['align' => ['h' => 'left', 'v' => 'center']]);
        $s['totalNum'] = $x->style($totalBase + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $s['labelBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center']]);
        $s['numBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $sLabelLvl = [];
        foreach ([1, 2, 3, 4, 5] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);

        $amountRow = function (int &$r, string $label, array $a, int $labelStyle, int $numStyle) use ($x): void {
            $x->set($r, 0, $label, $labelStyle);
            $x->set($r, 1, $a['proposed_budget'] / self::MILLION, $numStyle);
            $x->set($r, 2, $a['beginning_balance'] / self::MILLION, $numStyle);
            $x->set($r, 3, $a['new_funds'] / self::MILLION, $numStyle);
            $x->set($r, 4, $a['accounts_payable'] / self::MILLION, $numStyle);
            $r++;
        };

        $r = 0;
        $x->set($r, 0, $m['fiscal_yr'] !== null ? 'FY '.$m['fiscal_yr'].'   |   '.$m['generated'] : 'All Fiscal Years   |   '.$m['generated'], $s['date']);
        $x->set($r, 1, 'PROPOSED BUDGET (in Millions)', $s['th']);
        $x->set($r, 2, 'BEGINNING BALANCE (in Millions)', $s['th']);
        $x->set($r, 3, 'NEW FUNDS (in Millions)', $s['th']);
        $x->set($r, 4, 'ACCOUNTS PAYABLE (in Millions)', $s['th']);
        $x->rowHeight($r, 32);
        $r++;

        $x->set($r, 0, "REGION/PROGRAM/PROJECT\nLOCATION (City/Municipality)", $s['labelHead']);
        $x->rowHeight($r, 32);
        $r++;

        $x->rowHeight($r++, 8);   // spacer rows, same as every other mode's xlsxHeader()
        $x->rowHeight($r++, 8);

        $amountRow($r, 'TOTAL', $m['grand'], $s['totalLabel'], $s['totalNum']);
        $amountRow($r, 'CAPITAL OUTLAY', $m['capital_outlay_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'PROJECT RELATED', $m['project_related_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'Project Development', $m['project_development'], $sLabelLvl[2], $sNum);
        foreach ($m['programs'] as $prog) {
            $amountRow($r, $prog['label'], $prog, $sLabelLvl[3], $sNum);
            foreach ($prog['subPrograms'] as $sub) {
                $amountRow($r, $sub['label'], $sub, $sLabelLvl[4], $sNum);
                foreach ($sub['projects'] as $proj) {
                    $amountRow($r, $proj['label'], $proj, $sLabelLvl[5], $sNum);
                }
            }
        }
        $amountRow($r, 'Housing Support', $m['project_related_other']['Housing Support'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Land Acquisition/Assembly', $m['project_related_other']['Land Acquisition/Assembly'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Other Project Related Capital Outlay', $m['project_related_other']['Other Project Related Capital Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['project_related_other']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['project_related_other']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        $amountRow($r, 'OTHER CAPITAL OUTLAY', $m['other_capital_outlay_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'NHA Building Construction and Repair', $m['other_capital_outlay']['NHA Building Construction and Repair'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Equipment Outlay', $m['other_capital_outlay']['Equipment Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['other_capital_outlay']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        if (abs($m['capital_unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['capital_unclassified'], $sLabelLvl[1], $sNum);
        }
        $amountRow($r, 'COE', $m['coe_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'Personnel Services', $m['ps'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'MOOE', $m['mooe'], $sLabelLvl[1], $sNum);

        $x->colWidth(0, 60);
        $x->colWidth(1, 20);
        $x->colWidth(2, 20);
        $x->colWidth(3, 20);
        $x->colWidth(4, 20);

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // Detailed (full line items / chart of accounts) — model
    // -------------------------------------------------------------------------

    /**
     * Same Program -> Sub-Program -> Project tree as buildProgram(), one level deeper: each Project's own
     * line items (chart-of-accounts code + title, and its three amounts), not just the Project's rolled-up
     * total. The CORPORATE OPERATING EXPENDITURE section is itemized the same way — every headless line,
     * under its own Personnel Services / MOOE / Other group — instead of just the PS/MOOE subtotal
     * buildRegion()/buildProgram() show.
     *
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC) — same convention as buildRegion()
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildDetailed(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';
            $scopeWhere = $scopeIds !== null ? ' AND br.rc_id IN ('.self::inList($scopeIds).')' : '';

            // When this report is scoped to ONE specific Regional office (readone/budget-req-readone.php's
            // "Detailed" card, which requires a region pick before printing — see bgrv_printRegionGo()),
            // its title becomes e.g. "REGION 9 - APPROVED CORPORATE OPERATING BUDGET" instead of the plain
            // "Detailed" every other caller (the Consolidated path, no scope at all) still gets — see
            // htmlDetailed()'s own use of 'region_title' below. $scopeRcId here is the single rc_id the
            // caller picked, BEFORE getRcIdsInScope() above expands it to include District descendants —
            // exactly the row to look up. See regionTitleFromName()'s own doc comment for why rc_name
            // (not rc_code) is the source, and why its trailing "Regional Office" has to be stripped rather
            // than split on a fixed separator.
            $regionTitle = null;
            if (trim($scopeRcId) !== '') {
                $regionRow = App\ExecuteRow(
                    'SELECT rc_name FROM fims.responsibility_code WHERE rc_id = '
                    .self::str($scopeRcId)." AND office_type = 'Regional'",
                    'DB'
                );
                if ($regionRow) {
                    $regionTitle = self::regionTitleFromName((string) ($regionRow['rc_name'] ?? ''));
                }
            }

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
                'region_title' => $regionTitle,
            ] + $this->detailedBreakdown($fyWhere, $scopeWhere)];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildDetailed '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Detailed report.'];
        }
    }

    /**
     * The actual CO (Program -> Sub-Program -> Project -> line item) + COE (itemized by real account code)
     * breakdown — shared by buildDetailed() (one aggregate across whatever scope is in effect) and
     * buildConsolidated() (called once per Regional office, each with that region's own descendant-closure
     * scope). $fyWhere / $scopeWhere are the already-built ' AND br.xxx = …' fragments (possibly '').
     *
     * @return array{grand: array, co_total: array, coe_total: array, programs: array, coe_groups: array}
     */
    private function detailedBreakdown(string $fyWhere, string $scopeWhere): array
    {
        // CO: one row per line item, carrying its Program/Sub-Program/Project AND its own account code/title.
        $rows = App\ExecuteRows(
            "SELECT brp.program_code, pg.program_name,
                    brp.sub_program_code, sp.sub_program_name,
                    bprj.project_code, pj.project_name,
                    coa.account_code, coa.account_title,
                    li.proposed_amount, li.adjustment, li.suggested_amount, li.revised_amount
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReqProject} bprj ON bprj.budget_req_project_id = li.budget_req_project_id
             JOIN {$this->tableBudgetReqProgram} brp ON brp.budget_req_program_id = bprj.budget_req_program_id
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = brp.budget_reference_number
             LEFT JOIN {$this->tableProgram} pg ON pg.program_code = brp.program_code
             LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = brp.sub_program_code
             LEFT JOIN {$this->tableProject} pj ON pj.project_code = bprj.project_code
             LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = li.account_id
             WHERE li.budget_req_project_id IS NOT NULL{$this->noSuppSql()}{$fyWhere}{$scopeWhere}
             ORDER BY brp.program_code ASC NULLS LAST, brp.sub_program_code ASC NULLS LAST,
                      bprj.project_code ASC NULLS LAST, coa.account_code ASC NULLS LAST",
            'DB'
        ) ?: [];

        $programs = [];
        foreach ($rows as $row) {
            $progCode = (string) ($row['program_code'] ?? '');
            $subCode = (string) ($row['sub_program_code'] ?? '');
            $projCode = (string) ($row['project_code'] ?? '');
            $amt = [
                'proposed' => (float) $row['proposed_amount'],
                'amendment' => (float) $row['adjustment'],
                'approved' => (float) $row['suggested_amount'],
                'amended' => (float) $row['revised_amount'],
            ];

            if (!isset($programs[$progCode])) {
                $programs[$progCode] = [
                    'label' => (string) ($row['program_name'] ?: ($progCode !== '' ? $progCode : 'No Program')),
                ] + self::zero() + ['subPrograms' => []];
            }
            if (!isset($programs[$progCode]['subPrograms'][$subCode])) {
                $programs[$progCode]['subPrograms'][$subCode] = [
                    'label' => (string) ($row['sub_program_name'] ?: ($subCode !== '' ? $subCode : 'No Sub-Program')),
                ] + self::zero() + ['projects' => []];
            }
            if (!isset($programs[$progCode]['subPrograms'][$subCode]['projects'][$projCode])) {
                $programs[$progCode]['subPrograms'][$subCode]['projects'][$projCode] = [
                    'label' => (string) ($row['project_name'] ?: ($projCode !== '' ? $projCode : 'Untitled Project')),
                ] + self::zero() + ['lineItems' => []];
            }

            $accountCode = (string) ($row['account_code'] ?? '');
            $accountTitle = (string) ($row['account_title'] ?? '');
            $lineLabel = trim($accountCode.' '.$accountTitle) !== '' ? trim($accountCode.' — '.$accountTitle) : 'Unassigned Account';
            $programs[$progCode]['subPrograms'][$subCode]['projects'][$projCode]['lineItems'][] = ['label' => $lineLabel] + $amt;

            foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                $programs[$progCode][$k] += $amt[$k];
                $programs[$progCode]['subPrograms'][$subCode][$k] += $amt[$k];
                $programs[$progCode]['subPrograms'][$subCode]['projects'][$projCode][$k] += $amt[$k];
            }
        }

        $programRows = [];
        $coTotal = self::zero();
        foreach ($programs as $p) {
            $subPrograms = [];
            foreach ($p['subPrograms'] as $sub) {
                $sub['projects'] = array_values($sub['projects']);
                $subPrograms[] = $sub;
            }
            $p['subPrograms'] = $subPrograms;
            $programRows[] = $p;
            foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                $coTotal[$k] += $p[$k];
            }
        }

        // COE: every headless line, itemized, grouped PS / MOOE / Other (same account-code prefix rule as coeBreakdown()).
        $coeRows = App\ExecuteRows(
            "SELECT CASE WHEN coa.account_code LIKE '5-01%' THEN 'PS' WHEN coa.account_code LIKE '5-02%' THEN 'MOOE' ELSE 'OTHER' END AS cls,
                    coa.account_code, coa.account_title,
                    li.proposed_amount, li.adjustment, li.suggested_amount, li.revised_amount
             FROM {$this->tableLineItems} li
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             LEFT JOIN fims.chart_of_accounts coa ON coa.account_id = li.account_id
             WHERE li.budget_req_project_id IS NULL{$fyWhere}{$scopeWhere}
             ORDER BY cls ASC, coa.account_code ASC NULLS LAST",
            'DB'
        ) ?: [];

        $coeGroups = ['PS' => self::zero() + ['items' => []], 'MOOE' => self::zero() + ['items' => []], 'OTHER' => self::zero() + ['items' => []]];
        $coeTotal = self::zero();
        foreach ($coeRows as $row) {
            $cls = (string) ($row['cls'] ?? 'OTHER');
            if (!isset($coeGroups[$cls])) {
                $cls = 'OTHER';
            }
            $amt = [
                'proposed' => (float) $row['proposed_amount'],
                'amendment' => (float) $row['adjustment'],
                'approved' => (float) $row['suggested_amount'],
                'amended' => (float) $row['revised_amount'],
            ];
            $accountCode = (string) ($row['account_code'] ?? '');
            $accountTitle = (string) ($row['account_title'] ?? '');
            $lineLabel = trim($accountCode.' '.$accountTitle) !== '' ? trim($accountCode.' — '.$accountTitle) : 'Unassigned Account';
            $coeGroups[$cls]['items'][] = ['label' => $lineLabel] + $amt;
            foreach (['proposed', 'amendment', 'approved', 'amended'] as $k) {
                $coeGroups[$cls][$k] += $amt[$k];
                $coeTotal[$k] += $amt[$k];
            }
        }

        $grand = [
            'proposed' => $coTotal['proposed'] + $coeTotal['proposed'],
            'amendment' => $coTotal['amendment'] + $coeTotal['amendment'],
            'approved' => $coTotal['approved'] + $coeTotal['approved'],
            'amended' => $coTotal['amended'] + $coeTotal['amended'],
        ];

        return [
            'grand' => $grand,
            'co_total' => $coTotal,
            'coe_total' => $coeTotal,
            'programs' => $programRows,
            'coe_groups' => $coeGroups,
        ];
    }

    /**
     * One detailedBreakdown() array's worth of rows (TOTAL down through COE's itemized PS/MOOE/Other
     * groups) — shared by xlsxDetailed() (one call) and xlsxConsolidated() (called once per region).
     */
    private function xlsxDetailedRows(int &$r, array $m, \Closure $amountRow, array $s, array $sLabelLvl, int $sNum): void
    {
        $amountRow($r, 'TOTAL', $m['grand'], $s['totalLabel'], $s['totalNum']);
        $amountRow($r, 'CAPITAL OUTLAY', $m['co_total'], $s['labelBold'], $s['numBold']);
        foreach ($m['programs'] as $prog) {
            $amountRow($r, $prog['label'], $prog, $sLabelLvl[1], $sNum);
            foreach ($prog['subPrograms'] as $sub) {
                $amountRow($r, $sub['label'], $sub, $sLabelLvl[2], $sNum);
                foreach ($sub['projects'] as $proj) {
                    $amountRow($r, $proj['label'], $proj, $sLabelLvl[3], $sNum);
                    // CO line items are never shown past the Project level — every one of them is saved
                    // under the same "Work-in-Process Inventory" placeholder account (account_id 214,
                    // see bgr_buildProgramPayload() in form/budget-req-form.php) until Budget Processing
                    // re-codes it, so itemizing them here would only surface that internal placeholder,
                    // not a real account breakdown — unlike COE below, whose line items DO carry the
                    // office's own real PS/MOOE account. detailedBreakdown() still computes
                    // $proj['lineItems'] (needed for the Project's own totals); this just doesn't render them.
                    // foreach ($proj['lineItems'] as $li) {
                    //     $amountRow($r, $li['label'], $li, $sLabelLvl[4], $sNum);
                    // }
                }
            }
        }
        $amountRow($r, 'CORPORATE OPERATING EXPENDITURE', $m['coe_total'], $s['labelBold'], $s['numBold']);
        foreach (['PS' => 'Personnel Services', 'MOOE' => 'MOOE', 'OTHER' => 'Other'] as $key => $groupLabel) {
            $group = $m['coe_groups'][$key] ?? null;
            if (!$group || !$group['items']) {
                continue;
            }
            $amountRow($r, $groupLabel, $group, $sLabelLvl[2], $sNum);
            foreach ($group['items'] as $li) {
                $amountRow($r, $li['label'], $li, $sLabelLvl[3], $sNum);
            }
        }
    }

    /** One level deeper than xlsxProgram() — a 4th indent level for each Project's own line items, and the
     *  CORPORATE OPERATING EXPENDITURE section itemized (PS/MOOE/Other groups, each followed by its own lines)
     *  instead of just a PS/MOOE subtotal row. A group with no lines is skipped entirely. */
    public function xlsxDetailed(array $m): string
    {
        $x = new XlsxWriter('Detailed');
        [$s, $amountRow] = $this->xlsxCommon($x);

        $sLabelLvl = [];
        foreach ([1, 2, 3, 4] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT]);

        $r = $this->xlsxHeader($x, $m, $s);
        $this->xlsxDetailedRows($r, $m, $amountRow, $s, $sLabelLvl, $sNum);

        $this->xlsxColWidths($x, 60);

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // Per Component — model
    // -------------------------------------------------------------------------

    /**
     * "Per Component" — a different shape from every mode above: CO lines (li.budget_req_project_id IS
     * NOT NULL) broken down by their own STORED Component/Sub-Component (li.component_id/sub_component_id
     * — real FKs set on the Budget Request form's regular CO flow, see form/budget-req-form.php's
     * Component/Sub-Component selects — not re-derived from an account-code prefix the way COE's PS/MOOE
     * split is), further split by Source of Fund (li.source_of_fund — a fixed list, see
     * BudgetLineItemService::SOURCE_OF_FUND_OPTIONS) instead of the Proposed/Amendment/Approved/Amended
     * columns every other mode here shows. One aggregate total across whatever (fiscal year, RC scope) is
     * in effect — no per-region breakdown (same convention as buildProgramSummary(), just no region axis
     * at all).
     *
     * Row tree (labels exactly as shown — see xlsxComponent()/htmlComponent()):
     *   TOTAL                                        = CAPITAL OUTLAY + COE
     *     CAPITAL OUTLAY                              every CO line
     *       PROJECT RELATED                           component_type.name = 'CAPITAL OUTLAY'
     *         Project Development                     synthetic subtotal — the next two rows
     *           New Works                             sub_component_type.name = 'PROJECT DEVELOPMENT - NEW WORKS'
     *           Carry-over Works                      'PROJECT DEVELOPMENT - CARRY-OVER WORKS'
     *         Housing Support                         'HOUSING SUPPORT'
     *         Land Acquisition/Assembly                'LAND ACQUISITION/ASSEMBLY'
     *         Other Project Related Capital Outlay     'OTHER PROJECT RELATED CAPITAL OUTLAY'
     *         Unclassified                             anything else under this Component — hidden if zero
     *       OTHER CAPITAL OUTLAY                      component_type.name = 'OTHER-CAPITAL OUTLAY'
     *         NHA Building Construction and Repair     'NHA BUILDING CONSTRUCTION AND REPAIR'
     *         Equipment Outlay                         'EQUIPMENT OUTLAY'
     *         Unclassified                             hidden if zero
     *       Unclassified                               no Component picked (a line saved before this field
     *                                                   existed) or a name this split doesn't recognize —
     *                                                   hidden if zero; keeps TOTAL reconciling regardless
     *     COE                                         li.budget_req_project_id IS NULL (same headless rule
     *                                                   every other mode here uses)
     *       Personnel Services / MOOE                 same account-code-prefix split as coeBreakdown() —
     *                                                   see coeComponentBreakdown()'s own doc comment for
     *                                                   why their Beginning Balance/New Funds/Accounts
     *                                                   Payable always show 0 for now
     *
     * Displayed in MILLIONS, 3 decimals (self::NUM_FMT_MILLIONS/self::MILLION) — unlike every other mode
     * here, which shows full pesos at 2 decimals. The model below stays in full pesos regardless (so the
     * numbers add up exactly); xlsxComponent()/htmlComponent() divide by self::MILLION only at render time.
     *
     * @param string $fiscalYr '' = every fiscal year
     * @param string $scopeRcId the RC the caller is limited to ('' = every RC) — same convention as buildRegion()
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function buildComponent(string $fiscalYr = '', string $scopeRcId = ''): array
    {
        try {
            $fy = trim($fiscalYr) !== '' ? (int) $fiscalYr : null;
            $scopeIds = trim($scopeRcId) !== '' ? (GlobalService::getRcIdsInScope($scopeRcId) ?: [$scopeRcId]) : null;

            $fyWhere = $fy !== null ? ' AND br.fiscal_yr = '.$fy : '';
            $scopeWhere = $scopeIds !== null ? ' AND br.rc_id IN ('.self::inList($scopeIds).')' : '';

            return ['success' => true, 'data' => [
                'fiscal_yr' => $fy,
                'generated' => date('F j, Y'),
            ] + $this->componentBreakdown($fyWhere, $scopeWhere)];
        } catch (\Throwable $e) {
            App\LogError('BudgetReqCobReportService::buildComponent '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to build the Per Component report.'];
        }
    }

    /**
     * Its own header/row layout — NOT xlsxCommon()/xlsxHeader() (those are hardcoded to the Proposed/
     * Approved two-column shape every other mode shares; this one has four columns of its own, in
     * Millions). Same REGION/PROGRAM/PROJECT LOCATION label column and date row as every other mode,
     * for a consistent look.
     */
    public function xlsxComponent(array $m): string
    {
        $x = new XlsxWriter('Per Component');

        $s = [
            'date' => $x->style(['font' => $this->font(['bold' => true, 'color' => self::HEAD])]),
            'th' => $x->style(['font' => $this->font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => self::HEAD, 'border' => 'FFFFFF',
                'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]),
            'labelHead' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'wrap' => true]]),
        ];
        $totalBase = ['font' => $this->font(['bold' => true]), 'fill' => self::TOTAL_FILL, 'border' => self::LINE];
        $s['totalLabel'] = $x->style($totalBase + ['align' => ['h' => 'left', 'v' => 'center']]);
        $s['totalNum'] = $x->style($totalBase + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $s['labelBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center']]);
        $s['numBold'] = $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);
        $sLabelLvl = [];
        foreach ([1, 2, 3] as $lvl) {
            $sLabelLvl[$lvl] = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => $lvl]]);
        }
        $sNum = $x->style(['font' => $this->font(), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT_MILLIONS]);

        $amountRow = function (int &$r, string $label, array $a, int $labelStyle, int $numStyle) use ($x): void {
            $x->set($r, 0, $label, $labelStyle);
            $x->set($r, 1, $a['proposed_budget'] / self::MILLION, $numStyle);
            $x->set($r, 2, $a['beginning_balance'] / self::MILLION, $numStyle);
            $x->set($r, 3, $a['new_funds'] / self::MILLION, $numStyle);
            $x->set($r, 4, $a['accounts_payable'] / self::MILLION, $numStyle);
            $r++;
        };

        $r = 0;
        $x->set($r, 0, $m['fiscal_yr'] !== null ? 'FY '.$m['fiscal_yr'].'   |   '.$m['generated'] : 'All Fiscal Years   |   '.$m['generated'], $s['date']);
        $x->set($r, 1, 'PROPOSED BUDGET (in Millions)', $s['th']);
        $x->set($r, 2, 'BEGINNING BALANCE (in Millions)', $s['th']);
        $x->set($r, 3, 'NEW FUNDS (in Millions)', $s['th']);
        $x->set($r, 4, 'ACCOUNTS PAYABLE (in Millions)', $s['th']);
        $x->rowHeight($r, 32);
        $r++;

        $x->set($r, 0, "REGION/PROGRAM/PROJECT\nLOCATION (City/Municipality)", $s['labelHead']);
        $x->rowHeight($r, 32);
        $r++;

        $x->rowHeight($r++, 8);   // spacer rows, same as every other mode's xlsxHeader()
        $x->rowHeight($r++, 8);

        $amountRow($r, 'TOTAL', $m['grand'], $s['totalLabel'], $s['totalNum']);
        $amountRow($r, 'CAPITAL OUTLAY', $m['capital_outlay_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'PROJECT RELATED', $m['project_related_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'Project Development', $m['project_development'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'New Works', $m['project_related']['New Works'], $sLabelLvl[3], $sNum);
        $amountRow($r, 'Carry-over Works', $m['project_related']['Carry-over Works'], $sLabelLvl[3], $sNum);
        $amountRow($r, 'Housing Support', $m['project_related']['Housing Support'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Land Acquisition/Assembly', $m['project_related']['Land Acquisition/Assembly'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Other Project Related Capital Outlay', $m['project_related']['Other Project Related Capital Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['project_related']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['project_related']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        $amountRow($r, 'OTHER CAPITAL OUTLAY', $m['other_capital_outlay_total'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'NHA Building Construction and Repair', $m['other_capital_outlay']['NHA Building Construction and Repair'], $sLabelLvl[2], $sNum);
        $amountRow($r, 'Equipment Outlay', $m['other_capital_outlay']['Equipment Outlay'], $sLabelLvl[2], $sNum);
        if (abs($m['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['other_capital_outlay']['Unclassified'], $sLabelLvl[2], $sNum);
        }
        if (abs($m['capital_unclassified']['proposed_budget']) >= 0.005) {
            $amountRow($r, 'Unclassified', $m['capital_unclassified'], $sLabelLvl[1], $sNum);
        }
        $amountRow($r, 'COE', $m['coe_total'], $s['labelBold'], $s['numBold']);
        $amountRow($r, 'Personnel Services', $m['ps'], $sLabelLvl[1], $sNum);
        $amountRow($r, 'MOOE', $m['mooe'], $sLabelLvl[1], $sNum);

        $x->colWidth(0, 48);
        $x->colWidth(1, 20);
        $x->colWidth(2, 20);
        $x->colWidth(3, 20);
        $x->colWidth(4, 20);

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // HTML ("Preview and Print" → PDF, via GlobalService::renderPdf()) — same
    // models (buildRegion()/buildProgram()) and the same TOTAL / CAPITAL OUTLAY /
    // CORPORATE OPERATING EXPENDITURE structure as the xlsx versions above, just
    // laid out as a plain HTML table instead of an XlsxWriter sheet. Landscape
    // Legal (report()) — the Region/Program/Project label column runs long.
    // -------------------------------------------------------------------------

    /** "-" for (near) zero, "1,234.56" / "(1,234.56)" otherwise — same shape as xlsxCommon()'s NUM_FMT. */
    private static function fmtAmt(float $v): string
    {
        if (abs($v) < 0.005) {
            return '-';
        }
        $s = number_format(abs($v), 2);

        return $v < 0 ? "({$s})" : $s;
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }

    /** One (label, proposed, amendment, approved, amended) row. $indent: 0 = TOTAL/section row, 1-3 = Region/Program → Sub-Program → Project depth. */
    private static function htmlRow(string $label, array $a, int $indent = 0, bool $bold = false, bool $fill = false): string
    {
        $class = trim(($bold ? 'b ' : '') . ($fill ? 'fill' : ''));
        $style = $indent > 0 ? ' style="padding-left:' . (8 + $indent * 16) . 'px"' : '';

        return '<tr' . ($class !== '' ? ' class="' . $class . '"' : '') . '>'
            . '<td' . $style . '>' . self::esc($label) . '</td>'
            . '<td class="n">' . self::fmtAmt($a['proposed']) . '</td>'
            . '<td class="n">' . self::fmtAmt($a['amendment']) . '</td>'
            . '<td class="n">' . self::fmtAmt($a['approved']) . '</td>'
            // TEMP: Amended Amount column hidden for now — uncomment this line (together with the
            // "Amended Amount" <th> in htmlDoc()) to restore it.
            // . '<td class="n">' . self::fmtAmt($a['amended']) . '</td>'
            . '</tr>';
    }

    /** Wraps $bodyRows (<tr>…) in a full HTML document — title, date, the amount column headers, ready for
     *  Dompdf. $standaloneTitle = true prints $title verbatim as the <h1> (e.g. htmlDetailed()'s own
     *  "REGION 3 APPROVED CORPORATE OPERATING BUDGET" once a single region is picked) instead of the usual
     *  "$title — National Housing Authority" every other caller still gets. */
    private function htmlDoc(string $title, array $m, string $bodyRows, bool $standaloneTitle = false): string
    {
        $dateLine = $m['fiscal_yr'] !== null ? 'FY ' . $m['fiscal_yr'] : 'All Fiscal Years';
        $h1 = $standaloneTitle ? self::esc($title) : self::esc($title) . ' — National Housing Authority';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . self::esc($title) . '</title><style>'
            . 'body{font-family:Arial,Helvetica,sans-serif;font-size:9pt;color:#1A1B21;margin:0}'
            . 'h1{font-size:14pt;margin:0 0 2px;color:#1F497D}'
            . 'p.meta{margin:0 0 12px;color:#62657E;font-size:9pt}'
            . 'table{border-collapse:collapse;width:100%}'
            . 'th{background:#1F497D;color:#fff;text-align:left;padding:5px 6px;font-size:8.5pt}'
            . 'th.n{text-align:right;white-space:nowrap}'
            . 'td{padding:4px 6px;border-bottom:1px solid #D9D9D9;vertical-align:top}'
            . 'td.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}'
            . 'tr.b td{font-weight:bold}'
            . 'tr.fill td{background:#D9D9D9}'
            . 'tr{page-break-inside:avoid}'
            . 'thead{display:table-header-group}'
            . '@page{margin:10mm}'
            . '</style></head><body>'
            . '<h1>' . $h1 . '</h1>'
            . '<p class="meta">' . self::esc($dateLine) . ' &nbsp;|&nbsp; Generated ' . self::esc($m['generated']) . '</p>'
            . '<table><thead><tr><th>Particulars</th><th class="n">Proposed Amount</th><th class="n">Amendment</th><th class="n">Approved Amount</th>'
            // TEMP: Amended Amount column hidden for now — uncomment the next line (together with the
            // amended <td> in htmlRow()) to restore it.
            // . '<th class="n">Amended Amount</th>'
            . '</tr></thead>'
            . '<tbody>' . $bodyRows . '</tbody></table>'
            . '</body></html>';
    }

    /**
     * "Consolidated" — one full htmlDetailedRows() + its own title/meta/table section PER region
     * (buildConsolidated() — see its own doc comment), stacked one after another, each starting a fresh printed
     * page (CSS page-break, see htmlMultiDoc()) — the SAME report as "Detailed", just repeated once per
     * region instead of run once across whatever scope is in effect.
     */
    public function htmlConsolidated(array $m): string
    {
        $sections = '';
        foreach ($m['regions'] as $rg) {
            $sections .= $this->htmlDetailedSection($rg['title'], $rg, $m);
        }

        return $this->htmlMultiDoc('Consolidated', $sections);
    }

    /**
     * "Per Region" — same page shell/columns as htmlComponent()/htmlProgramSummary() (see buildRegion()'s own
     * doc comment), except "Project Development" lists one row per Regional office (indent 3) instead of
     * New Works/Carry-over Works or a Program tree.
     */
    public function htmlRegion(array $m): string
    {
        $rows = self::htmlComponentRow('TOTAL', $m['grand'], 0, true, true)
            . self::htmlComponentRow('CAPITAL OUTLAY', $m['capital_outlay_total'], 0, true)
            . self::htmlComponentRow('PROJECT RELATED', $m['project_related_total'], 1)
            . self::htmlComponentRow('Project Development', $m['project_development'], 2);
        foreach ($this->regionRows($m) as $rg) {
            $rows .= self::htmlComponentRow($rg['label'], $rg, 3);
        }
        $rows .= self::htmlComponentRow('Housing Support', $m['project_related_other']['Housing Support'], 2)
            . self::htmlComponentRow('Land Acquisition/Assembly', $m['project_related_other']['Land Acquisition/Assembly'], 2)
            . self::htmlComponentRow('Other Project Related Capital Outlay', $m['project_related_other']['Other Project Related Capital Outlay'], 2);
        if (abs($m['project_related_other']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['project_related_other']['Unclassified'], 2);
        }
        $rows .= self::htmlComponentRow('OTHER CAPITAL OUTLAY', $m['other_capital_outlay_total'], 1)
            . self::htmlComponentRow('NHA Building Construction and Repair', $m['other_capital_outlay']['NHA Building Construction and Repair'], 2)
            . self::htmlComponentRow('Equipment Outlay', $m['other_capital_outlay']['Equipment Outlay'], 2);
        if (abs($m['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['other_capital_outlay']['Unclassified'], 2);
        }
        if (abs($m['capital_unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['capital_unclassified'], 1);
        }
        $rows .= self::htmlComponentRow('COE', $m['coe_total'], 0, true)
            . self::htmlComponentRow('Personnel Services', $m['ps'], 1)
            . self::htmlComponentRow('MOOE', $m['mooe'], 1);

        return $this->htmlComponentDoc('Per Region', $m, $rows);
    }

    public function htmlProgram(array $m): string
    {
        $rows = self::htmlRow('TOTAL', $m['grand'], 0, true, true)
            . self::htmlRow('CAPITAL OUTLAY', $m['co_total'], 0, true);
        foreach ($m['programs'] as $prog) {
            $rows .= self::htmlRow($prog['label'], $prog, 1);
            foreach ($prog['subPrograms'] as $sub) {
                $rows .= self::htmlRow($sub['label'], $sub, 2);
                foreach ($sub['projects'] as $proj) {
                    $rows .= self::htmlRow($proj['label'], $proj, 3);
                }
            }
        }
        $rows .= self::htmlRow('CORPORATE OPERATING EXPENDITURE', $m['coe_total'], 0, true)
            . self::htmlRow('Personnel Services', $m['ps'], 2)
            . self::htmlRow('MOOE', $m['mooe'], 2);

        return $this->htmlDoc('Per Program', $m, $rows);
    }

    /**
     * "Per Program" — same shape as htmlComponent()/htmlRegion() (see buildProgramSummary()'s own doc
     * comment), except "Project Development" nests a full Program -> Sub-Program -> Project tree (indents
     * 3/4/5) instead of a flat Region list or New Works/Carry-over Works.
     */
    public function htmlProgramSummary(array $m): string
    {
        $rows = self::htmlComponentRow('TOTAL', $m['grand'], 0, true, true)
            . self::htmlComponentRow('CAPITAL OUTLAY', $m['capital_outlay_total'], 0, true)
            . self::htmlComponentRow('PROJECT RELATED', $m['project_related_total'], 1)
            . self::htmlComponentRow('Project Development', $m['project_development'], 2);
        foreach ($m['programs'] as $prog) {
            $rows .= self::htmlComponentRow($prog['label'], $prog, 3);
            foreach ($prog['subPrograms'] as $sub) {
                $rows .= self::htmlComponentRow($sub['label'], $sub, 4);
                foreach ($sub['projects'] as $proj) {
                    $rows .= self::htmlComponentRow($proj['label'], $proj, 5);
                }
            }
        }
        $rows .= self::htmlComponentRow('Housing Support', $m['project_related_other']['Housing Support'], 2)
            . self::htmlComponentRow('Land Acquisition/Assembly', $m['project_related_other']['Land Acquisition/Assembly'], 2)
            . self::htmlComponentRow('Other Project Related Capital Outlay', $m['project_related_other']['Other Project Related Capital Outlay'], 2);
        if (abs($m['project_related_other']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['project_related_other']['Unclassified'], 2);
        }
        $rows .= self::htmlComponentRow('OTHER CAPITAL OUTLAY', $m['other_capital_outlay_total'], 1)
            . self::htmlComponentRow('NHA Building Construction and Repair', $m['other_capital_outlay']['NHA Building Construction and Repair'], 2)
            . self::htmlComponentRow('Equipment Outlay', $m['other_capital_outlay']['Equipment Outlay'], 2);
        if (abs($m['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['other_capital_outlay']['Unclassified'], 2);
        }
        if (abs($m['capital_unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $m['capital_unclassified'], 1);
        }
        $rows .= self::htmlComponentRow('COE', $m['coe_total'], 0, true)
            . self::htmlComponentRow('Personnel Services', $m['ps'], 1)
            . self::htmlComponentRow('MOOE', $m['mooe'], 1);

        return $this->htmlComponentDoc('Program', $m, $rows);
    }

    /**
     * One detailedBreakdown() array's worth of <tr> rows (TOTAL down through COE's itemized PS/MOOE/Other
     * groups) — shared by htmlDetailed() (one call) and htmlConsolidated() (called once per region).
     */
    private static function htmlDetailedRows(array $m): string
    {
        $rows = self::htmlRow('TOTAL', $m['grand'], 0, true, true)
            . self::htmlRow('CAPITAL OUTLAY', $m['co_total'], 0, true);
        foreach ($m['programs'] as $prog) {
            $rows .= self::htmlRow($prog['label'], $prog, 1);
            foreach ($prog['subPrograms'] as $sub) {
                $rows .= self::htmlRow($sub['label'], $sub, 2);
                foreach ($sub['projects'] as $proj) {
                    $rows .= self::htmlRow($proj['label'], $proj, 3);
                    // CO line items hidden past the Project level — see the same comment in xlsxDetailedRows().
                    // foreach ($proj['lineItems'] as $li) {
                    //     $rows .= self::htmlRow($li['label'], $li, 4);
                    // }
                }
            }
        }
        $rows .= self::htmlRow('CORPORATE OPERATING EXPENDITURE', $m['coe_total'], 0, true);
        foreach (['PS' => 'Personnel Services', 'MOOE' => 'MOOE', 'OTHER' => 'Other'] as $key => $groupLabel) {
            $group = $m['coe_groups'][$key] ?? null;
            if (!$group || !$group['items']) {
                continue;
            }
            $rows .= self::htmlRow($groupLabel, $group, 2);
            foreach ($group['items'] as $li) {
                $rows .= self::htmlRow($li['label'], $li, 3);
            }
        }

        return $rows;
    }

    /** Same tree as htmlProgram(), one level deeper (each Project's own line items), and the CORPORATE
     *  OPERATING EXPENDITURE section itemized by PS/MOOE/Other group instead of just its subtotal. */
    public function htmlDetailed(array $m): string
    {
        $rows = self::htmlDetailedRows($m);

        // 'region_title' (set by buildDetailed() above) is only present when this report is scoped to ONE
        // specific Regional office — the Consolidated path (no region picked) still gets the plain
        // "Detailed — National Housing Authority" title every other mode uses.
        return $m['region_title'] !== null
            ? $this->htmlDoc($m['region_title'], $m, $rows, true)
            : $this->htmlDoc('Detailed', $m, $rows);
    }

    /**
     * One region's own "{title}" heading + meta line + its own full table (htmlDetailedRows()) — the
     * per-region building block htmlConsolidated() stacks one after another. $topM carries the shared fiscal_yr/
     * generated (same for every region in one "Per Region" run); $rg is that one region's own
     * detailedBreakdown() + 'title'.
     */
    private function htmlDetailedSection(string $title, array $rg, array $topM): string
    {
        $dateLine = $topM['fiscal_yr'] !== null ? 'FY '.$topM['fiscal_yr'] : 'All Fiscal Years';

        return '<div class="region-section">'
            . '<h1>'.self::esc($title).'</h1>'
            . '<p class="meta">'.self::esc($dateLine).' &nbsp;|&nbsp; Generated '.self::esc($topM['generated']).'</p>'
            . '<table><thead><tr><th>Particulars</th><th class="n">Proposed Amount</th><th class="n">Amendment</th><th class="n">Approved Amount</th></tr></thead>'
            . '<tbody>'.self::htmlDetailedRows($rg).'</tbody></table>'
            . '</div>';
    }

    /**
     * Wraps several htmlDetailedSection() blocks (already-complete <h1>/<p>/<table> markup) in one HTML
     * document — htmlConsolidated() only. Same page shell/CSS htmlDoc() uses, minus the single hardcoded title/
     * table (there isn't just one here), plus a page-break before every section but the first so each
     * region prints starting on its own page, same as if it had been its own separate "Detailed" export.
     */
    private function htmlMultiDoc(string $docTitle, string $sectionsHtml): string
    {
        return '<!doctype html><html><head><meta charset="utf-8"><title>'.self::esc($docTitle).'</title><style>'
            . 'body{font-family:Arial,Helvetica,sans-serif;font-size:9pt;color:#1A1B21;margin:0}'
            . 'h1{font-size:14pt;margin:0 0 2px;color:#1F497D}'
            . 'p.meta{margin:0 0 12px;color:#62657E;font-size:9pt}'
            . 'table{border-collapse:collapse;width:100%}'
            . 'th{background:#1F497D;color:#fff;text-align:left;padding:5px 6px;font-size:8.5pt}'
            . 'th.n{text-align:right;white-space:nowrap}'
            . 'td{padding:4px 6px;border-bottom:1px solid #D9D9D9;vertical-align:top}'
            . 'td.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}'
            . 'tr.b td{font-weight:bold}'
            . 'tr.fill td{background:#D9D9D9}'
            . 'tr{page-break-inside:avoid}'
            . 'thead{display:table-header-group}'
            . '.region-section{page-break-before:always}'
            . '.region-section:first-child{page-break-before:auto}'
            . '@page{margin:10mm}'
            . '</style></head><body>'.$sectionsHtml.'</body></html>';
    }

    /** Same shape as fmtAmt(), but divided into Millions first and shown to 3 decimals instead of 2 — "Per
     *  Component" only (see buildComponent()'s own doc comment for why). */
    private static function fmtAmtMillions(float $v): string
    {
        $v /= self::MILLION;
        if (abs($v) < 0.0005) {
            return '-';
        }
        $s = number_format(abs($v), 3);

        return $v < 0 ? "({$s})" : $s;
    }

    /** Same idea as htmlRow(), but "Per Component"'s own four columns (proposed_budget/beginning_balance/
     *  new_funds/accounts_payable) instead of the proposed/amendment/approved/amended every other mode
     *  shows — not reused from htmlRow() since that one is hardcoded to the other shape. */
    private static function htmlComponentRow(string $label, array $a, int $indent = 0, bool $bold = false, bool $fill = false): string
    {
        $class = trim(($bold ? 'b ' : '') . ($fill ? 'fill' : ''));
        $style = $indent > 0 ? ' style="padding-left:' . (8 + $indent * 16) . 'px"' : '';

        return '<tr' . ($class !== '' ? ' class="' . $class . '"' : '') . '>'
            . '<td' . $style . '>' . self::esc($label) . '</td>'
            . '<td class="n">' . self::fmtAmtMillions($a['proposed_budget']) . '</td>'
            . '<td class="n">' . self::fmtAmtMillions($a['beginning_balance']) . '</td>'
            . '<td class="n">' . self::fmtAmtMillions($a['new_funds']) . '</td>'
            . '<td class="n">' . self::fmtAmtMillions($a['accounts_payable']) . '</td>'
            . '</tr>';
    }

    /**
     * "Per Component" — not built on htmlDoc() (that one's <thead> is hardcoded to the Proposed/Amendment/
     * Approved/Amended shape); its own near-identical page shell, just with this report's own four
     * "(in Millions)" column headers instead.
     */
    public function htmlComponent(array $m): string
    {
        $rows = self::htmlComponentRow('TOTAL', $m['grand'], 0, true, true)
            . self::htmlComponentBreakdownRows($m);

        return $this->htmlComponentDoc('Per Component', $m, $rows);
    }

    /**
     * One componentBreakdown() array's worth of rows (CAPITAL OUTLAY down through COE's Personnel
     * Services/MOOE) — htmlComponent() only.
     */
    private static function htmlComponentBreakdownRows(array $b): string
    {
        $rows = self::htmlComponentRow('CAPITAL OUTLAY', $b['capital_outlay_total'], 0, true)
            . self::htmlComponentRow('PROJECT RELATED', $b['project_related_total'], 1)
            . self::htmlComponentRow('Project Development', $b['project_development'], 2)
            . self::htmlComponentRow('New Works', $b['project_related']['New Works'], 3)
            . self::htmlComponentRow('Carry-over Works', $b['project_related']['Carry-over Works'], 3)
            . self::htmlComponentRow('Housing Support', $b['project_related']['Housing Support'], 2)
            . self::htmlComponentRow('Land Acquisition/Assembly', $b['project_related']['Land Acquisition/Assembly'], 2)
            . self::htmlComponentRow('Other Project Related Capital Outlay', $b['project_related']['Other Project Related Capital Outlay'], 2);
        if (abs($b['project_related']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $b['project_related']['Unclassified'], 2);
        }
        $rows .= self::htmlComponentRow('OTHER CAPITAL OUTLAY', $b['other_capital_outlay_total'], 1)
            . self::htmlComponentRow('NHA Building Construction and Repair', $b['other_capital_outlay']['NHA Building Construction and Repair'], 2)
            . self::htmlComponentRow('Equipment Outlay', $b['other_capital_outlay']['Equipment Outlay'], 2);
        if (abs($b['other_capital_outlay']['Unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $b['other_capital_outlay']['Unclassified'], 2);
        }
        if (abs($b['capital_unclassified']['proposed_budget']) >= 0.005) {
            $rows .= self::htmlComponentRow('Unclassified', $b['capital_unclassified'], 1);
        }
        $rows .= self::htmlComponentRow('COE', $b['coe_total'], 0, true)
            . self::htmlComponentRow('Personnel Services', $b['ps'], 1)
            . self::htmlComponentRow('MOOE', $b['mooe'], 1);

        return $rows;
    }

    /**
     * The page shell for every "(in Millions)" report — htmlComponent()/htmlProgramSummary()/htmlRegion() — NOT
     * htmlDoc() (that one's <thead> is hardcoded to the Proposed/Amendment/Approved/Amended shape every
     * other mode shows); this is the same shell, just with this report's own four "(in Millions)" column
     * headers instead.
     */
    private function htmlComponentDoc(string $title, array $m, string $rows): string
    {
        $dateLine = $m['fiscal_yr'] !== null ? 'FY ' . $m['fiscal_yr'] : 'All Fiscal Years';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . self::esc($title) . '</title><style>'
            . 'body{font-family:Arial,Helvetica,sans-serif;font-size:9pt;color:#1A1B21;margin:0}'
            . 'h1{font-size:14pt;margin:0 0 2px;color:#1F497D}'
            . 'p.meta{margin:0 0 12px;color:#62657E;font-size:9pt}'
            . 'table{border-collapse:collapse;width:100%}'
            . 'th{background:#1F497D;color:#fff;text-align:left;padding:5px 6px;font-size:8.5pt}'
            . 'th.n{text-align:right;white-space:nowrap}'
            . 'td{padding:4px 6px;border-bottom:1px solid #D9D9D9;vertical-align:top}'
            . 'td.n{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}'
            . 'tr.b td{font-weight:bold}'
            . 'tr.fill td{background:#D9D9D9}'
            . 'tr{page-break-inside:avoid}'
            . 'thead{display:table-header-group}'
            . '@page{margin:10mm}'
            . '</style></head><body>'
            . '<h1>' . self::esc($title) . ' — National Housing Authority</h1>'
            . '<p class="meta">' . self::esc($dateLine) . ' &nbsp;|&nbsp; Generated ' . self::esc($m['generated']) . '</p>'
            . '<table><thead><tr><th>Region/Program/Project</th>'
            . '<th class="n">Proposed Budget (in Millions)</th>'
            . '<th class="n">Beginning Balance (in Millions)</th>'
            . '<th class="n">New Funds (in Millions)</th>'
            . '<th class="n">Accounts Payable (in Millions)</th>'
            . '</tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . '</body></html>';
    }

    // -------------------------------------------------------------------------
    // Shared xlsx() plumbing
    // -------------------------------------------------------------------------

    private function font(array $o = []): array
    {
        return array_merge(['name' => 'Arial', 'sz' => 10], $o);
    }

    /**
     * The styles every "Print COB" export shares, plus the amountRow() closure both xlsxConsolidated()/xlsxProgram()
     * call to write one (label, proposed, approved, amended) row and advance the row cursor.
     *
     * @return array{0: array<string,int>, 1: \Closure}
     */
    private function xlsxCommon(XlsxWriter $x): array
    {
        $s = [
            'date' => $x->style(['font' => $this->font(['bold' => true, 'color' => self::HEAD])]),
            'th' => $x->style(['font' => $this->font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => self::HEAD, 'border' => 'FFFFFF',
                'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]),
            'labelHead' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center', 'wrap' => true]]),
            'labelBold' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'left', 'v' => 'center']]),
            'numBold' => $x->style(['font' => $this->font(['bold' => true]), 'border' => self::LINE, 'align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT]),
        ];
        $totalBase = ['font' => $this->font(['bold' => true]), 'fill' => self::TOTAL_FILL, 'border' => self::LINE];
        $s['totalLabel'] = $x->style($totalBase + ['align' => ['h' => 'left', 'v' => 'center']]);
        $s['totalNum'] = $x->style($totalBase + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => self::NUM_FMT]);

        $amountRow = function (int &$r, string $label, array $a, int $labelStyle, int $numStyle) use ($x): void {
            $x->set($r, 0, $label, $labelStyle);
            $x->set($r, 1, $a['proposed'], $numStyle);
            $x->set($r, 2, $a['approved'], $numStyle);
            // TEMP: Amended Amount column hidden for now — uncomment this line (together with the
            // "AMENDED AMOUNT" header in xlsxHeader()) to restore it.
            // $x->set($r, 3, $a['amended'], $numStyle);
            $r++;
        };

        return [$s, $amountRow];
    }

    /**
     * Date (col A) + the three amount headers, the Region/Program/Project label row, two spacer rows.
     * Returns the next row index. $rStart / $title: xlsxConsolidated() only — writing this starting partway
     * down an already-in-progress sheet (one call per region) instead of always at row 0, with $title (a
     * region's own "REGION {n} - APPROVED CORPORATE OPERATING BUDGET" heading, regionTitleFromName())
     * written as its own bold/filled row first. Every other caller leaves both at their defaults —
     * unchanged, row 0, no extra heading row.
     */
    private function xlsxHeader(XlsxWriter $x, array $m, array $s, int $rStart = 0, ?string $title = null): int
    {
        $r = $rStart;
        if ($title !== null) {
            $x->set($r, 0, $title, $s['totalLabel']);
            $x->merge($r, 0, $r, 2);
            $x->rowHeight($r, 22);
            $r++;
        }
        $x->set($r, 0, $m['fiscal_yr'] !== null ? 'FY '.$m['fiscal_yr'].'   |   '.$m['generated'] : 'All Fiscal Years   |   '.$m['generated'], $s['date']);
        $x->set($r, 1, 'PROPOSED AMOUNT', $s['th']);
        $x->set($r, 2, 'APPROVED AMOUNT', $s['th']);
        // TEMP: Amended Amount column hidden for now — uncomment these two lines (together with the
        // amountRow() closure's $a['amended'] write in xlsxCommon()) to restore it.
        // $x->set($r, 3, 'AMENDED AMOUNT', $s['th']);
        // $x->merge($r, 3, $r + 1, 3);
        $x->merge($r, 1, $r + 1, 1);
        $x->merge($r, 2, $r + 1, 2);
        $x->rowHeight($r, 20);
        $r++;

        $x->set($r, 0, "REGION/PROGRAM/PROJECT\nLOCATION (City/Municipality)", $s['labelHead']);
        $x->rowHeight($r, 32);
        $r++;

        $x->rowHeight($r++, 8);   // spacer rows, as in the template
        $x->rowHeight($r++, 8);

        return $r;
    }

    private function xlsxColWidths(XlsxWriter $x, float $labelWidth): void
    {
        $x->colWidth(0, $labelWidth);
        $x->colWidth(1, 20);
        $x->colWidth(2, 20);
        // TEMP: Amended Amount column hidden for now — uncomment together with the rest of the
        // "Amended Amount" column (see xlsxHeader()/xlsxCommon()'s amountRow()) to restore it.
        // $x->colWidth(3, 20);
    }
}
