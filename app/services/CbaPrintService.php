<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * CBA (Certificate of Budget Allocation, CO / COE) print form — the model (every
 * printed word) and the HTML (preview + PDF). The CAF (CafPrintService) is the
 * same one-page certificate, so it reuses html() and scripts/gen_cba_docx.js
 * (model kind = CAF picks its styles).
 *
 * Printed through PrintService::print('CBA', …) — see PrintService::DOCS.
 * Wording ported from the old FMD generators (gen_cba_docx.js, gen_coe_cba_docx.js).
 */
class CbaPrintService
{
    /**
     * How the certificate looks — the CBA's own look. A form or office variant
     * changes only the keys it needs (style()); html() and gen_cba_docx.js read
     * them. Sizes in pt; foot_bold = which part of a footnote line is bold
     * ('label' | 'value' | 'none'); indent_pt = first-line indent of the paragraphs;
     * sig_layout = 'right' (name / title lines centred in the right half) or
     * 'certified' ("Certified:", then the name and title on one line, the office
     * below — the regional CAF).
     *
     * The main-office (Department Manager) CAF's template spacing — all off by default:
     *   date_align     'right' | 'left' | 'block' (the CAF template: centred over the right-hand part of the page —
     *                  a 4in left indent, the first line a further 0.5in in)
     *   blank_top      empty lines above the date
     *   blank_date     pt gap after an EMPTY line placed between the date and the title (null = no such line)
     *   title_after    pt gap under the title (null = the CBA's own 15pt)
     *   blank_title    pt gap after an EMPTY line placed between the title and the certify paragraph (null = none)
     *   cert_align     'justify' | 'left' — the certify paragraph (the CAF template is left-aligned)
     *   allocnum_after pt gap under the allocation-number line of the footnote (DOCX)
     */
    public const STYLE = [
        'size'          => 11,      'title_size'  => 11,    'title_bold' => true,  'title_italic' => false,
        'date_italic'   => true,    'indent_pt'   => 0,     'line_height' => null, 'name_italic'  => false,
        'foot_size'     => 10,      'foot_italic' => false, 'foot_bold'  => 'label', 'allocnum_bold' => true,
        'date_align'    => 'right', 'sig_layout'  => 'right',
        'blank_top'     => 0,       'blank_date'  => null,  'title_after' => null, 'blank_title'  => null,
        'cert_align'    => 'justify', 'allocnum_after' => 0,
    ];

    // The CBA's reminders (the CO prints both, the COE only the RFA one) — shared by the main-office and the regional CBA.
    private const REMINDER_MOA = 'If the project is not bid out or a MOA (with developer and Community Association for CBIA Project or with LGU for LGU - implemented project) is not entered into during the year, this CBA shall be deemed null and void and a new CBA should be secured from FMD.';
    private const REMINDER_RFA = 'If an RFA is not secured during the budget year, the project must again be included in your Proposed Work Program and Budget for the ensuing year.';

    /** self::STYLE with the given keys changed. */
    public static function style(array $changes = []): array
    {
        return $changes + self::STYLE;
    }

    /**
     * " necessary to cover the <description>" for the certify sentence, as a couple of extra $body runs (append
     * with ...self::coverPhraseRuns(...)) — [] when there is none. The description is the memo request's as typed
     * (with or without a leading "the"), so "the" is added only when missing — never "the the"; a blank description
     * leaves the phrase out ("funds in the amount of …"), never "to cover the in the amount". Same rule as the LAA.
     * The description itself is its own run, flagged 'fill' (html() renders that blue — it's the RFA's own typed
     * content, not the certificate's fixed wording).
     */
    private static function coverPhraseRuns(string $desc): array
    {
        $desc = trim($desc);
        if ($desc === '') {
            return [];
        }

        return [
            ['text' => ' necessary to cover ' . (preg_match('/^the\s/i', $desc) ? '' : 'the '), 'bold' => false],
            ['text' => $desc, 'bold' => false, 'fill' => true],
        ];
    }

    /**
     * CBA model. Payload (all optional):
     *   allocation_number, document_type (CO | COE), project_description,
     *   requested_amount, allocated_amount, fiscal_year, fiscal_year_label,
     *   fund_source_name, program_of_cob, category_name, purpose, date,
     *   approved_by_name ("NAME" or "NAME — Title"; blank → the FMD Department Manager, first and last name only),
     *   issuing_office ('REGIONAL' → the regional office's CBA, see regionalModel())
     */
    public function model(array $p): array
    {
        if (strtoupper(trim((string) ($p['issuing_office'] ?? ''))) === 'REGIONAL') {
            return $this->regionalModel($p);
        }
        $isCoe = strtoupper(trim((string) ($p['document_type'] ?? ''))) === 'COE';

        $allocationNumber = trim((string) ($p['allocation_number'] ?? ''));
        $projectDesc      = trim((string) ($p['project_description'] ?? ''));
        $requested        = PrintService::amount($p['requested_amount'] ?? null);
        $allocated        = PrintService::amount($p['allocated_amount'] ?? null);
        $primary          = $requested ?: $allocated;   // requested first, else allocated
        $cash             = $allocated;                 // "Cash Requirement" whenever allocated is set

        $fiscalYear = substr(preg_replace('/\D/', '', (string) ($p['fiscal_year_label'] ?? '')), 0, 4);
        if ($fiscalYear === '') {
            $fiscalYear = preg_replace('/\D/', '', (string) ($p['fiscal_year'] ?? '')) ?: date('Y');
        }

        // ── Certify paragraph: amount phrases bold, every typed/computed figure flagged 'fill' (html() renders those
        // blue — the RFA's own data, not the certificate's fixed wording) ──────────────────────
        $body = array_merge(
            [['text' => 'This is to certify that funds', 'bold' => false]],
            self::coverPhraseRuns($projectDesc),
            [
                ['text' => ' in the amount of ', 'bold' => false],
                ['text' => strtoupper(PrintService::amountInWords($primary)) . ' (P' . PrintService::money($primary) . ')', 'bold' => true, 'fill' => true],
            ]
        );
        if ($cash > 0) {
            $body[] = ['text' => ' with a Cash Requirement in the amount of ', 'bold' => false];
            $body[] = ['text' => strtoupper(PrintService::amountInWords($cash)) . ' (P' . PrintService::money($cash) . ')', 'bold' => true, 'fill' => true];
        }
        $body[] = ['text' => ' are provided for in the Approved Corporate Operating Budget for CY ', 'bold' => false];
        $body[] = ['text' => $fiscalYear, 'bold' => false, 'fill' => true];
        $body[] = ['text' => '.', 'bold' => false];

        // ── Validity: CO depends on purpose (the Memo Request form's free-text Purpose pick — "Bidding Purpose"
        // by default, but matched on the word rather than an exact string so any future purpose that is itself
        // a bidding still reads as one without a code change); COE never bidding.
        $isBidding = !$isCoe && stripos((string) ($p['purpose'] ?? ''), 'bidding') !== false;
        $validity  = $isBidding
            ? 'This certification is being issued for bidding purposes and valid up to December 31, ' . $fiscalYear . ' only.'
            : 'This certification is being issued for whatever legal purpose it may serve and valid up to December 31, ' . $fiscalYear . ' only.';

        // ── Footnote lines under the allocation number ──────────────────────
        $footnote   = [];
        $fundSource = trim((string) ($p['fund_source_name'] ?? ''));
        if ($fundSource !== '') {
            if (!$isCoe) {
                // CO: drop the dropdown's trailing " (CODE)", add "(Program of COB)".
                $fundSource = preg_replace('/\s*\([^)]*\)\s*$/', '', $fundSource);
                $programOfCob = trim((string) ($p['program_of_cob'] ?? ''));
                if ($programOfCob !== '') {
                    $fundSource .= ' (' . $programOfCob . ')';
                }
            }
            $footnote[] = ['label' => 'Sources of Fund: ', 'value' => $fundSource];
        }
        $category = trim((string) ($p['category_name'] ?? ''));
        if (!$isCoe && $category !== '' && $cash > 0) {
            $footnote[] = ['label' => 'Program: ', 'value' => $category];
        }

        $reminders = $isCoe
            ? ['heading' => 'Reminder:', 'items' => [self::REMINDER_RFA]]
            : ['heading' => 'Reminders:', 'items' => [self::REMINDER_MOA, self::REMINDER_RFA]];

        return [
            'kind'              => 'CBA',     // html() / gen_cba_docx.js also lay out the CAF
            'document_type'     => $isCoe ? 'COE' : 'CO',
            'issuing_office'    => 'FMD',
            'allocation_number' => $allocationNumber,
            'date'              => trim((string) ($p['date'] ?? '')) ?: date('F d, Y'),
            'title'             => 'CERTIFICATE OF BUDGET ALLOCATION',
            // The COE template's title is not bold, and it indents both paragraphs.
            'style'             => self::style(['title_bold' => !$isCoe, 'indent_pt' => $isCoe ? 22 : 0]),
            'body'              => $body,
            'validity'          => $validity,
            // Signed by the FMD Department Manager: the user holding that uac.user_levels role, first and last name only.
            'signatory'         => PrintService::signatory($p['approved_by_name'] ?? '', true),
            'footnote'          => $footnote,
            'reminders'         => $reminders,
            'footer_text'       => LetterheadLayoutService::DEFAULT_FOOTER_TEXT,   // set by PrintService::model()
            'header_parts'      => null,   // set by PrintService::model() from the letterhead layout
            'file_base'         => preg_replace('/[^A-Za-z0-9\-]/', '_', $allocationNumber) ?: 'CBA',
        ];
    }

    /**
     * The regional office's CBA (issuing_office REGIONAL) — ported from the old
     * REGIONAL gen_cba_docx.js / BudgetAllocationPdfService::buildCbaHtml(): one
     * italic paragraph "budgetary requirement … is provided for" (the amount in
     * bold), "for bidding purposes" / "whatever legal purpose" per `purpose` (same
     * word match as the main-office model(), above), the regional signatory (name,
     * title, office), "Source of Funds:" and the CO's two Reminders; 12pt at 1.5
     * lines, title 15pt.
     * Payload: allocation_number (or cba_no), date, project_description (or
     * description), amount (else allocated_amount / requested_amount),
     * fiscal_year_label (or a 4-digit fiscal_year), fund_source_name (or
     * source_of_funds), program_name (printed in parens after the fund),
     * purpose, signatory_name (or approved_by_name), signatory_title,
     * signatory_office (all blank → the FMD Department Manager, first and last name only).
     */
    private function regionalModel(array $p): array
    {
        $allocationNumber = PrintService::text($p['allocation_number'] ?? $p['cba_no'] ?? '');
        $desc   = PrintService::text($p['project_description'] ?? $p['description'] ?? '');
        $amount = PrintService::amount($p['amount'] ?? $p['allocated_amount'] ?? $p['requested_amount'] ?? null);
        $year   = preg_match('/\b(\d{4})\b/', PrintService::text($p['fiscal_year_label'] ?? $p['fiscal_year'] ?? ''), $y) ? $y[1] : '';
        $fund   = PrintService::text($p['fund_source_name'] ?? $p['source_of_funds'] ?? '');
        // The request's Program prints in parens right after the fund — "Source of Funds: NG Subsidy (RESETTLEMENT)" —
        // the regional counterpart of the main-office CO's "(Program of COB)" suffix in model(). A trailing " (CODE)"
        // on either the fund or the program (a dropdown label) is dropped first, so it never reads "… (101) (…)".
        $program = preg_replace('/\s*\([^)]*\)\s*$/', '', PrintService::text($p['program_name'] ?? ''));
        if ($fund !== '' && $program !== '') {
            $fund = preg_replace('/\s*\([^)]*\)\s*$/', '', $fund) . ' (' . $program . ')';
        }

        // "One Million One Hundred Thousand Pesos" / "One Thousand and 50/100 Pesos" — the centavos are written only when
        // there are some (a whole-peso total has none, so no "and 00/100").
        $cents = (int) round(abs($amount) * 100);
        $words = preg_replace('/\s+Pesos$/', '', PrintService::amountInWords((float) intdiv($cents, 100)))
            . ($cents % 100 > 0 ? sprintf(' and %02d/100', $cents % 100) : '') . ' Pesos';

        // The amount (in words + figure) is bold, as on the main-office CBA; every typed/computed figure is also
        // flagged 'fill' (html() renders those blue), same as there.
        $body = array_merge(
            [['text' => 'This is to certify that budgetary requirement', 'bold' => false]],
            self::coverPhraseRuns($desc),
            [
                ['text' => ' in the amount of ', 'bold' => false],
                ['text' => $words . ' (P' . PrintService::money($amount) . ')', 'bold' => true, 'fill' => true],
                ['text' => ' is provided for in the Approved Corporate Operating Budget', 'bold' => false],
            ]
        );
        if ($year !== '') {
            $body[] = ['text' => ' for CY ', 'bold' => false];
            $body[] = ['text' => $year, 'bold' => false, 'fill' => true];
        }
        $body[] = ['text' => '.', 'bold' => false];

        $signatory = [
            'name'        => PrintService::text($p['signatory_name'] ?? $p['approved_by_name'] ?? ''),
            'title_lines' => array_values(array_filter([
                PrintService::text($p['signatory_title'] ?? ''),
                PrintService::text($p['signatory_office'] ?? ''),
            ], fn ($l) => $l !== '')),
        ];
        // Nobody named (the form sends no signatory): it is signed by the FMD Department Manager, as the main-office CBA is —
        // the user holding that role, first and last name, over "Department Manager / Financial Management Department".
        if ($signatory['name'] === '' && !$signatory['title_lines']) {
            $signatory = PrintService::signatory('', true);
        }

        return [
            'kind'              => 'CBA',
            'document_type'     => 'CO',
            'issuing_office'    => 'REGIONAL',
            'allocation_number' => $allocationNumber,
            'date'              => PrintService::text($p['date'] ?? '') ?: date('F d, Y'),
            'title'             => 'CERTIFICATE OF BUDGET ALLOCATION',
            'style'             => self::style([
                'size' => 12, 'title_size' => 15, 'indent_pt' => 72, 'line_height' => 1.5, 'name_italic' => true,
                'foot_size' => 12, 'foot_italic' => true, 'foot_bold' => 'label', 'allocnum_bold' => true,
            ]),
            'body'              => $body,
            // Same purpose-based wording as the main-office CBA (model(), above) — matched on the word "bidding"
            // rather than an exact string. Missed when the Purpose field was first added: a Regional/District
            // requesting office always printed the "whatever legal purpose" wording regardless of what was picked.
            'validity'          => (stripos((string) ($p['purpose'] ?? ''), 'bidding') !== false
                ? 'This certification is being issued for bidding purposes'
                : 'This certification is being issued for whatever legal purpose it may serve')
                . ($year !== '' ? ' and valid up to December 31, ' . $year : '') . '.',
            'signatory'         => $signatory,
            'footnote'          => $fund !== '' ? [['label' => 'Source of Funds: ', 'value' => $fund]] : [],
            'reminders'         => ['heading' => 'Reminders:', 'items' => [self::REMINDER_MOA, self::REMINDER_RFA]],
            'footer_text'       => LetterheadLayoutService::DEFAULT_FOOTER_TEXT,
            'header_parts'      => null,
            'file_base'         => preg_replace('/[^A-Za-z0-9\-]/', '_', $allocationNumber) ?: 'CBA',
        ];
    }

    /**
     * A4 certificate (CBA, and the CAF — CafPrintService::html() calls this). $media = 'screen' wraps it in a sheet for the
     * preview iframe; 'print' is the bare page Dompdf renders. Tables, not
     * flexbox — Dompdf doesn't support flexbox.
     */
    public function html(array $m, string $media = 'screen'): string
    {
        $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        // Also lays out the CAF and the regional CBA — same certificate, their own style.
        $s = self::style($m['style'] ?? []);

        $header = PrintService::headerHtml($m, 468, $m['brand_document'] ?? 'CBA');
        $footer = '<div class="ftr-text">' . $e($m['footer_text']) . '</div>';

        $body = '';
        foreach ($m['body'] as $run) {
            $text  = !empty($run['sup']) ? '<sup>' . $e($run['text']) . '</sup>' : $e($run['text']);
            // 'fill': the RFA's own typed/computed content (description, amounts, fiscal year — see model() /
            // coverPhraseRuns()), not the certificate's fixed wording — blue, screen preview only (.fill's own rule
            // further down is left out entirely for the PDF / DOCX, same as RfaPrintService::html()).
            if (!empty($run['fill'])) {
                $text = '<span class="fill">' . $text . '</span>';
            }
            $body .= $run['bold'] ? '<b>' . $text . '</b>' : $text;
        }

        $sigTitle = '';
        foreach ($m['signatory']['title_lines'] as $line) {
            $sigTitle .= '<div class="sig-title">' . $e($line) . '</div>';
        }

        $items = '';
        foreach ($m['reminders']['items'] as $i => $text) {
            $items .= '<tr><td class="rem-no">' . ($i + 1) . '.</td><td class="rem-text">' . $e($text) . '</td></tr>';
        }
        $reminders = $items !== ''
            ? '<div class="rem"><div class="rem-h">' . $e($m['reminders']['heading']) . '</div><table>' . $items . '</table></div>'
            : '';

        // Style rules that differ from the CBA's own look (self::STYLE) — none for the CBA.
        $d = self::STYLE;
        $styleCss = ($s['size'] != $d['size'] ? 'body,table{font-size:' . $s['size'] . 'pt;}' : '')
            . ($s['date_italic'] !== $d['date_italic'] ? '.date{font-style:' . ($s['date_italic'] ? 'italic' : 'normal') . ';}' : '')
            . ($s['title_size'] != $s['size'] || $s['title_italic']
                ? '.title{' . ($s['title_size'] != $s['size'] ? 'font-size:' . $s['title_size'] . 'pt;' : '')
                  . ($s['title_italic'] ? 'font-style:italic;' : '') . '}'
                : '')
            . ($s['line_height'] ? '.cert{line-height:' . $s['line_height'] . ';}' : '')
            . ($s['name_italic'] ? '.sig-name{font-style:italic;}' : '')
            . ($s['foot_size'] != $d['foot_size'] || $s['foot_italic']
                ? '.foot{' . ($s['foot_size'] != $d['foot_size'] ? 'font-size:' . $s['foot_size'] . 'pt;' : '')
                  . ($s['foot_italic'] ? 'font-style:italic;' : '') . '}'
                : '')
            . ($s['foot_italic'] ? '.foot div{margin-bottom:4pt;}' : '')
            . (!$s['allocnum_bold'] ? '.allocnum{font-weight:normal;}' : '')
            . ($s['date_align'] === 'block'
                ? '.date{text-align:center;margin-left:288pt;text-indent:36pt;}'
                : ($s['date_align'] !== $d['date_align'] ? '.date{text-align:' . $s['date_align'] . ';}' : ''))
            . ($s['title_after'] !== null ? '.title{margin-bottom:' . (float) $s['title_after'] . 'pt;}' : '')
            . ($s['cert_align'] !== $d['cert_align'] ? '.cert{text-align:' . $s['cert_align'] . ';}' : '')
            // "Certified:" block: name at 1in, title at the 225pt tab (the template's tab stops).
            . ($s['sig_layout'] === 'certified'
                ? '.sig-lbl{font-style:italic;margin:24pt 0 54pt;}.sig-c{border-collapse:collapse;margin-left:72pt;}'
                  . '.sig-c td{padding:0;vertical-align:top;}.sig-c .n{font-weight:bold;width:153pt;}.sig-c .t{font-style:italic;}'
                : '');
        if ($styleCss !== '') {
            $styleCss .= 'sup{font-size:.65em;line-height:0;}';
        }

        $foot = '';
        if ($m['allocation_number'] !== '') {
            $foot .= '<div class="allocnum fill">' . $e($m['allocation_number']) . '</div>';
        }
        foreach ($m['footnote'] as $line) {
            $label = $e($line['label']);
            // The label ("Source of Funds:", "Program:") is the certificate's own fixed wording; the value is the
            // request's own data, so it's the one that gets .fill (blue).
            $value = '<span class="fill">' . $e($line['value']) . '</span>';
            $foot .= '<div>' . ($s['foot_bold'] === 'label' ? '<b>' . $label . '</b>' : $label)
                . ($s['foot_bold'] === 'value' ? '<b>' . $value . '</b>' : $value) . '</div>';
        }

        $indent = $s['indent_pt'] ? 'text-indent:' . $s['indent_pt'] . 'pt;' : '';
        $title  = $s['title_bold'] ? '<b>' . $e($m['title']) . '</b>' : $e($m['title']);

        // The CAF template's empty lines: above the date, and between date / title and title / certify paragraph.
        $blank      = static fn (float $after = 0): string => '<p class="blank" style="margin:0 0 ' . $after . 'pt;">&nbsp;</p>';
        $blankTop   = str_repeat($blank(), max(0, (int) $s['blank_top']));
        $blankDate  = $s['blank_date'] !== null ? $blank((float) $s['blank_date']) : '';
        $blankTitle = $s['blank_title'] !== null ? $blank((float) $s['blank_title']) : '';

        // Page box: A4 (595 × 842pt) with the DOCX's 1in side margins (468pt content).
        [$top, $hdrCss] = PrintService::repeatingHeaderCss($m, 468, 90, 36, 14);
        $pageCss = $media === 'print'
            ? '@page{size:A4 portrait;margin:' . $top . 'pt 63.5pt 64pt 63.5pt;}body{margin:0;}' . $hdrCss
              . '.ftr{position:fixed;left:0;right:0;bottom:-40pt;text-align:center;}'
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{position:relative;width:595pt;min-height:842pt;margin:0 auto;padding:36pt 63.5pt 90pt;'
              . 'box-sizing:border-box;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}'
              . '.ftr{position:absolute;left:0;right:0;bottom:24pt;text-align:center;}';

        // No validity paragraph (CAF) — the certify paragraph takes its gap.
        $certs = $m['validity'] !== ''
            ? '<p class="cert">' . $body . '</p><p class="cert last">' . $e($m['validity']) . '</p>'
            : '<p class="cert last">' . $body . '</p>';

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e(($m['doc_title'] ?? '') ?: ($m['allocation_number'] ?: 'CBA')) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:"Times New Roman",Times,serif;font-size:11pt;color:#000;line-height:1.3;}'
            . '.hdr{text-align:center;margin-bottom:14pt;}'
            // Any header PNG keeps its aspect ratio: full width, but never taller
            // than 90pt (overrides the width DocumentBranding inlines).
            . '.hdr>img{width:auto !important;height:auto;max-width:468pt;max-height:90pt;}'
            . '.ftr-text{font-family:Arial,Helvetica,sans-serif;font-size:8.5pt;letter-spacing:.6pt;color:#333;}'
            // Screen sheet: keep the footer inside the 1in side margins (print:
            // the @page margins already do that).
            . ($media === 'print' ? '' : '.ftr-text{padding:0 63.5pt;}')
            . '.date{text-align:right;font-style:italic;margin:0 0 16pt;}'
            . '.title{text-align:center;margin:0 0 15pt;}'
            . '.cert{text-align:justify;font-style:italic;margin:0 0 13pt;' . $indent . '}'
            . '.cert.last{margin-bottom:45pt;}'
            . '.sig{width:100%;border-collapse:collapse;}.sig td{width:50%;padding:0;vertical-align:top;text-align:center;}'
            . '.sig-name{font-weight:bold;}.sig-title{font-style:italic;}'
            . '.foot{font-size:10pt;margin-top:40pt;}.allocnum{font-weight:bold;font-style:italic;}'
            . '.rem{font-size:10pt;margin-top:12pt;}.rem-h{font-weight:bold;margin-bottom:4pt;}'
            . '.rem table{border-collapse:collapse;width:100%;font-size:10pt;}'
            . '.rem-no{width:18pt;vertical-align:top;font-style:italic;padding:0 0 6pt;}'
            . '.rem-text{text-align:justify;font-style:italic;vertical-align:top;padding:0 0 6pt;}'
            // Every filled-in / typed detail (the request's own data — description, amounts, fiscal year, Source of
            // Funds, date, signatory name) prints in this blue instead of black; the certificate's own fixed
            // wording (including the CAF, same html()) stays black. Screen preview only, same as RfaPrintService —
            // the actual PDF (Dompdf, $media 'print') and the DOCX (scripts/gen_cba_docx.js) keep the plain black
            // these have always printed.
            . ($media !== 'print' ? '.fill{color:#0035A9;}' : '')
            . $styleCss
            . '</style></head>'
            . PrintService::bodyOpen($media, 'sheet', '<div class="hdr">' . $header . '</div>', '<div class="ftr">' . $footer . '</div>')
            . $blankTop
            . '<p class="date fill">' . $e($m['date']) . '</p>'
            . $blankDate
            . '<p class="title">' . $title . '</p>'
            . $blankTitle
            . $certs
            . ($s['sig_layout'] === 'certified'
                ? '<p class="sig-lbl">Certified:</p><table class="sig-c"><tr><td class="n fill">' . $e($m['signatory']['name']) . '</td>'
                  . '<td class="t">' . $e($m['signatory']['title_lines'][0] ?? '') . '</td></tr>'
                  . (isset($m['signatory']['title_lines'][1]) ? '<tr><td class="t" colspan="2">' . $e($m['signatory']['title_lines'][1]) . '</td></tr>' : '')
                  . '</table>'
                : '<table class="sig"><tr><td></td><td><div class="sig-name fill">' . $e($m['signatory']['name']) . '</div>' . $sigTitle . '</td></tr></table>')
            . '<div class="foot">' . $foot . '</div>'
            . $reminders
            . PrintService::bodyClose($media, '<div class="ftr">' . $footer . '</div>');
    }
}
