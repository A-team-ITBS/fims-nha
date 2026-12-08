<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 3 print form — DBM Aging of Due and Demandable Obligations, as the FAR 3 Reports page shows it
 * (app/pages/far3-reports-page.php): the title block (NATIONAL HOUSING AUTHORITY / AGING OF DUE AND DEMANDABLE OBLIGATIONS /
 * "FAR No. 3 | Unpaid as of <date>" / Agency), then the unpaid RFAs / LAAs grouped as the GAD FAR 3 is — a program banner (with its total), an
 * office banner, one row per RFA / LAA (Payee, RFA / LAA No. with type · project beneath, PO / DV, Obligated on, Due since, Days, Age coloured
 * 0–30 green / 31–90 amber / 91–365 orange / over a year red, RFA / LAA amount, Paid, Unpaid), the office total — and a purple GRAND TOTAL.
 * Colours follow the GAD FAR export, as FarPrintService (FAR 1) does.
 *
 * Data: the rows the page already loaded (GET /far_report/far3 → FarReportService::fetchFar3), sent as the payload, so the PDF is exactly
 * what the page (and its Excel export) shows. A zero prints "-", a negative in brackets. No letterhead, no signature block. PDF / HTML only.
 * Printed through PrintService::print('FAR3', …) — A4 landscape.
 */
class Far3PrintService
{
    private const AGE = [
        '0_30'     => '0 – 30 days',
        '31_90'    => '31 – 90 days',
        '91_365'   => '91 – 365 days',
        'over_365' => 'Over 1 year',
    ];
    private const DV_STATUS = ['RELEASED' => 'released', 'IN PROCESS' => 'in process', 'CANCELLED' => 'cancelled'];

    /**
     * Model. Payload: as_of (YYYY-MM-DD; default today), rows [{ allocation_number | request_referrence_no, allocation_type, project_code, payee,
     * program_code, rc_name, po_number, dv_no, dv_status, obligated_date, due_date, days_outstanding, age_bucket, obligated_amount, paid_amount, amount }]
     * in print order. Grouped here by program, then office (rc_name), A–Z; the sub-totals and the grand total are added up from the rows.
     */
    public function model(array $p): array
    {
        $asOf = PrintService::text($p['as_of'] ?? '');
        $asOf = preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf) ? $asOf : date('Y-m-d');

        $rows  = [];
        $total = ['ob' => 0.0, 'pd' => 0.0, 'up' => 0.0];
        $tree  = [];   // program → region → rows, as the GAD FAR 3 groups them
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            if (!is_array($r)) {
                continue;
            }
            $no     = PrintService::text($r['allocation_number'] ?? '');
            $dvNo   = PrintService::text($r['dv_no'] ?? '');
            $status = strtoupper(PrintService::text($r['dv_status'] ?? ''));
            $bucket = PrintService::text($r['age_bucket'] ?? '');
            $amount = round(PrintService::amount($r['amount'] ?? 0), 2);
            $oblig  = round(PrintService::amount($r['obligated_amount'] ?? 0), 2);
            $paid   = round(PrintService::amount($r['paid_amount'] ?? 0), 2);
            $prog   = strtoupper(PrintService::text($r['program_code'] ?? ''));
            $region = PrintService::text($r['rc_name'] ?? '');
            $prog   = $prog !== '' ? $prog : 'NO PROGRAM';
            $region = $region !== '' ? $region : 'No office';
            $row = [
                'no'        => $no !== '' ? $no : PrintService::text($r['request_referrence_no'] ?? ''),
                'type'      => PrintService::text($r['allocation_type'] ?? ''),
                'project'   => PrintService::text($r['project_code'] ?? ''),
                'payee'     => PrintService::text($r['payee'] ?? ''),
                'po'        => PrintService::text($r['po_number'] ?? ''),
                'dv'        => $dvNo !== '' ? 'DV ' . $dvNo . ' (' . (self::DV_STATUS[$status] ?? strtolower($status)) . ')' : 'No DV yet',
                'obligated' => PrintService::text($r['obligated_date'] ?? ''),
                'due'       => PrintService::text($r['due_date'] ?? ''),
                'days'      => (int) ($r['days_outstanding'] ?? 0),
                'bucket'    => isset(self::AGE[$bucket]) ? $bucket : '',
                'age'       => self::AGE[$bucket] ?? '',
                'oblig'     => $oblig,
                'paid'      => $paid,
                'amount'    => $amount,
            ];
            $rows[] = $row;
            $tree[$prog][$region][] = $row;
            $total['ob'] += $oblig;
            $total['pd'] += $paid;
            $total['up'] += $amount;
        }

        // programs and regions A–Z (keys cast to string: a numeric code would otherwise become an int key)
        $sum    = static fn (array $rs) => [
            'ob' => round(array_sum(array_column($rs, 'oblig')), 2),
            'pd' => round(array_sum(array_column($rs, 'paid')), 2),
            'up' => round(array_sum(array_column($rs, 'amount')), 2),
        ];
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

        return [
            'as_of'        => $asOf,
            'as_of_label'  => PrintService::longDate($asOf),
            'rows'         => $rows,
            'groups'       => $groups,
            'total'        => ['ob' => round($total['ob'], 2), 'pd' => round($total['pd'], 2), 'up' => round($total['up'], 2)],
            'count'        => count($rows),
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-3_' . $asOf,   // the name the page's Excel export uses too
        ];
    }

    /** A4 landscape, 0.4in margins, Arial 7.5pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (float $v) => abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));
        $sub = static fn (string $t) => $t !== '' ? '<div class="sb">' . $e($t) . '</div>' : '';

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them.
        $w = [17.5, 15, 15, 7.5, 7.5, 4.5, 8.5, 8.5, 8, 8];
        $widths = '<tr class="w">' . implode('', array_map(static fn ($x) => '<td style="width:' . $x . '%;"></td>', $w)) . '</tr>';

        // A banner / total row: the label over the first 7 columns, then the three money columns.
        $sumRow = fn (string $cls, string $label, array $t) => '<tr class="' . $cls . '"><td colspan="7">' . $e($label) . '</td>'
            . '<td class="am">' . $num($t['ob']) . '</td><td class="am">' . $num($t['pd']) . '</td><td class="am">' . $num($t['up']) . '</td></tr>';

        // Program banner (with its total) → Region banner → its rows → Region total, as in the GAD FAR 3.
        $body = '';
        foreach ($m['groups'] as $p) {
            $body .= $sumRow('prog', $p['program'], $p['tot']);
            foreach ($p['regions'] as $g) {
                $body .= '<tr class="reg"><td colspan="10">' . $e($g['region']) . '</td></tr>';
                foreach ($g['rows'] as $r) {
                    $kind  = $r['bucket'] !== '' ? 'a' . array_search($r['bucket'], array_keys(self::AGE), true) : '';
                    $body .= '<tr><td>' . $e($r['payee'] !== '' ? $r['payee'] : '—') . '</td>'
                        . '<td>' . $e($r['no'] !== '' ? $r['no'] : '—') . $sub($r['type'] . ($r['project'] !== '' ? ' · ' . $r['project'] : '')) . '</td>'
                        . '<td>' . $e($r['po'] !== '' ? $r['po'] : '—') . $sub($r['dv']) . '</td>'
                        . '<td class="ct">' . $e($r['obligated']) . '</td><td class="ct">' . $e($r['due']) . '</td>'
                        . '<td class="am">' . $e($r['days']) . '</td>'
                        . '<td class="ct age ' . $kind . '">' . $e($r['age']) . '</td>'
                        . '<td class="am">' . $num($r['oblig']) . '</td><td class="am">' . $num($r['paid']) . '</td><td class="am">' . $num($r['amount']) . '</td></tr>';
                }
                $body .= $sumRow('sumr', 'Total ' . $g['region'], $g['tot']);
            }
        }
        if (!$m['rows']) {
            $body = '<tr><td colspan="10" class="none">No unpaid obligations on this date.</td></tr>';
        } else {
            $body .= $sumRow('total', 'GRAND TOTAL (' . $m['count'] . ')', $m['total']);
        }

        $head = '<thead>' . $widths . '<tr><th class="pl">Payee / Contractor</th><th class="pl">RFA / LAA No.</th><th class="pl">PO / DV</th>'
            . '<th>Obligated on</th><th>Due since</th><th>Days</th><th>Age</th><th>RFA / LAA amount</th><th>Paid</th><th>Unpaid</th></tr></thead>';

        $title = '<div class="ttl"><div class="formno">FAR No. 3</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">AGING OF DUE AND DEMANDABLE OBLIGATIONS</div>'
            . '<div class="sub">FAR No. 3 &nbsp;|&nbsp; Unpaid as of ' . $e($m['as_of_label']) . '</div></div>'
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
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}td.ct{text-align:center;white-space:nowrap;}'
            . '.sb{font-size:6.5pt;color:#6B7280;}'
            . 'td.age{font-weight:bold;}td.a0{background:#E8F5E9;color:#2E7D32;}td.a1{background:#FFF8E1;color:#F57F17;}'
            . 'td.a2{background:#FFF3E0;color:#E65100;}td.a3{background:#FFEBEE;color:#C62828;}'
            . 'tr.prog td{background:#EDE7F6;color:#4A148C;font-weight:bold;text-transform:uppercase;}'
            . 'tr.reg td{background:#F3E5F5;color:#4527A0;font-weight:bold;}'
            . 'tr.sumr td{background:#F8FAFC;font-weight:bold;}'
            . 'tr.total td{background:#4A148C;color:#fff;font-weight:bold;border-color:#4A148C;font-size:8pt;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . PrintService::bodyClose($media, '');
    }
}
