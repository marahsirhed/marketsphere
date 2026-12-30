#!/usr/bin/env python3
"""DB102 T07: logical backup + point-in-time recovery, isolated local drill."""
import hashlib
import os
import re
import subprocess
import tempfile
from datetime import datetime
from getpass import getpass
from pathlib import Path
from time import perf_counter

stamp = datetime.now().strftime("%Y%m%d_%H%M%S")
SOURCE = "shopdb_t07_src_" + stamp
RESTORE = "shopdb_t07_restore_" + stamp
OUT = Path.home() / "db102-capstone-kit" / "t07_drills" / stamp
ROOT_DB = "shopdb_full"
OS_SOCKET = "/var/run/mysqld/mysqld.sock"


def main():
    password = getpass("Local MySQL root password: ")
    with tempfile.TemporaryDirectory(prefix="t07-credentials-") as tmp:
        cnf = Path(tmp) / "client.cnf"
        escaped = password.replace("\\", "\\\\").replace('"', '\\"')
        cnf.write_text(f'[client]\nuser=root\npassword="{escaped}"\nsocket={OS_SOCKET}\n')
        cnf.chmod(0o600)
        del password, escaped

        def run(tool, args, *, input_file=None, output_file=None):
            from contextlib import ExitStack
            with ExitStack() as stack:
                inp = stack.enter_context(open(input_file, "rb")) if input_file else None
                out = stack.enter_context(open(output_file, "wb")) if output_file else subprocess.PIPE
                proc = subprocess.run([tool, f"--defaults-file={cnf}", *args],
                                      stdin=inp, stdout=out, stderr=subprocess.PIPE)
                if proc.returncode:
                    raise RuntimeError(tool + " failed: " + proc.stderr.decode(errors="replace"))
                return proc.stdout.decode(errors="replace") if proc.stdout is not None else ""

        def sql(query, db=None):
            args = ["--batch", "--skip-column-names"]
            if db:
                args += [db]
            return run("mysql", args + ["-e", query]).strip()

        def pos():
            fields = sql("SHOW MASTER STATUS;").split("\t")
            if len(fields) < 2:
                raise RuntimeError("Binary log status is not available")
            return fields[0], int(fields[1])

        def checksum(db):
            return tuple(line.split("\t")[-1] for line in
                         sql("CHECKSUM TABLE products, orders;", db).splitlines())

        def counts(db):
            return tuple(int(v) for v in sql("SELECT (SELECT COUNT(*) FROM products),"
                        "(SELECT COUNT(*) FROM orders);", db).split("\t"))

        def zeros(db):
            return int(sql("SELECT COUNT(*) FROM products WHERE price=0;", db))

        print("\n=== T07 SAFE PITR DRILL ===", flush=True)
        config = sql("SELECT @@version,@@log_bin,@@binlog_format,@@binlog_expire_logs_seconds;").split("\t")
        print("MySQL / log_bin / format / retention seconds:", config)
        if config[1] != "1" or config[2].upper() != "ROW":
            raise RuntimeError("PITR drill requires enabled ROW binary logs; no source data changed.")
        OUT.mkdir(parents=True, mode=0o700, exist_ok=False)
        print("Evidence directory:", OUT, flush=True)
        # Unique schemas; never DROP or modify the real application schema.
        sql(f"CREATE DATABASE `{SOURCE}`; CREATE DATABASE `{RESTORE}`;")
        for table in ("products", "orders"):
            sql(f"CREATE TABLE `{SOURCE}`.`{table}` LIKE `{ROOT_DB}`.`{table}`; "
                f"INSERT INTO `{SOURCE}`.`{table}` SELECT * FROM `{ROOT_DB}`.`{table}` "
                "ORDER BY id LIMIT 1000;")
        original_counts = counts(SOURCE)
        if original_counts != (1000, 1000):
            raise RuntimeError("Expected 1,000 sample rows in each source table")
        zero_before = zeros(SOURCE)
        print("Source test schema:", SOURCE)
        print("Restore test schema:", RESTORE)
        print("Baseline counts (products, orders):", original_counts, flush=True)

        dump = OUT / "baseline.sql"
        t = perf_counter()
        run("mysqldump", ["--single-transaction", "--source-data=2",
                          "--set-gtid-purged=OFF", "--no-tablespaces",
                          "--skip-add-drop-table", SOURCE], output_file=dump)
        backup_seconds = perf_counter() - t
        dump_text = dump.read_text(errors="replace")
        match = re.search(r"(?:SOURCE|MASTER)_LOG_FILE\s*=\s*'([^']+)'.*?"
                          r"(?:SOURCE|MASTER)_LOG_POS\s*=\s*(\d+)", dump_text)
        if not match:
            raise RuntimeError("No binlog coordinates in backup dump")
        log, start = match.group(1), int(match.group(2))
        print(f"Backup bytes: {dump.stat().st_size}; backup seconds: {backup_seconds:.3f}")
        print("Backup SHA256:", hashlib.sha256(dump.read_bytes()).hexdigest())
        print("Snapshot log/position:", log, start, flush=True)

        # Valid committed operation after the backup, then a deliberate bad operation.
        sql("UPDATE products SET stock_qty=stock_qty+1 ORDER BY id LIMIT 1;", SOURCE)
        good_checksums = checksum(SOURCE)
        stop_log, stop = pos()
        changed = int(sql("UPDATE products SET price=0 WHERE price>0 ORDER BY id LIMIT 10;"
                          "SELECT ROW_COUNT();", SOURCE))
        resume_log, resume = pos()
        zero_bad = zeros(SOURCE)
        if changed != 10 or zero_bad != zero_before + 10:
            raise RuntimeError("Expected exactly 10 deliberately damaged prices in the test copy")
        # Another valid change, AFTER the bad transaction.
        sql("UPDATE orders SET status=IF(status='paid','shipped','paid') ORDER BY id LIMIT 1;", SOURCE)
        final_checksums = checksum(SOURCE)
        end_log, end = pos()
        if not (log == stop_log == resume_log == end_log and start < stop < resume < end):
            raise RuntimeError("Log rotated or positions are unexpected; refusing replay.")
        print("STOP (before mistake):", stop)
        print("RESUME (after mistake):", resume)
        print("END (after next valid change):", end)
        print("Mistake changed prices:", changed)
        print("Zero prices before / after mistake:", zero_before, "/", zero_bad, flush=True)

        def replay(lo, hi, expected_table, label):
            args = ["--read-from-remote-server", "--skip-gtids",
                    f"--rewrite-db={SOURCE}->{RESTORE}", f"--database={RESTORE}",
                    f"--start-position={lo}", f"--stop-position={hi}"]
            preview = run("mysqlbinlog", args + ["--base64-output=DECODE-ROWS", "-vv", log])
            # Validate decoded row events before applying executable BINLOG output.
            seen = re.findall(r"^### (?:UPDATE|INSERT INTO|DELETE FROM) `([^\x60]+)`\.\x60([^\x60]+)\x60",
                              preview, flags=re.MULTILINE)
            if not seen or any(item != (RESTORE, expected_table) for item in seen):
                raise RuntimeError("Decoded replay is not restricted to the expected recovery table.")
            (OUT / f"{label}_decoded.txt").write_text(preview)
            replay_file = OUT / f"{label}.sql"
            run("mysqlbinlog", args + [log], output_file=replay_file)
            run("mysql", ["--init-command=SET SESSION sql_log_bin=0", RESTORE],
                input_file=replay_file)

        recovery_start = perf_counter()
        run("mysql", ["--init-command=SET SESSION sql_log_bin=0", RESTORE], input_file=dump)
        restored_counts = counts(RESTORE)
        restore_seconds = perf_counter() - recovery_start
        if restored_counts != original_counts:
            raise RuntimeError("Snapshot restore counts mismatch")
        replay(start, stop, "products", "replay_before_mistake")
        if checksum(RESTORE) != good_checksums or zeros(RESTORE) != zero_before:
            raise RuntimeError("Recovery to STOP position failed verification")
        point_seconds = perf_counter() - recovery_start
        print("PITR to STOP: PASS; checksums match pre-mistake state", flush=True)

        # Skip the damaging transaction; replay only the later valid order change.
        replay(resume, end, "orders", "replay_after_mistake")
        recovered_checksums = checksum(RESTORE)
        passed = (counts(RESTORE) == original_counts
                  and recovered_checksums == (good_checksums[0], final_checksums[1])
                  and zeros(RESTORE) == zero_before)
        total_recovery = perf_counter() - recovery_start
        print("\n=== T07 RECOVERY RESULTS ===")
        print("Recovered counts (products, orders):", counts(RESTORE))
        print("Recovered zero prices:", zeros(RESTORE))
        print("Expected product/order checksums:", (good_checksums[0], final_checksums[1]))
        print("Recovered product/order checksums:", recovered_checksums)
        print("Snapshot restore seconds:", round(restore_seconds, 3))
        print("PITR to STOP seconds:", round(point_seconds, 3))
        print("Full drill machine RTO seconds:", round(total_recovery, 3))
        print("Valid post-backup changes lost:", 0 if passed else "NOT VERIFIED")
        print("Verification:", "PASS" if passed else "FAIL")
        print("Demo only: 2,000 rows; not full-database RTO.")
        print("No original application data modified.")
        if not passed:
            raise RuntimeError("Final recovery verification failed")


if __name__ == "__main__":
    main()
