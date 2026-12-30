from pathlib import Path
import pymysql

BASE = Path.home() / ".local/share/marketsphere-shards"

SHARDS = (0, 1)


def shard_for(tenant_id):
    if type(tenant_id) is not int or tenant_id <= 0:
        raise ValueError("Invalid tenant ID")

    return tenant_id % len(SHARDS)


def connect_shard(shard):
    if shard not in SHARDS:
        raise ValueError("Invalid shard")

    folder = BASE / f"shard{shard}"

    return pymysql.connect(
        read_default_file=str(folder / "client.cnf"),
        unix_socket=str(folder / "mysql.sock"),
        database="marketsphere_shard"
    )


def connect_tenant(tenant_id):
    return connect_shard(shard_for(tenant_id))


if __name__ == "__main__":
    for tenant_id in range(1, 7):
        with connect_tenant(tenant_id) as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT @@server_id")
                server_id = cur.fetchone()[0]

                assert server_id == 101 + shard_for(tenant_id)

                print(
                    f"Tenant {tenant_id} -> "
                    f"Shard {shard_for(tenant_id)} -> "
                    f"MySQL server {server_id}"
                )

    print("LIVE SHARD ROUTING: PASS")
