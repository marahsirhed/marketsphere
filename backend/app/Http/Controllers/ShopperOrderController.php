<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopperOrderController extends Controller
{
    public function index(Request $request)
    {
        $account = $request->attributes->get('account');

        $data = $request->validate([
            'page' => 'sometimes|integer|min:1|max:100000',
            'per_page' => 'sometimes|integer|min:1|max:100'
        ]);

        $page = (int) ($data['page'] ?? 1);
        $limit = (int) ($data['per_page'] ?? 20);
        $offset = ($page - 1) * $limit;

        $params = [
            $account->customer_id,
            $account->store_id,
            $account->tenant_id
        ];

        $where = 'WHERE customer_id = ?
                  AND store_id = ?
                  AND tenant_id = ?';

        $orders = DB::select(
            "SELECT id, order_number, status, currency,
                    subtotal, shipping_fee, discount,
                    total, item_count, created_at, updated_at
             FROM orders $where
             ORDER BY id DESC LIMIT ? OFFSET ?",
            array_merge($params, [$limit, $offset])
        );

        $total = DB::selectOne(
            "SELECT COUNT(*) AS total FROM orders $where",
            $params
        )->total;

        return response()->json([
            'data' => $orders,
            'page' => $page,
            'per_page' => $limit,
            'total' => (int) $total
        ]);
    }

    public function show(Request $request, string $id)
    {
        $account = $request->attributes->get('account');

        $order = DB::selectOne(
            'SELECT id, order_number, status, currency,
                    subtotal, shipping_fee, discount, total,
                    item_count, shipping_city, shipping_country,
                    created_at, updated_at
             FROM orders
             WHERE id = ?
               AND customer_id = ?
               AND store_id = ?
               AND tenant_id = ?',
            [
                $id,
                $account->customer_id,
                $account->store_id,
                $account->tenant_id
            ]
        );

        if (!$order) {
            abort(404, 'Order not found');
        }

        $items = DB::select(
            'SELECT oi.product_id, p.title,
                    oi.quantity, oi.unit_price, oi.line_total
             FROM order_items oi
             LEFT JOIN products p
               ON p.id = oi.product_id
              AND p.tenant_id = oi.tenant_id
              AND p.store_id = ?
             WHERE oi.order_id = ?
               AND oi.tenant_id = ?
             ORDER BY oi.id',
            [
                $account->store_id,
                $id,
                $account->tenant_id
            ]
        );

        return response()->json([
            'order' => $order,
            'items' => $items
        ]);
    }
}
