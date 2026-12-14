<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * The Postman collection is documentation, and documentation goes out of date
 * without anybody noticing. These tests fail when a route is added and the
 * collection is not.
 *
 * What the requests answer is checked by the collection's own tests, over real
 * HTTP: "npx newman run postman/roles-and-permissions.postman_collection.json".
 */
class PostmanCollectionTest extends TestCase
{
    private const FILE = 'postman/roles-and-permissions.postman_collection.json';

    public function test_the_collection_has_a_request_for_every_route(): void
    {
        $covered = [];

        foreach ($this->requests() as $request) {
            try {
                $route = Route::getRoutes()->match(Request::create($request['path'], $request['method']));
            } catch (HttpExceptionInterface) {
                // A request that is meant to miss: an id that is not a number, a method without a route.
                continue;
            }

            $covered[] = $request['method'].' /'.ltrim($route->uri(), '/');
        }

        $this->assertEqualsCanonicalizing($this->routes(), array_values(array_unique($covered)));
    }

    public function test_every_request_goes_to_the_base_url_variable(): void
    {
        $variables = array_column($this->collection()['variable'], 'value', 'key');

        $this->assertSame('http://localhost:8000', $variables['baseUrl']);

        foreach ($this->requests() as $request) {
            $this->assertSame(['{{baseUrl}}'], $request['host'], $request['name']);
        }
    }

    /**
     * The routes of the application as "METHOD /uri", without the ones Laravel
     * adds to serve files from the local disk.
     *
     * @return list<string>
     */
    private function routes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'storage/')) {
                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = $method.' /'.ltrim($route->uri(), '/');
            }
        }

        return $routes;
    }

    /**
     * Every request of the collection, with the folders flattened and the path
     * variables (":user") replaced by their values.
     *
     * @param  list<array<string, mixed>>|null  $items
     * @return list<array{name: string, method: string, host: list<string>, path: string}>
     */
    private function requests(?array $items = null): array
    {
        $requests = [];

        foreach ($items ?? $this->collection()['item'] as $item) {
            if (isset($item['item'])) {
                array_push($requests, ...$this->requests($item['item']));

                continue;
            }

            $url = $item['request']['url'];
            $values = array_column($url['variable'] ?? [], 'value', 'key');

            $segments = array_map(
                fn (string $segment): string => str_starts_with($segment, ':') ? $values[substr($segment, 1)] : $segment,
                $url['path'],
            );

            $requests[] = [
                'name' => $item['name'],
                'method' => $item['request']['method'],
                'host' => $url['host'],
                'path' => '/'.implode('/', $segments),
            ];
        }

        return $requests;
    }

    /**
     * @return array{item: list<array<string, mixed>>, variable: list<array{key: string, value: string}>}
     */
    private function collection(): array
    {
        return json_decode((string) file_get_contents(base_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR);
    }
}
