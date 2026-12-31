<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class AdminController extends Controller
{
    public function health()
    {
        // No large COUNT(*) scans of orders/events on the Full dataset.
        $counts = ['stores' => null, 'products' => null, 'orders' => null, 'events' => null];
        $services = [];
        $alerts = [];

        foreach (['database', 'redis'] as $service) {
            $started = hrtime(true);
            try {
                if ($service === 'database') {
                    DB::selectOne('SELECT 1 AS ok');
                } else {
                    Redis::connection()->ping();
                }
                $services[$service] = [
                    'status' => 'ok',
                    'latency_ms' => round((hrtime(true) - $started) / 1000000, 3),
                ];
            } catch (\Throwable $exception) {
                $services[$service] = ['status' => 'unavailable', 'latency_ms' => null];
                $alerts[] = [
                    'severity' => 'warning', 'title' => ucfirst($service) . ' unavailable',
                    'message' => 'The service connection check failed.',
                ];
            }
        }

        if ($services['database']['status'] === 'ok') {
            try {
                $counts['stores'] = (int) DB::selectOne('SELECT COUNT(*) AS n FROM stores')->n;
                $rows = DB::select(
                    "SELECT TABLE_NAME AS table_name, TABLE_ROWS AS row_count
                     FROM information_schema.TABLES
                     WHERE TABLE_SCHEMA = DATABASE()
                     AND TABLE_NAME IN ('products', 'orders', 'events')"
                );
                foreach ($rows as $row) {
                    $counts[$row->table_name] = $row->row_count === null ? null : (int) $row->row_count;
                }
            } catch (\Throwable $exception) {
                $alerts[] = ['severity' => 'warning', 'title' => 'Counts incomplete',
                    'message' => 'One or more table statistics could not be read.'];
            }
        }

        return response()->json([
            'status' => empty($alerts) ? 'ok' : 'degraded',
            'checked_at' => now()->toIso8601String(),
            'counts' => $counts,
            'counts_are_estimates' => true,
            'counts_source' => 'Exact store count; MySQL information_schema estimates for other tables',
            'services' => $services,
            'metrics' => ['available' => false],
            'alerts' => $alerts,
        ]);
    }

    private function page(Request $request): int
    {
        $data = $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);
        return (int) ($data['page'] ?? 1);
    }

    private function paginated(array $rows, int $page, int $total)
    {
        return response()->json([
            'data' => $rows, 'page' => $page, 'per_page' => 20,
            'total' => $total, 'last_page' => max(1, (int) ceil($total / 20)),
        ]);
    }

    public function stores(Request $request)
    {
        $page = $this->page($request);
        $total = (int) DB::selectOne('SELECT COUNT(*) AS n FROM stores')->n;
        $rows = DB::select('SELECT id, name, slug, currency, tenant_id
                            FROM stores ORDER BY id LIMIT 20 OFFSET ?', [($page - 1) * 20]);
        return $this->paginated($rows, $page, $total);
    }

    public function users(Request $request)
    {
        $page = $this->page($request);
        $total = (int) DB::selectOne('SELECT COUNT(*) AS n FROM app_accounts')->n;
        $rows = DB::select('SELECT id, email, email AS name, role, store_id
                            FROM app_accounts ORDER BY id LIMIT 20 OFFSET ?', [($page - 1) * 20]);
        // Never return password hashes or customer records.
        return $this->paginated($rows, $page, $total);
    }
}
