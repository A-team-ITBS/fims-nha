<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 1601-EQ — Quarterly Remittance Return of Creditable Income Taxes Withheld (Expanded) (January 2019 ENCS), for ONE quarter
 * (payload { fiscal_yr, month } — any month of the quarter; the Remittance List opens it from the quarter's 3rd month, where the EWT goes on this
 * return instead of a 0619-E). PDF only: _shared/template/bir_1601eq.pdf (the old ACCOUNTING template with its AcroForm fields: YEAR, QTR_n,
 * TIN…, ATC_13–18 / BASE / RATE / TAX rows, I19–I31 + `_C` centavo combs, P32–P35 payment rows) filled with pdftk (PrintService::fillPdfForm());
 * the field map is the old ACCOUNTING generate_1601eq_overlay.php's (BIR1601EQGenerator::buildFieldMap()).
 *
 * The figures come from the Remittance List's own lines, like the 0619-E (RemittanceListService::fetchTaxLines(), scope ALL, month by month):
 * EWT-type ATC lines only — a percentage tax (OPT, 1600-PT) and a withholding VAT (WG, 1600-VT) are left out.
 *   19      the quarter's EWT (locked) — Part II's rows 13–18, one per ATC code and rate (a 7th and later go on an attached sheet);
 *   20 / 21 the remittances of the 1st / 2nd month — prefilled with those months' EWT (what their 0619-E carried), editable;
 *   Part III the 3rd month's payment, prefilled from its released BIR Remittance DV(s).
 * The print preview first shows an Edit Form prefilled by prefill() (GET /print/prefill/bir1601eq?year=&month=); the edits travel in the
 * payload (EDITABLE keys) and are not saved.
 */
class Bir1601eqPrintService
{
    private const TEMPLATE = 'bir_1601eq.pdf';
    private const ROWS     = 6;   // Part II rows 13–18 on the form; more go on an attached sheet

    public const EDITABLE = [
        'amended', 'sheets_attached', 'rdo_code', 'contact_number', 'email',
        'i20', 'i21', 'i22', 'i23', 'i24', 'i27', 'i28', 'i29', 'over_option',
        'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry',
        'payment_row', 'pay_bank', 'pay_no', 'pay_date', 'pay_amt', 'pay_specify',
    ];
    private const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /** The Edit Form's data: { editable, locked: {year, quarter, months [{month, month_name, ewt}], agent_*, atc [{atc_code, nature, rate, base, amount}], vouchers, remit_dvs, not_remitted, figures {i19…i31}} }. */
    public function prefill(int $year, int $month): array
    {
        [$d, $set] = $this->load($year, $month);
        $ed = self::editableDefaults($d, $set);

        return [
            'editable' => $ed,
            'locked'   => [
                'year' => $year, 'quarter' => $d['quarter'], 'months' => $d['months'],
                'agent_tin' => $set['bir_payor_tin'], 'agent_name' => $set['bir_payor_name'], 'agent_address' => $set['bir_payor_address'],
                'agent_zip' => $set['bir_payor_zip'],
                'atc' => $d['atc'], 'vouchers' => $d['vouchers'], 'remit_dvs' => $d['remit_dvs'], 'not_remitted' => $d['not_remitted'],
                'figures' => self::figures($d, $ed),
            ],
        ];
    }

    /** The form's field values. Payload: { fiscal_yr, month } + optionally the EDITABLE values. */
    public function model(array $p): array
    {
        $year  = (int) ($p['fiscal_yr'] ?? 0);
        $month = (int) ($p['month'] ?? 0);
        [$d, $set] = $this->load($year, $month);
        $def = self::editableDefaults($d, $set);
        $v   = [];
        foreach (self::EDITABLE as $k) {   // an edited value (blank included) wins over the prefilled one
            $v[$k] = array_key_exists($k, $p) && $p[$k] !== null ? (is_bool($p[$k]) ? $p[$k] : PrintService::text($p[$k])) : $def[$k];
        }
        $i = self::figures($d, $v);
        if ($i['i31'] >= 0) {
            $v['over_option'] = '';   // only for an over-remittance
        }

        $s      = static fn (string $k) => trim((string) ($v[$k] ?? ''));
        $digits = static fn (string $x) => preg_replace('/\D/', '', $x);
        $check  = static fn (bool $on) => $on ? 'X' : '';
        $date8  = static fn (string $x) => ($t = strtotime($x)) ? date('mdY', $t) : '';
        $yes    = static fn ($x) => in_array($x, [true, 1, '1', 'true', 'on', 'yes', 'YES'], true);
        $f = [];
        // amounts: pesos right-aligned in their boxes (11; 12 for a row's tax base), centavos in 2 (`_C`); zero prints as 0 . 00
        $amt = function (string $field, float $x, int $boxes = 11) use (&$f) {
            $x   = round($x, 2);
            $abs = abs($x);
            $f[$field]        = str_pad(($x < 0 ? '-' : '') . (string) (int) floor($abs), $boxes, ' ', STR_PAD_LEFT);
            $f[$field . '_C'] = sprintf('%02d', (int) round(($abs - floor($abs)) * 100));
        };
        $tin      = $digits($set['bir_payor_tin']);
        $tinParts = [substr($tin, 0, 3), substr($tin, 3, 3), substr($tin, 6, 3), str_pad(substr($tin, 9, 5), 5, '0', STR_PAD_LEFT)];
        $addr     = self::splitAddress(strtoupper($set['bir_payor_address']));

        $f += [
            // 1–5
            'YEAR' => (string) $year,
            'QTR_1' => $check($d['quarter'] === 1), 'QTR_2' => $check($d['quarter'] === 2), 'QTR_3' => $check($d['quarter'] === 3), 'QTR_4' => $check($d['quarter'] === 4),
            'AMENDED_YES' => $check($yes($v['amended'])), 'AMENDED_NO' => $check(!$yes($v['amended'])),
            'WITHHELD_YES' => $check($i['i19'] > 0), 'WITHHELD_NO' => $check($i['i19'] <= 0),
            'NSA' => $s('sheets_attached'),
            // Part I — NHA as withholding agent (6–12)
            'TIN' => $tinParts[0], 'TIN_1' => $tinParts[1], 'TIN_2' => $tinParts[2], 'TIN_3' => $tinParts[3],
            'RDO' => $s('rdo_code'), 'WTH_NAME' => strtoupper($set['bir_payor_name']),
            'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => $addr[1], 'ZIP_CODE' => $set['bir_payor_zip'],
            'CONTACT_NO' => $digits($s('contact_number')), 'PRIVATE' => '', 'GOVERNMENT' => 'X', 'EMAIL_ADDRESS' => $s('email'),
            // over-remittance: mark one box (only when item 31 is negative)
            'OVER_REFUND' => $check($s('over_option') === 'refund'), 'OVER_TCC' => $check($s('over_option') === 'tcc'), 'OVER_CARRY' => $check($s('over_option') === 'carry'),
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'),
            'DATE_ISSUE' => ($x = strtotime($s('tax_agent_issue'))) ? date('m/d/Y', $x) : '',
            'DATE_EXPIRY' => ($x = strtotime($s('tax_agent_expiry'))) ? date('m/d/Y', $x) : '',
            // page 2 header
            'P2_TIN' => str_pad(implode('', $tinParts), 14, '0'), 'P2_WTH_NAME' => strtoupper($set['bir_payor_name']),
        ];
        // Part II rows 13–18: one per ATC code and rate (a 7th and later go on an attached sheet — the Edit Form says so)
        for ($n = 13; $n < 13 + self::ROWS; $n++) {
            $l = $d['atc'][$n - 13] ?? null;
            if ($l) {
                $f["ATC_{$n}"]  = $l['atc_code'];
                $f["RATE_{$n}"] = $l['rate'] === null ? '' : rtrim(rtrim(number_format((float) $l['rate'], 2), '0'), '.') . '%';
                $amt("BASE_{$n}", (float) $l['base'], 12);
                $amt("TAX_{$n}", (float) $l['amount']);
            } else {
                foreach (["ATC_{$n}", "RATE_{$n}", "BASE_{$n}", "BASE_{$n}_C", "TAX_{$n}", "TAX_{$n}_C"] as $k) {
                    $f[$k] = '';
                }
            }
        }
        for ($n = 19; $n <= 31; $n++) {
            $amt("I{$n}", $i["i{$n}"]);
        }
        // Part III — details of payment: one row (32 cash / bank debit memo, 33 check, 34 tax debit memo, 35 others) carries it
        $row = (int) $v['payment_row'];
        foreach ([32, 33, 34, 35] as $r) {
            $on = $r === $row;
            if ($r !== 34) {
                $f["P{$r}_BANK"] = $on ? strtoupper($s('pay_bank')) : '';
            }
            $f["P{$r}_NO"]   = $on ? substr($s('pay_no'), -6) : '';   // the Number column has 6 boxes: a longer number keeps its last 6
            $f["P{$r}_DATE"] = $on ? $date8($s('pay_date')) : '';
            if ($on) {
                $amt("P{$r}_AMT", (float) str_replace(',', '', $s('pay_amt')));
            } else {
                $f["P{$r}_AMT"]   = '';
                $f["P{$r}_AMT_C"] = '';
            }
        }
        $f['P35_SPECIFY'] = $row === 35 ? mb_substr(strtoupper($s('pay_specify')), 0, 7) : '';   // 7 boxes

        return ['fields' => $f, 'file_base' => sprintf('BIR1601EQ-%04d-Q%d', $year, $d['quarter'])];
    }

    /** The filled 1601-EQ as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm(self::TEMPLATE, $m['fields']);
    }

    /**
     * The quarter's EWT (Remittance List lines of its three months, percentage tax and withholding VAT left out) and NHA's settings — or
     * throws for a quarter without any EWT.
     */
    private function load(int $year, int $month): array
    {
        if ($year < 2000 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Pick the year and month (of the quarter) of the BIR 1601-EQ.');
        }
        $quarter = intdiv($month - 1, 3) + 1;
        $first   = ($quarter - 1) * 3 + 1;

        // only EWT: an ATC line whose code is an EWT code (fims.atc_codes.tax_type 'EWT' — not OPT percentage tax for 1600-PT, nor WG withholding VAT
        // WV010 / WV020 for 1600-VT, which the list also files under its EWT key), or an EWT deduction line without an ATC
        $ewtCodes = array_column(App\ExecuteRows("SELECT atc_code FROM fims.atc_codes WHERE tax_type = 'EWT'", 'DB') ?: [], 'atc_code');
        $natures  = [];
        foreach (App\ExecuteRows('SELECT atc_code, description FROM fims.atc_codes', 'DB') ?: [] as $r) {
            $natures[$r['atc_code']] = PrintService::text($r['description']);
        }

        $atc = [];
        $months = [];
        $vouchers = [];
        $remit = [];
        $notRemitted = 0.0;
        $svc = new RemittanceListService();
        for ($m = $first; $m < $first + 3; $m++) {
            $res = $svc->fetchTaxLines(['period' => sprintf('%04d-%02d', $year, $m), 'scope' => 'ALL']);
            if (empty($res['success'])) {
                throw new \RuntimeException($res['message'] ?? 'Failed to load the month\'s taxes.');
            }
            $lines = array_filter($res['data'] ?? [], static fn ($l) => $l['type_key'] === 'EWT'
                && ((string) $l['atc_code'] === '' || in_array((string) $l['atc_code'], $ewtCodes, true)));
            $sum = 0.0;
            foreach ($lines as $l) {
                $code = (string) ($l['atc_code'] ?? '');
                $rate = $l['rate'] !== null && $l['rate'] !== '' ? (float) $l['rate'] : null;
                $key  = $code . '|' . $rate;
                $atc[$key] ??= ['atc_code' => $code, 'nature' => $natures[$code] ?? 'EWT (no ATC code)', 'rate' => $rate, 'base' => 0.0, 'amount' => 0.0];
                $atc[$key]['base']   += (float) $l['base'];
                $atc[$key]['amount'] += (float) $l['amount'];
                $sum += (float) $l['amount'];
                $vouchers[$l['dv_id']] = true;
                if ($m === $first + 2) {   // Part III is the 3rd month's payment
                    if ($l['remit_status'] === 'REMITTED' && $l['remit_dv_id']) {
                        $remit[(int) $l['remit_dv_id']] = true;
                    } else {
                        $notRemitted += (float) $l['amount'];
                    }
                }
            }
            $months[] = ['month' => $m, 'month_name' => self::MONTHS[$m], 'ewt' => round($sum, 2)];
        }
        if (!$atc) {
            throw new \InvalidArgumentException('No expanded withholding tax (EWT) was withheld in the ' . self::ordinal($quarter) . " quarter of {$year} — nothing to report on BIR 1601-EQ.");
        }
        ksort($atc);
        $atc = array_map(static fn ($a) => ['base' => round($a['base'], 2), 'amount' => round($a['amount'], 2)] + $a, array_values($atc));

        // the BIR Remittance DV(s) that paid the 3rd month: number and release date (from the status log; the DV's own dates otherwise)
        $remitDvs = [];
        if ($remit) {
            $ids = implode(', ', array_keys($remit));
            foreach (App\ExecuteRows(
                "SELECT dv.dv_no, COALESCE(MAX(l.changed_at) FILTER (WHERE l.status = 'RELEASED'), dv.updated_at, dv.dv_date)::date AS released
                   FROM fims.disbursement_vouchers dv
                   LEFT JOIN fims.status_change_log l ON l.status_for = 'disbursement_voucher' AND l.record_id = dv.dv_id::text
                  WHERE dv.dv_id IN ({$ids}) GROUP BY dv.dv_id ORDER BY dv.dv_no",
                'DB'
            ) ?: [] as $r) {
                $remitDvs[] = ['dv_no' => $r['dv_no'], 'date' => (string) $r['released']];
            }
        }

        $set = Bir2307PrintService::agencySettings() + ['bir_payor_rdo' => '', 'bir_payor_contact' => '', 'bir_payor_email' => ''];
        foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ('bir_payor_rdo', 'bir_payor_contact', 'bir_payor_email')", 'DB') ?: [] as $r) {
            if (trim((string) $r['setting_value']) !== '') {
                $set[$r['setting_key']] = PrintService::text($r['setting_value']);
            }
        }

        return [[
            'quarter' => $quarter, 'months' => $months, 'i19' => round(array_sum(array_column($atc, 'amount')), 2), 'atc' => $atc,
            'vouchers' => count($vouchers), 'remit_dvs' => $remitDvs, 'not_remitted' => round($notRemitted, 2),
        ], $set];
    }

    /**
     * The EDITABLE values before any edit. 20 / 21: the 1st / 2nd month's EWT (what their 0619-E remitted). Part III: the 3rd month's BIR
     * Remittance DV(s), when that month's EWT is all remitted, as "35 Others" — for the amount still due (item 31).
     */
    private static function editableDefaults(array $d, array $set): array
    {
        $dvs  = $d['remit_dvs'];
        $paid = $dvs && $d['not_remitted'] <= 0;
        $i    = self::figures($d, ['i20' => $d['months'][0]['ewt'], 'i21' => $d['months'][1]['ewt']]);

        return [
            'amended' => false, 'sheets_attached' => count($d['atc']) > self::ROWS ? '1' : '',
            'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'], 'email' => $set['bir_payor_email'],
            'i20' => number_format($d['months'][0]['ewt'], 2, '.', ''), 'i21' => number_format($d['months'][1]['ewt'], 2, '.', ''),
            'i22' => '0.00', 'i23' => '0.00', 'i24' => '0.00', 'i27' => '0.00', 'i28' => '0.00', 'i29' => '0.00', 'over_option' => '',
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '',
            'payment_row' => $paid ? '35' : '', 'pay_bank' => '', 'pay_no' => '',   // the BIR receipt / eROR no. is not kept for a Remittance DV — typed in
            'pay_date' => $paid ? (string) max(array_column($dvs, 'date')) : '', 'pay_amt' => $paid ? number_format(max(0.0, $i['i31']), 2, '.', '') : '',
            'pay_specify' => $paid ? 'DV' : '',   // 35's "specify" has 7 boxes — the DV number(s) are in the Edit Form's note (locked.remit_dvs)
        ];
    }

    /** Items 19–31: 19 the quarter's EWT (locked), 20–24 and 27–29 typed, with the form's totals (25, 26, 30, 31). */
    private static function figures(array $d, array $v): array
    {
        $n = static fn ($k) => round((float) str_replace(',', '', (string) ($v[$k] ?? 0)), 2);
        $i = ['i19' => $d['i19'], 'i20' => $n('i20'), 'i21' => $n('i21'), 'i22' => $n('i22'), 'i23' => $n('i23'), 'i24' => $n('i24'),
              'i27' => $n('i27'), 'i28' => $n('i28'), 'i29' => $n('i29')];
        $i['i25'] = round($i['i20'] + $i['i21'] + $i['i22'] + $i['i23'] + $i['i24'], 2);
        $i['i26'] = round($i['i19'] - $i['i25'], 2);
        $i['i30'] = round($i['i27'] + $i['i28'] + $i['i29'], 2);
        $i['i31'] = round($i['i26'] + $i['i30'], 2);
        ksort($i, SORT_NATURAL);

        return $i;
    }

    private static function ordinal(int $q): string
    {
        return [1 => '1st', '2nd', '3rd', '4th'][$q];
    }

    /** NHA's address over the form's two lines (split at a comma near the middle when it is long). */
    private static function splitAddress(string $a): array
    {
        if (mb_strlen($a) <= 60) {
            return [$a, ''];
        }
        $cut = mb_strrpos(mb_substr($a, 0, 60), ',');

        return $cut ? [trim(mb_substr($a, 0, $cut + 1)), trim(mb_substr($a, $cut + 1))] : [mb_substr($a, 0, 60), trim(mb_substr($a, 60))];
    }
}
