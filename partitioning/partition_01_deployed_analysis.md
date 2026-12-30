# MarketSphere — P01 actual database deployment evidence

## Environment and scope

The migration was applied directly to shopdb_full.events, not the laboratory copy.
Evidence: p01_before.txt (2026-12-23 22:21:11) and p01_after.txt (2026-12-23 22:52:03).
Both logs report MySQL 8.0.46, the same host, 1 GiB InnoDB buffer pool, and binary logging enabled.
The timestamps mark capture starts, not the duration of the migration. No SQL errors were detected.

## Structural and correctness results

| Check | Before | After |
|---|---|---|
| Exact rows | 44,000,011 | 44,000,011 |
| Distinct IDs | 44,000,011 | 44,000,011 |
| Min / max ID | 1 / 44,000,011 | 1 / 44,000,011 |
| Earliest event | 2024-08-31 23:36:17.755 | Same |
| Latest event | 2026-12-19 10:19:51.000 | Same |
| Primary key | id | id, occurred_at |
| Secondary indexes | 3 | Same 3 |
| Partition count | 0 | 27 |
| Partition method | None | RANGE COLUMNS(occurred_at) |
| Monthly exact counts | Baseline | All match |
| Seven benchmark SELECT results | Baseline | All match |

The monthly distribution and the actual outputs (including the corrected inclusive B07 result)
were compared using both logs. Grouped results were compared irrespective of row order.
These checks demonstrate structural consistency and query-result equivalence, not a complete
byte-for-byte comparison of every field. The composite primary key does not enforce
id-only uniqueness for subsequent explicit inserts.

## Actual deployment performance

Times are root-iterator completion times in milliseconds from EXPLAIN ANALYZE (one run
per condition). Improvement = (before - after) / before * 100; negative values indicate regression.

| Benchmark | Before ms | After ms | Improvement | Partitions accessed |
|---|---:|---:|---:|---:|
| B01 | 194 | 797 | -310.82% | 2 |
| B02 | 5.92 | 5.71 | +3.55% | 1 |
| B03 | 1112 | 3628 | -226.26% | 6 |
| B04 | 8173 | 484 | +94.08% | 1 |
| B05 | 0.164 | 0.253 | -54.27% | 27 |
| B06 | 121 | 178 | -47.11% | 27 |
| B07 | 0.0265 | 0.094 | -254.72% | 2 |

### Execution plan interpretation

- B01: access type changed from range to index. After pruning 25 partitions,
  the covering index scan still read ~3.28 million entries instead of 285,381.
- B02: both plans use range access; 8,583 matching entries. The 0.21 ms change
  is small relative to potential timing variation.
- B03: access type changed from range to index. Scan volume increased from
  ~1.61 million to ~13.4 million entries despite pruning 21 partitions.
- B04: both plans use covering index scans. Pruning to p2026_08 reduced scan
  volume from ~44 million to ~2.35 million entries. The 71,052 matching events
  aggregate into the same seven counts. Observed speedup: 16.89x.
- B05: no date predicate; all 27 partitions eligible. Same five rows.
- B06: no date predicate; all partitions eligible. Both plans process 84,937
  matches and return 76,045 distinct sessions.
- B07: accesses p_history and p2024_09. The historical exclusive upper bound
  returns four events; optional inclusive variant returns the same five on both
  versions. Absolute latency difference is only 0.0675 ms.

The B01/B03 scan changes are directly evidenced by optimizer plans. Cache state
and execution environment may also influence latency. The logs do not establish
why the optimizer chose each access type or establish repeatable speedups.

## Storage

| Metric | Before MiB | After MiB | Change |
|---|---:|---:|---:|
| Data | 4254.00 | 4266.95 | +0.30% |
| Secondary indexes | 6406.98 | 10562.97 | +64.87% |
| Total | 10660.98 | 14829.92 | +39.10% |

Total storage grew by 4168.94 MiB (~4.07 GiB). Table metadata estimated row
counts differ but exact counts match. Storage is from information_schema.

## Conclusion

P01 is successfully deployed locally. Two of seven observed timings improved,
five regressed. Monthly RANGE partitioning strongly helped the date-only global
analytics query but is not a universal optimization, particularly for workloads
already supported by efficient store/date or session indexes. Preserve the negative
findings. The primary-key change, index rebuild history and cache state are
confounding factors; single-run timings are preliminary.

The earlier experimental CSV and README remain historical lab evidence and must
not be presented as actual deployment timings. Use partition_01_deployed_results.csv
for the actual result table. Before applying this migration to teammates' databases,
review the composite-key application compatibility, workload parameters and available
disk space. Do not stack competing partition methods on the same table; HASH versus
RANGE should be assessed as alternative designs from a comparable baseline.
