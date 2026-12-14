<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * DV (Disbursement Voucher — General Form No. 1, revised November 3, 1992)
 * print form. PDF ONLY: the official form's PDF is filled with pdftk (no HTML /
 * DOCX layout of its own), ported from the old REGIONAL
 * DisbursementService::buildDvFieldMap() / fillDvTemplate().
 *
 * Two papers (payload `paper`):
 *   plain      (default) — _shared/template/dv_form.pdf (dv.pdf's fields moved onto
 *              the boxes of the scanned form) filled, flattened, laid over
 *              _shared/template/dv_background.pdf page 1 (the cleaned scan of the
 *              official form), plus page 2 of it — the back: Instructions +
 *              Checklist (`back_page`, default true).
 *   preprinted — _shared/template/dv.pdf (REGIONAL's field layout for the
 *              physical green forms) filled and flattened, text only, to print
 *              onto pre-printed DV stock. No back page.
 * The background and the aligned field layout were built from the scan in
 * ACCOUNTING/app/pdf-forms/templates/DV-10-9-2026.pdf — see
 * system_docs/modules/PRINT-FORMS.md "DV".
 *
 * Printed through PrintService::print('DV', …, 'pdf') — see PrintService::DOCS.
 */
class DvPrintService
{
    private const FORM_PLAIN      = 'dv_form.pdf';
    private const FORM_PREPRINTED = 'dv.pdf';
    private const BACKGROUND      = 'dv_background.pdf';   // page 1 = front, page 2 = back

    // How many rows the form has.
    private const ENTRY_ROWS     = 11;   // the Accounting Entries grid's rows (fields …_1 … …_11)
    private const ENTRY_LINES    = 10;   // rows for the entry's lines — row 11 is the TOTAL
    // Plain paper: more lines than ENTRY_LINES redraw the grid (gridOverlayPdf()) in the same space, a row per line + the
    // TOTAL, up to GRID_MAX_LINES lines (text ≥ 5.5 pt). The space, measured on dv_background.pdf in PDF points
    // (origin bottom-left): the column headers' bottom line → the grid's bottom line, the outer border's insides, and the
    // column lines between OBLIGATION | FPA | OBJECT CODE | ACCOUNT CODE | DEBIT | CREDIT.
    private const GRID_MAX_LINES = 18;
    private const GRID_TOP       = 503.0;   // the column headers' bottom line
    private const GRID_BOTTOM    = 349.1;   // the upper line of the grid's double bottom line
    private const GRID_LEFT      = 20.4;
    private const GRID_RIGHT     = 582.7;
    private const GRID_COLUMNS   = [141.0, 183.3, 280.2, 377.1, 486.2];
    private const DEDUCTION_ROWS = 12;
    // Part prints (payload `part`, see model()): the fields each unit fills in on the Originating office's printed copy.
    private const PARTS = ['FMD', 'ACCOUNTING'];
    private const FADE_OPACITY = 0.7;       // a part print's form background: 70 % white over it → light grey (fadeOverlayPdf())
    private const FADED_INK    = '#B4B4B4'; // …and its redrawn grid's rules, the same light grey
    private const PREVIEW_DPI       = 110;         // previewPages(): the page images' resolution
    private const PREVIEW_INK       = '#0035A9';   // …the full DV's values (the RFA preview's .fill blue)
    private const PREVIEW_HIGHLIGHT = '#fff3b0';   // …a part print's highlight (the RFA "Part II only" .ink)
    private const PART_FIELDS = [
        'FMD'        => '/^(voucher_id|AGENCY|PAYEE|TIN|PARTICULARS|AMOUNT|DEDUC_(AMT_)?\d+|DEDUC_TOTAL|OBLG_\d+|OBLG_FPA_\d+|OBJ_CODE_\d+|AMOUNT_OBLIG|SIGN_2|POS_2)$/',
        'ACCOUNTING' => '/^(acct_code_\d+(_debit|_credit)?|SIGN_3|POS_3|SIGN_6|POS_6)$/',
    ];
    // What the Particulars box holds (dv_form.pdf's PARTICULARS field: 460 × 50 pt, Helvetica 10 pt) — 4 lines above
    // the deductions list, measured by wrapParticulars(); PARTICULARS_MAX only bounds how much text is measured.
    private const PARTICULARS_MAX      = 600;   // > the most 4 lines can hold, so the line measure decides
    private const PARTICULARS_LINES    = 4;
    private const PARTICULARS_FONT_PT  = 10;
    private const PARTICULARS_WIDTH_PT = 452;   // the field's 460 pt less its padding

    /**
     * DV model. Payload (all optional):
     *   voucher_number, route ('MAIN' default | 'REGIONAL' — who signs which box,
     *   and the paying agency's "- MAIN OFFICE" / "- REGIONAL OFFICE"),
     *   paying_agency (overrides the agency line), payee_name, payee_address,
     *   payee_tin, particulars, gross_amount (or amount), deductions [{ description,
     *   amount }] (up to 12 lines + the total), total_deductions (default their sum),
     *   obligation_amount (the DV's amount — what it charges to its RFA(s), a payroll DV's gross + government share;
     *   default gross_amount): the AMOUNT column, Box B "in the amount of" and Box C "Approved For" + Amount in Words,
     *   accounting_entries [{ obligation, fpa, object_code, account_code, debit,
     *   credit }] (up to 10 rows; row 11 is the TOTAL of the debits / credits),
     *   Box A: cert_officer1_name / _title (one signer), + cert_officer2_name /
     *          _title (a second co-signer, e.g. the Regional Manager),
     *   Box B (accountant's certification): MAIN — fmd_officer_name / _title
     *          (blank → the current FMD Department Manager) + accountant_name /
     *          _title; REGIONAL — accountant_name / _title alone,
     *   Box C: approving_officer / approver_title (REGIONAL route; MAIN leaves it blank),
     *   paper ('plain' | 'preprinted'), back_page (plain paper only; default true),
     *   part ('' default — the whole DV, the Originating office's print | 'FMD' | 'ACCOUNTING'): the same form (the DV
     *          form behind it on plain paper, the grid redrawn for more than 10 lines, exactly as the whole DV) with only that
     *          unit's own entries filled in (no back page; PART_FIELDS) —
     *            FMD:        the DV no., paying agency, claimant, TIN, Particulars with the deductions, the amount, the
     *                        OBLIGATION (the RFA no.) / F.P.A. / OBJECT CODE columns, Box B's "in the amount of ₱" and the
     *                        FMD Department Manager's name;
     *            ACCOUNTING: the Account Code / Debit / Credit rows + TOTAL and the accountant's name.
     *          The download is the data only (printed onto the Originating office's copy); with `preview` the form shows
     *          faded behind it (and previewPages() draws the on-screen images),
     *   preview (bool) — the on-screen preview, not the download (see part, previewPages()).
     *
     * More than the form holds (the voucher module allows any number of lines and any length): the box keeps what fits
     * and says "see attached", and an attachment page (after the front) lists everything —
     *   accounting entries > 10: rows 1–9, then row 10 "SEE ATTACHED" carrying the sum of the remaining debits / credits
     *     (the columns still add up to row 11's TOTAL);
     *   deductions > 12: rows 1–11, then row 12 "See attached" with the rest's sum (the total stays right);
     *   particulars longer than the box: its start + "... (see attached)".
     */
    /**
     * The form's Accounting Entries rows: GL codes only, one row per GL — a line posted to an SL account (the GL code
     * plus SL segments, e.g. 2-02-01-020-10 GSIS Consolidated Loan Payable, 2-99-99-992-12 NHA Housing Loan Payable)
     * prints as its GL (2-02-01-020, 2-99-99-992), and the lines of one GL are summed. A GL is the first four segments
     * of the code (x-xx-xx-xxx), used only when that account exists in the Chart of Accounts. Rows keep the order of
     * their first line (and that line's obligation). The form fits ENTRY_LINES of them, or GRID_MAX_LINES with the
     * redrawn grid (model()).
     */
    private static function entryRows(array $entries): array
    {
        $glOf = [];   // SL code → its GL code
        foreach ($entries as $e) {
            $code  = is_array($e) ? trim((string) ($e['account_code'] ?? '')) : '';
            $parts = explode('-', $code);
            if (count($parts) > 4) {
                $glOf[$code] = implode('-', array_slice($parts, 0, 4));
            }
        }
        if ($glOf) {
            try {
                $list  = implode(', ', array_map(static fn ($c) => App\QuotedValue($c, DataType::STRING, 'DB'), array_unique($glOf)));
                $found = array_column(App\ExecuteRows("SELECT account_code FROM fims.chart_of_accounts WHERE account_code IN ({$list})", 'DB') ?: [], 'account_code');
                $glOf  = array_filter($glOf, static fn ($gl) => in_array($gl, $found, true));
            } catch (\Throwable $ex) {
                App\LogError('DvPrintService::entryRows ' . $ex->getMessage());   // print the lines as they are
                $glOf = [];
            }
        }

        $rows = [];
        foreach ($entries as $e) {
            if (!is_array($e)) {
                continue;
            }
            $code = trim((string) ($e['account_code'] ?? ''));
            $gl   = $glOf[$code] ?? $code;
            // one row per GL and side: a GL both debited and credited (a PO / Contract DV: Dr Accounts Payable 1, Cr the vendor's
            // Accounts Payable — both SLs of 2-01-01-010) keeps a debit row and a credit row, not one row netting both columns
            $side = PrintService::amount($e['debit'] ?? $e['debit_amount'] ?? null) != 0.0 ? 'D' : 'C';
            $key  = $gl !== '' ? $gl . '|' . $side : '#' . count($rows);   // a line without an account stays its own row
            if (!isset($rows[$key])) {
                $rows[$key] = ['obligation' => $e['obligation'] ?? '', 'fpa' => $e['fpa'] ?? '', 'object_code' => $e['object_code'] ?? '',
                               'account_code' => $gl, 'debit' => 0.0, 'credit' => 0.0];
            }
            if (($rows[$key]['obligation'] ?? '') === '' && ($e['obligation'] ?? '') !== '') {
                $rows[$key]['obligation'] = $e['obligation'];
            }
            $rows[$key]['debit']  = round($rows[$key]['debit'] + PrintService::amount($e['debit'] ?? $e['debit_amount'] ?? null), 2);
            $rows[$key]['credit'] = round($rows[$key]['credit'] + PrintService::amount($e['credit'] ?? $e['credit_amount'] ?? null), 2);
        }

        return array_values($rows);
    }

    /** "GSIS (Payroll)" → "GSIS", "Other Payroll Deductions" → "Other Deductions" — fits the form's deduction labels. */
    private static function shortDeductionLabel(string $label): string
    {
        $label = trim((string) preg_replace('/\s*\(Payroll\)\s*/i', ' ', $label));

        return preg_replace('/^Other Payroll Deductions\b/i', 'Other Deductions', $label);
    }

    public function model(array $p): array
    {
        $t      = static fn (string $k) => PrintService::text($p[$k] ?? '');
        $fmt    = static fn (float $n) => number_format($n, 2);
        $fmtOpt = static fn (float $n) => $n > 0 ? number_format($n, 2) : '';
        $isMain = strtoupper($t('route') ?: 'MAIN') !== 'REGIONAL';
        $gross  = PrintService::amount($p['gross_amount'] ?? $p['amount'] ?? null);
        $oblig  = PrintService::amount($p['obligation_amount'] ?? null);
        $amount = $oblig > 0 ? $oblig : $gross;
        $two   = $t('cert_officer2_name') !== '';   // Box A with two co-signers

        $payee = $t('payee_name') . ($t('payee_address') !== '' ? ', ' . $t('payee_address') : '');

        $fmdName = $t('fmd_officer_name');
        if ($isMain && $fmdName === '') {
            $fmdName = PrintService::resolveSignatoryName('FMD Department Manager') ?? '';
        }
        // Box B's accountant (MAIN): as sent, else the Accounting Department Manager (by role, like the FMD's above)
        $acctName  = $t('accountant_name');
        $acctTitle = $t('accountant_title');
        if ($isMain && $acctName === '') {
            $acctName  = PrintService::resolveSignatoryName('Accounting Department Manager') ?? '';
            $acctTitle = $acctTitle ?: ($acctName !== '' ? 'Department Manager, Accounting' : '');
        }

        $fields = [
            'voucher_id'   => $t('voucher_number'),
            'AGENCY'       => $t('paying_agency') ?: 'NATIONAL HOUSING AUTHORITY - ' . ($isMain ? 'MAIN OFFICE' : 'REGIONAL OFFICE'),
            'PAYEE'        => $payee,
            'TIN'          => $t('payee_tin'),
            'PARTICULARS'  => self::fitParticulars(trim((string) ($p['particulars'] ?? ''))),
            // The DV's amount — what it charges to its RFA(s): the payload's obligation_amount (a payroll DV: gross + government
            // share, e.g. 598,415.00), else the gross. Printed in the AMOUNT column, Box B ("in the amount of") and Box C
            // ("Approved For" + Amount in Words).
            'AMOUNT'       => $amount > 0 ? $fmt($amount) : '',
            'AMOUNT_OBLIG' => $amount > 0 ? $fmt($amount) : '',
            'AMOUNT_NET'   => $amount > 0 ? $fmt($amount) : '',
            'AMOUNT_WORDS' => $amount > 0 ? $this->amountInWords($amount) : '',
            // Box A — one signer centred (SIGN_1), or two side by side (SIGN_7 / SIGN_8)
            'SIGN_1' => $two ? '' : $t('cert_officer1_name'), 'POS_1' => $two ? '' : $t('cert_officer1_title'),
            'SIGN_7' => $two ? $t('cert_officer1_name') : '', 'POS_7' => $two ? $t('cert_officer1_title') : '',
            'SIGN_8' => $two ? $t('cert_officer2_name') : '', 'POS_8' => $two ? $t('cert_officer2_title') : '',
            // Box B certification — MAIN: FMD officer + accountant; REGIONAL: the accountant (wider SIGN_6)
            'SIGN_2' => $isMain ? $fmdName : '', 'POS_2' => $isMain ? ($t('fmd_officer_title') ?: ($fmdName !== '' ? 'Department Manager, FMD' : '')) : '',
            'SIGN_3' => $isMain ? $acctName : '', 'POS_3' => $isMain ? $acctTitle : '',
            'SIGN_6' => $isMain ? '' : $t('accountant_name'), 'POS_6' => $isMain ? '' : $t('accountant_title'),
            // Box C — approving officer (REGIONAL route)
            'SIGN_4' => $isMain ? '' : $t('approving_officer'), 'POS_4' => $isMain ? '' : $t('approver_title'),
        ];

        $paper      = strtolower($t('paper')) === 'preprinted' ? 'preprinted' : 'plain';
        $part       = in_array(strtoupper($t('part')), self::PARTS, true) ? strtoupper($t('part')) : '';
        $entries    = self::entryRows(array_values(is_array($p['accounting_entries'] ?? null) ? $p['accounting_entries'] : []));
        $allEntries = $entries;
        $sumOf = static fn (array $rows, string $k) => round(array_sum(array_map(static fn ($e) => PrintService::amount($e[$k] ?? null), $rows)), 2);
        $seeAttached = static fn (array $rows, int $keep) => array_merge(array_slice($rows, 0, $keep - 1), [[
            'account_code' => 'SEE ATTACHED', 'debit' => $sumOf(array_slice($rows, $keep - 1), 'debit'), 'credit' => $sumOf(array_slice($rows, $keep - 1), 'credit'),
        ]]);
        $total = static fn () => ['account_code' => 'TOTAL', 'debit' => $sumOf($allEntries, 'debit'), 'credit' => $sumOf($allEntries, 'credit')];

        // Plain paper, more lines than the form's rows: the grid is redrawn with a row per line (gridOverlayPdf()) —
        // up to GRID_MAX_LINES + the TOTAL, past which the last row carries the rest ("SEE ATTACHED"). The row fields
        // stay empty. Pre-printed stock can't be redrawn, so it keeps the form's rows.
        $grid = null;
        if ($paper === 'plain' && count($allEntries) > self::ENTRY_LINES) {
            $grid    = count($allEntries) > self::GRID_MAX_LINES ? $seeAttached($allEntries, self::GRID_MAX_LINES) : $allEntries;
            $grid[]  = $total();
            $entries = [];
            // a part print's redrawn grid shows only that unit's columns: FMD the OBLIGATION, F.P.A. and OBJECT CODE, Accounting
            // the rest (account codes, amounts, TOTAL)
            if ($part === 'FMD') {
                $grid = array_map(static fn ($r) => ['obligation' => $r['obligation'] ?? '', 'fpa' => $r['fpa'] ?? '', 'object_code' => $r['object_code'] ?? ''], $grid);
            } elseif ($part === 'ACCOUNTING') {
                $grid = array_map(static fn ($r) => ['obligation' => '', 'fpa' => '', 'object_code' => ''] + $r, $grid);
            }
        }
        // Otherwise row 11 (the grid's last line) is the TOTAL, so the lines get ENTRY_LINES rows; more → the last of
        // those carries the rest — "SEE ATTACHED", their sums — and the attachment page lists every line.
        if ($grid === null && count($entries) > self::ENTRY_LINES) {
            $entries = $seeAttached($entries, self::ENTRY_LINES);
        }
        if ($grid === null && $allEntries) {
            $entries   = array_pad($entries, self::ENTRY_LINES, []);
            $entries[] = $total();
        }
        for ($i = 0; $i < self::ENTRY_ROWS; $i++) {
            $n = $i + 1;
            $e = $entries[$i] ?? [];
            $fields["OBLG_{$n}"]             = PrintService::text($e['obligation'] ?? '');
            $fields["OBLG_FPA_{$n}"]         = PrintService::text($e['fpa'] ?? '');
            $fields["OBJ_CODE_{$n}"]         = PrintService::text($e['object_code'] ?? '');
            $fields["acct_code_{$n}"]        = PrintService::text($e['account_code'] ?? '');
            $fields["acct_code_{$n}_debit"]  = $fmtOpt(PrintService::amount($e['debit'] ?? $e['debit_amount'] ?? null));
            $fields["acct_code_{$n}_credit"] = $fmtOpt(PrintService::amount($e['credit'] ?? $e['credit_amount'] ?? null));
        }

        $deductions = array_values(array_filter(array_map(static fn ($d) => [
            // the label column is narrow: the payroll deduction types print without their "(Payroll)" tag
            'label'  => self::shortDeductionLabel(PrintService::text($d['description'] ?? $d['label'] ?? '')) ?: 'Other Deduction',
            'amount' => PrintService::amount($d['amount'] ?? null),
        ], is_array($p['deductions'] ?? null) ? $p['deductions'] : []), static fn ($d) => $d['amount'] > 0));
        $shown = $deductions;
        if (count($deductions) > self::DEDUCTION_ROWS) {   // the last row carries the rest — "Others (see attached)", their sum
            $rest  = array_slice($deductions, self::DEDUCTION_ROWS - 1);
            $shown = array_merge(array_slice($deductions, 0, self::DEDUCTION_ROWS - 1),
                [['label' => 'See attached', 'amount' => array_sum(array_column($rest, 'amount'))]]);   // short: the label column is narrow
        }
        foreach ($shown as $i => $d) {
            $fields['DEDUC_' . ($i + 1)]     = $d['label'];
            $fields['DEDUC_AMT_' . ($i + 1)] = $fmt($d['amount']);
        }
        if ($deductions) {
            $total = isset($p['total_deductions']) && $p['total_deductions'] !== ''
                ? PrintService::amount($p['total_deductions'])
                : array_sum(array_column($deductions, 'amount'));
            $fields['DEDUC_13']    = 'Total Deductions';
            $fields['DEDUC_TOTAL'] = $fmt($total);
        } else {
            // dv_form.pdf's DEDUC_13 carries "Total Deductions" as its default value, and fdf() skips empty fields — a space
            // overwrites it, so a DV with no deductions prints no stray label
            $fields['DEDUC_13'] = ' ';
        }

        $number = $t('voucher_number');

        // the attachment page — only when something did not fit on the form
        $particulars     = trim(str_replace(["\r\n", "\r"], "\n", (string) ($p['particulars'] ?? '')));   // as fitParticulars() reads it
        $entriesOverflow = count($allEntries) > ($paper === 'plain' ? self::GRID_MAX_LINES : self::ENTRY_LINES);
        // a part print: only its own fields (PART_FIELDS) — every other one is dropped, and DEDUC_13 (the template's default
        // "Total Deductions") is blanked; the attachment page only for Accounting's lines that did not fit even the redrawn grid
        if ($part !== '') {
            $fields = array_filter($fields, static fn ($k) => (bool) preg_match(self::PART_FIELDS[$part], (string) $k), ARRAY_FILTER_USE_KEY);
            $fields['DEDUC_13'] ??= ' ';   // kept as filled when the part shows the deductions (FMD)
        }
        $annex = null;
        if ($part === 'FMD') {
            // FMD's print shows the header, Particulars and deductions too — what overflows those (a long Particulars, more
            // deductions than the rows) goes on the attachment page, without the entries
            if (($fields['PARTICULARS'] ?? '') !== $particulars || count($deductions) > self::DEDUCTION_ROWS) {
                $annex = ['entries_overflow' => false, 'voucher_number' => $number, 'payee' => $payee,
                          'particulars' => $particulars, 'entries' => [], 'deductions' => $deductions, 'gross' => $gross];
            }
        } elseif ($part === 'ACCOUNTING' && !$entriesOverflow) {
            // nothing of Accounting's print overflows onto an attachment page but its lines
        } elseif ($entriesOverflow || count($deductions) > self::DEDUCTION_ROWS || $fields['PARTICULARS'] !== $particulars) {
            $annex = [
                'entries_overflow' => $entriesOverflow,
                'voucher_number' => $number,
                'payee'          => $payee,
                'particulars'    => $particulars,
                'entries'        => array_map(static fn ($e) => [
                    'obligation'   => PrintService::text($e['obligation'] ?? ''),
                    'object_code'  => PrintService::text($e['object_code'] ?? ''),
                    'account_code' => PrintService::text($e['account_code'] ?? ''),
                    'debit'        => PrintService::amount($e['debit'] ?? $e['debit_amount'] ?? null),
                    'credit'       => PrintService::amount($e['credit'] ?? $e['credit_amount'] ?? null),
                ], $allEntries),
                'deductions'     => $deductions,
                'gross'          => $gross,
            ];
        }

        return [
            'annex'     => $annex,
            'grid'      => $grid,
            'fields'    => $fields,
            'paper'     => $paper,
            'part'      => $part,
            // the on-screen preview (print preview / DV view): a part print shows the form faded behind its entries; the
            // download leaves it out (pdf())
            'preview'   => in_array($p['preview'] ?? false, [true, 'true', 1, '1'], true),
            'back_page' => $paper === 'plain' && $part === '' && !in_array($p['back_page'] ?? true, [false, 'false', 0, '0'], true),
            'file_base' => ($number !== '' ? preg_replace('/[^A-Za-z0-9\-]/', '_', $number) : 'DV-DRAFT')
                . ($part === 'FMD' ? '_FMD' : ($part === 'ACCOUNTING' ? '_ACCOUNTING' : '')),
        ];
    }

    /** The filled DV as PDF bytes, or null (logged) when pdftk fails. */
    public function pdf(array $m): ?string
    {
        $dir  = PrintService::repoRoot() . '/_shared/template/';
        $form = $dir . ($m['paper'] === 'preprinted' ? self::FORM_PREPRINTED : self::FORM_PLAIN);
        if (!is_file($form) || ($m['paper'] === 'plain' && !is_file($dir . self::BACKGROUND))) {
            App\LogError('DvPrintService: template missing in ' . $dir);

            return null;
        }

        $tmp   = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dv_' . bin2hex(random_bytes(8));
        $files = ['fdf' => $tmp . '.fdf', 'filled' => $tmp . '_filled.pdf', 'front' => $tmp . '_front.pdf', 'out' => $tmp . '_out.pdf',
                  'form' => $tmp . '_form.pdf', 'background' => $tmp . '_bg.pdf', 'annex' => $tmp . '_annex.pdf',
                  'grid' => $tmp . '_grid.pdf', 'gridded' => $tmp . '_gridded.pdf',
                  'fade' => $tmp . '_fade.pdf', 'bg1' => $tmp . '_bg1.pdf', 'faded' => $tmp . '_faded.pdf'];
        try {
            // pdftk reads its inputs in many small reads — painfully slow on a mounted
            // folder (20 s+ per call in the Docker dev setup); local temp copies take < 1 s.
            if (!copy($form, $files['form']) || ($m['paper'] === 'plain' && !copy($dir . self::BACKGROUND, $files['background']))) {
                App\LogError('DvPrintService: could not copy the templates to ' . sys_get_temp_dir());

                return null;
            }
            file_put_contents($files['fdf'], $this->fdf($m['fields']));
            if (!$this->pdftk([$files['form'], 'fill_form', $files['fdf'], 'output', $files['filled'], 'flatten'])) {
                return null;
            }
            $result = $files['filled'];

            // a part print's download is its entries only — FMD / Accounting print them onto the originating office's printed DV,
            // like the RFA's "Part II only" (the form prints white); its on-screen preview shows the form faded to light grey.
            // `layer` (previewPages()): 'data' = the values only, 'form' = the form only (its model carries no values)
            $dataOnly = ($m['layer'] ?? '') === 'data' || (!empty($m['part']) && empty($m['preview']) && ($m['layer'] ?? '') !== 'form');
            if ($m['paper'] === 'plain' && $dataOnly) {
                // no background; a redrawn grid (more lines than the form's rows) still places the entries, its rules in white
                if (!empty($m['grid'])) {
                    $grid = $this->gridOverlayPdf($m['grid'], '#fff');
                    if ($grid === null || file_put_contents($files['grid'], $grid) === false
                        || !$this->pdftk([$files['filled'], 'stamp', $files['grid'], 'output', $files['gridded']])) {
                        return null;
                    }
                    $result = $files['gridded'];
                }
            } elseif ($m['paper'] === 'plain') {
                // the official form behind the values — a part print's preview faded to light grey, so only that unit's own
                // entries stand out in black
                $background = $files['background'];
                if (!empty($m['part'])) {
                    $fade = $this->fadeOverlayPdf();
                    if ($fade === null || file_put_contents($files['fade'], $fade) === false
                        || !$this->pdftk([$files['background'], 'cat', '1', 'output', $files['bg1']])
                        || !$this->pdftk([$files['bg1'], 'stamp', $files['fade'], 'output', $files['faded']])) {
                        return null;
                    }
                    $background = $files['faded'];
                }
                if (!$this->pdftk([$files['filled'], 'multibackground', $background, 'output', $files['front']])) {
                    return null;
                }
                $result = $files['front'];

                // more entry lines than the form's rows: the redrawn grid stamped over the form's own (light grey rules on a part print)
                if (!empty($m['grid'])) {
                    $grid = $this->gridOverlayPdf($m['grid'], !empty($m['part']) ? self::FADED_INK : '#000');
                    if ($grid === null || file_put_contents($files['grid'], $grid) === false
                        || !$this->pdftk([$files['front'], 'stamp', $files['grid'], 'output', $files['gridded']])) {
                        return null;
                    }
                    $result = $files['gridded'];
                }
            }

            // the pages: the front, the attachment (only when something did not fit), the back (plain paper, optional)
            $inputs = ['A=' . $result];
            $order  = ['A1'];
            if (!empty($m['annex'])) {
                $annex = $this->annexPdf($m['annex']);
                if ($annex === null || file_put_contents($files['annex'], $annex) === false) {
                    return null;
                }
                $inputs[] = 'C=' . $files['annex'];
                $order[]  = 'C';
            }
            if ($m['paper'] === 'plain' && $m['back_page']) {
                $inputs[] = 'B=' . $files['background'];
                $order[]  = 'B2';
            }
            if (count($order) > 1) {
                if (!$this->pdftk(array_merge($inputs, ['cat'], $order, ['output', $files['out']]))) {
                    return null;
                }
                $result = $files['out'];
            }

            $bytes = file_get_contents($result);

            return ($bytes === false || $bytes === '') ? null : $bytes;
        } finally {
            foreach ($files as $f) {
                @unlink($f);
            }
        }
    }

    /**
     * The on-screen preview (payload `preview`, PrintService::render()) as page images — like the RFA's HTML preview: no PDF
     * viewer controls, and the DV's own data stands out from the form. The form and the values are rendered apart (pdf() with
     * `layer` form / data), rasterised (Ghostscript) and laid together: the full DV's values in blue on the form (the RFA's
     * `.fill`), a part print's in black on a yellow highlight over the faded form (the RFA's "Part II only" `.ink`).
     * Pages: the front, then the attachment and the back as they print. Base64 PNGs, or null (logged) → the caller sends the PDF.
     */
    public function previewPages(array $m): ?array
    {
        if (!class_exists(\Imagick::class)) {
            return null;
        }
        $formM = array_merge($m, ['layer' => 'form', 'fields' => ['DEDUC_13' => ' '], 'annex' => null,
            'grid' => $m['grid'] ? array_map(static fn () => [], $m['grid']) : $m['grid']]);
        $dataM = array_merge($m, ['layer' => 'data', 'back_page' => false]);
        if ($m['paper'] !== 'plain') {   // pre-printed stock: the values are the whole print — shown as they print
            $formM = null;
        }
        $data = $this->pdf($dataM);
        $form = $formM ? $this->pdf($formM) : null;
        if ($data === null || ($formM && $form === null)) {
            return null;
        }
        $dataPages = $this->rasterize($data);
        $formPages = $form !== null ? $this->rasterize($form) : [];
        if (!$dataPages || ($formM && !$formPages)) {
            return null;
        }

        try {
            $pages = [];
            $front = new \Imagick();
            $front->readImageBlob($dataPages[0]);
            if ($formPages) {
                $sheet = new \Imagick();
                $sheet->readImageBlob($formPages[0]);
                $w = $sheet->getImageWidth();
                $h = $sheet->getImageHeight();
                // the values' ink as a mask: white where they print
                $ink = clone $front;
                $ink->transformImageColorspace(\Imagick::COLORSPACE_GRAY);
                $ink->negateImage(false);
                if (!empty($m['part'])) {
                    // a highlight behind each value (the ink spread a little, then hardened), multiplied in with the ink itself
                    $spread = clone $ink;
                    $spread->blurImage(0, self::PREVIEW_DPI / 30);
                    $spread->thresholdImage(0.02 * \Imagick::getQuantumRange()['quantumRangeLong']);
                    $mark = new \Imagick();
                    $mark->newImage($w, $h, new \ImagickPixel(self::PREVIEW_HIGHLIGHT), 'png');
                    $mark->compositeImage($spread, \Imagick::COMPOSITE_COPYOPACITY, 0, 0);
                    $paper = new \Imagick();
                    $paper->newImage($w, $h, new \ImagickPixel('#ffffff'), 'png');
                    $paper->compositeImage($mark, \Imagick::COMPOSITE_OVER, 0, 0);
                    $sheet->compositeImage($paper, \Imagick::COMPOSITE_MULTIPLY, 0, 0);
                    $sheet->compositeImage($front, \Imagick::COMPOSITE_MULTIPLY, 0, 0);
                } else {
                    // the values in blue over the form
                    $blue = new \Imagick();
                    $blue->newImage($w, $h, new \ImagickPixel(self::PREVIEW_INK), 'png');
                    $blue->compositeImage($ink, \Imagick::COMPOSITE_COPYOPACITY, 0, 0);
                    $sheet->compositeImage($blue, \Imagick::COMPOSITE_OVER, 0, 0);
                }
                $sheet->setImageFormat('png');
                $front = $sheet;
            }
            $pages[] = base64_encode($front->getImageBlob());
            foreach (array_slice($dataPages, 1) as $p) {   // the attachment page(s)
                $pages[] = base64_encode($p);
            }
            foreach (array_slice($formPages, 1) as $p) {   // the back
                $pages[] = base64_encode($p);
            }

            return $pages;
        } catch (\Throwable $ex) {
            App\LogError('DvPrintService::previewPages ' . $ex->getMessage());

            return null;
        }
    }

    /** A PDF's pages as PNG bytes (Ghostscript, PREVIEW_DPI), or [] (logged). */
    private function rasterize(string $pdf): array
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dvpv_' . bin2hex(random_bytes(8));
        $in  = $tmp . '.pdf';
        try {
            if (file_put_contents($in, $pdf) === false) {
                return [];
            }
            $cmd = 'gs -q -dNOPAUSE -dBATCH -dSAFER -sDEVICE=png16m -dTextAlphaBits=4 -dGraphicsAlphaBits=4 -r' . self::PREVIEW_DPI
                . ' -sOutputFile=' . escapeshellarg($tmp . '_%d.png') . ' ' . escapeshellarg($in) . ' 2>&1';
            exec($cmd, $out, $code);
            $pages = [];
            for ($i = 1; is_file($tmp . "_{$i}.png"); $i++) {
                $pages[] = (string) file_get_contents($tmp . "_{$i}.png");
            }
            if ($code !== 0 || !$pages) {
                App\LogError('DvPrintService: gs failed: ' . implode(' ', $out));
            }

            return $code === 0 ? $pages : [];
        } finally {
            foreach (glob($tmp . '*') ?: [] as $f) {
                @unlink($f);
            }
        }
    }

    /**
     * The Particulars box's text: as typed when it fits, else its start (cut at a word) + "... (see attached)" — the full
     * text then prints on the attachment page. "Fits" is measured, not counted: the box (dv_form.pdf's PARTICULARS field,
     * 460 pt wide, Helvetica 10 pt) shows PARTICULARS_LINES lines, so the text is word-wrapped with Helvetica's widths and
     * every typed line break starts a new line. Anything past the last line would be clipped silently when the form is
     * flattened — e.g. six short typed lines, far under any character limit.
     */
    private static function fitParticulars(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        $more = '... (see attached)';   // ASCII dots: the form's font has no "…"
        if (mb_strlen($text) <= self::PARTICULARS_MAX && self::wrapParticulars($text) !== null) {
            return $text;
        }
        // the longest start (at a word) that still fits with the "see attached" note after it
        $words = preg_split('/(?<=\s)/u', mb_substr($text, 0, self::PARTICULARS_MAX), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        while ($words) {
            array_pop($words);
            $cut = rtrim(implode('', $words), " \n,;:-");
            if ($cut !== '' && self::wrapParticulars($cut . $more) !== null) {
                return $cut . $more;
            }
        }

        return $more;
    }

    /**
     * Word-wraps $text the way the Particulars box does; returns its lines, or null when they are more than the box shows.
     * Widths are Helvetica's (1/1000 em) at the field's 10 pt, against its width less the field's padding.
     */
    private static function wrapParticulars(string $text): ?array
    {
        $maxWidth = self::PARTICULARS_WIDTH_PT;
        $width    = static function (string $s): float {
            static $w = [' ' => 278, '!' => 278, '"' => 355, '#' => 556, '$' => 556, '%' => 889, '&' => 667, "'" => 191, '(' => 333,
                ')' => 333, '*' => 389, '+' => 584, ',' => 278, '-' => 333, '.' => 278, '/' => 278, ':' => 278, ';' => 278, '<' => 584,
                '=' => 584, '>' => 584, '?' => 556, '@' => 1015, 'A' => 667, 'B' => 667, 'C' => 722, 'D' => 722, 'E' => 667, 'F' => 611,
                'G' => 778, 'H' => 722, 'I' => 278, 'J' => 500, 'K' => 667, 'L' => 556, 'M' => 833, 'N' => 722, 'O' => 778, 'P' => 667,
                'Q' => 778, 'R' => 722, 'S' => 667, 'T' => 611, 'U' => 722, 'V' => 667, 'W' => 944, 'X' => 667, 'Y' => 667, 'Z' => 611,
                '[' => 278, '\\' => 278, ']' => 278, '_' => 556, 'a' => 556, 'b' => 556, 'c' => 500, 'd' => 556, 'e' => 556, 'f' => 278,
                'g' => 556, 'h' => 556, 'i' => 222, 'j' => 222, 'k' => 500, 'l' => 222, 'm' => 833, 'n' => 556, 'o' => 556, 'p' => 556,
                'q' => 556, 'r' => 333, 's' => 500, 't' => 278, 'u' => 556, 'v' => 500, 'w' => 722, 'x' => 500, 'y' => 500, 'z' => 500];
            $sum = 0;
            foreach (mb_str_split($s) as $ch) {
                $sum += $w[$ch] ?? 556;   // digits and anything else: Helvetica's figure width
            }

            return $sum * self::PARTICULARS_FONT_PT / 1000;
        };

        $lines = [];
        foreach (explode("\n", $text) as $para) {
            $line = '';
            foreach (preg_split('/ +/', trim($para)) ?: [''] as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $width($try) > $maxWidth) {
                    $lines[] = $line;
                    $line    = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
            if (count($lines) > self::PARTICULARS_LINES) {
                return null;
            }
        }

        return $lines;
    }

    /**
     * The Accounting Entries grid redrawn for more lines than the form's rows (legal page, Dompdf, stamped over the
     * filled form): the scanned grid's insides are blanked — its column headers and outer border stay — and the same
     * space is ruled into one row per line plus the TOTAL, with the form's column lines, the text sized to the rows.
     */
    private function gridOverlayPdf(array $rows, string $ruleColor = '#000'): ?string
    {
        $e      = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $money  = static fn ($v) => (float) $v != 0.0 ? number_format((float) $v, 2) : '';
        $pageH  = 1008.0;                                  // legal, in points
        $top    = $pageH - self::GRID_TOP;                 // CSS top of the grid (from the page's top edge)
        $height = self::GRID_TOP - self::GRID_BOTTOM;
        $rowH   = $height / count($rows);
        $font   = max(5.5, min(8.0, $rowH * 0.68));
        $edges  = array_merge([self::GRID_LEFT], self::GRID_COLUMNS, [self::GRID_RIGHT]);
        $align  = ['center', 'center', 'center', 'center', 'right', 'right'];
        $box    = static fn (float $l, float $t, float $w, float $h, string $extra = '') =>
            sprintf('<div style="position:absolute;left:%.2fpt;top:%.2fpt;width:%.2fpt;height:%.2fpt;%s"></div>', $l, $t, $w, $h, $extra);

        // blank the scanned rows (keep the header line above and the bottom line below), then rule the new grid
        $html = $box(self::GRID_LEFT, $top + 0.3, self::GRID_RIGHT - self::GRID_LEFT, $height - 0.9, 'background:#fff;');
        for ($k = 1; $k < count($rows); $k++) {
            $html .= $box(self::GRID_LEFT, $top + $k * $rowH - 0.3, self::GRID_RIGHT - self::GRID_LEFT, 0.6, "background:{$ruleColor};");
        }
        foreach (self::GRID_COLUMNS as $x) {
            $html .= $box($x - 0.35, $top, 0.7, $height, "background:{$ruleColor};");
        }
        foreach (array_values($rows) as $i => $r) {
            $cells = [$r['obligation'] ?? '', $r['fpa'] ?? '', $r['object_code'] ?? '', $r['account_code'] ?? '',
                      $money($r['debit'] ?? 0), $money($r['credit'] ?? 0)];
            $bold  = ($r['account_code'] ?? '') === 'TOTAL' ? 'font-weight:bold;' : '';
            foreach ($cells as $c => $text) {
                if ((string) $text === '') {
                    continue;
                }
                $html .= sprintf(
                    '<div style="position:absolute;left:%.2fpt;top:%.2fpt;width:%.2fpt;height:%.2fpt;line-height:%.2fpt;font-size:%.2fpt;'
                    . 'text-align:%s;white-space:nowrap;overflow:hidden;%s">%s</div>',
                    $edges[$c] + 2, $top + $i * $rowH, $edges[$c + 1] - $edges[$c] - 4, $rowH, $rowH, $font, $align[$c], $bold, $e($text)
                );
            }
        }
        $doc = '<!doctype html><html><head><meta charset="utf-8"><style>@page{size:legal portrait;margin:0;}'
            . 'body{margin:0;font-family:Helvetica,Arial,sans-serif;color:#000;}</style></head><body>' . $html . '</body></html>';
        try {
            $options = new \Dompdf\Options();
            $options->set('isRemoteEnabled', false);
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($doc, 'UTF-8');
            $dompdf->setPaper('legal', 'portrait');
            $dompdf->render();

            return $dompdf->output();
        } catch (\Throwable $ex) {
            App\LogError('DvPrintService::gridOverlayPdf ' . $ex->getMessage());

            return null;
        }
    }

    /**
     * A legal page of translucent white (Dompdf), stamped over the form's background for a part print: the form shows light grey
     * — still there to read, like the RFA's "Part II only" — and the unit's own entries, filled on top, stay black.
     */
    private function fadeOverlayPdf(): ?string
    {
        $doc = '<!doctype html><html><head><meta charset="utf-8"><style>@page{size:legal portrait;margin:0;}body{margin:0;}</style></head><body>'
            . '<div style="position:absolute;left:0;top:0;width:612pt;height:1008pt;background:#fff;opacity:' . self::FADE_OPACITY . ';"></div></body></html>';
        try {
            $options = new \Dompdf\Options();
            $options->set('isRemoteEnabled', false);
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($doc, 'UTF-8');
            $dompdf->setPaper('legal', 'portrait');
            $dompdf->render();

            return $dompdf->output();
        } catch (\Throwable $ex) {
            App\LogError('DvPrintService::fadeOverlayPdf ' . $ex->getMessage());

            return null;
        }
    }

    /**
     * The attachment page (legal, Dompdf): everything the form could not hold — the full Particulars, every accounting
     * entry with its totals, every deduction with the total — headed by the voucher number and payee.
     */
    private function annexPdf(array $a): ?string
    {
        $e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $money = static fn (float $v) => $v != 0 ? number_format($v, 2) : '';
        $html  = '<p class="t">DISBURSEMENT VOUCHER — ATTACHMENT</p>'
            . '<table class="h"><tr><td><b>Voucher No.:</b> ' . $e($a['voucher_number']) . '</td></tr>'
            . '<tr><td><b>Payee:</b> ' . $e($a['payee']) . '</td></tr></table>';
        if ($a['particulars'] !== '') {
            $html .= '<p class="s">PARTICULARS OF PAYMENT</p><p class="part">' . nl2br($e($a['particulars']), false) . '</p>';
        }
        if (!empty($a['entries_overflow'])) {
            $rows = '';
            $dr = $cr = 0.0;
            foreach ($a['entries'] as $x) {
                $dr += $x['debit'];
                $cr += $x['credit'];
                $rows .= '<tr><td>' . $e($x['obligation']) . '</td><td>' . $e($x['object_code']) . '</td><td class="c">' . $e($x['account_code'])
                    . '</td><td class="r">' . $money($x['debit']) . '</td><td class="r">' . $money($x['credit']) . '</td></tr>';
            }
            $html .= '<p class="s">ACCOUNTING ENTRIES</p><table class="g"><tr><th style="width:30%;">Obligation</th><th style="width:16%;">Object Code</th>'
                . '<th style="width:18%;">Account Code</th><th style="width:18%;">Debit</th><th style="width:18%;">Credit</th></tr>' . $rows
                . '<tr class="tot"><td colspan="3" class="r">TOTAL</td><td class="r">' . number_format($dr, 2) . '</td><td class="r">' . number_format($cr, 2) . '</td></tr></table>';
        }
        if (count($a['deductions']) > self::DEDUCTION_ROWS) {
            $rows = '';
            foreach ($a['deductions'] as $d) {
                $rows .= '<tr><td>' . $e($d['label']) . '</td><td class="r">' . number_format($d['amount'], 2) . '</td></tr>';
            }
            $html .= '<p class="s">DEDUCTIONS</p><table class="g"><tr><th style="width:70%;">Deduction</th><th style="width:30%;">Amount</th></tr>' . $rows
                . '<tr class="tot"><td class="r">Total Deductions</td><td class="r">' . number_format(array_sum(array_column($a['deductions'], 'amount')), 2) . '</td></tr></table>';
        }
        $doc = '<!doctype html><html><head><meta charset="utf-8"><style>'
            . '@page{size:legal portrait;margin:54pt 54pt;}body{font-family:Helvetica,Arial,sans-serif;font-size:10pt;color:#000;}'
            . '.t{font-size:13pt;font-weight:bold;text-align:center;margin:0 0 12pt;}.s{font-weight:bold;margin:14pt 0 4pt;}'
            . '.h{border-collapse:collapse;width:100%;}.h td{padding:1pt 0;}.part{text-align:justify;line-height:1.35;margin:0;}'
            . '.g{border-collapse:collapse;width:100%;}.g th,.g td{border:.75pt solid #000;padding:3pt 5pt;vertical-align:top;}'
            . '.g th{background:#eee;}.c{text-align:center;}.r{text-align:right;white-space:nowrap;}.tot td{font-weight:bold;}'
            . '</style></head><body>' . $html . '</body></html>';
        try {
            $options = new \Dompdf\Options();
            $options->set('isRemoteEnabled', false);
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($doc, 'UTF-8');
            $dompdf->setPaper('legal', 'portrait');
            $dompdf->render();

            return $dompdf->output();
        } catch (\Throwable $ex) {
            App\LogError('DvPrintService::annexPdf ' . $ex->getMessage());

            return null;
        }
    }

    /** Runs pdftk with the given arguments; false (logged) on failure. */
    private function pdftk(array $args): bool
    {
        $bin = getenv('PDFTK_PATH') ?: (strncasecmp(PHP_OS, 'WIN', 3) === 0 ? 'C:/Program Files (x86)/PDFtk Server/bin/pdftk.exe' : 'pdftk');
        exec(escapeshellarg($bin) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            App\LogError('DvPrintService: pdftk ' . ($args[1] ?? '') . ' failed: ' . implode(' ', $out));

            return false;
        }

        return true;
    }

    /**
     * FDF for pdftk fill_form — plain "(…)" strings in PDFDocEncoding, as the old
     * REGIONAL / ACCOUNTING generators (UTF-16 hex strings leave pdftk-java's
     * multiline fields blank). Text is converted to Windows-1252; "₱" → "P".
     */
    private function fdf(array $fields): string
    {
        $lines = [];
        foreach ($fields as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $value = str_replace('₱', 'P', (string) $value);
            $value = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $value) ?: $value;
            $esc   = static fn ($v) => str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $v);
            $lines[] = '<< /T (' . $esc($name) . ') /V (' . $esc($value) . ') >>';
        }

        return "%FDF-1.2\n1 0 obj\n<< /FDF << /Fields [\n" . implode("\n", $lines)
            . "\n] >> >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    /** "EIGHTY THOUSAND PESOS ONLY." / "… PESOS AND TWENTY-FIVE/100 ONLY." — the old REGIONAL DV wording. */
    private function amountInWords(float $amount): string
    {
        $cents = (int) round(abs($amount) * 100);
        $pesos = intdiv($cents, 100);
        $words = preg_replace('/\s+Pesos$/', '', PrintService::amountInWords((float) $pesos));
        $c     = $cents % 100;
        $centWords = '';
        if ($c > 0) {
            $centWords = preg_replace('/\s+Pesos$/', '', PrintService::amountInWords((float) $c));
        }

        return strtoupper($words . ' Peso' . ($pesos !== 1 ? 's' : '') . ($c > 0 ? ' and ' . $centWords . '/100' : '') . ' Only.');
    }
}
