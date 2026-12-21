<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Index of Payment — per-utility-account billing tracker (the manual
 * spreadsheet: Type of Utilities / Name of Project / Application Number / SI
 * Number / Customer Account No. / TIN No. header, then one row per billing
 * period with DV#, previous/present reading, current/other charges,
 * withholding tax (2% FT / 2% EWT / 5% VAT), net amount, remarks).
 *
 * Read-only. Withholding tax is read live from the linked DV's
 * fims.disbursement_voucher_atc_lines (2% FT = ATC 'WC160', 2% EWT = 'WB020',
 * 5% VAT = 'WV010'/'WV020') — nothing is snapshotted on fims.utility_bills
 * itself, same convention as StatusOfPaymentService. "Name of Project /
 * Department" is likewise not free text on the account — it is read live via
 * project_code -> fims.project.project_name, the same existing table
 * StatusOfPaymentService's project data comes from.
 */
class IndexOfPaymentService
{
    /** List of utility accounts for the picker. */
    public function fetchUtilityAccounts(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT ua.utility_account_id, ua.utility_type, ua.customer_account_no, pr.project_name, v.vendor_name
                 FROM fims.utility_accounts ua
                 JOIN fims.vendors v ON v.vendor_id = ua.vendor_id
                 LEFT JOIN fims.project pr ON pr.project_code = ua.project_code
                 ORDER BY ua.utility_type, ua.customer_account_no",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('IndexOfPaymentService::fetchUtilityAccounts ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch utility accounts.'];
        }
    }

    public function fetchIndexOfPayment(int $utilityAccountId): array
    {
        try {
            $account = App\ExecuteRow(
                "SELECT ua.utility_account_id, ua.utility_type, pr.project_name, ua.application_number,
                        ua.si_number, ua.customer_account_no, ua.tin_no, v.vendor_name
                 FROM fims.utility_accounts ua
                 JOIN fims.vendors v ON v.vendor_id = ua.vendor_id
                 LEFT JOIN fims.project pr ON pr.project_code = ua.project_code
                 WHERE ua.utility_account_id = " . (int) $utilityAccountId,
                'DB'
            );

            if (!$account) {
                return ['success' => false, 'message' => 'Utility account not found.'];
            }

            $billRows = App\ExecuteRows(
                "SELECT b.bill_id, b.dv_id, b.billing_period_from, b.billing_period_to,
                        b.previous_reading, b.present_reading, b.current_charges, b.other_charges,
                        b.is_bill_deposit, b.remarks,
                        dv.dv_no,
                        COALESCE(ft.amt, 0)  AS ft,
                        COALESCE(ewt.amt, 0) AS ewt,
                        COALESCE(vatl.amt, 0) AS vat
                 FROM fims.utility_bills b
                 LEFT JOIN fims.disbursement_vouchers dv ON dv.dv_id = b.dv_id
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = b.dv_id AND a.atc_code = 'WC160'
                 ) ft ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = b.dv_id AND a.atc_code = 'WB020'
                 ) ewt ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = b.dv_id AND a.atc_code IN ('WV010', 'WV020')
                 ) vatl ON TRUE
                 WHERE b.utility_account_id = " . (int) $utilityAccountId . "
                 ORDER BY b.billing_period_from NULLS FIRST, b.bill_id",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->build($account, $billRows)];
        } catch (\Exception $e) {
            App\LogError('IndexOfPaymentService::fetchIndexOfPayment ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Index of Payment report.'];
        }
    }

    private function build(array $account, array $billRows): array
    {
        $bills = [];
        $tCurrent = $tOther = $tFt = $tEwt = $tVat = $tNet = 0.0;

        foreach ($billRows as $r) {
            if (App\ConvertToBool($r['is_bill_deposit'])) {
                $bills[] = [
                    'bill_id' => (int) $r['bill_id'],
                    'is_bill_deposit' => true,
                    'billing_period_from' => $r['billing_period_from'],
                    'billing_period_to' => $r['billing_period_to'],
                    'dv_no' => null,
                    'previous_reading' => null,
                    'present_reading' => null,
                    'current_charges' => null,
                    'other_charges' => null,
                    'ft' => null,
                    'ewt' => null,
                    'vat' => null,
                    'net' => null,
                    'remarks' => $r['remarks'],
                ];
                continue;
            }

            $current = (float) $r['current_charges'];
            $other = (float) $r['other_charges'];
            $ft = (float) $r['ft'];
            $ewt = (float) $r['ewt'];
            $vat = (float) $r['vat'];
            $net = round($current + $other - $ft - $ewt - $vat, 2);

            $bills[] = [
                'bill_id' => (int) $r['bill_id'],
                'is_bill_deposit' => false,
                'billing_period_from' => $r['billing_period_from'],
                'billing_period_to' => $r['billing_period_to'],
                'dv_no' => $r['dv_no'],
                'previous_reading' => $r['previous_reading'] !== null ? (float) $r['previous_reading'] : null,
                'present_reading' => $r['present_reading'] !== null ? (float) $r['present_reading'] : null,
                'current_charges' => round($current, 2),
                'other_charges' => round($other, 2),
                'ft' => round($ft, 2),
                'ewt' => round($ewt, 2),
                'vat' => round($vat, 2),
                'net' => $net,
                'remarks' => $r['remarks'],
            ];

            $tCurrent += $current;
            $tOther += $other;
            $tFt += $ft;
            $tEwt += $ewt;
            $tVat += $vat;
            $tNet += $net;
        }

        return [
            'account' => [
                'utility_account_id' => (int) $account['utility_account_id'],
                'utility_type' => $account['utility_type'],
                'vendor_name' => $account['vendor_name'],
                'project_name' => $account['project_name'],
                'application_number' => $account['application_number'],
                'si_number' => $account['si_number'],
                'customer_account_no' => $account['customer_account_no'],
                'tin_no' => $account['tin_no'],
            ],
            'bills' => $bills,
            'totals' => [
                'current_charges' => round($tCurrent, 2),
                'other_charges' => round($tOther, 2),
                'ft' => round($tFt, 2),
                'ewt' => round($tEwt, 2),
                'vat' => round($tVat, 2),
                'net' => round($tNet, 2),
            ],
        ];
    }
}
