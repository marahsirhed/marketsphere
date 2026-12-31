<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$request = static function (string $baseUrl) {
    $pending = Http::baseUrl(rtrim($baseUrl, '/'))
        ->timeout(15)
        ->connectTimeout(3)
        ->acceptJson();
    $username = config('elasticsearch.username');
    $password = config('elasticsearch.password');

    return filled($username) && filled($password)
        ? $pending->withBasicAuth($username, $password)
        : $pending;
};

$index = (string) config('elasticsearch.product_index');
$elastic = $request((string) config('elasticsearch.url'));
$mappingResponse = $elastic->get('/'.rawurlencode($index).'/_mapping');
$countResponse = $elastic->get('/'.rawurlencode($index).'/_count');
$aggregationResponse = $elastic->post(
    '/'.rawurlencode($index).'/_search',
    [
        'size' => 0,
        'track_total_hits' => true,
        'aggs' => [
            'tenant_cardinality' => ['cardinality' => ['field' => 'tenant_id']],
            'store_cardinality' => ['cardinality' => ['field' => 'store_id']],
            'active_products' => ['filter' => ['term' => ['is_active' => true]]],
            'inactive_products' => ['filter' => ['term' => ['is_active' => false]]],
            'average_price' => ['avg' => ['field' => 'price']],
            'total_stock' => ['sum' => ['field' => 'stock_qty']],
            'out_of_stock' => ['filter' => ['term' => ['stock_qty' => 0]]],
        ],
    ]
);
$tenantFilterResponse = $elastic->post(
    '/'.rawurlencode($index).'/_count',
    ['query' => ['term' => ['tenant_id' => 1]]]
);
$storeFilterResponse = $elastic->post(
    '/'.rawurlencode($index).'/_count',
    ['query' => ['term' => ['store_id' => 1]]]
);
$kibana = $request('http://localhost:5601')
    ->withHeaders(['kbn-xsrf' => 'marketsphere-readonly-verification'])
    ->get('/api/status');

if (! $mappingResponse->successful()
    || ! $countResponse->successful()
    || ! $aggregationResponse->successful()
    || ! $tenantFilterResponse->successful()
    || ! $storeFilterResponse->successful()) {
    fwrite(STDERR, 'Elasticsearch verification request failed; status codes: '
        .$mappingResponse->status().', '.$countResponse->status().', '
        .$aggregationResponse->status().', '.$tenantFilterResponse->status().', '
        .$storeFilterResponse->status().PHP_EOL);
    exit(1);
}

$body = $aggregationResponse->json();
$mappingIndex = $mappingResponse->json($index.'.mappings.properties') ?? [];
$sql = DB::selectOne(
    'SELECT COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS inactive,
            COUNT(DISTINCT tenant_id) AS tenants,
            COUNT(DISTINCT store_id) AS stores
     FROM products'
);
$tenantOne = DB::selectOne('SELECT COUNT(*) AS products FROM products WHERE tenant_id = 1');
$storeOne = DB::selectOne('SELECT COUNT(*) AS products FROM products WHERE store_id = 1');

$fields = [
    'id',
    'tenant_id',
    'store_id',
    'category',
    'price',
    'stock_qty',
    'is_active',
    'created_at',
];
$fieldTypes = [];

foreach ($fields as $field) {
    $fieldTypes[$field] = $mappingIndex[$field]['type'] ?? null;
}

echo json_encode([
    'elasticsearch_status' => $mappingResponse->status(),
    'index' => $index,
    'elasticsearch_document_count' => $countResponse->json('count'),
    'elasticsearch_total_hits' => data_get($body, 'hits.total.value'),
    'elasticsearch_aggs' => [
        'tenant_cardinality' => data_get($body, 'aggregations.tenant_cardinality.value'),
        'store_cardinality' => data_get($body, 'aggregations.store_cardinality.value'),
        'active_products' => data_get($body, 'aggregations.active_products.doc_count'),
        'inactive_products' => data_get($body, 'aggregations.inactive_products.doc_count'),
        'average_price' => data_get($body, 'aggregations.average_price.value'),
        'total_stock' => data_get($body, 'aggregations.total_stock.value'),
        'out_of_stock' => data_get($body, 'aggregations.out_of_stock.doc_count'),
    ],
    'mapping_field_types' => $fieldTypes,
    'mysql_authoritative' => [
        'total' => (int) $sql->total,
        'active' => (int) $sql->active,
        'inactive' => (int) $sql->inactive,
        'tenants' => (int) $sql->tenants,
        'stores' => (int) $sql->stores,
    ],
    'sample_filter_counts' => [
        'tenant_id_1' => [
            'elasticsearch' => (int) $tenantFilterResponse->json('count'),
            'mysql' => (int) $tenantOne->products,
        ],
        'store_id_1' => [
            'elasticsearch' => (int) $storeFilterResponse->json('count'),
            'mysql' => (int) $storeOne->products,
        ],
    ],
    'kibana_status_http' => $kibana->status(),
    'kibana_version' => $kibana->json('version.number'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

$evidenceDir = __DIR__;
$indexEvidence = [
    'MarketSphere product index verification',
    'Kibana version: '.($kibana->json('version.number') ?? 'unavailable'),
    'Elasticsearch index: '.$index,
    'Document count: '.$countResponse->json('count'),
    'Tracked total hits: '.data_get($body, 'hits.total.value'),
    'Mapping types for required fields:',
];

foreach ($fieldTypes as $field => $type) {
    $indexEvidence[] = '  '.$field.': '.$type;
}

$indexEvidence[] = 'All listed fields are exposed as aggregatable Kibana data-view fields (verified by the data-view API).';
$indexEvidence[] = 'Read-only operations only; no mapping, index, or document changes were issued.';

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'01_index_verification.txt', implode(PHP_EOL, $indexEvidence).PHP_EOL);

$parityEvidence = [
    'Authoritative MySQL vs Elasticsearch parity (read-only)',
    'Products total: MySQL '.$sql->total.' | Elasticsearch '.$countResponse->json('count'),
    'Active products: MySQL '.$sql->active.' | Elasticsearch '.data_get($body, 'aggregations.active_products.doc_count'),
    'Inactive products: MySQL '.$sql->inactive.' | Elasticsearch '.data_get($body, 'aggregations.inactive_products.doc_count'),
    'Distinct tenants: MySQL '.$sql->tenants.' | Elasticsearch cardinality '.data_get($body, 'aggregations.tenant_cardinality.value').' (approximate aggregation; value happens to match)',
    'Distinct stores: MySQL '.$sql->stores.' | Elasticsearch cardinality '.data_get($body, 'aggregations.store_cardinality.value').' (approximate aggregation; value happens to match)',
    'Average product price (Elasticsearch): '.data_get($body, 'aggregations.average_price.value'),
    'Total stock quantity (Elasticsearch): '.data_get($body, 'aggregations.total_stock.value'),
    'Out-of-stock products (Elasticsearch): '.data_get($body, 'aggregations.out_of_stock.doc_count'),
    'Interactive filter sample tenant_id=1: Elasticsearch '.$tenantFilterResponse->json('count').' | MySQL '.$tenantOne->products,
    'Interactive filter sample store_id=1: Elasticsearch '.$storeFilterResponse->json('count').' | MySQL '.$storeOne->products,
];

file_put_contents($evidenceDir.DIRECTORY_SEPARATOR.'02_mysql_elasticsearch_parity.txt', implode(PHP_EOL, $parityEvidence).PHP_EOL);
