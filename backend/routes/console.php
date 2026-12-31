<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Artisan::command(
    'marketsphere:merchant {store} {email}',
    function () {
        $store = \Illuminate\Support\Facades\DB::selectOne(
            'SELECT id FROM stores WHERE slug = ?',
            [$this->argument('store')]
        );

        if (!$store) {
            $this->error('Store not found');
            return 1;
        }

        $email = $this->argument('email');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190) {
            $this->error('Invalid email');
            return 1;
        }

        $password = $this->secret('Merchant password');
        $confirm = $this->secret('Confirm password');

        if (strlen($password ?? '') < 8 ||
            strlen($password ?? '') > 64 ||
            $password !== $confirm) {

            $this->error('Invalid password or confirmation');
            return 1;
        }

        $existing = \Illuminate\Support\Facades\DB::selectOne(
            'SELECT id FROM app_accounts
             WHERE store_id = ? AND email = ? AND role = ?',
            [$store->id, $email, 'merchant']
        );

        if ($existing) {
            $this->error('Merchant already exists');
            return 1;
        }

        \Illuminate\Support\Facades\DB::insert(
            'INSERT INTO app_accounts
             (store_id, email, password_hash, role)
             VALUES (?, ?, ?, ?)',
            [
                $store->id,
                $email,
                \Illuminate\Support\Facades\Hash::make($password),
                'merchant'
            ]
        );

        $this->info('Merchant account created successfully');
        $this->info('Store ID: ' . $store->id);

        return 0;
    }
);

require __DIR__.'/admin-console.php';
