<?php
namespace PHPMaker2024\FIMS\Service;

use function PHPMaker2024\FIMS\ExecuteRowAssociative;
use function PHPMaker2024\FIMS\ExecuteRowsAssociative;
use function PHPMaker2024\FIMS\ExecuteStatement;
use function PHPMaker2024\FIMS\ExecuteScalar;

class InterestsService
{
    private const DB = 'DB';

    private function qs(mixed $v): string { return "'" . str_replace("'", "''", (string)$v) . "'"; }
    private function qi(mixed $v): string  { return (string)(int)$v; }
    private function qf(mixed $v): string  { return (string)(float)$v; }

    public function __construct()
    {
        try {
            ExecuteStatement("
                CREATE TABLE IF NOT EXISTS fims.interest_income (
                    interest_id      SERIAL PRIMARY KEY,
                    investment_id    INT,
                    bank_account_id  INT,
                    fund_source_id   INT,
                    accrual_date     DATE            NOT NULL DEFAULT CURRENT_DATE,
                    interest_amount  NUMERIC(15,2)   NOT NULL DEFAULT 0,
                    tax_withheld     NUMERIC(15,2)   NOT NULL DEFAULT 0,
                    net_interest     NUMERIC(15,2)   NOT NULL DEFAULT 0,
                    interest_type    VARCHAR(30)     NOT NULL DEFAULT 'INVESTMENT',
                    period_start     DATE,
                    period_end       DATE,
                    fiscal_year      VARCHAR(4),
                    status           VARCHAR(20)     NOT NULL DEFAULT 'ACCRUED',
                    remarks          TEXT,
                    created_at       TIMESTAMPTZ     NOT NULL DEFAULT NOW(),
                    created_by       INT
                )
            ", self::DB);
        } catch (\Throwable $e) {}
    }

    public function getKpis(array $params): array
    {
        try {
            $fy = !empty($params['fiscal_year']) ? 'AND fiscal_year = ' . $this->qs($params['fiscal_year']) : '';
            $sql = "
                SELECT
                    COUNT(*)                                                          AS total_entries,
                    COALESCE(SUM(interest_amount), 0)                                 AS gross_interest,
                    COALESCE(SUM(tax_withheld), 0)                                    AS total_tax_withheld,
                    COALESCE(SUM(net_interest), 0)                                    AS net_interest_earned,
                    COUNT(*) FILTER (WHERE status = 'ACCRUED')                        AS accrued_count,
                    COUNT(*) FILTER (WHERE status = 'COLLECTED')                      AS collected_count,
                    COALESCE(SUM(net_interest) FILTER (WHERE status = 'COLLECTED'), 0) AS total_collected
                FROM fims.interest_income
                WHERE 1=1 $fy
            ";
            $row = ExecuteRowAssociative($sql, self::DB);
            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getInterestLedger(array $params): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['fiscal_year']))    $where[] = 'ii.fiscal_year = ' . $this->qs($params['fiscal_year']);
            if (!empty($params['status']))         $where[] = 'ii.status = ' . $this->qs($params['status']);
            if (!empty($params['interest_type']))  $where[] = 'ii.interest_type = ' . $this->qs($params['interest_type']);
            if (!empty($params['bank_account_id'])) $where[] = 'ii.bank_account_id = ' . $this->qi($params['bank_account_id']);
            if (!empty($params['date_from']))      $where[] = 'ii.accrual_date >= ' . $this->qs($params['date_from']);
            if (!empty($params['date_to']))        $where[] = 'ii.accrual_date <= ' . $this->qs($params['date_to']);
            if (!empty($params['search'])) {
                $s = $this->qs('%' . $params['search'] . '%');
                $where[] = "(ba.account_name ILIKE $s OR ii.remarks ILIKE $s)";
            }
            $whereStr = implode(' AND ', $where);

            $fromJoin = "
                FROM fims.interest_income ii
                LEFT JOIN fims.investments inv ON inv.investment_id  = ii.investment_id
                LEFT JOIN fims.bank_accounts ba  ON ba.bank_account_id = ii.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = ii.fund_source_id
            ";
            $selectCols = "
                SELECT ii.*,
                       inv.reference_no       AS investment_reference,
                       inv.investment_type,
                       ba.account_name,
                       ba.account_number,
                       fs.source_name         AS fund_source_name
            ";

            $isDataTables = isset($params['draw']);

            if (!$isDataTables) {
                $page   = max(1, (int)($params['page'] ?? 1));
                $limit  = max(1, min(200, (int)($params['limit'] ?? 50)));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) {$fromJoin} WHERE {$whereStr}", self::DB) ?? 0);

                $rows = ExecuteRowsAssociative("
                    {$selectCols}
                    {$fromJoin}
                    WHERE {$whereStr}
                    ORDER BY ii.accrual_date DESC, ii.interest_id DESC
                    LIMIT {$limit} OFFSET {$offset}
                ", self::DB);
                return ['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($params['search']['value'])) {
                $s = $this->qs('%' . $params['search']['value'] . '%');
                $searchWhere = "AND (ba.account_name ILIKE {$s} OR ii.remarks ILIKE {$s})";
            }

            $orderCols = [
                0 => 'ii.accrual_date',
                1 => 'ii.interest_type',
                2 => 'inv.reference_no',
                3 => 'ba.account_name',
                4 => 'fs.source_name',
                5 => 'ii.interest_amount',
                6 => 'ii.tax_withheld',
                7 => 'ii.net_interest',
                9 => 'ii.status',
            ];
            $orderBy = 'ii.accrual_date DESC, ii.interest_id DESC';
            if (isset($params['order'][0]['column'])) {
                $colIdx = (int)$params['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($params['order'][0]['dir']) && strtolower($params['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }

            $length = isset($params['length']) ? (int)$params['length'] : 50;
            $start  = isset($params['start'])  ? (int)$params['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) {$fromJoin} WHERE {$whereStr}", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) {$fromJoin} WHERE {$whereStr} {$searchWhere}", self::DB);
            $rows = ExecuteRowsAssociative("
                {$selectCols}
                {$fromJoin}
                WHERE {$whereStr} {$searchWhere}
                ORDER BY {$orderBy}
                {$limitClause}
            ", self::DB);

            return [
                'success'         => true,
                'draw'            => (int)$params['draw'],
                'recordsTotal'    => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data'            => $rows,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getInterestById(int $id): array
    {
        try {
            $sql = "
                SELECT ii.*,
                       inv.reference_no AS investment_reference,
                       ba.account_name, ba.account_number,
                       fs.source_name AS fund_source_name
                FROM fims.interest_income ii
                LEFT JOIN fims.investments inv ON inv.investment_id  = ii.investment_id
                LEFT JOIN fims.bank_accounts ba  ON ba.bank_account_id = ii.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = ii.fund_source_id
                WHERE ii.interest_id = " . $this->qi($id);
            $row = ExecuteRowAssociative($sql, self::DB);
            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function saveInterest(array $data): array
    {
        try {
            $invId   = !empty($data['investment_id'])   ? $this->qi($data['investment_id'])   : 'NULL';
            $baId    = !empty($data['bank_account_id']) ? $this->qi($data['bank_account_id']) : 'NULL';
            $fsId    = !empty($data['fund_source_id'])  ? $this->qi($data['fund_source_id'])  : 'NULL';
            $date    = $this->qs($data['accrual_date']   ?? date('Y-m-d'));
            $gross   = $this->qf($data['interest_amount'] ?? 0);
            $tax     = $this->qf($data['tax_withheld']    ?? 0);
            $net     = $this->qf($data['net_interest']    ?? 0);
            $type    = $this->qs($data['interest_type']   ?? 'INVESTMENT');
            $pStart  = !empty($data['period_start']) ? $this->qs($data['period_start']) : 'NULL';
            $pEnd    = !empty($data['period_end'])   ? $this->qs($data['period_end'])   : 'NULL';
            $fy      = $this->qs($data['fiscal_year'] ?? date('Y'));
            $status  = $this->qs($data['status']  ?? 'ACCRUED');
            $remarks = $this->qs($data['remarks'] ?? '');
            $sql = "
                INSERT INTO fims.interest_income
                    (investment_id, bank_account_id, fund_source_id, accrual_date, interest_amount,
                     tax_withheld, net_interest, interest_type, period_start, period_end, fiscal_year, status, remarks)
                VALUES ($invId, $baId, $fsId, $date, $gross, $tax, $net, $type, $pStart, $pEnd, $fy, $status, $remarks)
                RETURNING interest_id
            ";
            $row = ExecuteRowAssociative($sql, self::DB);
            return ['success' => true, 'interest_id' => $row['interest_id']];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function updateInterest(int $id, array $data): array
    {
        try {
            $invId   = !empty($data['investment_id'])   ? $this->qi($data['investment_id'])   : 'NULL';
            $baId    = !empty($data['bank_account_id']) ? $this->qi($data['bank_account_id']) : 'NULL';
            $fsId    = !empty($data['fund_source_id'])  ? $this->qi($data['fund_source_id'])  : 'NULL';
            $date    = $this->qs($data['accrual_date']   ?? date('Y-m-d'));
            $gross   = $this->qf($data['interest_amount'] ?? 0);
            $tax     = $this->qf($data['tax_withheld']    ?? 0);
            $net     = $this->qf($data['net_interest']    ?? 0);
            $type    = $this->qs($data['interest_type']   ?? 'INVESTMENT');
            $pStart  = !empty($data['period_start']) ? $this->qs($data['period_start']) : 'NULL';
            $pEnd    = !empty($data['period_end'])   ? $this->qs($data['period_end'])   : 'NULL';
            $status  = $this->qs($data['status']  ?? 'ACCRUED');
            $remarks = $this->qs($data['remarks'] ?? '');
            $sql = "
                UPDATE fims.interest_income SET
                    investment_id   = $invId,
                    bank_account_id = $baId,
                    fund_source_id  = $fsId,
                    accrual_date    = $date,
                    interest_amount = $gross,
                    tax_withheld    = $tax,
                    net_interest    = $net,
                    interest_type   = $type,
                    period_start    = $pStart,
                    period_end      = $pEnd,
                    status          = $status,
                    remarks         = $remarks
                WHERE interest_id = " . $this->qi($id);
            ExecuteStatement($sql, self::DB);
            return ['success' => true];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getSummaryByFundSource(array $params): array
    {
        try {
            $fy = !empty($params['fiscal_year']) ? 'AND ii.fiscal_year = ' . $this->qs($params['fiscal_year']) : '';
            $sql = "
                SELECT fs.source_name,
                       fs.source_code,
                       COUNT(ii.interest_id)        AS entry_count,
                       COALESCE(SUM(ii.interest_amount), 0) AS gross_interest,
                       COALESCE(SUM(ii.tax_withheld), 0)    AS tax_withheld,
                       COALESCE(SUM(ii.net_interest), 0)    AS net_interest
                FROM fims.interest_income ii
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs ON fs.fund_source_id = ii.fund_source_id
                WHERE 1=1 $fy
                GROUP BY fs.fund_source_id, fs.source_name, fs.source_code
                ORDER BY net_interest DESC
            ";
            $rows = ExecuteRowsAssociative($sql, self::DB);
            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getInvestments(): array
    {
        try {
            $sql = "SELECT investment_id, COALESCE(reference_no, '#' || investment_id::text) AS reference_no, investment_type, principal_amount FROM fims.investments WHERE status = 'ACTIVE' ORDER BY investment_id DESC";
            return ['success' => true, 'data' => ExecuteRowsAssociative($sql, self::DB)];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getBankAccounts(): array
    {
        try {
            $sql = "SELECT bank_account_id, account_name, account_number FROM fims.bank_accounts ORDER BY account_name";
            return ['success' => true, 'data' => ExecuteRowsAssociative($sql, self::DB)];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getFundSources(): array
    {
        try {
            $sql = "SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL ORDER BY name";
            return ['success' => true, 'data' => ExecuteRowsAssociative($sql, self::DB)];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getFiscalYears(): array
    {
        try {
            $sql = "SELECT DISTINCT fiscal_year FROM fims.interest_income WHERE fiscal_year IS NOT NULL ORDER BY fiscal_year DESC";
            $rows = ExecuteRowsAssociative($sql, self::DB);
            if (empty($rows)) $rows = [['fiscal_year' => date('Y')]];
            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
