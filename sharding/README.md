# MarketSphere - T06 Sharding Bonus

## Design

Horizontal sharding using tenant_id as the shard key.

Shard selection: tenant_id % 2.

Two independent MySQL instances run locally on WSL,
with separate data directories, server IDs and UUIDs.

Connections use private Unix sockets. TCP networking
is disabled for both shard instances.

The tenant key keeps each tenant's stores and orders
on the same shard. Database constraints reject tenants
assigned to the wrong shard.

## Dataset

The source is the real shopdb_full database.
The source is accessed through a read-only transaction.

All 180 tenants, all 200 stores and up to 100 recent
orders per store were copied into a reduced schema.

| Table | Shard 0 | Shard 1 | Total |
|---|---:|---:|---:|
| Tenants | 90 | 90 | 180 |
| Stores | 100 | 100 | 200 |
| Orders | 10000 | 10000 | 20000 |

## Verified results

- Independent MySQL instances: PASS
- Live tenant routing: PASS
- Exact order data comparison: PASS
- No missing or duplicated orders: PASS
- Cross-shard aggregation by currency: PASS
- Wrong-shard rejection: PASS
- Data persistence after restart: PASS

See the evidence directory for actual command outputs.

## Reproduce

Requirements: MySQL 8, Python 3, PyMySQL and
the local shopdb_full source database.

From the repository root, first-time setup:

    bash sharding/setup.sh
    python3 sharding/router.py
    python3 sharding/load_and_verify.py
    python3 sharding/test_isolation.py

Use a Python virtual environment containing PyMySQL.

Setup requires new shard directories. Data loading
requires empty shard tables. Do not rerun blindly.

Manage existing shards:

    bash sharding/manage.sh start
    bash sharding/manage.sh status
    bash sharding/manage.sh stop

Credentials and MySQL data remain outside Git.

## Limitations

This is a local sharding proof of concept using a
real marketplace data sample, not a full migration
of the marketplace or its Laravel API.

Both instances run on the same physical machine.
The demonstration does not provide distributed
transactions, automatic rebalancing, or high availability.

The local scripts use administrator connections;
wrong-shard rejection demonstrates data placement
constraints, not application authentication.

Modulo routing is simple, but changing the shard
count would require redistributing tenant data.
