import React, { useEffect, useState, useCallback } from "react";
import { api } from "../services/api.js";

export function useData(path, dep = 0) {
  const [data, setData] = useState(null),
    [error, setError] = useState(null),
    [loading, setLoading] = useState(true);
  const reload = useCallback(() => {
    setLoading(true);
    setError(null);
    const controller = new AbortController();
    const request =
      typeof path === "function"
        ? path({ signal: controller.signal })
        : api.get(path, { signal: controller.signal });
    request
      .then((d) => {
        if (!controller.signal.aborted) setData(d);
      })
      .catch((e) => {
        if (!controller.signal.aborted && e.code !== "cancelled") setError(e);
      })
      .finally(() => {
        if (controller.signal.aborted) return;
        setLoading(false);
      });
    return () => controller.abort();
  }, [path, dep]);
  useEffect(reload, [reload]);
  return { data, setData, error, loading, reload };
}
