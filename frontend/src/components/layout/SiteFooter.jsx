import React from "react";
import { DEMO_MODE } from "../../services/api.js";

export function SiteFooter({
  go,
  setSelected,
  setCategory,
  setSearch,
  user,
  setModal,
  openCart,
}) {
  return (
    <footer className="site-footer">
      <div className="container footer-top">
        <div>
          <button className="brand footer-brand" onClick={() => go("/")}>
            <span className="brand-symbol">
              <svg viewBox="0 0 30 30">
                <path d="M5 23V7l10 9L25 7v16" />
              </svg>
            </span>
            <span>marketsphere.</span>
          </button>
          <p>
            Good things. Independent minds.
            <br />A more considered everyday.
          </p>
        </div>
        <div>
          <h4>Discover</h4>
          <button
            onClick={() => {
              setSelected(null);
              setCategory("");
              setSearch("");
              go("/");
            }}
          >
            All finds
          </button>
          <button onClick={() => go("/stores")}>Our stores</button>
        </div>
        <div>
          <h4>Your corner</h4>
          <button
            onClick={() => (user ? go("/profile") : setModal({ type: "auth" }))}
          >
            Your account
          </button>
          <button onClick={openCart}>Shopping bag</button>
          {user?.role === "customer" && (
            <button onClick={() => go("/orders")}>Your orders</button>
          )}
        </div>
        <div className="footer-note">
          <span className="eyebrow">A MARKETPLACE WITH PERSPECTIVE</span>
          <p>
            Discover a store.
            <br />
            Find your thing.
          </p>
        </div>
      </div>
      <div className="container footer-bottom">
        <span>© {new Date().getFullYear()} MarketSphere · Course project</span>
        <span>
          {DEMO_MODE
            ? "Browser demo · Synthetic catalog"
            : "Independent stores, thoughtfully connected"}
        </span>
        <span>Prices in ILS · Pay on delivery</span>
      </div>
    </footer>
  );
}
