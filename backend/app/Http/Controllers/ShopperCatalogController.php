<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function products(Request $request, string $slug)
    {
        $data = $request->validate([
            'q' => 'sometimes|nullable|string|max:100',
            'category' => 'sometimes|nullable|string|max:60',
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

        $where = 'WHERE store_id = ?
                  AND tenant_id = ?
                  AND is_active = 1';

        $params = [$store->id, $store->tenant_id];

        if (!empty($data['q'])) {
            $where .= " AND (title LIKE ? ESCAPE '!'
                            OR sku LIKE ? ESCAPE '!')";

            $term = '%' . strtr($data['q'], [
                '!' => '!!',
                '%' => '!%',
                '_' => '!_'
            ]) . '%';

            $params[] = $term;
            $params[] = $term;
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

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;

        $total = DB::selectOne(
            "SELECT COUNT(*) AS total FROM products $where",
            $params
        )->total;

        $products = DB::select(
            "SELECT id, sku, title, category, price, stock_qty
             FROM products $where
             ORDER BY id LIMIT ? OFFSET ?",
            array_merge($params, [$limit, $offset])
        );

        return response()->json([
            'store' => $store,
            'data' => $products,
            'page' => $page,
            'per_page' => $limit,
            'total' => (int) $total
        ]);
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
