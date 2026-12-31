<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class AccountAuth
{
    public function handle(Request $request, Closure $next, $role = null)
    {
        $token = $request->bearerToken();

        if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $key = 'marketsphere:auth:' . hash('sha256', $token);

        $accountId = Redis::get($key);

        if (!$accountId) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        if (str_starts_with((string) $accountId, 'admin:')) {
            $adminId = substr((string) $accountId, 6);
            if (!ctype_digit($adminId)) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            $account = DB::selectOne(
                "SELECT id, email, 'admin' AS role,
                        NULL AS store_id, NULL AS customer_id, NULL AS tenant_id
                 FROM app_admin_accounts WHERE id = ?",
                [$adminId]
            );
        } else {
            $account = DB::selectOne(
                'SELECT a.id, a.email, a.role, a.store_id,
                        a.customer_id, s.tenant_id, s.slug AS store_slug
                 FROM app_accounts a
                 JOIN stores s ON s.id = a.store_id
                 LEFT JOIN customers c
                   ON c.id = a.customer_id
                  AND c.store_id = a.store_id
                  AND c.tenant_id = s.tenant_id
                 WHERE a.id = ?
                 AND (a.role = "merchant" OR c.id IS NOT NULL)',
                [$accountId]
            );
        }

        if (!$account) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        if ($role && $account->role !== $role) {
            return response()->json([
                'message' => 'Forbidden'
            ], 403);
        }

        $request->attributes->set('account', $account);

        return $next($request);
    }
}
