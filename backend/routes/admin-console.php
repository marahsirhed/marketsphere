<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Database\QueryException;

Artisan::command('marketsphere:admin {email}', function () {
    $email = $this->argument('email');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $this->error('Invalid email');
        return 1;
    }
    $this->info('Database: ' . DB::connection()->getDatabaseName());
    if (!$this->confirm('Create a platform administrator in this database?')) {
        return 1;
    }
    $password = $this->secret('Admin password');
    $confirmation = $this->secret('Confirm password');
    if (!is_string($password) || strlen($password) < 12
        || strlen($password) > 64 || $password !== $confirmation) {
        $this->error('Use a matching password of 12 to 64 bytes.');
        return 1;
    }
    try {
        DB::insert('INSERT INTO app_admin_accounts (email, password_hash) VALUES (?, ?)',
            [$email, Hash::make($password)]);
    } catch (QueryException $exception) {
        if (($exception->errorInfo[1] ?? null) == 1062) {
            $this->error('Administrator already exists; no changes made.');
            return 1;
        }
        throw $exception;
    }
    $this->info('Administrator created.');
    return 0;
})->purpose('Create a platform administrator with an interactive password');
