<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * "List of Due and Demandable Accounts Payable" — the second report of the Status of Funds page (print type DUE), laid out like the `DUE-…` tab of the client's per-SARO workbooks
 * (e.g. the DUE-P20.000 tab of "BUKIDNON AIRPORT - August 2026.xls"): a left-aligned title block (List of Due and Demandable Accounts Payable / Other Executive Offices / NATIONAL HOUSING
 * AUTHORITY / Fund: / As of <date> / In Million Pesos), then one ruled table, A4 landscape:
 *
 *   Priority No. · Program/Project · Sub-Project · Name of Creditor · Name of Obligation · Obligation No. · SARO No. · GAA · Obligation · Payment · Gross Amount · Tax ·
 *   Other Deductions (10% Ret. · Liquidation of Mobilization Fee) · Net Amount
 *
 *   the SARO block     Program/Project (the SARO's title), SARO No., GAA ("CY 2018"), and under them "dtd 12-03-18" and the SARO's amount
 *   Total              the totals of EVERY RFA / LAA under the SARO
 *   one row per RFA / LAA that still has something due — creditor = the payee, name of obligation = the RFA / LAA's particulars, obligation no. = its number, Obligation = what it
 *                      obligated, Payment = what has been disbursed against it, Gross Amount = Obligation − Payment, Net Amount = Gross − Tax − Other Deductions
 *   and the Prepared by / Reviewed by / Certified Correct blocks, each with the sheet's warranty statement.
 *
 * "Due and demandable" is what is still unpaid, so an RFA / LAA with nothing left to pay (Gross 0 and Net 0 — the client hides those rows by hand, e.g. LAA 0041 of the P20.000 tab) is
 * not listed; the Total row still counts it, as the sheet's does, and a line under the table says how many were left out so the rows and the Total reconcile.
 *
 * Data: the same statement the Status of Funds print takes (StatusOfFundService::fetchStatement(), what the page already loaded) — POST /print/due (PDF / HTML) and POST /print/due/excel.
 * Tax, 10% Ret. and Liquidation of Mobilization Fee: FIMS keeps no figure for what will be withheld from the UNPAID part of an obligation (the sheet types the retention by hand, e.g.
 * `=Obligation*0.1` on some rows), so they are printed only when the payload gives them (`tax`, `retention`, `mobilization` of an obligation) and are blank otherwise — Net = Gross then.
 * The totals, Gross and Net are worked out HERE from the rows, so a payload can never print figures that do not add up. The amounts are in the Amount Unit of the payload (million
 * pesos by default — the sheet's own), a negative in brackets, like the Status of Funds print (StatusOfFundPrintService::UNITS).
 *
 * No letterhead (the sheet has its own title block). PDF / HTML through PrintService::print('DUE', …), Excel through xlsx().
 */
class DueAccountsPayablePrintService
{
    /** The leaf columns, in order: [key, header, Excel width (chars), % of the page when the amounts are in M / K / B, % when they are in full pesos]. */
    private const COLS = [
        ['priority', 'Priority No.', 7, 4.0, 3.6],
        ['program', 'Program/Project', 22, 8.5, 6.5],
        ['sub', 'Sub-Project', 10, 3.8, 3.8],
        ['creditor', 'Name of Creditor', 34, 16.0, 12.2],
        ['obligation_name', 'Name of Obligation', 34, 14.0, 9.0],
        ['number', 'Obligation No.', 13, 5.5, 5.0],
        ['saro', 'SARO No.', 15, 7.0, 6.0],
        ['gaa', 'GAA', 15, 5.5, 7.2],   // the SARO's amount is printed under it: in full pesos it is the widest thing here
        ['obligation', 'Obligation', 15, 5.5, 7.2],
        ['payment', 'Payment', 15, 5.5, 7.2],
        ['gross', 'Gross Amount', 15, 5.5, 6.6],
        ['tax', 'Tax', 12, 4.5, 4.4],
        ['retention', '10% Ret.', 12, 4.5, 6.2],
        ['mobilization', 'Liquidation of Mobilization Fee', 16, 5.5, 6.4],
        ['net', 'Net Amount', 15, 4.7, 8.7],
    ];

    private const WARRANTY = '"I hereby warrant that the above List of Due and Demandable Accounts Payable was prepared in accordance with existing budgeting, accounting and auditing rules and regulations."';

    /**
     * Model. Payload (the Status of Funds statement the page loaded):
     *   saro        { reference, description, date, amount, fiscal_year }   the SARO (description = the Program/Project; fiscal_year → GAA "CY 2018")
     *   obligations [{ number, payee, particulars, obligated, disbursed, tax?, retention?, mobilization? }]   the RFAs / LAAs (the last three are optional, pesos)
     *   rc_name     (optional) the RC the obligations are limited to — a "Region" line is added to the title block
     *   fund        (optional) printed after "Fund:" (blank by default, as the sheet)
     *   as_of       (optional) the date line, default today
     *   unit        (optional) 'P' pesos · 'K' thousand · 'M' million (default) · 'B' billion — see StatusOfFundPrintService::UNITS
     *   note        (optional) a line printed under the table
     *   prepared_by / reviewed_by / certified_by   (optional) "NAME — Title" for the three signature blocks; by default Prepared / Reviewed are left to sign (with the Financial Planning
     *               and Control Division under them) and Certified Correct is the FMD Department Manager (PrintService::signatory)
     */
    public function model(array $p): array
    {
        $saro = is_array($p['saro'] ?? null) ? $p['saro'] : [];
        $unit = strtoupper(PrintService::text($p['unit'] ?? ''));
        $unit = isset(StatusOfFundPrintService::UNITS[$unit]) ? $unit : 'M';

        $all = [];
        $tot = ['obligation' => 0.0, 'payment' => 0.0, 'gross' => 0.0, 'tax' => 0.0, 'retention' => 0.0, 'mobilization' => 0.0, 'net' => 0.0];
        foreach (is_array($p['obligations'] ?? null) ? $p['obligations'] : [] as $o) {
            if (!is_array($o)) {
                continue;
            }
            $ob = round(PrintService::amount($o['obligated'] ?? 0), 2);
            $pay = round(PrintService::amount($o['disbursed'] ?? 0), 2);
            $tax = round(PrintService::amount($o['tax'] ?? 0), 2);
            $ret = round(PrintService::amount($o['retention'] ?? 0), 2);
            $mob = round(PrintService::amount($o['mobilization'] ?? 0), 2);
            $gross = round($ob - $pay, 2);
            $row = ['creditor' => PrintService::text($o['payee'] ?? ''), 'obligation_name' => PrintService::text($o['particulars'] ?? ''), 'number' => PrintService::text($o['number'] ?? ''),
                'obligation' => $ob, 'payment' => $pay, 'gross' => $gross, 'tax' => $tax, 'retention' => $ret, 'mobilization' => $mob, 'net' => round($gross - $tax - $ret - $mob, 2)];
            foreach ($tot as $k => $_) {
                $tot[$k] += $row[$k];
            }
            $all[] = $row;
        }
        $tot = array_map(static fn (float $v): float => round($v, 2), $tot);
        // what is still due: an RFA / LAA with nothing left to pay is not listed (the Total above still counts it)
        $rows = array_values(array_filter($all, static fn (array $r): bool => abs($r['gross']) >= 0.005 || abs($r['net']) >= 0.005));

        $date = substr(PrintService::text($saro['date'] ?? ''), 0, 10);
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        $fy = (int) ($saro['fiscal_year'] ?? 0);
        $reference = PrintService::text($saro['reference'] ?? '');
        $rcName = PrintService::text($p['rc_name'] ?? '');
        $stem = static fn (string $s): string => trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-');
        $left = count($all) - count($rows);

        return [
            'as_of' => PrintService::text($p['as_of'] ?? '') !== '' ? PrintService::text($p['as_of']) : date('F j, Y'),
            'fund' => PrintService::text($p['fund'] ?? ''),
            'rc_name' => $rcName,
            'unit' => $unit,
            'unit_label' => StatusOfFundPrintService::UNITS[$unit]['label'],
            'program' => PrintService::text($saro['description'] ?? ''),
            'saro_reference' => $reference,
            'saro_dtd' => $d && $d->format('Y-m-d') === $date ? 'dtd ' . $d->format('m-d-y') : '',
            'gaa' => $fy > 0 ? 'CY ' . $fy : '',
            'saro_amount' => round(PrintService::amount($saro['amount'] ?? 0), 2),
            'totals' => $tot,
            'rows' => $rows,
            'left_out' => $left,
            'note' => PrintService::text($p['note'] ?? ''),
            'signers' => [
                'prepared' => self::signer($p['prepared_by'] ?? '', '', ['Financial Planning and Control Division']),
                'reviewed' => self::signer($p['reviewed_by'] ?? '', '', ['Division Manager', 'Financial Planning and Control Division']),
                'certified' => self::signer($p['certified_by'] ?? '', null, []),
            ],
            'header_parts' => [],
            'footer_text' => '',
            'file_base' => 'Due-and-Demandable_' . ($stem($reference) !== '' ? $stem($reference) : 'SARO') . ($rcName !== '' ? '_' . $stem($rcName) : ''),
        ];
    }

    /**
     * One signature block: "NAME — Title" from the payload, else the defaults. $defaultName null = the FMD Department Manager (the app's usual signatory, PrintService::signatory),
     * with her title; otherwise the name is left blank to sign and $defaultLines are printed under the line.
     *
     * @param list<string> $defaultLines
     * @return array{name: string, lines: list<string>}
     */
    private static function signer(mixed $raw, ?string $defaultName, array $defaultLines): array
    {
        $raw = PrintService::text($raw);
        if ($raw !== '') {
            foreach ([' — ', ' - '] as $sep) {
                $pos = mb_strpos($raw, $sep);
                if ($pos !== false) {
                    return ['name' => trim(mb_substr($raw, 0, $pos)), 'lines' => [trim(mb_substr($raw, $pos + mb_strlen($sep)))]];
                }
            }

            return ['name' => $raw, 'lines' => []];
        }
        if ($defaultName === null) {
            $s = PrintService::signatory('');

            return ['name' => $s['name'], 'lines' => $s['title_lines']];
        }

        return ['name' => $defaultName, 'lines' => $defaultLines];
    }

    // ═════════════════════════════════════════════════════════════════════════
    // PDF / HTML
    // ═════════════════════════════════════════════════════════════════════════

    /** A4 landscape. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $unit = StatusOfFundPrintService::UNITS[$m['unit'] ?? 'M'] ?? StatusOfFundPrintService::UNITS['M'];
        $pesos = ($m['unit'] ?? 'M') === 'P';
        $num = static fn (float $v): string => ($v < 0 ? '(' : '') . number_format(abs($v) / $unit['div'], $unit['dec']) . ($v < 0 ? ')' : '');
        $blank = static fn (float $v): string => abs($v) < 0.005 ? '' : $num($v);   // a row's own Tax / deduction is left empty when there is none

        $head = '<div class="b">List of Due and Demandable Accounts Payable</div><div class="b">Other Executive Offices</div><div class="b">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="b">Fund:' . ($m['fund'] !== '' ? ' ' . $e($m['fund']) : '') . '</div>'
            . '<div class="b">As of ' . $e($m['as_of']) . '</div><div class="b">In ' . $e($unit['label']) . '</div>'
            . ($m['rc_name'] !== '' ? '<div class="b">Region: ' . $e($m['rc_name']) . '</div>' : '');

        $cols = self::COLS;
        $pct = static fn (int $i): string => (string) $cols[$i][$pesos ? 4 : 3] . '%';
        $th = '';
        foreach ($cols as $i => [$key, $label]) {
            if ($key === 'retention' || $key === 'mobilization') {
                continue;   // under "Other Deductions"
            }
            $th .= '<th rowspan="2" style="width:' . $pct($i) . ';">' . $e($label) . '</th>';
            if ($key === 'tax') {
                // the grouped heading takes the place of the two deduction columns, after Tax
                $th .= '<th colspan="2" style="width:' . ((float) $cols[12][$pesos ? 4 : 3] + (float) $cols[13][$pesos ? 4 : 3]) . '%;">Other Deductions</th>';
            }
        }
        $sub = '<th style="width:' . $pct(12) . ';">10% Ret.</th><th style="width:' . $pct(13) . ';">Liquidation of Mobilization Fee</th>';

        $t = $m['totals'];
        $body = '<tr><td></td><td colspan="5" class="l">' . $e($m['program']) . '</td><td class="c">' . $e($m['saro_reference']) . '</td><td class="c">' . $e($m['gaa']) . '</td><td colspan="7"></td></tr>'
            . '<tr><td></td><td colspan="5"></td><td class="c">' . $e($m['saro_dtd']) . '</td><td class="am">' . $num($m['saro_amount']) . '</td><td colspan="7"></td></tr>'
            . '<tr class="tot"><td colspan="4"></td><td class="b">Total</td><td colspan="3"></td>'
            . '<td class="am b">' . $num($t['obligation']) . '</td><td class="am b">' . $num($t['payment']) . '</td><td class="am b">' . $num($t['gross']) . '</td><td class="am b">' . $num($t['tax']) . '</td>'
            . '<td class="am b">' . $num($t['retention']) . '</td><td class="am b">' . $num($t['mobilization']) . '</td><td class="am b">' . $num($t['net']) . '</td></tr>';
        foreach ($m['rows'] as $r) {
            $body .= '<tr class="ob"><td colspan="3"></td><td>' . $e($r['creditor']) . '</td><td>' . $e($r['obligation_name']) . '</td><td class="c">' . $e($r['number']) . '</td><td colspan="2"></td>'
                . '<td class="am">' . $num($r['obligation']) . '</td><td class="am">' . $num($r['payment']) . '</td><td class="am">' . $num($r['gross']) . '</td><td class="am">' . $blank($r['tax']) . '</td>'
                . '<td class="am">' . $blank($r['retention']) . '</td><td class="am">' . $blank($r['mobilization']) . '</td><td class="am">' . $num($r['net']) . '</td></tr>';
        }
        if (!$m['rows']) {
            $body .= '<tr><td colspan="15" class="none">' . ($m['left_out'] > 0
                ? 'Nothing is due and demandable under this SARO' . ($m['rc_name'] !== '' ? ' for ' . $e($m['rc_name']) : '') . ' — every obligation has been paid.'
                : 'No RFA / LAA is obligated under this SARO' . ($m['rc_name'] !== '' ? ' for ' . $e($m['rc_name']) : '') . '.') . '</td></tr>';
        }

        $notes = [];
        if ($m['left_out'] > 0 && $m['rows']) {
            $notes[] = $m['left_out'] . ' obligation' . ($m['left_out'] === 1 ? '' : 's') . ' with nothing due (fully paid) ' . ($m['left_out'] === 1 ? 'is' : 'are') . ' not listed; the Total counts ' . ($m['left_out'] === 1 ? 'it' : 'them') . '.';
        }
        if ($m['note'] !== '') {
            $notes[] = $m['note'];
        }

        // one table row per part (label · name / line to sign · designation · warranty), so the three blocks line up whatever each has under its name
        $sig = ['', '', '', ''];
        foreach ([['Prepared by:', 'prepared'], ['Reviewed by:', 'reviewed'], ['Certified Correct:', 'certified']] as [$label, $k]) {
            $s = $m['signers'][$k];
            $sig[0] .= '<td>' . $e($label) . '</td>';
            $sig[1] .= '<td class="nm">' . ($s['name'] !== '' ? '<span class="b">' . $e($s['name']) . '</span>' : '<div class="ln">&nbsp;</div>') . '</td>';
            $sig[2] .= '<td>' . implode('', array_map(static fn (string $l): string => '<div>' . $e($l) . '</div>', $s['lines'])) . '</td>';
            $sig[3] .= '<td class="w">' . $e(self::WARRANTY) . '</td>';
        }

        $pageCss = $media === 'print'
            ? '@page{size:A4 landscape;margin:34pt 30pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:782pt;min-height:527pt;margin:0 auto;padding:34pt 30pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';
        $fs = $pesos ? '6.2pt' : '7pt';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:8pt;color:#000;}'
            . '.b{font-weight:bold;}.hd{margin-bottom:9pt;line-height:1.4;font-size:9pt;}'
            // Dompdf ignores <colgroup>, so the first row of the table carries the column widths (percentages)
            . 'table.du{width:100%;border-collapse:collapse;table-layout:fixed;border:.75pt solid #000;font-size:' . $fs . ';}'
            . 'table.du th{border:.5pt solid #000;padding:4pt 2pt;font-size:' . $fs . ';font-weight:normal;text-align:center;vertical-align:middle;}'
            . 'table.du td{padding:2.5pt 3pt;vertical-align:top;border:.5pt solid #000;line-height:1.3;font-size:' . $fs . ';}'
            . 'table.du tr{page-break-inside:avoid;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.c{text-align:center;}td.l{text-align:left;}'
            . 'tr.tot td{border-top:1.3pt solid #000;border-bottom:1.3pt solid #000;}'
            . 'td.none{text-align:center;color:#444;padding:14pt 4pt;}'
            . '.note{margin-top:5pt;font-size:7pt;font-style:italic;}'
            . '.sig{width:100%;border-collapse:collapse;margin-top:26pt;page-break-inside:avoid;table-layout:fixed;}.sig td{width:33.33%;padding:0 16pt 0 0;text-align:left;font-size:8pt;vertical-align:top;line-height:1.35;}'
            . '.sig td.nm{padding-top:24pt;}.sig .ln{border-bottom:.6pt solid #000;width:70%;}'
            . '.sig td.w{padding-top:12pt;font-size:7pt;line-height:1.4;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . '<div class="hd">' . $head . '</div>'
            . '<table class="du"><thead><tr>' . $th . '</tr><tr>' . $sub . '</tr></thead><tbody>' . $body . '</tbody></table>'
            . implode('', array_map(static fn (string $n): string => '<div class="note">' . $e($n) . '</div>', $notes))
            . '<table class="sig"><tr>' . $sig[0] . '</tr><tr>' . $sig[1] . '</tr><tr>' . $sig[2] . '</tr><tr>' . $sig[3] . '</tr></table>'
            . PrintService::bodyClose($media, '');
    }

    // ═════════════════════════════════════════════════════════════════════════
    // Excel
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * The report as an .xlsx — the sheet in cells (A4 landscape, one worksheet, one page wide, thin borders). $m is model(), so the totals, Gross and Net are the PDF's. An amount is a NUMBER in
     * the unit of the print (49.910 in million pesos), shown to the unit's decimals with a negative in brackets; a row's Tax / deductions are empty when there are none, as on the PDF. Text is
     * written as text (never as a formula).
     */
    public function xlsx(array $m): string
    {
        $unit = StatusOfFundPrintService::UNITS[$m['unit'] ?? 'M'] ?? StatusOfFundPrintService::UNITS['M'];
        $amt = static fn (float $v): float => $v / $unit['div'];
        $orBlank = static fn (float $v): ?float => abs($v) < 0.005 ? null : $v / $unit['div'];

        $x = new XlsxWriter('Due and Demandable');
        $x->orientation('landscape');
        foreach (self::COLS as $c => $col) {
            $x->colWidth($c, $col[2]);
        }
        $f = ['name' => 'Arial', 'sz' => 9];
        $bold = $f + ['bold' => true];
        $code = '#,##0.' . str_repeat('0', $unit['dec']);
        $fmt = $code . '_);(' . $code . ')';
        $line = ['border' => '000000'];
        $top = ['v' => 'top', 'wrap' => true];
        $sText = $x->style(['font' => $f, 'align' => $top] + $line);
        $sTextB = $x->style(['font' => $bold, 'align' => $top] + $line);
        $sCtr = $x->style(['font' => $f, 'align' => ['h' => 'center'] + $top] + $line);
        $sNum = $x->style(['font' => $f, 'numFmt' => $fmt, 'align' => ['h' => 'right', 'v' => 'top']] + $line);
        $sNumB = $x->style(['font' => $bold, 'numFmt' => $fmt, 'align' => ['h' => 'right', 'v' => 'top']] + $line);
        $sHead = $x->style(['font' => $f, 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]] + $line);
        $sNone = $x->style(['font' => $f + ['color' => '444444'], 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]] + $line);
        $sBlock = $x->style(['font' => ['name' => 'Arial', 'sz' => 10, 'bold' => true]]);
        $sNote = $x->style(['font' => $f + ['italic' => true], 'align' => ['h' => 'left', 'v' => 'top', 'wrap' => true]]);
        $sPlain = $x->style(['font' => $f]);
        $sBoldPlain = $x->style(['font' => $bold]);
        $sSmall = $x->style(['font' => ['name' => 'Arial', 'sz' => 8], 'align' => ['h' => 'left', 'v' => 'top', 'wrap' => true]]);
        $last = count(self::COLS) - 1;   // 14

        $r = 0;
        $x->set($r++, 0, 'List of Due and Demandable Accounts Payable', $sBlock);
        $x->set($r++, 0, 'Other Executive Offices', $sBlock);
        $x->set($r++, 0, 'NATIONAL HOUSING AUTHORITY', $sBlock);
        $x->set($r++, 0, 'Fund:' . ($m['fund'] !== '' ? ' ' . $m['fund'] : ''), $sBlock);
        $x->set($r++, 0, 'As of ' . $m['as_of'], $sBlock);
        $x->set($r++, 0, 'In ' . $unit['label'], $sBlock);
        if ($m['rc_name'] !== '') {
            $x->set($r++, 0, 'Region: ' . $m['rc_name'], $sBlock);
        }
        $r++;

        // the two heading rows: every column spans both, but "Other Deductions" (over 10% Ret. and Liquidation of Mobilization Fee)
        $h1 = $r;
        $h2 = $r + 1;
        foreach (self::COLS as $c => $col) {
            if ($c === 12 || $c === 13) {
                $x->set($h2, $c, $col[1], $sHead);
                continue;
            }
            $x->set($h1, $c, $col[1], $sHead);
            $x->set($h2, $c, '', $sHead);
            $x->merge($h1, $c, $h2, $c);
        }
        $x->set($h1, 12, 'Other Deductions', $sHead);
        $x->set($h1, 13, '', $sHead);
        $x->merge($h1, 12, $h1, 13);
        $x->rowHeight($h1, 18);
        $x->rowHeight($h2, 40);
        $r = $h2 + 1;

        $cells = function (int $row, int $from, int $to, int $style) use ($x): void {   // a styled, empty run of cells (the borders)
            for ($c = $from; $c <= $to; $c++) {
                $x->set($row, $c, '', $style);
            }
        };
        // the SARO block: Program/Project (over B:F) · SARO No. · GAA, then dtd · the SARO's amount
        $cells($r, 0, $last, $sText);
        $x->set($r, 1, $m['program'], $sText);
        $x->merge($r, 1, $r, 5);
        $x->set($r, 6, $m['saro_reference'], $sCtr);
        $x->set($r, 7, $m['gaa'], $sCtr);
        $x->rowHeight($r, 12.5 * max(1, (int) ceil(mb_strlen($m['program']) / 70)));
        $r++;
        $cells($r, 0, $last, $sText);
        $x->merge($r, 1, $r, 5);
        $x->set($r, 6, $m['saro_dtd'], $sCtr);
        $x->set($r, 7, $amt($m['saro_amount']), $sNum);
        $r++;

        $t = $m['totals'];
        $cells($r, 0, $last, $sTextB);
        $x->set($r, 4, 'Total', $sTextB);
        foreach (['obligation' => 8, 'payment' => 9, 'gross' => 10, 'tax' => 11, 'retention' => 12, 'mobilization' => 13, 'net' => 14] as $k => $c) {
            $x->set($r, $c, $amt($t[$k]), $sNumB);
        }
        $r++;

        foreach ($m['rows'] as $row) {
            $cells($r, 0, $last, $sText);
            $x->set($r, 3, $row['creditor'], $sText);
            $x->set($r, 4, $row['obligation_name'], $sText);
            $x->set($r, 5, $row['number'], $sCtr);
            $x->set($r, 8, $amt($row['obligation']), $sNum);
            $x->set($r, 9, $amt($row['payment']), $sNum);
            $x->set($r, 10, $amt($row['gross']), $sNum);
            $x->set($r, 11, $orBlank($row['tax']), $sNum);
            $x->set($r, 12, $orBlank($row['retention']), $sNum);
            $x->set($r, 13, $orBlank($row['mobilization']), $sNum);
            $x->set($r, 14, $amt($row['net']), $sNum);
            $r++;
        }
        if (!$m['rows']) {
            $cells($r, 0, $last, $sNone);
            $x->set($r, 0, $m['left_out'] > 0
                ? 'Nothing is due and demandable under this SARO' . ($m['rc_name'] !== '' ? ' for ' . $m['rc_name'] : '') . ' — every obligation has been paid.'
                : 'No RFA / LAA is obligated under this SARO' . ($m['rc_name'] !== '' ? ' for ' . $m['rc_name'] : '') . '.', $sNone);
            $x->merge($r, 0, $r, $last);
            $x->rowHeight($r, 30);
            $r++;
        }

        $notes = [];
        if ($m['left_out'] > 0 && $m['rows']) {
            $notes[] = $m['left_out'] . ' obligation' . ($m['left_out'] === 1 ? '' : 's') . ' with nothing due (fully paid) ' . ($m['left_out'] === 1 ? 'is' : 'are') . ' not listed; the Total counts ' . ($m['left_out'] === 1 ? 'it' : 'them') . '.';
        }
        if ($m['note'] !== '') {
            $notes[] = $m['note'];
        }
        if ($notes) {
            $r++;
            foreach ($notes as $n) {
                $cells($r, 0, $last, $sNote);
                $x->set($r, 0, $n, $sNote);
                $x->merge($r, 0, $r, $last);
                $x->rowHeight($r, 12.5 * max(1, (int) ceil(mb_strlen($n) / 200)));
                $r++;
            }
        }

        // Prepared by · Reviewed by · Certified Correct: the label, a line to sign (the name when there is one), the designation, and the warranty statement — A:D, E:I, J:O as on the sheet
        $r += 2;
        $maxLines = max(1, ...array_values(array_map(static fn (array $s): int => count($s['lines']), $m['signers'])));
        $w = $r + 3 + $maxLines + 1;   // the warranty statements all start on one row
        foreach ([[0, 3, 'Prepared by:', 'prepared'], [4, 8, 'Reviewed by:', 'reviewed'], [9, 14, 'Certified Correct:', 'certified']] as [$c1, $c2, $label, $k]) {
            $s = $m['signers'][$k];
            $x->set($r, $c1, $label, $sPlain);
            if ($s['name'] !== '') {
                $x->set($r + 2, $c1, $s['name'], $sBoldPlain);
            } else {
                $x->set($r + 2, $c1, str_repeat('_', 34), $sPlain);
            }
            foreach ($s['lines'] as $i => $l) {
                $x->set($r + 3 + $i, $c1, $l, $sPlain);
            }
            $cells($w, $c1, $c2, $sSmall);
            $x->set($w, $c1, self::WARRANTY, $sSmall);
            $x->merge($w, $c1, $w + 2, $c2);
        }
        $x->rowHeight($r + 2, 30);

        return $x->render();
    }
}
