#!/usr/bin/env python3
"""DB102 T09: read-only live MySQL monitoring and alert evidence."""
import csv
import html
import json
import shutil
from datetime import datetime
from getpass import getpass
from pathlib import Path
from time import monotonic, sleep

import pymysql

INTERVAL = 5
SAMPLES = 12
DASH = Path(__file__).resolve().parent / "T09_Health_Dashboard.html"
HISTORY = DASH.with_name("T09_Health_History.csv")
ALERTS = DASH.with_name("T09_Alerts.txt")


def scalar(cur, statement):
    cur.execute(statement)
    return cur.fetchone()[0]


def snapshot(conn):
    with conn.cursor() as cur:
        cur.execute("SHOW GLOBAL STATUS")
        st = dict(cur.fetchall())
        cur.execute("SELECT COALESCE(SUM(COUNT_STAR),0),COALESCE(SUM(SUM_ERRORS),0) "
                    "FROM performance_schema.events_statements_summary_global_by_event_name")
        statements, errors = map(int, cur.fetchone())
        txns = int(scalar(cur, "SELECT COALESCE(SUM(COUNT_STAR),0) "
                             "FROM performance_schema.events_transactions_summary_global_by_event_name"))
        cur.execute("SELECT BUCKET_TIMER_HIGH, COUNT_BUCKET "
                    "FROM performance_schema.events_statements_histogram_global ORDER BY BUCKET_NUMBER")
        hist = [(int(high), int(count)) for high, count in cur.fetchall()]
        longest = int(scalar(cur, "SELECT COALESCE(MAX(TIMESTAMPDIFF(SECOND,trx_started,NOW())),0) "
                                "FROM information_schema.innodb_trx"))
        cur.execute("SELECT DIGEST,DIGEST_TEXT,SUM_TIMER_WAIT "
                    "FROM performance_schema.events_statements_summary_by_digest "
                    "WHERE SCHEMA_NAME='shopdb_full' AND DIGEST IS NOT NULL AND DIGEST_TEXT LIKE 'SELECT%'")
        digests = {d: (q, int(t)) for d,q,t in cur.fetchall()}
        cur.execute("SHOW REPLICA STATUS")
        replica = cur.fetchone()
        lag = None
        if replica is not None:
            cols = [d[0] for d in cur.description]
            lag = dict(zip(cols, replica)).get("Seconds_Behind_Source")
        max_conn = int(scalar(cur, "SELECT @@max_connections"))
    disk = shutil.disk_usage("/")
    host = shutil.disk_usage("/mnt/c") if Path("/mnt/c").exists() else disk
    return dict(t=monotonic(), time=datetime.now().isoformat(timespec="seconds"),
                statements=statements, errors=errors, transactions=txns, hist=hist,
                running=int(st["Threads_running"]), connections=int(st["Threads_connected"]),
                max_connections=max_conn, waits=int(st["Innodb_row_lock_current_waits"]),
                longest=longest, disk=100*disk.used/disk.total,
                host_disk=100*host.used/host.total, lag=lag, digests=digests)


def derive(prev, now):
    dt = now["t"] - prev["t"]
    counts = [(high, count - old) for (high,count),(_,old) in zip(now["hist"],prev["hist"])]
    p95 = None
    total = sum(c for _,c in counts)
    if total > 0 and all(c >= 0 for _,c in counts):
        mark = total * .95
        accum = 0
        for high,c in counts:
            accum += c
            if accum >= mark:
                p95 = high / 1e9  # picoseconds to milliseconds
                break
    deltas = [(v[1] - prev["digests"].get(k, ("",0))[1], v[0])
              for k,v in now["digests"].items()]
    active = [d for d in deltas if d[0] > 0]
    top = max(active)[1] if active else "No matching shopdb_full activity in this interval"
    def rate(key):
        d = now[key] - prev[key]
        return round(d/dt, 3) if d >= 0 else None
    return dict(time=now["time"], qps=rate("statements"), tps=rate("transactions"),
                errors=rate("errors"), p95=round(p95,3) if p95 is not None else None,
                running=now["running"], connections=now["connections"],
                max_connections=now["max_connections"], waits=now["waits"],
                longest=now["longest"], disk=round(now["disk"],2),
                host_disk=round(now["host_disk"],2), lag=now["lag"], top=top)


def evaluate(row, state):
    warnings = []
    if row["longest"] > 60:
        warnings.append("LONG TRANSACTION: check innodb_trx and contact its owner.")
    if max(row["disk"], row["host_disk"]) > 85:
        warnings.append("DISK FILLING: check disk usage and backup retention before any deletion.")
    for key,condition in (("slow", row["p95"] is not None and row["p95"] > 50),
                          ("replica", row["lag"] is not None and row["lag"] > 30)):
        state[key] = state.get(key,0) + 1 if condition else 0
    if state["slow"] * INTERVAL >= 300:
        warnings.append("SUSTAINED SLOW QUERIES: inspect statement digests and execution plans.")
    if state["replica"] * INTERVAL >= 300:
        warnings.append("REPLICA LAG: check replication status and connectivity.")
    # Actual telemetry, deliberate low threshold only to prove notification delivery.
    state["test"] = state.get("test",0)+1 if row["connections"] >= 1 else 0
    if state["test"] == 2:
        warnings.append("TEST ALERT (not a fault): >=1 connection for two samples. Notification path verified.")
    return warnings


def render(rows, messages):
    last = rows[-1]
    def fmt(key, unit=""):
        v = last[key]
        return "N/A" if v is None else f"{v:,}{unit}"
    specs = [("Transactions / s","tps",""),("Statement p95","p95"," ms"),
             ("Errors / s","errors",""),("Statements / s","qps",""),
             ("Threads running","running",""),("Connections","connections",""),
             ("Lock waits","waits",""),("Longest transaction","longest"," s"),
             ("WSL disk used","disk","%"),("Windows C: used","host_disk","%"),
             ("Replication lag","lag"," s")]
    snippets = []
    for title,key,unit in specs:
        value = fmt(key,unit)
        if key == "connections":
            value += f' / {last["max_connections"]}'
        snippets.append(f'<section><small>{title}</small><strong>{value}</strong><canvas data-key="{key}"></canvas></section>')
    messages_html = "".join("<li>"+html.escape(x)+"</li>" for x in messages) or "<li>No alerts emitted yet.</li>"
    payload = json.dumps([{k:v for k,v in r.items() if k!="top"} for r in rows])
    page = """<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MarketSphere | Database Health</title>
<style>
:root{font-family:system-ui,sans-serif;color:#142c39;background:#edf3f5}
body{max-width:1200px;margin:0 auto;padding:28px}
header{display:flex;justify-content:space-between;align-items:center;border-bottom:1px solid #c8d6dc;padding-bottom:18px}
h1{font-size:29px;margin:0}h2{font-size:16px;margin:24px 0 10px}p,small{color:#526d79;font-size:13px}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
section{background:white;border:1px solid #d9e4e8;border-radius:10px;padding:15px;min-height:100px}
strong{display:block;font-size:26px;font-variant-numeric:tabular-nums;margin:6px 0}
canvas{width:100%;height:36px}article{background:white;border:1px solid #d9e4e8;border-radius:10px;padding:14px}
code{overflow-wrap:anywhere;color:#234e62}li{margin:8px 0;font-size:14px}footer{margin-top:20px;color:#526d79;font-size:12px}
</style></head><body><header><div><h1>MarketSphere database health</h1><p>MySQL local server · read-only operational monitoring</p></div>
<div>""" + html.escape(last["time"]) + f"<p>{len(rows)} samples · {INTERVAL}s interval</p></div></header>"
    page += '<h2>Service and database health</h2><div class="grid">'+"".join(snippets)+'</div>'
    page += '<h2>Top query in the latest interval</h2><article><code>'+html.escape(last["top"])+'</code></article>'
    page += '<h2>Alert history</h2><article><ul>'+messages_html+'</ul><p>Rules: p95 &gt; 50 ms for 5 minutes; longest transaction &gt; 60 s; disk &gt; 85%; replica lag &gt; 30 s for 5 minutes. Test alert uses an intentionally low connection threshold.</p></article>'
    page += '<footer>Measurements are server-wide, except the shopdb_full digest panel. p95 uses interval histogram buckets. Replication N/A means no observed lag value. Open transaction and disk checks are live; sustained five-minute rules need longer monitoring. Refresh this file to view new samples.</footer>'
    page += '<script>const rows='+payload+""";
for(const canvas of document.querySelectorAll('canvas')){
 const data=rows.map(r=>r[canvas.dataset.key]).filter(v=>v!==null);
 if(!data.length)continue;
 canvas.width=canvas.clientWidth*2;canvas.height=72;
 const ctx=canvas.getContext('2d');const w=canvas.width,h=canvas.height;
 const min=Math.min(0,...data),max=Math.max(1,...data);
 ctx.strokeStyle='#168777';ctx.lineWidth=3;ctx.beginPath();
 data.forEach((v,i)=>{const x=i*w/Math.max(1,data.length-1),y=h-5-(v-min)/(max-min)*(h-10);i?ctx.lineTo(x,y):ctx.moveTo(x,y);});
 ctx.stroke();
}
</script></body></html>"""
    DASH.write_text(page,encoding="utf-8")


def main():
    password = getpass("Local MySQL root password: ")
    conn = pymysql.connect(unix_socket="/var/run/mysqld/mysqld.sock",user="root",
                           password=password,autocommit=True,connect_timeout=10)
    del password
    rows, messages, state = [], [], {}
    print("Collecting live samples for approximately 60 seconds. Read-only.",flush=True)
    with conn:
        previous = snapshot(conn)
        for _ in range(SAMPLES):
            sleep(INTERVAL)
            current = snapshot(conn)
            row = derive(previous,current)
            previous = current
            rows.append(row)
            for msg in evaluate(row,state):
                line = f'{row["time"]} {msg}'
                messages.append(line)
                print(line,flush=True)
            print(f'{row["time"]} QPS={row["qps"]} TPS={row["tps"]} p95={row["p95"]}ms '
                  f'connections={row["connections"]} waits={row["waits"]}',flush=True)
            render(rows,messages)
    with HISTORY.open("w",newline="",encoding="utf-8") as f:
        writer=csv.DictWriter(f,fieldnames=list(rows[0]))
        writer.writeheader();writer.writerows(rows)
    ALERTS.write_text("\n".join(messages)+"\n",encoding="utf-8")
    print("\n=== T09 MONITORING COMPLETE ===")
    print("Samples:",len(rows))
    print("Alert test:", "PASS" if any("TEST ALERT" in x for x in messages) else "NOT VERIFIED")
    print("Dashboard:",DASH)
    print("History:",HISTORY)
    print("Alerts:",ALERTS)
    print("No application data modified.")

if __name__ == "__main__":
    main()
