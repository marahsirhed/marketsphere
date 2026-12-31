# Checkpoint 4 Evidence

This directory documents the implemented MySQL/Elasticsearch synchronization and actual verification results.

Live write tests were not executed. The repository, existing MySQL records, and existing Elasticsearch indexes were not modified for testing.

## Reproduce

Run PowerShell:

```powershell
Set-Location C:\Users\Msys\Desktop\marketsphere
.\evidence\elasticsearch\04_synchronization\reproduce.ps1
```

The script records:
- PHP syntax checks
- isolated full backend suite
- frontend tests/build
- prior-candidate parity against read-only production data
- Redis lock verification and scheduler registration
- production reconciliation dry-run
- isolated live reconciliation against temporary Elasticsearch indexes and SQLite fixtures

The production dry-run and prior-candidate parity check are read-only. The isolated live verification creates uniquely named temporary Elasticsearch indexes, uses an in-memory SQLite fixture, and removes only those indexes. The .env file and shopdb_full are not modified.

The live integration script tests the same after-commit stock indexing behavior used after checkout, but does not execute the full checkout controller: its row-locking SQL is MySQL-specific. There are no store mutation endpoints in the existing application.
