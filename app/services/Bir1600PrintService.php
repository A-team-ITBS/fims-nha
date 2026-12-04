<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 1600-PT / 1600-VT — Monthly Remittance Return of Other Percentage Taxes Withheld (PT) / of Value-Added Tax Withheld (VT)
 * (January 2018 ENCS), for ONE month (payload { fiscal_yr, month }). The two forms share one layout and the same AcroForm field names
 * (the old ACCOUNTING generate_1600pt_overlay.php's map): MONTH, YEAR (2 digits), TIN…, Part II rows 13–17 (ATC_n, BASE_n, RATE_n,
 * TAX_n — one per ATC code and rate), items I18–I27 with `_C` centavo combs, P28–P31 payment rows, and page 2's Schedule 1 (S1_1…S1_5
 * — one row per payee). PDF only: _shared/template/bir_1600pt.pdf / bir_1600vt.pdf filled with pdftk (PrintService::fillPdfForm()).
 * This class is the shared part; Bir1600ptPrintService / Bir1600vtPrintService pick the form (TYPE).
 *
 * The figures come from the Remittance List's own lines (RemittanceListService::fetchTaxLines(), scope ALL — the month's released
 * vouchers, remitted or not; the month is the voucher's DV date, as on that page):
 *   PT — the ATC lines whose code is a percentage tax (fims.atc_codes.tax_type OPT, or a WB… code): CoSW workers' WB080 3 % and any
 *        vendor's percentage tax;
 *   VT — the ATC lines whose code is a withholding VAT (tax_type WG — WV010 / WV020) and the VAT deduction lines.
 * The print preview first shows an Edit Form prefilled by prefill() (GET /print/prefill/bir1600pt?year=&month=):
 *   locked   — 1 the month, Part I NHA (TIN, name, address, ZIP), Part II rows 13–17 and 18, Schedule 1's payees, and the totals
 *              computed from the typed items (21, 22, 26, 27);
 *   editable — 2 amended?, 4 sheets attached, 6 RDO, 9 contact no., 11 email, 12 tax relief, 19 tax remitted on a previously filed
 *              return (amended), 20 other remittances, 23–25 penalties, the signatory, the tax agent, and Part III's payment
 *              (prefilled from the month's BIR Remittance DV(s)).
 * The edits travel in the payload (EDITABLE keys) and are not saved.
 */
abstract class Bir1600PrintService
{
    /** 'PT' or 'VT' — the subclass's form. */
    protected const TYPE = '';

    public const EDITABLE = [
        'amended', 'sheets_attached', 'rdo_code', 'contact_number', 'email', 'relief', 'relief_specify',
        'i19', 'i20', 'i23', 'i24', 'i25',
        'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry',
        'payment_row', 'pay_bank', 'pay_no', 'pay_date', 'pay_amt', 'pay_specify',
    ];
    private const ROWS = 5;   // Part II rows 13–17 and Schedule 1's rows on the form; more go on an attached sheet
    private const MONTHS = [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    private const TITLE = ['PT' => 'percentage tax', 'VT' => 'value-added tax'];

    /** The Edit Form's data: { editable, locked: {year, month, month_name, agent_*, atc [{atc_code, nature, rate, base, amount}], payees [...], remit_dvs, figures {i18…i27}} }. */
    public function prefill(int $year, int $month): array
    {
        [$d, $set] = $this->load($year, $month);
        $ed = self::editableDefaults($d, $set);

        return [
            'editable' => $ed,
            'locked'   => [
                'type' => static::TYPE, 'year' => $year, 'month' => $month, 'month_name' => self::MONTHS[$month],
                'agent_tin' => $set['bir_payor_tin'], 'agent_name' => $set['bir_payor_name'], 'agent_address' => $set['bir_payor_address'],
                'agent_zip' => $set['bir_payor_zip'],
                'atc' => $d['atc'], 'payees' => $d['payees'], 'vouchers' => $d['vouchers'], 'remit_dvs' => $d['remit_dvs'], 'not_remitted' => $d['not_remitted'],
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
        $money  = static fn (float $x) => number_format(round($x, 2), 2);
        $f = [];
        // amounts: pesos right-aligned in their 12 boxes, centavos in 2 (`_C`); zero prints as 0 . 00
        $amt = function (string $field, float $x) use (&$f) {
            $x = round($x, 2);
            $abs = abs($x);
            $f[$field]        = str_pad(($x < 0 ? '-' : '') . (string) (int) floor($abs), 12, ' ', STR_PAD_LEFT);
            $f[$field . '_C'] = sprintf('%02d', (int) round(($abs - floor($abs)) * 100));
        };
        $tin = $digits($set['bir_payor_tin']);
        $tinParts = [substr($tin, 0, 3), substr($tin, 3, 3), substr($tin, 6, 3), str_pad(substr($tin, 9, 5), 5, '0', STR_PAD_LEFT)];
        $addr = self::splitAddress(strtoupper($set['bir_payor_address']), 40);

        $f += [
            // 1–4 — item 1 is MM / 20YY (the form prints "2 0")
            'MONTH' => sprintf('%02d', $month), 'YEAR' => substr((string) $year, -2),
            'AMENDED_YES' => $check($yes($v['amended'])), 'AMENDED_NO' => $check(!$yes($v['amended'])),
            'WITHHELD_YES' => $check($i['i18'] > 0), 'WITHHELD_NO' => $check($i['i18'] <= 0),
            'NSA' => $s('sheets_attached'),
            // Part I — NHA as withholding agent (5–12A)
            'TIN' => $tinParts[0], 'TIN_1' => $tinParts[1], 'TIN_2' => $tinParts[2], 'TIN_3' => $tinParts[3],
            'RDO' => $s('rdo_code'), 'WTH_NAME' => mb_substr(strtoupper($set['bir_payor_name']), 0, 40),
            'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => mb_substr($addr[1], 0, 31), 'ZIP_CODE' => $set['bir_payor_zip'],
            'CONTACT_NO' => $digits($s('contact_number')), 'PRIVATE' => '', 'GOVERNMENT' => 'X', 'EMAIL_ADDRESS' => $s('email'),
            'RELIEF_YES' => $check($yes($v['relief'])), 'RELIEF_NO' => $check(!$yes($v['relief'])),
            'RELIEF_SPECIFY' => $yes($v['relief']) ? strtoupper($s('relief_specify')) : '',
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'),
            'DATE_ISSUE' => ($x = strtotime($s('tax_agent_issue'))) ? date('m/d/Y', $x) : '',
            'DATE_EXPIRY' => ($x = strtotime($s('tax_agent_expiry'))) ? date('m/d/Y', $x) : '',
            // page 2 header
            'P2_TIN' => str_pad(implode('', $tinParts), 14, '0'), 'P2_WTH_NAME' => mb_substr(strtoupper($set['bir_payor_name']), 0, 24),
        ];
        // Part II rows 13–17: one per ATC code and rate (a 6th and later go on an attached sheet — the Edit Form says so)
        for ($n = 13; $n < 13 + self::ROWS; $n++) {
            $l = $d['atc'][$n - 13] ?? null;
            if ($l) {
                $f["ATC_{$n}"]  = (string) $l['atc_code'];
                $f["RATE_{$n}"] = str_pad(rtrim(rtrim(number_format((float) $l['rate'], 2), '0'), '.'), 2, ' ', STR_PAD_LEFT);
                $amt("BASE_{$n}", (float) $l['base']);
                $amt("TAX_{$n}", (float) $l['amount']);
            } else {
                foreach (["ATC_{$n}", "RATE_{$n}", "BASE_{$n}", "BASE_{$n}_C", "TAX_{$n}", "TAX_{$n}_C"] as $k) {
                    $f[$k] = '';
                }
            }
        }
        for ($n = 18; $n <= 27; $n++) {
            $amt("I{$n}", $i["i{$n}"]);
        }
        // Part III — details of payment: one row (28 cash / bank debit memo, 29 check, 30 tax debit memo, 31 others) carries it
        $row = (int) $v['payment_row'];
        foreach ([28, 29, 30, 31] as $r) {
            $on = $r === $row;
            if ($r !== 30) {
                $f["P{$r}_BANK"] = $on ? mb_substr(strtoupper($s('pay_bank')), 0, 5) : '';
            }
            $f["P{$r}_NO"]   = $on ? substr($s('pay_no'), -8) : '';   // the Number column has 8 boxes: a longer number keeps its last 8
            $f["P{$r}_DATE"] = $on ? $date8($s('pay_date')) : '';
            if ($on) {
                $amt("P{$r}_AMT", (float) str_replace(',', '', $s('pay_amt')));
            } else {
                $f["P{$r}_AMT"] = '';
                $f["P{$r}_AMT_C"] = '';
            }
        }
        $f['P31_SPECIFY'] = $row === 31 ? mb_substr(strtoupper($s('pay_specify')), 0, 7) : '';
        // page 2 — Schedule 1: the payees (5 rows on the form; more go on an attached sheet)
        for ($n = 1; $n <= self::ROWS; $n++) {
            $py = $d['payees'][$n - 1] ?? null;
            $f["S1_{$n}_SEQ"]    = $py ? (string) $n : '';
            $f["S1_{$n}_TIN"]    = $py ? self::shortTin($py['tin']) : '';
            $f["S1_{$n}_NAME"]   = $py ? strtoupper($py['name']) : '';
            $f["S1_{$n}_ATC"]    = $py ? $py['atc_code'] : '';
            $f["S1_{$n}_INCOME"] = $py ? $money($py['base']) : '';
            $f["S1_{$n}_RATE"]   = $py ? rtrim(rtrim(number_format((float) $py['rate'], 2), '0'), '.') . '%' : '';
            $f["S1_{$n}_TAX"]    = $py ? $money($py['amount']) : '';
        }

        return ['fields' => $f, 'file_base' => sprintf('BIR1600%s-%04d-%02d', static::TYPE, $year, $month)];
    }

    /** The filled form (both pages) as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm('bir_1600' . strtolower(static::TYPE) . '.pdf', $m['fields']);
    }

    /** Whether a Remittance List line belongs on this form (see the class comment). */
    private static function isMine(array $l, array $taxType): bool
    {
        $code = (string) ($l['atc_code'] ?? '');
        if (static::TYPE === 'PT') {
            return $code !== '' && (($taxType[$code] ?? '') === 'OPT' || str_starts_with($code, 'WB'));
        }

        return ($code !== '' && ($taxType[$code] ?? '') === 'WG') || ($code === '' && $l['type_key'] === 'VAT');
    }

    /** The month's lines for this form, grouped per ATC and per payee, with the remittance DV(s) — or throws when there are none. */
    private function load(int $year, int $month): array
    {
        if ($year < 2000 || $month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Pick the year and month of the BIR 1600-' . static::TYPE . '.');
        }
        $res = (new RemittanceListService())->fetchTaxLines(['period' => sprintf('%04d-%02d', $year, $month), 'scope' => 'ALL']);
        if (empty($res['success'])) {
            throw new \RuntimeException($res['message'] ?? 'Failed to load the month\'s taxes.');
        }
        $taxType = [];
        $natures = [];
        foreach (App\ExecuteRows('SELECT atc_code, tax_type, description FROM fims.atc_codes', 'DB') ?: [] as $r) {
            $taxType[$r['atc_code']] = (string) $r['tax_type'];
            $natures[$r['atc_code']] = PrintService::text($r['description']);
        }
        $lines = array_values(array_filter($res['data'] ?? [], fn ($l) => self::isMine($l, $taxType)));
        if (!$lines) {
            throw new \InvalidArgumentException('No ' . self::TITLE[static::TYPE] . ' was withheld in ' . self::MONTHS[$month] . " {$year} — nothing to report on BIR 1600-" . static::TYPE . '.');
        }

        // a vendor line carries no payee TIN — the voucher's (the vendor's, snapshotted on the DV)
        $dvIds = implode(', ', array_unique(array_map(static fn ($l) => (int) $l['dv_id'], $lines)));
        $dvTin = array_column(App\ExecuteRows("SELECT dv_id, employee_no_tin FROM fims.disbursement_vouchers WHERE dv_id IN ({$dvIds})", 'DB') ?: [], 'employee_no_tin', 'dv_id');

        $atc = [];
        $payees = [];
        $vouchers = [];
        $remit = [];
        $notRemitted = 0.0;
        foreach ($lines as $l) {
            $code = (string) ($l['atc_code'] ?? '');
            $rate = $l['rate'] !== null && $l['rate'] !== '' ? (float) $l['rate'] : null;
            $key = $code . '|' . $rate;
            $atc[$key] ??= ['atc_code' => $code !== '' ? $code : 'VAT', 'nature' => $natures[$code] ?? 'Withholding VAT', 'rate' => $rate, 'base' => 0.0, 'amount' => 0.0];
            $atc[$key]['base'] += (float) $l['base'];
            $atc[$key]['amount'] += (float) $l['amount'];

            $tin = trim((string) ($l['payee_tin'] ?: ($dvTin[$l['dv_id']] ?? '')));
            $pk = mb_strtoupper(trim((string) $l['claimant_name'])) . '|' . $key;
            $payees[$pk] ??= ['name' => PrintService::text($l['claimant_name']), 'tin' => $tin, 'atc_code' => $code, 'rate' => $rate, 'base' => 0.0, 'amount' => 0.0];
            $payees[$pk]['base'] += (float) $l['base'];
            $payees[$pk]['amount'] += (float) $l['amount'];

            $vouchers[$l['dv_id']] = true;
            if ($l['remit_status'] === 'REMITTED' && $l['remit_dv_id']) {
                $remit[(int) $l['remit_dv_id']] = true;
            } else {
                $notRemitted += (float) $l['amount'];
            }
        }
        ksort($atc);
        $r2 = static fn ($a) => ['base' => round($a['base'], 2), 'amount' => round($a['amount'], 2)] + $a;
        $atc = array_map($r2, array_values($atc));
        $payees = array_map($r2, array_values($payees));
        usort($payees, static fn ($a, $b) => strcmp($a['name'], $b['name']));

        // the BIR Remittance DV(s) that paid the month: number and release date (from the status log; the DV's own dates otherwise)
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
            'i18' => round(array_sum(array_column($atc, 'amount')), 2), 'atc' => $atc, 'payees' => $payees, 'vouchers' => count($vouchers),
            'remit_dvs' => $remitDvs, 'not_remitted' => round($notRemitted, 2),
        ], $set];
    }

    /** The EDITABLE values before any edit. Part III: the month's BIR Remittance DV(s), when this tax is all remitted, as "31 Others". */
    private static function editableDefaults(array $d, array $set): array
    {
        $dvs = $d['remit_dvs'];
        $paid = $dvs && $d['not_remitted'] <= 0;

        return [
            'amended' => false, 'sheets_attached' => count($d['atc']) > self::ROWS || count($d['payees']) > self::ROWS ? '1' : '',
            'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'], 'email' => $set['bir_payor_email'],
            'relief' => false, 'relief_specify' => '',
            'i19' => '0.00', 'i20' => '0.00', 'i23' => '0.00', 'i24' => '0.00', 'i25' => '0.00',
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '',
            'payment_row' => $paid ? '31' : '', 'pay_bank' => '', 'pay_no' => '',   // the BIR receipt / eROR no. is not kept for a Remittance DV — typed in
            'pay_date' => $paid ? (string) max(array_column($dvs, 'date')) : '', 'pay_amt' => $paid ? number_format($d['i18'], 2, '.', '') : '',
            'pay_specify' => $paid ? 'DV' : '',   // 31's "specify" has 7 boxes — the DV number(s) are in the Edit Form's note (locked.remit_dvs)
        ];
    }

    /** Items 18–27: 18 the month's tax (locked), 19 / 20 / 23–25 typed, with the form's totals. */
    private static function figures(array $d, array $v): array
    {
        $n = static fn ($k) => round((float) str_replace(',', '', (string) ($v[$k] ?? 0)), 2);
        $i = ['i18' => $d['i18'], 'i19' => $n('i19'), 'i20' => $n('i20'), 'i23' => $n('i23'), 'i24' => $n('i24'), 'i25' => $n('i25')];
        $i['i21'] = round($i['i19'] + $i['i20'], 2);
        $i['i22'] = round($i['i18'] - $i['i21'], 2);
        $i['i26'] = round($i['i23'] + $i['i24'] + $i['i25'], 2);
        $i['i27'] = round($i['i22'] + $i['i26'], 2);
        ksort($i, SORT_NATURAL);

        return $i;
    }

    /**
     * A payee's TIN for Schedule 1's narrow TIN column: 000-000-000 for a head office (branch all zeros), 000-000-000-<branch> otherwise.
     * The column's fields (S1_n_TIN) are set to auto-fit font size (/DA "/Helv 0 Tf") in _shared/template/bir_1600pt.pdf — at the form's
     * 7 pt only about 10 characters fit.
     */
    private static function shortTin(string $tin): string
    {
        $d = preg_replace('/\D/', '', $tin);
        if (strlen($d) < 9) {
            return $tin;
        }
        $branch = ltrim(substr($d, 9), '0');

        return substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6, 3) . ($branch !== '' ? '-' . substr($d, 9) : '');
    }

    /** NHA's address over the form's two lines (split at a comma near the end of the first line when it is long). */
    private static function splitAddress(string $a, int $width): array
    {
        if (mb_strlen($a) <= $width) {
            return [$a, ''];
        }
        $cut = mb_strrpos(mb_substr($a, 0, $width), ',');

        return $cut ? [trim(mb_substr($a, 0, $cut + 1)), trim(mb_substr($a, $cut + 1))] : [mb_substr($a, 0, $width), trim(mb_substr($a, $width))];
    }
}
