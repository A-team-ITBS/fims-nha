<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Special Program Fund Ledger — a cash book per special program fund: what came in, what went out and the running balance
 * (page app/pages/special-program-fund-ledger-page.php, routes app/routes/special_program_fund_ledger.php). Read-only.
 *
 * The two funds are two of the fund sources of Status of Funds (StatusOfFundService), counted by the same rules, so for a fiscal
 * year the ledger's receipts / disbursements / closing balance equal that page's available / disbursed / balance:
 *
 *   SUBSIDY  NG Subsidy   ALLOTMENT  each SARO (fims.fund_tracking type SARO) — the authority, a memo row: no effect on the balance
 *                         RECEIPT    each NCA — the cash; its program is its SARO's (parent_id), its own when it has no SARO
 *   TRUST    Trust Fund   ALLOTMENT  each Trust Fund record (type TRUST / TRUST FUND) — memo row
 *                         RECEIPT    each OR (Official Receipt), with the Trust Fund it is under (parent_id)
 *
 *   DISBURSEMENT  a RELEASED disbursement voucher at its gross amount, counted once:
 *                 1. a SARO points at it (fund_tracking.dv_id) → SUBSIDY, the full gross, the SARO's program and fiscal year;
 *                 2. otherwise its RFA / LAA: the gross spread over the budget lines the RFA / LAA drew from (earmarks 'converted'), in
 *                    proportion; each share goes where the line's Type of Fund says (StatusOfFundService::sourceKeyCaseSql():
 *                    NG SUPPORT / NG SUBSIDY → SUBSIDY, TRUST FUND → TRUST; Corporate Receipts and the rest are on no fund ledger here),
 *                    under the line's program and its budget request's fiscal year. One row per (voucher, program, fiscal year).
 *   Standalone JEVs are not here: they carry no fund.
 *
 * Dates: a fund_tracking record's `date` (else created_at); a voucher's release (treasury_released_at, else dv_date).
 * Order: date, then allotments, receipts, disbursements. balance = opening + receipts - disbursements, running.
 * The opening balance is what the same filters give before date_from (0 without date_from). `q` only narrows the rows shown:
 * the balance and the totals stay those of the whole period.
 */
class SpecialProgramFundLedgerService
{
    public const FUNDS = ['SUBSIDY' => 'Subsidy Fund (NG Subsidy)', 'TRUST' => 'Trust Fund'];

    private string $tFt      = 'fims.fund_tracking';
    private string $tType    = 'fims.fund_tracking_type';
    private string $tSubProg = 'fims.sub_program';
    private string $tProg    = 'fims.program';
    private string $tDv      = 'fims.disbursement_vouchers';
    private string $tStat    = 'fims.settings_status';
    private string $tVendor  = 'fims.vendors';
    private string $tEarmark = 'fims.budget_line_item_earmark';
    private string $tAlloc   = 'fims.budget_allocation';
    private string $tLines   = 'fims.budget_line_items';
    private string $tBr      = 'fims.budget_req';
    private string $tBrProj  = 'fims.budget_req_project';
    private string $tBrProg  = 'fims.budget_req_program';
    private string $tTof     = 'fims.type_of_fund';
    private string $tJev     = 'fims.journal_entry_vouchers';
    private string $tCheck   = 'fims.checks';
    private string $tFtla    = 'fims.fund_transfers';

    // ═══ Public API ═══════════════════════════════════════════════════════════════════════

    /** The drop-downs: fiscal years (fund_tracking + budget requests, newest first), programs, trust funds. */
    public function filters(): array
    {
        try {
            $years = App\ExecuteRows(
                "SELECT y FROM (SELECT fiscal_year AS y FROM {$this->tFt} WHERE deleted_at IS NULL AND fiscal_year IS NOT NULL
                                UNION SELECT fiscal_yr FROM {$this->tBr} WHERE fiscal_yr IS NOT NULL) t ORDER BY y DESC",
                'DB'
            ) ?: [];
            $programs = App\ExecuteRows("SELECT program_code, program_name FROM {$this->tProg} ORDER BY program_name", 'DB') ?: [];
            $trust = App\ExecuteRows(
                "SELECT r.id, r.saro_id AS reference, r.description, r.fiscal_year
                   FROM ({$this->recSql()}) r WHERE r.type_code IN ('TRUST', 'TRUST FUND') ORDER BY r.fiscal_year DESC NULLS LAST, r.id DESC",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => [
                'funds'        => array_map(fn ($k, $v) => ['code' => $k, 'name' => $v], array_keys(self::FUNDS), self::FUNDS),
                'fiscal_years' => array_map(fn ($r) => (int) $r['y'], $years),
                'programs'     => array_map(fn ($r) => ['code' => $r['program_code'], 'name' => $r['program_name']], $programs),
                'trust_funds'  => array_map(fn ($r) => [
                    'id' => (int) $r['id'], 'reference' => $r['reference'], 'description' => $r['description'],
                    'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
                ], $trust),
            ]];
        } catch (\Throwable $e) {
            return $this->failure('filters', $e);
        }
    }

    /**
     * One fund's cash book. Filters: fund (SUBSIDY | TRUST), fiscal_year (a year, or empty / 'all' for every year), date_from / date_to
     * (YYYY-MM-DD), program_code (SUBSIDY), trust_fund_id (TRUST: that Trust Fund and its ORs — budget lines name no trust fund, so its
     * disbursements can't be told apart and are left out), q (reference, payee, particulars, DV / JEV / check / FTLA no.).
     */
    public function ledger(array $f): array
    {
        try {
            $f = $this->normalize($f);
            if ($f['fund'] === '') {
                return ['success' => false, 'message' => 'Choose a fund: SUBSIDY or TRUST.', 'httpCode' => 400];
            }

            $where = ['TRUE'];
            if ($f['fiscal_year']) {
                $where[] = "x.fiscal_yr = {$f['fiscal_year']}";
            }
            if ($f['fund'] === 'SUBSIDY' && $f['program_code'] !== '') {
                $where[] = 'x.program_code = ' . $this->str($f['program_code']);
            }
            if ($f['fund'] === 'TRUST' && $f['trust_fund_id']) {
                $where[] = "x.kind <> 'DISBURSEMENT' AND (x.ref_id = {$f['trust_fund_id']} OR x.parent_id = {$f['trust_fund_id']})";
            }
            if ($f['date_to']) {
                $where[] = 'x.doc_date <= ' . $this->str($f['date_to']);
            }

            $rows = App\ExecuteRows(
                "SELECT x.* FROM ({$this->rowsSql($f['fund'])}) x WHERE " . implode(' AND ', $where) . "
                  ORDER BY x.doc_date NULLS FIRST, CASE x.kind WHEN 'ALLOTMENT' THEN 0 WHEN 'RECEIPT' THEN 1 ELSE 2 END, x.ref_no, x.ref_id",
                'DB'
            ) ?: [];

            // rows come in date order (no date first), so everything before date_from comes first and makes the opening balance
            $opening = 0.0;
            $balance = 0.0;
            $totals  = ['allotments' => 0.0, 'receipts' => 0.0, 'disbursements' => 0.0, 'count' => 0];
            $data    = [];
            $kw      = mb_strtolower($f['q']);
            foreach ($rows as $r) {
                $allot = $r['kind'] === 'ALLOTMENT' ? (float) $r['amount'] : 0.0;
                $in    = $r['kind'] === 'RECEIPT' ? (float) $r['amount'] : 0.0;
                $out   = $r['kind'] === 'DISBURSEMENT' ? (float) $r['amount'] : 0.0;
                $balance += $in - $out;

                if ($f['date_from'] && ($r['doc_date'] === null || $r['doc_date'] < $f['date_from'])) {
                    $opening = $balance;
                    continue;
                }
                $totals['allotments']    += $allot;
                $totals['receipts']      += $in;
                $totals['disbursements'] += $out;
                $totals['count']++;

                if ($kw !== '' && !$this->matches($r, $kw)) {
                    continue;
                }
                $data[] = $this->shape($r, $allot, $in, $out, $balance);
            }
            $opening = round($opening, 2);
            $totals  = [
                'count'         => $totals['count'],
                'shown'         => count($data),
                'opening'       => $opening,
                'allotments'    => round($totals['allotments'], 2),
                'receipts'      => round($totals['receipts'], 2),
                'disbursements' => round($totals['disbursements'], 2),
                'closing'       => round($balance, 2),
            ];
            // SARO released but not yet covered by an NCA (Status of Funds' "unreleased"), for the period
            $totals['unreleased'] = $f['fund'] === 'SUBSIDY' ? round($totals['allotments'] - $totals['receipts'], 2) : null;

            return [
                'success'        => true,
                'data'           => $data,
                'opening'        => $opening,
                'totals'         => $totals,
                'reconciliation' => $this->reconciliation(),
                'filters'        => $f,
            ];
        } catch (\Throwable $e) {
            return $this->failure('ledger', $e);
        }
    }

    // ═══ SQL ══════════════════════════════════════════════════════════════════════════════

    /** Every live fund_tracking record with its type code (SARO, NCA, TRUST FUND, OR … — '_' read as a space), date, program. */
    private function recSql(): string
    {
        return "SELECT ft.id, ft.parent_id, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.saro_id, ft.description, ft.purpose,
                       ft.agency_name, ft.dv_id, COALESCE(ft.date, ft.created_at::date) AS doc_date,
                       UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) AS type_code,
                       sp.program_code, pr.program_name
                  FROM {$this->tFt} ft
                  LEFT JOIN {$this->tType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                  LEFT JOIN {$this->tSubProg} sp ON sp.sub_program_code = ft.sub_program
                  LEFT JOIN {$this->tProg} pr ON pr.program_code = sp.program_code
                 WHERE ft.deleted_at IS NULL";
    }

    /**
     * The RELEASED vouchers that reach a fund through an RFA / LAA and not a SARO: one row per (voucher, fiscal year, program, fund key)
     * with that group's share of the voucher's gross (StatusOfFundService::loadRfaDisbursed(), kept per voucher).
     */
    private function rfaShareSql(): string
    {
        $key = StatusOfFundService::sourceKeyCaseSql();

        return "SELECT a.dv_id, br.fiscal_yr, brpg.program_code, pg.program_name, {$key} AS source_key,
                       SUM(COALESCE(dv.gross_amount, 0) * e.amount / NULLIF(tot.total, 0)) AS amount
                  FROM {$this->tEarmark} e
                  JOIN {$this->tAlloc} a ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
                  JOIN {$this->tDv} dv ON dv.dv_id = a.dv_id
                  JOIN {$this->tStat} rst ON rst.id = dv.status_id AND UPPER(rst.name) = 'RELEASED'
                  JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total
                          FROM {$this->tEarmark} e2
                          JOIN {$this->tAlloc} a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
                         WHERE e2.status = 'converted' AND e2.office = 'main' AND a2.dv_id IS NOT NULL
                         GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
                  JOIN {$this->tLines} li ON li.budget_line_item_id = e.budget_line_item_id
                  JOIN {$this->tBr} br ON br.budget_reference_number = li.budget_reference_number
                  LEFT JOIN {$this->tBrProj} brpj ON brpj.budget_req_project_id = li.budget_req_project_id
                  LEFT JOIN {$this->tBrProg} brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
                  LEFT JOIN {$this->tProg} pg ON pg.program_code = brpg.program_code
                  LEFT JOIN {$this->tTof} tof ON tof.type_of_fund_id = li.type_of_fund_id
                 WHERE e.status = 'converted' AND e.office = 'main'
                   AND NOT EXISTS (SELECT 1 FROM {$this->tFt} fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL)
                 GROUP BY a.dv_id, br.fiscal_yr, brpg.program_code, pg.program_name, 5";
    }

    /**
     * One fund's rows in one shape: kind, ref_id, ref_no, parent_id, related_ref, doc_date, fiscal_yr, program_code / program_name,
     * payee, particulars, amount, gross, net, share, source (SARO | RFA for a disbursement), dv_id, jev_id / jev_no / jev_status,
     * check_no, ftla_no, pay_jev_id / pay_jev_no.
     */
    private function rowsSql(string $fund): string
    {
        $null9 = 'NULL::numeric AS gross, NULL::numeric AS net, FALSE AS share, NULL::text AS source, NULL::int AS dv_id';
        if ($fund === 'SUBSIDY') {
            $memo = "SELECT 'ALLOTMENT'::text AS kind, r.id AS ref_id, r.saro_id AS ref_no, r.parent_id, NULL::text AS related_ref, r.doc_date,
                            r.fiscal_year AS fiscal_yr, r.program_code, r.program_name, r.agency_name AS payee,
                            COALESCE(NULLIF(r.description, ''), r.purpose) AS particulars, r.amount, {$null9}, 'SARO'::text AS doc_type
                       FROM rec r WHERE r.type_code = 'SARO'";
            $receipts = "SELECT 'RECEIPT', n.id, n.saro_id, n.parent_id, s.saro_id, n.doc_date, n.fiscal_year,
                                CASE WHEN s.id IS NOT NULL THEN s.program_code ELSE n.program_code END,
                                CASE WHEN s.id IS NOT NULL THEN s.program_name ELSE n.program_name END,
                                n.agency_name, COALESCE(NULLIF(n.description, ''), n.purpose), n.amount, {$null9}, 'NCA'
                           FROM rec n LEFT JOIN rec s ON s.id = n.parent_id
                          WHERE n.type_code = 'NCA'";
            $saroDv = "SELECT 'DISBURSEMENT', dv.dv_id, dv.dv_no, s.id, s.saro_id, COALESCE(dv.treasury_released_at::date, dv.dv_date), s.fiscal_year,
                              s.program_code, s.program_name, NULL, dv.particulars, COALESCE(dv.gross_amount, 0),
                              dv.gross_amount, dv.net_amount, FALSE, 'SARO', dv.dv_id, 'DV'
                         FROM rec s
                         JOIN {$this->tDv} dv ON dv.dv_id = s.dv_id
                         JOIN {$this->tStat} rst ON rst.id = dv.status_id AND UPPER(rst.name) = 'RELEASED'
                        WHERE s.type_code = 'SARO'";
            $parts = [$memo, $receipts, $saroDv];
            $key   = 'NG';
        } else {
            $memo = "SELECT 'ALLOTMENT'::text AS kind, r.id AS ref_id, r.saro_id AS ref_no, r.parent_id, NULL::text AS related_ref, r.doc_date,
                            r.fiscal_year AS fiscal_yr, NULL::varchar AS program_code, NULL::varchar AS program_name, r.agency_name AS payee,
                            COALESCE(NULLIF(r.description, ''), r.purpose) AS particulars, r.amount, {$null9}, 'TRUST FUND'::text AS doc_type
                       FROM rec r WHERE r.type_code IN ('TRUST', 'TRUST FUND')";
            $receipts = "SELECT 'RECEIPT', o.id, o.saro_id, o.parent_id, t.saro_id, o.doc_date, o.fiscal_year, NULL, NULL,
                                o.agency_name, COALESCE(NULLIF(o.description, ''), o.purpose), o.amount, {$null9}, 'OR'
                           FROM rec o LEFT JOIN rec t ON t.id = o.parent_id
                          WHERE o.type_code = 'OR'";
            $parts = [$memo, $receipts];
            $key   = 'TRUST';
        }
        $parts[] = "SELECT 'DISBURSEMENT', dv.dv_id, dv.dv_no, NULL, NULL, COALESCE(dv.treasury_released_at::date, dv.dv_date), rs.fiscal_yr,
                           rs.program_code, rs.program_name, NULL, dv.particulars, rs.amount,
                           dv.gross_amount, dv.net_amount, ABS(rs.amount - COALESCE(dv.gross_amount, 0)) > 0.005, 'RFA', dv.dv_id, 'DV'
                      FROM rfa rs JOIN {$this->tDv} dv ON dv.dv_id = rs.dv_id
                     WHERE rs.source_key = '{$key}'";

        return "WITH rec AS ({$this->recSql()}), rfa AS ({$this->rfaShareSql()})
            SELECT u.*, COALESCE(u.payee, NULLIF(v.vendor_name, ''), dv.claimant_name) AS payee_name,
                   su.jev_id, su.jev_no, js.name AS jev_status,
                   chk.check_number AS check_no, fl.ftla_number AS ftla_no, pj.jev_id AS pay_jev_id, pj.jev_no AS pay_jev_no
              FROM (" . implode("\n UNION ALL \n", $parts) . ") u
              LEFT JOIN {$this->tDv} dv ON dv.dv_id = u.dv_id
              LEFT JOIN {$this->tVendor} v ON v.vendor_id = dv.vendor_id
              LEFT JOIN LATERAL (
                    SELECT j.jev_id, j.jev_no, j.status_id FROM {$this->tJev} j
                     WHERE j.dv_id = u.dv_id AND j.jev_type = 'SETUP' ORDER BY j.jev_id DESC LIMIT 1) su ON u.dv_id IS NOT NULL
              LEFT JOIN {$this->tStat} js ON js.id = su.status_id
              LEFT JOIN LATERAL (
                    SELECT c.check_number FROM {$this->tCheck} c
                     WHERE c.dv_id = u.dv_id AND COALESCE(c.status, '') NOT IN ('CANCELLED', 'VOIDED')
                     ORDER BY c.check_id DESC LIMIT 1) chk ON u.dv_id IS NOT NULL
              LEFT JOIN LATERAL (
                    SELECT f.ftla_number FROM {$this->tFtla} f
                     WHERE f.status <> 'CANCELLED' AND COALESCE(f.dv_numbers, '') <> ''
                       AND (E'\\n' || REPLACE(f.dv_numbers, E'\\r', '') || E'\\n') LIKE '%' || E'\\n' || dv.dv_no || E'\\n' || '%'
                     ORDER BY f.fund_transfer_id DESC LIMIT 1) fl ON u.dv_id IS NOT NULL
              LEFT JOIN LATERAL (
                    SELECT p.jev_id, p.jev_no FROM {$this->tJev} p
                     WHERE p.jev_type = 'PAYMENT' AND (p.dv_id = u.dv_id OR (p.dv_id IS NULL AND p.doc_ref_no = fl.ftla_number))
                     ORDER BY p.jev_id DESC LIMIT 1) pj ON u.dv_id IS NOT NULL";
    }

    /** The RELEASED vouchers that are on no fund ledger, whatever the year: no SARO points at them and they have no RFA / LAA. */
    private function reconciliation(): array
    {
        $r = App\ExecuteRow(
            "SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt
               FROM {$this->tDv} dv
               JOIN {$this->tStat} rst ON rst.id = dv.status_id AND UPPER(rst.name) = 'RELEASED'
              WHERE NOT EXISTS (SELECT 1 FROM {$this->tAlloc} a WHERE a.dv_id = dv.dv_id AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA'))
                AND NOT EXISTS (SELECT 1 FROM {$this->tFt} fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL)",
            'DB'
        ) ?: [];

        return ['unlinked_count' => (int) ($r['c'] ?? 0), 'unlinked' => round((float) ($r['amt'] ?? 0), 2)];
    }

    // ═══ Helpers ══════════════════════════════════════════════════════════════════════════

    private function shape(array $r, float $allot, float $in, float $out, float $balance): array
    {
        $int = fn ($v) => $v !== null ? (int) $v : null;
        $bool = fn ($v) => $v === true || $v === 't' || $v === 1 || $v === '1';

        return [
            'kind'         => $r['kind'],
            'doc_type'     => $r['doc_type'],
            'ref_id'       => $int($r['ref_id']),
            'ref_no'       => $r['ref_no'],
            'parent_id'    => $int($r['parent_id']),
            'related_ref'  => $r['related_ref'],
            'date'         => $r['doc_date'],
            'fiscal_yr'    => $int($r['fiscal_yr']),
            'program_code' => $r['program_code'],
            'program_name' => $r['program_name'],
            'payee'        => $r['payee_name'],
            'particulars'  => $r['particulars'],
            'allotment'    => round($allot, 2),
            'receipt'      => round($in, 2),
            'disbursement' => round($out, 2),
            'balance'      => round($balance, 2),
            'gross'        => $r['gross'] !== null ? round((float) $r['gross'], 2) : null,
            'net'          => $r['net'] !== null ? round((float) $r['net'], 2) : null,
            'share'        => $bool($r['share']),
            'source'       => $r['source'],
            'dv_id'        => $int($r['dv_id']),
            'jev_id'       => $int($r['jev_id']),
            'jev_no'       => $r['jev_no'],
            'jev_status'   => $r['jev_status'],
            'check_no'     => $r['check_no'],
            'ftla_no'      => $r['ftla_no'],
            'pay_jev_id'   => $int($r['pay_jev_id']),
            'pay_jev_no'   => $r['pay_jev_no'],
        ];
    }

    private function matches(array $r, string $kw): bool
    {
        foreach (['ref_no', 'related_ref', 'payee_name', 'particulars', 'program_name', 'jev_no', 'check_no', 'ftla_no', 'pay_jev_no'] as $k) {
            if ($r[$k] !== null && str_contains(mb_strtolower((string) $r[$k]), $kw)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(array $f): array
    {
        $date = function ($v): string {
            $v = substr(trim((string) $v), 0, 10);
            $d = \DateTime::createFromFormat('Y-m-d', $v);

            return $d && $d->format('Y-m-d') === $v ? $v : '';
        };
        $fund = strtoupper(trim((string) ($f['fund'] ?? '')));
        $prog = trim((string) ($f['program_code'] ?? ''));

        return [
            'fund'          => isset(self::FUNDS[$fund]) ? $fund : '',
            'fiscal_year'   => (int) ($f['fiscal_year'] ?? 0) ?: null,
            'date_from'     => $date($f['date_from'] ?? ''),
            'date_to'       => $date($f['date_to'] ?? ''),
            'program_code'  => preg_match('/^[\w.\- ]{1,50}$/u', $prog) ? $prog : '',
            'trust_fund_id' => (int) ($f['trust_fund_id'] ?? 0) ?: null,
            'q'             => mb_substr(trim((string) ($f['q'] ?? '')), 0, 100),
        ];
    }

    /** A plain Postgres '...' literal (only the single quote doubled — same as FtlaService::str()). */
    private function str(string $v): string
    {
        return "'" . str_replace("'", "''", $v) . "'";
    }

    private function failure(string $what, \Throwable $e): array
    {
        App\LogError("SpecialProgramFundLedgerService::{$what} " . $e->getMessage());

        return ['success' => false, 'message' => 'Could not load the fund ledger.', 'httpCode' => 500];
    }
}
