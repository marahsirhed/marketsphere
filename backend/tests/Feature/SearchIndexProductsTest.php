<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchIndexProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('DROP TABLE IF EXISTS products');
        DB::statement(
            'CREATE TABLE products (
                id INTEGER PRIMARY KEY,
                tenant_id INTEGER NOT NULL,
                store_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                title TEXT NOT NULL,
                category TEXT NOT NULL,
                price TEXT NOT NULL,
                stock_qty INTEGER NOT NULL,
                is_active INTEGER NOT NULL,
                created_at TEXT NOT NULL
            )'
        );
    }

    public function test_it_bulk_indexes_products_with_primary_key_ids(): void
    {
        $this->insertProducts();
        $bulkBody = null;
        $this->fakeElasticsearch([201, 201], $bulkBody);

        $this->artisan('marketsphere:search-index', ['--batch-size' => 2])
            ->expectsOutput('Created the product index.')
            ->expectsOutput('MySQL products to process: 2; batch size: 2.')
            ->expectsOutputToContain('2 indexed, 0 failed.')
            ->assertExitCode(0);

        $lines = explode("\n", trim((string) $bulkBody));
        $action = json_decode($lines[0], true);
        $document = json_decode($lines[1], true);
        $this->assertSame('1', $action['index']['_id']);
        $this->assertSame('marketsphere-full-products', $action['index']['_index']);
        $this->assertSame(7, $document['tenant_id']);
        $this->assertSame(12, $document['store_id']);
        $this->assertSame('SKU-1', $document['sku']);
    }

    public function test_it_exits_nonzero_and_reports_bulk_item_failures(): void
    {
        $this->insertProducts();
        $this->fakeElasticsearch([201, 400]);

        $this->artisan('marketsphere:search-index', ['--batch-size' => 2])
            ->expectsOutputToContain('Failed product document 2 (mapper_parsing_exception).')
            ->expectsOutputToContain('1 indexed, 1 failed.')
            ->assertExitCode(1);
    }

    private function insertProducts(): void
    {
        DB::table('products')->insert([
            [
                'id' => 1,
                'tenant_id' => 7,
                'store_id' => 12,
                'sku' => 'SKU-1',
                'title' => 'First product',
                'category' => 'Books',
                'price' => '12.30',
                'stock_qty' => 4,
                'is_active' => 1,
                'created_at' => '2026-12-01 12:00:00',
            ],
            [
                'id' => 2,
                'tenant_id' => 7,
                'store_id' => 12,
                'sku' => 'SKU-2',
                'title' => 'Second product',
                'category' => 'Books',
                'price' => '20.00',
                'stock_qty' => 0,
                'is_active' => 0,
                'created_at' => '2026-12-02 12:00:00',
            ],
        ]);
    }

    private function fakeElasticsearch(
        array $statuses,
        ?string &$bulkBody = null
    ): void
    {
        $created = false;

        Http::fake(function (ClientRequest $request) use (
            &$created,
            &$bulkBody,
            $statuses
        ) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/marketsphere-full-products'
                && $request->method() === 'GET') {
                return $created
                    ? Http::response(['marketsphere-full-products' => []], 200)
                    : Http::response(['error' => 'index_not_found_exception'], 404);
            }

            if ($path === '/marketsphere-full-products'
                && $request->method() === 'PUT') {
                $created = true;

                return Http::response(['acknowledged' => true], 200);
            }

            if ($path === '/_bulk' && $request->method() === 'POST') {
                $bulkBody = $request->body();
                $lines = array_values(array_filter(
                    explode("\n", trim($request->body())),
                    static fn (string $line): bool => $line !== ''
                ));
                $items = [];

                for ($lineIndex = 0; $lineIndex < count($lines); $lineIndex += 2) {
                    $action = json_decode($lines[$lineIndex], true);
                    $documentId = $action['index']['_id'];
                    $status = $statuses[(int) ($lineIndex / 2)] ?? 201;
                    $result = [
                        '_id' => $documentId,
                        'status' => $status,
                    ];

                    if ($status >= 300) {
                        $result['error'] = [
                            'type' => 'mapper_parsing_exception',
                            'reason' => 'Simulated field mapping failure',
                        ];
                    }

                    $items[] = ['index' => $result];
                }

                return Http::response([
                    'errors' => count(array_filter(
                        $statuses,
                        static fn (int $status): bool => $status >= 300
                    )) > 0,
                    'items' => $items,
                ], 200);
            }

            return Http::response(['error' => 'unexpected_request'], 500);
        });
    }
}
