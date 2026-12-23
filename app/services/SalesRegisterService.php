<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * SalesRegisterService — the SALES REGISTER tab of the Merchandise Inventory page, fed by an EXCEL UPLOAD (LIBIS is no longer called).
 *
 * The monthly Sales Register workbook ("SALES REGISTER / FOR THE MONTH OF AUGUST 2026"; one sheet; per project row: PROJECT, SR REF. NO., DATE OF SALE, NO. OF ACCT., AREA,
 * Dr 1-03-01-270 Installment Sales Receivables, Cr 1-04-01-010-01 Land, Cr 1-04-01-010-02 Bldg., Cr 2-05-01-990-01 Deferred Gross Profit; region / district / TOTAL / SUB-TOTAL
 * rows are skipped) is uploaded and PARKED here, line by line, until the user creates the JEV:
 *
 *   fims.merchandise_inventory   type 'SALES_REGISTER' — ONE row per Excel line (no new table): total_no_accounts, total_area, total_selling_price (= Land + Bldg, the cost taken from the
 *                                project), project_code (the Project Code / Reference #), line_transaction JSONB (common_codes is a plain text, empty for the register rows; on the batch rows it is the SR numbers separated by commas) = [ { sr_ref, project, region, district, period 'YYYY-MM', sale_date,
 *                                receivable, land, bldg, deferred } ], jev_id NULL while PARKED. Creating the JEV fills jev_id (recorded).
 *   Create JEV                   — the lines ticked (one or several projects, each must exist in the Merchandise Inventory) → pro-forma Dr Installment Sales Receivable / Cr the Land / Building account
 *                                of the file / Cr Deferred Gross Profit (every row editable) → standalone JEV (sent for approval) + ONE 'SR-AWARDED' batch row (the Ledger Card, the Financial
 *                                Schedules and the Area / Amount left of the project read it, as before).
 */
class SalesRegisterService
{
    private const TYPES = ['SR' => 'SALES_REGISTER', 'CX' => 'SR-UPLOAD-CX', 'TSP' => 'SR-UPLOAD-TSP', 'ADJ' => 'SR-UPLOAD-ADJ', 'RB' => 'REBATES'];   // Sales Register / Cancellation of Sales / Change in TSP - Lot Area / other adjustment
    private string $kind = 'SR';
    private const DR_ACC = '1-03-01-270';
    private const DEFERRED = ['2-05-01-990-01', '2-05-01-990'];   // the file's account; the chart has only the parent when the sub-ledger was not created

    private function q($v): string
    {
        return App\QuotedValue((string) $v, App\DataType::STRING, 'DB');
    }

    private function setKind(string $k): void
    {
        $this->kind = isset(self::TYPES[strtoupper($k)]) ? strtoupper($k) : 'SR';
    }

    private function kindName(): string
    {
        return ['SR' => 'Sales Register', 'CX' => 'Cancellation of Sales', 'TSP' => 'Change in TSP / Lot Area', 'ADJ' => 'Other Adjustment', 'RB' => 'Rebates Transaction'][$this->kind];
    }

    private function type(): string
    {
        return self::TYPES[$this->kind];
    }

    /** TSP / ADJ: a flat table workbook (one row per lot) instead of the Sales Register layout. */
    private function flat(): bool
    {
        return in_array($this->kind, ['TSP', 'ADJ', 'RB'], true);
    }

    /** RB: the Rebates Transaction workbook (one row per project: DR 1/2 Amort Rebate + 20% Rebates, CR the receivables). Not matched to a Merchandise Inventory project. */
    private function rebate(): bool
    {
        return $this->kind === 'RB';
    }

    private const RB_COLS = ['amort', 'rebate20', 'lr_house', 'lr_lot', 'inst', 'lr_hml', 'lr_lot_caip'];   // DR 5-05-05-020-01, DR 5-05-05-020-02, CR 1-03-01-280 ×4 (Loans Receivable House AFP/PNP, Lot AFP/PNP, HML-CAIP, Lot-CAIP: ONE account), CR 1-03-01-270 (Installment Sales Receivable)

    /** The totals, the key and the entries of a rebate line from its amounts. Returns [line, error]. */
    private function rbBuild(array $l): array
    {
        $dr = round($l['amort'] + $l['rebate20'], 2);
        $cr = round($l['lr_house'] + $l['lr_lot'] + $l['inst'] + $l['lr_hml'] + $l['lr_lot_caip'], 2);
        $ref = $l['project_ref'] !== '' ? $l['project_ref'] : $l['project'];
        if ($l['project'] === '' && $l['project_ref'] === '') {
            return [$l, 'The project name or the project code is required.'];
        }
        if ($dr <= 0) {
            return [$l, $ref . ' has no rebate amount (1/2 Amort Rebate / 20% Rebates).'];
        }
        if (abs($dr - $cr) > 0.05) {
            return [$l, $ref . ' does not balance (Debit ' . number_format($dr, 2) . ' vs Credit ' . number_format($cr, 2) . ').'];
        }
        $l['sr_ref']       = $ref;
        $l['rebate_total'] = $dr;
        $l['area']         = 0;
        $l['key']          = strtolower($l['period'] . '|' . $l['project'] . '|' . $l['project_ref'] . '|' . $l['sale_date'] . '|' . number_format($dr, 2, '.', ''));
        $l['entries']      = array_values(array_filter([
            ['account_code' => '5-05-05-020-01', 'debit' => $l['amort'], 'credit' => 0], ['account_code' => '5-05-05-020-02', 'debit' => $l['rebate20'], 'credit' => 0],
            ['account_code' => '1-03-01-280', 'debit' => 0, 'credit' => round($l['lr_house'] + $l['lr_lot'] + $l['lr_hml'] + $l['lr_lot_caip'], 2)],   // the four Loans Receivable columns are ONE account
            ['account_code' => self::DR_ACC, 'debit' => 0, 'credit' => $l['inst']],
        ], fn ($e) => $e['debit'] > 0 || $e['credit'] > 0));

        return [$l, null];
    }

    /** A rebate line with the values the user edited in the preview → [line, error]. */
    private function applyEditRb(array $l, array $e): array
    {
        foreach (['project', 'project_ref', 'rc'] as $k) {
            if (array_key_exists($k, $e)) {
                $l[$k] = trim((string) $e[$k]);
            }
        }
        if (array_key_exists('sale_date', $e)) {
            $d = $this->date((string) $e['sale_date']);
            if ($d === null) {
                return [$l, 'The date of ' . ($l['project_ref'] ?: $l['project']) . ' is not a date.'];
            }
            $l['sale_date'] = $d;
        }
        if (array_key_exists('accounts', $e)) {
            $l['accounts'] = (int) round($this->num((string) $e['accounts']));
        }
        foreach (self::RB_COLS as $k) {
            if (array_key_exists($k, $e)) {
                $l[$k] = $this->num((string) $e[$k]);
            }
        }

        return $this->rbBuild($l);
    }

    /** The Rebates Transaction template: Reported Period (optional), Project Name, Project Code, Responsibility Center, Date, No. of Records, then DR 1/2 Amort Rebate 5-05-05-020-01, DR 20% Rebates 5-05-05-020-02,
     *  CR Loans Receivable House / Lot AFP/PNP, HML-CAIP, Lot-CAIP (all 1-03-01-280: added up as ONE account), Installment Sales Receivable 1-03-01-270. One row per project. */
    /** The Rebates Transaction workbook: EVERY sheet is one responsibility center (its title: NATIONAL HOUSING AUTHORITY / the responsibility center / Summary of Reports on Rebates Granted / For the month of …). */
    private function parseRebateBook(array $books): array
    {
        $lines = [];
        $skipped = [];
        $first = null;
        $okSheets = 0;
        foreach ($books as $b) {
            [$l, , $sk, $err] = $this->parseRebates($b['rows'], (string) $b['name']);
            if ($err !== null) {
                $first ??= "Sheet \"{$b['name']}\": " . $err;
                continue;
            }
            $okSheets++;
            $lines = array_merge($lines, $l);
            foreach ($sk as $m) {
                $skipped[] = count($books) > 1 ? "Sheet \"{$b['name']}\" " . lcfirst($m) : $m;
            }
        }
        if (!$okSheets) {
            return [[], '', [], $first ?? 'The file has no sheet.'];
        }
        $periods = array_values(array_unique(array_column($lines, 'period')));

        return [$lines, count($periods) === 1 ? $periods[0] : '', $skipped, null];
    }

    private function parseRebates(array $rows, string $sheetName = ''): array
    {
        $hdr = null;
        $two = false;
        foreach ($rows as $r => $cells) {
            if ($r > 12) {
                break;
            }
            $k = array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v)), $cells);
            if (in_array('PROJECTNAME', $k, true) && (in_array('PROJCODE', $k, true) || in_array('PROJECTCODE', $k, true))) {
                $hdr  = $r;
                $next = array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v)), $rows[$r + 1] ?? []);
                $two  = !array_filter($k, fn ($x) => str_contains($x, 'AMORT')) && array_filter($next, fn ($x) => str_contains($x, 'AMORT'));   // the amount labels are on the row under (the original report layout)
                if (!$two && !array_filter($k, fn ($x) => str_contains($x, 'AMORT'))) {
                    $hdr = null;
                }
                break;
            }
        }
        if ($hdr === null) {
            return [[], '', [], 'The file is not the Rebates Transaction template (a header row with Project Name, Project Code, Responsibility Center, Date, No. of Records and the rebate columns is expected).'];
        }
        $col = [];
        foreach ($rows[$hdr] as $c => $v) {
            $raw = strtoupper(trim((string) $v . ' ' . ($two ? (string) ($rows[$hdr + 1][$c] ?? '') : '')));
            $k   = preg_replace('/[^A-Z0-9]/', '', $raw);
            $key = null;
            if (str_contains($k, 'PERIOD')) {
                $key = 'period';
            } elseif ($k === 'PROJECTNAME' || $k === 'PROJECT') {
                $key = 'project';
            } elseif (str_contains($k, 'PROJECTCODE') || str_contains($k, 'PROJCODE') || str_contains($k, 'REFERENCE')) {
                $key = 'code';
            } elseif (str_contains($k, 'RESPONSIB')) {
                $key = 'rc';
            } elseif (str_contains($k, 'RECORDS')) {
                $key = 'records';
            } elseif ($k === 'DATE' || str_starts_with($k, 'DATEOF')) {
                $key = 'date';
            } elseif (str_contains($k, 'AMORT') || str_contains($raw, '5-05-05-020-01')) {
                $key = 'amort';
            } elseif (str_contains($k, '20REBATE') || str_contains($raw, '5-05-05-020-02')) {
                $key = 'rebate20';
            } elseif (str_contains($k, 'HOUSE')) {
                $key = 'lr_house';
            } elseif ((str_contains($k, 'RECEIVABLELOT') && !str_contains($k, 'CAIP')) || str_contains($k, 'LOTAFP')) {
                $key = 'lr_lot';
            } elseif (str_contains($k, 'INSTALLMENT')) {
                $key = 'inst';
            } elseif (str_contains($k, 'HML')) {
                $key = 'lr_hml';
            } elseif (str_contains($k, 'LOTCAIP')) {
                $key = 'lr_lot_caip';
            }
            if ($key !== null) {
                $col[$key] ??= $c;
            }
        }
        foreach (['project' => 'Project Name', 'date' => 'Date', 'amort' => '1/2 Amort Rebate', 'rebate20' => '20% Rebates'] as $k => $name) {
            if (!isset($col[$k])) {
                return [[], '', [], "The file has no \"{$name}\" column."];
            }
        }
        $get     = fn ($cells, $k) => isset($col[$k]) ? trim((string) ($cells[$col[$k]] ?? '')) : '';
        $lines   = [];
        $skipped = [];
        $titlePeriod = '';                                       // "For the month of August 2026" above the header
        $sheetRc     = '';                                       // the responsibility center: the title line of the sheet (NATIONAL HOUSING AUTHORITY / <the RC> / Summary of Reports on Rebates Granted / For the month of …)
        foreach ($rows as $r => $cells) {
            if ($r >= $hdr) {
                break;
            }
            if (preg_match('/FOR THE MONTH OF\s+([A-Z]+)\.?\s*,?\s*(\d{4})/', strtoupper(implode(' ', array_map('trim', $cells))), $m) && ($mo = date_parse('1 ' . ucfirst(strtolower($m[1])) . ' 2000')['month'] ?? false)) {
                $titlePeriod = sprintf('%04d-%02d', (int) $m[2], (int) $mo);
            }
            $t0 = trim((string) reset($cells));
            if ($sheetRc === '' && $t0 !== '' && !preg_match('/^NATIONAL HOUSING AUTHORITY$|SUMMARY OF|FOR THE MONTH|REBATES? GRANTED/i', $t0)) {
                $sheetRc = $t0;
            }
        }
        if ($sheetRc === '') {
            $sheetRc = $sheetName;                               // no title line: the name of the sheet
        }
        foreach ($rows as $r => $cells) {
            if ($r <= $hdr + ($two ? 1 : 0)) {
                continue;
            }
            $project = $get($cells, 'project');
            $code    = $get($cells, 'code');
            if ($project === '' && $code === '') {
                continue;
            }
            if (preg_match('/TOTAL\s*$/i', $project)) {
                continue;
            }
            $date = $this->date($get($cells, 'date'));
            if ($date === null && preg_match('/^([A-Za-z]+)\.?[-\s,]+(\d{2,4})$/', $get($cells, 'date'), $m)) {   // "Aug-26" / "August 2026"
                $mo   = date_parse('1 ' . substr($m[1], 0, 3) . ' 2000')['month'] ?? false;
                $yr   = strlen($m[2]) === 2 ? 2000 + (int) $m[2] : (int) $m[2];
                $date = $mo ? sprintf('%04d-%02d-01', $yr, (int) $mo) : null;
            }
            if ($date === null) {
                $skipped[] = "Row {$r}: the date of " . ($code ?: $project) . ' is not a date.';
                continue;
            }
            $p = $this->date($get($cells, 'period'));
            if ($p === null && preg_match('/^([A-Za-z]+)\.?,?\s+(\d{4})$/', $get($cells, 'period'), $m)) {
                $mo = date_parse('1 ' . substr($m[1], 0, 3) . ' 2000')['month'] ?? false;
                $p  = $mo ? sprintf('%04d-%02d-01', (int) $m[2], (int) $mo) : null;
            }
            $l = ['sr_ref' => '', 'project' => $project, 'project_ref' => $code, 'rc' => $get($cells, 'rc') !== '' ? $get($cells, 'rc') : $sheetRc, 'region' => '', 'district' => '', 'period' => $p !== null ? substr($p, 0, 7) : ($titlePeriod !== '' ? $titlePeriod : substr($date, 0, 7)), 'sale_date' => $date,
                  'accounts' => isset($col['records']) ? (int) round($this->num($get($cells, 'records'))) : 1];
            foreach (self::RB_COLS as $k) {
                $l[$k] = $this->num($get($cells, $k));
            }
            [$l, $err] = $this->rbBuild($l);
            if ($err !== null) {
                $skipped[] = "Row {$r}: " . $err;
                continue;
            }
            $lines[] = $l;
        }
        $periods = array_values(array_unique(array_column($lines, 'period')));

        return [$lines, count($periods) === 1 ? $periods[0] : '', $skipped, null];
    }

    /** A jsonb column as the driver returns it (a JSON string, or already an array) → array. */
    private function jarr($v): array
    {
        $a = is_string($v) ? json_decode($v, true) : $v;

        return is_array($a) ? $a : [];
    }

    private function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    }

    // ═══ Upload ════════════════════════════════════════════════════════════════════════════

    /** A parked line of the template with the values the user edited in the preview → [line, error]. The key and the entries are built again. */
    private function applyEdit(array $l, array $e): array
    {
        foreach (['project', 'project_ref', 'sr_ref', 'rc'] as $k) {
            if (array_key_exists($k, $e)) {
                $l[$k] = trim((string) $e[$k]);
            }
        }
        if (array_key_exists('sale_date', $e)) {
            $d = $this->date((string) $e['sale_date']);
            if ($d === null) {
                return [$l, 'The date of sale of ' . $l['sr_ref'] . ' is not a date.'];
            }
            $l['sale_date'] = $d;
        }
        foreach (['accounts' => 'int', 'area' => 'num', 'receivable' => 'num', 'land' => 'num', 'bldg' => 'num', 'deferred' => 'num'] as $k => $t) {
            if (array_key_exists($k, $e)) {
                $l[$k] = $t === 'int' ? (int) round($this->num((string) $e[$k])) : $this->num((string) $e[$k]);
            }
        }
        $ref = $l['sr_ref'] !== '' ? $l['sr_ref'] : '(no number)';
        if ($l['project'] === '' || $l['sr_ref'] === '') {
            return [$l, 'The project name and the Sales Register No. are required (' . $ref . ').'];
        }
        if ($l['receivable'] <= 0) {
            return [$l, $ref . ' has no Installment Sales Receivables amount.'];
        }
        if ($l['land'] > 0 && $l['bldg'] > 0) {
            return [$l, $ref . ' has both a Land and a Bldg. amount — a sale is either Land or Bldg.'];
        }
        if (abs($l['receivable'] - ($l['land'] + $l['bldg'] + $l['deferred'])) > 0.05) {
            return [$l, $ref . ' does not balance (Debit ' . number_format($l['receivable'], 2) . ' vs Credit ' . number_format($l['land'] + $l['bldg'] + $l['deferred'], 2) . ').'];
        }
        $def         = $this->deferredCode();
        $l['key']    = strtolower($l['period'] . '|' . $l['project'] . '|' . $l['sr_ref'] . '|' . $l['sale_date']);
        $l['entries'] = array_values(array_filter([
            ['account_code' => self::DR_ACC, 'debit' => $l['receivable'], 'credit' => 0], ['account_code' => '1-04-01-010-01', 'debit' => 0, 'credit' => $l['land']],
            ['account_code' => '1-04-01-010-02', 'debit' => 0, 'credit' => $l['bldg']], ['account_code' => $def, 'debit' => 0, 'credit' => $l['deferred']],
        ], fn ($x) => $x['debit'] > 0 || $x['credit'] > 0));

        return [$l, null];
    }

    /** POST preview: reads the workbook WITHOUT saving it → { format ok?, lines[] (what would be parked), skipped[], rcs[] } — the Upload window shows it as soon as the file is chosen. */
    public function preview($file, string $kind = 'SR'): array
    {
        try {
            $this->setKind($kind);
            if (!$file || !method_exists($file, 'getError') || $file->getError() !== UPLOAD_ERR_OK) {
                return ['success' => false, 'message' => 'Choose the Sales Register Excel file (.xlsx).'];
            }
            if (strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION)) !== 'xlsx') {
                return ['success' => false, 'message' => 'The Sales Register must be an Excel .xlsx file.'];
            }
            $tmp = tempnam(sys_get_temp_dir(), 'srx');
            $file->moveTo($tmp);
            try {
                $rows = $this->readXlsx($tmp, $this->rebate());
            } finally {
                @unlink($tmp);
            }
            if ($rows === null) {
                return ['success' => false, 'message' => 'The file could not be opened as an Excel workbook.'];
            }
            [$lines, , $skipped, $err] = $this->rebate() ? $this->parseRebateBook($rows) : ($this->flat() ? $this->parseFlat($rows) : $this->parse($rows));
            if ($err !== null) {
                return ['success' => false, 'message' => 'Wrong format: ' . $err];
            }
            if (!$lines) {
                return ['success' => false, 'message' => 'Wrong format: no sales lines were found in the file (a row needs the project, the SR Ref. No., the date of sale and the amounts).'];
            }
            $have = [];
            foreach (App\ExecuteRows("SELECT DISTINCT COALESCE(line_transaction -> 0 ->> 'key', line_transaction -> 0 ->> 'sr_ref') AS sr FROM fims.merchandise_inventory WHERE type_of_merchandise = " . $this->q($this->type()), 'DB') ?: [] as $r) {
                $have[strtolower((string) $r['sr'])] = true;
            }
            $out = [];
            $new = $noRc = $dup = 0;
            foreach ($lines as $i => $l) {
                $isDup = isset($have[strtolower($l['key'] ?? $l['sr_ref'])]);
                $rcOk  = null;
                $rcN   = '';
                if (array_key_exists('rc', $l)) {
                    $r    = $this->withRc($l);
                    $rcOk = $r['rc_id'] !== '';
                    $rcN  = $rcOk ? $r['rc_name'] : (string) ($l['rc'] ?? '');
                }
                $isDup ? $dup++ : $new++;
                if (!$isDup && $rcOk === false) {
                    $noRc++;
                }
                $out[] = ['idx' => $i, 'project' => (string) ($l['project'] ?? ''), 'project_ref' => (string) ($l['project_ref'] ?? ''), 'rc' => $rcN, 'rc_ok' => $rcOk, 'sr_ref' => (string) ($l['sr_ref'] ?? ''), 'period' => (string) ($l['period'] ?? ''),
                    'sale_date' => (string) ($l['sale_date'] ?? ''), 'accounts' => (int) ($l['accounts'] ?? 0), 'area' => (float) ($l['area'] ?? 0),
                    'receivable' => (float) ($l['receivable'] ?? $l['tsp'] ?? 0), 'land' => (float) ($l['land'] ?? 0), 'bldg' => (float) ($l['bldg'] ?? 0), 'deferred' => (float) ($l['deferred'] ?? 0), 'duplicate' => $isDup] + array_intersect_key($l, array_flip(self::RB_COLS));
            }
            $msg = 'Format is correct: ' . count($lines) . ' line' . (count($lines) === 1 ? '' : 's') . ' read' . ($dup ? ', ' . $dup . ' already in the Sales Register (will be skipped)' : '') . ($noRc ? ', ' . $noRc . ' without a responsibility center (you select it after clicking Upload)' : '') . ($skipped ? ', ' . count($skipped) . ' row' . (count($skipped) === 1 ? '' : 's') . ' skipped' : '') . '.';

            return ['success' => true, 'message' => $msg, 'data' => ['lines' => $out, 'skipped' => $skipped, 'flat' => $this->flat(), 'rebate' => $this->rebate(), 'rcs' => $this->rcList()]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::preview ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to read the file.'];
        }
    }

    /** POST upload: the workbook → the parked lines. Returns { parked, duplicates, skipped[], period, label }. A line whose responsibility center is not in the Responsibility Codes is NOT parked:
     *  the answer is { needs_rc: true, data: { lines[], rcs[] } } and the user uploads the same file again with rcMap { line index => rc_id } (the RC he selected for each). */
    public function upload($file, ?int $userId = null, string $kind = 'SR', array $rcMap = [], array $edits = []): array
    {
        try {
            $this->setKind($kind);
            if (!$file || !method_exists($file, 'getError') || $file->getError() !== UPLOAD_ERR_OK) {
                return ['success' => false, 'message' => 'Choose the Sales Register Excel file (.xlsx) to upload.'];
            }
            if (strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION)) !== 'xlsx') {
                return ['success' => false, 'message' => 'The Sales Register must be an Excel .xlsx file.'];
            }
            $tmp = tempnam(sys_get_temp_dir(), 'srx');
            $file->moveTo($tmp);
            try {
                $rows = $this->readXlsx($tmp, $this->rebate());
            } finally {
                @unlink($tmp);
            }
            if ($rows === null) {
                return ['success' => false, 'message' => 'The file could not be opened as an Excel workbook.'];
            }
            [$lines, $period, $skipped, $err] = $this->rebate() ? $this->parseRebateBook($rows) : ($this->flat() ? $this->parseFlat($rows) : $this->parse($rows));
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            if (!$lines) {
                return ['success' => false, 'message' => 'No sales lines were found in the file (a row needs the project, the SR Ref. No., the date of sale and the amounts).'];
            }
            if (!$this->flat() || $this->rebate()) {           // the lines the user corrected in the preview of the Upload window
                foreach ($edits as $i => $e) {
                    if ($e === null) {                         // removed from the preview: not parked
                        unset($lines[$i]);
                    } elseif (is_array($e) && isset($lines[$i]) && array_key_exists('rc', $lines[$i])) {
                        [$lines[$i], $emsg] = $this->rebate() ? $this->applyEditRb($lines[$i], $e) : $this->applyEdit($lines[$i], $e);
                        if ($emsg !== null) {
                            return ['success' => false, 'message' => $emsg];
                        }
                    }
                }
            }
            if (!$lines) {
                return ['success' => false, 'message' => 'Every line was removed: nothing to upload.'];
            }
            // an SR Ref. No. already parked or recorded is not parked twice
            $have = [];
            foreach (App\ExecuteRows("SELECT DISTINCT COALESCE(line_transaction -> 0 ->> 'key', line_transaction -> 0 ->> 'sr_ref') AS sr FROM fims.merchandise_inventory WHERE type_of_merchandise = " . $this->q($this->type()), 'DB') ?: [] as $r) {
                $have[strtolower((string) $r['sr'])] = true;
            }
            // the responsibility center of every new line must be one of the Responsibility Codes (read from the file, or selected by the user): else nothing is parked
            $need = [];
            foreach ($lines as $i => $l) {
                if (!array_key_exists('rc', $l) || isset($have[strtolower($l['key'] ?? $l['sr_ref'])])) {
                    continue;
                }
                $r = $this->withRc($l);
                if ($r['rc_id'] === '' && ($pick = (string) ($rcMap[$i] ?? '')) !== '') {
                    foreach ($this->rcList() as $c) {
                        if ($c['rc_id'] === $pick) {
                            $r = ['rc' => $c['rc_code'], 'rc_id' => $c['rc_id']];
                        }
                    }
                }
                if ($r['rc_id'] === '') {
                    $need[] = ['idx' => $i, 'project' => $l['project'], 'project_ref' => (string) ($l['project_ref'] ?? ''), 'sr_ref' => $l['sr_ref'], 'sale_date' => (string) ($l['sale_date'] ?? ''), 'period' => (string) ($l['period'] ?? ''), 'rc' => (string) ($l['rc'] ?? ''), 'receivable' => (float) ($l['receivable'] ?? 0), 'area' => (float) ($l['area'] ?? 0)];
                } else {
                    $lines[$i]['rc'] = $r['rc'];
                }
            }
            if ($need) {
                return ['success' => false, 'needs_rc' => true, 'message' => count($need) . ' sale' . (count($need) === 1 ? ' has' : 's have') . ' no responsibility center from the Responsibility Codes. Select it for each before the lines are parked.', 'data' => ['lines' => $need, 'rcs' => $this->rcList()]];
            }
            $by      = $userId ? (int) $userId : 'NULL';
            $parked  = 0;
            $dups    = [];
            foreach ($lines as $l) {
                $key = strtolower($l['key'] ?? $l['sr_ref']);
                if (isset($have[$key])) {
                    $dups[] = $l['sr_ref'];
                    continue;
                }
                $have[$key] = true;
                App\Execute(
                    'INSERT INTO fims.merchandise_inventory (type_of_merchandise, total_no_accounts, total_area, total_selling_price, line_transaction, project_code, recorded_by) VALUES ('
                    . $this->q($this->type()) . ', ' . (int) $l['accounts'] . ', ' . round($l['area'], 2) . ', ' . ($this->rebate() ? round($l['rebate_total'], 2) : ($this->flat() ? round($l['tsp'], 2) : round($l['land'] + $l['bldg'], 2))) . ', '
                    . "convert_from(decode('" . base64_encode(json_encode([$l], JSON_UNESCAPED_UNICODE)) . "', 'base64'), 'UTF8')::jsonb, " . $this->q(mb_substr(trim((string) ($l['project_ref'] ?? '')) !== '' ? $l['project_ref'] : $l['project'], 0, 100)) . ", {$by})",
                    'DB'
                );
                $parked++;
            }
            $perRef  = array_count_values(array_column($lines, 'sr_ref'));
            $repeated = count(array_filter($perRef, fn ($n) => $n > 1));
            $periods = array_values(array_unique(array_column($lines, 'period')));
            sort($periods);
            $label = count($periods) > 1 ? $this->periodLabel($periods[0]) . ' to ' . $this->periodLabel(end($periods)) : $this->periodLabel($periods[0] ?? $period);
            $msg   = $parked . ' line' . ($parked === 1 ? '' : 's') . ' parked for ' . $label . '.'
                . ($repeated ? ' ' . $repeated . ' SR number' . ($repeated === 1 ? ' is' : 's are') . ' used by more than one sale (kept; flagged in amber in the list).' : '')
                . ($dups ? ' ' . count($dups) . ' already in the Sales Register (skipped).' : '') . ($skipped ? ' ' . count($skipped) . ' row' . (count($skipped) === 1 ? '' : 's') . ' could not be read.' : '');

            if ($parked === 0 && $dups) {
                $msg = 'This ' . $this->kindName() . ' was already uploaded: all ' . count($dups) . ' line' . (count($dups) === 1 ? '' : 's') . ' of the file are already in the Sales Register (parked or recorded). Nothing was added.';
            }

            return ['success' => $parked > 0, 'message' => $parked > 0 || $dups ? $msg : 'Nothing was parked.',
                    'data' => ['parked' => $parked, 'duplicates' => $dups, 'skipped' => $skipped, 'period' => count($periods) === 1 ? $periods[0] : '', 'label' => $label]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::upload ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to read the Sales Register file.'];
        }
    }

    private function periodLabel(string $period): string
    {
        return preg_match('/^(\d{4})-(\d{2})$/', $period, $m) ? strtoupper(date('F', mktime(0, 0, 0, (int) $m[2], 1))) . ' ' . $m[1] : $period;
    }

    /** The sheet rows → [lines[], period 'YYYY-MM', skipped[] "Row n: why", error|null]. */
    private function parse(array $rows): array
    {
        foreach ($rows as $r => $cells) {                          // the Sales Register template (one row per sale: Project Name, Project Code, Responsibility Center, Sales Register No. …)
            if ($r > 10) {
                break;
            }
            $k = array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v)), $cells);
            if (in_array('SALESREGISTERNO', $k, true) && in_array('PROJECTNAME', $k, true)) {
                return $this->parseTemplate($rows, $r);
            }
        }
        foreach ($rows as $r => $cells) {                          // the consolidated SREG (one row per account line: an "Attribute" column)
            if ($r > 10) {
                break;
            }
            if (in_array('ATTRIBUTE', array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v)), $cells), true)) {
                return $this->parseConsolidated($rows, $r);
            }
        }
        $period = '';
        $hdr    = null;
        foreach ($rows as $r => $cells) {
            if ($r > 12) {
                break;
            }
            $text = strtoupper(implode(' ', array_map('trim', $cells)));
            if ($period === '' && preg_match('/FOR THE MONTH OF\s+([A-Z]+)\.?\s*,?\s*(\d{4})/', $text, $m)) {
                $mo = date_parse('1 ' . ucfirst(strtolower($m[1])) . ' 2000')['month'] ?? false;
                if ($mo) {
                    $period = sprintf('%04d-%02d', (int) $m[2], (int) $mo);
                }
            }
            foreach ($cells as $c => $v) {
                if ($hdr === null && preg_match('/SR\s*REF/i', (string) $v)) {
                    $hdr = $r;
                }
            }
        }
        if ($hdr === null) {
            return [[], '', [], 'This is not the Sales Register: no "SR REF. NO." column in its first rows.'];
        }
        // the data starts under the account-code row (1-03-01-270 …) of the header
        $start = $hdr;
        foreach ($rows as $r => $cells) {
            if ($r >= $hdr && $r <= $hdr + 6 && array_filter($cells, fn ($v) => preg_match('/^\d-\d{2}-\d{2}-\d{3}/', trim((string) $v)))) {
                $start = $r;
            }
        }
        $B = 2; $C = 3; $D = 4; $E = 5; $F = 6; $G = 7; $I = 9; $J = 10; $K = 11;   // PROJECT, SR REF. NO., DATE OF SALE, NO. OF ACCT., AREA, Dr 1-03-01-270, Cr Land, Cr Bldg, Cr Deferred
        $lines   = [];
        $skipped = [];
        $region  = $district = '';
        $lone    = [];
        foreach ($rows as $r => $cells) {
            if ($r <= $start) {
                continue;
            }
            $name = trim((string) ($cells[$B] ?? ''));
            $ref  = trim((string) ($cells[$C] ?? ''));
            if ($name === '') {
                continue;
            }
            if ($ref === '') {
                if (preg_match('/SUB-?TOTAL\s*$/i', $name)) {
                    $lone = [];                              // the region is done: the next lone rows are a new region / district
                } elseif (!preg_match('/TOTAL\s*$/i', $name)) {
                    $lone[] = $name;                       // region, then district
                    $region = $lone[0];
                    $district = $lone[1] ?? '';
                }
                continue;
            }
            $receivable = $this->num($cells[$G] ?? null);
            $land       = $this->num($cells[$I] ?? null);
            $bldg       = $this->num($cells[$J] ?? null);
            $deferred   = $this->num($cells[$K] ?? null);
            $date       = $this->date($cells[$D] ?? null);
            if ($date === null) {
                $skipped[] = "Row {$r}: the date of sale of {$ref} is not a date.";
                continue;
            }
            if ($receivable <= 0) {
                $skipped[] = "Row {$r}: {$ref} has no Installment Receivables amount.";
                continue;
            }
            if (abs($receivable - ($land + $bldg + $deferred)) > 0.05) {
                $skipped[] = "Row {$r}: {$ref} does not balance (Debit " . number_format($receivable, 2) . ' vs Credit ' . number_format($land + $bldg + $deferred, 2) . ').';
                continue;
            }
            $lines[] = ['sr_ref' => $ref, 'project' => $name, 'region' => $region, 'district' => $district, 'period' => $period !== '' ? $period : substr($date, 0, 7), 'sale_date' => $date,
                        'accounts' => (int) round($this->num($cells[$E] ?? null)), 'area' => $this->num($cells[$F] ?? null),
                        'receivable' => $receivable, 'land' => $land, 'bldg' => $bldg, 'deferred' => $deferred];
        }
        if ($period === '' && $lines) {
            $period = $lines[0]['period'];
        }

        return [$lines, $period, $skipped, null];
    }

    /** A flat table workbook (Change in TSP / Lot Area, other adjustments): a header row (… PROJECT NAME, COMMON CODE, TOTAL SELLING PRICE …) and one row per lot → [lines[], period, skipped[], error|null]. */
    private function parseFlat(array $rows): array
    {
        $hdr   = null;
        $label = '';
        foreach ($rows as $r => $cells) {
            if ($r > 15) {
                break;
            }
            $norm = array_map(fn ($v) => preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v)), $cells);
            if (in_array('COMMONCODE', $norm, true) || in_array('PROJECTNAME', $norm, true)) {
                $hdr = $r;
                break;
            }
            if ($label === '' && ($first = trim((string) (reset($cells) ?: ''))) !== '') {
                $label = $first;
            }
        }
        if ($hdr === null) {
            return [[], '', [], 'This file has no header row (a "COMMON CODE" or "PROJECT NAME" column in its first rows).'];
        }
        $map = ['REGION' => 'region', 'PROJECTNAME' => 'project', 'PROJECTCODE' => 'project_code', 'DATEOFSALESREGISTER' => 'sale_date', 'DATEOFSALE' => 'sale_date', 'DATE' => 'sale_date',
                'PHASE' => 'phase', 'PCKG' => 'pckg', 'BLOCK' => 'block', 'LOT' => 'lot', 'BIN' => 'bin', 'COMMONCODE' => 'common_code', 'NAMEOFAWARDEES' => 'awardee', 'AWARDEE' => 'awardee',
                'AREAINSQM' => 'area', 'AREA' => 'area', 'TOTALSELLINGPRICE' => 'tsp', 'TSP' => 'tsp', 'COSTUSEDLOT' => 'cost_lot', 'COSTUSEDBLDG' => 'cost_bldg', 'CDFSLAND' => 'land', 'CDFSBUILDING' => 'bldg',
                'CDFSBLDG' => 'bldg', 'GROSSPROFITONSALE' => 'gross', 'PRIORYEARSADJUSTMENTSAMOUNT' => 'prior', 'ADJUSTMENTSAMOUNTTSP' => 'adj_tsp'];
        $col = [];
        foreach ($rows[$hdr] as $c => $v) {
            $k = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v));
            if (isset($map[$k])) {
                $col[$map[$k]] ??= $c;
            } elseif (str_starts_with($k, 'ASSISTANCE')) {
                $col['assist'] ??= $c;
            }
        }
        foreach (['project' => 'PROJECT NAME', 'common_code' => 'COMMON CODE', 'sale_date' => 'DATE OF SALES REGISTER'] as $k => $name) {
            if (!isset($col[$k])) {
                return [[], '', [], "The file has no \"{$name}\" column."];
            }
        }
        $get     = fn ($cells, $k) => isset($col[$k]) ? trim((string) ($cells[$col[$k]] ?? '')) : '';
        $lines   = [];
        $skipped = [];
        $period  = '';
        foreach ($rows as $r => $cells) {
            if ($r <= $hdr) {
                continue;
            }
            $project = $get($cells, 'project');
            $common  = $get($cells, 'common_code');
            if ($project === '' && $common === '') {
                continue;
            }
            $date = $this->date($get($cells, 'sale_date'));
            if ($date === null) {
                $skipped[] = "Row {$r}: the date of {$common} is not a date.";
                continue;
            }
            $l = ['sr_ref' => $common, 'project' => $project, 'project_code' => $get($cells, 'project_code'), 'region' => $get($cells, 'region'), 'district' => '', 'label' => $label,
                  'period' => substr($date, 0, 7), 'sale_date' => $date, 'accounts' => 1, 'awardee' => $get($cells, 'awardee'),
                  'phase' => $get($cells, 'phase'), 'pckg' => $get($cells, 'pckg'), 'block' => $get($cells, 'block'), 'lot' => $get($cells, 'lot'), 'bin' => $get($cells, 'bin'),
                  'area' => $this->num($get($cells, 'area'))];
            foreach (['tsp', 'cost_lot', 'cost_bldg', 'land', 'bldg', 'gross', 'prior', 'adj_tsp', 'assist'] as $k) {
                $l[$k] = $this->num($get($cells, $k));
            }
            $l['key'] = $common . '|' . $date . '|' . number_format($l['tsp'], 2, '.', '') . '|' . number_format($l['adj_tsp'], 2, '.', '');
            $lines[]  = $l;
            if ($period === '') {
                $period = $l['period'];
            }
        }

        return [$lines, $period, $skipped, null];
    }

    /**
     * The CONSOLIDATED SREG workbook ("Consolidated SREG Sept 2025 MAIN OFFICE.xlsx"): a journal-style list, ONE ROW PER ACCOUNT LINE —
     * SREG DATE | DISTRICT/REGION | PROJECT | REMARKS | SR REF. NO. | DATE OF SALE | NO. OF ACCTS. | AREA | Attribute (the account code) | DEBIT | CREDIT | AMOUNT.
     * The rows of one SR (SREG month + project + SR Ref. No. + date of sale) are ONE parked line carrying all its entries (receivable 1-03-01-270, Land / Bldg 1-04-01-010-01 / -02,
     * deferred gross profit 2-05-01-990-01, prior years' / loss accounts …). SREG DATE (an Excel date, the month's end) is the reported month. Total rows (no account) are skipped.
     */
    /**
     * The Sales Register template: a header row (Reported Period (optional), Project Name, Project Code, Responsibility Center, Sales Register No., Date of Sale, No. of Accounts, Area,
     * Installment Sales Receivables 1-03-01-270 (DR), Land 1-04-01-010-01 (CR), Bldg. 1-04-01-010-02 (CR), Profit on Sale 2-05-01-990-01 (CR)) and one row per sale.
     */
    private function parseTemplate(array $rows, int $hdr): array
    {
        $col = [];
        foreach ($rows[$hdr] as $c => $v) {
            $raw = strtoupper((string) $v);
            $k   = preg_replace('/[^A-Z0-9]/', '', $raw);
            $key = null;
            if (str_contains($k, 'PERIOD')) {
                $key = 'period';
            } elseif ($k === 'PROJECTNAME' || $k === 'PROJECT') {
                $key = 'project';
            } elseif (str_contains($k, 'PROJECTCODE') || str_contains($k, 'REFERENCE')) {
                $key = 'code';
            } elseif (str_contains($k, 'RESPONSIB')) {
                $key = 'rc';
            } elseif (str_contains($k, 'SALESREGISTERNO') || str_contains($k, 'SRREF')) {
                $key = 'sr_ref';
            } elseif (str_contains($k, 'DATEOFSALE')) {
                $key = 'sale';
            } elseif (str_contains($k, 'NOOFACC')) {
                $key = 'accts';
            } elseif ($k === 'AREA') {
                $key = 'area';
            } elseif (str_contains($k, '1030127') || str_contains($k, 'INSTALLMENT')) {
                $key = 'receivable';
            } elseif (str_contains($raw, '1-04-01-010-01') || str_starts_with($k, 'LAND')) {
                $key = 'land';
            } elseif (str_contains($raw, '1-04-01-010-02') || str_starts_with($k, 'BLDG') || str_starts_with($k, 'BUILDING')) {
                $key = 'bldg';
            } elseif (str_contains($k, '2050199') || str_contains($k, 'PROFIT')) {
                $key = 'deferred';
            }
            if ($key !== null) {
                $col[$key] ??= $c;
            }
        }
        foreach (['project' => 'Project Name', 'sr_ref' => 'Sales Register No.', 'sale' => 'Date of Sale', 'receivable' => 'Installment Sales Receivables'] as $k => $name) {
            if (!isset($col[$k])) {
                return [[], '', [], "The file has no \"{$name}\" column."];
            }
        }
        $get     = fn ($cells, $k) => isset($col[$k]) ? trim((string) ($cells[$col[$k]] ?? '')) : '';
        $lines   = [];
        $skipped = [];
        $def     = $this->deferredCode();
        foreach ($rows as $r => $cells) {
            if ($r <= $hdr) {
                continue;
            }
            $project = $get($cells, 'project');
            $ref     = $get($cells, 'sr_ref');
            if ($project === '' && $ref === '') {
                continue;
            }
            if ($project === '' || $ref === '' || preg_match('/TOTAL\s*$/i', $project)) {
                if (!preg_match('/TOTAL\s*$/i', $project)) {
                    $skipped[] = "Row {$r}: the project name and the Sales Register No. are both required.";
                }
                continue;
            }
            $date = $this->date($get($cells, 'sale'));
            if ($date === null) {
                $skipped[] = "Row {$r}: the date of sale of {$ref} is not a date.";
                continue;
            }
            $receivable = $this->num($get($cells, 'receivable'));
            $land       = $this->num($get($cells, 'land'));
            $bldg       = $this->num($get($cells, 'bldg'));
            $deferred   = $this->num($get($cells, 'deferred'));
            if ($receivable <= 0) {
                $skipped[] = "Row {$r}: {$ref} has no Installment Sales Receivables amount.";
                continue;
            }
            if ($land > 0 && $bldg > 0) {
                $skipped[] = "Row {$r}: {$ref} has both a Land and a Bldg. amount — a sale is either Land or Bldg., fill in only one.";
                continue;
            }
            if (abs($receivable - ($land + $bldg + $deferred)) > 0.05) {
                $skipped[] = "Row {$r}: {$ref} does not balance (Debit " . number_format($receivable, 2) . ' vs Credit ' . number_format($land + $bldg + $deferred, 2) . ').';
                continue;
            }
            $p = $this->date($get($cells, 'period'));
            if ($p === null && preg_match('/^([A-Za-z]+)\.?,?\s+(\d{4})$/', $get($cells, 'period'), $m)) {   // "August 2026"
                $mo = date_parse('1 ' . substr($m[1], 0, 3) . ' 2000')['month'] ?? false;
                $p  = $mo ? sprintf('%04d-%02d-01', (int) $m[2], (int) $mo) : null;
            }
            $period = $p !== null ? substr($p, 0, 7) : substr($date, 0, 7);
            $lines[] = ['sr_ref' => $ref, 'project' => $project, 'project_ref' => $get($cells, 'code'), 'rc' => $get($cells, 'rc'), 'region' => '', 'district' => '', 'period' => $period, 'sale_date' => $date,
                        'key' => strtolower($period . '|' . $project . '|' . $ref . '|' . $date),
                        'accounts' => (int) round($this->num($get($cells, 'accts'))), 'area' => $this->num($get($cells, 'area')),
                        'receivable' => $receivable, 'land' => $land, 'bldg' => $bldg, 'deferred' => $deferred,
                        'entries' => array_values(array_filter([
                            ['account_code' => self::DR_ACC, 'debit' => $receivable, 'credit' => 0], ['account_code' => '1-04-01-010-01', 'debit' => 0, 'credit' => $land],
                            ['account_code' => '1-04-01-010-02', 'debit' => 0, 'credit' => $bldg], ['account_code' => $def, 'debit' => 0, 'credit' => $deferred],
                        ], fn ($e) => $e['debit'] > 0 || $e['credit'] > 0))];
        }
        $periods = array_values(array_unique(array_column($lines, 'period')));

        return [$lines, count($periods) === 1 ? $periods[0] : '', $skipped, null];
    }

    private function parseConsolidated(array $rows, int $hdr): array
    {
        $map = ['SREGDATE' => 'sreg', 'DISTRICTREGION' => 'region', 'REGION' => 'region', 'PROJECT' => 'project', 'REMARKS' => 'remarks', 'SRREFNO' => 'sr_ref', 'DATEOFSALE' => 'sale', 'NOOFACCTS' => 'accts',
                'NOOFACCT' => 'accts', 'AREA' => 'area', 'ATTRIBUTE' => 'account', 'DEBIT' => 'debit', 'CREDIT' => 'credit'];
        $col = [];
        foreach ($rows[$hdr] as $c => $v) {
            $k = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $v));
            if (isset($map[$k])) {
                $col[$map[$k]] ??= $c;
            }
        }
        foreach (['project' => 'PROJECT', 'sr_ref' => 'SR REF. NO.', 'account' => 'Attribute', 'sreg' => 'SREG DATE'] as $k => $name) {
            if (!isset($col[$k])) {
                return [[], '', [], "The file has no \"{$name}\" column."];
            }
        }
        $get     = fn ($cells, $k) => isset($col[$k]) ? trim((string) ($cells[$col[$k]] ?? '')) : '';
        $groups  = [];
        $skipped = [];
        foreach ($rows as $r => $cells) {
            if ($r <= $hdr) {
                continue;
            }
            $acc     = $get($cells, 'account');
            $ref     = $get($cells, 'sr_ref');
            $project = $get($cells, 'project');
            if ($acc === '' || $ref === '' || $project === '') {
                continue;                                         // a total row
            }
            $sreg = $this->date($get($cells, 'sreg'));
            if ($sreg === null) {
                $skipped[] = "Row {$r}: the SREG DATE of {$ref} is not a date.";
                continue;
            }
            $sale = $get($cells, 'sale');
            $sd   = $this->date($sale);
            if ($sd === null && preg_match('/^([A-Za-z]+)\.?\s+(\d{4})$/', $sale, $m)) {   // "Sept 2024"
                $mo = date_parse('1 ' . substr($m[1], 0, 3) . ' 2000')['month'] ?? false;
                $sd = $mo ? sprintf('%04d-%02d', (int) $m[2], (int) $mo) : null;
            }
            $saleText = $sd ?? $sale;
            $period   = substr($sreg, 0, 7);
            $key      = $period . '|' . $project . '|' . $ref . '|' . $saleText;
            $g        = &$groups[$key];
            $g ??= ['sr_ref' => $ref, 'project' => $project, 'region' => $get($cells, 'region'), 'district' => '', 'remarks' => $get($cells, 'remarks'), 'period' => $period, 'sale_date' => $saleText,
                    'accounts' => 0, 'area' => 0.0, 'entries' => [], 'key' => strtolower($key), 'row' => $r];
            $g['accounts'] = max($g['accounts'], (int) round($this->num($get($cells, 'accts'))));
            $g['area']     = max($g['area'], $this->num($get($cells, 'area')));
            $g['entries'][$acc]['debit']  = ($g['entries'][$acc]['debit'] ?? 0) + $this->num($get($cells, 'debit'));
            $g['entries'][$acc]['credit'] = ($g['entries'][$acc]['credit'] ?? 0) + $this->num($get($cells, 'credit'));
            unset($g);
        }
        $lines = [];
        $first = '';
        foreach ($groups as $g) {
            $dr = $cr = 0.0;
            $e  = [];
            foreach ($g['entries'] as $acc => $v) {
                $dr += $v['debit'];
                $cr += $v['credit'];
                $e[] = ['account_code' => $acc, 'debit' => round($v['debit'], 2), 'credit' => round($v['credit'], 2)];
            }
            if (abs($dr - $cr) > 0.05) {
                $skipped[] = "Row {$g['row']}: {$g['sr_ref']} ({$g['project']}) does not balance (Debit " . number_format($dr, 2) . ' vs Credit ' . number_format($cr, 2) . ').';
                continue;
            }
            $of = fn ($code, $side) => round((float) ($g['entries'][$code][$side] ?? 0), 2);
            unset($g['row']);
            $g['entries']    = $e;
            $g['receivable'] = $of('1-03-01-270', 'debit');
            $g['land']       = $of('1-04-01-010-01', 'credit');
            $g['bldg']       = $of('1-04-01-010-02', 'credit');
            $g['deferred']   = $of('2-05-01-990-01', 'credit');
            $g['area']       = (float) $g['area'];
            $lines[]         = $g;
            $first === '' && $first = $g['period'];
        }
        $periods = array_values(array_unique(array_column($lines, 'period')));

        return [$lines, count($periods) === 1 ? $periods[0] : ($periods ? '' : ''), $skipped, null];
    }

    private function num($v): float
    {
        $s = str_replace([',', ' ', '₱'], '', trim((string) $v));

        return is_numeric($s) ? (float) $s : 0.0;
    }

    /** "08/03/2026" (month / day / year), "2026-08-03" or an Excel serial → Y-m-d, else null. */
    private function date($v): ?string
    {
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (is_numeric($s) && (float) $s > 20000) {
            return gmdate('Y-m-d', (int) round(((float) $s - 25569) * 86400));
        }
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $s, $m) && checkdate((int) $m[1], (int) $m[2], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]);
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }

        return null;
    }

    /** The first sheet of an .xlsx → [row number => [column number (A = 1) => text]] or null. */
    /** $all = false: the rows of the FIRST sheet; true: every sheet → [{ name, rows }] (the Rebates Transaction: one sheet per responsibility center). */
    private function readXlsx(string $path, bool $all = false): ?array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return null;
        }
        try {
            $wb   = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
            $rels = @simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'));
            if (!$wb || !$rels) {
                return null;
            }
            $targets = [];
            foreach ($rels->Relationship as $rel) {
                $targets[(string) $rel['Id']] = (string) $rel['Target'];
            }
            $sheetPaths = [];
            foreach ($wb->sheets->sheet as $s) {
                $rid    = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = $targets[$rid] ?? null;
                if ($target !== null) {
                    $sheetPaths[] = [(string) $s['name'], ltrim(str_starts_with($target, '/') ? substr($target, 1) : 'xl/' . $target, '/')];
                    if (!$all) {
                        break;
                    }
                }
            }
            $shared = [];
            if (($ss = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (simplexml_load_string($ss)->si as $si) {
                    $t = '';
                    if (isset($si->t)) {
                        $t = (string) $si->t;
                    } else {
                        foreach ($si->r as $run) {
                            $t .= (string) $run->t;
                        }
                    }
                    $shared[] = $t;
                }
            }
            $books = [];
            foreach ($sheetPaths as [$sheetName, $sheetPath]) {
                $xml = $zip->getFromName($sheetPath);
                if ($xml === false) {
                    return null;
                }
                $out = [];
                foreach (simplexml_load_string($xml)->sheetData->row as $row) {
                    $r = (int) $row['r'];
                    foreach ($row->c as $c) {
                        $n = 0;
                        foreach (str_split(strtoupper(preg_replace('/\d+/', '', (string) $c['r']))) as $ch) {
                            $n = $n * 26 + (ord($ch) - 64);
                        }
                        $t = (string) $c['t'];
                        $out[$r][$n] = $t === 's' ? ($shared[(int) $c->v] ?? '') : ($t === 'inlineStr' ? (string) $c->is->t : (string) $c->v);
                    }
                }
                $books[] = ['name' => $sheetName, 'rows' => $out];
            }
            if (!$books) {
                return null;
            }

            return $all ? $books : $books[0]['rows'];
        } finally {
            $zip->close();
        }
    }

    // ═══ The parked list ═══════════════════════════════════════════════════════════════════

    private const SUMS = ['receivable', 'land', 'bldg', 'deferred', 'tsp', 'adj_tsp', 'prior', 'gross', 'rebate_total', 'amort', 'rebate20', 'lr_house', 'lr_lot', 'inst', 'lr_hml', 'lr_lot_caip'];

    /** GET list: ?kind=SR|CX|TSP|ADJ ?month=YYYY-MM, ?status=parked|recorded|all, ?search=, ?page=, ?limit= → { data[], pagination, totals, months[] }. */
    public function lines(string $month = '', string $status = 'parked', string $search = '', int $page = 1, int $limit = 40, string $kind = 'SR'): array
    {
        try {
            $all   = strtoupper($kind) === 'ALL';   // every category together
            $this->setKind($kind);
            $where = [$all ? "m.type_of_merchandise IN ('SALES_REGISTER', 'SR-UPLOAD-CX', 'SR-UPLOAD-TSP', 'SR-UPLOAD-ADJ', 'REBATES')" : 'm.type_of_merchandise = ' . $this->q($this->type())];
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                $where[] = "m.line_transaction -> 0 ->> 'period' = " . $this->q($month);
            }
            // FLAGGED = a parked Sales Register / Cancellation line whose SR number is used by more than one sale (needs a look before its JEV)
            $dup = "(m.type_of_merchandise IN ('SALES_REGISTER', 'SR-UPLOAD-CX') AND m.line_transaction -> 0 ->> 'sr_ref' IN (SELECT d.line_transaction -> 0 ->> 'sr_ref' FROM fims.merchandise_inventory d WHERE d.type_of_merchandise = m.type_of_merchandise GROUP BY 1 HAVING COUNT(*) > 1))";
            if ($status === 'parked') {
                $where[] = "m.jev_id IS NULL AND NOT {$dup}";
            } elseif ($status === 'flagged') {
                $where[] = "m.jev_id IS NULL AND {$dup}";
            } elseif ($status === 'recorded') {
                $where[] = 'm.jev_id IS NOT NULL';
            }
            if (trim($search) !== '') {
                $like    = $this->q('%' . trim($search) . '%');
                $where[] = "(m.project_code ILIKE {$like} OR m.line_transaction -> 0 ->> 'sr_ref' ILIKE {$like} OR m.line_transaction -> 0 ->> 'region' ILIKE {$like} OR m.line_transaction -> 0 ->> 'project_ref' ILIKE {$like} OR m.line_transaction -> 0 ->> 'rc' ILIKE {$like} OR EXISTS (SELECT 1 FROM fims.responsibility_code rc WHERE rc.rc_code = m.line_transaction -> 0 ->> 'rc' AND rc.rc_name ILIKE {$like}) OR m.line_transaction -> 0 ->> 'awardee' ILIKE {$like})";
            }
            $w      = implode(' AND ', $where);
            $limit  = max(1, min(5000, $limit));
            $page   = max(1, $page);
            $sums   = implode(', ', array_map(fn ($k) => "COALESCE(SUM((line_transaction -> 0 ->> '{$k}')::numeric),0) AS {$k}", self::SUMS));
            $t      = App\ExecuteRows("SELECT COUNT(*) AS n, COALESCE(SUM(total_no_accounts),0) AS accounts, COALESCE(SUM(total_area),0) AS area, {$sums} FROM fims.merchandise_inventory m WHERE {$w}", 'DB')[0] ?? [];
            $total  = (int) ($t['n'] ?? 0);
            $raw    = App\ExecuteRows(
                "SELECT m.merchandise_inventory_id AS id, m.total_no_accounts AS accounts, m.total_area AS area, m.jev_id, j.jev_no, m.type_of_merchandise AS mtype, m.line_transaction -> 0 AS l
                 FROM fims.merchandise_inventory m LEFT JOIN fims.journal_entry_vouchers j ON j.jev_id = m.jev_id
                 WHERE {$w} ORDER BY m.line_transaction -> 0 ->> 'period' DESC, m.line_transaction -> 0 ->> 'project', m.line_transaction -> 0 ->> 'sale_date', m.merchandise_inventory_id
                 LIMIT {$limit} OFFSET " . (($page - 1) * $limit),
                'DB'
            ) ?: [];
            // an SR number used by more than one sale (several projects, or another date of sale): listed on each so the list can flag it
            $refs = array_values(array_unique(array_filter(array_map(fn ($r) => (string) ($this->jarr($r['l'])['sr_ref'] ?? ''), $raw))));
            $same = [];
            if ($refs) {
                foreach (App\ExecuteRows("SELECT merchandise_inventory_id AS id, line_transaction -> 0 ->> 'sr_ref' AS ref, COALESCE(line_transaction -> 0 ->> 'project', project_code) AS project, line_transaction -> 0 ->> 'period' AS period, line_transaction -> 0 ->> 'sale_date' AS sd FROM fims.merchandise_inventory WHERE type_of_merchandise = " . $this->q($this->type()) . " AND line_transaction -> 0 ->> 'sr_ref' IN (" . implode(',', array_map(fn ($c) => $this->q($c), $refs)) . ')', 'DB') ?: [] as $x) {
                    $same[$x['ref']][] = ['id' => (int) $x['id'], 'text' => $x['project'] . ' (SREG ' . $x['period'] . ', sold ' . $x['sd'] . ')'];
                }
            }
            $inMi = $this->miProjects();   // the projects of the Merchandise Inventory (by name): is the parked line's project there?
            $rows = [];
            foreach ($raw as $r) {
                $l      = $this->jarr($r['l']);
                if (array_key_exists('rc', $l)) {
                    $l = $this->withRc($l);
                }
                if (!is_array($l['entries'] ?? null)) {   // a line of the older layout: its entries from the columns
                    $l['entries'] = array_values(array_filter([
                        ['account_code' => self::DR_ACC, 'debit' => (float) ($l['receivable'] ?? 0), 'credit' => 0], ['account_code' => '1-04-01-010-01', 'debit' => 0, 'credit' => (float) ($l['land'] ?? 0)],
                        ['account_code' => '1-04-01-010-02', 'debit' => 0, 'credit' => (float) ($l['bldg'] ?? 0)], ['account_code' => self::DEFERRED[0], 'debit' => 0, 'credit' => (float) ($l['deferred'] ?? 0)],
                    ], fn ($e) => $e['debit'] > 0 || $e['credit'] > 0));
                }
                if (preg_match('/^(\d{4})-(\d{2})$/', (string) ($l['period'] ?? ''), $pm)) {
                    $l['sreg_date'] = date('Y-m-t', mktime(0, 0, 0, (int) $pm[2], 1, (int) $pm[1]));   // SREG DATE: the month's end
                }
                $kinds  = array_flip(self::TYPES);
                $mi      = (($l['project_ref'] ?? '') !== '' ? ($inMi['code:' . $this->norm((string) $l['project_ref'])] ?? null) : null) ?? $inMi[$this->norm((string) ($l['project'] ?? ''))] ?? null;
                $others = ($all ? in_array($r['mtype'], ['SALES_REGISTER', 'SR-UPLOAD-CX'], true) : !$this->flat()) ? array_values(array_map(fn ($o) => $o['text'], array_filter($same[(string) ($l['sr_ref'] ?? '')] ?? [], fn ($o) => $o['id'] !== (int) $r['id']))) : [];
                $rows[] = array_merge($l, ['sr_dups' => $others, 'in_mi' => $mi !== null, 'mi_code' => $mi['code'] ?? '', 'mi_name' => $mi['name'] ?? '', 'mi_account' => $mi['account'] ?? '', 'kind' => $kinds[$r['mtype']] ?? 'SR', 'id' => $r['id'], 'accounts' => $r['accounts'], 'area' => $r['area'], 'jev_id' => $r['jev_id'], 'jev_no' => $r['jev_no']]);
            }
            $months = [];
            foreach (App\ExecuteRows("SELECT DISTINCT line_transaction -> 0 ->> 'period' AS p FROM fims.merchandise_inventory WHERE " . ($all ? "type_of_merchandise IN ('SALES_REGISTER', 'SR-UPLOAD-CX', 'SR-UPLOAD-TSP', 'SR-UPLOAD-ADJ', 'REBATES')" : 'type_of_merchandise = ' . $this->q($this->type())) . ' ORDER BY 1 DESC', 'DB') ?: [] as $m) {
                $months[] = ['period' => $m['p'], 'label' => $this->periodLabel((string) $m['p'])];
            }
            $totals = ['lines' => $total, 'accounts' => (int) ($t['accounts'] ?? 0), 'area_sqm' => (float) ($t['area'] ?? 0)];
            foreach (self::SUMS as $k) {
                $totals[$k] = (float) ($t[$k] ?? 0);
            }

            return ['success' => true, 'data' => $rows, 'months' => $months, 'totals' => $totals, 'rcs' => $this->rcList(),
                    'pagination' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit)), 'total' => $total, 'per_page' => $limit]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::lines ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Sales Register.'];
        }
    }

    /** GET entries: the JEVs created from the uploaded lines of the type of receivable (ALL = every type), newest first → [{ period, jev_id, jev_no, jev_date, particulars, jev_status, type, lines }]. */
    public function accountingEntries(string $kind = 'ALL', string $month = '', string $search = ''): array
    {
        try {
            $where = ["m.type_of_merchandise IN ('SALES_REGISTER', 'SR-UPLOAD-CX', 'SR-UPLOAD-TSP', 'SR-UPLOAD-ADJ', 'REBATES')", 'm.jev_id IS NOT NULL'];
            if (strtoupper($kind) !== 'ALL') {
                $this->setKind($kind);
                $where = ['m.type_of_merchandise = ' . $this->q($this->type()), 'm.jev_id IS NOT NULL'];
            }
            if (preg_match('/^\d{4}-\d{2}$/', $month)) {
                $where[] = "m.line_transaction -> 0 ->> 'period' = " . $this->q($month);
            }
            $having = '';
            if (trim($search) !== '') {
                $like   = $this->q('%' . trim($search) . '%');
                $having = " WHERE (j.jev_no ILIKE {$like} OR j.particulars ILIKE {$like})";
            }
            $rows = App\ExecuteRows(
                "SELECT j.jev_id, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date, j.particulars, st.name AS jev_status, m.types, m.periods, m.lines
                   FROM (SELECT m.jev_id, string_agg(DISTINCT m.type_of_merchandise, ',') AS types, string_agg(DISTINCT m.line_transaction -> 0 ->> 'period', ',') AS periods, COUNT(*) AS lines
                           FROM fims.merchandise_inventory m WHERE " . implode(' AND ', $where) . " GROUP BY m.jev_id) m
                   JOIN fims.journal_entry_vouchers j ON j.jev_id = m.jev_id LEFT JOIN fims.settings_status st ON st.id = j.status_id{$having}
                  ORDER BY j.jev_id DESC",
                'DB'
            ) ?: [];
            $names = ['SALES_REGISTER' => 'Sales Register', 'SR-UPLOAD-CX' => 'Cancellation of Sales', 'SR-UPLOAD-TSP' => 'Change in TSP / Lot Area', 'SR-UPLOAD-ADJ' => 'Other Adjustment', 'REBATES' => 'Rebates Transaction'];
            $out   = [];
            foreach ($rows as $r) {
                $p = array_values(array_filter(explode(',', (string) $r['periods'])));
                sort($p);
                $out[] = ['period' => $p ? (count($p) > 1 ? $this->periodLabel($p[0]) . ' - ' . $this->periodLabel(end($p)) : $this->periodLabel($p[0])) : '—',
                          'jev_id' => (int) $r['jev_id'], 'jev_no' => $r['jev_no'], 'jev_date' => $r['jev_date'], 'particulars' => $r['particulars'], 'jev_status' => $r['jev_status'],
                          'type' => implode(', ', array_map(fn ($t) => $names[$t] ?? $t, explode(',', (string) $r['types']))), 'lines' => (int) $r['lines']];
            }

            return ['success' => true, 'data' => $out, 'pagination' => ['current_page' => 1, 'last_page' => 1, 'total' => count($out), 'per_page' => max(1, count($out))]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::accountingEntries ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the accounting entries.'];
        }
    }

    /** Removes PARKED lines of any category (a recorded line is part of a JEV and stays). */
    public function remove(array $ids): array
    {
        try {
            $ids = $this->ids($ids);
            if (!$ids) {
                return ['success' => false, 'message' => 'Select the parked lines to remove.'];
            }
            $cond = "jev_id IS NULL AND type_of_merchandise IN ('SALES_REGISTER', 'SR-UPLOAD-CX', 'SR-UPLOAD-TSP', 'SR-UPLOAD-ADJ', 'REBATES') AND merchandise_inventory_id IN (" . implode(',', $ids) . ')';
            $n    = (int) App\ExecuteScalar("SELECT COUNT(*) FROM fims.merchandise_inventory WHERE {$cond}", 'DB');
            App\Execute("DELETE FROM fims.merchandise_inventory WHERE {$cond}", 'DB');

            return ['success' => true, 'message' => $n . ' parked line' . ($n === 1 ? '' : 's') . ' removed.', 'data' => ['removed' => $n]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::remove ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to remove the lines.'];
        }
    }

    // ═══ Create JEV ════════════════════════════════════════════════════════════════════════

    /** The parked lines (ids) of the category → [lines[], error|null, warning?]. A Sales Register / Cancellation JEV may cover several projects (one month). */
    private ?array $rcCache = null;

    /** The responsibility centers: [{ rc_id, rc_code, rc_name }] (Active first). */
    private function rcList(): array
    {
        return $this->rcCache ??= (App\ExecuteRows("SELECT rc_id, rc_code, rc_name FROM fims.responsibility_code WHERE COALESCE(status, 'Active') = 'Active' ORDER BY rc_code", 'DB') ?: []);
    }

    /** The responsibility center written in the file (its code, id or name) → the database's row, or null (the user then selects it). */
    private function findRc(string $text): ?array
    {
        $n = $this->norm($text);
        if ($n === '') {
            return null;
        }
        foreach ($this->rcList() as $r) {
            if ($n === $this->norm((string) $r['rc_code']) || $n === $this->norm((string) $r['rc_id']) || $n === $this->norm((string) $r['rc_name'])) {
                return $r;
            }
        }

        return null;
    }

    /** A line with its responsibility center resolved: rc = the RC code, rc_name, rc_id ('' when it is not in the database: the user selects it in the list). */
    private function withRc(array $l): array
    {
        $r = $this->findRc((string) ($l['rc'] ?? ''));   // only the RC code is saved on the line: its name / id come from the responsibility_code table
        if ($r) {
            $l['rc'] = $r['rc_code'];
            $l['rc_name'] = $r['rc_name'];
            $l['rc_id'] = $r['rc_id'];
        } else {
            $l['rc_id'] = '';
        }

        return $l;
    }

    /** POST rc: { ids, rc_id } — the responsibility center the user selected for parked lines whose RC is not in the database. */
    public function setRc(array $ids, string $rcId, string $kind = 'SR'): array
    {
        try {
            $this->setKind($kind);
            $ids = $this->ids($ids);
            $rc  = null;
            foreach ($this->rcList() as $r) {
                if ($r['rc_id'] === $rcId) {
                    $rc = $r;
                }
            }
            if (!$ids || !$rc) {
                return ['success' => false, 'message' => 'Select the lines and a responsibility center.'];
            }
            $json = json_encode(['rc' => $rc['rc_code']], JSON_UNESCAPED_UNICODE);
            App\Execute(
                "UPDATE fims.merchandise_inventory SET line_transaction = jsonb_set(line_transaction, '{0}', (line_transaction -> 0) || convert_from(decode('" . base64_encode($json) . "', 'base64'), 'UTF8')::jsonb)
                  WHERE jev_id IS NULL AND type_of_merchandise = " . $this->q($this->type()) . ' AND merchandise_inventory_id IN (' . implode(',', $ids) . ')',
                'DB'
            );

            return ['success' => true, 'message' => 'Responsibility center set to ' . $rc['rc_name'] . '.'];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::setRc ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to set the responsibility center.'];
        }
    }

    private function parked(array $ids): array
    {
        $ids = $this->ids($ids);
        if (!$ids) {
            return [[], 'Select the lines to take up.', false];
        }
        $rows = App\ExecuteRows(
            "SELECT merchandise_inventory_id AS id, total_no_accounts AS accounts, total_area AS area, line_transaction -> 0 AS l FROM fims.merchandise_inventory
             WHERE jev_id IS NULL AND type_of_merchandise = " . $this->q($this->type()) . ' AND merchandise_inventory_id IN (' . implode(',', $ids) . ') ORDER BY merchandise_inventory_id',
            'DB'
        ) ?: [];
        if (!$rows) {
            return [[], 'None of the selected lines is parked any more (already taken up by a JEV).', false];
        }
        $lines = [];
        $def   = $this->deferredCode();
        foreach ($rows as $r) {
            $l = $this->jarr($r['l']);
            $x = ['id' => (int) $r['id'], 'accounts' => (int) $r['accounts'], 'area' => (float) $r['area'],
                  'sr_ref' => (string) ($l['sr_ref'] ?? ''), 'project' => (string) ($l['project'] ?? ''), 'period' => (string) ($l['period'] ?? ''), 'label' => (string) ($l['label'] ?? ''), 'project_ref' => (string) ($l['project_ref'] ?? ''),
                  'has_rc' => array_key_exists('rc', $l), 'rc' => (string) ($l['rc'] ?? ''), 'rc_id' => (string) ($this->withRc($l)['rc_id'] ?? ''), 'rc_name' => (string) ($this->withRc($l)['rc_name'] ?? ''), 'region' => (string) ($l['region'] ?? ''), 'district' => (string) ($l['district'] ?? ''), 'sale_date' => (string) ($l['sale_date'] ?? ''),
                  'entries' => is_array($l['entries'] ?? null) ? array_map(function ($e) use ($def) {   // the deferred gross profit line posts to the current SL (lines parked before it existed carry the parent 2-05-01-990)
                      if (in_array($e['account_code'] ?? '', self::DEFERRED, true)) {
                          $e['account_code'] = $def;
                      }
                      if (in_array($e['account_code'] ?? '', ['1-03-01-280-01', '1-03-01-280-02'], true)) {   // rebates parked with the House / Lot sub-ledgers: ONE account, 1-03-01-280 Loans Receivable
                          $e['account_code'] = '1-03-01-280';
                      }

                      return $e;
                  }, $l['entries']) : null];
            foreach (self::SUMS as $k) {
                $x[$k] = (float) ($l[$k] ?? 0);
            }
            $lines[] = $x;
        }

        return [$lines, null, false];
    }

    /** The Merchandise Inventory projects: normalized name => [code (Project Code / Reference), account]. */
    private function miProjects(): array
    {
        $out = [];
        try {
            $infra = new InfraIarService();
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    $code = (string) (($r['reference_number'] ?? '') !== '' ? $r['reference_number'] : ($r['project_code'] ?? ''));
                    $row  = ['name' => (string) ($r['project_name'] ?? ''), 'code' => $code, 'account' => $acct];
                    $out[$this->norm((string) ($r['project_name'] ?? ''))] ??= $row;
                    if ($code !== '') {
                        $out['code:' . $this->norm($code)] ??= $row;   // the template carries the Project Code (Reference #) too
                    }
                }
            }
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::miProjects ' . $e->getMessage());
        }

        return $out;
    }

    private function norm(string $s): string
    {
        return preg_replace('/\s+/', ' ', strtolower(trim($s)));
    }

    /** The Merchandise Inventory record (Completed Development for Sale - Land / Building) of the project NAME in the file: [account, row] or null. */
    private function match(string $project, string $code = ''): ?array
    {
        try {
            $infra = new InfraIarService();
            $want  = $this->norm($project);
            $wcode = $this->norm($code);
            $byName = null;
            foreach (InfraIarService::MI_ACCOUNTS as $acct) {
                foreach ($infra->merchandiseInventory(1, 100000, '', $acct, '', '')['data'] ?? [] as $r) {
                    if ($wcode !== '' && $this->norm((string) (($r['reference_number'] ?? '') !== '' ? $r['reference_number'] : ($r['project_code'] ?? ''))) === $wcode) {
                        return [$acct, $r];   // the Project Code (Reference #) is the surest match
                    }
                    if ($byName === null && $this->norm((string) ($r['project_name'] ?? '')) === $want) {
                        $byName = [$acct, $r];
                    }
                }
            }
            if ($byName !== null) {
                return $byName;
            }
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::match ' . $e->getMessage());
        }

        return null;
    }

    private function totals(array $lines): array
    {
        $t = ['accounts' => 0, 'area_sqm' => 0.0, 'lines' => count($lines)];
        foreach (self::SUMS as $k) {
            $t[$k] = 0.0;
        }
        foreach ($lines as $l) {
            $t['accounts'] += $l['accounts'];
            $t['area_sqm'] += $l['area'];
            foreach (self::SUMS as $k) {
                $t[$k] += $l[$k];
            }
        }
        foreach (array_merge(['area_sqm'], self::SUMS) as $k) {
            $t[$k] = round($t[$k], 2);
        }

        return $t;
    }

    /** What the project has left (its area / total amount less the batches already recorded, plus cancellations): warning text when the lines exceed it, else null. */
    private function exceeds(?array $match, array $t): ?string
    {
        $swa  = (int) ($match[1]['swa_id'] ?? 0);
        $area = (float) ($match[1]['total_land_area'] ?? 0);
        if ($swa <= 0 || $area <= 0) {
            return null;
        }
        $recorded = (float) App\ExecuteScalar("SELECT COALESCE(SUM(CASE WHEN type_of_merchandise = 'SR-CANCELLATION' THEN -total_area ELSE total_area END), 0) FROM fims.merchandise_inventory WHERE swa_id = {$swa} AND type_of_merchandise IN ('SR-AWARDED', 'SR-CANCELLATION')", 'DB');
        $left     = round($area - $recorded, 2);
        $name     = (string) ($match[1]['project_name'] ?? 'the project');
        $n        = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
        $m        = fn ($v) => '₱' . number_format((float) $v, 2, '.', ',');
        if ((float) $t['area_sqm'] > $left + 0.004) {
            return 'The selected sales (' . $n($t['area_sqm']) . ' sq. m.) exceed the Area / Units left of ' . $name . ': ' . $n(max(0, $left)) . ' of ' . $n($area) . ' (' . $n($recorded) . ' already recorded to the Sales Register). Select fewer lines.';
        }
        $cost = round((float) $t['land'] + (float) $t['bldg'], 2);
        $amt  = round((float) ($match[1]['total_amount'] ?? 0), 2);
        if ($cost > 0 && $amt > 0 && $cost > $amt + 0.005) {
            return 'The cost of the selected sales (' . $m($cost) . ') exceeds the Total Amount left of ' . $name . ': ' . $m($amt) . '. Select fewer lines.';
        }

        return null;
    }

    private function deferredCode(): string
    {
        foreach (self::DEFERRED as $c) {
            if (App\ExecuteScalar('SELECT COUNT(*) FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = \'Active\' AND account_code = ' . $this->q($c), 'DB')) {
                return $c;
            }
        }

        return self::DEFERRED[0];
    }

    /** The lines grouped by project (the JEV of a month can sell several projects): each group's Merchandise Inventory record is looked up and its Area / Amount left checked → [error|null, groups[key => {lines, t, match}]]. */
    private function resolve(array $lines): array
    {
        $groups = [];
        foreach ($lines as $l) {
            $groups[strtolower(trim((string) $l['project']) . '|' . trim((string) ($l['project_ref'] ?? '')))]['lines'][] = $l;
        }
        foreach ($groups as &$g) {
            $first      = $g['lines'][0];
            $g['t']     = $this->totals($g['lines']);
            $g['match'] = $this->match($first['project'], (string) ($first['project_ref'] ?? ''));
            if (!$g['match']) {
                return ["The project {$first['project']} does not exist in the Merchandise Inventory.", []];
            }
            if ($this->kind === 'SR' && ($over = $this->exceeds($g['match'], $g['t']))) {
                return [$over, []];
            }
        }
        unset($g);

        return [null, $groups];
    }

    private function particulars(array $lines, array $t): string
    {
        $period  = $this->periodLabel((string) ($lines[0]['period'] ?? ''));
        $area    = rtrim(rtrim(number_format($t['area_sqm'], 2, '.', ','), '0'), '.');
        $names   = array_values(array_unique(array_map(fn ($l) => $l['project'], $lines)));
        $project = count($names) === 1 ? $names[0] : count($names) . ' projects';
        $acc     = $t['accounts'] . ' account' . ($t['accounts'] === 1 ? '' : 's') . '; ' . $area . ' sq. m.';
        if ($this->rebate()) {
            return 'To record the rebates granted on ' . $project . ' for the month of ' . $period . ': ' . $t['accounts'] . ' record' . ($t['accounts'] === 1 ? '' : 's');
        }
        if ($this->kind === 'CX') {
            return 'To cancel the sales of ' . $project . ' for the month of ' . $period . ': ' . $acc;
        }
        if ($this->kind === 'TSP') {
            return 'To record the adjustment due to the change in TSP / lot area of ' . $project . ' for the month of ' . $period . ': ' . $acc;
        }
        if ($this->kind === 'ADJ') {
            return 'To record the sales adjustment' . (($lines[0]['label'] ?? '') !== '' ? ' (' . $lines[0]['label'] . ')' : '') . ' of ' . $project . ' for the month of ' . $period . ': ' . $acc;
        }

        return 'To record the sales of ' . $project . ' for the month of ' . $period . ': ' . $acc;
    }

    /** The starting entries of the pro-forma (every row stays editable): [[account_code, debit, credit], …]. */
    private function entries(array $t, string $def, array $lines = []): array
    {
        $out = [];
        if ($lines && !array_filter($lines, fn ($l) => $l['entries'] === null) && !$this->flat()) {   // the consolidated SREG: the entries of the file itself, added up per account
            $by = [];
            foreach ($lines as $l) {
                foreach ($l['entries'] as $e) {
                    $by[$e['account_code']]['d'] = ($by[$e['account_code']]['d'] ?? 0) + (float) $e['debit'];
                    $by[$e['account_code']]['c'] = ($by[$e['account_code']]['c'] ?? 0) + (float) $e['credit'];
                }
            }
            $dr = $cr = [];
            foreach ($by as $code => $v) {
                $net = round($v['d'] - $v['c'], 2);
                if ($this->kind === 'CX') {
                    $net = -$net;                            // a cancellation is the reverse
                }
                if ($net > 0) {
                    $dr[] = [$code, $net, 0];
                } elseif ($net < 0) {
                    $cr[] = [$code, 0, -$net];
                }
            }

            return array_merge($dr, $cr);
        }
        if ($this->rebate()) {                                   // the entries of the file, added up per account
            $by = [];
            foreach ($lines as $l) {
                foreach ($l['entries'] ?? [] as $e) {
                    $by[$e['account_code']]['d'] = ($by[$e['account_code']]['d'] ?? 0) + (float) $e['debit'];
                    $by[$e['account_code']]['c'] = ($by[$e['account_code']]['c'] ?? 0) + (float) $e['credit'];
                }
            }
            $dr = $cr = [];
            foreach ($by as $code => $v) {
                $net = round($v['d'] - $v['c'], 2);
                if ($net > 0) {
                    $dr[] = [$code, $net, 0];
                } elseif ($net < 0) {
                    $cr[] = [$code, 0, -$net];
                }
            }

            return array_merge($dr, $cr);
        }
        if ($this->kind === 'CX') {                              // the exact reverse of the Sales Register entry
            foreach ([['1-04-01-010-01', $t['land']], ['1-04-01-010-02', $t['bldg']], [$def, $t['deferred']]] as [$c, $v]) {
                if ($v > 0) {
                    $out[] = [$c, $v, 0];
                }
            }
            $out[] = [self::DR_ACC, 0, $t['receivable']];

            return $out;
        }
        if ($this->flat()) {                                     // an adjustment: the adjustment of the TSP against the receivable; the user sets the accounts
            return [[self::DR_ACC, $t['adj_tsp'], 0], [$def, 0, $t['adj_tsp']]];
        }
        $out[] = [self::DR_ACC, $t['receivable'], 0];
        foreach ([['1-04-01-010-01', $t['land']], ['1-04-01-010-02', $t['bldg']], [$def, $t['deferred']]] as [$c, $v]) {
            if ($v > 0) {
                $out[] = [$c, 0, $v];
            }
        }

        return $out;
    }

    /** The pro-forma JEV window: POST { kind, ids[] } → { lines (editable entries), particulars, project, books, area_sqm, accounts, … }. */
    public function proforma(array $ids, string $kind = 'SR'): array
    {
        try {
            $this->setKind($kind);
            [$lines, $err, $warn] = $this->parked($ids);
            if ($err !== null) {
                return ['success' => false, 'warning' => $warn, 'message' => $err];
            }
            $t       = $this->totals($lines);
            $project = ['found' => false, 'projects' => 1, 'name' => count(array_unique(array_column($lines, 'project'))) === 1 ? $lines[0]['project'] : 'Several projects', 'book_id' => null, 'book_name' => null];
            if (!$this->flat()) {
                [$perr, $groups] = $this->resolve($lines);
                if ($perr !== null) {
                    return ['success' => false, 'warning' => true, 'message' => $perr];
                }
                $many   = count($groups) > 1;
                $match  = reset($groups)['match'];
                $row    = $match[1];
                $bookId = null;
                if (trim((string) ($row['book_name'] ?? '')) !== '') {
                    $bookId = App\ExecuteScalar('SELECT book_id FROM fims.books WHERE name = ' . $this->q($row['book_name']) . ' LIMIT 1', 'DB') ?: null;
                }
                $project = ['found' => true, 'projects' => count($groups), 'name' => $many ? count($groups) . ' projects' : ($row['project_name'] ?? $lines[0]['project']), 'code' => $many ? null : ($row['reference_number'] ?? ($row['project_code'] ?? null)), 'region' => $many ? null : ($row['requesting_office'] ?? null),
                            'book_id' => $bookId !== null ? (string) $bookId : null, 'book_name' => $row['book_name'] ?? null, 'category' => $many ? null : ($row['category'] ?? null),
                            'area' => $many ? null : ($row['total_land_area'] ?? null), 'total_amount' => $many ? null : ($row['total_amount'] ?? null), 'cost_per_unit' => $many ? null : ($row['cost_per_unit'] ?? null)];
            }
            $def    = $this->deferredCode();
            $titles  = [];
            $entries = $this->entries($t, $def, $lines);
            $codes   = array_values(array_unique(array_merge([self::DR_ACC, '1-04-01-010-01', '1-04-01-010-02', $def], array_column($entries, 0))));
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(', ', array_map(fn ($c) => $this->q($c), $codes)) . ')', 'DB') ?: [] as $a) {
                $titles[$a['account_code']] = $a['account_title'];
            }
            $out = array_map(fn ($e) => ['account_code' => $e[0], 'account_title' => $titles[$e[0]] ?? '', 'debit' => $e[1], 'credit' => $e[2]], $entries);

            return ['success' => true, 'data' => array_merge($t, [
                'kind' => $this->kind, 'sales' => ($this->flat() && !$this->rebate()) ? [] : $lines, 'lines' => $out, 'particulars' => $this->particulars($lines, $t), 'skipped' => [], 'project' => $project,
                'books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
            ])];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::proforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to prepare the pro-forma JEV.'];
        }
    }

    /** Submit: POST { kind, ids[], book_id, particulars?, entries[{account_code, debit, credit}] } → the JEV (sent for approval) + the lines are recorded. */
    public function record(array $body, ?int $userId = null): array
    {
        try {
            $this->setKind((string) ($body['kind'] ?? 'SR'));
            [$lines, $err, $warn] = $this->parked(is_array($body['ids'] ?? null) ? $body['ids'] : []);
            if ($err !== null) {
                return ['success' => false, 'warning' => $warn, 'message' => $err];
            }
            $noRc = array_values(array_unique(array_map(fn ($l) => $l['sr_ref'], array_filter($lines, fn ($l) => $l['has_rc'] && $l['rc_id'] === ''))));
            if ($noRc) {
                return ['success' => false, 'warning' => true, 'message' => 'The responsibility center of ' . implode(', ', array_slice($noRc, 0, 5)) . (count($noRc) > 5 ? ' …' : '') . ' has no responsibility center from the Responsibility Codes. Select it in the list first.'];
            }
            $t     = $this->totals($lines);
            $match = null;
            if (!$this->flat()) {
                [$perr, $groups] = $this->resolve($lines);
                if ($perr !== null) {
                    return ['success' => false, 'warning' => true, 'message' => $perr];
                }
                $match = reset($groups)['match'];
            }
            $book = (int) ($body['book_id'] ?? 0);
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            $jl = [];
            $dr = $cr = 0.0;
            foreach (is_array($body['entries'] ?? null) ? $body['entries'] : [] as $e) {
                $code = trim((string) ($e['account_code'] ?? ''));
                $deb  = round((float) ($e['debit'] ?? 0), 2);
                $crd  = round((float) ($e['credit'] ?? 0), 2);
                if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                    continue;
                }
                if ($code === '' || $deb < 0 || $crd < 0 || ($deb > 0) === ($crd > 0)) {
                    return ['success' => false, 'message' => 'Every row needs an account and either a Debit or a Credit amount.'];
                }
                $jl[] = ['account_code' => $code, 'debit' => $deb, 'credit' => $crd];
                $dr  += $deb;
                $cr  += $crd;
            }
            if (!$jl || round($dr, 2) <= 0 || abs($dr - $cr) > 0.004) {
                return ['success' => false, 'message' => 'The entries must have an amount and Debit and Credit must be equal.'];
            }
            $uniq  = array_values(array_unique(array_column($jl, 'account_code')));
            $valid = App\ExecuteRows('SELECT account_code FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = \'Active\' AND account_code IN (' . implode(',', array_map(fn ($c) => $this->q($c), $uniq)) . ')', 'DB') ?: [];
            if (count($valid) !== count($uniq)) {
                return ['success' => false, 'message' => 'Choose an active posting account for every row.'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $this->particulars($lines, $t);
            $voucher     = new DisbursementVoucherService();
            $jev         = $voucher->createStandaloneJev(['jev_date' => date('Y-m-d'), 'book_id' => $book, 'particulars' => $particulars, 'lines' => $jl], (int) $userId);
            if (empty($jev['success'])) {
                return $jev;
            }
            $jevId = (int) $jev['data']['jev_id'];
            if ($match && count($groups ?? []) === 1) {          // one project: every line of the JEV carries the project's own Project Code and responsibility center
                $pcode = trim((string) ($match[1]['project_code'] ?? ''));
                $rc    = null;
                $rcs   = array_values(array_unique(array_filter(array_column($lines, 'rc_id'))));
                if (count($rcs) === 1) {
                    $rc = $rcs[0];                               // the responsibility center of the Sales Register file
                } elseif (!empty($match[1]['swa_id'])) {
                    $rc = App\ExecuteScalar("SELECT l.rc_id FROM fims.statement_work_accomplishments s JOIN fims.journal_entry_voucher_lines l ON l.jev_id = NULLIF(s.transfer_line -> 0 ->> 'jev_id', '')::int AND l.rc_id IS NOT NULL WHERE s.swa_id = " . (int) $match[1]['swa_id'] . ' LIMIT 1', 'DB') ?: null;
                }
                if ($pcode !== '' || $rc) {
                    App\Execute('UPDATE fims.journal_entry_voucher_lines SET project_code = ' . ($pcode !== '' ? $this->q($pcode) : 'project_code') . ', rc_id = ' . ($rc ? $this->q($rc) : 'rc_id') . " WHERE jev_id = {$jevId}", 'DB');
                }
            }
            if ($this->rebate()) {                              // the responsibility center of the file on every line of the JEV
                $rcs = array_values(array_unique(array_filter(array_column($lines, 'rc_id'))));
                if (count($rcs) === 1) {
                    App\Execute('UPDATE fims.journal_entry_voucher_lines SET rc_id = ' . $this->q($rcs[0]) . " WHERE jev_id = {$jevId}", 'DB');
                }
            }
            $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', (int) $userId);

            // the parked lines are RECORDED (jev_id)
            $ids = array_column($lines, 'id');
            App\Execute("UPDATE fims.merchandise_inventory SET jev_id = {$jevId} WHERE jev_id IS NULL AND type_of_merchandise = " . $this->q($this->type()) . ' AND merchandise_inventory_id IN (' . implode(',', $ids) . ')', 'DB');
            // a Sales Register / Cancellation also feeds the Ledger Card, the Financial Schedules and the project's Area and Amount left: ONE 'SR-AWARDED' / 'SR-CANCELLATION' batch row
            if ($match) {
                $by = $userId ? (int) $userId : 'NULL';
                foreach ($groups as $grp) {                      // ONE batch row per project
                    $gt   = $grp['t'];
                    $gm   = $grp['match'][1];
                    $cost = round($gt['land'] + $gt['bldg'], 2);   // the Ledger Card's Cost = what the sales take out of the inventory (Completed Development for Sale) accounts
                    if (count($groups) === 1) {
                        $fromJev = 0.0;
                        foreach ($jl as $l) {
                            if (in_array($l['account_code'], InfraIarService::MI_ACCOUNTS, true)) {
                                $fromJev += $this->kind === 'CX' ? (float) $l['debit'] - (float) $l['credit'] : (float) $l['credit'] - (float) $l['debit'];
                            }
                        }
                        $cost = $fromJev > 0 ? round($fromJev, 2) : $cost;   // the user may have edited the entries
                    }
                    $codes = array_values(array_map(fn ($l) => $l['sr_ref'], $grp['lines']));
                    App\Execute(
                        'INSERT INTO fims.merchandise_inventory (type_of_merchandise, total_no_accounts, total_area, total_selling_price, common_codes, swa_id, project_code, jev_id, recorded_by) VALUES ('
                        . $this->q($this->kind === 'CX' ? 'SR-CANCELLATION' : 'SR-AWARDED') . ', ' . (int) $gt['accounts'] . ', ' . round($gt['area_sqm'], 2) . ', ' . $cost . ', ' . "" . $this->q(implode(',', $codes)) . ", "
                        . (!empty($gm['swa_id']) ? (int) $gm['swa_id'] : 'NULL') . ', ' . $this->q((string) ($gm['reference_number'] ?? $gm['project_code'] ?? '')) . ", {$jevId}, {$by})",
                        'DB'
                    );
                }
            }
            $n      = count($lines);
            $status = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';

            return ['success' => true, 'message' => $n . ' line' . ($n === 1 ? '' : 's') . ' recorded.', 'data' => ['jev_id' => $jevId, 'jev_no' => $jev['data']['jev_no'], 'jev_status' => $status, 'recorded' => $n]];
        } catch (\Throwable $e) {
            App\LogError('SalesRegisterService::record ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to record the lines.'];
        }
    }
}
