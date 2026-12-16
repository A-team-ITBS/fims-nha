<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 4 print form — DBM Monthly Report of Disbursements in the NHA layout, as the FAR 4 Reports page shows it (app/pages/far4-reports-page.php): the title
 * block (NATIONAL HOUSING AUTHORITY / MONTHLY REPORT OF DISBURSEMENTS / "FAR No. 4 | For the month of <month year>" / Agency), a two-row heading (Current Year
 * Budget: PS · MOOE · Fin. Exp · CO · Total; Prior Year's Budget: Prior Year's / Current Year's Accounts Payable; Total; Grand Total; Remarks), one row per
 * Program / Project, a TOTAL row, the Summary (Previous Report / This Month / As of Date) and the three signature blocks (Certified Correct / Recommending
 * Approval / Approved By — the names are signed by hand).
 *
 * Data: the rows the page already loaded (GET /far_report/far4p → FarReportService::fetchFar4Programs: data = the Programs / Projects, summary), sent as the
 * payload, so the PDF is exactly what the page (and its Excel export) shows. A zero prints "-", a negative in brackets. PDF / HTML only. Printed through
 * PrintService::print('FAR4', …) — A4 landscape.
 */
class Far4PrintService
{
    private const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    private const COLS = ['ps', 'mooe', 'fin_exp', 'co', 'total', 'py_payable', 'cy_payable', 'payables', 'grand_total'];

    /**
     * Model. Payload: fiscal_year, month (1-12), rows [{ program_name, project_name, ps, mooe, fin_exp, co, total, py_payable, cy_payable, payables, grand_total }],
     * summary { previous, this_month, as_of }. The total row is added up here from the rows.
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
            $project = PrintService::text($r['project_name'] ?? '');
            $program = PrintService::text($r['program_name'] ?? '');
            $row     = [
                'name' => $project !== '' ? $project : $program,
                'sub'  => $project !== '' ? $program : '',
            ];
            foreach (self::COLS as $c) {
                $row[$c]    = round(PrintService::amount($r[$c] ?? 0), 2);
                $total[$c] += $row[$c];
            }
            $rows[] = $row;
        }

        $s       = is_array($p['summary'] ?? null) ? $p['summary'] : [];
        $summary = [
            'previous'   => round(PrintService::amount($s['previous'] ?? 0), 2),
            'this_month' => round(PrintService::amount($s['this_month'] ?? 0), 2),
            'as_of'      => round(PrintService::amount($s['as_of'] ?? 0), 2),
        ];

        return [
            'fiscal_year'  => $fy,
            'month'        => $month,
            'period_label' => self::MONTHS[$month - 1] . ' ' . date('t', mktime(0, 0, 0, $month, 1, $fy)) . ', ' . $fy,   // "December 31, 2024", as the sample
            'rows'         => $rows,
            'total'        => array_map(static fn ($v) => round($v, 2), $total),
            'summary'      => $summary,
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
        $amounts = static function (array $r) use ($am): string {
            $h = '';
            foreach (self::COLS as $c) {
                $h .= $am($r[$c]);
            }

            return $h;
        };

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them.
        $w = [25, 7.5, 7.5, 7, 7, 8, 8.5, 8.5, 8, 8.5, 4.5];
        $widths = '<tr class="w">' . implode('', array_map(static fn ($x) => '<td style="width:' . $x . '%;"></td>', $w)) . '</tr>';

        $head = '<thead>' . $widths
            . '<tr><th rowspan="2" class="pl">PARTICULARS</th><th colspan="5" class="cy">CURRENT YEAR BUDGET</th><th colspan="2" class="py">PRIOR YEAR\'S BUDGET</th>'
            . '<th rowspan="2" class="tot">TOTAL</th><th rowspan="2" class="tot">GRAND TOTAL</th><th rowspan="2">REMARKS</th></tr>'
            . '<tr><th class="cy">PS</th><th class="cy">MOOE</th><th class="cy">Fin. Exp</th><th class="cy">CO</th><th class="cy">TOTAL</th>'
            . '<th class="py">PRIOR YEAR\'S ACCOUNTS PAYABLE</th><th class="py">CURRENT YEAR\'S ACCOUNTS PAYABLE</th></tr></thead>';

        $body = '';
        foreach ($m['rows'] as $r) {
            $body .= '<tr><td><b>' . $e($r['name'] !== '' ? $r['name'] : '—') . '</b>' . $sub($r['sub']) . '</td>' . $amounts($r) . '<td></td></tr>';
        }
        if (!$m['rows']) {
            $body = '<tr><td colspan="11" class="none">No disbursements released in this month.</td></tr>';
        }
        $body .= '<tr class="total"><td>TOTAL</td>' . $amounts($m['total']) . '<td></td></tr>';

        $s = $m['summary'];
        $summary = '<table class="sum"><tr><td class="sl"></td><th>Previous Report</th><th>This Month</th><th>As of Date</th></tr>'
            . '<tr><td class="sl"><b>Actual Disbursements</b></td>' . $am($s['previous']) . $am($s['this_month']) . $am($s['as_of']) . '</tr></table>';

        $sig = '<table class="sig"><tr>';
        foreach ([['CERTIFIED CORRECT:', 'Manager, Accounting Department'], ['RECOMMENDING APPROVAL:', 'Group Manager, Financial Services Group'], ['APPROVED BY:', 'General Manager']] as [$role, $title]) {
            $sig .= '<td><b>' . $e($role) . '</b><div class="ln"></div>' . $e($title) . '</td>';
        }
        $sig .= '</tr></table>';

        $title = '<div class="ttl"><div class="formno">FAR No. 4</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">MONTHLY REPORT OF DISBURSEMENTS</div>'
            . '<div class="sub">FAR No. 4 &nbsp;|&nbsp; For the month of ' . $e($m['period_label']) . '</div></div>'
            . '<div class="meta"><strong>DEPARTMENT :</strong></div><div class="meta"><strong>AGENCY :</strong> NATIONAL HOUSING AUTHORITY</div>';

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
            . 'table.far th{background:#E8EAF6;color:#1A237E;font-weight:bold;text-align:center;vertical-align:middle;font-size:7pt;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far th.cy{background:#FFF3E0;color:#E65100;}table.far th.py{background:#E8EAF6;color:#283593;}table.far th.tot{background:#FFEBEE;color:#C62828;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}'
            . '.sb{font-size:6.5pt;color:#6B7280;}'
            . 'tr.total td{background:#4A148C;color:#fff;font-weight:bold;border-color:#4A148C;font-size:8pt;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . 'table.sum{margin-top:10pt;border-collapse:collapse;page-break-inside:avoid;}'
            . 'table.sum th,table.sum td{border:.5pt solid #BFC7DB;padding:3pt 8pt;}table.sum th{background:#E8EAF6;color:#1A237E;font-size:7pt;}table.sum td.sl{border:0;padding-right:14pt;}'
            . 'table.sig{width:100%;margin-top:22pt;border-collapse:collapse;page-break-inside:avoid;}'
            . 'table.sig td{width:33%;vertical-align:top;padding:0 16pt 0 0;font-size:7.5pt;}table.sig .ln{border-bottom:.5pt solid #333;height:26pt;margin:0 0 3pt;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . $summary . $sig
            . PrintService::bodyClose($media, '');
    }
}
