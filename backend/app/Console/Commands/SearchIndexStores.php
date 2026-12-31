<?php

namespace App\Console\Commands;

use App\Services\ElasticsearchService;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class SearchIndexStores extends Command
{
    protected $signature = 'marketsphere:store-index {--batch-size= : Stores per bulk request}';

    protected $description = 'Index public store directory records in Elasticsearch';

    public function handle(ElasticsearchService $elasticsearch): int
    {
        $startedAt = microtime(true);
        $option = $this->option('batch-size');
        $batchSize = (int) ($option === null
            ? config('elasticsearch.store_batch_size', 100)
            : $option);

        if ($batchSize < 1) {
            $this->error('The batch size must be a positive integer.');

            return self::FAILURE;
        }

        try {
            $definition = $this->readStoreIndexDefinition();

            if ($elasticsearch->storeIndexExists()) {
                $elasticsearch->validateStoreIndex($definition);
                $this->info('Existing store index mapping validated.');
            } else {
                $elasticsearch->createStoreIndex($definition);
                $this->info('Created the store index.');
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        try {
            $total = DB::table('stores')->count();
        } catch (QueryException) {
            $this->error('Could not read stores from MySQL; no store documents were submitted.');

            return self::FAILURE;
        }

        $this->info("MySQL stores to process: $total; batch size: $batchSize.");
        $indexed = 0;
        $failed = 0;
        $processed = 0;
        $requestFailed = false;
        $index = (string) config('elasticsearch.store_index', 'marketsphere-full-stores');

        try {
            DB::table('stores')
                ->select(['id', 'tenant_id', 'name', 'slug', 'currency', 'created_at'])
                ->orderBy('id')
                ->chunkById($batchSize, function (Collection $stores) use (
                    $elasticsearch,
                    $index,
                    $total,
                    &$indexed,
                    &$failed,
                    &$processed,
                    &$requestFailed
                ): bool {
                    $processed += $stores->count();

                    try {
                        $items = $elasticsearch->bulk(
                            $this->makeBulkRequest($stores, $index)
                        )['items'];
                    } catch (RuntimeException|JsonException $exception) {
                        $failed += $stores->count();
                        $requestFailed = true;
                        $this->error($exception instanceof JsonException
                            ? 'Could not encode a store batch as JSON.'
                            : $exception->getMessage());

                        return false;
                    }

                    if (count($items) !== $stores->count()) {
                        $failed += $stores->count();
                        $requestFailed = true;
                        $this->error(
                            'Elasticsearch returned a different number of bulk results than submitted stores.'
                        );

                        return false;
                    }

                    foreach ($items as $item) {
                        $result = $item['index'] ?? null;

                        if (! is_array($result)
                            || isset($result['error'])
                            || (int) ($result['status'] ?? 500) >= 300) {
                            $failed++;
                            $this->error(
                                'A store document failed ('
                                .data_get($result, 'error.type', 'unknown_error').').'
                            );

                            continue;
                        }

                        $indexed++;
                    }

                    $this->line(
                        "Processed $processed / $total stores; indexed $indexed; failed $failed."
                    );

                    return true;
                }, 'id');
        } catch (QueryException) {
            $requestFailed = true;
            $this->error('A MySQL store read failed before all batches were processed.');
        }

        $duration = number_format(microtime(true) - $startedAt, 2);
        $this->info(
            "Store indexing finished in {$duration}s: processed {$processed}/{$total}, "
            ."{$indexed} indexed, {$failed} failed."
        );

        return $failed === 0 && ! $requestFailed
            ? self::SUCCESS
            : self::FAILURE;
    }

    private function readStoreIndexDefinition(): array
    {
        $path = (string) config('elasticsearch.store_mapping');
        $json = @file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException('Could not read the configured store mapping file.');
        }

        try {
            $definition = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('The store mapping file contains invalid JSON.', 0, $exception);
        }

        if (! is_array($definition)
            || ! isset($definition['settings'], $definition['mappings'])) {
            throw new RuntimeException(
                'The store mapping file must define index settings and mappings.'
            );
        }

        return $definition;
    }

    /**
     * @throws JsonException
     */
    private function makeBulkRequest(Collection $stores, string $index): string
    {
        $body = '';

        foreach ($stores as $store) {
            $document = (array) $store;
            $document['id'] = (int) $document['id'];
            $document['tenant_id'] = (int) $document['tenant_id'];
            $body .= json_encode([
                'index' => ['_index' => $index, '_id' => (string) $document['id']],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
            $body .= json_encode(
                $document,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            )."\n";
        }

        return $body;
    }
}
