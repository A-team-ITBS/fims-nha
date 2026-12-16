<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Remittance List (Deductions) — page app/pages/remittance-list-page.php (Reports menu), route app/routes/remittance_list.php.
 *
 * A list of what approved disbursement vouchers WITHHELD, one row per deduction line / ATC line, so Accounting can
 * see what is owed to BIR and others. It reads the tables the voucher form already fills:
 *   - fims.disbursement_voucher_deductions  (Retention, Advance Recoupment, Penalty Tax, VAT = Withholding VAT, Other)
 *   - fims.disbursement_voucher_atc_lines   (ATC withholding tax / EWT)
 *
 * A voucher is listed from FOR_TREASURY on: that is when Accounting's approval posts its journal entry, so the amounts have become
 * real payables (Due to BIR …). It stays through RELEASED. A cancelled / rejected / not-yet-approved voucher is not listed.
 *   remit_status  WITHHELD      the voucher is approved but its payment has not been released yet
 *                 READY         the voucher is RELEASED — the amount can now be remitted
 *                 IN_DV         a Remittance DV includes it and is still in process
 *                 REMITTED      that Remittance DV was RELEASED
 *                 NOT_REMITTED  Retention (held for the contractor) and Advance Recoupment (an advance recovered): not paid to an agency
 *
 * Remittance DV — ONE per MONTH for ALL the BIR taxes (EWT · Withholding VAT · Percentage Tax together, every vendor — Penalty Tax is not one), the way Accounting pays
 * BIR ("Remittance of Withholding Taxes withheld for the month of …"): every RELEASED voucher whose check is dated in that month (its DV date, until a check is prepared) and whose withholding is not in a
 * Remittance DV yet goes into it. The page has a month filter, a summary of the month's remittance (fetchSummary(): per tax, and per rate under
 * it) and a single "Create DV" button; it opens the Voucher page's new-DV form filled by dvData() — claimant BIR (every one of these taxes
 * is posted to a BIR payable: Due to BIR / Value Added Tax Payable), the month's total, the breakdown by tax and rate (1% / 2% / 5% / 10% / 15% …)
 * in the particulars, the entry Dr each liability account / Cr Accounts Payable — and shows the vendor-by-vendor schedule under it. There is no
 * vendor or tax to pick: everything of the month that can be remitted is in the one DV.
 * The DV has NO FMD step (nothing to obligate — the vouchers already did): DisbursementVoucherService sends it from Draft straight to Accounting.
 * Saving the DV links the vouchers (fims.dv_deduction_remittances, one row per voucher + tax); DisbursementVoucherService calls
 * validateLink() / syncLink() then, and releaseDv() when the DV is cancelled or deleted. Same pattern as the payroll remittance DV
 * (DeductionRemittanceService). A voucher released after the DV was made goes into a follow-up DV for that month.
 *
 * The voucher form's VAT deduction line (Section B — Inclusive or Exclusive) is NOT listed: it is already booked to 2-02-01-120 Value Added Tax Payable on the voucher
 * itself. Withholding VAT reaches this page only through an ATC line whose code is a withholding-VAT code (fims.atc_codes tax_type WG — WV010, WV020 …).
 *
 * Payroll deductions (PAYROLL_GSIS …) are left out: they belong to the payroll Deductions & Remittances page
 * (DeductionRemittanceService), which builds its own list from the imported payroll — so the Payroll column of the paper form is not here.
 */
class RemittanceListService
{
    private string $tDv       = 'fims.disbursement_vouchers';
    private string $tDed      = 'fims.disbursement_voucher_deductions';
    private string $tType     = 'fims.deduction_types';
    private string $tAtcLine  = 'fims.disbursement_voucher_atc_lines';
    private string $tAtc      = 'fims.atc_codes';
    private string $tStatus   = 'fims.settings_status';
    private string $tCoa      = 'fims.chart_of_accounts';
    private string $tLink     = 'fims.dv_deduction_remittances';

    private const LISTED_STATUSES = ['FOR_TREASURY', 'RELEASED'];
    // filter values: row type (EWT = an ATC line) / agency / remit status
    private const TYPES    = ['EWT', 'VAT', 'PENALTY_TAX', 'RETENTION', 'RECOUPMENT', 'OTHER'];
    private const AGENCIES = ['BIR' => 'BIR', 'OTHER' => 'Other payables', 'RETAINED' => 'Held for the contractor', 'INTERNAL' => 'Internal (advance recovery)'];
    private const STATUSES = ['WITHHELD', 'READY', 'IN_DV', 'REMITTED', 'NOT_REMITTED'];

    // What the monthly Remittance DV pays — all of these together (the BIR taxes; Retention / Recoupment are not paid to an agency, Other has no known payee).
    // Penalty Tax is NOT one of them: it stays on its voucher (Section C) and is not on Accounting's remittance schedule (the REMITTANCE LIST workbook:
    // EWT · Withholding VAT · Percentage Tax only), so it is in neither the page's total nor the DV's amount.
    public const REMIT_TYPES = ['EWT' => 'Withholding Tax (EWT)', 'VAT' => 'Withholding VAT'];
    // "Remittance of … withheld for the month of …" — the DV's particulars heading per type
    private const REMIT_HEADING = ['EWT' => 'Expanded Withholding Taxes', 'VAT' => 'Withholding VAT'];
    // the Remittance DV form's "Amount to Remit" table — the same rows as the page's summary of taxes withheld: the tax's short name
    private const REMIT_LABELS  = ['EWT' => 'EWT', 'VAT' => 'VAT'];
    private const RATE_ROWS     = [1, 2, 5, 10, 15]; // the rate rows the paper EWT remittance lists even when empty
    private const BIR_PAYEE     = 'Bureau of Internal Revenue (BIR)';
    private const AP_ACCOUNT    = '2-01-01-010'; // Accounts Payable — what the Remittance DV credits, like every other DV (Treasury's payment JEV, made when the check is prepared, debits it and credits Cash in Bank: GeneralLedgerService::createPaymentJev())
    private const DUE_ACCOUNT   = ['EWT' => '2-02-01-010', 'VAT' => '2-02-01-120']; // used when a line carries no account
    private const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    // Who may create, edit and submit the monthly Remittance DV: Accounting Department staff (uac.users.rc_id 012) and the superadmin — the same rule as
    // the payroll remittance DV (DeductionRemittanceService::DV_RCS). It is not an Originating DV (no RFA, no vendor, pays every office's withholding at once).
    // Viewing the page and its lists is open to every level that has the page's permission.
    public const DV_RCS   = ['012'];
    public const DENY_MSG = 'Only Accounting Department staff can create, edit or submit a remittance DV.';

    /** True when the signed-in user may create / edit / submit the Remittance DV (Accounting Department, or a superadmin). */
    public function canCreateDv(): bool
    {
        $s = GlobalService::getUserRcScope();

        return $s['is_admin'] || in_array($s['rc_id'] ?? null, self::DV_RCS, true);
    }

    // Who pays BIR: Treasury (uac.users.rc_id 014) — same as the payroll remittance's "Remit" (DeductionRemittanceService::RC_TREASURY). Treasury or Accounting may file the
    // receipt of a Remittance DV that was released some other way (recordReceipt()). A superadmin may do both.
    public const RC_TREASURY = '014';
    public const RECEIPT_RCS = ['014', '012'];

    /**
     * Set to true by remit() while it posts the payment entry. GeneralLedgerService::createPaymentJev() refuses to settle a Remittance DV any other way
     * (a check prepared in Check Preparation): a Remittance DV is paid by bank transfer through remit(), which files BIR's receipt and proof with it.
     */
    public static bool $remitting = false;

    /** True when the signed-in user may remit the Remittance DV to BIR (Treasury, or a superadmin). */
    public function canRemit(): bool
    {
        $s = GlobalService::getUserRcScope();

        return $s['is_admin'] || ($s['rc_id'] ?? null) === self::RC_TREASURY;
    }

    /** True when the signed-in user may file the receipt of an already-released Remittance DV (Treasury, Accounting or a superadmin). */
    public function canRecordReceipt(): bool
    {
        $s = GlobalService::getUserRcScope();

        return $s['is_admin'] || in_array($s['rc_id'] ?? null, self::RECEIPT_RCS, true);
    }

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    /**
     * The date a voucher's tax counts as withheld — the month it is listed, filed and remitted under: the date of its check (the latest check that is not cancelled /
     * voided / spoiled; the check's date, else the day it was prepared), because the tax is withheld when the supplier is PAID, as the workbook's own month is the
     * check's. Until a check is prepared the DV date stands in (a voucher still at FOR_TREASURY can move to the check's month once its check is prepared).
     * $a = the alias of the row with dv_id, dv_no and dv_date.
     */
    private function payDateSql(string $a): string
    {
        return "COALESCE((SELECT COALESCE(c.check_date, c.prepared_at::date) FROM fims.checks c
                           WHERE (c.dv_id = {$a}.dv_id OR c.dv_number = {$a}.dv_no) AND upper(c.status) NOT IN ('CANCELLED', 'VOIDED', 'SPOILED')
                           ORDER BY c.check_id DESC LIMIT 1), {$a}.dv_date)";
    }

    /**
     * Every deduction / ATC line of a listed voucher, with the columns the page shows. type_code is the deduction type's code, or
     * 'EWT' for an ATC line; agency and remit_status are derived from it (see the class comment).
     */
    private function itemsSql(): string
    {
        $listed = implode(', ', array_map(fn ($s) => $this->str($s), self::LISTED_STATUSES));

        $deductions = "SELECT dv.dv_id, dv.dv_no, dv.dv_date, dv.fiscal_yr, dv.claimant_name, st.name AS dv_status,
                              dv.gross_amount AS dv_gross, dv.net_amount AS dv_net,
                              d.line_number AS line_no, 'DEDUCTION' AS source, dt.code AS type_code,
                              CASE WHEN dt.code = 'VAT' THEN 'Withholding VAT' ELSE dt.name END AS type_name,
                              NULL::varchar AS atc_code, d.rate AS rate, d.gross_amount AS base, d.deduction_amount AS amount,
                              COALESCE(dt.account_code, d.account_code) AS account_code, NULL::varchar AS payee_tin
                         FROM {$this->tDed} d
                         JOIN {$this->tType} dt ON dt.deduction_type_id = d.deduction_type_id
                         JOIN {$this->tDv} dv ON dv.dv_id = d.dv_id
                         JOIN {$this->tStatus} st ON st.id = dv.status_id
                        WHERE st.name IN ({$listed}) AND d.deduction_amount > 0 AND dt.code NOT LIKE 'PAYROLL\\_%'
                          AND dt.code <> 'VAT'";   // the voucher form's VAT deduction line (Inclusive or Exclusive) is already booked to 2-02-01-120 Value Added Tax Payable: it is not remitted from this page

        $atc = "SELECT dv.dv_id, dv.dv_no, dv.dv_date, dv.fiscal_yr, dv.claimant_name, st.name AS dv_status,
                       dv.gross_amount AS dv_gross, dv.net_amount AS dv_net,
                       1000 + l.line_number AS line_no, 'ATC' AS source, 'EWT' AS type_code, 'ATC Withholding Tax' AS type_name,
                       l.atc_code AS atc_code, l.rate AS rate, l.tax_base AS base, l.withholding_tax AS amount,
                       ac.account_code AS account_code, NULL::varchar AS payee_tin
                  FROM {$this->tAtcLine} l
                  JOIN {$this->tAtc} ac ON ac.atc_code = l.atc_code
                  JOIN {$this->tDv} dv ON dv.dv_id = l.dv_id
                  JOIN {$this->tStatus} st ON st.id = dv.status_id
                 WHERE st.name IN ({$listed}) AND l.withholding_tax > 0";

        // the Remittance DV (if any) paying each (voucher, type) — see fims.dv_deduction_remittances
        $links = $this->linkTableReady()
            ? "SELECT l.source_dv_id, l.type_key, l.remit_dv_id, rdv.dv_no AS remit_dv_no, rst.name AS remit_dv_status
                 FROM {$this->tLink} l
                 JOIN {$this->tDv} rdv ON rdv.dv_id = l.remit_dv_id
                 JOIN {$this->tStatus} rst ON rst.id = rdv.status_id"
            : 'SELECT NULL::integer AS source_dv_id, NULL::varchar AS type_key, NULL::integer AS remit_dv_id, NULL::varchar AS remit_dv_no, NULL::varchar AS remit_dv_status WHERE FALSE'; // table script not run yet

        return "SELECT y.*, coa.account_title,
                       CASE WHEN y.type_code IN ('EWT', 'VAT', 'PENALTY_TAX') THEN 'BIR'
                            WHEN y.type_code = 'RETENTION'  THEN 'RETAINED'
                            WHEN y.type_code = 'RECOUPMENT' THEN 'INTERNAL'
                            ELSE 'OTHER' END AS agency,
                       CASE WHEN y.type_code IN ('RETENTION', 'RECOUPMENT') THEN 'NOT_REMITTED'
                            WHEN rl.remit_dv_status = 'RELEASED' THEN 'REMITTED'
                            WHEN rl.remit_dv_id IS NOT NULL THEN 'IN_DV'
                            WHEN y.dv_status = 'RELEASED' THEN 'READY'
                            ELSE 'WITHHELD' END AS remit_status,
                       rl.remit_dv_id, rl.remit_dv_no, rl.remit_dv_status,
                       {$this->payDateSql('y')} AS pay_date
                  FROM (SELECT x.*,
                               CASE WHEN x.type_code NOT IN ('EWT', 'VAT', 'PENALTY_TAX', 'RETENTION', 'RECOUPMENT') THEN 'OTHER' ELSE x.type_code END AS type_key
                          FROM ({$deductions} UNION ALL {$atc}) x) y
                  LEFT JOIN {$this->tCoa} coa ON coa.account_code = y.account_code
                  LEFT JOIN ({$links}) rl ON rl.source_dv_id = y.dv_id AND rl.type_key = y.type_key";
    }

    /** WHERE over itemsSql()'s columns for the page's filters (all optional, all whitelisted / quoted). */
    private function whereSql(array $f): string
    {
        $where = ['1 = 1'];
        $bounds = $this->periodBounds(trim((string) ($f['period'] ?? '')));
        if (!$bounds && ctype_digit((string) ($f['fiscal_yr'] ?? ''))) {   // a month already says its year
            $where[] = 'EXTRACT(YEAR FROM i.pay_date)::int = ' . (int) $f['fiscal_yr'];
        }
        if ($bounds) {   // the month filter: the date of the voucher's check (its DV date until the check is prepared), 'YYYY-MM'
            $where[] = 'i.pay_date >= ' . $this->str($bounds[0]) . ' AND i.pay_date < ' . $this->str($bounds[1]);
        }
        $type = strtoupper(trim((string) ($f['type'] ?? '')));
        if (in_array($type, self::TYPES, true)) {
            $where[] = 'i.type_key = ' . $this->str($type);
        }
        $agency = strtoupper(trim((string) ($f['agency'] ?? '')));
        if (isset(self::AGENCIES[$agency])) {
            $where[] = 'i.agency = ' . $this->str($agency);
        }
        $status = strtoupper(trim((string) ($f['status'] ?? '')));
        if (in_array($status, self::STATUSES, true)) {
            $where[] = 'i.remit_status = ' . $this->str($status);
        }
        $search = trim((string) ($f['search'] ?? ''));
        if ($search !== '') {
            $kw      = App\QuotedValue('%' . $search . '%', App\DataType::STRING, 'DB');
            $where[] = "(i.dv_no ILIKE {$kw} OR i.claimant_name ILIKE {$kw} OR i.atc_code ILIKE {$kw} OR i.type_name ILIKE {$kw} OR i.account_code ILIKE {$kw})";
        }

        return implode(' AND ', $where);
    }

    /** Totals over every line matching the filters: [summary, by_type]. Shared by the flat and the per-voucher list. */
    private function totals(string $items, string $whereSql): array
    {
        $summary = App\ExecuteRow(
            "SELECT COUNT(*) AS lines, COUNT(DISTINCT i.dv_id) AS vouchers,
                    COALESCE(SUM(i.amount), 0) AS total,
                    COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'READY'), 0)        AS ready,
                    COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'WITHHELD'), 0)     AS withheld,
                    COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'IN_DV'), 0)        AS in_dv,
                    COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'REMITTED'), 0)     AS remitted,
                    COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'NOT_REMITTED'), 0) AS not_remitted
               FROM ({$items}) i WHERE {$whereSql}",
            'DB'
        ) ?: [];
        $byType = App\ExecuteRows(
            "SELECT i.type_key, MIN(i.type_name) AS type_name, COUNT(*) AS lines, COALESCE(SUM(i.amount), 0) AS amount
               FROM ({$items}) i WHERE {$whereSql} GROUP BY i.type_key ORDER BY amount DESC",
            'DB'
        ) ?: [];

        return [$summary, $byType];
    }

    /**
     * Status of a voucher as a whole from its summed lines (see fetchByDv()): READY while anything is left to remit on a RELEASED voucher,
     * WITHHELD before release, IN_DV / REMITTED once everything remittable is in a Remittance DV, NOT_REMITTED when nothing is remittable.
     */
    private function voucherStatus(array $v): string
    {
        $ready    = (float) $v['ready'];
        $withheld = (float) $v['withheld'];
        $inDv     = (float) $v['in_dv'];
        $remitted = (float) $v['remitted'];
        if ($ready + $withheld + $inDv + $remitted <= 0) {
            return 'NOT_REMITTED';
        }

        return $ready > 0 ? 'READY' : ($withheld > 0 ? 'WITHHELD' : ($inDv > 0 ? 'IN_DV' : 'REMITTED'));
    }

    /**
     * The same lines grouped per voucher: one entry per voucher having at least one matching line (newest first, paginated BY VOUCHER),
     * each with the voucher's gross / net, the total and the ready / awaiting / in-DV / remitted / not-remitted parts of its matching lines,
     * a status for the voucher as a whole, and its matching lines under `items`. Totals (summary / by_type) are over every matching line.
     */
    public function fetchByDv(int $page = 1, int $limit = 15, array $filters = []): array
    {
        try {
            $items    = $this->itemsSql();
            $whereSql = $this->whereSql($filters);
            [$summary, $byType] = $this->totals($items, $whereSql);

            $limit = max(1, min(100, $limit));
            $page  = max(1, $page);
            $total = (int) ($summary['vouchers'] ?? 0);

            $vouchers = App\ExecuteRows(
                "SELECT i.dv_id, MIN(i.dv_no) AS dv_no, MIN(i.dv_date) AS dv_date, MIN(i.fiscal_yr) AS fiscal_yr, MIN(i.claimant_name) AS claimant_name,
                        MIN(i.dv_status) AS dv_status, MIN(i.dv_gross) AS dv_gross, MIN(i.dv_net) AS dv_net,
                        COUNT(*) AS lines, COALESCE(SUM(i.amount), 0) AS total,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'READY'), 0)        AS ready,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'WITHHELD'), 0)     AS withheld,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'IN_DV'), 0)        AS in_dv,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'REMITTED'), 0)     AS remitted,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'NOT_REMITTED'), 0) AS not_remitted
                   FROM ({$items}) i WHERE {$whereSql}
                  GROUP BY i.dv_id ORDER BY MIN(i.dv_date) DESC, MIN(i.dv_no) DESC, i.dv_id DESC
                  LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];

            // the matching lines of just the vouchers on this page, in one query
            $lines = [];
            if ($vouchers) {
                $ids = implode(', ', array_map(fn ($v) => (int) $v['dv_id'], $vouchers));
                foreach (App\ExecuteRows("SELECT i.* FROM ({$items}) i WHERE {$whereSql} AND i.dv_id IN ({$ids}) ORDER BY i.dv_id, i.line_no", 'DB') ?: [] as $l) {
                    $lines[(int) $l['dv_id']][] = $l;
                }
            }
            foreach ($vouchers as &$v) {
                $v['status'] = $this->voucherStatus($v);
                $v['items']  = $lines[(int) $v['dv_id']] ?? [];
            }
            unset($v);

            return [
                'success'    => true,
                'data'       => $vouchers,
                'summary'    => $summary,
                'by_type'    => $byType,
                'agencies'   => self::AGENCIES,
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit))],
            ];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchByDv ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the remittance list.'];
        }
    }

    public function fetchAlls(?int $page = 1, int $limit = 15, array $filters = []): array
    {
        try {
            $items    = $this->itemsSql();
            $whereSql = $this->whereSql($filters);
            $select   = "SELECT i.* FROM ({$items}) i WHERE {$whereSql} ORDER BY i.dv_date DESC, i.dv_no DESC, i.line_no";

            [$summary, $byType] = $this->totals($items, $whereSql);

            $out = ['success' => true, 'summary' => $summary, 'by_type' => $byType, 'agencies' => self::AGENCIES];
            if ($page === null) {
                $out['data'] = App\ExecuteRows($select, 'DB') ?: [];

                return $out;
            }

            $limit  = max(1, min(200, $limit));
            $page   = max(1, $page);
            $total  = (int) ($summary['lines'] ?? 0);
            $out['data']       = App\ExecuteRows($select . ' LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit), 'DB') ?: [];
            $out['pagination'] = ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit))];

            return $out;
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchAlls ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the remittance list.'];
        }
    }

    // ═══ The month's remittance — the page's summary ════════════════════════════════════════════

    /** SQL list of the tax keys the Remittance DV pays: 'EWT', 'VAT' (a percentage-tax ATC line is filed under EWT here and told apart by formKey()). */
    private function remitKeysSql(): string
    {
        return implode(', ', array_map(fn ($k) => $this->str($k), array_keys(self::REMIT_TYPES)));
    }

    /**
     * The months that have BIR tax withheld (newest first) for the month filter: how much tax was withheld in each (`tax_total`), how much of it is
     * `ready` to remit (released, in no Remittance DV yet) and how many vouchers. The month is the date of the voucher's check (its DV date until a check is prepared). Only the year filter applies.
     */
    public function fetchPeriods(array $filters = []): array
    {
        try {
            $fy   = ctype_digit((string) ($filters['fiscal_yr'] ?? '')) ? ' AND EXTRACT(YEAR FROM i.pay_date)::int = ' . (int) $filters['fiscal_yr'] : '';
            $keys = $this->remitKeysSql();
            $rows = App\ExecuteRows(
                "SELECT to_char(i.pay_date, 'YYYY-MM') AS period, COUNT(DISTINCT i.dv_id) AS vouchers,
                        COALESCE(SUM(i.amount), 0) AS tax_total,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'READY'), 0) AS ready
                   FROM ({$this->itemsSql()}) i WHERE i.type_key IN ({$keys}){$fy}
                  GROUP BY 1 ORDER BY 1 DESC",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['period_label'] = $this->periodLabel((string) $r['period']);
                $r['vouchers']     = (int) $r['vouchers'];
                $r['tax_total']    = round((float) $r['tax_total'], 2);
                $r['ready']        = round((float) $r['ready'], 2);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchPeriods ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the months.'];
        }
    }

    /**
     * The summary of the remittance for the page's month ('period' = 'YYYY-MM'; none = every month): per BIR tax how much was withheld and where it
     * stands (`ready` = released and in no Remittance DV yet: what "Create DV" pays; `withheld` = voucher not released yet; `in_dv`; `remitted`) and,
     * under each tax, its `rates` — the READY amount per rate (what the DV will pay). Also the totals, the number of vouchers still waiting for
     * release, whether anything of the month is already in a Remittance DV (`has_remitted`) and those DVs (`dvs`). `can_remit` = a month is picked
     * and something is ready. Only the fiscal-year and month filters apply.
     */
    public function fetchSummary(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            $bounds = $this->periodBounds($period);
            $where  = "i.type_key IN ({$this->remitKeysSql()})";
            if (!$bounds && ctype_digit((string) ($filters['fiscal_yr'] ?? ''))) {
                $where .= ' AND EXTRACT(YEAR FROM i.pay_date)::int = ' . (int) $filters['fiscal_yr'];
            }
            if ($bounds) {
                $where .= ' AND i.pay_date >= ' . $this->str($bounds[0]) . ' AND i.pay_date < ' . $this->str($bounds[1]);
            } else {
                $period = '';
            }
            $items = $this->itemsSql();

            $parts = "COALESCE(SUM(i.amount), 0) AS total,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'READY'), 0)    AS ready,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'WITHHELD'), 0) AS withheld,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'IN_DV'), 0)    AS in_dv,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'REMITTED'), 0) AS remitted";

            $rateRows = App\ExecuteRows(
                "SELECT i.type_key, i.rate, COUNT(DISTINCT i.dv_id) AS vouchers, {$parts}
                   FROM ({$items}) i WHERE {$where} GROUP BY i.type_key, i.rate ORDER BY i.type_key, i.rate NULLS FIRST",
                'DB'
            ) ?: [];
            $all = App\ExecuteRow(
                "SELECT COUNT(DISTINCT i.dv_id) AS vouchers, COUNT(DISTINCT i.dv_id) FILTER (WHERE i.remit_status = 'READY') AS ready_vouchers,
                        COUNT(DISTINCT i.dv_id) FILTER (WHERE i.remit_status = 'WITHHELD') AS withheld_vouchers, {$parts}
                   FROM ({$items}) i WHERE {$where}",
                'DB'
            ) ?: [];

            $taxes = [];
            foreach (self::REMIT_TYPES as $key => $name) {
                $taxes[$key] = ['type_key' => $key, 'type_name' => $name, 'total' => 0.0, 'ready' => 0.0, 'withheld' => 0.0, 'in_dv' => 0.0, 'remitted' => 0.0, 'rates' => []];
            }
            foreach ($rateRows as $r) {
                $t = &$taxes[$r['type_key']];
                foreach (['total', 'ready', 'withheld', 'in_dv', 'remitted'] as $f) {
                    $t[$f] += (float) $r[$f];
                }
                if ((float) $r['ready'] > 0) {   // the rates of what the DV will pay
                    $t['rates'][] = ['rate' => $r['rate'] !== null && $r['rate'] !== '' ? (float) $r['rate'] : null, 'amount' => round((float) $r['ready'], 2)];
                }
                unset($t);
            }
            foreach ($taxes as &$t) {
                foreach (['total', 'ready', 'withheld', 'in_dv', 'remitted'] as $f) {
                    $t[$f] = round($t[$f], 2);
                }
            }
            unset($t);

            $dvs = [];
            foreach (App\ExecuteRows(
                "SELECT i.remit_dv_id, MAX(i.remit_dv_no) AS dv_no, MAX(i.remit_dv_status) AS status, COALESCE(SUM(i.amount), 0) AS amount
                   FROM ({$items}) i WHERE {$where} AND i.remit_dv_id IS NOT NULL GROUP BY i.remit_dv_id ORDER BY MAX(i.remit_dv_no)",
                'DB'
            ) ?: [] as $d) {
                $dvs[] = ['dv_id' => (int) $d['remit_dv_id'], 'dv_no' => $d['dv_no'], 'status' => $d['status'], 'amount' => round((float) $d['amount'], 2),
                    'receipt' => $this->receiptFor((int) $d['remit_dv_id'])];   // Treasury's proof of the payment to BIR (null until remitted)
            }

            $ready    = round((float) ($all['ready'] ?? 0), 2);
            $inDv     = round((float) ($all['in_dv'] ?? 0), 2);
            $remitted = round((float) ($all['remitted'] ?? 0), 2);

            return ['success' => true, 'data' => [
                'period'            => $period,
                'period_label'      => $period !== '' ? $this->periodLabel($period) : 'All months',
                'vouchers'          => (int) ($all['vouchers'] ?? 0),
                'ready_vouchers'    => (int) ($all['ready_vouchers'] ?? 0),
                'withheld_vouchers' => (int) ($all['withheld_vouchers'] ?? 0),
                'total'             => round((float) ($all['total'] ?? 0), 2),
                'ready'             => $ready,
                'withheld'          => round((float) ($all['withheld'] ?? 0), 2),
                'in_dv'             => $inDv,
                'remitted'          => $remitted,
                'has_remitted'      => ($inDv + $remitted) > 0,
                'taxes'             => array_values($taxes),
                'dvs'               => $dvs,
                'can_remit'         => $period !== '' && $ready > 0,   // something is ready to be paid
                'can_create'        => $this->canCreateDv(),            // and the signed-in user may create the DV (Accounting only)
                'can_treasury_remit'  => $this->canRemit(),             // Treasury (or a superadmin): the DV's "Remit" — pays BIR and releases the DV
                'can_record_receipt'  => $this->canRecordReceipt(),     // Treasury / Accounting: file the receipt of a DV that was released some other way
            ]];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchSummary ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the remittance summary.'];
        }
    }

    /**
     * The "Summary of Tax Deductions" of ONE month ('period' = 'YYYY-MM', the date of the voucher's check (its DV date until a check is prepared)) — everything behind the month's figures:
     *   totals     what the month's BIR taxes add up to, split into remitted (already in a Remittance DV, in process or paid) / ready (what the next
     *              Create DV pays) / withheld (voucher not released yet), each with its number of vouchers;
     *   by_tax     per tax (EWT · VAT): vouchers, tax base, tax withheld and the split, with its `rates` — the same figures per ATC code
     *              (with its description) and rate, the way BIR's withholding returns / alphalist are organized (a deduction line has no ATC code);
     *   by_vendor  per vendor (payee): TIN on record (`missing_tin` when a creditable ATC line needs one for the 2307 / alphalist and there is none),
     *              vouchers, each tax, the total and the split — the same people the BIR 2307s are issued to;
     *   dvs        the Remittance DVs already made for the month (number, status, vouchers, amount).
     * Same figures as the page's own summary and lists, just broken down.
     */
    public function fetchMonthDetail(string $period): array
    {
        try {
            $period = trim($period);
            $bounds = $this->periodBounds($period);
            if (!$bounds) {
                return ['success' => false, 'message' => 'Choose a month.'];
            }
            $where = "i.type_key IN ({$this->remitKeysSql()}) AND i.pay_date >= " . $this->str($bounds[0]) . ' AND i.pay_date < ' . $this->str($bounds[1]);
            $items = $this->itemsSql();
            $parts = "COALESCE(SUM(i.amount), 0) AS total,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status IN ('IN_DV', 'REMITTED')), 0) AS remitted,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'READY'), 0)    AS ready,
                      COALESCE(SUM(i.amount) FILTER (WHERE i.remit_status = 'WITHHELD'), 0) AS withheld";
            $order = "CASE i.type_key WHEN 'EWT' THEN 1 WHEN 'VAT' THEN 2 ELSE 3 END";

            $all = App\ExecuteRow(
                "SELECT COUNT(DISTINCT i.dv_id) AS vouchers,
                        COUNT(DISTINCT i.dv_id) FILTER (WHERE i.remit_status IN ('IN_DV', 'REMITTED')) AS remitted_vouchers,
                        COUNT(DISTINCT i.dv_id) FILTER (WHERE i.remit_status = 'READY')    AS ready_vouchers,
                        COUNT(DISTINCT i.dv_id) FILTER (WHERE i.remit_status = 'WITHHELD') AS withheld_vouchers, {$parts}
                   FROM ({$items}) i WHERE {$where}",
                'DB'
            ) ?: [];
            $typeRows = App\ExecuteRows(
                "SELECT i.type_key, COUNT(DISTINCT i.dv_id) AS vouchers, COALESCE(SUM(i.base), 0) AS base, {$parts}
                   FROM ({$items}) i WHERE {$where} GROUP BY i.type_key ORDER BY {$order}",
                'DB'
            ) ?: [];
            // each tax by ATC code (the way BIR's withholding returns and the quarterly alphalist are organized) — and by rate; a line without an ATC
            // code (the VAT deductions) has no code, so it is listed by rate alone
            $rateRows = App\ExecuteRows(
                "SELECT i.type_key, i.atc_code, MAX(ac.description) AS atc_description, i.rate, COUNT(DISTINCT i.dv_id) AS vouchers, COALESCE(SUM(i.base), 0) AS base, {$parts}
                   FROM ({$items}) i LEFT JOIN {$this->tAtc} ac ON ac.atc_code = i.atc_code
                  WHERE {$where} GROUP BY i.type_key, i.atc_code, i.rate ORDER BY {$order}, i.atc_code NULLS LAST, i.rate NULLS FIRST",
                'DB'
            ) ?: [];
            // each vendor (payee) with the TIN on record (the vendor's own, else the one typed on the voucher — the same rule as the BIR 2307) and whether
            // it needs one: a payee with a creditable ATC line gets a 2307 and goes on the alphalist, both of which require the payee's TIN
            $vendorRows = App\ExecuteRows(
                "SELECT COALESCE(NULLIF(btrim(MIN(i.claimant_name)), ''), '—') AS vendor, COUNT(DISTINCT i.dv_id) AS vouchers,
                        MAX(COALESCE(NULLIF(btrim(i.payee_tin), ''), NULLIF(btrim(vx.tin), ''), NULLIF(btrim(dvx.employee_no_tin), ''))) AS tin,
                        COALESCE(BOOL_OR(i.atc_code IS NOT NULL AND i.atc_code NOT ILIKE 'WV%'), FALSE) AS needs_tin,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.type_key = 'EWT'), 0)         AS ewt,
                        COALESCE(SUM(i.amount) FILTER (WHERE i.type_key = 'VAT'), 0)         AS vat, {$parts}
                   FROM ({$items}) i
                   JOIN {$this->tDv} dvx ON dvx.dv_id = i.dv_id
                   LEFT JOIN fims.vendors vx ON vx.vendor_id = dvx.vendor_id
                  WHERE {$where}
                  GROUP BY lower(btrim(COALESCE(i.claimant_name, ''))) ORDER BY SUM(i.amount) DESC, 1",
                'DB'
            ) ?: [];
            $dvRows = App\ExecuteRows(
                "SELECT i.remit_dv_id, MAX(i.remit_dv_no) AS dv_no, MAX(i.remit_dv_status) AS status, COUNT(DISTINCT i.dv_id) AS vouchers, COALESCE(SUM(i.amount), 0) AS amount
                   FROM ({$items}) i WHERE {$where} AND i.remit_dv_id IS NOT NULL GROUP BY i.remit_dv_id ORDER BY MAX(i.remit_dv_no)",
                'DB'
            ) ?: [];

            $r2   = fn ($v) => round((float) $v, 2);
            $fig  = fn (array $r) => ['vouchers' => (int) $r['vouchers'], 'total' => $r2($r['total']), 'remitted' => $r2($r['remitted']), 'ready' => $r2($r['ready']), 'withheld' => $r2($r['withheld'])];
            $byTax = [];
            foreach ($typeRows as $r) {
                $byTax[$r['type_key']] = ['type_key' => $r['type_key'], 'type_name' => self::REMIT_TYPES[$r['type_key']], 'base' => $r2($r['base']), 'rates' => []] + $fig($r);
            }
            foreach ($rateRows as $r) {
                $byTax[$r['type_key']]['rates'][] = [
                    'atc_code' => $r['atc_code'] ?: null, 'atc_description' => $r['atc_description'] ?: null,
                    'rate'     => $r['rate'] !== null && $r['rate'] !== '' ? (float) $r['rate'] : null, 'base' => $r2($r['base']),
                ] + $fig($r);
            }

            return ['success' => true, 'data' => [
                'period'       => $period,
                'period_label' => $this->periodLabel($period),
                'totals'       => $fig($all) + ['remitted_vouchers' => (int) ($all['remitted_vouchers'] ?? 0), 'ready_vouchers' => (int) ($all['ready_vouchers'] ?? 0), 'withheld_vouchers' => (int) ($all['withheld_vouchers'] ?? 0)],
                'by_tax'       => array_values($byTax),
                'by_vendor'    => array_map(function ($r) use ($r2, $fig) {
                    $tin = trim((string) $r['tin']);

                    return ['vendor' => $r['vendor'], 'tin' => $tin !== '' ? $tin : null, 'missing_tin' => $tin === '' && in_array($r['needs_tin'], [true, 't', '1', 1], true),
                            'taxes' => ['EWT' => $r2($r['ewt']), 'VAT' => $r2($r['vat'])]] + $fig($r);
                }, $vendorRows),
                'dvs'          => array_map(fn ($r) => ['dv_id' => (int) $r['remit_dv_id'], 'dv_no' => $r['dv_no'], 'status' => $r['status'], 'vouchers' => (int) $r['vouchers'], 'amount' => $r2($r['amount'])], $dvRows),
            ]];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchMonthDetail ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the summary of tax deductions.'];
        }
    }

    /**
     * The tax lines (EWT · Withholding VAT · percentage tax, every vendor) of the page's month, grouped by tax then oldest voucher first:
     * scope 'OPEN' = what the next Create DV will pay (voucher RELEASED, in no Remittance DV yet); 'REMITTED' = what is already in a Remittance DV
     * (still in process or paid); 'ALL' = both — every tax of the month's RELEASED vouchers whether or not a Remittance DV has taken it yet, which is what
     * the page's summary of taxes withheld lists so it looks the same before and after the DV is made. Each line carries `remit_dv_id` / `remit_dv_no` /
     * `remit_dv_status`. Only the fiscal-year and month filters apply.
     */
    public function fetchTaxLines(array $filters = []): array
    {
        try {
            $remitStatus = match (strtoupper(trim((string) ($filters['scope'] ?? '')))) {
                'REMITTED' => "i.remit_status IN ('IN_DV', 'REMITTED')",
                'ALL'      => "i.remit_status IN ('READY', 'IN_DV', 'REMITTED')",
                default    => "i.remit_status = 'READY'",
            };
            $where = $this->whereSql(['fiscal_yr' => $filters['fiscal_yr'] ?? '', 'period' => $filters['period'] ?? ''])
                . " AND i.type_key IN ({$this->remitKeysSql()}) AND {$remitStatus}";
            $rows = App\ExecuteRows(
                "SELECT i.* FROM ({$this->itemsSql()}) i WHERE {$where}
                  ORDER BY CASE i.type_key WHEN 'EWT' THEN 1 WHEN 'VAT' THEN 2 ELSE 3 END, i.remit_dv_no NULLS LAST, i.dv_date, i.dv_no, i.line_no",
                'DB'
            ) ?: [];
            foreach ($rows as &$r) {
                $r['form_key'] = $this->formKey($r['type_key'] ?? null, $r['atc_code'] ?? null);
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchTaxLines ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the taxes.'];
        }
    }

    /**
     * The BIR return a tax line is reported on: 'EWT' (0619-E / 1601-EQ), 'VAT' (1600-VT) or 'PT' (1600-PT). (Penalty Tax is not listed at all — see REMIT_TYPES.)
     * The ATC code decides, not the type the list files the line under, and it is decided by what fims.atc_codes says the code IS (its tax_type): OPT = percentage
     * tax (1600-PT), WG = withholding VAT (1600-VT), EWT = expanded withholding tax. A code the table does not type (blank tax_type — WB010 / WB020, the 1 % goods /
     * 2 % services income-tax codes) is not guessed from its letters: it stays on the type its line was filed under, which is what the voucher form and the month
     * summary already say (EWT), so every view of a line agrees. Only a code missing from the table altogether falls back to its prefix (WV… = withholding VAT).
     */
    private function formKey(?string $typeKey, ?string $atcCode): string
    {
        $atc  = strtoupper(trim((string) $atcCode));
        $kind = $atc !== '' ? ($this->atcTypes()[$atc] ?? null) : null;   // null = not in the table; '' = in the table, no tax_type
        if ($kind === 'OPT') {
            return 'PT';
        }
        if ($kind === 'WG') {
            return 'VAT';
        }
        if ($kind === 'EWT') {
            return 'EWT';
        }
        if ($kind === null && str_starts_with($atc, 'WV')) {
            return 'VAT';
        }

        return (string) $typeKey;
    }

    /** @var array<string,string>|null ATC code (upper case) => its tax_type in fims.atc_codes ('' when blank); read once. */
    private ?array $atcTypeMap = null;

    private function atcTypes(): array
    {
        if ($this->atcTypeMap === null) {
            $this->atcTypeMap = [];
            try {
                foreach (App\ExecuteRows("SELECT atc_code, COALESCE(tax_type, '') AS tax_type FROM {$this->tAtc}", 'DB') ?: [] as $r) {
                    $this->atcTypeMap[strtoupper(trim((string) $r['atc_code']))] = strtoupper(trim((string) $r['tax_type']));
                }
            } catch (\Throwable $e) {
                App\LogError('RemittanceListService::atcTypes ' . $e->getMessage());
            }
        }

        return $this->atcTypeMap;
    }

    /**
     * The month's tax lines by ATC code, for the breakdown under each tax on the page: { EWT | VAT | PT: { rows, base, amount } } — the same lines as
     * fetchTaxLines() scope ALL (released vouchers, in a Remittance DV or not), so it adds up to the page's summary. EWT rows pair an individual's ATC code
     * with a non-individual's like the BIR form (atcSheetRows()): {individual, non_individual, nature, rate, base, amount}; VAT and PT rows are
     * {atc_code, nature, rate, base, amount}. A line with no ATC code (a deduction line) is a row of its own per rate, with no code. A tax with no lines
     * is left out. Only the month filter applies.
     */
    public function fetchTaxBreakdown(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            if (!$this->periodBounds($period)) {
                return ['success' => false, 'message' => 'Choose a month.'];
            }
            $where = $this->whereSql(['period' => $period])
                . " AND i.type_key IN ({$this->remitKeysSql()}) AND i.remit_status IN ('READY', 'IN_DV', 'REMITTED')";
            $lines = App\ExecuteRows(
                "SELECT i.type_key, i.atc_code, CASE WHEN i.atc_code IS NULL THEN i.rate END AS line_rate, MIN(i.type_name) AS type_name,
                        MIN(ac.description) AS description, MIN(ac.tax_rate) AS tax_rate,
                        COALESCE(SUM(i.base), 0) AS base, COALESCE(SUM(i.amount), 0) AS amount
                   FROM ({$this->itemsSql()}) i LEFT JOIN {$this->tAtc} ac ON ac.atc_code = i.atc_code
                  WHERE {$where}
                  GROUP BY i.type_key, i.atc_code, CASE WHEN i.atc_code IS NULL THEN i.rate END
                  ORDER BY substring(i.atc_code FROM 3), CASE substring(i.atc_code FROM 1 FOR 2) WHEN 'WI' THEN 1 WHEN 'WC' THEN 2 ELSE 3 END, i.atc_code, line_rate",
                'DB'
            ) ?: [];

            $coded = ['EWT' => [], 'VAT' => [], 'PT' => []];   // lines with an ATC code, per tax
            $bare  = ['EWT' => [], 'VAT' => [], 'PT' => []];   // lines without one
            foreach ($lines as $l) {
                $key = $this->formKey($l['type_key'], $l['atc_code']);
                if (!isset($coded[$key])) {
                    continue;   // penalty tax: not on this page
                }
                if ($l['atc_code'] !== null && $l['atc_code'] !== '') {
                    $coded[$key][] = ['atc_code' => $l['atc_code'], 'description' => (string) $l['description'], 'tax_rate' => $l['tax_rate'], 'base' => $l['base'], 'amount' => $l['amount']];
                } else {
                    $bare[$key][] = [
                        'atc_code' => null, 'nature' => (string) $l['type_name'],
                        'rate'     => $l['line_rate'] !== null && $l['line_rate'] !== '' ? (float) $l['line_rate'] : null,
                        'base'     => round((float) $l['base'], 2), 'amount' => round((float) $l['amount'], 2),
                    ];
                }
            }

            $out = [];
            foreach ($coded as $key => $codes) {
                if ($key === 'EWT') {
                    $rows = $this->atcSheetRows($codes);   // an individual's code beside a non-individual's
                } else {
                    $rows = array_map(fn ($c) => [
                        'atc_code' => $c['atc_code'], 'nature' => $this->atcNature($c['description']),
                        'rate'     => $c['tax_rate'] !== null && $c['tax_rate'] !== '' ? (float) $c['tax_rate'] : null,
                        'base'     => round((float) $c['base'], 2), 'amount' => round((float) $c['amount'], 2),
                    ], $codes);
                }
                foreach ($bare[$key] as $b) {
                    $rows[] = $key === 'EWT' ? ['individual' => null, 'non_individual' => null] + $b : $b;
                }
                if (!$rows) {
                    continue;
                }
                $out[$key] = [
                    'rows'   => $rows,
                    'base'   => round(array_sum(array_column($rows, 'base')), 2),
                    'amount' => round(array_sum(array_column($rows, 'amount')), 2),
                ];
            }

            return ['success' => true, 'data' => (object) $out];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchTaxBreakdown ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the tax breakdown.'];
        }
    }

    // ═══ The page's tabs, laid out like Accounting's REMITTANCE LIST AND ALPHALIST workbook ═══════════
    // Month = the date of the voucher's check, as in the workbook (the DV date until a check is prepared; see payDateSql()). Same lines as the summary:
    // RELEASED vouchers, in a Remittance DV or not. CoSW payroll is not part of this page (it has its own: Payroll → Remittance).

    private const TAX_NAMES = ['EWT' => 'Expanded Withholding Tax', 'VAT' => 'Withholding VAT', 'PT' => 'Percentage Tax'];
    // the workbook's own wording for the two withholding-VAT codes (fims.atc_codes carries BIR's "Final Withholding VAT …")
    private const NATURE_OVERRIDE = ['WV010' => 'VAT withholding on purchase of goods', 'WV020' => 'VAT withholding on purchase of services'];

    /**
     * Tab 1 — the month's tax lines by ATC code, one flat row per code (the workbook's SUMMARY sheet): { EWT | VAT | PT: { rows, base, amount } }, each row {atc_code, nature, rate, base, amount}. Ordered by rate then code. A line with no ATC code (the VAT deduction lines) is a row of its own per rate, with no code.
     */
    public function fetchTaxRows(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            if (!$this->periodBounds($period)) {
                return ['success' => false, 'message' => 'Choose a month.'];
            }
            $where = $this->whereSql(['period' => $period])
                . " AND i.type_key IN ({$this->remitKeysSql()}) AND i.remit_status IN ('READY', 'IN_DV', 'REMITTED')";
            $lines = App\ExecuteRows(
                "SELECT i.type_key, i.atc_code, CASE WHEN i.atc_code IS NULL THEN i.rate END AS line_rate, MIN(i.type_name) AS type_name,
                        MIN(ac.description) AS description, MIN(ac.tax_rate) AS tax_rate,
                        COALESCE(SUM(i.base), 0) AS base, COALESCE(SUM(i.amount), 0) AS amount
                   FROM ({$this->itemsSql()}) i LEFT JOIN {$this->tAtc} ac ON ac.atc_code = i.atc_code
                  WHERE {$where}
                  GROUP BY i.type_key, i.atc_code, CASE WHEN i.atc_code IS NULL THEN i.rate END",
                'DB'
            ) ?: [];

            $out = [];
            foreach ($lines as $l) {
                $key = $this->formKey($l['type_key'], $l['atc_code']);
                if (!isset(self::TAX_NAMES[$key])) {
                    continue;
                }
                $coded = $l['atc_code'] !== null && $l['atc_code'] !== '';
                $rate  = $coded ? ($l['tax_rate'] !== null && $l['tax_rate'] !== '' ? (float) $l['tax_rate'] : null) : ($l['line_rate'] !== null && $l['line_rate'] !== '' ? (float) $l['line_rate'] : null);
                $out[$key]['rows'][] = [
                    'atc_code' => $coded ? $l['atc_code'] : null,
                    'nature'   => $coded ? (self::NATURE_OVERRIDE[$l['atc_code']] ?? $this->atcNature((string) $l['description'])) : (string) $l['type_name'],
                    'rate'     => $rate,
                    'base'     => round((float) $l['base'], 2), 'amount' => round((float) $l['amount'], 2),
                ];
            }
            foreach ($out as $key => &$t) {
                usort($t['rows'], fn ($a, $b) => [$a['rate'] ?? 0, (string) $a['atc_code']] <=> [$b['rate'] ?? 0, (string) $b['atc_code']]);
                $t['base']            = round(array_sum(array_column($t['rows'], 'base')), 2);
                $t['amount']          = round(array_sum(array_column($t['rows'], 'amount')), 2);
            }
            unset($t);

            return ['success' => true, 'data' => (object) $out];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchTaxRows ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the tax summary.'];
        }
    }

    /**
     * The month's released tax lines with everything the schedule and the alphalist print: payee and TIN (the vendor master's, else the one typed on the
     * voucher), RFA no., department, check no. and the bank account it was drawn on (= the fund), and whether the
     * check has been handed over. One row per tax line; `form_key` says which return it belongs to (EWT · VAT · PT).
     */
    private function taxDetailLines(string $period): array
    {
        $where = $this->whereSql(['period' => $period])
            . " AND i.type_key IN ({$this->remitKeysSql()}) AND i.remit_status IN ('READY', 'IN_DV', 'REMITTED')";
        $rows = App\ExecuteRows(
            "SELECT i.dv_id, i.dv_no, i.line_no, i.source, i.type_key, i.atc_code, i.rate, i.base, i.amount, i.claimant_name,
                    dvx.particulars, dvx.fund_source, dvx.dept_project,
                    COALESCE(NULLIF(btrim(i.payee_tin), ''), NULLIF(btrim(vx.tin), ''), NULLIF(btrim(dvx.employee_no_tin), '')) AS tin,
                    NULLIF(btrim(vx.vendor_name), '') AS vendor_name,
                    (SELECT string_agg(COALESCE(NULLIF(a.allocation_number, ''), a.request_referrence_no), '; ' ORDER BY a.allocation_id)
                       FROM fims.budget_allocation a WHERE a.allocation_id = ANY(dvx.rfa_allocation_ids) AND a.deleted_at IS NULL) AS rfa_no,
                    (SELECT string_agg(DISTINCT rc.rc_name, ', ')
                       FROM fims.budget_allocation a JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
                      WHERE a.allocation_id = ANY(dvx.rfa_allocation_ids) AND a.deleted_at IS NULL) AS dept,
                    ck.check_number, ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                    rel.release_type, rel.status AS release_status, rel.release_date
               FROM ({$this->itemsSql()}) i
               JOIN {$this->tDv} dvx ON dvx.dv_id = i.dv_id
               LEFT JOIN fims.vendors vx ON vx.vendor_id = dvx.vendor_id
               LEFT JOIN LATERAL (SELECT c.check_id, c.check_number, c.bank_account_id FROM fims.checks c
                                   WHERE (c.dv_id = i.dv_id OR c.dv_number = dvx.dv_no) AND upper(c.status) NOT IN ('CANCELLED', 'VOIDED', 'SPOILED')
                                   ORDER BY c.check_id DESC LIMIT 1) ck ON TRUE
               LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = ck.bank_account_id
               LEFT JOIN LATERAL (SELECT r.release_type, r.status, r.release_date FROM fims.check_releases r
                                   WHERE r.check_id = ck.check_id ORDER BY r.release_id DESC LIMIT 1) rel ON TRUE
              WHERE {$where}",
            'DB'
        ) ?: [];
        foreach ($rows as &$r) {
            $r['form_key'] = $this->formKey($r['type_key'] ?? null, $r['atc_code'] ?? null);
        }
        unset($r);

        return $rows;
    }

    /** The check's hand-over as the workbook words it: none (no check) · unreleased · handed over (on a date) · released thru region · unclaimed. */
    private function handover(array $r): array
    {
        if (($r['check_number'] ?? '') === '' || $r['check_number'] === null) {
            return ['state' => 'none', 'date' => null];
        }
        $type   = strtoupper((string) ($r['release_type'] ?? ''));
        $status = strtoupper((string) ($r['release_status'] ?? ''));
        $date   = $r['release_date'] ? (string) $r['release_date'] : null;
        if ($status === 'UNCLAIMED') {
            return ['state' => 'unclaimed', 'date' => $date];
        }
        if (in_array($status, ['RELEASED', 'ACKNOWLEDGED'], true)) {
            return ['state' => $type === 'REGION' ? 'region' : 'handed', 'date' => $date];
        }

        return ['state' => 'unreleased', 'date' => null];
    }

    /**
     * Tab 2 — the Schedule of Internal Revenue Taxes Withheld of ONE tax for the month (the workbook's GMP VAT / GMP PT / EWT sheets): the lines grouped by
     * FUND — the bank account of the check (bank, fund name, account no.) — each in check-number order with its subtotal, and the lines that have no check
     * under "OTHERS". `columns` are the amount columns after Gross, the workbook's own with its exact headings (VAT: 5%VAT GOODS WV010, 5% VAT SERVICES WV020;
     * percentage tax: 3% / 2% / 1%; EWT: 1% / 2% / 5% / 10% / 15%), plus an `extra` column for any rate or VAT code the workbook has no column for; every line's `col` says which. Returns { period, period_label, tax, columns, funds[{lines…}], totals }.
     */
    public function fetchSchedule(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            $tax    = strtoupper(trim((string) ($filters['tax'] ?? '')));
            if (!$this->periodBounds($period) || !isset(self::TAX_NAMES[$tax])) {
                return ['success' => false, 'message' => 'Choose a month and a tax.'];
            }
            $lines = [];
            foreach ($this->taxDetailLines($period) as $r) {
                if ($r['form_key'] === $tax) {
                    $lines[] = $r;
                }
            }

            // The amount columns are the workbook's own, in its order and with its exact headings: GMP VAT = 5%VAT GOODS · 5% VAT SERVICES; GMP PT = 3% / 2% / 1% PERCENTAGE TAX;
            // EWT = 1% / 2% / 5% / 10% / 15% WITH-HOLDING TAX. The workbook hides the column nobody used (1% PERCENTAGE TAX, 15% WITH-HOLDING TAX) — `always` false here. A rate or VAT line
            // outside that set (a rate the workbook has no column for, a VAT deduction with no ATC code) gets an `extra` column so its amount still lands in the Total.
            $colOf = function (array $r) use ($tax): string {
                if ($tax === 'VAT') {
                    return (string) ($r['atc_code'] ?? '');   // goods WV010 / services WV020; '' = a VAT deduction line with no ATC code
                }

                return $r['rate'] !== null && $r['rate'] !== '' ? (string) (float) $r['rate'] : '';
            };
            $fixed = [
                'VAT' => [['WV010', '5%VAT GOODS', true, '5VATG'], ['WV020', '5% VAT SERVICES', true, '5VATS']],
                'PT'  => [['3', '3% PERCENTAGE TAX', true, '3PT'], ['2', '2% PERCENTAGE TAX', true, '2PT'], ['1', '1% PERCENTAGE TAX', false, '1PT']],
                'EWT' => [['1', '1% WITH-HOLDING TAX', true, '1EWT'], ['2', '2% WITH-HOLDING TAX', true, '2EWT'], ['5', '5% WITH-HOLDING TAX', true, '5EWT'],
                          ['10', '10% WITH-HOLDING TAX', true, '10EWT'], ['15', '15% WITH-HOLDING TAX', false, '15EWT']],
            ][$tax];
            $used = [];
            foreach ($lines as $r) {
                $used[$colOf($r)] = true;
            }
            $columns = [];
            foreach ($fixed as [$k, $label, $always, $code]) {
                if ($always || isset($used[$k])) {
                    $columns[] = ['key' => $k, 'label' => $label, 'code' => $code, 'extra' => false];
                }
                unset($used[$k]);
            }
            $rateTxt = fn (string $k) => rtrim(rtrim(number_format((float) $k, 2, '.', ''), '0'), '.') . '%';
            $extra = array_keys($used);
            usort($extra, fn ($a, $b) => $tax === 'VAT'
                ? [$a === '' ? 1 : 0, $a] <=> [$b === '' ? 1 : 0, $b]
                : [(float) $a] <=> [(float) $b]);
            foreach ($extra as $k) {
                $k = (string) $k;
                $columns[] = $tax === 'VAT'
                    ? ['key' => $k, 'label' => $k === '' ? 'VAT (NO ATC CODE)' : $k, 'code' => $k === '' ? 'VAT' : $k, 'extra' => true]
                    : ['key' => $k, 'label' => $k === '' ? 'NO RATE' : $rateTxt($k) . ($tax === 'PT' ? ' PERCENTAGE TAX' : ' WITH-HOLDING TAX'), 'code' => ($k === '' ? '' : (string) (float) $k) . $tax, 'extra' => true];
            }

            $funds = [];
            foreach ($lines as $r) {
                $fk = $r['bank_account_id'] !== null && $r['bank_account_id'] !== '' ? (int) $r['bank_account_id'] : 0;
                $funds[$fk] ??= [
                    'key' => $fk, 'is_others' => $fk === 0, 'bank_name' => (string) $r['bank_name'], 'fund_name' => $fk === 0 ? 'OTHERS' : (string) $r['account_name'],
                    'account_no' => (string) $r['account_number'], 'count' => 0, 'gross' => 0.0, 'withheld' => 0.0, 'by_col' => [], 'lines' => [],
                ];
                $col = $colOf($r);
                $f = &$funds[$fk];
                $f['count']++;
                $f['gross']    += (float) $r['base'];
                $f['withheld'] += (float) $r['amount'];
                $f['by_col'][$col] = ($f['by_col'][$col] ?? 0) + (float) $r['amount'];
                $f['lines'][] = [
                    'dv_id' => (int) $r['dv_id'], 'dv_no' => $r['dv_no'], 'check_no' => (string) $r['check_number'], 'rfa_no' => (string) $r['rfa_no'],
                    'tin' => (string) $r['tin'],
                    'dept_source' => implode(' / ', array_filter([trim((string) ($r['dept'] ?: $r['dept_project'])), trim((string) $r['fund_source'])], fn ($x) => $x !== '')),
                    'handover' => $this->handover($r), 'particulars' => trim((string) $r['particulars']),
                    'payee' => (string) ($r['vendor_name'] ?: $r['claimant_name']), 'atc_code' => (string) $r['atc_code'],
                    'rate' => $r['rate'] !== null && $r['rate'] !== '' ? (float) $r['rate'] : null,
                    'gross' => round((float) $r['base'], 2), 'withheld' => round((float) $r['amount'], 2), 'col' => $col,
                    'source' => $r['source'], '_line' => (int) $r['line_no'],
                ];
                unset($f);
            }
            uasort($funds, fn ($a, $b) => [$a['is_others'] ? 1 : 0, mb_strtolower($a['fund_name']), $a['account_no']] <=> [$b['is_others'] ? 1 : 0, mb_strtolower($b['fund_name']), $b['account_no']]);
            $totals = ['count' => 0, 'gross' => 0.0, 'withheld' => 0.0, 'by_col' => []];
            foreach ($funds as &$f) {
                usort($f['lines'], fn ($a, $b) => [$a['check_no'] === '' ? 1 : 0, $a['check_no'], $a['dv_no'], $a['_line']] <=> [$b['check_no'] === '' ? 1 : 0, $b['check_no'], $b['dv_no'], $b['_line']]);
                $f['lines'] = array_map(function ($l) { unset($l['_line']); return $l; }, $f['lines']);
                $f['gross'] = round($f['gross'], 2);
                $f['withheld'] = round($f['withheld'], 2);
                $f['by_col'] = array_map(fn ($v) => round($v, 2), $f['by_col']);
                $totals['count'] += $f['count'];
                $totals['gross'] += $f['gross'];
                $totals['withheld'] += $f['withheld'];
                foreach ($f['by_col'] as $k => $v) {
                    $totals['by_col'][$k] = round(($totals['by_col'][$k] ?? 0) + $v, 2);
                }
            }
            unset($f);
            $totals['gross'] = round($totals['gross'], 2);
            $totals['withheld'] = round($totals['withheld'], 2);

            return ['success' => true, 'data' => [
                'period' => $period, 'period_label' => $this->periodLabel($period), 'tax' => $tax, 'tax_name' => self::TAX_NAMES[$tax],
                'columns' => $columns, 'funds' => array_values($funds), 'totals' => $totals,
            ]];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchSchedule ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the schedule.'];
        }
    }

    /**
     * Tab 3 — the Alphabetical List of Payees from whom taxes were withheld, of ONE tax for the month (the workbook's 1600 VT / 1600 PT / 0619 E sheets):
     * one row per TIN and ATC code, grouped by ATC in rate order and then by payee name (the vendor master's name, upper-cased, without commas / full stops).
     * `rows` {seq, tin, name, atc_code, nature, rate, base, amount, missing_tin, missing_atc}; `agent` is the withholding agent (fims.app_settings bir_payor_*).
     */
    public function fetchAlphalist(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            $tax    = strtoupper(trim((string) ($filters['tax'] ?? '')));
            if (!$this->periodBounds($period) || !isset(self::TAX_NAMES[$tax])) {
                return ['success' => false, 'message' => 'Choose a month and a tax.'];
            }
            $lines = [];
            foreach ($this->taxDetailLines($period) as $r) {
                if ($r['form_key'] === $tax) {
                    $lines[] = $r;
                }
            }

            $desc = [];
            foreach (App\ExecuteRows('SELECT atc_code, description FROM ' . $this->tAtc, 'DB') ?: [] as $a) {
                $desc[$a['atc_code']] = (string) $a['description'];
            }
            $clean = fn (string $n) => trim((string) preg_replace('/\s+/', ' ', strtoupper(str_replace([',', '.'], ' ', $n))));
            $rows  = [];
            foreach ($lines as $r) {
                $name = $clean((string) ($r['vendor_name'] ?: $r['claimant_name']));
                $tin  = trim((string) $r['tin']);
                $atc  = (string) $r['atc_code'];
                $rate = $r['rate'] !== null && $r['rate'] !== '' ? (float) $r['rate'] : null;
                $key  = ($tin !== '' ? $tin : 'NAME:' . $name) . '|' . $atc . '|' . ($atc === '' ? $rate : '');   // a code-less line is told apart by its rate
                $rows[$key] ??= [
                    'tin' => $tin, 'name' => $name, 'atc_code' => $atc, 'rate' => $rate, 'base' => 0.0, 'amount' => 0.0,
                    'nature' => $atc !== '' ? (self::NATURE_OVERRIDE[$atc] ?? $this->atcNature($desc[$atc] ?? $atc)) : ($tax === 'VAT' ? 'VAT withholding' : self::TAX_NAMES[$tax]),
                    'missing_tin' => $tin === '', 'missing_atc' => $atc === '',
                ];
                $rows[$key]['base']   += (float) $r['base'];
                $rows[$key]['amount'] += (float) $r['amount'];
            }
            $rows = array_values($rows);
            usort($rows, fn ($a, $b) => [$a['atc_code'] === '' ? 1 : 0, $a['rate'] ?? 0, $a['atc_code'], $a['name'], $a['tin']] <=> [$b['atc_code'] === '' ? 1 : 0, $b['rate'] ?? 0, $b['atc_code'], $b['name'], $b['tin']]);
            $total = 0.0;
            foreach ($rows as $i => &$x) {
                $x['seq']    = $i + 1;
                $x['base']   = round($x['base'], 2);
                $x['amount'] = round($x['amount'], 2);
                $total += $x['amount'];
            }
            unset($x);

            $agent = [];
            foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ('bir_payor_tin', 'bir_payor_name')", 'DB') ?: [] as $s) {
                $agent[$s['setting_key']] = trim((string) $s['setting_value']);
            }

            return ['success' => true, 'data' => [
                'period' => $period, 'period_label' => $this->periodLabel($period), 'tax' => $tax, 'tax_name' => self::TAX_NAMES[$tax],
                'agent' => ['tin' => $agent['bir_payor_tin'] ?? '', 'name' => $agent['bir_payor_name'] ?? ''],
                'rows' => $rows, 'total' => round($total, 2), 'lines' => count($lines),
                'missing_tin' => count(array_filter($rows, fn ($x) => $x['missing_tin'])), 'missing_atc' => count(array_filter($rows, fn ($x) => $x['missing_atc'])),
            ]];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchAlphalist ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the alphalist.'];
        }
    }

    // ═══ BIR form sheets (the page's "BIR Form" preview) ════════════════════════════════════════

    /**
     * The sheet of BIR Form 0619-E / 1601-EQ (Expanded Withholding Tax) of ONE month ('period' = 'YYYY-MM', the date of the voucher's check (its DV date until a check is prepared)): only the ATC codes
     * that are on the page's remit list under EWT — the month's EWT lines of released vouchers that are in no Remittance DV yet (what "Create DV" pays) —
     * with each code's wording and rate from fims.atc_codes, laid out like the form's table: one row per nature of payment, the ATC code of an individual
     * payee beside the one of a non-individual payee, and the rate (see atcSheetRows() for how the two sides are matched). Nothing is typed in, and a
     * code nobody was withheld under that month is not on it. An EWT line that carries no ATC code (a deduction line) has none to list.
     *
     * @return array{success: bool, data?: array<int, array{individual: ?string, non_individual: ?string, nature: string, rate: ?float}>, message?: string}
     */
    public function fetchEwtAtcSheet(array $filters = []): array
    {
        try {
            $period = trim((string) ($filters['period'] ?? ''));
            if (!$this->periodBounds($period)) {
                return ['success' => false, 'message' => 'Choose a month.'];
            }
            $where = $this->whereSql(['fiscal_yr' => $filters['fiscal_yr'] ?? '', 'period' => $period])
                . " AND i.type_key = 'EWT' AND i.remit_status = 'READY' AND i.atc_code IS NOT NULL";   // the same lines as fetchTaxLines() scope OPEN, EWT only
            $codes = App\ExecuteRows(
                "SELECT ac.atc_code, ac.description, ac.tax_rate FROM {$this->tAtc} ac
                  WHERE ac.atc_code IN (SELECT i.atc_code FROM ({$this->itemsSql()}) i WHERE {$where})
                  ORDER BY substring(ac.atc_code FROM 3), CASE substring(ac.atc_code FROM 1 FOR 2) WHEN 'WI' THEN 1 WHEN 'WC' THEN 2 ELSE 3 END, ac.atc_code",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->atcSheetRows($codes)];
        } catch (\Exception $e) {
            App\LogError('RemittanceListService::fetchEwtAtcSheet ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the ATC codes.'];
        }
    }

    /**
     * ATC codes (atc_code, description, tax_rate — in code order) → the form's rows. The table has no payee-type column, so the prefix says it: WI… is an
     * individual payee's code, WC… a non-individual's. The two codes of a row are matched by their description (the same wording once the payee word is
     * dropped — atcNature()) and rate, e.g. WI100 / WC100 "Rentals on real/personal property" 5%; a code with no match gets a row of its own with a dash on
     * the other side (WI010 5% and WC010 10% differ in rate and income bracket, so they stay apart). A code that is neither WI… nor WC… (the creditable
     * percentage-tax codes WB080 / WB082) names no payee type — it applies to either, so it fills both sides.
     */
    private function atcSheetRows(array $codes): array
    {
        $rows = [];
        $open = [];   // matching key => index of the row still waiting for its other side
        // a code that carries amounts (fetchTaxBreakdown()) adds its tax base / tax withheld to its row; the form sheet's codes have none
        $money = fn (array $c) => isset($c['amount']) ? ['base' => round((float) $c['base'], 2), 'amount' => round((float) $c['amount'], 2)] : [];
        foreach ($codes as $c) {
            $code   = (string) $c['atc_code'];
            $rate   = $c['tax_rate'] !== null && $c['tax_rate'] !== '' ? (float) $c['tax_rate'] : null;
            $nature = $this->atcNature((string) $c['description']);
            $side   = str_starts_with($code, 'WI') ? 'individual' : (str_starts_with($code, 'WC') ? 'non_individual' : null);
            if ($side === null) {
                $rows[] = ['individual' => $code, 'non_individual' => $code, 'nature' => $nature, 'rate' => $rate] + $money($c);
                continue;
            }
            $key = mb_strtolower($nature) . '|' . ($rate ?? '');
            if (isset($open[$key]) && $rows[$open[$key]][$side] === null) {
                $rows[$open[$key]][$side] = $code;
                if ($m = $money($c)) {
                    $rows[$open[$key]]['base']   = round($rows[$open[$key]]['base'] + $m['base'], 2);
                    $rows[$open[$key]]['amount'] = round($rows[$open[$key]]['amount'] + $m['amount'], 2);
                }
                continue;
            }
            $row        = ['individual' => null, 'non_individual' => null, 'nature' => $nature, 'rate' => $rate] + $money($c);
            $row[$side] = $code;
            $rows[]     = $row;
            $open[$key] = array_key_last($rows);
        }

        return $rows;
    }

    /** An ATC code's nature of payment: its description without the payee-type wording, so an individual's code and a non-individual's can share a row. */
    private function atcNature(string $description): string
    {
        $n = preg_replace('/\s+(?:-|–)\s+(?:individual|corporation)s?\b/i', '', $description);   // "Rentals … - individual" / "… - corporation (gross income …)"
        $n = preg_replace('/\bresident (?:individuals|corporations)\b/i', 'residents', (string) $n);   // "… to resident individuals" / "… resident corporations"
        $n = preg_replace('/\s+(?:-|–)\s+(?=\d)/', ' ', (string) $n);                                  // "Sale of Real Property (Ordinary Asset) - 1.50%"
        return trim((string) preg_replace('/\s+/', ' ', (string) $n));
    }

    // ═══ Remittance DV (DV module: Voucher?remit_period=YYYY-MM, DisbursementVoucherService hooks) ═════

    /**
     * False until "01 - table/54 - fims_dv_deduction_remittances.sql" has been run. Every voucher create / update / cancel / delete calls into
     * this class, so on a database without the table they must do nothing rather than fail inside the transaction.
     */
    private function linkTableReady(): bool
    {
        static $ready = null;

        return $ready ??= (int) App\ExecuteScalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'fims' AND table_name = 'dv_deduction_remittances'", 'DB') > 0;
    }

    /** [first day, first day of the next month] of 'YYYY-MM', or null when it is not a month. */
    private function periodBounds(string $period): ?array
    {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period, $m)) {
            return null;
        }
        $next = (int) $m[2] === 12 ? ((int) $m[1] + 1) . '-01' : $m[1] . '-' . str_pad((string) ((int) $m[2] + 1), 2, '0', STR_PAD_LEFT);

        return [$period . '-01', $next . '-01'];
    }

    private function periodLabel(string $period): string
    {
        return preg_match('/^(\d{4})-(\d{2})$/', $period, $m) ? (self::MONTHS[(int) $m[2]] ?? $m[2]) . ' ' . $m[1] : $period;
    }

    /**
     * The BIR-tax lines (EWT · Withholding VAT · percentage tax, every vendor) of one month, oldest voucher first. $mode 'open' = vouchers RELEASED
     * and in no Remittance DV yet (what a new DV would pay); 'linked' = the lines Remittance DV $remitDvId already pays.
     */
    private function monthLines(string $period, string $mode, int $remitDvId = 0): array
    {
        $bounds = $this->periodBounds($period);
        if (!$bounds) {
            return [];
        }
        $cond = $mode === 'linked'
            ? "i.remit_dv_id = {$remitDvId}"
            : "i.dv_status = 'RELEASED' AND i.remit_dv_id IS NULL";

        return App\ExecuteRows(
            "SELECT i.* FROM ({$this->itemsSql()}) i
              WHERE i.type_key IN ({$this->remitKeysSql()}) AND i.pay_date >= " . $this->str($bounds[0]) . ' AND i.pay_date < ' . $this->str($bounds[1]) . " AND {$cond}
              ORDER BY i.dv_date, i.dv_no, i.line_no",
            'DB'
        ) ?: [];
    }

    /** "Withholding Tax" (EWT) / "Withholding VAT" — a line's tax as the DV words it. */
    private function taxName(string $type): string
    {
        return $type === 'EWT' ? 'Withholding Tax' : (self::REMIT_TYPES[$type] ?? $type);
    }

    /** "2% Withholding Tax" (EWT) / "5% Withholding VAT" — a breakdown row's label. */
    private function rateLabel(?float $rate, string $type): string
    {
        $pct = $rate === null ? '' : rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . '% ';

        return $pct . $this->taxName($type);
    }

    /** ['A', 'B', 'C'] → "A, B and C" */
    private function joinList(array $items): string
    {
        $items = array_values($items);
        $last  = array_pop($items);

        return $items ? implode(', ', $items) . ' and ' . $last : (string) $last;
    }

    /**
     * What a set of lines adds up to: the total, the breakdown by tax and rate (the paper form's "1% Withholding Tax … 15%" rows — for EWT the
     * rates in RATE_ROWS are always listed — each with the vendors it was withheld from, their amounts and the DV numbers of the vouchers it was
     * withheld on), the per-tax totals, the accounts to debit and the voucher-by-voucher schedule (one entry per line).
     *
     * @return array{total: float, vouchers: int, breakdown: array, taxes: array, accounts: array, schedule: array}
     */
    private function summarize(array $lines): array
    {
        $total    = 0.0;
        $byRate   = array_fill_keys(array_keys(self::REMIT_TYPES), []);   // type => rate => ['amount' => float, 'vendors' => [name => float]]
        $accounts = [];
        $schedule = [];
        $vouchers = [];
        foreach (self::RATE_ROWS as $r) {
            $byRate['EWT'][(string) $r] = ['amount' => 0.0, 'vendors' => []];
        }
        foreach ($lines as $l) {
            $type   = (string) $l['type_key'];
            $amt    = round((float) $l['amount'], 2);
            $rate   = $l['rate'] !== null && $l['rate'] !== '' ? (string) (float) $l['rate'] : '';
            $vendor = trim((string) $l['claimant_name']) !== '' ? trim((string) $l['claimant_name']) : '—';
            $total += $amt;
            $byRate[$type][$rate] ??= ['amount' => 0.0, 'vendors' => []];
            $byRate[$type][$rate]['amount'] += $amt;
            $byRate[$type][$rate]['vendors'][$vendor] = ($byRate[$type][$rate]['vendors'][$vendor] ?? 0.0) + $amt;   // who the rate's amount was withheld from
            $byRate[$type][$rate]['dvs'][$vendor][(string) $l['dv_no']] = true;   // and on which vouchers (DV numbers)
            $acct = trim((string) $l['account_code']) !== '' ? $l['account_code'] : self::DUE_ACCOUNT[$type];
            $accounts[$acct] = ($accounts[$acct] ?? 0.0) + $amt;
            $vouchers[(int) $l['dv_id']] = true;
            $schedule[] = [
                'dv_id' => (int) $l['dv_id'], 'dv_no' => $l['dv_no'], 'dv_date' => substr((string) $l['dv_date'], 0, 10), 'claimant_name' => $l['claimant_name'],
                'type_key' => $type, 'type_name' => $this->taxName($type),
                'atc_code' => $l['atc_code'], 'rate' => $l['rate'] !== null && $l['rate'] !== '' ? (float) $l['rate'] : null,
                'base' => round((float) $l['base'], 2), 'amount' => $amt,
            ];
        }

        $breakdown = [];
        $taxes     = [];
        foreach ($byRate as $type => $rates) {
            uksort($rates, fn ($a, $b) => (float) $a <=> (float) $b);
            $sum = 0.0;
            foreach ($rates as $rate => $row) {
                $list = $row['vendors'];
                uksort($list, fn ($a, $b) => $list[$b] <=> $list[$a] ?: strcasecmp($a, $b)); // biggest first
                $vendors = [];
                foreach ($list as $name => $vAmt) {
                    $dvNos = array_map('strval', array_keys($row['dvs'][$name] ?? []));
                    natcasesort($dvNos);
                    $vendors[] = ['vendor' => (string) $name, 'amount' => round($vAmt, 2), 'dv_nos' => array_values($dvNos)];
                }
                $rateVal     = $rate === '' ? null : (float) $rate;
                $breakdown[] = ['type_key' => $type, 'type_name' => $this->taxName($type), 'rate' => $rateVal, 'amount' => round($row['amount'], 2),
                                'vendors' => $vendors, 'label' => $this->rateLabel($rateVal, $type)];
                $sum += $row['amount'];
            }
            if ($sum > 0) {
                $taxes[] = ['type_key' => $type, 'type_name' => self::REMIT_TYPES[$type], 'amount' => round($sum, 2)];
            }
        }

        return ['total' => round($total, 2), 'vouchers' => count($vouchers), 'breakdown' => $breakdown, 'taxes' => $taxes, 'accounts' => $accounts, 'schedule' => $schedule];
    }

    /**
     * Null when the Remittance DV $remitDvId (0 = a new one) may pay month $period; otherwise the error to show. $gross (the DV form's Amount),
     * when given, must equal what the DV pays — for a new DV the month's open (RELEASED, not yet remitted) withholding of every tax and vendor;
     * for an existing one what it is already linked to.
     */
    public function validateLink(string $period, int $remitDvId = 0, ?float $gross = null): ?string
    {
        if (!$this->linkTableReady()) {
            App\LogError('RemittanceListService: fims.dv_deduction_remittances is missing — run "01 - table/54 - fims_dv_deduction_remittances.sql".');

            return 'Unable to create a Remittance DV right now. Please contact your system administrator.';
        }
        if (!$this->periodBounds($period)) {
            return 'A Remittance DV needs the month it pays (YYYY-MM).';
        }
        $lines = $remitDvId > 0 ? $this->monthLines($period, 'linked', $remitDvId) : [];
        if (!$lines) {
            $lines = $this->monthLines($period, 'open');
        }
        if (!$lines) {
            return 'There is no withheld tax left to remit for ' . $this->periodLabel($period) . ' — its vouchers must be RELEASED and not already in a Remittance DV.';
        }
        $amount = $this->summarize($lines)['total'];
        if ($gross !== null && abs($gross - $amount) >= 0.005) {
            return 'Amount must equal the taxes withheld for ' . $this->periodLabel($period) . ' (₱' . number_format($amount, 2) . ').';
        }

        return null;
    }

    /**
     * What the new-DV form fills for a month's Remittance DV: claimant = BIR, the particulars ("Remittance of Withholding Taxes withheld for the
     * month of …" with the breakdown by tax and rate), the amount, no deductions, and the entry — Dr the liability account(s) the withholding was
     * credited to (Due to BIR / Value Added Tax Payable), Cr Accounts Payable (the payment JEV then debits it / credits Cash in Bank). No RFA: the vouchers already obligated it. `tax_rows` is what the form's
     * "Amount to Remit" lists (per tax, its total and ATC rows); `breakdown` (the particulars' rate rows) and `schedule` (voucher by voucher) are the detail behind it.
     */
    public function dvData(string $period): array
    {
        try {
            if (!$this->canCreateDv()) {
                return ['success' => false, 'message' => self::DENY_MSG, 'httpCode' => 403];
            }
            if ($err = $this->validateLink($period)) {
                return ['success' => false, 'message' => $err];
            }

            return ['success' => true, 'data' => $this->remittanceView($period, $this->monthLines($period, 'open'))];
        } catch (\Throwable $e) {
            App\LogError('RemittanceListService::dvData ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to read the vouchers for the Remittance DV.'];
        }
    }

    /** Account code => title for the accounting entry (blank titles when the chart can't be read — the entry still shows its codes). */
    private function accountTitles(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes))));
        if (!$codes) {
            return [];
        }
        try {
            $in  = implode(',', array_map(fn ($c) => $this->str($c), $codes));
            $out = [];
            foreach (App\ExecuteRows("SELECT account_code, account_title FROM {$this->tCoa} WHERE account_code IN ({$in})", 'DB') ?: [] as $r) {
                $out[(string) $r['account_code']] = (string) $r['account_title'];
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** ATC code => its description in fims.atc_codes (an unknown code, or a table that can't be read, just has no entry). */
    private function atcDescriptions(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), $codes))));
        if (!$codes) {
            return [];
        }
        try {
            $in  = implode(',', array_map(fn ($c) => $this->str($c), $codes));
            $out = [];
            foreach (App\ExecuteRows("SELECT atc_code, description FROM {$this->tAtc} WHERE atc_code IN ({$in})", 'DB') ?: [] as $r) {
                $out[(string) $r['atc_code']] = (string) $r['description'];
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * The DV form's "Amount to Remit", shaped like the page's summary of taxes withheld: per tax that has lines (EWT · VAT) its short name and
     * total, and under it one row per ATC code and rate — ATC, Nature of Payment (the ATC's description in fims.atc_codes), Rate, Amount (every vendor and voucher
     * added together). A line with no ATC code (Withholding VAT, an EWT deduction line) has no description to use: its ATC is blank and its Nature of
     * Payment is the tax's own name.
     *
     * @return array<int, array{type_key: string, label: string, type_name: string, amount: float, rows: array<int, array{atc_code: ?string, nature: string, rate: ?float, amount: float}>}>
     */
    private function taxRows(array $lines): array
    {
        $desc = $this->atcDescriptions(array_column($lines, 'atc_code'));
        $by   = [];
        foreach ($lines as $l) {
            $type = (string) $l['type_key'];
            if (!isset(self::REMIT_TYPES[$type])) {
                continue;
            }
            $atc  = trim((string) ($l['atc_code'] ?? ''));
            $rate = $l['rate'] !== null && $l['rate'] !== '' ? (float) $l['rate'] : null;
            $key  = $atc . '|' . ($rate ?? '');
            $by[$type][$key] ??= ['atc_code' => $atc !== '' ? $atc : null, 'nature' => $atc !== '' ? ($desc[$atc] ?? $atc) : self::REMIT_TYPES[$type], 'rate' => $rate, 'amount' => 0.0];
            $by[$type][$key]['amount'] += (float) $l['amount'];
        }

        $out = [];
        foreach (self::REMIT_TYPES as $type => $name) {
            if (empty($by[$type])) {
                continue;
            }
            $rows = array_values($by[$type]);
            usort($rows, fn ($a, $b) => [$a['atc_code'] === null, (string) $a['atc_code'], (float) $a['rate']] <=> [$b['atc_code'] === null, (string) $b['atc_code'], (float) $b['rate']]);   // coded rows by ATC, the uncoded one last
            foreach ($rows as &$r) {
                $r['amount'] = round($r['amount'], 2);
            }
            unset($r);
            $out[] = ['type_key' => $type, 'label' => self::REMIT_LABELS[$type], 'type_name' => $name,
                      'amount' => round(array_sum(array_column($rows, 'amount')), 2), 'rows' => $rows];
        }

        return $out;
    }

    /** The form-fill / view data of a month's Remittance DV for the given lines (see dvData()). */
    private function remittanceView(string $period, array $lines): array
    {
        $month = $this->periodLabel($period);
        $s     = $this->summarize($lines);

        $heading = $this->joinList(array_map(fn ($t) => self::REMIT_HEADING[$t['type_key']], $s['taxes']));
        $text    = ['Remittance of ' . ($heading !== '' ? $heading : 'Withholding Taxes') . " withheld for the month of {$month}"];
        foreach ($s['breakdown'] as $b) {
            if ($b['amount'] > 0) {
                $text[] = $b['label'] . ' — ₱' . number_format($b['amount'], 2);
            }
        }
        $text[] = 'Total — ₱' . number_format($s['total'], 2) . " ({$s['vouchers']} voucher" . ($s['vouchers'] === 1 ? '' : 's') . ')';

        $entry   = [];
        $main    = null;
        $mainAmt = -1.0;
        foreach ($s['accounts'] as $acct => $amt) {
            $amt     = round($amt, 2);
            $entry[] = ['account_code' => (string) $acct, 'debit' => $amt, 'credit' => 0.0, 'description' => "Taxes withheld — {$month}"];
            if ($amt > $mainAmt) {
                [$main, $mainAmt] = [(string) $acct, $amt];
            }
        }
        $entry[] = ['account_code' => self::AP_ACCOUNT, 'debit' => 0.0, 'credit' => $s['total'], 'description' => "Remittance payable — BIR, taxes withheld, {$month}"];

        $titles = $this->accountTitles(array_column($entry, 'account_code'));
        foreach ($entry as &$e) {
            $e['account_title'] = $titles[$e['account_code']] ?? '';
        }
        unset($e);

        return [
            'remit_period'  => $period,
            'period_label'  => $month,
            'type_name'     => 'Withheld taxes',
            'agency_name'   => 'BIR',
            'claimant_name' => self::BIR_PAYEE,
            'particulars'   => implode("\n", $text),
            'account_code'  => $main,
            'gross_amount'  => $s['total'],
            'vouchers'      => $s['vouchers'],
            'lines'         => $entry,
            'breakdown'     => $s['breakdown'],
            'taxes'         => $s['taxes'],
            'tax_rows'      => $this->taxRows($lines),   // what the form's "Amount to Remit" lists: per tax, its ATC rows
            'schedule'      => $s['schedule'],
        ];
    }

    /**
     * Inside the DV's create()/update() transaction: Remittance DV $dvId pays month $period (null = it pays none).
     * A new DV links every open voucher of that month for every tax (one row per voucher and tax — fims.dv_deduction_remittances); a DV that is
     * already linked keeps exactly what it has, so editing it never picks up a voucher released since.
     */
    public function syncLink(int $dvId, ?string $period, int $userId = 0): void
    {
        if (!$this->linkTableReady()) {
            return;
        }
        if (!$period) {
            App\Execute("DELETE FROM {$this->tLink} WHERE remit_dv_id = {$dvId}", 'DB');

            return;
        }
        if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tLink} WHERE remit_dv_id = {$dvId}", 'DB') > 0) {
            return;
        }
        $bounds = $this->periodBounds($period);
        if (!$bounds) {
            return;
        }
        App\Execute(
            "INSERT INTO {$this->tLink} (source_dv_id, type_key, remit_dv_id, amount, created_by)
             SELECT i.dv_id, i.type_key, {$dvId}, ROUND(SUM(i.amount)::numeric, 2), " . ($userId > 0 ? $userId : 'NULL') . "
               FROM ({$this->itemsSql()}) i
              WHERE i.type_key IN ({$this->remitKeysSql()}) AND i.pay_date >= " . $this->str($bounds[0]) . ' AND i.pay_date < ' . $this->str($bounds[1]) . "
                AND i.dv_status = 'RELEASED' AND i.remit_dv_id IS NULL
              GROUP BY i.dv_id, i.type_key",
            'DB'
        );
    }

    /** Remittance DV cancelled / deleted: what it paid is "Ready to remit" again (a new Remittance DV can be made). */
    public function releaseDv(int $dvId): void
    {
        if (!$this->linkTableReady()) {
            return;
        }
        App\Execute("DELETE FROM {$this->tLink} WHERE remit_dv_id = {$dvId}", 'DB');
    }

    // ═══ Treasury: remit the Remittance DV (pay BIR) ═════════════════════════════════════════════════
    //
    // Once the DV reaches FOR_TREASURY, Treasury clicks "Remit" on this page — the same single step as the payroll remittance (DeductionRemittanceService::remit()):
    // BIR is paid by bank transfer, not by an NHA check, so there is no check to prepare and the DV does NOT go to Check Preparation or an FTLA. remit() posts the payment
    // entry (Dr Accounts Payable / Cr Cash in Bank of the chosen bank account), releases the DV (FOR_TREASURY -> RELEASED, which makes its tax lines REMITTED) and files BIR's
    // receipt / confirmation no., date and proof in fims.dv_remittance_receipts, in one transaction. recordReceipt() is the fallback for a DV released some other way
    // (e.g. a check prepared before this step existed): it only files the receipt.
    // The receipt can carry one optional reference per BIR return (0619-E / 1601-EQ, 1600-VT, 1600-PT) — BIR confirms each return on its own.

    private const REF_KEYS = ['EWT', 'VAT', 'PT'];

    /** False until the table fims.dv_remittance_receipts exists (_assets/sql/01 - fims/01 - table/69 - fims_dv_remittance_receipts.sql). */
    private function receiptTableReady(): bool
    {
        static $ready = null;

        return $ready ??= (int) App\ExecuteScalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'fims' AND table_name = 'dv_remittance_receipts'", 'DB') > 0;
    }

    /** The receipt filed for Remittance DV $dvId (receipt no. / date, proof, the bank account it was remitted from, the per-return references), or null. */
    public function receiptFor(int $dvId): ?array
    {
        if ($dvId <= 0 || !$this->receiptTableReady()) {
            return null;
        }
        try {
            $r = App\ExecuteRow(
                "SELECT r.receipt_no, r.receipt_date, r.receipt_document_url, r.bank_account_id, r.form_refs, r.method, r.recorded_via, r.created_at,
                        ba.bank_name, ba.account_name
                   FROM fims.dv_remittance_receipts r LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = r.bank_account_id
                  WHERE r.remit_dv_id = {$dvId}",
                'DB'
            );
            if (!$r) {
                return null;
            }
            $refs = is_array($r['form_refs']) ? $r['form_refs'] : (json_decode((string) $r['form_refs'], true) ?: []);

            return [
                'receipt_no'                => $r['receipt_no'],
                'receipt_date'              => $r['receipt_date'],
                'receipt_document_view_url' => (new FileUploadServices())->viewUrlFor($r['receipt_document_url'] ?? null),
                'bank_account_id'           => $r['bank_account_id'] !== null ? (int) $r['bank_account_id'] : null,
                'bank_name'                 => $r['bank_name'],
                'account_name'              => $r['account_name'],
                'form_refs'                 => $refs,
                'method'                    => $r['method'],
                'recorded_via'              => $r['recorded_via'],   // REMIT (paid through Remit) | RECORD (receipt filed for a DV released another way)
                'created_at'                => $r['created_at'],
            ];
        } catch (\Throwable $e) {
            App\LogError('RemittanceListService::receiptFor ' . $e->getMessage());

            return null;
        }
    }

    /** The receipt fields of the request, cleaned — or an error message. The per-return references are optional. */
    private function receiptInput(array $b): array|string
    {
        $no   = trim((string) ($b['receipt_no'] ?? ''));
        $date = trim((string) ($b['receipt_date'] ?? ''));
        $doc  = trim((string) ($b['receipt_document_url'] ?? ''));
        if ($no === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            return 'BIR\'s receipt / confirmation no. and its date are required.';
        }
        if ($doc === '') {
            return 'A proof of remittance document is required.';
        }
        $refs = [];
        $in   = is_array($b['form_refs'] ?? null) ? $b['form_refs'] : [];
        foreach (self::REF_KEYS as $k) {
            $v = trim((string) preg_replace('/[^\w\s\-\/.#:]/u', '', (string) ($in[$k] ?? '')));
            if ($v !== '') {
                $refs[$k] = mb_substr($v, 0, 60);
            }
        }

        return ['no' => mb_substr($no, 0, 100), 'date' => $date, 'doc' => $doc, 'refs' => $refs];
    }

    /** The row to file a receipt against: DV $dvId's number, status and the amount it pays BIR — or an error result. */
    private function remittanceDvFor(int $dvId): array
    {
        if (!$this->receiptTableReady()) {
            App\LogError('RemittanceListService: fims.dv_remittance_receipts is missing — the Remit step needs it.');

            return ['error' => ['success' => false, 'message' => 'Unable to remit right now. Please contact your system administrator.']];
        }
        if (!$this->isRemittanceDv($dvId)) {
            return ['error' => ['success' => false, 'httpCode' => 404, 'message' => 'This is not a BIR remittance DV.']];
        }
        $dv = App\ExecuteRow(
            "SELECT dv.dv_id, dv.dv_no, st.name AS status FROM {$this->tDv} dv LEFT JOIN {$this->tStatus} st ON st.id = dv.status_id WHERE dv.dv_id = {$dvId}",
            'DB'
        );
        if (!$dv) {
            return ['error' => ['success' => false, 'httpCode' => 404, 'message' => 'Remittance DV not found.']];
        }
        if ($this->receiptFor($dvId)) {
            return ['error' => ['success' => false, 'httpCode' => 409, 'message' => "DV {$dv['dv_no']} already has its BIR receipt on file."]];
        }
        $dv['amount'] = round((float) App\ExecuteScalar("SELECT COALESCE(SUM(amount), 0) FROM {$this->tLink} WHERE remit_dv_id = {$dvId}", 'DB'), 2);

        return ['dv' => $dv];
    }

    private function insertReceipt(int $dvId, array $in, int $bankAccountId, string $via, int $userId): void
    {
        App\Execute(
            "INSERT INTO fims.dv_remittance_receipts (remit_dv_id, receipt_no, receipt_date, receipt_document_url, bank_account_id, form_refs, method, recorded_via, created_by)
             VALUES ({$dvId}, " . $this->str($in['no']) . ', ' . $this->str($in['date']) . ', ' . $this->str($in['doc']) . ', '
                . ($bankAccountId > 0 ? $bankAccountId : 'NULL') . ', ' . $this->str(json_encode($in['refs'] ?: new \stdClass(), JSON_UNESCAPED_UNICODE)) . '::jsonb, '
                . $this->str($via === 'REMIT' ? 'BANK_TRANSFER' : 'OTHER') . ', ' . $this->str($via) . ', ' . ($userId > 0 ? $userId : 'NULL') . ')',
            'DB'
        );
    }

    /**
     * Treasury's "Remit": pays BIR for Remittance DV $dvId (FOR_TREASURY) from bank account `bank_account_id` and files BIR's receipt (`receipt_no`, `receipt_date`,
     * `receipt_document_url` = the uploaded proof, optional `form_refs` {EWT, VAT, PT}). Posts the payment entry, releases the DV and stores the receipt together.
     */
    public function remit(int $dvId, array $b, int $userId): array
    {
        $in = $this->receiptInput($b);
        if (is_string($in)) {
            return ['success' => false, 'message' => $in];
        }
        $bankAccountId = (int) ($b['bank_account_id'] ?? 0);
        if ($bankAccountId <= 0) {
            return ['success' => false, 'message' => 'Select which bank account this was remitted from.'];
        }
        if (!$this->canRemit()) {
            return ['success' => false, 'httpCode' => 403, 'message' => 'Only Treasury staff can remit to BIR.'];
        }
        try {
            $f = $this->remittanceDvFor($dvId);
            if (isset($f['error'])) {
                return $f['error'];
            }
            $dv = $f['dv'];
            if ($dv['status'] !== 'FOR_TREASURY') {
                return ['success' => false, 'httpCode' => 409, 'message' => "DV {$dv['dv_no']} is {$dv['status']} — it must be FOR_TREASURY (approved by Accounting) before it can be remitted."];
            }

            // Same order as DeductionRemittanceService::remit(): the payment JEV and the receipt first, the release last — DisbursementVoucherService::changeStatus()
            // opens and commits its own transaction, so anything that must be atomic with it has to be written before it, and a failure rolls everything back.
            App\Execute('BEGIN', 'DB');
            self::$remitting = true;
            try {
                $gl  = new GeneralLedgerService();
                $jev = $gl->createPaymentJev($dvId, $bankAccountId, (float) $dv['amount'], 'Remittance to BIR (DV ' . $dv['dv_no'] . ')', $userId);
            } finally {
                self::$remitting = false;
            }
            if (!($jev['success'] ?? false)) {
                App\Execute('ROLLBACK', 'DB');

                return ['success' => false, 'message' => $jev['message'] ?? 'Failed to post the payment entry.'];
            }
            if (!empty($jev['data']['jev_id'])) {
                $posted = $gl->postJev((int) $jev['data']['jev_id'], $userId);
                if (!($posted['success'] ?? false)) {
                    App\Execute('ROLLBACK', 'DB');

                    return ['success' => false, 'message' => $posted['message'] ?? 'Failed to post the payment entry.'];
                }
            }
            $this->insertReceipt($dvId, $in, $bankAccountId, 'REMIT', $userId);

            $released = (new DisbursementVoucherService())->changeStatus($dvId, 'RELEASED', $userId);
            if (!($released['success'] ?? false)) {
                App\Execute('ROLLBACK', 'DB');

                return $released;
            }

            return ['success' => true, 'message' => "DV {$dv['dv_no']} remitted to BIR and released."];
        } catch (\Throwable $e) {
            App\Execute('ROLLBACK', 'DB');
            App\LogError('RemittanceListService::remit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to remit.'];
        }
    }

    /**
     * Fallback: Remittance DV $dvId was RELEASED some other way (a check, an FTLA — before Remit existed, or by mistake): file BIR's receipt and proof so the month has
     * them, like DeductionRemittanceService::confirm(). Posts nothing and changes no status.
     */
    public function recordReceipt(int $dvId, array $b, int $userId): array
    {
        $in = $this->receiptInput($b);
        if (is_string($in)) {
            return ['success' => false, 'message' => $in];
        }
        if (!$this->canRecordReceipt()) {
            return ['success' => false, 'httpCode' => 403, 'message' => 'Only Treasury or Accounting staff can file BIR\'s receipt.'];
        }
        try {
            $f = $this->remittanceDvFor($dvId);
            if (isset($f['error'])) {
                return $f['error'];
            }
            $dv = $f['dv'];
            if ($dv['status'] !== 'RELEASED') {
                return ['success' => false, 'httpCode' => 409, 'message' => $dv['status'] === 'FOR_TREASURY'
                    ? "DV {$dv['dv_no']} is still with Treasury — use Remit, which pays BIR and files the receipt."
                    : "DV {$dv['dv_no']} is {$dv['status']} — its receipt can be filed once Treasury has released it."];
            }
            $bankAccountId = (int) ($b['bank_account_id'] ?? 0);
            $this->insertReceipt($dvId, $in, $bankAccountId, 'RECORD', $userId);

            return ['success' => true, 'message' => "BIR's receipt for DV {$dv['dv_no']} is on file."];
        } catch (\Throwable $e) {
            App\LogError('RemittanceListService::recordReceipt ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to file the receipt.'];
        }
    }

    /**
     * The "BIR (Tax)" section of Check Preparation's Remittances tab (Treasury): the Remittance DVs waiting for Treasury (FOR_TREASURY) and the ones it already
     * released, newest month first, each with what it pays by BIR return — `forms`: the return each tax is reported on for that month (EWT: 0619-E, or the quarterly
     * 1601-EQ in the quarter's 3rd month; withholding VAT: 1600-VT; percentage tax: 1600-PT) with its amount — and BIR's `receipt` once Treasury has remitted it.
     * The annual 1604-E (the year's EWT, every month) is the section's own button, not a row's. Filter: `fiscal_yr`.
     */
    public function treasuryList(array $filters = []): array
    {
        try {
            if (!$this->linkTableReady()) {
                return ['success' => true, 'data' => [], 'can_remit' => false, 'can_record_receipt' => false, 'years' => []];
            }
            $year  = ctype_digit((string) ($filters['fiscal_yr'] ?? '')) ? (int) $filters['fiscal_yr'] : 0;
            $lines = App\ExecuteRows(
                "SELECT i.remit_dv_id, i.remit_dv_no, i.remit_dv_status, i.type_key, i.atc_code, i.amount, i.pay_date
                   FROM ({$this->itemsSql()}) i
                  WHERE i.type_key IN ({$this->remitKeysSql()}) AND i.remit_dv_id IS NOT NULL AND i.remit_dv_status IN ('FOR_TREASURY', 'RELEASED')",
                'DB'
            ) ?: [];
            $dvs = [];
            foreach ($lines as $l) {
                $id = (int) $l['remit_dv_id'];
                $d  = &$dvs[$id];
                $d ??= ['dv_id' => $id, 'dv_no' => $l['remit_dv_no'], 'status' => $l['remit_dv_status'], 'period' => '', 'amount' => 0.0, 'by' => []];
                $ym = substr((string) $l['pay_date'], 0, 7);
                if ($d['period'] === '' || $ym < $d['period']) {
                    $d['period'] = $ym;
                }
                $amt = round((float) $l['amount'], 2);
                $key = $this->formKey($l['type_key'] ?? null, $l['atc_code'] ?? null);
                $d['amount']      += $amt;
                $d['by'][$key]     = ($d['by'][$key] ?? 0.0) + $amt;
                unset($d);
            }
            $years = [];
            $rows  = [];
            foreach ($dvs as $d) {
                [$y, $m] = array_map('intval', explode('-', $d['period'] . '-0'));
                $years[$y] = true;
                if ($year && $y !== $year) {
                    continue;
                }
                $forms = [];
                foreach (['EWT' => $m % 3 === 0 ? '1601-EQ' : '0619-E', 'VAT' => '1600-VT', 'PT' => '1600-PT'] as $tax => $form) {
                    if (($d['by'][$tax] ?? 0) > 0) {
                        $forms[] = ['tax' => $tax, 'form' => $form, 'amount' => round($d['by'][$tax], 2)];
                    }
                }
                $rows[] = [
                    'dv_id' => $d['dv_id'], 'dv_no' => $d['dv_no'], 'status' => $d['status'], 'period' => $d['period'], 'fiscal_yr' => $y, 'month' => $m,
                    'period_label' => $this->periodLabel($d['period']), 'amount' => round($d['amount'], 2), 'forms' => $forms,
                    'receipt' => $this->receiptFor($d['dv_id']),
                ];
            }
            // waiting for Treasury first, then the released ones — each newest month first
            usort($rows, fn ($a, $b) => [$a['status'] === 'FOR_TREASURY' ? 0 : 1, $b['period'], $b['dv_no']] <=> [$b['status'] === 'FOR_TREASURY' ? 0 : 1, $a['period'], $a['dv_no']]);
            krsort($years);

            return ['success' => true, 'data' => $rows, 'years' => array_keys($years), 'can_remit' => $this->canRemit(), 'can_record_receipt' => $this->canRecordReceipt()];
        } catch (\Throwable $e) {
            App\LogError('RemittanceListService::treasuryList ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the BIR remittances.'];
        }
    }

    /** True when DV $dvId is a Remittance DV from this page — DisbursementVoucherService skips the FMD step for it (it has nothing to obligate). */
    public function isRemittanceDv(int $dvId): bool
    {
        return $dvId > 0 && $this->linkTableReady()
            && (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->tLink} WHERE remit_dv_id = {$dvId}", 'DB') > 0;
    }

    /** DisbursementVoucherService::fetchById(): what this Remittance DV pays (month, breakdown, voucher schedule), or null for any other DV. */
    public function forDv(int $dvId): ?array
    {
        if (!$this->linkTableReady()) {
            return null;
        }
        try {
            $period = App\ExecuteScalar(
                "SELECT to_char(MIN({$this->payDateSql('src')}), 'YYYY-MM')
                   FROM {$this->tLink} l JOIN {$this->tDv} src ON src.dv_id = l.source_dv_id
                  WHERE l.remit_dv_id = {$dvId}",
                'DB'
            );
            if (!$period) {
                return null;
            }

            return $this->remittanceView((string) $period, $this->monthLines((string) $period, 'linked', $dvId));
        } catch (\Throwable $e) {
            // never block viewing a DV over its remittance link
            App\LogError('RemittanceListService::forDv ' . $e->getMessage());

            return null;
        }
    }
}
