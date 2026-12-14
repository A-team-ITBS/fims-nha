<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 1604-E — Annual Information Return of Creditable Income Taxes Withheld (Expanded) / Income Payments Exempt from Withholding
 * Tax (January 2018 ENCS), for ONE year (payload { fiscal_yr }). PDF only: _shared/template/bir_1604e.pdf (the old ACCOUNTING template
 * with its 175 AcroForm fields: YEAR (YY), TIN…, Q1–Q4_* (Schedule 1), M1–M12_* (Schedule 2), S3_n_* / S4_n_* (page 2)) filled with
 * pdftk (PrintService::fillPdfForm()). The alphalist of payees (Schedule 3) is also an .xlsx — the print preview's "Alphalist (Excel)".
 *
 * The figures come from the Remittance List's own lines, like the 0619-E / 1601-EQ (RemittanceListService::fetchTaxLines(), scope ALL,
 * month by month): EWT-type ATC lines only — a percentage tax (OPT, 1600-PT) and a withholding VAT (WG, 1600-VT) are left out.
 *   Schedule 1 (per BIR 1601-EQ) — each quarter's Taxes Withheld = that quarter's 1601-EQ item 19 (the quarter's EWT, locked — it
 *              reconciles to the alphalist); its date of remittance prefilled from the quarter's 3rd-month BIR Remittance DV(s) when
 *              all of that month is remitted; drawee bank, TRA / eROR / eAR no. and penalties typed in (not kept in FIMS);
 *   Schedule 2 (per BIR 1606 — withholding on the sale of real property) — not used by FIMS: left blank;
 *   Schedule 3 — the payees (name + ATC + rate) with income payment and tax withheld: on the form when they fit its 3 rows, else
 *              only the TOTAL (the full list is the alphalist — "Format Only" on the form);
 *   Schedule 4 (exempt payees) — not kept in FIMS: blank.
 * Opened from the Remittance List (Accounting). The print preview's Edit Form: prefill() — GET /print/prefill/bir1604e?year=.
 */
class Bir1604ePrintService
{
    private const TEMPLATE  = 'bir_1604e.pdf';
    private const S3_ROWS   = 3;    // Schedule 3 rows on the form
    private const LINE_CHARS = 40;  // the name / address comb fields (REG_ADDRESS_1 has 31)
    private const EXTRA_SETTINGS = ['bir_payor_rdo' => '', 'bir_payor_contact' => '', 'bir_payor_email' => ''];

    public const EDITABLE = [
        'amended', 'sheets_attached', 'rdo_code', 'contact_number', 'email',
        'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry', 'quarters',
    ];

    /** The Edit Form's data: { editable: {…EDITABLE, quarters [4 × {date, bank, tra, penalties}]}, locked: {year, agent_*, quarters [4 × {tax, remit_dvs, not_remitted}], payees, totals} }. */
    public function prefill(int $year): array
    {
        [$d, $set] = $this->load($year);

        return [
            'editable' => self::editableDefaults($d, $set),
            'locked'   => [
                'year' => $year, 'agent_tin' => $set['bir_payor_tin'], 'agent_name' => $set['bir_payor_name'],
                'agent_address' => $set['bir_payor_address'], 'agent_zip' => $set['bir_payor_zip'],
                'quarters' => array_map(static fn ($q) => ['tax' => $q['tax'], 'remit_dvs' => $q['remit_dvs'], 'not_remitted' => $q['not_remitted']], $d['quarters']),
                'payees' => $d['payees'], 'income' => $d['income'], 'tax' => $d['tax'], 'vouchers' => $d['vouchers'], 'rows' => self::S3_ROWS,
            ],
        ];
    }

    /** The form's field values. Payload: { fiscal_yr } + optionally the EDITABLE values. */
    public function model(array $p): array
    {
        $year = (int) ($p['fiscal_yr'] ?? 0);
        [$d, $set] = $this->load($year);
        $def = self::editableDefaults($d, $set);
        $v = [];
        foreach (self::EDITABLE as $k) {   // an edited value (blank included) wins over the prefilled one
            if ($k === 'quarters') {
                $sent = is_array($p['quarters'] ?? null) ? array_values($p['quarters']) : [];
                $v['quarters'] = array_map(static fn ($dq, $i) => array_merge($dq, is_array($sent[$i] ?? null) ? array_map(static fn ($x) => PrintService::text($x), $sent[$i]) : []),
                    $def['quarters'], array_keys($def['quarters']));
                continue;
            }
            $v[$k] = array_key_exists($k, $p) && $p[$k] !== null ? (is_bool($p[$k]) ? $p[$k] : PrintService::text($p[$k])) : $def[$k];
        }
        $s      = static fn (string $k) => trim((string) ($v[$k] ?? ''));
        $num    = static fn ($x) => round((float) str_replace(',', '', (string) $x), 2);
        $check  = static fn (bool $on) => $on ? 'X' : '';
        $yes    = static fn ($x) => in_array($x, [true, 1, '1', 'true', 'on', 'yes', 'YES'], true);
        $fmt    = static fn (float $x) => number_format(round($x, 2) == 0 ? 0.0 : round($x, 2), 2);
        $digits = static fn (string $x) => preg_replace('/\D/', '', $x);
        $mdy    = static fn ($x) => ($t = strtotime((string) $x)) ? date('m/d/Y', $t) : '';

        $tin      = $digits($set['bir_payor_tin']);
        $tinParts = [substr($tin, 0, 3), substr($tin, 3, 3), substr($tin, 6, 3), str_pad(substr($tin, 9, 5), 5, '0', STR_PAD_LEFT)];
        $name     = mb_substr(strtoupper($set['bir_payor_name']), 0, self::LINE_CHARS);
        $addr     = self::splitAddress(strtoupper($set['bir_payor_address']));

        $f = [
            // 1–3 (the year's "20" is printed on the form: YY only)
            'YEAR' => substr((string) $year, -2),
            'AMENDED_YES' => $check($yes($v['amended'])), 'AMENDED_NO' => $check(!$yes($v['amended'])), 'NSA' => $s('sheets_attached'),
            // Part I — NHA as withholding agent (4–10)
            'TIN' => $tinParts[0], 'TIN_1' => $tinParts[1], 'TIN_2' => $tinParts[2], 'TIN_3' => $tinParts[3],
            'RDO' => $s('rdo_code'), 'WTH_NAME' => $name, 'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => $addr[1], 'ZIP_CODE' => $set['bir_payor_zip'],
            'PRIVATE' => '', 'GOVERNMENT' => 'X', 'TOP_YES' => '', 'TOP_NO' => '',   // 8A is for a private agent only
            'CONTACT_NO' => mb_substr($digits($s('contact_number')), 0, 11), 'EMAIL_ADDRESS' => mb_substr($s('email'), 0, 29),
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'), 'DATE_ISSUE' => $mdy($s('tax_agent_issue')), 'DATE_EXPIRY' => $mdy($s('tax_agent_expiry')),
            // page 2 header
            'P2_TIN' => str_pad(implode('', $tinParts), 14, '0'), 'P2_WTH_NAME' => mb_substr($name, 0, 26),
        ];

        // Schedule 1 — remittances per BIR 1601-EQ: each quarter's taxes withheld (locked) + penalties = total remitted
        $tot = ['tax' => 0.0, 'pen' => 0.0, 'rem' => 0.0];
        foreach ($d['quarters'] as $i => $q) {
            $n   = $i + 1;
            $qv  = $v['quarters'][$i];
            $pen = $num($qv['penalties'] ?? 0);
            $rem = round($q['tax'] + $pen, 2);
            $f["Q{$n}_DATE"]  = $mdy($qv['date'] ?? '');
            $f["Q{$n}_BANK"]  = (string) ($qv['bank'] ?? '');
            $f["Q{$n}_TRA"]   = (string) ($qv['tra'] ?? '');
            $f["Q{$n}_TAX"]   = $fmt($q['tax']);
            $f["Q{$n}_PEN"]   = $fmt($pen);
            $f["Q{$n}_TOTAL"] = $fmt($rem);
            $tot['tax'] += $q['tax']; $tot['pen'] += $pen; $tot['rem'] += $rem;
        }
        $f['S1_TAX'] = $fmt($tot['tax']);
        $f['S1_PEN'] = $fmt($tot['pen']);
        $f['S1_TOTAL'] = $fmt($tot['rem']);

        // Schedule 2 (BIR 1606) — not used: every field blank, so no template default shows
        for ($m = 1; $m <= 12; $m++) {
            foreach (['DATE', 'BANK', 'TRA', 'TAX', 'PEN', 'TOTAL'] as $c) {
                $f["M{$m}_{$c}"] = '';
            }
        }
        foreach (['S2_TAX', 'S2_PEN', 'S2_TOTAL'] as $k) {
            $f[$k] = '';
        }

        // Schedule 3 — the payees on the form when they fit its rows (else the alphalist carries them), and the TOTAL
        $fits = count($d['payees']) <= self::S3_ROWS;
        for ($r = 1; $r <= self::S3_ROWS; $r++) {
            $py = $fits ? ($d['payees'][$r - 1] ?? null) : null;
            $f["S3_{$r}_SEQ"]    = $py ? (string) $r : '';
            $f["S3_{$r}_TIN"]    = $py ? $py['tin'] : '';
            $f["S3_{$r}_NAME"]   = $py ? strtoupper($py['name']) : '';
            $f["S3_{$r}_ATC"]    = $py ? $py['atc_code'] : '';
            $f["S3_{$r}_INCOME"] = $py ? $fmt($py['income']) : '';
            $f["S3_{$r}_RATE"]   = $py ? self::rate($py['rate']) : '';
            $f["S3_{$r}_TAX"]    = $py ? $fmt($py['tax']) : '';
        }
        $f['S3_TOTAL_INCOME'] = $fmt($d['income']);
        $f['S3_TOTAL_TAX']    = $fmt($d['tax']);
        // Schedule 4 — exempt payees: not kept
        for ($r = 1; $r <= 4; $r++) {
            foreach (['SEQ', 'TIN', 'NAME', 'ATC', 'NATURE', 'AMOUNT'] as $c) {
                $f["S4_{$r}_{$c}"] = '';
            }
        }

        return ['fields' => $f, 'file_base' => 'BIR1604E-' . $year, 'data' => $d + ['year' => $year]];
    }

    /** The filled 1604-E (both pages) as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm(self::TEMPLATE, $m['fields']);
    }

    /** The alphalist of payees subject to expanded withholding tax — Schedule 3, one row per payee, ATC and rate, in the form's column order. */
    public function xlsx(array $m): string
    {
        $d     = $m['data'];
        $x     = new XlsxWriter('Schedule 3');
        $title = $x->style(['font' => ['bold' => true, 'sz' => 12]]);
        $bold  = $x->style(['font' => ['bold' => true]]);
        $head  = $x->style(['font' => ['bold' => true, 'sz' => 8], 'fill' => 'EEEEEE', 'border' => '000000', 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]);
        $cell  = $x->style(['border' => '000000']);
        $num   = $x->style(['numFmt' => '#,##0.00;(#,##0.00);"-"', 'border' => '000000']);
        $numB  = $x->style(['numFmt' => '#,##0.00;(#,##0.00);"-"', 'border' => '000000', 'font' => ['bold' => true]]);
        $set   = Bir2307PrintService::agencySettings();

        $x->set(0, 0, 'ALPHABETICAL LIST OF PAYEES SUBJECT TO EXPANDED WITHHOLDING TAX — Schedule 3 (Declared and Certified using BIR Form No. 2307)', $title);
        $x->set(1, 0, 'For the year ' . $d['year'] . ' — ' . strtoupper($set['bir_payor_name']) . ' — TIN ' . $set['bir_payor_tin'], $bold);
        $cols = [['1', 'SEQ No.', 7], ['2', 'TIN', 18], ['3', 'Name of Payees (Registered Name / Last Name, First Name, Middle Name)', 44],
                 ['4', 'ATC', 9], ['5', 'Amount of Income Payment', 18], ['6', 'Tax Rate', 9], ['7', 'Amount of Tax Withheld (7 = 5 x 6)', 18]];
        foreach ($cols as $c => [$no, $label, $w]) {
            $x->set(3, $c, $label, $head);
            $x->set(4, $c, '(' . $no . ')', $head);
            $x->colWidth($c, $w);
        }
        $x->rowHeight(3, 40);
        $x->freeze(5);
        $row = 5;
        foreach ($d['payees'] as $i => $py) {
            $x->set($row, 0, $i + 1, $cell);
            $x->set($row, 1, $py['tin'], $cell);
            $x->set($row, 2, strtoupper($py['name']), $cell);
            $x->set($row, 3, $py['atc_code'], $cell);
            $x->set($row, 4, $py['income'], $num);
            $x->set($row, 5, self::rate($py['rate']), $cell);
            $x->set($row, 6, $py['tax'], $num);
            $row++;
        }
        $x->set($row, 0, 'TOTAL', $numB);
        $x->merge($row, 0, $row, 3);
        $x->set($row, 4, $d['income'], $numB);
        $x->set($row, 6, $d['tax'], $numB);

        return $x->render();
    }

    /**
     * The year's EWT, month by month from the Remittance List (percentage tax and withholding VAT left out): per quarter the tax, the
     * 3rd month's BIR Remittance DV(s) and what of it is not remitted yet; the payees by name + ATC + rate. Throws for a year without EWT.
     */
    private function load(int $year): array
    {
        if ($year < 2000) {
            throw new \InvalidArgumentException('Pick the year of the BIR 1604-E.');
        }
        $ewtCodes = array_column(App\ExecuteRows("SELECT atc_code FROM fims.atc_codes WHERE tax_type = 'EWT'", 'DB') ?: [], 'atc_code');

        $quarters = array_fill(0, 4, ['tax' => 0.0, 'remit' => [], 'not_remitted' => 0.0]);
        $payees   = [];
        $vouchers = [];
        $svc      = new RemittanceListService();
        for ($m = 1; $m <= 12; $m++) {
            $res = $svc->fetchTaxLines(['period' => sprintf('%04d-%02d', $year, $m), 'scope' => 'ALL']);
            if (empty($res['success'])) {
                throw new \RuntimeException($res['message'] ?? 'Failed to load the month\'s taxes.');
            }
            $q = intdiv($m - 1, 3);
            foreach ($res['data'] ?? [] as $l) {
                $code = (string) ($l['atc_code'] ?? '');
                if ($l['type_key'] !== 'EWT' || ($code !== '' && !in_array($code, $ewtCodes, true))) {
                    continue;   // the same EWT lines the 0619-E / 1601-EQ count
                }
                $amount = (float) $l['amount'];
                $quarters[$q]['tax'] += $amount;
                $vouchers[(int) $l['dv_id']] = true;
                if ($m % 3 === 0) {   // the quarter's 1601-EQ pays its 3rd month
                    if ($l['remit_status'] === 'REMITTED' && $l['remit_dv_id']) {
                        $quarters[$q]['remit'][(int) $l['remit_dv_id']] = true;
                    } else {
                        $quarters[$q]['not_remitted'] += $amount;
                    }
                }
                $rate = $l['rate'] !== null && $l['rate'] !== '' ? (float) $l['rate'] : null;
                $key  = mb_strtoupper(trim((string) $l['claimant_name'])) . '|' . $code . '|' . $rate;
                $payees[$key] ??= ['name' => PrintService::text($l['claimant_name']), 'tin' => trim((string) ($l['payee_tin'] ?? '')), 'dv_id' => (int) $l['dv_id'],
                                   'atc_code' => $code, 'rate' => $rate, 'income' => 0.0, 'tax' => 0.0];
                $payees[$key]['income'] += (float) $l['base'];
                $payees[$key]['tax']    += $amount;
            }
        }
        if (!$payees) {
            throw new \InvalidArgumentException("No expanded withholding tax (EWT) was withheld in {$year} — nothing to report on BIR 1604-E.");
        }

        // a vendor line carries no payee TIN — the voucher's (the vendor's, snapshotted on the DV)
        $missing = array_unique(array_map(static fn ($py) => $py['dv_id'], array_filter($payees, static fn ($py) => $py['tin'] === '')));
        $dvTin   = $missing ? array_column(App\ExecuteRows('SELECT dv_id, employee_no_tin FROM fims.disbursement_vouchers WHERE dv_id IN (' . implode(', ', $missing) . ')', 'DB') ?: [],
            'employee_no_tin', 'dv_id') : [];
        $payees = array_map(static function ($py) use ($dvTin) {
            $py['tin']    = $py['tin'] !== '' ? $py['tin'] : trim((string) ($dvTin[$py['dv_id']] ?? ''));
            $py['income'] = round($py['income'], 2);
            $py['tax']    = round($py['tax'], 2);
            unset($py['dv_id']);

            return $py;
        }, array_values($payees));
        usort($payees, static fn ($a, $b) => [strtoupper($a['name']), $a['atc_code']] <=> [strtoupper($b['name']), $b['atc_code']]);

        // each quarter's 3rd-month BIR Remittance DV(s): number and release date (from the status log; the DV's own dates otherwise)
        $ids  = array_unique(array_merge(...array_map(static fn ($q) => array_keys($q['remit']), $quarters)));
        $dvAt = [];
        if ($ids) {
            foreach (App\ExecuteRows(
                "SELECT dv.dv_id, dv.dv_no, COALESCE(MAX(l.changed_at) FILTER (WHERE l.status = 'RELEASED'), dv.updated_at, dv.dv_date)::date AS released
                   FROM fims.disbursement_vouchers dv
                   LEFT JOIN fims.status_change_log l ON l.status_for = 'disbursement_voucher' AND l.record_id = dv.dv_id::text
                  WHERE dv.dv_id IN (" . implode(', ', $ids) . ') GROUP BY dv.dv_id ORDER BY dv.dv_no',
                'DB'
            ) ?: [] as $r) {
                $dvAt[(int) $r['dv_id']] = ['dv_no' => $r['dv_no'], 'date' => (string) $r['released']];
            }
        }
        $quarters = array_map(static fn ($q) => [
            'tax' => round($q['tax'], 2), 'not_remitted' => round($q['not_remitted'], 2),
            'remit_dvs' => array_values(array_filter(array_map(static fn ($id) => $dvAt[$id] ?? null, array_keys($q['remit'])))),
        ], $quarters);

        $set  = Bir2307PrintService::agencySettings() + self::EXTRA_SETTINGS;
        $keys = implode(', ', array_map(static fn ($k) => "'{$k}'", array_keys(self::EXTRA_SETTINGS)));
        foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ({$keys})", 'DB') ?: [] as $r) {
            if (trim((string) $r['setting_value']) !== '') {
                $set[$r['setting_key']] = PrintService::text($r['setting_value']);
            }
        }

        return [[
            'quarters' => $quarters, 'payees' => $payees, 'vouchers' => count($vouchers),
            'income' => round(array_sum(array_column($payees, 'income')), 2), 'tax' => round(array_sum(array_column($payees, 'tax')), 2),
        ], $set];
    }

    /** The EDITABLE values before any edit — a quarter's date of remittance from its 3rd-month BIR Remittance DV(s), when all of that month is remitted. */
    private static function editableDefaults(array $d, array $set): array
    {
        $quarters = array_map(static fn ($q) => [
            'date' => $q['remit_dvs'] && $q['not_remitted'] <= 0 ? (string) max(array_column($q['remit_dvs'], 'date')) : '',
            'bank' => '', 'tra' => '', 'penalties' => '0.00',   // the BIR receipt / eROR no. and the bank are not kept for a Remittance DV — typed in
        ], $d['quarters']);

        return [
            'amended' => false, 'sheets_attached' => count($d['payees']) > self::S3_ROWS ? '1' : '',
            'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'], 'email' => $set['bir_payor_email'],
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '', 'quarters' => $quarters,
        ];
    }

    private static function rate(?float $r): string
    {
        return $r === null ? '' : rtrim(rtrim(number_format($r, 2), '0'), '.') . '%';
    }

    /** NHA's address over item 7's two comb lines (40 and 31 boxes) — split at a word. */
    private static function splitAddress(string $a): array
    {
        if (mb_strlen($a) <= self::LINE_CHARS) {
            return [$a, ''];
        }
        $cut = mb_strrpos(mb_substr($a, 0, self::LINE_CHARS + 1), ' ') ?: self::LINE_CHARS;

        return [rtrim(mb_substr($a, 0, $cut)), mb_substr(trim(mb_substr($a, $cut)), 0, 31)];
    }
}
