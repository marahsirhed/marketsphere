import React from "react";
import {
  Search,
  X,
  Package,
  ShieldCheck,
  Leaf,
  Store,
  SlidersHorizontal,
  CreditCard,
} from "lucide-react";
import { Empty, ErrorBox, Button, Pagination } from "../../components/common/ui.jsx";
import { day } from "../../utils/format.js";
import { storeTags, storeThemes } from "../../utils/constants.js";
import { ProductCard } from "../../components/marketplace/Product.jsx";
import Art from "../../assets/Art.jsx";
import { DEMO_MODE } from "../../services/api.js";

export function MarketplacePage({
  selected,
  stores,
  storeMeta,
  selectStore,
  go,
  meta,
  category,
  setCategory,
  setSelected,
  search,
  setSearch,
  globalSearch,
  setGlobalSearch,
  searchRef,
  sort,
  setSort,
  categories,
  catalogError,
  setRefresh,
  catalogLoading,
  page,
  products,
  busy,
  setModal,
  addToCart,
  setPage,
}) {
  return (
    <main>
      <section className={`hero ${selected ? "hero-store" : ""}`}>
        <div className="hero-copy">
          <div className="eyebrow">
            <span />{" "}
            {selected
              ? "MEET YOUR NEXT FAVORITE STORE"
              : "THE INDEPENDENT MARKETPLACE"}
          </div>
          <h1>
            {selected ? (
              <>
                {selected.name}
                <span className="serif">{DEMO_MODE ? ", thoughtfully." : ""}</span>
              </>
            ) : (
              <>
                Good things.
                <br />
                <span className="serif">Thoughtfully found.</span>
              </>
            )}
          </h1>
          <p>
            {selected
              ? selected.description
              : "Discover considered objects from independent stores. For your space, your everyday, and wherever life takes you."}
          </p>
          <button
            className="btn btn-dark hero-cta"
            onClick={() =>
              document
                .getElementById("catalog")
                ?.scrollIntoView({ behavior: "smooth" })
            }
          >
            {selected ? "Explore the collection" : "Explore the collection"}
          </button>
          <div className="hero-proof">
            <span className="mini-store">
              <Store size={15} />
            </span>
            <span>
              <strong>
                {selected
                  ? "Independent by design"
                  : `${storeMeta.total || stores.length} independent stores`}
              </strong>
              <br />
              {selected
                ? "Distinctive things. A store of its own."
                : "Different perspectives. A shared love of good design."}
            </span>
          </div>
        </div>
        <div className="hero-visual" aria-hidden="true">
          <div className="hero-orbit orbit-one" />
          <div className="hero-orbit orbit-two" />
          <div className="hero-sticker">
            <span>EVERYDAY</span>
            <Leaf size={25} />
            <span>WELL CONSIDERED</span>
          </div>
          <div className="hero-object object-lamp">
            <Art kind="lamp" />
          </div>
          <div className="hero-object object-bag">
            <Art
              kind={
                selected?.slug === "sonic-lab"
                  ? "headphones"
                  : selected?.slug === "field-and-form"
                    ? "bottle"
                    : "bag"
              }
            />
          </div>
          <div className="hero-caption">
            <span className="caption-line" /> LITTLE UPGRADES. LASTING
            FAVORITES.
          </div>
          <div className="floating-label">
            <span className="label-dot" />
            <div>
              Designed for real life<small>Find what feels like you</small>
            </div>
          </div>
        </div>
      </section>
      <section className="values-strip container">
        <div>
          <Store size={20} />
          <span>Independent by nature</span>
        </div>
        <div>
          <ShieldCheck size={20} />
          <span>A store of their own</span>
        </div>
        <div>
          <Package size={20} />
          <span>Everyday, made better</span>
        </div>
        <div>
          <CreditCard size={20} />
          <span>Pay on delivery</span>
        </div>
      </section>
      <section className="container store-section">
        <div className="section-title compact">
          <div>
            <span className="eyebrow">A FEW GOOD PLACES</span>
            <h2>
              Shop by store<span>.</span>
            </h2>
          </div>
          <button className="text-button" onClick={() => go("/stores")}>
            Meet the stores{" "}
          </button>
        </div>
        <div className="store-grid">
          {stores.slice(0, 3).map((store, i) => (
            <button
              className={`store-card ${storeThemes[store.slug] || "north"} ${selected?.id === store.id ? "selected" : ""}`}
              key={store.id}
              onClick={() => selectStore(store)}
            >
              <div className="store-card-copy">
                <span className="store-index">INDEPENDENT STORE</span>
                <h3>{store.name}</h3>
                <p>{storeTags[store.slug] || store.description}</p>
                <span className="store-link">Explore store </span>
              </div>
              <Art
                kind={
                  i % 3 === 0 ? "lamp" : i % 3 === 1 ? "bottle" : "headphones"
                }
              />
            </button>
          ))}
        </div>
      </section>
      <section className="container catalog-section" id="catalog">
        <div className="section-title">
          <div>
            <span className="eyebrow">FIND YOUR EVERYDAY FAVORITES</span>
            <h2>
              {selected ? `${selected.name} collection` : "The good stuff"}
              <span>.</span>
            </h2>
            <p>
              {selected
                ? "Thoughtful picks from one independent store."
                : "Small discoveries for a well-lived day."}
            </p>
          </div>
          <span className="result-count">
            {meta.total} {meta.total === 1 ? "find" : "finds"} to explore
          </span>
        </div>
        <div className="catalog-toolbar">
          <div className="store-tabs" role="group" aria-label="Filter by store">
            {DEMO_MODE && <button
              className={!selected ? "selected" : ""}
              onClick={() => {
                setSelected(null);
                setCategory("");
              }}
            >
              All finds
            </button>}
            {stores.slice(0, 6).map((s) => (
              <button
                className={selected?.id === s.id ? "selected" : ""}
                key={s.id}
                onClick={() => {
                  setSelected(s);
                  setCategory("");
                }}
              >
                {s.name}
              </button>
            ))}
          </div>
          <div className="search-sort">
            {!DEMO_MODE && (
              <div className="search-scope" role="group" aria-label="Search scope">
                <button
                  type="button"
                  className={!globalSearch ? "selected" : ""}
                  aria-pressed={!globalSearch}
                  onClick={() => setGlobalSearch(false)}
                >
                  This store
                </button>
                <button
                  type="button"
                  className={globalSearch ? "selected" : ""}
                  aria-pressed={globalSearch}
                  onClick={() => setGlobalSearch(true)}
                >
                  All stores
                </button>
              </div>
            )}
            <label className="search-input">
              <Search size={17} />
              <input
                ref={searchRef}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search something good…"
                aria-label={globalSearch ? "Search products in all stores" : "Search products"}
              />
              {search && (
                <button
                  className="icon-btn"
                  aria-label="Clear search"
                  onClick={() => setSearch("")}
                >
                  <X size={15} />
                </button>
              )}
            </label>
            <label className="sort-select">
              <SlidersHorizontal size={16} />
              <select
                value={sort}
                onChange={(e) => setSort(e.target.value)}
                aria-label="Sort products"
              >
                <option value="newest">Newest first</option>
                <option value="price_asc">Price: low to high</option>
                <option value="price_desc">Price: high to low</option>
              </select>
            </label>
          </div>
        </div>
        {categories.length > 0 && (
          <div className="category-row">
            <span>Category</span>
            <button
              className={!category ? "selected" : ""}
              onClick={() => setCategory("")}
            >
              All
            </button>
            {categories.map((c) => (
              <button
                key={c.id}
                className={String(category) === String(c.id) ? "selected" : ""}
                onClick={() => setCategory(String(c.id))}
              >
                {c.name}
              </button>
            ))}
          </div>
        )}
        <ErrorBox
          error={catalogError}
          onRetry={() => setRefresh((x) => x + 1)}
        />
        {catalogLoading && page === 1 ? (
          <div className="product-grid skeleton-grid">
            {[1, 2, 3, 4].map((i) => (
              <div className="product-skeleton" key={i}>
                <div />
                <span />
                <span />
              </div>
            ))}
          </div>
        ) : products.length ? (
          <div className="product-grid">
            {products.map((product, i) => (
              <ProductCard
                key={product.id}
                product={product}
                index={i}
                onOpen={() => setModal({ type: "product", product })}
                onAdd={() => addToCart(product)}
                busy={busy === `add-${product.id}`}
              />
            ))}
          </div>
        ) : (
          !catalogError && (
            <Empty icon={Search} title="A little too well hidden">
              Try another search or explore a different store.
              <Button
                className="btn-outline"
                onClick={() => {
                  setSearch("");
                  setGlobalSearch(false);
                  setCategory("");
                  setSelected(null);
                }}
              >
                Explore all finds
              </Button>
            </Empty>
          )
        )}
        <Pagination meta={meta} page={page} setPage={setPage} />
      </section>
      <section className="editorial-band container">
        <div className="editorial-icon">
          <Leaf size={45} />
        </div>
        <div>
          <span className="eyebrow">A LITTLE MORE PERSONAL</span>
          <h2>Great stores have a point of view.</h2>
          <p>
            Get to know the people’s collections. Find pieces that fit the way
            you live.
          </p>
        </div>
        <button className="btn btn-outline" onClick={() => go("/stores")}>
          Meet our stores{" "}
        </button>
      </section>
    </main>
  );
}
