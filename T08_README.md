# T08 - Replication and High Availability

Environment: MySQL 8.0.46, Ubuntu 24.04 WSL2.
Database: shopdb_full (Scale 1).

## Architecture
- Primary: port 3306, server ID 1.
- Replica: port 3308, server ID 2.
- GTID-based asynchronous replication.
- Full database provisioned using MySQL Clone.
- Replica configured as read-only.

## Usage

For a fresh local installation, review GTID compatibility
in WARN mode and check the MySQL error log before setup.

Initial setup (only once):
    sudo bash T08_Replication_HA.sh setup

Start an existing stopped replica:
    sudo bash T08_Replication_HA.sh start

Check replication:
    sudo bash T08_Replication_HA.sh status

Test transaction propagation:
    sudo bash T08_Replication_HA.sh test

Test availability during a local primary outage:
    sudo bash T08_Replication_HA.sh outage

## Limitations
Both instances run on the same laptop.
The outage test verifies read availability and recovery,
not automatic write failover.
GTID settings remain enabled on the primary.
No database files or passwords are committed.
