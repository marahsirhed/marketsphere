<?php

use Illuminate\Support\Facades\Http;

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$request = Http::baseUrl('http://localhost:5601')
    ->timeout(15)
    ->connectTimeout(3)
    ->acceptJson()
    ->withHeaders(['kbn-xsrf' => 'marketsphere-saved-object-verification']);
$username = config('elasticsearch.username');
$password = config('elasticsearch.password');

if (filled($username) && filled($password)) {
    $request = $request->withBasicAuth($username, $password);
}

$dataViews = $request->get('/api/data_views');
$result = [
    'data_views_http' => $dataViews->status(),
    'data_views' => [],
    'saved_objects' => [],
];

if ($dataViews->successful()) {
    foreach (($dataViews->json('data_view') ?? []) as $view) {
        $result['data_views'][] = [
            'id' => $view['id'] ?? null,
            'name' => $view['name'] ?? null,
            'title' => $view['title'] ?? null,
            'time_field_name' => $view['timeFieldName'] ?? null,
        ];
    }
}

foreach (['dashboard', 'visualization', 'lens', 'index-pattern', 'controlGroup'] as $type) {
    $response = $request->get('/api/saved_objects/_find', [
        'type' => $type,
        'per_page' => 100,
    ]);
    $objects = [];

    if ($response->successful()) {
        foreach (($response->json('saved_objects') ?? []) as $object) {
            $objects[] = [
                'id' => $object['id'] ?? null,
                'title' => $object['attributes']['title'] ?? null,
                'type' => $object['type'] ?? null,
            ];
        }
    }

    $result['saved_objects'][$type] = [
        'http' => $response->status(),
        'total' => $response->json('total'),
        'objects' => $objects,
    ];
}

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
