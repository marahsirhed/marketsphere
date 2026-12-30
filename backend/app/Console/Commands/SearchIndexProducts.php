<?php

namespace App\Console\Commands;

use App\Services\ElasticsearchService;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class SearchIndexProducts extends Command
{
    protected $signature = 'marketsphere:search-index {--batch-size= : Products per bulk request}';

    protected $description = 'Index MySQL products in Elasticsearch';

    public function handle(ElasticsearchService $elasticsearch): int
    {
        $startedAt = microtime(true);
        $batchSizeOption = $this->option('batch-size');
        $batchSize = (int) ($batchSizeOption === null
            ? config('elasticsearch.batch_size', 500)
            : $batchSizeOption);

        if ($batchSize < 1) {
            $this->error('The batch size must be a positive integer.');

            return self::FAILURE;
        }

        try {
            $definition = $this->readProductIndexDefinition();

            if ($elasticsearch->productIndexExists()) {
                $elasticsearch->validateProductIndex($definition);
                $this->info('Existing product index mapping validated.');
            } else {
                $elasticsearch->createProductIndex($definition);
                $this->info('Created the product index.');
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        try {
            $total = DB::table('products')->count();
        } catch (QueryException) {
            $duration = number_format(microtime(true) - $startedAt, 2);
            $this->error(
                'Could not read products from MySQL; no product documents were submitted.'
            );
            $this->info(
                "Indexing finished in {$duration}s: 0 indexed, 0 failed; MySQL read failed."
            );

            return self::FAILURE;
        }

        $this->info("MySQL products to process: $total; batch size: $batchSize.");

        $indexed = 0;
        $failed = 0;
        $processed = 0;
        $bulkRequestFailed = false;

        try {
            DB::table('products')
                ->select([
                    'id',
                    'tenant_id',
                    'store_id',
                    'sku',
                    'title',
                    'category',
                    'price',
                    'stock_qty',
                    'is_active',
                    'created_at',
                ])
                ->orderBy('id')
                ->chunkById($batchSize, function (Collection $products) use (
                    $elasticsearch,
                    $total,
                    &$indexed,
                    &$failed,
                    &$processed,
                    &$bulkRequestFailed
                ): bool {
                    $processed += $products->count();

                    try {
                        $items = $elasticsearch->bulk(
                            $this->makeBulkRequest($products)
                        )['items'];
                    } catch (RuntimeException $exception) {
                        $failed += $products->count();
                        $bulkRequestFailed = true;
                        $this->error($exception->getMessage());

                        return false;
                    } catch (JsonException $exception) {
                        $failed += $products->count();
                        $bulkRequestFailed = true;
                        $this->error(
                            'Could not encode a product batch as JSON: '.$exception->getMessage()
                        );

                        return false;
                    }

                    if (count($items) !== $products->count()) {
                        $failed += $products->count();
                        $bulkRequestFailed = true;
                        $this->error(
                            'Elasticsearch returned a different number of bulk results than submitted products.'
                        );

                        return false;
                    }

                    foreach ($items as $item) {
                        $result = $item['index'] ?? null;

                        if (!is_array($result)) {
                            $failed++;
                            $this->error('A bulk result did not contain an index operation.');

                            continue;
                        }

                        if (isset($result['error'])
                            || (int) ($result['status'] ?? 500) >= 300) {
                            $failed++;
                            $documentId = $result['_id'] ?? 'unknown';
                            $errorType = data_get(
                                $result,
                                'error.type',
                                'unknown_error'
                            );
                            $this->error(
                                'Failed product document '.$documentId
                                .' ('.$errorType.').'
                            );

                            continue;
                        }

                        $indexed++;
                    }

                    $this->line(
                        "Processed $processed / $total products; indexed $indexed; failed $failed."
                    );

                    return true;
                }, 'id');
        } catch (QueryException) {
            $bulkRequestFailed = true;
            $this->error(
                'A MySQL product read failed before all batches were processed.'
            );
        }

        $duration = number_format(microtime(true) - $startedAt, 2);
        $this->newLine();
        $this->info(
            "Indexing finished in {$duration}s: processed {$processed}/{$total}, "
            ."{$indexed} indexed, {$failed} failed."
        );

        return $failed === 0 && !$bulkRequestFailed
            ? self::SUCCESS
            : self::FAILURE;
    }

    private function readProductIndexDefinition(): array
    {
        $path = (string) config('elasticsearch.product_mapping');
        $json = @file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException(
                'Could not read the configured product mapping file.'
            );
        }

        try {
            $definition = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'The product mapping file contains invalid JSON.',
                0,
                $exception
            );
        }

        if (!is_array($definition)
            || !isset($definition['settings'], $definition['mappings'])) {
            throw new RuntimeException(
                'The product mapping file must define index settings and mappings.'
            );
        }

        return $definition;
    }

    /**
     * @throws JsonException
     */
    private function makeBulkRequest(Collection $products): string
    {
        $body = '';

        foreach ($products as $product) {
            $document = (array) $product;
            $document['tenant_id'] = (int) $document['tenant_id'];
            $document['store_id'] = (int) $document['store_id'];
            $document['stock_qty'] = (int) $document['stock_qty'];
            $document['is_active'] = (bool) $document['is_active'];

            $body .= json_encode([
                'index' => [
                    '_index' => config('elasticsearch.product_index'),
                    '_id' => (string) $document['id'],
                ],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
            $body .= json_encode(
                $document,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )."\n";
        }

        return $body;
    }
}
