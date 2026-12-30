import React, { useCallback, useState } from "react";
import { ShoppingBag, Package, CreditCard } from "lucide-react";
import {
  Loading,
  Empty,
  ErrorBox,
  Button,
  Badge,
  Pagination,
} from "../../components/common/ui.jsx";
import { money, day } from "../../utils/format.js";
import { useData } from "../../hooks/useData.js";
import { DEMO_MODE } from "../../services/api.js";
import { orderService } from "../../services/orderService.js";

export function OrdersPage({
  user,
  onSignIn,
  onShop,
  onView,
  onCancel,
  busy,
  refresh,
}) {
  if (!user || user.role !== "customer")
    return (
      <main className="container page">
        <Empty
          icon={ShoppingBag}
          title="Your orders live here"
          action={
            <Button className="btn-dark" onClick={onSignIn}>
              Sign in as a customer
            </Button>
          }
        >
          Sign in to see your purchases and keep up with your good finds.
        </Empty>
      </main>
    );
  return (
    <OrdersList
      onShop={onShop}
      onView={onView}
      onCancel={onCancel}
      busy={busy}
      refresh={refresh}
    />
  );
}
function OrdersList({ onShop, onView, onCancel, busy, refresh }) {
  const [page, setPage] = useState(1),
    fetchOrders = useCallback(
      (options) => orderService.list({ page }, options),
      [page],
    ),
    { data, error, loading, reload } = useData(
      fetchOrders,
      refresh,
    );
  return (
    <main className="container page">
      <div className="page-heading row-heading">
        <div>
          <span className="eyebrow">YOUR CORNER</span>
          <h1>
            Good things, on record<span>.</span>
          </h1>
          <p>All your orders, in one place.</p>
        </div>
        <Button className="btn-outline" onClick={onShop}>
          Keep discovering{" "}
        </Button>
      </div>
      <ErrorBox error={error} onRetry={reload} />
      {loading ? (
        <Loading label="Finding your orders…" />
      ) : data?.data.length ? (
        <>
          <div className="order-list">
            {data.data.map((order) => (
              <article className="order-card" key={order.id}>
                <div className="order-card-head">
                  <div className="order-icon">
                    <Package size={23} />
                  </div>
                  <div>
                    <span className="product-store">
                      {order.store?.name || "Your store"}
                    </span>
                    <h3>{order.order_number}</h3>
                    <p>{day(order.created_at)}</p>
                  </div>
                  <Badge status={order.status} />
                  <strong>{money(order.total, order.currency)}</strong>
                </div>
                <div className="order-card-foot">
                  <span>
                    <CreditCard size={15} /> {DEMO_MODE ? "Pay on delivery" : "Order status shown above"}
                  </span>
                  <div>
                    {DEMO_MODE && order.status === "pending" && (
                      <button
                        className="text-button muted"
                        disabled={busy === `cancel-${order.id}`}
                        onClick={() => onCancel(order, reload)}
                      >
                        Cancel order
                      </button>
                    )}
                    <Button
                      className="btn-outline btn-small"
                      busy={busy === `view-${order.id}`}
                      onClick={() => onView(order)}
                    >
                      View order{" "}
                    </Button>
                  </div>
                </div>
              </article>
            ))}
          </div>
          <Pagination meta={data} page={page} setPage={setPage} />
        </>
      ) : (
        <Empty
          title="Your next discovery starts here"
          action={
            <Button className="btn-dark" onClick={onShop}>
              Find something good{" "}
            </Button>
          }
        >
          When you place an order, its details and status will appear here.
        </Empty>
      )}
    </main>
  );
}
