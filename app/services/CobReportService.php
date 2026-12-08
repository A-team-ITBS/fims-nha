<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * The COB report — a PDF or Excel file of one of four reports (the three below and the DBM Submission), for the filters chosen on the COB Report page (cob-report.php):
 *
 *   fund_source   "Sources and Uses of Funds"      the board presentation's summary (buildSummary()): TOTAL SOURCES OF FUNDS by fund source — NG SUPPORT, TRUST FUNDS, CORPORATE & OTHER
 *                                                  RECEIPTS — then TOTAL USES OF FUNDS by Component — CAPITAL OUTLAY (PROJECT RELATED, OTHER CAPITAL OUTLAY) and COE — and, optionally, Sub-Component
 *   component     "Uses of Funds Per Component"    Component → Type of Fund → Program → Sub-Program → Project   (a tree, as deep as the user chooses)
 *   region        "Uses of Funds Per Region"       Summary 5: the Regional Offices under a TOTAL row; optionally each split by Program → Sub-Program → Project   (a tree)
 *
 * (the reports of the COB Report page — the names, the TOTAL row labels and the file names are the old COB preparation page's). The trees are built on the SAME roll-up the COB page
 * gives (CobService::rollup()), flattened to rows; the summary on CobService::sourcesAndUses(). Both: only Approved requests, and only what the caller's RC may see.
 *
 *   build()    the report model: title, meta (fiscal year, filters, unit, date), the rows, the grand total, and the two preview looks
 *   render()   the file: 'pdf' (Dompdf, landscape A4, "Page X of Y") or 'xlsx' (XlsxWriter) -> { filename, mime, data: base64 }
 *
 * The PDF is rendered from the very HTML the on-screen preview shows (pdfHtml()), so the two cannot drift; the Excel preview is an HTML imitation
 * of the sheet, from the same rows and palette. Amounts follow the page's Amount Unit (the summary is meant for Billions: 34.716); Excel cells keep the full peso value and only the number
 * format scales them (a trailing comma divides the shown number by 1,000).
 *
 * The columns are the SOURCES only, under a two-row header, as on the old COB report: the name column (SOURCES/USES, COMPONENT or REGION, by report) | Total | Beginning Balance
 * (Fund Balance | Carry-over Obligations) | New Funds. They split each row's Approved (suggested) Amount — what FMD suggested in the Budget Proposal module, before any revision; NOT the Revised Amount — by the Source of Fund its budget lines were filed with (Beginning Balance →
 * Fund Balance, Accounts Payable → Carry-over Obligations, New Funds → New Funds; Total is the three added up). The COB table's own eight amount columns (Approved Amount … Budget Balance
 * Available for Earmarking) are NOT in the report. A line with no Source of Fund (a request filed before the field existed) is in none of the source columns, so Total can be less than the
 * Approved Amount; the report says by how much, under the table. All the reports look alike and have no colour coding: the hierarchy shows as indentation, the TOTAL row and every group row
 * are bold, a negative is in brackets and a zero is left empty, as on the board slide. In the Per Region tree COE goes by COMPONENT, not by program or project: its "No program" /
 * "No project" rows are not printed (flatten()).
 */
class CobReportService
{
    /** The deepest level index any report can go to (0 = the first level only). */
    public const MAX_DEPTH = 4;
    public const FORMATS = ['json', 'pdf', 'xlsx'];
    public const UNITS = [
        'full' => ['label' => 'Full Amount', 'divisor' => 1, 'commas' => 0],
        'thousand' => ['label' => 'Thousands (K)', 'divisor' => 1e3, 'commas' => 1],
        'million' => ['label' => 'Millions (M)', 'divisor' => 1e6, 'commas' => 2],
        'billion' => ['label' => 'Billions (B)', 'divisor' => 1e9, 'commas' => 3],
    ];
    /**
     * The report's amount columns, in order (the header is two rows: Total · Beginning Balance spanning Fund Balance and Carry-over Obligations · New Funds).
     * The last three keys are CobService::SOURCE_KEYS (rollup() carries them for the report only); source_total is worked out here (their sum).
     */
    public const SOURCE_COLUMNS = [
        'source_total' => 'Total',
        'source_fund_balance' => 'Fund Balance',
        'source_carry_over' => 'Carry-over Obligations',
        'source_new_funds' => 'New Funds',
    ];
    /** The heading over Fund Balance and Carry-over Obligations. */
    public const BEGINNING_BALANCE = 'Beginning Balance';

    /**
     * The dialog's tab FILTER (request parameter `extra`; '' = none). Each is a variant of ONE report — `layouts` says which — with its own heading, name column and columns. Today the only
     * report with a filter is the DBM Submission (layout 'dbm'), whose three sheets they are.
     * `cols` are the amount keys in print order; `labels` their headings; `head` 'flat' = one header row, 'beginning' = the two-row one with Beginning Balance over two columns;
     * `dash_zero` prints a zero as a dash (the others leave it empty).
     */
    public const EXTRAS = [
        // The DBM Submission tab: its three sheets are its filter — the columns and look of the old COB sheet (PROPOSED BUDGET · BEGINNING BALANCE · NEW FUNDS · ACCOUNTS PAYABLE, a dash for a
        // zero; the same figures as Total · Fund Balance · New Funds · Carry-over Obligations). `include` is the subtitle (what the sheet is).
        'dbm_component' => [
            'layouts' => ['dbm'], 'include' => 'COB per Component',
            'title' => 'DBM SUBMISSION', 'sheet' => 'DBM Submission', 'slug' => 'DBM_Submission_COB_per_Component',
            'first' => self::SHEET_FIRST, 'head' => 'flat', 'dash_zero' => true, 'cols' => self::SHEET_COLS, 'labels' => self::SHEET_LABELS,
        ],
        'dbm_region' => [
            'layouts' => ['dbm'], 'include' => 'COB per Region',
            'title' => 'DBM SUBMISSION', 'sheet' => 'DBM Submission', 'slug' => 'DBM_Submission_COB_per_Region',
            'first' => self::SHEET_FIRST, 'head' => 'flat', 'dash_zero' => true, 'cols' => self::SHEET_COLS, 'labels' => self::SHEET_LABELS,
        ],
        'dbm_program' => [
            'layouts' => ['dbm'], 'include' => 'COB per Program',
            'title' => 'DBM SUBMISSION', 'sheet' => 'DBM Submission', 'slug' => 'DBM_Submission_COB_per_Program',
            'first' => self::SHEET_FIRST, 'head' => 'flat', 'dash_zero' => true, 'cols' => self::SHEET_COLS, 'labels' => self::SHEET_LABELS,
        ],
    ];
    /** The name-column heading and the columns of the old COB sheet the DBM Submission uses (see EXTRAS). */
    private const SHEET_FIRST = 'REGION/PROGRAM/PROJECT LOCATION (City/Municipality)';
    private const SHEET_COLS = ['source_total', 'source_fund_balance', 'source_new_funds', 'source_carry_over'];
    private const SHEET_LABELS = ['source_total' => 'PROPOSED BUDGET', 'source_fund_balance' => 'BEGINNING BALANCE', 'source_new_funds' => 'NEW FUNDS', 'source_carry_over' => 'ACCOUNTS PAYABLE'];

    /** The columns of a report as the model carries them: the standard ones, or those of the tab's filter (EXTRAS). */
    private static function columnSpec(string $extra): array
    {
        $e = self::EXTRAS[$extra] ?? null;

        return [
            'cols' => $e['cols'] ?? array_keys(self::SOURCE_COLUMNS),
            'col_labels' => $e['labels'] ?? self::SOURCE_COLUMNS,
            'head' => $e['head'] ?? 'beginning',
            'dash_zero' => (bool) ($e['dash_zero'] ?? false),
            'extra' => $e ? $extra : '',
        ];
    }
    /**
     * A PDF past this many rows is refused; Excel has no such limit. Dompdf lays the whole table out in memory — about 45 KB per cell, and it slows down
     * faster than the row count grows. Measured with the ten columns the report once had (Xdebug off): 250 rows ~2 s / 114 MB, 400 rows ~6 s / 184 MB, 600 rows ~11 s / 312 MB (it has five now, so it is lighter).
     * pdf() raises the memory limit to the app's own PDF figure (512 MB, as src/ExportPdf.php does), so 600 rows fit with room to spare; much more would not.
     */
    public const PDF_MAX_ROWS = 600;
    /** What pdf() raises memory_limit to when it is lower — the same figure the app's own PDF export uses (Config PDF_MEMORY_LIMIT). FmrService uses it too. */
    public const PDF_MEMORY_BYTES = 512 * 1024 * 1024;
    /** The on-screen preview shows this many rows at most (the file always has them all). */
    public const PREVIEW_MAX_ROWS = 400;

    /**
     * What each report covers. 'title' is the heading on the cover / sheet, 'grand' the label of the TOTAL row, 'first' the heading of the name column, 'sheet' the Excel sheet's name (31 characters at most)
     * and 'slug' the start of the file name. 'types' is the level order of the tab's tree — a report at depth N includes every row whose type is among the first N + 1
     * (a program with no Sub-Program simply has no row of that type), so "down to Sub-Program" means the same for every program.
     */
    private const LAYOUTS = [
        // DBM Submission: the COB as sent to the DBM, one of three sheets chosen by the filter (EXTRAS dbm_component / dbm_region / dbm_program — buildDbm()). No depth: each sheet is as deep as it is.
        'dbm' => [
            'title' => 'DBM SUBMISSION', 'grand' => 'TOTAL', 'sheet' => 'DBM Submission', 'slug' => 'DBM_Submission', 'first' => self::SHEET_FIRST,
            'summary' => true, 'dbm' => true,
            'types' => [],
            'levels' => [
                ['DBM Submission', 'DBM_Submission'],
            ],
        ],
        // Summary 5 of the board presentation: a flat list of the Regional Offices under a TOTAL row (the first level); the deeper levels split each region by program / sub-program / project.
        'region' => [
            'title' => 'USES OF FUNDS PER REGION', 'grand' => 'TOTAL', 'sheet' => 'Uses of Funds Per Region', 'slug' => 'Uses_of_Funds_Per_Region', 'first' => 'Regional Office',
            'types' => ['region', 'program', 'subprogram', 'project'],
            'levels' => [
                ['Regional Office', 'Region'],
                ['Regional Office / Program', 'Region_Program'],
                ['Regional Office / Program / Sub-Program', 'Region_Program_SubProgram'],
                ['Regional Office / Program / Sub-Program / Project', 'Region_Program_SubProgram_Project'],
            ],
        ],
        // The board presentation's "Summary 1 — Sources of Funds Per Fund Source": not a tree of the budget but two stacked blocks (buildSummary()) — TOTAL SOURCES OF FUNDS by fund source,
        // then TOTAL USES OF FUNDS by Component and Sub-Component. 'types' is not used by it.
        'fund_source' => [
            'title' => 'SOURCES AND USES OF FUNDS', 'grand' => 'TOTAL SOURCES OF FUNDS', 'sheet' => 'Sources and Uses of Funds', 'slug' => 'Sources_and_Uses_of_Funds', 'first' => 'SOURCES/USES',
            'summary' => true,
            'types' => [],
            'levels' => [
                ['Sources by Fund Source · Uses by Component', 'Component'],
                ['Sources by Fund Source · Uses by Component and Sub-Component', 'Component_SubComponent'],
                ['Sources by Fund Source · Uses by Component, Sub-Component, Program and Sub-Program', 'Component_SubComponent_Program_SubProgram'],
                ['Sources by Fund Source · Uses by Component, Sub-Component, Program, Sub-Program and Project', 'Component_SubComponent_Program_SubProgram_Project'],
            ],
        ],
        // The Uses of Funds table of the same board presentation, on its own: TOTAL, then CAPITAL OUTLAY (PROJECT RELATED, OTHER CAPITAL OUTLAY) and COE, each down to its Sub-Components.
        'component' => [
            'title' => 'USES OF FUNDS PER COMPONENT', 'grand' => 'TOTAL', 'sheet' => 'Uses of Funds Per Component', 'slug' => 'Uses_of_Funds_Per_Component', 'first' => 'COMPONENT',
            'summary' => true, 'uses_only' => true,
            'types' => [],
            'levels' => [
                ['Component', 'Component'],
                ['Component and Sub-Component', 'Component_SubComponent'],
                ['Component, Sub-Component, Program and Sub-Program', 'Component_SubComponent_Program_SubProgram'],
                ['Component, Sub-Component, Program, Sub-Program and Project', 'Component_SubComponent_Program_SubProgram_Project'],
            ],
        ],
    ];

    /** Header fill (RGB, no '#'). There is no other colour coding: rows are told apart by indentation and bold, not by tint — in the Sources and Uses summary too. */
    private const HEAD = '0F2045';
    private const PDF = ['line' => '#cbd5e1', 'totalText' => '#0f172a', 'gold' => '#f59e0b'];
    /** Excel palette (RGB, no '#'): blue header, light-grey cell lines. */
    private const XL = ['head' => '1F497D', 'line' => 'D9D9D9'];

    private CobService $cob;

    public function __construct(?CobService $cob = null)
    {
        $this->cob = $cob ?? new CobService();
    }

    // -------------------------------------------------------------------------
    // Model
    // -------------------------------------------------------------------------

    /**
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function build(string $layoutBy, int $depth, array $filters, string $scopeRcId = '', string $unit = 'full', string $extra = ''): array
    {
        if (!isset(self::LAYOUTS[$layoutBy])) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'Unknown report layout: '.$layoutBy];
        }
        $layout = self::LAYOUTS[$layoutBy];
        $depth = max(0, min(count($layout['levels']) - 1, $depth));   // a tab with fewer levels than MAX_DEPTH + 1 stops at its own last one
        $unit = isset(self::UNITS[$unit]) ? $unit : 'full';
        // the filter counts only on the report it belongs to (EXTRAS); anything else is none
        $extra = isset(self::EXTRAS[$extra]) && in_array($layoutBy, self::EXTRAS[$extra]['layouts'], true) ? $extra : '';

        if (!empty($layout['dbm'])) {   // the DBM Submission IS its filter: with none (or a wrong one) it is the first sheet
            return $this->buildDbm($layoutBy, $layout, $extra !== '' ? $extra : 'dbm_component', $filters, $scopeRcId, $unit);
        }
        if (!empty($layout['summary'])) {
            return $this->buildSummary($layoutBy, $layout, $depth, $filters, $scopeRcId, $unit, $extra);
        }

        // withSources: the Approved (suggested) Amount by Source of Fund — only the report asks for it (no other page or service gets those figures)
        $tree = $this->cob->rollup($layoutBy, $filters, $scopeRcId, false, false, false, true);
        if (!$tree['success']) {
            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to load the report data.'];
        }

        $f = $this->cob->normalizeFilters($filters);
        $rows = [];
        $this->flatten($tree['data'], array_slice($layout['types'], 0, $depth + 1), $f['fiscal_yr'] === null, $rows);

        // the TOTAL row: the three Source of Fund columns and their sum (Total). `unsourced` is the Approved Amount no source column has — what the budget lines with no Source of Fund hold.
        $grand = array_map(static fn ($v): float => (float) $v, array_intersect_key($tree['totals'], array_flip(CobService::SOURCE_KEYS)));
        $grand['source_total'] = self::sourceTotal($grand);

        return ['success' => true, 'data' => [
            'layout_by' => $layoutBy,
            'depth' => $depth,
            'first_label' => $layout['first'],
            'summary' => false,
            'unsourced' => round((float) ($tree['totals']['approved_amount'] ?? 0) - $grand['source_total'], 2),
            'title' => $layout['title'],
            'heading' => $layout['sheet'],
            'grand_label' => $layout['grand'],
            'include' => $layout['levels'][$depth][0],
            'slug' => $layout['slug'].'_'.$layout['levels'][$depth][1],
            'unit' => $unit,
            'unit_label' => self::UNITS[$unit]['label'],
            'fiscal_year' => $f['fiscal_yr'] !== null ? 'FY '.$f['fiscal_yr'] : 'All fiscal years',
            'filters' => $this->describeFilters($f),
            'generated' => date('F j, Y'),
            'row_count' => count($rows),
            'rows' => $rows,
            'grand' => $grand,
        ] + self::columnSpec($extra)];
    }

    /** Total = Fund Balance + Carry-over Obligations + New Funds (CobService::SOURCE_KEYS, which the tree carries for the report only), of a row or of the TOTAL. */
    private static function sourceTotal(array $a): float
    {
        return round(array_sum(array_map(static fn (string $k): float => (float) ($a[$k] ?? 0), CobService::SOURCE_KEYS)), 2);
    }

    /** The amount keys of a report in print order: Total, Fund Balance, Carry-over Obligations, New Funds — or those of the tab's filter (EXTRAS). */
    private static function colsOf(array $m): array
    {
        return $m['cols'] ?? array_keys(self::SOURCE_COLUMNS);
    }

    /**
     * Tree -> flat, ordered rows { depth, type, label, source_total, source_fund_balance, source_carry_over, source_new_funds } (no codes: the report is the names and the amounts). A node is kept when its type is one of $types, the levels the report
     * goes down to; $depth is how far down the tree the row really sits (a project directly under a program is one step in, not two).
     * COE goes by COMPONENT, not by program or project: a program / sub-program / project row that holds only COE amounts ("No program", "No project" — a COE request has neither) is left
     * out with everything under it, so COE ends at its Component row (Per Component: at its type of fund) and its figures are there.
     */
    private function flatten(array $nodes, array $types, bool $showYear, array &$rows, int $depth = 0): void
    {
        foreach ($nodes as $n) {
            if (!in_array($n['type'], $types, true)) {
                continue;   // a deeper level than the report asks for — and so is everything below it
            }
            if (in_array($n['type'], ['program', 'subprogram', 'project'], true) && CobService::isCoeOnly($n)) {
                continue;   // COE is by Component: no program / project rows under it
            }
            $row = [
                'depth' => $depth,
                'type' => $n['type'],
                // a project is budgeted once per request: with every fiscal year in the report the year tells the copies apart
                'label' => (string) $n['label'].($n['type'] === 'project' && $showYear && !empty($n['fiscal_yr']) ? ' · FY '.$n['fiscal_yr'] : ''),
            ];
            foreach (CobService::SOURCE_KEYS as $k) {
                $row[$k] = (float) ($n[$k] ?? 0);
            }
            $row['source_total'] = self::sourceTotal($row);
            $at = count($rows);
            $rows[] = $row;
            if (!empty($n['children'])) {
                $this->flatten($n['children'], $types, $showYear, $rows, $depth + 1);
            }
            if (count($rows) > $at + 1) {
                $rows[$at]['bold'] = true;   // a row with rows printed under it is a group: bold. A row at the bottom of the report (the regions, when it stops there) is plain.
            }
        }
    }

    // -------------------------------------------------------------------------
    // The board presentation's summary — "Sources of Funds Per Fund Source" (the Sources and Uses of Funds tab)
    // -------------------------------------------------------------------------

    /** The Sources block, in order: group => label. A budget line's group comes from its Type of Fund (CobService::sourcesAndUses()): NG SUPPORT … / TRUST FUND … / anything else. */
    private const FUND_GROUPS = ['NG' => 'NG SUPPORT', 'TRUST' => 'TRUST FUNDS', 'OTHER' => 'CORPORATE & OTHER RECEIPTS'];
    /** A line's Source of Fund -> the column it is in (fb Fund Balance, co Carry-over Obligations, nf New Funds). A line with none is in no column. */
    private const SOURCE_COLUMN_OF = ['BEGINNING BALANCE' => 'fb', 'ACCOUNTS PAYABLE' => 'co', 'NEW FUNDS' => 'nf'];
    /** Sub-Components as the presentation writes them, in its order (the two Project Development ones are ONE row), and what a line with none is called: CobService's, which the FMR reads too. */
    private const NO_SUB = CobService::NO_SUB;
    private const SUB_LABELS = CobService::SUB_LABELS;
    private static function subLabel(string $name): string
    {
        return CobService::subLabel($name);
    }

    /** @param array<string, array> $subs label => amounts @return array<string, array> in the presentation's order */
    private static function orderedSubs(array $subs): array
    {
        $order = array_flip(array_values(array_unique(self::SUB_LABELS)));
        uksort($subs, static function (string $a, string $b) use ($order): int {
            $rank = static fn (string $l): int => $order[$l] ?? ($l === self::NO_SUB ? 2000 : 1000);

            return $rank($a) <=> $rank($b) ?: strcasecmp($a, $b);
        });

        return $subs;
    }

    /**
     * Summary 1 (Sources and Uses of Funds): TOTAL SOURCES OF FUNDS — NG SUPPORT, TRUST FUNDS, CORPORATE & OTHER RECEIPTS — then TOTAL USES OF FUNDS — CAPITAL OUTLAY (PROJECT RELATED and OTHER CAPITAL
     * OUTLAY, each with its Sub-Components) and COE (its Sub-Components: Personnel Services, MOOE) — with Total · Fund Balance · Carry-over Obligations · New Funds on every row. Both blocks are the
     * same budget lines cut two ways, so TOTAL SOURCES = TOTAL USES. Every figure is an Approved (suggested) Amount, by the line's Source of Fund. $depth 0 stops at the components; 1 goes down to the Sub-Components;
     * 2 to the PROGRAMS and SUB-PROGRAMS under each Sub-Component of CAPITAL OUTLAY; 3 also to the PROJECTS (a COE request has no program or project, so COE stops at its Sub-Components; the Sources
     * block has none of these).
     * Uses of Funds Per Component ($layout['uses_only']) is the Uses block ALONE: it starts at a row "TOTAL", then CAPITAL OUTLAY and so on, and the Sub-Components under PROJECT RELATED are
     * printed in capitals and bold.
     * Rows carry a `tone` (total / group / subgroup / item / item_pr — which of them are bold; no colours) and a `spacer` row sits between the two blocks. A line with no Component is listed apart (NO COMPONENT); one with no Sub-Component under its Component as
     * "No Sub-Component"; one with no Source of Fund is in no column (the report says by how much).
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    private function buildSummary(string $layoutBy, array $layout, int $depth, array $filters, string $scopeRcId, string $unit, string $extra = ''): array
    {
        if ($extra !== '') {   // the filter renames the report and its name column (its columns are in columnSpec())
            $layout = array_merge($layout, array_intersect_key(self::EXTRAS[$extra], array_flip(['title', 'sheet', 'slug', 'first'])));
        }
        $withSubs = $depth >= 1;
        // The deeper levels, under each Sub-Component of CAPITAL OUTLAY — never under COE, whose request has no program or project: 2 = Program and Sub-Program, 3 = also the Projects
        $withPrograms = $depth >= 2;
        $withProjects = $depth >= 3;
        $raw = $this->cob->sourcesAndUses($filters, $scopeRcId, $withProjects ? 2 : ($withPrograms ? 1 : 0));
        if (!$raw['success']) {
            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to load the report data.'];
        }
        $f = $this->cob->normalizeFilters($filters);
        $showYear = $f['fiscal_yr'] === null;   // with every fiscal year in the report a project carries its year, as in the trees
        $usesOnly = !empty($layout['uses_only']);   // Uses of Funds Per Component: the Uses block alone, starting at "TOTAL"

        $zero = static fn (): array => ['fb' => 0.0, 'co' => 0.0, 'nf' => 0.0, 'none' => 0.0];
        $sources = [];
        foreach (array_keys(self::FUND_GROUPS) as $k) {
            $sources[$k] = $zero();
        }
        $uses = [];
        foreach (['PR', 'OCO', 'COE', 'NONE'] as $k) {
            // PR = Component CAPITAL OUTLAY (Project Related), OCO = OTHER-CAPITAL OUTLAY, COE, NONE = no / another component. pg / sp / pj: the programs, sub-programs and projects of each
            // Sub-Component — pg[sub][program], sp[sub][program][sub-program], pj[sub][program][sub-program or ''][project], each { label, a } (see below)
            $uses[$k] = ['a' => $zero(), 'subs' => [], 'pg' => [], 'sp' => [], 'pj' => []];
        }
        foreach ($raw['data'] as $r) {
            $v = (float) $r['amount'];
            $col = self::SOURCE_COLUMN_OF[strtoupper(trim((string) $r['source_of_fund']))] ?? 'none';
            $g = isset(self::FUND_GROUPS[$r['fund_group']]) ? $r['fund_group'] : 'OTHER';
            $sources[$g][$col] += $v;
            $c = match (strtoupper(trim((string) $r['component']))) {
                'CAPITAL OUTLAY' => 'PR',
                'OTHER-CAPITAL OUTLAY', 'OTHER CAPITAL OUTLAY' => 'OCO',
                'COE' => 'COE',
                default => 'NONE',
            };
            $uses[$c]['a'][$col] += $v;
            $label = self::subLabel((string) $r['sub_name']);
            $uses[$c]['subs'][$label] ??= $zero();
            $uses[$c]['subs'][$label][$col] += $v;
            if ($withPrograms && ($c === 'PR' || $c === 'OCO')) {
                $name = static fn (string $n, string $code, string $none): string => trim($n) !== '' ? trim($n) : (trim($code) !== '' ? trim($code) : $none);
                $pgk = trim((string) $r['program_code']);
                $spk = trim((string) $r['sub_program_code']);
                $uses[$c]['pg'][$label][$pgk] ??= ['label' => $name((string) $r['program_name'], $pgk, 'No Program'), 'a' => $zero()];
                $uses[$c]['pg'][$label][$pgk]['a'][$col] += $v;
                if ($spk !== '') {   // a program with no Sub-Program simply has no Sub-Program row: its projects sit directly under it
                    $uses[$c]['sp'][$label][$pgk][$spk] ??= ['label' => $name((string) $r['sub_program_name'], $spk, 'No Sub-Program'), 'a' => $zero()];
                    $uses[$c]['sp'][$label][$pgk][$spk]['a'][$col] += $v;
                }
                if ($withProjects) {
                    $pc = trim((string) $r['project_code']);
                    $yr = (int) $r['fiscal_yr'];
                    $pk = $yr.'|'.$pc.'|'.trim((string) $r['project_name']);
                    $uses[$c]['pj'][$label][$pgk][$spk][$pk] ??= ['label' => $name((string) $r['project_name'], $pc, 'No Project').($showYear && $yr > 0 ? ' · FY '.$yr : ''), 'a' => $zero()];
                    $uses[$c]['pj'][$label][$pgk][$spk][$pk]['a'][$col] += $v;
                }
            }
        }

        $sum = static function (array ...$parts) use ($zero): array {
            $t = $zero();
            foreach ($parts as $p) {
                foreach (array_keys($t) as $k) {
                    $t[$k] += $p[$k];
                }
            }

            return $t;
        };
        $any = static fn (array $a): bool => abs($a['fb']) + abs($a['co']) + abs($a['nf']) + abs($a['none']) >= 0.005;
        $row = static function (string $label, array $a, string $type, string $tone, int $d): array {
            $fb = round($a['fb'], 2);
            $co = round($a['co'], 2);
            $nf = round($a['nf'], 2);

            return ['depth' => $d, 'type' => $type, 'tone' => $tone, 'label' => $label,
                'source_total' => round($fb + $co + $nf, 2), 'source_fund_balance' => $fb, 'source_carry_over' => $co, 'source_new_funds' => $nf];
        };

        $allSources = $sum(...array_values($sources));
        $allUses = $sum($uses['PR']['a'], $uses['OCO']['a'], $uses['COE']['a'], $uses['NONE']['a']);
        $rows = [];
        if ($usesOnly) {
            $rows[] = $row($layout['grand'], $allUses, 'total', 'total', 0);   // "TOTAL" — the Uses of Funds table starts here
        } else {
            $rows[] = $row($layout['grand'], $allSources, 'total', 'total', 0);
            foreach (self::FUND_GROUPS as $k => $label) {
                $rows[] = $row($label, $sources[$k], 'group', 'group', 1);
            }
            $rows[] = ['depth' => 0, 'type' => 'spacer', 'tone' => 'spacer', 'label' => ''];
            $rows[] = $row('TOTAL USES OF FUNDS', $allUses, 'total', 'total', 0);
        }
        $rows[] = $row('CAPITAL OUTLAY', $sum($uses['PR']['a'], $uses['OCO']['a']), 'group', 'group', 1);
        // Uses of Funds Per Component: the sub-components under PROJECT RELATED are in capitals and bold ('item_pr'), the others as the sheet writes them
        foreach ([['PR', 'PROJECT RELATED', $usesOnly ? 'item_pr' : 'item'], ['OCO', 'OTHER CAPITAL OUTLAY', 'item']] as [$k, $label, $tone]) {
            $rows[] = $row($label, $uses[$k]['a'], 'subgroup', 'subgroup', 2);
            if ($withSubs) {
                foreach (self::orderedSubs($uses[$k]['subs']) as $l => $a) {
                    if (!$any($a)) {
                        continue;
                    }
                    $rows[] = $row($tone === 'item_pr' ? mb_strtoupper($l) : $l, $a, 'item', $tone, 3);
                    if ($withPrograms) {
                        $byLabel = static function (array $m) use ($any): array {   // the entries with an amount, in name order
                            $m = array_filter($m, static fn (array $e): bool => $any($e['a']));
                            uasort($m, static fn (array $x, array $y): int => strcasecmp($x['label'], $y['label']));

                            return $m;
                        };
                        $byCode = static function (array $m) use ($any): array {   // programs / sub-programs: the entries with an amount, in code order (a line with none last)
                            $m = array_filter($m, static fn (array $e): bool => $any($e['a']));
                            uksort($m, static fn (string $x, string $y): int => (($x === '') <=> ($y === '')) ?: strnatcmp($x, $y));

                            return $m;
                        };
                        // under a Sub-Component: its programs (depth 4); under a program its sub-programs (5), under those — or directly under a program with none — the projects
                        foreach ($byCode($uses[$k]['pg'][$l] ?? []) as $pgk => $pg) {
                            $rows[] = $row($pg['label'], $pg['a'], 'program', 'program', 4);
                            foreach ($byCode($uses[$k]['sp'][$l][$pgk] ?? []) as $spk => $sp) {
                                $rows[] = $row($sp['label'], $sp['a'], 'subprogram', 'subprogram', 5);
                                foreach ($withProjects ? $byLabel($uses[$k]['pj'][$l][$pgk][$spk] ?? []) : [] as $p) {
                                    $rows[] = $row($p['label'], $p['a'], 'project', 'project', 6);
                                }
                            }
                            foreach ($withProjects ? $byLabel($uses[$k]['pj'][$l][$pgk][''] ?? []) : [] as $p) {
                                $rows[] = $row($p['label'], $p['a'], 'project', 'project', 5);
                            }
                        }
                    }
                }
            }
        }
        $rows[] = $row('COE', $uses['COE']['a'], 'group', 'group', 1);
        if ($withSubs) {
            foreach (self::orderedSubs($uses['COE']['subs']) as $l => $a) {
                if ($any($a)) {
                    $rows[] = $row($l, $a, 'item', 'item', 2);
                }
            }
        }
        if ($any($uses['NONE']['a'])) {
            $rows[] = $row('NO COMPONENT', $uses['NONE']['a'], 'group', 'group', 1);
        }

        // a program / sub-program with rows printed under it is a group: bold (the others are plain)
        foreach ($rows as $i => $r) {
            if (in_array($r['type'], ['program', 'subprogram'], true) && isset($rows[$i + 1]) && $rows[$i + 1]['depth'] > $r['depth']) {
                $rows[$i]['bold'] = true;
            }
        }

        $total = $rows[0];
        $grand = array_intersect_key($total, array_flip(array_keys(self::SOURCE_COLUMNS)));
        $rowCount = $raw['data'] ? count(array_filter($rows, static fn (array $r): bool => $r['type'] !== 'spacer')) : 0;   // no budget lines at all = nothing to export

        return ['success' => true, 'data' => [
            'layout_by' => $layoutBy,
            'depth' => $depth,
            'first_label' => $layout['first'],
            'summary' => true,
            'unsourced' => round($allSources['none'], 2),
            'title' => $layout['title'],
            'heading' => $layout['sheet'],
            'grand_label' => $layout['grand'],
            'include' => $layout['levels'][$depth][0],
            'slug' => $layout['slug'].'_'.$layout['levels'][$depth][1],
            'unit' => $unit,
            'unit_label' => self::UNITS[$unit]['label'],
            'fiscal_year' => $f['fiscal_yr'] !== null ? 'FY '.$f['fiscal_yr'] : 'All fiscal years',
            'filters' => $this->describeFilters($f),
            'generated' => date('F j, Y'),
            'row_count' => $rowCount,
            'rows' => $rows,
            'grand' => $grand,
        ] + self::columnSpec($extra)];
    }

    /** How the DBM sheets name the Sub-Components (the database's names in title case; the Project Development ones are the two children of ONE row). */
    private const DBM_SUB_LABELS = [
        'PROJECT DEVELOPMENT - NEW WORKS' => ['Project Development', 'New Works'],
        'PROJECT DEVELOPMENT - CARRY-OVER WORKS' => ['Project Development', 'Carry-over Works'],
        'HOUSING SUPPORT' => ['Housing Support', null],
        'LAND ACQUISITION/ASSEMBLY' => ['Land Acquisition/Assembly', null],
        'OTHER PROJECT RELATED CAPITAL OUTLAY' => ['Other Project Related Capital Outlay', null],
        'NHA BUILDING CONSTRUCTION AND REPAIR' => ['NHA Building Construction and Repair', null],
        'EQUIPMENT OUTLAY' => ['Equipment Outlay', null],
        'PERSONNEL SERVICES' => ['Personnel Services', null],
        'MOOE' => ['MOOE', null],
    ];
    /** What each DBM sheet breaks a Sub-Component down by, and for which Sub-Components (the sheets expand only these; every other one is a single row). */
    private const DBM_EXPAND = [
        'dbm_component' => ['Project Development' => 'kids'],
        'dbm_region' => ['Project Development' => 'region'],
        'dbm_program' => ['Project Development' => 'program', 'Housing Support' => 'program', 'Land Acquisition/Assembly' => 'program'],
    ];

    /**
     * The DBM Submission: the Uses of Funds table (TOTAL, CAPITAL OUTLAY — PROJECT RELATED and OTHER CAPITAL OUTLAY — and COE, each down to its Sub-Components) in the columns of the old sheet
     * (PROPOSED BUDGET · BEGINNING BALANCE · NEW FUNDS · ACCOUNTS PAYABLE, a dash for a zero), in three versions — the filter:
     *   dbm_component  COB per Component: Project Development with its two Sub-Components, New Works and Carry-over Works
     *   dbm_region     COB per Region:    Project Development by REGIONAL OFFICE (in RC-code order, the central offices last)
     *   dbm_program    COB per Program:   Project Development, Housing Support and Land Acquisition/Assembly by PROGRAM and, under each, its SUB-PROGRAMS
     * Every other Sub-Component is one row, and COE has no program or region. Same figures as the other reports (Approved Amount by Source of Fund, Accounts Payable = Carry-over Obligations).
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    private function buildDbm(string $layoutBy, array $layout, string $extra, array $filters, string $scopeRcId, string $unit): array
    {
        $kind = self::DBM_EXPAND[$extra] ?? [];
        $raw = $this->cob->sourcesAndUses($filters, $scopeRcId, $extra === 'dbm_program' ? 1 : 0, $extra === 'dbm_region');
        if (!$raw['success']) {
            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to load the report data.'];
        }
        $f = $this->cob->normalizeFilters($filters);
        $layout = array_merge($layout, array_intersect_key(self::EXTRAS[$extra], array_flip(['title', 'sheet', 'slug', 'first'])));

        $zero = static fn (): array => ['fb' => 0.0, 'co' => 0.0, 'nf' => 0.0, 'none' => 0.0];
        $groups = [];
        foreach (['PR', 'OCO', 'COE', 'NONE'] as $k) {
            $groups[$k] = ['a' => $zero(), 'items' => []];   // PR = Component CAPITAL OUTLAY (PROJECT RELATED), OCO = OTHER-CAPITAL OUTLAY, COE, NONE = no / another component
        }
        foreach ($raw['data'] as $r) {
            $v = (float) $r['amount'];
            $col = self::SOURCE_COLUMN_OF[strtoupper(trim((string) $r['source_of_fund']))] ?? 'none';
            $c = match (strtoupper(trim((string) $r['component']))) {
                'CAPITAL OUTLAY' => 'PR',
                'OTHER-CAPITAL OUTLAY', 'OTHER CAPITAL OUTLAY' => 'OCO',
                'COE' => 'COE',
                default => 'NONE',
            };
            $groups[$c]['a'][$col] += $v;
            $name = strtoupper(trim((string) $r['sub_name']));
            [$item, $kid] = $name === '' ? ['No Sub-Component', null] : (self::DBM_SUB_LABELS[$name] ?? [mb_convert_case(mb_strtolower($name), MB_CASE_TITLE), null]);
            $it = &$groups[$c]['items'][$item];
            $it ??= ['a' => $zero(), 'kids' => [], 'reg' => [], 'pg' => [], 'sp' => []];
            $it['a'][$col] += $v;
            $mode = $c === 'PR' ? ($kind[$item] ?? '') : '';   // only the Sub-Components of PROJECT RELATED a sheet expands
            if ($mode === 'kids' && $kid !== null) {
                $it['kids'][$kid] ??= $zero();
                $it['kids'][$kid][$col] += $v;
            } elseif ($mode === 'region') {
                $rid = (string) $r['region_id'];
                $it['reg'][$rid] ??= ['label' => (string) $r['region_name'], 'code' => (string) $r['region_code'], 'a' => $zero()];
                $it['reg'][$rid]['a'][$col] += $v;
            } elseif ($mode === 'program') {
                $pgk = trim((string) $r['program_code']);
                $spk = trim((string) $r['sub_program_code']);
                $label = static fn (string $n, string $code, string $none): string => trim($n) !== '' ? trim($n) : ($code !== '' ? $code : $none);
                $it['pg'][$pgk] ??= ['label' => $label((string) $r['program_name'], $pgk, 'No Program'), 'a' => $zero()];
                $it['pg'][$pgk]['a'][$col] += $v;
                if ($spk !== '') {
                    $it['sp'][$pgk][$spk] ??= ['label' => $label((string) $r['sub_program_name'], $spk, 'No Sub-Program'), 'a' => $zero()];
                    $it['sp'][$pgk][$spk]['a'][$col] += $v;
                }
            }
            unset($it);
        }

        $sum = static function (array ...$parts) use ($zero): array {
            $t = $zero();
            foreach ($parts as $p) {
                foreach (array_keys($t) as $k) {
                    $t[$k] += $p[$k];
                }
            }

            return $t;
        };
        $any = static fn (array $a): bool => abs($a['fb']) + abs($a['co']) + abs($a['nf']) + abs($a['none']) >= 0.005;
        $row = static function (string $label, array $a, string $type, string $tone, int $d): array {
            $fb = round($a['fb'], 2);
            $co = round($a['co'], 2);
            $nf = round($a['nf'], 2);

            return ['depth' => $d, 'type' => $type, 'tone' => $tone, 'label' => $label,
                'source_total' => round($fb + $co + $nf, 2), 'source_fund_balance' => $fb, 'source_carry_over' => $co, 'source_new_funds' => $nf];
        };
        $spacer = ['depth' => 0, 'type' => 'spacer', 'tone' => 'spacer', 'label' => ''];
        // the Sub-Components of a group in the sheet's order (the known ones first, New Works before Carry-over Works; another name after them, "No Sub-Component" last)
        $order = array_flip(['Project Development', 'Housing Support', 'Land Acquisition/Assembly', 'Other Project Related Capital Outlay', 'NHA Building Construction and Repair',
            'Equipment Outlay', 'Personnel Services', 'MOOE']);
        $byOrder = static function (array $m) use ($order): array {
            uksort($m, static function (string $a, string $b) use ($order): int {
                $rank = static fn (string $l): int => $order[$l] ?? ($l === 'No Sub-Component' ? 2000 : 1000);

                return $rank($a) <=> $rank($b) ?: strcasecmp($a, $b);
            });

            return $m;
        };

        $all = $sum($groups['PR']['a'], $groups['OCO']['a'], $groups['COE']['a'], $groups['NONE']['a']);
        $rows = [$row($layout['grand'], $all, 'total', 'total', 0), $row('CAPITAL OUTLAY', $sum($groups['PR']['a'], $groups['OCO']['a']), 'group', 'group', 0)];
        foreach ([['PR', 'PROJECT RELATED'], ['OCO', 'OTHER CAPITAL OUTLAY'], ['COE', 'COE']] as [$k, $title]) {
            if ($k !== 'PR') {
                $rows[] = $spacer;
            }
            $rows[] = $row($title, $groups[$k]['a'], 'group', 'group', 0);
            foreach ($byOrder($groups[$k]['items']) as $item => $it) {
                if (!$any($it['a'])) {
                    continue;
                }
                $rows[] = $row($item, $it['a'], 'item', $k === 'PR' ? 'item_pr' : 'item', 1);   // the Sub-Components of PROJECT RELATED are bold in the sheet, the others plain
                $kids = $it['kids'];
                uksort($kids, static fn (string $x, string $y): int => (['New Works' => 0, 'Carry-over Works' => 1][$x] ?? 9) <=> (['New Works' => 0, 'Carry-over Works' => 1][$y] ?? 9));   // New Works first
                foreach ($kids as $kid => $a) {
                    if ($any($a)) {
                        $rows[] = $row($kid, $a, 'item', 'item', 2);
                    }
                }
                $regions = array_filter($it['reg'], static fn (array $e): bool => $any($e['a']));
                uksort($regions, static fn (string $x, string $y): int => (($x === 'central') <=> ($y === 'central')) ?: strcmp($regions[$x]['code'], $regions[$y]['code']));
                foreach ($regions as $e) {
                    $rows[] = $row($e['label'], $e['a'], 'item', 'item', 2);
                }
                $byCode = static function (array $m) use ($any): array {   // programs / sub-programs with an amount, in code order (a line with none last)
                    $m = array_filter($m, static fn (array $e): bool => $any($e['a']));
                    uksort($m, static fn (string $x, string $y): int => (($x === '') <=> ($y === '')) ?: strnatcmp($x, $y));

                    return $m;
                };
                foreach ($byCode($it['pg']) as $pgk => $pg) {
                    $rows[] = $row($pg['label'], $pg['a'], 'program', 'subgroup', 2);   // a program is bold, its sub-programs plain
                    foreach ($byCode($it['sp'][$pgk] ?? []) as $sp) {
                        $rows[] = $row($sp['label'], $sp['a'], 'subprogram', 'item', 3);
                    }
                }
            }
        }
        if ($any($groups['NONE']['a'])) {
            $rows[] = $spacer;
            $rows[] = $row('NO COMPONENT', $groups['NONE']['a'], 'group', 'group', 0);
        }

        return ['success' => true, 'data' => [
            'layout_by' => $layoutBy,
            'depth' => 0,
            'first_label' => $layout['first'],
            'summary' => true,
            'unsourced' => round($all['none'], 2),
            'title' => $layout['title'],
            'heading' => $layout['sheet'],
            'grand_label' => $layout['grand'],
            'include' => self::EXTRAS[$extra]['include'],
            'slug' => $layout['slug'],
            'unit' => $unit,
            'unit_label' => self::UNITS[$unit]['label'],
            'fiscal_year' => $f['fiscal_yr'] !== null ? 'FY '.$f['fiscal_yr'] : 'All fiscal years',
            'filters' => $this->describeFilters($f),
            'generated' => date('F j, Y'),
            'row_count' => $raw['data'] ? count(array_filter($rows, static fn (array $r): bool => $r['type'] !== 'spacer')) : 0,   // no budget lines at all = nothing to export
            'rows' => $rows,
            'grand' => array_intersect_key($rows[0], array_flip(array_keys(self::SOURCE_COLUMNS))),
        ] + self::columnSpec($extra)];
    }

    /** The filters in force, as readable lines — names, not ids. */
    private function describeFilters(array $f): array
    {
        $lines = [];
        $name = static function (string $sql): ?string {
            $v = App\ExecuteScalar($sql, 'DB');

            return $v !== null && $v !== false && trim((string) $v) !== '' ? trim((string) $v) : null;
        };
        $str = static fn (string $v): string => App\QuotedValue($v, DataType::STRING, 'DB');

        try {
            if ($f['type_of_fund_id'] !== null) {
                $lines[] = 'Type of Fund: '.($name('SELECT name FROM fims.type_of_fund WHERE type_of_fund_id = '.$f['type_of_fund_id']) ?? '#'.$f['type_of_fund_id']);
            }
            if ($f['component_id'] !== null) {
                $lines[] = 'Component: '.($name('SELECT name FROM fims.component_type WHERE component_type_id = '.$f['component_id']) ?? '#'.$f['component_id']);
            }
            if ($f['region_id'] !== '') {
                $lines[] = 'Region: '.($f['region_id'] === 'central' ? 'Central Office'
                    : ($name('SELECT rc_name FROM fims.responsibility_code WHERE rc_id = '.$str($f['region_id'])) ?? $f['region_id']));
            }
            if ($f['program_code'] !== '') {
                $p = $name('SELECT program_name FROM fims.program WHERE program_code = '.$str($f['program_code']));
                $lines[] = 'Program: '.($p !== null ? $p.' ('.$f['program_code'].')' : $f['program_code']);
            }
            if ($f['project_code'] !== '') {
                $lines[] = 'Project: '.$f['project_code'];
            }
            if ($f['account_id'] !== '') {
                $a = $name('SELECT account_code FROM fims.chart_of_accounts WHERE account_id = '.$str($f['account_id']));
                $lines[] = 'Account: '.($a ?? $f['account_id']);
            }
        } catch (\Throwable $e) {
            App\LogError('CobReportService::describeFilters '.$e->getMessage());   // the report is still right, just a name short
        }
        if ($f['search'] !== '') {
            $lines[] = 'Search: "'.$f['search'].'"';
        }

        return $lines;
    }

    // -------------------------------------------------------------------------
    // Formatting
    // -------------------------------------------------------------------------

    private static function decimals(string $unit): int
    {
        return $unit === 'full' ? 2 : 3;   // scaled units read like 34.716
    }

    /** As on the sheet: a dash for zero (also for anything that rounds to zero), a negative in brackets. */
    private static function fmt(float $v, string $unit): string
    {
        $d = self::decimals($unit);
        $x = round($v / self::UNITS[$unit]['divisor'], $d);
        if (abs($x) < 0.5 * 10 ** -$d) {
            return '-';
        }

        return $x < 0 ? '('.number_format(-$x, $d).')' : number_format($x, $d);
    }

    private static function h(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }


    /**
     * Whether a row is bold. A tree report (Per Region): a row that has rows printed under it (flatten() sets `bold`) — so the regional offices are plain when the report stops at them, and bold
     * when programs are printed under them. The summaries say it by tone — their totals, groups, sub-groups and the capitalised items under PROJECT RELATED are bold, other items are plain.
     */
    private static function isBold(array $r): bool
    {
        return !empty($r['bold']) || (isset($r['tone']) && in_array($r['tone'], ['total', 'group', 'subgroup', 'item_pr'], true));
    }

    /** A figure as it is printed: a negative is in brackets and a zero is left EMPTY (as the board slide does) — or is a dash, in the DBM sheets (EXTRAS `dash_zero`). */
    private static function cell(float $v, array $m): string
    {
        $t = self::fmt($v, $m['unit']);

        return $t === '-' && empty($m['dash_zero']) ? '' : $t;
    }

    /**
     * The lines under the table, '' when there is nothing to say: part of the budget is in no Source of Fund column — the budget lines of a request filed before the field existed have none,
     * so Total is less than the whole budget by that much.
     */
    private static function notes(array $m): string
    {
        $v = (float) ($m['unsourced'] ?? 0);
        if (abs($v) < 0.005) {
            return '';
        }

        return 'Note: '.self::fmt($v, $m['unit']).' ('.$m['unit_label'].') of the budget is on budget lines with no Source of Fund (requests filed before the field existed), '
            .(($m['head'] ?? 'beginning') === 'flat' ? 'so it is in none of the columns.' : 'so it is in none of the Total, Beginning Balance or New Funds columns.');
    }

    /** The line under the title: what the report covers and how deep it goes. */
    private static function subtitle(array $m): string
    {
        return 'Corporate Operating Budget — '.$m['include'];
    }

    /**
     * The column header, as HTML. Standard: two rows — the name | Total | Beginning Balance (Fund Balance, Carry-over Obligations) | New Funds. The DBM sheets (`head` 'flat'): one row
     * of its own headings. $th(text, attrs) draws one heading cell.
     */
    private static function headHtml(array $m, callable $th): string
    {
        if (($m['head'] ?? 'beginning') === 'flat') {
            $h = '<tr>'.$th($m['first_label'] ?? 'Name', ' width="40%"');
            foreach (self::colsOf($m) as $k) {
                $h .= $th($m['col_labels'][$k] ?? '', ' width="15%"');
            }

            return $h.'</tr>';
        }

        return '<tr>'.$th($m['first_label'] ?? 'Name', ' rowspan="2" width="40%"')
            .$th(self::SOURCE_COLUMNS['source_total'], ' rowspan="2" width="15%"')
            .$th(self::BEGINNING_BALANCE, ' colspan="2" width="30%"')
            .$th(self::SOURCE_COLUMNS['source_new_funds'], ' rowspan="2" width="15%"')
            .'</tr><tr>'.$th(self::SOURCE_COLUMNS['source_fund_balance']).$th(self::SOURCE_COLUMNS['source_carry_over']).'</tr>';
    }

    // -------------------------------------------------------------------------
    // The two looks (HTML, inline styles only: the same markup is shown in the page and laid out by Dompdf)
    // -------------------------------------------------------------------------

    /**
     * The PDF look, as an HTML fragment: navy cover, a two-row header, then the rows. A tree report has a grey total row first and plain rows (bold above a project, indented by level);
     * the summary has its own TOTAL rows (bold, no fills) and leaves a zero empty. $limit caps the body rows (the preview); null = all of them (the PDF).
     */
    public function pdfHtml(array $m, ?int $limit = null): string
    {
        $P = self::PDF;
        $summary = !empty($m['summary']);
        $headBg = self::HEAD;
        $fs = '7.5pt';
        $cell = static fn (string $extra): string => 'padding:4px 5px;border:1px solid '.self::PDF['line'].';font-size:'.$fs.';'.$extra;
        // $attrs: rowspan / colspan / width. The percent widths on the first row are what Dompdf honours.
        $th = static fn (string $text, string $attrs = '') => '<th'.$attrs.' style="background:#'.$headBg.';color:#ffffff;font-weight:bold;font-size:'.$fs.';'
            .'text-align:center;vertical-align:middle;padding:5px 3px;border:1px solid #ffffff;">'.self::h($text).'</th>';
        $rowHtml = function (array $r, string $labelStyle, string $style) use ($cell, $m): string {
            $h = '<tr><td style="'.$cell($style.$labelStyle).'">'.self::h($r['label']).'</td>';
            foreach (self::colsOf($m) as $k) {
                $h .= '<td style="'.$cell('text-align:right;white-space:nowrap;'.$style).'">'.self::h(self::cell((float) $r[$k], $m)).'</td>';
            }

            return $h.'</tr>';
        };
        $span = 1 + count(self::colsOf($m));   // the table's width in cells: the name and the amounts

        $body = '';
        if (!$summary) {
            $body .= $rowHtml(['label' => $m['grand_label']] + $m['grand'], '', 'color:'.$P['totalText'].';font-weight:bold;');
        }
        $shown = 0;
        foreach ($m['rows'] as $r) {
            if ($limit !== null && $shown >= $limit) {
                break;
            }
            $shown++;
            if ($r['type'] === 'spacer') {
                $body .= '<tr><td colspan="'.$span.'" style="height:6px;padding:0;border:0;"></td></tr>';

                continue;
            }
            $style = 'color:#1a1b21;font-weight:'.(self::isBold($r) ? 'bold' : 'normal').';';
            $body .= $rowHtml($r, 'padding-left:'.(4 + 10 * $r['depth']).'px;', $style);
        }
        if ($limit !== null && $m['row_count'] > $shown) {
            $body .= '<tr><td colspan="'.$span.'" style="'.$cell('text-align:center;color:#64748b;font-style:italic;').'">… '.($m['row_count'] - $shown)
                .' more row(s) — the file has all '.$m['row_count'].' rows.</td></tr>';
        }
        $note = self::notes($m);

        $meta = '<b style="color:#94a3b8;">Fiscal Year:</b> '.self::h($m['fiscal_year']).' &nbsp;|&nbsp; <b style="color:#94a3b8;">Amounts:</b> '.self::h($m['unit_label'])
            .' &nbsp;|&nbsp; <b style="color:#94a3b8;">Generated:</b> '.self::h($m['generated']);

        return '<div class="cobr-paper" style="font-family:\'DejaVu Sans\',Arial,sans-serif;color:#1a1b21;">'
            .'<table style="width:100%;border-collapse:collapse;margin-bottom:8px;"><tr><td style="background:#'.self::HEAD.';padding:14px 16px;">'
            .'<div style="font-size:8pt;font-weight:bold;color:'.$P['gold'].';letter-spacing:1px;">NATIONAL HOUSING AUTHORITY</div>'
            .'<div style="font-size:16pt;font-weight:bold;color:#ffffff;margin:4px 0;">'.self::h($m['title']).'</div>'
            .'<div style="font-size:9.5pt;color:#cbd5e1;margin-bottom:8px;">'.self::h(self::subtitle($m)).'</div>'
            .'<div style="font-size:8pt;color:#e2e8f0;">'.$meta.'</div></td></tr></table>'
            .($m['filters'] ? '<div style="font-size:7.5pt;color:#6b7280;font-style:italic;margin:0 0 8px;">Filters: '.self::h(implode('  |  ', $m['filters'])).'</div>' : '')
            .'<table style="width:100%;border-collapse:collapse;"><thead>'.self::headHtml($m, $th).'</thead><tbody>'.$body.'</tbody></table>'
            .($note !== '' ? '<div style="font-size:7pt;color:#6b7280;font-style:italic;margin-top:6px;">'.self::h($note).'</div>' : '')
            .'<div style="font-size:7pt;color:#94a3b8;text-align:center;margin-top:12px;">NHA Financial Information Management System (FIMS) | Generated: '.self::h($m['generated']).'</div>'
            .'</div>';
    }

    /** The Excel look, as an HTML fragment — plain title lines, a blue header, then the same rows as the PDF in the Excel palette (a tree report: a grey total row first). */
    public function xlsxHtml(array $m, ?int $limit = null): string
    {
        $X = self::XL;
        $summary = !empty($m['summary']);
        $line = static fn (string $c): string => 'border:1px solid '.$c.';padding:3px 6px;font-size:8pt;font-family:Arial,sans-serif;';
        $th = static fn (string $text, string $attrs = '') => '<th'.$attrs.' style="background:#'.self::XL['head'].';color:#ffffff;font-weight:bold;font-size:8pt;'
            .'font-family:Arial,sans-serif;text-align:center;vertical-align:middle;padding:5px 4px;border:1px solid #ffffff;">'.self::h($text).'</th>';
        $rowHtml = function (array $r, string $css, int $indent) use ($m): string {
            $h = '<tr><td style="'.$css.'padding-left:'.$indent.'px;">'.self::h($r['label']).'</td>';
            foreach (self::colsOf($m) as $k) {
                $h .= '<td style="'.$css.'text-align:right;white-space:nowrap;">'.self::h(self::cell((float) $r[$k], $m)).'</td>';
            }

            return $h.'</tr>';
        };
        $span = 1 + count(self::colsOf($m));   // the table's width in cells: the name and the amounts

        $body = '';
        if (!$summary) {
            $body .= $rowHtml(['label' => $m['grand_label']] + $m['grand'], $line('#'.$X['line']).'color:#000000;font-weight:bold;', 6);
        }
        $shown = 0;
        foreach ($m['rows'] as $r) {
            if ($limit !== null && $shown >= $limit) {
                break;
            }
            $shown++;
            if ($r['type'] === 'spacer' || (!$summary && $r['depth'] === 0)) {
                $body .= '<tr><td colspan="'.$span.'" style="height:5px;padding:0;"></td></tr>';   // a thin gap: between the two blocks, or before each first-level group
                if ($r['type'] === 'spacer') {
                    continue;
                }
            }
            $css = $line('#'.$X['line']).'color:#000000;font-weight:'.(self::isBold($r) ? 'bold' : 'normal').';';
            $body .= $rowHtml($r, $css, 6 + 10 * $r['depth']);
        }
        if ($limit !== null && $m['row_count'] > $shown) {
            $body .= '<tr><td colspan="'.$span.'" style="'.$line('#'.$X['line']).'text-align:center;color:#64748b;font-style:italic;">… '.($m['row_count'] - $shown)
                .' more row(s) — the file has all '.$m['row_count'].' rows.</td></tr>';
        }

        $sub = 'font-size:8.5pt;color:#595959;font-family:Arial,sans-serif;margin:2px 0;';
        $note = self::notes($m);

        return '<div class="cobr-paper" style="font-family:Arial,sans-serif;">'
            .'<div style="font-size:9pt;font-weight:bold;color:#'.$X['head'].';font-family:Arial,sans-serif;">NATIONAL HOUSING AUTHORITY</div>'
            .'<div style="font-size:15pt;font-weight:bold;color:#'.$X['head'].';font-family:Arial,sans-serif;margin:2px 0;">'.self::h($m['title']).'</div>'
            .'<div style="'.$sub.'">'.self::h(self::subtitle($m)).'</div>'
            .'<div style="'.$sub.'">Fiscal Year: '.self::h($m['fiscal_year']).'   |   Amounts: '.self::h($m['unit_label']).'   |   Generated: '.self::h($m['generated']).'</div>'
            .($m['filters'] ? '<div style="'.$sub.'">Filters: '.self::h(implode('   |   ', $m['filters'])).'</div>' : '')
            .'<table style="width:100%;border-collapse:collapse;margin-top:8px;"><thead>'.self::headHtml($m, $th).'</thead><tbody>'.$body.'</tbody></table>'
            .($note !== '' ? '<div style="'.$sub.'margin-top:6px;font-style:italic;">'.self::h($note).'</div>' : '')
            .'</div>';
    }

    // -------------------------------------------------------------------------
    // Files
    // -------------------------------------------------------------------------

    /**
     * @return array{success: bool, filename?: string, mime?: string, data?: string, httpCode?: int, message?: string}
     */
    public function render(array $m, string $format): array
    {
        if (!in_array($format, ['pdf', 'xlsx'], true)) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'Unsupported format: '.$format];
        }
        $stamp = date('Ymd');
        $name = $m['slug'].'_'.$stamp.'.'.$format;

        try {
            if ($format === 'pdf') {
                if ($m['row_count'] > self::PDF_MAX_ROWS) {
                    return ['success' => false, 'httpCode' => 413, 'message' => 'This report has '.$m['row_count'].' rows — too many for a PDF (the limit is '
                        .self::PDF_MAX_ROWS.'). Choose a shallower level or narrow the filters; Excel has no such limit.'];
                }
                $bytes = $this->pdf($m);

                return ['success' => true, 'filename' => $name, 'mime' => 'application/pdf', 'data' => base64_encode($bytes)];
            }

            return ['success' => true, 'filename' => $name, 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'data' => base64_encode($this->xlsx($m))];
        } catch (\Throwable $e) {
            App\LogError('CobReportService::render '.$format.' '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'The '.strtoupper($format).' could not be generated.'];
        }
    }

    /** The PDF: the preview's own HTML, A4 landscape, with "Page X of Y" on every page. */
    public function pdf(array $m): string
    {
        $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>@page { margin: 28pt 24pt 32pt 24pt; } body { margin: 0; font-family: "DejaVu Sans", sans-serif; }'
            .' thead { display: table-header-group; } tr { page-break-inside: avoid; }</style></head><body>'.$this->pdfHtml($m).'</body></html>';

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);   // a long report is slow to lay out; the default 30 s would cut it off
        }
        self::raiseMemoryLimit(self::PDF_MEMORY_BYTES);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultMediaType', 'print');
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        $dompdf->getCanvas()->page_script(static function (int $page, int $pages, $canvas, $fontMetrics) {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $text = 'Page '.$page.' of '.$pages;
            $canvas->text($canvas->get_width() - 24 - $fontMetrics->getTextWidth($text, $font, 7), $canvas->get_height() - 22, $text, $font, 7, [0.58, 0.64, 0.72]);
        });

        return $dompdf->output();
    }

    /** Raises memory_limit to $bytes when it is lower (never lowers it, never touches "no limit"). Public: FmrService renders its PDF the same way. */
    public static function raiseMemoryLimit(int $bytes): void
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return;
        }
        $current = (int) $limit * (['g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10][strtolower(substr($limit, -1))] ?? 1);
        if ($current < $bytes) {
            @ini_set('memory_limit', (string) $bytes);
        }
    }

    /**
     * The workbook: a title block, the two-row header, then the rows. A tree report has a grey total row first and a thin gap before each first-level row; the summary has its own TOTAL rows
     * (bold, no fills), a thin gap between its two blocks, and leaves a zero empty.
     */
    public function xlsx(array $m): string
    {
        $X = self::XL;
        $u = $m['unit'];
        $summary = !empty($m['summary']);
        $x = new XlsxWriter($m['heading']);
        $ncol = 1 + count(self::colsOf($m));   // the name and the amounts

        $font = static fn (array $o = []): array => array_merge(['name' => 'Arial', 'sz' => 10], $o);
        $sTitle = $x->style(['font' => $font(['bold' => true, 'color' => $X['head']])]);
        $sH1 = $x->style(['font' => $font(['sz' => 16, 'bold' => true, 'color' => $X['head']])]);
        $sSub = $x->style(['font' => $font(['sz' => 9, 'color' => '595959'])]);
        $thStyle = $x->style(['font' => $font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => $X['head'], 'border' => 'FFFFFF',
            'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]);

        // Cells keep the full peso value; each trailing comma in the format divides the SHOWN number by 1,000 (K = 1, M = 2, B = 3).
        // Three sections — positive; negative in brackets; zero: nothing, or a dash in the DBM sheets (`dash_zero`) — each scaled the same way.
        $dash = !empty($m['dash_zero']);
        $scaled = (self::decimals($u) === 2 ? '#,##0.00' : '#,##0.000').str_repeat(',', self::UNITS[$u]['commas']);
        $numFmt = $scaled.';('.$scaled.');'.($dash ? '"-"' : '');

        // one pair of styles per (bold, depth) combination, made on first use
        $styles = [];
        $styleFor = function (array $row, string $kind) use ($x, $font, $X, $numFmt, &$styles): int {
            $key = (int) self::isBold($row).'|'.$row['depth'].'|'.$kind;
            if (!isset($styles[$key])) {
                $base = ['font' => $font(['bold' => self::isBold($row)]), 'border' => $X['line']];
                $styles[$key] = $kind === 'label'
                    ? $x->style($base + ['align' => ['h' => 'left', 'v' => 'center', 'indent' => 1 + $row['depth'], 'wrap' => true]])
                    : $x->style($base + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => $numFmt]);
            }

            return $styles[$key];
        };
        $totalBase = ['font' => $font(['bold' => true]), 'border' => $X['line']];
        $totalLabel = $x->style($totalBase + ['align' => ['h' => 'left', 'v' => 'center']]);
        $totalNum = $x->style($totalBase + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => $numFmt]);

        $r = 0;
        $block = function (string $text, int $style, ?float $height = null) use ($x, &$r, $ncol): void {
            $x->set($r, 0, $text, $style);
            $x->merge($r, 0, $r, $ncol - 1);
            if ($height !== null) {
                $x->rowHeight($r, $height);
            }
            $r++;
        };
        $block('NATIONAL HOUSING AUTHORITY', $sTitle);
        $block($m['title'], $sH1, 24);   // "SOURCES AND USES OF FUNDS" / "USES OF FUNDS PER COMPONENT" / "USES OF FUNDS PER REGION"
        $block(self::subtitle($m), $sSub);
        $block('Fiscal Year: '.$m['fiscal_year'].'   |   Amounts: '.$m['unit_label'].'   |   Generated: '.$m['generated'], $sSub);
        if ($m['filters']) {
            $block('Filters: '.implode('   |   ', $m['filters']), $sSub);
        }
        $x->rowHeight($r++, 8);   // breathing room above the table

        // Header, two rows: the name | Total | Beginning Balance (Fund Balance, Carry-over Obligations) | New Funds. Every heading but the two under Beginning Balance is merged
        // down both rows; the cells a merge covers get the header style too, so the borders and the fill run unbroken.
        // The DBM sheets have ONE header row of their own headings instead.
        if (($m['head'] ?? 'beginning') === 'flat') {
            $x->set($r, 0, $m['first_label'] ?? 'Name', $thStyle);
            $c = 1;
            foreach (self::colsOf($m) as $k) {
                $x->set($r, $c++, $m['col_labels'][$k] ?? '', $thStyle);
            }
            $x->rowHeight($r, 30);
            $r += 1;
        } else {
            $h1 = $r;
            $h2 = $r + 1;
            $headings = [0 => $m['first_label'] ?? 'Name', 1 => self::SOURCE_COLUMNS['source_total'], 4 => self::SOURCE_COLUMNS['source_new_funds']];   // column index => heading
            foreach ($headings as $col => $label) {
                $x->set($h1, $col, $label, $thStyle);
                $x->set($h2, $col, '', $thStyle);
                $x->merge($h1, $col, $h2, $col);
            }
            $x->set($h1, 2, self::BEGINNING_BALANCE, $thStyle);
            $x->set($h1, 3, '', $thStyle);
            $x->merge($h1, 2, $h1, 3);
            $x->set($h2, 2, self::SOURCE_COLUMNS['source_fund_balance'], $thStyle);
            $x->set($h2, 3, self::SOURCE_COLUMNS['source_carry_over'], $thStyle);
            $x->rowHeight($h1, 22);
            $x->rowHeight($h2, 32);   // "Carry-over Obligations" wraps onto two lines
            $r += 2;
        }

        if (!$summary) {
            $x->set($r, 0, $m['grand_label'], $totalLabel);
            $c = 1;
            foreach (self::colsOf($m) as $k) {
                $x->set($r, $c++, (float) ($m['grand'][$k] ?? 0), $totalNum);
            }
            $x->rowHeight($r++, 20);
        }

        foreach ($m['rows'] as $row) {
            if ($row['type'] === 'spacer') {
                $x->rowHeight($r++, 8);   // a thin gap between the summary's two blocks
                continue;
            }
            if (!$summary && $row['depth'] === 0) {
                $x->rowHeight($r++, 6);   // a thin gap between first-level groups, as in the template
            }
            $x->set($r, 0, $row['label'], $styleFor($row, 'label'));
            $c = 1;
            foreach (self::colsOf($m) as $k) {
                $zeroBlank = !$dash && abs(round((float) $row[$k], 2)) < 0.005;   // a zero is left empty (or, with `dash_zero`, written as 0 and shown as a dash by the format)
                $x->set($r, $c++, $zeroBlank ? '' : (float) $row[$k], $styleFor($row, 'num'));
            }
            $x->rowHeight($r++, $summary ? (self::isBold($row) ? 20 : 17) : ($row['depth'] === 0 ? 20 : 16));
        }
        $x->rowHeight($r++, 8);
        if (($note = self::notes($m)) !== '') {
            $block($note, $sSub);
        }
        $block('NHA Financial Information Management System (FIMS) | Generated: '.$m['generated'], $sSub);

        $x->colWidth(0, 60);
        for ($c = 1; $c < $ncol; $c++) {
            $x->colWidth($c, 22);
        }

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // One call for the route
    // -------------------------------------------------------------------------

    /**
     * 'json' -> the model plus both previews (capped); 'pdf' / 'xlsx' -> the file. A failure is { success: false, httpCode, message }.
     */
    public function report(string $layoutBy, int $depth, array $filters, string $scopeRcId, string $unit, string $format): array
    {
        if (!in_array($format, self::FORMATS, true)) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'format must be one of: '.implode(', ', self::FORMATS)];
        }
        $built = $this->build($layoutBy, $depth, $filters, $scopeRcId, $unit, (string) ($filters['extra'] ?? ''));   // `extra` = the dialog's tab filter
        if (!$built['success']) {
            return $built;
        }
        $m = $built['data'];

        if ($format === 'json') {
            $m['preview_pdf'] = $this->pdfHtml($m, self::PREVIEW_MAX_ROWS);
            $m['preview_xlsx'] = $this->xlsxHtml($m, self::PREVIEW_MAX_ROWS);
            $m['rows'] = array_slice($m['rows'], 0, self::PREVIEW_MAX_ROWS);   // the page has no use for more; the file is built from the full model

            return ['success' => true, 'data' => $m];
        }

        return $this->render($m, $format);
    }
}
