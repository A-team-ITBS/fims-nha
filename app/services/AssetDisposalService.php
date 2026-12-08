<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Asset Disposal — PIS ENTRIES (Property Records side).
 *
 * The Property Inventory System (PIS) keeps the items that were taken out of the property register. Their Status of the Item (PIS "SERV"):
 *   5 Dropped: Disposed · 6 Dropped: Destroyed · 7 Dropped: Donation · 8 Dropped: Transfer
 * entries() lists them (only PAR items, TYPENO 1, of the PPE accounts 1-06-…) with the depreciation computed to date, the responsibility center of the PIS RCCODE and
 * a count / amount per status for the page's cards.
 *
 *   PIS   GET {PIS_API_BASE_URL}/inventory_by_status?SERV=5..8&page=&pageSize=   Authorization: Bearer {PIS_DONATION_TOKEN}
 *         (the same status endpoint and token of the donations; both in .env, never in code or in the browser). Cached 5 minutes per status.
 *
 * NO table of its own: a transferred item stays an item of fims.property_records with the PIS status 5-8 and its disposal details (see dispRows()).
 *
 * Depreciation of an item: straight line, 90% of the cost over 5 years (60 months) from its acquisition date, up to today (same rule as Property Records).
 */
class AssetDisposalService
{
    /** PIS SERV => Status of the Item. */
    public const STATUSES = [
        '5' => 'Dropped: Disposed',
        '6' => 'Dropped: Destroyed',
        '7' => 'Dropped: Donation',
        '8' => 'Dropped: Transfer',
    ];

    private const PROPERTY_TYPENO   = '1';
    private const PPE_GL_PREFIX     = '1-06-';   // property, plant and equipment accounts only (the semi-expendable 5-02-… items are not in the register)
    private const DEPRECIABLE_RATE  = 0.90;
    private const USEFUL_LIFE_MONTHS = 60;
    private const MAX_PAGES         = 30;

    /**
     * The PIS entries: { rows[], by_status[{serv, label, count, cost}], categories[{gl, name}], total, error? }.
     */
    public function entries(): array
    {
        $all   = [];
        $error = null;
        foreach (array_keys(self::STATUSES) as $serv) {
            [$rows, $err] = $this->statusRows((string) $serv);
            if ($err !== null) {
                $error = $err;
                break;
            }
            $all = array_merge($all, $rows);
        }
        if ($error !== null) {
            return ['success' => false, 'message' => $error];
        }

        $done = [];
        foreach ($this->dispRows() as $d) {
            $done[(int) $d['item']['inv_id']] = true;   // already transferred: it is in Manual JEV / Historical Records
        }
        $all = array_values(array_filter($all, fn($r) => !isset($done[(int) ($r['inv_id'] ?? 0)])));

        $rcs = [];
        foreach (App\ExecuteRows('SELECT rc_id, rc_code, rc_name FROM fims.responsibility_code', 'DB') ?: [] as $r) {
            $rcs[(string) $r['rc_code']] = (string) $r['rc_name'];
        }

        $out   = [];
        $stat  = [];
        $cats  = [];
        foreach (self::STATUSES as $s => $label) {
            $stat[$s] = ['serv' => (string) $s, 'label' => $label, 'count' => 0, 'cost' => 0.0];
        }
        foreach ($all as $r) {
            $cost  = (float) ($r['COST'] ?? 0);
            $date  = substr((string) ($r['DATEACQD'] ?? ''), 0, 10);
            $base  = round($cost * self::DEPRECIABLE_RATE, 2);
            $month = $cost > 0 ? round($base / self::USEFUL_LIFE_MONTHS, 2) : 0.0;
            $accum = min(round($month * $this->monthsSince($date), 2), $base);
            $prior = min(round($month * 12, 2), $base);   // Depreciation Expense (prior year's): 12 months at the monthly rate
            $serv  = (string) $r['SERV'];
            $gl    = trim((string) ($r['GL'] ?? ''));
            $cat   = trim((string) ($r['accnt_desc'] ?? ''));
            $rcCode = trim((string) ($r['RCCODE'] ?? ''));
            $out[] = [
                'inv_id'        => (int) ($r['inv_id'] ?? 0),
                'serv'          => $serv,
                'status'        => self::STATUSES[$serv] ?? $serv,
                'property_no'   => trim((string) ($r['PROPNO'] ?? '')),
                'serial_no'     => trim((string) ($r['SNO'] ?? '')),
                'description'   => trim((string) ($r['ITEMDESC'] ?? '')),
                'model_no'      => trim((string) ($r['MODELNO'] ?? '')),
                'gl_code'       => $gl,
                'category'      => $cat !== '' ? $cat : 'UNCATEGORIZED',
                'date_acquired' => $date,
                'cost'          => $cost,
                'monthly'       => $month,
                'accum'         => $accum,
                'book'          => round($cost - $accum, 2),
                'prior_year'    => $prior,
                'rc_code'       => $rcCode,
                'rc_name'       => $rcs[$rcCode] ?? '',
                'end_user'      => $this->endUser($r['PROCURED_BY_DEPT'] ?? '', $r['DEPTCD'] ?? ''),   // the code of the End-User (PROCURED_BY_DEPT)
                'dept_desc'     => trim((string) ($r['dept_proj_desc'] ?? '')),
                'po_no'         => trim((string) ($r['PO_NO'] ?? '')),
                'remarks'       => trim((string) ($r['REMARKS'] ?? '')),
            ];
            if (isset($stat[$serv])) {
                $stat[$serv]['count']++;
                $stat[$serv]['cost'] = round($stat[$serv]['cost'] + $cost, 2);
            }
            if ($gl !== '') {
                $cats[$gl] = $cat !== '' ? $cat : $gl;
            }
        }
        usort($out, fn($a, $b) => [$a['serv'], $a['property_no']] <=> [$b['serv'], $b['property_no']]);
        ksort($cats);
        $categories = [];
        foreach ($cats as $gl => $name) {
            $categories[] = ['gl' => $gl, 'name' => $name];
        }

        return ['success' => true, 'data' => ['rows' => $out, 'by_status' => array_values($stat), 'categories' => $categories, 'total' => count($out),
            'responsibility_centers' => App\ExecuteRows('SELECT rc_id AS value, rc_code, rc_name AS label FROM fims.responsibility_code ORDER BY rc_name', 'DB') ?: []]];
    }

    /* ═══════════ ENTRIES: PIS Entries → Transfer → Manual JEV → Historical Records ═══════════ */

    /** category GL => its Accumulated Depreciation account. */
    private const ACCUM = [
        '1-06-05-020' => '1-06-05-021', '1-06-05-030' => '1-06-05-031', '1-06-05-070' => '1-06-05-071', '1-06-05-080' => '1-06-05-081',
        '1-06-05-110' => '1-06-05-111', '1-06-05-130' => '1-06-05-131', '1-06-05-990' => '1-06-05-991', '1-06-06-010' => '1-06-06-011',
        '1-06-07-010' => '1-06-07-011', '1-06-99-990' => '1-06-99-991',
    ];
    /** The default account of the book value that is not covered (Loss of Assets). */
    public const LOSS_ACCOUNT = '5-05-04-090';
    /** Prompt 1 (JEV 1): Gain on Sale of Unserviceable Property / Other Assets. Prompt 2 (JEV 2): Prior Years' Credits (gain) / Prior Years' Charges (loss). */
    private const P1_GAIN = '4-05-01-170';
    private const P1_OTHER_ASSETS = '1-99-99-990';
    private const P2_GAIN = '3-01-01-010-03';
    private const P2_LOSS = '3-01-01-010-02';

    private function q($v): string
    {
        return App\QuotedValue((string) $v, App\DataType::STRING, 'DB');
    }

    private function money($v): string
    {
        return $v === null || $v === '' ? 'NULL' : (string) round((float) $v, 2);
    }

    /**
     * NO TABLE of its own: a transferred item is an ITEM of fims.property_records (line_transaction) whose status (SERV) is the PIS status 5-8 and that carries the disposal details:
     *   DISP_PROMPT 1|2 · DISP_COST · DISP_MONTHLY · DISP_PRIOR (prior year's depreciation) · DISP_BOOK · DISP_CARRY · DISP_SELL · DISP_GAIN · DISP_AT (date) · DISP_JEV (JEV id once created)
     *   DISP_NEW (the item was added to the property records by the transfer) · DISP_PREV_SERV (its status before)
     * Manual JEV = the items with no DISP_JEV, Historical Records = the items with one.
     */
    private const ITEM_KEYS = ['inv_id', 'TYPENO', 'GL', 'accnt_desc', 'GLCODE_SUB', 'inv_glcode_sub', 'PROPNO', 'SNO', 'ITEMDESC', 'MODELNO', 'DATEACQD', 'COST', 'UNIT', 'SERV', 'RCCODE', 'PROCURED_BY_DEPT', 'dept_proj_desc', 'PO_NO', 'DEPTCD', 'District', 'REMARKS'];

    private function text($v): string
    {
        return trim((string) ($v ?? ''));
    }

    /** The End-User = the code PROCURED_BY_DEPT of the PIS (the department code when it has none; the PIS sometimes sends the text "undefined" / "null" / "N/A"). */
    private function endUser($procured, $deptCd): string
    {
        $bad = fn($v) => in_array(strtolower($v), ['', 'undefined', 'null', 'n/a', '0'], true);
        $p   = $this->text($procured);
        $d   = $this->text($deptCd);

        return !$bad($p) ? $p : (!$bad($d) ? $d : '');
    }

    private function itemsOf($json): array
    {
        $a = is_string($json) ? json_decode($json, true) : $json;

        return is_array($a) ? array_values(array_filter($a, 'is_array')) : [];
    }

    /** SQL of the items of every property record row (rows whose line_transaction is not an array have none). */
    private const ELEMENTS = "jsonb_array_elements(CASE WHEN jsonb_typeof(p.line_transaction) = 'array' THEN p.line_transaction ELSE '[]'::jsonb END)";

    /** Every transferred item: [{ rid, po, item[] }]. */
    private function dispRows(): array
    {
        $out = [];
        foreach (App\ExecuteRows('SELECT p.property_record_id, p.po_number, e.elem FROM fims.property_records p CROSS JOIN LATERAL ' . self::ELEMENTS . " AS e(elem) WHERE e.elem ->> 'DISP_PROMPT' IS NOT NULL ORDER BY p.property_record_id", 'DB') ?: [] as $r) {
            $it = json_decode((string) $r['elem'], true);
            if (is_array($it) && (int) ($it['inv_id'] ?? 0) > 0) {
                $out[] = ['rid' => (int) $r['property_record_id'], 'po' => (string) $r['po_number'], 'item' => $it];
            }
        }

        return $out;
    }

    /** An item of the property records → the entry shown by the tabs (entry_id = the PIS inv_id). */
    private function shapeEntry(array $it): array
    {
        $n = fn($k) => array_key_exists($k, $it) && $it[$k] !== null && $it[$k] !== '' ? (float) $it[$k] : null;
        $serv = $this->text($it['SERV'] ?? '');

        return [
            'entry_id' => (int) $it['inv_id'], 'serv' => $serv, 'status' => self::STATUSES[$serv] ?? $serv, 'jev_prompt_type' => (string) ($it['DISP_PROMPT'] ?? '1') === '2' ? '2' : '1',
            'description' => $this->text($it['ITEMDESC'] ?? ''), 'end_user' => $this->endUser($it['PROCURED_BY_DEPT'] ?? '', $it['DEPTCD'] ?? ''), 'dept_desc' => $this->text($it['dept_proj_desc'] ?? ''), 'date_acquired' => substr($this->text($it['DATEACQD'] ?? ''), 0, 10),
            'property_no' => $this->text($it['PROPNO'] ?? ''), 'gl_code' => $this->text($it['GL'] ?? ''), 'category' => $this->text($it['accnt_desc'] ?? '') ?: 'UNCATEGORIZED', 'rc_code' => $this->text($it['RCCODE'] ?? ''), 'rc_name' => '',
            'sub_category' => $this->text($it['inv_glcode_sub'] ?? ''), 'disposed_at' => substr($this->text($it['DISP_AT'] ?? ''), 0, 10),
            'acquisition_cost' => (float) ($it['DISP_COST'] ?? 0), 'monthly_depreciation' => (float) ($it['DISP_MONTHLY'] ?? 0), 'prior_year_depreciation' => (float) ($it['DISP_PRIOR'] ?? 0), 'book_value' => (float) ($it['DISP_BOOK'] ?? 0),
            'total_carrying_amount' => $n('DISP_CARRY'), 'total_selling_price' => $n('DISP_SELL'), 'gain_on_sale' => $n('DISP_GAIN'),
            'jev_id' => (int) ($it['DISP_JEV'] ?? 0) ?: null,
        ];
    }

    /** The transferred items (shaped), those with a JEV or those without, by category. */
    private function entryList(bool $withJev, array $ids = []): array
    {
        $list = [];
        foreach ($this->dispRows() as $d) {
            $e = $this->shapeEntry($d['item']);
            if (($e['jev_id'] !== null) !== $withJev || ($ids && !in_array($e['entry_id'], $ids, true))) {
                continue;
            }
            $list[] = $e;
        }
        $rcs = [];
        foreach (App\ExecuteRows('SELECT rc_code, rc_name FROM fims.responsibility_code', 'DB') ?: [] as $r) {
            $rcs[(string) $r['rc_code']] = (string) $r['rc_name'];   // the responsibility center of the PIS RCCODE (saved on the item)
        }
        foreach ($list as $i => $e) {
            $list[$i]['rc_name'] = $rcs[$e['rc_code']] ?? '';
        }
        usort($list, fn($a, $b) => [$a['gl_code'], $a['property_no'], $a['entry_id']] <=> [$b['gl_code'], $b['property_no'], $b['entry_id']]);

        return $list;
    }

    /**
     * Changes the transferred items with these PIS inv_ids in place: $fn(item) returns the new item, or null to take it out of the property record
     * (a row that is left with no item and is no donation is deleted). One transaction. Returns the number of items changed.
     */
    private function updateItems(array $invIds, callable $fn): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $invIds), fn($i) => $i > 0)));
        if (!$ids) {
            return 0;
        }
        $in = implode(',', array_map(fn($i) => $this->q((string) $i), $ids));
        $n  = 0;
        App\Execute('BEGIN', 'DB');
        try {
            $rows = App\ExecuteRows('SELECT p.property_record_id, p.donation_details, p.line_transaction FROM fims.property_records p WHERE EXISTS (SELECT 1 FROM ' . self::ELEMENTS . " AS x(elem) WHERE x.elem ->> 'inv_id' IN ({$in})) FOR UPDATE", 'DB') ?: [];
            foreach ($rows as $row) {
                $new = [];
                foreach ($this->itemsOf($row['line_transaction']) as $it) {
                    if (in_array((int) ($it['inv_id'] ?? 0), $ids, true) && isset($it['DISP_PROMPT'])) {
                        $r = $fn($it);
                        $n++;
                        if ($r !== null) {
                            $new[] = $r;
                        }
                    } else {
                        $new[] = $it;
                    }
                }
                $rid = (int) $row['property_record_id'];
                if (!$new && $row['donation_details'] === null) {
                    App\Execute("DELETE FROM fims.property_records WHERE property_record_id = {$rid}", 'DB');
                } else {
                    App\Execute('UPDATE fims.property_records SET line_transaction = ' . $this->q(json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . "::jsonb, updated_at = CURRENT_TIMESTAMP WHERE property_record_id = {$rid}", 'DB');
                }
            }
            App\Execute('COMMIT', 'DB');
        } catch (\Throwable $e) {
            App\Execute('ROLLBACK', 'DB');
            throw $e;
        }

        return $n;
    }

    /** POST /asset-disposal/transfer { inv_id, jev_prompt_type, total_carrying_amount?, total_selling_price?, gain_on_sale? } — the PIS item takes its status (5-8) in the property records and its disposal details. */
    public function transfer(array $body, int $userId): array
    {
        try {
            $invId = (int) ($body['inv_id'] ?? 0);
            $raw   = null;
            foreach (array_keys(self::STATUSES) as $serv) {
                [$rows, $err] = $this->statusRows((string) $serv);
                if ($err !== null) {
                    return ['success' => false, 'message' => $err];
                }
                foreach ($rows as $r) {
                    if ((int) ($r['inv_id'] ?? 0) === $invId) {
                        $raw = $r;
                        break 2;
                    }
                }
            }
            if (!$raw) {
                return ['success' => false, 'message' => 'This item is not in the Pending Entries.', 'httpCode' => 409];
            }
            foreach ($this->dispRows() as $d) {
                if ((int) $d['item']['inv_id'] === $invId) {
                    return ['success' => false, 'message' => 'This item is already transferred.', 'httpCode' => 409];
                }
            }
            $cost  = (float) ($raw['COST'] ?? 0);
            $date  = substr($this->text($raw['DATEACQD'] ?? ''), 0, 10);
            $base  = round($cost * self::DEPRECIABLE_RATE, 2);
            $month = $cost > 0 ? round($base / self::USEFUL_LIFE_MONTHS, 2) : 0.0;
            $book  = round($cost - min(round($month * $this->monthsSince($date), 2), $base), 2);
            $prompt = (string) ($body['jev_prompt_type'] ?? '1') === '2' ? '2' : '1';   // Select Prompt
            $disp   = ['DISP_PROMPT' => $prompt, 'DISP_COST' => $cost, 'DISP_MONTHLY' => $month, 'DISP_PRIOR' => min(round($month * 12, 2), $base), 'DISP_BOOK' => $book, 'DISP_AT' => date('Y-m-d')];
            [$disp, $edits, $err] = $this->details($body, $disp);   // the user may change the details of the PIS item, the book value included
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            $disp = array_merge($disp, $this->worksheet($body, $prompt, (float) $disp['DISP_BOOK']));
            $serv = (string) (int) $raw['SERV'];
            $json = fn(array $items) => $this->q(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '::jsonb';
            $by   = $userId > 0 ? $userId : 'NULL';
            $in   = $this->q((string) $invId);

            // the responsibility center: the one of the PIS RCCODE, or of the row the item is already in; when neither is found the user must select one
            $rcCode  = $this->text($raw['RCCODE'] ?? '');
            $rcMatch = $rcCode !== '' ? App\ExecuteRow('SELECT rc_id, rc_code FROM fims.responsibility_code WHERE rc_code = ' . $this->q($rcCode), 'DB') : null;
            $have    = App\ExecuteRow('SELECT p.rc_id FROM fims.property_records p WHERE EXISTS (SELECT 1 FROM ' . self::ELEMENTS . " AS x(elem) WHERE x.elem ->> 'inv_id' = {$in})", 'DB');
            $rcPick  = null;
            $sel     = $this->text($body['rc_id'] ?? '');   // the center chosen by the user (allowed even when the PIS gave one)
            if ($sel === '' && !$rcMatch && !($have && $this->text($have['rc_id'] ?? '') !== '')) {
                return ['success' => false, 'message' => 'Select the responsibility center: ' . ($rcCode !== '' ? "the PIS code {$rcCode} matches none" : 'the PIS has none for this item') . '.', 'httpCode' => 422];
            }
            if ($sel !== '') {
                $rcPick = App\ExecuteRow('SELECT rc_id, rc_code FROM fims.responsibility_code WHERE rc_id = ' . $this->q($sel), 'DB');
                if (!$rcPick) {
                    return ['success' => false, 'message' => 'The selected responsibility center was not found.', 'httpCode' => 422];
                }
                $edits['RCCODE'] = $rcPick['rc_code'];   // the item's own center
            }
            $q   = $rcPick ? $this->q($rcPick['rc_id']) : '';
            // the row takes it when it has none or holds only this item; a PO row shared with other items keeps its center
            $rcSet = $rcPick ? ", rc_id = CASE WHEN donation_details IS NULL AND (COALESCE(rc_id, '') = '' OR (jsonb_typeof(line_transaction) = 'array' AND jsonb_array_length(line_transaction) = 1)) THEN {$q} ELSE rc_id END" : '';
            $rcAdd = $rcPick ? ", rc_id = COALESCE(NULLIF(rc_id, ''), {$q})" : '';   // appended to the row of its PO: that row's center stays

            App\Execute('BEGIN', 'DB');
            try {
                $row = App\ExecuteRow('SELECT p.property_record_id, p.line_transaction FROM fims.property_records p WHERE EXISTS (SELECT 1 FROM ' . self::ELEMENTS . " AS x(elem) WHERE x.elem ->> 'inv_id' = {$in}) FOR UPDATE", 'DB');
                if ($row) {                                   // the item is already in the property records: its status changes, in place
                    $items = $this->itemsOf($row['line_transaction']);
                    foreach ($items as $i => $it) {
                        if ((int) ($it['inv_id'] ?? 0) === $invId) {
                            $items[$i] = array_merge($it, $edits, ['DISP_PREV_SERV' => $this->text($it['SERV'] ?? '')], $disp, ['SERV' => $serv]);
                        }
                    }
                    App\Execute('UPDATE fims.property_records SET line_transaction = ' . $json($items) . $rcSet . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE property_record_id = " . (int) $row['property_record_id'], 'DB');
                } else {                                      // not there: it is added to the property records (the row of its PO, or its own) with the status 5-8
                    $item = [];
                    foreach (self::ITEM_KEYS as $k) {
                        $v = $raw[$k] ?? null;
                        $item[$k] = in_array($k, ['inv_id', 'GLCODE_SUB'], true) ? ($v === null || $v === '' ? null : (int) $v) : ($k === 'COST' ? (float) ($v ?? 0) : $this->text($v));
                    }
                    $item = array_merge($item, $edits, ['SERV' => $serv, 'DISP_NEW' => true], $disp);
                    $po   = $this->text($raw['PO_NO'] ?? '');
                    $po   = ($po === '' || strtoupper($po) === 'N/A') ? 'DISP-' . $invId : $po;
                    $cur  = App\ExecuteRow('SELECT property_record_id, line_transaction FROM fims.property_records WHERE po_number = ' . $this->q($po) . ' FOR UPDATE', 'DB');
                    if ($cur) {
                        App\Execute('UPDATE fims.property_records SET line_transaction = ' . $json(array_merge($this->itemsOf($cur['line_transaction']), [$item])) . $rcAdd . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE property_record_id = " . (int) $cur['property_record_id'], 'DB');
                    } else {
                        $rc = $rcPick ?: $rcMatch;
                        App\Execute('INSERT INTO fims.property_records (po_number, rc_id, line_transaction, created_by) VALUES (' . $this->q($po) . ', ' . ($rc ? $this->q($rc['rc_id']) : 'NULL') . ', ' . $json([$item]) . ", {$by})", 'DB');
                    }
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            return ['success' => true, 'message' => 'Disposal entry created. Find it in Manual JEV.', 'data' => ['entry_id' => $invId]];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::transfer ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the disposal entry.'];
        }
    }

    /**
     * The details the user may change (Transfer window and Edit of Manual JEV): description, end_user, date_acquired, property_no and the amounts acquisition_cost, monthly_depreciation, prior_year_depreciation, book_value.
     * Only the keys sent are applied. Returns [disp (the DISP_ amounts changed), edits (the item's own keys changed), error|null].
     */
    private function details(array $b, array $disp): array
    {
        $edits = [];
        foreach (['description' => 'ITEMDESC', 'end_user' => 'PROCURED_BY_DEPT', 'property_no' => 'PROPNO'] as $k => $key) {
            if (array_key_exists($k, $b)) {
                $v = mb_substr($this->text($b[$k]), 0, $k === 'description' ? 2000 : 255);
                if ($k === 'description' && $v === '') {
                    return [$disp, [], 'The description cannot be empty.'];
                }
                $edits[$key] = $v;
            }
        }
        if (array_key_exists('date_acquired', $b) && $this->text($b['date_acquired']) !== '') {
            $d = $this->text($b['date_acquired']);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || !strtotime($d)) {
                return [$disp, [], 'The acquisition date is not valid.'];
            }
            $edits['DATEACQD'] = $d;
        }
        foreach (['acquisition_cost' => 'DISP_COST', 'monthly_depreciation' => 'DISP_MONTHLY', 'prior_year_depreciation' => 'DISP_PRIOR', 'book_value' => 'DISP_BOOK'] as $k => $key) {
            if (array_key_exists($k, $b) && $b[$k] !== '' && $b[$k] !== null) {
                $v = round((float) $b[$k], 2);
                if ($v < 0) {
                    return [$disp, [], 'The amounts cannot be negative.'];
                }
                $disp[$key] = $v;
            }
        }
        if ((float) $disp['DISP_BOOK'] > (float) $disp['DISP_COST'] + 0.004) {
            return [$disp, [], 'The book value cannot be more than the acquisition cost.'];
        }

        return [$disp, $edits, null];
    }

    /** The worksheet of the prompt: Prompt 1 Total Carrying Value / Total Selling Price (gain = book value / carrying value x selling price unless typed); Prompt 2 only the Appraised Value / Gain on Sale. */
    private function worksheet(array $b, string $prompt, float $book): array
    {
        $carry = ($prompt === '2' || ($b['total_carrying_amount'] ?? '') === '') ? null : (float) $b['total_carrying_amount'];
        $sell  = ($prompt === '2' || ($b['total_selling_price'] ?? '') === '') ? null : (float) $b['total_selling_price'];
        $gain  = ($b['gain_on_sale'] ?? '') === '' ? null : (float) $b['gain_on_sale'];
        if ($gain === null && $carry !== null && $carry != 0.0 && $sell !== null) {
            $gain = round(($book / $carry) * $sell, 2);
        }

        return ['DISP_CARRY' => $carry, 'DISP_SELL' => $sell, 'DISP_GAIN' => $gain];
    }

    /** POST /asset-disposal/entry-update { entry_id, jev_prompt_type, description?, end_user?, date_acquired?, property_no?, acquisition_cost?, monthly_depreciation?, prior_year_depreciation?, book_value?, total_carrying_amount?, total_selling_price?, gain_on_sale? } — edits an entry with no JEV. */
    public function update(array $body): array
    {
        try {
            $id  = (int) ($body['entry_id'] ?? 0);
            $cur = null;
            foreach ($this->dispRows() as $d) {
                if ((int) $d['item']['inv_id'] === $id && empty($d['item']['DISP_JEV'])) {
                    $cur = $d['item'];
                    break;
                }
            }
            if (!$cur) {
                return ['success' => false, 'message' => 'Only an entry with no JEV can be edited.', 'httpCode' => 409];
            }
            $prompt = (string) $cur['DISP_PROMPT'] === '2' ? '2' : '1';   // the prompt chosen at Transfer cannot be changed
            $disp   = array_merge(array_intersect_key($cur, array_flip(['DISP_COST', 'DISP_MONTHLY', 'DISP_PRIOR', 'DISP_BOOK'])), ['DISP_PROMPT' => $prompt]);
            [$disp, $edits, $err] = $this->details($body, $disp);
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            $disp = array_merge($disp, $this->worksheet($body, $prompt, (float) $disp['DISP_BOOK']));
            $rcSet = '';
            if ($this->text($body['rc_id'] ?? '') !== '') {   // the responsibility center chosen (the item's own RCCODE; its row too when it has none or holds only this item — a PO row shared with other items keeps its center)
                $rc = App\ExecuteRow('SELECT rc_id, rc_code FROM fims.responsibility_code WHERE rc_id = ' . $this->q($this->text($body['rc_id'])), 'DB');
                if (!$rc) {
                    return ['success' => false, 'message' => 'The selected responsibility center was not found.', 'httpCode' => 422];
                }
                $edits['RCCODE'] = $rc['rc_code'];
                $rcSet = $this->q($rc['rc_id']);
            }
            $this->updateItems([$id], fn(array $it) => array_merge($it, $edits, $disp));
            if ($rcSet !== '') {
                App\Execute('UPDATE fims.property_records p SET rc_id = ' . $rcSet . ' WHERE p.donation_details IS NULL AND (p.rc_id IS NULL OR p.rc_id = \'\' OR (jsonb_typeof(p.line_transaction) = \'array\' AND jsonb_array_length(p.line_transaction) = 1)) AND EXISTS (SELECT 1 FROM ' . self::ELEMENTS . " AS x(elem) WHERE x.elem ->> 'inv_id' = " . $this->q((string) $id) . ')', 'DB');
            }

            return ['success' => true, 'message' => 'The entry was updated.'];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::update ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to update the entry.'];
        }
    }

    /** GET /asset-disposal/manual-jev — the transferred items with no JEV yet. */
    public function manualJev(): array
    {
        try {
            return ['success' => true, 'data' => ['rows' => $this->entryList(false)]];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::manualJev ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Manual JEV entries.'];
        }
    }

    /** POST /asset-disposal/entry-remove { entry_id } — an entry with no JEV goes back to the PIS Entries: the item gets its status back (or leaves the property records when the transfer added it). */
    public function remove(int $entryId): array
    {
        try {
            if (!$this->entryList(false, [$entryId])) {
                return ['success' => false, 'message' => 'Only an entry with no JEV can be removed.', 'httpCode' => 409];
            }
            $this->updateItems([$entryId], function (array $it) {
                if (!empty($it['DISP_NEW'])) {
                    return null;
                }
                $it['SERV'] = $this->text($it['DISP_PREV_SERV'] ?? '');
                foreach (array_keys($it) as $k) {
                    if (str_starts_with($k, 'DISP_')) {
                        unset($it[$k]);
                    }
                }

                return $it;
            });

            return ['success' => true, 'message' => 'The entry was removed; the item is back in the Pending Entries.'];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::remove ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to remove the entry.'];
        }
    }

    /** The property categories (by GL code), shown as cards of Disposed Assets even with no asset. */
    private const CATEGORIES = [
        '1-06-05-020' => 'Office Equipment', '1-06-05-030' => 'Info. And Comm. Tech. Equip.', '1-06-05-070' => 'Communication Equipment', '1-06-05-080' => 'Construction & Heavy Equip.',
        '1-06-05-110' => 'Medical Equipment', '1-06-05-130' => 'Sports Equipment', '1-06-05-990' => 'Other Machinery & Equipment', '1-06-06-010' => 'Motor Vehicles',
        '1-06-07-010' => 'Furniture & Fixtures', '1-06-99-990' => 'Other Property, Plant & Equipment',
    ];

    /**
     * GET /asset-disposal/disposed — the DISPOSED ASSETS: the dropped items whose disposal JEV is POSTED (the ones that no longer show in Property Records / Donated Assets), with the breakdown by category.
     * { rows[] (the entry + jev_no, jev_date, accumulated_depreciation), categories[{gl, name, count, cost, accum, book}] }
     */
    public function disposed(): array
    {
        try {
            $rows  = $this->entryList(true);
            $ids   = array_values(array_unique(array_map('intval', array_column($rows, 'jev_id'))));
            $jevs  = [];
            if ($ids) {
                foreach (App\ExecuteRows("SELECT j.jev_id, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date FROM fims.journal_entry_vouchers j JOIN fims.settings_status st ON st.id = j.status_id AND st.name = 'POSTED' WHERE j.jev_id IN (" . implode(',', $ids) . ')', 'DB') ?: [] as $j) {
                    $jevs[(int) $j['jev_id']] = $j;
                }
            }
            $out = [];
            foreach ($rows as $r) {
                if (!isset($jevs[(int) $r['jev_id']])) {
                    continue;   // its JEV is not posted yet: the asset is still in the property records
                }
                $r['jev_no']   = (string) $jevs[(int) $r['jev_id']]['jev_no'];
                $r['jev_date'] = (string) $jevs[(int) $r['jev_id']]['jev_date'];
                $r['accumulated_depreciation'] = round($r['acquisition_cost'] - $r['book_value'], 2);
                $out[] = $r;
            }
            $cats = [];
            foreach (self::CATEGORIES as $gl => $name) {
                $in = array_values(array_filter($out, fn($r) => $r['gl_code'] === $gl));
                $cats[] = ['gl' => $gl, 'name' => $name, 'count' => count($in), 'cost' => round(array_sum(array_column($in, 'acquisition_cost')), 2),
                           'accum' => round(array_sum(array_column($in, 'accumulated_depreciation')), 2), 'book' => round(array_sum(array_column($in, 'book_value')), 2)];
            }
            usort($out, fn($a, $b) => [$b['jev_date'], $a['gl_code'], $a['property_no']] <=> [$a['jev_date'], $b['gl_code'], $b['property_no']]);

            return ['success' => true, 'data' => ['rows' => $out, 'categories' => $cats]];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::disposed ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the disposed assets.'];
        }
    }

    /** GET /asset-disposal/historical — the JEVs of the entries, each with its items and lines, the latest first. */
    public function historical(): array
    {
        try {
            $by = [];
            foreach ($this->entryList(true) as $r) {
                $by[(int) $r['jev_id']]['items'][] = $r;
            }
            foreach ($by as $id => $g) {
                $j = App\ExecuteRow("SELECT j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date, st.name AS jev_status, bk.name AS book_name, j.particulars FROM fims.journal_entry_vouchers j LEFT JOIN fims.settings_status st ON st.id = j.status_id LEFT JOIN fims.books bk ON bk.book_id = j.book_id WHERE j.jev_id = {$id}", 'DB') ?: [];
                $by[$id] = ['jev_id' => $id, 'jev_no' => $j['jev_no'] ?? '', 'jev_date' => $j['jev_date'] ?? null, 'jev_status' => $j['jev_status'] ?? null, 'book_name' => $j['book_name'] ?? null, 'particulars' => $j['particulars'] ?? '',
                            'cost' => round(array_sum(array_column($g['items'], 'acquisition_cost')), 2), 'book' => round(array_sum(array_column($g['items'], 'book_value')), 2), 'items' => $g['items']];
                $by[$id]['accum'] = round($by[$id]['cost'] - $by[$id]['book'], 2);
                $by[$id]['lines'] = App\ExecuteRows('SELECT l.account_code, c.account_title, l.debit, l.credit FROM fims.journal_entry_voucher_lines l LEFT JOIN fims.chart_of_accounts c ON c.account_code = l.account_code WHERE l.jev_id = ' . $id . ' ORDER BY l.line_number', 'DB') ?: [];
            }
            krsort($by);

            return ['success' => true, 'data' => ['jevs' => array_values($by)]];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::historical ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the Historical Records.'];
        }
    }

    /** "a, b and c" */
    private function listOf(array $v): string
    {
        $v = array_values(array_unique(array_filter($v, fn($x) => $x !== '')));
        if (count($v) <= 1) {
            return $v[0] ?? '';
        }

        return implode(', ', array_slice($v, 0, -1)) . ' and ' . end($v);
    }

    /**
     * The particulars of the JEV. Prompt 1: "To recognize dropping of unserviceable PE's … via public bidding. See attached documents." Prompt 2: "To recognize the dropping in the books of account of the unserviceable {Computer Desktop} of {Region 12} disposed of through sale dated 3/25/25. See attached documents."
     *   {item}   the sub category of the items (the description when it has none) · {Region}  the part of the end-user before " - " ("Region 12 - …") · date  the date of the entry (Transfer)
     *   the wording follows the Type of Disposal: Disposed → "disposed of through sale dated", Destroyed → "destroyed on", Donation → "donated on", Transfer → "transferred on"
     */
    private function particulars(array $items, string $prompt, string $account = 'Other Assets'): string
    {
        if ($prompt !== '2') {   // Prompt 1: the account of the credit (Other Assets) in the sentence
            return "To recognize the dropping of unserviceable PE's recorded in the {$account} account disposed of through sale via public bidding. See attached documents.";
        }
        $names = $regions = $dates = $types = [];
        foreach ($items as $r) {
            $n = $this->text($r['sub_category'] ?? '');
            if ($n === '') {
                $n = trim(preg_split('/\R/', $this->text($r['description']))[0] ?? '');
                $n = mb_strlen($n) > 60 ? rtrim(mb_substr($n, 0, 60)) . '…' : $n;
            }
            $names[] = ucwords(mb_strtolower($n));
            $u = $this->text($r['dept_desc'] ?? '') ?: $this->text($r['end_user']);   // "Region 12 - …" (the department name), else the code
            $regions[] = trim(explode(' - ', $u)[0]);
            if (($r['disposed_at'] ?? '') !== '') {
                $dates[] = date('n/j/y', strtotime($r['disposed_at']));
            }
            $types[] = (string) $r['serv'];
        }
        $t = array_values(array_unique($types));
        $how = count($t) === 1 ? ['5' => 'disposed of through sale dated', '6' => 'destroyed on', '7' => 'donated on', '8' => 'transferred on'][$t[0]] ?? 'disposed of dated' : 'disposed of dated';
        $date = $this->listOf($dates);

        return 'To recognize the dropping in the books of account of the unserviceable ' . $this->listOf($names)
            . ($this->listOf($regions) !== '' ? ' of ' . $this->listOf($regions) : '') . ' ' . $how . ($date !== '' ? ' ' . $date : '') . '. See attached documents.';
    }

    /** The entries (no JEV yet) with these ids. */
    private function pending(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));

        return $ids ? $this->entryList(false, $ids) : [];
    }

    /**
     * GET /asset-disposal/proforma?ids=1,2 — the pro-forma JEV of the entries (all of the SAME prompt; the user may change every row — any account of the chart —, the amounts and add rows; debit = credit):
     *   Prompt 1 (JEV 1 - Reclassification & Lot Allocation): Debit 4-05-01-170 Gain on Sale (the gain, up to the book value) · Debit Loss of Assets 5-05-04-090 (the rest) · Credit 1-99-99-990 Other Assets (the book value)
     *   Prompt 2 (JEV 2 - Sale Finalization & Gain/Loss):     Debit 3-01-01-010-03 (gain) · Debit 3-01-01-010-02 (loss) · per category Debit its Accumulated Depreciation, Credit its asset account (the cost)
     */
    public function proforma(array $ids): array
    {
        try {
            $items = $this->pending($ids);
            if (!$items) {
                return ['success' => false, 'message' => 'Select the entries to create the JEV for.'];
            }
            $accum = $cost = [];
            $book  = 0.0;
            foreach ($items as $r) {
                $gl = (string) $r['gl_code'];
                $ac = self::ACCUM[$gl] ?? '';
                if ($ac === '') {
                    return ['success' => false, 'message' => 'No Accumulated Depreciation account is set for the category ' . $gl . ' (' . $r['category'] . ').'];
                }
                $accum[$ac] = round(($accum[$ac] ?? 0) + $r['acquisition_cost'] - $r['book_value'], 2);   // accumulated depreciation = cost - book value
                $cost[$gl]  = round(($cost[$gl] ?? 0) + $r['acquisition_cost'], 2);
                $book       = round($book + $r['book_value'], 2);
            }
            $prompts = array_values(array_unique(array_map(fn($r) => (string) $r['jev_prompt_type'], $items)));
            if (count($prompts) > 1) {
                return ['success' => false, 'message' => 'The selection mixes Prompt 1 and Prompt 2 entries, which use different JEV structures. Filter the Prompt and select again.'];
            }
            $prompt = $prompts[0];
            $gain   = round(array_sum(array_map(fn($r) => (float) ($r['gain_on_sale'] ?? 0), $items)), 2);
            $codes  = array_values(array_unique(array_merge(array_keys($accum), array_keys($cost), [self::LOSS_ACCOUNT, self::P1_GAIN, self::P1_OTHER_ASSETS, self::P2_GAIN, self::P2_LOSS])));
            $titles = [];
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map([$this, 'q'], $codes)) . ')', 'DB') ?: [] as $t) {
                $titles[$t['account_code']] = $t['account_title'];
            }
            $line = fn(string $c, float $d, float $cr) => ['account_code' => $c, 'account_title' => $titles[$c] ?? $c, 'debit' => $d, 'credit' => $cr];
            $lines = [];
            if ($prompt === '1') {
                // JEV 1 — Reclassification & Lot Allocation: Debit Gain on Sale (the entries' gain, up to the book value), Debit Loss (what the gain does not cover), Credit Other Assets (the book value)
                $g = min($gain, $book);
                if ($g > 0) {
                    $lines[] = $line(self::P1_GAIN, $g, 0);
                }
                if (round($book - $g, 2) > 0) {
                    $lines[] = $line(self::LOSS_ACCOUNT, round($book - $g, 2), 0);
                }
                if ($book > 0) {
                    $lines[] = $line(self::P1_OTHER_ASSETS, 0, $book);
                }
            } else {
                // JEV 2 — Sale Finalization & Gain/Loss: Debit Gain (up to the book value) and Loss (the rest) of the Accumulated Surplus/(Deficit), Debit each category's Accumulated Depreciation, Credit each category's asset (the cost)
                $g = min($gain, $book);
                if ($g > 0) {
                    $lines[] = $line(self::P2_GAIN, $g, 0);
                }
                if (round($book - $g, 2) > 0) {
                    $lines[] = $line(self::P2_LOSS, round($book - $g, 2), 0);
                }
                foreach ($accum as $c => $a) {
                    if ($a > 0) {
                        $lines[] = $line($c, $a, 0);
                    }
                }
                foreach ($cost as $c => $a) {
                    if ($a > 0) {
                        $lines[] = $line($c, 0, $a);
                    }
                }
            }

            return ['success' => true, 'data' => [
                'items' => $items,
                'prompt' => $prompt,
                'particulars' => $this->particulars($items, $prompt, (string) ($titles[self::P1_OTHER_ASSETS] ?? 'Other Assets')),
                'lines' => $lines,
                'accounts' => App\ExecuteRows("SELECT account_code AS code, account_title AS title FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = 'Active' ORDER BY account_code", 'DB') ?: [],
                'books' => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
            ]];
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::proforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the pro-forma.'];
        }
    }

    /** POST /asset-disposal/jev-submit { ids[], book_id, particulars?, entries[{account_code, debit, credit}] } — creates the JEV, sends it for approval and links the entries to it. */
    public function submit(array $body, int $userId): array
    {
        try {
            $ids  = is_array($body['ids'] ?? null) ? $body['ids'] : [];
            $book = (int) ($body['book_id'] ?? 0);
            $pf   = $this->proforma($ids);
            if (empty($pf['success'])) {
                return $pf;
            }
            $d = $pf['data'];
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            $allowed = [];
            foreach ($d['accounts'] as $a) {
                $allowed[$a['code']] = true;
            }
            $lines = [];
            $dr = $cr = 0.0;
            foreach (is_array($body['entries'] ?? null) ? $body['entries'] : $d['lines'] as $e) {
                $code = trim((string) ($e['account_code'] ?? ''));
                $deb  = round((float) ($e['debit'] ?? 0), 2);
                $crd  = round((float) ($e['credit'] ?? 0), 2);
                if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                    continue;
                }
                if (!isset($allowed[$code])) {
                    return ['success' => false, 'message' => 'Choose an account for every row.'];
                }
                if ($deb < 0 || $crd < 0 || ($deb > 0) === ($crd > 0)) {
                    return ['success' => false, 'message' => 'Every row needs either a Debit or a Credit amount.'];
                }
                $lines[] = ['account_code' => $code, 'debit' => $deb, 'credit' => $crd];
                $dr += $deb;
                $cr += $crd;
            }
            if (!$lines || round($dr, 2) <= 0 || abs($dr - $cr) > 0.004) {
                return ['success' => false, 'message' => 'The entries must have an amount and Debit and Credit must be equal.'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $d['particulars'];
            $voucher = new DisbursementVoucherService();
            $result  = $voucher->createStandaloneJev(['jev_date' => date('Y-m-d'), 'book_id' => $book, 'particulars' => $particulars, 'lines' => $lines], $userId);
            if (!empty($result['success'])) {
                $jevId = (int) $result['data']['jev_id'];
                $this->updateItems(array_map(fn($r) => (int) $r['entry_id'], $d['items']), function (array $it) use ($jevId) {
                    $it['DISP_JEV'] = $jevId;

                    return $it;
                });
                $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);
                $result['data']['jev_status'] = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';
                $result['message'] = !empty($sub['success'])
                    ? 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.'
                    : 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }

            return $result;
        } catch (\Throwable $e) {
            App\LogError('AssetDisposalService::submit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the JEV.'];
        }
    }

    /** The PAR items of one PIS status, cached 5 minutes. Returns [rows[], error|null]. */
    private function statusRows(string $serv): array
    {
        $base  = rtrim((string) App\Env('PIS_API_BASE_URL', 'https://apigenerator.staging.nha.gov.ph/api'), '/');
        $token = trim((string) App\Env('PIS_DONATION_TOKEN', ''));
        if ($token === '') {
            return [[], 'The access token of the Property Inventory System is not set (PIS_DONATION_TOKEN in .env).'];
        }
        $cache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fims_pis_serv' . $serv . '_' . md5($base . $token) . '.json';
        if (is_file($cache) && time() - (int) @filemtime($cache) < 300) {
            $hit = json_decode((string) @file_get_contents($cache), true);
            if (is_array($hit)) {
                return [$hit, null];
            }
        }
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$json, $err] = $this->request($base, $token, ['SERV' => $serv, 'page' => $page, 'pageSize' => 1000]);
            if ($err !== null) {
                return [[], $err];
            }
            $data  = is_array($json['data'] ?? null) ? $json['data'] : [];
            $total = (int) ($json['pagination']['total'] ?? count($data));
            $all   = array_merge($all, $data);
            if (!$data || count($all) >= $total) {
                break;
            }
        }
        $rows = array_values(array_filter($all, fn($r) => trim((string) ($r['TYPENO'] ?? '')) === self::PROPERTY_TYPENO && trim((string) ($r['SERV'] ?? '')) === $serv && str_starts_with(trim((string) ($r['GL'] ?? '')), self::PPE_GL_PREFIX)));
        @file_put_contents($cache, json_encode($rows, JSON_UNESCAPED_UNICODE));

        return [$rows, null];
    }

    /** One PIS request. Returns [json|null, error|null]. */
    private function request(string $base, string $token, array $query): array
    {
        $ch = curl_init($base . '/inventory_by_status?' . http_build_query($query));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 40,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'Authorization: Bearer ' . $token],
        ]);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return [null, 'The Property Inventory System could not be reached' . ($err !== '' ? " ({$err})" : '') . '.'];
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            return [null, "The Property Inventory System returned an unreadable response (HTTP {$http})."];
        }
        if ($http === 401 || $http === 403) {
            return [null, 'The Property Inventory System refused the access token. Check PIS_DONATION_TOKEN in .env.'];
        }
        if (empty($json['success'])) {
            return [null, (string) ($json['message'] ?? "The Property Inventory System returned an error (HTTP {$http}).")];
        }

        return [$json, null];
    }

    private function monthsSince(string $date): int
    {
        if ($date === '' || !strtotime($date)) {
            return 0;
        }
        $a = new \DateTime($date);
        $b = new \DateTime('today');

        return max(0, ((int) $b->format('Y') - (int) $a->format('Y')) * 12 + ((int) $b->format('n') - (int) $a->format('n')));
    }
}
