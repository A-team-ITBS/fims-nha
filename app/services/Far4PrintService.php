<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 4 print form — DBM Monthly Report of Disbursements, as the FAR 4 Reports page shows it (app/pages/far4-reports-page.php): the title
 * block (NATIONAL HOUSING AUTHORITY / MONTHLY REPORT OF DISBURSEMENTS / "FAR No. 4 | For the month of <month year>" / Agency), a two-row coloured
 * heading in the GAD FAR export's colours (Paid this month by — lavender, Paid this month for — orange, Total / Year to date — red, NCA balance —
 * teal), one row per bank account (name, number beneath), a purple PAYMENTS THIS MONTH banner with one row per check / ADA, and a purple TOTAL row.
 *
 * Data: the rows the page already loaded (GET /far_report/far4 → FarReportService::fetchFar4: data = the bank accounts, details = the payments of
 * the month), sent as the payload, so the PDF is exactly what the page (and its Excel export) shows. A zero prints "-", a negative in brackets.
 * No letterhead, no signature block. PDF / HTML only. Printed through PrintService::print('FAR4', …) — A4 landscape.
 */
class Far4PrintService
{
    private const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    private const COLS = ['nca', 'check', 'ada', 'ps', 'mooe', 'co', 'others', 'month', 'ytd', 'balance'];

    /**
     * Model. Payload: fiscal_year, month (1-12), rows [{ account_name | bank_name, account_number, nca_received, checks, ada, ps, mooe, co, others,
     * total_month, disbursed_to_date, nca_balance }], details [{ mode CHECK | ADA, doc_no, doc_date, payee, dv_no, object_class, amount }].
     * The total row is added up here from the rows.
     */
    public function model(array $p): array
    {
        $fy    = (int) PrintService::text($p['fiscal_year'] ?? '');
        $fy    = $fy >= 1900 && $fy <= 2200 ? $fy : (int) date('Y');
        $month = (int) PrintService::text($p['month'] ?? '');
        $month = $month >= 1 && $month <= 12 ? $month : (int) date('n');

        $rows  = [];
        $total = array_fill_keys(self::COLS, 0.0);
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $name = PrintService::text($r['account_name'] ?? '');
            $row  = [
                'name'    => $name !== '' ? $name : PrintService::text($r['bank_name'] ?? ''),
                'number'  => PrintService::text($r['account_number'] ?? ''),
                'nca'     => round(PrintService::amount($r['nca_received'] ?? 0), 2),
                'check'   => round(PrintService::amount($r['checks'] ?? 0), 2),
                'ada'     => round(PrintService::amount($r['ada'] ?? 0), 2),
                'ps'      => round(PrintService::amount($r['ps'] ?? 0), 2),
                'mooe'    => round(PrintService::amount($r['mooe'] ?? 0), 2),
                'co'      => round(PrintService::amount($r['co'] ?? 0), 2),
                'others'  => round(PrintService::amount($r['others'] ?? 0), 2),
                'month'   => round(PrintService::amount($r['total_month'] ?? 0), 2),
                'ytd'     => round(PrintService::amount($r['disbursed_to_date'] ?? 0), 2),
                'balance' => round(PrintService::amount($r['nca_balance'] ?? 0), 2),
            ];
            foreach (self::COLS as $c) {
                $total[$c] += $row[$c];
            }
            $rows[] = $row;
        }

        $details = [];
        foreach (is_array($p['details'] ?? null) ? $p['details'] : [] as $d) {
            if (!is_array($d)) {
                continue;
            }
            $dv        = PrintService::text($d['dv_no'] ?? '');
            $details[] = [
                'mode'   => strtoupper(PrintService::text($d['mode'] ?? '')) === 'CHECK' ? 'Check' : 'ADA',
                'doc_no' => PrintService::text($d['doc_no'] ?? ''),
                'date'   => PrintService::text($d['doc_date'] ?? ''),
                'payee'  => PrintService::text($d['payee'] ?? ''),
                'dv'     => 'DV ' . ($dv !== '' ? $dv : '—'),
                'class'  => PrintService::text($d['object_class'] ?? ''),
                'amount' => round(PrintService::amount($d['amount'] ?? 0), 2),
            ];
        }

        return [
            'fiscal_year'  => $fy,
            'month'        => $month,
            'period_label' => self::MONTHS[$month - 1] . ' ' . $fy,
            'rows'         => $rows,
            'details'      => $details,
            'total'        => array_map(static fn ($v) => round($v, 2), $total),
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-4_' . $fy . '-' . sprintf('%02d', $month),   // the name the page's Excel export uses too
        ];
    }

    /** A4 landscape, 0.4in margins, Arial 7.5pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (float $v) => abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));
        $sub = static fn (string $t) => $t !== '' ? '<div class="sb">' . $e($t) . '</div>' : '';
        $am  = static fn (float $v) => '<td class="am">' . $num($v) . '</td>';

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them.
        $w = [15.5, 9, 7.5, 7.5, 7.5, 7.5, 7.5, 7.5, 9.5, 10.5, 10.5];
        $widths = '<tr class="w">' . implode('', array_map(static fn ($x) => '<td style="width:' . $x . '%;"></td>', $w)) . '</tr>';

        $head = '<thead>' . $widths
            . '<tr><th rowspan="2" class="pl">Bank Account</th><th rowspan="2">NCA Received</th><th colspan="2" class="by">Paid this month by</th>'
            . '<th colspan="4" class="for">Paid this month for</th><th rowspan="2" class="tot">Total this Month</th><th rowspan="2" class="tot">Paid Year to Date</th>'
            . '<th rowspan="2" class="bal">NCA Balance</th></tr>'
            . '<tr><th class="by">Check</th><th class="by">ADA</th><th class="for">PS</th><th class="for">MOOE</th><th class="for">CO</th><th class="for">Others</th></tr></thead>';

        $body = '';
        foreach ($m['rows'] as $r) {
            $body .= '<tr><td><b>' . $e($r['name'] !== '' ? $r['name'] : '—') . '</b>' . $sub($r['number']) . '</td>'
                . $am($r['nca']) . $am($r['check']) . $am($r['ada']) . $am($r['ps']) . $am($r['mooe']) . $am($r['co']) . $am($r['others'])
                . $am($r['month']) . $am($r['ytd']) . $am($r['balance']) . '</tr>';
        }
        if (!$m['rows']) {
            $body = '<tr><td colspan="11" class="none">No data for the selected period.</td></tr>';
        }
        if ($m['details']) {
            $body .= '<tr class="sect"><td colspan="11">PAYMENTS THIS MONTH (' . $e(count($m['details'])) . ')</td></tr>';
            foreach ($m['details'] as $d) {
                $body .= '<tr class="det"><td colspan="2"><b>' . $e($d['mode']) . '</b> ' . $e($d['doc_no']) . ' · ' . $e($d['date']) . '</td>'
                    . '<td colspan="4">' . $e($d['payee'] !== '' ? $d['payee'] : '—') . $sub($d['dv']) . '</td>'
                    . '<td colspan="2" class="ct">' . $e($d['class']) . '</td>' . $am($d['amount']) . '<td colspan="2"></td></tr>';
            }
        }
        $t = $m['total'];
        $body .= '<tr class="total"><td>TOTAL</td>' . $am($t['nca']) . $am($t['check']) . $am($t['ada']) . $am($t['ps']) . $am($t['mooe']) . $am($t['co'])
            . $am($t['others']) . $am($t['month']) . $am($t['ytd']) . $am($t['balance']) . '</tr>';

        $title = '<div class="ttl"><div class="formno">FAR No. 4</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">MONTHLY REPORT OF DISBURSEMENTS</div>'
            . '<div class="sub">FAR No. 4 &nbsp;|&nbsp; For the month of ' . $e($m['period_label']) . '</div></div>'
            . '<div class="meta"><strong>Agency:</strong> NATIONAL HOUSING AUTHORITY</div>';

        $pageCss = $media === 'print'
            ? '@page{size:A4 landscape;margin:29pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:784pt;min-height:535pt;margin:0 auto;padding:29pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:7.5pt;color:#1f2937;}'
            . '.ttl{position:relative;text-align:center;margin-bottom:8pt;padding:0 80pt;}'
            . '.ttl .formno{position:absolute;right:0;top:0;border:.75pt solid #4A148C;color:#4A148C;font-weight:bold;font-size:8pt;padding:2pt 6pt;}'
            . '.ttl .org{font-size:10pt;font-weight:bold;color:#4A148C;}'
            . '.ttl .name{font-size:11pt;font-weight:bold;color:#4A148C;margin-top:2pt;}'
            . '.ttl .sub{font-size:7.5pt;font-style:italic;color:#6B7280;margin-top:3pt;}'
            . '.meta{font-size:7.5pt;color:#333;margin:0 0 6pt;}'
            . 'table.far{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.far th,table.far td{border:.5pt solid #BFC7DB;padding:2.5pt 3pt;vertical-align:top;}'
            . 'table.far th{background:#E8EAF6;color:#1A237E;font-weight:bold;text-align:center;vertical-align:middle;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far th.by{background:#E8EAF6;color:#283593;}table.far th.for{background:#FFF3E0;color:#E65100;}'
            . 'table.far th.tot{background:#FFEBEE;color:#C62828;}table.far th.bal{background:#E0F2F1;color:#00695C;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.ct{text-align:center;}'
            . '.sb{font-size:6.5pt;color:#6B7280;}'
            . 'tr.sect td{background:#4A148C;color:#fff;font-weight:bold;border-color:#4A148C;font-size:8pt;}'
            . 'tr.det td{font-size:7pt;}'
            . 'tr.total td{background:#4A148C;color:#fff;font-weight:bold;border-color:#4A148C;font-size:8pt;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . PrintService::bodyClose($media, '');
    }
}
