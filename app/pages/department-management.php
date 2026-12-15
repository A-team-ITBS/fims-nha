<?php
/**
 * UAC - Department Management
 * Lists the offices of the agency as a PARENT TREE: the Responsibility Center list (fims.responsibility_code, NOT uac.departments any more), and under it the
 * Divisions and Sections (fims.rc_division_section — ONE table of their own, told apart by unit_type: a Division belongs to a responsibility center, a Section to
 * a Division). Each office sits under the one it reports to and a row with offices under it expands / collapses. An administrator manages them here directly:
 * code, name, office type, parent, budget-holding flag, status and source document.
 *
 * The tree
 *   - The rows come ordered parent-first (depth-first, siblings by code), so a child always follows its parent; the page's script shows a row only when every
 *     office above it is open. The top level (no parent) is open when the page loads, so you see the agency and the offices directly under it; the chevron (or a
 *     click on the name) opens one, "Expand all" / "Collapse all" the whole tree. What is open is remembered for the session, so the tree is still open after a save.
 *   - The search looks at the name, code, type and status of every office and shows what matches WITH the offices above it, so a match is never left hanging
 *     with no parent to place it. The Type filter narrows the list to one office type the same way; the rows on show are cut into pages (10 / 25 / 50 / 100).
 *   - The page is built from the shared design kit (_shared/css/nha-fims.css): page banner, KPI cards, filter bar, tree table, pager and the nha-fm-* form modal.
 *   - Add Department is a top-level office unless its parent is picked; the "+" on a row adds an office UNDER that row (its parent already picked). The Add form
 *     starts with WHAT is added — a Department / Office, a Division or a Section — and that decides WHICH table the new row goes to: a Division and a Section are
 *     saved to fims.rc_division_section (a Division's parent is a responsibility center, a Section's is a Division), an office to fims.responsibility_code. A
 *     Division's / Section's code follows its parent's code (<parent code>-NN) — left blank, it is made.
 *   - A new Department / Office can be saved WITH its Divisions, and each of those with its Sections (the "Divisions" block of the form); a new Division can be saved
 *     with its Sections. The server checks all of it first and saves it together, or not at all.
 *   - An office that is not reached from a top-level one (only possible if the data holds a parent loop) is still listed, as a top-level row, rather than lost.
 *
 * Saves go to /api/department-management/departments (responsibility centers) and /units (Divisions and Sections) (app/routes/department-management.php →
 * DepartmentManagementService): a responsibility center's parent may not be the office itself or one of its own sub-offices. A row's kind never changes by editing
 * it (moving it to another table is not offered). There is no Head / Office column any more — a responsibility center has neither.
 */
namespace PHPMaker2024\FIMS;

// the office types of a responsibility center (DepartmentManagementService::OFFICE_TYPES); Division and Section are kinds of their own, with their own table
$rcOfficeTypes = ['Agency', 'Group', 'Department', 'Regional', 'District'];

$rcToBool = function ($v) {
    return $v === true || $v === 1 || in_array(strtolower(trim((string) $v)), ['t', 'true', '1', 'y', 'yes'], true);
};

// ── Every office of the three tables, as one list of nodes. `key` is unique across them (ids are only unique inside a table): rc:… / div:… / sec:… ──
$rcRows = ExecuteRowsAssociative(
    "SELECT rc_id, rc_code, rc_name, parent_rc_id, office_type, status, source_document, is_budget_holding_rc
       FROM fims.responsibility_code",
    "DB"
) ?: [];
$unitRows = ExecuteRowsAssociative(
    "SELECT unit_id, unit_type, rc_id, parent_unit_id, unit_code, unit_name, status, source_document FROM fims.rc_division_section",
    "DB"
) ?: [];

$nodes = [];
foreach ($rcRows as $r) {
    $id = (string) $r['rc_id'];
    $pid = trim((string) ($r['parent_rc_id'] ?? ''));
    $nodes['rc:' . $id] = [
        'key' => 'rc:' . $id, 'kind' => 'rc', 'id' => $id,
        'code' => (string) ($r['rc_code'] ?? ''),
        'name' => (string) ($r['rc_name'] ?? ''),
        'type' => (string) ($r['office_type'] ?? ''),
        'status' => (string) ($r['status'] ?? ''),
        'source_document' => (string) ($r['source_document'] ?? ''),
        'budget' => $rcToBool($r['is_budget_holding_rc'] ?? false),
        'parent_id' => $pid,
        'parent_key' => $pid !== '' ? 'rc:' . $pid : '',
    ];
}
// a Division hangs from a responsibility center (rc_id), a Section from a Division (parent_unit_id)
foreach ($unitRows as $r) {
    $id = (string) $r['unit_id'];
    $isDivision = $r['unit_type'] === 'Division';
    $pid = (string) ($isDivision ? $r['rc_id'] : $r['parent_unit_id']);
    $key = ($isDivision ? 'div:' : 'sec:') . $id;
    $nodes[$key] = [
        'key' => $key, 'kind' => $isDivision ? 'division' : 'section', 'id' => $id,
        'code' => (string) ($r['unit_code'] ?? ''),
        'name' => (string) ($r['unit_name'] ?? ''),
        'type' => $isDivision ? 'Division' : 'Section',
        'status' => (string) ($r['status'] ?? ''),
        'source_document' => (string) ($r['source_document'] ?? ''),
        'budget' => false,
        'parent_id' => $pid,
        'parent_key' => ($isDivision ? 'rc:' : 'div:') . $pid,
    ];
}

// ── The tree: parents first, siblings by code ──
$rcSort = function ($a, $b) {
    $c = strnatcasecmp($a['code'], $b['code']);
    return $c !== 0 ? $c : strnatcasecmp($a['name'], $b['name']);
};
$rcChildren = [];
$rcRoots = [];
foreach ($nodes as $k => $n) {
    if ($n['parent_key'] !== '' && isset($nodes[$n['parent_key']])) {
        $rcChildren[$n['parent_key']][] = $n;
    } else {
        $rcRoots[] = $n;      // no parent (the agency itself)
    }
}
usort($rcRoots, $rcSort);
foreach ($rcChildren as $pk => $list) {
    usort($list, $rcSort);
    $rcChildren[$pk] = $list;
}

// depth-first: [row, depth, number of offices directly under it]. `$rcSeen` keeps a parent loop in the data from walking forever.
$rcFlat = [];
$rcSeen = [];
$rcWalk = function (array $node, int $depth) use (&$rcWalk, &$rcFlat, &$rcSeen, $rcChildren) {
    if (isset($rcSeen[$node['key']])) {
        return;
    }
    $rcSeen[$node['key']] = true;
    $kids = $rcChildren[$node['key']] ?? [];
    $rcFlat[] = ['row' => $node, 'depth' => $depth, 'kids' => count($kids)];
    foreach ($kids as $kid) {
        $rcWalk($kid, $depth + 1);
    }
};
foreach ($rcRoots as $root) {
    $rcWalk($root, 0);
}
// offices only reachable through a parent loop: listed as top-level rows (each once) instead of vanishing
$rcLeft = array_filter($nodes, fn ($n) => !isset($rcSeen[$n['key']]));
uasort($rcLeft, $rcSort);
foreach ($rcLeft as $n) {
    $rcWalk($n, 0);
}
$rcOrder = [];
foreach ($rcFlat as $f) {
    $nodes[$f['row']['key']]['depth'] = $f['depth'];
    $rcOrder[] = $f['row']['key'];
}

// ── Key metrics ──
$totalDepartments = count($nodes);
$activeDepartments = count(array_filter($nodes, fn ($n) => strcasecmp($n['status'], 'Active') === 0));
$mainDepartments = count(array_filter($rcFlat, fn ($f) => $f['depth'] === 0));
$budgetUnits = count(array_filter($nodes, fn ($n) => $n['budget']));

// the Type filter: the types that exist (with how many of each), in the order an office tree reads — a blank type goes last as "(No type)"
$typeCounts = [];
foreach ($nodes as $n) {
    $t = (string) $n['type'];
    $typeCounts[$t] = ($typeCounts[$t] ?? 0) + 1;
}
$typeRank = array_flip(['Agency', 'Group', 'Department', 'Regional', 'District', 'Division', 'Section']);
uksort($typeCounts, function ($a, $b) use ($typeRank) {
    if ($a === '' || $b === '') return $a === '' ? ($b === '' ? 0 : 1) : -1;
    return (($typeRank[$a] ?? 99) <=> ($typeRank[$b] ?? 99)) ?: strcasecmp($a, $b);
});

// the data the page's script reads (escaped for a <script> block): every office by key, and the keys in tree order
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$nodesJson = json_encode($nodes, $jsonFlags);
$orderJson = json_encode($rcOrder, $jsonFlags);

// ── Permission checks ──
$canAddDepartment = AllowAdd("departments");
$canEditDepartment = AllowEdit("departments");
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<style>
/* The page is styled by _shared/css/nha-fims.css: app-page-header, nha-summary / nha-sc, nha-filters, nha-tbl nha-tree (the caret and the indent by depth), nha-bdg,
   nha-pag-*, and the form modal (nha-fm-*). Only what is specific to this page is here. */
/* the kit's caret is placed for a two-line cell (top: 2px); these rows are one line with 32px action buttons, so the caret is centred on the row and a little inside the cell */
#dm-root .nha-tree .nha-tree-name { padding-left: calc(var(--d, 0) * 16px + 30px); }
#dm-root .nha-tree .nha-tree-caret { left: calc(var(--d, 0) * 16px + 8px); top: 50%; margin-top: -7px; }
/* an office shown only because a match is under it (a search / Type filter) is dimmed — no shared class for "context row" */
#dm-root .nha-tree tr.dept-context > td:not(:last-child) { opacity: .55; }
/* with a Type filter nothing opens, so a parent row is not clickable */
#dm-root .nha-tree.dept-typed .nha-tree-row { cursor: default; }
/* the row just saved flashes after the reload so it is easy to find */
#dm-root .nha-tree tr.dept-focus > td { animation: dm-focus 2.4s ease-out; }
@keyframes dm-focus { 0% { background-color: var(--amber-bg); } 100% { background-color: transparent; } }
/* the Add form's block of Divisions (each with its Sections) saved with a new office: a bordered card per division, its sections indented under it */
#dm-root .dm-units-hint { margin-bottom: 12px; }
#dm-root .dm-unit-division { border: 1px solid var(--bdr); border-radius: var(--rs); padding: 12px 14px 4px; margin-bottom: 12px; background: var(--surf); }
#dm-root .dm-unit-sections { margin: 0 0 8px 20px; padding-left: 14px; border-left: 2px solid var(--navy-bdr); }
#dm-root .dm-unit-row { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr) auto; gap: 0 12px; align-items: end; }
#dm-root .dm-unit-row .nha-icon-btn { width: 36px; height: 36px; margin-bottom: 14px; }
</style>

<div id="dm-root" class="nha-root">

    <!-- ── PAGE BANNER ── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Department Management</h1>
            <p class="app-page-subtitle">Responsibility centers, divisions and sections — the office tree</p>
        </div>
        <div class="app-page-header-actions">
            <button type="button" class="nha-btn-hdr" id="expandAllDepartmentsBtn" title="Open every office that has offices under it">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                Expand all
            </button>
            <button type="button" class="nha-btn-hdr" id="collapseAllDepartmentsBtn" title="Close the tree down to its top level">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                Collapse all
            </button>
            <?php if ($canAddDepartment): ?>
            <button type="button" class="nha-btn-hdr nha-btn-hdr-green" id="openAddDepartmentModalBtn" title="Add a department, division or section">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Department
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── KPI CARDS ── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Offices</div>
                <div class="nha-sc-val"><?php echo $totalDepartments; ?></div>
            </div></div>
            <p class="nha-kpi-sub">Responsibility centers, divisions and sections</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Active Offices</div>
                <div class="nha-sc-val"><?php echo $activeDepartments; ?></div>
            </div></div>
            <p class="nha-kpi-sub">Currently in use</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Top-Level Offices</div>
                <div class="nha-sc-val"><?php echo $mainDepartments; ?></div>
            </div></div>
            <p class="nha-kpi-sub">No parent office</p>
        </div>
        <div class="nha-sc nha-sc-purple">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Budget Holding</div>
                <div class="nha-sc-val"><?php echo $budgetUnits; ?></div>
            </div></div>
            <p class="nha-kpi-sub">Hold and manage budget allocations</p>
        </div>
    </div>

    <!-- ── FILTERS: the filters fire on change; the search is last ── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="departmentTypeFilter">Type</label>
                <select id="departmentTypeFilter" class="nha-filter-select">
                    <option value="">All types</option>
                    <?php foreach ($typeCounts as $t => $n): ?>
                    <option value="<?php echo HtmlEncode($t === '' ? '__none' : $t); ?>"><?php echo HtmlEncode($t === '' ? '(No type)' : $t); ?> (<?php echo (int) $n; ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="departmentSearchInput">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="departmentSearchInput" class="nha-filter-input" placeholder="Search name, code, type…" autocomplete="off">
                    <button type="button" class="nha-filter-clear-btn" id="departmentClearFilters" hidden title="Clear the search">&times;</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── THE OFFICE TREE ── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table id="departmentsTable" class="nha-tbl nha-tree">
                <thead>
                    <tr>
                        <th>Department</th>
                        <th>RC Code</th>
                        <th>Type</th>
                        <th>Budget Holding</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rcFlat as $f):
                        $d = $f['row'];
                        $hasKids = $f['kids'] > 0;
                        $active = strcasecmp($d['status'], 'Active') === 0;
                        $isRc = $d['kind'] === 'rc';
                        // what can go under it: a responsibility center -> offices or Divisions, a Division -> Sections, a Section -> nothing
                        $canHaveKids = $d['kind'] !== 'section';
                        $rowClass = 'dept-row' . ($hasKids ? ' nha-tree-row nha-tree-group' : '') . ($f['depth'] === 0 ? ' nha-tree-d0' : '');
                    ?>
                    <tr class="<?php echo $rowClass; ?>"
                        data-key="<?php echo HtmlEncode($d['key']); ?>"
                        data-kind="<?php echo HtmlEncode($d['kind']); ?>"
                        data-type="<?php echo HtmlEncode($d['type']); ?>"
                        data-parent-key="<?php echo HtmlEncode($d['parent_key']); ?>"
                        data-depth="<?php echo (int) $f['depth']; ?>"
                        data-has-children="<?php echo $hasKids ? '1' : '0'; ?>">
                        <td class="nha-tree-name" style="--d: <?php echo (int) $f['depth']; ?>;">
                            <?php if ($hasKids): ?>
                            <svg class="nha-tree-caret dept-toggle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            <?php endif; ?>
                            <span class="dept-name<?php echo $active ? '' : ' u-text-muted'; ?>"><?php echo HtmlEncode($d['name']); ?></span>
                            <?php if ($hasKids): ?>
                            <span class="nha-bdg nha-bdg-blue nha-bdg-xs" title="Offices directly under this one"><?php echo (int) $f['kids']; ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="nha-tree-code"><span class="nha-mono"><?php echo HtmlEncode($d['code']); ?></span></td>
                        <td><?php echo $d['type'] !== '' ? HtmlEncode($d['type']) : '<span class="nha-text-muted">—</span>'; ?></td>
                        <td>
                            <?php if (!$isRc): ?>
                            <span class="nha-text-muted">—</span>
                            <?php elseif ($d['budget']): ?>
                            <span class="nha-bdg nha-bdg-green">Yes</span>
                            <?php else: ?>
                            <span class="nha-bdg nha-bdg-gray">No</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="nha-bdg <?php echo $active ? 'nha-bdg-green' : 'nha-bdg-red'; ?>"><?php echo $active ? 'Active' : 'Inactive'; ?></span></td>
                        <td>
                            <div class="nha-td-acts">
                                <?php if ($canAddDepartment && $canHaveKids): ?>
                                <button type="button" class="nha-icon-btn success add-child-department-btn" data-key="<?php echo HtmlEncode($d['key']); ?>" title="Add an office under <?php echo HtmlEncode($d['name']); ?>" aria-label="Add an office under <?php echo HtmlEncode($d['name']); ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                                </button>
                                <?php endif; ?>
                                <?php if ($canEditDepartment): ?>
                                <button type="button" class="nha-icon-btn edit edit-department-btn" data-key="<?php echo HtmlEncode($d['key']); ?>" title="Edit <?php echo HtmlEncode($d['type'] !== '' ? $d['type'] : 'Department'); ?>" aria-label="Edit <?php echo HtmlEncode($d['name']); ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <tr id="departmentsEmptyRow" style="display:none;">
                        <td colspan="6">
                            <div class="nha-empty nha-empty-sm">
                                <div class="nha-empty-title"><?php echo $totalDepartments === 0 ? 'No responsibility centers have been set up yet.' : 'No office matches the search or the type filter.'; ?></div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info" id="departmentsCount"></span>
            <div class="nha-tbl-bar-tools">
                <label class="nha-pag-info" for="departmentPageSize">Rows per page</label>
                <select id="departmentPageSize" class="nha-filter-select">
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
                <div class="nha-pag-btns" id="departmentPager"></div>
            </div>
        </div>
    </div>

<?php
// Shared field markup for the Add / Edit Department forms, parameterized by an ID prefix ("add" or "edit") so element IDs don't collide when both modals are on the
// page. Built from the shared form-modal kit (nha-fm-*). The Parent list is filled by the page's script (it depends on the Office Type: a Division hangs from a
// responsibility center, a Section from a Division).
if (!function_exists(__NAMESPACE__ . '\\renderDepartmentFormFields')) {
    function renderDepartmentFormFields($prefix, $rcOfficeTypes)
    {
        $isAdd = $prefix === 'add';
        $n = $isAdd ? 1 : 0;      // the numbered sections: the Add form has "What do you want to add?" first
?>
<?php if ($isAdd): ?>
<p class="nha-fm-section">1. What do you want to add?</p>
<div class="nha-fm-group">
    <label class="nha-fm-label" for="addDepartmentKind">Add</label>
    <select class="nha-fm-input" id="addDepartmentKind">
        <option value="rc">Department / Office</option>
        <option value="division">Division (under a department or office)</option>
        <option value="section">Section (under a division)</option>
    </select>
    <p class="nha-fm-hint" id="addDepartmentKindHint"></p>
</div>
<?php endif; ?>

<p class="nha-fm-section<?php echo $isAdd ? ' nha-fm-step' : ''; ?>"><?php echo $n + 1; ?>. Details</p>
<div class="nha-fm-row nha-fm-row-1-2">
    <div class="nha-fm-group">
        <label class="nha-fm-label" id="<?php echo $prefix; ?>DepartmentCodeLabel" for="<?php echo $prefix; ?>DepartmentCode">Code *</label>
        <input type="text" class="nha-fm-input" id="<?php echo $prefix; ?>DepartmentCode" maxlength="60" placeholder="e.g. 35-074-0000000-031">
        <p class="nha-fm-hint" id="<?php echo $prefix; ?>DepartmentCodeHint" style="display:none;"></p>
    </div>
    <div class="nha-fm-group">
        <label class="nha-fm-label" id="<?php echo $prefix; ?>DepartmentNameLabel" for="<?php echo $prefix; ?>DepartmentName">Name *</label>
        <input type="text" class="nha-fm-input" id="<?php echo $prefix; ?>DepartmentName" required maxlength="255" placeholder="e.g. Accounting Department">
    </div>
</div>

<p class="nha-fm-section nha-fm-step"><?php echo $n + 2; ?>. Classification &amp; hierarchy</p>
<div class="nha-fm-row">
    <div class="nha-fm-group" id="<?php echo $prefix; ?>DepartmentTypeWrap">
        <label class="nha-fm-label" for="<?php echo $prefix; ?>DepartmentType">Office Type</label>
        <select class="nha-fm-input" id="<?php echo $prefix; ?>DepartmentType">
            <option value="">(Not Set)</option>
            <?php foreach ($rcOfficeTypes as $type): ?>
            <option value="<?php echo HtmlEncode($type); ?>"><?php echo HtmlEncode($type); ?></option>
            <?php endforeach; ?>
            <?php if (!$isAdd): // the Edit form shows a Division's / Section's own type (disabled); the Add form picks it in "What do you want to add?" ?>
            <option value="Division">Division</option>
            <option value="Section">Section</option>
            <?php endif; ?>
        </select>
    </div>
    <div class="nha-fm-group" id="<?php echo $prefix; ?>DepartmentParentCol">
        <label class="nha-fm-label" id="<?php echo $prefix; ?>DepartmentParentLabel" for="<?php echo $prefix; ?>DepartmentParent">Parent Office</label>
        <select class="nha-fm-input" id="<?php echo $prefix; ?>DepartmentParent"></select>
        <p class="nha-fm-hint" id="<?php echo $prefix; ?>DepartmentParentHint"></p>
    </div>
    <div class="nha-fm-group nha-fm-span">
        <label class="nha-fm-label" for="<?php echo $prefix; ?>DepartmentSourceDocument">Source Document</label>
        <input type="text" class="nha-fm-input" id="<?php echo $prefix; ?>DepartmentSourceDocument" maxlength="255" placeholder="e.g. NHA RC Listing">
    </div>
</div>
<label class="nha-fm-check" id="<?php echo $prefix; ?>DepartmentBudgetWrap">
    <input type="checkbox" id="<?php echo $prefix; ?>DepartmentIsBudgetUnit"> Budget Holding (holds and manages budget allocations)
</label>
<label class="nha-fm-check">
    <input type="checkbox" id="<?php echo $prefix; ?>DepartmentIsActive" checked> Active
</label>
<?php if ($isAdd): ?>

<!-- The Divisions (each with its Sections) — or, for a new Division, its Sections — saved together with what is being added. Built by the page's script. -->
<div id="addDepartmentUnitsWrap" style="display:none;">
    <p class="nha-fm-section nha-fm-step" id="addDepartmentUnitsTitle">4. Divisions</p>
    <p class="nha-fm-hint dm-units-hint" id="addDepartmentUnitsHint"></p>
    <div id="addDepartmentUnitsList"></div>
    <button type="button" class="nha-fm-btn-inline" id="addDepartmentAddUnitBtn">
        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
        <span id="addDepartmentAddUnitLabel">Add division</span>
    </button>
</div>
<?php endif; ?>
<?php
    }
}
?>

<?php if ($canAddDepartment): ?>
<!-- Add Department modal (the shared form modal, nha-fm-*; .open shows it) -->
<div id="addDepartmentOverlay" class="nha-fm-overlay">
    <div class="nha-fm-card u-modal-lg">
        <div class="nha-fm-hdr">
            <div class="nha-fm-hdr-info"><div>
                <p class="nha-fm-tag">Department Management</p>
                <p class="nha-fm-title" id="addDepartmentTitle">Add Department</p>
            </div></div>
            <button type="button" class="nha-fm-close" id="closeAddDepartmentModalBtn" aria-label="Close">&times;</button>
        </div>
        <div class="nha-fm-err" id="addDepartmentError"></div>
        <form id="addDepartmentForm" class="nha-fm-form">
            <div class="nha-fm-body">
                <?php renderDepartmentFormFields('add', $rcOfficeTypes); ?>
            </div>
            <div class="nha-fm-foot">
                <button type="button" class="nha-fm-btn nha-fm-btn-ghost" id="cancelAddDepartmentBtn">Cancel</button>
                <button type="submit" class="nha-fm-btn nha-fm-btn-navy" id="submitAddDepartmentBtn">Save Department</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canEditDepartment): ?>
<!-- Edit Department modal (the shared form modal, nha-fm-*; .open shows it) -->
<div id="editDepartmentOverlay" class="nha-fm-overlay">
    <div class="nha-fm-card u-modal-lg">
        <div class="nha-fm-hdr">
            <div class="nha-fm-hdr-info"><div>
                <p class="nha-fm-tag">Department Management</p>
                <p class="nha-fm-title">Edit Department</p>
            </div></div>
            <button type="button" class="nha-fm-close" id="closeEditDepartmentModalBtn" aria-label="Close">&times;</button>
        </div>
        <div class="nha-fm-err" id="editDepartmentError"></div>
        <form id="editDepartmentForm" class="nha-fm-form">
            <input type="hidden" id="editDepartmentId">
            <div class="nha-fm-body">
                <?php renderDepartmentFormFields('edit', $rcOfficeTypes); ?>
            </div>
            <div class="nha-fm-foot">
                <button type="button" class="nha-fm-btn nha-fm-btn-ghost" id="cancelEditDepartmentBtn">Cancel</button>
                <button type="submit" class="nha-fm-btn nha-fm-btn-navy" id="submitEditDepartmentBtn">Save Department</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

</div><!-- /#dm-root -->

<script>
document.addEventListener('DOMContentLoaded', function () {
    // every office by key (rc:… a responsibility center, div:… a Division, sec:… a Section — ids are only unique inside their own table), and the keys in tree order
    const nodes = <?php echo $nodesJson ?: '{}'; ?>;
    const order = <?php echo $orderJson ?: '[]'; ?>;

    // the path of each kind's save (/api/department-management/…): a Division and a Section are rows of the same table, told apart by `unit_type`
    const SAVE_PATH = { rc: 'departments', division: 'units', section: 'units' };

    // ── The tree ──
    // The rows are in tree order (a parent, then everything under it), so one pass top to bottom decides who is shown: a row is visible when its parent is
    // visible AND open. `manual` is the set of open offices (the top level starts open and what is open is kept for the session); a search shows what matches
    // together with every office above it, whatever is open.
    const TREE_KEY = 'deptTreeOpen2';
    const tbody = document.querySelector('#departmentsTable tbody');
    const rows = Array.prototype.slice.call(tbody.querySelectorAll('tr.dept-row'));
    const parentOf = {};
    const hasChildren = new Set();
    rows.forEach(function (r) {
        parentOf[r.dataset.key] = r.dataset.parentKey || '';
        if (r.dataset.hasChildren === '1') hasChildren.add(r.dataset.key);
    });

    const manual = new Set();
    let restored = false;
    try {
        const saved = JSON.parse(sessionStorage.getItem(TREE_KEY) || 'null');
        if (Array.isArray(saved)) {
            saved.forEach(function (key) { if (hasChildren.has(key)) manual.add(key); });
            restored = true;
        }
    } catch (e) { /* no session storage: the default below */ }
    if (!restored) {
        rows.forEach(function (r) { if (r.dataset.depth === '0' && hasChildren.has(r.dataset.key)) manual.add(r.dataset.key); });
    }

    const searchInput = document.getElementById('departmentSearchInput');
    const typeFilter = document.getElementById('departmentTypeFilter');
    const clearBtn = document.getElementById('departmentClearFilters');
    const sizeSelect = document.getElementById('departmentPageSize');
    const pager = document.getElementById('departmentPager');
    const deptTable = document.getElementById('departmentsTable');
    const emptyRow = document.getElementById('departmentsEmptyRow');
    const countLabel = document.getElementById('departmentsCount');

    // ── Pages: the rows on show (what the tree / search / type filter leave) are cut into pages ──
    const PAGE_SIZES = [10, 25, 50, 100];
    const SIZE_KEY = 'deptPageSize';
    const FOCUS_KEY = 'deptFocusKey';
    let pageSize = 25;
    let curPage = 1;
    try {
        const savedSize = parseInt(sessionStorage.getItem(SIZE_KEY), 10);
        if (PAGE_SIZES.indexOf(savedSize) !== -1) pageSize = savedSize;
    } catch (e) { /* the default */ }
    sizeSelect.value = String(pageSize);
    // the row saved just before this load: its page is opened and it is pointed out
    let pendingFocus = null;
    try { pendingFocus = sessionStorage.getItem(FOCUS_KEY); sessionStorage.removeItem(FOCUS_KEY); } catch (e) { /* none */ }
    function rememberFocus(key) {
        try { sessionStorage.setItem(FOCUS_KEY, key); } catch (e) { /* ignore */ }
    }

    function saveOpen() {
        try { sessionStorage.setItem(TREE_KEY, JSON.stringify(Array.from(manual))); } catch (e) { /* ignore */ }
    }

    // open the office and every office above it, so a row that was just added / moved is in view after the reload
    function openChain(key) {
        let k = key, guard = 0;
        while (k && guard++ < 50) {
            if (hasChildren.has(k)) manual.add(k);
            k = parentOf[k];
        }
        saveOpen();
    }

    // Previous  1 … 4 [5] 6 … 12  Next   (the shared nha-pag-btn buttons)
    function pagerHtml(cur, pages) {
        const btn = function (label, target, cls) {
            return '<button type="button" class="nha-pag-btn' + (cls ? ' ' + cls : '') + '" data-page="' + target + '">' + label + '</button>';
        };
        let html = btn('Previous', cur - 1, cur === 1 ? 'disabled' : '');
        const wanted = {};
        [1, pages, cur - 1, cur, cur + 1].forEach(function (n) { if (n >= 1 && n <= pages) wanted[n] = true; });
        let last = 0;
        Object.keys(wanted).map(Number).sort(function (a, b) { return a - b; }).forEach(function (n) {
            if (n - last === 2) html += btn(n - 1, n - 1, '');      // one page skipped: show it, not an ellipsis
            else if (n - last > 2) html += '<span class="nha-pag-btn disabled">&hellip;</span>';
            html += btn(n, n, n === cur ? 'active' : '');
            last = n;
        });
        return html + btn('Next', cur + 1, cur === pages ? 'disabled' : '');
    }

    function render() {
        const term = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const type = typeFilter ? typeFilter.value : '';
        const typeMode = type !== '';
        const wantType = type === '__none' ? '' : type;
        const filtering = term !== '' || typeMode;
        const match = new Set();
        const above = new Set();      // the offices above a match — shown open so the match has its place in the tree
        if (filtering) {
            rows.forEach(function (r) {
                if (typeMode && (r.dataset.type || '') !== wantType) return;
                if (term && r.textContent.toLowerCase().indexOf(term) === -1) return;
                const key = r.dataset.key;
                match.add(key);
                let p = parentOf[key];
                while (p && !above.has(p)) { above.add(p); p = parentOf[p]; }
            });
        }

        // who is on show: a search shows what matches + what is above it (+ what is open under a visible open row); a Type filter only the matches + what is above them
        const visible = {};
        const list = [];
        rows.forEach(function (r) {
            const key = r.dataset.key, p = parentOf[key];
            let v;
            if (filtering) v = match.has(key) || above.has(key) || (!typeMode && p !== '' && visible[p] && manual.has(p));
            else v = p === '' ? true : (visible[p] && manual.has(p));
            visible[key] = !!v;
            r.classList.toggle('dept-context', filtering && !!v && above.has(key) && !match.has(key));
            const caret = r.querySelector('.dept-toggle');
            if (caret) {
                const open = typeMode ? above.has(key) : (manual.has(key) || (term !== '' && above.has(key)));
                caret.classList.toggle('open', open);
                r.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            if (v) list.push(r);
        });
        deptTable.classList.toggle('dept-typed', typeMode);
        clearBtn.hidden = term === '';      // the × of the search box

        // the page: the one holding the row saved before this load, else the one asked for (kept inside what exists)
        const total = list.length;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        if (pendingFocus) {
            const at = list.findIndex(function (r) { return r.dataset.key === pendingFocus; });
            if (at >= 0) curPage = Math.floor(at / pageSize) + 1;
        }
        curPage = Math.min(Math.max(curPage, 1), pages);
        const from = (curPage - 1) * pageSize;
        const to = Math.min(from + pageSize, total);
        const onPage = new Set(list.slice(from, to));
        rows.forEach(function (r) { r.style.display = onPage.has(r) ? '' : 'none'; });

        emptyRow.style.display = total === 0 ? '' : 'none';
        countLabel.innerHTML = rows.length === 0 ? '' : (total === 0 ? 'Showing <strong>0</strong> of <strong>' + rows.length + '</strong> offices'
            : 'Showing <strong>' + (from + 1) + '–' + to + '</strong> of <strong>' + total + '</strong> offices' + (filtering ? ' (' + match.size + ' matching)' : ''));
        pager.innerHTML = pagerHtml(curPage, pages);
        pager.style.display = pages > 1 ? '' : 'none';

        if (pendingFocus) {
            const focusRow = rows.find(function (r) { return r.dataset.key === pendingFocus; });
            pendingFocus = null;
            if (focusRow && onPage.has(focusRow)) {
                focusRow.classList.add('dept-focus');
                if (focusRow.scrollIntoView) focusRow.scrollIntoView({ block: 'center' });
                setTimeout(function () { focusRow.classList.remove('dept-focus'); }, 2600);
            }
        }
    }

    function toggleOffice(key) {
        if (!hasChildren.has(key)) return;
        if (typeFilter && typeFilter.value !== '') return;      // a Type filter lists matches with what is above them — nothing to open
        if (manual.has(key)) manual.delete(key); else manual.add(key);
        saveOpen();
        render();
    }

    tbody.addEventListener('click', function (e) {
        if (e.target.closest('button')) return;   // the row's own action buttons
        const row = e.target.closest('tr.dept-row');
        if (!row) return;
        if (e.target.closest('.dept-toggle') || (e.target.closest('td') === row.firstElementChild)) toggleOffice(row.dataset.key);
    });

    document.getElementById('expandAllDepartmentsBtn').addEventListener('click', function () {
        hasChildren.forEach(function (key) { manual.add(key); });
        saveOpen();
        render();
    });
    document.getElementById('collapseAllDepartmentsBtn').addEventListener('click', function () {
        manual.clear();
        saveOpen();
        render();
    });
    // a new search / filter / page size starts again from the first page
    if (searchInput) searchInput.addEventListener('input', function () { curPage = 1; render(); });
    typeFilter.addEventListener('change', function () { curPage = 1; render(); });
    clearBtn.addEventListener('click', function () {
        searchInput.value = '';
        curPage = 1;
        render();
        searchInput.focus();
    });
    sizeSelect.addEventListener('change', function () {
        pageSize = parseInt(sizeSelect.value, 10) || 25;
        try { sessionStorage.setItem(SIZE_KEY, String(pageSize)); } catch (e) { /* ignore */ }
        curPage = 1;
        render();
    });
    pager.addEventListener('click', function (e) {
        const btn = e.target.closest('button[data-page]');
        if (!btn || btn.classList.contains('disabled')) return;
        curPage = parseInt(btn.dataset.page, 10) || 1;
        render();
        if (deptTable.scrollIntoView) deptTable.scrollIntoView({ block: 'nearest' });
    });
    render();

    // ── Shared by both modals ──
    const $ = function (id) { return document.getElementById(id); };

    // the key of an office's parent as the page keeps it: a Division's parent is a responsibility center, a Section's is a Division
    function parentKeyFor(kind, parentId) {
        if (!parentId) return '';
        return (kind === 'section' ? 'div:' : 'rc:') + parentId;
    }

    // the responsibility centers that may not be picked as the parent of responsibility center `id`: itself and everything under it
    // (a Division / Section is never a responsibility center's parent, so only responsibility centers matter here)
    function selfAndDescendants(id) {
        const out = new Set([id]);
        let grew = true;
        while (grew) {
            grew = false;
            Object.keys(nodes).forEach(function (k) {
                const n = nodes[k];
                if (n.kind === 'rc' && n.parent_id && out.has(n.parent_id) && !out.has(n.id)) { out.add(n.id); grew = true; }
            });
        }
        return out;
    }

    // The Parent list of a modal, for the kind being saved: a responsibility center's parent is another responsibility center (or none: top level), a Division's is
    // a responsibility center, a Section's is a Division. `blocked`: the responsibility centers left out (an office cannot sit under itself or its own sub-offices).
    function fillParentOptions(prefix, kind, selectedId, blocked) {
        const select = $(prefix + 'DepartmentParent');
        select.innerHTML = '';
        function add(value, text) {
            const o = document.createElement('option');
            o.value = value;
            o.textContent = text;
            select.appendChild(o);
        }
        add('', kind === 'rc' ? '(No Parent — Top Level)' : (kind === 'division' ? '(Select the responsibility center)' : '(Select the division)'));
        const parentKind = kind === 'section' ? 'division' : 'rc';
        order.forEach(function (key) {
            const n = nodes[key];
            if (n.kind !== parentKind) return;
            if (kind === 'rc' && blocked && blocked.has(n.id)) return;
            let text;
            if (kind === 'section') {
                const owner = nodes[n.parent_key];
                text = (owner ? owner.name + ' › ' : '') + n.name;     // a Division's name alone does not say which department it is in
            } else {
                text = new Array((n.depth || 0) + 1).join('   ') + (n.depth ? '└ ' : '') + n.name;
            }
            add(n.id, text);
        });
        select.value = selectedId || '';
        if (select.value !== (selectedId || '')) select.value = '';
    }

    // the next code under a parent, the way the server makes it: <parent code>-NN (only for a Division / Section — a responsibility center's code is typed)
    function suggestCode(kind, parentId) {
        const parent = nodes[parentKeyFor(kind, parentId)];
        if (!parent || kind === 'rc') return '';
        const prefix = parent.code + '-';
        let max = 0;
        Object.keys(nodes).forEach(function (k) {
            const n = nodes[k];
            if (n.kind !== kind || n.parent_id !== parentId || n.code.indexOf(prefix) !== 0) return;
            const rest = n.code.slice(prefix.length);
            if (/^\d+$/.test(rest)) max = Math.max(max, parseInt(rest, 10));
        });
        return prefix + String(max + 1).padStart(2, '0');
    }

    // What each kind changes in a modal: the parent's label and hint, the code field and the budget switch (only a responsibility center holds a budget).
    function applyKind(prefix, kind) {
        const labels = { rc: 'Parent Office', division: 'Responsibility Center', section: 'Division' };
        const hints = {
            rc: 'The office this one reports to — it appears under it in the tree',
            division: 'The responsibility center this division belongs to (its parent)',
            section: 'The division this section belongs to (its parent)'
        };
        $(prefix + 'DepartmentParentLabel').textContent = labels[kind];
        $(prefix + 'DepartmentParentHint').textContent = hints[kind];
        $(prefix + 'DepartmentBudgetWrap').style.display = kind === 'rc' ? '' : 'none';
        // the code is typed for a responsibility center; a Division / Section may leave it blank in the Add modal and get one that follows its parent's
        const codeRequired = kind === 'rc' || prefix === 'edit';
        $(prefix + 'DepartmentCode').required = codeRequired;
        $(prefix + 'DepartmentCodeLabel').textContent = codeRequired ? 'Code *' : 'Code';
        const hint = $(prefix + 'DepartmentCodeHint');
        hint.style.display = kind === 'rc' ? 'none' : '';
        hint.textContent = prefix === 'edit' ? 'Follows its parent\'s code, e.g. 35-074-0000000-031-01' : 'Leave blank to use the one shown — it follows its parent\'s code';
        refreshCodePlaceholder(prefix, kind);
        if (prefix === 'add') applyAddKind(kind);
    }

    // What only the Add form has: the Office Type (an office's — a Division / Section is its own type), the Parent's width, the name's example and the block of
    // Divisions / Sections saved together with what is being added.
    function applyAddKind(kind) {
        $('addDepartmentTypeWrap').style.display = kind === 'rc' ? '' : 'none';
        $('addDepartmentParentCol').classList.toggle('nha-fm-span', kind !== 'rc');      // without the Office Type beside it the Parent takes the whole row
        $('addDepartmentName').placeholder = { rc: 'e.g. Accounting Department', division: 'e.g. Financial Accounting Division', section: 'e.g. Asset Management Section' }[kind];
        $('addDepartmentKindHint').textContent = {
            rc: 'An agency, group, department, regional or district office — its divisions and their sections can be added below.',
            division: 'Saved under a department or office; its code follows that office\'s code. Its sections can be added below.',
            section: 'Saved under a division; its code follows the division\'s code.'
        }[kind];
        setupUnitsPanel(kind);
    }

    // ── The Divisions (each with its Sections) saved together with a new office — or the Sections saved with a new Division ──
    const unitsWrap = $('addDepartmentUnitsWrap');
    const unitsList = $('addDepartmentUnitsList');

    function unitRowHtml(label, example) {
        return '<div class="dm-unit-row">' +
            '<div class="nha-fm-group"><label class="nha-fm-label">' + label + ' name *</label><input type="text" class="nha-fm-input unit-name" maxlength="255" placeholder="' + example + '"></div>' +
            '<div class="nha-fm-group"><label class="nha-fm-label">Code</label><input type="text" class="nha-fm-input unit-code" maxlength="60" placeholder="Auto — follows the code"></div>' +
            '<button type="button" class="nha-icon-btn danger unit-remove" title="Remove this ' + label.toLowerCase() + '" aria-label="Remove this ' + label.toLowerCase() + '">' +
            '<svg viewBox="0 0 24 24" fill="none" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg></button>' +
            '</div>';
    }
    function addSectionRow(container) {
        const row = document.createElement('div');
        row.className = 'unit-section';
        row.innerHTML = unitRowHtml('Section', 'e.g. Asset Management Section');
        container.appendChild(row);
        row.querySelector('.unit-name').focus();
    }
    function addDivisionRow() {
        const row = document.createElement('div');
        row.className = 'unit-division dm-unit-division';
        row.innerHTML = unitRowHtml('Division', 'e.g. Financial Accounting Division') +
            '<div class="unit-sections dm-unit-sections"></div>' +
            '<button type="button" class="nha-fm-btn-inline unit-add-section"><svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg> Add section</button>';
        unitsList.appendChild(row);
        row.querySelector('.unit-name').focus();
    }

    // an office gets Divisions (with Sections), a Division gets Sections, a Section nothing; the list starts empty for every kind
    function setupUnitsPanel(kind) {
        if (!unitsWrap) return;
        unitsList.innerHTML = '';
        unitsWrap.style.display = kind === 'section' ? 'none' : '';
        if (kind === 'rc') {
            $('addDepartmentUnitsTitle').textContent = '4. Divisions';
            $('addDepartmentAddUnitLabel').textContent = 'Add division';
            $('addDepartmentUnitsHint').textContent = 'Optional — the divisions of this office, each with its sections. Their codes follow the office\'s code; leave a code blank to have it made.';
        } else if (kind === 'division') {
            $('addDepartmentUnitsTitle').textContent = '4. Sections';
            $('addDepartmentAddUnitLabel').textContent = 'Add section';
            $('addDepartmentUnitsHint').textContent = 'Optional — the sections of this division. Their codes follow the division\'s code; leave a code blank to have it made.';
        }
    }

    if (unitsList) {
        $('addDepartmentAddUnitBtn').addEventListener('click', function () {
            if (addKind() === 'rc') addDivisionRow(); else addSectionRow(unitsList);
        });
        unitsList.addEventListener('click', function (e) {
            const remove = e.target.closest('.unit-remove');
            if (remove) {
                const row = remove.closest('.unit-section, .unit-division');
                if (row) row.parentNode.removeChild(row);
                return;
            }
            const addSection = e.target.closest('.unit-add-section');
            if (addSection) addSectionRow(addSection.closest('.unit-division').querySelector('.unit-sections'));
        });
    }

    function readUnitRow(el) {
        return {
            unit_name: el.querySelector(':scope > .dm-unit-row .unit-name').value.trim(),
            unit_code: el.querySelector(':scope > .dm-unit-row .unit-code').value.trim()
        };
    }
    // what the block holds, in the shape the API takes: an office -> divisions [{unit_name, unit_code, sections: [...]}], a Division -> sections [{unit_name, unit_code}]
    // (an empty row is sent as is — the server leaves it out)
    function collectNested(kind) {
        if (!unitsList) return [];
        if (kind === 'rc') {
            return Array.prototype.map.call(unitsList.querySelectorAll(':scope > .unit-division'), function (d) {
                const row = readUnitRow(d);
                row.sections = Array.prototype.map.call(d.querySelectorAll(':scope > .unit-sections > .unit-section'), readUnitRow);
                return row;
            });
        }
        if (kind === 'division') return Array.prototype.map.call(unitsList.querySelectorAll(':scope > .unit-section'), readUnitRow);
        return [];
    }
    function refreshCodePlaceholder(prefix, kind) {
        const input = $(prefix + 'DepartmentCode');
        if (kind === 'rc') { input.placeholder = 'e.g. 35-074-0000000-031'; return; }
        if (prefix === 'edit') { input.placeholder = ''; return; }
        input.placeholder = suggestCode(kind, $(prefix + 'DepartmentParent').value) || 'Pick the parent first';
    }

    function collectDepartmentPayload(prefix, kind) {
        const code = $(prefix + 'DepartmentCode').value.trim();
        const name = $(prefix + 'DepartmentName').value.trim();
        const parent = $(prefix + 'DepartmentParent').value || '';
        const source = $(prefix + 'DepartmentSourceDocument').value.trim() || null;
        const status = $(prefix + 'DepartmentIsActive').checked ? 'Active' : 'Inactive';
        if (kind === 'division') return { unit_type: 'Division', rc_id: parent, unit_code: code, unit_name: name, source_document: source, status: status };
        if (kind === 'section') return { unit_type: 'Section', parent_unit_id: parent, unit_code: code, unit_name: name, source_document: source, status: status };
        return {
            rc_code: code,
            rc_name: name,
            office_type: $(prefix + 'DepartmentType').value || null,
            parent_rc_id: parent || null,
            source_document: source,
            is_budget_holding_rc: $(prefix + 'DepartmentIsBudgetUnit').checked,
            status: status
        };
    }

    // after a save: the parent (and every office above it) stays open, so the new / moved row is in view after the reload
    function parentKeyOfPayload(kind, payload) {
        return kind === 'division' ? parentKeyFor('division', payload.rc_id)
            : (kind === 'section' ? parentKeyFor('section', payload.parent_unit_id) : parentKeyFor('rc', payload.parent_rc_id));
    }

    // select `value`, adding an option for it first when the list does not have it (an office type the list does not know)
    function selectWithFallback(select, value) {
        value = value || '';
        if (value !== '' && !Array.prototype.some.call(select.options, function (o) { return o.value === value; })) {
            const opt = document.createElement('option');
            opt.value = value;
            opt.textContent = value;
            opt.dataset.temporary = '1';
            select.appendChild(opt);
        }
        select.value = value;
    }
    function dropTemporaryOptions(select) {
        Array.prototype.slice.call(select.options).forEach(function (o) { if (o.dataset.temporary) select.removeChild(o); });
    }

    // ── Add Department modal ──
    const addDepartmentOverlay = $('addDepartmentOverlay');
    const addDepartmentForm = $('addDepartmentForm');
    const addDepartmentError = $('addDepartmentError');
    const openAddDepartmentModalBtn = $('openAddDepartmentModalBtn');

    // what the Add form is adding now: 'rc' (a department / office), 'division' or 'section'
    function addKind() { return $('addDepartmentKind').value; }

    // parentKey: the "+" on a row adds an office under that row (its Parent already picked); the header's button adds a top-level one.
    // Under a Department it starts as a Division, under a Division as a Section (what goes there); change "What do you want to add?" to add something else.
    function openAddDepartmentModal(parentKey) {
        if (!addDepartmentOverlay) return;
        addDepartmentForm.reset();
        addDepartmentError.style.display = 'none';
        const parent = parentKey ? nodes[parentKey] : null;
        let kind = 'rc';
        if (parent && parent.kind === 'division') kind = 'section';
        else if (parent && parent.kind === 'rc' && parent.type === 'Department') kind = 'division';
        $('addDepartmentKind').value = kind;
        fillParentOptions('add', kind, parent ? parent.id : '', null);
        applyKind('add', kind);
        $('addDepartmentTitle').textContent = parent ? 'Add under ' + parent.name : 'Add Department';
        addDepartmentOverlay.classList.add('open');
    }

    function closeAddDepartmentModal() {
        if (addDepartmentOverlay) addDepartmentOverlay.classList.remove('open');
    }

    if (addDepartmentForm) {
        // another kind = another table = another kind of parent: the list is rebuilt (the parent stays when it is still a valid one) and the block of Divisions /
        // Sections starts again
        $('addDepartmentKind').addEventListener('change', function () {
            const kind = addKind();
            $('addDepartmentCode').value = '';      // a code typed for the other kind (an RC code, a division's ...) is not this one's
            fillParentOptions('add', kind, $('addDepartmentParent').value, null);
            applyKind('add', kind);
        });
        $('addDepartmentParent').addEventListener('change', function () {
            refreshCodePlaceholder('add', addKind());
        });
    }

    if (openAddDepartmentModalBtn) openAddDepartmentModalBtn.addEventListener('click', function () { openAddDepartmentModal(''); });
    document.querySelectorAll('.add-child-department-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { openAddDepartmentModal(this.dataset.key); });
    });
    const closeAddDepartmentModalBtn = $('closeAddDepartmentModalBtn');
    const cancelAddDepartmentBtn = $('cancelAddDepartmentBtn');
    if (closeAddDepartmentModalBtn) closeAddDepartmentModalBtn.addEventListener('click', closeAddDepartmentModal);
    if (cancelAddDepartmentBtn) cancelAddDepartmentBtn.addEventListener('click', closeAddDepartmentModal);

    if (addDepartmentForm) {
        addDepartmentForm.addEventListener('submit', function (e) {
            e.preventDefault();
            addDepartmentError.style.display = 'none';

            const submitBtn = $('submitAddDepartmentBtn');
            submitBtn.disabled = true;

            const kind = addKind();
            const payload = collectDepartmentPayload('add', kind);
            // the Divisions (with their Sections) / the Sections saved together with it
            const nested = collectNested(kind);
            if (nested.length) payload[kind === 'rc' ? 'divisions' : 'sections'] = nested;
            fetch('/api/department-management/' + SAVE_PATH[kind], {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Authorization': 'Bearer ' + ew.API_JWT_TOKEN
                },
                body: JSON.stringify(payload)
            })
                .then(function (r) { return r.json(); })
                .then(function (result) {
                    if (result.success) {
                        openChain(parentKeyOfPayload(kind, payload));
                        // what was saved WITH it is in view after the reload: the new office / division itself is opened
                        if (kind === 'rc' && result.rc_id && result.divisions > 0) manual.add('rc:' + result.rc_id);
                        if (kind === 'division' && result.id && result.sections > 0) manual.add('div:' + result.id);
                        saveOpen();
                        // after the reload the page holding the new row is opened and the row pointed out
                        if (kind === 'rc' && result.rc_id) rememberFocus('rc:' + result.rc_id);
                        else if (result.id) rememberFocus((kind === 'division' ? 'div:' : 'sec:') + result.id);
                        ew.showToast(result.message || 'Department created successfully');
                        closeAddDepartmentModal();
                        location.reload();
                    } else {
                        addDepartmentError.textContent = result.message || 'Error creating department';
                        addDepartmentError.style.display = 'block';
                    }
                })
                .catch(function () {
                    addDepartmentError.textContent = 'Error connecting to the server. Please try again.';
                    addDepartmentError.style.display = 'block';
                })
                .finally(function () {
                    submitBtn.disabled = false;
                });
        });
    }

    // ── Edit Department modal ──
    const editDepartmentOverlay = $('editDepartmentOverlay');
    const editDepartmentForm = $('editDepartmentForm');
    const editDepartmentError = $('editDepartmentError');
    let editKind = 'rc';     // the kind of the row being edited — it never changes by editing (a row cannot move to another table)

    function openEditDepartmentModal(key) {
        if (!editDepartmentOverlay) return;
        const dept = nodes[key];
        if (!dept) return;
        editKind = dept.kind;

        editDepartmentForm.reset();
        editDepartmentError.style.display = 'none';
        $('editDepartmentId').value = dept.id;
        $('editDepartmentCode').value = dept.code || '';
        $('editDepartmentName').value = dept.name || '';
        $('editDepartmentSourceDocument').value = dept.source_document || '';
        $('editDepartmentIsBudgetUnit').checked = !!dept.budget;
        $('editDepartmentIsActive').checked = String(dept.status || '').toLowerCase() === 'active';

        // The Office Type of a responsibility center is one of the responsibility-center types (Division / Section are other tables — not offered here); a Division /
        // Section shows its own type and it cannot be changed.
        const typeSelect = $('editDepartmentType');
        dropTemporaryOptions(typeSelect);
        Array.prototype.slice.call(typeSelect.options).forEach(function (o) {
            const own = o.value === 'Division' || o.value === 'Section';
            o.hidden = o.disabled = dept.kind === 'rc' ? own : false;
        });
        selectWithFallback(typeSelect, dept.type);
        typeSelect.disabled = dept.kind !== 'rc';

        // An office cannot be its own parent, nor sit under one of its own sub-offices: those are left out of this instance's list (it is rebuilt for every office).
        fillParentOptions('edit', dept.kind, dept.parent_id, dept.kind === 'rc' ? selfAndDescendants(dept.id) : null);
        applyKind('edit', dept.kind);

        editDepartmentOverlay.classList.add('open');
    }

    function closeEditDepartmentModal() {
        if (editDepartmentOverlay) editDepartmentOverlay.classList.remove('open');
    }

    document.querySelectorAll('.edit-department-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openEditDepartmentModal(this.dataset.key);
        });
    });

    const closeEditDepartmentModalBtn = $('closeEditDepartmentModalBtn');
    const cancelEditDepartmentBtn = $('cancelEditDepartmentBtn');
    if (closeEditDepartmentModalBtn) closeEditDepartmentModalBtn.addEventListener('click', closeEditDepartmentModal);
    if (cancelEditDepartmentBtn) cancelEditDepartmentBtn.addEventListener('click', closeEditDepartmentModal);

    if (editDepartmentForm) {
        editDepartmentForm.addEventListener('submit', function (e) {
            e.preventDefault();
            editDepartmentError.style.display = 'none';

            const id = $('editDepartmentId').value;
            const submitBtn = $('submitEditDepartmentBtn');
            submitBtn.disabled = true;

            const kind = editKind;
            const payload = collectDepartmentPayload('edit', kind);
            fetch('/api/department-management/' + SAVE_PATH[kind] + '/' + encodeURIComponent(id), {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Authorization': 'Bearer ' + ew.API_JWT_TOKEN
                },
                body: JSON.stringify(payload)
            })
                .then(function (r) { return r.json(); })
                .then(function (result) {
                    if (result.success) {
                        openChain(parentKeyOfPayload(kind, payload));
                        rememberFocus((kind === 'rc' ? 'rc:' : (kind === 'division' ? 'div:' : 'sec:')) + id);
                        ew.showToast(result.message || 'Department updated successfully');
                        closeEditDepartmentModal();
                        location.reload();
                    } else {
                        editDepartmentError.textContent = result.message || 'Error updating department';
                        editDepartmentError.style.display = 'block';
                    }
                })
                .catch(function () {
                    editDepartmentError.textContent = 'Error connecting to the server. Please try again.';
                    editDepartmentError.style.display = 'block';
                })
                .finally(function () {
                    submitBtn.disabled = false;
                });
        });
    }
});
</script>
