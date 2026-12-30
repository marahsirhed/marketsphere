import React, { useState } from "react";
import {
  ShoppingBag,
  Plus,
  Minus,
  Package,
  Store,
  LoaderCircle,
  CreditCard,
} from "lucide-react";
import { Button } from "../../components/common/ui.jsx";
import { money } from "../../utils/format.js";
import Art from "../../assets/Art.jsx";
import { DEMO_MODE } from "../../services/api.js";

export function ProductCard({ product, index, onOpen, onAdd, busy }) {
  return (
    <article className="product-card">
      <button
        className={`product-image image-${product.image_key}`}
        onClick={onOpen}
        aria-label={`View ${product.name}`}
      >
        <Art kind={product.image_key} label={product.name} />
        {product.stock === 0 ? (
          <span className="product-label sold-out">Currently sold out</span>
        ) : product.stock < 5 ? (
          <span className="product-label">Only {product.stock} left</span>
        ) : index === 0 ? (
          <span className="product-label">A GOOD FIND</span>
        ) : null}
        <span className="view-product">Take a closer look </span>
      </button>
      <div className="product-info">
        <span className="product-store">
          {product.store?.name || "Independent store"}
        </span>
        <div className="product-name-row">
          <button onClick={onOpen}>
            <h3>{product.name}</h3>
          </button>
          <span className="product-price">{money(product.price, product.currency || product.store?.currency)}</span>
        </div>
        <div className="product-meta">
          <span>{product.category?.name || "Everyday essentials"}</span>
          <button
            className="add-product"
            disabled={busy || product.stock === 0}
            onClick={onAdd}
            aria-label={`Add ${product.name} to bag`}
          >
            {busy ? (
              <LoaderCircle className="spin" size={17} />
            ) : (
              <Plus size={19} />
            )}
          </button>
        </div>
      </div>
    </article>
  );
}
export function ProductDetail({ product, add, busy }) {
  const [quantity, setQuantity] = useState(1);
  return (
    <div className="product-detail">
      <div className={`detail-art image-${product.image_key}`}>
        <Art kind={product.image_key} label={product.name} />
      </div>
      <div className="detail-copy">
        <span className="eyebrow">{product.store?.name}</span>
        <h2>{product.name}</h2>
        <div className="detail-price">{money(product.price, product.currency || product.store?.currency)}</div>
        <p>
          {product.description ||
            (DEMO_MODE ? "A considered addition to your everyday collection." : "Product details from the store catalog.")}
        </p>
        <div className="detail-availability">
          <span
            className={product.stock ? "available-dot" : "unavailable-dot"}
          />
          {product.stock
            ? `${product.stock} available in this store`
            : "Currently sold out"}
        </div>
        <div className="detail-purchase">
          <div className="quantity">
            <button
              disabled={quantity <= 1}
              aria-label="Decrease quantity"
              onClick={() => setQuantity((q) => q - 1)}
            >
              <Minus size={16} />
            </button>
            <span>{quantity}</span>
            <button
              disabled={quantity >= Math.min(product.stock, 99)}
              aria-label="Increase quantity"
              onClick={() => setQuantity((q) => q + 1)}
            >
              <Plus size={16} />
            </button>
          </div>
          <Button
            className="btn-dark"
            busy={busy}
            disabled={!product.stock}
            onClick={() => add(product, quantity)}
          >
            <ShoppingBag size={18} /> Add to bag
          </Button>
        </div>
        <div className="detail-facts">
          <div>
            <CreditCard size={17} />
            <span>{DEMO_MODE ? "Pay on delivery" : "No online payment"}</span>
          </div>
          <div>
            <Store size={17} />
            <span>Sold by {product.store?.name}</span>
          </div>
          <div>
            <Package size={17} />
            <span>One independent store per order</span>
          </div>
        </div>
        <small className="sku-label">SKU {product.sku}</small>
      </div>
    </div>
  );
}
