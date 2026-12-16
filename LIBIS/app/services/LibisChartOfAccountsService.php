<?php
// LIBIS/app/services/LibisChartOfAccountsService.php
namespace PHPMaker2024\FIMS\Libis;

use PDO;
use Throwable;

/**
 * ===========================================================================
 * LIBIS Chart-of-Accounts service  (API 1 — GET /LIBIS/api/v1/chart-of-accounts)
 * ===========================================================================
 *
 * Serves the chart-of-accounts feed LIBIS's BCS Operator picks an account title from when creating an Order of Payment
 * or a Collection. READ-ONLY: FIMS never writes LIBIS data through this class.
 *
 * WHICH ROWS: one row per ACCT_TYPE of the LIBIS ACCT_TYPE reference file ("ACCOUNT TYPE.pdf": 187 ACCT_TYPEs over 57 general
 * ledger accounts), kept as the file has it in fims.libis_account_types (table 70, seed 53). Several ACCT_TYPEs can post to the
 * same account — 510 "LR-LGU(NHA)" and 511 "LR-LGU(CISFA)" are two rows on 1-03-01-040 — so they are NOT merged. A row is listed
 * when its account is in fims.chart_of_accounts; nothing else is listed: no other general ledger account, no sub-ledger row
 * (the file has none). A file account that FIMS does not have in its chart of accounts cannot be listed.
 *
 * Every row carries ONLY the columns of LIBIS's own account table:
 *
 *   acct_type   the LIBIS ACCT_TYPE (fims.libis_account_types.acct_type), e.g. "510"
 *   ngas_code   fims.chart_of_accounts.account_code of the account it posts to, as it is (4-part)
 *   edesc       EDESC of the file for this ACCT_TYPE
 *   ldesc       LDESC of the file for this ACCT_TYPE
 *   tag         fims.chart_of_accounts.parent_account_id, as it is — the account_id of the parent account
 *
 * `selectable=true` (the default) keeps the rows whose account can be posted to: active and posting-allowed.
 * `selectable=false` also returns the rows whose account is inactive or not posting-allowed.
 *
 * SRS: FR-BCS-001, FR-BCS-002.
 * ===========================================================================
 */
final class LibisChartOfAccountsService
{
    /** The feed: the file's ACCT_TYPEs whose account is in the FIMS chart of accounts. */
    private const FEED = <<<'SQL'
SELECT t.acct_type                                        AS acct_type,
       c.account_code                                     AS ngas_code,
       t.edesc                                            AS edesc,
       t.ldesc                                            AS ldesc,
       c.parent_account_id                                AS tag,
       (c.status = 'Active' AND c.posting_allowed)        AS selectable
  FROM fims.libis_account_types t
  JOIN fims.chart_of_accounts c ON c.account_code = t.account_code
SQL;

    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @param array $filters
     *   - selectable (bool, default true) — only the accounts that can be posted to
     *   - search     (string)             — case-insensitive text in acct_type, ngas_code, edesc or ldesc
     *   - page       (int, default 1)
     *   - per_page   (int, default 100, 1..500)
     * @return array envelope { status, success, data: { total, page, per_page, chart_of_accounts[] }, message? }
     */
    public function getChartOfAccounts(array $filters = []): array
    {
        $selectable = $this->parseBool($filters['selectable'] ?? true);
        if ($selectable === null) {
            return $this->respond(400, false, null, 'Invalid selectable value.');
        }

        $search  = trim((string) ($filters['search'] ?? ''));
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 100), 500));
        $offset  = ($page - 1) * $perPage;

        $where  = [];
        $params = [];
        if ($selectable) {
            $where[] = 'selectable = TRUE';
        }
        if ($search !== '') {
            $where[] = '(acct_type ILIKE :q OR ngas_code ILIKE :q OR edesc ILIKE :q OR ldesc ILIKE :q)';
            $params[':q'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $feed     = '(' . self::FEED . ') f';

        try {
            $count = $this->pdo->prepare("SELECT COUNT(*) FROM {$feed}{$whereSql}");
            $count->execute($params);
            $total = (int) $count->fetchColumn();
            if ($total === 0) {
                return $this->respond(404, false, null, 'No accounts found.');
            }

            $stmt = $this->pdo->prepare(
                "SELECT acct_type, ngas_code, edesc, ldesc, tag FROM {$feed}{$whereSql} ORDER BY acct_type LIMIT :limit OFFSET :offset"
            );
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v, PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('[libis-coa] query failed: ' . $e->getMessage());

            return $this->respond(503, false, null, 'FIMS service is currently unavailable. Please try again later.');
        }

        $accounts = [];
        foreach ($rows as $r) {
            $accounts[] = [
                'acct_type' => $r['acct_type'],
                'ngas_code' => $r['ngas_code'],
                'edesc'     => $r['edesc'],
                'ldesc'     => $r['ldesc'],
                'tag'       => $r['tag'],
            ];
        }

        return $this->respond(200, true, [
            'total'             => $total,
            'page'              => $page,
            'per_page'          => $perPage,
            'chart_of_accounts' => $accounts,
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
