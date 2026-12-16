<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 3 print form — DBM Aging of Due and Demandable Obligations, laid out as the GAD FAR 3 template (NHA-GAD_FAR_3):
 * the title block (NATIONAL HOUSING AUTHORITY / AGING OF DUE AND DEMANDABLE OBLIGATIONS / "As of the <date>" / Form · FY / Department / Agency /
 * Operating Unit / Organization Code (UACS) / Funding Source Code), then 12 columns — Project Site / Payee / Contractor · Particulars · RFA # · Date ·
 * SARO · RFA Amount · DISBURSEMENT (CARRY-OVER: as of 12/31 of last year | JAN–<as-of month>; CURRENT: JAN–<month before> | <as-of month>) · Total ·
 * Accounts Payable. The unpaid RFAs / LAAs are grouped as before — a program banner (with its total), an office banner, one row per RFA / LAA, the
 * office total — and a GRAND TOTAL. Department, Organization Code and Funding Source Code print as "—": the app holds none of them.
 *
 * Data: the rows the page already loaded (GET /far_report/far3 → FarReportService::fetchFar3), sent as the payload, so the PDF is exactly
 * what the page (and its Excel export) shows. A zero prints "-", a negative in brackets. No letterhead, no signature block. PDF / HTML only.
 * Printed through PrintService::print('FAR3', …) — A4 landscape.
 */
class Far3PrintService
{
    private const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];

    /** The money columns, left to right: model key => payload key. RFA Amount · Carry-over (prior year-end | this year) · Current (before the month | the month) · Total · Accounts Payable. */
    private const MONEY = [
        'rfa'      => 'obligated_amount',
        'co_prior' => 'disb_carry_prior',
        'co_ytd'   => 'disb_carry_ytd',
        'cu_prior' => 'disb_current_prior',
        'cu_month' => 'disb_current_month',
        'paid'     => 'paid_amount',
        'ap'       => 'amount',
    ];

    /**
     * Model. Payload: as_of (YYYY-MM-DD; default today), rows [{ allocation_number | request_referrence_no, allocation_type, project_code, payee, particulars, saro_no,
     * program_code, rc_name, obligated_date, obligated_amount, disb_carry_prior, disb_carry_ytd, disb_current_prior, disb_current_month, paid_amount, amount }]
     * in print order. Grouped here by program, then office (rc_name), A–Z; the sub-totals and the grand total are added up from the rows.
     */
    public function model(array $p): array
    {
        $asOf = PrintService::text($p['as_of'] ?? '');
        $asOf = preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf) ? $asOf : date('Y-m-d');

        $zero  = array_fill_keys(array_keys(self::MONEY), 0.0);
        $rows  = [];
        $total = $zero;
        $tree  = [];   // program → region → rows, as the GAD FAR 3 groups them
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $no     = PrintService::text($r['allocation_number'] ?? '');
            $prog   = strtoupper(PrintService::text($r['program_code'] ?? ''));
            $region = PrintService::text($r['rc_name'] ?? '');
            $prog   = $prog !== '' ? $prog : 'NO PROGRAM';
            $region = $region !== '' ? $region : 'No office';
            $row = [
                'payee'       => PrintService::text($r['payee'] ?? ''),
                'project'     => PrintService::text($r['project_code'] ?? ''),
                'particulars' => PrintService::text($r['particulars'] ?? ''),
                'no'          => $no !== '' ? $no : PrintService::text($r['request_referrence_no'] ?? ''),
                'type'        => PrintService::text($r['allocation_type'] ?? ''),
                'date'        => PrintService::text($r['obligated_date'] ?? ''),
                'saro'        => PrintService::text($r['saro_no'] ?? ''),
            ];
            foreach (self::MONEY as $k => $src) {
                $row[$k]    = round(PrintService::amount($r[$src] ?? 0), 2);
                $total[$k] += $row[$k];
            }
            $rows[] = $row;
            $tree[$prog][$region][] = $row;
        }

        // programs and regions A–Z (keys cast to string: a numeric code would otherwise become an int key)
        $sum = static function (array $rs) use ($zero): array {
            $t = $zero;
            foreach ($rs as $r) {
                foreach ($t as $k => $_) {
                    $t[$k] += $r[$k];
                }
            }

            return array_map(static fn ($v) => round($v, 2), $t);
        };
        $groups = [];
        uksort($tree, static fn ($a, $b) => strcasecmp((string) $a, (string) $b));
        foreach ($tree as $prog => $regs) {
            uksort($regs, static fn ($a, $b) => strcasecmp((string) $a, (string) $b));
            $regions = [];
            foreach ($regs as $region => $rs) {
                $regions[] = ['region' => (string) $region, 'rows' => $rs, 'tot' => $sum($rs)];
            }
            $groups[] = ['program' => (string) $prog, 'regions' => $regions, 'tot' => $sum(array_merge(...array_column($regions, 'rows')))];
        }

        // the period labels of the Disbursement block (the same the page's Excel uses): "As of 12/31/2025" · JAN-MAR | JAN-FEB · MAR
        $year = (int) substr($asOf, 0, 4);
        $mon  = (int) substr($asOf, 5, 2);

        return [
            'as_of'        => $asOf,
            'as_of_label'  => PrintService::longDate($asOf),
            'fy'           => (string) $year,
            'periods'      => [
                'prior'    => 'As of 12/31/' . ($year - 1),
                'co_ytd'   => $mon === 1 ? 'JAN' : 'JAN-' . self::MONTHS[$mon - 1],
                'cu_prior' => $mon === 1 ? '—' : ($mon === 2 ? 'JAN' : 'JAN-' . self::MONTHS[$mon - 2]),
                'cu_month' => self::MONTHS[$mon - 1],
            ],
            'rows'         => $rows,
            'groups'       => $groups,
            'total'        => array_map(static fn ($v) => round($v, 2), $total),
            'count'        => count($rows),
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-3_' . $asOf,   // the name the page's Excel export uses too
        ];
    }

    /** A4 landscape, 0.4in margins, Arial 6.5pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (float $v) => abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));
        $sub = static fn (string $t) => $t !== '' ? '<div class="sb">' . $e($t) . '</div>' : '';
        $cols = 12;

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them (5 text columns, then the 7 money columns).
        $w = [12, 14, 8, 7, 8, 7.3, 7.3, 7.3, 7.3, 7.3, 7.3, 7.3];
        $widths = '<tr class="w">' . implode('', array_map(static fn ($x) => '<td style="width:' . $x . '%;"></td>', $w)) . '</tr>';

        $money = static function (array $t) use ($num): string {
            $out = '';
            foreach (array_keys(self::MONEY) as $k) {
                $out .= '<td class="am">' . $num((float) $t[$k]) . '</td>';
            }

            return $out;
        };
        // A banner / total row: the label over the first 5 columns, then the 7 money columns.
        $sumRow = fn (string $cls, string $label, array $t) => '<tr class="' . $cls . '"><td colspan="5">' . $e($label) . '</td>' . $money($t) . '</tr>';

        // Program banner (with its total) → Region banner → its rows → Region total, as in the GAD FAR 3.
        $body = '';
        foreach ($m['groups'] as $p) {
            $body .= $sumRow('prog', $p['program'], $p['tot']);
            foreach ($p['regions'] as $g) {
                $body .= '<tr class="reg"><td colspan="' . $cols . '">' . $e($g['region']) . '</td></tr>';
                foreach ($g['rows'] as $r) {
                    $body .= '<tr><td>' . $e($r['payee'] !== '' ? $r['payee'] : '—') . $sub($r['project']) . '</td>'
                        . '<td>' . $e($r['particulars'] !== '' ? $r['particulars'] : '—') . '</td>'
                        . '<td>' . $e($r['no'] !== '' ? $r['no'] : '—') . $sub($r['type']) . '</td>'
                        . '<td class="ct">' . $e($r['date']) . '</td>'
                        . '<td>' . $e($r['saro'] !== '' ? $r['saro'] : '—') . '</td>'
                        . $money($r) . '</tr>';
                }
                $body .= $sumRow('sumr', 'Total ' . $g['region'], $g['tot']);
            }
        }
        if (!$m['rows']) {
            $body = '<tr><td colspan="' . $cols . '" class="none">No data available.</td></tr>';
        } else {
            $body .= $sumRow('total', 'GRAND TOTAL (' . $m['count'] . ')', $m['total']);
        }

        // Three heading rows, as the template: the first six columns, Total and Accounts Payable span all three; DISBURSEMENT → CARRY-OVER / CURRENT → the four periods.
        $pr = $m['periods'];
        $head = '<thead>' . $widths
            . '<tr><th rowspan="3" class="pl">Project Site / Payee / Contractor</th><th rowspan="3" class="pl">Particulars</th><th rowspan="3">RFA #</th><th rowspan="3">Date</th>'
            . '<th rowspan="3">SARO</th><th rowspan="3">RFA Amount</th><th colspan="4">D I S B U R S E M E N T</th><th rowspan="3">Total</th><th rowspan="3">Accounts Payable</th></tr>'
            . '<tr><th colspan="2">CARRY - OVER</th><th colspan="2">C U R R E N T</th></tr>'
            . '<tr><th>' . $e($pr['prior']) . '</th><th>' . $e($pr['co_ytd']) . '</th><th>' . $e($pr['cu_prior']) . '</th><th>' . $e($pr['cu_month']) . '</th></tr>'
            . '</thead>';

        $title = '<div class="ttl"><div class="formno">FAR No. 3</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">AGING OF DUE AND DEMANDABLE OBLIGATIONS</div>'
            . '<div class="sub">As of the ' . $e(strtoupper($m['as_of_label'])) . '</div>'
            . '<div class="sub">Form: FAR 3 &nbsp;|&nbsp; FY ' . $e($m['fy']) . '</div></div>'
            . '<div class="meta">Department: —<br>Agency: NATIONAL HOUSING AUTHORITY<br>'
            . 'Operating Unit: NO OBLIGATIONS/DEOBLIGATIONS as of ' . $e(strtoupper($m['as_of_label'])) . '<br>'
            . 'Organization Code (UACS): —<br>Funding Source Code (as clustered): —</div>';

        $pageCss = $media === 'print'
            ? '@page{size:A4 landscape;margin:29pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:784pt;min-height:535pt;margin:0 auto;padding:29pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:6.5pt;color:#000;}'
            . '.ttl{position:relative;text-align:center;margin-bottom:6pt;padding:0 80pt;}'
            . '.ttl .formno{position:absolute;right:0;top:0;border:.75pt solid #4A148C;color:#000;font-weight:bold;font-size:8pt;padding:2pt 6pt;}'
            . '.ttl .org{font-size:10pt;font-weight:bold;color:#000;}'
            . '.ttl .name{font-size:11pt;font-weight:bold;color:#000;margin-top:2pt;}'
            . '.ttl .sub{font-size:7.5pt;font-style:italic;color:#000;margin-top:3pt;}'
            . '.meta{font-size:7.5pt;color:#000;margin:0 0 6pt;line-height:1.35;}'
            . 'table.far{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.far th,table.far td{border:.5pt solid #BFC7DB;padding:2.5pt 3pt;vertical-align:top;}'
            . 'table.far th{color:#000;font-weight:bold;text-align:center;vertical-align:middle;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.ct{text-align:center;white-space:nowrap;}'
            . '.sb{font-size:5.5pt;color:#000;}'
            . 'tr.prog td{color:#000;font-weight:bold;text-transform:uppercase;}'
            . 'tr.reg td{color:#000;font-weight:bold;}'
            . 'tr.sumr td{font-weight:bold;}'
            . 'tr.total td{color:#000;font-weight:bold;border-color:#BFC7DB;font-size:7pt;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . PrintService::bodyClose($media, '');
    }
}
