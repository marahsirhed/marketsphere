<?php

namespace App\Http\Controllers;

use App\Services\ElasticsearchService;
use App\Services\ShopperCart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;

class ShopperCheckoutController extends Controller
{
    public function __construct(
        private ShopperCart $cart,
        private ElasticsearchService $elasticsearch
    )
    {
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'shipping_city' => 'sometimes|nullable|string|max:80'
        ]);

        $key = $request->header('Idempotency-Key', '');

        if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $key)) {
            abort(422, 'A valid Idempotency-Key is required');
        }

        $account = $request->attributes->get('account');

        $number = 'W-' . substr(
            hash('sha256', $account->id . ':' . $key),
            0, 22
        );

        return $this->cart->withLock(
            $account,
            function () use ($account, $number, $data) {

                $cartItems = $this->cart->items($account);
                ksort($cartItems, SORT_NUMERIC);

                $originalTimeout = (int) DB::selectOne(
                    'SELECT @@SESSION.innodb_lock_wait_timeout AS value'
                )->value;

                DB::statement(
                    'SET SESSION innodb_lock_wait_timeout = 5'
                );

                try {
                    $result = $this->runWithRetry(
                        fn () => $this->placeOrder(
                            $account, $number, $cartItems, $data
                        )
                    );
                } finally {
                    DB::statement(
                        'SET SESSION innodb_lock_wait_timeout = '
                        . $originalTimeout
                    );
                }

                if (!$result['replayed']) {
                    try {
                        $this->cart->clear($account);
                        $result['cart_cleared'] = true;
                    } catch (\Throwable $e) {
                        report($e);
                        $result['cart_cleared'] = false;
                    }
                }

                return response()->json(
                    $result,
                    $result['replayed'] ? 200 : 201
                );
            }
        );
    }

    private function runWithRetry(callable $operation)
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction($operation);
            } catch (QueryException $e) {
                $code = (int) ($e->errorInfo[1] ?? 0);

                if (!in_array($code, [1205, 1213], true)) {
                    throw $e;
                }

                if ($attempt === 3) {
                    abort(409, 'Checkout busy. Please retry.');
                }

                usleep(100000 * $attempt + random_int(0, 50000));
            }
        }
    }

    private function placeOrder(
        object $account, string $number,
        array $cartItems, array $data
    ): array {

        $customer = DB::selectOne(
            'SELECT id, city, country_code FROM customers
             WHERE id = ? AND store_id = ? AND tenant_id = ?
             FOR UPDATE',
            [
                $account->customer_id,
                $account->store_id,
                $account->tenant_id
            ]
        );

        if (!$customer) {
            abort(403, 'Customer not allowed');
        }

        $existing = DB::selectOne(
            'SELECT id, order_number, status, total, currency
             FROM orders
             WHERE customer_id = ?
               AND store_id = ? AND tenant_id = ?
               AND order_number = ?',
            [
                $customer->id,
                $account->store_id,
                $account->tenant_id,
                $number
            ]
        );

        if ($existing) {
            return [
                'message' => 'Order already created',
                'order' => $existing,
                'replayed' => true
            ];
        }

        if (!$cartItems) {
            abort(422, 'Cart is empty');
        }

        $store = DB::selectOne(
            'SELECT currency FROM stores
             WHERE id = ? AND tenant_id = ?',
            [$account->store_id, $account->tenant_id]
        );

        if (!$store) {
            abort(404, 'Store not found');
        }

        $lines = [];
        $total = 0;
        $affectedProductIds = [];

        foreach ($cartItems as $id => $qty) {
            $qty = (int) $qty;

            if ($qty < 1 || $qty > 1000) {
                abort(422, 'Invalid quantity');
            }

            $product = DB::selectOne(
                'SELECT id, price, stock_qty FROM products
                 WHERE id = ? AND store_id = ?
                   AND tenant_id = ? AND is_active = 1
                 FOR UPDATE',
                [$id, $account->store_id, $account->tenant_id]
            );

            if (!$product || $product->stock_qty < $qty) {
                abort(409, 'Product unavailable or insufficient stock');
            }

            $cents = (int) str_replace('.', '', $product->price);
            $lineTotal = $cents * $qty;
            $total += $lineTotal;

            if ($total > 999999999999 || $lineTotal < 0) {
                abort(422, 'Order total exceeds allowed limit');
            }

            $changed = DB::update(
                'UPDATE products
                 SET stock_qty = stock_qty - ?
                 WHERE id = ? AND store_id = ?
                   AND tenant_id = ? AND stock_qty >= ?',
                [
                    $qty, $id,
                    $account->store_id,
                    $account->tenant_id, $qty
                ]
            );

            if ($changed !== 1) {
                abort(409, 'Insufficient stock');
            }

            $lines[] = [
                'id' => $id,
                'quantity' => $qty,
                'price' => $product->price,
                'total' => $this->money($lineTotal)
            ];
            $affectedProductIds[] = (int) $id;
        }

        $amount = $this->money($total);

        DB::insert(
            "INSERT INTO orders
             (tenant_id, store_id, customer_id,
              order_number, status, channel, currency,
              subtotal, shipping_fee, discount, total,
              item_count, shipping_city, shipping_country,
              created_at, updated_at)
             VALUES (?, ?, ?, ?, 'pending', 'web', ?,
                     ?, 0, 0, ?, ?, ?, ?, NOW(), NOW())",
            [
                $account->tenant_id,
                $account->store_id,
                $customer->id,
                $number,
                $store->currency,
                $amount,
                $amount,
                count($lines),
                $data['shipping_city'] ?? $customer->city,
                $customer->country_code
            ]
        );

        $orderId = DB::getPdo()->lastInsertId();

        foreach ($lines as $line) {
            DB::insert(
                'INSERT INTO order_items
                 (tenant_id, order_id, product_id,
                  quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $account->tenant_id,
                    $orderId,
                    $line['id'],
                    $line['quantity'],
                    $line['price'],
                    $line['total']
                ]
            );
        }

        if ($affectedProductIds !== []) {
            DB::afterCommit(function () use ($affectedProductIds) {
                try {
                    $this->elasticsearch->indexProducts($affectedProductIds);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        return [
            'message' => 'Order created successfully',
            'order' => [
                'id' => (int) $orderId,
                'order_number' => $number,
                'status' => 'pending',
                'currency' => $store->currency,
                'total' => $amount
            ],
            'replayed' => false
        ];
    }

    private function money(int $cents): string
    {
        return sprintf(
            '%d.%02d', intdiv($cents, 100), $cents % 100
        );
    }
}
