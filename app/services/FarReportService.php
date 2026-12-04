<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * FarReportService — DBM Financial Accountability Reports, read-only, built straight from the FIMS tables with
 * LEFT JOINs (no SQL views, nothing written). Routes: app/routes/far_report.php. Diagram: FAR-ERD.md (repo root).
 *
 *   FAR 1   fetchFar1()   Appropriations, Allotments, Obligations, Disbursements and Balances — per Program / Project
 *   FAR 1-A fetchFar1a()  the same figures as FAR 1 per Object of Expenditure (PS / MOOE / CO / Others) and account code
 *   FAR 3   fetchFar3()   Aging of Due and Demandable (approved but unpaid) Obligations, as of a date
 *   FAR 4   fetchFar4()   Monthly Report of Disbursements — checks + ADA per bank account, against the NCAs received
 *   FAR 5   fetchFar5()   Quarterly Report of Revenues and Other Receipts — Official Receipts per revenue account
 *
 * Where the numbers come from (FAR 1 and FAR 1-A follow the budget process COB -> CBA -> RFA / LAA -> DV; see far1Figures()):
 *   Appropriation  Approved budget requests' line items: budget_line_items.revised_amount (= suggested_amount + the revision /
 *                  realignment / supplemental ledger), the COB's Revised Amount. Lines with no project (COE) are included.
 *   Allotment      What is reserved on the lines: CBA / CFA earmarks still 'active' + what RFAs / LAAs have drawn ('converted')
 *                  (budget_line_item_earmark), the COB's "CBA Requested". SAROs (fund_tracking type 1) are shown as a total only.
 *   Obligation     Approved RFAs AND LAAs: their 'converted' earmark rows (the same draw that raises budget_line_items.obligation).
 *                  Obligation date = when it was Approved (status_change_log), else the earmark's released_at.
 *   Disbursement   The DV an RFA / LAA is drawn into (budget_allocation.dv_id), once RELEASED by Treasury: the voucher's gross_amount
 *                  spread over the RFAs / LAAs that point at it, in proportion to what each drew. Date = treasury_released_at.
 *   FAR 1 groups these figures by the budget line's Program / Project, FAR 1-A by its chart-of-accounts account (budget_line_items.account_id).
 *   FAR 3 uses the same obligation and DV definitions, per RFA / LAA, as of a date: unpaid = what the RFA / LAA drew less its DV's share once that DV
 *   was RELEASED by Treasury; due date = the PO's Delivery Acceptance date (inspection_acceptance_report), else its IAR date, else the obligation date.
 *   FAR 4          checks (check_date) + ada_releases (ada_date), NCAs = fund_tracking type 2 by bank account number.
 *   FAR 5          official_receipts + official_receipt_lines (the credited / revenue accounts).
 *
 * Object of Expenditure of a budget line (FAR 1-A) is the COB's rule (CobService::expenseClassSql): 5-01 PS, 5-02 MOOE, any 1-… account CO, else
 * Others. FAR 4 classifies a paid DV line by its account instead: 5-01 PS, 5-02 / 5-03 MOOE, 1-06 / 1-07 CO.
 * RC scope (FAR 1, 1-A, 3): the route passes rc_id; that RC and the RCs under it. FAR 4 / 5 are agency-wide.
 */
class FarReportService
{
    private const TT_SARO = 1;
    private const TT_NCA = 2;
    private const NO_PROGRAM = 'No program (COE and unassigned lines)';

    /* ═════════════════════════════ FAR 1 ═════════════════════════════ */

    /**
     * Filters: fiscal_year (default this year), rc_id (from the route). One row per Program / Project + totals.
     *
     * Follows the budget process (system_docs/process-flow, BudgetLineBalanceSql), per budget line, grouped by the line's own Program / Project
     * (see far1Figures()):
     *   Appropriation = revised_amount of the Approved budget requests' lines (COB "Revised Amount")
     *   Allotment     = reserved by CBA / CFA ('active' earmarks) + drawn by RFAs / LAAs ('converted') (COB "CBA Requested")
     *   Obligation    = drawn by approved RFAs and LAAs, by the quarter they were approved
     *   Disbursement  = released DVs' gross, shared out over the RFAs / LAAs they pay, by the quarter Treasury released them
     *   Not yet released = Appropriation - Allotment (COB "Remaining Balance") · Not yet obligated = Allotment - Obligation (still held by CBAs)
     *   · Not yet paid = Obligation - Disbursement (RFA / LAA Monitoring "Account Payable")
     */
    public function fetchFar1(array $filters = []): array
    {
        try {
            $fy = $this->fiscalYear($filters);
            $rows = array_values(array_map([$this, 'withBalances'], $this->far1Figures($fy, $filters, 'project')));
            // Program / Project order; the lines with no program (COE) last
            $order = fn ($r) => ($r['program_code'] === null || $r['program_code'] === '' ? '~' : $r['program_code']) . '|' . ($r['project_code'] ?? '');
            usort($rows, fn ($a, $b) => strcmp($order($a), $order($b)));

            $totals = $this->sumColumns($rows);
            $totals['saro_allotment'] = $this->saroTotal($fy);

            return ['success' => true, 'fiscal_year' => $fy, 'data' => $rows, 'totals' => $totals];
        } catch (\Throwable $e) {
            App\LogError('FarReportService::fetchFar1 ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build FAR No. 1.'];
        }
    }

    /* ═════════════════════════════ FAR 1-A ═════════════════════════════ */

    /**
     * Filters: fiscal_year, rc_id. FAR 1's Appropriation / Allotment / Obligation / Disbursement and balances (same definitions, same total), per account
     * of the budget line (budget_line_items.account_id -> chart_of_accounts), grouped by object class (PS / MOOE / CO / Others) + totals. The year's
     * totals are shown, not the quarters.
     */
    public function fetchFar1a(array $filters = []): array
    {
        try {
            $fy = $this->fiscalYear($filters);
            $quarters = array_flip(['obligation_q1', 'obligation_q2', 'obligation_q3', 'obligation_q4', 'disbursement_q1', 'disbursement_q2', 'disbursement_q3', 'disbursement_q4']);
            $rows = array_values(array_map(
                fn ($r) => $this->withBalances(array_diff_key($r, $quarters)),
                $this->far1Figures($fy, $filters, 'account')
            ));

            $order = ['PS' => 1, 'MOOE' => 2, 'CO' => 3, 'Others' => 4];
            usort($rows, fn ($a, $b) => [$order[$a['object_class']], $a['account_code']] <=> [$order[$b['object_class']], $b['account_code']]);

            // Subtotal per object class
            $byClass = [];
            foreach ($rows as $r) {
                $byClass[$r['object_class']][] = $r;
            }
            $groups = [];
            foreach ($byClass as $class => $items) {
                $groups[] = ['object_class' => $class, 'accounts' => $items, 'subtotal' => $this->sumColumns($items)];
            }

            return ['success' => true, 'fiscal_year' => $fy, 'data' => $groups, 'totals' => $this->sumColumns($rows)];
        } catch (\Throwable $e) {
            App\LogError('FarReportService::fetchFar1a ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build FAR No. 1-A.'];
        }
    }

    /**
     * The figures behind FAR 1 and FAR 1-A, one row per $by = 'project' (Program / Project) or 'account' (chart-of-accounts account), before the balance
     * columns. Appropriation is read from the budget lines (far1AppropriationRows()); allotment, obligation and disbursement from the earmarks of the
     * CBAs / CFAs / RFAs / LAAs drawn on those lines (far1EarmarkRows()), so both reports add up to the same totals.
     *
     * @return array<string, array<string, mixed>>
     */
    private function far1Figures(int $fy, array $filters, string $by): array
    {
        $byAccount = $by === 'account';
        $amounts = [
            'appropriation' => 0.0, 'allotment' => 0.0,
            'obligation_q1' => 0.0, 'obligation_q2' => 0.0, 'obligation_q3' => 0.0, 'obligation_q4' => 0.0, 'obligation' => 0.0,
            'disbursement_q1' => 0.0, 'disbursement_q2' => 0.0, 'disbursement_q3' => 0.0, 'disbursement_q4' => 0.0, 'disbursement' => 0.0,
        ];
        $key = $byAccount
            ? fn ($r) => (string) ($r['account_code'] ?? '')
            : fn ($r) => ($r['program_code'] ?? '') . '|' . ($r['project_code'] ?? '');
        $blank = $byAccount
            ? fn ($r) => [
                'object_class' => $this->budgetObjectClass($r['account_code'] ?? null),
                'account_code' => (string) ($r['account_code'] ?? ''),
                'account_title' => ($r['account_code'] ?? '') === '' ? '(No account)' : ($r['account_title'] ?? null),
            ] + $amounts
            : fn ($r) => [
                'program_code' => $r['program_code'] ?? null,
                'program_name' => ($r['program_code'] ?? '') === '' ? self::NO_PROGRAM : ($r['program_name'] ?? null),
                'project_code' => $r['project_code'] ?? null, 'project_name' => $r['project_name'] ?? null,
            ] + $amounts;

        $rows = [];

        // 1. Appropriations: the revised amount of every line of the year's Approved budget requests
        foreach ($this->far1AppropriationRows($fy, $filters, $byAccount) as $r) {
            $rows[$key($r)] ??= $blank($r);
            $rows[$key($r)]['appropriation'] += (float) $r['amount'];
        }

        // 2-4. Allotments, obligations and disbursements: one row per earmark of a not-deleted CBA / CFA / RFA / LAA
        foreach ($this->far1EarmarkRows($fy, $filters) as $r) {
            $drawn = $r['status'] === 'converted' && in_array($r['allocation_type'], ['RFA', 'LAA'], true);   // an RFA / LAA's draw
            if ($r['status'] !== 'active' && !$drawn) {   // a CBA row that was already drawn down holds nothing any more
                continue;
            }
            $k = $key($r);
            $rows[$k] ??= $blank($r);
            $amt = (float) $r['amount'];
            $rows[$k]['allotment'] += $amt;   // reserved by a CBA / CFA, or already drawn from one
            if (!$drawn) {
                continue;
            }

            $q = $this->quarterOfYear($r['obligated_at'], $fy);
            if ($q) {
                $rows[$k]["obligation_q{$q}"] += $amt;
                $rows[$k]['obligation'] += $amt;
            }

            // the voucher's gross, in proportion to what this RFA / LAA drew of everything its voucher pays
            if ($r['dv_status'] === 'RELEASED' && (float) $r['dv_total'] > 0) {
                $dq = $this->quarterOf($r['disbursed_at'], $fy);
                if ($dq) {
                    $share = (float) $r['dv_gross'] * $amt / (float) $r['dv_total'];
                    $rows[$k]["disbursement_q{$dq}"] += $share;
                    $rows[$k]['disbursement'] += $share;
                }
            }
        }

        return $rows;
    }

    /* ═════════════════════════════ FAR 3 ═════════════════════════════ */

    /**
     * Filters: as_of (YYYY-MM-DD, default today), rc_id. No fiscal year: every approved RFA and LAA of ANY year that is obligated on as_of and not
     * fully paid by then, aged from its due date. Same definitions as FAR 1 (see far1Figures()):
     *   obligated = what the RFA / LAA drew from its CBA (the 'converted' earmarks), from the date it was Approved;
     *   paid      = its DV's gross, shared over what that DV's RFAs / LAAs drew, once the DV is RELEASED by Treasury on or before as_of;
     *   unpaid    = obligated - paid (a part-paid or cancelled / unreleased DV leaves it unpaid). 'amount' is the unpaid amount.
     * Due date = the day the PO's delivery was accepted (Delivery Acceptance), else the day its IAR was opened, else the obligation date (an RFA / LAA
     * with no PO, or no delivery yet, has no due date of its own); only dates on or before as_of count.
     */
    public function fetchFar3(array $filters = []): array
    {
        try {
            $asOf = $this->dateFilter($filters, 'as_of') ?? date('Y-m-d');

            $rows = [];
            $buckets = ['0_30' => 0.0, '31_90' => 0.0, '91_365' => 0.0, 'over_365' => 0.0];
            foreach ($this->far3Rows($filters) as $r) {
                $obligated = substr((string) $r['obligated_at'], 0, 10);
                if ($obligated === '' || $obligated > $asOf) {
                    continue;   // not yet obligated on the as-of date
                }
                $amount = (float) $r['amount'];

                // paid on the as-of date: the DV's share, once Treasury has released it
                $released = substr((string) $r['dv_released_at'], 0, 10);
                $dvReleased = $r['dv_status'] === 'RELEASED' && $released !== '' && $released <= $asOf;
                $paid = $dvReleased && (float) $r['dv_total'] > 0 ? min($amount, (float) $r['dv_gross'] * $amount / (float) $r['dv_total']) : 0.0;
                $unpaid = round($amount - $paid, 2);
                if ($unpaid <= 0.004) {
                    continue;   // fully paid
                }

                $accepted = substr((string) $r['accepted_at'], 0, 10);
                $iar = substr((string) $r['iar_opened_at'], 0, 10);
                $due = $accepted !== '' && $accepted <= $asOf ? $accepted : ($iar !== '' && $iar <= $asOf ? $iar : $obligated);
                $days = max(0, (int) round((strtotime($asOf) - strtotime($due)) / 86400));
                $bucket = $days <= 30 ? '0_30' : ($days <= 90 ? '31_90' : ($days <= 365 ? '91_365' : 'over_365'));
                $buckets[$bucket] += $unpaid;

                // where its voucher stands ON the as-of date (a voucher released later was still in process then)
                $dvState = $r['dv_no'] === null ? null : ($r['dv_status'] === 'RELEASED' ? ($dvReleased ? 'RELEASED' : 'IN PROCESS') : $r['dv_status']);

                $rows[] = [
                    'allocation_id' => (int) $r['allocation_id'],
                    'allocation_type' => $r['allocation_type'],
                    'allocation_number' => $r['allocation_number'],
                    'request_referrence_no' => $r['request_referrence_no'],
                    'payee' => $r['vendor_name'],
                    'rc_name' => $r['rc_name'],
                    'program_code' => $r['program_code'],
                    'project_code' => $r['project_code'],
                    'po_number' => $r['po_number'],
                    'dv_no' => $r['dv_no'],
                    'dv_status' => $dvState,
                    'obligated_date' => $obligated,
                    'due_date' => $due,
                    'days_outstanding' => $days,
                    'age_bucket' => $bucket,
                    'obligated_amount' => round($amount, 2),
                    'paid_amount' => round($paid, 2),
                    'amount' => $unpaid,
                ];
            }
            usort($rows, fn ($a, $b) => $b['days_outstanding'] <=> $a['days_outstanding'] ?: strcmp((string) $a['allocation_number'], (string) $b['allocation_number']));

            $buckets = array_map(fn ($v) => round($v, 2), $buckets);

            return [
                'success' => true, 'as_of' => $asOf, 'data' => $rows,
                'totals' => $buckets + ['total' => round(array_sum($buckets), 2), 'count' => count($rows)],
            ];
        } catch (\Throwable $e) {
            App\LogError('FarReportService::fetchFar3 ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build FAR No. 3.'];
        }
    }

    /* ═════════════════════════════ FAR 4 ═════════════════════════════ */

    /**
     * Filters: fiscal_year, month (1-12, default this month). Per bank account: NCAs received up to the month's
     * end, the month's disbursements (checks + ADA, by object class), disbursed to date, and the NCA balance.
     * `details` lists every check / ADA of the month.
     */
    public function fetchFar4(array $filters = []): array
    {
        try {
            $fy = $this->fiscalYear($filters);
            $month = $this->intFilter($filters, 'month') ?? (int) date('n');
            if ($month < 1 || $month > 12) {
                return ['success' => false, 'message' => 'month must be 1 to 12.', 'httpCode' => 400];
            }
            $monthStart = sprintf('%04d-%02d-01', $fy, $month);
            $monthEnd = date('Y-m-t', strtotime($monthStart));
            $yearStart = sprintf('%04d-01-01', $fy);

            // Every check / ADA of the year up to the month's end, with its DV's account (for the object class)
            $disbursements = App\ExecuteRows(
                "SELECT 'CHECK' AS mode, c.check_number AS doc_no, c.check_date AS doc_date, c.payee, c.amount,
                        c.bank_account_id, dv.dv_no, dv.account_code
                 FROM fims.checks c
                 LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = c.dv_id
                 WHERE c.check_date BETWEEN {$this->q($yearStart)} AND {$this->q($monthEnd)}
                   AND COALESCE(c.status, '') NOT ILIKE 'cancel%' AND COALESCE(c.status, '') NOT ILIKE 'void%'
                 UNION ALL
                 SELECT 'ADA', a.ada_no, a.ada_date, a.payee, a.amount, a.bank_account_id, dv.dv_no, dv.account_code
                 FROM fims.ada_releases a
                 LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_no = a.dv_number
                 WHERE a.ada_date BETWEEN {$this->q($yearStart)} AND {$this->q($monthEnd)}
                   AND COALESCE(a.status, '') NOT ILIKE 'cancel%'
                 ORDER BY 3, 2",
                'DB'
            ) ?: [];

            // NCAs received up to the month's end, per bank account
            $ncas = App\ExecuteRows(
                'SELECT ba.bank_account_id, SUM(ft.amount) AS amount
                 FROM fims.fund_tracking ft
                 LEFT JOIN fims.bank_accounts ba ON ba.account_number = ft.bank_account_no
                 WHERE ft.deleted_at IS NULL AND ft.tracking_type_id = ' . self::TT_NCA . "
                   AND ft.fiscal_year = {$fy} AND ft.date <= {$this->q($monthEnd)}
                 GROUP BY ba.bank_account_id",
                'DB'
            ) ?: [];

            $accounts = [];
            foreach (App\ExecuteRows('SELECT bank_account_id, account_name, account_number, bank_name FROM fims.bank_accounts ORDER BY bank_account_id', 'DB') ?: [] as $b) {
                $accounts[(int) $b['bank_account_id']] = $b + [
                    'nca_received' => 0.0, 'checks' => 0.0, 'ada' => 0.0,
                    'ps' => 0.0, 'mooe' => 0.0, 'co' => 0.0, 'others' => 0.0,
                    'total_month' => 0.0, 'disbursed_to_date' => 0.0,
                ];
            }
            $accounts[0] = ['bank_account_id' => null, 'account_name' => '(No bank account)', 'account_number' => null, 'bank_name' => null]
                + array_fill_keys(['nca_received', 'checks', 'ada', 'ps', 'mooe', 'co', 'others', 'total_month', 'disbursed_to_date'], 0.0);

            foreach ($ncas as $n) {
                $accounts[(int) $n['bank_account_id']]['nca_received'] += (float) $n['amount'];
            }

            $details = [];
            foreach ($disbursements as $d) {
                $id = (int) $d['bank_account_id'];
                if (!isset($accounts[$id])) {
                    $id = 0;
                }
                $amt = (float) $d['amount'];
                $accounts[$id]['disbursed_to_date'] += $amt;
                if ($d['doc_date'] < $monthStart) {
                    continue;   // earlier month: only counts toward "to date"
                }
                $class = strtolower($this->objectClass($d['account_code']));
                $accounts[$id][$d['mode'] === 'CHECK' ? 'checks' : 'ada'] += $amt;
                $accounts[$id][$class] += $amt;
                $accounts[$id]['total_month'] += $amt;
                $details[] = $d + ['object_class' => strtoupper($class) === 'OTHERS' ? 'Others' : strtoupper($class)];
            }

            $rows = [];
            foreach ($accounts as $a) {
                if ($a['nca_received'] == 0 && $a['disbursed_to_date'] == 0) {
                    continue;
                }
                $a['nca_balance'] = $a['nca_received'] - $a['disbursed_to_date'];
                $rows[] = $this->round2($a);
            }

            return [
                'success' => true, 'fiscal_year' => $fy, 'month' => $month, 'period' => [$monthStart, $monthEnd],
                'data' => $rows, 'details' => $details, 'totals' => $this->sumColumns($rows),
            ];
        } catch (\Throwable $e) {
            App\LogError('FarReportService::fetchFar4 ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build FAR No. 4.'];
        }
    }

    /* ═════════════════════════════ FAR 5 ═════════════════════════════ */

    /**
     * Filters: fiscal_year, quarter (1-4, default this quarter). Per revenue (credited) account: the amount
     * collected in each month of the quarter, the quarter total and the year-to-date total.
     */
    public function fetchFar5(array $filters = []): array
    {
        try {
            $fy = $this->fiscalYear($filters);
            $quarter = $this->intFilter($filters, 'quarter') ?? (int) ceil(date('n') / 3);
            if ($quarter < 1 || $quarter > 4) {
                return ['success' => false, 'message' => 'quarter must be 1 to 4.', 'httpCode' => 400];
            }
            $m1 = ($quarter - 1) * 3 + 1;
            $qEnd = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $fy, $m1 + 2)));

            $rows = App\ExecuteRows(
                "SELECT l.account_code, coa.account_title,
                        SUM(CASE WHEN EXTRACT(MONTH FROM r.or_date) = {$m1} THEN l.amount ELSE 0 END) AS month1,
                        SUM(CASE WHEN EXTRACT(MONTH FROM r.or_date) = " . ($m1 + 1) . " THEN l.amount ELSE 0 END) AS month2,
                        SUM(CASE WHEN EXTRACT(MONTH FROM r.or_date) = " . ($m1 + 2) . " THEN l.amount ELSE 0 END) AS month3,
                        SUM(CASE WHEN EXTRACT(MONTH FROM r.or_date) BETWEEN {$m1} AND " . ($m1 + 2) . " THEN l.amount ELSE 0 END) AS quarter_total,
                        SUM(l.amount) AS year_to_date,
                        COUNT(DISTINCT r.receipt_id) AS receipts
                 FROM fims.official_receipts r
                 LEFT JOIN fims.official_receipt_lines l ON l.receipt_id = r.receipt_id
                 LEFT JOIN fims.chart_of_accounts coa  ON coa.account_code = l.account_code
                 WHERE EXTRACT(YEAR FROM r.or_date) = {$fy} AND r.or_date <= {$this->q($qEnd)}
                 GROUP BY l.account_code, coa.account_title
                 ORDER BY l.account_code",
                'DB'
            ) ?: [];
            $rows = array_map(fn ($r) => $this->round2($r), $rows);

            $months = array_map(fn ($m) => date('M', mktime(0, 0, 0, $m, 1)), [$m1, $m1 + 1, $m1 + 2]);

            return [
                'success' => true, 'fiscal_year' => $fy, 'quarter' => $quarter, 'months' => $months,
                'data' => $rows,
                // an OR with several revenue lines is counted under each account, so count the ORs themselves here
                'totals' => ['receipts' => (int) App\ExecuteScalar(
                    "SELECT COUNT(*) FROM fims.official_receipts WHERE EXTRACT(YEAR FROM or_date) = {$fy} AND or_date <= {$this->q($qEnd)}",
                    'DB'
                )] + $this->sumColumns($rows),
            ];
        } catch (\Throwable $e) {
            App\LogError('FarReportService::fetchFar5 ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to build FAR No. 5.'];
        }
    }

    /* ═════════════════════════════ Queries ═════════════════════════════ */

    /**
     * FAR 1 / FAR 1-A appropriation: the revised amount (suggested_amount + the revision ledger, the COB's Revised Amount) of every budget line of the
     * year's Approved budget requests, per Program / Project or ($byAccount) per account. The line items are read straight from the request
     * (budget_reference_number), so a COE line, which has no project, is counted too, under no program.
     */
    private function far1AppropriationRows(int $fy, array $filters, bool $byAccount = false): array
    {
        $where = ["br.fiscal_yr = {$fy}", "st.name = 'Approved'"];
        if ($rc = $this->rcWhere($filters, 'br.rc_id')) {
            $where[] = $rc;
        }
        $select = $byAccount
            ? 'coa.account_code, MAX(coa.account_title) AS account_title'
            : 'brp.program_code, brj.project_code, MAX(pg.program_name) AS program_name, MAX(pj.project_name) AS project_name';
        $group = $byAccount ? 'coa.account_code' : 'brp.program_code, brj.project_code';

        return App\ExecuteRows(
            "SELECT {$select}, SUM(COALESCE(li.revised_amount, 0)) AS amount
             FROM fims.budget_line_items li
             JOIN fims.budget_req br                ON br.budget_reference_number = li.budget_reference_number
             JOIN fims.settings_status st           ON st.id = br.status_id
             LEFT JOIN fims.budget_req_project brj  ON brj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN fims.budget_req_program brp  ON brp.budget_req_program_id = brj.budget_req_program_id
             LEFT JOIN fims.program pg              ON pg.program_code = brp.program_code
             LEFT JOIN fims.project pj              ON pj.project_code = brj.project_code
             LEFT JOIN fims.chart_of_accounts coa   ON coa.account_id = li.account_id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY {$group}",
            'DB'
        ) ?: [];
    }

    /**
     * FAR 1 / FAR 1-A allotment / obligation / disbursement: one row per earmark (budget_line_item_earmark) of a not-deleted allocation, on a line of
     * the year's Approved budget requests, with the line's Program / Project and account. 'active' = still reserved by a CBA / CFA; 'converted' of an
     * RFA / LAA = drawn by it. obligated_at = when the RFA / LAA was Approved (status_change_log), else when its earmark was released (written at
     * approval). dv_* = the voucher the allocation is drawn into and dv_total = everything the RFAs / LAAs of that voucher drew, to share its gross out.
     */
    private function far1EarmarkRows(int $fy, array $filters): array
    {
        $where = ["br.fiscal_yr = {$fy}", "bst.name = 'Approved'", "e.status IN ('active', 'converted')"];
        if ($rc = $this->rcWhere($filters, 'a.requesting_rc_id')) {
            $where[] = $rc;
        }

        return App\ExecuteRows(
            "SELECT brp.program_code, brj.project_code, pg.program_name, pj.project_name, coa.account_code, coa.account_title,
                    e.amount, e.status, UPPER(a.allocation_type) AS allocation_type,
                    COALESCE(ok.changed_at, e.released_at, a.updated_at, a.created_at) AS obligated_at,
                    UPPER(ds.name) AS dv_status, dv.gross_amount AS dv_gross,
                    COALESCE(dv.treasury_released_at, dv.updated_at) AS disbursed_at, dvt.total AS dv_total
             FROM fims.budget_line_item_earmark e
             JOIN fims.budget_allocation a          ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL
             JOIN fims.budget_line_items li         ON li.budget_line_item_id = e.budget_line_item_id
             JOIN fims.budget_req br                ON br.budget_reference_number = li.budget_reference_number
             JOIN fims.settings_status bst          ON bst.id = br.status_id
             LEFT JOIN fims.budget_req_project brj  ON brj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN fims.budget_req_program brp  ON brp.budget_req_program_id = brj.budget_req_program_id
             LEFT JOIN fims.program pg              ON pg.program_code = brp.program_code
             LEFT JOIN fims.project pj              ON pj.project_code = brj.project_code
             LEFT JOIN fims.chart_of_accounts coa   ON coa.account_id = li.account_id
             LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
             LEFT JOIN fims.settings_status ds      ON ds.id = dv.status_id
             LEFT JOIN LATERAL (
                 SELECT MAX(l.changed_at) AS changed_at FROM fims.status_change_log l
                 WHERE l.status_for = 'budget_allocation' AND l.record_id = a.allocation_id::text AND l.status = 'Approved'
             ) ok ON TRUE
             LEFT JOIN LATERAL (
                 SELECT SUM(e2.amount) AS total
                 FROM fims.budget_line_item_earmark e2
                 JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL
                                               AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
                 WHERE e2.status = 'converted' AND a2.dv_id = a.dv_id
             ) dvt ON TRUE
             WHERE " . implode(' AND ', $where),
            'DB'
        ) ?: [];
    }

    /**
     * FAR 3: one row per approved, not-deleted RFA / LAA that has drawn from a CBA (its 'converted' earmarks, on lines of an Approved budget request, any
     * year), with what it drew in all (amount), when it was Approved (status_change_log, else its earmarks' released_at), the payee, office, PO, the DV it
     * is drawn into (number, status, gross, release date, and dv_total = everything that DV's RFAs / LAAs drew, to share its gross out) and the PO's
     * delivery: accepted_at = Delivery Acceptance (inspection_acceptance_report.delivery_accepted_at), iar_opened_at = when its IAR was opened.
     */
    private function far3Rows(array $filters): array
    {
        $where = ["e.status = 'converted'", "bst.name = 'Approved'"];
        if ($rc = $this->rcWhere($filters, 'a.requesting_rc_id')) {
            $where[] = $rc;
        }

        return App\ExecuteRows(
            "SELECT a.allocation_id, UPPER(a.allocation_type) AS allocation_type, a.allocation_number, a.request_referrence_no, a.po_number,
                    v.vendor_name, rc.rc_name,
                    MIN(brp.program_code) AS program_code, STRING_AGG(DISTINCT brj.project_code, ', ') AS project_code,
                    SUM(e.amount) AS amount,
                    COALESCE(ok.changed_at, MAX(e.released_at), a.updated_at, a.created_at) AS obligated_at,
                    dv.dv_no, UPPER(ds.name) AS dv_status, dv.gross_amount AS dv_gross,
                    COALESCE(dv.treasury_released_at, dv.updated_at) AS dv_released_at, dvt.total AS dv_total,
                    iar.accepted_at, iar.iar_opened_at
             FROM fims.budget_line_item_earmark e
             JOIN fims.budget_allocation a          ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL
                                                   AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
             JOIN fims.budget_line_items li         ON li.budget_line_item_id = e.budget_line_item_id
             JOIN fims.budget_req br                ON br.budget_reference_number = li.budget_reference_number
             JOIN fims.settings_status bst          ON bst.id = br.status_id
             LEFT JOIN fims.budget_req_project brj  ON brj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN fims.budget_req_program brp  ON brp.budget_req_program_id = brj.budget_req_program_id
             LEFT JOIN fims.vendors v               ON v.vendor_id = a.vendor_id
             LEFT JOIN fims.responsibility_code rc  ON rc.rc_id = a.requesting_rc_id
             LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = a.dv_id
             LEFT JOIN fims.settings_status ds      ON ds.id = dv.status_id
             LEFT JOIN LATERAL (
                 SELECT MAX(l.changed_at) AS changed_at FROM fims.status_change_log l
                 WHERE l.status_for = 'budget_allocation' AND l.record_id = a.allocation_id::text AND l.status = 'Approved'
             ) ok ON TRUE
             LEFT JOIN LATERAL (
                 SELECT SUM(e2.amount) AS total
                 FROM fims.budget_line_item_earmark e2
                 JOIN fims.budget_allocation a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL
                                               AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
                 WHERE e2.status = 'converted' AND a2.dv_id = a.dv_id
             ) dvt ON TRUE
             LEFT JOIN LATERAL (
                 SELECT MIN(i.delivery_accepted_at) FILTER (WHERE i.delivery_accepted) AS accepted_at, MIN(i.created_at) AS iar_opened_at
                 FROM fims.inspection_acceptance_report i
                 WHERE a.po_number IS NOT NULL AND i.po_number = a.po_number
             ) iar ON TRUE
             WHERE " . implode(' AND ', $where) . '
             GROUP BY a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.po_number, a.updated_at, a.created_at,
                      v.vendor_name, rc.rc_name, ok.changed_at, dv.dv_no, ds.name, dv.gross_amount, dv.treasury_released_at, dv.updated_at,
                      dvt.total, iar.accepted_at, iar.iar_opened_at',
            'DB'
        ) ?: [];
    }

    /** Total of the year's SAROs (fund_tracking type 1). */
    private function saroTotal(int $fy): float
    {
        return round((float) App\ExecuteScalar(
            'SELECT COALESCE(SUM(amount), 0) FROM fims.fund_tracking WHERE deleted_at IS NULL AND tracking_type_id = ' . self::TT_SARO . " AND fiscal_year = {$fy}",
            'DB'
        ), 2);
    }

    /* ═════════════════════════════ Helpers ═════════════════════════════ */

    /** PS / MOOE / CO / Others from an account code (e.g. 5-01-01-010 = PS). */
    private function objectClass(?string $code): string
    {
        $code = (string) $code;

        return match (true) {
            str_starts_with($code, '5-01') => 'PS',
            str_starts_with($code, '5-02'), str_starts_with($code, '5-03') => 'MOOE',
            str_starts_with($code, '1-06'), str_starts_with($code, '1-07') => 'CO',
            default => 'Others',
        };
    }

    /**
     * PS / MOOE / CO / Others of a BUDGET line's account — the COB's rule (CobService::expenseClassSql(), also the Budget Proposal "View as COB"):
     * 5-01 PS, 5-02 MOOE, any 1-… account CO (a project's lines are asset accounts, e.g. 1-04-03-020 Work-in-Process Inventory), anything else Others.
     */
    private function budgetObjectClass(?string $code): string
    {
        $code = (string) $code;

        return match (true) {
            str_starts_with($code, '5-01') => 'PS',
            str_starts_with($code, '5-02') => 'MOOE',
            str_starts_with($code, '1-') => 'CO',
            default => 'Others',
        };
    }

    /** Adds the FAR balance columns to a row with appropriation / allotment / obligation / disbursement. */
    private function withBalances(array $r): array
    {
        $r['unreleased_appropriation'] = $r['appropriation'] - $r['allotment'];
        $r['unobligated_allotment'] = $r['allotment'] - $r['obligation'];
        $r['unpaid_obligation'] = $r['obligation'] - $r['disbursement'];

        return $this->round2($r);
    }

    /** Sum of every numeric (float) column over $rows. */
    private function sumColumns(array $rows): array
    {
        $totals = [];
        foreach ($rows as $r) {
            foreach ($r as $k => $v) {
                if (is_float($v)) {
                    $totals[$k] = ($totals[$k] ?? 0) + $v;
                }
            }
        }

        return array_map(fn ($v) => round($v, 2), $totals);
    }

    /** Rounds the amount columns of a row to 2 decimals (and makes numeric DB strings floats). */
    private function round2(array $r): array
    {
        $text = ['account_code', 'account_title', 'account_name', 'account_number', 'bank_name', 'program_code', 'program_name', 'project_code', 'project_name', 'object_class', 'bank_account_id'];
        foreach ($r as $k => $v) {
            if (!in_array($k, $text, true) && is_numeric($v)) {
                $r[$k] = round((float) $v, 2);
            }
        }

        return $r;
    }

    /** "rc IN (that RC and the RCs under it)" for the rc_id filter set by the route, or '' for every RC. */
    private function rcWhere(array $filters, string $column): string
    {
        $rcId = trim((string) ($filters['rc_id'] ?? ''));
        if ($rcId === '') {
            return '';
        }
        $ids = GlobalService::getRcIdsInScope($rcId) ?: [$rcId];

        return $column . ' IN (' . implode(', ', array_map(fn ($id) => $this->q($id), $ids)) . ')';
    }

    /** 1-based quarter of a date if it falls in fiscal year $fy, else 0. */
    private function quarterOf(?string $date, int $fy): int
    {
        if (!$date || (int) substr($date, 0, 4) !== $fy) {
            return 0;
        }

        return (int) ceil((int) substr($date, 5, 2) / 3);
    }

    /**
     * Quarter (1-4) of a date for an obligation: a date in fiscal year $fy gives its quarter; one before the year counts in Q1 and one after it in
     * Q4, so an RFA / LAA approved just outside the year still lands in the obligation total (the line it draws is that year's). 0 only without a date.
     */
    private function quarterOfYear(?string $date, int $fy): int
    {
        if (!$date) {
            return 0;
        }
        $year = (int) substr($date, 0, 4);

        return $year < $fy ? 1 : ($year > $fy ? 4 : (int) ceil((int) substr($date, 5, 2) / 3));
    }

    private function fiscalYear(array $filters): int
    {
        return $this->intFilter($filters, 'fiscal_year') ?? (int) date('Y');
    }

    private function dateFilter(array $filters, string $key): ?string
    {
        $v = trim((string) ($filters[$key] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }

    private function intFilter(array $filters, string $key): ?int
    {
        $v = $filters[$key] ?? null;

        return ($v !== null && $v !== '' && is_numeric($v)) ? (int) $v : null;
    }

    private function q(string $value): string
    {
        return App\QuotedValue($value, DataType::STRING, 'DB');
    }
}
