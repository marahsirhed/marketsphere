<?php

namespace App\Http\Controllers;

use App\Services\ShopperCart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShopperCartController extends Controller
{
    public function __construct(private ShopperCart $cart)
    {
    }

    public function index(Request $request)
    {
        $account = $request->attributes->get('account');

        return $this->cart->withLock(
            $account,
            fn () => $this->snapshot($account)
        );
    }

    public function clear(Request $request)
    {
        $account = $request->attributes->get('account');
        return $this->cart->withLock($account, function () use ($account) {
            $this->cart->clear($account);
            return $this->snapshot($account);
        });
    }

    public function add(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer|min:1',
            'quantity' => 'required|integer|min:1|max:1000'
        ]);

        return $this->change(
            $request,
            (string) $data['product_id'],
            (int) $data['quantity'],
            true
        );
    }

    public function update(Request $request, string $id)
    {
        $data = $request->validate([
            'quantity' => 'required|integer|min:1|max:1000'
        ]);

        return $this->change(
            $request, $id, (int) $data['quantity'], false
        );
    }

    private function change(
        Request $request, string $id,
        int $quantity, bool $add
    ) {
        $account = $request->attributes->get('account');

        return $this->cart->withLock(
            $account,
            function () use ($account, $id, $quantity, $add) {

                $items = $this->cart->items($account);

                if (!$add && !isset($items[$id])) {
                    abort(404, 'Cart item not found');
                }

                if (!isset($items[$id]) && count($items) >= 100) {
                    abort(422, 'Cart item limit reached');
                }

                $product = DB::selectOne(
                    'SELECT id, stock_qty FROM products
                     WHERE id = ?
                       AND store_id = ?
                       AND tenant_id = ?
                       AND is_active = 1',
                    [$id, $account->store_id, $account->tenant_id]
                );

                if (!$product) {
                    abort(404, 'Product not found');
                }

                $newQty = $add
                    ? (int) ($items[$id] ?? 0) + $quantity
                    : $quantity;

                if ($newQty > 1000) {
                    abort(422, 'Quantity limit exceeded');
                }

                if ($newQty > $product->stock_qty) {
                    abort(409, 'Insufficient stock');
                }

                $this->cart->setQuantity($account, $id, $newQty);

                return $this->snapshot($account);
            }
        );
    }

    public function remove(Request $request, string $id)
    {
        $account = $request->attributes->get('account');

        return $this->cart->withLock(
            $account,
            function () use ($account, $id) {
                $items = $this->cart->items($account);

                if (!isset($items[$id])) {
                    abort(404, 'Cart item not found');
                }

                $this->cart->remove($account, $id);

                return $this->snapshot($account);
            }
        );
    }

    private function snapshot(object $account)
    {
        $items = $this->cart->items($account);
        $result = [];
        $total = 0;
        $products = [];

        $store = DB::selectOne(
            'SELECT currency FROM stores
             WHERE id = ? AND tenant_id = ?',
            [$account->store_id, $account->tenant_id]
        );

        if ($items) {
            $ids = array_keys($items);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));

            $rows = DB::select(
                "SELECT id, title, price, stock_qty, is_active
                 FROM products
                 WHERE store_id = ? AND tenant_id = ?
                   AND id IN ($placeholders)",
                array_merge(
                    [$account->store_id, $account->tenant_id],
                    $ids
                )
            );

            foreach ($rows as $row) {
                $products[$row->id] = $row;
            }
        }

        foreach ($items as $id => $quantity) {
            $quantity = (int) $quantity;
            $p = $products[$id] ?? null;
            $active = $p && (int) $p->is_active === 1;
            $lineTotal = null;

            if ($active) {
                $cents = (int) str_replace('.', '', $p->price);
                $lineTotal = $cents * $quantity;
                $total += $lineTotal;
            }

            $result[] = [
                'product_id' => (int) $id,
                'title' => $p->title ?? null,
                'quantity' => $quantity,
                'unit_price' => $active ? $p->price : null,
                'stock_qty' => $p->stock_qty ?? 0,
                'available' => $active && $quantity <= $p->stock_qty,
                'line_total' => $lineTotal === null
                    ? null : $this->money($lineTotal)
            ];
        }

        return response()->json([
            'store_id' => $account->store_id,
            'currency' => $store->currency,
            'items' => $result,
            'subtotal' => $this->money($total)
        ]);
    }

    private function money(int $cents): string
    {
        return sprintf(
            '%d.%02d', intdiv($cents, 100), $cents % 100
        );
    }
}
