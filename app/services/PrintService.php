<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

require_once dirname(__DIR__, 2) . '/_shared/DocumentBranding.php';

/**
 * Printed forms — the shared print pipeline Pfor every form (CBA, CAF, RFA, LAA, …).
 *
 * Each form is its own service with the wording and layout: model() (every
 * printed word, from the payload) and html() (preview + PDF) — CbaPrintService,
 * CafPrintService, RfaPrintService, LaaPrintService. They are registered in self::DOCS; this class
 * runs them and renders the result, so the preview, PDF and DOCX can never drift:
 *   html → <Form>PrintService::html()              shown in the print preview
 *                                                   (app/pages/readone/print-preview-readone.php)
 *   pdf  → the same HTML rendered by Dompdf (GlobalService::renderPdf(), generic — not form-specific)
 *   docx → scripts/gen_<form>_docx.js (Node + the docx npm package), from the model
 *
 * The letterhead (header items + footer line) comes from LetterheadLayoutService
 * (edited per print in the preview, or the saved default), else the built-in banner
 * via _shared/DocumentBranding.php / _shared/docx-branding.js.
 *
 * The static helpers below (money, amountInWords, signatory lookup, header CSS, …)
 * are shared by the form services — called as PrintService::money(...) (not
 * inherited: services load alphabetically, so a base class would load too late).
 *
 * Routes: app/routes/print.php. Docs: system_docs/modules/PRINT-FORMS.md.
 */
class PrintService
{
    public const BRAND_SYSTEM   = 'FMD';

    // Built-in letterhead banner (under _shared/images/), printed when no layout
    // is edited or saved; scripts/gen_*_docx.js read the same file.
    private const BANNER = 'letterhead/nha-letterhead-banner.png';
    // Roles the resolve-signatory endpoint may look up.
    public const SIGNATORY_ROLES = ['FMD Department Manager'];
    public const FORMATS = ['html', 'pdf', 'docx'];
    // Printed when nobody holds the FMD Department Manager role (old FMD default).
    private const DEFAULT_SIGNATORY_NAME  = 'CYNTHIA FLORENCE T. CARIAGA';
    private const DEFAULT_SIGNATORY_TITLE = "Department Manager\nFinancial Management Department";
    private const MIME = [
        'pdf'  => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    // Printed forms: the service that builds each one (model() + html()), its DOCX
    // generator (scripts/), paper (+ 'orientation', default portrait — a form whose layout depends on its data, like the
    // Balance Sheet, sets `orientation` in its model instead, which wins) and PDF font.
    // Add a new form here.
    public const DOCS = [
        'CBA' => ['service' => CbaPrintService::class, 'script' => 'gen_cba_docx.js', 'paper' => 'A4',    'font' => 'Times-Roman'],
        'CAF' => ['service' => CafPrintService::class, 'script' => 'gen_cba_docx.js', 'paper' => 'A4',    'font' => 'Times-Roman'],   // the CBA's layout
        'RFA' => ['service' => RfaPrintService::class, 'script' => 'gen_rfa_docx.js', 'paper' => 'legal', 'font' => 'Helvetica'],
        'LAA' => ['service' => LaaPrintService::class, 'script' => 'gen_laa_docx.js', 'paper' => 'A4',    'font' => 'Helvetica'],
        'LAAREQ' => ['service' => LaaRequestPrintService::class, 'script' => 'gen_laareq_docx.js', 'paper' => 'letter', 'font' => 'Helvetica'],   // regional memo
        'PO'  => ['service' => PurchaseOrderPrintService::class, 'script' => 'gen_po_docx.js', 'paper' => 'legal', 'font' => 'Times-Roman'],
        'PR'  => ['service' => PurchaseRequestPrintService::class, 'script' => 'gen_pr_docx.js', 'paper' => 'legal', 'font' => 'Times-Roman'],
        'IAR' => ['service' => IarPrintService::class, 'script' => 'gen_iar_docx.js', 'paper' => 'letter', 'font' => 'Times-Roman'],
        'LV'  => ['service' => LvPrintService::class, 'script' => 'gen_lv_docx.js', 'paper' => 'legal', 'font' => 'Times-Roman'],
        'JEV' => ['service' => JevPrintService::class, 'script' => 'gen_jev_docx.js', 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],
        'GL'  => ['service' => GeneralLedgerPrintService::class, 'script' => 'gen_gl_docx.js', 'paper' => 'letter', 'font' => 'Helvetica'],   // NHA Form No. 11: one GL account, one book, one year — monthly summary per journal
        'SL'  => ['service' => SubsidiaryLedgerPrintService::class, 'script' => 'gen_sl_docx.js', 'paper' => 'letter', 'font' => 'Times-Roman'],   // Subsidiary Ledger: a sheet per SL (every posting)
        'BS'  => ['service' => BalanceSheetPrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Balance Sheet — html / pdf only; the view's columns decide portrait / landscape; payload { lines, columns, rows, fiscal_yr, view }
        'IS'  => ['service' => IncomeStatementPrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Income Statement — the Balance Sheet's layout (html / pdf only; orientation from the model); payload { lines, columns, rows, fiscal_yr, view }
        'SC'  => ['service' => StatementOfChangesPrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Statement of Changes in Net Assets/Equity — the Balance Sheet's layout (html / pdf only); payload { lines, columns, rows, fiscal_yr }
        'CF'  => ['service' => CashFlowPrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Statement of Cash Flows — the Balance Sheet's layout with a blank Note column (html / pdf only); payload { lines, columns, rows, fiscal_yr }
        'TB'  => ['service' => TrialBalancePrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Trial Balance report — html / pdf only (no 'script' = no DOCX), payload { rows, as_of, book_name, fiscal_yr }
        'RLIST' => ['service' => RemittanceListPrintService::class, 'paper' => 'legal', 'font' => 'Helvetica'],   // Remittance List — the Schedule of Internal Revenue Taxes Withheld (landscape) or the alphalist attached to the BIR return (portrait); html / pdf only; payload { kind: schedule|alphalist, form, tax_name, period, period_label, signers, columns+funds | agent+rows+total } (what GET /remittance-list/schedule | alphalist return)
        'FAR1' => ['service' => FarPrintService::class, 'paper' => 'legal', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // FAR No. 1 (DBM) — html / pdf only; payload { fiscal_year, rows } (the rows GET /far_report/far1 returns)
        'FAR1A' => ['service' => Far1aPrintService::class, 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // FAR No. 1-A (DBM) — html / pdf only; payload { fiscal_year, groups } (the object-class groups GET /far_report/far1a returns)
        'FAR3' => ['service' => Far3PrintService::class, 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // FAR No. 3 (DBM) — html / pdf only; payload { as_of, rows } (the unpaid RFA / LAA rows GET /far_report/far3 returns)
        'FAR4' => ['service' => Far4PrintService::class, 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // FAR No. 4 (DBM) — html / pdf only; payload { fiscal_year, month, rows, summary } (what GET /far_report/far4p returns)
        'FAR5' => ['service' => Far5PrintService::class, 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // FAR No. 5 (DBM) — html / pdf only; payload { fiscal_year, quarter, unit, rows [{ key, target, q }], deposits { btr, agdb } } (what GET /far_report/far5 returns + the typed targets)
        'SOF' => ['service' => StatusOfFundPrintService::class, 'paper' => 'A4', 'font' => 'Helvetica'],   // Status of Funds of one SARO (the client's `for print` sheet) — PDF only on the page (html also works, no DOCX); payload { saro, ncas, obligations, rc_name, as_of, note }; Excel: POST /print/sof/excel (StatusOfFundPrintService::xlsx)
        'DUE' => ['service' => DueAccountsPayablePrintService::class, 'paper' => 'A4', 'orientation' => 'landscape', 'font' => 'Helvetica'],   // List of Due and Demandable Accounts Payable of one SARO (the DUE tab of the client's per-SARO workbooks; the Status of Funds page's second report) — html / pdf, no DOCX; payload as SOF's (saro, obligations, rc_name, as_of, unit, note); Excel: POST /print/due/excel (DueAccountsPayablePrintService::xlsx)
        'FTLA' => ['service' => FtlaPrintService::class, 'script' => 'gen_ftla_docx.js', 'paper' => 'A4', 'font' => 'Helvetica'],
        'FTLAREQ' => ['service' => FtlaRequestPrintService::class, 'script' => 'gen_laareq_docx.js', 'paper' => 'letter', 'font' => 'Helvetica'],   // the LAA release request's memo layout
        'CFA' => ['service' => CfaPrintService::class, 'script' => 'gen_laareq_docx.js', 'paper' => 'A4', 'font' => 'Helvetica'],   // funding-request memo, the shared memo layout
        'MEMO' => ['service' => MemoRequestPrintService::class, 'script' => 'gen_laareq_docx.js', 'paper' => 'A4', 'font' => 'Helvetica'],   // the originating unit's memo request (non-FMD), the shared memo layout        // PDF-only forms ('pdf_only'): an official PDF form filled by the service's own
        // pdf() — no HTML / DOCX layout and no letterhead (the form has its own).
        'DV'  => ['service' => DvPrintService::class, 'pdf_only' => true, 'preview_html' => DvHtmlService::class],   // the on-screen preview is the form as HTML (DvHtmlService); the download is the filled PDF
        'BIR2307' => ['service' => Bir2307PrintService::class, 'pdf_only' => true],   // a DV's Certificate of Creditable Tax Withheld at Source — payload { dv_id }
        'BIR2316' => ['service' => Bir2316PrintService::class, 'pdf_only' => true],
        'BIR1601C' => ['service' => Bir1601cPrintService::class, 'pdf_only' => true],
        'BIR0619E' => ['service' => Bir0619ePrintService::class, 'pdf_only' => true],
        'BIR1600PT' => ['service' => Bir1600ptPrintService::class, 'pdf_only' => true],   // the monthly return of percentage taxes withheld (Remittance List) — payload { fiscal_yr, month }   // the monthly remittance form of EWT (Remittance List) — payload { fiscal_yr, month }
        'BIR1600VT' => ['service' => Bir1600vtPrintService::class, 'pdf_only' => true],   // the monthly return of value-added tax withheld (Remittance List) — payload { fiscal_yr, month }
        'BIR1601EQ' => ['service' => Bir1601eqPrintService::class, 'pdf_only' => true],
        'BIR1604E' => ['service' => Bir1604ePrintService::class, 'pdf_only' => true],   // the annual information return of EWT (Remittance List) — payload { fiscal_yr }; alphalist (Schedule 3): POST /print/bir1604e/excel   // the quarterly return of expanded withholding tax (Remittance List, a quarter's 3rd month) — payload { fiscal_yr, month }
        'BIR1604C' => ['service' => Bir1604cPrintService::class, 'pdf_only' => true],   // the annual information return of taxes withheld on compensation — payload { fiscal_yr }; alphalist (Schedule 1): POST /print/bir1604c/excel   // the monthly return of taxes withheld on compensation — payload { fiscal_yr, month }   // an employee's Certificate of Compensation Payment / Tax Withheld — payload { fiscal_yr, employee_id }
        'ANNUALWS' => ['service' => AnnualizationPrintService::class, 'pdf_only' => true],   // an employee's annualization worksheet (client template) — payload { fiscal_yr, employee_id }; Excel: POST /print/annualws/excel
        'GCG' => ['service' => GcgReportPrintService::class, 'pdf_only' => true],   // GCG Quarterly Report (client template GCG_Quarterly_Template_Preview.xlsx) — payload { fiscal_yr, period Q1–Q4 }; Excel: POST /print/gcg/excel
    ];

    public static function isDocument(string $doc): bool
    {
        return isset(self::DOCS[strtoupper($doc)]);
    }

    // ═════════════════════════════════════════════════════════════════════════
    // Entry point
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * Print one form from a payload: letterhead → model → html | pdf | docx.
     *
     * $doc     CBA | CAF | RFA | LAA (self::DOCS); payload fields are documented
     *          on each form's model() (CbaPrintService, CafPrintService, RfaPrintService,
     *          LaaPrintService).
     * Letterhead: payload `letterhead` (the header items + footer_text as edited in
     *          the print preview — THIS print only), else the saved default for the
     *          document (fims.letterhead_layout), else the built-in NHA banner.
     *
     * Returns ['success' => true, 'html'] for html, or
     * ['success' => true, 'filename', 'mime', 'data' => base64] for pdf / docx.
     */
    public function print(string $doc, array $payload, string $format): array
    {
        $doc    = strtoupper(trim($doc));
        $format = strtolower(trim($format));
        if (!self::isDocument($doc)) {
            return ['success' => false, 'message' => 'Unknown document: ' . $doc . '.', 'httpCode' => 404];
        }
        if (!in_array($format, self::FORMATS, true)) {
            return ['success' => false, 'message' => 'format must be html, pdf or docx.', 'httpCode' => 400];
        }

        $cfg = self::DOCS[$doc];
        if (!empty($cfg['pdf_only']) && $format !== 'pdf') {
            return ['success' => false, 'message' => 'The ' . $doc . ' prints as PDF only.', 'httpCode' => 400];
        }
        if ($format === 'docx' && empty($cfg['script'])) {   // a form registered without a DOCX generator
            return ['success' => false, 'message' => 'The ' . $doc . ' has no DOCX version (HTML or PDF only).', 'httpCode' => 400];
        }
        try {
            $model = $this->model($doc, $payload);
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'httpCode' => 400];   // invalid letterhead
        }

        if (!empty($cfg['pdf_only'])) {
            // the on-screen preview (payload `preview`) of a form that draws one as HTML (DvHtmlService): `html` — a whole page,
            // with no PDF viewer and nothing to rasterise — instead of the PDF
            if (!empty($model['preview']) && !empty($cfg['preview_html'])) {
                return ['success' => true, 'filename' => $model['file_base'] . '.html', 'mime' => 'text/html',
                        'html' => (new $cfg['preview_html']())->html($model, new $cfg['service']())];
            }
            $bytes = (new $cfg['service']())->pdf($model);

            return $bytes === null
                ? ['success' => false, 'message' => 'PDF generation failed.', 'httpCode' => 500]
                : ['success' => true, 'filename' => $model['file_base'] . '.pdf', 'mime' => self::MIME['pdf'], 'data' => base64_encode($bytes)];
        }

        if ($format === 'html') {
            return ['success' => true, 'html' => $this->html($doc, $model, 'screen')];
        }

        $bytes = $format === 'pdf'
            ? GlobalService::renderPdf($this->html($doc, $model, 'print'), $cfg['paper'], $cfg['font'], $model['orientation'] ?? $cfg['orientation'] ?? 'portrait',
                $model['pdf_running_header'] ?? null)
            : self::renderDocx($cfg['script'], $model);
        if ($bytes === null) {
            return ['success' => false, 'message' => strtoupper($format) . ' generation failed.', 'httpCode' => 500];
        }

        return [
            'success'  => true,
            'filename' => $model['file_base'] . '.' . $format,
            'mime'     => self::MIME[$format],
            'data'     => base64_encode($bytes),
        ];
    }

    /**
     * The form's model with its letterhead: header_parts (null → the built-in
     * banner) and footer_text. This is also what the DOCX generator receives.
     * Throws InvalidArgumentException for an invalid payload `letterhead`.
     */
    public function model(string $doc, array $payload): array
    {
        $doc = strtoupper($doc);
        $cfg = self::DOCS[$doc];
        if (!empty($cfg['pdf_only'])) {
            return (new $cfg['service']())->model($payload);   // official form — no letterhead
        }

        $model = (new $cfg['service']())->model($payload);

        // Forms with their own printed title block (PO, IAR, LV, JEV — not in
        // LetterheadLayoutService::DOCUMENTS): no header, no footer, not editable.
        if (!LetterheadLayoutService::isDocument($doc)) {
            $model['header_parts'] = [];
            $model['footer_text']  = '';

            return $model;
        }

        $letterheads = new LetterheadLayoutService();
        $layout = is_array($payload['letterhead'] ?? null)
            ? $letterheads->normalize($payload['letterhead'])
            : $letterheads->saved($doc);

        // Rebuild the branding mirror from the DB if it's missing (fresh deploy).
        \DocumentBranding::ensurePublished(fn (string $sql) => App\ExecuteRows($sql, 'DB'));

        $model['header_parts'] = $layout ? $letterheads->toParts($layout) : null;
        $model['footer_text']  = LetterheadLayoutService::hasFooter($doc)
            ? ($layout['footer_text'] ?? LetterheadLayoutService::DEFAULT_FOOTER_TEXT)
            : '';

        return $model;
    }

    /** The form's HTML: $media 'screen' (preview sheet) or 'print' (the page Dompdf renders). */
    public function html(string $doc, array $model, string $media = 'screen'): string
    {
        $cfg = self::DOCS[strtoupper($doc)];

        // Typed text can hold a long run with no spaces (a reference, a URL, test input): the form's
        // textarea wraps it anywhere, but HTML / Dompdf only break at spaces, so it would run off the
        // page. Every form may break such a word at the edge (Word already does in the DOCX).
        return str_replace('</style>', self::WRAP_LONG_WORDS_CSS . '</style>', (new $cfg['service']())->html($model, $media));
    }

    private const WRAP_LONG_WORDS_CSS = 'body,p,div,td,th,span{word-wrap:break-word;overflow-wrap:break-word;}';

    // ═════════════════════════════════════════════════════════════════════════
    // Shared helpers — used by every form (CbaPrintService, RfaPrintService, …)
    // ═════════════════════════════════════════════════════════════════════════

    public static function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * An official PDF form (an AcroForm template in _shared/template/, e.g. the BIR 2307) filled with $fields by pdftk
     * fill_form and flattened; $pages keeps only those pages ("1", "1-2"; null = all). Returns the PDF bytes, or null
     * (logged). Every field is written, blanks too, so a template's default values are cleared. pdftk works on a temp copy
     * of the template: read straight from a mounted folder (the Docker dev setup) each call took 20 s+.
     * FDF strings are plain "(…)" in Windows-1252 ("₱" → "P"), as the old generators — UTF-16 hex strings leave
     * pdftk-java's multiline fields blank.
     */
    /**
     * A form field's value as an FDF "(…)" string's bytes: Windows-1252, "₱" → "P". The typographic dashes, quotes, bullet and
     * ellipsis become plain ASCII first — pdftk reads the bytes 0x80–0x9F as PDFDocEncoding, where Windows-1252's "–" (0x96) is
     * "Œ" (a payroll DV's "January 2026 – 1st Cutoff" printed "January 2026 Œ 1st Cutoff").
     */
    public static function fdfText(string $value): string
    {
        $value = strtr($value, ['₱' => 'P', '–' => '-', '—' => '-', '‘' => "'", '’' => "'", '‚' => ',', '“' => '"', '”' => '"', '„' => '"',
            '•' => '-', '…' => '...', '™' => 'TM', '€' => 'EUR']);

        return @iconv('UTF-8', 'Windows-1252//TRANSLIT', $value) ?: $value;
    }

    public static function fillPdfForm(string $template, array $fields, ?string $pages = null): ?string
    {
        $src = self::repoRoot() . '/_shared/template/' . $template;
        if (!is_file($src)) {
            App\LogError("PrintService::fillPdfForm: template {$template} missing");

            return null;
        }
        $tmp   = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'form_' . bin2hex(random_bytes(8));
        $files = ['form' => $tmp . '_form.pdf', 'fdf' => $tmp . '.fdf', 'filled' => $tmp . '_filled.pdf', 'out' => $tmp . '_out.pdf'];
        $esc   = static fn ($v) => str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $v);
        $lines = [];
        foreach ($fields as $name => $value) {
            $lines[] = '<< /T (' . $esc((string) $name) . ') /V (' . $esc(self::fdfText((string) ($value ?? ''))) . ') >>';
        }
        $pdftk = static function (array $args) use ($template): bool {
            $bin = getenv('PDFTK_PATH') ?: (strncasecmp(PHP_OS, 'WIN', 3) === 0 ? 'C:/Program Files (x86)/PDFtk Server/bin/pdftk.exe' : 'pdftk');
            exec(escapeshellarg($bin) . ' ' . implode(' ', array_map('escapeshellarg', $args)) . ' 2>&1', $out, $code);
            if ($code !== 0) {
                App\LogError("PrintService::fillPdfForm ({$template}): pdftk " . ($args[1] ?? '') . ' failed: ' . implode(' ', $out));
            }

            return $code === 0;
        };
        try {
            if (!copy($src, $files['form'])
                || file_put_contents($files['fdf'], "%FDF-1.2\n1 0 obj\n<< /FDF << /Fields [\n" . implode("\n", $lines)
                    . "\n] >> >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n") === false
                || !$pdftk([$files['form'], 'fill_form', $files['fdf'], 'output', $files['filled'], 'flatten'])) {
                return null;
            }
            $result = $files['filled'];
            if ($pages !== null) {
                if (!$pdftk([$files['filled'], 'cat', $pages, 'output', $files['out']])) {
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

    public static function text(mixed $v): string
    {
        return trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', (string) ($v ?? '')) ?? '');
    }

    /** "2026-03-04" → "March 4, 2026"; anything else is printed as given; blank → today. */
    public static function longDate(mixed $v): string
    {
        $v = self::text($v);
        if ($v === '') {
            return date('F j, Y');
        }
        $d = \DateTime::createFromFormat('Y-m-d', substr($v, 0, 10));

        return $d && $d->format('Y-m-d') === substr($v, 0, 10) ? $d->format('F j, Y') : $v;
    }

    /**
     * ['name', 'title_lines'[]] — "NAME — Title" / "NAME - Title", else the FMD Department Manager
     * (with $firstLastOnly: "FIRST LAST", see resolveSignatoryName()).
     */
    public static function signatory(mixed $raw, bool $firstLastOnly = false): array
    {
        $raw   = trim((string) $raw);
        $name  = '';
        $title = self::DEFAULT_SIGNATORY_TITLE;

        if ($raw !== '' && !str_starts_with($raw, 'Select')) {
            foreach ([' — ', ' - '] as $sep) {
                $pos = mb_strpos($raw, $sep);
                if ($pos !== false) {
                    $name  = trim(mb_substr($raw, 0, $pos));
                    $title = trim(mb_substr($raw, $pos + mb_strlen($sep)));
                    break;
                }
            }
            if ($name === '') {
                $name = $raw;
            }
        }

        if ($name === '') {
            $name = self::resolveSignatoryName('FMD Department Manager', $firstLastOnly) ?? self::DEFAULT_SIGNATORY_NAME;
        }

        return ['name' => $name, 'title_lines' => preg_split('/\R/', $title)];
    }

    public static function amount(mixed $v): float
    {
        return (float) str_replace(',', '', (string) ($v ?? ''));
    }

    public static function money(float $v): string
    {
        return number_format($v, 2);
    }

    /** "One Million Two Hundred Thousand and 50/100 Pesos" — same algorithm as the old generators. */
    public static function amountInWords(float $num): string
    {
        $ones  = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens  = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $tiers = ['', 'Thousand', 'Million', 'Billion'];

        $below = function (int $n) use (&$below, $ones, $tens): string {
            if ($n === 0) return '';
            if ($n < 20) return $ones[$n];
            if ($n < 100) return $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $ones[$n % 10] : '');
            return $ones[intdiv($n, 100)] . ' Hundred' . ($n % 100 ? ' ' . $below($n % 100) : '');
        };

        $totalCents = (int) round(abs($num) * 100);
        $n          = intdiv($totalCents, 100);
        $cents      = $totalCents % 100;

        $parts = [];
        $tier  = 0;
        if ($n === 0) {
            $parts[] = 'Zero';
        }
        while ($n > 0) {
            $chunk = $n % 1000;
            if ($chunk !== 0) {
                array_unshift($parts, $below($chunk) . ($tiers[$tier] ? ' ' . $tiers[$tier] : ''));
            }
            $n = intdiv($n, 1000);
            $tier++;
        }

        return implode(' ', $parts) . ($cents > 0 ? ' and ' . $cents . '/100' : '') . ' Pesos';
    }

    /** "Fourteen Thousand Fifty Pesos and Fifty Centavos Only" — the LV / FTLA wording (centavos in words). */
    public static function amountInWordsCentavos(float $amount): string
    {
        $totalCents = (int) round(abs($amount) * 100);
        $pesos      = intdiv($totalCents, 100);
        $cents      = $totalCents % 100;
        $words      = static fn (int $n) => preg_replace('/\s+Pesos$/', '', self::amountInWords((float) $n));

        return $words($pesos) . ' Pesos' . ($cents > 0 ? ' and ' . $words($cents) . ' Centavos' : '') . ' Only';
    }

    /**
     * First user (lowest user_id) holding the uac.user_levels role $roleName, as
     * "FIRST M. LAST[, SUFFIX]" in uppercase — or, with $firstLastOnly, just
     * "FIRST LAST" (no middle initial, no suffix; the CBA's Department Manager).
     * Null when the role or a holder can't be found. uac.users.user_level_id is a
     * PHPMaker comma-separated VARCHAR, so the id is matched as a whole token
     * ('4' never matches '14').
     */
    public static function resolveSignatoryName(string $roleName, bool $firstLastOnly = false): ?string
    {
        try {
            $levelId = App\ExecuteScalar(
                'SELECT user_level_id FROM uac.user_levels WHERE name = '
                    . App\QuotedValue($roleName, App\DataType::STRING, 'DB') . ' LIMIT 1',
                'DB'
            );
            if ($levelId === null || $levelId === false) {
                return null;
            }

            $user = App\ExecuteRow(
                'SELECT first_name, middle_name, last_name, suffix
                   FROM uac.users
                  WHERE ' . App\QuotedValue((string) (int) $levelId, App\DataType::STRING, 'DB') . " = ANY(string_to_array(user_level_id, ','))
                  ORDER BY user_id ASC
                  LIMIT 1",
                'DB'
            );
            if (!$user) {
                return null;
            }

            $parts = [];
            if (trim((string) $user['first_name']) !== '') {
                $parts[] = trim($user['first_name']);
            }
            if (!$firstLastOnly && trim((string) $user['middle_name']) !== '') {
                $parts[] = mb_substr(trim($user['middle_name']), 0, 1) . '.';
            }
            if (trim((string) $user['last_name']) !== '') {
                $parts[] = trim($user['last_name']);
            }
            $name = implode(' ', $parts);
            if ($name === '') {
                return null;
            }
            if (!$firstLastOnly && trim((string) $user['suffix']) !== '') {
                $name .= ', ' . trim($user['suffix']);
            }

            return mb_strtoupper($name);
        } catch (\Throwable $e) {
            App\LogError('PrintService::resolveSignatoryName ' . $e->getMessage());

            return null;
        }
    }

    /** An image under _shared/images/ as a data URI (the PDF has no remote images); null when the file is missing. */
    public static function imageDataUri(string $file): ?string
    {
        $path = self::repoRoot() . '/_shared/images/' . $file;

        return is_file($path) ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($path)) : null;
    }

    /**
     * The letterhead's header as HTML, $widthPt wide: the layout's items
     * (edited for this print, or the saved default — an empty list prints no
     * header), else the built-in banner (UAC Header Management → self::BANNER).
     */
    public static function headerHtml(array $m, float $widthPt, string $document): string
    {
        if ($m['header_parts'] !== null) {
            return \DocumentBranding::composeHeaderHtml(array_map(static function (array $p) {
                if (isset($p['base64'])) {
                    $p['src'] = 'data:image/png;base64,' . $p['base64'];
                    unset($p['base64']);
                }
                return $p;
            }, $m['header_parts']), $widthPt);
        }

        return \DocumentBranding::headerHtml($widthPt, self::imageDataUri(self::BANNER), self::BRAND_SYSTEM, $document);
    }

    /**
     * Printed height (pt) of the header at $widthPt: the tallest layout item,
     * else the built-in banner capped at $maxPt (as its CSS max-height does).
     */
    private static function headerHeightPt(array $m, float $widthPt, float $maxPt): float
    {
        if ($m['header_parts'] !== null && \DocumentBranding::isPlaced($m['header_parts'])) {
            $h = \DocumentBranding::placedHeight($m['header_parts']) * $widthPt / 630;

            return $h > 0 ? ceil($h + 2) : 0.0;
        }
        if ($m['header_parts'] !== null) {
            $k = $widthPt / 630;   // layout sizes are given for a 630 px letterhead
            $h = 0.0;
            foreach ($m['header_parts'] as $p) {
                if (($p['kind'] ?? '') === 'text') {
                    $t  = $p['text'] ?? [];
                    $th = 0.0;
                    foreach ([1, 2] as $i) {
                        if (($t["line{$i}"] ?? '') !== '') {
                            $th += (float) ($t["line{$i}_size_pt"] ?? 11) * $k * 1.15;
                        }
                    }
                    $h = max($h, $th);
                } else {
                    $h = max($h, (float) ($p['render']['height'] ?? 0) * $k);
                }
            }
            return $h > 0 ? ceil($h + 2) : 0.0;
        }
        $info = @getimagesize(self::repoRoot() . '/_shared/images/' . self::BANNER);

        return ceil(min($info ? $widthPt * $info[1] / $info[0] : 70.0, $maxPt));
    }

    /**
     * PDF only: the header is pinned to the top of EVERY page (Dompdf repeats
     * position:fixed elements), like a Word header — the DOCX header repeats too.
     * Returns [@page top margin (pt), CSS] — the margin reserves the header's
     * height + gap, so page 1 looks as before and later pages keep the letterhead.
     */
    public static function repeatingHeaderCss(array $m, float $widthPt, float $maxPt, float $topPt, float $gapPt): array
    {
        $h = self::headerHeightPt($m, $widthPt, $maxPt);
        if ($h <= 0) {
            return [$topPt, '.hdr{display:none;}'];
        }

        return [$topPt + $h + $gapPt,
            '.hdr{position:fixed;left:0;right:0;top:-' . ($h + $gapPt) . 'pt;height:' . $h . 'pt;margin:0 !important;overflow:hidden;}'];
    }

    /**
     * Page body open / close. For the PDF ('print') the header and footer go
     * straight into <body>: Dompdf repeats position:fixed elements on every page
     * only when they are not inside a block that spans pages. For the on-screen
     * preview they sit inside the sheet (the letterhead designer patches `.hdr`).
     */
    public static function bodyOpen(string $media, string $sheetClass, string $hdrDiv, string $ftrDiv): string
    {
        return $media === 'print'
            ? '<body>' . $hdrDiv . $ftrDiv . '<div class="' . $sheetClass . '">'
            : '<body><div class="' . $sheetClass . '">' . $hdrDiv;
    }

    public static function bodyClose(string $media, string $ftrDiv): string
    {
        return ($media === 'print' ? '' : $ftrDiv) . '</div></body></html>';
    }

    private static function nodeBin(): string
    {
        foreach (['/usr/bin/node', '/usr/local/bin/node'] as $bin) {
            if (is_file($bin)) {
                return $bin;
            }
        }

        return 'node'; // PATH (local dev)
    }

    /** Runs `node scripts/<generator> <model.json> <out.docx>`; null on failure. */
    private static function renderDocx(string $generator, array $model): ?string
    {
        $script = self::repoRoot() . '/scripts/' . $generator;
        if (!is_file($script)) {
            App\LogError('PrintService: generator not found: ' . $script);

            return null;
        }

        $tmp      = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'print_' . bin2hex(random_bytes(8));
        $jsonPath = $tmp . '.json';
        $docxPath = $tmp . '.docx';

        try {
            if (file_put_contents($jsonPath, json_encode($model, JSON_UNESCAPED_UNICODE)) === false) {
                App\LogError('PrintService: cannot write ' . $jsonPath);

                return null;
            }

            $cmd = escapeshellcmd(self::nodeBin()) . ' ' . escapeshellarg($script)
                . ' ' . escapeshellarg($jsonPath) . ' ' . escapeshellarg($docxPath) . ' 2>&1';
            exec($cmd, $output, $exitCode);

            if ($exitCode !== 0 || !is_file($docxPath)) {
                App\LogError("PrintService: {$generator} exited {$exitCode}: " . implode("\n", $output));

                return null;
            }

            $bytes = file_get_contents($docxPath);

            return ($bytes === false || $bytes === '') ? null : $bytes;
        } finally {
            @unlink($jsonPath);
            @unlink($docxPath);
        }
    }
}
