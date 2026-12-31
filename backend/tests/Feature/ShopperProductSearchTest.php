<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ShopperProductSearchTest extends TestCase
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
        ]);

        DB::statement('DROP TABLE IF EXISTS products');
        DB::statement('DROP TABLE IF EXISTS stores');
        DB::statement(
            'CREATE TABLE stores (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                currency TEXT NOT NULL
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
                'name' => 'Studio North',
                'slug' => 'studio-north',
                'currency' => 'JOD',
            ],
            [
                'id' => 2,
                'tenant_id' => 7,
                'name' => 'Studio East',
                'slug' => 'studio-east',
                'currency' => 'JOD',
            ],
            [
                'id' => 3,
                'tenant_id' => 9,
                'name' => 'Foreign Store',
                'slug' => 'foreign-store',
                'currency' => 'USD',
            ],
        ]);

        DB::table('products')->insert([
            $this->product(1, 7, 1, 'SN-LAMP-1', 'Sunrise Lamp', 'Lighting', '25.00', true, '2026-12-10 10:00:00'),
            $this->product(2, 7, 1, 'SN-LAMP-2', 'Sunrise Lamp Plus', 'Lighting', '30.00', true, '2026-12-20 10:00:00'),
            $this->product(3, 7, 1, 'SN-BOT-1', 'Blue Bottle', 'Home', '15.00', true, '2026-12-15 10:00:00'),
            $this->product(4, 7, 1, 'SN-LAMP-X', 'Sunrise Lamp Archived', 'Lighting', '40.00', false, '2026-12-25 10:00:00'),
            $this->product(5, 7, 2, 'SE-BOT-1', 'Blue Bottle', 'Home', '12.00', true, '2026-12-15 10:00:00'),
            $this->product(6, 9, 3, 'FS-BOT-1', 'Blue Bottle', 'Home', '10.00', true, '2026-12-15 10:00:00'),
        ]);
    }

    public function test_title_search_enforces_trusted_scope_and_returns_mysql_fields(): void
    {
        $this->fakeSearch([1], 1);

        $response = $this->getJson(
            '/api/stores/studio-north/products?q=Sunrise'
        );

        $response->assertOk()
            ->assertJsonPath('store.slug', 'studio-north')
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonPath('data.0.title', 'Sunrise Lamp')
            ->assertJsonPath('page', 1)
            ->assertJsonPath('per_page', 20)
            ->assertJsonPath('total', 1);

        $body = $this->lastSearchBody();
        $filters = $body['query']['bool']['filter'];

        $this->assertContains(
            ['term' => ['tenant_id' => 7]],
            $filters
        );
        $this->assertContains(
            ['term' => ['store_id' => 1]],
            $filters
        );
        $this->assertContains(
            ['term' => ['is_active' => true]],
            $filters
        );
        $this->assertSame(
            ['_score' => ['order' => 'desc']],
            $body['sort'][0]
        );
    }

    public function test_misspelled_title_uses_fuzzy_matching(): void
    {
        $this->fakeSearch([1], 1);

        $this->getJson('/api/stores/studio-north/products?q=Sunrize')
            ->assertOk()
            ->assertJsonPath('data.0.id', 1);

        $body = $this->lastSearchBody();
        $this->assertSame(
            'AUTO',
            $body['query']['bool']['should'][2]['match']['title']['fuzziness']
        );
    }

    public function test_exact_and_partial_sku_queries_are_supported(): void
    {
        $this->fakeSearch([1], 1);
        $this->getJson('/api/stores/studio-north/products?q=SN-LAMP-1')
            ->assertOk()
            ->assertJsonPath('data.0.id', 1);

        $exactBody = $this->lastSearchBody();
        $this->assertSame(
            'SN-LAMP-1',
            $exactBody['query']['bool']['should'][0]['term']['sku']['value']
        );
        $this->assertSame(
            30,
            $exactBody['query']['bool']['should'][0]['term']['sku']['boost']
        );

        $this->fakeSearch([1], 1);
        $this->getJson('/api/stores/studio-north/products?q=LAMP-1')
            ->assertOk()
            ->assertJsonPath('data.0.id', 1);

        $partialBody = $this->lastSearchBody();
        $this->assertSame(
            '*LAMP-1*',
            $partialBody['query']['bool']['should'][1]['wildcard']['sku']['value']
        );
    }

    public function test_category_price_sort_pagination_and_exact_total_are_applied(): void
    {
        $this->fakeSearch([2], 2);

        $this->getJson(
            '/api/stores/studio-north/products'
            .'?q=Sunrise&category_id=Lighting&min_price=20&max_price=35'
            .'&sort=price_asc&page=2&per_page=1'
        )->assertOk()
            ->assertJsonPath('data.0.id', 2)
            ->assertJsonPath('page', 2)
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('total', 2);

        $body = $this->lastSearchBody();
        $this->assertSame(1, $body['from']);
        $this->assertSame(1, $body['size']);
        $this->assertTrue($body['track_total_hits']);
        $filters = $body['query']['bool']['filter'];
        $this->assertContains(
            ['term' => [
                'category' => [
                    'value' => 'Lighting',
                    'case_insensitive' => true,
                ],
            ]],
            $filters
        );
        $this->assertContains(
            ['range' => ['price' => ['gte' => '20', 'lte' => '35']]],
            $filters
        );
        $this->assertSame(
            ['price' => ['order' => 'asc']],
            $body['sort'][0]
        );
        $this->assertSame(
            ['id' => ['order' => 'asc']],
            $body['sort'][1]
        );
    }

    public function test_explicit_newest_sort_is_preserved(): void
    {
        $this->fakeSearch([2], 1);

        $this->getJson('/api/stores/studio-north/products?q=Sunrise&sort=newest')
            ->assertOk()
            ->assertJsonPath('data.0.id', 2);

        $body = $this->lastSearchBody();
        $this->assertSame(
            ['created_at' => ['order' => 'desc']],
            $body['sort'][0]
        );
        $this->assertSame(
            ['id' => ['order' => 'desc']],
            $body['sort'][1]
        );

        $this->fakeSearch([2], 1);
        $this->getJson(
            '/api/stores/studio-north/products?q=Sunrise&sort=price_desc'
        )->assertOk();

        $body = $this->lastSearchBody();
        $this->assertSame(
            ['price' => ['order' => 'desc']],
            $body['sort'][0]
        );
        $this->assertSame(
            ['id' => ['order' => 'asc']],
            $body['sort'][1]
        );
    }

    public function test_empty_search_stays_on_mysql_and_no_results_are_empty(): void
    {
        $this->getJson('/api/stores/studio-north/products?q=')
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonCount(3, 'data');
        Http::assertNothingSent();

        $this->fakeSearch([], 0);
        $this->getJson('/api/stores/studio-north/products?q=NoSuchProduct')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_stale_inactive_hit_falls_back_without_returning_inactive_products(): void
    {
        Log::spy();
        $this->fakeSearch([4], 1);

        $this->getJson('/api/stores/studio-north/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', 1)
            ->assertJsonMissing(['id' => 4]);

        Log::shouldHaveReceived('info')
            ->once()
            ->with(
                'Elasticsearch product search used MySQL fallback.',
                ['reason' => 'authoritative_product_validation']
            );
    }

    public function test_client_scope_parameters_cannot_override_store_resolution(): void
    {
        $this->fakeSearch([6], 1);

        $this->getJson(
            '/api/stores/studio-north/products?q=Bottle&tenant_id=9&store_id=3'
        )->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', 3)
            ->assertJsonMissing(['id' => 6]);

        $filters = $this->lastSearchBody()['query']['bool']['filter'];
        $this->assertContains(['term' => ['tenant_id' => 7]], $filters);
        $this->assertContains(['term' => ['store_id' => 1]], $filters);
    }

    public function test_unavailable_or_disabled_elasticsearch_uses_mysql_fallback(): void
    {
        Log::spy();
        Http::fake(fn () => Http::response(['error' => 'unavailable'], 503));

        $this->getJson('/api/stores/studio-north/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');
        Http::assertSent(
            fn (ClientRequest $request): bool =>
                parse_url($request->url(), PHP_URL_PATH)
                    === '/marketsphere-full-products/_search'
        );

        Log::shouldHaveReceived('warning')
            ->once()
            ->with(
                'Elasticsearch product search failed; using MySQL fallback.',
                ['exception_type' => \RuntimeException::class]
            );

        Http::fake();
        config(['elasticsearch.search_enabled' => false]);

        $this->getJson('/api/stores/studio-north/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2);
        Http::assertNothingSent();
    }

    public function test_invalid_elasticsearch_response_uses_mysql_fallback(): void
    {
        Http::fake(fn () => Http::response([
            'hits' => [
                'total' => ['value' => 1, 'relation' => 'gte'],
                'hits' => [],
            ],
        ]));

        $this->getJson('/api/stores/studio-north/products?q=Sunrise')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_deep_pages_fall_back_before_elasticsearch_window_limit(): void
    {
        config(['elasticsearch.search_max_result_window' => 10000]);

        $this->getJson(
            '/api/stores/studio-north/products?q=Sunrise&page=101&per_page=100'
        )->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(0, 'data');

        Http::assertNothingSent();
    }

    private function product(
        int $id,
        int $tenantId,
        int $storeId,
        string $sku,
        string $title,
        string $category,
        string $price,
        bool $active,
        string $createdAt
    ): array {
        return [
            'id' => $id,
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'sku' => $sku,
            'title' => $title,
            'category' => $category,
            'price' => $price,
            'stock_qty' => 4,
            'is_active' => $active ? 1 : 0,
            'created_at' => $createdAt,
        ];
    }

    private function fakeSearch(array $ids, int $total): void
    {
        Http::fake(function (ClientRequest $request) use ($ids, $total) {
            if (parse_url($request->url(), PHP_URL_PATH)
                !== '/marketsphere-full-products/_search') {
                return Http::response(['error' => 'unexpected_request'], 500);
            }

            $this->searchBody = json_decode(
                $request->body(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            $hits = [];

            foreach ($ids as $id) {
                $product = DB::table('products')->where('id', $id)->first();
                $source = (array) $product;
                $source['id'] = (int) $source['id'];
                $source['tenant_id'] = (int) $source['tenant_id'];
                $source['store_id'] = (int) $source['store_id'];
                $source['is_active'] = (bool) $source['is_active'];
                $hits[] = [
                    '_id' => (string) $id,
                    '_source' => $source,
                ];
            }

            return Http::response([
                'hits' => [
                    'total' => [
                        'value' => $total,
                        'relation' => 'eq',
                    ],
                    'hits' => $hits,
                ],
            ]);
        });
    }

    private function lastSearchBody(): array
    {
        return $this->searchBody;
    }
}
