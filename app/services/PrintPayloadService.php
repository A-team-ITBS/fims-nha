<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * The print payload of a SAVED record — what the memo request form's Print Preview (printCBA() in
 * pages/form/budget-allocation-form.php) builds from its fields, built here from the saved record instead, so a list can
 * print a request or a CAF without opening a form. The payload goes to the shared print preview:
 *     prp_open(payload, { type })      (pages/readone/print-preview-readone.php -> POST /print/{doc})
 * Field names: system_docs/modules/PRINT-FORMS.md (CbaPrintService, RfaPrintService, LaaPrintService, CafPrintService).
 *
 *   forAllocation($id)  a memo request: CBA -> CBA, RFA -> RFA, LAA -> LAA (the allocation_type picks the form)
 *   forCaf($id)         a CAF (fims.caf): the CAF form, from the CAF and the RFA it certifies
 *   forCafPreview($id)  a CAF PREVIEW: an RFA ($id = allocation_id) that has no fims.caf row yet — built straight
 *                       from the RFA, with the printed page itself marked as a preview (see cafPreviewPayload())
 *
 * All three answer { success, doc, payload } — `doc` is the PrintService::DOCS key to print with — or { success: false,
 * message }. The mapping itself is in the static builders (allocationPayload / cafPayload / cafPreviewPayload), which
 * touch no database.
 *
 * What is NOT in a payload: the signatories (the FMD Department Manager is filled in by the print service when blank), the
 * letterhead (the preview loads it) and, for a request that has not been approved yet, its allocation number — that is only
 * given by the final approval, so it prints blank (the memo form shows a provisional number only while it is being filled in).
 */
class PrintPayloadService
{
    /** allocation_type -> the PrintService::DOCS key of its form. The list's tabs: CBA / RFA / LAA. */
    private const ALLOCATION_DOCS = ['CBA' => 'CBA', 'RFA' => 'RFA', 'LAA' => 'LAA'];

    /**
     * The CBA, the LAA and the CAF are for FMD and administrators to print. routes/print.php refuses POST /print/{doc} for these
     * to anyone else (403, PRINT_DENIED); so do forAllocation() and forCaf() below — the preview, the PDF and the DOCX all come
     * through those, so none of them can be reached.
     *
     * The RFA is NOT in this list: it is also printed by the office that raised it and by the Region above that office
     * (GlobalService::canPrintRfa, RFA_PRINT_DENIED).
     */
    public const FMD_ONLY_DOCS = ['CBA', 'LAA', 'CAF'];

    /** The answer (403) for anyone who may not print a CBA, an LAA or a CAF. */
    public const PRINT_DENIED = 'Only the Financial Management Department or an administrator can print the CBA, LAA or CAF.';

    /** The answer (403) for anyone who may not print an RFA. */
    public const RFA_PRINT_DENIED = 'Only the Financial Management Department, an administrator, the office that raised the RFA or its Region can print it.';

    // -----------------------------------------------------------------------
    // A memo request — GET /print/payload/allocation/{id}
    // $userId = the logged-in user (the route's JWT). A CBA / LAA form is only handed to an FMD user or a superadmin
    // (GlobalService::canPrintAllocationForm); an RFA also to the office that raised it and the Region above it
    // (GlobalService::canPrintRfa, checked against the record's requesting_rc_id). A missing user id is refused either way. Every
    // allocation type that has a form is gated, so a form added to ALLOCATION_DOCS later is restricted by default.
    // -----------------------------------------------------------------------
    public function forAllocation(int|string $id, ?int $userId = null): array
    {
        try {
            $res = (new BudgetAllocationService())->fetchById($id);
            if (!$res['success']) {
                return $res + ['httpCode' => 404];
            }
            $a = $res['data'];
            $type = strtoupper(trim((string) ($a['allocation_type'] ?? '')));
            if (!isset(self::ALLOCATION_DOCS[$type])) {
                return ['success' => false, 'httpCode' => 400, 'message' => ($type !== '' ? "A {$type} request" : 'This request') . ' has no printed form.'];
            }
            if ($type === 'RFA') {
                if (!GlobalService::canPrintRfa($userId, (string) ($a['requesting_rc_id'] ?? ''))) {
                    return ['success' => false, 'httpCode' => 403, 'message' => self::RFA_PRINT_DENIED];
                }
                // fims.budget_allocation.fund_tracking_id (read by BudgetAllocationService::attachSaro(), above,
                // into $a['saro']) is only EVER synced to whichever SARO / Trust Fund is tagged to this RFA's own
                // project at the moment a decision (Endorse / Approve / Return) is made on it — readone/memo-
                // process-readone.php's mpr_decide(). A request that has not had one yet since its project was
                // tagged (fund_tracking_id still unset) would otherwise print blank here while the Process modal's
                // own "SARO or TRUST FUND Details" card, right next to this same preview, already shows it live
                // (BudgetAllocationService::fetchSaros($projectCode)) — so fall back to that SAME live lookup, the
                // same way mpr_saroPicked does. Once any decision has synced fund_tracking_id, $a['saro'] (the
                // frozen one) is used instead, exactly as everywhere else that reads it: an Approved RFA's print
                // does not drift if the project is re-tagged to a different fund afterwards.
                if (empty($a['fund_tracking_id']) && trim((string) ($a['project_code'] ?? '')) !== '') {
                    $live = (new BudgetAllocationService())->fetchSaros((string) $a['project_code']);
                    if (!empty($live['success']) && !empty($live['data'][0])) {
                        $s = $live['data'][0];
                        $a['saro'] = $s;
                        $a['saro_no'] = $s['reference_id'] ?? '';
                        $a['saro_date'] = $s['date'] ?? null;
                    }
                }
            } elseif (!GlobalService::canPrintAllocationForm($userId)) {
                return ['success' => false, 'httpCode' => 403, 'message' => self::PRINT_DENIED];
            }

            $payload = self::allocationPayload($a, $this->categoryName($a['category_id'] ?? null));
            // Part A's own project line reads the Program Source (fims.program_source) of the RFA's FIRST COB
            // line, not the Program/Sub-Program/Project — a different, flat classification (see
            // _assets/sql/01 - fims/01 - table/58 - fims_program_source.sql). Looked up here, not inside
            // allocationPayload() itself, for the same reason as "Computed by FIMS" just below: that builder is
            // deliberately pure (no database).
            if ($type === 'RFA' && !empty($payload['cob_line_item_ids'][0])) {
                $firstLine = (new BudgetLineItemService())->fetchByIds([(int) $payload['cob_line_item_ids'][0]]);
                $payload['program_source_name'] = (string) ($firstLine['data'][0]['program_source_name'] ?? '');
            }
            // "Computed by FIMS" (readone/memo-process-readone.php's own card, next to Budget Allocation Lines) —
            // the Part II figures, FMD only, same gate the printed form's own show_part2_amounts flag uses
            // (routes/print.php). Added here, not inside allocationPayload() itself, because that builder is
            // deliberately pure (no database, no user) — this is the one place forAllocation() already has both
            // $userId and the fetched record to check against.
            if ($type === 'RFA' && GlobalService::canPrintAllocationForm($userId)) {
                $payload['computed_by_fims'] = RfaPrintService::computedByFims(
                    $payload['cob_line_item_ids'] ?? [],
                    (float) ($payload['requested_amount_raw'] ?? 0),
                    (string) ($payload['project_code'] ?? '')
                );
            }

            return [
                'success' => true,
                'doc' => self::ALLOCATION_DOCS[$type],
                'payload' => $payload,
            ];
        } catch (\Throwable $e) {
            App\LogError('PrintPayloadService::forAllocation ' . $e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to prepare the print.'];
        }
    }

    // -----------------------------------------------------------------------
    // A CAF — GET /print/payload/caf/{id}
    // $userId = the logged-in user (the route's JWT): a CAF is only handed to an FMD user or a superadmin
    // (GlobalService::canPrintAllocationForm), so a missing user id is refused too — before anything is read.
    // -----------------------------------------------------------------------
    public function forCaf(int|string $id, ?int $userId = null): array
    {
        try {
            if (!GlobalService::canPrintAllocationForm($userId)) {
                return ['success' => false, 'httpCode' => 403, 'message' => self::PRINT_DENIED];
            }

            $res = (new CafService())->fetchById($id);
            if (!$res['success']) {
                return $res + ['httpCode' => 404];
            }
            $caf = $res['data'];

            // The RFA it certifies gives the purpose, the payee and the requesting office. A CAF whose RFA is gone (or that
            // was never linked to one) still prints, from its own lines.
            $rfa = [];
            if ((int) ($caf['allocation_id'] ?? 0) > 0) {
                $r = (new BudgetAllocationService())->fetchById((int) $caf['allocation_id']);
                $rfa = $r['success'] ? $r['data'] : [];
            }

            return ['success' => true, 'doc' => 'CAF', 'payload' => self::cafPayload($caf, $rfa, $this->vendorAddress($rfa['vendor_id'] ?? null))];
        } catch (\Throwable $e) {
            App\LogError('PrintPayloadService::forCaf ' . $e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to prepare the print.'];
        }
    }

    // -----------------------------------------------------------------------
    // A CAF PREVIEW — GET /print/payload/caf-preview/{allocationId}: an RFA that has not reached final approval yet
    // has no fims.caf row (CafService::create() refuses one before then — memo-req-page.php's own canCreateCaf), but
    // FMD still wants to see what its CAF would read while the RFA is still under review (readone/memo-process-
    // readone.php's "Print CAF (Preview)" footer button, shown from the Budget Officer step onward). Built straight
    // from the RFA itself — no fims.caf row is read, and none is created — reusing its own current requested
    // amount / fund / purpose / payee (cafPreviewPayload()), with a reminder on the printed page itself marking it
    // as not yet certified, so it can never be mistaken for the real, signed one once one exists.
    // $userId = the logged-in user: FMD / admin only, same gate as forCaf().
    // -----------------------------------------------------------------------
    public function forCafPreview(int|string $allocationId, ?int $userId = null): array
    {
        try {
            if (!GlobalService::canPrintAllocationForm($userId)) {
                return ['success' => false, 'httpCode' => 403, 'message' => self::PRINT_DENIED];
            }

            $res = (new BudgetAllocationService())->fetchById($allocationId);
            if (!$res['success']) {
                return $res + ['httpCode' => 404];
            }
            $rfa = $res['data'];
            if (strtoupper(trim((string) ($rfa['allocation_type'] ?? ''))) !== 'RFA') {
                return ['success' => false, 'httpCode' => 400, 'message' => 'Only an RFA has a CAF to preview.'];
            }

            return ['success' => true, 'doc' => 'CAF', 'payload' => self::cafPreviewPayload($rfa, $this->vendorAddress($rfa['vendor_id'] ?? null))];
        } catch (\Throwable $e) {
            App\LogError('PrintPayloadService::forCafPreview ' . $e->getMessage());

            return ['success' => false, 'httpCode' => 500, 'message' => 'Failed to prepare the preview.'];
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    // The mappings (no database)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * fims.responsibility_code.office_type -> the department type the print forms switch on (the memo form's
     * cbaRcDeptType()): Regional -> REGIONAL, District -> DISTRICT, any other office type -> MAIN, none -> ''.
     */
    public static function deptType(?string $officeType): string
    {
        $t = trim((string) $officeType);
        if ($t === 'Regional') {
            return 'REGIONAL';
        }
        if ($t === 'District') {
            return 'DISTRICT';
        }

        return $t !== '' ? 'MAIN' : '';
    }

    /**
     * A saved memo request (BudgetAllocationService::fetchById row) -> its print payload, field for field what printCBA()
     * sends for the same request. $categoryName = its Budget Allocation Category ("Goods and Services"), '' when none.
     */
    public static function allocationPayload(array $a, string $categoryName = ''): array
    {
        $type = strtoupper(trim((string) ($a['allocation_type'] ?? 'CBA')));
        $dept = self::deptType($a['requesting_rc_office_type'] ?? '');
        $regional = in_array($dept, ['REGIONAL', 'DISTRICT'], true);
        // A request can now cover several project blocks (BudgetAllocationService::fetchById()'s `projects`) —
        // the amount totals below are summed across ALL of them, so they stay correct even though the
        // program/sub-program/project fields further down (program_code, project_name, ...) only ever show the
        // FIRST block (mirrored onto $a by BudgetAllocationService::attachProjects()). Printing every block's own
        // project label is a later fast-follow.
        $lines = self::linesOfAllocation($a);

        $requested = array_sum(array_map(fn ($l) => self::num($l['requested_amount'] ?? 0), $lines));
        if ($requested <= 0) {
            $requested = self::num($a['requested_total'] ?? 0);   // an old record without lines: its flat total
        }
        $allocated = array_sum(array_map(fn ($l) => self::num($l['allocated_amount'] ?? 0), $lines));
        $requestedStr = $requested > 0 ? self::money($requested) : '';
        $allocatedStr = $allocated > 0 ? self::money($allocated) : '';

        $office = trim((string) ($a['requesting_rc_name'] ?? ''));
        $year = (string) ($a['fiscal_year'] ?? '');
        $description = (string) ($a['description'] ?? '');

        $payload = [
            'allocation_id' => (int) ($a['allocation_id'] ?? 0),   // POST /print/rfa reads an RFA's number off the record by this (only once it is Approved)
            'allocation_number' => (string) ($a['allocation_number'] ?? ''),
            'allocation_type' => $type,
            'fiscal_year' => $year,
            'fiscal_year_label' => $year,
            'document_type' => (string) ($a['document_type'] ?? ''),
            'category_name' => $categoryName,
            'program_code' => (string) ($a['program_code'] ?? ''),
            'program_name' => (string) ($a['program_name'] ?? ''),
            'sub_program_code' => (string) ($a['sub_program_code'] ?? ''),
            'sub_program_name' => (string) ($a['sub_program_name'] ?? ''),
            'project_code' => (string) ($a['project_code'] ?? ''),
            'project_name' => (string) ($a['project_name'] ?? ''),
            'project_description' => $description,
            'requested_amount' => $requestedStr,
            'requested_amount_raw' => $requested, // the unformatted number behind requested_amount — forAllocation() needs it for computedByFims(), not sensitive on its own (same figure, just unformatted)
            'allocated_amount' => $allocatedStr,
            'remarks' => (string) ($a['remarks'] ?? ''),
            // the CO certificate's validity wording: for bidding purposes / for whatever legal purpose it may serve
            'purpose' => (string) ($a['purpose'] ?? ''),
            'fund_source_name' => self::fundSource($lines),
            // The Budget Officer's own endorsement date (fims.budget_allocation.budget_officer_processed_at, stamped
            // by BudgetAllocationService::process() on THAT step's approve) once it has one; before that, the
            // requesting office's own Request Date (request_date — "90", stamped once at creation, shown in the
            // form's own Request Date section); created_at is the last resort, for a record that predates both
            // columns (the LAA writes its day without the leading zero).
            'date' => self::longDate($a['budget_officer_processed_at'] ?? $a['request_date'] ?? $a['created_at'] ?? null, $type === 'LAA' ? 'F j, Y' : 'F d, Y'),
        ];
        // A Regional / District requesting office prints the regional CBA.
        if ($regional) {
            $payload['issuing_office'] = 'REGIONAL';
        }

        // The regional CBA reads its one amount as `amount ?? allocated_amount ?? requested_amount`, and `??` takes an EMPTY
        // allocated_amount ('' — a CBA has no cash requirement) over the requested one, printing P0.00. So a CBA says its
        // amount outright: the requested one (else the allocated), as the main-office CBA does ("requested first, else
        // allocated"). The main-office CBA never reads `amount`, so this changes nothing for it. (RFA and LAA set it below.)
        if ($type === 'CBA') {
            $payload['amount'] = $requestedStr !== '' ? $requestedStr : $allocatedStr;
        }

        if ($type === 'RFA') {
            $payload['rfa_no'] = $payload['allocation_number'];
            $payload['amount'] = $requestedStr;
            $payload['particulars'] = $description;
            // payee = the requesting office; MAIN prints the STAFF form, Regional / District the REGIONAL OFFICE form
            $payload['payee_name'] = $office;
            $payload['requesting_department_type'] = $dept;
            if ($categoryName !== '') {
                $payload['rfa_type'] = mb_strtoupper($categoryName) . ' – Php 30 Million and below (' . ($dept === 'MAIN' ? 'STAFF' : 'REGIONAL OFFICE') . ')';
            }
            foreach (['cert_correct_name', 'cert_correct_title', 'cert_correct_office',
                'signatory_name_2', 'signatory_position_2', 'signatory_name_3', 'signatory_position_3',
                'signatory_name_4', 'signatory_position_4'] as $blank) {
                $payload[$blank] = '';
            }
            $payload['this_request'] = $requestedStr !== '' ? $requestedStr : '0';
            // Part II's money (a, b, c, g — and h, j = the amount) is worked out by RfaPrintService from the COB lines this request
            // draws on, across ALL its project blocks: their ids go in, the print service reads each COB's current balance, Account
            // Payable and Disbursement itself (this builder touches no database).
            $payload['cob_line_item_ids'] = self::lineItemIds($lines);
            // C. Funding Source: a COB has no SARO / OR reference of its own, but the RFA itself is charged to a SARO
            // or a Trust Fund when one was tagged to its project (budget_allocation.fund_tracking_id —
            // BudgetAllocationService::attachSaro() puts it, and whatever it carries, on $a['saro']). Without one
            // every one of these prints blank. Trust Fund vs SARO follows $a['saro']['funding_source']
            // (fims.fund_tracking_type.fund_tracking_code) exactly as readone/memo-process-readone.php's own SARO
            // card does: a Trust Fund shows Name of Agency + the OR raised against it instead of a SARO No. — a
            // Trust Fund's own number is never printed mislabeled as one.
            $saro = is_array($a['saro'] ?? null) ? $a['saro'] : [];
            $isTrustFund = strtoupper(trim((string) ($saro['funding_source'] ?? ''))) === 'TRUST FUND';
            // NG Support / Corporate Receipt follow the request's own Type of Fund (self::fundSource() above reads
            // the same first line, just already relabelled "NG Subsidy" for display — this wants the raw name).
            $typeOfFundRaw = '';
            foreach ($lines as $l) {
                $t = trim((string) ($l['type_of_fund'] ?? ''));
                if ($t !== '') {
                    $typeOfFundRaw = $t;
                    break;
                }
            }
            $payload['funding_source'] = [
                'saro_no' => !$isTrustFund ? (string) ($a['saro_no'] ?? '') : '',
                'saro_date' => !$isTrustFund ? (self::longDate($a['saro_date'] ?? null, 'F d, Y') ?? '') : '',
                'or_no' => $isTrustFund ? (string) ($saro['or_no'] ?? '') : '',
                'or_date' => $isTrustFund ? (self::longDate($saro['or_date'] ?? null, 'F d, Y') ?? '') : '',
                'corporate_receipts' => stripos($typeOfFundRaw, 'corporate receipt') === 0,
                'ng_support' => stripos($typeOfFundRaw, 'ng support') === 0,
                // No Subsidy / Equity data exists anywhere in the system (fims.type_of_fund has no such values) —
                // these print unchecked, same as before, until there is something to check them from.
                'subsidy' => false, 'equity' => false,
                'agency_name' => $isTrustFund ? (string) ($saro['agency_name'] ?? '') : '',
            ];
        }

        if ($type === 'LAA') {
            $payload['laa_number'] = $payload['allocation_number'];
            $payload['amount'] = $requestedStr;
            $payload['description'] = $description;
            foreach (['for_name', 'for_title', 'thru_name', 'thru_title', 'sig_name', 'sig_title'] as $blank) {
                $payload[$blank] = '';
            }
            // the requesting office: the addressee / "To transfer obligation made to <office> …"
            $payload['office_name'] = $office;
        }

        return $payload;
    }

    /**
     * A CAF (CafService row) + the RFA it certifies (BudgetAllocationService::fetchById row, [] when there is none) -> the CAF
     * print payload. The CAF carries its RFA's number, which prints "per RFA# …". Purpose = the RFA's description; the amount
     * = the sum of the CAF Amount of its lines; the fund = the Type of Fund of its first line.
     *
     * Every CAF is laid out like the CAF template (CafPrintService::templateStyle()). An FMD (main office) CAF names the RFA's
     * vendor as the payee, when there is one. A Regional / District requesting office words the payee the regional way:
     * "… entered into with <VENDOR> with principal office at <address> …", or, when the RFA has no vendor, "… in favor of
     * <the requesting office> …".
     */
    public static function cafPayload(array $caf, array $rfa = [], string $vendorAddress = ''): array
    {
        $lines = self::lines($caf['line_transaction'] ?? null);
        $amount = array_sum(array_map(fn ($l) => self::num($l['caf_amount'] ?? 0), $lines));
        $fund = self::fundSource($lines) ?: self::fundSource(self::lines($rfa['line_transaction'] ?? null));
        $dept = self::deptType($rfa['requesting_rc_office_type'] ?? '');
        // A typed Payee (payee_name, no real vendor on file) stands in for vendor_name here when there is no vendor.
        $vendor = trim((string) ($rfa['vendor_name'] ?? '')) ?: trim((string) ($rfa['payee_name'] ?? ''));
        $office = trim((string) ($rfa['requesting_rc_name'] ?? ''));
        $address = trim($vendorAddress);

        $payload = [
            'caf_number' => (string) ($caf['caf_number'] ?? ''),
            'allocation_number' => (string) ($rfa['allocation_number'] ?? ''),   // "per RFA# …"
            'caf_amount' => self::money($amount),
            'purpose' => (string) ($rfa['description'] ?? ''),
            'fund_source_name' => $fund,
            'date' => self::isoDate($caf['created_at'] ?? null),
            'payee_name' => $vendor,
            'payee_office_address' => $vendor !== '' ? $address : '',
        ];

        if (in_array($dept, ['REGIONAL', 'DISTRICT'], true)) {
            $payload['issuing_office'] = 'REGIONAL';
            $payload['ref_type'] = 'RFA';
            if ($vendor !== '') {
                $payload['body_variant'] = 'entered_into_with';
            } else {
                $payload['body_variant'] = 'in_favor_of';
                $payload['payee_name'] = $office;
            }
        }

        return $payload;
    }

    /**
     * An RFA (BudgetAllocationService::fetchById row) -> a CAF print payload BEFORE any fims.caf row exists for it
     * yet — same shape as cafPayload(), but the amount and fund come straight from the RFA's OWN lines (every
     * project block, linesOfAllocation() — same total forAllocation()'s own "requested" figure uses), since there
     * are no CAF lines yet. caf_number and allocation_number stay blank (CafPrintService::model() already prints
     * "CAF" / leaves the "per RFA# …" footnote out when they are) — and `reminders` marks the certificate as a
     * preview, printed on the page itself, so it is never mistaken for the real, signed one.
     */
    public static function cafPreviewPayload(array $rfa, string $vendorAddress = ''): array
    {
        $lines = self::linesOfAllocation($rfa);
        $amount = array_sum(array_map(fn ($l) => self::num($l['requested_amount'] ?? 0), $lines));
        $fund = self::fundSource($lines);
        $dept = self::deptType($rfa['requesting_rc_office_type'] ?? '');
        $vendor = trim((string) ($rfa['vendor_name'] ?? '')) ?: trim((string) ($rfa['payee_name'] ?? ''));
        $office = trim((string) ($rfa['requesting_rc_name'] ?? ''));
        $address = trim($vendorAddress);

        $payload = [
            'caf_number' => '',
            'allocation_number' => (string) ($rfa['allocation_number'] ?? ''),
            'caf_amount' => self::money($amount),
            'purpose' => (string) ($rfa['description'] ?? ''),
            'fund_source_name' => $fund,
            'payee_name' => $vendor,
            'payee_office_address' => $vendor !== '' ? $address : '',
            'reminders' => ['heading' => 'PREVIEW — NOT YET CERTIFIED', 'items' => [
                'This RFA has not reached its final approval yet; its amount, payee and fund source may still change before the real CAF is created.',
            ]],
        ];

        if (in_array($dept, ['REGIONAL', 'DISTRICT'], true)) {
            $payload['issuing_office'] = 'REGIONAL';
            $payload['ref_type'] = 'RFA';
            if ($vendor !== '') {
                $payload['body_variant'] = 'entered_into_with';
            } else {
                $payload['body_variant'] = 'in_favor_of';
                $payload['payee_name'] = $office;
            }
        }

        return $payload;
    }

    // ═══════════════════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * All of an allocation's lines across every project block (`projects`, see
     * BudgetAllocationService::attachProjects()) — falls back to the row's own mirrored line_transaction when
     * `projects` isn't present (e.g. a CAF row, which has no project blocks of its own).
     */
    private static function linesOfAllocation(array $a): array
    {
        if (isset($a['projects']) && is_array($a['projects']) && $a['projects']) {
            $lines = [];
            foreach ($a['projects'] as $block) {
                array_push($lines, ...self::lines($block['line_transaction'] ?? null));
            }

            return $lines;
        }

        return self::lines($a['line_transaction'] ?? null);
    }

    /** line_transaction -> a list of line arrays (a single object counts as one line; anything else as none). */
    private static function lines(mixed $lt): array
    {
        if (is_string($lt)) {
            $lt = json_decode($lt, true);
        }
        if (!is_array($lt)) {
            return [];
        }

        return array_values(array_filter(array_is_list($lt) ? $lt : [$lt], 'is_array'));
    }

    /** The budget line item (COB) ids of line_transaction lines — each once, blanks and non-numbers dropped, in the order they first appear. */
    private static function lineItemIds(array $lines): array
    {
        $ids = [];
        foreach ($lines as $l) {
            $id = $l['budget_line_item_id'] ?? null;
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    /** The Type of Fund of the first line that has one ("Sources of Fund" on the certificates). */
    private static function fundSource(array $lines): string
    {
        foreach ($lines as $l) {
            $t = trim((string) ($l['type_of_fund'] ?? ''));
            if ($t !== '') {
                return self::fundSourceLabel($t);
            }
        }

        return '';
    }

    /**
     * The printed label for a Type of Fund. Every "NG Support" variant (fims.type_of_fund: "NG SUPPORT - GAA" / "-
     * NF" / "- UF") reads as "NG Subsidy" on the certificates, regardless of which one it is — everything else
     * (Trust Fund, Corporate Receipt, ...) prints as stored.
     */
    private static function fundSourceLabel(string $name): string
    {
        return stripos($name, 'ng support') === 0 ? 'NG Subsidy' : $name;
    }

    /** A stored amount ("1,500.50", 1500.5, null, junk) -> a non-negative float; junk counts as 0. */
    private static function num(mixed $v): float
    {
        $s = str_replace(',', '', trim((string) $v));

        return is_numeric($s) && (float) $s > 0 ? (float) $s : 0.0;
    }

    private static function money(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    /** The calendar day of a timestamp ("2026-11-16 09:15:00.5+08") as Y-m-d, '' when it is not one. */
    private static function isoDate(mixed $ts): string
    {
        $s = trim((string) $ts);

        return preg_match('/^\d{4}-\d{2}-\d{2}/', $s) && ($d = \DateTime::createFromFormat('Y-m-d', substr($s, 0, 10))) && $d->format('Y-m-d') === substr($s, 0, 10)
            ? substr($s, 0, 10) : '';
    }

    /** A timestamp as a written date ("November 16, 2026"); null (print date = today) when it is not one. */
    private static function longDate(mixed $ts, string $format): ?string
    {
        $iso = self::isoDate($ts);

        return $iso === '' ? null : \DateTime::createFromFormat('Y-m-d', $iso)->format($format);
    }

    private function categoryName(mixed $categoryId): string
    {
        $id = (int) $categoryId;
        if ($id <= 0) {
            return '';
        }

        // soft-deleted categories keep their name: an old request still reads as it did
        return trim((string) App\ExecuteScalar("SELECT name FROM fims.budget_category WHERE budget_category_id = {$id}", 'DB'));
    }

    private function vendorAddress(mixed $vendorId): string
    {
        $id = (int) $vendorId;
        if ($id <= 0) {
            return '';
        }

        return trim((string) App\ExecuteScalar("SELECT address FROM fims.vendors WHERE vendor_id = {$id}", 'DB'));
    }
}
