<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Redis;

class SessionController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'store_slug' => 'required_if:role,merchant|nullable|string|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|string|max:64',
            'role' => 'required|in:shopper,merchant,admin'
        ]);

        if ($data['role'] === 'admin') {
            $account = DB::selectOne(
                "SELECT id, email, password_hash, 'admin' AS role,
                        NULL AS store_id, NULL AS customer_id, NULL AS tenant_id
                 FROM app_admin_accounts WHERE email = ?",
                [$data['email']]
            );
        } elseif ($data['role'] === 'shopper' && empty($data['store_slug'])) {
            // Shopper accounts remain store-scoped; never pick an arbitrary tenant.
            $account = null;
            if (strlen($data['password']) <= 72) {
                $candidates = DB::select(
                    'SELECT a.id, a.email, a.password_hash, a.role, a.store_id,
                            a.customer_id, s.tenant_id, s.slug AS store_slug
                     FROM app_accounts a
                     JOIN stores s ON s.id = a.store_id
                     WHERE a.email = ? AND a.role = ?',
                    [$data['email'], 'shopper']
                );
                foreach ($candidates as $candidate) {
                    if (Hash::check($data['password'], $candidate->password_hash)) {
                        if ($account !== null) {
                            return response()->json([
                                'message' => 'These credentials match multiple shopper accounts. Contact support.'
                            ], 409);
                        }
                        $account = $candidate;
                    }
                }
            }
        } else {
            $account = DB::selectOne(
                'SELECT a.id, a.email, a.password_hash,
                        a.role, a.store_id, a.customer_id,
                        s.tenant_id, s.slug AS store_slug
                 FROM app_accounts a
                 JOIN stores s ON s.id = a.store_id
                 WHERE s.slug = ?
                 AND a.email = ?
                 AND a.role = ?',
                [
                    $data['store_slug'],
                    $data['email'],
                    $data['role']
                ]
            );
        }

        if (!$account ||
            strlen($data['password']) > 72 ||
            !Hash::check($data['password'], $account->password_hash)) {

            return response()->json([
                'message' => 'Invalid credentials'
            ], 401);
        }

        $token = bin2hex(random_bytes(32));

        $key = 'marketsphere:auth:' . hash('sha256', $token);

        Redis::setex($key, 3600, $account->role === 'admin'
            ? 'admin:' . $account->id : (string) $account->id);

        unset($account->password_hash);

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'user' => $account
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->bearerToken();

        if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        $key = 'marketsphere:auth:' . hash('sha256', $token);

        if (!Redis::del($key)) {
            return response()->json([
                'message' => 'Unauthenticated'
            ], 401);
        }

        return response()->json([
            'message' => 'Logout successful'
        ]);
    }
}
