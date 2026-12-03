<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * BIR Form 1604-C — Annual Information Return of Income Taxes Withheld on Compensation (January 2018), for ONE year (payload
 * { fiscal_yr }), and its alphalist of employees (Schedule 1). PDF: _shared/template/bir_1604c.pdf (the old ACCOUNTING template with
 * its 118 AcroForm fields) filled with pdftk (PrintService::fillPdfForm()); the field map is the old generate_1604c_overlay.php's.
 * Alphalist: an .xlsx in the BIR "Alphalist of Employees" Schedule 1 column order (the BIR's alphalist PDF is "FORMAT ONLY" — the
 * return's alphalist is submitted as data), from the year's annualization — the print preview's Export to Excel.
 *
 * Opened from Payroll Management → Annualization. The print preview's Edit Form (prefill(): GET /print/prefill/bir1604c?year=):
 *   locked   — 1 the year; Part I NHA (TIN, name, address, ZIP, Government); Part II each month's Taxes Withheld (the month's
 *              BIR 1601-C item 25 — PayrollManagementService::bir1604cData()), the totals;
 *   editable — 2 amended?, 3 sheets attached, 5 RDO, 9 contact no., 10 email, 11/11A refund to employees after the year-end
 *              adjustment and its date, 12 over-remittance, 13 month first credited; per month the date of remittance, drawee bank,
 *              TRA / eROR / eAR no. (prefilled from the month's BIR payroll remittance), adjustment and penalties; the signatory, tax agent.
 */
class Bir1604cPrintService
{
    private const TEMPLATE = 'bir_1604c.pdf';
    private const EXTRA_SETTINGS = ['bir_payor_rdo' => '', 'bir_payor_contact' => '', 'bir_payor_email' => ''];
    // the template's per-month date fields (as named in the old template — July's is "July") and the month words of its other fields
    private const DATE_FIELDS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'July', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
    private const MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    public const EDITABLE = [
        'amended', 'sheets_attached', 'rdo_code', 'contact_number', 'email', 'refund_released', 'refund_date', 'overremittance',
        'first_credit_month', 'signatory_name', 'signatory_title', 'tax_agent_no', 'tax_agent_issue', 'tax_agent_expiry', 'months',
    ];

    /** The Edit Form's data: { editable: {…EDITABLE, months [12 × {date, bank, tra, adjustment, penalties}]}, locked: {year, agent_*, taxes [12], employees} }. */
    public function prefill(int $year): array
    {
        [$d, $set] = $this->load($year);

        return [
            'editable' => self::editableDefaults($d, $set),
            'locked'   => [
                'year' => $year, 'agent_tin' => $set['bir_payor_tin'], 'agent_name' => $set['bir_payor_name'],
                'agent_address' => $set['bir_payor_address'], 'agent_zip' => $set['bir_payor_zip'],
                'taxes' => array_values(array_map(static fn ($m) => $m['tax'], $d['months'])),
                'employees' => count($d['employees']),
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
            if ($k === 'months') {
                $sent = is_array($p['months'] ?? null) ? array_values($p['months']) : [];
                $v['months'] = array_map(static fn ($dm, $i) => array_merge($dm, is_array($sent[$i] ?? null) ? array_map(static fn ($x) => PrintService::text($x), $sent[$i]) : []),
                    $def['months'], array_keys($def['months']));
                continue;
            }
            $v[$k] = array_key_exists($k, $p) && $p[$k] !== null ? (is_bool($p[$k]) ? $p[$k] : PrintService::text($p[$k])) : $def[$k];
        }
        $s      = static fn (string $k) => trim((string) ($v[$k] ?? ''));
        $num    = static fn ($x) => round((float) str_replace(',', '', (string) $x), 2);
        $check  = static fn (bool $on) => $on ? 'X' : '';
        $yes    = static fn ($x) => in_array($x, [true, 1, '1', 'true', 'on', 'yes', 'YES'], true);
        $fmt    = static fn (float $x) => number_format(round($x, 2) == 0 ? 0.0 : round($x, 2), 2);   // every Part II amount prints, 0.00 included
        $digits = static fn (string $x) => preg_replace('/\D/', '', $x);

        $tin  = $digits($set['bir_payor_tin']);
        $addr = self::splitAddress(strtoupper($set['bir_payor_address']));
        $over = max(0.0, $num($v['overremittance']));
        $f = [
            // 1–3
            'YEAR' => (string) $year, 'YES' => $check($yes($v['amended'])), 'NO' => $check(!$yes($v['amended'])), 'NSA' => $s('sheets_attached'),
            // Part I — NHA as withholding agent (4–13); TIN 3-3-3 + a 3-box branch code
            'TIN' => substr($tin, 0, 3), 'TIN_1' => substr($tin, 3, 3), 'TIN_2' => substr($tin, 6, 3),
            'TIN_3' => strlen($tin) > 9 ? str_pad(substr($tin, 9, 3), 3, '0', STR_PAD_LEFT) : '000',
            'RDO' => $s('rdo_code'), 'WTH_NAME' => strtoupper($set['bir_payor_name']), 'REG_ADDRESS' => $addr[0], 'REG_ADDRESS_1' => $addr[1],
            'ZIP_CODE' => $set['bir_payor_zip'], 'PRIVATE' => '', 'GOVERNMENT' => 'X', 'YES_1' => '', 'NO_1' => '',   // 8A is for a private agent only
            'CONTACT_NO' => $digits($s('contact_number')), 'EMAIL_ADDRESS' => $s('email'),
            'YES_2' => $check($s('refund_released') === 'yes'), 'NO_2' => $check($s('refund_released') === 'no'),
            'DATE_1' => ($x = strtotime($s('refund_date'))) ? date('mdY', $x) : '',
            'TAOTWC' => str_pad((string) (int) floor($over), 12, ' ', STR_PAD_LEFT), 'TAOTWC_1' => sprintf('%02d', (int) round(($over - floor($over)) * 100)),
            'MM' => $s('first_credit_month') !== '' ? sprintf('%02d', (int) $s('first_credit_month')) : '',
            // signatures — NHA files as a non-individual
            'FOR_INDIVIDUAL' => '', 'FOR_NONINDIVIDUAL' => trim($s('signatory_name') . "\n" . $s('signatory_title')),
            'TAANAR' => $s('tax_agent_no'),
            'DATE_ISSUE' => ($x = strtotime($s('tax_agent_issue'))) ? date('m/d/Y', $x) : '',
            'DATE_EXPIRY' => ($x = strtotime($s('tax_agent_expiry'))) ? date('m/d/Y', $x) : '',
        ];
        // Part II — summary of remittances per BIR 1601-C: each month's taxes withheld (locked) + adjustment + penalties = total remitted
        $tot = ['tax' => 0.0, 'adj' => 0.0, 'pen' => 0.0, 'rem' => 0.0];
        foreach (self::DATE_FIELDS as $i => $dateField) {
            $m    = $i + 1;
            $name = self::MONTH_NAMES[$i];
            $mv   = $v['months'][$i];
            $tax  = (float) $d['months'][$m]['tax'];
            $adj  = $num($mv['adjustment'] ?? 0);
            $pen  = $num($mv['penalties'] ?? 0);
            $rem  = round($tax + $adj + $pen, 2);
            $f[$dateField]                     = ($x = strtotime((string) ($mv['date'] ?? ''))) ? date('m/d/Y', $x) : '';
            $f["DBBCA_{$m}"]                   = (string) ($mv['bank'] ?? '');
            $f["TRA_{$m}"]                     = (string) ($mv['tra'] ?? '');
            $f["TOTAL_{$m}"]                   = $fmt($tax);
            $f["Adjustment{$name}"]            = $fmt($adj);
            $f["Penalties{$name}"]             = $fmt($pen);
            $f["Total Amount Remitted{$name}"] = $fmt($rem);
            $tot['tax'] += $tax; $tot['adj'] += $adj; $tot['pen'] += $pen; $tot['rem'] += $rem;
        }
        $f['TOTAL'] = $fmt($tot['tax']);
        $f['AdjustmentTOTAL'] = $fmt($tot['adj']);
        $f['PenaltiesTOTAL'] = $fmt($tot['pen']);
        $f['Total Amount RemittedTOTAL'] = $fmt($tot['rem']);

        return ['fields' => $f, 'file_base' => 'BIR1604C-' . $year, 'data' => $d];
    }

    /** The filled 1604-C as PDF bytes, or null (logged). */
    public function pdf(array $m): ?string
    {
        return PrintService::fillPdfForm(self::TEMPLATE, $m['fields']);
    }

    /**
     * The alphalist of employees — BIR Schedule 1 (present employer), one row per annualized employee in the BIR column order, from the
     * stored annualization: 7a gross = 7f + 7j; non-taxable 7b benefits (≤ ₱90,000) 7c de minimis 7d contributions 7e other (PERA) 7f total;
     * taxable 7g basic salary net of contributions, 7h benefits over the threshold, 7i other, 7j total; 13 total taxable; 14 tax due;
     * 15b tax withheld; 17a still to withhold / 17b refunded; 18 tax withheld as adjusted (= tax due). The previous-employer columns
     * (8–12) and the substituted-filing flag are left blank — FIMS does not keep them.
     */
    public function xlsx(array $m): string
    {
        $d = $m['data'];
        if (!$d['employees']) {
            throw new \InvalidArgumentException("The {$d['year']} payroll has not been annualized yet — run Annualize first (Payroll Management → Annualization).");
        }
        $x     = new XlsxWriter('Schedule 1');
        $title = $x->style(['font' => ['bold' => true, 'sz' => 12]]);
        $bold  = $x->style(['font' => ['bold' => true]]);
        $head  = $x->style(['font' => ['bold' => true, 'sz' => 8], 'fill' => 'EEEEEE', 'border' => '000000', 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]);
        $cell  = $x->style(['border' => '000000']);
        $num   = $x->style(['numFmt' => '#,##0.00;(#,##0.00);"-"', 'border' => '000000']);
        $numB  = $x->style(['numFmt' => '#,##0.00;(#,##0.00);"-"', 'border' => '000000', 'font' => ['bold' => true]]);
        $set   = Bir2307PrintService::agencySettings();

        $x->set(0, 0, 'ALPHABETICAL LIST OF EMPLOYEES FROM WHOM TAXES WERE WITHHELD — Schedule 1 (Declared and Certified using BIR Form No. 2316)', $title);
        $x->set(1, 0, 'For the year ' . $d['year'] . ' — ' . strtoupper($set['bir_payor_name']) . ' — TIN ' . $set['bir_payor_tin'] . ' — Present employer', $bold);
        $cols = [
            ['1', 'Seq. No.', 6], ['2a', 'Last Name', 18], ['2b', 'First Name', 16], ['2c', 'Middle Name', 14], ['', 'TIN', 16],
            ['3', 'Nationality / Resident (for foreigners only)', 12], ['4', 'Current Employment Status', 11], ['5a', 'Period From (MM/DD)', 9],
            ['5b', 'Period To (MM/DD)', 9], ['6', 'Reason of Separation', 11], ['7a', 'Gross Compensation Income (7f + 7j)', 15],
            ['7b', '13th Month Pay & Other Benefits (non-taxable)', 14], ['7c', 'De Minimis Benefits', 13], ['7d', 'SSS, GSIS, PHIC, HDMF Contributions & Union Dues (employee share)', 15],
            ['7e', 'Salaries & Other Forms of Compensation (non-taxable)', 14], ['7f', 'Total Non-Taxable / Exempt (7b+7c+7d+7e)', 15],
            ['7g', 'Basic Salary (net of SSS, GSIS, PHIC, HDMF & Union Dues)', 15], ['7h', '13th Month Pay & Other Benefits (in excess of threshold)', 14],
            ['7i', 'Salaries & Other Forms of Compensation (taxable)', 13], ['7j', 'Total Taxable (7g+7h+7i)', 15],
            ['13', 'Total Taxable Compensation (present & previous)', 15], ['14', 'Tax Due (Jan–Dec)', 13], ['15a', 'Tax Withheld — Previous Employer', 12],
            ['15b', 'Tax Withheld — Present Employer', 13], ['16', '5% Tax Credit (PERA Act)', 10], ['17a', 'Amount Withheld and Paid in December / Last Salary', 13],
            ['17b', 'Over Withheld Tax Refunded to Employee', 13], ['18', 'Amount of Tax Withheld as Adjusted', 13], ['19', 'Substituted Filing? (Yes/No)', 10],
        ];
        foreach ($cols as $c => [$no, $label, $w]) {
            $x->set(3, $c, $label, $head);
            $x->set(4, $c, $no, $head);
            $x->colWidth($c, $w);
        }
        $x->rowHeight(3, 66);
        $x->freeze(5);
        $mmdd = static fn ($m, bool $end) => $m ? sprintf('%02d/%02d', (int) $m, $end ? (int) date('t', mktime(0, 0, 0, (int) $m, 1, (int) $d['year'])) : 1) : '';
        $row = 5;
        $tot = array_fill(10, 18, 0.0);
        foreach ($d['employees'] as $i => $e) {
            $f = static fn ($k) => round((float) ($e[$k] ?? 0), 2);
            $b7g = round($f('taxable_pay') - $f('contributions'), 2);
            $b7h = round($f('benefits') - $f('benefits_exempt'), 2);
            $b7j = $f('taxable_income');
            $adj = $f('tax_adjustment');
            $vals = [
                10 => $f('gross_compensation'), 11 => $f('benefits_exempt'), 12 => $f('de_minimis_exempt'), 13 => $f('contributions'),
                14 => $f('non_taxable_pay'), 15 => $f('total_non_taxable'), 16 => $b7g, 17 => $b7h, 18 => 0.0, 19 => $b7j,
                20 => $b7j, 21 => $f('tax_due'), 22 => 0.0, 23 => $f('tax_withheld'), 24 => 0.0, 25 => max(0.0, $adj), 26 => max(0.0, -$adj), 27 => $f('tax_due'),
            ];
            $x->set($row, 0, $i + 1, $cell);
            $x->set($row, 1, strtoupper((string) $e['last_name']), $cell);
            $x->set($row, 2, strtoupper((string) $e['first_name']), $cell);
            $x->set($row, 3, strtoupper((string) $e['middle_name']), $cell);
            $x->set($row, 4, (string) $e['tin'], $cell);
            $x->set($row, 5, '', $cell);
            $x->set($row, 6, 'R', $cell);   // FIMS doesn't keep the employment status of an employee: Regular — change it in the sheet
            $x->set($row, 7, $mmdd($e['first_month'], false), $cell);
            $x->set($row, 8, $mmdd($e['last_month'], true), $cell);
            $x->set($row, 9, '', $cell);
            foreach ($vals as $c => $val) {
                $x->set($row, $c, $val, $num);
                $tot[$c] += $val;
            }
            $x->set($row, 28, '', $cell);
            $row++;
        }
        $x->set($row, 0, 'TOTALS', $numB);
        $x->merge($row, 0, $row, 9);
        foreach ($tot as $c => $val) {
            $x->set($row, $c, round($val, 2), $numB);
        }

        return $x->render();
    }

    private function load(int $year): array
    {
        $d = (new PayrollManagementService())->bir1604cData($year);
        if (!array_filter(array_column($d['months'], 'tax')) && !$d['employees']) {
            throw new \InvalidArgumentException("No employee payroll with tax withheld was imported for {$year} — nothing to report on BIR 1604-C.");
        }
        $set = Bir2307PrintService::agencySettings() + self::EXTRA_SETTINGS;
        $keys = implode(', ', array_map(static fn ($k) => "'{$k}'", array_keys(self::EXTRA_SETTINGS)));
        foreach (App\ExecuteRows("SELECT setting_key, setting_value FROM fims.app_settings WHERE setting_key IN ({$keys})", 'DB') ?: [] as $r) {
            if (trim((string) $r['setting_value']) !== '') {
                $set[$r['setting_key']] = PrintService::text($r['setting_value']);
            }
        }

        return [$d, $set];
    }

    /** The EDITABLE values before any edit — each month's remittance details from its BIR payroll remittance (Deductions & Remittances). */
    private static function editableDefaults(array $d, array $set): array
    {
        $months = [];
        foreach ($d['months'] as $mm) {
            $r = $mm['remittance'];
            $months[] = ['date' => $r ? substr((string) $r['date'], 0, 10) : '', 'bank' => '', 'tra' => $r ? (string) $r['no'] : '',
                         'adjustment' => '0.00', 'penalties' => '0.00'];
        }

        return [
            'amended' => false, 'sheets_attached' => '', 'rdo_code' => $set['bir_payor_rdo'], 'contact_number' => $set['bir_payor_contact'],
            'email' => $set['bir_payor_email'], 'refund_released' => '', 'refund_date' => '', 'overremittance' => '0.00', 'first_credit_month' => '',
            'signatory_name' => $set['bir_signatory_name'], 'signatory_title' => $set['bir_signatory_title'],
            'tax_agent_no' => '', 'tax_agent_issue' => '', 'tax_agent_expiry' => '', 'months' => $months,
        ];
    }

    /** NHA's address over item 7's two lines (split at a comma near the middle when it is long). */
    private static function splitAddress(string $a): array
    {
        if (mb_strlen($a) <= 60) {
            return [$a, ''];
        }
        $cut = mb_strrpos(mb_substr($a, 0, 60), ',');

        return $cut ? [trim(mb_substr($a, 0, $cut + 1)), trim(mb_substr($a, $cut + 1))] : [mb_substr($a, 0, 60), trim(mb_substr($a, 60))];
    }
}
