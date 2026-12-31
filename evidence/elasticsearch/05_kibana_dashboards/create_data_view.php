<?php

use Illuminate\Support\Facades\Http;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$index = (string) config('elasticsearch.product_index');
$baseUrl = rtrim((string) env('KIBANA_URL', 'http://localhost:5601'), '/');
$username = config('elasticsearch.username');
$password = config('elasticsearch.password');
$request = Http::baseUrl($baseUrl)
    ->timeout(30)
    ->connectTimeout(5)
    ->acceptJson()
    ->withHeaders(['kbn-xsrf' => 'marketsphere-data-view-provisioning']);

if (filled($username) && filled($password)) {
    $request = $request->withBasicAuth($username, $password);
}

$response = $request->get('/api/data_views');

if (! $response->successful()) {
    throw new RuntimeException('Kibana data view discovery failed with HTTP '.$response->status());
}

$existing = collect($response->json('data_view', []))
    ->first(static fn (array $view): bool => ($view['title'] ?? null) === $index);

if ($existing !== null) {
    if (($existing['name'] ?? null) !== 'MarketSphere Products') {
        throw new RuntimeException('A data view for the product index exists under a different name; refusing to alter it.');
    }

    $dataViewId = (string) $existing['id'];
    $created = false;
} else {
    $create = $request->post('/api/data_views/data_view', [
        'data_view' => [
            'id' => 'marketsphere-products',
            'name' => 'MarketSphere Products',
            'title' => $index,
        ],
    ]);

    if (! $create->successful()) {
        throw new RuntimeException('Kibana data view creation failed with HTTP '.$create->status().': '.$create->body());
    }

    $dataViewId = (string) $create->json('data_view.id');
    $created = true;
}

$details = $request->get('/api/data_views/data_view/'.rawurlencode($dataViewId));

if (! $details->successful()) {
    throw new RuntimeException('Kibana data view verification failed with HTTP '.$details->status());
}

$view = $details->json('data_view');
$requiredFields = ['id', 'tenant_id', 'store_id', 'category', 'price', 'stock_qty', 'is_active', 'created_at'];
$fieldVerification = [];

foreach ($requiredFields as $fieldName) {
    $field = $view['fields'][$fieldName] ?? null;
    $fieldVerification[$fieldName] = [
        'present' => $field !== null,
        'type' => $field['type'] ?? null,
        'aggregatable' => $field['aggregatable'] ?? null,
    ];
}

$result = [
    'kibana_url' => $baseUrl,
    'kibana_version' => $request->get('/api/status')->json('version.number'),
    'created_by_this_run' => $created,
    'data_view' => [
        'id' => $dataViewId,
        'name' => $view['name'] ?? null,
        'title' => $view['title'] ?? null,
        'time_field_name' => $view['timeFieldName'] ?? null,
        'required_fields' => $fieldVerification,
    ],
];

if (($view['title'] ?? null) !== $index
    || ($view['name'] ?? null) !== 'MarketSphere Products'
    || ! empty($view['timeFieldName'])
    || count(array_filter(
        $fieldVerification,
        static fn (array $field): bool => ! $field['present'] || $field['aggregatable'] !== true
    )) > 0) {
    throw new RuntimeException('The verified data view does not meet the required configuration.');
}

$outputPath = __DIR__.DIRECTORY_SEPARATOR.'03_data_view_verification.json';
file_put_contents($outputPath, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
