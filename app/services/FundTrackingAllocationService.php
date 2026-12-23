<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Part 2 "Fund Allocation and Assignment" of a SARO — and, the same way, of a Trust Fund and of an NDRRMC record (the funds NHA receives other than a SARO; their Part 1 is
 * the funding agreement). One set of rules for all three; only the wording differs (kindLabel / amountName) and what Part 1 must have before a NEW fund is saved with its
 * projects (missingPart1). An NCA or an OR is never touched.
 *
 * There is NO approval flow (removed 12-10): a SARO / Trust Fund / NDRRMC record has no Draft / For Approval / Approved / Returned status — it is in effect as soon as it is saved, and
 * nothing is locked, submitted, approved or returned. fims.fund_tracking.status_id is never written or read for them any more (a value left in it by the old flow is simply ignored).
 *
 * Used by FundTrackingServices (create / update / fetchById / list) and by the routes in app/routes/fund_tracking.php (project-budgets, projects-held). The text below says "SARO" for
 * brevity; read it as "the fund" for a Trust Fund / NDRRMC record, whose own amount is its Approved Funding Amount.
 *
 * PART 2 — fims.fund_tracking_allocation ("01 - table/61"): the projects a SARO is assigned to and what each gets.
 *   "Approved Budget (COB)" of a project = its Approved Amount on the COB for the SARO's fiscal year = the sum of budget_line_items.suggested_amount of the
 *   Approved budget requests that carry the project (CobService::sourcesAndUses(), the COB's own approved_amount — NOT the revised amount).
 *   Two caps hold whenever the projects are saved: a project's allocated amount may not be more than its Approved Budget — a project with NO Approved Budget on the COB for the year
 *   has no cap (12-16: it used to be refused, "no Approved Budget … cannot be allocated any funds"), and the amounts of all the projects together may not be
 *   more than the SARO's own amount (FundTrackingServices::prepareSaroSave() passes strict = true, requireOne = true).
 *   The Allocated Amount itself is RECOMMENDED, NOT REQUIRED (12-08): a project can be saved with none (stored 0.00) and is then not checked against the COB;
 *   the caps only apply to the amounts that are given. At least one project is still needed.
 *
 * ONE FUND PER PROJECT (12-09, widened 12-10): a project belongs to ONE fund record in all — a SARO, a Trust Fund or an NDRRMC record, whichever has it first. A Part 2 that includes a project that already
 *   belongs to ANOTHER such fund — of ANY of the three types, not only the same one — is refused (prepare(), $fundId = the fund being saved; a project already in its own saved Part 2 is never refused).
 *   projectsHeld() says which projects belong to which fund; the forms' Part 2 pickers leave them out (GET /fund_tracking/projects-held) and Fund Adjustment & Realignment holds its To / increase
 *   project to the same rule. (Until 12-10 a SARO and a Trust Fund could share a project — that was only ever my reading of "SARO"; the user then asked for all three.)
 *
 * WHO MAY MANAGE FUNDS — canManageFunds(): the Financial Management Department (GlobalService::isFmdUser — the user's RC, by rc_code) and the superadmin
 *   (GlobalService::isSuperAdminUser — the built-in administrator included). Only they add, edit, delete or import fund records (the write routes of
 *   app/routes/fund_tracking.php refuse everybody else with a 403). Everybody else — Accounting, the other offices, a user with no RC — only reads.
 */
class FundTrackingAllocationService
{
    /** The kinds of fund that have Part 2: kind => the wording of its messages. */
    private const KINDS = [
        'SARO'   => ['label' => 'SARO', 'amount' => 'SARO Amount'],
        'TRUST'  => ['label' => 'Trust Fund', 'amount' => 'Approved Funding Amount'],
        'NDRRMC' => ['label' => 'NDRRMC record', 'amount' => 'Approved Funding Amount'],
    ];

    /** the tracking type codes (UPPER, "_" read as a space) of each kind's funds */
    private const KIND_CODES = ['SARO' => ['SARO'], 'TRUST' => ['TRUST FUND', 'TRUST'], 'NDRRMC' => ['NDRRMC']];

    /** NUMERIC(18,2) — more than this cannot be stored */
    private const MAX_AMOUNT = 9999999999999999.0;

    private string $tableAlloc = 'fims.fund_tracking_allocation';
    private string $tableFt = 'fims.fund_tracking';

    /** @var array<int, array<string, array{approved:float,name:string}>|null> fiscal year => project_code => COB figure (null = the COB could not be read) */
    private array $budgetCache = [];

    /** 'SARO' | 'TRUST' | 'NDRRMC' for a tracking type code (a Trust Fund's is spelled "TRUST FUND" or "TRUST"), or null: an NCA, an OR … have no Part 2 */
    public static function kindOfTypeCode(?string $code): ?string
    {
        return match (strtoupper(trim(str_replace('_', ' ', (string) $code)))) {
            'SARO' => 'SARO',
            'TRUST FUND', 'TRUST' => 'TRUST',
            'NDRRMC' => 'NDRRMC',
            default => null,
        };
    }

    /** "SARO" / "Trust Fund" / "NDRRMC record" */
    public static function kindLabel(string $kind): string
    {
        return self::KINDS[$kind]['label'] ?? self::KINDS['SARO']['label'];
    }

    /** what the fund's own amount is called: "SARO Amount" / "Approved Funding Amount" */
    public static function amountName(string $kind): string
    {
        return self::KINDS[$kind]['amount'] ?? self::KINDS['SARO']['amount'];
    }

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private static function money(float $v): string
    {
        return '₱'.number_format($v, 2);
    }

    // =========================================================================
    // Who may manage funds
    // =========================================================================

    /**
     * May this user manage funds — add, edit, delete, import? The Financial Management Department (the user's RC, by rc_code:
     * GlobalService::isFmdUser) and the superadmin. FAILS CLOSED like both: no user, no RC or a failed lookup is "no". Used by the write routes of
     * app/routes/fund_tracking.php.
     */
    public static function canManageFunds(?int $userId): bool
    {
        return GlobalService::isSuperAdminUser($userId) || GlobalService::isFmdUser($userId);
    }

    // =========================================================================
    // COB — the Approved Budget of a project
    // =========================================================================

    /**
     * Every project's Approved Amount on the COB for one fiscal year: project_code => { approved, name }. Only Approved budget requests count
     * (CobService), across every office. null when the COB could not be read — the caller decides whether that blocks (a save with amounts does).
     *
     * @return array<string, array{approved:float,name:string}>|null
     */
    public function cobBudgets(int $fiscalYear): ?array
    {
        if (array_key_exists($fiscalYear, $this->budgetCache)) {
            return $this->budgetCache[$fiscalYear];
        }
        $out = null;
        try {
            $res = (new CobService())->sourcesAndUses(['fiscal_yr' => $fiscalYear], '', 2);
            if (!empty($res['success'])) {
                $out = [];
                foreach ($res['data'] ?? [] as $r) {
                    $code = trim((string) ($r['project_code'] ?? ''));
                    if ($code === '') {
                        continue;   // a line with no project belongs to no project
                    }
                    $out[$code] ??= ['approved' => 0.0, 'name' => (string) ($r['project_name'] ?? '')];
                    $out[$code]['approved'] = round($out[$code]['approved'] + (float) ($r['amount'] ?? 0), 2);
                }
            }
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::cobBudgets '.$e->getMessage());
        }

        return $this->budgetCache[$fiscalYear] = $out;
    }

    // =========================================================================
    // Allocations — validate, save, read
    // =========================================================================

    /** A typed amount as a number: "1,250,000.50", "₱ 1250000" ... null when it is not one */
    private static function toAmount(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = str_replace([',', '₱', ' '], '', trim((string) $v));

        return $s !== '' && is_numeric($s) ? (float) $s : null;
    }

    /**
     * Validates the `allocations` of a request and makes the rows to save.
     *
     * @param mixed $allocations [{ project_code, allocated_amount }, …]
     * @param bool  $strict      a save that holds the projects to the caps: every amount that is given (> 0) within the project's COB Approved Budget (a project with none has no cap), and all of them within $sarAmount.
     *                           An amount left blank / 0 is allowed (recommended, not required) and is not checked.
     * @param bool  $requireOne  at least one project
     * @param string $kind       'SARO' (the default) | 'TRUST' | 'NDRRMC' — the wording of the messages (the kind of the fund being saved)
     * @param ?int   $fundId     the fund being saved (null = a new one): a project belongs to ONE fund record, so one that already belongs to ANOTHER SARO / Trust Fund / NDRRMC record is refused
     *                           (projectsHeld()) — unless the fund already has it in its saved Part 2 (an older duplicate does not stop it being saved)
     * @return array{0: ?list<array<string,mixed>>, 1: ?string} [rows, error]
     */
    public function prepare(mixed $allocations, ?int $fiscalYear, float $sarAmount, bool $strict, bool $requireOne, string $kind = 'SARO', ?int $fundId = null): array
    {
        if (!is_array($allocations)) {
            return [null, 'allocations must be a list of { project_code, allocated_amount }.'];
        }
        $items = [];
        foreach (array_values($allocations) as $i => $a) {
            if (!is_array($a)) {
                return [null, 'Allocation #'.($i + 1).' is not valid.'];
            }
            $code = trim((string) ($a['project_code'] ?? ''));
            $raw = $a['allocated_amount'] ?? null;
            $blankAmount = $raw === null || trim((string) $raw) === '';
            if ($code === '' && $blankAmount) {
                continue;   // the empty "add another project" row the form left unfilled
            }
            if ($code === '') {
                return [null, 'Allocation #'.($i + 1).': choose the project.'];
            }
            $amt = $blankAmount ? 0.0 : self::toAmount($raw);
            if ($amt === null) {
                return [null, "Allocation for {$code}: the allocated amount is not a number."];
            }
            if ($amt < 0) {
                return [null, "Allocation for {$code}: the allocated amount cannot be negative."];
            }
            if ($amt > self::MAX_AMOUNT) {
                return [null, "Allocation for {$code}: the allocated amount is too large."];
            }
            if (isset($items[$code])) {
                return [null, "Project {$code} is listed more than once — add its amounts together in one row."];
            }
            $items[$code] = round($amt, 2);
        }

        if ($requireOne && !$items) {
            return [null, 'Add at least one project to the Fund Allocation and Assignment before saving.'];
        }
        if (!$items) {
            return [[], null];
        }

        // every project must exist; its sub-program is copied from it
        $codes = array_keys($items);
        $list = implode(', ', array_map(fn ($c) => $this->str($c), $codes));
        $found = [];
        foreach (App\ExecuteRows("SELECT project_code, project_name, sub_program_code FROM fims.project WHERE project_code IN ({$list})", 'DB') ?: [] as $p) {
            $found[$p['project_code']] = $p;
        }
        foreach ($codes as $c) {
            if (!isset($found[$c])) {
                return [null, "Project {$c} does not exist."];
            }
        }

        // one project, one fund: it may not already belong to another SARO, Trust Fund or NDRRMC record — see projectsHeld()
        $held = $this->projectsHeld($fundId);
        if ($held) {
            $mine = $fundId ? array_column($this->forSaro($fundId), 'project_code') : [];
            foreach ($codes as $c) {
                if (isset($held[$c]) && !in_array($c, $mine, true)) {
                    $who = ($found[$c]['project_name'] ?? '') !== '' ? "{$c} — {$found[$c]['project_name']}" : $c;
                    $by = $held[$c]['reference_id'] !== '' ? $held[$c]['reference_id'] : '#'.$held[$c]['fund_id'];
                    $label = $held[$c]['label'];

                    return [null, "Project {$who} is already assigned to {$label} {$by}. A project can belong to only one SARO, Trust Fund or NDRRMC record — choose another project, or take it off {$by} first."];
                }
            }
        }

        $budgets = $fiscalYear ? $this->cobBudgets($fiscalYear) : null;

        // The Allocated Amount is RECOMMENDED, not required: a project may be assigned with no amount yet (it is stored as 0.00). The caps below only apply to a
        // project that has an amount — one with none has nothing to check against the COB — and to the total, which is simply 0 when none is given.
        $anyAmount = count(array_filter($items, static fn (float $a): bool => $a > 0)) > 0;
        if ($strict && $anyAmount) {
            if (!$fiscalYear) {
                return [null, 'The Fiscal Year is needed to check the allocation against the COB.'];
            }
            if ($budgets === null) {
                return [null, "The COB for FY {$fiscalYear} could not be read, so the allocation cannot be checked against it. Try again."];
            }
            $total = 0.0;
            foreach ($items as $code => $amt) {
                if ($amt <= 0) {
                    continue;   // assigned with no amount yet — nothing to hold to the COB
                }
                $cap = $budgets[$code]['approved'] ?? 0.0;
                // A project with NO Approved Budget on the COB for this year (not on it, or 0.00) is not held to one — it has no cap (12-16, at the user's request; it used to be refused).
                // A project that has one is still capped by it.
                if ($cap > 0 && round($amt - $cap, 2) > 0) {
                    return [null, "Project {$code}: the allocated amount ".self::money($amt).' is more than its Approved Budget '.self::money($cap)." on the COB for FY {$fiscalYear}."];
                }
                $total += $amt;
            }
            if (round($total - $sarAmount, 2) > 0) {
                return [null, 'The projects add up to '.self::money($total).', more than the '.self::amountName($kind).' '.self::money($sarAmount).'.'];
            }
        }

        $rows = [];
        $n = 0;
        foreach ($items as $code => $amt) {
            $rows[] = [
                'project_code' => $code,
                'sub_program' => ($found[$code]['sub_program_code'] ?? '') !== '' ? $found[$code]['sub_program_code'] : null,
                'approved_budget' => $budgets !== null && isset($budgets[$code]) ? $budgets[$code]['approved'] : null,
                'allocated_amount' => $amt,
                'sort_order' => $n++,
            ];
        }

        return [$rows, null];
    }

    /**
     * The projects that already belong to a SARO, a Trust Fund or an NDRRMC record (any of the three), other than $exceptFundId: project_code => { fund_id, reference_id, label } — the first such fund;
     * `label` is that fund's own kind ("SARO" / "Trust Fund" / "NDRRMC record").
     * A project belongs to a fund when it is in the fund's Part 2 (fims.fund_tracking_allocation), is the project_code of a fund that has no Part 2 (saved before there was one), or was
     * given to it by an approved Fund Adjustment of THAT fund (fims.fund_adjustment_line — left out when table 62 has not been run; for a Fund Transfer the TO project is the receiving SARO's). A deleted fund does not, nor does an NCA / OR. A project belongs to one fund record only, whatever its type.
     * Used by prepare() (the Part 2 save), by Fund Adjustment (FundAdjustmentService) and by GET /fund_tracking/projects-held (what the Part 2 pickers leave out).
     *
     * @return array<string, array{fund_id:int,reference_id:string,label:string}>
     */
    public function projectsHeld(?int $exceptFundId = null): array
    {
        $codes = implode(', ', array_map(fn (string $c): string => $this->str($c), array_merge(...array_values(self::KIND_CODES))));
        $except = (int) $exceptFundId;
        $legs = [
            "SELECT TRIM(a.project_code) AS project_code, a.fund_tracking_id AS fund_id FROM {$this->tableAlloc} a",
            "SELECT TRIM(f.project_code), f.id FROM {$this->tableFt} f
              WHERE COALESCE(TRIM(f.project_code), '') <> '' AND NOT EXISTS (SELECT 1 FROM {$this->tableAlloc} a WHERE a.fund_tracking_id = f.id)",
        ];
        if ((int) App\ExecuteScalar("SELECT CASE WHEN to_regclass('fims.fund_adjustment') IS NOT NULL AND to_regclass('fims.fund_adjustment_line') IS NOT NULL THEN 1 ELSE 0 END", 'DB') === 1) {
            // A project handed over by an approved Fund TRANSFER (SARO to SARO) belongs to the SARO it was given TO (to_fund_tracking_id), not the one the request was filed on. Only once the
            // column exists (alter 111) — until then the plain line, so a database that has not been updated yet keeps saving SARO / Trust Fund / NDRRMC forms.
            $hasTo = (int) App\ExecuteScalar("SELECT CASE WHEN EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'fims' AND table_name = 'fund_adjustment' AND column_name = 'to_fund_tracking_id') THEN 1 ELSE 0 END", 'DB') === 1;
            $holder = $hasTo ? "CASE WHEN x.adjustment_type = 'TRANSFER' AND l.line_role = 'TO' THEN x.to_fund_tracking_id ELSE x.fund_tracking_id END" : 'x.fund_tracking_id';
            $legs[] = "SELECT TRIM(l.project_code), {$holder} FROM fims.fund_adjustment_line l JOIN fims.fund_adjustment x ON x.id = l.fund_adjustment_id
                        WHERE x.status = 'APPROVED' AND x.deleted_at IS NULL AND COALESCE(TRIM(l.project_code), '') <> ''";
        }
        $out = [];
        foreach (App\ExecuteRows(
            'SELECT h.project_code, h.fund_id, ft.reference_id, tt.fund_tracking_code FROM ('.implode(' UNION ', $legs).")  h
               JOIN {$this->tableFt} ft ON ft.id = h.fund_id AND ft.deleted_at IS NULL
               JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
              WHERE h.fund_id <> {$except} AND COALESCE(h.project_code, '') <> ''
                AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) IN ({$codes})
              ORDER BY h.fund_id, h.project_code",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['project_code']] ??= ['fund_id' => (int) $r['fund_id'], 'reference_id' => trim((string) ($r['reference_id'] ?? '')), 'label' => self::kindLabel(self::kindOfTypeCode((string) ($r['fund_tracking_code'] ?? '')) ?? 'SARO')];
        }

        return $out;
    }

    /** Replaces a SARO's allocations with these rows. Runs inside the caller's transaction (it throws on a failed statement). */
    public function replace(int $fundTrackingId, array $rows): void
    {
        App\Execute("DELETE FROM {$this->tableAlloc} WHERE fund_tracking_id = {$fundTrackingId}", 'DB');
        foreach ($rows as $r) {
            App\Execute(
                "INSERT INTO {$this->tableAlloc} (fund_tracking_id, project_code, sub_program, approved_budget, allocated_amount, sort_order) VALUES ("
                .$fundTrackingId.', '.$this->str($r['project_code']).', '
                .($r['sub_program'] !== null ? $this->str($r['sub_program']) : 'NULL').', '
                .($r['approved_budget'] !== null ? number_format((float) $r['approved_budget'], 2, '.', '') : 'NULL').', '
                .number_format((float) $r['allocated_amount'], 2, '.', '').', '
                .(int) $r['sort_order'].')',
                'DB'
            );
        }
    }

    /**
     * A SARO's allocations, in the order they were entered, each with the project's name, program and sub-program.
     *
     * @return list<array<string,mixed>>
     */
    public function forSaro(int $fundTrackingId): array
    {
        $rows = App\ExecuteRows(
            "SELECT a.id, a.project_code, p.project_name, p.program_code, pg.program_name,
                    COALESCE(a.sub_program, p.sub_program_code) AS sub_program_code, sp.sub_program_name,
                    a.approved_budget, a.allocated_amount, a.sort_order
               FROM {$this->tableAlloc} a
               LEFT JOIN fims.project p ON p.project_code = a.project_code
               LEFT JOIN fims.program pg ON pg.program_code = p.program_code
               LEFT JOIN fims.sub_program sp ON sp.sub_program_code = COALESCE(a.sub_program, p.sub_program_code)
              WHERE a.fund_tracking_id = {$fundTrackingId}
              ORDER BY a.sort_order, a.id",
            'DB'
        ) ?: [];

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'project_code' => (string) $r['project_code'],
            'project_name' => (string) ($r['project_name'] ?? ''),
            'program_code' => (string) ($r['program_code'] ?? ''),
            'program_name' => (string) ($r['program_name'] ?? ''),
            'sub_program_code' => (string) ($r['sub_program_code'] ?? ''),
            'sub_program_name' => (string) ($r['sub_program_name'] ?? ''),
            'approved_budget' => $r['approved_budget'] !== null ? (float) $r['approved_budget'] : null,
            'allocated_amount' => (float) $r['allocated_amount'],
            'sort_order' => (int) $r['sort_order'],
        ], $rows);
    }

    /** What is already allocated to a SARO's projects. */
    public function allocatedTotal(int $fundTrackingId): float
    {
        return round((float) App\ExecuteScalar("SELECT COALESCE(SUM(allocated_amount), 0) FROM {$this->tableAlloc} WHERE fund_tracking_id = {$fundTrackingId}", 'DB'), 2);
    }

    /**
     * Marks every fund row of a list with a short allocation summary:
     *   allocation_count  how many projects it is assigned to
     *   allocated_total   what it has given them
     * One query for all the rows. A failure never blocks the list (the keys are simply left off).
     *
     * @param list<array<string,mixed>> $rows nested rows; the ones that have Part 2 (a SARO, a Trust Fund, an NDRRMC record) are identified by the caller ($isSaro)
     * @return list<array<string,mixed>>
     */
    public function decorate(array $rows, callable $isSaro): array
    {
        try {
            $ids = [];
            foreach ($rows as $r) {
                if ($isSaro($r)) {
                    $ids[] = (int) $r['id'];
                }
            }
            if (!$ids) {
                return $rows;
            }
            $counts = [];
            foreach (App\ExecuteRows(
                "SELECT fund_tracking_id, COUNT(*) AS n, COALESCE(SUM(allocated_amount), 0) AS total
                   FROM {$this->tableAlloc} WHERE fund_tracking_id IN (".implode(', ', $ids).') GROUP BY fund_tracking_id',
                'DB'
            ) ?: [] as $c) {
                $counts[(int) $c['fund_tracking_id']] = [(int) $c['n'], round((float) $c['total'], 2)];
            }
            foreach ($rows as &$row) {
                if ($isSaro($row)) {
                    [$row['allocation_count'], $row['allocated_total']] = $counts[(int) $row['id']] ?? [0, 0.0];
                }
            }
            unset($row);
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::decorate '.$e->getMessage());
        }

        return $rows;
    }

    // =========================================================================
    // Part 1 of a new fund
    // =========================================================================

    /**
     * Fields a NEW fund needs before it is saved together with its projects — Part 1 of its form. $final = the values it will have. A SARO: Reference No., Fiscal Year, SARO Date, SARO Amount
     * (the client's Part 1). A Trust Fund / NDRRMC record: Reference ID, Fiscal Year, Fund Source, Funding Agency, Type of Funding Authority, Document Reference No., Date of
     * Agreement and Approved Funding Amount — plus the Liquidation Deadline when it is subject to liquidation and the Name of External Fund for Other External Funds.
     * (Only a new fund saved with its projects is asked for these: an edit, and a save that sends no projects, are as lenient as the API always was.)
     *
     * @return ?string the message, or null when they are all there
     */
    public function missingPart1(array $final, string $kind = 'SARO'): ?string
    {
        $blank = static fn (string $k): bool => trim((string) ($final[$k] ?? '')) === '';
        $missing = [];
        if ($kind === 'SARO') {
            if ($blank('reference_id')) {
                $missing[] = 'Reference No.';
            }
            if (empty($final['fiscal_year'])) {
                $missing[] = 'Fiscal Year';
            }
            if ($blank('date')) {
                $missing[] = 'SARO Date';
            }
            if (!isset($final['amount']) || (float) $final['amount'] <= 0) {
                $missing[] = 'SARO Amount';
            }
        } else {
            if ($blank('reference_id')) {
                $missing[] = 'Reference ID';
            }
            if (empty($final['fiscal_year'])) {
                $missing[] = 'Fiscal Year';
            }
            if ($blank('fund_source')) {
                $missing[] = 'Fund Source';
            } elseif (strtoupper(trim((string) $final['fund_source'])) === 'OTHER_EXTERNAL' && $blank('external_fund_name')) {
                $missing[] = 'Name of External Fund';
            }
            if ($blank('agency_name')) {
                $missing[] = 'Funding Agency';
            }
            if ($blank('funding_authority_type')) {
                $missing[] = 'Type of Funding Authority';
            }
            if ($blank('document_reference_no')) {
                $missing[] = 'Document Reference No.';
            }
            if ($blank('agreement_date')) {
                $missing[] = 'Date of Agreement';
            }
            if (!isset($final['amount']) || (float) $final['amount'] <= 0) {
                $missing[] = 'Approved Funding Amount';
            }
            $subject = $final['subject_to_liquidation'] ?? false;
            if (($subject === true || in_array(strtolower((string) $subject), ['1', 't', 'true'], true)) && $blank('liquidation_deadline')) {
                $missing[] = 'Liquidation Deadline';
            }
        }

        return $missing ? 'Complete the General Information first: '.implode(', ', $missing).'.' : null;
    }

    // =========================================================================
    // GET /fund_tracking/project-budgets
    // =========================================================================

    /**
     * What Part 2 shows next to a project: its Approved Budget on the COB for the fiscal year, for EVERY project that has one.
     *
     * @return array{success: bool, data?: array{fiscal_year:int, budgets: array<string, float>}, message?: string}
     */
    public function projectBudgets(int $fiscalYear): array
    {
        if ($fiscalYear < 1900 || $fiscalYear > 2999) {
            return ['success' => false, 'message' => 'fiscal_year is required.'];
        }
        $b = $this->cobBudgets($fiscalYear);
        if ($b === null) {
            return ['success' => false, 'message' => "The COB for FY {$fiscalYear} could not be read."];
        }

        return ['success' => true, 'data' => ['fiscal_year' => $fiscalYear, 'budgets' => array_map(static fn (array $x): float => $x['approved'], $b)]];
    }
}
