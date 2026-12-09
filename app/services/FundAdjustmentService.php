<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Fund Adjustment and Realignment — a request to modify a PREVIOUSLY RELEASED funding authority (a SARO, a Trust Fund or an NDRRMC record of fims.fund_tracking) and the
 * fund assignment of its projects, with an approval. It is a register of its own on the Budget Amendment page (app/pages/budget-revision-page.php) and it NEVER touches the
 * COB: nothing here reads or writes a budget line, a budget request or the budget revision ledger (fims.budget_line_item_revision_transaction) — that is what the Budget
 * Amendment requests (BudgetRevisionService) do. Tables: fims.fund_adjustment, fund_adjustment_line, fund_adjustment_attachment ("01 - table/62").
 *
 * PART 1 — General Information: Adjustment Ref. No. (generated: ADJ-<year>-<running number>), Adjustment date, Adjustment type, the funding being amended (+ its fund source /
 *   funding agency, read off the funding), the reason / justification, a document reference no. and the supporting documents (an uploaded file or a link).
 * PART 2 — Current Funding Status (read-only, fundingStatus()): NCA issued, Actual funds received, Outstanding CBA earmarked, Obligations (RFA), Outstanding AP, Actual
 *   disbursements and the Funding balance — worked out live from what FIMS holds, and frozen on the request (funding_snapshot) when it is approved. See fundingStatus() for what each
 *   figure is, and for what a Trust Fund / NDRRMC record cannot say (no RFA is charged to one).
 * PART 3 — Proposed Adjustment, by type:
 *   REALIGNMENT  a FROM project and a TO project: the FROM project's fund assignment goes down by the amount and the TO project's goes up by the same — the funding authority is unchanged.
 *   INCREASE     Increase in Funding Authority — one TARGET project: its assignment AND the funding authority go up by the amount.
 *   REDUCTION    Reduction in Funding Authority — one TARGET project: its assignment AND the funding authority go down by the amount.
 *   Each project shows its program, sub-program, current fund assignment, the amount and the revised fund assignment (current − amount for FROM / REDUCTION, + amount for TO / INCREASE).
 *
 * FUND ASSIGNMENT of a project under a funding = what the funding gave it when it was saved — its Part 2 (fims.fund_tracking_allocation; a SARO, a Trust Fund or an NDRRMC record has one); a funding with none but a project_code is
 * assigned wholly to that project — + the SUM of `delta` of the lines of every APPROVED adjustment of that funding. The original rows are never rewritten.
 * ONE FUNDING PER PROJECT: a project that already belongs to another funding of the same kind (another SARO for a SARO...) cannot receive funds from this one — a realignment's TO project and an
 * increase's project must be one of this funding's own or one that no funding of the kind has (projectsHeldElsewhere(); check() refuses it, and the form does not offer it).
 * What the RFAs have USED: for a SARO, the requested amounts of the approved RFAs charged to it are taken off the project they were for (BudgetAllocationService::chargedByProject(), by each RFA's project
 *   block), so a project's CURRENT fund assignment = given + approved adjustments − used by RFAs — what it has left to give away. The SARO's own balance has always followed the RFAs (the ledger); the projects now do too.
 * FUNDING AUTHORITY = fund_tracking.amount + the SUM of the AUTHORITY rows of the SARO ledger (SaroTransactionService, fims.saro_transaction): approving an INCREASE / REDUCTION appends one, so
 * the SARO's balance and the RFA over-balance check follow by themselves, and fund_tracking.amount is never rewritten.
 *
 * THE FLOW — status is a column of the request:
 *   DRAFT --submit--> FOR_APPROVAL --approve--> APPROVED
 *                          '--return (remarks required)--> RETURNED --submit--> FOR_APPROVAL
 *   Only a DRAFT / RETURNED request can be edited or deleted. A draft is held only to what it needs to make sense; SUBMITTING it (and APPROVING it, again, against the data as it is then — other
 *   approvals can move an assignment in between) holds it to everything: the reason, the amounts, and what each project actually has. Who approves / returns = the Financial Management
 *   Department (FMD, the reviewer of the Budget Amendment requests on the same page) and the superadmin; everyone else files and follows. Every status change is written to
 *   fims.status_change_log (status_for = 'fund_adjustment').
 *   Only a fund that is Approved (or saved before its own flow existed) can be amended — a SARO, a Trust Fund and an NDRRMC record all go through the Draft → For Approval → Approved flow.
 */
class FundAdjustmentService
{
    public const STATUS_FOR = 'fund_adjustment';

    public const REALIGNMENT = 'REALIGNMENT';
    public const INCREASE = 'INCREASE';
    public const REDUCTION = 'REDUCTION';

    public const DRAFT = 'DRAFT';
    public const FOR_APPROVAL = 'FOR_APPROVAL';
    public const APPROVED = 'APPROVED';
    public const RETURNED = 'RETURNED';

    private const TYPE_LABELS = [
        self::REALIGNMENT => 'Fund Realignment',
        self::INCREASE => 'Increase in Funding Authority',
        self::REDUCTION => 'Reduction in Funding Authority',
    ];

    /** what a funding is called on the screen, by its tracking type's code — the only three kinds that can be amended */
    private const FUND_TYPES = ['SARO' => 'SARO', 'TRUST FUND' => 'Trust Fund', 'NDRRMC' => 'NDRRMC'];

    /** NUMERIC(18,2) — more than this cannot be stored */
    private const MAX_AMOUNT = 9999999999999999.0;

    private const ATTACHMENT_KEY_PREFIX = 'fund-adjustment-attachments/';
    private const ATTACHMENT_ALLOWED_EXT = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif'];
    private const ATTACHMENT_MAX_BYTES = 20 * 1024 * 1024;

    private string $table = 'fims.fund_adjustment';
    private string $tableLine = 'fims.fund_adjustment_line';
    private string $tableAttach = 'fims.fund_adjustment_attachment';
    private string $tableFt = 'fims.fund_tracking';

    private ?int $viewerId = null;
    /** @var array<int,bool> user id => may approve / return, worked out once per request */
    private array $reviewerCache = [];

    /** The signed-in user the rules are applied for (the API sets nothing: it is CurrentUserID()). Tests set it. */
    public function setViewer(?int $userId): self
    {
        $this->viewerId = $userId;

        return $this;
    }

    private function viewer(): int
    {
        return $this->viewerId ?? (int) App\CurrentUserID();
    }

    // =========================================================================
    // small helpers
    // =========================================================================

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function num(float $v): string
    {
        return number_format(round($v, 2), 2, '.', '');
    }

    private static function money(float $v): string
    {
        return '₱'.number_format($v, 2);
    }

    /** A typed amount as a number: "1,250,000.50", "₱ 1250000" ... null when it is not one */
    private static function toAmount(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = str_replace([',', '₱', ' '], '', trim((string) $v));

        return $s !== '' && is_numeric($s) ? (float) $s : null;
    }

    private function fail(string $message, int $code = 400): array
    {
        return ['success' => false, 'message' => $message, 'httpCode' => $code];
    }

    private function failure(\Throwable $e, string $what): array
    {
        $m = $e->getMessage();
        App\LogError('FundAdjustmentService: '.$what.' — '.$m);
        if (preg_match('/fund_adjustment(_line|_attachment)?\b.{0,80}does not exist/is', $m)) {
            return $this->fail('Fund adjustments need a database update that has not been applied yet. Run "_assets/sql/01 - fims/01 - table/62 - fims_fund_adjustment.sql" (or node install_system.js --sql-only), then reload.', 500);
        }

        return $this->fail($e instanceof \InvalidArgumentException || $e instanceof \RuntimeException ? $m : 'The fund adjustment could not be '.$what.'.', $e instanceof \InvalidArgumentException ? 400 : 500);
    }

    private function rollbackQuietly(bool $started): void
    {
        if ($started) {
            try {
                App\Execute('ROLLBACK', 'DB');
            } catch (\Throwable $ignored) {
            }
        }
    }

    private static function typeLabel(?string $type): string
    {
        return self::TYPE_LABELS[strtoupper((string) $type)] ?? (string) $type;
    }

    private static function statusLabel(string $status): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $status)));
    }

    /** Who is looking: a superadmin, or the Financial Management Department — the people who approve / return. */
    private function canReview(?int $userId = null): bool
    {
        $userId = $userId ?? $this->viewer();

        return $this->reviewerCache[$userId] ??= (GlobalService::isSuperAdminUser($userId) || GlobalService::isFmdUser($userId));
    }

    /** @return array{can_edit:bool,can_submit:bool,can_delete:bool,can_approve:bool,can_return:bool} what the viewer may do with a request in this status */
    private function permissions(string $status): array
    {
        $open = in_array($status, [self::DRAFT, self::RETURNED], true);
        $review = $status === self::FOR_APPROVAL && $this->canReview();

        return ['can_edit' => $open, 'can_submit' => $open, 'can_delete' => $open, 'can_approve' => $review, 'can_return' => $review];
    }

    // =========================================================================
    // The funding: what can be amended, its details, its assignments, its status (Part 1 / Part 2)
    // =========================================================================

    private function typeCodeSql(string $alias = 'tt'): string
    {
        return "UPPER(REPLACE(COALESCE({$alias}.fund_tracking_code, ''), '_', ' '))";
    }

    /**
     * The fundings a request can amend, newest fiscal year first: every live SARO, Trust Fund and NDRRMC record that is Approved (or has no flow status — saved before the flow existed).
     * Each: { id, type ('SARO' | 'TRUST FUND' | 'NDRRMC'), type_label, reference_id, description, fiscal_year, date, amount (its own), authority (amount + approved authority changes),
     * agency_name }.
     */
    public function funds(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT ft.id, ft.reference_id, ft.description, ft.fiscal_year, ft.date, COALESCE(ft.amount, 0) AS amount, ft.agency_name,
                        {$this->typeCodeSql()} AS type_code
                   FROM {$this->tableFt} ft
                   JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                   LEFT JOIN fims.settings_status st ON st.id = ft.status_id AND st.status_for = 'fund_tracking'
                  WHERE ft.deleted_at IS NULL AND {$this->typeCodeSql()} IN ('SARO', 'TRUST FUND', 'NDRRMC')
                    AND (st.id IS NULL OR UPPER(st.name) = 'APPROVED')
                  ORDER BY ft.fiscal_year DESC NULLS LAST, ft.id DESC",
                'DB'
            ) ?: [];
            $authority = (new SaroTransactionService())->authorityBySaro(array_column($rows, 'id'));

            return ['success' => true, 'data' => array_map(static fn (array $r): array => [
                'id' => (int) $r['id'],
                'type' => (string) $r['type_code'],
                'type_label' => self::FUND_TYPES[$r['type_code']] ?? (string) $r['type_code'],
                'reference_id' => trim((string) ($r['reference_id'] ?? '')),
                'description' => trim((string) ($r['description'] ?? '')),
                'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
                'date' => $r['date'] ?? null,
                'amount' => round((float) $r['amount'], 2),
                'authority' => round((float) $r['amount'] + ($authority[(int) $r['id']] ?? 0.0), 2),
                'agency_name' => trim((string) ($r['agency_name'] ?? '')),
            ], $rows)];
        } catch (\Throwable $e) {
            return $this->failure($e, 'loaded');
        }
    }

    /**
     * One funding as a request sees it, or null when it is not one a request can amend (gone, deleted, not a SARO / Trust Fund / NDRRMC record, or one that is not Approved yet).
     *
     * @return array<string,mixed>|null
     */
    private function fundRow(int $id, bool $lock = false): ?array
    {
        $row = App\ExecuteRow(
            "SELECT ft.id, ft.reference_id, ft.description, ft.fiscal_year, ft.date, COALESCE(ft.amount, 0) AS amount, ft.agency_name, ft.project_code, ft.status_id,
                    {$this->typeCodeSql()} AS type_code, UPPER(COALESCE(st.name, '')) AS status_name
               FROM {$this->tableFt} ft
               JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
               LEFT JOIN fims.settings_status st ON st.id = ft.status_id AND st.status_for = 'fund_tracking'
              WHERE ft.id = {$id} AND ft.deleted_at IS NULL".($lock ? ' FOR UPDATE OF ft' : ''),
            'DB'
        );
        if (!$row || !isset(self::FUND_TYPES[$row['type_code']])) {
            return null;
        }
        if ($row['status_name'] !== '' && $row['status_name'] !== self::APPROVED) {
            return null;   // a fund still in its own Draft / For Approval / Returned is not an authority yet
        }

        return $row;
    }

    /** @return array<string,mixed> a funding row in the shape the screens use */
    private function fundPayload(array $r, float $authorityAdj): array
    {
        return [
            'id' => (int) $r['id'],
            'type' => (string) $r['type_code'],
            'type_label' => self::FUND_TYPES[$r['type_code']] ?? (string) $r['type_code'],
            'reference_id' => trim((string) ($r['reference_id'] ?? '')),
            'description' => trim((string) ($r['description'] ?? '')),
            'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
            'date' => $r['date'] ?? null,
            'amount' => round((float) $r['amount'], 2),
            'authority_adjustment' => round($authorityAdj, 2),
            'authority' => round((float) $r['amount'] + $authorityAdj, 2),
            'agency_name' => trim((string) ($r['agency_name'] ?? '')),
        ];
    }

    /**
     * The fund assignment of every project of a funding: project_code => { base, adjusted, current } — `base` is what the funding gave it when it was saved (the SARO's Part 2; a funding with
     * none but a project_code is assigned wholly to that project), `adjusted` the SUM of `delta` of the APPROVED adjustments (except $exceptId), `charged` what the RFAs charged to a SARO have used of it
     * (BudgetAllocationService::chargedByProject() — only for a project the funding already has, and only a SARO is ever charged), `current` = base + adjusted − charged: what the project has left. A project
     * the funding only reaches through an approved adjustment is in it too (base 0).
     *
     * @return array<string, array{base:float,adjusted:float,charged:float,current:float}>
     */
    private function assignmentMap(array $fund, ?int $exceptId = null): array
    {
        $id = (int) $fund['id'];
        $out = [];
        $base = [];
        try {
            foreach (App\ExecuteRows("SELECT project_code, SUM(allocated_amount) AS amt FROM fims.fund_tracking_allocation WHERE fund_tracking_id = {$id} GROUP BY project_code", 'DB') ?: [] as $r) {
                $base[(string) $r['project_code']] = round((float) $r['amt'], 2);
            }
        } catch (\Throwable $e) {
            App\LogError('FundAdjustmentService::assignmentMap (allocations) '.$e->getMessage());   // the table is not there yet: the funding has no Part 2
        }
        if (!$base && trim((string) ($fund['project_code'] ?? '')) !== '') {
            $base[trim((string) $fund['project_code'])] = round((float) $fund['amount'], 2);
        }
        foreach ($base as $code => $amt) {
            $out[$code] = ['base' => $amt, 'adjusted' => 0.0, 'current' => $amt];
        }
        foreach (App\ExecuteRows(
            "SELECT l.project_code, SUM(l.delta) AS d FROM {$this->tableLine} l JOIN {$this->table} a ON a.id = l.fund_adjustment_id
              WHERE a.fund_tracking_id = {$id} AND a.status = 'APPROVED' AND a.deleted_at IS NULL".($exceptId ? " AND a.id <> {$exceptId}" : '').' GROUP BY l.project_code',
            'DB'
        ) ?: [] as $r) {
            $code = (string) $r['project_code'];
            $out[$code] ??= ['base' => 0.0, 'adjusted' => 0.0, 'current' => 0.0];
            $out[$code]['adjusted'] = round((float) $r['d'], 2);
            $out[$code]['current'] = round($out[$code]['base'] + $out[$code]['adjusted'], 2);
        }

        // what the RFAs charged to this SARO have used of each project is no longer there to be given away (the SARO's balance goes down with it; so does the project's)
        $charged = [];
        if ((string) ($fund['type_code'] ?? '') === 'SARO') {
            try {
                $charged = (new BudgetAllocationService())->chargedByProject($id);
            } catch (\Throwable $e) {
                App\LogError('FundAdjustmentService::assignmentMap (RFA charges) '.$e->getMessage());
            }
        }
        foreach ($out as $code => $a) {
            $used = round((float) ($charged[(string) $code] ?? 0), 2);
            $out[$code]['charged'] = $used;
            $out[$code]['current'] = round($a['base'] + $a['adjusted'] - $used, 2);
        }

        return $out;
    }

    /**
     * The projects that already belong to ANOTHER funding of the same kind as $fund (another SARO for a SARO, another Trust Fund for a Trust Fund, ...): project_code => { fund_id, reference_id,
     * type_label } — the first such funding. What counts as "belongs" is FundTrackingAllocationService::projectsHeld() (its Part 2, a legacy project_code, an approved adjustment of that
     * funding; any status, never a deleted one) — the same rule the SARO / Trust Fund / NDRRMC forms hold their Part 2 to. A project is funded by one SARO only: a realignment / increase
     * cannot hand it to a second one.
     *
     * @return array<string, array{fund_id:int,reference_id:string,type_label:string}>
     */
    private function projectsHeldElsewhere(array $fund): array
    {
        $kind = FundTrackingAllocationService::kindOfTypeCode((string) $fund['type_code']);
        if ($kind === null) {
            return [];
        }
        $out = [];
        try {
            foreach ((new FundTrackingAllocationService())->projectsHeld($kind, (int) $fund['id']) as $code => $h) {
                $out[(string) $code] = [
                    'fund_id' => $h['fund_id'],
                    'reference_id' => $h['reference_id'],
                    'type_label' => self::FUND_TYPES[(string) $fund['type_code']] ?? (string) $fund['type_code'],
                ];
            }
        } catch (\Throwable $e) {
            App\LogError('FundAdjustmentService::projectsHeldElsewhere '.$e->getMessage());
        }

        return $out;
    }

    /**
     * Names for a set of project codes: code => { project_name, program_code, program_name, sub_program_code, sub_program_name }.
     *
     * @param list<string> $codes
     *
     * @return array<string, array<string,string>>
     */
    private function projectInfo(array $codes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes), static fn (string $c): bool => $c !== '')));
        if (!$codes) {
            return [];
        }
        $in = implode(', ', array_map(fn (string $c): string => $this->str($c), $codes));
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT p.project_code, p.project_name, p.program_code, pg.program_name, p.sub_program_code, sp.sub_program_name
               FROM fims.project p
               LEFT JOIN fims.program pg ON pg.program_code = p.program_code
               LEFT JOIN fims.sub_program sp ON sp.sub_program_code = p.sub_program_code
              WHERE p.project_code IN ({$in})",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['project_code']] = [
                'project_name' => (string) ($r['project_name'] ?? ''),
                'program_code' => (string) ($r['program_code'] ?? ''),
                'program_name' => (string) ($r['program_name'] ?? ''),
                'sub_program_code' => (string) ($r['sub_program_code'] ?? ''),
                'sub_program_name' => (string) ($r['sub_program_name'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * PART 2 — Current Funding Status of a funding, live:
     *   funding_authority   the funding's own amount + what approved Fund Adjustments added / took off (AUTHORITY rows of the SARO ledger)
     *   nca_issued          the NCAs released under it (fims.fund_tracking children of type NCA)
     *   funds_received      Trust Fund: the ORs (Official Receipts) under it — what has actually come in; any other funding: the NCAs (FIMS keeps no separate receipt of an NCA — the
     *                       "funds available" of Status of Funds)
     *   outstanding_cba     what the CBAs behind the RFAs charged to this SARO still hold earmarked (budget_line_item_earmark, status 'active') — a CBA is linked to a SARO only through its RFAs
     *   obligations         what the RFAs charged to the SARO have taken off it (the SARO ledger — the "RFA Charged" of the SARO Registry)
     *   outstanding_ap      obligations not yet disbursed (obligations − actual disbursements, never below 0)
     *   disbursements       what the RELEASED disbursement vouchers of the RFAs / LAAs charged to the SARO have paid (the way Status of Funds counts it)
     *   funding_balance     funding authority − obligations (the "Balance" of the SARO Registry)
     * RFAs are charged to a SARO only: for a Trust Fund / NDRRMC record the RFA-based figures are 0, and `notes` says so.
     *
     * @return array<string,mixed>
     */
    private function fundingStatus(array $fund, float $authorityAdj): array
    {
        $id = (int) $fund['id'];
        $type = (string) $fund['type_code'];
        $notes = [];

        $nca = round((float) App\ExecuteScalar(
            "SELECT COALESCE(SUM(c.amount), 0) FROM {$this->tableFt} c JOIN fims.fund_tracking_type ct ON ct.fund_tracking_type_id = c.tracking_type_id
              WHERE c.parent_id = {$id} AND c.deleted_at IS NULL AND {$this->typeCodeSql('ct')} = 'NCA'",
            'DB'
        ), 2);
        if ($type === 'TRUST FUND') {
            $received = round((float) App\ExecuteScalar(
                "SELECT COALESCE(SUM(c.amount), 0) FROM {$this->tableFt} c JOIN fims.fund_tracking_type ct ON ct.fund_tracking_type_id = c.tracking_type_id
                  WHERE c.parent_id = {$id} AND c.deleted_at IS NULL AND {$this->typeCodeSql('ct')} = 'OR'",
                'DB'
            ), 2);
            $notes[] = 'Actual Funds Received is the Official Receipts recorded under this Trust Fund.';
        } else {
            $received = $nca;
            $notes[] = 'Actual Funds Received is the NCAs issued — FIMS records no separate receipt for an NCA.';
        }

        $obligations = $disbursements = $cba = 0.0;
        if ($type === 'SARO') {
            $obligations = (new SaroTransactionService())->chargedBySaro([$id])[$id] ?? 0.0;
            try {
                $statement = (new StatusOfFundService())->fetchStatement($id);
                foreach ($statement['data']['obligations'] ?? [] as $o) {
                    if (!empty($o['connected'])) {
                        $disbursements += (float) ($o['disbursed'] ?? 0);
                    }
                }
            } catch (\Throwable $e) {
                App\LogError('FundAdjustmentService::fundingStatus (disbursements) '.$e->getMessage());
            }
            $cba = (float) App\ExecuteScalar(
                "SELECT COALESCE(SUM(e.amount), 0) FROM fims.budget_line_item_earmark e
                   JOIN fims.budget_allocation c ON c.allocation_id = e.allocation_id AND c.deleted_at IS NULL
                  WHERE e.status = 'active' AND c.allocation_id IN (
                        SELECT r.parent_id FROM fims.budget_allocation r
                         WHERE r.fund_tracking_id = {$id} AND r.deleted_at IS NULL AND UPPER(r.allocation_type) = 'RFA' AND r.parent_id IS NOT NULL)",
                'DB'
            );
        } else {
            $notes[] = 'No RFA is charged to a '.(self::FUND_TYPES[$type] ?? 'this kind of funding').' in FIMS, so Outstanding CBA Earmarked, Obligations, Outstanding AP and Actual Disbursements show 0.';
        }
        $authority = round((float) $fund['amount'] + $authorityAdj, 2);
        $obligations = round($obligations, 2);
        $disbursements = round($disbursements, 2);

        return [
            'funding_authority' => $authority,
            'nca_issued' => $nca,
            'funds_received' => $received,
            'outstanding_cba' => round($cba, 2),
            'obligations' => $obligations,
            'outstanding_ap' => round(max(0.0, $obligations - $disbursements), 2),
            'disbursements' => $disbursements,
            'funding_balance' => round($authority - $obligations, 2),
            'notes' => $notes,
        ];
    }

    /**
     * GET /fund_adjustment/fund/{id} — everything the form shows once a funding is picked: `fund` (Part 1 details), `status` (Part 2) and `assignments` (the projects that have a fund
     * assignment under it, with program, sub-program and the current assignment — what the From / reduction pickers offer; the To / increase pickers take any project that is not in `elsewhere` —
     * the projects that belong to another funding of the same kind, each with that funding's reference — and 0 when it has no assignment yet).
     */
    public function fundContext(int $id): array
    {
        try {
            $row = $this->fundRow($id);
            if (!$row) {
                return $this->fail("Funding {$id} cannot be amended — it does not exist, is not a SARO / Trust Fund / NDRRMC record, or is a SARO that is not approved yet.", 404);
            }
            $adj = (new SaroTransactionService())->authorityBySaro([$id])[$id] ?? 0.0;
            $map = $this->assignmentMap($row);
            $info = $this->projectInfo(array_keys($map));
            $assignments = [];
            foreach ($map as $code => $a) {
                $assignments[] = ['project_code' => (string) $code] + ($info[$code] ?? ['project_name' => '', 'program_code' => '', 'program_name' => '', 'sub_program_code' => '', 'sub_program_name' => '']) + $a;
            }
            usort($assignments, static fn (array $a, array $b): int => strcmp($a['project_code'], $b['project_code']));
            // the projects that belong to another funding of this kind: the To / increase pickers leave them out (check() refuses them too), unless this funding has them as well
            $elsewhere = [];
            foreach ($this->projectsHeldElsewhere($row) as $code => $h) {
                if (!isset($map[$code])) {
                    $elsewhere[] = ['project_code' => (string) $code] + $h;
                }
            }

            return ['success' => true, 'data' => [
                'fund' => $this->fundPayload($row, $adj),
                'status' => $this->fundingStatus($row, $adj),
                'assignments' => $assignments,
                'elsewhere' => $elsewhere,
            ]];
        } catch (\Throwable $e) {
            return $this->failure($e, 'loaded');
        }
    }

    /**
     * What the Funding Registry's View Details shows of a funding's APPROVED adjustments (read by FundTrackingServices::fetchById): `authority_adjustment` (what approved increases / reductions
     * added to / took off its authority), `funding_authority` (its amount + that), `assignments` — every project the funding has with `base` (what it was given), `adjusted` (approved
     * adjustments), `charged` (used by RFAs) and `current` (what is left) — and `adjustments`: each approved request, oldest decision first, with its lines as they were approved
     * (project, the assignment before, the amount, the change, the revised assignment). Empty when the funding cannot be amended (not an Approved SARO / Trust Fund / NDRRMC record) or table 62 has
     * not been run; a failed lookup never blocks reading the record.
     *
     * @return array<string,mixed>
     */
    public function registryView(int $id): array
    {
        try {
            $row = $this->fundRow($id);
            if (!$row) {
                return [];
            }
            $adj = (new SaroTransactionService())->authorityBySaro([$id])[$id] ?? 0.0;
            $map = $this->assignmentMap($row);
            $info = $this->projectInfo(array_keys($map));
            $assignments = [];
            foreach ($map as $code => $a) {
                $assignments[] = ['project_code' => (string) $code] + ($info[$code] ?? ['project_name' => '', 'program_code' => '', 'program_name' => '', 'sub_program_code' => '', 'sub_program_name' => '']) + $a;
            }
            usort($assignments, static fn (array $a, array $b): int => strcmp($a['project_code'], $b['project_code']));

            $adjustments = [];
            foreach (App\ExecuteRows(
                "SELECT a.id, a.adjustment_no, a.adjustment_date, a.adjustment_type, a.amount, a.reason, a.document_ref_no, a.decided_at, {$this->userNameSql('d')} AS decided_by_name
                   FROM {$this->table} a LEFT JOIN uac.users d ON d.user_id = a.decided_by
                  WHERE a.fund_tracking_id = {$id} AND a.status = 'APPROVED' AND a.deleted_at IS NULL
                  ORDER BY a.decided_at NULLS LAST, a.id",
                'DB'
            ) ?: [] as $r) {
                $adjustments[] = [
                    'id' => (int) $r['id'],
                    'adjustment_no' => (string) $r['adjustment_no'],
                    'adjustment_date' => $r['adjustment_date'],
                    'adjustment_type' => (string) $r['adjustment_type'],
                    'type_label' => self::typeLabel($r['adjustment_type']),
                    'amount' => round((float) $r['amount'], 2),
                    'reason' => trim((string) ($r['reason'] ?? '')),
                    'document_ref_no' => trim((string) ($r['document_ref_no'] ?? '')),
                    'decided_at' => $r['decided_at'],
                    'decided_by_name' => trim((string) ($r['decided_by_name'] ?? '')),
                    'lines' => $this->linesOf((int) $r['id']),
                ];
            }

            return [
                'authority_adjustment' => round($adj, 2),
                'funding_authority' => round((float) $row['amount'] + $adj, 2),
                'assignments' => $assignments,
                'adjustments' => $adjustments,
            ];
        } catch (\Throwable $e) {
            App\LogError('FundAdjustmentService::registryView '.$e->getMessage());

            return [];
        }
    }

    // =========================================================================
    // Reading — list and one request
    // =========================================================================

    private function userNameSql(string $alias): string
    {
        return "TRIM(CONCAT_WS(' ', {$alias}.first_name, NULLIF({$alias}.middle_name, ''), {$alias}.last_name, NULLIF({$alias}.suffix, '')))";
    }

    private function selectSql(): string
    {
        return "SELECT a.id, a.adjustment_no, a.adjustment_date, a.adjustment_type, a.fund_tracking_id, a.fiscal_year, a.amount, a.reason, a.document_ref_no, a.status, a.remarks, a.funding_snapshot,
                       a.user_id, a.submitted_at, a.decided_by, a.decided_at, a.created_at, a.updated_at,
                       ft.reference_id AS fund_reference, ft.description AS fund_description, {$this->typeCodeSql()} AS fund_type_code,
                       {$this->userNameSql('u')} AS filed_by_name, {$this->userNameSql('d')} AS decided_by_name
                  FROM {$this->table} a
                  LEFT JOIN {$this->tableFt} ft ON ft.id = a.fund_tracking_id
                  LEFT JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                  LEFT JOIN uac.users u ON u.user_id = a.user_id
                  LEFT JOIN uac.users d ON d.user_id = a.decided_by";
    }

    /** @return array<string,mixed> a row of selectSql() as the API returns it */
    private function rowPayload(array $r): array
    {
        $status = (string) $r['status'];

        return [
            'id' => (int) $r['id'],
            'adjustment_no' => (string) $r['adjustment_no'],
            'adjustment_date' => $r['adjustment_date'],
            'adjustment_type' => (string) $r['adjustment_type'],
            'type_label' => self::typeLabel($r['adjustment_type']),
            'fund_tracking_id' => (int) $r['fund_tracking_id'],
            'fund_reference' => trim((string) ($r['fund_reference'] ?? '')),
            'fund_description' => trim((string) ($r['fund_description'] ?? '')),
            'fund_type' => (string) ($r['fund_type_code'] ?? ''),
            'fund_type_label' => self::FUND_TYPES[$r['fund_type_code'] ?? ''] ?? (string) ($r['fund_type_code'] ?? ''),
            'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
            'amount' => round((float) $r['amount'], 2),
            'reason' => $r['reason'],
            'document_ref_no' => $r['document_ref_no'],
            'status' => $status,
            'status_label' => self::statusLabel($status),
            'remarks' => $status === self::RETURNED ? $r['remarks'] : null,
            'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
            'filed_by_name' => trim((string) ($r['filed_by_name'] ?? '')),
            'submitted_at' => $r['submitted_at'],
            'decided_by_name' => trim((string) ($r['decided_by_name'] ?? '')),
            'decided_at' => $r['decided_at'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ] + $this->permissions($status);
    }

    /**
     * The requests, newest first. Filters: `fiscal_year`, `status`, `adjustment_type`, `fund_tracking_id`, `search` (the Adjustment Ref. No., the funding's reference ID, the reason or the
     * document reference no.). Paged when $page is given; `summary` counts the matching requests by status (the status filter left out, so the cards do not collapse).
     *
     * @param array<string,mixed> $f
     */
    public function fetchAlls(?int $page = null, int $limit = 10, array $f = []): array
    {
        try {
            $where = ['a.deleted_at IS NULL'];
            if (!empty($f['fiscal_year']) && is_numeric($f['fiscal_year'])) {
                $where[] = 'a.fiscal_year = '.(int) $f['fiscal_year'];
            }
            if (!empty($f['adjustment_type']) && isset(self::TYPE_LABELS[strtoupper((string) $f['adjustment_type'])])) {
                $where[] = 'a.adjustment_type = '.$this->str(strtoupper((string) $f['adjustment_type']));
            }
            if (!empty($f['fund_tracking_id']) && is_numeric($f['fund_tracking_id'])) {
                $where[] = 'a.fund_tracking_id = '.(int) $f['fund_tracking_id'];
            }
            $search = trim((string) ($f['search'] ?? ''));
            if ($search !== '') {
                $like = $this->str('%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%');
                $where[] = "(a.adjustment_no ILIKE {$like} OR ft.reference_id ILIKE {$like} OR a.reason ILIKE {$like} OR a.document_ref_no ILIKE {$like})";
            }
            $baseWhere = implode(' AND ', $where);
            $status = strtoupper(trim((string) ($f['status'] ?? '')));
            if (in_array($status, [self::DRAFT, self::FOR_APPROVAL, self::APPROVED, self::RETURNED], true)) {
                $where[] = 'a.status = '.$this->str($status);
            }
            $whereSql = implode(' AND ', $where);

            $join = "FROM {$this->table} a LEFT JOIN {$this->tableFt} ft ON ft.id = a.fund_tracking_id";
            $summary = ['total' => 0, 'draft' => 0, 'for_approval' => 0, 'approved' => 0, 'returned' => 0];
            foreach (App\ExecuteRows("SELECT a.status, COUNT(*) AS n {$join} WHERE {$baseWhere} GROUP BY a.status", 'DB') ?: [] as $r) {
                $summary[strtolower((string) $r['status'])] = (int) $r['n'];
                $summary['total'] += (int) $r['n'];
            }

            if ($page === null) {
                $rows = App\ExecuteRows($this->selectSql()." WHERE {$whereSql} ORDER BY a.id DESC", 'DB') ?: [];

                return ['success' => true, 'data' => array_map(fn (array $r): array => $this->rowPayload($r), $rows), 'summary' => $summary];
            }
            $page = max(1, $page);
            $limit = max(1, min(200, $limit));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) {$join} WHERE {$whereSql}", 'DB');
            $rows = App\ExecuteRows($this->selectSql()." WHERE {$whereSql} ORDER BY a.id DESC LIMIT {$limit} OFFSET ".(($page - 1) * $limit), 'DB') ?: [];

            return [
                'success' => true,
                'data' => array_map(fn (array $r): array => $this->rowPayload($r), $rows),
                'summary' => $summary,
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => (int) ceil($total / $limit)],
            ];
        } catch (\Throwable $e) {
            return $this->failure($e, 'loaded');
        }
    }

    /** The lines of a request with the names of their projects. */
    private function linesOf(int $id): array
    {
        $rows = App\ExecuteRows(
            "SELECT id, line_role, project_code, sub_program, current_assignment, amount, delta, revised_assignment, sort_order
               FROM {$this->tableLine} WHERE fund_adjustment_id = {$id} ORDER BY sort_order, id",
            'DB'
        ) ?: [];
        $info = $this->projectInfo(array_column($rows, 'project_code'));

        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'line_role' => (string) $r['line_role'],
            'project_code' => (string) $r['project_code'],
            'current_assignment' => (float) $r['current_assignment'],
            'amount' => (float) $r['amount'],
            'delta' => (float) $r['delta'],
            'revised_assignment' => (float) $r['revised_assignment'],
        ] + ($info[$r['project_code']] ?? ['project_name' => '', 'program_code' => '', 'program_name' => '', 'sub_program_code' => (string) ($r['sub_program'] ?? ''), 'sub_program_name' => '']), $rows);
    }

    /** The supporting documents of a request, each with a view_url (a signed link for an uploaded file, the pasted link for a link). */
    private function documentsOf(int $id): array
    {
        $docs = App\ExecuteRows("SELECT attachment_id, document_name, storage_key, external_link, uploaded_at FROM {$this->tableAttach} WHERE fund_adjustment_id = {$id} ORDER BY attachment_id", 'DB') ?: [];
        foreach ($docs as &$d) {
            try {
                $d['view_url'] = !empty($d['storage_key']) ? \GetSignedUrl($d['storage_key']) : $d['external_link'];
            } catch (\Throwable $e) {
                $d['view_url'] = null;   // storage not reachable: the document is still listed
            }
            $d['attachment_id'] = (int) $d['attachment_id'];
        }
        unset($d);

        return $docs;
    }

    /** The status trail of a request, oldest first. */
    private function historyOf(int $id): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT l.status, l.remarks, l.changed_by, l.changed_at, {$this->userNameSql('u')} AS changed_by_name
                   FROM fims.status_change_log l LEFT JOIN uac.users u ON u.user_id = l.changed_by
                  WHERE l.status_for = ".$this->str(self::STATUS_FOR).' AND l.record_id = '.$this->str((string) $id).'
                  ORDER BY l.changed_at, l.status_change_log_id',
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            App\LogError('FundAdjustmentService::historyOf '.$e->getMessage());

            return [];
        }

        return array_map(static fn (array $r): array => [
            'status' => strtoupper((string) $r['status']),
            'label' => self::statusLabel((string) $r['status']),
            'remarks' => $r['remarks'] !== null && trim((string) $r['remarks']) !== '' ? (string) $r['remarks'] : null,
            'changed_by_name' => trim((string) ($r['changed_by_name'] ?? '')),
            'changed_at' => $r['changed_at'],
        ], $rows);
    }

    /**
     * One request, whole: the row, its funding (`fund`), its lines, its documents, the status trail and — Part 2 — `funding_status`: live while the request is open, the snapshot taken
     * at approval once it is APPROVED (`funding_status_live` is the same figures as they stand now). A DRAFT / RETURNED request's lines also come back with the CURRENT assignments
     * (`current_assignment` re-read), so the form never shows a stale one.
     */
    public function fetchById(int|string $id): array
    {
        try {
            $id = (int) $id;
            $row = App\ExecuteRow($this->selectSql()." WHERE a.id = {$id} AND a.deleted_at IS NULL", 'DB');
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            $data = $this->rowPayload($row);
            $data['lines'] = $this->linesOf($id);
            $data['documents'] = $this->documentsOf($id);
            $data['history'] = $this->historyOf($id);

            $fund = App\ExecuteRow(
                "SELECT ft.id, ft.reference_id, ft.description, ft.fiscal_year, ft.date, COALESCE(ft.amount, 0) AS amount, ft.agency_name, ft.project_code, ft.status_id,
                        {$this->typeCodeSql()} AS type_code
                   FROM {$this->tableFt} ft JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                  WHERE ft.id = ".(int) $row['fund_tracking_id'],
                'DB'
            );
            $data['fund'] = null;
            $data['funding_status'] = null;
            if ($fund) {
                $adj = (new SaroTransactionService())->authorityBySaro([(int) $fund['id']])[(int) $fund['id']] ?? 0.0;
                $data['fund'] = $this->fundPayload($fund, $adj);
                $live = $this->fundingStatus($fund, $adj);
                $data['funding_status_live'] = $live;
                $snap = $row['status'] === self::APPROVED && $row['funding_snapshot'] !== null ? json_decode((string) $row['funding_snapshot'], true) : null;
                if (is_array($snap)) {
                    foreach ($snap as $k => $v) {
                        if (is_int($v)) {
                            $snap[$k] = (float) $v;   // jsonb hands a whole figure back without its decimals
                        }
                    }
                }
                $data['funding_status'] = is_array($snap) ? $snap + ['as_of' => 'approval'] : $live + ['as_of' => 'now'];
                if (in_array($row['status'], [self::DRAFT, self::RETURNED, self::FOR_APPROVAL], true)) {
                    $map = $this->assignmentMap($fund, $id);
                    foreach ($data['lines'] as &$l) {
                        $l['current_assignment'] = $map[$l['project_code']]['current'] ?? 0.0;
                        $l['revised_assignment'] = round($l['current_assignment'] + $l['delta'], 2);
                    }
                    unset($l);
                }
            }

            return ['success' => true, 'data' => $data];
        } catch (\Throwable $e) {
            return $this->failure($e, 'loaded');
        }
    }

    // =========================================================================
    // Validate — what a request is saved with
    // =========================================================================

    /**
     * Reads the body: { fund_tracking_id, adjustment_type, adjustment_date, reason, document_ref_no, lines: [{ line_role, project_code, amount }], supporting_documents }.
     * Shape only — the funding, the projects and the amounts against the assignments are checked by check().
     *
     * @return array{0: ?array<string,mixed>, 1: ?string} [payload, error]
     */
    private function payload(array $body): array
    {
        $fund = $body['fund_tracking_id'] ?? null;
        if ($fund === null || $fund === '' || !ctype_digit(trim((string) $fund)) || (int) $fund <= 0) {
            return [null, 'Select the funding to amend (a SARO, Trust Fund or NDRRMC record).'];
        }
        $type = strtoupper(trim((string) ($body['adjustment_type'] ?? '')));
        if (!isset(self::TYPE_LABELS[$type])) {
            return [null, 'Choose the adjustment type: Fund Realignment, Increase in Funding Authority or Reduction in Funding Authority.'];
        }
        $date = trim((string) ($body['adjustment_date'] ?? ''));
        if ($date === '') {
            $date = date('Y-m-d');
        }
        $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? strtotime($date.' 00:00:00 UTC') : false;
        if ($ts === false || gmdate('Y-m-d', $ts) !== $date) {
            return [null, 'The adjustment date is not a valid date (use YYYY-MM-DD).'];
        }
        $reason = trim((string) ($body['reason'] ?? ''));
        $ref = trim((string) ($body['document_ref_no'] ?? ''));
        if (mb_strlen($ref) > 100) {
            return [null, 'The document reference no. can be at most 100 characters.'];
        }

        $lines = [];
        $rawLines = $body['lines'] ?? [];
        if (!is_array($rawLines)) {
            return [null, 'lines must be a list of { line_role, project_code, amount }.'];
        }
        $want = $type === self::REALIGNMENT ? ['FROM', 'TO'] : ['TARGET'];
        foreach (array_values($rawLines) as $i => $l) {
            $l = is_array($l) ? $l : [];
            $role = strtoupper(trim((string) ($l['line_role'] ?? '')));
            $code = trim((string) ($l['project_code'] ?? ''));
            $rawAmt = $l['amount'] ?? null;
            if ($role === '' && $code === '' && ($rawAmt === null || $rawAmt === '')) {
                continue;   // a blank card is simply dropped
            }
            if (!in_array($role, $want, true)) {
                return [null, 'A '.self::typeLabel($type).' has '.($type === self::REALIGNMENT ? 'a From and a To project' : 'one project').' — "'.$role.'" is not one of them.'];
            }
            if (isset($lines[$role])) {
                return [null, 'The '.ucfirst(strtolower($role)).' project is given more than once.'];
            }
            $amount = null;
            if ($rawAmt !== null && $rawAmt !== '') {
                $amount = self::toAmount($rawAmt);
                if ($amount === null) {
                    return [null, 'The amount of the '.strtolower($role).' project is not a number.'];
                }
                if ($amount < 0 || $amount > self::MAX_AMOUNT) {
                    return [null, 'The amount of the '.strtolower($role).' project must be zero or more (and no more than '.self::money(self::MAX_AMOUNT).').'];
                }
            }
            $lines[$role] = ['line_role' => $role, 'project_code' => $code, 'amount' => $amount];
        }
        if ($type === self::REALIGNMENT && isset($lines['FROM'])) {
            // the To project receives exactly what the From project gives
            $lines['TO'] ??= ['line_role' => 'TO', 'project_code' => '', 'amount' => null];
            $lines['TO']['amount'] = $lines['FROM']['amount'];
        }
        // From first, then To; a lone TARGET
        uksort($lines, static fn (string $a, string $b): int => array_search($a, ['FROM', 'TO', 'TARGET'], true) <=> array_search($b, ['FROM', 'TO', 'TARGET'], true));

        $docs = $this->documentsPayload($body['supporting_documents'] ?? null);
        if (isset($docs['error'])) {
            return [null, $docs['error']];
        }

        return [[
            'fund_tracking_id' => (int) $fund, 'adjustment_type' => $type, 'adjustment_date' => $date, 'reason' => $reason, 'document_ref_no' => $ref,
            'lines' => array_values($lines), 'docs' => $docs['docs'],
        ], null];
    }

    /**
     * The supporting documents from the body: { attachment_id } for one already saved (kept), or { document_name, link } / { document_name, file_index } for a new one (file_index = the doc_file_N
     * of the multipart upload). An empty row (no file, no link) is ignored.
     *
     * @return array{error?:string, docs?:list<array<string,mixed>>}
     */
    private function documentsPayload(mixed $raw): array
    {
        if ($raw === null || $raw === '') {
            return ['docs' => []];
        }
        if (!is_array($raw)) {
            return ['error' => 'supporting_documents must be a list.'];
        }
        $docs = [];
        foreach (array_values($raw) as $i => $d) {
            $n = $i + 1;
            $d = is_array($d) ? $d : [];
            if (!empty($d['attachment_id'])) {
                if (!ctype_digit(trim((string) $d['attachment_id'])) || (int) $d['attachment_id'] <= 0) {
                    return ['error' => "Document {$n}: attachment_id is not valid."];
                }
                $docs[] = ['attachment_id' => (int) $d['attachment_id']];
                continue;
            }
            $name = trim((string) ($d['document_name'] ?? ''));
            $link = trim((string) ($d['link'] ?? ''));
            $file = isset($d['file_index']) && $d['file_index'] !== '' ? (int) $d['file_index'] : null;
            if ($file === null && $link === '') {
                continue;
            }
            if (mb_strlen($name) > 255) {
                return ['error' => "Document {$n}: the name can be at most 255 characters."];
            }
            if ($link !== '' && (mb_strlen($link) > 1000 || !preg_match('#^https?://\S+$#i', $link))) {
                return ['error' => "Document {$n}: the link must start with http:// or https:// (at most 1000 characters)."];
            }
            $docs[] = ['document_name' => $name, 'link' => $file === null ? $link : '', 'file_index' => $file];
        }

        return ['docs' => $docs];
    }

    /**
     * Checks a payload against the data as it is NOW and works out its lines. A draft ($strict false) only has to make sense — a real funding, real projects, each project once; submitting
     * or approving ($strict true) also needs the reason, every project and amount, and the amounts to fit what each project (and the funding) actually has.
     *
     * @param array<string,mixed> $d
     *
     * @return array{0: ?array{fund:array<string,mixed>,authority_adj:float,lines:list<array<string,mixed>>,amount:float}, 1: ?string}
     */
    private function check(array $d, ?int $exceptId, bool $strict): array
    {
        $fund = $this->fundRow($d['fund_tracking_id']);
        if (!$fund) {
            return [null, "The funding cannot be amended — it does not exist, is not a SARO / Trust Fund / NDRRMC record, or is a SARO that is not approved yet."];
        }
        $type = $d['adjustment_type'];
        $adj = (new SaroTransactionService())->authorityBySaro([(int) $fund['id']])[(int) $fund['id']] ?? 0.0;
        $map = $this->assignmentMap($fund, $exceptId);

        $codes = array_values(array_filter(array_column($d['lines'], 'project_code'), static fn (string $c): bool => $c !== ''));
        if (count($codes) !== count(array_unique($codes))) {
            return [null, $type === self::REALIGNMENT ? 'The From and To projects must be two different projects.' : 'The project is given more than once.'];
        }
        $info = $this->projectInfo($codes);
        foreach ($codes as $c) {
            if (!isset($info[$c])) {
                return [null, "Project '{$c}' does not exist."];
            }
        }
        // A project is funded by one SARO (Trust Fund, NDRRMC record) only: the project that receives funds — a realignment's TO, an increase's TARGET — must not belong to another funding of this
        // kind. A project this funding already has (its Part 2, or an earlier approved adjustment) is fine. Held to this for a draft too: it would be refused on submit anyway.
        $receiving = [];
        foreach ($d['lines'] as $l) {
            if ($l['project_code'] !== '' && ($l['line_role'] === 'TO' || ($l['line_role'] === 'TARGET' && $type === self::INCREASE)) && !isset($map[$l['project_code']])) {
                $receiving[] = $l['project_code'];
            }
        }
        if ($receiving) {
            $held = $this->projectsHeldElsewhere($fund);
            foreach ($receiving as $c) {
                if (isset($held[$c])) {
                    $who = ($info[$c]['project_name'] ?? '') !== '' ? "{$c} — {$info[$c]['project_name']}" : $c;
                    $by = $held[$c]['reference_id'] !== '' ? $held[$c]['reference_id'] : '#'.$held[$c]['fund_id'];

                    return [null, "Project {$who} already belongs to {$held[$c]['type_label']} {$by}, so it cannot be given funds from this one — a project is funded by one {$held[$c]['type_label']} only. Choose a project of this funding, or one that no {$held[$c]['type_label']} has yet."];
                }
            }
        }

        if ($strict) {
            if ($d['reason'] === '') {
                return [null, 'Enter the reason / justification for the adjustment.'];
            }
            $roles = array_column($d['lines'], null, 'line_role');
            foreach ($type === self::REALIGNMENT ? ['FROM', 'TO'] : ['TARGET'] as $role) {
                $name = $role === 'TARGET' ? 'project' : ($role === 'FROM' ? 'From project' : 'To project');
                if (empty($roles[$role]['project_code'])) {
                    return [null, 'Select the '.$name.'.'];
                }
            }
            $first = $roles['FROM'] ?? $roles['TARGET'];
            if ($first['amount'] === null || $first['amount'] <= 0) {
                return [null, 'Enter the amount '.($type === self::REALIGNMENT ? 'to be realigned' : ($type === self::INCREASE ? 'to be added' : 'to be taken off')).' — more than zero.'];
            }
        }

        $lines = [];
        $amount = 0.0;
        foreach ($d['lines'] as $i => $l) {
            $code = $l['project_code'];
            $amt = (float) ($l['amount'] ?? 0);
            $cur = $code !== '' ? ($map[$code]['current'] ?? 0.0) : 0.0;
            $delta = match ($l['line_role']) {
                'FROM' => -$amt,
                'TO' => $amt,
                default => $type === self::REDUCTION ? -$amt : $amt,
            };
            $lines[] = [
                'line_role' => $l['line_role'], 'project_code' => $code, 'sub_program' => $code !== '' ? ($info[$code]['sub_program_code'] ?? '') : '',
                'current_assignment' => round($cur, 2), 'amount' => round($amt, 2), 'delta' => round($delta, 2), 'revised_assignment' => round($cur + $delta, 2), 'sort_order' => $i,
            ];
            if ($l['line_role'] !== 'TO') {
                $amount = round($amt, 2);
            }
            if ($strict && $code !== '' && ($l['line_role'] === 'FROM' || ($l['line_role'] === 'TARGET' && $type === self::REDUCTION)) && $amt > round($cur, 2) + 0.004) {
                $who = ($info[$code]['project_name'] ?? '') !== '' ? "{$code} — {$info[$code]['project_name']}" : $code;

                $used = (float) ($map[$code]['charged'] ?? 0);

                return [null, ($type === self::REALIGNMENT ? 'Cannot realign ' : 'Cannot take off ').self::money($amt)." from {$who}: its current fund assignment under this funding is only ".self::money($cur)
                    .($used > 0 ? ' (RFAs have already used '.self::money($used).' of what it was given)' : '').'.'];
            }
        }
        if ($strict && $type === self::REDUCTION) {
            $status = $this->fundingStatus($fund, $adj);
            if ($amount > $status['funding_balance'] + 0.004) {
                return [null, 'Cannot reduce the funding authority by '.self::money($amount).': its balance is only '.self::money($status['funding_balance']).' ('.self::money($status['funding_authority']).' authority less '.self::money($status['obligations']).' already obligated). A reduction cannot take the authority below what is obligated.'];
            }
        }

        return [['fund' => $fund, 'authority_adj' => $adj, 'lines' => $lines, 'amount' => $amount], null];
    }

    // =========================================================================
    // Create / update / delete
    // =========================================================================

    /** @return string e.g. "ADJ-2026-0007": the year of the adjustment date + the next running number of that year. Call it inside the transaction that inserts the row. */
    private function nextNumber(string $date): string
    {
        $year = (int) substr($date, 0, 4);
        App\ExecuteScalar('SELECT pg_advisory_xact_lock(7731202)', 'DB');   // two requests filed at once do not get the same number
        $next = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(substring(adjustment_no from '[0-9]+\$') AS INTEGER)), 0) + 1 FROM {$this->table} WHERE adjustment_no LIKE ".$this->str("ADJ-{$year}-%"),
            'DB'
        );

        return sprintf('ADJ-%d-%04d', $year, $next);
    }

    /** Writes the lines of a request (replacing what it had). Inside the caller's transaction. */
    private function writeLines(int $id, array $lines): void
    {
        App\Execute("DELETE FROM {$this->tableLine} WHERE fund_adjustment_id = {$id}", 'DB');
        foreach ($lines as $l) {
            if ($l['project_code'] === '') {
                continue;   // a draft may hold the amount before the project is chosen — it is kept on the header only
            }
            App\Execute(
                "INSERT INTO {$this->tableLine} (fund_adjustment_id, line_role, project_code, sub_program, current_assignment, amount, delta, revised_assignment, sort_order)
                 VALUES ({$id}, ".$this->str($l['line_role']).', '.$this->str($l['project_code']).', '.($l['sub_program'] !== '' ? $this->str($l['sub_program']) : 'NULL').', '
                    .$this->num($l['current_assignment']).', '.$this->num($l['amount']).', '.$this->num($l['delta']).', '.$this->num($l['revised_assignment']).', '.(int) $l['sort_order'].')',
                'DB'
            );
        }
    }

    /**
     * Stores the new documents' files (before the transaction) and returns [docs with a storage_key, the keys uploaded] — the keys are deleted again when the save fails.
     *
     * @return array{0: list<array<string,mixed>>, 1: list<string>}
     */
    private function uploadDocs(array $docs, array $uploadedFiles, string $keyPrefix): array
    {
        $uploaded = [];
        foreach ($docs as $di => &$doc) {
            if (!array_key_exists('file_index', $doc) || $doc['file_index'] === null) {
                continue;
            }
            $file = $uploadedFiles['doc_file_'.$doc['file_index']] ?? null;
            if (!$file || $file->getError() !== UPLOAD_ERR_OK) {
                throw new \InvalidArgumentException('Document '.($di + 1).': the file did not arrive (it may be over the server\'s upload limit). Choose it again.');
            }
            $doc['storage_key'] = GlobalService::uploadFileToStorage($file, $keyPrefix, self::ATTACHMENT_ALLOWED_EXT, self::ATTACHMENT_MAX_BYTES);
            $uploaded[] = $doc['storage_key'];
            if ($doc['document_name'] === '') {
                $doc['document_name'] = pathinfo((string) $file->getClientFilename(), PATHINFO_FILENAME);
            }
            unset($doc['file_index']);
        }
        unset($doc);

        return [$docs, $uploaded];
    }

    /** Removes objects from storage — best effort: the database is the record, a stray object is not worth failing a request over. */
    private function deleteStoredObjects(array $keys): void
    {
        global $s3client;
        foreach ($keys as $key) {
            try {
                $s3client->deleteObject(['Bucket' => \env('DO_SPACES_BUCKET', ''), 'Key' => $key]);
            } catch (\Throwable $e) {
                App\LogError('FundAdjustmentService: could not remove stored object '.$key.' — '.$e->getMessage());
            }
        }
    }

    /**
     * Writes a request's documents: { attachment_id } ones stay, any other the request had is removed, and the new ones are inserted. Inside the caller's transaction. Returns the storage keys
     * of the removed documents — the caller deletes those objects once the save has committed.
     *
     * @return list<string>
     */
    private function writeDocs(int $id, array $docs, ?int $userId): array
    {
        $keep = array_values(array_filter(array_map(static fn (array $d): int => (int) ($d['attachment_id'] ?? 0), $docs)));
        $stale = App\ExecuteRows(
            "SELECT attachment_id, storage_key FROM {$this->tableAttach} WHERE fund_adjustment_id = {$id}".($keep ? ' AND attachment_id NOT IN ('.implode(',', $keep).')' : ''),
            'DB'
        ) ?: [];
        if ($keep) {
            $have = array_map('intval', array_column(App\ExecuteRows("SELECT attachment_id FROM {$this->tableAttach} WHERE fund_adjustment_id = {$id}", 'DB') ?: [], 'attachment_id'));
            foreach ($keep as $k) {
                if (!in_array($k, $have, true)) {
                    throw new \InvalidArgumentException("Document {$k} does not belong to this request.");
                }
            }
        }
        if ($stale) {
            App\Execute("DELETE FROM {$this->tableAttach} WHERE attachment_id IN (".implode(',', array_map(static fn (array $r): int => (int) $r['attachment_id'], $stale)).')', 'DB');
        }
        foreach ($docs as $doc) {
            if (!empty($doc['attachment_id'])) {
                continue;
            }
            $name = trim((string) ($doc['document_name'] ?? ''));
            $link = trim((string) ($doc['link'] ?? ''));
            $key = trim((string) ($doc['storage_key'] ?? ''));
            if ($name === '') {
                $name = $link !== '' ? (parse_url($link, PHP_URL_HOST) ?: 'Link') : 'Document';
            }
            App\Execute(
                "INSERT INTO {$this->tableAttach} (fund_adjustment_id, document_name, storage_key, external_link, uploaded_by)
                 VALUES ({$id}, ".$this->str(mb_substr($name, 0, 255)).', '.($key !== '' ? $this->str($key) : 'NULL').', '.($key === '' && $link !== '' ? $this->str($link) : 'NULL').', '
                    .($userId !== null && $userId > 0 ? $userId : 'NULL').')',
                'DB'
            );
        }

        return array_values(array_filter(array_map(static fn (array $r): string => (string) ($r['storage_key'] ?? ''), $stale)));
    }

    private function logStatus(int $id, string $status, ?string $remarks = null): void
    {
        GlobalService::logStatusChange(self::STATUS_FOR, $id, $status, $this->viewer(), $remarks);
    }

    /**
     * POST /fund_adjustment/add — files a request. `save_as`: 'draft' (default) or 'submit' (checked as strictly as Submit for Approval, and goes straight to For Approval).
     * New supporting-document files make the request multipart (see the route).
     */
    public function create(array $body, array $uploadedFiles = []): array
    {
        $uploaded = [];
        $started = false;
        try {
            $userId = $this->viewer();
            $saveAs = strtolower(trim((string) ($body['save_as'] ?? 'draft')));
            if (!in_array($saveAs, ['draft', 'submit'], true)) {
                return $this->fail("save_as must be 'draft' or 'submit'.", 422);
            }
            [$d, $error] = $this->payload($body);
            if ($error !== null) {
                return $this->fail($error, 422);
            }
            $submit = $saveAs === 'submit';
            [$ctx, $error] = $this->check($d, null, $submit);
            if ($error !== null) {
                return $this->fail($error, 422);
            }
            [$docs, $uploaded] = $this->uploadDocs($d['docs'], $uploadedFiles, self::ATTACHMENT_KEY_PREFIX.'new');

            App\Execute('BEGIN', 'DB');
            $started = true;
            $no = $this->nextNumber($d['adjustment_date']);
            $row = App\ExecuteRow(
                "INSERT INTO {$this->table} (adjustment_no, adjustment_date, adjustment_type, fund_tracking_id, fiscal_year, amount, reason, document_ref_no, status, user_id, submitted_at)
                 VALUES (".$this->str($no).', '.$this->str($d['adjustment_date']).', '.$this->str($d['adjustment_type']).', '.(int) $d['fund_tracking_id'].', '
                    .($ctx['fund']['fiscal_year'] !== null ? (int) $ctx['fund']['fiscal_year'] : 'NULL').', '.$this->num($ctx['amount']).', '
                    .($d['reason'] !== '' ? $this->str($d['reason']) : 'NULL').', '.($d['document_ref_no'] !== '' ? $this->str($d['document_ref_no']) : 'NULL').', '
                    .$this->str($submit ? self::FOR_APPROVAL : self::DRAFT).', '.($userId !== 0 ? $userId : 'NULL').', '.($submit ? 'CURRENT_TIMESTAMP' : 'NULL').') RETURNING id',
                'DB'
            );
            $id = (int) ($row['id'] ?? 0);
            $this->writeLines($id, $ctx['lines']);
            $this->writeDocs($id, $docs, $userId);
            App\Execute('COMMIT', 'DB');
            $started = false;

            $this->logStatus($id, self::DRAFT);
            if ($submit) {
                $this->logStatus($id, self::FOR_APPROVAL);
            }

            return ['success' => true, 'message' => $submit ? "Fund adjustment {$no} submitted for approval." : "Fund adjustment {$no} saved as a draft.", 'id' => $id, 'adjustment_no' => $no, 'status' => $submit ? self::FOR_APPROVAL : self::DRAFT, 'httpCode' => 201];
        } catch (\Throwable $e) {
            $this->rollbackQuietly($started);
            $this->deleteStoredObjects($uploaded);

            return $this->failure($e, 'saved');
        }
    }

    /** @return array<string,mixed>|null the raw row of a live request, optionally locked */
    private function rawRow(int $id, bool $lock = false): ?array
    {
        $row = App\ExecuteRow("SELECT * FROM {$this->table} WHERE id = {$id} AND deleted_at IS NULL".($lock ? ' FOR UPDATE' : ''), 'DB');

        return $row ?: null;
    }

    /**
     * PUT|POST /fund_adjustment/update/{id} — edits a DRAFT / RETURNED request (the whole request is sent again; a Returned one stays Returned until it is submitted). `save_as` => 'submit' saves and
     * submits it in one go, strictly checked.
     */
    public function update(int|string $id, array $body, array $uploadedFiles = []): array
    {
        $uploaded = [];
        $started = false;
        try {
            $id = (int) $id;
            $row = $this->rawRow($id);
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            if (!in_array($row['status'], [self::DRAFT, self::RETURNED], true)) {
                return $this->fail($row['status'] === self::APPROVED ? 'This fund adjustment is approved and can no longer be edited.' : 'This fund adjustment has been submitted for approval and can no longer be edited.', 409);
            }
            $saveAs = strtolower(trim((string) ($body['save_as'] ?? 'draft')));
            if (!in_array($saveAs, ['draft', 'submit'], true)) {
                return $this->fail("save_as must be 'draft' or 'submit'.", 422);
            }
            [$d, $error] = $this->payload($body);
            if ($error !== null) {
                return $this->fail($error, 422);
            }
            $submit = $saveAs === 'submit';
            [$ctx, $error] = $this->check($d, $id, $submit);
            if ($error !== null) {
                return $this->fail($error, 422);
            }
            [$docs, $uploaded] = $this->uploadDocs($d['docs'], $uploadedFiles, self::ATTACHMENT_KEY_PREFIX.$id);

            App\Execute('BEGIN', 'DB');
            $started = true;
            $locked = $this->rawRow($id, true);
            if (!$locked || $locked['status'] !== $row['status']) {
                $this->rollbackQuietly(true);
                $started = false;
                $this->deleteStoredObjects($uploaded);

                return $this->fail('This fund adjustment was changed by someone else a moment ago — reload it and try again.', 409);
            }
            App\Execute(
                "UPDATE {$this->table} SET adjustment_date = ".$this->str($d['adjustment_date']).', adjustment_type = '.$this->str($d['adjustment_type']).', fund_tracking_id = '.(int) $d['fund_tracking_id'].', fiscal_year = '
                    .($ctx['fund']['fiscal_year'] !== null ? (int) $ctx['fund']['fiscal_year'] : 'NULL').', amount = '.$this->num($ctx['amount']).', reason = '.($d['reason'] !== '' ? $this->str($d['reason']) : 'NULL')
                    .', document_ref_no = '.($d['document_ref_no'] !== '' ? $this->str($d['document_ref_no']) : 'NULL').', updated_at = CURRENT_TIMESTAMP'
                    .($submit ? ", status = 'FOR_APPROVAL', submitted_at = CURRENT_TIMESTAMP, remarks = NULL" : '')." WHERE id = {$id}",
                'DB'
            );
            $this->writeLines($id, $ctx['lines']);
            $removed = $this->writeDocs($id, $docs, $this->viewer());
            App\Execute('COMMIT', 'DB');
            $started = false;
            $this->deleteStoredObjects($removed);
            if ($submit) {
                $this->logStatus($id, self::FOR_APPROVAL);
            }
            $no = (string) $row['adjustment_no'];

            return ['success' => true, 'message' => $submit ? "Fund adjustment {$no} submitted for approval." : "Fund adjustment {$no} saved.", 'id' => $id, 'adjustment_no' => $no, 'status' => $submit ? self::FOR_APPROVAL : (string) $row['status']];
        } catch (\Throwable $e) {
            $this->rollbackQuietly($started);
            $this->deleteStoredObjects($uploaded);

            return $this->failure($e, 'saved');
        }
    }

    /** DELETE /fund_adjustment/delete/{id} — soft delete of a DRAFT / RETURNED request. */
    public function delete(int|string $id): array
    {
        try {
            $id = (int) $id;
            $row = $this->rawRow($id);
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            if (!in_array($row['status'], [self::DRAFT, self::RETURNED], true)) {
                return $this->fail('Only a draft or returned fund adjustment can be deleted.', 409);
            }
            $hit = App\ExecuteRow("UPDATE {$this->table} SET deleted_at = CURRENT_TIMESTAMP WHERE id = {$id} AND deleted_at IS NULL AND status = ".$this->str($row['status']).' RETURNING id', 'DB');
            if (!$hit) {
                return $this->fail('This fund adjustment was changed by someone else a moment ago — reload it and try again.', 409);
            }

            return ['success' => true, 'message' => 'Fund adjustment '.$row['adjustment_no'].' deleted.'];
        } catch (\Throwable $e) {
            return $this->failure($e, 'deleted');
        }
    }

    /** DELETE /fund_adjustment/attachment/delete/{id} — removes one saved supporting document (and its stored file), only while the request is a Draft / Returned. */
    public function deleteAttachment(int $attachmentId): array
    {
        try {
            $doc = App\ExecuteRow(
                "SELECT t.attachment_id, t.storage_key, a.status FROM {$this->tableAttach} t JOIN {$this->table} a ON a.id = t.fund_adjustment_id AND a.deleted_at IS NULL WHERE t.attachment_id = {$attachmentId}",
                'DB'
            );
            if (!$doc) {
                return $this->fail('Document not found.', 404);
            }
            if (!in_array($doc['status'], [self::DRAFT, self::RETURNED], true)) {
                return $this->fail('Documents can only be removed while the fund adjustment is a draft or returned.', 409);
            }
            App\Execute("DELETE FROM {$this->tableAttach} WHERE attachment_id = {$attachmentId}", 'DB');
            $this->deleteStoredObjects(array_filter([(string) ($doc['storage_key'] ?? '')]));

            return ['success' => true, 'message' => 'Document removed.'];
        } catch (\Throwable $e) {
            return $this->failure($e, 'saved');
        }
    }

    // =========================================================================
    // Submit / approve / return
    // =========================================================================

    /** POST /fund_adjustment/submit/{id} — Draft / Returned -> For Approval, checked as strictly as Submit for Approval on the form. */
    public function submit(int|string $id): array
    {
        $started = false;
        try {
            $id = (int) $id;
            $row = $this->rawRow($id);
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            if (!in_array($row['status'], [self::DRAFT, self::RETURNED], true)) {
                return $this->fail($row['status'] === self::APPROVED ? 'This fund adjustment is already approved.' : 'This fund adjustment has already been submitted for approval.', 409);
            }
            $d = ['fund_tracking_id' => (int) $row['fund_tracking_id'], 'adjustment_type' => (string) $row['adjustment_type'], 'adjustment_date' => (string) $row['adjustment_date'],
                'reason' => trim((string) ($row['reason'] ?? '')), 'document_ref_no' => trim((string) ($row['document_ref_no'] ?? '')),
                'lines' => array_map(static fn (array $l): array => ['line_role' => $l['line_role'], 'project_code' => $l['project_code'], 'amount' => $l['amount']], $this->linesOf($id))];
            if ($d['adjustment_type'] === self::REALIGNMENT && !array_filter($d['lines'], static fn (array $l): bool => $l['line_role'] === 'FROM')) {
                $d['lines'] = [];   // nothing was picked yet: the strict check names the first thing missing
            }
            [$ctx, $error] = $this->check($d, $id, true);
            if ($error !== null) {
                return $this->fail($error, 422);
            }
            App\Execute('BEGIN', 'DB');
            $started = true;
            $hit = App\ExecuteRow(
                "UPDATE {$this->table} SET status = 'FOR_APPROVAL', submitted_at = CURRENT_TIMESTAMP, remarks = NULL, amount = ".$this->num($ctx['amount']).", updated_at = CURRENT_TIMESTAMP
                  WHERE id = {$id} AND deleted_at IS NULL AND status = ".$this->str($row['status']).' RETURNING id',
                'DB'
            );
            if (!$hit) {
                $this->rollbackQuietly(true);
                $started = false;

                return $this->fail('This fund adjustment was changed by someone else a moment ago — reload it and try again.', 409);
            }
            $this->writeLines($id, $ctx['lines']);
            App\Execute('COMMIT', 'DB');
            $started = false;
            $this->logStatus($id, self::FOR_APPROVAL);

            return ['success' => true, 'message' => 'Fund adjustment '.$row['adjustment_no'].' submitted for approval.', 'id' => $id, 'status' => self::FOR_APPROVAL];
        } catch (\Throwable $e) {
            $this->rollbackQuietly($started);

            return $this->failure($e, 'submitted');
        }
    }

    /**
     * POST /fund_adjustment/approve/{id} — For Approval -> Approved, FMD / superadmin only. In ONE transaction, against the data as it is now (the funding's row is locked, so two approvals of
     * the same funding are decided one after the other): the request is checked strictly again, its lines get the assignments they were really approved against, an INCREASE / REDUCTION appends
     * the AUTHORITY row to the SARO ledger, and the Current Funding Status is frozen on the request. Nothing of the COB is read or written.
     */
    public function approve(int|string $id): array
    {
        $started = false;
        try {
            $id = (int) $id;
            $row = $this->rawRow($id);
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            if ($row['status'] !== self::FOR_APPROVAL) {
                return $this->fail($row['status'] === self::APPROVED ? 'This fund adjustment is already approved.' : 'This fund adjustment has not been submitted for approval.', 409);
            }
            if (!$this->canReview()) {
                return $this->fail('You are not allowed to approve this fund adjustment.', 403);
            }

            App\Execute('BEGIN', 'DB');
            $started = true;
            $this->fundRow((int) $row['fund_tracking_id'], true);   // lock the funding: concurrent approvals of it queue here
            $locked = $this->rawRow($id, true);
            if (!$locked || $locked['status'] !== self::FOR_APPROVAL) {
                $this->rollbackQuietly(true);
                $started = false;

                return $this->fail('This fund adjustment was changed by someone else a moment ago — reload it and try again.', 409);
            }
            $d = ['fund_tracking_id' => (int) $row['fund_tracking_id'], 'adjustment_type' => (string) $row['adjustment_type'], 'adjustment_date' => (string) $row['adjustment_date'],
                'reason' => trim((string) ($row['reason'] ?? '')), 'document_ref_no' => trim((string) ($row['document_ref_no'] ?? '')),
                'lines' => array_map(static fn (array $l): array => ['line_role' => $l['line_role'], 'project_code' => $l['project_code'], 'amount' => $l['amount']], $this->linesOf($id))];
            [$ctx, $error] = $this->check($d, $id, true);
            if ($error !== null) {
                $this->rollbackQuietly(true);
                $started = false;

                return $this->fail('This fund adjustment can no longer be approved: '.$error, 422);
            }
            $fund = $ctx['fund'];
            $snapshot = $this->fundingStatus($fund, $ctx['authority_adj']);   // what the approver sees: the status BEFORE this adjustment takes effect
            $this->writeLines($id, $ctx['lines']);
            if ($d['adjustment_type'] !== self::REALIGNMENT) {
                $signed = $d['adjustment_type'] === self::INCREASE ? $ctx['amount'] : -$ctx['amount'];
                (new SaroTransactionService())->addAuthority((int) $fund['id'], $signed, 'Fund Adjustment '.$row['adjustment_no'].' — '.self::typeLabel($d['adjustment_type']), $this->viewer());
            }
            App\Execute(
                "UPDATE {$this->table} SET status = 'APPROVED', decided_by = ".($this->viewer() !== 0 ? $this->viewer() : 'NULL').', decided_at = CURRENT_TIMESTAMP, remarks = NULL, amount = '.$this->num($ctx['amount']).', funding_snapshot = '
                    .$this->str(json_encode($snapshot, JSON_UNESCAPED_UNICODE)).'::jsonb, updated_at = CURRENT_TIMESTAMP WHERE id = '.$id,
                'DB'
            );
            App\Execute('COMMIT', 'DB');
            $started = false;
            $this->logStatus($id, self::APPROVED);

            return ['success' => true, 'message' => 'Fund adjustment '.$row['adjustment_no'].' approved.', 'id' => $id, 'status' => self::APPROVED];
        } catch (\Throwable $e) {
            $this->rollbackQuietly($started);

            return $this->failure($e, 'approved');
        }
    }

    /** POST /fund_adjustment/return/{id} — For Approval -> Returned, with the reason (required). FMD / superadmin only. */
    public function returnBack(int|string $id, ?string $remarks): array
    {
        try {
            $id = (int) $id;
            $remarks = trim((string) $remarks);
            if ($remarks === '') {
                return $this->fail('Enter the reason for returning the fund adjustment.', 422);
            }
            $row = $this->rawRow($id);
            if (!$row) {
                return $this->fail("Fund adjustment {$id} not found.", 404);
            }
            if ($row['status'] !== self::FOR_APPROVAL) {
                return $this->fail($row['status'] === self::APPROVED ? 'This fund adjustment is already approved.' : 'This fund adjustment has not been submitted for approval.', 409);
            }
            if (!$this->canReview()) {
                return $this->fail('You are not allowed to return this fund adjustment.', 403);
            }
            $hit = App\ExecuteRow(
                "UPDATE {$this->table} SET status = 'RETURNED', remarks = ".$this->str($remarks).', decided_by = '.($this->viewer() !== 0 ? $this->viewer() : 'NULL').", decided_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
                  WHERE id = {$id} AND deleted_at IS NULL AND status = 'FOR_APPROVAL' RETURNING id",
                'DB'
            );
            if (!$hit) {
                return $this->fail('This fund adjustment was changed by someone else a moment ago — reload it and try again.', 409);
            }
            $this->logStatus($id, self::RETURNED, $remarks);

            return ['success' => true, 'message' => 'Fund adjustment '.$row['adjustment_no'].' returned.', 'id' => $id, 'status' => self::RETURNED];
        } catch (\Throwable $e) {
            return $this->failure($e, 'returned');
        }
    }
}
