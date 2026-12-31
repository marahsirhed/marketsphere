import seed from "./demo_catalog.json";
const STORAGE = "marketsphere-demo-v1";
const SESSION = "marketsphere-demo-session";
const COPY = (value) => JSON.parse(JSON.stringify(value));
const error = (message, status = 422, code) =>
  Object.assign(new Error(message), { status, code });
const money = (cents) => (cents / 100).toFixed(2);
const cents = (value) => Math.round(Number(value) * 100);
const now = () => new Date().toISOString();
function initial() {
  const products = COPY(seed.products);
  const orders = (seed.sample_orders || []).map((o) => {
    const p = products.find((p) => p.id === o.product_id);
    const total = money(cents(p.price) * o.quantity);
    const date = new Date(seed.anchor_at.replace(" ", "T") + "Z");
    date.setUTCDate(date.getUTCDate() - o.days_ago);
    return {
      id: o.id,
      store_id: o.store_id,
      customer_id: o.customer_id,
      order_number: `MS-${String(o.id).padStart(6, "0")}`,
      request_key: `seed-${o.id}`,
      status: o.status,
      subtotal: total,
      total,
      shipping_address: {
        full_name: "Demo Customer",
        phone: "050 000 0000",
        city: "Sample City",
        address_line: "12 Sample Street",
      },
      created_at: date.toISOString(),
      items: [
        {
          id: o.id,
          store_id: o.store_id,
          product_id: p.id,
          product_name: p.name,
          quantity: o.quantity,
          unit_price: p.price,
          line_total: total,
        },
      ],
      payment: {
        method: "cash_on_delivery",
        status:
          o.status === "paid"
            ? "paid"
            : o.status === "cancelled"
              ? "cancelled"
              : "pending",
        amount: total,
      },
    };
  });
  return {
    stores: COPY(seed.stores),
    categories: COPY(seed.categories),
    products,
    users: COPY(seed.users).map((u) => ({ ...u, active: true, demo: true })),
    carts: {},
    orders,
    events: orders.map((o) => ({
      event_name: "order.created",
      occurred_at: o.created_at,
      store_id: o.store_id,
    })),
    replays: {},
  };
}
function load() {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE));
    if (saved?.stores && saved?.products) return saved;
  } catch {}
  const state = initial();
  localStorage.setItem(STORAGE, JSON.stringify(state));
  return state;
}
function save(state) {
  try {
    localStorage.setItem(STORAGE, JSON.stringify(state));
  } catch {
    throw error(
      "Browser storage is full or unavailable. Export anything you need, then reset the demo.",
      503,
    );
  }
}
function current(state) {
  const id = Number(localStorage.getItem(SESSION));
  return state.users.find((u) => u.id === id && u.active) || null;
}
function dto(user) {
  if (!user) return null;
  const { password_hash, demo, ...safe } = user;
  return safe;
}
function requireUser(state, role) {
  const u = current(state);
  if (!u) throw error("Please sign in to continue.", 401);
  if (role && u.role !== role)
    throw error("This action is not available for your account.", 403);
  return u;
}
function pagination(data, params) {
  const page = Math.max(1, Number(params.get("page")) || 1),
    per = 12;
  return {
    data: data.slice((page - 1) * per, page * per),
    current_page: page,
    last_page: Math.max(1, Math.ceil(data.length / per)),
    per_page: per,
    total: data.length,
  };
}
function decorate(state, product) {
  return {
    ...product,
    store: state.stores.find((s) => s.id === product.store_id),
    category:
      state.categories.find((c) => c.id === product.category_id) || null,
  };
}
function cartFor(state, user) {
  const raw = state.carts[user.id] || [];
  const items = raw.map((item) => {
    const product = state.products.find((p) => p.id === item.product_id);
    return {
      product: decorate(state, product),
      quantity: item.quantity,
      line_total: money(cents(product.price) * item.quantity),
    };
  });
  const total = items.reduce((sum, item) => sum + cents(item.line_total), 0);
  const quote =
    "demo:" +
    btoa(
      JSON.stringify(
        items
          .map((i) => [
            i.product.store_id,
            i.product.id,
            i.quantity,
            cents(i.product.price),
          ])
          .sort((a, b) => a[1] - b[1]),
      ),
    );
  return {
    quote,
    store: items.length
      ? state.stores.find((s) => s.id === items[0].product.store_id)
      : null,
    items,
    subtotal: money(total),
    total: money(total),
    item_count: items.reduce((sum, item) => sum + item.quantity, 0),
  };
}
function visible(state, p) {
  return (
    p.active &&
    state.stores.some((s) => s.id === p.store_id && s.status === "active")
  );
}
function positiveInt(n, min = 0, max = 999999) {
  const v = Number(n);
  if (!Number.isInteger(v) || v < min || v > max)
    throw error(`Enter a whole number between ${min} and ${max}.`);
  return v;
}
function orderDto(state, order) {
  return { ...order, store: state.stores.find((s) => s.id === order.store_id) };
}
async function hash(text) {
  const bytes = await crypto.subtle.digest(
    "SHA-256",
    new TextEncoder().encode(text),
  );
  return Array.from(new Uint8Array(bytes))
    .map((x) => x.toString(16).padStart(2, "0"))
    .join("");
}
function cancel(state, order) {
  if (order.status === "cancelled") return order;
  if (order.status !== "pending")
    throw error("Only pending orders can be cancelled.", 409);
  for (const item of [...order.items].sort(
    (a, b) => a.product_id - b.product_id,
  )) {
    const p = state.products.find((p) => p.id === item.product_id);
    p.stock += item.quantity;
    p.version++;
  }
  order.status = "cancelled";
  order.payment.status = "cancelled";
  state.events.push({
    event_name: "order.cancelled",
    occurred_at: now(),
    store_id: order.store_id,
  });
  return order;
}
function productInput(state, user, body, previous) {
  const name = String(body.name || "").trim(),
    sku = String(body.sku || "").trim();
  if (!name || !sku) throw error("Product name and SKU are required.");
  if (
    state.products.some(
      (p) =>
        p.store_id === user.store_id && p.sku === sku && p.id !== previous?.id,
    )
  )
    throw error("That SKU is already used in your store.");
  const price = Number(body.price);
  if (!Number.isFinite(price) || price < 0)
    throw error("Enter a valid non-negative price.");
  const category = body.category_id ? Number(body.category_id) : null;
  if (
    category &&
    !state.categories.some(
      (c) => c.id === category && c.store_id === user.store_id,
    )
  )
    throw error("Choose a category in your own store.", 403);
  return {
    store_id: user.store_id,
    category_id: category,
    sku,
    name,
    description: String(body.description || ""),
    price: price.toFixed(2),
    stock: positiveInt(body.stock),
    active: body.active !== false,
    image_key: body.image_key || "bag",
    version: (previous?.version || 0) + 1,
  };
}
async function handle(path, method, body = {}) {
  const url = new URL(path, "https://demo.local"),
    route = url.pathname,
    params = url.searchParams,
    state = load();
  let result,
    changed = false;
  if (route === "/csrf")
    return { csrf_token: "local-demo", user: dto(current(state)) };
  if (route === "/auth/me") return { user: dto(requireUser(state)) };
  if (route === "/auth/login" && method === "POST") {
    const u = state.users.find(
      (u) => u.email.toLowerCase() === String(body.email).toLowerCase(),
    );
    const valid =
      u &&
      (u.demo
        ? body.password === "DemoPass123!"
        : u.password_hash === (await hash(body.password || "")));
    if (!valid || !u.active)
      throw error("These sign-in details do not match an active account.", 422);
    localStorage.setItem(SESSION, String(u.id));
    return { user: dto(u), csrf_token: "local-demo" };
  }
  if (route === "/auth/register" && method === "POST") {
    if (
      !String(body.name || "").trim() ||
      !/^\S+@\S+\.\S+$/.test(body.email || "")
    )
      throw error("Enter your name and a valid email address.");
    if (
      (body.password || "").length < 8 ||
      body.password !== body.password_confirmation
    )
      throw error("Use at least 8 characters and confirm the same password.");
    if (
      state.users.some(
        (u) => u.email.toLowerCase() === body.email.toLowerCase(),
      )
    )
      throw error("That email is already registered.");
    const u = {
      id: Math.max(...state.users.map((u) => u.id)) + 1,
      name: body.name.trim(),
      email: body.email.toLowerCase(),
      password_hash: await hash(body.password),
      role: "customer",
      store_id: null,
      active: true,
    };
    state.users.push(u);
    save(state);
    localStorage.setItem(SESSION, String(u.id));
    return { user: dto(u), csrf_token: "local-demo" };
  }
  if (route === "/auth/logout" && method === "POST") {
    localStorage.removeItem(SESSION);
    return { message: "Signed out.", csrf_token: "local-demo" };
  }
  if (route === "/stores")
    return pagination(
      state.stores
        .filter((s) => s.status === "active")
        .map((s) => ({
          ...s,
          products_count: state.products.filter(
            (p) => p.store_id === s.id && p.active,
          ).length,
        })),
      params,
    );
  const storeProductsMatch = route.match(/^\/stores\/([^/]+)\/products(?:\/(\d+))?$/);
  if (storeProductsMatch) {
    const slug = storeProductsMatch[1],
      productId = storeProductsMatch[2]
        ? Number(storeProductsMatch[2])
        : null,
      store = state.stores.find(
        (item) => item.slug === slug && item.status === "active",
      );
    if (!store) throw error("This store is unavailable.", 404);
    if (productId) {
      const product = state.products.find(
        (item) =>
          item.id === productId &&
          item.store_id === store.id &&
          visible(state, item),
      );
      if (!product) throw error("This product is unavailable.", 404);
      return decorate(state, product);
    }
    let list = state.products.filter(
      (item) => item.store_id === store.id && visible(state, item),
    );
    const q = (params.get("q") || "").toLowerCase().trim();
    if (q)
      list = list.filter((item) =>
        `${item.name} ${item.description}`.toLowerCase().includes(q),
      );
    if (params.get("category_id"))
      list = list.filter(
        (item) => item.category_id === Number(params.get("category_id")),
      );
    list.sort(
      params.get("sort") === "price_asc"
        ? (a, b) => cents(a.price) - cents(b.price)
        : params.get("sort") === "price_desc"
          ? (a, b) => cents(b.price) - cents(a.price)
          : (a, b) => b.id - a.id,
    );
    return pagination(list.map((item) => decorate(state, item)), params);
  }
  if (/^\/stores\/[^/]+$/.test(route)) {
    const store = state.stores.find(
      (s) => s.slug === route.split("/").pop() && s.status === "active",
    );
    if (!store) throw error("This store is unavailable.", 404);
    return {
      store,
      categories: state.categories.filter((c) => c.store_id === store.id),
    };
  }
  if (route === "/products") {
    let list = state.products.filter((p) => visible(state, p));
    if (params.get("store_id"))
      list = list.filter((p) => p.store_id === Number(params.get("store_id")));
    if (params.get("category_id"))
      list = list.filter(
        (p) => p.category_id === Number(params.get("category_id")),
      );
    const q = (params.get("q") || "").toLowerCase().trim();
    if (q)
      list = list.filter((p) =>
        `${p.name} ${p.description}`.toLowerCase().includes(q),
      );
    list.sort(
      params.get("sort") === "price_asc"
        ? (a, b) => cents(a.price) - cents(b.price)
        : params.get("sort") === "price_desc"
          ? (a, b) => cents(b.price) - cents(a.price)
          : (a, b) => b.id - a.id,
    );
    return pagination(
      list.map((p) => decorate(state, p)),
      params,
    );
  }
  if (/^\/products\/\d+$/.test(route)) {
    const p = state.products.find(
      (p) => p.id === Number(route.split("/").pop()) && visible(state, p),
    );
    if (!p) throw error("This product is unavailable.", 404);
    return decorate(state, p);
  }
  if (route === "/cart" && method === "GET")
    return cartFor(state, requireUser(state, "customer"));
  if (route === "/cart/items" && method === "GET")
    return cartFor(state, requireUser(state, "customer"));
  if (route === "/cart" && method === "DELETE") {
    const u = requireUser(state, "customer");
    state.carts[u.id] = [];
    save(state);
    return cartFor(state, u);
  }
  if (route === "/cart/items" && method === "POST") {
    const u = requireUser(state, "customer"),
      p = state.products.find(
        (p) => p.id === Number(body.product_id) && visible(state, p),
      );
    if (!p) throw error("This product is unavailable.", 404);
    const cart = state.carts[u.id] || [];
    if (
      cart.length &&
      state.products.find((x) => x.id === cart[0].product_id).store_id !==
        p.store_id
    )
      throw error(
        "Your bag contains items from another store. Finish that order or clear your bag to switch stores.",
        409,
        "cart_store_conflict",
      );
    const item = cart.find((i) => i.product_id === p.id),
      quantity = (item?.quantity || 0) + positiveInt(body.quantity, 1, 99);
    if (quantity > p.stock || quantity > 99)
      throw error(
        `Only ${p.stock} units are available.`,
        409,
        "stock_unavailable",
      );
    if (item) item.quantity = quantity;
    else cart.push({ product_id: p.id, quantity });
    state.carts[u.id] = cart;
    save(state);
    return cartFor(state, u);
  }
  if (/^\/cart\/items\/\d+$/.test(route) && method === "PATCH") {
    const u = requireUser(state, "customer"),
      id = Number(route.split("/").pop()),
      quantity = positiveInt(body.quantity, 0, 99),
      p = state.products.find((p) => p.id === id),
      cart = state.carts[u.id] || [],
      item = cart.find((i) => i.product_id === id);
    if (!item) throw error("Item not found in your bag.", 404);
    if (quantity > p.stock)
      throw error(`Only ${p.stock} units are available.`, 409);
    state.carts[u.id] = quantity
      ? cart.map((i) => (i.product_id === id ? { ...i, quantity } : i))
      : cart.filter((i) => i.product_id !== id);
    save(state);
    return cartFor(state, u);
  }
  if (/^\/cart\/items\/\d+$/.test(route) && method === "DELETE") {
    const u = requireUser(state, "customer"),
      id = Number(route.split("/").pop()),
      cart = state.carts[u.id] || [],
      item = cart.find((entry) => entry.product_id === id);
    if (!item) throw error("Item not found in your bag.", 404);
    state.carts[u.id] = cart.filter((entry) => entry.product_id !== id);
    save(state);
    return cartFor(state, u);
  }
  if (route === "/checkout" && method === "POST") {
    const u = requireUser(state, "customer"),
      address = body.shipping_address || {},
      key = String(body.request_key || "");
    if (!key || key.length > 100)
      throw error("A valid checkout reference is required.");
    for (const field of ["full_name", "phone", "city", "address_line"])
      if (!String(address[field] || "").trim())
        throw error("Complete all delivery address fields.");
    const replayKey = `${u.id}:${key}`,
      replayed = state.replays[replayKey];
    if (replayed) {
      const order = state.orders.find((o) => o.id === replayed);
      if (
        JSON.stringify(order.shipping_address) !== JSON.stringify(address) ||
        order.intent_quote !== body.quote
      )
        throw error(
          "This checkout reference was already used with different delivery details or bag contents.",
          409,
          "idempotency_conflict",
        );
      return { order: orderDto(state, order), replayed: true };
    }
    const cart = cartFor(state, u);
    if (!cart.items.length) throw error("Your bag is empty.", 422);
    if (body.quote !== cart.quote)
      throw error(
        "Prices or quantities have changed. Review your updated bag and confirm again.",
        409,
        "price_changed",
      );
    let total = 0;
    const items = [...cart.items]
      .sort((a, b) => a.product.id - b.product.id)
      .map(({ product, quantity }, i) => {
        const p = state.products.find((p) => p.id === product.id);
        if (!visible(state, p) || p.stock < quantity)
          throw error(
            `${p.name} no longer has enough stock. Please review your bag.`,
            409,
            "stock_unavailable",
          );
        p.stock -= quantity;
        p.version++;
        const amount = cents(p.price) * quantity;
        total += amount;
        return {
          id: i + 1,
          store_id: p.store_id,
          product_id: p.id,
          product_name: p.name,
          quantity,
          unit_price: p.price,
          line_total: money(amount),
        };
      });
    const id = (state.orders.at(-1)?.id || 0) + 1;
    const order = {
      id,
      store_id: cart.store.id,
      customer_id: u.id,
      order_number: `MS-${String(id).padStart(6, "0")}`,
      request_key: key,
      intent_quote: body.quote,
      status: "pending",
      subtotal: money(total),
      total: money(total),
      shipping_address: address,
      created_at: now(),
      items,
      payment: {
        method: "cash_on_delivery",
        status: "pending",
        amount: money(total),
      },
    };
    state.orders.push(order);
    state.replays[replayKey] = id;
    state.carts[u.id] = [];
    state.events.push({
      event_name: "order.created",
      occurred_at: now(),
      store_id: order.store_id,
    });
    save(state);
    return { order: orderDto(state, order), replayed: false };
  }
  if (route === "/orders") {
    const u = requireUser(state, "customer");
    return pagination(
      state.orders
        .filter((o) => o.customer_id === u.id)
        .reverse()
        .map((o) => orderDto(state, o)),
      params,
    );
  }
  if (/^\/orders\/\d+(\/cancel)?$/.test(route)) {
    const u = requireUser(state, "customer"),
      id = Number(route.split("/")[2]),
      order = state.orders.find((o) => o.id === id && o.customer_id === u.id);
    if (!order) throw error("Order not found.", 404);
    if (method === "POST" && route.endsWith("/cancel")) {
      cancel(state, order);
      save(state);
    }
    return orderDto(state, order);
  }
  if (route === "/profile" && method === "PATCH") {
    const u = requireUser(state);
    if (!body.name?.trim()) throw error("Your name is required.");
    if (
      body.email &&
      state.users.some((x) => x.id !== u.id && x.email === body.email)
    )
      throw error("That email is already registered.");
    if (body.password) {
      if (
        body.password.length < 8 ||
        body.password !== body.password_confirmation
      )
        throw error("Passwords must match and contain at least 8 characters.");
      u.password_hash = await hash(body.password);
      u.demo = false;
    }
    u.name = body.name.trim();
    if (body.email) u.email = body.email;
    save(state);
    return { user: dto(u) };
  }
  if (route.startsWith("/merchant/")) {
    const u = requireUser(state, "merchant"),
      store = state.stores.find((s) => s.id === u.store_id),
      ownProducts = state.products.filter((p) => p.store_id === u.store_id),
      ownOrders = state.orders.filter((o) => o.store_id === u.store_id);
    if (route === "/merchant/store")
      return { store };
    if (route === "/merchant/dashboard") {
      const days = Math.min(365, Math.max(1, Number(params.get("days")) || 30)),
        since = new Date();
      since.setHours(0, 0, 0, 0);
      since.setDate(since.getDate() - days + 1);
      const recent = ownOrders.filter((o) => new Date(o.created_at) >= since),
        orders = recent.filter((o) => o.status !== "cancelled");
      return {
        store,
        stats: {
          orders: recent.length,
          total_sales: money(orders.reduce((s, o) => s + cents(o.total), 0)),
          products: ownProducts.length,
          low_stock: ownProducts.filter((p) => p.active && p.stock <= 5).length,
        },
        sales: [],
        recent_orders: [...recent]
          .sort((a, b) => new Date(b.created_at) - new Date(a.created_at))
          .slice(0, 6)
          .map((o) => orderDto(state, o)),
        low_stock_products: ownProducts
          .filter((p) => p.active && p.stock <= 5)
          .map((p) => decorate(state, p)),
      };
    }
    if (route === "/merchant/products" && method === "GET") {
      const q = (params.get("q") || "").toLowerCase();
      return pagination(
        ownProducts
          .filter((p) => p.name.toLowerCase().includes(q))
          .map((p) => decorate(state, p)),
        params,
      );
    }
    if (route === "/merchant/products" && method === "POST") {
      const product = {
        id: Math.max(...state.products.map((p) => p.id), 0) + 1,
        ...productInput(state, u, body),
      };
      state.products.push(product);
      save(state);
      return decorate(state, product);
    }
    if (/^\/merchant\/products\/\d+$/.test(route)) {
      const p = ownProducts.find(
        (p) => p.id === Number(route.split("/").pop()),
      );
      if (!p) throw error("Product not found in your store.", 404);
      if (method === "PATCH") {
        if (Number(body.version) !== p.version)
          throw error(
            "This product was changed elsewhere. Close the editor, refresh and try again.",
            409,
            "version_conflict",
          );
        Object.assign(p, productInput(state, u, body, p));
      }
      if (method === "DELETE") {
        p.active = false;
        p.version++;
      }
      save(state);
      return method === "DELETE"
        ? { message: "Product archived." }
        : decorate(state, p);
    }
    const stockMatch = route.match(/^\/merchant\/products\/(\d+)\/stock$/);
    if (stockMatch && method === "PATCH") {
      const id = Number(stockMatch[1]),
        p = ownProducts.find((item) => item.id === id);
      if (!p) throw error("Product not found in your store.", 404);
      const stock = positiveInt(body.stock, 0, 999999);
      p.stock = stock;
      p.version++;
      save(state);
      return decorate(state, p);
    }
    if (route === "/merchant/categories") {
      if (method === "GET")
        return {
          data: state.categories.filter((c) => c.store_id === u.store_id),
        };
      if (method === "POST") {
        const name = String(body.name || "").trim(),
          slug = String(
            body.slug || name.toLowerCase().replace(/[^a-z0-9]+/g, "-"),
          );
        if (!name) throw error("Category name is required.");
        if (
          state.categories.some(
            (c) => c.store_id === u.store_id && c.slug === slug,
          )
        )
          throw error("That category already exists.");
        const category = {
          id: Math.max(...state.categories.map((c) => c.id), 0) + 1,
          store_id: u.store_id,
          name,
          slug,
        };
        state.categories.push(category);
        save(state);
        return category;
      }
    }
    if (/^\/merchant\/categories\/\d+$/.test(route) && method === "DELETE") {
      const id = Number(route.split("/").pop()),
        category = state.categories.find(
          (c) => c.id === id && c.store_id === u.store_id,
        );
      if (!category) throw error("Category not found.", 404);
      if (ownProducts.some((p) => p.category_id === id))
        throw error(
          "This category still has products. Move them before removing it.",
          409,
        );
      state.categories = state.categories.filter((c) => c.id !== id);
      save(state);
      return { message: "Category removed." };
    }
    if (route === "/merchant/orders") {
      let orders = ownOrders;
      if (params.get("status"))
        orders = orders.filter((o) => o.status === params.get("status"));
      return pagination(
        [...orders].reverse().map((o) => orderDto(state, o)),
        params,
      );
    }
    const statusMatch = route.match(/^\/merchant\/orders\/(\d+)\/status$/);
    if (statusMatch && method === "PATCH") {
      const id = Number(statusMatch[1]),
        order = ownOrders.find((item) => item.id === id);
      if (!order) throw error("Order not found in your store.", 404);
      if (body.status === "cancelled") cancel(state, order);
      else {
        const transitions = {
          pending: ["paid", "processing"],
          paid: ["processing"],
          processing: ["shipped"],
        };
        if (!transitions[order.status]?.includes(body.status))
          throw error("That order status transition is not allowed.", 409);
        order.status = body.status;
        if (body.status === "paid") order.payment.status = "paid";
      }
      save(state);
      return orderDto(state, order);
    }
    if (/^\/merchant\/orders\/\d+$/.test(route)) {
      const order = ownOrders.find(
        (o) => o.id === Number(route.split("/").pop()),
      );
      if (!order) throw error("Order not found in your store.", 404);
      if (method === "PATCH") {
        if (body.status === "cancelled") cancel(state, order);
        else {
          const transitions = {
            pending: ["paid", "processing"],
            paid: ["processing"],
            processing: ["shipped"],
          };
          if (!transitions[order.status]?.includes(body.status))
            throw error("That order status transition is not allowed.", 409);
          order.status = body.status;
          if (body.status === "paid") order.payment.status = "paid";
        }
        save(state);
      }
      return orderDto(state, order);
    }
  }
  if (route.startsWith("/admin/")) {
    const u = requireUser(state, "admin");
    if (route === "/admin/health")
      return {
        status: "demo",
        checked_at: now(),
        services: {
          database: { status: "not_connected", latency_ms: null },
          redis: { status: "not_connected", latency_ms: null },
        },
        metrics: { requests: null, error_rate: null, p95_ms: null },
        alerts: [
          {
            severity: "info",
            title: "Browser demo — no live services",
            message:
              "These counts describe synthetic data saved in this browser. MySQL, Redis, response times and scale evidence require the complete backend deployment.",
          },
        ],
        counts: {
          stores: state.stores.length,
          products: state.products.length,
          orders: state.orders.length,
          events: state.events.length,
        },
      };
    if (route === "/admin/stores" && method === "GET")
      return pagination(state.stores, params);
    if (route === "/admin/stores" && method === "POST") {
      if (
        !body.name?.trim() ||
        !body.slug?.trim() ||
        !body.merchant_name?.trim() ||
        !/^\S+@\S+\.\S+$/.test(body.merchant_email || "") ||
        (body.merchant_password || "").length < 8
      )
        throw error(
          "Complete the store and merchant details. Use a password with at least 8 characters.",
        );
      if (state.stores.some((s) => s.slug === body.slug))
        throw error("That store slug already exists.");
      if (state.users.some((x) => x.email === body.merchant_email))
        throw error("That merchant email is already registered.");
      const id = Math.max(...state.stores.map((s) => s.id)) + 1,
        store = {
          id,
          tenant_id: id,
          name: body.name,
          slug: body.slug,
          description: body.description || "",
          currency: "ILS",
          theme_color: "#176b5b",
          status: "active",
        },
        merchant = {
          id: Math.max(...state.users.map((x) => x.id)) + 1,
          name: body.merchant_name,
          email: body.merchant_email,
          password_hash: await hash(body.merchant_password),
          role: "merchant",
          store_id: id,
          active: true,
        };
      state.stores.push(store);
      state.users.push(merchant);
      save(state);
      return { store, merchant: dto(merchant) };
    }
    if (/^\/admin\/stores\/\d+$/.test(route) && method === "PATCH") {
      const store = state.stores.find(
        (s) => s.id === Number(route.split("/").pop()),
      );
      if (!store) throw error("Store not found.", 404);
      if (!["active", "inactive"].includes(body.status))
        throw error("Invalid store status.");
      store.status = body.status;
      save(state);
      return store;
    }
    if (route === "/admin/users" && method === "GET")
      return pagination(state.users.map(dto), params);
    if (/^\/admin\/users\/\d+$/.test(route) && method === "PATCH") {
      const target = state.users.find(
        (x) => x.id === Number(route.split("/").pop()),
      );
      if (!target) throw error("User not found.", 404);
      if (target.id === u.id && !body.active)
        throw error("You cannot deactivate your own admin account.", 409);
      target.active = !!body.active;
      save(state);
      return dto(target);
    }
  }
  if (route === "/health")
    return {
      status: "demo",
      message: "Local browser demo. Live service health is unavailable.",
    };
  throw error("This action is not available.", 404);
}
export async function demoRequest(path, method = "GET", body) {
  const run = () => handle(path, method, body);
  const result =
    method === "GET"
      ? await run()
      : navigator.locks
        ? await navigator.locks.request("marketsphere-demo-write", run)
        : await run();
  return COPY(result);
}
export function resetDemo() {
  for (let i = sessionStorage.length - 1; i >= 0; i--) {
    const key = sessionStorage.key(i);
    if (key?.startsWith("marketsphere-checkout-"))
      sessionStorage.removeItem(key);
  }
  localStorage.removeItem(STORAGE);
  localStorage.removeItem(SESSION);
  load();
  window.location.reload();
}
