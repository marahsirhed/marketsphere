<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

class MerchantDashboardController extends Controller
{
    public function index(Request $request)
    {
        $account = $request->attributes->get('account');

        $data = $request->validate([
            'from' => 'required_with:to|date_format:Y-m-d',
            'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from'
        ]);

        $store = DB::selectOne(
            'SELECT currency FROM stores
             WHERE id = ? AND tenant_id = ?',
            [$account->store_id, $account->tenant_id]
        );

        if (isset($data['from'], $data['to'])) {
            $from = CarbonImmutable::parse($data['from'])->startOfDay();
            $to = CarbonImmutable::parse($data['to'])->startOfDay();
        } else {
            $latest = DB::selectOne(
                'SELECT created_at AS latest
                 FROM orders
                 WHERE store_id = ? AND tenant_id = ?
                 ORDER BY created_at DESC
                 LIMIT 1',
                [$account->store_id, $account->tenant_id]
            );

            $to = CarbonImmutable::parse(
                $latest->latest ?? now()->toDateString()
            )->startOfDay();

            $from = $to->subDays(29);
        }

        if ($from->diffInDays($to) > 365) {
            return response()->json([
                'message' => 'Date range must not exceed 366 days'
            ], 422);
        }

        $end = $to->addDay();

        $params = [
            $account->store_id,
            $account->tenant_id,
            $store->currency,
            $from->toDateTimeString(),
            $end->toDateTimeString()
        ];

        $sold = "('paid','fulfilled','shipped','delivered')";

        $summary = DB::selectOne(
            "SELECT COUNT(*) AS total_orders,
                    COUNT(CASE WHEN status IN $sold
                               THEN 1 END) AS sales_orders,
                    COALESCE(SUM(CASE WHEN status IN $sold
                                      THEN total ELSE 0 END), 0)
                                      AS sales_total,
                    COALESCE(AVG(CASE WHEN status IN $sold
                                      THEN total END), 0)
                                      AS average_order_value
             FROM orders
             WHERE store_id = ? AND tenant_id = ?
             AND currency = ?
             AND created_at >= ? AND created_at < ?",
            $params
        );

        $daily = DB::select(
            "SELECT DATE(created_at) AS date,
                    COUNT(*) AS orders,
                    COUNT(CASE WHEN status IN $sold
                               THEN 1 END) AS sales_orders,
                    SUM(CASE WHEN status IN $sold
                             THEN total ELSE 0 END) AS sales_total
             FROM orders
             WHERE store_id = ? AND tenant_id = ?
             AND currency = ?
             AND created_at >= ? AND created_at < ?
             GROUP BY DATE(created_at)
             ORDER BY date",
            $params
        );

        $topProducts = DB::select(
            "SELECT p.id, p.title,
                    SUM(oi.quantity) AS units_sold,
                    SUM(oi.line_total) AS product_sales
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
                 AND oi.tenant_id = o.tenant_id
             JOIN products p ON p.id = oi.product_id
                 AND p.store_id = o.store_id
                 AND p.tenant_id = o.tenant_id
             WHERE o.store_id = ? AND o.tenant_id = ?
             AND o.currency = ?
             AND o.created_at >= ? AND o.created_at < ?
             AND o.status IN $sold
             GROUP BY p.id, p.title
             ORDER BY product_sales DESC, p.id
             LIMIT 10",
            $params
        );

        return response()->json([
            'store_id' => $account->store_id,
            'currency' => $store->currency,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'summary' => $summary,
            'daily_sales' => $daily,
            'top_products' => $topProducts
        ]);
    }
}
