<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 1601-C — Monthly Remittance Return of Income Taxes Withheld on Compensation (January 2018 ENCS), for ONE calendar month
 * (payload { fiscal_yr, month }). PDF only: _shared/template/bir_1601c.pdf (the old ACCOUNTING template with its 130 AcroForm
 * fields: MONTH, YEAR, TIN…, I14–I36 + `_C` centavo combs, P37–P40 payment rows, S1–S3 Schedule 1) filled with pdftk
 * (PrintService::fillPdfForm()); the field map is the old ACCOUNTING generate_1601c_overlay.php's.
 *
 * Opened from Payroll → Remittance (the BIR line of a month). Like the 2307 / 2316, the print preview first shows an Edit Form
 * prefilled by prefill() (GET /print/prefill/bir1601c?year=&month=):
 *   locked   — 1 the month; Part I NHA (TIN, name, address, ZIP — fims.app_settings / Bir2307PrintService's fallback values);
 *              Part II's payroll figures (PayrollManagementService::bir1601cFigures() — every EMPLOYEE payroll of the month,
 *              Regular and Special; CoSW is not compensation): 14 total compensation, 17 13th month & other benefits (₱90,000
 *              cap, year-to-date), 18 de minimis (limits, year-to-date), 19 contributions, 20 other non-taxable (PERA),
 *              25 taxes withheld — and the totals computed from them (21, 22, 24, 27, 30, 31, 35, 36);
 *   editable — 2 amended?, 4 sheets attached, 7 RDO, 10 contact no., 12 email, 13 tax relief, 15 / 16 (minimum wage earners —
 *              none at NHA), 23 (employees at ₱250,000 & below a year), 26 adjustment from previous months, 28 / 29 earlier
 *              remittances, 32–34 penalties, the signatory, the tax agent, and Part III's payment (prefilled from the month's BIR
 *              payroll remittance DV — Deductions & Remittances).
 * The edits travel in the payload (EDITABLE keys) and are not saved.
 */
class Bir1601cPrintService
{
    private const TEMPLATE = 'bir_1601c.pdf';

    // NHA's return details not on the 2307 / 2316 (fims.app_settings keys → default)
    private const EXTRA_SETTINGS = ['bir_payor_rdo' => '', 'bir_payor_contact' => '', 'bir_payor_email' => ''];

    public const EDITABLE = [
        'amended', 'sheets_attached', 'rdo_code', 'contact_number', 'email', 'relief', 'relief_specify',
        'i15', 'i16', 'i20_specify', 'i23', 'i26', 'i28', 'i29', 'i29_specify', 'i32', 'i33', 'i34',
        'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry',
        'payment_row', 'pay_bank', 'pay_no', 'pay_date', 'pay_amt', 'pay_specify',
    ];
    private const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /** The Edit Form's data: { editable: {…EDITABLE}, locked: {year, month, month_name, payrolls, employees, agent_*, figures {i14…i36}, remittances} }. */
    public function prefill(int $year, int $month): array
    {
        [$fig, $set] = $this->load($year, $month);
        $ed = self::editableDefaults($fig, $set);

        return [
            'editable' => $ed,
            'locked'   => [
                'year' => $year, 'month' => $month, 'month_name' => self::MONTHS[$month],
                'payrolls' => $fig['payrolls'], 'employees' => $fig['employees'], 'remittances' => $fig['remittances'],
                'per_employee' => $fig['per_employee'],   // the Edit Form's "Show computation" table — the items' figures per employee
                'agent_tin' => $set['bir_payor_tin'], 'agent_name' => $set['bir_payor_name'], 'agent_address' => $set['bir_payor_address'],
                'agent_zip' => $set['bir_payor_zip'],
                'figures' => self::figures($fig, $ed),
            ],
        ];
    }

    /** The form's field values. Payload: { fiscal_yr, month } + optionally the EDITABLE values. */
    public function model(array $p): array
    {
        $year  = (int) ($p['fiscal_yr'] ?? 0);
        $month = (int) ($p['month'] ?? 0);
        [$fig, $set] = $this->load($year, $month);
        $def = self::editableDefaults($fig, $set);
        $v   = [];
        foreach (self::EDITABLE as $k) {   // an edited value (blank included) wins over the prefilled one
            $v[$k] = array_key_exists($k, $p) && $p[$k] !== null ? (is_bool($p[$k]) ? $p[$k] : PrintService::text($p[$k])) : $def[$k];
        }
        $i = self::figures($fig, $v);

        $s      = static fn (string $k) => trim((string) ($v[$k] ?? ''));
        $digits = static fn (string $x) => preg_replace('/\D/', '', $x);
        $check  = static fn (bool $on) => $on ? 'X' : '';
        $date8  = static fn (string $k) => ($x = strtotime($s($k))) ? date('mdY', $x) : '';
        $yes    = static fn ($x) => in_array($x, [true, 1, '1', 'true', 'on', 'yes', 'YES'], true);
        $f = [];
        // amounts: pesos right-aligned in their 11 boxes, centavos in 2 (`_C`); zero prints as 0 . 00 (the old generator's combs)
        $amt = function (string $field, float $x) use (&$f) {
            $x = round($x, 2);
            $abs = abs($x);
            $f[$field]        = str_pad(($x < 0 ? '-' : '') . (string) (int) floor($abs), 11, ' ', STR_PAD_LEFT);
            $f[$field . '_C'] = sprintf('%02d', (int) round(($abs - floor($abs)) * 100));
        };
        $tin = $digits($set['bir_payor_tin']);
        $tinParts = [substr($tin, 0, 3), substr($tin, 3, 3), substr($tin, 6, 3), str_pad(substr($tin, 9, 5), 5, '0', STR_PAD_LEFT)];
        $addr = self::splitAddress(strtoupper($set['bir_payor_address']));

        $f += [
            // 1–5 (5 ATC WW010 is printed on the form)
            'MONTH' => sprintf('%02d', $month), 'YEAR' => (string) $year,
            'AMENDED_YES' => $check($yes($v['amended'])), 'AMENDED_NO' => $check(!$yes($v['amended'])),
            'WITHHELD_YES' => $check($i['i25'] > 0), 'WITHHELD_NO' => $check($i['i25'] <= 0),
            'NSA' => $s('sheets_attached'),
            // Part I — NHA as withholding agent (6–13A)
            'TIN' => $tinParts[0], 'TIN_1' => $tinParts[1], 'TIN_2' => $tinParts[2], 'TIN_3' => $tinParts[3],
            'RDO' => $s('rdo_code'), 'WTH_NAME' => strtoupper($set['bir_payor_name']),
            'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => $addr[1], 'ZIP_CODE' => $set['bir_payor_zip'],
            'CONTACT_NO' => $digits($s('contact_number')), 'PRIVATE' => '', 'GOVERNMENT' => 'X', 'EMAIL_ADDRESS' => $s('email'),
            'RELIEF_YES' => $check($yes($v['relief'])), 'RELIEF_NO' => $check(!$yes($v['relief'])),
            'RELIEF_SPECIFY' => $yes($v['relief']) ? strtoupper($s('relief_specify')) : '',
            'I20_SPECIFY' => $s('i20_specify'), 'I29_SPECIFY' => $s('i29_specify'),
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'),
            'DATE_ISSUE' => ($x = strtotime($s('tax_agent_issue'))) ? date('m/d/Y', $x) : '',
            'DATE_EXPIRY' => ($x = strtotime($s('tax_agent_expiry'))) ? date('m/d/Y', $x) : '',
            // page 2 header
            'P2_TIN' => str_pad($digits(implode('', $tinParts)), 14, '0'), 'P2_WTH_NAME' => strtoupper($set['bir_payor_name']),
        ];
        // Part II — computation of tax (14–36)
        for ($n = 14; $n <= 36; $n++) {
            $amt("I{$n}", $i["i{$n}"]);
        }
        // Part III — details of payment: one row (37 cash / bank debit memo, 38 check, 39 tax debit memo, 40 others) carries it
        $row = (int) $v['payment_row'];
        foreach ([37, 38, 39, 40] as $r) {
            $on = $r === $row;
            if ($r !== 39) {
                $f["P{$r}_BANK"] = $on ? strtoupper($s('pay_bank')) : '';
            }
            $f["P{$r}_NO"]   = $on ? substr($s('pay_no'), -6) : '';   // the Number column has 6 boxes: a longer number keeps its last 6
            $f["P{$r}_DATE"] = $on ? $date8('pay_date') : '';
            if ($on) {
                $amt("P{$r}_AMT", (float) str_replace(',', '', $s('pay_amt')));
            } else {
                $f["P{$r}_AMT"] = '';
                $f["P{$r}_AMT_C"] = '';
            }
        }
        $f['P40_SPECIFY'] = $row === 40 ? strtoupper($s('pay_specify')) : '';
        // Part IV — Schedule 1 (adjustments from previous months): not kept by FIMS — item 26 is typed in; the rows stay blank
        foreach ([1, 2, 3] as $n) {
            foreach (['MONTH', 'DATE', 'BANK', 'NO'] as $c) {
                $f["S{$n}_{$c}"] = '';
            }
            foreach (['PAID', 'DUE', 'ADJ'] as $c) {
                $f["S{$n}_{$c}"] = '';
                $f["S{$n}_{$c}_C"] = '';
            }
        }
        $f['S_TOTAL_ADJ'] = '';
        $f['S_TOTAL_ADJ_C'] = '';

        return ['fields' => $f, 'file_base' => sprintf('BIR1601C-%04d-%02d', $year, $month)];
    }

    /** The filled 1601-C (both pages) as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm(self::TEMPLATE, $m['fields']);
    }

    /** The month's payroll figures and NHA's settings — or throws when the month has no employee payroll. */
    private function load(int $year, int $month): array
    {
        $fig = (new PayrollManagementService())->bir1601cFigures($year, $month);
        if (!$fig['payrolls']) {
            throw new \InvalidArgumentException('No employee payroll was imported for ' . (self::MONTHS[$month] ?? 'that month') . " {$year} — nothing to report on BIR 1601-C.");
        }
        $set = Bir2307PrintService::agencySettings() + self::EXTRA_SETTINGS;
        $keys = implode(', ', array_map(static fn ($k) => "'{$k}'", array_keys(self::EXTRA_SETTINGS)));
        foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ({$keys})", 'DB') ?: [] as $r) {
            if (trim((string) $r['setting_value']) !== '') {
                $set[$r['setting_key']] = PrintService::text($r['setting_value']);
            }
        }

        return [$fig, $set];
    }

    /** The EDITABLE values before any edit. Part III: the month's BIR payroll remittance DV (when there is one) as "40 Others". */
    private static function editableDefaults(array $fig, array $set): array
    {
        $rem = $fig['remittances'];
        $paid = round(array_sum(array_column($rem, 'amount')), 2);

        return [
            'amended' => false, 'sheets_attached' => '', 'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'],
            'email' => $set['bir_payor_email'], 'relief' => false, 'relief_specify' => '',
            'i15' => '0.00', 'i16' => '0.00', 'i20_specify' => 'PERA', 'i23' => '0.00', 'i26' => '0.00', 'i28' => '0.00', 'i29' => '0.00',
            'i29_specify' => '', 'i32' => '0.00', 'i33' => '0.00', 'i34' => '0.00',
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '',
            'payment_row' => $rem ? '40' : '', 'pay_bank' => '', 'pay_no' => $rem ? (string) $rem[0]['no'] : '',   // the BIR receipt / eROR no. (Confirm Receipt)
            'pay_date' => $rem ? (string) substr((string) $rem[0]['date'], 0, 10) : '', 'pay_amt' => $rem ? number_format($paid, 2, '.', '') : '',
            'pay_specify' => $rem ? 'DV' : '',   // 40's "specify" has 7 boxes — the DV number(s) are in the Edit Form's note (locked.remittances)
        ];
    }

    /** Items 14–36: the payroll's (locked) and the typed ones (editable), with the form's totals. */
    private static function figures(array $fig, array $v): array
    {
        $n = static fn ($k) => round((float) str_replace(',', '', (string) ($v[$k] ?? 0)), 2);
        $i = ['i14' => $fig['i14'], 'i15' => $n('i15'), 'i16' => $n('i16'), 'i17' => $fig['i17'], 'i18' => $fig['i18'], 'i19' => $fig['i19'],
              'i20' => $fig['i20'], 'i23' => $n('i23'), 'i25' => $fig['i25'], 'i26' => $n('i26'), 'i28' => $n('i28'), 'i29' => $n('i29'),
              'i32' => $n('i32'), 'i33' => $n('i33'), 'i34' => $n('i34')];
        $i['i21'] = round($i['i15'] + $i['i16'] + $i['i17'] + $i['i18'] + $i['i19'] + $i['i20'], 2);
        $i['i22'] = round($i['i14'] - $i['i21'], 2);
        $i['i24'] = round($i['i22'] - $i['i23'], 2);
        $i['i27'] = round($i['i25'] + $i['i26'], 2);
        $i['i30'] = round($i['i28'] + $i['i29'], 2);
        $i['i31'] = round($i['i27'] - $i['i30'], 2);
        $i['i35'] = round($i['i32'] + $i['i33'] + $i['i34'], 2);
        $i['i36'] = round($i['i31'] + $i['i35'], 2);
        ksort($i, SORT_NATURAL);

        return $i;
    }

    /** NHA's address over item 9's two lines (split at a comma near the middle when it is long). */
    private static function splitAddress(string $a): array
    {
        if (mb_strlen($a) <= 60) {
            return [$a, ''];
        }
        $cut = mb_strrpos(mb_substr($a, 0, 60), ',');

        return $cut ? [trim(mb_substr($a, 0, $cut + 1)), trim(mb_substr($a, $cut + 1))] : [mb_substr($a, 0, 60), trim(mb_substr($a, 60))];
    }
}
