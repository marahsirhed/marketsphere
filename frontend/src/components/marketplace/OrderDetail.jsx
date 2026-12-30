import React from "react";
import { MapPin, CreditCard } from "lucide-react";
import { Button, Badge } from "../../components/common/ui.jsx";
import { money } from "../../utils/format.js";
import { DEMO_MODE } from "../../services/api.js";

export function OrderDetail({ order, onCancel, busy }) {
  return (
    <div className="modal-body">
      <div className="order-detail-top">
        <div>
          <span className="eyebrow">{order.store?.name}</span>
          <h3>{money(order.total)}</h3>
        </div>
        <Badge status={order.status} />
      </div>
      <div className="detail-order-items">
        {(order.items || []).map((item) => (
          <div className="summary-line" key={item.id}>
            <div>
              <strong>{item.product_name}</strong>
              <small>
                {item.quantity} × {money(item.unit_price)}
              </small>
            </div>
            <strong>{money(item.line_total)}</strong>
          </div>
        ))}
      </div>
      <div className="order-info-grid">
        <div>
          <h4>
            <MapPin size={16} /> Delivery address
          </h4>
          <p>
            {order.shipping_address?.full_name}
            <br />
            {order.shipping_address?.address_line}
            <br />
            {order.shipping_address?.city}
            <br />
            {order.shipping_address?.phone}
          </p>
        </div>
        <div>
          <h4>
            <CreditCard size={16} /> Payment
          </h4>
          <p>
            Pay on delivery
            <br />
            {order.payment?.status === "paid"
              ? "Payment recorded"
              : "Payment due on delivery"}
          </p>
        </div>
      </div>
      {onCancel && order.status === "pending" && (
        <Button
          className="btn-outline full-width"
          busy={busy === `cancel-${order.id}`}
          onClick={() => onCancel(order)}
        >
          Cancel this order
        </Button>
      )}
      {DEMO_MODE && (
        <p className="demo-note">
          This order exists only in your local browser demo.
        </p>
      )}
    </div>
  );
}
