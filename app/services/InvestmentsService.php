<?php
namespace PHPMaker2024\FIMS\Service;

use function PHPMaker2024\FIMS\ExecuteRowAssociative;
use function PHPMaker2024\FIMS\ExecuteRowsAssociative;
use function PHPMaker2024\FIMS\ExecuteStatement;
use function PHPMaker2024\FIMS\ExecuteScalar;

class InvestmentsService
{
    private const DB = 'DB';

    private function qs(mixed $v): string { return "'" . str_replace("'", "''", (string)$v) . "'"; }
    private function qi(mixed $v): string  { return (string)(int)$v; }
    private function qf(mixed $v): string  { return (string)(float)$v; }
    private function qd(mixed $v): string  { return "'" . preg_replace('/[^0-9\-]/', '', (string)$v) . "'"; }
    private function err(\Throwable $e): array { return ['success' => false, 'message' => $e->getMessage()]; }
    private function wp(array $p): string  { return count($p) ? 'WHERE ' . implode(' AND ', $p) : ''; }

    /**
     * _applyPlacementCashOutflow — record a confirmed investment placement's
     * principal as a disbursement in fims.cash_position, since placing
     * the investment pulls that cash out of the bank account exactly the
     * same way a check disbursement does. Without this, the cash position
     * screens keep showing money that has actually already left the bank.
     *
     * fims.cash_position has a plain UNIQUE constraint on
     * (position_date, bank_account_id) — one row per account per day,
     * fund_source_id is NOT part of that uniqueness despite the table also
     * carrying two (misleading) fund_source-aware partial indexes. So this
     * upserts keyed on (bank_account_id, position_date) only, via an atomic
     * INSERT ... ON CONFLICT — not a SELECT-then-branch, which would race
     * against a concurrent placement/disbursement hitting the same account
     * on the same day. A brand-new row's opening_balance chains from the
     * most recent prior day's closing balance, same pattern the forecast
     * KPIs already use (see getForecastKpis()); on conflict, the DB's own
     * current totals are used instead of the stale value computed here.
     */
    private function _applyPlacementCashOutflow(int $bankAccountId, ?int $fundSourceId, float $amount, string $positionDate): void
    {
        if ($bankAccountId <= 0 || $amount <= 0) {
            return;
        }

        $baId  = $this->qi($bankAccountId);
        $fsVal = $fundSourceId ? $this->qi($fundSourceId) : 'NULL';
        $dt    = $this->qd($positionDate ?: date('Y-m-d'));
        $amtQ  = $this->qf($amount);

        $prior = ExecuteRowAssociative("
            SELECT closing_balance FROM fims.cash_position
            WHERE bank_account_id = {$baId}
              AND position_date < {$dt}::date
            ORDER BY position_date DESC LIMIT 1
        ", self::DB);
        $opening = (float)($prior['closing_balance'] ?? 0);
        $closing = $opening - $amount;

        ExecuteStatement("
            INSERT INTO fims.cash_position
                (bank_account_id, position_date, opening_balance,
                 total_receipts, total_disbursements, closing_balance)
            VALUES ({$baId}, {$dt}::date, " . $this->qf($opening) . ", 0, {$amtQ}, " . $this->qf($closing) . ")
            ON CONFLICT (bank_account_id, position_date) DO UPDATE SET
                total_disbursements = fims.cash_position.total_disbursements + {$amtQ},
                closing_balance     = fims.cash_position.opening_balance
                                       + fims.cash_position.total_receipts
                                       - (fims.cash_position.total_disbursements + {$amtQ})
        ", self::DB);
    }

    /**
     * Returns an ['success'=>false,'message'=>...] error array if the bank
     * account doesn't have enough available cash to cover a placement of
     * $required, or null if it's fine to proceed. Unlike the similarly-named
     * soft check in CheckPreparationService::saveCheck(), a bank account with
     * NO fims.cash_position row at all is treated as having ₱0 available
     * — not skipped — since "no recorded balance" is exactly the case this
     * check exists to catch, not a reason to wave the placement through.
     */
    private function _checkCashSufficiency(int $bankAccountId, float $required): ?array
    {
        if ($bankAccountId <= 0 || $required <= 0) {
            return null;
        }
        $cashRow = ExecuteRowAssociative("
            SELECT COALESCE(available_balance, 0) AS available_balance
            FROM   fims.cash_position
            WHERE  bank_account_id = " . $this->qi($bankAccountId) . "
            ORDER  BY position_date DESC LIMIT 1
        ", self::DB);

        $available = $cashRow ? (float)($cashRow['available_balance'] ?? 0) : 0.0;
        if ($available < $required) {
            return ['success' => false, 'message' => sprintf(
                'Insufficient cash: Available ₱%s, Required ₱%s',
                number_format($available, 2), number_format($required, 2)
            )];
        }
        return null;
    }

    /**
     * _applyInterestCashInflow — record a validated interest/credit-memo
     * transaction as a receipt in fims.cash_position, mirroring
     * _applyPlacementCashOutflow() above but on the receipts side: interest
     * actually being credited to the bank account is a cash INFLOW, not an
     * outflow. Same atomic ON CONFLICT upsert, same (bank_account_id,
     * position_date) uniqueness caveat (see that method's docblock).
     */
    private function _applyInterestCashInflow(int $bankAccountId, ?int $fundSourceId, float $amount, string $positionDate): void
    {
        if ($bankAccountId <= 0 || $amount <= 0) {
            return;
        }

        $baId  = $this->qi($bankAccountId);
        $fsVal = $fundSourceId ? $this->qi($fundSourceId) : 'NULL';
        $dt    = $this->qd($positionDate ?: date('Y-m-d'));
        $amtQ  = $this->qf($amount);

        $prior = ExecuteRowAssociative("
            SELECT closing_balance FROM fims.cash_position
            WHERE bank_account_id = {$baId}
              AND position_date < {$dt}::date
            ORDER BY position_date DESC LIMIT 1
        ", self::DB);
        $opening = (float)($prior['closing_balance'] ?? 0);
        $closing = $opening + $amount;

        ExecuteStatement("
            INSERT INTO fims.cash_position
                (bank_account_id, position_date, opening_balance,
                 total_receipts, total_disbursements, closing_balance)
            VALUES ({$baId}, {$dt}::date, " . $this->qf($opening) . ", {$amtQ}, 0, " . $this->qf($closing) . ")
            ON CONFLICT (bank_account_id, position_date) DO UPDATE SET
                total_receipts  = fims.cash_position.total_receipts + {$amtQ},
                closing_balance = fims.cash_position.opening_balance
                                   + (fims.cash_position.total_receipts + {$amtQ})
                                   - fims.cash_position.total_disbursements
        ", self::DB);
    }

    public function __construct()
    {
        $alters = [
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS reference_no VARCHAR(50)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS duration_days INT",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS remarks TEXT",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS fiscal_year VARCHAR(4)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS updated_at TIMESTAMPTZ DEFAULT NOW()",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS created_at TIMESTAMPTZ DEFAULT NOW()",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS placement_status VARCHAR(30) DEFAULT 'CONFIRMED'",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS fund_classification VARCHAR(30) DEFAULT 'CORPORATE_RECEIPTS'",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS accumulated_interest NUMERIC(15,2) DEFAULT 0",
            "ALTER TABLE fims.investments ALTER COLUMN interest_rate TYPE NUMERIC(10,4)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS maturity_action VARCHAR(20)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS maturity_approved BOOLEAN DEFAULT FALSE",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS maturity_decision_remarks TEXT",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS bank_name VARCHAR(100)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS account_no_investment VARCHAR(50)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS investment_term VARCHAR(50)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS proposed_name VARCHAR(200)",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS placement_request_date DATE",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS placement_confirmed_date DATE",
            "ALTER TABLE fims.investments ADD COLUMN IF NOT EXISTS gdrive_link TEXT",
            // Early-stage placement requests (FOR_REVIEW/FOR_APPROVAL) can be
            // saved before Placement Date / Investment Term are decided, so
            // the auto-computed Maturity Date is still blank at that point —
            // the original schema had both columns NOT NULL, which would
            // reject that insert/update.
            "ALTER TABLE fims.investments ALTER COLUMN investment_date DROP NOT NULL",
            "ALTER TABLE fims.investments ALTER COLUMN maturity_date DROP NOT NULL",
            "CREATE TABLE IF NOT EXISTS fims.investment_interest_log (
                log_id SERIAL PRIMARY KEY,
                investment_id INT,
                transaction_date DATE NOT NULL,
                transaction_type VARCHAR(20) NOT NULL,
                amount NUMERIC(15,2) NOT NULL DEFAULT 0,
                validation_status VARCHAR(20) DEFAULT 'PENDING',
                reference_no VARCHAR(100),
                remarks TEXT,
                created_at TIMESTAMPTZ DEFAULT NOW()
            )",
            "CREATE TABLE IF NOT EXISTS fims.investment_reports_log (
                report_id SERIAL PRIMARY KEY,
                report_name VARCHAR(200),
                report_type VARCHAR(50),
                reporting_period VARCHAR(50),
                date_from DATE,
                date_to DATE,
                bank_filter VARCHAR(100),
                fund_classification_filter VARCHAR(100),
                report_format VARCHAR(20) DEFAULT 'PDF',
                generated_by_name VARCHAR(200),
                generation_status VARCHAR(20) DEFAULT 'GENERATED',
                created_at TIMESTAMPTZ DEFAULT NOW()
            )",
            // getInterestLog()'s SOA-match lookup reads fims.soa_transactions
            // (owned/created by CashPosUpServices, not this service) — guard it
            // here too so this page doesn't 500 with "column does not exist" on
            // an environment where the Cash Position Upload page has never been
            // visited yet and the table/columns were never created.
            "CREATE TABLE IF NOT EXISTS fims.soa_transactions (
                soa_transaction_id  BIGSERIAL PRIMARY KEY,
                bank_account_id     INTEGER NOT NULL,
                transaction_date    DATE NOT NULL,
                description         TEXT,
                debit_amount        NUMERIC(18,2) DEFAULT 0,
                credit_amount       NUMERIC(18,2) DEFAULT 0,
                balance             NUMERIC(18,2),
                uploaded_at         TIMESTAMP DEFAULT NOW(),
                uploaded_by         INTEGER,
                upload_type         VARCHAR(10) DEFAULT 'MONTHLY'
            )",
            "ALTER TABLE fims.soa_transactions ADD COLUMN IF NOT EXISTS debit_amount NUMERIC(18,2) DEFAULT 0",
            "ALTER TABLE fims.soa_transactions ADD COLUMN IF NOT EXISTS credit_amount NUMERIC(18,2) DEFAULT 0",
        ];
        foreach ($alters as $sql) {
            try { ExecuteStatement($sql, self::DB); } catch (\Throwable $e) {}
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 1 — DASHBOARD
    // ═══════════════════════════════════════════════════════════════════════════

    public function getDashboardKpis(array $p = []): array
    {
        try {
            $cond = ['1=1'];
            if (!empty($p['fiscal_year']))         $cond[] = 'i.fiscal_year = ' . $this->qs($p['fiscal_year']);
            if (!empty($p['fund_classification'])) $cond[] = 'i.fund_classification = ' . $this->qs($p['fund_classification']);
            if (!empty($p['bank_account_id']))     $cond[] = 'i.bank_account_id = ' . $this->qi($p['bank_account_id']);
            $w = implode(' AND ', $cond);
            $row = ExecuteRowAssociative("
                SELECT
                    COUNT(i.investment_id)                                                    AS total_accounts,
                    COALESCE(SUM(i.principal_amount) FILTER (WHERE i.status='ACTIVE'),0)     AS total_principal,
                    COALESCE(SUM(i.accumulated_interest) FILTER (WHERE i.status='ACTIVE'),0) AS total_accumulated_interest,
                    COALESCE(SUM(i.principal_amount + COALESCE(i.accumulated_interest,0))
                              FILTER (WHERE i.status='ACTIVE'), 0)                           AS total_investment,
                    COUNT(*) FILTER (
                        WHERE i.status='ACTIVE'
                        AND i.maturity_date BETWEEN DATE_TRUNC('month',CURRENT_DATE)
                            AND DATE_TRUNC('month',CURRENT_DATE) + INTERVAL '1 month - 1 day'
                    )                                                                        AS maturing_this_month
                FROM fims.investments i
                WHERE $w",
                self::DB
            );
            return ['success' => true, 'data' => $row ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getCashFlowChart(array $p = []): array
    {
        try {
            $acct = !empty($p['bank_account_id'])     ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';
            $fy   = !empty($p['fiscal_year'])         ? 'AND fiscal_year = ' . $this->qs($p['fiscal_year']) : '';
            $fc   = !empty($p['fund_classification']) ? 'AND fund_classification = ' . $this->qs($p['fund_classification']) : '';
            $extra = "$acct $fy $fc";

            // Default window is the trailing 12 months; date_from/date_to (both
            // optional, either can be given alone) narrow that window instead.
            $dateFrom = !empty($p['date_from']) ? $this->qd($p['date_from']) . '::date' : "CURRENT_DATE - INTERVAL '12 months'";
            $dateTo   = !empty($p['date_to'])   ? $this->qd($p['date_to'])   . '::date' : 'CURRENT_DATE';

            /* Outflow = principal placed (investment_date); Inflow = principal returned at maturity */
            $rows = ExecuteRowsAssociative("
                SELECT period, SUM(inflow) AS inflow, SUM(outflow) AS outflow
                FROM (
                    -- principal placed = outflow (use created_at when placement date not set)
                    SELECT TO_CHAR(COALESCE(investment_date, created_at::date),'YYYY-MM') AS period,
                           0                                  AS inflow,
                           COALESCE(SUM(principal_amount),0)  AS outflow
                    FROM fims.investments
                    WHERE COALESCE(investment_date, created_at::date) BETWEEN $dateFrom AND $dateTo
                      $extra
                    GROUP BY period

                    UNION ALL

                    -- principal returned at maturity = inflow
                    SELECT TO_CHAR(maturity_date,'YYYY-MM')                                    AS period,
                           COALESCE(SUM(principal_amount + COALESCE(accumulated_interest,0)),0) AS inflow,
                           0                                                                    AS outflow
                    FROM fims.investments
                    WHERE status = 'MATURED'
                      AND maturity_date BETWEEN $dateFrom AND $dateTo
                      AND maturity_date IS NOT NULL
                      $extra
                    GROUP BY period
                ) t
                WHERE period IS NOT NULL
                GROUP BY period
                ORDER BY period ASC",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getFundDistributionChart(array $p = []): array
    {
        try {
            $cond = ["status = 'ACTIVE'"];
            if (!empty($p['fiscal_year']))     $cond[] = 'fiscal_year = ' . $this->qs($p['fiscal_year']);
            if (!empty($p['bank_account_id'])) $cond[] = 'bank_account_id = ' . $this->qi($p['bank_account_id']);
            $w = implode(' AND ', $cond);
            $rows = ExecuteRowsAssociative("
                SELECT
                    COALESCE(fund_classification,'CORPORATE_RECEIPTS') AS fund_classification,
                    COUNT(*)                                            AS count,
                    COALESCE(SUM(principal_amount),0)                  AS total_amount
                FROM fims.investments
                WHERE $w
                GROUP BY fund_classification
                ORDER BY total_amount DESC",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getBankDistributionChart(array $p = []): array
    {
        try {
            $cond = ["i.status = 'ACTIVE'"];
            if (!empty($p['fiscal_year']))         $cond[] = 'i.fiscal_year = ' . $this->qs($p['fiscal_year']);
            if (!empty($p['fund_classification'])) $cond[] = 'i.fund_classification = ' . $this->qs($p['fund_classification']);
            $w = implode(' AND ', $cond);
            $rows = ExecuteRowsAssociative("
                SELECT
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name, 'Unspecified') AS bank,
                    COUNT(i.investment_id)                                             AS count,
                    COALESCE(SUM(i.principal_amount),0)                               AS total_amount
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                WHERE $w
                GROUP BY COALESCE(NULLIF(i.bank_name,''), ba.account_name, 'Unspecified')
                ORDER BY total_amount DESC",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getRecentActivities(array $p = []): array
    {
        try {
            $limit = max(1, (int)($p['limit'] ?? 10));
            $rows = ExecuteRowsAssociative("
                SELECT
                    i.investment_id,
                    i.reference_no,
                    COALESCE(i.placement_request_date, CAST(i.investment_date AS DATE)) AS activity_date,
                    i.placement_status AS activity_status,
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name, '—') AS bank,
                    i.principal_amount AS amount,
                    i.fund_classification
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                ORDER BY i.created_at DESC NULLS LAST, i.investment_id DESC
                LIMIT $limit",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getScheduleOfInvestments(array $p = []): array
    {
        try {
            $cond = ['1=1'];
            if (!empty($p['bank_account_id'])) $cond[] = 'i.bank_account_id = ' . $this->qi($p['bank_account_id']);
            if (!empty($p['fund_classification'])) $cond[] = 'i.fund_classification = ' . $this->qs($p['fund_classification']);
            if (!empty($p['status'])) $cond[] = 'i.status = ' . $this->qs($p['status']);
            if (!empty($p['search']) && is_string($p['search'])) {
                $s = $this->qs('%' . $p['search'] . '%');
                $cond[] = "(i.reference_no ILIKE $s OR i.account_no_investment ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $w = implode(' AND ', $cond);

            $fromJoin = "FROM fims.investments i LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id";
            $selectCols = "
                SELECT
                    i.investment_id,
                    i.reference_no,
                    i.investment_type,
                    COALESCE(i.account_no_investment, i.reference_no) AS account_number,
                    COALESCE(i.proposed_name, ba.account_name)        AS account_name,
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name, '—') AS bank,
                    CAST(i.investment_date AS DATE)                   AS placement_date,
                    i.maturity_date,
                    i.interest_rate,
                    i.principal_amount,
                    COALESCE(i.accumulated_interest,0)                AS accumulated_interest,
                    i.status,
                    i.placement_status,
                    i.fund_classification,
                    COALESCE(i.duration_days,
                        CASE WHEN i.maturity_date IS NOT NULL AND i.investment_date IS NOT NULL
                             THEN (i.maturity_date::date - i.investment_date::date)
                             ELSE NULL END
                    )                                                 AS duration_days,
                    i.principal_amount + COALESCE(i.accumulated_interest,0) AS balance
            ";
            $orderByDefault = 'i.investment_date DESC NULLS LAST, i.investment_id DESC';

            $isDataTables = isset($p['draw']);

            if (!$isDataTables) {
                $page  = max(1, (int)($p['page']  ?? 1));
                $limit = max(1, (int)($p['limit'] ?? 15));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w", self::DB) ?? 0);
                $rows = ExecuteRowsAssociative("
                    $selectCols $fromJoin
                    WHERE $w
                    ORDER BY $orderByDefault
                    LIMIT $limit OFFSET $offset",
                    self::DB
                );
                return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($p['search']['value'])) {
                $s = $this->qs('%' . $p['search']['value'] . '%');
                $searchWhere = "AND (i.reference_no ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $orderCols = [
                0 => 'i.reference_no', 1 => 'i.investment_type', 3 => 'i.fund_classification',
                4 => 'i.principal_amount', 5 => 'i.interest_rate', 6 => 'i.investment_date',
                7 => 'i.maturity_date', 10 => 'i.status',
            ];
            $orderBy = $orderByDefault;
            if (isset($p['order'][0]['column'])) {
                $colIdx = (int)$p['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($p['order'][0]['dir']) && strtolower($p['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }
            $length = isset($p['length']) ? (int)$p['length'] : 15;
            $start  = isset($p['start'])  ? (int)$p['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w $searchWhere", self::DB);
            $rows = ExecuteRowsAssociative("$selectCols $fromJoin WHERE $w $searchWhere ORDER BY $orderBy $limitClause", self::DB);

            return [
                'success' => true, 'draw' => (int)$p['draw'],
                'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered,
                'data' => $rows ?: [],
            ];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 2 — PLACEMENT PROCESSING
    // ═══════════════════════════════════════════════════════════════════════════

    public function getPlacementKpis(): array
    {
        try {
            $row = ExecuteRowAssociative("
                SELECT
                    COUNT(*) FILTER (WHERE placement_status='FOR_REVIEW')          AS for_review,
                    COUNT(*) FILTER (WHERE placement_status='FOR_APPROVAL')        AS for_approval,
                    COUNT(*) FILTER (WHERE placement_status='PENDING_PLACEMENT')   AS pending_placement,
                    COUNT(*) FILTER (WHERE placement_status='PENDING_CONFIRMATION') AS pending_confirmation,
                    COUNT(*) FILTER (WHERE placement_status='CONFIRMED')           AS confirmed
                FROM fims.investments",
                self::DB
            );
            return ['success' => true, 'data' => $row ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getPlacementRequests(array $p = []): array
    {
        try {
            $cond = ['1=1'];
            if (!empty($p['placement_status'])) $cond[] = 'i.placement_status = ' . $this->qs($p['placement_status']);
            if (!empty($p['search']) && is_string($p['search'])) {
                $s = $this->qs('%' . $p['search'] . '%');
                $cond[] = "(i.reference_no ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $w = implode(' AND ', $cond);

            $fromJoin = "
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = i.fund_source_id
            ";
            $selectCols = "
                SELECT
                    i.investment_id, i.reference_no,
                    i.proposed_name,
                    COALESCE(i.placement_request_date, CAST(i.investment_date AS DATE)) AS request_date,
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name, '—')              AS bank,
                    i.bank_account_id,
                    fs.source_name AS fund_source,
                    i.principal_amount,
                    i.interest_rate,
                    i.investment_term,
                    i.placement_status,
                    i.fund_classification,
                    i.remarks,
                    i.gdrive_link
            ";
            $orderByDefault = 'i.created_at DESC NULLS LAST, i.investment_id DESC';

            $isDataTables = isset($p['draw']);

            if (!$isDataTables) {
                $page  = max(1, (int)($p['page']  ?? 1));
                $limit = max(1, (int)($p['limit'] ?? 15));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w", self::DB) ?? 0);
                $rows = ExecuteRowsAssociative("
                    $selectCols $fromJoin
                    WHERE $w
                    ORDER BY $orderByDefault
                    LIMIT $limit OFFSET $offset",
                    self::DB
                );
                return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($p['search']['value'])) {
                $s = $this->qs('%' . $p['search']['value'] . '%');
                $searchWhere = "AND (i.reference_no ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $orderCols = [
                0 => 'i.reference_no', 1 => 'i.proposed_name', 3 => 'fs.source_name',
                4 => 'i.principal_amount', 5 => 'i.interest_rate', 6 => 'i.investment_term',
                8 => 'i.placement_status',
            ];
            $orderBy = $orderByDefault;
            if (isset($p['order'][0]['column'])) {
                $colIdx = (int)$p['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($p['order'][0]['dir']) && strtolower($p['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }
            $length = isset($p['length']) ? (int)$p['length'] : 15;
            $start  = isset($p['start'])  ? (int)$p['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $w $searchWhere", self::DB);
            $rows = ExecuteRowsAssociative("$selectCols $fromJoin WHERE $w $searchWhere ORDER BY $orderBy $limitClause", self::DB);

            return [
                'success' => true, 'draw' => (int)$p['draw'],
                'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered,
                'data' => $rows ?: [],
            ];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function updatePlacementStatus(int $id, array $d): array
    {
        try {
            $newStatus = $d['placement_status'] ?? 'FOR_REVIEW';
            $status    = $this->qs($newStatus);

            // Fetch the current row first — cash only actually leaves the bank
            // account the moment the workflow lands on CONFIRMED, and only once
            // (re-saving an already-CONFIRMED record must not double-deduct).
            $prior = ($newStatus === 'CONFIRMED')
                ? ExecuteRowAssociative(
                    "SELECT placement_status, bank_account_id, fund_source_id, principal_amount, investment_date,
                            interest_rate, duration_days, maturity_date, reference_no
                     FROM fims.investments WHERE investment_id = " . $this->qi($id),
                    self::DB
                  )
                : null;

            // Block the confirm transition itself if the account can't cover it —
            // same guard as saveInvestment()/updateInvestment(), needed here too
            // since this status-only workflow action is a separate path to
            // CONFIRMED that also triggers the cash outflow below.
            if ($prior && $prior['placement_status'] !== 'CONFIRMED' && !empty($prior['bank_account_id'])) {
                $insufficient = $this->_checkCashSufficiency(
                    (int)$prior['bank_account_id'],
                    (float)($prior['principal_amount'] ?? 0)
                );
                if ($insufficient !== null) {
                    return $insufficient;
                }
            }

            ExecuteStatement("UPDATE fims.investments SET placement_status=$status, updated_at=NOW() WHERE investment_id=" . $this->qi($id), self::DB);

            if ($prior && $prior['placement_status'] !== 'CONFIRMED' && !empty($prior['bank_account_id'])) {
                try {
                    $this->_applyPlacementCashOutflow(
                        (int)$prior['bank_account_id'],
                        !empty($prior['fund_source_id']) ? (int)$prior['fund_source_id'] : null,
                        (float)($prior['principal_amount'] ?? 0),
                        $prior['investment_date'] ?? date('Y-m-d')
                    );
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] cash position outflow failed on confirm for investment_id '
                        . $id . ': ' . $e->getMessage());
                }

                // The Interest Validation Queue previously only filled up from
                // manually-logged transactions (Log Interest Transaction) —
                // nothing queued itself automatically once a placement was
                // actually confirmed. Auto-create a PENDING projected-interest
                // entry here instead, same simple-interest formula already used
                // for the maturity schedule's projected_interest column, dated
                // to the placement's maturity (when the interest is actually
                // expected) — not today — so it surfaces for validation once
                // the real amount is received.
                try {
                    $this->_autoQueueProjectedInterest((int)$id, $prior);
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] auto interest-queue entry failed for investment_id '
                        . $id . ': ' . $e->getMessage());
                }
            }

            return ['success' => true, 'message' => 'Status updated.'];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    /**
     * Auto-populates the Interest Validation Queue the moment a placement is
     * confirmed, instead of relying on someone to remember to use "Log
     * Interest Transaction" later. Skips placements missing the inputs the
     * projection needs (rate/term) or that already have an auto-generated
     * entry — re-confirming (or editing back to CONFIRMED again) must not
     * queue duplicates. The duplicate guard matches on the AUTO_MARKER tag in
     * remarks rather than reference_no, since reference_no is now a proper
     * sequential document number (not a reusable literal to match against).
     */
    private const AUTO_INTEREST_MARKER = 'Auto-queued on placement confirmation';

    private function _autoQueueProjectedInterest(int $investmentId, array $placement): void
    {
        $rate = (float)($placement['interest_rate'] ?? 0);
        $days = (int)($placement['duration_days'] ?? 0);
        $principal = (float)($placement['principal_amount'] ?? 0);
        if ($rate <= 0 || $days <= 0 || $principal <= 0) {
            return;
        }

        $marker = $this->qs(self::AUTO_INTEREST_MARKER . '%');
        $already = ExecuteRowAssociative("
            SELECT log_id FROM fims.investment_interest_log
            WHERE investment_id = " . $this->qi($investmentId) . "
              AND remarks ILIKE {$marker}
            LIMIT 1
        ", self::DB);
        if ($already) {
            return;
        }

        $projected = $principal * ($rate / 100.0) * ($days / 365.0);
        $txDate = $placement['maturity_date'] ?? date('Y-m-d');
        $refNo = $this->_nextInterestLogRefNo();

        ExecuteStatement("
            INSERT INTO fims.investment_interest_log
                (investment_id, transaction_date, transaction_type, amount, validation_status, reference_no, remarks)
            VALUES (" . $this->qi($investmentId) . ", " . $this->qd($txDate) . ", 'INTEREST', "
                . $this->qf($projected) . ", 'PENDING', " . $this->qs($refNo) . ", "
                . $this->qs(self::AUTO_INTEREST_MARKER . ' (' . ($placement['reference_no'] ?? '') . ') — projected simple interest, replace with actual amount once received.') . ")
        ", self::DB);
    }

    /**
     * Sequential "INT-{year}-{0001}" numbering for auto-queued interest log
     * entries, scoped to the current year — same convention as
     * getNextReferenceNo()'s placement reference numbers (e.g. "TD-2026-0007"),
     * just scoped against investment_interest_log instead of investments.
     */
    private function _nextInterestLogRefNo(): string
    {
        $year = date('Y');
        $like = $this->qs('INT-' . $year . '-%');
        $row  = ExecuteRowAssociative("
            SELECT reference_no FROM fims.investment_interest_log
            WHERE reference_no ILIKE {$like}
            ORDER BY reference_no DESC LIMIT 1
        ", self::DB);
        $next = 1;
        if (!empty($row['reference_no']) && preg_match('/-(\d+)$/', $row['reference_no'], $m)) {
            $next = (int)$m[1] + 1;
        }
        return sprintf('INT-%s-%04d', $year, $next);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 3 — INTEREST TRACKING
    // ═══════════════════════════════════════════════════════════════════════════

    public function getInterestKpis(): array
    {
        try {
            $row = ExecuteRowAssociative("
                SELECT
                    COALESCE(SUM(i.accumulated_interest),0)                                  AS ytd_interest,
                    (SELECT COALESCE(SUM(l.amount),0) FROM fims.investment_interest_log l
                     WHERE l.transaction_type='INTEREST'
                       AND l.transaction_date >= DATE_TRUNC('month',CURRENT_DATE))           AS interest_this_month,
                    (SELECT COUNT(*) FROM fims.investment_interest_log l
                     WHERE l.validation_status='PENDING')                                    AS pending_validation,
                    (SELECT COUNT(*) FROM fims.investment_interest_log l
                     WHERE l.transaction_type='CREDIT_MEMO'
                       AND l.transaction_date >= DATE_TRUNC('year',CURRENT_DATE))            AS credit_memos_ytd,
                    (SELECT COUNT(*) FROM fims.investment_interest_log l
                     WHERE l.transaction_type='DEBIT_MEMO'
                       AND l.transaction_date >= DATE_TRUNC('year',CURRENT_DATE))            AS debit_memos_ytd
                FROM fims.investments i",
                self::DB
            );
            return ['success' => true, 'data' => $row ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getInterestValidationQueue(array $p = []): array
    {
        try {
            $page  = max(1, (int)($p['page']  ?? 1));
            $limit = max(1, (int)($p['limit'] ?? 15));
            $offset = ($page - 1) * $limit;
            $cond = ["l.validation_status != 'VALIDATED'"];
            if (!empty($p['validation_status'])) $cond[] = 'l.validation_status = ' . $this->qs($p['validation_status']);
            if (!empty($p['bank_account_id']))   $cond[] = 'i.bank_account_id = ' . $this->qi($p['bank_account_id']);
            $w = 'WHERE ' . implode(' AND ', $cond);
            $total = (int)(ExecuteRowAssociative("SELECT COUNT(*) AS n FROM fims.investment_interest_log l JOIN fims.investments i ON i.investment_id=l.investment_id $w", self::DB)['n'] ?? 0);
            $rows = ExecuteRowsAssociative("
                SELECT
                    l.log_id, l.investment_id,
                    i.reference_no,
                    COALESCE(ba.account_name,'—') AS account_name,
                    l.transaction_date, l.transaction_type, l.amount,
                    l.validation_status, l.remarks, l.reference_no AS log_ref,
                    soa_has.has_soa_count,
                    soa_match.soa_interest_amount, soa_match.soa_transaction_date, soa_match.soa_description,
                    soa_match.soa_uploaded_at
                FROM fims.investment_interest_log l
                JOIN fims.investments i ON i.investment_id = l.investment_id
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                -- Validate buttons are disabled client-side when no SOA has
                -- EVER been uploaded for this account — distinct from \"no
                -- matching interest line found yet\" (soa_match below), which
                -- can legitimately be empty even with SOAs on file if the
                -- bank hasn't posted that particular interest yet.
                -- has_soa_count (not a boolean) — raw PG boolean columns can
                -- come back through the query driver as the literal strings
                -- 't'/'f', and JS treats ANY non-empty string (including
                -- \"f\") as truthy, which would make the client-side disable
                -- check always evaluate true regardless of the real value. A
                -- count sidesteps that entirely: compare with > 0 in JS.
                LEFT JOIN LATERAL (
                    SELECT COUNT(*) AS has_soa_count
                    FROM fims.soa_transactions st
                    WHERE st.bank_account_id = i.bank_account_id
                ) soa_has ON true
                -- ALL interest lines from the SOA within the matching month —
                -- not just the most recent one, and not restricted to a single
                -- upload batch — summed together, since a bank can post more
                -- than one \"...INTEREST...\" line in the same month (e.g. a
                -- prior/catch-up posting plus the current one, possibly from
                -- separate SOA uploads) and the validation amount should
                -- reflect the total across all of them for that account.
                -- Matched by each line's own uploaded_at month against this
                -- log entry's transaction_date month (not the SOA line's own
                -- transaction_date — a bank can backdate the line itself, but
                -- the upload happening in the matching month is the more
                -- reliable signal here).
                LEFT JOIN LATERAL (
                    SELECT SUM(st.credit_amount) AS soa_interest_amount,
                           MAX(st.transaction_date) AS soa_transaction_date,
                           STRING_AGG(DISTINCT st.description, '; ') AS soa_description,
                           MAX(st.uploaded_at) AS soa_uploaded_at
                    FROM fims.soa_transactions st
                    WHERE st.bank_account_id = i.bank_account_id
                      AND st.description ILIKE '%INTEREST%'
                      AND date_trunc('month', st.uploaded_at) = date_trunc('month', l.transaction_date)
                    HAVING COUNT(*) > 0
                ) soa_match ON true
                $w
                ORDER BY l.transaction_date DESC, l.log_id DESC
                LIMIT $limit OFFSET $offset",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getInterestLog(array $p = []): array
    {
        try {
            $cond = ['1=1'];
            if (!empty($p['bank_account_id']))   $cond[] = 'i.bank_account_id = ' . $this->qi($p['bank_account_id']);
            if (!empty($p['transaction_type']))  $cond[] = 'l.transaction_type = ' . $this->qs($p['transaction_type']);
            if (!empty($p['validation_status'])) $cond[] = 'l.validation_status = ' . $this->qs($p['validation_status']);
            if (!empty($p['date_from'])) $cond[] = 'l.transaction_date >= ' . $this->qd($p['date_from']);
            if (!empty($p['date_to']))   $cond[] = 'l.transaction_date <= ' . $this->qd($p['date_to']);
            $w = 'WHERE ' . implode(' AND ', $cond);

            $fromJoin = "
                FROM fims.investment_interest_log l
                JOIN fims.investments i ON i.investment_id = l.investment_id
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
            ";
            $selectCols = "SELECT l.*, i.reference_no AS inv_ref, COALESCE(ba.account_name,'—') AS account_name";
            $orderByDefault = 'l.transaction_date DESC, l.log_id DESC';

            $isDataTables = isset($p['draw']);

            if (!$isDataTables) {
                $page  = max(1, (int)($p['page']  ?? 1));
                $limit = max(1, (int)($p['limit'] ?? 15));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) $fromJoin $w", self::DB) ?? 0);
                $rows = ExecuteRowsAssociative("
                    $selectCols $fromJoin
                    $w
                    ORDER BY $orderByDefault
                    LIMIT $limit OFFSET $offset",
                    self::DB
                );
                return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($p['search']['value'])) {
                $s = $this->qs('%' . $p['search']['value'] . '%');
                $searchWhere = "AND (l.reference_no ILIKE $s)";
            }
            $orderCols = [
                0 => 'l.log_id', 1 => 'l.reference_no', 2 => 'l.transaction_date',
                3 => 'l.transaction_type', 4 => 'l.amount', 5 => 'l.reference_no',
                6 => 'l.validation_status',
            ];
            $orderBy = $orderByDefault;
            if (isset($p['order'][0]['column'])) {
                $colIdx = (int)$p['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($p['order'][0]['dir']) && strtolower($p['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }
            $length = isset($p['length']) ? (int)$p['length'] : 15;
            $start  = isset($p['start'])  ? (int)$p['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin $w", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin $w $searchWhere", self::DB);
            $rows = ExecuteRowsAssociative("$selectCols $fromJoin $w $searchWhere ORDER BY $orderBy $limitClause", self::DB);

            return [
                'success' => true, 'draw' => (int)$p['draw'],
                'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered,
                'data' => $rows ?: [],
            ];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function logInterestTransaction(array $d): array
    {
        try {
            $invId = $this->qi($d['investment_id'] ?? 0);
            $tdate = $this->qd($d['transaction_date'] ?? date('Y-m-d'));
            $type  = $d['transaction_type'] ?? 'INTEREST';
            $ttype = $this->qs($type);
            $amt   = $this->qf($d['amount'] ?? 0);
            $vStatusRaw = $d['validation_status'] ?? 'PENDING';
            $vstatus = $this->qs($vStatusRaw);
            $ref   = !empty($d['reference_no']) ? $this->qs($d['reference_no']) : 'NULL';
            $rmk   = $this->qs($d['remarks'] ?? '');
            ExecuteStatement("
                INSERT INTO fims.investment_interest_log
                    (investment_id, transaction_date, transaction_type, amount, validation_status, reference_no, remarks)
                VALUES ($invId, $tdate, $ttype, $amt, $vstatus, $ref, $rmk)",
                self::DB
            );
            if (in_array($type, ['INTEREST','CREDIT_MEMO'])) {
                ExecuteStatement("
                    UPDATE fims.investments
                    SET accumulated_interest = COALESCE(accumulated_interest,0) + $amt,
                        updated_at = NOW()
                    WHERE investment_id = $invId",
                    self::DB
                );

                // Entries are normally created PENDING and only move cash once
                // validated (see validateInterestTransaction()) — but guard the
                // rare case a caller creates one already-VALIDATED directly,
                // same defensive pattern as saveInvestment()'s CONFIRMED check.
                if ($vStatusRaw === 'VALIDATED') {
                    try {
                        $inv = ExecuteRowAssociative(
                            "SELECT bank_account_id, fund_source_id FROM fims.investments WHERE investment_id = $invId",
                            self::DB
                        );
                        if ($inv && !empty($inv['bank_account_id'])) {
                            $this->_applyInterestCashInflow(
                                (int)$inv['bank_account_id'],
                                !empty($inv['fund_source_id']) ? (int)$inv['fund_source_id'] : null,
                                (float)($d['amount'] ?? 0),
                                $d['transaction_date'] ?? date('Y-m-d')
                            );
                        }
                    } catch (\Throwable $e) {
                        error_log('[InvestmentsService] cash position inflow failed for new interest log on investment_id '
                            . $invId . ': ' . $e->getMessage());
                    }
                }
            }
            return ['success' => true, 'message' => 'Transaction logged.'];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function validateInterestTransaction(int $logId, string $status): array
    {
        try {
            $s = $this->qs($status);

            // Cash is only actually received the moment this lands on
            // VALIDATED — fetch the log + its investment's bank details first
            // so we know whether this transition is the one that matters, and
            // don't double-count an already-VALIDATED entry being re-saved.
            $prior = ($status === 'VALIDATED')
                ? ExecuteRowAssociative(
                    "SELECT l.validation_status, l.transaction_type, l.amount, l.transaction_date,
                            i.bank_account_id, i.fund_source_id
                     FROM fims.investment_interest_log l
                     JOIN fims.investments i ON i.investment_id = l.investment_id
                     WHERE l.log_id = " . $this->qi($logId),
                    self::DB
                  )
                : null;

            ExecuteStatement("UPDATE fims.investment_interest_log SET validation_status=$s WHERE log_id=" . $this->qi($logId), self::DB);

            if ($prior
                && $prior['validation_status'] !== 'VALIDATED'
                && in_array($prior['transaction_type'], ['INTEREST','CREDIT_MEMO'])
                && !empty($prior['bank_account_id'])
            ) {
                try {
                    $this->_applyInterestCashInflow(
                        (int)$prior['bank_account_id'],
                        !empty($prior['fund_source_id']) ? (int)$prior['fund_source_id'] : null,
                        (float)($prior['amount'] ?? 0),
                        $prior['transaction_date'] ?? date('Y-m-d')
                    );
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] cash position inflow failed on validate for log_id '
                        . $logId . ': ' . $e->getMessage());
                }
            }

            return ['success' => true, 'message' => 'Validation status updated.'];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 4 — MATURITY MONITORING
    // ═══════════════════════════════════════════════════════════════════════════

    public function getMaturityKpis(): array
    {
        try {
            $row = ExecuteRowAssociative("
                SELECT
                    COUNT(*) FILTER (WHERE maturity_date = CURRENT_DATE AND status='ACTIVE')               AS today,
                    COUNT(*) FILTER (WHERE maturity_date BETWEEN CURRENT_DATE
                                      AND CURRENT_DATE + INTERVAL '7 days' AND status='ACTIVE')            AS this_week,
                    COUNT(*) FILTER (WHERE maturity_date BETWEEN CURRENT_DATE
                                      AND (DATE_TRUNC('month',CURRENT_DATE) + INTERVAL '1 month - 1 day')
                                      AND status='ACTIVE')                                                 AS this_month,
                    COUNT(*) FILTER (WHERE maturity_date BETWEEN CURRENT_DATE
                                      AND CURRENT_DATE + INTERVAL '90 days' AND status='ACTIVE')           AS next_90_days
                FROM fims.investments",
                self::DB
            );
            return ['success' => true, 'data' => $row ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getUpcomingMaturities(array $p = []): array
    {
        try {
            $page   = max(1, (int)($p['page']  ?? 1));
            $limit  = max(1, (int)($p['limit'] ?? 15));
            $offset = ($page - 1) * $limit;
            $window = !empty($p['days']) ? $this->qi($p['days']) : '90';
            $cond = ["i.status='ACTIVE'", "i.maturity_date IS NOT NULL",
                     "i.maturity_date <= CURRENT_DATE + ($window || ' days')::INTERVAL"];
            if (!empty($p['bank_account_id']))   $cond[] = 'i.bank_account_id = ' . $this->qi($p['bank_account_id']);
            if (!empty($p['fund_classification'])) $cond[] = 'i.fund_classification = ' . $this->qs($p['fund_classification']);
            $w = 'WHERE ' . implode(' AND ', $cond);
            $total = (int)(ExecuteRowAssociative("SELECT COUNT(*) AS n FROM fims.investments i $w", self::DB)['n'] ?? 0);
            $rows  = ExecuteRowsAssociative("
                SELECT
                    i.investment_id,
                    COALESCE(i.account_no_investment, i.reference_no) AS account_number,
                    COALESCE(i.proposed_name, ba.account_name, '—')  AS account_name,
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name, '—') AS bank,
                    i.fund_classification,
                    i.principal_amount,
                    i.interest_rate,
                    CAST(i.investment_date AS DATE) AS placement_date,
                    i.maturity_date,
                    (i.maturity_date - CURRENT_DATE)                  AS days_remaining,
                    COALESCE(i.maturity_action,'—')                   AS recommended_action,
                    i.maturity_approved                               AS approval_status,
                    i.maturity_decision_remarks
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                $w
                ORDER BY i.maturity_date ASC
                LIMIT $limit OFFSET $offset",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getRecentlyMatured(array $p = []): array
    {
        try {
            $page   = max(1, (int)($p['page']  ?? 1));
            $limit  = max(1, (int)($p['limit'] ?? 15));
            $offset = ($page - 1) * $limit;
            $days   = !empty($p['days']) ? $this->qi($p['days']) : '90';
            $total = (int)(ExecuteRowAssociative("SELECT COUNT(*) AS n FROM fims.investments WHERE status='MATURED' AND maturity_date >= CURRENT_DATE - ($days || ' days')::INTERVAL", self::DB)['n'] ?? 0);
            $rows  = ExecuteRowsAssociative("
                SELECT
                    i.investment_id, i.reference_no,
                    COALESCE(i.proposed_name, ba.account_name, '—') AS account_name,
                    COALESCE(NULLIF(i.bank_name,''), ba.account_name,'—') AS bank,
                    i.maturity_date,
                    i.principal_amount,
                    COALESCE(i.accumulated_interest,0) AS accumulated_interest,
                    COALESCE(i.maturity_action,'—')    AS action_taken,
                    i.maturity_approved
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                WHERE i.status='MATURED'
                  AND i.maturity_date >= CURRENT_DATE - ($days || ' days')::INTERVAL
                ORDER BY i.maturity_date DESC
                LIMIT $limit OFFSET $offset",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function saveMaturityDecision(int $id, array $d): array
    {
        try {
            $action   = $this->qs($d['maturity_action'] ?? 'ROLLOVER');
            $approved = isset($d['maturity_approved']) ? ($d['maturity_approved'] ? 'TRUE' : 'FALSE') : 'FALSE';
            $remarks  = $this->qs($d['maturity_decision_remarks'] ?? '');
            ExecuteStatement("
                UPDATE fims.investments
                SET maturity_action=$action, maturity_approved=$approved,
                    maturity_decision_remarks=$remarks, updated_at=NOW()
                WHERE investment_id=" . $this->qi($id),
                self::DB
            );
            return ['success' => true, 'message' => 'Maturity decision saved.'];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 5 — INVESTMENT FORECAST  (SRS 3.1.1.1.5)
    //  Source: fims.cash_position (opening/closing balance, receipts, disbursements)
    //          fims.checks (disbursement detail)
    //          fims.investments (placements)
    // ═══════════════════════════════════════════════════════════════════════════

    private function statsFromArray(array $vals): array
    {
        $n = count($vals);
        if (!$n) return ['mean'=>0,'median'=>0,'min'=>0,'max'=>0,'std_dev'=>0,'n'=>0];
        sort($vals);
        $mean   = array_sum($vals) / $n;
        $median = ($n % 2 === 0) ? ($vals[$n/2-1] + $vals[$n/2]) / 2 : $vals[intdiv($n,2)];
        $variance = 0;
        if ($n > 1) {
            foreach ($vals as $v) $variance += pow($v - $mean, 2);
            $variance /= ($n - 1);
        }
        return ['mean'=>$mean,'median'=>$median,'min'=>min($vals),'max'=>max($vals),'std_dev'=>sqrt($variance),'n'=>$n];
    }

    public function getForecastKpis(array $p = []): array
    {
        try {
            $months = max(1, (int)($p['months'] ?? 12));
            // Month-aligned: first day of the month that starts the N-month
            // window (inclusive of the current month) — not "N months back
            // from today's day-of-month", which almost always spans a
            // partial extra calendar month and throws off GROUP BY period counts.
            $dateFrom = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
            $acct = !empty($p['bank_account_id']) ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';

            /* Period totals from cash_position */
            $totals = ExecuteRowAssociative("
                SELECT
                    COALESCE(SUM(total_receipts),0)      AS total_inflow,
                    COALESCE(SUM(total_disbursements),0) AS total_outflow
                FROM fims.cash_position
                WHERE position_date BETWEEN '$dateFrom' AND CURRENT_DATE $acct",
                self::DB
            );

            /* Beginning balance = earliest opening_balance in period */
            $beginRow = ExecuteRowAssociative("
                SELECT COALESCE(SUM(opening_balance),0) AS beginning_balance
                FROM fims.cash_position
                WHERE position_date = (SELECT MIN(position_date) FROM fims.cash_position WHERE position_date >= '$dateFrom' $acct)
                $acct",
                self::DB
            );

            /* Ending balance = latest closing_balance */
            $endRow = ExecuteRowAssociative("
                SELECT COALESCE(SUM(closing_balance),0) AS closing_balance,
                       MAX(position_date) AS as_of_date
                FROM fims.cash_position
                WHERE position_date = (SELECT MAX(position_date) FROM fims.cash_position WHERE 1=1 $acct)
                $acct",
                self::DB
            );
            $closingBalance = (float)($endRow['closing_balance'] ?? 0);

            /* Rolling monthly outflows for formula */
            $monthlyRows = ExecuteRowsAssociative("
                SELECT TO_CHAR(position_date,'YYYY-MM') AS period, SUM(total_disbursements) AS outflow
                FROM fims.cash_position
                WHERE position_date >= CURRENT_DATE - INTERVAL '12 months' $acct
                GROUP BY period ORDER BY period",
                self::DB
            );
            $outflows = array_map(fn($r) => (float)$r['outflow'], $monthlyRows ?: []);
            $n  = count($outflows);
            $mu = $n > 0 ? array_sum($outflows) / $n : 0;
            $sd = 0;
            if ($n > 1) {
                $v = 0; foreach ($outflows as $o) $v += pow($o - $mu, 2);
                $sd = sqrt($v / ($n - 1));
            }

            $Cw          = max(0, (float)($p['cw']          ?? 1.0));
            $k           = max(0, (float)($p['k']           ?? 1.5));
            $fixedFloor  = max(0, (float)($p['fixed_floor'] ?? 0));
            $minBalance  = max($fixedFloor, $Cw * $mu + $k * $sd);
            $investable  = max(0, $closingBalance - $minBalance);

            return ['success' => true, 'data' => [
                'total_inflow'            => (float)($totals['total_inflow']   ?? 0),
                'total_outflow'           => (float)($totals['total_outflow']  ?? 0),
                'total_beginning_balance' => (float)($beginRow['beginning_balance'] ?? 0),
                'total_ending_balance'    => $closingBalance,
                'closing_balance'         => $closingBalance,
                'as_of_date'              => $endRow['as_of_date'] ?? null,
                'min_balance'             => $minBalance,
                'investable_amount'       => $investable,
                'mu_out'                  => $mu,
                'sigma_out'               => $sd,
                'fixed_floor'             => $fixedFloor,
                'cw'                      => $Cw,
                'k'                       => $k,
            ]];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getForecastAnalysis(array $p = []): array
    {
        try {
            $months   = max(1, (int)($p['months'] ?? 12));
            // Month-aligned: first day of the month that starts the N-month
            // window (inclusive of the current month) — not "N months back
            // from today's day-of-month", which almost always spans a
            // partial extra calendar month and throws off GROUP BY period counts.
            $dateFrom = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
            $acct     = !empty($p['bank_account_id']) ? 'AND ba.bank_account_id = ' . $this->qi($p['bank_account_id']) : '';

            $rows = ExecuteRowsAssociative("
                SELECT
                    ba.account_name,
                    COALESCE(cp.closing_balance, 0)                                          AS ending_balance,
                    COUNT(DISTINCT chk.check_id)
                        FILTER (WHERE chk.check_id IS NOT NULL
                                  AND chk.status NOT IN ('CANCELLED','STALE','VOIDED'))       AS disbursement_frequency,
                    COALESCE(SUM(chk.amount)
                        FILTER (WHERE chk.status NOT IN ('CANCELLED','STALE','VOIDED')), 0)  AS disbursement_amount,
                    COUNT(DISTINCT inv.investment_id)
                        FILTER (WHERE inv.investment_id IS NOT NULL)                          AS placement_frequency,
                    COALESCE(SUM(inv.principal_amount)
                        FILTER (WHERE inv.investment_id IS NOT NULL), 0)                      AS placement_amount
                FROM fims.bank_accounts ba
                LEFT JOIN LATERAL (
                    SELECT closing_balance FROM fims.cash_position
                    WHERE bank_account_id = ba.bank_account_id
                    ORDER BY position_date DESC LIMIT 1
                ) cp ON TRUE
                LEFT JOIN fims.checks chk
                    ON chk.bank_account_id = ba.bank_account_id
                    AND chk.check_date >= '$dateFrom'
                LEFT JOIN fims.investments inv
                    ON inv.bank_account_id = ba.bank_account_id
                    AND COALESCE(inv.investment_date, inv.created_at::date) >= '$dateFrom'
                WHERE ba.status = 'ACTIVE' $acct
                GROUP BY ba.bank_account_id, ba.account_name, cp.closing_balance
                ORDER BY ending_balance DESC
                LIMIT 20",
                self::DB
            );
            return ['success' => true, 'data' => $rows ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getForecastTimeSeries(array $p = []): array
    {
        try {
            $months = max(1, (int)($p['months'] ?? 12));
            // Month-aligned: first day of the month that starts the N-month
            // window (inclusive of the current month) — not "N months back
            // from today's day-of-month", which almost always spans a
            // partial extra calendar month and throws off GROUP BY period counts.
            $dateFrom = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
            $acct = !empty($p['bank_account_id']) ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';

            // generate_series backfills every calendar month in the window —
            // GROUP BY position_date alone silently drops months with zero
            // rows, which is why "12 months" could show up as 6 or 7 points
            // whenever cash_position had gaps.
            //
            // weeks_covered / weeks_in_month: cash_position entries are
            // uploaded per reporting period (often weekly, sometimes less
            // often), so a month with SOA uploads for only 2 of its 4 weeks
            // sums to a much smaller inflow/outflow than a fully-covered
            // month — not because activity was lower, but because less of
            // the month was reported. Counting distinct ISO weeks that
            // actually have a cash_position row (vs. the weeks the calendar
            // month spans) lets the caller scale flows to a full-month
            // equivalent instead of comparing partial months at face value.
            $rows = ExecuteRowsAssociative("
                SELECT
                    TO_CHAR(m.month_start,'YYYY-MM')        AS period,
                    COALESCE(AVG(cp.opening_balance),0)     AS avg_balance,
                    COALESCE(SUM(cp.total_receipts),0)      AS inflow,
                    COALESCE(SUM(cp.total_disbursements),0) AS outflow,
                    COUNT(DISTINCT date_trunc('week', cp.position_date)) AS weeks_covered,
                    (SELECT COUNT(DISTINCT date_trunc('week', d))
                       FROM generate_series(
                              m.month_start,
                              (m.month_start + INTERVAL '1 month - 1 day')::date,
                              INTERVAL '1 day'
                            ) d
                    ) AS weeks_in_month
                FROM generate_series(
                        '$dateFrom'::date,
                        date_trunc('month', CURRENT_DATE)::date,
                        INTERVAL '1 month'
                     ) AS m(month_start)
                LEFT JOIN fims.cash_position cp
                    ON date_trunc('month', cp.position_date) = m.month_start
                    $acct
                GROUP BY m.month_start
                ORDER BY m.month_start ASC",
                self::DB
            );
            $rows = $rows ?: [];
            foreach ($rows as &$r) {
                $weeksCovered = (int)($r['weeks_covered'] ?? 0);
                $weeksInMonth = (int)($r['weeks_in_month'] ?? 0);
                $scale = ($weeksCovered > 0 && $weeksInMonth > 0) ? ($weeksInMonth / $weeksCovered) : 1;
                $r['weeks_covered']      = $weeksCovered;
                $r['weeks_in_month']     = $weeksInMonth;
                $r['inflow_normalized']  = (float)$r['inflow']  * $scale;
                $r['outflow_normalized'] = (float)$r['outflow'] * $scale;
            }
            unset($r);
            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    /* Inflow/Outflow at the actual reporting granularity: one row per ISO
       week that has a cash_position entry (the "coverage weeks" used to
       scale the monthly chart in getForecastTimeSeries) rather than one
       aggregated bar per month. Weeks with no SOA upload simply have no
       row — this intentionally does NOT backfill gaps, since the whole
       point is to show which weeks actually have reported activity. */
    public function getForecastFlowWeekly(array $p = []): array
    {
        try {
            $months = max(1, (int)($p['months'] ?? 12));
            $dateFrom = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
            $acct = !empty($p['bank_account_id']) ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';

            $rows = ExecuteRowsAssociative("
                SELECT
                    TO_CHAR(date_trunc('week', cp.position_date),'YYYY-MM-DD') AS week_start,
                    TO_CHAR(date_trunc('month', cp.position_date),'YYYY-MM')   AS month,
                    COALESCE(SUM(cp.total_receipts),0)      AS inflow,
                    COALESCE(SUM(cp.total_disbursements),0) AS outflow
                FROM fims.cash_position cp
                WHERE cp.position_date >= '$dateFrom' $acct
                GROUP BY date_trunc('week', cp.position_date), date_trunc('month', cp.position_date)
                ORDER BY week_start ASC",
                self::DB
            );
            $rows = $rows ?: [];

            // Number each week within its own month (1-based) so the
            // frontend can label bars "Wk 1", "Wk 2", … per month group.
            $seen = [];
            foreach ($rows as &$r) {
                $m = $r['month'];
                $seen[$m] = ($seen[$m] ?? 0) + 1;
                $r['week_of_month'] = $seen[$m];
            }
            unset($r);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getForecastDescriptiveStats(array $p = []): array
    {
        try {
            $months = max(1, (int)($p['months'] ?? 12));
            // Month-aligned: first day of the month that starts the N-month
            // window (inclusive of the current month) — not "N months back
            // from today's day-of-month", which almost always spans a
            // partial extra calendar month and throws off GROUP BY period counts.
            $dateFrom = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
            $acct = !empty($p['bank_account_id']) ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';

            $monthly = ExecuteRowsAssociative("
                SELECT
                    TO_CHAR(position_date,'YYYY-MM')     AS period,
                    SUM(total_receipts)                  AS inflow,
                    SUM(total_disbursements)             AS outflow,
                    AVG(closing_balance)                 AS balance
                FROM fims.cash_position
                WHERE position_date >= '$dateFrom' $acct
                GROUP BY period ORDER BY period",
                self::DB
            );

            $acctInv = !empty($p['bank_account_id']) ? 'AND bank_account_id = ' . $this->qi($p['bank_account_id']) : '';
            $placements = ExecuteRowsAssociative("
                SELECT TO_CHAR(COALESCE(investment_date, created_at::date),'YYYY-MM') AS period,
                       SUM(principal_amount) AS amount
                FROM fims.investments
                WHERE COALESCE(investment_date, created_at::date) >= '$dateFrom' $acctInv
                GROUP BY period ORDER BY period",
                self::DB
            );

            $balances    = array_map(fn($r) => (float)$r['balance'],  $monthly   ?: []);
            $inflows     = array_map(fn($r) => (float)$r['inflow'],   $monthly   ?: []);
            $outflows    = array_map(fn($r) => (float)$r['outflow'],  $monthly   ?: []);
            $placAmts    = array_map(fn($r) => (float)$r['amount'],   $placements?: []);

            return ['success' => true, 'data' => [
                'balance'    => $this->statsFromArray($balances),
                'inflow'     => $this->statsFromArray($inflows),
                'outflow'    => $this->statsFromArray($outflows),
                'placements' => $this->statsFromArray($placAmts),
            ]];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  TAB 6 — REPORTS
    // ═══════════════════════════════════════════════════════════════════════════

    public function getReportKpis(): array
    {
        try {
            $row = ExecuteRowAssociative("
                SELECT
                    COUNT(*) FILTER (WHERE status='ACTIVE')                                                  AS active_investments,
                    COALESCE(AVG(interest_rate) FILTER (WHERE status='ACTIVE'), 0)                           AS avg_rate,
                    COALESCE(SUM(principal_amount) FILTER (WHERE status='ACTIVE'), 0)                        AS total_principal,
                    COALESCE(SUM(accumulated_interest) FILTER (WHERE status='ACTIVE'), 0)                    AS accumulated_interest,
                    COALESCE(SUM(principal_amount+COALESCE(accumulated_interest,0)) FILTER (WHERE status='ACTIVE'), 0) AS total_investment
                FROM fims.investments",
                self::DB
            );
            return ['success' => true, 'data' => $row ?: []];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getPortfolioAnalytics(): array
    {
        try {
            $byType = ExecuteRowsAssociative("SELECT investment_type, COUNT(*) AS count, COALESCE(SUM(principal_amount),0) AS total FROM fims.investments WHERE status='ACTIVE' GROUP BY investment_type ORDER BY total DESC", self::DB);
            $byMonthly = ExecuteRowsAssociative("
                SELECT TO_CHAR(transaction_date,'YYYY-MM') AS period, COALESCE(SUM(amount) FILTER (WHERE transaction_type='INTEREST'),0) AS interest
                FROM fims.investment_interest_log
                WHERE transaction_date >= CURRENT_DATE - INTERVAL '12 months'
                GROUP BY period ORDER BY period ASC", self::DB);
            $byBank = ExecuteRowsAssociative("
                SELECT COALESCE(NULLIF(i.bank_name,''),ba.account_name,'Unspecified') AS bank,
                       COALESCE(SUM(i.principal_amount),0) AS total
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id=i.bank_account_id
                WHERE i.status='ACTIVE'
                GROUP BY 1 ORDER BY 2 DESC", self::DB);
            $byMaturity = ExecuteRowsAssociative("
                SELECT
                    CASE WHEN maturity_date <= CURRENT_DATE + INTERVAL '30 days' THEN '0–30d'
                         WHEN maturity_date <= CURRENT_DATE + INTERVAL '90 days' THEN '31–90d'
                         WHEN maturity_date <= CURRENT_DATE + INTERVAL '180 days' THEN '91–180d'
                         ELSE '180d+' END AS bucket,
                    COUNT(*) AS count,
                    COALESCE(SUM(principal_amount),0) AS total
                FROM fims.investments
                WHERE status='ACTIVE' AND maturity_date IS NOT NULL
                GROUP BY 1 ORDER BY MIN(maturity_date)", self::DB);
            return ['success' => true, 'data' => [
                'by_type'    => $byType    ?: [],
                'monthly_interest' => $byMonthly ?: [],
                'by_bank'    => $byBank    ?: [],
                'by_maturity'=> $byMaturity ?: [],
            ]];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getReportsLog(array $p = []): array
    {
        try {
            $cond = ['1=1'];
            if (!empty($p['report_type'])) $cond[] = 'report_type = ' . $this->qs($p['report_type']);
            if (!empty($p['search']) && is_string($p['search'])) $cond[] = 'report_name ILIKE ' . $this->qs('%'.$p['search'].'%');
            $w = 'WHERE ' . implode(' AND ', $cond);
            $orderByDefault = 'created_at DESC';

            $isDataTables = isset($p['draw']);

            if (!$isDataTables) {
                $page  = max(1, (int)($p['page']  ?? 1));
                $limit = max(1, (int)($p['limit'] ?? 15));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) FROM fims.investment_reports_log $w", self::DB) ?? 0);
                $rows  = ExecuteRowsAssociative("SELECT * FROM fims.investment_reports_log $w ORDER BY $orderByDefault LIMIT $limit OFFSET $offset", self::DB);
                return ['success' => true, 'data' => $rows ?: [], 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($p['search']['value'])) {
                $searchWhere = 'AND report_name ILIKE ' . $this->qs('%'.$p['search']['value'].'%');
            }
            $orderCols = [
                0 => 'report_id', 1 => 'report_name', 2 => 'report_type', 3 => 'reporting_period',
                4 => 'date_from', 5 => 'date_to', 6 => 'report_format', 7 => 'generated_by_name',
                8 => 'generation_status', 9 => 'created_at',
            ];
            $orderBy = $orderByDefault;
            if (isset($p['order'][0]['column'])) {
                $colIdx = (int)$p['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($p['order'][0]['dir']) && strtolower($p['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }
            $length = isset($p['length']) ? (int)$p['length'] : 15;
            $start  = isset($p['start'])  ? (int)$p['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) FROM fims.investment_reports_log $w", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) FROM fims.investment_reports_log $w $searchWhere", self::DB);
            $rows = ExecuteRowsAssociative("SELECT * FROM fims.investment_reports_log $w $searchWhere ORDER BY $orderBy $limitClause", self::DB);

            return [
                'success' => true, 'draw' => (int)$p['draw'],
                'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered,
                'data' => $rows ?: [],
            ];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function saveReportLog(array $d): array
    {
        try {
            $cols = ['report_name','report_type','reporting_period','date_from','date_to','bank_filter','fund_classification_filter','report_format','generated_by_name','generation_status'];
            $vals = [
                $this->qs($d['report_name']               ?? ''),
                $this->qs($d['report_type']                ?? ''),
                $this->qs($d['reporting_period']           ?? ''),
                !empty($d['date_from']) ? $this->qd($d['date_from']) : 'NULL',
                !empty($d['date_to'])   ? $this->qd($d['date_to'])   : 'NULL',
                $this->qs($d['bank_filter']                ?? ''),
                $this->qs($d['fund_classification_filter'] ?? ''),
                $this->qs($d['report_format']              ?? 'PDF'),
                $this->qs($d['generated_by_name']          ?? ''),
                $this->qs($d['generation_status']          ?? 'GENERATED'),
            ];
            ExecuteStatement("INSERT INTO fims.investment_reports_log (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")", self::DB);
            return ['success' => true, 'message' => 'Report log saved.'];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    //  EXISTING CRUD (unchanged)
    // ═══════════════════════════════════════════════════════════════════════════

    public function getKpis(array $params): array
    {
        try {
            $fy = isset($params['fiscal_year']) ? $this->qs($params['fiscal_year']) : 'NULL';
            $fyFilter = $fy !== 'NULL' ? "AND fiscal_year = $fy" : '';
            $row = ExecuteRowAssociative("
                SELECT
                    COUNT(*)                                                    AS total_investments,
                    COUNT(*) FILTER (WHERE status = 'ACTIVE')                  AS active_investments,
                    COUNT(*) FILTER (WHERE status = 'MATURED')                 AS matured_investments,
                    COALESCE(SUM(principal_amount) FILTER (WHERE status = 'ACTIVE'), 0)   AS total_active_principal,
                    COALESCE(SUM(principal_amount), 0)                         AS total_principal,
                    COUNT(*) FILTER (WHERE maturity_date BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '30 days' AND status = 'ACTIVE') AS maturing_soon
                FROM fims.investments
                WHERE 1=1 $fyFilter",
                self::DB
            );
            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getInvestments(array $params): array
    {
        try {
            $where = ['1=1'];
            if (!empty($params['fiscal_year']))     $where[] = 'i.fiscal_year = ' . $this->qs($params['fiscal_year']);
            if (!empty($params['status']))          $where[] = 'i.status = ' . $this->qs($params['status']);
            if (!empty($params['investment_type'])) $where[] = 'i.investment_type = ' . $this->qs($params['investment_type']);
            if (!empty($params['bank_account_id'])) $where[] = 'i.bank_account_id = ' . $this->qi($params['bank_account_id']);
            if (!empty($params['fund_classification'])) $where[] = 'i.fund_classification = ' . $this->qs($params['fund_classification']);
            if (!empty($params['placement_status'])) $where[] = 'i.placement_status = ' . $this->qs($params['placement_status']);
            if (!empty($params['search']) && is_string($params['search'])) {
                $s = $this->qs('%' . $params['search'] . '%');
                $where[] = "(i.reference_no ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $whereStr = implode(' AND ', $where);

            $fromJoin = "
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = i.fund_source_id
            ";
            $selectCols = "SELECT i.*, ba.account_name, ba.account_number, fs.source_name AS fund_source_name";
            $orderByDefault = 'i.investment_date DESC, i.investment_id DESC';

            $isDataTables = isset($params['draw']);

            if (!$isDataTables) {
                $page  = max(1, (int)($params['page']  ?? 1));
                $limit = max(1, (int)($params['limit'] ?? 15));
                $offset = ($page - 1) * $limit;

                $total = (int)(ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $whereStr", self::DB) ?? 0);
                $rows = ExecuteRowsAssociative("
                    $selectCols $fromJoin
                    WHERE $whereStr
                    ORDER BY $orderByDefault
                    LIMIT $limit OFFSET $offset",
                    self::DB
                );
                return ['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
            }

            // ---- DataTables server-side processing mode ----
            $searchWhere = '';
            if (!empty($params['search']['value'])) {
                $s = $this->qs('%' . $params['search']['value'] . '%');
                $searchWhere = "AND (i.reference_no ILIKE $s OR ba.account_name ILIKE $s)";
            }
            $orderCols = [
                0 => 'i.reference_no', 3 => 'i.principal_amount', 4 => 'i.interest_rate',
                5 => 'i.investment_date', 6 => 'i.maturity_date', 8 => 'i.status',
            ];
            $orderBy = $orderByDefault;
            if (isset($params['order'][0]['column'])) {
                $colIdx = (int)$params['order'][0]['column'];
                if (isset($orderCols[$colIdx])) {
                    $dir = (isset($params['order'][0]['dir']) && strtolower($params['order'][0]['dir']) === 'asc') ? 'ASC' : 'DESC';
                    $orderBy = "{$orderCols[$colIdx]} {$dir}";
                }
            }
            $length = isset($params['length']) ? (int)$params['length'] : 15;
            $start  = isset($params['start'])  ? (int)$params['start']  : 0;
            $limitClause = $length >= 0 ? "LIMIT {$length} OFFSET {$start}" : '';

            $recordsTotal    = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $whereStr", self::DB);
            $recordsFiltered = (int)ExecuteScalar("SELECT COUNT(*) $fromJoin WHERE $whereStr $searchWhere", self::DB);
            $rows = ExecuteRowsAssociative("$selectCols $fromJoin WHERE $whereStr $searchWhere ORDER BY $orderBy $limitClause", self::DB);

            return [
                'success' => true, 'draw' => (int)$params['draw'],
                'recordsTotal' => $recordsTotal, 'recordsFiltered' => $recordsFiltered,
                'data' => $rows ?: [],
            ];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getInvestmentById(int $id): array
    {
        try {
            $row = ExecuteRowAssociative("
                SELECT i.*, ba.account_name, ba.account_number, fs.source_name AS fund_source_name
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = i.fund_source_id
                WHERE i.investment_id = " . $this->qi($id),
                self::DB
            );
            return ['success' => true, 'data' => $row];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function saveInvestment(array $data): array
    {
        try {
            $refNo   = $this->qs($data['reference_no']    ?? '');
            $baId    = !empty($data['bank_account_id']) ? $this->qi($data['bank_account_id']) : 'NULL';
            $fsId    = !empty($data['fund_source_id'])  ? $this->qi($data['fund_source_id'])  : 'NULL';
            $type    = $this->qs($data['investment_type']  ?? 'TIME_DEPOSIT');
            $amount  = $this->qf($data['principal_amount'] ?? 0);
            $rate    = $this->qf($data['interest_rate']    ?? 0);
            $placed  = !empty($data['investment_date'])   ? $this->qs($data['investment_date']) : 'NULL';
            $matures = !empty($data['maturity_date'])     ? $this->qs($data['maturity_date'])   : 'NULL';
            $days    = !empty($data['duration_days'])     ? $this->qi($data['duration_days'])   : 'NULL';
            $status  = $this->qs($data['status']          ?? 'ACTIVE');
            $pStatus = $this->qs($data['placement_status'] ?? 'CONFIRMED');
            $fClass  = $this->qs($data['fund_classification'] ?? 'CORPORATE_RECEIPTS');
            $bName   = !empty($data['bank_name'])         ? $this->qs($data['bank_name']) : 'NULL';
            $acctNo  = !empty($data['account_no_investment']) ? $this->qs($data['account_no_investment']) : 'NULL';
            $term    = !empty($data['investment_term'])   ? $this->qs($data['investment_term']) : 'NULL';
            $pName   = !empty($data['proposed_name'])     ? $this->qs($data['proposed_name'])   : 'NULL';
            $reqDate = !empty($data['placement_request_date']) ? $this->qd($data['placement_request_date']) : 'NULL';
            $remarks = $this->qs($data['remarks']         ?? '');
            $fy      = $this->qs($data['fiscal_year']     ?? date('Y'));
            $gdrive  = !empty($data['gdrive_link'])       ? $this->qs($data['gdrive_link']) : 'NULL';

            // Blocked at every status, not just CONFIRMED — an account that
            // can't cover the amount shouldn't even get a placement request
            // opened against it, regardless of whether cash actually moves
            // yet (that still only happens on confirm, below).
            if (!empty($data['bank_account_id'])) {
                $insufficient = $this->_checkCashSufficiency(
                    (int)$data['bank_account_id'],
                    (float)($data['principal_amount'] ?? 0)
                );
                if ($insufficient !== null) {
                    return $insufficient;
                }
            }

            $row = ExecuteRowAssociative("
                INSERT INTO fims.investments
                    (reference_no, bank_account_id, fund_source_id, investment_type, principal_amount,
                     interest_rate, investment_date, maturity_date, duration_days, status,
                     placement_status, fund_classification, bank_name, account_no_investment,
                     investment_term, proposed_name, placement_request_date, remarks, fiscal_year, gdrive_link)
                VALUES ($refNo,$baId,$fsId,$type,$amount,$rate,$placed,$matures,$days,$status,
                        $pStatus,$fClass,$bName,$acctNo,$term,$pName,$reqDate,$remarks,$fy,$gdrive)
                RETURNING investment_id",
                self::DB
            );

            // Only a placement created already-CONFIRMED actually moves cash out
            // today — FOR_REVIEW/FOR_APPROVAL/etc. are still just a request, the
            // bank account hasn't been touched yet (that happens when the
            // workflow later transitions the record to CONFIRMED — see
            // updatePlacementStatus()).
            if (($data['placement_status'] ?? 'CONFIRMED') === 'CONFIRMED' && !empty($data['bank_account_id'])) {
                try {
                    $this->_applyPlacementCashOutflow(
                        (int)$data['bank_account_id'],
                        !empty($data['fund_source_id']) ? (int)$data['fund_source_id'] : null,
                        (float)($data['principal_amount'] ?? 0),
                        $data['investment_date'] ?? date('Y-m-d')
                    );
                } catch (\Throwable $e) {
                    // Non-fatal — the placement itself is already saved; log so
                    // Treasury can reconcile the cash position manually if this fails.
                    error_log('[InvestmentsService] cash position outflow failed for new investment_id '
                        . $row['investment_id'] . ': ' . $e->getMessage());
                }
                try {
                    $this->_autoQueueProjectedInterest((int)$row['investment_id'], [
                        'interest_rate'   => $data['interest_rate']    ?? 0,
                        'duration_days'   => $data['duration_days']    ?? 0,
                        'principal_amount'=> $data['principal_amount'] ?? 0,
                        'maturity_date'   => $data['maturity_date']    ?? null,
                        'reference_no'    => $data['reference_no']     ?? '',
                    ]);
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] auto interest-queue entry failed for new investment_id '
                        . $row['investment_id'] . ': ' . $e->getMessage());
                }
            }

            return ['success' => true, 'investment_id' => $row['investment_id']];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function updateInvestment(int $id, array $data): array
    {
        try {
            // The Placement Processing modal shares this same PUT endpoint for
            // both creating and editing a placement, and its status dropdown
            // lets placement_status be set straight to CONFIRMED here too —
            // not just via updatePlacementStatus()'s step-by-step workflow
            // button. So the same "did this just become CONFIRMED" cash-outflow
            // guard applies: read the prior status before overwriting it.
            $newStatus = $data['placement_status'] ?? 'CONFIRMED';
            $prior = ($newStatus === 'CONFIRMED')
                ? ExecuteRowAssociative(
                    "SELECT placement_status FROM fims.investments WHERE investment_id = " . $this->qi($id),
                    self::DB
                  )
                : null;

            // Blocked at every status, not just when this edit transitions the
            // placement into CONFIRMED — same as saveInvestment(). Actual cash
            // movement still only happens on confirm (_applyPlacementCashOutflow
            // below), gated separately on the prior-status check.
            if (!empty($data['bank_account_id'])) {
                $insufficient = $this->_checkCashSufficiency(
                    (int)$data['bank_account_id'],
                    (float)($data['principal_amount'] ?? 0)
                );
                if ($insufficient !== null) {
                    return $insufficient;
                }
            }

            $sets = [
                "reference_no     = " . $this->qs($data['reference_no']    ?? ''),
                "bank_account_id  = " . (!empty($data['bank_account_id'])  ? $this->qi($data['bank_account_id']) : 'NULL'),
                "fund_source_id   = " . (!empty($data['fund_source_id'])   ? $this->qi($data['fund_source_id'])  : 'NULL'),
                "investment_type  = " . $this->qs($data['investment_type'] ?? 'TIME_DEPOSIT'),
                "principal_amount = " . $this->qf($data['principal_amount']?? 0),
                "interest_rate    = " . $this->qf($data['interest_rate']   ?? 0),
                "investment_date  = " . (!empty($data['investment_date'])  ? $this->qs($data['investment_date']) : 'NULL'),
                "maturity_date    = " . (!empty($data['maturity_date'])    ? $this->qs($data['maturity_date'])   : 'NULL'),
                "duration_days    = " . (!empty($data['duration_days'])    ? $this->qi($data['duration_days'])   : 'NULL'),
                "status           = " . $this->qs($data['status']          ?? 'ACTIVE'),
                "placement_status = " . $this->qs($newStatus),
                "fund_classification = " . $this->qs($data['fund_classification'] ?? 'CORPORATE_RECEIPTS'),
                "bank_name        = " . (!empty($data['bank_name'])        ? $this->qs($data['bank_name'])  : 'NULL'),
                "account_no_investment = " . (!empty($data['account_no_investment']) ? $this->qs($data['account_no_investment']) : 'NULL'),
                "investment_term  = " . (!empty($data['investment_term'])  ? $this->qs($data['investment_term'])  : 'NULL'),
                "proposed_name    = " . (!empty($data['proposed_name'])    ? $this->qs($data['proposed_name'])    : 'NULL'),
                "remarks          = " . $this->qs($data['remarks']         ?? ''),
                "gdrive_link      = " . (!empty($data['gdrive_link'])      ? $this->qs($data['gdrive_link'])      : 'NULL'),
                "updated_at       = NOW()",
            ];
            ExecuteStatement("UPDATE fims.investments SET " . implode(',', $sets) . " WHERE investment_id = " . $this->qi($id), self::DB);

            if ($prior && $prior['placement_status'] !== 'CONFIRMED' && !empty($data['bank_account_id'])) {
                try {
                    $this->_applyPlacementCashOutflow(
                        (int)$data['bank_account_id'],
                        !empty($data['fund_source_id']) ? (int)$data['fund_source_id'] : null,
                        (float)($data['principal_amount'] ?? 0),
                        $data['investment_date'] ?? date('Y-m-d')
                    );
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] cash position outflow failed on edit-confirm for investment_id '
                        . $id . ': ' . $e->getMessage());
                }
                try {
                    $this->_autoQueueProjectedInterest((int)$id, [
                        'interest_rate'   => $data['interest_rate']    ?? 0,
                        'duration_days'   => $data['duration_days']    ?? 0,
                        'principal_amount'=> $data['principal_amount'] ?? 0,
                        'maturity_date'   => $data['maturity_date']    ?? null,
                        'reference_no'    => $data['reference_no']     ?? '',
                    ]);
                } catch (\Throwable $e) {
                    error_log('[InvestmentsService] auto interest-queue entry failed on edit-confirm for investment_id '
                        . $id . ': ' . $e->getMessage());
                }
            }

            return ['success' => true];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getMaturitySchedule(array $params): array
    {
        try {
            $page   = max(1, (int)($params['page']  ?? 1));
            $limit  = max(1, (int)($params['limit'] ?? 15));
            $offset = ($page - 1) * $limit;
            $window = isset($params['days']) ? $this->qi($params['days']) : '90';
            $fy     = !empty($params['fiscal_year']) ? 'AND fiscal_year = ' . $this->qs($params['fiscal_year']) : '';
            $countRow = ExecuteRowAssociative("SELECT COUNT(*) AS total FROM fims.investments i WHERE i.status = 'ACTIVE' AND i.maturity_date IS NOT NULL AND i.maturity_date <= CURRENT_DATE + ($window || ' days')::INTERVAL $fy", self::DB);
            $total = (int)($countRow['total'] ?? 0);
            $rows = ExecuteRowsAssociative("
                SELECT i.*, ba.account_name, ba.account_number, fs.source_name AS fund_source_name,
                       (maturity_date - CURRENT_DATE) AS days_to_maturity,
                       (principal_amount * interest_rate / 100.0 * COALESCE(duration_days,(maturity_date - investment_date),0) / 365.0) AS projected_interest
                FROM fims.investments i
                LEFT JOIN fims.bank_accounts ba ON ba.bank_account_id = i.bank_account_id
                LEFT JOIN (SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL) fs   ON fs.fund_source_id  = i.fund_source_id
                WHERE i.status = 'ACTIVE' AND i.maturity_date IS NOT NULL
                  AND i.maturity_date <= CURRENT_DATE + ($window || ' days')::INTERVAL $fy
                ORDER BY i.maturity_date ASC
                LIMIT $limit OFFSET $offset",
                self::DB
            );
            return ['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getPortfolioSummary(array $params): array
    {
        try {
            $page   = max(1, (int)($params['page']  ?? 1));
            $limit  = max(1, (int)($params['limit'] ?? 15));
            $offset = ($page - 1) * $limit;
            $fy     = !empty($params['fiscal_year']) ? 'WHERE fiscal_year = ' . $this->qs($params['fiscal_year']) : '';
            $countRow = ExecuteRowAssociative("SELECT COUNT(*) AS total FROM (SELECT investment_type,status FROM fims.investments $fy GROUP BY investment_type,status) sub", self::DB);
            $total = (int)($countRow['total'] ?? 0);
            $rows = ExecuteRowsAssociative("SELECT investment_type,status,COUNT(*) AS count,COALESCE(SUM(principal_amount),0) AS total_amount,COALESCE(AVG(interest_rate),0) AS avg_rate FROM fims.investments $fy GROUP BY investment_type,status ORDER BY investment_type,status LIMIT $limit OFFSET $offset", self::DB);
            return ['success' => true, 'data' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getBankAccounts(): array
    {
        try {
            // available_balance comes from the account's most recent
            // fims.cash_position row (LATERAL — one lookup per account)
            // so the Placement modal can show what's actually free to invest.
            return ['success' => true, 'data' => ExecuteRowsAssociative("
                SELECT ba.bank_account_id, ba.account_name, ba.account_number,
                       COALESCE(cp.available_balance, 0) AS available_balance
                FROM fims.bank_accounts ba
                LEFT JOIN LATERAL (
                    SELECT available_balance
                    FROM fims.cash_position
                    WHERE bank_account_id = ba.bank_account_id
                    ORDER BY position_date DESC
                    LIMIT 1
                ) cp ON TRUE
                ORDER BY ba.account_name
            ", self::DB)];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    /**
     * getNextReferenceNo — auto-generates the next placement Reference #
     * for the Placement Processing modal, e.g. "TD-2026-0007". Prefix is
     * derived from the investment type, scoped to the current fiscal year
     * so numbering restarts each year like the rest of Treasury's document
     * series (deposit slips, checks, etc.).
     */
    public function getNextReferenceNo(array $p = []): array
    {
        try {
            $type   = strtoupper((string)($p['investment_type'] ?? 'TIME_DEPOSIT'));
            $prefix = match (true) {
                str_contains($type, 'TIME_DEPOSIT')   => 'TD',
                str_contains($type, 'MONEY_MARKET')   => 'MM',
                str_contains($type, 'TREASURY_BILL')  => 'TB',
                str_contains($type, 'BOND')           => 'BD',
                default                                => 'IN',
            };
            $year = date('Y');
            $like = $this->qs($prefix . '-' . $year . '-%');
            $row  = ExecuteRowAssociative("
                SELECT reference_no FROM fims.investments
                WHERE reference_no ILIKE {$like}
                ORDER BY reference_no DESC LIMIT 1
            ", self::DB);
            $next = 1;
            if (!empty($row['reference_no']) && preg_match('/-(\d+)$/', $row['reference_no'], $m)) {
                $next = (int)$m[1] + 1;
            }
            $refNo = sprintf('%s-%s-%04d', $prefix, $year, $next);
            return ['success' => true, 'data' => ['reference_no' => $refNo]];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getFundSources(): array
    {
        try {
            return ['success' => true, 'data' => ExecuteRowsAssociative("SELECT type_of_fund_id AS fund_source_id, name AS source_name, name AS source_code FROM fims.type_of_fund WHERE deleted_at IS NULL ORDER BY name", self::DB)];
        } catch (\Throwable $e) { return $this->err($e); }
    }

    public function getFiscalYears(): array
    {
        try {
            $rows = ExecuteRowsAssociative("SELECT DISTINCT fiscal_year FROM fims.investments WHERE fiscal_year IS NOT NULL ORDER BY fiscal_year DESC", self::DB);
            if (empty($rows)) $rows = [['fiscal_year' => date('Y')]];
            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) { return $this->err($e); }
    }

}
