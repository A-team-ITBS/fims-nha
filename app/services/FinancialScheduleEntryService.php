<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Financial Schedule Entries (fims.financial_schedule_entries) — the manually-typed rows behind a
 * Financial Schedule Format whose source_type is 'manual' (an account with no live DB source, e.g.
 * Loans Receivable-LGU, its Allowance for Impairment, Due from NGO/CSO). Replaces the offline Excel
 * working papers directly: the "Financial Schedule Manual Entries" page (app/pages/financial-schedule-
 * entries-page.php) is a grid over this table, whose columns are whatever the account's format defines.
 *
 * Rows are snapshotted per (account, as-of date) — these working papers are prepared periodically, not
 * derived from live postings — so FinancialScheduleService::schedule() reads the snapshot on or before
 * the requested as-of date, same convention as everywhere else in this report.
 */
class FinancialScheduleEntryService
{
    private string $table = 'fims.financial_schedule_entries';

    private function db()
    {
        return App\Conn('DB');
    }

    private function q($value): string
    {
        return App\QuotedValue($value, DataType::STRING, 'DB');
    }

    /* ── Read ─────────────────────────────────────────────────────────── */

    /** The as-of dates a manual snapshot exists for, newest first (lets the entries page offer a picker). */
    public function snapshotDates(string $accountCode): array
    {
        return array_column(
            App\ExecuteRows(
                'SELECT DISTINCT as_of_date FROM ' . $this->table . ' WHERE account_code = ' . $this->q($accountCode) . ' AND deleted_at IS NULL ORDER BY as_of_date DESC',
                'DB'
            ) ?: [],
            'as_of_date'
        );
    }

    /** Every row of one account's latest snapshot on or before $asOf (empty if none exists yet), for the entries-page grid. */
    public function listEntries(string $accountCode, string $asOf): array
    {
        $snap = App\ExecuteScalar(
            'SELECT MAX(as_of_date) FROM ' . $this->table . ' WHERE account_code = ' . $this->q($accountCode) . ' AND as_of_date <= ' . $this->q($asOf) . ' AND deleted_at IS NULL',
            'DB'
        );
        if (!$snap) {
            return [];
        }
        $rows = App\ExecuteRows(
            'SELECT * FROM ' . $this->table . ' WHERE account_code = ' . $this->q($accountCode) . ' AND as_of_date = ' . $this->q((string) $snap) . "
               AND deleted_at IS NULL ORDER BY section_key NULLS FIRST, sort_order, entry_id",
            'DB'
        ) ?: [];

        return array_map([$this, 'decodeRow'], $rows);
    }

    /** Same, but for a specific as_of_date the entries page is editing (does not fall back to the nearest prior snapshot). */
    public function listForSnapshot(string $accountCode, string $asOf): array
    {
        $rows = App\ExecuteRows(
            'SELECT * FROM ' . $this->table . ' WHERE account_code = ' . $this->q($accountCode) . ' AND as_of_date = ' . $this->q($asOf) . '
               AND deleted_at IS NULL ORDER BY section_key NULLS FIRST, sort_order, entry_id',
            'DB'
        ) ?: [];

        return array_map([$this, 'decodeRow'], $rows);
    }

    private function decodeRow(array $r): array
    {
        $d = json_decode((string) $r['row_data'], true);

        return [
            'entry_id'    => (int) $r['entry_id'],
            'account_code' => $r['account_code'],
            'as_of_date'  => $r['as_of_date'],
            'section_key' => $r['section_key'],
            'group_label' => $r['group_label'],
            'subgroup_label' => $r['subgroup_label'],
            'row_data'    => is_array($d) ? $d : [],
            'sort_order'  => (int) $r['sort_order'],
        ];
    }

    /* ── Write ────────────────────────────────────────────────────────── */

    public function create(array $in): array
    {
        $d = $this->sanitize($in);
        if ($d === null) {
            return ['success' => false, 'message' => 'Choose an account and an as-of date.'];
        }
        $id = $this->db()->executeQuery(
            'INSERT INTO ' . $this->table . '
                (account_code, as_of_date, section_key, group_label, subgroup_label, row_data, sort_order)
             VALUES (:account_code, :as_of_date, :section_key, :group_label, :subgroup_label, CAST(:row_data AS jsonb), :sort_order)
             RETURNING entry_id',
            $this->bind($d)
        )->fetchOne();

        return ['success' => true, 'entry_id' => (int) $id];
    }

    public function update(int $id, array $in): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Row not found.'];
        }
        $d = $this->sanitize($in);
        if ($d === null) {
            return ['success' => false, 'message' => 'Choose an account and an as-of date.'];
        }
        $params = $this->bind($d);
        $params['id'] = $id;
        $this->db()->executeStatement(
            'UPDATE ' . $this->table . ' SET
                account_code = :account_code, as_of_date = :as_of_date, section_key = :section_key,
                group_label = :group_label, subgroup_label = :subgroup_label, row_data = CAST(:row_data AS jsonb),
                sort_order = :sort_order, updated_at = now()
             WHERE entry_id = :id',
            $params
        );

        return ['success' => true, 'entry_id' => $id];
    }

    public function delete(int $id): array
    {
        if (!$this->exists($id)) {
            return ['success' => false, 'message' => 'Row not found.'];
        }
        $this->db()->executeStatement('UPDATE ' . $this->table . ' SET deleted_at = now() WHERE entry_id = :id', ['id' => $id]);

        return ['success' => true];
    }

    private function exists(int $id): bool
    {
        return (bool) App\ExecuteScalar('SELECT 1 FROM ' . $this->table . ' WHERE entry_id = ' . $id . ' AND deleted_at IS NULL', 'DB');
    }

    private function sanitize(array $in): ?array
    {
        $accountCode = trim((string) ($in['account_code'] ?? ''));
        $asOf        = trim((string) ($in['as_of_date'] ?? ''));
        if ($accountCode === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
            return null;
        }
        $rowData = [];
        foreach ((array) ($in['row_data'] ?? []) as $k => $v) {
            $rowData[(string) $k] = $v;
        }

        return [
            'account_code' => $accountCode,
            'as_of_date'   => $asOf,
            'section_key'  => trim((string) ($in['section_key'] ?? '')) ?: null,
            'group_label'  => trim((string) ($in['group_label'] ?? '')),
            'subgroup_label' => trim((string) ($in['subgroup_label'] ?? '')) ?: null,
            'row_data'     => $rowData,
            'sort_order'   => (int) ($in['sort_order'] ?? 0),
        ];
    }

    private function bind(array $d): array
    {
        return [
            'account_code' => $d['account_code'],
            'as_of_date'   => $d['as_of_date'],
            'section_key'  => $d['section_key'],
            'group_label'  => $d['group_label'],
            'subgroup_label' => $d['subgroup_label'],
            'row_data'     => json_encode($d['row_data']),
            'sort_order'   => $d['sort_order'],
        ];
    }
}
