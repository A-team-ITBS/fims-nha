<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;

// The write of a responsibility center itself (the rc_id generator, the allowed columns) is the Responsibility Center service's — one place for it. It is in
// app/services, which api.php loads on its own; the require_once only makes this file safe to use wherever it is loaded from.
require_once __DIR__ . '/../services/ResponsibilityCenterService.php';

/**
 * DepartmentManagementService
 * Backs the custom UAC "Department Management" page (app/pages/department-management.php): creates and updates the offices it lists, directly, without going
 * through the PHPMaker-generated Add/Edit pages. The page shows ONE tree made of two tables:
 *
 *   fims.responsibility_code   the responsibility centers (agency, groups, departments, regional / district offices) — parent_rc_id builds the tree
 *   fims.rc_division_section   the Divisions and Sections, in one table (unit_type): a Division belongs to a responsibility center (rc_id), a Section to a
 *                              Division (parent_unit_id)
 *
 * A responsibility center is the Responsibility Center service's to write (rc_code, rc_name, office_type, parent_rc_id, status, source_document,
 * is_budget_holding_rc); this class is the page's guard for it — who may write (the "departments" permission the page has always used) and what a parent may be
 * (it exists, is not the office itself and is not one of its own descendants: that would be a loop in the tree) — and then hands the save over.
 * A Division / Section is saved here: it needs a parent that exists (of the right kind), a name, a code that FOLLOWS ITS PARENT'S CODE (<parent code>-NN, made
 * when left blank) and is unique, a status and a source document. Its type never changes once saved.
 *
 * The Add form can also send the Divisions (and their Sections) to create together with a new responsibility center (`divisions`: [{unit_name, unit_code?,
 * sections: [{unit_name, unit_code?}]}]) or the Sections to create together with a new Division (`sections`). Everything is checked before anything is written, and
 * if a write fails half-way what this request had already created is removed again, so a failed save leaves nothing behind.
 */
class DepartmentManagementService
{
    /**
     * the office types of a responsibility center (the Responsibility Center form's list). Division and Section are NOT among them — they are not rows of that
     * table any more.
     */
    private const OFFICE_TYPES = ['Agency', 'Group', 'Department', 'Regional', 'District'];
    private const STATUSES = ['Active', 'Inactive'];

    /**
     * The two types of fims.rc_division_section. 'parent' is the column that holds the parent: a Division's is a responsibility center (rc_id), a Section's is a
     * Division (parent_unit_id, another row of the same table). 'prefix' makes a new id (DIV-001, SEC-001 ...).
     */
    private const UNIT_TYPES = [
        'Division' => ['parent' => 'rc_id', 'parentLabel' => 'responsibility center', 'prefix' => 'DIV'],
        'Section' => ['parent' => 'parent_unit_id', 'parentLabel' => 'division', 'prefix' => 'SEC'],
    ];
    private const UNIT_CODE_LENGTH = 60;
    /** how many Divisions / Sections one Add form may send along with a new parent */
    private const MAX_NEW_DIVISIONS = 50;
    private const MAX_NEW_SECTIONS = 100;

    private string $table = 'fims.responsibility_code';
    private string $unitTable = 'fims.rc_division_section';

    private static function q($value): string
    {
        return App\QuotedValue((string) $value, App\DataType::STRING, 'DB');
    }

    /**
     * Checks a request for a responsibility center and returns the fields to save (the keys ResponsibilityCenterService takes). $excludeId is the office being
     * edited: it is left out of the "code already used" check and may not be its own parent or sit under one of its own descendants.
     */
    private function validateCommon(array $data, ?string $excludeId = null): array
    {
        $code = trim((string) ($data['rc_code'] ?? ''));
        if ($code === '') {
            throw new \InvalidArgumentException('RC code is required');
        }
        if (mb_strlen($code) > 30) {
            throw new \InvalidArgumentException('RC code must be 30 characters or fewer');
        }

        $name = trim((string) ($data['rc_name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Name is required');
        }
        if (mb_strlen($name) > 255) {
            throw new \InvalidArgumentException('Name must be 255 characters or fewer');
        }

        // rc_code is UNIQUE; compared without regard to case so "fmd" and "FMD" are not two offices
        $duplicateSql = "SELECT COUNT(*) FROM {$this->table} WHERE LOWER(rc_code) = LOWER(" . self::q($code) . ')';
        if ($excludeId !== null) {
            $duplicateSql .= ' AND rc_id <> ' . self::q($excludeId);
        }
        if ((int) App\ExecuteScalar($duplicateSql, 'DB') > 0) {
            throw new \InvalidArgumentException('An office with this RC code already exists');
        }

        $parentId = trim((string) ($data['parent_rc_id'] ?? ''));
        if ($parentId !== '') {
            if ($excludeId !== null && $parentId === $excludeId) {
                throw new \InvalidArgumentException('An office cannot be its own parent');
            }
            $parentExists = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} WHERE rc_id = " . self::q($parentId), 'DB');
            if ($parentExists === 0) {
                throw new \InvalidArgumentException('Selected parent office was not found');
            }
            if ($excludeId !== null) {
                // The chosen parent must not be one of this office's own descendants — that would make a loop in the tree. UNION (not UNION ALL) so a loop that is
                // already in the data cannot keep the query running.
                $isDescendant = (int) App\ExecuteScalar(
                    "WITH RECURSIVE descendants AS (
                        SELECT rc_id FROM {$this->table} WHERE parent_rc_id = " . self::q($excludeId) . "
                        UNION
                        SELECT c.rc_id FROM {$this->table} c
                        JOIN descendants d ON c.parent_rc_id = d.rc_id
                    )
                    SELECT COUNT(*) FROM descendants WHERE rc_id = " . self::q($parentId),
                    'DB'
                );
                if ($isDescendant > 0) {
                    throw new \InvalidArgumentException('Cannot set a sub-office as the parent — this would create a loop in the tree');
                }
            }
        }

        $officeType = trim((string) ($data['office_type'] ?? ''));
        if ($officeType !== '' && !in_array($officeType, self::OFFICE_TYPES, true)) {
            throw new \InvalidArgumentException('Invalid office type');
        }

        return [
            'rc_code' => $code,
            'rc_name' => $name,
            'parent_rc_id' => $parentId,           // '' = top level (ResponsibilityCenterService turns it into NULL)
            'office_type' => $officeType,          // '' = not set
            'status' => $this->cleanStatus($data),
            'source_document' => $this->cleanSourceDocument($data),   // '' = none
            'is_budget_holding_rc' => App\ConvertToBool($data['is_budget_holding_rc'] ?? false),
        ];
    }

    private function cleanStatus(array $data): string
    {
        $status = trim((string) ($data['status'] ?? ''));
        if ($status === '') {
            $status = 'Active';
        }
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid status');
        }
        return $status;
    }

    private function cleanSourceDocument(array $data): string
    {
        $sourceDocument = trim((string) ($data['source_document'] ?? ''));
        if (mb_strlen($sourceDocument) > 255) {
            throw new \InvalidArgumentException('Source document must be 255 characters or fewer');
        }
        return $sourceDocument;
    }

    // ───────────────────────── Responsibility centers ─────────────────────────

    public function createDepartment($data)
    {
        $createdUnits = [];
        $createdRc = null;
        try {
            if (!App\AllowAdd('departments')) {
                throw new \InvalidArgumentException('You do not have permission to add departments');
            }

            $data = is_array($data) ? $data : [];
            $fields = $this->validateCommon($data);
            // the Divisions (with their Sections) to create together with it — checked now, before anything is written
            $divisions = $this->cleanChildren($data['divisions'] ?? [], 'Division', $fields['rc_code']);

            $result = (new ResponsibilityCenterService())->create($fields);
            if (!($result['success'] ?? false)) {
                throw new \InvalidArgumentException($result['message'] ?? 'Could not create the office');
            }
            $createdRc = $result['data']['rc_id'] ?? null;

            $counts = ['divisions' => 0, 'sections' => 0];
            if ($divisions) {
                try {
                    $counts = $this->insertChildren('Division', (string) $createdRc, $divisions, $createdUnits);
                } catch (\Throwable $e) {
                    $this->undoCreated($createdUnits, $createdRc);
                    App\LogError('Error creating the divisions of a new department, rolled back: ' . $e->getMessage());
                    throw new \InvalidArgumentException('The divisions and sections could not be saved, so nothing was saved. Please try again.');
                }
            }

            $message = 'Department created successfully' . $this->childrenSummary($counts);
            return json_encode(['success' => true, 'message' => $message, 'rc_id' => $createdRc, 'divisions' => $counts['divisions'], 'sections' => $counts['sections']]);
        } catch (\InvalidArgumentException $e) {
            return json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Exception $e) {
            App\LogError('Error in DepartmentManagementService::createDepartment: ' . $e->getMessage());
            return json_encode(['success' => false, 'message' => 'Internal server error']);
        }
    }

    public function updateDepartment($rcId, $data)
    {
        try {
            if (!App\AllowEdit('departments')) {
                throw new \InvalidArgumentException('You do not have permission to edit departments');
            }
            $rcId = trim((string) $rcId);
            if ($rcId === '') {
                throw new \InvalidArgumentException('A valid department is required');
            }

            $exists = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} WHERE rc_id = " . self::q($rcId), 'DB');
            if ($exists === 0) {
                throw new \InvalidArgumentException('Department not found');
            }

            $fields = $this->validateCommon(is_array($data) ? $data : [], $rcId);

            $result = (new ResponsibilityCenterService())->update($rcId, $fields);
            if (!($result['success'] ?? false)) {
                throw new \InvalidArgumentException($result['message'] ?? 'Could not update the office');
            }

            return json_encode(['success' => true, 'message' => 'Department updated successfully']);
        } catch (\InvalidArgumentException $e) {
            return json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Exception $e) {
            App\LogError('Error in DepartmentManagementService::updateDepartment: ' . $e->getMessage());
            return json_encode(['success' => false, 'message' => 'Internal server error']);
        }
    }

    // ───────────────────────── Divisions and Sections (one table, unit_type) ─────────────────────────

    /** does the parent a unit of this type needs exist? (a Division's: a responsibility center; a Section's: a Division) */
    private function parentExists(string $type, string $parentId): bool
    {
        if ($type === 'Division') {
            return (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->table} WHERE rc_id = " . self::q($parentId), 'DB') > 0;
        }
        return (int) App\ExecuteScalar(
            "SELECT COUNT(*) FROM {$this->unitTable} WHERE unit_type = 'Division' AND unit_id = " . self::q($parentId),
            'DB'
        ) > 0;
    }

    /**
     * The code a new Division / Section gets: its parent's code, a dash and the next free two-digit number among the parent's children
     * (35-074-0000000-031 -> 35-074-0000000-031-01, -02 ...). Skips a number already taken anywhere in the table (the code is unique).
     */
    private function nextCode(string $type, string $parentId, array $reserved = []): string
    {
        $parentCol = self::UNIT_TYPES[$type]['parent'];
        $parentCode = (string) ($type === 'Division'
            ? App\ExecuteScalar("SELECT rc_code FROM {$this->table} WHERE rc_id = " . self::q($parentId), 'DB')
            : App\ExecuteScalar("SELECT unit_code FROM {$this->unitTable} WHERE unit_id = " . self::q($parentId), 'DB'));
        $rows = App\ExecuteRows("SELECT unit_code AS code FROM {$this->unitTable} WHERE {$parentCol} = " . self::q($parentId), 'DB') ?: [];
        $max = 0;
        $prefix = $parentCode . '-';
        foreach ($rows as $r) {
            $c = (string) ($r['code'] ?? '');
            if (strncmp($c, $prefix, strlen($prefix)) === 0 && ctype_digit(substr($c, strlen($prefix)))) {
                $max = max($max, (int) substr($c, strlen($prefix)));
            }
        }
        do {
            $max++;
            $code = $prefix . str_pad((string) $max, 2, '0', STR_PAD_LEFT);
            $taken = (int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->unitTable} WHERE LOWER(unit_code) = LOWER(" . self::q($code) . ')', 'DB');
        } while ($taken > 0 || in_array(strtolower($code), $reserved, true));   // $reserved: codes typed for other rows of the same batch
        return $code;
    }

    private function nextUnitId(string $type): string
    {
        $prefix = self::UNIT_TYPES[$type]['prefix'];
        $skip = strlen($prefix) + 2;   // "DIV-" is 4 characters, so the number starts at the 5th
        $next = (int) App\ExecuteScalar(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(unit_id FROM {$skip}) AS INTEGER)), 0) + 1
               FROM {$this->unitTable} WHERE unit_id ~ '^{$prefix}-[0-9]+$'",
            'DB'
        );
        return $prefix . '-' . str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Checks a Division / Section request of the given type and returns [parent id, code, name, status, source document]. The parent comes in the type's own field
     * ($data['rc_id'] for a Division, $data['parent_unit_id'] for a Section). $excludeId is the row being edited (left out of the "code already used" check); an
     * edit always carries the code, a create (no $excludeId) may leave it blank to have one made from the parent's.
     */
    private function validateUnit(string $type, array $data, ?string $excludeId): array
    {
        $t = self::UNIT_TYPES[$type];
        $parentId = trim((string) ($data[$t['parent']] ?? ''));
        if ($parentId === '') {
            throw new \InvalidArgumentException("A {$type} needs the {$t['parentLabel']} it belongs to");
        }
        if (!$this->parentExists($type, $parentId)) {
            throw new \InvalidArgumentException("Selected {$t['parentLabel']} was not found");
        }

        $name = trim((string) ($data['unit_name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Name is required');
        }
        if (mb_strlen($name) > 255) {
            throw new \InvalidArgumentException('Name must be 255 characters or fewer');
        }

        $code = trim((string) ($data['unit_code'] ?? ''));
        if ($code === '') {
            if ($excludeId !== null) {
                throw new \InvalidArgumentException('Code is required');
            }
            $code = $this->nextCode($type, $parentId);
        }
        if (mb_strlen($code) > self::UNIT_CODE_LENGTH) {
            throw new \InvalidArgumentException('Code must be ' . self::UNIT_CODE_LENGTH . ' characters or fewer');
        }
        // unique across Divisions AND Sections (one table)
        $duplicateSql = "SELECT COUNT(*) FROM {$this->unitTable} WHERE LOWER(unit_code) = LOWER(" . self::q($code) . ')';
        if ($excludeId !== null) {
            $duplicateSql .= ' AND unit_id <> ' . self::q($excludeId);
        }
        if ((int) App\ExecuteScalar($duplicateSql, 'DB') > 0) {
            throw new \InvalidArgumentException('A division or section with this code already exists');
        }

        return [$parentId, $code, $name, $this->cleanStatus($data), $this->cleanSourceDocument($data)];
    }

    /** writes one Division / Section row (its parent already checked) and returns [id, code]; a blank code is made from the parent's */
    private function insertUnit(string $type, string $parentId, string $code, string $name, string $status, string $sourceDocument, array $reserved = []): array
    {
        $parentCol = self::UNIT_TYPES[$type]['parent'];
        if ($code === '') {
            $code = $this->nextCode($type, $parentId, $reserved);
        }
        $id = $this->nextUnitId($type);
        App\Execute(
            "INSERT INTO {$this->unitTable} (unit_id, unit_type, {$parentCol}, unit_code, unit_name, status, source_document) VALUES ("
            . self::q($id) . ', ' . self::q($type) . ', ' . self::q($parentId) . ', ' . self::q($code) . ', ' . self::q($name) . ', ' . self::q($status) . ', '
            . ($sourceDocument === '' ? 'NULL' : self::q($sourceDocument)) . ')',
            'DB'
        );
        return [$id, $code];
    }

    /**
     * Checks the Divisions (or Sections) a form sends along with a new parent and returns them as [['name', 'code', 'sections' => [...]], ...]. A row with neither a
     * name nor a code is an empty row of the form and is skipped; every other row needs a name. A typed code must be free in the table and not typed twice in the
     * batch (a blank one is made from its parent's code when the row is written). $what is 'Division' (rows that may carry Sections) or 'Section'.
     * $parentCode is only used to word the messages — the parent itself does not exist yet.
     */
    private function cleanChildren($list, string $what, string $parentCode = '', array &$typed = [], string $where = ''): array
    {
        if ($list === null || $list === '' || $list === []) {
            return [];
        }
        if (!is_array($list)) {
            throw new \InvalidArgumentException("The {$what}s must be a list");
        }
        $max = $what === 'Division' ? self::MAX_NEW_DIVISIONS : self::MAX_NEW_SECTIONS;
        if (count($list) > $max) {
            throw new \InvalidArgumentException("At most {$max} " . strtolower($what) . 's can be added at once');
        }
        $out = [];
        $n = 0;
        foreach ($list as $row) {
            $n++;
            $row = is_array($row) ? $row : [];
            $name = trim((string) ($row['unit_name'] ?? ''));
            $code = trim((string) ($row['unit_code'] ?? ''));
            $sections = $what === 'Division' ? ($row['sections'] ?? []) : [];
            $hasSections = is_array($sections) && count(array_filter($sections, fn ($s) => is_array($s) && (trim((string) ($s['unit_name'] ?? '')) !== '' || trim((string) ($s['unit_code'] ?? '')) !== ''))) > 0;
            if ($name === '' && $code === '' && !$hasSections) {
                continue;   // an empty row of the form
            }
            $label = $where . "{$what} {$n}";
            if ($name === '') {
                throw new \InvalidArgumentException("{$label}: Name is required");
            }
            if (mb_strlen($name) > 255) {
                throw new \InvalidArgumentException("{$label}: Name must be 255 characters or fewer");
            }
            if ($code !== '') {
                if (mb_strlen($code) > self::UNIT_CODE_LENGTH) {
                    throw new \InvalidArgumentException("{$label}: Code must be " . self::UNIT_CODE_LENGTH . ' characters or fewer');
                }
                $lower = strtolower($code);
                if (in_array($lower, $typed, true)) {
                    throw new \InvalidArgumentException("{$label}: the code {$code} is typed twice");
                }
                if ((int) App\ExecuteScalar("SELECT COUNT(*) FROM {$this->unitTable} WHERE LOWER(unit_code) = " . self::q($lower), 'DB') > 0) {
                    throw new \InvalidArgumentException("{$label}: a division or section with the code {$code} already exists");
                }
                $typed[] = $lower;
            }
            $item = ['name' => $name, 'code' => $code, 'sections' => []];
            if ($what === 'Division') {
                $item['sections'] = $this->cleanChildren($sections, 'Section', $parentCode, $typed, "{$label}, ");
            }
            $out[] = $item;
        }
        return $out;
    }

    /** all the typed codes of a cleaned batch (so a code made for one row never takes one typed for another) */
    private function typedCodes(array $items): array
    {
        $codes = [];
        foreach ($items as $it) {
            if ($it['code'] !== '') {
                $codes[] = strtolower($it['code']);
            }
            foreach ($it['sections'] as $sec) {
                if ($sec['code'] !== '') {
                    $codes[] = strtolower($sec['code']);
                }
            }
        }
        return $codes;
    }

    /**
     * Writes a cleaned batch under a parent that now exists: $type 'Division' -> the divisions of responsibility center $parentId and their sections, 'Section' -> the
     * sections of division $parentId. Appends every id it wrote to $created (so a failure can be undone) and returns the counts.
     */
    private function insertChildren(string $type, string $parentId, array $items, array &$created): array
    {
        $reserved = $this->typedCodes($items);
        $counts = ['divisions' => 0, 'sections' => 0];
        foreach ($items as $it) {
            [$id] = $this->insertUnit($type, $parentId, $it['code'], $it['name'], 'Active', '', $reserved);
            $created[] = $id;
            $counts[$type === 'Division' ? 'divisions' : 'sections']++;
            foreach ($it['sections'] as $sec) {
                [$secId] = $this->insertUnit('Section', $id, $sec['code'], $sec['name'], 'Active', '', $reserved);
                $created[] = $secId;
                $counts['sections']++;
            }
        }
        return $counts;
    }

    /** removes what a failed request had already written: its sections first (they hang from its divisions), then the divisions, then the new office itself */
    private function undoCreated(array $unitIds, ?string $rcId): void
    {
        try {
            foreach (array_reverse($unitIds) as $uid) {
                App\Execute("DELETE FROM {$this->unitTable} WHERE unit_id = " . self::q($uid), 'DB');
            }
            if ($rcId !== null && $rcId !== '') {
                App\Execute("DELETE FROM {$this->table} WHERE rc_id = " . self::q($rcId), 'DB');
            }
        } catch (\Throwable $e) {
            App\LogError('Could not undo a partly saved department: ' . $e->getMessage());
        }
    }

    private function childrenSummary(array $counts): string
    {
        $parts = [];
        if ($counts['divisions'] > 0) {
            $parts[] = $counts['divisions'] . ($counts['divisions'] === 1 ? ' division' : ' divisions');
        }
        if ($counts['sections'] > 0) {
            $parts[] = $counts['sections'] . ($counts['sections'] === 1 ? ' section' : ' sections');
        }
        return $parts ? ' with ' . implode(' and ', $parts) : '';
    }

    /**
     * A Division or a Section: the body's `unit_type` says which (it has to be one of the two). A Division may come with `sections` — [{unit_name, unit_code?}] —
     * created under it in the same save.
     */
    public function createUnit($data)
    {
        $type = is_array($data) ? trim((string) ($data['unit_type'] ?? '')) : '';
        $created = [];
        try {
            if (!App\AllowAdd('departments')) {
                throw new \InvalidArgumentException('You do not have permission to add a division or section');
            }
            if (!isset(self::UNIT_TYPES[$type])) {
                throw new \InvalidArgumentException('The type must be Division or Section');
            }
            [$parentId, $code, $name, $status, $sourceDocument] = $this->validateUnit($type, $data, null);
            $typed = [strtolower($code)];   // (validateUnit has made one if it was left blank)
            // a Division's Sections, checked now (a typed code may not repeat this division's own)
            $sections = $type === 'Division' ? $this->cleanChildren($data['sections'] ?? [], 'Section', $code, $typed) : [];

            [$id, $code] = $this->insertUnit($type, $parentId, $code, $name, $status, $sourceDocument);
            $created[] = $id;
            $counts = ['divisions' => 0, 'sections' => 0];
            if ($sections) {
                try {
                    $counts = $this->insertChildren('Section', $id, $sections, $created);
                } catch (\Throwable $e) {
                    $this->undoCreated($created, null);
                    App\LogError('Error creating the sections of a new division, rolled back: ' . $e->getMessage());
                    throw new \InvalidArgumentException('The sections could not be saved, so nothing was saved. Please try again.');
                }
            }

            $message = "{$type} created successfully" . ($counts['sections'] > 0 ? ' with ' . $counts['sections'] . ($counts['sections'] === 1 ? ' section' : ' sections') : '');
            return json_encode(['success' => true, 'message' => $message, 'id' => $id, 'code' => $code, 'sections' => $counts['sections']]);
        } catch (\InvalidArgumentException $e) {
            return json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Exception $e) {
            App\LogError('Error in DepartmentManagementService::createUnit: ' . $e->getMessage());
            return json_encode(['success' => false, 'message' => 'Internal server error']);
        }
    }

    /** the type of a saved row never changes: a body that names another one is refused */
    public function updateUnit($id, $data)
    {
        try {
            if (!App\AllowEdit('departments')) {
                throw new \InvalidArgumentException('You do not have permission to edit a division or section');
            }
            $id = trim((string) $id);
            if ($id === '') {
                throw new \InvalidArgumentException('A valid division or section is required');
            }
            $type = (string) App\ExecuteScalar("SELECT unit_type FROM {$this->unitTable} WHERE unit_id = " . self::q($id), 'DB');
            if (!isset(self::UNIT_TYPES[$type])) {
                throw new \InvalidArgumentException('Division or section not found');
            }
            $data = is_array($data) ? $data : [];
            $asked = trim((string) ($data['unit_type'] ?? ''));
            if ($asked !== '' && $asked !== $type) {
                throw new \InvalidArgumentException("A {$type} cannot be changed into a {$asked}");
            }
            $parentCol = self::UNIT_TYPES[$type]['parent'];
            [$parentId, $code, $name, $status, $sourceDocument] = $this->validateUnit($type, $data, $id);

            App\Execute(
                "UPDATE {$this->unitTable} SET {$parentCol} = " . self::q($parentId) . ', unit_code = ' . self::q($code) . ', unit_name = ' . self::q($name)
                . ', status = ' . self::q($status) . ', source_document = ' . ($sourceDocument === '' ? 'NULL' : self::q($sourceDocument))
                . ' WHERE unit_id = ' . self::q($id),
                'DB'
            );

            return json_encode(['success' => true, 'message' => "{$type} updated successfully"]);
        } catch (\InvalidArgumentException $e) {
            return json_encode(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Exception $e) {
            App\LogError('Error in DepartmentManagementService::updateUnit: ' . $e->getMessage());
            return json_encode(['success' => false, 'message' => 'Internal server error']);
        }
    }
}
