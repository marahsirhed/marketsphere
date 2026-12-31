# Live verification status

Status: blocked for MySQL-backed live indexing and API checks.

- A read-only Laravel query for `SELECT COUNT(*) AS total FROM stores` failed
  with `SQLSTATE[HY000] [2006] MySQL server has gone away` against the configured
  local MySQL connection (`shopdb_full`, localhost port 3307).
- A read-only check through the configured Elasticsearch service reported the
  existing product index is present.
- The same check reported the `marketsphere-full-stores` store index is missing.
- No store index was created, and no store/product document writes were
  attempted during live verification because the authoritative MySQL source
  could not be read.
- Live global API requests, record-level parity, fuzzy-result behavior, and
  Docker resource sampling were therefore not claimed.
- No credentials were printed or saved. The local `backend/.env` remains
  ignored by Git.

After MySQL/Laravel connectivity is restored, run from PowerShell:

```powershell
$env:Path = "C:\php83;" + $env:Path
Set-Location backend
php artisan config:clear
php artisan marketsphere:store-index --batch-size=100
php artisan marketsphere:store-index --batch-size=100
php artisan marketsphere:search-index --batch-size=500
```

Then verify actual store/product search responses against current MySQL rows
with `ELASTICSEARCH_SEARCH_ENABLED=true`, and verify MySQL fallback with the
flag disabled or Elasticsearch unavailable. Repeated store indexing is an
upsert pass and does not delete old documents; it is not synchronization.
