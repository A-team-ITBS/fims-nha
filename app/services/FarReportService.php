<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * FarReportService — DBM Financial Accountability Reports, read-only. FAR 1 reads fims.v_far1_figures (57) and FAR 1-A fims.v_far1a_accounts (58), both SQL views;
 * FAR 3 reads fims.v_far3_obligations (59); FAR 4 / 5 are built straight from the FIMS tables with LEFT JOINs. Nothing is written. Routes: app/routes/far_report.php. Diagram: system_docs/general/FAR-ERD.md.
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
            $rows = array_values(array_map([$this, 'withBalances'], $this->far1Figures($fy, $filters)));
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
            $rows = $this->far1aRows($fy, $filters);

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
     * FAR 1 figures, one row per Program / Project, before the balance columns. They come from fims.v_far1_figures (57 - v_far1_figures.sql), which
     * holds the definitions of appropriation / allotment / obligation / disbursement (see its header). Here: filter by fiscal year and RC scope,
     * group by Program / Project, and sum.
     *
     * @return array<int, array<string, mixed>>
     */
    private function far1Figures(int $fy, array $filters): array
    {
        $cols = ['appropriation', 'allotment',
            'obligation_q1', 'obligation_q2', 'obligation_q3', 'obligation_q4',
            'disbursement_q1', 'disbursement_q2', 'disbursement_q3', 'disbursement_q4'];
        $sums = implode(', ', array_map(fn ($c) => "COALESCE(SUM({$c}), 0) AS {$c}", $cols));

        $rows = [];
        foreach (App\ExecuteRows(
            "SELECT program_code, project_code, MAX(program_name) AS program_name, MAX(project_name) AS project_name, {$sums}
             FROM fims.v_far1_figures WHERE " . $this->far1Where($fy, $filters) . ' GROUP BY program_code, project_code',
            'DB'
        ) ?: [] as $r) {
            $f = array_map(fn ($c) => (float) $r[$c], array_combine($cols, $cols));
            $rows[] = [
                'program_code' => $r['program_code'],
                'program_name' => ($r['program_code'] ?? '') === '' ? self::NO_PROGRAM : $r['program_name'],
                'project_code' => $r['project_code'], 'project_name' => $r['project_name'],
                'appropriation' => $f['appropriation'], 'allotment' => $f['allotment'],
                'obligation_q1' => $f['obligation_q1'], 'obligation_q2' => $f['obligation_q2'], 'obligation_q3' => $f['obligation_q3'], 'obligation_q4' => $f['obligation_q4'],
                'obligation' => $f['obligation_q1'] + $f['obligation_q2'] + $f['obligation_q3'] + $f['obligation_q4'],
                'disbursement_q1' => $f['disbursement_q1'], 'disbursement_q2' => $f['disbursement_q2'], 'disbursement_q3' => $f['disbursement_q3'], 'disbursement_q4' => $f['disbursement_q4'],
                'disbursement' => $f['disbursement_q1'] + $f['disbursement_q2'] + $f['disbursement_q3'] + $f['disbursement_q4'],
            ];
        }

        return $rows;
    }

    /**
     * FAR 1-A rows, one per account, from fims.v_far1a_accounts (58 - v_far1a_accounts.sql: object class, year totals and the balance columns).
     * Here: filter by fiscal year and RC scope and add up the RCs.
     *
     * @return array<int, array<string, mixed>>
     */
    private function far1aRows(int $fy, array $filters): array
    {
        $cols = ['appropriation', 'allotment', 'obligation', 'disbursement', 'unreleased_appropriation', 'unobligated_allotment', 'unpaid_obligation'];
        $sums = implode(', ', array_map(fn ($c) => "COALESCE(SUM({$c}), 0) AS {$c}", $cols));

        return array_map(
            fn ($r) => $this->round2($r),
            App\ExecuteRows(
                "SELECT object_class, account_code, MAX(account_title) AS account_title, {$sums}
                 FROM fims.v_far1a_accounts WHERE " . $this->far1Where($fy, $filters) . ' GROUP BY object_class, account_code',
                'DB'
            ) ?: []
        );
    }

    /** WHERE of the FAR 1 / 1-A views: the fiscal year and the RC scope. */
    private function far1Where(int $fy, array $filters): string
    {
        return implode(' AND ', array_filter(["fiscal_yr = {$fy}", $this->rcWhere($filters, 'rc_id')]));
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
                $amount = (float) $r['obligated_amount'];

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

            // Every check / ADA of the year up to the month's end (with its DV's number and class), and the NCAs received, from fims.v_far4_cash
            $cash = App\ExecuteRows(
                "SELECT kind, doc_date, doc_no, payee, amount, bank_account_id, dv_no, account_code, object_class
                 FROM fims.v_far4_cash
                 WHERE fiscal_yr = {$fy} AND doc_date <= {$this->q($monthEnd)}
                 ORDER BY doc_date, doc_no",
                'DB'
            ) ?: [];
            $disbursements = [];
            $ncas = [];   // NCAs received up to the month's end, per bank account
            foreach ($cash as $r) {
                if ($r['kind'] === 'NCA') {
                    $ncas[(int) $r['bank_account_id']] = ($ncas[(int) $r['bank_account_id']] ?? 0.0) + (float) $r['amount'];
                } else {
                    $disbursements[] = [
                        'mode' => $r['kind'], 'doc_no' => $r['doc_no'], 'doc_date' => $r['doc_date'], 'payee' => $r['payee'], 'amount' => $r['amount'],
                        'bank_account_id' => $r['bank_account_id'], 'dv_no' => $r['dv_no'], 'account_code' => $r['account_code'], 'object_class' => $r['object_class'],
                    ];
                }
            }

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

            foreach ($ncas as $bankId => $amount) {
                $accounts[$bankId]['nca_received'] += $amount;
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
                $class = strtolower($d['object_class']);
                $accounts[$id][$d['mode'] === 'CHECK' ? 'checks' : 'ada'] += $amt;
                $accounts[$id][$class] += $amt;
                $accounts[$id]['total_month'] += $amt;
                $details[] = $d;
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
     * FAR 3: one row per approved, not-deleted RFA / LAA that has drawn from a CBA, from fims.v_far3_obligations (59 - v_far3_obligations.sql, see its
     * header for each column): what it drew (obligated_amount), when it was Approved, payee, office, PO, the DV it is paid through and the PO's delivery
     * dates. The as-of date is applied in fetchFar3(). Only the RC scope is filtered here.
     */
    private function far3Rows(array $filters): array
    {
        $where = $this->rcWhere($filters, 'rc_id');

        return App\ExecuteRows('SELECT * FROM fims.v_far3_obligations' . ($where ? " WHERE {$where}" : ''), 'DB') ?: [];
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
