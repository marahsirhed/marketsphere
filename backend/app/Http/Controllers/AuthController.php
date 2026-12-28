<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\QueryException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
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
}
