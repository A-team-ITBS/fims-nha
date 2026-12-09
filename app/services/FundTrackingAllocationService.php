<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Part 2 "Fund Allocation and Assignment" and the Draft -> For Approval -> Approved / Returned flow of a SARO — and, the same way, of a Trust Fund and of an
 * NDRRMC record (the funds NHA receives other than a SARO; their Part 1 is the funding agreement). One flow, one set of statuses, one approver setting for
 * all three; only the wording differs (kindLabel / amountName) and what Part 1 must have before a submit (missingForSubmit). An NCA or an OR is never touched.
 *
 * Used by FundTrackingServices (create / update / fetchById / list) and by the routes in app/routes/fund_tracking.php (submit / approve / return,
 * project-budgets). The text below says "SARO" for brevity; read it as "the fund" for a Trust Fund / NDRRMC record, whose own amount is its Approved Funding Amount.
 *
 * PART 2 — fims.fund_tracking_allocation ("01 - table/61"): the projects a SARO is assigned to and what each gets.
 *   "Approved Budget (COB)" of a project = its Approved Amount on the COB for the SARO's fiscal year = the sum of budget_line_items.suggested_amount of the
 *   Approved budget requests that carry the project (CobService::sourcesAndUses(), the COB's own approved_amount — NOT the revised amount).
 *   Two caps hold when a SARO is submitted (or edited after it is approved): a project's allocated amount may not be more than its Approved Budget, and the
 *   amounts of all the projects together may not be more than the SARO's own amount. A Draft is only held to "a project is chosen and an amount is a number".
 *   The Allocated Amount itself is RECOMMENDED, NOT REQUIRED (12-08): a project can be submitted with none (stored 0.00) and is then not checked against the COB;
 *   the caps only apply to the amounts that are given. At least one project is still needed to submit.
 *
 * ONE FUND PER PROJECT (12-09): a project is funded by ONE SARO — and by one Trust Fund, one NDRRMC record. A Part 2 (or a submit) that includes a project that already belongs to ANOTHER fund of the same kind
 *   is refused, a draft too (prepare(), $fundId = the fund being saved; a project already in its own saved Part 2 is never refused). projectsHeld() says which projects belong to which fund; the forms'
 *   Part 2 pickers leave them out (GET /fund_tracking/projects-held) and Fund Adjustment & Realignment holds its To / increase project to the same rule. A SARO and a Trust Fund may share a project.
 *
 * THE FLOW — statuses live in fims.settings_status (status_for = 'fund_tracking', "04 - seed_data/44"):
 *   DRAFT --submit--> FOR_APPROVAL --approve--> APPROVED
 *                          '--return (remarks required)--> RETURNED --submit--> FOR_APPROVAL
 *   A SARO saved before the flow existed (status_id NULL) is "legacy": it is shown as Approved, never goes back to Draft, and stays editable as it always was.
 *   FOR_APPROVAL locks the SARO — only someone who can approve it (or a superadmin) can still change it. Nothing else is held back by the status.
 *   Who approves (12-08) = the Financial Management Department (the user's RC 35-074-0000000-032, rc_id 013) or the admin / superadmin — the same people who manage
 *   funds (canManageFunds); settings_status.next_actors of the FOR_APPROVAL row is NOT consulted any more (it used to narrow this, and being empty by default it left
 *   the superadmin as the only approver). Every status change is written to fims.status_change_log (status_for = 'fund_tracking').
 *
 * WHO MAY MANAGE FUNDS — canManageFunds(): the Financial Management Department (GlobalService::isFmdUser — the user's RC, by rc_code) and the superadmin
 *   (GlobalService::isSuperAdminUser — the built-in administrator included). Only they add, edit, submit, delete or import fund records (the write routes of
 *   app/routes/fund_tracking.php refuse everybody else with a 403) and only they can approve / return one (canAct = canManageFunds). Everybody
 *   else — Accounting, the other offices, a user with no RC — only reads: approvalInfo() gives them no can_edit / can_submit / can_approve / can_return.
 */
class FundTrackingAllocationService
{
    public const STATUS_FOR = 'fund_tracking';
    public const DRAFT = 'DRAFT';
    public const FOR_APPROVAL = 'FOR_APPROVAL';
    public const APPROVED = 'APPROVED';
    public const RETURNED = 'RETURNED';

    /** The kinds of fund that have Part 2 and the flow: kind => the wording of its messages. */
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
    private string $tableStatus = 'fims.settings_status';

    /** @var array<string, array{id:int,name:string,color:?string,next_actors:?array}>|null keyed by UPPER(name) */
    private ?array $statusCache = null;
    /** @var array<int, array<string, array{approved:float,name:string}>|null> fiscal year => project_code => COB figure (null = the COB could not be read) */
    private array $budgetCache = [];
    /** @var array<int, array{super:bool,manage:bool,canAct:bool}> */
    private array $actorCache = [];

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

    /** "a SARO" / "a Trust Fund" / "an NDRRMC record" */
    private static function aKind(string $kind): string
    {
        $l = self::kindLabel($kind);

        return (preg_match('/^[AEIOU]/i', $l) || str_starts_with($l, 'NDRRMC') ? 'an ' : 'a ').$l;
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
    // Statuses and who may act
    // =========================================================================

    /** @return array<string, array{id:int,name:string,color:?string,next_actors:?array}> keyed by UPPER(name) */
    public function statuses(): array
    {
        if ($this->statusCache === null) {
            $this->statusCache = [];
            $rows = App\ExecuteRows(
                "SELECT id, name, color, next_actors FROM {$this->tableStatus} WHERE status_for = ".$this->str(self::STATUS_FOR).' ORDER BY id',
                'DB'
            ) ?: [];
            foreach ($rows as $r) {
                $actors = $r['next_actors'] ?? null;
                if (is_string($actors)) {
                    $actors = json_decode($actors, true);
                }
                $this->statusCache[strtoupper(trim((string) $r['name']))] = [
                    'id' => (int) $r['id'],
                    'name' => strtoupper(trim((string) $r['name'])),
                    'color' => $r['color'] ?? null,
                    'next_actors' => is_array($actors) ? $actors : null,
                ];
            }
        }

        return $this->statusCache;
    }

    public function statusId(string $name): ?int
    {
        return $this->statuses()[strtoupper($name)]['id'] ?? null;
    }

    /** The flow status a status_id stands for, or null — a SARO with no status (or one of another module's) is "legacy". */
    public function statusName(?int $statusId): ?string
    {
        if (!$statusId) {
            return null;
        }
        foreach ($this->statuses() as $name => $s) {
            if ($s['id'] === (int) $statusId) {
                return $name;
            }
        }

        return null;
    }

    private static function label(string $status): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $status)));
    }

    /** Superadmin = user level -1 (the built-in administrator, or a uac.users row listing -1). GlobalService::isSuperAdminUser(), which also knows the built-in
     *  administrator when the route passes no id (fund_tracking.php turns an id <= 0 into null). Fails closed. */
    private function isSuperAdmin(int $userId): bool
    {
        return GlobalService::isSuperAdminUser($userId);
    }

    /**
     * May this user manage funds — add, edit, submit, delete, import, approve / return? The Financial Management Department (the user's RC, by rc_code:
     * GlobalService::isFmdUser) and the superadmin. FAILS CLOSED like both: no user, no RC or a failed lookup is "no". Used by the write routes of
     * app/routes/fund_tracking.php and by actor() / approvalInfo().
     */
    public static function canManageFunds(?int $userId): bool
    {
        return GlobalService::isSuperAdminUser($userId) || GlobalService::isFmdUser($userId);
    }

    /** @return array{super:bool,manage:bool,canAct:bool} what this user is, worked out once per request: a superadmin, someone who may manage funds (FMD /
     *  the superadmin — canManageFunds), and someone who can approve / return a fund — the same people: FMD or the admin (12-08; not narrowed by next_actors) */
    private function actor(?int $userId): array
    {
        $userId = (int) $userId;
        if (!isset($this->actorCache[$userId])) {
            $manage = self::canManageFunds($userId);
            $this->actorCache[$userId] = [
                'super' => $this->isSuperAdmin($userId),
                'manage' => $manage,
                'canAct' => $manage,
            ];
        }

        return $this->actorCache[$userId];
    }

    /**
     * The workflow state of one SARO and what $userId may do with it. `status` is what to show (a legacy SARO shows as APPROVED, `legacy` = true).
     *   can_edit     the form may be saved (everything but a For Approval SARO this user cannot act on) — FMD / the superadmin only (canManageFunds)
     *   can_submit   Draft / Returned — FMD / the superadmin only
     *   can_approve / can_return   For Approval, and this user is of the FMD or the admin / superadmin (Return = the "reject": its remarks are required)
     *   locked       For Approval and this user cannot act on it — shown, not editable
     *
     * @return array<string, mixed>
     */
    public function approvalInfo(?int $statusId, ?int $userId, bool $withRemarks = false, ?int $recordId = null): array
    {
        $name = $this->statusName($statusId);
        $shown = $name ?? self::APPROVED;
        $actor = $this->actor($userId);
        $can = $actor['canAct'];
        $manage = $actor['manage'];   // everybody but FMD / the superadmin only reads
        $forApproval = $name === self::FOR_APPROVAL;
        $info = [
            'status' => $shown,
            'label' => self::label($shown),
            'status_id' => $name !== null ? (int) $statusId : $this->statusId(self::APPROVED),
            'color' => $this->statuses()[$shown]['color'] ?? '#16A34A',
            'legacy' => $name === null,
            'locked' => $forApproval && !$can,
            'can_edit' => $manage && (!$forApproval || $can),
            'can_submit' => $manage && in_array($name, [self::DRAFT, self::RETURNED], true),
            'can_approve' => $forApproval && $can,
            'can_return' => $forApproval && $can,
            'remarks' => null,
        ];
        if ($withRemarks && $recordId && $name === self::RETURNED) {
            try {
                $info['remarks'] = GlobalService::getLatestRemarks(self::STATUS_FOR, $recordId);
            } catch (\Throwable $e) {
                App\LogError('FundTrackingAllocationService::approvalInfo '.$e->getMessage());
            }
        }

        return $info;
    }

    // =========================================================================
    // COB — the Approved Budget of a project
    // =========================================================================

    /**
     * Every project's Approved Amount on the COB for one fiscal year: project_code => { approved, name }. Only Approved budget requests count
     * (CobService), across every office. null when the COB could not be read — the caller decides whether that blocks (a submit does, a draft does not).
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
     * @param bool  $strict      a SARO that is being submitted / is approved: every amount that is given (> 0) within the project's COB Approved Budget, and all of them within $sarAmount.
     *                           An amount left blank / 0 is allowed (recommended, not required) and is not checked.
     * @param bool  $requireOne  at least one project (a submit)
     * @param string $kind       'SARO' (the default) | 'TRUST' | 'NDRRMC' — the wording of the messages, and which funds a project may not already belong to
     * @param ?int   $fundId     the fund being saved (null = a new one): a project is funded by ONE fund of a kind, so one that already belongs to ANOTHER fund of this kind is refused
     *                           (projectsHeld()), a draft too — unless the fund already has it in its saved Part 2 (an older duplicate does not stop it being saved)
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
            return [null, 'Add at least one project to the Fund Allocation and Assignment before submitting.'];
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

        // one project, one fund of this kind: it may not already belong to another SARO (Trust Fund, NDRRMC record) — see projectsHeld()
        $held = $this->projectsHeld($kind, $fundId);
        if ($held) {
            $mine = $fundId ? array_column($this->forSaro($fundId), 'project_code') : [];
            foreach ($codes as $c) {
                if (isset($held[$c]) && !in_array($c, $mine, true)) {
                    $who = ($found[$c]['project_name'] ?? '') !== '' ? "{$c} — {$found[$c]['project_name']}" : $c;
                    $by = $held[$c]['reference_id'] !== '' ? $held[$c]['reference_id'] : '#'.$held[$c]['fund_id'];
                    $label = self::kindLabel($kind);

                    return [null, "Project {$who} is already assigned to {$label} {$by}. A project is funded by one {$label} only — choose another project, or take it off {$by} first."];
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
                if ($cap <= 0) {
                    return [null, "Project {$code} has no Approved Budget on the COB for FY {$fiscalYear}, so it cannot be allocated any funds."];
                }
                if (round($amt - $cap, 2) > 0) {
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
     * The projects that already belong to a fund of $kind ('SARO' | 'TRUST' | 'NDRRMC'), other than $exceptFundId: project_code => { fund_id, reference_id, label } — the first such fund.
     * A project belongs to a fund when it is in the fund's Part 2 (fims.fund_tracking_allocation), is the project_code of a fund that has no Part 2 (saved before there was one), or was
     * given to it by an approved Fund Adjustment of THAT fund (fims.fund_adjustment_line — left out when table 62 has not been run). Any status of the fund counts (a Draft that has
     * the project has claimed it); a deleted fund does not, nor does an NCA / OR. A project is funded by one SARO only — a Trust Fund and a SARO may still share one.
     * Used by prepare() (the Part 2 save), by Fund Adjustment (FundAdjustmentService) and by GET /fund_tracking/projects-held (what the Part 2 pickers leave out).
     *
     * @return array<string, array{fund_id:int,reference_id:string,label:string}>
     */
    public function projectsHeld(string $kind, ?int $exceptFundId = null): array
    {
        $codes = implode(', ', array_map(fn (string $c): string => $this->str($c), self::KIND_CODES[$kind] ?? []));
        if ($codes === '') {
            return [];
        }
        $except = (int) $exceptFundId;
        $legs = [
            "SELECT TRIM(a.project_code) AS project_code, a.fund_tracking_id AS fund_id FROM {$this->tableAlloc} a",
            "SELECT TRIM(f.project_code), f.id FROM {$this->tableFt} f
              WHERE COALESCE(TRIM(f.project_code), '') <> '' AND NOT EXISTS (SELECT 1 FROM {$this->tableAlloc} a WHERE a.fund_tracking_id = f.id)",
        ];
        if ((int) App\ExecuteScalar("SELECT CASE WHEN to_regclass('fims.fund_adjustment') IS NOT NULL AND to_regclass('fims.fund_adjustment_line') IS NOT NULL THEN 1 ELSE 0 END", 'DB') === 1) {
            $legs[] = "SELECT TRIM(l.project_code), x.fund_tracking_id FROM fims.fund_adjustment_line l JOIN fims.fund_adjustment x ON x.id = l.fund_adjustment_id
                        WHERE x.status = 'APPROVED' AND x.deleted_at IS NULL AND COALESCE(TRIM(l.project_code), '') <> ''";
        }
        $out = [];
        foreach (App\ExecuteRows(
            'SELECT h.project_code, h.fund_id, ft.reference_id FROM ('.implode(' UNION ', $legs).")  h
               JOIN {$this->tableFt} ft ON ft.id = h.fund_id AND ft.deleted_at IS NULL
               JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
              WHERE h.fund_id <> {$except} AND COALESCE(h.project_code, '') <> ''
                AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) IN ({$codes})
              ORDER BY h.fund_id, h.project_code",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['project_code']] ??= ['fund_id' => (int) $r['fund_id'], 'reference_id' => trim((string) ($r['reference_id'] ?? '')), 'label' => self::kindLabel($kind)];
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
     * Marks every SARO row of a list with its flow state and a short allocation summary:
     *   approval          approvalInfo() without the remarks
     *   allocation_count  how many projects it is assigned to
     *   allocated_total   what it has given them
     * One query for all the rows. A failure never blocks the list (the keys are simply left off).
     *
     * @param list<array<string,mixed>> $rows nested rows; the ones that have Part 2 (a SARO, a Trust Fund, an NDRRMC record) are identified by the caller ($isSaro)
     * @return list<array<string,mixed>>
     */
    public function decorate(array $rows, callable $isSaro, ?int $userId): array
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
                    $row['approval'] = $this->approvalInfo(isset($row['status_id']) ? (int) $row['status_id'] : null, $userId);
                    [$row['allocation_count'], $row['allocated_total']] = $counts[(int) $row['id']] ?? [0, 0.0];
                }
            }
            unset($row);
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::decorate '.$e->getMessage());
        }

        return $rows;
    }

    /**
     * The status changes of a SARO, oldest first: [{ status, label, remarks, changed_by, changed_by_name, changed_at }].
     *
     * @return list<array<string,mixed>>
     */
    public function history(int $fundTrackingId): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT l.status, l.remarks, l.changed_by, l.changed_at,
                        TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS changed_by_name
                   FROM fims.status_change_log l
                   LEFT JOIN uac.users u ON u.user_id = l.changed_by
                  WHERE l.status_for = ".$this->str(self::STATUS_FOR).' AND l.record_id = '.$this->str((string) $fundTrackingId).'
                  ORDER BY l.changed_at, l.status_change_log_id',
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::history '.$e->getMessage());

            return [];
        }

        return array_map(static fn (array $r): array => [
            'status' => strtoupper((string) $r['status']),
            'label' => self::label((string) $r['status']),
            'remarks' => $r['remarks'] !== null && trim((string) $r['remarks']) !== '' ? (string) $r['remarks'] : null,
            'changed_by' => $r['changed_by'] !== null ? (int) $r['changed_by'] : null,
            'changed_by_name' => trim((string) ($r['changed_by_name'] ?? '')),
            'changed_at' => $r['changed_at'],
        ], $rows);
    }

    // =========================================================================
    // What a save means for the status (used by FundTrackingServices::create / update)
    // =========================================================================

    /**
     * Fields a fund needs before it can be submitted — Part 1 of its form. $final = the values it will have. A SARO: Reference No., Fiscal Year, SARO Date, SARO Amount
     * (the client's Part 1). A Trust Fund / NDRRMC record: Reference ID, Fiscal Year, Fund Source, Funding Agency, Type of Funding Authority, Document Reference No., Date of
     * Agreement and Approved Funding Amount — plus the Liquidation Deadline when it is subject to liquidation and the Name of External Fund for Other External Funds.
     * (Only a submit asks for these: a draft, and the saves of an older record, are as lenient as the API always was.)
     *
     * @return ?string the message, or null when they are all there
     */
    public function missingForSubmit(array $final, string $kind = 'SARO'): ?string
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

    /**
     * What saving a SARO does to its status. $saveAs is the request's `save_as` ('draft', 'submit' or null/'' = leave the status as it is).
     *
     * @return array{0: ?array{status: ?string, set_status_id: bool, status_id: ?int, strict: bool, require_one: bool, log: ?string}, 1: ?string} [plan, error]
     *   status        the status the SARO ends up in (null = legacy)
     *   set_status_id the status_id column is to be written (status_id is its new value)
     *   strict        hold the allocations to the caps (see prepare())
     *   require_one   at least one project
     *   log           the status to write to the audit trail, or null
     */
    public function planSave(?string $saveAs, ?int $currentStatusId, bool $isNew, ?int $userId, string $kind = 'SARO'): array
    {
        $what = self::kindLabel($kind);
        $saveAs = strtolower(trim((string) $saveAs));
        if (!in_array($saveAs, ['', 'draft', 'submit'], true)) {
            return [null, "save_as must be 'draft' or 'submit'."];
        }
        $cur = $isNew ? null : $this->statusName($currentStatusId);
        $legacy = !$isNew && $cur === null;
        $draftId = $this->statusId(self::DRAFT);
        $forApprovalId = $this->statusId(self::FOR_APPROVAL);
        if (($saveAs === 'draft' && $draftId === null) || ($saveAs === 'submit' && $forApprovalId === null)) {
            return [null, 'The approval statuses are not set up yet — run the "fund_tracking" status seed (04 - seed_data/44).'];
        }

        if ($saveAs === 'draft') {
            if ($legacy || in_array($cur, [self::APPROVED, self::FOR_APPROVAL], true)) {
                return [null, ($cur === self::FOR_APPROVAL ? ucfirst(self::aKind($kind)).' that is for approval' : 'An approved '.$what).' cannot be saved as a draft.'];
            }
            // a Returned SARO stays Returned (its remarks stay with it) until it is submitted again
            if ($cur === self::RETURNED) {
                return [['status' => self::RETURNED, 'set_status_id' => false, 'status_id' => null, 'strict' => false, 'require_one' => false, 'log' => null], null];
            }

            return [['status' => self::DRAFT, 'set_status_id' => true, 'status_id' => $draftId, 'strict' => false, 'require_one' => false,
                'log' => $cur === self::DRAFT ? null : self::DRAFT], null];
        }

        if ($saveAs === 'submit') {
            if (!$isNew && !in_array($cur, [self::DRAFT, self::RETURNED], true)) {
                return [null, $cur === self::FOR_APPROVAL ? "This {$what} has already been submitted for approval." : "This {$what} is already approved."];
            }

            return [['status' => self::FOR_APPROVAL, 'set_status_id' => true, 'status_id' => $forApprovalId, 'strict' => true, 'require_one' => true,
                'log' => self::FOR_APPROVAL], null];
        }

        // no save_as: the status stays as it is
        if ($cur === self::FOR_APPROVAL && !$this->actor($userId)['canAct']) {
            return [null, "This {$what} has been submitted for approval and is locked — only its approver can change it until it is returned."];
        }
        $open = in_array($cur, [self::DRAFT, self::RETURNED], true);

        return [['status' => $cur, 'set_status_id' => false, 'status_id' => null, 'strict' => !$open,
            'require_one' => in_array($cur, [self::APPROVED, self::FOR_APPROVAL], true), 'log' => null], null];
    }

    /** Writes a status change to the audit trail. Never throws. */
    public function log(int $fundTrackingId, string $status, ?int $userId, ?string $remarks = null): void
    {
        GlobalService::logStatusChange(self::STATUS_FOR, $fundTrackingId, $status, $userId, $remarks);
    }

    // =========================================================================
    // Submit / approve / return — POST /fund_tracking/{submit|approve|return}/{id}
    // =========================================================================

    /**
     * The fund's row — a SARO, a Trust Fund or an NDRRMC record — with its `kind` ('SARO' | 'TRUST' | 'NDRRMC'); null when there is no such fund.
     *
     * @return array<string,mixed>|null
     */
    private function fundRow(int $id): ?array
    {
        $row = App\ExecuteRow(
            "SELECT ft.id, ft.reference_id, ft.fiscal_year, ft.date, ft.amount, ft.status_id, ft.agency_name, tt.fund_tracking_code AS type_code,
                    ".$this->agreementColumns()."
               FROM {$this->tableFt} ft
               JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
              WHERE ft.id = {$id} AND ft.deleted_at IS NULL",
            'DB'
        );
        $kind = $row ? self::kindOfTypeCode((string) $row['type_code']) : null;
        if ($kind === null) {
            return null;
        }
        $row['kind'] = $kind;

        return $row;
    }

    /** the funding-agreement columns of a Trust Fund / NDRRMC record, as the SELECT of fundRow() lists them — NULLs where the migration (91 / 92) has not been run, so a SARO still submits */
    private function agreementColumns(): string
    {
        static $have = null;
        if ($have === null) {
            $have = [];
            foreach (App\ExecuteRows("SELECT column_name FROM information_schema.columns WHERE table_schema = 'fims' AND table_name = 'fund_tracking'", 'DB') ?: [] as $c) {
                $have[$c['column_name']] = true;
            }
        }
        $cols = [];
        foreach (['fund_source', 'external_fund_name', 'funding_authority_type', 'document_reference_no', 'agreement_date', 'subject_to_liquidation', 'liquidation_deadline'] as $c) {
            $cols[] = isset($have[$c]) ? "ft.{$c}" : "NULL AS {$c}";
        }

        return implode(', ', $cols);
    }

    /**
     * Moves a SARO to $to if it still has the status it was read with (checked in the UPDATE itself, so two people acting at once cannot both win), and logs it.
     */
    private function move(array $row, string $to, ?int $userId, ?string $remarks): array
    {
        $toId = $this->statusId($to);
        if ($toId === null) {
            return ['success' => false, 'message' => 'The approval statuses are not set up yet — run the "fund_tracking" status seed (04 - seed_data/44).', 'httpCode' => 500];
        }
        $what = self::kindLabel((string) ($row['kind'] ?? 'SARO'));
        $id = (int) $row['id'];
        $cur = $row['status_id'] !== null ? (int) $row['status_id'] : null;
        $moved = App\ExecuteRow(
            "UPDATE {$this->tableFt} SET status_id = {$toId}, updated_at = CURRENT_TIMESTAMP
              WHERE id = {$id} AND deleted_at IS NULL AND status_id ".($cur === null ? 'IS NULL' : "= {$cur}").' RETURNING id',
            'DB'
        );
        if (!$moved) {
            return ['success' => false, 'message' => "This {$what} was changed by someone else a moment ago — reload it and try again.", 'httpCode' => 409];
        }
        $this->log($id, $to, $userId, $remarks);

        return ['success' => true, 'message' => $what.' '.strtolower(self::label($to)).'.', 'id' => $id, 'approval' => $this->approvalInfo($toId, $userId, true, $id)];
    }

    /** Draft / Returned -> For Approval, checked as strictly as "Submit for Approval" on the form. */
    public function submit(int $id, ?int $userId): array
    {
        try {
            $row = $this->fundRow($id);
            if (!$row) {
                return ['success' => false, 'message' => "Fund {$id} not found (only a SARO, a Trust Fund or an NDRRMC record has this).", 'httpCode' => 404];
            }
            $kind = $row['kind'];
            $what = self::kindLabel($kind);
            $cur = $this->statusName($row['status_id'] !== null ? (int) $row['status_id'] : null);
            if (!in_array($cur, [self::DRAFT, self::RETURNED], true)) {
                return ['success' => false, 'message' => $cur === self::FOR_APPROVAL ? "This {$what} has already been submitted for approval." : "This {$what} is already approved.", 'httpCode' => 409];
            }
            if (($m = $this->missingForSubmit($row, $kind)) !== null) {
                return ['success' => false, 'message' => $m, 'httpCode' => 422];
            }
            $saved = array_map(static fn (array $a): array => ['project_code' => $a['project_code'], 'allocated_amount' => $a['allocated_amount']], $this->forSaro($id));
            [, $error] = $this->prepare($saved, (int) $row['fiscal_year'], (float) $row['amount'], true, true, $kind, $id);
            if ($error !== null) {
                return ['success' => false, 'message' => $error, 'httpCode' => 422];
            }

            return $this->move($row, self::FOR_APPROVAL, $userId, null);
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::submit '.$e->getMessage());

            return ['success' => false, 'message' => 'The fund could not be submitted.', 'httpCode' => 500];
        }
    }

    /** For Approval -> Approved. Only an approver (or a superadmin). */
    public function approve(int $id, ?int $userId): array
    {
        return $this->decide($id, $userId, self::APPROVED, null);
    }

    /** For Approval -> Returned, with the reason (required). Only an approver (or a superadmin). */
    public function returnBack(int $id, ?int $userId, ?string $remarks): array
    {
        $remarks = trim((string) $remarks);
        if ($remarks === '') {
            return ['success' => false, 'message' => 'Enter the reason for returning it.', 'httpCode' => 422];
        }

        return $this->decide($id, $userId, self::RETURNED, $remarks);
    }

    private function decide(int $id, ?int $userId, string $to, ?string $remarks): array
    {
        try {
            $row = $this->fundRow($id);
            if (!$row) {
                return ['success' => false, 'message' => "Fund {$id} not found (only a SARO, a Trust Fund or an NDRRMC record has this).", 'httpCode' => 404];
            }
            $what = self::kindLabel($row['kind']);
            $cur = $this->statusName($row['status_id'] !== null ? (int) $row['status_id'] : null);
            if ($cur !== self::FOR_APPROVAL) {
                return ['success' => false, 'message' => $cur === null || $cur === self::APPROVED ? "This {$what} is already approved." : "This {$what} has not been submitted for approval.", 'httpCode' => 409];
            }
            if (!$this->actor($userId)['canAct']) {
                return ['success' => false, 'message' => 'You are not allowed to '.($to === self::APPROVED ? 'approve' : 'return')." this {$what}.", 'httpCode' => 403];
            }

            return $this->move($row, $to, $userId, $remarks);
        } catch (\Throwable $e) {
            App\LogError('FundTrackingAllocationService::decide '.$e->getMessage());

            return ['success' => false, 'message' => 'The fund could not be '.($to === self::APPROVED ? 'approved' : 'returned').'.', 'httpCode' => 500];
        }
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
