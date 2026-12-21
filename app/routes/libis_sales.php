<?php

namespace PHPMaker2024\FIMS;

// LIBIS lot-sales API: TURNED OFF. The Merchandise Inventory "Sales Register" is now an Excel upload (app/routes/sales_register.php, SalesRegisterService) and the LIBIS-fed
// Sales Adjustment tab was removed. app/services/LibisSalesService.php is kept but nothing calls it; to switch LIBIS back on, restore the routes from git history
// (the file as of the commit before "Sales Register upload").
$app->map(['GET', 'POST'], '/libis-sales/{path:.*}', function ($request, $response, $args) {
    return $response->withJson(['success' => false, 'message' => 'The LIBIS connection is turned off. Upload the Sales Register (Excel) in the Merchandise Inventory page instead.'], 410);
})->add($jwtMiddleware);
