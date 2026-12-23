# MarketSphere P01 — Local database deployment and measurement

## What to commit

- partition_01_apply.sql — migration candidate for the real local events table.
- partition_01_evidence.sql — same read-only-data benchmark/validation before and after migration (ANALYZE refreshes statistics).
- partition_01_benchmark_results.csv — historical lab results, not direct-deployment results.
- partition_01_README.md — historical experiment documentation.
- This deployment guide.
- Actual before and after logs after running locally (review for sensitive information before committing).

The earlier lab SQL is optional reproducibility material, not the migration.
Do not run it to deploy on a teammate's database. No lab database is required.

## Critical prerequisites

MySQL 8.0 / InnoDB and the T02 events indexes must already exist. The migration
checks the selected schema, existing primary key, column definitions, incoming
and outgoing foreign keys, other incompatible unique keys, and the three named
secondary indexes. Use an administrator with CREATE ROUTINE / ALTER / SELECT
privileges and sufficient metadata visibility. Run only against a local
database, with the app and other database writers stopped, after a verified
backup. Do not use mysql --force.

IMPORTANT: RANGE partitioning on occurred_at requires a composite primary key
(id, occurred_at), replacing PRIMARY KEY(id). The original AUTO_INCREMENT
behavior is retained, but id alone is no longer guaranteed unique by MySQL.
Check the API, ORM, identity lookups, and any application-level relationships
before approving the migration. If id-only uniqueness is required, do not
deploy this design. The preflight does not validate application behavior.

The fixed 27 partitions cover the observed dataset (September 2024 through
September 2026 plus history and MAXVALUE). They preserve all valid dates
but may be poorly balanced on a different date distribution. Inspect the
data distribution and adjust boundaries for other snapshots before deployment.

## Run on local WSL/MySQL

All commands are Bash commands, not mysql prompt commands. Change the schema
and paths if your local database has another name. Use a different working
directory for backup files; do not commit database dumps. Check available
physical Windows/WSL storage and MySQL datadir storage first.

```bash
cd /mnt/c/Users/Msys/Desktop/marketsphere
DB=shopdb_full
mkdir -p partitioning/evidence
mkdir -p "$HOME/marketsphere-backup"
set -o pipefail
df -h /mnt/c /var/lib/mysql "$HOME"
```

1. Stop all writes and back up events. A full database backup is preferable
   where application dependencies require it. Verify the compressed backup;
   a successful gzip integrity test is not a substitute for a restore test.
   Use a separate storage device if necessary.

```bash
sudo mysqldump --single-transaction --quick --no-tablespaces "$DB" events \
  | gzip > "$HOME/marketsphere-backup/events-before-p01.sql.gz"
gzip -t "$HOME/marketsphere-backup/events-before-p01.sql.gz"
```

Continue only if both commands succeed and the backup is recoverable.

2. Capture BEFORE measurements:

```bash
sudo mysql --database="$DB" --table \
  < partitioning/partition_01_evidence.sql \
  > partitioning/evidence/p01_before.txt 2>&1
```

Read the log, confirm no errors, and ensure the workload parameters match
populated dates/store/product/session on your dataset. If different, edit
the evidence query parameters now and rerun BEFORE with those same values.

3. Apply the migration only if the team accepts the composite key trade-off
   and the backup is verified. The opt-in must be in the same session.

```bash
{ printf 'SET @p01_accept_composite_pk = 1;\n'; \
  cat partitioning/partition_01_apply.sql; } \
  | sudo mysql --database="$DB" --table \
  > partitioning/evidence/p01_migration.txt 2>&1
```

Wait for completion; this is a large table rebuild, may block access, and can
consume substantial extra storage. If the command exits nonzero, inspect
the log before attempting anything else. Do not automatically retry or
restore over new writes. The script refuses any already-partitioned table.

4. Capture AFTER evidence (same parameters and configuration, no writes):

```bash
sudo mysql --database="$DB" --table \
  < partitioning/partition_01_evidence.sql \
  > partitioning/evidence/p01_after.txt 2>&1
```

Compare exact total rows, distinct IDs, min/max IDs, timestamp boundaries,
monthly counts, query results, selected index, accessed partitions, actual
rows and root iterator completion times. Compare data and index MiB. Table
metadata row estimates are not exact counts. These structural/aggregate checks
are not proof that every field is byte-for-byte identical. Report real
measurements rather than copying the historical CSV. Label single-run timings
as preliminary and note cache effects.

## Expected structural evidence

Before: one unpartitioned physical table (PARTITION_NAME NULL,
COUNT(PARTITION_NAME)=0) and PRIMARY KEY(id).
After: 27 listed RANGE COLUMNS partitions, PRIMARY KEY(id,occurred_at),
all three T02 event indexes, same row and monthly counts. A date-only query
for August 25, 2026 should access p2026_08; a session lookup without date
filter cannot prune by occurred_at. Query timings can vary; a speedup is not
guaranteed. The direct ALTER and the earlier insert-built lab may have
different index page utilization and performance.

## Recovery

DDL implicitly commits; ROLLBACK will not reverse successful ALTER TABLE.
Keep the backup outside Git. If reversal is needed, first stop writes,
preserve any post-migration changes, verify duplicate IDs are absent, and
coordinate a tested restoration or reverse migration. Do not blindly
overwrite a live table. Reversing the partition and key will also rebuild
the table.

## Git

Review and stage specific scripts/docs and actual evidence; do not stage
entire data directories or dump files. Stay on marah/partitioning.
