# Checkpoint 3.1 — Global Discovery

This evidence set covers the global product and store search implementation
and the separate store index. It intentionally distinguishes automated,
mocked verification from live service evidence. No live result should be
claimed unless it appears in `live-verification-status.md`.

## Reproduce automated checks

From the repository root in PowerShell:

```powershell
$env:Path = "C:\php83;" + $env:Path
Set-Location backend
$env:APP_KEY = 'base64:' + [Convert]::ToBase64String(
  [Text.Encoding]::UTF8.GetBytes('01234567890123456789012345678901')
)
php -d extension_dir=C:\php83\ext `
  -d extension=php_pdo_sqlite.dll `
  vendor\bin\phpunit
```

The direct PHPUnit command is used here because Laravel's test wrapper starts
a child PHP process that does not inherit command-line `-d` extension options.
The process-local APP_KEY is only to satisfy the default encryption middleware
test; it does not change `backend/.env`. If `pdo_sqlite` is enabled in the
active PHP configuration, `php artisan test` can be used instead.

Frontend checks:

```powershell
Set-Location frontend
npm test -- --run
npm run build
```

The tests mock Elasticsearch and use isolated fixture tables; they do not
prove that a live index exists or that current production data has been
indexed.

## Live verification

Once the local MySQL, Laravel and Elasticsearch services are responsive:

```powershell
Set-Location backend
php artisan marketsphere:store-index --batch-size=100
php artisan marketsphere:store-index --batch-size=100
php artisan marketsphere:search-index --batch-size=500
```

Use the project-local credentials from the environment, not command-line
arguments. Verify the store index mapping and count with authenticated
Elasticsearch requests, and test actual endpoints with store/product names
present in the MySQL data:

```text
GET /api/search/stores?q=<actual-store-name>
GET /api/search/products?q=<actual-title-or-sku>
GET /api/stores/<actual-slug>/products?q=<term>
```

Confirm response product/store fields against MySQL, ensure inactive products
do not appear, and test searches while `ELASTICSEARCH_SEARCH_ENABLED=false`
and while Elasticsearch is unavailable to exercise the MySQL fallback. Never
include credentials in saved requests or outputs.

`automated-tests.txt` records the successful mocked test commands. The
live-verification status and any service blockers are in
`live-verification-status.md`.
