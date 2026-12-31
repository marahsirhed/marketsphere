<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GlobalDiscoveryTest extends TestCase
{
    private array $searchBody = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'elasticsearch.search_enabled' => true,
            'elasticsearch.search_timeout' => 3,
            'elasticsearch.search_connect_timeout' => 1,
            'elasticsearch.search_max_result_window' => 10000,
            'elasticsearch.product_index' => 'marketsphere-full-products',
            'elasticsearch.store_index' => 'marketsphere-full-stores',
        ]);

        DB::statement('DROP TABLE IF EXISTS products');
        DB::statement('DROP TABLE IF EXISTS stores');
        DB::statement(
            'CREATE TABLE stores (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                currency TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
        DB::statement(
            'CREATE TABLE products (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                store_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                title TEXT NOT NULL,
                category TEXT NOT NULL,
                price DECIMAL(10, 2) NOT NULL,
                stock_qty INTEGER NOT NULL,
                is_active INTEGER NOT NULL,
                created_at TEXT NOT NULL
            )'
        );

        DB::table('stores')->insert([
            [
                'id' => 1,
                'tenant_id' => 7,
                'name' => 'North Studio',
                'slug' => 'north-studio',
                'currency' => 'JOD',
                'created_at' => '2026-01-01 10:00:00',
            ],
            [
                'id' => 2,
                'tenant_id' => 9,
                'name' => 'East Market',
                'slug' => 'east-market',
                'currency' => 'USD',
                'created_at' => '2026-01-02 10:00:00',
            ],
        ]);
        DB::table('products')->insert([
            [
                'id' => 11,
                'tenant_id' => 7,
                'store_id' => 1,
                'sku' => 'NORTH-LAMP',
                'title' => 'Sunrise Lamp',
                'category' => 'Lighting',
                'price' => '25.00',
                'stock_qty' => 4,
                'is_active' => 1,
                'created_at' => '2026-01-01 10:00:00',
            ],
            [
                'id' => 22,
                'tenant_id' => 9,
                'store_id' => 2,
                'sku' => 'EAST-LAMP',
                'title' => 'Sunrise Lamp',
                'category' => 'Lighting',
                'price' => '30.00',
                'stock_qty' => 3,
                'is_active' => 1,
                'created_at' => '2026-01-02 10:00:00',
            ],
            [
                'id' => 33,
                'tenant_id' => 7,
                'store_id' => 1,
                'sku' => 'OLD-LAMP',
                'title' => 'Sunrise Lamp Archived',
                'category' => 'Lighting',
                'price' => '20.00',
                'stock_qty' => 0,
                'is_active' => 0,
                'created_at' => '2026-01-03 10:00:00',
            ],
        ]);
    }

    public function test_global_product_search_falls_back_and_excludes_inactive_hits(): void
    {
        $this->fakeSearch('marketsphere-full-products', [22, 33], 2);

        $this->getJson('/api/search/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('data.0.id', 11)
            ->assertJsonPath('data.1.id', 22)
            ->assertJsonPath('data.1.store.slug', 'east-market')
            ->assertJsonPath('data.1.store.currency', 'USD')
            ->assertJsonPath('data.0.is_active', true)
            ->assertJsonPath('page', 1)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 2)
            ->assertJsonMissingPath('data.0.tenant_id');

        $filters = $this->searchBody['query']['bool']['filter'];
        $this->assertContains(['term' => ['is_active' => true]], $filters);
        $this->assertSame(
            'AUTO',
            $this->searchBody['query']['bool']['should'][2]['match']['title']['fuzziness']
        );
        $this->assertSame(
            ['_score' => ['order' => 'desc']],
            $this->searchBody['sort'][0]
        );
    }

    public function test_global_product_search_falls_back_to_mysql_for_stale_hits(): void
    {
        $this->fakeSearch('marketsphere-full-products', [33], 1);

        $this->getJson('/api/search/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', 11)
            ->assertJsonMissing(['id' => 33]);
    }

    public function test_global_product_search_falls_back_when_indexed_search_fields_are_stale(): void
    {
        $source = (array) DB::table('products')->where('id', 11)->first();
        $source['id'] = 11;
        $source['is_active'] = true;
        $source['title'] = 'Former Product Name';
        Http::fake(fn () => Http::response([
            'hits' => [
                'total' => ['value' => 1, 'relation' => 'eq'],
                'hits' => [[
                    '_id' => '11',
                    '_source' => $source,
                ]],
            ],
        ]));

        $this->getJson('/api/search/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', 11)
            ->assertJsonPath('data.0.title', 'Sunrise Lamp');
    }

    public function test_store_search_uses_index_ids_and_public_mysql_fields(): void
    {
        $this->fakeSearch('marketsphere-full-stores', [2], 1);

        $this->getJson('/api/search/stores?q=East')
            ->assertOk()
            ->assertJsonPath('data.0.id', 2)
            ->assertJsonPath('data.0.name', 'East Market')
            ->assertJsonPath('data.0.slug', 'east-market')
            ->assertJsonPath('total', 1);

        $this->assertSame(
            'AUTO',
            $this->searchBody['query']['match']['name']['fuzziness']
        );
    }

    public function test_global_product_search_keeps_explicit_sorting(): void
    {
        $this->fakeSearch('marketsphere-full-products', [22, 11], 2);

        $this->getJson('/api/search/products?q=Sunrise&sort=price_asc')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->assertSame(
            ['price' => ['order' => 'asc']],
            $this->searchBody['sort'][0]
        );

        config(['elasticsearch.search_enabled' => false]);
        $this->getJson('/api/search/products?q=Sunrise&sort=price_desc')
            ->assertOk()
            ->assertJsonPath('data.0.id', 22)
            ->assertJsonPath('data.1.id', 11);
    }

    public function test_disabled_search_uses_mysql_without_calling_elasticsearch(): void
    {
        config(['elasticsearch.search_enabled' => false]);

        $this->getJson('/api/search/products?q=LAMP')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');
        Http::assertNothingSent();

        $this->getJson('/api/search/stores?q=Market')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', 'east-market');
        Http::assertNothingSent();
    }

    public function test_unavailable_search_uses_mysql_for_products_and_stores(): void
    {
        Http::fake(fn () => Http::response(['error' => 'unavailable'], 503));

        $this->getJson('/api/search/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', 11);

        $this->getJson('/api/search/stores?q=East')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', 'east-market');
    }

    public function test_store_index_command_is_repeatable_and_uses_deterministic_ids(): void
    {
        $created = false;
        $createCalls = 0;
        $bulkIds = [];
        $definition = json_decode(
            file_get_contents(config('elasticsearch.store_mapping')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        Http::fake(function (ClientRequest $request) use (
            &$created,
            &$createCalls,
            &$bulkIds,
            $definition
        ) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/marketsphere-full-stores') {
                if ($request->method() === 'PUT') {
                    $created = true;
                    $createCalls++;

                    return Http::response(['acknowledged' => true]);
                }

                return Http::response(['exists' => true], $created ? 200 : 404);
            }

            if ($path === '/marketsphere-full-stores/_mapping') {
                return Http::response([
                    'marketsphere-full-stores' => [
                        'mappings' => $definition['mappings'],
                    ],
                ]);
            }

            if ($path === '/marketsphere-full-stores/_settings') {
                return Http::response([
                    'marketsphere-full-stores' => [
                        'settings' => [
                            'index.number_of_shards' => '1',
                            'index.number_of_replicas' => '0',
                        ],
                    ],
                ]);
            }

            if ($path === '/_bulk') {
                $lines = array_values(array_filter(explode("\n", trim($request->body()))));
                $items = [];

                foreach (array_chunk($lines, 2) as [$metadata]) {
                    $action = json_decode($metadata, true, 512, JSON_THROW_ON_ERROR)['index'];
                    $bulkIds[] = $action['_id'];
                    $items[] = ['index' => [
                        '_id' => $action['_id'],
                        'status' => 201,
                    ]];
                }

                return Http::response(['items' => $items, 'errors' => false]);
            }

            return Http::response(['error' => 'unexpected_request'], 500);
        });

        $this->assertSame(
            0,
            Artisan::call('marketsphere:store-index', ['--batch-size' => 1])
        );
        $this->assertStringContainsString('2 indexed, 0 failed', Artisan::output());
        $this->assertSame(
            0,
            Artisan::call('marketsphere:store-index', ['--batch-size' => 1])
        );
        $this->assertStringContainsString('2 indexed, 0 failed', Artisan::output());
        $this->assertSame(1, $createCalls);
        $this->assertSame(['1', '2', '1', '2'], $bulkIds);
        Http::assertNotSent(
            fn (ClientRequest $request): bool => in_array($request->method(), ['DELETE'], true)
        );
    }

    private function fakeSearch(string $index, array $ids, int $total): void
    {
        Http::fake(function (ClientRequest $request) use ($index, $ids, $total) {
            $this->assertSame('/'.$index.'/_search', parse_url($request->url(), PHP_URL_PATH));
            $this->searchBody = json_decode($request->body(), true, 512, JSON_THROW_ON_ERROR);
            $hits = [];

            foreach ($ids as $id) {
                if ($index === 'marketsphere-full-products') {
                    $source = (array) DB::table('products')->where('id', $id)->first();
                    if ($source) {
                        $source['id'] = (int) $source['id'];
                        $source['is_active'] = (bool) $source['is_active'];
                    }
                } else {
                    $source = (array) DB::table('stores')->where('id', $id)->first();
                }

                $hits[] = ['_id' => (string) $id, '_source' => $source];
            }

            return Http::response([
                'hits' => [
                    'total' => ['value' => $total, 'relation' => 'eq'],
                    'hits' => $hits,
                ],
            ]);
        });
    }
}
