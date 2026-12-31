export function pageMeta(r) {
  return { ...r, current_page: Number(r.page), last_page: Math.max(1, Math.ceil(Number(r.total) / Number(r.per_page))) };
}
export function catalogProduct(p, store) {
  return { ...p, name: p.title, stock: Number(p.stock_qty), category_id: p.category,
    category: { name: p.category }, currency: p.currency || store?.currency,
    store, image_key: "bag" };
}

export function liveCart(r) {
  return {
    ...r,
    total: r.subtotal,
    item_count: r.items.reduce((sum, item) => sum + Number(item.quantity), 0),
    quote: null,
    store: null,
    items: r.items.map(item => ({
      ...item,
      product: {
        id: item.product_id, name: item.title || "Unavailable product",
        stock: Number(item.stock_qty), price: item.unit_price,
        image_key: "bag", currency: r.currency,
      },
    })),
  };
}
export function liveOrder(r) {
  return {
    ...r.order,
    items: r.items.map((item, i) => ({
      ...item, id: `${item.product_id}-${i}`, product_name: item.title || "Product",
    })),
    shipping_address: { city: r.order.shipping_city, country: r.order.shipping_country },
  };
}
export function merchantProduct(p) {
  return { ...p, name: p.title, stock: Number(p.stock_qty), category_id: p.category,
    active: p.is_active === true || Number(p.is_active) === 1, image_key: "bag" };
}
export function merchantFields(p) {
  return { sku: p.sku, title: p.name, category: p.category_id, price: p.price };
}
