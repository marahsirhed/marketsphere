<?php

use App\Services\ElasticsearchService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$suffix = bin2hex(random_bytes(6));
$productIndex = 'marketsphere-cp4-products-'.$suffix;
$storeIndex = 'marketsphere-cp4-stores-'.$suffix;
$productIndexCreated = false;
$storeIndexCreated = false;
$elasticsearch = app(ElasticsearchService::class);

function assertVerification(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function authenticatedRequest()
{
    $request = Http::baseUrl(rtrim((string) config('elasticsearch.url'), '/'))
        ->timeout(15)
        ->connectTimeout(3)
        ->acceptJson();
    $username = config('elasticsearch.username');
    $password = config('elasticsearch.password');

    if (filled($username) && filled($password)) {
        return $request->withBasicAuth($username, $password);
    }

    return $request;
}

function readDocument(string $index, int $id): array
{
    $response = authenticatedRequest()->get('/'.rawurlencode($index).'/_doc/'.$id);

    if (! $response->successful()) {
        throw new RuntimeException(
            "Could not read the isolated Elasticsearch document (HTTP {$response->status()})."
        );
    }

    return $response->json('_source') ?? [];
}

function readMapping(string $path, string $type): array
{
    $json = file_get_contents($path);
    if ($json === false) {
        throw new RuntimeException("Could not read the {$type} mapping file.");
    }

    $definition = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (! is_array($definition)
        || ! isset($definition['settings'], $definition['mappings'])) {
        throw new RuntimeException("The {$type} mapping definition is invalid.");
    }

    return $definition;
}

try {
    config([
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => ':memory:',
        'database.connections.sqlite.url' => null,
        'cache.default' => 'array',
        'elasticsearch.product_index' => $productIndex,
        'elasticsearch.store_index' => $storeIndex,
        'elasticsearch.sync_enabled' => true,
    ]);
    DB::purge('sqlite');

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
    Schema::create('stores', function ($table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->unsignedBigInteger('tenant_id');
        $table->string('name');
        $table->string('slug');
        $table->string('currency');
        $table->timestamp('created_at');
    });

    $products = [
        [901, 7001, 1201, 'ISO-ACTIVE', 'Initial title', 'Books', '10.00', 7, true],
        [902, 7001, 1201, 'ISO-INACTIVE', 'Archived product', 'Books', '11.00', 2, false],
        [905, 7002, 1202, 'ISO-OTHER-TENANT', 'Other tenant', 'Books', '12.00', 1, true],
    ];

    foreach ($products as $product) {
        DB::table('products')->insert([
            'id' => $product[0],
            'tenant_id' => $product[1],
            'store_id' => $product[2],
            'sku' => $product[3],
            'title' => $product[4],
            'category' => $product[5],
            'price' => $product[6],
            'stock_qty' => $product[7],
            'is_active' => $product[8],
            'created_at' => '2026-12-31 10:00:00',
        ]);
    }

    DB::table('stores')->insert([
        'id' => 1201,
        'tenant_id' => 7001,
        'name' => 'Isolated Test Store',
        'slug' => 'isolated-test-store',
        'currency' => 'USD',
        'created_at' => '2026-12-31 10:00:00',
    ]);

    assertVerification(
        ! $elasticsearch->productIndexExists(),
        'The unique product test index already exists; refusing to overwrite it.'
    );
    $elasticsearch->createProductIndex(readMapping(
        (string) config('elasticsearch.product_mapping'),
        'product'
    ));
    $productIndexCreated = true;

    assertVerification(
        ! $elasticsearch->storeIndexExists(),
        'The unique store test index already exists; refusing to overwrite it.'
    );
    $elasticsearch->createStoreIndex(readMapping(
        (string) config('elasticsearch.store_mapping'),
        'store'
    ));
    $storeIndexCreated = true;

    $elasticsearch->indexProduct(901);
    $elasticsearch->indexProduct(902);
    $elasticsearch->indexProduct(905);
    assertVerification(
        readDocument($productIndex, 902)['is_active'] === false,
        'Direct sync did not preserve the inactive-product flag.'
    );
    DB::table('products')->where('id', 902)->update(['is_active' => true]);
    $elasticsearch->indexProduct(902);
    assertVerification(
        readDocument($productIndex, 902)['is_active'] === true,
        'Direct activation synchronization failed.'
    );
    DB::table('products')->where('id', 902)->update(['is_active' => false]);
    $elasticsearch->indexProduct(902);
    assertVerification(
        readDocument($productIndex, 902)['is_active'] === false,
        'Direct deactivation synchronization failed.'
    );

    DB::table('products')->where('id', 901)->update([
        'title' => 'Directly updated title',
        'price' => '15.25',
    ]);
    $elasticsearch->indexProduct(901);
    $directDocument = readDocument($productIndex, 901);
    assertVerification(
        $directDocument['title'] === 'Directly updated title'
            && (float) $directDocument['price'] === 15.25,
        'Direct title/price synchronization failed.'
    );

    DB::transaction(function () use ($elasticsearch): void {
        DB::table('products')->where('id', 901)->decrement('stock_qty', 2);
        DB::afterCommit(function () use ($elasticsearch): void {
            $elasticsearch->indexProducts([901]);
        });
    });
    assertVerification(
        (int) readDocument($productIndex, 901)['stock_qty'] === 5,
        'Committed checkout-style stock synchronization failed.'
    );

    try {
        DB::transaction(function () use ($elasticsearch): void {
            DB::table('products')->where('id', 901)->decrement('stock_qty', 3);
            DB::afterCommit(function () use ($elasticsearch): void {
                $elasticsearch->indexProducts([901]);
            });
            throw new RuntimeException('Expected rollback fixture.');
        });
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'Expected rollback fixture.') {
            throw $exception;
        }
    }
    assertVerification(
        (int) DB::table('products')->where('id', 901)->value('stock_qty') === 5
            && (int) readDocument($productIndex, 901)['stock_qty'] === 5,
        'A rolled-back transaction published an inventory change.'
    );

    DB::table('products')->where('id', 901)->update([
        'title' => 'Reconciled authoritative title',
        'price' => '19.99',
        'stock_qty' => 8,
    ]);
    DB::table('products')->insert([
        'id' => 903,
        'tenant_id' => 7001,
        'store_id' => 1201,
        'sku' => 'ISO-MISSING',
        'title' => 'Missing index document',
        'category' => 'Books',
        'price' => '20.00',
        'stock_qty' => 4,
        'is_active' => true,
        'created_at' => '2026-12-31 10:00:00',
    ]);
    $orphanBulk = json_encode([
        'index' => ['_index' => $productIndex, '_id' => '904'],
    ], JSON_THROW_ON_ERROR)."\n"
        .json_encode([
            'id' => 904,
            'tenant_id' => 7001,
            'store_id' => 1201,
            'is_active' => true,
        ], JSON_THROW_ON_ERROR)."\n";
    $orphanStoreBulk = json_encode([
        'index' => ['_index' => $storeIndex, '_id' => '1299'],
    ], JSON_THROW_ON_ERROR)."\n"
        .json_encode(['id' => 1299, 'tenant_id' => 7001], JSON_THROW_ON_ERROR)."\n";
    $elasticsearch->bulk($orphanBulk);
    $elasticsearch->bulk($orphanStoreBulk);
    $reconcileExit = Artisan::call('marketsphere:search-reconcile', [
        '--batch-size' => 2,
    ]);
    $firstRunOutput = Artisan::output();
    assertVerification(
        $reconcileExit === 0,
        'Live isolated reconciliation failed: '.trim($firstRunOutput)
    );
    assertVerification(
        str_contains($firstRunOutput, 'updated 3, indexed 2, deleted 2, failed 0.'),
        'Live reconciliation did not report accurate create/update/delete counts.'
    );

    $productIds = $elasticsearch->getProductDocumentIds();
    sort($productIds);
    assertVerification(
        $productIds === [901, 902, 903, 905],
        'Reconciliation document IDs mismatch: '.json_encode($productIds)
    );
    assertVerification(
        readDocument($productIndex, 901)['title'] === 'Reconciled authoritative title'
            && (float) readDocument($productIndex, 901)['price'] === 19.99
            && (int) readDocument($productIndex, 901)['stock_qty'] === 8,
        'Reconciliation did not repair stale product fields.'
    );
    assertVerification(
        readDocument($productIndex, 902)['is_active'] === false,
        'Reconciliation omitted the inactive product.'
    );
    assertVerification(
        readDocument($storeIndex, 1201)['name'] === 'Isolated Test Store',
        'Reconciliation did not index the store fixture.'
    );

    $scopeResponse = authenticatedRequest()->post(
        '/'.rawurlencode($productIndex).'/_search',
        ['query' => ['bool' => ['filter' => [
            ['term' => ['tenant_id' => 7001]],
            ['term' => ['store_id' => 1201]],
            ['term' => ['is_active' => true]],
        ]]]]
    );
    assertVerification($scopeResponse->successful(), 'Scoped search request failed.');
    $scopedIds = array_map(
        'intval',
        array_column($scopeResponse->json('hits.hits') ?? [], '_id')
    );
    sort($scopedIds);
    assertVerification(
        $scopedIds === [901, 903],
        'The isolated Elasticsearch query crossed tenant/store or active-product scope.'
    );

    $secondReconcileExit = Artisan::call('marketsphere:search-reconcile', [
        '--batch-size' => 2,
    ]);
    assertVerification($secondReconcileExit === 0, 'Second reconciliation failed.');
    $secondRunOutput = Artisan::output();
    assertVerification(
        str_contains($secondRunOutput, 'updated 5, indexed 0, deleted 0, failed 0.'),
        'Repeated reconciliation did not report idempotent counts.'
    );
    $productIdsAfterSecondRun = $elasticsearch->getProductDocumentIds();
    sort($productIdsAfterSecondRun);
    assertVerification(
        $productIdsAfterSecondRun === [901, 902, 903, 905],
        'Repeated reconciliation changed deterministic document identities.'
    );

    echo "fixture_database=sqlite_memory\n";
    echo "elasticsearch_indexes=unique_temporary_indexes\n";
    echo "direct_product_create_update_activate_deactivate=passed\n";
    echo "committed_stock_sync=passed\n";
    echo "rollback_without_index_change=passed\n";
    echo "reconciliation_missing_stale_obsolete=passed\n";
    echo "tenant_store_active_scope=passed\n";
    echo "repeated_reconciliation_idempotent=passed\n";
    echo "first_reconciliation_summary=".trim($firstRunOutput).PHP_EOL;
    echo "second_reconciliation_summary=".trim($secondRunOutput).PHP_EOL;
} finally {
    foreach ([
        [$productIndex, $productIndexCreated],
        [$storeIndex, $storeIndexCreated],
    ] as [$index, $created]) {
        if ($created) {
            $response = authenticatedRequest()->delete('/'.rawurlencode($index));
            if (! $response->successful()) {
                fwrite(STDERR, "Could not remove a unique temporary verification index.\n");
            }
        }
    }
}
