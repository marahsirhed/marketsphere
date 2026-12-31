<?php

namespace App\Http\Controllers;

use App\Services\ElasticsearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class MerchantProductController extends Controller
{
    public function __construct(private ElasticsearchService $elasticsearch)
    {
    }

    private function product($account, $id)
    {
        return DB::selectOne(
            'SELECT id, store_id, sku, title, category,
                    price, stock_qty, is_active, created_at
             FROM products
             WHERE id = ? AND store_id = ? AND tenant_id = ?',
            [$id, $account->store_id, $account->tenant_id]
        );
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'limit' => 'sometimes|integer|min:1|max:100',
            'after_id' => 'sometimes|integer|min:0',
            'page' => 'sometimes|integer|min:1|max:100000',
            'q' => 'sometimes|nullable|string|max:100'
        ]);

        $account = $request->attributes->get('account');
        $limit = (int) ($data['limit'] ?? 20);
        $afterId = (int) ($data['after_id'] ?? 0);

        // Optional page-based view for the existing merchant UI.
        // Existing cursor clients retain their original response.
        if (isset($data['page'])) {
            $page = (int) $data['page'];
            $where = 'WHERE store_id = ? AND tenant_id = ?';
            $params = [$account->store_id, $account->tenant_id];

            if (isset($data['q']) && $data['q'] !== '') {
                $where .= " AND (title LIKE ? ESCAPE '!' OR sku LIKE ? ESCAPE '!')";
                $term = '%' . strtr($data['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $params[] = $term;
                $params[] = $term;
            }

            $total = DB::selectOne("SELECT COUNT(*) AS total FROM products $where", $params)->total;
            $products = DB::select(
                "SELECT id, store_id, sku, title, category, price, stock_qty, is_active
                 FROM products $where ORDER BY id LIMIT ? OFFSET ?",
                array_merge($params, [$limit, ($page - 1) * $limit])
            );

            return response()->json([
                'products' => $products,
                'next_after_id' => count($products) === $limit ? end($products)->id : null,
                'page' => $page, 'per_page' => $limit, 'total' => (int) $total
            ]);
        }

        $products = DB::select(
            'SELECT id, store_id, sku, title, category,
                    price, stock_qty, is_active
             FROM products
             WHERE store_id = ? AND tenant_id = ?
             AND id > ?
             ORDER BY id
             LIMIT ?',
            [$account->store_id, $account->tenant_id,
             $afterId, $limit]
        );

        return response()->json([
            'products' => $products,
            'next_after_id' => count($products) === $limit
                ? end($products)->id : null
        ]);
    }

    public function show(Request $request, $id)
    {
        $product = $this->product(
            $request->attributes->get('account'), $id
        );

        if (!$product) {
            return response()->json([
                'message' => 'Product not found'
            ], 404);
        }

        return response()->json($product);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sku' => 'required|string|max:40',
            'title' => 'required|string|max:200',
            'category' => 'required|string|max:60',
            'price' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'stock_qty' => 'required|integer|min:0|max:2147483647'
        ]);

        $account = $request->attributes->get('account');

        try {
            $product = DB::transaction(function () use ($data, $account) {
                DB::insert(
                    'INSERT INTO products
                    (tenant_id, store_id, sku, title, category,
                     price, stock_qty, is_active, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())',
                    [
                        $account->tenant_id,
                        $account->store_id,
                        $data['sku'],
                        $data['title'],
                        $data['category'],
                        $data['price'],
                        $data['stock_qty']
                    ]
                );

                return $this->product(
                    $account, DB::getPdo()->lastInsertId()
                );
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 1062) {
                return response()->json([
                    'message' => 'SKU already exists'
                ], 409);
            }

            throw $e;
        }

        DB::afterCommit(function () use ($product) {
            try {
                $this->elasticsearch->indexProduct((int) $product->id);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return response()->json($product, 201);
    }

    public function update(Request $request, $id)
    {
        $account = $request->attributes->get('account');

        if (!$this->product($account, $id)) {
            return response()->json([
                'message' => 'Product not found'
            ], 404);
        }

        $data = $request->validate([
            'sku' => 'sometimes|required|string|max:40',
            'title' => 'sometimes|required|string|max:200',
            'category' => 'sometimes|required|string|max:60',
            'price' => 'sometimes|required|numeric|min:0|max:99999999.99|decimal:0,2',
            'is_active' => 'sometimes|required|boolean'
        ]);

        if (!$data) {
            return response()->json([
                'message' => 'No changes provided'
            ], 422);
        }

        if (isset($data['is_active'])) {
            $data['is_active'] = (int) $data['is_active'];
        }

        $fields = [];

        foreach (array_keys($data) as $field) {
            $fields[] = $field . ' = ?';
        }

        try {
            DB::transaction(function () use ($data, $account, $id, $fields) {
                DB::update(
                    'UPDATE products SET ' . implode(', ', $fields) .
                    ' WHERE id = ? AND store_id = ? AND tenant_id = ?',
                    array_merge(array_values($data), [
                        $id, $account->store_id, $account->tenant_id
                    ])
                );
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 1062) {
                return response()->json([
                    'message' => 'SKU already exists'
                ], 409);
            }

            throw $e;
        }

        DB::afterCommit(function () use ($id) {
            try {
                $this->elasticsearch->indexProduct((int) $id);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return response()->json($this->product($account, $id));
    }

    public function stock(Request $request, $id)
    {
        $data = $request->validate([
            'adjustment' => 'required|integer|between:-2147483647,2147483647|not_in:0'
        ]);

        $account = $request->attributes->get('account');
        $change = (int) $data['adjustment'];

        $response = DB::transaction(function () use ($account, $id, $change) {
            $updated = DB::update(
                'UPDATE products SET stock_qty = stock_qty + ?
                 WHERE id = ? AND store_id = ? AND tenant_id = ?
                 AND stock_qty + ? BETWEEN 0 AND 2147483647',
                [$change, $id, $account->store_id,
                 $account->tenant_id, $change]
            );

            $product = $this->product($account, $id);

            if (!$product) {
                return response()->json([
                    'message' => 'Product not found'
                ], 404);
            }

            if (!$updated) {
                return response()->json([
                    'message' => 'Invalid stock adjustment'
                ], 409);
            }

            return response()->json($product);
        });

        if ($response->getStatusCode() === 200) {
            DB::afterCommit(function () use ($id) {
                try {
                    $this->elasticsearch->indexProduct((int) $id);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        return $response;
    }
}
