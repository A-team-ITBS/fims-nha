<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

/**
 * Cash Position — Bank Statement and Book balance monitoring, kept apart on purpose.
 *
 *  - Bank Statement Balance: what the bank says — the balance on the latest uploaded SOA of each
 *    account (fims.soa_transactions, same "latest upload" rule as CashPositionSoaService::
 *    getSoaComparison()), with its statement date, when it was uploaded and how many days old it is.
 *  - Book Balance: what the books say — the General Ledger balance of the account's GL/SL code as of
 *    today (same figure Bank Reconciliation uses, BankReconciliationService::getBookBalance()).
 *
 * Neither feeds the other; reconciling them stays in Bank Reconciliation.
 */
class CashPositionMonitoringService
{
    private string $tableBank = 'fims.bank_accounts';
    private string $tableSoa  = 'fims.soa_transactions';

    private function ok($data = [])
    {
        return json_encode(['success' => true, 'data' => $data]);
    }

    private function filter(array $params): string
    {
        $where = ["ba.status = 'ACTIVE'"];
        $id = (int) ($params['bank_account_id'] ?? 0);
        if ($id > 0) {
            $where[] = "ba.bank_account_id = {$id}";
        }

        return implode(' AND ', $where);
    }

    public function getStatementBalances(array $params): string
    {
        $rows = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                    soa.balance AS statement_balance, soa.transaction_date AS statement_date,
                    soa.uploaded_at, soa.txn_count,
                    (CURRENT_DATE - soa.transaction_date) AS days_old
             FROM {$this->tableBank} ba
             LEFT JOIN LATERAL (
                 SELECT st.balance, st.transaction_date, st.uploaded_at,
                        (SELECT COUNT(*) FROM {$this->tableSoa} c WHERE c.bank_account_id = ba.bank_account_id AND c.upload_batch_id = st.upload_batch_id) AS txn_count
                 FROM {$this->tableSoa} st
                 WHERE st.bank_account_id = ba.bank_account_id AND st.balance IS NOT NULL
                   AND st.upload_batch_id = (
                       SELECT s2.upload_batch_id FROM {$this->tableSoa} s2
                       WHERE s2.bank_account_id = ba.bank_account_id AND s2.upload_batch_id IS NOT NULL
                       ORDER BY s2.soa_transaction_id DESC LIMIT 1
                   )
                 ORDER BY st.soa_transaction_id ASC LIMIT 1
             ) soa ON TRUE
             WHERE " . $this->filter($params) . '
             ORDER BY ba.bank_name, ba.account_name',
            'DB'
        ) ?: [];

        return $this->ok($rows);
    }

    public function getBookBalances(array $params): string
    {
        $accounts = App\ExecuteRowsAssociative(
            "SELECT ba.bank_account_id, ba.account_name, ba.account_number, ba.bank_name,
                    COALESCE(sl.account_code, ba.account_code) AS gl_code
             FROM {$this->tableBank} ba
             LEFT JOIN fims.chart_of_accounts sl ON sl.account_id = ba.sl_code
             WHERE " . $this->filter($params) . '
             ORDER BY ba.bank_name, ba.account_name',
            'DB'
        ) ?: [];
        $asOf = date('Y-m-d');
        $recon = new BankReconciliationService();
        foreach ($accounts as &$a) {
            $res = json_decode((string) $recon->getBookBalance((int) $a['bank_account_id'], $asOf), true);
            $a['book_balance'] = $res['data']['book_balance'] ?? null;
            $a['as_of'] = $asOf;
        }
        unset($a);

        return $this->ok($accounts);
    }
}
