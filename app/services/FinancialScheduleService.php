<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Financial Schedules (page FinancialSchedulesPage, app/pages/financial-schedules-page.php) — a schedule of ONE account, like the General Ledger but grouped by
 * RESPONSIBILITY CENTER and listing PROJECTS ("Schedule of Construction in Progress - Buildings & Other Structures, 1-06-98-030, as of June 30, 2026").
 *
 * The amount of a project is the net balance (debit − credit) of the account (and its sub-ledgers) on fims.general_ledger up to the as-of date, per responsibility center
 * and project. The responsibility centers are grouped by their hierarchy (fims.responsibility_code.parent_rc_id): the top level (a Sector / Regional Office) → the offices under it.
 *
 * WHICH PROJECT a ledger line belongs to: a project code is NOT enough (one project code is shared by several RFAs / SWAs — different locations, contractors, contracts), so the
 * line's JEV is followed to the Infrastructure SWA / donated asset it belongs to (its recording JEV or its transfer JEV): the lines of one SWA add up and are shown with THAT
 * record's own location, contractor and contract (the same live data as the Infrastructure pages). A line whose JEV belongs to no SWA is listed by its project code — its own, else the one the other lines of its JEV carry (the WIP credit of a transfer JEV) — with the project's
 * name / location / contractor, else by the JEV itself. This also covers the transfer JEVs to Completed Development for Sale / Property and Equipment for Distribution, whose
 * ledger lines carry no project code.
 *
 * A project that was TRANSFERRED out of the account (its transfer JEV approved, from this account — e.g. WIP → Completed Development for Sale, CIP → Fixed Assets) is not listed in the schedule
 * of the account it was transferred from: it already left it. It is listed in the schedule of the account it was transferred TO.
 *
 *   schedule($account, $asOf, $bookId, $rcId) → { account{code,title}, as_of, book (null = consolidated), groups[ { name, total, offices[ { levels[], name, total, projects[ { location, contractor, contract, project_code, amount } ] } ] } ], total }
 *   searchAccounts($search), options()
 */
class FinancialScheduleService
{
    private function q($value): string
    {
        return App\QuotedValue($value, DataType::STRING, 'DB');
    }

    public function options(): array
    {
        try {
            return ['success' => true, 'data' => ['books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY name', 'DB') ?: []]];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** The account search of the page, by code or title: the accounts that are posted to directly — an account that has sub-ledgers is not offered (choose one of its sub-ledgers). */
    public function searchAccounts(string $search = ''): array
    {
        try {
            // only the accounts that are posted to directly: an account that has sub-ledgers (1-04-03-020 Work-in-Process Inventory → -01 … -04) is not offered — its schedule is the one of each sub-ledger.
            // EXCEPT an account with its own custom Financial Schedule Format (e.g. Accounts Payable, 2-01-01-010 — it has
            // per-vendor posting-allowed sub-ledgers like any other payable, but a 'manual'/'registry'/'gl' format was
            // deliberately defined directly on the parent, so it must stay choosable regardless of its children.
            $where = "((COALESCE(c.posting_allowed, TRUE)
                      AND NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts ch WHERE ch.parent_account_id = c.account_id AND COALESCE(ch.posting_allowed, TRUE)))
                      OR EXISTS (SELECT 1 FROM fims.financial_schedule_formats f WHERE f.account_code = c.account_code AND f.active))";
            if (trim($search) !== '') {
                $s      = $this->q('%' . trim($search) . '%');
                $where .= " AND (c.account_code ILIKE {$s} OR c.account_title ILIKE {$s})";
            }

            return ['success' => true, 'data' => App\ExecuteRows("SELECT c.account_code, c.account_title FROM fims.chart_of_accounts c WHERE {$where} ORDER BY c.account_code LIMIT 40", 'DB') ?: []];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /** "NCR North Sector- Regional Office" → "NCR North Sector" (the name a sector is shown as). */
    private function sectorName(string $name): string
    {
        return trim(preg_replace('/\s*(-\s*)?(Regional|District|Department|Group|Agency)\s+Office\s*$/i', '', trim($name)));
    }

    /** The office name inside its parent's: "NCR North Sector- Caloocan District Office" under "NCR North Sector" → "Caloocan District Office". */
    private function shortName(string $name, string $parentShort): string
    {
        $name = trim($name);
        foreach (array_unique(array_filter([$parentShort, trim(explode(' & ', $parentShort)[0])])) as $p) {   // the sector's name, or the part before the "&" ("Region 1 & CAR 1")
            if (stripos($name, $p) === 0) {
                $rest = trim(preg_replace('/^\s*(Office\b)?[\s:–-]*/iu', '', substr($name, strlen($p))));
                if ($rest !== '') {
                    return $rest;
                }
            }
        }

        return $name;
    }

    /** rc_id → [ name of the top level, …, name of the office ] from the hierarchy (the agency itself is the heading of the report, not a group). */
    private function chains(array $rcIds): array
    {
        $all = [];
        foreach (App\ExecuteRows('SELECT rc_id, rc_name, parent_rc_id, office_type FROM fims.responsibility_code', 'DB') ?: [] as $r) {
            $all[$r['rc_id']] = $r;
        }
        $out = [];
        foreach ($rcIds as $id) {
            $chain = [];
            $seen  = [];
            $cur   = $all[$id] ?? null;
            while ($cur && !isset($seen[$cur['rc_id']])) {
                $seen[$cur['rc_id']] = true;
                array_unshift($chain, $cur);
                $cur = $cur['parent_rc_id'] ? ($all[$cur['parent_rc_id']] ?? null) : null;
            }
            $chain  = array_values(array_filter($chain, fn ($c) => strcasecmp((string) $c['office_type'], 'Agency') !== 0)) ?: $chain;
            $names  = [];
            $parent = '';
            foreach ($chain as $i => $c) {
                $nm      = $i === 0 ? $this->sectorName((string) $c['rc_name']) : $this->shortName((string) $c['rc_name'], $parent);
                $names[] = $nm;
                $parent  = $i === 0 ? $nm : $parent;   // an office is named inside its sector's name
            }
            $out[$id] = $names ?: ['(No responsibility center)'];
        }

        return $out;
    }

    /** project_code → { project_name, contractor, location } — for a line that belongs to no SWA. */
    private function projectInfo(array $codes): array
    {
        if (!$codes) {
            return [];
        }
        $in   = implode(',', array_map(fn ($c) => $this->q($c), $codes));
        $bap  = (int) App\ExecuteScalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'fims' AND table_name = 'budget_allocation_project'", 'DB') > 0;
        $link = $bap
            ? 'JOIN fims.budget_allocation_project bap ON bap.allocation_id = a.allocation_id AND bap.project_code = pr.project_code AND bap.deleted_at IS NULL'
            : 'JOIN (SELECT a2.allocation_id, a2.project_code FROM fims.budget_allocation a2) bap ON bap.allocation_id = a.allocation_id AND bap.project_code = pr.project_code';
        $rows = App\ExecuteRows(
            "SELECT pr.project_code, pr.project_name,
                    (SELECT v.vendor_name FROM fims.budget_allocation a {$link} LEFT JOIN fims.vendors v ON v.vendor_id = a.vendor_id
                      WHERE NULLIF(TRIM(v.vendor_name), '') IS NOT NULL ORDER BY a.allocation_id DESC LIMIT 1) AS contractor,
                    (SELECT NULLIF(TRIM(brp.location), '') FROM fims.budget_req_project brp WHERE brp.project_code = pr.project_code AND NULLIF(TRIM(brp.location), '') IS NOT NULL
                      ORDER BY brp.budget_req_project_id DESC LIMIT 1) AS location
               FROM fims.project pr WHERE pr.project_code IN ({$in})",
            'DB'
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[$r['project_code']] = $r;
        }

        return $out;
    }

    /** jev_id → { jev_no, particulars, swa_id, jev_project_code } — the SWA / donated asset the JEV belongs to (its recording JEV or its transfer JEV; a real infrastructure record before a donated asset),
     *  and the project code its lines carry when they all carry the same one. */
    private function jevInfo(array $jevIds): array
    {
        if (!$jevIds) {
            return [];
        }
        $in   = implode(',', array_map('intval', $jevIds));
        $rows = App\ExecuteRows(
            "SELECT DISTINCT ON (j.jev_id) j.jev_id, j.jev_no, NULLIF(TRIM(j.particulars), '') AS particulars, COALESCE(s.swa_id, mi.swa_id) AS swa_id,
                    (SELECT CASE WHEN COUNT(DISTINCT NULLIF(TRIM(l.project_code), '')) = 1 THEN MIN(NULLIF(TRIM(l.project_code), '')) END
                       FROM fims.journal_entry_voucher_lines l WHERE l.jev_id = j.jev_id) AS jev_project_code
               FROM fims.journal_entry_vouchers j
               LEFT JOIN fims.statement_work_accomplishments s
                      ON NULLIF(s.line_transaction -> 0 ->> 'jev_id', '')::int = j.jev_id OR NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int = j.jev_id
               LEFT JOIN fims.merchandise_inventory mi ON mi.jev_id = j.jev_id AND mi.swa_id IS NOT NULL   -- a Sales Register batch: its JEV reduces the project it was disposed from
              WHERE j.jev_id IN ({$in})
              ORDER BY j.jev_id, (s.donation_details IS NULL) DESC, s.swa_id",
            'DB'
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['jev_id']] = $r;
        }

        return $out;
    }

    public function schedule(string $account, string $asOf, string $bookId = '', string $rcId = ''): array
    {
        try {
            $account = trim($account);
            $acc     = $account !== '' ? App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($account), 'DB') : [];
            if (!$acc) {
                return ['success' => false, 'message' => 'Choose an account.'];
            }
            $d = \DateTime::createFromFormat('Y-m-d', trim($asOf));
            if (!$d || $d->format('Y-m-d') !== trim($asOf)) {
                return ['success' => false, 'message' => 'The as-of date must be a valid date.'];
            }

            // A custom format (Financial Schedule Format Setup page) takes over entirely for 'registry'/'manual'
            // sources; 'gl' formats only override presentation, so they fall through to the logic below.
            $format = (new FinancialScheduleFormatService())->formatFor($account);
            if ($format && $format['source_type'] === 'manual') {
                return $this->scheduleManual($acc[0], $d->format('Y-m-d'), $format);
            }
            if ($format && $format['source_type'] === 'registry') {
                return $this->scheduleRegistry($acc[0], $d->format('Y-m-d'), trim($rcId), $format);
            }
            if ($format && $format['source_type'] === 'gl' && $format['group_dimension'] === 'rc_officer') {
                return $this->scheduleGlOfficer($acc[0], $d->format('Y-m-d'), $bookId, trim($rcId), $format);
            }
            if ($format && $format['source_type'] === 'gl' && $format['group_dimension'] === 'bank_monthly') {
                return $this->scheduleGlBankMonthly($acc[0], $d->format('Y-m-d'), $bookId, trim($rcId), $format);
            }

            $bookName = null;
            $mi       = in_array($account, ['1-04-01-010-01', '1-04-01-010-02', '1-04-02-090-01', '1-04-02-090-02'], true);   // Merchandise Inventory / Property and Equipment for Distribution: the schedule loops by BOOK
            $where    = '(gl.account_code = ' . $this->q($account) . ' OR gl.account_code LIKE ' . $this->q($account . '-%') . ') AND gl.posting_date <= ' . $this->q($d->format('Y-m-d'));
            if (ctype_digit(trim($bookId))) {   // one book; no book = CONSOLIDATED (every book together)
                $where   .= ' AND gl.book_id = ' . (int) $bookId;
                $bookName = App\ExecuteScalar('SELECT name FROM fims.books WHERE book_id = ' . (int) $bookId, 'DB') ?: null;
            }
            if (trim($rcId) !== '') {
                $where .= ' AND gl.rc_id = ' . $this->q(trim($rcId));
            }
            $rows = App\ExecuteRows(
                "SELECT gl.rc_id, gl.book_id, NULLIF(TRIM(gl.project_code), '') AS project_code, gl.jev_id, ROUND(SUM(gl.debit - gl.credit), 2) AS amount
                   FROM fims.general_ledger gl WHERE {$where}
                  GROUP BY gl.rc_id, gl.book_id, NULLIF(TRIM(gl.project_code), ''), gl.jev_id
                 HAVING ROUND(SUM(gl.debit - gl.credit), 2) <> 0",
                'DB'
            ) ?: [];
            $jevs = $this->jevInfo(array_values(array_unique(array_filter(array_map(fn ($r) => (int) ($r['jev_id'] ?? 0), $rows)))));

            // the lines of one SWA (or, without one, of one project code / one JEV) in one responsibility center add up
            $merged = [];
            // a line without a responsibility center (the Sales Register JEV) takes that of the project's other lines, so it nets against the project
            $swaRc = [];
            foreach ($rows as $r) {
                $sw = !empty($jevs[(int) $r['jev_id']]['swa_id']) ? (int) $jevs[(int) $r['jev_id']]['swa_id'] : 0;
                if ($sw && !empty($r['rc_id']) && !isset($swaRc[$sw . '#' . (int) $r['book_id']])) {
                    $swaRc[$sw . '#' . (int) $r['book_id']] = $r['rc_id'];
                }
            }
            foreach ($rows as $r) {
                $swa = !empty($jevs[(int) $r['jev_id']]['swa_id']) ? (int) $jevs[(int) $r['jev_id']]['swa_id'] : 0;
                if ($swa && empty($r['rc_id']) && isset($swaRc[$swa . '#' . (int) $r['book_id']])) {
                    $r['rc_id'] = $swaRc[$swa . '#' . (int) $r['book_id']];
                }
                if (!$swa && $r['project_code'] === null && !empty($jevs[(int) $r['jev_id']]['jev_project_code'])) {
                    $r['project_code'] = $jevs[(int) $r['jev_id']]['jev_project_code'];   // no SWA, no code on the line: the project of the JEV's other lines
                }
                $key = ($mi ? (int) $r['book_id'] . '#' : '') . ($r['rc_id'] ?? '') . '|' . ($swa ? 'swa:' . $swa : ($r['project_code'] !== null ? 'proj:' . $r['project_code'] : 'jev:' . $r['jev_id']));
                if (isset($merged[$key])) {
                    $merged[$key]['amount'] = round((float) $merged[$key]['amount'] + (float) $r['amount'], 2);
                } else {
                    $merged[$key] = ['rc_id' => $r['rc_id'], 'book_id' => (int) $r['book_id'], 'swa_id' => $swa, 'project_code' => $r['project_code'], 'jev_id' => (int) $r['jev_id'], 'amount' => (float) $r['amount']];
                }
            }
            $rows     = array_values(array_filter($merged, fn ($r) => round($r['amount'], 2) != 0.0));
            $chains   = $this->chains(array_values(array_unique(array_filter(array_column($rows, 'rc_id')))));
            $projects = $this->projectInfo(array_values(array_unique(array_filter(array_column(array_filter($rows, fn ($r) => !$r['swa_id']), 'project_code')))));

            $infra  = null;
            $cache  = [];
            $swaRow = function (int $id) use (&$infra, &$cache): array {   // the record's own, live details (the Infrastructure pages' data)
                if (!isset($cache[$id])) {
                    $infra ??= new InfraIarService();
                    $f = $infra->fetchById($id);
                    $cache[$id] = !empty($f['success']) ? $f['data'] : [];
                }

                return $cache[$id];
            };

            $groups = [];   // top level name → [ 'name', 'total', 'offices' => [ key → office ] ]
            $byBook = [];   // Merchandise Inventory: book_id → the same groups of that book alone
            $total  = 0.0;
            $put    = function (array &$g, string $top, array $path, array $row, float $amount): void {
                $g[$top] ??= ['name' => $top, 'total' => 0.0, 'offices' => []];
                $key = implode('|', $path);
                $g[$top]['offices'][$key] ??= ['levels' => $path ? array_slice($path, 0, -1) : [], 'name' => $path ? end($path) : null, 'total' => 0.0, 'projects' => []];
                $g[$top]['offices'][$key]['projects'][] = $row;
                $g[$top]['offices'][$key]['total'] += $amount;
                $g[$top]['total'] += $amount;
            };
            foreach ($rows as $r) {
                if ($r['swa_id']) {   // transferred out of THIS account (transfer JEV approved): it already left it
                    $x    = $swaRow($r['swa_id']);
                    $from = (string) ($x['transfer_from'] ?? '');
                    if (!empty($x['transfer_approved']) && $from !== '' && ($from === $account || str_starts_with($from, $account . '-'))) {
                        continue;
                    }
                }
                $chain  = $chains[$r['rc_id'] ?? ''] ?? ['(No responsibility center)'];
                $top    = array_shift($chain);
                $path   = $chain;   // the levels under the top (the last one is the office)
                $amount = (float) $r['amount'];
                if ($r['swa_id']) {
                    $x   = $swaRow($r['swa_id']);
                    $row = ['project_code' => $x['project_code'] ?? $r['project_code'], 'project_name' => $x['project_name'] ?? null, 'contractor' => $x['contractor'] ?? null,
                            'location' => ($x['location'] ?? null) ?: ($x['project_name'] ?? ($x['swa_number'] ?? null)),
                            'reference_number' => $x['reference_number'] ?? null, 'date' => $x['completion_date_revised'] ?? null, 'area' => $mi ? $infra->miBalanceArea((int) $r['swa_id'], $x['total_land_area'] ?? null) : ($x['total_land_area'] ?? null), 'tct_number' => $x['tct_number'] ?? null,   // Investment Property schedule
                            'contract' => !empty($x['donated']) ? ($x['project_name'] ?? null) : (($x['contract'] ?? null) ?: null)];   // the contract typed on the SWA (a donated asset: its Donation Name)
                } elseif ($r['project_code'] !== null) {
                    $p   = $projects[$r['project_code']] ?? [];
                    $row = ['project_code' => $r['project_code'], 'project_name' => $p['project_name'] ?? null, 'contractor' => $p['contractor'] ?? null,
                            'location' => ($p['location'] ?? null) ?: ($p['project_name'] ?? $r['project_code']), 'contract' => null];
                } else {
                    $j   = $jevs[$r['jev_id']] ?? [];
                    $row = ['project_code' => null, 'project_name' => null, 'contractor' => null, 'location' => $j['particulars'] ?? ('JEV ' . ($j['jev_no'] ?? '')), 'contract' => null];
                }
                $row['amount'] = $amount;
                $put($groups, $top, $path, $row, $amount);
                if ($mi) {
                    $byBook[(int) $r['book_id']] ??= [];
                    $put($byBook[(int) $r['book_id']], $top, $path, $row, $amount);
                }
                $total += $amount;
            }
            $finish = function (array $groups): array {
                ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
                $out = [];
                foreach ($groups as $g) {
                    ksort($g['offices'], SORT_NATURAL | SORT_FLAG_CASE);
                    $g['offices'] = array_values(array_map(function ($o) {
                        usort($o['projects'], fn ($a, $b) => strcasecmp((string) $a['location'], (string) $b['location']));
                        $o['total'] = round($o['total'], 2);

                        return $o;
                    }, $g['offices']));
                    $g['total'] = round($g['total'], 2);
                    $out[]      = $g;
                }

                return $out;
            };
            $out   = $finish($groups);
            $books = null;
            if ($mi) {   // one block per book (all of them when Consolidated, the chosen one otherwise), like the old Schedule of Merchandise Inventory
                $names = [];
                foreach (App\ExecuteRows('SELECT book_id, name FROM fims.books', 'DB') ?: [] as $b) {
                    $names[(int) $b['book_id']] = $b['name'];
                }
                ksort($byBook);
                $books = [];
                foreach ($byBook as $bid => $g) {
                    $fg      = $finish($g);
                    $books[] = ['book_id' => $bid, 'name' => $names[$bid] ?? 'N/A', 'groups' => $fg, 'total' => round(array_sum(array_column($fg, 'total')), 2)];
                }
            }
            return ['success' => true, 'data' => [
                'account' => ['code' => $acc[0]['account_code'], 'title' => $acc[0]['account_title']],
                'as_of'   => $d->format('Y-m-d'), 'book' => $bookName, 'groups' => $out, 'books' => $books, 'total' => round($total, 2),
            ]];
        } catch (\Exception $e) {
            App\LogError('FinancialScheduleService::schedule ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to generate the schedule.'];
        }
    }

    /** The format's presentation metadata the generic frontend renderer needs, common to 'manual' and 'registry'. */
    private function formatMeta(array $format): array
    {
        return [
            'format_name'          => $format['format_name'],
            'columns'              => $format['columns'],
            'has_sections'         => $format['has_sections'],
            'title_template'       => $format['title_template'],
            'grand_total_label'    => $format['grand_total_label'],
            'show_signature_block' => $format['show_signature_block'],
            'footnote'             => $format['footnote'],
        ];
    }

    /** The column of a custom format whose value is totalled for group/grand totals: the last money/aging column. */
    private function totalsColumn(array $columns): ?array
    {
        for ($i = count($columns) - 1; $i >= 0; $i--) {
            if (in_array($columns[$i]['type'] ?? '', ['money', 'aging'], true)) {
                return $columns[$i];
            }
        }

        return null;
    }

    private function amountOf(array $rowData, ?array $amountCol): float
    {
        if (!$amountCol) {
            return 0.0;
        }
        $v = $rowData[$amountCol['key']] ?? null;
        if ($amountCol['type'] === 'aging' && is_array($v)) {
            return (float) ($v['total'] ?? 0);
        }

        return is_numeric($v) ? (float) $v : 0.0;
    }

    /**
     * rows[] (each a {group_label, subgroup_label, row_data}) → { groups: [{name, total, subgroups: [{name, total, rows:[row_data]}]}], total }
     * for one section (or the whole schedule when there are none).
     *
     * A blank group_label/subgroup_label is a valid bucket of its own: those rows sit directly under their
     * parent with no bold header row and no captioned subtotal of their own (see fsc_genericFlatHtml's
     * `if (g.name)` / `if (sg.name)` checks) — matches the reference working papers' "RETAINED EARNINGS" /
     * "PRIOR YEARS' ADJUSTMENTS" rollup style. subgroup_label is optional 3rd-level nesting (e.g. a category
     * under a sector, before the individual project/payee rows) — every row of every account that never sets
     * it collapses to one subgroup named '', which renders identically to the old 2-level shape.
     */
    private function manualTree(array $rows, ?array $amountCol): array
    {
        $groups = [];
        $total  = 0.0;
        foreach ($rows as $r) {
            $label = $r['group_label'];
            $sub   = (string) ($r['subgroup_label'] ?? '');
            $amt   = $this->amountOf($r['row_data'], $amountCol);
            $groups[$label] ??= ['name' => $label, 'total' => 0.0, 'subgroups' => []];
            $groups[$label]['subgroups'][$sub] ??= ['name' => $sub, 'total' => 0.0, 'rows' => []];
            $groups[$label]['subgroups'][$sub]['rows'][]  = $r['row_data'];
            $groups[$label]['subgroups'][$sub]['total'] += $amt;
            $groups[$label]['total'] += $amt;
            $total += $amt;
        }
        foreach ($groups as &$g) {
            $g['total'] = round($g['total'], 2);
            foreach ($g['subgroups'] as &$sg) {
                $sg['total'] = round($sg['total'], 2);
            }
            $g['subgroups'] = array_values($g['subgroups']);
        }

        return ['groups' => array_values($groups), 'total' => round($total, 2)];
    }

    /** The schedule of a 'manual' format: every row was typed in on the Financial Schedule Manual Entries page. */
    private function scheduleManual(array $acc, string $asOf, array $format): array
    {
        try {
            $rows      = (new FinancialScheduleEntryService())->listEntries($acc['account_code'], $asOf);
            $amountCol = $this->totalsColumn($format['columns']);
            $meta      = $this->formatMeta($format);
            $base      = ['account' => ['code' => $acc['account_code'], 'title' => $acc['account_title']], 'as_of' => $asOf, 'book' => null, 'layout' => 'manual', 'format' => $meta];

            if ($format['has_sections'] && $format['section_labels']) {
                $sections = [];
                $grand    = 0.0;
                foreach ($format['section_labels'] as $sec) {
                    $secRows = array_values(array_filter($rows, fn ($r) => (string) $r['section_key'] === (string) $sec['key']));
                    $tree    = $this->manualTree($secRows, $amountCol);
                    $sections[] = ['key' => $sec['key'], 'label' => $sec['label'], 'groups' => $tree['groups'], 'total' => $tree['total']];
                    $grand += $tree['total'];
                }

                return ['success' => true, 'data' => $base + ['sections' => $sections, 'groups' => null, 'total' => round($grand, 2)]];
            }

            $tree = $this->manualTree($rows, $amountCol);

            return ['success' => true, 'data' => $base + ['sections' => null, 'groups' => $tree['groups'], 'total' => $tree['total']]];
        } catch (\Exception $e) {
            App\LogError('FinancialScheduleService::scheduleManual ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to generate the schedule.'];
        }
    }

    /** rows[] (each a {rc_id, row_data}) grouped by the responsibility-center chain, like the GL-based schedules. */
    private function registryTree(array $rows): array
    {
        $chains = $this->chains(array_values(array_unique(array_filter(array_column($rows, 'rc_id')))));
        $groups = [];
        $total  = 0.0;
        foreach ($rows as $r) {
            $chain = $chains[$r['rc_id'] ?? ''] ?? ['(No responsibility center)'];
            $top   = array_shift($chain);
            $path  = $chain;
            $groups[$top] ??= ['name' => $top, 'total' => 0.0, 'offices' => []];
            $key = implode('|', $path);
            $groups[$top]['offices'][$key] ??= ['levels' => $path, 'name' => $path ? end($path) : null, 'total' => 0.0, 'projects' => []];
            $groups[$top]['offices'][$key]['projects'][] = $r['row_data'];
            $groups[$top]['offices'][$key]['total'] += $r['amount'];
            $groups[$top]['total'] += $r['amount'];
            $total += $r['amount'];
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        $out = [];
        foreach ($groups as $g) {
            $g['total']   = round($g['total'], 2);
            $g['offices'] = array_values(array_map(function ($o) { $o['total'] = round($o['total'], 2); return $o; }, $g['offices']));
            $out[]        = $g;
        }

        return ['groups' => $out, 'total' => round($total, 2)];
    }

    /**
     * The schedule of a 'gl' + 'rc_officer' format: an account whose custodians are modelled as their
     * OWN sub-ledger account under it (e.g. 1-01-01-010-0001 "Cash-Collecting Officers - Evangelista,
     * Ricardo K"), posted to directly on fims.general_ledger — rather than via the accountable_officers/
     * collecting_officers registry tables ('registry' format). One row per sub-ledger account; its
     * officer name is the account title with the parent account's own title stripped off the front.
     */
    private function scheduleGlOfficer(array $acc, string $asOf, string $bookId, string $rcId, array $format): array
    {
        try {
            $where = '(gl.account_code = ' . $this->q($acc['account_code']) . ' OR gl.account_code LIKE ' . $this->q($acc['account_code'] . '-%') . ') AND gl.posting_date <= ' . $this->q($asOf);
            if (ctype_digit(trim($bookId))) {
                $where .= ' AND gl.book_id = ' . (int) $bookId;
            }
            if ($rcId !== '') {
                $where .= ' AND gl.rc_id = ' . $this->q($rcId);
            }
            $prefix = $acc['account_title'] . ' - ';
            $data   = App\ExecuteRows(
                "SELECT gl.rc_id, gl.account_code, c.account_title, ROUND(SUM(gl.debit - gl.credit), 2) AS amount
                   FROM fims.general_ledger gl JOIN fims.chart_of_accounts c ON c.account_code = gl.account_code
                  WHERE {$where} GROUP BY gl.rc_id, gl.account_code, c.account_title
                 HAVING ROUND(SUM(gl.debit - gl.credit), 2) <> 0",
                'DB'
            ) ?: [];
            $flip = ($format['normal_side'] ?? 'debit') === 'credit';
            $rows = array_map(function ($r) use ($prefix, $flip) {
                $name   = str_starts_with($r['account_title'], $prefix) ? substr($r['account_title'], strlen($prefix)) : $r['account_title'];
                $amount = $flip ? -(float) $r['amount'] : (float) $r['amount'];

                return ['rc_id' => $r['rc_id'], 'amount' => $amount, 'row_data' => ['name' => $name, 'amount' => $amount]];
            }, $data);
            $tree = $this->registryTree($rows);
            $meta = $this->formatMeta($format);

            return ['success' => true, 'data' => [
                'account' => ['code' => $acc['account_code'], 'title' => $acc['account_title']], 'as_of' => $asOf, 'book' => null,
                'layout' => 'registry', 'format' => $meta, 'sections' => null, 'groups' => $tree['groups'], 'total' => $tree['total'],
            ]];
        } catch (\Exception $e) {
            App\LogError('FinancialScheduleService::scheduleGlOfficer ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to generate the schedule.'];
        }
    }

    /**
     * The schedule of a 'gl' + 'bank_monthly' format: Cash in Bank / Time Deposits — a beginning
     * balance + one net movement per calendar month of the as-of date's year (blank past the as-of
     * month) + ending balance, per fims.bank_accounts row tagged to this account (its own
     * bank_accounts.account_code is the GL account the bank's postings actually carry — a shared
     * parent code across several banks nets them together, same caveat as any other sub-ledger
     * schedule). Grouped by responsibility center like the other registry/gl-officer schedules;
     * each bank's "amount" (for subtotals) is its ENDING balance, not its net movement this year.
     */
    private function scheduleGlBankMonthly(array $acc, string $asOf, string $bookId, string $rcId, array $format): array
    {
        try {
            $accountId = App\ExecuteScalar('SELECT account_id FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($acc['account_code']), 'DB');
            $where = 'b.coa_account_id = ' . $this->q((string) $accountId) . ' AND b.is_active = TRUE';
            if ($rcId !== '') {
                $where .= ' AND b.rc_id = ' . $this->q($rcId);
            }
            $banks = App\ExecuteRows("SELECT bank_account_id, bank_name, account_number, account_code, rc_id FROM fims.bank_accounts b WHERE {$where}", 'DB') ?: [];

            $year      = (int) substr($asOf, 0, 4);
            $asOfMonth = (int) substr($asOf, 5, 2);
            $bookWhere = ctype_digit(trim($bookId)) ? (' AND gl.book_id = ' . (int) $bookId) : '';
            $monthKeys = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

            // the beginning/monthly/ending roll-forward for one SQL predicate on gl.account_code (an exact bank code, or the "every posting not tagged to a registered bank" fallback below)
            $rollForward = function (string $codeWhere) use ($year, $asOfMonth, $bookWhere, $monthKeys): array {
                $beginning = (float) (App\ExecuteScalar(
                    "SELECT COALESCE(SUM(gl.debit - gl.credit), 0) FROM fims.general_ledger gl WHERE ({$codeWhere}) AND gl.posting_date < " . $this->q($year . '-01-01') . $bookWhere,
                    'DB'
                ) ?? 0);
                $monthly = [];
                $running = $beginning;
                foreach ($monthKeys as $i => $key) {
                    $m = $i + 1;
                    if ($m > $asOfMonth) {
                        $monthly[$key] = null;
                        continue;
                    }
                    $from = sprintf('%04d-%02d-01', $year, $m);
                    $to   = date('Y-m-t', strtotime($from));
                    $net  = (float) (App\ExecuteScalar(
                        "SELECT COALESCE(SUM(gl.debit - gl.credit), 0) FROM fims.general_ledger gl WHERE ({$codeWhere}) AND gl.posting_date BETWEEN " . $this->q($from) . ' AND ' . $this->q($to) . $bookWhere,
                        'DB'
                    ) ?? 0);
                    $monthly[$key] = round($net, 2);
                    $running += $net;
                }

                return ['beginning' => round($beginning, 2), 'monthly' => $monthly, 'ending' => round($running, 2)];
            };

            $rows        = [];
            $bankCodes   = [];
            foreach ($banks as $b) {
                $code        = $b['account_code'] ?: $acc['account_code'];
                $bankCodes[] = $code;
                $rf          = $rollForward('gl.account_code = ' . $this->q($code));
                $label       = trim(($b['bank_name'] ?: '') . ($b['account_number'] ? ' - ' . $b['account_number'] : ''));
                $rows[]      = ['rc_id' => $b['rc_id'], 'amount' => $rf['ending'], 'row_data' => [
                    'bank' => $label, 'beginning' => $rf['beginning'], 'movement' => $rf['monthly'], 'ending' => $rf['ending'],
                ]];
            }
            // postings on this account's own code (or an unregistered child code) that aren't any registered bank's own sub-ledger —
            // real check/ADA/other payments can post straight to the parent account without naming a specific bank. Surfaced as its own
            // row (not silently dropped) so the schedule's total always reconciles to the account's true GL balance. Only meaningful
            // consolidated (no rc_id filter): these postings carry no rc_id of their own to filter by.
            if ($rcId === '') {
                $family  = '(gl.account_code = ' . $this->q($acc['account_code']) . ' OR gl.account_code LIKE ' . $this->q($acc['account_code'] . '-%') . ')';
                $exclude = $bankCodes ? (' AND gl.account_code NOT IN (' . implode(',', array_map(fn ($c) => $this->q($c), $bankCodes)) . ')') : '';
                $unassigned = $rollForward($family . $exclude);
                if ($unassigned['beginning'] != 0.0 || $unassigned['ending'] != 0.0 || array_filter($unassigned['monthly'])) {
                    $rows[] = ['rc_id' => null, 'amount' => $unassigned['ending'], 'row_data' => [
                        'bank' => '(Unassigned — posted directly to the account, not to a specific bank)',
                        'beginning' => $unassigned['beginning'], 'movement' => $unassigned['monthly'], 'ending' => $unassigned['ending'],
                    ]];
                }
            }
            $tree = $this->registryTree($rows);
            $meta = $this->formatMeta($format);

            return ['success' => true, 'data' => [
                'account' => ['code' => $acc['account_code'], 'title' => $acc['account_title']], 'as_of' => $asOf, 'book' => null,
                'layout' => 'registry', 'format' => $meta, 'sections' => null, 'groups' => $tree['groups'], 'total' => $tree['total'],
            ]];
        } catch (\Exception $e) {
            App\LogError('FinancialScheduleService::scheduleGlBankMonthly ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to generate the schedule.'];
        }
    }

    /** The schedule of a 'registry' format: Petty Cash / Collecting Officers — custodians, not projects, under each responsibility center. */
    private function scheduleRegistry(array $acc, string $asOf, string $rcId, array $format): array
    {
        try {
            $accountId = App\ExecuteScalar('SELECT account_id FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($acc['account_code']), 'DB');
            $where     = 'o.coa_account_id = ' . $this->q((string) $accountId);
            if ($rcId !== '') {
                $where .= ' AND o.rc_id = ' . $this->q($rcId);
            }
            $rows = [];
            if ($format['registry_kind'] === 'petty_cash') {
                $officers = App\ExecuteRows(
                    "SELECT accountable_officer_id AS id, TRIM(CONCAT_WS(' ', first_name, middle_name, last_name, suffix)) AS name, rc_id
                       FROM fims.accountable_officers o WHERE {$where} AND status = 'ACTIVE'",
                    'DB'
                ) ?: [];
                foreach ($officers as $o) {
                    $funds = App\ExecuteRows(
                        'SELECT petty_cash_fund_id, authorized_amount, purpose, created_at FROM fims.petty_cash_funds
                          WHERE accountable_officer_id = ' . (int) $o['id'] . ' AND coa_account_id = ' . $this->q((string) $accountId) . ' AND deleted_at IS NULL',
                        'DB'
                    ) ?: [];
                    foreach ($funds as $f) {
                        $fid = (int) $f['petty_cash_fund_id'];
                        if (App\ExecuteScalar("SELECT 1 FROM fims.petty_cash_fund_closures WHERE petty_cash_fund_id = {$fid} AND created_at::date <= " . $this->q($asOf), 'DB')) {
                            continue;   // the fund was closed on or before the as-of date
                        }
                        // authorized_amount is the CURRENT value (an approved adjustment overwrites it); undo adjustments approved AFTER the as-of date to get its value back then.
                        $undo = (float) (App\ExecuteScalar(
                            "SELECT COALESCE(SUM(CASE WHEN adjustment_type = 'INCREASE' THEN amount ELSE -amount END), 0)
                               FROM fims.petty_cash_fund_adjustments WHERE petty_cash_fund_id = {$fid} AND status = 'APPROVED' AND created_at::date > " . $this->q($asOf),
                            'DB'
                        ) ?? 0);
                        $repl = (float) (App\ExecuteScalar("SELECT COALESCE(SUM(total_amount), 0) FROM fims.petty_cash_replenishments WHERE petty_cash_fund_id = {$fid} AND status = 'APPROVED' AND created_at::date <= " . $this->q($asOf), 'DB') ?? 0);
                        // only a voucher that actually took cash out counts: Draft (not yet issued) and Cancelled don't.
                        $vouch = (float) (App\ExecuteScalar(
                            "SELECT COALESCE(SUM(net_amount), 0) FROM fims.petty_cash_vouchers
                              WHERE petty_cash_fund_id = {$fid} AND deleted_at IS NULL AND created_at::date <= " . $this->q($asOf) . "
                                AND status_id IN (SELECT id FROM fims.settings_status WHERE status_for = 'petty_cash_voucher' AND name IN ('Issued', 'Liquidated'))",
                            'DB'
                        ) ?? 0);
                        $amount = round((float) $f['authorized_amount'] - $undo + $repl - $vouch, 2);
                        $last   = App\ExecuteScalar(
                            "SELECT MAX(d) FROM (
                                SELECT created_at::date AS d FROM fims.petty_cash_vouchers WHERE petty_cash_fund_id = {$fid} AND created_at::date <= " . $this->q($asOf) . '
                                UNION ALL SELECT created_at::date FROM fims.petty_cash_replenishments WHERE petty_cash_fund_id = ' . $fid . " AND created_at::date <= " . $this->q($asOf) . '
                            ) x',
                            'DB'
                        );
                        $rows[] = ['rc_id' => $o['rc_id'], 'amount' => $amount, 'row_data' => [
                            'name' => $o['name'], 'date' => $last, 'particulars' => $f['purpose'] ? 'Petty Cash Fund of ' . $f['purpose'] : 'Petty Cash Fund', 'amount' => $amount,
                        ]];
                    }
                }
            } else {   // collecting_officer
                $officers = App\ExecuteRows(
                    "SELECT collecting_officer_id AS id, TRIM(CONCAT_WS(' ', first_name, middle_name, last_name, suffix)) AS name, rc_id
                       FROM fims.collecting_officers o WHERE {$where} AND status = 'ACTIVE'",
                    'DB'
                ) ?: [];
                foreach ($officers as $o) {
                    $amount = (float) (App\ExecuteScalar(
                        'SELECT COALESCE(SUM(total_collections - total_deposits), 0) FROM fims.collection_reports WHERE collecting_officer_id = ' . (int) $o['id'] . ' AND report_date <= ' . $this->q($asOf),
                        'DB'
                    ) ?? 0);
                    $last = App\ExecuteScalar('SELECT MAX(report_date) FROM fims.collection_reports WHERE collecting_officer_id = ' . (int) $o['id'] . ' AND report_date <= ' . $this->q($asOf), 'DB');
                    $rows[] = ['rc_id' => $o['rc_id'], 'amount' => round($amount, 2), 'row_data' => ['name' => $o['name'], 'date' => $last, 'amount' => round($amount, 2)]];
                }
            }
            $tree = $this->registryTree($rows);
            $meta = $this->formatMeta($format);

            return ['success' => true, 'data' => [
                'account' => ['code' => $acc['account_code'], 'title' => $acc['account_title']], 'as_of' => $asOf, 'book' => null,
                'layout' => 'registry', 'format' => $meta, 'sections' => null, 'groups' => $tree['groups'], 'total' => $tree['total'],
            ]];
        } catch (\Exception $e) {
            App\LogError('FinancialScheduleService::scheduleRegistry ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to generate the schedule.'];
        }
    }
}
