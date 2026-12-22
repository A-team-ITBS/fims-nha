<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Payroll Management (page app/pages/payroll-page.php, routes app/routes/payroll_management.php).
 *
 * IMPORT ONLY: brings in the monthly employee payroll (the Regular FIMS MONTHLY PAYROLL Excel template) and lists one
 * summary row per imported month (Payroll Month, Year, Import Date, Status, Total Payroll Amount = gross).
 * Per month: Create RFA (createRfa() — a Draft RFA with the import's accounts and amounts) → once that RFA is Approved, the
 * payroll DV is prepared in the DV module from the imported month and must use that RFA.
 *
 * Writes into the payroll tables of the Payroll module (no tables of its own):
 *   fims.payroll_periods       one per month for the Regular payroll, plus one per Special (off-cycle) payroll by name
 *                              (payroll_type, special_name); created when missing; prepared_at/by = import date/user
 *   fims.payroll_employees     employees not in the directory yet are added (existing ones are left as they are)
 *   fims.payroll_records       one per employee per month, with the category totals (gross / net are generated from them)
 *   fims.payroll_record_items  one per employee per payroll item with an amount
 *
 * Column mapping: every amount column of the template is matched to a Payroll Setup item (fims.payroll_items.item_code,
 * compared without the template's surrounding quotes, case-insensitive). The item's category decides what the amount is
 * (EARNING / DEDUCTION / REFUND / EMPLOYER_SHARE) and its account is snapshotted on the line. A column with amounts but
 * no ACTIVE item stops the import, so the totals are never silently wrong — add the item in Payroll Setup first.
 * Identity columns (1INCOME.* / 2INCOME.*) and Excel's "Expr…" helper columns are not amounts.
 */
class PayrollManagementService
{
    private string $tPeriod = 'fims.payroll_periods';
    private string $tRecord = 'fims.payroll_records';
    private string $tLine   = 'fims.payroll_record_items';
    private string $tEmp    = 'fims.payroll_employees';
    private string $tItem   = 'fims.payroll_items';
    private string $tDv     = 'fims.disbursement_vouchers';
    private string $tSt     = 'fims.settings_status';

    private const SHEET_NAME = 'MONTHLY PAYROLL';
    private const MONTHS = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    // Payroll Type of an import (fims.payroll_periods.payroll_type): REGULAR — the monthly payroll, one per month — or SPECIAL — an
    // off-cycle payroll (PBB, Mid-Year Bonus, Terminal Leave, …) named by the user (special_name), any number per month, one per
    // name. Each is its own import with its own RFA → DV → JEV, from the same template; accounts and tax treatment come from the
    // Payroll Setup items of its columns. Special payrolls count in the year's annualization like the Regular one.
    public const REGULAR = 'REGULAR';
    public const SPECIAL = 'SPECIAL';
    // CoSW (Contract of Service Workers): its own template (ID NO., TIN, SALARY, EWT 10/5/2 %, PT 3 % …), one import per cut-off,
    // named like a Special one. Paid as Other Professional Services (5-02-11-990), not salaries: no government share, left out of the
    // annualization / BIR 2316 / GCG report / YTD (they are not employees), and its withholding tax (EWT / PT by ATC — payroll item
    // atc_code) is remitted through the Remittance List with the vendors' withholding (RemittanceListService), not with the payroll's
    // BIR remittance (DeductionRemittanceService).
    public const COSW = 'COSW';
    public const TYPES = [self::REGULAR => 'Regular', self::SPECIAL => 'Special', self::COSW => 'CoSW'];
    // SQL: the payroll periods that count as employee compensation (annualization, YTD, BIR 2316, GCG) — alias p
    public const EMPLOYEE_PAY_SQL = "p.payroll_type <> 'COSW'";

    // Cutoff of a Regular payroll (fims.payroll_periods.cutoff): imported twice a month, each cutoff its own period (RFA → DV → JEV,
    // remittance DVs). No whole-month Regular import; a Regular period without one predates cutoffs.
    public const CUTOFFS = [1 => '1st Half', 2 => '2nd Half'];

    /**
     * "January 2026 – 1st Half" for a Regular payroll ("January 2026" if it predates cutoffs), "January 2026 – Special: PBB 2025"
     * for a Special one ($p: payroll_month, fiscal_yr, payroll_type, special_name, cutoff).
     */
    public static function periodLabel(array $p): string
    {
        $label = (self::MONTHS[(int) ($p['payroll_month'] ?? 0)] ?? '') . ' ' . ($p['fiscal_yr'] ?? '');
        $type = strtoupper((string) ($p['payroll_type'] ?? self::REGULAR));
        if ($type === self::REGULAR || !isset(self::TYPES[$type])) {
            $cut = self::CUTOFFS[(int) ($p['cutoff'] ?? 0)] ?? '';

            return $label . ($cut !== '' ? ' – ' . $cut : '');
        }
        $name = trim((string) ($p['special_name'] ?? ''));

        return $label . ' – ' . self::TYPES[$type] . ($name !== '' ? ': ' . $name : '');
    }

    private const COL_EMPNO = '1INCOME.EMPNO';
    private const COL_DEPT  = '1INCOME.DEPTCD';
    private const COL_LNAME = '1INCOME.LNAME';
    private const COL_FNAME = '1INCOME.FNAME';
    private const COL_MI    = '1INCOME.MI';
    // identity columns of the two templates — FIMS MONTHLY PAYROLL (1INCOME.*) and the CoSW payroll template (plain headers, with TIN)
    private const ID_COLS = [
        'empno' => [self::COL_EMPNO, 'ID NO.', 'ID NO', 'EMP NO', 'EMPLOYEE NO.'],
        'lname' => [self::COL_LNAME, 'LAST NAME'],
        'fname' => [self::COL_FNAME, 'FIRST NAME'],
        'mi'    => [self::COL_MI, 'MIDDLE NAME', 'MI'],
        'dept'  => [self::COL_DEPT, 'DEPT', 'DEPARTMENT'],
        'tin'   => ['TIN'],
    ];

    // record total column per item category
    private const TOTAL_COL = [
        'EARNING'        => 'total_earnings',
        'DEDUCTION'      => 'total_deductions',
        'REFUND'         => 'total_refunds',
        'EMPLOYER_SHARE' => 'total_employer_share',
    ];

    // ═══ Summary list ══════════════════════════════════════════════════════════════════════

    /** One row per imported month (newest first) + KPIs + the years that have imports. Filters: year, status. */
    public function fetchList(array $filters = []): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT p.payroll_period_id, p.fiscal_yr, p.payroll_month, p.payroll_type, p.special_name, p.cutoff, p.period_name, p.status AS period_status,
                        COALESCE(p.prepared_at, MIN(r.created_at)) AS imported_at, u.username AS imported_by_name,
                        COUNT(r.payroll_record_id) AS employee_count,
                        COALESCE(SUM(r.gross_amount), 0) AS total_gross,
                        COALESCE(SUM(r.total_deductions), 0) AS total_deductions,
                        COALESCE(SUM(r.total_refunds), 0) AS total_refunds,
                        COALESCE(SUM(r.net_amount), 0) AS total_net,
                        COALESCE(SUM(r.total_employer_share), 0) AS total_employer_share,
                        COUNT(dv.dv_id) FILTER (WHERE COALESCE(st.name, '') <> 'CANCELLED') AS linked_count,
                        STRING_AGG(DISTINCT dv.dv_no, ', ') FILTER (WHERE COALESCE(st.name, '') <> 'CANCELLED') AS dv_nos,
                        MIN(dv.dv_id) FILTER (WHERE COALESCE(st.name, '') <> 'CANCELLED') AS dv_id,
                        STRING_AGG(DISTINCT st.name, ', ') FILTER (WHERE COALESCE(st.name, '') <> 'CANCELLED') AS dv_statuses,
                        ba.allocation_id AS rfa_id, COALESCE(ba.allocation_number, ba.request_referrence_no) AS rfa_no, rst.name AS rfa_status,
                        MAX(cost.pay_gross) AS pay_gross, MAX(cost.gov_share) AS gov_share
                   FROM {$this->tPeriod} p
                   -- the payroll's cost, the same way the RFA and the DV count it (rfaRequirement()): the employees' gross on the
                   -- expense accounts (earnings, less leave without pay, plus expense refunds) and the government share
                   LEFT JOIN (SELECT r2.payroll_period_id,
                                     SUM(CASE i2.category WHEN 'DEDUCTION' THEN -ri2.amount ELSE ri2.amount END)
                                         FILTER (WHERE i2.category <> 'EMPLOYER_SHARE') AS pay_gross,
                                     SUM(ri2.amount) FILTER (WHERE i2.category = 'EMPLOYER_SHARE') AS gov_share
                                FROM {$this->tLine} ri2
                                JOIN {$this->tRecord} r2 ON r2.payroll_record_id = ri2.payroll_record_id
                                JOIN {$this->tItem} i2 ON i2.payroll_item_id = ri2.payroll_item_id
                               WHERE ri2.account_code LIKE '5-%'
                               GROUP BY r2.payroll_period_id) cost ON cost.payroll_period_id = p.payroll_period_id
                   JOIN {$this->tRecord} r ON r.payroll_period_id = p.payroll_period_id
                   LEFT JOIN {$this->tDv} dv ON dv.dv_id = r.disbursement_voucher_id
                   LEFT JOIN {$this->tSt} st ON st.id = dv.status_id
                   LEFT JOIN uac.users u ON u.user_id = p.prepared_by
                   LEFT JOIN fims.budget_allocation ba ON ba.allocation_id = p.rfa_allocation_id AND ba.deleted_at IS NULL
                   LEFT JOIN {$this->tSt} rst ON rst.id = ba.status_id
                  " . (ctype_digit((string) ($filters['year'] ?? '')) ? 'WHERE p.fiscal_yr = ' . (int) $filters['year'] : '') . '
                  GROUP BY p.payroll_period_id, u.username, ba.allocation_id, rst.name
                  ORDER BY p.fiscal_yr DESC, p.payroll_month DESC, p.payroll_type = \'REGULAR\' DESC, p.special_name, p.cutoff DESC',
                'DB'
            ) ?: [];

            $out = [];
            foreach ($rows as $r) {
                $count  = (int) $r['employee_count'];
                $linked = (int) $r['linked_count'];
                $r['import_status'] = $linked === 0 ? 'IMPORTED' : ($linked >= $count ? 'DV_CREATED' : 'PARTIAL_DV');
                // Total Payroll Amount = gross + government share — exactly the month's RFA and what its DV uses up
                $r['total_gross']          = round((float) ($r['pay_gross'] ?? 0), 2);
                $r['total_employer_share'] = round((float) ($r['gov_share'] ?? 0), 2);
                $r['total_payroll']        = round($r['total_gross'] + $r['total_employer_share'], 2);
                $r['month_name'] = self::MONTHS[(int) $r['payroll_month']] ?? (string) $r['period_name'];
                $r['label'] = self::periodLabel($r);
                if (in_array($filters['status'] ?? '', ['IMPORTED', 'DV_CREATED', 'PARTIAL_DV'], true) && $r['import_status'] !== $filters['status']) {
                    continue;
                }
                $out[] = $r;
            }
            $years = array_map('intval', array_column(App\ExecuteRows(
                "SELECT DISTINCT p.fiscal_yr FROM {$this->tPeriod} p WHERE EXISTS (SELECT 1 FROM {$this->tRecord} r WHERE r.payroll_period_id = p.payroll_period_id) ORDER BY 1 DESC",
                'DB'
            ) ?: [], 'fiscal_yr'));

            // the Special payroll names used so far (the Import modal suggests them, so the same kind is named the same way)
            $specialNames = array_column(App\ExecuteRows(
                "SELECT DISTINCT special_name FROM {$this->tPeriod} WHERE payroll_type <> 'REGULAR' AND COALESCE(special_name, '') <> '' ORDER BY 1",
                'DB'
            ) ?: [], 'special_name');

            return ['success' => true, 'data' => $out, 'years' => $years, 'special_names' => $specialNames, 'kpis' => [
                'imports'     => count($out),
                'total_gross' => round(array_sum(array_map('floatval', array_column($out, 'total_gross'))), 2),
                'total_payroll' => round(array_sum(array_map('floatval', array_column($out, 'total_payroll'))), 2),
                'total_net'   => round(array_sum(array_map('floatval', array_column($out, 'total_net'))), 2),
                'without_dv'  => count(array_filter($out, fn ($r) => $r['import_status'] !== 'DV_CREATED')),
            ]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchList ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the imported payrolls.'];
        }
    }

    // ═══ Employee records of an imported month (the "View" of a summary row) ═════════════

    /** The employees of one imported month with their totals; search (employee no. / name), page, limit. */
    public function fetchRecords(int $periodId, array $q = []): array
    {
        try {
            $p = App\ExecuteRow("SELECT payroll_period_id, fiscal_yr, payroll_month, payroll_type, special_name, cutoff, period_name, status FROM {$this->tPeriod} WHERE payroll_period_id = {$periodId}", 'DB');
            if (!$p) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'Payroll month not found.'];
            }
            $where = ["r.payroll_period_id = {$periodId}"];
            $search = trim((string) ($q['search'] ?? ''));
            if ($search !== '') {
                $s = $this->str('%' . $search . '%');
                $where[] = "(e.employee_no ILIKE {$s} OR e.full_name ILIKE {$s} OR e.department ILIKE {$s})";
            }
            $w     = implode(' AND ', $where);
            $from  = "FROM {$this->tRecord} r JOIN {$this->tEmp} e ON e.employee_id = r.employee_id
                      LEFT JOIN {$this->tDv} dv ON dv.dv_id = r.disbursement_voucher_id WHERE {$w}";
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) {$from}", 'DB');
            $limit = max(5, min(200, (int) ($q['limit'] ?? 25)));
            $page  = max(1, (int) ($q['page'] ?? 1));
            $rows  = App\ExecuteRows(
                "SELECT r.payroll_record_id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.department, e.position,
                        r.gross_amount, r.total_deductions, r.total_refunds, r.net_amount, r.total_employer_share, r.status, dv.dv_no
                 {$from}
                 ORDER BY e.last_name, e.first_name, e.employee_no
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows,
                'period' => ['payroll_period_id' => (int) $p['payroll_period_id'], 'label' => self::periodLabel($p), 'status' => $p['status']],
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchRecords ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the employee records.'];
        }
    }

    /** One employee's amounts for the month, per payroll item (category, item, account, amount). */
    public function fetchRecordItems(int $recordId): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT i.item_code, i.item_name, i.category, ri.account_code, c.account_title, ri.amount
                   FROM {$this->tLine} ri
                   JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id
                   LEFT JOIN fims.chart_of_accounts c ON c.account_code = ri.account_code
                  WHERE ri.payroll_record_id = {$recordId}
                  ORDER BY CASE i.category WHEN 'EARNING' THEN 1 WHEN 'REFUND' THEN 2 WHEN 'DEDUCTION' THEN 3 ELSE 4 END, i.sort_order, i.item_code",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchRecordItems ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the payroll items of this employee.'];
        }
    }

    // ═══ Year-to-Date report ══════════════════════════════════════════════════════════════

    /**
     * Year-to-Date report: one row per imported month of the fiscal year (no employee details) — employees paid, gross,
     * deductions, refunds, net, employer share — plus the totals. Filters: year (required); month (optional: that one
     * month only, else the whole year).
     */
    public function fetchYtd(array $q): array
    {
        try {
            $year = (int) ($q['year'] ?? 0);
            if ($year < 2000 || $year > 2100) {
                return ['success' => false, 'message' => 'Choose the fiscal year.'];
            }
            $where = ["p.fiscal_yr = {$year}", self::EMPLOYEE_PAY_SQL];   // the YTD is the employees' pay: CoSW left out
            $month = (int) ($q['month'] ?? 0);
            if ($month >= 1 && $month <= 12) {
                $where[] = "p.payroll_month = {$month}";
            }
            if (($q['detail'] ?? '') === 'employees') {
                return $this->ytdEmployees($where);   // Export CSV: every employee of the same period
            }
            $rows = App\ExecuteRows(
                "SELECT p.payroll_month, COUNT(DISTINCT r.employee_id) AS employees,
                        SUM(r.gross_amount) AS gross, SUM(r.total_deductions) AS deductions,
                        SUM(r.total_refunds) AS refunds, SUM(r.net_amount) AS net,
                        SUM(r.total_employer_share) AS employer_share
                   FROM {$this->tRecord} r
                   JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                  WHERE " . implode(' AND ', $where) . '
                  GROUP BY p.payroll_month
                  ORDER BY p.payroll_month',
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['payroll_month'] = (int) $r['payroll_month'];
                $r['month_name']    = self::MONTHS[$r['payroll_month']];
                $r['employees']     = (int) $r['employees'];
                foreach (['gross', 'deductions', 'refunds', 'net', 'employer_share'] as $k) {
                    $r[$k] = round((float) $r[$k], 2);
                }
            }
            unset($r);
            $sum = fn (string $k) => round(array_sum(array_column($rows, $k)), 2);
            // employees paid in the period (one person counted once across the months)
            $employees = (int) App\ExecuteScalar(
                "SELECT COUNT(DISTINCT r.employee_id) FROM {$this->tRecord} r
                   JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                  WHERE " . implode(' AND ', $where),
                'DB'
            );
            $months = array_map('intval', array_column(App\ExecuteRows(
                "SELECT DISTINCT p.payroll_month FROM {$this->tPeriod} p
                  WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . " AND EXISTS (SELECT 1 FROM {$this->tRecord} r WHERE r.payroll_period_id = p.payroll_period_id) ORDER BY 1",
                'DB'
            ) ?: [], 'payroll_month'));

            return ['success' => true, 'data' => $rows,
                'months_imported' => array_map(fn ($m) => self::MONTHS[$m], $months),
                'totals' => ['months' => count($rows), 'employees' => $employees, 'gross' => $sum('gross'), 'deductions' => $sum('deductions'),
                    'refunds' => $sum('refunds'), 'net' => $sum('net'), 'employer_share' => $sum('employer_share')]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchYtd ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build the Year-to-Date report.'];
        }
    }

    /**
     * The Year-to-Date CSV: one row per employee paid in the period (the whole year or the one month) — employee details
     * and their totals — plus the totals. $where is fetchYtd()'s period filter (alias p).
     */
    private function ytdEmployees(array $where): array
    {
        $rows = App\ExecuteRows(
            "SELECT e.employee_no, e.last_name, e.first_name, e.middle_name, e.position, e.department, e.employment_status,
                    e.tin, e.pagibig_no, e.philhealth_no,
                    COUNT(DISTINCT p.payroll_period_id) AS months,
                    SUM(r.gross_amount) AS ytd_gross, SUM(r.total_deductions) AS ytd_deductions,
                    SUM(r.total_refunds) AS ytd_refunds, SUM(r.net_amount) AS ytd_net,
                    SUM(r.total_employer_share) AS ytd_employer_share
               FROM {$this->tRecord} r
               JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
               JOIN {$this->tEmp} e ON e.employee_id = r.employee_id
              WHERE " . implode(' AND ', $where) . '
              GROUP BY e.employee_id
              ORDER BY e.last_name, e.first_name, e.employee_no',
            'DB'
        ) ?: [];
        $sum = fn (string $k) => round(array_sum(array_map('floatval', array_column($rows, $k))), 2);

        return ['success' => true, 'data' => $rows,
            'totals' => ['employees' => count($rows), 'ytd_gross' => $sum('ytd_gross'), 'ytd_deductions' => $sum('ytd_deductions'),
                'ytd_refunds' => $sum('ytd_refunds'), 'ytd_net' => $sum('ytd_net'), 'ytd_employer_share' => $sum('ytd_employer_share')]];
    }

    // ═══ Tax annualization (year-end tax on compensation, BIR 2316) ═══════════════════════════

    // 13th month and other benefits: exempt up to ₱90,000 / year. The de minimis limits are data, not constants —
    // fims.payroll_de_minimis_benefits (01 - table/57), editable on Payroll Setup; see deMinimisLimits().
    private const BENEFIT_CAP = 90000.00;
    // TRAIN graduated income tax table (2023 onward): [over, base tax, rate on the excess over `over`]
    private const TAX_TABLE = [[8000000, 2202500, 0.35], [2000000, 402500, 0.30], [800000, 102500, 0.25],
                               [400000, 22500, 0.20], [250000, 0, 0.15]];
    private const PAY_TREATMENTS = ['TAXABLE', 'NON_TAXABLE', 'DE_MINIMIS', 'BENEFIT_90K'];

    /**
     * The de minimis benefits and their yearly limits: [de_minimis_id => {code, name, limit_amount, limit_per, annual_limit}]
     * (annual_limit = limit_amount × 12 for a MONTH limit). An INACTIVE benefit, or a de minimis item linked to none, has
     * no exemption — all of it goes to the ₱90,000 benefits.
     */
    private function deMinimisLimits(): array
    {
        $out = [];
        foreach (App\ExecuteRows("SELECT de_minimis_id, code, name, limit_amount, limit_per FROM fims.payroll_de_minimis_benefits
                                   WHERE status = 'ACTIVE' ORDER BY sort_order, name", 'DB') ?: [] as $r) {
            $amt = round((float) $r['limit_amount'], 2);
            $out[(int) $r['de_minimis_id']] = ['code' => $r['code'], 'name' => $r['name'], 'limit_amount' => $amt, 'limit_per' => $r['limit_per'],
                'annual_limit' => round($r['limit_per'] === 'MONTH' ? $amt * 12 : $amt, 2)];
        }

        return $out;
    }

    /** [total paid, total exempt] of an employee's de minimis amounts per benefit ([de_minimis_id|0 => amount]). */
    private static function deMinimisExempt(array $byBenefit, array $limits): array
    {
        $paid = $exempt = 0.0;
        foreach ($byBenefit as $id => $amt) {
            $amt   = max(0.0, (float) $amt);
            $paid += $amt;
            $exempt += min($amt, $limits[$id]['annual_limit'] ?? 0.0);
        }

        return [round($paid, 2), round($exempt, 2)];
    }

    /** Annual tax due on a taxable compensation income (TAX_TABLE). */
    public static function annualTax(float $taxable): float
    {
        foreach (self::TAX_TABLE as [$over, $base, $rate]) {
            if ($taxable > $over) {
                return round($base + ($taxable - $over) * $rate, 2);
            }
        }

        return 0.0;
    }

    /**
     * Annualize a fiscal year: from every imported payroll line of the year (its Payroll Setup item's tax_treatment, signed
     * by its category — see 01 - table/48), each employee's gross, non-taxable, taxable income, tax due and the
     * adjustment against the tax withheld, stored in fims.payroll_annualization (the year's rows are replaced; see
     * 01 - table/56). The December adjustment is shown, not applied — the payroll is imported, not computed here.
     */
    public function annualize(int $year, int $userId): array
    {
        if ($year < 2000 || $year > 2100) {
            return ['success' => false, 'message' => 'Choose the fiscal year.'];
        }
        try {
            $lines = App\ExecuteRows(
                "SELECT r.employee_id, i.category, i.tax_treatment, COALESCE(i.de_minimis_id, 0) AS de_minimis_id, SUM(li.amount) AS amount
                   FROM {$this->tLine} li
                   JOIN {$this->tRecord} r ON r.payroll_record_id = li.payroll_record_id
                   JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                   JOIN {$this->tItem} i ON i.payroll_item_id = li.payroll_item_id
                  WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . "
                  GROUP BY 1, 2, 3, 4",
                'DB'
            ) ?: [];
            if (!$lines) {
                return ['success' => false, 'message' => "No payroll imported for {$year} — nothing to annualize."];
            }
            $months = [];
            foreach (App\ExecuteRows(
                // months, not imports: a Special payroll in a month already paid by the Regular one is not another month
                "SELECT r.employee_id, COUNT(DISTINCT p.payroll_month) AS months FROM {$this->tRecord} r
                   JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . " GROUP BY r.employee_id",
                'DB'
            ) ?: [] as $m) {
                $months[(int) $m['employee_id']] = (int) $m['months'];
            }

            // per employee: the signed sum per tax treatment
            $emp = [];
            foreach ($lines as $l) {
                $t   = (string) $l['tax_treatment'];
                $amt = (float) $l['amount'];
                $pay = in_array($t, self::PAY_TREATMENTS, true);
                $sign = match ((string) $l['category']) {
                    'EARNING'   => $pay ? 1 : 0,
                    'DEDUCTION' => $pay ? -1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? 1 : 0),
                    'REFUND'    => $pay ? 1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? -1 : 0),
                    default     => 0,
                };
                if ($sign === 0 || $t === 'NONE') {
                    continue;
                }
                $id = (int) $l['employee_id'];
                if ($t === 'DE_MINIMIS') {   // per benefit — each has its own limit
                    $dm = (int) $l['de_minimis_id'];
                    $emp[$id]['DE_MINIMIS'][$dm] = ($emp[$id]['DE_MINIMIS'][$dm] ?? 0.0) + $sign * $amt;
                    continue;
                }
                $emp[$id][$t] = ($emp[$id][$t] ?? 0.0) + $sign * $amt;
            }

            $limits = $this->deMinimisLimits();
            $rows = [];
            foreach ($emp as $id => $s) {
                $get        = static fn (string $k) => round(max(0.0, (float) ($s[$k] ?? 0.0)), 2);
                $taxablePay = $get('TAXABLE');
                $nonTaxPay  = $get('NON_TAXABLE');
                [$deMinPaid, $deMinExempt] = self::deMinimisExempt($s['DE_MINIMIS'] ?? [], $limits);
                $benefits   = round($get('BENEFIT_90K') + ($deMinPaid - $deMinExempt), 2);
                $benExempt  = round(min($benefits, self::BENEFIT_CAP), 2);
                $contrib    = $get('CONTRIBUTION');
                $gross      = round($taxablePay + $nonTaxPay + $deMinPaid + $get('BENEFIT_90K'), 2);
                $nonTax     = round($nonTaxPay + $deMinExempt + $benExempt + $contrib, 2);
                $taxable    = round(max(0.0, $gross - $nonTax), 2);
                $taxDue     = self::annualTax($taxable);
                $withheld   = round($s['WITHHOLDING_TAX'] ?? 0.0, 2);
                $adj        = round($taxDue - $withheld, 2);
                $rows[] = [
                    'employee_id' => $id, 'months_paid' => $months[$id] ?? 0,
                    'taxable_pay' => $taxablePay, 'non_taxable_pay' => $nonTaxPay, 'de_minimis' => $deMinPaid,
                    'de_minimis_exempt' => $deMinExempt, 'benefits' => $benefits, 'benefits_exempt' => $benExempt,
                    'contributions' => $contrib, 'gross_compensation' => $gross, 'total_non_taxable' => $nonTax,
                    'taxable_income' => $taxable, 'tax_due' => $taxDue, 'tax_withheld' => $withheld, 'tax_adjustment' => $adj,
                    'status' => abs($adj) < 1 ? 'CORRECT' : ($adj > 0 ? 'UNDERPAID' : 'OVERPAID'),
                ];
            }

            App\Execute('BEGIN', 'DB');
            try {
                App\Execute("DELETE FROM fims.payroll_annualization WHERE fiscal_yr = {$year}", 'DB');
                foreach ($rows as $r) {
                    $cols = array_keys($r);
                    $vals = array_map(static fn ($v) => is_string($v) ? "'" . $v . "'" : (string) $v, array_values($r));
                    App\Execute('INSERT INTO fims.payroll_annualization (fiscal_yr, ' . implode(', ', $cols) . ', computed_by, computed_at)
                                 VALUES (' . $year . ', ' . implode(', ', $vals) . ', ' . ($userId ?: 'NULL') . ', CURRENT_TIMESTAMP)', 'DB');
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            $count = fn (string $st) => count(array_filter($rows, static fn ($r) => $r['status'] === $st));

            return ['success' => true, 'message' => count($rows) . " employee(s) annualized for {$year}: "
                . $count('UNDERPAID') . ' underpaid, ' . $count('OVERPAID') . ' overpaid, ' . $count('CORRECT') . ' correct.'];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::annualize ' . $e->getMessage());

            return ['success' => false, 'message' => 'The annualization failed.'];
        }
    }

    /**
     * The stored annualization of a year (fims.payroll_annualization + the employee), with totals and when it was last
     * run — and how many lines of the year belong to items with no tax treatment yet (a hint to check Payroll Setup).
     */
    public function fetchAnnualization(int $year): array
    {
        if ($year < 2000 || $year > 2100) {
            return ['success' => false, 'message' => 'Choose the fiscal year.'];
        }
        try {
            $rows = App\ExecuteRows(
                "SELECT a.*, e.employee_no, e.last_name, e.first_name, e.middle_name, e.tin, e.position, e.department
                   FROM fims.payroll_annualization a
                   JOIN {$this->tEmp} e ON e.employee_id = a.employee_id
                  WHERE a.fiscal_yr = {$year}
                  ORDER BY e.last_name, e.first_name, e.employee_no",
                'DB'
            ) ?: [];
            $money = ['taxable_pay', 'non_taxable_pay', 'de_minimis', 'de_minimis_exempt', 'benefits', 'benefits_exempt', 'contributions',
                      'gross_compensation', 'total_non_taxable', 'taxable_income', 'tax_due', 'tax_withheld', 'tax_adjustment'];
            foreach ($rows as &$r) {
                foreach ($money as $k) {
                    $r[$k] = round((float) $r[$k], 2);
                }
                $r['months_paid'] = (int) $r['months_paid'];
            }
            unset($r);
            $sum = fn (string $k) => round(array_sum(array_column($rows, $k)), 2);
            $untreated = (int) App\ExecuteScalar(
                "SELECT COUNT(DISTINCT i.payroll_item_id) FROM {$this->tLine} li
                   JOIN {$this->tRecord} r ON r.payroll_record_id = li.payroll_record_id
                   JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                   JOIN {$this->tItem} i ON i.payroll_item_id = li.payroll_item_id
                  WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . " AND i.category IN ('EARNING', 'REFUND') AND i.tax_treatment = 'NONE'",
                'DB'
            );

            return ['success' => true, 'data' => $rows,
                'computed_at' => $rows ? max(array_column($rows, 'computed_at')) : null,
                'untreated_items' => $untreated,
                'totals' => ['employees' => count($rows), 'gross_compensation' => $sum('gross_compensation'), 'total_non_taxable' => $sum('total_non_taxable'),
                    'taxable_income' => $sum('taxable_income'), 'tax_due' => $sum('tax_due'), 'tax_withheld' => $sum('tax_withheld'),
                    'tax_adjustment' => $sum('tax_adjustment'),
                    'underpaid' => count(array_filter($rows, static fn ($r) => $r['status'] === 'UNDERPAID')),
                    'overpaid' => count(array_filter($rows, static fn ($r) => $r['status'] === 'OVERPAID'))]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchAnnualization ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the annualization.'];
        }
    }

    /**
     * One employee's ANNUALIZATION WORKSHEET for a year — the client's "Annualization of Income" template (EMP ANZN sheet),
     * built from the year's payroll lines (same tax treatments, signs and ceilings as annualize()):
     *   months     — per payroll month: basic (TAXABLE pay), tax withheld, GSIS, HDMF, PHIC, union dues (the CONTRIBUTION
     *                lines, told apart by account: 2-02-01-020 GSIS, -030 Pag-IBIG, -040 PhilHealth, anything else union
     *                dues) and the net (basic − tax − contributions);
     *   benefits   — each 13th month / other-benefit item's year total (BENEFIT_90K) + the de minimis excess;
     *   de_minimis — rice / uniform: actual, ceiling, excess;
     *   computation— basic less contributions, benefits over ₱90,000, gross taxable income, tax due (TRAIN), tax withheld,
     *                tax due / (refund).
     * PERA (NON_TAXABLE) is left out of it, as in the client's sheet (exempt in full, it doesn't change the result).
     * Returns ['success' => false, 'message'] when the employee has no payroll in that year.
     */
    public function annualizationWorksheet(int $year, int $employeeId): array
    {
        if ($year < 2000 || $year > 2100 || $employeeId <= 0) {
            return ['success' => false, 'message' => 'Choose the fiscal year and the employee.'];
        }
        $emp = App\ExecuteRow("SELECT employee_id, employee_no, last_name, first_name, middle_name, department, position, tin FROM {$this->tEmp} WHERE employee_id = {$employeeId}", 'DB');
        if (!$emp) {
            return ['success' => false, 'message' => 'Employee not found.'];
        }
        $lines = App\ExecuteRows(
            "SELECT p.payroll_month, i.item_code, i.item_name, i.category, i.tax_treatment,
                    COALESCE(NULLIF(li.account_code, ''), i.account_code, '') AS account_code, SUM(li.amount) AS amount,
                    COALESCE(i.de_minimis_id, 0) AS de_minimis_id
               FROM {$this->tLine} li
               JOIN {$this->tRecord} r ON r.payroll_record_id = li.payroll_record_id
               JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
               JOIN {$this->tItem} i ON i.payroll_item_id = li.payroll_item_id
              WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . " AND r.employee_id = {$employeeId}
              GROUP BY 1, 2, 3, 4, 5, 6, 8",
            'DB'
        ) ?: [];
        if (!$lines) {
            return ['success' => false, 'message' => "No payroll for this employee in {$year}."];
        }

        $blank  = ['basic' => 0.0, 'tax' => 0.0, 'gsis' => 0.0, 'hdmf' => 0.0, 'phic' => 0.0, 'union_dues' => 0.0];
        $months = [];
        $benefits = [];
        // every active de minimis benefit is listed (as the client's sheet), paid or not; a de minimis item linked to no
        // benefit shows as its own row with no limit (all of it is excess)
        $limits = $this->deMinimisLimits();
        $deMin  = [];
        foreach ($limits as $id => $b) {
            $deMin[$id] = ['name' => $b['name'], 'actual' => 0.0, 'limit' => $b['annual_limit'], 'limit_entered' => $b['limit_amount'],
                'limit_note' => $b['limit_per'] === 'MONTH' ? number_format($b['limit_amount'], 2) . ' / month' : null];
        }
        foreach ($lines as $l) {
            $t   = (string) $l['tax_treatment'];
            $pay = in_array($t, self::PAY_TREATMENTS, true);
            $sign = match ((string) $l['category']) {
                'EARNING'   => $pay ? 1 : 0,
                'DEDUCTION' => $pay ? -1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? 1 : 0),
                'REFUND'    => $pay ? 1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? -1 : 0),
                default     => 0,
            };
            if ($sign === 0 || $t === 'NONE' || $t === 'NON_TAXABLE') {
                continue;
            }
            $m   = (int) $l['payroll_month'];
            $amt = $sign * (float) $l['amount'];
            $months[$m] ??= $blank;
            if ($t === 'TAXABLE') {
                $months[$m]['basic'] += $amt;
            } elseif ($t === 'WITHHOLDING_TAX') {
                $months[$m]['tax'] += $amt;
            } elseif ($t === 'CONTRIBUTION') {
                $acct = (string) $l['account_code'];
                $col  = str_starts_with($acct, '2-02-01-020') ? 'gsis' : (str_starts_with($acct, '2-02-01-030') ? 'hdmf'
                      : (str_starts_with($acct, '2-02-01-040') ? 'phic' : 'union_dues'));
                $months[$m][$col] += $amt;
            } elseif ($t === 'BENEFIT_90K') {
                $code = (string) $l['item_code'];
                $benefits[$code] ??= ['name' => (string) $l['item_name'], 'amount' => 0.0];
                $benefits[$code]['amount'] += $amt;
            } elseif ($t === 'DE_MINIMIS') {
                $dm = (int) $l['de_minimis_id'];
                if (!isset($deMin[$dm])) {   // not linked to an (active) benefit: no limit
                    $deMin[$dm] = ['name' => (string) $l['item_name'], 'actual' => 0.0, 'limit' => 0.0, 'limit_entered' => 0.0, 'limit_note' => 'no limit set'];
                }
                $deMin[$dm]['actual'] += $amt;
            }
        }
        ksort($months);
        $rows = [];
        $tot  = $blank + ['net' => 0.0];
        foreach ($months as $m => $v) {
            $v = array_map(static fn ($x) => round($x, 2), $v);
            $v['net'] = round($v['basic'] - $v['tax'] - $v['gsis'] - $v['hdmf'] - $v['phic'] - $v['union_dues'], 2);
            $rows[] = ['month' => $m, 'month_name' => strtoupper(self::MONTHS[$m])] + $v;
            foreach ($tot as $k => $_) {
                $tot[$k] += $v[$k];
            }
        }
        $tot = array_map(static fn ($x) => round($x, 2), $tot);

        $deMinRows = [];
        $excess    = 0.0;
        foreach ($deMin as $d) {
            $actual = round(max(0.0, $d['actual']), 2);
            $x = round(max(0.0, $actual - $d['limit']), 2);
            $excess += $x;
            $deMinRows[] = ['name' => $d['name'], 'actual' => $actual, 'limit' => $d['limit'], 'limit_entered' => $d['limit_entered'],
                'limit_note' => $d['limit_note'], 'excess' => $x];
        }
        $benefitRows = [];
        foreach ($benefits as $code => $b) {
            $benefitRows[] = ['code' => $code, 'name' => $b['name'], 'amount' => round($b['amount'], 2)];
        }
        $benefitTotal = round(array_sum(array_column($benefitRows, 'amount')) + $excess, 2);
        $contrib      = round($tot['gsis'] + $tot['hdmf'] + $tot['phic'] + $tot['union_dues'], 2);
        $regular      = round($tot['basic'] - $contrib, 2);
        $benTaxable   = round(max(0.0, $benefitTotal - self::BENEFIT_CAP), 2);
        $grossTaxable = round(max(0.0, $regular + $benTaxable), 2);
        $taxDue       = self::annualTax($grossTaxable);

        return ['success' => true, 'data' => [
            'year' => $year, 'employee' => $emp, 'months' => $rows, 'totals' => $tot,
            'benefits' => $benefitRows, 'de_minimis_excess' => round($excess, 2), 'benefits_total' => $benefitTotal,
            'benefit_cap' => self::BENEFIT_CAP, 'de_minimis' => $deMinRows,
            'exempt' => ['gsis' => $tot['gsis'], 'hdmf' => $tot['hdmf'], 'phic' => $tot['phic'], 'union_dues' => $tot['union_dues'], 'total' => $contrib],
            'computation' => ['regular_taxable' => $regular, 'benefits_taxable' => $benTaxable, 'gross_taxable' => $grossTaxable,
                'tax_due' => $taxDue, 'tax_withheld' => $tot['tax'], 'balance' => round($taxDue - $tot['tax'], 2)],
            'tax_table' => array_reverse(self::TAX_TABLE),
        ]];
    }

    // ═══ File template ═══════════════════════════════════════════════════════════════════

    /**
     * The columns the import recognises: the identity columns, every ACTIVE Payroll Setup item, and the amount columns
     * of the actual import form with their Payroll Setup status (form_columns).
     */
    public function fetchTemplateColumns(): array
    {
        try {
            $items = $this->templateItems();

            return ['success' => true, 'identity' => [
                ['column' => self::COL_EMPNO, 'label' => 'Employee Number', 'required' => true],
                ['column' => self::COL_DEPT, 'label' => 'Department Code', 'required' => false],
                ['column' => self::COL_LNAME, 'label' => 'Last Name', 'required' => true],
                ['column' => self::COL_FNAME, 'label' => 'First Name', 'required' => true],
                ['column' => self::COL_MI, 'label' => 'Middle Initial', 'required' => false],
            ], 'items' => $items, 'form_file' => basename(self::templateFile()), 'form_columns' => $this->formColumns(),
                'cosw_file' => self::COSW_TEMPLATE_NAME, 'cosw_identity' => self::COSW_ID_COLUMNS, 'cosw_columns' => $this->coswColumns()];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::fetchTemplateColumns ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the template columns.'];
        }
    }

    /**
     * The download: the payroll office's actual import form, _shared/template/MONTHLY-PAYROLL-TEMPLATE.xlsx (sheet
     * "MONTHLY PAYROLL", its 132 columns, styles, widths and frozen header) with every employee row removed, so the
     * same file comes back filled. The header cells become inline strings and the shared-string list is emptied, so no
     * name from the sample rows is left inside the file; calcChain goes too (its formulas were in the removed rows).
     * Returns the .xlsx bytes, or null when the form is missing / unreadable.
     */
    public function buildTemplate(): ?string
    {
        $src = self::templateFile();
        $in  = new \ZipArchive();
        if (!is_file($src) || $in->open($src) !== true) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'prtpl');
        $out = new \ZipArchive();
        try {
            $sheet = (string) $in->getFromName('xl/worksheets/sheet1.xml');
            if ($sheet === '' || !preg_match('~<row r="1"[^>]*>.*?</row>~s', $sheet, $m)) {
                return null;
            }
            $shared = [];
            if (($ss = $in->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (simplexml_load_string($ss)->si as $si) {
                    $t = isset($si->t) ? (string) $si->t : '';
                    if (!isset($si->t)) {
                        foreach ($si->r as $run) {
                            $t .= (string) $run->t;
                        }
                    }
                    $shared[] = $t;
                }
            }
            $lastCol = 'A';
            $header = preg_replace_callback('~<c r="([A-Z]+)1"([^>]*?)(?:/>|>(.*?)</c>)~s', function ($c) use ($shared, &$lastCol) {
                $lastCol = $c[1];
                $attrs = preg_replace('~\s+t="[^"]*"~', '', $c[2]);
                $inner = $c[3] ?? '';
                $value = '';
                if (preg_match('~<v>(.*?)</v>~s', $inner, $v)) {
                    $value = str_contains($c[2], 't="s"') ? ($shared[(int) $v[1]] ?? '') : html_entity_decode($v[1], ENT_XML1);
                } elseif (preg_match('~<t[^>]*>(.*?)</t>~s', $inner, $v)) {
                    $value = html_entity_decode($v[1], ENT_XML1);
                }

                return $value === '' ? "<c r=\"{$c[1]}1\"{$attrs}/>"
                    : "<c r=\"{$c[1]}1\"{$attrs} t=\"inlineStr\"><is><t>" . htmlspecialchars($value, ENT_XML1) . '</t></is></c>';
            }, $m[0]);
            $sheet = preg_replace('~<sheetData>.*</sheetData>~s', '<sheetData>' . $header . '</sheetData>', $sheet);
            $sheet = preg_replace('~<dimension ref="[^"]*"/>~', '<dimension ref="A1:' . $lastCol . '1"/>', $sheet);
            $sheet = preg_replace(['~topLeftCell="[A-Z]+\d+"~', '~activeCell="[A-Z]+\d+"~', '~sqref="[A-Z]+\d+"~'], ['topLeftCell="A2"', 'activeCell="A2"', 'sqref="A2"'], $sheet);

            if ($out->open($tmp, \ZipArchive::OVERWRITE) !== true) {
                return null;
            }
            for ($i = 0; $i < $in->numFiles; $i++) {
                $name = $in->getNameIndex($i);
                $data = (string) $in->getFromIndex($i);
                if ($name === 'xl/calcChain.xml') {
                    continue;
                }
                if ($name === 'xl/worksheets/sheet1.xml') {
                    $data = $sheet;
                } elseif ($name === 'xl/sharedStrings.xml') {
                    $data = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="0" uniqueCount="0"/>';
                } elseif ($name === '[Content_Types].xml') {
                    $data = preg_replace('~<Override PartName="/xl/calcChain\.xml"[^>]*/>~', '', $data);
                } elseif ($name === 'xl/_rels/workbook.xml.rels') {
                    $data = preg_replace('~<Relationship [^>]*Target="calcChain\.xml"[^>]*/>~', '', $data);
                }
                $out->addFromString($name, $data);
            }
            $out->close();

            return (string) file_get_contents($tmp);
        } finally {
            $in->close();
            @unlink($tmp);
        }
    }

    /** The CoSW payroll template's amount columns (the CoSW items of "04 - seed_data/33") — what a CoSW file is expected to carry. */
    private const COSW_COLUMNS = ['SALARY', 'REFUND FROM PREV. CUT-OFF', '10% TAX REFUND', '5% TAX REFUND', '2% TAX REFUND', '3% TAX REFUND',
        'UNDERTIME', 'OVERPAYMENT', 'EWT 10%', 'BP EWT 10%', 'EWT 5%', 'BP EWT 5%', 'EWT 2%', 'BP EWT 2%', 'PT 3%', 'BP PT 3%',
        'PFAI CONT', 'PFAI WELFARE', 'NHA HOUSE & LOT AWARDS'];

    /** The CoSW download's file name. */
    public const COSW_TEMPLATE_NAME = 'COSW-PAYROLL-TEMPLATE.xlsx';

    /** The CoSW payroll template's identity columns, in the form's order (ID_COLS aliases — what parseUpload() reads). */
    private const COSW_ID_COLUMNS = [
        ['column' => 'ID NO.', 'label' => 'Worker ID number', 'required' => true],
        ['column' => 'TIN', 'label' => 'Worker TIN (the BIR 2307 payee)', 'required' => false],
        ['column' => 'DEPT', 'label' => 'Department / office code', 'required' => false],
        ['column' => 'LAST NAME', 'label' => 'Last name', 'required' => true],
        ['column' => 'FIRST NAME', 'label' => 'First name', 'required' => true],
        ['column' => 'MIDDLE NAME', 'label' => 'Middle name', 'required' => false],
    ];

    /** The CoSW form's amount columns, each with its Payroll Setup item (name, type, account, status) — or NOT_SET_UP. */
    private function coswColumns(): array
    {
        $items = [];
        foreach (App\ExecuteRows(
            "SELECT i.item_code, i.item_name, i.category, i.account_code, i.status, c.account_title
               FROM {$this->tItem} i LEFT JOIN fims.chart_of_accounts c ON c.account_code = i.account_code",
            'DB'
        ) ?: [] as $it) {
            $items[$this->itemKey($it['item_code'])] = $it;
        }
        $out = [];
        foreach (self::COSW_COLUMNS as $col) {
            $it = $items[$this->itemKey($col)] ?? null;
            $out[] = ['column' => $col, 'item_name' => $it['item_name'] ?? null, 'category' => $it['category'] ?? null,
                'account_code' => $it['account_code'] ?? null, 'account_title' => $it['account_title'] ?? null,
                'status' => $it ? $it['status'] : 'NOT_SET_UP'];
        }

        return $out;
    }

    /**
     * The CoSW download: an empty CoSW payroll form — row 1 the column names (identity, then the amount columns), row 2 each
     * amount column's account from Payroll Setup with (Dr) for pay / refunds and (Cr) for deductions; workers from row 3.
     * The same layout parseUpload() reads for a CoSW payroll (the account row under the headers is skipped as data).
     */
    public function buildCoswTemplate(): string
    {
        $x    = new XlsxWriter('CoSW PAYROLL');
        $head = $x->style(['font' => ['bold' => true], 'fill' => 'D9E1F2', 'border' => '000000', 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]);
        $acct = $x->style(['font' => ['italic' => true, 'sz' => 9, 'color' => '595959'], 'border' => '000000', 'align' => ['h' => 'center']]);
        $col  = 0;
        foreach (self::COSW_ID_COLUMNS as $c) {
            $x->set(0, $col, $c['column'], $head);
            $x->set(1, $col, '', $acct);
            $x->colWidth($col, in_array($c['column'], ['LAST NAME', 'FIRST NAME', 'MIDDLE NAME'], true) ? 18 : 16);
            $col++;
        }
        foreach ($this->coswColumns() as $c) {
            $x->set(0, $col, $c['column'], $head);
            $side = $c['category'] === 'DEDUCTION' ? 'Cr' : 'Dr';
            $x->set(1, $col, $c['account_code'] ? "{$c['account_code']} ({$side})" : '', $acct);
            $x->colWidth($col, 17);
            $col++;
        }
        $x->rowHeight(0, 30);
        $x->freeze(2);
        $x->gridLines(true);

        return $x->render();
    }

    /** Column number (1 = A) → its Excel letters (28 → AB). */
    private static function colLetter(int $n): string
    {
        $s = '';
        for (; $n > 0; $n = intdiv($n - 1, 26)) {
            $s = chr(65 + ($n - 1) % 26) . $s;
        }

        return $s;
    }

    /**
     * A new column's likely meaning: a template column that is MISSING from this file and that it resembles (one name holds the other,
     * or ≥ 60 % alike — "BASIC SALARY 2026" for BASIC_SALARY). null when none does (see parseUpload() for the main-pay fallback).
     */
    private static function renamedFrom(string $header, array $missing): ?array
    {
        $norm = static fn ($s) => preg_replace('/[^A-Z0-9%]/', '', strtoupper($s));
        $h = $norm($header);
        $best = null;
        $bestScore = 0.0;
        foreach ($missing as $m) {
            $k = $norm($m);
            if ($k === '' || $h === '') {
                continue;
            }
            similar_text($h, $k, $pct);
            $score = (str_contains($h, $k) || str_contains($k, $h)) ? 100.0 : $pct;
            if ($score > $bestScore) {
                [$best, $bestScore] = [$m, $score];
            }
        }
        return $best !== null && $bestScore >= 60 ? ['code' => $best, 'why' => 'similar'] : null;
    }

    /** The payroll office's import form (also the download). */
    private static function templateFile(): string
    {
        return dirname(__DIR__, 2) . '/_shared/template/MONTHLY-PAYROLL-TEMPLATE.xlsx';
    }

    /**
     * The amount columns of the import form (row 1, without identity / Expr columns), each with its Payroll Setup
     * status: ACTIVE / INACTIVE item, or NOT_SET_UP — what the File Template tab shows.
     */
    private function formColumns(): array
    {
        $items = [];
        foreach (App\ExecuteRows("SELECT item_code, item_name, category, account_code, status FROM {$this->tItem}", 'DB') ?: [] as $it) {
            $items[$this->itemKey($it['item_code'])] = $it;
        }
        $rows = is_file(self::templateFile()) ? $this->readXlsx(self::templateFile()) : null;
        $out  = [];
        foreach ($rows[1] ?? [] as $h) {
            $h = trim((string) $h);
            $u = strtoupper($h);
            if ($h === '' || preg_match('/^EXPR\d*$/i', $h) || str_starts_with($u, '1INCOME.') || str_starts_with($u, '2INCOME.')) {
                continue;
            }
            $key  = $this->itemKey($h);
            $item = $items[$key] ?? null;
            $out[] = ['column' => $key, 'status' => $item ? $item['status'] : 'NOT_SET_UP', 'category' => $item['category'] ?? null,
                'account_code' => $item['account_code'] ?? null, 'item_name' => $item['item_name'] ?? null];
        }

        return $out;
    }

    private function templateItems(): array
    {
        return App\ExecuteRows(
            "SELECT i.item_code, i.item_name, i.category, i.account_code, c.account_title
               FROM {$this->tItem} i LEFT JOIN fims.chart_of_accounts c ON c.account_code = i.account_code
              WHERE i.status = 'ACTIVE'
              ORDER BY CASE i.category WHEN 'EARNING' THEN 1 WHEN 'REFUND' THEN 2 WHEN 'DEDUCTION' THEN 3 ELSE 4 END, i.sort_order, i.item_code",
            'DB'
        ) ?: [];
    }

    // ═══ DV module (the payroll DV is prepared in Disbursement Voucher from an imported month) ═══
    // Link: fims.payroll_records.disbursement_voucher_id — every record of the month points at the DV.
    // A CANCELLED DV releases the month (releaseDv()); a deleted DV clears it too (and the FK is ON DELETE SET NULL).

    /** fims.deduction_types codes the payroll deductions are shown under on the DV, by account prefix. */
    private const DV_DED_TYPE_BY_PREFIX = [
        '2-02-01-020' => 'PAYROLL_GSIS',
        '2-02-01-040' => 'PAYROLL_PHILHEALTH',
        '2-02-01-030' => 'PAYROLL_PAGIBIG',
        '2-02-01-010' => 'PAYROLL_WTAX',
    ];
    private const DV_DED_TYPE_OTHER = 'PAYROLL_OTHER';
    private const DV_AP_ACCOUNT     = '2-01-01-010'; // Accounts Payable — fallback payable for an unmapped government share
    private const DV_NET_PAY_ACCOUNT = '2-01-01-020'; // Due to Officers and Employees — net pay owed to the employees (Treasury's payment entry debits it)

    /**
     * Government (employer) share: the payroll JEV recognizes it — Dr the share's expense account, Cr the agency's Due to … —
     * and the remittance DV later pays that Due to … (DeductionRemittanceService). Expense account prefix → payable account.
     * ECC (Employees Compensation) is remitted to GSIS. A share on an account not listed here credits Accounts Payable.
     */
    public const GOV_SHARE_PAYABLE = [
        '5-01-03-010' => '2-02-01-020', // Retirement and Life Insurance Premiums → Due to GSIS
        '5-01-03-040' => '2-02-01-020', // Employees Compensation Insurance Premiums (ECC) → Due to GSIS
        '5-01-03-020' => '2-02-01-030', // Pag-IBIG Contributions → Due to Pag-IBIG
        '5-01-03-030' => '2-02-01-040', // PhilHealth Contributions → Due to PhilHealth
        '5-01-03-050' => '2-02-01-150', // Provident/Welfare Fund Contributions → Due to PFAI
    ];

    /** The payable a government-share expense account is credited to in the payroll JEV (see GOV_SHARE_PAYABLE). */
    public static function govSharePayable(string $expenseAccount): string
    {
        foreach (self::GOV_SHARE_PAYABLE as $prefix => $payable) {
            if (str_starts_with($expenseAccount, $prefix)) {
                return $payable;
            }
        }

        return self::DV_AP_ACCOUNT;
    }

    /** Imported months a DV can be prepared from: not used by another live DV (plus the one DV $dvId already uses). */
    public function available(int $dvId = 0): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT p.payroll_period_id, p.fiscal_yr, p.payroll_month, p.payroll_type, p.special_name, p.cutoff,
                        COUNT(r.payroll_record_id) AS employee_count,
                        COALESCE(SUM(r.gross_amount), 0) AS total_gross, COALESCE(SUM(r.net_amount), 0) AS total_net,
                        BOOL_OR(r.disbursement_voucher_id = {$dvId}) AS is_this_dv
                   FROM {$this->tPeriod} p
                   JOIN {$this->tRecord} r ON r.payroll_period_id = p.payroll_period_id
                   LEFT JOIN {$this->tDv} dv ON dv.dv_id = r.disbursement_voucher_id
                   LEFT JOIN {$this->tSt} st ON st.id = dv.status_id
                  GROUP BY p.payroll_period_id
                 HAVING NOT BOOL_OR(r.disbursement_voucher_id IS NOT NULL AND r.disbursement_voucher_id <> {$dvId} AND COALESCE(st.name, '') <> 'CANCELLED')
                  ORDER BY p.fiscal_yr DESC, p.payroll_month DESC, p.payroll_type = 'REGULAR' DESC, p.special_name, p.cutoff",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['label'] = self::periodLabel($r);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::available ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the imported payroll months.'];
        }
    }

    /**
     * What the DV form fills from an imported month. Amounts are summed per account from payroll_record_items:
     *   expense side (5-…): EARNING adds, a DEDUCTION / REFUND on an expense account (leave without pay, overpayment
     *     recovery…) changes that same account — this is the DV's gross amount (the debits);
     *   everything else (Due to GSIS / BIR / PhilHealth / Pag-IBIG, other payables, receivables): DEDUCTION credits it,
     *     REFUND debits it back — these are the DV's deductions;
     *   net = gross − deductions = the month's total net pay → Cr Accounts Payable.
     * The government (employer) share is in the payroll JEV too: Dr its expense account (5-01-03-…), Cr the agency's Due to …
     * (GOV_SHARE_PAYABLE) — it is not paid to the employees, so the DV's Amount / deductions / net stay the employees'; the
     * remittance DV later pays the Due to …. With it, the DV uses up its RFA exactly: gross + government share.
     */
    public function dvData(int $periodId): array
    {
        try {
            $p = App\ExecuteRow("SELECT payroll_period_id, fiscal_yr, payroll_month, payroll_type, special_name, cutoff FROM {$this->tPeriod} WHERE payroll_period_id = {$periodId}", 'DB');
            if (!$p) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'Payroll month not found.'];
            }
            $label = self::periodLabel($p);
            $tot = App\ExecuteRow(
                "SELECT COUNT(*) AS n, COALESCE(SUM(net_amount), 0) AS net FROM {$this->tRecord} WHERE payroll_period_id = {$periodId}",
                'DB'
            );
            if (!(int) $tot['n']) {
                return ['success' => false, 'message' => "{$label} has no imported payroll."];
            }
            $sums = App\ExecuteRows(
                "SELECT i.category, ri.account_code, SUM(ri.amount) AS amount
                   FROM {$this->tLine} ri
                   JOIN {$this->tRecord} r ON r.payroll_record_id = ri.payroll_record_id
                   JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id
                  WHERE r.payroll_period_id = {$periodId}
                  GROUP BY i.category, ri.account_code",
                'DB'
            ) ?: [];

            $expense = $liability = [];
            $govShare = [];   // government-share expense account => amount (JEV only — not the employees' gross / deductions)
            $missing = [];
            foreach ($sums as $s) {
                $acct = (string) ($s['account_code'] ?? '');
                $amt  = (float) $s['amount'];
                if ($acct === '') {
                    $missing[] = $s['category'];
                    continue;
                }
                if ($s['category'] === 'EMPLOYER_SHARE') {
                    $govShare[$acct] = ($govShare[$acct] ?? 0) + $amt;
                    continue;
                }
                $isExpense = str_starts_with($acct, '5-');
                $sign = match ($s['category']) {
                    'EARNING' => 1,
                    'REFUND'  => $isExpense ? 1 : -1,
                    default   => $isExpense ? -1 : 1, // DEDUCTION
                };
                if ($isExpense) {
                    $expense[$acct] = ($expense[$acct] ?? 0) + $sign * $amt;
                } else {
                    $liability[$acct] = ($liability[$acct] ?? 0) + $sign * $amt;
                }
            }
            if ($missing) {
                return ['success' => false, 'message' => 'Some payroll items of ' . $label . ' have no account. Set their account in Payroll Setup, then import the month again.'];
            }
            $gross = round(array_sum($expense), 2);
            $dedTotal = round(array_sum($liability), 2);
            $net = round($gross - $dedTotal, 2);
            if ($gross <= 0) {
                return ['success' => false, 'message' => "{$label} has no earnings to pay."];
            }

            $govPayable = [];   // agency payable => government share credited to it
            foreach ($govShare as $acct => $amt) {
                $payable = self::govSharePayable((string) $acct);
                $govPayable[$payable] = ($govPayable[$payable] ?? 0) + $amt;
            }
            $employerShare = round(array_sum($govShare), 2);

            // DV deductions, grouped into the payroll deduction types (fallback: OTHER)
            $types = [];
            foreach (App\ExecuteRows("SELECT deduction_type_id, code, name, account_code FROM fims.deduction_types WHERE is_active", 'DB') ?: [] as $t) {
                $types[$t['code']] = $t;
            }
            $byType = [];
            foreach ($liability as $acct => $amt) {
                $code = self::DV_DED_TYPE_OTHER;
                foreach (self::DV_DED_TYPE_BY_PREFIX as $prefix => $c) {
                    if (str_starts_with($acct, $prefix)) {
                        $code = $c;
                        break;
                    }
                }
                if (!isset($types[$code])) {
                    $code = isset($types[self::DV_DED_TYPE_OTHER]) ? self::DV_DED_TYPE_OTHER : 'OTHER';
                }
                // a type with no default account (the plain "OTHER" fallback) needs one line per account
                $key = empty($types[$code]['account_code'] ?? null) ? "{$code}|{$acct}" : $code;
                $byType[$key] = ($byType[$key] ?? 0) + $amt;
            }
            $warnings = [];
            if (array_filter($byType, fn ($a) => $a < -0.004)) {
                // refunds larger than a type's deductions: show one combined line instead
                $code = isset($types[self::DV_DED_TYPE_OTHER]) ? self::DV_DED_TYPE_OTHER : 'OTHER';
                if (empty($types[$code]['account_code'] ?? null)) {
                    arsort($liability);
                    $code .= '|' . array_key_first($liability);
                }
                $byType = [$code => $dedTotal];
                $warnings[] = 'Refunds exceed some deductions — the deductions are shown as one combined line.';
            }
            if (!isset($types[self::DV_DED_TYPE_OTHER]) && !isset($types['PAYROLL_GSIS'])) {
                $warnings[] = 'The payroll deduction types (GSIS, PhilHealth, Pag-IBIG, Withholding Tax) are not set up yet, so the deductions show as "Other" — run the deduction types seed (04 - seed_data/08).';
            }
            $deductions = [];
            foreach ($byType as $key => $amt) {
                [$code, $acct] = array_pad(explode('|', (string) $key, 2), 2, null);
                $amt = round($amt, 2);
                if (abs($amt) < 0.005 || !isset($types[$code])) {
                    continue;
                }
                $deductions[] = [
                    'deduction_type_id' => (int) $types[$code]['deduction_type_id'],
                    'code'              => $code,
                    'name'              => $types[$code]['name'],
                    'rate'              => null,
                    'deduction_amount'  => $amt,
                    'account_code'      => $acct, // only for a type without a default account; else the type's own
                ];
            }

            // accounting entry — debits first: Dr salaries & benefits, Dr government share; then the credits: Cr payables /
            // receivables (employee deductions), Cr each agency's Due to … for the government share, Cr Accounts Payable for the net pay
            // every line's Particular is the DV's own Particulars (the voucher form keeps them in step when it is edited)
            $particulars = $p['payroll_type'] === self::COSW
                ? "Payment of services of {$tot['n']} contract of service workers for {$label}."
                : "Payment of salaries and other compensation of {$tot['n']} officers and employees for the month of {$label}.";
            $lines = [];
            arsort($expense);
            foreach ($expense as $acct => $amt) {
                $amt = round($amt, 2);
                if (abs($amt) >= 0.005) {
                    $lines[] = ['account_code' => $acct, 'description' => $particulars, 'debit' => $amt > 0 ? $amt : 0, 'credit' => $amt < 0 ? -$amt : 0];
                }
            }
            ksort($govShare);
            foreach ($govShare as $acct => $amt) {
                $amt = round($amt, 2);
                if (abs($amt) >= 0.005) {
                    $lines[] = ['account_code' => $acct, 'description' => $particulars, 'debit' => $amt > 0 ? $amt : 0, 'credit' => $amt < 0 ? -$amt : 0];
                }
            }
            ksort($liability);
            foreach ($liability as $acct => $amt) {
                $amt = round($amt, 2);
                if (abs($amt) >= 0.005) {
                    $lines[] = ['account_code' => $acct, 'description' => $particulars, 'debit' => $amt < 0 ? -$amt : 0, 'credit' => $amt > 0 ? $amt : 0];
                }
            }
            ksort($govPayable);
            foreach ($govPayable as $acct => $amt) {
                $amt = round($amt, 2);
                if (abs($amt) >= 0.005) {
                    $lines[] = ['account_code' => $acct, 'description' => $particulars, 'debit' => $amt < 0 ? -$amt : 0, 'credit' => $amt > 0 ? $amt : 0];
                }
            }
            if ($net > 0) {
                $lines[] = ['account_code' => self::DV_NET_PAY_ACCOUNT, 'description' => $particulars, 'debit' => 0, 'credit' => $net];
            }

            return ['success' => true, 'data' => [
                'payroll_period_id' => (int) $p['payroll_period_id'],
                'label'             => $label,
                'employee_count'    => (int) $tot['n'],
                'gross_amount'      => $gross,
                'total_deductions'  => $dedTotal,
                'net_amount'        => $net,
                'employer_share'    => $employerShare,                     // in the JEV, not in Amount / deductions / net
                'total_payroll'     => round($gross + $employerShare, 2),  // what the month's RFA is for and the DV uses up
                'claimant_name'     => $p['payroll_type'] === self::COSW ? 'Contract of Service Workers of NHA' : 'Officers and Employees of NHA',
                'particulars'       => $particulars,
                'account_code'      => array_key_first($expense),
                'deductions'        => $deductions,
                'lines'             => $lines,
                'warnings'          => $warnings,
                'rfa'               => $this->rfaFor($periodId), // the month's payroll RFA (Create RFA) — the DV form selects it
            ]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::dvData ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to read the imported payroll for the DV.'];
        }
    }

    /** DisbursementVoucherService::create()/update(): error text, or null when month $periodId may be used by DV $dvId. */
    public function validateDvLink(int $periodId, int $dvId = 0): ?string
    {
        $avail = $this->available($dvId);
        if (!$avail['success']) {
            return $avail['message'];
        }
        foreach ($avail['data'] as $r) {
            if ((int) $r['payroll_period_id'] === $periodId) {
                return null;
            }
        }
        $p = App\ExecuteRow("SELECT fiscal_yr, payroll_month, payroll_type, special_name, cutoff FROM {$this->tPeriod} WHERE payroll_period_id = {$periodId}", 'DB');

        return $p ? 'The ' . self::periodLabel($p) . ' payroll has no imported records or is already used by another Disbursement Voucher.'
            : "Payroll month #{$periodId} does not exist.";
    }

    /** DisbursementVoucherService::create()/update(), inside their transaction: point month $periodId (or none) at DV $dvId. */
    public function syncDvLink(int $dvId, ?int $periodId): void
    {
        App\Execute("UPDATE {$this->tRecord} SET disbursement_voucher_id = NULL, updated_at = CURRENT_TIMESTAMP
                      WHERE disbursement_voucher_id = {$dvId}" . ($periodId ? " AND payroll_period_id <> {$periodId}" : ''), 'DB');
        if ($periodId) {
            App\Execute("UPDATE {$this->tRecord} SET disbursement_voucher_id = {$dvId}, updated_at = CURRENT_TIMESTAMP
                          WHERE payroll_period_id = {$periodId}", 'DB');
        }
    }

    /** DisbursementVoucherService::changeStatus() (CANCELLED) / delete(): the month is free for a new DV again. */
    public function releaseDv(int $dvId): void
    {
        App\Execute("UPDATE {$this->tRecord} SET disbursement_voucher_id = NULL, updated_at = CURRENT_TIMESTAMP WHERE disbursement_voucher_id = {$dvId}", 'DB');
    }

    /** DisbursementVoucherService::fetchById(): the imported month this DV pays, or null. */
    public function forDv(int $dvId): ?array
    {
        $row = App\ExecuteRow(
            "SELECT p.payroll_period_id, p.fiscal_yr, p.payroll_month, p.payroll_type, p.special_name, p.cutoff, COUNT(*) AS employee_count,
                    SUM(r.gross_amount) AS total_gross, SUM(r.net_amount) AS total_net
               FROM {$this->tRecord} r JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
              WHERE r.disbursement_voucher_id = {$dvId}
              GROUP BY p.payroll_period_id LIMIT 1",
            'DB'
        );
        if (!$row) {
            return null;
        }
        $row['label'] = self::periodLabel($row);
        // the government share and the payroll total (gross + government share = what the DV uses up of its RFA)
        $req = $this->rfaRequirement((int) $row['payroll_period_id']);
        $row['employer_share'] = $req['employer_share'] ?? 0;
        $row['total_payroll']  = $req['total'] ?? null;

        return $row;
    }

    // ═══ BIR 1601-C — the month's compensation and tax withheld ════════════════════════════

    /**
     * Part II of BIR 1601-C (Monthly Remittance Return of Income Taxes Withheld on Compensation) for one calendar month: every
     * EMPLOYEE payroll of the month (Regular and Special — a CoSW payroll is not compensation), counted with the items' tax
     * treatment the way the annualization does:
     *   i14 total compensation (TAXABLE + NON_TAXABLE + DE_MINIMIS + BENEFIT_90K pay);
     *   i17 13th month & other benefits exempt this month — the ₱90,000 cap counted per employee year-to-date (benefits paid in
     *       earlier months use it up first; de minimis over its limit joins the benefits, as in the annualization);
     *   i18 de minimis exempt this month — each benefit's yearly limit counted year-to-date per employee;
     *   i19 mandatory contributions and union dues (employee share, CONTRIBUTION); i20 other non-taxable pay (NON_TAXABLE: PERA);
     *   i25 taxes withheld (WITHHOLDING_TAX, less tax refunds).
     * Also: the payrolls counted (labels), employees, and the month's BIR payroll remittance (DV / date / no. / amount) for Part III.
     */
    public function bir1601cFigures(int $year, int $month): array
    {
        if ($year < 2000 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Choose the year and the month.');
        }
        $lines = App\ExecuteRows(
            "SELECT r.employee_id, p.payroll_month, i.category, i.tax_treatment, COALESCE(i.de_minimis_id, 0) AS de_minimis_id, SUM(li.amount) AS amount
               FROM {$this->tLine} li
               JOIN {$this->tRecord} r ON r.payroll_record_id = li.payroll_record_id
               JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
               JOIN {$this->tItem} i ON i.payroll_item_id = li.payroll_item_id
              WHERE p.fiscal_yr = {$year} AND p.payroll_month <= {$month} AND " . self::EMPLOYEE_PAY_SQL . "
              GROUP BY 1, 2, 3, 4, 5",
            'DB'
        ) ?: [];
        // per employee: [through the month before, through this month] → treatment sums (de minimis per benefit); this month's own sums
        $cum = [];
        $now = ['TAXABLE' => 0.0, 'NON_TAXABLE' => 0.0, 'DE_MINIMIS' => 0.0, 'BENEFIT_90K' => 0.0, 'CONTRIBUTION' => 0.0, 'WITHHOLDING_TAX' => 0.0];
        $emps = [];
        $nowEmp = [];
        foreach ($lines as $l) {
            $t   = (string) $l['tax_treatment'];
            $pay = in_array($t, self::PAY_TREATMENTS, true);
            $sign = match ((string) $l['category']) {
                'EARNING'   => $pay ? 1 : 0,
                'DEDUCTION' => $pay ? -1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? 1 : 0),
                'REFUND'    => $pay ? 1 : (in_array($t, ['CONTRIBUTION', 'WITHHOLDING_TAX'], true) ? -1 : 0),
                default     => 0,
            };
            if ($sign === 0 || $t === 'NONE') {
                continue;
            }
            $id  = (int) $l['employee_id'];
            $amt = $sign * (float) $l['amount'];
            $thisMonth = (int) $l['payroll_month'] === $month;
            foreach ($thisMonth ? [1] : [0, 1] as $k) {   // 0 = before this month, 1 = through this month
                if ($t === 'DE_MINIMIS') {
                    $cum[$id][$k]['DE_MINIMIS'][(int) $l['de_minimis_id']] = ($cum[$id][$k]['DE_MINIMIS'][(int) $l['de_minimis_id']] ?? 0.0) + $amt;
                } else {
                    $cum[$id][$k][$t] = ($cum[$id][$k][$t] ?? 0.0) + $amt;
                }
            }
            if ($thisMonth) {
                $now[$t] += $amt;
                $emps[$id] = true;
                $nowEmp[$id][$t] = ($nowEmp[$id][$t] ?? 0.0) + $amt;   // the per-employee breakdown ("Show computation" on the 1601-C Edit Form)
            }
        }
        // the exempt de minimis and benefits through a point of the year (the annualization's rule) — this month's = through it less before it
        $limits = $this->deMinimisLimits();
        $exempt = function (array $s) use ($limits): array {
            [$deMinPaid, $deMinExempt] = self::deMinimisExempt($s['DE_MINIMIS'] ?? [], $limits);
            $benefits = max(0.0, (float) ($s['BENEFIT_90K'] ?? 0.0)) + ($deMinPaid - $deMinExempt);

            return [$deMinExempt, min($benefits, self::BENEFIT_CAP)];
        };
        $i17 = $i18 = 0.0;
        $r2 = static fn ($x) => round((float) $x, 2);
        $perEmp = [];
        foreach (array_keys($emps) as $id) {
            [$dmAfter, $benAfter]   = $exempt($cum[$id][1] ?? []);
            [$dmBefore, $benBefore] = $exempt($cum[$id][0] ?? []);
            $i18 += $dmAfter - $dmBefore;
            $i17 += $benAfter - $benBefore;
            // the same figures for this employee alone: items 14, 17–20, 22 (14 less 17–20 — items 15 / 16 are typed in) and 25
            $n = $nowEmp[$id] ?? [];
            $comp = ($n['TAXABLE'] ?? 0) + ($n['NON_TAXABLE'] ?? 0) + ($n['DE_MINIMIS'] ?? 0) + ($n['BENEFIT_90K'] ?? 0);
            $row = ['employee_id' => $id, 'compensation' => $r2($comp), 'benefits' => $r2($benAfter - $benBefore), 'de_minimis' => $r2($dmAfter - $dmBefore),
                    'contributions' => $r2($n['CONTRIBUTION'] ?? 0), 'non_taxable' => $r2($n['NON_TAXABLE'] ?? 0), 'tax' => $r2($n['WITHHOLDING_TAX'] ?? 0),
                    'benefits_ytd' => $r2($benAfter)];
            $row['taxable'] = $r2($row['compensation'] - $row['benefits'] - $row['de_minimis'] - $row['contributions'] - $row['non_taxable']);
            $perEmp[$id] = $row;
        }
        if ($perEmp) {
            foreach (App\ExecuteRows("SELECT employee_id, employee_no, btrim(last_name || ', ' || COALESCE(first_name, '') || ' ' || COALESCE(middle_name, '')) AS name
                                        FROM {$this->tEmp} WHERE employee_id IN (" . implode(', ', array_keys($perEmp)) . ')', 'DB') ?: [] as $e) {
                $perEmp[(int) $e['employee_id']] += ['employee_no' => $e['employee_no'], 'name' => $e['name']];
            }
            uasort($perEmp, static fn ($a, $b) => strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')));
        }

        $periods = App\ExecuteRows(
            "SELECT p.payroll_period_id, p.fiscal_yr, p.payroll_month, p.payroll_type, p.special_name, p.cutoff FROM {$this->tPeriod} p
              WHERE p.fiscal_yr = {$year} AND p.payroll_month = {$month} AND " . self::EMPLOYEE_PAY_SQL . "
                AND EXISTS (SELECT 1 FROM {$this->tRecord} r WHERE r.payroll_period_id = p.payroll_period_id)
              ORDER BY p.payroll_type = 'REGULAR' DESC, p.special_name, p.cutoff",
            'DB'
        ) ?: [];
        // Part III: the month's BIR payroll remittance(s) (Deductions & Remittances) — their DV, date and amount
        $remit = App\ExecuteRows(
            "SELECT rm.total_amount, rm.remittance_date, rm.remittance_no, rm.remittance_method, rm.remittance_receipt_no, rm.receipt_date, dv.dv_no, dv.dv_date, st.name AS dv_status
               FROM fims.payroll_remittances rm
               JOIN {$this->tPeriod} p ON p.payroll_period_id = rm.payroll_period_id
               LEFT JOIN {$this->tDv} dv ON dv.dv_id = rm.disbursement_voucher_id
               LEFT JOIN {$this->tSt} st ON st.id = dv.status_id
              WHERE p.fiscal_yr = {$year} AND p.payroll_month = {$month} AND rm.remittance_agency = 'BIR' AND rm.remittance_status <> 'CANCELLED'
              ORDER BY dv.dv_date, dv.dv_no",
            'DB'
        ) ?: [];

        return [
            'year' => $year, 'month' => $month, 'employees' => count($emps),
            'payrolls' => array_map(fn ($p) => self::periodLabel($p), $periods),
            'i14' => $r2($now['TAXABLE'] + $now['NON_TAXABLE'] + $now['DE_MINIMIS'] + $now['BENEFIT_90K']),
            'i17' => $r2($i17), 'i18' => $r2($i18), 'i19' => $r2($now['CONTRIBUTION']), 'i20' => $r2($now['NON_TAXABLE']),
            'i25' => $r2($now['WITHHOLDING_TAX']),
            'per_employee' => array_values($perEmp),
            'remittances' => array_map(static fn ($x) => [
                'dv_no' => $x['dv_no'], 'dv_status' => $x['dv_status'], 'date' => $x['receipt_date'] ?: ($x['remittance_date'] ?: $x['dv_date']),
                // the BIR's confirmation (eROR / TRA) is the receipt Accounting enters at Confirm Receipt; blank until then (the DV no. is in `dv_no`)
                'no' => (string) ($x['remittance_receipt_no'] ?? ''), 'method' => $x['remittance_method'], 'amount' => $r2($x['total_amount']),
            ], $remit),
        ];
    }

    /**
     * BIR 1604-C Part II and its alphalist (Schedule 1) for a year:
     *   months   [1..12 => {tax, remittance {date, no, dv_no, amount} | null}] — each month's taxes withheld on compensation (1601-C item
     *            25: the employee payrolls' WITHHOLDING_TAX less refunds; CoSW is not compensation) and its BIR payroll remittance;
     *   employees the stored annualization (fims.payroll_annualization — Payroll Management → Annualization) per employee with the
     *            first / last month paid, by last name — the alphalist rows; [] when the year has not been annualized.
     */
    public function bir1604cData(int $year): array
    {
        if ($year < 2000 || $year > 2100) {
            throw new \InvalidArgumentException('Choose the year.');
        }
        $months = array_fill_keys(range(1, 12), ['tax' => 0.0, 'remittance' => null]);
        foreach (App\ExecuteRows(
            "SELECT p.payroll_month, SUM(CASE WHEN i.category = 'REFUND' THEN -li.amount WHEN i.category = 'DEDUCTION' THEN li.amount ELSE 0 END) AS tax
               FROM {$this->tLine} li
               JOIN {$this->tRecord} r ON r.payroll_record_id = li.payroll_record_id
               JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
               JOIN {$this->tItem} i ON i.payroll_item_id = li.payroll_item_id
              WHERE p.fiscal_yr = {$year} AND " . self::EMPLOYEE_PAY_SQL . " AND i.tax_treatment = 'WITHHOLDING_TAX'
              GROUP BY 1",
            'DB'
        ) ?: [] as $r) {
            $months[(int) $r['payroll_month']]['tax'] = round((float) $r['tax'], 2);
        }
        foreach (App\ExecuteRows(
            "SELECT p.payroll_month, MAX(COALESCE(rm.receipt_date, rm.remittance_date, dv.dv_date)) AS date, STRING_AGG(DISTINCT rm.remittance_receipt_no, ', ') AS no,
                    STRING_AGG(DISTINCT dv.dv_no, ', ') AS dv_no, SUM(rm.total_amount) AS amount
               FROM fims.payroll_remittances rm
               JOIN {$this->tPeriod} p ON p.payroll_period_id = rm.payroll_period_id
               LEFT JOIN {$this->tDv} dv ON dv.dv_id = rm.disbursement_voucher_id
              WHERE p.fiscal_yr = {$year} AND rm.remittance_agency = 'BIR' AND rm.remittance_status <> 'CANCELLED' AND " . self::EMPLOYEE_PAY_SQL . "
              GROUP BY 1",
            'DB'
        ) ?: [] as $r) {
            $months[(int) $r['payroll_month']]['remittance'] = ['date' => $r['date'], 'no' => $r['no'], 'dv_no' => $r['dv_no'], 'amount' => round((float) $r['amount'], 2)];
        }
        $employees = App\ExecuteRows(
            "SELECT a.*, e.employee_no, e.last_name, e.first_name, e.middle_name, e.tin, e.employment_status,
                    (SELECT MIN(p.payroll_month) FROM {$this->tRecord} r JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                      WHERE r.employee_id = a.employee_id AND p.fiscal_yr = a.fiscal_yr AND " . self::EMPLOYEE_PAY_SQL . ") AS first_month,
                    (SELECT MAX(p.payroll_month) FROM {$this->tRecord} r JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id
                      WHERE r.employee_id = a.employee_id AND p.fiscal_yr = a.fiscal_yr AND " . self::EMPLOYEE_PAY_SQL . ") AS last_month
               FROM fims.payroll_annualization a JOIN {$this->tEmp} e ON e.employee_id = a.employee_id
              WHERE a.fiscal_yr = {$year}
              ORDER BY e.last_name, e.first_name, e.employee_no",
            'DB'
        ) ?: [];

        return ['year' => $year, 'months' => $months, 'employees' => $employees];
    }

    // ═══ CoSW withholding per worker (BIR 2307) ════════════════════════════════════════════

    /**
     * The workers of a CoSW payroll DV who had tax withheld (an item with an atc_code): [{payroll_record_id, employee_no, name,
     * tin, tax}] by name — [] for any other DV. Bir2307PrintService issues one 2307 per worker.
     */
    public function coswWorkers(int $dvId): array
    {
        return array_map(static fn ($r) => $r + ['tax' => round((float) $r['tax'], 2)], App\ExecuteRows(
            "SELECT r.payroll_record_id, e.employee_no,
                    btrim(e.last_name || ', ' || COALESCE(e.first_name, '') || ' ' || COALESCE(e.middle_name, '')) AS name,
                    COALESCE(e.tin, '') AS tin,
                    SUM(CASE WHEN i.category = 'REFUND' THEN -ri.amount ELSE ri.amount END) AS tax
               FROM {$this->tRecord} r
               JOIN {$this->tPeriod} p ON p.payroll_period_id = r.payroll_period_id AND p.payroll_type = 'COSW'
               JOIN {$this->tEmp} e ON e.employee_id = r.employee_id
               JOIN {$this->tLine} ri ON ri.payroll_record_id = r.payroll_record_id
               JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id AND i.atc_code IS NOT NULL
              WHERE r.disbursement_voucher_id = {$dvId}
              GROUP BY r.payroll_record_id, e.employee_no, e.last_name, e.first_name, e.middle_name, e.tin
             HAVING SUM(CASE WHEN i.category = 'REFUND' THEN -ri.amount ELSE ri.amount END) > 0
              ORDER BY 3",
            'DB'
        ) ?: []);
    }

    /**
     * One CoSW worker's tax lines by ATC — the 2307's Part III rows {atc_code, rate, tax_base, withholding_tax, description}, EWT
     * first, then percentage tax (WB…). The same figures as the Remittance List (RemittanceListService::itemsSql()): the tax withheld
     * less refunds; base = the worker's pay for the cut-off (the 5-… lines) when the regular column was withheld, plus the back pay
     * a "BP …" column was withheld on (tax ÷ rate); a line that is only a refund uses tax ÷ rate.
     */
    public function coswTaxLines(int $recordId): array
    {
        $pay = (float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(CASE WHEN i.category = 'DEDUCTION' THEN -ri.amount ELSE ri.amount END), 0)
               FROM {$this->tLine} ri JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id
              WHERE ri.payroll_record_id = {$recordId} AND ri.account_code LIKE '5-%'",
            'DB'
        );
        $rows = App\ExecuteRows(
            "SELECT i.atc_code, a.tax_rate AS rate, a.description,
                    SUM(CASE WHEN i.category = 'REFUND' THEN -ri.amount ELSE ri.amount END) AS tax,
                    COALESCE(SUM(ri.amount) FILTER (WHERE i.category = 'DEDUCTION' AND i.item_code NOT ILIKE 'BP %'), 0) AS reg_tax,
                    COALESCE(SUM(ri.amount) FILTER (WHERE i.category = 'DEDUCTION' AND i.item_code ILIKE 'BP %'), 0) AS bp_tax
               FROM {$this->tLine} ri
               JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id AND i.atc_code IS NOT NULL
               JOIN fims.atc_codes a ON a.atc_code = i.atc_code AND a.tax_rate > 0
              WHERE ri.payroll_record_id = {$recordId}
              GROUP BY i.atc_code, a.tax_rate, a.description
             HAVING SUM(CASE WHEN i.category = 'REFUND' THEN -ri.amount ELSE ri.amount END) > 0
              ORDER BY i.atc_code LIKE 'WB%', i.atc_code",
            'DB'
        ) ?: [];

        return array_map(static function ($r) use ($pay) {
            $rate = (float) $r['rate'];
            $base = ((float) $r['reg_tax'] > 0 ? $pay : 0.0) + (float) $r['bp_tax'] * 100 / $rate
                  + ((float) $r['reg_tax'] <= 0 && (float) $r['bp_tax'] <= 0 ? (float) $r['tax'] * 100 / $rate : 0.0);

            return ['atc_code' => strtoupper(trim((string) $r['atc_code'])), 'rate' => $rate, 'tax_base' => round($base, 2),
                'withholding_tax' => round((float) $r['tax'], 2), 'description' => $r['description']];
        }, $rows);
    }

    // ═══ Payroll RFA (Create RFA) ══════════════════════════════════════════════════════════
    //
    // A payroll DV draws from the month's OWN RFA: Payroll Management → Create RFA builds it from the import, and the DV module
    // only accepts that RFA for the month (DisbursementVoucherService::checkPayrollAgainstRfas()). The RFA is an ordinary memo
    // request (BudgetAllocationService::create(), saved as Draft) made of one direct COE draw block — no Parent CBA, no Project,
    // no vendor — with one line per imported expense account:
    //   the 5-… accounts as dvData() sums them (earnings, less leave without pay, plus expense refunds) = the DV's gross, and
    //   the employer (government) share accounts (5-01-03-…), which the payroll's remittance DVs pay later without an RFA.
    // So the RFA's amount is exactly what the payroll costs: gross + employer share. Each account is charged to an approved
    // budget line (Budget Proposal) of the same fiscal year with that account code — the line with the most available balance.

    /** The month's imported charges per account: ['expense' => [acct => amount], 'employer' => [acct => amount], 'missing' => bool]. */
    private function payrollCharges(int $periodId): array
    {
        $expense = $employer = [];
        $missing = false;
        foreach (App\ExecuteRows(
            "SELECT i.category, ri.account_code, SUM(ri.amount) AS amount
               FROM {$this->tLine} ri
               JOIN {$this->tRecord} r ON r.payroll_record_id = ri.payroll_record_id
               JOIN {$this->tItem} i ON i.payroll_item_id = ri.payroll_item_id
              WHERE r.payroll_period_id = {$periodId}
              GROUP BY i.category, ri.account_code",
            'DB'
        ) ?: [] as $s) {
            $acct = (string) ($s['account_code'] ?? '');
            $amt  = (float) $s['amount'];
            if ($acct === '') {
                $missing = true;
                continue;
            }
            if (!str_starts_with($acct, '5-')) {
                continue; // payables / receivables: deductions, not a cost of the payroll
            }
            if ($s['category'] === 'EMPLOYER_SHARE') {
                $employer[$acct] = ($employer[$acct] ?? 0) + $amt;
            } else {
                // same signs as dvData(): an EARNING or REFUND adds to the expense account, a DEDUCTION (leave without pay) reduces it
                $expense[$acct] = ($expense[$acct] ?? 0) + ($s['category'] === 'DEDUCTION' ? -$amt : $amt);
            }
        }

        return ['expense' => $expense, 'employer' => $employer, 'missing' => $missing];
    }

    /** The month's live payroll RFA (not deleted), or null: allocation_id, allocation_number, request_referrence_no, status. */
    public function rfaFor(int $periodId): ?array
    {
        $row = App\ExecuteRow(
            "SELECT a.allocation_id, a.allocation_number, a.request_referrence_no, a.fiscal_year, st.name AS status
               FROM {$this->tPeriod} p
               JOIN fims.budget_allocation a ON a.allocation_id = p.rfa_allocation_id AND a.deleted_at IS NULL
               LEFT JOIN {$this->tSt} st ON st.id = a.status_id
              WHERE p.payroll_period_id = {$periodId}",
            'DB'
        );

        return $row ?: null;
    }

    /**
     * What the month's payroll RFA must cover — gross (the DV's amount) + employer share — or ['error' => …].
     * Used by Create RFA and by the DV module's payroll check, so the two always agree on the figure.
     */
    public function rfaRequirement(int $periodId): array
    {
        $c = $this->payrollCharges($periodId);
        if ($c['missing']) {
            return ['error' => 'Some payroll items of this month have no account. Set their account in Payroll Setup, then import the month again.'];
        }
        $gross    = round(array_sum($c['expense']), 2);
        $employer = round(array_sum($c['employer']), 2);

        return ['gross' => $gross, 'employer_share' => $employer, 'total' => round($gross + $employer, 2), 'expense' => $c['expense'], 'employer' => $c['employer']];
    }

    /** POST /payroll-management/rfa/{periodId}: create the month's payroll RFA (Draft) from the import. */
    public function createRfa(int $periodId, int $userId): array
    {
        try {
            $p = App\ExecuteRow("SELECT payroll_period_id, fiscal_yr, payroll_month, payroll_type, special_name, cutoff FROM {$this->tPeriod} WHERE payroll_period_id = {$periodId}", 'DB');
            if (!$p) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'Payroll month not found.'];
            }
            $fy    = (int) $p['fiscal_yr'];
            $label = self::periodLabel($p);
            $count = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tRecord} WHERE payroll_period_id = {$periodId}", 'DB');
            if (!$count) {
                return ['success' => false, 'message' => "{$label} has no imported payroll."];
            }
            if ($rfa = $this->rfaFor($periodId)) {
                return ['success' => false, 'httpCode' => 409, 'message' => "The {$label} payroll already has its RFA (" . ($rfa['allocation_number'] ?: $rfa['request_referrence_no']) . ", {$rfa['status']}).",
                    'data' => $rfa];
            }

            $req = $this->rfaRequirement($periodId);
            if (isset($req['error'])) {
                return ['success' => false, 'message' => $req['error']];
            }
            $charges = [];
            foreach ([$req['expense'], $req['employer']] as $group) {
                foreach ($group as $acct => $amt) {
                    $charges[$acct] = round(($charges[$acct] ?? 0) + $amt, 2);
                }
            }
            ksort($charges);
            if ($neg = array_keys(array_filter($charges, fn ($a) => $a < -0.004))) {
                return ['success' => false, 'message' => "The {$label} payroll has a negative total on account " . implode(', ', $neg) . ' (refunds or leave without pay larger than the earnings) — check the import.'];
            }
            $charges = array_filter($charges, fn ($a) => $a >= 0.005);
            if (!$charges) {
                return ['success' => false, 'message' => "{$label} has no amounts to request."];
            }

            // the fiscal year's approved budget lines (the same list the RFA form's COB picker shows), by account code
            $approved = (new BudgetLineItemService())->fetchApproved('', '', '', (string) $fy);
            if (!($approved['success'] ?? false)) {
                return ['success' => false, 'message' => $approved['message'] ?? 'Failed to load the approved budget lines.'];
            }
            $byAccount = [];
            foreach ($approved['data'] as $li) {
                $byAccount[(string) $li['account_code']][] = $li;
            }
            $lines  = [];
            $errors = [];
            foreach ($charges as $acct => $amt) {
                $cands = $byAccount[$acct] ?? [];
                if (!$cands) {
                    $errors[] = "{$acct}: " . number_format($amt, 2) . " needed — no approved FY {$fy} budget line has this account.";
                    continue;
                }
                usort($cands, fn ($a, $b) => (float) $b['available_amount'] <=> (float) $a['available_amount']);
                $li = $cands[0];
                if ((float) $li['available_amount'] + 0.005 < $amt) {
                    $errors[] = "{$acct}: " . number_format($amt, 2) . ' needed — the budget line with the most left has only ' . number_format((float) $li['available_amount'], 2) . ' available.';
                    continue;
                }
                // the same fields the RFA form keeps per line (budget-allocation-form.php, baaLineObject()), so it shows them on Edit
                $lines[] = [
                    'budget_line_item_id' => (string) $li['budget_line_item_id'],
                    'type_of_fund_id'     => $li['type_of_fund_id'] !== null ? (string) $li['type_of_fund_id'] : '',
                    'type_of_fund'        => (string) ($li['type_of_fund'] ?? ''),
                    'account_code'        => $acct,
                    'account_title'       => (string) ($li['account_title'] ?? ''),
                    'fiscal_yr'           => (string) $li['fiscal_yr'],
                    'proposed_amount'     => (string) ($li['proposed_amount'] ?? ''),
                    'suggested_amount'    => (string) ($li['suggested_amount'] ?? ''),
                    'available_amount'    => (string) ($li['available_amount'] ?? ''),
                    'requested_amount'    => number_format($amt, 2, '.', ''),
                    'allocated_amount'    => '',
                ];
            }
            if ($errors) {
                return ['success' => false, 'message' => "The {$label} payroll RFA can't be created — the FY {$fy} budget doesn't cover every account:", 'errors' => $errors];
            }

            $result = (new BudgetAllocationService())->create([
                'allocation_type' => 'RFA',
                'fiscal_year'     => $fy,
                'document_type'   => 'COE',
                'description'     => $p['payroll_type'] === self::COSW
                    ? "Payroll — {$label}: services of {$count} contract of service workers (" . number_format($req['gross'], 2) . ').'
                    : "Payroll — {$label}: salaries and other compensation of {$count} officers and employees (gross "
                    . number_format($req['gross'], 2) . ' + employer share ' . number_format($req['employer_share'], 2) . ').',
                'projects'        => [['is_direct_draw' => true, 'line_transaction' => $lines]],
            ], $userId);
            if (!($result['success'] ?? false)) {
                return ['success' => false, 'message' => $result['message'] ?? 'Failed to create the RFA.'];
            }
            $allocId = (int) $result['allocation_id'];
            App\Execute("UPDATE {$this->tPeriod} SET rfa_allocation_id = {$allocId}, updated_at = CURRENT_TIMESTAMP WHERE payroll_period_id = {$periodId}", 'DB');

            return ['success' => true, 'httpCode' => 201,
                'message' => "RFA {$result['request_referrence_no']} created for the {$label} payroll (" . number_format($req['total'], 2) . '). Review it and submit it for approval.',
                'data'    => ['allocation_id' => $allocId, 'request_referrence_no' => $result['request_referrence_no'] ?? null, 'total' => $req['total']]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::createRfa ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the payroll RFA.'];
        }
    }

    // ═══ Import ══════════════════════════════════════════════════════════════════════════

    /**
     * The checks that depend on the payroll month / year and on the rest of FIMS, added to parseUpload()'s blocking / warnings so
     * Preview shows now what would otherwise fail later at Create RFA, the DV or the remittances:
     *   blocking  the fiscal year is not set up (the RFA needs it);
     *   warnings  an expense account with no approved budget line of that year, or not enough left on it (Create RFA is refused
     *             until the budget covers it); a government share whose account has no Due to … (GOV_SHARE_PAYABLE — its JEV
     *             would credit Accounts Payable); the payroll deduction types not set up (the DV shows them as "Other"); an
     *             employee no. already on file under another name.
     */
    private function readinessChecks(array &$parsed, array $period): void
    {
        $y = (int) $period['year'];
        if (!(int) App\ExecuteScalar("SELECT COUNT(*) FROM fims.fiscal_year WHERE fiscal_yr = {$y}", 'DB')) {
            $parsed['blocking'][] = "Fiscal year {$y} is not set up in FIMS — the month's RFA can't be made. Ask an administrator to add it.";
        }

        // what the month's RFA will request per expense account: the employees' pay (by_account) + the government share
        $need = $parsed['by_account'] ?? [];
        $catById = [];
        foreach ($parsed['used_items'] ?? [] as $it) {
            $catById[(int) $it['payroll_item_id']] = $it['category'];
        }
        $govAccts = [];
        foreach ($parsed['employees'] as $e) {
            foreach ($e['lines'] as $id => $l) {
                if (($catById[$id] ?? '') === 'EMPLOYER_SHARE' && str_starts_with((string) $l['account_code'], '5-')) {
                    $need[$l['account_code']] = ($need[$l['account_code']] ?? 0) + $l['amount'];
                    $govAccts[$l['account_code']] = true;
                }
            }
        }
        $unmappedGov = array_values(array_filter(array_keys($govAccts), fn ($a) => self::govSharePayable((string) $a) === self::DV_AP_ACCOUNT));
        if ($unmappedGov) {
            $parsed['warnings'][] = 'Government share on ' . implode(', ', $unmappedGov) . ' has no Due to … account set (PayrollManagementService::GOV_SHARE_PAYABLE) — its JEV line would credit Accounts Payable.';
        }

        $need = array_filter($need, fn ($a) => $a >= 0.005);
        if ($need) {
            $approved = (new BudgetLineItemService())->fetchApproved('', '', '', (string) $y);
            $best = [];
            foreach (($approved['success'] ?? false) ? $approved['data'] : [] as $li) {
                $a = (string) $li['account_code'];
                $best[$a] = max($best[$a] ?? 0, (float) $li['available_amount']);
            }
            $short = [];
            ksort($need);
            foreach ($need as $acct => $amt) {
                if (!isset($best[$acct])) {
                    $short[] = "{$acct} (needs " . number_format($amt, 2) . ', no approved line)';
                } elseif ($best[$acct] + 0.005 < $amt) {
                    $short[] = "{$acct} (needs " . number_format($amt, 2) . ', only ' . number_format($best[$acct], 2) . ' available)';
                }
            }
            if ($short) {
                $parsed['warnings'][] = "The FY {$y} budget doesn't cover every account yet, so Create RFA will be refused until it does: " . implode('; ', $short) . '.';
            }
        }

        if (!(int) App\ExecuteScalar("SELECT COUNT(*) FROM fims.deduction_types WHERE is_active AND code LIKE 'PAYROLL\\_%'", 'DB')) {
            $parsed['warnings'][] = 'The payroll deduction types (GSIS, PhilHealth, Pag-IBIG, Withholding Tax) are not set up — the DV will show the deductions as "Other".';
        }

        $nos = array_map(fn ($e) => $this->str($e['employee_no']), $parsed['employees']);
        if ($nos) {
            $onFile = [];
            foreach (App\ExecuteRows("SELECT employee_no, last_name, first_name FROM {$this->tEmp} WHERE employee_no IN (" . implode(', ', $nos) . ')', 'DB') ?: [] as $o) {
                $onFile[$o['employee_no']] = $o;
            }
            $diff = [];
            foreach ($parsed['employees'] as $e) {
                $o = $onFile[$e['employee_no']] ?? null;
                if ($o && (strcasecmp(trim($o['last_name']), $e['last_name']) !== 0 || strcasecmp(trim((string) $o['first_name']), $e['first_name']) !== 0)) {
                    $diff[] = "{$e['employee_no']} (file: {$e['last_name']}, {$e['first_name']} — on file: {$o['last_name']}, {$o['first_name']})";
                }
            }
            if ($diff) {
                $parsed['warnings'][] = 'These employee nos. are already on file under another name — check they are the right person: '
                    . implode('; ', array_slice($diff, 0, 10)) . (count($diff) > 10 ? ' …' : '') . '.';
            }
        }
    }

    /** Parse the uploaded file and return its totals and what blocks / needs checking — nothing is saved. */
    public function preview($file, array $data): array
    {
        try {
            $period = $this->period($data);
            if (isset($period['error'])) {
                return ['success' => false, 'message' => $period['error']];
            }
            $parsed = $this->parseUpload($file, $period['type']);
            if (!$parsed['success']) {
                return $parsed;
            }
            $this->readinessChecks($parsed, $period);
            $existing = $this->periodState($period);

            return ['success' => true, 'data' => $this->summaryOf($parsed, $period) + ['existing' => $existing]];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::preview ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to read the payroll file.'];
        }
    }

    /**
     * Import the file for a payroll month. A month that already has records is refused unless `replace` = 1, and can
     * never be replaced while a DV uses it (cancel or delete that DV first) or while the period is LOCKED / CLOSED.
     */
    public function import($file, array $data, int $userId): array
    {
        try {
            $period = $this->period($data);
            if (isset($period['error'])) {
                return ['success' => false, 'message' => $period['error']];
            }
            $parsed = $this->parseUpload($file, $period['type']);
            if (!$parsed['success']) {
                return $parsed;
            }
            $this->readinessChecks($parsed, $period);
            if ($parsed['blocking']) {
                return ['success' => false, 'message' => 'The payroll file cannot be imported yet.', 'errors' => $parsed['blocking'], 'fix_items' => $parsed['fix_items'] ?? []];
            }
            $label    = $period['label'];
            $existing = $this->periodState($period);
            if ($existing) {
                if ($existing['blocked']) {
                    return ['success' => false, 'httpCode' => 409, 'message' => $existing['blocked']];
                }
                if ($existing['record_count'] > 0 && (empty($data['replace']) || (string) $data['replace'] === '0')) {
                    return ['success' => false, 'httpCode' => 409, 'code' => 'EXISTS', 'message' => "A payroll for {$label} was already imported. Import again to replace it."];
                }
            }

            $uid = $this->userIdOrNull($userId);
            $u   = $uid === null ? 'NULL' : (string) $uid;
            App\Execute('BEGIN', 'DB');
            try {
                if ($existing) {
                    $periodId = (int) $existing['payroll_period_id'];
                    // payroll_record_items go with their record (ON DELETE CASCADE)
                    App\Execute("DELETE FROM {$this->tRecord} WHERE payroll_period_id = {$periodId}", 'DB');
                    App\Execute("UPDATE {$this->tPeriod} SET prepared_by = {$u}, prepared_at = CURRENT_TIMESTAMP, updated_by = {$u}, updated_at = CURRENT_TIMESTAMP
                                  WHERE payroll_period_id = {$periodId}", 'DB');
                } else {
                    $start = sprintf('%04d-%02d-01', $period['year'], $period['month']);
                    $end   = date('Y-m-t', strtotime($start));
                    if (($period['cutoff'] ?? 0) == 1) {        // 1st cutoff: the 1st–15th
                        $end = sprintf('%04d-%02d-15', $period['year'], $period['month']);
                    } elseif (($period['cutoff'] ?? 0) == 2) {  // 2nd cutoff: the 16th–end of the month
                        $start = sprintf('%04d-%02d-16', $period['year'], $period['month']);
                    }
                    $periodId = (int) App\ExecuteScalar(
                        "INSERT INTO {$this->tPeriod} (fiscal_yr, payroll_month, payroll_type, special_name, cutoff, period_name, period_start_date, period_end_date, status, prepared_by, prepared_at, created_by)
                         VALUES ({$period['year']}, {$period['month']}, " . $this->str($period['type']) . ', ' . $this->strOrNull($period['special_name']) . ', '
                            . ($period['cutoff'] ? (int) $period['cutoff'] : 'NULL') . ', ' . $this->str($label) . ", '{$start}', '{$end}', 'OPEN', {$u}, CURRENT_TIMESTAMP, {$u})
                         RETURNING payroll_period_id",
                        'DB'
                    );
                }

                $empIds = $this->upsertEmployees($parsed['employees'], $u);

                foreach (array_chunk($parsed['employees'], 200) as $chunk) {
                    $values = array_map(function ($e) use ($periodId, $empIds, $u) {
                        $t = $e['totals'];

                        return "({$periodId}, {$empIds[$e['employee_no']]}, "
                            . $this->num($t['EARNING']) . ', ' . $this->num($t['DEDUCTION']) . ', ' . $this->num($t['REFUND']) . ', ' . $this->num($t['EMPLOYER_SHARE'])
                            . ", 'DRAFT', {$u}, CURRENT_TIMESTAMP, {$u})";
                    }, $chunk);
                    $ids = App\ExecuteRows(
                        "INSERT INTO {$this->tRecord} (payroll_period_id, employee_id, total_earnings, total_deductions, total_refunds, total_employer_share, status, prepared_by, prepared_at, created_by)
                         VALUES " . implode(', ', $values) . ' RETURNING payroll_record_id, employee_id',
                        'DB'
                    ) ?: [];
                    $recByEmp = array_column($ids, 'payroll_record_id', 'employee_id');

                    $lines = [];
                    foreach ($chunk as $e) {
                        $recId = (int) $recByEmp[$empIds[$e['employee_no']]];
                        foreach ($e['lines'] as $itemId => $l) {
                            $lines[] = "({$recId}, {$itemId}, " . $this->num($l['amount']) . ', ' . $this->strOrNull($l['account_code']) . ", {$u})";
                        }
                    }
                    foreach (array_chunk($lines, 1000) as $lc) {
                        App\Execute("INSERT INTO {$this->tLine} (payroll_record_id, payroll_item_id, amount, account_code, created_by) VALUES " . implode(', ', $lc), 'DB');
                    }
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            return ['success' => true, 'httpCode' => 201, 'message' => "{$label} payroll imported: " . count($parsed['employees']) . ' employees.',
                'data' => ['payroll_period_id' => $periodId] + $this->summaryOf($parsed, $period)];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::import ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to import the payroll.'];
        }
    }

    /** Remove a month's imported records (the period row stays) — only while no DV uses them and the period is OPEN. */
    public function delete(int|string $periodId, int $userId): array
    {
        try {
            $p = App\ExecuteRow("SELECT fiscal_yr, payroll_month, payroll_type, special_name, cutoff FROM {$this->tPeriod} WHERE payroll_period_id = " . (int) $periodId, 'DB');
            if (!$p) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'Payroll month not found.'];
            }
            $state = $this->periodState(['month' => (int) $p['payroll_month'], 'year' => (int) $p['fiscal_yr'], 'type' => (string) $p['payroll_type'], 'special_name' => $p['special_name'],
                'cutoff' => $p['cutoff'], 'label' => self::periodLabel($p)]);
            if (!$state || $state['record_count'] === 0) {
                return ['success' => false, 'httpCode' => 404, 'message' => 'This month has no imported payroll.'];
            }
            if ($state['blocked']) {
                return ['success' => false, 'httpCode' => 409, 'message' => $state['blocked']];
            }
            $uid = $this->userIdOrNull($userId);
            $u   = $uid === null ? 'NULL' : (string) $uid;
            App\Execute('BEGIN', 'DB');
            try {
                App\Execute("DELETE FROM {$this->tRecord} WHERE payroll_period_id = " . (int) $periodId, 'DB');
                App\Execute("UPDATE {$this->tPeriod} SET prepared_by = NULL, prepared_at = NULL, updated_by = {$u}, updated_at = CURRENT_TIMESTAMP WHERE payroll_period_id = " . (int) $periodId, 'DB');
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            return ['success' => true, 'message' => 'Imported payroll deleted.'];
        } catch (\Throwable $e) {
            App\LogError('PayrollManagementService::delete ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to delete the imported payroll.'];
        }
    }

    // ═══ File parsing ══════════════════════════════════════════════════════════════════════

    /**
     * The uploaded template → employees with their amounts per payroll item:
     * ['success', 'file_name', 'employees', 'totals', 'blocking' (errors that stop the import), 'warnings', 'skipped_columns'].
     */
    private function parseUpload($file, string $type = self::REGULAR): array
    {
        if (!$file || !method_exists($file, 'getError') || $file->getError() !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Choose the payroll Excel file (.xlsx) to import.'];
        }
        $name = (string) $file->getClientFilename();
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xlsx') {
            return ['success' => false, 'message' => 'The payroll file must be an Excel .xlsx file (the FIMS MONTHLY PAYROLL template).'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'payroll');
        $file->moveTo($tmp);
        try {
            $rows = $this->readXlsx($tmp);
        } finally {
            @unlink($tmp);
        }
        if ($rows === null) {
            return ['success' => false, 'message' => 'The file could not be opened as an Excel workbook.'];
        }

        // header row: the first of rows 1-5 that holds the employee number column (either template's)
        $cosw      = $type === self::COSW;
        $headerRow = null;
        foreach ($rows as $r => $cells) {
            if ($r > 5) {
                break;
            }
            if (array_intersect(self::ID_COLS['empno'], array_map(fn ($v) => strtoupper(trim((string) $v)), $cells))) {
                $headerRow = $r;
                break;
            }
        }
        if ($headerRow === null) {
            return ['success' => false, 'message' => $cosw ? 'This is not the CoSW payroll template: no "ID NO." column in its first rows.'
                : 'This is not the FIMS MONTHLY PAYROLL template: no "1INCOME.EMPNO" column in its first rows.'];
        }
        $headers = array_map(fn ($v) => trim((string) $v), $rows[$headerRow]);
        $codes   = array_map(fn ($v) => trim((string) $v), $rows[$headerRow + 1] ?? []);
        // the account-code row under the headers is optional; when present it is skipped as data
        $hasCodeRow = (bool) array_filter($codes, fn ($c) => preg_match('/^\d-\d{2}-\d{2}/', $c));
        $byHeader = [];
        foreach ($headers as $c => $h) {
            $byHeader[strtoupper($h)] ??= $c;
        }
        $col = [];   // identity column => index: empno, lname, fname, mi, dept, tin (ID_COLS — the Regular or the CoSW template's header)
        foreach (self::ID_COLS as $key => $aliases) {
            foreach ($aliases as $a) {
                if (isset($byHeader[$a])) {
                    $col[$key] = $byHeader[$a];
                    break;
                }
            }
        }
        // the layout must be the payroll type's: the CoSW template (ID NO., LAST NAME …) for a CoSW payroll, the FIMS MONTHLY
        // PAYROLL template (1INCOME.*) for the Regular / Special ones
        $isCoswFile = isset($col['empno']) && !str_starts_with(strtoupper($headers[$col['empno']]), '1INCOME.');
        if ($cosw !== $isCoswFile) {
            return ['success' => false, 'message' => $cosw
                ? 'This is the FIMS MONTHLY PAYROLL template — a CoSW payroll is imported from the CoSW payroll template (ID NO., LAST NAME, SALARY, EWT …).'
                : 'This is the CoSW payroll template — choose Payroll Type "CoSW Payroll" to import it.'];
        }
        foreach (['empno' => 'employee no.', 'lname' => 'last name', 'fname' => 'first name'] as $req => $what) {
            if (!isset($col[$req])) {
                return ['success' => false, 'message' => "The template is missing the {$what} column."];
            }
        }
        $idCols = array_flip(array_values($col));

        // match every amount column to a Payroll Setup item
        $items = [];
        foreach (App\ExecuteRows("SELECT payroll_item_id, item_code, item_name, category, account_code, status, atc_code FROM {$this->tItem}", 'DB') ?: [] as $it) {
            $items[$this->itemKey($it['item_code'])] = $it;
        }
        // CoSW: each tax column's rate (fims.atc_codes) — to check the tax HR typed against the worker's pay (see after the rows)
        $atcRates = $cosw ? array_column(App\ExecuteRows('SELECT atc_code, tax_rate FROM fims.atc_codes WHERE tax_rate > 0', 'DB') ?: [], 'tax_rate', 'atc_code') : [];
        $taxChecks = [];   // CoSW: "Row r (no. name): EWT 5% is … but 5% of the pay … is …"
        $bigAmounts = [];
        $unmappedSum = []; // col index => {total, rows} — a column not in Payroll Setup that has amounts (shown as a reminder, not an error)  // single amounts over ₱1,000,000 (likely a typo)
        $amountCols = [];   // col index => item row
        $unmapped   = [];   // col index => ['column', 'code']
        $inactive   = [];
        $inactiveCols = []; // col index => item row (an INACTIVE item: its amounts would be left out)
        foreach ($headers as $c => $h) {
            $u = strtoupper($h);
            if ($h === '' || isset($idCols[$c]) || preg_match('/^EXPR\d*$/i', $h) || str_starts_with($u, '1INCOME.') || str_starts_with($u, '2INCOME.')) {
                continue;
            }
            $item = $items[$this->itemKey($h)] ?? null;
            if (!$item) {
                $unmapped[$c] = ['column' => $this->itemKey($h), 'code' => $hasCodeRow ? ($codes[$c] ?? '') : '', 'header' => $h, 'letter' => self::colLetter((int) $c)];
            } elseif ($item['status'] !== 'ACTIVE') {
                $inactive[] = $item['item_code'];
                $inactiveCols[$c] = $item;
            } else {
                $amountCols[$c] = $item;
            }
        }
        $usedItems    = [];   // item_code => item row: active items with amounts in this file
        $inactiveUsed = [];   // item_code => true: INACTIVE items with amounts in this file
        // the same payroll item twice in the header row: both columns would be added together (counted twice)
        $dupCols = [];
        foreach (array_count_values(array_map(fn ($it) => $it['item_code'], $amountCols + $inactiveCols)) as $code => $n) {
            if ($n > 1) {
                $dupCols[] = $code;
            }
        }
        $negCells = [];       // "Row r, ITEM: -500.00" — an amount below zero (refunds / reductions have their own columns)
        $manyDecimals = [];   // item codes with amounts of more than 2 decimals (stored rounded to the centavo)
        $byAccount = [];      // expense account (5-…) => net amount, signed as dvData() / the RFA count it

        $employees = [];
        $errors = [];
        $warnings = [];
        $seen = [];
        $unmappedUsed = [];
        $tot = ['EARNING' => 0.0, 'DEDUCTION' => 0.0, 'REFUND' => 0.0, 'EMPLOYER_SHARE' => 0.0];
        $first = $headerRow + ($hasCodeRow ? 2 : 1);
        foreach ($rows as $r => $cells) {
            if ($r < $first) {
                continue;
            }
            $empNo = trim((string) ($cells[$col['empno']] ?? ''));
            $last  = trim((string) ($cells[$col['lname']] ?? ''));
            if ($empNo === '' || $last === '') {
                continue; // blank, subtotal or note rows
            }
            if (isset($seen[$empNo])) {
                $errors[] = "Employee no. {$empNo} appears more than once (rows {$seen[$empNo]} and {$r}) — one row per employee.";
                continue;
            }
            $seen[$empNo] = $r;
            $emp = ['row_no' => $r, 'employee_no' => $empNo, 'last_name' => $last,
                'first_name'  => trim((string) ($cells[$col['fname']] ?? '')),
                'middle_name' => isset($col['mi']) ? trim((string) ($cells[$col['mi']] ?? '')) : '',
                'department'  => isset($col['dept']) ? trim((string) ($cells[$col['dept']] ?? '')) : '',
                'tin'         => isset($col['tin']) ? trim((string) ($cells[$col['tin']] ?? '')) : '',
                'employment_status' => $cosw ? 'COS' : null,
                'totals' => ['EARNING' => 0.0, 'DEDUCTION' => 0.0, 'REFUND' => 0.0, 'EMPLOYER_SHARE' => 0.0], 'lines' => []];

            foreach ($unmapped as $c => $um) {
                $num = $this->toNumber($cells[$c] ?? '');
                if ($num !== null && abs($num) >= 0.005) {
                    $unmappedUsed[$c] = $um;
                    $unmappedSum[$c] = ($unmappedSum[$c] ?? ['total' => 0.0, 'rows' => 0]);
                    $unmappedSum[$c]['total'] += $num;
                    $unmappedSum[$c]['rows']++;
                }
            }
            foreach ($inactiveCols as $c => $item) {
                $num = $this->toNumber($cells[$c] ?? '');
                if ($num !== null && abs($num) >= 0.005) {
                    $inactiveUsed[$item['item_code']] = true;
                }
            }
            foreach ($amountCols as $c => $item) {
                $v = $cells[$c] ?? '';
                if ($v === '' || $v === null) {
                    continue;
                }
                $num = $this->toNumber($v);
                if ($num === null) {
                    if (count($errors) < 30) {
                        $errors[] = "Row {$r}, column {$item['item_code']}: \"{$v}\" is not a number.";
                    }
                    continue;
                }
                if (abs($num) < 0.005) {
                    continue;
                }
                if ($num < 0) {
                    $negCells[] = "Row {$r}, {$item['item_code']}: " . number_format($num, 2);
                    continue;
                }
                if (abs($num * 100 - round($num * 100)) > 0.0001) {
                    $manyDecimals[$item['item_code']] = true;
                }
                $acct = (string) ($item['account_code'] ?? '');
                if (str_starts_with($acct, '5-') && $item['category'] !== 'EMPLOYER_SHARE') {
                    $byAccount[$acct] = ($byAccount[$acct] ?? 0) + ($item['category'] === 'DEDUCTION' ? -$num : $num);
                }
                $id = (int) $item['payroll_item_id'];
                $usedItems[$item['item_code']] = $item;
                $emp['lines'][$id] ??= ['amount' => 0.0, 'account_code' => $item['account_code']];
                $emp['lines'][$id]['amount'] = round($emp['lines'][$id]['amount'] + $num, 2);
                $emp['totals'][$item['category']] += $num;
            }
            foreach ($emp['totals'] as $k => $v) {
                $emp['totals'][$k] = round($v, 2);
                $tot[$k] += $emp['totals'][$k];
            }
            // the employee directory's column sizes (fims.payroll_employees): longer text would make the import itself fail
            foreach (['employee_no' => [$empNo, 50, 'employee no.'], 'tin' => [$emp['tin'], 20, 'TIN'], 'last_name' => [$last, 100, 'last name'],
                      'first_name' => [$emp['first_name'], 100, 'first name'], 'middle_name' => [$emp['middle_name'], 100, 'middle name'],
                      'department' => [$emp['department'], 150, 'department']] as [$val, $max, $what]) {
                if (mb_strlen((string) $val) > $max && count($errors) < 30) {
                    $errors[] = "Row {$r} ({$empNo}): the {$what} is " . mb_strlen((string) $val) . " characters — at most {$max}.";
                }
            }
            // a single amount this large is almost surely a typo (an extra zero, a TIN in the wrong column …) — reported, not blocked
            foreach ($emp['lines'] as $ln) {
                if ($ln['amount'] > 1_000_000 && count($bigAmounts) < 10) {
                    $bigAmounts[] = "Row {$r} ({$empNo} {$last}): " . number_format($ln['amount'], 2);
                }
            }
            // CoSW: a tax column (an item with an ATC code, not a back-pay "BP …" one) should be its rate of the worker's pay — the 5-… lines
            // (salary and refunds, less undertime / overpayment), the same base the Remittance List and the 2307 use. A typo is reported, not blocked.
            if ($cosw && $atcRates) {
                $pay = 0.0;
                foreach ($amountCols as $item) {
                    $ln = $emp['lines'][(int) $item['payroll_item_id']] ?? null;
                    if ($ln && str_starts_with((string) $item['account_code'], '5-')) {
                        $pay += $item['category'] === 'DEDUCTION' ? -$ln['amount'] : $ln['amount'];
                    }
                }
                foreach ($amountCols as $item) {
                    $ln = $emp['lines'][(int) $item['payroll_item_id']] ?? null;
                    $rate = (float) ($atcRates[$item['atc_code'] ?? ''] ?? 0);
                    if (!$ln || $rate <= 0 || $item['category'] !== 'DEDUCTION' || stripos((string) $item['item_code'], 'BP ') === 0 || $pay <= 0) {
                        continue;
                    }
                    $expected = round($pay * $rate / 100, 2);
                    if (abs($ln['amount'] - $expected) > 1.0 && count($taxChecks) < 20) {   // ₱1 for rounding
                        $taxChecks[] = "Row {$r} ({$empNo} {$last}): {$item['item_code']} is " . number_format($ln['amount'], 2) . ', but '
                            . rtrim(rtrim(number_format($rate, 2), '0'), '.') . '% of the pay (' . number_format($pay, 2) . ') is ' . number_format($expected, 2) . ' — check the amount.';
                    }
                }
            }
            $net = $emp['totals']['EARNING'] + $emp['totals']['REFUND'] - $emp['totals']['DEDUCTION'];
            if ($emp['totals']['EARNING'] <= 0) {
                $warnings[] = "Row {$r} ({$empNo} {$last}): no earnings.";
            } elseif ($net < 0) {
                $warnings[] = "Row {$r} ({$empNo} {$last}): deductions exceed pay (net " . number_format($net, 2) . ').';
            }
            $employees[] = $emp;
        }
        if (!$employees && !$errors) {
            return ['success' => false, 'message' => 'The payroll file has no employee rows (each needs an employee no. and a last name).'];
        }
        foreach ($tot as $k => $v) {
            $tot[$k] = round($v, 2);
        }

        $blocking = $errors;
        // Columns HR added (or renamed) that are not in Payroll Setup yet: their amounts are not counted, so the totals below are short and
        // would report "no amounts" / "deductions larger than pay" / "account below zero" / "no earnings" only BECAUSE of them — those
        // follow-on messages are left out until the columns are set up (the page shows the columns as a reminder, not an error).
        $newCols = (bool) $unmappedUsed;
        if ($newCols) {
            $warnings = array_values(array_filter($warnings, fn ($w) => !preg_match('/: no earnings\.$|: deductions exceed pay /', $w)));
        }
        if (!$newCols && $employees && round($tot['EARNING'] + $tot['REFUND'], 2) <= 0) {
            $blocking[] = 'The file has employees but no amounts — every earning column is empty. Check that the right file was chosen.';
        }
        foreach ($taxChecks as $t) {
            $warnings[] = $t;
        }
        if ($bigAmounts) {
            $warnings[] = 'Unusually large amounts (over ₱1,000,000 in one column) — check them: ' . implode('; ', $bigAmounts) . '.';
        }
        if ($dupCols) {
            $blocking[] = 'These columns appear more than once in the header row — keep one of each (their amounts would be counted twice): ' . implode(', ', $dupCols) . '.';
        }
        if ($negCells) {
            $blocking[] = 'Amounts must not be negative (use the refund / reduction columns instead): '
                . implode('; ', array_slice($negCells, 0, 15)) . (count($negCells) > 15 ? ' … and ' . (count($negCells) - 15) . ' more.' : '.');
        }
        // the month's RFA requests each expense account's total: one that comes out negative (leave without pay / reductions
        // larger than the earnings on it) can't be requested
        $negAccounts = array_keys(array_filter($byAccount, fn ($a) => $a < -0.004));
        if ($negAccounts && !$newCols) {
            $blocking[] = 'These expense accounts total below zero (deductions such as leave without pay are larger than the earnings on them), so the '
                . 'month\'s RFA can\'t be made: ' . implode(', ', array_map(fn ($a) => $a . ' (' . number_format($byAccount[$a], 2) . ')', $negAccounts)) . '.';
        }
        if (!$newCols && $employees && round($tot['EARNING'] + $tot['REFUND'] - $tot['DEDUCTION'], 2) < 0) {
            $blocking[] = 'Total deductions (' . number_format($tot['DEDUCTION'], 2) . ') are larger than total pay ('
                . number_format($tot['EARNING'] + $tot['REFUND'], 2) . ') — the payroll DV can\'t be made.';
        }
        if ($manyDecimals) {
            $warnings[] = 'Amounts with more than 2 decimals are rounded to the centavo: ' . implode(', ', array_keys($manyDecimals)) . '.';
        }
        // the reminder's list: each new column, its total and how many rows have an amount (the page shows it in a friendly notice)
        $newColumns = [];
        if ($unmappedUsed) {
            // the template's columns this file does NOT have — a renamed column usually shows up as one of them gone + a new one
            $present = array_flip(array_map(fn ($h) => $this->itemKey((string) $h), $headers));
            $expected = $cosw ? self::COSW_COLUMNS : array_column($this->formColumns(), 'column');
            $missing = array_values(array_filter(array_unique($expected), fn ($k) => !isset($present[$this->itemKey($k)])));
            $mainPay = $cosw ? 'SALARY' : 'BASIC_SALARY';
        }
        $claimed = [];   // a missing template column is suggested for ONE new column only
        foreach ($unmappedUsed as $c => $u) {
            $guess = self::renamedFrom($u['header'], array_values(array_diff($missing, $claimed)));
            if ($guess) {
                $claimed[] = $guess['code'];
            }
            $newColumns[] = ['column' => $u['column'], 'header' => $u['header'], 'letter' => $u['letter'], 'code' => $u['code'],
                'total' => round($unmappedSum[$c]['total'] ?? 0, 2), 'rows' => $unmappedSum[$c]['rows'] ?? 0, 'renamed_from' => $guess];
        }
        // the main pay column missing and no look-alike took it: it is most likely the new column holding the most money ("SALARY" → "BASIC PAY")
        if ($newColumns && !empty($mainPay) && in_array($mainPay, $missing, true) && !in_array($mainPay, $claimed, true)) {
            $top = null;
            foreach ($newColumns as $i => $n) {
                if ($n['renamed_from'] === null && ($top === null || $n['total'] > $newColumns[$top]['total'])) {
                    $top = $i;
                }
            }
            if ($top !== null) {
                $newColumns[$top]['renamed_from'] = ['code' => $mainPay, 'why' => 'main_pay_missing'];
            }
        }
        if ($unmappedUsed) {   // still holds the import (amounts would be left out) — worded as a reminder for the API / import response
            $blocking[] = 'New column' . (count($newColumns) > 1 ? 's' : '') . ' not in Payroll Setup yet: '
                . implode(', ', array_map(fn ($n) => $n['column'] . ' (' . number_format($n['total'], 2) . " in {$n['rows']} row" . ($n['rows'] === 1 ? '' : 's') . ')', $newColumns))
                . ' — add ' . (count($newColumns) > 1 ? 'each' : 'it') . ' in Payroll Setup (item code = the column name) so its amounts are imported, then preview again.';
        }
        // A column HR filled in must post to a usable account, or the month's RFA / DV can't be made from it: tell them which
        // item to fix in Payroll Setup now, at import, instead of at Create RFA. Columns left empty are not checked.
        if ($inactiveUsed) {
            $blocking[] = 'These columns have amounts but their Payroll Setup item is INACTIVE (the amounts would be left out). In Payroll Setup, '
                . 'set the item back to ACTIVE, then import again: ' . implode(', ', array_keys($inactiveUsed)) . '.';
        }
        [$noAccountMsg, $noAccountCodes] = $this->unusableAccounts($usedItems);
        if ($noAccountMsg) {
            $blocking[] = $noAccountMsg;
        }
        // the Payroll Setup items this file needs fixed (the page links straight to them: PayrollSetupPage?items=…)
        $fixItems = array_values(array_unique(array_merge(array_keys($inactiveUsed), $noAccountCodes)));
        // template columns that are not set up and carry no amounts in this file are simply ignored (not reported)
        return ['success' => true, 'file_name' => $name, 'employees' => $employees, 'totals' => $tot,
            'blocking' => array_slice($blocking, 0, 40), 'warnings' => array_slice($warnings, 0, 50), 'skipped_columns' => array_values(array_unique($inactive)),
            'fix_items' => $fixItems, 'used_items' => $usedItems, 'by_account' => $byAccount, 'new_columns' => $newColumns];
    }

    /**
     * The items HR filled in ($used: item_code => item row) whose account can't be posted to — no account, an account that is
     * not in the Chart of Accounts, one that is Inactive (e.g. switched off by "04 - seed_data/22", not in NHA's books) or one
     * that does not allow posting. Returns [message naming the items and what to do in Payroll Setup, their item codes],
     * or [null, []] when all are fine.
     */
    private function unusableAccounts(array $used): array
    {
        if (!$used) {
            return [null, []];
        }
        $codes = array_values(array_unique(array_filter(array_map(fn ($i) => (string) ($i['account_code'] ?? ''), $used))));
        $coa   = [];
        if ($codes) {
            foreach (App\ExecuteRows(
                'SELECT account_code, account_title, status, posting_allowed FROM fims.chart_of_accounts WHERE account_code IN ('
                . implode(', ', array_map(fn ($c) => $this->str($c), $codes)) . ')',
                'DB'
            ) ?: [] as $a) {
                $coa[$a['account_code']] = $a;
            }
        }
        // an account that is no longer usable (not in the Chart of Accounts, Inactive, no posting) counts as no account at all —
        // the same rule as Payroll Setup's "No account" (PayrollSetupService::NO_ACCOUNT_SQL)
        $none      = [];
        $itemCodes = [];
        foreach ($used as $code => $it) {
            $acct = (string) ($it['account_code'] ?? '');
            $a    = $coa[$acct] ?? null;
            if ($acct === '') {
                $none[]      = $code;
                $itemCodes[] = $code;
            } elseif (!$a || ($a['status'] ?? '') !== 'Active' || !in_array(strtolower((string) $a['posting_allowed']), ['t', 'true', '1'], true)) {
                $none[]      = "{$code} (was {$acct}, no longer in the Chart of Accounts)";
                $itemCodes[] = $code;
            }
        }

        return $none ? ['These columns have amounts but no account is assigned to them in Payroll Setup: ' . implode(', ', $none)
            . '. In Payroll Setup, edit each item and assign its account, then import again.', $itemCodes] : [null, []];
    }

    /** Minimal .xlsx reader: the "MONTHLY PAYROLL" sheet (else the first) as [rowNo => [colIndex => value]]; null if not a workbook. */
    private function readXlsx(string $path): ?array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        try {
            $wb   = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
            $rels = @simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
            if (!$wb || !$rels) {
                return null;
            }
            $targets = [];
            foreach ($rels->Relationship as $rel) {
                $targets[(string) $rel['Id']] = (string) $rel['Target'];
            }
            $sheetPath = null;
            foreach ($wb->sheets->sheet as $s) {
                $rid    = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = $targets[$rid] ?? null;
                if ($target === null) {
                    continue;
                }
                $target = ltrim(str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target, '/');
                $sheetPath ??= $target;
                if (strtoupper(trim((string) $s['name'])) === self::SHEET_NAME) {
                    $sheetPath = $target;
                    break;
                }
            }
            $shared = [];
            if (($ss = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (simplexml_load_string($ss)->si as $si) {
                    $t = '';
                    if (isset($si->t)) {
                        $t = (string) $si->t;
                    } else {
                        foreach ($si->r as $run) {
                            $t .= (string) $run->t;
                        }
                    }
                    $shared[] = $t;
                }
            }
            $xml = $sheetPath ? $zip->getFromName($sheetPath) : false;
            if ($xml === false) {
                return null;
            }
            $sheet = simplexml_load_string($xml);
            $out = [];
            foreach ($sheet->sheetData->row as $row) {
                $r = (int) $row['r'];
                foreach ($row->c as $c) {
                    $idx = $this->colIndex(preg_replace('/\d+/', '', (string) $c['r']));
                    $t   = (string) $c['t'];
                    if ($t === 's') {
                        $v = $shared[(int) $c->v] ?? '';
                    } elseif ($t === 'inlineStr') {
                        $v = (string) $c->is->t;
                    } else {
                        $v = (string) $c->v;
                    }
                    $out[$r][$idx] = $v;
                }
            }

            return $out;
        } finally {
            $zip->close();
        }
    }

    // ═══ Helpers ═══════════════════════════════════════════════════════════════════════════

    /** Adds the employees not in the directory yet; returns employee_no => employee_id for every employee of the file. */
    private function upsertEmployees(array $employees, string $u): array
    {
        $ids = [];
        foreach (array_chunk($employees, 200) as $chunk) {
            $values = array_map(fn ($e) => '(' . $this->str($e['employee_no']) . ', ' . $this->str($e['first_name']) . ', ' . $this->str($e['last_name'])
                . ', ' . $this->strOrNull($e['middle_name']) . ', ' . $this->strOrNull($e['department']) . ', ' . $this->strOrNull($e['tin'] ?? '')
                . ', ' . $this->strOrNull($e['employment_status'] ?? '') . ", {$u})", $chunk);
            // existing employees are left unchanged (the update only makes RETURNING give their id) — except a TIN the directory
            // lacks, taken from the file (the CoSW template has one: the BIR 2307 payee's)
            $rows = App\ExecuteRows(
                "INSERT INTO {$this->tEmp} (employee_no, first_name, last_name, middle_name, department, tin, employment_status, created_by)
                 VALUES " . implode(', ', $values) . "
                 ON CONFLICT (employee_no) DO UPDATE SET tin = COALESCE(NULLIF({$this->tEmp}.tin, ''), EXCLUDED.tin)
                 RETURNING employee_id, employee_no",
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $ids[$r['employee_no']] = (int) $r['employee_id'];
            }
        }

        return $ids;
    }

    /**
     * The period of $period (period(): month, year, type, label) with its record count and why it cannot be (re)imported / deleted
     * now; null when there is no period.
     */
    private function periodState(array $period): ?array
    {
        $month = (int) $period['month'];
        $year  = (int) $period['year'];
        $p = App\ExecuteRow("SELECT payroll_period_id, status FROM {$this->tPeriod}
                              WHERE fiscal_yr = {$year} AND payroll_month = {$month} AND payroll_type = " . $this->str($period['type']) . "
                                AND UPPER(COALESCE(special_name, '')) = UPPER(" . $this->str((string) ($period['special_name'] ?? '')) . ')
                                AND COALESCE(cutoff, 0) = ' . (int) ($period['cutoff'] ?? 0), 'DB');
        if (!$p) {
            return null;
        }
        $id    = (int) $p['payroll_period_id'];
        $count = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tRecord} WHERE payroll_period_id = {$id}", 'DB');
        $dvs   = App\ExecuteScalar(
            "SELECT STRING_AGG(DISTINCT dv.dv_no, ', ') FROM {$this->tRecord} r
               JOIN {$this->tDv} dv ON dv.dv_id = r.disbursement_voucher_id
               LEFT JOIN {$this->tSt} st ON st.id = dv.status_id
              WHERE r.payroll_period_id = {$id} AND COALESCE(st.name, '') <> 'CANCELLED'",
            'DB'
        );
        $label   = $period['label'];
        $blocked = null;
        if (in_array(strtoupper((string) $p['status']), ['LOCKED', 'CLOSED'], true)) {
            $blocked = "The {$label} payroll period is {$p['status']}.";
        } elseif ($dvs) {
            $blocked = "The {$label} payroll is used by Disbursement Voucher {$dvs}. Cancel or delete that DV first.";
        } elseif ($rem = (new DeductionRemittanceService())->liveRemittanceAgencies($id)) {
            $blocked = "The {$label} deductions already have remittance DVs (" . implode(', ', $rem) . ') in Deductions & Remittances — cancel or delete them first.';
        } elseif ($rfa = $this->rfaFor($id)) {
            // the RFA's amounts are this import's: replacing / deleting the import would leave it requesting the wrong figures
            $blocked = "The {$label} payroll has its RFA (" . ($rfa['allocation_number'] ?: $rfa['request_referrence_no']) . ", {$rfa['status']}) made from this import. Delete that RFA first.";
        }

        return ['payroll_period_id' => $id, 'record_count' => $count, 'blocked' => $blocked];
    }

    private function summaryOf(array $parsed, array $period): array
    {
        $t = $parsed['totals'];

        return [
            'payroll_month' => $period['month'], 'payroll_year' => $period['year'], 'payroll_type' => $period['type'], 'special_name' => $period['special_name'],
            'cutoff' => $period['cutoff'] ?? null, 'label' => $period['label'],
            'file_name' => $parsed['file_name'], 'employee_count' => count($parsed['employees']),
            'total_gross' => $t['EARNING'], 'total_deductions' => $t['DEDUCTION'], 'total_refunds' => $t['REFUND'],
            'total_net' => round($t['EARNING'] + $t['REFUND'] - $t['DEDUCTION'], 2), 'total_employer_share' => $t['EMPLOYER_SHARE'],
            'blocking' => $parsed['blocking'], 'warnings' => $parsed['warnings'], 'skipped_columns' => $parsed['skipped_columns'],
            'fix_items' => $parsed['fix_items'] ?? [], 'new_columns' => $parsed['new_columns'] ?? [],
        ];
    }

    private function period(array $data): array
    {
        $m = (int) ($data['payroll_month'] ?? 0);
        $y = (int) ($data['payroll_year'] ?? 0);
        if ($m < 1 || $m > 12) {
            return ['error' => 'Choose the payroll month.'];
        }
        if ($y < 2000 || $y > 2100) {
            return ['error' => 'Choose the payroll year.'];
        }
        $t = strtoupper(trim((string) ($data['payroll_type'] ?? '')));
        $t = $t === '' ? self::REGULAR : $t;   // an older client sends no type: the Regular payroll
        if (!isset(self::TYPES[$t])) {
            return ['error' => 'Choose the payroll type (Regular, Special or CoSW).'];
        }
        $name   = null;
        $cutoff = null;
        if ($t === self::REGULAR) {   // the Regular payroll: the 1st or the 2nd cutoff of the month (no whole-month import)
            $cutoff = (int) ($data['cutoff'] ?? 0);
            if (!isset(self::CUTOFFS[$cutoff])) {
                return ['error' => 'Choose the half of the month (1st Half or 2nd Half) of the Regular payroll.'];
            }
        } else {   // a Special payroll / a CoSW cut-off is named
            $name = preg_replace('/\s+/', ' ', trim((string) ($data['special_name'] ?? '')));
            if ($name === '' || mb_strlen($name) > 100) {
                return ['error' => $t === self::COSW
                    ? 'Enter the CoSW cut-off (e.g. 1st Half, 2nd Half) — max 100 characters.'
                    : 'Enter the name of the Special payroll (e.g. PBB 2025, Mid-Year Bonus, Terminal Leave) — max 100 characters.'];
            }
        }

        return ['month' => $m, 'year' => $y, 'type' => $t, 'special_name' => $name, 'cutoff' => $cutoff,
            'label' => self::periodLabel(['payroll_month' => $m, 'fiscal_yr' => $y, 'payroll_type' => $t, 'special_name' => $name, 'cutoff' => $cutoff])];
    }

    /** Template header / item code → comparison key: without the template's surrounding quotes, upper case. */
    private function itemKey(string $s): string
    {
        return strtoupper(trim(trim($s), "'"));
    }

    private function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }

    private function toNumber(mixed $v): ?float
    {
        $s = str_replace([',', ' ', '₱'], '', trim((string) $v));
        if ($s === '' || $s === '-') {
            return 0.0;
        }
        if (preg_match('/^\((.+)\)$/', $s, $m)) {
            $s = '-' . $m[1];
        }

        return is_numeric($s) ? (float) $s : null;
    }

    /** created_by etc. reference uac.users — only stamp a user that exists there (same rule as PayrollSetupService). */
    private function userIdOrNull(int $userId): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        return (int) App\ExecuteScalar("SELECT COUNT(*) FROM uac.users WHERE user_id = {$userId}", 'DB') > 0 ? $userId : null;
    }

    private function num(float $v): string
    {
        return sprintf('%.2f', $v);
    }

    private function str(string $v): string
    {
        return App\QuotedValue($v, App\DataType::STRING, 'DB');
    }

    private function strOrNull(?string $v): string
    {
        return $v === null || $v === '' ? 'NULL' : $this->str($v);
    }
}
