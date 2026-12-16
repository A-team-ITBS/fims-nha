<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 1 print form — DBM Statement of Appropriations, Allotments, Obligations, Disbursements and Balances, as the
 * FAR 1 Reports page shows it (app/pages/far1-reports-page.php): the title block (NATIONAL HOUSING AUTHORITY / title /
 * "FAR No. 1 | Fiscal Year …"), a two-row grouped heading (Program / Project · Appropriation · Allotment · Obligations Q1–Q4 + Total ·
 * Disbursements Q1–Q4 + Total · Balances), one purple band per Program with its Projects under it, and a GRAND TOTAL row.
 * The colours follow the GAD FAR export (obligations amber, disbursements red, balances teal, programs purple).
 *
 * Data: the rows the page already loaded (GET /far_report/far1 → FarReportService::fetchFar1), sent as the payload, so the PDF
 * is exactly what the page (and its Excel export) shows. A zero prints "-" and a negative amount in brackets, as the Excel
 * number format does. No letterhead, no signature block (the page has none). PDF / HTML only. Printed through
 * PrintService::print('FAR1', …) — legal landscape, the widest sheet the 16 columns fit on.
 */
class FarPrintService
{
    private const NUM_COLS = [
        'appropriation', 'allotment',
        'obligation_q1', 'obligation_q2', 'obligation_q3', 'obligation_q4', 'obligation',
        'disbursement_q1', 'disbursement_q2', 'disbursement_q3', 'disbursement_q4', 'disbursement',
        'unreleased_appropriation', 'unobligated_allotment', 'unpaid_obligation',
    ];

    /**
     * Model. Payload: fiscal_year (default this year), quarter (1-4, default 4 — the report runs to the end of it), rows [{ program_code, program_name, project_code, project_name, <the 15 amount columns> }]
     * in print order (already grouped by program). The grand total is added up here from the rows.
     */
    public function model(array $p): array
    {
        $fy = PrintService::text($p['fiscal_year'] ?? '');
        $fy = preg_match('/^\d{4}$/', $fy) ? $fy : date('Y');
        $q  = min(4, max(1, (int) ($p['quarter'] ?? 4)));

        $rows   = [];
        $totals = array_fill_keys(self::NUM_COLS, 0.0);
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $row = [
                'program_code' => PrintService::text($r['program_code'] ?? ''),
                'program_name' => PrintService::text($r['program_name'] ?? ''),
                'project_code' => PrintService::text($r['project_code'] ?? ''),
                'project_name' => PrintService::text($r['project_name'] ?? ''),
            ];
            foreach (self::NUM_COLS as $c) {
                $row[$c]     = round(PrintService::amount($r[$c] ?? 0), 2);
                $totals[$c] += $row[$c];
            }
            $rows[] = $row;
        }

        return [
            'fiscal_year'  => $fy,
            'quarter'      => $q,
            'quarter_label' => 'Q' . $q . ' (' . ['Jan – Mar', 'Apr – Jun', 'Jul – Sep', 'Oct – Dec'][$q - 1] . ')',
            'rows'         => $rows,
            'totals'       => array_map(static fn ($v) => round($v, 2), $totals),
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-1_' . $fy . '-Q' . $q,   // the name the page's Excel export uses too
        ];
    }

    /** Legal landscape, 0.4in margins, Arial 6pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (float $v) => abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));

        // Column widths: Dompdf ignores <colgroup>, so the first row of the table carries them (first column 15%, the 15 amounts 5.67% each).
        $first = '15%';
        $w     = '5.67%';
        $widths = '<tr class="w"><td style="width:' . $first . ';"></td>' . str_repeat('<td style="width:' . $w . ';"></td>', 15) . '</tr>';

        $amounts = static function (array $r) use ($num): string {
            $out = '';
            foreach (self::NUM_COLS as $c) {
                $out .= '<td class="am">' . $num((float) $r[$c]) . '</td>';
            }

            return $out;
        };

        $body = '';
        $lastProgram = null;
        foreach ($m['rows'] as $r) {
            if ($r['program_code'] !== $lastProgram) {
                $label = ($r['program_code'] !== '' ? 'Program ' . $r['program_code'] . ' · ' : '') . $r['program_name'];
                $body .= '<tr class="prog"><td colspan="16">' . $e($label) . '</td></tr>';
                $lastProgram = $r['program_code'];
            }
            $name  = $r['project_name'] !== '' ? $r['project_name'] : '(No project)';
            $body .= '<tr><td class="proj">' . $e($name)
                . ($r['project_code'] !== '' ? '<div class="pc">' . $e($r['project_code']) . '</div>' : '') . '</td>' . $amounts($r) . '</tr>';
        }
        if (!$m['rows']) {
            $body = '<tr><td colspan="16" class="none">No data for the selected period.</td></tr>';
        }
        $body .= '<tr class="total"><td>GRAND TOTAL</td>' . $amounts($m['totals']) . '</tr>';

        $q = '<th class="g%d">Q1</th><th class="g%d">Q2</th><th class="g%d">Q3</th><th class="g%d">Q4</th><th class="g%d">Total</th>';
        $head = '<thead>' . $widths
            . '<tr><th rowspan="2" class="g0 pl">Program / Project</th><th rowspan="2" class="g0">Appropriation</th><th rowspan="2" class="g0">Allotment</th>'
            . '<th colspan="5" class="g1">Obligations</th><th colspan="5" class="g2">Disbursements</th><th colspan="3" class="g3">Balances</th></tr>'
            . '<tr>' . sprintf($q, 1, 1, 1, 1, 1) . sprintf($q, 2, 2, 2, 2, 2)
            . '<th class="g3">Not yet released</th><th class="g3">Not yet obligated</th><th class="g3">Not yet paid</th></tr>'
            . '</thead>';

        $title = '<div class="ttl"><div class="formno">FAR No. 1</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">STATEMENT OF APPROPRIATIONS, ALLOTMENTS, OBLIGATIONS, DISBURSEMENTS AND BALANCES</div>'
            . '<div class="sub">FAR No. 1 &nbsp;|&nbsp; Fiscal Year ' . $e($m['fiscal_year']) . ' &nbsp;|&nbsp; ' . $e($m['quarter_label']) . '</div></div>';

        $pageCss = $media === 'print'
            ? '@page{size:legal landscape;margin:29pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:950pt;min-height:570pt;margin:0 auto;padding:29pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:6.5pt;color:#000;}'
            . '.ttl{position:relative;text-align:center;margin-bottom:8pt;}'
            . '.ttl .formno{position:absolute;right:0;top:0;border:.75pt solid #4A148C;color:#000;font-weight:bold;font-size:8pt;padding:2pt 6pt;}'
            . '.ttl .org{font-size:10pt;font-weight:bold;color:#000;}'
            . '.ttl .name{font-size:11pt;font-weight:bold;color:#000;margin-top:2pt;}'
            . '.ttl .sub{font-size:7.5pt;font-style:italic;color:#000;margin-top:3pt;}'
            . 'table.far{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.far th,table.far td{border:.5pt solid #BFC7DB;padding:2pt 2.5pt;}'
            . 'table.far th{color:#000;font-weight:bold;text-align:center;vertical-align:middle;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far th.g1{color:#000;}table.far th.g2{color:#000;}table.far th.g3{color:#000;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}'
            . 'td.proj{padding-left:6pt !important;}td.proj .pc{font-size:5.5pt;color:#000;}'
            . 'tr.prog td{color:#000;font-weight:bold;font-size:7pt;}'
            . 'tr.total td{color:#000;font-weight:bold;border-color:#BFC7DB;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . PrintService::bodyClose($media, '');
    }
}
