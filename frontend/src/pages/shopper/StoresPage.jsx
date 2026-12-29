import React from "react";
import { Button } from "../../components/common/ui.jsx";
import { storeTags, storeThemes } from "../../utils/constants.js";
import Art from "../../assets/Art.jsx";

export function StoresPage({
  stores,
  selectStore,
  storeMeta,
  storeBusy,
  moreStores,
}) {
  return (
    <main className="container page stores-page">
      <div className="page-heading">
        <span className="eyebrow">
          DIFFERENT PERSPECTIVES. ONE MARKETPLACE.
        </span>
        <h1>
          Meet the independents<span>.</span>
        </h1>
        <p>
          Distinctive collections. Thoughtful choices. A little something you
          won’t find everywhere.
        </p>
      </div>
      <div className="store-detail-grid">
        {stores.map((s, i) => (
          <article
            className={`store-detail-card ${storeThemes[s.slug] || "north"}`}
            key={s.id}
          >
            <div className="store-detail-art">
              <Art
                kind={i % 3 === 0 ? "chair" : i % 3 === 1 ? "bag" : "speaker"}
              />
            </div>
            <div className="store-detail-copy">
              <span className="eyebrow">INDEPENDENT STORE</span>
              <h2>{s.name}</h2>
              <p>{s.description || storeTags[s.slug]}</p>
              <Button className="btn-dark" onClick={() => selectStore(s)}>
                Explore collection{" "}
              </Button>
            </div>
          </article>
        ))}
      </div>
      {storeMeta.current_page < storeMeta.last_page && (
        <div className="load-more">
          <Button className="btn-outline" busy={storeBusy} onClick={moreStores}>
            Meet more stores{" "}
          </Button>
        </div>
      )}
    </main>
  );
}
