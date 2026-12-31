import React, { useCallback, useState } from "react";
import {
  ShoppingBag,
  Plus,
  CheckCircle2,
  Package,
  Store,
  RefreshCw,
  AlertCircle,
  Activity,
  Users,
  Database,
  Server,
} from "lucide-react";
import {
  Loading,
  ErrorBox,
  Button,
  Field,
  Badge,
  Pagination,
  AccessGate,
  StatCard,
} from "../../components/common/ui.jsx";
import { DEMO_MODE } from "../../services/api.js";
import { adminService } from "../../services/adminService.js";
import { useData } from "../../hooks/useData.js";

export function AdminPage(props) {
  return (
    <AccessGate user={props.user} role="admin" onSignIn={props.onSignIn}>
      <AdminWorkspace {...props} />
    </AccessGate>
  );
}
function AdminWorkspace({ notify, openModal, refresh, changed, user }) {
  const [tab, setTab] = useState("health"),
    [storePage, setStorePage] = useState(1),
    [userPage, setUserPage] = useState(1),
    [busy, setBusy] = useState("");
  const healthRequest = useCallback(
    (options) => adminService.health(options),
    [],
  );
  const storesRequest = useCallback(
    (options) => adminService.stores(storePage, options),
    [storePage],
  );
  const usersRequest = useCallback(
    (options) => adminService.users(userPage, options),
    [userPage],
  );
  const health = useData(healthRequest, refresh),
    stores = useData(storesRequest, refresh),
    users = useData(usersRequest, refresh);
  const toggleStore = async (store) => {
    if (!DEMO_MODE) return;
    setBusy(`store-${store.id}`);
    try {
      await adminService.updateStore(store.id, {
        status: store.status === "active" ? "inactive" : "active",
      });
      changed();
      notify("Store availability updated.");
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const toggleUser = async (target) => {
    if (!DEMO_MODE) return;
    setBusy(`user-${target.id}`);
    try {
      await adminService.updateUser(target.id, { active: !target.active });
      changed();
      notify("Account access updated.");
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const info = health.data;
  return (
    <main className="container page dashboard-page">
      <div className="page-heading row-heading">
        <div>
          <span className="eyebrow">PLATFORM OPERATIONS</span>
          <h1>
            The bigger picture<span>.</span>
          </h1>
          <p>Keep a considered eye on your marketplace.</p>
        </div>
        <div className="heading-actions">
          <Button className="btn-outline" onClick={changed}>
            <RefreshCw size={16} /> Refresh
          </Button>
          <Button
            className="btn-dark"
            disabled={!DEMO_MODE}
            title={!DEMO_MODE ? "Live store creation is not enabled" : undefined}
            onClick={() => openModal({ type: "new-store" })}
          >
            <Plus size={17} /> Add store
          </Button>
        </div>
      </div>
      <div
        className="workspace-tabs"
        role="tablist"
        aria-label="Administrator workspace"
      >
        {[
          ["health", "Health & overview", Activity],
          ["stores", "Stores", Store],
          ["users", "People & access", Users],
        ].map(([id, label, Icon]) => (
          <button
            key={id}
            role="tab"
            aria-selected={tab === id}
            className={tab === id ? "active" : ""}
            onClick={() => setTab(id)}
          >
            <Icon size={17} />
            {label}
          </button>
        ))}
      </div>
      {tab === "health" && (
        <>
          <ErrorBox error={health.error} onRetry={health.reload} />
          {health.loading ? (
            <Loading label="Checking platform health…" />
          ) : (
            info && (
              <>
                <div
                  className={`health-banner ${info.status === "demo" ? "health-demo" : ""}`}
                >
                  <span className="health-icon">
                    {info.status === "demo" ? (
                      <Database size={24} />
                    ) : (
                      <Activity size={24} />
                    )}
                  </span>
                  <div>
                    <strong>
                      {info.status === "demo"
                        ? "Browser demo · Live services not connected"
                        : info.status === "ok" || info.status === "healthy"
                          ? "Platform services are responding"
                          : "Platform status needs attention"}
                    </strong>
                    <p>
                      {info.status === "demo"
                        ? "The numbers below describe this browser’s synthetic data. Server metrics are deliberately unavailable."
                        : info.checked_at
                          ? `Last checked ${new Date(info.checked_at).toLocaleString()}`
                          : "Last checked time unavailable"}
                    </p>
                  </div>
                  <span className="status">
                    {info.status === "demo" ? "DEMO" : info.status}
                  </span>
                </div>
                <div className="stats-grid">
                  {[
                    ["Stores", info.counts.stores, Store],
                    ["Products", info.counts.products, Package],
                    ["Orders", info.counts.orders, ShoppingBag],
                    ["Events", info.counts.events, Activity],
                  ].map(([label, value, Icon]) => (
                    <StatCard
                      key={label}
                      label={label}
                      value={
                        value == null ? "—" : Number(value).toLocaleString()
                      }
                      icon={Icon}
                      note={
                        value == null
                          ? "Count unavailable"
                          : DEMO_MODE
                            ? "Synthetic records in this browser"
                            : info.counts_are_estimates && label !== "Stores"
                              ? "Estimated record count"
                              : "Reported record count"
                      }
                    />
                  ))}
                </div>
                <div className="dashboard-grid">
                  <section className="panel">
                    <div className="panel-title">
                      <div>
                        <span className="eyebrow">SERVICE CONNECTIONS</span>
                        <h2>What’s running</h2>
                      </div>
                    </div>
                    <div className="service-list">
                      {Object.entries(info.services).map(([name, service]) => (
                        <div key={name}>
                          <span className="mini-icon">
                            {name === "database" ? (
                              <Database size={20} />
                            ) : (
                              <Server size={20} />
                            )}
                          </span>
                          <div>
                            <strong>
                              {name === "database"
                                ? "MySQL database"
                                : name === "redis"
                                  ? "Redis sessions & carts"
                                  : name}
                            </strong>
                            <span>
                              {service.latency_ms === null ||
                              service.latency_ms === undefined
                                ? "No live latency available"
                                : `${Number(service.latency_ms).toFixed(1)} ms reported latency`}
                            </span>
                          </div>
                          <span
                            className={`status ${["ok", "healthy", "up"].includes(service.status) ? "status-active" : "status-inactive"}`}
                          >
                            {service.status.replaceAll("_", " ")}
                          </span>
                        </div>
                      ))}
                    </div>
                    <div className="metric-strip">
                      <div>
                        <span>Requests</span>
                        <strong>
                          {info.metrics.available === false ||
                          info.metrics.requests == null
                            ? "—"
                            : Number(info.metrics.requests).toLocaleString()}
                        </strong>
                      </div>
                      <div>
                        <span>Error rate</span>
                        <strong>
                          {info.metrics.available === false ||
                          info.metrics.error_rate == null
                            ? "—"
                            : `${Number(info.metrics.error_rate).toFixed(1)}%`}
                        </strong>
                      </div>
                      <div>
                        <span>p95 response</span>
                        <strong>
                          {info.metrics.available === false ||
                          info.metrics.p95_ms == null
                            ? "—"
                            : `${Number(info.metrics.p95_ms).toFixed(0)} ms`}
                        </strong>
                      </div>
                    </div>
                    {!DEMO_MODE && (
                      <p className="workspace-disclaimer">
                        {info.metrics.available
                          ? `Metrics cover the last ${info.metrics.window_minutes || 15} minutes. Latency uses ${Number(info.metrics.sample_size || 0).toLocaleString()} recorded requests${info.metrics.percentile_sampled ? " (bounded sample)" : ""}.`
                          : "Telemetry is unavailable."}
                      </p>
                    )}
                    {!DEMO_MODE && info.counts_source && (
                      <p className="workspace-disclaimer">
                        {info.counts_source}
                      </p>
                    )}
                  </section>
                  <section className="panel">
                    <div className="panel-title">
                      <div>
                        <span className="eyebrow">KEEP AN EYE ON</span>
                        <h2>Alerts & context</h2>
                      </div>
                      <AlertCircle size={21} />
                    </div>
                    {info.alerts.length ? (
                      <div className="alert-list">
                        {info.alerts.map((alert, i) => (
                          <div
                            key={i}
                            className={`alert-item severity-${alert.severity}`}
                          >
                            <AlertCircle size={18} />
                            <div>
                              <strong>{alert.title}</strong>
                              <p>{alert.message}</p>
                            </div>
                          </div>
                        ))}
                      </div>
                    ) : (
                      <div className="all-good">
                        <CheckCircle2 size={33} />
                        <h3>{DEMO_MODE ? "No active alerts." : "No service-check alerts."}</h3>
                        <p>{DEMO_MODE ? "Keep checking metrics as traffic changes." : "This is a connection check, not continuous monitoring."}</p>
                      </div>
                    )}
                  </section>
                </div>
              </>
            )
          )}
        </>
      )}
      {tab === "stores" && (
        <section className="panel table-panel">
          <div className="panel-title">
            <div>
              <h2>Independent, together.</h2>
              <p>
                {DEMO_MODE ? "Activating or pausing a store changes its public availability." : "Live store directory. Availability changes are not supported by the current shared schema."}
              </p>
            </div>
          </div>
          <ErrorBox error={stores.error} onRetry={stores.reload} />
          {stores.loading ? (
            <Loading />
          ) : (
            <>
              <div className="table-scroll">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Store</th>
                      <th>Slug</th>
                      <th>Currency</th>
                      <th>Status</th>
                      <th>Availability</th>
                    </tr>
                  </thead>
                  <tbody>
                    {stores.data?.data.map((s) => (
                      <tr key={s.id}>
                        <td>
                          <div className="table-store">
                            <span
                              className="store-initial"
                              style={{ background: s.theme_color }}
                            >
                              {s.name?.[0] || "S"}
                            </span>
                            <strong>{s.name}</strong>
                          </div>
                        </td>
                        <td>{s.slug}</td>
                        <td>{s.currency}</td>
                        <td>
                          {DEMO_MODE ? <Badge status={s.status} /> : "Not tracked"}
                        </td>
                        <td>
                          <Button
                            className="btn-outline btn-small"
                            disabled={!DEMO_MODE}
                            busy={busy === `store-${s.id}`}
                            onClick={() => toggleStore(s)}
                          >
                            {!DEMO_MODE ? "Read only" : s.status === "active"
                              ? "Pause store"
                              : "Activate store"}
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination
                meta={stores.data}
                page={storePage}
                setPage={setStorePage}
              />
            </>
          )}
        </section>
      )}
      {tab === "users" && (
        <section className="panel table-panel">
          <div className="panel-title">
            <div>
              <h2>The people behind the platform.</h2>
              <p>
                {DEMO_MODE ? "Manage access while preserving each account’s role and store." : "Live application accounts and their store scope. Account disabling is not supported by the current shared schema."}
              </p>
            </div>
          </div>
          <ErrorBox error={users.error} onRetry={users.reload} />
          {users.loading ? (
            <Loading />
          ) : (
            <>
              <div className="table-scroll">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Person</th>
                      <th>Role</th>
                      <th>Store scope</th>
                      <th>Status</th>
                      <th>Access</th>
                    </tr>
                  </thead>
                  <tbody>
                    {users.data?.data.map((u) => (
                      <tr key={u.id}>
                        <td>
                          <div className="table-person">
                            <span className="person-avatar">{u.name?.[0] || "U"}</span>
                            <div>
                              <strong>{u.name}</strong>
                              <small>{u.email}</small>
                            </div>
                          </div>
                        </td>
                        <td>
                          <span className="role-label">{u.role}</span>
                        </td>
                        <td>{u.store_id ? `Store #${u.store_id}` : "—"}</td>
                        <td>
                          <span
                            className={`status ${DEMO_MODE ? (u.active ? "status-active" : "status-inactive") : ""}`}
                          >
                            {!DEMO_MODE ? "Not tracked" : u.active ? "Active" : "Inactive"}
                          </span>
                        </td>
                        <td>
                          <Button
                            className="btn-outline btn-small"
                            disabled={!DEMO_MODE || u.id === user.id}
                            busy={busy === `user-${u.id}`}
                            onClick={() => toggleUser(u)}
                          >
                            {!DEMO_MODE ? "Read only" : u.active ? "Deactivate" : "Reactivate"}
                          </Button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination
                meta={users.data}
                page={userPage}
                setPage={setUserPage}
              />
            </>
          )}
        </section>
      )}
    </main>
  );
}
export function NewStoreForm({ onSuccess }) {
  const [form, setForm] = useState({
      name: "",
      slug: "",
      description: "",
      merchant_name: "",
      merchant_email: "",
      merchant_password: "",
    }),
    [busy, setBusy] = useState(false),
    [fieldErrors, setFieldErrors] = useState({}),
    [error, setError] = useState(null);
  const submit = async (e) => {
    e.preventDefault();
    const nextErrors = {};
    if (!form.name.trim()) nextErrors.name = "Enter a store name.";
    if (!/^[a-z0-9-]+$/.test(form.slug))
      nextErrors.slug = "Use lowercase letters, numbers and hyphens.";
    if (!form.merchant_name.trim())
      nextErrors.merchant_name = "Enter the merchant name.";
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.merchant_email))
      nextErrors.merchant_email = "Enter a valid merchant email.";
    if (form.merchant_password.length < 8)
      nextErrors.merchant_password = "Use at least 8 characters.";
    setFieldErrors(nextErrors);
    if (Object.keys(nextErrors).length) return;
    setBusy(true);
    setError(null);
    try {
      await adminService.createStore(form);
      onSuccess();
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <form className="modal-body" onSubmit={submit}>
      <ErrorBox error={error} />
      <span className="eyebrow">THE STORE</span>
      {[
        ["name", "Store name", "text"],
        ["slug", "Store URL slug", "text"],
        ["description", "Short description", "text"],
      ].map(([key, label, type]) => (
        <Field
          key={key}
          label={label}
          type={type}
          value={form[key]}
          error={fieldErrors[key]}
          onChange={(e) =>
            setForm((f) => ({
              ...f,
              [key]: e.target.value,
              ...(key === "name" &&
              (!f.slug ||
                f.slug === f.name.toLowerCase().replace(/[^a-z0-9]+/g, "-"))
                ? {
                    slug: e.target.value
                      .toLowerCase()
                      .replace(/[^a-z0-9]+/g, "-"),
                  }
                : {}),
            }))
          }
          required={key !== "description"}
          pattern={key === "slug" ? "[a-z0-9-]+" : undefined}
          hint={
            key === "slug"
              ? "Lowercase letters, numbers and hyphens."
              : undefined
          }
        />
      ))}
      <span className="eyebrow form-divider">THE STORE OWNER</span>
      {[
        ["merchant_name", "Merchant name", "text"],
        ["merchant_email", "Merchant email", "email"],
        ["merchant_password", "Initial password", "password"],
      ].map(([key, label, type]) => (
        <Field
          key={key}
          label={label}
          type={type}
          value={form[key]}
          error={fieldErrors[key]}
          onChange={(e) => setForm((f) => ({ ...f, [key]: e.target.value }))}
          required
          minLength={type === "password" ? 8 : undefined}
          autoComplete={type === "password" ? "new-password" : "off"}
        />
      ))}
      <Button type="submit" className="btn-dark full-width" busy={busy}>
        Create store & merchant{" "}
      </Button>
    </form>
  );
}
