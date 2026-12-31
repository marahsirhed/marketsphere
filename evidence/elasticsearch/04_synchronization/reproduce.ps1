$ErrorActionPreference = "Stop"
$env:Path = "C:\php83;" + $env:Path

Set-Location "C:\Users\Msys\Desktop\marketsphere\backend"
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = ":memory:"
$env:DB_URL = ""
$env:CACHE_STORE = "array"
$env:APP_KEY = "base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA="
$env:ELASTICSEARCH_SYNC_ENABLED = "true"
php -l app\Services\ElasticsearchService.php
php -l app\Http\Controllers\MerchantProductController.php
php -l app\Http\Controllers\ShopperCheckoutController.php
php -l app\Console\Commands\SearchReconcile.php
php artisan test

Set-Location "C:\Users\Msys\Desktop\marketsphere\frontend"
npm test -- --run
npm run build

Set-Location "C:\Users\Msys\Desktop\marketsphere\backend"
Remove-Item Env:DB_CONNECTION, Env:DB_DATABASE, Env:DB_URL, Env:CACHE_STORE, Env:APP_KEY, Env:ELASTICSEARCH_SYNC_ENABLED -ErrorAction SilentlyContinue
php ..\evidence\elasticsearch\04_synchronization\verify_previous_candidates.php
php ..\evidence\elasticsearch\04_synchronization\verify_reconcile_lock.php
php artisan schedule:list
php artisan marketsphere:search-reconcile --batch-size=500 --dry-run
php ..\evidence\elasticsearch\04_synchronization\verify_isolated_live_sync.php
