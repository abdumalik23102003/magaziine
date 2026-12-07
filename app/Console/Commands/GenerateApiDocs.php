<?php

namespace App\Console\Commands;

use App\Support\ApiSummaries;
use Illuminate\Console\Command;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;

/** `php artisan api:docs`: marshrutlardan docs/api/openapi.json va docs/api/postman_collection.json yasaydi. */
class GenerateApiDocs extends Command
{
    protected $signature = 'api:docs {--check : Fayllar yangi ekanini tekshiradi, yozmaydi}';

    protected $description = 'API v1 uchun OpenAPI va Postman to\'plamini yaratadi';

    public function handle(): int
    {
        $routes = $this->routes();
        $openapi = json_encode($this->openapi($routes), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        $postman = json_encode($this->postman($routes), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
        $dir = base_path('docs/api');

        if ($this->option('check')) {
            $fresh = File::exists("$dir/openapi.json") && File::get("$dir/openapi.json") === $openapi
                && File::exists("$dir/postman_collection.json") && File::get("$dir/postman_collection.json") === $postman;
            $this->line($fresh ? 'Hujjatlar yangi.' : 'Hujjatlar eskirgan: php artisan api:docs');

            return $fresh ? self::SUCCESS : self::FAILURE;
        }

        File::ensureDirectoryExists($dir);
        File::put("$dir/openapi.json", $openapi);
        File::put("$dir/postman_collection.json", $postman);
        $this->info(count($routes).' ta endpoint yozildi: docs/api/openapi.json, docs/api/postman_collection.json');

        return self::SUCCESS;
    }

    /**
     * @return list<array{name: string, method: string, path: string, summary: string, auth: bool, abilities: list<string>, params: list<string>, tag: string}>
     */
    private function routes(): array
    {
        $summaries = ApiSummaries::all();
        $list = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (! str_starts_with($route->uri(), 'api/v1/') || ! str_starts_with((string) $route->getName(), 'api.')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $abilities = collect($middleware)->filter(fn ($m) => is_string($m) && str_starts_with($m, 'api.ability:'))
                ->flatMap(fn (string $m) => explode(',', Str::after($m, 'api.ability:')))->values()->all();

            preg_match_all('/\{(\w+)\}/', $route->uri(), $matches);

            $list[] = [
                'name' => (string) $route->getName(),
                'method' => strtolower($route->methods()[0]),
                'path' => '/'.Str::after($route->uri(), 'api/v1/'),
                'summary' => $summaries[$route->getName()] ?? (string) $route->getName(),
                'auth' => in_array('api.auth', $middleware, true),
                'abilities' => $abilities,
                'params' => $matches[1],
                'tag' => Str::of($route->uri())->after('api/v1/')->before('/')->toString(),
            ];
        }

        usort($list, fn (array $a, array $b): int => [$a['path'], $a['method']] <=> [$b['path'], $b['method']]);

        return $list;
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @return array<string, mixed>
     */
    private function openapi(array $routes): array
    {
        $paths = [];

        foreach ($routes as $route) {
            $operation = [
                'operationId' => $route['name'],
                'summary' => $route['summary'],
                'tags' => [$route['tag']],
                'parameters' => array_map(fn (string $p): array => ['name' => $p, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']], $route['params']),
                'responses' => [
                    '200' => ['description' => 'OK: { "data": ..., "meta"?: ... }'],
                    '401' => ['description' => 'unauthenticated'],
                    '403' => ['description' => 'forbidden'],
                    '422' => ['description' => 'validation_failed: error.fields'],
                ],
            ];

            if ($route['auth']) {
                $operation['security'] = [['bearerAuth' => []]];
            }

            if ($route['abilities'] !== []) {
                $operation['x-abilities'] = $route['abilities'];
            }

            $paths[$route['path']][$route['method']] = $operation;
        }

        return [
            'openapi' => '3.0.3',
            'info' => ['title' => 'Magaziine API', 'version' => 'v1', 'description' => 'Savdo, kuryer va kassa API. Summalar butun so\'mda (UZS). Batafsil: docs/api/README.md'],
            'servers' => [['url' => '/api/v1']],
            'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Authorization: Bearer {id}|{secret}']]],
            'paths' => $paths,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $routes
     * @return array<string, mixed>
     */
    private function postman(array $routes): array
    {
        $folders = [];

        foreach ($routes as $route) {
            $item = [
                'name' => $route['summary'],
                'request' => [
                    'method' => strtoupper($route['method']),
                    'header' => [['key' => 'Accept', 'value' => 'application/json']],
                    'url' => [
                        'raw' => '{{base_url}}/api/v1'.preg_replace('/\{(\w+)\}/', ':$1', $route['path']),
                        'host' => ['{{base_url}}'],
                        'path' => array_merge(['api', 'v1'], array_map(fn (string $s): string => preg_replace('/^\{(\w+)\}$/', ':$1', $s), array_values(array_filter(explode('/', $route['path']))))),
                        'variable' => array_map(fn (string $p): array => ['key' => $p, 'value' => '1'], $route['params']),
                    ],
                ],
            ];

            if (! in_array($route['method'], ['get', 'delete'], true)) {
                $item['request']['header'][] = ['key' => 'Content-Type', 'value' => 'application/json'];
                $item['request']['body'] = ['mode' => 'raw', 'raw' => "{\n}"];
            }

            if ($route['auth']) {
                $item['request']['auth'] = ['type' => 'bearer', 'bearer' => [['key' => 'token', 'value' => '{{token}}', 'type' => 'string']]];
            }

            $folders[$route['tag']][] = $item;
        }

        ksort($folders);

        return [
            'info' => ['name' => 'Magaziine API v1', 'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json'],
            'variable' => [['key' => 'base_url', 'value' => 'http://localhost'], ['key' => 'token', 'value' => '']],
            'item' => array_map(fn (string $name, array $items): array => ['name' => $name, 'item' => $items], array_keys($folders), array_values($folders)),
        ];
    }
}
