<?php

$backend = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'backend';
require $backend.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';

$app = require $backend.DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$storeName = Illuminate\Support\Facades\Cache::getDefaultDriver();
$lockKey = 'marketsphere-search-reconcile-verification:'.bin2hex(random_bytes(8));
$first = Illuminate\Support\Facades\Cache::lock($lockKey, 30);
$second = Illuminate\Support\Facades\Cache::lock($lockKey, 30);
$acquired = $first->get();
$overlapRejected = ! $second->get();
$released = $first->release();
$reacquired = $second->get();
$second->release();

printf("cache_store=%s\n", $storeName);
printf("lock_acquired=%s\n", $acquired ? 'yes' : 'no');
printf("simultaneous_lock_rejected=%s\n", $overlapRejected ? 'yes' : 'no');
printf("first_lock_released=%s\n", $released ? 'yes' : 'no');
printf("lock_reacquired_after_release=%s\n", $reacquired ? 'yes' : 'no');

exit($acquired && $overlapRejected && $released && $reacquired ? 0 : 1);
