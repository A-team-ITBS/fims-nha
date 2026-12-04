<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Financial Monitoring Report (FMR) — SRS 1.1.2.7. Generated on demand from the COB, never stored: there is no FMR table and no saved history.
 *
 * Seven reports (the old FMR page's, same names and layouts), each a tree of figures over the APPROVED budget requests — the very roll-up the COB page shows
 * (CobService::rollup(), so only Approved requests, only what the caller's RC may see, one Fiscal Year range):
 *
 *   fundsraised     Funds Raised by Source                       Type of Fund > Component > Sub-Component > Program > Sub-Program > Project
 *   fundsobligated  Funds Obligated and Balances by Source       (same tree)
 *   obligatedbyuse  Funds Obligated by Use                       Component > Sub-Component > Program > Sub-Program > Project   (CobService layout 'use')
 *   disbursedbyuse  Funds Disbursed by Use                       (same tree)
 *   fundsvstarget   Funds Raised vs Target                       by Source
 *   statusoffunds   Status of Funds                              by Source
 *   corpreceipts    Status of Corporate and Other Receipts       the Corporate Receipt fund only: Component > Sub-Component > Program
 *
 * WHERE THE FIGURES COME FROM. The old FMR was built on the old COB preparation's fund balance, carry-over obligations and new funds, and on its own obligation /
 * voucher tables; none of those has a source in the new system (see COB-MONITORING.md, "Not in this version"). So, per row of the COB tree:
 *
 *   Revised Budget      revised_amount       the Revised Amount (Approved Amount + the amendments / realignments) — the target
 *   Funds Raised        fundsRaised()        the SAME Revised Amount. Nothing records funds raised apart from the budget, so the report shows the budget in its place
 *                                            (% to Budget is therefore 100 and the Difference of "vs Target" is 0). fundsRaised() is the one place to change when a real
 *                                            source of funds raised exists
 *   Funds Obligated     rfa_approved + laa_issued     what approved RFAs and issued LAAs have drawn from the CBAs (an outstanding CBA is a reservation, not an obligation)
 *   Funds Disbursed     disbursement         what the disbursement vouchers of those RFAs / LAAs have disbursed
 *   Balance             Funds Raised - Funds Obligated
 *   Accounts Payable    Funds Obligated - Funds Disbursed
 *
 * The by-Source layouts had Beginning Balances (Fund Balance, Carry-over Obligations) and New Funds sections above the tree, and "Obligated by Use" a Carry Over /
 * Current split; with no source for those they are gone (the Obligated column splits into RFA Approved / LAA Issued instead).
 *
 * SUB-COMPONENTS, named as in the COB's Generate Report (CobService::SUB_LABELS; "No Sub-Component" for a line with none), are a level under every Component. A COE budget request has no
 * program or project, so COE stops at them (Personnel Services, MOOE) where every other component goes on to Program > Sub-Program > Project. It is the roll-up's `$withSubComponents`
 * option (CobService::rollup()); the totals do not change.
 *
 *   options()   what the page's form offers: the fiscal years that have approved data, the seven reports and their levels, the units
 *   summary()   the KPI cards, for the Fiscal Year range chosen
 *   build()     the report model — rows with their figures, the column layout, the meta (title, fiscal year, unit, date)
 *   report()    one call for the route: 'json' (the model's header + the two looks) | 'pdf' | 'xlsx' (the file: { filename, mime, data: base64 })
 *
 * The two looks are HTML built here: reportHtml() is the on-screen report (the modal's "Report" view), printHtml() the print sheet — a complete page, plain black on
 * white with dotted row lines like the printed report. The page shows the print sheet in a "Print Preview" frame and prints that frame, and the PDF (Dompdf) is laid out
 * from the very same HTML, so what is previewed is what prints. The Excel file keeps full peso values; only its number format scales them.
 */
class FmrService
{
    public const FORMATS = ['json', 'pdf', 'xlsx'];
    /** A PDF past this many rows is refused (Dompdf lays the whole table out in memory — see CobReportService::PDF_MAX_ROWS); Excel has no such limit. */
    public const PDF_MAX_ROWS = 600;

    /** unit key (the COB page's own) => [label of the drop-down, phrase on the report, divisor, trailing commas of the Excel number format]. */
    public const UNITS = [
        'full' => ['label' => 'Up to Last Centavo', 'phrase' => 'up to the last centavo', 'divisor' => 1, 'commas' => 0],
        'thousand' => ['label' => 'In Thousands', 'phrase' => 'in Thousands', 'divisor' => 1e3, 'commas' => 1],
        'million' => ['label' => 'In Millions', 'phrase' => 'in Millions', 'divisor' => 1e6, 'commas' => 2],
        'billion' => ['label' => 'In Billions', 'phrase' => 'in Billions', 'divisor' => 1e9, 'commas' => 3],
    ];

    /**
     * The trees the reports are drawn from: the CobService layout, the node types top to bottom (a report goes "down to" one of them — a program with no Sub-Program
     * simply has no row of that type), what each level is called, and the row style of each type (see the look tables below).
     */
    private const TREES = [
        'source' => [
            'layout_by' => 'fund_source',
            'types' => ['fund', 'component', 'subcomponent', 'program', 'subprogram', 'project'],
            'labels' => ['Type of Fund', 'Component', 'Sub-Component', 'Program', 'Sub-Program', 'Projects'],
            'styles' => ['fund' => 'fund', 'component' => 'comp', 'subcomponent' => 'cat', 'program' => 'cat', 'subprogram' => 'sub', 'project' => 'proj'],
        ],
        'use' => [
            'layout_by' => 'use',
            'types' => ['component', 'subcomponent', 'program', 'subprogram', 'project'],
            'labels' => ['Component', 'Sub-Component', 'Program', 'Sub-Program', 'Projects'],
            'styles' => ['component' => 'section', 'subcomponent' => 'comp', 'program' => 'cat', 'subprogram' => 'sub', 'project' => 'proj'],
        ],
        // the Corporate Receipt fund's own components, sub-components and programs: the by-Source tree, cut to that fund (corporateRows())
        'corp' => [
            'layout_by' => 'fund_source',
            'types' => ['component', 'subcomponent', 'program'],
            'labels' => ['Component', 'Sub-Component', 'Program'],
            'styles' => ['component' => 'fund', 'subcomponent' => 'comp', 'program' => 'cat'],
        ],
    ];

    /**
     * One entry per report. cols: [figure, kind amt|pct|pcts (pcts = a whole-number percent with its % sign), the narrowest print width in % of the page — a column is made
     * wider when its figures need it, see fitPrint()]. head: the header after the first cell — a plain entry spans both header rows, an entry with `kids` sits over its
     * sub-headings (one column each); "\n" breaks a line.
     */
    private const REPORTS = [
        'fundsraised' => [
            'tree' => 'source', 'lead' => 'Source', 'title' => 'Funds Raised by Source', 'slug' => 'Funds_Raised_by_Source',
            'desc' => 'Funds raised against the revised budget — by type of fund, component, program, sub-program and project',
            'about' => 'Funds raised against the revised budget, by source of funds — Type of Fund › Component › Program › Sub-Program › Project.',
            'note' => '% to Budget = Funds Raised ÷ Revised Budget  ·  % to Total Accom. = Funds Raised ÷ Total Funds Raised',
            'basis' => 'Revised Budget and Funds Raised are both the Revised Amount of the Approved budget requests: funds raised are not recorded apart from the budget.',
            'orient' => 'portrait', 'printPt' => 8,
            'cols' => [['revised', 'amt', 22], ['raised', 'amt', 22], ['pctBudget', 'pct', 9], ['pctAccom', 'pct', 11]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => '% To', 'kids' => [['t' => 'Budget'], ['t' => "Total\nAccom."]]]],
        ],
        'fundsobligated' => [
            'tree' => 'source', 'lead' => 'Source', 'title' => 'Funds Obligated and Balances by Source', 'slug' => 'Funds_Obligated_and_Balances_by_Source',
            'desc' => 'Funds raised, obligated and disbursed, and the balance remaining — by type of fund, component, program, sub-program and project',
            'about' => 'Funds raised, obligated and disbursed, and the balance remaining, by source of funds — Type of Fund › Component › Program › Sub-Program › Project.',
            'note' => 'Balance = Funds Raised − Funds Obligated  ·  % to Total = Funds Obligated ÷ Total Funds Obligated  ·  % to Funds Raised = Balance ÷ Funds Raised  ·  % to Total Accom. = Balance ÷ Total Balance',
            'basis' => 'Funds Raised = the Revised Amount  ·  Funds Obligated = RFA Approved + LAA Issued  ·  Funds Disbursed = the disbursement vouchers of those RFAs / LAAs.',
            'orient' => 'landscape', 'printPt' => 7,
            'cols' => [['revised', 'amt', 8.5], ['raised', 'amt', 8.5], ['obligated', 'amt', 8.5], ['disbursed', 'amt', 8.5], ['pctTotal', 'pct', 4.5],
                ['pctOblRaised', 'pct', 6.5], ['pctDisbObl', 'pct', 6.5], ['balance', 'amt', 8.5], ['pctBalRaised', 'pct', 5], ['pctBalAccom', 'pct', 5.5]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => "Funds\nObligated"], ['t' => "Funds\nDisbursed"], ['t' => "% To\nTotal"],
                ['t' => "% Obligated\nvs.\nFunds Raised"], ['t' => "% Disbursed\nvs.\nObligated"], ['t' => 'Balance'], ['t' => '% To', 'kids' => [['t' => "Funds\nRaised"], ['t' => "Total\nAccom."]]]],
        ],
        'obligatedbyuse' => [
            'tree' => 'use', 'lead' => 'Use', 'title' => 'Funds Obligated by Use', 'slug' => 'Funds_Obligated_by_Use',
            'desc' => 'Funds raised and obligated against the revised budget — by component, program, sub-program and project',
            'about' => 'Funds raised and obligated against the revised budget, by use of funds — Component › Program › Sub-Program › Project.',
            'note' => 'Obligated Total = RFA Approved + LAA Issued  ·  % to Budget = Funds Obligated ÷ Revised Budget  ·  % to Total Actual = Funds Obligated ÷ Total Funds Obligated',
            'basis' => 'Funds Raised = the Revised Amount  ·  Funds Obligated = what approved RFAs and issued LAAs have drawn from the CBAs.',
            'orient' => 'landscape', 'printPt' => 7.5,
            'cols' => [['revised', 'amt', 11], ['raised', 'amt', 11], ['obligated', 'amt', 11], ['rfa', 'amt', 11], ['laa', 'amt', 11], ['pctOblBudget', 'pct', 8], ['pctTotal', 'pct', 9]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => 'Obligated', 'kids' => [['t' => 'Total'], ['t' => "RFA\nApproved"], ['t' => "LAA\nIssued"]]],
                ['t' => '% To', 'kids' => [['t' => 'Budget'], ['t' => "Total\nActual"]]]],
        ],
        'disbursedbyuse' => [
            'tree' => 'use', 'lead' => 'Use', 'title' => 'Funds Disbursed by Use', 'slug' => 'Funds_Disbursed_by_Use',
            'desc' => 'Funds raised, obligated and disbursed against the revised budget — by component, program, sub-program and project',
            'about' => 'Funds raised, obligated and disbursed against the revised budget, by use of funds — Component › Program › Sub-Program › Project.',
            'note' => '% to Funds Raised = Funds Disbursed ÷ Funds Raised  ·  % to Funds Obligated = Funds Disbursed ÷ Funds Obligated  ·  % to Funds Disbursed = Funds Disbursed ÷ Total Funds Disbursed',
            'basis' => 'Funds Raised = the Revised Amount  ·  Funds Obligated = RFA Approved + LAA Issued  ·  Funds Disbursed = the disbursement vouchers of those RFAs / LAAs.',
            'orient' => 'landscape', 'printPt' => 7.5,
            'cols' => [['revised', 'amt', 12], ['raised', 'amt', 12], ['obligated', 'amt', 12], ['disbursed', 'amt', 12], ['pctDisbRaised', 'pct', 8], ['pctDisbObl', 'pct', 8], ['pctDisbTotal', 'pct', 9]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => 'Obligated'], ['t' => 'Disbursed'],
                ['t' => '% To', 'kids' => [['t' => "Funds\nRaised"], ['t' => "Funds\nObligated"], ['t' => "Funds\nDisbursed"]]]],
        ],
        'fundsvstarget' => [
            'tree' => 'source', 'lead' => 'Sources of Funds', 'title' => 'Funds Raised vs Target', 'slug' => 'Funds_Raised_vs_Target', 'zeroAsNumber' => true,
            'desc' => 'Funds raised against the revised budget (the target) and the difference — by type of fund, component, program, sub-program and project',
            'about' => 'Funds raised against the revised budget (the target), and the difference, by source of funds — Type of Fund › Component › Program › Sub-Program › Project.',
            'note' => 'Difference = Funds Raised − Revised Budget  ·  % of Raised over Budget = Funds Raised ÷ Revised Budget',
            'basis' => 'Revised Budget and Funds Raised are both the Revised Amount of the Approved budget requests, so the Difference is nil until funds raised are recorded apart from the budget.',
            'orient' => 'portrait', 'printPt' => 8,
            'cols' => [['revised', 'amt', 20], ['raised', 'amt', 20], ['difference', 'amt', 18], ['pctBudget', 'pcts', 12]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => 'Difference'], ['t' => "% Of Raised\nOver Budget"]],
        ],
        'statusoffunds' => [
            'tree' => 'source', 'lead' => 'Sources of Funds', 'title' => 'Status of Funds', 'slug' => 'Status_of_Funds',
            'desc' => 'Funds raised, utilized (obligated) and disbursed, the fund balance and the accounts payable — by type of fund, component, program, sub-program and project',
            'about' => 'Funds raised, utilized (obligated) and disbursed, the fund balance and the accounts payable, by source of funds — Type of Fund › Component › Program › Sub-Program › Project.',
            'note' => 'Funds Utilized = Funds Obligated  ·  Fund Balance = Funds Raised − Funds Utilized  ·  % of Utilized/Raised = Funds Utilized ÷ Funds Raised  ·  % of Disbursed/Utilized = Funds Disbursed ÷ Funds Utilized  ·  Accounts Payable = Funds Utilized − Funds Disbursed',
            'basis' => 'Funds Raised = the Revised Amount  ·  Funds Utilized = RFA Approved + LAA Issued  ·  Funds Disbursed = the disbursement vouchers of those RFAs / LAAs.',
            'orient' => 'landscape', 'printPt' => 7.5,
            'cols' => [['revised', 'amt', 9], ['raised', 'amt', 9], ['obligated', 'amt', 9], ['balance', 'amt', 9], ['pctOblRaised', 'pcts', 8], ['disbursed', 'amt', 9], ['pctDisbObl', 'pcts', 8], ['payable', 'amt', 9]],
            'head' => [['t' => "Revised\nBudget"], ['t' => "Funds\nRaised"], ['t' => "Funds\nUtilized"], ['t' => "Fund\nBalance"], ['t' => "% Of\nUtilized/\nRaised"],
                ['t' => "Funds\nDisbursed"], ['t' => "% Of\nDisbursed/\nUtilized"], ['t' => "Accounts\nPayable"]],
        ],
        'corpreceipts' => [
            'tree' => 'corp', 'lead' => '', 'title' => 'Status of Corporate and Other Receipts', 'slug' => 'Status_of_Corporate_and_Other_Receipts', 'asOf' => true,
            'desc' => 'The Corporate Receipts fund: funds raised, and the obligations and payments charged against it — by component and program',
            'about' => 'The Corporate Receipts fund: funds raised, and the obligations and payments charged against it — by component and program.',
            'warn' => "No data source yet: the receipts detail (A. Per AMD's Collection Report and the lines beneath it) and the Cash column are not recorded in the system, so they are left blank. The Funds figures come from the Approved COB of the Corporate Receipt fund.",
            'note' => "a/ Net of Refund & Retainer's Fee (Outsourcing), and Trust Funds  ·  b/ Includes the following: Income from Joint Venture, Admin Fees, Miscellaneous Income  ·  Balance after Obligation/Payment = Funds Raised − Obligations",
            'basis' => 'Funds Raised = the Revised Amount  ·  Obligations = RFA Approved + LAA Issued  ·  Payments = the disbursement vouchers of those RFAs / LAAs.',
            'empty' => 'No Corporate Receipt records found for the selected fiscal year range.',
            'orient' => 'portrait', 'printPt' => 8,
            'cols' => [['col1', 'amt', 18], ['col2', 'amt', 18]],
            'head' => [['t' => 'Raised', 'kids' => [['t' => 'Funds'], ['t' => 'Cash']]]],
        ],
    ];

    /** The look of each row style on screen: [fill, text colour, bold]. The print sheet and the Excel file are plain: only a bold is kept. */
    private const LOOK = [
        'total' => ['#d0dff0', '#0f172a', true],
        'section' => ['#dbe4f0', '#0f172a', true],
        'fund' => ['#f0f4f8', '#0f172a', true],
        'comp' => ['#f8fafc', '#334155', false],
        'cat' => ['#fdfdfe', '#475569', false],
        'sub' => ['#fdfdfe', '#52606d', false],
        'proj' => ['#ffffff', '#64748b', false],
        'caption' => ['#ffffff', '#334155', true],
    ];

    /** The corporate report's Section I detail: a printed form with no data behind it (blank amounts). [style, depth, label] */
    private const CORP_RECEIPTS = [
        ['fund', 1, "A. Per AMD's Collection Report"],
        ['comp', 2, 'Collections from Operations'],
        ['proj', 3, "ICR/Lease Rental (Net of Refund & Retainer's Fee (Outsourcing)) a/"],
        ['proj', 3, 'Mortgage Take-Out'],
        ['comp', 2, 'Other Receipts:'],
        ['proj', 3, 'Interest on Savings & Investment'],
        ['proj', 3, 'Miscellaneous b/'],
        ['proj', 3, 'Trusteeship Fees'],
        ['proj', 3, 'Sale of Institutional Lots from Mt. Pinatubo'],
    ];

    private CobService $cob;

    public function __construct(?CobService $cob = null)
    {
        $this->cob = $cob ?? new CobService();
    }

    // -------------------------------------------------------------------------
    // What the page offers, and its KPI cards
    // -------------------------------------------------------------------------

    /** @return array{success: bool, data?: array, httpCode?: int, message?: string} */
    public function options(string $scopeRcId = ''): array
    {
        $o = $this->cob->filterOptions($scopeRcId);
        if (!$o['success']) {
            return $o;
        }
        $reports = [];
        foreach (self::REPORTS as $id => $r) {
            $reports[] = ['id' => $id, 'name' => $r['title'], 'desc' => $r['desc'], 'levels' => $this->levelLabels($r['tree'])];
        }

        return ['success' => true, 'data' => [
            'fiscal_years' => $o['data']['fiscal_years'],
            'units' => array_map(static fn (array $u): string => $u['label'], self::UNITS),
            'reports' => $reports,
        ]];
    }

    /**
     * The KPI cards for the Fiscal Year range: the COB's own summary, read as the FMR reads it (Revised, Obligated = RFA + LAA, Disbursed, Payable, Balance).
     *
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function summary(array $filters, string $scopeRcId = ''): array
    {
        $s = $this->cob->summary($filters, $scopeRcId);
        if (!$s['success']) {
            return $s;
        }
        $d = $s['data'];
        $m = $this->metrics($d);

        return ['success' => true, 'data' => [
            'requests' => $d['requests'], 'programs' => $d['programs'], 'projects' => $d['projects'],
            'revised' => $m['revised'], 'obligated' => $m['obligated'], 'disbursed' => $m['disbursed'],
            'payable' => $m['obligated'] - $m['disbursed'], 'balance' => $m['raised'] - $m['obligated'],
            'outstanding_cba' => (float) ($d['cba_requested'] ?? 0),
            'obligation_rate' => self::pctOf($m['obligated'], $m['revised']),
            'disbursement_rate' => self::pctOf($m['disbursed'], $m['obligated']),
        ]];
    }

    // -------------------------------------------------------------------------
    // The figures
    // -------------------------------------------------------------------------

    /**
     * Funds raised. There is no record of funds raised apart from the budget (the old FMR's fund balance + carry-over + new funds have no source in the new system),
     * so it is the Revised Amount. THE one place to change when a real source exists.
     */
    private static function fundsRaised(array $n): float
    {
        return (float) ($n['revised_amount'] ?? 0);
    }

    /** The base figures of a COB node (a row, a group or the total). */
    private function metrics(array $n): array
    {
        $rfa = (float) ($n['rfa_approved'] ?? 0);
        $laa = (float) ($n['laa_issued'] ?? 0);

        return [
            'revised' => (float) ($n['revised_amount'] ?? 0),
            'raised' => self::fundsRaised($n),
            'obligated' => $rfa + $laa,
            'rfa' => $rfa,
            'laa' => $laa,
            'disbursed' => (float) ($n['disbursement'] ?? 0),
        ];
    }

    private static function pctOf(float $a, float $b): float
    {
        return $b > 0 ? $a / $b * 100 : 0.0;
    }

    /** The figures every layout can pick a column from, worked out from the base ones and the report's totals. */
    private function derive(array $r, array $total): array
    {
        $r['balance'] = $r['raised'] - $r['obligated'];
        $r['difference'] = $r['raised'] - $r['revised'];
        $r['payable'] = $r['obligated'] - $r['disbursed'];
        $totalBalance = $total['raised'] - $total['obligated'];
        $r['pctBudget'] = self::pctOf($r['raised'], $r['revised']);
        $r['pctAccom'] = self::pctOf($r['raised'], $total['raised']);
        $r['pctTotal'] = self::pctOf($r['obligated'], $total['obligated']);
        $r['pctOblRaised'] = self::pctOf($r['obligated'], $r['raised']);
        $r['pctDisbObl'] = self::pctOf($r['disbursed'], $r['obligated']);
        $r['pctBalRaised'] = self::pctOf($r['balance'], $r['raised']);
        $r['pctBalAccom'] = self::pctOf($r['balance'], $totalBalance);
        $r['pctOblBudget'] = self::pctOf($r['obligated'], $r['revised']);
        $r['pctDisbRaised'] = self::pctOf($r['disbursed'], $r['raised']);
        $r['pctDisbTotal'] = self::pctOf($r['disbursed'], $total['disbursed']);

        return $r;
    }

    /** "Type of Fund", "Type of Fund + Component", … — what "down to this level" includes, shallowest first. */
    private function levelLabels(string $tree): array
    {
        $labels = self::TREES[$tree]['labels'];
        $out = [];
        foreach ($labels as $i => $_) {
            $out[] = implode(' + ', array_slice($labels, 0, $i + 1));
        }

        return $out;
    }

    // -------------------------------------------------------------------------
    // Model
    // -------------------------------------------------------------------------

    /**
     * @return array{success: bool, data?: array, httpCode?: int, message?: string}
     */
    public function build(string $report, array $filters, string $scopeRcId = '', string $unit = 'full', string $title = '', int $depth = 99): array
    {
        if (!isset(self::REPORTS[$report])) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'Unknown report: '.$report];
        }
        $cfg = self::REPORTS[$report];
        $tree = self::TREES[$cfg['tree']];
        $depth = max(0, min(count($tree['types']) - 1, $depth));   // "down to" a level the report has; 99 = all the way
        $unit = isset(self::UNITS[$unit]) ? $unit : 'full';

        // $withSubComponents (the last flag): every Component goes down to its Sub-Components, and COE stops there (Personnel Services, MOOE) — it has no program or project. See rollup()
        $rolled = $this->cob->rollup($tree['layout_by'], $filters, $scopeRcId, false, false, false, false, true);
        if (!$rolled['success']) {
            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to load the report data.'];
        }

        $f = $this->cob->normalizeFilters($filters);
        $oneYear = $f['fiscal_yr'] !== null || ($f['fiscal_yr_from'] !== null && $f['fiscal_yr_from'] === $f['fiscal_yr_to']);
        $fy = $this->fiscalYearLabel($f);
        $total = $this->metrics($rolled['totals']);
        $extra = [];

        if ($cfg['tree'] === 'corp') {
            [$rows, $hasData, $extra['fund_line']] = $this->corporateRows($rolled['data'], $depth);
        } else {
            $rows = [['style' => 'total', 'depth' => 0, 'label' => 'TOTAL'] + $total];
            $this->flatten($rolled['data'], array_slice($tree['types'], 0, $depth + 1), $tree['styles'], !$oneYear, $rows);
            $rows = array_map(fn (array $r): array => $this->derive($r, $total), $rows);
            $hasData = $rolled['data'] !== [];
        }

        $title = trim(preg_replace('/[\x00-\x1f]+/', ' ', $title) ?? '');
        $title = function_exists('mb_substr') ? mb_substr($title, 0, 150) : substr($title, 0, 150);

        $model = [
            'report' => $report,
            'title' => $cfg['title'],
            'lead' => $cfg['lead'],
            'about' => $cfg['about'],
            'note' => $cfg['note'],
            'basis' => $cfg['basis'],
            'warn' => $cfg['warn'] ?? '',
            'empty' => $cfg['empty'] ?? 'No approved budget found for the selected fiscal year range.',
            'orient' => $cfg['orient'],
            'print_pt' => $cfg['printPt'],
            'zero_as_number' => !empty($cfg['zeroAsNumber']),
            'cols' => $cfg['cols'],
            'head' => $cfg['head'],
            'include' => $this->levelLabels($cfg['tree'])[$depth],
            'report_title' => $title !== '' ? $title : 'Financial Monitoring Report — '.$fy,
            'fiscal_year' => $fy,
            'unit' => $unit,
            'unit_label' => self::UNITS[$unit]['phrase'],
            'as_of' => !empty($cfg['asOf']) ? 'As of '.date('F j, Y') : '',
            'fund_line' => $extra['fund_line'] ?? '',
            'generated' => date('F j, Y'),
            'slug' => 'FMR_'.$cfg['slug'].'_'.preg_replace('/[^A-Za-z0-9]+/', '_', $fy),
            'has_data' => $hasData,
            'row_count' => count($rows),
            'rows' => $rows,
        ];
        // the print sheet's font size and column widths, from the figures this report really has (so none is wider than its column)
        [$model['print_pt'], $model['col_w']] = self::fitPrint($model);

        return ['success' => true, 'data' => $model];
    }

    private function fiscalYearLabel(array $f): string
    {
        if ($f['fiscal_yr'] !== null) {
            return 'FY '.$f['fiscal_yr'];
        }
        [$a, $b] = [$f['fiscal_yr_from'], $f['fiscal_yr_to']];
        if ($a !== null && $b !== null) {
            return $a === $b ? 'FY '.$a : 'FY '.$a.'–'.$b;
        }

        return $a !== null ? 'FY '.$a.' onward' : ($b !== null ? 'up to FY '.$b : 'All fiscal years');
    }

    /**
     * COB tree -> flat, ordered rows { style, depth, label, ...the base figures }. A node is kept when its type is one of $types, the levels the report goes down to;
     * depth is how far down the tree the row really sits (a project directly under a program is one step in, not two).
     * Under a Component come its Sub-Components (rollup()'s $withSubComponents); COE stops there, because a COE request has no program or project.
     */
    private function flatten(array $nodes, array $types, array $styles, bool $showYear, array &$rows, int $depth = 0): void
    {
        foreach ($nodes as $n) {
            if (!in_array($n['type'], $types, true)) {
                continue;   // a deeper level than the report asks for — and so is everything below it
            }
            $rows[] = [
                'style' => $styles[$n['type']] ?? 'proj',
                'depth' => $depth + 1,   // the TOTAL row is depth 0, so the first level of the tree is 1 — as on the old FMR
                // a project is budgeted once per request: with several fiscal years in the report the year tells the copies apart
                'label' => (string) $n['label'].($n['type'] === 'project' && $showYear && !empty($n['fiscal_yr']) ? ' · FY '.$n['fiscal_yr'] : ''),
            ] + $this->metrics($n);
            if (!empty($n['children'])) {
                $this->flatten($n['children'], $types, $styles, $showYear, $rows, $depth + 1);
            }
        }
    }

    /**
     * Status of Corporate and Other Receipts: the by-Source tree cut to the Corporate Receipt fund (the same name test CobService orders the funds by). Section I is its funds raised
     * over the printed form's blank detail lines; Section II its obligations / payments by Component > Sub-Component > Program; the last row is what is left. A cell with no figure is null (blank).
     *
     * @return array{0: array, 1: bool, 2: string} the rows, whether there is any data, "Fund type: …"
     */
    private function corporateRows(array $funds, int $depth): array
    {
        $own = array_values(array_filter($funds, static fn (array $n): bool => $n['type'] === 'fund' && preg_match('/corporate.*receipt/i', (string) $n['label']) === 1));
        if (!$own) {
            return [[], false, ''];
        }
        // components of the fund(s), a component of two funds counted once
        $components = [];
        foreach ($own as $fund) {
            $components = $this->mergeNodes($components, $fund['children'] ?? []);
        }
        $all = ['revised_amount' => 0.0, 'rfa_approved' => 0.0, 'laa_issued' => 0.0, 'disbursement' => 0.0];
        foreach ($own as $fund) {
            foreach ($all as $k => $_) {
                $all[$k] += (float) ($fund[$k] ?? 0);
            }
        }
        $t = $this->metrics($all);

        $rows = [];
        $add = static function (string $style, int $d, string $label, ?float $c1, ?float $c2, array $text = []) use (&$rows): void {
            $rows[] = ['style' => $style, 'depth' => $d, 'label' => $label, 'col1' => $c1, 'col2' => $c2] + ($text ? ['text' => $text] : []);
        };
        $add('section', 0, 'I. CORPORATE AND OTHER RECEIPTS', $t['raised'], null);
        foreach (self::CORP_RECEIPTS as [$style, $d, $label]) {
            $add($style, $d, $label, null, null);
        }
        $add('caption', 0, '', null, null, ['col1' => 'OBLIGATIONS', 'col2' => 'PAYMENTS']);
        $add('section', 0, 'II. OBLIGATIONS/DISBURSEMENTS', $t['obligated'], $t['disbursed']);
        foreach ($components as $c) {
            $m = $this->metrics($c);
            $add('fund', 1, (string) $c['label'], $m['obligated'], $m['disbursed']);
            if ($depth >= 1) {   // + Sub-Component (COE has nothing below them)
                foreach ($c['children'] ?? [] as $s) {
                    if ($s['type'] !== 'subcomponent') {
                        continue;
                    }
                    $sm = $this->metrics($s);
                    $add('comp', 2, (string) $s['label'], $sm['obligated'], $sm['disbursed']);
                    if ($depth >= 2) {   // + Program
                        foreach ($s['children'] ?? [] as $p) {
                            if ($p['type'] !== 'program') {
                                continue;
                            }
                            $pm = $this->metrics($p);
                            $add('cat', 3, (string) $p['label'], $pm['obligated'], $pm['disbursed']);
                        }
                    }
                }
            }
        }
        $add('total', 0, 'Balance after Obligation/Payment', $t['raised'] - $t['obligated'], null);

        return [$rows, true, 'Fund type: '.implode(', ', array_map(static fn (array $n): string => (string) $n['label'], $own))];
    }

    /** Adds $nodes to $into by key — the amounts of a node already there are summed, its children merged the same way. */
    private function mergeNodes(array $into, array $nodes): array
    {
        foreach ($nodes as $n) {
            $key = $n['type'].':'.$n['key'];
            if (!isset($into[$key])) {
                $into[$key] = $n;
                continue;
            }
            foreach (CobService::AMOUNT_KEYS as $k) {
                $into[$key][$k] = (float) ($into[$key][$k] ?? 0) + (float) ($n[$k] ?? 0);
            }
            $into[$key]['children'] = array_values($this->mergeNodes(
                array_column(array_map(static fn (array $c): array => [$c['type'].':'.$c['key'], $c], $into[$key]['children'] ?? []), 1, 0),
                $n['children'] ?? []
            ));
        }

        return $into;
    }

    // -------------------------------------------------------------------------
    // Formatting
    // -------------------------------------------------------------------------

    private static function h(?string $s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Text with "\n" line breaks, as HTML. */
    private static function lines(string $s): string
    {
        return str_replace("\n", '<br>', self::h($s));
    }

    /**
     * An amount as on the printed report: a dash for zero (or 0.00 / 0.000 where the report asks), a negative one in brackets, three decimals once the amounts are scaled.
     * Anything under half a centavo is zero — a difference of two sums can land a hair off it.
     */
    private static function amt(float $v, string $unit, bool $zeroAsNumber): string
    {
        $d = $unit === 'full' ? 2 : 3;
        if (abs($v) < 0.005) {
            return $zeroAsNumber ? number_format(0, $d) : '-';
        }
        $x = round(abs($v) / self::UNITS[$unit]['divisor'], $d);
        $s = number_format($x, $d);

        return $v < 0 && $x > 0 ? '('.$s.')' : $s;
    }

    private static function pct(float $v): string
    {
        return (string) (int) round($v);
    }

    /** The text of one cell of a row: a caption, a blank (null), an amount or a percent. */
    private static function cell(array $m, array $col, array $r): string
    {
        [$k, $kind] = $col;
        if (isset($r['text']) && array_key_exists($k, $r['text'])) {
            return (string) $r['text'][$k];
        }
        $v = $r[$k] ?? null;
        if ($v === null) {
            return '';
        }

        return $kind === 'amt' ? self::amt((float) $v, $m['unit'], $m['zero_as_number']) : ($kind === 'pcts' ? self::pct((float) $v).'%' : self::pct((float) $v));
    }

    /** The print sheet's cell padding (td / th: 3px each side) in pt, and the margin of error left in every column. */
    private const CELL_PAD_PT = 4.5;
    private const CELL_SLACK_PT = 3.0;
    /** fitPrint(): the first (tree) column keeps at least this many pt, and the font is never shrunk below MIN_PRINT_PT to get it. */
    private const MIN_LABEL_PT = 150.0;
    private const MIN_PRINT_PT = 5.5;
    /** The row styles the print sheet draws bold (printHtml()'s CSS) — bold is the wider face, and the totals are the biggest figures. */
    private const BOLD_STYLES = ['total', 'section', 'fund', 'caption'];

    /** The width of a text in em, in DejaVu Sans (the PDF's font) — a hair over the real advances, so a cell sized from it is never short. */
    private static function textEm(string $s, bool $bold): float
    {
        $em = 0.0;
        foreach ($s === '' ? [] : str_split($s) as $c) {
            $em += match (true) {
                ctype_digit($c) => $bold ? 0.70 : 0.64,
                $c === ',' || $c === '.' => $bold ? 0.39 : 0.33,
                $c === '(' || $c === ')' => $bold ? 0.47 : 0.40,
                $c === '-' => $bold ? 0.43 : 0.37,
                $c === '%' => $bold ? 0.97 : 0.89,
                default => $bold ? 0.85 : 0.75,   // a letter (a caption such as OBLIGATIONS): upper case, the widest
            };
        }

        return $em;
    }

    /**
     * The printed font size and the width (%) of each figure column, worked out from what is really printed: the widest text of each column (bold where its row is) at the
     * font size, plus the cell's padding — never less than the layout's own width (the headings fit that). The old fixed width assumed 13 digits in the regular weight
     * ("34,268,845,001.80"), which a bold total, or several fiscal years added up (102,806,535,005.40), does not fit: Dompdf never squeezes a number, it overflows onto its
     * neighbour. When the columns would leave the tree column (the first one) under MIN_LABEL_PT, the font is shrunk a quarter point at a time, to MIN_PRINT_PT, until they fit.
     *
     * @return array{0: float, 1: list<float>} [font size in pt, width % of each column]
     */
    private static function fitPrint(array $m): array
    {
        $pageWidthPt = $m['orient'] === 'landscape' ? 774.0 : 527.0;   // A4 less the 12 mm margins
        $em = [];   // the widest text of each column, in em — it does not depend on the font size
        foreach ($m['cols'] as $i => $col) {
            $em[$i] = 0.0;
            foreach ($m['rows'] as $r) {
                $em[$i] = max($em[$i], self::textEm(self::cell($m, $col, $r), in_array($r['style'], self::BOLD_STYLES, true)));
            }
        }
        $pt = (float) $m['print_pt'];
        while (true) {
            $w = [];
            foreach ($m['cols'] as $i => $col) {
                $w[$i] = max((float) $col[2], ceil(($em[$i] * $pt + self::CELL_PAD_PT + self::CELL_SLACK_PT) / $pageWidthPt * 1000) / 10);
            }
            if ((100.0 - array_sum($w)) / 100.0 * $pageWidthPt >= self::MIN_LABEL_PT || $pt - 0.25 < self::MIN_PRINT_PT) {
                return [$pt, $w];
            }
            $pt -= 0.25;
        }
    }

    /** The print width (%) of the $i-th figure column: fitPrint()'s (build() stores it as `col_w`); a model without it gets the layout's own. The first column takes what is left. */
    private static function colWidth(array $m, int $i): float
    {
        return (float) ($m['col_w'][$i] ?? $m['cols'][$i][2]);
    }

    // -------------------------------------------------------------------------
    // The header: two rows — the first cell and the plain headings span both, a heading with `kids` sits over its sub-headings
    // -------------------------------------------------------------------------

    /**
     * @param \Closure $th (string $text, array $attrs, string $kind src|plain|group|kid, ?float $widthPercent): string — draws one cell
     */
    private function headRows(array $m, \Closure $th): string
    {
        $lead = 100.0;
        foreach (array_keys($m['cols']) as $i) {
            $lead -= self::colWidth($m, $i);
        }
        $r1 = $th($m['lead'], ['rowspan' => 2], 'src', max($lead, 15.0));
        $r2 = '';
        $i = 0;
        foreach ($m['head'] as $h) {
            if (!empty($h['kids'])) {
                $w = 0.0;
                foreach ($h['kids'] as $k) {
                    $w += self::colWidth($m, $i);
                    $r2 .= $th($k['t'], [], 'kid', self::colWidth($m, $i));
                    $i++;
                }
                $r1 .= $th($h['t'], ['colspan' => count($h['kids'])], 'group', $w);
            } else {
                $r1 .= $th($h['t'], ['rowspan' => 2], 'plain', self::colWidth($m, $i));
                $i++;
            }
        }

        return '<tr class="h1">'.$r1.'</tr><tr class="h2">'.$r2.'</tr>';
    }

    // -------------------------------------------------------------------------
    // The two looks
    // -------------------------------------------------------------------------

    /**
     * The report on screen — the modal's "Report" view: a navy cover, the about strip, the title, the table with its rows tinted by style, the notes. A fragment (it carries its own
     * <style>, every rule under .fmrp), drawn from the theme's variables where it has them.
     */
    public function reportHtml(array $m): string
    {
        $css = '.fmrp{font-family:inherit;color:#1a1b21}'
            .'.fmrp .cov{background:var(--afims-heading-fill,#000E3E);padding:14px 20px;border-radius:8px 8px 0 0}'
            .'.fmrp .cov p{margin:0}.fmrp .cov .tag{color:var(--afims-warning,#FCD20F);font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;margin-bottom:2px}'
            .'.fmrp .cov .ttl{color:#fff;font-size:16px;font-weight:700}.fmrp .cov .sub{color:#c7ccd9;font-size:11px;margin-top:4px}'
            .'.fmrp .about{background:var(--afims-surface-subtle,#F4F7FA);padding:10px 20px;border:1px solid var(--afims-border,#E4ECF2);border-top:0;font-size:11px;color:#62657E;font-style:italic}'
            .'.fmrp .rtitle{text-align:center;margin:16px 0 6px;color:var(--afims-danger,#DC3545);font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.06em}'
            .'.fmrp .warn{background:#FFF8DB;color:#7E6908;border:1px solid #FCD20F;border-radius:6px;padding:8px 12px;margin:0 0 10px;font-size:11px}'
            .'.fmrp .scroll{overflow:auto;max-height:480px;border:1px solid var(--afims-border,#E4ECF2)}'
            .'.fmrp table{width:100%;border-collapse:collapse}.fmrp thead{position:sticky;top:0;z-index:2}'
            // the app's global CSS styles every th / td: custom.js sets td, th to 1em !important and the module theme (afims-ui.css) repaints table headers, so the sizes here are
            // !important too — and the header cells carry theirs inline (see $th below), the one thing no stylesheet rule can override
            .'.fmrp th{padding:8px 10px;text-align:center;border:1px solid #1e3a6e;min-width:70px;font-size:10px!important;line-height:1.3!important}'
            .'.fmrp th.src{text-align:left;min-width:240px}.fmrp th.plain{min-width:90px}'
            .'.fmrp td{padding:6px 10px;border:1px solid #E4ECF2;font-size:11px!important;line-height:1.4!important}'
            .'.fmrp td.n{text-align:right;font-family:"IBM Plex Mono",monospace;white-space:nowrap}'
            .'.fmrp td.none{text-align:center;padding:14px;color:#62657E}'
            .'.fmrp .notes{font-size:10px;color:#6b7280;margin:8px 0 0;line-height:1.5}';
        foreach (self::LOOK as $style => [$fill, $color, $bold]) {
            $css .= ".fmrp tr.s-{$style} td{background:{$fill};color:{$color};font-weight:".($bold ? '700' : '400').'}';
        }

        // inline !important: nothing in the page's stylesheets (the global th rules above all) can make these headers anything but the report's own small, white-on-navy caps
        $thLook = 'background:#0f2045!important;color:#fff!important;font-size:10px!important;font-weight:700!important;line-height:1.3!important;text-transform:uppercase!important;letter-spacing:0!important';
        $th = static function (string $t, array $attrs, string $kind, ?float $w) use ($thLook): string {
            $a = '';
            foreach ($attrs as $k => $v) {
                $a .= ' '.$k.'="'.$v.'"';
            }

            return '<th'.$a.' class="'.$kind.'" style="'.$thLook.'">'.self::lines($t).'</th>';
        };
        $ncols = count($m['cols']) + 1;
        $body = '';
        foreach ($m['rows'] as $r) {
            $body .= '<tr class="s-'.$r['style'].'"><td style="padding-left:'.(10 + 16 * $r['depth']).'px">'.self::h($r['label']).'</td>';
            foreach ($m['cols'] as $c) {
                $body .= '<td class="n">'.self::h(self::cell($m, $c, $r)).'</td>';
            }
            $body .= '</tr>';
        }
        if (!$m['has_data']) {
            $body .= '<tr><td class="none" colspan="'.$ncols.'">'.self::h($m['empty']).'</td></tr>';
        }
        $sub = [$m['report_title'], $m['fiscal_year'], 'Generated '.$m['generated']];

        return '<div class="fmrp"><style>'.$css.'</style>'
            .'<div class="cov"><p class="tag">National Housing Authority · FIMS</p><p class="ttl">FINANCIAL MONITORING REPORT</p><p class="sub">'.self::h(implode('  ·  ', $sub)).'</p></div>'
            .'<div class="about">'.self::h($m['about']).' &nbsp;<strong>Amounts ('.self::h($m['unit_label']).')</strong>'
            .($m['as_of'] !== '' ? ' &nbsp;·&nbsp; <strong>'.self::h($m['as_of']).'</strong>' : '').($m['fund_line'] !== '' ? ' &nbsp;·&nbsp; '.self::h($m['fund_line']) : '').'</div>'
            .'<p class="rtitle">'.self::h($m['title']).'</p>'
            .($m['warn'] !== '' ? '<div class="warn">'.self::h($m['warn']).'</div>' : '')
            .'<div class="scroll"><table><thead>'.$this->headRows($m, $th).'</thead><tbody>'.$body.'</tbody></table></div>'
            .'<p class="notes">'.self::h($m['note']).'<br>'.self::h($m['basis']).'</p></div>';
    }

    /**
     * The print sheet: a complete page, black on white, dotted row lines, the tree indented — what the printed report looks like. Shown in the page's Print Preview frame and
     * printed from it; the PDF is laid out from this same HTML. Plain CSS only (it has to survive Dompdf): percent widths on the first header row, no colgroup.
     */
    public function printHtml(array $m): string
    {
        $land = $m['orient'] === 'landscape';
        $pt = $m['print_pt'];
        $th = static function (string $t, array $attrs, string $kind, ?float $w): string {
            $a = '';
            foreach ($attrs as $k => $v) {
                $a .= ' '.$k.'="'.$v.'"';
            }

            return '<th'.$a.' class="'.$kind.'"'.($w !== null ? ' style="width:'.round($w, 2).'%"' : '').'>'.self::lines($t).'</th>';
        };
        $ncols = count($m['cols']) + 1;
        $body = '';
        foreach ($m['rows'] as $r) {
            // a little air above each block, as on the printed report
            if ($r['style'] === 'section' || ($r['style'] === 'fund' && $r['depth'] === 1)) {
                $body .= '<tr class="gap"><td colspan="'.$ncols.'"></td></tr>';
            }
            $body .= '<tr class="r-'.$r['style'].'"><td class="lbl" style="padding-left:'.(4 + 12 * $r['depth']).'px">'.self::h($r['label']).'</td>';
            foreach ($m['cols'] as $c) {
                $body .= '<td class="n">'.self::h(self::cell($m, $c, $r)).'</td>';
            }
            $body .= '</tr>';
        }
        if (!$m['has_data']) {
            $body .= '<tr><td class="none" colspan="'.$ncols.'">'.self::h($m['empty']).'</td></tr>';
        }
        $meta = ['Fiscal Year: '.$m['fiscal_year'], 'Amounts '.$m['unit_label']];
        if ($m['fund_line'] !== '') {
            $meta[] = $m['fund_line'];
        }

        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>FMR - '.self::h($m['title']).'</title><style>'
            .'@page{size:A4 '.($land ? 'landscape' : 'portrait').';margin:12mm}'
            // body only, NOT html: Dompdf applies the @page margin to the root <html> element, so `html{margin:0}` cancelled it — the PDF came out with no
            // margins at all (the table ran to the paper's edge, and the last rows of a page printed under the "Page X of Y" footer). A browser's own `html` has no margin.
            .'body{margin:0;padding:0}'
            .'body{font-family:"DejaVu Sans",Arial,Helvetica,sans-serif;font-size:9pt;color:#000}'
            .'@media screen{body{background:#E5E7EB;padding:18px 0}.sheet{width:'.($land ? '297mm' : '210mm').';min-height:'.($land ? '210mm' : '297mm').';margin:0 auto;padding:12mm;background:#fff;box-shadow:0 2px 14px rgba(0,0,0,.28)}}'
            .'.hdr{text-align:center;margin-bottom:10px}.hdr .org{font-size:9pt;font-weight:bold;letter-spacing:.5px}'
            .'.hdr h1{font-size:13pt;margin:3px 0 4px;text-transform:uppercase}.hdr .sub{font-size:8pt;color:#333;margin:1px 0}.hdr .asof{font-size:10pt;font-weight:bold;margin:0 0 4px}'
            .'.warn{font-size:7.5pt;font-style:italic;color:#7a3b00;border:1px dashed #b45309;padding:3px 6px;margin:0 0 8px}'
            .'table{width:100%;border-collapse:collapse;table-layout:fixed}thead{display:table-header-group}tr{page-break-inside:avoid}'
            .'th{font-size:'.$pt.'pt;font-weight:bold;text-align:center;text-transform:uppercase;padding:3px;vertical-align:bottom;border-bottom:1.5pt solid #000}'
            .'tr.h1 th{border-top:1.5pt solid #000}th.src{text-align:left}th.group{border-bottom:1pt solid #000}'
            .'td{font-size:'.$pt.'pt;padding:2px 3px;border-bottom:1px dotted #8a8a8a;vertical-align:bottom;line-height:1.25}'
            .'td.lbl{text-align:left}td.n{text-align:right;white-space:nowrap}td.none{text-align:center;padding:14px}'
            .'tr.r-total td,tr.r-section td,tr.r-fund td,tr.r-caption td{font-weight:bold}'
            .'tr.r-total td{border-top:1px solid #000;border-bottom:1px solid #000}tr.gap td{height:5px;padding:0;border:0}'
            .'.foot{margin-top:12px;font-size:7pt;color:#555;text-align:center;line-height:1.5}'
            .'</style></head><body><div class="sheet">'
            .'<div class="hdr"><div class="org">NATIONAL HOUSING AUTHORITY</div><h1>'.self::h($m['title']).'</h1>'
            .($m['as_of'] !== '' ? '<div class="asof">'.self::h($m['as_of']).'</div>' : '')
            .'<div class="sub">'.self::h($m['report_title']).'</div><div class="sub">'.self::h(implode(' · ', $meta)).'</div></div>'
            .($m['warn'] !== '' ? '<div class="warn">'.self::h($m['warn']).'</div>' : '')
            .'<table><thead>'.$this->headRows($m, $th).'</thead><tbody>'.$body.'</tbody></table>'
            .'<div class="foot">'.self::h($m['note']).'<br>'.self::h($m['basis']).'<br>NHA Financial Information Management System (FIMS) | Generated: '.self::h($m['generated']).'</div>'
            .'</div></body></html>';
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
        $name = $m['slug'].'_'.date('Ymd').'.'.$format;

        try {
            if ($format === 'pdf') {
                if ($m['row_count'] > self::PDF_MAX_ROWS) {
                    return ['success' => false, 'httpCode' => 413, 'message' => 'This report has '.$m['row_count'].' rows — too many for a PDF (the limit is '
                        .self::PDF_MAX_ROWS.'). Choose a shallower level or a narrower fiscal year range; Excel has no such limit.'];
                }

                return ['success' => true, 'filename' => $name, 'mime' => 'application/pdf', 'data' => base64_encode($this->pdf($m))];
            }

            return ['success' => true, 'filename' => $name, 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($this->xlsx($m))];
        } catch (\Throwable $e) {
            App\LogError('FmrService::render '.$format.' '.$e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'The '.strtoupper($format).' could not be generated.'];
        }
    }

    /** The PDF: the print sheet's own HTML, A4, in the report's orientation, with "Page X of Y" on every page. */
    public function pdf(array $m): string
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);   // a long report is slow to lay out; the default 30 s would cut it off
        }
        CobReportService::raiseMemoryLimit(CobReportService::PDF_MEMORY_BYTES);
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultMediaType', 'print');
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($this->printHtml($m), 'UTF-8');
        $dompdf->setPaper('A4', $m['orient']);
        $dompdf->render();
        $dompdf->getCanvas()->page_script(static function (int $page, int $pages, $canvas, $fontMetrics) {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $text = 'Page '.$page.' of '.$pages;
            $canvas->text($canvas->get_width() - 34 - $fontMetrics->getTextWidth($text, $font, 7), $canvas->get_height() - 26, $text, $font, 7, [0.35, 0.35, 0.35]);
        });

        return $dompdf->output();
    }

    /**
     * The workbook: title lines, the two header rows (merged as on the print sheet), then the rows — bold where the report is, indented by level. Cells keep the full peso
     * value; each trailing comma of the number format divides the SHOWN number by 1,000 (K = 1, M = 2, B = 3). A percent is a whole number.
     */
    public function xlsx(array $m): string
    {
        $u = $m['unit'];
        $x = new XlsxWriter(substr($m['title'], 0, 31));   // an Excel sheet name is 31 characters at most (the titles are ASCII)
        $ncol = 1 + count($m['cols']);
        $font = static fn (array $o = []): array => array_merge(['name' => 'Arial', 'sz' => 10], $o);

        $sOrg = $x->style(['font' => $font(['bold' => true, 'color' => '1F497D'])]);
        $sH1 = $x->style(['font' => $font(['sz' => 15, 'bold' => true, 'color' => '1F497D'])]);
        $sSub = $x->style(['font' => $font(['sz' => 9, 'color' => '595959'])]);
        $sWarn = $x->style(['font' => $font(['sz' => 9, 'italic' => true, 'color' => '7A3B00']), 'align' => ['wrap' => true, 'v' => 'top']]);
        $sHead = $x->style(['font' => $font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => '1F497D', 'border' => 'FFFFFF', 'align' => ['h' => 'center', 'v' => 'center', 'wrap' => true]]);
        $sHeadL = $x->style(['font' => $font(['bold' => true, 'color' => 'FFFFFF']), 'fill' => '1F497D', 'border' => 'FFFFFF', 'align' => ['h' => 'left', 'v' => 'center', 'wrap' => true]]);

        $base = ($u === 'full' ? '#,##0.00' : '#,##0.000').str_repeat(',', self::UNITS[$u]['commas']);
        $amtFmt = $m['zero_as_number'] ? $base.';('.$base.')' : $base.';('.$base.');"-"';
        $fmt = ['amt' => $amtFmt, 'pct' => '0', 'pcts' => '0"%"'];
        $styles = [];
        $styleFor = function (string $style, int $depth, string $kind) use ($x, $font, $fmt, &$styles): int {
            $key = $style.'|'.$depth.'|'.$kind;
            if (!isset($styles[$key])) {
                $bold = self::LOOK[$style][2];
                $def = ['font' => $font(['bold' => $bold])] + ($style === 'total' ? ['fill' => 'D9D9D9'] : []);
                $styles[$key] = $kind === 'label'
                    ? $x->style($def + ['align' => ['h' => 'left', 'v' => 'center', 'indent' => $depth, 'wrap' => true]])
                    : $x->style($def + ['align' => ['h' => 'right', 'v' => 'center'], 'numFmt' => $fmt[$kind]]);
            }

            return $styles[$key];
        };

        $r = 0;
        $block = function (string $text, int $style, ?float $height = null) use ($x, &$r, $ncol): void {
            $x->set($r, 0, $text, $style);
            $x->merge($r, 0, $r, $ncol - 1);
            if ($height !== null) {
                $x->rowHeight($r, $height);
            }
            $r++;
        };
        $block('NATIONAL HOUSING AUTHORITY', $sOrg);
        $block(strtoupper($m['title']), $sH1, 22);
        if ($m['as_of'] !== '') {
            $block($m['as_of'], $sSub);
        }
        $block($m['report_title'], $sSub);
        $block(implode('   |   ', array_filter(['Fiscal Year: '.$m['fiscal_year'], 'Amounts: '.$m['unit_label'], $m['fund_line'], 'Generated: '.$m['generated']])), $sSub);
        $x->rowHeight($r++, 8);

        // header: two rows, the same cells as the print sheet
        $h1 = $r;
        $h2 = $r + 1;
        $x->set($h1, 0, strtoupper($m['lead']), $sHeadL);
        $x->set($h2, 0, '', $sHeadL);
        $x->merge($h1, 0, $h2, 0);
        $c = 1;
        foreach ($m['head'] as $h) {
            if (!empty($h['kids'])) {
                $x->set($h1, $c, strtoupper(str_replace("\n", ' ', $h['t'])), $sHead);
                foreach ($h['kids'] as $i => $k) {
                    if ($i > 0) {
                        $x->set($h1, $c + $i, '', $sHead);
                    }
                    $x->set($h2, $c + $i, strtoupper(str_replace("\n", ' ', $k['t'])), $sHead);
                }
                $x->merge($h1, $c, $h1, $c + count($h['kids']) - 1);
                $c += count($h['kids']);
            } else {
                $x->set($h1, $c, strtoupper(str_replace("\n", ' ', $h['t'])), $sHead);
                $x->set($h2, $c, '', $sHead);
                $x->merge($h1, $c, $h2, $c);
                $c++;
            }
        }
        $x->rowHeight($h1, 30);
        $x->rowHeight($h2, 30);
        $r = $h2 + 1;

        foreach ($m['rows'] as $row) {
            $x->set($r, 0, $row['label'], $styleFor($row['style'], $row['depth'], 'label'));
            foreach ($m['cols'] as $i => [$k, $kind]) {
                $style = $styleFor($row['style'], $row['depth'], $kind);
                if (isset($row['text']) && array_key_exists($k, $row['text'])) {
                    $x->set($r, $i + 1, (string) $row['text'][$k], $style);
                } elseif (($row[$k] ?? null) !== null) {
                    // an amount keeps its full value; a percent is the whole number it is printed as
                    $x->set($r, $i + 1, $kind === 'amt' ? (float) $row[$k] : (float) (int) round((float) $row[$k]), $style);
                }
            }
            $x->rowHeight($r++, 16);
        }
        if (!$m['has_data']) {
            $block($m['empty'], $sSub);
        }
        $x->rowHeight($r++, 8);
        if ($m['warn'] !== '') {
            $x->set($r, 0, $m['warn'], $sWarn);
            $x->merge($r, 0, $r, $ncol - 1);
            $x->rowHeight($r++, 30);
        }
        $block($m['note'], $sSub);
        $block($m['basis'], $sSub);
        $block('NHA Financial Information Management System (FIMS) | Generated: '.$m['generated'], $sSub);

        $x->colWidth(0, 58);
        foreach ($m['cols'] as $i => [, $kind]) {
            $x->colWidth($i + 1, $kind === 'amt' ? 18 : 14);
        }

        return $x->render();
    }

    // -------------------------------------------------------------------------
    // One call for the route
    // -------------------------------------------------------------------------

    /**
     * 'json' -> the report's header, row count and the two looks (the rows themselves stay on the server); 'pdf' / 'xlsx' -> the file.
     * A failure is { success: false, httpCode, message }.
     */
    public function report(string $report, array $filters, string $scopeRcId, string $unit, string $title, int $depth, string $format): array
    {
        if (!in_array($format, self::FORMATS, true)) {
            return ['success' => false, 'httpCode' => 400, 'message' => 'format must be one of: '.implode(', ', self::FORMATS)];
        }
        $built = $this->build($report, $filters, $scopeRcId, $unit, $title, $depth);
        if (!$built['success']) {
            return $built;
        }
        $m = $built['data'];

        if ($format === 'json') {
            $m['report_html'] = $this->reportHtml($m);
            $m['print_html'] = $this->printHtml($m);
            unset($m['rows']);

            return ['success' => true, 'data' => $m];
        }

        return $this->render($m, $format);
    }
}
