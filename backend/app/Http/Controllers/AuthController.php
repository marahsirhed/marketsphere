<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\QueryException;
use App\Services\ElasticsearchService;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $role = $request->validate(['role' => 'sometimes|in:shopper,merchant'])['role'] ?? 'shopper';
        if ($role === 'merchant') {
            return $this->registerMerchant($request);
        }

        $data = $request->validate([
            'store_slug' => 'required|string|max:120',
            'first_name' => 'required|string|max:60',
            'last_name' => 'required|string|max:60',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8|max:64',
            'country_code' => 'required|regex:/^[A-Z]{2}$/'
        ]);

        if (strlen($data['password']) > 72) {
            return response()->json([
                'message' => 'Password is too long'
            ], 422);
        }

        $store = DB::selectOne(
            'SELECT id, tenant_id FROM stores WHERE slug = ?',
            [$data['store_slug']]
        );

        if (!$store) {
            return response()->json([
                'message' => 'Store not found'
            ], 404);
        }

        $existing = DB::selectOne(
            'SELECT id FROM customers
             WHERE store_id = ? AND email = ?',
            [$store->id, $data['email']]
        );

        if ($existing) {
            return response()->json([
                'message' => 'Email already registered in this store'
            ], 409);
        }

        $passwordHash = Hash::make($data['password']);

        try {
            $customerId = DB::transaction(function () use (
                $data, $store, $passwordHash
            ) {
                DB::insert(
                    'INSERT INTO customers
                    (tenant_id, store_id, email, first_name,
                     last_name, country_code, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW())',
                    [
                        $store->tenant_id,
                        $store->id,
                        $data['email'],
                        $data['first_name'],
                        $data['last_name'],
                        $data['country_code']
                    ]
                );

                $customerId = DB::getPdo()->lastInsertId();

                DB::insert(
                    'INSERT INTO app_accounts
                    (store_id, customer_id, email, password_hash, role)
                    VALUES (?, ?, ?, ?, ?)',
                    [
                        $store->id,
                        $customerId,
                        $data['email'],
                        $passwordHash,
                        'shopper'
                    ]
                );

                return $customerId;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 1062) {
                return response()->json([
                    'message' => 'Email already registered'
                ], 409);
            }

            throw $e;
        }

        return response()->json([
            'message' => 'Registration successful',
            'customer_id' => $customerId,
            'store_id' => $store->id,
            'role' => 'shopper'
        ], 201);
    }
    private function registerMerchant(Request $request)
    {
        $data = $request->validate([
            'store_name' => 'required|string|max:120',
            'store_slug' => 'required|string|max:120|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'country_code' => 'required|regex:/^[A-Z]{2}$/',
            'currency' => 'required|regex:/^[A-Z]{3}$/',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8|max:64',
        ]);

        if (strlen($data['password']) > 72) {
            return response()->json(['message' => 'Password is too long'], 422);
        }

        if (DB::selectOne('SELECT id FROM stores WHERE slug = ?', [$data['store_slug']])) {
            return response()->json(['message' => 'Choose a new, unused store slug'], 409);
        }

        $passwordHash = Hash::make($data['password']);

        try {
            $storeId = DB::transaction(function () use ($data, $passwordHash) {
                DB::insert(
                    'INSERT INTO tenants (name, country_code, created_at) VALUES (?, ?, NOW())',
                    [$data['store_name'], $data['country_code']]
                );
                $tenantId = DB::getPdo()->lastInsertId();

                DB::insert(
                    'INSERT INTO stores (tenant_id, name, slug, currency, created_at)
                     VALUES (?, ?, ?, ?, NOW())',
                    [$tenantId, $data['store_name'], $data['store_slug'], $data['currency']]
                );
                $storeId = DB::getPdo()->lastInsertId();

                DB::insert(
                    'INSERT INTO app_accounts (store_id, customer_id, email, password_hash, role)
                     VALUES (?, NULL, ?, ?, ?)',
                    [$storeId, $data['email'], $passwordHash, 'merchant']
                );

                return (int) $storeId;
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) == 1062) {
                return response()->json(['message' => 'Choose a new, unused store slug'], 409);
            }
            throw $e;
        }

        // Synchronize only the newly created store, after the SQL transaction commits.
        $searchSync = 'disabled';
        if (config('elasticsearch.sync_enabled', true)) {
            try {
                $searchSync = app(ElasticsearchService::class)->indexStore($storeId)
                    ? 'indexed' : 'pending';
            } catch (\Throwable $e) {
                // The service logs synchronization failures. Do not undo a committed registration.
                $searchSync = 'pending';
            }
        }

        return response()->json([
            'message' => 'Registration successful',
            'store_id' => $storeId,
            'role' => 'merchant',
            'search_sync' => $searchSync,
        ], 201);
    }
}
