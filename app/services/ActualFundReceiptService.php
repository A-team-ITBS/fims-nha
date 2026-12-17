<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Actual Fund Receipt Recording — app/pages/actual-fund-receipt-page.php, routes app/routes/actual_fund_receipt.php.
 * Table: fims.actual_fund_receipts ("01 - table/65").
 *
 * Treasury records what it ACTUALLY received against a fund FMD registered in the Funding Registry (fims.fund_tracking):
 *   NCA                — a record of tracking type NCA
 *   Funding Agreement  — a Trust Fund or NDRRMC record (the two kinds that carry a funding agreement, Part 1 of their form)
 * FMD's own information (reference, date, amount, agency, bank, agreement fields …) is read from that record and never
 * typed here; Treasury types only the Receipt Date, the Actual Amount Received, the Bank Credit Reference No., the GL / SL
 * account the receipt is booked to (optional, from the chart of accounts — "02 - alter_table/108") and the Supporting Document.
 *
 * STATUS is computed, not stored. A fund may be received in instalments (one row per receipt), so what counts is what has been
 * received TO DATE against the fund's amount:
 *   PARTIAL  (Partially Received)       received to date < the fund's amount
 *   FULL     (Full Amount Received)     received to date >= the fund's amount
 * A receipt's own status is the status AFTER it (its running total — receipts ordered by date, then by when they were entered);
 * `fund_status` is the fund's status after all of its receipts. Nothing blocks a receipt that takes the fund past its amount
 * (it is Full, and the page says by how much it is over) — the registry's own SARO balance is not held to a hard stop either.
 *
 * WHO MAY RECORD: the Treasury Department (its rc_code — compared by rc_code, not rc_id, whose format differs between datasets,
 * as GlobalService::isFmdUser() does for FMD) and the superadmin. Everyone else reads. FAILS CLOSED: a user that cannot be
 * looked up cannot record. The routes enforce it (403); the list also says it (`can_record`) so the page shows the buttons.
 */
class ActualFundReceiptService
{
    private string $table = 'fims.actual_fund_receipts';

    /** Treasury Department — fims.responsibility_code.rc_code (rc_id '014' in the sample data). */
    private const TREASURY_RC_CODE = '35-074-0000000-033';

    public const KIND_NCA = 'NCA';
    public const KIND_AGREEMENT = 'AGREEMENT';

    /** tracking type code (normalised: upper case, "_" → " ") => the kind of source it is. Anything else cannot be received against. */
    private const KIND_OF_TYPE = ['NCA' => self::KIND_NCA, 'TRUST FUND' => self::KIND_AGREEMENT, 'NDRRMC' => self::KIND_AGREEMENT];

    /** what the page calls each tracking type */
    private const TYPE_LABELS = ['NCA' => 'NCA', 'TRUST FUND' => 'Trust Fund', 'NDRRMC' => 'NDRRMC'];

    private const LIST_LIMIT = 2000;
    private const MAX_AMOUNT = 9999999999999999.99;   // NUMERIC(18,2)

    // ── small helpers (same shape as OrSiRegistryService's) ──

    private function str(mixed $v): string
    {
        return App\QuotedValue(trim((string) $v), App\DataType::STRING, 'DB');
    }

    private function ok($data = [], array $extra = []): string
    {
        return json_encode(['success' => true, 'data' => $data] + $extra);
    }

    private function err(string $message, int $httpCode = 400, array $extra = []): string
    {
        return json_encode(['success' => false, 'message' => $message, 'httpCode' => $httpCode] + $extra);
    }

    /**
     * The message for a failed query. A missing receipts table — "01 - table/65" not applied to this database yet — is the one failure a person can
     * fix, so it is named; anything else keeps the generic text (the detail is in the log).
     */
    private function dbFailure(\Throwable $e, string $fallback): string
    {
        App\LogError(static::class . ' ' . $e->getMessage());
        if (stripos($e->getMessage(), 'actual_fund_receipts') !== false && stripos($e->getMessage(), 'does not exist') !== false) {
            return 'The receipts table is not in this database yet. Run "01 - table/65 - fims_actual_fund_receipts.sql" (node install_system.js --sql-only → Run only NEW SQL files).';
        }
        // the GL / SL columns come from "02 - alter_table/108" — a database that has table 65 but not that alter yet fails every receipt query
        if ((stripos($e->getMessage(), 'coa_account_id') !== false || stripos($e->getMessage(), 'sl_code') !== false) && stripos($e->getMessage(), 'does not exist') !== false) {
            return 'The receipts table has no GL / SL columns yet. Run "02 - alter_table/108 - actual_fund_receipts_add_gl_sl.sql" (node install_system.js --sql-only → Run only NEW SQL files).';
        }

        return $fallback;
    }

    /** SQL: the tracking type code of alias $tt, normalised the way KIND_OF_TYPE is keyed. */
    private function typeSql(string $tt): string
    {
        return "REPLACE(UPPER(BTRIM({$tt}.fund_tracking_code)), '_', ' ')";
    }

    /** SQL list of the tracking type codes that make up a kind (or every receivable kind when $kind is empty / unknown). */
    private function typeListSql(string $kind): string
    {
        $codes = array_keys(array_filter(
            self::KIND_OF_TYPE,
            static fn (string $k): bool => $kind === '' || $k === $kind
        ));
        if (!$codes) {
            $codes = array_keys(self::KIND_OF_TYPE);
        }

        return implode(', ', array_map(fn (string $c): string => $this->str($c), $codes));
    }

    /** A Postgres boolean as it may arrive: a real bool, or the text 't' / 'f' (FILTER_VALIDATE_BOOLEAN does not know 't'). */
    private static function bool(mixed $v): bool
    {
        return $v === true || in_array(strtolower(trim((string) $v)), ['t', 'true', '1', 'y', 'yes'], true);
    }

    /** PARTIAL / FULL for what has been received to date against a fund's amount. */
    private static function statusOf(float|string|null $receivedToDate, float|string|null $fundAmount): string
    {
        return round((float) $receivedToDate, 2) >= round((float) $fundAmount, 2) ? 'FULL' : 'PARTIAL';
    }

    private static function statusLabel(string $status): string
    {
        return ['PARTIAL' => 'Partially Received', 'FULL' => 'Full Amount Received'][$status] ?? $status;
    }

    // ── who may record ──

    public function canRecord(int $userId): bool
    {
        try {
            if (GlobalService::isSuperAdminUser($userId)) {
                return true;
            }
            if ($userId <= 0) {
                return false;
            }
            $rcCode = App\ExecuteScalar(
                'SELECT rc.rc_code FROM uac.users u JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = ' . $userId,
                'DB'
            );

            return trim((string) $rcCode) === self::TREASURY_RC_CODE;
        } catch (\Throwable $e) {
            App\LogError('ActualFundReceiptService::canRecord ' . $e->getMessage());

            return false;
        }
    }

    // ── reading ──

    /**
     * The receipts, newest first, each with the fund it is for (as FMD registered it) and the running figures.
     * Params: kind (NCA | AGREEMENT), status (PARTIAL | FULL — a receipt's own status), q (fund reference / agency / SARO / description /
     * bank credit reference), from, to (receipt date).
     */
    public function getList(array $params, int $userId): string
    {
        $where = ['1=1'];
        $kind = strtoupper(trim((string) ($params['kind'] ?? '')));
        if (in_array($kind, [self::KIND_NCA, self::KIND_AGREEMENT], true)) {
            $where[] = "{$this->typeSql('tt')} IN ({$this->typeListSql($kind)})";
        }
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            $d = trim((string) ($params[$key] ?? ''));
            if ($this->validDate($d)) {
                $where[] = "r.receipt_date {$op} " . $this->str($d);
            }
        }
        $q = trim((string) ($params['q'] ?? ''));
        if ($q !== '') {
            $like = $this->str('%' . addcslashes($q, '%_\\') . '%');
            $where[] = "(f.reference_id ILIKE {$like} OR r.bank_credit_reference_no ILIKE {$like} OR f.agency_name ILIKE {$like}
                         OR f.description ILIKE {$like} OR par.reference_id ILIKE {$like})";
        }
        $whereSql = implode(' AND ', $where);
        $limit = self::LIST_LIMIT;
        // Said with the answer AND with a failure: who may record does not depend on the receipts being readable (the page shows its Record button from it)
        $canRecord = $this->canRecord($userId);

        try {
            $rows = App\ExecuteRowsAssociative(
                "{$this->receiptsCte()}
                 SELECT r.*, {$this->fundColumns()}
                   FROM r
                   LEFT JOIN fims.fund_tracking f ON f.id = r.fund_tracking_id
                   LEFT JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = f.tracking_type_id
                   LEFT JOIN fims.fund_tracking par ON par.id = f.parent_id AND par.deleted_at IS NULL
                   {$this->ledgerJoins()}
                  WHERE {$whereSql}
                  ORDER BY r.receipt_date DESC, r.receipt_id DESC
                  LIMIT {$limit}",
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Could not read the receipts.'), 500, ['can_record' => $canRecord]);
        }

        $rows = $this->decorate($rows);
        $status = strtoupper(trim((string) ($params['status'] ?? '')));
        if ($status === 'PARTIAL' || $status === 'FULL') {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['status'] === $status));
        }

        return $this->ok($rows, ['can_record' => $canRecord]);
    }

    /** CTE `r`: every live receipt with what the fund had received after it (`received_to_date`) and in all (`fund_received_total`). */
    private function receiptsCte(): string
    {
        return "WITH r AS (
                    SELECT x.receipt_id, x.fund_tracking_id, x.receipt_date, x.amount_received, x.bank_credit_reference_no,
                           x.coa_account_id, x.sl_code, x.multiple_node_id, x.created_by, x.created_at, x.updated_at,
                           SUM(x.amount_received) OVER (PARTITION BY x.fund_tracking_id ORDER BY x.receipt_date, x.receipt_id) AS received_to_date,
                           SUM(x.amount_received) OVER (PARTITION BY x.fund_tracking_id) AS fund_received_total
                      FROM {$this->table} x
                     WHERE x.deleted_at IS NULL
                )";
    }

    /**
     * the fund's own columns a receipt row carries (alias f = the fund, tt = its type, par = its parent) and the receipt's GL / SL account
     * as the chart of accounts names them (aliases gl / sl — add ledgerJoins() to the query)
     */
    private function fundColumns(): string
    {
        return "f.reference_id AS fund_reference_id, f.description AS fund_description, f.agency_name AS fund_agency_name,
                f.fiscal_year AS fund_fiscal_year, f.date AS fund_date, f.amount AS fund_amount, f.deleted_at IS NOT NULL AS fund_deleted,
                {$this->typeSql('tt')} AS type_code, par.reference_id AS parent_reference_id,
                gl.account_code AS gl_account_code, gl.account_title AS gl_account_title, gl.status AS gl_account_status,
                sl.account_code AS sl_account_code, sl.account_title AS sl_account_title, sl.status AS sl_account_status";
    }

    /** the joins fundColumns() needs for the receipt's GL / SL account (receipt alias r) */
    private function ledgerJoins(): string
    {
        return 'LEFT JOIN fims.chart_of_accounts gl ON gl.account_id = r.coa_account_id
                   LEFT JOIN fims.chart_of_accounts sl ON sl.account_id = r.sl_code';
    }

    /**
     * Adds what the page needs to receipt rows from receiptsCte() + fundColumns(): the kind and label of the fund, the numbers as numbers,
     * the balance and both statuses, and its supporting documents (`documents`: document_name, link and a fresh view_url each; `document_count`).
     *
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function decorate(array $rows): array
    {
        $docs = (new FileUploadServices())->attachmentsForMany(array_column($rows, 'multiple_node_id'));
        foreach ($rows as &$r) {
            $type = (string) ($r['type_code'] ?? '');
            $r['receipt_id'] = (int) $r['receipt_id'];
            $r['fund_tracking_id'] = (int) $r['fund_tracking_id'];
            $r['kind'] = self::KIND_OF_TYPE[$type] ?? null;
            $r['type_label'] = self::TYPE_LABELS[$type] ?? $type;
            $r['fund_deleted'] = self::bool($r['fund_deleted']);
            foreach (['amount_received', 'received_to_date', 'fund_received_total', 'fund_amount'] as $n) {
                $r[$n] = round((float) ($r[$n] ?? 0), 2);
            }
            $r['balance'] = round($r['fund_amount'] - $r['received_to_date'], 2);
            $r['status'] = self::statusOf($r['received_to_date'], $r['fund_amount']);
            $r['status_label'] = self::statusLabel($r['status']);
            $r['fund_status'] = self::statusOf($r['fund_received_total'], $r['fund_amount']);
            $r['documents'] = array_map(
                static fn (array $a) => ['document_name' => $a['file_meta']['document_name'], 'link' => $a['file_meta']['link'], 'view_url' => $a['file_meta']['view_url']],
                $docs[strtolower((string) ($r['multiple_node_id'] ?? ''))] ?? []
            );
            $r['document_count'] = count($r['documents']);
        }
        unset($r);

        return $rows;
    }

    /**
     * The receipts recorded against each of the given funds — what the Funding Registry's View Details shows on an NCA (its own receipts) and on a SARO (the receipts
     * of the NCAs released under it). One query for all of them, plus one for the documents.
     *
     * @param list<int|string> $fundIds fims.fund_tracking ids
     * @return array<int,list<array<string,mixed>>> fund id => its receipts, oldest first (receipt date, then when entered); a fund with none is absent. Each receipt:
     *         receipt_id, fund_tracking_id, receipt_date, amount_received, bank_credit_reference_no, the receipt's GL / SL account (coa_account_id, sl_code, gl_account_code / _title,
     *         sl_account_code / _title — null when none was picked), received_to_date, balance (the fund's amount less received_to_date),
     *         status PARTIAL | FULL and status_label — the fund's standing AFTER that receipt, as in the list — and documents[] (document_name, link, view_url) + document_count.
     * Throws when the query fails (say table 65 is not applied yet): the caller decides what that means — the registry leaves the receipts out and never blocks the record.
     */
    public function forFunds(array $fundIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $fundIds), static fn (int $i): bool => $i > 0)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', $ids);
        // With the GL / SL account of each receipt. Before alter 108 is applied the table has no such columns: then the receipts are read without them (the section keeps
        // showing, the GL / SL cells say "—") instead of the whole read failing and the registry dropping the section.
        $rows = [];
        foreach ([true, false] as $withLedger) {
            $ledgerCols = $withLedger ? ', x.coa_account_id, x.sl_code' : '';
            $ledgerSel = $withLedger ? ', gl.account_code AS gl_account_code, gl.account_title AS gl_account_title, sl.account_code AS sl_account_code, sl.account_title AS sl_account_title' : '';
            $ledgerJoin = $withLedger ? $this->ledgerJoins() : '';
            try {
                $rows = App\ExecuteRowsAssociative(
                    "WITH r AS (
                         SELECT x.receipt_id, x.fund_tracking_id, x.receipt_date, x.amount_received, x.bank_credit_reference_no, x.multiple_node_id{$ledgerCols},
                                SUM(x.amount_received) OVER (PARTITION BY x.fund_tracking_id ORDER BY x.receipt_date, x.receipt_id) AS received_to_date
                           FROM {$this->table} x
                          WHERE x.deleted_at IS NULL AND x.fund_tracking_id IN ({$in})
                     )
                     SELECT r.*, f.amount AS fund_amount{$ledgerSel}
                       FROM r
                       LEFT JOIN fims.fund_tracking f ON f.id = r.fund_tracking_id
                       {$ledgerJoin}
                      ORDER BY r.fund_tracking_id, r.receipt_date, r.receipt_id",
                    'DB'
                ) ?: [];
                break;
            } catch (\Throwable $e) {
                if (!$withLedger) {
                    throw $e;
                }
            }
        }

        $docs = (new FileUploadServices())->attachmentsForMany(array_column($rows, 'multiple_node_id'));
        $byFund = [];
        foreach ($rows as $r) {
            $toDate = round((float) ($r['received_to_date'] ?? 0), 2);
            $amount = round((float) ($r['fund_amount'] ?? 0), 2);
            $status = self::statusOf($toDate, $amount);
            $documents = array_map(
                static fn (array $a) => ['document_name' => $a['file_meta']['document_name'], 'link' => $a['file_meta']['link'], 'view_url' => $a['file_meta']['view_url']],
                $docs[strtolower((string) ($r['multiple_node_id'] ?? ''))] ?? []
            );
            $byFund[(int) $r['fund_tracking_id']][] = [
                'receipt_id'               => (int) $r['receipt_id'],
                'fund_tracking_id'         => (int) $r['fund_tracking_id'],
                'receipt_date'             => $r['receipt_date'],
                'amount_received'          => round((float) ($r['amount_received'] ?? 0), 2),
                'bank_credit_reference_no' => (string) ($r['bank_credit_reference_no'] ?? ''),
                'coa_account_id'           => $r['coa_account_id'] ?? null,
                'sl_code'                  => $r['sl_code'] ?? null,
                'gl_account_code'          => $r['gl_account_code'] ?? null,
                'gl_account_title'         => $r['gl_account_title'] ?? null,
                'sl_account_code'          => $r['sl_account_code'] ?? null,
                'sl_account_title'         => $r['sl_account_title'] ?? null,
                'received_to_date'         => $toDate,
                'balance'                  => round($amount - $toDate, 2),
                'status'                   => $status,
                'status_label'             => self::statusLabel($status),
                'documents'                => $documents,
                'document_count'           => count($documents),
            ];
        }

        return $byFund;
    }

    /**
     * The funds Treasury can record a receipt for — GET /actual-fund-receipts/sources?kind=NCA|AGREEMENT[&q=…]: the NCAs, or the funding
     * agreements (Trust Fund + NDRRMC records), each with what has been received so far (`received_total`, `status` NONE | PARTIAL | FULL).
     */
    public function getSources(array $params): string
    {
        $kind = strtoupper(trim((string) ($params['kind'] ?? '')));
        if (!in_array($kind, [self::KIND_NCA, self::KIND_AGREEMENT], true)) {
            return $this->err('Choose NCA or Funding Agreement.');
        }
        $q = trim((string) ($params['q'] ?? ''));
        $qSql = '';
        if ($q !== '') {
            $like = $this->str('%' . addcslashes($q, '%_\\') . '%');
            $qSql = " AND (f.reference_id ILIKE {$like} OR f.agency_name ILIKE {$like} OR f.description ILIKE {$like} OR par.reference_id ILIKE {$like})";
        }

        try {
            $rows = App\ExecuteRowsAssociative(
                "SELECT f.id, f.reference_id, f.description, f.agency_name, f.fiscal_year, f.date, f.amount,
                        {$this->typeSql('tt')} AS type_code, par.reference_id AS parent_reference_id,
                        COALESCE(rc.total, 0) AS received_total, COALESCE(rc.cnt, 0) AS receipt_count
                   FROM fims.fund_tracking f
                   JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = f.tracking_type_id
                   LEFT JOIN fims.fund_tracking par ON par.id = f.parent_id AND par.deleted_at IS NULL
                   LEFT JOIN (SELECT fund_tracking_id, SUM(amount_received) AS total, COUNT(*) AS cnt
                                FROM {$this->table} WHERE deleted_at IS NULL GROUP BY fund_tracking_id) rc ON rc.fund_tracking_id = f.id
                  WHERE f.deleted_at IS NULL AND {$this->typeSql('tt')} IN ({$this->typeListSql($kind)}){$qSql}
                  ORDER BY f.fiscal_year DESC NULLS LAST, f.reference_id
                  LIMIT 1000",
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Could not read the funds.'), 500);
        }
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['type_label'] = self::TYPE_LABELS[$r['type_code']] ?? $r['type_code'];
            $r['amount'] = round((float) ($r['amount'] ?? 0), 2);
            $r['received_total'] = round((float) $r['received_total'], 2);
            $r['receipt_count'] = (int) $r['receipt_count'];
            $r['status'] = $r['receipt_count'] === 0 ? 'NONE' : self::statusOf($r['received_total'], $r['amount']);
        }
        unset($r);

        return $this->ok($rows);
    }

    /**
     * One fund as FMD registered it, with what Treasury has received against it — GET /actual-fund-receipts/fund/{id}. The registered information
     * is read from fims.fund_tracking (nothing of it is copied into the receipts), `receipts` is the fund's receipt history (oldest first, each with
     * its running total and status) and `status` is NONE / PARTIAL / FULL for the fund as a whole.
     */
    public function getFund(int $fundId): string
    {
        try {
            return $this->doGetFund($fundId);
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Could not read that fund record.'), 500);
        }
    }

    private function doGetFund(int $fundId): string
    {
        $f = $this->fetchFund($fundId);
        if (!$f) {
            return $this->err('That fund record was not found, or it is not an NCA or a funding agreement.', 404);
        }

        try {
            $receipts = App\ExecuteRowsAssociative(
                "{$this->receiptsCte()}
                 SELECT r.*, {$this->fundColumns()}
                   FROM r
                   LEFT JOIN fims.fund_tracking f ON f.id = r.fund_tracking_id
                   LEFT JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = f.tracking_type_id
                   LEFT JOIN fims.fund_tracking par ON par.id = f.parent_id AND par.deleted_at IS NULL
                   {$this->ledgerJoins()}
                  WHERE r.fund_tracking_id = {$fundId}
                  ORDER BY r.receipt_date, r.receipt_id",
                'DB'
            ) ?: [];
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Could not read the receipts of that fund.'), 500);
        }
        $receipts = $this->decorate($receipts);
        $received = round(array_sum(array_column($receipts, 'amount_received')), 2);
        $f['received_total'] = $received;
        $f['balance'] = round($f['amount'] - $received, 2);
        $f['receipt_count'] = count($receipts);
        $f['status'] = $receipts ? self::statusOf($received, $f['amount']) : 'NONE';
        $f['status_label'] = $receipts ? self::statusLabel($f['status']) : 'No receipt yet';
        $f['receipts'] = $receipts;

        return $this->ok($f);
    }

    /**
     * A receivable fund (NCA / Trust Fund / NDRRMC, not deleted) with everything the page shows of FMD's registration, or null.
     *
     * @return array<string,mixed>|null
     */
    private function fetchFund(int $fundId): ?array
    {
        if ($fundId <= 0) {
            return null;
        }
        $row = App\ExecuteRow(
            "SELECT f.id, f.reference_id, f.fiscal_year, f.date, f.amount, f.description, f.purpose, f.remarks, f.agency_name,
                    f.bank_account_no, f.fund_source, f.external_fund_name, f.funding_authority_type, f.document_reference_no,
                    f.agreement_date, f.subject_to_liquidation, f.liquidation_deadline, f.is_supplemental,
                    {$this->typeSql('tt')} AS type_code,
                    par.id AS parent_id, par.reference_id AS parent_reference_id, par.amount AS parent_amount,
                    ba.bank_name AS bank_name, ba.account_name AS bank_account_name
               FROM fims.fund_tracking f
               JOIN fims.fund_tracking_type tt ON tt.fund_tracking_type_id = f.tracking_type_id
               LEFT JOIN fims.fund_tracking par ON par.id = f.parent_id AND par.deleted_at IS NULL
               LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = f.bank_account_id
              WHERE f.id = {$fundId} AND f.deleted_at IS NULL AND {$this->typeSql('tt')} IN ({$this->typeListSql('')})",
            'DB'
        );
        if (!$row) {
            return null;
        }
        $type = (string) $row['type_code'];
        $row['id'] = (int) $row['id'];
        $row['kind'] = self::KIND_OF_TYPE[$type];
        $row['type_label'] = self::TYPE_LABELS[$type] ?? $type;
        $row['amount'] = round((float) ($row['amount'] ?? 0), 2);
        $row['parent_amount'] = $row['parent_amount'] !== null ? round((float) $row['parent_amount'], 2) : null;
        $row['subject_to_liquidation'] = self::bool($row['subject_to_liquidation']);
        $row['is_supplemental'] = self::bool($row['is_supplemental']);
        $row['fund_source_label'] = FundTrackingServices::FUND_SOURCES[$row['fund_source'] ?? ''] ?? null;
        $row['funding_authority_type_label'] = FundTrackingServices::FUNDING_AUTHORITY_TYPES[$row['funding_authority_type'] ?? ''] ?? null;

        return $row;
    }

    // ── writing ──

    private function validDate(string $d): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * Records a receipt (no `receipt_id`) or corrects one (its `receipt_id`; the fund it is for cannot be changed — delete it and record another).
     * Treasury types: receipt_date (YYYY-MM-DD), amount_received (> 0), bank_credit_reference_no, optionally the GL / SL account it is booked to
     * (`coa_account_id` = the GL's chart_of_accounts.account_id, `sl_code` = the SL's account_id — "02 - alter_table/108"; see checkLedgers()), and optionally `documents` — the Supporting
     * Documents as [{document_name, link}] (link = the key POST /api/upload/file returned, or a typed link), saved as one upload batch the way the
     * SARO form saves its documents. Leave `documents` out to keep a receipt's documents as they are; send [] to remove them all.
     * A new receipt names its fund with fund_tracking_id.
     * Returns { receipt_id, status, status_label, received_total, balance } — the status of the FUND after this receipt.
     */
    public function save(array $data, int $userId): string
    {
        try {
            return $this->doSave($data, $userId);
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Failed to save the receipt.'), 500);
        }
    }

    private function doSave(array $data, int $userId): string
    {
        if (!$this->canRecord($userId)) {
            return $this->err('Only the Treasury Department can record fund receipts.', 403);
        }
        $receiptId = (int) ($data['receipt_id'] ?? 0);
        if ($receiptId > 0) {
            $existing = App\ExecuteRow("SELECT receipt_id, fund_tracking_id, coa_account_id, sl_code FROM {$this->table} WHERE receipt_id = {$receiptId} AND deleted_at IS NULL", 'DB');
            if (!$existing) {
                return $this->err('That receipt was not found.', 404);
            }
            $fundId = (int) $existing['fund_tracking_id'];
        } else {
            $fundId = (int) ($data['fund_tracking_id'] ?? 0);
            if ($fundId <= 0) {
                return $this->err('Select the NCA or funding agreement the money was received for.');
            }
        }
        $fund = $this->fetchFund($fundId);
        if (!$fund) {
            return $this->err('That fund record was not found, or it is not an NCA or a funding agreement.', 404);
        }

        $date = trim((string) ($data['receipt_date'] ?? ''));
        if (!$this->validDate($date)) {
            return $this->err('Receipt Date is required.');
        }
        $rawAmount = str_replace(',', '', trim((string) ($data['amount_received'] ?? '')));
        if ($rawAmount === '' || !is_numeric($rawAmount) || (float) $rawAmount <= 0) {
            return $this->err('Actual Amount Received must be more than zero.');
        }
        $amount = round((float) $rawAmount, 2);
        if ($amount > self::MAX_AMOUNT) {
            return $this->err('Actual Amount Received is too large.');
        }
        $ref = trim((string) ($data['bank_credit_reference_no'] ?? ''));
        if ($ref === '') {
            return $this->err('Bank Credit Reference No. is required.');
        }
        if (mb_strlen($ref) > 100) {
            return $this->err('Bank Credit Reference No. is too long (100 characters at most).');
        }
        // the same bank credit reference twice on one fund is a double entry
        $dupe = App\ExecuteScalar(
            "SELECT receipt_id FROM {$this->table}
              WHERE fund_tracking_id = {$fundId} AND deleted_at IS NULL AND LOWER(BTRIM(bank_credit_reference_no)) = LOWER({$this->str($ref)})"
                . ($receiptId > 0 ? " AND receipt_id <> {$receiptId}" : ''),
            'DB'
        );
        if ($dupe) {
            return $this->err("Bank Credit Reference No. \"{$ref}\" is already recorded for this fund.");
        }

        // GL / SL (optional): checked only when sent — a save that leaves them out keeps what the receipt has
        $ledgers = $this->checkLedgers($data, $receiptId > 0 ? $existing : null);
        if (is_string($ledgers)) {
            return $this->err($ledgers, 422);
        }

        // The documents go up LAST, once everything the receipt itself can be refused for has passed — a receipt that is then rejected would
        // leave a batch of files nobody points at. null = not sent, keep what the receipt has.
        $documents = $this->saveDocuments($data, $userId);
        if (isset($documents['error'])) {
            return $documents['error'];
        }
        $batch = $documents['sql'];
        $docSet = $batch === null ? '' : ", multiple_node_id = {$batch}";
        $glSql = $ledgers['gl'] === null ? 'NULL' : $this->str($ledgers['gl']);
        $slSql = $ledgers['sl'] === null ? 'NULL' : $this->str($ledgers['sl']);
        $ledgerSet = $ledgers['set'] ? ", coa_account_id = {$glSql}, sl_code = {$slSql}" : '';
        try {
            if ($receiptId > 0) {
                App\Execute(
                    "UPDATE {$this->table} SET receipt_date = {$this->str($date)}, amount_received = {$amount},
                            bank_credit_reference_no = {$this->str($ref)}{$docSet}{$ledgerSet},
                            updated_by = {$this->userSql($userId)}, updated_at = CURRENT_TIMESTAMP
                      WHERE receipt_id = {$receiptId}",
                    'DB'
                );
            } else {
                $row = App\ExecuteRow(
                    "INSERT INTO {$this->table}
                        (fund_tracking_id, receipt_date, amount_received, bank_credit_reference_no, coa_account_id, sl_code, multiple_node_id, created_by)
                     VALUES ({$fundId}, {$this->str($date)}, {$amount}, {$this->str($ref)}, {$glSql}, {$slSql}, " . ($batch ?? 'NULL') . ", {$this->userSql($userId)})
                     RETURNING receipt_id",
                    'DB'
                );
                $receiptId = (int) $row['receipt_id'];
            }
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Failed to save the receipt.'), 500);
        }

        return $this->ok(['receipt_id' => $receiptId] + $this->fundStanding($fundId, $fund['amount']));
    }

    // ── General Ledger / Subsidiary Ledger — straight from the chart of accounts, by account code (the Funding Agency page's rules, AgencyServices::checkLedgers()) ──
    //   GL = an Active account whose code has 4 segments (1-06-03-010); SL = an Active child of it with the 5th segment (1-06-03-010-01). Both optional.
    private const GL_CODE = '/^[0-9]-[0-9]{2}-[0-9]{2}-[0-9]{3}$/';

    /** @return array<string,mixed>|null the chart-of-accounts row of an account_id */
    private function coaRow(string $accountId): ?array
    {
        return App\ExecuteRow(
            'SELECT account_id, account_code, account_title, status, TRIM(parent_account_id) AS parent_account_id FROM fims.chart_of_accounts WHERE account_id = ' . $this->str($accountId),
            'DB'
        ) ?: null;
    }

    /**
     * The GL / SL a save request carries (`coa_account_id`, `sl_code`; a blank value = none). Leaving both keys out keeps what the receipt has (`set` false).
     * An account is only checked when it is being set or changed, so a receipt whose account the client deactivated later can still be saved as it is; changing the
     * GL without sending an `sl_code` drops the old SL, which belonged to the old GL. $current = the stored receipt row when correcting one.
     *
     * @param array<string,mixed>|null $current
     * @return array{gl: ?string, sl: ?string, set: bool}|string the accounts to store, or the message of the first thing wrong
     */
    private function checkLedgers(array $data, ?array $current): array|string
    {
        $hasGl = array_key_exists('coa_account_id', $data);
        $hasSl = array_key_exists('sl_code', $data);
        if (!$hasGl && !$hasSl) {
            return ['gl' => null, 'sl' => null, 'set' => false];
        }
        $clean = static function (mixed $v): ?string {
            $v = is_scalar($v) ? trim((string) $v) : '';

            return $v === '' ? null : $v;
        };
        $curGl = $clean($current['coa_account_id'] ?? null);
        $curSl = $clean($current['sl_code'] ?? null);
        $gl = $hasGl ? $clean($data['coa_account_id']) : $curGl;
        $sl = $hasSl ? $clean($data['sl_code']) : ($hasGl && $gl !== $curGl ? null : $curSl);

        if ($sl !== null && $gl === null) {
            return 'Pick the GL account first — a sub-ledger belongs to a GL account.';
        }
        $glRow = null;
        if ($gl !== null && $gl !== $curGl) {
            $glRow = $this->coaRow($gl);
            if (!$glRow) {
                return 'The GL account was not found in the chart of accounts.';
            }
            if (!preg_match(self::GL_CODE, (string) $glRow['account_code'])) {
                return "{$glRow['account_code']} is not a General Ledger account — a GL is the 4-segment account code, for example 1-06-03-010.";
            }
            if (($glRow['status'] ?? '') !== 'Active') {
                return "{$glRow['account_code']} is Inactive in the chart of accounts.";
            }
        }
        if ($sl !== null && ($sl !== $curSl || $gl !== $curGl)) {
            $glRow ??= $this->coaRow((string) $gl);
            $slRow = $this->coaRow($sl);
            if (!$slRow) {
                return 'The sub-ledger was not found in the chart of accounts.';
            }
            if (!$glRow || (string) $slRow['parent_account_id'] !== (string) $glRow['account_id']
                || !preg_match('/^' . preg_quote((string) $glRow['account_code'], '/') . '-[^-]+$/', (string) $slRow['account_code'])) {
                return "{$slRow['account_code']} is not a sub-ledger of " . ($glRow['account_code'] ?? 'that GL account') . ' — an SL is the 5th segment under its GL account, for example ' . ($glRow['account_code'] ?? '1-06-03-010') . '-01.';
            }
            if (($slRow['status'] ?? '') !== 'Active') {
                return "{$slRow['account_code']} is Inactive in the chart of accounts.";
            }
        }

        return ['gl' => $gl, 'sl' => $sl, 'set' => true];
    }

    /**
     * Saves the `documents` a save request carries as one upload batch (fims.ip_filemeta + fims.file_attachments, the same path the SARO form uses).
     * Returns ['sql' => …] — null = `documents` was not sent (keep what the receipt has), 'NULL' = none left (clears them), or the new batch's
     * uuid literal — or ['error' => <the failure answer>].
     *
     * @return array{sql: ?string}|array{error: string}
     */
    private function saveDocuments(array $data, int $userId): array
    {
        if (!array_key_exists('documents', $data)) {
            return ['sql' => null];
        }
        $docs = [];
        foreach (is_array($data['documents']) ? $data['documents'] : [] as $d) {
            if (!is_array($d)) {
                return ['error' => $this->err('The supporting documents are not valid.')];
            }
            $name = isset($d['document_name']) && is_scalar($d['document_name']) ? trim((string) $d['document_name']) : '';
            $link = isset($d['link']) && is_scalar($d['link']) ? trim((string) $d['link']) : '';
            if ($name === '' && $link === '') {
                continue;   // an empty row of the form
            }
            $docs[] = ['document_name' => $name, 'link' => $link];
        }
        if (!$docs) {
            return ['sql' => 'NULL'];
        }

        $up = (new FileUploadServices())->multiUpload(['file_data' => $docs], $userId > 0 ? $userId : null);
        if (empty($up['success']) || empty($up['multiple_node_id'])) {
            $why = (is_array($up['errors'] ?? null) ? ($up['errors'][0] ?? '') : '') ?: ($up['message'] ?? '');

            return ['error' => $this->err('The supporting documents could not be saved' . ($why !== '' ? ': ' . $why : '.'))];
        }

        return ['sql' => $this->str((string) $up['multiple_node_id']) . '::uuid'];
    }

    /** Removes a receipt from its fund's total (soft delete). */
    public function delete(int $receiptId, int $userId): string
    {
        try {
            return $this->doDelete($receiptId, $userId);
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Failed to delete the receipt.'), 500);
        }
    }

    private function doDelete(int $receiptId, int $userId): string
    {
        if (!$this->canRecord($userId)) {
            return $this->err('Only the Treasury Department can delete fund receipts.', 403);
        }
        $row = App\ExecuteRow("SELECT fund_tracking_id FROM {$this->table} WHERE receipt_id = {$receiptId} AND deleted_at IS NULL", 'DB');
        if (!$row) {
            return $this->err('That receipt was not found.', 404);
        }
        try {
            App\Execute(
                "UPDATE {$this->table} SET deleted_at = CURRENT_TIMESTAMP, updated_by = {$this->userSql($userId)}, updated_at = CURRENT_TIMESTAMP WHERE receipt_id = {$receiptId}",
                'DB'
            );
        } catch (\Throwable $e) {
            return $this->err($this->dbFailure($e, 'Failed to delete the receipt.'), 500);
        }
        $fund = $this->fetchFund((int) $row['fund_tracking_id']);

        return $this->ok($fund ? $this->fundStanding((int) $row['fund_tracking_id'], $fund['amount']) : []);
    }

    /** A user id for created_by / updated_by: the built-in administrator (no uac.users row) is stored as NULL. */
    private function userSql(int $userId): string
    {
        return $userId > 0 ? (string) $userId : 'NULL';
    }

    /** What a fund stands at after a change: received so far, the balance and PARTIAL / FULL (NONE when nothing is left on it). */
    private function fundStanding(int $fundId, float $fundAmount): array
    {
        $row = App\ExecuteRow("SELECT COALESCE(SUM(amount_received), 0) AS total, COUNT(*) AS cnt FROM {$this->table} WHERE fund_tracking_id = {$fundId} AND deleted_at IS NULL", 'DB');
        $received = round((float) ($row['total'] ?? 0), 2);
        $status = (int) ($row['cnt'] ?? 0) === 0 ? 'NONE' : self::statusOf($received, $fundAmount);

        return [
            'received_total' => $received,
            'fund_amount' => $fundAmount,
            'balance' => round($fundAmount - $received, 2),
            'status' => $status,
            'status_label' => $status === 'NONE' ? 'No receipt yet' : self::statusLabel($status),
        ];
    }
}
