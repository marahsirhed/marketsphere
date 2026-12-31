<?php

namespace App\Console\Commands;

use App\Services\ElasticsearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class SearchReconcile extends Command
{
    protected $signature = 'marketsphere:search-reconcile
                            {--batch-size=500 : Records per reconciliation batch}
                            {--dry-run : Report obsolete documents without deleting them}';

    protected $description = 'Reconcile product and store Elasticsearch indexes with MySQL';

    public function handle(ElasticsearchService $elasticsearch): int
    {
        $startedAt = microtime(true);
        $batchSize = (int) $this->option('batch-size');

        if ($batchSize < 1) {
            $this->error('The batch size must be a positive integer.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! (bool) config('elasticsearch.sync_enabled', true)) {
            $this->error(
                'Elasticsearch synchronization is disabled; reconciliation writes were not attempted.'
            );

            return self::FAILURE;
        }

        $lock = Cache::lock('marketsphere-search-reconcile', 900);

        if (! $lock->get()) {
            $this->error('Another reconciliation execution is already running.');

            return self::FAILURE;
        }

        $processed = 0;
        $updated = 0;
        $indexed = 0;
        $deleted = 0;
        $failed = 0;
        $mysqlScanComplete = true;
        $existingProductIds = [];
        $existingStoreIds = [];

        try {
            if (! $dryRun) {
                $productDefinition = $this->readIndexDefinition(
                    'elasticsearch.product_mapping',
                    'product'
                );
                if (! $elasticsearch->productIndexExists()) {
                    $elasticsearch->createProductIndex($productDefinition);
                } else {
                    $elasticsearch->validateProductIndex($productDefinition);
                }

                $storeDefinition = $this->readIndexDefinition(
                    'elasticsearch.store_mapping',
                    'store'
                );
                if (! $elasticsearch->storeIndexExists()) {
                    $elasticsearch->createStoreIndex($storeDefinition);
                } else {
                    $elasticsearch->validateStoreIndex($storeDefinition);
                }

                $elasticsearch->refreshProductIndex();
                $elasticsearch->refreshStoreIndex();
                $existingProductIds = array_fill_keys(
                    $elasticsearch->getProductDocumentIds(),
                    true
                );
                $existingStoreIds = array_fill_keys(
                    $elasticsearch->getStoreDocumentIds(),
                    true
                );
            }

            $authoritativeProductIds = [];

            DB::table('products')
                ->select(['id'])
                ->orderBy('id')
                ->chunkById($batchSize, function ($rows) use (
                    &$authoritativeProductIds,
                    &$mysqlScanComplete
                ): bool {
                    foreach ($rows as $row) {
                        $authoritativeProductIds[(int) $row->id] = true;
                    }

                    return $mysqlScanComplete;
                }, 'id');

            if (! $dryRun) {
                DB::table('products')
                    ->select([
                        'id', 'tenant_id', 'store_id', 'sku', 'title', 'category',
                        'price', 'stock_qty', 'is_active', 'created_at',
                    ])
                    ->orderBy('id')
                    ->chunkById($batchSize, function ($rows) use (
                        $elasticsearch,
                        &$processed,
                        &$updated,
                        &$indexed,
                        &$failed,
                        &$deleted,
                        &$existingProductIds
                    ): bool {
                        $ids = [];

                        foreach ($rows as $row) {
                            $ids[] = (int) $row->id;
                            $processed++;
                        }

                        $result = $elasticsearch->indexProducts($ids);
                        foreach ($result['indexed_ids'] as $indexedId) {
                            if (isset($existingProductIds[$indexedId])) {
                                $updated++;
                            } else {
                                $indexed++;
                            }
                        }
                        $deleted += $result['deleted'];
                        $failed += $result['failed'];

                        return true;
                    }, 'id');
            }

            $authoritativeStoreIds = [];

            DB::table('stores')
                ->select(['id'])
                ->orderBy('id')
                ->chunkById($batchSize, function ($rows) use (
                    &$authoritativeStoreIds
                ): bool {
                    foreach ($rows as $row) {
                        $authoritativeStoreIds[(int) $row->id] = true;
                    }

                    return true;
                }, 'id');

            if (! $dryRun) {
                foreach (array_keys($authoritativeStoreIds) as $storeId) {
                    $processed++;

                    try {
                        if ($elasticsearch->indexStore((int) $storeId)) {
                            if (isset($existingStoreIds[$storeId])) {
                                $updated++;
                            } else {
                                $indexed++;
                            }
                        }
                    } catch (RuntimeException $exception) {
                        $failed++;
                        $this->error(
                            'Failed to reconcile store '.$storeId
                            .': '.$exception->getMessage()
                        );
                    }
                }

                $elasticsearch->refreshProductIndex();
                $elasticsearch->refreshStoreIndex();
            }

            $productIdsInElasticsearch = $elasticsearch->getProductDocumentIds();
            $storeIdsInElasticsearch = $elasticsearch->getStoreDocumentIds();

            foreach ($productIdsInElasticsearch as $documentId) {
                if (! isset($authoritativeProductIds[$documentId])) {
                    $exists = DB::table('products')
                        ->where('id', $documentId)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    if ($dryRun) {
                        $deleted++;
                        $this->line('DRY-RUN: obsolete product '.$documentId);
                    } else {
                        try {
                            if ($elasticsearch->deleteProduct($documentId)) {
                                $deleted++;
                            }
                        } catch (RuntimeException $exception) {
                            $failed++;
                            $this->error(
                                'Failed to delete obsolete product '.$documentId
                                .': '.$exception->getMessage()
                            );
                        }
                    }
                }
            }

            foreach ($storeIdsInElasticsearch as $documentId) {
                if (! isset($authoritativeStoreIds[$documentId])) {
                    $exists = DB::table('stores')->where('id', $documentId)->exists();

                    if ($exists) {
                        continue;
                    }

                    if ($dryRun) {
                        $deleted++;
                        $this->line('DRY-RUN: obsolete store '.$documentId);
                    } else {
                        try {
                            if ($elasticsearch->deleteStore($documentId)) {
                                $deleted++;
                            }
                        } catch (RuntimeException $exception) {
                            $failed++;
                            $this->error(
                                'Failed to delete obsolete store '.$documentId
                                .': '.$exception->getMessage()
                            );
                        }
                    }
                }
            }

            if (! $dryRun) {
                $elasticsearch->refreshProductIndex();
                $elasticsearch->refreshStoreIndex();
            }
        } catch (\Throwable $exception) {
            $mysqlScanComplete = false;
            $failed++;
            $this->error(
                'Reconciliation stopped because an authoritative MySQL or Elasticsearch read failed: '
                .$exception->getMessage()
            );
        } finally {
            $lock->release();
        }

        $duration = number_format(microtime(true) - $startedAt, 2);
        $this->newLine();
        $this->info(
            "Reconciliation finished in {$duration}s: processed {$processed}, "
            ."updated {$updated}, indexed {$indexed}, deleted {$deleted}, failed {$failed}."
        );

        return $failed === 0 && $mysqlScanComplete
            ? self::SUCCESS
            : self::FAILURE;
    }

    private function readIndexDefinition(string $configKey, string $type): array
    {
        $path = (string) config($configKey);
        $json = @file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException(
                "Could not read the configured {$type} mapping file."
            );
        }

        try {
            $definition = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                "The {$type} mapping file contains invalid JSON.",
                0,
                $exception
            );
        }

        if (! is_array($definition)
            || ! isset($definition['settings'], $definition['mappings'])) {
            throw new RuntimeException(
                "The {$type} mapping file must define index settings and mappings."
            );
        }

        return $definition;
    }
}
