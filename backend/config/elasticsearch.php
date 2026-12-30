<?php

return [
    'url' => env('ELASTICSEARCH_URL', 'http://127.0.0.1:9200'),
    'username' => env('ELASTICSEARCH_USERNAME'),
    'password' => env('ELASTICSEARCH_PASSWORD'),
    'product_index' => env('ELASTICSEARCH_PRODUCT_INDEX', 'marketsphere-full-products'),
    'product_mapping' => base_path('../elasticsearch/product-mapping.json'),
    'timeout' => (int) env('ELASTICSEARCH_TIMEOUT', 60),
    'batch_size' => (int) env('ELASTICSEARCH_PRODUCT_BATCH_SIZE', 500),
];
