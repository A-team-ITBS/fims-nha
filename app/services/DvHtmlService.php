<?php

namespace PHPMaker2024\FIMS\Service;

/**
 * The Disbursement Voucher's on-screen preview as real HTML — the way the RFA's preview is one — instead of the official
 * PDF in the browser's PDF viewer. A re-creation of General Form No. 1 (revised November 3, 1992), page by page:
 *
 *   front   the form's boxes and labels (one SVG, in points, scaling with the sheet) with the voucher's values over it
 *           (HTML text at the PDF fields' own positions); the Particulars + Computation, Box B's budget block and a redrawn
 *           accounting grid are DvPrintService's own overlay layouts (compOverlayHtml() / boxBOverlayHtml() /
 *           gridOverlayHtml()), so the preview places them exactly where the PDF does;
 *   annex   the attachment page, when something did not fit the form (DvPrintService::model()'s `annex`);
 *   back    the Instructions and the 14-section Checklist.
 *
 * The values are blue on the form (the RFA preview's `.fill`); a part print (FMD / Accounting) shows the form faded with only
 * that unit's own entries on a yellow highlight (the RFA's "Part II only"). Every length is a share of the sheet's width
 * (`cqw`, 1 pt = 100/612 of it), so the page keeps the form's proportions at any zoom: the page's `--z` (100 = fits the
 * frame's width) is what the shared preview's zoom bar sets. No scripts, no external files.
 *
 * It is a preview: the PDF (DvPrintService::pdf()) stays the official print, and the two can differ in small details.
 */
class DvHtmlService
{
    private const PAGE_W = 612.0;   // legal, in points
    private const PAGE_H = 1008.0;
    private const INK       = '#0035A9';
    private const HIGHLIGHT = '#fff3b0';
    private const FADED_INK = '#B4B4B4';
    private const ART_FADE  = 0.3;   // a part print's form: 30 % of its ink — light grey

    // The form's value fields (dv_form.pdf's AcroForm, points from the page's top-left): left, top, width, height, align, size.
    private const FIELDS = [
        'voucher_id'   => [421.2, 105.12, 158.4, 25.2, 'center', 13],
        'AGENCY'       => [97.2, 154.08, 483.12, 15.48, 'left', 11],
        'PAYEE'        => [23.04, 182.16, 460.8, 15.12, 'left', 10],
        'TIN'          => [488.88, 182.16, 92.16, 15.12, 'center', 8],
        'AMOUNT_WORDS' => [378.0, 682.92, 208.8, 27.0, 'center', 7],
        'AMOUNT_NET'   => [490.32, 670.32, 77.04, 12.6, 'left', 11],
        'AMOUNT_OBLIG' => [27.36, 712.08, 156.96, 12.24, 'left', 9],
        'SIGN_1' => [263.88, 439.92, 168.48, 12.24, 'center', 10], 'POS_1' => [263.88, 452.16, 168.48, 11.52, 'center', 10],
        'SIGN_7' => [155.88, 439.92, 168.48, 12.24, 'center', 10], 'POS_7' => [155.88, 452.16, 168.48, 11.52, 'center', 10],
        'SIGN_8' => [360.36, 439.92, 168.12, 12.24, 'center', 10], 'POS_8' => [360.36, 452.16, 168.12, 11.52, 'center', 10],
        'SIGN_2' => [23.76, 758.88, 163.44, 12.24, 'center', 10],  'POS_2' => [23.76, 771.12, 163.44, 12.24, 'center', 10],
        'SIGN_3' => [201.6, 758.88, 172.8, 12.24, 'center', 10],   'POS_3' => [201.6, 771.12, 172.8, 12.24, 'center', 10],
        'SIGN_6' => [115.2, 758.88, 169.2, 12.24, 'center', 10],   'POS_6' => [115.2, 771.12, 169.2, 12.24, 'center', 10],
        'SIGN_4' => [388.8, 746.64, 187.2, 12.24, 'left', 11],     'POS_4' => [388.8, 758.88, 187.2, 12.24, 'left', 11],
    ];
    // The Accounting Entries grid's 11 rows (top, height) and its six columns (left, width), all centred, 9 pt.
    private const ROW_TOPS    = [506.52, 520.2, 533.88, 547.92, 562.68, 577.08, 592.56, 606.6, 619.92, 632.88, 646.92];
    private const ROW_HEIGHTS = [11.16, 11.16, 11.52, 11.88, 11.52, 12.6, 11.52, 10.44, 10.08, 10.8, 10.44];
    private const ROW_COLUMNS = ['OBLG_%d' => [21.6, 118.08], 'OBLG_FPA_%d' => [142.6, 39.24], 'OBJ_CODE_%d' => [184.7, 94.32],
                                 'acct_code_%d' => [281.9, 93.96], 'acct_code_%d_debit' => [378.7, 106.2], 'acct_code_%d_credit' => [487.8, 93.96]];

    /**
     * The preview document for DvPrintService::model()'s $m: every page of the print as HTML, `<html style="--z:100">`.
     * Plain paper only — pre-printed stock has no form to show, the preview is of the plain form either way.
     */
    public function html(array $m, ?DvPrintService $dv = null): string
    {
        $dv ??= new DvPrintService();
        $part   = (string) ($m['part'] ?? '');
        $pages  = [$this->front($m, $dv, $part !== '')];
        if (!empty($m['annex'])) {
            $pages[] = $this->annex($m['annex']);
        }
        if (!empty($m['back_page'])) {
            $pages[] = $this->back();
        }

        return '<!doctype html><html lang="en" style="--z:100"><head><meta charset="utf-8"><title>Disbursement Voucher</title><style>'
            . $this->css($part !== '') . '</style></head><body>' . implode('', $pages) . '</body></html>';
    }

    // ── helpers ─────────────────────────────────────────────────────────────────────────────

    /** Points → a share of the sheet's width. */
    private static function cq(float $pt): string
    {
        $v = rtrim(rtrim(number_format($pt * 100 / self::PAGE_W, 4, '.', ''), '0'), '.');

        return ($v === '' || $v === '-0' ? '0' : $v) . 'cqw';
    }

    private static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    /** DvPrintService's overlay HTML (positions in pt) → cqw, each text cell's text in a `.t` span (the part print's highlight). */
    private function fragment(string $html): string
    {
        $html = (string) preg_replace_callback('/style="([^"]*)"/', static fn ($s) => 'style="' . preg_replace_callback(
            '/(-?\d+(?:\.\d+)?)pt/', static fn ($n) => self::cq((float) $n[1]), $s[1]) . '"', $html);

        return (string) preg_replace_callback('/(<div style="[^"]*">)((?:(?!<\/?div).)+)(<\/div>)/s',
            static fn ($x) => $x[1] . '<span class="t">' . $x[2] . '</span>' . $x[3], $html);
    }

    /**
     * One value at a field's rectangle: the text in a `.t` span (blue, or highlighted on a part print). The PDF's fields are
     * filled from the top — the first baseline lies 1.09 × the size less 2.4 pt below the field's top, 2 pt in from the left
     * edge of a left-aligned one — and the line is placed to put the browser's baseline at the same spot.
     */
    private function value(array $f, string $text, bool $wrap = false): string
    {
        [$l, $t, $w, $h, $align, $size] = $f;
        $top = $t + 0.1435 * $size - 2.4;   // a 1.2-high line puts the baseline 0.9465 × the size below its top

        return sprintf(
            '<div class="v%s" style="left:%s;top:%s;width:%s;height:%s;font-size:%s;text-align:%s;line-height:1.2;%s"><span class="t">%s</span></div>',
            $wrap ? ' w' : '', self::cq($l), self::cq($top), self::cq($w), self::cq($wrap ? $h : $size * 1.3), self::cq((float) $size), $align,
            $align === 'left' ? 'padding-left:' . self::cq(2.0) . ';' : '', self::e($text)
        );
    }

    // ── the front ───────────────────────────────────────────────────────────────────────────

    private function front(array $m, DvPrintService $dv, bool $part): string
    {
        $vals   = '';
        $fields = $m['fields'] ?? [];
        foreach (self::FIELDS as $name => $f) {
            $text = trim((string) ($fields[$name] ?? ''));
            if ($text !== '') {
                $vals .= $this->value($f, $text, $name === 'AMOUNT_WORDS');
            }
        }
        // the form's own Accounting Entries rows (a redrawn grid replaces them past ten lines)
        if (empty($m['grid'])) {
            foreach (self::ROW_TOPS as $i => $top) {
                foreach (self::ROW_COLUMNS as $pattern => [$left, $width]) {
                    $text = trim((string) ($fields[sprintf($pattern, $i + 1)] ?? ''));
                    if ($text !== '') {
                        $vals .= $this->value([$left, $top + 1.1, $width, self::ROW_HEIGHTS[$i], 'center', 9], $text);   // the rows' text sits 1.1 pt lower in the PDF
                    }
                }
            }
        }
        if (!empty($m['computation'])) {
            $vals .= $this->fragment($dv->compOverlayHtml($m['computation']));
        }
        if (!empty($m['boxb'])) {
            $vals .= $this->fragment($dv->boxBOverlayHtml($m['boxb']));
        }
        if (!empty($m['grid'])) {
            $vals .= $this->fragment($dv->gridOverlayHtml($m['grid'], $part ? self::FADED_INK : '#000', false));
        }

        return '<section class="sheet' . ($part ? ' part' : '') . '" aria-label="Disbursement Voucher, page 1">'
            . $this->artwork(!empty($m['grid'])) . '<div class="vals">' . $vals . '</div></section>';
    }

    /** The form itself — its boxes, rules and printed labels — as one SVG in points (the scan of General Form No. 1, re-drawn). */
    private function artwork(bool $redrawnGrid): string
    {
        $svg = '';
        $h = static function (float $y, float $x1, float $x2, float $w = 1.1) use (&$svg): void {
            $svg .= sprintf('<line x1="%.2f" y1="%.2f" x2="%.2f" y2="%.2f" stroke-width="%.2f"/>', $x1, $y, $x2, $y, $w);
        };
        $v = static function (float $x, float $y1, float $y2, float $w = 1.1) use (&$svg): void {
            $svg .= sprintf('<line x1="%.2f" y1="%.2f" x2="%.2f" y2="%.2f" stroke-width="%.2f"/>', $x, $y1, $x, $y2, $w);
        };
        // a printed label: its left edge, baseline and width (the text is fitted to it), size, and weight / letter-spaced
        $t = static function (string $text, float $x, float $base, float $w, float $size, string $how = '') use (&$svg): void {
            $svg .= sprintf('<text x="%.2f" y="%.2f" font-size="%.2f" textLength="%.2f" lengthAdjust="%s"%s>%s</text>',
                $x, $base, $size, $w, str_contains($how, 's') ? 'spacing' : 'spacingAndGlyphs', str_contains($how, 'b') ? ' font-weight="bold"' : '', self::e($text));
        };

        // outer box and the main section rules
        $v(19.5, 75.6, 961.9);
        $v(583.5, 75.6, 958.6);
        foreach ([[76.1, 19.5, 583.8], [149.0, 19.5, 583.8], [171.6, 19.5, 583.8], [199.6, 19.5, 583.8], [219.7, 19.5, 583.8], [408.3, 19.5, 583.8],
                  [473.7, 19.5, 583.8], [493.9, 19.5, 583.8], [505.2, 19.5, 583.8], [696.4, 19.5, 377.1], [797.0, 19.5, 583.8], [958.8, 19.5, 583.8]] as [$y, $x1, $x2]) {
            $h($y, $x1, $x2, 1.4);
        }
        $h(657.9, 19.5, 583.8, 0.9);   // the grid's double bottom line
        $h(659.9, 19.5, 583.8, 0.9);
        // header: the voucher-number arrow, the claimant / amount columns
        $v(280.8, 76.1, 149.0);
        $svg .= '<polygon points="286,95.4 398.6,95.4 398.6,79 431,110.8 398.6,142.8 398.6,127.2 286,127.2" fill="none" stroke-width="0.8"/>';
        $v(486.7, 172.3, 219.7);
        // Box A / Box B's letter cells
        $v(46.1, 408.3, 427.7);
        $h(427.7, 19.5, 46.1, 1.1);
        $v(46.1, 473.7, 493.9);
        // the accounting entries grid
        if (!$redrawnGrid) {
            foreach ([518.8, 532.4, 546.2, 560.7, 575.3, 590.2, 604.9, 618.1, 631.2, 645.2] as $y) {
                $h($y, 19.5, 583.5, 0.7);
            }
            foreach ([140.8, 183.1, 280.5, 377.1, 486.2] as $x) {
                $v($x, 493.9, 659.9, 0.9);
            }
        } else {
            foreach ([140.8, 183.1, 280.5, 377.1, 486.2] as $x) {
                $v($x, 493.9, 505.2, 0.9);   // only the column headers' cells; the redrawn grid rules the rest
            }
        }
        // below the grid: Journalized | Indexed, the Box B certification, Box C
        $v(183.1, 659.9, 696.4, 0.9);
        $v(377.1, 659.9, 958.8, 1.1);
        $v(389.5, 659.9, 679.0, 0.9);
        $h(679.0, 377.1, 389.5, 0.9);
        // the bottom band: Check / Official Receipt, Received From, COA
        $v(140.5, 797.0, 958.8, 1.1);
        $v(45.2, 815.6, 889.8, 0.9);
        $v(45.2, 907.9, 958.8, 0.9);
        foreach ([815.6, 838.7, 864.6, 889.8, 907.9, 930.4] as $y) {
            $h($y, 19.5, 140.5, 0.9);
        }
        // signature / amount lines
        $line = [[813.2, 219.1, 357.4], [862.0, 165.0, 355.0], [896.5, 170.2, 352.3], [718.6, 27.4, 183.6],
                 [681.2, 462.2, 572.0], [706.9, 389.0, 571.0], [739.1, 388.5, 571.0], [773.4, 390.5, 573.0],
                 [824.6, 472.6, 549.4], [861.8, 392.4, 575.3], [905.9, 392.6, 575.3]];
        foreach ($line as [$y, $x1, $x2]) {
            $h($y, $x1, $x2, 0.7);
        }

        // printed labels
        $t('IMPORTANT : PLEASE FOLLOW CAREFULLY INSTRUCTIONS AND CHECKLIST ON THE BACK HEREOF', 92.4, 71.0, 420, 8.6);
        $t('GENERAL FORM NO. 1', 22.6, 86.2, 86.6, 8.8);
        $t('REVISED NOVEMBER 3, 1992', 23.0, 98.4, 111.4, 8.8);
        $t('REPUBLIC OF THE PHILIPPINES', 92.9, 123.6, 117.4, 6.8);
        $t('DISBURSEMENT VOUCHER', 56.4, 143.0, 190.3, 15.5, 'b');
        $t('VOUCHER NO.', 293.0, 118.4, 114.5, 14.8, 'b');
        $t('PAYING AGENCY', 22.0, 157.0, 65.0, 8.4);
        $t('NAME AND ADDRESS OF CLAIMANT', 22.0, 179.0, 141.0, 8.2);
        $t('EMPLOYEE NO./TIN', 497.8, 180.2, 75.4, 8.2);
        $t('PARTICULARS OF PAYMENT', 159.1, 213.6, 187.7, 8.4, 's');
        $t('AMOUNT', 510.7, 213.6, 47.8, 8.0, 's');
        $t('A', 30.5, 418.1, 5.5, 8.6);
        $t('CERTIFIED:', 49.5, 417.0, 43.0, 8.0, 'b');
        foreach ([['Expenses/Cash', 48.0, 417.0], ['advance necessary', 65.8, 425.9], ['lawful and incurred', 67.4, 433.9],
                  ['under my direct', 55.7, 442.9], ['supervision', 39.8, 451.9]] as [$text, $w, $base]) {
            $t($text, 96.7, $base, $w, 8.0);
        }
        $t('PRINTED NAME DESIGNATION AND SIGNATURE OF OFFICER', 236.9, 470.9, 233.8, 7.6);
        $t('B', 31.7, 487.2, 4.3, 8.6);
        $t('ACCOUNTING ENTRIES', 251.3, 486.7, 125.3, 8.0, 's');
        foreach ([['OBLIGATION', 56.4, 48.5], ['F P A', 152.6, 18.5], ['OBJECT CODE', 206.2, 52.3], ['ACCOUNT CODE', 298.1, 62.4],
                  ['D E B I T', 416.9, 31.0], ['C R E D I T', 515.8, 38.6]] as [$text, $x, $w]) {
            $t($text, $x, 502.3, $w, 7.6);
        }
        $t('Journalized', 21.0, 668.4, 39.4, 7.6);
        $t('by/date', 21.0, 680.6, 26.9, 7.6);
        $t('Indexed', 185.8, 668.4, 26.4, 7.6);
        $t('by/date', 185.8, 680.6, 26.4, 7.6);
        $t('CERTIFIED', 21.1, 704.9, 39.1, 7.8);
        $t('Adequate available funds / budgetary allotment in the amount of', 70.1, 704.9, 276.7, 7.8);
        $t('P', 21.8, 716.1, 3.4, 7.8);
        $t('; expenditure properly certified; supported', 187.9, 716.1, 167.5, 7.8);
        $t('by documents marked (x) per checklist on back hereof; account codes; proper; previous', 21.6, 727.3, 347.8, 7.8);
        $t('cash advance liquidated accounted for.', 21.1, 738.5, 153.1, 7.8);
        $t('PRINTED NAME AND SIGNATURE OF ACCOUNTANT', 108.7, 793.9, 179.8, 7.4);
        $t('C', 380.4, 673.0, 5.2, 8.6);
        $t('APPROVED For (', 396.2, 679.3, 62.4, 8.0);
        $t(')', 574.0, 679.3, 3.0, 8.0);
        $t('AMOUNT IN WORDS', 450.2, 715.4, 72.3, 7.4);
        $t('PRINTED NAME AND SIGNATURE', 428.6, 782.6, 115.0, 7.4);
        $t('OF APPROVING OFFICER/REPRESENTATIVE', 404.9, 793.3, 150.7, 7.4);
        $t('C H E C K', 62.9, 809.0, 34.3, 7.7);
        $t('NO.', 21.1, 824.9, 13.4, 7.6);
        $t('AMT.', 21.1, 849.5, 17.0, 7.6);
        $t('DATE', 21.1, 876.3, 19.5, 7.6);
        $t('OFFICIAL RECEIPT', 45.6, 901.9, 68.9, 7.6);
        $t('NO.', 21.1, 918.2, 13.4, 7.6);
        $t('DATE', 21.1, 947.0, 19.5, 7.6);
        $t('RECEIVED FROM', 143.6, 811.5, 64.0, 7.6);
        $t('RELEASING OFFICER', 238.3, 823.0, 69.6, 7.2);
        $t('AMOUNT IN WORDS', 223.2, 873.4, 72.5, 7.4);
        $t('PRINTED NAME AND SIGNATURE', 198.0, 941.0, 121.0, 7.4);
        $t('OF CLAIMANT / REPRESENTATIVE', 199.7, 953.4, 120.5, 7.4);
        $t('FOR COA USE ONLY', 442.3, 807.8, 75.9, 7.6);
        $t('ALLOWED IN AUDIT (P', 385.2, 823.8, 85.0, 7.6);
        $t(')', 574.0, 823.8, 3.0, 7.6);
        $t('AMOUNT IN WORDS', 444.5, 871.9, 72.2, 7.4);
        $t('PRINTED NAME AND SIGNATURE OF AUDITOR', 400.3, 953.0, 162.5, 7.4);

        return '<svg class="art" viewBox="0 0 612 1008" stroke="#000" fill="#000" font-family="Arial, \'Liberation Sans\', Helvetica, sans-serif">'
            . $svg . '</svg>';
    }

    // ── the attachment page ─────────────────────────────────────────────────────────────────

    /** DvPrintService::annexPdf()'s page as HTML: everything the form could not hold. */
    private function annex(array $a): string
    {
        $money = static fn (float $v) => $v != 0 ? number_format($v, 2) : '';
        $html  = '<p class="at">DISBURSEMENT VOUCHER — ATTACHMENT</p>'
            . '<p class="ah"><b>Voucher No.:</b> ' . self::e($a['voucher_number']) . '<br><b>Payee:</b> ' . self::e($a['payee']) . '</p>';
        if (($a['particulars'] ?? '') !== '') {
            $html .= '<p class="as">PARTICULARS OF PAYMENT</p><p class="ap">' . nl2br(self::e($a['particulars']), false) . '</p>';
        }
        if (!empty($a['entries_overflow'])) {
            $rows = '';
            $dr = $cr = 0.0;
            foreach ($a['entries'] as $x) {
                $dr  += $x['debit'];
                $cr  += $x['credit'];
                $rows .= '<tr><td>' . self::e($x['obligation']) . '</td><td>' . self::e($x['object_code']) . '</td><td class="c">' . self::e($x['account_code'])
                    . '</td><td class="r">' . $money($x['debit']) . '</td><td class="r">' . $money($x['credit']) . '</td></tr>';
            }
            $html .= '<p class="as">ACCOUNTING ENTRIES</p><table class="ag"><tr><th style="width:30%">Obligation</th><th style="width:16%">Object Code</th>'
                . '<th style="width:18%">Account Code</th><th style="width:18%">Debit</th><th style="width:18%">Credit</th></tr>' . $rows
                . '<tr class="tot"><td colspan="3" class="r">TOTAL</td><td class="r">' . number_format($dr, 2) . '</td><td class="r">' . number_format($cr, 2) . '</td></tr></table>';
        }
        if (!empty($a['deductions_overflow']) || count($a['deductions']) > 12) {
            $rows = '';
            foreach ($a['deductions'] as $d) {
                $rows .= '<tr><td>' . self::e($d['label']) . '</td><td class="r">' . number_format($d['amount'], 2) . '</td></tr>';
            }
            $html .= '<p class="as">DEDUCTIONS</p><table class="ag"><tr><th style="width:70%">Deduction</th><th style="width:30%">Amount</th></tr>' . $rows
                . '<tr class="tot"><td class="r">Total Deductions</td><td class="r">' . number_format(array_sum(array_column($a['deductions'], 'amount')), 2) . '</td></tr></table>';
        }

        return '<section class="sheet flow annex" aria-label="Disbursement Voucher, attachment">' . $html . '</section>';
    }

    // ── the back: Instructions + Checklist ──────────────────────────────────────────────────

    private const INSTRUCTIONS = [
        [['1.', 'Prepare in triplicate copies or more if necessary.'],
         ['2.', 'The voucher number shall be indicated on the face of the voucher and on every supporting documents.'],
         ['3.', 'Attach original supporting documents, bills, invoices, purchase orders, etc. to the voucher.'],
         ['4.', 'Paid vouchers including its supporting documents shall be perforated and conspicuously stamped PAID']],
        [['5.', 'The "RECEIVED FROM" portion of the voucher shall be accomplished only after the three (3) signatures in the voucher are secured and only upon actual receipt of payment.'],
         ['6.', 'Box A shall be signed by the responsible officer having direct supervision and knowledge of the facts of the transaction.']],
    ];

    // The checklist's three columns: sections [number, title, items[]]; an item's lines are separated by "\n". Sections 1, 5 and 9 head
    // their column (with the INITIALS OF REVIEWERS cell).
    private const CHECKLIST = [
        [[1, 'FIRST SALARY', ["Appointment duly\napproved by appointing\nAuthority", 'Oath of Office', "Statement of Assets and\nLiabilities",
            "Certificate of Service or\nDaily Time Record", 'Certificate of Assumption',
            "Additional requirements in\ncase of transfer\n- Clearance from previous\n  office\n  Certificate of last salary\n  received from former\n  office verified by\n  auditor"]],
         [2, "PROMOTIONS & SALARY\nDIFFERENTIALS", ["Approved Appointment or\nNotice of Salary\nAdjustment", "Certificate of Service or\nDaily Time Record", 'Certificate of Assumption']],
         [3, 'COMMUTATION OF LEAVE', ["Approved Application for\nLeave", "Certificate of Available\nLeave Credits", "Clearance, if in excess of\nthirty days",
            "Medical Certificate if Sick\nLeave or Maternity Leave", "Marriage Contract for first\nMaternity Leave"]],
         [4, 'TERMINAL LEAVE', ["Approved Application for\nLeave", 'Complete Service Record', "Clearance from Money,\nProperty and Legal\nAccountability",
            "Ombudsman's Clearance", "Statement of Assets and\nLiabilities", 'Copy of Last Appointment',
            "If due to Retirement, copy\nof Appointment showing\nhighest salary under last\nappointment is not the\nhighest",
            "Additional requirements in\ncase of field employees\n- Clearance from Central\n  Office\n- Clearance from Office of\n  Last Assignment"]]],
        [[5, 'RETIREMENT (OPTIONAL)', ['All under no 4', "GSIS retirement gratuity\nadjudication", "GSIS Certificate of\nClearance"]],
         [6, 'TRAVEL EXPENSES (DOMESTIC)', ['Travel Order', 'Approved Itinerary of Travel', "Certificate of Travel\nCompleted", 'Certificate of Appearance', 'Tickets',
            "Receipt, if entitled to Travel\nRepresentation Allowance"]],
         [7, 'OVERTIME', ["Certificate of Service of\nDaily Time Record", "Authority to Render\nOvertime Service", "Accomplishment Report\nsigned by Employee and\nSupervisor"]],
         [8, 'PURCHASES', ["Requisition/RIV/Purchase\nRequest (orig.)", "Purchase Order/Letter\nOrder/Contract (orig.)", 'Original invoice', 'Certificate of Acceptance',
            "Inspection Report/Waiver\nof Inspection", "Result of Test Analysis by\nproper Govt Agency if\narticles are subject to test",
            "EMERGENCY PURCHASE\n- canvass papers\n  at least three (3) price\n  quotations from bonafide\n  dealers\n  certificate if\n  emergency purchase",
            "PURCHASE THRU\nEXCLUSIVE DISTRIBUTOR\n  certificate of exclusive\n  distributorship\n- certificate that there are\n  no sub-dealers selling at\n  lower prices and that no\n  suitable substitutes are\n  available",
            "PUBLIC BIDDING\n  abstract of bids supported\n  by winning bidder's offer\n  and bid tenders of other\n  participants\n  letter of award/\n  acceptance\n- performance bond of\n  winning bidder"]]],
        [[9, 'NEGOTIATED CONTRACTS INFRA', ["Authority to enter into\nnegotiated contract", "Contract documents\nperformance bond &\ncontractor's accreditation", 'Plans and Specifications',
            "Program of Work and\ndetailed Cost Estimates", 'Notice to Commence Work', "Cert. of Acceptance and\nInspection Report"]],
         [10, 'CONTRACT THRU PUBLIC BIDDING INFRA', ["All under No. 9 except Authority\nto enter into Negotiated Contract", 'Advertisement/Call to Bid',
            "Abstract of bids with winning\nbidders offer and Bid\nTenders of other\nparticipants", "Letter of Award/Acceptance\nof Bid/Proposal"]],
         [11, 'SUCCEEDING PAYMENTS', ["Bill of creditor and progress\nreport of accomplishment", 'Inspection Report']],
         [12, "PAYMENT FOR CHANGE OR EXTRA WORK\nORDER & CONTRACT PRICE ADJUSTMENT", ['All under nos 9, 10, 11', "Approved change or extra\nwork order",
            "Approval by proper\nauthorities of price\nadjustment"]],
         [13, 'FINAL PAYMENT', ['All under nos. 9, 10, 11', "Certificate of completion and\nfinal acceptance", "Certificate of final inspection\n& contractor's affidavit re\npayment of laborers &\nmaterialmen"]],
         [14, 'CLAIMS FOR REPAIRS', ["Repairs thru negotiated\ncontract & public bidding\nrefer to nos. 9 & 10 (except\nplans and specifications)", 'Job order / contract', 'Waste material report',
            "Certificate that damage is due\nto fair wear or tear & not due\nto negligence", 'Guaranty of the repairman',
            "Pre/post-repair inspection by\nunit auditor if amount is\nbelow P5,000 or by COA TPI\nif amount exceeds P5,000"]]],
    ];
    // column left edges and the widths of the number cell / the initials cell (points)
    private const BACK_COLUMNS = [[34.1, 175.4, 12.1, 56.1], [216.0, 176.8, 10.5, 55.8], [397.7, 195.1, 17.8, 56.8]];

    private function back(): string
    {
        $u    = static fn (float $pt) => self::cq($pt);
        $html = '<div class="bt" style="top:' . $u(52) . ';font-size:' . $u(15) . ';letter-spacing:' . $u(4) . ';">INSTRUCTIONS</div>'
            . '<div class="bi" style="left:' . $u(34.1) . ';top:' . $u(75.8) . ';width:' . $u(558.7) . ';height:' . $u(89) . ';font-size:' . $u(7.9) . ';line-height:' . $u(10.4) . ';">';
        foreach (self::INSTRUCTIONS as $col => $items) {
            $html .= '<ol class="bic" style="left:' . $u($col === 0 ? 0 : 263.4) . ';width:' . $u($col === 0 ? 263.4 : 295.3) . ';">';
            foreach ($items as [$n, $text]) {
                $html .= '<li><b class="n">' . $n . '</b><span>' . self::e($text) . '</span></li>';
            }
            $html .= '</ol>';
        }
        $html .= '</div>'
            . '<div class="bh" style="left:' . $u(34.1) . ';top:' . $u(164.8) . ';width:' . $u(558.7) . ';height:' . $u(20.9) . ';line-height:' . $u(20.9) . ';font-size:' . $u(9.2) . ';">'
            . 'CHECKLIST : MANDATORY MINIMUM SUPPORTING DOCUMENTS FOR COMMON TRANSACTIONS</div>';
        foreach (self::CHECKLIST as $c => $sections) {
            [$left, $width, $numW, $iniW] = self::BACK_COLUMNS[$c];
            $html .= '<div class="bc" style="left:' . $u($left) . ';top:' . $u(185.7) . ';width:' . $u($width) . ';font-size:' . $u(7.7) . ';line-height:' . $u(10.3) . ';--num:' . $u($numW) . ';--ini:' . $u($iniW) . ';">';
            foreach ($sections as $i => [$no, $title, $items]) {
                $first = $i === 0;
                $html .= '<div class="bs' . ($first ? ' first' : '') . '"><b class="n">' . $no . '</b><b class="st">' . nl2br(self::e($title), false) . '</b>'
                    . ($first ? '<span class="ini">INITIALS OF<br>REVIEWERS</span>' : '') . '</div>';
                foreach ($items as $item) {
                    $html .= '<div class="bit"><span class="n"></span><span class="tx">' . nl2br(self::e($item), false) . '</span><span class="ini"></span></div>';
                }
            }
            $html .= '</div>';
        }

        return '<section class="sheet back" aria-label="Disbursement Voucher, page 2 (instructions and checklist)">' . $html . '</section>';
    }

    // ── styles ──────────────────────────────────────────────────────────────────────────────

    private function css(bool $part): string
    {
        $u = static fn (float $pt) => self::cq($pt);

        return 'html,body{margin:0;background:#eceff1;}body{padding:14px 0 2px;}'
            . '.sheet{--sw:calc((100vw - 32px) * var(--z) / 100);position:relative;display:block;margin:0 auto 14px;width:var(--sw);aspect-ratio:612/1008;'
            . 'background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.22);container-type:inline-size;overflow:hidden;'
            . 'font-family:Arial,"Liberation Sans",Helvetica,sans-serif;color:#000;}'
            . '.sheet.flow{aspect-ratio:auto;min-height:calc(var(--sw) * 1008 / 612);}'
            . '.art{position:absolute;left:0;top:0;width:100%;height:100%;display:block;}'
            . '.art text{stroke:none;}.art line{stroke-linecap:butt;}'
            . '.sheet.part .art{opacity:' . self::ART_FADE . ';}'
            . '.vals{position:absolute;left:0;top:0;width:100%;height:100%;color:' . ($part ? '#000' : self::INK) . ';}'
            . '.vals div{position:absolute;box-sizing:border-box;}'
            . '.v{white-space:nowrap;overflow:hidden;}.v.w{white-space:normal;}'
            . '.pe{font-family:"DejaVu Sans","Segoe UI Symbol",Arial,sans-serif;}'
            . ($part ? '.t{background:' . self::HIGHLIGHT . ';-webkit-box-decoration-break:clone;box-decoration-break:clone;}' : '')
            // the attachment page
            . '.annex{padding:' . $u(54) . ';font-size:' . $u(10) . ';box-sizing:border-box;}'
            . '.annex p{margin:0;}.at{font-size:' . $u(13) . ';font-weight:bold;text-align:center;margin-bottom:' . $u(12) . ' !important;}'
            . '.ah{line-height:1.5;}.as{font-weight:bold;margin:' . $u(14) . ' 0 ' . $u(4) . ' !important;}.ap{text-align:justify;line-height:1.35;overflow-wrap:anywhere;}'
            . '.ag{border-collapse:collapse;width:100%;}.ag th,.ag td{border:' . $u(0.75) . ' solid #000;padding:' . $u(3) . ' ' . $u(5) . ';vertical-align:top;}'
            . '.ag th{background:#eee;}.annex .c{text-align:center;}.annex .r{text-align:right;white-space:nowrap;}.tot td{font-weight:bold;}'
            // the back
            . '.back .bt{position:absolute;left:0;width:100%;text-align:center;font-weight:bold;}'
            . '.back .bi,.back .bh,.back .bc{position:absolute;box-sizing:border-box;}'
            . '.back .bi{border:' . $u(0.9) . ' solid #000;}.back .bic{position:absolute;top:0;bottom:0;margin:0;padding:' . $u(1) . ' ' . $u(3) . ' 0;list-style:none;box-sizing:border-box;}'
            . '.back .bic+.bic{border-left:' . $u(0.9) . ' solid #000;}.back .bic li{display:flex;margin:0;}.back .bic .n{flex:0 0 ' . $u(11) . ';font-weight:normal;border:0;text-align:left;padding:0;}'
            . '.back .bh{border:' . $u(0.9) . ' solid #000;border-top:0;text-align:center;font-weight:bold;white-space:nowrap;}'
            . '.back .bc{border:' . $u(0.9) . ' solid #000;border-bottom-width:' . $u(1.6) . ';}'
            . '.back .bs,.back .bit{display:flex;border-top:' . $u(0.8) . ' solid #000;}.back .bs:first-child{border-top:0;}'
            . '.back .bs{align-items:flex-start;font-weight:bold;}.back .bs.first{min-height:' . $u(26.5) . ';align-items:center;}'
            . '.back .n{flex:0 0 var(--num);box-sizing:border-box;border-right:' . $u(0.8) . ' solid #000;text-align:center;padding:' . $u(1) . ' 0;}'
            . '.back .bs .n{font-weight:bold;}.back .bs .st{flex:1;padding:' . $u(1) . ' ' . $u(2) . ';font-size:' . $u(7.3) . ';white-space:nowrap;}'
            . '.back .bit .tx{flex:1;padding:' . $u(1.5) . ' ' . $u(2) . ';white-space:nowrap;}'
            . '.back .ini{flex:0 0 var(--ini);box-sizing:border-box;border-left:' . $u(0.8) . ' solid #000;}'
            . '.back .bs.first .ini{font-weight:normal;text-align:center;font-size:' . $u(6.8) . ';line-height:' . $u(10) . ';padding:' . $u(1) . ' 0;}'
            . '.back .bs:not(.first) .ini{display:none;}'
            . '.back .bit .ini{min-height:100%;}';
    }
}
