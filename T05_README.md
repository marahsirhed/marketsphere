# T05 — Concurrency Control | MarketSphere

## Run locally
Prerequisites: MySQL 8.0, the original lab schema `shopdb` loaded with products 1–3, Python 3 and PyMySQL. Run the setup in `T05_Concurrency_Control.sql` as root, then follow its commented manual session instructions. The setup is isolated in `shopdb_t05_test`; the original tables are never changed by the supplied scripts.

From Ubuntu/WSL, using the Python environment with PyMySQL:

```bash
python T05_Concurrency_Benchmark.py
python T05_Hot_Row.py
```

Enter the local MySQL root password when prompted. The concurrency benchmark resets stock for test products only. It uses 8 workers and 50 transactions per worker, each updating three products, with mixed order before and fixed order after. Automatic retries are disabled for both benchmark modes so the comparison isolates lock ordering. A separate contention test verifies the procedure's retry handler.

## Observed results (22 December 2026)

The initial two-session deadlock and fixed-order demonstrations were performed against the local lab database with rollback; original stock was verified unchanged (433 and 435). All automated tests used the isolated test schema.

| Metric | Before | After |
|---|---:|---:|
| Attempts | 400 | 400 |
| Committed | 200 | 400 |
| Deadlocks (1213) | 200 | 0 |
| Lock timeouts (1205) | 0 | 0 |
| Success rate | 50% | 100% |
| Elapsed seconds | 2.799 | 6.881 |
| Final stock per test product | 800 | 600 |
| Stock verification | PASS | PASS |

The fixed ordering avoided deadlocks in this test and doubled successful commits. Elapsed time increased; it is not a speedup. The retry procedure succeeded after 1 retry under forced lock contention, with correct stock changes. Keeping transactions short reduces the time locks are held.

## Hot row
Full dataset: store 1 represented 11.99% of orders (719,310 of 6,000,000). Lab dataset: top product in store 1 was product 1, Vintage Silk Watering Can, with 39,837 units sold.

The isolated hot-row test used 8 workers × 100 updates. All 800 committed, the stock decreased from 10,000 to 9,200 as expected, and elapsed time was 2.792 seconds. The test restored the previous stock of 599 afterward.

## Monitoring runbook
- `sys.innodb_lock_waits`: identify waiting and blocking connection IDs. Observed waiting 61, blocking 60, wait age 34 s.
- `information_schema.innodb_trx`: inspect transaction states.
- `performance_schema.data_locks`: inspect granted and waiting row locks. Observed transaction 13382 granted and 13383 waiting on product 1.
- `SHOW ENGINE INNODB STATUS`: inspect latest detected deadlock and victim.
- `information_schema.PROCESSLIST`: additional diagnostic query for connections, not separately captured during this test.
- Release locks with rollback or commit as appropriate. Both demonstration transactions were rolled back.

Keep screenshots in the project's evidence directory. Do not upload passwords, generated CSV data, or full backup dumps to GitHub.
