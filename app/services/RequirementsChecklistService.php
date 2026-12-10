<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Requirements Checklist items (fims.requirements_checklist_items — 01 - table/63): the Memo Request form's
 * "Requirements Checklist" (app/pages/form/budget-allocation-form.php) and its read-only mirror on the
 * Process/View modal (app/pages/readone/memo-process-readone.php). One flat, numbered list per doc_type
 * (CBA / RFA / LAA today — see DOC_TYPES), admin-editable instead of hand-kept JS arrays.
 *
 * item_key is the stable id a saved checklist's ticks key off ({item_key: {original, photocopy, fmd_check}}) —
 * save() never changes it on an existing row; retiring (status = INACTIVE) is the only way to remove an item,
 * so a request that already ticked it keeps showing that tick.
 */
class RequirementsChecklistService
{
    private string $table = 'fims.requirements_checklist_items';

    public const DOC_TYPES = ['CBA', 'RFA', 'LAA'];
    public const STATUSES = ['ACTIVE', 'INACTIVE'];

    private function str(mixed $v): string
    {
        return App\QuotedValue((string) $v, DataType::STRING, 'DB');
    }

    /**
     * Every item for one doc_type (active and inactive — the admin page shows both; the form/modal filter to
     * ACTIVE themselves), ordered the same way the list is shown.
     */
    public function fetchAll(string $docType = ''): array
    {
        try {
            $where = ['1=1'];
            if ($docType !== '') {
                $where[] = 'doc_type = ' . $this->str($docType);
            }
            $rows = App\ExecuteRows(
                "SELECT requirements_checklist_item_id, doc_type, item_key, label, sort_order, status, updated_at
                 FROM {$this->table} WHERE " . implode(' AND ', $where) . ' ORDER BY doc_type, sort_order, requirements_checklist_item_id',
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Exception $e) {
            App\LogError('RequirementsChecklistService::fetchAll ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the requirements checklist.'];
        }
    }

    /**
     * Add ($id null) or update a checklist item: label, sort_order, status. doc_type and item_key are set once,
     * on add, and never change afterward (item_key is what a saved checklist's ticks are keyed by).
     */
    public function save(?int $id, array $body, int $userId = 0): array
    {
        try {
            $label = trim((string) ($body['label'] ?? ''));
            $st = strtoupper(trim((string) ($body['status'] ?? 'ACTIVE')));
            if ($label === '') {
                return ['success' => false, 'message' => 'Enter the requirement text.'];
            }
            if (!in_array($st, self::STATUSES, true)) {
                return ['success' => false, 'message' => 'status must be ACTIVE or INACTIVE.'];
            }
            $by = $userId > 0 ? $userId : null;

            if ($id === null) {
                $docType = strtoupper(trim((string) ($body['doc_type'] ?? '')));
                $itemKey = trim((string) ($body['item_key'] ?? ''));
                if (!in_array($docType, self::DOC_TYPES, true)) {
                    return ['success' => false, 'message' => 'doc_type must be one of: ' . implode(', ', self::DOC_TYPES) . '.'];
                }
                if ($itemKey === '') {
                    $itemKey = (string) ((int) App\ExecuteScalar(
                        "SELECT COALESCE(MAX(item_key::int), 0) FROM {$this->table} WHERE doc_type = " . $this->str($docType) . " AND item_key ~ '^[0-9]+$'",
                        'DB'
                    ) + 1);
                }
                $exists = App\ExecuteScalar(
                    "SELECT 1 FROM {$this->table} WHERE doc_type = " . $this->str($docType) . ' AND item_key = ' . $this->str($itemKey),
                    'DB'
                );
                if ($exists) {
                    return ['success' => false, 'message' => "'{$itemKey}' already exists for {$docType}."];
                }
                $sort = (int) App\ExecuteScalar(
                    "SELECT COALESCE(MAX(sort_order), 0) + 10 FROM {$this->table} WHERE doc_type = " . $this->str($docType),
                    'DB'
                );
                App\Execute(
                    "INSERT INTO {$this->table} (doc_type, item_key, label, sort_order, status, updated_by)
                     VALUES (" . $this->str($docType) . ', ' . $this->str($itemKey) . ', ' . $this->str($label) . ", {$sort}, " . $this->str($st) . ', ' . ($by ?? 'NULL') . ')',
                    'DB'
                );

                return ['success' => true, 'message' => 'Requirement added.'];
            }

            if (!App\ExecuteScalar("SELECT 1 FROM {$this->table} WHERE requirements_checklist_item_id = {$id}", 'DB')) {
                return ['success' => false, 'message' => 'Requirement not found.'];
            }
            $sortSet = isset($body['sort_order']) && $body['sort_order'] !== '' ? ', sort_order = ' . (int) $body['sort_order'] : '';
            App\Execute(
                "UPDATE {$this->table} SET label = " . $this->str($label) . ', status = ' . $this->str($st) . $sortSet
                . ', updated_by = ' . ($by ?? 'NULL') . ", updated_at = CURRENT_TIMESTAMP WHERE requirements_checklist_item_id = {$id}",
                'DB'
            );

            return ['success' => true, 'message' => 'Requirement saved.'];
        } catch (\Exception $e) {
            App\LogError('RequirementsChecklistService::save ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to save the requirement.'];
        }
    }
}
