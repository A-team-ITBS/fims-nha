<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Treasury Reports — backs app/pages/treasury-reports-page.php. Ported from TREASURY's
 * disbursementreports.php / DisbursementReportsServices.php, trimmed to only the 3 report
 * types actually needed here (the other 5 TREASURY types — Report of Disbursements, Report
 * of Checks, CDM, RAF, Cash Position — were ported in an earlier pass and then dropped by
 * request; see git history if they're ever needed again):
 *
 *   ckdr    Check Disbursement Record         fims.check_register (+ check_releases for Date
 *                                             Released, + disbursement_vouchers for Nature
 *                                             of Payment, joined on dv_no = voucher_reference)
 *   radai   Report of Advice to Debit Account fims.fund_transfers
 *   drftla  Disbursement Record thru FTLA     fims.fund_transfers
 *
 * NOT ported (no backing table/column in this schema — stubbed, clearly labeled, never
 * silently guessed, same as CashPositionReportsService's own docblock):
 *   - shared.fund_sources: this project has no such lookup table. The "Fund Source" filter/
 *     column on RADAI/DRFTLA reads fims.bank_accounts.fund_source (plain text) instead of
 *     TREASURY's fund_source_id -> shared.fund_sources join.
 *   - CkDR's "Deposit Made / Debit Memo" column: a cash-deposit/debit-memo ledger this
 *     project has no equivalent of (fims.check_register tracks blank check STOCK, not cash
 *     deposits) — always blank, never guessed.
 *
 * No PDF generation is ported — app/pages/treasury-reports-page.php renders the official
 * report template inline and prints it via the browser (window.print()), not Dompdf.
 */
class TreasuryReportsService
{
    private string $tableBank          = 'fims.bank_accounts';
    private string $tableCheckRegister = 'fims.check_register';
    private string $tableCheckReleases = 'fims.check_releases';
    private string $tableDv            = 'fims.disbursement_vouchers';
    private string $tableFt            = 'fims.fund_transfers';
    private string $tableCashPosition  = 'fims.cash_position';

    /** transfer_type values TREASURY recognizes as "in-flight to Released" for RADAI/DRFTLA. */
    private const FTLA_RELEASED_STATUSES = "'VALIDATED', 'TRANSMITTED', 'APPROVED'";
    private const FTLA_RELEASED_STATUSES_DRFTLA = "'VALIDATED', 'TRANSMITTED', 'APPROVED', 'COMPLETED'";

    // ── small SQL helpers (same shape as every other service in this project) ──

    private function str(mixed $v): string
    {
        return "'" . str_replace("'", "''", trim((string) $v)) . "'";
    }

    private function ok(array $data): string
    {
        return json_encode(['success' => true, 'data' => $data]);
    }

    // ══════════════════════════════════════════════════════
    // LOOKUPS (filter dropdowns)
    // ══════════════════════════════════════════════════════

    public function getLookups(): array
    {
        $banks = App\ExecuteRowsAssociative(
            "SELECT bank_account_id, account_name, account_number, bank_name, fund_source
             FROM {$this->tableBank} WHERE is_active = TRUE ORDER BY bank_name, account_name",
            'DB'
        ) ?: [];
        $series = App\ExecuteRowsAssociative(
            "SELECT DISTINCT bank_account_id, check_series FROM {$this->tableCheckRegister}
             WHERE check_series IS NOT NULL AND check_series <> '' ORDER BY check_series",
            'DB'
        ) ?: [];

        return ['success' => true, 'data' => ['banks' => $banks, 'series' => $series]];
    }

    // ══════════════════════════════════════════════════════
    // DATE RANGE / PERIOD HELPERS (mirrors TREASURY's _resolveDateRange/_quarterRange)
    // ══════════════════════════════════════════════════════

    private function quarterRange(int $quarter, int $year): array
    {
        $quarter = max(1, min(4, $quarter ?: 1));
        $startMonth = ($quarter - 1) * 3 + 1;
        $from = sprintf('%04d-%02d-01', $year, $startMonth);
        $to   = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $startMonth + 2)));

        return [$from, $to];
    }

    private function resolveDateRange(array $p): array
    {
        $period = strtolower(trim((string) ($p['period'] ?? 'daily')));
        $year   = (int) ($p['year'] ?? date('Y'));
        $today  = date('Y-m-d');

        switch ($period) {
            case 'weekly':
                $from = date('Y-m-d', strtotime('monday this week'));

                return [$from, $today];
            case 'monthly':
                $month = (int) ($p['month'] ?? date('n'));

                return [sprintf('%04d-%02d-01', $year, $month), date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $year, $month)))];
            case 'quarterly':
                return $this->quarterRange((int) ($p['quarter'] ?? 1), $year);
            case 'yearly':
                return [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)];
            case 'custom':
                $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['from'] ?? '')) ? $p['from'] : $today;
                $to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['to'] ?? ''))   ? $p['to']   : $today;

                return [$from, $to];
            default: // daily
                return [$today, $today];
        }
    }

    // ══════════════════════════════════════════════════════
    // DISPATCHER
    // ══════════════════════════════════════════════════════

    public function generate(array $params): string
    {
        $report = strtolower(trim((string) ($params['report'] ?? '')));
        try {
            $result = match ($report) {
                'ckdr'   => $this->reportCkdr($params),
                'radai'  => $this->reportRadai($params),
                'drftla' => $this->reportDrftla($params),
                default  => null,
            };
            if ($result === null) {
                return json_encode(['success' => false, 'message' => "Unknown report type \"{$report}\"."]);
            }

            return $this->ok($result);
        } catch (\Exception $e) {
            App\LogError('TreasuryReportsService::generate ' . $e->getMessage());

            return json_encode(['success' => false, 'message' => 'Failed to generate the report.']);
        }
    }

    // ══════════════════════════════════════════════════════
    // CHECK DISBURSEMENT RECORD (CkDR)
    // ══════════════════════════════════════════════════════

    private function reportCkdr(array $p): array
    {
        [$from, $to] = $this->resolveDateRange($p);
        $where = ["cr.entry_date BETWEEN {$this->str($from)} AND {$this->str($to)}"];
        if (!empty($p['bank'])) {
            $where[] = 'cr.bank_account_id = ' . (int) $p['bank'];
        }
        if (!empty($p['check_no'])) {
            $kw = $this->str($p['check_no']);
            $where[] = "(cr.check_number = {$kw} OR cr.voucher_reference = {$kw})";
        }
        if (!empty($p['series'])) {
            $where[] = 'cr.check_series = ' . $this->str($p['series']);
        }

        $rows = App\ExecuteRowsAssociative(
            "SELECT cr.entry_date, cr.check_series, cr.check_number, cr.payee_name,
                    ba.account_name AS bank_account, ba.account_number, ba.bank_name,
                    cr.voucher_reference AS dv_number, cr.amount, cr.current_status AS status, cr.entry_type,
                    rel.release_date, dv.particulars AS nature_of_payment
             FROM {$this->tableCheckRegister} cr
             LEFT JOIN {$this->tableBank} ba ON ba.bank_account_id = cr.bank_account_id
             LEFT JOIN LATERAL (
                 -- check_register.check_id is only a loose pointer to fims.checks (see that
                 -- table's own docblock) — present once this check has actually been prepared,
                 -- which is also the only time it could have a release date at all.
                 SELECT release_date FROM {$this->tableCheckReleases}
                 WHERE check_id = cr.check_id ORDER BY release_id DESC LIMIT 1
             ) rel ON TRUE
             LEFT JOIN {$this->tableDv} dv ON dv.dv_no = cr.voucher_reference
             WHERE " . implode(' AND ', $where) . '
             ORDER BY cr.entry_date ASC, cr.check_number',
            'DB'
        ) ?: [];

        $beginningBalance = (float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(amount), 0) FROM {$this->tableCheckRegister}
             WHERE entry_date < {$this->str($from)}" . (!empty($p['bank']) ? ' AND bank_account_id = ' . (int) $p['bank'] : '') . "
               AND UPPER(current_status) IN ('ISSUED', 'ENCASHED', 'OUTSTANDING')",
            'DB'
        );

        $released = array_sum(array_map(fn ($r) => in_array(strtoupper($r['status']), ['ISSUED', 'ENCASHED', 'OUTSTANDING'], true) ? (float) $r['amount'] : 0, $rows));
        $unreleased = array_sum(array_map(fn ($r) => (float) $r['amount'], $rows)) - $released;

        return [
            'report_format' => 'ckdr',
            'rows'          => $rows,
            'beginning_balance' => $beginningBalance,
            'summary'       => ['total_count' => count($rows), 'total_amount' => array_sum(array_map(fn ($r) => (float) $r['amount'], $rows)), 'released' => $released, 'unreleased' => $unreleased],
        ];
    }

    // ══════════════════════════════════════════════════════
    // REPORT OF ADVICE TO DEBIT ACCOUNT (RADAI)
    // ══════════════════════════════════════════════════════

    private function reportRadai(array $p): array
    {
        return $this->reportFtlaAdvice($p, self::FTLA_RELEASED_STATUSES, 'radai');
    }

    // ══════════════════════════════════════════════════════
    // DISBURSEMENT RECORD THRU FTLA (DRFTLA)
    // ══════════════════════════════════════════════════════

    private function reportDrftla(array $p): array
    {
        return $this->reportFtlaAdvice($p, self::FTLA_RELEASED_STATUSES_DRFTLA, 'drftla');
    }

    /** RADAI and DRFTLA share the same query shape — only the eligible statuses and output format differ. */
    private function reportFtlaAdvice(array $p, string $statusesSql, string $format): array
    {
        [$from, $to] = $this->resolveDateRange($p);
        $where = ["ft.transfer_date BETWEEN {$this->str($from)} AND {$this->str($to)}", "ft.status IN ({$statusesSql})"];
        if (!empty($p['bank'])) {
            $where[] = 'ft.from_bank_account_id = ' . (int) $p['bank'];
        }
        if (!empty($p['fund'])) {
            $where[] = 'fb.fund_source ILIKE ' . $this->str('%' . $p['fund'] . '%');
        }

        $cols = "ft.transfer_date, ft.ftla_number, ft.status,
                 fb.account_name AS from_account, fb.account_number AS from_account_no, fb.bank_name AS from_bank,
                 tb.account_name AS to_account, fb.fund_source AS fund_source_name,
                 ft.transfer_amount AS amount, ft.purpose, ft.dv_numbers";
        if ($format === 'drftla') {
            $cols .= ', ft.validated_date';
        }

        $rows = App\ExecuteRowsAssociative(
            "SELECT {$cols}
             FROM {$this->tableFt} ft
             LEFT JOIN {$this->tableBank} fb ON fb.bank_account_id = ft.from_bank_account_id
             LEFT JOIN {$this->tableBank} tb ON tb.bank_account_id = ft.to_bank_account_id
             WHERE " . implode(' AND ', $where) . '
             ORDER BY ft.transfer_date ASC, ft.ftla_number ASC',
            'DB'
        ) ?: [];

        // "YYYY-MM-NNNN" — same derivation as TREASURY's own reportRadai()/reportDrftla(): the
        // running count of eligible transfers in that calendar month, zero-padded to 4 digits.
        // Purely a cosmetic report number, not a DB sequence — re-running the same month later
        // (once more transfers exist) can shift it.
        $monthCount = (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableFt}
             WHERE DATE_TRUNC('month', transfer_date) = DATE_TRUNC('month', {$this->str($from)}::date)
               AND status IN ({$statusesSql})",
            'DB'
        );
        $reportNo = $rows ? date('Y-m', strtotime($from)) . '-' . str_pad((string) $monthCount, 4, '0', STR_PAD_LEFT) : '';

        // DRFTLA's running "Bank Balance" column needs a starting point — only computable when
        // scoped to one bank account (fims.cash_position has no cross-account rollup concept).
        $beginningBalance = 0.0;
        if ($format === 'drftla' && !empty($p['bank'])) {
            $beginningBalance = (float) App\ExecuteScalar(
                "SELECT closing_balance FROM {$this->tableCashPosition}
                 WHERE bank_account_id = " . (int) $p['bank'] . " AND position_date < {$this->str($from)}
                 ORDER BY position_date DESC LIMIT 1",
                'DB'
            );
        }

        return [
            'report_format' => $format,
            'report_no'     => $reportNo,
            'first_serial'  => $rows ? $rows[0]['ftla_number'] : '',
            'last_serial'   => $rows ? $rows[count($rows) - 1]['ftla_number'] : '',
            'beginning_balance' => $beginningBalance,
            'rows'          => $rows,
            'summary'       => ['total_count' => count($rows), 'total_amount' => array_sum(array_map(fn ($r) => (float) $r['amount'], $rows))],
        ];
    }
}
