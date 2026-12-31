import React, { useEffect, useRef, useState, useCallback } from "react";
import {
  X,
  Check,
  CheckCircle2,
  ShieldCheck,
  Store,
  RefreshCw,
  AlertCircle,
  CircleHelp,
  Database,
} from "lucide-react";
import { Routes, Route, useLocation, useNavigate, useParams } from "react-router-dom";
import {
  Loading,
  Empty,
  ErrorBox,
  Button,
  Modal,
} from "./components/common/ui.jsx";
import { money, day } from "./utils/format.js";
import { EMPTY_CART } from "./utils/constants.js";
import { api, DEMO_MODE } from "./services/api.js";
import { storeService } from "./services/storeService.js";
import { productService } from "./services/productService.js";
import { orderService } from "./services/orderService.js";
import { AuthProvider, useAuth } from "./contexts/AuthContext.jsx";
import { CartProvider, useCart } from "./contexts/CartContext.jsx";
import { ProtectedRoute } from "./components/routing/ProtectedRoute.jsx";
import { SiteHeader } from "./components/layout/SiteHeader.jsx";
import { SiteFooter } from "./components/layout/SiteFooter.jsx";
import { ProductDetail } from "./components/marketplace/Product.jsx";
import { CartContent, CheckoutForm } from "./components/marketplace/Cart.jsx";
import { OrderDetail } from "./components/marketplace/OrderDetail.jsx";
import { AuthForm } from "./pages/auth/AuthForm.jsx";
import { MarketplacePage } from "./pages/shopper/MarketplacePage.jsx";
import { StoresPage } from "./pages/shopper/StoresPage.jsx";
import { OrdersPage } from "./pages/shopper/OrdersPage.jsx";
import { ProfilePage } from "./pages/shopper/ProfilePage.jsx";
import { MerchantPage, ProductForm } from "./pages/merchant/MerchantPage.jsx";
import { AdminPage, NewStoreForm } from "./pages/admin/AdminPage.jsx";

function StoreRoute({ stores, selectStore }) {
  const { slug } = useParams();
  const [notFound, setNotFound] = useState(false);
  useEffect(() => {
    const store = stores.find((item) => item.slug === slug);
    if (store) { selectStore(store); return; }
    if (DEMO_MODE) { setNotFound(true); return; }
    const controller = new AbortController();
    storeService.get(slug, { signal: controller.signal })
      .then(selectStore)
      .catch(e => { if (e.code !== "cancelled") setNotFound(true); });
    return () => controller.abort();
  }, [slug, stores, selectStore]);
  if (notFound) {
    return (
      <main className="container page">
        <Empty title="This store could not be found">
          The store may be unavailable or the link may be outdated.
        </Empty>
      </main>
    );
  }
  return (
    <main className="container page">
      <Loading label="Opening the store…" />
    </main>
  );
}

function AppContent() {
  const { pathname: view } = useLocation();
  const navigate = useNavigate();
  const { user, setUser, logout: signOut } = useAuth();
  const { cart, setCart, loading: cartLoading, error: cartError, reload: reloadCart, addItem, updateItem, clear } =
    useCart();
  const [storeMeta, setStoreMeta] = useState({
      current_page: 1,
      last_page: 1,
      total: 0,
    }),
    [storeBusy, setStoreBusy] = useState(false);
  const [boot, setBoot] = useState(true),
    [bootError, setBootError] = useState(null),
    [stores, setStores] = useState([]);
  const [chosenStore, setChosenStore] = useState(null),
    [categories, setCategories] = useState([]),
    [category, setCategory] = useState(""),
    [search, setSearch] = useState(""),
    [globalSearch, setGlobalSearch] = useState(false),
    [debounced, setDebounced] = useState(""),
    [sort, setSort] = useState("newest"),
    [page, setPage] = useState(1),
    [products, setProducts] = useState([]),
    [meta, setMeta] = useState({ total: 0, last_page: 1 }),
    [catalogLoading, setCatalogLoading] = useState(true),
    [catalogError, setCatalogError] = useState(null),
    [refresh, setRefresh] = useState(0);
  const selected = chosenStore || (!DEMO_MODE ? stores[0] || null : null);
  const setSelected = setChosenStore;
  const [modal, setModal] = useState(null),
    [toast, setToast] = useState(null),
    [busy, setBusy] = useState(""),
    [mobileMenu, setMobileMenu] = useState(false);
  const toastTimer = useRef(null),
    searchRef = useRef(null);
  const checkoutKeyName = user ? `marketsphere-checkout-${DEMO_MODE ? "demo" : import.meta.env.VITE_DATABASE_LABEL || "lab"}-${user.tenant_id ?? ""}-${user.store_id ?? ""}-${user.id}` : null;
  const pendingCheckout = !DEMO_MODE && checkoutKeyName && Boolean(sessionStorage.getItem(checkoutKeyName));
  const closeModal = useCallback(() => setModal(null), []);
  useEffect(() => {
    if (!user) setModal(current => ["cart", "checkout", "edit-product", "order"].includes(current?.type) ? null : current);
  }, [user]);
  const notify = (message, type = "success") => {
    setToast({ message, type });
    clearTimeout(toastTimer.current);
    toastTimer.current = setTimeout(() => setToast(null), 4800);
  };
  const loadBoot = () => {
    setBoot(true);
    setBootError(null);
    storeService
      .list(1)
      .then((result) => {
        setStores(result.data);
        setStoreMeta(result);
        if (!DEMO_MODE) setSelected(result.data[0] || null);
      })
      .catch(setBootError)
      .finally(() => setBoot(false));
  };
  useEffect(loadBoot, []);
  useEffect(() => {
    setMobileMenu(false);
    window.scrollTo({ top: 0, behavior: "instant" });
  }, [view]);
  useEffect(() => {
    const id = setTimeout(() => setDebounced(search), 260);
    return () => clearTimeout(id);
  }, [search]);
  useEffect(() => {
    setPage(1);
  }, [selected, category, debounced, sort, globalSearch]);
  useEffect(() => {
    if (!selected) {
      setCategories([]);
      return;
    }
    const controller = new AbortController();
    storeService
      .get(selected.slug, { signal: controller.signal })
      .then((r) => {
        setCategories(r.categories);
      })
      .catch((e) => {
        if (e.code !== "cancelled") notify(e.message, "error");
      });
    return () => {
      controller.abort();
    };
  }, [selected]);
  useEffect(() => {
    let ignore = false;
    setCatalogLoading(true);
    setCatalogError(null);
    const controller = new AbortController();
    productService
      .list(
        {
          page,
          sort,
          store_id: selected?.id,
          ...(!DEMO_MODE ? { store_slug: (selected || stores[0])?.slug } : {}),
          global_search: !DEMO_MODE && globalSearch && Boolean(debounced),
          category_id: category || undefined,
          q: debounced || undefined,
        },
        { signal: controller.signal },
      )
      .then((r) => {
        if (!ignore) {
        setProducts(r.data);
          setMeta(r);
        }
      })
      .catch((e) => {
        if (!ignore) setCatalogError(e);
      })
      .finally(() => {
        if (!ignore) setCatalogLoading(false);
      });
    return () => {
      ignore = true;
      controller.abort();
    };
  }, [selected, stores, category, debounced, sort, page, refresh, globalSearch]);
  const go = (path) => {
    if (view === path) {
      window.scrollTo({ top: 0, behavior: "smooth" });
    } else navigate(path);
  };
  const selectStore = (store) => {
    setSelected(store);
    setGlobalSearch(false);
    setCategory("");
    setSearch("");
    setPage(1);
    go("/");
    setTimeout(
      () =>
        document
          .getElementById("catalog")
          ?.scrollIntoView?.({ behavior: "smooth", block: "start" }),
      50,
    );
  };
  const handleAuth = async (authenticated) => {
    closeModal();
    notify(
      `Welcome${authenticated.name ? " back, " + authenticated.name.split(" ")[0] : ""}.`,
    );
    if (authenticated.role === "merchant") go("/merchant");
    else if (authenticated.role === "admin") go("/admin");
    else if (!DEMO_MODE && authenticated.role === "customer" && authenticated.store_slug) {
      try {
        const store = stores.find((item) => item.slug === authenticated.store_slug)
          || await storeService.get(authenticated.store_slug);
        selectStore(store);
      } catch {
        notify("Signed in. Please open your account's store from Our stores.", "error");
      }
    }
  };
  const logout = async () => {
    try {
      await signOut();
      setCart(EMPTY_CART);
      go("/");
      notify("You’ve signed out. See you soon.");
    } catch (e) {
      notify(e.message, "error");
    }
  };
  const addToCart = async (product, quantity = 1) => {
    if (!user) {
      setModal({
        type: "auth",
        message: "Sign in to save your favorites to your bag.",
      });
      return;
    }
    if (user.role !== "customer") {
      notify(
        "Use a customer account to shop. Your current account manages the platform.",
        "error",
      );
      return;
    }
    if (!DEMO_MODE && String(product.store?.id) !== String(user.store_id)) {
      notify("Sign in with a shopper account for this store to add its products.", "error");
      return;
    }
    if (pendingCheckout) {
      notify("Resolve your previous checkout from the bag before adding items.", "error");
      return;
    }
    if (cartLoading || busy) return;
    setBusy(`add-${product.id}`);
    try {
      await addItem(product.id, quantity);
      notify(`${product.name} added to your bag.`);
      if (modal?.type === "product") closeModal();
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const updateCart = async (id, quantity) => {
    if (pendingCheckout || busy) return;
    setBusy(`cart-${id}`);
    try {
      await updateItem(id, quantity);
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const clearCart = async () => {
    if (pendingCheckout || busy) return;
    setBusy("clear");
    try {
      await clear();
      notify("Your bag is clear.");
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const startCheckout = () => {
    setModal({ type: "checkout" });
  };
  const checkout = async (address) => {
    let result;
    const keyName = checkoutKeyName;
    // Persist before submitting; a lost response must reuse the same key.
    const requestKey = sessionStorage.getItem(keyName) || crypto.randomUUID();
    sessionStorage.setItem(keyName, requestKey);
    try {
      result = await orderService.checkout({
        request_key: requestKey,
        shipping_address: address,
        quote: cart.quote,
      });
    } catch (error) {
      if (error.code === "price_changed" || error.status === 409) {
        await reloadCart().catch(() => {});
      }
      // Explicit validation/stock rejection from the server means no order was
      // committed by this request. An uncertain network/busy response keeps its key.
      if (!DEMO_MODE && error.code !== "invalid_response" &&
          (error.status === 422 || (error.status === 409 &&
            ["Product unavailable or insufficient stock", "Insufficient stock"].includes(error.message)))) {
        sessionStorage.removeItem(keyName);
      }
      setRefresh(x => x + 1);
      throw error;
    }
    sessionStorage.removeItem(keyName);
    let remaining = null;
    try {
      remaining = await reloadCart();
    } catch {
      notify("Order saved. Cart refresh failed; reopen the bag before placing another order.", "error");
    }
    setRefresh((x) => x + 1);
    setModal({ type: "success", order: result.order,
      cartWarning: !DEMO_MODE && (result.cart_cleared === false || !remaining || remaining.items.length > 0) });
    return result;
  };
  const openCart = () => {
    if (!user)
      setModal({
        type: "auth",
        message: "Sign in to start your shopping bag.",
      });
    else if (user.role === "customer") setModal({ type: "cart" });
    else notify("Shopping bags are available to customer accounts.", "error");
  };
  const cancelOrder = async (order, callback) => {
    setBusy(`cancel-${order.id}`);
    try {
      const result = await orderService.cancel(order.id);
      notify("Order cancelled. The items are back in stock.");
      setRefresh((x) => x + 1);
      callback?.(result);
      if (modal?.type === "order") setModal({ type: "order", order: result });
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const customerView = async (order) => {
    setBusy(`view-${order.id}`);
    try {
      setModal({ type: "order", order: await orderService.get(order.id) });
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setBusy("");
    }
  };
  const moreStores = async () => {
    setStoreBusy(true);
    try {
      const result = await storeService.list(storeMeta.current_page + 1);
      setStores((previous) => [
        ...previous,
        ...result.data.filter((s) => !previous.some((old) => old.id === s.id)),
      ]);
      setStoreMeta(result);
    } catch (e) {
      notify(e.message, "error");
    } finally {
      setStoreBusy(false);
    }
  };

  return (
    <>
      <a className="skip-link" href="#main-content">
        Skip to main content
      </a>
      {DEMO_MODE && (
        <div className="demo-strip">
          <span>
            <i /> Interactive browser demo{" "}
            <span className="demo-description">
              · Sample data saved on this device
            </span>
          </span>
          <button onClick={() => setModal({ type: "demo" })}>
            About this preview <CircleHelp size={13} />
          </button>
        </div>
      )}
      <div className="announcement">
        <span>
          Independent stores. Considered essentials. One place to discover.
        </span>
        <span>Made for the everyday </span>
      </div>
      <SiteHeader
        setSelected={setSelected}
        setSearch={setSearch}
        setCategory={setCategory}
        go={go}
        view={view}
        user={user}
        setModal={setModal}
        searchRef={searchRef}
        openCart={openCart}
        cart={cart}
        mobileMenu={mobileMenu}
        setMobileMenu={setMobileMenu}
      />
      <div id="main-content" tabIndex={-1}>
        {boot ? (
          <Loading />
        ) : bootError ? (
          <main className="container page">
            <ErrorBox error={bootError} onRetry={loadBoot} />
            <Empty title="Your marketplace is almost ready">
              The frontend is ready. Connect the API server to load stores,
              products and your account.
            </Empty>
          </main>
        ) : (
          <Routes>
            <Route
              path="/"
              element={
                <MarketplacePage
                  selected={selected}
                  stores={stores}
                  storeMeta={storeMeta}
                  selectStore={selectStore}
                  go={go}
                  meta={meta}
                  category={category}
                  setCategory={setCategory}
                  setSelected={setSelected}
                  search={search}
                  setSearch={setSearch}
                  globalSearch={globalSearch}
                  setGlobalSearch={setGlobalSearch}
                  searchRef={searchRef}
                  sort={sort}
                  setSort={setSort}
                  categories={categories}
                  catalogError={catalogError}
                  setRefresh={setRefresh}
                  catalogLoading={catalogLoading}
                  page={page}
                  products={products}
                  busy={busy}
                  setModal={setModal}
                  addToCart={addToCart}
                  setPage={setPage}
                />
              }
            />
            <Route
              path="/stores"
              element={
                <StoresPage
                  stores={stores}
                  selectStore={selectStore}
                  storeMeta={storeMeta}
                  storeBusy={storeBusy}
                  moreStores={moreStores}
                />
              }
            />
            <Route
              path="/stores/:slug"
              element={
                <StoreRoute
                  stores={stores}
                  selectStore={selectStore}
                />
              }
            />
            <Route
              path="/orders"
              element={
                <ProtectedRoute
                  allowedRoles={["customer"]}
                  onSignIn={() => setModal({ type: "auth" })}
                  title="Sign in to see your orders"
                >
                  <OrdersPage
                    user={user}
                    onSignIn={() => setModal({ type: "auth" })}
                    onShop={() => go("/")}
                    onView={customerView}
                    onCancel={cancelOrder}
                    busy={busy}
                    refresh={refresh}
                  />
                </ProtectedRoute>
              }
            />
            <Route
              path="/profile"
              element={
                <ProtectedRoute
                  allowedRoles={["customer", "merchant", "admin"]}
                  onSignIn={() => setModal({ type: "auth" })}
                  title="Make yourself at home"
                >
                  <ProfilePage
                    user={user}
                    setUser={setUser}
                    onSignIn={() => setModal({ type: "auth" })}
                    onLogout={logout}
                    notify={notify}
                    go={go}
                  />
                </ProtectedRoute>
              }
            />
            <Route
              path="/merchant"
              element={
                <ProtectedRoute
                  allowedRoles={["merchant"]}
                  onSignIn={() => setModal({ type: "auth" })}
                  title="Sign in to the store workspace"
                >
                  <MerchantPage
                    user={user}
                    notify={notify}
                    onSignIn={() => setModal({ type: "auth" })}
                    openModal={setModal}
                    refresh={refresh}
                    changed={() => setRefresh((x) => x + 1)}
                  />
                </ProtectedRoute>
              }
            />
            <Route
              path="/admin"
              element={
                <ProtectedRoute
                  allowedRoles={["admin"]}
                  onSignIn={() => setModal({ type: "auth" })}
                  title="Sign in to platform operations"
                >
                  <AdminPage
                    user={user}
                    notify={notify}
                    onSignIn={() => setModal({ type: "auth" })}
                    openModal={setModal}
                    refresh={refresh}
                    changed={() => {
                      setRefresh((x) => x + 1);
                      storeService.list(1).then((r) => setStores(r.data));
                    }}
                  />
                </ProtectedRoute>
              }
            />
            <Route
              path="*"
              element={
                <main className="container page">
                  <Empty
                    title="This page took a different path."
                    action={
                      <Button className="btn-dark" onClick={() => go("/")}>
                        Back to discovering
                      </Button>
                    }
                  >
                    Let’s bring you back to the marketplace.
                  </Empty>
                </main>
              }
            />
          </Routes>
        )}
      </div>
      <SiteFooter
        go={go}
        setSelected={setSelected}
        setCategory={setCategory}
        setSearch={setSearch}
        user={user}
        setModal={setModal}
        openCart={openCart}
      />
      {toast && (
        <div
          className={`toast ${toast.type === "error" ? "toast-error" : ""}`}
          role={toast.type === "error" ? "alert" : "status"}
          aria-live={toast.type === "error" ? "assertive" : "polite"}
        >
          {toast.type === "error" ? (
            <AlertCircle size={20} />
          ) : (
            <CheckCircle2 size={20} />
          )}
          <span>{toast.message}</span>
          <button
            aria-label="Dismiss notification"
            onClick={() => setToast(null)}
          >
            <X size={16} />
          </button>
        </div>
      )}
      {modal?.type === "auth" && (
        <Modal
          title="Your corner of MarketSphere"
          subtitle={modal.message || "A few good finds are waiting for you."}
          onClose={closeModal}
        >
          <AuthForm onSuccess={handleAuth} stores={stores} selected={selected || stores[0]} />
        </Modal>
      )}
      {modal?.type === "product" && (
        <Modal
          title="A closer look"
          subtitle={modal.product.store?.name}
          wide
          onClose={closeModal}
        >
          <ProductDetail
            product={modal.product}
            add={addToCart}
            busy={busy === `add-${modal.product.id}`}
          />
        </Modal>
      )}
      {modal?.type === "cart" && (
        <Modal
          title="Your shopping bag"
          subtitle={
            cart.store
              ? `A few good things from ${cart.store.name}`
              : "Make room for something good."
          }
          drawer
          onClose={closeModal}
        >
          {cartLoading ? <Loading label="Loading your bag…" /> : cartError
            ? <ErrorBox error={cartError} onRetry={() => reloadCart().catch(e => notify(e.message, "error"))} />
            : <CartContent
            cart={cart}
            busy={busy}
            update={updateCart}
            clear={clearCart}
            checkout={startCheckout}
            pendingCheckout={pendingCheckout}
            shop={closeModal}
          />}
        </Modal>
      )}
      {modal?.type === "checkout" && (
        <Modal
          title="Make it yours"
          subtitle="A few details and you’re all set."
          wide
          onClose={closeModal}
        >
          <CheckoutForm user={user} cart={cart} submit={checkout} pendingCheckout={pendingCheckout} />
        </Modal>
      )}
      {modal?.type === "success" && (
        <Modal title={DEMO_MODE ? "Your next good thing is on its way" : "Order created"} onClose={closeModal}>
          <div className="success-content">
            <div className="success-circle">
              <Check size={38} />
            </div>
            <span className="eyebrow">ORDER PLACED</span>
            <h2>Thank you, {user?.name.split(" ")[0]}.</h2>
            <p>
              Your order <strong>{modal.order.order_number}</strong> has been
              placed with{" "}
              {modal.order.store?.name || cart.store?.name || "the store"}.
            </p>
            <div className="summary-line">
              <span>{DEMO_MODE ? "Pay on delivery" : "Order total"}</span>
              <strong>{money(modal.order.total, modal.order.currency)}</strong>
            </div>
            {!DEMO_MODE && <p className="demo-note">Order status: {modal.order.status}. No online payment or delivery processed.</p>}
            {modal.cartWarning && <p role="alert">Order saved. Some cart items may remain. Check your bag before submitting another order.</p>}
            {DEMO_MODE && (
              <p className="demo-note">
                Demo order only. No goods will be shipped and no payment is
                taken.
              </p>
            )}
            <Button
              className="btn-dark full-width"
              onClick={() => {
                closeModal();
                go("/orders");
              }}
            >
              Track your order{" "}
            </Button>
          </div>
        </Modal>
      )}
      {modal?.type === "order" && (
        <Modal
          title={modal.order.order_number}
          subtitle={`Placed ${day(modal.order.created_at)}`}
          wide
          onClose={closeModal}
        >
          <OrderDetail order={modal.order} onCancel={cancelOrder} busy={busy} />
        </Modal>
      )}
      {modal?.type === "edit-product" && (
        <Modal
          title={
            modal.product ? "Edit your product" : "Something new for your store"
          }
          subtitle="Changes apply only to your own store."
          wide
          onClose={closeModal}
        >
          <ProductForm
            product={modal.product}
            categories={modal.categories}
            currency={modal.currency}
            onSuccess={() => {
              closeModal();
              setRefresh((x) => x + 1);
              notify("Product saved. Your collection is up to date.");
            }}
          />
        </Modal>
      )}
      {modal?.type === "new-store" && (
        <Modal
          title="Welcome an independent store"
          subtitle="Create a store and its merchant account together."
          onClose={closeModal}
        >
          <NewStoreForm
            onSuccess={() => {
              closeModal();
              setRefresh((x) => x + 1);
              storeService.list(1).then((r) => setStores(r.data));
              notify("Store and merchant account created.");
            }}
          />
        </Modal>
      )}
      {modal?.type === "merchant-order" && (
        <Modal
          title={modal.order.order_number}
          subtitle="Order details for your store"
          wide
          onClose={closeModal}
        >
          <OrderDetail order={modal.order} />
        </Modal>
      )}
      {DEMO_MODE && modal?.type === "demo" && (
        <Modal title="A working preview, clearly labeled" onClose={closeModal}>
          <div className="modal-body">
            <p className="lead">
              Explore the complete shopping experience with sample data saved in
              this browser.
            </p>
            <div className="info-list">
              <div>
                <CheckCircle2 />
                <p>
                  Browse stores, place test orders and manage a store. Changes
                  stay on this device.
                </p>
              </div>
              <div>
                <Database />
                <p>
                  This preview is not connected to MySQL or Redis. It does not
                  demonstrate server performance, backups or a 50-million-row
                  dataset.
                </p>
              </div>
              <div>
                <ShieldCheck />
                <p>
                  Use test details only. No real payments, deliveries or emails
                  are sent.
                </p>
              </div>
            </div>
            <div className="demo-credentials">
              <strong>Try a different perspective</strong>
              <p>Customer · Store owner · Administrator</p>
              <span>
                Choose a demo account on the sign-in screen.
                <br />
                Password: <code>DemoPass123!</code>
              </span>
            </div>
            <Button
              className="btn-outline full-width"
              onClick={() => setModal({ type: "reset-confirm" })}
            >
              <RefreshCw size={16} /> Reset demo data
            </Button>
          </div>
        </Modal>
      )}
      {DEMO_MODE && modal?.type === "reset-confirm" && (
        <Modal title="Start the demo fresh?" onClose={closeModal}>
          <div className="modal-body">
            <p>
              This clears demo orders, product changes, new accounts and your
              session from this browser, then restores the sample catalog.
            </p>
            <div className="form-actions">
              <Button className="btn-outline" onClick={closeModal}>
                Keep exploring
              </Button>
              <Button className="btn-dark" onClick={() => api.reset()}>
                Reset demo
              </Button>
            </div>
          </div>
        </Modal>
      )}
    </>
  );
}

export default function App() {
  return (
    <AuthProvider>
      <CartProvider>
        <AppContent />
      </CartProvider>
    </AuthProvider>
  );
}
