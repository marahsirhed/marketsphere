import React, { useState } from "react";
import {
  ShoppingBag,
  Plus,
  Minus,
  CheckCircle2,
  ShieldCheck,
  Trash2,
  CreditCard,
} from "lucide-react";
import { Empty, ErrorBox, Button, Field } from "../../components/common/ui.jsx";
import { money } from "../../utils/format.js";
import { DEMO_MODE } from "../../services/api.js";
import Art from "../../assets/Art.jsx";

export function CartContent({ cart, busy, update, clear, checkout, shop, pendingCheckout }) {
  if (pendingCheckout) return <div className="cart-summary">
    <p role="status">A previous checkout needs confirmation. Retry it using the same order reference before changing the bag.</p>
    <Button className="btn-dark full-width" onClick={checkout}>Resolve previous checkout</Button>
  </div>;
  if (!cart.items.length)
    return (
      <Empty
        icon={ShoppingBag}
        title="Room for your next favorite"
        action={
          <Button className="btn-dark" onClick={shop}>
            Keep discovering{" "}
          </Button>
        }
      >
        Your bag is empty. A good find is just around the corner.
      </Empty>
    );
  return (
    <>
      <div className="cart-items">
        {cart.items.map(({ product, quantity, line_total, available }) => (
          <article className="cart-item" key={product.id}>
            <div className={`cart-art image-${product.image_key}`}>
              <Art kind={product.image_key} />
            </div>
            <div className="cart-item-info">
              <span className="product-store">{product.store?.name}</span>
              <h3>{product.name}</h3>
              {available === false && <p role="status">Unavailable or insufficient stock</p>}
              <span className="cart-unit">{product.price == null ? "Unavailable" : money(product.price, cart.currency)} each</span>
              <div className="quantity small">
                <button
                  aria-label={`Decrease ${product.name}`}
                  disabled={busy === `cart-${product.id}`}
                  onClick={() => update(product.id, quantity - 1)}
                >
                  <Minus size={14} />
                </button>
                <span>{quantity}</span>
                <button
                  aria-label={`Increase ${product.name}`}
                  disabled={
                    busy === `cart-${product.id}` ||
                    available === false || quantity >= Math.min(99, product.stock)
                  }
                  onClick={() => update(product.id, quantity + 1)}
                >
                  <Plus size={14} />
                </button>
              </div>
            </div>
            <div className="cart-line-end">
              <strong>{line_total == null ? "Unavailable" : money(line_total, cart.currency)}</strong>
              <button
                className="icon-btn"
                aria-label={`Remove ${product.name}`}
                onClick={() => update(product.id, 0)}
                disabled={busy === `cart-${product.id}`}
              >
                <Trash2 size={16} />
              </button>
            </div>
          </article>
        ))}
      </div>
      <div className="cart-summary">
        <div className="summary-line">
          <span>Subtotal</span>
          <strong>{money(cart.subtotal, cart.currency)}</strong>
        </div>
        <div className="summary-line subdued">
          <span>Delivery</span>
          <span>Included</span>
        </div>
        <div className="summary-line total">
          <span>Total</span>
          <strong>{money(cart.total, cart.currency)}</strong>
        </div>
        <Button className="btn-dark full-width" onClick={checkout} disabled={cart.items.some(i => i.available === false)}>
          Continue to checkout{" "}
        </Button>
        <p className="secure-note">
          <CreditCard size={14} /> {DEMO_MODE ? "Pay on delivery · No card details needed" : "Test order · No payment is collected"}
        </p>
        <button
          className="text-button clear-bag"
          onClick={clear}
          disabled={busy === "clear"}
        >
          {DEMO_MODE ? "Clear bag to shop another store" : "Clear bag"}
        </button>
      </div>
    </>
  );
}
export function CheckoutForm({ user, cart, submit, pendingCheckout }) {
  const [address, setAddress] = useState({
      full_name: user.name,
      phone: "",
      city: "",
      address_line: "",
    }),
    [error, setError] = useState(null),
    [fieldErrors, setFieldErrors] = useState({}),
    [busy, setBusy] = useState(false);
  const update = (field, value) =>
    setAddress((a) => ({ ...a, [field]: value }));
  const send = async (e) => {
    e.preventDefault();
    const nextErrors = {};
    if (DEMO_MODE && !address.full_name.trim()) nextErrors.full_name = "Enter the recipient's name.";
    if (DEMO_MODE && !/^[\d+\s()-]{7,20}$/.test(address.phone.trim()))
      nextErrors.phone = "Enter a valid phone number.";
    if (!address.city.trim()) nextErrors.city = "Enter a city.";
    if (DEMO_MODE && address.address_line.trim().length < 5)
      nextErrors.address_line = "Enter the street, building and apartment.";
    setFieldErrors(nextErrors);
    if (Object.keys(nextErrors).length) return;
    setBusy(true);
    setError(null);
    try {
      await submit(address);
    } catch (e) {
      setError(e);
    } finally {
      setBusy(false);
    }
  };
  return (
    <form className="checkout-layout" onSubmit={send}>
      <div className="checkout-fields">
        <span className="eyebrow">01 / DELIVERY DETAILS</span>
        <ErrorBox error={error} />
        {pendingCheckout && <p role="status">Retrying the previous checkout reference. The server will return the existing order if already created.</p>}
        {DEMO_MODE && <><Field
          label="Full name"
          value={address.full_name}
          onChange={(e) => update("full_name", e.target.value)}
          error={fieldErrors.full_name}
          autoComplete="name"
          required
        />
        <Field
          label="Phone number"
          type="tel"
          value={address.phone}
          onChange={(e) => update("phone", e.target.value)}
          autoComplete="tel"
          required
          error={fieldErrors.phone}
          placeholder="050 123 4567"
        /></> }
        <Field
          label="City"
          value={address.city}
          onChange={(e) => update("city", e.target.value)}
          autoComplete="address-level2"
          required
          error={fieldErrors.city}
          maxLength={80}
          placeholder="Your city"
        />
        {DEMO_MODE && <Field
          label="Street address & apartment"
          value={address.address_line}
          onChange={(e) => update("address_line", e.target.value)}
          autoComplete="street-address"
          required
          error={fieldErrors.address_line}
          placeholder="Street, building and apartment"
        />}
        <div className="payment-option">
          <CreditCard size={21} />
          <div>
            <strong>{DEMO_MODE ? "Pay on delivery" : "Test order"}</strong>
            <span>{DEMO_MODE ? "No online charge. Pay when your order arrives." : "Creates a pending order. No payment or real delivery is processed."}</span>
          </div>
          <CheckCircle2 size={20} />
        </div>
        {DEMO_MODE && (
          <p className="demo-note">
            Use sample delivery details. This is a browser demo; nothing will be
            delivered or charged.
          </p>
        )}
      </div>
      <aside className="checkout-summary">
        <span className="eyebrow">02 / YOUR GOOD FINDS</span>
        <h3>{cart.store?.name}</h3>
        {cart.items.map(({ product, quantity, line_total }) => (
          <div className="checkout-item" key={product.id}>
            <div className="checkout-art">
              <Art kind={product.image_key} />
            </div>
            <div>
              <strong>{product.name}</strong>
              <span>Qty {quantity}</span>
            </div>
            <b>{line_total == null ? "Unavailable" : money(line_total, cart.currency)}</b>
          </div>
        ))}
        <div className="summary-line">
          <span>Subtotal</span>
          <strong>{money(cart.subtotal, cart.currency)}</strong>
        </div>
        <div className="summary-line subdued">
          <span>Delivery</span>
          <span>Included</span>
        </div>
        <div className="summary-line total">
          <span>Total</span>
          <strong>{money(cart.total, cart.currency)}</strong>
        </div>
        <Button type="submit" className="btn-dark full-width" busy={busy} disabled={!pendingCheckout && cart.items.some(i => i.available === false)}>
          {pendingCheckout ? "Confirm previous order" : "Place order"}{" "}
        </Button>
        <p className="secure-note">
          <ShieldCheck size={15} /> Price and stock checked at confirmation
        </p>
      </aside>
    </form>
  );
}
