<?php

namespace App\Http;

use Phaseolies\Http\Contracts\GatewayInterface;
use Phaseolies\Middleware\CsrfTokenMiddleware;
use Phaseolies\Middleware\Middleware;

class Gateway extends Middleware implements GatewayInterface
{
    public function getGlobalMiddleware(): array
    {
        return [];
    }

    public function getMiddlewareGroups(): array
    {
        return ['web' => [CsrfTokenMiddleware::class], 'api' => []];
    }

    public function getRouteMiddleware(): array
    {
        return ['web' => [], 'api' => []];
    }
}
