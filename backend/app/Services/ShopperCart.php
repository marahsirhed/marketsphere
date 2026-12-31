<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Cache\LockTimeoutException;

class ShopperCart
{
    public function key(object $account): string
    {
        return 'marketsphere:cart:'
            . DB::connection()->getDatabaseName() . ':'
            . $account->tenant_id . ':'
            . $account->store_id . ':'
            . $account->id;
    }

    public function withLock(object $account, callable $callback)
    {
        try {
            return Cache::store('redis')
                ->lock($this->key($account) . ':lock', 120)
                ->block(5, $callback);
        } catch (LockTimeoutException $e) {
            abort(409, 'Cart is busy. Please retry.');
        }
    }

    public function items(object $account): array
    {
        return Redis::hgetall($this->key($account));
    }

    public function setQuantity(
        object $account, string $id, int $quantity
    ): void {
        Redis::hset($this->key($account), $id, $quantity);
        Redis::expire($this->key($account), 604800);
    }

    public function remove(object $account, string $id): void
    {
        Redis::hdel($this->key($account), $id);
    }

    public function clear(object $account): void
    {
        Redis::del($this->key($account));
    }
}
