<?php

namespace PHPMaker2024\FIMS;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use PHPMaker2024\FIMS\Attributes\Delete;
use PHPMaker2024\FIMS\Attributes\Get;
use PHPMaker2024\FIMS\Attributes\Map;
use PHPMaker2024\FIMS\Attributes\Options;
use PHPMaker2024\FIMS\Attributes\Patch;
use PHPMaker2024\FIMS\Attributes\Post;
use PHPMaker2024\FIMS\Attributes\Put;

/**
 * coe_ba_dashboard_page controller
 */
class CoeBaDashboardPageController extends ControllerBase
{
    // custom
    #[Map(["GET", "POST", "OPTIONS"], "/CoeBaDashboardPage[/{params:.*}]", [PermissionMiddleware::class], "custom.coe_ba_dashboard_page")]
    public function custom(Request $request, Response $response, array $args): Response
    {
        return $this->runPage($request, $response, $args, "CoeBaDashboardPage");
    }
}
