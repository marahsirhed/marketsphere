import pymysql
from router import connect_shard, connect_tenant

for tenant_id in (1, 2):
    with connect_tenant(tenant_id) as conn:
        with conn.cursor() as cur:
            cur.execute("""
                SELECT COUNT(*) FROM orders
                WHERE tenant_id = %s
            """, (tenant_id,))

            count = cur.fetchone()[0]
            assert count > 0

            print(f"Tenant {tenant_id}: {count} orders")
            print("Tenant query routing: PASS")

for shard in (0, 1):
    wrong_tenant = 999999 if shard == 0 else 999998

    with connect_shard(shard) as conn:
        try:
            with conn.cursor() as cur:
                cur.execute(
                    "INSERT INTO tenants VALUES (%s, %s)",
                    (wrong_tenant, "Wrong shard test")
                )

        except pymysql.MySQLError as e:
            if e.args[0] != 3819:
                raise

            print(f"Shard {shard}: Wrong tenant rejected")
            print("Partition key constraint: PASS")

        else:
            raise AssertionError("Wrong tenant was accepted")

        finally:
            conn.rollback()

print("SHARD ISOLATION TEST: PASS")
