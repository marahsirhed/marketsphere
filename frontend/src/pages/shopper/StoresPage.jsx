import React, { useEffect, useState } from "react";
import { Search, X } from "lucide-react";
import { Button, Empty, ErrorBox } from "../../components/common/ui.jsx";
import { storeTags, storeThemes } from "../../utils/constants.js";
import Art from "../../assets/Art.jsx";
import { storeService } from "../../services/storeService.js";
import { DEMO_MODE } from "../../services/api.js";

export function StoresPage({
  stores,
  selectStore,
  storeMeta,
  storeBusy,
  moreStores,
}) {
  const [query, setQuery] = useState("");
  const [debouncedQuery, setDebouncedQuery] = useState("");
  const [matches, setMatches] = useState(null);
  const [matchMeta, setMatchMeta] = useState(null);
  const [searchBusy, setSearchBusy] = useState(false);
  const [searchError, setSearchError] = useState(null);
  const [searchRevision, setSearchRevision] = useState(0);

  useEffect(() => {
    const timer = setTimeout(() => setDebouncedQuery(query.trim()), 250);
    return () => clearTimeout(timer);
  }, [query]);

  useEffect(() => {
    if (!debouncedQuery) {
      setMatches(null);
      setMatchMeta(null);
      setSearchError(null);
      setSearchBusy(false);
      return;
    }

    if (DEMO_MODE) {
      const lowered = debouncedQuery.toLocaleLowerCase();
      const filtered = stores.filter((store) =>
        store.name.toLocaleLowerCase().includes(lowered),
      );
      setMatches(filtered);
      setMatchMeta(null);
      return;
    }

    const controller = new AbortController();
    setSearchBusy(true);
    setSearchError(null);
    storeService
      .search(debouncedQuery, 1, { signal: controller.signal })
      .then((result) => {
        setMatches(result.data);
        setMatchMeta(result);
      })
      .catch((error) => {
        if (error.code !== "cancelled") setSearchError(error);
      })
      .finally(() => {
        if (!controller.signal.aborted) setSearchBusy(false);
      });

    return () => controller.abort();
  }, [debouncedQuery, stores, searchRevision]);

  const loadMoreMatches = async () => {
    if (!matchMeta || searchBusy) return;
    setSearchBusy(true);
    setSearchError(null);
    try {
      const result = await storeService.search(
        debouncedQuery,
        matchMeta.current_page + 1,
      );
      setMatches((previous) => [
        ...(previous || []),
        ...result.data.filter(
          (store) => !(previous || []).some((old) => old.id === store.id),
        ),
      ]);
      setMatchMeta(result);
    } catch (error) {
      setSearchError(error);
    } finally {
      setSearchBusy(false);
    }
  };

  const visibleStores = matches ?? stores;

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
      <label className="search-input stores-search">
        <Search size={17} aria-hidden="true" />
        <input
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder="Search independent stores"
          aria-label="Search stores"
        />
        {query && (
          <button
            type="button"
            className="icon-btn"
            aria-label="Clear store search"
            onClick={() => setQuery("")}
          >
            <X size={15} />
          </button>
        )}
      </label>
      <ErrorBox error={searchError} onRetry={() => setSearchRevision((revision) => revision + 1)} />
      {searchBusy && <p className="store-search-status" role="status">Searching stores…</p>}
      <div className="store-detail-grid">
        {visibleStores.map((s, i) => (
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
      {visibleStores.length === 0 && debouncedQuery ? (
        <Empty icon={Search} title="No stores found">
          Try a different store name.
        </Empty>
      ) : null}
      {matches && matchMeta?.current_page < matchMeta?.last_page && (
        <div className="load-more">
          <Button className="btn-outline" busy={searchBusy} onClick={loadMoreMatches}>
            More matching stores
          </Button>
        </div>
      )}
      {!matches && storeMeta.current_page < storeMeta.last_page && (
        <div className="load-more">
          <Button className="btn-outline" busy={storeBusy} onClick={moreStores}>
            Meet more stores{" "}
          </Button>
        </div>
      )}
    </main>
  );
}
