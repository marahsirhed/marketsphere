<?php

namespace App\Http\Controllers;

use App\Services\ElasticsearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ShopperCatalogController extends Controller
{
    public function stores(Request $request)
    {
        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;

        $stores = DB::select(
            'SELECT id, name, slug, currency
             FROM stores
             ORDER BY id LIMIT ? OFFSET ?',
            [$limit, $offset]
        );

        $total = DB::selectOne(
            'SELECT COUNT(*) AS total FROM stores'
        )->total;

        return response()->json([
            'data' => $stores,
            'page' => $page,
            'per_page' => $limit,
            'total' => (int) $total,
        ]);
    }

    public function store(string $slug)
    {
        $store = DB::selectOne(
            'SELECT id, tenant_id, name, slug, currency FROM stores WHERE slug = ?',
            [$slug]
        );
        if (! $store) {
            abort(404, 'Store not found');
        }

        $categories = DB::select(
            'SELECT DISTINCT category FROM products
             WHERE store_id = ? AND tenant_id = ? AND is_active = 1
             ORDER BY category',
            [$store->id, $store->tenant_id]
        );
        $store->categories = array_map(
            fn ($row) => ['id' => $row->category, 'name' => $row->category],
            $categories
        );

        return response()->json($store);
    }

    public function products(Request $request, string $slug)
    {
        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
            'sort' => 'sometimes|in:newest,price_asc,price_desc',
            'category' => 'sometimes|nullable|string|max:60',
            'category_id' => 'sometimes|nullable|string|max:60',
            'min_price' => 'sometimes|numeric|min:0|max:99999999.99',
            'max_price' => 'sometimes|numeric|min:0|max:99999999.99',
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        if (isset($data['min_price'], $data['max_price'])
            && $data['min_price'] > $data['max_price']) {
            return response()->json([
                'message' => 'Invalid price range',
            ], 422);
        }

        if (isset($data['category'], $data['category_id'])
            && $data['category'] !== $data['category_id']) {
            return response()->json([
                'message' => 'Conflicting category filters',
            ], 422);
        }

        $data['category'] = $data['category'] ?? $data['category_id'] ?? null;

        $store = DB::selectOne(
            'SELECT id, tenant_id, name, slug, currency
             FROM stores WHERE slug = ?',
            [$slug]
        );

        if (! $store) {
            return response()->json([
                'message' => 'Store not found',
            ], 404);
        }

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;
        $term = trim((string) ($data['q'] ?? ''));
        $result = null;

        if ($term !== '' && ! config('elasticsearch.search_enabled')) {
            Log::info(
                'Elasticsearch product search used MySQL fallback.',
                ['reason' => 'disabled']
            );
        } elseif ($term !== '') {
            $maxWindow = (int) config(
                'elasticsearch.search_max_result_window',
                10000
            );

            if ($maxWindow < 1 || $offset + $limit > $maxWindow) {
                Log::info(
                    'Elasticsearch product search used MySQL fallback.',
                    ['reason' => 'result_window_limit']
                );
            } else {
                $result = $this->searchProductsInElasticsearch(
                    $term,
                    $data,
                    $store,
                    $offset,
                    $limit
                );
            }
        }

        $result ??= $this->searchProductsInMysql(
            $term,
            $data,
            $store,
            $offset,
            $limit
        );

        return response()->json([
            'store' => $store,
            'data' => $result['products'],
            'page' => $page,
            'per_page' => $limit,
            'total' => $result['total'],
        ]);
    }

    private function searchProductsInMysql(
        string $term,
        array $data,
        object $store,
        int $offset,
        int $limit
    ): array {
        $where = 'WHERE store_id = ?
                  AND tenant_id = ?
                  AND is_active = 1';

        $params = [$store->id, $store->tenant_id];

        if ($term !== '') {
            $where .= " AND (title LIKE ? ESCAPE '!'
                            OR sku LIKE ? ESCAPE '!')";

            $likeTerm = '%'.strtr($term, [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_',
            ]).'%';

            $params[] = $likeTerm;
            $params[] = $likeTerm;
        }

        if (! empty($data['category'])) {
            $where .= ' AND category = ?';
            $params[] = $data['category'];
        }

        if (isset($data['min_price'])) {
            $where .= ' AND price >= ?';
            $params[] = $data['min_price'];
        }

        if (isset($data['max_price'])) {
            $where .= ' AND price <= ?';
            $params[] = $data['max_price'];
        }

        $total = DB::selectOne(
            "SELECT COUNT(*) AS total FROM products $where",
            $params
        )->total;

        // Only fixed SQL expressions are chosen; never interpolate a user value.
        // Preserve the original id order when no sort is requested.
        $orderBy = match ($data['sort'] ?? null) {
            'newest' => 'created_at DESC, id DESC',
            'price_asc' => 'price ASC, id ASC',
            'price_desc' => 'price DESC, id ASC',
            default => 'id ASC'
        };

        $products = DB::select(
            "SELECT id, sku, title, category, price, stock_qty
             FROM products $where
             ORDER BY $orderBy LIMIT ? OFFSET ?",
            array_merge($params, [$limit, $offset])
        );

        return [
            'total' => (int) $total,
            'products' => $products,
        ];
    }

    private function searchProductsInElasticsearch(
        string $term,
        array $data,
        object $store,
        int $offset,
        int $limit
    ): ?array {
        $filters = [
            ['term' => ['tenant_id' => $store->tenant_id]],
            ['term' => ['store_id' => $store->id]],
            ['term' => ['is_active' => true]],
        ];

        if (! empty($data['category'])) {
            $filters[] = [
                'term' => [
                    'category' => [
                        'value' => $data['category'],
                        'case_insensitive' => true,
                    ],
                ],
            ];
        }

        $priceRange = [];

        if (isset($data['min_price'])) {
            $priceRange['gte'] = $data['min_price'];
        }

        if (isset($data['max_price'])) {
            $priceRange['lte'] = $data['max_price'];
        }

        if ($priceRange !== []) {
            $filters[] = ['range' => ['price' => $priceRange]];
        }

        $escapedTerm = str_replace(
            ['\\', '*', '?'],
            ['\\\\', '\\*', '\\?'],
            $term
        );

        $sort = match ($data['sort'] ?? null) {
            'newest' => [
                ['created_at' => ['order' => 'desc']],
                ['id' => ['order' => 'desc']],
            ],
            'price_asc' => [
                ['price' => ['order' => 'asc']],
                ['id' => ['order' => 'asc']],
            ],
            'price_desc' => [
                ['price' => ['order' => 'desc']],
                ['id' => ['order' => 'asc']],
            ],
            default => [
                ['_score' => ['order' => 'desc']],
                ['id' => ['order' => 'asc']],
            ],
        };

        try {
            $result = app(ElasticsearchService::class)
                ->searchProducts([
                    'from' => $offset,
                    'size' => $limit,
                    'track_total_hits' => true,
                    '_source' => ['id', 'tenant_id', 'store_id', 'is_active'],
                    'query' => [
                        'bool' => [
                            'filter' => $filters,
                            'should' => [
                                [
                                    'term' => [
                                        'sku' => [
                                            'value' => $term,
                                            'case_insensitive' => true,
                                            'boost' => 30,
                                        ],
                                    ],
                                ],
                                [
                                    'wildcard' => [
                                        'sku' => [
                                            'value' => '*'.$escapedTerm.'*',
                                            'case_insensitive' => true,
                                            'boost' => 3,
                                        ],
                                    ],
                                ],
                                [
                                    'match' => [
                                        'title' => [
                                            'query' => $term,
                                            'fuzziness' => 'AUTO',
                                            'operator' => 'and',
                                            'boost' => 2,
                                        ],
                                    ],
                                ],
                            ],
                            'minimum_should_match' => 1,
                        ],
                    ],
                    'sort' => $sort,
                ]);
        } catch (RuntimeException $exception) {
            Log::warning(
                'Elasticsearch product search failed; using MySQL fallback.',
                ['exception_type' => get_class($exception)]
            );

            return null;
        }

        foreach ($result['documents'] as $document) {
            $source = $document['source'];

            if ((string) ($source['id'] ?? '') !== $document['id']
                || (string) ($source['tenant_id'] ?? '') !== (string) $store->tenant_id
                || (string) ($source['store_id'] ?? '') !== (string) $store->id
                || ($source['is_active'] ?? null) !== true) {
                Log::info(
                    'Elasticsearch product search used MySQL fallback.',
                    ['reason' => 'authoritative_product_validation']
                );

                return null;
            }
        }

        if ($result['total'] > $offset && $result['ids'] === []) {
            Log::info(
                'Elasticsearch product search used MySQL fallback.',
                ['reason' => 'authoritative_product_validation']
            );

            return null;
        }

        if ($result['ids'] === []) {
            return [
                'total' => $result['total'],
                'products' => [],
            ];
        }

        $query = DB::table('products')
            ->select(['id', 'sku', 'title', 'category', 'price', 'stock_qty'])
            ->whereIn('id', $result['ids'])
            ->where('tenant_id', $store->tenant_id)
            ->where('store_id', $store->id)
            ->where('is_active', 1);

        if (! empty($data['category'])) {
            $query->where('category', $data['category']);
        }

        if (isset($data['min_price'])) {
            $query->where('price', '>=', $data['min_price']);
        }

        if (isset($data['max_price'])) {
            $query->where('price', '<=', $data['max_price']);
        }

        $productsById = [];

        foreach ($query->get() as $product) {
            $productsById[(string) $product->id] = $product;
        }

        if (count($productsById) !== count($result['ids'])) {
            Log::info(
                'Elasticsearch product search used MySQL fallback.',
                ['reason' => 'authoritative_product_validation']
            );

            return null;
        }

        $products = array_map(
            static fn (string $id) => $productsById[$id],
            $result['ids']
        );

        return [
            'total' => $result['total'],
            'products' => $products,
        ];
    }

    public function globalProducts(Request $request)
    {
        $data = $request->validate([
            'q' => 'required|string|min:1|max:100',
            'category' => 'sometimes|nullable|string|max:60',
            'min_price' => 'sometimes|numeric|min:0|max:99999999.99',
            'max_price' => 'sometimes|numeric|min:0|max:99999999.99',
            'sort' => 'sometimes|in:newest,price_asc,price_desc',
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        if (isset($data['min_price'], $data['max_price'])
            && $data['min_price'] > $data['max_price']) {
            return response()->json(['message' => 'Invalid price range'], 422);
        }

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;
        $term = trim($data['q']);
        $result = null;
        $maxWindow = (int) config('elasticsearch.search_max_result_window', 10000);

        if (! config('elasticsearch.search_enabled')) {
            Log::info('Elasticsearch global product search used MySQL fallback.', [
                'reason' => 'disabled',
            ]);
        } elseif ($maxWindow < 1 || $offset + $limit > $maxWindow) {
            Log::info('Elasticsearch global product search used MySQL fallback.', [
                'reason' => 'result_window_limit',
            ]);
        } else {
            $result = $this->searchGlobalProductsInElasticsearch(
                $term,
                $data,
                $offset,
                $limit
            );
        }

        $result ??= $this->searchGlobalProductsInMysql($term, $data, $offset, $limit);

        return response()->json([
            'data' => $result['products'],
            'page' => $page,
            'per_page' => $limit,
            'total' => $result['total'],
        ]);
    }

    public function searchStores(Request $request)
    {
        $data = $request->validate([
            'q' => 'required|string|min:1|max:100',
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;
        $term = trim($data['q']);
        $result = null;
        $maxWindow = (int) config('elasticsearch.search_max_result_window', 10000);

        if (! config('elasticsearch.search_enabled')) {
            Log::info('Elasticsearch store search used MySQL fallback.', [
                'reason' => 'disabled',
            ]);
        } elseif ($maxWindow < 1 || $offset + $limit > $maxWindow) {
            Log::info('Elasticsearch store search used MySQL fallback.', [
                'reason' => 'result_window_limit',
            ]);
        } else {
            $result = $this->searchStoresInElasticsearch($term, $offset, $limit);
        }

        $result ??= $this->searchStoresInMysql($term, $offset, $limit);

        return response()->json([
            'data' => $result['stores'],
            'page' => $page,
            'per_page' => $limit,
            'total' => $result['total'],
        ]);
    }

    private function searchGlobalProductsInElasticsearch(
        string $term,
        array $data,
        int $offset,
        int $limit
    ): ?array {
        $filters = [['term' => ['is_active' => true]]];

        if (! empty($data['category'])) {
            $filters[] = ['term' => [
                'category' => [
                    'value' => $data['category'],
                    'case_insensitive' => true,
                ],
            ]];
        }

        $price = [];
        if (isset($data['min_price'])) {
            $price['gte'] = $data['min_price'];
        }
        if (isset($data['max_price'])) {
            $price['lte'] = $data['max_price'];
        }
        if ($price !== []) {
            $filters[] = ['range' => ['price' => $price]];
        }

        $escapedTerm = str_replace(['\\', '*', '?'], ['\\\\', '\\*', '\\?'], $term);

        try {
            $result = app(ElasticsearchService::class)->searchProducts([
                'from' => $offset,
                'size' => $limit,
                'track_total_hits' => true,
                '_source' => ['id', 'tenant_id', 'store_id', 'sku', 'title', 'is_active'],
                'query' => [
                    'bool' => [
                        'filter' => $filters,
                        'should' => [
                            ['term' => ['sku' => [
                                'value' => $term,
                                'case_insensitive' => true,
                                'boost' => 30,
                            ]]],
                            ['wildcard' => ['sku' => [
                                'value' => '*'.$escapedTerm.'*',
                                'case_insensitive' => true,
                                'boost' => 3,
                            ]]],
                            ['match' => ['title' => [
                                'query' => $term,
                                'fuzziness' => 'AUTO',
                                'operator' => 'and',
                                'boost' => 2,
                            ]]],
                        ],
                        'minimum_should_match' => 1,
                    ],
                ],
                'sort' => match ($data['sort'] ?? null) {
                    'newest' => [
                        ['created_at' => ['order' => 'desc']],
                        ['id' => ['order' => 'desc']],
                    ],
                    'price_asc' => [
                        ['price' => ['order' => 'asc']],
                        ['id' => ['order' => 'asc']],
                    ],
                    'price_desc' => [
                        ['price' => ['order' => 'desc']],
                        ['id' => ['order' => 'asc']],
                    ],
                    default => [
                        ['_score' => ['order' => 'desc']],
                        ['id' => ['order' => 'asc']],
                    ],
                },
            ]);
        } catch (RuntimeException $exception) {
            Log::warning(
                'Elasticsearch global product search failed; using MySQL fallback.',
                ['exception_type' => get_class($exception)]
            );

            return null;
        }

        foreach ($result['documents'] as $document) {
            $source = $document['source'];
            if ((string) ($source['id'] ?? '') !== $document['id']
                || ($source['is_active'] ?? null) !== true) {
                Log::info('Elasticsearch global product search used MySQL fallback.', [
                    'reason' => 'authoritative_product_validation',
                ]);

                return null;
            }
        }

        if ($result['total'] > $offset && $result['ids'] === []) {
            return null;
        }

        if ($result['ids'] === []) {
            return ['total' => $result['total'], 'products' => []];
        }

        $query = DB::table('products as p')
            ->join('stores as s', function ($join): void {
                $join->on('s.id', '=', 'p.store_id')
                    ->on('s.tenant_id', '=', 'p.tenant_id');
            })
            ->whereIn('p.id', $result['ids'])
            ->where('p.is_active', 1);

        if (! empty($data['category'])) {
            $query->where('p.category', $data['category']);
        }
        if (isset($data['min_price'])) {
            $query->where('p.price', '>=', $data['min_price']);
        }
        if (isset($data['max_price'])) {
            $query->where('p.price', '<=', $data['max_price']);
        }

        $rows = $query->select([
            'p.id', 'p.tenant_id', 'p.store_id', 'p.sku', 'p.title',
            'p.category', 'p.price', 'p.stock_qty', 'p.is_active',
            'p.created_at', 's.name as store_name', 's.slug as store_slug',
            's.currency as store_currency',
        ])->get();
        $productsById = [];
        foreach ($rows as $row) {
            $productsById[(string) $row->id] = $row;
        }

        if (count($productsById) !== count($result['ids'])) {
            Log::info('Elasticsearch global product search used MySQL fallback.', [
                'reason' => 'authoritative_product_validation',
            ]);

            return null;
        }

        foreach ($result['documents'] as $document) {
            $source = $document['source'];
            $product = $productsById[$document['id']];
            if (($source['sku'] ?? null) !== $product->sku
                || ($source['title'] ?? null) !== $product->title) {
                Log::info('Elasticsearch global product search used MySQL fallback.', [
                    'reason' => 'stale_search_fields',
                ]);

                return null;
            }
        }

        $products = [];
        foreach ($result['ids'] as $id) {
            $row = $productsById[$id];
            $products[] = [
                'id' => $row->id,
                'sku' => $row->sku,
                'title' => $row->title,
                'category' => $row->category,
                'price' => $row->price,
                'stock_qty' => $row->stock_qty,
                'is_active' => (bool) $row->is_active,
                'store' => [
                    'id' => $row->store_id,
                    'name' => $row->store_name,
                    'slug' => $row->store_slug,
                    'currency' => $row->store_currency,
                ],
            ];
        }

        return ['total' => $result['total'], 'products' => $products];
    }

    private function searchGlobalProductsInMysql(
        string $term,
        array $data,
        int $offset,
        int $limit
    ): array {
        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query = DB::table('products as p')
            ->join('stores as s', function ($join): void {
                $join->on('s.id', '=', 'p.store_id')
                    ->on('s.tenant_id', '=', 'p.tenant_id');
            })
            ->where('p.is_active', 1)
            ->where(function ($where) use ($pattern): void {
                $where->whereRaw("p.title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("p.sku LIKE ? ESCAPE '!'", [$pattern]);
            });

        if (! empty($data['category'])) {
            $query->where('p.category', $data['category']);
        }
        if (isset($data['min_price'])) {
            $query->where('p.price', '>=', $data['min_price']);
        }
        if (isset($data['max_price'])) {
            $query->where('p.price', '<=', $data['max_price']);
        }

        $total = (clone $query)->count('p.id');
        $products = $query->select([
            'p.id', 'p.sku', 'p.title', 'p.category', 'p.price',
            'p.stock_qty', 's.id as store_id', 's.name as store_name',
            's.slug as store_slug', 's.currency as store_currency',
        ]);
        match ($data['sort'] ?? null) {
            'newest' => $products->orderByDesc('p.created_at')->orderByDesc('p.id'),
            'price_asc' => $products->orderBy('p.price')->orderBy('p.id'),
            'price_desc' => $products->orderByDesc('p.price')->orderBy('p.id'),
            default => $products->orderByRaw('CASE WHEN p.sku = ? THEN 0 ELSE 1 END', [$term])
                ->orderBy('p.id'),
        };
        $products = $products->limit($limit)
            ->offset($offset)
            ->get()
            ->map(static fn ($row): array => [
                'id' => $row->id,
                'sku' => $row->sku,
                'title' => $row->title,
                'category' => $row->category,
                'price' => $row->price,
                'stock_qty' => $row->stock_qty,
                'is_active' => true,
                'store' => [
                    'id' => $row->store_id,
                    'name' => $row->store_name,
                    'slug' => $row->store_slug,
                    'currency' => $row->store_currency,
                ],
            ])->all();

        return ['total' => (int) $total, 'products' => $products];
    }

    private function searchStoresInElasticsearch(
        string $term,
        int $offset,
        int $limit
    ): ?array {
        try {
            $result = app(ElasticsearchService::class)->searchStores([
                'from' => $offset,
                'size' => $limit,
                'track_total_hits' => true,
                '_source' => ['id', 'name'],
                'query' => [
                    'match' => [
                        'name' => [
                            'query' => $term,
                            'fuzziness' => 'AUTO',
                            'operator' => 'and',
                        ],
                    ],
                ],
                'sort' => [
                    ['_score' => ['order' => 'desc']],
                    ['id' => ['order' => 'asc']],
                ],
            ]);
        } catch (RuntimeException $exception) {
            Log::warning('Elasticsearch store search failed; using MySQL fallback.', [
                'exception_type' => get_class($exception),
            ]);

            return null;
        }

        if ($result['total'] > $offset && $result['ids'] === []) {
            Log::info('Elasticsearch store search used MySQL fallback.', [
                'reason' => 'authoritative_store_validation',
            ]);

            return null;
        }

        foreach ($result['documents'] as $document) {
            if ((string) ($document['source']['id'] ?? '') !== $document['id']) {
                Log::info('Elasticsearch store search used MySQL fallback.', [
                    'reason' => 'authoritative_store_validation',
                ]);

                return null;
            }
        }

        $stores = $result['ids'] === []
            ? collect()
            : DB::table('stores')->whereIn('id', $result['ids'])
                ->get(['id', 'name', 'slug', 'currency'])
                ->keyBy(static fn ($store): string => (string) $store->id);

        if ($stores->count() !== count($result['ids'])) {
            Log::info('Elasticsearch store search used MySQL fallback.', [
                'reason' => 'authoritative_store_validation',
            ]);

            return null;
        }

        foreach ($result['documents'] as $document) {
            if (($document['source']['name'] ?? null)
                !== $stores[$document['id']]->name) {
                Log::info('Elasticsearch store search used MySQL fallback.', [
                    'reason' => 'stale_search_fields',
                ]);

                return null;
            }
        }

        $ordered = array_map(
            static fn (string $id) => $stores[$id],
            $result['ids']
        );

        return ['total' => $result['total'], 'stores' => $ordered];
    }

    private function searchStoresInMysql(string $term, int $offset, int $limit): array
    {
        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query = DB::table('stores')
            ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern]);
        $total = (clone $query)->count();
        $stores = $query->orderBy('id')
            ->offset($offset)
            ->limit($limit)
            ->get(['id', 'name', 'slug', 'currency'])
            ->all();

        return ['total' => (int) $total, 'stores' => $stores];
    }

    public function show(string $slug, string $id)
    {
        $product = DB::selectOne(
            'SELECT p.id, p.sku, p.title, p.category,
                    p.price, p.stock_qty, s.currency
             FROM products p
             JOIN stores s ON s.id = p.store_id
                          AND s.tenant_id = p.tenant_id
             WHERE s.slug = ?
               AND p.id = ?
               AND p.is_active = 1',
            [$slug, $id]
        );

        if (! $product) {
            return response()->json([
                'message' => 'Product not found',
            ], 404);
        }

        return response()->json($product);
    }
}
