# T07 - Backup and recovery

## Goal
MarketSphere uses a daily logical backup and MySQL binary logs for point-in-time recovery (PITR). The recovery drill uses copies of real project rows to avoid damaging the application database.

## Backup schedule

- Database: `shopdb_full`, MySQL 8.0.46, InnoDB.
- Full logical backup: daily at 02:00 local time.
- Binary log: enabled, ROW format, configured expiry 2,592,000 seconds (30 days).
- Store dumps in `~/db102-capstone-kit/t07_backups/` with restricted permissions.
- Proposed retention: keep the latest seven daily dumps, verify before removing older ones, and retain the required binary logs. Off-site encrypted copies of dumps and logs are recommended for protection against host loss; they are not deployed in this local test.
- The laptop must be running with WSL, MySQL and cron active for scheduled jobs to run.

### Setup and execution

Create a dedicated backup account (administrator runs these once; do not publish the generated password):

```sql
CREATE USER 't07_backup'@'localhost' IDENTIFIED BY RANDOM PASSWORD;
GRANT SELECT, SHOW VIEW, TRIGGER, EVENT ON shopdb_full.* TO 't07_backup'@'localhost';
GRANT RELOAD, REPLICATION CLIENT ON *.* TO 't07_backup'@'localhost';
```

```bash
mysql_config_editor set --login-path=t07_backup --host=localhost --user=t07_backup --password
chmod +x T07_Backup.sh
./T07_Backup.sh --check  # small schema-only test
./T07_Backup.sh          # complete data backup
```

Installed cron entry on the test laptop:

```cron
0 2 * * * /home/pal_web/db102-capstone-kit/T07_Backup.sh >> /home/pal_web/db102-capstone-kit/t07_backups/backup.log 2>&1
```

The script uses a consistent snapshot, records starting binary-log coordinates, compresses the dump, checks gzip integrity, and publishes the final filename only on success. It also prints a SHA-256 checksum and duration, and uses a lock to avoid overlapping scheduled backups. The schedule was installed and confirmed with `crontab -l` on December 23, 2026. Manual schema-only execution of the scheduled script passed (2.2 KiB, 1 second, 18:39 local time). This tests the script and credentials; it is not evidence that the 02:00 job has already run.

### Full backup evidence

| Measurement | Observed result |
|---|---|
| Database | shopdb_full |
| Filename | shopdb_full_20261223_151933.sql.gz |
| Compressed size | 2.2 GB |
| Backup and integrity-check time | 391 seconds (6 min 31 sec) |
| gzip integrity | PASS |
| SHA-256 | 81e99da5444031b888011bf452452a6e4ff7f3b310b0905d861b13af8bc7967a |

This full backup was taken manually using the same logical backup method before the cron script was installed. A full restore was attempted in a separate schema, but the laptop powered off during the import. After restart only customers and events were present in that restore schema, so the full restore was incomplete. No successful full-scale restore or full-scale RTO is claimed.

## Point-in-time recovery drill

Run `python3 T07_PITR_Drill.py` and enter the local MySQL administrator password when prompted. The program creates uniquely named source and restore test schemas and copies 1,000 products and 1,000 orders from the real full database. The original application data is not modified.

1. Take a consistent backup and record the binlog position.
2. Commit a valid stock update.
3. Simulate a mistake by setting the price of ten products to zero.
4. Commit another valid operation (an order status update).
5. Restore the snapshot into a separate test schema.
6. Replay binary logs up to the mistake to recover the pre-mistake state.
7. Skip the damaging transaction and replay the later valid order update.
8. Verify counts, zero prices and checksums.

### Actual results (December 23, 2026)

| Metric | Observed result |
|---|---|
| Source rows | 1,000 products + 1,000 orders |
| Snapshot bytes | 245,434 |
| Snapshot backup time | 0.349 s |
| Binary log | binlog.000024 |
| Snapshot position | 179594 |
| Stop before mistake | 180114 |
| Resume after mistake | 182034 |
| End after valid operation | 182608 |
| Zero prices before / after mistake | 0 / 10 |
| PITR to stop | PASS |
| Recovered rows | 1,000 products + 1,000 orders |
| Recovered zero prices | 0 |
| Expected / restored products checksum | 1204271160 / 1204271160 |
| Expected / restored orders checksum | 1024367757 / 1024367757 |
| Snapshot restore | 1.124 s |
| PITR to stop | 1.256 s |
| Full drill recovery (small dataset) | 1.347 s |
| Valid post-backup changes lost | 0 |
| Verification | PASS |

## RPO and RTO

**Recovery Point Objective (RPO):** the maximum acceptable loss of recent data. A daily successful dump alone has a potential recovery gap of up to 24 hours if backups run on schedule. With an intact snapshot and all relevant binary logs, we can replay committed transactions up to a chosen point. The measured drill lost zero valid post-backup changes. This result is not a guarantee of zero loss if the host or binary logs are lost.

**Recovery Time Objective (RTO):** the maximum acceptable service outage. The isolated drill completed its measured recovery in 1.347 seconds. This only covers the 2,000-row recovery test; it excludes incident detection, application restart and production-scale verification. A full-scale RTO remains unmeasured because the complete restore was interrupted. The 391-second full backup duration is not a restore time.

## Recovery runbook

1. Identify and stop the damaging application operation; preserve the binary logs.
2. Select the most recent successful backup before the error and verify its checksum and integrity.
3. Restore it to a separate recovery database/server, never over the original data during a drill.
4. Identify the damaging transaction's start and end binary-log positions and replay only valid transactions.
5. Verify table counts, checksums, and business invariants before any controlled production recovery.
6. Record the actual recovery time and amount of valid data lost.

## Evidence and repository files

- `T07_Backup.sh`: scheduled logical backup script.
- `T07_PITR_Drill.py`: isolated PITR demonstration.
- Screenshots: PITR results, successful full backup, and cron schedule with script check.
- Keep database dumps, credentials and raw binary logs out of the public repository.

## Automatic scheduled backup verification

On December 30, 2026, a temporary cron entry
automatically executed the schema-only backup check.

- Scheduled execution: 19:14
- Actual completion: 19:14:04
- Duration: 1 second
- Compressed size: 2.4 KiB
- Gzip integrity: PASS

The temporary schedule was removed and the original
daily 02:00 backup schedule was preserved.

This confirms automatic cron execution of the backup
script in check mode, not a scheduled full-data backup.

Evidence: evidence/t07/cron_schema_check.txt
