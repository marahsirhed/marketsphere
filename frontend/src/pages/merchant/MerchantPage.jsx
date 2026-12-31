import React, { useCallback, useEffect, useState } from "react";
import {
  Search,
  ShoppingBag,
  Plus,
  Check,
  CheckCircle2,
  Package,
  Store,
  LayoutDashboard,
  Grid2X2,
  AlertCircle,
  Trash2,
  Pencil,
  Database,
  Eye,
  EyeOff,
} from "lucide-react";
import {
  Loading,
  Empty,
  ErrorBox,
  Button,
  Field,
  Badge,
  Pagination,
  AccessGate,
  StatCard,
} from "../../components/common/ui.jsx";
import { money, day } from "../../utils/format.js";
import { statusText } from "../../utils/constants.js";
import { DEMO_MODE } from "../../services/api.js";
import { merchantService } from "../../services/merchantService.js";
import { useData } from "../../hooks/useData.js";
import Art from "../../assets/Art.jsx";

export function MerchantPage(props) {
  return (
    <AccessGate user={props.user} role="merchant" onSignIn={props.onSignIn}>
      <MerchantWorkspace {...props} />
    </AccessGate>
  );
}
function MerchantWorkspace({ user, notify, openModal, refresh, changed }) {
  const [tab, setTab] = useState("overview"),
    [productQ, setProductQ] = useState(""),
    [debouncedProductQ, setDebouncedProductQ] = useState(""),
    [productPage, setProductPage] = useState(1),
    [orderPage, setOrderPage] = useState(1),
    [status, setStatus] = useState(""),
    [busy, setBusy] = useState(""),
    [categoryName, setCategoryName] = useState(""),
    [categoryError, setCategoryError] = useState(null);
  useEffect(() => {
    const timer = setTimeout(() => {
      setDebouncedProductQ(productQ);
      setProductPage(1);
    }, 300);
    return () => clearTimeout(timer);
  }, [productQ]);
  const dashboardRequest = useCallback(
    (options) => merchantService.dashboard(30, options),
    [],
  );
  const productsRequest = useCallback(
    (options) =>
      merchantService.products(
        { page: productPage, q: debouncedProductQ },
        options,
      ),
    [productPage, debouncedProductQ],
  );
  const categoriesRequest = useCallback(
    (options) => DEMO_MODE ? merchantService.categories(options) : Promise.resolve({ data: [] }),
    [],
  );
  const ordersRequest = useCallback(
    (options) =>
      DEMO_MODE ? merchantService.orders({ page: orderPage, status }, options) : Promise.resolve(null),
    [orderPage, status],
  );
  const dashboard = useData(dashboardRequest, refresh),
    products = useData(productsRequest, refresh),
    categories = useData(categoriesRequest, refresh),
    orders = useData(ordersRequest, refresh);
  const store = dashboard.data?.store,
    stats = DEMO_MODE ? dashboard.data?.stats : dashboard.data?.summary;
  const archive = async (p) => {
    setBusy(`archive-${p.id}`);
    try {
      await merchantService.archiveProduct(p.id);
      notify(`${p.name} archived. Existing orders stay intact.`);
      changed();
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const updateStatus = async (order, next) => {
    if (!next) return;
    setBusy(`status-${order.id}`);
    try {
      await merchantService.updateOrderStatus(order.id, next);
      notify("Order status updated.");
      changed();
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const viewOrder = async (order) => {
    setBusy(`view-${order.id}`);
    try {
      openModal({
        type: "merchant-order",
        order: await merchantService.getOrder(order.id),
      });
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const addCategory = async (e) => {
    e.preventDefault();
    const name = categoryName.trim();
    if (!name) {
      setCategoryError(new Error("Enter a category name."));
      return;
    }
    setBusy("category");
    setCategoryError(null);
    try {
      await merchantService.createCategory({
        name,
        slug: name
          .toLowerCase()
          .replace(/[^a-z0-9]+/g, "-")
          .replace(/^-|-$/g, ""),
      });
      setCategoryName("");
      changed();
      notify("Category created.");
    } catch (e) {
      setCategoryError(e);
    } finally {
      setBusy("");
    }
  };
  const removeCategory = async (c) => {
    try {
      await merchantService.deleteCategory(c.id);
      changed();
      notify("Unused category removed.");
    } catch (e) {
      notify(e.message, "error");
    }
  };
  return (
    <main className="container page dashboard-page">
      <div className="page-heading row-heading">
        <div>
          <span className="eyebrow">
            <span className="live-dot" /> YOUR STORE, YOUR SPACE
          </span>
          <h1>
            {store?.name || "Store dashboard"}
            <span>.</span>
          </h1>
          <p>A clear view of your collection and the orders coming in.</p>
        </div>
        <Button
          className="btn-dark"
          disabled={!DEMO_MODE && !store}
          onClick={() =>
            openModal({
              type: "edit-product",
              categories: categories.data?.data || [],
              currency: store?.currency,
            })
          }
        >
          <Plus size={17} /> Add product
        </Button>
      </div>
      <div
        className="workspace-tabs"
        role="tablist"
        aria-label="Merchant workspace"
      >
        {[
          ["overview", "Overview", LayoutDashboard],
          ["products", "Products", Package],
          ["orders", "Orders", ShoppingBag],
          ["categories", "Categories", Grid2X2],
        ].filter(([id]) => DEMO_MODE || id === "overview" || id === "products").map(([id, label, Icon]) => (
          <button
            role="tab"
            aria-selected={tab === id}
            className={tab === id ? "active" : ""}
            key={id}
            onClick={() => setTab(id)}
          >
            <Icon size={17} />
            {label}
          </button>
        ))}
      </div>
      <ErrorBox error={dashboard.error} onRetry={dashboard.reload} />
      {tab === "overview" &&
        (dashboard.loading ? (
          <Loading />
        ) : stats ? (
          !DEMO_MODE ? <LiveDashboard dashboard={dashboard.data} /> : <>
            <div className="stats-grid">
              <StatCard
                label="Booked order value"
                value={money(stats.total_sales)}
                icon={ShoppingBag}
                note="Non-cancelled orders · not collected revenue"
              />
              <StatCard
                label="Orders"
                value={stats.orders}
                icon={Package}
                note="Your store only · selected 30-day window"
              />
              <StatCard
                label="Products"
                value={stats.products}
                icon={Grid2X2}
                note="Your collection · including archived items"
              />
              <StatCard
                label="Low-stock products"
                value={stats.low_stock}
                icon={AlertCircle}
                note="Review quantities before they sell out"
              />
            </div>
            <div className="dashboard-grid">
              <section className="panel">
                <div className="panel-title">
                  <div>
                    <span className="eyebrow">AT A GLANCE</span>
                    <h2>Recent orders</h2>
                  </div>
                  <button
                    className="text-button"
                    onClick={() => setTab("orders")}
                  >
                    View all{" "}
                  </button>
                </div>
                {dashboard.data.recent_orders.length ? (
                  <div className="recent-orders">
                    {dashboard.data.recent_orders.map((o) => (
                      <button key={o.id} onClick={() => viewOrder(o)}>
                        <div className="mini-icon">
                          <ShoppingBag size={17} />
                        </div>
                        <div>
                          <strong>{o.order_number}</strong>
                          <span>{day(o.created_at)}</span>
                        </div>
                        <Badge status={o.status} />
                        <b>{money(o.total)}</b>
                      </button>
                    ))}
                  </div>
                ) : (
                  <Empty title="Your first order is a good start">
                    Orders for this store will appear here.
                  </Empty>
                )}
              </section>
              <section className="panel low-stock-panel">
                <div className="panel-title">
                  <div>
                    <span className="eyebrow">A LITTLE ATTENTION</span>
                    <h2>Stock check</h2>
                  </div>
                  <Package size={21} />
                </div>
                {dashboard.data.low_stock_products.length ? (
                  <div className="stock-list">
                    {dashboard.data.low_stock_products.map((p) => (
                      <button
                        key={p.id}
                        onClick={() =>
                          openModal({
                            type: "edit-product",
                            product: p,
                            categories: categories.data?.data || [],
              currency: store?.currency,
                          })
                        }
                      >
                        <div className="stock-art">
                          <Art kind={p.image_key} />
                        </div>
                        <div>
                          <strong>{p.name}</strong>
                          <span>{p.stock} remaining</span>
                        </div>
                        <Pencil size={16} />
                      </button>
                    ))}
                  </div>
                ) : (
                  <div className="all-good">
                    <CheckCircle2 size={33} />
                    <h3>A little peace of mind.</h3>
                    <p>No products currently need a low-stock check.</p>
                  </div>
                )}
              </section>
            </div>
            {DEMO_MODE && (
              <p className="workspace-disclaimer">
                <Database size={15} /> Figures describe the sample orders and
                edits in this browser. They are not live business or performance
                data.
              </p>
            )}
          </>
        ) : null)}
      {tab === "products" && (
        <section className="panel table-panel">
          <div className="panel-title">
            <div>
              <h2>Your collection</h2>
              <p>{products.data?.total || 0} products · active and archived</p>
            </div>
            <label className="search-input">
              <Search size={17} />
              <input
                value={productQ}
                onChange={(e) => {
                  setProductQ(e.target.value);
                  setProductPage(1);
                }}
                placeholder="Find a product…"
                aria-label="Search your products"
              />
            </label>
          </div>
          <ErrorBox error={products.error} onRetry={products.reload} />
          {products.loading ? (
            <Loading />
          ) : products.data?.data.length ? (
            <>
              <div className="table-scroll">
                <table className="data-table product-table">
                  <thead>
                    <tr>
                      <th>Product</th>
                      <th>Price</th>
                      <th>Stock</th>
                      <th>Status</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {products.data.data.map((p) => (
                      <tr key={p.id}>
                        <td>
                          <div className="table-product">
                            <div className="table-art">
                              <Art kind={p.image_key} />
                            </div>
                            <div>
                              <strong>{p.name}</strong>
                              <small>{p.sku}</small>
                            </div>
                          </div>
                        </td>
                        <td>{money(p.price, store?.currency)}</td>
                        <td>
                          <span className={p.stock < 5 ? "stock-low" : ""}>
                            {p.stock} units
                          </span>
                        </td>
                        <td>
                          <span
                            className={`status ${p.active ? "status-active" : "status-inactive"}`}
                          >
                            {p.active ? "Active" : "Archived"}
                          </span>
                        </td>
                        <td>
                          <div className="table-actions">
                            <button
                              className="icon-btn"
                              aria-label={`Edit ${p.name}`}
                              onClick={() =>
                                openModal({
                                  type: "edit-product",
                                  product: p,
                                  categories: categories.data?.data || [],
              currency: store?.currency,
                                })
                              }
                            >
                              <Pencil size={16} />
                            </button>
                            {p.active && (
                              <button
                                className="icon-btn"
                                aria-label={`Archive ${p.name}`}
                                disabled={busy === `archive-${p.id}`}
                                onClick={() => archive(p)}
                              >
                                <EyeOff size={16} />
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination
                meta={products.data}
                page={productPage}
                setPage={setProductPage}
              />
            </>
          ) : (
            <Empty title="Nothing in this collection yet">
              Add a product or try a different search.
            </Empty>
          )}
        </section>
      )}
      {tab === "orders" && (
        <section className="panel table-panel">
          <div className="panel-title">
            <div>
              <h2>Orders, thoughtfully handled</h2>
              <p>Only orders belonging to your store appear here.</p>
            </div>
            <label className="sort-select">
              <select
                value={status}
                onChange={(e) => {
                  setStatus(e.target.value);
                  setOrderPage(1);
                }}
                aria-label="Filter order status"
              >
                <option value="">All statuses</option>
                {Object.entries(statusText).map(([key, label]) => (
                  <option key={key} value={key}>
                    {label}
                  </option>
                ))}
              </select>
            </label>
          </div>
          <ErrorBox error={orders.error} onRetry={orders.reload} />
          {orders.loading ? (
            <Loading />
          ) : orders.data?.data.length ? (
            <>
              <div className="table-scroll">
                <table className="data-table">
                  <thead>
                    <tr>
                      <th>Order</th>
                      <th>Placed</th>
                      <th>Total</th>
                      <th>Status</th>
                      <th>Next step</th>
                      <th />
                    </tr>
                  </thead>
                  <tbody>
                    {orders.data.data.map((o) => (
                      <tr key={o.id}>
                        <td>
                          <strong>{o.order_number}</strong>
                        </td>
                        <td>{day(o.created_at)}</td>
                        <td>{money(o.total)}</td>
                        <td>
                          <Badge status={o.status} />
                        </td>
                        <td>
                          {["pending", "paid", "processing"].includes(
                            o.status,
                          ) ? (
                            <select
                              className="table-select"
                              value=""
                              disabled={busy === `status-${o.id}`}
                              onChange={(e) => updateStatus(o, e.target.value)}
                              aria-label={`Update ${o.order_number}`}
                            >
                              <option value="">Update status…</option>
                              {o.status === "pending" && (
                                <>
                                  <option value="paid">Mark paid</option>
                                  <option value="processing">
                                    Start preparing
                                  </option>
                                  <option value="cancelled">
                                    Cancel & restock
                                  </option>
                                </>
                              )}
                              {o.status === "paid" && (
                                <option value="processing">
                                  Start preparing
                                </option>
                              )}
                              {o.status === "processing" && (
                                <option value="shipped">Mark shipped</option>
                              )}
                            </select>
                          ) : (
                            <span className="muted">No further action</span>
                          )}
                        </td>
                        <td>
                          <button
                            className="icon-btn"
                            aria-label={`View ${o.order_number}`}
                            disabled={busy === `view-${o.id}`}
                            onClick={() => viewOrder(o)}
                          >
                            <Eye size={18} />
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <Pagination
                meta={orders.data}
                page={orderPage}
                setPage={setOrderPage}
              />
            </>
          ) : (
            <Empty title="No orders here yet">
              Orders matching this status will appear here.
            </Empty>
          )}
        </section>
      )}
      {tab === "categories" && (
        <div className="category-workspace">
          <section className="panel">
            <div className="panel-title">
              <div>
                <h2>Give your collection a little structure.</h2>
                <p>Categories are private to your store.</p>
              </div>
            </div>
            <ErrorBox error={categories.error} onRetry={categories.reload} />
            {categories.loading ? (
              <Loading />
            ) : categories.data?.data.length ? (
              <div className="category-list">
                {categories.data.data.map((c) => (
                  <div key={c.id}>
                    <span className="mini-icon">
                      <Grid2X2 size={18} />
                    </span>
                    <div>
                      <strong>{c.name}</strong>
                      <small>{c.slug}</small>
                    </div>
                    <button
                      className="icon-btn"
                      aria-label={`Remove ${c.name}`}
                      onClick={() => removeCategory(c)}
                    >
                      <Trash2 size={16} />
                    </button>
                  </div>
                ))}
              </div>
            ) : (
              <Empty title="Every collection starts somewhere">
                Add your first category.
              </Empty>
            )}
          </section>
          <form className="panel new-category" onSubmit={addCategory}>
            <h2>A new category</h2>
            <p>Keep it simple and easy to find.</p>
            <ErrorBox error={categoryError} />
            <Field
              label="Category name"
              value={categoryName}
              onChange={(e) => setCategoryName(e.target.value)}
              required
              maxLength={100}
              placeholder="Desk essentials"
            />
            <Button
              type="submit"
              className="btn-dark full-width"
              busy={busy === "category"}
            >
              <Plus size={16} /> Create category
            </Button>
            <small>Categories with products cannot be removed.</small>
          </form>
        </div>
      )}
    </main>
  );
}
function LiveDashboard({ dashboard }) {
  const { summary, daily_sales, top_products, currency, from, to } = dashboard;
  return <>
    <p className="workspace-disclaimer">Sales period: {from} to {to} · {currency}</p>
    <div className="stats-grid">
      <StatCard label="Sales total" value={money(summary.sales_total, currency)} icon={ShoppingBag} note="Paid, fulfilled, shipped and delivered orders" />
      <StatCard label="All orders" value={summary.total_orders} icon={Package} note="Current store and period" />
      <StatCard label="Sales orders" value={summary.sales_orders} icon={Grid2X2} note="Excludes pending, cancelled and refunded orders" />
      <StatCard label="Average order value" value={money(summary.average_order_value, currency)} icon={CheckCircle2} note="Sales orders only" />
    </div>
    <div className="dashboard-grid">
      <section className="panel">
        <div className="panel-title"><h2>Daily sales</h2></div>
        <div className="table-scroll"><table className="data-table">
          <thead><tr><th>Date</th><th>Orders</th><th>Sales</th></tr></thead>
          <tbody>{daily_sales.map(d => <tr key={d.date}><td>{d.date}</td><td>{d.orders}</td><td>{money(d.sales_total, currency)}</td></tr>)}</tbody>
        </table></div>
        {!daily_sales.length && <p>No orders in this period.</p>}
      </section>
      <section className="panel">
        <div className="panel-title"><h2>Top products</h2></div>
        <div className="table-scroll"><table className="data-table">
          <thead><tr><th>Product</th><th>Units</th><th>Sales</th></tr></thead>
          <tbody>{top_products.map(p => <tr key={p.id}><td>{p.title}</td><td>{p.units_sold}</td><td>{money(p.product_sales, currency)}</td></tr>)}</tbody>
        </table></div>
        {!top_products.length && <p>No sales in this period.</p>}
      </section>
    </div>
  </>;
}
export function ProductForm({ product, categories, currency, onSuccess }) {
  const [form, setForm] = useState(
      product
        ? { ...product, category_id: product.category_id || "" }
        : {
            name: "",
            sku: "",
            description: "",
            price: "",
            stock: 0,
            category_id: "",
            active: true,
            image_key: "bag",
          },
    ),
    [busy, setBusy] = useState(false),
    [adjustment, setAdjustment] = useState(""),
    [fieldErrors, setFieldErrors] = useState({}),
    [error, setError] = useState(null);
  const set = (key, value) => setForm((f) => ({ ...f, [key]: value }));
  const submit = async (e) => {
    e.preventDefault();
    const nextErrors = {};
    if (!form.name.trim()) nextErrors.name = "Enter a product name.";
    if (!form.sku.trim()) nextErrors.sku = "Enter a SKU.";
    if (!DEMO_MODE && !String(form.category_id).trim()) nextErrors.category_id = "Enter a category.";
    const price = Number(form.price);
    if (!Number.isFinite(price) || price < 0)
      nextErrors.price = "Enter a valid non-negative price.";
    const stock = Number(form.stock);
    if (!Number.isInteger(stock) || stock < 0)
      nextErrors.stock = "Enter a whole-number stock quantity.";
    setFieldErrors(nextErrors);
    if (Object.keys(nextErrors).length) return;
    setBusy(true);
    setError(null);
    try {
      const body = {
        category_id: DEMO_MODE ? (form.category_id ? Number(form.category_id) : null) : String(form.category_id).trim(),
        name: form.name,
        sku: form.sku,
        description: form.description,
        price: form.price,
        stock: Number(form.stock),
        active: form.active,
        image_key: form.image_key,
        ...(product ? { version: product.version } : {}),
      };
      await (product
        ? merchantService.updateProduct(product.id, body)
        : merchantService.createProduct(body));
      onSuccess();
    } catch (e) {
      if (e.code === "version_conflict") {
        e.message =
          "This product changed elsewhere. Close the editor, refresh the collection, and try again.";
      }
      setError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <form className="product-form" onSubmit={submit}>
      <div className="product-form-fields">
        <ErrorBox error={error} />
        <Field
          label="Product name"
          value={form.name}
          error={fieldErrors.name}
          onChange={(e) => set("name", e.target.value)}
          required
          maxLength={DEMO_MODE ? 160 : 200}
        />
        <div className="form-grid">
          <Field
            label="SKU"
            value={form.sku}
            error={fieldErrors.sku}
            onChange={(e) => set("sku", e.target.value)}
            required
            maxLength={DEMO_MODE ? 80 : 40}
          />
          {!DEMO_MODE ? <Field label="Category" value={form.category_id} required maxLength={60}
            error={fieldErrors.category_id} onChange={e => set("category_id", e.target.value)} />
            : <Field label="Category">
            <select
              value={form.category_id}
              onChange={(e) => set("category_id", e.target.value)}
            >
              <option value="">No category</option>
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name}
                </option>
              ))}
            </select>
          </Field>}
        </div>
        {DEMO_MODE && <Field label="Description">
          <textarea
            rows={4}
            value={form.description}
            onChange={(e) => set("description", e.target.value)}
            maxLength={5000}
          />
        </Field>}
        <div className="form-grid">
          <Field
            label={`Price (${currency || (DEMO_MODE ? "ILS" : "store currency")})`}
            type="number"
            error={fieldErrors.price}
            min="0"
            step="0.01"
            value={form.price}
            onChange={(e) => set("price", e.target.value)}
            required
          />
          <Field
            label="Stock quantity"
            type="number"
            error={fieldErrors.stock}
            min="0"
            max={DEMO_MODE ? "999999" : "2147483647"}
            step="1"
            value={form.stock}
            disabled={!DEMO_MODE && Boolean(product)}
            onChange={(e) => set("stock", e.target.value)}
            required
          />
        </div>
        {!DEMO_MODE && product && <div>
          <Field label="Stock adjustment (+ add / − remove)" type="number" step="1"
            value={adjustment} onChange={e => setAdjustment(e.target.value)} />
          <Button type="button" className="btn-outline full-width" busy={busy}
            disabled={!Number.isInteger(Number(adjustment)) || Number(adjustment) === 0}
            onClick={async () => {
              setBusy(true); setError(null);
              try {
                await merchantService.updateStock(product.id, Number(adjustment));
                onSuccess();
              } catch (e) {
                setError(e);
                // On an uncertain response, refresh before manually retrying.
                setAdjustment("");
              } finally { setBusy(false); }
            }}>Apply stock adjustment only</Button>
          <p>Stock changes are applied separately from product details.</p>
        </div>}
        {(DEMO_MODE || product) && <label className="checkbox-field">
          <input
            type="checkbox"
            checked={form.active}
            onChange={(e) => set("active", e.target.checked)}
          />
          <span>Visible in the storefront</span>
        </label>}
        <Button type="submit" className="btn-dark full-width" busy={busy} disabled={!DEMO_MODE && Number(adjustment) !== 0}>
          {product ? "Save product" : "Add to your collection"}
          <Check size={17} />
        </Button>
      </div>
      <aside className="product-form-preview">
        <div className={`detail-art image-${form.image_key}`}>
          <Art kind={form.image_key} />
        </div>
        {DEMO_MODE && <Field label="Product illustration">
          <select
            value={form.image_key}
            onChange={(e) => set("image_key", e.target.value)}
          >
            {[
              "bag",
              "headphones",
              "chair",
              "lamp",
              "watch",
              "camera",
              "shoes",
              "speaker",
              "bottle",
              "keyboard",
            ].map((kind) => (
              <option key={kind} value={kind}>
                {kind[0].toUpperCase() + kind.slice(1)}
              </option>
            ))}
          </select>
        </Field>}
        <p>
          Handcrafted illustrations keep the catalog consistent. You can replace
          them with your own imagery in a future release.
        </p>
        {DEMO_MODE && product && (
          <small>
            Version {product.version} · Changes are checked for conflicts.
          </small>
        )}
      </aside>
    </form>
  );
}
