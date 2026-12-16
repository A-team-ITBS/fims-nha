<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * Status of Funds print form — the statement of ONE SARO, laid out like the client's `for print` sheet (the per-SARO workbooks of the status of funds, e.g.
 * "BATANGAS - August 2026.xls"): a left-aligned title block (NATIONAL HOUSING AUTHORITY / STATUS OF FUNDS FOR <SARO description> / (In Million Pesos) / As of <date>),
 * then a ruled table PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED · ACCOUNTS PAYABLE:
 *   SARO NO. … dated …             SARO amount in OBLIGATED
 *   NCA … dated …                  each NCA's amount in DISBURSED (the cash released)
 *   TOTAL                          the SARO's and the NCAs' totals
 *   Obligations:                   one row per RFA / LAA under the SARO — its payee, particulars, number, what it obligated, what has been disbursed against it
 *                                  and what is still payable (obligated − disbursed)
 *   Total                          of the rows shown
 *   BALANCE                        SARO − obligated (under OBLIGATED) and NCA − disbursed (under DISBURSED)
 * and the Prepared / Reviewed / Noted by lines. The amounts are in the UNIT the payload asks for (`unit`): million pesos to three decimals — the sheet's own, and the default — billion pesos to three
 * decimals, thousand pesos or the full amount in pesos (to the centavo) to two decimals; a negative one in brackets, as the sheet writes them. The unit is also what the "(In … Pesos)" line of the title block says, and in pesos the three amount columns are
 * made wider so a full amount fits.
 *
 * Data: StatusOfFundService::fetchStatement() (GET /status_of_fund/statement/{id}) — the page sends what it loaded as the payload, the same way the Trial Balance
 * page does; the totals, the payable and the balances are worked out HERE again from the rows, so a payload can never print figures that do not add up.
 * With an RC picked on the page, only that RC's RFAs / LAAs are in `obligations` and a "Region" line (the RC's name) is added to the title block.
 *
 * No letterhead (the sheet has its own title block). PDF / HTML only — there is no DOCX layout. Printed through PrintService::print('SOF', …), POST /print/sof.
 */
class StatusOfFundPrintService
{
    /** The Amount Unit of the statement: key → [what the "(In …)" line says, what the pesos are divided by, decimals]. 'M' is the sheet's. */
    private const UNITS = [
        'P' => ['label' => 'Pesos', 'div' => 1, 'dec' => 2],
        'K' => ['label' => 'Thousand Pesos', 'div' => 1000, 'dec' => 2],
        'M' => ['label' => 'Million Pesos', 'div' => 1000000, 'dec' => 3],
        'B' => ['label' => 'Billion Pesos', 'div' => 1000000000, 'dec' => 3],
    ];

    /**
     * Model. Payload:
     *   saro        { reference, description, date, amount }                       the SARO (description = the program / project title in the heading)
     *   ncas        [{ reference, date, amount }]                                  its NCAs
     *   obligations [{ number, payee, particulars, obligated, disbursed }]         the RFAs / LAAs to list
     *   rc_name     (optional) the RC the obligations are limited to
     *   fund_label  (optional) what the first line calls the fund: 'SARO' (default), 'Trust Fund' or 'NDRRMC' — the Fund Utilization page prints those too. Its record is sent as `saro`,
     *               the ORs released under a Trust Fund as `ncas`; nothing else about the sheet changes
     *   as_of       (optional) the date line, default today
     *   unit        (optional) the Amount Unit the amounts are printed in: 'P' pesos (the full amount, to the centavo) · 'K' thousand pesos · 'M' million pesos (default — the client's sheet) · 'B' billion pesos; anything else is 'M'
     *   note        (optional) a line printed under the table (e.g. why there are no obligations)
     */
    public function model(array $p): array
    {
        $saro = is_array($p['saro'] ?? null) ? $p['saro'] : [];
        $saroAmount = round(PrintService::amount($saro['amount'] ?? 0), 2);

        $ncas = [];
        $ncaTotal = 0.0;
        foreach (is_array($p['ncas'] ?? null) ? $p['ncas'] : [] as $n) {
            if (!is_array($n)) {
                continue;
            }
            $amount = round(PrintService::amount($n['amount'] ?? 0), 2);
            $ncaTotal += $amount;
            $ncas[] = ['reference' => PrintService::text($n['reference'] ?? ''), 'date' => self::dated($n['date'] ?? ''), 'amount' => $amount];
        }

        $rows = [];
        $obligated = 0.0;
        $disbursed = 0.0;
        foreach (is_array($p['obligations'] ?? null) ? $p['obligations'] : [] as $o) {
            if (!is_array($o)) {
                continue;
            }
            $ob = round(PrintService::amount($o['obligated'] ?? 0), 2);
            $di = round(PrintService::amount($o['disbursed'] ?? 0), 2);
            $obligated += $ob;
            $disbursed += $di;
            $rows[] = [
                'payee' => PrintService::text($o['payee'] ?? ''),
                'particulars' => PrintService::text($o['particulars'] ?? ''),
                'number' => PrintService::text($o['number'] ?? ''),
                'obligated' => $ob,
                'disbursed' => $di,
                'payable' => round($ob - $di, 2),
            ];
        }
        $obligated = round($obligated, 2);
        $disbursed = round($disbursed, 2);
        $ncaTotal = round($ncaTotal, 2);

        $unit = strtoupper(PrintService::text($p['unit'] ?? ''));
        $unit = isset(self::UNITS[$unit]) ? $unit : 'M';

        $reference = PrintService::text($saro['reference'] ?? '');
        $fundLabel = PrintService::text($p['fund_label'] ?? '') !== '' ? PrintService::text($p['fund_label']) : 'SARO';
        $rcName = PrintService::text($p['rc_name'] ?? '');
        $stem = static fn (string $s): string => trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $s), '-');

        return [
            'title' => mb_strtoupper(PrintService::text($saro['description'] ?? '')),
            'as_of' => PrintService::text($p['as_of'] ?? '') !== '' ? PrintService::text($p['as_of']) : date('F j, Y'),
            'rc_name' => $rcName,
            'unit' => $unit,
            'unit_label' => self::UNITS[$unit]['label'],
            'fund_label' => $fundLabel,
            'saro_reference' => $reference,
            'saro_date' => self::dated($saro['date'] ?? ''),
            'saro_amount' => $saroAmount,
            'ncas' => $ncas,
            'nca_total' => $ncaTotal,
            'rows' => $rows,
            'obligated' => $obligated,
            'disbursed' => $disbursed,
            'payable' => round($obligated - $disbursed, 2),
            'balance_obligated' => round($saroAmount - $obligated, 2),
            'balance_disbursed' => round($ncaTotal - $disbursed, 2),
            'note' => PrintService::text($p['note'] ?? ''),
            'header_parts' => [],
            'footer_text' => '',
            'file_base' => 'Status-of-Funds_' . ($stem($reference) !== '' ? $stem($reference) : ($stem($fundLabel) !== '' ? $stem($fundLabel) : 'SARO')) . ($rcName !== '' ? '_' . $stem($rcName) : ''),
        ];
    }

    /** "2018-12-03" → "December 03, 2018", the way the sheet writes the date of a SARO / NCA; anything else as PrintService::longDate() gives it. */
    private static function dated(mixed $v): string
    {
        $d = \DateTime::createFromFormat('Y-m-d', substr(PrintService::text($v), 0, 10));

        return $d && $d->format('Y-m-d') === substr(PrintService::text($v), 0, 10) ? $d->format('F d, Y') : PrintService::longDate($v);
    }

    /** A4 portrait, Arial 8pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        // In the unit of the model (million pesos to three decimals unless it says otherwise), a negative in brackets: 49,910,000 → 49.910 (million) · 49,910.00 (thousand) · 49,910,000.00 (pesos),
        // -20,125,000 → (20.125) …
        $unit = self::UNITS[$m['unit'] ?? 'M'] ?? self::UNITS['M'];
        $mil = static fn (float $v): string => ($v < 0 ? '(' : '') . number_format(abs($v) / $unit['div'], $unit['dec']) . ($v < 0 ? ')' : '');
        // the widths of the six columns (PAYEE · PARTICULARS · RFA # · OBLIGATED · DISBURSED · ACCOUNTS PAYABLE): a full amount in pesos is the widest, so its columns get the room
        $w = ($m['unit'] ?? 'M') === 'P' ? [15, 25, 11, 16.3, 16.3, 16.4] : [17, 31, 12, 13, 13.5, 13.5];
        // a row's own figure is left blank when it is nothing (an RFA with no voucher yet); the TOTAL / BALANCE rows always show theirs
        $milOrBlank = static fn (float $v): string => abs($v) < 0.005 ? '' : $mil($v);

        $body = '<tr><td colspan="3" class="b">' . $e(mb_strtoupper($m['fund_label'])) . ' NO. ' . $e($m['saro_reference']) . ' dated ' . $e($m['saro_date']) . '</td>'
            . '<td class="am b">' . $mil($m['saro_amount']) . '</td><td></td><td></td></tr>';
        foreach ($m['ncas'] as $n) {
            $body .= '<tr><td colspan="3" class="b">' . $e($n['reference']) . ' dated ' . $e($n['date']) . '</td><td></td><td class="am b">' . $mil($n['amount']) . '</td><td></td></tr>';
        }
        $body .= '<tr class="tot"><td colspan="3" class="ctr b">TOTAL</td><td class="am b">' . $mil($m['saro_amount']) . '</td><td class="am b">' . $mil($m['nca_total']) . '</td><td></td></tr>';

        $body .= '<tr><td colspan="6" class="sub"><i>Obligations:</i></td></tr>';
        foreach ($m['rows'] as $r) {
            $body .= '<tr class="ob"><td>' . $e($r['payee']) . '</td><td>' . $e($r['particulars']) . '</td><td class="num">' . $e($r['number']) . '</td>'
                . '<td class="am">' . $milOrBlank($r['obligated']) . '</td><td class="am">' . $milOrBlank($r['disbursed']) . '</td><td class="am">' . $milOrBlank($r['payable']) . '</td></tr>';
        }
        if (!$m['rows']) {
            $body .= '<tr><td colspan="6" class="none">No RFA / LAA is obligated under this ' . $e($m['fund_label']) . ($m['rc_name'] !== '' ? ' for ' . $e($m['rc_name']) : '') . '.</td></tr>';
        }
        $body .= '<tr class="tot"><td colspan="3" class="ctr b">Total</td><td class="am b">' . $mil($m['obligated']) . '</td><td class="am b">' . $mil($m['disbursed']) . '</td><td class="am b">' . $mil($m['payable']) . '</td></tr>';
        $body .= '<tr class="bal"><td colspan="3" class="ctr b">B A L A N C E</td><td class="am b">' . $mil($m['balance_obligated']) . '</td><td class="am b">' . $mil($m['balance_disbursed']) . '</td><td></td></tr>';

        $head = '<div class="b">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="b">STATUS OF FUNDS' . ($m['title'] !== '' ? ' FOR ' . $e($m['title']) : '') . '</div>'
            . '<div class="b">(In ' . $e($unit['label']) . ')</div>'
            . '<div class="b">As of ' . $e($m['as_of']) . '</div>'
            . ($m['rc_name'] !== '' ? '<div class="b">Region: ' . $e($m['rc_name']) . '</div>' : '');

        $pageCss = $media === 'print'
            ? '@page{size:A4 portrait;margin:34pt 30pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:535pt;min-height:770pt;margin:0 auto;padding:34pt 30pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:8pt;color:#000;}'
            . '.b{font-weight:bold;}.hd{margin-bottom:8pt;line-height:1.4;}'
            // Dompdf ignores <colgroup>, so the first row of the table carries the column widths (the `w` row, no height)
            . 'table.st{width:100%;border-collapse:collapse;table-layout:fixed;border:.75pt solid #000;}'
            . 'table.st th{border-bottom:.75pt solid #000;border-top:.75pt solid #000;padding:7pt 4pt;font-size:7.5pt;font-weight:bold;letter-spacing:1.2pt;text-align:center;}'
            . 'table.st th.l{text-align:left;padding-left:8pt;}'
            . 'table.st td{padding:2pt 4pt;vertical-align:top;border-left:.5pt solid #000;border-right:.5pt solid #000;line-height:1.3;}'
            . 'table.st tr{page-break-inside:avoid;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.num{white-space:nowrap;text-align:center;}td.ctr{text-align:center;}'
            . 'tr.tot td{border-top:.75pt solid #000;border-bottom:.75pt solid #000;padding:3pt 4pt;}'
            . 'tr.bal td{border-bottom:.75pt solid #000;padding:3pt 4pt;}'
            . 'td.sub{padding-top:5pt !important;}'
            . 'tr.ob td{padding-bottom:3pt;}'
            . 'td.none{text-align:center;color:#444;padding:14pt 4pt !important;}'
            . '.note{margin-top:6pt;font-size:7.5pt;font-style:italic;}'
            . '.sig{width:100%;border-collapse:collapse;margin-top:34pt;page-break-inside:avoid;}.sig td{width:33%;padding:0 14pt;text-align:left;font-size:8pt;vertical-align:top;}'
            . '.sig .ln{border-top:.75pt solid #000;margin-top:26pt;padding-top:2pt;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . '<div class="hd">' . $head . '</div>'
            // Dompdf ignores <colgroup> widths, so the heading row carries them (percentages)
            . '<table class="st"><thead><tr><th class="l" style="width:' . $w[0] . '%;">P A Y E E</th><th style="width:' . $w[1] . '%;">P A R T I C U L A R S</th><th style="width:' . $w[2] . '%;">RFA #</th>'
            . '<th style="width:' . $w[3] . '%;">OBLIGATED</th><th style="width:' . $w[4] . '%;">DISBURSED</th><th style="width:' . $w[5] . '%;">ACCOUNTS PAYABLE</th></tr></thead>'
            . '<tbody>' . $body . '</tbody></table>'
            . ($m['note'] !== '' ? '<div class="note">' . $e($m['note']) . '</div>' : '')
            . '<table class="sig"><tr><td><div>Prepared by:</div><div class="ln"></div></td><td><div>Reviewed by:</div><div class="ln"></div></td><td><div>Noted by:</div><div class="ln"></div></td></tr></table>'
            . PrintService::bodyClose($media, '');
    }
}
