<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Router;

/**
 * What a person gets when they open the bare host in a browser: the list of
 * endpoints, read from the router so that it cannot go out of date.
 */
final class IndexController extends Controller
{
    public function __invoke(Router $router): JsonResponse
    {
        $endpoints = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $endpoints[] = $method.' /'.$route->uri();
            }
        }

        return response()->json([
            'name' => 'Roles and permissions API',
            'endpoints' => $endpoints,
        ]);
    }
}
