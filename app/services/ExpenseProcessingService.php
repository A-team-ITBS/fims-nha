<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Expense Processing — one list of the expense transactions, DVs and JEVs, each with where it is in its chain
 * (page app/pages/expense-processing-page.php, routes app/routes/expense_processing.php). Read-only: nothing here writes.
 *
 * An expense is a debit on an expense account (chart of accounts 5-…):
 *   DV   one row per DV. Its entry is its SETUP JEV (created when Accounting saves the DV's entry): the DV is an expense DV when
 *        that entry debits a 5-… account. Before Accounting has made the entry (Draft → For FMD → For Accounting) the DV header's
 *        account_code decides. The DV row also carries its SETUP JEV (no. / status) and its payment — the check, or the PAYMENT
 *        JEV of the check / FTLA that released it — so a DV's amount is never counted twice.
 *   JEV  one row per standalone JEV (dv_id NULL: Journal Entry Voucher page, payroll, adjustments, a multi-DV FTLA payment …)
 *        that debits a 5-… account.
 * amount = the 5-… debits of the entry (the DV's gross when it has no entry yet); account = the largest of those debits (or the
 * DV header's account). group = the account's first level: 5-01 PS, 5-02 MOOE, 5-03 Financial, 5-04 Direct Costs, 5-05 Non-Cash.
 * stage = the status, grouped: DRAFT · IN_PROCESS · FOR_PAYMENT (DV For Treasury) · PAID (DV Released / JEV Posted) · CANCELLED
 * (DV Rejected / Cancelled, JEV Reversed).
 */
class ExpenseProcessingService
{
    private string $tDv     = 'fims.disbursement_vouchers';
    private string $tJev    = 'fims.journal_entry_vouchers';
    private string $tJevl   = 'fims.journal_entry_voucher_lines';
    private string $tStat   = 'fims.settings_status';
    private string $tCoa    = 'fims.chart_of_accounts';
    private string $tVendor = 'fims.vendors';
    private string $tCheck  = 'fims.checks';
    private string $tFt     = 'fims.fund_transfers';
    private string $tBook   = 'fims.books';

    /** The expense groups (the account code's first level). */
    public const GROUPS = [
        '5-01' => 'Personnel Services',
        '5-02' => 'Maintenance and Other Operating Expenses',
        '5-03' => 'Financial Expenses',
        '5-04' => 'Direct Costs',
        '5-05' => 'Non-Cash Expenses',
    ];

    /** The stages a status is grouped into (filter, KPI cards, badge colour). */
    public const STAGES = [
        'DRAFT'       => 'Draft',
        'IN_PROCESS'  => 'In Process',
        'FOR_PAYMENT' => 'For Payment',
        'PAID'        => 'Paid / Posted',
        'CANCELLED'   => 'Cancelled / Rejected',
    ];

    // ═══ Public API ═══════════════════════════════════════════════════════════════════════

    /** The filter drop-downs: fiscal years with DVs / JEVs, books, expense groups, stages. */
    public function filters(): array
    {
        try {
            $years = App\ExecuteRows(
                "SELECT DISTINCT y FROM (SELECT fiscal_yr AS y FROM {$this->tDv} UNION SELECT fiscal_yr FROM {$this->tJev}) t
                  WHERE y IS NOT NULL ORDER BY y DESC",
                'DB'
            ) ?: [];
            $books = App\ExecuteRows("SELECT book_id, code, name FROM {$this->tBook} ORDER BY book_id", 'DB') ?: [];

            return ['success' => true, 'data' => [
                'fiscal_years' => array_map(fn ($r) => (int) $r['y'], $years),
                'books'        => array_map(fn ($r) => ['id' => (int) $r['book_id'], 'code' => $r['code'], 'name' => $r['name']], $books),
                'groups'       => array_map(fn ($k, $v) => ['code' => $k, 'name' => $v], array_keys(self::GROUPS), self::GROUPS),
                'stages'       => array_map(fn ($k, $v) => ['code' => $k, 'name' => $v], array_keys(self::STAGES), self::STAGES),
            ]];
        } catch (\Throwable $e) {
            return $this->failure('filters', $e);
        }
    }

    /**
     * The expense DVs and JEVs, newest first, plus totals per stage.
     * Filters: fiscal_year, kind (DV | JEV), stage, group (5-01 …), book_id, date_from / date_to (YYYY-MM-DD), q (doc no., payee,
     * particulars, account code / title, entry / payment no.).
     */
    public function list(array $f): array
    {
        try {
            $f     = $this->normalize($f);
            $where = ['TRUE'];
            if ($f['fiscal_year']) {
                $where[] = "x.fiscal_yr = {$f['fiscal_year']}";
            }
            if ($f['kind']) {
                $where[] = 'x.kind = ' . $this->str($f['kind']);
            }
            if ($f['stage']) {
                $where[] = 'x.stage = ' . $this->str($f['stage']);
            }
            if ($f['group']) {
                $where[] = 'LEFT(x.account_code, 4) = ' . $this->str($f['group']);
            }
            if ($f['book_id']) {
                $where[] = "x.book_id = {$f['book_id']}";
            }
            if ($f['date_from']) {
                $where[] = 'x.doc_date >= ' . $this->str($f['date_from']);
            }
            if ($f['date_to']) {
                $where[] = 'x.doc_date <= ' . $this->str($f['date_to']);
            }
            if ($f['q'] !== '') {
                $kw      = $this->str('%' . $f['q'] . '%');
                $where[] = "(x.doc_no ILIKE {$kw} OR x.payee ILIKE {$kw} OR x.particulars ILIKE {$kw} OR x.account_code ILIKE {$kw}
                             OR coa.account_title ILIKE {$kw} OR x.jev_no ILIKE {$kw} OR x.check_no ILIKE {$kw}
                             OR x.pay_jev_no ILIKE {$kw} OR x.ftla_no ILIKE {$kw})";
            }

            $rows = App\ExecuteRows(
                "SELECT x.*, coa.account_title, b.name AS book_name
                   FROM ({$this->rowsSql()}) x
                   LEFT JOIN {$this->tCoa} coa ON coa.account_code = x.account_code
                   LEFT JOIN {$this->tBook} b ON b.book_id = x.book_id
                  WHERE " . implode(' AND ', $where) . '
                  ORDER BY x.doc_date DESC NULLS LAST, x.doc_no DESC',
                'DB'
            ) ?: [];

            $totals = ['count' => 0, 'amount' => 0.0, 'stages' => []];
            foreach (array_keys(self::STAGES) as $s) {
                $totals['stages'][$s] = ['count' => 0, 'amount' => 0.0];
            }
            $data = [];
            foreach ($rows as $r) {
                $amount = round((float) $r['amount'], 2);
                $group  = substr((string) $r['account_code'], 0, 4);
                $data[] = [
                    'kind'          => $r['kind'],
                    'id'            => (int) $r['id'],
                    'doc_no'        => $r['doc_no'],
                    'date'          => $r['doc_date'],
                    'fiscal_yr'     => $r['fiscal_yr'] !== null ? (int) $r['fiscal_yr'] : null,
                    'payee'         => $r['payee'],
                    'particulars'   => $r['particulars'],
                    'account_code'  => $r['account_code'],
                    'account_title' => $r['account_title'],
                    'group'         => $group,
                    'group_name'    => self::GROUPS[$group] ?? '',
                    'amount'        => $amount,
                    'gross'         => $r['gross'] !== null ? round((float) $r['gross'], 2) : null,
                    'net'           => $r['net'] !== null ? round((float) $r['net'], 2) : null,
                    'has_entry'     => $r['has_entry'] === true || $r['has_entry'] === 't' || $r['has_entry'] === 1 || $r['has_entry'] === '1',
                    'status'        => $r['status'],
                    'stage'         => $r['stage'],
                    'book_id'       => $r['book_id'] !== null ? (int) $r['book_id'] : null,
                    'book_name'     => $r['book_name'],
                    'jev_id'        => $r['jev_id'] !== null ? (int) $r['jev_id'] : null,
                    'jev_no'        => $r['jev_no'],
                    'jev_status'    => $r['jev_status'],
                    'jev_type'      => $r['jev_type'],
                    'source_module' => $r['source_module'],
                    'check_no'      => $r['check_no'],
                    'pay_jev_id'    => $r['pay_jev_id'] !== null ? (int) $r['pay_jev_id'] : null,
                    'pay_jev_no'    => $r['pay_jev_no'],
                    'pay_jev_status' => $r['pay_jev_status'],
                    'ftla_no'       => $r['ftla_no'],
                    'admin_fee'     => (bool) $r['admin_fee_id'],
                    'payroll'       => (bool) $r['payroll_record_id'],
                ];
                $totals['count']++;
                $totals['amount'] += $amount;
                if (isset($totals['stages'][$r['stage']])) {
                    $totals['stages'][$r['stage']]['count']++;
                    $totals['stages'][$r['stage']]['amount'] += $amount;
                }
            }
            $totals['amount'] = round($totals['amount'], 2);
            foreach ($totals['stages'] as &$t) {
                $t['amount'] = round($t['amount'], 2);
            }
            unset($t);

            return ['success' => true, 'data' => $data, 'totals' => $totals, 'filters' => $f];
        } catch (\Throwable $e) {
            return $this->failure('list', $e);
        }
    }

    // ═══ SQL ══════════════════════════════════════════════════════════════════════════════

    /**
     * Every expense DV and standalone expense JEV in one shape:
     * kind, id, doc_no, doc_date, fiscal_yr, payee, particulars, account_code, amount, gross, net, has_entry, status, stage, book_id,
     * jev_id / jev_no / jev_status / jev_type / source_module (the DV's SETUP JEV; the JEV itself on a JEV row), check_no,
     * pay_jev_id / pay_jev_no / pay_jev_status, ftla_no, admin_fee_id, payroll_record_id.
     */
    public function rowsSql(): string
    {
        // the 5-… debit lines of each JEV: their sum, and the largest one's account
        $xl = "SELECT jev_id, SUM(debit) AS amt, (ARRAY_AGG(account_code ORDER BY debit DESC, line_number))[1] AS main
                 FROM {$this->tJevl} WHERE debit > 0 AND account_code LIKE '5-%' GROUP BY jev_id";
        // each DV's SETUP JEV (the entry Accounting saves) and whether it has lines yet
        $setup = "SELECT DISTINCT ON (j.dv_id) j.dv_id, j.jev_id, j.jev_no, j.status_id, j.book_id, j.jev_type, j.source_module,
                         EXISTS (SELECT 1 FROM {$this->tJevl} l WHERE l.jev_id = j.jev_id) AS has_lines
                    FROM {$this->tJev} j WHERE j.jev_type = 'SETUP' AND j.dv_id IS NOT NULL
                   ORDER BY j.dv_id, j.jev_id DESC";
        return "WITH xl AS ({$xl}), setup AS ({$setup})
            SELECT d.*, {$this->stageSql('d.status')} AS stage
              FROM (
                SELECT 'DV'::text AS kind, dv.dv_id AS id, dv.dv_no AS doc_no, dv.dv_date AS doc_date, dv.fiscal_yr,
                       COALESCE(NULLIF(v.vendor_name, ''), dv.claimant_name) AS payee, dv.particulars,
                       CASE WHEN su.has_lines THEN xl.main ELSE dv.account_code END AS account_code,
                       CASE WHEN su.has_lines THEN xl.amt ELSE dv.gross_amount END AS amount,
                       dv.gross_amount AS gross, dv.net_amount AS net, COALESCE(su.has_lines, FALSE) AS has_entry,
                       ds.name AS status, su.book_id,
                       su.jev_id, su.jev_no, js.name AS jev_status, su.jev_type, su.source_module,
                       chk.check_number AS check_no, pj.jev_id AS pay_jev_id, pj.jev_no AS pay_jev_no, ps.name AS pay_jev_status,
                       ft.ftla_number AS ftla_no, dv.admin_fee_id, dv.payroll_record_id
                  FROM {$this->tDv} dv
                  LEFT JOIN {$this->tVendor} v ON v.vendor_id = dv.vendor_id
                  LEFT JOIN {$this->tStat} ds ON ds.id = dv.status_id
                  LEFT JOIN setup su ON su.dv_id = dv.dv_id
                  LEFT JOIN {$this->tStat} js ON js.id = su.status_id
                  LEFT JOIN xl ON xl.jev_id = su.jev_id
                  LEFT JOIN LATERAL (
                        SELECT c.check_number FROM {$this->tCheck} c
                         WHERE c.dv_id = dv.dv_id AND COALESCE(c.status, '') NOT IN ('CANCELLED', 'VOIDED')
                         ORDER BY c.check_id DESC LIMIT 1) chk ON TRUE
                  LEFT JOIN LATERAL (
                        SELECT f.ftla_number FROM {$this->tFt} f
                         WHERE f.status <> 'CANCELLED' AND COALESCE(f.dv_numbers, '') <> ''
                           AND (E'\\n' || REPLACE(f.dv_numbers, E'\\r', '') || E'\\n') LIKE '%' || E'\\n' || dv.dv_no || E'\\n' || '%'
                         ORDER BY f.fund_transfer_id DESC LIMIT 1) ft ON TRUE
                  LEFT JOIN LATERAL (
                        SELECT p.jev_id, p.jev_no, p.status_id FROM {$this->tJev} p
                         WHERE p.jev_type = 'PAYMENT' AND (p.dv_id = dv.dv_id OR (p.dv_id IS NULL AND p.doc_ref_no = ft.ftla_number))
                         ORDER BY p.jev_id DESC LIMIT 1) pj ON TRUE
                  LEFT JOIN {$this->tStat} ps ON ps.id = pj.status_id
                 WHERE (su.has_lines AND xl.jev_id IS NOT NULL)
                    OR (COALESCE(su.has_lines, FALSE) = FALSE AND dv.account_code LIKE '5-%')
                UNION ALL
                SELECT 'JEV'::text, j.jev_id, j.jev_no, COALESCE(j.jev_date, j.created_at::date), j.fiscal_yr,
                       NULL, j.particulars, xl.main, xl.amt, j.total_debit, NULL, TRUE,
                       js.name, j.book_id,
                       j.jev_id, j.jev_no, js.name, j.jev_type, j.source_module,
                       NULL, NULL, NULL, NULL, NULL, NULL, NULL
                  FROM {$this->tJev} j
                  JOIN xl ON xl.jev_id = j.jev_id
                  LEFT JOIN {$this->tStat} js ON js.id = j.status_id
                 WHERE j.dv_id IS NULL
              ) d";
    }

    /** The stage of a status column (DV and JEV status names share the same words). */
    private function stageSql(string $col): string
    {
        return "CASE WHEN {$col} IS NULL OR {$col} = 'DRAFT' THEN 'DRAFT'
                     WHEN {$col} = 'FOR_TREASURY' THEN 'FOR_PAYMENT'
                     WHEN {$col} IN ('RELEASED', 'POSTED') THEN 'PAID'
                     WHEN {$col} IN ('REJECTED', 'CANCELLED', 'REVERSED') THEN 'CANCELLED'
                     ELSE 'IN_PROCESS' END";
    }

    // ═══ Helpers ══════════════════════════════════════════════════════════════════════════

    private function normalize(array $f): array
    {
        $date = function ($v): string {
            $v = substr(trim((string) $v), 0, 10);
            $d = \DateTime::createFromFormat('Y-m-d', $v);

            return $d && $d->format('Y-m-d') === $v ? $v : '';
        };
        $kind  = strtoupper(trim((string) ($f['kind'] ?? '')));
        $stage = strtoupper(trim((string) ($f['stage'] ?? '')));
        $group = trim((string) ($f['group'] ?? ''));

        return [
            'fiscal_year' => (int) ($f['fiscal_year'] ?? 0) ?: null,
            'kind'        => in_array($kind, ['DV', 'JEV'], true) ? $kind : '',
            'stage'       => isset(self::STAGES[$stage]) ? $stage : '',
            'group'       => isset(self::GROUPS[$group]) ? $group : '',
            'book_id'     => (int) ($f['book_id'] ?? 0) ?: null,
            'date_from'   => $date($f['date_from'] ?? ''),
            'date_to'     => $date($f['date_to'] ?? ''),
            'q'           => mb_substr(trim((string) ($f['q'] ?? '')), 0, 100),
        ];
    }

    /** A plain Postgres '...' literal (only the single quote doubled — same as FtlaService::str()). */
    private function str(string $v): string
    {
        return "'" . str_replace("'", "''", $v) . "'";
    }

    private function failure(string $what, \Throwable $e): array
    {
        App\LogError("ExpenseProcessingService::{$what} " . $e->getMessage());

        return ['success' => false, 'message' => 'Could not load the expense transactions.', 'httpCode' => 500];
    }
}
