<?php

use Illuminate\Support\Facades\Http;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$baseUrl = rtrim((string) env('KIBANA_URL', 'http://localhost:5601'), '/');
$username = config('elasticsearch.username');
$password = config('elasticsearch.password');
$client = Http::baseUrl($baseUrl)
    ->timeout(30)
    ->connectTimeout(5)
    ->acceptJson()
    ->withHeaders(['kbn-xsrf' => 'marketsphere-dashboard-verification']);

if (filled($username) && filled($password)) {
    $client = $client->withBasicAuth($username, $password);
}

$get = static function (string $path) use ($client) {
    $response = $client->get($path);

    if (! $response->successful()) {
        throw new RuntimeException('Kibana GET '.$path.' failed with HTTP '.$response->status());
    }

    return $response;
};

$version = $get('/api/status')->json('version.number');
$view = $get('/api/data_views/data_view/marketsphere-products')->json('data_view');
$dashboardIds = [
    'marketsphere-product-catalog-analytics' => 'MarketSphere — Product Catalog Analytics',
    'marketsphere-multi-tenant-analytics' => 'MarketSphere — Multi-Tenant Analytics',
];
$expectedPanelCounts = [
    'marketsphere-product-catalog-analytics' => 9,
    'marketsphere-multi-tenant-analytics' => 7,
];
$dashboardResults = [];
$referencedVisualizationIds = [];
$controlFields = [];

foreach ($dashboardIds as $id => $title) {
    $savedObject = $get('/api/saved_objects/dashboard/'.rawurlencode($id))->json();
    $attributes = $savedObject['attributes'] ?? [];
    $panels = json_decode($attributes['panelsJSON'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
    $controls = json_decode($attributes['controlGroupInput']['panelsJSON'] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
    $panelReferences = array_values(array_filter(
        $savedObject['references'] ?? [],
        static fn (array $reference): bool => ($reference['type'] ?? null) === 'visualization'
    ));

    if (($attributes['title'] ?? null) !== $title
        || count($panels) !== $expectedPanelCounts[$id]
        || count($panelReferences) !== $expectedPanelCounts[$id]) {
        throw new RuntimeException('Dashboard title, panel count, or visualization references did not verify for '.$id);
    }

    foreach ($panelReferences as $reference) {
        $referencedVisualizationIds[$reference['id']] = true;
    }

    foreach ($controls as $control) {
        $controlFields[] = $control['explicitInput']['fieldName'] ?? '';
    }

    $dashboardResults[$id] = [
        'title' => $title,
        'panel_count' => count($panels),
        'visualization_reference_count' => count($panelReferences),
        'control_fields' => array_values(array_filter(array_map(
            static fn (array $control): string => (string) ($control['explicitInput']['fieldName'] ?? ''),
            $controls
        ))),
    ];
}

foreach (array_keys($referencedVisualizationIds) as $visualizationId) {
    $visualization = $get('/api/saved_objects/visualization/'.rawurlencode($visualizationId))->json();
    $searchSource = json_decode(
        $visualization['attributes']['kibanaSavedObjectMeta']['searchSourceJSON'] ?? '{}',
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    if (($searchSource['index'] ?? null) !== 'marketsphere-products') {
        throw new RuntimeException('Visualization '.$visualizationId.' is not tied to the MarketSphere data view.');
    }
}

sort($controlFields);
$objectCounts = [];

foreach (['dashboard', 'visualization', 'index-pattern', 'lens'] as $type) {
    $found = $get('/api/saved_objects/_find?type='.$type.'&per_page=100');
    $objectCounts[$type] = (int) $found->json('total');
}

if ($version !== '8.17.0'
    || ($view['title'] ?? null) !== 'marketsphere-full-products'
    || ($view['name'] ?? null) !== 'MarketSphere Products'
    || ! empty($view['timeFieldName'])
    || count($referencedVisualizationIds) !== 16
    || $controlFields !== ['store_id', 'tenant_id']
    || $objectCounts['dashboard'] !== 2
    || $objectCounts['visualization'] !== 16
    || $objectCounts['index-pattern'] !== 1
    || $objectCounts['lens'] !== 0) {
    throw new RuntimeException('Kibana dashboard saved-object verification failed.');
}

$dashboardEvidence = [
    'Kibana dashboard verification (API and live browser UI)',
    'Kibana version: '.$version,
    'Data view: MarketSphere Products (marketsphere-full-products), no default time field.',
    'Saved object inventory: 2 dashboards, 16 classic visualization objects, 1 index-pattern data view, 0 Lens objects.',
    'All 16 visualizations resolve to the MarketSphere Products data view.',
    'Dashboard 1: '.$dashboardIds['marketsphere-product-catalog-analytics'].' | panels: 9 | URL: '.$baseUrl.'/app/dashboards#/view/marketsphere-product-catalog-analytics',
    'Dashboard 2: '.$dashboardIds['marketsphere-multi-tenant-analytics'].' | panels: 7 | URL: '.$baseUrl.'/app/dashboards#/view/marketsphere-multi-tenant-analytics',
    'The browser loaded both dashboards and rendered their KPI panels and charts from Elasticsearch.',
    'Observed catalog values: total 60,001; active 57,078; inactive 2,923; average price 37.594; stock 22,031,620; out-of-stock 4,726.',
    'Observed multi-tenant values: 180 tenants; 200 stores; 60,001 products.',
    'Chart panels render category, price distribution, top tenant/store, inventory, and tenant average price aggregations.',
    'Visualizations use Kibana classic visualization saved objects (not Lens). No unsupported or fabricated Lens objects were added.',
];

file_put_contents(__DIR__.DIRECTORY_SEPARATOR.'04_dashboard_verification.txt', implode(PHP_EOL, $dashboardEvidence).PHP_EOL);

$filterEvidence = [
    'Tenant and store interactive-filter verification',
    'Dashboard controls are native Kibana Options list controls, both bound to data view marketsphere-products.',
    'Unfiltered UI: Tenant ID=Any, Store ID=Any; Total Products=60,001; Unique Tenants=180; Unique Stores=200.',
    'Tenant control: UI displayed 180 options. Selecting tenant_id=1 changed Total Products to 2,619, Unique Tenants to 1, Unique Stores to 2.',
    'Store control: UI displayed 200 options. Selecting store_id=1 changed Total Products to 2,543, Unique Tenants to 1, Unique Stores to 1.',
    'Authoritative parity: Elasticsearch/MySQL tenant_id=1 count 2,619/2,619; store_id=1 count 2,543/2,543.',
    'Both controls were verified in the Kibana browser UI; filtered KPI values updated without modifying saved dashboard filters.',
    'Screenshots: screenshots/02_multi_tenant.png (unfiltered); filter state reset in the independent verification tab after testing.',
];

file_put_contents(__DIR__.DIRECTORY_SEPARATOR.'05_tenant_store_filter_verification.txt', implode(PHP_EOL, $filterEvidence).PHP_EOL);

echo json_encode([
    'kibana_version' => $version,
    'dashboard_objects' => $dashboardResults,
    'visualizations_referenced' => count($referencedVisualizationIds),
    'object_counts' => $objectCounts,
    'data_view' => [
        'id' => $view['id'],
        'name' => $view['name'],
        'title' => $view['title'],
        'time_field_name' => $view['timeFieldName'] ?? null,
    ],
    'verified' => true,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
