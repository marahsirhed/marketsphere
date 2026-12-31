<?php

return [
    'url' => env('ELASTICSEARCH_URL', 'http://127.0.0.1:9200'),
    'username' => env('ELASTICSEARCH_USERNAME'),
    'password' => env('ELASTICSEARCH_PASSWORD'),
    'product_index' => env('ELASTICSEARCH_PRODUCT_INDEX', 'marketsphere-full-products'),
    'store_index' => env('ELASTICSEARCH_STORE_INDEX', 'marketsphere-full-stores'),
    'product_mapping' => base_path('../elasticsearch/product-mapping.json'),
    'store_mapping' => base_path('../elasticsearch/store-mapping.json'),
    'timeout' => (int) env('ELASTICSEARCH_TIMEOUT', 60),
    'connect_timeout' => (int) env('ELASTICSEARCH_CONNECT_TIMEOUT', 5),
    'batch_size' => (int) env('ELASTICSEARCH_PRODUCT_BATCH_SIZE', 500),
    'store_batch_size' => (int) env('ELASTICSEARCH_STORE_BATCH_SIZE', 100),
    'search_enabled' => env('ELASTICSEARCH_SEARCH_ENABLED', false),
    'sync_enabled' => env('ELASTICSEARCH_SYNC_ENABLED', true),
    'search_timeout' => (int) env('ELASTICSEARCH_SEARCH_TIMEOUT', 3),
    'search_connect_timeout' => (int) env('ELASTICSEARCH_SEARCH_CONNECT_TIMEOUT', 1),
    'search_max_result_window' => (int) env('ELASTICSEARCH_SEARCH_MAX_RESULT_WINDOW', 10000),
];
