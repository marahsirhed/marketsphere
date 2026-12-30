<?php

namespace Tests\Unit;

use App\Services\ElasticsearchService;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class ElasticsearchServiceTest extends TestCase
{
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
            fn (ClientRequest $request): bool =>
                parse_url($request->url(), PHP_URL_PATH)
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
