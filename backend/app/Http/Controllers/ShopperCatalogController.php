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
            'per_page' => 'sometimes|integer|min:1|max:100'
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
            'total' => (int) $total
        ]);
    }

    public function store(string $slug)
    {
        $store = DB::selectOne(
            'SELECT id, tenant_id, name, slug, currency FROM stores WHERE slug = ?',
            [$slug]
        );
        if (!$store) {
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
            'per_page' => 'sometimes|integer|min:1|max:100'
        ]);

        if (isset($data['min_price'], $data['max_price'])
            && $data['min_price'] > $data['max_price']) {
            return response()->json([
                'message' => 'Invalid price range'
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

        if (!$store) {
            return response()->json([
                'message' => 'Store not found'
            ], 404);
        }

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;
        $term = trim((string) ($data['q'] ?? ''));
        $result = null;

        if ($term !== '' && !config('elasticsearch.search_enabled')) {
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
    ): array
    {
        $where = 'WHERE store_id = ?
                  AND tenant_id = ?
                  AND is_active = 1';

        $params = [$store->id, $store->tenant_id];

        if ($term !== '') {
            $where .= " AND (title LIKE ? ESCAPE '!'
                            OR sku LIKE ? ESCAPE '!')";

            $likeTerm = '%' . strtr($term, [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_'
            ]) . '%';

            $params[] = $likeTerm;
            $params[] = $likeTerm;
        }

        if (!empty($data['category'])) {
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
    ): ?array
    {
        $filters = [
            ['term' => ['tenant_id' => $store->tenant_id]],
            ['term' => ['store_id' => $store->id]],
            ['term' => ['is_active' => true]],
        ];

        if (!empty($data['category'])) {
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

        if (!empty($data['category'])) {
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

        if (!$product) {
            return response()->json([
                'message' => 'Product not found'
            ], 404);
        }

        return response()->json($product);
    }
}
