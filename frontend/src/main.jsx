import React from "react";
import { createRoot } from "react-dom/client";
import { BrowserRouter } from "react-router-dom";
import App from "./App.jsx";
import "./styles/global.css";

// Preserve bookmarks from the previous hash-based storefront during migration.
if (
  window.location.pathname === "/" &&
  /^#\/(?:stores|orders|profile|merchant|admin)?(?:\?.*)?$/.test(
    window.location.hash,
  )
) {
  window.history.replaceState(null, "", window.location.hash.slice(1));
}

createRoot(document.getElementById("root")).render(
  <React.StrictMode>
    <BrowserRouter>
      <App />
    </BrowserRouter>
  </React.StrictMode>,
);
