<?php
// LIBIS/app/services/LibisBankAccountsService.php
namespace PHPMaker2024\FIMS\Libis;

use PDO;
use Throwable;

/**
 * ===========================================================================
 * LIBIS Bank Accounts service  (API 6 — GET /LIBIS/api/v1/bank-accounts)
 * ===========================================================================
 *
 * The bank listing LIBIS's BCS Collection and Treasury screens use: the NHA depository / disbursement accounts a
 * collection can be deposited to. FIMS is the system of record (Bank Account Management, BankManagementService);
 * this is a READ-ONLY feed — LIBIS never writes bank data back through it.
 *
 * Data source: fims.bank_accounts, with fims.responsibility_code for the Region/Office labels.
 *
 * There is no separate "banks" master: the bank name sits on each account row as free text. So that LIBIS can still
 * drive a "pick a bank → pick an account" selector, the answer also carries `banks[]`: the DISTINCT bank names of the
 * WHOLE filtered set (not just this page) with an account count each.
 *
 * Fields that changed from the earlier module (it had a fund_sources lookup and keyed regions to departments):
 *   fund_source                 plain text now (there is no fund-source table), replaces fund_source_id / _code / _name; filter `fund_source`
 *   region_id / _code / _name   the account's Region/Office = its Responsibility Center (fims.bank_accounts.rc_id →
 *                               responsibility_code.rc_id / rc_code / rc_name); region_id is a string now ('012'). Left join:
 *                               an account without a valid rc_id keeps its row with the three set to null.
 *   status                      ACTIVE | DORMANT | CLOSED (the earlier ACTIVE | INACTIVE | CLOSED had no DORMANT)
 *
 * SRS: FR-BCS-001, FR-BCS-002 (collection classification + deposit).
 * ===========================================================================
 */
final class LibisBankAccountsService
{
    /** Values of the `status` filter. ALL switches the filter off. */
    private const VALID_STATUSES = ['ACTIVE', 'DORMANT', 'CLOSED', 'ALL'];

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array $filters (all optional)
     *   - status (default ACTIVE) — ACTIVE | DORMANT | CLOSED | ALL
     *   - bank_name          exact, case-insensitive
     *   - account_type       e.g. CURRENT, SAVINGS, NON_DRAWING_SAVINGS, TIME_DEPOSIT, TRUST
     *   - fund_source        exact, case-insensitive
     *   - region_id          the Responsibility Center id (rc_id)
     *   - is_main_depository true / false
     *   - search             text in bank, branch, account name, account number or classification
     *   - page (default 1), per_page (default 50, 1..500)
     * @return array envelope { status, success, data: { total, page, per_page, banks[], bank_accounts[] }, message? }
     */
    public function getBankAccounts(array $filters = []): array
    {
        $status       = strtoupper(trim((string) ($filters['status'] ?? 'ACTIVE')));
        $bankName     = trim((string) ($filters['bank_name'] ?? ''));
        $accountType  = trim((string) ($filters['account_type'] ?? ''));
        $fundSource   = trim((string) ($filters['fund_source'] ?? ''));
        $regionId     = trim((string) ($filters['region_id'] ?? ''));
        $search       = trim((string) ($filters['search'] ?? ''));
        $page         = max(1, (int) ($filters['page'] ?? 1));
        $perPage      = max(1, min((int) ($filters['per_page'] ?? 50), 500));
        $offset       = ($page - 1) * $perPage;

        if ($status === '') {
            $status = 'ACTIVE';
        }
        if (!in_array($status, self::VALID_STATUSES, true)) {
            return $this->respond(400, false, null, 'Invalid status value. Allowed values: ACTIVE, DORMANT, CLOSED, ALL.');
        }

        $isMainDepository = null;
        if (isset($filters['is_main_depository']) && $filters['is_main_depository'] !== '') {
            $isMainDepository = $this->parseBool($filters['is_main_depository']);
            if ($isMainDepository === null) {
                return $this->respond(400, false, null, 'Invalid is_main_depository value. Use true or false.');
            }
        }

        // The WHERE is built once: the page query and the bank roll-up reuse it, so both describe the same set.
        $where  = ['1 = 1'];
        $params = [];
        if ($status !== 'ALL') {
            $where[] = "UPPER(COALESCE(ba.status, '')) = :status";
            $params[':status'] = $status;
        }
        if ($bankName !== '') {
            $where[] = 'LOWER(ba.bank_name) = LOWER(:bank_name)';
            $params[':bank_name'] = $bankName;
        }
        if ($accountType !== '') {
            $where[] = "UPPER(COALESCE(ba.account_type, '')) = :account_type";
            $params[':account_type'] = strtoupper($accountType);
        }
        if ($fundSource !== '') {
            $where[] = 'LOWER(ba.fund_source) = LOWER(:fund_source)';
            $params[':fund_source'] = $fundSource;
        }
        if ($regionId !== '') {
            $where[] = 'ba.rc_id = :region_id';
            $params[':region_id'] = $regionId;
        }
        if ($isMainDepository !== null) {
            $where[] = 'COALESCE(ba.is_main_depository, FALSE) = :is_main_depository::boolean';
            $params[':is_main_depository'] = $isMainDepository ? 'true' : 'false';
        }
        if ($search !== '') {
            $where[] = '(ba.bank_name ILIKE :search OR ba.bank_branch ILIKE :search OR ba.account_name ILIKE :search
                         OR ba.account_number ILIKE :search OR ba.account_classification ILIKE :search)';
            $params[':search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $whereSql = implode(' AND ', $where);
        $from     = 'FROM fims.bank_accounts ba LEFT JOIN fims.responsibility_code rc ON rc.rc_id = ba.rc_id';

        try {
            $count = $this->pdo->prepare("SELECT COUNT(*) {$from} WHERE {$whereSql}");
            $count->execute($params);
            $total = (int) $count->fetchColumn();
            if ($total === 0) {
                return $this->respond(404, false, null, 'No bank account records found.');
            }

            // DISTINCT bank-institution roll-up over the whole filtered set.
            $banksStmt = $this->pdo->prepare(
                "SELECT ba.bank_name, COUNT(*) AS account_count {$from}
                  WHERE {$whereSql} AND COALESCE(TRIM(ba.bank_name), '') <> ''
                  GROUP BY ba.bank_name ORDER BY ba.bank_name"
            );
            $banksStmt->execute($params);
            $banks = [];
            foreach ($banksStmt->fetchAll() as $b) {
                $banks[] = ['bank_name' => $b['bank_name'], 'account_count' => (int) $b['account_count']];
            }

            $rowsStmt = $this->pdo->prepare(
                "SELECT ba.bank_account_id, ba.account_number, ba.account_name, ba.bank_name, ba.bank_branch,
                        ba.account_type, ba.account_classification, ba.fund_source,
                        ba.rc_id AS region_id, rc.rc_code AS region_code, rc.rc_name AS region_name,
                        COALESCE(ba.is_main_depository, FALSE) AS is_main_depository, ba.status
                   {$from} WHERE {$whereSql}
                  ORDER BY COALESCE(ba.is_main_depository, FALSE) DESC, ba.bank_name, ba.account_name, ba.bank_account_id
                  LIMIT :limit OFFSET :offset"
            );
            foreach ($params as $k => $v) {
                $rowsStmt->bindValue($k, $v, PDO::PARAM_STR);
            }
            $rowsStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $rowsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $rowsStmt->execute();
            $rows = $rowsStmt->fetchAll();
        } catch (Throwable $e) {
            error_log('[libis-banks] query failed: ' . $e->getMessage());

            return $this->respond(503, false, null, 'FIMS service is currently unavailable. Please try again later.');
        }

        $accounts = [];
        foreach ($rows as $r) {
            $accounts[] = [
                'bank_account_id'        => (int) $r['bank_account_id'],
                'account_number'         => $r['account_number'],
                'account_name'           => $r['account_name'],
                'bank_name'              => $r['bank_name'],
                'bank_branch'            => $r['bank_branch'],
                'account_type'           => $r['account_type'],
                'account_classification' => $r['account_classification'],
                'fund_source'            => $r['fund_source'],
                'region_id'              => $r['region_id'],
                'region_code'            => $r['region_code'],
                'region_name'            => $r['region_name'],
                'is_main_depository'     => filter_var($r['is_main_depository'], FILTER_VALIDATE_BOOLEAN),
                'status'                 => $r['status'],
            ];
        }

        return $this->respond(200, true, [
            'total'         => $total,
            'page'          => $page,
            'per_page'      => $perPage,
            'banks'         => $banks,
            'bank_accounts' => $accounts,
        ]);
    }

    private function parseBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $v = strtolower(trim((string) $value));
        if ($v === 'true' || $v === '1') {
            return true;
        }
        if ($v === 'false' || $v === '0') {
            return false;
        }

        return null;
    }

    private function respond(int $status, bool $success, mixed $data, ?string $message = null): array
    {
        $payload = ['status' => $status, 'success' => $success, 'data' => $data];
        if ($message !== null) {
            $payload['message'] = $message;
        }

        return $payload;
    }
}
