<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;

class ElasticsearchService
{
    public function indexProduct(int $productId): bool
    {
        if (! (bool) config('elasticsearch.sync_enabled', true)) {
            return true;
        }

        $product = DB::table('products')
            ->where('id', $productId)
            ->select([
                'id', 'tenant_id', 'store_id', 'sku', 'title', 'category',
                'price', 'stock_qty', 'is_active', 'created_at',
            ])
            ->first();

        if (! $product) {
            return $this->deleteProduct($productId);
        }

        try {
            return $this->indexProductDocument((array) $product);
        } catch (RuntimeException $exception) {
            $this->logSynchronizationFailure(
                'product index',
                (string) $productId,
                $exception
            );
            throw $exception;
        }
    }

    public function indexProducts(array $productIds): array
    {
        $result = [
            'indexed' => 0,
            'indexed_ids' => [],
            'deleted' => 0,
            'failed' => 0,
        ];
        $ids = array_values(array_unique(array_map('intval', $productIds)));

        if ($ids === [] || ! (bool) config('elasticsearch.sync_enabled', true)) {
            return $result;
        }

        $products = DB::table('products')
            ->whereIn('id', $ids)
            ->select([
                'id', 'tenant_id', 'store_id', 'sku', 'title', 'category',
                'price', 'stock_qty', 'is_active', 'created_at',
            ])
            ->get();
        $present = [];
        $documents = [];

        foreach ($products as $product) {
            $document = $this->normalizeProductDocument((array) $product);
            $present[(int) $document['id']] = true;
            $documents[] = $document;
        }

        foreach ($ids as $id) {
            if (! isset($present[$id])) {
                try {
                    if ($this->deleteProduct($id)) {
                        $result['deleted']++;
                    } else {
                        $result['failed']++;
                    }
                } catch (RuntimeException $exception) {
                    $result['failed']++;
                    $this->logSynchronizationFailure('product delete', $id, $exception);
                }
            }
        }

        if ($documents !== []) {
            try {
                $items = $this->bulk($this->makeProductBulkRequest($documents))['items'];

                foreach ($items as $item) {
                    $operation = $item['index'] ?? null;
                    if (! is_array($operation)
                        || isset($operation['error'])
                        || (int) ($operation['status'] ?? 500) >= 300) {
                        $result['failed']++;
                    } else {
                        $result['indexed']++;
                        $result['indexed_ids'][] = (int) ($operation['_id'] ?? 0);
                    }
                }
            } catch (RuntimeException|JsonException $exception) {
                $result['failed'] += count($documents);
                $this->logSynchronizationFailure(
                    'product bulk index',
                    implode(',', $ids),
                    $exception
                );
            }
        }

        return $result;
    }

    public function deleteProduct(int $productId): bool
    {
        return $this->deleteDocument($this->productIndexName(), $productId);
    }

    public function indexStore(int $storeId): bool
    {
        if (! (bool) config('elasticsearch.sync_enabled', true)) {
            return true;
        }

        $store = DB::table('stores')
            ->where('id', $storeId)
            ->select(['id', 'tenant_id', 'name', 'slug', 'currency', 'created_at'])
            ->first();

        if (! $store) {
            return $this->deleteStore($storeId);
        }

        $document = (array) $store;
        $document['id'] = (int) $document['id'];
        $document['tenant_id'] = (int) $document['tenant_id'];

        try {
            $response = $this->send(
                fn (PendingRequest $request) => $request->put(
                    $this->indexPath($this->storeIndexName()).'/_doc/'.$storeId,
                    $document
                ),
                'Synchronizing an individual store'
            );
            $this->assertSuccessful($response, 'Synchronizing an individual store');
        } catch (RuntimeException $exception) {
            $this->logSynchronizationFailure(
                'store index',
                (string) $storeId,
                $exception
            );
            throw $exception;
        }

        return true;
    }

    public function deleteStore(int $storeId): bool
    {
        return $this->deleteDocument($this->storeIndexName(), $storeId);
    }

    public function getProductDocumentIds(): array
    {
        return $this->getDocumentIds($this->productIndexName());
    }

    public function getStoreDocumentIds(): array
    {
        return $this->getDocumentIds($this->storeIndexName());
    }

    public function refreshProductIndex(): void
    {
        $this->refreshIndex($this->productIndexName());
    }

    public function refreshStoreIndex(): void
    {
        $this->refreshIndex($this->storeIndexName());
    }

    public function productIndexExists(): bool
    {
        return $this->indexExists($this->productIndexName());
    }

    public function storeIndexExists(): bool
    {
        return $this->indexExists($this->storeIndexName());
    }

    public function indexExists(string $index): bool
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->get($this->indexPath($index)),
            'Checking the configured index'
        );

        if ($response->status() === 404) {
            return false;
        }

        $this->assertSuccessful($response, 'Checking the configured index');

        return true;
    }

    public function createProductIndex(array $definition): void
    {
        $this->createIndex($this->productIndexName(), $definition);
    }

    public function createStoreIndex(array $definition): void
    {
        $this->createIndex($this->storeIndexName(), $definition);
    }

    public function createIndex(string $index, array $definition): void
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->put(
                $this->indexPath($index),
                $definition
            ),
            'Creating the configured index'
        );
        $body = $this->assertSuccessful($response, 'Creating the configured index');

        if (($body['acknowledged'] ?? false) !== true) {
            throw new RuntimeException(
                'Elasticsearch did not acknowledge index creation.'
            );
        }
    }

    public function validateProductIndex(array $definition): void
    {
        $this->validateIndex($this->productIndexName(), $definition);
    }

    public function validateStoreIndex(array $definition): void
    {
        $this->validateIndex($this->storeIndexName(), $definition);
    }

    public function validateIndex(string $index, array $definition): void
    {
        $mappingResponse = $this->send(
            fn (PendingRequest $request) => $request->get(
                $this->indexPath($index).'/_mapping'
            ),
            'Reading the index mapping'
        );
        $mappingBody = $this->assertSuccessful(
            $mappingResponse,
            'Reading the index mapping'
        );
        $actualMapping = $mappingBody[$index]['mappings'] ?? null;
        $expectedMapping = $definition['mappings'] ?? null;

        if (! is_array($actualMapping)
            || ! is_array($expectedMapping)
            || $this->normalizeMapping($actualMapping)
                !== $this->normalizeMapping($expectedMapping)) {
            $message = $index === (string) config('elasticsearch.product_index')
                ? 'The existing product index mapping does not match product-mapping.json.'
                : "The existing index mapping for '$index' does not match its mapping definition.";

            throw new RuntimeException(
                $message
            );
        }

        $settingsResponse = $this->send(
            fn (PendingRequest $request) => $request->get(
                $this->indexPath($index).'/_settings',
                ['flat_settings' => 'true']
            ),
            'Reading the index settings'
        );
        $settingsBody = $this->assertSuccessful(
            $settingsResponse,
            'Reading the index settings'
        );
        $actualSettings = $settingsBody[$index]['settings'] ?? [];
        $expectedSettings = $definition['settings'] ?? [];

        foreach (['number_of_shards', 'number_of_replicas'] as $setting) {
            if ((string) ($actualSettings["index.$setting"] ?? '')
                !== (string) ($expectedSettings[$setting] ?? '')) {
                throw new RuntimeException(
                    "The existing index setting '$setting' does not match its mapping definition."
                );
            }
        }
    }

    public function bulk(string $ndjson): array
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request
                ->withBody($ndjson, 'application/x-ndjson')
                ->post('_bulk'),
            'Sending the product bulk request'
        );
        $body = $this->assertSuccessful(
            $response,
            'Sending the product bulk request'
        );

        if (! isset($body['items']) || ! is_array($body['items'])) {
            throw new RuntimeException(
                'Elasticsearch returned an invalid bulk response without item results.'
            );
        }

        return $body;
    }

    public function searchProducts(array $definition): array
    {
        return $this->searchIndex($this->productIndexName(), $definition);
    }

    public function searchStores(array $definition): array
    {
        return $this->searchIndex($this->storeIndexName(), $definition);
    }

    public function searchIndex(string $index, array $definition): array
    {
        $requestedSize = $definition['size'] ?? null;

        if (! is_int($requestedSize) || $requestedSize < 1) {
            throw new RuntimeException(
                'A positive product search page size is required.'
            );
        }

        $response = $this->send(
            fn (PendingRequest $request) => $request->post(
                $this->indexPath($index).'/_search',
                $definition
            ),
            'Searching the index',
            (int) config('elasticsearch.search_timeout', 3),
            (int) config('elasticsearch.search_connect_timeout', 1)
        );
        $body = $this->assertSuccessful($response, 'Searching the product index');
        $hits = $body['hits'] ?? null;

        if (! is_array($hits)) {
            throw new RuntimeException(
                'Elasticsearch returned an invalid product search response.'
            );
        }

        $total = $hits['total'] ?? null;

        if (is_int($total)) {
            $totalValue = $total;
        } elseif (is_array($total)
            && ($total['relation'] ?? null) === 'eq'
            && is_int($total['value'] ?? null)) {
            $totalValue = $total['value'];
        } else {
            throw new RuntimeException(
                'Elasticsearch returned an invalid or inexact product total.'
            );
        }

        if ($totalValue < 0 || ! is_array($hits['hits'] ?? null)) {
            throw new RuntimeException(
                'Elasticsearch returned an invalid product search response.'
            );
        }

        if (count($hits['hits']) > $requestedSize) {
            throw new RuntimeException(
                'Elasticsearch returned more product hits than requested.'
            );
        }

        $documents = [];
        $ids = [];
        $seen = [];

        foreach ($hits['hits'] as $hit) {
            if (! is_array($hit)) {
                throw new RuntimeException(
                    'Elasticsearch returned an invalid product search hit.'
                );
            }

            $id = $hit['_id'] ?? null;

            if ((! is_string($id) && ! is_int($id))
                || ! ctype_digit((string) $id)
                || ! is_array($hit['_source'] ?? null)) {
                throw new RuntimeException(
                    'Elasticsearch returned an invalid product search hit.'
                );
            }

            $id = (string) $id;

            if (isset($seen[$id])) {
                throw new RuntimeException(
                    'Elasticsearch returned a duplicate product search hit.'
                );
            }

            $seen[$id] = true;
            $ids[] = $id;
            $documents[] = [
                'id' => $id,
                'source' => $hit['_source'],
            ];
        }

        if ($totalValue < count($ids)) {
            throw new RuntimeException(
                'Elasticsearch returned more product hits than its total.'
            );
        }

        return [
            'total' => $totalValue,
            'ids' => $ids,
            'documents' => $documents,
        ];
    }

    private function send(
        callable $operation,
        string $description,
        ?int $timeout = null,
        ?int $connectTimeout = null
    ): Response {
        try {
            return $operation($this->request($timeout, $connectTimeout));
        } catch (ConnectionException $exception) {
            throw new RuntimeException(
                "$description failed because Elasticsearch could not be reached.",
                0,
                $exception
            );
        }
    }

    private function indexProductDocument(array $product): bool
    {
        $document = $this->normalizeProductDocument($product);

        $response = $this->send(
            fn (PendingRequest $request) => $request->put(
                $this->indexPath($this->productIndexName()).'/_doc/'.(int) $document['id'],
                $document
            ),
            'Synchronizing an individual product'
        );
        $this->assertSuccessful($response, 'Synchronizing an individual product');

        return true;
    }

    private function normalizeProductDocument(array $document): array
    {
        $document['id'] = (int) $document['id'];
        $document['tenant_id'] = (int) $document['tenant_id'];
        $document['store_id'] = (int) $document['store_id'];
        $document['stock_qty'] = (int) $document['stock_qty'];
        $document['is_active'] = (bool) $document['is_active'];

        return $document;
    }

    /**
     * @throws JsonException
     */
    private function makeProductBulkRequest(array $documents): string
    {
        $body = '';

        foreach ($documents as $document) {
            $body .= json_encode([
                'index' => [
                    '_index' => $this->productIndexName(),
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

    public function deleteDocument(string $index, int $documentId): bool
    {
        if (! (bool) config('elasticsearch.sync_enabled', true)) {
            return true;
        }

        try {
            $response = $this->send(
                fn (PendingRequest $request) => $request->delete(
                    $this->indexPath($index).'/_doc/'.$documentId
                ),
                'Deleting an individual Elasticsearch document'
            );
        } catch (RuntimeException $exception) {
            $this->logSynchronizationFailure(
                'document delete',
                (string) $documentId,
                $exception
            );
            throw $exception;
        }

        if ($response->status() === 404) {
            return true;
        }

        $this->assertSuccessful(
            $response,
            'Deleting an individual Elasticsearch document'
        );

        return true;
    }

    private function getDocumentIds(string $index): array
    {
        $ids = [];
        $response = $this->send(
            fn (PendingRequest $request) => $request->post(
                $this->indexPath($index).'/_search?scroll=1m',
                [
                    'size' => 1000,
                    'track_total_hits' => true,
                    '_source' => false,
                    'query' => ['match_all' => (object) []],
                ]
            ),
            'Scanning Elasticsearch document IDs'
        );
        if ($response->status() === 404) {
            return [];
        }
        $body = $this->assertSuccessful(
            $response,
            'Scanning Elasticsearch document IDs'
        );

        $scrollId = $body['_scroll_id'] ?? null;

        while (is_array($body['hits']['hits'] ?? null)
            && ($body['hits']['hits'] ?? []) !== []) {
            foreach ($body['hits']['hits'] as $hit) {
                $id = $hit['_id'] ?? null;
                if (is_string($id) || is_int($id)) {
                    $ids[(string) $id] = true;
                }
            }

            if (! is_string($scrollId) || $scrollId === '') {
                break;
            }

            $scrollResponse = $this->send(
                fn (PendingRequest $request) => $request->post(
                    '/_search/scroll',
                    ['scroll' => '1m', 'scroll_id' => $scrollId]
                ),
                'Continuing the Elasticsearch document scan'
            );
            $body = $this->assertSuccessful(
                $scrollResponse,
                'Continuing the Elasticsearch document scan'
            );
            $scrollId = $body['_scroll_id'] ?? $scrollId;
        }

        if (is_string($scrollId) && $scrollId !== '') {
            try {
                $this->send(
                    fn (PendingRequest $request) => $request->delete(
                        '/_search/scroll',
                        ['scroll_id' => [$scrollId]]
                    ),
                    'Clearing the Elasticsearch scan scroll'
                );
            } catch (RuntimeException $exception) {
                $this->logSynchronizationFailure(
                    'search scroll cleanup',
                    $index,
                    $exception
                );
            }
        }

        return array_map('intval', array_keys($ids));
    }

    private function refreshIndex(string $index): void
    {
        $response = $this->send(
            fn (PendingRequest $request) => $request->send(
                'POST',
                $this->indexPath($index).'/_refresh'
            ),
            'Refreshing a reconciled Elasticsearch index'
        );
        $this->assertSuccessful(
            $response,
            'Refreshing a reconciled Elasticsearch index'
        );
    }

    private function logSynchronizationFailure(
        string $operation,
        string $identifier,
        \Throwable $exception
    ): void {
        Log::warning('Elasticsearch synchronization failed.', [
            'operation' => $operation,
            'identifier' => $identifier,
            'error' => $exception->getMessage(),
        ]);
    }

    private function request(
        ?int $timeout = null,
        ?int $connectTimeout = null
    ): PendingRequest {
        $url = rtrim((string) config('elasticsearch.url'), '/');
        $timeout ??= (int) config('elasticsearch.timeout');
        $connectTimeout ??= (int) config('elasticsearch.connect_timeout', 5);

        if ($url === '' || $timeout < 1 || $connectTimeout < 1) {
            throw new RuntimeException(
                'Configure a valid Elasticsearch URL and positive request timeouts.'
            );
        }

        $request = Http::baseUrl($url)
            ->timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->acceptJson();
        $username = config('elasticsearch.username');
        $password = config('elasticsearch.password');

        if (filled($username) !== filled($password)) {
            throw new RuntimeException(
                'Configure both ELASTICSEARCH_USERNAME and ELASTICSEARCH_PASSWORD, or leave both empty.'
            );
        }

        if (filled($username) && filled($password)) {
            $request = $request->withBasicAuth($username, $password);
        }

        return $request;
    }

    private function assertSuccessful(Response $response, string $description): array
    {
        if (! $response->successful()) {
            $reason = $response->json('error.reason');
            $message = "$description failed with HTTP {$response->status()}";

            if (is_string($reason) && $reason !== '') {
                $message .= ": $reason";
            }

            throw new RuntimeException($message.'.');
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new RuntimeException(
                "$description returned an invalid JSON response."
            );
        }

        return $body;
    }

    private function productIndexName(): string
    {
        $index = (string) config('elasticsearch.product_index');

        if (! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $index)) {
            throw new RuntimeException(
                'The configured Elasticsearch product index name is invalid.'
            );
        }

        return $index;
    }

    private function storeIndexName(): string
    {
        $index = (string) config('elasticsearch.store_index', 'marketsphere-full-stores');

        if (! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $index)) {
            throw new RuntimeException(
                'The configured Elasticsearch store index name is invalid.'
            );
        }

        return $index;
    }

    private function indexPath(string $index): string
    {
        if (! preg_match('/^[a-z0-9][a-z0-9._-]*$/', $index)) {
            throw new RuntimeException(
                'The configured Elasticsearch index name is invalid.'
            );
        }

        return '/'.rawurlencode($index);
    }

    private function normalizeMapping(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->normalizeMapping($item);
            }
        }

        if (($value['type'] ?? null) === 'scaled_float'
            && (is_int($value['scaling_factor'] ?? null)
                || is_float($value['scaling_factor'] ?? null))) {
            // Elasticsearch returns scaled_float scaling_factor as a float.
            $value['scaling_factor'] = (float) $value['scaling_factor'];
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
