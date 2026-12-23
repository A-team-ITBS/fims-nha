<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Status of Funds — read-only, backs app/pages/status-of-fund-page.php (sidebar Registry → Status of Funds).
 *
 * There is no fund-source master table in FIMS, so a "fund source" here is one of three groups, the same three the Type of Fund of a budget line tells apart:
 *
 *   NG     NG Subsidy          SARO + NCA records of fims.fund_tracking (Supplemental ones included — there is no separate Supplemental source), and the budget lines
 *                              whose Type of Fund is NG SUPPORT … / NG SUBSIDY …
 *   TRUST  Trust Funds         TRUST FUND records and the OR (Official Receipt) records under them, and the budget lines whose Type of Fund is TRUST FUND
 *   CORP   Corporate Receipts  the budget lines whose Type of Fund is CORPORATE RECEIPT (FIMS keeps no receipts record for them, so "available" is the budget itself)
 *
 * A SUPPLEMENTAL budget (a Budget Amendment request of the Supplemental tab) is not a source of its own: the budget lines it creates carry the Type of Fund of
 * their project, so they count in the source of that Type of Fund like any other line. The SARO such a request is linked to (budget_revision.supp_fund_tracking_id)
 * is only used by the statement (fetchStatement()), to list exactly the RFAs / LAAs that drew on those lines.
 *
 * An NCA has no Program of its own on the form, so it follows its SARO (parent_id) for it; an NCA with no SARO has none.
 * A record of any other tracking type is not part of any fund source.
 *
 * The figures of one fund source (every one is the sum of the records in the fiscal year asked for, by each record's own fiscal_year — a budget line's is its budget request's):
 *   saro_released   the SAROs' amounts (NG)
 *   nca_released    the NCAs' amounts (NG)
 *   receipts        the ORs' amounts (TRUST) — what has actually come in under the trust funds
 *   budget          the revised amount (suggested + adjustment, the COB's Revised Amount) of the Corporate Receipt budget lines of APPROVED budget requests (CORP)
 *   available       "Funds available": the NCAs released (NG), the receipts (TRUST) or the budget (CORP)
 *   disbursed       what the RELEASED disbursement vouchers have paid — each voucher counted ONCE, at its gross amount, by the first link it has:
 *                     1. a SARO: a SARO points at the one voucher it funds (fims.fund_tracking.dv_id, "03 - alter_table/61") — NG, under that SARO's program;
 *                     2. an RFA / LAA: the voucher is connected to it (fims.budget_allocation.dv_id) and the RFA / LAA drew from budget lines — the voucher's
 *                        gross is spread over those lines in proportion to what each drew (the way the RFA / LAA Monitoring page does), and each line says where
 *                        its share goes, by its Type of Fund (sourceKeyCaseSql()): NG SUPPORT … → NG, TRUST FUND → TRUST, CORPORATE RECEIPT → CORP; a line with any
 *                        other (or no) Type of Fund is not a fund source on this page. The share is under the budget line's own program and the fiscal year of
 *                        its budget request.
 *                   A voucher with neither link is counted nowhere — `vouchers` (see reconciliation()) says how much, so the page can tell the user why.
 *                   Trust Funds and Corporate Receipts have no SARO, so theirs is null (unknown) until an RFA / LAA of their type of fund has a released voucher.
 *   balance         available - disbursed
 *   utilization     disbursed / available, in percent (null when there is nothing available or nothing known)
 *
 * NG and CORP also come split per Program (NG: the SARO's sub_program → fims.sub_program → fims.program, a SARO with no sub-program is under "No program", an NCA goes
 * under its SARO's program; CORP: the budget line's own Program block, a COE line has none). TRUST also comes per trust fund, with the ORs under it.
 */
class StatusOfFundService
{
    public const SOURCES = ['NG' => 'NG Subsidy', 'TRUST' => 'Trust Funds', 'CORP' => 'Corporate Receipts'];

    private string $tableFt = 'fims.fund_tracking';
    private string $tableType = 'fims.fund_tracking_type';
    private string $tableSubProgram = 'fims.sub_program';
    private string $tableProgram = 'fims.program';
    private string $tableDv = 'fims.disbursement_vouchers';
    private string $tableStatus = 'fims.settings_status';
    private string $tableEarmark = 'fims.budget_line_item_earmark';
    private string $tableAllocation = 'fims.budget_allocation';
    private string $tableLines = 'fims.budget_line_items';
    private string $tableBudgetReq = 'fims.budget_req';
    private string $tableBudgetReqProject = 'fims.budget_req_project';
    private string $tableBudgetReqProgram = 'fims.budget_req_program';
    private string $tableTypeOfFund = 'fims.type_of_fund';
    private string $tableVendor = 'fims.vendors';
    private string $tableRc = 'fims.responsibility_code';
    private string $tableRevision = 'fims.budget_revision';

    private static ?bool $hasDvLink = null;
    private static ?bool $hasSuppSupport = null;
    private static ?bool $hasSaroLink = null;

    /**
     * Whether budget_allocation.fund_tracking_id exists ("03 - alter_table/68"): the SARO an RFA is charged to, picked on the RFA form. Without it no RFA is connected to a SARO and the
     * statement works as it always did (by Sub-Program / supplemental budget).
     */
    private function hasSaroLink(): bool
    {
        if (self::$hasSaroLink === null) {
            self::$hasSaroLink = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'fims' AND table_name = 'budget_allocation' AND column_name = 'fund_tracking_id'",
                'DB'
            ) > 0;
        }

        return self::$hasSaroLink;
    }

    /** How many live RFAs / LAAs are connected to a SARO (any status — a Draft counts: it has already been charged to it). 0 without the column. */
    private function connectedCount(int $saroId): int
    {
        return $this->hasSaroLink() ? (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->tableAllocation} a
             WHERE a.fund_tracking_id = ".(int) $saroId." AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')",
            'DB'
        ) : 0;
    }

    /** Whether fund_tracking.dv_id exists ("03 - alter_table/61"); without it nothing is known about disbursements (they come back null). */
    private function hasDvLink(): bool
    {
        if (self::$hasDvLink === null) {
            self::$hasDvLink = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'fims' AND table_name = 'fund_tracking' AND column_name = 'dv_id'",
                'DB'
            ) > 0;
        }

        return self::$hasDvLink;
    }

    /** "AND NOT EXISTS (a live SARO points at this voucher)" — a voucher with a SARO is counted there, not again through its RFA / LAA. '' without fund_tracking.dv_id. */
    private function notSaroLinkedSql(): string
    {
        return $this->hasDvLink() ? "AND NOT EXISTS (SELECT 1 FROM {$this->tableFt} fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL)" : '';
    }

    private function releasedJoinSql(): string
    {
        return "JOIN {$this->tableStatus} rst ON rst.id = dv.status_id AND UPPER(rst.name) = 'RELEASED'";
    }

    /**
     * Which fund source a budget line belongs to, as a SQL CASE (NG / TRUST / CORP / OTHER), by its Type of Fund: NG SUPPORT … / NG SUBSIDY … → NG, TRUST FUND … → TRUST,
     * CORPORATE RECEIPT … → CORP; any other (or none) is OTHER. A line a supplemental budget created is not told apart: it has the Type of Fund of its project and goes where
     * that says. Needs the alias `tof` (type_of_fund). One definition for the figures (loadRfaDisbursed(), loadCorpBudget()) and for the statement (loadObligations()), so
     * they can never disagree about where an RFA / LAA counts. Public so the Special Program Fund Ledger (SpecialProgramFundLedgerService) uses this same mapping.
     */
    public static function sourceKeyCaseSql(): string
    {
        return "CASE WHEN UPPER(COALESCE(tof.name, '')) LIKE 'NG SUPPORT%' OR UPPER(COALESCE(tof.name, '')) LIKE 'NG SUBSIDY%' THEN 'NG'
                     WHEN UPPER(COALESCE(tof.name, '')) LIKE 'TRUST FUND%' THEN 'TRUST'
                     WHEN UPPER(COALESCE(tof.name, '')) LIKE 'CORPORATE RECEIPT%' THEN 'CORP'
                     ELSE 'OTHER' END";
    }

    /**
     * The RELEASED vouchers that reach a fund source through an RFA / LAA and not a SARO, as one row per (fiscal year, program, fund source): `amount` is the
     * share of the voucher's gross_amount on that group's budget lines (every share adds back up to the voucher's gross). source_key NG / TRUST / CORP, or OTHER
     * (no Type of Fund, or one that is not a fund source on this page).
     */
    private function loadRfaDisbursed(): array
    {
        return App\ExecuteRows(
            "SELECT br.fiscal_yr, brpg.program_code, pg.program_name,
                    {$this->sourceKeyCaseSql()} AS source_key,
                    SUM(COALESCE(dv.gross_amount, 0) * e.amount / NULLIF(tot.total, 0)) AS amount
             FROM {$this->tableEarmark} e
             JOIN {$this->tableAllocation} a ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
             JOIN {$this->tableDv} dv ON dv.dv_id = a.dv_id
             {$this->releasedJoinSql()}
             JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total
                     FROM {$this->tableEarmark} e2
                     JOIN {$this->tableAllocation} a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
                    WHERE e2.status = 'converted' AND e2.office = 'main' AND a2.dv_id IS NOT NULL
                    GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
             JOIN {$this->tableLines} li ON li.budget_line_item_id = e.budget_line_item_id
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             LEFT JOIN {$this->tableBudgetReqProject} brpj ON brpj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN {$this->tableBudgetReqProgram} brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
             LEFT JOIN {$this->tableProgram} pg ON pg.program_code = brpg.program_code
             LEFT JOIN {$this->tableTypeOfFund} tof ON tof.type_of_fund_id = li.type_of_fund_id
             WHERE e.status = 'converted' AND e.office = 'main'
               {$this->notSaroLinkedSql()}
             GROUP BY br.fiscal_yr, brpg.program_code, pg.program_name, 4",
            'DB'
        ) ?: [];
    }

    /**
     * Where the RELEASED vouchers stand, whatever the fiscal year: how many and how much there are in all, how much of it is counted in a fund source (by a SARO
     * or by an RFA / LAA), and what is not — split into the vouchers with no link at all (no SARO, no RFA / LAA: the user can fix those) and what went through a
     * Type of Fund that is not a fund source here. The page shows it when something is not counted, so a voucher that "changed nothing" explains itself.
     *
     * @param list<array> $rfaRows loadRfaDisbursed()
     */
    private function reconciliation(array $rfaRows): array
    {
        $total = App\ExecuteRow("SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM {$this->tableDv} dv {$this->releasedJoinSql()}", 'DB') ?: [];
        $viaSaro = $this->hasDvLink()
            ? (App\ExecuteRow(
                "SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM {$this->tableDv} dv {$this->releasedJoinSql()}
                  WHERE EXISTS (SELECT 1 FROM {$this->tableFt} fl WHERE fl.dv_id = dv.dv_id AND fl.deleted_at IS NULL)",
                'DB'
            ) ?: [])
            : [];
        $unlinked = App\ExecuteRow(
            "SELECT COUNT(*) AS c, COALESCE(SUM(dv.gross_amount), 0) AS amt FROM {$this->tableDv} dv {$this->releasedJoinSql()}
              WHERE NOT EXISTS (SELECT 1 FROM {$this->tableAllocation} a WHERE a.dv_id = dv.dv_id AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA'))
                {$this->notSaroLinkedSql()}",
            'DB'
        ) ?: [];

        $viaRfa = 0.0;
        $other = 0.0;
        foreach ($rfaRows as $r) {
            if ($r['source_key'] === 'OTHER') {
                $other += (float) $r['amount'];
            } else {
                $viaRfa += (float) $r['amount'];
            }
        }
        $released = (float) ($total['amt'] ?? 0);
        $counted = (float) ($viaSaro['amt'] ?? 0) + $viaRfa;

        return [
            'released_count' => (int) ($total['c'] ?? 0),
            'released' => round($released, 2),
            'counted' => round($counted, 2),
            'not_counted' => round(max(0.0, $released - $counted), 2),
            'unlinked_count' => (int) ($unlinked['c'] ?? 0),
            'unlinked' => round((float) ($unlinked['amt'] ?? 0), 2),
            'other_fund' => round($other, 2),
        ];
    }

    /** Every live fund_tracking record with what the figures need — filtered by fiscal year in PHP, because an NCA looks up its SARO whatever year that is. */
    private function loadRecords(): array
    {
        $dv = $this->hasDvLink();
        $dvCol = $dv
            ? "CASE WHEN UPPER(COALESCE(st.name, '')) = 'RELEASED' THEN COALESCE(dv.gross_amount, 0) ELSE 0 END AS dv_released"
            : '0 AS dv_released';
        $dvJoin = $dv
            ? "LEFT JOIN {$this->tableDv} dv ON dv.dv_id = ft.dv_id
               LEFT JOIN {$this->tableStatus} st ON st.id = dv.status_id"
            : '';

        return App\ExecuteRows(
            "SELECT ft.id, ft.parent_id, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.reference_id AS reference, ft.description,
                    UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) AS type_code,
                    sp.program_code, pr.program_name,
                    {$dvCol}
             FROM {$this->tableFt} ft
             LEFT JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
             LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = ft.sub_program
             LEFT JOIN {$this->tableProgram} pr ON pr.program_code = sp.program_code
             {$dvJoin}
             WHERE ft.deleted_at IS NULL
             ORDER BY ft.id",
            'DB'
        ) ?: [];
    }

    /**
     * The budget of the Corporate Receipt lines: one row per (fiscal year, program) with the number of lines and their revised amount (suggested + adjustment — the COB's
     * Revised Amount, which already holds what approved amendments and supplemental budgets added). Only lines of APPROVED budget requests count, as in the COB. A COE request's
     * lines have no program block, so they come back with a NULL program ("No program").
     */
    private function loadCorpBudget(): array
    {
        return App\ExecuteRows(
            "SELECT br.fiscal_yr, brpg.program_code, pg.program_name, COUNT(*) AS line_count, COALESCE(SUM(".BudgetLineBalanceSql::revisedExpr('li')."), 0) AS amount
             FROM {$this->tableLines} li
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             JOIN {$this->tableStatus} bst ON bst.id = br.status_id AND bst.status_for = 'budget_req' AND UPPER(bst.name) = 'APPROVED'
             JOIN {$this->tableTypeOfFund} tof ON tof.type_of_fund_id = li.type_of_fund_id AND {$this->sourceKeyCaseSql()} = 'CORP'
             LEFT JOIN {$this->tableBudgetReqProject} brpj ON brpj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN {$this->tableBudgetReqProgram} brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
             LEFT JOIN {$this->tableProgram} pg ON pg.program_code = brpg.program_code
             GROUP BY br.fiscal_yr, brpg.program_code, pg.program_name",
            'DB'
        ) ?: [];
    }

    /** One Program row of a fund source's split (the keys every source shares; a source fills the ones it has). */
    private function programRow(string $code, ?string $name): array
    {
        return [
            'program_code' => $code !== '' ? $code : null,
            'program_name' => $code !== '' ? (string) $name : 'No program',
            'saro_released' => 0.0, 'nca_released' => 0.0, 'budget' => 0.0, 'disbursed' => 0.0,
        ];
    }

    private function blank(string $key): array
    {
        return [
            'key' => $key,
            'name' => self::SOURCES[$key],
            'saro_count' => 0, 'saro_released' => 0.0,
            'nca_count' => 0, 'nca_released' => 0.0,
            'trust_count' => 0, 'trust_total' => 0.0,
            'or_count' => 0, 'receipts' => 0.0,
            'line_count' => 0, 'budget' => 0.0,   // CORP: the Corporate Receipt budget lines and their revised amount
            'disbursed' => 0.0,
            'disbursed_rfa' => 0.0,   // the part of `disbursed` that came through an RFA / LAA rather than a SARO
            'programs' => [],
            'trust_funds' => [],
        ];
    }

    /** The three fund sources with their sums for a fiscal year (null = every year), figures derived, `programs` / `trust_funds` still keyed. */
    private function compute(?int $fiscalYear, ?array $rfaRows = null): array
    {
        $rfaRows ??= $this->loadRfaDisbursed();
        $corpRows = $this->loadCorpBudget();
        $rows = $this->loadRecords();
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) $r['id']] = $r;
        }

        $src = [];
        foreach (array_keys(self::SOURCES) as $k) {
            $src[$k] = $this->blank($k);
        }

        foreach ($rows as $r) {
            if ($fiscalYear !== null && (int) $r['fiscal_year'] !== $fiscalYear) {
                continue;
            }
            $type = (string) $r['type_code'];
            $amount = (float) $r['amount'];
            $parent = $r['parent_id'] !== null ? ($byId[(int) $r['parent_id']] ?? null) : null;

            if ($type === 'SARO' || $type === 'NCA') {
                // every SARO / NCA is NG Subsidy, Supplemental ones included (there is no Supplemental source); an NCA is of its SARO's program
                $progRow = ($type === 'NCA' && $parent) ? $parent : $r;
                $s = &$src['NG'];

                $code = (string) ($progRow['program_code'] ?? '');
                if (!isset($s['programs'][$code])) {
                    $s['programs'][$code] = $this->programRow($code, $progRow['program_name'] ?? null);
                }
                if ($type === 'SARO') {
                    $s['saro_count']++;
                    $s['saro_released'] += $amount;
                    $s['disbursed'] += (float) $r['dv_released'];
                    $s['programs'][$code]['saro_released'] += $amount;
                    $s['programs'][$code]['disbursed'] += (float) $r['dv_released'];
                } else {
                    $s['nca_count']++;
                    $s['nca_released'] += $amount;
                    $s['programs'][$code]['nca_released'] += $amount;
                }
                unset($s);
            } elseif ($type === 'TRUST' || $type === 'TRUST FUND') {
                $s = &$src['TRUST'];
                $s['trust_count']++;
                $s['trust_total'] += $amount;
                $s['trust_funds'][(int) $r['id']] = [
                    'id' => (int) $r['id'], 'reference' => $r['reference'], 'description' => $r['description'],
                    'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
                    'amount' => $amount, 'receipts' => 0.0, 'or_count' => 0,
                ];
                unset($s);
            } elseif ($type === 'OR') {
                $s = &$src['TRUST'];
                $s['or_count']++;
                $s['receipts'] += $amount;
                unset($s);
            }
        }

        // the ORs under each trust fund (by parent, within the year asked for)
        foreach ($rows as $r) {
            if ($r['type_code'] !== 'OR' || $r['parent_id'] === null) {
                continue;
            }
            if ($fiscalYear !== null && (int) $r['fiscal_year'] !== $fiscalYear) {
                continue;
            }
            $pid = (int) $r['parent_id'];
            if (isset($src['TRUST']['trust_funds'][$pid])) {
                $src['TRUST']['trust_funds'][$pid]['receipts'] += (float) $r['amount'];
                $src['TRUST']['trust_funds'][$pid]['or_count']++;
            }
        }

        // the RELEASED vouchers that reach a fund source through an RFA / LAA (not through a SARO): by the budget line's fiscal year, program and fund source
        foreach ($rfaRows as $r) {
            $key = (string) $r['source_key'];
            if (!isset($src[$key]) || ($fiscalYear !== null && (int) $r['fiscal_yr'] !== $fiscalYear)) {
                continue;
            }
            $amount = (float) $r['amount'];
            $src[$key]['disbursed'] += $amount;
            $src[$key]['disbursed_rfa'] += $amount;
            if ($key !== 'TRUST') {
                $code = (string) ($r['program_code'] ?? '');
                if (!isset($src[$key]['programs'][$code])) {
                    $src[$key]['programs'][$code] = $this->programRow($code, $r['program_name'] ?? null);
                }
                $src[$key]['programs'][$code]['disbursed'] += $amount;
            }
        }

        // the Corporate Receipt budget: what is "available" to that source (by the budget request's fiscal year, per program)
        foreach ($corpRows as $r) {
            if ($fiscalYear !== null && (int) $r['fiscal_yr'] !== $fiscalYear) {
                continue;
            }
            $amount = (float) $r['amount'];
            $code = (string) ($r['program_code'] ?? '');
            $src['CORP']['line_count'] += (int) $r['line_count'];
            $src['CORP']['budget'] += $amount;
            if (!isset($src['CORP']['programs'][$code])) {
                $src['CORP']['programs'][$code] = $this->programRow($code, $r['program_name'] ?? null);
            }
            $src['CORP']['programs'][$code]['budget'] += $amount;
        }

        foreach ($src as $k => &$s) {
            $trust = $k === 'TRUST';
            $corp = $k === 'CORP';
            $s['available'] = round($trust ? $s['receipts'] : ($corp ? $s['budget'] : $s['nca_released']), 2);
            // known when a SARO can carry a voucher (NG, once fund_tracking.dv_id exists) or when an RFA / LAA voucher was attributed to it; Trust Funds and Corporate Receipts have no SARO
            $known = ($k === 'NG' && $this->hasDvLink()) || $s['disbursed_rfa'] > 0;
            $s['disbursed'] = $known ? round($s['disbursed'], 2) : null;
            $s['disbursed_rfa'] = round($s['disbursed_rfa'], 2);
            $s['balance'] = round($s['available'] - (float) ($s['disbursed'] ?? 0), 2);
            $s['utilization'] = ($s['disbursed'] !== null && $s['available'] > 0) ? round($s['disbursed'] / $s['available'] * 100, 1) : null;
            $s['unreleased'] = $k === 'NG' ? round($s['saro_released'] - $s['nca_released'], 2) : null;
            $s['saro_released'] = round($s['saro_released'], 2);
            $s['nca_released'] = round($s['nca_released'], 2);
            $s['budget'] = round($s['budget'], 2);
            $s['trust_total'] = round($s['trust_total'], 2);
            $s['receipts'] = round($s['receipts'], 2);

            $programs = array_values($s['programs']);
            usort($programs, fn ($a, $b) => ($a['program_code'] === null) <=> ($b['program_code'] === null) ?: strcmp((string) $a['program_name'], (string) $b['program_name']));
            foreach ($programs as &$p) {
                $p['saro_released'] = round($p['saro_released'], 2);
                $p['nca_released'] = round($p['nca_released'], 2);
                $p['budget'] = round($p['budget'], 2);
                $p['disbursed'] = $known ? round($p['disbursed'], 2) : null;
                // what the program is measured against: the NCA released (NG) or the budget (CORP)
                $base = $corp ? $p['budget'] : $p['nca_released'];
                $p['undisbursed'] = round($base - (float) ($p['disbursed'] ?? 0), 2);
                $p['utilization'] = ($p['disbursed'] !== null && $base > 0) ? round($p['disbursed'] / $base * 100, 1) : null;
            }
            unset($p);
            $s['programs'] = $programs;
            $s['trust_funds'] = array_values($s['trust_funds']);
        }
        unset($s);

        return $src;
    }

    /** The Fiscal Year filter's options: every year a live fund_tracking record or a budget request carries (the Corporate Receipts budget has no fund_tracking record), newest first. */
    private function fiscalYears(): array
    {
        $rows = App\ExecuteRows(
            "SELECT fiscal_year FROM (SELECT fiscal_year FROM {$this->tableFt} WHERE deleted_at IS NULL AND fiscal_year IS NOT NULL
                                      UNION SELECT fiscal_yr FROM {$this->tableBudgetReq} WHERE fiscal_yr IS NOT NULL) y
             ORDER BY fiscal_year DESC",
            'DB'
        ) ?: [];

        return array_map(fn ($r) => (int) $r['fiscal_year'], $rows);
    }

    /** The overview: one summary row per fund source, and their totals. */
    public function fetchOverview(?int $fiscalYear): array
    {
        try {
            $rfa = $this->loadRfaDisbursed();
            $src = $this->compute($fiscalYear, $rfa);
            $rows = [];
            $available = 0.0;
            $disbursed = 0.0;
            foreach ($src as $s) {
                $rows[] = array_diff_key($s, ['programs' => 1, 'trust_funds' => 1]);
                $available += $s['available'];
                $disbursed += (float) ($s['disbursed'] ?? 0);
            }

            return [
                'success' => true,
                'data' => [
                    'fiscal_years' => $this->fiscalYears(),
                    'vouchers' => $this->reconciliation($rfa),
                    'sources' => $rows,
                    'totals' => [
                        'sources' => count($rows),
                        'available' => round($available, 2),
                        'disbursed' => round($disbursed, 2),
                        'balance' => round($available - $disbursed, 2),
                        'utilization' => $available > 0 ? round($disbursed / $available * 100, 1) : null,
                    ],
                ],
            ];
        } catch (\Throwable $e) {
            App\LogError('StatusOfFundService::fetchOverview '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Status of Funds.'];
        }
    }

    /** One fund source in full: its figures, the per-program split (NG / CORP) and the per-trust-fund split (TRUST). */
    public function fetchSource(string $key, ?int $fiscalYear): array
    {
        $key = strtoupper(trim($key));
        if (!isset(self::SOURCES[$key])) {
            return ['success' => false, 'message' => 'Unknown fund source. Use one of: '.implode(', ', array_keys(self::SOURCES)).'.', 'status' => 404];
        }
        try {
            $rfa = $this->loadRfaDisbursed();
            $src = $this->compute($fiscalYear, $rfa);

            return ['success' => true, 'data' => $src[$key] + ['fiscal_year' => $fiscalYear, 'vouchers' => $this->reconciliation($rfa)]];
        } catch (\Throwable $e) {
            App\LogError('StatusOfFundService::fetchSource '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the fund source.'];
        }
    }

    /* ══════════════════════════════════════════════════════════════════════════════════════════════════════════════
       The STATEMENT — "Status of Funds" of one SARO (the client's `for print` sheet): the SARO and its NCAs, then the RFAs / LAAs obligated under it
       with what each has had disbursed, and what is left. The page prints it as a PDF (StatusOfFundPrintService, POST /print/sof).
       ══════════════════════════════════════════════════════════════════════════════════════════════════════════════ */

    /**
     * The SAROs a statement can be printed for, newest first: every live fund_tracking SARO (they are all NG Subsidy), of one fiscal year (null = every year).
     * Trust Funds and Corporate Receipts have no SARO, so they have no statement.
     *
     * @return array{success: bool, data?: list<array>, message?: string}
     */
    public function fetchSaros(?int $fiscalYear): array
    {
        try {
            // `connected` = how many RFAs / LAAs are charged to the SARO (picked on the RFA form) — the picker says so
            $link = $this->hasSaroLink();
            $rows = App\ExecuteRows(
                'SELECT ft.id, ft.reference_id AS reference, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date, sp.program_code, pr.program_name, '
                .($link ? 'COALESCE(lk.n, 0)' : '0')." AS connected
                 FROM {$this->tableFt} ft
                 JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id AND UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' ')) = 'SARO'
                 LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = ft.sub_program
                 LEFT JOIN {$this->tableProgram} pr ON pr.program_code = sp.program_code"
                .($link ? "
                 LEFT JOIN (SELECT a.fund_tracking_id, COUNT(*) AS n FROM {$this->tableAllocation} a
                             WHERE a.fund_tracking_id IS NOT NULL AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
                             GROUP BY a.fund_tracking_id) lk ON lk.fund_tracking_id = ft.id" : '')."
                 WHERE ft.deleted_at IS NULL"
                .($fiscalYear !== null ? ' AND ft.fiscal_year = '.(int) $fiscalYear : '').'
                 ORDER BY ft.fiscal_year DESC NULLS LAST, ft.id DESC',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => array_map(static fn (array $r): array => [
                'id' => (int) $r['id'],
                'reference' => (string) ($r['reference'] ?? ''),
                'description' => (string) ($r['description'] ?? ''),
                'fiscal_year' => $r['fiscal_year'] !== null ? (int) $r['fiscal_year'] : null,
                'amount' => round((float) $r['amount'], 2),
                'date' => $r['date'] ?? null,
                'program_name' => $r['program_code'] !== null ? (string) $r['program_name'] : null,
                'connected' => (int) ($r['connected'] ?? 0),
            ], $rows)];
        } catch (\Throwable $e) {
            App\LogError('StatusOfFundService::fetchSaros '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the SAROs.', 'status' => 500];
        }
    }

    /** Whether the supplemental budget's columns exist: budget_line_items.supplemental_revision_id ("03 - alter_table/63") and budget_revision.supp_fund_tracking_id ("62"). */
    private function hasSuppSupport(): bool
    {
        if (self::$hasSuppSupport === null) {
            self::$hasSuppSupport = (int) App\ExecuteScalar(
                "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'fims'
                    AND ((table_name = 'budget_line_items' AND column_name = 'supplemental_revision_id') OR (table_name = 'budget_revision' AND column_name = 'supp_fund_tracking_id'))",
                'DB'
            ) === 2;
        }

        return self::$hasSuppSupport;
    }

    /**
     * The supplemental budget requests (Budget Amendment, Supplemental tab) linked to a SARO — the SARO its projects were released under (budget_revision.supp_fund_tracking_id)
     * — that are not declined or deleted: [{ id, status }], status upper-case (SAVED / SUBMITTED / APPROVED). Only an APPROVED one has created budget lines.
     *
     * @return list<array{id: int, status: string}>
     */
    private function supplementalRequestsOf(int $saroId): array
    {
        if (!$this->hasSuppSupport()) {
            return [];
        }
        $rows = App\ExecuteRows(
            "SELECT rv.id, UPPER(COALESCE(st.name, '')) AS status
             FROM {$this->tableRevision} rv
             LEFT JOIN {$this->tableStatus} st ON st.id = rv.status_id
             WHERE rv.request_type = 'SUPPLEMENTAL' AND rv.deleted_at IS NULL AND rv.supp_fund_tracking_id = ".(int) $saroId."
               AND UPPER(COALESCE(st.name, '')) <> 'DECLINED'
             ORDER BY rv.id",
            'DB'
        ) ?: [];

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'status' => (string) $r['status']], $rows);
    }

    /**
     * The RFAs / LAAs obligated under a SARO: the APPROVED ones (those that drew from a CBA — their 'converted' earmark rows, not deleted), found up to three ways, all at once:
     *
     *   Connected — $saroId: the RFAs / LAAs whose form names this SARO (budget_allocation.fund_tracking_id, "03 - alter_table/68"). EXACT: everything they drew counts,
     *     on whatever budget lines, whatever the Sub-Program or Type of Fund. Nothing without the column.
     *   Exactly — $suppRevisionIds (the approved supplemental budgets linked to the SARO): the RFAs / LAAs that drew on the budget lines those requests created
     *     (budget_line_items.supplemental_revision_id). The line's Type of Fund is not asked: the SARO was picked on the request.
     *   By Sub-Program — otherwise, when there is a fiscal year and a sub-program: on NG Subsidy budget lines (sourceKeyCaseSql()) of the SARO's fiscal year (the budget request's)
     *     whose Program block has the SARO's sub-program — an approximation for the RFAs / LAAs that name no SARO. One connected to ANOTHER SARO is left out (it is listed there), and
     *     so is a line a supplemental budget created (it belongs to the SARO of its own request). Two SAROs of one sub-program and year are both matched to the same unconnected RFAs / LAAs.
     *   `connected` on each row says whether the RFA / LAA is connected to this SARO.
     *
     *   obligated   what the RFA / LAA drew on those lines (the sum of its converted earmark rows)
     *   disbursed   the gross amount of the RELEASED voucher it is connected to (budget_allocation.dv_id), spread over every RFA / LAA that voucher pays in proportion
     *               to what each drew — the way CobService::disbursementSql() and loadRfaDisbursed() split it, so a voucher is never counted twice; 0 without a released voucher
     *   payable     obligated − disbursed
     * One row per RFA / LAA, in the order they were made (RFAs and LAAs mixed, as the sheet lists them). payee = the RFA / LAA's vendor, else the voucher's claimant.
     *
     * @param list<int> $suppRevisionIds
     * @return list<array>
     */
    private function loadObligations(int $fiscalYear, string $subProgramCode, array $suppRevisionIds = [], int $saroId = 0): array
    {
        $str = static fn (string $v): string => App\QuotedValue($v, App\DataType::STRING, 'DB');
        $link = $this->hasSaroLink();
        $saroId = $link ? max(0, $saroId) : 0;

        // each set says which (allocation, budget line) pairs belong to the SARO; a pair in any of them counts
        $sets = [];
        if ($suppRevisionIds) {
            $sets[] = 'li.supplemental_revision_id IN ('.implode(', ', array_map('intval', $suppRevisionIds)).')';
        } elseif ($fiscalYear > 0 && $subProgramCode !== '') {
            $sets[] = '(br.fiscal_yr = '.(int) $fiscalYear.' AND brpg.sub_program_code = '.$str($subProgramCode)." AND {$this->sourceKeyCaseSql()} = 'NG'"
                .($this->hasSuppSupport() ? ' AND li.supplemental_revision_id IS NULL' : '')
                .($link ? ' AND a.fund_tracking_id IS NULL' : '').')';   // an RFA / LAA connected to a SARO is that SARO's, not a guess's
        }
        if ($saroId > 0) {
            $sets[] = 'a.fund_tracking_id = '.$saroId;
        }
        if (!$sets) {
            return [];   // nothing to find them by
        }
        $scope = '('.implode(' OR ', $sets).')';
        $connected = $saroId > 0 ? "(a.fund_tracking_id = {$saroId})" : 'FALSE';

        $rows = App\ExecuteRows(
            "SELECT a.allocation_id, UPPER(a.allocation_type) AS allocation_type, a.allocation_number, a.request_referrence_no, a.description, {$connected} AS connected,
                    a.requesting_rc_id AS rc_id, rc.rc_name, rc.rc_code,
                    v.vendor_name, dv.dv_id, dv.dv_no, dv.claimant_name, COALESCE(dv.gross_amount, 0) AS dv_gross,
                    UPPER(COALESCE(dst.name, '')) AS dv_status, COALESCE(MAX(tot.total), 0) AS dv_total,
                    SUM(e.amount) AS obligated
             FROM {$this->tableEarmark} e
             JOIN {$this->tableAllocation} a ON a.allocation_id = e.allocation_id AND a.deleted_at IS NULL AND UPPER(a.allocation_type) IN ('RFA', 'LAA')
             JOIN {$this->tableLines} li ON li.budget_line_item_id = e.budget_line_item_id
             JOIN {$this->tableBudgetReq} br ON br.budget_reference_number = li.budget_reference_number
             LEFT JOIN {$this->tableBudgetReqProject} brpj ON brpj.budget_req_project_id = li.budget_req_project_id
             LEFT JOIN {$this->tableBudgetReqProgram} brpg ON brpg.budget_req_program_id = brpj.budget_req_program_id
             LEFT JOIN {$this->tableTypeOfFund} tof ON tof.type_of_fund_id = li.type_of_fund_id
             LEFT JOIN {$this->tableVendor} v ON v.vendor_id = a.vendor_id
             LEFT JOIN {$this->tableRc} rc ON rc.rc_id = a.requesting_rc_id
             LEFT JOIN {$this->tableDv} dv ON dv.dv_id = a.dv_id
             LEFT JOIN {$this->tableStatus} dst ON dst.id = dv.status_id
             LEFT JOIN (SELECT a2.dv_id, SUM(e2.amount) AS total
                          FROM {$this->tableEarmark} e2
                          JOIN {$this->tableAllocation} a2 ON a2.allocation_id = e2.allocation_id AND a2.deleted_at IS NULL AND UPPER(a2.allocation_type) IN ('RFA', 'LAA')
                         WHERE e2.status = 'converted' AND e2.office = 'main' AND a2.dv_id IS NOT NULL
                         GROUP BY a2.dv_id) tot ON tot.dv_id = a.dv_id
             WHERE e.status = 'converted' AND e.office = 'main' AND {$scope}
             GROUP BY a.allocation_id, a.allocation_type, a.allocation_number, a.request_referrence_no, a.description, a.requesting_rc_id, rc.rc_name, rc.rc_code,
                      v.vendor_name, dv.dv_id, dv.dv_no, dv.claimant_name, dv.gross_amount, dst.name".($saroId > 0 ? ', a.fund_tracking_id' : '').'
             ORDER BY a.allocation_id',
            'DB'
        ) ?: [];

        $out = [];
        foreach ($rows as $r) {
            $obligated = round((float) $r['obligated'], 2);
            $total = (float) $r['dv_total'];
            $disbursed = ($r['dv_status'] === 'RELEASED' && $total > 0) ? round((float) $r['dv_gross'] * $obligated / $total, 2) : 0.0;
            $number = trim((string) ($r['allocation_number'] ?? ''));
            $payee = trim((string) ($r['vendor_name'] ?? ''));
            $out[] = [
                'allocation_id' => (int) $r['allocation_id'],
                'type' => (string) $r['allocation_type'],
                'number' => $number !== '' ? $number : trim((string) ($r['request_referrence_no'] ?? '')),
                'payee' => $payee !== '' ? $payee : trim((string) ($r['claimant_name'] ?? '')),
                'particulars' => trim((string) ($r['description'] ?? '')),
                'rc_id' => trim((string) ($r['rc_id'] ?? '')),
                'rc_name' => trim((string) ($r['rc_name'] ?? '')),
                'rc_code' => trim((string) ($r['rc_code'] ?? '')),
                'dv_no' => trim((string) ($r['dv_no'] ?? '')),
                'connected' => in_array($r['connected'] ?? false, [true, 't', 'true', '1', 1], true),   // charged to THIS SARO on its own form (not a Sub-Program guess)
                'obligated' => $obligated,
                'disbursed' => $disbursed,
                'accounts_payable' => round($obligated - $disbursed, 2),
            ];
        }

        return $out;
    }

    /**
     * The RFAs / LAAs obligated under one SARO, and how they were found — the part of fetchStatement() the Fund Utilization list shares, so the list and the statement can never
     * disagree. The RFAs / LAAs CONNECTED to the SARO (its number picked on their form) are always listed, exactly. Besides them: the RFAs / LAAs on the budget lines of the supplemental
     * budgets linked to the SARO (`mode` 'supplemental'), or — a SARO with none — those matched by its Sub-Program (`mode` 'sub_program'), which is a guess for the ones that name no SARO.
     *
     * @return array{all: list<array>, mode: string, basis: string, note: string, connected: int}
     */
    private function saroObligations(int $saroId, int $fy, string $sub, ?string $subName): array
    {
        $note = '';
        $all = [];
        $connected = $this->connectedCount($saroId);
        $requests = $this->supplementalRequestsOf($saroId);
        $parts = [];
        if ($requests) {
            $mode = 'supplemental';
            $approved = array_column(array_filter($requests, static fn (array $q): bool => $q['status'] === 'APPROVED'), 'id');
            $parts[] = 'RFAs / LAAs on the budget lines of the supplemental budget'.(count($approved) === 1 ? '' : 's').' linked to this SARO ('.count($approved).' approved of '.count($requests).')';
            $all = $this->loadObligations(0, '', $approved, $saroId);
            if (!$approved && !$all) {
                $note = 'The supplemental budget'.(count($requests) === 1 ? ' linked' : 's linked').' to this SARO '.(count($requests) === 1 ? 'is' : 'are').' not approved yet, so '
                    .(count($requests) === 1 ? 'it has' : 'they have').' no budget lines — and no RFAs / LAAs — to list.';
            }
        } else {
            $mode = 'sub_program';
            $bySub = $fy > 0 && $sub !== '';
            if ($bySub) {
                $parts[] = 'RFAs / LAAs of NG Subsidy in FY '.$fy.' under the Sub-Program '.$sub.($subName ? ' — '.$subName : '')
                    .($this->hasSaroLink() ? ', not connected to another SARO' : '');
            }
            $all = $this->loadObligations($bySub ? $fy : 0, $bySub ? $sub : '', [], $saroId);
            if (!$bySub && !$connected) {
                $note = $fy <= 0
                    ? 'This SARO has no fiscal year, so no RFAs / LAAs can be matched to it.'
                    : 'This SARO has no Sub-Program, so no RFAs / LAAs can be matched to it. Set its Sub-Program in the SARO registry, or pick this SARO on the RFA.';
            }
        }
        if ($connected > 0) {
            $parts[] = 'RFAs / LAAs connected to this SARO ('.$connected.')';
            if (!$all && $note === '') {
                $note = ($connected === 1 ? 'The RFA / LAA connected' : 'The '.$connected.' RFAs / LAAs connected').' to this SARO '.($connected === 1 ? 'has' : 'have').' not drawn from a CBA yet (not approved), so there is nothing to list.';
            }
        }
        $basis = implode(' + ', $parts);

        return ['all' => $all, 'mode' => $mode, 'basis' => $basis, 'note' => $note, 'connected' => $connected];
    }

    /**
     * The statement of one SARO: the SARO, its NCAs, and the obligations — all of them, or only those of one RC ($rcId = the RFA / LAA's requesting RC; '' = every RC).
     * The RFAs / LAAs connected to the SARO on their own form are always listed (`connected`); besides them a SARO that supplemental budgets are linked to lists exactly the
     * RFAs / LAAs on THEIR lines (`mode` 'supplemental'), and any other is matched by its Sub-Program for the RFAs / LAAs that name no SARO (`mode` 'sub_program') — see
     * loadObligations(). `basis` says which, in words. `rcs` always lists every RC that has an RFA / LAA under the SARO (the options of the RC
     * filter), whatever $rcId is. The totals follow the rows that are shown:
     *   balance_obligated   SARO amount − obligated        (what of the SARO is not yet obligated)
     *   balance_disbursed   NCA released − disbursed       (cash released and not yet paid out)
     * Nothing to match by (no sub-program or fiscal year, or a supplemental budget not approved yet): `note` says so and the obligations are empty.
     *
     * @return array{success: bool, data?: array, message?: string, status?: int}
     */
    public function fetchStatement(int $saroId, string $rcId = ''): array
    {
        return $this->statement($saroId, 'SARO', $rcId);
    }

    /** SQL: which kind of fund a fund_tracking row is, by its tracking type (alias `tt`) — SARO / TRUST / NDRRMC, or NCA / OR (the records released under a SARO / a Trust Fund), else ''. */
    private function fundKindSql(): string
    {
        return "CASE UPPER(REPLACE(COALESCE(tt.fund_tracking_code, ''), '_', ' '))
                     WHEN 'SARO' THEN 'SARO' WHEN 'TRUST FUND' THEN 'TRUST' WHEN 'TRUST' THEN 'TRUST' WHEN 'NDRRMC' THEN 'NDRRMC' WHEN 'NCA' THEN 'NCA' WHEN 'OR' THEN 'OR' ELSE '' END";
    }

    /** What each kind of fund calls the records released under it: the cash that has reached it. */
    private const RELEASED_KIND = ['SARO' => 'NCA', 'TRUST' => 'OR', 'NDRRMC' => ''];

    /**
     * The statement of any fund the Fund Utilization Monitoring page lists — a SARO, a Trust Fund or an NDRRMC record — in the shape of fetchStatement() (the record is `saro`, the NCAs /
     * ORs released under it are `ncas`; `fund` says which kind it is). A fund's authority also counts what approved Fund Adjustments have added to or taken off it (`saro.adjustments`,
     * `saro.base_amount` is its own amount) — the balance the SARO Registry shows; fetchStatement() itself, which the Status of Funds page uses, is untouched by them.
     *
     * @return array{success: bool, data?: array, message?: string, status?: int}
     */
    public function fetchFundStatement(int $id, string $rcId = ''): array
    {
        try {
            $kind = (string) App\ExecuteScalar(
                "SELECT {$this->fundKindSql()} FROM {$this->tableFt} ft LEFT JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                 WHERE ft.id = ".(int) $id.' AND ft.deleted_at IS NULL',
                'DB'
            );
            if (!isset(self::RELEASED_KIND[$kind])) {
                return ['success' => false, 'message' => 'Fund not found.', 'status' => 404];
            }
            $r = $this->statement($id, $kind, $rcId);
            if (!$r['success']) {
                return $r;
            }
            $adjustment = (new SaroTransactionService())->authorityBySaro([$id])[$id] ?? 0.0;
            if (abs($adjustment) >= 0.005) {
                $d = &$r['data'];
                $d['saro']['base_amount'] = $d['saro']['amount'];
                $d['saro']['adjustments'] = round($adjustment, 2);
                $d['saro']['amount'] = round($d['saro']['amount'] + $adjustment, 2);
                $d['totals']['saro'] = $d['saro']['amount'];
                $d['totals']['balance_obligated'] = round($d['saro']['amount'] - $d['totals']['obligated'], 2);
                unset($d);
            }

            return $r;
        } catch (\Throwable $e) {
            App\LogError('StatusOfFundService::fetchFundStatement '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the statement.', 'status' => 500];
        }
    }

    /**
     * The statement of one fund of `$kind` (SARO / TRUST / NDRRMC): the record, the NCAs (SARO) or ORs (Trust Fund) released under it, and the obligations — a SARO's as described above, a Trust
     * Fund's the RFAs / LAAs charged to it on their own form (the only way one is found: it has no Sub-Program or supplemental budget to match by), an NDRRMC record's none (an RFA cannot be
     * charged to one).
     */
    private function statement(int $saroId, string $kind, string $rcId): array
    {
        try {
            $saro = App\ExecuteRow(
                "SELECT ft.id, ft.reference_id AS reference, ft.description, ft.fiscal_year, COALESCE(ft.amount, 0) AS amount, ft.date,
                        ft.sub_program AS sub_program_code, sp.sub_program_name, sp.program_code, pr.program_name,
                        {$this->fundKindSql()} AS type_code
                 FROM {$this->tableFt} ft
                 LEFT JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
                 LEFT JOIN {$this->tableSubProgram} sp ON sp.sub_program_code = ft.sub_program
                 LEFT JOIN {$this->tableProgram} pr ON pr.program_code = sp.program_code
                 WHERE ft.id = ".(int) $saroId.' AND ft.deleted_at IS NULL',
                'DB'
            );
            if (!$saro || $saro['type_code'] !== $kind) {
                return ['success' => false, 'message' => $kind === 'SARO' ? 'SARO not found.' : 'Fund not found.', 'status' => 404];
            }
            $fy = $saro['fiscal_year'] !== null ? (int) $saro['fiscal_year'] : 0;
            $sub = trim((string) ($saro['sub_program_code'] ?? ''));

            $released = self::RELEASED_KIND[$kind];
            $ncas = $released === '' ? [] : (App\ExecuteRows(
                "SELECT ft.id, ft.reference_id AS reference, COALESCE(ft.amount, 0) AS amount, ft.date
                 FROM {$this->tableFt} ft
                 JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id AND {$this->fundKindSql()} = '{$released}'
                 WHERE ft.parent_id = ".(int) $saroId.' AND ft.deleted_at IS NULL
                 ORDER BY ft.date, ft.id',
                'DB'
            ) ?: []);
            $ncas = array_map(fn (array $n): array => [
                'id' => (int) $n['id'], 'reference' => trim((string) ($n['reference'] ?? '')), 'amount' => round((float) $n['amount'], 2), 'date' => $n['date'] ?? null,
            ], $ncas);

            if ($kind === 'SARO') {
                ['all' => $all, 'mode' => $mode, 'basis' => $basis, 'note' => $note, 'connected' => $connected] = $this->saroObligations((int) $saroId, $fy, $sub, $saro['sub_program_name'] ?? null);
            } elseif ($kind === 'TRUST') {
                $mode = 'connected';
                $connected = $this->connectedCount((int) $saroId);
                $all = $connected > 0 ? $this->loadObligations(0, '', [], (int) $saroId) : [];
                $basis = $connected > 0 ? 'RFAs / LAAs charged to this Trust Fund ('.$connected.')' : '';
                $note = $connected === 0
                    ? 'No RFA / LAA is charged to this Trust Fund yet — pick it on the RFA to charge it.'
                    : (!$all ? ($connected === 1 ? 'The RFA / LAA charged' : 'The '.$connected.' RFAs / LAAs charged').' to this Trust Fund '.($connected === 1 ? 'has' : 'have').' not drawn from a CBA yet (not approved), so there is nothing to list.' : '');
            } else {
                $mode = 'none';
                $connected = 0;
                $all = [];
                $basis = '';
                $note = 'An RFA / LAA cannot be charged to an NDRRMC record, so nothing is obligated under it.';
            }

            // the RC filter's options come from every RFA / LAA of the SARO; the rows shown are the picked RC's
            $rcs = [];
            foreach ($all as $o) {
                if ($o['rc_id'] === '') {
                    continue;
                }
                $rcs[$o['rc_id']] ??= ['rc_id' => $o['rc_id'], 'rc_name' => $o['rc_name'] !== '' ? $o['rc_name'] : $o['rc_id'], 'rc_code' => $o['rc_code'], 'count' => 0];
                $rcs[$o['rc_id']]['count']++;
            }
            $rcs = array_values($rcs);
            usort($rcs, static fn (array $a, array $b): int => strcasecmp($a['rc_name'], $b['rc_name']));

            $rcId = trim($rcId);
            $rows = $rcId === '' ? $all : array_values(array_filter($all, static fn (array $o): bool => $o['rc_id'] === $rcId));
            $rcName = '';
            foreach ($rcs as $rc) {
                if ($rc['rc_id'] === $rcId) {
                    $rcName = $rc['rc_name'];
                }
            }

            $obligated = round(array_sum(array_column($rows, 'obligated')), 2);
            $disbursed = round(array_sum(array_column($rows, 'disbursed')), 2);
            $ncaTotal = round(array_sum(array_column($ncas, 'amount')), 2);
            $saroAmount = round((float) $saro['amount'], 2);

            return ['success' => true, 'data' => [
                'saro' => [
                    'id' => (int) $saro['id'], 'reference' => trim((string) ($saro['reference'] ?? '')), 'description' => trim((string) ($saro['description'] ?? '')),
                    'fiscal_year' => $fy > 0 ? $fy : null, 'amount' => $saroAmount, 'date' => $saro['date'] ?? null,
                    'sub_program_code' => $sub !== '' ? $sub : null, 'sub_program_name' => $saro['sub_program_name'] ?? null,
                    'program_name' => $saro['program_name'] ?? null,
                ],
                'fund' => ['kind' => $kind, 'label' => ['SARO' => 'SARO', 'TRUST' => 'Trust Fund', 'NDRRMC' => 'NDRRMC'][$kind], 'released_label' => $released],
                'ncas' => $ncas,
                'mode' => $mode,
                'basis' => $basis,
                'connected' => $connected,   // RFAs / LAAs charged to this SARO on their own form (any status); each listed row says `connected` too
                'rcs' => $rcs,
                'rc_id' => $rcId,
                'rc_name' => $rcName,
                'obligations' => $rows,
                'note' => $note,
                'totals' => [
                    'saro' => $saroAmount,
                    'nca' => $ncaTotal,
                    'obligated' => $obligated,
                    'disbursed' => $disbursed,
                    'accounts_payable' => round($obligated - $disbursed, 2),
                    'balance_obligated' => round($saroAmount - $obligated, 2),
                    'balance_disbursed' => round($ncaTotal - $disbursed, 2),
                ],
            ]];
        } catch (\Throwable $e) {
            App\LogError('StatusOfFundService::statement '.$e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the statement.', 'status' => 500];
        }
    }

    /**
     * What each fund of a list has had obligated and disbursed, and the cash released under it — worked out exactly the way its statement is (statement()), so a row of the Fund Utilization
     * list always agrees with the statement it opens. One batched query for the cash (the NCAs under the SAROs, the ORs under the Trust Funds), then per SARO / Trust Fund the same
     * obligations lookup the statement makes; an NDRRMC record has none.
     *
     * @param list<array{id: int, kind: string, fiscal_year: ?int, sub_program: string}> $funds kind = SARO / TRUST / NDRRMC
     *
     * @return array<int, array{released: float, obligated: float, disbursed: float, rfa_count: int, rc_ids: list<string>}> keyed by the fund's id
     */
    public function fundFigures(array $funds): array
    {
        $out = [];
        foreach ($funds as $f) {
            $out[(int) $f['id']] = ['released' => 0.0, 'obligated' => 0.0, 'disbursed' => 0.0, 'rfa_count' => 0, 'rc_ids' => []];
        }
        if (!$out) {
            return $out;
        }

        $cash = [];   // parent id => [child kind => amount]
        foreach (App\ExecuteRows(
            "SELECT ft.parent_id, {$this->fundKindSql()} AS kind, SUM(COALESCE(ft.amount, 0)) AS amount
             FROM {$this->tableFt} ft
             JOIN {$this->tableType} tt ON tt.fund_tracking_type_id = ft.tracking_type_id
             WHERE ft.parent_id IN (".implode(', ', array_keys($out)).") AND ft.deleted_at IS NULL
             GROUP BY ft.parent_id, 2",
            'DB'
        ) ?: [] as $r) {
            $cash[(int) $r['parent_id']][(string) $r['kind']] = (float) $r['amount'];
        }

        foreach ($funds as $f) {
            $id = (int) $f['id'];
            $kind = (string) $f['kind'];
            $rows = [];
            if ($kind === 'SARO') {
                $rows = $this->saroObligations($id, (int) ($f['fiscal_year'] ?? 0), trim((string) ($f['sub_program'] ?? '')), null)['all'];
            } elseif ($kind === 'TRUST' && $this->hasSaroLink()) {
                $rows = $this->loadObligations(0, '', [], $id);
            }
            $out[$id] = [
                'released' => round((float) ($cash[$id][self::RELEASED_KIND[$kind] ?? ''] ?? 0), 2),
                'obligated' => round(array_sum(array_column($rows, 'obligated')), 2),
                'disbursed' => round(array_sum(array_column($rows, 'disbursed')), 2),
                'rfa_count' => count($rows),
                'rc_ids' => array_values(array_unique(array_filter(array_column($rows, 'rc_id'), static fn ($v): bool => $v !== ''))),
            ];
        }

        return $out;
    }
}
