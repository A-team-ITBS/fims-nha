<?php

namespace PHPMaker2024\FIMS\Service;

use PHPMaker2024\FIMS as App;
use PHPMaker2024\FIMS\DataType;

/**
 * Supplies & Materials — the master list of supply items (fims.supplies_template) and what is on hand per item (fims.supplies_inventory).
 * Tables: "01 - fims/01 - table/65 - fims_supplies.sql". Page: app/pages/supplies-and-materials-page.php. Routes: app/routes/supplies.php.
 *
 * The category of an item is a GL / SL account under 1-04-04 Inventory Held for Consumption — every active, postable account of that group that has no
 * active sub-ledger of its own (so 1-04-04-010 Office Supplies Inventory is represented by its sub-ledgers Office / Electrical / Janitorial Supplies).
 */
class SuppliesService
{
    private string $t   = 'fims.supplies_template';
    private string $inv = 'fims.supplies_inventory';

    public const GROUP = '1-04-04';

    private function q($value): string
    {
        return App\QuotedValue((string) $value, DataType::STRING, 'DB');
    }

    /** The stock-in entries added up per item (an item can have many entries; the list shows ONE row per item): a sub-select for the joins. */
    private function onHand(string $month = '', string $status = '', bool $byRc = false, string $dateFrom = '', string $dateTo = ''): string
    {
        // $dateFrom / $dateTo (YYYY-MM-DD, either may be empty): only the entries created from that day to the end of this day (the category tabs' Date From / As of Date)
        // $byRc: one row per item AND responsibility center (the page's lists); false: one row per item, rc_id NULL (the item picker, the cards)
        // $month = YYYY-MM: only the entries CREATED in that month count (from its 1st to its last day); '' = every entry
        // $status: 'posted' = the entries a month's JEV has taken to the books (jev_id set) — the category lists; 'pending' = the ISSUANCES, not yet in a JEV; '' = both
        $cond = [];
        if ($month !== '') {
            $cond[] = 'created_at >= ' . $this->q($month . '-01') . '::date AND created_at < (' . $this->q($month . '-01') . "::date + INTERVAL '1 month')";
        }
        if ($dateFrom !== '') {
            $cond[] = 'created_at >= ' . $this->q($dateFrom) . '::date';
        }
        if ($dateTo !== '') {
            $cond[] = 'created_at < (' . $this->q($dateTo) . "::date + INTERVAL '1 day')";
        }
        if ($status === 'posted') {
            $cond[] = 'jev_id IS NOT NULL';
        } elseif ($status === 'pending') {
            $cond[] = 'jev_id IS NULL';
        }
        $when = $cond ? ' WHERE ' . implode(' AND ', $cond) : '';

        return $byRc
            ? "(SELECT item_code, rc_id, SUM(total_amount) AS total_amount FROM {$this->inv}{$when} GROUP BY item_code, rc_id)"
            : "(SELECT item_code, NULL::VARCHAR AS rc_id, SUM(total_amount) AS total_amount FROM {$this->inv}{$when} GROUP BY item_code)";
    }

    /** GET /supplies/responsibility-centers — the DEPARTMENTS (responsibility centers with office_type = Department) the supplies can be issued to: [{ value (rc_id), code, label (name) }]. */
    public function responsibilityCenters(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT rc_id AS value, rc_code AS code, rc_name AS label FROM fims.responsibility_code WHERE COALESCE(status, 'Active') ILIKE 'active' AND LOWER(BTRIM(office_type)) = 'department' ORDER BY rc_name",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::responsibilityCenters ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the responsibility centers.'];
        }
    }

    /** The categories an item can be saved under: [{ value (account code), title, label ("code - title") }]. */
    public function categories(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT c.account_code AS value, c.account_title AS title, c.account_code || ' - ' || c.account_title AS label
                   FROM fims.chart_of_accounts c
                  WHERE c.account_code LIKE '" . self::GROUP . "-%' AND c.status = 'Active' AND COALESCE(c.posting_allowed, TRUE)
                    AND c.account_title NOT ILIKE 'Allowance for Impairment%'
                    AND NOT EXISTS (SELECT 1 FROM fims.chart_of_accounts k WHERE k.parent_account_id = c.account_id AND k.status = 'Active')
                  ORDER BY c.account_code",
                'DB'
            ) ?: [];

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::categories ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the categories.'];
        }
    }

    /** The items per category: { <account code>: { items (those with an amount), total_amount } } — the cards of the page. */
    public function summary(): array
    {
        try {
            $rows = App\ExecuteRows(
                "SELECT t.category, COUNT(*) FILTER (WHERE COALESCE(i.total_amount, 0) > 0) AS items, COALESCE(SUM(i.total_amount), 0) AS total_amount
                   FROM {$this->t} t LEFT JOIN {$this->onHand('', 'posted')} i ON i.item_code = t.item_code GROUP BY t.category",
                'DB'
            ) ?: [];
            $out = [];
            foreach ($rows as $r) {
                $out[(string) $r['category']] = ['items' => (int) $r['items'], 'total_amount' => round((float) $r['total_amount'], 2)];
            }

            return ['success' => true, 'data' => $out];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::summary ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the summary.'];
        }
    }

    /**
     * The Issuances list: the stock-in entries not yet taken to the books by a JEV (jev_id NULL), ONE ROW PER ENTRY (nothing is added up per item), newest first.
     * Each: { inventory_id, item_code, item_description, category, category_title, unit_cost, rc_id, rc_code, rc_name, total_amount, created_at } — the item's details from the
     * template, the responsibility center and the amount of the entry itself.
     */
    private function issuanceEntries(string $category, string $search, int $page, int $limit, string $month, string $dateFrom, string $dateTo): array
    {
        $where = 'i.jev_id IS NULL AND i.total_amount > 0';
        if (trim($category) !== '') {
            $where .= ' AND t.category = ' . $this->q(trim($category));
        }
        if (trim($search) !== '') {
            $s      = $this->q('%' . trim($search) . '%');
            $where .= " AND (t.item_code ILIKE {$s} OR t.item_description ILIKE {$s})";
        }
        if ($month !== '') {
            $where .= ' AND i.created_at >= ' . $this->q($month . '-01') . '::date AND i.created_at < (' . $this->q($month . '-01') . "::date + INTERVAL '1 month')";
        }
        if ($dateFrom !== '') {
            $where .= ' AND i.created_at >= ' . $this->q($dateFrom) . '::date';
        }
        if ($dateTo !== '') {
            $where .= ' AND i.created_at < (' . $this->q($dateTo) . "::date + INTERVAL '1 day')";
        }
        $limit  = max(1, $limit);
        $page   = max(1, $page);
        $offset = ($page - 1) * $limit;
        $from   = "FROM {$this->inv} i JOIN {$this->t} t ON t.item_code = i.item_code LEFT JOIN fims.chart_of_accounts c ON c.account_code = t.category
                   LEFT JOIN fims.responsibility_code rc ON rc.rc_id = i.rc_id";
        $total  = (int) App\ExecuteScalar("SELECT COUNT(*) {$from} WHERE {$where}", 'DB');
        $rows   = App\ExecuteRows(
            "SELECT i.inventory_id, i.ris_no, t.item_code, t.item_description, t.category, c.account_title AS category_title, t.unit_cost, i.rc_id, rc.rc_code, rc.rc_name, i.total_amount, i.created_at
               {$from} WHERE {$where} ORDER BY i.created_at DESC, i.inventory_id DESC LIMIT {$limit} OFFSET {$offset}",
            'DB'
        ) ?: [];

        return [
            'success'    => true,
            'data'       => $rows,
            'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit))],
        ];
    }

    /**
     * The items of one category ('' = every category), searchable on the code / description, newest first. $month (YYYY-MM) = the total amount of the entries created
     * in that month only (its 1st to its last day); '' = all of them. $onlyWithAmount = only the items that have an amount (in that month): the page's list does not show
     * an item with nothing in stock; the Add Supplies picker asks for every item of the template. Sorted by the item description.
     * Each: { item_code, item_description, category, category_title, total_amount } — the details from the template, the amount from the inventory.
     */
    public function fetchAlls(string $category = '', string $search = '', int $page = 1, int $limit = 15, string $month = '', bool $onlyWithAmount = false, string $status = '', string $dateFrom = '', string $dateTo = ''): array
    {
        try {
            $month = trim($month);
            $dateFrom = trim($dateFrom);
            $dateTo   = trim($dateTo);
            foreach ([$dateFrom, $dateTo] as $d) {
                if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    return ['success' => false, 'message' => 'The dates must be YYYY-MM-DD.'];
                }
            }
            if ($month !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                return ['success' => false, 'message' => 'The month must be YYYY-MM.'];
            }
            if ($status === 'pending') {          // Issuances: every entry on its own row — the amounts are NOT combined per item
                return $this->issuanceEntries($category, $search, $page, $limit, $month, $dateFrom, $dateTo);
            }
            $where = '1=1';
            if (trim($category) !== '') {
                $where .= ' AND t.category = ' . $this->q(trim($category));
            }
            if (trim($search) !== '') {
                $s      = $this->q('%' . trim($search) . '%');
                $where .= " AND (t.item_code ILIKE {$s} OR t.item_description ILIKE {$s})";
            }
            if ($onlyWithAmount) {
                $where .= ' AND COALESCE(i.total_amount, 0) > 0';
            }
            $limit  = max(1, $limit);
            $page   = max(1, $page);
            $offset = ($page - 1) * $limit;
            $listed = in_array($status, ['posted', 'pending'], true);
            $byRc   = $status === 'pending';             // Issuances: one row per item AND responsibility center; the category tabs (posted): one row per item
            $from   = "FROM {$this->t} t LEFT JOIN {$this->onHand($month, $listed ? $status : '', $byRc, $dateFrom, $dateTo)} i ON i.item_code = t.item_code LEFT JOIN fims.chart_of_accounts c ON c.account_code = t.category
                       LEFT JOIN fims.responsibility_code rc ON rc.rc_id = i.rc_id";
            $total  = (int) App\ExecuteScalar("SELECT COUNT(*) {$from} WHERE {$where}", 'DB');
            $rows   = App\ExecuteRows(
                "SELECT t.item_code, t.item_description, t.category, c.account_title AS category_title, t.unit_cost, i.rc_id, rc.rc_code, rc.rc_name, COALESCE(i.total_amount, 0) AS total_amount
                   {$from} WHERE {$where} ORDER BY LOWER(t.item_description), t.item_code, rc.rc_name LIMIT {$limit} OFFSET {$offset}",
                'DB'
            ) ?: [];

            return [
                'success'    => true,
                'data'       => $rows,
                'pagination' => ['total' => $total, 'per_page' => $limit, 'current_page' => $page, 'last_page' => max(1, (int) ceil($total / $limit))],
            ];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::fetchAlls ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the supplies.'];
        }
    }

    /**
     * Add a supply item to the master list: { item_code, item_description, category }. The code and the description (the name) cannot repeat — compared
     * ignoring case and surrounding spaces — and the category must be one of categories().
     */
    public function create(array $body, ?int $userId = null): array
    {
        try {
            $code = trim((string) ($body['item_code'] ?? ''));
            $desc = trim(preg_replace('/\s+/', ' ', (string) ($body['item_description'] ?? '')));
            $cat  = trim((string) ($body['category'] ?? ''));
            $errors = [];
            if ($code === '') {
                $errors[] = 'Item code is required.';
            } elseif (mb_strlen($code) > 50) {
                $errors[] = 'Item code is too long (50 characters at most).';
            }
            if ($desc === '') {
                $errors[] = 'Item description is required.';
            } elseif (mb_strlen($desc) > 255) {
                $errors[] = 'Item description is too long (255 characters at most).';
            }
            $allowed = array_column($this->categories()['data'] ?? [], 'value');
            if ($cat === '') {
                $errors[] = 'Category is required.';
            } elseif (!in_array($cat, $allowed, true)) {
                $errors[] = 'Category must be one of the supplies categories.';
            }
            if ($errors) {
                return ['success' => false, 'message' => $errors[0], 'errors' => $errors];
            }

            // no duplicates: the code, and the name
            if ($x = App\ExecuteRow("SELECT item_code FROM {$this->t} WHERE LOWER(BTRIM(item_code)) = LOWER(" . $this->q($code) . ')', 'DB')) {
                return ['success' => false, 'message' => "Item code '{$x['item_code']}' already exists."];
            }
            if ($x = App\ExecuteRow("SELECT item_code, item_description FROM {$this->t} WHERE LOWER(BTRIM(item_description)) = LOWER(" . $this->q($desc) . ')', 'DB')) {
                return ['success' => false, 'message' => "'{$x['item_description']}' already exists (item code {$x['item_code']}). The same name cannot be added twice."];
            }

            $cost = $body['unit_cost'] ?? null;
            if ($cost !== null && $cost !== '' && (!is_numeric($cost) || (float) $cost < 0)) {
                return ['success' => false, 'message' => 'Cost per unit must be a number.'];
            }
            $costSql = ($cost === null || $cost === '') ? 'NULL' : number_format((float) $cost, 10, '.', '');

            $by = $userId && $userId > 0 ? (int) $userId : 'NULL';
            App\Execute(
                "INSERT INTO {$this->t} (item_code, item_description, category, unit_cost, created_by, updated_by) VALUES ("
                . $this->q($code) . ', ' . $this->q($desc) . ', ' . $this->q($cat) . ", {$costSql}, {$by}, {$by})",
                'DB'
            );

            return ['success' => true, 'message' => "Supply item {$code} added.", 'data' => ['item_code' => $code, 'item_description' => $desc, 'category' => $cat]];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::create ' . $e->getMessage());

            return ['success' => false, 'message' => 'The supply item could not be saved.'];
        }
    }

    /**
     * Add supplies (Issuances) — ONE RIS No., ONE department and ONE account code for any number of items:
     *   { ris_no (required), rc_id (a department, required), lines: [ line, … ] }   (a body with no `lines` is one line)
     *   line = { item_code, quantity, unit_cost, item_description?, new_item_code? }   an item already in the template (the pencil may rename it / its code), or
     *          { new_item: { item_code, item_description, category }, quantity, unit_cost }   an item not in the template yet — it is created first (the code and the name cannot repeat).
     * Every line is recorded as a NEW entry of the inventory (supplies_inventory, one row per input): amount = quantity (saved, never shown) × the item's UNROUNDED cost per unit; a
     * changed cost re-values the item's earlier entries. All the lines are saved together or none (a message names the line that failed).
     */
    public function stockIn(array $body, ?int $userId = null): array
    {
        try {
            $rcId = trim((string) ($body['rc_id'] ?? ''));          // the department the supplies are issued to
            if ($rcId === '') {
                return ['success' => false, 'message' => 'Department is required.'];
            }
            if (!App\ExecuteScalar('SELECT 1 FROM fims.responsibility_code WHERE LOWER(BTRIM(office_type)) = \'department\' AND rc_id = ' . $this->q($rcId), 'DB')) {
                return ['success' => false, 'message' => 'Department was not found.'];
            }
            $ris = trim(preg_replace('/\s+/', ' ', (string) ($body['ris_no'] ?? '')));      // the RIS No.: required, and the same one can be used by many entries
            if ($ris === '') {
                return ['success' => false, 'message' => 'RIS No. is required.'];
            }
            if (mb_strlen($ris) > 50) {
                return ['success' => false, 'message' => 'RIS No. is too long (50 characters at most).'];
            }
            $lines = is_array($body['lines'] ?? null) ? array_values($body['lines']) : [$body];
            if (!$lines) {
                return ['success' => false, 'message' => 'Add at least one item.'];
            }
            $rcSql  = $this->q($rcId);
            $risSql = $this->q($ris);
            $by     = $userId && $userId > 0 ? (int) $userId : 'NULL';

            App\Execute('BEGIN', 'DB');
            try {
                $saved = [];
                foreach ($lines as $i => $line) {
                    $r = is_array($line) ? $this->stockLine($line, $rcSql, $risSql, $by, $userId) : ['success' => false, 'message' => 'Invalid item.'];
                    if (empty($r['success'])) {
                        App\Execute('ROLLBACK', 'DB');

                        return ['success' => false, 'message' => (count($lines) > 1 ? 'Item ' . ($i + 1) . ': ' : '') . ($r['message'] ?? 'The item could not be saved.')];
                    }
                    $saved[] = $r['data'];
                }
                App\Execute('COMMIT', 'DB');
            } catch (\Throwable $e) {
                App\Execute('ROLLBACK', 'DB');
                throw $e;
            }
            $total = round(array_sum(array_column($saved, 'amount')), 2);
            $n     = count($saved);

            return ['success' => true,
                    'message' => $n === 1
                        ? ($saved[0]['created'] ? "Supply item {$saved[0]['item_code']} created and " : '') . number_format($total, 2) . " added to {$saved[0]['item_code']} (RIS No. {$ris})."
                        : "{$n} items saved under RIS No. {$ris} — total " . number_format($total, 2) . '.',
                    'data'    => ['ris_no' => $ris, 'items' => $saved, 'total_amount' => $total]];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::stockIn ' . $e->getMessage());

            return ['success' => false, 'message' => 'The supplies could not be saved.'];
        }
    }

    /**
     * One line of stockIn(), inside its transaction (a failure returns the message; the caller rolls everything back).
     * Returns { success, data: { item_code, created, amount } }.
     */
    private function stockLine(array $ln, string $rcSql, string $risSql, $by, ?int $userId): array
    {
        // the quantity is saved with the entry (the page never shows it): the amount is ALWAYS quantity × the item's unrounded cost per unit
        $qty = $ln['quantity'] ?? null;
        if (!is_numeric($qty) || (float) $qty <= 0 || (float) $qty != floor((float) $qty)) {
            return ['success' => false, 'message' => 'Quantity must be a whole number greater than zero.'];
        }
        $qtySql  = number_format((float) $qty, 0, '.', '');       // a whole number
        $code    = trim((string) ($ln['item_code'] ?? ''));
        $created = false;
        if ($code !== '') {
            if (!App\ExecuteRow("SELECT item_code FROM {$this->t} WHERE item_code = " . $this->q($code), 'DB')) {
                return ['success' => false, 'message' => "Item '{$code}' is not in the template."];
            }
            // the item code is editable with the name: a changed one renames the template's key (the stock entries follow it — ON UPDATE CASCADE)
            $newCode = trim((string) ($ln['new_item_code'] ?? ''));
            if ($newCode !== '' && $newCode !== $code) {
                if (mb_strlen($newCode) > 50) {
                    return ['success' => false, 'message' => 'Item code is too long (50 characters at most).'];
                }
                if (App\ExecuteRow("SELECT item_code FROM {$this->t} WHERE LOWER(BTRIM(item_code)) = LOWER(" . $this->q($newCode) . ') AND item_code <> ' . $this->q($code), 'DB')) {
                    return ['success' => false, 'message' => "Item code '{$newCode}' already exists."];
                }
                App\Execute("UPDATE {$this->t} SET item_code = " . $this->q($newCode) . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE item_code = " . $this->q($code), 'DB');
                $code = $newCode;
            }
            // the name is editable here too: a changed one renames the item in the template (it cannot be the name of another item)
            if (isset($ln['item_description'])) {
                $name = trim(preg_replace('/\s+/', ' ', (string) $ln['item_description']));
                if ($name === '') {
                    return ['success' => false, 'message' => 'Item name is required.'];
                }
                if (mb_strlen($name) > 255) {
                    return ['success' => false, 'message' => 'Item name is too long (255 characters at most).'];
                }
                if ($x = App\ExecuteRow("SELECT item_code FROM {$this->t} WHERE LOWER(BTRIM(item_description)) = LOWER(" . $this->q($name) . ') AND item_code <> ' . $this->q($code), 'DB')) {
                    return ['success' => false, 'message' => "'{$name}' already exists (item code {$x['item_code']}). The same name cannot be used twice."];
                }
                App\Execute("UPDATE {$this->t} SET item_description = " . $this->q($name) . ", updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE item_code = " . $this->q($code)
                    . ' AND item_description <> ' . $this->q($name), 'DB');
            }
            // the cost per unit is editable here: the template keeps the latest one
            $cost = $ln['unit_cost'] ?? null;
            if (($cost === null || $cost === '') && (float) App\ExecuteScalar("SELECT COALESCE(unit_cost, 0) FROM {$this->t} WHERE item_code = " . $this->q($code), 'DB') <= 0) {
                return ['success' => false, 'message' => 'Cost per unit is required.'];
            }
            if ($cost !== null && $cost !== '') {
                if (!is_numeric($cost) || (float) $cost <= 0) {
                    return ['success' => false, 'message' => 'Cost per unit must be greater than zero.'];
                }
                // unrounded: kept to 10 decimals (the page shows 4); plain decimal strings so the SQL never sees 1.0E-5
                $newCost = number_format((float) $cost, 10, '.', '');
                $oldCost = number_format((float) App\ExecuteScalar("SELECT COALESCE(unit_cost, 0) FROM {$this->t} WHERE item_code = " . $this->q($code), 'DB'), 10, '.', '');
                if ((float) $oldCost > 0 && $oldCost !== $newCost) {
                    // the cost changed: every entry is re-valued — quantity × the new unrounded cost. An entry saved before the quantity existed gets its quantity
                    // from the amount it had (amount / old cost) first.
                    App\Execute(
                        "UPDATE {$this->inv} SET quantity = COALESCE(quantity, ROUND(total_amount / {$oldCost})::BIGINT),
                                total_amount = ROUND(COALESCE(quantity, ROUND(total_amount / {$oldCost})::BIGINT) * {$newCost}, 2), updated_by = {$by}, updated_at = CURRENT_TIMESTAMP
                          WHERE item_code = " . $this->q($code),
                        'DB'
                    );
                }
                App\Execute("UPDATE {$this->t} SET unit_cost = {$newCost}, updated_by = {$by}, updated_at = CURRENT_TIMESTAMP WHERE item_code = " . $this->q($code)
                    . " AND unit_cost IS DISTINCT FROM {$newCost}", 'DB');
            }
        } elseif (is_array($ln['new_item'] ?? null)) {
            if (!is_numeric($ln['unit_cost'] ?? null) || (float) $ln['unit_cost'] <= 0) {
                return ['success' => false, 'message' => 'Cost per unit is required.'];
            }
            $r = $this->create($ln['new_item'] + ['unit_cost' => $ln['unit_cost']], $userId);
            if (empty($r['success'])) {
                return $r;
            }
            $code    = (string) $r['data']['item_code'];
            $created = true;
        } else {
            return ['success' => false, 'message' => 'Select an item from the list, or enter the details of a new item.'];
        }
        // every input is its own entry (inventory_id is the increment); the item's total is the sum of its entries
        App\Execute(
            "INSERT INTO {$this->inv} (item_code, quantity, total_amount, rc_id, ris_no, created_by, updated_by)
             SELECT item_code, {$qtySql}, ROUND({$qtySql} * unit_cost, 2), {$rcSql}, {$risSql}, {$by}, {$by} FROM {$this->t} WHERE item_code = " . $this->q($code),
            'DB'
        );
        $amount = (float) App\ExecuteScalar("SELECT total_amount FROM {$this->inv} WHERE inventory_id = currval(pg_get_serial_sequence('{$this->inv}', 'inventory_id'))", 'DB');

        return ['success' => true, 'data' => ['item_code' => $code, 'created' => $created, 'amount' => $amount]];
    }

    /* ─────────────────────────── Accounting Entries: ONE JEV per month for ALL the categories ─────────────────────────── */

    /**
     * The accounts of each category's monthly entry: [name, Debit (the supplies EXPENSE account), Credit (the INVENTORY account)] — the debit / credit pair the old Monthly Supplies JEV
     * (old_data_for_report/services/SuppliesMonthlyJevService.php, integration.supply_category debit_account / credit_account) posted per category: Dr 5-02-03-… Supplies Expenses,
     * Cr 1-04-04-… Supplies Inventory. The Construction Materials expense account is my choice (the chart has no account of that name): 5-02-03-990 Other Supplies and Materials Expenses.
     */
    public const JEV = [
        '1-04-04-010-01' => ['Office Supplies',                            '5-02-03-010-01', '1-04-04-010-01'],
        '1-04-04-010-02' => ['Electrical Supplies',                        '5-02-03-010-02', '1-04-04-010-02'],
        '1-04-04-010-03' => ['Janitorial Supplies',                        '5-02-03-010-03', '1-04-04-010-03'],
        '1-04-04-070'    => ['Medical, Dental and Laboratory Supplies',    '5-02-03-080',    '1-04-04-070'],
        '1-04-04-130'    => ['Construction Materials',                     '5-02-03-990',    '1-04-04-130'],
    ];

    /** The marker kept on a monthly JEV (its doc_ref_no, ≤ 50 chars): which month it is for — ALL the categories are in ONE JEV (the particulars can be edited, so they cannot identify it). */
    private function marker(string $month): string
    {
        return 'SUP-JEV|' . $month;
    }

    private function validMonth(string $month): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month);
    }

    private function monthLabel(string $month): string
    {
        return (new \DateTime($month . '-01'))->format('F Y');
    }

    /** The monthly JEVs already created: marker => { jev_id, jev_no, jev_date, book_name, jev_approval, total_debit, particulars, doc_ref_no }. */
    private function jevs(): array
    {
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT j.jev_id, j.jev_no, TO_CHAR(j.jev_date, 'YYYY-MM-DD') AS jev_date, bk.name AS book_name, st.name AS jev_approval, COALESCE(j.total_debit, 0) AS total_debit, j.particulars, j.doc_ref_no
               FROM fims.journal_entry_vouchers j LEFT JOIN fims.books bk ON bk.book_id = j.book_id LEFT JOIN fims.settings_status st ON st.id = j.status_id
              WHERE j.dv_id IS NULL AND j.doc_ref_no LIKE 'SUP-JEV|%' ORDER BY j.jev_id",
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['doc_ref_no']] = $r;
        }

        return $out;
    }

    private function jevDetail(array $jev): array
    {
        $h = App\ExecuteRow("SELECT book_id, particulars, TO_CHAR(jev_date, 'YYYY-MM-DD') AS jev_date FROM fims.journal_entry_vouchers WHERE jev_id = " . (int) $jev['jev_id'], 'DB') ?: [];

        return [
            'jev_id' => (int) $jev['jev_id'], 'jev_no' => $jev['jev_no'], 'jev_status' => $jev['jev_approval'] ?? null, 'jev_date' => $h['jev_date'] ?? $jev['jev_date'],
            'book_id' => $h['book_id'] ?? null, 'book_name' => $jev['book_name'] ?? null, 'particulars' => $h['particulars'] ?? $jev['particulars'],
            'lines' => App\ExecuteRows('SELECT l.account_code, c.account_title, l.debit, l.credit FROM fims.journal_entry_voucher_lines l LEFT JOIN fims.chart_of_accounts c ON c.account_code = l.account_code WHERE l.jev_id = ' . (int) $jev['jev_id'] . ' ORDER BY l.line_number', 'DB') ?: [],
        ];
    }

    /**
     * The entries a month's JEV is made of: created from the 1st to the last day of the month AND not yet taken to the books (jev_id NULL — an issuance) — or, once the month's
     * JEV exists, the entries that JEV took (jev_id = it), so its report still shows. An entry added after the JEV was created stays an issuance.
     */
    private function monthScope(string $month): string
    {
        $jev  = $this->jevs()[$this->marker($month)] ?? null;
        $link = $jev ? 'i.jev_id = ' . (int) $jev['jev_id'] : 'i.jev_id IS NULL';

        return 'i.created_at >= ' . $this->q($month . '-01') . '::date AND i.created_at < (' . $this->q($month . '-01') . "::date + INTERVAL '1 month') AND {$link}";
    }

    /** The amount recorded in a month per category (see monthScope()): account code => amount. */
    private function monthByCategory(string $month): array
    {
        $out = [];
        foreach (App\ExecuteRows(
            "SELECT t.category, COALESCE(SUM(i.total_amount), 0) AS amount FROM {$this->inv} i JOIN {$this->t} t ON t.item_code = i.item_code
              WHERE " . $this->monthScope($month) . ' GROUP BY t.category',
            'DB'
        ) ?: [] as $r) {
            $out[(string) $r['category']] = round((float) $r['amount'], 2);
        }

        return $out;
    }

    /** The GL (parent) account of a posting account: 5-02-03-010-01 -> 5-02-03-010; an account without a sub-account is its own GL. */
    private function glOf(string $code): string
    {
        $p = explode('-', $code);

        return count($p) > 4 ? implode('-', array_slice($p, 0, 4)) : $code;
    }

    private function glName(string $code): string
    {
        $gl = $this->glOf($code);

        return (string) (App\ExecuteScalar('SELECT account_title FROM fims.chart_of_accounts WHERE account_code = ' . $this->q($gl), 'DB') ?: '');
    }

    /** GET /supplies/accounting-entries — the SUBMITTED monthly JEVs (one per month, all the categories together), the latest month first. */
    public function accountingEntries(): array
    {
        try {
            $rows = [];
            foreach ($this->jevs() as $marker => $jev) {
                $month = (string) (explode('|', (string) $marker)[1] ?? '');
                if (!$this->validMonth($month)) {
                    continue;
                }
                $rows[] = ['month' => $month, 'period' => $this->monthLabel($month), 'amount' => (float) $jev['total_debit'], 'jev_id' => (int) $jev['jev_id'], 'jev_no' => $jev['jev_no'],
                           'jev_date' => $jev['jev_date'], 'book_name' => $jev['book_name'], 'particulars' => $jev['particulars'], 'jev_status' => $jev['jev_approval']];
            }
            usort($rows, fn ($a, $b) => [$b['month'], $b['jev_id']] <=> [$a['month'], $a['jev_id']]);

            return ['success' => true, 'data' => $rows];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::accountingEntries ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the accounting entries.'];
        }
    }

    /**
     * GET /supplies/accounting-proforma?month=YYYY-MM — the month's entry: ONE JEV for ALL the categories. Debit = the Supplies Expense account of each category with an amount that month,
     * Credit = its Supplies Inventory account; the amount of a category = the sum of its items' entries created in the month. Returns { month, period, particulars, amount, lines[], reference[], report[] (the items of the month), 
     * accounts[], books[], created (the submitted JEV or null), can_create }.
     */
    public function accountingProforma(string $month): array
    {
        try {
            $month = trim($month);
            if (!$this->validMonth($month)) {
                return ['success' => false, 'message' => 'Choose a month.'];
            }
            $by = $this->monthByCategory($month);
            $debits = $credits = $reference = [];
            foreach (self::JEV as $cat => [$name, $dr, $cr]) {
                $amt = round($by[$cat] ?? 0, 2);
                $reference[] = ['account' => $cat, 'name' => $name, 'amount' => $amt, 'debit_account' => $dr, 'credit_account' => $cr,
                                'debit_gl' => $this->glOf($dr), 'debit_gl_name' => $this->glName($dr), 'credit_gl' => $this->glOf($cr), 'credit_gl_name' => $this->glName($cr)];
                if ($amt <= 0) {
                    continue;
                }
                $debits[$dr]  = round(($debits[$dr] ?? 0) + $amt, 2);
                $credits[$cr] = round(($credits[$cr] ?? 0) + $amt, 2);
            }
            // the report of the month (left side of the window): every item with an amount in the month — item code, description, total amount — by category
            $report = App\ExecuteRows(
                "SELECT COALESCE(NULLIF(BTRIM(i.ris_no), ''), '') AS ris_no, COALESCE(i.rc_id, '') AS rc_id, COALESCE(rc.rc_name, '') AS rc_name, t.category, SUM(i.total_amount) AS total_amount
                   FROM {$this->inv} i JOIN {$this->t} t ON t.item_code = i.item_code LEFT JOIN fims.responsibility_code rc ON rc.rc_id = i.rc_id
                  WHERE " . $this->monthScope($month) . "
                  GROUP BY 1, 2, 3, t.category HAVING SUM(i.total_amount) > 0 ORDER BY 1, 3, t.category",
                'DB'
            ) ?: [];
            // the items of the month (one row per entry), shown under the pro-forma
            $items = App\ExecuteRows(
                "SELECT COALESCE(NULLIF(BTRIM(i.ris_no), ''), '') AS ris_no, i.item_code, t.item_description, t.category, t.unit_cost, COALESCE(rc.rc_name, '') AS rc_name, i.total_amount
                   FROM {$this->inv} i JOIN {$this->t} t ON t.item_code = i.item_code LEFT JOIN fims.responsibility_code rc ON rc.rc_id = i.rc_id
                  WHERE " . $this->monthScope($month) . ' AND i.total_amount > 0 ORDER BY 1, t.category, LOWER(t.item_description), i.inventory_id',
                'DB'
            ) ?: [];
            $accounts = App\ExecuteRows(
                "SELECT account_code AS code, account_title AS title FROM fims.chart_of_accounts
                  WHERE posting_allowed = TRUE AND status = 'Active' AND (account_code LIKE '5-02-03-%' OR account_code LIKE '" . self::GROUP . "-%')
                    AND account_title NOT ILIKE 'Allowance for Impairment%' ORDER BY account_code",
                'DB'
            ) ?: [];
            $titles = array_column($accounts, 'title', 'code');
            $lines  = [];
            foreach ($debits as $code => $amt) {
                $lines[] = ['account_code' => $code, 'account_title' => $titles[$code] ?? $code, 'debit' => $amt, 'credit' => 0];
            }
            foreach ($credits as $code => $amt) {
                $lines[] = ['account_code' => $code, 'account_title' => $titles[$code] ?? $code, 'debit' => 0, 'credit' => $amt];
            }
            $amount = round(array_sum($debits), 2);
            $jev    = $this->jevs()[$this->marker($month)] ?? null;
            $label  = $this->monthLabel($month);

            return ['success' => true, 'data' => [
                'month' => $month, 'period' => $label,
                'particulars' => 'To recognize issuances of supplies and materials for the month of ' . $label . ' as per attached working paper',   // the wording of the old Monthly Supplies JEV
                'amount' => $amount, 'lines' => $lines, 'reference' => $reference, 'report' => $report, 'items' => $items, 'accounts' => $accounts,
                'books'  => App\ExecuteRows('SELECT book_id::text AS value, name AS label FROM fims.books ORDER BY book_id', 'DB') ?: [],
                'created' => $jev ? $this->jevDetail($jev) : null,
                'can_create' => !$jev && $amount > 0 && $month <= date('Y-m'),   // a month can be submitted while it is still running (not a future one); once submitted it cannot be submitted again
            ]];
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::accountingProforma ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to load the pro-forma.'];
        }
    }

    /** POST /supplies/accounting-submit { month, book_id, particulars?, entries? } — creates + submits the month's JEV (all the categories together, once per month). */
    public function accountingSubmit(array $body, int $userId): array
    {
        try {
            $month = trim((string) ($body['month'] ?? ''));
            $book  = (int) ($body['book_id'] ?? 0);
            $pf    = $this->accountingProforma($month);
            if (empty($pf['success'])) {
                return $pf;
            }
            $d = $pf['data'];
            if ($book <= 0) {
                return ['success' => false, 'message' => 'Select the Book of Accounts.'];
            }
            if ($d['created']) {
                return ['success' => false, 'message' => 'The supplies of ' . $d['period'] . ' were already recorded as Journal Entry Voucher ' . $d['created']['jev_no'] . '.', 'httpCode' => 409];
            }
            if ($d['amount'] <= 0) {
                return ['success' => false, 'message' => 'There are no supplies to record for ' . $d['period'] . '.'];
            }
            if (!$d['can_create']) {
                return ['success' => false, 'message' => 'The supplies of ' . $d['period'] . ' cannot be recorded yet.'];
            }
            $particulars = trim((string) ($body['particulars'] ?? '')) !== '' ? trim((string) $body['particulars']) : $d['particulars'];
            $lines = $d['lines'];
            if (isset($body['entries']) && is_array($body['entries'])) {   // the entries as the user changed them: the account and the amount
                $allowed = array_fill_keys(array_column($d['accounts'], 'code'), true);
                $lines = [];
                $dr = $cr = 0.0;
                foreach ($body['entries'] as $e) {
                    $code = trim((string) ($e['account_code'] ?? ''));
                    $deb  = round((float) ($e['debit'] ?? 0), 2);
                    $crd  = round((float) ($e['credit'] ?? 0), 2);
                    if ($code === '' && $deb == 0.0 && $crd == 0.0) {
                        continue;
                    }
                    if (!isset($allowed[$code])) {
                        return ['success' => false, 'message' => 'Choose a supplies account for every row.'];
                    }
                    if ($deb < 0 || $crd < 0 || ($deb > 0) === ($crd > 0)) {
                        return ['success' => false, 'message' => 'Every row needs either a Debit or a Credit amount.'];
                    }
                    $lines[] = ['account_code' => $code, 'debit' => $deb, 'credit' => $crd];
                    $dr += $deb;
                    $cr += $crd;
                }
                if (!$lines || round($dr, 2) <= 0 || abs($dr - $cr) > 0.004) {
                    return ['success' => false, 'message' => 'The entries must have an amount and Debit and Credit must be equal.'];
                }
            }
            $mEnd    = (new \DateTime($month . '-01'))->modify('last day of this month');
            $today   = new \DateTime('today');
            $jevDate = ($mEnd < $today ? $mEnd : $today)->format('Y-m-d');
            $voucher = new DisbursementVoucherService();
            $result  = $voucher->createStandaloneJev([
                'jev_date' => $jevDate, 'book_id' => $book, 'particulars' => $particulars,
                'lines' => array_map(fn ($l) => ['account_code' => $l['account_code'], 'debit' => $l['debit'], 'credit' => $l['credit']], $lines),
            ], $userId);
            if (!empty($result['success'])) {
                $jevId = (int) $result['data']['jev_id'];
                App\Execute('UPDATE fims.journal_entry_vouchers SET doc_ref_no = ' . $this->q($this->marker($month)) . " WHERE jev_id = {$jevId}", 'DB');   // the marker: which month it is for
                // the JEV takes the month's issuances to the books: they now show in the category lists
                App\Execute("UPDATE {$this->inv} SET jev_id = {$jevId} WHERE jev_id IS NULL AND created_at >= " . $this->q($month . '-01') . '::date AND created_at < (' . $this->q($month . '-01') . "::date + INTERVAL '1 month')", 'DB');
                $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $userId);
                $result['data']['jev_status'] = !empty($sub['success']) ? 'FOR_SECTION_CHIEF' : 'DRAFT';
                $result['data']['jev_date']   = $jevDate;
                $result['message'] = !empty($sub['success'])
                    ? 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.'
                    : 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }

            return $result;
        } catch (\Throwable $e) {
            App\LogError('SuppliesService::accountingSubmit ' . $e->getMessage());

            return ['success' => false, 'message' => 'Failed to create the JEV.'];
        }
    }
}
