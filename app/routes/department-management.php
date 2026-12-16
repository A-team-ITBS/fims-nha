<?php
// __BASE__/app/routes/department-management.php
namespace PHPMaker2024\FIMS;

// app/lib is not auto-discovered (api.php only loads app/services and app/routes), so this route loads its service itself
require_once dirname(__DIR__) . '/lib/DepartmentManagementService.php';

// The Department Management page lists the Responsibility Center (fims.responsibility_code) as a parent tree, with each Division (under a responsibility
// center) and each Section (under a Division) — both in fims.rc_division_section — under its parent; these routes are its Add / Edit.
// Create a department (an office of that list) directly from the Department Management page
// (no redirect to DepartmentsAdd)
$app->post("/department-management/departments", function ($request, $response) {
    $data = $request->getParsedBody();
    $service = new Service\DepartmentManagementService();
    $result = $service->createDepartment($data);
    return $response->withHeader('Content-Type', 'application/json')->write($result);
});

// Update a department (office) directly from the Department Management page — {id} is the office's rc_id (text, e.g. "013" or "RC-001")
// (no redirect to DepartmentsEdit)
$app->put("/department-management/departments/{id}", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\DepartmentManagementService();
    $result = $service->updateDepartment($args['id'], $data);
    return $response->withHeader('Content-Type', 'application/json')->write($result);
});

// A Division or a Section (fims.rc_division_section — one table, the body's `unit_type` says which) — {id} is its unit_id. A Division names the responsibility
// center it belongs to (rc_id), a Section the Division (parent_unit_id).
$app->post("/department-management/units", function ($request, $response) {
    $data = $request->getParsedBody();
    $service = new Service\DepartmentManagementService();
    $result = $service->createUnit($data);
    return $response->withHeader('Content-Type', 'application/json')->write($result);
});

$app->put("/department-management/units/{id}", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\DepartmentManagementService();
    $result = $service->updateUnit($args['id'], $data);
    return $response->withHeader('Content-Type', 'application/json')->write($result);
});
