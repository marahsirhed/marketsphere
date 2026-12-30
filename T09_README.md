# T09 - Database operations: health dashboard and alerts

## Overview

The MarketSphere health dashboard reads live MySQL metrics. It is independent of the marketplace front end and uses real database telemetry, not hardcoded sample values. The final submission requirement is a health dashboard and alerts.

## Run

Install PyMySQL in the project virtual environment if necessary, then run:

```bash
cd ~/db102-capstone-kit
.venv/bin/python /path/to/T09_Health_Dashboard.py
```

Enter the local MySQL administrator password when prompted. No passwords are stored in the script. The collector reads data every five seconds for 12 samples (approximately one minute). The HTML file is refreshed by the script during collection; refresh the browser to see the new data. The collector stops after 12 samples. For continuous monitoring, it would need to run as a persistent service with an appropriate monitoring account.

Generated files (in the same directory as the script):

- `T09_Health_Dashboard.html` - operational dashboard with time-series charts.
- `T09_Health_History.csv` - collected samples.
- `T09_Alerts.txt` - timestamped alert evidence.

## Metrics

| Metric | Data source |
|---|---|
| Statements/s and errors/s | MySQL Performance Schema statement counters, interval deltas |
| Transactions/s | Performance Schema transaction counters, interval deltas |
| Statement p95 | Performance Schema histogram bucket counts, interval deltas |
| Running threads / connections | MySQL global status |
| Lock waits | InnoDB current row-lock waits |
| Longest open transaction | information_schema.innodb_trx |
| Top query by total time in the latest interval | Statement digest timer differences for shopdb_full |
| Disk utilization | WSL filesystem and Windows C: filesystem |
| Replication lag | SHOW REPLICA STATUS, N/A if unavailable |

Metrics are server-wide except the top-query panel, which is filtered to shopdb_full. The percentile is an estimate using the histogram bucket boundaries.

## Alert rules

| Condition | Suggested action |
|---|---|
| p95 > 50 ms for 5 minutes | Investigate expensive queries and execution plans |
| Open transaction > 60 s | Identify the transaction owner and check its locks |
| Disk usage > 85% | Check disk usage and backup retention |
| Replication lag > 30 s for 5 minutes | Check the replication connection and replica status |

The collector displays and logs alert messages. A deliberate low-threshold test (at least one connection over two consecutive samples) was used to verify the alert output path without creating a fault. The actual sustained five-minute latency and replication rules were not triggered in the one-minute demo; no external notification service is configured.

## Demonstration results - December 23, 2026

Two live runs were performed: a quiet server baseline and a controlled read-only order lookup test. During the second run, repeated primary-key lookups were issued against shopdb_full using an existing order.

```sql
SELECT id, order_number, status, total
FROM orders
WHERE id = 2;
```

The latest captured intervals showed:

| Metric | Quiet baseline (18:47:12) | Read-only activity (18:52:19) |
|---|---:|---:|
| Statements/s | 1.593 | 2.178 |
| Transactions/s | 0.000 | 0.198 |
| p95 statement latency | 2.089 ms | 1.514 ms |
| Errors/s | 0 | 0 |
| Threads running | 2 | 2 |
| Connections | 1/300 | 1/300 |
| Lock waits | 0 | 0 |
| Longest transaction | 0 s | 0 s |
| WSL disk used | 4.83% | 4.83% |
| Windows C: disk used | 84.3% | 84.3% |
| Replication lag | N/A | N/A |
| Top query | No matching activity | SELECT order by id |
| Test alert | PASS | PASS |

These are final-interval measurements, not averages over the complete run. The top-query digest appeared during the active test. The local instance had no reported replica lag value; N/A is not a measured zero. Windows C: usage was close to the 85% threshold, so disk growth needs attention.

No application data was modified. The dashboard and alert output were demonstrated successfully, while long-duration monitoring and real incident notification remain outside the scope of the demonstrated test.
