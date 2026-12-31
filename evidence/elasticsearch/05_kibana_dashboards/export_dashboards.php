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
    ->timeout(60)
    ->connectTimeout(5)
    ->acceptJson()
    ->withHeaders(['kbn-xsrf' => 'marketsphere-dashboard-export']);

if (filled($username) && filled($password)) {
    $client = $client->withBasicAuth($username, $password);
}

$response = $client->post('/api/saved_objects/_export', [
    'objects' => [
        ['type' => 'dashboard', 'id' => 'marketsphere-product-catalog-analytics'],
        ['type' => 'dashboard', 'id' => 'marketsphere-multi-tenant-analytics'],
    ],
    'includeReferencesDeep' => true,
]);

if (! $response->successful()) {
    throw new RuntimeException('Kibana saved-object export failed with HTTP '.$response->status().': '.$response->body());
}

$exportPath = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'elasticsearch'.DIRECTORY_SEPARATOR.'kibana';

if (! is_dir($exportPath) && ! mkdir($exportPath, 0777, true) && ! is_dir($exportPath)) {
    throw new RuntimeException('Could not create the Elasticsearch Kibana export directory.');
}

$exportFile = $exportPath.DIRECTORY_SEPARATOR.'marketsphere-dashboards.ndjson';
file_put_contents($exportFile, $response->body());

$lines = file($exportFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$objects = [];
$exportSummary = null;

foreach ($lines as $line) {
    $object = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

    if (isset($object['type'], $object['id'])) {
        $objects[] = [
            'type' => $object['type'],
            'id' => $object['id'],
            'title' => $object['attributes']['title'] ?? null,
        ];
    } elseif (isset($object['exportedCount'])) {
        $exportSummary = $object;
    } else {
        throw new RuntimeException('Unexpected non-object line found in the Kibana export.');
    }
}

$counts = array_count_values(array_column($objects, 'type'));
ksort($counts);
$expected = [
    'dashboard' => 2,
    'visualization' => 16,
    'index-pattern' => 1,
];
ksort($expected);
$dashboardTitles = array_values(array_filter(
    array_column($objects, 'title'),
    static fn (?string $title): bool => str_starts_with((string) $title, 'MarketSphere —')
));
$verification = [
    'kibana_version' => $client->get('/api/status')->json('version.number'),
    'export_path' => $exportFile,
    'total_objects' => count($objects),
    'export_summary' => $exportSummary,
    'object_counts_by_type' => $counts,
    'market_sphere_dashboard_titles' => $dashboardTitles,
    'objects' => $objects,
    'expected_counts' => $expected,
    'verified' => $counts === $expected
        && ($exportSummary['exportedCount'] ?? null) === 19
        && ($exportSummary['missingRefCount'] ?? null) === 0
        && in_array('MarketSphere — Product Catalog Analytics', $dashboardTitles, true)
        && in_array('MarketSphere — Multi-Tenant Analytics', $dashboardTitles, true),
];

if (! $verification['verified']) {
    throw new RuntimeException('The exported NDJSON is missing expected dashboards or dependencies.');
}

$evidenceDir = __DIR__;
$evidenceText = [
    'Kibana 8.17.0 saved-object export verification',
    'Export source: POST /api/saved_objects/_export (includeReferencesDeep=true)',
    'Root objects: marketsphere-product-catalog-analytics, marketsphere-multi-tenant-analytics',
    'Export file: '.$exportFile,
    'Total exported objects: '.$verification['total_objects'],
    'Object types: dashboard=2, visualization=16, index-pattern=1',
    'Dashboard titles: MarketSphere — Product Catalog Analytics; MarketSphere — Multi-Tenant Analytics',
    'Verification: PASS; both dashboard roots and all referenced visualizations/data view are present.',
    'Import: Kibana > Stack Management > Saved Objects > Import; select this NDJSON; enable overwrite only when intentionally replacing these saved objects.',
];
file_put_contents(
    $evidenceDir.DIRECTORY_SEPARATOR.'06_saved_objects_export_verification.txt',
    implode(PHP_EOL, $evidenceText).PHP_EOL
);

echo json_encode($verification, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
