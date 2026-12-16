<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 5 print form — DBM Quarterly Report of Revenues and Other Receipts in the NHA layout (the "FAR No. 5" sheet), as the FAR 5 Reports page shows it
 * (app/pages/far5-reports-page.php): the title block (QUARTERLY REPORT OF REVENUES AND OTHER RECEIPTS · "As of the Year Ending <date>" · "(In Million Pesos)" ·
 * Department / Agency, "FAR No. 5" top right), a three-row heading (Classification / Sources of Revenue and Other Receipts · Revenue Target (Annual) · Actual Revenue and
 * Other Receipts Collections: 1st–4th Quarter, Total · Cumulative Remittance / Deposits to Date: Remittance to BTr, Deposited with AGDB, Total · Variance: Amount, % ·
 * Remarks, with the column numbers under it), A. General Fund → Non-Tax → General Income from Operations (Business Income · Service Income · Income from Grants and
 * Donations), Other Income, Other Receipts, the TOTAL, and the three signature blocks (Certified Correct / Recommending Approval / Approved By — signed by hand).
 *
 * Data: what the page already loaded (GET /far_report/far5 → FarReportService::fetchFar5: lines, summary) plus the revenue targets typed on the page, sent as the
 * payload, so the PDF is exactly what the page (and its Excel export) shows. Total = the four quarters, Variance = Total - Target, % = Variance / Target (blank without a
 * target). A zero prints "-", a negative in brackets. PDF / HTML only. Printed through PrintService::print('FAR5', …) — A4 landscape.
 */
class Far5PrintService
{
    /** The form's rows: t = type (sec / sub / grp: a heading · leaf / top: a figure row · total), i = indent level. */
    private const LAYOUT = [
        ['t' => 'sec', 'label' => 'A. General Fund', 'i' => 0],
        ['t' => 'sub', 'label' => '- Non-Tax', 'i' => 0],
        ['t' => 'grp', 'label' => 'General Income from Operations', 'i' => 1],
        ['t' => 'leaf', 'key' => 'business', 'label' => 'Business Income', 'i' => 2],
        ['t' => 'leaf', 'key' => 'service', 'label' => 'Service Income', 'i' => 2],
        ['t' => 'leaf', 'key' => 'grants', 'label' => 'Income from Grants and Donations', 'i' => 2],
        ['t' => 'leaf', 'key' => 'other_income', 'label' => 'Other Income', 'i' => 1],
        ['t' => 'leaf', 'key' => 'other_receipts', 'label' => 'Other Receipts', 'i' => 1],
    ];

    /**
     * Model. Payload: fiscal_year, quarter (1-4), unit ('million' default | 'peso'), rows [{ key, target, q: [q1, q2, q3, q4] }] (pesos), deposits { btr, agdb } (pesos).
     * Each figure row of the model carries v = [target, q1, q2, q3, q4, total, btr, agdb, deposits total, variance, variance %] already in the chosen unit
     * (btr / agdb / deposits total only on the total row; variance % null without a target).
     */
    public function model(array $p): array
    {
        $fy = (int) PrintService::text($p['fiscal_year'] ?? '');
        $fy = $fy >= 1900 && $fy <= 2200 ? $fy : (int) date('Y');
        $q  = min(4, max(1, (int) ($p['quarter'] ?? 4)));
        $unit  = ($p['unit'] ?? 'million') === 'peso' ? 'peso' : 'million';
        $scale = $unit === 'million' ? 1000000.0 : 1.0;
        $qEnd  = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $fy, $q * 3)));

        $in = [];
        foreach (is_array($p['rows'] ?? null) ? $p['rows'] : [] as $r) {
            if (is_array($r) && isset($r['key'])) {
                $qs = is_array($r['q'] ?? null) ? array_values($r['q']) : [];
                $in[(string) $r['key']] = [
                    'target' => PrintService::amount($r['target'] ?? 0),
                    'q'      => array_map(static fn ($i) => PrintService::amount($qs[$i] ?? 0), [0, 1, 2, 3]),
                ];
            }
        }
        $dep = is_array($p['deposits'] ?? null) ? $p['deposits'] : [];

        // figures (pesos) → the row's values in the unit
        $vals = static function (float $target, array $qs, float $btr, float $agdb, bool $withDeposits) use ($scale): array {
            $total = array_sum($qs);
            $var   = $total - $target;

            return [
                $target / $scale, $qs[0] / $scale, $qs[1] / $scale, $qs[2] / $scale, $qs[3] / $scale, $total / $scale,
                $withDeposits ? $btr / $scale : null, $withDeposits ? $agdb / $scale : null, $withDeposits ? ($btr + $agdb) / $scale : null,
                $var / $scale, abs($target) > 0.004 ? $var / $target : null,
            ];
        };

        $rows = [];
        $sumT = 0.0;
        $sumQ = [0.0, 0.0, 0.0, 0.0];
        foreach (self::LAYOUT as $d) {
            $row = ['t' => $d['t'], 'label' => $d['label'], 'i' => $d['i'], 'v' => null];
            if (isset($d['key'])) {
                $f = $in[$d['key']] ?? ['target' => 0.0, 'q' => [0.0, 0.0, 0.0, 0.0]];
                $row['v'] = $vals($f['target'], $f['q'], 0.0, 0.0, false);
                $sumT += $f['target'];
                foreach ($f['q'] as $i => $v) {
                    $sumQ[$i] += $v;
                }
            }
            $rows[] = $row;
        }
        $rows[] = ['t' => 'total', 'label' => 'TOTAL', 'i' => 2,
            'v' => $vals($sumT, $sumQ, PrintService::amount($dep['btr'] ?? 0), PrintService::amount($dep['agdb'] ?? 0), true)];

        return [
            'fiscal_year'  => $fy,
            'quarter'      => $q,
            'quarter_label' => 'Q' . $q . ' (' . ['Jan – Mar', 'Apr – Jun', 'Jul – Sep', 'Oct – Dec'][$q - 1] . ')',
            'unit'         => $unit,
            'unit_label'   => $unit === 'million' ? '(In Million Pesos)' : '(In Pesos)',
            'as_of_label'  => PrintService::longDate($qEnd),
            'rows'         => $rows,
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-5_' . $fy . '-Q' . $q,   // the name the page's Excel export uses too
        ];
    }

    /** A4 landscape, 0.4in margins, Arial 6.5pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (?float $v) => $v === null || abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));
        $pct = static fn (?float $v) => $v === null || abs($v) < 0.00005 ? '-' : ($v < 0 ? '(' . number_format(abs($v) * 100, 2) . '%)' : number_format($v * 100, 2) . '%');

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them (13 columns).
        $w = [18, 7, 6.5, 6.5, 6.5, 6.5, 7, 6.5, 6.5, 6.5, 7, 5.5, 10];
        $widths = '<tr class="w">' . implode('', array_map(static fn ($x) => '<td style="width:' . $x . '%;"></td>', $w)) . '</tr>';

        $body = '';
        foreach ($m['rows'] as $r) {
            $pad = '<td class="lb i' . $r['i'] . '">' . $e($r['label']) . '</td>';
            if ($r['v'] === null) {
                $body .= '<tr class="' . $r['t'] . '">' . $pad . str_repeat('<td></td>', 12) . '</tr>';
                continue;
            }
            $v = $r['v'];
            $body .= '<tr class="' . $r['t'] . '">' . $pad;
            foreach ([0, 1, 2, 3, 4, 5, 6, 7, 8, 9] as $k) {
                $body .= '<td class="am">' . $num($v[$k]) . '</td>';
            }
            $body .= '<td class="am">' . $pct($v[10]) . '</td><td></td></tr>';
        }

        $nums = '<tr class="nn"><td>1</td><td>3</td><td>4</td><td>5</td><td>6</td><td>7</td><td>8=(4+5+6+7)</td><td>9</td><td>10</td><td>11=(9+10)</td><td>12=(8-3)</td><td>13=(12/3)</td><td>14</td></tr>';
        $head = '<thead>' . $widths
            . '<tr><th rowspan="2" class="pl">CLASSIFICATION / SOURCES OF REVENUE AND OTHER RECEIPTS</th><th rowspan="2">REVENUE TARGET (Annual)</th>'
            . '<th colspan="5">ACTUAL REVENUE AND OTHER RECEIPTS COLLECTIONS</th><th colspan="3">CUMULATIVE REMITTANCE / DEPOSITS TO DATE</th><th colspan="2">VARIANCE</th><th rowspan="2">Remarks</th></tr>'
            . '<tr><th>1st Quarter</th><th>2nd Quarter</th><th>3rd Quarter</th><th>4th Quarter</th><th>TOTAL</th><th>Remittance to BTr</th><th>Deposited with AGDB</th><th>Total</th><th>Amount</th><th>%</th></tr>'
            . $nums . '</thead>';

        $title = '<div class="ttl"><div class="formno">FAR No. 5</div>'
            . '<div class="name">QUARTERLY REPORT OF REVENUES AND OTHER RECEIPTS</div>'
            . '<div class="sub">As of the Year Ending ' . $e($m['as_of_label']) . '</div>'
            . '<div class="sub">' . $e($m['unit_label']) . ' &nbsp;|&nbsp; Fiscal Year ' . $e($m['fiscal_year']) . ' &nbsp;|&nbsp; ' . $e($m['quarter_label']) . '</div></div>'
            . '<div class="meta">DEPARTMENT :<br>AGENCY : NATIONAL HOUSING AUTHORITY</div>';

        $sig = '<table class="sig"><tr>';
        foreach ([['CERTIFIED CORRECT:', 'Department Manager, Accounting Department'], ['RECOMMENDING APPROVAL:', 'Group Manager, Financial Services Group'], ['APPROVED BY:', 'General Manager']] as [$role, $t]) {
            $sig .= '<td><b>' . $e($role) . '</b><div class="ln"></div>' . $e($t) . '</td>';
        }
        $sig .= '</tr></table>';

        $pageCss = $media === 'print'
            ? '@page{size:A4 landscape;margin:29pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:784pt;min-height:535pt;margin:0 auto;padding:29pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:6.5pt;color:#000;}'
            . '.ttl{position:relative;text-align:center;margin-bottom:6pt;padding:0 80pt;}'
            . '.ttl .formno{position:absolute;right:0;top:0;border:.75pt solid #4A148C;color:#000;font-weight:bold;font-size:8pt;padding:2pt 6pt;}'
            . '.ttl .name{font-size:11pt;font-weight:bold;color:#000;}'
            . '.ttl .sub{font-size:7.5pt;font-style:italic;color:#000;margin-top:3pt;}'
            . '.meta{font-size:7.5pt;color:#000;margin:0 0 6pt;line-height:1.35;}'
            . 'table.far{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.far th,table.far td{border:.5pt solid #BFC7DB;padding:2.5pt 3pt;vertical-align:top;}'
            . 'table.far th{color:#000;font-weight:bold;text-align:center;vertical-align:middle;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'table.far tr.nn td{text-align:center;font-size:5.5pt;font-style:italic;}'
            . 'td.am{text-align:right;white-space:nowrap;}'
            . 'td.lb.i1{padding-left:10pt;}td.lb.i2{padding-left:20pt;}'
            . 'tr.sec td,tr.sub td,tr.grp td,tr.total td{font-weight:bold;}'
            . 'tr.total td{font-size:7pt;}'
            . 'table.sig{width:100%;margin-top:22pt;border-collapse:collapse;page-break-inside:avoid;}'
            . 'table.sig td{width:33%;vertical-align:top;padding:0 16pt 0 0;font-size:7.5pt;border:0;}table.sig .ln{border-bottom:.5pt solid #333;height:26pt;margin:0 0 3pt;}'
            . '.note{font-size:6.5pt;margin-top:10pt;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . $sig . '<div class="note">Note: From the Collection Reports and Official Receipts</div>'
            . PrintService::bodyClose($media, '');
    }
}
