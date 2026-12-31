<?php

namespace Tests\Unit;

use App\Services\ElasticsearchService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ElasticsearchServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('products', function ($table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->string('sku');
            $table->string('title');
            $table->string('category');
            $table->decimal('price', 10, 2);
            $table->unsignedInteger('stock_qty');
            $table->boolean('is_active');
            $table->timestamp('created_at');
        });
    }

    public function test_it_indexes_inactive_products_without_changing_their_eligibility_flag(): void
    {
        $this->insertProduct(1, false);
        Http::fake([
            '*/marketsphere-full-products/_doc/1' => Http::response(
                ['result' => 'created'],
                201
            ),
        ]);

        $this->assertTrue(app(ElasticsearchService::class)->indexProduct(1));

        Http::assertSent(function (ClientRequest $request): bool {
            $document = $request->data();

            return $request->method() === 'PUT'
                && parse_url($request->url(), PHP_URL_PATH)
                    === '/marketsphere-full-products/_doc/1'
                && $document['is_active'] === false
                && $document['tenant_id'] === 7
                && $document['store_id'] === 12;
        });
    }

    public function test_bulk_synchronization_indexes_inactive_products_and_deletes_only_missing_rows(): void
    {
        $this->insertProduct(1, true);
        $this->insertProduct(2, false);
        $bulkDocumentFlags = [];

        Http::fake(function (ClientRequest $request) use (&$bulkDocumentFlags) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/marketsphere-full-products/_doc/3'
                && $request->method() === 'DELETE') {
                return Http::response(['result' => 'not_found'], 404);
            }

            if ($path === '/_bulk') {
                $lines = array_values(array_filter(
                    explode("\n", trim($request->body())),
                    static fn (string $line): bool => $line !== ''
                ));
                $items = [];

                for ($line = 0; $line < count($lines); $line += 2) {
                    $action = json_decode($lines[$line], true);
                    $document = json_decode($lines[$line + 1], true);
                    $bulkDocumentFlags[$action['index']['_id']] = $document['is_active'];
                    $items[] = ['index' => [
                        '_id' => $action['index']['_id'],
                        'status' => 201,
                    ]];
                }

                return Http::response(['items' => $items], 200);
            }

            return Http::response(['error' => 'unexpected_request'], 500);
        });

        $result = app(ElasticsearchService::class)->indexProducts([1, 2, 3]);

        $this->assertSame(
            [
                'indexed' => 2,
                'indexed_ids' => [1, 2],
                'deleted' => 1,
                'failed' => 0,
            ],
            $result
        );
        $this->assertSame(['1' => true, '2' => false], $bulkDocumentFlags);
    }

    public function test_elasticsearch_failure_does_not_change_the_authoritative_product_row(): void
    {
        $this->insertProduct(1, true);
        Http::fake([
            '*/marketsphere-full-products/_doc/1' => Http::response(
                ['error' => 'unavailable'],
                503
            ),
        ]);

        try {
            app(ElasticsearchService::class)->indexProduct(1);
            $this->fail('The synchronization request should report its failure.');
        } catch (RuntimeException) {
            $this->assertSame(
                'Product 1',
                DB::table('products')->where('id', 1)->value('title')
            );
        }
    }

    public function test_reordered_equivalent_mapping_is_accepted(): void
    {
        $definition = $this->mappingDefinition();
        $actualMapping = $definition['mappings'];
        $actualMapping['properties'] = array_reverse(
            $actualMapping['properties'],
            true
        );
        $actualMapping['properties']['price']['scaling_factor'] = 100.0;
        $this->fakeIndexMetadata($actualMapping);

        app(ElasticsearchService::class)->validateProductIndex($definition);

        Http::assertSent(
            fn (ClientRequest $request): bool => parse_url($request->url(), PHP_URL_PATH)
                    === '/marketsphere-full-products/_settings'
        );
    }

    public function test_incompatible_field_definition_is_rejected(): void
    {
        $definition = $this->mappingDefinition();
        $actualMapping = $definition['mappings'];
        $actualMapping['properties']['sku']['type'] = 'text';
        $this->fakeIndexMetadata($actualMapping);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The existing product index mapping does not match product-mapping.json.'
        );

        app(ElasticsearchService::class)->validateProductIndex($definition);
    }

    public function test_incompatible_scaled_float_factor_is_rejected(): void
    {
        $definition = $this->mappingDefinition();
        $actualMapping = $definition['mappings'];
        $actualMapping['properties']['price']['scaling_factor'] = 10.0;
        $this->fakeIndexMetadata($actualMapping);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'The existing product index mapping does not match product-mapping.json.'
        );

        app(ElasticsearchService::class)->validateProductIndex($definition);
    }

    public function test_other_mapping_values_keep_their_original_types(): void
    {
        $definition = $this->mappingDefinition();
        $actualMapping = $definition['mappings'];
        $actualMapping['properties']['title']['fields']['keyword']['ignore_above'] = '256';
        $this->fakeIndexMetadata($actualMapping);

        $this->expectException(RuntimeException::class);

        app(ElasticsearchService::class)->validateProductIndex($definition);
    }

    public function test_mapping_list_order_remains_significant(): void
    {
        $definition = $this->mappingDefinition();
        $definition['mappings']['dynamic_templates'] = [
            [
                'string_fields' => [
                    'match_mapping_type' => 'string',
                    'mapping' => ['type' => 'keyword'],
                ],
            ],
            [
                'integer_fields' => [
                    'match_mapping_type' => 'long',
                    'mapping' => ['type' => 'long'],
                ],
            ],
        ];
        $actualMapping = $definition['mappings'];
        $actualMapping['dynamic_templates'] = array_reverse(
            $actualMapping['dynamic_templates']
        );
        $this->fakeIndexMetadata($actualMapping);

        $this->expectException(RuntimeException::class);

        app(ElasticsearchService::class)->validateProductIndex($definition);
    }

    private function mappingDefinition(): array
    {
        return json_decode(
            file_get_contents(config('elasticsearch.product_mapping')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function insertProduct(int $id, bool $isActive): void
    {
        DB::table('products')->insert([
            'id' => $id,
            'tenant_id' => 7,
            'store_id' => 12,
            'sku' => 'SKU-'.$id,
            'title' => 'Product '.$id,
            'category' => 'Books',
            'price' => '12.30',
            'stock_qty' => 4,
            'is_active' => $isActive,
            'created_at' => '2026-12-01 12:00:00',
        ]);
    }

    private function fakeIndexMetadata(array $mapping): void
    {
        Http::fake(function (ClientRequest $request) use ($mapping) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            if ($path === '/marketsphere-full-products/_mapping') {
                return Http::response([
                    'marketsphere-full-products' => [
                        'mappings' => $mapping,
                    ],
                ], 200);
            }

            if ($path === '/marketsphere-full-products/_settings') {
                return Http::response([
                    'marketsphere-full-products' => [
                        'settings' => [
                            'index.number_of_shards' => '1',
                            'index.number_of_replicas' => '0',
                        ],
                    ],
                ], 200);
            }

            return Http::response(['error' => 'unexpected_request'], 500);
        });
    }
}
