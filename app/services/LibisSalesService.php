<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * LibisSalesService — the SALES REGISTER of the Merchandise Inventory page (tab "Sales Register"), fed by LIBIS.
 *
 * LIBIS (the NHA lot-sales system) exposes ONE endpoint for FIMS: GET {LIBIS_API_BASE}/fims/lot-sales (page, limit, project_code, common_code, bin) —
 * one row per awarded BENEFICIARY, with `status` awarded / cancelled / …; the same contract the old accounting module used
 * (app/old_data_for_report/services/LibisSalesRegisterWrapperService.php). The live dataset holds ~70,000 rows, so a call ALWAYS sends page / limit (1000 at most) and the
 * page asks for ONE PROJECT at a time. LIBIS knows only its own project code; the link to this system is the **Project Reference** (`statement_work_accomplishments.reference_number`,
 * typed with the MOA — shown as "Project Code" on the Merchandise Inventory page): it must be the LIBIS project code.
 *
 *   projects()                       — the Merchandise Inventory projects that have a Project Reference (the picker of the tab)
 *   salesRegister($code, $search, …) — the awarded rows of that project, GROUPED by common_code (one row per lot; "No. of accts" = the beneficiaries of the lot), paged here
 *
 * Auth: "Authorization: Bearer <LIBIS_API_KEY>" (the key lives in .env only). Never throws; returns ['success' => false, 'message' => …] when LIBIS cannot be reached.
 */
class LibisSalesService
{
    private const MAX_LIMIT  = 1000;
    private const MAX_PAGES  = 60;     // a safety stop: 60,000 rows of one project
    private const CACHE_SECS = 300;    // a project's rows are kept for 5 minutes (the endpoint takes seconds per page)

    private function config(): array
    {
        return [rtrim((string) App\Env('LIBIS_API_BASE', 'https://api.nhalibisproject.com/api/v1'), '/'), trim((string) App\Env('LIBIS_API_KEY', ''))];
    }

    /** One LIBIS request. Returns [json array|null, error message|null]. */
    private function request(array $query): array
    {
        [$base, $key] = $this->config();
        if ($key === '') {
            return [null, 'The LIBIS access key is not set (LIBIS_API_KEY in .env).'];
        }
        $ch = curl_init($base . '/fims/lot-sales?' . http_build_query($query));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $key],
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            return [null, 'LIBIS could not be reached' . ($err !== '' ? " ({$err})" : '') . '.'];
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            return [null, "LIBIS returned an unreadable response (HTTP {$http})."];
        }
        if ($http === 401 || $http === 403) {
            return [null, 'LIBIS refused the access key. Check LIBIS_API_KEY in .env.'];
        }
        if ($http >= 400) {
            return [null, (string) ($json['message'] ?? "LIBIS returned an error (HTTP {$http}).")];
        }

        return [$json, null];
    }

    /** The Merchandise Inventory projects of the tab's picker: [{ project_code (= the Project Reference), project_name, records, accounts[] }]. */
    public function projects(): array
    {
        try {
            $infra = new InfraIarService();
            $by    = [];
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    $ref = trim((string) ($r['reference_number'] ?? ''));
                    if ($ref === '') {
                        continue;
                    }
                    $by[$ref] ??= ['project_code' => $ref, 'project_name' => $r['project_name'] ?? '', 'records' => 0];
                    $by[$ref]['records']++;
                }
            }
            ksort($by, SORT_NATURAL | SORT_FLAG_CASE);

            return ['success' => true, 'data' => array_values($by)];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::projects ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the projects.'];
        }
    }

    /** Every AWARDED row of one project, grouped by common_code (cached for a few minutes). Returns [lots[], error|null]. */
    private function lots(string $projectCode): array
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fims_libis_' . md5($projectCode) . '.json';
        if (is_file($file) && (time() - (int) filemtime($file)) < self::CACHE_SECS) {
            $c = json_decode((string) @file_get_contents($file), true);
            if (is_array($c)) {
                return [$c, null];
            }
        }
        @set_time_limit(280);   // a big project is several pages of ~5 s each
        $awarded = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$json, $err] = $this->request(['page' => $page, 'limit' => self::MAX_LIMIT, 'project_code' => $projectCode]);
            if ($err !== null) {
                return [[], $err];
            }
            foreach ($json['data'] ?? [] as $r) {
                if (strtolower((string) ($r['status'] ?? '')) === 'awarded') {
                    $awarded[] = $r;
                }
            }
            if (empty($json['pagination']['has_more'])) {
                break;
            }
        }
        $lots = $this->group($awarded);
        @file_put_contents($file, json_encode($lots));

        return [$lots, null];
    }

    /** Every row of one project that carries an adjustment (cancelled, or with a price / area history), with its cancellation and history (cached for a few minutes). Returns [rows[], error|null]. */
    private function allRows(string $projectCode): array
    {
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fims_libis_adj_' . md5($projectCode) . '.json';
        if (is_file($file) && (time() - (int) filemtime($file)) < self::CACHE_SECS) {
            $c = json_decode((string) @file_get_contents($file), true);
            if (is_array($c)) {
                return [$c, null];
            }
        }
        @set_time_limit(280);
        $rows = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$json, $err] = $this->request(['page' => $page, 'limit' => self::MAX_LIMIT, 'project_code' => $projectCode]);
            if ($err !== null) {
                return [[], $err];
            }
            foreach ($json['data'] ?? [] as $r) {
                if (strtolower((string) ($r['status'] ?? '')) === 'cancelled' || !empty($r['price_area_changes'])) {
                    $rows[] = $r;
                }
            }
            if (empty($json['pagination']['has_more'])) {
                break;
            }
        }
        @file_put_contents($file, json_encode($rows));

        return [$rows, null];
    }

    /** The cost per sqm / unit of each project: [lower-case Project Reference => cost_per_unit] (the Merchandise Inventory records). */
    private function costMap(): array
    {
        $out = [];
        try {
            $infra = new InfraIarService();
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    $k = strtolower(trim((string) ($r['reference_number'] ?? '')));
                    if ($k !== '' && !isset($out[$k])) {
                        $out[$k] = (float) ($r['cost_per_unit'] ?? 0);
                    }
                }
            }
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::costMap ' . $e->getMessage());
        }

        return $out;
    }
    /** The adjustments (cancellations, price / area increases and decreases) derived from the LIBIS rows of a project or page: [{ date, common_code, awardee_name, lot, project_code, project_name, area_sqm, type, old_value, new_value, amount_delta, reference_no, remarks }]. */
    private function deriveAdjustments(array $raw, string $projectCode): array
    {
        $out = [];
        foreach ($raw as $r) {
            $code = (string) ($r['common_code'] ?? '');
            $lot  = trim((!empty($r['block']) ? 'Blk ' . $r['block'] : '') . (!empty($r['lot']) ? ' Lot ' . $r['lot'] : '')) ?: $code;
            $base = ['last_name' => $r['last_name'] ?? null, 'first_name' => $r['first_name'] ?? null, 'middle_name' => $r['middle_name'] ?? null, 'area_sqm' => $r['area_sqm'] ?? null, 'price_per_sqm' => $r['price_per_sqm'] ?? null, 'common_code' => $code, 'awardee_name' => $r['awardee_name'] ?? null, 'lot' => $lot, 'project_code' => $r['project_code'] ?? $projectCode, 'project_name' => $r['project_name'] ?? null];
            if (strtolower((string) ($r['status'] ?? '')) === 'cancelled') {
                $tsp   = (float) ($r['total_selling_price'] ?? 0);
                $out[] = $base + ['date' => !empty($r['cancelled_at']) ? substr((string) $r['cancelled_at'], 0, 10) : null, 'type' => 'CANCELLATION', 'old_value' => $tsp, 'new_value' => 0.0, 'amount_delta' => -$tsp,
                    'reference_no' => 'LIBIS-CANCEL-' . ($r['cancellation_id'] ?? $r['beneficiary_id'] ?? $code),
                    'remarks' => trim(implode(' — ', array_filter([$r['cancellation_reason'] ?? null, $r['remarks'] ?? null]))) ?: null];
            }
            $price = (float) ($r['total_selling_price'] ?? 0);
            $area  = (float) ($r['area_sqm'] ?? 0);
            foreach ($r['price_area_changes'] ?? [] as $i => $ch) {
                $id   = $ch['id'] ?? $i;
                $dt   = !empty($ch['inp_date']) ? substr((string) $ch['inp_date'], 0, 10) : null;
                $oldP = $ch['old_principal_amount'] ?? null;
                $oldA = $ch['old_area'] ?? null;
                if ($oldP !== null && (float) $oldP !== $price) {
                    $out[] = $base + ['date' => $dt, 'type' => $price >= (float) $oldP ? 'PRICE_INCREASE' : 'PRICE_DECREASE', 'old_value' => (float) $oldP, 'new_value' => $price, 'amount_delta' => $price - (float) $oldP, 'reference_no' => 'LIBIS-PRICE-' . $id, 'remarks' => $ch['remarks'] ?? null];
                }
                if ($oldA !== null && (float) $oldA !== $area) {
                    $out[] = $base + ['date' => $dt, 'type' => $area >= (float) $oldA ? 'AREA_INCREASE' : 'AREA_DECREASE', 'old_value' => (float) $oldA, 'new_value' => $area, 'amount_delta' => 0.0, 'reference_no' => 'LIBIS-AREA-' . $id, 'remarks' => $ch['remarks'] ?? null];
                }
            }
        }
        return $out;
    }

    /**
     * The SALES ADJUSTMENTS of one project, derived from LIBIS like the old module: CANCELLATION (a cancelled award: its total selling price goes back), PRICE_INCREASE / PRICE_DECREASE (a history entry whose old principal differs
     * from the current total selling price), AREA_INCREASE / AREA_DECREASE (a history entry whose old area differs from the current area — no peso delta of its own).
     * Returns { data: [{ date, common_code, awardee_name, lot, type, old_value, new_value, amount_delta, reference_no, remarks }], pagination, totals { adjustments, cancellations, price_changes, area_changes, amount_delta } }.
     */
    public function salesAdjustments(string $projectCode, string $type = '', string $search = '', int $page = 1, int $limit = 20): array
    {
        try {
            $projectCode = trim($projectCode);
            $browse      = $projectCode === '';   // no project code: LIBIS is browsed page by page (1,000 rows a page) — the adjustments found on the page
            $libisPages  = 1;
            $libisTotal  = 0;
            if ($browse) {
                [$json, $err] = $this->request(['page' => max(1, $page), 'limit' => self::MAX_LIMIT]);
                if ($err !== null) {
                    return ['success' => false, 'message' => $err];
                }
                $raw = array_values(array_filter(is_array($json['data'] ?? null) ? $json['data'] : [], fn ($r) => strtolower((string) ($r['status'] ?? '')) === 'cancelled' || !empty($r['price_area_changes'])));
                $libisPages = max(1, (int) ($json['pagination']['total_pages'] ?? 1));
                $libisTotal = (int) ($json['pagination']['total'] ?? 0);
            } else {
                [$raw, $err] = $this->allRows($projectCode);
                if ($err !== null) {
                    return ['success' => false, 'message' => $err];
                }
            }
            $out = $this->deriveAdjustments($raw, $projectCode);
            // a cancellation's AMOUNT: its selling price, else area × price per sqm, else area × the project's cost per sqm (LIBIS sends no price for a cancelled award)
            $costs = null;
            foreach ($out as &$x) {
                if ($x['type'] !== 'CANCELLATION') {
                    continue;
                }
                $ar = (float) ($x['area_sqm'] ?? 0);
                if ((float) $x['old_value'] > 0) {
                    $x['amount'] = (float) $x['old_value'];
                } elseif ($ar > 0 && (float) ($x['price_per_sqm'] ?? 0) > 0) {
                    $x['amount'] = round($ar * (float) $x['price_per_sqm'], 2);
                } else {
                    $costs ??= $this->costMap();
                    $x['amount'] = round($ar * (float) ($costs[strtolower(trim((string) $x['project_code']))] ?? 0), 2);
                }
                $x['amount_delta'] = -$x['amount'];
            }
            unset($x);
            // a cancellation already recorded (a JEV was made for it) no longer shows
            $done = $this->recordedMap(array_column(array_filter($out, fn ($x) => $x['type'] === 'CANCELLATION'), 'common_code'), 'SR-CANCELLATION');
            $out  = array_values(array_filter($out, fn ($x) => $x['type'] !== 'CANCELLATION' || !isset($done[(string) $x['common_code']])));
            if (trim($search) !== '') {
                $q   = mb_strtolower(trim($search));
                $out = array_values(array_filter($out, fn ($x) => str_contains(mb_strtolower(implode(' ', [$x['common_code'], $x['awardee_name'], $x['lot'], $x['reference_no'], $x['remarks']])), $q)));
            }
            // the cards count every type of the project / page (the type filter only narrows the list)
            $tot = ['adjustments' => count($out), 'cancellations' => 0, 'price_increases' => 0, 'price_decreases' => 0, 'area_increases' => 0, 'area_decreases' => 0, 'amount_delta' => 0.0];
            $key = ['CANCELLATION' => 'cancellations', 'PRICE_INCREASE' => 'price_increases', 'PRICE_DECREASE' => 'price_decreases', 'AREA_INCREASE' => 'area_increases', 'AREA_DECREASE' => 'area_decreases'];
            foreach ($out as $x) {
                $tot[$key[$x['type']]]++;
            }
            $type = strtoupper(trim($type));
            if ($type !== '') {
                $out = array_values(array_filter($out, fn ($x) => $x['type'] === $type));
            }
            usort($out, fn ($a, $b) => strcmp((string) $b['date'], (string) $a['date']));
            foreach ($out as $x) {
                $tot['amount_delta'] += (float) $x['amount_delta'];
            }
            $tot['amount_delta'] = round($tot['amount_delta'], 2);
            $limit = max(1, min(200, $limit));
            $page  = max(1, $page);
            $n     = count($out);
            if ($browse) {   // the whole LIBIS page is shown; its page number is the page of the list
                return ['success' => true, 'source' => 'LIBIS', 'browse' => true, 'data' => $out,
                    'pagination' => ['total' => $n, 'per_page' => self::MAX_LIMIT, 'current_page' => $page, 'last_page' => $libisPages, 'libis_total' => $libisTotal], 'totals' => $tot];
            }

            return ['success' => true, 'source' => 'LIBIS', 'data' => array_slice($out, ($page - 1) * $limit, $limit),
                'pagination' => ['total' => $n, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($n / $limit))], 'totals' => $tot];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::salesAdjustments ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Sales Adjustments.'];
        }
    }
    /** The common codes (of those given) that are already recorded in fims.merchandise_inventory: [common_code => true]. */
    private function recordedMap(array $codes, string $type = 'SR-AWARDED'): array
    {
        $codes = array_values(array_unique(array_filter(array_map('strval', $codes), fn ($c) => $c !== '')));
        if (!$codes) {
            return [];
        }
        $out = [];
        $in  = implode(',', array_map(fn ($c) => App\QuotedValue($c, App\DataType::STRING, 'DB'), $codes));
        foreach (App\ExecuteRows("SELECT DISTINCT c.code AS common_code FROM fims.merchandise_inventory m, jsonb_array_elements_text(m.common_codes) AS c(code) WHERE m.type_of_merchandise = " . App\QuotedValue($type, App\DataType::STRING, 'DB') . " AND c.code IN ({$in})", 'DB') ?: [] as $r) {
            $out[(string) $r['common_code']] = true;
        }

        return $out;
    }

    /** The rows WITHOUT the lots already recorded (their common codes are in fims.merchandise_inventory): a recorded lot no longer shows in the list. */
    private function hideRecorded(array $rows): array
    {
        $map = $this->recordedMap(array_column($rows, 'common_code'));

        return array_values(array_filter($rows, fn ($r) => !isset($map[(string) ($r['common_code'] ?? '')])));
    }

    private function ok($v): bool
    {
        return $v !== null && $v !== '' && is_numeric($v) && (float) $v > 0;
    }

    /**
     * The lots behind the selected rows, read AGAIN from LIBIS (never taken from the browser): the project's cached awarded rows when the project is known, else the lot's own rows by common_code.
     * $items = [{ common_code, project_code? }]. Returns [lots[] (ready for take-up: area, price per sqm and total selling price present, not recorded yet), already, loss, failed[]].
     */
    private function resolveLots(array $items): array
    {
        $items   = array_slice(array_values(array_filter($items, 'is_array')), 0, 500);
        $codes   = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) ($i['common_code'] ?? '')), $items), fn ($c) => $c !== '')));
        $already = $this->recordedMap($codes);
        $byProj  = [];
        $lots    = [];
        $seen    = [];
        $nAlready = 0;
        $loss     = 0;
        $failed   = [];
        foreach ($items as $i) {
            $code = trim((string) ($i['common_code'] ?? ''));
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            if (isset($already[$code])) {
                ++$nAlready;
                continue;
            }
            $pc  = trim((string) ($i['project_code'] ?? ''));
            $lot = null;
            if ($pc !== '') {
                if (!isset($byProj[$pc])) {
                    [$all] = $this->lots($pc);
                    $byProj[$pc] = array_column($all, null, 'common_code');
                }
                $lot = $byProj[$pc][$code] ?? null;
            }
            if (!$lot) {
                [$json, $err] = $this->request(['page' => 1, 'limit' => self::MAX_LIMIT, 'common_code' => $code]);
                $rows = $err === null ? array_values(array_filter(is_array($json['data'] ?? null) ? $json['data'] : [], fn ($r) => strtolower((string) ($r['status'] ?? '')) === 'awarded')) : [];
                $lot  = $rows ? ($this->group($rows)[0] ?? null) : null;
            }
            if (!$lot) {
                $failed[] = $code;
                continue;
            }
            if (!$this->ok($lot['area_sqm'] ?? null) || !$this->ok($lot['price_per_sqm'] ?? null) || !$this->ok($lot['total_selling_price'] ?? null)) {
                ++$loss;   // "Loss": not ready for take-up
                continue;
            }
            $lots[] = $lot;
        }

        return [$lots, $nAlready, $loss, $failed];
    }

    private function totalsOf(array $lots): array
    {
        $t = ['lots' => count($lots), 'accounts' => 0, 'area_sqm' => 0.0, 'total_selling_price' => 0.0];
        foreach ($lots as $l) {
            $t['accounts']            += (int) ($l['no_of_accounts'] ?? 1);
            $t['area_sqm']            += (float) $l['area_sqm'];
            $t['total_selling_price'] += (float) $l['total_selling_price'];
        }
        $t['area_sqm'] = round($t['area_sqm'], 2);
        $t['total_selling_price'] = round($t['total_selling_price'], 2);

        return $t;
    }

    /** "Cost of Sales: 42 accounts; 849 sq. m." — the totals of the awards (the area without trailing zeros). */
    private function costOfSalesParticulars(array $t): string
    {
        $area = rtrim(rtrim(number_format((float) $t['area_sqm'], 2, '.', ','), '0'), '.');

        return 'Cost of Sales: ' . (int) $t['accounts'] . ' account' . ((int) $t['accounts'] === 1 ? '' : 's') . '; ' . $area . ' sq. m.';
    }

    /** The Merchandise Inventory accounts the Credit may be: [{ account_code, account_title }]. */
    private function creditOptions(): array
    {
        $in = implode(',', array_map(fn ($c) => App\QuotedValue($c, App\DataType::STRING, 'DB'), InfraIarService::MI_ACCOUNTS));

        return App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ({$in}) ORDER BY account_code", 'DB') ?: [];
    }

    // ═════════ SALES ADJUSTMENT → record the CANCELLATIONS (Debit the project's Completed Development for Sale account, Credit the accounts the user chooses) ═════════

    /** The cancelled awards that have NO amount (no price from LIBIS and the project has no cost per sqm): their common codes. */
    private function noAmount(array $lots): array
    {
        return array_values(array_map(fn ($l) => (string) $l['common_code'], array_filter($lots, fn ($l) => (float) ($l['amount'] ?? 0) <= 0)));
    }

    private function noAmountMessage(array $codes): string
    {
        return 'There is no cancellation amount for ' . implode(', ', $codes) . '.';
    }
    /** The cancelled awards behind the selected rows, read AGAIN from LIBIS: [lots[], projectCode, error|null, warning]. All the awards must belong to ONE project. */
    private function cancelLots(array $items): array
    {
        $items = array_values(array_filter($items, 'is_array'));
        $codes = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) ($i['common_code'] ?? '')), $items), fn ($c) => $c !== '')));
        if (!$codes) {
            return [[], '', 'Select the cancellations to record.', false];
        }
        $projects = array_values(array_unique(array_filter(array_map(fn ($i) => trim((string) ($i['project_code'] ?? '')), $items), fn ($c) => $c !== '')));
        if (count($projects) !== 1) {
            return [[], '', 'Select the cancellations of ONE project only: the JEV is made for a single project' . ($projects ? ' (selected: ' . implode(', ', $projects) . ')' : '') . '.', true];
        }
        [$raw, $err] = $this->allRows($projects[0]);
        if ($err !== null) {
            return [[], $projects[0], $err, false];
        }
        $done = $this->recordedMap($codes, 'SR-CANCELLATION');
        $lots = [];
        foreach ($this->deriveAdjustments($raw, $projects[0]) as $x) {
            if ($x['type'] === 'CANCELLATION' && in_array((string) $x['common_code'], $codes, true) && !isset($done[(string) $x['common_code']]) && !isset($lots[(string) $x['common_code']])) {
                $lots[(string) $x['common_code']] = $x;
            }
        }
        if (!$lots) {
            return [[], $projects[0], 'None of the selected cancellations can be recorded (not cancelled in LIBIS, or already recorded).', false];
        }

        return [array_values($lots), $projects[0], null, false];
    }

    /**
     * The totals of the cancelled awards. The amount of an award = its total selling price; LIBIS returns a cancelled award WITHOUT a price (the lot is released), so then its area × price per sqm,
     * and without that its area × the COST PER SQM of the project (its Merchandise Inventory record) — the cost at which the lot is returned to the inventory. Each lot gets 'amount' and 'basis'.
     */
    private function cancelTotals(array &$lots, ?array $match = null): array
    {
        $cost = (float) ($match[1]['cost_per_unit'] ?? 0);
        $t    = ['lots' => count($lots), 'accounts' => count($lots), 'area_sqm' => 0.0, 'total_selling_price' => 0.0, 'basis' => []];
        foreach ($lots as &$l) {
            $area = (float) ($l['area_sqm'] ?? 0);
            if ((float) ($l['old_value'] ?? 0) > 0) {
                $l['amount'] = (float) $l['old_value'];
                $l['basis']  = 'selling price';
            } elseif ($area > 0 && (float) ($l['price_per_sqm'] ?? 0) > 0) {
                $l['amount'] = round($area * (float) $l['price_per_sqm'], 2);
                $l['basis']  = 'selling price';
            } else {
                $l['amount'] = round($area * $cost, 2);
                $l['basis']  = 'cost per sqm';
            }
            $t['basis'][$l['basis']] = true;
            $t['area_sqm']            += $area;
            $t['total_selling_price'] += (float) $l['amount'];
        }
        unset($l);
        $t['area_sqm']            = round($t['area_sqm'], 2);
        $t['total_selling_price'] = round($t['total_selling_price'], 2);
        $t['basis']               = array_keys($t['basis']);
        $t['cost_per_sqm']        = $cost;

        return $t;
    }
    /** "Record selected cancellations" (1): the pro-forma JEV window. body { items: [{ common_code, project_code }] } → { data: { lots, total, particulars, debit {account_code, account_title}, project, books } } */
    public function cancellationProforma(array $items): array
    {
        try {
            [$lots, $project, $err, $warning] = $this->cancelLots($items);
            if ($err !== null) {
                return ['success' => false, 'warning' => $warning, 'message' => $err];
            }
            if ($miss = $this->unmatchedCodes($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->unmatchedMessage($miss)];
            }
            $match   = $this->matchRecord($lots);
            $t       = $this->cancelTotals($lots, $match);
            $debit   = $match[0] ?? InfraIarService::MI_ACCOUNTS[0];
            $options = $this->creditOptions();
            $row     = $match[1] ?? null;
            $bookId  = null;
            if ($row && trim((string) ($row['book_name'] ?? '')) !== '') {
                $bookId = App\ExecuteScalar('SELECT book_id FROM fims.books WHERE name = ' . App\QuotedValue((string) $row['book_name'], App\DataType::STRING, 'DB') . ' LIMIT 1', 'DB') ?: null;
            }
            $name = (string) ($row['project_name'] ?? ($lots[0]['project_name'] ?? ''));
            if ($none = $this->noAmount($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->noAmountMessage($none)];
            }

            return ['success' => true, 'data' => $t + [
                'particulars' => 'To cancel sales taken up for ' . $name . ' due to change of lot assignment',
                'debit'       => ['account_code' => $debit, 'account_title' => (string) (array_column($options, 'account_title', 'account_code')[$debit] ?? '')],
                'project'     => [
                    'name' => $name, 'code' => $row['reference_number'] ?? $project, 'region' => $row['requesting_office'] ?? null, 'category' => $row['category'] ?? null,
                    'book_id' => $bookId !== null ? (string) $bookId : null, 'book_name' => $row['book_name'] ?? null,
                ],
                'books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
            ]];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::cancellationProforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to prepare the pro-forma JEV.'];
        }
    }

    /**
     * Submits the cancellation pro-forma. body { items[], book_id, particulars?, credits:[{account_code, amount}] }: Debit = the project's Completed Development for Sale account for the TOTAL of the cancelled awards
     * (fixed), Credit = the accounts the user chooses (they must add up to it). The JEV is created standalone and sent for approval; ONE row is saved in fims.merchandise_inventory — type 'SR-CANCELLATION', the totals and the common codes.
     */
    public function recordCancellation(array $body, ?int $userId = null): array
    {
        try {
            [$lots, $project, $err, $warning] = $this->cancelLots(is_array($body['items'] ?? null) ? $body['items'] : []);
            if ($err !== null) {
                return ['success' => false, 'warning' => $warning, 'message' => $err];
            }
            if ($miss = $this->unmatchedCodes($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->unmatchedMessage($miss)];
            }
            $match = $this->matchRecord($lots);
            $t     = $this->cancelTotals($lots, $match);
            $debit = $match[0] ?? InfraIarService::MI_ACCOUNTS[0];   // fixed: the project's account
            if ($none = $this->noAmount($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->noAmountMessage($none)];
            }
            $book  = (int) ($body['book_id'] ?? 0);
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            $credits = [];
            $sum     = 0.0;
            foreach (is_array($body['credits'] ?? null) ? $body['credits'] : [] as $d) {
                $code = trim((string) ($d['account_code'] ?? ''));
                $amt  = is_numeric($d['amount'] ?? null) ? round((float) $d['amount'], 2) : 0.0;
                if ($code === '' && $amt <= 0) {
                    continue;
                }
                if ($code === '' || $amt <= 0) {
                    return ['success' => false, 'message' => 'Every credit needs an account and an amount greater than 0.'];
                }
                $credits[] = ['account_code' => $code, 'debit' => 0, 'credit' => $amt];
                $sum      += $amt;
            }
            if (!$credits) {
                return ['success' => false, 'message' => 'Enter the credit account(s).'];
            }
            if (abs(round($sum, 2) - $t['total_selling_price']) >= 0.005) {
                return ['success' => false, 'message' => 'The credits (' . number_format($sum, 2) . ') must equal the total (' . number_format($t['total_selling_price'], 2) . ').'];
            }
            $name        = (string) ($match[1]['project_name'] ?? ($lots[0]['project_name'] ?? ''));
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : 'To cancel sales taken up for ' . $name . ' due to change of lot assignment';
            $voucher = new DisbursementVoucherService();
            $jev     = $voucher->createStandaloneJev([
                'jev_date' => date('Y-m-d'), 'book_id' => $book, 'particulars' => $particulars,
                'lines'    => array_merge([['account_code' => $debit, 'debit' => $t['total_selling_price'], 'credit' => 0]], $credits),
            ], (int) $userId);
            if (empty($jev['success'])) {
                return $jev;
            }
            $jevId = (int) $jev['data']['jev_id'];
            // every line carries the project's original project code and its responsibility center (like the Sales Register JEV)
            $code = trim((string) ($match[1]['project_code'] ?? ''));
            $rc   = null;
            if ($match && !empty($match[1]['swa_id'])) {
                $rc = App\ExecuteScalar("SELECT l.rc_id FROM fims.statement_work_accomplishments s JOIN fims.journal_entry_voucher_lines l ON l.jev_id = NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int AND l.rc_id IS NOT NULL WHERE s.swa_id = " . (int) $match[1]['swa_id'] . ' LIMIT 1', 'DB') ?: null;
            }
            if ($code !== '' || $rc) {
                App\Execute('UPDATE fims.journal_entry_voucher_lines SET project_code = ' . ($code !== '' ? App\QuotedValue($code, App\DataType::STRING, 'DB') : 'project_code') . ', rc_id = ' . ($rc ? App\QuotedValue((string) $rc, App\DataType::STRING, 'DB') : 'rc_id') . " WHERE jev_id = {$jevId}", 'DB');
            }
            $sub   = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', (int) $userId);
            $by    = $userId ? (int) $userId : 'NULL';
            $codes = array_values(array_map(fn ($l) => (string) $l['common_code'], $lots));
            App\Execute(
                'INSERT INTO fims.merchandise_inventory (type_of_merchandise, total_no_accounts, total_area, total_selling_price, common_codes, swa_id, project_code, jev_id, recorded_by) VALUES ('
                . App\QuotedValue('SR-CANCELLATION', App\DataType::STRING, 'DB') . ', ' . (int) $t['accounts'] . ', ' . $t['area_sqm'] . ', ' . $t['total_selling_price'] . ', '
                . App\QuotedValue(json_encode($codes, JSON_UNESCAPED_UNICODE), App\DataType::STRING, 'DB') . '::jsonb, ' . ($match && !empty($match[1]['swa_id']) ? (int) $match[1]['swa_id'] : 'NULL') . ', '
                . App\QuotedValue($project, App\DataType::STRING, 'DB') . ", {$jevId}, {$by})",
                'DB'
            );
            $n      = count($codes);
            $status = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';

            return ['success' => true, 'message' => $n . ' cancellation' . ($n === 1 ? '' : 's') . ' recorded.', 'data' => ['jev_id' => $jevId, 'jev_no' => $jev['data']['jev_no'], 'jev_status' => $status, 'recorded' => $n]];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::recordCancellation ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to record the cancellations.'];
        }
    }
    /** The Project Codes of the awards that match NO Merchandise Inventory record (no project has that Project Reference): they cannot be recorded. Returns the list of unmatched codes ([] = all matched). */
    private function unmatchedCodes(array $lots): array
    {
        $codes = array_values(array_unique(array_filter(array_map(fn ($l) => trim((string) ($l['project_code'] ?? '')), $lots), fn ($c) => $c !== '')));
        $known = [];
        try {
            $infra = new InfraIarService();
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    $known[strtolower(trim((string) ($r['reference_number'] ?? '')))] = true;
                }
            }
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::unmatchedCodes ' . $e->getMessage());
        }

        return array_values(array_filter($codes, fn ($c) => !isset($known[strtolower($c)])));
    }

    private function unmatchedMessage(array $codes): string
    {
        return 'The Project Code ' . implode(', ', $codes) . ' does not exist in the Merchandise Inventory.';
    }
    /**
     * The awards cannot take more than the project has: the Area / Units of the project (its Merchandise Inventory record) less what the Sales Register already took (the awards recorded, less the cancellations).
     * Returns the warning text when the selected awards (their total area) exceed what is left, null when they fit (or the project / its area is unknown).
     */
    private function capacityOf(?array $match): ?array
    {
        $swa  = (int) ($match[1]['swa_id'] ?? 0);
        $area = (float) ($match[1]['total_land_area'] ?? 0);
        if ($swa <= 0 || $area <= 0) {
            return null;
        }
        $recorded = (float) App\ExecuteScalar("SELECT COALESCE(SUM(CASE WHEN type_of_merchandise = 'SR-CANCELLATION' THEN -total_area ELSE total_area END), 0) FROM fims.merchandise_inventory WHERE swa_id = {$swa} AND type_of_merchandise IN ('SR-AWARDED', 'SR-CANCELLATION')", 'DB');

        return ['name' => (string) ($match[1]['project_name'] ?? 'the project'), 'area' => round($area, 2), 'recorded' => round($recorded, 2), 'remaining' => round($area - $recorded, 2),
                'amount_left' => round((float) ($match[1]['total_amount'] ?? 0), 2), 'cost_per_unit' => round((float) ($match[1]['cost_per_unit'] ?? 0), 2)];   // the Total Amount left (the list's balance) and the cost per sqm
    }

    private function exceedsCapacity(?array $match, array $t): ?string
    {
        $c = $this->capacityOf($match);
        if (!$c) {
            return null;
        }
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
        $m = fn ($v) => '₱' . number_format((float) $v, 2, '.', ',');
        if ((float) $t['area_sqm'] > $c['remaining'] + 0.004) {
            return 'The selected awards (' . $n($t['area_sqm']) . ' sq. m.) exceed the Area / Units left of ' . $c['name'] . ': ' . $n(max(0, $c['remaining'])) . ' of ' . $n($c['area'])
                . ' (' . $n($c['recorded']) . ' already recorded to the Sales Register). Select fewer awards.';
        }
        // the cost taken from the project (area x cost per sqm) cannot be more than the Total Amount it has left
        $cost = round((float) $t['area_sqm'] * $c['cost_per_unit'], 2);
        if ($cost > 0 && $cost > $c['amount_left'] + 0.005) {
            return 'The cost of the selected awards (' . $m($cost) . ' = ' . $n($t['area_sqm']) . ' sq. m. x ' . $m($c['cost_per_unit']) . ') exceeds the Total Amount left of ' . $c['name'] . ': ' . $m($c['amount_left']) . '. Select fewer awards.';
        }

        return null;
    }
    /** The Merchandise Inventory record (Completed Development for Sale - Land / Building) of the awards' project, found through its Project Reference: [account, row] or null. */
    private function matchRecord(array $lots): ?array
    {
        try {
            $infra = new InfraIarService();
            $codes = array_values(array_unique(array_filter(array_map(fn ($l) => strtolower(trim((string) ($l['project_code'] ?? ''))), $lots))));
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    if (in_array(strtolower(trim((string) ($r['reference_number'] ?? ''))), $codes, true)) {
                        return [$acct, $r];
                    }
                }
            }
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::matchRecord ' . $e->getMessage());
        }

        return null;
    }
    /**
     * "Record selected awards to Sales Register" → the pro-forma JEV window: POST /libis-sales/proforma { items:[{common_code, project_code?}] } →
     * { lots, accounts, area_sqm, total_selling_price, particulars ("Cost of Sales: 42 accounts; 849 sq. m."), credit {account_code, account_title}, credit_options[], books[], skipped {already, loss, failed[]} }.
     * The Credit is the Merchandise Inventory account of the project (Completed Development for Sale - Land / Building) for the TOTAL SELLING PRICE; the Debits are entered by the user.
     */
    public function proforma(array $items): array
    {
        try {
            if (!$items) {
                return ['success' => false, 'message' => 'Select the awards to record.'];
            }
            [$lots, $already, $loss, $failed] = $this->resolveLots($items);
            $skipped = ['already' => $already, 'loss' => $loss, 'failed' => $failed];
            if (!$lots) {
                $why = [];
                if ($loss) {
                    $why[] = $loss . ' Loss (area, price per sqm or total selling price missing)';
                }
                if ($already) {
                    $why[] = $already . ' already recorded';
                }
                if ($failed) {
                    $why[] = count($failed) . ' not found in LIBIS';
                }

                return ['success' => false, 'message' => 'None of the selected awards can be recorded' . ($why ? ': ' . implode(', ', $why) . '.' : '.'), 'data' => ['skipped' => $skipped]];
            }
            if ($miss = $this->unmatchedCodes($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->unmatchedMessage($miss), 'data' => ['skipped' => $skipped]];
            }
            $t       = $this->totalsOf($lots);
            $options = $this->creditOptions();
            $match   = $this->matchRecord($lots);
            if ($over = $this->exceedsCapacity($match, $t)) {
                return ['success' => false, 'warning' => true, 'message' => $over, 'data' => ['skipped' => $skipped]];
            }
            $credit  = $match[0] ?? ($options[0]['account_code'] ?? InfraIarService::MI_ACCOUNTS[0]);
            // the project the awards belong to: its Name / Project Code / Regional Office-District Office / Book of Accounts come from its Merchandise Inventory record (the development land) — read-only on the window;
            // without such a record the project is only what LIBIS says and the book is chosen
            $row     = $match[1] ?? null;
            $bookId  = null;
            if ($row && trim((string) ($row['book_name'] ?? '')) !== '') {
                $bookId = App\ExecuteScalar('SELECT book_id FROM fims.books WHERE name = ' . App\QuotedValue((string) $row['book_name'], App\DataType::STRING, 'DB') . ' LIMIT 1', 'DB') ?: null;
            }
            $projects = count(array_unique(array_filter(array_map(fn ($l) => (string) ($l['project_code'] ?? ''), $lots))));
            $project  = [
                'found'  => (bool) $row, 'projects' => $projects,
                'name'   => $row ? ($row['project_name'] ?? null) : ($lots[0]['project_name'] ?? null),
                'code'   => $row ? ($row['reference_number'] ?? null) : ($lots[0]['project_code'] ?? null),
                'region' => $row ? ($row['requesting_office'] ?? null) : null,
                'book_id' => $bookId !== null ? (string) $bookId : null, 'book_name' => $row ? ($row['book_name'] ?? null) : null,
                // the figures of the development land / building (the Merchandise Inventory list): Area / Units, Total Amount, Cost Per Sqm / Unit
                'category' => $row ? ($row['category'] ?? null) : null, 'area' => $row ? ($row['total_land_area'] ?? null) : null,
                'total_amount' => $row ? ($row['total_amount'] ?? null) : null, 'cost_per_unit' => $row ? ($row['cost_per_unit'] ?? null) : null,
            ];

            // the entries: Debit 1-03-01-270 Installment Sales Receivable (the total selling price); Credit the project's Completed Development for Sale account (the area x the Cost Per Sqm / Unit);
            // Credit 4-02-02-160 Sales Revenue (the difference). The user can change every account and amount.
            $cost    = round((float) $t['area_sqm'] * (float) ($project['cost_per_unit'] ?? 0), 2);
            $revenue = round((float) $t['total_selling_price'] - $cost, 2);
            $titles  = [];
            foreach (App\ExecuteRows("SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN ('1-03-01-270', '4-02-02-160')", 'DB') ?: [] as $a) {
                $titles[$a['account_code']] = $a['account_title'];
            }
            $lines = [['account_code' => '1-03-01-270', 'account_title' => $titles['1-03-01-270'] ?? 'Installment Sales Receivable', 'debit' => (float) $t['total_selling_price'], 'credit' => 0]];
            if ($cost > 0) {
                $lines[] = ['account_code' => $credit, 'account_title' => (string) (array_column($options, 'account_title', 'account_code')[$credit] ?? ''), 'debit' => 0, 'credit' => $cost];
            }
            if ($revenue > 0) {
                $lines[] = ['account_code' => '4-02-02-160', 'account_title' => $titles['4-02-02-160'] ?? 'Sales Revenue', 'debit' => 0, 'credit' => $revenue];
            } elseif ($revenue < 0) {
                $lines[] = ['account_code' => '4-02-02-160', 'account_title' => $titles['4-02-02-160'] ?? 'Sales Revenue', 'debit' => abs($revenue), 'credit' => 0];
            }

            return ['success' => true, 'data' => $t + [
                'lines' => $lines, 'cost' => $cost, 'revenue' => $revenue,
                'particulars' => $this->costOfSalesParticulars($t),
                'credit' => ['account_code' => $credit, 'account_title' => (string) (array_column($options, 'account_title', 'account_code')[$credit] ?? '')],
                'credit_options' => $options, 'project' => $project,
                'books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
                'skipped' => $skipped,
            ]];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::proforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to prepare the pro-forma JEV.'];
        }
    }

    /**
     * Submits the pro-forma and records the awards. body { items[], book_id, particulars?, credit_account, debits:[{account_code, amount}] }:
     * Credit = the Merchandise Inventory account for the TOTAL SELLING PRICE of the awards (worked out here from LIBIS), Debit = the user's accounts, which must add up to it.
     * The JEV is created standalone and sent for approval; then ONE row is saved in fims.merchandise_inventory — type 'SR-AWARDED', the totals (accounts, area, total selling price) and the common codes (JSONB),
     * which keep the lots out of the list (+ the JEV). Returns { success, message, data: { jev_id, jev_no, recorded, skipped } }.
     */
    public function record(array $body, ?int $userId = null): array
    {
        try {
            $items = is_array($body['items'] ?? null) ? $body['items'] : [];
            if (!$items) {
                return ['success' => false, 'message' => 'Select the awards to record.'];
            }
            [$lots, $nAlready, $nLoss, $failed] = $this->resolveLots($items);
            if (!$lots) {
                return ['success' => false, 'message' => 'None of the selected awards can be recorded (already recorded, Loss, or not found in LIBIS).'];
            }
            $skipped = ['already' => $nAlready, 'loss' => $nLoss, 'failed' => $failed];
            if ($miss = $this->unmatchedCodes($lots)) {
                return ['success' => false, 'warning' => true, 'message' => $this->unmatchedMessage($miss)];
            }
            $fixed = $this->matchRecord($lots);   // the Credit is fixed: the account of the project (its Merchandise Inventory record) — only the Debit is entered by the user
            if ($fixed) {
                $body['credit_account'] = $fixed[0];
            }
            $t       = $this->totalsOf($lots);
            $credit  = trim((string) ($body['credit_account'] ?? ''));
            $entries = is_array($body['entries'] ?? null) ? $body['entries'] : null;   // the entries as the user set them: any account and amount, Debit = Credit
            if ($over = $this->exceedsCapacity($fixed, $t)) {
                return ['success' => false, 'warning' => true, 'message' => $over];
            }
            if ($entries === null && !in_array($credit, InfraIarService::MI_ACCOUNTS, true)) {
                return ['success' => false, 'message' => 'The Credit must be a Completed Development for Sale account.'];
            }
            $book = (int) ($body['book_id'] ?? 0);
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            $lines = [];
            if ($entries !== null) {
                $dr = $cr = 0.0;
                foreach ($entries as $e) {
                    $code = trim((string) ($e['account_code'] ?? ''));
                    $deb  = round((float) ($e['debit'] ?? 0), 2);
                    $crd  = round((float) ($e['credit'] ?? 0), 2);
                    if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                        continue;
                    }
                    if ($code === '' || $deb < 0 || $crd < 0 || ($deb > 0) === ($crd > 0)) {
                        return ['success' => false, 'message' => 'Every row needs an account and either a Debit or a Credit amount.'];
                    }
                    $lines[] = ['account_code' => $code, 'debit' => $deb, 'credit' => $crd];
                    $dr += $deb;
                    $cr += $crd;
                }
                if (!$lines || round($dr, 2) <= 0 || abs($dr - $cr) > 0.004) {
                    return ['success' => false, 'message' => 'The entries must have an amount and Debit and Credit must be equal.'];
                }
                $uniq  = array_values(array_unique(array_column($lines, 'account_code')));
                $valid = App\ExecuteRows('SELECT account_code FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = \'Active\' AND account_code IN (' . implode(',', array_map(fn ($c) => App\QuotedValue($c, App\DataType::STRING, 'DB'), $uniq)) . ')', 'DB') ?: [];
                if (count($valid) !== count($uniq)) {
                    return ['success' => false, 'message' => 'Choose an active posting account for every row.'];
                }
            }
            $debits = [];
            $sum    = 0.0;
            foreach (is_array($body['debits'] ?? null) ? $body['debits'] : [] as $d) {
                $code = trim((string) ($d['account_code'] ?? ''));
                $amt  = is_numeric($d['amount'] ?? null) ? round((float) $d['amount'], 2) : 0.0;
                if ($code === '' && $amt <= 0) {
                    continue;
                }
                if ($code === '' || $amt <= 0) {
                    return ['success' => false, 'message' => 'Every debit needs an account and an amount greater than 0.'];
                }
                $debits[] = ['account_code' => $code, 'debit' => $amt, 'credit' => 0];
                $sum     += $amt;
            }
            if ($entries === null && !$debits) {
                return ['success' => false, 'message' => 'Enter the debit account(s).'];
            }
            if ($entries === null && abs(round($sum, 2) - $t['total_selling_price']) >= 0.005) {
                return ['success' => false, 'message' => 'The debits (' . number_format($sum, 2) . ') must equal the total selling price (' . number_format($t['total_selling_price'], 2) . ').'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $this->costOfSalesParticulars($t);
            $voucher = new DisbursementVoucherService();
            $jev     = $voucher->createStandaloneJev([
                'jev_date' => date('Y-m-d'), 'book_id' => $book, 'particulars' => $particulars,
                'lines'    => $entries !== null ? $lines : array_merge($debits, [['account_code' => $credit, 'debit' => 0, 'credit' => $t['total_selling_price']]]),
            ], (int) $userId);
            if (empty($jev['success'])) {
                return $jev;
            }
            $jevId = (int) $jev['data']['jev_id'];
            // every line of the JEV carries the project's own Project Code and its responsibility center, so the General Ledger / Financial Schedules attribute it to the project
            $pm   = $this->matchRecord($lots);
            // the ORIGINAL project code of the project (the one on its recording / transfer JEVs, e.g. 2026-R03-100-0001-0002) — not the Project Reference (C92), which is only the link to LIBIS
            $code = trim((string) ($pm[1]['project_code'] ?? ''));
            $rc   = null;
            if ($pm && !empty($pm[1]['swa_id'])) {
                $rc = App\ExecuteScalar("SELECT l.rc_id FROM fims.statement_work_accomplishments s JOIN fims.journal_entry_voucher_lines l ON l.jev_id = NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int AND l.rc_id IS NOT NULL WHERE s.swa_id = " . (int) $pm[1]['swa_id'] . ' LIMIT 1', 'DB') ?: null;
            }
            if ($code !== '' || $rc) {
                App\Execute('UPDATE fims.journal_entry_voucher_lines SET project_code = ' . ($code !== '' ? App\QuotedValue($code, App\DataType::STRING, 'DB') : 'project_code') . ', rc_id = ' . ($rc ? App\QuotedValue((string) $rc, App\DataType::STRING, 'DB') : 'rc_id') . " WHERE jev_id = {$jevId}", 'DB');
            }
            $sub   = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', (int) $userId);

            // ONE row for this submission: only the TOTALS, the type of merchandise and the common codes (JSONB) — the codes keep these lots out of the list
            $by    = $userId ? (int) $userId : 'NULL';
            $mrec  = $this->matchRecord($lots);   // the development land / building record they are disposed from (its Ledger Card)
            $codes = array_values(array_map(fn ($l) => (string) $l['common_code'], $lots));
            // the Ledger Card's Cost of a batch = what the JEV credits to the inventory account (the area x the cost per sqm); without such a line, the total selling price (as before)
            $ledgerCost = round((float) $t['total_selling_price'], 2);
            if ($entries !== null) {
                $inv = 0.0;
                foreach ($lines as $l) {
                    if (in_array($l['account_code'], InfraIarService::MI_ACCOUNTS, true)) {
                        $inv += (float) $l['credit'] - (float) $l['debit'];
                    }
                }
                if ($inv > 0) {
                    $ledgerCost = round($inv, 2);
                }
            }
            App\Execute(
                'INSERT INTO fims.merchandise_inventory (type_of_merchandise, total_no_accounts, total_area, total_selling_price, common_codes, swa_id, project_code, jev_id, recorded_by) VALUES ('
                . App\QuotedValue('SR-AWARDED', App\DataType::STRING, 'DB') . ', ' . (int) $t['accounts'] . ', ' . round((float) $t['area_sqm'], 2) . ', ' . $ledgerCost . ', '
                . App\QuotedValue(json_encode($codes, JSON_UNESCAPED_UNICODE), App\DataType::STRING, 'DB') . '::jsonb, ' . ($mrec && !empty($mrec[1]['swa_id']) ? (int) $mrec[1]['swa_id'] : 'NULL') . ', '
                . App\QuotedValue((string) ($lots[0]['project_code'] ?? ''), App\DataType::STRING, 'DB') . ", {$jevId}, {$by})",
                'DB'
            );
            $rec = count($codes);
            $status = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';

            return ['success' => true, 'message' => $rec . ' award' . ($rec === 1 ? '' : 's') . ' recorded to the Sales Register.', 'data' => ['jev_id' => $jevId, 'jev_no' => $jev['data']['jev_no'], 'jev_status' => $status, 'recorded' => $rec, 'skipped' => $skipped]];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::record ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to record the awards.'];
        }
    }
    /** One row per lot (common_code): "No. of accts" = the beneficiary rows sharing it; "Multiple" when more than one. */
    private function group(array $rows): array
    {
        $by = [];
        foreach ($rows as $r) {
            $code = $r['common_code'] ?? null;
            if ($code !== null && $code !== '') {
                $by[$code][] = $r;
            }
        }
        $out = [];
        foreach ($by as $code => $g) {
            $f     = $g[0];
            $multi = count($g) > 1;
            $out[] = [
                'common_code' => $code, 'no_of_accounts' => count($g),
                'last_name'   => $multi ? 'Multiple' : ($f['last_name'] ?? null), 'first_name' => $multi ? null : ($f['first_name'] ?? null), 'middle_name' => $multi ? null : ($f['middle_name'] ?? null),
                'awardee_name' => $multi ? 'Multiple' : ($f['awardee_name'] ?? null),
                'awardees' => array_values(array_filter(array_map(fn ($r) => $r['awardee_name'] ?? null, $g))),
                'phase' => $f['phase'] ?? null, 'block' => $f['block'] ?? null, 'lot' => $f['lot'] ?? null,
                'area_sqm' => $f['area_sqm'] ?? null, 'price_per_sqm' => $f['price_per_sqm'] ?? null, 'total_selling_price' => $f['total_selling_price'] ?? null,
                'sales_report_no' => $f['sales_report_no'] ?? null, 'sales_register_date' => $f['sales_register_date'] ?? null, 'remarks' => $f['remarks'] ?? null,
                'project_code' => $f['project_code'] ?? null, 'project_name' => $f['project_name'] ?? null,
            ];
        }

        return $out;
    }

    /** One LIBIS row (a beneficiary) in the register's row shape. */
    private function row(array $f): array
    {
        return [
            'common_code' => $f['common_code'] ?? null, 'no_of_accounts' => 1, 'status' => $f['status'] ?? null,
            'last_name' => $f['last_name'] ?? null, 'first_name' => $f['first_name'] ?? null, 'middle_name' => $f['middle_name'] ?? null, 'awardee_name' => $f['awardee_name'] ?? null,
            'phase' => $f['phase'] ?? null, 'block' => $f['block'] ?? null, 'lot' => $f['lot'] ?? null,
            'area_sqm' => $f['area_sqm'] ?? null, 'price_per_sqm' => $f['price_per_sqm'] ?? null, 'total_selling_price' => $f['total_selling_price'] ?? null,
            'sales_report_no' => $f['sales_report_no'] ?? null, 'sales_register_date' => $f['sales_register_date'] ?? null, 'remarks' => $f['remarks'] ?? null,
            'project_code' => $f['project_code'] ?? null, 'project_name' => $f['project_name'] ?? null,
        ];
    }

    /** No project chosen: ONE page of LIBIS as it comes (GET /fims/lot-sales?page=&limit=) — every project, one row per beneficiary, with LIBIS's own total. */
    private function libisPage(int $page, int $limit): array
    {
        [$json, $err] = $this->request(['page' => $page, 'limit' => $limit]);
        if ($err !== null) {
            return ['success' => false, 'message' => $err];
        }
        $pg    = $json['pagination'] ?? [];
        $total = (int) ($pg['total'] ?? $json['total'] ?? 0);

        return [
            'success' => true, 'source' => 'LIBIS', 'mode' => 'page', 'data' => $this->hideRecorded(array_map(fn ($r) => $this->row($r), is_array($json['data'] ?? null) ? $json['data'] : [])),
            'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ($pg['total_pages'] ?? ceil($total / max(1, $limit))))],
            'totals' => null,
        ];
    }

    /**
     * The Sales Register: with a project — its AWARDED rows grouped by lot { data[lots], pagination, totals{lots, accounts, area_sqm, total_selling_price}, source }; without one — LIBIS's own pages (libisPage()).
     * $search matches the awardee, the lot (common code, phase / block / lot) and the sales report no.
     */
    public function salesRegister(string $projectCode, string $search = '', int $page = 1, int $limit = 20): array
    {
        try {
            $projectCode = trim($projectCode);
            if ($projectCode === '') {   // the project code must be entered first: nothing of LIBIS is listed without it
                return ['success' => false, 'message' => 'Enter the project code first.'];
            }
            [$lots, $err] = $this->lots($projectCode);
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            $lots = $this->hideRecorded($lots);   // recorded lots no longer show
            if (trim($search) !== '') {
                $q    = mb_strtolower(trim($search));
                $lots = array_values(array_filter($lots, fn ($l) => str_contains(mb_strtolower(implode(' ', [$l['awardee_name'], $l['common_code'], $l['phase'], $l['block'], $l['lot'], $l['sales_report_no'], $l['remarks']])), $q)));
            }
            // the lots READY for take-up (area, price per sqm and total selling price all present) that are not recorded yet: the page selects them when a project is chosen
            $ready    = [];
            foreach ($lots as $l) {
                $ok = fn ($v) => $v !== null && $v !== '' && is_numeric($v) && (float) $v > 0;
                if ($ok($l['area_sqm'] ?? null) && $ok($l['price_per_sqm'] ?? null) && $ok($l['total_selling_price'] ?? null)) {
                    $ready[] = $l['common_code'];
                }
            }
            $total = count($lots);
            $sum   = ['lots' => $total, 'accounts' => 0, 'area_sqm' => 0.0, 'total_selling_price' => 0.0];
            foreach ($lots as $l) {
                $sum['accounts']            += (int) $l['no_of_accounts'];
                $sum['area_sqm']            += (float) ($l['area_sqm'] ?? 0);
                $sum['total_selling_price'] += (float) ($l['total_selling_price'] ?? 0);
            }
            $limit = max(1, min(200, $limit));
            $page  = max(1, $page);

            return [
                'success' => true, 'source' => 'LIBIS', 'data' => array_slice($lots, ($page - 1) * $limit, $limit),
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit))],
                'ready_codes' => $ready,
                'capacity' => $this->capacityOf($this->matchRecord($lots)),   // what the project has left: the page does not let the awards go past it
                'lot_areas' => array_column(array_map(fn ($l) => ['k' => (string) $l['common_code'], 'v' => (float) ($l['area_sqm'] ?? 0)], $lots), 'v', 'k'),
                'totals' => ['lots' => $sum['lots'], 'accounts' => $sum['accounts'], 'area_sqm' => round($sum['area_sqm'], 2), 'total_selling_price' => round($sum['total_selling_price'], 2)],
            ];
        } catch (\Throwable $e) {
            App\LogError('LibisSalesService::salesRegister ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Sales Register.'];
        }
    }
}
