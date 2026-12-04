<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 0619-E — Monthly Remittance Form of Creditable Income Taxes Withheld (Expanded) (January 2018), for ONE month
 * (payload { fiscal_yr, month }). PDF only: _shared/template/bir_0619e.pdf (the old ACCOUNTING template with its AcroForm fields:
 * MONTH, YEAR, DUE_DATE, TIN…, I14–I18 + `_C` centavo combs, P19–P22 payment rows) filled with pdftk (PrintService::fillPdfForm());
 * the field map is the old ACCOUNTING generate_0619e_overlay.php's.
 *
 * Filed for the 1st and 2nd month of a quarter only — the 3rd month's EWT goes on the quarterly 1601-EQ, so a 3rd month is refused.
 *
 * Opened from the Remittance List (DV Processing → Remittance List) for the month shown. The figures come from that page's own lines
 * (RemittanceListService::fetchTaxLines(), scope ALL — every EWT line of the month's released vouchers, remitted or not): vendor ATC /
 * EWT deduction lines and the CoSW workers' EWT. Only EWT-type ATC codes count: a percentage-tax ATC (tax_type OPT, e.g. WB080 —
 * 1600-PT) and a withholding-VAT ATC (tax_type WG, WV010 / WV020 — 1600-VT) are left out. The print preview first shows an Edit Form prefilled by prefill()
 * (GET /print/prefill/bir0619e?year=&month=):
 *   locked   — 1 the month, 2 the due date (10th of the next month), Part I NHA (TIN, name, address, ZIP), 14 the month's EWT, the ATC
 *              breakdown, and the totals computed from the typed items (16, 17D, 18);
 *   editable — 3 amended?, 7 RDO, 10 contact no., 12 email, 15 amount remitted on a previously filed form (amended), 17A–17C
 *              penalties, the signatory, the tax agent, and Part III's payment (prefilled from the month's BIR Remittance DV(s)).
 * The edits travel in the payload (EDITABLE keys) and are not saved.
 */
class Bir0619ePrintService
{
    private const TEMPLATE = 'bir_0619e.pdf';

    public const EDITABLE = [
        'amended', 'rdo_code', 'contact_number', 'email', 'i15', 'i17a', 'i17b', 'i17c',
        'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry',
        'payment_row', 'pay_bank', 'pay_no', 'pay_date', 'pay_amt', 'pay_specify',
    ];
    private const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    /** The Edit Form's data: { editable: {…EDITABLE}, locked: {year, month, month_name, due_date, agent_*, atc [{atc_code, nature, rate, base, amount}], vouchers, remit_dvs, figures {i14…i18}} }. */
    public function prefill(int $year, int $month): array
    {
        [$d, $set] = $this->load($year, $month);
        $ed = self::editableDefaults($d, $set);

        return [
            'editable' => $ed,
            'locked'   => [
                'year' => $year, 'month' => $month, 'month_name' => self::MONTHS[$month], 'due_date' => $d['due_date'],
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

        $s      = static fn (string $k) => trim((string) ($v[$k] ?? ''));
        $digits = static fn (string $x) => preg_replace('/\D/', '', $x);
        $check  = static fn (bool $on) => $on ? 'X' : '';
        $date8  = static fn (string $x) => ($t = strtotime($x)) ? date('mdY', $t) : '';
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
        $addr = self::splitAddress(strtoupper($set['bir_payor_address']));

        $f += [
            // 1–4 (5 ATC WME10 and 6 tax type WE are printed on the form)
            'MONTH' => sprintf('%02d', $month), 'YEAR' => (string) $year, 'DUE_DATE' => $date8($d['due_date']),
            'AMENDED_YES' => $check($yes($v['amended'])), 'AMENDED_NO' => $check(!$yes($v['amended'])),
            'WITHHELD_YES' => $check($i['i14'] > 0), 'WITHHELD_NO' => $check($i['i14'] <= 0),
            // Part I — NHA as withholding agent (7–13)
            'TIN' => substr($tin, 0, 3), 'TIN_1' => substr($tin, 3, 3), 'TIN_2' => substr($tin, 6, 3), 'TIN_3' => str_pad(substr($tin, 9, 5), 5, '0', STR_PAD_LEFT),
            'RDO' => $s('rdo_code'), 'WTH_NAME' => strtoupper($set['bir_payor_name']),
            'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => $addr[1], 'ZIP_CODE' => $set['bir_payor_zip'],
            'CONTACT_NO' => $digits($s('contact_number')), 'PRIVATE' => '', 'GOVERNMENT' => 'X', 'EMAIL_ADDRESS' => $s('email'),
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'),
            'DATE_ISSUE' => ($x = strtotime($s('tax_agent_issue'))) ? date('m/d/Y', $x) : '',
            'DATE_EXPIRY' => ($x = strtotime($s('tax_agent_expiry'))) ? date('m/d/Y', $x) : '',
        ];
        // Part II — tax remittance (14–18)
        foreach (['14', '15', '16', '17A', '17B', '17C', '17D', '18'] as $n) {
            $amt("I{$n}", $i['i' . strtolower($n)]);
        }
        // Part III — details of payment: one row (19 cash / bank debit memo, 20 check, 21 tax debit memo, 22 others) carries it
        $row = (int) $v['payment_row'];
        foreach ([19, 20, 21, 22] as $r) {
            $on = $r === $row;
            if ($r !== 21) {
                $f["P{$r}_BANK"] = $on ? strtoupper($s('pay_bank')) : '';
            }
            $f["P{$r}_NO"]   = $on ? substr($s('pay_no'), -6) : '';   // the Number column has 6 boxes: a longer number keeps its last 6
            $f["P{$r}_DATE"] = $on ? $date8($s('pay_date')) : '';
            if ($on) {
                $amt("P{$r}_AMT", (float) str_replace(',', '', $s('pay_amt')));
            } else {
                $f["P{$r}_AMT"] = '';
                $f["P{$r}_AMT_C"] = '';
            }
        }
        $f['P22_SPECIFY'] = $row === 22 ? strtoupper($s('pay_specify')) : '';

        return ['fields' => $f, 'file_base' => sprintf('BIR0619E-%04d-%02d', $year, $month)];
    }

    /** The filled 0619-E as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm(self::TEMPLATE, $m['fields']);
    }

    /**
     * The month's EWT (Remittance List lines, percentage tax left out) and NHA's settings — or throws for a 3rd month of a quarter
     * (1601-EQ) or a month without any EWT.
     */
    private function load(int $year, int $month): array
    {
        if ($year < 2000 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Pick the year and month of the BIR 0619-E.');
        }
        if ($month % 3 === 0) {
            throw new \InvalidArgumentException(self::MONTHS[$month] . " is the last month of a quarter — its EWT is filed on the quarterly BIR 1601-EQ, not on 0619-E.");
        }
        $res = (new RemittanceListService())->fetchTaxLines(['period' => sprintf('%04d-%02d', $year, $month), 'scope' => 'ALL']);
        if (empty($res['success'])) {
            throw new \RuntimeException($res['message'] ?? 'Failed to load the month\'s taxes.');
        }
        // only EWT: an ATC line whose code is an EWT code (fims.atc_codes.tax_type 'EWT' — not OPT percentage tax for 1600-PT, nor WG
        // withholding VAT WV010 / WV020 for 1600-VT, which the list also files under its EWT key), or an EWT deduction line without an ATC
        $ewt = array_column(App\ExecuteRows("SELECT atc_code FROM fims.atc_codes WHERE tax_type = 'EWT'", 'DB') ?: [], 'atc_code');
        $lines = array_values(array_filter($res['data'] ?? [], static fn ($l) => $l['type_key'] === 'EWT'
            && ((string) $l['atc_code'] === '' || in_array((string) $l['atc_code'], $ewt, true))));
        if (!$lines) {
            throw new \InvalidArgumentException('No expanded withholding tax (EWT) was withheld in ' . self::MONTHS[$month] . " {$year} — nothing to report on BIR 0619-E.");
        }

        // the ATC breakdown (a deduction line without an ATC is grouped as "EWT (no ATC)")
        $natures = [];
        foreach (App\ExecuteRows('SELECT atc_code, description FROM fims.atc_codes', 'DB') ?: [] as $r) {
            $natures[$r['atc_code']] = PrintService::text($r['description']);
        }
        $atc = [];
        $vouchers = [];
        $remit = [];
        $notRemitted = 0.0;
        foreach ($lines as $l) {
            $code = (string) ($l['atc_code'] ?? '');
            $key = $code . '|' . (string) $l['rate'];
            $atc[$key] ??= ['atc_code' => $code !== '' ? $code : 'EWT (no ATC)', 'nature' => $natures[$code] ?? '', 'rate' => $l['rate'] !== null ? (float) $l['rate'] : null,
                            'base' => 0.0, 'amount' => 0.0, 'lines' => 0];
            $atc[$key]['base'] += (float) $l['base'];
            $atc[$key]['amount'] += (float) $l['amount'];
            $atc[$key]['lines']++;
            $vouchers[$l['dv_id']] = true;
            if ($l['remit_status'] === 'REMITTED' && $l['remit_dv_id']) {
                $remit[(int) $l['remit_dv_id']] = (string) $l['remit_dv_no'];
            } else {
                $notRemitted += (float) $l['amount'];
            }
        }
        ksort($atc);
        $atc = array_map(static fn ($a) => ['base' => round($a['base'], 2), 'amount' => round($a['amount'], 2)] + $a, array_values($atc));

        // the BIR Remittance DV(s) that paid the month: number, release date, and the whole DV amount (EWT + VAT + percentage tax)
        $remitDvs = [];
        if ($remit) {
            $ids = implode(', ', array_keys($remit));
            foreach (App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, dv.gross_amount, COALESCE(MAX(l.changed_at) FILTER (WHERE l.status = 'RELEASED'), dv.updated_at, dv.dv_date)::date AS released
                   FROM fims.disbursement_vouchers dv
                   LEFT JOIN fims.status_change_log l ON l.status_for = 'disbursement_voucher' AND l.record_id = dv.dv_id::text
                  WHERE dv.dv_id IN ({$ids}) GROUP BY dv.dv_id ORDER BY dv.dv_no",
                'DB'
            ) ?: [] as $r) {
                $remitDvs[] = ['dv_no' => $r['dv_no'], 'date' => (string) $r['released'], 'amount' => round((float) $r['gross_amount'], 2)];
            }
        }

        $next = mktime(0, 0, 0, $month + 1, 10, $year);   // due on the 10th of the following month
        $set = Bir2307PrintService::agencySettings() + ['bir_payor_rdo' => '', 'bir_payor_contact' => '', 'bir_payor_email' => ''];
        foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ('bir_payor_rdo', 'bir_payor_contact', 'bir_payor_email')", 'DB') ?: [] as $r) {
            if (trim((string) $r['setting_value']) !== '') {
                $set[$r['setting_key']] = PrintService::text($r['setting_value']);
            }
        }

        return [[
            'i14' => round(array_sum(array_column($atc, 'amount')), 2), 'atc' => $atc, 'vouchers' => count($vouchers),
            'remit_dvs' => $remitDvs, 'not_remitted' => round($notRemitted, 2), 'due_date' => date('Y-m-d', $next),
        ], $set];
    }

    /** The EDITABLE values before any edit. Part III: the month's BIR Remittance DV(s), when the month's EWT is all remitted, as "22 Others". */
    private static function editableDefaults(array $d, array $set): array
    {
        $dvs = $d['remit_dvs'];
        $paid = $dvs && $d['not_remitted'] <= 0;

        return [
            'amended' => false, 'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'], 'email' => $set['bir_payor_email'],
            'i15' => '0.00', 'i17a' => '0.00', 'i17b' => '0.00', 'i17c' => '0.00',
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '',
            'payment_row' => $paid ? '22' : '', 'pay_bank' => '', 'pay_no' => '',   // the BIR receipt / eROR no. is not kept for a Remittance DV — typed in
            'pay_date' => $paid ? (string) max(array_column($dvs, 'date')) : '', 'pay_amt' => $paid ? number_format($d['i14'], 2, '.', '') : '',
            'pay_specify' => $paid ? 'DV' : '',   // 22's "specify" has 7 boxes — the DV number(s) are in the Edit Form's note (locked.remit_dvs)
        ];
    }

    /** Items 14–18: 14 the month's EWT (locked), 15 / 17A–C typed, with the form's totals. */
    private static function figures(array $d, array $v): array
    {
        $n = static fn ($k) => round((float) str_replace(',', '', (string) ($v[$k] ?? 0)), 2);
        $i = ['i14' => $d['i14'], 'i15' => $n('i15'), 'i17a' => $n('i17a'), 'i17b' => $n('i17b'), 'i17c' => $n('i17c')];
        $i['i16']  = round($i['i14'] - $i['i15'], 2);
        $i['i17d'] = round($i['i17a'] + $i['i17b'] + $i['i17c'], 2);
        $i['i18']  = round($i['i16'] + $i['i17d'], 2);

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
