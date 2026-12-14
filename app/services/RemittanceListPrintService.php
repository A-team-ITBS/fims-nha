<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * Remittance List print forms — the two papers the Remittance List page (app/pages/remittance-list-page.php) prints from its tabs:
 *   kind 'schedule'  the Schedule of Internal Revenue Taxes Withheld (Tab 2): the NHA title block, then per fund its bank / account line, the
 *                    check-ordered lines with the workbook's visible columns (REFERENCE, CHECK #, CONTRACTORS / SUPPLIERS, GROSS AMOUNT, one per rate or VAT code, TOTAL), the fund's total, the grand total and the Prepared by / Certified
 *                    correct signatories (the workbook's GMP VAT / GMP PT / EWT sheets). Landscape.
 *   kind 'alphalist' the Alphabetical List of Payees attached to the BIR return (Tab 3): the withholding agent, Schedule II (one row per TIN and ATC
 *                    code), the total and the Prepared by / Reviewed by / Certified correct signatories (the workbook's 1600 VT / 1600 PT / 0619 E
 *                    sheets). Portrait.
 *
 * Data: exactly what the page loaded (GET remittance-list/schedule | alphalist — RemittanceListService::fetchSchedule() / fetchAlphalist()),
 * sent back as the payload, so the PDF is what the page and its Excel file show. Each schedule line also carries `handover_text` (the workbook's
 * wording of the check hand-over, built by the page). The month is the date of the voucher's check (the DV date until a check is prepared), as everywhere on the page.
 *
 * No letterhead (the report has its own title block). PDF / HTML only — no DOCX. Printed through PrintService::print('RLIST', …).
 */
class RemittanceListPrintService
{
    private const AGENCY  = 'NATIONAL HOUSING AUTHORITY';
    private const ADDRESS = 'Elliptical Road, Diliman, Quezon City';

    /**
     * Payload: kind ('schedule' | 'alphalist'), form (the BIR form number, e.g. 1600-VT), tax_name, period (YYYY-MM), period_label,
     * signers { prepared, reviewed, certified } (names) and:
     *   schedule  → columns [{key,label}], funds [{ is_others, fund_name, account_no, bank_name, count, gross, withheld, by_col,
     *               lines [{ check_no, dv_no, rfa_no, dept_source, handover_text, payee, tin, particulars, atc_code, gross, withheld, col }] }]
     *   alphalist → agent { tin, name }, rows [{ seq, tin, name, atc_code, nature, base, rate, amount, missing_tin }], total
     */
    public function model(array $p): array
    {
        $t    = static fn ($v) => PrintService::text($v ?? '');
        $kind = ($p['kind'] ?? '') === 'alphalist' ? 'alphalist' : 'schedule';
        $a    = static fn (mixed $v): array => is_array($v) ? $v : [];

        $m = [
            'kind'        => $kind,
            'form'        => $t($p['form'] ?? ''),
            'tax_name'    => $t($p['tax_name'] ?? ''),
            'period_label' => $t($p['period_label'] ?? ''),
            'signers'     => [
                'prepared'  => $t($a($p['signers'] ?? null)['prepared'] ?? ''),
                'reviewed'  => $t($a($p['signers'] ?? null)['reviewed'] ?? ''),
                'certified' => $t($a($p['signers'] ?? null)['certified'] ?? ''),
            ],
            'orientation' => $kind === 'schedule' ? 'landscape' : 'portrait',
            'header_parts' => [],
            'footer_text'  => '',
        ];
        $period = preg_match('/^\d{4}-\d{2}$/', (string) ($p['period'] ?? '')) ? $p['period'] : date('Y-m');
        $tax    = preg_replace('/[^A-Za-z0-9]/', '', (string) ($p['tax'] ?? '')) ?: 'tax';

        if ($kind === 'alphalist') {
            $rows = [];
            foreach ($a($p['rows'] ?? null) as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $rows[] = [
                    'seq'    => (int) ($r['seq'] ?? 0),
                    'tin'    => !empty($r['missing_tin']) ? 'No TIN' : $t($r['tin'] ?? ''),
                    'name'   => $t($r['name'] ?? ''),
                    'atc'    => $t($r['atc_code'] ?? ''),
                    'nature' => $t($r['nature'] ?? ''),
                    'base'   => round(PrintService::amount($r['base'] ?? 0), 2),
                    'rate'   => isset($r['rate']) && $r['rate'] !== null && $r['rate'] !== '' ? (float) $r['rate'] : null,
                    'amount' => round(PrintService::amount($r['amount'] ?? 0), 2),
                ];
            }
            $agent       = $a($p['agent'] ?? null);
            $m['agent']  = ['tin' => $t($agent['tin'] ?? ''), 'name' => $t($agent['name'] ?? '')];
            $m['rows']   = $rows;
            $m['total']  = round(PrintService::amount($p['total'] ?? array_sum(array_column($rows, 'amount'))), 2);
            $m['file_base'] = 'Alphalist-' . ($m['form'] !== '' ? $m['form'] : $tax) . '-' . $period;

            return $m;
        }

        $cols = [];
        foreach ($a($p['columns'] ?? null) as $c) {
            if (is_array($c) && isset($c['key'])) {
                $cols[] = ['key' => (string) $c['key'], 'label' => $t($c['label'] ?? '')];
            }
        }
        $funds = [];
        $grand = ['gross' => 0.0, 'withheld' => 0.0, 'by' => [], 'count' => 0];
        foreach ($a($p['funds'] ?? null) as $f) {
            if (!is_array($f)) {
                continue;
            }
            $lines = [];
            foreach ($a($f['lines'] ?? null) as $l) {
                if (!is_array($l)) {
                    continue;
                }
                $lines[] = [
                    'check_no' => $t($l['check_no'] ?? ''), 'dv_no' => $t($l['dv_no'] ?? ''), 'rfa_no' => $t($l['rfa_no'] ?? ''),
                    'dept' => $t($l['dept_source'] ?? ''), 'handover' => $t($l['handover_text'] ?? ''),
                    'payee' => $t($l['payee'] ?? ''), 'tin' => $t($l['tin'] ?? ''), 'particulars' => $t($l['particulars'] ?? ''),
                    'atc' => $t($l['atc_code'] ?? ''), 'gross' => round(PrintService::amount($l['gross'] ?? 0), 2),
                    'withheld' => round(PrintService::amount($l['withheld'] ?? 0), 2), 'col' => (string) ($l['col'] ?? ''),
                ];
            }
            $by = [];
            foreach ($a($f['by_col'] ?? null) as $k => $v) {
                $by[(string) $k] = round(PrintService::amount($v), 2);
            }
            $fund = [
                'others' => !empty($f['is_others']), 'name' => $t($f['fund_name'] ?? ''), 'account' => $t($f['account_no'] ?? ''), 'bank' => $t($f['bank_name'] ?? ''),
                'gross' => round(PrintService::amount($f['gross'] ?? 0), 2), 'withheld' => round(PrintService::amount($f['withheld'] ?? 0), 2),
                'by' => $by, 'lines' => $lines,
            ];
            $funds[] = $fund;
            $grand['gross'] += $fund['gross'];
            $grand['withheld'] += $fund['withheld'];
            $grand['count'] += count($lines);
            foreach ($cols as $c) {
                $grand['by'][$c['key']] = ($grand['by'][$c['key']] ?? 0) + ($by[$c['key']] ?? 0);
            }
        }
        $m['columns']   = $cols;
        $m['funds']     = $funds;
        $m['grand']     = $grand;
        $m['file_base'] = 'Schedule-' . $tax . '-' . $period;

        return $m;
    }

    /** Legal paper (portrait), 7.5pt Arial. $media 'screen' (an HTML sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $money = static fn (float $v, bool $blank = false) => $blank && abs($v) < 0.005 ? '-' : PrintService::money($v);
        $img   = static function (string $file, int $h, string $style = '') {
            $src = PrintService::imageDataUri($file);

            return $src ? '<img src="' . $src . '" style="height:' . $h . 'pt;' . $style . '">' : '';
        };
        $land = $m['orientation'] === 'landscape';

        $subtitle = $m['kind'] === 'schedule'
            ? 'SCHEDULE OF INTERNAL REVENUE TAXES WITHHELD &mdash; ' . $e(strtoupper($m['tax_name'])) . ($m['form'] !== '' ? ' &middot; <span style="white-space:nowrap;">BIR FORM ' . $e($m['form']) . '</span>' : '')
            : 'ATTACHMENT TO BIR FORM ' . $e($m['form']) . ' &mdash; ALPHABETICAL LIST OF PAYEES';
        $title = '<table class="ttl"><tr>'
            . '<td style="width:14%;text-align:center;">' . $img('letterhead/nha-logo.png', 44) . '</td>'
            . '<td style="width:72%;text-align:center;"><div class="b big">' . self::AGENCY . '</div><div>' . self::ADDRESS . '</div>'
            . '<div class="b" style="margin-top:4pt;">' . $subtitle . '</div><div class="b">FOR THE MONTH OF ' . $e(strtoupper($m['period_label'])) . '</div></td>'
            . '<td style="width:14%;text-align:center;white-space:nowrap;">' . $img('letterhead/pambansang-pabahay.png', 38, 'margin-right:3pt;') . $img('letterhead/bagong-pilipinas.png', 38) . '</td>'
            . '</tr></table>';

        $sign = static function (array $items) use ($e, $m): string {
            $cells = '';
            foreach ($items as [$key, $label, $role]) {
                $cells .= '<td><div class="sl">' . $e($label) . '</div><div class="sn">' . $e(strtoupper($m['signers'][$key] ?: '')) . '&nbsp;</div><div class="st">' . $e($role) . '</div></td>';
            }

            return '<table class="sg"><tr>' . $cells . '</tr></table>';
        };

        if ($m['kind'] === 'alphalist') {
            $body = '';
            foreach ($m['rows'] as $r) {
                $rate = $r['rate'] === null ? '' : rtrim(rtrim(number_format($r['rate'], 2), '0'), '.') . '%';
                $body .= '<tr><td class="c">' . $r['seq'] . '</td><td class="nw">' . $e($r['tin']) . '</td><td>' . $e($r['name']) . '</td><td class="nw">' . $e($r['atc']) . '</td>'
                    . '<td>' . $e(strtoupper($r['nature'])) . '</td><td class="am">' . $money($r['base']) . '</td><td class="am">' . $e($rate) . '</td><td class="am">' . $money($r['amount']) . '</td></tr>';
            }
            if (!$m['rows']) {
                $body = '<tr><td colspan="8" class="none">Nothing withheld.</td></tr>';
            }
            $body .= '<tr class="total"><td colspan="7" style="text-align:right;">TOTAL</td><td class="am">' . $money($m['total']) . '</td></tr>';
            $main = '<table class="ag"><tr><td>WITHHOLDING AGENT&rsquo;S TIN : <b>' . $e($m['agent']['tin']) . '</b></td><td>WITHHOLDING AGENT&rsquo;S NAME : <b>' . $e($m['agent']['name']) . '</b></td></tr></table>'
                . '<div class="b" style="margin:6pt 0 3pt;">SCHEDULE II &nbsp;&nbsp; ALPHABETICAL LIST OF PAYEES FROM WHOM TAXES WERE WITHHELD</div>'
                . '<table class="tb"><thead><tr>'
                . '<th style="width:5%;">SEQ. NO.</th><th style="width:14%;">TIN</th><th style="width:25%;">INDIVIDUAL / CORPORATION</th><th style="width:8%;">ATC</th>'
                . '<th style="width:24%;">NATURE OF PAYMENT</th><th style="width:10%;">AMOUNT</th><th style="width:5%;">TAX RATE</th><th style="width:9%;">TAX REQUIRED TO BE WITHHELD</th></tr>'
                . '<tr class="no"><th>(1)</th><th>(2)</th><th>(3)</th><th>(4)</th><th>(5)</th><th>(6)</th><th>(7)</th><th>(8)</th></tr></thead>'
                . '<tbody>' . $body . '</tbody></table>'
                . $sign([['prepared', 'PREPARED BY :', 'Chief Corporate Accountant A'], ['reviewed', 'REVIEWED BY :', 'Division Manager A, Disbursement Control Division'],
                         ['certified', 'CERTIFIED CORRECT :', 'Department Manager A, Accounting Department']]);
        } else {
            // The columns are the workbook's, word for word: REFERENCE (DV/LV) · CHECK # · CONTRACTORS / SUPPLIERS · GROSS AMOUNT · one column per rate (or VAT code) · TOTAL.
            $cols  = $m['columns'];
            $nc    = 3 + 1 + count($cols) + 1;
            $na    = count($cols) + 2;                       // GROSS AMOUNT, the rate columns, TOTAL
            $cw    = round(min(13.0, 52 / $na), 2);
            $left  = 100 - $cw * $na;                        // what the three text columns share
            $w     = [round($left * 0.24, 2), round($left * 0.18, 2), round($left * 0.58, 2)];
            $th    = '<th style="width:' . $w[0] . '%;">REFERENCE (DV/LV)</th><th style="width:' . $w[1] . '%;">CHECK #</th><th style="width:' . $w[2] . '%;">CONTRACTORS / SUPPLIERS</th>'
                . '<th style="width:' . $cw . '%;">GROSS AMOUNT</th>';
            foreach ($cols as $c) {
                $th .= '<th style="width:' . $cw . '%;">' . $e($c['label']) . '</th>';
            }
            $th .= '<th style="width:' . $cw . '%;">TOTAL</th>';
            $colCells = static function (array $by, float $withheld) use ($cols, $money): string {
                $o = '';
                foreach ($cols as $c) {
                    $o .= '<td class="am">' . $money($by[$c['key']] ?? 0, true) . '</td>';
                }

                return $o . '<td class="am">' . $money($withheld) . '</td>';
            };
            $body = '';
            foreach ($m['funds'] as $f) {
                $label = $f['others'] ? 'OTHERS (no check or bank account)' : $f['name'];
                $meta  = ($f['bank'] !== '' ? $e($f['bank']) : '') . ($f['account'] !== '' ? ' &middot; Account No. ' . $e($f['account']) : '');
                $body .= '<tr class="fund"><td colspan="3"><b>Fund: ' . $e($label) . '</b>' . ($meta !== '' ? ' &nbsp; ' . $meta : '') . '</td><td class="am"><b>' . $money($f['gross'])
                    . '</b></td>' . $colCells($f['by'], $f['withheld']) . '</tr>';
                foreach ($f['lines'] as $l) {
                    $by = [$l['col'] => $l['withheld']];
                    $body .= '<tr><td class="nw">' . $e($l['dv_no']) . '</td><td class="nw">' . ($l['check_no'] !== '' ? $e($l['check_no']) : '&mdash;') . '</td><td>' . $e($l['payee']) . '</td>'
                        . '<td class="am">' . $money($l['gross']) . '</td>' . $colCells($by, $l['withheld']) . '</tr>';
                }
                $body .= '<tr class="sub"><td colspan="3">TOTAL ' . $e(strtoupper($f['others'] ? 'OTHERS' : $f['name'])) . '</td><td class="am">' . $money($f['gross']) . '</td>'
                    . $colCells($f['by'], $f['withheld']) . '</tr>';
            }
            if (!$m['funds']) {
                $body = '<tr><td colspan="' . $nc . '" class="none">Nothing withheld.</td></tr>';
            } else {
                $g = $m['grand'];
                $body .= '<tr class="total"><td colspan="3">GRAND TOTAL &middot; ' . $g['count'] . ' line' . ($g['count'] === 1 ? '' : 's') . '</td><td class="am">' . $money($g['gross'])
                    . '</td>' . $colCells($g['by'], $g['withheld']) . '</tr>';
            }
            $main = '<table class="tb"><thead><tr>' . $th . '</tr></thead><tbody>' . $body . '</tbody></table>'
                . $sign([['prepared', 'PREPARED BY :', 'Chief Corporate Accountant A'], ['certified', 'CERTIFIED CORRECT :', 'Department Manager A, Accounting Department']]);
        }

        $pageCss = $media === 'print'
            ? '@page{size:legal ' . ($land ? 'landscape' : 'portrait') . ';margin:28pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:' . ($land ? '952' : '556') . 'pt;margin:0 auto;padding:28pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:7.5pt;color:#000;}'
            . '.b{font-weight:bold;}.big{font-size:10pt;}'
            . 'table.ttl{width:100%;border-collapse:collapse;margin-bottom:8pt;}table.ttl td{padding:2pt 4pt;vertical-align:middle;line-height:1.4;}'
            . 'table.ag{width:100%;border-collapse:collapse;}table.ag td{padding:2pt 0;width:50%;}'
            . 'table.tb{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.tb th{border:.75pt solid #000;background:#d9e1f2;font-weight:bold;padding:3pt 3pt;text-align:center;}table.tb tr.no th{font-weight:normal;padding:1pt 3pt;}'
            . 'table.tb td{padding:2pt 3pt;border:.5pt solid #777;vertical-align:top;word-wrap:break-word;}'
            . 'table.tb tr{page-break-inside:avoid;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.nw{white-space:nowrap;}td.c{text-align:center;}'
            . '.tin{color:#555;font-size:6.5pt;}'
            . 'tr.fund td{background:#ededed;border-top:.75pt solid #000;}'
            . 'tr.sub td{font-weight:bold;border-top:.75pt solid #000;}'
            . 'tr.total td{font-weight:bold;border-top:.75pt solid #000;border-bottom:3pt double #000;}'
            . 'td.none{text-align:center;padding:20pt 0 !important;}'
            . 'table.sg{width:100%;margin-top:26pt;border-collapse:collapse;page-break-inside:avoid;}table.sg td{width:33%;vertical-align:top;padding-right:16pt;}'
            . '.sl{font-weight:bold;}.sn{margin-top:20pt;font-weight:bold;border-bottom:.75pt solid #000;display:inline-block;min-width:150pt;}.st{margin-top:2pt;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title . $main
            . PrintService::bodyClose($media, '');
    }
}
