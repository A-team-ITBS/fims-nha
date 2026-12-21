<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Index of Payment — per-vendor utility billing history (the manual
 * spreadsheet's billing list, simplified down to what the schema actually
 * carries: DV#/date/particulars/department-project, gross, withholding tax
 * (2% FT / 2% EWT / 5% VAT), net amount).
 *
 * Read-only. No utility-account table — a utility company is just a
 * fims.vendors row (vendor_type = 'SERVICE_PROVIDER', e.g. Meralco,
 * Maynilad); every DV paid to that vendor is read as a line of its billing
 * history. There is no UI anywhere yet to maintain account-level metadata
 * (customer account number, application/SI number, meter readings), so none
 * of that is modeled — if that's needed later it belongs on a page that
 * writes it, not invented here with no way to keep it current.
 *
 * Withholding tax is read live from the DV's fims.disbursement_voucher_atc_lines
 * (2% FT = ATC 'WC160', 2% EWT = 'WB020', 5% VAT = 'WV010'/'WV020').
 */
class IndexOfPaymentService
{
    /** List of utility (SERVICE_PROVIDER) vendors for the picker. */
    public function fetchUtilityVendors(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT vendor_id, vendor_name, tin
                 FROM fims.vendors
                 WHERE vendor_type = 'SERVICE_PROVIDER'
                 ORDER BY vendor_name",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('IndexOfPaymentService::fetchUtilityVendors ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch utility vendors.'];
        }
    }

    public function fetchIndexOfPayment(int $vendorId): array
    {
        try {
            $vendor = App\ExecuteRow(
                "SELECT vendor_id, vendor_name, tin FROM fims.vendors WHERE vendor_id = " . (int) $vendorId,
                'DB'
            );

            if (!$vendor) {
                return ['success' => false, 'message' => 'Vendor not found.'];
            }

            $dvRows = App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.dv_date, dv.dept_project, dv.particulars, dv.gross_amount,
                        COALESCE(ft.amt, 0)   AS ft,
                        COALESCE(ewt.amt, 0)  AS ewt,
                        COALESCE(vatl.amt, 0) AS vat
                 FROM fims.disbursement_vouchers dv
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = dv.dv_id AND a.atc_code = 'WC160'
                 ) ft ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = dv.dv_id AND a.atc_code = 'WB020'
                 ) ewt ON TRUE
                 LEFT JOIN LATERAL (
                     SELECT SUM(a.withholding_tax) AS amt FROM fims.disbursement_voucher_atc_lines a
                     WHERE a.dv_id = dv.dv_id AND a.atc_code IN ('WV010', 'WV020')
                 ) vatl ON TRUE
                 WHERE dv.vendor_id = " . (int) $vendorId . "
                 ORDER BY dv.dv_date NULLS LAST, dv.dv_id",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $this->build($vendor, $dvRows)];
        } catch (\Exception $e) {
            App\LogError('IndexOfPaymentService::fetchIndexOfPayment ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to fetch the Index of Payment report.'];
        }
    }

    private function build(array $vendor, array $dvRows): array
    {
        $bills = [];
        $tGross = $tFt = $tEwt = $tVat = $tNet = 0.0;

        foreach ($dvRows as $r) {
            $gross = (float) $r['gross_amount'];
            $ft = (float) $r['ft'];
            $ewt = (float) $r['ewt'];
            $vat = (float) $r['vat'];
            $net = round($gross - $ft - $ewt - $vat, 2);

            $bills[] = [
                'dv_id' => (int) $r['dv_id'],
                'dv_no' => $r['dv_no'],
                'dv_date' => $r['dv_date'],
                'dept_project' => $r['dept_project'],
                'particulars' => $r['particulars'],
                'gross' => round($gross, 2),
                'ft' => round($ft, 2),
                'ewt' => round($ewt, 2),
                'vat' => round($vat, 2),
                'net' => $net,
            ];

            $tGross += $gross;
            $tFt += $ft;
            $tEwt += $ewt;
            $tVat += $vat;
            $tNet += $net;
        }

        return [
            'vendor' => [
                'vendor_id' => (int) $vendor['vendor_id'],
                'vendor_name' => $vendor['vendor_name'],
                'tin' => $vendor['tin'],
            ],
            'bills' => $bills,
            'totals' => [
                'gross' => round($tGross, 2),
                'ft' => round($tFt, 2),
                'ewt' => round($tEwt, 2),
                'vat' => round($tVat, 2),
                'net' => round($tNet, 2),
            ],
        ];
    }
}
