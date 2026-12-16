<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * FAR No. 1-A print form — DBM Summary of Appropriations, Allotments, Obligations, Disbursements and Balances by Object of
 * Expenditures, as the FAR 1-A Reports page shows it (app/pages/far1a-reports-page.php): the title block (NATIONAL HOUSING AUTHORITY /
 * title / "FAR No. 1-A | Fiscal Year …"), a heading (Account · Appropriation · Allotment · Obligation · Disbursement · Not yet released /
 * obligated / paid), one purple band per object class (PS / MOOE / CO / Others) with its accounts and a Subtotal under it, and a
 * GRAND TOTAL row. Colours follow the GAD FAR export, as FarPrintService (FAR 1) does.
 *
 * Data: the object classes the page already loaded (GET /far_report/far1a → FarReportService::fetchFar1a), sent as the payload, so the
 * PDF is exactly what the page (and its Excel export) shows. A zero prints "-", a negative in brackets. No letterhead, no signature
 * block. PDF / HTML only. Printed through PrintService::print('FAR1A', …) — A4 landscape.
 */
class Far1aPrintService
{
    private const NUM_COLS = ['appropriation', 'allotment', 'obligation', 'disbursement',
        'unreleased_appropriation', 'unobligated_allotment', 'unpaid_obligation'];
    private const CLASS_NAMES = [
        'PS'     => 'Personnel Services (PS)',
        'MOOE'   => 'Maintenance and Other Operating Expenses (MOOE)',
        'CO'     => 'Capital Outlay (CO)',
        'Others' => 'Others',
    ];

    /**
     * Model. Payload: fiscal_year (default this year), quarter (1-4, default 4 — the report runs to the end of it), groups [{ object_class, accounts [{ account_code, account_title, <the 7 amount columns> }] }]
     * in print order (the `data` of GET /far_report/far1a). Subtotals and the grand total are added up here from the accounts.
     */
    public function model(array $p): array
    {
        $fy = PrintService::text($p['fiscal_year'] ?? '');
        $fy = preg_match('/^\d{4}$/', $fy) ? $fy : date('Y');
        $q  = min(4, max(1, (int) ($p['quarter'] ?? 4)));

        $groups = [];
        $grand  = array_fill_keys(self::NUM_COLS, 0.0);
        foreach (is_array($p['groups'] ?? null) ? $p['groups'] : [] as $g) {
            if (!is_array($g)) {
                continue;
            }
            $class    = PrintService::text($g['object_class'] ?? '');
            $accounts = [];
            $sub      = array_fill_keys(self::NUM_COLS, 0.0);
            foreach (is_array($g['accounts'] ?? null) ? $g['accounts'] : [] as $a) {
                if (!is_array($a)) {
                    continue;
                }
                $row = ['code' => PrintService::text($a['account_code'] ?? ''), 'title' => PrintService::text($a['account_title'] ?? '')];
                foreach (self::NUM_COLS as $c) {
                    $row[$c]  = round(PrintService::amount($a[$c] ?? 0), 2);
                    $sub[$c]   += $row[$c];
                    $grand[$c] += $row[$c];
                }
                $accounts[] = $row;
            }
            $groups[] = [
                'class'    => $class,
                'name'     => self::CLASS_NAMES[$class] ?? $class,
                'accounts' => $accounts,
                'subtotal' => array_map(static fn ($v) => round($v, 2), $sub),
            ];
        }

        return [
            'fiscal_year'  => $fy,
            'quarter'      => $q,
            'quarter_label' => 'Q' . $q . ' (' . ['Jan – Mar', 'Apr – Jun', 'Jul – Sep', 'Oct – Dec'][$q - 1] . ')',
            'groups'       => $groups,
            'totals'       => array_map(static fn ($v) => round($v, 2), $grand),
            'orientation'  => 'landscape',
            'header_parts' => [],
            'footer_text'  => '',
            'file_base'    => 'FAR-1A_' . $fy . '-Q' . $q,   // the name the page's Excel export uses too
        ];
    }

    /** A4 landscape, 0.4in margins, Arial 7.5pt. $media 'screen' (the preview sheet) or 'print' (the page Dompdf renders). */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $num = static fn (float $v) => abs($v) < 0.005 ? '-' : ($v < 0 ? '(' . PrintService::money(abs($v)) . ')' : PrintService::money($v));

        // Column widths: Dompdf ignores <colgroup>, so the first row of the heading carries them (account 31%, the 7 amounts 9.86% each).
        $widths = '<tr class="w"><td style="width:31%;"></td>' . str_repeat('<td style="width:9.86%;"></td>', 7) . '</tr>';

        $amounts = static function (array $r) use ($num): string {
            $out = '';
            foreach (self::NUM_COLS as $c) {
                $out .= '<td class="am">' . $num((float) $r[$c]) . '</td>';
            }

            return $out;
        };

        $body = '';
        foreach ($m['groups'] as $g) {
            $body .= '<tr class="prog"><td colspan="8">' . $e($g['name']) . '</td></tr>';
            foreach ($g['accounts'] as $a) {
                $body .= '<tr><td class="acct"><span class="code">' . $e($a['code'] !== '' ? $a['code'] : '—') . '</span> ' . $e($a['title']) . '</td>' . $amounts($a) . '</tr>';
            }
            $body .= '<tr class="sub"><td class="acct">Subtotal ' . $e($g['class']) . '</td>' . $amounts($g['subtotal']) . '</tr>';
        }
        if (!$m['groups']) {
            $body = '<tr><td colspan="8" class="none">No data for the selected period.</td></tr>';
        }
        $body .= '<tr class="total"><td>GRAND TOTAL</td>' . $amounts($m['totals']) . '</tr>';

        $head = '<thead>' . $widths . '<tr><th class="g0 pl">Account</th><th class="g0">Appropriation</th><th class="g0">Allotment</th>'
            . '<th class="g1">Obligation</th><th class="g2">Disbursement</th>'
            . '<th class="g3">Not yet released</th><th class="g3">Not yet obligated</th><th class="g3">Not yet paid</th></tr></thead>';

        $title = '<div class="ttl"><div class="formno">FAR No. 1-A</div>'
            . '<div class="org">NATIONAL HOUSING AUTHORITY</div>'
            . '<div class="name">SUMMARY OF APPROPRIATIONS, ALLOTMENTS, OBLIGATIONS, DISBURSEMENTS AND BALANCES BY OBJECT OF EXPENDITURES</div>'
            . '<div class="sub">FAR No. 1-A &nbsp;|&nbsp; Fiscal Year ' . $e($m['fiscal_year']) . ' &nbsp;|&nbsp; ' . $e($m['quarter_label']) . '</div></div>';

        $pageCss = $media === 'print'
            ? '@page{size:A4 landscape;margin:29pt;}body{margin:0;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:784pt;min-height:535pt;margin:0 auto;padding:29pt;box-sizing:content-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($m['file_base']) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:7.5pt;color:#000;}'
            . '.ttl{position:relative;text-align:center;margin-bottom:8pt;padding:0 80pt;}'
            . '.ttl .formno{position:absolute;right:0;top:0;border:.75pt solid #4A148C;color:#000;font-weight:bold;font-size:8pt;padding:2pt 6pt;}'
            . '.ttl .org{font-size:10pt;font-weight:bold;color:#000;}'
            . '.ttl .name{font-size:11pt;font-weight:bold;color:#000;margin-top:2pt;}'
            . '.ttl .sub{font-size:7.5pt;font-style:italic;color:#000;margin-top:3pt;}'
            . 'table.far{width:100%;border-collapse:collapse;table-layout:fixed;}'
            . 'table.far th,table.far td{border:.5pt solid #BFC7DB;padding:2.5pt 3pt;}'
            . 'table.far th{color:#000;font-weight:bold;text-align:center;vertical-align:middle;}'
            . 'table.far th.pl{text-align:left;}'
            . 'table.far th.g1{color:#000;}table.far th.g2{color:#000;}table.far th.g3{color:#000;}'
            . 'table.far tr{page-break-inside:avoid;}'
            . 'table.far tr.w td{height:0;padding:0 !important;border:0 !important;}'
            . 'td.am{text-align:right;white-space:nowrap;}'
            . 'td.acct{padding-left:10pt !important;}td.acct .code{color:#000;}'
            . 'tr.prog td{color:#000;font-weight:bold;font-size:8pt;}'
            . 'tr.sub td{font-weight:bold;}'
            . 'tr.total td{color:#000;font-weight:bold;border-color:#BFC7DB;}'
            . 'td.none{text-align:center;padding:24pt 0 !important;}'
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '', '')
            . $title
            . '<table class="far">' . $head . '<tbody>' . $body . '</tbody></table>'
            . PrintService::bodyClose($media, '');
    }
}
