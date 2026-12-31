import React from "react";
import { Search, ShoppingBag, UserRound, Store, Menu } from "lucide-react";

export function SiteHeader({
  setSelected,
  setSearch,
  setCategory,
  go,
  view,
  user,
  setModal,
  searchRef,
  openCart,
  cart,
  mobileMenu,
  setMobileMenu,
}) {
  return (
    <header className="site-header">
      <div className="header-inner">
        <button
          className="brand"
          onClick={() => {
            setSelected(null);
            setSearch("");
            setCategory("");
            go("/");
          }}
          aria-label="MarketSphere home"
        >
          <span className="brand-symbol">
            <svg viewBox="0 0 30 30" aria-hidden="true">
              <path d="M5 23V7l10 9L25 7v16" />
            </svg>
          </span>
          <span>
            market<span className="brand-light">sphere</span>
            <span className="brand-dot">.</span>
          </span>
        </button>
        <nav className="main-nav" aria-label="Main navigation">
          <button
            className={view === "/" ? "active" : ""}
            onClick={() => go("/")}
            aria-current={view === "/" ? "page" : undefined}
          >
            Discover
          </button>
          <button
            className={view === "/stores" ? "active" : ""}
            onClick={() => go("/stores")}
            aria-current={view === "/stores" ? "page" : undefined}
          >
            Our stores
          </button>
          {user?.role === "customer" && (
            <button
              className={view === "/orders" ? "active" : ""}
              onClick={() => go("/orders")}
              aria-current={view === "/orders" ? "page" : undefined}
            >
              My orders
            </button>
          )}
          {user?.role === "merchant" && (
            <button
              className={view === "/merchant" ? "active" : ""}
              onClick={() => go("/merchant")}
              aria-current={view === "/merchant" ? "page" : undefined}
            >
              Store dashboard
            </button>
          )}
          {user?.role === "admin" && (
            <button
              className={view === "/admin" ? "active" : ""}
              onClick={() => go("/admin")}
              aria-current={view === "/admin" ? "page" : undefined}
            >
              Operations
            </button>
          )}
        </nav>
        <div className="header-actions">
          <button
            className="icon-btn header-search"
            aria-label="Search products"
            onClick={() => {
              go("/");
              setTimeout(() => {
                document
                  .getElementById("catalog")
                  ?.scrollIntoView({ behavior: "smooth" });
                searchRef.current?.focus();
              }, 60);
            }}
          >
            <Search size={21} />
          </button>
          <div className="header-divider" />
          <button
            className="account-button"
            onClick={() => (user ? go("/profile") : setModal({ type: "auth" }))}
          >
            <UserRound size={20} />
            <span>{user ? user.name.split(" ")[0] : "Sign in"}</span>
          </button>
          <button
            className="bag-button"
            onClick={openCart}
            aria-label={`Shopping bag, ${cart.item_count} items`}
          >
            <ShoppingBag size={20} />
            <span className="bag-count">{cart.item_count}</span>
          </button>
          <button
            className="icon-btn mobile-menu-button"
            aria-label="Toggle navigation"
            aria-expanded={mobileMenu}
            aria-controls="mobile-navigation"
            onClick={() => setMobileMenu(!mobileMenu)}
          >
            <Menu size={21} />
          </button>
        </div>
      </div>
      {mobileMenu && (
        <nav className="mobile-nav" id="mobile-navigation" aria-label="Mobile navigation">
          <button onClick={() => go("/")}>Discover</button>
          <button onClick={() => go("/stores")}>Our stores</button>
          {user && (
            <button
              onClick={() =>
                go(
                  user.role === "customer"
                    ? "/orders"
                    : user.role === "merchant"
                      ? "/merchant"
                      : "/admin",
                )
              }
            >
              {user.role === "customer" ? "My orders" : "Dashboard"}
            </button>
          )}
          <button
            onClick={() => (user ? go("/profile") : setModal({ type: "auth" }))}
          >
            Account
          </button>
        </nav>
      )}
    </header>
  );
}
