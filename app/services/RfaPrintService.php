<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * RFA (Request for Fund Allotment) print form — model + HTML (legal paper).
 * Printed through PrintService::print('RFA', …); DOCX: scripts/gen_rfa_docx.js.
 * Ported from the old FMD gen_rfa_docx.js (RFA_Form_No_* variants 1a–2d).
 */
class RfaPrintService
{
    // The physical RFA forms (RFA_Form_No_*): who fills in the number + the type line.
    private const RFA_VARIANTS = [
        '1a'  => ['filled_out_by' => 'FMD',                          'type' => 'GOODS AND SERVICES – Php 30 Million and below (STAFF)'],
        '1a2' => ['filled_out_by' => 'FMD',                          'type' => 'GOODS AND SERVICES – Php 30 Million and below (STAFF)'],
        '1b'  => ['filled_out_by' => 'FMD',                          'type' => 'INFRASTRUCTURE (STAFF)'],
        '2a'  => ['filled_out_by' => 'Regional Offices',             'type' => 'GOODS AND SERVICES – Php 30 Million and below (REGIONAL OFFICE)'],
        '2b'  => ['filled_out_by' => 'FMD',                          'type' => 'GOODS AND SERVICES – ABOVE Php 30 Million (REGIONAL OFFICE)'],
        '2c'  => ['filled_out_by' => 'Regional Office/Finance Unit', 'type' => 'INFRASTRUCTURE – Php 50 Million and below (REGIONAL OFFICE)'],
        '2d'  => ['filled_out_by' => 'FMD',                          'type' => 'INFRASTRUCTURE – ABOVE Php 50 Million (REGIONAL OFFICE)'],
    ];

    // PDF: longest last RFA particulars line (chars) kept on the amount's row.
    private const RFA_AMOUNT_ROW_MAX = 300;

    /** Requesting office's uac.departments.department_type (MAIN → STAFF form). */
    private function departmentType(array $p): string
    {
        if (trim((string) ($p['requesting_department_type'] ?? '')) !== '') {
            return strtoupper(trim((string) $p['requesting_department_type']));
        }
        $id = (int) ($p['requesting_department_id'] ?? 0) ?: (int) ($p['requesting_region_id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        try {
            return strtoupper((string) App\ExecuteScalar('SELECT department_type FROM uac.departments WHERE department_id = ' . $id, 'DB'));
        } catch (\Throwable $e) {
            App\LogError('RfaPrintService::departmentType ' . $e->getMessage());

            return '';
        }
    }

    /**
     * The COB figures Part II's b, c and g are worked out from — the payload's `cob_line_item_ids` (the budget line items / COBs THIS RFA itself
     * draws on, any number of them) read through CobService::figuresForLines(), summed over just those lines. null when there are none to read.
     *
     * @return array{fund_balance: float, account_payable: float, disbursement: float, rfa_approved: float}|null
     */
    private function cobFigures(array $p): ?array
    {
        $ids = $p['cob_line_item_ids'] ?? null;
        if (!is_array($ids) || !$ids) {
            return null;
        }

        return (new CobService())->figuresForLines($ids);
    }

    /**
     * Part II's a ("Total estimated cost for the Project") — the WHOLE project's own Total Revised Amount plus its Account Payable, summed
     * across every budget_line_items row tagged to the payload's `project_code` (CobService::summary()), not just the COB line(s) this RFA
     * itself draws on (cobFigures(), above, is per-RFA; this is per-PROJECT) — this is the project's overall cost, not what is left for this one
     * request. null when there is no project_code to look up, or the project has no COB lines at all.
     */
    private static function projectCostFigures(array $p): ?float
    {
        $code = trim((string) ($p['project_code'] ?? ''));
        if ($code === '') {
            return null;
        }
        $res = (new CobService())->summary(['project_code' => $code]);
        if (empty($res['success']) || empty($res['data']['line_items'])) {
            return null;
        }
        $revised = (float) ($res['data']['revised_amount'] ?? 0);
        $payable = (float) ($res['data']['account_payable'] ?? 0);

        return round($revised + $payable, 2);
    }

    /**
     * The "Computed by FIMS" figures — readone/memo-process-readone.php's own card next to Budget Allocation
     * Lines, FMD only (PrintPayloadService::forAllocation() gates it there, by GlobalService::canPrintAllocationForm()
     * before ever calling this). The SAME Part II math model() already works out from the COB lines an RFA draws
     * on (cobFigures(), above) — just exposed as data instead of baked into the printed HTML, so it can show live
     * in the review screen without opening the print preview. Keyed by MEANING, not the print form's own
     * a/b/c/g/h/j letters (which do not line up 1:1 with what each row's printed label actually says — that
     * mismatch is the legal paper form's own long-standing wording, not something to "fix" here):
     *   funds_available     = model()'s $a  (the WHOLE PROJECT's Total Revised Amount + Account Payable — projectCostFigures(), by
     *                         $projectCode — not just the COB line(s) this RFA itself draws on)
     *   contracted_planned  = model()'s $b  (Total Approved RFA + account payable, over its own COB line(s) only)
     *   balance             = model()'s $c  (funds_available − contracted_planned; null whenever funds_available is)
     *   payments_for_year   = model()'s $g  (the COB's disbursement for the year, over its own COB line(s) only)
     *   rfa_amount          = model()'s $h  (this RFA's own requested amount)
     *   total_allotment     = model()'s $j  (rfa_amount ± adjustment — no adjustment in this live, read-only
     *                         context, since e/f/i are typed fresh on each print and never saved to the
     *                         database, so total_allotment always equals rfa_amount here)
     * null when there is no COB line to read at all (cobLineItemIds) — same gate as before; funds_available / balance
     * can still be null on their own (no $projectCode, or a project with no COB lines), same as model()'s own $a / $c.
     */
    public static function computedByFims(array $cobLineItemIds, float $requestedAmount, string $projectCode = ''): ?array
    {
        if (!$cobLineItemIds) {
            return null;
        }
        $cob = (new CobService())->figuresForLines($cobLineItemIds);
        if (!$cob) {
            return null;
        }
        $fundsAvailable = self::projectCostFigures(['project_code' => $projectCode]);
        $contractedPlanned = round($cob['rfa_approved'] + $cob['account_payable'], 2);

        return [
            'funds_available' => $fundsAvailable,
            'contracted_planned' => $contractedPlanned,
            'balance' => $fundsAvailable !== null ? round($fundsAvailable - $contractedPlanned, 2) : null,
            'payments_for_year' => round((float) ($cob['disbursement'] ?? 0), 2),
            'rfa_amount' => round($requestedAmount, 2),
            'total_allotment' => round($requestedAmount, 2),
        ];
    }

    /**
     * RFA model. Payload (all optional):
     *   allocation_number (or rfa_no), date, payee_name (requesting office),
     *   requesting_department_type ('MAIN' → STAFF form) or requesting_department_id /
     *   requesting_region_id (type looked up in uac.departments), form_variant
     *   (1a 1a2 1b 2a 2b 2c 2d), filled_out_by / rfa_type (override the variant),
     *   particulars (or description / project_description; one line per row), amount,
     *   cert_correct_name / _title / _office (Part I signatory),
     *   program_source_name (Part A's own project line — the Program Source of the RFA's first COB line,
     *   falling back to project_name for a payload that predates this field),
     *   cob_line_item_ids (the COB lines the RFA draws on — Part II b, c and g
     *   are worked out from them, see below), project_code (a is worked out from the WHOLE project's own COB
     *   lines instead — projectCostFigures()), payments_outstanding (e), this_request (f),
     *   adjustment_additive, adjustment_deductive,
     *   funding_source { saro_no, saro_date, or_no, or_date, corporate_receipts,
     *                    subsidy, equity, agency_name },
     *   certified_funds_name / _title, recommending_name (blank → the current FMD
     *   Department Manager), approved_name,
     *   show_part2_amounts (bool, default FALSE) — whether the Finance Unit's own entries are filled in: the AMOUNTS of Part II
     *   (a–g, h, i, j), the SARO No. and Date in C. Funding Source (FMD assigns the SARO) and the NAME under RECOMMENDING APPROVAL
     *   (Finance Unit Head). The template always prints (Part II, the "SARO No.: / Date:" labels, the "(Finance Unit Head)" label);
     *   POST /print/rfa sets this from the logged-in user — true for FMD users and superadmins
     *   only (routes/print.php), whatever a client sends — and the originating office's copy prints the same form with those
     *   slots blank. A caller that does not set it gets them blank too.
     *   part2_only (bool, default FALSE) — FMD's "Part II only" print, for the originating office's printed copy: the form is laid out
     *   exactly as always, but only the Finance Unit's own entries show (the Part II amounts, the SARO No. / Date and the name under
     *   RECOMMENDING APPROVAL — the FMD Department Manager); every other word, rule and the letterhead is drawn in white (the PDF / DOCX) or light grey (the
     *   on-screen preview), so those entries land where the template has them when FMD feeds the originating's printout through the
     *   printer. Needs show_part2_amounts: without it the flag is ignored. See html() / scripts/gen_rfa_docx.js.
     */
    public function model(array $p): array
    {
        $rfaNo   = PrintService::text($p['allocation_number'] ?? $p['rfa_no'] ?? '');
        $isMain  = $this->departmentType($p) === 'MAIN';
        $key     = isset(self::RFA_VARIANTS[$p['form_variant'] ?? '']) ? $p['form_variant'] : ($isMain ? '1a' : '2a');
        $variant = self::RFA_VARIANTS[$key];
        $isStaff = in_array($key, ['1a', '1a2', '1b'], true);

        $amount = PrintService::amount($p['amount'] ?? $p['requested_amount'] ?? null);
        $num    = fn (string $k, float $default = 0.0) => ($v = PrintService::amount($p[$k] ?? null)) > 0 ? $v : $default;
        // Money shown on the form, or '' (the form then prints a blank line).
        $show   = fn (float $v) => $v > 0 ? PrintService::money($v) : '';

        // Money that may be negative (c = a − b is, when the request is more than the COB has left): shown whenever it is not zero.
        $showSigned = fn (?float $v) => $v !== null && abs($v) >= 0.005 ? PrintService::money($v) : '';

        // Like $showSigned, but a GENUINE zero prints "0.00" instead of a blank line (b: Total Approved RFA + Account
        // Payable can legitimately BE zero — no RFA approved against the line yet — which is worth stating outright,
        // not left looking unfilled). Still blank when there is nothing to compute at all (null: show_part2_amounts
        // off, or no COB line to read).
        $showOrZero = fn (?float $v) => $v !== null ? PrintService::money($v) : '';

        // Part II's amounts are for FMD only (see the doc above): without show_part2_amounts every Part II slot prints blank — the
        // COB is not even read, and e / f are not taken from the payload. Part I's AMOUNT is untouched.
        $p2Amounts = filter_var($p['show_part2_amounts'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $showP2    = fn (float $v) => $p2Amounts ? $show($v) : '';
        // "Part II only": FMD's own entries alone, to print onto the originating's copy (needs the amounts, see the doc above).
        $part2Only = $p2Amounts && filter_var($p['part2_only'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $payments  = $p2Amounts ? $num('payments_outstanding') : 0.0;
        $thisReq   = $p2Amounts ? $num('this_request', $amount) : 0.0;

        // Part II is the Finance Unit's, and it is filled from the COB the RFA draws on (cobFigures(): the COB's current
        // balance, its Account Payable and its Disbursement — summed over every COB line when the RFA has several) —
        // EXCEPT a, which instead reads the WHOLE PROJECT's own Total Revised Amount + Account Payable
        // (projectCostFigures(), by `project_code`, every budget_line_items row of the project, not just the ones
        // this RFA itself draws on):
        //   a = the PROJECT's Total Revised Amount + Account Payable       (whole project, not just this RFA's own COB line(s))
        //   b = Total Approved RFA (RFA only, not LAA) + Account Payable   (this RFA's own COB line(s) only)
        //   c = a − b
        //   d = not filled up
        //   g = the total disbursement of the SARO / COB for the year     (this RFA's own COB line(s) only)
        //   h = j = this RFA's amount
        // e (payments & outstanding payable), f (this request) and i (adjustments) keep their own fields. With no COB line to read,
        // b and g print blank (cannot be worked out); a prints blank with no project_code, or a project with no COB lines; c needs both a and b.
        $cob = $p2Amounts ? $this->cobFigures($p) : null;
        $a   = $p2Amounts ? self::projectCostFigures($p) : null;
        $b   = $cob ? round($cob['rfa_approved'] + $cob['account_payable'], 2) : null;
        $c   = ($a !== null && $b !== null) ? round($a - $b, 2) : null;
        $g   = $cob ? $cob['disbursement'] : null;

        $particulars = array_values(array_filter(array_map(
            fn ($l) => PrintService::text($l),
            preg_split('/\R/', (string) ($p['particulars'] ?? $p['description'] ?? $p['project_description'] ?? ''))
        ), fn ($l) => $l !== ''));

        // Regional office's RFA (issuing_office REGIONAL — old REGIONAL gen_rfa_docx.js):
        // "RFA Form No. <variant>" top right, a bold "Request for Fund Allotment" line
        // above the particulars, which print bold with "Re:" on the first.
        $regional = strtoupper(PrintService::text($p['issuing_office'] ?? '')) === 'REGIONAL';
        if ($regional && $particulars) {
            $particulars[0] = 'Re:  ' . $particulars[0];
        }

        $fs  = is_array($p['funding_source'] ?? null) ? $p['funding_source'] : [];
        $flag = fn (string $k) => !in_array($fs[$k] ?? false, [false, 'false', 0, '0', '', null], true);

        // Part II rows: ['text', label] or ['field', label, value, prefix].
        $partA = [
            ['text', 'a. Total estimated cost for the'],
            // Hidden for now (asked to hide, not remove) — was PrintService::text($p['program_source_name'] ?? $p['project_name'] ?? ''),
            // the Program Source of the RFA's first COB line, falling back to the Program/Sub-Program/Project's project_name.
            // Restore by swapping the line below back to that expression.
            ['project', ''],
            ['field', '   Project', $showSigned($a), 'P'],
            ['text', 'b. Total funds made available'],
            ['field', '   for the year amount to', $showOrZero($b), ''],
            ['text', 'c. To date, contracted and/or'],
            ['text', '   planned works had been'],
            ['field', '   funded in the amount of', $showSigned($c), ''],
            ['text', 'd. Balance of funds allocated'],
            ['field', '   (b – c) .', '', ''],
            ['text', 'e. Payments & outstanding'],
            ['field', '   Payable to date .', $show($payments), ''],
            ['field', 'f. This request, if approved', $show($thisReq), ''],
            ['text', 'g. Total payments for project'],
            ['field', '   to date (e + f)', $showSigned($g), 'P'],
        ];
        $partB = [
            ['text', 'h. Total Contract Cost/RIV/PO'],
            ['field', '   Included in ( c )', $showP2($amount), 'P'],
            ['text', 'i. Adjustment'],
            ['field', '   ● Additive', $showP2($num('adjustment_additive')), ''],
            ['field', '   ● Deductive', $showP2($num('adjustment_deductive')), ''],
            ['text', 'j. Total allotment for this'],
            ['text', '   Contract/RIV/PO'],
            ['field', '   ', $showP2($amount), ''],
        ];

        return [
            'rfa_no'        => $rfaNo,
            'issuing_office'   => $regional ? 'REGIONAL' : 'FMD',
            'form_no'          => $regional ? 'RFA Form No. ' . $key : '',
            'desc_heading'     => $regional ? 'Request for Fund Allotment' : '',
            'particulars_bold' => $regional,
            'filled_out_by' => PrintService::text($p['filled_out_by'] ?? '') ?: $variant['filled_out_by'],
            'rfa_type'      => PrintService::text($p['rfa_type'] ?? '') ?: $variant['type'],
            'payee'         => preg_replace('/\s*\([^)]*\)\s*$/', '', PrintService::text($p['payee_name'] ?? '')),
            'date'          => PrintService::text($p['date'] ?? '') ?: date('F d, Y'),
            'particulars'   => $particulars,
            'amount'        => PrintService::money($amount),
            'cert'          => [
                'name'   => PrintService::text($p['cert_correct_name'] ?? ''),
                'role'   => $isStaff ? '(Group/ Department Manager)' : '(Regional/ /District Manager)',
                'title'  => PrintService::text($p['cert_correct_title'] ?? ''),
                'office' => PrintService::text($p['cert_correct_office'] ?? ''),
            ],
            'part2_by'      => $isStaff ? 'Financial Management Department' : 'Finance Unit',
            'show_part2_amounts' => $p2Amounts,
            'part2_only'    => $part2Only,
            'part_a'        => $partA,
            'part_b'        => $partB,
            'funding'       => [
                'ng_support' => $flag('ng_support'),
                'subsidy'    => $flag('subsidy'),
                'equity'     => $flag('equity'),
                'corporate'  => $flag('corporate_receipts'),
                // Which fund record the RFA is charged to is FMD's own call (the "SARO is FMD's to assign" — same
                // for which Trust Fund / OR), so the SARO No./Date AND the Trust Fund's Name of Agency / OR No. /
                // Date are all Finance Unit entries alike: blank for anyone else (the "No.:" / "Date:" labels stay).
                'saro_no'    => $p2Amounts ? PrintService::text($fs['saro_no'] ?? '') : '',
                'saro_date'  => $p2Amounts ? PrintService::text($fs['saro_date'] ?? '') : '',
                'or_no'      => $p2Amounts ? PrintService::text($fs['or_no'] ?? '') : '',
                'or_date'    => $p2Amounts ? PrintService::text($fs['or_date'] ?? '') : '',
                'agency'     => $p2Amounts ? PrintService::text($fs['agency_name'] ?? '') : '',
            ],
            'cert_funds'    => [
                'name'  => PrintService::text($p['certified_funds_name'] ?? ''),
                'title' => PrintService::text($p['certified_funds_title'] ?? '') ?: 'Chief Corporate Accountant',
            ],
            // As on the old FMD form: the auto-assigned FMD Department Manager
            // prints under RECOMMENDING APPROVAL; APPROVED stays blank unless sent.
            // The regional office's RFA gets it too (the "(Finance Unit Head)" line), as the
            // regional CBA is signed by the FMD Department Manager when nobody is named.
            // The Finance Unit Head's name is the Finance Unit's own entry: only an FMD user / superadmin (show_part2_amounts)
            // gets it — for anyone else it is blank (and not even looked up), the "(Finance Unit Head)" label stays.
            'recommending'  => $p2Amounts
                ? (PrintService::text($p['recommending_name'] ?? '') ?: (PrintService::resolveSignatoryName('FMD Department Manager') ?? ''))
                : '',
            'approved'      => PrintService::text($p['approved_name'] ?? ''),
            'file_base'     => (preg_match('/^RFA/i', $rfaNo)
                    ? preg_replace('/[^A-Za-z0-9\-]/', '_', $rfaNo)
                    : 'RFA-' . (preg_replace('/[^A-Za-z0-9\-]/', '_', $rfaNo) ?: 'DRAFT'))
                . ($part2Only ? '_PART-II' : ''),
        ];
    }

    /**
     * RFA on legal paper (612 × 1008 pt, 0.5in sides → 540pt text width).
     * $media as CbaPrintService::html(). Mirrors scripts/gen_rfa_docx.js.
     */
    public function html(array $m, string $media = 'screen'): string
    {
        $e   = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $sym = static fn (string $s) => '<span class="sym">' . $s . '</span>';   // ₱ ☐ ☒ — not in Helvetica
        // A ticked box is as much a filled-in detail as any typed value, so it gets the same .fill (blue) treatment.
        $chk = static fn (bool $on) => $on ? '<span class="sym fill">☒</span>' : '<span class="sym">☐</span>';
        $blank = static fn (string $v, int $n = 20) => $v !== '' ? '<span class="fill">' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '</span>' : str_repeat('_', $n);

        // "Part II only" (see model()): the whole form is still laid out — same text, same rules, so every line falls where it does on the
        // originating's printed copy — but the template is drawn in white on paper (Dompdf cannot show a child of a `visibility:hidden`
        // parent, so white it is) and light grey on screen, and only the entries FMD adds are in ink (`.ink`): the Part II amounts and
        // the name under RECOMMENDING APPROVAL.
        $ghost = !empty($m['part2_only']);
        $tint  = $media === 'print' ? '#ffffff' : '#c2c9d4';

        // Part II rows — a field's value is a 14-character underlined slot.
        $rows = function (array $list) use ($e, $ghost): string {
            $out = '';
            foreach ($list as $row) {
                if ($row[0] === 'text') {
                    $out .= '<div class="r">' . $e($row[1]) . '</div>';
                } elseif ($row[0] === 'project') {
                    $out .= $row[1] !== ''
                        ? '<div class="r">   <u class="fill">' . $e($row[1]) . '</u></div>'
                        : '<div class="r">   <u>' . $e(str_repeat('_', 12)) . '</u></div>';
                } else {
                    [, $label, $value, $prefix] = $row;
                    $small = $value !== '' && strlen(str_replace(',', '', $value)) > 12;
                    $label = str_replace('●', '<span class="sym">●</span>', $e($label));   // ● not in Helvetica
                    if ($ghost) {
                        // the template keeps its slot (P + ______); the value is the only thing in ink, right-aligned to the slot's end
                        $pad  = '<u' . ($small ? ' class="sm"' : '') . '>' . $e(str_repeat('_', max(0, 14 - strlen($value)))) . '</u>';
                        $ink  = $value === '' ? '' : '<span class="ink' . ($small ? ' sm' : '') . '">' . $e($value) . '</span>';
                        $out .= '<table class="fld"><tr><td class="l">' . $label . '</td><td class="v">' . $e($prefix) . $pad . $ink . '</td></tr></table>';
                        continue;
                    }
                    // Same 14-character slot (underscores + the typed value, right-aligned), the value blue (.fill)
                    // so it reads apart from the template's own underscores, same as every other filled-in field.
                    //
                    // The value is <u>, not <span>: the underscores and the value together ARE the slot's rule, so
                    // underlining only the padding left the amount hanging off the end of a short line ("__1,000,000.00"),
                    // and a value of 14 characters or more — P100,000,000,000.00 — got no rule at all, its padding
                    // being max(0, 14 - len) = 0. Same as $saroSlot() just below, and as the DOCX has always drawn it
                    // (scripts/gen_rfa_docx.js underlines one run of padding + value).
                    $pad = '<u' . ($small ? ' class="sm"' : '') . '>' . $e(str_repeat('_', max(0, 14 - strlen($value)))) . '</u>';
                    $fill = $value === '' ? '' : '<u class="fill' . ($small ? ' sm' : '') . '">' . $e($value) . '</u>';
                    $out  .= '<table class="fld"><tr><td class="l">' . $label . '</td><td class="v">' . $e($prefix) . $pad . $fill . '</td></tr></table>';
                }
            }
            return $out;
        };

        // Particulars: a table row can't split across PDF pages, so every line
        // but the last is a plain (splittable) block; the last line shares a row
        // with the amount — unless it is very long, then the amount gets its own row.
        $amountCell = '<b class="fill">' . $sym('₱') . ' ' . $e($m['amount']) . '</b>';
        $desc  = '<table class="desc"><tr><td>DESCRIPTION/NATURE OF REQUEST</td><td class="amt"><b>AMOUNT</b></td></tr></table>';
        if (($m['desc_heading'] ?? '') !== '') {
            $desc .= '<div class="dline"><b>' . $e($m['desc_heading']) . '</b></div>';   // regional form
        }
        // The particulars themselves are the RFA's own typed Description / Nature of Request — filled-in content,
        // same blue (.fill) as every other dynamic value (the regional form's bold "Re:" wording stays as it was).
        $ln    = static fn (string $v) => '<span class="fill">' . (!empty($m['particulars_bold']) ? '<b>' . $e($v) . '</b>' : $e($v)) . '</span>';
        $lines = $m['particulars'];
        if (!$lines) {
            $desc .= '<table class="desc">' . str_repeat('<tr><td>&nbsp;</td><td></td></tr>', 4) . '</table>';
        } else {
            $last = array_pop($lines);
            foreach ($lines as $line) {
                $desc .= '<div class="dline">' . $ln($line) . '</div>';
            }
            $desc .= mb_strlen($last) > self::RFA_AMOUNT_ROW_MAX
                ? '<div class="dline">' . $ln($last) . '</div><table class="desc"><tr><td></td><td class="amt">' . $amountCell . '</td></tr></table>'
                : '<table class="desc"><tr><td>' . $ln($last) . '</td><td class="amt">' . $amountCell . '</td></tr></table>';
        }

        $c  = $m['cert'];
        $fs = $m['funding'];
        $nameLine = static fn (string $name) => $name !== ''
            ? '<b><u class="fill">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</u></b>'
            : str_repeat('_', 20);

        // the name under RECOMMENDING APPROVAL in "Part II only": in ink, sitting on the template's own line
        $inkName = static fn (string $name) => $name !== ''
            ? '<span class="ink"><b>' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</b></span>'
            : str_repeat('_', 20);

        // C. Funding Source's SARO No. / Date slot (14 underscores when blank). "Part II only": the value in ink at the slot's start, the rest of
        // the slot as template.
        $saroSlot = static function (string $v) use ($ghost, $e): string {
            if ($ghost && $v !== '') {
                return '<span class="ink">' . $e($v) . '</span><u>' . $e(str_repeat('_', max(0, 14 - strlen($v)))) . '</u>';
            }
            if ($v === '') {
                return '<u>' . $e(str_repeat('_', 14)) . '</u>';
            }

            return '<u class="fill">' . $e($v) . '</u>';
        };

        [$top, $hdrCss] = PrintService::repeatingHeaderCss($m, 540, 100, 21.6, 6);
        $pageCss = $media === 'print'
            ? '@page{size:legal portrait;margin:' . $top . 'pt 36pt 21.6pt 36pt;}body{margin:0;}' . $hdrCss
            : 'html{background:#eceff1;}body{margin:0;padding:16px 0;}'
              . '.sheet{width:612pt;min-height:1008pt;margin:0 auto;padding:21.6pt 36pt;box-sizing:border-box;'
              . 'background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.18);}';

        // On screen "Part II only" says what it is, above the sheet (not inside it: nothing below may move).
        $note = $ghost && $media !== 'print'
            ? '<div class="p2note"><b>Part II only</b> — prints only the Finance Unit\'s entries (the highlighted Part II amounts and the name under '
                . 'RECOMMENDING APPROVAL). The grey is the template: it does not print. Feed the originating office\'s printed RFA through the '
                . 'printer to print these onto it.</div>'
            : '';
        $open = PrintService::bodyOpen($media, 'sheet', '<div class="hdr"' . ($ghost ? ' style="visibility:hidden"' : '') . '>' . PrintService::headerHtml($m, 540, 'RFA') . '</div>', '');
        if ($note !== '') {
            $open = '<body>' . $note . substr($open, strlen('<body>'));
        }

        return '<!doctype html><html><head><meta charset="utf-8"><title>' . $e($ghost ? 'RFA Part II' : ($m['rfa_no'] ?: 'RFA')) . '</title><style>'
            . $pageCss
            . 'body,table{font-family:Arial,Helvetica,sans-serif;font-size:11pt;color:' . ($ghost ? $tint : '#000') . ';line-height:1.12;}'
            . 'p{margin:0;}table{border-collapse:collapse;}td{padding:0;vertical-align:top;}'
            . '.sym{font-family:"DejaVu Sans",sans-serif;line-height:1;}'
            . '.hdr{text-align:center;margin-bottom:6pt;}'
            . '.hdr>img{width:auto !important;height:auto;max-width:540pt;max-height:100pt;}'
            . '.ul{text-decoration:underline;}.j{text-align:justify;}'
            . '.type{font-weight:bold;border-bottom:.6pt solid #000;padding:4pt 0 3pt;margin:4pt 0 4pt;text-align:justify;white-space:pre-wrap;}'
            . '.rule{border-bottom:.6pt solid #000;margin:0 0 5pt;}'
            . '.dbl{border-bottom:2.2pt double #000;margin:0 0 5pt;}'
            . '.desc{width:432pt;}.desc td{text-align:justify;vertical-align:bottom;}.desc td.amt{text-align:right;white-space:nowrap;padding-left:10pt;}'
            . '.dline{width:345pt;text-align:justify;}'
            . '.cc td{text-align:justify;}.cc td.lbl{width:108pt;text-align:left;white-space:nowrap;padding-right:6pt;}'
            . '.half{width:100%;}.half td{width:50%;text-align:center;}'
            . '.p2{width:532pt;}.p2 h4{font-size:11pt;font-weight:normal;text-decoration:underline;text-align:center;margin:4pt 0 5pt;}'
            . '.r{white-space:pre;}'
            . '.fld{width:232.5pt;margin-bottom:2pt;}.fld td.l{white-space:pre;}.fld td.v{text-align:right;white-space:nowrap;}'
            . '.sm{font-size:9pt;}'
            . '.fs{line-height:1.3;}.fs td{white-space:nowrap;}.c{text-align:center;}'
            // Every filled-in / typed detail (as opposed to the template's own static wording and blank slots) —
            // the RFA's own data — prints in this blue instead of black: the payee, date, description, amount,
            // Part II figures, Funding Source entries and signatory names. Screen preview only — Dompdf (the
            // actual PDF, $media 'print') and the DOCX (scripts/gen_rfa_docx.js, a separate code path entirely)
            // both keep the plain black the form has always printed. Also left out of "Part II only" ($ghost):
            // there, every one of these same spots is already handled by its own, pre-existing rule — the three
            // the Finance Unit itself fills at this step (Part II amounts, SARO No./Date, the RECOMMENDING
            // APPROVAL name) are `.ink` (real black, not blue — it is meant to print onto an already-printed
            // sheet), and everything else (payee, date, particulars, amount, the Funding Source checkboxes/Name of
            // Agency/OR, all already on that sheet) stays the muted template colour ($tint) — .fill only adds a
            // colour, so leaving its rule out here means every span still wearing the class simply inherits $tint,
            // unchanged from before this class existed.
            . (!$ghost && $media !== 'print' ? '.fill{color:#0035A9;}' : '')
            . ($ghost
                ? '.type,.rule,.dbl{border-bottom-color:' . $tint . ';}'
                    . '.ink{color:#000;text-decoration:none;}'
                    . ($media === 'print' ? '' : '.ink{background:#fff3b0;}'
                        . '.p2note{width:612pt;margin:0 auto 12px;padding:8px 12px;box-sizing:border-box;font:12px/1.45 Arial,sans-serif;color:#1a1b21;'
                        . 'background:#fff8e1;border:1px solid #fcd20f;border-radius:6px;}')
                : '')
            . '</style></head>'
            . $open
            . (($m['form_no'] ?? '') !== '' ? '<p style="text-align:right;font-weight:bold;">' . $e($m['form_no']) . '</p>' : '')
            . '<p class="ul j">Part I: To be accomplished by Requesting Unit</p>'
            . '<p class="j" style="margin-top:12pt;">REQUEST FOR FUND ALLOTMENT NO. (To be filled-out by ' . $e($m['filled_out_by']) . ') '
            // (Part II only: always the blank spot — the originating's copy was printed before the RFA was approved, when it is blank, and
            // a longer number must not be able to wrap the line and push everything below it off that copy's lines. It is white anyway.)
            . ($m['rfa_no'] !== '' && !$ghost ? '<b><u class="fill">' . $e($m['rfa_no']) . '</u></b>' : '____________') . '</p>'
            . '<p class="j">(For Job Orders, Contracts, Loan Agreements, Project Proposals,</p>'
            . '<p class="j"> Change Orders, Price Escalations, etc.)</p>'
            . '<p class="type">   ' . $e($m['rfa_type']) . '</p>'
            . '<table style="width:100%;margin:12pt 0 6pt;"><tr>'
            . '<td style="width:360pt;">ALLOTMENT TO BE MADE IN FAVOR OF:&nbsp; ' . ($m['payee'] !== '' ? '<b><u class="fill">' . $e($m['payee']) . '</u></b>' : str_repeat('_', 20)) . '</td>'
            . '<td>DATE:&nbsp; <b><u class="fill">' . $e($m['date']) . '</u></b></td></tr></table>'
            . '<div class="rule"></div>'
            . $desc
            . '<p style="margin-bottom:4pt;">&nbsp;</p>'
            . '<div class="rule"></div>'
            . '<table class="cc"><tr><td class="lbl">CERTIFIED CORRECT:</td><td>Allotment/Obligation item necessary, lawful and incurred under my direct supervision chargeable against my regional/department/district budget, prices just and reasonable and not in excess of current rates locality.</td></tr></table>'
            . '<p style="margin-bottom:6pt;">&nbsp;</p>'
            . '<table class="half"><tr><td></td><td>' . $nameLine($c['name'])
            . '<div>' . $e($c['role']) . '</div>'
            . '<div>' . ($c['title'] !== '' ? '<span class="fill">' . $e($c['title']) . '</span>' : $e($c['title'])) . '</div>'
            . '<div>' . ($c['office'] !== '' ? '<span class="fill">' . $e($c['office']) . '</span>' : $e($c['office'])) . '</div></td></tr></table>'
            . '<p>&nbsp;</p><div class="dbl"></div>'
            . '<p class="ul" style="margin-bottom:6pt;">Part II: To be accomplished by the ' . $e($m['part2_by']) . '</p>'
            . '<table class="p2"><tr>'
            . '<td style="width:243pt;"><h4>A.  Program/Project Reference</h4>' . $rows($m['part_a']) . '</td>'
            . '<td style="width:13.5pt;"></td>'
            . '<td style="width:275.5pt;"><h4>B.  Allotment Reference</h4>' . $rows($m['part_b']) . '</td>'
            . '</tr></table>'
            . '<p class="ul" style="margin:6pt 0 4pt 36.7pt;">C. Funding Source:</p>'
            . '<table class="fs">'
            . '<tr><td style="width:36.7pt;"></td><td style="width:148.3pt;">NG Support&nbsp; ' . $chk($fs['ng_support']) . '</td><td style="width:145pt;"></td><td style="width:210pt;">Others:</td></tr>'
            . '<tr><td></td><td></td><td></td><td>Name of Agency: ' . $blank($fs['agency'], 10) . '</td></tr>'
            . '<tr><td></td><td>Subsidy&nbsp; ' . $chk($fs['subsidy']) . '</td><td></td><td>Equity&nbsp; ' . $chk($fs['equity']) . '</td></tr>'
            . '<tr><td></td><td class="c ul">SARO</td><td class="c ul">OR</td><td class="c ul">Corporate Receipts</td></tr>'
            . '<tr><td></td><td>No.: ' . $saroSlot($fs['saro_no']) . '</td><td>No.: ' . $blank($fs['or_no'], 14) . '</td><td class="c">' . $chk($fs['corporate']) . '</td></tr>'
            . '<tr><td></td><td>Date: ' . $saroSlot($fs['saro_date']) . '</td><td>Date: ' . $blank($fs['or_date'], 14) . '</td><td></td></tr>'
            . '</table>'
            . '<div class="c" style="margin-top:8pt;margin-bottom:10pt;">CERTIFIED FUNDS AVAILABLE:</div>'
            . '<div class="c"><b>_______________________</b></div>'
            . '<div class="c">' . ($m['cert_funds']['name'] !== '' ? '<span class="fill">' . $e($m['cert_funds']['name']) . '</span>' : $e($m['cert_funds']['name'])) . '&nbsp;</div>'
            . '<div class="c" style="margin-bottom:6pt;">' . $e($m['cert_funds']['title']) . '</div>'
            . '<div class="dbl" style="margin-top:6pt;"></div>'
            . '<table class="half"><tr>'
            . '<td><div style="margin-bottom:22pt;"><b>RECOMMENDING APPROVAL:</b></div>'
            . ($ghost ? $inkName($m['recommending']) : $nameLine($m['recommending'])) . '<div>(Finance Unit Head)</div></td>'
            . '<td><div style="margin-bottom:22pt;"><b>APPROVED:</b></div>'
            . $nameLine($m['approved']) . '<div>(Regional Manager)</div></td>'
            . '</tr></table>'
            . PrintService::bodyClose($media, '');
    }
}
