<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Property Records — the user SEARCHES a PO number in the NHA Property Inventory System (PIS), PICKS items and SAVES them.
 * Only a PO that is already in the IAR module (fims.inspection_acceptance_report.po_number) can be searched or saved: any other PO is refused
 * with "…is not in the IAR module" (checked in search() AND save(); the PO may be typed with or without this system's "PO-" prefix).
 *
 *   search(po)       PIS  GET {PIS_API_BASE_URL}/inventory_by_po?page=&pageSize=&PO_NO=   Authorization: Bearer {PIS_API_TOKEN}
 *                    (both in .env, never in code or in the browser) → the PO's items with status 1-4, which of them are already saved,
 *                    and the PO's ONE responsibility center.
 *   save(po, ids)    stores only the selected items (and only the PIS fields in SAVED_KEYS) in fims.property_records — one row per PO,
 *                    the items in its line_transaction JSONB array (see 34 - fims_property_records.sql). The PIS is asked again on
 *                    save: nothing the browser sends except the PO number and the chosen inv_id values is trusted.
 *   listSaved()      what is saved, for the page's cards and table.
 *
 * Status (PIS "SERV") that can be searched / saved: 1 Issued · 2 Returned: Unserviceable · 3 Returned: Serviceable · 4 Donation
 * (5 Dropped: Disposed · 6 Dropped: Destroyed · 7 Dropped: Donation · 8 Dropped: Transfer are not offered). The PIS API itself only allows
 * the PO_NO filter, so the status is filtered here.
 *
 * ONE responsibility center per PO (fims.responsibility_code), the first that matches:
 *   1) PIS RCCODE            = responsibility_code.rc_code                 → 'RC code'
 *   2) PIS department / district text (dept_proj_desc, District, DEPTCD) = the name of a responsibility center → 'Department / District'
 *   3) the responsibility center of the PO in the IAR module (budget allocation RFA of that PO)             → 'IAR purchase order'
 * When several items point to different centers inside one step, the center most items point to wins.
 */
class PropertyRecordService
{
    private string $t = 'fims.property_records';

    /** The PIS fields that are saved — under the PIS's own names. */
    private const SAVED_KEYS = [
        'inv_id', 'TYPENO', 'GL', 'accnt_desc', 'GLCODE_SUB', 'inv_glcode_sub', 'PROPNO', 'SNO', 'ITEMDESC', 'MODELNO',
        'DATEACQD', 'COST', 'UNIT', 'SERV', 'RCCODE', 'dept_proj_desc', 'PO_NO', 'DEPTCD', 'District',
    ];

    /** PIS TYPENO of a property record (PAR). Any other type (e.g. 2) is not a property record: it is shown with a warning and cannot be saved. */
    private const PROPERTY_TYPENO = '1';

    /** SERV codes that can be searched / saved. */
    private const VISIBLE_STATUSES = ['1', '2', '3', '4'];

    private const STATUS_LABELS = [
        '1' => 'Issued',
        '2' => 'Unserviceable',
        '3' => 'Returned: Serviceable',
        '4' => 'Donation',
        '5' => 'Dropped: Disposed',      // 5-8: set by Asset Disposal → Transfer (the item keeps its disposal details, DISP_*, in line_transaction)
        '6' => 'Dropped: Destroyed',
        '7' => 'Dropped: Donation',
        '8' => 'Dropped: Transfer',
        'SERVICEABLE' => 'Serviceable',   // an item with no status of its own (added from the IAR module / a donation / saved without one)
    ];

    /** The property categories of the register, by GL code (shown as cards even with no record). */
    private const CATEGORIES = [
        '1-06-05-020' => 'Office Equipment',
        '1-06-05-030' => 'Info. And Comm. Tech. Equip.',
        '1-06-05-070' => 'Communication Equipment',
        '1-06-05-080' => 'Construction & Heavy Equip.',
        '1-06-05-110' => 'Medical Equipment',
        '1-06-05-130' => 'Sports Equipment',
        '1-06-05-990' => 'Other Machinery & Equipment',
        '1-06-06-010' => 'Motor Vehicles',
        '1-06-07-010' => 'Furniture & Fixtures',
        '1-06-99-990' => 'Other Property, Plant & Equipment',
    ];

    /** Straight-line depreciation of a PAR unit (same convention as the accounting register): 60 months, 10% salvage; ICS never depreciates. */
    private const USEFUL_LIFE_MONTHS = 60;
    private const DEPRECIABLE_RATE   = 0.9;

    /** PIS "UNIT" is a code, not a label. */
    private const UNIT_LABELS = ['1' => 'PCS', '2' => 'UNIT', '3' => 'SET'];

    private const PAGE_SIZE = 100;
    private const MAX_PAGES = 30;       // safety cap per PO


    /**
     * The items entered in the IAR module (fims.inspection_acceptance_report → line_transaction[].items) whose account is one of the
     * property categories (CATEGORIES, or a sub-ledger of one). One entry per item:
     *   { po_number, iar_number, dr_number, rc_id, rc_name, account_code, account_title, description, serial_no, property_no,
     *     date_acquired (the delivery date of its DR), amount (acquisition cost) }
     * The item's account is the one stored with it; an older item without one is matched to the account row of the same amount
     * (or, failing that, the account rows of 50,000 or more in order). The responsibility center is the PO's (the RFA's requesting RC).
     */
    public function iarItems(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT i.po_number, i.iar_number, i.line_transaction, a.requesting_rc_id AS rc_id, rc.rc_name
                   FROM fims.inspection_acceptance_report i
                   LEFT JOIN LATERAL (
                        SELECT ba.requesting_rc_id FROM fims.budget_allocation ba
                         WHERE ba.po_number = i.po_number AND UPPER(COALESCE(ba.allocation_type, '')) = 'RFA' AND ba.deleted_at IS NULL
                         ORDER BY ba.created_at DESC, ba.allocation_id DESC LIMIT 1
                   ) a ON TRUE
                   LEFT JOIN fims.responsibility_code rc ON rc.rc_id = a.requesting_rc_id
                  ORDER BY i.iar_number",
                'DB'
            ) ?: [];
            $out = [];
            foreach ($rows as $r) {
                $drs = is_string($r['line_transaction']) ? json_decode($r['line_transaction'], true) : $r['line_transaction'];
                foreach (is_array($drs) ? $drs : [] as $dr) {
                    $items   = array_values(array_filter(is_array($dr['items'] ?? null) ? $dr['items'] : [], 'is_array'));
                    $entries = array_values(array_filter(is_array($dr['lines'] ?? null) ? $dr['lines'] : [], 'is_array'));
                    if (!$items) {
                        continue;
                    }
                    $pool = [];   // the account rows that need items, not matched to an item yet
                    foreach ($entries as $en) {
                        if (PoDrService::needsItems((string) ($en['account_code'] ?? ''), (float) ($en['amount'] ?? 0))) {
                            $pool[] = $en;
                        }
                    }
                    foreach ($items as $k => $it) {
                        $code  = trim((string) ($it['account_code'] ?? ''));
                        $title = '';
                        if ($code !== '') {
                            foreach ($entries as $en) {
                                if (($en['account_code'] ?? '') === $code) {
                                    $title = (string) ($en['account_title'] ?? '');
                                    break;
                                }
                            }
                        } else {
                            $cents = (int) round((float) ($it['amount'] ?? 0) * 100);
                            $hit   = null;
                            foreach ($pool as $pk => $en) {
                                if ((int) round((float) $en['amount'] * 100) === $cents) {
                                    $hit = $pk;
                                    break;
                                }
                            }
                            $hit ??= isset($pool[$k]) ? $k : null;
                            if ($hit !== null) {
                                $code  = (string) ($pool[$hit]['account_code'] ?? '');
                                $title = (string) ($pool[$hit]['account_title'] ?? '');
                                unset($pool[$hit]);
                            }
                        }
                        $gl = preg_match('/^(\d+-\d+-\d+-\d+)/', $code, $mt) ? $mt[1] : $code;
                        if ($code === '' || !isset(self::CATEGORIES[$gl])) {
                            continue;   // only the property accounts
                        }
                        $out[] = [
                            'edit_key' => 'IAR|' . $r['po_number'] . '|' . (string) ($dr['dr_number'] ?? '') . '|' . $k,
                            'po_number' => $r['po_number'], 'iar_number' => $r['iar_number'], 'dr_number' => (string) ($dr['dr_number'] ?? ''),
                            'rc_id' => $r['rc_id'], 'rc_name' => $r['rc_name'],
                            'account_code' => $code, 'account_title' => $title !== '' ? $title : self::CATEGORIES[$gl],
                            'description' => (string) ($it['description'] ?? ''), 'serial_no' => $it['serial_no'] ?? null, 'property_no' => $it['property_no'] ?? null, 'location' => (string) ($it['location'] ?? ''), 'desc_override' => (string) ($it['description_full'] ?? ''),
                            'date_acquired' => $dr['delivery_date'] ?? null, 'amount' => (float) ($it['amount'] ?? 0),
                            // the JEV created for the DR's pro-forma (recorded on the DR by the IAR module's Submit)
                            'jev_id' => $dr['jev_id'] ?? null, 'jev_no' => $dr['jev_no'] ?? null, 'jev_date' => null,
                        ];
                    }
                }
            }
            // an IAR item reaches the property records only once the JEV of its delivery (the pro-forma submitted in the IAR module) is POSTED — not while it is a draft, for approval or approved.
            // (a delivery without a JEV has no item here either)
            $jevIds = array_values(array_unique(array_filter(array_map(fn($x) => (int) ($x['jev_id'] ?? 0), $out))));
            $posted = [];
            if ($jevIds) {
                foreach (App\ExecuteRows("SELECT j.jev_id FROM fims.journal_entry_vouchers j JOIN fims.settings_status st ON st.id = j.status_id AND st.name = 'POSTED' WHERE j.jev_id IN (" . implode(',', $jevIds) . ')', 'DB') ?: [] as $pj) {
                    $posted[(int) $pj['jev_id']] = true;
                }
            }
            $out = array_values(array_filter($out, fn($x) => isset($posted[(int) ($x['jev_id'] ?? 0)])));
            // NO DUPLICATE with the PIS: the IAR module's items (deliveries of a PO) have no PIS id, so the PROPERTY NUMBER (PAR no., e.g. AC-01-(95)) is what they share with the PIS items.
            // An IAR item whose property number is already saved from the PIS — a property record OR a donated asset (the donations come from the PIS too) — is the SAME physical item: only the PIS
            // one is listed (counted once in the register, the cards, the depreciation and the reports). The comparison ignores capitals, spaces and punctuation (AC-01-(95) = ac-01-95).
            // An IAR item with no property number is always listed.
            $pisNos = [];
            foreach (App\ExecuteRows("SELECT DISTINCT REGEXP_REPLACE(UPPER(e.elem ->> 'PROPNO'), '[^A-Z0-9]', '', 'g') AS no FROM {$this->t} p CROSS JOIN LATERAL " . self::ELEMENTS . " AS e(elem)
                                        WHERE COALESCE(BTRIM(e.elem ->> 'PROPNO'), '') <> ''", 'DB') ?: [] as $pn) {
                if ((string) $pn['no'] !== '') {
                    $pisNos[(string) $pn['no']] = true;
                }
            }
            if ($pisNos) {
                $out = array_values(array_filter($out, function ($x) use ($pisNos) {
                    $no = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($x['property_no'] ?? '')));

                    return $no === '' || !isset($pisNos[$no]);
                }));
            }
            // the Disbursement Voucher created for the PO of an item (not a rejected / cancelled one): shown under the JEV reference, and the particular document is then the DV
            $dvByPo = [];
            $pos = array_values(array_unique(array_filter(array_map(fn($x) => strtoupper(trim((string) $x['po_number'])), $out))));
            if ($pos) {
                $forms = [];
                foreach ($pos as $p) {
                    $forms[$p] = true;
                    $forms['PO-' . preg_replace('/^PO-/', '', $p)] = true;
                    $forms[preg_replace('/^PO-/', '', $p)] = true;
                }
                $in = implode(',', array_map(fn($p) => $this->q($p), array_keys($forms)));
                foreach (App\ExecuteRows("SELECT UPPER(dv.po_number) AS po, dv.dv_no FROM fims.disbursement_vouchers dv LEFT JOIN fims.settings_status st ON st.id = dv.status_id
                                           WHERE UPPER(dv.po_number) IN ({$in}) AND COALESCE(st.name, '') NOT IN ('REJECTED', 'CANCELLED') AND COALESCE(dv.dv_no, '') <> '' ORDER BY dv.dv_id", 'DB') ?: [] as $d) {
                    $dvByPo[preg_replace('/^PO-/', '', (string) $d['po'])] = (string) $d['dv_no'];
                }
                foreach ($out as &$x) {
                    $x['dv_no'] = $dvByPo[preg_replace('/^PO-/', '', strtoupper(trim((string) $x['po_number'])))] ?? null;
                }
                unset($x);
            }
            $docNames = [];
            // the donated assets whose JEV is approved / posted: one entry per PAR, on the account of its debit (the same table as the items of the IAR module)
            foreach (App\ExecuteRows(
                "SELECT p.property_record_id AS donation_id, p.po_number, p.rc_id, rc.rc_name, p.procured_by_dept, p.line_transaction, p.donation_details, p.donation_details ->> 'jev_id' AS jev_id, dj.jev_no, TO_CHAR(dj.jev_date, 'YYYY-MM-DD') AS jev_date
                   FROM {$this->t} p
                   JOIN fims.journal_entry_vouchers dj ON dj.jev_id = NULLIF(p.donation_details ->> 'jev_id', '')::int
                   JOIN fims.settings_status ds ON ds.id = dj.status_id AND ds.name IN ('APPROVED', 'POSTED')
                   LEFT JOIN fims.responsibility_code rc ON rc.rc_id = p.rc_id
                  WHERE p.donation_details IS NOT NULL ORDER BY p.property_record_id",
                'DB'
            ) ?: [] as $d) {
                $det = is_string($d['donation_details']) ? json_decode($d['donation_details'], true) : $d['donation_details'];
                $node = (string) ($det['multiple_node_id'] ?? '');   // the document(s) uploaded with the donation: their names are the particular document
                if (!isset($docNames[$node])) {
                    $names = [];
                    foreach ((new FileUploadServices())->attachmentsFor($node ?: null) as $a) {
                        $n = trim((string) ($a['file_meta']['document_name'] ?? ''));
                        if ($n !== '') {
                            $names[] = $n;
                        }
                    }
                    $docNames[$node] = $names;
                }
                foreach ($this->itemsOf($d['line_transaction']) as $ki => $k) {
                    if ($this->isDropped($k)) {
                        continue;   // dropped (Asset Disposal: its JEV is posted): no longer a donated asset
                    }
                    $code = trim((string) ($det['accounts'][0]['account_code'] ?? $k['GL'] ?? ''));
                    $gl   = preg_match('/^(\d+-\d+-\d+-\d+)/', $code, $mt) ? $mt[1] : $code;
                    if (!isset(self::CATEGORIES[$gl])) {
                        continue;
                    }
                    $out[] = [
                        'edit_key' => 'DON|' . $d['donation_id'] . '|' . $ki,
                        'po_number' => $d['po_number'], 'iar_number' => '', 'dr_number' => '', 'rc_id' => $d['rc_id'], 'rc_name' => $d['rc_name'],
                        'account_code' => $code, 'account_title' => self::CATEGORIES[$gl],
                        'description' => trim($this->text($k['MODELNO'] ?? '') . ' ' . $this->text($k['ITEMDESC'] ?? '')), 'serial_no' => $k['SNO'] ?? null, 'property_no' => $k['PROPNO'] ?? null, 'location' => $this->text($k['LOCATION'] ?? ''), 'desc_override' => $this->text($k['DESC_FULL'] ?? ''),
                        'date_acquired' => $k['DATEACQD'] ?: ($det['date_acquired'] ?? null), 'amount' => (float) ($k['COST'] ?? 0),
                        'jev_id' => $d['jev_id'], 'jev_no' => $d['jev_no'], 'jev_date' => $d['jev_date'], 'donated' => true, 'sub_category' => $this->text($k['inv_glcode_sub'] ?? ''), 'unit' => self::UNIT_LABELS[(string) ($k['UNIT'] ?? '')] ?? (string) ($k['UNIT'] ?? ''), 'serial_no_raw' => $this->text($k['SNO'] ?? ''), 'documents' => $docNames[$node], 'donation_id' => (int) $d['donation_id'],
                        'department' => (string) ($det['donor_department'] ?? ''), 'procured_by_dept' => (string) ($d['procured_by_dept'] ?? ''),
                    ];
                }
            }
            // the date of each JEV (one query)
            $jevIds = array_values(array_unique(array_filter(array_map(fn($x) => (int) $x['jev_id'], $out))));
            if ($jevIds) {
                $dates = [];
                foreach (App\ExecuteRows("SELECT jev_id, TO_CHAR(jev_date, 'YYYY-MM-DD') AS jev_date FROM fims.journal_entry_vouchers WHERE jev_id IN (" . implode(',', $jevIds) . ')', 'DB') ?: [] as $j) {
                    $dates[(int) $j['jev_id']] = $j['jev_date'];
                }
                foreach ($out as &$x) {
                    $x['jev_date'] = $dates[(int) $x['jev_id']] ?? null;
                }
                unset($x);
            }
            usort($out, fn($a, $b) => strcmp((string) $b['date_acquired'], (string) $a['date_acquired']));

            return ['success' => true, 'data' => ['items' => $out]];
        } catch (\Exception $e) {
            App\LogError('PropertyRecordService::iarItems ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the items of the IAR module.'];
        }
    }

    /**
     * Submits the depreciation pro-forma as a Journal Entry Voucher — the same creation as the IAR module's pro-forma (a standalone
     * JEV, then sent for approval: DRAFT → FOR_SECTION_CHIEF). body: { jev_date, book_id, particulars, lines[] }. The same
     * particulars (= the same quarter) in the same book can only be submitted once: while that JEV exists a second one is refused.
     */
    public function submitProforma(array $body, int $userId): array
    {
        try {
            $part = trim((string) ($body['particulars'] ?? ''));
            $book = (int) ($body['book_id'] ?? 0);
            if ($part === '' || $book <= 0) {
                return ['success' => false, 'message' => 'Select a book and enter the particulars.'];
            }
            $dup = App\ExecuteRows('SELECT jev_no FROM fims.journal_entry_vouchers WHERE book_id = ' . $book . ' AND particulars = ' . $this->q($part) . ' LIMIT 1', 'DB');
            if ($dup) {
                return ['success' => false, 'message' => "This pro-forma was already submitted as Journal Entry Voucher {$dup[0]['jev_no']} (same book and particulars).", 'httpCode' => 409];
            }
            $voucher = new DisbursementVoucherService();
            $result  = $voucher->createStandaloneJev($body, $userId);
            if (!empty($result['success'])) {
                $jevId = (int) $result['data']['jev_id'];
                $sub   = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);
                if (!empty($sub['success'])) {
                    $result['data']['status'] = 'FOR_SECTION_CHIEF';
                    $result['message']        = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.';
                } else {
                    $result['message'] = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
                }
            }

            return $result;
        } catch (\Exception $e) {
            App\LogError('PropertyRecordService::submitProforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to submit the pro-forma.'];
        }
    }

    /**
     * The JEV a depreciation pro-forma was already submitted as: the JEV of the book whose particulars are any of the given texts
     * (the standard sentence of the quarter, or what the user typed). Returns { jev_id, jev_no } or null when none was submitted.
     */
    public function proformaJev(int $bookId, array $particulars): ?array
    {
        $texts = array_values(array_unique(array_filter(array_map(fn($t) => trim((string) $t), $particulars), fn($t) => $t !== '')));
        if ($bookId <= 0 || !$texts) {
            return null;
        }
        $r = App\ExecuteRows('SELECT jev_id, jev_no FROM fims.journal_entry_vouchers WHERE book_id = ' . $bookId . ' AND particulars IN (' . implode(',', array_map(fn($t) => $this->q($t), $texts)) . ') ORDER BY jev_id LIMIT 1', 'DB');

        return $r ? ['jev_id' => (int) $r[0]['jev_id'], 'jev_no' => (string) $r[0]['jev_no']] : null;
    }

    /** Titles of chart-of-accounts codes (for the depreciation pro-forma JEV): code => title; a code that is not found is left out. */
    public function accountTitles(array $codes): array
    {
        try {
            $codes = array_values(array_unique(array_filter(array_map(fn($c) => trim((string) $c), $codes), fn($c) => $c !== '' && strlen($c) <= 40)));
            if (!$codes) {
                return ['success' => true, 'data' => new \stdClass()];
            }
            $titles = [];
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn($c) => $this->q($c), $codes)) . ')', 'DB') ?: [] as $r) {
                $titles[$r['account_code']] = $r['account_title'];
            }

            return ['success' => true, 'data' => $titles ?: new \stdClass()];
        } catch (\Exception $e) {
            App\LogError('PropertyRecordService::accountTitles ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the account titles.'];
        }
    }

    // ═══════════════ DONATED ASSETS — Property Records → "Add Donated Asset" ═══════════════
    // The PIS lists donations with status SERV 4 (GET {PIS_API_BASE_URL}/inventory_by_status?SERV=4, its OWN token PIS_DONATION_TOKEN). Only PAR items (TYPENO 1) are offered.
    // Saving a donation = ONE row of fims.property_records (po_number = DON-YYYY-MM-0001, line_transaction = the picked items, rc_id from the PIS RCCODE,
    // procured_by_dept / procured_by_dept_description columns, donation_details JSONB) AND its Journal Entry Voucher (Debit the PIS GL account of each item — editable —, Credit 4-04-02-020
    // Donations in Kind), sent for approval at once. The Deed of Donation travels with the row and the JEV (multiple_node_id).

    public const DONATION_CREDIT = '4-04-02-020';

    /** The PIS fields a donation item keeps, besides SAVED_KEYS. */
    private const DONATION_EXTRA_KEYS = ['PO_DATE', 'PROCURED_BY_DEPT', 'DONATED_BY', 'OR_NO', 'OR_DATE'];

    /** Every PIS donation (SERV 4, TYPENO 1), reduced to the saved fields; cached 5 minutes. Returns [rows[], error|null]. */
    private function donationRows(): array
    {
        $base  = rtrim((string) App\Env('PIS_API_BASE_URL', 'https://apigenerator.staging.nha.gov.ph/api'), '/');
        $token = trim((string) App\Env('PIS_DONATION_TOKEN', ''));
        if ($token === '') {
            return [[], 'The access token of the PIS donations is not set (PIS_DONATION_TOKEN in .env).'];
        }
        $cache = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fims_pis_donations_' . md5($base . $token) . '.json';
        if (is_file($cache) && time() - (int) @filemtime($cache) < 300) {
            $hit = json_decode((string) @file_get_contents($cache), true);
            if (is_array($hit)) {
                return [$hit, null];
            }
        }
        $all = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$json, $err] = $this->request($base, $token, ['SERV' => 4, 'page' => $page, 'pageSize' => 1000], 'inventory_by_status', 'PIS_DONATION_TOKEN');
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
        $rows = [];
        foreach ($all as $r) {
            if ($this->text($r['TYPENO'] ?? '') !== self::PROPERTY_TYPENO || $this->text($r['SERV'] ?? '') !== '4') {
                continue;   // only PAR items of the donations
            }
            $k = $this->keep($r);
            foreach (self::DONATION_EXTRA_KEYS as $x) {
                $k[$x] = $this->text($r[$x] ?? '');
            }
            $rows[] = $k;
        }
        @file_put_contents($cache, json_encode($rows, JSON_UNESCAPED_UNICODE));

        return [$rows, null];
    }

    /** The responsibility center a PIS RCCODE / department text points to: [rc|null]. */
    private function donationRc(array $rows): ?array
    {
        [$rc] = $this->matchRc($rows, $this->rcRows());

        return $rc ? ['rc_id' => (string) $rc['rc_id'], 'rc_code' => (string) $rc['rc_code'], 'rc_name' => (string) $rc['rc_name']] : null;
    }

    /** GET /property-record/donations?search=&page=&limit= — the PIS donations (PAR) not saved yet, with their responsibility center. */
    public function donationItems(string $search = '', int $page = 1, int $limit = 15): array
    {
        try {
            [$rows, $err] = $this->donationRows();
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            $saved = $this->savedInvIds(array_column($rows, 'inv_id'));
            $rows  = array_values(array_filter($rows, fn($k) => !isset($saved[(int) $k['inv_id']])));
            $q     = $this->norm($search);
            if ($q !== '') {
                $rows = array_values(array_filter($rows, function ($k) use ($q) {
                    foreach (['PROPNO', 'ITEMDESC', 'MODELNO', 'SNO', 'GL', 'accnt_desc', 'inv_glcode_sub', 'District', 'PROCURED_BY_DEPT', 'PO_NO', 'RCCODE', 'dept_proj_desc'] as $f) {
                        if (str_contains($this->norm($k[$f] ?? ''), $q)) {
                            return true;
                        }
                    }

                    return false;
                }));
            }
            $total = count($rows);
            $limit = max(1, min(100, $limit));
            $last  = max(1, (int) ceil($total / $limit));
            $page  = max(1, min($page, $last));
            $slice = array_slice($rows, ($page - 1) * $limit, $limit);
            $rcs   = $this->rcRows();
            $cache = [];
            $out   = [];
            foreach ($slice as $k) {
                $key = $k['RCCODE'] . '|' . $k['DEPTCD'] . '|' . $k['District'] . '|' . $k['dept_proj_desc'];
                if (!array_key_exists($key, $cache)) {
                    [$rc]        = $this->matchRc([$k], $rcs);
                    $cache[$key] = $rc ? ['rc_id' => (string) $rc['rc_id'], 'rc_name' => (string) $rc['rc_name']] : null;
                }
                $out[] = $this->display($k) + [
                    'procured_by_dept' => $k['PROCURED_BY_DEPT'], 'procured_by_dept_description' => $k['dept_proj_desc'], 'donated_by' => $k['DONATED_BY'], 'po_date' => $k['PO_DATE'],
                    'rc_id' => $cache[$key]['rc_id'] ?? null, 'rc_name' => $cache[$key]['rc_name'] ?? null,
                ];
            }

            return ['success' => true, 'data' => $out, 'pagination' => ['current_page' => $page, 'last_page' => $last, 'per_page' => $limit, 'total' => $total]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::donationItems - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not load the donations: ' . $e->getMessage()];
        }
    }

    /** GET /property-record/donation-options — the books of the pro-forma and the credit account. */
    public function donationOptions(): array
    {
        try {
            $books = App\ExecuteRows('SELECT book_id::text AS value, name AS label, code FROM fims.books ORDER BY name', 'DB') ?: [];
            $title = (string) App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q(self::DONATION_CREDIT), 'DB');
            $titles = [];   // the debit accounts of a donation: the 10 property accounts only (CATEGORIES)
            foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn($c) => $this->q($c), array_keys(self::CATEGORIES))) . ')', 'DB') ?: [] as $x) {
                $titles[$x['account_code']] = (string) $x['account_title'];
            }
            $debitAccounts = [];
            foreach (self::CATEGORIES as $code => $name) {
                $debitAccounts[] = ['account_code' => $code, 'account_title' => $titles[$code] ?? $name];
            }

            return ['success' => true, 'data' => ['books' => $books, 'offices' => App\ExecuteRows("SELECT rc_id AS value, rc_name AS label FROM fims.responsibility_code WHERE COALESCE(status, 'Active') ILIKE 'active' ORDER BY rc_name", 'DB') ?: [], 'debit_accounts' => $debitAccounts, 'credit_account' => self::DONATION_CREDIT, 'credit_title' => $title !== '' ? $title : 'Donations in Kind']];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::donationOptions - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not load the form options.'];
        }
    }

    /** An item description WITHOUT its serial number ("DELL CPU SNo. CNKY132" → "DELL CPU"): the description is saved alone and the serial no. is saved separately. */
    private function withoutSerial(string $desc, string $serial): string
    {
        $d = trim($desc);
        $sn = trim($serial);
        if ($sn !== '' && !in_array(strtoupper($sn), ['N/A', 'NA', '0'], true)) {
            $d = trim((string) preg_replace('/[\s,;(\[-]*(?:(?:S\/?N|SNo|Serial\s*(?:No|Number)?)\.?\s*[:#]?\s*)?' . preg_quote($sn, '/') . '[\s)\]]*/i', ' ', $d));
        }
        $d = trim((string) preg_replace('/[\s,;(\[-]*(?:S\/N|SNo|Serial\s*(?:No|Number)?)\.?\s*[:#]?\s*[A-Z0-9-]+[\s)\]]*$/i', '', $d));   // a trailing "SNo. …" left in the text
        $d = trim((string) preg_replace('/\s+/', ' ', $d), " ,;-");

        return $d !== '' ? $d : trim($desc);
    }

    /** Next donation number of the month: DON-YYYY-MM-0001 (kept in po_number). */
    private function nextDonationNo(): string
    {
        $prefix = 'DON-' . date('Y-m') . '-';
        $max    = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(po_number FROM '[0-9]+\$') AS INTEGER)), 0) FROM {$this->t} WHERE po_number LIKE " . $this->q($prefix . '%') . " AND po_number ~ '-[0-9]+\$'",
            'DB'
        );

        return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    /** "To record receipt of donated … from … per Deed of Donation dated …, Invoice/Appraisal Ref. No. …, and Property Acknowledgement Receipt (PAR) No. …." */
    private function donationParticulars(array $picks, string $dept): string
    {
        $names = array_values(array_unique(array_map(fn($k) => ucwords(mb_strtolower($this->text($k['accnt_desc'] ?? ''))) ?: 'Equipment', $picks)));
        $pars  = array_values(array_unique(array_filter(array_map(fn($k) => $this->text($k['PROPNO'] ?? ''), $picks))));

        $acq = array_filter(array_map(fn($k) => $this->text($k['DATEACQD'] ?? ''), $picks));   // the acquired date of the items (the earliest)

        return 'To record receipt of donated ' . implode(', ', $names) . ($dept !== '' ? " from {$dept}" : '') . ' per Deed of Donation dated '
            . ($acq ? date('F j, Y', strtotime(min($acq))) : '[Date]') . ', and Property Acknowledgement Receipt (PAR) No. ' . implode(', ', $pars) . '.';
    }

    /**
     * POST /property-record/donation-add
     * { entries[{account_code, debit, credit}]? (the pro-forma rows as the user edited them: balanced, debits only on the 10 property accounts), items[{ inv_id, description, rc_id, department }] (the PAR items picked from the PIS: ONE record is inserted per PAR; the user may edit the description, the Regional Office/District Office
     *   and the department), book_id, particulars?, accounts{ "<PIS GL>": "<debit account>" } (one of the 10 property accounts), credit_account? (default 4-04-02-020),
     *   multiple_node_id (the Deed of Donation, uploaded first) }
     * The serial no., cost, acquired date, PO no. and PO date come from the PIS again (nothing else the browser sends about an item is trusted). The amounts of the pro-forma are the costs of the
     * items (debit per account and office, credit per office). Creates + submits ONE JEV for the batch; when it cannot be created nothing is kept.
     */
    public function donationAdd(array $body, int $userId): array
    {
        $rowIds = [];
        try {
            $req  = array_values(array_filter(is_array($body['items'] ?? null) ? $body['items'] : [], 'is_array'));
            $ids  = array_map(fn($r) => (int) ($r['inv_id'] ?? 0), $req);
            $book = trim((string) ($body['book_id'] ?? ''));
            $node = strtolower(trim((string) ($body['multiple_node_id'] ?? '')));
            if (!$req || in_array(0, $ids, true)) {
                return ['success' => false, 'message' => 'Select at least one donated item.'];
            }
            if (count(array_unique($ids)) !== count($ids)) {
                return ['success' => false, 'message' => 'An item was selected twice.'];
            }
            if (!ctype_digit($book) || !App\ExecuteRows('SELECT 1 FROM fims.books WHERE book_id = ' . (int) $book, 'DB')) {
                return ['success' => false, 'message' => 'Choose the Book of Accounts.'];
            }
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $node)) {
                return ['success' => false, 'message' => 'Upload the Deed of Donation.'];
            }

            [$rows, $err] = $this->donationRows();
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }
            $byInv = [];
            foreach ($rows as $k) {
                $byInv[(int) $k['inv_id']] = $k;
            }
            foreach ($ids as $i) {
                if (!isset($byInv[$i])) {
                    return ['success' => false, 'message' => 'Some of the selected items were not found among the donations of the Property Inventory System. Refresh the list.'];
                }
            }
            if ($this->savedInvIds($ids)) {
                return ['success' => false, 'message' => 'Some of the selected items are already saved. Refresh the list.'];
            }

            $rcById = [];
            foreach ($this->rcRows() as $rc) {
                $rcById[(string) $rc['rc_id']] = $rc;
            }
            $accounts   = is_array($body['accounts'] ?? null) ? $body['accounts'] : [];
            $entries    = array_values(array_filter(is_array($body['entries'] ?? null) ? $body['entries'] : [], 'is_array'));   // the pro-forma rows as the user edited them
            $creditCode = trim((string) ($body['credit_account'] ?? '')) ?: self::DONATION_CREDIT;
            $infra      = new InfraIarService();
            $debitCodes = [];
            $picks      = [];   // [{ k: the PIS item (edited), account, rc_id, department }]
            foreach ($req as $r) {
                $k   = $byInv[(int) $r['inv_id']];
                $par = $this->text($k['PROPNO']) ?: ('inv ' . $k['inv_id']);
                $rcId = trim((string) ($r['rc_id'] ?? ''));
                if (!isset($rcById[$rcId])) {
                    return ['success' => false, 'message' => "Choose the Regional Office/District Office of {$par}."];
                }
                $desc = trim((string) ($r['description'] ?? ''));
                if ($desc === '' || mb_strlen($desc) > 1000) {
                    return ['success' => false, 'message' => "Enter the item description of {$par} (up to 1000 characters)."];
                }
                $dept = trim((string) ($r['department'] ?? '')) ?: $this->text($k['dept_proj_desc'] ?: $k['District']);
                if (mb_strlen($dept) > 255) {
                    return ['success' => false, 'message' => "The department of {$par} must be 255 characters or fewer."];
                }
                $code = trim((string) ($accounts[$k['GL']] ?? '')) ?: $k['GL'];
                if (!$entries && !isset(self::CATEGORIES[$code])) {
                    return ['success' => false, 'message' => "Choose the debit account of {$par} (account {$k['GL']} of the PIS is not a property account): one of " . implode(', ', array_keys(self::CATEGORIES)) . '.'];
                }
                if (isset(self::CATEGORIES[$code])) {
                    $debitCodes[$code] = true;
                }
                $desc = $this->withoutSerial($desc, $this->text($k['SNO'] ?? ''));   // only the description is saved here; the serial no. is its own field
                if ($desc !== $this->withoutSerial(trim($this->text($k['MODELNO']) . ' ' . $this->text($k['ITEMDESC'])), $this->text($k['SNO'] ?? ''))) {   // edited, or the PIS text carried the serial: the whole text is the description
                    $k['ITEMDESC'] = $desc;
                    $k['MODELNO']  = '';
                }
                $picks[] = ['k' => $k, 'account' => $code, 'rc_id' => $rcId, 'department' => $dept];
            }
            foreach ($entries ? [] : array_merge(array_keys($debitCodes), [$creditCode]) as $code) {
                [, $accErr] = $infra->donatedCreditAccount((string) $code);   // an account of the chart that accepts postings and has no sub-ledgers
                if ($accErr) {
                    return ['success' => false, 'message' => $accErr];
                }
            }

            // the pro-forma: the rows as entered (the form fills them from the PIS: debit = the cost, credit 4-04-02-020) — or, without rows, debit per account and office = the costs, credit per office = their total
            $debit = [];
            $credit = [];
            foreach ($picks as $p) {
                $amt = round((float) $p['k']['COST'], 2);
                $debit[$p['account'] . '|' . $p['rc_id']] = round(($debit[$p['account'] . '|' . $p['rc_id']] ?? 0) + $amt, 2);
                $credit[$p['rc_id']] = round(($credit[$p['rc_id']] ?? 0) + $amt, 2);
            }
            $total = round(array_sum($credit), 2);
            $lines = [];
            if ($entries) {
                if (count(array_unique(array_column($picks, 'rc_id'))) > 1) {
                    return ['success' => false, 'message' => 'The accounting entries can be edited for the assets of ONE office: save the assets of different offices separately.'];
                }
                $totalD = $totalC = 0.0;
                foreach ($entries as $e) {
                    $code = trim((string) ($e['account_code'] ?? ''));
                    $dr   = round((float) str_replace(',', '', (string) ($e['debit'] ?? 0)), 2);
                    $cr   = round((float) str_replace(',', '', (string) ($e['credit'] ?? 0)), 2);
                    if ($code === '' || $dr < 0 || $cr < 0 || ($dr > 0) === ($cr > 0)) {
                        return ['success' => false, 'message' => 'Every accounting entry needs an account and EITHER a debit OR a credit amount.'];
                    }
                    if ($dr > 0 && !isset(self::CATEGORIES[$code])) {
                        return ['success' => false, 'message' => "The debit account '{$code}' is not a property account: choose one of " . implode(', ', array_keys(self::CATEGORIES)) . '.'];
                    }
                    [, $accErr] = $infra->donatedCreditAccount($code);
                    if ($accErr) {
                        return ['success' => false, 'message' => $accErr];
                    }
                    $lines[] = ['account_code' => $code, 'rc_id' => $picks[0]['rc_id'], 'debit' => $dr, 'credit' => $cr];
                    $totalD += $dr;
                    $totalC += $cr;
                }
                if (count($lines) < 2 || $totalD <= 0 || abs($totalD - $totalC) >= 0.005) {
                    return ['success' => false, 'message' => 'The accounting entries must balance: total debit ' . number_format($totalD, 2) . ', total credit ' . number_format($totalC, 2) . '.'];
                }
                $total = round($totalD, 2);
            }
            if ($total <= 0) {
                return ['success' => false, 'message' => 'The cost of the selected items is 0.'];
            }
            foreach ($entries ? [] : $debit as $key => $amt) {
                [$code, $rcId] = explode('|', $key, 2);
                $lines[] = ['account_code' => $code, 'rc_id' => $rcId, 'debit' => $amt, 'credit' => 0];
            }
            foreach ($entries ? [] : $credit as $rcId => $amt) {
                $lines[] = ['account_code' => $creditCode, 'rc_id' => (string) $rcId, 'debit' => 0, 'credit' => $amt];
            }

            $particulars = trim((string) ($body['particulars'] ?? '')) ?: $this->donationParticulars(array_column($picks, 'k'), $picks[0]['department']);
            $json = fn($v) => $this->q(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '::jsonb';
            $by   = $userId ? (int) $userId : 'NULL';
            $nos  = [];
            foreach ($picks as $p) {   // ONE record per PAR
                $k = $p['k'];
                $details = [
                    'inv_id' => (int) $k['inv_id'],   // the PIS item: once saved it is no longer offered in the list
                    'donor_department' => $p['department'], 'multiple_node_id' => $node,
                    'rc_code' => $k['RCCODE'], 'date_acquired' => $k['DATEACQD'] ?: null, 'purchase_orders' => [['po_no' => $k['PO_NO'], 'po_date' => $k['PO_DATE']]],   // the PO no. / date: not shown, kept
                    'book_id' => (int) $book, 'total_amount' => round((float) $k['COST'], 2), 'accounts' => [['account_code' => $p['account'], 'amount' => round((float) $k['COST'], 2)]],
                ];
                unset($k['PROCURED_BY_DEPT'], $k['DONATED_BY']);   // PROCURED_BY_DEPT has its own column; DONATED_BY is the donor
                $no  = $this->nextDonationNo();
                $row = App\ExecuteRow(
                    "INSERT INTO {$this->t} (po_number, rc_id, line_transaction, donation_details, procured_by_dept, procured_by_dept_description, created_by) VALUES ("
                        . $this->q($no) . ', ' . $this->q($p['rc_id']) . ', ' . $json([$k]) . ', ' . $json($details) . ', '
                        . $this->q($p['k']['PROCURED_BY_DEPT']) . ', ' . $this->q($p['department']) . ", {$by}) RETURNING property_record_id",
                    'DB'
                );
                $id = (int) ($row['property_record_id'] ?? 0);
                if ($id <= 0) {
                    throw new \RuntimeException('Could not save the donated asset of ' . $this->text($k['PROPNO']) . '.');
                }
                $rowIds[] = $id;
                $nos[]    = $no;
            }

            $voucher = new DisbursementVoucherService();
            $jev     = $voucher->createStandaloneJev([
                'jev_date' => date('Y-m-d'), 'book_id' => (int) $book, 'particulars' => $particulars, 'lines' => $lines, 'multiple_node_id' => $node,
            ], $userId);
            if (empty($jev['success'])) {
                App\Execute("DELETE FROM {$this->t} WHERE donation_details IS NOT NULL AND property_record_id IN (" . implode(',', $rowIds) . ')', 'DB');   // no JEV, no donation
                $rowIds = [];

                return ['success' => false, 'message' => 'The donation was not saved: the Journal Entry Voucher could not be created. ' . ($jev['errors'][0] ?? $jev['message'] ?? ''), 'httpCode' => $jev['httpCode'] ?? 400];
            }
            $jevId = (int) $jev['data']['jev_id'];
            App\Execute("UPDATE {$this->t} SET donation_details = donation_details || " . $json(['jev_id' => $jevId, 'jev_no' => (string) $jev['data']['jev_no']]) . ' WHERE property_record_id IN (' . implode(',', $rowIds) . ')', 'DB');
            $rowIds = [];
            $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);

            return ['success' => true, 'message' => count($nos) . ' donated asset' . (count($nos) === 1 ? '' : 's') . ' saved (' . $nos[0] . (count($nos) > 1 ? ' to ' . end($nos) : '') . "); Journal Entry Voucher {$jev['data']['jev_no']} created and "
                . (!empty($sub['success']) ? 'submitted for approval. They are listed in the Property Records once the JEV is approved.' : 'saved as a draft (it could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error') . ').'),
                'data' => ['donation_nos' => $nos, 'jev_id' => $jevId, 'jev_no' => $jev['data']['jev_no'], 'total' => $total]];
        } catch (\Throwable $e) {
            if ($rowIds) {
                try {
                    App\Execute("DELETE FROM {$this->t} WHERE donation_details IS NOT NULL AND NULLIF(donation_details ->> 'jev_id', '') IS NULL AND property_record_id IN (" . implode(',', array_map('intval', $rowIds)) . ')', 'DB');
                } catch (\Throwable $ignored) {
                }
            }
            App\LogError('PropertyRecordService::donationAdd - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not save the donation: ' . $e->getMessage()];
        }
    }
    /** The SELECT of the donated assets (every donation, whatever the status of its JEV). */
    private function donatedSql(string $where = ''): string
    {
        return "SELECT p.property_record_id AS id, p.po_number AS donation_no, p.line_transaction, p.donation_details, p.procured_by_dept, p.procured_by_dept_description,
                       p.created_at, rc.rc_name, j.jev_no, st.name AS jev_status
                  FROM {$this->t} p
                  LEFT JOIN fims.responsibility_code rc ON rc.rc_id = p.rc_id
                  LEFT JOIN fims.journal_entry_vouchers j ON j.jev_id = NULLIF(p.donation_details ->> 'jev_id', '')::int
                  LEFT JOIN fims.settings_status st ON st.id = j.status_id
                 WHERE p.donation_details IS NOT NULL
                   AND EXISTS (SELECT 1 FROM jsonb_array_elements(CASE WHEN jsonb_typeof(p.line_transaction) = 'array' THEN p.line_transaction ELSE '[]'::jsonb END) e WHERE e ->> 'DISP_JEV' IS NULL OR NOT EXISTS (SELECT 1 FROM fims.journal_entry_vouchers dj JOIN fims.settings_status ds ON ds.id = dj.status_id AND ds.name = 'POSTED' WHERE dj.jev_id = NULLIF(e ->> 'DISP_JEV', '')::int)) {$where}";
    }

    private function donatedShape(array $r): array
    {
        $d     = is_string($r['donation_details']) ? json_decode($r['donation_details'], true) : $r['donation_details'];
        $d     = is_array($d) ? $d : [];
        $items = array_values(array_filter($this->itemsOf($r['line_transaction']), fn($k) => !$this->isDropped($k)));   // the dropped items (Asset Disposal, JEV posted) are not shown
        $names = array_values(array_unique(array_filter(array_map(fn($k) => trim($this->text($k['MODELNO'] ?? '') . ' ' . $this->text($k['ITEMDESC'] ?? '')), $items))));

        return [
            'id' => (int) $r['id'], 'donation_no' => $r['donation_no'], 'items_count' => count($items), 'items_summary' => implode('; ', array_slice($names, 0, 3)) . (count($names) > 3 ? '…' : ''),
            'items' => array_map(fn($k) => $this->display($k, true), $items),
            'department' => (string) ($d['donor_department'] ?? ''), 'rc_name' => (string) ($r['rc_name'] ?? ''), 'rc_code' => (string) ($d['rc_code'] ?? ''),
            'procured_by_dept' => (string) ($r['procured_by_dept'] ?? ''), 'procured_by_dept_description' => (string) ($r['procured_by_dept_description'] ?? ''),
            'date_acquired' => $d['date_acquired'] ?? null,
            'purchase_orders' => $d['purchase_orders'] ?? [], 'accounts' => $d['accounts'] ?? [], 'amount' => (float) ($d['total_amount'] ?? 0),
            'jev_id' => $d['jev_id'] ?? null, 'jev_no' => (string) ($r['jev_no'] ?? $d['jev_no'] ?? ''), 'jev_status' => (string) ($r['jev_status'] ?? ''),
            'multiple_node_id' => $d['multiple_node_id'] ?? null,
        ];
    }

    /** GET /property-record/donated?search=&page=&limit= — the donated assets (property), newest first, with their JEV and its status. */
    public function donatedList(string $search = '', int $page = 1, int $limit = 15): array
    {
        try {
            $where = '';
            if (trim($search) !== '') {
                $q     = $this->q('%' . trim($search) . '%');
                $where = " AND (p.po_number ILIKE {$q} OR p.line_transaction::text ILIKE {$q} OR p.donation_details::text ILIKE {$q} OR rc.rc_name ILIKE {$q} OR p.procured_by_dept_description ILIKE {$q})";
            }
            $limit = max(1, min(100, $limit));
            $total = (int) App\ExecuteScalar("SELECT COUNT(*) FROM ({$this->donatedSql($where)}) x", 'DB');
            $last  = max(1, (int) ceil($total / $limit));
            $page  = max(1, min($page, $last));
            $rows  = App\ExecuteRows($this->donatedSql($where) . ' ORDER BY p.property_record_id DESC LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit), 'DB') ?: [];

            return ['success' => true, 'data' => array_map(fn($r) => $this->donatedShape($r), $rows), 'pagination' => ['current_page' => $page, 'last_page' => $last, 'per_page' => $limit, 'total' => $total]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::donatedList - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not load the donated assets.'];
        }
    }

    /** GET /property-record/donated/read?id= — one donation with its items and the Deed document(s). */
    public function donatedRead(int $id): array
    {
        try {
            $rows = App\ExecuteRows($this->donatedSql(' AND p.property_record_id = ' . (int) $id), 'DB');
            if (!$rows) {
                return ['success' => false, 'message' => 'Donated asset not found.'];
            }
            $r = $this->donatedShape($rows[0]);
            $r['file_attachments'] = (new FileUploadServices())->attachmentsFor($r['multiple_node_id'] ?: null);

            return ['success' => true, 'data' => $r];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::donatedRead - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not load the donated asset.'];
        }
    }
    // ═══════════════ DEPRECIATION ENTRIES — Property Records → "Depreciation Entries" tab (like Fixed Assets) ═══════════════
    // ONE depreciation JEV per CATEGORY (property account) per QUARTER: Debit the Depreciation expense account, Credit the Accumulated Depreciation account. The amount is worked out here from
    // ALL the items of the category: the items of the IAR module, the items saved from the PIS AND the donated assets (their JEV approved / posted) — monthly = cost × 0.9 ÷ life (the same rule
    // as the register: it starts the month AFTER the acquisition, 60 months for equipment). The JEV is marked in doc_ref_no (PR-DEPR|<category>|<year>|Q<n>): that is how a created one is found.

    /** category GL => [name for the particulars, DEBIT (Depreciation expense, with its sub-ledger), CREDIT (Accumulated Depreciation)] */
    private const DEPR_JEV = [
        '1-06-05-020' => ['Office Equipment', '5-05-01-050-02', '1-06-05-021'],
        '1-06-05-030' => ['Information and Communications Technology Equipment', '5-05-01-050-03', '1-06-05-031'],
        '1-06-05-070' => ['Communication Equipment', '5-05-01-050-07', '1-06-05-071'],
        '1-06-05-080' => ['Construction and Heavy Equipment', '5-05-01-050-08', '1-06-05-081'],
        '1-06-05-110' => ['Medical Equipment', '5-05-01-050-11', '1-06-05-111'],
        '1-06-05-130' => ['Sports Equipment', '5-05-01-050-13', '1-06-05-131'],
        '1-06-05-990' => ['Other Machinery and Equipment', '5-05-01-050-99', '1-06-05-991'],
        '1-06-06-010' => ['Motor Vehicles', '5-05-01-060-01', '1-06-06-011'],
        '1-06-07-010' => ['Furniture and Fixtures', '5-05-01-070', '1-06-07-011'],
        '1-06-99-990' => ['Other Property, Plant and Equipment', '5-05-01-990', '1-06-99-991'],
    ];

    private const QTR_ORD = [1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th'];

    private function deprLifeMonths(string $code): int
    {
        return str_starts_with($code, '1-06-04') ? 360 : (str_starts_with($code, '1-06-03') ? 120 : 60);
    }

    /** Accumulated depreciation of ONE item at a date (the register's rule). */
    private function deprAccumAt(float $cost, string $date, int $life, string $to): float
    {
        $monthly = round($cost * self::DEPRECIABLE_RATE / $life, 2);

        return min(round($monthly * $this->monthsSince($date, $to), 2), round($cost * self::DEPRECIABLE_RATE, 2));
    }

    /** Every depreciating item of the Property Records: [{ gl, code, cost, date, description, property_no, serial_no, rc_name, donated }] — IAR items + PIS items + the donated assets (approved / posted). */
    private function deprItems(): array
    {
        $out = [];
        $r   = $this->iarItems();
        foreach ((!empty($r['success']) ? ($r['data']['items'] ?? []) : []) as $it) {
            $code = (string) ($it['account_code'] ?? '');
            $gl   = preg_match('/^(\d+-\d+-\d+-\d+)/', $code, $mt) ? $mt[1] : $code;
            $out[] = ['gl' => $gl, 'code' => $code, 'cost' => (float) ($it['amount'] ?? 0), 'date' => (string) ($it['date_acquired'] ?? ''), 'description' => (string) ($it['description'] ?? ''),
                      'property_no' => (string) ($it['property_no'] ?? ''), 'serial_no' => (string) ($it['serial_no'] ?? ''), 'rc_name' => (string) ($it['rc_name'] ?? ''), 'donated' => !empty($it['donated']),
                      'sub_category' => (string) ($it['sub_category'] ?? ''), 'end_user' => (string) ($it['procured_by_dept'] ?? '')];
        }
        foreach (App\ExecuteRows("SELECT p.line_transaction, rc.rc_name FROM {$this->t} p LEFT JOIN fims.responsibility_code rc ON rc.rc_id = p.rc_id WHERE p.donation_details IS NULL", 'DB') ?: [] as $p) {
            foreach ($this->itemsOf($p['line_transaction']) as $k) {
                if ($this->isDropped($k)) {
                    continue;   // a dropped item (its disposal JEV posted) no longer depreciates
                }
                $out[] = ['gl' => (string) ($k['GL'] ?? ''), 'code' => (string) ($k['GL'] ?? ''), 'cost' => (float) ($k['COST'] ?? 0), 'date' => (string) ($k['DATEACQD'] ?? ''),
                          'description' => trim($this->text($k['MODELNO'] ?? '') . ' ' . $this->text($k['ITEMDESC'] ?? '')), 'property_no' => $this->text($k['PROPNO'] ?? ''), 'serial_no' => $this->text($k['SNO'] ?? ''),
                          'rc_name' => (string) ($p['rc_name'] ?? ''), 'donated' => false, 'sub_category' => $this->text($k['inv_glcode_sub'] ?? ''), 'end_user' => $this->text($k['DEPTCD'] ?? '')];
            }
        }

        return array_values(array_filter($out, fn($x) => isset(self::DEPR_JEV[$x['gl']]) && $x['cost'] > 0 && $x['date'] !== ''));
    }

    private function quarterEnds(int $year, int $q): array
    {
        $end   = (new \DateTime(sprintf('%d-%02d-01', $year, $q * 3)))->modify('last day of this month')->format('Y-m-d');
        $prior = $q === 1 ? ($year - 1) . '-12-31' : (new \DateTime(sprintf('%d-%02d-01', $year, ($q - 1) * 3)))->modify('last day of this month')->format('Y-m-d');

        return [$prior, $end];
    }

    /** The depreciation of EACH category in ONE quarter: gl => amount (per item: its accumulated depreciation at the quarter end minus the one at the end of the previous quarter). */
    private function deprQuarterByCategory(int $year, int $q): array
    {
        [$prior, $end] = $this->quarterEnds($year, $q);
        $by = [];
        foreach ($this->deprItems() as $x) {
            if (substr($x['date'], 0, 10) > $end) {
                continue;
            }
            $life = $this->deprLifeMonths($x['code']);
            $by[$x['gl']] = ($by[$x['gl']] ?? 0) + $this->deprAccumAt($x['cost'], $x['date'], $life, $end) - $this->deprAccumAt($x['cost'], $x['date'], $life, $prior);
        }

        return array_map(fn($v) => round($v, 2), $by);
    }

    /** The marker kept on a depreciation JEV (its doc_ref_no): which quarter it is for — ALL the categories are in ONE JEV (the particulars can be edited, so they cannot identify it). */
    private function deprMarker(int $year, int $q): string
    {
        return 'PR-DEPR|ALL|' . $year . '|Q' . $q;
    }

    /** The depreciation JEVs already created: marker => { jev_id, jev_no, jev_date, book_name, jev_approval, total_debit, particulars }. */
    private function deprJevs(): array
    {
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT j.jev_id, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date, bk.name AS book_name, st.name AS jev_approval, COALESCE(j.total_debit, 0) AS total_debit, j.particulars, j.doc_ref_no
               FROM fims.journal_entry_vouchers j LEFT JOIN fims.books bk ON bk.book_id = j.book_id LEFT JOIN fims.settings_status st ON st.id = j.status_id
              WHERE j.dv_id IS NULL AND j.jev_classification = 'DEPRECIATION' AND j.doc_ref_no LIKE 'PR-DEPR|ALL|%' ORDER BY j.jev_id",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['doc_ref_no']] = $r;
        }

        return $out;
    }

    private function deprJevDetail(array $jev): array
    {
        $h = App\ExecuteRow("SELECT book_id, particulars, TO_CHAR(jev_date, 'YYYY-MM-DD') AS jev_date FROM fims.journal_entry_vouchers WHERE jev_id = " . (int) $jev['jev_id'], 'DB') ?: [];

        return [
            'jev_id' => $jev['jev_id'], 'jev_no' => $jev['jev_no'], 'jev_status' => $jev['jev_approval'] ?? null, 'jev_date' => $h['jev_date'] ?? $jev['jev_date'], 'book_id' => $h['book_id'] ?? null, 'particulars' => $h['particulars'] ?? '',
            'lines' => App\ExecuteRows('SELECT l.account_code, c.account_title, l.debit, l.credit FROM fims.journal_entry_voucher_lines l LEFT JOIN fims.chart_of_accounts c ON c.account_code = l.account_code WHERE l.jev_id = ' . (int) $jev['jev_id'] . ' ORDER BY l.line_number', 'DB') ?: [],
        ];
    }

    /** GET /property-record/depreciation-entries — the SUBMITTED depreciation JEVs (one per quarter, all the categories together), the latest period first. */
    public function depreciationEntries(): array
    {
        try {
            $rows = [];
            foreach ($this->deprJevs() as $marker => $jev) {
                [, , $year, $q] = array_pad(explode('|', (string) $marker), 4, '');
                $rows[] = ['year' => (int) $year, 'quarter' => (int) ltrim($q, 'Q'), 'period' => $q . ' ' . $year, 'amount' => (float) $jev['total_debit'], 'jev_id' => (int) $jev['jev_id'], 'jev_no' => $jev['jev_no'],
                           'jev_date' => $jev['jev_date'], 'book_name' => $jev['book_name'], 'particulars' => $jev['particulars'], 'jev_status' => $jev['jev_approval']];
            }
            usort($rows, fn($a, $b) => [$b['year'], $b['quarter'], $b['jev_id']] <=> [$a['year'], $a['quarter'], $a['jev_id']]);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::depreciationEntries ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the depreciation entries.'];
        }
    }

    /**
     * GET /property-record/depreciation-proforma?year=&quarter= — the pro-forma of the quarter's depreciation: ONE JEV for ALL the categories (donated and not donated). Debit = the Depreciation
     * expense account of each category with its depreciation, Credit = its Accumulated Depreciation account. Returns { period, particulars, amount, lines[{account_code, account_title, debit, credit}], books, created, can_create }.
     */
    public function depreciationProforma(int $year, int $q): array
    {
        try {
            if ($year < 2000 || $year > 2100 || $q < 1 || $q > 4) {
                return ['success' => false, 'message' => 'Choose a year and a quarter.'];
            }
            $by = $this->deprQuarterByCategory($year, $q);
            $debits = $credits = [];
            foreach (self::DEPR_JEV as $gl => [, $dr, $cr]) {
                $amt = round($by[$gl] ?? 0, 2);
                if ($amt <= 0) {
                    continue;
                }
                $debits[$dr]  = round(($debits[$dr] ?? 0) + $amt, 2);
                $credits[$cr] = round(($credits[$cr] ?? 0) + $amt, 2);
            }
            $allCodes = [];
            foreach (self::DEPR_JEV as [, $dr, $cr]) {
                $allCodes[] = $dr;
                $allCodes[] = $cr;
            }
            $codes  = array_values(array_unique(array_merge(array_keys($debits), array_keys($credits), $allCodes)));
            $titles = [];
            if ($codes) {
                foreach (App\ExecuteRows('SELECT account_code, account_title FROM fims.chart_of_accounts WHERE account_code IN (' . implode(',', array_map(fn($c) => $this->q($c), $codes)) . ')', 'DB') ?: [] as $t) {
                    $titles[$t['account_code']] = $t['account_title'];
                }
            }
            $lines = [];
            foreach ($debits as $code => $amt) {
                $lines[] = ['account_code' => $code, 'account_title' => $titles[$code] ?? $code, 'debit' => $amt, 'credit' => 0];
            }
            foreach ($credits as $code => $amt) {
                $lines[] = ['account_code' => $code, 'account_title' => $titles[$code] ?? $code, 'debit' => 0, 'credit' => $amt];
            }
            $amount = round(array_sum($debits), 2);
            $reference = [];
            $accounts  = [];
            foreach (self::DEPR_JEV as $gl => [$nm, $dr, $cr]) {
                $reference[] = ['account' => $gl, 'name' => $nm, 'amount' => round($by[$gl] ?? 0, 2), 'debit_account' => $dr, 'credit_account' => $cr];
                $accounts[]  = ['code' => $dr, 'title' => $titles[$dr] ?? $dr, 'category' => $nm, 'side' => 'debit'];
            }
            foreach (self::DEPR_JEV as $gl => [$nm, $dr, $cr]) {
                $accounts[] = ['code' => $cr, 'title' => $titles[$cr] ?? $cr, 'category' => $nm, 'side' => 'credit'];
            }
            $deprIn = implode(',', array_map(fn ($c) => $this->q($c), array_values(array_unique($allCodes))));
            $accounts = App\ExecuteRows("SELECT account_code AS code, account_title AS title FROM fims.chart_of_accounts WHERE posting_allowed = TRUE AND status = 'Active' ORDER BY (account_code IN ({$deprIn})) DESC, account_code", 'DB') ?: [];   // the whole chart of accounts (posting accounts) can be searched
            $jev    = $this->deprJevs()[$this->deprMarker($year, $q)] ?? null;

            return ['success' => true, 'data' => [
                'year' => $year, 'quarter' => $q, 'period' => 'Q' . $q . ' ' . $year,
                'particulars' => 'To take up depreciation cost of Property, Plant and Equipment for the ' . self::QTR_ORD[$q] . ' Quarter of ' . $year . '.', 'amount' => $amount, 'lines' => $lines, 'reference' => $reference, 'accounts' => $accounts,
                'books'  => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
                'created' => $jev ? $this->deprJevDetail($jev) : null,
                'can_create' => !$jev && $amount > 0 && new \DateTime('today') >= new \DateTime(sprintf('%d-%02d-01', $year, $q * 3)),
            ]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::depreciationProforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the depreciation pro-forma.'];
        }
    }

    /** POST /property-record/depreciation-submit { year, quarter, book_id, particulars? } — creates + submits the quarter's depreciation JEV (all the categories together, once per quarter). */
    public function depreciationSubmit(array $body, int $userId): array
    {
        try {
            $year = (int) ($body['year'] ?? 0);
            $q    = (int) ($body['quarter'] ?? 0);
            $book = (int) ($body['book_id'] ?? 0);
            $pf   = $this->depreciationProforma($year, $q);
            if (empty($pf['success'])) {
                return $pf;
            }
            $d = $pf['data'];
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            if ($d['created']) {
                return ['success' => false, 'message' => 'The depreciation of ' . $d['period'] . ' was already created as Journal Entry Voucher ' . $d['created']['jev_no'] . '.', 'httpCode' => 409];
            }
            if ($d['amount'] <= 0) {
                return ['success' => false, 'message' => 'There is no depreciation to record for ' . $d['period'] . '.'];
            }
            if (!$d['can_create']) {
                return ['success' => false, 'message' => 'The depreciation of ' . $d['period'] . ' can be created from the last month of the quarter.'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $d['particulars'];
            $lines = $d['lines'];
            if (isset($body['entries']) && is_array($body['entries'])) {   // the entries as the user changed them: the category (account) and the amount
                $allowed = [];
                foreach ($d['accounts'] as $a) {
                    $allowed[$a['code']] = true;
                }
                $lines = [];
                $dr = $cr = 0.0;
                foreach ($body['entries'] as $e) {
                    $code = trim((string) ($e['account_code'] ?? ''));
                    $deb  = round((float) ($e['debit'] ?? 0), 2);
                    $crd  = round((float) ($e['credit'] ?? 0), 2);
                    if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                        continue;
                    }
                    if (!isset($allowed[$code])) {
                        return ['success' => false, 'message' => 'Choose a depreciation account for every row.'];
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
            }
            $qEnd    = (new \DateTime(sprintf('%d-%02d-01', $year, $q * 3)))->modify('last day of this month');
            $today   = new \DateTime('today');
            $jevDate = ($qEnd < $today ? $qEnd : $today)->format('Y-m-d');
            $voucher = new DisbursementVoucherService();
            $result  = $voucher->createStandaloneJev([
                'jev_date' => $jevDate, 'book_id' => $book, 'particulars' => $particulars,
                'lines' => array_map(fn($l) => ['account_code' => $l['account_code'], 'debit' => $l['debit'], 'credit' => $l['credit']], $lines),
            ], $userId);
            if (!empty($result['success'])) {
                $jevId = (int) $result['data']['jev_id'];
                App\Execute("UPDATE fims.journal_entry_vouchers SET jev_classification = 'DEPRECIATION', doc_ref_no = " . $this->q($this->deprMarker($year, $q)) . " WHERE jev_id = {$jevId}", 'DB');   // the marker: which quarter
                $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);
                $result['data']['jev_status'] = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';
                $result['data']['jev_date']   = $jevDate;
                $result['message'] = !empty($sub['success'])
                    ? 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.'
                    : 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }

            return $result;
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::depreciationSubmit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the depreciation JEV.'];
        }
    }

    /** GET /property-record/depreciation-schedule?year=&quarter= — the items of ALL the categories for the Quarterly Depreciation Schedule (one page per category). */
    public function depreciationSchedule(int $year, int $q): array
    {
        try {
            if ($year < 2000 || $year > 2100 || $q < 1 || $q > 4) {
                return ['success' => false, 'message' => 'Choose a year and a quarter.'];
            }
            [$prior, $end] = $this->quarterEnds($year, $q);
            $items = array_values(array_filter($this->deprItems(), fn($x) => substr($x['date'], 0, 10) <= $end));
            $cats  = [];
            foreach (self::DEPR_JEV as $gl => $c) {
                $cats[] = ['account' => $gl, 'category' => self::CATEGORIES[$gl] ?? $c[0], 'name' => $c[0]];
            }

            return ['success' => true, 'data' => array_map(fn($x) => $x + ['life_months' => $this->deprLifeMonths($x['code'])], $items), 'categories' => $cats, 'meta' => ['year' => $year, 'quarter' => $q, 'prior' => $prior, 'end' => $end]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::depreciationSchedule ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the schedule.'];
        }
    }
    private function q($v): string
    {
        return App\QuotedValue((string) $v, App\DataType::STRING, 'DB');
    }

    private function config(): array
    {
        $base  = rtrim((string) App\Env('PIS_API_BASE_URL', 'https://apigenerator.staging.nha.gov.ph/api'), '/');
        $token = trim((string) App\Env('PIS_API_TOKEN', ''));

        return [$base, $token];
    }

    /** One PIS request. Returns [json array|null, error message|null]. */
    private function request(string $base, string $token, array $query, string $endpoint = 'inventory_by_po', string $tokenVar = 'PIS_API_TOKEN'): array
    {
        $ch = curl_init($base . '/' . $endpoint . '?' . http_build_query($query));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 25,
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
            return [null, "The Property Inventory System refused the access token. Check {$tokenVar} in .env."];
        }
        if (empty($json['success'])) {
            return [null, (string) ($json['message'] ?? "The Property Inventory System returned an error (HTTP {$http}).")];
        }

        return [$json, null];
    }

    /** Every PIS row of one PO number (all pages). Returns [rows[], error|null]. */
    private function fetchAllRows(string $base, string $token, string $po): array
    {
        $rows = [];
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            [$json, $err] = $this->request($base, $token, ['page' => $page, 'pageSize' => self::PAGE_SIZE, 'PO_NO' => $po]);
            if ($err !== null) {
                return [[], $err];
            }
            $data  = is_array($json['data'] ?? null) ? $json['data'] : [];
            $total = (int) ($json['pagination']['total'] ?? count($data));
            $rows  = array_merge($rows, $data);
            if (!$data || count($rows) >= $total) {
                break;
            }
        }

        return [$rows, null];
    }

    /**
     * The PIS rows of a PO number as typed by the user. PIS PO numbers never carry this system's own "PO-" prefix, so a PO that finds
     * nothing is retried without it. Returns [rows[], poNumberUsedInPIS, error|null].
     */
    private function fetchPo(string $po): array
    {
        [$base, $token] = $this->config();
        if ($token === '') {
            return [[], $po, 'The Property Inventory System access token is not set (PIS_API_TOKEN in .env).'];
        }
        [$rows, $err] = $this->fetchAllRows($base, $token, $po);
        if ($err !== null) {
            return [[], $po, $err];
        }
        $used = $po;
        if (!$rows && preg_match('/^PO-/i', $po)) {
            $used = (string) preg_replace('/^PO-/i', '', $po);
            [$rows, $err] = $this->fetchAllRows($base, $token, $used);
            if ($err !== null) {
                return [[], $used, $err];
            }
        }

        return [$rows, $used, null];
    }

    /** The IAR of a PO number (typed with or without the "PO-" prefix, any case), or null when the PO is not in the IAR module. */
    private function iarFor(string $po): ?array
    {
        $p     = strtoupper(trim($po));
        $forms = array_values(array_unique([$p, 'PO-' . $p, (string) preg_replace('/^PO-/', '', $p)]));
        $in    = implode(',', array_map(fn($x) => $this->q($x), $forms));
        $r     = App\ExecuteRows(
            "SELECT iar_number, po_number FROM fims.inspection_acceptance_report WHERE UPPER(po_number) IN ({$in}) ORDER BY iar_id DESC LIMIT 1",
            'DB'
        );

        return $r ? ['iar_number' => (string) $r[0]['iar_number'], 'po_number' => (string) $r[0]['po_number']] : null;
    }

    private function notInIar(string $po): array
    {
        return ['success' => false, 'message' => "PO '{$po}' is not in the IAR module. Only a PO that already has an IAR can be searched — add its IAR in the IAR module first."];
    }

    private function text($v): string
    {
        return trim((string) ($v ?? ''));
    }

    /** A PIS row reduced to SAVED_KEYS (what is stored). */
    private function keep(array $r): array
    {
        $out = [];
        foreach (self::SAVED_KEYS as $k) {
            $v = $r[$k] ?? null;
            if ($k === 'inv_id' || $k === 'GLCODE_SUB') {
                $out[$k] = $v === null || $v === '' ? null : (int) $v;
            } elseif ($k === 'COST') {
                $out[$k] = (float) ($v ?? 0);
            } else {
                $out[$k] = $this->text($v);
            }
        }

        return $out;
    }

    /** A stored / PIS item (SAVED_KEYS) → what the page shows. */
    private function display(array $k, bool $saved = false): array
    {
        $serv = (string) ($k['SERV'] ?? '');
        if ($saved) {   // the register shows two statuses only: Unserviceable (2; an item added to Asset Disposal stays so until its JEV is posted) or Serviceable
            $serv = in_array($serv, ['2', '5', '6', '7', '8'], true) ? '2' : 'SERVICEABLE';
        } elseif (trim($serv) === '') {
            $serv = 'SERVICEABLE';
        }
        $unit = (string) ($k['UNIT'] ?? '');

        return [
            'inv_id'        => $k['inv_id'] ?? null,
            'saved'         => $saved,
            'property_no'   => $this->text($k['PROPNO'] ?? ''),
            'description'   => $this->text($k['ITEMDESC'] ?? ''),
            'model_no'      => $this->text($k['MODELNO'] ?? ''),
            'serial_no'     => $this->text($k['SNO'] ?? ''),
            'type_no'       => $this->text($k['TYPENO'] ?? ''),
            'is_property'   => $this->text($k['TYPENO'] ?? '') === self::PROPERTY_TYPENO,
            'gl_code'       => $this->text($k['GL'] ?? ''),
            'category'      => $this->text($k['accnt_desc'] ?? ''),
            'gl_code_sub'   => $k['GLCODE_SUB'] ?? null,
            'sub_category'  => $this->text($k['inv_glcode_sub'] ?? ''),
            'unit'          => self::UNIT_LABELS[$unit] ?? $unit,
            'cost'          => (float) ($k['COST'] ?? 0),
            'date_acquired' => $this->text($k['DATEACQD'] ?? ''),
            'status'        => $serv,
            'transferred'   => isset($k['DISP_PROMPT']),   // already added to Asset Disposal: its status can no longer be changed here
            'status_label'  => self::STATUS_LABELS[$serv] ?? $serv,
            'rc_code'       => $this->text($k['RCCODE'] ?? ''),
            'location'      => $this->text($k['dept_proj_desc'] ?? ''),
            'department'    => $this->text($k['DEPTCD'] ?? ''),
            'district'      => $this->text($k['District'] ?? ''),
            'location'      => $this->text($k['LOCATION'] ?? ''),   // the Location within the responsibility center (Edit)
            'desc_override' => $this->text($k['DESC_FULL'] ?? ''),   // the whole description of the list, as the user typed it (Edit)
            'po_no'         => $this->text($k['PO_NO'] ?? ''),
        ];
    }

    /** Numbers for the cards: totals, per status (1-4) and per category (GL code). */
    private function summarize(array $items): array
    {
        $byStatus = [];
        foreach (self::STATUS_LABELS as $code => $label) {
            $byStatus[$code] = ['status' => (string) $code, 'label' => $label, 'count' => 0, 'total_cost' => 0.0];
        }
        $byCategory = [];
        foreach (self::CATEGORIES as $gl => $name) {
            $byCategory[$gl] = ['gl_code' => $gl, 'category' => $name, 'count' => 0, 'total_cost' => 0.0];
        }
        $totalCost  = 0.0;
        foreach ($items as $it) {
            $totalCost += $it['cost'];
            if (isset($byStatus[$it['status']])) {
                $byStatus[$it['status']]['count']++;
                $byStatus[$it['status']]['total_cost'] += $it['cost'];
            }
            $key = $it['gl_code'] !== '' ? $it['gl_code'] : '—';
            $byCategory[$key] ??= ['gl_code' => $it['gl_code'], 'category' => $it['category'], 'count' => 0, 'total_cost' => 0.0];
            if ($byCategory[$key]['category'] === '') { $byCategory[$key]['category'] = $it['category']; }
            $byCategory[$key]['count']++;
            $byCategory[$key]['total_cost'] += $it['cost'];
        }
        $round = function ($s) {
            $s['total_cost'] = round($s['total_cost'], 2);

            return $s;
        };

        return [
            'total_items' => count($items),
            'total_cost'  => round($totalCost, 2),
            'by_status'   => array_values(array_map($round, $byStatus)),
            'by_category' => array_values(array_map($round, $byCategory)),
        ];
    }

    // ───────────────────────── responsibility center ─────────────────────────

    /** "Region 10 - Bukidnon | Misamis" and "region 10 - bukidnon/misamis" compare equal: lower case, one space, "|" = "/", no space around "/". */
    private function norm($s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = str_replace('|', '/', $s);
        $s = (string) preg_replace('/\s*\/\s*/', '/', $s);

        return (string) preg_replace('/\s+/', ' ', $s);
    }

    /** All responsibility centers: [ {rc_id, rc_code, rc_name} ]. */
    private function rcRows(): array
    {
        return App\ExecuteRows("SELECT rc_id, rc_code, rc_name FROM fims.responsibility_code ORDER BY rc_code", 'DB') ?: [];
    }

    /** The center most often chosen in $votes (rc_id => count), the first one on a tie. */
    private function top(array $votes, array $byId): ?array
    {
        if (!$votes) {
            return null;
        }
        arsort($votes);

        return $byId[array_key_first($votes)] ?? null;
    }

    /**
     * Steps 1 and 2 of the responsibility-center search, on the PIS rows only (no database): returns [rc|null, 'RC code'|'Department / District'|null].
     * $rcs = [ {rc_id, rc_code, rc_name} ].
     */
    private function matchRc(array $rows, array $rcs): array
    {
        $byId = $byCode = $byName = [];
        foreach ($rcs as $rc) {
            $byId[(string) $rc['rc_id']] = $rc;
            $byCode[trim((string) $rc['rc_code'])] = $rc;
            $byName[$this->norm($rc['rc_name'])] = $rc;
        }

        // 1) PIS RCCODE = rc_code
        $votes = [];
        foreach ($rows as $r) {
            $code = trim((string) ($r['RCCODE'] ?? ''));
            if ($code !== '' && isset($byCode[$code])) {
                $id = (string) $byCode[$code]['rc_id'];
                $votes[$id] = ($votes[$id] ?? 0) + 1;
            }
        }
        if ($rc = $this->top($votes, $byId)) {
            return [$rc, 'RC code'];
        }

        // 2) PIS department / district text = a center's name (exact, then a long text contained in exactly one center's name)
        $votes = [];
        foreach ($rows as $r) {
            $hit = null;
            foreach ([$r['dept_proj_desc'] ?? '', $r['District'] ?? '', $r['DEPTCD'] ?? ''] as $cand) {
                $n = $this->norm($cand);
                if ($n === '') {
                    continue;
                }
                if (isset($byName[$n])) {
                    $hit = $byName[$n];
                    break;
                }
                if (mb_strlen($n) >= 12) {                       // short codes (e.g. "BML") only ever match a name exactly
                    $contains = array_values(array_filter($rcs, fn($rc) => str_contains($this->norm($rc['rc_name']), $n)));
                    if (count($contains) === 1) {
                        $hit = $contains[0];
                        break;
                    }
                }
            }
            if ($hit) {
                $id = (string) $hit['rc_id'];
                $votes[$id] = ($votes[$id] ?? 0) + 1;
            }
        }
        if ($rc = $this->top($votes, $byId)) {
            return [$rc, 'Department / District'];
        }

        return [null, null];
    }

    /** Step 3: the responsibility center of the PO in the IAR module (the RFA's requesting office). */
    private function iarRc(string $po, array $rcs, ?string $iarPo = null): ?array
    {
        $forms = array_values(array_unique(array_filter([$po, 'PO-' . $po, (string) preg_replace('/^PO-/i', '', $po), $iarPo])));
        $in    = implode(',', array_map(fn($p) => $this->q($p), $forms));
        $row   = App\ExecuteRows(
            "SELECT requesting_rc_id FROM fims.budget_allocation
             WHERE UPPER(COALESCE(allocation_type, '')) = 'RFA' AND deleted_at IS NULL AND po_number IN ({$in}) AND requesting_rc_id IS NOT NULL
             ORDER BY created_at DESC LIMIT 1",
            'DB'
        );
        if (!$row) {
            return null;
        }
        foreach ($rcs as $rc) {
            if ((string) $rc['rc_id'] === (string) $row[0]['requesting_rc_id']) {
                return $rc;
            }
        }

        return null;
    }

    /** The PO's ONE responsibility center: {rc_id, rc_code, rc_name} or null. The rc_id (fims.responsibility_code.rc_id) is what is saved. */
    private function resolveRc(array $rows, string $po, ?string $iarPo = null): ?array
    {
        $rcs = $this->rcRows();
        [$rc] = $this->matchRc($rows, $rcs);
        if (!$rc) {
            $rc = $this->iarRc($po, $rcs, $iarPo);
        }

        return $rc ? ['rc_id' => (string) $rc['rc_id'], 'rc_code' => (string) $rc['rc_code'], 'rc_name' => (string) $rc['rc_name']] : null;
    }

    // ───────────────────────── saved items ─────────────────────────

    /** Which of these PIS inv_id values are already saved (in any PO row)? Returns a set: inv_id => true. */
    private function savedInvIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $in   = implode(',', array_map(fn($i) => $this->q((string) $i), $ids));
        $rows = App\ExecuteRows(
            "SELECT DISTINCT it ->> 'inv_id' AS inv_id FROM {$this->t} p, jsonb_array_elements(p.line_transaction) AS it WHERE it ->> 'inv_id' IN ({$in})
                 UNION SELECT donation_details ->> 'inv_id' FROM {$this->t} WHERE donation_details ->> 'inv_id' IN ({$in})",
            'DB'
        ) ?: [];

        return array_fill_keys(array_map(fn($r) => (int) $r['inv_id'], $rows), true);
    }

    /** The Asset Disposal JEVs (DISP_JEV of the items) that are POSTED — cached for the request. */
    private ?array $postedDisp = null;

    /**
     * An item DROPPED by Asset Disposal leaves the property records / the donated assets only when the JEV of its disposal is POSTED (until then it stays listed, with its dropped status).
     * The disposal sits on the item: DISP_JEV = the JEV id (see AssetDisposalService).
     */
    private function isDropped(array $k): bool
    {
        $id = (int) ($k['DISP_JEV'] ?? 0);
        if ($id <= 0) {
            return false;
        }
        if ($this->postedDisp === null) {
            $this->postedDisp = [];
            foreach (App\ExecuteRows("SELECT j.jev_id FROM fims.journal_entry_vouchers j JOIN fims.settings_status st ON st.id = j.status_id AND st.name = 'POSTED'
                                        WHERE j.jev_id IN (SELECT (e.elem ->> 'DISP_JEV')::int FROM {$this->t} p CROSS JOIN LATERAL jsonb_array_elements(CASE WHEN jsonb_typeof(p.line_transaction) = 'array' THEN p.line_transaction ELSE '[]'::jsonb END) AS e(elem)
                                                            WHERE e.elem ->> 'DISP_JEV' IS NOT NULL)", 'DB') ?: [] as $r) {
                $this->postedDisp[(int) $r['jev_id']] = true;
            }
        }

        return isset($this->postedDisp[$id]);
    }

    /** SQL of the items of every property record row (rows whose line_transaction is not an array have none). */
    private const ELEMENTS = "jsonb_array_elements(CASE WHEN jsonb_typeof(p.line_transaction) = 'array' THEN p.line_transaction ELSE '[]'::jsonb END)";

    private function itemsOf($json): array
    {
        $a = is_string($json) ? json_decode($json, true) : $json;

        return is_array($a) ? array_values(array_filter($a, 'is_array')) : [];
    }

    // ───────────────────────── public: search / save / list ─────────────────────────

    /** GET /property-record/search?po_number= — the PO's items from PIS (status 1-4), what is already saved, and the PO's one responsibility center. */
    public function search(string $poNumber): array
    {
        try {
            $po = trim($poNumber);
            if ($po === '') {
                return ['success' => false, 'message' => 'Enter a PO number to search.'];
            }
            if (mb_strlen($po) > 100) {
                return ['success' => false, 'message' => 'The PO number must be 100 characters or fewer.'];
            }
            $iar = $this->iarFor($po);                      // the PO must already be in the IAR module
            if (!$iar) {
                return $this->notInIar($po);
            }
            [$rows, $used, $err] = $this->fetchPo($po);
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }

            $kept  = array_map(fn($r) => $this->keep($r), $rows);
            // only PAR (TYPENO 1) is a property record: the other items (ICS) are not shown at all
            $kept  = array_values(array_filter($kept, fn($k) => $this->text($k['TYPENO'] ?? '') === self::PROPERTY_TYPENO));
            $shown = array_values(array_filter($kept, fn($k) => in_array((string) $k['SERV'], self::VISIBLE_STATUSES, true)));
            $saved = $this->savedInvIds(array_column($shown, 'inv_id'));
            $items = array_map(fn($k) => $this->display($k, isset($saved[(int) $k['inv_id']])), $shown);
            usort($items, fn($a, $b) => strcmp($a['gl_code'] . $a['property_no'], $b['gl_code'] . $b['property_no']));

            // the PO's responsibility center: the one already saved for this PO, else resolved from PIS / the IAR module
            $existing = App\ExecuteRows(
                "SELECT p.rc_id, rc.rc_code, rc.rc_name FROM {$this->t} p LEFT JOIN fims.responsibility_code rc ON rc.rc_id = p.rc_id WHERE p.po_number = " . $this->q($used),
                'DB'
            );
            if ($existing && $existing[0]['rc_id'] !== null) {
                $rc = ['rc_id' => (string) $existing[0]['rc_id'], 'rc_code' => (string) $existing[0]['rc_code'], 'rc_name' => (string) $existing[0]['rc_name']];
            } else {
                $rc = $this->resolveRc($rows, $used, $iar['po_number']);
            }

            return ['success' => true, 'data' => [
                'po_number'        => $used,
                'iar_number'       => $iar['iar_number'],
                'iar_po'           => $iar['po_number'],
                'items'            => $items,
                'hidden_by_status' => count($kept) - count($shown),         // PIS rows of this PO with status 5-8, not offered
                'saved_count'      => count(array_filter($items, fn($i) => $i['saved'])),
                'rc'               => $rc,
                'summary'          => $this->summarize(array_values(array_filter($items, fn($i) => $i['is_property']))),
            ]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::search - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not search the property records: ' . $e->getMessage()];
        }
    }

    /** POST /property-record/save {po_number, inv_ids[]} — saves ONLY the selected items of that PO (PIS is read again). */
    public function save(string $poNumber, array $invIds, ?int $userId = null): array
    {
        try {
            $po  = trim($poNumber);
            $ids = array_values(array_unique(array_filter(array_map('intval', $invIds), fn($i) => $i > 0)));
            if ($po === '') {
                return ['success' => false, 'message' => 'The PO number is required.'];
            }
            if (!$ids) {
                return ['success' => false, 'message' => 'Select at least one item to save.'];
            }
            $iar = $this->iarFor($po);                      // the PO must already be in the IAR module
            if (!$iar) {
                return $this->notInIar($po);
            }
            [$rows, $used, $err] = $this->fetchPo($po);
            if ($err !== null) {
                return ['success' => false, 'message' => $err];
            }

            // only items that really belong to this PO in PIS and have a status that can be saved
            $kept = array_map(fn($r) => $this->keep($r), $rows);
            $pick = array_values(array_filter(
                $kept,
                fn($k) => in_array((int) $k['inv_id'], $ids, true) && in_array((string) $k['SERV'], self::VISIBLE_STATUSES, true)
            ));
            if (!$pick) {
                return ['success' => false, 'message' => 'None of the selected items was found in the Property Inventory System for this PO (or its status cannot be saved).'];
            }
            $notProp = array_filter($pick, fn($k) => $this->text($k['TYPENO'] ?? '') !== self::PROPERTY_TYPENO);
            if ($notProp) {
                return ['success' => false, 'message' => 'This is not a property record: only items with TYPENO 1 (PAR) can be saved, but ' . count($notProp) . ' of the selected item' . (count($notProp) === 1 ? ' is' : 's are') . ' TYPENO ' . $this->text(reset($notProp)['TYPENO'] ?? '') . '.'];
            }
            $already = $this->savedInvIds(array_column($pick, 'inv_id'));
            $new     = array_values(array_filter($pick, fn($k) => !isset($already[(int) $k['inv_id']])));
            if (!$new) {
                return ['success' => false, 'message' => 'The selected item' . (count($pick) === 1 ? ' is' : 's are') . ' already saved.'];
            }
            $rc   = $this->resolveRc($rows, $used, $iar['po_number']);
            $by   = $userId ? (int) $userId : 'NULL';
            $json = fn(array $items) => $this->q(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '::jsonb';

            App\Execute('BEGIN', 'DB');
            try {
                $cur = App\ExecuteRows("SELECT rc_id, line_transaction FROM {$this->t} WHERE po_number = " . $this->q($used) . ' FOR UPDATE', 'DB');
                if ($cur) {
                    $items = array_merge($this->itemsOf($cur[0]['line_transaction']), $new);
                    $set   = ['line_transaction = ' . $json($items)];
                    if ($cur[0]['rc_id'] === null && $rc) {            // the PO keeps the center it already has; only an empty one is filled
                        $set[] = 'rc_id = ' . $this->q($rc['rc_id']);
                    }
                    App\Execute("UPDATE {$this->t} SET " . implode(', ', $set) . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE po_number = " . $this->q($used), 'DB');
                } else {
                    App\Execute(
                        "INSERT INTO {$this->t} (po_number, rc_id, line_transaction, created_by) VALUES ("
                            . $this->q($used) . ', ' . ($rc ? $this->q($rc['rc_id']) : 'NULL') . ', ' . $json($new) . ", {$by})",
                        'DB'
                    );
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }

            $skipped = count($pick) - count($new);

            return ['success' => true, 'message' => 'Saved ' . count($new) . ' item' . (count($new) === 1 ? '' : 's') . " of PO {$used} to the property records"
                . ($rc ? " ({$rc['rc_name']})" : ' (no responsibility center could be matched)') . ($skipped ? "; {$skipped} already saved" : '') . '.',
                'data' => ['saved' => count($new), 'skipped' => $skipped, 'rc' => $rc]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::save - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not save the property records: ' . $e->getMessage()];
        }
    }

    /** GET /property-record/list — every saved item (one row of items per PO), with its PO's responsibility center, and the numbers for the cards. */
    public function listSaved(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT p.property_record_id, p.po_number, p.line_transaction, rc.rc_code, rc.rc_name, iar.iar_number, (p.donation_details IS NOT NULL) AS donated, dj.jev_no AS dj_jev_no, TO_CHAR(dj.jev_date, 'YYYY-MM-DD') AS dj_jev_date
                 FROM {$this->t} p
                 LEFT JOIN fims.responsibility_code rc ON rc.rc_id = p.rc_id
                 LEFT JOIN fims.journal_entry_vouchers dj ON dj.jev_id = NULLIF(p.donation_details ->> 'jev_id', '')::int
                 LEFT JOIN fims.settings_status ds ON ds.id = dj.status_id
                 LEFT JOIN LATERAL (SELECT i.iar_number FROM fims.inspection_acceptance_report i
                                     WHERE UPPER(i.po_number) IN (UPPER(p.po_number), 'PO-' || UPPER(p.po_number)) ORDER BY i.iar_id DESC LIMIT 1) iar ON TRUE
                 WHERE p.donation_details IS NULL   -- the register lists the PIS items only: a donated asset is counted in the accounts table (iarItems()), once its JEV is approved / posted
                 ORDER BY p.property_record_id DESC",
                'DB'
            ) ?: [];
            $items = [];
            foreach ($rows as $r) {
                foreach ($this->itemsOf($r['line_transaction']) as $k) {
                    if ($this->isDropped($k)) {
                        continue;   // dropped (Asset Disposal: its JEV is posted): it is no longer a property record
                    }
                    $ek = 'PIS|' . $r['po_number'] . '|' . ($k['inv_id'] ?? '');
                    $u = $this->display($k, true) + [
                        'edit_key'      => $ek,
                        'saved_po'      => $r['po_number'],
                        'iar_number'    => (string) ($r['iar_number'] ?? ''),
                        'rc_name'       => (string) ($r['rc_name'] ?? ''),
                        'rc_center_code' => (string) ($r['rc_code'] ?? ''),
                        'donated'       => in_array($r['donated'] ?? false, [true, 't', 'true', 1, '1'], true),
                        'jev_no'        => (string) ($r['dj_jev_no'] ?? ''),   // a donation: its JEV (shown as the JEV reference/date of the register)
                        'jev_date'      => (string) ($r['dj_jev_date'] ?? ''),
                    ];
                    $items[] = $u;
                }
            }

            $grouped = $this->groupRows($items);

            return ['success' => true, 'data' => ['items' => $grouped, 'po_count' => count($rows), 'summary' => $this->summarizeRows($grouped)]];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::listSaved - ' . $e->getMessage());

            return ['success' => false, 'message' => 'Could not load the property records: ' . $e->getMessage()];
        }
    }

    // ───────────────────────── edits: Location / Property Number / Item Description ─────────────────────────

    /**
     * POST /property-record/item-edit { edits: [{ item_key, property_no, item_description, location }] } — the Location within the responsibility center, the Property Number and the Item Description
     * of an item are written ON the item itself (no extra table): an item of the IAR module in its DR's items (inspection_acceptance_report.line_transaction: property_no / description / location),
     * an item saved from the PIS or a donated asset in fims.property_records.line_transaction (PROPNO / ITEMDESC / LOCATION). item_key: 'IAR|<po_number>|<dr_number>|<item index>',
     * 'DON|<property_record_id>|<item index>', 'PIS|<po_number>|<inv_id>'. A blank Property Number keeps the current one; a blank Description goes back to the composed one; a blank Location clears it. The Item Description is the WHOLE description of the list ("1 unit Cabinet Set (sample); SAMPLE (PAR No. SAMPLE-0005)"), kept as typed.
     */
    public function itemEdit(array $body, int $userId): array
    {
        try {
            $edits = is_array($body['edits'] ?? null) ? $body['edits'] : [];
            if (!$edits) {
                return ['success' => false, 'message' => 'Nothing to save.'];
            }
            $clean = [];
            foreach ($edits as $e) {
                $key = trim((string) ($e['item_key'] ?? ''));
                if (!preg_match('/^(IAR|DON|PIS)\|/', $key) || strlen($key) > 250) {
                    return ['success' => false, 'message' => 'The item could not be identified.'];
                }
                $pn  = trim((string) ($e['property_no'] ?? ''));
                $ds  = trim((string) ($e['item_description'] ?? ''));
                $loc = array_key_exists('location', $e) ? trim((string) $e['location']) : null;     // null = not asked: left as it is
                $dep = array_key_exists('department', $e) ? trim((string) $e['department']) : null;   // a donated asset's Department (its Responsibility Center's procured-by code)
                if (strlen($pn) > 100 || strlen((string) $loc) > 255 || strlen($ds) > 1000 || strlen((string) $dep) > 50) {
                    return ['success' => false, 'message' => 'A value is too long.'];
                }
                $st = array_key_exists('status', $e) ? strtoupper(trim((string) $e['status'])) : '';   // '' = unchanged · SERVICEABLE · UNSERVICEABLE
                if ($st !== '' && !in_array($st, ['SERVICEABLE', 'UNSERVICEABLE'], true)) {
                    return ['success' => false, 'message' => 'The status is not valid.'];
                }
                if ($st !== '' && str_starts_with($key, 'IAR|')) {
                    return ['success' => false, 'message' => 'The status of an item of the IAR module cannot be changed here.'];
                }
                $clean[] = [$key, $pn, $ds, $loc, $dep, $st];
            }
            $pns = array_filter(array_column($clean, 1), fn ($v) => $v !== '');
            if (count($pns) !== count(array_unique(array_map('strtoupper', $pns)))) {
                return ['success' => false, 'message' => 'The same Property Number is entered twice.'];
            }
            $json = fn ($v) => $this->q(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '::jsonb';
            foreach ($clean as [$key, $pn, $ds, $loc, $dep, $st]) {
                $p = explode('|', $key);
                if ($p[0] === 'IAR') {
                    [, $po, $dr, $idx] = array_pad($p, 4, '');
                    $row = App\ExecuteRow('SELECT iar_id, line_transaction FROM fims.inspection_acceptance_report WHERE po_number = ' . $this->q($po) . ' LIMIT 1', 'DB');
                    $drs = $row ? (is_string($row['line_transaction']) ? json_decode($row['line_transaction'], true) : $row['line_transaction']) : null;
                    $hit = false;
                    foreach (is_array($drs) ? array_keys($drs) : [] as $di) {
                        if (!is_array($drs[$di]) || (string) ($drs[$di]['dr_number'] ?? '') !== $dr || !is_array($drs[$di]['items'] ?? null)) {
                            continue;
                        }
                        $n = -1;
                        foreach (array_keys($drs[$di]['items']) as $ii) {   // the index of the item among the item arrays (as iarItems() counts)
                            if (!is_array($drs[$di]['items'][$ii]) || ++$n !== (int) $idx) {
                                continue;
                            }
                            $it = &$drs[$di]['items'][$ii];
                            if ($pn !== '') {
                                $it['property_no'] = $pn;
                            }
                            if ($ds !== '') {
                                $it['description_full'] = $ds;   // the whole description of the list, as typed
                            } else {
                                unset($it['description_full']);
                            }
                            if ($loc !== null) {
                                $it['location'] = $loc;
                            }
                            unset($it);
                            $hit = true;
                            break 2;
                        }
                    }
                    if (!$hit) {
                        return ['success' => false, 'message' => 'The item was not found.'];
                    }
                    App\Execute('UPDATE fims.inspection_acceptance_report SET line_transaction = ' . $json($drs) . ' WHERE iar_id = ' . (int) $row['iar_id'], 'DB');
                    continue;
                }
                // an item of fims.property_records (saved from the PIS, or a donation)
                $row = $p[0] === 'DON'
                    ? App\ExecuteRow("SELECT property_record_id, line_transaction FROM {$this->t} WHERE property_record_id = " . (int) ($p[1] ?? 0), 'DB')
                    : App\ExecuteRow("SELECT property_record_id, line_transaction FROM {$this->t} WHERE po_number = " . $this->q($p[1] ?? '') . ' LIMIT 1', 'DB');
                $items = $row ? (is_string($row['line_transaction']) ? json_decode($row['line_transaction'], true) : $row['line_transaction']) : null;
                $hit   = false;
                $n     = -1;
                foreach (is_array($items) ? array_keys($items) : [] as $ii) {
                    if (!is_array($items[$ii])) {
                        continue;
                    }
                    $n++;
                    if ($p[0] === 'DON' ? $n !== (int) ($p[2] ?? 0) : (string) ($items[$ii]['inv_id'] ?? '') !== (string) ($p[2] ?? '')) {
                        continue;
                    }
                    if ($pn !== '') {
                        $items[$ii]['PROPNO'] = $pn;
                    }
                    if ($ds !== '') {
                        $items[$ii]['DESC_FULL'] = $ds;   // the whole description of the list, as typed
                    } else {
                        unset($items[$ii]['DESC_FULL']);
                    }
                    if ($loc !== null) {
                        $items[$ii]['LOCATION'] = $loc;
                    }
                    if ($st !== '') {   // Unserviceable (2) = the item can be added to Asset Disposal; Serviceable takes it back to the status it had (not once it is added there)
                        if (isset($items[$ii]['DISP_PROMPT'])) {
                            return ['success' => false, 'message' => 'The status of an item already added to Asset Disposal cannot be changed.'];
                        }
                        $cur = (string) ($items[$ii]['SERV'] ?? '');
                        if ($st === 'UNSERVICEABLE') {
                            if ($cur !== '2') {
                                $items[$ii]['STATUS_PREV'] = $cur;
                                $items[$ii]['SERV'] = '2';
                            }
                        } elseif ($cur === '2') {
                            $prev = (string) ($items[$ii]['STATUS_PREV'] ?? '3');
                            $items[$ii]['SERV'] = $prev === '' || $prev === '2' ? '3' : $prev;
                            unset($items[$ii]['STATUS_PREV']);
                        }
                    }
                    $hit = true;
                    break;
                }
                if (!$hit) {
                    return ['success' => false, 'message' => 'The item was not found.'];
                }
                $deptSql = '';
                if ($p[0] === 'DON' && $dep !== null) {   // the Department of a donated asset: the code of its row (the description of the old code no longer fits)
                    $old = (string) App\ExecuteScalar("SELECT COALESCE(procured_by_dept, '') FROM {$this->t} WHERE property_record_id = " . (int) $row['property_record_id'], 'DB');
                    if ($dep !== $old) {
                        $deptSql = ', procured_by_dept = ' . ($dep === '' ? 'NULL' : $this->q($dep)) . ', procured_by_dept_description = NULL';
                    }
                }
                App\Execute("UPDATE {$this->t} SET line_transaction = " . $json($items) . $deptSql . ', updated_by = ' . ($userId > 0 ? $userId : 'NULL') . ', updated_at = CURRENT_TIMESTAMP WHERE property_record_id = ' . (int) $row['property_record_id'], 'DB');
            }

            return ['success' => true, 'message' => 'Saved.'];
        } catch (\Throwable $e) {
            App\LogError('PropertyRecordService::itemEdit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the changes.'];
        }
    }

    // ───────────────────────── register rows (ICS combined, PAR one per unit) ─────────────────────────

    private function normText($s): string
    {
        return trim((string) preg_replace('/\s+/', ' ', strtoupper((string) $s)));
    }

    /** For comparing: punctuation, spacing and case are ignored ("FLASH DRIVE, 32GB" = "FLASH DRIVE 32GB"); "N/A" and "0" mean blank. */
    private function keyText($s): string
    {
        $t = trim((string) preg_replace('/[^A-Z0-9]+/', ' ', strtoupper((string) $s)));

        return in_array($t, ['N A', 'NA', '0', 'NONE'], true) ? '' : $t;
    }

    /** Months of depreciation up to $to (default today): it starts the month AFTER the acquisition date (acquired Jan 1 → first month is February). */
    private function monthsSince(string $date, string $to = 'today'): int
    {
        $d = substr($date, 0, 10);
        if ($d === '' || !strtotime($d)) {
            return 0;
        }
        $a = new \DateTime($d);
        $b = new \DateTime($to);

        return max(0, ((int) $b->format('Y') - (int) $a->format('Y')) * 12 + ((int) $b->format('n') - (int) $a->format('n')));
    }

    /** Monthly / accumulated depreciation and book value of ONE unit. ICS: none. */
    private function depreciation(float $cost, string $date, bool $par): array
    {
        if (!$par || $cost <= 0) {
            return ['monthly' => 0.0, 'accum' => 0.0, 'begin' => 0.0, 'book' => round($cost, 2)];
        }
        $base    = round($cost * self::DEPRECIABLE_RATE, 2);
        $monthly = round($base / self::USEFUL_LIFE_MONTHS, 2);
        $accum   = min(round($monthly * $this->monthsSince($date), 2), $base);
        $begin   = min(round($monthly * $this->monthsSince($date, (date('Y') - 1) . '-12-31'), 2), $base);   // accumulated at January 1 of this year

        return ['monthly' => $monthly, 'accum' => $accum, 'begin' => $begin, 'book' => round($cost - $accum, 2)];
    }

    /**
     * The saved units (one per PIS item) → the register rows. Units of the SAME PO + category (GL) + sub category + item name are ONE row, whatever their
     * model, serial, property number, department, cost or status: the quantity is added, property numbers / departments are stacked, serials and models listed.
     *   Unit Cost        = the cost of one unit (the average when the units differ)
     *   Acquisition Cost (a) = the units' costs added = quantity x unit cost
     *   Additional Cost  (b) = 0 (nothing in PIS carries it)
     *   Total book balance (c) = a + b;  Estimated useful life 5 years;  Salvage / residual value = 10% of c
     * Every saved item is a PAR (PIS TYPENO 1) and depreciates (straight line, from its own acquisition date).
     * The description reads "{qty} {unit}s {ITEMDESC}; {serial}, {model} (PAR No. {property numbers})".
     */
    private function groupRows(array $units): array
    {
        $rows = [];
        foreach ($units as $u) {
            $dep = $this->depreciation($u['cost'], $u['date_acquired'], true);
            $key = implode('|', [$this->normText($u['saved_po']), $u['gl_code'], $this->keyText($u['sub_category']), $this->keyText($u['description'])]);
            if (!isset($rows[$key])) {
                $rows[$key] = $u + ['row_type' => 'PAR', 'par_no' => null, 'qty' => 0, 'units' => []];
            }
            $rows[$key]['qty']++;
            $rows[$key]['units'][] = [
                'inv_id'       => $u['inv_id'],
                'edit_key'     => $u['edit_key'] ?? '',
                'desc_override' => $u['desc_override'] ?? '',
                'property_no'  => $u['property_no'],
                'department'   => $u['department'],
                'serial_no'    => $u['serial_no'],
                'model_no'     => $u['model_no'],
                'cost'         => $u['cost'],
                'status'       => $u['status'],
                'status_label' => $u['status_label'],
                'transferred'  => !empty($u['transferred']),
                'accum_depr'   => $dep['accum'],
                'accum_begin'  => $dep['begin'],
                'monthly_depr' => $dep['monthly'],
                'book_value'   => $dep['book'],
            ];
        }

        $out = [];
        foreach ($rows as $r) {
            $clean   = fn($v) => ($v === '' || $v === 'N/A' || $v === '0') ? '' : $v;
            $serials = array_values(array_unique(array_filter(array_map(fn($x) => $clean($x['serial_no']), $r['units']))));
            $models  = array_values(array_unique(array_filter(array_map(fn($x) => $clean($x['model_no']), $r['units']))));
            $depts   = array_values(array_unique(array_filter(array_map(fn($x) => $x['department'], $r['units']))));
            $props   = array_values(array_filter(array_map(fn($x) => $x['property_no'], $r['units'])));
            $unit    = strtolower($r['unit'] !== '' ? $r['unit'] : 'unit');
            $specs   = implode(', ', array_filter([implode(' / ', $serials), implode(' / ', $models)]));
            $r['description_full'] = $r['qty'] . ' ' . $unit . ($r['qty'] === 1 || substr($unit, -1) === 's' ? '' : 's') . ' ' . $r['description']
                . ($specs !== '' ? '; ' . $specs : '') . ($props ? ' (PAR No. ' . implode(', ', $props) . ')' : '');
            foreach ($r['units'] as $x) {   // the description typed by the user (Edit) replaces the composed one
                if (($x['desc_override'] ?? '') !== '') {
                    $r['description_full'] = $x['desc_override'];
                    break;
                }
            }
            $r['departments']  = $depts;
            $r['department']   = implode(', ', $depts);
            $r['property_nos'] = $props;
            $r['property_no']  = implode(', ', $props);
            $r['statuses']     = array_values(array_unique(array_column($r['units'], 'status')));
            $r['acq_cost']     = round(array_sum(array_column($r['units'], 'cost')), 2);          // a = quantity x unit cost
            $r['cost']         = round($r['acq_cost'] / $r['qty'], 2);                             // unit cost
            $r['add_cost']     = 0.0;                                                              // b
            $r['total_cost']   = round($r['acq_cost'] + $r['add_cost'], 2);                        // c = a + b
            $r['life_years']   = self::USEFUL_LIFE_MONTHS / 12;
            $r['salvage']      = round($r['total_cost'] * (1 - self::DEPRECIABLE_RATE), 2);
            $r['accum_depr']   = round(array_sum(array_column($r['units'], 'accum_depr')), 2);
            $r['accum_begin']  = round(array_sum(array_column($r['units'], 'accum_begin')), 2);
            $r['depr_year']    = round(max(0, $r['accum_depr'] - $r['accum_begin']), 2);
            $r['monthly_depr'] = round(array_sum(array_column($r['units'], 'monthly_depr')), 2);
            $r['book_value']   = round(array_sum(array_column($r['units'], 'book_value')), 2);
            $r['remarks']      = $r['book_value'] <= $r['salvage'] + 0.01 ? 'Fully Depreciated' : '';
            $out[] = $r;
        }

        return $out;
    }

    /** Numbers for the category cards of the list: book value, accumulated depreciation and number of register rows per category. */
    private function summarizeRows(array $rows): array
    {
        $byCategory = [];
        foreach (self::CATEGORIES as $gl => $name) {
            $byCategory[$gl] = ['gl_code' => $gl, 'category' => $name, 'count' => 0, 'total_cost' => 0.0, 'total_book' => 0.0, 'total_depr' => 0.0];
        }
        $units = 0;
        foreach ($rows as $r) {
            $units += $r['qty'];
            $key = $r['gl_code'] !== '' ? $r['gl_code'] : '—';
            $byCategory[$key] ??= ['gl_code' => $r['gl_code'], 'category' => $r['category'], 'count' => 0, 'total_cost' => 0.0, 'total_book' => 0.0, 'total_depr' => 0.0];
            $byCategory[$key]['count']++;
            $byCategory[$key]['total_cost'] += $r['total_cost'];
            $byCategory[$key]['total_book'] += $r['book_value'];
            $byCategory[$key]['total_depr'] += $r['accum_depr'];
        }
        $round = function ($s) {
            foreach (['total_cost', 'total_book', 'total_depr'] as $k) {
                $s[$k] = round($s[$k], 2);
            }

            return $s;
        };

        return ['total_items' => $units, 'by_category' => array_values(array_map($round, $byCategory))];
    }
}
