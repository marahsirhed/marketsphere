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

export function CartContent({ cart, busy, update, clear, checkout, shop }) {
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
        {cart.items.map(({ product, quantity, line_total }) => (
          <article className="cart-item" key={product.id}>
            <div className={`cart-art image-${product.image_key}`}>
              <Art kind={product.image_key} />
            </div>
            <div className="cart-item-info">
              <span className="product-store">{product.store?.name}</span>
              <h3>{product.name}</h3>
              <span className="cart-unit">{money(product.price)} each</span>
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
                    quantity >= Math.min(99, product.stock)
                  }
                  onClick={() => update(product.id, quantity + 1)}
                >
                  <Plus size={14} />
                </button>
              </div>
            </div>
            <div className="cart-line-end">
              <strong>{money(line_total)}</strong>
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
          <strong>{money(cart.subtotal)}</strong>
        </div>
        <div className="summary-line subdued">
          <span>Delivery</span>
          <span>Included</span>
        </div>
        <div className="summary-line total">
          <span>Total</span>
          <strong>{money(cart.total)}</strong>
        </div>
        <Button className="btn-dark full-width" onClick={checkout}>
          Continue to checkout{" "}
        </Button>
        <p className="secure-note">
          <CreditCard size={14} /> Pay on delivery · No card details needed
        </p>
        <button
          className="text-button clear-bag"
          onClick={clear}
          disabled={busy === "clear"}
        >
          Clear bag to shop another store
        </button>
      </div>
    </>
  );
}
export function CheckoutForm({ user, cart, submit }) {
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
    if (!address.full_name.trim()) nextErrors.full_name = "Enter the recipient's name.";
    if (!/^[\d+\s()-]{7,20}$/.test(address.phone.trim()))
      nextErrors.phone = "Enter a valid phone number.";
    if (!address.city.trim()) nextErrors.city = "Enter a city.";
    if (address.address_line.trim().length < 5)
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
        <Field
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
        />
        <Field
          label="City"
          value={address.city}
          onChange={(e) => update("city", e.target.value)}
          autoComplete="address-level2"
          required
          error={fieldErrors.city}
          placeholder="Your city"
        />
        <Field
          label="Street address & apartment"
          value={address.address_line}
          onChange={(e) => update("address_line", e.target.value)}
          autoComplete="street-address"
          required
          error={fieldErrors.address_line}
          placeholder="Street, building and apartment"
        />
        <div className="payment-option">
          <CreditCard size={21} />
          <div>
            <strong>Pay on delivery</strong>
            <span>No online charge. Pay when your order arrives.</span>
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
            <b>{money(line_total)}</b>
          </div>
        ))}
        <div className="summary-line">
          <span>Subtotal</span>
          <strong>{money(cart.subtotal)}</strong>
        </div>
        <div className="summary-line subdued">
          <span>Delivery</span>
          <span>Included</span>
        </div>
        <div className="summary-line total">
          <span>Total</span>
          <strong>{money(cart.total)}</strong>
        </div>
        <Button type="submit" className="btn-dark full-width" busy={busy}>
          Place order{" "}
        </Button>
        <p className="secure-note">
          <ShieldCheck size={15} /> Price and stock checked at confirmation
        </p>
      </aside>
    </form>
  );
}
