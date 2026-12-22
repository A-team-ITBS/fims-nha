<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Status of Payment on Contracts — per-contractor billing tracker (the manual
 * spreadsheet: Mobilization + progress billings, each with JEV#/DV#/Check#,
 * gross/retention/recoupment/withholding tax (2% EWT / 5% VAT)/net payment,
 * plus contract/advance-payment balances).
 *
 * The "contract" is NOT a table of its own — it is a row of the existing
 * fims.statement_work_accomplishments (SWA), the Infrastructure IAR record
 * (see "01 - table/50 - fims_statement_work_accomplishments.sql"). Contractor
 * /project/cost figures are read live through its allocation_id ->
 * fims.budget_allocation -> vendor/project/program, reusing
 * InfraIarService::fetchById() for that exact join rather than re-deriving
 * it — same convention InfraIarService itself uses ("nothing is kept on the
 * record ... read live from the RFA/project/program/vendor").
 *
 * Billing figures are read live from fims.disbursement_vouchers and its
 * deduction/ATC lines. A DV counts toward a contract when
 * disbursement_vouchers.swa_id matches; is_mobilization separates the one
 * advance-payment row from the regular progress billings, and
 * is_retention_release separates the retention payback row — both excluded
 * from the REGION billing totals (matching the paper form).
 */
class StatusOfPaymentService
{
    private InfraIarService $infra;

    public function __construct()
    {
        $this->infra = new InfraIarService();
    }

    /** List of contracts (SWA records) for the picker. */
    public function fetchContracts(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT s.swa_id, s.swa_number, s.contract, v.vendor_name,
                        COALESCE(pr.project_name, '') AS project_name
                 FROM fims.statement_work_accomplishments s
                 LEFT JOIN fims.budget_allocation a ON a.allocation_id = s.allocation_id
                 LEFT JOIN fims.vendors v ON v.vendor_id = a.vendor_id
                 LEFT JOIN fims.budget_allocation_project bap ON bap.allocation_id = a.allocation_id AND bap.deleted_at IS NULL
                 LEFT JOIN fims.project pr ON pr.project_code = bap.project_code
                 WHERE s.donation_details IS NULL
                 ORDER BY s.swa_number",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('StatusOfPaymentService::fetchContracts ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch contracts.'];
        }
    }

    public function fetchStatusOfPayment(int $swaId): array
    {
        try {
            $swa = $this->infra->fetchById($swaId);
            if (!$swa['success']) {
                return ['success' => false, 'message' => $swa['message'] ?? 'Contract not found.'];
            }
            $contract = $swa['data'];

            $dvRows = App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.dv_date, dv.gross_amount, dv.is_mobilization, dv.is_retention_release,
                        dv.billing_label, dv.percentage_accomplishment,
                        jev.jev_no,
                        chk.check_number, chk.check_date,
                        COALESCE(ret.amt, 0)  AS retention,
                        COALESCE(rec.amt, 0)  AS recoupment,
                        COALESCE(ewt.amt, 0)  AS ewt,
                        COALESCE(vatl.amt, 0) AS vat
                 FROM fims.disbursement_vouchers dv
                 LEFT JOIN fims.journal_entry_vouchers jev ON jev.dv_id = dv.dv_id
                 LEFT JOIN fims.checks chk ON chk.dv_id = dv.dv_id
                 LEFT JOIN LATERAL (
                     SELECT SUM(d.deduction_amount) AS amt
                     FROM fims.disbursement_voucher_deductions d
                     JOIN fims.deduction_types t ON t.deduction_type_id = d.deduction_type_id
                     WHERE d.dv_id = dv.dv_id AND t.code = 'RETENTION'
                 ) ret ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(d.deduction_amount) AS amt
                     FROM fims.disbursement_voucher_deductions d
                     JOIN fims.deduction_types t ON t.deduction_type_id = d.deduction_type_id
                     WHERE d.dv_id = dv.dv_id AND t.code = 'RECOUPMENT'
                 ) rec ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt
                     FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = dv.dv_id AND a.atc_code = 'WI150'
                 ) ewt ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt
                     FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = dv.dv_id AND a.atc_code IN ('WV010', 'WV020')
                 ) vatl ON TRUE
                 WHERE dv.swa_id = " . (int) $swaId . "
                 ORDER BY dv.dv_date NULLS LAST, dv.dv_id",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->build($contract, $dvRows)];
        } catch (\Exception $e) {
            App\LogError('StatusOfPaymentService::fetchStatusOfPayment ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Status of Payment on Contracts report.'];
        }
    }

    private function build(array $contract, array $dvRows): array
    {
        $mobilization = null;
        $billings = [];
        $tGross = $tRet = $tRec = $tEwt = $tVat = $tNet = 0.0;

        foreach ($dvRows as $r) {
            $gross = (float) $r['gross_amount'];
            $ret = (float) $r['retention'];
            $rec = (float) $r['recoupment'];
            $ewt = (float) $r['ewt'];
            $vat = (float) $r['vat'];
            $net = round($gross - $ret - $rec - $ewt - $vat, 2);

            $row = [
                'dv_id' => (int) $r['dv_id'],
                'dv_no' => $r['dv_no'],
                'jev_no' => $r['jev_no'],
                'check_number' => $r['check_number'],
                'check_date' => $r['check_date'],
                'period_covered' => $r['billing_label'],
                'percentage_accomplishment' => $r['percentage_accomplishment'] !== null ? (float) $r['percentage_accomplishment'] : null,
                'gross' => round($gross, 2),
                'retention' => round($ret, 2),
                'recoupment' => round($rec, 2),
                'ewt' => round($ewt, 2),
                'vat' => round($vat, 2),
                'net' => $net,
            ];

            if (App\ConvertToBool($r['is_mobilization'])) {
                $mobilization = $row;
                continue; // mobilization is excluded from the REGION billing totals
            }

            $billings[] = $row;

            if (App\ConvertToBool($r['is_retention_release'])) {
                continue; // pays back previously-withheld retention, not new contract billing — excluded from REGION totals
            }

            $tGross += $gross;
            $tRet += $ret;
            $tRec += $rec;
            $tEwt += $ewt;
            $tVat += $vat;
            $tNet += $net;
        }

        // Revised contract cost (original + approved variation orders), the InfraIarService figure — falls back to the RFA amount
        // when the RFA has no budget line items to compare against (see InfraIarService::rfaSource()).
        $contractAmount = (float) ($contract['contract_cost'] ?? 0);
        $mobilizationNet = $mobilization ? $mobilization['net'] : 0.0;

        return [
            'contract' => [
                'swa_id' => (int) $contract['swa_id'],
                'swa_number' => $contract['swa_number'],
                'contract_number' => $contract['contract'],
                'rfa_number' => $contract['rfa_number'] ?? null,
                'project_name' => $contract['project_name'] ?? null,
                'location' => $contract['location'] ?? null,
                'vendor_name' => $contract['contractor'] ?? null,
                'original_contract_cost' => round((float) ($contract['original_contract_cost'] ?? 0), 2),
                'variation_order' => round((float) ($contract['variation_order'] ?? 0), 2),
                'contract_amount' => round($contractAmount, 2),
                'date_started' => $contract['date_started'] ?? null,
                'contract_duration' => $contract['contract_duration'] ?? null,
                'completion_date_revised' => $contract['completion_date_revised'] ?? null,
            ],
            'mobilization' => $mobilization,
            'billings' => $billings,
            'totals' => [
                'gross' => round($tGross, 2),
                'retention' => round($tRet, 2),
                'recoupment' => round($tRec, 2),
                'ewt' => round($tEwt, 2),
                'vat' => round($tVat, 2),
                'net' => round($tNet, 2),
                'percent_accomplishment' => $contractAmount > 0 ? round($tGross / $contractAmount, 4) : 0,
            ],
            'balance_of_contract_cost' => round($contractAmount - $tGross, 2),
            'balance_of_advance_payment' => round($mobilizationNet - $tRec, 2),
        ];
    }
}
