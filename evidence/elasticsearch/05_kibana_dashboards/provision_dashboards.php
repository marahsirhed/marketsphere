<?php

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$index = (string) config('elasticsearch.product_index');
$dataViewId = 'marketsphere-products';
$baseUrl = rtrim((string) env('KIBANA_URL', 'http://localhost:5601'), '/');
$username = config('elasticsearch.username');
$password = config('elasticsearch.password');
$client = Http::baseUrl($baseUrl)
    ->timeout(60)
    ->connectTimeout(5)
    ->acceptJson()
    ->withHeaders(['kbn-xsrf' => 'marketsphere-dashboard-provisioning']);

if (filled($username) && filled($password)) {
    $client = $client->withBasicAuth($username, $password);
}

$api = static function (string $method, string $path, ?array $payload = null) use ($client) {
    $options = $payload === null ? [] : ['json' => $payload];
    $response = $client->send($method, $path, $options);

    if (! $response->successful()) {
        throw new RuntimeException(
            'Kibana '.$method.' '.$path.' failed with HTTP '.$response->status().': '.$response->body()
        );
    }

    return $response;
};

$dataView = $api('GET', '/api/data_views/data_view/'.rawurlencode($dataViewId))->json('data_view');

if (($dataView['title'] ?? null) !== $index
    || ($dataView['name'] ?? null) !== 'MarketSphere Products'
    || ! empty($dataView['timeFieldName'])) {
    throw new RuntimeException('The expected no-time-field product data view is not available.');
}

$numberFormat = ['id' => 'number', 'params' => ['pattern' => '0,0.00']];
$countMetric = [
    'id' => '1',
    'enabled' => true,
    'type' => 'count',
    'schema' => 'metric',
    'params' => [],
];

$metricVis = static function (string $field, string $type = 'count') use ($numberFormat): array {
    $params = ['field' => $field];

    if ($type === 'avg') {
        $params['format'] = $numberFormat;
    }

    return [
        'id' => '1',
        'enabled' => true,
        'type' => $type,
        'schema' => 'metric',
        'params' => $params,
    ];
};

$termBucket = static function (string $field, int $size = 10): array {
    return [
        'id' => '2',
        'enabled' => true,
        'type' => 'terms',
        'schema' => 'segment',
        'params' => [
            'field' => $field,
            'order' => 'desc',
            'orderBy' => '_count',
            'size' => $size,
            'otherBucket' => false,
            'missingBucket' => false,
        ],
    ];
};

$histogramBucket = [
    'id' => '2',
    'enabled' => true,
    'type' => 'histogram',
    'schema' => 'segment',
    'params' => [
        'field' => 'price',
        'interval' => 10,
        'min_doc_count' => 0,
    ],
];

$metricParams = [
    'addTooltip' => true,
    'addLegend' => false,
    'type' => 'metric',
    'metric' => [
        'percentageMode' => false,
        'useRanges' => false,
        'colorSchema' => 'Green to Red',
        'metricColorMode' => 'None',
        'colorsRange' => [['from' => 0, 'to' => 10000]],
        'labels' => ['show' => true],
        'invertColors' => false,
        'style' => [
            'bgFill' => '#000000',
            'bgColor' => false,
            'labelColor' => false,
            'subText' => '',
            'fontSize' => 24,
        ],
    ],
];

$barParams = [
    'type' => 'histogram',
    'addTooltip' => true,
    'addLegend' => false,
    'legendPosition' => 'right',
    'grid' => ['categoryLines' => false],
    'categoryAxes' => [[
        'id' => 'CategoryAxis-1',
        'type' => 'category',
        'position' => 'bottom',
        'show' => true,
        'scale' => ['type' => 'linear'],
        'labels' => ['show' => true, 'filter' => true, 'truncate' => 100],
        'title' => [],
        'style' => [],
    ]],
    'valueAxes' => [[
        'id' => 'ValueAxis-1',
        'name' => 'LeftAxis-1',
        'type' => 'value',
        'position' => 'left',
        'show' => true,
        'scale' => ['type' => 'linear', 'mode' => 'normal'],
        'labels' => ['show' => true, 'rotate' => 0, 'filter' => true, 'truncate' => 100],
        'title' => ['text' => ''],
        'style' => [],
    ]],
    'seriesParams' => [[
        'show' => true,
        'type' => 'histogram',
        'mode' => 'normal',
        'data' => ['label' => 'Products', 'id' => '1'],
        'interpolate' => 'linear',
        'valueAxis' => 'ValueAxis-1',
        'drawLinesBetweenPoints' => true,
        'lineWidth' => 2,
        'showCircles' => true,
        'circlesRadius' => 1,
    ]],
    'radiusRatio' => 0,
    'detailedTooltip' => true,
    'palette' => ['type' => 'palette', 'name' => 'default'],
    'times' => [],
    'addTimeMarker' => false,
    'truncateLegend' => true,
    'maxLegendLines' => 1,
    'labels' => ['show' => false],
    'thresholdLine' => [
        'show' => false,
        'value' => 10,
        'width' => 1,
        'style' => 'full',
        'color' => '#d36086',
    ],
];

$definitions = [
    [
        'id' => 'marketsphere-products-total',
        'title' => 'Total Products',
        'type' => 'metric',
        'aggs' => [$countMetric],
    ],
    [
        'id' => 'marketsphere-products-active',
        'title' => 'Active Products',
        'type' => 'metric',
        'query' => 'is_active:true',
        'aggs' => [$countMetric],
    ],
    [
        'id' => 'marketsphere-products-inactive',
        'title' => 'Inactive Products',
        'type' => 'metric',
        'query' => 'is_active:false',
        'aggs' => [$countMetric],
    ],
    [
        'id' => 'marketsphere-products-status',
        'title' => 'Active versus Inactive Products',
        'type' => 'pie',
        'aggs' => [
            [
                'id' => '2',
                'enabled' => true,
                'type' => 'filters',
                'schema' => 'segment',
                'params' => [
                    'filters' => [
                        ['input' => ['query' => 'is_active:true', 'language' => 'kuery'], 'label' => 'Active'],
                        ['input' => ['query' => 'is_active:false', 'language' => 'kuery'], 'label' => 'Inactive'],
                    ],
                    'otherBucket' => false,
                    'otherBucketLabel' => 'Other',
                    'missingBucket' => false,
                ],
            ],
            $countMetric,
        ],
    ],
    [
        'id' => 'marketsphere-products-category',
        'title' => 'Products by Category',
        'type' => 'histogram',
        'aggs' => [$countMetric, $termBucket('category')],
    ],
    [
        'id' => 'marketsphere-products-average-price',
        'title' => 'Average Product Price',
        'type' => 'metric',
        'aggs' => [$metricVis('price', 'avg')],
    ],
    [
        'id' => 'marketsphere-products-price-distribution',
        'title' => 'Product Price Distribution',
        'type' => 'histogram',
        'aggs' => [$countMetric, $histogramBucket],
    ],
    [
        'id' => 'marketsphere-products-total-stock',
        'title' => 'Total Stock Quantity',
        'type' => 'metric',
        'aggs' => [$metricVis('stock_qty', 'sum')],
    ],
    [
        'id' => 'marketsphere-products-out-of-stock',
        'title' => 'Out-of-Stock Products',
        'type' => 'metric',
        'query' => 'stock_qty:0',
        'aggs' => [$countMetric],
    ],
    [
        'id' => 'marketsphere-tenants-unique',
        'title' => 'Unique Tenants (approx.)',
        'type' => 'metric',
        'aggs' => [$metricVis('tenant_id', 'cardinality')],
    ],
    [
        'id' => 'marketsphere-stores-unique',
        'title' => 'Unique Stores (approx.)',
        'type' => 'metric',
        'aggs' => [$metricVis('store_id', 'cardinality')],
    ],
    [
        'id' => 'marketsphere-tenants-products',
        'title' => 'Total Products',
        'type' => 'metric',
        'aggs' => [$countMetric],
    ],
    [
        'id' => 'marketsphere-tenants-top-tenants',
        'title' => 'Top 10 Tenants by Product Count',
        'type' => 'histogram',
        'aggs' => [$countMetric, $termBucket('tenant_id')],
    ],
    [
        'id' => 'marketsphere-tenants-top-stores',
        'title' => 'Top 10 Stores by Product Count',
        'type' => 'histogram',
        'aggs' => [$countMetric, $termBucket('store_id')],
    ],
    [
        'id' => 'marketsphere-tenants-inventory',
        'title' => 'Inventory Distribution per Tenant',
        'type' => 'histogram',
        'aggs' => [$metricVis('stock_qty', 'sum'), $termBucket('tenant_id', 200)],
    ],
    [
        'id' => 'marketsphere-tenants-average-price',
        'title' => 'Average Product Price per Tenant',
        'type' => 'histogram',
        'aggs' => [$metricVis('price', 'avg'), $termBucket('tenant_id', 200)],
    ],
];

$pieParams = [
    'type' => 'pie',
    'addTooltip' => true,
    'addLegend' => true,
    'legendPosition' => 'right',
    'isDonut' => true,
    'labels' => [
        'show' => true,
        'values' => false,
        'last_level' => false,
        'truncate' => 100,
        'position' => 'default',
    ],
];

$createdVisualizations = [];

foreach ($definitions as $definition) {
    $visualizationParams = match ($definition['type']) {
        'metric' => $metricParams,
        'pie' => $pieParams,
        default => $barParams,
    };
    $attributes = [
        'title' => $definition['title'],
        'description' => '',
        'uiStateJSON' => '{}',
        'visState' => json_encode([
            'title' => $definition['title'],
            'type' => $definition['type'],
            'params' => $visualizationParams,
            'aggs' => $definition['aggs'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'kibanaSavedObjectMeta' => [
            'searchSourceJSON' => json_encode([
                'index' => $dataViewId,
                'query' => [
                    'language' => 'kuery',
                    'query' => $definition['query'] ?? '',
                ],
                'filter' => [],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ],
    ];
    $references = [[
        'name' => 'kibanaSavedObjectMeta.searchSourceJSON.index',
        'type' => 'index-pattern',
        'id' => $dataViewId,
    ]];
    $path = '/api/saved_objects/visualization/'.rawurlencode($definition['id']);
    $existing = $client->get($path);

    if ($existing->successful()) {
        if (($existing->json('attributes.title') ?? null) !== $definition['title']) {
            throw new RuntimeException('Saved object ID collision for '.$definition['id']);
        }
        $api('POST', $path.'?overwrite=true', ['attributes' => $attributes, 'references' => $references]);
        $createdVisualizations[] = [
            'id' => $definition['id'],
            'title' => $definition['title'],
            'created' => false,
            'updated' => true,
        ];
        continue;
    }

    if ($existing->status() !== 404) {
        throw new RuntimeException('Kibana visualization preflight failed with HTTP '.$existing->status());
    }

    $api('POST', $path, ['attributes' => $attributes, 'references' => $references]);
    $createdVisualizations[] = ['id' => $definition['id'], 'title' => $definition['title'], 'created' => true];
}

$makeDashboard = static function (string $id, string $title, array $visualizations, bool $withControls = false) use ($api, $client, $dataViewId): array {
    $panels = [];
    $references = [];
    $gridWidth = 48;
    $x = 0;
    $y = 0;

    foreach ($visualizations as $position => $visualization) {
        $panelId = (string) ($position + 1);
        $width = $visualization['small'] ?? false ? 16 : 24;
        $height = $visualization['small'] ?? false ? 7 : 12;

        if ($x + $width > $gridWidth) {
            $x = 0;
            $y += 12;
        }

        $panels[] = [
            'embeddableConfig' => [],
            'gridData' => ['x' => $x, 'y' => $y, 'w' => $width, 'h' => $height, 'i' => $panelId],
            'id' => $visualization['id'],
            'panelIndex' => $panelId,
            'panelRefName' => 'panel_'.$panelId,
            'type' => 'visualization',
        ];
        $references[] = [
            'name' => 'panel_'.$panelId,
            'type' => 'visualization',
            'id' => $visualization['id'],
        ];
        $x += $width;
    }

    $attributes = [
        'title' => $title,
        'description' => 'Administrative analytics sourced dynamically from the existing MarketSphere product index.',
        'timeRestore' => false,
        'optionsJSON' => json_encode([
            'hidePanelTitles' => false,
            'useMargins' => true,
            'syncColors' => true,
            'syncTooltips' => true,
            'syncCursor' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'panelsJSON' => json_encode($panels, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'kibanaSavedObjectMeta' => [
            'searchSourceJSON' => json_encode([
                'query' => ['language' => 'kuery', 'query' => ''],
                'filter' => [],
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ],
    ];

    if ($withControls) {
        $controls = [];

        foreach (['tenant_id' => 1, 'store_id' => 2] as $fieldName => $order) {
            $controls[$fieldName] = [
                'type' => 'optionsListControl',
                'order' => $order,
                'width' => 'medium',
                'grow' => false,
                'explicitInput' => [
                    'id' => $fieldName,
                    'dataViewId' => $dataViewId,
                    'fieldName' => $fieldName,
                    'title' => $fieldName === 'tenant_id' ? 'Tenant ID' : 'Store ID',
                    'searchTechnique' => 'prefix',
                    'singleSelect' => false,
                ],
            ];
            $references[] = [
                'name' => 'controlGroup_'.$fieldName.':optionsListDataView',
                'type' => 'index-pattern',
                'id' => $dataViewId,
            ];
        }

        $attributes['controlGroupInput'] = [
            'panelsJSON' => json_encode($controls, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'controlStyle' => 'oneLine',
            'chainingSystem' => 'HIERARCHICAL',
            'showApplySelections' => false,
            'ignoreParentSettingsJSON' => json_encode([
                'ignoreFilters' => false,
                'ignoreQuery' => false,
                'ignoreTimerange' => false,
                'ignoreValidations' => false,
            ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ];
    }

    $path = '/api/saved_objects/dashboard/'.rawurlencode($id);
    $existing = $client->get($path);

    if ($existing->successful()) {
        if (($existing->json('attributes.title') ?? null) !== $title) {
            throw new RuntimeException('Saved object ID collision for '.$id);
        }

        $api('POST', $path.'?overwrite=true', ['attributes' => $attributes, 'references' => $references]);

        return [
            'id' => $id,
            'title' => $title,
            'created' => false,
            'updated' => true,
            'panel_count' => count($panels),
            'control_count' => $withControls ? 2 : 0,
        ];
    }

    if ($existing->status() !== 404) {
        throw new RuntimeException('Kibana dashboard preflight failed with HTTP '.$existing->status());
    }

    $api('POST', $path, ['attributes' => $attributes, 'references' => $references]);

    return [
        'id' => $id,
        'title' => $title,
        'created' => true,
        'panel_count' => count($panels),
        'control_count' => $withControls ? 2 : 0,
    ];
};

$byId = [];
foreach ($definitions as $definition) {
    $byId[$definition['id']] = $definition;
}

$catalogPanels = array_map(
    static fn (string $id, bool $small = false): array => ['id' => $id, 'small' => $small],
    [
        'marketsphere-products-total',
        'marketsphere-products-active',
        'marketsphere-products-inactive',
        'marketsphere-products-status',
        'marketsphere-products-category',
        'marketsphere-products-average-price',
        'marketsphere-products-price-distribution',
        'marketsphere-products-total-stock',
        'marketsphere-products-out-of-stock',
    ],
    [true, true, true, false, false, true, false, true, true]
);

$tenantPanels = array_map(
    static fn (string $id, bool $small = false): array => ['id' => $id, 'small' => $small],
    [
        'marketsphere-tenants-unique',
        'marketsphere-stores-unique',
        'marketsphere-tenants-products',
        'marketsphere-tenants-top-tenants',
        'marketsphere-tenants-top-stores',
        'marketsphere-tenants-inventory',
        'marketsphere-tenants-average-price',
    ],
    [true, true, true, false, false, false, false]
);

$dashboardResults = [
    $makeDashboard(
        'marketsphere-product-catalog-analytics',
        'MarketSphere — Product Catalog Analytics',
        $catalogPanels
    ),
    $makeDashboard(
        'marketsphere-multi-tenant-analytics',
        'MarketSphere — Multi-Tenant Analytics',
        $tenantPanels,
        true
    ),
];

$result = [
    'kibana_version' => $api('GET', '/api/status')->json('version.number'),
    'data_view_id' => $dataViewId,
    'visualizations' => $createdVisualizations,
    'dashboards' => $dashboardResults,
];

$outputPath = __DIR__.DIRECTORY_SEPARATOR.'provisioning_result.json';
file_put_contents($outputPath, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
